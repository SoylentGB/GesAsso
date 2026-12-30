<?php
/**
 * People and membership services against a real database.
 *
 * @package AssoManager
 */

namespace AssoManager\Tests\Members;

use AssoManager\Audit\AuditLogger;
use AssoManager\Audit\AuditTestState;
use AssoManager\Database\Migrations\CreateAuditLogs;
use AssoManager\Database\Migrations\CreateMembershipTables;
use AssoManager\Members\Access;
use AssoManager\Members\MembersException;
use AssoManager\Members\MembershipRepository;
use AssoManager\Members\MembershipService;
use AssoManager\Members\PersonRepository;
use AssoManager\Members\PersonService;
use AssoManager\Members\Transaction;
use AssoManager\Security\AuthorizationServiceInterface;
use PHPUnit\Framework\TestCase;
use wpdb;

use function AssoManager\Tests\database;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Integration tests inspect isolated tables.

final class MembersServicesTest extends TestCase {
	private const TABLES = array( 'asm_people', 'asm_membership_types', 'asm_memberships', 'asm_dues', 'asm_payments', 'asm_operations', 'asm_audit_logs' );

	private wpdb $db;
	private PersonService $people;
	private MembershipService $memberships;
	/** @var array<string, bool> */
	private array $granted;

	protected function setUp(): void {
		$this->db      = database( 'asmtest_' . bin2hex( random_bytes( 6 ) ) . '_' );
		$this->granted = array_fill_keys( array( 'asm_view_members', 'asm_create_members', 'asm_edit_members', 'asm_manage_memberships' ), true );
		AuditTestState::$actor = 42;
		( new CreateMembershipTables( $this->db ) )->up();
		( new CreateAuditLogs( $this->db ) )->up();
		$granted = &$this->granted;
		$auth    = new class( $granted ) implements AuthorizationServiceInterface {
			/** @param array<string, bool> $granted Granted capabilities. */
			public function __construct( private array &$granted ) {}

			public function can( int $user_id, string $action, mixed $resource = null ): bool {
				return $this->granted[ $action ] ?? false;
			}
		};
		$access      = new Access( $auth, static fn(): int => 42 );
		$audit       = new AuditLogger( $this->db );
		$transaction = new Transaction( $this->db );
		$people      = new PersonRepository( $this->db );
		$this->people      = new PersonService( $people, $transaction, $access, $audit );
		$this->memberships = new MembershipService( $people, new MembershipRepository( $this->db ), $transaction, $access, $audit, static fn(): string => '2027-06-15' );
	}

	protected function tearDown(): void {
		foreach ( self::TABLES as $suffix ) {
			$this->db->query( $this->db->prepare( 'DROP TABLE IF EXISTS %i', $this->db->prefix . $suffix ) );
		}
		$this->db->close();
	}

	private function rows( string $table ): int {
		return (int) $this->db->get_var( $this->db->prepare( 'SELECT COUNT(*) FROM %i', $this->db->prefix . $table ) );
	}

	/** @return array{0:int,1:int} Type and membership IDs. */
	private function request( int $amount = 2000, string $start = '2027-01-01', string $email = 'ada@example.org' ): array {
		$type = $this->memberships->createType( array( 'label' => 'Annuelle', 'default_amount_cents' => $amount, 'duration_months' => 12 ) )['id'];
		return array( $type, $this->memberships->apply( array( 'first_name' => 'Ada', 'last_name' => 'Lovelace', 'email' => $email, 'type_id' => $type, 'start_date' => $start ) ) );
	}

	private function expectError( string $code, int $status, callable $call ): void {
		try {
			$call();
			self::fail( 'Expected a business error.' );
		} catch ( MembersException $error ) {
			self::assertSame( $code, $error->error_code );
			self::assertSame( $status, $error->status );
		}
	}

	public function test_migration_is_repeatable(): void {
		( new CreateMembershipTables( $this->db ) )->up();
		self::assertSame( 0, $this->rows( 'asm_people' ) );
	}

	public function test_public_request_creates_a_frozen_request_without_account(): void {
		[ $type, $id ] = $this->request();
		$this->memberships->updateType( $type, array( 'default_amount_cents' => 9999 ) );
		$membership = $this->memberships->get( $id );
		self::assertSame( 'demande', $membership['status'] );
		self::assertSame( 2000, $membership['amount_cents'] );
		self::assertSame( '2027-12-31', $membership['end_date'] );
		self::assertNull( $this->db->get_var( $this->db->prepare( 'SELECT wp_user_id FROM %i', $this->db->prefix . 'asm_people' ) ) );
		self::assertNull( $membership['due'] );
	}

	public function test_inactive_types_cannot_receive_requests_but_stay_readable(): void {
		[ $type ] = $this->request();
		$this->memberships->updateType( $type, array( 'active' => false ) );
		self::assertSame( array(), $this->memberships->publicTypes() );
		self::assertCount( 1, $this->memberships->types() );
		$this->expectError( 'asm_type_unavailable', 400, fn() => $this->memberships->apply( array( 'first_name' => 'B', 'last_name' => 'C', 'type_id' => $type, 'start_date' => '2027-01-01' ) ) );
		self::assertSame( 1, $this->rows( 'asm_people' ) );
	}

	public function test_acceptance_creates_one_due_and_is_idempotent(): void {
		[ , $id ] = $this->request();
		$first    = $this->memberships->decide( $id, 'accept', 'decision-key-1', '2027-02-01' );
		$again    = $this->memberships->decide( $id, 'accept', 'decision-key-1', '2027-02-01' );
		self::assertSame( $first, $again );
		self::assertSame( 'en_attente_paiement', $first['status'] );
		self::assertSame( array( 'id' => $first['due']['id'], 'amount_cents' => 2000, 'due_date' => '2027-02-01' ), $first['due'] );
		self::assertSame( 1, $this->rows( 'asm_dues' ) );
		self::assertSame( 1, $this->rows( 'asm_operations' ) );
		$this->expectError( 'asm_operation_conflict', 409, fn() => $this->memberships->decide( $id, 'accept', 'decision-key-1', '2027-03-01' ) );
		$this->expectError( 'asm_status_conflict', 409, fn() => $this->memberships->decide( $id, 'refuse', 'decision-key-2' ) );
		$this->expectError( 'asm_status_conflict', 409, fn() => $this->memberships->decide( $id, 'accept', 'decision-key-3' ) );
		self::assertSame( 1, $this->rows( 'asm_dues' ) );
	}

	public function test_refusal_creates_no_due_and_is_final(): void {
		[ , $id ] = $this->request();
		self::assertSame( 'refusee', $this->memberships->decide( $id, 'refuse', 'decision-key-1' )['status'] );
		self::assertSame( 0, $this->rows( 'asm_dues' ) );
		$this->expectError( 'asm_status_conflict', 409, fn() => $this->memberships->decide( $id, 'accept', 'decision-key-2' ) );
	}

	public function test_free_membership_is_settled_on_acceptance(): void {
		[ , $current ] = $this->request( 0, '2027-01-01' );
		[ , $future ]  = $this->request( 0, '2028-01-01', 'bob@example.org' );
		self::assertSame( 'active', $this->memberships->decide( $current, 'accept', 'decision-key-1' )['status'] );
		self::assertSame( 'validee', $this->memberships->decide( $future, 'accept', 'decision-key-2' )['status'] );
	}

	public function test_unpaid_membership_can_be_cancelled_unless_a_payment_exists(): void {
		[ , $id ]  = $this->request();
		$this->expectError( 'asm_status_conflict', 409, fn() => $this->memberships->cancel( $id ) );
		$due = $this->memberships->decide( $id, 'accept', 'decision-key-1' )['due']['id'];
		$this->db->insert( $this->db->prefix . 'asm_payments', array( 'due_id' => $due, 'amount_cents' => 500, 'method' => 'cheque', 'payment_date' => '2027-01-02', 'status' => 'confirme', 'created_at' => '2027-01-02 00:00:00', 'updated_at' => '2027-01-02 00:00:00' ) );
		$this->expectError( 'asm_payment_exists', 409, fn() => $this->memberships->cancel( $id ) );
		$this->db->update( $this->db->prefix . 'asm_payments', array( 'status' => 'rembourse' ), array( 'due_id' => $due ) );
		self::assertSame( 'annulee', $this->memberships->cancel( $id )['status'] );
	}

	public function test_attaching_a_request_removes_the_provisional_person_and_checks_overlaps(): void {
		$existing = $this->people->create( array( 'first_name' => 'Ada', 'last_name' => 'Lovelace', 'email' => 'old@example.org' ) )['id'];
		[ , $id ] = $this->request();
		$attached = $this->memberships->attachPerson( $id, $existing );
		self::assertSame( $existing, $attached['person_id'] );
		self::assertSame( 1, $this->rows( 'asm_people' ) );
		self::assertSame( 'old@example.org', $this->people->get( $existing )['email'] );
		[ , $overlap ] = $this->request( 2000, '2027-06-01', 'dup@example.org' );
		$this->expectError( 'asm_period_overlap', 409, fn() => $this->memberships->attachPerson( $overlap, $existing ) );
		self::assertSame( 2, $this->rows( 'asm_people' ) );
		$this->memberships->decide( $id, 'refuse', 'decision-key-1' );
		$this->expectError( 'asm_status_conflict', 409, fn() => $this->memberships->attachPerson( $id, $existing ) );
	}

	public function test_services_recheck_capabilities_and_hide_details(): void {
		[ , $id ] = $this->request();
		$this->granted['asm_manage_memberships'] = false;
		$this->expectError( 'rest_forbidden', 403, fn() => $this->memberships->decide( $id, 'accept', 'decision-key-1' ) );
		$this->granted['asm_view_members'] = false;
		$this->expectError( 'rest_forbidden', 403, fn() => $this->people->export() );
		$this->expectError( 'rest_forbidden', 403, fn() => $this->memberships->get( $id ) );
		self::assertSame( 0, $this->rows( 'asm_dues' ) );
	}

	public function test_people_import_previews_then_creates_without_overwriting(): void {
		$this->people->create( array( 'member_number' => 'A1', 'first_name' => 'Old', 'last_name' => 'Name', 'email' => 'taken@example.org' ) );
		$csv     = "member_number,first_name,last_name,email,phone,address\n,Ada,Lovelace,ada@example.org,,\n,Dup,Email,taken@example.org,,\nA1,Dup,Number,,,\n,Bad,,x,,\n,Ada,Twin,ada@example.org,,\n";
		$preview = $this->people->import( $csv, false );
		self::assertSame( 0, $preview['created'] );
		self::assertSame( array( 'valid', 'rejected', 'rejected', 'rejected', 'rejected' ), array_column( $preview['rows'], 'status' ) );
		self::assertSame( 1, $this->rows( 'asm_people' ) );
		$report = $this->people->import( $csv, true );
		self::assertSame( 1, $report['created'] );
		self::assertSame( 4, $report['rejected'] );
		self::assertSame( 2, $this->rows( 'asm_people' ) );
		self::assertSame( 'Old', $this->people->get( 1 )['first_name'] );
		self::assertStringContainsString( 'ada@example.org', $this->people->export() );
	}

	public function test_member_numbers_are_unique_and_audit_is_atomic(): void {
		$this->people->create( array( 'member_number' => 'X1', 'first_name' => 'A', 'last_name' => 'B' ) );
		$this->expectError( 'asm_duplicate_member_number', 409, fn() => $this->people->create( array( 'member_number' => 'X1', 'first_name' => 'C', 'last_name' => 'D' ) ) );
		self::assertSame( 1, $this->rows( 'asm_people' ) );
		$this->db->query( $this->db->prepare( 'DROP TABLE %i', $this->db->prefix . 'asm_audit_logs' ) );
		$this->db->suppress_errors( true );
		try {
			$this->people->create( array( 'first_name' => 'E', 'last_name' => 'F' ) );
			self::fail( 'Audit failure must abort the write.' );
		} catch ( \Throwable $error ) {
			self::assertNotInstanceOf( MembersException::class, $error );
		}
		self::assertSame( 1, $this->rows( 'asm_people' ) );
	}
}

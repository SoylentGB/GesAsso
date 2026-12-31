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
use AssoManager\Database\Migrations\CreateFinanceTables;
use AssoManager\Database\Migrations\CreateMembershipTables;
use AssoManager\Events\EventDispatcherInterface;
use AssoManager\Events\EventInterface;
use AssoManager\Events\EventPublisher;
use AssoManager\Finance\FinanceRepository;
use AssoManager\Finance\FinanceService;
use AssoManager\Members\Access;
use AssoManager\Members\MembersException;
use AssoManager\Members\MembershipRepository;
use AssoManager\Members\MembershipService;
use AssoManager\Members\PaymentRepository;
use AssoManager\Members\PaymentService;
use AssoManager\Members\PersonRepository;
use AssoManager\Members\PersonService;
use AssoManager\Members\Transaction;
use AssoManager\Security\AuthorizationServiceInterface;
use PHPUnit\Framework\TestCase;
use wpdb;

use function AssoManager\Tests\database;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Integration tests inspect isolated tables.

final class MembersServicesTest extends TestCase {
	private const TABLES = array( 'asm_people', 'asm_membership_types', 'asm_memberships', 'asm_dues', 'asm_payments', 'asm_operations', 'asm_account_links', 'asm_audit_logs', 'asm_financial_accounts', 'asm_transactions' );

	private wpdb $db;
	private PersonService $people;
	private MembershipService $memberships;
	private PaymentService $payments;
	private FinanceService $finance;
	/** @var array<string, bool> */
	private array $granted;
	/** @var list<EventInterface> */
	private array $events = array();

	protected function setUp(): void {
		$this->db      = database( 'asmtest_' . bin2hex( random_bytes( 6 ) ) . '_' );
		$this->granted = array_fill_keys( array( 'asm_view_members', 'asm_create_members', 'asm_edit_members', 'asm_manage_memberships', 'asm_manage_payments' ), true );
		AuditTestState::$actor = 42;
		( new CreateMembershipTables( $this->db ) )->up();
		( new CreateFinanceTables( $this->db ) )->up();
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
		$events             = &$this->events;
		$dispatcher         = $this->createMock( EventDispatcherInterface::class );
		$dispatcher->method( 'dispatch' )->willReturnCallback(
			static function ( EventInterface $event ) use ( &$events ): void {
				$events[] = $event;
			}
		);
		$publisher         = new EventPublisher( $dispatcher );
		$this->people      = new PersonService( $people, $transaction, $access, $audit, $publisher );
		$this->memberships = new MembershipService( $people, new MembershipRepository( $this->db ), $transaction, $access, $audit, static fn(): string => '2027-06-15', $publisher );
		$this->payments    = new PaymentService( new PaymentRepository( $this->db ), new MembershipRepository( $this->db ), $people, new FinanceRepository( $this->db ), $transaction, $access, $audit, static fn(): array => array( 'association.name' => 'Asso', 'association.address' => '1 rue X' ), static fn(): string => '2027-06-15', $publisher );
		$this->finance     = new FinanceService( new FinanceRepository( $this->db ), $transaction, $access, $audit, static fn(): string => '2027-06-15' );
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

	public function test_finance_migration_seeds_only_one_default_euro_account(): void {
		( new CreateFinanceTables( $this->db ) )->up();
		( new CreateFinanceTables( $this->db ) )->up();
		self::assertSame( 1, $this->rows( 'asm_financial_accounts' ) );
		self::assertSame( 'EUR', $this->db->get_var( $this->db->prepare( 'SELECT currency FROM %i WHERE is_default = 1', $this->db->prefix . 'asm_financial_accounts' ) ) );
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

	/** @return array{0:int,1:int} Membership and due IDs, accepted with a 2 000 cent due. */
	private function accepted( string $start = '2027-01-01', string $email = 'ada@example.org' ): array {
		[ , $id ] = $this->request( 2000, $start, $email );
		return array( $id, $this->memberships->decide( $id, 'accept', 'decision-' . $id, '2027-02-01' )['due']['id'] );
	}

	/** @return array<string, mixed> */
	private function pay( int $due, int $amount, string $key ): array {
		return $this->payments->record( $due, array( 'amount_cents' => $amount, 'method' => 'cheque', 'payment_date' => '2027-01-10', 'reference' => 'CHQ-1', 'operation_key' => $key ) );
	}

	public function test_partial_then_full_payment_settles_and_activates(): void {
		[ $membership, $due ] = $this->accepted();
		self::assertSame( 'en_retard', $this->payments->due( $due )['status'] );
		$first = $this->pay( $due, 500, 'payment-key-1' );
		self::assertSame( $first, $this->pay( $due, 500, 'payment-key-1' ) );
		self::assertSame( 1, $this->rows( 'asm_payments' ) );
		$summary = $this->payments->due( $due );
		self::assertSame( array( 1500, 'en_retard' ), array( $summary['balance_cents'], $summary['status'] ) );
		$this->expectError( 'asm_operation_conflict', 409, fn() => $this->pay( $due, 600, 'payment-key-1' ) );
		$this->expectError( 'asm_overpayment', 409, fn() => $this->pay( $due, 1501, 'payment-key-2' ) );
		self::assertSame( 'en_attente_paiement', $this->memberships->get( $membership )['status'] );
		$this->pay( $due, 1500, 'payment-key-3' );
		self::assertSame( 2, $this->rows( 'asm_transactions' ) );
		self::assertSame( '2000', $this->db->get_var( $this->db->prepare( 'SELECT balance_cents FROM (SELECT a.id, a.is_default, a.opening_balance_cents + COALESCE(SUM(CAST(CASE WHEN t.direction = %s THEN t.amount_cents ELSE -t.amount_cents END AS SIGNED)), 0) AS balance_cents FROM %i a LEFT JOIN %i t ON t.account_id = a.id GROUP BY a.id) AS balances WHERE is_default = 1', 'recette', $this->db->prefix . 'asm_financial_accounts', $this->db->prefix . 'asm_transactions' ) ) );
		$summary = $this->payments->due( $due );
		self::assertSame( array( 0, 'payee', 2000 ), array( $summary['balance_cents'], $summary['status'], $summary['paid_cents'] ) );
		self::assertSame( 'active', $this->memberships->get( $membership )['status'] );
		$this->expectError( 'asm_overpayment', 409, fn() => $this->pay( $due, 1, 'payment-key-4' ) );
	}

	public function test_refund_reopens_the_balance_and_keeps_the_trace(): void {
		[ $membership, $due ] = $this->accepted();
		$payment = $this->pay( $due, 2000, 'payment-key-1' )['id'];
		self::assertSame( 'rembourse', $this->payments->refund( $payment, 'refund-key-1' )['status'] );
		self::assertSame( 'depense', $this->db->get_var( $this->db->prepare( 'SELECT direction FROM %i WHERE source_id = %d AND source_event = %s', $this->db->prefix . 'asm_transactions', $payment, 'remboursement' ) ) );
		self::assertSame( $this->payments->refund( $payment, 'refund-key-1' ), $this->payments->refund( $payment, 'refund-key-1' ) );
		$this->expectError( 'asm_status_conflict', 409, fn() => $this->payments->refund( $payment, 'refund-key-2' ) );
		$summary = $this->payments->due( $due );
		self::assertSame( array( 2000, 'remboursee', 1 ), array( $summary['balance_cents'], $summary['status'], count( $summary['payments'] ) ) );
		self::assertSame( 'en_attente_paiement', $this->memberships->get( $membership )['status'] );
		$this->expectError( 'asm_not_found', 404, fn() => $this->payments->receipt( $payment ) );
	}

	public function test_business_events_are_emitted_and_verified_payments_are_idempotent(): void {
		$this->people->create( array( 'first_name' => 'Ada', 'last_name' => 'Lovelace' ) );
		[ , $membership ] = $this->request();
		$accepted          = $this->memberships->decide( $membership, 'accept', 'decision-event-1' );
		$due               = (int) $accepted['due']['id'];
		self::assertSame(
			array( 'member.created', 'member.created', 'membership.created', 'membership.approved' ),
			array_map( static fn( EventInterface $event ): string => $event->getName(), $this->events )
		);
		self::assertSame( $this->events[1]->getCorrelationId(), $this->events[2]->getCorrelationId() );
		$this->events      = array();

		$this->granted['asm_manage_payments'] = false;
		$this->expectError( 'rest_forbidden', 403, fn() => $this->payments->record( $due, array( 'amount_cents' => 2000, 'method' => 'cheque', 'payment_date' => '2027-01-10', 'operation_key' => 'manual-key-1' ) ) );
		$payment = $this->payments->recordVerified( $due, 'helloasso', 'transaction-123', 2000, '2027-01-10', 'HA-123' );
		self::assertSame( $payment, $this->payments->recordVerified( $due, 'helloasso', 'transaction-123', 2000, '2027-01-10', 'HA-123' ) );
		$this->expectError( 'asm_operation_conflict', 409, fn() => $this->payments->recordVerified( $due, 'helloasso', 'transaction-123', 1999, '2027-01-10', 'HA-123' ) );
		self::assertSame( 'en_ligne', $payment['method'] );
		self::assertSame( 1, $this->rows( 'asm_payments' ) );
		self::assertSame( array( 'payment.recorded', 'payment.confirmed' ), array_map( static fn( EventInterface $event ): string => $event->getName(), $this->events ) );
		self::assertSame( $this->events[0]->getCorrelationId(), $this->events[1]->getCorrelationId() );

		$this->db->update( $this->db->prefix . 'asm_memberships', array( 'end_date' => '2027-01-31' ), array( 'id' => $membership ) );
		$this->events = array();
		self::assertSame( 'expiree', $this->memberships->get( $membership )['status'] );
		self::assertSame( 'expiree', $this->memberships->get( $membership )['status'] );
		self::assertSame( array( 'membership.expired', 'membership.expired' ), array_map( static fn( EventInterface $event ): string => $event->getName(), $this->events ) );
		self::assertSame( $this->events[0]->getId(), $this->events[1]->getId() );
	}

	public function test_finance_accounts_and_manual_movements_keep_balances_derived(): void {
		$account = $this->finance->createAccount(
			array(
				'label'                 => 'Compte bancaire',
				'type'                  => 'banque',
				'currency'              => 'EUR',
				'opening_balance_cents' => 10000,
				'is_default'            => true,
			)
		);
		$this->finance->record(
			array(
				'account_id'       => $account['id'],
				'direction'        => 'recette',
				'amount_cents'     => 2000,
				'transaction_date' => '2027-06-10',
				'description'      => 'Don',
				'category'         => 'Dons',
			)
		);
		$this->finance->record(
			array(
				'account_id'       => $account['id'],
				'direction'        => 'depense',
				'amount_cents'     => 500,
				'transaction_date' => '2027-06-11',
				'description'      => 'Fournitures',
			)
		);
		$accounts = $this->finance->accounts();
		$account  = array_values( array_filter( $accounts, static fn( array $candidate ): bool => $candidate['id'] === $account['id'] ) )[0];
		self::assertSame( 11500, $account['balance_cents'] );
		self::assertSame( 2, $this->finance->transactions( 1, 10 )['total'] );
	}

	public function test_finance_rejects_malformed_dates_and_unknown_fields(): void {
		$this->expectError(
			'asm_invalid_request',
			400,
			fn() => $this->finance->record(
				array(
					'account_id'       => 1,
					'direction'        => 'recette',
					'amount_cents'     => 100,
					'transaction_date' => '2027-02-30',
					'description'      => 'Don',
				)
			)
		);
		$this->expectError(
			'asm_invalid_request',
			400,
			fn() => $this->finance->record(
				array(
					'account_id'       => 1,
					'direction'        => 'recette',
					'amount_cents'     => 100,
					'transaction_date' => '2027-06-10',
					'description'      => 'Don',
					'payment_id'       => 2,
				)
			)
		);
	}

	public function test_default_account_stays_active_and_nondefault_accounts_can_be_disabled(): void {
		$this->expectError( 'asm_default_account_active', 409, fn() => $this->finance->setAccountActive( 1, false ) );
		$account = $this->finance->createAccount( array( 'label' => 'Caisse', 'type' => 'caisse', 'currency' => 'EUR', 'opening_balance_cents' => 0 ) );
		$this->finance->setAccountActive( $account['id'], false );
		$accounts = $this->finance->accounts();
		$account  = array_values( array_filter( $accounts, static fn( array $candidate ): bool => $candidate['id'] === $account['id'] ) )[0];
		self::assertFalse( $account['active'] );
		$this->expectError(
			'asm_invalid_request',
			400,
			fn() => $this->finance->createAccount( array( 'label' => 'Dollar', 'type' => 'banque', 'currency' => 'USD', 'opening_balance_cents' => 0, 'is_default' => true ) )
		);
	}

	public function test_settling_a_past_period_does_not_reactivate_it(): void {
		[ $membership, $due ] = $this->accepted( '2025-01-01' );
		$this->pay( $due, 2000, 'payment-key-1' );
		self::assertSame( 'expiree', $this->memberships->get( $membership )['status'] );
	}

	public function test_receipts_exist_only_for_confirmed_paid_dues(): void {
		[ , $due ] = $this->accepted();
		$payment   = $this->pay( $due, 500, 'payment-key-1' )['id'];
		$receipt   = $this->payments->receipt( $payment );
		self::assertSame( array( 'Asso', 500, 'Lovelace' ), array( $receipt['association']['name'], $receipt['amount_cents'], $receipt['person']['last_name'] ) );
		[ , $free ] = $this->request( 0, '2027-01-01', 'free@example.org' );
		self::assertSame( 'payee', $this->payments->due( $this->memberships->decide( $free, 'accept', 'decision-free', null )['due']['id'] )['status'] );
		$this->expectError( 'asm_not_found', 404, fn() => $this->payments->receipt( 999 ) );
		$this->granted['asm_manage_payments'] = false;
		$this->expectError( 'rest_forbidden', 403, fn() => $this->payments->receipt( $payment ) );
	}

	public function test_cancelled_dues_refuse_payments_and_dashboard_follows_rights(): void {
		[ $membership, $due ] = $this->accepted();
		$this->memberships->cancel( $membership );
		$this->expectError( 'asm_due_cancelled', 409, fn() => $this->pay( $due, 100, 'payment-key-1' ) );
		self::assertSame( 'annulee', $this->payments->due( $due )['status'] );
		[ $second, $other ] = $this->accepted( '2027-01-01', 'bob@example.org' );
		$this->pay( $other, 700, 'payment-key-2' );
		$dashboard = $this->payments->dashboard();
		self::assertSame( 1, $dashboard['memberships']['en_attente_paiement'] );
		self::assertSame( 1, $dashboard['memberships']['annulee'] );
		self::assertSame( array( 2000, 700, 1300, 1 ), array_values( $dashboard['dues'] ) );
		$this->granted['asm_manage_payments'] = false;
		self::assertArrayNotHasKey( 'dues', $this->payments->dashboard() );
		self::assertSame( 'en_attente_paiement', $this->memberships->get( $second )['status'] );
	}
}

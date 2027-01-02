<?php
/**
 * Verified account link and personal space against a real database.
 *
 * @package AssoManager
 */

namespace AssoManager\Tests\Members;

require_once dirname( __DIR__ ) . '/Rest/CoreControllerTest.php';

use AssoManager\Audit\AuditLogger;
use AssoManager\Audit\AuditTestState;
use AssoManager\Database\Migrations\CreateAuditLogs;
use AssoManager\Database\Migrations\CreateFinanceTables;
use AssoManager\Database\Migrations\CreateMembershipTables;
use AssoManager\Finance\FinanceRepository;
use AssoManager\Members\Access;
use AssoManager\Members\AccountLinkService;
use AssoManager\Members\MembersException;
use AssoManager\Members\MembershipRepository;
use AssoManager\Members\MembershipService;
use AssoManager\Members\PaymentRepository;
use AssoManager\Members\PaymentService;
use AssoManager\Members\PersonRepository;
use AssoManager\Members\PortalService;
use AssoManager\Members\Transaction;
use AssoManager\Rest\PortalController;
use AssoManager\Rest\RestTestState;
use AssoManager\Security\AuthorizationServiceInterface;
use PHPUnit\Framework\TestCase;
use WP_REST_Request;
use wpdb;

use function AssoManager\Tests\database;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Integration tests inspect isolated tables.

final class PortalTest extends TestCase {
	private const ADMIN = 1;
	private const TABLES = array( 'asm_people', 'asm_membership_types', 'asm_memberships', 'asm_dues', 'asm_payments', 'asm_operations', 'asm_account_links', 'asm_audit_logs', 'asm_financial_accounts', 'asm_transactions' );

	private wpdb $db;
	private int $user = self::ADMIN;
	private string $today = '2027-06-15';
	private AccountLinkService $links;
	private PortalService $portal;
	private MembershipService $memberships;
	private PaymentService $payments;

	protected function setUp(): void {
		$this->db = database( 'asmtest_' . bin2hex( random_bytes( 6 ) ) . '_' );
		( new CreateMembershipTables( $this->db ) )->up();
		( new CreateFinanceTables( $this->db ) )->up();
		( new CreateAuditLogs( $this->db ) )->up();
		AuditTestState::$actor = 1;
		$auth                  = new class() implements AuthorizationServiceInterface {
			public function can( int $user_id, string $action, mixed $resource = null ): bool {
				return 1 === $user_id;
			}
		};
		$access      = new Access( $auth, fn(): int => $this->user );
		$audit       = new AuditLogger( $this->db );
		$transaction = new Transaction( $this->db );
		$people      = new PersonRepository( $this->db );
		$today       = fn(): string => $this->today;
		$memberships = new MembershipRepository( $this->db );

		$this->memberships = new MembershipService( $people, $memberships, $transaction, $access, $audit, $today );
		$this->payments    = new PaymentService( new PaymentRepository( $this->db ), $memberships, $people, new FinanceRepository( $this->db ), $transaction, $access, $audit, static fn(): array => array( 'association.name' => 'Asso' ), $today );
		$this->links       = new AccountLinkService( $people, $transaction, $access, $audit, static fn( int $id ): bool => $id < 100, $today );
		$this->portal      = new PortalService( $people, $this->memberships, $this->payments, $transaction, $access, $audit );
	}

	protected function tearDown(): void {
		foreach ( self::TABLES as $suffix ) {
			$this->db->query( $this->db->prepare( 'DROP TABLE IF EXISTS %i', $this->db->prefix . $suffix ) );
		}
		$this->db->close();
	}

	private function expectError( string $code, int $status, callable $call ): void {
		try {
			$call();
			self::fail( 'Expected a business error.' );
		} catch ( MembersException $error ) {
			self::assertSame( array( $code, $status ), array( $error->error_code, $error->status ) );
		}
	}

	/** @return array{0:int,1:int} Person and membership IDs, the membership being accepted. */
	private function member( string $first, int $user ): array {
		$type       = $this->memberships->createType( array( 'label' => 'Annuelle', 'default_amount_cents' => 2000, 'duration_months' => 12 ) )['id'];
		$membership = $this->memberships->apply( array( 'first_name' => $first, 'last_name' => 'Doe', 'email' => $first . '@example.org', 'type_id' => $type, 'start_date' => '2027-01-01' ) );
		$person     = $this->memberships->get( $membership )['person_id'];
		$this->memberships->decide( $membership, 'accept', 'decision-' . $first, '2027-02-01' );
		$this->links->verify( $person, $user );
		return array( $person, $membership );
	}

	public function test_complete_membership_journey(): void {
		$type = $this->memberships->createType( array( 'label' => 'Annuelle', 'default_amount_cents' => 2000, 'duration_months' => 12 ) )['id'];
		$this->user = 0;
		$id = $this->memberships->apply( array( 'first_name' => 'Ada', 'last_name' => 'Doe', 'email' => 'ada@example.org', 'type_id' => $type, 'start_date' => '2027-01-01' ) );

		$this->user = self::ADMIN;
		$request = $this->memberships->get( $id );
		self::assertSame( 'demande', $request['status'] );
		self::assertNull( $request['due'] );
		self::assertSame( 1, $this->memberships->list( 'demande', null, 1, 10 )['total'] );
		$accepted = $this->memberships->decide( $id, 'accept', 'journey-decision', '2027-12-31' );
		self::assertSame( 'en_attente_paiement', $accepted['status'] );
		self::assertSame( $accepted, $this->memberships->decide( $id, 'accept', 'journey-decision', '2027-12-31' ) );
		$due = $accepted['due']['id'];
		self::assertSame( 1, $this->payments->dues( $id, 1, 10 )['total'] );

		$first_input = array( 'amount_cents' => 500, 'method' => 'cheque', 'payment_date' => '2027-06-15', 'operation_key' => 'journey-payment-1' );
		$first = $this->payments->record( $due, $first_input );
		self::assertSame( $first, $this->payments->record( $due, $first_input ) );
		$summary = $this->payments->due( $due );
		self::assertSame( array( 1500, 'partielle', 1 ), array( $summary['balance_cents'], $summary['status'], count( $summary['payments'] ) ) );
		self::assertSame( 'en_attente_paiement', $this->memberships->get( $id )['status'] );
		$this->expectError( 'asm_overpayment', 409, fn() => $this->payments->record( $due, array( 'amount_cents' => 1501, 'method' => 'cheque', 'payment_date' => '2027-06-15', 'operation_key' => 'journey-overpayment' ) ) );
		$payment = $this->payments->record( $due, array( 'amount_cents' => 1500, 'method' => 'cheque', 'payment_date' => '2027-06-15', 'operation_key' => 'journey-payment-2' ) );
		$summary = $this->payments->due( $due );
		self::assertSame( array( 0, 'payee', 2 ), array( $summary['balance_cents'], $summary['status'], count( $summary['payments'] ) ) );
		$active = $this->memberships->get( $id );
		self::assertSame( 'active', $active['status'] );

		$this->user = 7;
		$this->expectError( 'asm_account_not_linked', 403, fn() => $this->portal->profile() );
		$this->user = self::ADMIN;
		$this->links->propose( $request['person_id'], 7 );
		$this->user = 7;
		$this->expectError( 'asm_account_not_linked', 403, fn() => $this->portal->profile() );
		$this->links->confirm( $request['person_id'] );
		self::assertSame( 'Ada', $this->portal->profile()['first_name'] );
		self::assertSame( '0102030405', $this->portal->updateProfile( array( 'phone' => '0102030405' ) )['phone'] );
		self::assertSame( $id, $this->portal->memberships( 1, 10 )['items'][0]['id'] );
		self::assertSame( 0, $this->portal->dues( 1, 10 )['items'][0]['balance_cents'] );
		self::assertSame( 1500, $this->payments->receipt( $payment['id'] )['amount_cents'] );

		$this->expectError( 'asm_period_overlap', 409, fn() => $this->portal->renew( array( 'type_id' => $type, 'start_date' => '2027-12-31' ) ) );
		$renewal = $this->portal->renew( array( 'type_id' => $type, 'start_date' => '2028-01-01' ) );
		self::assertSame( array( $request['person_id'], 'demande', null ), array( $renewal['person_id'], $renewal['status'], $renewal['due'] ) );
		self::assertNotSame( $id, $renewal['id'] );
		self::assertSame( 2, $this->portal->memberships( 1, 10 )['total'] );
		$this->user = self::ADMIN;
		self::assertSame( $active, $this->memberships->get( $id ) );
		$this->today = '2028-01-01';
		self::assertSame( 'expiree', $this->memberships->get( $id )['status'] );
	}

	public function test_proposal_grants_nothing_until_the_recipient_confirms(): void {
		[ $person ] = $this->member( 'Ada', 7 );
		$other      = $this->memberships->get( $this->memberships->apply( array( 'first_name' => 'Bob', 'last_name' => 'Roe', 'type_id' => $this->memberships->types()[0]['id'], 'start_date' => '2028-01-01' ) ) )['person_id'];
		$this->links->propose( $other, 8 );
		$this->user = 8;
		self::assertSame( array( array( 'person_id' => $other, 'expires_on' => '2027-06-22' ) ), $this->links->pending() );
		$this->expectError( 'asm_account_not_linked', 403, fn() => $this->portal->profile() );
		$this->user = 9;
		self::assertSame( array(), $this->links->pending() );
		$this->user = 8;
		$this->user = 9;
		$this->expectError( 'asm_not_found', 404, fn() => $this->links->confirm( $other ) );
		$this->user = 0;
		$this->expectError( 'rest_not_logged_in', 401, fn() => $this->links->confirm( $other ) );
		$this->user = 8;
		$this->expectError( 'asm_not_found', 404, fn() => $this->links->confirm( $person ) );
		self::assertSame( array( 'status' => 'linked' ), $this->links->confirm( $other ) );
		self::assertSame( 'Bob', $this->portal->profile()['first_name'] );
		$this->expectError( 'asm_not_found', 404, fn() => $this->links->confirm( $other ) );
	}

	public function test_link_rules_and_expiry(): void {
		[ $person ] = $this->member( 'Ada', 7 );
		$this->expectError( 'asm_person_linked', 409, fn() => $this->links->propose( $person, 8 ) );
		$this->expectError( 'asm_person_linked', 409, fn() => $this->links->verify( $person, 8 ) );
		$free = $this->memberships->get( $this->memberships->apply( array( 'first_name' => 'Bob', 'last_name' => 'Roe', 'type_id' => $this->memberships->types()[0]['id'], 'start_date' => '2028-01-01' ) ) )['person_id'];
		$this->expectError( 'asm_account_already_linked', 409, fn() => $this->links->propose( $free, 7 ) );
		$this->expectError( 'asm_not_found', 404, fn() => $this->links->propose( $free, 500 ) );
		$this->links->propose( $free, 8 );
		$this->today = '2027-06-23';
		$this->user  = 8;
		$this->expectError( 'asm_not_found', 404, fn() => $this->links->confirm( $free ) );
		$this->user = 5;
		$this->expectError( 'rest_forbidden', 403, fn() => $this->links->propose( $free, 6 ) );
		$this->expectError( 'rest_forbidden', 403, fn() => $this->links->verify( $free, 6 ) );
	}

	public function test_owner_sees_only_own_data_and_edits_contact_only(): void {
		[ , $first ] = $this->member( 'Ada', 7 );
		$this->member( 'Bob', 8 );
		$this->user = 7;
		self::assertSame( 'Ada', $this->portal->profile()['first_name'] );
		$profile = $this->portal->updateProfile( array( 'phone' => '0102030405' ) );
		self::assertSame( array( 'Ada', '0102030405' ), array( $profile['first_name'], $profile['phone'] ) );
		$this->expectError( 'asm_invalid_input', 400, fn() => $this->portal->updateProfile( array( 'last_name' => 'Hacker' ) ) );
		$this->expectError( 'asm_invalid_input', 400, fn() => $this->portal->updateProfile( array() ) );
		$list = $this->portal->memberships( 1, 10 );
		self::assertSame( array( 1, $first ), array( $list['total'], $list['items'][0]['id'] ) );
		$dues = $this->portal->dues( 1, 10 );
		self::assertSame( array( 1, 2000 ), array( count( $dues['items'] ), $dues['items'][0]['balance_cents'] ) );
		$this->user = 0;
		$this->expectError( 'rest_not_logged_in', 401, fn() => $this->portal->profile() );
	}

	public function test_due_detail_is_restricted_to_its_linked_owner_and_reflects_payments(): void {
		[ , $ada ] = $this->member( 'Ada', 7 );
		[ , $bob ] = $this->member( 'Bob', 8 );
		$ada_due   = $this->memberships->get( $ada )['due']['id'];
		$bob_due   = $this->memberships->get( $bob )['due']['id'];
		$controller = new PortalController( $this->portal, $this->links );
		RestTestState::$routes = array();
		$controller->register();
		$route = RestTestState::$routes['/me/dues/(?P<id>\d+)'][0];
		self::assertSame( 'GET', $route['methods'] );
		self::assertSame( 1, $route['args']['id']['minimum'] );
		RestTestState::$user = 0;
		self::assertSame( 401, ( $route['permission_callback'] )()->get_error_data()['status'] );
		RestTestState::$user = 7;
		self::assertTrue( ( $route['permission_callback'] )() );

		$this->user = 7;
		$request = new WP_REST_Request( array( 'id' => $ada_due ) );
		$detail = ( $route['callback'] )( $request );
		self::assertSame( array( $ada_due, 2000, 0, 2000, 'en_retard', array() ), array( $detail['id'], $detail['amount_cents'], $detail['paid_cents'], $detail['balance_cents'], $detail['status'], $detail['payments'] ) );
		self::assertSame( 404, $controller->due( new WP_REST_Request( array( 'id' => $bob_due ) ) )->get_error_data()['status'] );
		self::assertSame( 404, $controller->due( new WP_REST_Request( array( 'id' => 999999 ) ) )->get_error_data()['status'] );

		$this->user = self::ADMIN;
		$payment = $this->payments->record( $ada_due, array( 'amount_cents' => 500, 'method' => 'cheque', 'payment_date' => '2027-06-15', 'operation_key' => 'due-detail-payment' ) );
		$this->user = 7;
		$detail = $controller->due( $request );
		self::assertSame( array( 500, 1500, $payment['id'] ), array( $detail['paid_cents'], $detail['balance_cents'], $detail['payments'][0]['id'] ) );
		$this->user = 9;
		self::assertSame( 403, $controller->due( $request )->get_error_data()['status'] );
		$this->user = 0;
		self::assertSame( 401, $controller->due( $request )->get_error_data()['status'] );
	}

	public function test_renewal_creates_an_undecided_request_and_refuses_overlaps(): void {
		[ , $first ] = $this->member( 'Ada', 7 );
		$type        = $this->memberships->get( $first )['type_id'];
		$this->user  = 7;
		$this->expectError( 'asm_period_overlap', 409, fn() => $this->portal->renew( array( 'type_id' => $type, 'start_date' => '2027-06-01' ) ) );
		$this->expectError( 'asm_invalid_input', 400, fn() => $this->portal->renew( array( 'type_id' => $type, 'start_date' => '2028-01-01', 'amount_cents' => 1 ) ) );
		$renewal = $this->portal->renew( array( 'type_id' => $type, 'start_date' => '2028-01-01' ) );
		self::assertSame( array( 'demande', 2000, '2028-12-31', null ), array( $renewal['status'], $renewal['amount_cents'], $renewal['end_date'], $renewal['due'] ) );
		self::assertSame( 2, $this->portal->memberships( 1, 10 )['total'] );
		$this->user = 1;
		$this->memberships->updateType( $type, array( 'active' => false ) );
		$this->user = 7;
		$this->expectError( 'asm_type_unavailable', 400, fn() => $this->portal->renew( array( 'type_id' => $type, 'start_date' => '2030-01-01' ) ) );
	}

	public function test_receipts_belong_to_their_owner(): void {
		[ $ada ] = $this->member( 'Ada', 7 );
		[ $bob ] = $this->member( 'Bob', 8 );
		$ids     = array();
		foreach ( $this->payments->dues( null, 1, 10 )['items'] as $due ) {
			$ids[ $due['person_id'] ] = $this->payments->record( $due['id'], array( 'amount_cents' => 500, 'method' => 'cheque', 'payment_date' => '2027-01-10', 'operation_key' => 'payment-due-' . $due['id'] ) )['id'];
		}
		$this->user = 7;
		self::assertSame( 'Ada', $this->payments->receipt( $ids[ $ada ] )['person']['first_name'] );
		$this->expectError( 'asm_not_found', 404, fn() => $this->payments->receipt( $ids[ $bob ] ) );
		$this->user = 9;
		$this->expectError( 'rest_forbidden', 403, fn() => $this->payments->receipt( $ids[ $ada ] ) );
		$this->user = 0;
		$this->expectError( 'rest_not_logged_in', 401, fn() => $this->payments->receipt( $ids[ $ada ] ) );
		$this->user = 1;
		self::assertSame( 'Bob', $this->payments->receipt( $ids[ $bob ] )['person']['first_name'] );
	}
}

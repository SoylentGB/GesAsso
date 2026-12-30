<?php
/**
 * Pure membership rules: periods, statuses and CSV.
 *
 * @package AssoManager
 */

namespace AssoManager\Tests\Members;

use AssoManager\Members\Balance;
use AssoManager\Members\MembersException;
use AssoManager\Members\MembershipStatus;
use AssoManager\Members\PeopleCsv;
use AssoManager\Members\Period;
use PHPUnit\Framework\TestCase;

final class DomainRulesTest extends TestCase {
	public function test_periods_have_inclusive_bounds_and_clamped_month_ends(): void {
		self::assertSame( '2027-12-31', Period::endFor( '2027-01-01', 12 ) );
		self::assertSame( '2027-09-14', Period::endFor( '2026-09-15', 12 ) );
		self::assertSame( '2027-02-27', Period::endFor( '2027-01-31', 1 ) );
		self::assertTrue( Period::overlaps( '2027-01-01', '2027-12-31', '2027-12-31', '2028-12-30' ) );
		self::assertFalse( Period::overlaps( '2027-01-01', '2027-12-31', '2028-01-01', '2028-12-31' ) );
		self::assertFalse( Period::isDate( '2027-02-30' ) );
		self::assertFalse( Period::isDate( '2027-2-3' ) );
	}

	public function test_invalid_duration_is_refused(): void {
		$this->expectException( MembersException::class );
		Period::endFor( '2027-01-01', 0 );
	}

	public function test_acceptance_and_effective_statuses_follow_dates(): void {
		self::assertSame( 'en_attente_paiement', MembershipStatus::afterAcceptance( 2000, '2027-01-01', '2027-06-01' ) );
		self::assertSame( 'active', MembershipStatus::afterAcceptance( 0, '2027-01-01', '2027-01-01' ) );
		self::assertSame( 'validee', MembershipStatus::afterAcceptance( 0, '2027-01-02', '2027-01-01' ) );
		self::assertSame( 'active', MembershipStatus::effective( 'validee', '2027-01-01', '2027-12-31', '2027-12-31' ) );
		self::assertSame( 'expiree', MembershipStatus::effective( 'active', '2027-01-01', '2027-12-31', '2028-01-01' ) );
		self::assertSame( 'en_attente_paiement', MembershipStatus::effective( 'en_attente_paiement', '2027-01-01', '2027-12-31', '2030-01-01' ) );
		self::assertSame( 'refusee', MembershipStatus::effective( 'refusee', '2027-01-01', '2027-12-31', '2027-06-01' ) );
	}

	public function test_refused_and_cancelled_requests_cannot_be_reactivated(): void {
		foreach ( array( 'refusee', 'annulee', 'expiree' ) as $final ) {
			foreach ( MembershipStatus::ALL as $to ) {
				self::assertFalse( MembershipStatus::canTransition( $final, $to ) );
			}
		}
		self::assertTrue( MembershipStatus::canTransition( 'demande', 'refusee' ) );
		self::assertFalse( MembershipStatus::canTransition( 'demande', 'annulee' ) );
	}

	public function test_csv_export_neutralizes_formulas_and_round_trips(): void {
		$csv  = PeopleCsv::export( array( array( 'member_number' => 'M1', 'first_name' => '=HYPERLINK("x")', 'last_name' => 'Doe, Jr', 'email' => 'a@example.org', 'phone' => '+33 1 23 45 67 89', 'address' => "1 rue\nA" ) ) );
		self::assertStringContainsString( "'=HYPERLINK", $csv );
		$rows = PeopleCsv::parse( $csv );
		self::assertNull( $rows[0]['error'] );
		self::assertSame( '=HYPERLINK("x")', $rows[0]['data']['first_name'] );
		self::assertSame( '+33 1 23 45 67 89', $rows[0]['data']['phone'] );
		self::assertSame( "1 rue\nA", $rows[0]['data']['address'] );
	}

	public function test_csv_rows_are_validated_independently_and_headers_are_strict(): void {
		$rows = PeopleCsv::parse( "member_number,first_name,last_name,email,phone,address\n,Ada,Lovelace,ada@example.org,,\n,,NoFirst,,,\n,Bad,Mail,not-an-email,,\n,Short,Row\n" );
		self::assertNull( $rows[0]['error'] );
		self::assertSame( 'invalid_values', $rows[1]['error'] );
		self::assertSame( 'invalid_values', $rows[2]['error'] );
		self::assertSame( 'invalid_columns', $rows[3]['error'] );
		$this->expectException( MembersException::class );
		PeopleCsv::parse( "first_name,last_name\nAda,Lovelace\n" );
	}

	public function test_balance_statuses_follow_their_priority(): void {
		$paid     = array( 'amount_cents' => 500, 'status' => 'confirme' );
		$refunded = array( 'amount_cents' => 500, 'status' => 'rembourse' );
		$cases    = array(
			array( 2000, array(), 'en_attente', 'en_attente_paiement', '2027-02-01' ),
			array( 2000, array( $paid ), 'partielle', 'en_attente_paiement', '2027-02-01' ),
			array( 2000, array( $paid ), 'en_retard', 'en_attente_paiement', '2027-02-02' ),
			array( 500, array( $paid ), 'payee', 'active', '2027-02-02' ),
			array( 0, array(), 'payee', 'active', '2027-02-02' ),
			array( 2000, array( $refunded ), 'remboursee', 'en_attente_paiement', '2027-02-01' ),
			array( 2000, array( $paid ), 'annulee', 'annulee', '2027-02-01' ),
		);
		foreach ( $cases as [ $amount, $payments, $expected, $membership, $today ] ) {
			self::assertSame( $expected, Balance::summarize( $amount, $payments, '2027-02-01', $membership, $today )['status'] );
		}
		self::assertTrue( Balance::summarize( 2000, array( $refunded ), '2027-02-01', 'active', '2027-03-01' )['late'] );
		self::assertSame( 1500, Balance::summarize( 2000, array( $paid, $refunded ), '2027-02-01', 'active', '2027-01-01' )['balance_cents'] );
		self::assertSame( 'expiree', MembershipStatus::afterSettlement( '2025-01-01', '2025-12-31', '2027-01-01' ) );
	}
}

<?php
/**
 * Annual finance reporting query behavior.
 *
 * @package AssoManager
 */

namespace AssoManager\Tests\Database;

use AssoManager\Audit\AuditLogger;
use AssoManager\Database\Migrations\CreateFinanceTables;
use AssoManager\Finance\FinanceRepository;
use AssoManager\Finance\FinanceService;
use AssoManager\Members\Access;
use AssoManager\Members\MembersException;
use AssoManager\Members\Transaction;
use AssoManager\Security\AuthorizationServiceInterface;
use PHPUnit\Framework\TestCase;
use wpdb;

use function AssoManager\Tests\database;

final class FinanceReportTest extends TestCase {
	private wpdb $db;
	private FinanceRepository $repository;
	private int $euro_account;
	private int $dollar_account;

	protected function setUp(): void {
		$this->db         = database( 'asmfinance_' . bin2hex( random_bytes( 6 ) ) . '_' );
		$this->repository = new FinanceRepository( $this->db );
		( new CreateFinanceTables( $this->db ) )->up();
		$this->euro_account = (int) $this->db->get_var( $this->db->prepare( 'SELECT id FROM %i WHERE account_key = %s', $this->db->prefix . 'asm_financial_accounts', 'principal' ) );
		$this->db->insert(
			$this->db->prefix . 'asm_financial_accounts',
			array(
				'account_key'           => 'usd-' . bin2hex( random_bytes( 8 ) ),
				'label'                 => 'Compte USD',
				'type'                  => 'banque',
				'currency'              => 'USD',
				'opening_balance_cents' => 0,
				'active'                => 1,
				'is_default'            => 0,
				'created_at'            => gmdate( 'Y-m-d H:i:s' ),
				'updated_at'            => gmdate( 'Y-m-d H:i:s' ),
			)
		);
		$this->dollar_account = (int) $this->db->insert_id;
		$this->movement( $this->euro_account, 'recette', 1000, '2024-01-01', 'Cotisations' );
		$this->movement( $this->euro_account, 'depense', 250, '2024-12-31', null );
		$this->movement( $this->dollar_account, 'recette', 500, '2024-06-15', 'Cotisations' );
		$this->movement( $this->euro_account, 'recette', 999, '2025-01-01', 'Cotisations' );
	}

	protected function tearDown(): void {
		foreach ( array( 'asm_transactions', 'asm_financial_accounts' ) as $suffix ) {
			$this->db->query( $this->db->prepare( 'DROP TABLE IF EXISTS %i', $this->db->prefix . $suffix ) );
		}
		$this->db->close();
	}

	public function test_annual_summary_bounds_results_and_keeps_currencies_separate(): void {
		$summary = $this->repository->annualSummary( 2024 );

		self::assertSame(
			array(
				array( 'currency' => 'EUR', 'direction' => 'depense', 'category' => null, 'movement_count' => 1, 'amount_cents' => 250 ),
				array( 'currency' => 'EUR', 'direction' => 'recette', 'category' => 'Cotisations', 'movement_count' => 1, 'amount_cents' => 1000 ),
				array( 'currency' => 'USD', 'direction' => 'recette', 'category' => 'Cotisations', 'movement_count' => 1, 'amount_cents' => 500 ),
			),
			$summary
		);
		$transactions = $this->repository->annualTransactions( 2024 );
		self::assertCount( 3, $transactions );
		self::assertSame( '2024-01-01', $transactions[0]['transaction_date'] );
		self::assertSame( '2024-12-31', $transactions[2]['transaction_date'] );
	}

	public function test_service_requires_finance_permission_and_returns_currency_totals(): void {
		$actor = 7;
		$authorization = $this->createMock( AuthorizationServiceInterface::class );
		$authorization->method( 'can' )->willReturnCallback( static fn( int $user, string $capability ): bool => 7 === $user && 'asm_manage_payments' === $capability );
		$service = new FinanceService(
			$this->repository,
			new Transaction( $this->db ),
			new Access(
				$authorization,
				function () use ( &$actor ): int {
					return $actor;
				}
			),
			new AuditLogger( $this->db ),
			static fn(): string => '2026-03-01'
		);

		$report = $service->annualSummary( 2024 );
		self::assertSame(
			array(
				array( 'currency' => 'EUR', 'income_cents' => 1000, 'expense_cents' => 250, 'net_cents' => 750 ),
				array( 'currency' => 'USD', 'income_cents' => 500, 'expense_cents' => 0, 'net_cents' => 500 ),
			),
			$report['currencies']
		);
		self::assertSame( 'Sans catégorie', $report['categories'][0]['category'] );

		try {
			$service->annualSummary( 2027 );
			self::fail( 'A future reporting year was accepted.' );
		} catch ( MembersException $error ) {
			self::assertSame( 400, $error->status );
		}

		$actor = 0;
		try {
			$service->annualCsv( 2024 );
			self::fail( 'An unauthenticated reporting request was accepted.' );
		} catch ( MembersException $error ) {
			self::assertSame( 401, $error->status );
		}
	}

	private function movement( int $account_id, string $direction, int $amount, string $date, ?string $category ): void {
		$this->db->insert(
			$this->db->prefix . 'asm_transactions',
			array(
				'account_id'       => $account_id,
				'direction'        => $direction,
				'amount_cents'     => $amount,
				'transaction_date' => $date,
				'description'      => 'Test movement',
				'category'         => $category,
				'source'           => 'manuel',
				'source_event'     => 'saisie',
				'created_at'       => gmdate( 'Y-m-d H:i:s' ),
			)
		);
	}
}

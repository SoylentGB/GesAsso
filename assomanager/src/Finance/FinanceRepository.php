<?php
/**
 * Persistence for finance accounts and movements.
 *
 * @package AssoManager
 */

namespace AssoManager\Finance;

use AssoManager\Members\MembersException;
use RuntimeException;
use wpdb;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Finance data must be read without stale cache.

final class FinanceRepository {
	/** @param wpdb $db WordPress database connection. */
	public function __construct( private wpdb $db ) {
	}

	/** @return list<array<string, mixed>> Accounts with a calculated balance. */
	public function accounts(): array {
		$rows = $this->db->get_results(
			$this->db->prepare(
				'SELECT a.*, a.opening_balance_cents + COALESCE(SUM(CAST(CASE WHEN t.direction = %s THEN t.amount_cents ELSE -t.amount_cents END AS SIGNED)), 0) AS balance_cents
				FROM %i a LEFT JOIN %i t ON t.account_id = a.id GROUP BY a.id ORDER BY a.id',
				'recette',
				$this->table( 'asm_financial_accounts' ),
				$this->table( 'asm_transactions' )
			),
			ARRAY_A
		);
		$this->check();
		return array_map( array( $this, 'presentAccount' ), is_array( $rows ) ? $rows : array() );
	}

	/** @param array<string, mixed> $data Validated account fields. */
	public function insertAccount( array $data ): int {
		$now = gmdate( 'Y-m-d H:i:s' );
		if ( ! empty( $data['is_default'] ) && false === $this->db->query( $this->db->prepare( 'UPDATE %i SET is_default = 0', $this->table( 'asm_financial_accounts' ) ) ) ) {
			throw new RuntimeException( 'Cannot update the default finance account.' );
		}
		if ( 1 !== $this->db->insert( $this->table( 'asm_financial_accounts' ), $data + array( 'created_at' => $now, 'updated_at' => $now ) ) ) {
			throw new RuntimeException( 'Cannot save finance account.' );
		}
		return (int) $this->db->insert_id;
	}

	/**
	 * List movements, newest first.
	 *
	 * @return array{items:list<array<string, mixed>>,total:int}
	 */
	public function transactions( int $page, int $per_page ): array {
		$table = $this->table( 'asm_transactions' );
		$total = (int) $this->db->get_var( $this->db->prepare( 'SELECT COUNT(*) FROM %i', $table ) );
		$rows  = $this->db->get_results(
			$this->db->prepare(
				'SELECT * FROM %i ORDER BY transaction_date DESC, id DESC LIMIT %d OFFSET %d',
				$table,
				$per_page,
				( $page - 1 ) * $per_page
			),
			ARRAY_A
		);
		$this->check();
		return array(
			'items' => array_map( array( $this, 'presentTransaction' ), is_array( $rows ) ? $rows : array() ),
			'total' => $total,
		);
	}

	/**
	 * Summarize income and expenses by currency and category for one calendar year.
	 *
	 * @return list<array{currency:string,direction:string,category:?string,movement_count:int,amount_cents:int}>
	 */
	public function annualSummary( int $year ): array {
		$rows = $this->db->get_results(
			$this->db->prepare(
				'SELECT a.currency, t.direction, t.category, COUNT(*) AS movement_count, SUM(t.amount_cents) AS amount_cents
				FROM %i t INNER JOIN %i a ON a.id = t.account_id
				WHERE t.transaction_date >= %s AND t.transaction_date < %s
				GROUP BY a.currency, t.direction, t.category
				ORDER BY a.currency, t.direction, t.category',
				$this->table( 'asm_transactions' ),
				$this->table( 'asm_financial_accounts' ),
				sprintf( '%04d-01-01', $year ),
				sprintf( '%04d-01-01', $year + 1 )
			),
			ARRAY_A
		);
		$this->check();
		return array_map(
			static fn( array $row ): array => array(
				'currency'       => (string) $row['currency'],
				'direction'      => (string) $row['direction'],
				'category'       => null === $row['category'] ? null : (string) $row['category'],
				'movement_count' => (int) $row['movement_count'],
				'amount_cents'   => (int) $row['amount_cents'],
			),
			is_array( $rows ) ? $rows : array()
		);
	}

	/**
	 * Return the movements to export for one calendar year.
	 *
	 * @return list<array<string, mixed>>
	 */
	public function annualTransactions( int $year ): array {
		$rows = $this->db->get_results(
			$this->db->prepare(
				'SELECT t.transaction_date, t.reference, t.description, t.direction, t.amount_cents, a.currency, a.label AS account_label,
					t.category, t.project, t.section, t.document_id
				FROM %i t INNER JOIN %i a ON a.id = t.account_id
				WHERE t.transaction_date >= %s AND t.transaction_date < %s
				ORDER BY t.transaction_date, t.id',
				$this->table( 'asm_transactions' ),
				$this->table( 'asm_financial_accounts' ),
				sprintf( '%04d-01-01', $year ),
				sprintf( '%04d-01-01', $year + 1 )
			),
			ARRAY_A
		);
		$this->check();
		return is_array( $rows ) ? $rows : array();
	}

	/** @param array<string, mixed> $data Validated movement fields. */
	public function insertManualTransaction( array $data ): int {
		$active = $this->db->get_var(
			$this->db->prepare(
				'SELECT active FROM %i WHERE id = %d FOR UPDATE',
				$this->table( 'asm_financial_accounts' ),
				$data['account_id']
			)
		);
		$this->check();
		if ( null === $active ) {
			throw MembersException::notFound();
		}
		if ( 1 !== (int) $active ) {
			throw MembersException::conflict( 'asm_finance_account_inactive' );
		}
		return $this->insertTransaction( $data + array( 'source' => 'manuel', 'source_id' => null, 'source_event' => 'saisie' ) );
	}

	/** @return array<string, mixed>|null */
	public function transaction( int $id ): ?array {
		$row = $this->db->get_row(
			$this->db->prepare( 'SELECT * FROM %i WHERE id = %d', $this->table( 'asm_transactions' ), $id ),
			ARRAY_A
		);
		$this->check();
		return is_array( $row ) ? $this->presentTransaction( $row ) : null;
	}

	/** Change account availability without removing its financial history. */
	public function setAccountActive( int $id, bool $active ): void {
		$account = $this->db->get_row(
			$this->db->prepare(
				'SELECT active, is_default FROM %i WHERE id = %d FOR UPDATE',
				$this->table( 'asm_financial_accounts' ),
				$id
			),
			ARRAY_A
		);
		$this->check();
		if ( ! is_array( $account ) ) {
			throw MembersException::notFound();
		}
		if ( ! $active && 1 === (int) $account['is_default'] ) {
			throw MembersException::conflict( 'asm_default_account_active' );
		}
		if ( false === $this->db->update( $this->table( 'asm_financial_accounts' ), array( 'active' => $active ? 1 : 0, 'updated_at' => gmdate( 'Y-m-d H:i:s' ) ), array( 'id' => $id ) ) ) {
			throw new RuntimeException( 'Cannot update finance account.' );
		}
	}

	/** Record a confirmed membership payment as an income on the default account. */
	public function recordMembershipPayment( int $payment_id, int $amount_cents, string $date, ?string $reference ): int {
		$account_id = $this->db->get_var(
			$this->db->prepare(
				'SELECT id FROM %i WHERE active = 1 AND is_default = 1 ORDER BY id LIMIT 1 FOR UPDATE',
				$this->table( 'asm_financial_accounts' )
			)
		);
		$this->check();
		if ( null === $account_id ) {
			throw new RuntimeException( 'No active default finance account.' );
		}
		return $this->insertTransaction(
			array(
				'account_id'      => (int) $account_id,
				'direction'       => 'recette',
				'amount_cents'    => $amount_cents,
				'transaction_date'=> $date,
				'reference'       => $reference,
				'description'     => 'Paiement de cotisation',
				'category'        => 'Cotisations',
				'source'          => 'cotisation',
				'source_id'       => $payment_id,
				'source_event'    => 'paiement',
			)
		);
	}

	/** Record a refund as a compensating expense on the account used for the payment. */
	public function recordMembershipRefund( int $payment_id, int $amount_cents, string $date, ?string $reference ): int {
		$account_id = $this->db->get_var(
			$this->db->prepare(
				'SELECT account_id FROM %i WHERE source = %s AND source_id = %d AND source_event = %s FOR UPDATE',
				$this->table( 'asm_transactions' ),
				'cotisation',
				$payment_id,
				'paiement'
			)
		);
		$this->check();
		if ( null === $account_id ) {
			$account_id = $this->db->get_var(
				$this->db->prepare(
					'SELECT id FROM %i WHERE active = 1 AND is_default = 1 ORDER BY id LIMIT 1 FOR UPDATE',
					$this->table( 'asm_financial_accounts' )
				)
			);
			$this->check();
			if ( null === $account_id ) {
				throw new RuntimeException( 'Cannot find an account for the refund movement.' );
			}
		}
		return $this->insertTransaction(
			array(
				'account_id'       => (int) $account_id,
				'direction'        => 'depense',
				'amount_cents'     => $amount_cents,
				'transaction_date' => $date,
				'reference'        => $reference,
				'description'      => 'Remboursement de cotisation',
				'category'         => 'Remboursements',
				'source'           => 'cotisation',
				'source_id'        => $payment_id,
				'source_event'     => 'remboursement',
			)
		);
	}

	/** @param array<string, mixed> $data Validated movement fields. */
	private function insertTransaction( array $data ): int {
		if ( 1 !== $this->db->insert( $this->table( 'asm_transactions' ), $data + array( 'created_at' => gmdate( 'Y-m-d H:i:s' ) ) ) ) {
			throw new RuntimeException( 'Cannot save finance movement.' );
		}
		return (int) $this->db->insert_id;
	}

	private function table( string $name ): string {
		return $this->db->prefix . $name;
	}

	private function check(): void {
		if ( '' !== $this->db->last_error ) {
			throw new RuntimeException( 'Cannot read finance data.' );
		}
	}

	/** @param array<string, mixed> $row @return array<string, mixed> */
	private function presentAccount( array $row ): array {
		foreach ( array( 'id', 'opening_balance_cents', 'balance_cents' ) as $key ) {
			$row[ $key ] = (int) $row[ $key ];
		}
		$row['active']     = 1 === (int) $row['active'];
		$row['is_default'] = 1 === (int) $row['is_default'];
		return $row;
	}

	/** @param array<string, mixed> $row @return array<string, mixed> */
	private function presentTransaction( array $row ): array {
		foreach ( array( 'id', 'account_id', 'amount_cents' ) as $key ) {
			$row[ $key ] = (int) $row[ $key ];
		}
		$row['document_id'] = null === $row['document_id'] ? null : (int) $row['document_id'];
		$row['source_id']   = null === $row['source_id'] ? null : (int) $row['source_id'];
		$row['reconciled']  = 1 === (int) $row['reconciled'];
		return $row;
	}
}

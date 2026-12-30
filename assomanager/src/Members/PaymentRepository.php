<?php
/**
 * Persistence of dues' payments and financial aggregates.
 *
 * @package AssoManager
 */

namespace AssoManager\Members;

use RuntimeException;
use wpdb;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Domain repositories read and write uncached transactional data.

final class PaymentRepository {
	/** @param wpdb $db WordPress database connection. */
	public function __construct( private wpdb $db ) {
	}

	/**
	 * Read a due, optionally locking it.
	 *
	 * @param int  $id Due ID.
	 * @param bool $lock Whether to lock the row.
	 * @return array<string, mixed>|null
	 */
	public function due( int $id, bool $lock = false ): ?array {
		return $this->row( 'asm_dues', $id, $lock );
	}

	/**
	 * Paginated dues, newest first.
	 *
	 * @param int|null $membership_id Membership filter.
	 * @param int      $page Page, from 1.
	 * @param int      $per_page Page size.
	 * @return array{items: list<array<string, mixed>>, total: int}
	 */
	public function dues( ?int $membership_id, int $page, int $per_page ): array {
		$where = null === $membership_id ? '1=1' : 'membership_id = %d';
		$args  = null === $membership_id ? array( $this->t( 'asm_dues' ) ) : array( $this->t( 'asm_dues' ), $membership_id );
		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders -- Constant clauses; values are placeholders.
		$total = (int) $this->db->get_var( $this->db->prepare( "SELECT COUNT(*) FROM %i WHERE {$where}", $args ) );
		$rows  = $this->db->get_results( $this->db->prepare( "SELECT * FROM %i WHERE {$where} ORDER BY id DESC LIMIT %d OFFSET %d", array_merge( $args, array( $per_page, ( $page - 1 ) * $per_page ) ) ), ARRAY_A );
		// phpcs:enable
		$this->check();
		return array(
			'items' => is_array( $rows ) ? $rows : array(),
			'total' => $total,
		);
	}

	/**
	 * Read a payment, optionally locking it.
	 *
	 * @param int  $id Payment ID.
	 * @param bool $lock Whether to lock the row.
	 * @return array<string, mixed>|null
	 */
	public function payment( int $id, bool $lock = false ): ?array {
		return $this->row( 'asm_payments', $id, $lock );
	}

	/**
	 * Every payment of a due, oldest first.
	 *
	 * @param int $due_id Due ID.
	 * @return list<array<string, mixed>>
	 */
	public function forDue( int $due_id ): array {
		$rows = $this->db->get_results( $this->db->prepare( 'SELECT * FROM %i WHERE due_id = %d ORDER BY id', $this->t( 'asm_payments' ), $due_id ), ARRAY_A );
		$this->check();
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Record a confirmed payment.
	 *
	 * @param array<string, mixed> $data Validated fields.
	 * @return int New ID.
	 */
	public function insert( array $data ): int {
		$now = gmdate( 'Y-m-d H:i:s' );
		if ( 1 !== $this->db->insert( $this->t( 'asm_payments' ), $data + array( 'status' => 'confirme', 'created_at' => $now, 'updated_at' => $now ) ) ) {
			throw new RuntimeException( 'Cannot save payment.' );
		}
		return (int) $this->db->insert_id;
	}

	/**
	 * Keep the trace of a payment while marking it refunded.
	 *
	 * @param int $id Payment ID.
	 */
	public function markRefunded( int $id ): void {
		$now = gmdate( 'Y-m-d H:i:s' );
		if ( false === $this->db->update( $this->t( 'asm_payments' ), array( 'status' => 'rembourse', 'refunded_at' => $now, 'updated_at' => $now ), array( 'id' => $id ) ) ) {
			throw new RuntimeException( 'Cannot refund payment.' );
		}
	}

	/**
	 * Totals over dues of memberships that are not cancelled.
	 *
	 * @param string $today Local date.
	 * @return array{expected_cents:int, paid_cents:int, balance_cents:int, overdue_count:int}
	 */
	public function totals( string $today ): array {
		$row = $this->db->get_row(
			$this->db->prepare(
				'SELECT COALESCE(SUM(d.amount_cents),0) AS expected, COALESCE(SUM(LEAST(p.paid, d.amount_cents)),0) AS paid, COALESCE(SUM(CASE WHEN d.amount_cents > COALESCE(p.paid,0) AND d.due_date < %s THEN 1 ELSE 0 END),0) AS overdue FROM %i d INNER JOIN %i m ON m.id = d.membership_id AND m.status <> %s LEFT JOIN (SELECT due_id, SUM(amount_cents) AS paid FROM %i WHERE status = %s GROUP BY due_id) p ON p.due_id = d.id',
				$today,
				$this->t( 'asm_dues' ),
				$this->t( 'asm_memberships' ),
				MembershipStatus::CANCELLED,
				$this->t( 'asm_payments' ),
				'confirme'
			),
			ARRAY_A
		);
		$this->check();
		$expected = is_array( $row ) ? (int) $row['expected'] : 0;
		$paid     = is_array( $row ) ? (int) $row['paid'] : 0;
		return array(
			'expected_cents' => $expected,
			'paid_cents'     => $paid,
			'balance_cents'  => max( 0, $expected - $paid ),
			'overdue_count'  => is_array( $row ) ? (int) $row['overdue'] : 0,
		);
	}

	private function t( string $name ): string {
		return $this->db->prefix . $name;
	}

	private function check(): void {
		if ( '' !== $this->db->last_error ) {
			throw new RuntimeException( 'Cannot read payments.' );
		}
	}

	/** @return array<string, mixed>|null */
	private function row( string $table, int $id, bool $lock ): ?array {
		$row = $this->db->get_row( $this->db->prepare( 'SELECT * FROM %i WHERE id = %d' . ( $lock ? ' FOR UPDATE' : '' ), $this->t( $table ), $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Constant lock clause.
		$this->check();
		return is_array( $row ) ? $row : null;
	}
}

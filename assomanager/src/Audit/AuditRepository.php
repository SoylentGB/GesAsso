<?php
/**
 * Restricted audit journal access and retention.
 *
 * @package AssoManager
 */

namespace AssoManager\Audit;

use InvalidArgumentException;
use RuntimeException;
use wpdb;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Audit reads and retention must reflect the database directly.

final class AuditRepository {
	/** @param wpdb $db WordPress database connection. */
	public function __construct( private wpdb $db ) {
	}

	/**
	 * Read a bounded page in reverse insertion order.
	 *
	 * @param int $limit Maximum rows, from 1 to 100.
	 * @param int $offset Number of rows to skip.
	 * @return list<array<string, mixed>>
	 */
	public function latest( int $limit = 50, int $offset = 0 ): array {
		$this->authorize();
		if ( $limit < 1 || $limit > 100 || $offset < 0 ) {
			throw new InvalidArgumentException( 'Invalid audit pagination.' );
		}
		$rows = $this->db->get_results(
			$this->db->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT %d OFFSET %d', $this->db->prefix . 'asm_audit_logs', $limit, $offset ),
			ARRAY_A
		);
		if ( '' !== $this->db->last_error || ! is_array( $rows ) ) {
			throw new RuntimeException( 'Cannot read audit events.' );
		}
		return $rows;
	}

	/**
	 * Explicitly remove records older than the chosen retention period.
	 *
	 * @param int $days Retention in days, from 1 to 36500.
	 * @return int Number removed.
	 */
	public function purgeOlderThan( int $days ): int {
		$this->authorize();
		if ( $days < 1 || $days > 36500 ) {
			throw new InvalidArgumentException( 'Invalid audit retention period.' );
		}
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - $days * 86400 );
		$result = $this->db->query(
			$this->db->prepare( 'DELETE FROM %i WHERE created_at < %s', $this->db->prefix . 'asm_audit_logs', $cutoff )
		);
		if ( false === $result ) {
			throw new RuntimeException( 'Cannot purge audit events.' );
		}
		return $result;
	}

	/** Restrict both reading and retention management at the service boundary. */
	private function authorize(): void {
		if ( ! current_user_can( 'asm_manage_settings' ) ) {
			throw new RuntimeException( 'Not authorized to access audit events.' );
		}
	}
}

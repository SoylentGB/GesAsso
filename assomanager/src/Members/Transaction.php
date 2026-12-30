<?php
/**
 * Atomic unit of work on InnoDB tables.
 *
 * @package AssoManager
 */

namespace AssoManager\Members;

use RuntimeException;
use Throwable;
use wpdb;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Transaction control requires direct database access.

final class Transaction {
	/** @param wpdb $db WordPress database connection. */
	public function __construct( private wpdb $db ) {
	}

	/**
	 * Run a callback atomically; any exception rolls back every write, including audit.
	 *
	 * @template T
	 * @param callable():T $work Work to perform.
	 * @return T
	 * @throws RuntimeException When the transaction cannot start or commit.
	 * @throws Throwable Re-thrown after rollback.
	 */
	public function run( callable $work ): mixed {
		if ( false === $this->db->query( 'START TRANSACTION' ) ) {
			throw new RuntimeException( 'Cannot start transaction.' );
		}
		try {
			$result = $work();
			if ( false === $this->db->query( 'COMMIT' ) ) {
				throw new RuntimeException( 'Cannot commit transaction.' );
			}
			return $result;
		} catch ( Throwable $error ) {
			$this->db->query( 'ROLLBACK' );
			throw $error;
		}
	}
}

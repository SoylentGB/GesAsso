<?php
/**
 * Durable success receipts with connection-scoped execution locks.
 *
 * @package AssoManager
 */

namespace AssoManager\Events;

use RuntimeException;
use wpdb;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Idempotency receipts and locks require uncached, serialized database access.

final class DatabaseEventConsumptionStore implements EventConsumptionStoreInterface {
	/**
	 * Configure the receipt connection.
	 *
	 * @param wpdb $db WordPress database connection.
	 */
	public function __construct( private wpdb $db ) {
	}

	/** {@inheritDoc} */
	public function consume( string $consumer_id, string $event_id, callable $consumer ): void {
		$database = $this->db->get_var( 'SELECT DATABASE()' );
		if ( ! is_string( $database ) || '' === $database ) {
			throw new RuntimeException( 'Cannot identify the event database.' );
		}
		$key  = hash( 'sha256', strlen( $consumer_id ) . ':' . $consumer_id . $event_id );
		$lock = 'ase:' . substr( hash( 'sha256', $database . ':' . $this->db->prefix . ':' . $key ), 0, 60 );
		// GET_LOCK is reentrant on the same connection; reject nested consumers.
		$owner = $this->db->get_var( $this->db->prepare( 'SELECT IS_USED_LOCK(%s)', $lock ) );
		if ( null !== $owner || '1' !== (string) $this->db->get_var( $this->db->prepare( 'SELECT GET_LOCK(%s, 0)', $lock ) ) ) {
			throw new RuntimeException( 'Event consumer lock unavailable; retry later.' );
		}
		try {
			$connection = (string) $this->db->get_var( 'SELECT CONNECTION_ID()' );
			$this->assert_lock( $lock, $connection );
			$table = $this->db->prefix . 'asm_event_consumptions';
			$found = $this->db->get_var( $this->db->prepare( 'SELECT consumption_key FROM %i WHERE consumption_key = %s', $table, $key ) );
			if ( '' !== $this->db->last_error ) {
				throw new RuntimeException( 'Cannot read event consumption receipt.' );
			}
			if ( null !== $found ) {
				return;
			}
			$this->assert_lock( $lock, $connection );
			$consumer();
			$this->assert_lock( $lock, $connection );
			if ( 1 !== $this->db->query(
				$this->db->prepare(
					'INSERT INTO %i (consumption_key, completed_at) VALUES (%s, %s)',
					$table,
					$key,
					gmdate( 'Y-m-d H:i:s' )
				)
			) ) {
				throw new RuntimeException( 'Cannot save event consumption receipt.' );
			}
		} finally {
			$this->db->get_var( $this->db->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
	}

	/**
	 * Refuse success if wpdb reconnected and lost serialization.
	 *
	 * @param string $lock Lock name.
	 * @param string $connection Original connection identifier.
	 * @return void
	 * @throws RuntimeException When the execution lock is lost.
	 */
	private function assert_lock( string $lock, string $connection ): void {
		$owner   = $this->db->get_var( $this->db->prepare( 'SELECT IS_USED_LOCK(%s)', $lock ) );
		$current = $this->db->get_var( 'SELECT CONNECTION_ID()' );
		if ( '' === $connection || $connection !== (string) $owner || $connection !== (string) $current ) {
			throw new RuntimeException( 'Event consumer connection or lock lost; retry later.' );
		}
	}
}

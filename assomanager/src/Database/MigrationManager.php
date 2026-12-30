<?php
/**
 * Serialized, resumable database migrations.
 *
 * @package AssoManager
 */

namespace AssoManager\Database;

use InvalidArgumentException;
use RuntimeException;
use Throwable;
use wpdb;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Schema changes and their journal require uncached database access.

final class MigrationManager {
	/**
	 * Configure the connection and the trusted migration catalogue.
	 *
	 * @param wpdb  $db WordPress database connection.
	 * @param array $migrations Trusted, version-keyed migrations.
	 * @phpstan-param array<string, MigrationInterface> $migrations
	 * @throws InvalidArgumentException When a version identifier is invalid.
	 */
	public function __construct( private wpdb $db, private array $migrations ) {
		foreach ( $migrations as $version => $migration ) {
			if ( ! preg_match( '/^[0-9]{12}_[A-Z][A-Za-z0-9]*$/D', $version ) || strlen( $version ) > 191 ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Internal diagnostic, never rendered directly.
				throw new InvalidArgumentException( "Invalid migration version: {$version}" );
			}
		}
		ksort( $this->migrations, SORT_STRING );
	}

	/**
	 * Apply pending migrations, retaining every attempt for diagnosis.
	 *
	 * A connection-scoped advisory lock survives DDL implicit commits and is
	 * released by the server if the process disconnects. No expiry can allow a
	 * second worker to overlap a slow migration.
	 *
	 * @return void
	 * @throws MigrationLockException When another runner owns the lock.
	 * @throws RuntimeException When a migration or database operation fails.
	 */
	public function migrate(): void {
		$database = $this->db->get_var( 'SELECT DATABASE()' );
		if ( ! is_string( $database ) || '' === $database ) {
			throw new RuntimeException( 'Cannot identify the migration database.' );
		}
		$lock = 'asm:' . substr( hash( 'sha256', $database . ':' . $this->db->prefix ), 0, 60 );
		// GET_LOCK is reentrant on the same connection; reject nested managers.
		$owner = $this->db->get_var( $this->db->prepare( 'SELECT IS_USED_LOCK(%s)', $lock ) );
		if ( null !== $owner || '1' !== (string) $this->db->get_var( $this->db->prepare( 'SELECT GET_LOCK(%s, 0)', $lock ) ) ) {
			throw new MigrationLockException( 'Migration lock unavailable; retry later.' );
		}
		try {
			$connection = (string) $this->db->get_var( 'SELECT CONNECTION_ID()' );
			$this->assert_lock( $lock, $connection );
			$this->create_history();
			$table = $this->db->prefix . 'asm_migrations';
			$this->execute(
				$this->db->prepare(
					'UPDATE %i SET status = %s, finished_at = %s, error = %s WHERE status = %s',
					$table,
					'interrupted',
					gmdate( 'Y-m-d H:i:s' ),
					'Previous attempt interrupted; retrying the idempotent migration.',
					'running'
				)
			);
			$applied = $this->db->get_col( $this->db->prepare( 'SELECT version FROM %i WHERE status = %s', $table, 'applied' ) );
			if ( '' !== $this->db->last_error ) {
				throw new RuntimeException( 'Cannot read migration history.' );
			}
			foreach ( $this->migrations as $version => $migration ) {
				if ( in_array( $version, $applied, true ) ) {
					continue;
				}
				$this->assert_lock( $lock, $connection );
				$this->execute(
					$this->db->prepare(
						'INSERT INTO %i (version, status, started_at) VALUES (%s, %s, %s)',
						$table,
						$version,
						'running',
						gmdate( 'Y-m-d H:i:s' )
					)
				);
				$attempt = $this->db->insert_id;
				if ( $attempt < 1 ) {
					throw new RuntimeException( 'Cannot identify migration attempt.' );
				}
				$this->assert_lock( $lock, $connection );
				try {
					$migration->up();
				} catch ( Throwable $error ) {
					// A lost connection must leave the attempt pending for recovery.
					$this->assert_lock( $lock, $connection );
					try {
						$this->finish( $attempt, 'failed', $error->getMessage() );
					} catch ( RuntimeException $journal_error ) {
						// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Validated version in an internal diagnostic, never rendered directly.
						throw new RuntimeException( "Migration failed and could not be recorded: {$version}", 0, $error );
					}
					// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Validated version in an internal diagnostic, never rendered directly.
					throw new RuntimeException( "Migration failed: {$version}", 0, $error );
				}
				$this->assert_lock( $lock, $connection );
				$this->finish( $attempt, 'applied', null );
			}
		} finally {
			$this->db->get_var( $this->db->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
	}

	/**
	 * Bootstrap the journal under the same lock as all schema changes.
	 *
	 * @return void
	 */
	private function create_history(): void {
		$table   = $this->db->prefix . 'asm_migrations';
		$charset = $this->db->get_charset_collate();
		$this->execute(
			$this->db->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Charset/collation comes exclusively from wpdb.
				"CREATE TABLE IF NOT EXISTS %i (
					id bigint unsigned NOT NULL AUTO_INCREMENT,
					version varchar(191) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
					status varchar(16) NOT NULL,
					started_at datetime NOT NULL,
					finished_at datetime NULL,
					error text NULL,
					PRIMARY KEY (id),
					KEY version_status (version, status)
				) ENGINE=InnoDB {$charset}",
				$table
			)
		);
	}

	/**
	 * Refuse to continue if wpdb reconnected and lost the advisory lock.
	 *
	 * @param string $lock Lock name.
	 * @param string $connection Original connection identifier.
	 * @return void
	 * @throws RuntimeException When the connection no longer owns the lock.
	 */
	private function assert_lock( string $lock, string $connection ): void {
		$owner   = $this->db->get_var( $this->db->prepare( 'SELECT IS_USED_LOCK(%s)', $lock ) );
		$current = $this->db->get_var( 'SELECT CONNECTION_ID()' );
		if ( '' === $connection || $connection !== (string) $owner || $connection !== (string) $current ) {
			throw new RuntimeException( 'Migration connection or lock lost; retry later.' );
		}
	}

	/**
	 * Complete a journal entry, refusing silent write failures.
	 *
	 * @param int         $attempt Journal row identifier.
	 * @param string      $status Terminal status.
	 * @param string|null $error Failure detail for maintenance only.
	 * @return void
	 * @throws RuntimeException When the journal row cannot be updated.
	 */
	private function finish( int $attempt, string $status, ?string $error ): void {
		$result = $this->db->update(
			$this->db->prefix . 'asm_migrations',
			array(
				'status'      => $status,
				'finished_at' => gmdate( 'Y-m-d H:i:s' ),
				'error'       => $error,
			),
			array( 'id' => $attempt ),
			array( '%s', '%s', '%s' ),
			array( '%d' )
		);
		if ( 1 !== $result ) {
			throw new RuntimeException( 'Cannot complete migration history.' );
		}
	}

	/**
	 * Execute an already prepared statement.
	 *
	 * @param string $sql Prepared SQL.
	 * @return void
	 * @throws RuntimeException When the database rejects the statement.
	 */
	private function execute( string $sql ): void {
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- All callers prepare identifiers and values.
		if ( false === $this->db->query( $sql ) ) {
			throw new RuntimeException( 'Migration database operation failed.' );
		}
	}
}

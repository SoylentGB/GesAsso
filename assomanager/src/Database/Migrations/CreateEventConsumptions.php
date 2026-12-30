<?php
/**
 * Persistent internal event consumption receipts.
 *
 * @package AssoManager
 */

namespace AssoManager\Database\Migrations;

use AssoManager\Database\MigrationInterface;
use RuntimeException;
use wpdb;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Versioned schema changes require direct database access.

final class CreateEventConsumptions implements MigrationInterface {
	/**
	 * Configure the schema connection.
	 *
	 * @param wpdb $db WordPress database connection.
	 */
	public function __construct( private wpdb $db ) {
	}

	/**
	 * Create receipts without removing previously completed consumptions.
	 *
	 * @return void
	 * @throws RuntimeException When the table cannot be created.
	 */
	public function up(): void {
		$charset = $this->db->get_charset_collate();
		if ( false === $this->db->query(
			$this->db->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Charset/collation comes exclusively from wpdb.
				"CREATE TABLE IF NOT EXISTS %i (
					id bigint unsigned NOT NULL AUTO_INCREMENT,
					consumption_key char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
					completed_at datetime NOT NULL,
					PRIMARY KEY (id),
					UNIQUE KEY consumption_key (consumption_key)
				) ENGINE=InnoDB {$charset}",
				$this->db->prefix . 'asm_event_consumptions'
			)
		) ) {
			throw new RuntimeException( 'Cannot create event consumption table.' );
		}
	}

	/**
	 * Preserve idempotency receipts until explicit maintenance.
	 *
	 * @return void
	 * @throws RuntimeException Always; removing receipts permits redelivery.
	 */
	public function down(): void {
		throw new RuntimeException( 'Event receipt removal requires an explicit maintenance procedure.' );
	}
}

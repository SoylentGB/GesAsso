<?php
/**
 * Initial persistent module state.
 *
 * @package AssoManager
 */

namespace AssoManager\Database\Migrations;

use AssoManager\Database\MigrationInterface;
use RuntimeException;
use wpdb;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Versioned schema changes cannot use the Options API or a cache.

final class CreateCoreTables implements MigrationInterface {
	/**
	 * @param wpdb $db WordPress database connection.
	 */
	public function __construct( private wpdb $db ) {
	}

	/** @return void */
	public function up(): void {
		$charset = $this->db->get_charset_collate();
		$result  = $this->db->query(
			$this->db->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Charset/collation comes exclusively from wpdb.
				"CREATE TABLE IF NOT EXISTS %i (
					id bigint unsigned NOT NULL AUTO_INCREMENT,
					module_id varchar(191) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
					enabled tinyint unsigned NOT NULL,
					updated_at datetime NOT NULL,
					PRIMARY KEY (id),
					UNIQUE KEY module_id (module_id)
				) ENGINE=InnoDB {$charset}",
				$this->db->prefix . 'asm_modules'
			)
		);
		if ( false === $result ) {
			throw new RuntimeException( 'Cannot create module state table.' );
		}
	}

	/** @return void */
	public function down(): void {
		throw new RuntimeException( 'Core table removal requires a backed-up, explicit maintenance procedure.' );
	}
}

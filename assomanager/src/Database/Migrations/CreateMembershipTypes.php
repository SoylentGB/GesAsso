<?php
/**
 * Membership type table.
 *
 * @package AssoManager
 */

namespace AssoManager\Database\Migrations;

use AssoManager\Database\MigrationInterface;
use RuntimeException;
use wpdb;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Versioned schema changes cannot use the Options API or a cache.

final class CreateMembershipTypes implements MigrationInterface {
	/** @param wpdb $db WordPress database connection. */
	public function __construct( private wpdb $db ) {
	}

	/**
	 * Create the table without discarding existing types.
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
					label varchar(191) NOT NULL,
					default_amount_cents bigint unsigned NOT NULL,
					duration_months smallint unsigned NOT NULL,
					active tinyint unsigned NOT NULL,
					created_at datetime NOT NULL,
					updated_at datetime NOT NULL,
					PRIMARY KEY (id),
					KEY active (active)
				) ENGINE=InnoDB {$charset}",
				$this->db->prefix . 'asm_membership_types'
			)
		) ) {
			throw new RuntimeException( 'Cannot create membership type table.' );
		}
	}

	/**
	 * Preserve membership history on rollback.
	 *
	 * @return void
	 * @throws RuntimeException Always.
	 */
	public function down(): void {
		throw new RuntimeException( 'Membership type removal requires an explicit maintenance procedure.' );
	}
}

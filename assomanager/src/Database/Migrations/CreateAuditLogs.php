<?php
/**
 * Persistent audit journal.
 *
 * @package AssoManager
 */

namespace AssoManager\Database\Migrations;

use AssoManager\Database\MigrationInterface;
use RuntimeException;
use wpdb;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Versioned schema changes require direct database access.

final class CreateAuditLogs implements MigrationInterface {
	/** @param wpdb $db WordPress database connection. */
	public function __construct( private wpdb $db ) {
	}

	/** Create the journal without modifying existing records. */
	public function up(): void {
		$charset = $this->db->get_charset_collate();
		if ( false === $this->db->query(
			$this->db->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Charset/collation comes exclusively from wpdb.
				"CREATE TABLE IF NOT EXISTS %i (
					id bigint unsigned NOT NULL AUTO_INCREMENT,
					event_type varchar(64) NOT NULL,
					actor_user_id bigint unsigned DEFAULT NULL,
					entity_type varchar(32) NOT NULL,
					entity_id bigint unsigned DEFAULT NULL,
					action varchar(32) NOT NULL,
					context text NOT NULL,
					created_at datetime NOT NULL,
					correlation_id char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
					PRIMARY KEY (id),
					KEY entity (entity_type, entity_id),
					KEY actor (actor_user_id),
					KEY created_at (created_at)
				) ENGINE=InnoDB {$charset}",
				$this->db->prefix . 'asm_audit_logs'
			)
		) ) {
			throw new RuntimeException( 'Cannot create audit log table.' );
		}
	}

	/** Preserve the journal on rollback. */
	public function down(): void {
		throw new RuntimeException( 'Audit log removal requires an explicit maintenance procedure.' );
	}
}

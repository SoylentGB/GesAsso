<?php
/**
 * Intranet spaces, tasks and member announcements.
 *
 * @package AssoManager
 */

namespace AssoManager\Database\Migrations;

use AssoManager\Database\MigrationInterface;
use RuntimeException;
use wpdb;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Versioned schema changes require direct database access.

final class CreateIntranetAndCommunication implements MigrationInterface {
	/** @param wpdb $db WordPress database connection. */
	public function __construct( private wpdb $db ) {
	}

	/** Create feature tables without discarding existing records. */
	public function up(): void {
		$charset = $this->db->get_charset_collate();
		$tables  = array(
			'asm_spaces' => 'id bigint unsigned NOT NULL AUTO_INCREMENT,
				name varchar(191) NOT NULL,
				description text NOT NULL,
				status varchar(12) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
				created_by bigint unsigned NOT NULL,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY (id),
				KEY status_name (status, name)',
			'asm_space_access' => 'space_id bigint unsigned NOT NULL,
				user_id bigint unsigned NOT NULL,
				created_at datetime NOT NULL,
				PRIMARY KEY (space_id, user_id),
				KEY user_space (user_id, space_id)',
			'asm_tasks' => 'id bigint unsigned NOT NULL AUTO_INCREMENT,
				space_id bigint unsigned NOT NULL,
				title varchar(191) NOT NULL,
				description text NOT NULL,
				responsible_user_id bigint unsigned DEFAULT NULL,
				due_date date DEFAULT NULL,
				priority varchar(8) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
				status varchar(12) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
				created_by bigint unsigned NOT NULL,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY (id),
				KEY space_status_updated (space_id, status, updated_at),
				KEY responsible_status (responsible_user_id, status)',
			'asm_task_participants' => 'task_id bigint unsigned NOT NULL,
				user_id bigint unsigned NOT NULL,
				created_at datetime NOT NULL,
				PRIMARY KEY (task_id, user_id),
				KEY user_task (user_id, task_id)',
			'asm_announcements' => 'id bigint unsigned NOT NULL AUTO_INCREMENT,
				space_id bigint unsigned DEFAULT NULL,
				title varchar(191) NOT NULL,
				content text NOT NULL,
				status varchar(12) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
				created_by bigint unsigned NOT NULL,
				published_at datetime DEFAULT NULL,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY (id),
				KEY space_status_published (space_id, status, published_at)',
		);
		foreach ( $tables as $name => $definition ) {
			if ( false === $this->db->query(
				$this->db->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Static schema definitions and wpdb charset only.
					"CREATE TABLE IF NOT EXISTS %i ( {$definition} ) ENGINE=InnoDB {$charset}",
					$this->db->prefix . $name
				)
			) ) {
				throw new RuntimeException( 'Cannot create intranet and communication tables.' );
			}
		}
	}

	/** Preserve intranet and communication records on rollback. */
	public function down(): void {
		throw new RuntimeException( 'Intranet and communication removal requires a backed-up, explicit maintenance procedure.' );
	}
}

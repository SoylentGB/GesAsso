<?php
/**
 * Sections, roles, mandates, asynchronous jobs and notifications.
 *
 * @package AssoManager
 */

namespace AssoManager\Database\Migrations;

use AssoManager\Database\MigrationInterface;
use RuntimeException;
use wpdb;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Versioned schema changes require direct database access.

final class CreateOrganizationJobsAndNotifications implements MigrationInterface {
	/** @param wpdb $db WordPress database connection. */
	public function __construct( private wpdb $db ) {
	}

	/** Create the tables idempotently without discarding existing records. */
	public function up(): void {
		$charset = $this->db->get_charset_collate();
		$tables  = array(
			'asm_sections'        => 'id bigint unsigned NOT NULL AUTO_INCREMENT,
				section_key varchar(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
				name varchar(191) NOT NULL,
				description text NOT NULL,
				parent_id bigint unsigned DEFAULT NULL,
				status varchar(12) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY (id),
				UNIQUE KEY section_key (section_key),
				KEY status_name (status, name),
				KEY parent (parent_id)',
			'asm_person_sections' => 'id bigint unsigned NOT NULL AUTO_INCREMENT,
				person_id bigint unsigned NOT NULL,
				section_id bigint unsigned NOT NULL,
				start_date date NOT NULL,
				end_date date DEFAULT NULL,
				created_at datetime NOT NULL,
				PRIMARY KEY (id),
				UNIQUE KEY person_section_start (person_id, section_id, start_date),
				KEY section_period (section_id, start_date, end_date)',
			'asm_roles'           => 'id bigint unsigned NOT NULL AUTO_INCREMENT,
				role_key varchar(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
				label varchar(191) NOT NULL,
				scope varchar(12) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
				active tinyint unsigned NOT NULL DEFAULT 1,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY (id),
				UNIQUE KEY role_key (role_key),
				KEY active_scope (active, scope)',
			'asm_person_roles'    => 'id bigint unsigned NOT NULL AUTO_INCREMENT,
				person_id bigint unsigned NOT NULL,
				role_id bigint unsigned NOT NULL,
				section_id bigint unsigned DEFAULT NULL,
				start_date date NOT NULL,
				end_date date DEFAULT NULL,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY (id),
				KEY person_period (person_id, start_date, end_date),
				KEY role_period (role_id, start_date, end_date),
				KEY section_id (section_id)',
			'asm_jobs'            => 'id bigint unsigned NOT NULL AUTO_INCREMENT,
				job_type varchar(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
				job_key varchar(191) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
				payload longtext NOT NULL,
				status varchar(12) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
				run_at datetime NOT NULL,
				attempts smallint unsigned NOT NULL DEFAULT 0,
				max_attempts smallint unsigned NOT NULL DEFAULT 3,
				locked_until datetime DEFAULT NULL,
				locked_by varchar(64) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
				last_error text DEFAULT NULL,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY (id),
				UNIQUE KEY job_key (job_key),
				KEY status_run (status, run_at),
				KEY type_status (job_type, status)',
			'asm_notifications'   => 'id bigint unsigned NOT NULL AUTO_INCREMENT,
				recipient_user_id bigint unsigned NOT NULL,
				notification_key varchar(191) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
				type varchar(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
				title varchar(191) NOT NULL,
				body text NOT NULL,
				link varchar(255) DEFAULT NULL,
				read_at datetime DEFAULT NULL,
				created_at datetime NOT NULL,
				PRIMARY KEY (id),
				UNIQUE KEY recipient_key (recipient_user_id, notification_key),
				KEY recipient_read_created (recipient_user_id, read_at, created_at)',
		);
		foreach ( $tables as $name => $definition ) {
			if ( false === $this->db->query(
				$this->db->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Static schema definitions and wpdb charset only.
					"CREATE TABLE IF NOT EXISTS %i ( {$definition} ) ENGINE=InnoDB {$charset}",
					$this->db->prefix . $name
				)
			) ) {
				throw new RuntimeException( 'Cannot create organization, jobs and notifications tables.' );
			}
		}
	}

	/** Preserve organizational records on rollback. */
	public function down(): void {
		throw new RuntimeException( 'Organization, jobs and notifications removal requires a backed-up, explicit maintenance procedure.' );
	}
}

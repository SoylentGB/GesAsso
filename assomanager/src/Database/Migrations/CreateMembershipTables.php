<?php
/**
 * People, memberships, dues, payments and idempotent operations.
 *
 * @package AssoManager
 */

namespace AssoManager\Database\Migrations;

use AssoManager\Database\MigrationInterface;
use RuntimeException;
use wpdb;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Versioned schema changes require direct database access.

final class CreateMembershipTables implements MigrationInterface {
	/** @param wpdb $db WordPress database connection. */
	public function __construct( private wpdb $db ) {
	}

	/** Create the tables without modifying existing records; repeatable after a partial run. */
	public function up(): void {
		$tables = array(
			'asm_people'           => 'id bigint unsigned NOT NULL AUTO_INCREMENT,
				member_number varchar(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
				wp_user_id bigint unsigned DEFAULT NULL,
				first_name varchar(100) NOT NULL,
				last_name varchar(100) NOT NULL,
				email varchar(190) DEFAULT NULL,
				phone varchar(32) DEFAULT NULL,
				address text DEFAULT NULL,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY (id),
				UNIQUE KEY member_number (member_number),
				UNIQUE KEY wp_user_id (wp_user_id),
				KEY name (last_name, first_name),
				KEY email (email)',
			'asm_membership_types' => 'id bigint unsigned NOT NULL AUTO_INCREMENT,
				label varchar(191) NOT NULL,
				default_amount_cents bigint unsigned NOT NULL,
				duration_months smallint unsigned NOT NULL,
				active tinyint unsigned NOT NULL,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY (id),
				KEY active (active)',
			'asm_memberships'      => 'id bigint unsigned NOT NULL AUTO_INCREMENT,
				person_id bigint unsigned NOT NULL,
				type_id bigint unsigned NOT NULL,
				start_date date NOT NULL,
				end_date date NOT NULL,
				amount_cents int unsigned NOT NULL,
				status varchar(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
				decided_at datetime DEFAULT NULL,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY (id),
				KEY person_period (person_id, start_date, end_date),
				KEY status (status)',
			'asm_dues'             => 'id bigint unsigned NOT NULL AUTO_INCREMENT,
				membership_id bigint unsigned NOT NULL,
				amount_cents int unsigned NOT NULL,
				due_date date NOT NULL,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY (id),
				UNIQUE KEY membership_id (membership_id),
				KEY due_date (due_date)',
			'asm_payments'         => 'id bigint unsigned NOT NULL AUTO_INCREMENT,
				due_id bigint unsigned NOT NULL,
				amount_cents int unsigned NOT NULL,
				method varchar(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
				payment_date date NOT NULL,
				reference varchar(100) DEFAULT NULL,
				status varchar(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
				refunded_at datetime DEFAULT NULL,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY (id),
				KEY due_status (due_id, status)',
			'asm_account_links'    => 'person_id bigint unsigned NOT NULL,
				wp_user_id bigint unsigned NOT NULL,
				proposed_by bigint unsigned NOT NULL,
				expires_on date NOT NULL,
				created_at datetime NOT NULL,
				PRIMARY KEY (person_id),
				KEY wp_user_id (wp_user_id)',
			'asm_operations'       => 'id bigint unsigned NOT NULL AUTO_INCREMENT,
				operation_key varchar(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
				type varchar(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
				fingerprint char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
				result_id bigint unsigned NOT NULL,
				created_at datetime NOT NULL,
				PRIMARY KEY (id),
				UNIQUE KEY operation_key (operation_key)',
		);
		$charset = $this->db->get_charset_collate();
		foreach ( $tables as $name => $definition ) {
			if ( false === $this->db->query(
				$this->db->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Static definitions and wpdb charset only.
					"CREATE TABLE IF NOT EXISTS %i ( {$definition} ) ENGINE=InnoDB {$charset}",
					$this->db->prefix . $name
				)
			) ) {
				throw new RuntimeException( 'Cannot create membership tables.' );
			}
		}
		if ( false === $this->db->query(
			$this->db->prepare(
				'ALTER TABLE %i MODIFY label varchar(191) NOT NULL, MODIFY default_amount_cents bigint unsigned NOT NULL',
				$this->db->prefix . 'asm_membership_types'
			)
		) ) {
			throw new RuntimeException( 'Cannot update membership type table.' );
		}
	}

	/** Preserve financial and personal history on rollback. */
	public function down(): void {
		throw new RuntimeException( 'Membership table removal requires a backed-up, explicit maintenance procedure.' );
	}
}

<?php
/**
 * Finance accounts and simple, immutable movements.
 *
 * @package AssoManager
 */

namespace AssoManager\Database\Migrations;

use AssoManager\Database\MigrationInterface;
use RuntimeException;
use wpdb;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Versioned schema changes require direct database access.

final class CreateFinanceTables implements MigrationInterface {
	/** @param wpdb $db WordPress database connection. */
	public function __construct( private wpdb $db ) {
	}

	/** Create finance tables and a usable default account idempotently. */
	public function up(): void {
		$charset = $this->db->get_charset_collate();
		$tables  = array(
			'asm_financial_accounts' => 'id bigint unsigned NOT NULL AUTO_INCREMENT,
				account_key varchar(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
				label varchar(191) NOT NULL,
				type varchar(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
				currency char(3) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
				opening_balance_cents bigint NOT NULL DEFAULT 0,
				active tinyint unsigned NOT NULL DEFAULT 1,
				is_default tinyint unsigned NOT NULL DEFAULT 0,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY (id),
				UNIQUE KEY account_key (account_key),
				KEY active_default (active, is_default)',
			'asm_transactions'        => 'id bigint unsigned NOT NULL AUTO_INCREMENT,
				account_id bigint unsigned NOT NULL,
				direction varchar(8) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
				amount_cents bigint unsigned NOT NULL,
				transaction_date date NOT NULL,
				reference varchar(100) DEFAULT NULL,
				description varchar(191) NOT NULL,
				category varchar(100) DEFAULT NULL,
				project varchar(191) DEFAULT NULL,
				section varchar(191) DEFAULT NULL,
				document_id bigint unsigned DEFAULT NULL,
				source varchar(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
				source_id bigint unsigned DEFAULT NULL,
				source_event varchar(12) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
				reconciled tinyint unsigned NOT NULL DEFAULT 0,
				created_at datetime NOT NULL,
				PRIMARY KEY (id),
				UNIQUE KEY source_event (source, source_id, source_event),
				KEY account_date (account_id, transaction_date, id),
				KEY category (category)',
		);
		foreach ( $tables as $name => $definition ) {
			if ( false === $this->db->query(
				$this->db->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Static definitions and wpdb charset only.
					"CREATE TABLE IF NOT EXISTS %i ( {$definition} ) ENGINE=InnoDB {$charset}",
					$this->db->prefix . $name
				)
			) ) {
				throw new RuntimeException( 'Cannot create finance tables.' );
			}
		}
		$accounts = $this->db->prefix . 'asm_financial_accounts';
		if ( false === $this->db->query(
			$this->db->prepare(
				'INSERT INTO %i (account_key, label, type, currency, opening_balance_cents, active, is_default, created_at, updated_at)
				SELECT %s, %s, %s, %s, 0, 1, 1, %s, %s
				WHERE NOT EXISTS (SELECT 1 FROM %i WHERE account_key = %s)',
				$accounts,
				'principal',
				'Compte principal',
				'interne',
				'EUR',
				gmdate( 'Y-m-d H:i:s' ),
				gmdate( 'Y-m-d H:i:s' ),
				$accounts,
				'principal'
			)
		) ) {
			throw new RuntimeException( 'Cannot initialize the default finance account.' );
		}
	}

	/** Preserve financial history on rollback. */
	public function down(): void {
		throw new RuntimeException( 'Finance table removal requires an explicit maintenance procedure.' );
	}
}

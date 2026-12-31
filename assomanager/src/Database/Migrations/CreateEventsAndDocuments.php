<?php
/**
 * Events, registrations, documents and explicit resource access.
 *
 * @package AssoManager
 */

namespace AssoManager\Database\Migrations;

use AssoManager\Database\MigrationInterface;
use RuntimeException;
use wpdb;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Versioned schema changes require direct database access.

final class CreateEventsAndDocuments implements MigrationInterface {
	/** @param wpdb $db WordPress database connection. */
	public function __construct( private wpdb $db ) {
	}

	/** Create feature tables without discarding existing records. */
	public function up(): void {
		$charset = $this->db->get_charset_collate();
		$tables  = array(
			'asm_events'            => 'id bigint unsigned NOT NULL AUTO_INCREMENT,
				title varchar(191) NOT NULL,
				description text NOT NULL,
				event_type varchar(64) NOT NULL,
				organizer varchar(191) NOT NULL,
				starts_at_utc datetime NOT NULL,
				ends_at_utc datetime NOT NULL,
				timezone varchar(64) NOT NULL,
				location varchar(191) NOT NULL,
				capacity int unsigned DEFAULT NULL,
				amount_cents int unsigned NOT NULL DEFAULT 0,
				currency char(3) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT \'EUR\',
				conditions text NOT NULL,
				visibility varchar(8) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
				status varchar(12) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY (id),
				KEY visibility_status_start (visibility, status, starts_at_utc),
				KEY status_start (status, starts_at_utc)',
			'asm_event_access'      => 'event_id bigint unsigned NOT NULL,
				user_id bigint unsigned NOT NULL,
				created_at datetime NOT NULL,
				PRIMARY KEY (event_id, user_id),
				KEY user_event (user_id, event_id)',
			'asm_registrations'     => 'id bigint unsigned NOT NULL AUTO_INCREMENT,
				event_id bigint unsigned NOT NULL,
				person_id bigint unsigned NOT NULL,
				status varchar(12) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY (id),
				UNIQUE KEY event_person (event_id, person_id),
				KEY event_status (event_id, status),
				KEY person_status (person_id, status)',
			'asm_documents'         => 'id bigint unsigned NOT NULL AUTO_INCREMENT,
				file_path varchar(255) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
				file_name varchar(191) NOT NULL,
				mime_type varchar(127) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
				size_bytes bigint unsigned NOT NULL,
				author_user_id bigint unsigned NOT NULL,
				owner_person_id bigint unsigned DEFAULT NULL,
				category varchar(100) DEFAULT NULL,
				folder varchar(191) DEFAULT NULL,
				module varchar(64) DEFAULT NULL,
				project varchar(191) DEFAULT NULL,
				section varchar(191) DEFAULT NULL,
				confidentiality varchar(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
				retain_until date DEFAULT NULL,
				status varchar(12) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY (id),
				UNIQUE KEY file_path (file_path),
				KEY owner_status (owner_person_id, status),
				KEY category_status (category, status),
				KEY created_at (created_at)',
			'asm_document_access'  => 'document_id bigint unsigned NOT NULL,
				user_id bigint unsigned NOT NULL,
				created_at datetime NOT NULL,
				PRIMARY KEY (document_id, user_id),
				KEY user_document (user_id, document_id)',
			'asm_event_documents'  => 'event_id bigint unsigned NOT NULL,
				document_id bigint unsigned NOT NULL,
				created_at datetime NOT NULL,
				PRIMARY KEY (event_id, document_id),
				KEY document_event (document_id, event_id)',
		);
		foreach ( $tables as $name => $definition ) {
			if ( false === $this->db->query(
				$this->db->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Static schema definitions and wpdb charset only.
					"CREATE TABLE IF NOT EXISTS %i ( {$definition} ) ENGINE=InnoDB {$charset}",
					$this->db->prefix . $name
				)
			) ) {
				throw new RuntimeException( 'Cannot create events and documents tables.' );
			}
		}
	}

	/** Preserve events, registrations and document metadata on rollback. */
	public function down(): void {
		throw new RuntimeException( 'Events and documents removal requires a backed-up, explicit maintenance procedure.' );
	}
}

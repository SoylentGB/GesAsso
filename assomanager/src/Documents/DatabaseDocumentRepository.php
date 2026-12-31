<?php
/**
 * Persistent document catalogue and access grants.
 *
 * @package AssoManager
 */

namespace AssoManager\Documents;

use AssoManager\Files\PrivateFile;
use RuntimeException;
use wpdb;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Document visibility must use uncached access data.

final class DatabaseDocumentRepository {
	/** @param wpdb $db WordPress database connection. */
	public function __construct( private wpdb $db ) {
	}

	/** @param array<string,mixed> $data @param list<int> $users */
	public function insert( array $data, array $users ): int {
		$now = gmdate( 'Y-m-d H:i:s' );
		if ( 1 !== $this->db->insert( $this->table( 'asm_documents' ), $data + array( 'created_at' => $now, 'updated_at' => $now ) ) ) {
			throw new RuntimeException( 'Cannot save document.' );
		}
		$id = (int) $this->db->insert_id;
		$this->setAccess( $id, $users );
		return $id;
	}

	/** @return array{items:list<array<string,mixed>>,total:int} */
	public function listing( int $page, int $per_page, int $user_id, bool $manager ): array {
		$table = $this->table( 'asm_documents' );
		$where = 'status = %s';
		$args  = array( 'active' );
		if ( ! $manager ) {
			$where .= ' AND (owner_person_id IN (SELECT id FROM %i WHERE wp_user_id = %d) OR id IN (SELECT document_id FROM %i WHERE user_id = %d))';
			array_push( $args, $this->table( 'asm_people' ), $user_id, $this->table( 'asm_document_access' ), $user_id );
		}
		$total = (int) $this->db->get_var( $this->db->prepare( "SELECT COUNT(*) FROM %i WHERE {$where}", array_merge( array( $table ), $args ) ) );
		$rows  = $this->db->get_results(
			$this->db->prepare(
				"SELECT id, file_name, mime_type, size_bytes, author_user_id, category, folder, module, project, section, confidentiality, retain_until, status, created_at FROM %i WHERE {$where} ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d",
				array_merge( array( $table ), $args, array( $per_page, ( $page - 1 ) * $per_page ) )
			),
			ARRAY_A
		);
		$this->check();
		return array( 'items' => array_map( array( $this, 'present' ), is_array( $rows ) ? $rows : array() ), 'total' => $total );
	}

	/** @return array<string,mixed>|null */
	public function find( int $id ): ?array {
		$row = $this->db->get_row(
			$this->db->prepare( 'SELECT id, file_name, mime_type, size_bytes, author_user_id, owner_person_id, category, folder, module, project, section, confidentiality, retain_until, status, created_at FROM %i WHERE id = %d', $this->table( 'asm_documents' ), $id ),
			ARRAY_A
		);
		$this->check();
		return is_array( $row ) ? $this->present( $row ) : null;
	}

	/** @return array<string,mixed>|null */
	public function resource( int $id ): ?array {
		$row = $this->db->get_row(
			$this->db->prepare(
				'SELECT d.id, d.file_path, d.file_name, d.owner_person_id, d.status, p.wp_user_id AS owner_user_id
				FROM %i d LEFT JOIN %i p ON p.id = d.owner_person_id WHERE d.id = %d',
				$this->table( 'asm_documents' ),
				$this->table( 'asm_people' ),
				$id
			),
			ARRAY_A
		);
		$this->check();
		if ( ! is_array( $row ) ) {
			return null;
		}
		$users = $this->db->get_col( $this->db->prepare( 'SELECT user_id FROM %i WHERE document_id = %d', $this->table( 'asm_document_access' ), $id ) );
		$this->check();
		return array(
			'id' => (int) $row['id'],
			'file_path' => (string) $row['file_path'],
			'file_name' => (string) $row['file_name'],
			'owner_user_id' => null === $row['owner_user_id'] ? null : (int) $row['owner_user_id'],
			'allowed_user_ids' => array_map( 'intval', is_array( $users ) ? $users : array() ),
			'available' => 'active' === $row['status'],
		);
	}

	/** @return PrivateFile|null */
	public function privateFile( int $id ): ?PrivateFile {
		$row = $this->resource( $id );
		if ( null === $row ) {
			return null;
		}
		return new PrivateFile( $row['file_path'], $row['file_name'], $row, $row['available'] );
	}

	public function deactivate( int $id ): void {
		if ( false === $this->db->update( $this->table( 'asm_documents' ), array( 'status' => 'inactive', 'updated_at' => gmdate( 'Y-m-d H:i:s' ) ), array( 'id' => $id, 'status' => 'active' ) ) ) {
			throw new RuntimeException( 'Cannot update document.' );
		}
		$this->check();
	}

	public function personExists( int $person_id ): bool {
		$found = $this->db->get_var( $this->db->prepare( 'SELECT id FROM %i WHERE id = %d', $this->table( 'asm_people' ), $person_id ) );
		$this->check();
		return null !== $found;
	}

	public function personLinked( int $person_id ): bool {
		$found = $this->db->get_var( $this->db->prepare( 'SELECT id FROM %i WHERE id = %d AND wp_user_id IS NOT NULL', $this->table( 'asm_people' ), $person_id ) );
		$this->check();
		return null !== $found;
	}

	public function isActive( int $id ): bool {
		$found = $this->db->get_var( $this->db->prepare( 'SELECT id FROM %i WHERE id = %d AND status = %s', $this->table( 'asm_documents' ), $id, 'active' ) );
		$this->check();
		return null !== $found;
	}

	public function canView( int $id, int $user_id ): bool {
		$allowed = $this->db->get_var(
			$this->db->prepare(
				'SELECT 1 FROM %i d
				WHERE d.id = %d AND d.status = %s AND (
					d.owner_person_id IN (SELECT id FROM %i WHERE wp_user_id = %d)
					OR d.id IN (SELECT document_id FROM %i WHERE user_id = %d)
				) LIMIT 1',
				$this->table( 'asm_documents' ),
				$id,
				'active',
				$this->table( 'asm_people' ),
				$user_id,
				$this->table( 'asm_document_access' ),
				$user_id
			)
		);
		$this->check();
		return '1' === (string) $allowed;
	}

	/** @param array<string,mixed> $row @return array<string,mixed> */
	private function present( array $row ): array {
		foreach ( array( 'id', 'size_bytes', 'author_user_id', 'owner_person_id' ) as $field ) {
			if ( array_key_exists( $field, $row ) ) {
				$row[ $field ] = null === $row[ $field ] ? null : (int) $row[ $field ];
			}
		}
		return $row;
	}

	/** @param list<int> $users */
	private function setAccess( int $id, array $users ): void {
		foreach ( $users as $user_id ) {
			if ( 1 !== $this->db->insert( $this->table( 'asm_document_access' ), array( 'document_id' => $id, 'user_id' => $user_id, 'created_at' => gmdate( 'Y-m-d H:i:s' ) ) ) ) {
				throw new RuntimeException( 'Cannot save document access.' );
			}
		}
	}

	private function table( string $name ): string {
		return $this->db->prefix . $name;
	}

	private function check(): void {
		if ( '' !== $this->db->last_error ) {
			throw new RuntimeException( 'Document data is unavailable.' );
		}
	}
}

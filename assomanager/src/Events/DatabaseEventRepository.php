<?php
/**
 * Persistent event and registration data.
 *
 * @package AssoManager
 */

namespace AssoManager\Events;

use RuntimeException;
use wpdb;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Event and registration reads must not use stale caches.

final class DatabaseEventRepository {
	/** @param wpdb $db WordPress database connection. */
	public function __construct( private wpdb $db ) {
	}

	/** @return array<string, mixed>|null */
	public function find( int $id, bool $lock = false ): ?array {
		$row = $this->db->get_row(
			$this->db->prepare( 'SELECT * FROM %i WHERE id = %d' . ( $lock ? ' FOR UPDATE' : '' ), $this->table( 'asm_events' ), $id ),
			ARRAY_A
		);
		$this->check();
		if ( ! is_array( $row ) ) {
			return null;
		}
		return $this->present( $row );
	}

	/** @return array{items:list<array<string,mixed>>,total:int} */
	public function listing( int $page, int $per_page, ?int $user_id, bool $manager ): array {
		$table = $this->table( 'asm_events' );
		$where = '1 = 1';
		$args  = array();
		if ( ! $manager ) {
			$where = '( (visibility = %s AND status = %s) OR id IN (SELECT ea.event_id FROM %i ea INNER JOIN %i ep ON ep.id = ea.event_id WHERE ea.user_id = %d AND ep.status IN (%s, %s)) OR id IN (SELECT r.event_id FROM %i r INNER JOIN %i p ON p.id = r.person_id WHERE p.wp_user_id = %d AND r.status = %s AND r.event_id IN (SELECT id FROM %i WHERE status IN (%s, %s))) )';
			$args  = array( 'public', 'published', $this->table( 'asm_event_access' ), $table, $user_id ?? 0, 'published', 'cancelled', $this->table( 'asm_registrations' ), $this->table( 'asm_people' ), $user_id ?? 0, 'active', $table, 'published', 'cancelled' );
		}
		$total = (int) $this->db->get_var( $this->db->prepare( "SELECT COUNT(*) FROM %i WHERE {$where}", array_merge( array( $table ), $args ) ) );
		$rows  = $this->db->get_results(
			$this->db->prepare(
				"SELECT * FROM %i WHERE {$where} ORDER BY starts_at_utc, id LIMIT %d OFFSET %d",
				array_merge( array( $table ), $args, array( $per_page, ( $page - 1 ) * $per_page ) )
			),
			ARRAY_A
		);
		$this->check();
		return array( 'items' => array_map( array( $this, 'present' ), is_array( $rows ) ? $rows : array() ), 'total' => $total );
	}

	/** @param array<string,mixed> $data @param list<int> $users */
	public function insert( array $data, array $users ): int {
		$now = gmdate( 'Y-m-d H:i:s' );
		if ( 1 !== $this->db->insert( $this->table( 'asm_events' ), $data + array( 'created_at' => $now, 'updated_at' => $now ) ) ) {
			throw new RuntimeException( 'Cannot save event.' );
		}
		$id = (int) $this->db->insert_id;
		$this->setAccess( $id, $users );
		return $id;
	}

	/** @param array<string,mixed> $data @param list<int> $users */
	public function update( int $id, array $data, array $users ): void {
		$data['updated_at'] = gmdate( 'Y-m-d H:i:s' );
		if ( false === $this->db->update( $this->table( 'asm_events' ), $data, array( 'id' => $id ) ) ) {
			throw new RuntimeException( 'Cannot update event.' );
		}
		$this->setAccess( $id, $users );
	}

	/** @return int|null */
	public function personForUser( int $user_id ): ?int {
		$id = $this->db->get_var( $this->db->prepare( 'SELECT id FROM %i WHERE wp_user_id = %d', $this->table( 'asm_people' ), $user_id ) );
		$this->check();
		return null === $id ? null : (int) $id;
	}

	/** @return list<int> */
	public function accessUsers( int $event_id ): array {
		$users = $this->db->get_col( $this->db->prepare( 'SELECT user_id FROM %i WHERE event_id = %d ORDER BY user_id', $this->table( 'asm_event_access' ), $event_id ) );
		$this->check();
		return array_map( 'intval', is_array( $users ) ? $users : array() );
	}

	/** @return list<int> */
	public function documentIds( int $event_id ): array {
		$ids = $this->db->get_col( $this->db->prepare( 'SELECT document_id FROM %i WHERE event_id = %d ORDER BY document_id', $this->table( 'asm_event_documents' ), $event_id ) );
		$this->check();
		return array_map( 'intval', is_array( $ids ) ? $ids : array() );
	}

	/** @param list<int> $document_ids */
	public function setDocuments( int $event_id, array $document_ids ): void {
		if ( false === $this->db->delete( $this->table( 'asm_event_documents' ), array( 'event_id' => $event_id ) ) ) {
			throw new RuntimeException( 'Cannot update event documents.' );
		}
		foreach ( $document_ids as $document_id ) {
			if ( 1 !== $this->db->insert( $this->table( 'asm_event_documents' ), array( 'event_id' => $event_id, 'document_id' => $document_id, 'created_at' => gmdate( 'Y-m-d H:i:s' ) ) ) ) {
				throw new RuntimeException( 'Cannot update event documents.' );
			}
		}
	}

	public function canView( int $event_id, int $user_id ): bool {
		$allowed = $this->db->get_var(
			$this->db->prepare(
				'SELECT 1 FROM %i e LEFT JOIN %i a ON a.event_id = e.id AND a.user_id = %d
				WHERE e.id = %d AND ( (e.visibility = %s AND e.status = %s) OR (a.user_id IS NOT NULL AND e.status IN (%s, %s)) OR (e.status IN (%s, %s) AND EXISTS (SELECT 1 FROM %i r INNER JOIN %i p ON p.id = r.person_id WHERE r.event_id = e.id AND r.status = %s AND p.wp_user_id = %d)) ) LIMIT 1',
				$this->table( 'asm_events' ),
				$this->table( 'asm_event_access' ),
				$user_id,
				$event_id,
				'public',
				'published',
				'published',
				'cancelled',
				'published',
				'cancelled',
				$this->table( 'asm_registrations' ),
				$this->table( 'asm_people' ),
				'active',
				$user_id
			)
		);
		$this->check();
		return '1' === (string) $allowed;
	}

	/** @return int */
	public function activeRegistrations( int $event_id ): int {
		$count = $this->db->get_var( $this->db->prepare( 'SELECT COUNT(*) FROM %i WHERE event_id = %d AND status = %s', $this->table( 'asm_registrations' ), $event_id, 'active' ) );
		$this->check();
		return (int) $count;
	}

	/** @return array<string,mixed>|null */
	public function registration( int $event_id, int $person_id, bool $lock = false ): ?array {
		$row = $this->db->get_row(
			$this->db->prepare( 'SELECT * FROM %i WHERE event_id = %d AND person_id = %d' . ( $lock ? ' FOR UPDATE' : '' ), $this->table( 'asm_registrations' ), $event_id, $person_id ),
			ARRAY_A
		);
		$this->check();
		return is_array( $row ) ? array( 'id' => (int) $row['id'], 'event_id' => (int) $row['event_id'], 'person_id' => (int) $row['person_id'], 'status' => (string) $row['status'] ) : null;
	}

	public function saveRegistration( int $event_id, int $person_id, string $status ): int {
		$existing = $this->registration( $event_id, $person_id, true );
		$now      = gmdate( 'Y-m-d H:i:s' );
		if ( null === $existing ) {
			if ( 1 !== $this->db->insert( $this->table( 'asm_registrations' ), array( 'event_id' => $event_id, 'person_id' => $person_id, 'status' => $status, 'created_at' => $now, 'updated_at' => $now ) ) ) {
				throw new RuntimeException( 'Cannot save event registration.' );
			}
			return (int) $this->db->insert_id;
		}
		if ( false === $this->db->update( $this->table( 'asm_registrations' ), array( 'status' => $status, 'updated_at' => $now ), array( 'id' => $existing['id'] ) ) ) {
			throw new RuntimeException( 'Cannot update event registration.' );
		}
		return $existing['id'];
	}

	/** @return list<array<string,mixed>> */
	public function participants( int $event_id ): array {
		$rows = $this->db->get_results(
			$this->db->prepare(
				'SELECT r.id, r.person_id, p.member_number, p.first_name, p.last_name, r.created_at
				FROM %i r INNER JOIN %i p ON p.id = r.person_id WHERE r.event_id = %d AND r.status = %s ORDER BY r.created_at, r.id',
				$this->table( 'asm_registrations' ),
				$this->table( 'asm_people' ),
				$event_id,
				'active'
			),
			ARRAY_A
		);
		$this->check();
		return array_map( static fn( array $row ): array => array( 'id' => (int) $row['id'], 'person_id' => (int) $row['person_id'], 'member_number' => (string) $row['member_number'], 'first_name' => (string) $row['first_name'], 'last_name' => (string) $row['last_name'], 'registered_at' => (string) $row['created_at'] ), is_array( $rows ) ? $rows : array() );
	}

	/** @param array<string,mixed> $row @return array<string,mixed> */
	private function present( array $row ): array {
		foreach ( array( 'id', 'capacity', 'amount_cents' ) as $key ) {
			$row[ $key ] = null === $row[ $key ] ? null : (int) $row[ $key ];
		}
		return $row;
	}

	/** @param list<int> $users */
	private function setAccess( int $event_id, array $users ): void {
		if ( false === $this->db->delete( $this->table( 'asm_event_access' ), array( 'event_id' => $event_id ) ) ) {
			throw new RuntimeException( 'Cannot update event access.' );
		}
		foreach ( $users as $user_id ) {
			if ( 1 !== $this->db->insert( $this->table( 'asm_event_access' ), array( 'event_id' => $event_id, 'user_id' => $user_id, 'created_at' => gmdate( 'Y-m-d H:i:s' ) ) ) ) {
				throw new RuntimeException( 'Cannot update event access.' );
			}
		}
	}

	private function table( string $name ): string {
		return $this->db->prefix . $name;
	}

	private function check(): void {
		if ( '' !== $this->db->last_error ) {
			throw new RuntimeException( 'Event data is unavailable.' );
		}
	}
}

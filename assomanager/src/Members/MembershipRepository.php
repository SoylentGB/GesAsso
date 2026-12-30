<?php
/**
 * Persistence of membership types, memberships, dues and idempotent operations.
 *
 * @package AssoManager
 */

namespace AssoManager\Members;

use RuntimeException;
use wpdb;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Domain repositories read and write uncached transactional data.

final class MembershipRepository {
	/** @param wpdb $db WordPress database connection. */
	public function __construct( private wpdb $db ) {
	}

	/**
	 * Membership types, optionally restricted to active ones.
	 *
	 * @param bool $only_active Whether to hide archived types.
	 * @return list<array<string, mixed>>
	 */
	public function types( bool $only_active ): array {
		$rows = $this->db->get_results(
			$this->db->prepare( 'SELECT * FROM %i' . ( $only_active ? ' WHERE active = 1' : '' ) . ' ORDER BY label, id', $this->t( 'asm_membership_types' ) ), // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Constant clause.
			ARRAY_A
		);
		$this->check();
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Read one type.
	 *
	 * @param int $id Type ID.
	 * @return array<string, mixed>|null
	 */
	public function type( int $id ): ?array {
		return $this->row( 'asm_membership_types', $id );
	}

	/**
	 * Create a type.
	 *
	 * @param array<string, mixed> $data Validated fields.
	 * @return int New ID.
	 */
	public function insertType( array $data ): int {
		$now = gmdate( 'Y-m-d H:i:s' );
		return $this->insert( 'asm_membership_types', $data + array( 'created_at' => $now, 'updated_at' => $now ) );
	}

	/**
	 * Update a type; memberships keep their frozen values.
	 *
	 * @param int                  $id Type ID.
	 * @param array<string, mixed> $data Validated fields.
	 */
	public function updateType( int $id, array $data ): void {
		$this->update( 'asm_membership_types', $id, $data );
	}

	/**
	 * Read a membership, optionally locking it.
	 *
	 * @param int  $id Membership ID.
	 * @param bool $lock Whether to lock the row.
	 * @return array<string, mixed>|null
	 */
	public function membership( int $id, bool $lock = false ): ?array {
		return $this->row( 'asm_memberships', $id, $lock );
	}

	/**
	 * Paginated, filterable list.
	 *
	 * @param string|null $status Stored status filter.
	 * @param int|null    $person_id Person filter.
	 * @param int         $page Page, from 1.
	 * @param int         $per_page Page size.
	 * @return array{items: list<array<string, mixed>>, total: int}
	 */
	public function memberships( ?string $status, ?int $person_id, int $page, int $per_page ): array {
		$where = array( '1=1' );
		$args  = array( $this->t( 'asm_memberships' ) );
		if ( null !== $status ) {
			$where[] = 'status = %s';
			$args[]  = $status;
		}
		if ( null !== $person_id ) {
			$where[] = 'person_id = %d';
			$args[]  = $person_id;
		}
		$clause = implode( ' AND ', $where );
		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders -- Constant clauses; values are placeholders.
		$total = (int) $this->db->get_var( $this->db->prepare( "SELECT COUNT(*) FROM %i WHERE {$clause}", $args ) );
		$rows  = $this->db->get_results(
			$this->db->prepare( "SELECT * FROM %i WHERE {$clause} ORDER BY id DESC LIMIT %d OFFSET %d", array_merge( $args, array( $per_page, ( $page - 1 ) * $per_page ) ) ),
			ARRAY_A
		);
		// phpcs:enable
		$this->check();
		return array(
			'items' => is_array( $rows ) ? $rows : array(),
			'total' => $total,
		);
	}

	/**
	 * Create a membership request.
	 *
	 * @param array<string, mixed> $data Validated fields.
	 * @return int New ID.
	 */
	public function insertMembership( array $data ): int {
		$now = gmdate( 'Y-m-d H:i:s' );
		return $this->insert( 'asm_memberships', $data + array( 'status' => MembershipStatus::REQUEST, 'created_at' => $now, 'updated_at' => $now ) );
	}

	/**
	 * Change stored fields of a membership.
	 *
	 * @param int                  $id Membership ID.
	 * @param array<string, mixed> $data Fields.
	 */
	public function updateMembership( int $id, array $data ): void {
		$this->update( 'asm_memberships', $id, $data );
	}

	/**
	 * Periods that still reserve time for a person, locking them.
	 *
	 * @param int      $person_id Person ID.
	 * @param string   $start Period start.
	 * @param string   $end Period end.
	 * @param int|null $except Membership ID to ignore.
	 */
	public function hasOverlap( int $person_id, string $start, string $end, ?int $except = null ): bool {
		$released = implode( ',', array_fill( 0, count( MembershipStatus::RELEASED ), '%s' ) );
		$ids      = $this->db->get_col(
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders -- Placeholder list generated from a constant.
			$this->db->prepare( "SELECT id FROM %i WHERE person_id = %d AND start_date <= %s AND end_date >= %s AND status NOT IN ({$released}) FOR UPDATE", array_merge( array( $this->t( 'asm_memberships' ), $person_id, $end, $start ), MembershipStatus::RELEASED ) )
		);
		$this->check();
		foreach ( $ids as $id ) {
			if ( (int) $id !== $except ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Count memberships of a person, whatever their status.
	 *
	 * @param int $person_id Person ID.
	 */
	public function countForPerson( int $person_id ): int {
		$count = (int) $this->db->get_var( $this->db->prepare( 'SELECT COUNT(*) FROM %i WHERE person_id = %d', $this->t( 'asm_memberships' ), $person_id ) );
		$this->check();
		return $count;
	}

	/**
	 * Move one membership to another person.
	 *
	 * @param int $membership_id Membership ID.
	 * @param int $to Existing person.
	 */
	public function reassign( int $membership_id, int $to ): void {
		$this->update( 'asm_memberships', $membership_id, array( 'person_id' => $to ) );
	}

	/**
	 * Read the due of a membership.
	 *
	 * @param int $membership_id Membership ID.
	 * @return array<string, mixed>|null
	 */
	public function dueFor( int $membership_id ): ?array {
		$row = $this->db->get_row( $this->db->prepare( 'SELECT * FROM %i WHERE membership_id = %d', $this->t( 'asm_dues' ), $membership_id ), ARRAY_A );
		$this->check();
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Create the unique due of an accepted membership.
	 *
	 * @param int    $membership_id Membership ID.
	 * @param int    $amount_cents Frozen expected amount.
	 * @param string $due_date Last day to pay without delay.
	 * @return int New ID.
	 * @throws MembersException When a due already exists.
	 */
	public function insertDue( int $membership_id, int $amount_cents, string $due_date ): int {
		$now = gmdate( 'Y-m-d H:i:s' );
		try {
			return $this->insert( 'asm_dues', array( 'membership_id' => $membership_id, 'amount_cents' => $amount_cents, 'due_date' => $due_date, 'created_at' => $now, 'updated_at' => $now ) );
		} catch ( RuntimeException $error ) {
			if ( str_contains( $this->db->last_error, 'Duplicate entry' ) ) {
				throw MembersException::conflict( 'asm_due_exists' );
			}
			throw $error;
		}
	}

	/**
	 * Whether a confirmed payment exists on the membership's due.
	 *
	 * @param int $membership_id Membership ID.
	 */
	public function hasNetPayment( int $membership_id ): bool {
		$count = (int) $this->db->get_var(
			$this->db->prepare( 'SELECT COUNT(*) FROM %i p INNER JOIN %i d ON d.id = p.due_id WHERE d.membership_id = %d AND p.status = %s', $this->t( 'asm_payments' ), $this->t( 'asm_dues' ), $membership_id, 'confirme' )
		);
		$this->check();
		return $count > 0;
	}

	/**
	 * Find a recorded operation.
	 *
	 * @param string $key  Operation key.
	 * @param bool   $lock Whether to lock the row.
	 * @return array<string, mixed>|null
	 */
	public function operation( string $key, bool $lock = true ): ?array {
		$row = $this->db->get_row( $this->db->prepare( 'SELECT * FROM %i WHERE operation_key = %s' . ( $lock ? ' FOR UPDATE' : '' ), $this->t( 'asm_operations' ), $key ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Constant lock clause.
		$this->check();
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Record an operation result.
	 *
	 * @param string $key Operation key.
	 * @param string $type Operation type.
	 * @param string $fingerprint Hash of validated parameters.
	 * @param int    $result_id Resulting resource ID.
	 * @throws MembersException When the key was recorded concurrently.
	 */
	public function recordOperation( string $key, string $type, string $fingerprint, int $result_id ): void {
		try {
			$this->insert( 'asm_operations', array( 'operation_key' => $key, 'type' => $type, 'fingerprint' => $fingerprint, 'result_id' => $result_id, 'created_at' => gmdate( 'Y-m-d H:i:s' ) ) );
		} catch ( RuntimeException $error ) {
			if ( str_contains( $this->db->last_error, 'Duplicate entry' ) ) {
				throw MembersException::conflict( 'asm_operation_conflict' );
			}
			throw $error;
		}
	}

	/**
	 * Membership counts by effective status, computed in SQL from the local date.
	 *
	 * @param string $today Local date.
	 * @return array<string, int>
	 */
	public function statusCounts( string $today ): array {
		$rows = $this->db->get_results(
			$this->db->prepare(
				"SELECT CASE WHEN status IN ('validee','active') AND end_date < %s THEN 'expiree' WHEN status IN ('validee','active') AND start_date <= %s THEN 'active' WHEN status IN ('validee','active') THEN 'validee' ELSE status END AS effective, COUNT(*) AS total FROM %i GROUP BY effective", // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Static statuses.
				$today,
				$today,
				$this->t( 'asm_memberships' )
			),
			ARRAY_A
		);
		$this->check();
		$counts = array_fill_keys( MembershipStatus::ALL, 0 );
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$counts[ (string) $row['effective'] ] = (int) $row['total'];
		}
		return $counts;
	}

	private function t( string $name ): string {
		return $this->db->prefix . $name;
	}

	private function check(): void {
		if ( '' !== $this->db->last_error ) {
			throw new RuntimeException( 'Cannot read memberships.' );
		}
	}

	/** @return array<string, mixed>|null */
	private function row( string $table, int $id, bool $lock = false ): ?array {
		$row = $this->db->get_row( $this->db->prepare( 'SELECT * FROM %i WHERE id = %d' . ( $lock ? ' FOR UPDATE' : '' ), $this->t( $table ), $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Constant lock clause.
		$this->check();
		return is_array( $row ) ? $row : null;
	}

	/** @param array<string, mixed> $data Row. */
	private function insert( string $table, array $data ): int {
		if ( 1 !== $this->db->insert( $this->t( $table ), $data ) ) {
			throw new RuntimeException( 'Cannot save record.' );
		}
		return (int) $this->db->insert_id;
	}

	/** @param array<string, mixed> $data Fields. */
	private function update( string $table, int $id, array $data ): void {
		$data['updated_at'] = gmdate( 'Y-m-d H:i:s' );
		if ( false === $this->db->update( $this->t( $table ), $data, array( 'id' => $id ) ) ) {
			throw new RuntimeException( 'Cannot update record.' );
		}
	}
}

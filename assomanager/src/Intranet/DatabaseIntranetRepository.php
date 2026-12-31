<?php
/**
 * Persistence for member-only intranet and communication data.
 *
 * @package AssoManager
 */

namespace AssoManager\Intranet;

use RuntimeException;
use wpdb;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Domain repositories read and write uncached transactional data.

final class DatabaseIntranetRepository {
	/** @var callable():string */
	private $today;

	/** @param wpdb $db WordPress database connection. */
	public function __construct( private wpdb $db, ?callable $today = null ) {
		$this->today = $today ?? static fn(): string => wp_date( 'Y-m-d' );
	}

	/** Resolve a current member through the account link and effective membership dates. */
	public function currentPersonId( int $user_id ): ?int {
		$today = ( $this->today )();
		$id = $this->db->get_var(
			$this->db->prepare(
				"SELECT p.id
				FROM %i p
				INNER JOIN %i m ON m.person_id = p.id
				WHERE p.wp_user_id = %d
					AND m.status IN ('active', 'validee')
					AND m.start_date <= %s AND m.end_date >= %s
				ORDER BY m.end_date DESC, m.id DESC
				LIMIT 1",
				$this->t( 'asm_people' ),
				$this->t( 'asm_memberships' ),
				$user_id,
				$today,
				$today
			)
		);
		$this->check();
		return null === $id ? null : (int) $id;
	}

	/** Whether the user has an effective membership and a linked person record. */
	public function isCurrentMember( int $user_id ): bool {
		return null !== $this->currentPersonId( $user_id );
	}

	/** @param array<string,mixed> $data @param list<int> $user_ids */
	public function insertSpace( array $data, array $user_ids ): int {
		$now = gmdate( 'Y-m-d H:i:s' );
		if ( false === $this->db->insert( $this->t( 'asm_spaces' ), $data + array( 'status' => 'active', 'created_at' => $now, 'updated_at' => $now ) ) ) {
			$this->check();
		}
		$id = (int) $this->db->insert_id;
		if ( $id < 1 ) {
			throw new RuntimeException( 'Cannot create intranet space.' );
		}
		$this->setSpaceAccess( $id, $user_ids );
		return $id;
	}

	/** @param list<int> $user_ids */
	public function setSpaceAccess( int $space_id, array $user_ids ): void {
		if ( false === $this->db->delete( $this->t( 'asm_space_access' ), array( 'space_id' => $space_id ) ) ) {
			$this->check();
		}
		foreach ( array_unique( $user_ids ) as $user_id ) {
			if ( false === $this->db->insert(
				$this->t( 'asm_space_access' ),
				array( 'space_id' => $space_id, 'user_id' => $user_id, 'created_at' => gmdate( 'Y-m-d H:i:s' ) )
			) ) {
				$this->check();
			}
		}
	}

	/** @return array{items:list<array<string,mixed>>,total:int} */
	public function spacesForUser( int $user_id, int $page, int $per_page ): array {
		$args = array( $this->t( 'asm_spaces' ), $this->t( 'asm_space_access' ), $user_id, 'active' );
		$total = (int) $this->db->get_var(
			$this->db->prepare(
				'SELECT COUNT(*) FROM %i s INNER JOIN %i a ON a.space_id = s.id WHERE a.user_id = %d AND s.status = %s',
				$args
			)
		);
		$rows = $this->db->get_results(
			$this->db->prepare(
				'SELECT s.id, s.name, s.description, s.status, s.created_at, s.updated_at FROM %i s INNER JOIN %i a ON a.space_id = s.id WHERE a.user_id = %d AND s.status = %s ORDER BY s.name, s.id LIMIT %d OFFSET %d',
				array_merge( $args, array( $per_page, ( $page - 1 ) * $per_page ) )
			),
			ARRAY_A
		);
		$this->check();
		return array( 'items' => is_array( $rows ) ? $rows : array(), 'total' => $total );
	}

	/** @return array<string,mixed>|null */
	public function space( int $id, bool $lock = false ): ?array {
		$row = $this->db->get_row(
			$this->db->prepare( 'SELECT * FROM %i WHERE id = %d' . ( $lock ? ' FOR UPDATE' : '' ), $this->t( 'asm_spaces' ), $id ), // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Constant lock clause.
			ARRAY_A
		);
		$this->check();
		return is_array( $row ) ? $row : null;
	}

	public function canAccessSpace( int $space_id, int $user_id ): bool {
		$count = $this->db->get_var(
			$this->db->prepare( 'SELECT COUNT(*) FROM %i WHERE space_id = %d AND user_id = %d', $this->t( 'asm_space_access' ), $space_id, $user_id )
		);
		$this->check();
		return (int) $count > 0;
	}

	/** @return list<int> */
	public function spaceUsers( int $space_id ): array {
		$ids = $this->db->get_col( $this->db->prepare( 'SELECT user_id FROM %i WHERE space_id = %d ORDER BY user_id', $this->t( 'asm_space_access' ), $space_id ) );
		$this->check();
		return array_map( 'intval', is_array( $ids ) ? $ids : array() );
	}

	/** Update a space without changing its lifecycle status. */
	public function updateSpace( int $id, array $data ): void {
		$data['updated_at'] = gmdate( 'Y-m-d H:i:s' );
		if ( false === $this->db->update( $this->t( 'asm_spaces' ), $data, array( 'id' => $id ) ) ) {
			$this->check();
		}
	}

	/** @param array<string,mixed> $data @param list<int> $participants */
	public function insertTask( array $data, array $participants ): int {
		$now = gmdate( 'Y-m-d H:i:s' );
		if ( false === $this->db->insert( $this->t( 'asm_tasks' ), $data + array( 'created_at' => $now, 'updated_at' => $now ) ) ) {
			$this->check();
		}
		$id = (int) $this->db->insert_id;
		if ( $id < 1 ) {
			throw new RuntimeException( 'Cannot create intranet task.' );
		}
		$this->setTaskParticipants( $id, $participants );
		return $id;
	}

	/** @param list<int> $participants */
	public function setTaskParticipants( int $task_id, array $participants ): void {
		if ( false === $this->db->delete( $this->t( 'asm_task_participants' ), array( 'task_id' => $task_id ) ) ) {
			$this->check();
		}
		foreach ( array_unique( $participants ) as $user_id ) {
			if ( false === $this->db->insert( $this->t( 'asm_task_participants' ), array( 'task_id' => $task_id, 'user_id' => $user_id, 'created_at' => gmdate( 'Y-m-d H:i:s' ) ) ) ) {
				$this->check();
			}
		}
	}

	/** @return array{items:list<array<string,mixed>>,total:int} */
	public function tasks( int $space_id, int $page, int $per_page ): array {
		$total = (int) $this->db->get_var( $this->db->prepare( 'SELECT COUNT(*) FROM %i WHERE space_id = %d', $this->t( 'asm_tasks' ), $space_id ) );
		$rows = $this->db->get_results(
			$this->db->prepare( 'SELECT * FROM %i WHERE space_id = %d ORDER BY updated_at DESC, id DESC LIMIT %d OFFSET %d', $this->t( 'asm_tasks' ), $space_id, $per_page, ( $page - 1 ) * $per_page ),
			ARRAY_A
		);
		$this->check();
		if ( ! is_array( $rows ) ) {
			$rows = array();
		}
		foreach ( $rows as &$row ) {
			$row['id'] = (int) $row['id'];
			$row['space_id'] = (int) $row['space_id'];
			$row['responsible_user_id'] = null === $row['responsible_user_id'] ? null : (int) $row['responsible_user_id'];
			$row['participants'] = $this->taskParticipants( (int) $row['id'] );
		}
		unset( $row );
		return array( 'items' => $rows, 'total' => $total );
	}

	/** @return array<string,mixed>|null */
	public function task( int $id, bool $lock = false ): ?array {
		$row = $this->db->get_row( $this->db->prepare( 'SELECT * FROM %i WHERE id = %d' . ( $lock ? ' FOR UPDATE' : '' ), $this->t( 'asm_tasks' ), $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Constant lock clause.
		$this->check();
		if ( ! is_array( $row ) ) {
			return null;
		}
		$row['id'] = (int) $row['id'];
		$row['space_id'] = (int) $row['space_id'];
		$row['responsible_user_id'] = null === $row['responsible_user_id'] ? null : (int) $row['responsible_user_id'];
		$row['participants'] = $this->taskParticipants( $id );
		return $row;
	}

	/** @return list<int> */
	public function taskParticipants( int $task_id ): array {
		$ids = $this->db->get_col( $this->db->prepare( 'SELECT user_id FROM %i WHERE task_id = %d ORDER BY user_id', $this->t( 'asm_task_participants' ), $task_id ) );
		$this->check();
		return array_map( 'intval', is_array( $ids ) ? $ids : array() );
	}

	public function updateTask( int $id, array $data ): void {
		$data['updated_at'] = gmdate( 'Y-m-d H:i:s' );
		if ( false === $this->db->update( $this->t( 'asm_tasks' ), $data, array( 'id' => $id ) ) ) {
			$this->check();
		}
	}

	/** @param array<string,mixed> $data */
	public function insertAnnouncement( array $data ): int {
		$now = gmdate( 'Y-m-d H:i:s' );
		if ( false === $this->db->insert( $this->t( 'asm_announcements' ), $data + array( 'created_at' => $now, 'updated_at' => $now ) ) ) {
			$this->check();
		}
		$id = (int) $this->db->insert_id;
		if ( $id < 1 ) {
			throw new RuntimeException( 'Cannot create intranet announcement.' );
		}
		return $id;
	}

	/** @return array<string,mixed>|null */
	public function announcement( int $id, bool $lock = false ): ?array {
		$row = $this->db->get_row( $this->db->prepare( 'SELECT * FROM %i WHERE id = %d' . ( $lock ? ' FOR UPDATE' : '' ), $this->t( 'asm_announcements' ), $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Constant lock clause.
		$this->check();
		if ( ! is_array( $row ) ) {
			return null;
		}
		$row['id'] = (int) $row['id'];
		$row['space_id'] = null === $row['space_id'] ? null : (int) $row['space_id'];
		$row['created_by'] = (int) $row['created_by'];
		return $row;
	}

	public function canViewAnnouncement( int $id, int $user_id, bool $manager ): bool {
		$announcement = $this->announcement( $id );
		if ( null === $announcement ) {
			return false;
		}
		if ( $manager ) {
			return true;
		}
		return 'publiee' === $announcement['status']
			&& ( null === $announcement['space_id'] || ( 'active' === ( $this->space( (int) $announcement['space_id'] )['status'] ?? null ) && $this->canAccessSpace( (int) $announcement['space_id'], $user_id ) ) );
	}

	/** @return array{items:list<array<string,mixed>>,total:int} */
	public function announcements( int $user_id, bool $manager, int $page, int $per_page ): array {
		$visibility = $manager
			? '1=1'
			: "(a.status = 'publiee' AND (a.space_id IS NULL OR (s.status = 'active' AND sa.user_id = %d)))";
		$args = array( $this->t( 'asm_announcements' ), $this->t( 'asm_space_access' ), $this->t( 'asm_spaces' ) );
		if ( ! $manager ) {
			$args[] = $user_id;
		}
		$total = (int) $this->db->get_var(
			$this->db->prepare(
				"SELECT COUNT(DISTINCT a.id) FROM %i a LEFT JOIN %i sa ON sa.space_id = a.space_id AND sa.user_id = %d LEFT JOIN %i s ON s.id = a.space_id WHERE {$visibility}",
				array_merge( array_slice( $args, 0, 2 ), array( $user_id, $args[2] ), array_slice( $args, 3 ) )
			)
		);
		$rows = $this->db->get_results(
			$this->db->prepare(
				"SELECT DISTINCT a.* FROM %i a LEFT JOIN %i sa ON sa.space_id = a.space_id AND sa.user_id = %d LEFT JOIN %i s ON s.id = a.space_id WHERE {$visibility} ORDER BY a.created_at DESC, a.id DESC LIMIT %d OFFSET %d",
				array_merge( array_slice( $args, 0, 2 ), array( $user_id, $args[2] ), array_slice( $args, 3 ), array( $per_page, ( $page - 1 ) * $per_page ) )
			),
			ARRAY_A
		);
		$this->check();
		$rows = is_array( $rows ) ? $rows : array();
		foreach ( $rows as &$row ) {
			$row['id'] = (int) $row['id'];
			$row['space_id'] = null === $row['space_id'] ? null : (int) $row['space_id'];
			$row['created_by'] = (int) $row['created_by'];
		}
		unset( $row );
		return array( 'items' => $rows, 'total' => $total );
	}

	public function updateAnnouncement( int $id, array $data ): void {
		$data['updated_at'] = gmdate( 'Y-m-d H:i:s' );
		if ( false === $this->db->update( $this->t( 'asm_announcements' ), $data, array( 'id' => $id ) ) ) {
			$this->check();
		}
	}

	private function t( string $name ): string {
		return $this->db->prefix . $name;
	}

	private function check(): void {
		if ( '' !== $this->db->last_error ) {
			throw new RuntimeException( 'Cannot access intranet data.' );
		}
	}
}

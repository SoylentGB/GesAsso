<?php
/**
 * Persistence of people.
 *
 * @package AssoManager
 */

namespace AssoManager\Members;

use RuntimeException;
use wpdb;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Domain repositories read and write uncached transactional data.

final class PersonRepository {
	private const COLUMNS = 'id, member_number, wp_user_id, first_name, last_name, email, phone, address, created_at, updated_at';

	/** @param wpdb $db WordPress database connection. */
	public function __construct( private wpdb $db ) {
	}

	/**
	 * Read one person, optionally locking the row inside a transaction.
	 *
	 * @param int  $id Person ID.
	 * @param bool $lock Whether to lock the row.
	 * @return array<string, mixed>|null
	 */
	public function find( int $id, bool $lock = false ): ?array {
		$row = $this->db->get_row(
			$this->db->prepare( 'SELECT ' . self::COLUMNS . ' FROM %i WHERE id = %d' . ( $lock ? ' FOR UPDATE' : '' ), $this->table(), $id ), // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Constant column list and lock clause.
			ARRAY_A
		);
		$this->check();
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Person linked to a WordPress account.
	 *
	 * @param int $user_id WordPress user ID.
	 * @return array<string, mixed>|null
	 */
	public function findByUser( int $user_id ): ?array {
		$row = $this->db->get_row(
			$this->db->prepare( 'SELECT ' . self::COLUMNS . ' FROM %i WHERE wp_user_id = %d', $this->table(), $user_id ), // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Constant column list.
			ARRAY_A
		);
		$this->check();
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Link a person to an account; the unique key makes a second use of the account fail.
	 *
	 * @param int $id Person ID.
	 * @param int $user_id WordPress user ID.
	 * @throws MembersException When the account is already linked.
	 */
	public function link( int $id, int $user_id ): void {
		$result = $this->db->update( $this->table(), array( 'wp_user_id' => $user_id, 'updated_at' => gmdate( 'Y-m-d H:i:s' ) ), array( 'id' => $id ) );
		if ( false === $result ) {
			if ( str_contains( $this->db->last_error, 'Duplicate entry' ) ) {
				throw MembersException::conflict( 'asm_account_already_linked' );
			}
			throw new RuntimeException( 'Cannot link person.' );
		}
	}

	/**
	 * Pending proposal of a person.
	 *
	 * @param int  $person_id Person ID.
	 * @param bool $lock Whether to lock the row.
	 * @return array<string, mixed>|null
	 */
	public function proposal( int $person_id, bool $lock = false ): ?array {
		$row = $this->db->get_row(
			$this->db->prepare( 'SELECT person_id, wp_user_id, expires_on FROM %i WHERE person_id = %d' . ( $lock ? ' FOR UPDATE' : '' ), $this->db->prefix . 'asm_account_links', $person_id ), // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Constant lock clause.
			ARRAY_A
		);
		$this->check();
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Proposals addressed to an account.
	 *
	 * @param int $user_id Recipient account.
	 * @return list<array{person_id:int, expires_on:string}>
	 */
	public function proposalsForUser( int $user_id ): array {
		$rows = $this->db->get_results(
			$this->db->prepare( 'SELECT person_id, expires_on FROM %i WHERE wp_user_id = %d ORDER BY person_id', $this->db->prefix . 'asm_account_links', $user_id ),
			ARRAY_A
		);
		$this->check();
		return array_map( static fn( array $row ): array => array( 'person_id' => (int) $row['person_id'], 'expires_on' => (string) $row['expires_on'] ), is_array( $rows ) ? $rows : array() );
	}

	/** Replace the pending proposal of a person. */
	public function saveProposal( int $person_id, int $user_id, int $proposed_by, string $expires_on ): void {
		$result = $this->db->query(
			$this->db->prepare(
				'REPLACE INTO %i (person_id, wp_user_id, proposed_by, expires_on, created_at) VALUES (%d, %d, %d, %s, %s)',
				$this->db->prefix . 'asm_account_links',
				$person_id,
				$user_id,
				$proposed_by,
				$expires_on,
				gmdate( 'Y-m-d H:i:s' )
			)
		);
		if ( false === $result ) {
			throw new RuntimeException( 'Cannot save proposal.' );
		}
	}

	/** Drop the pending proposal of a person. */
	public function deleteProposal( int $person_id ): void {
		if ( false === $this->db->delete( $this->db->prefix . 'asm_account_links', array( 'person_id' => $person_id ) ) ) {
			throw new RuntimeException( 'Cannot delete proposal.' );
		}
	}

	/**
	 * Paginated search on name, email or number.
	 *
	 * @param string|null $search Fragment, or null for all.
	 * @param int         $page Page, from 1.
	 * @param int         $per_page Page size.
	 * @return array{items: list<array<string, mixed>>, total: int}
	 */
	public function search( ?string $search, int $page, int $per_page ): array {
		$where = '1=1';
		$args  = array( $this->table() );
		if ( null !== $search && '' !== $search ) {
			$like   = '%' . $this->db->esc_like( $search ) . '%';
			$where  = '(last_name LIKE %s OR first_name LIKE %s OR email LIKE %s OR member_number LIKE %s)';
			$args[] = $like;
			$args[] = $like;
			$args[] = $like;
			$args[] = $like;
		}
		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders -- Constant WHERE fragments; values are placeholders.
		$total = (int) $this->db->get_var( $this->db->prepare( "SELECT COUNT(*) FROM %i WHERE {$where}", $args ) );
		$rows  = $this->db->get_results(
			$this->db->prepare( 'SELECT ' . self::COLUMNS . " FROM %i WHERE {$where} ORDER BY last_name, first_name, id LIMIT %d OFFSET %d", array_merge( $args, array( $per_page, ( $page - 1 ) * $per_page ) ) ),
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
	 * Every person, for export.
	 *
	 * @return list<array<string, mixed>>
	 */
	public function all(): array {
		$rows = $this->db->get_results( $this->db->prepare( 'SELECT ' . self::COLUMNS . ' FROM %i ORDER BY id', $this->table() ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Constant column list.
		$this->check();
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Whether a number or an email is already used.
	 *
	 * @param string|null $number Member number.
	 * @param string|null $email Email address.
	 * @return array{number: bool, email: bool}
	 */
	public function exists( ?string $number, ?string $email ): array {
		$found = array(
			'number' => false,
			'email'  => false,
		);
		if ( null !== $number ) {
			$found['number'] = null !== $this->db->get_var( $this->db->prepare( 'SELECT id FROM %i WHERE member_number = %s', $this->table(), $number ) );
		}
		if ( null !== $email ) {
			$found['email'] = null !== $this->db->get_var( $this->db->prepare( 'SELECT id FROM %i WHERE email = %s LIMIT 1', $this->table(), $email ) );
		}
		$this->check();
		return $found;
	}

	/**
	 * Insert a person; a missing number is derived from the new ID.
	 *
	 * @param array<string, string|null> $data Validated fields.
	 * @return int New ID.
	 * @throws MembersException When the number already exists.
	 */
	public function insert( array $data ): int {
		$now    = gmdate( 'Y-m-d H:i:s' );
		$number = $data['member_number'] ?? null;
		$row    = array(
			'member_number' => $number ?? 'tmp-' . bin2hex( random_bytes( 12 ) ),
			'first_name'    => $data['first_name'] ?? '',
			'last_name'     => $data['last_name'] ?? '',
			'email'         => $data['email'] ?? null,
			'phone'         => $data['phone'] ?? null,
			'address'       => $data['address'] ?? null,
			'created_at'    => $now,
			'updated_at'    => $now,
		);
		if ( 1 !== $this->db->insert( $this->table(), $row ) ) {
			if ( str_contains( $this->db->last_error, 'Duplicate entry' ) ) {
				throw MembersException::conflict( 'asm_duplicate_member_number' );
			}
			throw new RuntimeException( 'Cannot save person.' );
		}
		$id = (int) $this->db->insert_id;
		if ( null === $number && false === $this->db->update( $this->table(), array( 'member_number' => sprintf( 'M%06d', $id ) ), array( 'id' => $id ) ) ) {
			throw new RuntimeException( 'Cannot number person.' );
		}
		return $id;
	}

	/**
	 * Update the given fields.
	 *
	 * @param int                        $id Person ID.
	 * @param array<string, string|null> $data Validated fields.
	 * @throws MembersException When the number already exists.
	 */
	public function update( int $id, array $data ): void {
		if ( array() === $data ) {
			return;
		}
		$data['updated_at'] = gmdate( 'Y-m-d H:i:s' );
		if ( false === $this->db->update( $this->table(), $data, array( 'id' => $id ) ) ) {
			if ( str_contains( $this->db->last_error, 'Duplicate entry' ) ) {
				throw MembersException::conflict( 'asm_duplicate_member_number' );
			}
			throw new RuntimeException( 'Cannot update person.' );
		}
	}

	/** @param int $id Person ID with no remaining reference. */
	public function delete( int $id ): void {
		if ( false === $this->db->delete( $this->table(), array( 'id' => $id ) ) ) {
			throw new RuntimeException( 'Cannot delete person.' );
		}
	}

	private function table(): string {
		return $this->db->prefix . 'asm_people';
	}

	private function check(): void {
		if ( '' !== $this->db->last_error ) {
			throw new RuntimeException( 'Cannot read people.' );
		}
	}
}

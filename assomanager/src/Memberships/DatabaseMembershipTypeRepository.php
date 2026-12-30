<?php
/**
 * wpdb membership type storage.
 *
 * @package AssoManager
 */

namespace AssoManager\Memberships;

use RuntimeException;
use wpdb;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Domain records are read and written synchronously without caching.

final class DatabaseMembershipTypeRepository implements MembershipTypeRepositoryInterface {
	/** @param wpdb $db WordPress database connection. */
	public function __construct( private wpdb $db ) {
	}

	/** {@inheritDoc} */
	public function all(): array {
		$rows = $this->db->get_results( $this->db->prepare( 'SELECT * FROM %i ORDER BY id ASC', $this->db->prefix . 'asm_membership_types' ), ARRAY_A );
		if ( ! is_array( $rows ) ) {
			throw new RuntimeException( 'Cannot read membership types.' );
		}
		return array_map( array( $this, 'hydrate' ), $rows );
	}

	/** {@inheritDoc} */
	public function active(): array {
		$rows = $this->db->get_results( $this->db->prepare( 'SELECT * FROM %i WHERE active = 1 ORDER BY id ASC', $this->db->prefix . 'asm_membership_types' ), ARRAY_A );
		if ( ! is_array( $rows ) ) {
			throw new RuntimeException( 'Cannot read membership types.' );
		}
		return array_map( array( $this, 'hydrate' ), $rows );
	}

	/** {@inheritDoc} */
	public function find( int $id ): ?array {
		$row = $this->db->get_row( $this->db->prepare( 'SELECT * FROM %i WHERE id = %d', $this->db->prefix . 'asm_membership_types', $id ), ARRAY_A );
		return is_array( $row ) ? $this->hydrate( $row ) : null;
	}

	/** {@inheritDoc} */
	public function insert( string $label, int $amount_cents, int $duration_months, bool $active ): int {
		$now = gmdate( 'Y-m-d H:i:s' );
		if ( 1 !== $this->db->insert(
			$this->db->prefix . 'asm_membership_types',
			array(
				'label'                => $label,
				'default_amount_cents' => $amount_cents,
				'duration_months'      => $duration_months,
				'active'               => $active ? 1 : 0,
				'created_at'           => $now,
				'updated_at'           => $now,
			),
			array( '%s', '%d', '%d', '%d', '%s', '%s' )
		) ) {
			throw new RuntimeException( 'Cannot save membership type.' );
		}
		return (int) $this->db->insert_id;
	}

	/** {@inheritDoc} */
	public function update( int $id, string $label, int $amount_cents, int $duration_months, bool $active ): void {
		if ( false === $this->db->update(
			$this->db->prefix . 'asm_membership_types',
			array(
				'label'                => $label,
				'default_amount_cents' => $amount_cents,
				'duration_months'      => $duration_months,
				'active'               => $active ? 1 : 0,
				'updated_at'           => gmdate( 'Y-m-d H:i:s' ),
			),
			array( 'id' => $id ),
			array( '%s', '%d', '%d', '%d', '%s' ),
			array( '%d' )
		) ) {
			throw new RuntimeException( 'Cannot update membership type.' );
		}
	}

	/**
	 * Convert a database row to typed values.
	 *
	 * @param array<string, mixed> $row Raw row.
	 * @return array{id: int, label: string, default_amount_cents: int, duration_months: int, active: bool}
	 */
	private function hydrate( array $row ): array {
		return array(
			'id'                   => (int) $row['id'],
			'label'                => (string) $row['label'],
			'default_amount_cents' => (int) $row['default_amount_cents'],
			'duration_months'      => (int) $row['duration_months'],
			'active'               => 1 === (int) $row['active'],
		);
	}
}

<?php
/**
 * Persistent module state, independent of manifest defaults.
 *
 * @package AssoManager
 */

namespace AssoManager\Modules;

use InvalidArgumentException;
use RuntimeException;
use wpdb;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Dedicated module state must be read freshly across requests.

final class DatabaseModuleStateStore implements ModuleStateStoreInterface {
	/**
	 * @param wpdb $db WordPress database connection.
	 */
	public function __construct( private wpdb $db ) {
	}

	/**
	 * @param string $id Module identifier.
	 * @return bool|null
	 */
	public function get( string $id ): ?bool {
		$this->validateId( $id );
		$value = $this->db->get_var(
			$this->db->prepare( 'SELECT enabled FROM %i WHERE module_id = %s', $this->db->prefix . 'asm_modules', $id )
		);
		if ( '' !== $this->db->last_error ) {
			throw new RuntimeException( 'Cannot read module state.' );
		}
		return null === $value ? null : '1' === (string) $value;
	}

	/**
	 * @param string $id Module identifier.
	 * @param bool   $enabled Enabled state.
	 * @return void
	 */
	public function set( string $id, bool $enabled ): void {
		$this->validateId( $id );
		$result = $this->db->query(
			$this->db->prepare(
				'INSERT INTO %i (module_id, enabled, updated_at) VALUES (%s, %d, %s)
				ON DUPLICATE KEY UPDATE enabled = VALUES(enabled), updated_at = VALUES(updated_at)',
				$this->db->prefix . 'asm_modules',
				$id,
				(int) $enabled,
				gmdate( 'Y-m-d H:i:s' )
			)
		);
		if ( false === $result ) {
			throw new RuntimeException( 'Cannot save module state.' );
		}
	}

	/**
	 * @param string $id Module identifier.
	 * @return void
	 */
	private function validateId( string $id ): void {
		if ( strlen( $id ) > 191 || ! preg_match( '/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $id ) ) {
			throw new InvalidArgumentException( "Invalid module identifier: {$id}" );
		}
	}
}

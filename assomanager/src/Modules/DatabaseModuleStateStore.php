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
	 * Configure persistent module storage.
	 *
	 * @param wpdb $db WordPress database connection.
	 */
	public function __construct( private wpdb $db ) {
	}

	/**
	 * Read an explicit state without falling back on a database error.
	 *
	 * @param string $id Module identifier.
	 * @return bool|null
	 * @throws RuntimeException When the state cannot be read.
	 */
	public function get( string $id ): ?bool {
		$this->validate_id( $id );
		$value = $this->db->get_var(
			$this->db->prepare( 'SELECT enabled FROM %i WHERE module_id = %s', $this->db->prefix . 'asm_modules', $id )
		);
		if ( '' !== $this->db->last_error ) {
			throw new RuntimeException( 'Cannot read module state.' );
		}
		return null === $value ? null : '1' === (string) $value;
	}

	/**
	 * Save an explicit state without deleting the module's other data.
	 *
	 * @param string $id Module identifier.
	 * @param bool   $enabled Enabled state.
	 * @return void
	 * @throws RuntimeException When the state cannot be saved.
	 */
	public function set( string $id, bool $enabled ): void {
		$this->validate_id( $id );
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
	 * Enforce the manifest identifier format and storage limit.
	 *
	 * @param string $id Module identifier.
	 * @return void
	 * @throws InvalidArgumentException When the identifier cannot be stored.
	 */
	private function validate_id( string $id ): void {
		if ( strlen( $id ) > 191 || ! preg_match( '/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $id ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Internal diagnostic, never rendered directly.
			throw new InvalidArgumentException( "Invalid module identifier: {$id}" );
		}
	}
}

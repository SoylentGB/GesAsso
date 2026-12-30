<?php
/**
 * Options API storage for simple settings.
 *
 * @package AssoManager
 */

namespace AssoManager\Settings;

use RuntimeException;
use stdClass;

final class SettingsRepository {
	/**
	 * Read a setting, preserving its scalar type.
	 *
	 * @param string $scope Setting scope.
	 * @param string $key Setting identifier.
	 * @return mixed Null when absent.
	 */
	public function get( string $scope, string $key ): mixed {
		$missing = new stdClass();
		$stored  = get_option( $this->option_name( $scope, $key ), $missing );
		if ( $stored === $missing ) {
			return null;
		}
		if ( ! is_array( $stored ) || ! array_key_exists( 'value', $stored ) || null === $stored['value'] ) {
			throw new RuntimeException( 'Invalid stored setting.' );
		}
		return $stored['value'];
	}

	/**
	 * Save a setting without autoloading it.
	 *
	 * @param string $scope Setting scope.
	 * @param string $key Setting identifier.
	 * @param mixed  $value Validated value.
	 * @return void
	 */
	public function set( string $scope, string $key, mixed $value ): void {
		$name   = $this->option_name( $scope, $key );
		$stored = array( 'value' => $value );
		if ( ! update_option( $name, $stored, false ) && get_option( $name ) !== $stored ) {
			throw new RuntimeException( 'Cannot save setting.' );
		}
	}

	/**
	 * Keep scope and key boundaries unambiguous and option names bounded.
	 *
	 * @param string $scope Setting scope.
	 * @param string $key Setting identifier.
	 * @return string
	 */
	private function option_name( string $scope, string $key ): string {
		return 'asm_setting_' . hash( 'sha256', $scope . ':' . $key );
	}
}

<?php
/**
 * Initial settings capability assignment.
 *
 * @package AssoManager
 */

namespace AssoManager\Settings;

use RuntimeException;

final class SettingsCapabilities {
	/**
	 * Grant the administrator role the capability once, including on upgrade.
	 *
	 * @return void
	 */
	public static function install(): void {
		if ( '1' === get_option( 'asm_settings_capabilities_version' ) ) {
			return;
		}
		$role = get_role( 'administrator' );
		if ( null === $role ) {
			throw new RuntimeException( 'Cannot initialize settings capability.' );
		}
		$role->add_cap( 'asm_manage_settings' );
		if ( ! update_option( 'asm_settings_capabilities_version', '1', false ) && '1' !== get_option( 'asm_settings_capabilities_version' ) ) {
			throw new RuntimeException( 'Cannot initialize settings capability.' );
		}
	}
}

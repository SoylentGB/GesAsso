<?php
/**
 * Plugin Name: AssoManager Core
 * Description: Noyau de gestion associative AssoManager.
 * Version: 0.1.0
 * Requires at least: 7.0
 * Requires PHP: 8.3
 * Text Domain: assomanager
 * License: GPL-3.0-only
 *
 * @package AssoManager
 */

if ( ! defined( 'ABSPATH' ) || defined( 'ASSOMANAGER_LOADED' ) ) {
	return;
}

define( 'ASSOMANAGER_LOADED', true );

if ( ! function_exists( 'assomanager_prerequisite_error' ) ) {
	/**
	 * Check the prerequisites before loading the Core.
	 *
	 * @return string An error message, or an empty string when compatible.
	 */
	function assomanager_prerequisite_error() {
		global $wp_version;

		if ( version_compare( PHP_VERSION, '8.3', '<' ) ) {
			return __( 'AssoManager nécessite PHP 8.3 ou une version ultérieure.', 'assomanager' );
		}

		if ( ! isset( $wp_version ) || version_compare( $wp_version, '7.0', '<' ) ) {
			return __( 'AssoManager nécessite WordPress 7.0 ou une version ultérieure.', 'assomanager' );
		}

		if ( is_multisite() ) {
			return __( 'AssoManager ne prend pas encore en charge WordPress multisite.', 'assomanager' );
		}

		if ( ! is_readable( __DIR__ . '/vendor/autoload.php' ) ) {
			return __( 'Autoloader AssoManager introuvable. Installez les dépendances du plugin.', 'assomanager' );
		}

		return '';
	}

	/**
	 * Refuse activation when the prerequisites are not met.
	 *
	 * @param bool $network_wide Whether activation is network-wide.
	 * @return void
	 */
	function assomanager_activate( $network_wide ) {
		$error = assomanager_prerequisite_error();

		if ( $network_wide && ! $error ) {
			$error = __( 'AssoManager ne prend pas encore en charge l’activation réseau.', 'assomanager' );
		}

		if ( $error ) {
			wp_die( esc_html( $error ) );
		}

		require_once __DIR__ . '/vendor/autoload.php';
		try {
			\AssoManager\Core\Bootstrap::migrate();
			\AssoManager\Settings\SettingsCapabilities::install();
		} catch ( \AssoManager\Database\MigrationLockException $error ) {
			wp_die( esc_html__( 'Une mise à jour de la base AssoManager est déjà en cours. Veuillez réessayer dans quelques instants.', 'assomanager' ) );
		} catch ( \Throwable $error ) {
			wp_die( esc_html__( 'Impossible de préparer la base AssoManager. Vérifiez la connexion, les droits SQL et asm_migrations avant de réessayer.', 'assomanager' ) );
		}
	}

	/**
	 * Deactivation deliberately preserves all data and settings.
	 *
	 * @return void
	 */
	function assomanager_deactivate() {
	}

	/**
	 * Display a prerequisite failure to administrators.
	 *
	 * @return void
	 */
	function assomanager_prerequisite_notice() {
		$error = assomanager_prerequisite_error();
		if ( $error ) {
			echo '<div class="notice notice-error"><p>' . esc_html( $error ) . '</p></div>';
		}
	}
}

register_activation_hook( __FILE__, 'assomanager_activate' );
register_deactivation_hook( __FILE__, 'assomanager_deactivate' );

if ( assomanager_prerequisite_error() ) {
	add_action( 'admin_notices', 'assomanager_prerequisite_notice' );
	return;
}

require_once __DIR__ . '/vendor/autoload.php';

/**
 * Get the stable AssoManager Core integration API.
 *
 * @return \AssoManager\Core\Contracts\CoreApiInterface|null Null until Core has booted.
 */
function assomanager_core_api(): ?\AssoManager\Core\Contracts\CoreApiInterface {
	return \AssoManager\Core\Bootstrap::api();
}

add_action( 'plugins_loaded', array( 'AssoManager\Core\Bootstrap', 'boot' ) );

( new \AssoManager\Portal\PortalPage( __FILE__ ) )->hook();

if ( is_admin() ) {
	( new \AssoManager\Admin\AdminPage( __FILE__ ) )->hook();
}

<?php
/**
 * Load the real WordPress database layer against a dedicated test database.
 *
 * @package AssoManager
 */

namespace AssoManager\Tests;

use RuntimeException;
use wpdb;

require_once dirname( __DIR__ ) . '/assomanager/vendor/autoload.php';

$asm_wordpress = getenv( 'ASM_TEST_WORDPRESS' );
if ( false === $asm_wordpress || ! is_file( $asm_wordpress . '/wp-includes/class-wpdb.php' ) || ! getenv( 'ASM_TEST_DB_NAME' ) ) {
	throw new RuntimeException( 'Set ASM_TEST_WORDPRESS to WordPress sources and ASM_TEST_DB_NAME to a dedicated test database.' );
}

define( 'ABSPATH', rtrim( $asm_wordpress, '/' ) . '/' );
define( 'WPINC', 'wp-includes' );
define( 'WP_DEBUG', false );
define( 'DB_CHARSET', 'utf8mb4' );
define( 'DB_COLLATE', '' );

require_once ABSPATH . WPINC . '/compat.php';
require_once ABSPATH . WPINC . '/load.php';
require_once ABSPATH . WPINC . '/plugin.php';
require_once ABSPATH . WPINC . '/formatting.php';
require_once ABSPATH . WPINC . '/class-wp-error.php';
require_once ABSPATH . WPINC . '/class-wpdb.php';

/**
 * Open an independent connection; never use the installed site's tables.
 *
 * @param string $prefix Isolated test prefix.
 * @return wpdb
 */
function database( string $prefix ): wpdb {
	$db = new wpdb(
		getenv( 'ASM_TEST_DB_USER' ) ?: 'root',
		getenv( 'ASM_TEST_DB_PASSWORD' ) ?: '',
		(string) getenv( 'ASM_TEST_DB_NAME' ),
		getenv( 'ASM_TEST_DB_HOST' ) ?: '127.0.0.1'
	);
	$db->set_prefix( $prefix );
	$db->suppress_errors( true );
	return $db;
}

namespace AssoManager\Audit;

final class AuditTestState {
	public static bool $allowed = true;
	public static int $actor = 42;
}

/** @param string $capability Capability being checked. */
function current_user_can( string $capability ): bool {
	return 'asm_manage_settings' === $capability && AuditTestState::$allowed;
}

/** @return int Current test actor. */
function get_current_user_id(): int {
	return AuditTestState::$actor;
}

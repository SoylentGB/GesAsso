<?php
/**
 * Settings service tests with isolated Options API substitutes.
 *
 * @package AssoManager
 */

namespace AssoManager\Settings;

/**
 * Isolated WordPress function state.
 */
final class SettingsTestState {
	public static bool $allowed = true;
	public static bool $fail_write = false;
	public static ?SettingsTestRole $role = null;
	/** @var array<string, mixed> */
	public static array $options = array();
	/** @var array<string, mixed> */
	public static array $autoload = array();
}

final class SettingsTestRole {
	/** @var array<string, bool> */
	public array $capabilities = array();

	public function add_cap( string $capability ): void {
		$this->capabilities[ $capability ] = true;
	}
}

/** @param string $name Role name. */
function get_role( string $name ): ?SettingsTestRole {
	return 'administrator' === $name ? SettingsTestState::$role : null;
}

/**
 * @param string $email Email address.
 * @return string|false
 */
function is_email( string $email ): string|false {
	return false === filter_var( $email, FILTER_VALIDATE_EMAIL ) ? false : $email;
}

/** @param string $capability Capability being checked. */
function current_user_can( string $capability ): bool {
	return 'asm_manage_settings' === $capability && SettingsTestState::$allowed;
}

/**
 * @param string $name Option name.
 * @param mixed  $default Default value.
 * @return mixed
 */
function get_option( string $name, mixed $default = false ): mixed {
	return SettingsTestState::$options[ $name ] ?? $default;
}

/**
 * @param string $name Option name.
 * @param mixed  $value Option value.
 * @param mixed  $autoload Autoload flag.
 */
function update_option( string $name, mixed $value, mixed $autoload = null ): bool {
	if ( SettingsTestState::$fail_write || ( SettingsTestState::$options[ $name ] ?? null ) === $value ) {
		return false;
	}
	SettingsTestState::$options[ $name ]  = $value;
	SettingsTestState::$autoload[ $name ] = $autoload;
	return true;
}

namespace AssoManager\Tests\Settings;

use AssoManager\Audit\AuditLogger;
use AssoManager\Audit\AuditRepository;
use AssoManager\Core\Container;
use AssoManager\Core\ServiceProvider;
use AssoManager\Database\Migrations\CreateAuditLogs;
use AssoManager\Settings\SettingsCapabilities;
use AssoManager\Settings\SettingsManager;
use AssoManager\Settings\SettingsRepository;
use AssoManager\Settings\SettingsTestState;
use AssoManager\Settings\SettingsTestRole;
use AssoManager\Settings\SettingsValidator;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

use function AssoManager\Tests\database;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Integration tests manipulate isolated audit tables.

final class SettingsManagerTest extends TestCase {
	private SettingsManager $manager;

	protected function setUp(): void {
		SettingsTestState::$allowed    = true;
		SettingsTestState::$fail_write = false;
		SettingsTestState::$options    = array();
		SettingsTestState::$autoload   = array();
		SettingsTestState::$role       = new SettingsTestRole();
		$this->manager                 = new SettingsManager( new SettingsRepository(), new SettingsValidator() );
	}

	public function test_scopes_types_and_persistence(): void {
		$this->manager->register( 'members', 'association.name', 'string' );
		self::assertNull( $this->manager->get( 'global', 'association.name' ) );
		$this->manager->set( 'global', 'association.name', 'Association' );
		$this->manager->set( 'members', 'association.name', 'Module' );
		$this->manager->set( 'global', 'security.audit_enabled', false );
		$this->manager->set( 'global', 'memberships.default_duration', 12 );
		$this->manager->set( 'global', 'security.audit_enabled', false );

		$other = new SettingsManager( new SettingsRepository(), new SettingsValidator() );
		$other->register( 'members', 'association.name', 'string' );
		self::assertSame( 'Association', $other->get( 'global', 'association.name' ) );
		self::assertSame( 'Module', $other->get( 'members', 'association.name' ) );
		self::assertFalse( $other->get( 'global', 'security.audit_enabled' ) );
		self::assertSame( 12, $other->get( 'global', 'memberships.default_duration' ) );
		self::assertSame( array( false, false, false, false ), array_values( SettingsTestState::$autoload ) );
	}

	public function test_invalid_values_do_not_replace_saved_values(): void {
		$this->manager->set( 'global', 'memberships.default_duration', 12 );
		foreach ( array( '12', 0, -1, null ) as $value ) {
			try {
				$this->manager->set( 'global', 'memberships.default_duration', $value );
				self::fail( 'Invalid value was accepted.' );
			} catch ( InvalidArgumentException $error ) {
				self::assertSame( 12, $this->manager->get( 'global', 'memberships.default_duration' ) );
			}
		}
	}

	public function test_permissions_cover_reads_writes_and_secrets(): void {
		$this->manager->registerSecret( 'global', 'api.key', 'ASM_TEST_SETTING_SECRET' );
		SettingsTestState::$allowed = false;
		foreach ( array(
			fn() => $this->manager->get( 'global', 'association.name' ),
			fn() => $this->manager->set( 'global', 'association.name', 'Denied' ),
			fn() => $this->manager->getSecret( 'global', 'api.key' ),
		) as $operation ) {
			try {
				$operation();
				self::fail( 'Unauthorized access was accepted.' );
			} catch ( RuntimeException $error ) {
				self::assertSame( 'Not authorized to manage settings.', $error->getMessage() );
			}
		}
		self::assertSame( array(), SettingsTestState::$options );
	}

	public function test_secrets_are_explicit_and_never_saved_as_options(): void {
		if ( ! defined( 'ASM_TEST_SETTING_SECRET' ) ) {
			define( 'ASM_TEST_SETTING_SECRET', 'fixture-value' );
		}
		$this->manager->registerSecret( 'payments', 'api.key', 'ASM_TEST_SETTING_SECRET' );
		self::assertSame( 'fixture-value', $this->manager->getSecret( 'payments', 'api.key' ) );
		try {
			$this->manager->set( 'payments', 'api.key', 'fixture-value' );
			self::fail( 'A secret cannot be set as an ordinary option.' );
		} catch ( InvalidArgumentException $error ) {
			self::assertSame( array(), SettingsTestState::$options );
		}
	}

	public function test_missing_secret_fails_closed(): void {
		$this->manager->registerSecret( 'payments', 'api.key', 'ASM_TEST_MISSING_SECRET' );
		$this->expectException( RuntimeException::class );
		$this->manager->getSecret( 'payments', 'api.key' );
	}

	public function test_duplicate_and_unknown_definitions_are_rejected(): void {
		try {
			$this->manager->register( 'global', 'association.name', 'boolean' );
			self::fail( 'Duplicate definition was accepted.' );
		} catch ( InvalidArgumentException $error ) {
			self::assertSame( 'Invalid or duplicate setting definition.', $error->getMessage() );
		}
		$this->expectException( InvalidArgumentException::class );
		$this->manager->get( 'global', 'unknown' );
	}

	public function test_failed_write_is_reported(): void {
		SettingsTestState::$fail_write = true;
		$this->expectException( RuntimeException::class );
		$this->manager->set( 'global', 'association.name', 'Association' );
	}

	public function test_core_value_formats_are_validated(): void {
		$this->manager->set( 'global', 'association.email', 'contact@example.org' );
		$this->manager->set( 'global', 'general.currency', 'EUR' );
		$this->manager->set( 'global', 'general.timezone', 'Europe/Paris' );
		foreach ( array(
			array( 'association.email', 'invalid' ),
			array( 'general.currency', 'euro' ),
			array( 'general.timezone', 'invalid' ),
		) as $entry ) {
			try {
				$this->manager->set( 'global', $entry[0], $entry[1] );
				self::fail( 'Invalid format was accepted.' );
			} catch ( InvalidArgumentException $error ) {
				self::assertSame( 'Invalid setting value.', $error->getMessage() );
			}
		}
	}

	public function test_administrator_capability_is_initialized_once(): void {
		$role = SettingsTestState::$role;
		self::assertNotNull( $role );
		SettingsCapabilities::install();
		self::assertTrue( $role->capabilities['asm_manage_settings'] );
		unset( $role->capabilities['asm_manage_settings'] );
		SettingsCapabilities::install();
		self::assertArrayNotHasKey( 'asm_manage_settings', $role->capabilities );
	}

	public function test_missing_administrator_role_is_reported(): void {
		SettingsTestState::$role = null;
		$this->expectException( RuntimeException::class );
		SettingsCapabilities::install();
	}

	public function test_service_is_registered(): void {
		global $wpdb;
		$previous = $wpdb;
		$wpdb     = database( 'asmtest_' . bin2hex( random_bytes( 6 ) ) . '_' );
		try {
			$container = new Container();
			( new ServiceProvider() )->register( $container );
			self::assertInstanceOf( SettingsManager::class, $container->get( SettingsManager::class ) );
		} finally {
			$wpdb->close();
			$wpdb = $previous;
		}
	}

	public function test_setting_attempts_never_include_values_and_fail_closed(): void {
		$db = database( 'asmtest_' . bin2hex( random_bytes( 6 ) ) . '_' );
		try {
			( new CreateAuditLogs( $db ) )->up();
			$manager = new SettingsManager( new SettingsRepository(), new SettingsValidator(), new AuditLogger( $db ) );
			$manager->set( 'global', 'association.email', 'person@example.org' );
			$rows = ( new AuditRepository( $db ) )->latest();
			self::assertCount( 1, $rows );
			self::assertSame( 'settings.update_attempt', $rows[0]['event_type'] );
			self::assertStringNotContainsString( 'person@example.org', implode( ' ', array_map( 'strval', $rows[0] ) ) );
			$db->query( $db->prepare( 'DROP TABLE %i', $db->prefix . 'asm_audit_logs' ) );
			try {
				$manager->set( 'global', 'association.email', 'other@example.org' );
				self::fail( 'Setting write succeeded without an audit record.' );
			} catch ( RuntimeException $error ) {
				self::assertSame( 'person@example.org', $manager->get( 'global', 'association.email' ) );
			}
		} finally {
			$db->query( $db->prepare( 'DROP TABLE IF EXISTS %i', $db->prefix . 'asm_audit_logs' ) );
			$db->close();
		}
	}
}

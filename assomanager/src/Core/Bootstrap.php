<?php
/**
 * Core bootstrap.
 *
 * @package AssoManager
 */

namespace AssoManager\Core;

<<<<<<< HEAD
use AssoManager\Admin\AdminMenu;
=======
use AssoManager\Audit\AuditLogger;
>>>>>>> origin/main
use AssoManager\Database\MigrationLockException;
use AssoManager\Database\MigrationManager;
use AssoManager\Events\Event;
use AssoManager\Events\EventDispatcherInterface;
use AssoManager\Events\EventRegistry;
use AssoManager\Files\FileAccessService;
use AssoManager\Memberships\MembershipTypeService;
use AssoManager\Modules\ModuleAdministration;
use AssoManager\Modules\ModuleManager;
use AssoManager\Modules\ModuleRegistry;
use AssoManager\Rest\CoreController;
use AssoManager\Rest\FileController;
use AssoManager\Rest\MembershipTypeController;
use AssoManager\Security\AuthorizationService;
use AssoManager\Security\AuthorizationServiceInterface;
use AssoManager\Settings\SettingsCapabilities;
use AssoManager\Settings\SettingsManager;
use LogicException;
use RuntimeException;
use Throwable;

/**
 * Entry point for Core services.
 */
final class Bootstrap {
	private static bool $booted = false;

	/**
	 * Start the Core.
	 *
	 * @return void
	 */
	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		// Activation or an administrator performs upgrades, never visitor traffic.
		if ( ServiceProvider::SCHEMA_VERSION !== get_option( 'asm_schema_version' ) && ( ! is_admin() || ! current_user_can( 'activate_plugins' ) ) ) {
			return;
		}
		try {
			self::migrate();
			if ( is_admin() && current_user_can( 'activate_plugins' ) ) {
				SettingsCapabilities::install();
			}
		} catch ( MigrationLockException $error ) {
			add_action(
				'admin_notices',
				static function (): void {
					echo '<div class="notice notice-info"><p>' . esc_html__( 'Une mise à jour de la base AssoManager est en cours. Veuillez réessayer dans quelques instants.', 'assomanager' ) . '</p></div>';
				}
			);
			return;
		} catch ( Throwable $error ) {
			add_action(
				'admin_notices',
				static function (): void {
					echo '<div class="notice notice-error"><p>' . esc_html__( 'La mise à jour de la base AssoManager est interrompue. Consultez asm_migrations et réessayez après vérification ; les modules ne sont pas démarrés.', 'assomanager' ) . '</p></div>';
				}
			);
			return;
		}
		$container = new Container();
		$provider  = new ServiceProvider();
		$provider->register( $container );
		$registry = $container->get( EventRegistry::class );
		if ( ! $registry instanceof EventRegistry ) {
			throw new LogicException( 'Invalid event registry configuration.' );
		}
		do_action( 'assomanager_register_events', $registry );
		$authorization = $container->get( AuthorizationServiceInterface::class );
		if ( ! $authorization instanceof AuthorizationService ) {
			throw new LogicException( 'Invalid authorization service configuration.' );
		}
		do_action( 'assomanager_register_policies', $authorization );
		$files = $container->get( FileAccessService::class );
		if ( ! $files instanceof FileAccessService ) {
			throw new LogicException( 'Invalid file access service configuration.' );
		}
		do_action( 'assomanager_register_files', $files );
		add_action( 'rest_api_init', array( new FileController( $files ), 'register' ) );
		$manager = $container->get( ModuleManager::class );
		if ( ! $manager instanceof ModuleManager ) {
			throw new LogicException( 'Invalid module manager configuration.' );
		}
		$manager->boot();
		$modules  = $container->get( ModuleRegistry::class );
		$settings = $container->get( SettingsManager::class );
		if ( ! $modules instanceof ModuleRegistry || ! $settings instanceof SettingsManager ) {
			throw new LogicException( 'Invalid REST service configuration.' );
		}
		$rest = new CoreController( new ModuleAdministration( $modules, $manager ), $settings, $authorization );
		add_action( 'rest_api_init', array( $rest, 'register' ) );
<<<<<<< HEAD
		$types = $container->get( MembershipTypeService::class );
		if ( ! $types instanceof MembershipTypeService ) {
			throw new LogicException( 'Invalid membership type service configuration.' );
		}
		add_action( 'rest_api_init', array( new MembershipTypeController( $types ), 'register' ) );
		if ( is_admin() ) {
			( new AdminMenu( dirname( __DIR__, 2 ) . '/assomanager.php' ) )->register();
		}
=======
		global $wpdb;
		$audit = $container->get( AuditLogger::class );
		if ( ! $audit instanceof AuditLogger ) {
			throw new LogicException( 'Invalid audit service configuration.' );
		}
		add_action( 'rest_api_init', array( new MembershipTypeController( $wpdb, $audit ), 'register' ) );
>>>>>>> origin/main
		self::$booted = true;
		$events       = $container->get( EventDispatcherInterface::class );
		if ( ! $events instanceof EventDispatcherInterface ) {
			throw new LogicException( 'Invalid event dispatcher configuration.' );
		}
		$events->dispatch( Event::create( 'core.initialized', 'core', 'assomanager' ) );
	}

	/**
	 * Install or upgrade the database before any module accesses its state.
	 *
	 * @return void
	 * @throws LogicException When migration services are misconfigured.
	 * @throws RuntimeException When migration or schema version storage fails.
	 */
	public static function migrate(): void {
		if ( ServiceProvider::SCHEMA_VERSION === get_option( 'asm_schema_version' ) ) {
			return;
		}
		$container = new Container();
		$provider  = new ServiceProvider();
		$provider->register( $container );
		$migrations = $container->get( MigrationManager::class );
		if ( ! $migrations instanceof MigrationManager ) {
			throw new LogicException( 'Invalid migration manager configuration.' );
		}
		$migrations->migrate();
		if ( ! update_option( 'asm_schema_version', ServiceProvider::SCHEMA_VERSION, false ) && ServiceProvider::SCHEMA_VERSION !== get_option( 'asm_schema_version' ) ) {
			throw new RuntimeException( 'Cannot save the database schema version.' );
		}
	}
}

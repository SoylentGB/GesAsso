<?php
/**
 * Core bootstrap.
 *
 * @package AssoManager
 */

namespace AssoManager\Core;

use AssoManager\Admin\AdminMenu;
use AssoManager\Core\Contracts\CoreApiInterface;
use AssoManager\Database\MigrationLockException;
use AssoManager\Database\MigrationManager;
use AssoManager\Documents\DatabaseDocumentRepository;
use AssoManager\Documents\DocumentDownloadPolicy;
use AssoManager\Documents\DocumentService;
use AssoManager\Events\Event;
use AssoManager\Events\EventDispatcherInterface;
use AssoManager\Events\EventRegistry;
use AssoManager\Events\EventService;
use AssoManager\Files\FileAccessService;
use AssoManager\Finance\FinanceService;
use AssoManager\Intranet\IntranetService;
use AssoManager\Members\AccountLinkService;
use AssoManager\Members\MembershipService;
use AssoManager\Members\PortalService;
use AssoManager\Members\PaymentService;
use AssoManager\Members\PersonService;
use AssoManager\Memberships\MembershipTypeService;
use AssoManager\Modules\ModuleAdministration;
use AssoManager\Modules\ModuleManager;
use AssoManager\Modules\ModuleRegistry;
use AssoManager\Rest\CoreController;
use AssoManager\Rest\FileController;
use AssoManager\Rest\FinanceController;
use AssoManager\Rest\IntranetController;
use AssoManager\Rest\EventsController;
use AssoManager\Rest\DocumentsController;
use AssoManager\Rest\MembersController;
use AssoManager\Rest\PaymentsController;
use AssoManager\Rest\PortalController;
use AssoManager\Rest\MembershipTypeController;
use AssoManager\Security\AuthorizationService;
use AssoManager\Security\AuthorizationServiceInterface;
use AssoManager\Security\PermissionManager;
use AssoManager\Settings\SettingsCapabilities;
use AssoManager\Settings\SettingsManager;
use AssoManager\Tasks\DatabaseTaskScheduler;
use AssoManager\Tasks\TaskSchedulerInterface;
use LogicException;
use RuntimeException;
use Throwable;

/**
 * Entry point for Core services.
 */
final class Bootstrap {
	private static bool $booted = false;
	private static ?CoreApiInterface $api = null;

	/**
	 * Get the public API after Core has booted.
	 *
	 * @return CoreApiInterface|null Null until Core has completed boot.
	 */
	public static function api(): ?CoreApiInterface {
		return self::$api;
	}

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
		$permissions = $container->get( PermissionManager::class );
		$documents   = $container->get( DatabaseDocumentRepository::class );
		if ( ! $permissions instanceof PermissionManager || ! $documents instanceof DatabaseDocumentRepository ) {
			throw new LogicException( 'Invalid document authorization configuration.' );
		}
		$authorization->registerPolicy( 'documents.download', new DocumentDownloadPolicy( $permissions ) );
		do_action( 'assomanager_register_policies', $authorization );
		$files = $container->get( FileAccessService::class );
		if ( ! $files instanceof FileAccessService ) {
			throw new LogicException( 'Invalid file access service configuration.' );
		}
		$files->register( 'document', 'documents.download', static fn( int $id ) => $documents->privateFile( $id ) );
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
		$people      = $container->get( PersonService::class );
		$memberships = $container->get( MembershipService::class );
		if ( ! $people instanceof PersonService || ! $memberships instanceof MembershipService ) {
			throw new LogicException( 'Invalid member service configuration.' );
		}
		add_action( 'rest_api_init', array( new MembersController( $people, $memberships, $authorization ), 'register' ) );
		$payments = $container->get( PaymentService::class );
		$tasks    = $container->get( TaskSchedulerInterface::class );
		if ( ! $payments instanceof PaymentService || ! $tasks instanceof TaskSchedulerInterface ) {
			throw new LogicException( 'Invalid payment service configuration.' );
		}
		add_action( DatabaseTaskScheduler::CRON_HOOK, array( $tasks, 'run' ), 10, 1 );
		add_action( DatabaseTaskScheduler::RECOVERY_HOOK, array( $tasks, 'recover' ) );
		do_action( 'assomanager_register_tasks', $tasks );
		if ( false === wp_next_scheduled( DatabaseTaskScheduler::RECOVERY_HOOK ) ) {
			wp_schedule_event( time() + MINUTE_IN_SECONDS, 'hourly', DatabaseTaskScheduler::RECOVERY_HOOK );
		}
		add_action( 'rest_api_init', array( new PaymentsController( $payments, $authorization ), 'register' ) );
		$portal = $container->get( PortalService::class );
		$links  = $container->get( AccountLinkService::class );
		if ( ! $portal instanceof PortalService || ! $links instanceof AccountLinkService ) {
			throw new LogicException( 'Invalid portal service configuration.' );
		}
		add_action( 'rest_api_init', array( new PortalController( $portal, $links ), 'register' ) );
		$types = $container->get( MembershipTypeService::class );
		if ( ! $types instanceof MembershipTypeService ) {
			throw new LogicException( 'Invalid membership type service configuration.' );
		}
		add_action( 'rest_api_init', array( new MembershipTypeController( $types ), 'register' ) );
		$finance = $container->get( FinanceService::class );
		if ( ! $finance instanceof FinanceService ) {
			throw new LogicException( 'Invalid finance service configuration.' );
		}
		add_action( 'rest_api_init', array( new FinanceController( $finance ), 'register' ) );
		$event_service    = $container->get( EventService::class );
		$document_service = $container->get( DocumentService::class );
		if ( ! $event_service instanceof EventService || ! $document_service instanceof DocumentService ) {
			throw new LogicException( 'Invalid events and documents service configuration.' );
		}
		add_action( 'rest_api_init', array( new EventsController( $event_service ), 'register' ) );
		add_action( 'rest_api_init', array( new DocumentsController( $document_service ), 'register' ) );
		$intranet = $container->get( IntranetService::class );
		if ( ! $intranet instanceof IntranetService ) {
			throw new LogicException( 'Invalid intranet service configuration.' );
		}
		add_action( 'rest_api_init', array( new IntranetController( $intranet ), 'register' ) );
		if ( is_admin() ) {
			( new AdminMenu( dirname( __DIR__, 2 ) . '/assomanager.php' ) )->register();
		}
		self::$booted = true;
		$events       = $container->get( EventDispatcherInterface::class );
		if ( ! $events instanceof EventDispatcherInterface ) {
			throw new LogicException( 'Invalid event dispatcher configuration.' );
		}
		self::$api = new CoreApi( $events, $payments, $tasks );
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

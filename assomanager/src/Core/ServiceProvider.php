<?php
/**
 * Core service definitions.
 *
 * @package AssoManager
 */

namespace AssoManager\Core;

use AssoManager\Audit\AuditLogger;
use AssoManager\Audit\AuditRepository;
use AssoManager\Core\Contracts\ContainerInterface;
use AssoManager\Tasks\DatabaseTaskScheduler;
use AssoManager\Database\MigrationManager;
use AssoManager\Database\Migrations\CreateAuditLogs;
use AssoManager\Database\Migrations\CreateCoreTables;
use AssoManager\Database\Migrations\CreateEventConsumptions;
use AssoManager\Database\Migrations\CreateEventsAndDocuments;
use AssoManager\Database\Migrations\CreateFinanceTables;
use AssoManager\Database\Migrations\CreateIntranetAndCommunication;
use AssoManager\Database\Migrations\CreateMembershipTables;
use AssoManager\Database\Migrations\CreateMembershipTypes;
use AssoManager\Database\Migrations\CreateOrganizationJobsAndNotifications;
use AssoManager\Events\DatabaseEventConsumptionStore;
use AssoManager\Events\DatabaseEventRepository;
use AssoManager\Events\EventConsumptionStoreInterface;
use AssoManager\Events\EventDispatcher;
use AssoManager\Events\EventDispatcherInterface;
use AssoManager\Events\EventPublisher;
use AssoManager\Events\EventRegistry;
use AssoManager\Events\EventService;
use AssoManager\Documents\DatabaseDocumentRepository;
use AssoManager\Documents\DocumentService;
use AssoManager\Files\FileAccessService;
use AssoManager\Files\FileStorageInterface;
use AssoManager\Files\PrivateFileStorage;
use AssoManager\Finance\FinanceRepository;
use AssoManager\Finance\FinanceService;
use AssoManager\Intranet\DatabaseIntranetRepository;
use AssoManager\Intranet\IntranetService;
use AssoManager\Members\Access;
use AssoManager\Members\AccountLinkService;
use AssoManager\Members\PortalService;
use AssoManager\Members\MembershipRepository;
use AssoManager\Members\MembershipService;
use AssoManager\Members\PaymentRepository;
use AssoManager\Members\PaymentService;
use AssoManager\Members\PersonRepository;
use AssoManager\Members\PersonService;
use AssoManager\Members\Transaction;
use AssoManager\Memberships\DatabaseMembershipTypeRepository;
use AssoManager\Memberships\MembershipTypeService;
use AssoManager\Modules\DatabaseModuleStateStore;
use AssoManager\Modules\ModuleManager;
use AssoManager\Modules\ModuleRegistry;
use AssoManager\Modules\ModuleStateStoreInterface;
use AssoManager\Security\AuthorizationService;
use AssoManager\Security\AuthorizationServiceInterface;
use AssoManager\Security\PermissionManager;
use AssoManager\Settings\SettingsManager;
use AssoManager\Settings\SettingsRepository;
use AssoManager\Settings\SettingsValidator;
use AssoManager\Tasks\TaskSchedulerInterface;
use LogicException;

/**
 * Registers the Core's explicitly composed services.
 */
final class ServiceProvider {
	/** Latest registered schema migration. */
	public const SCHEMA_VERSION = '202701010009_CreateOrganizationJobsAndNotifications';

	/**
	 * Register Core service factories.
	 *
	 * @param Container $container Container being composed.
	 * @return void
	 */
	public function register( Container $container ): void {
		$container->set(
			PermissionManager::class,
			static function ( ContainerInterface $container ): PermissionManager {
				$audit = $container->get( AuditLogger::class );
				if ( ! $audit instanceof AuditLogger ) {
					throw new LogicException( 'Invalid audit service configuration.' );
				}
				return new PermissionManager( $audit );
			}
		);
		$container->set(
			EventPublisher::class,
			static function ( ContainerInterface $container ): EventPublisher {
				$dispatcher = $container->get( EventDispatcherInterface::class );
				if ( ! $dispatcher instanceof EventDispatcherInterface ) {
					throw new LogicException( 'Invalid event publisher configuration.' );
				}
				return new EventPublisher( $dispatcher );
			}
		);
		$container->set(
			AuthorizationServiceInterface::class,
			static function ( ContainerInterface $container ): AuthorizationService {
				$permissions = $container->get( PermissionManager::class );
				if ( ! $permissions instanceof PermissionManager ) {
					throw new LogicException( 'Invalid permission service configuration.' );
				}
				return new AuthorizationService( $permissions );
			}
		);
		$container->set(
			AuditLogger::class,
			static function (): AuditLogger {
				global $wpdb;
				return new AuditLogger( $wpdb );
			}
		);
		$container->set(
			AuditRepository::class,
			static function (): AuditRepository {
				global $wpdb;
				return new AuditRepository( $wpdb );
			}
		);
		$container->set(
			FileStorageInterface::class,
			static function (): PrivateFileStorage {
				$root   = defined( 'ASSOMANAGER_PRIVATE_DIR' ) ? constant( 'ASSOMANAGER_PRIVATE_DIR' ) : null;
				$public = array( ABSPATH, WP_CONTENT_DIR, wp_get_upload_dir()['basedir'] );
				if ( ! empty( $_SERVER['DOCUMENT_ROOT'] ) ) {
					$public[] = sanitize_text_field( wp_unslash( $_SERVER['DOCUMENT_ROOT'] ) );
				}
				return new PrivateFileStorage( is_string( $root ) ? $root : null, $public );
			}
		);
		$container->set(
			FileAccessService::class,
			static function ( ContainerInterface $container ): FileAccessService {
				$authorization = $container->get( AuthorizationServiceInterface::class );
				$storage       = $container->get( FileStorageInterface::class );
				$audit         = $container->get( AuditLogger::class );
				if ( ! $authorization instanceof AuthorizationServiceInterface || ! $storage instanceof FileStorageInterface || ! $audit instanceof AuditLogger ) {
					throw new LogicException( 'Invalid file service configuration.' );
				}
				return new FileAccessService( $authorization, $storage, $audit );
			}
		);
		$container->set( EventRegistry::class, static fn() => new EventRegistry() );
		$container->set(
			TaskSchedulerInterface::class,
			static function (): DatabaseTaskScheduler {
				global $wpdb;
				return new DatabaseTaskScheduler( $wpdb );
			}
		);
		$container->set(
			IntranetService::class,
			static function ( ContainerInterface $container ): IntranetService {
				global $wpdb;
				$authorization = $container->get( AuthorizationServiceInterface::class );
				$audit = $container->get( AuditLogger::class );
				if ( ! $authorization instanceof AuthorizationServiceInterface || ! $audit instanceof AuditLogger ) {
					throw new LogicException( 'Invalid intranet service configuration.' );
				}
				return new IntranetService( new DatabaseIntranetRepository( $wpdb ), new Transaction( $wpdb ), new Access( $authorization ), $audit );
			}
		);
		$container->set(
			EventService::class,
			static function ( ContainerInterface $container ): EventService {
				global $wpdb;
				$authorization = $container->get( AuthorizationServiceInterface::class );
				$audit = $container->get( AuditLogger::class );
				if ( ! $authorization instanceof AuthorizationServiceInterface || ! $audit instanceof AuditLogger ) {
					throw new LogicException( 'Invalid event service configuration.' );
				}
				$documents = $container->get( DatabaseDocumentRepository::class );
				if ( ! $documents instanceof DatabaseDocumentRepository ) {
					throw new LogicException( 'Invalid event document configuration.' );
				}
				return new EventService( new DatabaseEventRepository( $wpdb ), $documents, new Transaction( $wpdb ), new Access( $authorization ), $audit );
			}
		);
		$container->set(
			DatabaseDocumentRepository::class,
			static function (): DatabaseDocumentRepository {
				global $wpdb;
				return new DatabaseDocumentRepository( $wpdb );
			}
		);
		$container->set(
			DocumentService::class,
			static function ( ContainerInterface $container ): DocumentService {
				global $wpdb;
				$authorization = $container->get( AuthorizationServiceInterface::class );
				$storage = $container->get( FileStorageInterface::class );
				$audit = $container->get( AuditLogger::class );
				$documents = $container->get( DatabaseDocumentRepository::class );
				if ( ! $authorization instanceof AuthorizationServiceInterface || ! $storage instanceof FileStorageInterface || ! $audit instanceof AuditLogger || ! $documents instanceof DatabaseDocumentRepository ) {
					throw new LogicException( 'Invalid document service configuration.' );
				}
				$events = $container->get( EventPublisher::class );
				if ( ! $events instanceof EventPublisher ) {
					throw new LogicException( 'Invalid document event configuration.' );
				}
				return new DocumentService( $documents, $storage, new Transaction( $wpdb ), new Access( $authorization ), $audit, $events );
			}
		);
		$container->set(
			EventConsumptionStoreInterface::class,
			static function (): DatabaseEventConsumptionStore {
				global $wpdb;
				return new DatabaseEventConsumptionStore( $wpdb );
			}
		);
		$container->set(
			EventDispatcherInterface::class,
			static function ( ContainerInterface $container ): EventDispatcher {
				$registry     = $container->get( EventRegistry::class );
				$consumptions = $container->get( EventConsumptionStoreInterface::class );
				if ( ! $registry instanceof EventRegistry || ! $consumptions instanceof EventConsumptionStoreInterface ) {
					throw new LogicException( 'Invalid event service configuration.' );
				}
				return new EventDispatcher( $registry, $consumptions );
			}
		);
		$container->set(
			SettingsManager::class,
			static function ( ContainerInterface $container ): SettingsManager {
				$audit = $container->get( AuditLogger::class );
				if ( ! $audit instanceof AuditLogger ) {
					throw new LogicException( 'Invalid audit service configuration.' );
				}
				return new SettingsManager( new SettingsRepository(), new SettingsValidator(), $audit );
			}
		);
		$container->set(
			PersonService::class,
			static function ( ContainerInterface $container ): PersonService {
				global $wpdb;
				$authorization = $container->get( AuthorizationServiceInterface::class );
				$audit         = $container->get( AuditLogger::class );
				$events        = $container->get( EventPublisher::class );
				if ( ! $authorization instanceof AuthorizationServiceInterface || ! $audit instanceof AuditLogger || ! $events instanceof EventPublisher ) {
					throw new LogicException( 'Invalid member service configuration.' );
				}
				return new PersonService( new PersonRepository( $wpdb ), new Transaction( $wpdb ), new Access( $authorization ), $audit, $events );
			}
		);
		$container->set(
			MembershipService::class,
			static function ( ContainerInterface $container ): MembershipService {
				global $wpdb;
				$authorization = $container->get( AuthorizationServiceInterface::class );
				$audit         = $container->get( AuditLogger::class );
				$events        = $container->get( EventPublisher::class );
				if ( ! $authorization instanceof AuthorizationServiceInterface || ! $audit instanceof AuditLogger || ! $events instanceof EventPublisher ) {
					throw new LogicException( 'Invalid membership service configuration.' );
				}
				return new MembershipService( new PersonRepository( $wpdb ), new MembershipRepository( $wpdb ), new Transaction( $wpdb ), new Access( $authorization ), $audit, null, $events );
			}
		);
		$container->set(
			AccountLinkService::class,
			static function ( ContainerInterface $container ): AccountLinkService {
				global $wpdb;
				$authorization = $container->get( AuthorizationServiceInterface::class );
				$audit         = $container->get( AuditLogger::class );
				if ( ! $authorization instanceof AuthorizationServiceInterface || ! $audit instanceof AuditLogger ) {
					throw new LogicException( 'Invalid account link service configuration.' );
				}
				return new AccountLinkService( new PersonRepository( $wpdb ), new Transaction( $wpdb ), new Access( $authorization ), $audit );
			}
		);
		$container->set(
			PortalService::class,
			static function ( ContainerInterface $container ): PortalService {
				global $wpdb;
				$authorization = $container->get( AuthorizationServiceInterface::class );
				$audit         = $container->get( AuditLogger::class );
				$memberships   = $container->get( MembershipService::class );
				$payments      = $container->get( PaymentService::class );
				if ( ! $authorization instanceof AuthorizationServiceInterface || ! $audit instanceof AuditLogger || ! $memberships instanceof MembershipService || ! $payments instanceof PaymentService ) {
					throw new LogicException( 'Invalid portal service configuration.' );
				}
				return new PortalService( new PersonRepository( $wpdb ), $memberships, $payments, new Transaction( $wpdb ), new Access( $authorization ), $audit );
			}
		);
		$container->set(
			PaymentService::class,
			static function ( ContainerInterface $container ): PaymentService {
				global $wpdb;
				$authorization = $container->get( AuthorizationServiceInterface::class );
				$audit         = $container->get( AuditLogger::class );
				$events        = $container->get( EventPublisher::class );
				if ( ! $authorization instanceof AuthorizationServiceInterface || ! $audit instanceof AuditLogger || ! $events instanceof EventPublisher ) {
					throw new LogicException( 'Invalid payment service configuration.' );
				}
				// A payments manager may print the association's identity without holding the settings capability.
				$association = static function (): array {
					$settings = new SettingsRepository();
					return array(
						'association.name'    => $settings->get( 'global', 'association.name' ),
						'association.address' => $settings->get( 'global', 'association.address' ),
					);
				};
				return new PaymentService( new PaymentRepository( $wpdb ), new MembershipRepository( $wpdb ), new PersonRepository( $wpdb ), new FinanceRepository( $wpdb ), new Transaction( $wpdb ), new Access( $authorization ), $audit, $association, null, $events );
			}
		);
		$container->set(
			FinanceService::class,
			static function ( ContainerInterface $container ): FinanceService {
				global $wpdb;
				$authorization = $container->get( AuthorizationServiceInterface::class );
				$audit         = $container->get( AuditLogger::class );
				if ( ! $authorization instanceof AuthorizationServiceInterface || ! $audit instanceof AuditLogger ) {
					throw new LogicException( 'Invalid finance service configuration.' );
				}
				return new FinanceService( new FinanceRepository( $wpdb ), new Transaction( $wpdb ), new Access( $authorization ), $audit );
			}
		);
		$container->set(
			MembershipTypeService::class,
			static function ( ContainerInterface $container ): MembershipTypeService {
				global $wpdb;
				$audit = $container->get( AuditLogger::class );
				if ( ! $audit instanceof AuditLogger ) {
					throw new LogicException( 'Invalid audit service configuration.' );
				}
				return new MembershipTypeService( new DatabaseMembershipTypeRepository( $wpdb ), $audit );
			}
		);
		$container->set(
			MigrationManager::class,
			static function (): MigrationManager {
				global $wpdb;
				return new MigrationManager(
					$wpdb,
					array(
						'202701010001_CreateCoreTables'        => new CreateCoreTables( $wpdb ),
						'202701010002_CreateEventConsumptions' => new CreateEventConsumptions( $wpdb ),
						'202701010003_CreateAuditLogs'         => new CreateAuditLogs( $wpdb ),
						'202701010004_CreateMembershipTypes'   => new CreateMembershipTypes( $wpdb ),
						'202701010005_CreateMembershipTables'  => new CreateMembershipTables( $wpdb ),
						'202701010006_CreateFinanceTables'     => new CreateFinanceTables( $wpdb ),
						'202701010007_CreateEventsAndDocuments' => new CreateEventsAndDocuments( $wpdb ),
						'202701010008_CreateIntranetAndCommunication' => new CreateIntranetAndCommunication( $wpdb ),
						'202701010009_CreateOrganizationJobsAndNotifications' => new CreateOrganizationJobsAndNotifications( $wpdb ),
					)
				);
			}
		);
		$container->set(
			ModuleRegistry::class,
			static function ( ContainerInterface $container ): ModuleRegistry {
				$registry = new ModuleRegistry();
				$registry->discover( dirname( __DIR__, 2 ) . '/modules', CoreApi::VERSION );
				return $registry;
			}
		);
		$container->set(
			ModuleStateStoreInterface::class,
			static function (): DatabaseModuleStateStore {
				global $wpdb;
				return new DatabaseModuleStateStore( $wpdb );
			}
		);
		$container->set(
			ModuleManager::class,
			static function ( ContainerInterface $container ): ModuleManager {
				$registry = $container->get( ModuleRegistry::class );
				$states   = $container->get( ModuleStateStoreInterface::class );
				$events   = $container->get( EventDispatcherInterface::class );
				$audit    = $container->get( AuditLogger::class );
				if ( ! $registry instanceof ModuleRegistry || ! $states instanceof ModuleStateStoreInterface || ! $events instanceof EventDispatcherInterface || ! $audit instanceof AuditLogger ) {
					throw new LogicException( 'Invalid module service configuration.' );
				}
				return new ModuleManager( $registry, $states, array(), $events, $audit );
			}
		);
	}
}

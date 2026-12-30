<?php
/**
 * Core service definitions.
 *
 * @package AssoManager
 */

namespace AssoManager\Core;

use AssoManager\Core\Contracts\ContainerInterface;
use AssoManager\Database\MigrationManager;
use AssoManager\Database\Migrations\CreateCoreTables;
use AssoManager\Modules\DatabaseModuleStateStore;
use AssoManager\Modules\ModuleManager;
use AssoManager\Modules\ModuleRegistry;
use AssoManager\Modules\ModuleStateStoreInterface;
use AssoManager\Settings\SettingsManager;
use AssoManager\Settings\SettingsRepository;
use AssoManager\Settings\SettingsValidator;
use LogicException;

/**
 * Registers the Core's explicitly composed services.
 */
final class ServiceProvider {
	/** Latest registered schema migration. */
	public const SCHEMA_VERSION = '202701010001_CreateCoreTables';

	/**
	 * Register Core service factories.
	 *
	 * @param Container $container Container being composed.
	 * @return void
	 */
	public function register( Container $container ): void {
		$container->set(
			SettingsManager::class,
			static function (): SettingsManager {
				return new SettingsManager( new SettingsRepository(), new SettingsValidator() );
			}
		);
		$container->set(
			MigrationManager::class,
			static function (): MigrationManager {
				global $wpdb;
				return new MigrationManager(
					$wpdb,
					array( '202701010001_CreateCoreTables' => new CreateCoreTables( $wpdb ) )
				);
			}
		);
		$container->set(
			ModuleRegistry::class,
			static function ( ContainerInterface $container ): ModuleRegistry {
				$registry = new ModuleRegistry();
				$registry->discover( dirname( __DIR__, 2 ) . '/modules', '0.1.0' );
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
				if ( ! $registry instanceof ModuleRegistry || ! $states instanceof ModuleStateStoreInterface ) {
					throw new LogicException( 'Invalid module service configuration.' );
				}
				return new ModuleManager( $registry, $states );
			}
		);
	}
}

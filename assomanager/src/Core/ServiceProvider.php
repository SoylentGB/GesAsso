<?php
/**
 * Core service definitions.
 *
 * @package AssoManager
 */

namespace AssoManager\Core;

use AssoManager\Core\Contracts\ContainerInterface;
use AssoManager\Modules\MemoryModuleStateStore;
use AssoManager\Modules\ModuleManager;
use AssoManager\Modules\ModuleRegistry;
use AssoManager\Modules\ModuleStateStoreInterface;
use LogicException;

/**
 * Registers the Core's explicitly composed services.
 */
final class ServiceProvider {
	/**
	 * Register Core service factories.
	 *
	 * @param Container $container Container being composed.
	 * @return void
	 */
	public function register( Container $container ): void {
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
			static fn( ContainerInterface $container ): MemoryModuleStateStore => new MemoryModuleStateStore()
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

<?php
/**
 * Core bootstrap.
 *
 * @package AssoManager
 */

namespace AssoManager\Core;

use AssoManager\Modules\ModuleManager;
use LogicException;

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
		$container = new Container();
		$provider  = new ServiceProvider();
		$provider->register( $container );
		$manager = $container->get( ModuleManager::class );
		if ( ! $manager instanceof ModuleManager ) {
			throw new LogicException( 'Invalid module manager configuration.' );
		}
		$manager->boot();
		self::$booted = true;
	}
}

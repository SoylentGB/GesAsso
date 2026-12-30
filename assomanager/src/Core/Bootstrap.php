<?php
/**
 * Core bootstrap.
 *
 * @package AssoManager
 */

namespace AssoManager\Core;

/**
 * Entry point for Core services.
 */
final class Bootstrap {
	/**
	 * Start the Core.
	 *
	 * @return void
	 */
	public static function boot(): void {
		$container = new Container();
		$provider  = new ServiceProvider();
		$provider->register( $container );
	}
}

<?php
/**
 * Demonstration module lifecycle.
 *
 * @package AssoManager
 */

namespace AssoManager\Modules\Demo;

use AssoManager\Modules\ModuleInterface;

final class DemoModule implements ModuleInterface {
	/** {@inheritDoc} */
	public function getId(): string {
		return 'demo';
	}

	/** {@inheritDoc} */
	public function getVersion(): string {
		return '0.1.0';
	}

	/** {@inheritDoc} */
	public function register(): void {
		$controller = new DemoController( new DemoService() );
		add_action( 'rest_api_init', array( $controller, 'register' ) );
	}

	/** {@inheritDoc} */
	public function boot(): void {
	}
}

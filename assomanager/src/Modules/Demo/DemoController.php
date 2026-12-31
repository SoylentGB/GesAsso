<?php
/**
 * Demonstration module REST endpoint.
 *
 * @package AssoManager
 */

namespace AssoManager\Modules\Demo;

use AssoManager\Events\Event;

final class DemoController {
	public function __construct( private DemoService $service ) {}

	/** Register the protected demonstration endpoint. */
	public function register(): void {
		register_rest_route(
			'assomanager/v1',
			'/demo',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'status' ),
				'permission_callback' => array( $this, 'permission' ),
			)
		);
	}

	/** @return bool */
	public function permission(): bool {
		return current_user_can( 'asm_manage_settings' );
	}

	/** @return array{module: string, message: string} */
	public function status(): array {
		$status = $this->service->status();
		do_action( 'assomanager_demo_pinged', Event::create( 'demo.pinged', 'demo', 'demo' ) );
		return $status;
	}
}

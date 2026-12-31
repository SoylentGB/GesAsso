<?php
/**
 * Demonstration module service.
 *
 * @package AssoManager
 */

namespace AssoManager\Modules\Demo;

final class DemoService {
	/** @return array{module: string, message: string} */
	public function status(): array {
		return array(
			'module'  => 'demo',
			'message' => 'AssoManager demo module is available.',
		);
	}
}

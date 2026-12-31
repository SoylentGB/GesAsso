<?php
/**
 * Premium feature availability contract.
 *
 * @package AssoManager
 */

namespace AssoManager\Core\Contracts;

interface FeatureManagerInterface {
	/**
	 * Check whether a feature is available under the active Premium state.
	 *
	 * @param string $feature Stable feature identifier.
	 * @return bool
	 */
	public function isAvailable( string $feature ): bool;
}

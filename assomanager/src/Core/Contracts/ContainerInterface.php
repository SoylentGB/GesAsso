<?php
/**
 * Service container contract.
 *
 * @package AssoManager
 */

namespace AssoManager\Core\Contracts;

/**
 * Resolves explicitly registered services.
 */
interface ContainerInterface {
	/**
	 * Get a service by its identifier.
	 *
	 * @param string $id Service identifier.
	 * @return object
	 */
	public function get( string $id ): object;

	/**
	 * Check whether a service is registered.
	 *
	 * @param string $id Service identifier.
	 * @return bool
	 */
	public function has( string $id ): bool;
}

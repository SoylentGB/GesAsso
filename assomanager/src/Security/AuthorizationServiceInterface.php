<?php
/**
 * Authorization service contract.
 *
 * @package AssoManager
 */

namespace AssoManager\Security;

interface AuthorizationServiceInterface {
	/**
	 * Check an action and, when provided, its resource.
	 *
	 * @param int    $user_id WordPress user ID.
	 * @param string $action Capability or explicitly registered action.
	 * @param mixed  $resource Resource to check.
	 * @return bool
	 */
	public function can( int $user_id, string $action, mixed $resource = null ): bool;
}

<?php
/**
 * Resource authorization policy.
 *
 * @package AssoManager
 */

namespace AssoManager\Security;

interface PolicyInterface {
	/**
	 * Decide access to a server-resolved resource.
	 *
	 * @param int   $user_id Authenticated WordPress user ID.
	 * @param mixed $resource Resource to check.
	 * @return bool
	 */
	public function allows( int $user_id, mixed $resource ): bool;
}

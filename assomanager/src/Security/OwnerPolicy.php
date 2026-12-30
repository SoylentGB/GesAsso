<?php
/**
 * Owner-based resource policy.
 *
 * @package AssoManager
 */

namespace AssoManager\Security;

use Closure;

final class OwnerPolicy implements PolicyInterface {
	/**
	 * @param Closure(mixed): ?int $owner Resolve the confirmed owner's user ID from trusted storage.
	 */
	public function __construct( private Closure $owner ) {}

	/** {@inheritDoc} */
	public function allows( int $user_id, mixed $resource ): bool {
		return null !== $resource && $user_id > 0 && $user_id === ( $this->owner )( $resource );
	}
}

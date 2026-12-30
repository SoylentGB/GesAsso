<?php
/**
 * Section-scoped resource policy.
 *
 * @package AssoManager
 */

namespace AssoManager\Security;

use Closure;

final class SectionPolicy implements PolicyInterface {
	/**
	 * @param Closure(mixed): ?int    $section Resolve the resource's section from trusted storage.
	 * @param Closure(int, int): bool $access Check the user's access to that section.
	 */
	public function __construct( private Closure $section, private Closure $access ) {}

	/** {@inheritDoc} */
	public function allows( int $user_id, mixed $resource ): bool {
		if ( null === $resource || $user_id <= 0 ) {
			return false;
		}
		$section_id = ( $this->section )( $resource );
		return null !== $section_id && $section_id > 0 && ( $this->access )( $user_id, $section_id );
	}
}

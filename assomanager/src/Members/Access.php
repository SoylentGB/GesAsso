<?php
/**
 * Authorized access check shared by member services.
 *
 * @package AssoManager
 */

namespace AssoManager\Members;

use AssoManager\Security\AuthorizationServiceInterface;

final class Access {
	/** @var callable():int */
	private $current_user;

	/**
	 * Configure the authorization source.
	 *
	 * @param AuthorizationServiceInterface $authorization Authorization service.
	 * @param callable():int|null           $current_user Resolves the acting user ID.
	 */
	public function __construct( private AuthorizationServiceInterface $authorization, ?callable $current_user = null ) {
		$this->current_user = $current_user ?? static fn(): int => get_current_user_id();
	}

	/**
	 * Require a capability for the acting user, at service level too.
	 *
	 * @param string $capability Core capability.
	 * @throws MembersException With 401 or 403.
	 */
	public function require( string $capability ): void {
		$user = ( $this->current_user )();
		if ( $user <= 0 ) {
			throw new MembersException( 'rest_not_logged_in', 401 );
		}
		if ( ! $this->authorization->can( $user, $capability ) ) {
			throw new MembersException( 'rest_forbidden', 403 );
		}
	}

	/** Acting user ID, 0 when anonymous. */
	public function user(): int {
		return ( $this->current_user )();
	}

	/**
	 * Non-throwing capability check, to shape responses by effective rights.
	 *
	 * @param string $capability Core capability.
	 */
	public function can( string $capability ): bool {
		$user = ( $this->current_user )();
		return $user > 0 && $this->authorization->can( $user, $capability );
	}
}

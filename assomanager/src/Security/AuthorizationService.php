<?php
/**
 * Default-deny authorization service.
 *
 * @package AssoManager
 */

namespace AssoManager\Security;

use InvalidArgumentException;

final class AuthorizationService implements AuthorizationServiceInterface {
	/** @var array<string, PolicyInterface> */
	private array $policies = array();

	/** @param PermissionManager $permissions Capability checks. */
	public function __construct( private PermissionManager $permissions ) {}

	/**
	 * Register a resource policy for an action; duplicate registrations are rejected.
	 *
	 * @param string          $action Action identifier.
	 * @param PolicyInterface $policy Resource policy.
	 * @return void
	 */
	public function registerPolicy( string $action, PolicyInterface $policy ): void {
		if ( strlen( $action ) > 191 || ! preg_match( '/^[a-z][a-z0-9_]*(?:[.][a-z][a-z0-9_]*)*$/D', $action ) || ( str_starts_with( $action, 'asm_' ) && ! in_array( $action, PermissionManager::CAPABILITIES, true ) ) || isset( $this->policies[ $action ] ) ) {
			throw new InvalidArgumentException( 'Invalid or duplicate authorization action.' );
		}
		$this->policies[ $action ] = $policy;
	}

	/** {@inheritDoc} */
	public function can( int $user_id, string $action, mixed $resource = null ): bool {
		if ( $user_id <= 0 || false === get_userdata( $user_id ) ) {
			return false;
		}
		$is_capability = in_array( $action, PermissionManager::CAPABILITIES, true );
		if ( $is_capability && ! $this->permissions->has( $user_id, $action ) ) {
			return false;
		}
		if ( null === $resource ) {
			return $is_capability && ! isset( $this->policies[ $action ] );
		}
		return isset( $this->policies[ $action ] ) && $this->policies[ $action ]->allows( $user_id, $resource );
	}
}

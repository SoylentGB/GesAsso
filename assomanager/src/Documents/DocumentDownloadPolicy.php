<?php
/**
 * Resource policy for private documents.
 *
 * @package AssoManager
 */

namespace AssoManager\Documents;

use AssoManager\Security\PermissionManager;
use AssoManager\Security\PolicyInterface;

final class DocumentDownloadPolicy implements PolicyInterface {
	/** @param PermissionManager $permissions Capability checks. */
	public function __construct( private PermissionManager $permissions ) {
	}

	/** {@inheritDoc} */
	public function allows( int $user_id, mixed $resource ): bool {
		if ( $user_id <= 0 || ! is_array( $resource ) || empty( $resource['available'] ) ) {
			return false;
		}
		return $this->permissions->has( $user_id, 'asm_manage_documents' )
			|| ( isset( $resource['owner_user_id'] ) && $user_id === $resource['owner_user_id'] )
			|| in_array( $user_id, $resource['allowed_user_ids'] ?? array(), true );
	}
}

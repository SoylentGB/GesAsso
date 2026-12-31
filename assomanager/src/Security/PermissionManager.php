<?php
/**
 * Explicit AssoManager capabilities.
 *
 * @package AssoManager
 */

namespace AssoManager\Security;

use AssoManager\Audit\AuditLogger;
use InvalidArgumentException;
use RuntimeException;

final class PermissionManager {
	/** Capabilities defined by the Core. */
	public const CAPABILITIES = array(
		'asm_manage_settings',
		'asm_view_members',
		'asm_create_members',
		'asm_edit_members',
		'asm_manage_memberships',
		'asm_manage_payments',
		'asm_view_finances',
		'asm_manage_accounting',
		'asm_manage_events',
		'asm_manage_documents',
		'asm_manage_intranet',
		'asm_manage_communication',
	);

	/** @param AuditLogger|null $audit Audit journal when composed by Core. */
	public function __construct( private ?AuditLogger $audit = null ) {}

	/**
	 * Check an existing user's effective WordPress capability.
	 *
	 * @param int    $user_id WordPress user ID.
	 * @param string $capability Core capability.
	 * @return bool
	 */
	public function has( int $user_id, string $capability ): bool {
		return $user_id > 0 && in_array( $capability, self::CAPABILITIES, true ) && false !== get_userdata( $user_id ) && user_can( $user_id, $capability );
	}

	/**
	 * Explicitly grant or deny a Core capability to one user.
	 *
	 * @param int    $user_id WordPress user ID.
	 * @param string $capability Core capability.
	 * @param bool   $grant Whether to grant rather than deny it.
	 * @return void
	 */
	public function set( int $user_id, string $capability, bool $grant ): void {
		if ( ! current_user_can( 'asm_manage_settings' ) ) {
			throw new RuntimeException( 'Not authorized to manage capabilities.' );
		}
		if ( $user_id <= 0 || ! in_array( $capability, self::CAPABILITIES, true ) ) {
			throw new InvalidArgumentException( 'Invalid user or capability.' );
		}
		$user = get_userdata( $user_id );
		if ( false === $user ) {
			throw new InvalidArgumentException( 'Invalid user or capability.' );
		}
		$this->audit?->record( $grant ? 'permission.grant_attempt' : 'permission.deny_attempt', $user_id );
		$user->add_cap( $capability, $grant );
	}
}

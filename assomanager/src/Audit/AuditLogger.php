<?php
/**
 * Minimal, structured audit recording.
 *
 * @package AssoManager
 */

namespace AssoManager\Audit;

use InvalidArgumentException;
use RuntimeException;
use wpdb;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Audit records must be written synchronously without caching.

final class AuditLogger {
	/** @var array<string, array{string, string}> */
	private const EVENTS = array(
		'settings.update_attempt'   => array( 'settings', 'update_attempt' ),
		'module.activate_attempt'   => array( 'module', 'activate_attempt' ),
		'module.deactivate_attempt' => array( 'module', 'deactivate_attempt' ),
		'permission.grant_attempt'  => array( 'user', 'grant_attempt' ),
		'permission.deny_attempt'   => array( 'user', 'deny_attempt' ),
		'file.download_attempt'     => array( 'file', 'download_attempt' ),
		'person.create'             => array( 'person', 'create' ),
		'person.update'             => array( 'person', 'update' ),
		'person.import'             => array( 'person', 'import' ),
		'person.export'             => array( 'person', 'export' ),
		'membership_type.create'    => array( 'membership_type', 'create' ),
		'membership_type.update'    => array( 'membership_type', 'update' ),
		'membership.apply'          => array( 'membership', 'apply' ),
		'membership.attach_person'  => array( 'membership', 'attach_person' ),
		'membership.accept'         => array( 'membership', 'accept' ),
		'membership.refuse'         => array( 'membership', 'refuse' ),
		'membership.cancel'         => array( 'membership', 'cancel' ),
		'membership.renew'          => array( 'membership', 'renew' ),
		'account_link.propose'      => array( 'person', 'link_propose' ),
		'account_link.confirm'      => array( 'person', 'link_confirm' ),
		'account_link.verify'       => array( 'person', 'link_verify' ),
		'payment.record'            => array( 'payment', 'record' ),
		'payment.refund'            => array( 'payment', 'refund' ),
		'payment.receipt'           => array( 'payment', 'receipt' ),
		'membership_type.create_attempt' => array( 'membership_type', 'create_attempt' ),
		'membership_type.update_attempt' => array( 'membership_type', 'update_attempt' ),
		'event.create'              => array( 'event', 'create' ),
		'event.update'              => array( 'event', 'update' ),
		'event.cancel'              => array( 'event', 'cancel' ),
		'event.register'            => array( 'event', 'register' ),
		'event.registration_cancel' => array( 'event', 'registration_cancel' ),
		'document.create'           => array( 'document', 'create' ),
		'document.deactivate'       => array( 'document', 'deactivate' ),
		'intranet.space.create'     => array( 'intranet_space', 'create' ),
		'intranet.space.update'     => array( 'intranet_space', 'update' ),
		'intranet.space.archive'    => array( 'intranet_space', 'archive' ),
		'intranet.task.create'      => array( 'task', 'create' ),
		'intranet.task.update'      => array( 'task', 'update' ),
		'communication.announcement.create' => array( 'announcement', 'create' ),
		'communication.announcement.update' => array( 'announcement', 'update' ),
	);

	/** @param wpdb $db WordPress database connection. */
	public function __construct( private wpdb $db ) {
	}

	/**
	 * Record a known operation without accepting arbitrary context or values.
	 *
	 * @param string      $event_type Catalogued event type.
	 * @param int|null    $entity_id Internal numeric resource ID when available.
	 * @param string|null $correlation_id Optional 32-character lowercase hexadecimal correlation ID.
	 * @return string Correlation ID.
	 */
	public function record( string $event_type, ?int $entity_id = null, ?string $correlation_id = null ): string {
		if ( ! isset( self::EVENTS[ $event_type ] ) || ( null !== $entity_id && $entity_id < 1 ) || ( null !== $correlation_id && ! preg_match( '/^[a-f0-9]{32}$/D', $correlation_id ) ) ) {
			throw new InvalidArgumentException( 'Invalid audit event.' );
		}
		$correlation_id ??= bin2hex( random_bytes( 16 ) );
		$actor            = get_current_user_id();
		$result           = $this->db->insert(
			$this->db->prefix . 'asm_audit_logs',
			array(
				'event_type'     => $event_type,
				'actor_user_id'  => $actor > 0 ? $actor : null,
				'entity_type'    => self::EVENTS[ $event_type ][0],
				'entity_id'      => $entity_id,
				'action'         => self::EVENTS[ $event_type ][1],
				'context'        => '{}',
				'created_at'     => gmdate( 'Y-m-d H:i:s' ),
				'correlation_id' => $correlation_id,
			),
			array( '%s', '%d', '%s', '%d', '%s', '%s', '%s', '%s' )
		);
		if ( 1 !== $result ) {
			throw new RuntimeException( 'Cannot save audit event.' );
		}
		return $correlation_id;
	}
}

<?php
/**
 * Authorized and validated membership type management.
 *
 * @package AssoManager
 */

namespace AssoManager\Memberships;

use AssoManager\Audit\AuditLogger;
use InvalidArgumentException;
use RuntimeException;

final class MembershipTypeService {
	public const MAX_AMOUNT_CENTS    = 100000000;
	public const MAX_DURATION_MONTHS = 120;

	/**
	 * @param MembershipTypeRepositoryInterface $repository Type storage.
	 * @param AuditLogger|null                  $audit Audit journal when composed by Core.
	 */
	public function __construct( private MembershipTypeRepositoryInterface $repository, private ?AuditLogger $audit = null ) {
	}

	/**
	 * List types for users who may see or manage them.
	 *
	 * @return list<array{id: int, label: string, default_amount_cents: int, duration_months: int, active: bool}>
	 */
	public function all(): array {
		$this->authorize( array( 'asm_manage_settings', 'asm_manage_memberships', 'asm_view_members' ) );
		return $this->repository->all();
	}

	/**
	 * List active types for public membership forms.
	 *
	 * @return list<array{id: int, label: string, default_amount_cents: int, duration_months: int, active: bool}>
	 */
	public function active(): array {
		return $this->repository->active();
	}

	/**
	 * Create a type.
	 *
	 * @param array<string, mixed> $data label, default_amount_cents, duration_months and optional active.
	 * @return array{id: int, label: string, default_amount_cents: int, duration_months: int, active: bool}
	 */
	public function create( array $data ): array {
		$this->authorize( array( 'asm_manage_settings', 'asm_manage_memberships' ) );
		$values = $this->validate( $data, array( 'active' => true ) );
		$this->audit?->record( 'membership_type.create_attempt' );
		$id = $this->repository->insert( $values['label'], $values['default_amount_cents'], $values['duration_months'], $values['active'] );
		return $this->get( $id );
	}

	/**
	 * Partially update a type; historical memberships are unaffected by design.
	 *
	 * @param int                  $id Type ID.
	 * @param array<string, mixed> $data Fields to change.
	 * @return array{id: int, label: string, default_amount_cents: int, duration_months: int, active: bool}
	 */
	public function update( int $id, array $data ): array {
		$this->authorize( array( 'asm_manage_settings', 'asm_manage_memberships' ) );
		$current = $this->repository->find( $id );
		if ( null === $current ) {
			throw new InvalidArgumentException( 'Membership type not found.' );
		}
		$values = $this->validate( $data, $current );
		$this->audit?->record( 'membership_type.update_attempt', $id );
		$this->repository->update( $id, $values['label'], $values['default_amount_cents'], $values['duration_months'], $values['active'] );
		return $this->get( $id );
	}

	/**
	 * Read one type after saving.
	 *
	 * @param int $id Type ID.
	 * @return array{id: int, label: string, default_amount_cents: int, duration_months: int, active: bool}
	 */
	private function get( int $id ): array {
		return $this->repository->find( $id ) ?? throw new RuntimeException( 'Membership type disappeared after saving.' );
	}

	/**
	 * Validate submitted fields strictly, without coercion, over fallback values.
	 *
	 * @param array<string, mixed> $data Submitted fields.
	 * @param array<string, mixed> $fallback Existing or default values.
	 * @return array{label: string, default_amount_cents: int, duration_months: int, active: bool}
	 */
	private function validate( array $data, array $fallback ): array {
		$unknown = array_diff( array_keys( $data ), array( 'label', 'default_amount_cents', 'duration_months', 'active' ) );
		$values  = array_merge( $fallback, $data );
		$label   = $values['label'] ?? null;
		$amount  = $values['default_amount_cents'] ?? null;
		$months  = $values['duration_months'] ?? null;
		$active  = $values['active'] ?? null;
		if (
			array() !== $unknown
			|| ! is_string( $label ) || '' === trim( $label ) || mb_strlen( trim( $label ) ) > 191
			|| ! is_int( $amount ) || $amount < 0 || $amount > self::MAX_AMOUNT_CENTS
			|| ! is_int( $months ) || $months < 1 || $months > self::MAX_DURATION_MONTHS
			|| ! is_bool( $active )
		) {
			throw new InvalidArgumentException( 'Invalid membership type.' );
		}
		return array(
			'label'                => trim( $label ),
			'default_amount_cents' => $amount,
			'duration_months'      => $months,
			'active'               => $active,
		);
	}

	/**
	 * Require at least one of the capabilities.
	 *
	 * @param list<string> $capabilities Accepted capabilities.
	 * @return void
	 */
	private function authorize( array $capabilities ): void {
		foreach ( $capabilities as $capability ) {
			if ( current_user_can( $capability ) ) {
				return;
			}
		}
		throw new RuntimeException( 'Not authorized to manage membership types.' );
	}
}

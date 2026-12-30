<?php
/**
 * Membership type storage contract.
 *
 * @package AssoManager
 */

namespace AssoManager\Memberships;

interface MembershipTypeRepositoryInterface {
	/**
	 * List types, oldest first.
	 *
	 * @return list<array{id: int, label: string, default_amount_cents: int, duration_months: int, active: bool}>
	 */
	public function all(): array;

	/**
	 * List active types for public membership forms, oldest first.
	 *
	 * @return list<array{id: int, label: string, default_amount_cents: int, duration_months: int, active: bool}>
	 */
	public function active(): array;

	/**
	 * Find one type.
	 *
	 * @param int $id Type ID.
	 * @return array{id: int, label: string, default_amount_cents: int, duration_months: int, active: bool}|null
	 */
	public function find( int $id ): ?array;

	/**
	 * Create a validated type.
	 *
	 * @param string $label Label.
	 * @param int    $amount_cents Default amount in cents.
	 * @param int    $duration_months Duration in months.
	 * @param bool   $active Whether new requests may use it.
	 * @return int New ID.
	 */
	public function insert( string $label, int $amount_cents, int $duration_months, bool $active ): int;

	/**
	 * Replace the editable fields of a type.
	 *
	 * @param int    $id Type ID.
	 * @param string $label Label.
	 * @param int    $amount_cents Default amount in cents.
	 * @param int    $duration_months Duration in months.
	 * @param bool   $active Whether new requests may use it.
	 * @return void
	 */
	public function update( int $id, string $label, int $amount_cents, int $duration_months, bool $active ): void;
}

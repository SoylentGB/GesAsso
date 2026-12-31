<?php
/**
 * Public verified-payment contract.
 *
 * @package AssoManager
 */

namespace AssoManager\Core\Contracts;

/**
 * Records a payment after a trusted integration has verified it with its provider.
 */
interface VerifiedPaymentRecorderInterface {
	/**
	 * Record a payment confirmed by the provider's authoritative API.
	 *
	 * This method is for trusted server-side integrations only; it is not exposed
	 * through REST and does not verify provider credentials or responses itself.
	 *
	 * @param int    $due_id Membership due.
	 * @param string $provider Stable provider identifier.
	 * @param string $external_id Provider's immutable payment identifier.
	 * @param int    $amount_cents Verified amount in cents.
	 * @param string $payment_date Verified payment date, YYYY-MM-DD.
	 * @param string|null $reference Optional provider reference.
	 * @return array<string, mixed>
	 */
	public function recordVerified(
		int $due_id,
		string $provider,
		string $external_id,
		int $amount_cents,
		string $payment_date,
		?string $reference = null
	): array;
}

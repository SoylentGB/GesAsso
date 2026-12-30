<?php
/**
 * Derived paid amount, balance and due status; never stored independently.
 *
 * @package AssoManager
 */

namespace AssoManager\Members;

final class Balance {
	public const PAID      = 'payee';
	public const PARTIAL   = 'partielle';
	public const PENDING   = 'en_attente';
	public const LATE      = 'en_retard';
	public const REFUNDED  = 'remboursee';
	public const CANCELLED = 'annulee';

	/**
	 * Derive the state of a due from its payments.
	 *
	 * Priority: annulee, payee, remboursee, en_retard, then partielle or en_attente.
	 *
	 * @param int                                          $amount_cents Frozen expected amount.
	 * @param list<array{amount_cents:int|string, status:string}> $payments Payments of the due.
	 * @param string                                       $due_date Last day to pay without delay.
	 * @param string                                       $membership_status Stored membership status.
	 * @param string                                       $today Local date.
	 * @return array{paid_cents:int, balance_cents:int, status:string, late:bool}
	 */
	public static function summarize( int $amount_cents, array $payments, string $due_date, string $membership_status, string $today ): array {
		$paid     = 0;
		$refunded = false;
		foreach ( $payments as $payment ) {
			if ( 'confirme' === $payment['status'] ) {
				$paid += (int) $payment['amount_cents'];
			} else {
				$refunded = true;
			}
		}
		$balance = max( 0, $amount_cents - $paid );
		$late    = $balance > 0 && $today > $due_date;
		if ( MembershipStatus::CANCELLED === $membership_status ) {
			$status = self::CANCELLED;
		} elseif ( 0 === $balance ) {
			$status = self::PAID;
		} elseif ( $refunded && 0 === $paid ) {
			$status = self::REFUNDED;
		} elseif ( $late ) {
			$status = self::LATE;
		} else {
			$status = $paid > 0 ? self::PARTIAL : self::PENDING;
		}
		return array(
			'paid_cents'    => $paid,
			'balance_cents' => $balance,
			'status'        => $status,
			'late'          => $late,
		);
	}
}

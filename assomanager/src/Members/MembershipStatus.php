<?php
/**
 * Membership lifecycle: stored statuses, controlled transitions, effective state.
 *
 * @package AssoManager
 */

namespace AssoManager\Members;

final class MembershipStatus {
	public const REQUEST          = 'demande';
	public const REFUSED          = 'refusee';
	public const AWAITING_PAYMENT = 'en_attente_paiement';
	public const VALIDATED        = 'validee';
	public const ACTIVE           = 'active';
	public const EXPIRED          = 'expiree';
	public const CANCELLED        = 'annulee';

	public const ALL = array(
		self::REQUEST,
		self::REFUSED,
		self::AWAITING_PAYMENT,
		self::VALIDATED,
		self::ACTIVE,
		self::EXPIRED,
		self::CANCELLED,
	);

	/** Statuses that no longer reserve a period for the person. */
	public const RELEASED = array( self::REFUSED, self::CANCELLED );

	private const TRANSITIONS = array(
		self::REQUEST          => array( self::REFUSED, self::AWAITING_PAYMENT, self::VALIDATED, self::ACTIVE ),
		self::AWAITING_PAYMENT => array( self::CANCELLED, self::VALIDATED, self::ACTIVE, self::EXPIRED ),
		self::VALIDATED        => array( self::ACTIVE, self::EXPIRED, self::AWAITING_PAYMENT ),
		self::ACTIVE           => array( self::EXPIRED, self::AWAITING_PAYMENT ),
	);

	/**
	 * Whether a stored status may change to another.
	 *
	 * @param string $from Current status.
	 * @param string $to Requested status.
	 */
	public static function canTransition( string $from, string $to ): bool {
		return in_array( $to, self::TRANSITIONS[ $from ] ?? array(), true );
	}

	/**
	 * Status after acceptance, depending on whether the dues are already settled.
	 *
	 * @param int    $amount_cents Frozen amount.
	 * @param string $start_date Period start, YYYY-MM-DD.
	 * @param string $today Local date, YYYY-MM-DD.
	 */
	public static function afterAcceptance( int $amount_cents, string $start_date, string $today ): string {
		if ( $amount_cents > 0 ) {
			return self::AWAITING_PAYMENT;
		}
		return $today >= $start_date ? self::ACTIVE : self::VALIDATED;
	}

	/**
	 * Status once the due is settled; settling a past period never reactivates it.
	 *
	 * @param string $start_date Period start.
	 * @param string $end_date Period end.
	 * @param string $today Local date.
	 */
	public static function afterSettlement( string $start_date, string $end_date, string $today ): string {
		if ( $today > $end_date ) {
			return self::EXPIRED;
		}
		return $today >= $start_date ? self::ACTIVE : self::VALIDATED;
	}

	/**
	 * Read-time state; no scheduled job is needed. Dates compare lexically (ISO 8601).
	 *
	 * @param string $status Stored status.
	 * @param string $start_date Period start, inclusive.
	 * @param string $end_date Period end, inclusive.
	 * @param string $today Local date.
	 */
	public static function effective( string $status, string $start_date, string $end_date, string $today ): string {
		if ( self::VALIDATED !== $status && self::ACTIVE !== $status ) {
			return $status;
		}
		if ( $today > $end_date ) {
			return self::EXPIRED;
		}
		return $today >= $start_date ? self::ACTIVE : self::VALIDATED;
	}
}

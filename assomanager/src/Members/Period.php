<?php
/**
 * Local-date helpers; both period bounds are inclusive.
 *
 * @package AssoManager
 */

namespace AssoManager\Members;

use DateTimeImmutable;
use DateTimeZone;

final class Period {
	/**
	 * Whether a strict YYYY-MM-DD calendar date.
	 *
	 * @param mixed $value Candidate.
	 */
	public static function isDate( mixed $value ): bool {
		if ( ! is_string( $value ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/D', $value ) ) {
			return false;
		}
		$date = DateTimeImmutable::createFromFormat( '!Y-m-d', $value, new DateTimeZone( 'UTC' ) );
		return false !== $date && $date->format( 'Y-m-d' ) === $value;
	}

	/**
	 * Last day of a period of whole months, month-end clamped.
	 *
	 * @param string $start Start date.
	 * @param int    $months Duration in months, 1 to 120.
	 * @throws MembersException When the input is invalid.
	 */
	public static function endFor( string $start, int $months ): string {
		if ( ! self::isDate( $start ) || $months < 1 || $months > 120 ) {
			throw MembersException::invalid();
		}
		$date  = new DateTimeImmutable( $start, new DateTimeZone( 'UTC' ) );
		$day   = (int) $date->format( 'j' );
		$first = $date->modify( 'first day of this month' )->modify( "+{$months} months" );
		$next  = $first->setDate( (int) $first->format( 'Y' ), (int) $first->format( 'n' ), min( $day, (int) $first->format( 't' ) ) );
		return $next->modify( '-1 day' )->format( 'Y-m-d' );
	}

	/**
	 * Inclusive overlap test.
	 *
	 * @param string $start_a First period start.
	 * @param string $end_a First period end.
	 * @param string $start_b Second period start.
	 * @param string $end_b Second period end.
	 */
	public static function overlaps( string $start_a, string $end_a, string $start_b, string $end_b ): bool {
		return $start_a <= $end_b && $start_b <= $end_a;
	}
}

<?php
/**
 * Validation and normalization of person data.
 *
 * @package AssoManager
 */

namespace AssoManager\Members;

final class PersonData {
	/** Writable person fields, in CSV order. */
	public const FIELDS = array( 'member_number', 'first_name', 'last_name', 'email', 'phone', 'address' );

	private const LIMITS = array(
		'member_number' => 32,
		'first_name'    => 100,
		'last_name'     => 100,
		'email'         => 190,
		'phone'         => 32,
		'address'       => 500,
	);

	/**
	 * Validate input, rejecting unknown fields.
	 *
	 * @param array<mixed> $input Raw input.
	 * @param string[]     $allowed Accepted field names.
	 * @param bool         $partial Whether required fields may be absent (update).
	 * @return array<string, string|null>
	 * @throws MembersException When invalid.
	 */
	public static function normalize( array $input, array $allowed = self::FIELDS, bool $partial = false ): array {
		$clean = array();
		foreach ( $input as $key => $value ) {
			if ( ! is_string( $key ) || ! in_array( $key, $allowed, true ) || ! ( is_string( $value ) || null === $value ) ) {
				throw MembersException::invalid();
			}
			$value = null === $value ? '' : trim( $value );
			if ( 1 === preg_match( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value ) || mb_strlen( $value ) > self::LIMITS[ $key ] ) {
				throw MembersException::invalid();
			}
			$clean[ $key ] = '' === $value ? null : $value;
		}
		foreach ( array( 'first_name', 'last_name' ) as $required ) {
			if ( array_key_exists( $required, $clean ) ? null === $clean[ $required ] : ! $partial && in_array( $required, $allowed, true ) ) {
				throw MembersException::invalid();
			}
		}
		if ( isset( $clean['email'] ) && ( false === filter_var( $clean['email'], FILTER_VALIDATE_EMAIL ) ) ) {
			throw MembersException::invalid();
		}
		if ( isset( $clean['email'] ) ) {
			$clean['email'] = strtolower( $clean['email'] );
		}
		if ( isset( $clean['phone'] ) && 1 !== preg_match( '/^[0-9+().\s-]{3,32}$/D', $clean['phone'] ) ) {
			throw MembersException::invalid();
		}
		if ( isset( $clean['member_number'] ) && 1 !== preg_match( '/^[A-Za-z0-9._-]{1,32}$/D', $clean['member_number'] ) ) {
			throw MembersException::invalid();
		}
		return $clean;
	}
}

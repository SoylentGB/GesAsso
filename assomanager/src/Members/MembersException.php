<?php
/**
 * Business error carrying a REST-compatible status.
 *
 * @package AssoManager
 */

namespace AssoManager\Members;

use RuntimeException;

final class MembersException extends RuntimeException {
	/**
	 * Build a business error without personal data in its message.
	 *
	 * @param string $error_code Stable machine-readable code.
	 * @param int    $status HTTP status: 400, 404 or 409.
	 */
	public function __construct( public readonly string $error_code, public readonly int $status ) {
		parent::__construct( $error_code );
	}

	/** @param string $code Error code. */
	public static function invalid( string $code = 'asm_invalid_input' ): self {
		return new self( $code, 400 );
	}

	/** @param string $code Error code. */
	public static function notFound( string $code = 'asm_not_found' ): self {
		return new self( $code, 404 );
	}

	/** @param string $code Error code. */
	public static function conflict( string $code = 'asm_conflict' ): self {
		return new self( $code, 409 );
	}
}

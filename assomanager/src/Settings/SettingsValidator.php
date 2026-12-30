<?php
/**
 * Validation of simple setting values.
 *
 * @package AssoManager
 */

namespace AssoManager\Settings;

use Closure;
use InvalidArgumentException;

final class SettingsValidator {
	/**
	 * Validate a value without coercion.
	 *
	 * @param string       $type Supported scalar type.
	 * @param mixed        $value Value to validate.
	 * @param Closure|null $validate Optional additional validation.
	 * @return void
	 */
	public function validate( string $type, mixed $value, ?Closure $validate = null ): void {
		$valid = match ( $type ) {
			'string'  => is_string( $value ),
			'integer' => is_int( $value ),
			'boolean' => is_bool( $value ),
			default   => false,
		};
		if ( ! $valid || ( null !== $validate && true !== $validate( $value ) ) ) {
			throw new InvalidArgumentException( 'Invalid setting value.' );
		}
	}
}

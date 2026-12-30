<?php
/**
 * Central settings service.
 *
 * @package AssoManager
 */

namespace AssoManager\Settings;

use AssoManager\Audit\AuditLogger;
use Closure;
use InvalidArgumentException;
use RuntimeException;

final class SettingsManager {
	/** @var array<string, array<string, array{type: string, validate: ?Closure}>> */
	private array $definitions = array();

	/** @var array<string, array<string, string>> */
	private array $secrets = array();

	/**
	 * Create the service and register the Core's simple settings.
	 *
	 * @param SettingsRepository $repository Options API storage.
	 * @param SettingsValidator  $validator Value validator.
	 * @param AuditLogger|null   $audit Audit journal when composed by Core.
	 */
	public function __construct( private SettingsRepository $repository, private SettingsValidator $validator, private ?AuditLogger $audit = null ) {
		foreach ( array(
			'association.name', 'association.acronym', 'association.rna', 'association.siret',
			'association.address', 'general.locale', 'memberships.renewal_policy', 'security.retention_policy',
		) as $key ) {
			$this->register( 'global', $key, 'string' );
		}
		$this->register( 'global', 'association.email', 'string', static fn( string $value ): bool => '' === $value || false !== is_email( $value ) );
		$this->register( 'global', 'general.currency', 'string', static fn( string $value ): bool => 1 === preg_match( '/^[A-Z]{3}$/D', $value ) );
		$this->register( 'global', 'general.timezone', 'string', static fn( string $value ): bool => in_array( $value, timezone_identifiers_list(), true ) );
		$this->register( 'global', 'memberships.default_duration', 'integer', static fn( int $value ): bool => $value > 0 );
		$this->register( 'global', 'general.fiscal_year_start', 'string', static fn( string $value ): bool => 1 === preg_match( '/^(\d{2})-(\d{2})$/D', $value, $parts ) && checkdate( (int) $parts[1], (int) $parts[2], 2024 ) );
		$this->register( 'global', 'installation.completed', 'boolean' );
		$this->register( 'global', 'security.audit_enabled', 'boolean' );
	}

	/**
	 * Register a simple setting for the global scope or a module ID.
	 *
	 * @param string       $scope Global or module ID.
	 * @param string       $key Setting identifier.
	 * @param string       $type string, integer or boolean.
	 * @param Closure|null $validate Optional predicate, returning true for valid values.
	 * @return void
	 */
	public function register( string $scope, string $key, string $type, ?Closure $validate = null ): void {
		$this->validate_name( $scope, $key );
		if ( ! in_array( $type, array( 'string', 'integer', 'boolean' ), true ) || isset( $this->definitions[ $scope ][ $key ] ) || isset( $this->secrets[ $scope ][ $key ] ) ) {
			throw new InvalidArgumentException( 'Invalid or duplicate setting definition.' );
		}
		$this->definitions[ $scope ][ $key ] = array(
			'type'     => $type,
			'validate' => $validate,
		);
	}

	/**
	 * Register a secret supplied outside the database as a PHP constant.
	 *
	 * @param string $scope Global or module ID.
	 * @param string $key Secret identifier.
	 * @param string $constant Constant containing the secret.
	 * @return void
	 */
	public function registerSecret( string $scope, string $key, string $constant ): void {
		$this->validate_name( $scope, $key );
		if ( ! preg_match( '/^[A-Z][A-Z0-9_]*$/D', $constant ) || isset( $this->definitions[ $scope ][ $key ] ) || isset( $this->secrets[ $scope ][ $key ] ) ) {
			throw new InvalidArgumentException( 'Invalid or duplicate secret definition.' );
		}
		$this->secrets[ $scope ][ $key ] = $constant;
	}

	/**
	 * Read a registered non-secret setting.
	 *
	 * @param string $scope Global or module ID.
	 * @param string $key Setting identifier.
	 * @return mixed Null when not set.
	 */
	public function get( string $scope, string $key ): mixed {
		$this->authorize();
		$definition = $this->definition( $scope, $key );
		$value      = $this->repository->get( $scope, $key );
		if ( null !== $value ) {
			$this->validator->validate( $definition['type'], $value, $definition['validate'] );
		}
		return $value;
	}

	/**
	 * Validate and persist a registered non-secret setting.
	 *
	 * @param string $scope Global or module ID.
	 * @param string $key Setting identifier.
	 * @param mixed  $value Value to save.
	 * @return void
	 */
	public function set( string $scope, string $key, mixed $value ): void {
		$this->authorize();
		$definition = $this->definition( $scope, $key );
		$this->validator->validate( $definition['type'], $value, $definition['validate'] );
		$this->audit?->record( 'settings.update_attempt' );
		$this->repository->set( $scope, $key, $value );
	}

	/**
	 * Return registered, non-secret settings for a scope.
	 *
	 * @param string $scope Setting scope.
	 * @return array<string, mixed>
	 */
	public function getAll( string $scope ): array {
		$this->authorize();
		$values = array();
		foreach ( $this->definitions[ $scope ] ?? array() as $key => $definition ) {
			$values[ $key ] = $this->get( $scope, $key );
		}
		return $values;
	}

	/**
	 * Validate all submitted values before making any changes.
	 *
	 * @param string               $scope Setting scope.
	 * @param array<string, mixed> $values Setting values.
	 * @return void
	 */
	public function setAll( string $scope, array $values ): void {
		$this->authorize();
		foreach ( $values as $key => $value ) {
			$definition = $this->definition( $scope, $key );
			$this->validator->validate( $definition['type'], $value, $definition['validate'] );
		}
		foreach ( $values as $key => $value ) {
			$this->set( $scope, $key, $value );
		}
	}

	/**
	 * Describe the registered non-secret settings, including unset values.
	 *
	 * @param string $scope Setting scope.
	 * @return array<string, array{type: list<string>}>
	 */
	public function schema( string $scope ): array {
		$properties = array();
		foreach ( $this->definitions[ $scope ] ?? array() as $key => $definition ) {
			$properties[ $key ] = array( 'type' => array( $definition['type'], 'null' ) );
		}
		return $properties;
	}

	/**
	 * Read a secret explicitly, never through ordinary settings storage.
	 *
	 * @param string $scope Global or module ID.
	 * @param string $key Secret identifier.
	 * @return string
	 */
	public function getSecret( string $scope, string $key ): string {
		$this->authorize();
		$constant = $this->secrets[ $scope ][ $key ] ?? null;
		if ( null === $constant || ! defined( $constant ) ) {
			throw new RuntimeException( 'Secret is not configured.' );
		}
		$value = constant( $constant );
		if ( ! is_string( $value ) || '' === $value ) {
			throw new RuntimeException( 'Secret is not configured.' );
		}
		return $value;
	}

	/**
	 * Check the server-side settings capability.
	 *
	 * @return void
	 */
	private function authorize(): void {
		if ( ! current_user_can( 'asm_manage_settings' ) ) {
			throw new RuntimeException( 'Not authorized to manage settings.' );
		}
	}

	/**
	 * Look up a registered non-secret setting.
	 *
	 * @param string $scope Setting scope.
	 * @param string $key Setting identifier.
	 * @return array{type: string, validate: ?Closure}
	 */
	private function definition( string $scope, string $key ): array {
		if ( ! isset( $this->definitions[ $scope ][ $key ] ) ) {
			throw new InvalidArgumentException( 'Unknown setting.' );
		}
		return $this->definitions[ $scope ][ $key ];
	}

	/**
	 * Enforce bounded, unambiguous identifiers.
	 *
	 * @param string $scope Setting scope.
	 * @param string $key Setting identifier.
	 * @return void
	 */
	private function validate_name( string $scope, string $key ): void {
		if ( strlen( $scope ) > 191 || strlen( $key ) > 191 || ! preg_match( '/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $scope ) || ! preg_match( '/^[a-z0-9]+(?:[._-][a-z0-9]+)*$/D', $key ) ) {
			throw new InvalidArgumentException( 'Invalid setting identifier.' );
		}
	}
}

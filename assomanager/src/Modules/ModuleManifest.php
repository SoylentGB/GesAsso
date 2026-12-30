<?php
/**
 * Validated module metadata.
 *
 * @package AssoManager
 */

namespace AssoManager\Modules;

use InvalidArgumentException;
use JsonException;

final class ModuleManifest {
	/** @var array{id: string, name: string, description: string, version: string, required_core: string, dependencies: list<string>, edition: string, default_enabled: bool, capabilities: list<string>, class: string} */
	private array $data;

	/**
	 * Load and validate a trusted local manifest.
	 *
	 * @param string $path Manifest path.
	 * @param string $core_version Current Core version.
	 */
	public function __construct( string $path, string $core_version ) {
		$json = file_get_contents( $path );
		if ( false === $json ) {
			throw new InvalidArgumentException( "Cannot read module manifest: {$path}" );
		}
		try {
			$decoded = json_decode( $json, false, 512, JSON_THROW_ON_ERROR );
		} catch ( JsonException $e ) {
			throw new InvalidArgumentException( "Invalid module manifest JSON: {$path}", 0, $e );
		}
		if ( ! is_object( $decoded ) ) {
			throw new InvalidArgumentException( "Module manifest must be an object: {$path}" );
		}
		$data = get_object_vars( $decoded );
		foreach ( array( 'id', 'name', 'description', 'version', 'required_core', 'edition', 'class' ) as $field ) {
			if ( ! isset( $data[ $field ] ) || ! is_string( $data[ $field ] ) || '' === trim( $data[ $field ] ) ) {
				throw new InvalidArgumentException( "Invalid {$field} in module manifest: {$path}" );
			}
		}
		/** @var array{id: string, name: string, description: string, version: string, required_core: string, edition: string, class: string, dependencies?: mixed, capabilities?: mixed, default_enabled?: mixed} $data */
		if ( strlen( $data['id'] ) > 191 || ! preg_match( '/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $data['id'] ) || basename( dirname( $path ) ) !== $data['id'] ) {
			throw new InvalidArgumentException( "Invalid module id in manifest: {$path}" );
		}
		foreach ( array( 'version', 'required_core' ) as $field ) {
			if ( ! preg_match( '/^(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)$/D', $data[ $field ] ) ) {
				throw new InvalidArgumentException( "Invalid {$field} in module manifest: {$path}" );
			}
		}
		if ( version_compare( $data['required_core'], $core_version, '>' ) ) {
			throw new InvalidArgumentException( "Module requires Core {$data['required_core']}: {$data['id']}" );
		}
		if ( ! in_array( $data['edition'], array( 'free', 'premium' ), true ) || ! isset( $data['default_enabled'] ) || ! is_bool( $data['default_enabled'] ) ) {
			throw new InvalidArgumentException( "Invalid edition or default state: {$path}" );
		}
		foreach ( array( 'dependencies', 'capabilities' ) as $field ) {
			if ( ! isset( $data[ $field ] ) || ! is_array( $data[ $field ] ) || ! array_is_list( $data[ $field ] ) ) {
				throw new InvalidArgumentException( "Invalid {$field} in module manifest: {$path}" );
			}
			$seen = array();
			foreach ( $data[ $field ] as $value ) {
				if ( ! is_string( $value ) || '' === trim( $value ) || in_array( $value, $seen, true ) || ( 'dependencies' === $field && ! preg_match( '/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $value ) ) ) {
					throw new InvalidArgumentException( "Invalid {$field} in module manifest: {$path}" );
				}
				$seen[] = $value;
			}
		}
		/** @var array{id: string, name: string, description: string, version: string, required_core: string, dependencies: list<string>, edition: string, default_enabled: bool, capabilities: list<string>, class: string} $data */
		$this->data = $data;
	}

	/** @return string Stable module identifier. */
	public function getId(): string {
		return $this->data['id'];
	}

	/** @return string Module version. */
	public function getVersion(): string {
		return $this->data['version'];
	}

	/** @return string Fully qualified module class. */
	public function getClass(): string {
		return $this->data['class'];
	}

	/** @return list<string> */
	public function getDependencies(): array {
		return $this->data['dependencies'];
	}

	/** @return bool Default enabled state. */
	public function isDefaultEnabled(): bool {
		return $this->data['default_enabled'];
	}

	/**
	 * Return all validated metadata.
	 *
	 * @return array{id: string, name: string, description: string, version: string, required_core: string, dependencies: list<string>, edition: string, default_enabled: bool, capabilities: list<string>, class: string}
	 */
	public function toArray(): array {
		return $this->data;
	}
}

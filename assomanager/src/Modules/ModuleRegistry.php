<?php
/**
 * Trusted module catalogue.
 *
 * @package AssoManager
 */

namespace AssoManager\Modules;

use InvalidArgumentException;
use RuntimeException;

final class ModuleRegistry {
	/** @var array<string, ModuleManifest> */
	private array $manifests = array();

	/** @var array<string, ModuleInterface> */
	private array $modules = array();

	/**
	 * Discover local manifests in deterministic path order.
	 *
	 * @param string $directory Trusted modules directory.
	 * @param string $core_version Current Core version.
	 * @return void
	 */
	public function discover( string $directory, string $core_version ): void {
		if ( ! is_dir( $directory ) ) {
			return;
		}
		$paths = glob( rtrim( $directory, '/' ) . '/*/manifest.json' );
		if ( false === $paths ) {
			throw new RuntimeException( "Cannot discover modules in: {$directory}" );
		}
		sort( $paths, SORT_STRING );
		$manifests = $this->manifests;
		$modules   = $this->modules;
		foreach ( $paths as $path ) {
			$manifest = new ModuleManifest( $path, $core_version );
			$id       = $manifest->getId();
			if ( isset( $manifests[ $id ] ) ) {
				throw new InvalidArgumentException( "Duplicate module: {$id}" );
			}
			$class = $manifest->getClass();
			if ( ! class_exists( $class ) || ! is_subclass_of( $class, ModuleInterface::class ) ) {
				throw new InvalidArgumentException( "Invalid module class for: {$id}" );
			}
			$module = new $class();
			if ( $module->getId() !== $id || $module->getVersion() !== $manifest->getVersion() ) {
				throw new InvalidArgumentException( "Module metadata does not match manifest: {$id}" );
			}
			$manifests[ $id ] = $manifest;
			$modules[ $id ]   = $module;
		}
		$this->manifests = $manifests;
		$this->modules   = $modules;
	}

	/** @return array<string, ModuleManifest> */
	public function getManifests(): array {
		return $this->manifests;
	}

	/**
	 * Find a validated manifest.
	 *
	 * @param string $id Module identifier.
	 * @return ModuleManifest
	 */
	public function getManifest( string $id ): ModuleManifest {
		if ( ! isset( $this->manifests[ $id ] ) ) {
			throw new InvalidArgumentException( "Unknown module: {$id}" );
		}
		return $this->manifests[ $id ];
	}

	/**
	 * Find a module instance.
	 *
	 * @param string $id Module identifier.
	 * @return ModuleInterface
	 */
	public function getModule( string $id ): ModuleInterface {
		$this->getManifest( $id );
		return $this->modules[ $id ];
	}
}

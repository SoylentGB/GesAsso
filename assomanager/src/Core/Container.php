<?php
/**
 * Explicit service container.
 *
 * @package AssoManager
 */

namespace AssoManager\Core;

use AssoManager\Core\Contracts\ContainerInterface;
use Closure;
use InvalidArgumentException;
use RuntimeException;

/**
 * Builds and caches services for one composition.
 */
final class Container implements ContainerInterface {
	/** @var array<string, Closure(ContainerInterface): mixed> */
	private array $factories = array();

	/** @var array<string, object> */
	private array $instances = array();

	/** @var array<string, bool> */
	private array $resolving = array();

	/**
	 * Register a service factory.
	 *
	 * @param string                              $id Service identifier.
	 * @param Closure(ContainerInterface): mixed  $factory Explicit service factory.
	 * @return void
	 */
	public function set( string $id, Closure $factory ): void {
		if ( $this->has( $id ) ) {
			throw new InvalidArgumentException( "Service already registered: {$id}" );
		}

		$this->factories[ $id ] = $factory;
	}

	/**
	 * {@inheritDoc}
	 */
	public function has( string $id ): bool {
		return isset( $this->factories[ $id ] );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get( string $id ): object {
		if ( ! $this->has( $id ) ) {
			throw new InvalidArgumentException( "Unknown service: {$id}" );
		}

		if ( isset( $this->instances[ $id ] ) ) {
			return $this->instances[ $id ];
		}

		if ( isset( $this->resolving[ $id ] ) ) {
			throw new RuntimeException( "Circular service dependency: {$id}" );
		}

		$this->resolving[ $id ] = true;
		try {
			$instance = ( $this->factories[ $id ] )( $this );
			if ( ! is_object( $instance ) ) {
				throw new RuntimeException( "Service factory must return an object: {$id}" );
			}
			$this->instances[ $id ] = $instance;
			return $instance;
		} finally {
			unset( $this->resolving[ $id ] );
		}
	}
}

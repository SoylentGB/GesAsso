<?php
/**
 * Module dependency and lifecycle management.
 *
 * @package AssoManager
 */

namespace AssoManager\Modules;

use AssoManager\Audit\AuditLogger;
use AssoManager\Events\Event;
use AssoManager\Events\EventDispatcherInterface;
use RuntimeException;

final class ModuleManager {
	private ModuleRegistry $registry;
	private ModuleStateStoreInterface $states;

	/** @var list<string> */
	private array $fundamental;

	/**
	 * @param ModuleRegistry                $registry Validated module catalogue.
	 * @param ModuleStateStoreInterface     $states Enabled state storage.
	 * @param list<string>                  $fundamental Core-owned list of mandatory module IDs.
	 * @param EventDispatcherInterface|null $events Internal event delivery, when composed by Core.
	 * @param AuditLogger|null              $audit Audit journal when composed by Core.
	 */
	public function __construct( ModuleRegistry $registry, ModuleStateStoreInterface $states, array $fundamental = array(), private ?EventDispatcherInterface $events = null, private ?AuditLogger $audit = null ) {
		$this->registry    = $registry;
		$this->states      = $states;
		$this->fundamental = $fundamental;
	}

	/**
	 * Resolve the effective enabled state.
	 *
	 * @param string $id Module identifier.
	 * @return bool
	 */
	public function isEnabled( string $id ): bool {
		$manifest = $this->registry->getManifest( $id );
		return in_array( $id, $this->fundamental, true ) || ( $this->states->get( $id ) ?? $manifest->isDefaultEnabled() );
	}

	/**
	 * Enable a module after checking its complete dependency graph.
	 *
	 * @param string $id Module identifier.
	 * @return void
	 */
	public function enable( string $id ): void {
		if ( $this->isEnabled( $id ) ) {
			return;
		}
		$this->resolve( $id );
		$this->audit?->record( 'module.activate_attempt' );
		$this->states->set( $id, true );
		$this->events?->dispatch( Event::create( 'module.activated', 'module', $id ) );
	}

	/**
	 * Disable a module without deleting its data or undoing registered hooks.
	 *
	 * @param string $id Module identifier.
	 * @return void
	 */
	public function disable( string $id ): void {
		if ( in_array( $id, $this->fundamental, true ) ) {
			throw new RuntimeException( "Cannot disable fundamental module: {$id}" );
		}
		if ( ! $this->isEnabled( $id ) ) {
			return;
		}
		foreach ( $this->registry->getManifests() as $other_id => $manifest ) {
			if ( $this->isEnabled( $other_id ) && in_array( $id, $manifest->getDependencies(), true ) ) {
				throw new RuntimeException( "Module {$id} is required by {$other_id}" );
			}
		}
		$this->audit?->record( 'module.deactivate_attempt' );
		$this->states->set( $id, false );
		$this->events?->dispatch( Event::create( 'module.deactivated', 'module', $id ) );
	}

	/**
	 * Register all enabled modules before booting them in dependency order.
	 *
	 * @return void
	 */
	public function boot(): void {
		$order = $this->resolve();
		foreach ( $order as $id ) {
			$this->registry->getModule( $id )->register();
		}
		foreach ( $order as $id ) {
			$this->registry->getModule( $id )->boot();
		}
	}

	/**
	 * Resolve enabled modules, optionally treating one module as enabled.
	 *
	 * @param string|null $enabling Module being enabled.
	 * @return list<string>
	 */
	private function resolve( ?string $enabling = null ): array {
		$order    = array();
		$visiting = array();
		$visited  = array();
		$visit    = function ( string $id ) use ( &$visit, &$order, &$visiting, &$visited, $enabling ): void {
			if ( isset( $visited[ $id ] ) ) {
				return;
			}
			if ( isset( $visiting[ $id ] ) ) {
				throw new RuntimeException( "Circular module dependency: {$id}" );
			}
			$visiting[ $id ] = true;
			foreach ( $this->registry->getManifest( $id )->getDependencies() as $dependency ) {
				if ( ! isset( $this->registry->getManifests()[ $dependency ] ) ) {
					throw new RuntimeException( "Missing module dependency {$dependency} required by {$id}" );
				}
				if ( $dependency !== $enabling && ! $this->isEnabled( $dependency ) ) {
					throw new RuntimeException( "Disabled module dependency {$dependency} required by {$id}" );
				}
				$visit( $dependency );
			}
			unset( $visiting[ $id ] );
			$visited[ $id ] = true;
			$order[]        = $id;
		};
		foreach ( $this->registry->getManifests() as $id => $manifest ) {
			if ( $id === $enabling || $this->isEnabled( $id ) ) {
				$visit( $id );
			}
		}
		return $order;
	}
}

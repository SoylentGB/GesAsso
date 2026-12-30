<?php
/**
 * Request-local module states.
 *
 * @package AssoManager
 */

namespace AssoManager\Modules;

final class MemoryModuleStateStore implements ModuleStateStoreInterface {
	/** @var array<string, bool> */
	private array $states = array();

	/** {@inheritDoc} */
	public function get( string $id ): ?bool {
		return $this->states[ $id ] ?? null;
	}

	/** {@inheritDoc} */
	public function set( string $id, bool $enabled ): void {
		$this->states[ $id ] = $enabled;
	}
}

<?php
/**
 * Module state storage contract.
 *
 * @package AssoManager
 */

namespace AssoManager\Modules;

interface ModuleStateStoreInterface {
	/**
	 * Return null when no state has been saved.
	 *
	 * @param string $id Module identifier.
	 * @return bool|null
	 */
	public function get( string $id ): ?bool;

	/**
	 * Save the enabled state without changing module data.
	 *
	 * @param string $id Module identifier.
	 * @param bool   $enabled Enabled state.
	 * @return void
	 */
	public function set( string $id, bool $enabled ): void;
}

<?php
/**
 * Module lifecycle contract.
 *
 * @package AssoManager
 */

namespace AssoManager\Modules;

interface ModuleInterface {
	/** @return string Stable module identifier. */
	public function getId(): string;

	/** @return string Module version. */
	public function getVersion(): string;

	/** @return void */
	public function register(): void;

	/** @return void */
	public function boot(): void;
}

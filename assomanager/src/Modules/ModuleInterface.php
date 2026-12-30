<?php
/**
 * Module lifecycle contract.
 *
 * @package AssoManager
 */

namespace AssoManager\Modules;

interface ModuleInterface {
	public function getId(): string;

	public function getVersion(): string;

	public function register(): void;

	public function boot(): void;
}

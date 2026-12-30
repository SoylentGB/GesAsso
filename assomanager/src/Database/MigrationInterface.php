<?php
/**
 * Versioned schema change.
 *
 * @package AssoManager
 */

namespace AssoManager\Database;

interface MigrationInterface {
	/**
	 * Apply a change, safely repeatable after partially committed DDL.
	 *
	 * @return void
	 */
	public function up(): void;

	/**
	 * Explicit maintenance operation; never called automatically.
	 *
	 * @return void
	 */
	public function down(): void;
}

<?php
/**
 * Public task-handler contract.
 *
 * @package AssoManager
 */

namespace AssoManager\Tasks;

/**
 * Handles one stable task type.
 */
interface TaskHandlerInterface {
	public function type(): string;

	public function handle( TaskInterface $task ): void;
}

<?php
/**
 * Public task-scheduler contract.
 *
 * @package AssoManager
 */

namespace AssoManager\Tasks;

use DateTimeImmutable;

/**
 * Dispatches and schedules idempotent tasks independently of WP-Cron.
 */
interface TaskSchedulerInterface {
	/**
	 * Queue a task for immediate execution.
	 *
	 * @param array<string, bool|float|int|string|null> $payload Scalar task data.
	 * @param string|null $idempotency_key Optional stable key.
	 */
	public function dispatch( string $type, array $payload = array(), ?string $idempotency_key = null ): int;

	/**
	 * Schedule a task for a UTC instant.
	 *
	 * @param array<string, bool|float|int|string|null> $payload Scalar task data.
	 * @param string|null $idempotency_key Optional stable key.
	 */
	public function schedule( string $type, array $payload, DateTimeImmutable $run_at, ?string $idempotency_key = null ): int;

	/** Register one handler for its task type. */
	public function registerHandler( TaskHandlerInterface $handler ): void;

	/** Cancel a task that has not started. */
	public function cancel( int $task_id ): bool;

	/** Run one due task; intended to be called by the scheduler adapter. */
	public function run( int $task_id ): void;

	/** Requeue expired worker claims and restore overdue WP-Cron wakeups. */
	public function recover(): void;
}

<?php
/**
 * Public scheduled-task contract.
 *
 * @package AssoManager
 */

namespace AssoManager\Tasks;

use DateTimeImmutable;

/**
 * Immutable task passed to a registered handler.
 */
interface TaskInterface {
	public function id(): int;

	public function type(): string;

	/** @return array<string, bool|float|int|string|null> */
	public function payload(): array;

	public function scheduledAt(): DateTimeImmutable;

	public function attempt(): int;

	public function maxAttempts(): int;

	/** Extend the worker lease while a long-running handler is still active. */
	public function heartbeat(): bool;
}

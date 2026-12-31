<?php
/**
 * Immutable scheduled task.
 *
 * @package AssoManager
 */

namespace AssoManager\Tasks;

use Closure;
use DateTimeImmutable;
use DateTimeZone;

final class Task implements TaskInterface {
	/**
	 * @param array<string, bool|float|int|string|null> $payload
	 */
	public function __construct(
		private readonly int $task_id,
		private readonly string $task_type,
		private readonly array $task_payload,
		private readonly DateTimeImmutable $run_at,
		private readonly int $attempts,
		private readonly int $max_attempts,
		private readonly Closure $renew_lease
	) {
	}

	public function id(): int {
		return $this->task_id;
	}

	public function type(): string {
		return $this->task_type;
	}

	public function payload(): array {
		return $this->task_payload;
	}

	public function scheduledAt(): DateTimeImmutable {
		return $this->run_at->setTimezone( new DateTimeZone( 'UTC' ) );
	}

	public function attempt(): int {
		return $this->attempts;
	}

	public function maxAttempts(): int {
		return $this->max_attempts;
	}

	public function heartbeat(): bool {
		return ( $this->renew_lease )();
	}
}

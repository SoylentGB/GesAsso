<?php
/**
 * Public Core API implementation.
 *
 * @package AssoManager
 */

namespace AssoManager\Core;

use AssoManager\Core\Contracts\CoreApiInterface;
use AssoManager\Core\Contracts\VerifiedPaymentRecorderInterface;
use AssoManager\Events\EventDispatcherInterface;
use AssoManager\Tasks\TaskSchedulerInterface;

/**
 * Versioned integration surface for trusted extensions.
 */
final class CoreApi implements CoreApiInterface {
	public const VERSION = '0.1.0';

	public function __construct(
		private EventDispatcherInterface $event_dispatcher,
		private VerifiedPaymentRecorderInterface $payment_recorder,
		private TaskSchedulerInterface $task_scheduler
	) {
	}

	public function version(): string {
		return self::VERSION;
	}

	public function events(): EventDispatcherInterface {
		return $this->event_dispatcher;
	}

	public function payments(): VerifiedPaymentRecorderInterface {
		return $this->payment_recorder;
	}

	public function tasks(): TaskSchedulerInterface {
		return $this->task_scheduler;
	}
}

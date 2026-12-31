<?php
/**
 * Stable public Core API.
 *
 * @package AssoManager
 */

namespace AssoManager\Core\Contracts;

use AssoManager\Events\EventDispatcherInterface;
use AssoManager\Tasks\TaskSchedulerInterface;

/**
 * Services supported as a public integration surface.
 */
interface CoreApiInterface {
	/** Return the public Core compatibility version. */
	public function version(): string;

	/** Return the public business-event dispatcher. */
	public function events(): EventDispatcherInterface;

	/** Return the verified system-payment recorder. */
	public function payments(): VerifiedPaymentRecorderInterface;

	/** Return the public task scheduler. */
	public function tasks(): TaskSchedulerInterface;
}

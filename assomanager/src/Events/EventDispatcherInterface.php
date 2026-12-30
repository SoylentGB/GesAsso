<?php
/**
 * Internal event dispatch contract.
 *
 * @package AssoManager
 */

namespace AssoManager\Events;

interface EventDispatcherInterface {
	/**
	 * Deliver synchronously to each registered consumer.
	 *
	 * @param EventInterface $event Immutable event to deliver.
	 * @return void
	 * @throws EventDispatchException When one or more consumers fail.
	 */
	public function dispatch( EventInterface $event ): void;
}

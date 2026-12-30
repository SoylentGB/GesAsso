<?php
/**
 * Serialized consumer execution contract.
 *
 * @package AssoManager
 */

namespace AssoManager\Events;

interface EventConsumptionStoreInterface {
	/**
	 * Skip completed pairs, exclude concurrent execution and record only success.
	 *
	 * Failures must propagate without marking the pair completed.
	 *
	 * @param string   $consumer_id Stable consumer identifier.
	 * @param string   $event_id Stable event identifier.
	 * @param callable $consumer Work to execute.
	 * @phpstan-param callable(): void $consumer
	 * @return void
	 */
	public function consume( string $consumer_id, string $event_id, callable $consumer ): void;
}

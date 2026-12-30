<?php
/**
 * Observable failures from one delivery attempt.
 *
 * @package AssoManager
 */

namespace AssoManager\Events;

use RuntimeException;
use Throwable;

final class EventDispatchException extends RuntimeException {
	/**
	 * Retain failures without automatically logging payloads or exception details.
	 *
	 * @param EventInterface $event Original envelope for explicit redelivery.
	 * @param array          $failures Errors keyed by consumer identity.
	 * @phpstan-param array<string, Throwable> $failures
	 */
	public function __construct( private readonly EventInterface $event, private readonly array $failures ) {
		parent::__construct( 'Internal event delivery failed; inspect consumer failures in a restricted monitoring context.' );
	}

	/** @return EventInterface Original envelope, preserving identity on retry. */
	public function getEvent(): EventInterface {
		return $this->event;
	}

	/** @return array<string, Throwable> Consumer failures for restricted monitoring. */
	public function getFailures(): array {
		return $this->failures;
	}
}

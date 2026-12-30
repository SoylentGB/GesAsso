<?php
/**
 * Synchronous, independently retryable event consumers.
 *
 * @package AssoManager
 */

namespace AssoManager\Events;

use Throwable;

final class EventDispatcher implements EventDispatcherInterface {
	/**
	 * Compose subscriptions and persistent delivery receipts.
	 *
	 * @param EventRegistry                  $registry Registered consumers.
	 * @param EventConsumptionStoreInterface $consumptions Serialized success storage.
	 */
	public function __construct( private EventRegistry $registry, private EventConsumptionStoreInterface $consumptions ) {
	}

	/** {@inheritDoc} */
	public function dispatch( EventInterface $event ): void {
		$failures = array();
		foreach ( $this->registry->getSubscribers( $event->getName() ) as $id => $subscriber ) {
			try {
				$this->consumptions->consume( $id, $event->getId(), static fn() => $subscriber->handle( $event ) );
			} catch ( Throwable $error ) {
				$failures[ $id ] = $error;
			}
		}
		if ( array() !== $failures ) {
			throw new EventDispatchException( $event, $failures );
		}
	}
}

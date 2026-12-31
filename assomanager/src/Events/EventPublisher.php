<?php
/**
 * Post-commit business-event publisher.
 *
 * @package AssoManager
 */

namespace AssoManager\Events;

use Throwable;

/**
 * Prevents consumer failures from turning committed business writes into failed requests.
 */
final class EventPublisher {
	public function __construct( private EventDispatcherInterface $dispatcher ) {
	}

	/**
	 * Publish an event and expose failed deliveries for supervised redelivery.
	 */
	public function publish( EventInterface $event ): bool {
		try {
			$this->dispatcher->dispatch( $event );
			return true;
		} catch ( EventDispatchException $failure ) {
			if ( function_exists( 'do_action' ) ) {
				try {
					do_action( 'assomanager_event_dispatch_failed', $failure->getEvent(), $failure->getFailures() );
				} catch ( Throwable ) {
					// A monitoring hook must not turn a committed business write into a failed request.
				}
			}
			error_log( sprintf( 'AssoManager event delivery failed for %s (%s).', $event->getName(), $event->getId() ) );
			return false;
		}
	}
}

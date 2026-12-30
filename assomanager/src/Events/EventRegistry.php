<?php
/**
 * Explicit internal event subscriptions.
 *
 * @package AssoManager
 */

namespace AssoManager\Events;

use InvalidArgumentException;

final class EventRegistry {
	/** @var array<string, array<string, EventSubscriberInterface>> */
	private array $subscriptions = array();

	/** @var array<string, bool> */
	private array $ids = array();

	/**
	 * Register a consumer once, before dispatch.
	 *
	 * @param EventSubscriberInterface $subscriber Consumer.
	 * @return void
	 * @throws InvalidArgumentException When identity or subscriptions are invalid.
	 */
	public function register( EventSubscriberInterface $subscriber ): void {
		$id    = $subscriber->getId();
		$names = $subscriber->getSubscribedEvents();
		if ( ! preg_match( '/^[a-z][a-z0-9_.-]*$/D', $id ) || strlen( $id ) > 191 || isset( $this->ids[ $id ] ) || array() === $names ) {
			throw new InvalidArgumentException( 'Invalid or duplicate event consumer.' );
		}
		foreach ( $names as $name ) {
			if ( ! preg_match( '/^[a-z][a-z0-9_]*(?:\.[a-z][a-z0-9_]*)+$/D', $name ) || strlen( $name ) > 191 ) {
				throw new InvalidArgumentException( 'Invalid event subscription.' );
			}
		}
		$this->ids[ $id ] = true;
		foreach ( $names as $name ) {
			$this->subscriptions[ $name ][ $id ] = $subscriber;
		}
	}

	/**
	 * Return consumers in registration order.
	 *
	 * @param string $name Event name.
	 * @return array<string, EventSubscriberInterface>
	 */
	public function getSubscribers( string $name ): array {
		return $this->subscriptions[ $name ] ?? array();
	}
}

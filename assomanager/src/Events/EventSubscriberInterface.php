<?php
/**
 * Stable consumer identity and subscriptions.
 *
 * @package AssoManager
 */

namespace AssoManager\Events;

interface EventSubscriberInterface {
	/** @return string Stable consumer identifier, unchanged between requests. */
	public function getId(): string;

	/** @return list<string> Exact documented event names. */
	public function getSubscribedEvents(): array;

	/**
	 * Perform idempotent work and throw on failure or unsupported versions.
	 *
	 * @param EventInterface $event Event being consumed.
	 * @return void
	 */
	public function handle( EventInterface $event ): void;
}

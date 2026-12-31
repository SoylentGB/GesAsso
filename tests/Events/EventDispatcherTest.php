<?php
/**
 * Internal event contracts, delivery isolation and retry tests.
 *
 * @package AssoManager
 */

namespace AssoManager\Tests\Events;

use AssoManager\Core\Container;
use AssoManager\Core\ServiceProvider;
use AssoManager\Events\Event;
use AssoManager\Events\EventConsumptionStoreInterface;
use AssoManager\Events\EventDispatcher;
use AssoManager\Events\EventDispatcherInterface;
use AssoManager\Events\EventDispatchException;
use AssoManager\Events\EventInterface;
use AssoManager\Events\EventRegistry;
use AssoManager\Events\EventPublisher;
use AssoManager\Events\EventSubscriberInterface;
use Closure;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class EventDispatcherTest extends TestCase {
	private EventRegistry $registry;
	private EventConsumptionStoreInterface $consumptions;
	private EventDispatcher $dispatcher;

	protected function setUp(): void {
		$this->registry     = new EventRegistry();
		$this->consumptions = new class() implements EventConsumptionStoreInterface {
			/** @var array<string, bool> */
			private array $completed = array();

			/** {@inheritDoc} */
			public function consume( string $consumer_id, string $event_id, callable $consumer ): void {
				$key = $consumer_id . ':' . $event_id;
				if ( ! isset( $this->completed[ $key ] ) ) {
					$consumer();
					$this->completed[ $key ] = true;
				}
			}
		};
		$this->dispatcher = new EventDispatcher( $this->registry, $this->consumptions );
	}

	/** Metadata survives reconstruction and dates are normalized, not reinterpreted. */
	public function test_event_contract_and_utc_normalization(): void {
		$date  = new DateTimeImmutable( '2027-01-03T12:15:00+02:00' );
		$event = new Event( 'event-1', 'member.created', 2, $date, 'member', '42', 'operation-1', array( 'source' => 'admin' ) );
		self::assertSame( 'event-1', $event->getId() );
		self::assertSame( 'member.created', $event->getName() );
		self::assertSame( 2, $event->getVersion() );
		self::assertSame( '2027-01-03T10:15:00+00:00', $event->getOccurredAt()->format( 'c' ) );
		self::assertSame( 'UTC', $event->getOccurredAt()->format( 'e' ) );
		self::assertSame( 'member', $event->getResourceType() );
		self::assertSame( '42', $event->getResourceId() );
		self::assertSame( 'operation-1', $event->getCorrelationId() );
		$data           = $event->getData();
		$data['source'] = 'changed';
		self::assertSame( array( 'source' => 'admin' ), $event->getData() );
		self::assertSame( '2027-01-03T12:15:00+02:00', $date->format( 'c' ) );
	}

	/** New occurrences have distinct identities and can share a correlation. */
	public function test_factory_creates_new_occurrences(): void {
		$first  = Event::create( 'member.created', 'member', '42' );
		$second = Event::create( 'member.updated', 'member', '42', array(), $first->getCorrelationId() );
		self::assertNotSame( $first->getId(), $second->getId() );
		self::assertSame( $first->getId(), $first->getCorrelationId() );
		self::assertSame( $first->getCorrelationId(), $second->getCorrelationId() );
		self::assertSame( 1, $first->getVersion() );
	}

	/** Caller-held PHP references cannot mutate an already published payload. */
	public function test_payload_does_not_retain_external_references(): void {
		$source = 'initial';
		$event  = Event::create( 'member.created', 'member', '42', array( 'source' => &$source ) );
		$source = 'changed';
		self::assertSame( array( 'source' => 'initial' ), $event->getData() );
	}

	/** Empty identities, invalid versions and mutable payloads are rejected. */
	public function test_invalid_envelopes_are_rejected(): void {
		foreach ( array(
			array( '', 'member.created', 1, 'member', '42', 'operation-1', array() ),
			array( 'id', 'invalid', 1, 'member', '42', 'operation-1', array() ),
			array( 'id', 'member.created', 0, 'member', '42', 'operation-1', array() ),
			array( 'id', 'member.created', 1, '', '42', 'operation-1', array() ),
			array( 'id', 'member.created', 1, 'member', '', 'operation-1', array() ),
			array( 'id', 'member.created', 1, 'member', '42', '', array() ),
			array( 'id', 'member.created', 1, 'member', '42', 'operation-1', array( 'object' => new \stdClass() ) ),
			array( 'id', 'member.created', 1, 'member', '42', 'operation-1', array( 'amount' => INF ) ),
			array( str_repeat( 'a', 192 ), 'member.created', 1, 'member', '42', 'operation-1', array() ),
		) as $invalid ) {
			try {
				new Event( $invalid[0], $invalid[1], $invalid[2], new DateTimeImmutable(), $invalid[3], $invalid[4], $invalid[5], $invalid[6] );
				self::fail( 'Invalid event was accepted.' );
			} catch ( InvalidArgumentException $error ) {
				self::assertNotSame( '', $error->getMessage() );
			}
		}
	}

	/** Only exact subscriptions run, in registration order, once per consumer. */
	public function test_dispatch_routes_in_order_and_skips_successful_redeliveries(): void {
		$calls = array();
		foreach ( array( 'first', 'second' ) as $id ) {
			$this->registry->register(
				$this->subscriber(
					$id,
					static function ( EventInterface $event ) use ( &$calls, $id ): void {
						$calls[] = $id . ':' . $event->getId();
					}
				)
			);
		}
		$event = Event::create( 'member.created', 'member', '42' );
		$this->dispatcher->dispatch( Event::create( 'member.updated', 'member', '42' ) );
		$this->dispatcher->dispatch( $event );
		( new EventDispatcher( $this->registry, $this->consumptions ) )->dispatch( $event );
		self::assertSame( array( 'first:' . $event->getId(), 'second:' . $event->getId() ), $calls );
	}

	/** A failure does not block peers or mark the failed consumer as completed. */
	public function test_failures_are_observable_and_only_failed_consumers_retry(): void {
		$attempts = 0;
		$success  = 0;
		$failure  = new RuntimeException( 'Restricted failure detail.' );
		$this->registry->register(
			$this->subscriber(
				'flaky',
				static function () use ( &$attempts, $failure ): void {
					if ( 1 === ++$attempts ) {
						throw $failure;
					}
				}
			)
		);
		$this->registry->register(
			$this->subscriber(
				'healthy',
				static function () use ( &$success ): void {
					++$success;
				}
			)
		);
		$event = Event::create( 'member.created', 'member', '42' );
		try {
			$this->dispatcher->dispatch( $event );
			self::fail( 'Consumer failure must reach monitoring.' );
		} catch ( EventDispatchException $error ) {
			self::assertSame( $event, $error->getEvent() );
			self::assertSame( array( 'flaky' => $failure ), $error->getFailures() );
			self::assertStringNotContainsString( $failure->getMessage(), $error->getMessage() );
		}
		self::assertSame( 1, $success );
		$this->dispatcher->dispatch( $event );
		$this->dispatcher->dispatch( $event );
		self::assertSame( 2, $attempts );
		self::assertSame( 1, $success );
	}

	/** New consumers still receive an occurrence already handled by their peers. */
	public function test_deduplication_is_scoped_to_consumer_and_event(): void {
		$calls    = 0;
		$callback = static function () use ( &$calls ): void {
			++$calls;
		};
		$event = Event::create( 'member.created', 'member', '42' );
		$this->registry->register( $this->subscriber( 'first', $callback ) );
		$this->dispatcher->dispatch( $event );
		$this->registry->register( $this->subscriber( 'second', $callback ) );
		$this->dispatcher->dispatch( $event );
		$this->dispatcher->dispatch( Event::create( 'member.created', 'member', '42' ) );
		self::assertSame( 4, $calls );
	}

	/** Duplicate identities are configuration errors, not extra deliveries. */
	public function test_duplicate_consumer_identity_is_rejected(): void {
		$subscriber = $this->subscriber( 'consumer', static function (): void {} );
		$this->registry->register( $subscriber );
		$this->expectException( InvalidArgumentException::class );
		$this->registry->register( $subscriber );
	}

	/** Empty subscription lists and unstable identifiers cannot be registered. */
	public function test_invalid_consumers_are_rejected(): void {
		foreach ( array(
			$this->subscriber( '', static function (): void {} ),
			$this->subscriber( 'bad consumer', static function (): void {} ),
			$this->subscriber( 'empty', static function (): void {}, array() ),
		) as $subscriber ) {
			try {
				$this->registry->register( $subscriber );
				self::fail( 'Invalid consumer was accepted.' );
			} catch ( InvalidArgumentException $error ) {
				self::assertSame( array(), $this->registry->getSubscribers( 'member.created' ) );
			}
		}
	}

	/** Idempotency storage failures reach supervision without invoking handlers. */
	public function test_storage_failures_are_reported(): void {
		$storage = $this->createMock( EventConsumptionStoreInterface::class );
		$failure = new RuntimeException( 'Storage unavailable.' );
		$storage->expects( self::once() )->method( 'consume' )->willThrowException( $failure );
		$this->registry->register(
			$this->subscriber(
				'consumer',
				static function (): void {
					self::fail( 'A consumer ran without idempotency storage.' );
				}
			)
		);
		try {
			( new EventDispatcher( $this->registry, $storage ) )->dispatch( Event::create( 'member.created', 'member', '42' ) );
			self::fail( 'Storage failure was lost.' );
		} catch ( EventDispatchException $error ) {
			self::assertSame( array( 'consumer' => $failure ), $error->getFailures() );
		}
	}

	public function test_post_commit_publisher_reports_consumer_failure_without_failing_the_write(): void {
		$event      = Event::create( 'member.created', 'member', '42' );
		$failure    = new EventDispatchException( $event, array( 'consumer' => new RuntimeException( 'Restricted failure detail.' ) ) );
		$dispatcher = $this->createMock( EventDispatcherInterface::class );
		$dispatcher->expects( self::once() )->method( 'dispatch' )->with( $event )->willThrowException( $failure );

		self::assertFalse( ( new EventPublisher( $dispatcher ) )->publish( $event ) );
	}

	/** Invalid subscriptions do not partially register a consumer. */
	public function test_registration_validates_all_subscriptions_before_mutating_registry(): void {
		$subscriber = $this->subscriber( 'consumer', static function (): void {}, array( 'member.created', 'invalid' ) );
		try {
			$this->registry->register( $subscriber );
			self::fail( 'Invalid subscription was accepted.' );
		} catch ( InvalidArgumentException $error ) {
			self::assertSame( array(), $this->registry->getSubscribers( 'member.created' ) );
		}
		$this->registry->register( $this->subscriber( 'consumer', static function (): void {} ) );
		self::assertCount( 1, $this->registry->getSubscribers( 'member.created' ) );
	}

	/** Core shares one registry and dispatcher without querying storage eagerly. */
	public function test_service_provider_composes_shared_event_services(): void {
		$container = new Container();
		( new ServiceProvider() )->register( $container );
		$registry = $container->get( EventRegistry::class );
		self::assertInstanceOf( EventRegistry::class, $registry );
		self::assertSame( $registry, $container->get( EventRegistry::class ) );
		self::assertTrue( $container->has( EventDispatcherInterface::class ) );
	}

	/**
	 * Build a consumer retaining a stable identity.
	 *
	 * @param string       $id Consumer identity.
	 * @param Closure      $callback Handler.
	 * @param list<string> $names Subscriptions.
	 * @phpstan-param Closure(EventInterface): void $callback
	 * @return EventSubscriberInterface
	 */
	private function subscriber( string $id, Closure $callback, array $names = array( 'member.created' ) ): EventSubscriberInterface {
		return new class( $id, $callback, $names ) implements EventSubscriberInterface {
			/**
			 * @param string       $id Consumer identity.
			 * @param Closure      $callback Handler.
			 * @param list<string> $names Subscriptions.
			 * @phpstan-param Closure(EventInterface): void $callback
			 */
			public function __construct( private string $id, private Closure $callback, private array $names ) {
			}

			/** {@inheritDoc} */
			public function getId(): string {
				return $this->id;
			}

			/** {@inheritDoc} */
			public function getSubscribedEvents(): array {
				return $this->names;
			}

			/** {@inheritDoc} */
			public function handle( EventInterface $event ): void {
				( $this->callback )( $event );
			}
		};
	}
}

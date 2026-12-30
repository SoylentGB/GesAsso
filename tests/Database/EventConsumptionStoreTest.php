<?php
/**
 * Persistent event receipts and concurrent consumer execution.
 *
 * @package AssoManager
 */

namespace AssoManager\Tests\Database;

use AssoManager\Core\Container;
use AssoManager\Core\ServiceProvider;
use AssoManager\Database\MigrationManager;
use AssoManager\Database\Migrations\CreateEventConsumptions;
use AssoManager\Events\DatabaseEventConsumptionStore;
use AssoManager\Events\Event;
use AssoManager\Events\EventConsumptionStoreInterface;
use AssoManager\Events\EventDispatcher;
use AssoManager\Events\EventDispatcherInterface;
use AssoManager\Events\EventRegistry;
use AssoManager\Events\EventSubscriberInterface;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use wpdb;

use function AssoManager\Tests\database;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Integration tests inspect uncached receipts, locks and schema state.

final class EventConsumptionStoreTest extends TestCase {
	private wpdb $db;
	private DatabaseEventConsumptionStore $store;

	protected function setUp(): void {
		$this->db    = database( 'asmtest_' . bin2hex( random_bytes( 6 ) ) . '_' );
		$this->store = new DatabaseEventConsumptionStore( $this->db );
		( new CreateEventConsumptions( $this->db ) )->up();
	}

	protected function tearDown(): void {
		foreach ( array( 'asm_event_consumptions', 'asm_audit_logs', 'asm_migrations', 'asm_modules', 'asm_membership_types' ) as $suffix ) {
			$this->db->query( $this->db->prepare( 'DROP TABLE IF EXISTS %i', $this->db->prefix . $suffix ) );
		}
		$this->db->close();
	}

	/** Successful pairs survive new connections and repeated schema setup. */
	public function test_receipts_persist_and_are_scoped_to_consumer_and_event(): void {
		$calls    = 0;
		$callback = static function () use ( &$calls ): void {
			++$calls;
		};
		$this->store->consume( 'consumer', 'event-1', $callback );
		( new CreateEventConsumptions( $this->db ) )->up();
		$second = database( $this->db->prefix );
		try {
			$other = new DatabaseEventConsumptionStore( $second );
			$other->consume( 'consumer', 'event-1', $callback );
			$other->consume( 'other', 'event-1', $callback );
			$other->consume( 'consumer', 'event-2', $callback );
			self::assertSame( 3, $calls );
			self::assertSame( '3', $this->count_receipts() );
		} finally {
			$second->close();
		}
	}

	/** A handler exception leaves no receipt and releases the execution lock. */
	public function test_failed_consumption_can_be_retried_from_another_connection(): void {
		try {
			$this->store->consume(
				'consumer',
				'event-1',
				static function (): void {
					throw new RuntimeException( 'Fixture failure.' );
				}
			);
			self::fail( 'The handler failure was lost.' );
		} catch ( RuntimeException $error ) {
			self::assertSame( 'Fixture failure.', $error->getMessage() );
		}
		self::assertSame( '0', $this->count_receipts() );
		$second = database( $this->db->prefix );
		try {
			( new DatabaseEventConsumptionStore( $second ) )->consume( 'consumer', 'event-1', static function (): void {} );
			self::assertSame( '1', $this->count_receipts() );
		} finally {
			$second->close();
		}
	}

	/** Separate and nested consumers cannot enter the same pair concurrently. */
	public function test_concurrent_and_reentrant_deliveries_are_rejected(): void {
		$second = database( $this->db->prefix );
		try {
			$this->store->consume(
				'consumer',
				'event-1',
				function () use ( $second ): void {
					foreach ( array( $second, $this->db ) as $connection ) {
						try {
							( new DatabaseEventConsumptionStore( $connection ) )->consume(
								'consumer',
								'event-1',
								static function (): void {
									self::fail( 'Concurrent work entered the critical section.' );
								}
							);
							self::fail( 'Concurrent consumption was accepted.' );
						} catch ( RuntimeException $error ) {
							self::assertStringContainsString( 'lock unavailable', $error->getMessage() );
						}
					}
				}
			);
			self::assertSame( '1', $this->count_receipts() );
		} finally {
			$second->close();
		}
	}

	/** Losing the lock after a handler runs must never produce a success receipt. */
	public function test_lost_lock_is_not_recorded_as_success(): void {
		try {
			$this->store->consume(
				'consumer',
				'event-1',
				function (): void {
					$this->db->get_var( 'SELECT RELEASE_ALL_LOCKS()' );
				}
			);
			self::fail( 'Lost serialization was reported as success.' );
		} catch ( RuntimeException $error ) {
			self::assertStringContainsString( 'connection or lock lost', $error->getMessage() );
		}
		self::assertSame( '0', $this->count_receipts() );
		$this->store->consume( 'consumer', 'event-1', static function (): void {} );
		self::assertSame( '1', $this->count_receipts() );
	}

	/** Missing storage must fail before invoking the consumer. */
	public function test_receipt_read_errors_do_not_execute_work(): void {
		$this->db->query( $this->db->prepare( 'DROP TABLE %i', $this->db->prefix . 'asm_event_consumptions' ) );
		$this->expectException( RuntimeException::class );
		$this->expectExceptionMessage( 'Cannot read event consumption receipt' );
		$this->store->consume(
			'consumer',
			'event-1',
			static function (): void {
				self::fail( 'Work ran without idempotency storage.' );
			}
		);
	}

	/** A failed receipt insert remains visible, even after the handler ran. */
	public function test_receipt_write_errors_are_reported(): void {
		$this->expectException( RuntimeException::class );
		$this->expectExceptionMessage( 'Cannot save event consumption receipt' );
		$this->store->consume(
			'consumer',
			'event-1',
			function (): void {
				$this->db->query( $this->db->prepare( 'DROP TABLE %i', $this->db->prefix . 'asm_event_consumptions' ) );
			}
		);
	}

	/** Removal is deliberately refused because it would allow duplicate effects. */
	public function test_receipt_rollback_is_refused(): void {
		$this->expectException( RuntimeException::class );
		( new CreateEventConsumptions( $this->db ) )->down();
	}

	/** Core composition exposes one persistent dispatcher and shared subscriptions. */
	public function test_core_composes_persistent_delivery_services(): void {
		global $wpdb;
		$previous = $wpdb;
		$wpdb     = $this->db;
		try {
			$container = new Container();
			( new ServiceProvider() )->register( $container );
			self::assertInstanceOf( DatabaseEventConsumptionStore::class, $container->get( EventConsumptionStoreInterface::class ) );
			$migrations = $container->get( MigrationManager::class );
			self::assertInstanceOf( MigrationManager::class, $migrations );
			$migrations->migrate();
			$registry = $container->get( EventRegistry::class );
			self::assertInstanceOf( EventRegistry::class, $registry );
			$consumer = $this->createMock( EventSubscriberInterface::class );
			$consumer->method( 'getId' )->willReturn( 'consumer' );
			$consumer->method( 'getSubscribedEvents' )->willReturn( array( 'member.created' ) );
			$consumer->expects( self::once() )->method( 'handle' );
			$registry->register( $consumer );
			$dispatcher = $container->get( EventDispatcherInterface::class );
			self::assertInstanceOf( EventDispatcher::class, $dispatcher );
			self::assertSame( $dispatcher, $container->get( EventDispatcherInterface::class ) );
			$event = Event::create( 'member.created', 'member', '42' );
			$dispatcher->dispatch( $event );
			$dispatcher->dispatch( $event );
		} finally {
			$wpdb = $previous;
		}
	}

	/** @return string|null Number of completed pairs. */
	private function count_receipts(): ?string {
		$count = $this->db->get_var( $this->db->prepare( 'SELECT COUNT(*) FROM %i', $this->db->prefix . 'asm_event_consumptions' ) );
		return null === $count ? null : (string) $count;
	}
}

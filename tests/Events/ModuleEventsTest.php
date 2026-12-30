<?php
/**
 * Events emitted after successful module state transitions.
 *
 * @package AssoManager
 */

namespace AssoManager\Tests\Events;

use AssoManager\Audit\AuditLogger;
use AssoManager\Audit\AuditRepository;
use AssoManager\Database\Migrations\CreateAuditLogs;
use AssoManager\Events\EventDispatcherInterface;
use AssoManager\Events\EventInterface;
use AssoManager\Modules\MemoryModuleStateStore;
use AssoManager\Modules\ModuleInterface;
use AssoManager\Modules\ModuleManager;
use AssoManager\Modules\ModuleRegistry;
use AssoManager\Modules\ModuleStateStoreInterface;
use PHPUnit\Framework\TestCase;
use RuntimeException;

use function AssoManager\Tests\database;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Integration tests manipulate isolated audit tables.

final class EventTestModule implements ModuleInterface {
	/** {@inheritDoc} */
	public function getId(): string {
		return 'example';
	}

	/** {@inheritDoc} */
	public function getVersion(): string {
		return '0.1.0';
	}

	/** {@inheritDoc} */
	public function register(): void {
	}

	/** {@inheritDoc} */
	public function boot(): void {
	}
}

final class ModuleEventsTest extends TestCase {
	private ModuleRegistry $registry;

	protected function setUp(): void {
		$this->registry = new ModuleRegistry();
		$this->registry->discover( __DIR__ . '/Fixtures', '0.1.0' );
	}

	/** Repeated enable/disable operations do not emit phantom transitions. */
	public function test_events_follow_effective_persisted_state_transitions(): void {
		$states = new MemoryModuleStateStore();
		$events = $this->createMock( EventDispatcherInterface::class );
		$seen   = array();
		$events->expects( self::exactly( 2 ) )->method( 'dispatch' )->willReturnCallback(
			static function ( EventInterface $event ) use ( $states, &$seen ): void {
				self::assertSame( 'module', $event->getResourceType() );
				self::assertSame( 'example', $event->getResourceId() );
				self::assertSame( 1, $event->getVersion() );
				self::assertSame( 'module.activated' === $event->getName(), $states->get( 'example' ) );
				$seen[] = $event->getName();
			}
		);
		$manager = new ModuleManager( $this->registry, $states, array(), $events );
		$manager->disable( 'example' );
		$manager->enable( 'example' );
		$manager->enable( 'example' );
		$manager->disable( 'example' );
		$manager->disable( 'example' );
		self::assertSame( array( 'module.activated', 'module.deactivated' ), $seen );
	}

	/** Persistence failures cannot be announced as successful activation. */
	public function test_failed_state_write_does_not_emit_an_event(): void {
		$states = $this->createMock( ModuleStateStoreInterface::class );
		$states->method( 'get' )->willReturn( false );
		$states->method( 'set' )->willThrowException( new RuntimeException( 'State unavailable.' ) );
		$events = $this->createMock( EventDispatcherInterface::class );
		$events->expects( self::never() )->method( 'dispatch' );
		$this->expectException( RuntimeException::class );
		( new ModuleManager( $this->registry, $states, array(), $events ) )->enable( 'example' );
	}

	/** Existing compositions without event delivery remain supported. */
	public function test_dispatcher_is_optional_for_existing_module_compositions(): void {
		$states  = new MemoryModuleStateStore();
		$manager = new ModuleManager( $this->registry, $states );
		$manager->enable( 'example' );
		self::assertTrue( $states->get( 'example' ) );
		$manager->disable( 'example' );
		self::assertFalse( $states->get( 'example' ) );
	}

	public function test_module_changes_are_recorded_and_fail_closed(): void {
		$db = database( 'asmtest_' . bin2hex( random_bytes( 6 ) ) . '_' );
		try {
			( new CreateAuditLogs( $db ) )->up();
			$states  = new MemoryModuleStateStore();
			$manager = new ModuleManager( $this->registry, $states, array(), null, new AuditLogger( $db ) );
			$manager->enable( 'example' );
			$manager->enable( 'example' );
			$manager->disable( 'example' );
			self::assertSame( array( 'module.deactivate_attempt', 'module.activate_attempt' ), array_column( ( new AuditRepository( $db ) )->latest(), 'event_type' ) );
			$db->query( $db->prepare( 'DROP TABLE %i', $db->prefix . 'asm_audit_logs' ) );
			try {
				$manager->enable( 'example' );
				self::fail( 'A module change without an audit record was accepted.' );
			} catch ( RuntimeException $error ) {
				self::assertFalse( $states->get( 'example' ) );
			}
		} finally {
			$db->query( $db->prepare( 'DROP TABLE IF EXISTS %i', $db->prefix . 'asm_audit_logs' ) );
			$db->close();
		}
	}
}

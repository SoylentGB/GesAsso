<?php
/**
 * Audit persistence, privacy and authorization.
 *
 * @package AssoManager
 */

namespace AssoManager\Tests\Database;

use AssoManager\Audit\AuditLogger;
use AssoManager\Audit\AuditRepository;
use AssoManager\Audit\AuditTestState;
use AssoManager\Core\Container;
use AssoManager\Core\ServiceProvider;
use AssoManager\Database\MigrationManager;
use AssoManager\Database\Migrations\CreateAuditLogs;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use wpdb;

use function AssoManager\Tests\database;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Integration tests inspect and manipulate isolated audit records.

final class AuditTest extends TestCase {
	private wpdb $db;
	private AuditLogger $logger;
	private AuditRepository $repository;

	protected function setUp(): void {
		$this->db         = database( 'asmtest_' . bin2hex( random_bytes( 6 ) ) . '_' );
		$this->logger     = new AuditLogger( $this->db );
		$this->repository = new AuditRepository( $this->db );
		AuditTestState::$allowed = true;
		AuditTestState::$actor   = 42;
		( new CreateAuditLogs( $this->db ) )->up();
	}

	protected function tearDown(): void {
		foreach ( array( 'asm_audit_logs', 'asm_migrations', 'asm_modules', 'asm_event_consumptions', 'asm_membership_types' ) as $suffix ) {
			$this->db->query( $this->db->prepare( 'DROP TABLE IF EXISTS %i', $this->db->prefix . $suffix ) );
		}
		$this->db->close();
	}

	public function test_persistent_records_are_minimal_and_timestamped_in_utc(): void {
		$before = gmdate( 'Y-m-d H:i:s' );
		$id     = $this->logger->record( 'settings.update_attempt' );
		AuditTestState::$actor = 0;
		$this->logger->record( 'module.activate_attempt', 12, $id );
		( new CreateAuditLogs( $this->db ) )->up();
		$second = database( $this->db->prefix );
		try {
			$rows = ( new AuditRepository( $second ) )->latest();
			self::assertCount( 2, $rows );
			self::assertSame( $id, $rows[0]['correlation_id'] );
			self::assertNull( $rows[0]['actor_user_id'] );
			self::assertSame( '12', $rows[0]['entity_id'] );
			self::assertSame( 'module', $rows[0]['entity_type'] );
			self::assertSame( '42', $rows[1]['actor_user_id'] );
			self::assertNull( $rows[1]['entity_id'] );
			self::assertSame( '{}', $rows[1]['context'] );
			self::assertGreaterThanOrEqual( $before, $rows[1]['created_at'] );
			self::assertLessThanOrEqual( gmdate( 'Y-m-d H:i:s' ), $rows[1]['created_at'] );
			self::assertMatchesRegularExpression( '/^[a-f0-9]{32}$/', $id );
			self::assertCount( 1, ( new AuditRepository( $second ) )->latest( 1, 1 ) );
		} finally {
			$second->close();
		}
	}

	public function test_unknown_events_and_uncontrolled_identifiers_are_rejected(): void {
		foreach ( array(
			array( 'personal@example.org', null, null ),
			array( 'settings.update_attempt', -1, null ),
			array( 'settings.update_attempt', null, 'secret-value' ),
		) as $args ) {
			try {
				$this->logger->record( ...$args );
				self::fail( 'Invalid audit data was accepted.' );
			} catch ( InvalidArgumentException $error ) {
				self::assertSame( 'Invalid audit event.', $error->getMessage() );
			}
		}
		self::assertSame( array(), $this->repository->latest() );
	}

	public function test_permission_attempts_record_only_the_target_and_action(): void {
		$this->logger->record( 'permission.grant_attempt', 12 );
		$this->logger->record( 'permission.deny_attempt', 12 );
		$rows = $this->repository->latest();
		self::assertCount( 2, $rows );
		self::assertSame( 'permission.deny_attempt', $rows[0]['event_type'] );
		self::assertSame( 'user', $rows[0]['entity_type'] );
		self::assertSame( '12', $rows[0]['entity_id'] );
		self::assertSame( '{}', $rows[0]['context'] );
		self::assertSame( 'permission.grant_attempt', $rows[1]['event_type'] );
	}

	public function test_read_and_purge_require_capability(): void {
		$this->logger->record( 'settings.update_attempt' );
		AuditTestState::$allowed = false;
		foreach ( array( fn() => $this->repository->latest(), fn() => $this->repository->purgeOlderThan( 1 ) ) as $operation ) {
			try {
				$operation();
				self::fail( 'Unauthorized audit access was accepted.' );
			} catch ( RuntimeException $error ) {
				self::assertSame( 'Not authorized to access audit events.', $error->getMessage() );
			}
		}
		AuditTestState::$allowed = true;
		self::assertCount( 1, $this->repository->latest() );
	}

	public function test_explicit_retention_only_removes_old_records(): void {
		$this->logger->record( 'settings.update_attempt' );
		$this->db->query( $this->db->prepare( 'UPDATE %i SET created_at = %s', $this->db->prefix . 'asm_audit_logs', '2000-01-01 00:00:00' ) );
		$this->logger->record( 'module.deactivate_attempt' );
		self::assertSame( 1, $this->repository->purgeOlderThan( 30 ) );
		self::assertCount( 1, $this->repository->latest() );
		$this->expectException( InvalidArgumentException::class );
		$this->repository->purgeOlderThan( 0 );
	}

	public function test_database_failures_are_reported(): void {
		$this->db->query( $this->db->prepare( 'DROP TABLE %i', $this->db->prefix . 'asm_audit_logs' ) );
		foreach ( array( fn() => $this->logger->record( 'settings.update_attempt' ), fn() => $this->repository->latest(), fn() => $this->repository->purgeOlderThan( 1 ) ) as $operation ) {
			try {
				$operation();
				self::fail( 'A database error was ignored.' );
			} catch ( RuntimeException $error ) {
				self::assertStringContainsString( 'audit', $error->getMessage() );
			}
		}
	}

	public function test_core_registers_and_migrates_audit_services(): void {
		global $wpdb;
		$previous = $wpdb;
		$wpdb     = $this->db;
		try {
			$container = new Container();
			( new ServiceProvider() )->register( $container );
			self::assertInstanceOf( AuditLogger::class, $container->get( AuditLogger::class ) );
			self::assertInstanceOf( AuditRepository::class, $container->get( AuditRepository::class ) );
			$migrations = $container->get( MigrationManager::class );
			self::assertInstanceOf( MigrationManager::class, $migrations );
			$migrations->migrate();
			$migrations->migrate();
			self::assertCount( 0, $this->repository->latest() );
		} finally {
			$wpdb = $previous;
		}

	}
}

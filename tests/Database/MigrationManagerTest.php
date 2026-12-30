<?php
/**
 * Real MySQL/MariaDB migration, locking and recovery tests.
 *
 * @package AssoManager
 */

namespace AssoManager\Tests\Database;

use AssoManager\Core\Container;
use AssoManager\Core\ServiceProvider;
use AssoManager\Database\MigrationInterface;
use AssoManager\Database\MigrationManager;
use AssoManager\Database\Migrations\CreateCoreTables;
use AssoManager\Modules\DatabaseModuleStateStore;
use AssoManager\Modules\ModuleStateStoreInterface;
use Closure;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use wpdb;

use function AssoManager\Tests\database;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Integration tests deliberately inspect uncached database state.

final class MigrationManagerTest extends TestCase {
	/** Initial persistent Core tables. */
	private const CORE = '202701010001_CreateCoreTables';
	/** Repeatable test migration. */
	private const NEXT = '202701010002_ResumeExample';
	/** Migration that must wait for its predecessors. */
	private const LAST = '202701010003_LastExample';

	/** @var wpdb Dedicated test connection. */
	private wpdb $db;

	/** Open an isolated test connection. */
	protected function setUp(): void {
		$this->db = database( 'asmtest_' . bin2hex( random_bytes( 6 ) ) . '_' );
	}

	/** Remove only this test's tables. */
	protected function tearDown(): void {
<<<<<<< HEAD
		foreach ( array( 'asm_modules', 'asm_event_consumptions', 'asm_audit_logs', 'asm_people', 'asm_membership_types', 'asm_memberships', 'asm_dues', 'asm_payments', 'asm_operations', 'asm_account_links', 'asm_migrations', 'partial_ddl' ) as $suffix ) {
=======
		foreach ( array( 'asm_modules', 'asm_event_consumptions', 'asm_audit_logs', 'asm_membership_types', 'asm_migrations', 'partial_ddl' ) as $suffix ) {
>>>>>>> refs/remotes/origin/main
			$this->db->query( $this->db->prepare( 'DROP TABLE IF EXISTS %i', $this->db->prefix . $suffix ) );
		}
		$this->db->close();
	}

	/** Applied migrations are skipped in subsequent requests. */
	public function test_ordered_migrations_are_applied_only_once(): void {
		$calls = 0;
		$next  = $this->migration(
			function () use ( &$calls ): void {
				$store = new DatabaseModuleStateStore( $this->db );
				$store->set( 'example', false );
				++$calls;
			}
		);
		$map = array(
			self::NEXT => $next,
			self::CORE => new CreateCoreTables( $this->db ),
		);
		( new MigrationManager( $this->db, $map ) )->migrate();
		( new MigrationManager( $this->db, $map ) )->migrate();

		self::assertSame( 1, $calls );
		self::assertSame( array( self::CORE, self::NEXT ), $this->column( 'version' ) );
		self::assertSame( array( 'applied', 'applied' ), $this->column( 'status' ) );
		self::assertFalse( ( new DatabaseModuleStateStore( $this->db ) )->get( 'example' ) );
	}

	/** Failures are retained and prevent later migrations from running. */
	public function test_failure_stops_later_migrations_and_is_retried_without_replaying_success(): void {
		$attempts = 0;
		$last     = 0;
		$map      = array(
			self::CORE => new CreateCoreTables( $this->db ),
			self::NEXT => $this->migration(
				static function () use ( &$attempts ): void {
					if ( 1 === ++$attempts ) {
						throw new RuntimeException( 'Simulated interruption.' );
					}
				}
			),
			self::LAST => $this->migration(
				static function () use ( &$last ): void {
					++$last;
				}
			),
		);
		try {
			( new MigrationManager( $this->db, $map ) )->migrate();
			self::fail( 'The migration failure must be reported.' );
		} catch ( RuntimeException $error ) {
			self::assertStringContainsString( self::NEXT, $error->getMessage() );
		}
		self::assertSame( 0, $last );
		self::assertSame( array( 'applied', 'failed' ), $this->column( 'status' ) );
		self::assertSame( array( null, 'Simulated interruption.' ), $this->column( 'error' ) );

		// A separate connection proves the failed runner released its lock.
		$second = database( $this->db->prefix );
		try {
			( new MigrationManager( $second, $map ) )->migrate();
		} finally {
			$second->close();
		}
		self::assertSame( array( 'applied', 'failed', 'applied', 'applied' ), $this->column( 'status' ) );
		self::assertSame( 2, $attempts );
		self::assertSame( 1, $last );
	}

	/** A disconnected process leaves committed DDL that must be replayable. */
	public function test_process_exit_after_committed_ddl_can_resume(): void {
		$code = strtr(
			<<<'PHP'
			require __BOOTSTRAP__;
			$db = \AssoManager\Tests\database(__PREFIX__);
			$partial = new class($db) implements \AssoManager\Database\MigrationInterface {
				public function __construct(private \wpdb $db) {}
				public function up(): void {
					if (false === $this->db->query($this->db->prepare(
						'CREATE TABLE IF NOT EXISTS %i (id int NOT NULL PRIMARY KEY) ENGINE=InnoDB',
						$this->db->prefix . 'partial_ddl'
					))) {
						throw new \RuntimeException('Cannot create partial schema.');
					}
					exit(23);
				}
				public function down(): void {
					throw new \RuntimeException('No automatic rollback.');
				}
			};
			(new \AssoManager\Database\MigrationManager($db, [
				'202701010001_CreateCoreTables' => new \AssoManager\Database\Migrations\CreateCoreTables($db),
				'202701010002_ResumeExample' => $partial,
			]))->migrate();
			PHP,
			array(
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- Quote the trusted fixture path as a PHP literal for the child process.
				'__BOOTSTRAP__' => var_export( dirname( __DIR__ ) . '/bootstrap.php', true ),
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- Quote the generated test prefix as a PHP literal.
				'__PREFIX__'    => var_export( $this->db->prefix, true ),
			)
		);
		$pipes   = array();
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_open -- A real process exit is necessary to bypass finally and exercise recovery.
		$process = proc_open( array( PHP_BINARY, '-r', $code ), array( 1 => array( 'pipe', 'w' ), 2 => array( 'pipe', 'w' ) ), $pipes );
		if ( false === $process ) {
			self::fail( 'Cannot start the interruption test process.' );
		}
		if ( ! isset( $pipes[1], $pipes[2] ) || ! is_resource( $pipes[1] ) || ! is_resource( $pipes[2] ) ) {
			proc_terminate( $process );
			foreach ( $pipes as $pipe ) {
				if ( is_resource( $pipe ) ) {
					fclose( $pipe );
				}
			}
			proc_close( $process );
			self::fail( 'Cannot capture the interruption test process output.' );
		}
		$output = stream_get_contents( $pipes[1] ) . stream_get_contents( $pipes[2] );
		fclose( $pipes[1] );
		fclose( $pipes[2] );
		self::assertSame( 23, proc_close( $process ), $output );
		self::assertSame( array( 'applied', 'running' ), $this->column( 'status' ) );

		$resume = $this->migration(
			function (): void {
				// CREATE TABLE already committed despite the process interruption.
				self::assertSame( '0', $this->db->get_var( $this->db->prepare( 'SELECT COUNT(*) FROM %i', $this->db->prefix . 'partial_ddl' ) ) );
				self::assertNotFalse(
					$this->db->query(
						$this->db->prepare( 'CREATE TABLE IF NOT EXISTS %i (id int NOT NULL PRIMARY KEY) ENGINE=InnoDB', $this->db->prefix . 'partial_ddl' )
					)
				);
			}
		);
		( new MigrationManager( $this->db, array( self::CORE => new CreateCoreTables( $this->db ), self::NEXT => $resume ) ) )->migrate();
		self::assertSame( array( 'applied', 'interrupted', 'applied' ), $this->column( 'status' ) );
	}

	/** The lock survives DDL and prevents reentrant runners. */
	public function test_concurrent_and_nested_runners_cannot_enter_even_after_ddl_commit(): void {
		$second = database( $this->db->prefix );
		try {
			$probe = $this->migration(
				function () use ( $second ): void {
					foreach ( array( $second, $this->db ) as $connection ) {
						try {
							( new MigrationManager( $connection, array() ) )->migrate();
							self::fail( 'A second runner must not enter the critical section.' );
						} catch ( RuntimeException $error ) {
							self::assertStringContainsString( 'lock unavailable', $error->getMessage() );
						}
					}
				}
			);
			( new MigrationManager( $this->db, array( self::CORE => new CreateCoreTables( $this->db ), self::NEXT => $probe ) ) )->migrate();
		} finally {
			$second->close();
		}
		self::assertSame( array( 'applied', 'applied' ), $this->column( 'status' ) );
	}

	/** Lost locks cannot lead to false success records. */
	public function test_lost_lock_never_marks_migration_as_applied(): void {
		$lose_lock = $this->migration(
			function (): void {
				$this->db->query( 'DO RELEASE_ALL_LOCKS()' );
			}
		);
		try {
			( new MigrationManager( $this->db, array( self::NEXT => $lose_lock ) ) )->migrate();
			self::fail( 'Lost lock must abort the run.' );
		} catch ( RuntimeException $error ) {
			self::assertStringContainsString( 'lock lost', $error->getMessage() );
		}
		self::assertSame( array( 'running' ), $this->column( 'status' ) );
		( new MigrationManager(
			$this->db,
			array(
				self::NEXT => $this->migration(
					static function (): void {
						// No work remains after the lock is reacquired.
					}
				),
			)
		) )->migrate();
		self::assertSame( array( 'interrupted', 'applied' ), $this->column( 'status' ) );
	}

	/** Journal write errors propagate to the caller. */
	public function test_history_write_failure_is_not_reported_as_success(): void {
		$remove_history = $this->migration(
			function (): void {
				$this->db->query( $this->db->prepare( 'DROP TABLE %i', $this->db->prefix . 'asm_migrations' ) );
			}
		);
		$this->expectException( RuntimeException::class );
		$this->expectExceptionMessage( 'Cannot complete migration history' );
		( new MigrationManager( $this->db, array( self::NEXT => $remove_history ) ) )->migrate();
	}

	/** Explicit enabled and disabled states survive separate connections. */
	public function test_module_state_persists_without_replacing_defaults_or_deleting_rows(): void {
		( new MigrationManager( $this->db, array( self::CORE => new CreateCoreTables( $this->db ) ) ) )->migrate();
		$store = new DatabaseModuleStateStore( $this->db );
		self::assertNull( $store->get( 'example' ) );
		$store->set( 'example', true );
		$second = database( $this->db->prefix );
		try {
			$persistent = new DatabaseModuleStateStore( $second );
			self::assertTrue( $persistent->get( 'example' ) );
			$persistent->set( 'example', false );
			self::assertFalse( $store->get( 'example' ) );
			self::assertSame( '1', $this->db->get_var( $this->db->prepare( 'SELECT COUNT(*) FROM %i', $this->db->prefix . 'asm_modules' ) ) );
		} finally {
			$second->close();
		}
	}

	/** A missing table is not an absent explicit module state. */
	public function test_database_read_errors_do_not_fall_back_to_manifest_defaults(): void {
		$this->expectException( RuntimeException::class );
		$this->expectExceptionMessage( 'Cannot read module state' );
		( new DatabaseModuleStateStore( $this->db ) )->get( 'example' );
	}

	/** State writes cannot silently fail. */
	public function test_database_write_errors_are_reported(): void {
		$this->expectException( RuntimeException::class );
		$this->expectExceptionMessage( 'Cannot save module state' );
		( new DatabaseModuleStateStore( $this->db ) )->set( 'example', false );
	}

	/** Invalid module identifiers never reach the database. */
	public function test_invalid_identifiers_are_rejected_before_querying(): void {
		$this->expectException( InvalidArgumentException::class );
		( new DatabaseModuleStateStore( $this->db ) )->set( "example' OR 1=1", true );
	}

	/** Version identifiers follow the registered migration convention. */
	public function test_invalid_versions_are_rejected(): void {
		$this->expectException( InvalidArgumentException::class );
		new MigrationManager( $this->db, array( 'invalid' => new CreateCoreTables( $this->db ) ) );
	}

	/** Core composition provides the real journal and persistent state. */
	public function test_service_provider_uses_persistent_state(): void {
		global $wpdb;
		$previous = $wpdb;
		$wpdb     = $this->db;
		try {
			$container = new Container();
			( new ServiceProvider() )->register( $container );
			self::assertInstanceOf( DatabaseModuleStateStore::class, $container->get( ModuleStateStoreInterface::class ) );
			$manager = $container->get( MigrationManager::class );
			self::assertInstanceOf( MigrationManager::class, $manager );
			$manager->migrate();
			self::assertSame( array( 'applied', 'applied', 'applied', 'applied' ), $this->column( 'status' ) );
		} finally {
			$wpdb = $previous;
		}
	}

	/**
	 * Wrap a migration body without adding an automatic rollback.
	 *
	 * @param Closure $up Repeatable migration body.
	 * @phpstan-param Closure(): void $up
	 * @return MigrationInterface
	 */
	private function migration( Closure $up ): MigrationInterface {
		return new class( $up ) implements MigrationInterface {
			/**
			 * Retain the repeatable migration body.
			 *
			 * @param Closure $up Migration body.
			 * @phpstan-param Closure(): void $up
			 */
			public function __construct( private Closure $up ) {
			}

			/** Apply the migration body. */
			public function up(): void {
				( $this->up )();
			}

			/**
			 * Detect any accidental automatic rollback.
			 *
			 * @return void
			 * @throws RuntimeException Always, to fail the test.
			 */
			public function down(): void {
				throw new RuntimeException( 'Rollback must never be automatic.' );
			}
		};
	}

	/**
	 * Read a history column in attempt order.
	 *
	 * @param string $column History field.
	 * @return array
	 * @phpstan-return array<int, mixed>
	 */
	private function column( string $column ): array {
		return $this->db->get_col( $this->db->prepare( 'SELECT %i FROM %i ORDER BY id', $column, $this->db->prefix . 'asm_migrations' ) );
	}
}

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
	private const CORE = '202701010001_CreateCoreTables';
	private const NEXT = '202701010002_ResumeExample';
	private const LAST = '202701010003_LastExample';

	private wpdb $db;

	/** @return void */
	protected function setUp(): void {
		$this->db = database( 'asmtest_' . bin2hex( random_bytes( 6 ) ) . '_' );
	}

	/** @return void */
	protected function tearDown(): void {
		foreach ( array( 'asm_modules', 'asm_migrations', 'partial_ddl' ) as $suffix ) {
			$this->db->query( $this->db->prepare( 'DROP TABLE IF EXISTS %i', $this->db->prefix . $suffix ) );
		}
		$this->db->close();
	}

	/** @return void */
	public function testOrderedMigrationsAreAppliedOnlyOnce(): void {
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

	/** @return void */
	public function testFailureStopsLaterMigrationsAndIsRetriedWithoutReplayingSuccess(): void {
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

	/** @return void */
	public function testProcessExitAfterCommittedDdlCanResume(): void {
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
		self::assertIsResource( $process );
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

	/** @return void */
	public function testConcurrentAndNestedRunnersCannotEnterEvenAfterDdlCommit(): void {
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

	/** @return void */
	public function testLostLockNeverMarksMigrationAsApplied(): void {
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

	/** @return void */
	public function testHistoryWriteFailureIsNotReportedAsSuccess(): void {
		$remove_history = $this->migration(
			function (): void {
				$this->db->query( $this->db->prepare( 'DROP TABLE %i', $this->db->prefix . 'asm_migrations' ) );
			}
		);
		$this->expectException( RuntimeException::class );
		$this->expectExceptionMessage( 'Cannot complete migration history' );
		( new MigrationManager( $this->db, array( self::NEXT => $remove_history ) ) )->migrate();
	}

	/** @return void */
	public function testModuleStatePersistsWithoutReplacingDefaultsOrDeletingRows(): void {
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

	/** @return void */
	public function testDatabaseReadErrorsDoNotFallBackToManifestDefaults(): void {
		$this->expectException( RuntimeException::class );
		$this->expectExceptionMessage( 'Cannot read module state' );
		( new DatabaseModuleStateStore( $this->db ) )->get( 'example' );
	}

	/** @return void */
	public function testDatabaseWriteErrorsAreReported(): void {
		$this->expectException( RuntimeException::class );
		$this->expectExceptionMessage( 'Cannot save module state' );
		( new DatabaseModuleStateStore( $this->db ) )->set( 'example', false );
	}

	/** @return void */
	public function testInvalidIdentifiersAreRejectedBeforeQuerying(): void {
		$this->expectException( InvalidArgumentException::class );
		( new DatabaseModuleStateStore( $this->db ) )->set( "example' OR 1=1", true );
	}

	/** @return void */
	public function testInvalidVersionsAreRejected(): void {
		$this->expectException( InvalidArgumentException::class );
		new MigrationManager( $this->db, array( 'invalid' => new CreateCoreTables( $this->db ) ) );
	}

	/** @return void */
	public function testServiceProviderUsesPersistentState(): void {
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
			self::assertSame( array( 'applied' ), $this->column( 'status' ) );
		} finally {
			$wpdb = $previous;
		}
	}

	/**
	 * @param Closure(): void $up Repeatable migration body.
	 * @return MigrationInterface
	 */
	private function migration( Closure $up ): MigrationInterface {
		return new class( $up ) implements MigrationInterface {
			/**
			 * @param Closure(): void $up Migration body.
			 */
			public function __construct( private Closure $up ) {
			}

			/** @return void */
			public function up(): void {
				( $this->up )();
			}

			/** @return void */
			public function down(): void {
				throw new RuntimeException( 'Rollback must never be automatic.' );
			}
		};
	}

	/**
	 * @param string $column History field.
	 * @return list<string|null>
	 */
	private function column( string $column ): array {
		return $this->db->get_col( $this->db->prepare( 'SELECT %i FROM %i ORDER BY id', $column, $this->db->prefix . 'asm_migrations' ) );
	}
}

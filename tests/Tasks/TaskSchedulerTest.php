<?php
/**
 * Database-backed public task scheduler contracts.
 *
 * @package AssoManager
 */

namespace AssoManager\Tasks {

	/** @param array<mixed> $args Cron arguments. */
	function wp_next_scheduled( string $hook, array $args = array() ): int|false {
		foreach ( TaskCronTestState::$scheduled as $event ) {
			if ( $event['hook'] === $hook && $event['args'] === $args ) {
				return $event['timestamp'];
			}
		}
		return false;
	}

	/** @param array<mixed> $args Cron arguments. */
	function wp_schedule_single_event( int $timestamp, string $hook, array $args = array(), bool $wp_error = false ): bool {
		TaskCronTestState::$scheduled[] = compact( 'timestamp', 'hook', 'args' );
		return true;
	}

	function wp_schedule_event( int $timestamp, string $recurrence, string $hook, array $args = array(), bool $wp_error = false ): bool {
		TaskCronTestState::$scheduled[] = compact( 'timestamp', 'recurrence', 'hook', 'args' );
		return true;
	}

	/** @param array<mixed> $args Cron arguments. */
	function wp_unschedule_event( int $timestamp, string $hook, array $args = array(), bool $wp_error = false ): bool {
		foreach ( TaskCronTestState::$scheduled as $index => $event ) {
			if ( $event['timestamp'] === $timestamp && $event['hook'] === $hook && $event['args'] === $args ) {
				unset( TaskCronTestState::$scheduled[ $index ] );
				TaskCronTestState::$scheduled = array_values( TaskCronTestState::$scheduled );
				return true;
			}
		}
		return false;
	}

	/** @param mixed $value Value to inspect. */
	function is_wp_error( mixed $value ): bool {
		return false;
	}

	final class TaskCronTestState {
		/** @var list<array{timestamp:int,hook:string,args:array<mixed>,recurrence?:string}> */
		public static array $scheduled = array();
	}
}

namespace AssoManager\Tests\Tasks {

	use AssoManager\Database\Migrations\CreateOrganizationJobsAndNotifications;
	use AssoManager\Tasks\DatabaseTaskScheduler;
	use AssoManager\Tasks\TaskCronTestState;
	use AssoManager\Tasks\TaskHandlerInterface;
	use AssoManager\Tasks\TaskInterface;
	use AssoManager\Tasks\TaskSchedulerInterface;
	use DateTimeImmutable;
	use DateTimeZone;
	use InvalidArgumentException;
	use PHPUnit\Framework\TestCase;
	use RuntimeException;
	use wpdb;

	use function AssoManager\Tests\database;

	final class TaskSchedulerTest extends TestCase {
		private const TABLES = array( 'asm_sections', 'asm_person_sections', 'asm_roles', 'asm_person_roles', 'asm_jobs', 'asm_notifications' );

		private wpdb $db;
		private TaskSchedulerInterface $scheduler;

		protected function setUp(): void {
			$this->db = database( 'asmtest_' . bin2hex( random_bytes( 6 ) ) . '_' );
			( new CreateOrganizationJobsAndNotifications( $this->db ) )->up();
			$this->scheduler = new DatabaseTaskScheduler( $this->db );
			TaskCronTestState::$scheduled = array();
		}

		protected function tearDown(): void {
			foreach ( self::TABLES as $suffix ) {
				$this->db->query( $this->db->prepare( 'DROP TABLE IF EXISTS %i', $this->db->prefix . $suffix ) );
			}
			$this->db->close();
		}

		public function test_dispatch_is_idempotent_and_runs_a_registered_handler_once(): void {
			$calls = array();
			$this->scheduler->registerHandler(
				new class( $calls ) implements TaskHandlerInterface {
					/** @param list<array{TaskInterface, bool}> $calls */
					public function __construct( private array &$calls ) {}

					public function type(): string {
						return 'mail.welcome';
					}

					public function handle( TaskInterface $task ): void {
						$this->calls[] = array( $task, $task->heartbeat() );
					}
				}
			);
			$payload = array( 'member_id' => 42 );
			$id      = $this->scheduler->dispatch( 'mail.welcome', $payload, 'welcome-42' );
			self::assertSame( $id, $this->scheduler->dispatch( 'mail.welcome', $payload, 'welcome-42' ) );
			$this->scheduler->run( $id );
			$this->scheduler->run( $id );
			self::assertCount( 1, $calls );
			self::assertSame( 1, $calls[0][0]->attempt() );
			self::assertSame( $payload, $calls[0][0]->payload() );
			self::assertTrue( $calls[0][1] );
			self::assertSame( 'terminee', $this->status( $id ) );
			self::assertSame( 1, count( TaskCronTestState::$scheduled ) );
		}

		public function test_retries_are_bounded_and_do_not_persist_exception_messages(): void {
			$this->scheduler->registerHandler(
				new class() implements TaskHandlerInterface {
					public function type(): string {
						return 'mail.retry';
					}

					public function handle( TaskInterface $task ): void {
						throw new RuntimeException( 'Provider credentials must not be stored.' );
					}
				}
			);
			$id = $this->scheduler->dispatch( 'mail.retry' );
			$initial = TaskCronTestState::$scheduled[0]['timestamp'];
			$this->scheduler->run( $id );
			$row = $this->row( $id );
			self::assertSame( 'en_attente', $row['status'] );
			self::assertSame( '1', (string) $row['attempts'] );
			self::assertSame( RuntimeException::class, $row['last_error'] );
			self::assertGreaterThan( time(), strtotime( (string) $row['run_at'] . ' UTC' ) );
			self::assertCount( 1, TaskCronTestState::$scheduled );
			self::assertGreaterThan( $initial, TaskCronTestState::$scheduled[0]['timestamp'] );
		}

		public function test_reused_idempotency_key_cannot_change_task_data(): void {
			$this->scheduler->dispatch( 'member.notify', array( 'member_id' => 1 ), 'notify-member' );
			$this->expectException( InvalidArgumentException::class );
			$this->scheduler->dispatch( 'member.notify', array( 'member_id' => 2 ), 'notify-member' );
		}

		public function test_scheduled_time_is_normalized_to_utc(): void {
			$at = new DateTimeImmutable( '2027-01-03T12:15:00+02:00' );
			$id = $this->scheduler->schedule( 'member.notify', array(), $at );
			self::assertSame( '2027-01-03 10:15:00', $this->row( $id )['run_at'] );
			self::assertSame( '2027-01-03T10:15:00+00:00', ( new DateTimeImmutable( '@' . TaskCronTestState::$scheduled[0]['timestamp'] ) )->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'c' ) );
		}

		public function test_recovery_requeues_expired_worker_claims(): void {
			$calls = 0;
			$this->scheduler->registerHandler(
				new class( $calls ) implements TaskHandlerInterface {
					public function __construct( private int &$calls ) {}

					public function type(): string {
						return 'mail.recover';
					}

					public function handle( TaskInterface $task ): void {
						++$this->calls;
					}
				}
			);
			$id = $this->scheduler->dispatch( 'mail.recover' );
			$this->db->update(
				$this->db->prefix . 'asm_jobs',
				array( 'status' => 'en_cours', 'attempts' => 1, 'locked_until' => gmdate( 'Y-m-d H:i:s', time() - 10 ), 'locked_by' => 'worker-crashed' ),
				array( 'id' => $id )
			);
			TaskCronTestState::$scheduled = array();

			$this->scheduler->recover();
			self::assertSame( 'en_attente', $this->status( $id ) );
			self::assertCount( 1, TaskCronTestState::$scheduled );
			$this->scheduler->run( $id );
			self::assertSame( 1, $calls );
			self::assertSame( 'terminee', $this->status( $id ) );
		}

		/** @return array<string, mixed> */
		private function row( int $id ): array {
			$row = $this->db->get_row( $this->db->prepare( 'SELECT * FROM %i WHERE id = %d', $this->db->prefix . 'asm_jobs', $id ), ARRAY_A );
			self::assertIsArray( $row );
			return $row;
		}

		private function status( int $id ): string {
			return (string) $this->row( $id )['status'];
		}
	}
}

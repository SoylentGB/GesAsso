<?php
/**
 * Database-backed task scheduler with a WP-Cron adapter.
 *
 * @package AssoManager
 */

namespace AssoManager\Tasks;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use RuntimeException;
use Throwable;
use wpdb;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Task claims require an atomic conditional update.

final class DatabaseTaskScheduler implements TaskSchedulerInterface {
	public const CRON_HOOK = 'assomanager_run_task';
	public const RECOVERY_HOOK = 'assomanager_recover_tasks';
	private const LEASE_SECONDS = 900;

	/** @var array<string, TaskHandlerInterface> */
	private array $handlers = array();

	public function __construct( private wpdb $db ) {
	}

	/** {@inheritDoc} */
	public function dispatch( string $type, array $payload = array(), ?string $idempotency_key = null ): int {
		return $this->schedule( $type, $payload, new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) ), $idempotency_key );
	}

	/** {@inheritDoc} */
	public function schedule( string $type, array $payload, DateTimeImmutable $run_at, ?string $idempotency_key = null ): int {
		$this->validate( $type, $payload, $idempotency_key );
		$run_at_utc = $run_at->setTimezone( new DateTimeZone( 'UTC' ) );
		$now        = gmdate( 'Y-m-d H:i:s' );
		$json       = json_encode( $payload, JSON_THROW_ON_ERROR );
		if ( strlen( $json ) > 65535 ) {
			throw new InvalidArgumentException( 'Task payload is too large.' );
		}
		$table = $this->db->prefix . 'asm_jobs';
		$result = $this->db->insert(
			$table,
			array(
				'job_type'     => $type,
				'job_key'      => $idempotency_key,
				'payload'      => $json,
				'status'       => 'en_attente',
				'run_at'       => $run_at_utc->format( 'Y-m-d H:i:s' ),
				'attempts'     => 0,
				'max_attempts' => 3,
				'created_at'   => $now,
				'updated_at'   => $now,
			)
		);
		if ( false === $result ) {
			if ( null !== $idempotency_key && str_contains( $this->db->last_error, 'Duplicate entry' ) ) {
				$existing = $this->db->get_row( $this->db->prepare( 'SELECT id, job_type, payload, run_at, status FROM %i WHERE job_key = %s', $table, $idempotency_key ), ARRAY_A );
				if ( is_array( $existing ) ) {
					if ( (string) $existing['job_type'] !== $type || (string) $existing['payload'] !== $json ) {
						throw new InvalidArgumentException( 'Task idempotency key was reused with different task data.' );
					}
					$id = (int) $existing['id'];
					if ( 'en_attente' === $existing['status'] ) {
						$this->scheduleCron( $id, new DateTimeImmutable( (string) $existing['run_at'], new DateTimeZone( 'UTC' ) ) );
					}
					return $id;
				}
			}
			throw new RuntimeException( 'Cannot schedule Core task.' );
		}
		$id = (int) $this->db->insert_id;
		$this->scheduleCron( $id, $run_at_utc );
		return $id;
	}

	/** {@inheritDoc} */
	public function registerHandler( TaskHandlerInterface $handler ): void {
		$type = $handler->type();
		if ( ! self::validType( $type ) || isset( $this->handlers[ $type ] ) ) {
			throw new InvalidArgumentException( 'Invalid or duplicate task handler type.' );
		}
		$this->handlers[ $type ] = $handler;
	}

	/** {@inheritDoc} */
	public function cancel( int $task_id ): bool {
		if ( $task_id < 1 ) {
			return false;
		}
		$result = $this->db->query(
			$this->db->prepare(
				'UPDATE %i SET status = %s, locked_until = NULL, locked_by = NULL, updated_at = %s WHERE id = %d AND status = %s',
				$this->db->prefix . 'asm_jobs',
				'ignoree',
				gmdate( 'Y-m-d H:i:s' ),
				$task_id,
				'en_attente'
			)
		);
		return 1 === $result;
	}

	/** {@inheritDoc} */
	public function recover(): void {
		$table  = $this->db->prefix . 'asm_jobs';
		$now    = gmdate( 'Y-m-d H:i:s' );
		$failed = $this->db->query(
			$this->db->prepare(
				'UPDATE %i SET status = %s, locked_until = NULL, locked_by = NULL, last_error = %s, updated_at = %s WHERE status = %s AND locked_until < %s AND attempts >= max_attempts',
				$table,
				'echouee',
				'AttemptsExhausted',
				$now,
				'en_cours',
				$now
			)
		);
		if ( false === $failed ) {
			throw new RuntimeException( 'Cannot close exhausted Core tasks.' );
		}
		$requeued = $this->db->query(
			$this->db->prepare(
				'UPDATE %i SET status = %s, run_at = %s, locked_until = NULL, locked_by = NULL, updated_at = %s WHERE status = %s AND locked_until < %s AND attempts < max_attempts',
				$table,
				'en_attente',
				$now,
				$now,
				'en_cours',
				$now
			)
		);
		if ( false === $requeued ) {
			throw new RuntimeException( 'Cannot recover expired Core tasks.' );
		}
		$rows = $this->db->get_results(
			$this->db->prepare(
				'SELECT id, run_at FROM %i WHERE status = %s AND run_at <= %s ORDER BY run_at ASC LIMIT 100',
				$table,
				'en_attente',
				$now
			),
			ARRAY_A
		);
		if ( ! is_array( $rows ) ) {
			throw new RuntimeException( 'Cannot inspect pending Core tasks.' );
		}
		foreach ( $rows as $row ) {
			$this->scheduleCron( (int) $row['id'], new DateTimeImmutable( (string) $row['run_at'], new DateTimeZone( 'UTC' ) ) );
		}
	}

	/** {@inheritDoc} */
	public function run( int $task_id ): void {
		if ( $task_id < 1 ) {
			return;
		}
		$table  = $this->db->prefix . 'asm_jobs';
		$now    = gmdate( 'Y-m-d H:i:s' );
		$failed = $this->db->query(
			$this->db->prepare(
				'UPDATE %i SET status = %s, locked_until = NULL, locked_by = NULL, last_error = %s, updated_at = %s WHERE id = %d AND status = %s AND locked_until < %s AND attempts >= max_attempts',
				$table,
				'echouee',
				'AttemptsExhausted',
				$now,
				$task_id,
				'en_cours',
				$now
			)
		);
		if ( false === $failed ) {
			throw new RuntimeException( 'Cannot close exhausted Core task.' );
		}
		$token = bin2hex( random_bytes( 16 ) );
		$claim = $this->db->query(
			$this->db->prepare(
				'UPDATE %i SET status = %s, attempts = attempts + 1, locked_until = %s, locked_by = %s, updated_at = %s WHERE id = %d AND run_at <= %s AND attempts < max_attempts AND (status = %s OR (status = %s AND locked_until < %s))',
				$table,
				'en_cours',
				gmdate( 'Y-m-d H:i:s', time() + self::LEASE_SECONDS ),
				$token,
				$now,
				$task_id,
				$now,
				'en_attente',
				'en_cours',
				$now
			)
		);
		if ( false === $claim ) {
			throw new RuntimeException( 'Cannot claim Core task.' );
		}
		if ( 1 !== $claim ) {
			return;
		}
		$row = $this->db->get_row( $this->db->prepare( 'SELECT * FROM %i WHERE id = %d AND locked_by = %s', $table, $task_id, $token ), ARRAY_A );
		if ( ! is_array( $row ) ) {
			throw new RuntimeException( 'Claimed task could not be loaded.' );
		}
		try {
			$payload = json_decode( (string) $row['payload'], true, 32, JSON_THROW_ON_ERROR );
			if ( ! is_array( $payload ) || ! $this->validPayload( $payload ) ) {
				throw new RuntimeException( 'Task payload is invalid.' );
			}
			$type    = (string) $row['job_type'];
			$handler = $this->handlers[ $type ] ?? null;
			if ( null === $handler ) {
				throw new RuntimeException( 'No handler is registered for this task type.' );
			}
			$handler->handle(
				new Task(
					$task_id,
					$type,
					$payload,
					new DateTimeImmutable( (string) $row['run_at'], new DateTimeZone( 'UTC' ) ),
					(int) $row['attempts'],
					(int) $row['max_attempts'],
					fn(): bool => $this->renewLease( $task_id, $token )
				)
			);
			$this->finish( $task_id, $token, 'terminee', null, null );
		} catch ( Throwable $error ) {
			$attempts     = (int) $row['attempts'];
			$max_attempts = (int) $row['max_attempts'];
			if ( $attempts < $max_attempts ) {
				$delay = min( 3600, 60 * ( 2 ** min( 6, $attempts - 1 ) ) );
				$retry = new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) );
				$retry = $retry->modify( '+' . $delay . ' seconds' );
				$this->finish( $task_id, $token, 'en_attente', $retry, get_class( $error ) );
				$this->scheduleCron( $task_id, $retry );
				return;
			}
			$this->finish( $task_id, $token, 'echouee', null, get_class( $error ) );
		}
	}

	/**
	 * Validate stable task names and serializable payloads.
	 *
	 * @param array<mixed> $payload Task data.
	 */
	private function validate( string $type, array $payload, ?string $idempotency_key ): void {
		if ( ! self::validType( $type ) || ! $this->validPayload( $payload ) ) {
			throw new InvalidArgumentException( 'Invalid task type or payload.' );
		}
		if ( null !== $idempotency_key && ( strlen( $idempotency_key ) > 191 || 1 !== preg_match( '/^[A-Za-z0-9._:-]+$/D', $idempotency_key ) ) ) {
			throw new InvalidArgumentException( 'Invalid task idempotency key.' );
		}
	}

	private static function validType( string $type ): bool {
		return strlen( $type ) <= 64 && 1 === preg_match( '/^[a-z][a-z0-9_.-]*$/D', $type );
	}

	/** @param array<mixed> $payload */
	private function validPayload( array $payload ): bool {
		foreach ( $payload as $key => $value ) {
			if ( ! is_string( $key ) || '' === $key || ( null !== $value && ! is_scalar( $value ) ) || ( is_float( $value ) && ! is_finite( $value ) ) ) {
				return false;
			}
		}
		return true;
	}

	private function scheduleCron( int $task_id, DateTimeImmutable $run_at ): void {
		$args     = array( $task_id );
		$timestamp = $run_at->getTimestamp();
		$now      = time();
		$existing = wp_next_scheduled( self::CRON_HOOK, $args );
		if ( false !== $existing && ( (int) $existing === $timestamp || ( $timestamp <= $now && (int) $existing <= $now ) ) ) {
			return;
		}
		if ( false !== $existing ) {
			$unscheduled = wp_unschedule_event( (int) $existing, self::CRON_HOOK, $args, true );
			if ( ( false === $unscheduled || is_wp_error( $unscheduled ) ) && false !== wp_next_scheduled( self::CRON_HOOK, $args ) ) {
				throw new RuntimeException( 'Cannot replace Core task WP-Cron event.' );
			}
		}
		$scheduled = wp_schedule_single_event( max( $now, $timestamp ), self::CRON_HOOK, $args, true );
		if ( false === $scheduled || is_wp_error( $scheduled ) ) {
			throw new RuntimeException( 'Cannot schedule Core task with WP-Cron.' );
		}
	}

	private function renewLease( int $task_id, string $token ): bool {
		$now = gmdate( 'Y-m-d H:i:s' );
		return 1 === $this->db->query(
			$this->db->prepare(
				'UPDATE %i SET locked_until = %s, updated_at = %s WHERE id = %d AND status = %s AND locked_by = %s AND locked_until >= %s',
				$this->db->prefix . 'asm_jobs',
				gmdate( 'Y-m-d H:i:s', time() + self::LEASE_SECONDS ),
				$now,
				$task_id,
				'en_cours',
				$token,
				$now
			)
		);
	}

	private function finish( int $task_id, string $token, string $status, ?DateTimeImmutable $run_at, ?string $error_type ): void {
		$data = array(
			'status'       => $status,
			'locked_until' => null,
			'locked_by'    => null,
			'last_error'   => $error_type,
			'updated_at'   => gmdate( 'Y-m-d H:i:s' ),
		);
		if ( null !== $run_at ) {
			$data['run_at'] = $run_at->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
		}
		$result = $this->db->update( $this->db->prefix . 'asm_jobs', $data, array( 'id' => $task_id, 'locked_by' => $token ) );
		if ( false === $result ) {
			throw new RuntimeException( 'Cannot update Core task state.' );
		}
	}
}

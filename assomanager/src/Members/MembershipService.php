<?php
/**
 * Membership types, requests, decisions and cancellations.
 *
 * @package AssoManager
 */

namespace AssoManager\Members;

use AssoManager\Audit\AuditLogger;
use AssoManager\Events\Event;
use AssoManager\Events\EventPublisher;
use DateTimeImmutable;
use DateTimeZone;

final class MembershipService {
	private const MAX_AMOUNT_CENTS = 100000000;

	/** @var callable():string */
	private $today;

	/**
	 * Compose the service.
	 *
	 * @param PersonRepository     $people Person storage.
	 * @param MembershipRepository $memberships Membership storage.
	 * @param Transaction          $transaction Unit of work.
	 * @param Access               $access Server-side authorization.
	 * @param AuditLogger          $audit Audit journal.
	 * @param callable():string|null $today Local WordPress date, YYYY-MM-DD.
	 */
	public function __construct(
		private PersonRepository $people,
		private MembershipRepository $memberships,
		private Transaction $transaction,
		private Access $access,
		private AuditLogger $audit,
		?callable $today = null,
		private ?EventPublisher $events = null
	) {
		$this->today = $today ?? static fn(): string => wp_date( 'Y-m-d' );
	}

	/**
	 * Types for the public form: active ones only, minimal fields.
	 *
	 * @return list<array<string, mixed>>
	 */
	public function publicTypes(): array {
		return array_map(
			static fn( array $type ): array => array(
				'id'                   => (int) $type['id'],
				'label'                => (string) $type['label'],
				'default_amount_cents' => (int) $type['default_amount_cents'],
				'duration_months'      => (int) $type['duration_months'],
			),
			$this->memberships->types( true )
		);
	}

	/**
	 * All types, archived included.
	 *
	 * @return list<array<string, mixed>>
	 */
	public function types(): array {
		$this->access->require( 'asm_view_members' );
		return array_map( self::presentType( ... ), $this->memberships->types( false ) );
	}

	/**
	 * Create a type.
	 *
	 * @param array<mixed> $input Type fields.
	 * @return array<string, mixed>
	 */
	public function createType( array $input ): array {
		$this->access->require( 'asm_manage_memberships' );
		$data = self::normalizeType( $input, false );
		return $this->transaction->run(
			function () use ( $data ): array {
				$id = $this->memberships->insertType( $data + array( 'active' => 1 ) );
				$this->audit->record( 'membership_type.create', $id );
				return self::presentType( (array) $this->memberships->type( $id ) );
			}
		);
	}

	/**
	 * Modify or archive a type; existing memberships keep their frozen values.
	 *
	 * @param int          $id Type ID.
	 * @param array<mixed> $input Fields to change.
	 * @return array<string, mixed>
	 */
	public function updateType( int $id, array $input ): array {
		$this->access->require( 'asm_manage_memberships' );
		$data = self::normalizeType( $input, true );
		return $this->transaction->run(
			function () use ( $id, $data ): array {
				if ( null === $this->memberships->type( $id ) ) {
					throw MembersException::notFound();
				}
				$this->memberships->updateType( $id, $data );
				$this->audit->record( 'membership_type.update', $id );
				return self::presentType( (array) $this->memberships->type( $id ) );
			}
		);
	}

	/**
	 * Record a public request: a provisional person and a membership in `demande`.
	 *
	 * No WordPress account is created or linked, and existing people are never revealed.
	 *
	 * @param array<mixed> $input Identity, contact, type_id and start_date.
	 * @return int Membership ID, for internal use only.
	 */
	public function apply( array $input ): int {
		$type_id = $input['type_id'] ?? null;
		$start   = $input['start_date'] ?? null;
		unset( $input['type_id'], $input['start_date'] );
		if ( ! is_int( $type_id ) || $type_id < 1 || ! Period::isDate( $start ) ) {
			throw MembersException::invalid();
		}
		$person = PersonData::normalize( $input, array( 'first_name', 'last_name', 'email', 'phone', 'address' ) );
		$membership_id = $this->transaction->run(
			function () use ( $person, $type_id, $start ): int {
				$type = $this->memberships->type( $type_id );
				if ( null === $type || 1 !== (int) $type['active'] ) {
					throw MembersException::invalid( 'asm_type_unavailable' );
				}
				$person_id = $this->people->insert( $person );
				$id        = $this->memberships->insertMembership(
					array(
						'person_id'    => $person_id,
						'type_id'      => $type_id,
						'start_date'   => $start,
						'end_date'     => Period::endFor( $start, (int) $type['duration_months'] ),
						'amount_cents' => (int) $type['default_amount_cents'],
					)
				);
				$this->audit->record( 'membership.apply', $id );
				return $id;
			}
		);
		$membership = $this->memberships->membership( $membership_id );
		$correlation_id = bin2hex( random_bytes( 16 ) );
		if ( null !== $membership ) {
			$this->events?->publish( Event::create( 'member.created', 'member', (string) $membership['person_id'], array(), $correlation_id ) );
		}
		$this->events?->publish( Event::create( 'membership.created', 'membership', (string) $membership_id, array(), $correlation_id ) );
		return $membership_id;
	}

	/**
	 * Attach an undecided request to an existing person, dropping the provisional record.
	 *
	 * @param int $membership_id Membership ID.
	 * @param int $person_id Existing person ID.
	 * @return array<string, mixed>
	 */
	public function attachPerson( int $membership_id, int $person_id ): array {
		$this->access->require( 'asm_manage_memberships' );
		$this->access->require( 'asm_edit_members' );
		return $this->transaction->run(
			function () use ( $membership_id, $person_id ): array {
				$membership = $this->memberships->membership( $membership_id, true );
				if ( null === $membership ) {
					throw MembersException::notFound();
				}
				if ( MembershipStatus::REQUEST !== $membership['status'] ) {
					throw MembersException::conflict( 'asm_status_conflict' );
				}
				$previous = (int) $membership['person_id'];
				if ( $previous === $person_id ) {
					return $this->present( $membership );
				}
				if ( null === $this->people->find( $person_id, true ) ) {
					throw MembersException::notFound();
				}
				if ( $this->memberships->hasOverlap( $person_id, (string) $membership['start_date'], (string) $membership['end_date'] ) ) {
					throw MembersException::conflict( 'asm_period_overlap' );
				}
				$this->memberships->reassign( $membership_id, $person_id );
				$provisional = $this->people->find( $previous, true );
				if ( null !== $provisional && null === $provisional['wp_user_id'] && 0 === $this->memberships->countForPerson( $previous ) ) {
					$this->people->delete( $previous );
				}
				$this->audit->record( 'membership.attach_person', $membership_id );
				return $this->present( (array) $this->memberships->membership( $membership_id ) );
			}
		);
	}

	/**
	 * Accept or refuse a request exactly once, creating the due on acceptance.
	 *
	 * @param int         $membership_id Membership ID.
	 * @param string      $decision `accept` or `refuse`.
	 * @param string      $operation_key Idempotency key.
	 * @param string|null $due_date Payment deadline, defaulting to the period start.
	 * @return array<string, mixed>
	 */
	public function decide( int $membership_id, string $decision, string $operation_key, ?string $due_date = null ): array {
		$this->access->require( 'asm_manage_memberships' );
		if ( ! in_array( $decision, array( 'accept', 'refuse' ), true ) || 1 !== preg_match( '/^[A-Za-z0-9._:-]{8,64}$/D', $operation_key ) || ( null !== $due_date && ! Period::isDate( $due_date ) ) || ( 'refuse' === $decision && null !== $due_date ) ) {
			throw MembersException::invalid();
		}
		$fingerprint = hash( 'sha256', json_encode( array( $membership_id, $decision, $due_date ), JSON_THROW_ON_ERROR ) );
		$approved = false;
		$result   = $this->transaction->run(
			function () use ( $membership_id, $decision, $operation_key, $due_date, $fingerprint, &$approved ): array {
				$operation = $this->memberships->operation( $operation_key );
				if ( null !== $operation ) {
					if ( 'decision' !== $operation['type'] || $fingerprint !== $operation['fingerprint'] ) {
						throw MembersException::conflict( 'asm_operation_conflict' );
					}
					return $this->present( (array) $this->memberships->membership( (int) $operation['result_id'] ) );
				}
				$membership = $this->memberships->membership( $membership_id, true );
				if ( null === $membership ) {
					throw MembersException::notFound();
				}
				if ( MembershipStatus::REQUEST !== $membership['status'] ) {
					throw MembersException::conflict( 'asm_status_conflict' );
				}
				$now = gmdate( 'Y-m-d H:i:s' );
				if ( 'accept' === $decision ) {
					$amount = (int) $membership['amount_cents'];
					$status = MembershipStatus::afterAcceptance( $amount, (string) $membership['start_date'], ( $this->today )() );
					$this->memberships->insertDue( $membership_id, $amount, $due_date ?? (string) $membership['start_date'] );
				} else {
					$status = MembershipStatus::REFUSED;
				}
				$this->memberships->updateMembership( $membership_id, array( 'status' => $status, 'decided_at' => $now ) );
				$this->audit->record( 'accept' === $decision ? 'membership.accept' : 'membership.refuse', $membership_id );
				$this->memberships->recordOperation( $operation_key, 'decision', $fingerprint, $membership_id );
				$approved = 'accept' === $decision;
				return $this->present( (array) $this->memberships->membership( $membership_id ) );
			}
		);
		if ( $approved ) {
			$this->events?->publish( Event::create( 'membership.approved', 'membership', (string) $membership_id ) );
		}
		return $result;
	}

	/**
	 * Cancel an accepted membership that has no net payment.
	 *
	 * @param int $membership_id Membership ID.
	 * @return array<string, mixed>
	 */
	public function cancel( int $membership_id ): array {
		$this->access->require( 'asm_manage_memberships' );
		$membership = $this->transaction->run(
			function () use ( $membership_id ): array {
				$membership = $this->memberships->membership( $membership_id, true );
				if ( null === $membership ) {
					throw MembersException::notFound();
				}
				if ( MembershipStatus::AWAITING_PAYMENT !== $membership['status'] ) {
					throw MembersException::conflict( 'asm_status_conflict' );
				}
				if ( $this->memberships->hasNetPayment( $membership_id ) ) {
					throw MembersException::conflict( 'asm_payment_exists' );
				}
				$this->memberships->updateMembership( $membership_id, array( 'status' => MembershipStatus::CANCELLED ) );
				$this->audit->record( 'membership.cancel', $membership_id );
				return $this->present( (array) $this->memberships->membership( $membership_id ) );
			}
		);
		$this->events?->publish( Event::create( 'membership.cancelled', 'membership', (string) $membership_id ) );
		return $membership;
	}

	/**
	 * Read a membership.
	 *
	 * @param int $id Membership ID.
	 * @return array<string, mixed>
	 */
	public function get( int $id ): array {
		$this->access->require( 'asm_view_members' );
		$membership = $this->memberships->membership( $id );
		if ( null === $membership ) {
			throw MembersException::notFound();
		}
		$presented = $this->present( $membership );
		$this->publishExpiration( $membership );
		return $presented;
	}

	/**
	 * Paginated list filtered by stored status and person.
	 *
	 * @param string|null $status Status filter.
	 * @param int|null    $person_id Person filter.
	 * @param int         $page Page.
	 * @param int         $per_page Page size.
	 * @return array{items: list<array<string, mixed>>, total: int}
	 */
	public function list( ?string $status, ?int $person_id, int $page, int $per_page ): array {
		$this->access->require( 'asm_view_members' );
		if ( null !== $status && ! in_array( $status, MembershipStatus::ALL, true ) ) {
			throw MembersException::invalid();
		}
		$result = $this->memberships->memberships( $status, $person_id, max( 1, $page ), min( 100, max( 1, $per_page ) ) );
		foreach ( $result['items'] as $row ) {
			$this->publishExpiration( $row );
		}
		return array(
			'items' => array_map( fn( array $row ): array => $this->present( $row ), $result['items'] ),
			'total' => $result['total'],
		);
	}

	/**
	 * Memberships of one person, for that person only: the caller resolves the owner from the session.
	 *
	 * @param int $person_id Owner person ID.
	 * @param int $page Page.
	 * @param int $per_page Page size.
	 * @return array{items: list<array<string, mixed>>, total: int}
	 */
	public function listFor( int $person_id, int $page, int $per_page ): array {
		$result = $this->memberships->memberships( null, $person_id, max( 1, $page ), min( 100, max( 1, $per_page ) ) );
		foreach ( $result['items'] as $row ) {
			$this->publishExpiration( $row );
		}
		return array(
			'items' => array_map( fn( array $row ): array => $this->present( $row ), $result['items'] ),
			'total' => $result['total'],
		);
	}

	/**
	 * Request a renewal for the owner: a new undecided membership on an active type.
	 *
	 * @param int          $person_id Owner person ID, resolved from the session.
	 * @param array<mixed> $input type_id and start_date.
	 * @return array<string, mixed>
	 */
	public function renewFor( int $person_id, array $input ): array {
		$type_id = $input['type_id'] ?? null;
		$start   = $input['start_date'] ?? null;
		if ( array() !== array_diff( array_keys( $input ), array( 'type_id', 'start_date' ) ) || ! is_int( $type_id ) || $type_id < 1 || ! Period::isDate( $start ) ) {
			throw MembersException::invalid();
		}
		$membership = $this->transaction->run(
			function () use ( $person_id, $type_id, $start ): array {
				if ( null === $this->people->find( $person_id, true ) ) {
					throw MembersException::notFound();
				}
				$type = $this->memberships->type( $type_id );
				if ( null === $type || 1 !== (int) $type['active'] ) {
					throw MembersException::invalid( 'asm_type_unavailable' );
				}
				$end = Period::endFor( $start, (int) $type['duration_months'] );
				if ( $this->memberships->hasOverlap( $person_id, $start, $end ) ) {
					throw MembersException::conflict( 'asm_period_overlap' );
				}
				$id = $this->memberships->insertMembership(
					array(
						'person_id'    => $person_id,
						'type_id'      => $type_id,
						'start_date'   => $start,
						'end_date'     => $end,
						'amount_cents' => (int) $type['default_amount_cents'],
					)
				);
				$this->audit->record( 'membership.renew', $id );
				return $this->present( (array) $this->memberships->membership( $id ) );
			}
		);
		$this->events?->publish( Event::create( 'membership.created', 'membership', (string) $membership['id'] ) );
		return $membership;
	}

	/**
	 * Present with the effective status and due, computed at read time.
	 *
	 * @param array<string, mixed> $row Stored membership.
	 * @return array<string, mixed>
	 */
	private function present( array $row ): array {
		$due = $this->memberships->dueFor( (int) $row['id'] );
		return array(
			'id'               => (int) $row['id'],
			'person_id'        => (int) $row['person_id'],
			'type_id'          => (int) $row['type_id'],
			'start_date'       => (string) $row['start_date'],
			'end_date'         => (string) $row['end_date'],
			'amount_cents'     => (int) $row['amount_cents'],
			'status'           => MembershipStatus::effective( (string) $row['status'], (string) $row['start_date'], (string) $row['end_date'], ( $this->today )() ),
			'decided_at'       => $row['decided_at'],
			'due'              => null === $due ? null : array(
				'id'           => (int) $due['id'],
				'amount_cents' => (int) $due['amount_cents'],
				'due_date'     => (string) $due['due_date'],
			),
		);
	}

	/**
	 * Publish one stable expiration occurrence on the first read after the period ends.
	 *
	 * @param array<string, mixed> $row Stored membership.
	 */
	private function publishExpiration( array $row ): void {
		if ( ! in_array( $row['status'], array( MembershipStatus::VALIDATED, MembershipStatus::ACTIVE ), true ) || ( $this->today )() <= $row['end_date'] ) {
			return;
		}
		$id          = (int) $row['id'];
		$end_date    = (string) $row['end_date'];
		$event_id    = sprintf( 'membership-expired-%d-%s', $id, str_replace( '-', '', $end_date ) );
		$occurred_at = new DateTimeImmutable( $end_date . ' 23:59:59', new DateTimeZone( 'UTC' ) );
		$this->events?->publish(
			new Event(
				$event_id,
				'membership.expired',
				1,
				$occurred_at,
				'membership',
				(string) $id,
				$event_id,
				array( 'end_date' => $end_date )
			)
		);
	}

	/**
	 * Validate a type payload.
	 *
	 * @param array<mixed> $input Raw payload.
	 * @param bool         $partial Whether fields may be absent.
	 * @return array<string, mixed>
	 */
	private static function normalizeType( array $input, bool $partial ): array {
		$fields = array( 'label', 'default_amount_cents', 'duration_months', 'active' );
		if ( array() !== array_diff( array_keys( $input ), $fields ) || ( $partial ? array() === $input : array() !== array_diff( array( 'label', 'default_amount_cents', 'duration_months' ), array_keys( $input ) ) ) ) {
			throw MembersException::invalid();
		}
		$data = array();
		if ( array_key_exists( 'label', $input ) ) {
			$label = is_string( $input['label'] ) ? trim( $input['label'] ) : '';
			if ( '' === $label || mb_strlen( $label ) > 100 || 1 === preg_match( '/[\x00-\x1F\x7F]/', $label ) ) {
				throw MembersException::invalid();
			}
			$data['label'] = $label;
		}
		if ( array_key_exists( 'default_amount_cents', $input ) ) {
			if ( ! is_int( $input['default_amount_cents'] ) || $input['default_amount_cents'] < 0 || $input['default_amount_cents'] > self::MAX_AMOUNT_CENTS ) {
				throw MembersException::invalid();
			}
			$data['default_amount_cents'] = $input['default_amount_cents'];
		}
		if ( array_key_exists( 'duration_months', $input ) ) {
			if ( ! is_int( $input['duration_months'] ) || $input['duration_months'] < 1 || $input['duration_months'] > 120 ) {
				throw MembersException::invalid();
			}
			$data['duration_months'] = $input['duration_months'];
		}
		if ( array_key_exists( 'active', $input ) ) {
			if ( ! is_bool( $input['active'] ) ) {
				throw MembersException::invalid();
			}
			$data['active'] = $input['active'] ? 1 : 0;
		}
		return $data;
	}

	/**
	 * Present a type.
	 *
	 * @param array<string, mixed> $row Stored type.
	 * @return array<string, mixed>
	 */
	private static function presentType( array $row ): array {
		return array(
			'id'                   => (int) $row['id'],
			'label'                => (string) $row['label'],
			'default_amount_cents' => (int) $row['default_amount_cents'],
			'duration_months'      => (int) $row['duration_months'],
			'active'               => 1 === (int) $row['active'],
		);
	}
}

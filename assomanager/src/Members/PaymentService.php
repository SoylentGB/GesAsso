<?php
/**
 * Manual payments, refunds, balances, simple receipts and the dashboard.
 *
 * @package AssoManager
 */

namespace AssoManager\Members;

use AssoManager\Audit\AuditLogger;
use AssoManager\Core\Contracts\VerifiedPaymentRecorderInterface;
use AssoManager\Events\Event;
use AssoManager\Events\EventPublisher;
use AssoManager\Finance\FinanceRepository;

final class PaymentService implements VerifiedPaymentRecorderInterface {
	private const MAX_AMOUNT_CENTS = 100000000;
	private const METHODS          = array( 'especes', 'cheque', 'virement' );
	private const SYSTEM_METHOD    = 'en_ligne';

	/** @var callable():string */
	private $today;

	/** @var callable():array<string, mixed> */
	private $association;

	/**
	 * Compose the service.
	 *
	 * @param PaymentRepository    $payments Payment storage.
	 * @param MembershipRepository $memberships Membership storage.
	 * @param PersonRepository     $people Person storage.
	 * @param Transaction          $transaction Unit of work.
	 * @param Access               $access Server-side authorization.
	 * @param AuditLogger          $audit Audit journal.
	 * @param callable():array<string, mixed> $association Association settings (global scope).
	 * @param callable():string|null $today Local WordPress date.
	 */
	public function __construct(
		private PaymentRepository $payments,
		private MembershipRepository $memberships,
		private PersonRepository $people,
		private FinanceRepository $finance,
		private Transaction $transaction,
		private Access $access,
		private AuditLogger $audit,
		callable $association,
		?callable $today = null,
		private ?EventPublisher $events = null
	) {
		$this->association = $association;
		$this->today       = $today ?? static fn(): string => wp_date( 'Y-m-d' );
	}

	/**
	 * Paginated dues with derived balance and status.
	 *
	 * @param int|null $membership_id Membership filter.
	 * @param int      $page Page.
	 * @param int      $per_page Page size.
	 * @return array{items: list<array<string, mixed>>, total: int}
	 */
	public function dues( ?int $membership_id, int $page, int $per_page ): array {
		$this->access->require( 'asm_manage_payments' );
		$result = $this->payments->dues( $membership_id, max( 1, $page ), min( 100, max( 1, $per_page ) ) );
		return array(
			'items' => array_map( fn( array $due ): array => $this->presentDue( $due ), $result['items'] ),
			'total' => $result['total'],
		);
	}

	/**
	 * One due with its payments.
	 *
	 * @param int $id Due ID.
	 * @return array<string, mixed>
	 */
	public function due( int $id ): array {
		$this->access->require( 'asm_manage_payments' );
		$due = $this->payments->due( $id );
		if ( null === $due ) {
			throw MembersException::notFound();
		}
		return $this->presentDue( $due, true );
	}

	/**
	 * One due belonging to the currently linked person.
	 *
	 * @param int $id Due ID.
	 * @return array<string, mixed>
	 */
	public function ownDue( int $id ): array {
		$user = $this->access->user();
		if ( $user <= 0 ) {
			throw new MembersException( 'rest_not_logged_in', 401 );
		}
		$person = $this->people->findByUser( $user );
		if ( null === $person ) {
			throw new MembersException( 'asm_account_not_linked', 403 );
		}
		$due        = $this->payments->due( $id );
		$membership = null === $due ? null : $this->memberships->membership( (int) $due['membership_id'] );
		if ( null === $due || null === $membership || (int) $person['id'] !== (int) $membership['person_id'] ) {
			throw MembersException::notFound();
		}
		return $this->presentDue( $due, true );
	}

	/**
	 * Record a manual payment; never above the balance, idempotent by key.
	 *
	 * @param int          $due_id Due ID.
	 * @param array<mixed> $input amount_cents, method, payment_date, reference?, operation_key.
	 * @return array<string, mixed>
	 */
	public function record( int $due_id, array $input ): array {
		$this->access->require( 'asm_manage_payments' );
		return $this->recordPayment( $due_id, $input, false, null );
	}

	/**
	 * Record a payment confirmed by a trusted server-side provider integration.
	 *
	 * @param int         $due_id Due ID.
	 * @param string      $provider Stable provider identifier.
	 * @param string      $external_id Immutable provider payment ID.
	 * @param int         $amount_cents Verified amount in cents.
	 * @param string      $payment_date Verified payment date.
	 * @param string|null $reference Optional provider reference.
	 * @return array<string, mixed>
	 */
	public function recordVerified( int $due_id, string $provider, string $external_id, int $amount_cents, string $payment_date, ?string $reference = null ): array {
		if ( 1 !== preg_match( '/^[a-z][a-z0-9._-]{0,63}$/D', $provider ) || '' === trim( $external_id ) || strlen( $external_id ) > 191 || 1 === preg_match( '/[\x00-\x1F\x7F]/', $external_id ) ) {
			throw MembersException::invalid();
		}
		$operation_key = hash( 'sha256', $provider . ':' . $external_id );
		return $this->recordPayment(
			$due_id,
			array(
				'amount_cents'  => $amount_cents,
				'method'        => self::SYSTEM_METHOD,
				'payment_date'  => $payment_date,
				'reference'     => $reference,
				'operation_key' => $operation_key,
			),
			true,
			$provider
		);
	}

	/**
	 * Perform the shared payment transaction without weakening manual authorization.
	 *
	 * @param array<mixed> $input Payment fields.
	 * @param bool $system Whether a trusted server integration initiated the operation.
	 * @param string|null $provider Provider for verified payments.
	 * @return array<string, mixed>
	 */
	private function recordPayment( int $due_id, array $input, bool $system, ?string $provider ): array {
		$data        = $this->normalizePayment( $input, $system );
		$key         = $data['operation_key'];
		$fingerprint = hash( 'sha256', json_encode( array( $due_id, $data['amount_cents'], $data['method'], $data['payment_date'], $data['reference'] ), JSON_THROW_ON_ERROR ) );
		unset( $data['operation_key'] );
		$created = false;
		$payment = $this->transaction->run(
			function () use ( $due_id, $data, $key, $fingerprint, &$created ): array {
				$operation = $this->memberships->operation( $key, false );
				if ( null !== $operation ) {
					return $this->replay( $operation, 'payment', $fingerprint );
				}
				$due = $this->payments->due( $due_id, true );
				if ( null === $due ) {
					throw MembersException::notFound();
				}
				$operation = $this->memberships->operation( $key );
				if ( null !== $operation ) {
					return $this->replay( $operation, 'payment', $fingerprint );
				}
				$membership = $this->memberships->membership( (int) $due['membership_id'], true );
				if ( null === $membership ) {
					throw MembersException::notFound();
				}
				if ( MembershipStatus::CANCELLED === $membership['status'] ) {
					throw MembersException::conflict( 'asm_due_cancelled' );
				}
				$summary = $this->summary( $due, $membership );
				if ( $data['amount_cents'] > $summary['balance_cents'] ) {
					throw MembersException::conflict( 'asm_overpayment' );
				}
				$id = $this->payments->insert( array( 'due_id' => $due_id ) + $data );
				$created = true;
				$movement_id = $this->finance->recordMembershipPayment( $id, $data['amount_cents'], $data['payment_date'], $data['reference'] );
				if ( $data['amount_cents'] === $summary['balance_cents'] && MembershipStatus::AWAITING_PAYMENT === $membership['status'] ) {
					$this->memberships->updateMembership( (int) $membership['id'], array( 'status' => MembershipStatus::afterSettlement( (string) $membership['start_date'], (string) $membership['end_date'], ( $this->today )() ) ) );
				}
				$this->audit->record( 'payment.record', $id );
				$this->audit->record( 'finance.transaction.create', $movement_id );
				$this->memberships->recordOperation( $key, 'payment', $fingerprint, $id );
				return $this->presentPayment( (array) $this->payments->payment( $id ) );
			}
		);
		if ( $created ) {
			$event_data = array_filter(
				array(
					'due_id'       => $due_id,
					'amount_cents' => $payment['amount_cents'],
					'method'       => $payment['method'],
					'provider'     => $provider,
				),
				static fn( mixed $value ): bool => null !== $value
			);
			$correlation_id = bin2hex( random_bytes( 16 ) );
			$this->events?->publish( Event::create( 'payment.recorded', 'payment', (string) $payment['id'], $event_data, $correlation_id ) );
			$this->events?->publish( Event::create( 'payment.confirmed', 'payment', (string) $payment['id'], $event_data, $correlation_id ) );
		}
		return $payment;
	}

	/**
	 * Refund a confirmed payment in full, keeping its trace.
	 *
	 * @param int    $payment_id Payment ID.
	 * @param string $operation_key Idempotency key.
	 * @return array<string, mixed>
	 */
	public function refund( int $payment_id, string $operation_key ): array {
		$this->access->require( 'asm_manage_payments' );
		if ( 1 !== preg_match( '/^[A-Za-z0-9._:-]{8,64}$/D', $operation_key ) ) {
			throw MembersException::invalid();
		}
		$fingerprint = hash( 'sha256', json_encode( array( $payment_id ), JSON_THROW_ON_ERROR ) );
		$refunded = false;
		$result   = $this->transaction->run(
			function () use ( $payment_id, $operation_key, $fingerprint, &$refunded ): array {
				$operation = $this->memberships->operation( $operation_key, false );
				if ( null !== $operation ) {
					return $this->replay( $operation, 'refund', $fingerprint );
				}
				$payment = $this->payments->payment( $payment_id );
				if ( null === $payment ) {
					throw MembersException::notFound();
				}
				$due = $this->payments->due( (int) $payment['due_id'], true );
				if ( null === $due ) {
					throw MembersException::notFound();
				}
				$membership = $this->memberships->membership( (int) $due['membership_id'], true );
				$operation  = $this->memberships->operation( $operation_key );
				if ( null !== $operation ) {
					return $this->replay( $operation, 'refund', $fingerprint );
				}
				$payment    = $this->payments->payment( $payment_id, true );
				if ( null === $membership || null === $payment ) {
					throw MembersException::notFound();
				}
				if ( 'confirme' !== $payment['status'] ) {
					throw MembersException::conflict( 'asm_status_conflict' );
				}
				$today = ( $this->today )();
				$this->payments->markRefunded( $payment_id );
				$movement_id = $this->finance->recordMembershipRefund( $payment_id, (int) $payment['amount_cents'], $today, $payment['reference'] );
				if ( in_array( $membership['status'], array( MembershipStatus::VALIDATED, MembershipStatus::ACTIVE ), true ) && $today <= $membership['end_date'] ) {
					$this->memberships->updateMembership( (int) $membership['id'], array( 'status' => MembershipStatus::AWAITING_PAYMENT ) );
				}
				$this->audit->record( 'payment.refund', $payment_id );
				$this->audit->record( 'finance.transaction.create', $movement_id );
				$this->memberships->recordOperation( $operation_key, 'refund', $fingerprint, $payment_id );
				$refunded = true;
				return $this->presentPayment( (array) $this->payments->payment( $payment_id ) );
			}
		);
		if ( $refunded ) {
			$this->events?->publish( Event::create( 'payment.refunded', 'payment', (string) $payment_id ) );
		}
		return $result;
	}

	/**
	 * Simple receipt generated on demand for a confirmed, non-free payment.
	 *
	 * @param int $payment_id Payment ID.
	 * @return array<string, mixed>
	 */
	public function receipt( int $payment_id ): array {
		$owner = null;
		if ( ! $this->access->can( 'asm_manage_payments' ) ) {
			$user = $this->access->user();
			if ( $user <= 0 ) {
				throw new MembersException( 'rest_not_logged_in', 401 );
			}
			$linked = $this->people->findByUser( $user );
			if ( null === $linked ) {
				throw new MembersException( 'rest_forbidden', 403 );
			}
			$owner = (int) $linked['id'];
		}
		return $this->transaction->run(
			function () use ( $payment_id, $owner ): array {
				$payment    = $this->payments->payment( $payment_id );
				$due        = null === $payment ? null : $this->payments->due( (int) $payment['due_id'] );
				$membership = null === $due ? null : $this->memberships->membership( (int) $due['membership_id'] );
				$person     = null === $membership ? null : $this->people->find( (int) $membership['person_id'] );
				if ( null === $payment || null === $due || null === $person || 'confirme' !== $payment['status'] || 0 === (int) $due['amount_cents'] || ( null !== $owner && $owner !== (int) $person['id'] ) ) {
					throw MembersException::notFound();
				}
				$settings = ( $this->association )();
				$this->audit->record( 'payment.receipt', $payment_id );
				return array(
					'number'       => sprintf( 'R%08d', $payment_id ),
					'association'  => array(
						'name'    => (string) ( $settings['association.name'] ?? '' ),
						'address' => (string) ( $settings['association.address'] ?? '' ),
					),
					'person'       => array(
						'member_number' => (string) $person['member_number'],
						'first_name'    => (string) $person['first_name'],
						'last_name'     => (string) $person['last_name'],
					),
					'reference'    => $payment['reference'],
					'payment_date' => (string) $payment['payment_date'],
					'method'       => (string) $payment['method'],
					'amount_cents' => (int) $payment['amount_cents'],
					'currency'     => 'EUR',
				);
			}
		);
	}

	/**
	 * Counts filtered by right: balances only with the payments capability.
	 *
	 * @return array<string, mixed>
	 */
	public function dashboard(): array {
		$this->access->require( 'asm_view_members' );
		$today  = ( $this->today )();
		$result = array( 'memberships' => $this->memberships->statusCounts( $today ) );
		if ( $this->access->can( 'asm_manage_payments' ) ) {
			$result['dues'] = $this->payments->totals( $today );
		}
		return $result;
	}

	/**
	 * Dues of one person with their payments, for that person only: the caller resolves the owner from the session.
	 *
	 * @param int $person_id Owner person ID.
	 * @param int $page Page.
	 * @param int $per_page Page size.
	 * @return array{items: list<array<string, mixed>>, total: int}
	 */
	public function duesFor( int $person_id, int $page, int $per_page ): array {
		$result = $this->memberships->memberships( null, $person_id, max( 1, $page ), min( 100, max( 1, $per_page ) ) );
		$items  = array();
		foreach ( $result['items'] as $membership ) {
			$due = $this->memberships->dueFor( (int) $membership['id'] );
			if ( null !== $due ) {
				$items[] = $this->presentDue( $due, true );
			}
		}
		return array( 'items' => $items, 'total' => $result['total'] );
	}

	/**
	 * Return the stored result of a repeated operation, or refuse a reused key.
	 *
	 * @param array<string, mixed> $operation Stored operation.
	 * @param string               $type Expected type.
	 * @param string               $fingerprint Current parameters' hash.
	 * @return array<string, mixed>
	 */
	private function replay( array $operation, string $type, string $fingerprint ): array {
		if ( $type !== $operation['type'] || $fingerprint !== $operation['fingerprint'] ) {
			throw MembersException::conflict( 'asm_operation_conflict' );
		}
		return $this->presentPayment( (array) $this->payments->payment( (int) $operation['result_id'] ) );
	}

	/**
	 * Derive the summary of a due.
	 *
	 * @param array<string, mixed> $due Stored due.
	 * @param array<string, mixed> $membership Stored membership.
	 * @return array{paid_cents:int, balance_cents:int, status:string, late:bool}
	 */
	private function summary( array $due, array $membership ): array {
		/** @var list<array{amount_cents:int|string, status:string}> $rows */
		$rows = $this->payments->forDue( (int) $due['id'] );
		return Balance::summarize( (int) $due['amount_cents'], $rows, (string) $due['due_date'], (string) $membership['status'], ( $this->today )() );
	}

	/**
	 * Present a due.
	 *
	 * @param array<string, mixed> $due Stored due.
	 * @param bool                 $with_payments Whether to list payments.
	 * @return array<string, mixed>
	 */
	private function presentDue( array $due, bool $with_payments = false ): array {
		$membership = $this->memberships->membership( (int) $due['membership_id'] );
		if ( null === $membership ) {
			throw MembersException::notFound();
		}
		$out = array(
			'id'            => (int) $due['id'],
			'membership_id' => (int) $due['membership_id'],
			'person_id'     => (int) $membership['person_id'],
			'amount_cents'  => (int) $due['amount_cents'],
			'due_date'      => (string) $due['due_date'],
		) + $this->summary( $due, $membership );
		if ( $with_payments ) {
			$out['payments'] = array_map( $this->presentPayment( ... ), $this->payments->forDue( (int) $due['id'] ) );
		}
		return $out;
	}

	/**
	 * Present a payment.
	 *
	 * @param array<string, mixed> $row Stored payment.
	 * @return array<string, mixed>
	 */
	private function presentPayment( array $row ): array {
		return array(
			'id'           => (int) $row['id'],
			'due_id'       => (int) $row['due_id'],
			'amount_cents' => (int) $row['amount_cents'],
			'method'       => (string) $row['method'],
			'payment_date' => (string) $row['payment_date'],
			'reference'    => $row['reference'],
			'status'       => (string) $row['status'],
			'refunded_at'  => $row['refunded_at'],
		);
	}

	/**
	 * Validate a payment payload.
	 *
	 * @param array<mixed> $input Raw payload.
	 * @return array{amount_cents:int, method:string, payment_date:string, reference:?string, operation_key:string}
	 */
	private function normalizePayment( array $input, bool $system = false ): array {
		if ( array() !== array_diff( array_keys( $input ), array( 'amount_cents', 'method', 'payment_date', 'reference', 'operation_key' ) ) ) {
			throw MembersException::invalid();
		}
		$amount    = $input['amount_cents'] ?? null;
		$method    = $input['method'] ?? null;
		$date      = $input['payment_date'] ?? null;
		$reference = $input['reference'] ?? null;
		$key       = $input['operation_key'] ?? null;
		$valid_method = is_string( $method ) && ( in_array( $method, self::METHODS, true ) || ( $system && self::SYSTEM_METHOD === $method ) );
		if ( ! is_int( $amount ) || $amount < 1 || $amount > self::MAX_AMOUNT_CENTS || ! $valid_method || ! Period::isDate( $date ) || ! is_string( $key ) || 1 !== preg_match( '/^[A-Za-z0-9._:-]{8,64}$/D', $key ) ) {
			throw MembersException::invalid();
		}
		if ( null !== $reference ) {
			$reference = is_string( $reference ) ? trim( $reference ) : '';
			if ( '' === $reference || mb_strlen( $reference ) > 100 || 1 === preg_match( '/[\x00-\x1F\x7F]/', $reference ) ) {
				throw MembersException::invalid();
			}
		}
		return array(
			'amount_cents'  => $amount,
			'method'        => $method,
			'payment_date'  => $date,
			'reference'     => $reference,
			'operation_key' => $key,
		);
	}
}

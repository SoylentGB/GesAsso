<?php
/**
 * Authorized event and registration workflows.
 *
 * @package AssoManager
 */

namespace AssoManager\Events;

use AssoManager\Audit\AuditLogger;
use AssoManager\Documents\DatabaseDocumentRepository;
use AssoManager\Members\Access;
use AssoManager\Members\MembersException;
use AssoManager\Members\Transaction;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

final class EventService {
	private const MAX_AMOUNT_CENTS = 100000000;
	private const MAX_CAPACITY     = 4294967295;
	private const TYPES            = array( 'meeting', 'training', 'general_assembly', 'activity', 'outing', 'public_event' );

	public function __construct(
		private DatabaseEventRepository $events,
		private DatabaseDocumentRepository $documents,
		private Transaction $transaction,
		private Access $access,
		private AuditLogger $audit
	) {
	}

	/** @return array{items:list<array<string,mixed>>,total:int} */
	public function listing( int $page, int $per_page ): array {
		if ( $page < 1 || $per_page < 1 || $per_page > 100 ) {
			throw MembersException::invalid();
		}
		$user    = $this->access->user();
		$manager = $user > 0 && $this->access->can( 'asm_manage_events' );
		return $this->events->listing( $page, $per_page, $user > 0 ? $user : null, $manager );
	}

	/** @return array<string,mixed> */
	public function get( int $id ): array {
		$event = $this->events->find( $id );
		$user  = $this->access->user();
		if ( null === $event || ( ! ( $user > 0 && $this->access->can( 'asm_manage_events' ) ) && ! $this->events->canView( $id, $user ) ) ) {
			throw MembersException::notFound();
		}
		$event['documents'] = array_values(
			array_filter(
				array_map(
					fn( int $document_id ): ?array => $this->documents->isActive( $document_id ) && ( $this->access->can( 'asm_manage_documents' ) || $this->documents->canView( $document_id, $user ) ) ? $this->documents->find( $document_id ) : null,
					$this->events->documentIds( $id )
				)
			)
		);
		return $event;
	}

	/** @param array<mixed> $input @return array<string,mixed> */
	public function create( array $input ): array {
		$this->access->require( 'asm_manage_events' );
		$data  = $this->input( $input );
		$users = $this->users( $input['access_user_ids'] ?? array(), $data['visibility'] );
		$document_ids = $this->documentIds( $input['document_ids'] ?? array() );
		return $this->transaction->run(
			function () use ( $data, $users, $document_ids ): array {
				$id = $this->events->insert( $data, $users );
				$this->events->setDocuments( $id, $document_ids );
				$this->audit->record( 'event.create', $id );
				return $this->get( $id );
			}
		);
	}

	/** @param array<mixed> $input @return array<string,mixed> */
	public function update( int $id, array $input ): array {
		$this->access->require( 'asm_manage_events' );
		return $this->transaction->run(
			function () use ( $id, $input ): array {
				$current = $this->events->find( $id, true );
				if ( null === $current ) {
					throw MembersException::notFound();
				}
				$zone = new DateTimeZone( (string) $current['timezone'] );
				$base = array(
					'title' => $current['title'],
					'description' => $current['description'],
					'event_type' => $current['event_type'],
					'organizer' => $current['organizer'],
					'starts_at' => ( new DateTimeImmutable( $current['starts_at_utc'], new DateTimeZone( 'UTC' ) ) )->setTimezone( $zone )->format( 'Y-m-d\TH:i:sP' ),
					'ends_at' => ( new DateTimeImmutable( $current['ends_at_utc'], new DateTimeZone( 'UTC' ) ) )->setTimezone( $zone )->format( 'Y-m-d\TH:i:sP' ),
					'timezone' => $current['timezone'],
					'location' => $current['location'],
					'capacity' => $current['capacity'],
					'amount_cents' => $current['amount_cents'],
					'currency' => $current['currency'],
					'conditions' => $current['conditions'],
					'visibility' => $current['visibility'],
					'status' => $current['status'],
					'access_user_ids' => $this->events->accessUsers( $id ),
					'document_ids' => $this->events->documentIds( $id ),
				);
				$merged = array_replace( $base, $input );
				if ( 'cancelled' === $current['status'] && 'cancelled' !== ( $merged['status'] ?? null ) ) {
					throw MembersException::conflict( 'asm_event_cancelled' );
				}
				if ( 'published' === $current['status'] && 'draft' === ( $merged['status'] ?? null ) ) {
					throw MembersException::conflict( 'asm_event_unpublish' );
				}
				$data = $this->input( $merged );
				$users = $this->users( $merged['access_user_ids'] ?? array(), $data['visibility'] );
				$document_ids = $this->documentIds( $merged['document_ids'] ?? array() );
				if ( null !== $data['capacity'] && $data['capacity'] < $this->events->activeRegistrations( $id ) ) {
					throw MembersException::conflict( 'asm_event_capacity' );
				}
				$this->events->update( $id, $data, $users );
				$this->events->setDocuments( $id, $document_ids );
				$this->audit->record( 'event.update', $id );
				return $this->get( $id );
			}
		);
	}

	public function cancel( int $id ): void {
		$this->access->require( 'asm_manage_events' );
		$this->transaction->run(
			function () use ( $id ): void {
				if ( null === $this->events->find( $id, true ) ) {
					throw MembersException::notFound();
				}
				$this->events->update( $id, array( 'status' => 'cancelled' ), $this->events->accessUsers( $id ) );
				$this->audit->record( 'event.cancel', $id );
			}
		);
	}

	/** @return list<array<string,mixed>> */
	public function participants( int $id ): array {
		$this->access->require( 'asm_manage_events' );
		if ( null === $this->events->find( $id ) ) {
			throw MembersException::notFound();
		}
		return $this->events->participants( $id );
	}

	/** @return array<string,mixed> */
	public function register( int $event_id ): array {
		$user = $this->access->user();
		if ( $user < 1 ) {
			throw new MembersException( 'rest_not_logged_in', 401 );
		}
		$person_id = $this->events->personForUser( $user );
		if ( null === $person_id ) {
			throw MembersException::notFound();
		}
		return $this->transaction->run(
			function () use ( $event_id, $person_id, $user ): array {
				$event = $this->events->find( $event_id, true );
				if ( null === $event || 'published' !== $event['status'] || ( 'private' === $event['visibility'] && ! $this->events->canView( $event_id, $user ) ) ) {
					throw MembersException::notFound();
				}
				$current = $this->events->registration( $event_id, $person_id, true );
				if ( null !== $current && 'active' === $current['status'] ) {
					return $current;
				}
				if ( null !== $event['capacity'] && $this->events->activeRegistrations( $event_id ) >= $event['capacity'] ) {
					throw MembersException::conflict( 'asm_event_full' );
				}
				$id = $this->events->saveRegistration( $event_id, $person_id, 'active' );
				$this->audit->record( 'event.register', $event_id );
				return array( 'id' => $id, 'event_id' => $event_id, 'status' => 'active' );
			}
		);
	}

	/** Cancel only the acting linked person's own registration. */
	public function cancelRegistration( int $event_id ): void {
		$user = $this->access->user();
		if ( $user < 1 ) {
			throw new MembersException( 'rest_not_logged_in', 401 );
		}
		$person_id = $this->events->personForUser( $user );
		if ( null === $person_id ) {
			throw MembersException::notFound();
		}
		$this->transaction->run(
			function () use ( $event_id, $person_id ): void {
				$event = $this->events->find( $event_id, true );
				if ( null === $event ) {
					throw MembersException::notFound();
				}
				$registration = $this->events->registration( $event_id, $person_id, true );
				if ( null === $registration || 'active' !== $registration['status'] ) {
					throw MembersException::notFound();
				}
				$this->events->saveRegistration( $event_id, $person_id, 'cancelled' );
				$this->audit->record( 'event.registration_cancel', $event_id );
			}
		);
	}

	/** @param array<mixed> $input @return array<string,mixed> */
	private function input( array $input ): array {
		$allowed = array( 'title', 'description', 'event_type', 'organizer', 'starts_at', 'ends_at', 'timezone', 'location', 'capacity', 'amount_cents', 'currency', 'conditions', 'visibility', 'status', 'access_user_ids', 'document_ids' );
		if ( array_diff( array_keys( $input ), $allowed ) ) {
			throw MembersException::invalid();
		}
		$required = array( 'title', 'description', 'event_type', 'organizer', 'starts_at', 'ends_at', 'timezone', 'location', 'capacity', 'amount_cents', 'currency', 'conditions', 'visibility', 'status' );
		if ( array_diff( $required, array_keys( $input ) ) ) {
			throw MembersException::invalid();
		}
		try {
			$zone = new DateTimeZone( (string) ( $input['timezone'] ?? '' ) );
			$start = $this->date( $input['starts_at'] ?? null );
			$end = $this->date( $input['ends_at'] ?? null );
		} catch ( Throwable ) {
			throw MembersException::invalid();
		}
		$capacity = $input['capacity'] ?? null;
		$amount = $input['amount_cents'] ?? null;
		if ( ! is_int( $capacity ) && null !== $capacity || ( is_int( $capacity ) && ( $capacity < 1 || $capacity > self::MAX_CAPACITY ) ) ||
			! is_int( $amount ) || $amount < 0 || $amount > self::MAX_AMOUNT_CENTS ||
			! is_string( $input['currency'] ?? null ) || 1 !== preg_match( '/^[A-Z]{3}$/D', $input['currency'] ) ||
			! is_string( $input['event_type'] ?? null ) || ! in_array( $input['event_type'], self::TYPES, true ) ||
			! in_array( $input['visibility'] ?? null, array( 'public', 'private' ), true ) ||
			! in_array( $input['status'] ?? null, array( 'draft', 'published', 'cancelled' ), true ) ||
			$end <= $start ) {
			throw MembersException::invalid();
		}
		return array(
			'title' => $this->text( $input['title'] ?? '', 191, true ),
			'description' => $this->text( $input['description'] ?? '', 10000, false ),
			'event_type' => $input['event_type'],
			'organizer' => $this->text( $input['organizer'] ?? '', 191, true ),
			'starts_at_utc' => $start->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' ),
			'ends_at_utc' => $end->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' ),
			'timezone' => $zone->getName(),
			'location' => $this->text( $input['location'] ?? '', 191, false ),
			'capacity' => $capacity,
			'amount_cents' => $amount,
			'currency' => $input['currency'],
			'conditions' => $this->text( $input['conditions'] ?? '', 10000, false ),
			'visibility' => $input['visibility'],
			'status' => $input['status'],
		);
	}

	private function date( mixed $value ): DateTimeImmutable {
		if ( ! is_string( $value ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:Z|[+-]\d{2}:\d{2})$/D', $value ) ) {
			throw MembersException::invalid();
		}
		$value = str_ends_with( $value, 'Z' ) ? substr( $value, 0, -1 ) . '+00:00' : $value;
		$date = DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i:sP', $value );
		$errors = DateTimeImmutable::getLastErrors();
		if ( false === $date || ( false !== $errors && ( 0 !== $errors['warning_count'] || 0 !== $errors['error_count'] ) ) ) {
			throw MembersException::invalid();
		}
		return $date;
	}

	private function text( mixed $value, int $max, bool $required ): string {
		if ( ! is_string( $value ) ) {
			throw MembersException::invalid();
		}
		$value = trim( strip_tags( $value ) );
		if ( strlen( $value ) > $max || ( $required && '' === $value ) ) {
			throw MembersException::invalid();
		}
		return $value;
	}

	/** @return list<int> */
	private function users( mixed $value, string $visibility ): array {
		if ( ! is_array( $value ) || array_filter( $value, static fn( mixed $id ): bool => ! is_int( $id ) || $id < 1 ) ) {
			throw MembersException::invalid();
		}
		$value = array_values( array_unique( $value ) );
		if ( 'public' === $visibility && array() !== $value ) {
			throw MembersException::invalid();
		}
		foreach ( $value as $user_id ) {
			if ( false === get_userdata( $user_id ) ) {
				throw MembersException::invalid();
			}
		}
		return $value;
	}

	/** @return list<int> */
	private function documentIds( mixed $value ): array {
		if ( ! is_array( $value ) || array_filter( $value, static fn( mixed $id ): bool => ! is_int( $id ) || $id < 1 ) ) {
			throw MembersException::invalid();
		}
		$ids  = array_values( array_unique( $value ) );
		$user = $this->access->user();
		foreach ( $ids as $id ) {
			if ( ! $this->documents->isActive( $id ) || ! ( $this->access->can( 'asm_manage_documents' ) || $this->documents->canView( $id, $user ) ) ) {
				throw MembersException::notFound();
			}
		}
		return $ids;
	}
}

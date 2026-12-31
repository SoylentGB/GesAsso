<?php
/**
 * People: creation, search, update and CSV exchange.
 *
 * @package AssoManager
 */

namespace AssoManager\Members;

use AssoManager\Audit\AuditLogger;
use AssoManager\Events\Event;
use AssoManager\Events\EventPublisher;

final class PersonService {
	/**
	 * Compose the service.
	 *
	 * @param PersonRepository $people Person storage.
	 * @param Transaction      $transaction Unit of work.
	 * @param Access           $access Server-side authorization.
	 * @param AuditLogger      $audit Audit journal.
	 */
	public function __construct(
		private PersonRepository $people,
		private Transaction $transaction,
		private Access $access,
		private AuditLogger $audit,
		private ?EventPublisher $events = null
	) {
	}

	/**
	 * Create a person.
	 *
	 * @param array<mixed> $input Person fields.
	 * @return array<string, mixed>
	 */
	public function create( array $input ): array {
		$this->access->require( 'asm_create_members' );
		$data = PersonData::normalize( $input );
		$person = $this->transaction->run(
			function () use ( $data ): array {
				$id = $this->people->insert( $data );
				$this->audit->record( 'person.create', $id );
				return $this->get( $id, false );
			}
		);
		$this->events?->publish( Event::create( 'member.created', 'member', (string) $person['id'] ) );
		return $person;
	}

	/**
	 * Update a person's identity or contact data; the account link is never touched.
	 *
	 * @param int          $id Person ID.
	 * @param array<mixed> $input Fields to change.
	 * @return array<string, mixed>
	 */
	public function update( int $id, array $input ): array {
		$this->access->require( 'asm_edit_members' );
		$data = PersonData::normalize( $input, PersonData::FIELDS, true );
		if ( array() === $data ) {
			throw MembersException::invalid();
		}
		$person = $this->transaction->run(
			function () use ( $id, $data ): array {
				if ( null === $this->people->find( $id, true ) ) {
					throw MembersException::notFound();
				}
				if ( array_key_exists( 'member_number', $data ) && null === $data['member_number'] ) {
					throw MembersException::invalid();
				}
				$this->people->update( $id, $data );
				$this->audit->record( 'person.update', $id );
				return $this->get( $id, false );
			}
		);
		$this->events?->publish( Event::create( 'member.updated', 'member', (string) $id ) );
		return $person;
	}

	/**
	 * Read a person.
	 *
	 * @param int  $id Person ID.
	 * @param bool $check Whether to check the view capability.
	 * @return array<string, mixed>
	 */
	public function get( int $id, bool $check = true ): array {
		if ( $check ) {
			$this->access->require( 'asm_view_members' );
		}
		$row = $this->people->find( $id );
		if ( null === $row ) {
			throw MembersException::notFound();
		}
		return self::present( $row );
	}

	/**
	 * Paginated search.
	 *
	 * @param string|null $search Fragment.
	 * @param int         $page Page.
	 * @param int         $per_page Page size.
	 * @return array{items: list<array<string, mixed>>, total: int}
	 */
	public function search( ?string $search, int $page, int $per_page ): array {
		$this->access->require( 'asm_view_members' );
		$result = $this->people->search( $search, max( 1, $page ), min( 100, max( 1, $per_page ) ) );
		return array(
			'items' => array_map( self::present( ... ), $result['items'] ),
			'total' => $result['total'],
		);
	}

	/** Export authorized fields only: no financial data, no account link. */
	public function export(): string {
		$this->access->require( 'asm_view_members' );
		return $this->transaction->run(
			function (): string {
				$csv = PeopleCsv::export( $this->people->all() );
				$this->audit->record( 'person.export' );
				return $csv;
			}
		);
	}

	/**
	 * Validate a CSV and, when confirmed, create only the valid, non-duplicate rows.
	 *
	 * Existing people are never overwritten; duplicates (number or email, also inside the file) are rejected.
	 *
	 * @param string $csv Raw CSV.
	 * @param bool   $confirm Whether to write; otherwise a preview.
	 * @return array{confirmed: bool, created: int, rejected: int, rows: list<array{line:int, status:string, reason:string|null}>}
	 */
	public function import( string $csv, bool $confirm ): array {
		$this->access->require( 'asm_create_members' );
		$parsed = PeopleCsv::parse( $csv );
		$created_ids = array();
		$result      = $this->transaction->run(
			function () use ( $parsed, $confirm, &$created_ids ): array {
				$numbers = array();
				$emails  = array();
				$report  = array();
				$created = 0;
				foreach ( $parsed as $row ) {
					if ( null === $row['data'] ) {
						$report[] = array( 'line' => $row['line'], 'status' => 'rejected', 'reason' => $row['error'] );
						continue;
					}
					$number = $row['data']['member_number'] ?? null;
					$email  = $row['data']['email'] ?? null;
					$exists = $this->people->exists( $number, $email );
					if ( $exists['number'] || $exists['email'] || ( null !== $number && isset( $numbers[ $number ] ) ) || ( null !== $email && isset( $emails[ $email ] ) ) ) {
						$report[] = array( 'line' => $row['line'], 'status' => 'rejected', 'reason' => 'duplicate' );
						continue;
					}
					if ( null !== $number ) {
						$numbers[ $number ] = true;
					}
					if ( null !== $email ) {
						$emails[ $email ] = true;
					}
					if ( $confirm ) {
						$created_ids[] = $this->people->insert( $row['data'] );
					}
					++$created;
					$report[] = array( 'line' => $row['line'], 'status' => $confirm ? 'created' : 'valid', 'reason' => null );
				}
				if ( $confirm ) {
					$this->audit->record( 'person.import' );
				}
				return array(
					'confirmed' => $confirm,
					'created'   => $confirm ? $created : 0,
					'rejected'  => count( $report ) - $created,
					'rows'      => $report,
				);
			}
		);
		foreach ( $created_ids as $id ) {
			$this->events?->publish( Event::create( 'member.created', 'member', (string) $id ) );
		}
		return $result;
	}

	/**
	 * Public representation: no account link and no technical column.
	 *
	 * @param array<string, mixed> $row Stored row.
	 * @return array<string, mixed>
	 */
	public static function present( array $row ): array {
		return array(
			'id'            => (int) $row['id'],
			'member_number' => (string) $row['member_number'],
			'first_name'    => (string) $row['first_name'],
			'last_name'     => (string) $row['last_name'],
			'email'         => $row['email'],
			'phone'         => $row['phone'],
			'address'       => $row['address'],
		);
	}
}

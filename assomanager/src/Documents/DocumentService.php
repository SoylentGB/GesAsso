<?php
/**
 * Authorized document catalogue and private upload workflows.
 *
 * @package AssoManager
 */

namespace AssoManager\Documents;

use AssoManager\Audit\AuditLogger;
use AssoManager\Events\Event;
use AssoManager\Events\EventPublisher;
use AssoManager\Files\FileStorageInterface;
use AssoManager\Members\Access;
use AssoManager\Members\MembersException;
use AssoManager\Members\Transaction;
use Throwable;

final class DocumentService {
	private const MAX_SIZE = 10485760;

	public function __construct(
		private DatabaseDocumentRepository $documents,
		private FileStorageInterface $storage,
		private Transaction $transaction,
		private Access $access,
		private AuditLogger $audit,
		private ?EventPublisher $events = null
	) {
	}

	/** @return array{items:list<array<string,mixed>>,total:int} */
	public function listing( int $page, int $per_page ): array {
		if ( $page < 1 || $per_page < 1 || $per_page > 100 ) {
			throw MembersException::invalid();
		}
		$user = $this->access->user();
		if ( $user < 1 ) {
			throw new MembersException( 'rest_not_logged_in', 401 );
		}
		return $this->documents->listing( $page, $per_page, $user, $this->access->can( 'asm_manage_documents' ) );
	}

	/** @return array<string,mixed> */
	public function get( int $id ): array {
		$user = $this->access->user();
		if ( $user < 1 ) {
			throw new MembersException( 'rest_not_logged_in', 401 );
		}
		if ( ! $this->access->can( 'asm_manage_documents' ) && ! $this->documents->canView( $id, $user ) ) {
			throw MembersException::notFound();
		}
		$document = $this->documents->find( $id ) ?? throw MembersException::notFound();
		if ( ! $this->access->can( 'asm_manage_documents' ) ) {
			unset( $document['owner_person_id'] );
		}
		return $document;
	}

	/** @param array<mixed> $input @param array<string,mixed> $upload @return array<string,mixed> */
	public function create( array $input, array $upload ): array {
		$this->access->require( 'asm_manage_documents' );
		$data = $this->input( $input );
		if ( ! isset( $upload['error'], $upload['tmp_name'], $upload['name'] ) || UPLOAD_ERR_OK !== $upload['error'] || ! is_string( $upload['tmp_name'] ) || ! is_file( $upload['tmp_name'] ) || ! is_readable( $upload['tmp_name'] ) || ! is_string( $upload['name'] ) ) {
			throw MembersException::invalid();
		}
		$extension = strtolower( pathinfo( $upload['name'], PATHINFO_EXTENSION ) );
		if ( ! in_array( $extension, array( 'pdf', 'jpg', 'jpeg', 'png' ), true ) || (int) filesize( $upload['tmp_name'] ) > self::MAX_SIZE ) {
			throw MembersException::invalid();
		}
		$name = $this->text( pathinfo( $upload['name'], PATHINFO_FILENAME ), 180, true ) . '.' . $extension;
		$path = $this->storage->store( $upload['tmp_name'], 'documents/document.' . $extension );
		try {
			$metadata = $this->storage->metadata( $path );
			$expected_mime = array( 'pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png' )[ $extension ];
			if ( $metadata['size'] < 1 || $metadata['size'] > self::MAX_SIZE || $metadata['mime_type'] !== $expected_mime ) {
				throw MembersException::invalid();
			}
			$data['file_path'] = $path;
			$data['file_name'] = $name;
			$data['mime_type'] = $metadata['mime_type'];
			$data['size_bytes'] = $metadata['size'];
			$data['author_user_id'] = $this->access->user();
			$access_users = $data['access_user_ids'];
			unset( $data['access_user_ids'] );
			$document = $this->transaction->run(
				function () use ( $data, $access_users ): array {
					$id = $this->documents->insert( $data, $access_users );
					$this->audit->record( 'document.create', $id );
					return $this->documents->find( $id ) ?? throw new MembersException( 'asm_error', 500 );
				}
			);
		} catch ( Throwable $error ) {
			try {
				$this->storage->delete( $path );
			} catch ( Throwable ) {
				// Leave an inaccessible orphan for maintenance if storage cleanup is unavailable.
			}
			throw $error;
		}
		$this->events?->publish( Event::create( 'document.created', 'document', (string) $document['id'] ) );
		return $document;
	}

	public function deactivate( int $id ): void {
		$this->access->require( 'asm_manage_documents' );
		$this->transaction->run(
			function () use ( $id ): void {
				if ( null === $this->documents->find( $id ) ) {
					throw MembersException::notFound();
				}
				$this->documents->deactivate( $id );
				$this->audit->record( 'document.deactivate', $id );
			}
		);
	}

	/** @param array<mixed> $input @return array<string,mixed> */
	private function input( array $input ): array {
		$allowed = array( 'owner_person_id', 'category', 'folder', 'module', 'project', 'section', 'confidentiality', 'retain_until', 'access_user_ids' );
		if ( array_diff( array_keys( $input ), $allowed ) ) {
			throw MembersException::invalid();
		}
		$owner = $input['owner_person_id'] ?? null;
		if ( null !== $owner && ( ! is_int( $owner ) || $owner < 1 || ! $this->documents->personExists( $owner ) ) ) {
			throw MembersException::invalid();
		}
		$confidentiality = $input['confidentiality'] ?? 'restricted';
		$retain = $input['retain_until'] ?? null;
		if ( ! in_array( $confidentiality, array( 'personal', 'restricted' ), true ) ||
			( 'personal' === $confidentiality && ( null === $owner || ! $this->documents->personLinked( $owner ) ) ) ||
			( null !== $retain && ( ! is_string( $retain ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/D', $retain ) || ! checkdate( (int) substr( $retain, 5, 2 ), (int) substr( $retain, 8, 2 ), (int) substr( $retain, 0, 4 ) ) ) ) ) {
			throw MembersException::invalid();
		}
		$users = $input['access_user_ids'] ?? array();
		if ( ! is_array( $users ) || array_filter( $users, static fn( mixed $id ): bool => ! is_int( $id ) || $id < 1 ) ) {
			throw MembersException::invalid();
		}
		$users = array_values( array_unique( $users ) );
		if ( 'personal' === $confidentiality && array() !== $users ) {
			throw MembersException::invalid();
		}
		foreach ( $users as $user_id ) {
			if ( false === get_userdata( $user_id ) ) {
				throw MembersException::invalid();
			}
		}
		$data = array(
			'owner_person_id' => $owner,
			'category' => $this->optional( $input['category'] ?? null, 100 ),
			'folder' => $this->optional( $input['folder'] ?? null, 191 ),
			'module' => $this->optional( $input['module'] ?? null, 64 ),
			'project' => $this->optional( $input['project'] ?? null, 191 ),
			'section' => $this->optional( $input['section'] ?? null, 191 ),
			'confidentiality' => $confidentiality,
			'retain_until' => $retain,
			'status' => 'active',
			'access_user_ids' => $users,
		);
		return $data;
	}

	private function optional( mixed $value, int $max ): ?string {
		return null === $value ? null : $this->text( $value, $max, false );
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
}

<?php
/**
 * Member-only intranet and communication workflows.
 *
 * @package AssoManager
 */

namespace AssoManager\Intranet;

use AssoManager\Audit\AuditLogger;
use AssoManager\Members\MembersException;
use AssoManager\Members\Period;
use AssoManager\Members\Transaction;
use AssoManager\Members\Access;

final class IntranetService {
	private const TASK_STATUSES = array( 'a_faire', 'en_cours', 'en_attente', 'terminee', 'annulee' );
	private const PRIORITIES    = array( 'low', 'normal', 'high' );
	private const ANNOUNCEMENT_STATUSES = array( 'brouillon', 'publiee', 'retiree' );

	public function __construct(
		private DatabaseIntranetRepository $repository,
		private Transaction $transaction,
		private Access $access,
		private AuditLogger $audit
	) {
	}

	/** @return array{items:list<array<string,mixed>>,total:int} */
	public function spaces( int $page, int $per_page ): array {
		$this->currentMember();
		$this->pagination( $page, $per_page );
		return $this->repository->spacesForUser( $this->access->user(), $page, $per_page );
	}

	/** @return array<string,mixed> */
	public function createSpace( array $input ): array {
		$user = $this->manager( 'asm_manage_intranet' );
		$data = $this->spaceInput( $input );
		$users = $this->memberUsers( $input['user_ids'] ?? array() );
		$users[] = $user;
		$users = array_values( array_unique( $users ) );
		return $this->transaction->run(
			function () use ( $data, $users, $user ): array {
				$id = $this->repository->insertSpace( $data + array( 'created_by' => $user ), $users );
				$this->audit->record( 'intranet.space.create', $id );
				return $this->spaceForUser( $id, $user );
			}
		);
	}

	/** @return array<string,mixed> */
	public function updateSpace( int $id, array $input ): array {
		$user = $this->manager( 'asm_manage_intranet' );
		$current = $this->spaceForUser( $id, $user );
		$data = array();
		foreach ( array( 'name', 'description' ) as $field ) {
			if ( array_key_exists( $field, $input ) ) {
				$data[ $field ] = $this->text( $input[ $field ], 'name' === $field ? 191 : 10000, 'name' !== $field );
				if ( 'name' === $field && '' === $data[ $field ] ) {
					throw MembersException::invalid();
				}
			}
		}
		if ( array_key_exists( 'user_ids', $input ) ) {
			$users = $this->memberUsers( $input['user_ids'] );
			$users[] = $user;
			$users = array_values( array_unique( $users ) );
		} else {
			$users = $this->repository->spaceUsers( $id );
		}
		if ( array() === $data && ! array_key_exists( 'user_ids', $input ) ) {
			throw MembersException::invalid();
		}
		return $this->transaction->run(
			function () use ( $id, $data, $users, $user ): array {
				$this->repository->updateSpace( $id, $data );
				$this->repository->setSpaceAccess( $id, $users );
				$this->audit->record( 'intranet.space.update', $id );
				return $this->spaceForUser( $id, $user );
			}
		);
	}

	/** @return array<string,mixed> */
	public function archiveSpace( int $id ): array {
		$user = $this->manager( 'asm_manage_intranet' );
		$this->spaceForUser( $id, $user );
		$this->transaction->run(
			function () use ( $id ): void {
				$this->repository->updateSpace( $id, array( 'status' => 'archive' ) );
				$this->audit->record( 'intranet.space.archive', $id );
			}
		);
		return array( 'id' => $id, 'status' => 'archive' );
	}

	/** @return array{items:list<array<string,mixed>>,total:int} */
	public function tasks( int $space_id, int $page, int $per_page ): array {
		$user = $this->currentMember();
		$this->pagination( $page, $per_page );
		$this->spaceForUser( $space_id, $user );
		return $this->repository->tasks( $space_id, $page, $per_page );
	}

	/** @return array<string,mixed> */
	public function createTask( array $input ): array {
		$user = $this->manager( 'asm_manage_intranet' );
		$space_id = $input['space_id'] ?? null;
		if ( ! is_int( $space_id ) || $space_id < 1 ) {
			throw MembersException::invalid();
		}
		$this->spaceForUser( $space_id, $user );
		$data = $this->taskInput( $input, $space_id, true );
		$participants = $this->memberUsers( $input['participants'] ?? array() );
		$this->validateSpaceUsers( $space_id, $participants );
		$responsible = $data['responsible_user_id'];
		if ( null !== $responsible ) {
			$this->validateSpaceUsers( $space_id, array( $responsible ) );
		}
		return $this->transaction->run(
			function () use ( $data, $participants, $user ): array {
				$id = $this->repository->insertTask( $data + array( 'created_by' => $user ), $participants );
				$this->audit->record( 'intranet.task.create', $id );
				return (array) $this->repository->task( $id );
			}
		);
	}

	/** @return array<string,mixed> */
	public function updateTask( int $id, array $input ): array {
		$user = $this->manager( 'asm_manage_intranet' );
		$current = $this->taskForUser( $id, $user );
		$allowed = array_intersect_key( $input, array_flip( array( 'title', 'description', 'responsible_user_id', 'due_date', 'priority', 'status' ) ) );
		if ( array() === $allowed && ! array_key_exists( 'participants', $input ) ) {
			throw MembersException::invalid();
		}
		$data = $this->taskInput( array_replace( $current, $allowed ), (int) $current['space_id'], false );
		$participants = array_key_exists( 'participants', $input ) ? $this->memberUsers( $input['participants'] ) : $current['participants'];
		$this->validateSpaceUsers( (int) $current['space_id'], $participants );
		if ( null !== $data['responsible_user_id'] ) {
			$this->validateSpaceUsers( (int) $current['space_id'], array( $data['responsible_user_id'] ) );
		}
		return $this->transaction->run(
			function () use ( $id, $data, $participants ): array {
				$this->repository->updateTask( $id, $data );
				$this->repository->setTaskParticipants( $id, $participants );
				$this->audit->record( 'intranet.task.update', $id );
				return (array) $this->repository->task( $id );
			}
		);
	}

	/** @return array{items:list<array<string,mixed>>,total:int} */
	public function announcements( int $page, int $per_page ): array {
		$user = $this->currentMember();
		$this->pagination( $page, $per_page );
		return $this->repository->announcements( $user, $this->access->can( 'asm_manage_communication' ), $page, $per_page );
	}

	/** @return array<string,mixed> */
	public function announcement( int $id ): array {
		$user = $this->currentMember();
		$manager = $this->access->can( 'asm_manage_communication' );
		if ( ! $this->repository->canViewAnnouncement( $id, $user, $manager ) ) {
			throw MembersException::notFound();
		}
		return (array) $this->repository->announcement( $id );
	}

	/** @return array<string,mixed> */
	public function createAnnouncement( array $input ): array {
		$user = $this->manager( 'asm_manage_communication' );
		$data = $this->announcementInput( $input, true );
		if ( 'publiee' === $data['status'] ) {
			$data['published_at'] = gmdate( 'Y-m-d H:i:s' );
		}
		if ( null !== $data['space_id'] ) {
			$this->spaceForUser( $data['space_id'], $user );
		}
		return $this->transaction->run(
			function () use ( $data, $user ): array {
				$id = $this->repository->insertAnnouncement( $data + array( 'created_by' => $user ) );
				$this->audit->record( 'communication.announcement.create', $id );
				return (array) $this->repository->announcement( $id );
			}
		);
	}

	/** @return array<string,mixed> */
	public function updateAnnouncement( int $id, array $input ): array {
		$user = $this->manager( 'asm_manage_communication' );
		$current = $this->repository->announcement( $id );
		if ( null === $current ) {
			throw MembersException::notFound();
		}
		$allowed = array_intersect_key( $input, array_flip( array( 'title', 'content', 'status', 'space_id' ) ) );
		if ( array() === $allowed ) {
			throw MembersException::invalid();
		}
		$data = $this->announcementInput( array_replace( $current, $allowed ), false );
		if ( null !== $data['space_id'] ) {
			$this->spaceForUser( $data['space_id'], $user );
		}
		if ( 'publiee' === $data['status'] && 'publiee' !== $current['status'] ) {
			$data['published_at'] = gmdate( 'Y-m-d H:i:s' );
		} elseif ( 'publiee' !== $data['status'] ) {
			$data['published_at'] = null;
		}
		return $this->transaction->run(
			function () use ( $id, $data ): array {
				$this->repository->updateAnnouncement( $id, $data );
				$this->audit->record( 'communication.announcement.update', $id );
				return (array) $this->repository->announcement( $id );
			}
		);
	}

	private function currentMember(): int {
		$user = $this->access->user();
		if ( $user <= 0 ) {
			throw new MembersException( 'rest_not_logged_in', 401 );
		}
		if ( ! $this->repository->isCurrentMember( $user ) ) {
			throw new MembersException( 'rest_forbidden', 403 );
		}
		return $user;
	}

	private function manager( string $capability ): int {
		$user = $this->currentMember();
		if ( ! $this->access->can( $capability ) ) {
			throw new MembersException( 'rest_forbidden', 403 );
		}
		return $user;
	}

	/** @return array<string,mixed> */
	private function spaceForUser( int $id, int $user ): array {
		$space = $this->repository->space( $id );
		if ( null === $space || 'active' !== $space['status'] || ! $this->repository->canAccessSpace( $id, $user ) ) {
			throw MembersException::notFound();
		}
		return $space;
	}

	/** @return array<string,mixed> */
	private function taskForUser( int $id, int $user ): array {
		$task = $this->repository->task( $id );
		if ( null === $task ) {
			throw MembersException::notFound();
		}
		$this->spaceForUser( (int) $task['space_id'], $user );
		return $task;
	}

	/** @param array<mixed> $input @return array<string,mixed> */
	private function spaceInput( array $input ): array {
		$name = $this->text( $input['name'] ?? null, 191, false );
		if ( '' === $name ) {
			throw MembersException::invalid();
		}
		return array( 'name' => $name, 'description' => $this->text( $input['description'] ?? '', 10000 ) );
	}

	/** @param array<mixed> $input @return array<string,mixed> */
	private function taskInput( array $input, int $space_id, bool $create ): array {
		$title = $this->text( $input['title'] ?? null, 191, false );
		$description = $this->text( $input['description'] ?? '', 10000 );
		$priority = $input['priority'] ?? 'normal';
		$status = $input['status'] ?? 'a_faire';
		$responsible = $input['responsible_user_id'] ?? null;
		$due_date = $input['due_date'] ?? null;
		if ( '' === $title || ! is_string( $priority ) || ! in_array( $priority, self::PRIORITIES, true ) || ! is_string( $status ) || ! in_array( $status, self::TASK_STATUSES, true ) || ( null !== $due_date && ( ! is_string( $due_date ) || ! Period::isDate( $due_date ) ) ) || ( null !== $responsible && ( ! is_int( $responsible ) || $responsible < 1 ) ) ) {
			throw MembersException::invalid();
		}
		if ( ! $create && $space_id < 1 ) {
			throw MembersException::invalid();
		}
		return array(
			'space_id' => $space_id,
			'title' => $title,
			'description' => $description,
			'responsible_user_id' => $responsible,
			'due_date' => $due_date,
			'priority' => $priority,
			'status' => $status,
		);
	}

	/** @param array<mixed> $input @return array<string,mixed> */
	private function announcementInput( array $input, bool $create ): array {
		$title = $this->text( $input['title'] ?? null, 191, false );
		$content = $this->text( $input['content'] ?? null, 10000 );
		$status = $input['status'] ?? 'brouillon';
		$space_id = $input['space_id'] ?? null;
		if ( '' === $title || '' === $content || ! is_string( $status ) || ! in_array( $status, self::ANNOUNCEMENT_STATUSES, true ) || ( null !== $space_id && ( ! is_int( $space_id ) || $space_id < 1 ) ) ) {
			throw MembersException::invalid();
		}
		if ( $create && 'retiree' === $status ) {
			throw MembersException::invalid();
		}
		return array( 'space_id' => $space_id, 'title' => $title, 'content' => $content, 'status' => $status );
	}

	/** @return list<int> */
	private function memberUsers( mixed $value ): array {
		if ( ! is_array( $value ) || count( $value ) > 500 ) {
			throw MembersException::invalid();
		}
		$users = array();
		foreach ( $value as $user_id ) {
			if ( ! is_int( $user_id ) || $user_id < 1 || ! $this->repository->isCurrentMember( $user_id ) ) {
				throw MembersException::invalid();
			}
			$users[] = $user_id;
		}
		return array_values( array_unique( $users ) );
	}

	/** @param list<int> $user_ids */
	private function validateSpaceUsers( int $space_id, array $user_ids ): void {
		foreach ( $user_ids as $user_id ) {
			if ( ! $this->repository->isCurrentMember( $user_id ) || ! $this->repository->canAccessSpace( $space_id, $user_id ) ) {
				throw MembersException::invalid();
			}
		}
	}

	private function text( mixed $value, int $max_length, bool $multiline = true ): string {
		if ( ! is_string( $value ) || strlen( $value ) > $max_length ) {
			throw MembersException::invalid();
		}
		return trim( $multiline ? sanitize_textarea_field( $value ) : sanitize_text_field( $value ) );
	}

	private function pagination( int $page, int $per_page ): void {
		if ( $page < 1 || $per_page < 1 || $per_page > 100 ) {
			throw MembersException::invalid();
		}
	}
}

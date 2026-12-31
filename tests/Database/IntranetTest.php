<?php
/**
 * Intranet membership, persistence and audience boundaries.
 *
 * @package AssoManager
 */

namespace AssoManager\Tests\Database;

use AssoManager\Database\Migrations\CreateIntranetAndCommunication;
use AssoManager\Database\Migrations\CreateMembershipTables;
use AssoManager\Database\Migrations\CreateAuditLogs;
use AssoManager\Audit\AuditLogger;
use AssoManager\Intranet\DatabaseIntranetRepository;
use AssoManager\Intranet\IntranetService;
use AssoManager\Members\Access;
use AssoManager\Members\MembersException;
use AssoManager\Members\Transaction;
use AssoManager\Security\AuthorizationServiceInterface;
use PHPUnit\Framework\TestCase;
use wpdb;

use function AssoManager\Tests\database;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Integration tests inspect isolated feature tables.

final class IntranetTest extends TestCase {
	private wpdb $db;
	private DatabaseIntranetRepository $repository;
	private string $today;

	protected function setUp(): void {
		$this->today = gmdate( 'Y-m-d' );
		$this->db = database( 'asmtest_' . bin2hex( random_bytes( 6 ) ) . '_' );
		( new CreateMembershipTables( $this->db ) )->up();
		( new CreateAuditLogs( $this->db ) )->up();
		$migration = new CreateIntranetAndCommunication( $this->db );
		$migration->up();
		$migration->up();
		$this->repository = new DatabaseIntranetRepository( $this->db, fn(): string => $this->today );
		$this->insertPerson( 77, 'MEMBER-77' );
		$this->insertPerson( 78, 'MEMBER-78' );
		$this->insertMembership( 1, 'active', $this->today, $this->today );
		$this->insertMembership( 2, 'active', '2020-01-01', '2020-12-31' );
	}

	protected function tearDown(): void {
		foreach ( array( 'asm_announcements', 'asm_task_participants', 'asm_tasks', 'asm_space_access', 'asm_spaces', 'asm_audit_logs', 'asm_account_links', 'asm_operations', 'asm_payments', 'asm_dues', 'asm_memberships', 'asm_membership_types', 'asm_people' ) as $table ) {
			$this->db->query( $this->db->prepare( 'DROP TABLE IF EXISTS %i', $this->db->prefix . $table ) );
		}
		$this->db->close();
	}

	public function test_only_current_linked_members_are_eligible(): void {
		self::assertTrue( $this->repository->isCurrentMember( 77 ) );
		self::assertFalse( $this->repository->isCurrentMember( 78 ) );
		self::assertFalse( $this->repository->isCurrentMember( 79 ) );
	}

	public function test_space_audience_limits_private_announcement_reads(): void {
		$space_id = $this->repository->insertSpace(
			array( 'name' => 'Bureau', 'description' => '', 'created_by' => 77 ),
			array( 77 )
		);
		$global_id = $this->repository->insertAnnouncement(
			array( 'space_id' => null, 'title' => 'Assemblée', 'content' => 'Date annoncée', 'status' => 'publiee', 'created_by' => 77, 'published_at' => gmdate( 'Y-m-d H:i:s' ) )
		);
		$private_id = $this->repository->insertAnnouncement(
			array( 'space_id' => $space_id, 'title' => 'Bureau', 'content' => 'Ordre du jour', 'status' => 'publiee', 'created_by' => 77, 'published_at' => gmdate( 'Y-m-d H:i:s' ) )
		);

		self::assertTrue( $this->repository->canViewAnnouncement( $global_id, 77, false ) );
		self::assertTrue( $this->repository->canViewAnnouncement( $private_id, 77, false ) );
		self::assertFalse( $this->repository->canViewAnnouncement( $private_id, 78, false ) );
		self::assertSame( array( $private_id, $global_id ), array_column( $this->repository->announcements( 77, false, 1, 20 )['items'], 'id' ) );
		$this->db->update( $this->db->prefix . 'asm_spaces', array( 'status' => 'archive' ), array( 'id' => $space_id ) );
		self::assertFalse( $this->repository->canViewAnnouncement( $private_id, 77, false ) );
		self::assertSame( array( $global_id ), array_column( $this->repository->announcements( 77, false, 1, 20 )['items'], 'id' ) );
	}

	public function test_management_capability_is_required_even_for_an_active_member(): void {
		$authorization = new class() implements AuthorizationServiceInterface {
			public bool $allowed = false;

			public function can( int $user_id, string $action, mixed $resource = null ): bool {
				return $this->allowed && 'asm_manage_intranet' === $action;
			}
		};
		$service = new IntranetService(
			$this->repository,
			new Transaction( $this->db ),
			new Access( $authorization, static fn(): int => 77 ),
			new AuditLogger( $this->db )
		);
		try {
			$service->createSpace( array( 'name' => 'Bureau' ) );
			self::fail( 'A member without the management capability must be refused.' );
		} catch ( MembersException $error ) {
			self::assertSame( 403, $error->status );
		}

		$authorization->allowed = true;
		$inactive_service = new IntranetService(
			$this->repository,
			new Transaction( $this->db ),
			new Access( $authorization, static fn(): int => 78 ),
			new AuditLogger( $this->db )
		);
		try {
			$inactive_service->createSpace( array( 'name' => 'Archives' ) );
			self::fail( 'An expired member must be refused even with a management capability.' );
		} catch ( MembersException $error ) {
			self::assertSame( 403, $error->status );
		}

		$space = $service->createSpace( array( 'name' => 'Bureau' ) );
		self::assertSame( 'Bureau', $space['name'] );
	}

	private function insertPerson( int $user_id, string $number ): void {
		$this->db->insert(
			$this->db->prefix . 'asm_people',
			array(
				'member_number' => $number,
				'wp_user_id' => $user_id,
				'first_name' => 'Test',
				'last_name' => 'Member',
				'created_at' => gmdate( 'Y-m-d H:i:s' ),
				'updated_at' => gmdate( 'Y-m-d H:i:s' ),
			)
		);
	}

	private function insertMembership( int $person_id, string $status, string $start, string $end ): void {
		$this->db->insert(
			$this->db->prefix . 'asm_memberships',
			array(
				'person_id' => $person_id,
				'type_id' => 1,
				'start_date' => $start,
				'end_date' => $end,
				'amount_cents' => 0,
				'status' => $status,
				'created_at' => gmdate( 'Y-m-d H:i:s' ),
				'updated_at' => gmdate( 'Y-m-d H:i:s' ),
			)
		);
	}
}

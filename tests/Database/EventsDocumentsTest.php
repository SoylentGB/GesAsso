<?php
/**
 * Persistent event and document access data.
 *
 * @package AssoManager
 */

namespace AssoManager\Tests\Database;

use AssoManager\Database\Migrations\CreateEventsAndDocuments;
use AssoManager\Database\Migrations\CreateMembershipTables;
use AssoManager\Documents\DatabaseDocumentRepository;
use AssoManager\Events\DatabaseEventRepository;
use PHPUnit\Framework\TestCase;
use wpdb;

use function AssoManager\Tests\database;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Integration tests inspect isolated feature tables.

final class EventsDocumentsTest extends TestCase {
	private wpdb $db;

	protected function setUp(): void {
		$this->db = database( 'asmtest_' . bin2hex( random_bytes( 6 ) ) . '_' );
		( new CreateMembershipTables( $this->db ) )->up();
		$migration = new CreateEventsAndDocuments( $this->db );
		$migration->up();
		$migration->up();
		$this->db->insert(
			$this->db->prefix . 'asm_people',
			array(
				'member_number' => 'TEST-1',
				'wp_user_id' => 77,
				'first_name' => 'Test',
				'last_name' => 'Person',
				'created_at' => gmdate( 'Y-m-d H:i:s' ),
				'updated_at' => gmdate( 'Y-m-d H:i:s' ),
			)
		);
	}

	protected function tearDown(): void {
		foreach ( array( 'asm_event_documents', 'asm_document_access', 'asm_documents', 'asm_registrations', 'asm_event_access', 'asm_events', 'asm_account_links', 'asm_operations', 'asm_payments', 'asm_dues', 'asm_memberships', 'asm_membership_types', 'asm_people' ) as $table ) {
			$this->db->query( $this->db->prepare( 'DROP TABLE IF EXISTS %i', $this->db->prefix . $table ) );
		}
		$this->db->close();
	}

	public function test_public_and_explicitly_shared_events_have_distinct_visibility(): void {
		$events = new DatabaseEventRepository( $this->db );
		$public = $events->insert( $this->event( 'public' ), array() );
		$private = $events->insert( $this->event( 'private' ), array( 77 ) );

		self::assertSame( array( $public ), array_column( $events->listing( 1, 20, null, false )['items'], 'id' ) );
		self::assertSame( array( $public, $private ), array_column( $events->listing( 1, 20, 77, false )['items'], 'id' ) );
		self::assertTrue( $events->canView( $private, 77 ) );
		self::assertFalse( $events->canView( $private, 78 ) );
	}

	public function test_registration_is_unique_and_cancelled_events_remain_visible_to_registrants(): void {
		$events = new DatabaseEventRepository( $this->db );
		$id = $events->insert( $this->event( 'private', 'cancelled' ), array() );
		$first = $events->saveRegistration( $id, 1, 'active' );
		$again = $events->saveRegistration( $id, 1, 'active' );

		self::assertSame( $first, $again );
		self::assertSame( 1, $events->activeRegistrations( $id ) );
		self::assertTrue( $events->canView( $id, 77 ) );
	}

	public function test_document_metadata_never_returns_storage_path_and_owner_can_be_resolved(): void {
		$documents = new DatabaseDocumentRepository( $this->db );
		$id = $documents->insert(
			array(
				'file_path' => 'documents/' . str_repeat( 'a', 32 ) . '.pdf',
				'file_name' => 'private.pdf',
				'mime_type' => 'application/pdf',
				'size_bytes' => 123,
				'author_user_id' => 42,
				'owner_person_id' => 1,
				'category' => 'Personnel',
				'folder' => null,
				'module' => null,
				'project' => null,
				'section' => null,
				'confidentiality' => 'personal',
				'retain_until' => null,
				'status' => 'active',
			),
			array()
		);
		$metadata = $documents->listing( 1, 20, 77, false )['items'][0];

		self::assertSame( $id, $metadata['id'] );
		self::assertArrayNotHasKey( 'file_path', $metadata );
		self::assertTrue( $documents->canView( $id, 77 ) );
		self::assertFalse( $documents->canView( $id, 78 ) );
		self::assertSame( 77, $documents->privateFile( $id )->resource['owner_user_id'] );
	}

	public function test_event_document_association_does_not_replace_document_access(): void {
		$events = new DatabaseEventRepository( $this->db );
		$documents = new DatabaseDocumentRepository( $this->db );
		$event_id = $events->insert( $this->event( 'public' ), array() );
		$document_id = $documents->insert(
			array(
				'file_path' => 'documents/' . str_repeat( 'b', 32 ) . '.pdf',
				'file_name' => 'personal.pdf',
				'mime_type' => 'application/pdf',
				'size_bytes' => 100,
				'author_user_id' => 42,
				'owner_person_id' => 1,
				'category' => null,
				'folder' => null,
				'module' => null,
				'project' => null,
				'section' => null,
				'confidentiality' => 'personal',
				'retain_until' => null,
				'status' => 'active',
			),
			array()
		);
		$events->setDocuments( $event_id, array( $document_id ) );

		self::assertSame( array( $document_id ), $events->documentIds( $event_id ) );
		self::assertFalse( $documents->canView( $document_id, 78 ) );
	}

	/** @return array<string,mixed> */
	private function event( string $visibility, string $status = 'published' ): array {
		return array(
			'title' => 'Assembly',
			'description' => '',
			'event_type' => 'general_assembly',
			'organizer' => 'Board',
			'starts_at_utc' => '2027-01-02 10:00:00',
			'ends_at_utc' => '2027-01-02 11:00:00',
			'timezone' => 'Europe/Paris',
			'location' => 'Hall',
			'capacity' => 10,
			'amount_cents' => 0,
			'currency' => 'EUR',
			'conditions' => '',
			'visibility' => $visibility,
			'status' => $status,
		);
	}
}

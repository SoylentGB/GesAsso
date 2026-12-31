<?php
/**
 * Organization, jobs and notifications schema tests.
 *
 * @package AssoManager
 */

namespace AssoManager\Tests\Database;

use AssoManager\Database\Migrations\CreateOrganizationJobsAndNotifications;
use PHPUnit\Framework\TestCase;
use wpdb;

use function AssoManager\Tests\database;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Integration tests inspect isolated feature tables.

final class OrganizationSchemaTest extends TestCase {
	private const TABLES = array( 'asm_sections', 'asm_person_sections', 'asm_roles', 'asm_person_roles', 'asm_jobs', 'asm_notifications' );

	private wpdb $db;

	protected function setUp(): void {
		$this->db = database( 'asmtest_' . bin2hex( random_bytes( 6 ) ) . '_' );
		$migration = new CreateOrganizationJobsAndNotifications( $this->db );
		$migration->up();
		$migration->up();
	}

	protected function tearDown(): void {
		foreach ( self::TABLES as $table ) {
			$this->db->query( $this->db->prepare( 'DROP TABLE IF EXISTS %i', $this->db->prefix . $table ) );
		}
		$this->db->close();
	}

	public function test_tables_are_created_idempotently(): void {
		foreach ( self::TABLES as $table ) {
			self::assertSame( $this->db->prefix . $table, $this->db->get_var( $this->db->prepare( 'SHOW TABLES LIKE %s', $this->db->esc_like( $this->db->prefix . $table ) ) ) );
		}
	}

	public function test_job_and_notification_keys_are_unique_when_set(): void {
		$now = gmdate( 'Y-m-d H:i:s' );
		$job = array( 'job_type' => 'x', 'job_key' => 'k', 'payload' => '{}', 'status' => 'en_attente', 'run_at' => $now, 'created_at' => $now, 'updated_at' => $now );
		self::assertSame( 1, $this->db->insert( $this->db->prefix . 'asm_jobs', $job ) );
		$this->db->suppress_errors( true );
		self::assertFalse( $this->db->insert( $this->db->prefix . 'asm_jobs', $job ) );
		unset( $job['job_key'] );
		self::assertSame( 1, $this->db->insert( $this->db->prefix . 'asm_jobs', $job ) );
		self::assertSame( 1, $this->db->insert( $this->db->prefix . 'asm_jobs', $job ) );
	}

	public function test_rollback_is_refused(): void {
		$this->expectException( \RuntimeException::class );
		( new CreateOrganizationJobsAndNotifications( $this->db ) )->down();
	}
}

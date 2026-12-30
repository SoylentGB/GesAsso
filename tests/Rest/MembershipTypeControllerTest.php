<?php
/**
 * Membership type REST catalogue integration tests.
 *
 * @package AssoManager
 */

namespace AssoManager\Tests\Rest;

require_once __DIR__ . '/CoreControllerTest.php';

use AssoManager\Database\Migrations\CreateMembershipTypes;
use AssoManager\Database\Migrations\CreateAuditLogs;
use AssoManager\Audit\AuditLogger;
use AssoManager\Memberships\DatabaseMembershipTypeRepository;
use AssoManager\Memberships\MembershipTypeService;
use AssoManager\Rest\MembershipTypeController;
use AssoManager\Rest\RestTestState;
use PHPUnit\Framework\TestCase;
use WP_REST_Request;
use wpdb;

use function AssoManager\Tests\database;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Tests use an isolated database prefix.

final class MembershipTypeControllerTest extends TestCase {
	private wpdb $db;
	private MembershipTypeController $controller;

	protected function setUp(): void {
		$this->db = database( 'asmtest_' . bin2hex( random_bytes( 6 ) ) . '_' );
		( new CreateMembershipTypes( $this->db ) )->up();
		( new CreateMembershipTypes( $this->db ) )->up();
		( new CreateAuditLogs( $this->db ) )->up();
		$types            = new MembershipTypeService( new DatabaseMembershipTypeRepository( $this->db ), new AuditLogger( $this->db ) );
		$this->controller = new MembershipTypeController( $types );
		RestTestState::$user = 7;
		RestTestState::$admin = false;
		RestTestState::$capabilities = array( 'asm_view_members', 'asm_manage_memberships' );
		RestTestState::$routes = array();
	}

	protected function tearDown(): void {
		$this->db->query( $this->db->prepare( 'DROP TABLE IF EXISTS %i', $this->db->prefix . 'asm_membership_types' ) );
		$this->db->query( $this->db->prepare( 'DROP TABLE IF EXISTS %i', $this->db->prefix . 'asm_audit_logs' ) );
		$this->db->close();
	}

	public function test_routes_and_permissions(): void {
		$this->controller->register();
		self::assertCount( 3, RestTestState::$routes );
		self::assertSame( '__return_true', RestTestState::$routes['/public/membership-types'][0][0]['permission_callback'] );
		RestTestState::$user = 0;
		self::assertSame( 401, $this->controller->listing( new WP_REST_Request() )->get_error_data()['status'] );
		self::assertSame( 401, $this->controller->create( new WP_REST_Request() )->get_error_data()['status'] );
		RestTestState::$user = 7;
		RestTestState::$capabilities = array( 'asm_view_members' );
		self::assertSame( 403, $this->controller->create( new WP_REST_Request() )->get_error_data()['status'] );
		RestTestState::$capabilities = array( 'asm_manage_memberships' );
		self::assertSame( '0', $this->controller->listing( new WP_REST_Request() )->headers['X-WP-Total'] );
		RestTestState::$capabilities = array( 'asm_manage_settings' );
		self::assertSame( '0', $this->controller->listing( new WP_REST_Request() )->headers['X-WP-Total'] );
		self::assertSame( 403, $this->controller->create( new WP_REST_Request( array(), '{"label":"X","default_amount_cents":0,"duration_months":1}' ) )->get_error_data()['status'] );
		RestTestState::$capabilities = array( 'asm_manage_settings' );
		self::assertSame( 201, $this->controller->create( new WP_REST_Request( array(), '{"label":"X","default_amount_cents":0,"duration_months":1}' ) )->status );
	}

	public function test_create_update_deactivate_and_paginate(): void {
		$created = $this->controller->create( new WP_REST_Request( array(), '{"label":"Normal","default_amount_cents":0,"duration_months":12}' ) );
		self::assertSame( 201, $created->status );
		self::assertTrue( $created->data['active'] );
		self::assertSame( 0, $created->data['default_amount_cents'] );
		$id = $created->data['id'];
		$this->controller->create( new WP_REST_Request( array(), '{"label":"Autre","default_amount_cents":100,"duration_months":1}' ) );
		$updated = $this->controller->update( new WP_REST_Request( array( 'id' => $id ), '{"active":false,"label":"Ancien"}' ) );
		self::assertFalse( $updated['active'] );
		self::assertSame( 12, $updated['duration_months'] );
		$events = $this->db->get_col( $this->db->prepare( 'SELECT event_type FROM %i ORDER BY id', $this->db->prefix . 'asm_audit_logs' ) );
		self::assertSame( array( 'membership_type.create_attempt', 'membership_type.create_attempt', 'membership_type.update_attempt' ), $events );
		self::assertSame( 404, $this->controller->update( new WP_REST_Request( array( 'id' => 99999 ), '{"active":false}' ) )->get_error_data()['status'] );
		$list = $this->controller->listing( new WP_REST_Request( array( 'page' => 1, 'per_page' => 1 ) ) );
		self::assertSame( '2', $list->headers['X-WP-Total'] );
		self::assertSame( '2', $list->headers['X-WP-TotalPages'] );
		self::assertSame( 'Ancien', $list->data[0]['label'] );
		RestTestState::$user = 0;
		$public = $this->controller->publicListing( new WP_REST_Request() );
		self::assertSame( '1', $public->headers['X-WP-Total'] );
		self::assertSame( 'Autre', $public->data[0]['label'] );
		self::assertArrayNotHasKey( 'active', $public->data[0] );
	}

	public function test_invalid_inputs_are_rejected_without_writes(): void {
		foreach ( array(
			'[]', '{}', '{"label":"X","default_amount_cents":-1,"duration_months":1}',
			'{"label":"X","default_amount_cents":100000001,"duration_months":1}',
			'{"label":" ","default_amount_cents":0,"duration_months":1}',
			'{"label":"X","default_amount_cents":"0","duration_months":1}',
			'{"label":"X","default_amount_cents":0,"duration_months":0}',
			'{"label":"X","default_amount_cents":0,"duration_months":121}',
			'{"label":"X","default_amount_cents":0,"duration_months":1,"active":1}',
			'{"label":"X","default_amount_cents":0,"duration_months":1,"unexpected":true}',
		) as $body ) {
			self::assertSame( 400, $this->controller->create( new WP_REST_Request( array(), $body ) )->get_error_data()['status'] );
		}
		self::assertSame( 400, $this->controller->update( new WP_REST_Request( array( 'id' => 1 ), '{"active":null}' ) )->get_error_data()['status'] );
		self::assertSame( 400, $this->controller->publicListing( new WP_REST_Request( array( 'per_page' => 0 ) ) )->get_error_data()['status'] );
		self::assertSame( '0', $this->controller->listing( new WP_REST_Request() )->headers['X-WP-Total'] );
	}

	public function test_database_failures_are_reported(): void {
		$this->db->query( $this->db->prepare( 'DROP TABLE %i', $this->db->prefix . 'asm_membership_types' ) );
		self::assertSame( 500, $this->controller->publicListing( new WP_REST_Request() )->get_error_data()['status'] );
		self::assertSame( 500, $this->controller->create( new WP_REST_Request( array(), '{"label":"X","default_amount_cents":0,"duration_months":1}' ) )->get_error_data()['status'] );
		self::assertSame( 500, $this->controller->update( new WP_REST_Request( array( 'id' => 1 ), '{"active":false}' ) )->get_error_data()['status'] );
	}

	public function test_audit_failure_prevents_writes(): void {
		$this->db->query( $this->db->prepare( 'DROP TABLE %i', $this->db->prefix . 'asm_audit_logs' ) );
		self::assertSame( 500, $this->controller->create( new WP_REST_Request( array(), '{"label":"X","default_amount_cents":0,"duration_months":1}' ) )->get_error_data()['status'] );
		self::assertSame( '0', $this->controller->listing( new WP_REST_Request() )->headers['X-WP-Total'] );
	}
}

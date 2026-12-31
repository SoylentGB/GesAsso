<?php
/**
 * Authorization tests with isolated WordPress user substitutes.
 *
 * @package AssoManager
 */

namespace AssoManager\Security;

final class SecurityTestUser {
	/** @var array<string, bool> */
	public array $capabilities = array();

	public function add_cap( string $capability, bool $grant ): void {
		$this->capabilities[ $capability ] = $grant;
	}
}

final class SecurityTestState {
	public static bool $manager = false;
	/** @var array<int, SecurityTestUser> */
	public static array $users = array();
}

/** @param int $user_id User ID. */
function get_userdata( int $user_id ): SecurityTestUser|false {
	return SecurityTestState::$users[ $user_id ] ?? false;
}

/**
 * @param int    $user_id User ID.
 * @param string $capability Capability.
 */
function user_can( int $user_id, string $capability ): bool {
	return SecurityTestState::$users[ $user_id ]->capabilities[ $capability ] ?? false;
}

/** @param string $capability Capability. */
function current_user_can( string $capability ): bool {
	return 'asm_manage_settings' === $capability && SecurityTestState::$manager;
}

namespace AssoManager\Tests\Security;

use AssoManager\Core\Container;
use AssoManager\Core\ServiceProvider;
use AssoManager\Documents\DocumentDownloadPolicy;
use AssoManager\Security\AuthorizationService;
use AssoManager\Security\AuthorizationServiceInterface;
use AssoManager\Security\OwnerPolicy;
use AssoManager\Security\PermissionManager;
use AssoManager\Security\SectionPolicy;
use AssoManager\Security\SecurityTestState;
use AssoManager\Security\SecurityTestUser;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class AuthorizationTest extends TestCase {
	private PermissionManager $permissions;
	private AuthorizationService $authorization;

	protected function setUp(): void {
		SecurityTestState::$users   = array( 1 => new SecurityTestUser(), 2 => new SecurityTestUser() );
		SecurityTestState::$manager = false;
		$this->permissions          = new PermissionManager();
		$this->authorization        = new AuthorizationService( $this->permissions );
	}

	public function test_capabilities_require_explicit_assignment_and_an_authorized_manager(): void {
		self::assertFalse( $this->permissions->has( 1, 'asm_view_members' ) );
		try {
			$this->permissions->set( 1, 'asm_view_members', true );
			self::fail( 'Unauthorized capability assignment succeeded.' );
		} catch ( RuntimeException $error ) {
			self::assertFalse( $this->permissions->has( 1, 'asm_view_members' ) );
		}
		SecurityTestState::$manager = true;
		$this->permissions->set( 1, 'asm_view_members', true );
		self::assertTrue( $this->authorization->can( 1, 'asm_view_members' ) );
		self::assertFalse( $this->authorization->can( 2, 'asm_view_members' ) );
		$this->permissions->set( 1, 'asm_view_members', false );
		self::assertFalse( $this->authorization->can( 1, 'asm_view_members' ) );
		self::assertFalse( $this->permissions->has( 1, 'manage_options' ) );
	}

	public function test_invalid_capability_assignment_is_rejected(): void {
		SecurityTestState::$manager = true;
		$this->expectException( InvalidArgumentException::class );
		$this->permissions->set( 1, 'manage_options', true );
	}

	public function test_event_management_is_an_explicit_core_capability(): void {
		self::assertContains( 'asm_manage_events', PermissionManager::CAPABILITIES );
		SecurityTestState::$manager = true;
		$this->permissions->set( 1, 'asm_manage_events', true );
		self::assertTrue( $this->authorization->can( 1, 'asm_manage_events' ) );
		self::assertFalse( $this->authorization->can( 2, 'asm_manage_events' ) );
	}

	public function test_document_policy_checks_owner_recipients_manager_and_availability(): void {
		$policy = new DocumentDownloadPolicy( $this->permissions );
		$resource = array( 'available' => true, 'owner_user_id' => 1, 'allowed_user_ids' => array( 2 ) );

		self::assertTrue( $policy->allows( 1, $resource ) );
		self::assertTrue( $policy->allows( 2, $resource ) );
		self::assertFalse( $policy->allows( 3, $resource ) );
		SecurityTestState::$users[3] = new SecurityTestUser();
		SecurityTestState::$manager = true;
		$this->permissions->set( 3, 'asm_manage_documents', true );
		self::assertTrue( $policy->allows( 3, $resource ) );
		$resource['available'] = false;
		self::assertFalse( $policy->allows( 3, $resource ) );
	}

	public function test_unknown_users_actions_and_unchecked_resources_are_denied(): void {
		SecurityTestState::$manager = true;
		$this->permissions->set( 1, 'asm_view_members', true );
		self::assertFalse( $this->authorization->can( 0, 'asm_view_members' ) );
		self::assertFalse( $this->authorization->can( 99, 'asm_view_members' ) );
		self::assertFalse( $this->authorization->can( 1, 'unknown' ) );
		self::assertFalse( $this->authorization->can( 1, 'asm_view_members', 123 ) );
	}

	public function test_owner_policy_requires_a_confirmed_owner_and_a_resource(): void {
		$owners = array( 10 => 1, 11 => null );
		$this->authorization->registerPolicy( 'me.view', new OwnerPolicy( static fn( mixed $resource ): ?int => $owners[ $resource ] ?? null ) );
		self::assertTrue( $this->authorization->can( 1, 'me.view', 10 ) );
		self::assertFalse( $this->authorization->can( 2, 'me.view', 10 ) );
		self::assertFalse( $this->authorization->can( 1, 'me.view', 11 ) );
		self::assertFalse( $this->authorization->can( 1, 'me.view', 12 ) );
		self::assertFalse( $this->authorization->can( 1, 'me.view' ) );
		self::assertFalse( $this->authorization->can( 99, 'me.view', 10 ) );
	}

	public function test_section_policy_requires_both_capability_and_section_access(): void {
		$sections = array( 10 => 5, 11 => 6 );
		$this->authorization->registerPolicy(
			'asm_view_members',
			new SectionPolicy(
				static fn( mixed $resource ): ?int => $sections[ $resource ] ?? null,
				static fn( int $user_id, int $section ): bool => 1 === $user_id && 5 === $section
			)
		);
		self::assertFalse( $this->authorization->can( 1, 'asm_view_members', 10 ) );
		SecurityTestState::$manager = true;
		$this->permissions->set( 1, 'asm_view_members', true );
		self::assertTrue( $this->authorization->can( 1, 'asm_view_members', 10 ) );
		self::assertFalse( $this->authorization->can( 1, 'asm_view_members', 11 ) );
		self::assertFalse( $this->authorization->can( 1, 'asm_view_members', 12 ) );
		self::assertFalse( $this->authorization->can( 1, 'asm_view_members' ) );
	}

	public function test_duplicate_policies_are_rejected(): void {
		$policy = new OwnerPolicy( static fn( mixed $resource ): ?int => null );
		$this->authorization->registerPolicy( 'me.view', $policy );
		$this->expectException( InvalidArgumentException::class );
		$this->authorization->registerPolicy( 'me.view', $policy );
	}

	public function test_unrecognized_capabilities_cannot_be_registered_as_actions(): void {
		$this->expectException( InvalidArgumentException::class );
		$this->authorization->registerPolicy( 'asm_unknown', new OwnerPolicy( static fn( mixed $resource ): ?int => 1 ) );
	}

	public function test_services_are_available_from_the_container(): void {
		$container = new Container();
		( new ServiceProvider() )->register( $container );
		self::assertTrue( $container->has( PermissionManager::class ) );
		self::assertTrue( $container->has( AuthorizationServiceInterface::class ) );
	}
}

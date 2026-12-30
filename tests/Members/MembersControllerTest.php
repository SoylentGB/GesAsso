<?php
/**
 * Member routes: default-deny permissions and public exposure.
 *
 * @package AssoManager
 */

namespace AssoManager\Tests\Members;

require_once dirname( __DIR__ ) . '/Rest/CoreControllerTest.php';

use AssoManager\Members\MembershipService;
use AssoManager\Members\PersonService;
use AssoManager\Rest\MembersController;
use AssoManager\Rest\RestTestState;
use AssoManager\Security\AuthorizationServiceInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use WP_Error;

final class MembersControllerTest extends TestCase {
	private const PUBLIC_ROUTES = array( '/public/membership-types', '/membership-applications' );

	protected function setUp(): void {
		RestTestState::$routes = array();
		RestTestState::$user   = 0;
	}

	private function register( bool $granted ): void {
		$auth = new class( $granted ) implements AuthorizationServiceInterface {
			public function __construct( private bool $granted ) {}

			public function can( int $user_id, string $action, mixed $resource = null ): bool {
				return $this->granted;
			}
		};
		$people      = ( new ReflectionClass( PersonService::class ) )->newInstanceWithoutConstructor();
		$memberships = ( new ReflectionClass( MembershipService::class ) )->newInstanceWithoutConstructor();
		( new MembersController( $people, $memberships, $auth ) )->register();
	}

	public function test_only_the_public_form_routes_are_open(): void {
		$this->register( false );
		self::assertNotEmpty( RestTestState::$routes );
		foreach ( RestTestState::$routes as $route => $definitions ) {
			foreach ( $definitions as $definition ) {
				$result = ( $definition['permission_callback'] )();
				if ( in_array( $route, self::PUBLIC_ROUTES, true ) ) {
					self::assertTrue( $result );
					continue;
				}
				self::assertInstanceOf( WP_Error::class, $result, $route );
				self::assertSame( 401, $result->get_error_data()['status'] );
			}
		}
	}

	public function test_authenticated_users_need_the_capability(): void {
		RestTestState::$user = 7;
		$this->register( false );
		foreach ( RestTestState::$routes as $route => $definitions ) {
			if ( in_array( $route, self::PUBLIC_ROUTES, true ) ) {
				continue;
			}
			$result = ( $definitions[0]['permission_callback'] )();
			self::assertInstanceOf( WP_Error::class, $result, $route );
			self::assertSame( 403, $result->get_error_data()['status'] );
		}
		RestTestState::$routes = array();
		$this->register( true );
		$routes = RestTestState::$routes;
		self::assertNotEmpty( $routes );
		foreach ( $routes as $definitions ) {
			self::assertTrue( ( $definitions[0]['permission_callback'] )() );
		}
	}
}

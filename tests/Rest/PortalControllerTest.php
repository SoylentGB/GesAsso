<?php
/**
 * Personal space REST permission tests.
 *
 * @package AssoManager
 */

namespace AssoManager\Tests\Rest;

require_once __DIR__ . '/CoreControllerTest.php';

use AssoManager\Members\AccountLinkService;
use AssoManager\Members\PortalService;
use AssoManager\Rest\PortalController;
use AssoManager\Rest\RestTestState;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

final class PortalControllerTest extends TestCase {
	public function test_due_detail_route_requires_authentication(): void {
		RestTestState::$routes = array();
		$portal = ( new ReflectionClass( PortalService::class ) )->newInstanceWithoutConstructor();
		$links  = ( new ReflectionClass( AccountLinkService::class ) )->newInstanceWithoutConstructor();
		( new PortalController( $portal, $links ) )->register();

		$route = RestTestState::$routes['/me/dues/(?P<id>\d+)'][0];
		self::assertSame( 'GET', $route['methods'] );
		self::assertSame( 1, $route['args']['id']['minimum'] );
		self::assertSame( 'due', $route['callback'][1] );
		RestTestState::$user = 0;
		self::assertSame( 401, ( $route['permission_callback'] )()->get_error_data()['status'] );
		RestTestState::$user = 7;
		self::assertTrue( ( $route['permission_callback'] )() );
	}
}

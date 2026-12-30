<?php
/**
 * Finance REST route registration and authentication.
 *
 * @package AssoManager
 */

namespace AssoManager\Tests\Rest;

require_once __DIR__ . '/CoreControllerTest.php';

use AssoManager\Finance\FinanceService;
use AssoManager\Rest\FinanceController;
use AssoManager\Rest\RestTestState;
use PHPUnit\Framework\TestCase;
use WP_REST_Request;
use WP_REST_Response;

final class FinanceControllerTest extends TestCase {
	public function test_finance_routes_require_authentication_and_cover_accounts_and_movements(): void {
		RestTestState::$user   = 7;
		RestTestState::$routes = array();
		$service               = ( new \ReflectionClass( FinanceService::class ) )->newInstanceWithoutConstructor();
		$controller            = new FinanceController( $service );
		$controller->register();

		self::assertArrayHasKey( '/finance/accounts', RestTestState::$routes );
		self::assertArrayHasKey( '/finance/accounts/(?P<id>[1-9][0-9]*)', RestTestState::$routes );
		self::assertArrayHasKey( '/finance/transactions', RestTestState::$routes );
		self::assertArrayHasKey( '/finance/annual-summary', RestTestState::$routes );
		self::assertArrayHasKey( '/finance/annual-export', RestTestState::$routes );
		foreach ( RestTestState::$routes as $registrations ) {
			foreach ( $registrations as $route_registration ) {
				$endpoints = isset( $route_registration['permission_callback'] )
					? array( $route_registration )
					: $route_registration;
				foreach ( $endpoints as $registration ) {
					$permission = $registration['permission_callback'];
					self::assertTrue( $permission() );
					RestTestState::$user = 0;
					self::assertSame( 401, $permission()->get_error_data()['status'] );
					RestTestState::$user = 7;
				}
			}
		}
	}

	public function test_annual_export_is_served_as_raw_csv_only_for_its_route(): void {
		$service    = ( new \ReflectionClass( FinanceService::class ) )->newInstanceWithoutConstructor();
		$controller = new FinanceController( $service );
		$request    = new WP_REST_Request( array(), '', '/assomanager/v1/finance/annual-export' );
		$response   = new WP_REST_Response( "date,amount\n2024-01-01,100\n" );
		ob_start();
		$served = $controller->serveAnnualExport( false, $response, $request );
		$output = ob_get_clean();

		self::assertTrue( $served );
		self::assertSame( "date,amount\n2024-01-01,100\n", $output );
		self::assertFalse( $controller->serveAnnualExport( false, $response, new WP_REST_Request() ) );
	}
}

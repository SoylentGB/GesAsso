<?php
/**
 * Payment REST permission tests.
 *
 * @package AssoManager
 */

namespace AssoManager\Tests\Rest;

require_once __DIR__ . '/CoreControllerTest.php';

use AssoManager\Members\PaymentService;
use AssoManager\Rest\PaymentsController;
use AssoManager\Rest\RestTestState;
use AssoManager\Security\AuthorizationServiceInterface;
use PHPUnit\Framework\TestCase;

final class PaymentsControllerTest extends TestCase {
	private PaymentsController $controller;

	protected function setUp(): void {
		RestTestState::$user         = 7;
		RestTestState::$admin        = false;
		RestTestState::$capabilities = array();
		RestTestState::$routes       = array();
		$authorization               = $this->createMock( AuthorizationServiceInterface::class );
		$authorization->method( 'can' )->willReturn( false );
		$payments = ( new \ReflectionClass( PaymentService::class ) )->newInstanceWithoutConstructor();
		self::assertInstanceOf( PaymentService::class, $payments );
		$this->controller = new PaymentsController( $payments, $authorization );
	}

	public function test_receipt_route_allows_authenticated_users_for_service_level_ownership_checks(): void {
		$this->controller->register();
		$receipt_permission = RestTestState::$routes['/payments/(?P<id>\d+)/receipt'][0]['permission_callback'];
		$payment_permission = RestTestState::$routes['/dues/(?P<id>\d+)/payments'][0]['permission_callback'];

		self::assertTrue( $receipt_permission() );
		self::assertSame( 403, $payment_permission()->get_error_data()['status'] );

		RestTestState::$user = 0;
		self::assertSame( 401, $receipt_permission()->get_error_data()['status'] );
	}
}

<?php
/**
 * Public Core API contract.
 *
 * @package AssoManager
 */

namespace AssoManager\Tests\Core;

use AssoManager\Core\Contracts\VerifiedPaymentRecorderInterface;
use AssoManager\Core\CoreApi;
use AssoManager\Events\EventDispatcherInterface;
use AssoManager\Tasks\TaskSchedulerInterface;
use PHPUnit\Framework\TestCase;

final class CoreApiTest extends TestCase {
	public function test_api_exposes_a_public_version_and_stable_service_contracts(): void {
		$events   = $this->createMock( EventDispatcherInterface::class );
		$payments = $this->createMock( VerifiedPaymentRecorderInterface::class );
		$tasks    = $this->createMock( TaskSchedulerInterface::class );
		$api      = new CoreApi( $events, $payments, $tasks );

		self::assertSame( CoreApi::VERSION, $api->version() );
		self::assertSame( $events, $api->events() );
		self::assertSame( $payments, $api->payments() );
		self::assertSame( $tasks, $api->tasks() );
	}
}

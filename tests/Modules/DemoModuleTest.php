<?php
/**
 * Demonstration module and Premium compatibility tests.
 *
 * @package AssoManager
 */

namespace AssoManager\Modules\Demo;

use AssoManager\Events\Event;

final class DemoModuleTestState {
	public static bool $allowed = false;

	/** @var array<string, mixed>|null */
	public static ?array $route = null;

	/** @var array<string, list<callable>> */
	public static array $hooks = array();

	public static mixed $event = null;
}

/** Capture module hook registration without booting WordPress. */
function add_action( string $hook, callable $callback ): bool {
	DemoModuleTestState::$hooks[ $hook ][] = $callback;
	return true;
}

/** Stub WordPress permission checks for this controller test. */
function current_user_can( string $capability ): bool {
	\AssoManager\Tests\Modules\DemoModuleTest::assertSame( 'asm_manage_settings', $capability );
	return DemoModuleTestState::$allowed;
}

/** Capture route registration without booting WordPress. */
function register_rest_route( string $namespace, string $route, array $args ): bool {
	DemoModuleTestState::$route = array(
		'namespace' => $namespace,
		'route'     => $route,
		'args'      => $args,
	);
	return true;
}

/** Capture the demonstration's emitted Core event. */
function do_action( string $hook, mixed ...$args ): void {
	\AssoManager\Tests\Modules\DemoModuleTest::assertSame( 'assomanager_demo_pinged', $hook );
	DemoModuleTestState::$event = $args[0];
}

namespace AssoManager\Tests\Modules;

use AssoManager\Core\Contracts\FeatureManagerInterface;
use AssoManager\Events\Event;
use AssoManager\Modules\Demo\DemoController;
use AssoManager\Modules\Demo\DemoModuleTestState;
use AssoManager\Modules\Demo\DemoService;
use AssoManager\Modules\ModuleRegistry;
use PHPUnit\Framework\TestCase;

final class DemoModuleTest extends TestCase {
	protected function setUp(): void {
		DemoModuleTestState::$allowed = false;
		DemoModuleTestState::$route   = null;
		DemoModuleTestState::$hooks   = array();
		DemoModuleTestState::$event   = null;
	}

	public function test_manifest_discovery_and_route_configuration(): void {
		$registry = new ModuleRegistry();
		$registry->discover( dirname( __DIR__, 2 ) . '/assomanager/modules', '0.1.0' );

		self::assertSame( 'demo', $registry->getManifest( 'demo' )->getId() );
		self::assertFalse( $registry->getManifest( 'demo' )->isDefaultEnabled() );
		self::assertSame( array( 'asm_manage_settings' ), $registry->getManifest( 'demo' )->toArray()['capabilities'] );

		$registry->getModule( 'demo' )->register();
		self::assertCount( 1, DemoModuleTestState::$hooks['rest_api_init'] );
		( DemoModuleTestState::$hooks['rest_api_init'][0] )();

		$route = DemoModuleTestState::$route;
		self::assertNotNull( $route );
		self::assertSame( 'assomanager/v1', $route['namespace'] );
		self::assertSame( '/demo', $route['route'] );
		self::assertSame( 'GET', $route['args']['methods'] );
		$permission = $route['args']['permission_callback'];
		self::assertIsCallable( $permission );
		self::assertFalse( call_user_func( $permission ) );
		DemoModuleTestState::$allowed = true;
		self::assertTrue( call_user_func( $permission ) );
	}

	public function test_demo_status_emits_a_versioned_core_event(): void {
		$controller = new DemoController( new DemoService() );

		self::assertSame(
			array(
				'module'  => 'demo',
				'message' => 'AssoManager demo module is available.',
			),
			$controller->status()
		);
		$event = DemoModuleTestState::$event;
		self::assertInstanceOf( Event::class, $event );
		self::assertSame( 'demo.pinged', $event->getName() );
		self::assertSame( 1, $event->getVersion() );
	}

	public function test_premium_can_implement_the_public_core_contract(): void {
		$premium = new class() implements FeatureManagerInterface {
			/** {@inheritDoc} */
			public function isAvailable( string $feature ): bool {
				return 'premium.reports' === $feature;
			}
		};

		self::assertTrue( $premium->isAvailable( 'premium.reports' ) );
		self::assertFalse( $premium->isAvailable( 'premium.automation' ) );
	}
}

<?php
/**
 * Core REST controller tests.
 *
 * @package AssoManager
 */

namespace {
	if ( ! class_exists( 'WP_Error' ) ) {
		class WP_Error {
			public function __construct( private string $code, private string $message, private array $data ) {}
			public function get_error_code(): string { return $this->code; }
			public function get_error_data(): array { return $this->data; }
		}
	}
	if ( ! class_exists( 'WP_REST_Request' ) ) {
		class WP_REST_Request implements \ArrayAccess {
			public function __construct( private array $params = array(), private string $body = '', private string $route = '' ) {}
			public function offsetExists( mixed $offset ): bool { return isset( $this->params[ $offset ] ); }
			public function offsetGet( mixed $offset ): mixed { return $this->params[ $offset ] ?? null; }
			public function offsetSet( mixed $offset, mixed $value ): void { $this->params[ $offset ] = $value; }
			public function offsetUnset( mixed $offset ): void { unset( $this->params[ $offset ] ); }
			public function get_body(): string { return $this->body; }
			public function get_url_params(): array { return $this->params; }
			public function get_route(): string { return $this->route; }
		}
		class WP_REST_Response {
			public array $headers = array();
			public function __construct( public mixed $data, public int $status = 200 ) {}
			public function header( string $name, string $value ): void { $this->headers[ $name ] = $value; }
			public function set_status( int $status ): void { $this->status = $status; }
			public function get_data(): mixed { return $this->data; }
		}
	}
}

namespace AssoManager\Rest {
	final class RestTestState {
		public static int $user = 0;
		public static bool $admin = false;
		public static array $capabilities = array();
		public static array $routes = array();
	}

	function get_current_user_id(): int { return RestTestState::$user; }
	function current_user_can( string $capability ): bool { return ( RestTestState::$admin && 'asm_manage_settings' === $capability ) || in_array( $capability, RestTestState::$capabilities, true ); }
	function wp_get_current_user(): object { return (object) array( 'ID' => RestTestState::$user, 'display_name' => 'Member' ); }
	function register_rest_route( string $namespace, string $route, array $args ): void { RestTestState::$routes[ $route ][] = $args; }
}

namespace AssoManager\Modules {
	function current_user_can( string $capability ): bool { return \AssoManager\Rest\RestTestState::$admin && 'asm_manage_settings' === $capability; }
}

namespace AssoManager\Tests\Rest {
	require_once dirname( __DIR__ ) . '/Settings/SettingsManagerTest.php';
	require_once dirname( __DIR__ ) . '/Events/ModuleEventsTest.php';

	use AssoManager\Modules\MemoryModuleStateStore;
	use AssoManager\Modules\ModuleAdministration;
	use AssoManager\Modules\ModuleManager;
	use AssoManager\Modules\ModuleRegistry;
	use AssoManager\Rest\CoreController;
	use AssoManager\Rest\RestTestState;
	use AssoManager\Security\AuthorizationServiceInterface;
	use AssoManager\Settings\SettingsManager;
	use AssoManager\Settings\SettingsRepository;
	use AssoManager\Settings\SettingsTestState;
	use AssoManager\Settings\SettingsValidator;
	use PHPUnit\Framework\TestCase;
	use RuntimeException;
	use WP_Error;
	use WP_REST_Request;

	final class CoreControllerTest extends TestCase {
		private CoreController $controller;
		private ModuleAdministration $modules;
		private MemoryModuleStateStore $states;

		protected function setUp(): void {
			RestTestState::$user = 7;
			RestTestState::$admin = true;
			RestTestState::$capabilities = array();
			RestTestState::$routes = array();
			SettingsTestState::$allowed = true;
			SettingsTestState::$options = array();
			SettingsTestState::$fail_write = false;
			$registry = new ModuleRegistry();
			$registry->discover( dirname( __DIR__ ) . '/Events/Fixtures', '0.1.0' );
			$this->states = new MemoryModuleStateStore();
			$this->modules = new ModuleAdministration( $registry, new ModuleManager( $registry, $this->states ) );
			$authorization = $this->createMock( AuthorizationServiceInterface::class );
			$authorization->method( 'can' )->willReturnCallback( static fn( int $user, string $capability ): bool => 7 === $user && 'asm_view_members' === $capability );
			$settings = new SettingsManager( new SettingsRepository(), new SettingsValidator() );
			$settings->registerSecret( 'global', 'api.key', 'ASM_TEST_MISSING_SECRET' );
			$this->controller = new CoreController( $this->modules, $settings, $authorization );
		}

		public function test_routes_have_permissions_and_schemas(): void {
			$this->controller->register();
			self::assertCount( 8, RestTestState::$routes );
			foreach ( RestTestState::$routes as $registrations ) {
				foreach ( $registrations as $registration ) {
					self::assertIsCallable( $registration[0]['permission_callback'] );
					self::assertSame( 'object', $registration['schema']()['type'] );
				}
			}
			$schema = RestTestState::$routes['/settings'][0]['schema']();
			self::assertFalse( $schema['additionalProperties'] );
			self::assertArrayHasKey( 'association.name', $schema['properties'] );
			self::assertArrayNotHasKey( 'api.key', $schema['properties'] );
			self::assertSame( 'string', RestTestState::$routes['/settings'][1][0]['args']['association.name']['type'] );
		}

		public function test_authentication_and_capability_are_checked_again_in_handlers_and_service(): void {
			RestTestState::$user = 0;
			self::assertSame( 401, $this->controller->me()->get_error_data()['status'] );
			self::assertSame( 401, $this->controller->getSettings()->get_error_data()['status'] );
			RestTestState::$user = 7;
			RestTestState::$admin = false;
			self::assertSame( 403, $this->controller->activateModule( new WP_REST_Request( array( 'id' => 'example' ) ) )->get_error_data()['status'] );
			self::assertNull( $this->states->get( 'example' ) );
			$this->expectException( RuntimeException::class );
			$this->modules->change( 'example', true );
		}

		public function test_module_lifecycle_missing_module_and_pagination(): void {
			$request = new WP_REST_Request( array( 'id' => 'example' ) );
			self::assertTrue( $this->controller->activateModule( $request )['enabled'] );
			self::assertFalse( $this->controller->deactivateModule( $request )['enabled'] );
			$missing = $this->controller->getModule( new WP_REST_Request( array( 'id' => 'missing' ) ) );
			self::assertSame( 404, $missing->get_error_data()['status'] );
			$list = $this->controller->listModules( new WP_REST_Request( array( 'page' => 1, 'per_page' => 10 ) ) );
			self::assertSame( '1', $list->headers['X-WP-Total'] );
			self::assertCount( 1, $list->data );
			self::assertArrayNotHasKey( 'class', $list->data[0] );
		}

		public function test_fundamental_module_conflict_is_reported_without_disabling_it(): void {
			$registry = new ModuleRegistry();
			$registry->discover( dirname( __DIR__ ) . '/Events/Fixtures', '0.1.0' );
			$modules = new ModuleAdministration( $registry, new ModuleManager( $registry, $this->states, array( 'example' ) ) );
			$controller = new CoreController(
				$modules,
				new SettingsManager( new SettingsRepository(), new SettingsValidator() ),
				$this->createMock( AuthorizationServiceInterface::class )
			);
			$error = $controller->deactivateModule( new WP_REST_Request( array( 'id' => 'example' ) ) );
			self::assertSame( 409, $error->get_error_data()['status'] );
			self::assertTrue( $modules->describe( 'example' )['enabled'] );
		}

		public function test_settings_validation_precedes_all_writes_and_secrets_are_excluded(): void {
			$invalid = $this->controller->updateSettings( new WP_REST_Request( array(), '{"association.name":"Test","unknown":"x"}' ) );
			self::assertSame( 400, $invalid->get_error_data()['status'] );
			self::assertSame( array(), SettingsTestState::$options );
			$invalid = $this->controller->updateSettings( new WP_REST_Request( array(), '{"memberships.default_duration":"12"}' ) );
			self::assertSame( 400, $invalid->get_error_data()['status'] );
			self::assertSame( 400, $this->controller->updateSettings( new WP_REST_Request( array(), '{"association.name":null}' ) )->get_error_data()['status'] );
			self::assertSame( 400, $this->controller->updateSettings( new WP_REST_Request( array(), '{"api.key":"value"}' ) )->get_error_data()['status'] );
			self::assertSame( 400, $this->controller->updateSettings( new WP_REST_Request( array(), '[]' ) )->get_error_data()['status'] );
			$updated = $this->controller->updateSettings( new WP_REST_Request( array(), '{"association.name":"Test"}' ) );
			self::assertSame( 'Test', $updated['association.name'] );
			self::assertArrayNotHasKey( 'api.key', $updated );
			self::assertSame( $updated, $this->controller->getSettings() );
		}

		public function test_installation_cannot_complete_without_name_and_email(): void {
			$request = new WP_REST_Request( array(), '{"installation.completed":true}' );
			self::assertSame( 400, $this->controller->updateSettings( $request )->get_error_data()['status'] );
			self::assertSame( array(), SettingsTestState::$options );
			$request = new WP_REST_Request( array(), '{"association.name":"Test","installation.completed":true}' );
			self::assertSame( 400, $this->controller->updateSettings( $request )->get_error_data()['status'] );
			$request = new WP_REST_Request( array(), '{"association.name":"Test","association.email":"contact@example.org","installation.completed":true}' );
			self::assertTrue( $this->controller->updateSettings( $request )['installation.completed'] );
		}

		public function test_fiscal_year_start_must_be_a_real_day(): void {
			self::assertSame( 400, $this->controller->updateSettings( new WP_REST_Request( array(), '{"general.fiscal_year_start":"02-30"}' ) )->get_error_data()['status'] );
			self::assertSame( '02-29', $this->controller->updateSettings( new WP_REST_Request( array(), '{"general.fiscal_year_start":"02-29"}' ) )['general.fiscal_year_start'] );
		}

		public function test_current_user_and_effective_permissions(): void {
			self::assertSame( array( 'id' => 7, 'display_name' => 'Member' ), $this->controller->me() );
			$permissions = $this->controller->permissions()['permissions'];
			self::assertTrue( $permissions['asm_view_members'] );
			self::assertFalse( $permissions['asm_manage_settings'] );
		}
	}
}

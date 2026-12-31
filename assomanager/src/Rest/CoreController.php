<?php
/**
 * Core REST routes.
 *
 * @package AssoManager
 */

namespace AssoManager\Rest;

use AssoManager\Core\CoreApi;
use AssoManager\Core\ServiceProvider;
use AssoManager\Modules\ModuleAdministration;
use AssoManager\Security\AuthorizationServiceInterface;
use AssoManager\Security\PermissionManager;
use AssoManager\Settings\SettingsManager;
use InvalidArgumentException;
use RuntimeException;
use Throwable;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

final class CoreController {
	private const REST_NAMESPACE = 'assomanager/v1';

	public function __construct(
		private ModuleAdministration $modules,
		private SettingsManager $settings,
		private AuthorizationServiceInterface $authorization
	) {}

	/** Register the Core routes on rest_api_init. */
	public function register(): void {
		$admin = array( $this, 'adminPermission' );
		$user  = array( $this, 'userPermission' );
		$this->route( '/system/status', 'GET', 'status', $admin, $this->objectSchema( array(
			'version'        => array( 'type' => 'string' ),
			'schema_version' => array( 'type' => 'string' ),
		) ) );
		$this->route(
			'/modules',
			'GET',
			'listModules',
			$admin,
			$this->moduleSchema(),
			array(
				'page'     => array( 'type' => 'integer', 'default' => 1, 'minimum' => 1 ),
				'per_page' => array( 'type' => 'integer', 'default' => 10, 'minimum' => 1, 'maximum' => 100 ),
			)
		);
		$id = '/modules/(?P<id>[a-z0-9]+(?:-[a-z0-9]+)*)';
		$this->route( $id, 'GET', 'getModule', $admin, $this->moduleSchema() );
		$this->route( $id . '/activate', 'POST', 'activateModule', $admin, $this->moduleSchema() );
		$this->route( $id . '/deactivate', 'POST', 'deactivateModule', $admin, $this->moduleSchema() );
		$settings_schema                         = $this->objectSchema( $this->settings->schema( 'global' ) );
		$settings_schema['additionalProperties'] = false;
		$settings_args                           = array();
		foreach ( $settings_schema['properties'] as $key => $property ) {
			$settings_args[ $key ] = array( 'type' => $property['type'][0] );
		}
		$this->route( '/settings', 'GET', 'getSettings', $admin, $settings_schema );
		$this->route( '/settings', 'PATCH', 'updateSettings', $admin, $settings_schema, $settings_args );
		$this->route( '/me', 'GET', 'me', $user, $this->objectSchema( array(
			'id'           => array( 'type' => 'integer' ),
			'display_name' => array( 'type' => 'string' ),
		) ) );
		$this->route( '/me/permissions', 'GET', 'permissions', $user, $this->objectSchema( array(
			'permissions' => array( 'type' => 'object', 'additionalProperties' => array( 'type' => 'boolean' ) ),
		) ) );
	}

	private function route( string $path, string $method, string $callback, array $permission, array $schema, array $args = array() ): void {
		register_rest_route(
			self::REST_NAMESPACE,
			$path,
			array(
				array(
					'methods'             => $method,
					'callback'            => array( $this, $callback ),
					'permission_callback' => $permission,
					'args'                => $args,
				),
				'schema' => static fn() => $schema,
			)
		);
	}

	public function userPermission(): bool|WP_Error {
		return get_current_user_id() > 0 ? true : $this->error( 'rest_not_logged_in', 'Authentication required.', 401 );
	}

	public function adminPermission(): bool|WP_Error {
		$user = $this->userPermission();
		if ( true !== $user ) {
			return $user;
		}
		return current_user_can( 'asm_manage_settings' ) ? true : $this->error( 'rest_forbidden', 'Insufficient permissions.', 403 );
	}

	public function status(): array|WP_Error {
		if ( true !== ( $allowed = $this->adminPermission() ) ) {
			return $allowed;
		}
		return array( 'version' => CoreApi::VERSION, 'schema_version' => ServiceProvider::SCHEMA_VERSION );
	}

	public function listModules( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		if ( true !== ( $allowed = $this->adminPermission() ) ) {
			return $allowed;
		}
		try {
			$modules  = $this->modules->all();
			$page     = (int) $request['page'];
			$per_page = (int) $request['per_page'];
			$total    = count( $modules );
			$response = new WP_REST_Response( array_slice( $modules, ( $page - 1 ) * $per_page, $per_page ) );
			$response->header( 'X-WP-Total', (string) $total );
			$response->header( 'X-WP-TotalPages', (string) (int) ceil( $total / $per_page ) );
			return $response;
		} catch ( Throwable $error ) {
			return $this->error( 'asm_error', 'Unable to retrieve modules.', 500 );
		}
	}

	public function getModule( WP_REST_Request $request ): array|WP_Error {
		return $this->moduleOperation( (string) $request->get_url_params()['id'], null );
	}

	public function activateModule( WP_REST_Request $request ): array|WP_Error {
		return $this->moduleOperation( (string) $request->get_url_params()['id'], true );
	}

	public function deactivateModule( WP_REST_Request $request ): array|WP_Error {
		return $this->moduleOperation( (string) $request->get_url_params()['id'], false );
	}

	private function moduleOperation( string $id, ?bool $enabled ): array|WP_Error {
		if ( true !== ( $allowed = $this->adminPermission() ) ) {
			return $allowed;
		}
		try {
			return null === $enabled ? $this->modules->describe( $id ) : $this->modules->change( $id, $enabled );
		} catch ( InvalidArgumentException $error ) {
			return $this->error( 'asm_module_not_found', 'Module not found.', 404 );
		} catch ( RuntimeException $error ) {
			$message = $error->getMessage();
			if ( preg_match( '/^(Cannot disable fundamental module:|Module .* is required by |Circular module dependency:|Missing module dependency |Disabled module dependency )/', $message ) ) {
				return $this->error( 'asm_module_conflict', 'Module dependencies prevent this operation.', 409 );
			}
			return $this->error( 'asm_error', 'Unable to update module.', 500 );
		} catch ( Throwable $error ) {
			return $this->error( 'asm_error', 'Unable to update module.', 500 );
		}
	}

	public function getSettings(): array|WP_Error {
		if ( true !== ( $allowed = $this->adminPermission() ) ) {
			return $allowed;
		}
		try {
			return $this->settings->getAll( 'global' );
		} catch ( Throwable $error ) {
			return $this->error( 'asm_error', 'Unable to retrieve settings.', 500 );
		}
	}

	public function updateSettings( WP_REST_Request $request ): array|WP_Error {
		if ( true !== ( $allowed = $this->adminPermission() ) ) {
			return $allowed;
		}
		$body = json_decode( $request->get_body() );
		if ( ! is_object( $body ) ) {
			return $this->error( 'asm_invalid_settings', 'Expected a JSON object.', 400 );
		}
		try {
			$changes = get_object_vars( $body );
			if ( true === ( $changes['installation.completed'] ?? null ) ) {
				$merged = array_merge( $this->settings->getAll( 'global' ), $changes );
				foreach ( array( 'association.name', 'association.email' ) as $required ) {
					if ( ! is_string( $merged[ $required ] ?? null ) || '' === trim( $merged[ $required ] ) ) {
						return $this->error( 'asm_invalid_settings', 'Association name and email are required to complete the installation.', 400 );
					}
				}
			}
			$this->settings->setAll( 'global', $changes );
			return $this->settings->getAll( 'global' );
		} catch ( InvalidArgumentException $error ) {
			return $this->error( 'asm_invalid_settings', 'Invalid or unknown setting.', 400 );
		} catch ( Throwable $error ) {
			return $this->error( 'asm_error', 'Unable to update settings.', 500 );
		}
	}

	public function me(): array|WP_Error {
		if ( true !== ( $allowed = $this->userPermission() ) ) {
			return $allowed;
		}
		$user = wp_get_current_user();
		return array( 'id' => $user->ID, 'display_name' => $user->display_name );
	}

	public function permissions(): array|WP_Error {
		if ( true !== ( $allowed = $this->userPermission() ) ) {
			return $allowed;
		}
		$permissions = array();
		foreach ( PermissionManager::CAPABILITIES as $capability ) {
			$permissions[ $capability ] = $this->authorization->can( get_current_user_id(), $capability );
		}
		return array( 'permissions' => $permissions );
	}

	private function error( string $code, string $message, int $status ): WP_Error {
		return new WP_Error( $code, $message, array( 'status' => $status ) );
	}

	private function objectSchema( array $properties = array() ): array {
		return array( '$schema' => 'http://json-schema.org/draft-04/schema#', 'type' => 'object', 'properties' => $properties );
	}

	private function moduleSchema(): array {
		return $this->objectSchema( array(
			'id'              => array( 'type' => 'string' ),
			'name'            => array( 'type' => 'string' ),
			'description'     => array( 'type' => 'string' ),
			'version'         => array( 'type' => 'string' ),
			'required_core'   => array( 'type' => 'string' ),
			'dependencies'    => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
			'edition'         => array( 'type' => 'string' ),
			'default_enabled' => array( 'type' => 'boolean' ),
			'enabled'         => array( 'type' => 'boolean' ),
		) );
	}
}

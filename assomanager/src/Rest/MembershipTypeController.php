<?php
/**
 * Membership type REST routes.
 *
 * @package AssoManager
 */

namespace AssoManager\Rest;

use AssoManager\Memberships\MembershipTypeService;
use InvalidArgumentException;
use RuntimeException;
use Throwable;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

final class MembershipTypeController {
	private const REST_NAMESPACE = 'assomanager/v1';

	/** @param MembershipTypeService $types Authorized type service. */
	public function __construct( private MembershipTypeService $types ) {
	}

	/** Register the routes on rest_api_init. */
	public function register(): void {
		$schema = array(
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'type'       => 'object',
			'properties' => array(
				'id'                   => array( 'type' => 'integer' ),
				'label'                => array( 'type' => 'string' ),
				'default_amount_cents' => array( 'type' => 'integer' ),
				'duration_months'      => array( 'type' => 'integer' ),
				'active'               => array( 'type' => 'boolean' ),
			),
		);
		$args   = array(
			'label'                => array( 'type' => 'string' ),
			'default_amount_cents' => array( 'type' => 'integer' ),
			'duration_months'      => array( 'type' => 'integer' ),
			'active'               => array( 'type' => 'boolean' ),
		);
		register_rest_route(
			self::REST_NAMESPACE,
			'/membership-types',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'index' ),
					'permission_callback' => array( $this, 'permission' ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'create' ),
					'permission_callback' => array( $this, 'permission' ),
					'args'                => $args,
				),
				'schema' => static fn() => $schema,
			)
		);
		register_rest_route(
			self::REST_NAMESPACE,
			'/membership-types/(?P<id>[1-9][0-9]*)',
			array(
				array(
					'methods'             => 'PATCH',
					'callback'            => array( $this, 'update' ),
					'permission_callback' => array( $this, 'permission' ),
					'args'                => $args,
				),
				'schema' => static fn() => $schema,
			)
		);
	}

	/** Require an authenticated user; the service rechecks the exact capability. */
	public function permission(): bool|WP_Error {
		return get_current_user_id() > 0 ? true : new WP_Error( 'rest_not_logged_in', 'Authentication required.', array( 'status' => 401 ) );
	}

	/** List membership types. */
	public function index(): array|WP_Error {
		return $this->run( fn() => $this->types->all() );
	}

	/**
	 * Create a membership type.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function create( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$body = $this->body( $request );
		if ( $body instanceof WP_Error ) {
			return $body;
		}
		$result = $this->run( fn() => $this->types->create( $body ) );
		return $result instanceof WP_Error ? $result : new WP_REST_Response( $result, 201 );
	}

	/**
	 * Update a membership type.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function update( WP_REST_Request $request ): array|WP_Error {
		$body = $this->body( $request );
		if ( $body instanceof WP_Error ) {
			return $body;
		}
		return $this->run( fn() => $this->types->update( (int) $request->get_url_params()['id'], $body ) );
	}

	/**
	 * Decode a JSON object body.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array<string, mixed>|WP_Error
	 */
	private function body( WP_REST_Request $request ): array|WP_Error {
		$body = json_decode( $request->get_body() );
		return is_object( $body ) ? get_object_vars( $body ) : new WP_Error( 'asm_invalid_membership_type', 'Expected a JSON object.', array( 'status' => 400 ) );
	}

	/**
	 * Translate service failures into stable REST errors.
	 *
	 * @param callable $operation Service operation.
	 */
	private function run( callable $operation ): mixed {
		try {
			return $operation();
		} catch ( InvalidArgumentException $error ) {
			return 'Membership type not found.' === $error->getMessage()
				? new WP_Error( 'asm_membership_type_not_found', 'Membership type not found.', array( 'status' => 404 ) )
				: new WP_Error( 'asm_invalid_membership_type', 'Invalid membership type.', array( 'status' => 400 ) );
		} catch ( RuntimeException $error ) {
			if ( 'Not authorized to manage membership types.' === $error->getMessage() ) {
				return new WP_Error( 'rest_forbidden', 'Insufficient permissions.', array( 'status' => 403 ) );
			}
			return new WP_Error( 'asm_error', 'Unable to process membership types.', array( 'status' => 500 ) );
		} catch ( Throwable $error ) {
			return new WP_Error( 'asm_error', 'Unable to process membership types.', array( 'status' => 500 ) );
		}
	}
}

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
		$pagination = array(
			'page'     => array( 'type' => 'integer', 'default' => 1, 'minimum' => 1 ),
			'per_page' => array( 'type' => 'integer', 'default' => 10, 'minimum' => 1, 'maximum' => 100 ),
		);
		$schema = array(
			'$schema'              => 'http://json-schema.org/draft-04/schema#',
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => array(
				'id'                   => array( 'type' => 'integer', 'readonly' => true ),
				'label'                => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 191 ),
				'default_amount_cents' => array( 'type' => 'integer', 'minimum' => 0, 'maximum' => MembershipTypeService::MAX_AMOUNT_CENTS ),
				'duration_months'      => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => MembershipTypeService::MAX_DURATION_MONTHS ),
				'active'               => array( 'type' => 'boolean' ),
			),
		);
		$args = array(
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
					'callback'            => array( $this, 'listing' ),
					'permission_callback' => array( $this, 'permission' ),
					'args'                => $pagination,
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
		$public_schema = $schema;
		unset( $public_schema['properties']['active'] );
		register_rest_route(
			self::REST_NAMESPACE,
			'/public/membership-types',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'publicListing' ),
					'permission_callback' => '__return_true',
					'args'                => $pagination,
				),
				'schema' => static fn() => $public_schema,
			)
		);
	}

	/** Require an authenticated user; the service enforces the required capability. */
	public function permission(): bool|WP_Error {
		return get_current_user_id() > 0
			? true
			: new WP_Error( 'rest_not_logged_in', 'Authentication required.', array( 'status' => 401 ) );
	}

	/** List membership types for authorized users. */
	public function listing( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		if ( true !== ( $allowed = $this->permission() ) ) {
			return $allowed;
		}
		return $this->run( fn() => $this->paginated( $this->types->all(), $request, false ) );
	}

	/** List active membership types without authentication. */
	public function publicListing( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->run( fn() => $this->paginated( $this->types->active(), $request, true ) );
	}

	/**
	 * Create a membership type.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function create( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		if ( true !== ( $allowed = $this->permission() ) ) {
			return $allowed;
		}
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
		if ( true !== ( $allowed = $this->permission() ) ) {
			return $allowed;
		}
		$body = $this->body( $request );
		if ( $body instanceof WP_Error ) {
			return $body;
		}
		return $this->run( fn() => $this->types->update( (int) $request->get_url_params()['id'], $body ) );
	}

	/**
	 * Paginate membership types and set the standard REST collection headers.
	 *
	 * @param list<array{id: int, label: string, default_amount_cents: int, duration_months: int, active: bool}> $types Types.
	 * @param WP_REST_Request                                                                                   $request Request.
	 * @param bool                                                                                              $public Public response omits activation state.
	 */
	private function paginated( array $types, WP_REST_Request $request, bool $public ): WP_REST_Response|WP_Error {
		$page     = (int) ( $request['page'] ?? 1 );
		$per_page = (int) ( $request['per_page'] ?? 10 );
		if ( $page < 1 || $per_page < 1 || $per_page > 100 || $page > intdiv( PHP_INT_MAX, $per_page ) ) {
			return new WP_Error( 'asm_invalid_pagination', 'Invalid pagination.', array( 'status' => 400 ) );
		}
		$total = count( $types );
		$types = array_slice( $types, ( $page - 1 ) * $per_page, $per_page );
		if ( $public ) {
			$types = array_map(
				static fn( array $type ): array => array(
					'id'                   => $type['id'],
					'label'                => $type['label'],
					'default_amount_cents' => $type['default_amount_cents'],
					'duration_months'      => $type['duration_months'],
				),
				$types
			);
		}
		$response = new WP_REST_Response( $types );
		$response->header( 'X-WP-Total', (string) $total );
		$response->header( 'X-WP-TotalPages', (string) (int) ceil( $total / $per_page ) );
		return $response;
	}

	/**
	 * Decode a JSON object body.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array<string, mixed>|WP_Error
	 */
	private function body( WP_REST_Request $request ): array|WP_Error {
		$body = json_decode( $request->get_body() );
		return is_object( $body )
			? get_object_vars( $body )
			: new WP_Error( 'asm_invalid_membership_type', 'Expected a JSON object.', array( 'status' => 400 ) );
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

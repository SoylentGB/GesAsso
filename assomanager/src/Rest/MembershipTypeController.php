<?php
/**
<<<<<<< HEAD
 * Membership type REST routes.
=======
 * Membership type catalogue REST routes.
>>>>>>> origin/main
 *
 * @package AssoManager
 */

namespace AssoManager\Rest;

<<<<<<< HEAD
use AssoManager\Memberships\MembershipTypeService;
use InvalidArgumentException;
use RuntimeException;
=======
use AssoManager\Audit\AuditLogger;
>>>>>>> origin/main
use Throwable;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
<<<<<<< HEAD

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
=======
use wpdb;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Catalogue reads and writes must reflect current database state.

final class MembershipTypeController {
	public function __construct( private wpdb $db, private AuditLogger $audit ) {}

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
				'default_amount_cents' => array( 'type' => 'integer', 'minimum' => 0, 'maximum' => 2147483647 ),
				'duration_months'      => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 65535 ),
				'active'               => array( 'type' => 'boolean' ),
			),
		);
		register_rest_route( 'assomanager/v1', '/membership-types', array(
			array( 'methods' => 'GET', 'callback' => array( $this, 'listing' ), 'permission_callback' => array( $this, 'viewPermission' ), 'args' => $pagination ),
			array( 'methods' => 'POST', 'callback' => array( $this, 'create' ), 'permission_callback' => array( $this, 'managePermission' ) ),
			'schema' => static fn() => $schema,
		) );
		register_rest_route( 'assomanager/v1', '/membership-types/(?P<id>[1-9][0-9]*)', array(
			array( 'methods' => 'PATCH', 'callback' => array( $this, 'update' ), 'permission_callback' => array( $this, 'managePermission' ) ),
			'schema' => static fn() => $schema,
		) );
		$public_schema = $schema;
		unset( $public_schema['properties']['active'] );
		register_rest_route( 'assomanager/v1', '/public/membership-types', array(
			array( 'methods' => 'GET', 'callback' => array( $this, 'publicListing' ), 'permission_callback' => '__return_true', 'args' => $pagination ),
			'schema' => static fn() => $public_schema,
		) );
	}

	public function viewPermission(): bool|WP_Error {
		return $this->permission( 'asm_view_members' );
	}

	public function managePermission(): bool|WP_Error {
		return $this->permission( 'asm_manage_memberships' );
	}

	private function permission( string $capability ): bool|WP_Error {
		if ( get_current_user_id() < 1 ) {
			return $this->error( 'rest_not_logged_in', 'Authentication required.', 401 );
		}
		return current_user_can( $capability ) ? true : $this->error( 'rest_forbidden', 'Insufficient permissions.', 403 );
	}

	public function listing( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		if ( true !== ( $allowed = $this->viewPermission() ) ) {
			return $allowed;
		}
		return $this->listTypes( $request, false );
	}

	public function publicListing( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->listTypes( $request, true );
	}

	private function listTypes( WP_REST_Request $request, bool $public ): WP_REST_Response|WP_Error {
		$page     = (int) ( $request['page'] ?? 1 );
		$per_page = (int) ( $request['per_page'] ?? 10 );
		if ( $page < 1 || $per_page < 1 || $per_page > 100 || $page > intdiv( PHP_INT_MAX, $per_page ) ) {
			return $this->error( 'asm_invalid_pagination', 'Invalid pagination.', 400 );
		}
		try {
			$table = $this->db->prefix . 'asm_membership_types';
			if ( $public ) {
				$total = $this->db->get_var( $this->db->prepare( 'SELECT COUNT(*) FROM %i WHERE active = 1', $table ) );
			} else {
				$total = $this->db->get_var( $this->db->prepare( 'SELECT COUNT(*) FROM %i', $table ) );
			}
			if ( null === $total || '' !== $this->db->last_error ) {
				return $this->error( 'asm_error', 'Unable to retrieve membership types.', 500 );
			}
			if ( $public ) {
				$rows = $this->db->get_results( $this->db->prepare( 'SELECT id, label, default_amount_cents, duration_months FROM %i WHERE active = 1 ORDER BY id ASC LIMIT %d OFFSET %d', $table, $per_page, ( $page - 1 ) * $per_page ), ARRAY_A );
			} else {
				$rows = $this->db->get_results( $this->db->prepare( 'SELECT id, label, default_amount_cents, duration_months, active FROM %i ORDER BY id ASC LIMIT %d OFFSET %d', $table, $per_page, ( $page - 1 ) * $per_page ), ARRAY_A );
			}
			if ( '' !== $this->db->last_error || ! is_array( $rows ) ) {
				return $this->error( 'asm_error', 'Unable to retrieve membership types.', 500 );
			}
			$response = new WP_REST_Response( array_map( array( $this, 'format' ), $rows ) );
			$response->header( 'X-WP-Total', (string) $total );
			$response->header( 'X-WP-TotalPages', (string) (int) ceil( (int) $total / $per_page ) );
			return $response;
		} catch ( Throwable $error ) {
			return $this->error( 'asm_error', 'Unable to retrieve membership types.', 500 );
		}
	}

	public function create( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		if ( true !== ( $allowed = $this->managePermission() ) ) {
			return $allowed;
		}
		$data = $this->validate( $request, true );
		if ( $data instanceof WP_Error ) {
			return $data;
		}
		try {
			$this->audit->record( 'membership_type.create_attempt' );
			$data['active']     = (int) ( $data['active'] ?? true );
			$data['created_at'] = gmdate( 'Y-m-d H:i:s' );
			$data['updated_at'] = $data['created_at'];
			if ( 1 !== $this->db->insert( $this->db->prefix . 'asm_membership_types', $data ) ) {
				return $this->error( 'asm_error', 'Unable to create membership type.', 500 );
			}
			$data['id'] = $this->db->insert_id;
			unset( $data['created_at'], $data['updated_at'] );
			return new WP_REST_Response( $this->format( $data ), 201 );
		} catch ( Throwable $error ) {
			return $this->error( 'asm_error', 'Unable to create membership type.', 500 );
		}
	}

	public function update( WP_REST_Request $request ): array|WP_Error {
		if ( true !== ( $allowed = $this->managePermission() ) ) {
			return $allowed;
		}
		$data = $this->validate( $request, false );
		if ( $data instanceof WP_Error ) {
			return $data;
		}
		$id = (int) $request->get_url_params()['id'];
		try {
			$this->audit->record( 'membership_type.update_attempt', $id );
			if ( isset( $data['active'] ) ) {
				$data['active'] = (int) $data['active'];
			}
			$data['updated_at'] = gmdate( 'Y-m-d H:i:s' );
			$table = $this->db->prefix . 'asm_membership_types';
			if ( false === $this->db->update( $table, $data, array( 'id' => $id ) ) ) {
				return $this->error( 'asm_error', 'Unable to update membership type.', 500 );
			}
			$row = $this->db->get_row( $this->db->prepare( 'SELECT id, label, default_amount_cents, duration_months, active FROM %i WHERE id = %d', $table, $id ), ARRAY_A );
			if ( '' !== $this->db->last_error ) {
				return $this->error( 'asm_error', 'Unable to update membership type.', 500 );
			}
			return null === $row ? $this->error( 'asm_membership_type_not_found', 'Membership type not found.', 404 ) : $this->format( $row );
		} catch ( Throwable $error ) {
			return $this->error( 'asm_error', 'Unable to update membership type.', 500 );
		}
	}

	private function validate( WP_REST_Request $request, bool $create ): array|WP_Error {
		$body = json_decode( $request->get_body() );
		if ( ! is_object( $body ) ) {
			return $this->error( 'asm_invalid_membership_type', 'Expected a JSON object.', 400 );
		}
		$data = get_object_vars( $body );
		$keys = array( 'label', 'default_amount_cents', 'duration_months', 'active' );
		if ( array_diff( array_keys( $data ), $keys ) || ! $data || ( $create && array_diff( array_slice( $keys, 0, 3 ), array_keys( $data ) ) ) ) {
			return $this->error( 'asm_invalid_membership_type', 'Invalid membership type.', 400 );
		}
		foreach ( $data as $key => $value ) {
			$valid = match ( $key ) {
				'label' => is_string( $value ) && '' !== trim( $value ) && 1 === preg_match( '//u', $value ) && preg_match_all( '/./us', $value ) <= 191,
				'default_amount_cents' => is_int( $value ) && $value >= 0 && $value <= 2147483647,
				'duration_months' => is_int( $value ) && $value >= 1 && $value <= 65535,
				'active' => is_bool( $value ),
				default => false,
			};
			if ( ! $valid ) {
				return $this->error( 'asm_invalid_membership_type', 'Invalid membership type.', 400 );
			}
		}
		return $data;
	}

	private function format( array $row ): array {
		$row['id'] = (int) $row['id'];
		$row['default_amount_cents'] = (int) $row['default_amount_cents'];
		$row['duration_months'] = (int) $row['duration_months'];
		if ( array_key_exists( 'active', $row ) ) {
			$row['active'] = (bool) $row['active'];
		}
		return $row;
	}

	private function error( string $code, string $message, int $status ): WP_Error {
		return new WP_Error( $code, $message, array( 'status' => $status ) );
	}
>>>>>>> origin/main
}

<?php
/**
 * REST routes for document metadata and uploads.
 *
 * @package AssoManager
 */

namespace AssoManager\Rest;

use AssoManager\Documents\DocumentService;
use AssoManager\Members\MembersException;
use Throwable;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

final class DocumentsController {
	private const NS = 'assomanager/v1';

	/** @param DocumentService $documents Authorized document workflows. */
	public function __construct( private DocumentService $documents ) {
	}

	public function register(): void {
		register_rest_route(
			self::NS,
			'/documents',
			array(
				array(
					'methods' => 'GET',
					'callback' => array( $this, 'listing' ),
					'permission_callback' => array( $this, 'authenticated' ),
					'args' => array( 'page' => array( 'type' => 'integer', 'default' => 1, 'minimum' => 1 ), 'per_page' => array( 'type' => 'integer', 'default' => 20, 'minimum' => 1, 'maximum' => 100 ) ),
				),
				array( 'methods' => 'POST', 'callback' => array( $this, 'create' ), 'permission_callback' => array( $this, 'authenticated' ) ),
			)
		);
		register_rest_route( self::NS, '/documents/(?P<id>[1-9][0-9]*)', array( 'methods' => 'DELETE', 'callback' => array( $this, 'deactivate' ), 'permission_callback' => array( $this, 'authenticated' ) ) );
	}

	public function authenticated(): bool|WP_Error {
		return get_current_user_id() > 0 ? true : new WP_Error( 'rest_not_logged_in', 'Authentication required.', array( 'status' => 401 ) );
	}

	public function listing( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->run(
			function () use ( $request ): WP_REST_Response {
				$result = $this->documents->listing( (int) $request['page'], (int) $request['per_page'] );
				$response = new WP_REST_Response( $result['items'] );
				$response->header( 'X-WP-Total', (string) $result['total'] );
				$response->header( 'X-WP-TotalPages', (string) ceil( $result['total'] / max( 1, (int) $request['per_page'] ) ) );
				return $response;
			}
		);
	}

	public function create( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$result = $this->run( fn(): array => $this->documents->create( $request->get_json_params() ?? array(), $request->get_file_params()['file'] ?? array() ) );
		return $result instanceof WP_Error ? $result : new WP_REST_Response( $result, 201 );
	}

	public function deactivate( WP_REST_Request $request ): array|WP_Error {
		return $this->run(
			function () use ( $request ): array {
				$this->documents->deactivate( (int) $request['id'] );
				return array( 'id' => (int) $request['id'], 'status' => 'inactive' );
			}
		);
	}

	/** @template T @param callable():T $callback @return T|WP_Error */
	private function run( callable $callback ): mixed {
		try {
			return $callback();
		} catch ( MembersException $error ) {
			return new WP_Error( $error->error_code, 'Unable to process the document request.', array( 'status' => $error->status ) );
		} catch ( Throwable ) {
			return new WP_Error( 'asm_error', 'Unable to process the document request.', array( 'status' => 500 ) );
		}
	}
}

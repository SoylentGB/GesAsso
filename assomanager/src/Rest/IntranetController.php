<?php
/**
 * REST routes for member intranet and announcements.
 *
 * @package AssoManager
 */

namespace AssoManager\Rest;

use AssoManager\Intranet\IntranetService;
use AssoManager\Members\MembersException;
use Throwable;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

final class IntranetController {
	private const NS = 'assomanager/v1';

	public function __construct( private IntranetService $intranet ) {
	}

	public function register(): void {
		register_rest_route(
			self::NS,
			'/intranet/spaces',
			array(
				array( 'methods' => 'GET', 'callback' => array( $this, 'spaces' ), 'permission_callback' => array( $this, 'authenticated' ),
					'args' => array( 'page' => array( 'type' => 'integer', 'default' => 1, 'minimum' => 1 ), 'per_page' => array( 'type' => 'integer', 'default' => 20, 'minimum' => 1, 'maximum' => 100 ) ) ),
				array( 'methods' => 'POST', 'callback' => array( $this, 'createSpace' ), 'permission_callback' => array( $this, 'authenticated' ) ),
			)
		);
		register_rest_route(
			self::NS,
			'/intranet/spaces/(?P<id>[1-9][0-9]*)',
			array( array( 'methods' => 'PATCH', 'callback' => array( $this, 'updateSpace' ), 'permission_callback' => array( $this, 'authenticated' ) ) )
		);
		register_rest_route(
			self::NS,
			'/intranet/spaces/(?P<id>[1-9][0-9]*)/archive',
			array( array( 'methods' => 'POST', 'callback' => array( $this, 'archiveSpace' ), 'permission_callback' => array( $this, 'authenticated' ) ) )
		);
		register_rest_route(
			self::NS,
			'/intranet/tasks',
			array(
				array( 'methods' => 'GET', 'callback' => array( $this, 'tasks' ), 'permission_callback' => array( $this, 'authenticated' ),
					'args' => array( 'space_id' => array( 'type' => 'integer', 'required' => true, 'minimum' => 1 ), 'page' => array( 'type' => 'integer', 'default' => 1, 'minimum' => 1 ), 'per_page' => array( 'type' => 'integer', 'default' => 20, 'minimum' => 1, 'maximum' => 100 ) ) ),
				array( 'methods' => 'POST', 'callback' => array( $this, 'createTask' ), 'permission_callback' => array( $this, 'authenticated' ) ),
			)
		);
		register_rest_route(
			self::NS,
			'/intranet/tasks/(?P<id>[1-9][0-9]*)',
			array( array( 'methods' => 'PATCH', 'callback' => array( $this, 'updateTask' ), 'permission_callback' => array( $this, 'authenticated' ) ) )
		);
		register_rest_route(
			self::NS,
			'/announcements',
			array(
				array( 'methods' => 'GET', 'callback' => array( $this, 'announcements' ), 'permission_callback' => array( $this, 'authenticated' ),
					'args' => array( 'page' => array( 'type' => 'integer', 'default' => 1, 'minimum' => 1 ), 'per_page' => array( 'type' => 'integer', 'default' => 20, 'minimum' => 1, 'maximum' => 100 ) ) ),
				array( 'methods' => 'POST', 'callback' => array( $this, 'createAnnouncement' ), 'permission_callback' => array( $this, 'authenticated' ) ),
			)
		);
		register_rest_route(
			self::NS,
			'/announcements/(?P<id>[1-9][0-9]*)',
			array(
				array( 'methods' => 'GET', 'callback' => array( $this, 'announcement' ), 'permission_callback' => array( $this, 'authenticated' ) ),
				array( 'methods' => 'PATCH', 'callback' => array( $this, 'updateAnnouncement' ), 'permission_callback' => array( $this, 'authenticated' ) ),
			)
		);
	}

	public function authenticated(): bool|WP_Error {
		return get_current_user_id() > 0 ? true : new WP_Error( 'rest_not_logged_in', 'Authentication required.', array( 'status' => 401 ) );
	}

	public function spaces( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->paged( fn(): array => $this->intranet->spaces( (int) $request['page'], (int) $request['per_page'] ), (int) $request['per_page'] );
	}

	public function createSpace( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$result = $this->run( fn(): array => $this->intranet->createSpace( $this->body( $request ) ) );
		return $result instanceof WP_Error ? $result : new WP_REST_Response( $result, 201 );
	}

	public function updateSpace( WP_REST_Request $request ): array|WP_Error {
		return $this->run( fn(): array => $this->intranet->updateSpace( (int) $request['id'], $this->body( $request ) ) );
	}

	public function archiveSpace( WP_REST_Request $request ): array|WP_Error {
		return $this->run( fn(): array => $this->intranet->archiveSpace( (int) $request['id'] ) );
	}

	public function tasks( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->paged( fn(): array => $this->intranet->tasks( (int) $request['space_id'], (int) $request['page'], (int) $request['per_page'] ), (int) $request['per_page'] );
	}

	public function createTask( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$result = $this->run( fn(): array => $this->intranet->createTask( $this->body( $request ) ) );
		return $result instanceof WP_Error ? $result : new WP_REST_Response( $result, 201 );
	}

	public function updateTask( WP_REST_Request $request ): array|WP_Error {
		return $this->run( fn(): array => $this->intranet->updateTask( (int) $request['id'], $this->body( $request ) ) );
	}

	public function announcements( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->paged( fn(): array => $this->intranet->announcements( (int) $request['page'], (int) $request['per_page'] ), (int) $request['per_page'] );
	}

	public function announcement( WP_REST_Request $request ): array|WP_Error {
		return $this->run( fn(): array => $this->intranet->announcement( (int) $request['id'] ) );
	}

	public function createAnnouncement( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$result = $this->run( fn(): array => $this->intranet->createAnnouncement( $this->body( $request ) ) );
		return $result instanceof WP_Error ? $result : new WP_REST_Response( $result, 201 );
	}

	public function updateAnnouncement( WP_REST_Request $request ): array|WP_Error {
		return $this->run( fn(): array => $this->intranet->updateAnnouncement( (int) $request['id'], $this->body( $request ) ) );
	}

	/** @return array<mixed> */
	private function body( WP_REST_Request $request ): array {
		$body = $request->get_json_params();
		if ( ! is_array( $body ) ) {
			throw MembersException::invalid();
		}
		return $body;
	}

	/** @param callable():array{items:list<array<string,mixed>>,total:int} $callback */
	private function paged( callable $callback, int $per_page ): WP_REST_Response|WP_Error {
		$result = $this->run( $callback );
		if ( $result instanceof WP_Error ) {
			return $result;
		}
		$response = new WP_REST_Response( $result['items'] );
		$response->header( 'X-WP-Total', (string) $result['total'] );
		$response->header( 'X-WP-TotalPages', (string) ceil( $result['total'] / max( 1, $per_page ) ) );
		return $response;
	}

	/** @template T @param callable():T $callback @return T|WP_Error */
	private function run( callable $callback ): mixed {
		try {
			return $callback();
		} catch ( MembersException $error ) {
			return new WP_Error( $error->error_code, 'Unable to process the intranet request.', array( 'status' => $error->status ) );
		} catch ( Throwable ) {
			return new WP_Error( 'asm_error', 'Unable to process the intranet request.', array( 'status' => 500 ) );
		}
	}
}

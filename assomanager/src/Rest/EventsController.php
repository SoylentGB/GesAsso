<?php
/**
 * REST routes for events and self-service registrations.
 *
 * @package AssoManager
 */

namespace AssoManager\Rest;

use AssoManager\Events\EventService;
use AssoManager\Members\MembersException;
use Throwable;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

final class EventsController {
	private const NS = 'assomanager/v1';

	/** @param EventService $events Authorized event workflows. */
	public function __construct( private EventService $events ) {
	}

	public function register(): void {
		register_rest_route(
			self::NS,
			'/events',
			array(
				array( 'methods' => 'GET', 'callback' => array( $this, 'listing' ), 'permission_callback' => '__return_true',
					'args' => array( 'page' => array( 'type' => 'integer', 'default' => 1, 'minimum' => 1 ), 'per_page' => array( 'type' => 'integer', 'default' => 20, 'minimum' => 1, 'maximum' => 100 ) ) ),
				array( 'methods' => 'POST', 'callback' => array( $this, 'create' ), 'permission_callback' => array( $this, 'authenticated' ) ),
			)
		);
		register_rest_route(
			self::NS,
			'/events/(?P<id>[1-9][0-9]*)',
			array(
				array( 'methods' => 'GET', 'callback' => array( $this, 'get' ), 'permission_callback' => '__return_true' ),
				array( 'methods' => 'PATCH', 'callback' => array( $this, 'update' ), 'permission_callback' => array( $this, 'authenticated' ) ),
			)
		);
		register_rest_route( self::NS, '/events/(?P<id>[1-9][0-9]*)/cancel', array( 'methods' => 'POST', 'callback' => array( $this, 'cancel' ), 'permission_callback' => array( $this, 'authenticated' ) ) );
		register_rest_route(
			self::NS,
			'/events/(?P<id>[1-9][0-9]*)/registrations',
			array(
				array( 'methods' => 'GET', 'callback' => array( $this, 'participants' ), 'permission_callback' => array( $this, 'authenticated' ) ),
				array( 'methods' => 'POST', 'callback' => array( $this, 'attend' ), 'permission_callback' => array( $this, 'authenticated' ) ),
				array( 'methods' => 'DELETE', 'callback' => array( $this, 'withdraw' ), 'permission_callback' => array( $this, 'authenticated' ) ),
			)
		);
	}

	public function authenticated(): bool|WP_Error {
		return get_current_user_id() > 0 ? true : new WP_Error( 'rest_not_logged_in', 'Authentication required.', array( 'status' => 401 ) );
	}

	public function listing( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->run(
			function () use ( $request ): WP_REST_Response {
				$result = $this->events->listing( (int) $request['page'], (int) $request['per_page'] );
				$response = new WP_REST_Response( $result['items'] );
				$response->header( 'X-WP-Total', (string) $result['total'] );
				$response->header( 'X-WP-TotalPages', (string) ceil( $result['total'] / max( 1, (int) $request['per_page'] ) ) );
				return $response;
			}
		);
	}

	public function get( WP_REST_Request $request ): array|WP_Error {
		return $this->run( fn(): array => $this->events->get( (int) $request['id'] ) );
	}

	public function create( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$result = $this->run( fn(): array => $this->events->create( $this->body( $request ) ) );
		return $result instanceof WP_Error ? $result : new WP_REST_Response( $result, 201 );
	}

	public function update( WP_REST_Request $request ): array|WP_Error {
		return $this->run( fn(): array => $this->events->update( (int) $request['id'], $this->body( $request ) ) );
	}

	public function cancel( WP_REST_Request $request ): array|WP_Error {
		return $this->run(
			function () use ( $request ): array {
				$this->events->cancel( (int) $request['id'] );
				return array( 'id' => (int) $request['id'], 'status' => 'cancelled' );
			}
		);
	}

	public function participants( WP_REST_Request $request ): array|WP_Error {
		return $this->run( fn(): array => $this->events->participants( (int) $request['id'] ) );
	}

	public function attend( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$result = $this->run( fn(): array => $this->events->register( (int) $request['id'] ) );
		return $result instanceof WP_Error ? $result : new WP_REST_Response( $result, 201 );
	}

	public function withdraw( WP_REST_Request $request ): array|WP_Error {
		return $this->run(
			function () use ( $request ): array {
				$this->events->cancelRegistration( (int) $request['id'] );
				return array( 'status' => 'cancelled' );
			}
		);
	}

	/** @return array<mixed> */
	private function body( WP_REST_Request $request ): array {
		$body = $request->get_json_params();
		if ( ! is_array( $body ) ) {
			throw MembersException::invalid();
		}
		return $body;
	}

	/** @template T @param callable():T $callback @return T|WP_Error */
	private function run( callable $callback ): mixed {
		try {
			return $callback();
		} catch ( MembersException $error ) {
			return new WP_Error( $error->error_code, 'Unable to process the event request.', array( 'status' => $error->status ) );
		} catch ( Throwable ) {
			return new WP_Error( 'asm_error', 'Unable to process the event request.', array( 'status' => 500 ) );
		}
	}
}

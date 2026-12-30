<?php
/**
 * REST routes for dues, payments, receipts and the dashboard.
 *
 * @package AssoManager
 */

namespace AssoManager\Rest;

use AssoManager\Members\MembersException;
use AssoManager\Members\PaymentService;
use AssoManager\Security\AuthorizationServiceInterface;
use Throwable;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

final class PaymentsController {
	private const REST_NAMESPACE = 'assomanager/v1';

	/**
	 * Compose the controller.
	 *
	 * @param PaymentService                $payments Payment service.
	 * @param AuthorizationServiceInterface $authorization Authorization service.
	 */
	public function __construct( private PaymentService $payments, private AuthorizationServiceInterface $authorization ) {
	}

	/** Register routes on rest_api_init. */
	public function register(): void {
		$id   = array( 'id' => array( 'type' => 'integer', 'minimum' => 1 ) );
		$page = array(
			'page'          => array( 'type' => 'integer', 'default' => 1, 'minimum' => 1 ),
			'per_page'      => array( 'type' => 'integer', 'default' => 10, 'minimum' => 1, 'maximum' => 100 ),
			'membership_id' => array( 'type' => 'integer', 'minimum' => 1 ),
		);
		$this->route( '/dashboard', 'GET', 'dashboard', 'asm_view_members' );
		$this->route( '/dues', 'GET', 'listDues', 'asm_manage_payments', $page );
		$this->route( '/dues/(?P<id>\d+)', 'GET', 'getDue', 'asm_manage_payments', $id );
		$this->route( '/dues/(?P<id>\d+)/payments', 'POST', 'recordPayment', 'asm_manage_payments', $id );
		$this->route( '/payments/(?P<id>\d+)/refund', 'POST', 'refund', 'asm_manage_payments', $id );
		$this->route( '/payments/(?P<id>\d+)/receipt', 'GET', 'receipt', 'asm_manage_payments', $id );
	}

	/**
	 * Register one route behind a capability check.
	 *
	 * @param string                      $path Route.
	 * @param string                      $method HTTP method.
	 * @param string                      $callback Method name.
	 * @param string|null                 $capability Required capability; null when the service decides (owner access).
	 * @param array<string, array<mixed>> $args Documented arguments.
	 */
	private function route( string $path, string $method, string $callback, ?string $capability, array $args = array() ): void {
		register_rest_route(
			self::REST_NAMESPACE,
			$path,
			array(
				'methods'             => $method,
				'callback'            => array( $this, $callback ),
				'permission_callback' => fn(): bool|WP_Error => $this->permission( $capability ),
				'args'                => $args,
			)
		);
	}

	private function permission( ?string $capability ): bool|WP_Error {
		$user = get_current_user_id();
		if ( $user <= 0 ) {
			return $this->error( 'rest_not_logged_in', 401 );
		}
		return null === $capability || $this->authorization->can( $user, $capability ) ? true : $this->error( 'rest_forbidden', 403 );
	}

	/** @return array<string, mixed>|WP_Error */
	public function dashboard(): array|WP_Error {
		return $this->guard( fn(): array => $this->payments->dashboard() );
	}

	public function listDues( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->guard(
			function () use ( $request ): WP_REST_Response {
				$membership = $request['membership_id'];
				$per_page   = (int) $request['per_page'];
				$result     = $this->payments->dues( null === $membership ? null : (int) $membership, (int) $request['page'], $per_page );
				$response   = new WP_REST_Response( $result['items'] );
				$response->header( 'X-WP-Total', (string) $result['total'] );
				$response->header( 'X-WP-TotalPages', (string) (int) ceil( $result['total'] / max( 1, $per_page ) ) );
				return $response;
			}
		);
	}

	/** @return array<string, mixed>|WP_Error */
	public function getDue( WP_REST_Request $request ): array|WP_Error {
		return $this->guard( fn(): array => $this->payments->due( (int) $request['id'] ) );
	}

	public function recordPayment( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->guard(
			function () use ( $request ): WP_REST_Response {
				$response = new WP_REST_Response( $this->payments->record( (int) $request['id'], $this->body( $request ) ) );
				$response->set_status( 201 );
				return $response;
			}
		);
	}

	/** @return array<string, mixed>|WP_Error */
	public function refund( WP_REST_Request $request ): array|WP_Error {
		return $this->guard(
			function () use ( $request ): array {
				$body = $this->body( $request );
				if ( array_keys( $body ) !== array( 'operation_key' ) || ! is_string( $body['operation_key'] ) ) {
					throw MembersException::invalid();
				}
				return $this->payments->refund( (int) $request['id'], $body['operation_key'] );
			}
		);
	}

	/** @return array<string, mixed>|WP_Error */
	public function receipt( WP_REST_Request $request ): array|WP_Error {
		return $this->guard( fn(): array => $this->payments->receipt( (int) $request['id'] ) );
	}

	/**
	 * Run a handler and translate business errors; other failures stay opaque.
	 *
	 * @template T
	 * @param callable():T $handler Handler.
	 * @return T|WP_Error
	 */
	private function guard( callable $handler ): mixed {
		try {
			return $handler();
		} catch ( MembersException $error ) {
			return $this->error( $error->error_code, $error->status );
		} catch ( Throwable $error ) {
			return $this->error( 'asm_error', 500 );
		}
	}

	/**
	 * Decode a JSON object body.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array<mixed>
	 * @throws MembersException When not a JSON object.
	 */
	private function body( WP_REST_Request $request ): array {
		$body = json_decode( $request->get_body(), true );
		if ( ! is_array( $body ) || ( array() !== $body && array_is_list( $body ) ) ) {
			throw MembersException::invalid();
		}
		return $body;
	}

	private function error( string $code, int $status ): WP_Error {
		$messages = array(
			401 => 'Authentication required.',
			403 => 'Insufficient permissions.',
			404 => 'Resource not found.',
			409 => 'Conflict with the current state.',
			500 => 'Unable to process the request.',
		);
		return new WP_Error( $code, $messages[ $status ] ?? 'Invalid request.', array( 'status' => $status ) );
	}
}

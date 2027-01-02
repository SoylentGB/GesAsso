<?php
/**
 * REST routes for the personal space and for the verified account link.
 *
 * @package AssoManager
 */

namespace AssoManager\Rest;

use AssoManager\Members\AccountLinkService;
use AssoManager\Members\MembersException;
use AssoManager\Members\PortalService;
use Throwable;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

final class PortalController {
	private const REST_NAMESPACE = 'assomanager/v1';

	/**
	 * Compose the controller.
	 *
	 * @param PortalService      $portal Personal space service.
	 * @param AccountLinkService $links Account link service.
	 */
	public function __construct( private PortalService $portal, private AccountLinkService $links ) {
	}

	/** Register routes on rest_api_init; every service re-checks the acting user. */
	public function register(): void {
		$page = array(
			'page'     => array( 'type' => 'integer', 'default' => 1, 'minimum' => 1 ),
			'per_page' => array( 'type' => 'integer', 'default' => 10, 'minimum' => 1, 'maximum' => 100 ),
		);
		$id   = array( 'id' => array( 'type' => 'integer', 'minimum' => 1 ) );
		$this->route( '/me/profile', 'GET', 'profile' );
		$this->route( '/me/profile', 'PATCH', 'updateProfile' );
		$this->route( '/me/memberships', 'GET', 'memberships', $page );
		$this->route( '/me/dues', 'GET', 'dues', $page );
		$this->route( '/me/dues/(?P<id>\d+)', 'GET', 'due', $id );
		$this->route( '/me/memberships/renew', 'POST', 'renew' );
		$this->route( '/me/account-link', 'GET', 'pendingLinks' );
		$this->route( '/members/(?P<id>\d+)/account-link', 'POST', 'accountLink', $id );
	}

	/**
	 * Register one route for authenticated users.
	 *
	 * @param string                      $path Route.
	 * @param string                      $method HTTP method.
	 * @param string                      $callback Method name.
	 * @param array<string, array<mixed>> $args Documented arguments.
	 */
	private function route( string $path, string $method, string $callback, array $args = array() ): void {
		register_rest_route(
			self::REST_NAMESPACE,
			$path,
			array(
				'methods'             => $method,
				'callback'            => array( $this, $callback ),
				'permission_callback' => fn(): bool|WP_Error => get_current_user_id() > 0 ? true : $this->error( 'rest_not_logged_in', 401 ),
				'args'                => $args,
			)
		);
	}

	/** @return array<string, mixed>|WP_Error */
	public function profile(): array|WP_Error {
		return $this->guard( fn(): array => $this->portal->profile() );
	}

	/** @return array<string, mixed>|WP_Error */
	public function updateProfile( WP_REST_Request $request ): array|WP_Error {
		return $this->guard( fn(): array => $this->portal->updateProfile( $this->body( $request ) ) );
	}

	public function memberships( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->guard( fn(): WP_REST_Response => $this->paged( $this->portal->memberships( (int) $request['page'], (int) $request['per_page'] ), (int) $request['per_page'] ) );
	}

	public function dues( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->guard( fn(): WP_REST_Response => $this->paged( $this->portal->dues( (int) $request['page'], (int) $request['per_page'] ), (int) $request['per_page'] ) );
	}

	/** @return array<string, mixed>|WP_Error */
	public function due( WP_REST_Request $request ): array|WP_Error {
		return $this->guard( fn(): array => $this->portal->due( (int) $request['id'] ) );
	}

	public function renew( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->guard(
			function () use ( $request ): WP_REST_Response {
				$response = new WP_REST_Response( $this->portal->renew( $this->body( $request ) ) );
				$response->set_status( 201 );
				return $response;
			}
		);
	}

	/** @return list<array{person_id:int, expires_on:string}>|WP_Error */
	public function pendingLinks(): array|WP_Error {
		return $this->guard( fn(): array => $this->links->pending() );
	}

	/** @return array<string, mixed>|WP_Error */
	public function accountLink( WP_REST_Request $request ): array|WP_Error {
		return $this->guard(
			function () use ( $request ): array {
				$body   = $this->body( $request );
				$person = (int) $request['id'];
				$action = $body['action'] ?? null;
				$user   = $body['wp_user_id'] ?? null;
				$extra  = array_diff( array_keys( $body ), array( 'action', 'wp_user_id', 'identity_verified' ) );
				if ( array() !== $extra || ! is_string( $action ) || ( null !== $user && ! is_int( $user ) ) ) {
					throw MembersException::invalid();
				}
				return match ( $action ) {
					'propose' => $this->links->propose( $person, $this->userId( $user ) ),
					'verify'  => true === ( $body['identity_verified'] ?? false ) ? $this->links->verify( $person, $this->userId( $user ) ) : throw MembersException::invalid(),
					'confirm' => null === $user ? $this->links->confirm( $person ) : throw MembersException::invalid(),
					default   => throw MembersException::invalid(),
				};
			}
		);
	}

	/** @throws MembersException When the account ID is missing. */
	private function userId( ?int $user ): int {
		if ( null === $user || $user < 1 ) {
			throw MembersException::invalid();
		}
		return $user;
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

	/**
	 * Paginated response with WordPress headers.
	 *
	 * @param array{items: list<array<string, mixed>>, total: int} $result Page and total.
	 * @param int                                                  $per_page Page size.
	 */
	private function paged( array $result, int $per_page ): WP_REST_Response {
		$response = new WP_REST_Response( $result['items'] );
		$response->header( 'X-WP-Total', (string) $result['total'] );
		$response->header( 'X-WP-TotalPages', (string) (int) ceil( $result['total'] / max( 1, $per_page ) ) );
		return $response;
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

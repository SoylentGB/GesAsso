<?php
/**
 * REST routes for people, membership types and memberships.
 *
 * @package AssoManager
 */

namespace AssoManager\Rest;

use AssoManager\Members\MembersException;
use AssoManager\Members\MembershipService;
use AssoManager\Members\MembershipStatus;
use AssoManager\Members\PersonService;
use AssoManager\Security\AuthorizationServiceInterface;
use Throwable;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

final class MembersController {
	private const REST_NAMESPACE = 'assomanager/v1';
	private const APPLY_LIMIT    = 5;
	private const APPLY_WINDOW   = 600;

	/**
	 * Compose the controller.
	 *
	 * @param PersonService                 $people Person service.
	 * @param MembershipService             $memberships Membership service.
	 * @param AuthorizationServiceInterface $authorization Authorization service.
	 */
	public function __construct(
		private PersonService $people,
		private MembershipService $memberships,
		private AuthorizationServiceInterface $authorization
	) {
	}

	/** Register routes on rest_api_init. */
	public function register(): void {
		$page = array(
			'page'     => array( 'type' => 'integer', 'default' => 1, 'minimum' => 1 ),
			'per_page' => array( 'type' => 'integer', 'default' => 10, 'minimum' => 1, 'maximum' => 100 ),
		);
		$id   = array( 'id' => array( 'type' => 'integer', 'minimum' => 1 ) );
		$this->route( '/members', 'GET', 'listMembers', 'asm_view_members', $page + array( 'search' => array( 'type' => 'string', 'maxLength' => 100 ) ) );
		$this->route( '/members', 'POST', 'createMember', 'asm_create_members' );
		$this->route( '/members/export', 'GET', 'exportMembers', 'asm_view_members' );
		$this->route( '/members/import', 'POST', 'importMembers', 'asm_create_members' );
		$this->route( '/members/(?P<id>\d+)', 'GET', 'getMember', 'asm_view_members', $id );
		$this->route( '/members/(?P<id>\d+)', 'PATCH', 'updateMember', 'asm_edit_members', $id );
		$this->route( '/membership-types', 'GET', 'listTypes', 'asm_view_members' );
		$this->route( '/membership-types', 'POST', 'createType', 'asm_manage_memberships' );
		$this->route( '/membership-types/(?P<id>\d+)', 'PATCH', 'updateType', 'asm_manage_memberships', $id );
		$this->route( '/public/membership-types', 'GET', 'publicTypes', null );
		$this->route( '/membership-applications', 'POST', 'apply', null );
		$this->route(
			'/memberships',
			'GET',
			'listMemberships',
			'asm_view_members',
			$page + array(
				'status'    => array( 'type' => 'string', 'enum' => MembershipStatus::ALL ),
				'person_id' => array( 'type' => 'integer', 'minimum' => 1 ),
			)
		);
		$this->route( '/memberships/(?P<id>\d+)', 'GET', 'getMembership', 'asm_view_members', $id );
		$this->route( '/memberships/(?P<id>\d+)/person', 'POST', 'attachPerson', 'asm_manage_memberships', $id );
		$this->route( '/memberships/(?P<id>\d+)/decision', 'POST', 'decide', 'asm_manage_memberships', $id );
		$this->route( '/memberships/(?P<id>\d+)/cancel', 'POST', 'cancel', 'asm_manage_memberships', $id );
	}

	/**
	 * Register one route with a capability-checking permission callback.
	 *
	 * @param string                      $path Route.
	 * @param string                      $method HTTP method.
	 * @param string                      $callback Method name.
	 * @param string|null                 $capability Required capability; null for public routes.
	 * @param array<string, array<mixed>> $args Documented arguments.
	 */
	private function route( string $path, string $method, string $callback, ?string $capability, array $args = array() ): void {
		register_rest_route(
			self::REST_NAMESPACE,
			$path,
			array(
				'methods'             => $method,
				'callback'            => array( $this, $callback ),
				'permission_callback' => null === $capability ? static fn(): bool => true : fn(): bool|WP_Error => $this->permission( $capability ),
				'args'                => $args,
			)
		);
	}

	/**
	 * 201 response.
	 *
	 * @param array<string, mixed> $data Body.
	 */
	private function created( array $data ): WP_REST_Response {
		$response = new WP_REST_Response( $data );
		$response->set_status( 201 );
		return $response;
	}

	private function permission( string $capability ): bool|WP_Error {
		$user = get_current_user_id();
		if ( $user <= 0 ) {
			return $this->error( 'rest_not_logged_in', 401 );
		}
		return $this->authorization->can( $user, $capability ) ? true : $this->error( 'rest_forbidden', 403 );
	}

	public function listMembers( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->guard(
			function () use ( $request ): WP_REST_Response {
				$search = $request['search'];
				return $this->paged( $this->people->search( is_string( $search ) ? $search : null, (int) $request['page'], (int) $request['per_page'] ), (int) $request['per_page'] );
			}
		);
	}

	public function createMember( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->guard( fn(): WP_REST_Response => $this->created( $this->people->create( $this->body( $request ) ) ) );
	}

	/** @return array<string, mixed>|WP_Error */
	public function getMember( WP_REST_Request $request ): array|WP_Error {
		return $this->guard( fn(): array => $this->people->get( (int) $request['id'] ) );
	}

	/** @return array<string, mixed>|WP_Error */
	public function updateMember( WP_REST_Request $request ): array|WP_Error {
		return $this->guard( fn(): array => $this->people->update( (int) $request['id'], $this->body( $request ) ) );
	}

	/** @return array<string, string>|WP_Error */
	public function exportMembers(): array|WP_Error {
		return $this->guard( fn(): array => array( 'filename' => 'members.csv', 'csv' => $this->people->export() ) );
	}

	/** @return array<string, mixed>|WP_Error */
	public function importMembers( WP_REST_Request $request ): array|WP_Error {
		return $this->guard(
			function () use ( $request ): array {
				$body = $this->body( $request );
				if ( array() !== array_diff( array_keys( $body ), array( 'csv', 'confirm' ) ) || ! is_string( $body['csv'] ?? null ) || ( isset( $body['confirm'] ) && ! is_bool( $body['confirm'] ) ) ) {
					throw MembersException::invalid();
				}
				return $this->people->import( $body['csv'], true === ( $body['confirm'] ?? false ) );
			}
		);
	}

	/** @return list<array<string, mixed>>|WP_Error */
	public function listTypes(): array|WP_Error {
		return $this->guard( fn(): array => $this->memberships->types() );
	}

	public function createType( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->guard( fn(): WP_REST_Response => $this->created( $this->memberships->createType( $this->body( $request ) ) ) );
	}

	/** @return array<string, mixed>|WP_Error */
	public function updateType( WP_REST_Request $request ): array|WP_Error {
		return $this->guard( fn(): array => $this->memberships->updateType( (int) $request['id'], $this->body( $request ) ) );
	}

	/** @return list<array<string, mixed>>|WP_Error */
	public function publicTypes(): array|WP_Error {
		return $this->guard( fn(): array => $this->memberships->publicTypes() );
	}

	/** Public request: rate limited, honeypot protected and answered generically. */
	public function apply( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->guard(
			function () use ( $request ): WP_REST_Response {
				$body = $this->body( $request );
				if ( $this->limited() ) {
					throw new MembersException( 'asm_rate_limited', 429 );
				}
				$trap = $body['website'] ?? '';
				unset( $body['website'] );
				if ( ! is_string( $trap ) ) {
					throw MembersException::invalid();
				}
				if ( '' === $trap ) {
					$this->memberships->apply( $body );
				}
				return $this->created( array( 'received' => true ) );
			}
		);
	}

	public function listMemberships( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->guard(
			function () use ( $request ): WP_REST_Response {
				$status = $request['status'];
				$person = $request['person_id'];
				return $this->paged(
					$this->memberships->list( is_string( $status ) ? $status : null, null === $person ? null : (int) $person, (int) $request['page'], (int) $request['per_page'] ),
					(int) $request['per_page']
				);
			}
		);
	}

	/** @return array<string, mixed>|WP_Error */
	public function getMembership( WP_REST_Request $request ): array|WP_Error {
		return $this->guard( fn(): array => $this->memberships->get( (int) $request['id'] ) );
	}

	/** @return array<string, mixed>|WP_Error */
	public function attachPerson( WP_REST_Request $request ): array|WP_Error {
		return $this->guard(
			function () use ( $request ): array {
				$body = $this->body( $request );
				if ( array_keys( $body ) !== array( 'person_id' ) || ! is_int( $body['person_id'] ) || $body['person_id'] < 1 ) {
					throw MembersException::invalid();
				}
				return $this->memberships->attachPerson( (int) $request['id'], $body['person_id'] );
			}
		);
	}

	/** @return array<string, mixed>|WP_Error */
	public function decide( WP_REST_Request $request ): array|WP_Error {
		return $this->guard(
			function () use ( $request ): array {
				$body = $this->body( $request );
				if ( array() !== array_diff( array_keys( $body ), array( 'decision', 'operation_key', 'due_date' ) ) || ! is_string( $body['decision'] ?? null ) || ! is_string( $body['operation_key'] ?? null ) || ( isset( $body['due_date'] ) && ! is_string( $body['due_date'] ) ) ) {
					throw MembersException::invalid();
				}
				return $this->memberships->decide( (int) $request['id'], $body['decision'], $body['operation_key'], $body['due_date'] ?? null );
			}
		);
	}

	/** @return array<string, mixed>|WP_Error */
	public function cancel( WP_REST_Request $request ): array|WP_Error {
		return $this->guard( fn(): array => $this->memberships->cancel( (int) $request['id'] ) );
	}

	/**
	 * Run a handler and translate business errors; details of other failures are never exposed.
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
	 * @throws MembersException When the body is not a JSON object.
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

	/** Per-client limit for the public form; the address is hashed, never stored. */
	private function limited(): bool {
		$address = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$key     = 'asm_apply_' . substr( hash( 'sha256', $address ), 0, 32 );
		$count   = (int) get_transient( $key );
		if ( $count >= self::APPLY_LIMIT ) {
			return true;
		}
		set_transient( $key, $count + 1, self::APPLY_WINDOW );
		return false;
	}

	private function error( string $code, int $status ): WP_Error {
		$messages = array(
			401 => 'Authentication required.',
			403 => 'Insufficient permissions.',
			404 => 'Resource not found.',
			409 => 'Conflict with the current state.',
			429 => 'Too many requests.',
			500 => 'Unable to process the request.',
		);
		return new WP_Error( $code, $messages[ $status ] ?? 'Invalid request.', array( 'status' => $status ) );
	}
}

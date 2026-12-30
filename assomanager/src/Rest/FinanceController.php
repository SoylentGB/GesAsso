<?php
/**
 * REST routes for finance accounts and movements.
 *
 * @package AssoManager
 */

namespace AssoManager\Rest;

use AssoManager\Finance\FinanceService;
use AssoManager\Members\MembersException;
use Throwable;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

final class FinanceController {
	private const REST_NAMESPACE = 'assomanager/v1';

	/** @param FinanceService $finance Authorized finance service. */
	public function __construct( private FinanceService $finance ) {
	}

	/** Register account and movement routes. */
	public function register(): void {
		register_rest_route(
			self::REST_NAMESPACE,
			'/finance/accounts',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'accounts' ),
					'permission_callback' => array( $this, 'permission' ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'createAccount' ),
					'permission_callback' => array( $this, 'permission' ),
					'args'                => array(
						'label'                 => array( 'type' => 'string', 'required' => true, 'maxLength' => 191 ),
						'type'                  => array( 'type' => 'string', 'required' => true, 'enum' => array( 'banque', 'caisse', 'paiement', 'interne' ) ),
						'currency'              => array( 'type' => 'string', 'required' => true, 'pattern' => '^[A-Z]{3}$' ),
						'opening_balance_cents' => array( 'type' => 'integer', 'required' => true, 'minimum' => -FinanceService::MAX_AMOUNT_CENTS, 'maximum' => FinanceService::MAX_AMOUNT_CENTS ),
						'is_default'            => array( 'type' => 'boolean' ),
					),
				),
			)
		);
		register_rest_route(
			self::REST_NAMESPACE,
			'/finance/accounts/(?P<id>[1-9][0-9]*)',
			array(
				'methods'             => 'PATCH',
				'callback'            => array( $this, 'setAccountActive' ),
				'permission_callback' => array( $this, 'permission' ),
				'args'                => array( 'active' => array( 'type' => 'boolean', 'required' => true ) ),
			)
		);
		register_rest_route(
			self::REST_NAMESPACE,
			'/finance/transactions',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'transactions' ),
					'permission_callback' => array( $this, 'permission' ),
					'args'                => array(
						'page'     => array( 'type' => 'integer', 'default' => 1, 'minimum' => 1 ),
						'per_page' => array( 'type' => 'integer', 'default' => 20, 'minimum' => 1, 'maximum' => 100 ),
					),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'record' ),
					'permission_callback' => array( $this, 'permission' ),
				),
			)
		);
		register_rest_route(
			self::REST_NAMESPACE,
			'/finance/annual-summary',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'annualSummary' ),
				'permission_callback' => array( $this, 'permission' ),
				'args'                => array( 'year' => array( 'type' => 'integer', 'required' => true, 'minimum' => 1900 ) ),
			)
		);
		register_rest_route(
			self::REST_NAMESPACE,
			'/finance/annual-export',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'annualExport' ),
				'permission_callback' => array( $this, 'permission' ),
				'args'                => array( 'year' => array( 'type' => 'integer', 'required' => true, 'minimum' => 1900 ) ),
			)
		);
	}

	/** Require authentication; the service checks the effective finance capability. */
	public function permission(): bool|WP_Error {
		return get_current_user_id() > 0
			? true
			: new WP_Error( 'rest_not_logged_in', 'Authentication required.', array( 'status' => 401 ) );
	}

	/** @return list<array<string, mixed>>|WP_Error */
	public function accounts(): array|WP_Error {
		return $this->guard( fn(): array => $this->finance->accounts() );
	}

	public function createAccount( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$result = $this->guard( fn(): array => $this->finance->createAccount( $this->body( $request ) ) );
		return $result instanceof WP_Error ? $result : new WP_REST_Response( $result, 201 );
	}

	/** Change an account's availability without removing its movements. */
	public function setAccountActive( WP_REST_Request $request ): array|WP_Error {
		return $this->guard(
			function () use ( $request ): array {
				$active = $request['active'];
				if ( ! is_bool( $active ) ) {
					throw MembersException::invalid();
				}
				$id = (int) $request['id'];
				$this->finance->setAccountActive( $id, $active );
				return array( 'id' => $id, 'active' => $active );
			}
		);
	}

	public function transactions( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->guard(
			function () use ( $request ): WP_REST_Response {
				$per_page = (int) $request['per_page'];
				$result   = $this->finance->transactions( (int) $request['page'], $per_page );
				$response = new WP_REST_Response( $result['items'] );
				$response->header( 'X-WP-Total', (string) $result['total'] );
				$response->header( 'X-WP-TotalPages', (string) (int) ceil( $result['total'] / max( 1, $per_page ) ) );
				return $response;
			}
		);
	}

	public function annualSummary( WP_REST_Request $request ): array|WP_Error {
		return $this->guard( fn(): array => $this->finance->annualSummary( (int) $request['year'] ) );
	}

	public function annualExport( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->guard(
			function () use ( $request ): WP_REST_Response {
				$year = (int) $request['year'];
				$csv  = $this->finance->annualCsv( $year );
				add_filter( 'rest_pre_serve_request', array( $this, 'serveAnnualExport' ), 10, 3 );
				$response = new WP_REST_Response( $csv );
				$response->header( 'Content-Type', 'text/csv; charset=utf-8' );
				$response->header( 'Content-Disposition', sprintf( 'attachment; filename="assomanager-finances-%04d.csv"', $year ) );
				$response->header( 'Cache-Control', 'private, no-store' );
				return $response;
			}
		);
	}

	/**
	 * Serve this route's CSV bytes without WordPress REST JSON serialization.
	 *
	 * @param mixed           $served Whether another filter has already served the response.
	 * @param mixed           $result REST response.
	 * @param WP_REST_Request $request Current request.
	 */
	public function serveAnnualExport( mixed $served, mixed $result, WP_REST_Request $request ): bool {
		if ( $served || '/assomanager/v1/finance/annual-export' !== $request->get_route() || ! $result instanceof WP_REST_Response || ! is_string( $result->get_data() ) ) {
			return (bool) $served;
		}
		echo $result->get_data();
		return true;
	}

	public function record( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$result = $this->guard( fn(): array => $this->finance->record( $this->body( $request ) ) );
		return $result instanceof WP_Error ? $result : new WP_REST_Response( $result, 201 );
	}

	/**
	 * Run a handler and keep unexpected errors opaque.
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

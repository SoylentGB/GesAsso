<?php
/**
 * Authorized download route.
 *
 * @package AssoManager
 */

namespace AssoManager\Rest;

use AssoManager\Files\FileAccessService;
use Throwable;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Streams authorized private files.
 */
final class FileController {
	/**
	 * Compose the controller.
	 *
	 * @param FileAccessService $files Authorized file access.
	 */
	public function __construct( private FileAccessService $files ) {}

	/** Register the route on rest_api_init. */
	public function register(): void {
		register_rest_route(
			'assomanager/v1',
			'/files/(?P<type>[a-z0-9]+(?:-[a-z0-9]+)*)/(?P<id>[1-9][0-9]{0,17})',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'download' ),
				'permission_callback' => array( $this, 'permission' ),
			)
		);
	}

	/**
	 * Require an authenticated session; the resource is checked by the service.
	 *
	 * @return bool|WP_Error
	 */
	public function permission(): bool|WP_Error {
		return get_current_user_id() > 0 ? true : new WP_Error( 'rest_not_logged_in', 'Authentication required.', array( 'status' => 401 ) );
	}

	/**
	 * Prepare a binary response for an authorized file.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function download( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$params = $request->get_url_params();
		try {
			$file = $this->files->open( get_current_user_id(), (string) $params['type'], (int) $params['id'] );
		} catch ( Throwable $error ) {
			return new WP_Error( 'asm_error', 'Unable to retrieve the file.', array( 'status' => 500 ) );
		}
		if ( null === $file ) {
			return new WP_Error( 'asm_file_not_found', 'File not found.', array( 'status' => 404 ) );
		}
		$response = new WP_REST_Response( null );
		$fallback = (string) preg_replace( '/[^A-Za-z0-9._-]/', '_', $file['filename'] );
		$response->header( 'Content-Type', $file['mime_type'] );
		$response->header( 'Content-Length', (string) $file['size'] );
		$response->header( 'Content-Disposition', 'attachment; filename="' . $fallback . '"; filename*=UTF-8\'\'' . rawurlencode( $file['filename'] ) );
		$response->header( 'Cache-Control', 'private, no-store' );
		$response->header( 'X-Content-Type-Options', 'nosniff' );
		add_filter(
			'rest_pre_serve_request',
			static function ( $served, $result, $current ) use ( $response, $file ) {
				if ( $served || $result !== $response || 'HEAD' === $current->get_method() ) {
					return $served;
				}
				fpassthru( $file['stream'] );
				fclose( $file['stream'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Private read stream.
				return true;
			},
			10,
			3
		);
		return $response;
	}
}

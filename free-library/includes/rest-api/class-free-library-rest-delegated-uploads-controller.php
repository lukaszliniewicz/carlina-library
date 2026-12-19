<?php
/**
 * App-controlled, revocable byte forwarding for delegated uploads.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** A signed narrow upload URL never becomes a native REST identity. */
final class Free_Library_REST_Delegated_Uploads_Controller {
	/**
	 * Canonical Library namespace.
	 *
	 * @var string
	 */
	private string $namespace;

	/** Reuse the native REST namespace. */
	public function __construct() {
		$this->namespace = Free_Library_REST_API::instance()->get_namespace();
	}

	/** Register the finite PUT endpoint and response hardening. */
	public function register_routes(): void {
		register_rest_route(
			$this->namespace,
			'/uploads/delegated/(?P<upload_id>[a-f0-9]{64})',
			array(
				array(
					'methods'             => 'PUT',
					'callback'            => array( $this, 'transfer' ),
					'permission_callback' => array( $this, 'check_permissions' ),
				),
			)
		);
		add_filter( 'rest_post_dispatch', array( $this, 'harden_response' ), 10, 3 );
	}

	/**
	 * Reprove signed session and current authority without forwarding bytes.
	 *
	 * @param WP_REST_Request $request Current native request.
	 * @return true|WP_Error
	 */
	public function check_permissions( WP_REST_Request $request ): bool|WP_Error {
		$capability = $request->get_param( 'upload_cap' );
		if ( ! is_string( $capability ) ) {
			return new WP_Error( 'free_library_delegated_upload_denied', 'This upload is no longer authorized.', array( 'status' => 403 ) );
		}
		$result = ( new Free_Library_Delegated_Upload_Service() )->authorize( (string) ( $request->get_url_params()['upload_id'] ?? '' ), $capability );
		return is_wp_error( $result ) ? $result : true;
	}

	/**
	 * Reverify again at the actual transfer boundary, then forward bounded bytes.
	 *
	 * @param WP_REST_Request $request Current native request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function transfer( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$capability = $request->get_param( 'upload_cap' );
		if ( ! is_string( $capability ) ) {
			return new WP_Error( 'free_library_delegated_upload_denied', 'This upload is no longer authorized.', array( 'status' => 403 ) );
		}
		return ( new Free_Library_Delegated_Upload_Service() )->forward(
			(string) ( $request->get_url_params()['upload_id'] ?? '' ),
			$capability,
			(string) $request->get_header( 'Content-Range' ),
			$request->get_body()
		);
	}

	/**
	 * Credential-bearing URLs and provider status must never be publicly cached.
	 *
	 * @param mixed           $response REST response.
	 * @param WP_REST_Server  $server Native server.
	 * @param WP_REST_Request $request Current request.
	 * @return mixed
	 */
	public function harden_response( $response, $server, WP_REST_Request $request ): mixed {
		unset( $server );
		if ( $response instanceof WP_REST_Response && 1 === preg_match( '~^/free-library/v1/uploads/delegated/[a-f0-9]{64}$~D', $request->get_route() ) ) {
			$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0' );
			$response->header( 'Pragma', 'no-cache' );
			$response->header( 'Referrer-Policy', 'no-referrer' );
			$response->header( 'X-Content-Type-Options', 'nosniff' );
		}
		return $response;
	}
}

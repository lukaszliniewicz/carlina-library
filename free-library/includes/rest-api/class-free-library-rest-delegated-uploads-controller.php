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
		register_rest_route(
			$this->namespace,
			'/uploads/sent-files',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'expect_file' ),
					'permission_callback' => array( $this, 'expect_permissions_check' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/uploads/sent-files/(?P<id>[0-9a-f]{32})',
			array(
				array(
					'methods'             => 'PUT',
					'callback'            => array( $this, 'take_file' ),
					'permission_callback' => array( $this, 'sent_file_permissions_check' ),
				),
			)
		);
		add_filter( 'rest_post_dispatch', array( $this, 'harden_response' ), 10, 3 );
	}

	/**
	 * Whether the current user may upload files; the ordinary upload decides, and before the first byte is taken.
	 */
	public function expect_permissions_check(): bool {
		return is_user_logged_in() && ( new Free_Library_REST_Uploads_Controller() )->may_send_files();
	}

	/**
	 * Make an address to which an agent sends one file.
	 *
	 * @param WP_REST_Request $request Request with file_name, file_size, and sha256 and auto_select_cover if wanted.
	 * @return WP_REST_Response|WP_Error
	 */
	public function expect_file( WP_REST_Request $request ) {
		$name   = $request->get_param( 'file_name' );
		$size   = $request->get_param( 'file_size' );
		$sha256 = $request->get_param( 'sha256' );
		$place  = ( new Free_Library_Sent_Files() )->expect(
			get_current_user_id(),
			is_string( $name ) ? $name : '',
			is_int( $size ) ? $size : 0,
			null === $sha256 ? '' : ( is_string( $sha256 ) ? $sha256 : 'none' ),
			true === $request->get_param( 'auto_select_cover' )
		);
		return is_wp_error( $place ) ? $place : new WP_REST_Response( $place, 201 );
	}

	/**
	 * Whether the address is good and the connection that asked for it still is.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public function sent_file_permissions_check( WP_REST_Request $request ) {
		$note = ( new Free_Library_Sent_Files() )->may( (string) $request->get_url_params()['id'], self::key( $request ) );
		return is_wp_error( $note ) ? $note : true;
	}

	/**
	 * Take a file or a piece of it.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function take_file( WP_REST_Request $request ) {
		return ( new Free_Library_Sent_Files() )->take( (string) $request->get_url_params()['id'], self::key( $request ), (string) $request->get_header( 'Content-Range' ), $request->get_body() );
	}

	/**
	 * The key in the address.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	private static function key( WP_REST_Request $request ): string {
		$key = $request->get_query_params()['upload_cap'] ?? '';
		return is_string( $key ) ? $key : '';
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
		if ( $response instanceof WP_REST_Response && 1 === preg_match( '~^/free-library/v1/uploads/(?:delegated/[a-f0-9]{64}|sent-files(?:/[0-9a-f]{32})?)$~D', $request->get_route() ) ) {
			$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0' );
			$response->header( 'Pragma', 'no-cache' );
			$response->header( 'Referrer-Policy', 'no-referrer' );
			$response->header( 'X-Content-Type-Options', 'nosniff' );
		}
		return $response;
	}
}

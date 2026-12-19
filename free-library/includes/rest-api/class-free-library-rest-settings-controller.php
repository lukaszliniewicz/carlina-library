<?php
/**
 * Administrator settings REST controller.
 *
 * @package Free_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Administrator settings REST boundary.
 */
final class Free_Library_REST_Settings_Controller extends WP_REST_Controller {

	/**
	 * Plugin REST namespace selected by the registration facade.
	 *
	 * @var string
	 */
	protected $namespace;

	/**
	 * Select the namespace without initializing settings or providers.
	 */
	public function __construct() {
		if ( ! class_exists( 'Free_Library_REST_API' ) ) {
			$this->namespace = 'free-library/v1';
			return;
		}
		$this->namespace = Free_Library_REST_API::instance()->get_namespace();
	}

	/**
	 * Register administrator settings reads and managed actions.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/settings',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_settings' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'update_settings' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/settings/google',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'google_action' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/settings/encryption-key',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'encryption_key_action' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
			)
		);
	}

	/**
	 * Require an authenticated administrator.
	 *
	 * @return true|WP_Error
	 */
	public function permissions_check() {
		if ( function_exists( 'is_user_logged_in' ) && ! is_user_logged_in() ) {
			return new WP_Error( 'rest_not_logged_in', __( 'Authentication is required.', 'free-library' ), array( 'status' => 401 ) );
		}
		if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'rest_forbidden', __( 'You are not allowed to manage Library settings.', 'free-library' ), array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * Read the administrator settings snapshot.
	 *
	 * @param mixed $request REST request, unused by this read.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_settings( $request = null ) {
		$permission = $this->permissions_check();
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		return $this->respond( Free_Library_Settings_Service::read() );
	}

	/**
	 * Apply a revision-checked settings update.
	 *
	 * @param mixed $request REST request or raw settings payload.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_settings( $request ) {
		$permission = $this->permissions_check();
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		return $this->respond( Free_Library_Settings_Service::update( $this->payload( $request ) ) );
	}

	/**
	 * Run an explicit managed Google provider action.
	 *
	 * @param mixed $request REST request or raw provider-action payload.
	 * @return WP_REST_Response|WP_Error
	 */
	public function google_action( $request ) {
		$permission = $this->permissions_check();
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		return $this->respond( Free_Library_Settings_Service::google_action( $this->payload( $request ) ) );
	}

	/**
	 * Run an explicit managed encryption-key action.
	 *
	 * @param mixed $request REST request or raw key-action payload.
	 * @return WP_REST_Response|WP_Error
	 */
	public function encryption_key_action( $request ) {
		$permission = $this->permissions_check();
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		return $this->respond( Free_Library_Settings_Service::encryption_key_action( $this->payload( $request ) ) );
	}

	/**
	 * Extract a raw array for the service's finite input validation.
	 *
	 * @param mixed $request REST request or raw payload.
	 * @return array<array-key,mixed> Unvalidated keys and values.
	 */
	private function payload( $request ) {
		if ( is_object( $request ) && method_exists( $request, 'get_json_params' ) ) {
			$params = $request->get_json_params();
			return is_array( $params ) ? $params : array();
		}
		return is_array( $request ) ? $request : array();
	}

	/**
	 * Convert a service result to a private, uncached REST response.
	 *
	 * @param array<string,mixed>|WP_Error $result Service snapshot or error.
	 * @return WP_REST_Response
	 */
	private function respond( $result ) {
		if ( is_wp_error( $result ) ) {
			if ( function_exists( 'rest_convert_error_to_response' ) ) {
				$response = rest_convert_error_to_response( $result );
			} else {
				$data     = $result->get_error_data();
				$status   = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 500;
				$response = new WP_REST_Response(
					array(
						'code'    => $result->get_error_code(),
						'message' => $result->get_error_message(),
					),
					$status
				);
			}
			$this->private_headers( $response );
			return $response;
		}

		$response = new WP_REST_Response( $result, 200 );
		$this->private_headers( $response );
		return $response;
	}

	/**
	 * Apply the existing private response cache headers.
	 *
	 * @param object $response Response that may expose a header method.
	 * @return void
	 */
	private function private_headers( $response ) {
		if ( ! method_exists( $response, 'header' ) ) {
			return;
		}
		$response->header( 'Cache-Control', 'private, no-store, max-age=0' );
		$response->header( 'Pragma', 'no-cache' );
		$response->header( 'Expires', '0' );
	}
}

<?php
/**
 * Public quick-filter state and approved-editor configuration command.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Neutral REST boundary for the fixed quick-filter service. */
final class Free_Library_REST_Quick_Filters_Controller extends WP_REST_Controller {
	/**
	 * Existing Library REST namespace.
	 *
	 * @var string
	 */
	protected $namespace;

	/** Select only the namespace, without reading or creating configuration. */
	public function __construct() {
		$this->namespace = class_exists( 'Free_Library_REST_API' ) ? Free_Library_REST_API::instance()->get_namespace() : 'free-library/v1';
	}

	/**
	 * Register public reads and approved-editor writes on the neutral resource.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/quick-filters',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_quick_filters' ),
					'permission_callback' => '__return_true',
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'update_quick_filters' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
			)
		);
	}

	/**
	 * Preserve approved-editor or administrator catalogue authority.
	 *
	 * @return true|WP_Error Finite authority decision.
	 */
	public function permissions_check() {
		try {
			if ( ! free_library_is_editor_or_admin() ) {
				return new WP_Error( 'quick_filters_forbidden', __( 'You do not have permission to change quick filters.', 'free-library' ), array( 'status' => 403 ) );
			}
		} catch ( Throwable $error ) {
			return new WP_Error( 'quick_filters_unavailable', __( 'Quick-filter settings are temporarily unavailable.', 'free-library' ), array( 'status' => 503 ) );
		}
		return true;
	}

	/**
	 * Read the complete public state without persistent initialization.
	 *
	 * @return WP_REST_Response|WP_Error Admitted public state or refusal.
	 */
	public function get_quick_filters() {
		$state = Free_Library_Quick_Filter_Service::read();
		return is_wp_error( $state ) ? $state : new WP_REST_Response( $state, 200 );
	}

	/**
	 * Apply only the service's revisioned complete replacement command.
	 *
	 * @param WP_REST_Request $request Native REST request.
	 * @return WP_REST_Response|WP_Error Confirmed state or finite refusal.
	 */
	public function update_quick_filters( $request ) {
		$permission = $this->permissions_check();
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		$state = Free_Library_Quick_Filter_Service::update( $request->get_params() );
		return is_wp_error( $state ) ? $state : new WP_REST_Response( $state, 200 );
	}
}

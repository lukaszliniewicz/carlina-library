<?php
/**
 * REST API controller for protected setup and adoption operations.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles the protected REST routes for setup state and adoption.
 */
class Free_Library_REST_Setup_Controller extends WP_REST_Controller {
	/**
	 * REST namespace used by the registered setup routes.
	 *
	 * @var string
	 */
	protected $namespace;

	/**
	 * Service class used to read and replace setup state.
	 *
	 * @var class-string<Free_Library_Setup_State>
	 */
	protected $service;

	/**
	 * Initializes the route namespace and setup-state service class.
	 */
	public function __construct() {
		$this->namespace = Free_Library_REST_API::instance()->get_namespace();
		$this->service   = 'Free_Library_Setup_State';
	}

	/**
	 * Registers the setup and adoption REST routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/setup/state',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_state' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
				array(
					'methods'             => 'PUT',
					'callback'            => array( $this, 'replace_state' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/setup/presentation',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_presentation' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
				array(
					'methods'             => 'PUT',
					'callback'            => array( $this, 'replace_presentation' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/setup/presets',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_presets' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/setup/exposure-preview',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'preview_exposure' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/setup/catalogue-page-candidates',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_catalogue_page_candidates' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/setup/role-capability-candidates',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_role_capability_candidates' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/setup/adoption',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_adoption_status' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/setup/adoption/preview',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'preview_adoption' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/setup/adoption/confirm',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'confirm_adoption' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/setup/adoption/apply-visibility',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'apply_adoption_visibility' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/setup/adoption/rollback-visibility',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'rollback_adoption_visibility' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/setup/adoption/prepare-catalogue-page',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'prepare_adoption_catalogue_page' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/setup/adoption/prepare-role-capabilities',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'prepare_adoption_role_capabilities' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/setup/adoption/apply-role-capabilities',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'apply_adoption_role_capabilities' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/setup/adoption/rollback-role-capabilities',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'rollback_adoption_role_capabilities' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/setup/adoption/apply-catalogue-page',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'apply_adoption_catalogue_page' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/setup/adoption/rollback-catalogue-page',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'rollback_adoption_catalogue_page' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/setup/adoption/archive-drifted',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'archive_drifted_adoption' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/setup/adoption/finalize',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'finalize_adoption' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/setup/adoption/abandon',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'abandon_adoption' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/setup/adoption/resume-visibility',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'resume_adoption_visibility' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/setup/adoption/resume-catalogue-page',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'resume_adoption_catalogue_page' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/setup/adoption/resume-role-capabilities',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'resume_adoption_role_capabilities' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/setup/run',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_run' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'run_setup' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
			)
		);
	}

	/**
	 * Checks whether the current user may manage setup.
	 *
	 * @return true|WP_Error True when access is allowed, or an error when it is denied.
	 */
	public function permissions_check() {
		if ( function_exists( 'is_user_logged_in' ) && ! is_user_logged_in() ) {
			return new WP_Error( 'rest_not_logged_in', __( 'Authentication is required.', 'free-library' ), array( 'status' => 401 ) );
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'rest_forbidden', __( 'You are not allowed to manage setup.', 'free-library' ), array( 'status' => 403 ) );
		}

		return true;
	}

	/**
	 * Returns the current setup state.
	 *
	 * @return WP_REST_Response|WP_Error Response containing the setup state, or an error.
	 */
	public function get_state() {
		$permission = $this->permissions_check();
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}

		$state = call_user_func( array( $this->service, 'read' ) );
		return is_wp_error( $state ) ? $state : new WP_REST_Response( $state, 200 );
	}

	/**
	 * Returns where the setup stands.
	 *
	 * @return WP_REST_Response|WP_Error Response containing the standing, or an error.
	 */
	public function get_run() {
		$permission = $this->permissions_check();
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}

		$status = Free_Library_Setup_Run::status();
		return is_wp_error( $status ) ? $status : new WP_REST_Response( $status, 200 );
	}

	/**
	 * Sets the library up from one set of answers.
	 *
	 * @param mixed $request REST request or raw request payload.
	 * @return WP_REST_Response|WP_Error Response containing the standing afterwards, or an error.
	 */
	public function run_setup( $request ) {
		$permission = $this->permissions_check();
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}

		$answers = is_object( $request ) && method_exists( $request, 'get_json_params' ) ? $request->get_json_params() : $request;
		$status  = Free_Library_Setup_Run::run( is_array( $answers ) ? $answers : array(), get_current_user_id() );
		return is_wp_error( $status ) ? $status : new WP_REST_Response( $status, 200 );
	}

	/**
	 * Returns the current public-presentation settings.
	 *
	 * @return WP_REST_Response|WP_Error Response containing the settings, or an error.
	 */
	public function get_presentation() {
		$permission = $this->permissions_check();
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}

		$presentation = Free_Library_Public_Presentation::read();
		return is_wp_error( $presentation ) ? $presentation : new WP_REST_Response( $presentation, 200 );
	}

	/**
	 * Replaces the public-presentation settings.
	 *
	 * @param mixed $request REST request or raw request payload.
	 * @return WP_REST_Response|WP_Error Response containing the saved settings, or an error.
	 */
	public function replace_presentation( $request ) {
		$permission = $this->permissions_check();
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}

		$payload      = is_object( $request ) && method_exists( $request, 'get_json_params' ) ? $request->get_json_params() : $request;
		$presentation = Free_Library_Public_Presentation::replace( $payload );
		if ( is_wp_error( $presentation ) ) {
			return $presentation;
		}
		// The optional content-language plugin re-reads the declared site text
		// rather than keeping a stale copy of the heading and summary.
		do_action( 'iarf_site_text_changed', Free_Library_Public_Presentation::SITE_TEXT_GROUP );
		return new WP_REST_Response( $presentation, 200 );
	}

	/**
	 * Returns the setup preset schema.
	 *
	 * @return WP_REST_Response|WP_Error Response containing the schema, or an error.
	 */
	public function get_presets() {
		$permission = $this->permissions_check();
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}

		return new WP_REST_Response( Free_Library_Preset_Contract::get_schema(), 200 );
	}

	/**
	 * Builds an exposure preview from a REST request.
	 *
	 * @param WP_REST_Request $request Request containing the exposure-preview parameters.
	 * @return WP_REST_Response|WP_Error Response containing the preview, or an error.
	 */
	public function preview_exposure( $request ) {
		$permission = $this->permissions_check();
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}

		$preview = Free_Library_Exposure_Preview::preview( $request->get_json_params() );
		$status  = ! empty( $preview['preview_ready'] ) ? 200 : 400;

		return new WP_REST_Response( $preview, $status );
	}

	/**
	 * Returns candidate catalogue pages for setup adoption.
	 *
	 * @return WP_REST_Response|WP_Error Response containing the candidates, or an error.
	 */
	public function get_catalogue_page_candidates() {
		$permission = $this->permissions_check();
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		$result = Free_Library_Setup_Adoption_Page::candidates();
		return is_wp_error( $result ) ? $result : new WP_REST_Response( $result, 200 );
	}

	/**
	 * Returns role-capability candidates for a preset.
	 *
	 * @param mixed $request Request value used to obtain an optional preset ID.
	 * @return WP_REST_Response|WP_Error Response containing the candidates, or an error.
	 */
	public function get_role_capability_candidates( $request ) {
		$permission = $this->permissions_check();
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		$preset_id = is_object( $request ) && method_exists( $request, 'get_param' ) ? $request->get_param( 'preset_id' ) : null;
		$result    = Free_Library_Setup_Adoption_Service::role_candidates( $preset_id );
		return is_wp_error( $result ) ? $result : new WP_REST_Response( $result, 200 );
	}

	/**
	 * Returns the current setup-adoption status.
	 *
	 * @return WP_REST_Response|WP_Error Response containing the status, or an error.
	 */
	public function get_adoption_status() {
		$permission = $this->permissions_check();
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}

		$status = Free_Library_Setup_Adoption_Service::status();
		return is_wp_error( $status ) ? $status : new WP_REST_Response( $status, 200 );
	}

	/**
	 * Previews the requested setup adoption.
	 *
	 * @param mixed $request REST request or raw request payload.
	 * @return WP_REST_Response|WP_Error Response containing the preview, or an error.
	 */
	public function preview_adoption( $request ) {
		$permission = $this->permissions_check();
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}

		$payload = is_object( $request ) && method_exists( $request, 'get_json_params' ) ? $request->get_json_params() : $request;
		$preview = Free_Library_Setup_Adoption_Service::preview( $payload );
		return is_wp_error( $preview ) ? $preview : new WP_REST_Response( $preview, 200 );
	}

	/**
	 * Confirms the requested setup adoption.
	 *
	 * @param mixed $request REST request or raw request payload.
	 * @return WP_REST_Response|WP_Error Response containing the confirmation, or an error.
	 */
	public function confirm_adoption( $request ) {
		$permission = $this->permissions_check();
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		$payload      = is_object( $request ) && method_exists( $request, 'get_json_params' ) ? $request->get_json_params() : $request;
		$confirmation = Free_Library_Setup_Adoption_Service::confirm( $payload );
		return is_wp_error( $confirmation ) ? $confirmation : new WP_REST_Response( $confirmation, 200 );
	}

	/**
	 * Applies the setup-adoption visibility change.
	 *
	 * @param mixed $request REST request or raw request payload.
	 * @return WP_REST_Response|WP_Error Response containing the result, or an error.
	 */
	public function apply_adoption_visibility( $request ) {
		$permission = $this->permissions_check();
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		$payload = is_object( $request ) && method_exists( $request, 'get_json_params' ) ? $request->get_json_params() : $request;
		$result  = Free_Library_Setup_Adoption_Service::apply_visibility( $payload );
		return is_wp_error( $result ) ? $result : new WP_REST_Response( $result, 200 );
	}

	/**
	 * Rolls back setup-adoption visibility.
	 *
	 * @param mixed $request REST request or raw request payload.
	 * @return WP_REST_Response|WP_Error Response containing the result, or an error.
	 */
	public function rollback_adoption_visibility( $request ) {
		$permission = $this->permissions_check();
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		$payload = is_object( $request ) && method_exists( $request, 'get_json_params' ) ? $request->get_json_params() : $request;
		$result  = Free_Library_Setup_Adoption_Service::rollback_visibility( $payload );
		return is_wp_error( $result ) ? $result : new WP_REST_Response( $result, 200 );
	}

	/**
	 * Prepares adoption of the catalogue page.
	 *
	 * @param mixed $request REST request or raw request payload.
	 * @return WP_REST_Response|WP_Error Response containing the result, or an error.
	 */
	public function prepare_adoption_catalogue_page( $request ) {
		$permission = $this->permissions_check();
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		$payload = is_object( $request ) && method_exists( $request, 'get_json_params' ) ? $request->get_json_params() : $request;
		$result  = Free_Library_Setup_Adoption_Service::prepare_catalogue_page( $payload );
		return is_wp_error( $result ) ? $result : new WP_REST_Response( $result, 200 );
	}

	/**
	 * Prepares adoption of role capabilities.
	 *
	 * @param mixed $request REST request or raw request payload.
	 * @return WP_REST_Response|WP_Error Response containing the result, or an error.
	 */
	public function prepare_adoption_role_capabilities( $request ) {
		$permission = $this->permissions_check();
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		$payload = is_object( $request ) && method_exists( $request, 'get_json_params' ) ? $request->get_json_params() : $request;
		$result  = Free_Library_Setup_Adoption_Service::prepare_role_capabilities( $payload );
		return is_wp_error( $result ) ? $result : new WP_REST_Response( $result, 200 );
	}

	/**
	 * Applies adopted role capabilities.
	 *
	 * @param mixed $request REST request or raw request payload.
	 * @return WP_REST_Response|WP_Error Response containing the result, or an error.
	 */
	public function apply_adoption_role_capabilities( $request ) {
		$permission = $this->permissions_check();
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		$payload = is_object( $request ) && method_exists( $request, 'get_json_params' ) ? $request->get_json_params() : $request;
		$result  = Free_Library_Setup_Adoption_Service::apply_role_capabilities( $payload );
		return is_wp_error( $result ) ? $result : new WP_REST_Response( $result, 200 );
	}

	/**
	 * Rolls back adopted role capabilities.
	 *
	 * @param mixed $request REST request or raw request payload.
	 * @return WP_REST_Response|WP_Error Response containing the result, or an error.
	 */
	public function rollback_adoption_role_capabilities( $request ) {
		$permission = $this->permissions_check();
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		$payload = is_object( $request ) && method_exists( $request, 'get_json_params' ) ? $request->get_json_params() : $request;
		$result  = Free_Library_Setup_Adoption_Service::rollback_role_capabilities( $payload );
		return is_wp_error( $result ) ? $result : new WP_REST_Response( $result, 200 );
	}

	/**
	 * Applies adoption of the catalogue page.
	 *
	 * @param mixed $request REST request or raw request payload.
	 * @return WP_REST_Response|WP_Error Response containing the result, or an error.
	 */
	public function apply_adoption_catalogue_page( $request ) {
		$permission = $this->permissions_check();
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		$payload = is_object( $request ) && method_exists( $request, 'get_json_params' ) ? $request->get_json_params() : $request;
		$result  = Free_Library_Setup_Adoption_Service::apply_catalogue_page( $payload );
		return is_wp_error( $result ) ? $result : new WP_REST_Response( $result, 200 );
	}

	/**
	 * Rolls back adoption of the catalogue page.
	 *
	 * @param mixed $request REST request or raw request payload.
	 * @return WP_REST_Response|WP_Error Response containing the result, or an error.
	 */
	public function rollback_adoption_catalogue_page( $request ) {
		$permission = $this->permissions_check();
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		$payload = is_object( $request ) && method_exists( $request, 'get_json_params' ) ? $request->get_json_params() : $request;
		$result  = Free_Library_Setup_Adoption_Service::rollback_catalogue_page( $payload );
		return is_wp_error( $result ) ? $result : new WP_REST_Response( $result, 200 );
	}

	/**
	 * Archives the drifted setup-adoption record.
	 *
	 * @param mixed $request REST request or raw request payload.
	 * @return WP_REST_Response|WP_Error Response containing the result, or an error.
	 */
	public function archive_drifted_adoption( $request ) {
		$permission = $this->permissions_check();
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		$payload = is_object( $request ) && method_exists( $request, 'get_json_params' ) ? $request->get_json_params() : $request;
		$result  = Free_Library_Setup_Adoption_Service::archive_drifted( $payload );
		return is_wp_error( $result ) ? $result : new WP_REST_Response( $result, 200 );
	}

	/**
	 * Finalizes the requested setup adoption.
	 *
	 * @param mixed $request REST request or raw request payload.
	 * @return WP_REST_Response|WP_Error Response containing the result, or an error.
	 */
	public function finalize_adoption( $request ) {
		$permission = $this->permissions_check();
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		$payload = is_object( $request ) && method_exists( $request, 'get_json_params' ) ? $request->get_json_params() : $request;
		$result  = Free_Library_Setup_Adoption_Service::finalize( $payload );
		return is_wp_error( $result ) ? $result : new WP_REST_Response( $result, 200 );
	}

	/**
	 * Abandons a previewed or planned adoption that has no applied stage.
	 *
	 * @param mixed $request REST request or raw request payload.
	 * @return WP_REST_Response|WP_Error Response containing the terminal summary, or an error.
	 */
	public function abandon_adoption( $request ) {
		$permission = $this->permissions_check();
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		$payload = is_object( $request ) && method_exists( $request, 'get_json_params' ) ? $request->get_json_params() : $request;
		$result  = Free_Library_Setup_Adoption_Service::abandon( $payload );
		return is_wp_error( $result ) ? $result : new WP_REST_Response( $result, 200 );
	}

	/**
	 * Resumes setup-adoption visibility work.
	 *
	 * @param mixed $request REST request or raw request payload.
	 * @return WP_REST_Response|WP_Error Response containing the result, or an error.
	 */
	public function resume_adoption_visibility( $request ) {
		$permission = $this->permissions_check();
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		$payload = is_object( $request ) && method_exists( $request, 'get_json_params' ) ? $request->get_json_params() : $request;
		$result  = Free_Library_Setup_Adoption_Service::resume_visibility( $payload );
		return is_wp_error( $result ) ? $result : new WP_REST_Response( $result, 200 );
	}

	/**
	 * Resumes setup-adoption catalogue-page work.
	 *
	 * @param mixed $request REST request or raw request payload.
	 * @return WP_REST_Response|WP_Error Response containing the result, or an error.
	 */
	public function resume_adoption_catalogue_page( $request ) {
		$permission = $this->permissions_check();
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		$payload = is_object( $request ) && method_exists( $request, 'get_json_params' ) ? $request->get_json_params() : $request;
		$result  = Free_Library_Setup_Adoption_Service::resume_catalogue_page( $payload );
		return is_wp_error( $result ) ? $result : new WP_REST_Response( $result, 200 );
	}

	/**
	 * Resumes setup-adoption role-capability work.
	 *
	 * @param mixed $request REST request or raw request payload.
	 * @return WP_REST_Response|WP_Error Response containing the result, or an error.
	 */
	public function resume_adoption_role_capabilities( $request ) {
		$permission = $this->permissions_check();
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		$payload = is_object( $request ) && method_exists( $request, 'get_json_params' ) ? $request->get_json_params() : $request;
		$result  = Free_Library_Setup_Adoption_Service::resume_role_capabilities( $payload );
		return is_wp_error( $result ) ? $result : new WP_REST_Response( $result, 200 );
	}

	/**
	 * Replaces setup state from the supplied request.
	 *
	 * @param mixed $request REST request or raw request payload.
	 * @return WP_REST_Response|WP_Error Response containing the saved state, or an error.
	 */
	public function replace_state( $request ) {
		$permission = $this->permissions_check();
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}

		$payload = is_object( $request ) && method_exists( $request, 'get_json_params' ) ? $request->get_json_params() : $request;
		$state   = call_user_func( array( $this->service, 'replace' ), $payload );
		return is_wp_error( $state ) ? $state : new WP_REST_Response( $state, 200 );
	}
}

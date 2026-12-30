<?php
/**
 * REST routes for looking people up and picking what to take (ADR-0228).
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/services/class-free-library-people-lookup.php';
require_once dirname( __DIR__ ) . '/core/class-free-library-people-lookup-store.php';
require_once dirname( __DIR__ ) . '/core/class-free-library-people-lookup-job-handler.php';
if ( ! class_exists( 'Free_Library_Policy_Service' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-policy-service.php';
}

/**
 * Owns the people lookup routes.
 */
class Free_Library_REST_People_Lookup_Controller {
	/**
	 * REST namespace supplied by the REST API component.
	 *
	 * @var mixed
	 */
	protected $namespace;

	/**
	 * REST route base for author endpoints.
	 *
	 * @var string
	 */
	protected $rest_base = 'authors';

	/** Initialize the controller's namespace. */
	public function __construct() {
		$this->namespace = Free_Library_REST_API::instance()->get_namespace();
	}

	/**
	 * Register every people lookup route.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>\d+)/lookup',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'look' ),
					'permission_callback' => array( $this, 'check_editor_admin_caps' ),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'dismiss' ),
					'permission_callback' => array( $this, 'check_editor_admin_caps' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>\d+)/lookup/take',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'take' ),
					'permission_callback' => array( $this, 'check_editor_admin_caps' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/people-lookup',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'status' ),
					'permission_callback' => array( $this, 'check_editor_admin_caps' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'control' ),
					'permission_callback' => array( $this, 'check_admin_caps' ),
				),
			)
		);
	}

	/**
	 * Whether the current user may edit authors, as for PUT /authors/{id}.
	 *
	 * @return bool
	 */
	public function check_editor_admin_caps(): bool {
		return free_library_is_editor_or_admin();
	}

	/**
	 * Whether the current user is an administrator.
	 *
	 * @return bool
	 */
	public function check_admin_caps(): bool {
		return function_exists( 'current_user_can' ) && current_user_can( 'manage_options' );
	}

	/**
	 * Look up one author and keep what was found for an hour.
	 *
	 * @param WP_REST_Request $request Request carrying the author ID, and `suggested` when the stored suggestion is enough.
	 * @return WP_REST_Response|WP_Error
	 */
	public function look( $request ) {
		if ( ! Free_Library_People_Lookup::enabled() ) {
			return Free_Library_People_Lookup::off_error();
		}
		$id = (int) $request->get_param( 'id' );
		if ( ! Free_Library_Policy_Service::tells_of_author( $id ) ) {
			return Free_Library_People_Lookup::missing();
		}
		$result = ( new Free_Library_People_Lookup() )->look( $id, true === rest_sanitize_boolean( $request->get_param( 'suggested' ) ?? false ) );
		return is_wp_error( $result ) ? $result : new WP_REST_Response( $result, 200 );
	}

	/**
	 * Take chosen fields from the kept answer.
	 *
	 * @param WP_REST_Request $request Request with wikidata, take and seen.
	 * @return WP_REST_Response|WP_Error
	 */
	public function take( $request ) {
		if ( ! Free_Library_People_Lookup::enabled() ) {
			return Free_Library_People_Lookup::off_error();
		}
		$id = (int) $request->get_param( 'id' );
		if ( ! Free_Library_Policy_Service::tells_of_author( $id ) ) {
			return Free_Library_People_Lookup::missing();
		}
		$wikidata = (string) $request->get_param( 'wikidata' );
		$what     = $request->get_param( 'take' );
		$seen     = (string) $request->get_param( 'seen' );
		$result   = ( new Free_Library_People_Lookup() )->take( $id, $wikidata, is_array( $what ) ? $what : array(), $seen );
		return is_wp_error( $result ) ? $result : new WP_REST_Response( $result, 200 );
	}

	/**
	 * Put one author's suggestion away.
	 *
	 * @param WP_REST_Request $request Request carrying the author ID.
	 * @return WP_REST_Response|WP_Error
	 */
	public function dismiss( $request ) {
		if ( ! Free_Library_People_Lookup::enabled() ) {
			return Free_Library_People_Lookup::off_error();
		}
		$id = (int) $request->get_param( 'id' );
		if ( ! Free_Library_Policy_Service::tells_of_author( $id ) ) {
			return Free_Library_People_Lookup::missing();
		}
		$result = ( new Free_Library_People_Lookup() )->dismiss( $id );
		return is_wp_error( $result ) ? $result : new WP_REST_Response( array( 'dismissed' => true ), 200 );
	}

	/**
	 * How far the search for all is, with the first people who wait for somebody to choose.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function status() {
		if ( ! Free_Library_People_Lookup::enabled() ) {
			return Free_Library_People_Lookup::off_error();
		}
		$status  = Free_Library_People_Lookup_Job_Handler::status();
		$store   = new Free_Library_People_Lookup_Store();
		$waiting = $store->count_waiting();
		if ( null === $status || null === $waiting ) {
			return new WP_Error( 'people_lookup_unavailable', __( 'The lookup could not be completed.', 'free-library' ), array( 'status' => 503 ) );
		}
		$status['waiting'] = $waiting;
		$status['total']   = $waiting;
		return new WP_REST_Response( $status + array( 'suggestions' => $store->waiting() ), 200 );
	}

	/**
	 * Start or stop the search for all, and say how it stands then.
	 *
	 * @param WP_REST_Request $request Request with action start or stop.
	 * @return WP_REST_Response|WP_Error
	 */
	public function control( $request ) {
		if ( ! Free_Library_People_Lookup::enabled() ) {
			return Free_Library_People_Lookup::off_error();
		}
		$action = $request->get_param( 'action' );
		if ( 'start' !== $action && 'stop' !== $action ) {
			return new WP_Error( 'people_invalid_action', __( 'Choose start or stop.', 'free-library' ), array( 'status' => 400 ) );
		}
		$result = 'start' === $action ? Free_Library_People_Lookup_Job_Handler::start() : Free_Library_People_Lookup_Job_Handler::stop();
		if ( 'stopping' === $result['state'] ) {
			return new WP_Error( 'people_lookup_stopping', __( 'The lookup is still stopping. Try again in a moment.', 'free-library' ), array( 'status' => 409 ) );
		}
		return 'unavailable' === $result['state']
			? new WP_Error( 'people_lookup_unavailable', __( 'The lookup could not be completed.', 'free-library' ), array( 'status' => 503 ) )
			: $this->status();
	}
}

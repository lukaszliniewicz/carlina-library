<?php
/**
 * REST route for the folders that works lie in (ADR-0223).
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! trait_exists( 'Free_Library_REST_Source_Items', false ) ) {
	require_once __DIR__ . '/trait-free-library-rest-source-items.php';
}
if ( ! class_exists( 'Free_Library_Source_Folders', false ) ) {
	require_once dirname( __DIR__ ) . '/services/class-free-library-source-folders.php';
}

/** Thin transport over Free_Library_Source_Folders. */
class Free_Library_REST_Source_Folders_Controller extends WP_REST_Controller {
	use Free_Library_REST_Source_Items;

	/**
	 * Require a person who may see folders: a source manager, or an owner of a source.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return true|WP_Error
	 */
	public function manage_permissions_check( $request ) {
		unset( $request );
		if ( ! is_user_logged_in() ) {
			return new WP_Error( 'rest_not_logged_in', __( 'Authentication is required.', 'free-library' ), array( 'status' => 401 ) );
		}
		if ( ! Free_Library_Source_Folders::may_use( (int) get_current_user_id() ) ) {
			return new WP_Error( 'rest_forbidden', __( 'You do not have permission to manage sources.', 'free-library' ), array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * REST API namespace.
	 *
	 * @var string
	 */
	protected $namespace;

	/** Initialize the configured namespace. */
	public function __construct() {
		$this->namespace = Free_Library_REST_API::instance()->get_namespace();
	}

	/**
	 * Register the route.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/source-folders',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_folders' ),
					'permission_callback' => array( $this, 'manage_permissions_check' ),
				),
			)
		);
		add_filter( 'rest_post_dispatch', array( $this, 'keep_private' ), 10, 3 );
	}

	/**
	 * Mark every answer of the route private.
	 *
	 * @param mixed           $response REST response.
	 * @param WP_REST_Server  $server   Native server.
	 * @param WP_REST_Request $request  Current request.
	 * @return mixed
	 */
	public function keep_private( $response, $server, $request ) {
		unset( $server );
		if ( $response instanceof WP_REST_Response && '/' . $this->namespace . '/source-folders' === $request->get_route() ) {
			$response->header( 'Cache-Control', 'private, no-store' );
		}
		return $response;
	}

	/**
	 * Where to begin; one folder of a source; or, with `deep`, every work below that folder.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_folders( $request ) {
		$source  = $request->get_param( 'source' ) ?? '';
		$folder  = $request->get_param( 'folder' ) ?? '';
		$folders = new Free_Library_Source_Folders();
		if ( ! is_string( $source ) || ! is_string( $folder ) ) {
			return new WP_Error( 'source_folders_invalid', __( 'There is no such folder.', 'free-library' ), array( 'status' => 400 ) );
		}
		if ( '' === $source ) {
			$answer = $folders->start();
		} else {
			$answer = '1' === (string) $request->get_param( 'deep' ) ? $folders->works_below( $source, $folder ) : $folders->level( $source, $folder );
		}
		return is_wp_error( $answer ) ? $answer : new WP_REST_Response( $answer, 200 );
	}
}

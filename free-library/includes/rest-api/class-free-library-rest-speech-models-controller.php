<?php
/**
 * REST routes with which an administrator gets and removes language packs for speech (ADR-0234).
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/services/class-free-library-speech-models.php';

/** Owns the routes of the language packs for speech. */
class Free_Library_REST_Speech_Models_Controller {
	/**
	 * REST namespace supplied by the REST API component.
	 *
	 * @var mixed
	 */
	protected $namespace;

	/** Initialize the controller's namespace. */
	public function __construct() {
		$this->namespace = Free_Library_REST_API::instance()->get_namespace();
	}

	/**
	 * Register the routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/speech-models',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'all' ),
					'permission_callback' => array( $this, 'check_admin_caps' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/speech-models/(?P<id>[a-z-]+)',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'fetch' ),
					'permission_callback' => array( $this, 'check_admin_caps' ),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'remove' ),
					'permission_callback' => array( $this, 'check_admin_caps' ),
				),
			)
		);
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
	 * Every language pack, and which of them are here.
	 *
	 * @return WP_REST_Response
	 */
	public function all(): WP_REST_Response {
		return new WP_REST_Response( array( 'packs' => ( new Free_Library_Speech_Models() )->all() ), 200 );
	}

	/**
	 * Fetch the next piece of a language pack.
	 *
	 * @param WP_REST_Request $request Request with the pack.
	 * @return WP_REST_Response|WP_Error
	 */
	public function fetch( $request ) {
		$result = ( new Free_Library_Speech_Models() )->fetch( (string) $request->get_param( 'id' ) );
		return is_wp_error( $result ) ? $result : new WP_REST_Response( $result, 200 );
	}

	/**
	 * Remove a language pack.
	 *
	 * @param WP_REST_Request $request Request with the pack.
	 * @return WP_REST_Response|WP_Error
	 */
	public function remove( $request ) {
		$id     = (string) $request->get_param( 'id' );
		$result = ( new Free_Library_Speech_Models() )->remove( $id );
		return is_wp_error( $result ) ? $result : new WP_REST_Response(
			array(
				'id'      => $id,
				'removed' => true,
			),
			200
		);
	}
}

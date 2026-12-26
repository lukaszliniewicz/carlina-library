<?php
/**
 * REST routes of editions made by machine (ADR-0209).
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Taking an edition in and publishing it need the right to edit the item; the
 * list of those that wait is for editors. No answer is ever cached.
 */
class Free_Library_REST_Editions_Controller extends WP_REST_Controller {
	/** Rows in a page, unless asked otherwise, and at most. */
	const PER_PAGE     = 50;
	const MAX_PER_PAGE = 100;

	/**
	 * REST API namespace.
	 *
	 * @var string
	 */
	protected $namespace;

	/**
	 * Route base of the list.
	 *
	 * @var string
	 */
	protected $rest_base = 'editions';

	/** Initialize the configured namespace. */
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
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_waiting' ),
					'permission_callback' => array( $this, 'editor_permissions_check' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/items/(?P<id>[\d]+)/editions',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'attach_edition' ),
					'permission_callback' => array( $this, 'edit_permissions_check' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/items/(?P<id>[\d]+)/editions/(?P<version_id>[\d]+)/publish',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'publish_edition' ),
					'permission_callback' => array( $this, 'edit_permissions_check' ),
				),
			)
		);

		// Refusals too must stay out of every cache, and they pass no callback.
		add_filter( 'rest_post_dispatch', array( $this, 'keep_private' ), 10, 3 );
	}

	/**
	 * Require an editor or administrator.
	 *
	 * @return bool
	 */
	public function editor_permissions_check() {
		return free_library_is_editor_or_admin();
	}

	/**
	 * The same right to edit the item as for its other file commands.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return true|WP_Error
	 */
	public function edit_permissions_check( $request ) {
		return ( new Free_Library_REST_Item_Files_Controller() )->edit_permissions_check( $request );
	}

	/**
	 * Mark every answer of these routes private.
	 *
	 * @param mixed           $response REST response.
	 * @param WP_REST_Server  $server   Native server.
	 * @param WP_REST_Request $request  Current request.
	 * @return mixed
	 */
	public function keep_private( $response, $server, $request ) {
		unset( $server );
		$pattern = '#^/' . preg_quote( $this->namespace, '#' ) . '/(editions|items/\d+/editions(/\d+/publish)?)$#';
		if ( $response instanceof WP_REST_Response && 1 === preg_match( $pattern, (string) $request->get_route() ) ) {
			$response->header( 'Cache-Control', 'private, no-store' );
		}
		return $response;
	}

	/**
	 * One page of the editions that wait.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_waiting( $request ) {
		$page     = self::number( $request->get_param( 'page' ) ?? 1 );
		$per_page = self::number( $request->get_param( 'per_page' ) ?? self::PER_PAGE );
		if ( $page < 1 || $per_page < 1 || $per_page > self::MAX_PER_PAGE ) {
			return new WP_Error( 'edition_invalid_request', __( 'The request is incomplete or a value in it is not valid. Check what you typed.', 'free-library' ), array( 'status' => 400 ) );
		}
		$answer = ( new Free_Library_Edition_Service() )->waiting( $page, $per_page, (int) get_current_user_id() );
		return is_wp_error( $answer ) ? $answer : new WP_REST_Response( $answer, 200 );
	}

	/**
	 * Take an edition in.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function attach_edition( $request ) {
		$body = self::body( $request );
		if ( is_wp_error( $body ) ) {
			return $body;
		}
		list( $data, $dry_run ) = $body;
		$answer                 = ( new Free_Library_Edition_Service() )->attach( (int) $request->get_param( 'id' ), $data, (int) get_current_user_id(), $dry_run );
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		return new WP_REST_Response( $answer, $dry_run || $answer['replay'] ? 200 : 201 );
	}

	/**
	 * Publish an edition.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function publish_edition( $request ) {
		$body = self::body( $request );
		if ( is_wp_error( $body ) ) {
			return $body;
		}
		list( $data, $dry_run ) = $body;
		$answer                 = ( new Free_Library_Edition_Service() )->publish( (int) $request->get_param( 'id' ), (int) $request->get_param( 'version_id' ), $data, (int) get_current_user_id(), $dry_run );
		return is_wp_error( $answer ) ? $answer : new WP_REST_Response( $answer, 200 );
	}

	/**
	 * The command and whether it is only tried.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return array{0:array<array-key,mixed>,1:bool}|WP_Error
	 */
	private static function body( $request ) {
		/** @var mixed $data WordPress hands over whatever the JSON says, a bare number too. */
		$data = $request->get_json_params();
		// A request without a JSON body has none of these.
		if ( ! $data ) {
			$data = $request->get_body_params();
		}
		$dry_run = is_array( $data ) ? ( array_key_exists( 'dry_run', $data ) ? $data['dry_run'] : false ) : null;
		if ( ! is_bool( $dry_run ) ) {
			return new WP_Error( 'edition_invalid_request', __( 'The request is incomplete or a value in it is not valid. Check what you typed.', 'free-library' ), array( 'status' => 400 ) );
		}
		unset( $data['dry_run'] );
		return array( $data, $dry_run );
	}

	/**
	 * A whole number from a request, or zero, which is refused.
	 *
	 * @param mixed $value Raw value.
	 */
	private static function number( $value ): int {
		return ( is_int( $value ) || is_string( $value ) ) && 1 === preg_match( '/^[0-9]{1,9}$/D', (string) $value ) ? (int) $value : 0;
	}
}

<?php
/**
 * REST routes for the books people keep private, for an administrator.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Own_Works', false ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-own-works.php';
}
if ( ! class_exists( 'Free_Library_Private_Works', false ) ) {
	require_once dirname( __DIR__ ) . '/services/class-free-library-private-works.php';
}
if ( ! class_exists( 'Free_Library_Accounts', false ) ) {
	require_once dirname( __DIR__ ) . '/services/class-free-library-accounts.php';
}

/** Thin transport over the private works service, which decides. */
class Free_Library_REST_Private_Works_Controller extends WP_REST_Controller {

	/**
	 * REST API namespace.
	 *
	 * @var string
	 */
	protected $namespace;
	/**
	 * Route base.
	 *
	 * @var string
	 */
	protected $rest_base = 'private-works';

	/** Initialize the configured namespace. */
	public function __construct() {
		$this->namespace = Free_Library_REST_API::instance()->get_namespace();
	}

	/**
	 * Register the routes, which are there on every kind of site and say when books of one's own are off.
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
					'callback'            => array( $this, 'list_works' ),
					'permission_callback' => array( $this, 'manage_permissions_check' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>[1-9][0-9]*)/access',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'let_in' ),
					'permission_callback' => array( $this, 'manage_permissions_check' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/owner',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'take_over' ),
					'permission_callback' => array( $this, 'manage_permissions_check' ),
				),
			)
		);
		add_filter( 'rest_post_dispatch', array( $this, 'keep_private' ), 10, 3 );
	}

	/**
	 * An administrator in a browser login, where people keep books of their own.
	 *
	 * @return true|WP_Error
	 */
	public function manage_permissions_check() {
		if ( ! is_user_logged_in() ) {
			return new WP_Error( 'rest_not_logged_in', __( 'Authentication is required.', 'free-library' ), array( 'status' => 401 ) );
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return Free_Library_Private_Works::error( 'forbidden' );
		}
		if ( ! Free_Library_Own_Works::are_kept() ) {
			return Free_Library_Private_Works::error( 'off' );
		}
		return Free_Library_Accounts::is_login_session() ? true : Free_Library_Accounts::error( 'session' );
	}

	/**
	 * Keep every answer of these routes out of caches and referrers.
	 *
	 * @param mixed           $response REST response.
	 * @param WP_REST_Server  $server   Native server.
	 * @param WP_REST_Request $request  Current request.
	 * @return mixed
	 */
	public function keep_private( $response, $server, $request ) {
		unset( $server );
		$route = (string) $request->get_route();
		if ( $response instanceof WP_REST_Response && 1 === preg_match( '~^/' . preg_quote( $this->namespace, '~' ) . '/private-works(/|$)~', $route ) ) {
			$response->header( 'Cache-Control', 'private, no-store' );
			$response->header( 'Referrer-Policy', 'no-referrer' );
		}
		return $response;
	}

	/**
	 * The private works, with owners and what has nobody.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function list_works( $request ) {
		$owner = $request->get_param( 'owner' );
		if ( null !== $owner && '' !== $owner && ! ( is_scalar( $owner ) && 1 === preg_match( '/^(0|[1-9][0-9]*)$/D', (string) $owner ) ) ) {
			return Free_Library_Private_Works::error( 'invalid' );
		}
		$search = $request->get_param( 'search' );
		$search = is_scalar( $search ) ? trim( (string) $search ) : '';
		$page   = max( 1, (int) ( $request->get_param( 'page' ) ?? 1 ) );
		$size   = max( 1, min( 100, (int) ( $request->get_param( 'per_page' ) ?? 50 ) ) );
		$query  = array(
			'owner'    => null === $owner || '' === $owner ? null : (int) $owner,
			'search'   => $search,
			'page'     => $page,
			'per_page' => $size,
		);
		$works  = Free_Library_Private_Works::page( (int) get_current_user_id(), $query );
		return is_wp_error( $works ) ? $works : new WP_REST_Response( $works, 200 );
	}

	/**
	 * Let the asker in to one private work.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function let_in( $request ) {
		$id  = (int) ( $request->get_url_params()['id'] ?? 0 );
		$row = Free_Library_Private_Works::let_in( (int) get_current_user_id(), $id );
		return is_wp_error( $row ) ? $row : new WP_REST_Response( $row, 200 );
	}

	/**
	 * Give what has no account to another one.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function take_over( $request ) {
		/** @var mixed $json WordPress hands over whatever the JSON says, a single word too. */
		$json = $request->get_json_params();
		if ( ! is_array( $json ) || array( 'to' ) !== array_keys( $json ) || ! is_int( $json['to'] ) ) {
			return Free_Library_Private_Works::error( 'invalid' );
		}
		$moved = Free_Library_Private_Works::take_over( (int) get_current_user_id(), $json['to'] );
		return is_wp_error( $moved ) ? $moved : new WP_REST_Response( $moved, 200 );
	}
}

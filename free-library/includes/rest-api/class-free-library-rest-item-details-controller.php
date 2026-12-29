<?php
/**
 * REST routes of an item's details and where they came from (ADR-0222).
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * For whoever may edit the item; the service decides that. The answers tell
 * names of files and accounts, so they are never cached.
 */
class Free_Library_REST_Item_Details_Controller extends WP_REST_Controller {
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
	 * Register the routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/items/(?P<id>\d+)/details',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_details' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'replace_details' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/items/(?P<id>\d+)/details/lookup',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'look_up' ),
					'permission_callback' => array( $this, 'permissions_check' ),
				),
			)
		);
		// Refusals too must stay out of every cache, and they pass no callback.
		add_filter( 'rest_post_dispatch', array( $this, 'keep_private' ), 10, 3 );
	}

	/**
	 * Require somebody who may edit this item. The service asks again before it writes.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return true|WP_Error
	 */
	public function permissions_check( $request ) {
		return is_user_logged_in() ? ( new Free_Library_Item_Details() )->may_edit( (int) $request['id'] ) : new WP_Error( 'rest_not_logged_in', __( 'Authentication is required to edit items.', 'free-library' ), array( 'status' => 401 ) );
	}

	/**
	 * Mark every answer of the routes private.
	 *
	 * @param mixed           $response REST response.
	 * @param WP_REST_Server  $server   Native server.
	 * @param WP_REST_Request $request  Current request.
	 * @return mixed
	 */
	public function keep_private( $response, $server, $request ) {
		unset( $server );
		if ( $response instanceof WP_REST_Response && 1 === preg_match( '#^/' . preg_quote( $this->namespace, '#' ) . '/items/\d+/details(?:/lookup)?$#D', $request->get_route() ) ) {
			$response->header( 'Cache-Control', 'private, no-store' );
		}
		return $response;
	}

	/**
	 * What an item says of itself and where that came from.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_details( $request ) {
		return self::answer( ( new Free_Library_Item_Details() )->read( (int) $request['id'] ) );
	}

	/**
	 * Ask the book catalogues about one ISBN.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function look_up( $request ) {
		$isbn     = $request->get_param( 'isbn' );
		$provider = $request->get_param( 'provider' ) ?? 'openlibrary';
		if ( ! is_string( $isbn ) || '' === trim( $isbn ) || strlen( $isbn ) > 32 || ! in_array( $provider, array( 'google', 'openlibrary' ), true ) ) {
			return self::invalid();
		}
		return self::answer( ( new Free_Library_Item_Details() )->look_up( (int) $request['id'], $isbn, $provider ) );
	}

	/**
	 * Take over some of what a lookup found.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function replace_details( $request ) {
		$token = $request->get_param( 'token' );
		$take  = $request->get_param( 'take' );
		if ( ! is_string( $token ) || ! is_array( $take ) || array_diff_key( $take, Free_Library_Item_Details::LOOKED_UP ) || $take !== array_filter( $take, 'is_string' ) ) {
			return self::invalid();
		}
		return self::answer( ( new Free_Library_Item_Details() )->replace( (int) $request['id'], $token, $take ) );
	}

	/**
	 * An answer of the service as a response.
	 *
	 * @param array<string,mixed>|WP_Error $answer Answer.
	 * @return WP_REST_Response|WP_Error
	 */
	private static function answer( array|WP_Error $answer ) {
		return is_wp_error( $answer ) ? $answer : new WP_REST_Response( $answer, 200 );
	}

	/**
	 * A request that lacks something.
	 */
	private static function invalid(): WP_Error {
		return new WP_Error( 'details_invalid_request', __( 'The request is incomplete or a value in it is not valid. Check what you typed.', 'free-library' ), array( 'status' => 400 ) );
	}
}

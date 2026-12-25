<?php
/**
 * REST route of Library Doctor (ADR-0205).
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * For editors. The answers name items that are not public, so they are never
 * cached, and the route only reads.
 */
class Free_Library_REST_Doctor_Controller extends WP_REST_Controller {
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
	 * Route base.
	 *
	 * @var string
	 */
	protected $rest_base = 'doctor';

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
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_findings' ),
					'permission_callback' => array( $this, 'editor_permissions_check' ),
				),
			)
		);

		// Refusals too must stay out of every cache, and they pass no callback.
		add_filter( 'rest_post_dispatch', array( $this, 'keep_private' ), 10, 3 );
	}

	/**
	 * Require an editor or administrator, as the moderation screen does.
	 *
	 * @return bool
	 */
	public function editor_permissions_check() {
		return free_library_is_editor_or_admin();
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
		if ( $response instanceof WP_REST_Response && '/' . $this->namespace . '/' . $this->rest_base === $request->get_route() ) {
			$response->header( 'Cache-Control', 'private, no-store' );
		}
		return $response;
	}

	/**
	 * The overview, or one page of what a check finds.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_findings( $request ) {
		$check    = $request->get_param( 'check' );
		$item     = $request->get_param( 'item' );
		$drafts   = $request->get_param( 'drafts' ) ?? false;
		$page     = self::number( $request->get_param( 'page' ) ?? 1 );
		$per_page = self::number( $request->get_param( 'per_page' ) ?? self::PER_PAGE );
		// A query string carries a boolean as text.
		$drafts = array(
			'0'     => false,
			'1'     => true,
			'false' => false,
			'true'  => true,
		)[ is_bool( $drafts ) ? (int) $drafts : ( is_string( $drafts ) || is_int( $drafts ) ? $drafts : '' ) ] ?? null;
		$of     = null === $item ? 0 : self::number( $item );
		if ( ( null !== $check && ( ! is_string( $check ) || ! isset( Free_Library_Doctor::CHECKS[ $check ] ) ) )
			|| ( null !== $item && $of < 1 ) || null === $drafts || $page < 1 || $per_page < 1 || $per_page > self::MAX_PER_PAGE ) {
			return new WP_Error( 'doctor_invalid_request', __( 'The request is incomplete or a value in it is not valid. Check what you typed.', 'free-library' ), array( 'status' => 400 ) );
		}
		$doctor = new Free_Library_Doctor();
		$answer = null === $check ? $doctor->overview( $of, $drafts ) : $doctor->findings( $check, $of, $drafts, $page, $per_page );
		return is_wp_error( $answer ) ? $answer : new WP_REST_Response( $answer, 200 );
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

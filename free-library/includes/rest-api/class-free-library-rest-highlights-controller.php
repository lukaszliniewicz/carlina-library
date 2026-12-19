<?php
/**
 * Highlight REST projection and curation commands.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Highlight_Service' ) ) {
	require_once dirname( __DIR__ ) . '/services/class-free-library-highlight-service.php';
}

/**
 * REST API Highlights Controller.
 *
 * Serves the public homepage highlight projection and the narrow
 * editor/administrator curation commands. Item delivery itself always flows
 * through the canonical item read service; this controller never bypasses
 * the existing access boundary.
 */
class Free_Library_REST_Highlights_Controller extends WP_REST_Controller {

	/**
	 * REST API namespace.
	 *
	 * @var string
	 */
	protected $namespace;
	/**
	 * Highlights route base.
	 *
	 * @var string
	 */
	protected $rest_base = 'highlights';

	/**
	 * Initialize the configured REST API namespace.
	 */
	public function __construct() {
		$this->namespace = Free_Library_REST_API::instance()->get_namespace();
	}

	/**
	 * Register the routes for highlights.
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
					'callback'            => array( $this, 'get_highlights' ),
					'permission_callback' => '__return_true',
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/settings',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'update_settings' ),
					'permission_callback' => array( $this, 'highlights_permissions_check' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/items/(?P<id>[\d]+)/highlight',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'set_item_highlight' ),
					'permission_callback' => array( $this, 'highlights_permissions_check' ),
				),
			)
		);
	}

	/**
	 * Resolve the requested highlights projection.
	 *
	 * @param WP_REST_Request $request Current REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_highlights( $request ) {
		$context    = ( 'edit' === $request->get_param( 'context' ) ) ? 'edit' : 'view';
		$lang_param = $request->get_param( 'lang' );
		if ( ! is_string( $lang_param ) && null !== $lang_param ) {
			$lang_param = '';
		}
		$lang = is_string( $lang_param ) ? $lang_param : '';
		if ( function_exists( 'sanitize_text_field' ) ) {
			$lang = sanitize_text_field( $lang );
		}
		$cache_key = '';
		$cached    = null;
		// Only a language the site offers (or none) is cached: any other value would
		// open a cache entry per spelling for the same answer.
		$cacheable_lang = '' === $lang || in_array( $lang, free_library_public_offered_language_codes(), true );
		if ( 'view' === $context && $cacheable_lang && free_library_public_cache_enabled() ) {
			// This projection carries translated language labels, so unlike the
			// other anonymous reads it is keyed by the interface locale too.
			$cache_key = free_library_public_read_cache_key(
				'rest_highlights_v1',
				array(
					'lang'   => $lang,
					'locale' => function_exists( 'determine_locale' ) ? determine_locale() : get_locale(),
				)
			);
			$cached    = free_library_public_read_cache_get( $cache_key );
		}
		if ( ! is_array( $cached ) && free_library_public_read_cache_only() ) {
			return free_library_public_read_cache_cold();
		}
		$result = is_array( $cached ) ? $cached : Free_Library_Highlight_Service::resolve_highlights( $context, get_current_user_id(), $lang );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( '' !== $cache_key && ! is_array( $cached ) && Free_Library_Highlight_Service::last_public_read_complete() ) {
			free_library_public_read_cache_put( $cache_key, $result );
		}
		$response = new WP_REST_Response( $result, 200 );
		// The payload embeds session capabilities and session-shaped content,
		// so it must never be stored in a shared cache.
		$response->header( 'Cache-Control', 'private, no-store, max-age=0' );
		$response->header( 'Pragma', 'no-cache' );
		return $response;
	}

	/**
	 * Apply the explicit settings command for the current actor.
	 *
	 * @param WP_REST_Request $request Current REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_settings( $request ) {
		$params = $request->get_json_params();
		$result = Free_Library_Highlight_Service::update_settings( $params, get_current_user_id() );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return new WP_REST_Response( $result, 200 );
	}

	/**
	 * Apply one item highlight command for the current actor.
	 *
	 * @param WP_REST_Request $request Current REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function set_item_highlight( $request ) {
		$item_id = (int) $request['id'];
		$params  = $request->get_json_params();
		$result  = Free_Library_Highlight_Service::set_item_highlighted( $item_id, $params, get_current_user_id() );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return new WP_REST_Response( $result, 200 );
	}

	/**
	 * Require an authenticated highlight manager.
	 *
	 * @param WP_REST_Request $request Current REST request.
	 * @return true|WP_Error
	 */
	public function highlights_permissions_check( $request ) {
		if ( ! is_user_logged_in() ) {
			return new WP_Error(
				'rest_not_logged_in',
				__( 'Authentication is required.', 'free-library' ),
				array( 'status' => 401 )
			);
		}

		if ( ! Free_Library_Highlight_Service::user_can_manage_highlights() ) {
			return new WP_Error(
				'rest_forbidden',
				__( 'You do not have permission to manage highlights.', 'free-library' ),
				array( 'status' => 403 )
			);
		}

		return true;
	}
}

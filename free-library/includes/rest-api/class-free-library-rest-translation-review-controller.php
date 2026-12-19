<?php
/**
 * REST endpoints for the translation review contract (v1).
 *
 * The provider builds every answer; this controller only registers its
 * routes under the Library namespace and delegates to it.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the review provider's routes.
 *
 * @package FreeLibrary
 */
class Free_Library_REST_Translation_Review_Controller extends WP_REST_Controller {
	/**
	 * REST namespace used by the controller.
	 *
	 * @var string
	 */
	protected $namespace;

	/** Initialize the REST namespace. */
	public function __construct() {
		$this->namespace = Free_Library_REST_API::instance()->get_namespace();
	}

	/** Register the review routes. */
	public function register_routes(): void {
		foreach ( Free_Library_Translation_Review_Provider::route_table() as $route ) {
			list( $suffix, $method, $handler, $args ) = $route;
			$permission = $route[4] ?? 'permission';
			register_rest_route(
				$this->namespace,
				'/translation-review' . $suffix,
				array(
					'methods'             => $method,
					'callback'            => array( $this, $handler ),
					'permission_callback' => array( 'Free_Library_Translation_Review_Provider', $permission ),
					'args'                => $args,
				)
			);
		}
	}

	/**
	 * `GET translation-review/summary`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function route_summary( $request ) {
		unset( $request );
		return Free_Library_Translation_Review_Provider::route_summary();
	}

	/**
	 * `GET translation-review/grants`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function route_grants( $request ) {
		return Free_Library_Translation_Review_Provider::route_grants( $request );
	}

	/**
	 * `GET translation-review/items`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function route_items( $request ) {
		return Free_Library_Translation_Review_Provider::route_items( $request );
	}

	/**
	 * `GET translation-review/items/{ref}`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function route_item( $request ) {
		return Free_Library_Translation_Review_Provider::route_item( $request );
	}

	/**
	 * `POST translation-review/items/{ref}`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function route_intent( $request ) {
		return Free_Library_Translation_Review_Provider::route_intent( $request );
	}

	/**
	 * `GET translation-review/items/{ref}/history`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function route_history( $request ) {
		return Free_Library_Translation_Review_Provider::route_history( $request );
	}

	/**
	 * `GET translation-review/items/{ref}/history/{id}`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function route_version( $request ) {
		return Free_Library_Translation_Review_Provider::route_version( $request );
	}

	/**
	 * `POST translation-review/items/{ref}/history/{id}/restore`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function route_restore( $request ) {
		return Free_Library_Translation_Review_Provider::route_restore( $request );
	}

	/**
	 * `POST translation-review/confirm`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function route_confirm( $request ) {
		return Free_Library_Translation_Review_Provider::route_confirm( $request );
	}

	/**
	 * `GET translation-review/suggestions/passages`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function route_suggestion_passages( $request ) {
		return Free_Library_Translation_Review_Provider::route_suggestion_passages( $request );
	}

	/**
	 * `POST translation-review/suggestions`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function route_create_suggestion( $request ) {
		return Free_Library_Translation_Review_Provider::route_create_suggestion( $request );
	}

	/**
	 * `GET translation-review/suggestions`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function route_suggestions( $request ) {
		return Free_Library_Translation_Review_Provider::route_suggestions( $request );
	}

	/**
	 * `POST translation-review/suggestions/{id}`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function route_decide_suggestion( $request ) {
		return Free_Library_Translation_Review_Provider::route_decide_suggestion( $request );
	}
}

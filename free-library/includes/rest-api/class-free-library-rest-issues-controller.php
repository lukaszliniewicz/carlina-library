<?php
/**
 * Routes for new issues of periodicals.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** What a new issue starts with, and the command that adds one. */
class Free_Library_REST_Issues_Controller extends WP_REST_Controller {

	/**
	 * REST API namespace.
	 *
	 * @var string
	 */
	protected $namespace;

	/** Initialize the configured REST API namespace. */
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
			'/items/(?P<id>[\d]+)/issue-defaults',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_issue_defaults' ),
					'permission_callback' => array( $this, 'editor_permissions_check' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/items/(?P<id>[\d]+)/issues',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_issue' ),
					'permission_callback' => array( $this, 'editor_permissions_check' ),
				),
			)
		);
	}

	/**
	 * Only editors add issues. Which periodicals they may add one to is decided
	 * where the periodical is read.
	 *
	 * @return true|WP_Error
	 */
	public function editor_permissions_check() {
		if ( ! is_user_logged_in() ) {
			return new WP_Error( 'rest_not_logged_in', __( 'Authentication is required.', 'free-library' ), array( 'status' => 401 ) );
		}
		return free_library_is_editor_or_admin() ? true : new WP_Error( 'issue_forbidden', __( 'Only editors add issues to a periodical.', 'free-library' ), array( 'status' => 403 ) );
	}

	/**
	 * The periodical of the address, whatever the query or body calls `id`.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	private function periodical_id( $request ): int {
		return absint( $request->get_url_params()['id'] ?? 0 );
	}

	/**
	 * What a new issue of this periodical would start with.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_issue_defaults( $request ) {
		$issues     = new Free_Library_Issues();
		$periodical = $issues->periodical( $this->periodical_id( $request ) );
		if ( is_wp_error( $periodical ) ) {
			return $periodical;
		}
		$texts = array();
		foreach ( array( 'volume', 'number', 'date' ) as $name ) {
			$value = $request->get_param( $name ) ?? '';
			if ( ! is_string( $value ) || mb_strlen( $value, 'UTF-8' ) > Free_Library_Issues::LIMITS[ $name ] ) {
				return new WP_Error(
					'issue_field_invalid',
					__( 'A value of the issue is not admitted.', 'free-library' ),
					array(
						'status' => 400,
						'field'  => $name,
					)
				);
			}
			$texts[ $name ] = sanitize_text_field( $value );
		}
		try {
			return $this->private_response(
				array(
					'periodical'      => array(
						'id'    => (int) $periodical->id,
						'title' => Free_Library_Stored_Text::read( $periodical->title ),
					),
					'defaults'        => $issues->defaults( $periodical ),
					'suggested_title' => $issues->suggested_title( $periodical, $texts['volume'], $texts['number'] ),
					'same_number'     => $issues->same_number( $periodical, $texts['volume'], $texts['number'], $texts['date'], absint( $request->get_param( 'except' ) ) ),
				)
			);
		} catch ( RuntimeException $error ) {
			return Free_Library_Issues::read_failed();
		}
	}

	/**
	 * Add an issue.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_issue( $request ) {
		$issues     = new Free_Library_Issues();
		$periodical = $issues->periodical( $this->periodical_id( $request ) );
		if ( is_wp_error( $periodical ) ) {
			return $periodical;
		}
		// Null without a JSON body.
		$body = (array) $request->get_json_params();
		$key  = $body['key'] ?? '';
		unset( $body['key'] );
		$result = $issues->create( $periodical, $body, is_string( $key ) ? $key : '' );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return $this->private_response( $result, ! empty( $result['created'] ) && empty( $result['dry_run'] ) ? 201 : 200 );
	}

	/**
	 * An answer about drafts and rights, which no cache may keep.
	 *
	 * @param array<string,mixed> $data   Body.
	 * @param int                 $status HTTP status.
	 * @return WP_REST_Response
	 */
	private function private_response( array $data, int $status = 200 ): WP_REST_Response {
		$response = new WP_REST_Response( $data, $status );
		$response->header( 'Cache-Control', 'private, no-store, max-age=0' );
		return $response;
	}
}

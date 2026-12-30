<?php
/**
 * REST endpoints for version-owned table of contents.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/core/class-free-library-derived-editions.php';
require_once dirname( __DIR__ ) . '/core/class-free-library-own-works.php';

/** REST boundary for version-owned draft and published TOCs. */
class Free_Library_REST_TOCs_Controller {

	/**
	 * REST namespace used to register the controller routes.
	 *
	 * @var string
	 */
	protected $namespace;
	/**
	 * Base REST path segment for the version TOC routes.
	 *
	 * @var string
	 */
	protected $rest_base = 'tocs';
	/**
	 * Service that supplies version TOC records and state operations.
	 *
	 * @var Free_Library_Version_TOC_Service
	 */
	protected $service;

	/**
	 * Initializes the REST namespace and version TOC service.
	 */
	public function __construct() {
		$this->namespace = Free_Library_REST_API::instance()->get_namespace();
		$this->service   = new Free_Library_Version_TOC_Service();
	}

	/**
	 * Registers routes for retrieving and mutating version TOCs.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/entries',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'find_entries' ),
					'permission_callback' => '__return_true',
					'args'                => array(
						'search'                   => array(
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_text_field',
						),
						'search_mode'              => array(
							'type'              => 'string',
							'enum'              => array( 'terms' ),
							'sanitize_callback' => 'sanitize_key',
						),
						'search_in'                => array(
							'type'              => 'string',
							'enum'              => array( 'all', 'title', 'description', 'author' ),
							'default'           => 'all',
							'sanitize_callback' => 'sanitize_key',
						),
						'author_id'                => array( 'sanitize_callback' => 'absint' ),
						'bibliographic_author_ids' => array(
							'type'     => 'array',
							'items'    => array(
								'type'    => 'integer',
								'minimum' => 1,
							),
							'minItems' => 1,
							'maxItems' => 100,
						),
						'page'                     => array(
							'default'           => 1,
							'sanitize_callback' => 'absint',
						),
						'per_page'                 => array(
							'default'           => 10,
							'sanitize_callback' => 'absint',
						),
						'content_category'         => array(),
						'type'                     => array(), // Slugs: text clean-up would strip one that is not in Latin letters.
						'available_in'             => array( 'sanitize_callback' => 'sanitize_text_field' ),
						'lang'                     => array( 'sanitize_callback' => 'sanitize_text_field' ),
						'is_recommendation'        => array(
							'type'              => 'boolean',
							'sanitize_callback' => 'rest_sanitize_boolean',
						),
						'whose'                    => array(
							'type'              => 'string',
							'enum'              => Free_Library_Own_Works::WHOSE,
							'sanitize_callback' => 'sanitize_key',
						),
					),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/versions/(?P<id>[\d]+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_toc' ),
					'permission_callback' => '__return_true',
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/versions/(?P<id>[\d]+)/contributions',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_contributions' ),
					'permission_callback' => array( $this, 'mutation_permissions_check' ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'describe_contributions' ),
					'permission_callback' => array( $this, 'mutation_permissions_check' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/versions/(?P<id>[\d]+)/draft',
			array(
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'replace_draft' ),
					'permission_callback' => array( $this, 'mutation_permissions_check' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/versions/(?P<id>[\d]+)/publish',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'publish' ),
					'permission_callback' => array( $this, 'mutation_permissions_check' ),
				),
			)
		);
	}

	/**
	 * What is known about the entries of a version (ADR-0208).
	 *
	 * @param WP_REST_Request $request WordPress REST request.
	 * @return WP_REST_Response|WP_Error REST response or error.
	 */
	public function get_contributions( $request ) {
		return $this->private_answer( ( new Free_Library_Contributions() )->of_version( (int) $request->get_param( 'id' ) ) );
	}

	/**
	 * Says what entries are and where else the same work stands.
	 *
	 * @param WP_REST_Request $request WordPress REST request.
	 * @return WP_REST_Response|WP_Error REST response or error.
	 */
	public function describe_contributions( $request ) {
		$body = $this->json_body( $request );
		if ( is_wp_error( $body ) ) {
			return $body;
		}
		if ( ! empty( array_diff( array_keys( $body ), array( 'entries', 'dry_run' ) ) ) || ! isset( $body['entries'] ) || ! is_array( $body['entries'] ) || ( array_key_exists( 'dry_run', $body ) && ! is_bool( $body['dry_run'] ) ) ) {
			return $this->error( 'toc_contributions_invalid', __( 'The body takes entries, an array, and dry_run, true or false.', 'free-library' ), 400 );
		}
		return $this->private_answer( ( new Free_Library_Contributions() )->describe( (int) $request->get_param( 'id' ), $body['entries'], $body['dry_run'] ?? false ) );
	}

	/**
	 * An answer for one editor, which no cache keeps.
	 *
	 * @param array<string,mixed>|WP_Error $result Result of the service.
	 * @return WP_REST_Response|WP_Error
	 */
	private function private_answer( array|WP_Error $result ) {
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$response = new WP_REST_Response( $result, 200 );
		$response->header( 'Cache-Control', 'private, no-store' );
		return $response;
	}

	/**
	 * Searches the entries of published contents lists. What the reader may
	 * find is decided by the search itself.
	 *
	 * @param WP_REST_Request $request WordPress REST request.
	 * @return WP_REST_Response|WP_Error REST response or error.
	 */
	public function find_entries( $request ) {
		$result = ( new Free_Library_Contents_Search() )->find( $request->get_params() );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$response = new WP_REST_Response( $result, 200 );
		$response->header( 'X-WP-Total', (string) $result['total'] );
		$response->header( 'X-WP-TotalPages', (string) $result['pages'] );
		return $response;
	}

	/**
	 * A context that there is not, or that there is no such file for whoever is not told of it.
	 *
	 * @param mixed $version Version record.
	 * @return WP_Error
	 */
	private function context_invalid( $version ) {
		$item = $this->service->get_item_record( (int) ( $version->item_id ?? 0 ) );
		return $item && ! is_wp_error( $item ) && Free_Library_Policy_Service::conceals_item( $item )
			? $this->error( 'toc_version_not_found', __( 'The media version was not found.', 'free-library' ), 404 )
			: $this->error( 'toc_context_invalid', __( 'context must be view or edit.', 'free-library' ), 400 );
	}

	/**
	 * Retrieves editor or public TOC state for a version.
	 *
	 * @param WP_REST_Request $request WordPress REST request.
	 * @return array<string,mixed>|WP_REST_Response|WP_Error Raw editor state, REST response, or error.
	 */
	public function get_toc( $request ) {
		$version_id = (int) $request->get_param( 'id' );
		if ( $version_id < 1 ) {
			return $this->error( 'toc_version_invalid', __( 'A positive version ID is required.', 'free-library' ), 400 );
		}
		$version = $this->service->get_version_record( $version_id );
		if ( is_wp_error( $version ) ) {
			return $version;
		}
		// Before anything else is said of the request: there is no such file for this person.
		if ( $this->is_hidden( $version ) ) {
			return $this->error( 'toc_version_not_found', __( 'The media version was not found.', 'free-library' ), 404 );
		}
		$raw_context = $request->get_param( 'context' );
		if ( null !== $raw_context && ! is_scalar( $raw_context ) ) {
			return $this->context_invalid( $version );
		}
		$context = sanitize_key( (string) $raw_context );
		if ( '' === $context ) {
			$context = 'view';
		}
		if ( ! in_array( $context, array( 'view', 'edit' ), true ) ) {
			return $this->context_invalid( $version );
		}

		if ( 'edit' === $context ) {
			$allowed = $this->can_edit_version( $version );
			if ( is_wp_error( $allowed ) ) {
				return $allowed;
			}
			if ( ! $allowed ) {
				return $this->edit_forbidden( $version );
			}
			return $this->service->editor_state( $version_id );
		}

		$public_access = $this->assert_public_metadata_access( $version, $request );
		if ( is_wp_error( $public_access ) ) {
			return $public_access;
		}
		$result = $this->service->public_state( $version_id, $this->share_token( $request ) );
		if ( empty( $result['entries'] ) ) {
			return new WP_REST_Response( $result, 200 );
		}
		$result['entries'] = $this->add_reader_links( $result['entries'], $version, $this->can_read_item_content( $version, $request ) );
		return new WP_REST_Response( $result, 200 );
	}

	/**
	 * Checks permission for a version TOC mutation request.
	 *
	 * @param WP_REST_Request $request WordPress REST request.
	 * @return true|WP_Error True when permitted, or an error.
	 */
	public function mutation_permissions_check( $request ) {
		if ( ! is_user_logged_in() ) {
			return $this->error( 'rest_not_logged_in', __( 'Authentication is required.', 'free-library' ), 401 );
		}
		$version_id = (int) $request->get_param( 'id' );
		$version    = $this->service->get_version_record( $version_id );
		if ( is_wp_error( $version ) ) {
			return $version;
		}
		// Refused as not permitted it would still be known to exist.
		if ( $this->is_hidden( $version ) ) {
			return $this->error( 'toc_version_not_found', __( 'The media version was not found.', 'free-library' ), 404 );
		}
		$allowed = $this->can_edit_version( $version );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}
		if ( ! $allowed ) {
			return $this->edit_forbidden( $version );
		}
		if ( (int) ( $version->item_id ?? 0 ) > 0 ) {
			$writable = free_library_assert_item_library_writable( (int) $version->item_id );
			if ( is_wp_error( $writable ) ) {
				return $writable;
			}
		}
		return true;
	}

	/**
	 * Replaces the draft TOC from the request body.
	 *
	 * @param WP_REST_Request $request WordPress REST request.
	 * @return WP_REST_Response|WP_Error REST response or error.
	 */
	public function replace_draft( $request ) {
		$body = $this->json_body( $request );
		if ( is_wp_error( $body ) ) {
			return $body;
		}
		$unknown = array_diff( array_keys( $body ), array( 'expected_revision', 'source_kind', 'entries', 'warnings' ) );
		if ( ! empty( $unknown ) ) {
			return $this->error( 'toc_request_invalid', __( 'The draft body contains an unsupported field.', 'free-library' ), 400 );
		}
		if ( ! array_key_exists( 'expected_revision', $body ) || ! is_int( $body['expected_revision'] ) || $body['expected_revision'] < 0 ) {
			return $this->error( 'toc_revision_invalid', __( 'expected_revision must be a non-negative integer.', 'free-library' ), 400 );
		}
		if ( ! isset( $body['source_kind'] ) || ! is_string( $body['source_kind'] ) || ! in_array( $body['source_kind'], array( 'manual', 'pdf_agent' ), true ) ) {
			return $this->error( 'toc_source_kind_invalid', __( 'source_kind must be manual or pdf_agent.', 'free-library' ), 400 );
		}
		if ( ! array_key_exists( 'entries', $body ) || ! is_array( $body['entries'] ) ) {
			return $this->error( 'toc_entries_invalid', __( 'entries must be an array.', 'free-library' ), 400 );
		}
		if ( array_key_exists( 'warnings', $body ) && ! is_array( $body['warnings'] ) ) {
			return $this->error( 'toc_warnings_invalid', __( 'warnings must be an array.', 'free-library' ), 400 );
		}
		$result = $this->service->replace_draft( (int) $request->get_param( 'id' ), $body['expected_revision'], $body['source_kind'], $body['entries'], $body['warnings'] ?? array(), (int) get_current_user_id() );
		return is_wp_error( $result ) ? $result : new WP_REST_Response( $result, 200 );
	}

	/**
	 * Publishes the draft TOC from the request body.
	 *
	 * @param WP_REST_Request $request WordPress REST request.
	 * @return WP_REST_Response|WP_Error REST response or error.
	 */
	public function publish( $request ) {
		$body = $this->json_body( $request );
		if ( is_wp_error( $body ) ) {
			return $body;
		}
		if ( ! empty( array_diff( array_keys( $body ), array( 'expected_revision' ) ) ) || ! array_key_exists( 'expected_revision', $body ) || ! is_int( $body['expected_revision'] ) || $body['expected_revision'] < 1 ) {
			return $this->error( 'toc_request_invalid', __( 'The publish body requires only a positive integer expected_revision.', 'free-library' ), 400 );
		}
		$result = $this->service->publish( (int) $request->get_param( 'id' ), $body['expected_revision'], (int) get_current_user_id() );
		return is_wp_error( $result ) ? $result : new WP_REST_Response( $result, 200 );
	}

	/**
	 * Checks whether the current user can edit a version TOC.
	 *
	 * @param mixed $version Raw version record from the TOC service.
	 * @return bool|WP_Error Permission result or error.
	 */
	private function can_edit_version( $version ) {
		return Free_Library_Contributions::may_edit_version( $this->service, $version );
	}

	/**
	 * The refusal to edit, which does not tell a limited account of a work that
	 * is out of its reach (ADR-0220).
	 *
	 * @param mixed $version Raw version record from the TOC service.
	 */
	private function edit_forbidden( $version ): WP_Error {
		$item = $this->service->get_item_record( (int) ( $version->item_id ?? 0 ) );
		if ( $item && ! is_wp_error( $item ) && Free_Library_Policy_Service::conceals_item( $item ) ) {
			return $this->error( 'toc_version_not_found', __( 'The media version was not found.', 'free-library' ), 404 );
		}
		return $this->error( 'toc_edit_forbidden', __( 'You do not have permission to edit this version TOC.', 'free-library' ), 403 );
	}

	/**
	 * Whether the version is an edition that waits to be published and that the
	 * current user may not know of (ADR-0209).
	 *
	 * @param mixed $version Raw version record from the TOC service.
	 */
	private function is_hidden( $version ): bool {
		if ( Free_Library_Derived_Editions::WAITING !== ( $version->readiness_status ?? '' ) ) {
			return false;
		}
		$item = $this->service->get_item_record( (int) ( $version->item_id ?? 0 ) );
		return ! $item || is_wp_error( $item ) || ! Free_Library_Policy_Service::allows_version_state( $version, $item, (int) get_current_user_id() );
	}

	/**
	 * Checks request access to public item metadata for a TOC version.
	 *
	 * @param mixed           $version Raw version record from the TOC service.
	 * @param WP_REST_Request $request WordPress REST request.
	 * @return true|WP_Error True when metadata access is permitted, or an error.
	 */
	private function assert_public_metadata_access( $version, $request ) {
		// A waiting edition that got this far is one that this person may edit.
		if ( (int) ( $version->item_id ?? 0 ) < 1 || ! in_array( strtolower( (string) ( $version->readiness_status ?? 'ready' ) ), array( 'ready', Free_Library_Derived_Editions::WAITING ), true ) ) {
			return $this->error( 'toc_version_not_found', __( 'The media version was not found.', 'free-library' ), 404 );
		}
		$item = $this->service->get_item_record( (int) $version->item_id );
		if ( is_wp_error( $item ) ) {
			return $item;
		}
		if ( ! $item ) {
			return $this->error( 'toc_item_not_found', __( 'The item was not found.', 'free-library' ), 404 );
		}
		if ( 'publish' !== (string) ( $item->status ?? '' ) && ! ( function_exists( 'free_library_is_editor_or_admin' ) && free_library_is_editor_or_admin() ) ) {
			$actor = (int) get_current_user_id();
			if ( $actor < 1 || (int) ( $item->author_id ?? 0 ) !== $actor ) {
				return $this->error( 'toc_item_not_found', __( 'The item was not found.', 'free-library' ), 404 );
			}
		}
		if ( ! $this->has_policy_method( 'decide_item_metadata_view' ) ) {
			return $this->error( 'toc_policy_unavailable', __( 'The TOC access policy is unavailable.', 'free-library' ), 503 );
		}
		$decision = Free_Library_Policy_Service::decide_item_metadata_view( $item, $this->share_token( $request ) );
		if ( empty( $decision['allowed'] ) ) {
			if ( Free_Library_Policy_Service::conceals_item( $item ) ) {
				return $this->error( 'toc_version_not_found', __( 'The media version was not found.', 'free-library' ), 404 );
			}
			return $this->error( 'toc_item_not_found', __( 'The item was not found.', 'free-library' ), 404 );
		}
		return true;
	}

	/**
	 * Adds reader paths to entries when item content is readable.
	 *
	 * @param array<array-key,mixed> $entries TOC entries to update.
	 * @param mixed                  $version Raw version record from the TOC service.
	 * @param bool                   $can_read Whether item content is readable.
	 * @return array<array-key,mixed> TOC entries with any applicable reader paths.
	 */
	private function add_reader_links( $entries, $version, $can_read ) {
		if ( ! $can_read ) {
			return $entries;
		}
		foreach ( $entries as $index => $entry ) {
			if ( ! empty( $entry['target'] ) ) {
				$entries[ $index ]['reader_path'] = '/reader/' . (int) $version->id . '?toc=' . rawurlencode( (string) $entry['id'] );
			}
			if ( ! empty( $entry['children'] ) ) {
				$entries[ $index ]['children'] = $this->add_reader_links( $entry['children'], $version, true );
			}
		}
		return $entries;
	}

	/**
	 * Checks whether the request can read content for the version's item.
	 *
	 * @param mixed           $version Raw version record from the TOC service.
	 * @param WP_REST_Request $request WordPress REST request.
	 * @return bool Whether item content is readable.
	 */
	private function can_read_item_content( $version, $request ) {
		$item = $this->service->get_item_record( (int) $version->item_id );
		if ( ! $item || is_wp_error( $item ) ) {
			return false;
		}
		$share_token = $this->share_token( $request );
		return $this->has_policy_method( 'decide_item_content_read' )
			? ! empty( Free_Library_Policy_Service::decide_item_content_read( $item, $share_token )['allowed'] )
			: false;
	}

	/**
	 * Checks whether the runtime policy service supplies an operation.
	 *
	 * @param string $method Policy operation method name.
	 * @return bool Whether the optional policy operation is available.
	 */
	private function has_policy_method( $method ) {
		return class_exists( 'Free_Library_Policy_Service' ) && method_exists( 'Free_Library_Policy_Service', $method );
	}

	/**
	 * Gets the request share token through the optional helper.
	 *
	 * @param WP_REST_Request $request WordPress REST request.
	 * @return mixed Value returned by the optional helper, or an empty string.
	 */
	private function share_token( $request ) {
		return function_exists( 'free_library_get_request_share_token' ) ? free_library_get_request_share_token( $request ) : '';
	}

	/**
	 * Reads body parameters through the request's supported accessors.
	 *
	 * @param object $request Request object inspected for supported body accessors.
	 * @return array<array-key,mixed>|WP_Error Raw body parameters or an error; keys and values are not validated here.
	 */
	private function json_body( $request ) {
		$body = method_exists( $request, 'get_json_params' ) ? $request->get_json_params() : ( method_exists( $request, 'get_body_params' ) ? $request->get_body_params() : array() );
		if ( ! is_array( $body ) || array_keys( $body ) === range( 0, count( $body ) - 1 ) ) {
			return $this->error( 'toc_request_invalid', __( 'The request body must be a JSON object.', 'free-library' ), 400 );
		}
		return $body;
	}

	/**
	 * Creates a WordPress error with the supplied HTTP status.
	 *
	 * @param string $code    Error code.
	 * @param string $message Error message.
	 * @param int    $status  HTTP status value.
	 * @return WP_Error WordPress error object.
	 */
	private function error( $code, $message, $status ) {
		return new WP_Error( $code, $message, array( 'status' => $status ) );
	}
}

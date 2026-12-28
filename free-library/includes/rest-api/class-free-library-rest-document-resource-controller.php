<?php
/**
 * REST controller for document-resource and bibliography endpoints.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * REST boundary for document resources and bibliography.
 *
 * GET document-resource and GET bibliography are metadata-gated inside the
 * services (anonymous-safe like the item read surface). PATCH bibliography
 * requires own-item edit authority and an exact expected_revision.
 */
class Free_Library_REST_Document_Resource_Controller extends WP_REST_Controller {

	/**
	 * REST namespace used to register the controller routes.
	 *
	 * @var string
	 */
	protected $namespace;
	/**
	 * Base REST path segment for item routes.
	 *
	 * @var string
	 */
	protected $rest_base = 'items';

	/**
	 * Initializes the REST namespace.
	 */
	public function __construct() {
		$this->namespace = Free_Library_REST_API::instance()->get_namespace();
	}

	/**
	 * Registers the document-resource and bibliography routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>[\d]+)/document-resource',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_document_resource' ),
					'permission_callback' => '__return_true',
					'args'                => array(
						'id'          => array(
							'description' => __( 'Unique identifier for the item.', 'free-library' ),
							'type'        => 'integer',
						),
						'version_ids' => array(
							'description' => __( 'Explicit version IDs to pin; empty discovers current ready main versions.', 'free-library' ),
							'type'        => 'array',
							'items'       => array( 'type' => 'integer' ),
							'required'    => false,
						),
						'context'     => array(
							'description' => __( 'Request context.', 'free-library' ),
							'type'        => 'string',
							'enum'        => array( 'view', 'edit' ),
							'default'     => 'view',
						),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>[\d]+)/bibliography',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_bibliography' ),
					'permission_callback' => '__return_true',
					'args'                => array(
						'id'      => array(
							'description' => __( 'Unique identifier for the item.', 'free-library' ),
							'type'        => 'integer',
						),
						'context' => array(
							'description' => __( 'Request context.', 'free-library' ),
							'type'        => 'string',
							'enum'        => array( 'view', 'edit' ),
							'default'     => 'view',
						),
					),
				),
				array(
					'methods'             => 'PATCH',
					'callback'            => array( $this, 'update_bibliography' ),
					'permission_callback' => array( $this, 'bibliography_write_permissions_check' ),
					'args'                => array(
						'id'      => array(
							'description' => __( 'Unique identifier for the item.', 'free-library' ),
							'type'        => 'integer',
						),
						'context' => array(
							'description' => __( 'Request context.', 'free-library' ),
							'type'        => 'string',
							'enum'        => array( 'view', 'edit' ),
							'default'     => 'view',
						),
					),
				),
			)
		);
	}

	/**
	 * Describes a document resource for the request parameters.
	 *
	 * @param WP_REST_Request $request WordPress REST request.
	 * @return WP_REST_Response|WP_Error REST response or error.
	 */
	public function get_document_resource( $request ) {
		$pins = $this->parse_version_ids( $request->get_param( 'version_ids' ) );
		if ( is_wp_error( $pins ) ) {
			return $pins;
		}
		$share_token = function_exists( 'free_library_get_request_share_token' ) ? free_library_get_request_share_token( $request ) : '';
		$item_id     = (int) $request['id'];
		$actor_id    = (int) get_current_user_id();
		$context     = $request->get_param( 'context' );
		$result      = Free_Library_Document_Resource_Service::describe(
			$item_id,
			$actor_id,
			$pins,
			(string) ( $context ? $context : 'view' ),
			$share_token
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return $this->private_response( new WP_REST_Response( $result, 200 ) );
	}

	/**
	 * Retrieves the bibliography for an item.
	 *
	 * @param WP_REST_Request $request WordPress REST request.
	 * @return WP_REST_Response|WP_Error REST response or error.
	 */
	public function get_bibliography( $request ) {
		$context = $request->get_param( 'context' );
		if ( 'edit' === $context ) {
			$permissions = $this->bibliography_write_permissions_check( $request );
			if ( is_wp_error( $permissions ) ) {
				return $permissions;
			}
			$result = Free_Library_Bibliography_Service::get_bibliography( (int) $request['id'], 'edit' );
		} else {
			$result = Free_Library_Bibliography_Service::get_bibliography( (int) $request['id'] );
		}
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return $this->private_response( new WP_REST_Response( $result, 200 ) );
	}

	/**
	 * Saves bibliography data from the request body.
	 *
	 * @param WP_REST_Request $request WordPress REST request.
	 * @return WP_REST_Response|WP_Error REST response or error.
	 */
	public function update_bibliography( $request ) {
		$body = $this->request_json_body( $request );
		if ( ! is_array( $body ) ) {
			$body = array();
		}
		$context = 'edit' === $request->get_param( 'context' ) ? 'edit' : 'view';
		$result  = Free_Library_Bibliography_Service::save_bibliography( (int) $request['id'], $body, (int) get_current_user_id(), $context );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return new WP_REST_Response( $result, 200 );
	}

	/**
	 * Checks permission for a bibliography write request.
	 *
	 * @param WP_REST_Request $request WordPress REST request.
	 * @return true|WP_Error True when permitted, or an error.
	 */
	public function bibliography_write_permissions_check( $request ) {
		$item_id  = (int) $request['id'];
		$editable = free_library_user_can_edit_item( $item_id );
		// Before anything else is said of it.
		if ( ! $editable && Free_Library_Policy_Service::conceals_item( free_library_get_item_for_permissions( $item_id ) ) ) {
			return new WP_Error( 'rest_item_not_found', __( 'The Library item does not exist.', 'free-library' ), array( 'status' => 404 ) );
		}
		$writable = free_library_assert_item_library_writable( $item_id );
		if ( is_wp_error( $writable ) ) {
			return $writable;
		}
		if ( ! $editable ) {
			return new WP_Error( 'rest_forbidden', __( 'You do not have permission to edit this item.', 'free-library' ), array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * Reads decoded JSON without assuming an object-shaped body.
	 *
	 * WordPress may decode JSON scalars and null as well as associative arrays.
	 *
	 * @param WP_REST_Request $request WordPress REST request.
	 * @return mixed Raw decoded JSON body.
	 */
	private function request_json_body( $request ) {
		return $request->get_json_params();
	}

	/**
	 * Adds the private no-store cache headers to a reading response.
	 *
	 * @param WP_REST_Response $response Response built by this controller.
	 * @return WP_REST_Response Response with cache headers.
	 */
	private function private_response( $response ) {
		$response->header( 'Cache-Control', 'private, no-store, max-age=0' );
		$response->header( 'Pragma', 'no-cache' );
		return $response;
	}

	/**
	 * Strict pin parsing to match the TypeScript array contract. Malformed,
	 * float, zero, and negative pins are rejected instead of silently
	 * dropping into undiscovered results.
	 *
	 * @param mixed $raw Raw version ID values, validated before they are appended.
	 * @return list<int>|WP_Error Validated version IDs or an error.
	 */
	private function parse_version_ids( $raw ) {
		if ( null === $raw || '' === $raw || array() === $raw ) {
			return array();
		}
		if ( ! is_array( $raw ) ) {
			return new WP_Error( 'document_resource_versions_invalid', __( 'Version IDs must be an array.', 'free-library' ), array( 'status' => 400 ) );
		}
		$ids = array();
		foreach ( $raw as $id ) {
			if ( is_int( $id ) ) {
				$int = $id;
			} elseif ( is_string( $id ) && ctype_digit( $id ) ) {
				$int = (int) $id;
			} else {
				return new WP_Error( 'document_resource_version_invalid', __( 'Each version ID must be a positive integer.', 'free-library' ), array( 'status' => 400 ) );
			}
			if ( $int <= 0 ) {
				return new WP_Error( 'document_resource_version_invalid', __( 'Each version ID must be a positive integer.', 'free-library' ), array( 'status' => 400 ) );
			}
			if ( ! in_array( $int, $ids, true ) ) {
				$ids[] = $int;
			}
		}
		return $ids;
	}

	/**
	 * Returns the schema for document-resource responses.
	 *
	 * @return array<string,mixed> Document-resource schema values.
	 */
	public function get_document_resource_schema() {
		return array(
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => 'document-resource',
			'type'       => 'object',
			'properties' => array(
				'item_id'        => array( 'type' => 'integer' ),
				'title'          => array( 'type' => 'string' ),
				'language_codes' => array(
					'type'  => 'array',
					'items' => array( 'type' => 'string' ),
				),
				'edition_label'  => array( 'type' => 'string' ),
				'contributors'   => array(
					'type'  => 'array',
					'items' => array(
						'type'       => 'object',
						'properties' => array(
							'id'   => array( 'type' => 'integer' ),
							'name' => array( 'type' => 'string' ),
							'role' => array( 'type' => 'string' ),
						),
					),
				),
				'provenance'     => array( 'type' => 'object' ),
				'rights'         => array( 'type' => array( 'object', 'null' ) ),
				'permalink'      => array( 'type' => 'string' ),
				'metadata_only'  => array( 'type' => 'boolean' ),
				'versions'       => array(
					'type'  => 'array',
					'items' => array(
						'type'       => 'object',
						'properties' => array(
							'id'             => array( 'type' => 'integer' ),
							'language_codes' => array(
								'type'  => 'array',
								'items' => array( 'type' => 'string' ),
							),
							'file_type'      => array( 'type' => 'string' ),
							'label'          => array( 'type' => 'string' ),
							'reader_url'     => array( 'type' => array( 'string', 'null' ) ),
							'download_url'   => array( 'type' => array( 'string', 'null' ) ),
							'external_url'   => array( 'type' => array( 'string', 'null' ) ),
						),
					),
				),
				'related_items'  => array(
					'type'  => 'array',
					'items' => array(
						'type'       => 'object',
						'properties' => array(
							'item_id'       => array( 'type' => 'integer' ),
							'slug'          => array( 'type' => 'string' ),
							'relation'      => array( 'type' => 'string' ),
							'title'         => array( 'type' => 'string' ),
							'language_codes' => array(
								'type'  => 'array',
								'items' => array( 'type' => 'string' ),
							),
							'translators'   => array(
								'type'  => 'array',
								'items' => array( 'type' => 'string' ),
							),
							'edition_label' => array( 'type' => 'string' ),
						),
					),
				),
			),
		);
	}

	/**
	 * Returns the schema for bibliography requests.
	 *
	 * @return array<string,mixed> Bibliography schema values.
	 */
	public function get_bibliography_schema() {
		$relation_schema = array(
			'type'       => 'object',
			'properties' => array(
				'relation_type'     => array(
					'type' => 'string',
					'enum' => Free_Library_Bibliography_Service::relation_types(),
				),
				'source_item_id'    => array(
					'type'    => 'integer',
					'minimum' => 0,
				),
				'source_version_id' => array(
					'type'    => 'integer',
					'minimum' => 0,
				),
				'source_citation'   => array(
					'type'      => 'string',
					'maxLength' => Free_Library_Bibliography_Service::MAX_CITATION_LENGTH,
				),
				'source_scope'      => array(
					'type' => 'string',
					'enum' => Free_Library_Bibliography_Service::source_scopes(),
				),
				'scope_note'        => array(
					'type'      => 'string',
					'maxLength' => Free_Library_Bibliography_Service::MAX_SCOPE_NOTE_LENGTH,
				),
				'toc_citation'      => array(
					'type'      => 'string',
					'maxLength' => Free_Library_Bibliography_Service::MAX_CITATION_LENGTH,
				),
			),
		);
		return array(
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => 'bibliography',
			'type'       => 'object',
			'properties' => array(
				'item_id'              => array(
					'type'     => 'integer',
					'readonly' => true,
				),
				'expected_revision'    => array(
					'type'    => 'integer',
					'minimum' => 1,
				),
				'language_codes'       => array(
					'type'     => 'array',
					'items'    => array( 'type' => 'string' ),
					'maxItems' => Free_Library_Bibliography_Service::MAX_LANGUAGE_CODES,
				),
				'relations'            => array(
					'type'     => 'array',
					'items'    => $relation_schema,
					'maxItems' => Free_Library_Bibliography_Service::MAX_RELATIONS,
				),
				'provenance'           => array(
					'type'       => 'object',
					'properties' => array(
						'prepared_by'   => array(
							'type'      => 'string',
							'maxLength' => Free_Library_Bibliography_Service::MAX_PROVENANCE_FIELD_LENGTH,
						),
						'supplied_by'   => array(
							'type'      => 'string',
							'maxLength' => Free_Library_Bibliography_Service::MAX_PROVENANCE_FIELD_LENGTH,
						),
						'authorisation' => array(
							'type'       => 'object',
							'properties' => array(
								'basis'    => array(
									'type'      => 'string',
									'maxLength' => Free_Library_Bibliography_Service::MAX_PROVENANCE_FIELD_LENGTH,
								),
								'issuer'   => array(
									'type'      => 'string',
									'maxLength' => Free_Library_Bibliography_Service::MAX_PROVENANCE_FIELD_LENGTH,
								),
								'evidence' => array(
									'type'      => 'string',
									'maxLength' => Free_Library_Bibliography_Service::MAX_PROVENANCE_FIELD_LENGTH,
								),
							),
						),
						'review_scope'  => array(
							'type'      => 'string',
							'maxLength' => Free_Library_Bibliography_Service::MAX_REVIEW_SCOPE_LENGTH,
						),
					),
				),
				'rights'               => array(
					'type'       => array( 'object', 'null' ),
					'properties' => array(
						'basis'    => array(
							'type' => 'string',
							'enum' => array_merge( array( '' ), Free_Library_Bibliography_Service::RIGHTS_BASES ),
						),
						'from'     => array(
							'type'      => 'string',
							'maxLength' => Free_Library_Bibliography_Service::MAX_RIGHTS_FROM_LENGTH,
						),
						'date'     => array(
							'type'      => 'string',
							'maxLength' => Free_Library_Bibliography_Service::MAX_RIGHTS_DATE_LENGTH,
						),
						'note'     => array(
							'type'      => 'string',
							'maxLength' => Free_Library_Bibliography_Service::MAX_RIGHTS_NOTE_LENGTH,
						),
						'recorded' => array(
							'type'     => 'object',
							'readonly' => true,
						),
					),
				),
				'translation_group_id' => array(
					'type'     => 'string',
					'readonly' => true,
				),
			),
		);
	}
}

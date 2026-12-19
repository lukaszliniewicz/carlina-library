<?php
/**
 * REST API taxonomy operations.
 *
 * @package Free_Library
 */

// Load the shared input and transaction contracts.
require_once dirname( __DIR__ ) . '/core/class-free-library-term-input-contract.php';
require_once dirname( __DIR__ ) . '/core/class-free-library-transaction-state.php';
require_once dirname( __DIR__ ) . '/services/class-free-library-taxonomy-service.php';
require_once dirname( __DIR__ ) . '/services/class-free-library-taxonomy-write-service.php';
require_once dirname( __DIR__ ) . '/services/class-free-library-category-write-service.php';

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * REST API Taxonomies Controller.
 */
class Free_Library_REST_Taxonomies_Controller {

	/**
	 * REST namespace.
	 *
	 * @var string
	 */
	protected $namespace;
	/**
	 * Taxonomy route base.
	 *
	 * @var string
	 */
	protected $rest_base = 'taxonomies';

	/**
	 * Capture the REST namespace.
	 */
	public function __construct() {
		$this->namespace = Free_Library_REST_API::instance()->get_namespace();
	}

	/**
	 * Register the routes for taxonomies.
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
					'callback'            => array( $this, 'get_taxonomies' ),
					'permission_callback' => '__return_true',
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<taxonomy>[\w-]+)/terms',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_taxonomy_terms' ),
					'permission_callback' => '__return_true',
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_term' ),
					'permission_callback' => array( $this, 'check_editor_admin_caps' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<taxonomy>[\w-]+)/terms/(?P<id>[\d]+)',
			array(
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_term' ),
					'permission_callback' => array( $this, 'check_editor_admin_caps' ),
					'args'                => array(
						'id' => array(
							'validate_callback' => function ( $param ) {
											return is_numeric( $param ); },
						),
					),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_term' ),
					'permission_callback' => array( $this, 'check_editor_admin_caps' ),
					'args'                => array(
						'id' => array(
							'validate_callback' => function ( $param ) {
										return is_numeric( $param ); },
						),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<taxonomy>[\w-]+)/bulk-add',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'bulk_add_terms' ),
					'permission_callback' => array( $this, 'check_editor_admin_caps' ),
				),
			)
		);
	}

	/**
	 * Get available taxonomies.
	 *
	 * @return WP_REST_Response
	 */
	public function get_taxonomies() {
		$taxonomies = array(
			'type'             => array(
				'slug'   => 'type',
				'name'   => __( 'Types', 'free-library' ),
				'_links' => array(
					'collection'              => array( array( 'href' => rest_url( $this->namespace . '/taxonomies' ) ) ),
					'https://api.w.org/items' => array( array( 'href' => rest_url( $this->namespace . '/taxonomies/type/terms' ) ) ),
				),
			),
			'content_category' => array(
				'slug'   => 'content_category',
				'name'   => __( 'Content Categories', 'free-library' ),
				'_links' => array(
					'collection'              => array( array( 'href' => rest_url( $this->namespace . '/taxonomies' ) ) ),
					'https://api.w.org/items' => array( array( 'href' => rest_url( $this->namespace . '/taxonomies/content_category/terms' ) ) ),
				),
			),
			'collection_type'  => array(
				'slug'   => 'collection_type',
				'name'   => __( 'Collection Types', 'free-library' ),
				'_links' => array(
					'collection'              => array( array( 'href' => rest_url( $this->namespace . '/taxonomies' ) ) ),
					'https://api.w.org/items' => array( array( 'href' => rest_url( $this->namespace . '/taxonomies/collection_type/terms' ) ) ),
				),
			),
		);
		return new WP_REST_Response( array_values( $taxonomies ) );
	}

	/**
	 * Get terms for a given taxonomy.
	 *
	 * @param WP_REST_Request $request Existing transport request.
	 * @return WP_Error|WP_REST_Response
	 */
	public function get_taxonomy_terms( $request ) {
		$taxonomy_slug = $request['taxonomy'];
		if ( ! is_string( $taxonomy_slug ) || ! in_array( $taxonomy_slug, array( 'type', 'content_category', 'collection_type' ), true ) ) {
			return new WP_Error( 'rest_taxonomy_not_found', __( 'Invalid taxonomy.', 'free-library' ), array( 'status' => 404 ) );
		}
		$cache_key = '';
		if ( free_library_public_cache_enabled() ) {
			$cache_key = free_library_public_read_cache_key( 'rest_taxonomy_terms_v1', array( 'taxonomy' => $taxonomy_slug ) );
			$cached    = free_library_public_read_cache_get( $cache_key );
			if ( is_array( $cached ) ) {
				return new WP_REST_Response( $cached );
			}
		}
		$service = new Free_Library_Taxonomy_Service();
		$result  = $service->get_public_terms_result( $taxonomy_slug );
		if ( $result['query_failed'] ) {
			return new WP_Error( 'db_error', __( 'The taxonomy terms could not be loaded.', 'free-library' ), array( 'status' => 500 ) );
		}
		if ( '' !== $cache_key ) {
			free_library_public_read_cache_put( $cache_key, $result['terms'] );
		}
		return new WP_REST_Response( $result['terms'] );
	}

	/**
	 * Create a taxonomy term.
	 *
	 * @param WP_REST_Request $request Existing transport request.
	 * @return WP_Error|WP_REST_Response
	 */
	public function create_term( $request ) {
		$result = $this->manage_term( $request, 'add' );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$result['message'] = __( 'Term added successfully.', 'free-library' );
		return new WP_REST_Response( $result, 201 );
	}

	/**
	 * Update a taxonomy term.
	 *
	 * @param WP_REST_Request $request Existing transport request.
	 * @return WP_Error|WP_REST_Response
	 */
	public function update_term( $request ) {
		$result = $this->manage_term( $request, 'edit' );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$result['message'] = __( 'Term updated successfully.', 'free-library' );
		return new WP_REST_Response( $result, 200 );
	}

	/**
	 * Delete a taxonomy term.
	 *
	 * @param WP_REST_Request $request Existing transport request.
	 * @return WP_Error|WP_REST_Response
	 */
	public function delete_term( $request ) {
		$result = $this->manage_term( $request, 'delete' );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$result['message'] = __( 'Term deleted successfully.', 'free-library' );
		return new WP_REST_Response( $result, 200 );
	}

	/**
	 * Preserve the factual request result for admission before metadata access.
	 *
	 * @param WP_REST_Request $request Existing transport request.
	 * @return mixed Native merged parameters without an assumed shape.
	 * @phpstan-impure
	 */
	private function term_input_params( $request ): mixed {
		return $request->get_params();
	}

	/**
	 * Keep a term slug inside the 200-character column, uniqueness suffix included.
	 *
	 * @param string $base          Sanitized slug base.
	 * @param int    $suffix_number Zero for the bare base, or the positive suffix number.
	 * @return string
	 */
	private static function bounded_term_slug( $base, $suffix_number = 0 ) {
		$suffix = $suffix_number > 0 ? '-' . (int) $suffix_number : '';
		return substr( (string) $base, 0, 200 - strlen( $suffix ) ) . $suffix;
	}

	/**
	 * Apply the existing normalized term mutation.
	 *
	 * @param WP_REST_Request $request Existing transport request.
	 * @param string          $action Existing mutation action.
	 * @return array<string,mixed>|WP_Error
	 */
	private function manage_term( $request, $action ) {
		if ( ! $this->check_editor_admin_caps( $request ) ) {
			return new WP_Error( 'rest_forbidden', __( 'You do not have permission to perform this action.', 'free-library' ), array( 'status' => 403 ) );
		}

		global $wpdb;
		$db        = $wpdb;
		$params    = $this->term_input_params( $request );
		$json_body = null;
		if ( is_array( $params ) && 'type' === $request['taxonomy'] && in_array( $action, array( 'add', 'edit' ), true )
			&& array_key_exists( 'type_config', $params ) && true === $request->is_json_content_type() ) {
			$json_body = $request->get_body();
		}
		$params = Free_Library_Term_Input_Contract::normalize( $params, $action, $json_body );
		if ( is_wp_error( $params ) ) {
			return $params;
		}

		$taxonomy         = $request['taxonomy'];
		$term_name        = $params['name'] ?? '';
		$term_id          = isset( $params['id'] ) ? intval( $params['id'] ) : 0;
		$term_description = $params['description'] ?? '';
		$term_parent      = $params['parent'] ?? 0;
		$media_type       = isset( $params['media_type'] ) ? sanitize_text_field( $params['media_type'] ) : 'document';

		// Handle allowed_formats as string or array.
		$allowed_formats_input = isset( $params['allowed_formats'] ) ? $params['allowed_formats'] : '';
		if ( is_array( $allowed_formats_input ) ) {
			$allowed_formats = implode( ',', array_map( 'sanitize_text_field', $allowed_formats_input ) );
		} else {
			// It's a string (e.g. "pdf,epub").
			$formats_array   = explode( ',', $allowed_formats_input );
			$formats_array   = array_map( 'trim', $formats_array );
			$formats_array   = array_filter( $formats_array ); // Remove empty entries.
			$allowed_formats = implode( ',', array_map( 'sanitize_text_field', $formats_array ) );
		}

		$allowed_roles     = isset( $params['allowed_roles'] ) ? sanitize_text_field( $params['allowed_roles'] ) : '';
		$is_subsidiary     = isset( $params['is_subsidiary'] ) ? (int) $params['is_subsidiary'] : 0;
		$show_in_catalogue = isset( $params['show_in_catalogue'] ) ? (int) $params['show_in_catalogue'] : 1;
		$logical_archetype = isset( $params['logical_archetype'] ) ? sanitize_text_field( $params['logical_archetype'] ) : 'singular';
		$type_config       = isset( $params['type_config'] ) ? wp_json_encode( $params['type_config'] ) : null;

		$allowed_taxonomies = array( 'type', 'content_category', 'collection_type' );
		if ( ! in_array( $taxonomy, $allowed_taxonomies ) ) {
			return new WP_Error( 'invalid_taxonomy', __( 'Invalid taxonomy.', 'free-library' ), array( 'status' => 400 ) );
		}
		if ( empty( $term_name ) && in_array( $action, array( 'add', 'edit' ) ) ) {
			return new WP_Error( 'bad_request', __( 'Term name is required.', 'free-library' ), array( 'status' => 400 ) );
		}
		if ( empty( $term_id ) && in_array( $action, array( 'edit', 'delete' ) ) ) {
			return new WP_Error( 'bad_request', __( 'Term ID is required for this action.', 'free-library' ), array( 'status' => 400 ) );
		}

		$db_manager       = Free_Library_Database::instance();
		$terms_table      = $db_manager->get_table_name( 'terms' );
		$taxonomy_service = new Free_Library_Taxonomy_Service();
		$taxonomy_writer  = new Free_Library_Taxonomy_Write_Service();

		if ( 'edit' === $action ) {
			$term_exists_result = $taxonomy_service->get_term_id_result( $term_id, $taxonomy );
			if ( $term_exists_result['query_failed'] ) {
				return new WP_Error( 'db_error', __( 'The term could not be checked before editing.', 'free-library' ), array( 'status' => 500 ) );
			}
			$term_exists = $term_exists_result['value'];
			if ( ! $term_exists ) {
				return new WP_Error( 'term_not_found', __( 'Term not found.', 'free-library' ), array( 'status' => 404 ) );
			}
		}

		$response_data = array();

		switch ( $action ) {
			case 'add':
				$slug_base = sanitize_title( $term_name );
				$slug      = self::bounded_term_slug( $slug_base );
				$i         = 2;
				while ( true ) {
					$slug_result = $taxonomy_service->get_term_id_by_slug_result( $slug, $taxonomy );
					if ( $slug_result['query_failed'] ) {
						return new WP_Error( 'db_error', __( 'The taxonomy term could not be saved.', 'free-library' ), array( 'status' => 500 ) );
					}
					$slug_exists = $slug_result['value'];
					if ( ! $slug_exists ) {
						break;
					}
					$slug = self::bounded_term_slug( $slug_base, $i++ );
				}

				$data = array(
					'taxonomy'    => $taxonomy,
					'name'        => $term_name,
					'slug'        => $slug,
					'description' => $term_description,
					'parent'      => ( 'content_category' === $taxonomy ) ? $term_parent : 0,
				);
				if ( 'type' === $taxonomy ) {
					$data['media_type']        = $media_type;
					$data['allowed_formats']   = $allowed_formats;
					$data['allowed_roles']     = $allowed_roles;
					$data['is_subsidiary']     = $is_subsidiary;
					$data['show_in_catalogue'] = $show_in_catalogue;
					$data['logical_archetype'] = $logical_archetype;
					if ( $type_config ) {
						$data['type_config'] = $type_config;
					}
				}
				$saved = 'content_category' === $taxonomy
					? ( new Free_Library_Category_Write_Service() )->create( $db, $terms_table, $data )
					: $taxonomy_writer->create( $db, $terms_table, $data );
				if ( $saved['query_failed'] ) {
					return $this->term_write_failure( $db, $saved );
				}
				$response_data['id'] = $saved['term_id'];
				break;
			case 'edit':
				$slug_base = sanitize_title( $term_name );
				$slug      = self::bounded_term_slug( $slug_base );
				$i         = 2;
				while ( true ) {
					$slug_result = $taxonomy_service->get_term_id_by_slug_excluding_result( $slug, $taxonomy, $term_id );
					if ( $slug_result['query_failed'] ) {
						return new WP_Error( 'db_error', __( 'The taxonomy term could not be saved.', 'free-library' ), array( 'status' => 500 ) );
					}
					$slug_exists = $slug_result['value'];
					if ( ! $slug_exists ) {
						break; // Slug is unique.
					}
					$slug = self::bounded_term_slug( $slug_base, $i++ );
				}

				$data = array(
					'name'        => $term_name,
					'slug'        => $slug,
					'description' => $term_description,
				);
				if ( 'content_category' === $taxonomy ) {
					$data['parent'] = $term_parent;
				}
				if ( 'type' === $taxonomy ) {
					$data['media_type']        = $media_type;
					$data['allowed_formats']   = $allowed_formats;
					$data['allowed_roles']     = $allowed_roles;
					$data['is_subsidiary']     = $is_subsidiary;
					$data['show_in_catalogue'] = $show_in_catalogue;
					$data['logical_archetype'] = $logical_archetype;
					if ( $type_config ) {
						$data['type_config'] = $type_config;
					}
				}
				$saved = 'content_category' === $taxonomy
					? ( new Free_Library_Category_Write_Service() )->update( $db, $terms_table, $term_id, $data )
					: $taxonomy_writer->update( $db, $terms_table, $term_id, $taxonomy, $data );
				if ( $saved['query_failed'] ) {
					return $this->term_write_failure( $db, $saved );
				}
				$response_data['id'] = $saved['term_id'];
				break;
			case 'delete':
				$response_data = $this->delete_term_owned(
					$wpdb,
					$terms_table,
					$db_manager->get_table_name( 'term_relationships' ),
					$db_manager->get_table_name( 'items' ),
					$term_id,
					$taxonomy
				);
				if ( is_wp_error( $response_data ) ) {
					return $response_data;
				}
				break;
		}
		$this->attempt_public_cache_completion( $db );
		return $response_data;
	}

	/**
	 * Retain an uncertain term effect and make one safe invalidation attempt.
	 *
	 * @param wpdb                                                                                    $db Captured write driver.
	 * @param array{term_id:int|string|null,query_failed:bool,may_have_changed:bool,failure?:?string} $saved Private write facts.
	 * @return WP_Error Existing finite failure without a claimed committed identity.
	 */
	private function term_write_failure( wpdb $db, array $saved ): WP_Error {
		$failure = match ( $saved['failure'] ?? null ) {
			'invalid_parent' => new WP_Error( 'invalid_parent', __( 'Choose an existing content category as the parent.', 'free-library' ), array( 'status' => 400 ) ),
			'parent_cycle' => new WP_Error( 'category_parent_cycle', __( 'A category cannot be placed inside itself or one of its descendants.', 'free-library' ), array( 'status' => 409 ) ),
			'parent_depth' => new WP_Error( 'category_parent_depth', __( 'This category hierarchy is too deep to change safely.', 'free-library' ), array( 'status' => 409 ) ),
			'term_not_found' => new WP_Error( 'term_not_found', __( 'Term not found.', 'free-library' ), array( 'status' => 404 ) ),
			default => new WP_Error( 'db_error', __( 'The taxonomy term could not be saved.', 'free-library' ), array( 'status' => 500 ) ),
		};
		if ( $saved['may_have_changed'] ) {
			$this->attempt_public_cache_completion( $db );
		}
		return $failure;
	}

	/**
	 * Delete inside an acknowledged original-session transaction only.
	 *
	 * @param wpdb   $db Captured current driver.
	 * @param string $terms_table Canonical terms table.
	 * @param string $rel_table Canonical relationships table.
	 * @param string $items_table Canonical items table.
	 * @param int    $term_id Validated target ID.
	 * @param mixed  $taxonomy Existing validated taxonomy value.
	 * @return array{id:int}|WP_Error
	 */
	private function delete_term_owned( wpdb $db, string $terms_table, string $rel_table, string $items_table, int $term_id, mixed $taxonomy ): array|WP_Error {
		$context = null;
		try {
			$connection = $this->term_delete_positive( $this->term_delete_db( $db, 'get_var', array( 'SELECT CONNECTION_ID()' ) ) );
			if ( false === $connection ) {
				return $this->term_delete_failure( 'start' );
			}
			$context = array(
				'db'         => $db,
				'connection' => $connection,
				'savepoint'  => 'free_library_term_delete_' . bin2hex( random_bytes( 16 ) ),
			);
			if ( false !== $this->term_delete_state( $context ) ) {
				return $this->term_delete_failure( 'start' );
			}
			$started = $this->term_delete_db( $db, 'query', array( 'START TRANSACTION' ) );
			if ( ! in_array( $started, array( 0, 1 ), true ) || true !== $this->term_delete_state( $context ) ) {
				return $this->abort_term_delete( $context, $this->term_delete_failure( 'start' ) );
			}
			$sql = $this->term_delete_db( $db, 'prepare', array( 'SAVEPOINT %i', $context['savepoint'] ) );
			if ( ! is_string( $sql ) || '' === $sql || true !== $this->term_delete_state( $context ) ) {
				return $this->abort_term_delete( $context, $this->term_delete_failure( 'start' ) );
			}
			$saved = $this->term_delete_db( $db, 'query', array( $sql ) );
			if ( ! in_array( $saved, array( 0, 1 ), true ) || ! $this->term_delete_transaction( $context ) ) {
				return $this->abort_term_delete( $context, $this->term_delete_failure( 'start' ) );
			}
			$sql = $this->term_delete_db( $db, 'prepare', array( 'SELECT term_id FROM %i WHERE term_id = %d AND taxonomy = %s FOR UPDATE', $terms_table, $term_id, $taxonomy ) );
			if ( ! is_string( $sql ) || '' === $sql || ! $this->term_delete_transaction( $context ) ) {
				return $this->abort_term_delete( $context, $this->term_delete_failure() );
			}
			$locked_term = $this->term_delete_db( $db, 'get_row', array( $sql ) );
			if ( ! $this->term_delete_transaction( $context ) ) {
				return $this->abort_term_delete( $context, $this->term_delete_failure() );
			}
			if ( null === $locked_term ) {
				return $this->abort_term_delete( $context, new WP_Error( 'term_not_found', __( 'Term not found.', 'free-library' ), array( 'status' => 404 ) ) );
			}
			if ( ! is_object( $locked_term ) || $this->term_delete_positive( $locked_term->term_id ?? null ) !== (string) $term_id ) {
				return $this->abort_term_delete( $context, $this->term_delete_failure() );
			}
			// A collection type is referenced by collections.term_id; refuse the
			// delete while any collection still names it rather than leaving a
			// dangling reference behind.
			if ( is_string( $taxonomy ) && 'collection_type' === $taxonomy ) {
				$collections_table = Free_Library_Database::instance()->get_table_name( 'collections' );
				$sql               = $this->term_delete_db( $db, 'prepare', array( 'SELECT id FROM %i WHERE term_id = %d ORDER BY id ASC LIMIT 2 FOR UPDATE', $collections_table, $term_id ) );
				if ( ! is_string( $sql ) || '' === $sql || ! $this->term_delete_transaction( $context ) ) {
					return $this->abort_term_delete( $context, $this->term_delete_failure() );
				}
				$referencing_collections = $this->term_delete_db( $db, 'get_results', array( $sql ) );
				if ( ! $this->term_delete_transaction( $context ) || ! is_array( $referencing_collections ) || ! array_is_list( $referencing_collections ) ) {
					return $this->abort_term_delete( $context, $this->term_delete_failure() );
				}
				if ( array() !== $referencing_collections ) {
					return $this->abort_term_delete(
						$context,
						new WP_Error( 'term_in_use', __( 'This term is still used by collections.', 'free-library' ), array( 'status' => 409 ) )
					);
				}
			}
			$sql = $this->term_delete_db( $db, 'prepare', array( 'SELECT i.* FROM %i i INNER JOIN %i r ON r.item_id = i.id WHERE r.term_id = %d ORDER BY i.id ASC FOR UPDATE', $items_table, $rel_table, $term_id ) );
			if ( ! is_string( $sql ) || '' === $sql || ! $this->term_delete_transaction( $context ) ) {
				return $this->abort_term_delete( $context, $this->term_delete_failure() );
			}
			$related_items = $this->term_delete_db( $db, 'get_results', array( $sql ) );
			if ( ! $this->term_delete_transaction( $context ) || ! is_array( $related_items ) || ! array_is_list( $related_items ) ) {
				return $this->abort_term_delete( $context, $this->term_delete_failure() );
			}
			foreach ( $related_items as $related_item ) {
				if ( ! is_object( $related_item ) || false === $this->term_delete_positive( $related_item->id ?? null ) ) {
					return $this->abort_term_delete( $context, $this->term_delete_failure() );
				}
			}
			foreach ( $related_items as $related_item ) {
				if ( ! $this->term_delete_transaction( $context ) ) {
					return $this->abort_term_delete( $context, $this->term_delete_failure() );
				}
				$writable = $this->term_delete_writable( $related_item );
				if ( ! $this->term_delete_transaction( $context ) ) {
					return $this->abort_term_delete( $context, $this->term_delete_failure() );
				}
				if ( is_wp_error( $writable ) ) {
					return $this->abort_term_delete( $context, $writable );
				}
				if ( true !== $writable ) {
					return $this->abort_term_delete( $context, $this->term_delete_failure() );
				}
			}
			if ( ! $this->term_delete_transaction( $context ) ) {
				return $this->abort_term_delete( $context, $this->term_delete_failure() );
			}
			$deleted = $this->term_delete_db( $db, 'delete', array( $rel_table, array( 'term_id' => $term_id ) ) );
			if ( ! $this->term_delete_transaction( $context ) || ! is_int( $deleted ) || $deleted < 0 ) {
				return $this->abort_term_delete( $context, $this->term_delete_failure() );
			}
			$deleted = $this->term_delete_db(
				$db,
				'delete',
				array(
					$terms_table,
					array(
						'term_id'  => $term_id,
						'taxonomy' => $taxonomy,
					),
				)
			);
			if ( ! $this->term_delete_transaction( $context ) || 1 !== $deleted ) {
				return $this->abort_term_delete( $context, $this->term_delete_failure() );
			}
			$committed = $this->term_delete_db( $db, 'query', array( 'COMMIT AND NO CHAIN NO RELEASE' ) );
			if ( ! in_array( $committed, array( 0, 1 ), true ) || false !== $this->term_delete_state( $context ) ) {
				return $this->abort_term_delete( $context, $this->term_delete_failure( 'commit' ) );
			}
			return array( 'id' => $term_id );
		} catch ( Throwable $error ) {
			return null === $context ? $this->term_delete_failure() : $this->abort_term_delete( $context, $this->term_delete_failure() );
		}
	}

	/**
	 * Retain the actual callback result rather than a narrower static promise.
	 *
	 * @param object $item Complete native item row.
	 * @return mixed Native policy response.
	 * @phpstan-impure
	 */
	private function term_delete_writable( object $item ): mixed {
		return free_library_assert_item_library_writable( $item );
	}

	/**
	 * Admit positive native integers without coercing malformed values.
	 *
	 * @param mixed $value Native ID value.
	 * @return string|false
	 */
	private function term_delete_positive( mixed $value ): string|false {
		if ( is_int( $value ) ) {
			return $value > 0 ? (string) $value : false;
		}
		return is_string( $value ) && 1 === preg_match( '/^[1-9][0-9]*$/D', $value ) ? $value : false;
	}

	/**
	 * Check original object identity as a fresh temporal observation.
	 *
	 * @param wpdb $db Captured driver.
	 * @return bool
	 * @phpstan-impure
	 */
	private function term_delete_current( wpdb $db ): bool {
		return ( $GLOBALS['wpdb'] ?? null ) === $db;
	}

	/**
	 * Require clean native diagnostics without clearing uncertain evidence.
	 *
	 * @param wpdb $db Captured driver.
	 * @return bool
	 * @phpstan-impure
	 */
	private function term_delete_clean( wpdb $db ): bool {
		return '' === $this->term_delete_diagnostic( $db );
	}

	/**
	 * Read the factual raw driver diagnostic without coercion.
	 *
	 * @param wpdb $db Captured driver.
	 * @return mixed Native diagnostic value.
	 * @phpstan-impure
	 */
	private function term_delete_diagnostic( wpdb $db ): mixed {
		return get_object_vars( $db )['last_error'] ?? null;
	}

	/**
	 * Check native suppression results at the raw driver boundary.
	 *
	 * @param mixed $value Native result.
	 * @return bool
	 */
	private function term_delete_suppression( mixed $value ): bool {
		return is_bool( $value );
	}

	/**
	 * Contain only the six admitted native calls on the captured driver.
	 *
	 * @param wpdb         $db Captured driver.
	 * @param string       $method Finite native operation.
	 * @param array<mixed> $arguments Native arguments.
	 * @return mixed Native result or false on uncertainty.
	 * @phpstan-impure
	 */
	private function term_delete_db( wpdb $db, string $method, array $arguments ): mixed {
		$previous = null;
		$result   = false;
		try {
			if ( ! is_string( $this->term_delete_diagnostic( $db ) ) ) {
				return false;
			}
			$db->last_error = '';
			$previous       = $db->suppress_errors( true );
			if ( ! $this->term_delete_suppression( $previous ) || ! $this->term_delete_clean( $db ) ) {
				return false;
			}
			$result = match ( $method ) {
				'prepare' => match ( $arguments[0] ?? null ) {
					'SAVEPOINT %i' => $db->prepare( 'SAVEPOINT %i', ...array_slice( $arguments, 1 ) ),
					'RELEASE SAVEPOINT %i' => $db->prepare( 'RELEASE SAVEPOINT %i', ...array_slice( $arguments, 1 ) ),
					'SELECT term_id FROM %i WHERE term_id = %d AND taxonomy = %s FOR UPDATE' => $db->prepare( 'SELECT term_id FROM %i WHERE term_id = %d AND taxonomy = %s FOR UPDATE', ...array_slice( $arguments, 1 ) ),
					'SELECT i.* FROM %i i INNER JOIN %i r ON r.item_id = i.id WHERE r.term_id = %d ORDER BY i.id ASC FOR UPDATE' => $db->prepare( 'SELECT i.* FROM %i i INNER JOIN %i r ON r.item_id = i.id WHERE r.term_id = %d ORDER BY i.id ASC FOR UPDATE', ...array_slice( $arguments, 1 ) ),
					'SELECT id FROM %i WHERE term_id = %d ORDER BY id ASC LIMIT 2 FOR UPDATE' => $db->prepare( 'SELECT id FROM %i WHERE term_id = %d ORDER BY id ASC LIMIT 2 FOR UPDATE', ...array_slice( $arguments, 1 ) ),
					default => false,
				},
				'query' => $db->query( ...$arguments ),
				'get_var' => $db->get_var( ...$arguments ),
				'get_row' => $db->get_row( ...$arguments ),
				'get_results' => $db->get_results( ...$arguments ),
				'delete' => $db->delete( ...$arguments ),
				default => false,
			};
			if ( ! $this->term_delete_clean( $db ) ) {
				$result = false;
			}
		} catch ( Throwable $error ) {
			$result = false;
		} finally {
			if ( is_bool( $previous ) ) {
				try {
					if ( is_string( $this->term_delete_diagnostic( $db ) ) ) {
						$db->last_error = '';
					}
					$restored = $db->suppress_errors( $previous );
					if ( ! $this->term_delete_suppression( $restored ) || ! $this->term_delete_clean( $db ) ) {
						$result = false;
					}
				} catch ( Throwable $error ) {
					$result = false;
				}
			}
		}
		return $result;
	}

	/**
	 * Prove the original physical session around callback-bearing reads.
	 *
	 * @param array{db:wpdb,connection:string,savepoint:string} $context Captured ownership.
	 * @param bool                                              $require_current Require the original global driver too.
	 * @return bool
	 * @phpstan-impure
	 */
	private function term_delete_session( array $context, bool $require_current = true ): bool {
		$db = $context['db'];
		if ( ( $require_current && ! $this->term_delete_current( $db ) ) || ! is_string( $this->term_delete_diagnostic( $db ) ) ) {
			return false;
		}
		$connection = $this->term_delete_positive( $this->term_delete_db( $db, 'get_var', array( 'SELECT CONNECTION_ID()' ) ) );
		return $connection === $context['connection'] && $this->term_delete_clean( $db ) && ( ! $require_current || $this->term_delete_current( $db ) );
	}

	/**
	 * Observe shared active state only within the exact captured session.
	 *
	 * @param array{db:wpdb,connection:string,savepoint:string} $context Captured ownership.
	 * @param bool                                              $require_current Require the original global driver too.
	 * @return bool|null
	 * @phpstan-impure
	 */
	private function term_delete_state( array $context, bool $require_current = true ): ?bool {
		if ( ! $this->term_delete_session( $context, $require_current ) ) {
			return null;
		}
		try {
			$active = Free_Library_Transaction_State::is_active( $context['db'] );
			return $this->term_delete_session( $context, $require_current ) ? $active : null;
		} catch ( Throwable $error ) {
			return null;
		}
	}

	/**
	 * Renew only a surviving private transaction-generation witness.
	 *
	 * @param array{db:wpdb,connection:string,savepoint:string} $context Captured ownership.
	 * @param bool                                              $require_current Require the original global driver too.
	 * @return bool
	 * @phpstan-impure
	 */
	private function term_delete_transaction( array $context, bool $require_current = true ): bool {
		if ( ! $this->term_delete_session( $context, $require_current ) ) {
			return false;
		}
		$db  = $context['db'];
		$sql = $this->term_delete_db( $db, 'prepare', array( 'RELEASE SAVEPOINT %i', $context['savepoint'] ) );
		if ( ! is_string( $sql ) || '' === $sql || ! $this->term_delete_session( $context, $require_current ) ) {
			return false;
		}
		$released = $this->term_delete_db( $db, 'query', array( $sql ) );
		if ( ! in_array( $released, array( 0, 1 ), true ) || ! $this->term_delete_session( $context, $require_current ) ) {
			return false;
		}
		$sql = $this->term_delete_db( $db, 'prepare', array( 'SAVEPOINT %i', $context['savepoint'] ) );
		if ( ! is_string( $sql ) || '' === $sql || ! $this->term_delete_session( $context, $require_current ) ) {
			return false;
		}
		$saved = $this->term_delete_db( $db, 'query', array( $sql ) );
		return in_array( $saved, array( 0, 1 ), true ) && $this->term_delete_session( $context, $require_current );
	}

	/**
	 * Roll back only a positively surviving original owned marker.
	 *
	 * @param array{db:wpdb,connection:string,savepoint:string} $context Captured ownership.
	 * @param WP_Error                                          $error Existing finite failure.
	 * @return WP_Error
	 */
	private function abort_term_delete( array $context, WP_Error $error ): WP_Error {
		try {
			if ( ! $this->term_delete_transaction( $context, false ) ) {
				return $this->term_delete_failure();
			}
			$rolled_back = $this->term_delete_db( $context['db'], 'query', array( 'ROLLBACK AND NO CHAIN NO RELEASE' ) );
			if ( ! in_array( $rolled_back, array( 0, 1 ), true ) || false !== $this->term_delete_state( $context, false ) || ! $this->term_delete_current( $context['db'] ) ) {
				return $this->term_delete_failure();
			}
			return $error;
		} catch ( Throwable $failure ) {
			return $this->term_delete_failure();
		}
	}

	/**
	 * Preserve the existing finite database failure messages.
	 *
	 * @param string $stage Existing failure stage.
	 * @return WP_Error
	 */
	private function term_delete_failure( string $stage = '' ): WP_Error {
		$message = match ( $stage ) {
			'start' => __( 'Failed to start term deletion.', 'free-library' ),
			'commit' => __( 'Failed to commit term deletion.', 'free-library' ),
			default => __( 'Failed to delete the term safely.', 'free-library' ),
		};
		return new WP_Error( 'db_error', $message, array( 'status' => 500 ) );
	}

	/**
	 * Add content categories using the existing hierarchy input.
	 *
	 * @param WP_REST_Request $request Existing transport request.
	 * @return WP_Error|WP_REST_Response
	 */
	public function bulk_add_terms( $request ) {
		if ( ! $this->check_editor_admin_caps( $request ) ) {
			return new WP_Error( 'rest_forbidden', __( 'You do not have permission to perform this action.', 'free-library' ), array( 'status' => 403 ) );
		}

		global $wpdb;
		$db     = $wpdb;
		$params = $request->get_params();

		$taxonomy   = $request['taxonomy'];
		$terms_data = isset( $params['terms'] ) && is_array( $params['terms'] ) ? $params['terms'] : array();

		if ( empty( $terms_data ) ) {
			return new WP_Error( 'bad_request', __( 'Invalid data provided.', 'free-library' ), array( 'status' => 400 ) );
		}
		if ( 'content_category' !== $taxonomy ) {
			return new WP_Error( 'bad_request', __( 'Bulk add is not supported for this taxonomy.', 'free-library' ), array( 'status' => 400 ) );
		}

		$normalized_terms_data = Free_Library_Term_Input_Contract::normalize_bulk( $terms_data );
		if ( is_wp_error( $normalized_terms_data ) ) {
			return $normalized_terms_data;
		}
		$terms_data = $normalized_terms_data;

		$db_manager       = Free_Library_Database::instance();
		$terms_table      = $db_manager->get_table_name( 'terms' );
		$taxonomy_service = new Free_Library_Taxonomy_Service();
		$category_writer  = new Free_Library_Category_Write_Service();

		$parent_ids_by_level = array( -1 => 0 );
		$added_count         = 0;
		$skipped_count       = 0;

		foreach ( $terms_data as $term_info ) {
			$term_name = sanitize_text_field( wp_unslash( free_library_decode_input( $term_info['name'] ) ) );
			$level     = $term_info['level'];

			if ( empty( $term_name ) ) {
				continue;
			}

			$parent_id = isset( $parent_ids_by_level[ $level - 1 ] ) ? $parent_ids_by_level[ $level - 1 ] : 0;

			$parent_result = $taxonomy_service->get_term_id_by_name_result( $term_name, $taxonomy, $parent_id );
			if ( $parent_result['query_failed'] ) {
				return $this->bulk_add_failure( $db, $added_count > 0 );
			}
			$exists = $parent_result['value'];

			if ( ! $exists ) {
				$fallback_result = $taxonomy_service->get_term_id_by_name_result( $term_name, $taxonomy );
				if ( $fallback_result['query_failed'] ) {
					return $this->bulk_add_failure( $db, $added_count > 0 );
				}
				$exists = $fallback_result['value'];
			}

			if ( $exists ) {
				$parent_ids_by_level[ $level ] = $exists;
				++$skipped_count;
				continue;
			}

			$slug_base = sanitize_title( $term_name );
			$slug      = self::bounded_term_slug( $slug_base );
			$i         = 2;
			while ( true ) {
				$slug_result = $taxonomy_service->get_term_id_by_slug_result( $slug, $taxonomy );
				if ( $slug_result['query_failed'] ) {
					return $this->bulk_add_failure( $db, $added_count > 0 );
				}
				$slug_exists = $slug_result['value'];
				if ( ! $slug_exists ) {
					break;
				}
				$slug = self::bounded_term_slug( $slug_base, $i++ );
			}

			$data = array(
				'taxonomy' => $taxonomy,
				'name'     => $term_name,
				'slug'     => $slug,
				'parent'   => $parent_id,
			);

			$saved = $category_writer->create( $db, $terms_table, $data );

			if ( $saved['query_failed'] ) {
				return $this->bulk_add_failure( $db, $added_count > 0 || $saved['may_have_changed'] );
			}

			$new_term_id                   = $saved['term_id'];
			$parent_ids_by_level[ $level ] = $new_term_id;
			++$added_count;
		}

		$added_message   = sprintf(
			/* translators: %d: number of terms added. */
			_n( '%d term was added successfully.', '%d terms were added successfully.', $added_count, 'free-library' ),
			$added_count
		);
		$skipped_message = sprintf(
			/* translators: %d: number of terms that already existed. */
			_n( '%d term already existed and was skipped.', '%d terms already existed and were skipped.', $skipped_count, 'free-library' ),
			$skipped_count
		);
		$message         = sprintf(
			/* translators: 1: sentence about the terms added, 2: sentence about the terms skipped. */
			__( '%1$s %2$s', 'free-library' ),
			$added_message,
			$skipped_message
		);

		if ( $added_count > 0 ) {
			$this->attempt_public_cache_completion( $db );
		}

		return new WP_REST_Response( array( 'message' => $message ), 200 );
	}

	/**
	 * Report failed bulk proof while retaining possible persisted effects.
	 *
	 * @param wpdb $db The database owner captured by the request.
	 * @param bool $may_have_changed Whether an earlier or current write may have persisted.
	 * @return WP_Error
	 */
	private function bulk_add_failure( wpdb $db, bool $may_have_changed ): WP_Error {
		$failure = new WP_Error( 'db_error', __( 'The taxonomy terms could not be saved.', 'free-library' ), array( 'status' => 500 ) );
		if ( $may_have_changed ) {
			$this->attempt_public_cache_completion( $db );
		}

		return $failure;
	}

	/**
	 * Attempt the existing best-effort cache completion on the captured driver.
	 *
	 * @param wpdb $db Driver captured before the write or response is prepared.
	 * @return void
	 */
	private function attempt_public_cache_completion( wpdb $db ): void {
		if ( ! class_exists( 'Free_Library_Public_Cache_Completion' ) || ( $GLOBALS['wpdb'] ?? null ) !== $db ) {
			return;
		}

		try {
			Free_Library_Public_Cache_Completion::complete();
		} catch ( Throwable $error ) {
			return;
		}
	}

	/**
	 * Check the existing taxonomy editor capability.
	 *
	 * @param mixed $request Unused route request.
	 * @return bool
	 */
	public function check_editor_admin_caps( $request ) {
		return free_library_is_editor_or_admin();
	}
}

<?php
/**
 * Free Library collection REST boundary.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/core/class-free-library-own-works.php';

if ( ! class_exists( 'Free_Library_Sharing_Token' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-sharing-token.php';
}

if ( ! class_exists( 'Free_Library_Sharing_Removal_Input' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-sharing-removal-input.php';
}

if ( ! class_exists( 'Free_Library_Share_Notification_Store', false ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-share-notification-store.php';
}

if ( ! class_exists( 'Free_Library_Policy_Service' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-policy-service.php';
}

require_once dirname( __DIR__ ) . '/core/class-free-library-network-group-navigation-adapter.php';

/**
 * Preserve collection operation authorities and response contracts.
 *
 * @phpstan-type CollectionReadingSummary array{
 *     progress_count:int,
 *     saved_count:int,
 *     annotation_counts:array{bookmark:int,highlight:int,note:int,citation:int},
 *     latest_activity_at:mixed,
 *     latest_progress_at:mixed,
 *     latest_saved_at:mixed
 * }
 */
class Free_Library_REST_Collections_Controller {

	/**
	 * Current Library REST namespace.
	 *
	 * @var string
	 */
	protected $namespace;

	/**
	 * Collection route base.
	 *
	 * @var string
	 */
	protected $rest_base = 'collections';

	/**
	 * Initialize the current REST namespace.
	 */
	public function __construct() {
		$this->namespace = Free_Library_REST_API::instance()->get_namespace();
	}

	/**
	 * Register collection routes with their existing authorities.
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
					'callback'            => array( $this, 'get_collections' ),
					'permission_callback' => '__return_true',
					'args'                => array(
						'type'     => array(
							'description'       => __( 'Filter by collection type slug.', 'free-library' ),
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_key',
						),
						'page'     => array(
							'type'    => 'integer',
							'default' => 1,
							'minimum' => 1,
						),
						'per_page' => array(
							'type'    => 'integer',
							'default' => 100,
							'minimum' => 1,
							'maximum' => 200,
						),
						'submitter' => array(
							'description' => __( 'Filter collections by author ID.', 'free-library' ),
							'type'        => 'integer',
							'minimum'     => 0,
						),
						'bp_group_id' => array(
							'description' => __( 'Filter collections by BuddyPress group ID.', 'free-library' ),
							'type'        => 'integer',
							'minimum'     => 0,
						),
						'include' => array(
							'description' => __( 'Limit the result to these collection IDs.', 'free-library' ),
							'type'        => 'array',
							'items'       => array( 'type' => 'integer' ),
						),
						'include_item_ids' => array(
							'description' => __( 'Include visible item IDs in each collection.', 'free-library' ),
							'type'        => 'boolean',
							'default'     => false,
						),
						'include_reading_summary' => array(
							'description' => __( 'Include the current user reading summary in each collection.', 'free-library' ),
							'type'        => 'boolean',
							'default'     => false,
						),
					),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_collection' ),
					'permission_callback' => array( $this, 'manage_collection_permissions_check' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/shared-with-me',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_shared_with_me' ),
					'permission_callback' => array( $this, 'check_logged_in' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>[\d]+)/share',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_collection_sharing' ),
					'permission_callback' => array( $this, 'share_collection_permissions_check' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'share_collection' ),
					'permission_callback' => array( $this, 'share_collection_permissions_check' ),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'unshare_collection' ),
					'permission_callback' => array( $this, 'share_collection_permissions_check' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>[\\d]+)/items',
			array(
				array(
					'methods'             => 'PATCH',
					'callback'            => array( $this, 'mutate_membership' ),
					'permission_callback' => array( $this, 'check_logged_in' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/slug/(?P<slug>[^/]+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_collection_by_slug' ),
					'permission_callback' => '__return_true',
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>[\d]+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_collection' ),
					'permission_callback' => '__return_true',
					'args'                => array(
						'id'              => array(
							'description' => __( 'Unique identifier for the collection.', 'free-library' ),
							'type'        => 'integer',
						),
						'item_scope'      => array(
							'description' => __( 'Limit collection items to direct members.', 'free-library' ),
							'type'        => 'string',
							'enum'        => array( 'direct' ),
						),
						'navigation_only' => array(
							'description' => __( 'Return only collection navigation for the current viewer.', 'free-library' ),
							'type'        => 'boolean',
							'default'     => false,
						),
						'include_item_ids' => array(
							'description' => __( 'Include visible item IDs in the collection.', 'free-library' ),
							'type'        => 'boolean',
							'default'     => false,
						),
						'include_reading_summary' => array(
							'description' => __( 'Include the current user reading summary in the collection.', 'free-library' ),
							'type'        => 'boolean',
							'default'     => false,
						),
					),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_collection' ),
					'permission_callback' => array( $this, 'manage_collection_permissions_check' ),
					'args'                => array(
						'id' => array(
							'description' => __( 'Unique identifier for the collection.', 'free-library' ),
							'type'        => 'integer',
						),
					),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_collection' ),
					'permission_callback' => array( $this, 'manage_collection_permissions_check' ),
					'args'                => array(
						'id' => array(
							'description' => __( 'Unique identifier for the collection.', 'free-library' ),
							'type'        => 'integer',
						),
					),
				),
			)
		);
	}

	/**
	 * Read one policy-filtered page of collections.
	 *
	 * @param WP_REST_Request $request Current WordPress REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_collections( $request ) {
		global $wpdb;
		$db_manager        = Free_Library_Database::instance();
		$collections_table = $db_manager->get_table_name( 'collections' );
		$cache_key         = '';
		if (
			function_exists( 'free_library_public_cache_enabled' )
			&& function_exists( 'free_library_public_read_cache_key' )
			&& function_exists( 'free_library_public_read_cache_get' )
			&& function_exists( 'free_library_public_read_cache_put' )
			&& free_library_public_cache_enabled()
			&& '' === free_library_get_request_share_token( $request )
			&& 'direct' !== $request->get_param( 'item_scope' )
		) {
			$cache_key = free_library_public_read_cache_key( 'rest_collections_v1', array( 'params' => $request->get_params() ) );
			$cached    = free_library_public_read_cache_get( $cache_key );
			if ( is_array( $cached ) && isset( $cached['data'], $cached['total'], $cached['pages'] ) && is_array( $cached['data'] ) && is_int( $cached['total'] ) && is_int( $cached['pages'] ) ) {
				$response = new WP_REST_Response( $cached['data'], 200 );
				$response->header( 'X-WP-Total', (string) $cached['total'] );
				$response->header( 'X-WP-TotalPages', (string) $cached['pages'] );
				return $response;
			}
		}

		$sql    = "SELECT c.* FROM {$collections_table} c";
		$params = array();
		$where  = array();

		if ( ! empty( $request['type'] ) ) {
			$terms_table = $db_manager->get_table_name( 'terms' );
			$sql        .= " LEFT JOIN {$terms_table} t ON c.term_id = t.term_id";
			$where[]     = "t.slug = %s AND t.taxonomy = 'collection_type'";
			$params[]    = $request['type'];
		}

		if ( ! empty( $request['submitter'] ) ) {
			$where[]  = 'c.author_id = %d';
			$params[] = (int) $request['submitter'];
		}

		if ( isset( $request['bp_group_id'] ) ) {
			$where[]  = 'c.bp_group_id = %d';
			$params[] = (int) $request['bp_group_id'];
		}

		if ( isset( $request['include'] ) ) {
			$include_ids = array_values( array_unique( array_filter( array_map( 'intval', (array) $request['include'] ) ) ) );
			if ( empty( $include_ids ) ) {
				$empty_response = new WP_REST_Response( array(), 200 );
				$empty_response->header( 'X-WP-Total', '0' );
				$empty_response->header( 'X-WP-TotalPages', '0' );
				return $empty_response;
			}
			$placeholders = implode( ',', array_fill( 0, count( $include_ids ), '%d' ) );
			$where[]      = "c.id IN ({$placeholders})";
			$params       = array_merge( $params, $include_ids );
		}

		$discovery_scope = Free_Library_Policy_Service::begin_collection_discovery();
		if ( ! $discovery_scope->is_valid() ) {
			return new WP_Error( 'db_error', __( 'The collections could not be loaded.', 'free-library' ), array( 'status' => 500 ) );
		}
		$discovery_predicates = $discovery_scope->initial_predicates();
		$where                = array_merge( $where, $discovery_predicates['where'] );
		$params               = array_merge( $params, $discovery_predicates['query_params'] );

		if ( ! empty( $where ) ) {
			$sql .= ' WHERE ' . implode( ' AND ', $where );
		}

		// The total counts the same filtered, policy-scoped set as the page below.
		$count_sql    = str_replace( 'SELECT c.* FROM', 'SELECT COUNT(*) FROM', $sql );
		$count_params = $params;

		$requested_page     = $request['page'];
		$page               = max( 1, (int) ( $requested_page ? $requested_page : 1 ) );
		$requested_per_page = $request['per_page'];
		$per_page           = min( 200, max( 1, (int) ( $requested_per_page ? $requested_per_page : 100 ) ) );
		$sql               .= ' ORDER BY c.title ASC, c.id ASC LIMIT %d OFFSET %d';
		$params[]           = $per_page;
		$params[]           = ( $page - 1 ) * $per_page;

		$collections = $wpdb->get_results(
			$wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Table identifiers and SQL fragments are controller-owned; all request values and generated IDs use the matching prepared arguments.
				$sql,
				$params
			)
		);
		if ( ! empty( $wpdb->last_error ) ) {
			return new WP_Error( 'db_error', __( 'The collections could not be loaded.', 'free-library' ), array( 'status' => 500 ) );
		}

		$count_query = empty( $count_params )
			? $count_sql
			: $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Table identifiers and SQL fragments are controller-owned; all request values and generated IDs use the matching prepared arguments.
				$count_sql,
				$count_params
			);
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The count query is either a placeholder-free controller query or prepared immediately above.
		$total = (int) $wpdb->get_var( $count_query );
		if ( ! empty( $wpdb->last_error ) ) {
			return new WP_Error( 'db_error', __( 'The collections could not be loaded.', 'free-library' ), array( 'status' => 500 ) );
		}

		$data = array();
		if ( ! empty( $collections ) ) {
			$item_scope = $request->get_param( 'item_scope' );
			$delegated  = class_exists( 'Free_Library_OAuth_Context' ) && null !== Free_Library_OAuth_Context::current();
			$batch      = '' === free_library_get_request_share_token( $request )
				&& 'direct' !== $item_scope
				&& ! $delegated;
			if ( $batch ) {
				$data = $this->prepare_collection_list_page( $collections, $request );
				if ( is_wp_error( $data ) ) {
					return $data;
				}
			} else {
				foreach ( $collections as $collection ) {
					// Pass false to skip fetching heavy item lists for the management table view.
					$collection_data = $this->prepare_item_for_response( $collection, $request, false );
					if ( is_wp_error( $collection_data ) ) {
						return $collection_data;
					}
					$data[] = $this->prepare_response_for_collection( $collection_data );
				}
			}
		}

		$total_pages = intdiv( $total, $per_page ) + ( 0 === $total % $per_page ? 0 : 1 );
		if ( '' !== $cache_key ) {
			free_library_public_read_cache_put(
				$cache_key,
				array(
					'data'  => $data,
					'total' => (int) $total,
					'pages' => $total_pages,
				)
			);
		}
		$response = new WP_REST_Response( $data, 200 );
		$response->header( 'X-WP-Total', (string) $total );
		$response->header( 'X-WP-TotalPages', (string) $total_pages );
		return $response;
	}

	/**
	 * Prepare one listed page of collections from bounded batched queries.
	 *
	 * Descendants are resolved once for the page, item counts use the shared
	 * discovery predicate, and previews use at most four ranked image sources
	 * per collection. LMS-marked rows stay on the canonical row classifier.
	 *
	 * @param array<int,mixed> $collections Raw collection rows from the page query.
	 * @param WP_REST_Request  $request     Current WordPress REST request.
	 * @return array<int,mixed>|WP_Error Flattened list rows or a finite read error.
	 */
	private function prepare_collection_list_page( $collections, $request ) {
		$item_scope = $request->get_param( 'item_scope' );
		if ( null !== $item_scope && 'direct' !== $item_scope ) {
			return new WP_Error( 'rest_invalid_param', __( 'Invalid collection item scope.', 'free-library' ), array( 'status' => 400 ) );
		}
		global $wpdb;
		$db_manager        = Free_Library_Database::instance();
		$items_table       = $db_manager->get_table_name( 'items' );
		$rel_table         = $db_manager->get_table_name( 'collection_relationships' );
		$terms_table       = $db_manager->get_table_name( 'terms' );
		$collections_table = $db_manager->get_table_name( 'collections' );

		$root_ids = array();
		foreach ( (array) $collections as $collection ) {
			$collection_id = (int) ( $collection->id ?? 0 );
			if ( $collection_id > 0 ) {
				$root_ids[ $collection_id ] = true;
			}
		}
		$root_ids = array_keys( $root_ids );

		// One hierarchy read feeds every listed root's descendant set.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The collections table identifier is fixed by Free_Library_Database.
		$hierarchy_rows = $wpdb->get_results( "SELECT id, parent_id FROM {$collections_table}" );
		if ( ! empty( $wpdb->last_error ) || ! is_array( $hierarchy_rows ) ) {
			return new WP_Error( 'db_error', __( 'The collection hierarchy could not be loaded.', 'free-library' ), array( 'status' => 500 ) );
		}
		$children = array();
		foreach ( $hierarchy_rows as $hierarchy_row ) {
			$hierarchy_id     = (int) ( $hierarchy_row->id ?? 0 );
			$hierarchy_parent = (int) ( $hierarchy_row->parent_id ?? 0 );
			if ( $hierarchy_id > 0 && $hierarchy_parent > 0 ) {
				$children[ $hierarchy_parent ][ $hierarchy_id ] = true;
			}
		}
		$trees = array();
		foreach ( $root_ids as $root_id ) {
			$visited = array( $root_id => true );
			$tree    = array( $root_id );
			$queue   = array( $root_id );
			while ( ! empty( $queue ) ) {
				if ( count( $visited ) > 1000 ) {
					return new WP_Error( 'db_error', __( 'The collection hierarchy is too large to load.', 'free-library' ), array( 'status' => 500 ) );
				}
				$parent_id = (int) array_shift( $queue );
				foreach ( array_keys( $children[ $parent_id ] ?? array() ) as $child_id ) {
					if ( isset( $visited[ $child_id ] ) ) {
						continue;
					}
					$visited[ $child_id ] = true;
					$tree[]                = $child_id;
					$queue[]               = $child_id;
				}
			}
			$trees[ $root_id ] = $tree;
		}
		$tree_branches = array();
		foreach ( $trees as $root_id => $tree_ids ) {
			foreach ( $tree_ids as $collection_id ) {
				$tree_branches[] = 'SELECT ' . (int) $root_id . ' AS root_id, ' . (int) $collection_id . ' AS collection_id';
			}
		}
		$tree_sql = empty( $tree_branches )
			? 'SELECT 0 AS root_id, 0 AS collection_id WHERE 1 = 0'
			: implode( ' UNION ALL ', $tree_branches );

		$term_ids = array();
		foreach ( (array) $collections as $collection ) {
			$term_id = (int) ( $collection->term_id ?? 0 );
			if ( $term_id > 0 ) {
				$term_ids[ $term_id ] = true;
			}
		}
		$terms = array();
		if ( ! empty( $term_ids ) ) {
			$term_ids          = array_keys( $term_ids );
			$term_placeholders = implode( ',', array_fill( 0, count( $term_ids ), '%d' ) );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- The terms table identifier is fixed and the generated placeholders are typed integer values.
			$term_rows = $wpdb->get_results( $wpdb->prepare( "SELECT term_id, name, slug FROM {$terms_table} WHERE term_id IN ({$term_placeholders})", ...$term_ids ) );
			if ( ! empty( $wpdb->last_error ) || ! is_array( $term_rows ) ) {
				return new WP_Error( 'db_error', __( 'The collection type could not be loaded.', 'free-library' ), array( 'status' => 500 ) );
			}
			foreach ( $term_rows as $term_row ) {
				$term_id = (int) ( $term_row->term_id ?? 0 );
				if ( $term_id > 0 && is_string( $term_row->name ?? null ) && is_string( $term_row->slug ?? null ) ) {
					$terms[ $term_id ] = array(
						'name' => $term_row->name,
						'slug' => $term_row->slug,
					);
				}
			}
		}

		$discovery_scope = Free_Library_Policy_Service::begin_catalogue_discovery( array( 'include' => array( 1 ) ) );
		if ( ! $discovery_scope->is_valid() ) {
			return new WP_Error( 'db_error', __( 'The collection items could not be loaded.', 'free-library' ), array( 'status' => 500 ) );
		}
		$predicates    = $discovery_scope->initial_predicates();
		$policy_where  = array( "i.status = 'publish'" );
		foreach ( $predicates['where'] as $clause ) {
			$policy_where[] = '(' . $clause . ')';
		}
		$policy_params    = array_values( $predicates['query_params'] );
		$potential_sql    = "(COALESCE(i.lms_mode, 0) NOT IN (0, 1) OR COALESCE(i.extra_data, '') LIKE %s OR COALESCE(i.extra_data, '') LIKE %s OR COALESCE(i.extra_data, '') LIKE %s)";
		$potential_params = array( '%lms_course_id%', '%lms_sync_mode%', '%lms_entity_type%' );
		$ordinary_where   = implode( ' AND ', array_merge( $policy_where, array( 'i.parent_id = 0', 'NOT ' . $potential_sql ) ) );
		$ordinary_params  = array_merge( $policy_params, $potential_params );

		$include_item_ids        = $this->rest_boolean_param( $request->get_param( 'include_item_ids' ) );
		$include_reading_summary = $this->rest_boolean_param( $request->get_param( 'include_reading_summary' ) );
		$need_ids                = $include_item_ids || $include_reading_summary;
		$counts                  = array_fill_keys( $root_ids, 0 );
		$visible_sets            = array_fill_keys( $root_ids, array() );
		$ordered_ids             = array_fill_keys( $root_ids, array() );

		if ( $need_ids ) {
			$ordinary_sql = "SELECT trees.root_id, i.id, i.date_created FROM ({$tree_sql}) trees INNER JOIN {$rel_table} r ON r.collection_id = trees.collection_id INNER JOIN {$items_table} i ON i.id = r.item_id WHERE {$ordinary_where} ORDER BY trees.root_id ASC, i.date_created DESC, i.id ASC";
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The derived tree map and table identifiers are controller-owned; every policy value is bound.
			$ordinary_rows = $wpdb->get_results( $wpdb->prepare( $ordinary_sql, $ordinary_params ) );
			if ( ! empty( $wpdb->last_error ) || ! is_array( $ordinary_rows ) ) {
				return new WP_Error( 'db_error', __( 'The collection items could not be loaded.', 'free-library' ), array( 'status' => 500 ) );
			}
			foreach ( $ordinary_rows as $ordinary_row ) {
				$root_id = (int) ( $ordinary_row->root_id ?? 0 );
				$item_id = (int) ( $ordinary_row->id ?? 0 );
				if ( $item_id > 0 && array_key_exists( $root_id, $visible_sets ) && ! isset( $visible_sets[ $root_id ][ $item_id ] ) ) {
					$visible_sets[ $root_id ][ $item_id ] = true;
					$ordered_ids[ $root_id ][]            = $item_id;
				}
			}
			foreach ( $root_ids as $root_id ) {
				$counts[ $root_id ] = count( $visible_sets[ $root_id ] );
			}
		} else {
			$count_sql = "SELECT trees.root_id, COUNT(DISTINCT i.id) AS item_count FROM ({$tree_sql}) trees INNER JOIN {$rel_table} r ON r.collection_id = trees.collection_id INNER JOIN {$items_table} i ON i.id = r.item_id WHERE {$ordinary_where} GROUP BY trees.root_id";
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The derived tree map and table identifiers are controller-owned; every policy value is bound.
			$count_rows = $wpdb->get_results( $wpdb->prepare( $count_sql, $ordinary_params ) );
			if ( ! empty( $wpdb->last_error ) || ! is_array( $count_rows ) ) {
				return new WP_Error( 'db_error', __( 'The collection items could not be loaded.', 'free-library' ), array( 'status' => 500 ) );
			}
			foreach ( $count_rows as $count_row ) {
				$root_id = (int) ( $count_row->root_id ?? 0 );
				if ( array_key_exists( $root_id, $counts ) ) {
					$counts[ $root_id ] = max( 0, (int) ( $count_row->item_count ?? 0 ) );
				}
			}
		}

		$potential_select = "SELECT trees.root_id, i.id, i.status, i.parent_id, i.visibility, i.access_level, i.author_id, i.sharing_token, i.lms_mode, i.extra_data, i.date_created, i.thumbnail_path, i.content_revision, i.date_modified FROM ({$tree_sql}) trees INNER JOIN {$rel_table} r ON r.collection_id = trees.collection_id INNER JOIN {$items_table} i ON i.id = r.item_id WHERE i.status = 'publish' AND i.parent_id = 0 AND {$potential_sql} ORDER BY trees.root_id ASC, i.date_created DESC, i.id ASC";
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The derived tree map and table identifiers are controller-owned; the potential marker patterns are bound.
		$potential_rows = $wpdb->get_results( $wpdb->prepare( $potential_select, $potential_params ) );
		if ( ! empty( $wpdb->last_error ) || ! is_array( $potential_rows ) ) {
			return new WP_Error( 'db_error', __( 'The collection items could not be loaded.', 'free-library' ), array( 'status' => 500 ) );
		}
		$potential_cache      = array();
		$potential_seen       = array();
		$complex_previews     = array_fill_keys( $root_ids, array() );
		$complex_preview_seen = array_fill_keys( $root_ids, array() );
		$placeholder_collection = (object) array(
			'visibility'    => '',
			'bp_group_id'   => 0,
			'author_id'     => 0,
			'sharing_token' => '',
		);
		foreach ( $potential_rows as $potential_row ) {
			$root_id = (int) ( $potential_row->root_id ?? 0 );
			$item_id = (int) ( $potential_row->id ?? 0 );
			if ( $item_id < 1 || ! array_key_exists( $root_id, $counts ) ) {
				continue;
			}
			if ( ! array_key_exists( $item_id, $potential_cache ) ) {
				$item                    = $this->collection_list_item_row( $potential_row );
				$potential_cache[ $item_id ] = array(
					'visible' => (bool) $this->collection_item_is_visible( $item, $placeholder_collection, false, null ),
					'item'    => $item,
				);
			}
			if ( empty( $potential_cache[ $item_id ]['visible'] ) || isset( $potential_seen[ $root_id ][ $item_id ] ) ) {
				continue;
			}
			$potential_seen[ $root_id ][ $item_id ] = true;
			if ( $need_ids ) {
				if ( ! isset( $visible_sets[ $root_id ][ $item_id ] ) ) {
					$visible_sets[ $root_id ][ $item_id ] = true;
					$ordered_ids[ $root_id ][]            = $item_id;
					$counts[ $root_id ]                   = count( $visible_sets[ $root_id ] );
				}
			} else {
				++$counts[ $root_id ];
			}
			$item = $potential_cache[ $item_id ]['item'];
			if ( is_string( $item->thumbnail_path ?? null ) && '' !== $item->thumbnail_path ) {
				$complex_previews[ $root_id ][]            = array(
					'date' => (string) ( $item->date_created ?? '' ),
					'id'   => $item_id,
					'item' => $item,
				);
				$complex_preview_seen[ $root_id ][ $item_id ] = true;
			}
		}

		$simple_sql = "SELECT preview.root_id, preview.thumbnail_path, preview.preview_item_id, preview.latest_at FROM ( SELECT simple.root_id, simple.thumbnail_path, simple.preview_item_id, simple.latest_at, ROW_NUMBER() OVER (PARTITION BY simple.root_id ORDER BY simple.latest_at DESC, simple.preview_item_id ASC) AS preview_rank FROM ( SELECT trees.root_id, i.thumbnail_path, MIN(i.id) AS preview_item_id, MAX(i.date_created) AS latest_at FROM ({$tree_sql}) trees INNER JOIN {$rel_table} r ON r.collection_id = trees.collection_id INNER JOIN {$items_table} i ON i.id = r.item_id WHERE {$ordinary_where} AND i.thumbnail_path IS NOT NULL AND i.thumbnail_path <> '' AND (i.visibility IS NULL OR i.visibility <> 'private') AND i.thumbnail_path NOT LIKE %s GROUP BY trees.root_id, i.thumbnail_path ) simple ) preview WHERE preview.preview_rank <= 4 ORDER BY preview.root_id ASC, preview.preview_rank ASC";
		$preview_params = array_merge( $ordinary_params, array( 'protected-local://%' ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The derived tree map and table identifiers are controller-owned; every policy and path pattern value is bound.
		$simple_rows = $wpdb->get_results( $wpdb->prepare( $simple_sql, $preview_params ) );
		if ( ! empty( $wpdb->last_error ) || ! is_array( $simple_rows ) ) {
			return new WP_Error( 'db_error', __( 'The collection items could not be loaded.', 'free-library' ), array( 'status' => 500 ) );
		}
		$simple_previews = array_fill_keys( $root_ids, array() );
		foreach ( $simple_rows as $simple_row ) {
			$root_id = (int) ( $simple_row->root_id ?? 0 );
			$item_id = (int) ( $simple_row->preview_item_id ?? 0 );
			$path    = (string) ( $simple_row->thumbnail_path ?? '' );
			if ( $item_id > 0 && '' !== $path && array_key_exists( $root_id, $simple_previews ) ) {
				$simple_previews[ $root_id ][] = array(
					'date' => (string) ( $simple_row->latest_at ?? '' ),
					'id'   => $item_id,
					'item' => (object) array(
						'id'             => $item_id,
						'thumbnail_path' => $path,
						'visibility'     => 'public',
					),
				);
			}
		}

		$complex_sql = "SELECT trees.root_id, i.id, i.status, i.parent_id, i.visibility, i.access_level, i.author_id, i.sharing_token, i.lms_mode, i.extra_data, i.date_created, i.thumbnail_path, i.content_revision, i.date_modified FROM ({$tree_sql}) trees INNER JOIN {$rel_table} r ON r.collection_id = trees.collection_id INNER JOIN {$items_table} i ON i.id = r.item_id WHERE {$ordinary_where} AND i.thumbnail_path IS NOT NULL AND i.thumbnail_path <> '' AND (i.visibility = 'private' OR i.thumbnail_path LIKE %s) ORDER BY trees.root_id ASC, i.date_created DESC, i.id ASC";
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The derived tree map and table identifiers are controller-owned; every policy and path pattern value is bound.
		$complex_rows = $wpdb->get_results( $wpdb->prepare( $complex_sql, $preview_params ) );
		if ( ! empty( $wpdb->last_error ) || ! is_array( $complex_rows ) ) {
			return new WP_Error( 'db_error', __( 'The collection items could not be loaded.', 'free-library' ), array( 'status' => 500 ) );
		}
		foreach ( $complex_rows as $complex_row ) {
			$root_id = (int) ( $complex_row->root_id ?? 0 );
			$item_id = (int) ( $complex_row->id ?? 0 );
			if ( $item_id < 1 || ! array_key_exists( $root_id, $complex_previews ) || isset( $complex_preview_seen[ $root_id ][ $item_id ] ) ) {
				continue;
			}
			$complex_preview_seen[ $root_id ][ $item_id ] = true;
			$item                                        = $this->collection_list_item_row( $complex_row );
			$complex_previews[ $root_id ][]              = array(
				'date' => (string) ( $item->date_created ?? '' ),
				'id'   => $item_id,
				'item' => $item,
			);
		}

		$previews = array_fill_keys( $root_ids, array() );
		foreach ( $root_ids as $root_id ) {
			$candidates = array_merge( $simple_previews[ $root_id ], $complex_previews[ $root_id ] );
			if ( empty( $candidates ) ) {
				continue;
			}
			usort(
				$candidates,
				static function ( $left, $right ) {
					$date_order = strcmp( (string) $right['date'], (string) $left['date'] );
					return 0 !== $date_order ? $date_order : ( (int) $left['id'] <=> (int) $right['id'] );
				}
			);
			$previews[ $root_id ] = $this->get_collection_preview_images( array_map( static fn( $candidate ) => $candidate['item'], $candidates ) );
		}

		$summaries = array();
		if ( $include_reading_summary ) {
			$summaries = $this->get_collection_reading_summaries( $ordered_ids, $root_ids );
			if ( is_wp_error( $summaries ) ) {
				return $summaries;
			}
		}

		$data = array();
		foreach ( (array) $collections as $collection ) {
			$root_id                    = (int) ( $collection->id ?? 0 );
			$row                        = $this->build_collection_list_data( $collection, $request, $terms );
			$row['item_count']          = isset( $counts[ $root_id ] ) ? (int) $counts[ $root_id ] : 0;
			if ( $include_item_ids ) {
				$row['item_ids'] = isset( $ordered_ids[ $root_id ] ) ? array_map( 'intval', $ordered_ids[ $root_id ] ) : array();
			}
			if ( $include_reading_summary ) {
				$row['reading_summary'] = $summaries[ $root_id ] ?? $this->empty_collection_reading_summary();
			}
			$row['preview_images']  = $previews[ $root_id ] ?? array();
			$row['thumbnail_image'] = $row['preview_images'][0] ?? null;
			$row['thumbnail_url']   = $row['thumbnail_image']['src'] ?? null;
			$response               = new WP_REST_Response( $row );
			$response->add_links( $this->prepare_links( $collection ) );
			$data[] = $this->prepare_response_for_collection( $response );
		}
		return $data;
	}

	/**
	 * Build the consumed item fields from one lightweight list row.
	 *
	 * @param mixed $row Raw item row object.
	 * @return object Item object carrying only policy and cover fields.
	 */
	private function collection_list_item_row( $row ) {
		return (object) array(
			'id'               => (int) ( $row->id ?? 0 ),
			'status'           => (string) ( $row->status ?? 'publish' ),
			'parent_id'        => (int) ( $row->parent_id ?? 0 ),
			'visibility'       => (string) ( $row->visibility ?? 'public' ),
			'access_level'     => (string) ( $row->access_level ?? 'default' ),
			'author_id'        => (int) ( $row->author_id ?? 0 ),
			'sharing_token'    => $row->sharing_token ?? '',
			'lms_mode'         => $row->lms_mode ?? 0,
			'extra_data'       => $row->extra_data ?? '',
			'date_created'     => (string) ( $row->date_created ?? '' ),
			'thumbnail_path'   => $row->thumbnail_path ?? '',
			'content_revision' => (int) ( $row->content_revision ?? 0 ),
			'date_modified'    => $row->date_modified ?? '',
		);
	}

	/**
	 * Build the shared collection list metadata fields.
	 *
	 * @param mixed           $collection Raw collection row.
	 * @param WP_REST_Request $request    Current REST request.
	 * @param array<int,array{name:string,slug:string}> $terms Batched term labels keyed by term ID.
	 * @return array<string,mixed> Prepared collection list row.
	 */
	private function build_collection_list_data( $collection, $request, array $terms ) {
		$data = (array) $collection;
		if ( 'direct' === $request->get_param( 'item_scope' ) ) {
			$data['item_scope'] = 'direct';
		}
		$data['title']         = stripslashes( (string) ( $data['title'] ?? '' ) );
		$data['description']   = wp_kses_post( stripslashes( (string) ( $data['description'] ?? '' ) ) );
		$data['permalink']     = free_library_get_collection_permalink( (string) ( $collection->slug ?? '' ) );
		$data['type']          = null;
		$data['parent_id']     = (int) ( $collection->parent_id ?? 0 );
		$data['display_mode']  = $collection->display_mode ?? 'items';
		$data['visibility']    = $collection->visibility ?? 'public';
		// A secret link is read by the sharing route only.
		unset( $data['sharing_token'] );
		$data['bp_group_id']   = (int) ( $collection->bp_group_id ?? 0 );
		$data['can_manage']    = free_library_user_can_manage_collection( $collection );
		$data['can_share']     = free_library_user_can_share_collection( $collection );
		$data['capabilities']  = array(
			'manage' => $data['can_manage'],
			'share'  => $data['can_share'],
		);
		$term_id = (int) ( $collection->term_id ?? 0 );
		if ( $term_id > 0 && isset( $terms[ $term_id ] ) ) {
			$data['type'] = $terms[ $term_id ];
		}
		$data['subcollections'] = array();
		$data['items']          = array();
		return $data;
	}

	/**
	 * Return one zero-valued collection reading summary.
	 *
	 * @return CollectionReadingSummary Empty summary.
	 */
	private function empty_collection_reading_summary() {
		return array(
			'progress_count'     => 0,
			'saved_count'        => 0,
			'annotation_counts'  => array(
				'bookmark'  => 0,
				'highlight' => 0,
				'note'      => 0,
				'citation'  => 0,
			),
			'latest_activity_at' => '',
			'latest_progress_at' => '',
			'latest_saved_at'    => '',
		);
	}

	/**
	 * Summarize reading activity for all listed collections in bounded batches.
	 *
	 * @param array<int,array<int,int>> $item_ids_by_collection Ordered visible item IDs by collection root.
	 * @param array<int,int>            $root_ids Listed collection IDs.
	 * @return array<int,CollectionReadingSummary>|WP_Error Summaries keyed by collection or a finite read error.
	 */
	private function get_collection_reading_summaries( array $item_ids_by_collection, array $root_ids ) {
		$summaries = array();
		foreach ( $root_ids as $root_id ) {
			$summaries[ $root_id ] = $this->empty_collection_reading_summary();
		}
		$user_id = (int) get_current_user_id();
		if ( $user_id <= 0 ) {
			return $summaries;
		}
		$all_ids = array();
		foreach ( $item_ids_by_collection as $ids ) {
			foreach ( (array) $ids as $item_id ) {
				$item_id = (int) $item_id;
				if ( $item_id > 0 ) {
					$all_ids[ $item_id ] = true;
				}
			}
		}
		if ( empty( $all_ids ) ) {
			return $summaries;
		}
		$all_ids = array_keys( $all_ids );
		sort( $all_ids, SORT_NUMERIC );
		global $wpdb;
		$db_manager        = Free_Library_Database::instance();
		$progress_table    = $db_manager->get_table_name( 'reading_progress' );
		$annotations_table = $db_manager->get_table_name( 'reading_annotations' );
		$chunks            = array_chunk( $all_ids, 500 );
		$progress_by_item  = array();
		foreach ( $chunks as $chunk ) {
			$placeholders = implode( ',', array_fill( 0, count( $chunk ), '%d' ) );
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- The reading-progress table identifier and generated placeholder list are fixed from the database map and normalized integer IDs; user ID and each chunk ID remain typed replacements.
			$progress_rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT item_id, MAX(COALESCE(NULLIF(last_read_at, '0000-00-00 00:00:00'), updated_at)) AS latest_progress_at FROM {$progress_table} WHERE user_id = %d AND item_id IN ({$placeholders}) GROUP BY item_id",
					$user_id,
					...$chunk
				)
			);
			// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
			if ( ! empty( $wpdb->last_error ) || ! is_array( $progress_rows ) ) {
				return new WP_Error( 'db_error', __( 'The collection reading progress could not be loaded.', 'free-library' ), array( 'status' => 500 ) );
			}
			foreach ( $progress_rows as $progress_row ) {
				$item_id = (int) ( $progress_row->item_id ?? 0 );
				if ( $item_id > 0 ) {
					$progress_by_item[ $item_id ] = isset( $progress_row->latest_progress_at ) && is_scalar( $progress_row->latest_progress_at ) ? (string) $progress_row->latest_progress_at : '';
				}
			}
		}
		$annotations_by_item = array();
		foreach ( $chunks as $chunk ) {
			$placeholders = implode( ',', array_fill( 0, count( $chunk ), '%d' ) );
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- The reading-annotations table identifier and generated placeholder list are fixed from the database map and normalized integer IDs; user ID and each chunk ID remain typed replacements.
			$annotation_rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT item_id, COUNT(*) AS saved_count, SUM(CASE WHEN annotation_type = 'bookmark' THEN 1 ELSE 0 END) AS bookmark_count, SUM(CASE WHEN annotation_type = 'highlight' THEN 1 ELSE 0 END) AS highlight_count, SUM(CASE WHEN annotation_type = 'note' THEN 1 ELSE 0 END) AS note_count, SUM(CASE WHEN annotation_type = 'citation' THEN 1 ELSE 0 END) AS citation_count, MAX(COALESCE(NULLIF(updated_at, '0000-00-00 00:00:00'), created_at)) AS latest_saved_at FROM {$annotations_table} WHERE user_id = %d AND item_id IN ({$placeholders}) GROUP BY item_id",
					$user_id,
					...$chunk
				)
			);
			// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
			if ( ! empty( $wpdb->last_error ) || ! is_array( $annotation_rows ) ) {
				return new WP_Error( 'db_error', __( 'The collection annotations could not be loaded.', 'free-library' ), array( 'status' => 500 ) );
			}
			foreach ( $annotation_rows as $annotation_row ) {
				$item_id = (int) ( $annotation_row->item_id ?? 0 );
				if ( $item_id > 0 ) {
					$annotations_by_item[ $item_id ] = $annotation_row;
				}
			}
		}
		foreach ( $root_ids as $root_id ) {
			$summary = $this->empty_collection_reading_summary();
			foreach ( (array) ( $item_ids_by_collection[ $root_id ] ?? array() ) as $item_id ) {
				$item_id = (int) $item_id;
				if ( array_key_exists( $item_id, $progress_by_item ) ) {
					++$summary['progress_count'];
					$progress_time = (string) $progress_by_item[ $item_id ];
					if ( '' !== $progress_time && ( '' === $summary['latest_progress_at'] || strcmp( $progress_time, $summary['latest_progress_at'] ) > 0 ) ) {
						$summary['latest_progress_at'] = $progress_time;
					}
				}
				if ( ! isset( $annotations_by_item[ $item_id ] ) ) {
					continue;
				}
				$annotation                  = $annotations_by_item[ $item_id ];
				$summary['saved_count']     += (int) ( $annotation->saved_count ?? 0 );
				$summary['annotation_counts']['bookmark']  += (int) ( $annotation->bookmark_count ?? 0 );
				$summary['annotation_counts']['highlight'] += (int) ( $annotation->highlight_count ?? 0 );
				$summary['annotation_counts']['note']      += (int) ( $annotation->note_count ?? 0 );
				$summary['annotation_counts']['citation']  += (int) ( $annotation->citation_count ?? 0 );
				$saved_at = isset( $annotation->latest_saved_at ) && is_scalar( $annotation->latest_saved_at ) ? (string) $annotation->latest_saved_at : '';
				if ( '' !== $saved_at && ( '' === $summary['latest_saved_at'] || strcmp( $saved_at, $summary['latest_saved_at'] ) > 0 ) ) {
					$summary['latest_saved_at'] = $saved_at;
				}
			}
			$progress_time                 = '' !== $summary['latest_progress_at'] ? strtotime( $summary['latest_progress_at'] ) : 0;
			$saved_time                    = '' !== $summary['latest_saved_at'] ? strtotime( $summary['latest_saved_at'] ) : 0;
			$summary['latest_activity_at'] = (int) $saved_time >= (int) $progress_time ? $summary['latest_saved_at'] : $summary['latest_progress_at'];
			$summaries[ $root_id ]         = $summary;
		}
		return $summaries;
	}

	/**
	 * Read one collection through its current metadata authority.
	 *
	 * @param WP_REST_Request $request Current WordPress REST request.
	 * @return mixed Overridable read result; mutation completion independently validates its response and identity.
	 */
	public function get_collection( $request ) {
		global $wpdb;
		$db_manager        = Free_Library_Database::instance();
		$collections_table = $db_manager->get_table_name( 'collections' );
		$collection_id = $this->collection_route_target( $request );
		if ( is_wp_error( $collection_id ) ) {
			return $collection_id;
		}

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table identifier is fixed by Free_Library_Database and the collection ID is prepared.
		$collection = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$collections_table} WHERE id = %d", $collection_id ) );

		if ( ! empty( $wpdb->last_error ) ) {
			return new WP_Error( 'db_error', __( 'The collection could not be loaded.', 'free-library' ), array( 'status' => 500 ) );
		}

		if ( empty( $collection ) ) {
			return new WP_Error( 'rest_collection_not_found', __( 'Invalid collection ID.', 'free-library' ), array( 'status' => 404 ) );
		}

		$share_token = free_library_get_request_share_token( $request );
		$decision    = Free_Library_Policy_Service::decide_collection_metadata_view(
			$collection,
			$share_token
		);
		if ( 'collection_metadata_query_failed' === ( $decision['reason']['code'] ?? '' ) ) {
			return new WP_Error( 'db_error', __( 'The collection access could not be checked.', 'free-library' ), array( 'status' => 500 ) );
		}
		if ( empty( $decision['allowed'] ) ) {
			return Free_Library_Account_Reach::is_limited() || Free_Library_Own_Works::is_anothers( $collection )
				? new WP_Error( 'rest_collection_not_found', __( 'Invalid collection ID.', 'free-library' ), array( 'status' => 404 ) )
				: new WP_Error( 'rest_forbidden', __( 'You do not have permission to view this collection.', 'free-library' ), array( 'status' => 403 ) );
		}

		if ( true === $request->get_param( 'navigation_only' ) ) {
			return new WP_REST_Response(
				array(
					'id'                => (int) $collection->id,
					'permalink'         => free_library_get_collection_permalink( $collection->slug ),
					'group_library_url' => Free_Library_Network_Group_Navigation_Adapter::group_library_url( (int) $collection->bp_group_id, get_current_user_id() ),
				),
				200
			);
		}

		$response = $this->prepare_item_for_response( $collection, $request );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$data = $this->prepare_response_for_collection( $response );
		return new WP_REST_Response( $data, 200 );
	}

	/**
	 * Prepare the authorized collection projection and optional content.
	 *
	 * @param mixed           $collection Raw collection row; no persisted shape is asserted.
	 * @param WP_REST_Request $request Current WordPress REST request.
	 * @param mixed           $fetch_content Content selector using its existing truthiness.
	 * @return WP_REST_Response|WP_Error
	 */
	protected function prepare_item_for_response( $collection, $request, $fetch_content = true ) {
		$item_scope = $request->get_param( 'item_scope' );
		if ( null !== $item_scope && 'direct' !== $item_scope ) {
			return new WP_Error( 'rest_invalid_param', __( 'Invalid collection item scope.', 'free-library' ), array( 'status' => 400 ) );
		}
		$direct_items_only = 'direct' === $item_scope;
		global $wpdb;
		$db_manager        = Free_Library_Database::instance();
		$items_table       = $db_manager->get_table_name( 'items' );
		$rel_table         = $db_manager->get_table_name( 'collection_relationships' );
		$terms_table       = $db_manager->get_table_name( 'terms' );
		$collections_table = $db_manager->get_table_name( 'collections' );

		$data = (array) $collection;
		if ( $direct_items_only ) {
			$data['item_scope'] = 'direct';
		}
		$data['title']         = stripslashes( $data['title'] );
		$data['description']   = wp_kses_post( stripslashes( $data['description'] ) );
		$data['permalink']     = free_library_get_collection_permalink( $collection->slug );
		$data['type']          = null;
		$data['parent_id']     = (int) $collection->parent_id;
		$data['display_mode']  = $collection->display_mode;
		$data['visibility']    = $collection->visibility;
		unset( $data['sharing_token'] );
		$data['bp_group_id']   = (int) $collection->bp_group_id;
		$data['can_manage']    = free_library_user_can_manage_collection( $collection );
		$data['can_share']     = free_library_user_can_share_collection( $collection );
		$data['capabilities']  = array(
			'manage' => $data['can_manage'],
			'share'  => $data['can_share'],
		);

		if ( ! empty( $data['term_id'] ) ) {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The terms table identifier is fixed by Free_Library_Database and the term ID is prepared.
			$term = $wpdb->get_row( $wpdb->prepare( "SELECT name, slug FROM {$terms_table} WHERE term_id = %d", $data['term_id'] ) );
			if ( ! empty( $wpdb->last_error ) ) {
				return new WP_Error( 'db_error', __( 'The collection type could not be loaded.', 'free-library' ), array( 'status' => 500 ) );
			}
			if ( $term ) {
				$data['type'] = array(
					'name' => $term->name,
					'slug' => $term->slug,
				);
			}
		}

		// Calculate total items count, including subcollections recursively.
		$descendant_collection_ids = $direct_items_only ? array() : $this->get_descendant_collection_ids( $collection->id );
		if ( is_wp_error( $descendant_collection_ids ) ) {
			return $descendant_collection_ids;
		}
		$all_collection_ids = array_values(
			array_unique(
				array_filter(
					array_map( 'intval', array_merge( array( (int) $collection->id ), (array) $descendant_collection_ids ) ),
					static function ( $collection_id ) {
						return $collection_id > 0;
					}
				)
			)
		);
		if ( empty( $all_collection_ids ) ) {
			return new WP_Error( 'db_error', __( 'The collection items could not be loaded.', 'free-library' ), array( 'status' => 500 ) );
		}
		$candidate_items = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT DISTINCT i.* FROM {$items_table} i JOIN {$rel_table} r ON i.id = r.item_id WHERE r.collection_id IN (" . implode( ',', array_fill( 0, count( $all_collection_ids ), '%d' ) ) . ") AND i.status = 'publish' AND i.parent_id = 0 ORDER BY i.date_created DESC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The items and relationship table identifiers are fixed by Free_Library_Database; the normalized collection IDs use generated typed integer placeholders.
				...$all_collection_ids
			)
		);
		if ( ! empty( $wpdb->last_error ) ) {
			return new WP_Error( 'db_error', __( 'The collection items could not be loaded.', 'free-library' ), array( 'status' => 500 ) );
		}
		$share_token              = free_library_get_request_share_token( $request );
		$collection_token_matches = '' !== $share_token
			&& ! empty( $collection->sharing_token )
			&& hash_equals( (string) $collection->sharing_token, $share_token );
		// A collection token only reveals items held directly by this
		// collection. The flattened candidate set spans descendants for
		// ordinary browsing, so the direct membership set is loaded
		// separately and enforced in the token branch below.
		$direct_member_lookup = array();
		if ( $collection_token_matches ) {
			$direct_member_ids = $wpdb->get_col(
				$wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The relationship table identifier is fixed by Free_Library_Database and the collection ID is prepared.
					"SELECT item_id FROM {$rel_table} WHERE collection_id = %d",
					(int) $collection->id
				)
			);
			if ( ! empty( $wpdb->last_error ) ) {
				return new WP_Error( 'db_error', __( 'The collection items could not be loaded.', 'free-library' ), array( 'status' => 500 ) );
			}
			foreach ( (array) $direct_member_ids as $direct_member_id ) {
				$direct_member_id = (int) $direct_member_id;
				if ( $direct_member_id > 0 ) {
					$direct_member_lookup[ $direct_member_id ] = true;
				}
			}
		}
		$visible_collection_items = array_values(
			array_filter(
				(array) $candidate_items,
				function ( $item ) use ( $collection, $collection_token_matches, $direct_member_lookup ) {
					return (int) ( $item->id ?? 0 ) > 0
						&& $this->collection_item_is_visible( $item, $collection, $collection_token_matches, $direct_member_lookup );
				}
			)
		);
		$data['item_count']       = count( $visible_collection_items );
		$include_item_ids         = $this->rest_boolean_param( $request->get_param( 'include_item_ids' ) );
		$include_reading_summary  = $this->rest_boolean_param( $request->get_param( 'include_reading_summary' ) );
		$collection_item_ids      = array_values(
			array_unique(
				array_filter(
					array_map( 'intval', wp_list_pluck( $visible_collection_items, 'id' ) ),
					static function ( $item_id ) {
						return $item_id > 0;
					}
				)
			)
		);

		if ( $include_item_ids ) {
			$data['item_ids'] = $collection_item_ids;
		}

		if ( $include_reading_summary ) {
			$data['reading_summary'] = $this->get_collection_reading_summary( $collection_item_ids );
			if ( is_wp_error( $data['reading_summary'] ) ) {
				return $data['reading_summary'];
			}
		}

		if ( $fetch_content ) {
			// Apply the selected display mode.
			if ( ! $direct_items_only && 'subcollections' === $data['display_mode'] ) {
				// Fetch direct child collections.
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The collections table identifier is fixed by Free_Library_Database and the parent ID is prepared.
				$subcollections = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$collections_table} WHERE parent_id = %d ORDER BY title ASC", $collection->id ) );
				if ( ! empty( $wpdb->last_error ) ) {
					return new WP_Error( 'db_error', __( 'The subcollections could not be loaded.', 'free-library' ), array( 'status' => 500 ) );
				}
				$data['subcollections'] = array();
				$visible_subs           = array();
				foreach ( $subcollections as $sub ) {
					// A parent token never opens a private descendant
					// collection automatically; each child is judged by its
					// own visibility, token, grant, ownership, or group rule.
					$can_view = $this->can_view_collection( $sub, $share_token );
					if ( is_wp_error( $can_view ) ) {
						return $can_view;
					}
					if ( ! $can_view ) {
						continue;
					}
					$sub_data                = (array) $sub;
					$sub_data['title']       = stripslashes( $sub_data['title'] );
					$sub_data['description'] = wp_kses_post( stripslashes( $sub_data['description'] ) );
					$sub_data['bp_group_id'] = (int) $sub->bp_group_id;
					$sub_data['permalink']   = free_library_get_collection_permalink( $sub->slug );
					unset( $sub_data['sharing_token'] );
					$sub_token_matches = '' !== $share_token
						&& ! empty( $sub->sharing_token )
						&& hash_equals( (string) $sub->sharing_token, $share_token );
					$visible_subs[]    = array(
						'sub'         => $sub,
						'sub_data'    => $sub_data,
						'token_match' => $sub_token_matches,
					);
				}
				$sub_items_by_collection = array();
				if ( ! empty( $visible_subs ) ) {
					$sub_collection_ids = array();
					foreach ( $visible_subs as $visible_sub ) {
						$sub_collection_ids[] = (int) $visible_sub['sub']->id;
					}
					$sub_collection_ids = array_values( array_unique( array_filter( $sub_collection_ids ) ) );
					if ( ! empty( $sub_collection_ids ) ) {
						$sub_placeholders = implode( ',', array_fill( 0, count( $sub_collection_ids ), '%d' ) );
						// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- The item and relationship table identifiers are fixed by Free_Library_Database; the normalized child IDs use generated typed placeholders.
						$sub_item_rows = $wpdb->get_results( $wpdb->prepare( "SELECT r.collection_id AS sub_collection_id, i.* FROM {$items_table} i JOIN {$rel_table} r ON i.id = r.item_id WHERE r.collection_id IN ({$sub_placeholders}) AND i.status = 'publish' AND i.parent_id = 0", ...$sub_collection_ids ) );
						if ( ! empty( $wpdb->last_error ) ) {
							return new WP_Error( 'db_error', __( 'The subcollection items could not be loaded.', 'free-library' ), array( 'status' => 500 ) );
						}
						foreach ( (array) $sub_item_rows as $sub_item_row ) {
							$sub_collection_id = (int) ( $sub_item_row->sub_collection_id ?? 0 );
							if ( $sub_collection_id > 0 ) {
								$sub_items_by_collection[ $sub_collection_id ][] = $sub_item_row;
							}
						}
					}
				}
				foreach ( $visible_subs as $visible_sub ) {
					$sub                 = $visible_sub['sub'];
					$sub_data            = $visible_sub['sub_data'];
					$sub_token_matches   = $visible_sub['token_match'];
					$sub_items           = $sub_items_by_collection[ (int) $sub->id ] ?? array();
					// Apply the same item policy as the flattened parent set,
					// judged against the child's own token: a parent token
					// never authorizes items that belong to a subcollection.
					$visible_sub_items           = array_values(
						array_filter(
							(array) $sub_items,
							function ( $item ) use ( $sub, $sub_token_matches ) {
								return (int) ( $item->id ?? 0 ) > 0
									&& $this->collection_item_is_visible( $item, $sub, $sub_token_matches );
							}
						)
					);
					$sub_data['item_count']      = count( $visible_sub_items );
					$sub_data['preview_images']  = $this->get_collection_preview_images( $visible_sub_items );
					$sub_data['thumbnail_image'] = $sub_data['preview_images'][0] ?? null;
					$sub_data['thumbnail_url']   = $sub_data['thumbnail_image']['src'] ?? null;

					$data['subcollections'][] = $sub_data;
				}
				$data['items'] = array(); // When in subcollection mode, we don't show flattened items in the main list.
			} else {
				// 'items' mode (Default): Flatten items from self and all descendants
				$data['items'] = array_map(
					function ( $item ) {
						return array(
							'id'    => $item->id,
							'title' => stripslashes( $item->title ),
						);
					},
					$visible_collection_items
				);
			}
		} else {
			// Initialize empty arrays if content is not fetched.
			$data['subcollections'] = array();
			$data['items']          = array();
		}

		$data['preview_images']  = $this->get_collection_preview_images( $visible_collection_items );
		$data['thumbnail_image'] = $data['preview_images'][0] ?? null;
		$data['thumbnail_url']   = $data['thumbnail_image']['src'] ?? null;

		$response = new WP_REST_Response( $data );
		$response->add_links( $this->prepare_links( $collection ) );

		return $response;
	}

	/**
	 * Apply collection-scoped item visibility without allowing a collection
	 * share token to outrank LMS projection authority.
	 *
	 * A matching token only reveals a private item owned by the same author
	 * as the private, non-group-bound collection being viewed. Foreign-owner
	 * items fall through to the ordinary item policy, so a collection secret
	 * link can never expose another author's private works.
	 *
	 * @param mixed                $item Raw item record before policy admission.
	 * @param mixed                $collection Raw collection record being viewed.
	 * @param bool                 $collection_token_matches Whether this collection's token matched the request.
	 * @param array<int,true>|null $direct_member_lookup Direct member IDs of the viewed collection, or null when the caller already queries direct members only.
	 * @return bool
	 */
	private function collection_item_is_visible( $item, $collection, $collection_token_matches, $direct_member_lookup = null ) {
		if ( (int) ( is_object( $item ) ? ( $item->parent_id ?? 0 ) : ( $item['parent_id'] ?? 0 ) ) > 0 ) {
			return false;
		}

		$projection = Free_Library_LMS_Projection_Classifier::classify( $item );
		if ( 'ambiguous' === $projection['kind'] ) {
			return false;
		}
		if ( 'owned' === $projection['kind'] ) {
			return ! empty( Free_Library_Policy_Service::decide_item_metadata_view( $item, '' )['allowed'] );
		}

		if ( $collection_token_matches ) {
			$collection_obj         = is_array( $collection ) ? (object) $collection : $collection;
			$item_id                = (int) ( is_object( $item ) ? ( $item->id ?? 0 ) : ( $item['id'] ?? 0 ) );
			$item_author_id         = (int) ( is_object( $item ) ? ( $item->author_id ?? 0 ) : ( $item['author_id'] ?? 0 ) );
			$collection_author_id   = (int) ( $collection_obj->author_id ?? 0 );
			$collection_private     = 'private' === (string) ( $collection_obj->visibility ?? '' );
			$collection_group_bound = (int) ( $collection_obj->bp_group_id ?? 0 ) > 0;
			$item_private           = 'private' === (string) ( is_object( $item ) ? ( $item->visibility ?? '' ) : ( $item['visibility'] ?? '' ) );
			$direct_member          = null === $direct_member_lookup || isset( $direct_member_lookup[ $item_id ] );
			if ( $item_private && $collection_private && ! $collection_group_bound && $direct_member && $item_author_id > 0 && $item_author_id === $collection_author_id ) {
				return true;
			}
		}

		return ! empty( Free_Library_Policy_Service::decide_item_metadata_view( $item, '' )['allowed'] );
	}

	/**
	 * Admit the existing finite true representations.
	 *
	 * @param mixed $value Raw request value.
	 * @return bool
	 */
	private function rest_boolean_param( $value ) {
		return true === $value || 1 === $value || '1' === $value || 'true' === $value;
	}

	/**
	 * Summarize current-user reading activity for admitted candidate items.
	 *
	 * @param mixed $item_ids Candidate IDs before existing integer normalization.
	 * @return CollectionReadingSummary|WP_Error Counts and raw stored timestamps, or a read error.
	 */
	private function get_collection_reading_summary( $item_ids ) {
		$empty_counts = array(
			'bookmark'  => 0,
			'highlight' => 0,
			'note'      => 0,
			'citation'  => 0,
		);

		$summary = array(
			'progress_count'     => 0,
			'saved_count'        => 0,
			'annotation_counts'  => $empty_counts,
			'latest_activity_at' => '',
			'latest_progress_at' => '',
			'latest_saved_at'    => '',
		);

		$user_id  = get_current_user_id();
		$item_ids = array_values(
			array_unique(
				array_filter(
					array_map( 'intval', (array) $item_ids ),
					static function ( $item_id ) {
						return $item_id > 0;
					}
				)
			)
		);
		if ( $user_id <= 0 || empty( $item_ids ) ) {
			return $summary;
		}

		global $wpdb;
		$db_manager        = Free_Library_Database::instance();
		$progress_table    = $db_manager->get_table_name( 'reading_progress' );
		$annotations_table = $db_manager->get_table_name( 'reading_annotations' );
		$placeholders      = implode( ',', array_fill( 0, count( $item_ids ), '%d' ) );

        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- The reading-progress table identifier and generated placeholder list are fixed from the database map and normalized integer IDs; user ID and each normalized item ID remain typed replacements.
		$progress_row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COUNT(DISTINCT item_id) AS progress_count,
                MAX(COALESCE(NULLIF(last_read_at, '0000-00-00 00:00:00'), updated_at)) AS latest_progress_at
            FROM {$progress_table}
            WHERE user_id = %d AND item_id IN ($placeholders)",
				$user_id,
				...$item_ids
			),
			ARRAY_A
		);
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

		if ( ! empty( $wpdb->last_error ) ) {
			return new WP_Error( 'db_error', __( 'The collection reading progress could not be loaded.', 'free-library' ), array( 'status' => 500 ) );
		}

		if ( $progress_row ) {
			$summary['progress_count']     = (int) $progress_row['progress_count'];
			$latest_progress               = $progress_row['latest_progress_at'];
			$summary['latest_progress_at'] = $latest_progress ? $latest_progress : '';
		}

        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- The reading-annotations table identifier and generated placeholder list are fixed from the database map and normalized integer IDs; user ID and each normalized item ID remain typed replacements.
		$annotation_row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT
                COUNT(*) AS saved_count,
                SUM(CASE WHEN annotation_type = 'bookmark' THEN 1 ELSE 0 END) AS bookmark_count,
                SUM(CASE WHEN annotation_type = 'highlight' THEN 1 ELSE 0 END) AS highlight_count,
                SUM(CASE WHEN annotation_type = 'note' THEN 1 ELSE 0 END) AS note_count,
                SUM(CASE WHEN annotation_type = 'citation' THEN 1 ELSE 0 END) AS citation_count,
                MAX(COALESCE(NULLIF(updated_at, '0000-00-00 00:00:00'), created_at)) AS latest_saved_at
            FROM {$annotations_table}
            WHERE user_id = %d AND item_id IN ($placeholders)",
				$user_id,
				...$item_ids
			),
			ARRAY_A
		);
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

		if ( ! empty( $wpdb->last_error ) ) {
			return new WP_Error( 'db_error', __( 'The collection annotations could not be loaded.', 'free-library' ), array( 'status' => 500 ) );
		}

		if ( $annotation_row ) {
			$summary['saved_count']       = (int) $annotation_row['saved_count'];
			$summary['annotation_counts'] = array(
				'bookmark'  => (int) $annotation_row['bookmark_count'],
				'highlight' => (int) $annotation_row['highlight_count'],
				'note'      => (int) $annotation_row['note_count'],
				'citation'  => (int) $annotation_row['citation_count'],
			);
			$latest_saved                 = $annotation_row['latest_saved_at'];
			$summary['latest_saved_at']   = $latest_saved ? $latest_saved : '';
		}

		$progress_time                 = $summary['latest_progress_at'] ? strtotime( $summary['latest_progress_at'] ) : 0;
		$saved_time                    = $summary['latest_saved_at'] ? strtotime( $summary['latest_saved_at'] ) : 0;
		$summary['latest_activity_at'] = $saved_time >= $progress_time
			? $summary['latest_saved_at']
			: $summary['latest_progress_at'];

		return $summary;
	}

	/**
	 * Read descendant identifiers with the existing visited-set guard.
	 *
	 * @param mixed $collection_id Root identifier before existing integer coercion.
	 * @return list<positive-int>|WP_Error
	 */
	private function get_descendant_collection_ids( $collection_id ) {
		global $wpdb;
		$db_manager        = Free_Library_Database::instance();
		$collections_table = $db_manager->get_table_name( 'collections' );

		$descendants = array();
		$visited     = array( (int) $collection_id => true );
		$queue       = array( (int) $collection_id );
		while ( ! empty( $queue ) ) {
			if ( count( $visited ) > 1000 ) {
				return new WP_Error( 'db_error', __( 'The collection hierarchy is too large to load.', 'free-library' ), array( 'status' => 500 ) );
			}
			$parent_id = array_shift( $queue );
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table identifier is fixed by Free_Library_Database and the parent ID is prepared.
			$children = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$collections_table} WHERE parent_id = %d", $parent_id ) );
			if ( ! empty( $wpdb->last_error ) ) {
				return new WP_Error( 'db_error', __( 'The collection hierarchy could not be loaded.', 'free-library' ), array( 'status' => 500 ) );
			}
			foreach ( (array) $children as $child_id ) {
				$child_id = (int) $child_id;
				if ( $child_id < 1 || isset( $visited[ $child_id ] ) ) {
					continue;
				}
				$visited[ $child_id ] = true;
				$descendants[]        = $child_id;
				$queue[]              = $child_id;
			}
		}
		return $descendants;
	}

	/**
	 * Check collection metadata visibility through the shared policy.
	 *
	 * @param mixed $collection Raw collection row before existing object coercion.
	 * @param mixed $share_token Current request credential before policy admission.
	 * @return bool|WP_Error
	 */
	private function can_view_collection( $collection, $share_token = '' ) {
		$collection = (object) $collection;
		$user_id    = (int) get_current_user_id();
		$decision   = Free_Library_Policy_Service::decide_collection_metadata_view(
			$collection,
			$share_token,
			array(
				'principal_id'            => $user_id,
				'skip_direct_grant_query' => $user_id <= 0,
			)
		);
		if ( 'collection_metadata_query_failed' === ( $decision['reason']['code'] ?? '' ) ) {
			return new WP_Error( 'db_error', __( 'The collection access could not be checked.', 'free-library' ), array( 'status' => 500 ) );
		}

		return ! empty( $decision['allowed'] );
	}

	/**
	 * Project a bounded set of responsive images from items already admitted
	 * by the collection-scoped visibility checks above.
	 *
	 * @param array<array-key,mixed> $visible_items Policy-filtered collection items with raw row fields.
	 * @return list<array<array-key,mixed>> Admitted image arrays with raw provider fields retained.
	 */
	private function get_collection_preview_images( $visible_items ) {
		$images       = array();
		$seen_sources = array();

		foreach ( (array) $visible_items as $item ) {
			$image = free_library_get_thumbnail_image_data(
				$item,
				'medium',
				'(max-width: 640px) 100vw, (max-width: 1024px) 50vw, 33vw'
			);
			if ( ! is_array( $image ) || ! isset( $image['src'] ) || ! is_scalar( $image['src'] ) ) {
				continue;
			}

			$source = (string) $image['src'];
			if ( '' === $source || isset( $seen_sources[ $source ] ) ) {
				continue;
			}

			$seen_sources[ $source ] = true;
			$images[]                = $image;
			if ( 4 === count( $images ) ) {
				break;
			}
		}

		return $images;
	}

	/**
	 * Prepare collection REST links.
	 *
	 * @param mixed $collection Raw collection row containing the current identity.
	 * @return array{self:array{href:string},collection:array{href:string}}
	 */
	protected function prepare_links( $collection ) {
		$links = array(
			'self'       => array(
				'href' => rest_url( sprintf( '%s/%s/%d', $this->namespace, $this->rest_base, $collection->id ) ),
			),
			'collection' => array(
				'href' => rest_url( sprintf( '%s/%s', $this->namespace, $this->rest_base ) ),
			),
		);
		return $links;
	}

	/**
	 * Flatten a REST response with links while preserving other values.
	 *
	 * @param mixed $response Collection response or existing pass-through value.
	 * @return mixed
	 */
	public function prepare_response_for_collection( $response ) {
		if ( ! ( $response instanceof WP_REST_Response ) ) {
			return $response;
		}

		$data  = (array) $response->get_data();
		$links = $response->get_links();

		if ( ! empty( $links ) ) {
			$data['_links'] = $links;
		}

		return $data;
	}


	/**
	 * Normalize creation, then hydrate only a checked committed collection.
	 *
	 * @param WP_REST_Request $request Current creation request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_collection( $request ) {
		$params = $request->get_params();
		if ( array_key_exists( 'sharing_token', $params ) ) {
			return $this->collection_sharing_token_input_retired();
		}
		if ( array_key_exists( 'item_ids', $params ) ) {
			return new WP_Error(
				'collection_membership_replacement_retired',
				__( 'Collection membership replacement is retired. Use explicit add_item_ids and remove_item_ids.', 'free-library' ),
				array( 'status' => 410 )
			);
		}
		$title = isset( $params['title'] ) ? sanitize_text_field( wp_unslash( free_library_decode_input( $params['title'] ) ) ) : '';
		if ( empty( $title ) ) {
			return new WP_Error( 'bad_request', __( 'Title is required.', 'free-library' ), array( 'status' => 400 ) );
		}
		$visibility = isset( $params['visibility'] ) ? sanitize_text_field( $params['visibility'] ) : 'public';
		if ( ! in_array( $visibility, array( 'public', 'private' ), true ) ) {
			return new WP_Error( 'bad_request', __( 'Invalid collection visibility.', 'free-library' ), array( 'status' => 400 ) );
		}
		$description = '';
		if ( array_key_exists( 'description', $params ) ) {
			if ( ! is_string( $params['description'] ) ) {
				return new WP_Error( 'bad_request', __( 'Invalid collection description.', 'free-library' ), array( 'status' => 400 ) );
			}
			$description = wp_kses_post( wp_unslash( free_library_decode_input( $params['description'] ) ) );
		}
		$identifiers = array();
		foreach ( array( 'term_id', 'parent_id', 'bp_group_id' ) as $field ) {
			$identifiers[ $field ] = 0;
			if ( array_key_exists( $field, $params ) ) {
				$raw_identifier = $params[ $field ];
				if ( ! is_int( $raw_identifier ) && ! ( is_string( $raw_identifier ) && preg_match( '/^[0-9]+$/D', trim( $raw_identifier ) ) ) ) {
					return new WP_Error( 'bad_request', __( 'Collection identifiers must be non-negative integers.', 'free-library' ), array( 'status' => 400 ) );
				}
				$identifiers[ $field ] = (int) $raw_identifier;
				if ( $identifiers[ $field ] < 0 ) {
					return new WP_Error( 'bad_request', __( 'Collection identifiers cannot be negative.', 'free-library' ), array( 'status' => 400 ) );
				}
			}
		}
		$actor_id = get_current_user_id();
		$result   = Free_Library_Collection_Record_Service::create(
			array(
				'title'         => $title,
				'description'   => $description,
				'term_id'       => $identifiers['term_id'],
				'parent_id'     => $identifiers['parent_id'],
				'bp_group_id'   => $identifiers['bp_group_id'],
				'display_mode'  => isset( $params['display_mode'] ) && in_array( $params['display_mode'], array( 'items', 'subcollections' ), true ) ? $params['display_mode'] : 'items',
				'visibility'    => $visibility,
				// No link is made that nobody asked for.
				'sharing_token' => null,
			),
			$actor_id
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return $this->complete_collection_record( $result['id'], $actor_id, $request, true );
	}

	/**
	 * Run presentation follow-ups only after the record owner proves its commit.
	 *
	 * @param int             $id Proved persisted identity.
	 * @param int             $actor_id Current request principal.
	 * @param WP_REST_Request $request Current request.
	 * @param bool            $created Whether this was creation.
	 * @return WP_REST_Response|WP_Error
	 */
	private function complete_collection_record( $id, $actor_id, $request, $created ) {
		$cached = Free_Library_Public_Cache_Completion::complete();
		if ( get_current_user_id() !== $actor_id ) {
			return $this->collection_record_unverified_error( $created );
		}
		if ( ! $cached ) {
			return new WP_Error(
				$created ? 'collection_creation_committed_cache_failed' : 'collection_update_committed_cache_failed',
				$created ? __( 'The collection was created, but the catalogue refresh is incomplete.', 'free-library' ) : __( 'The collection was updated, but the catalogue refresh is incomplete.', 'free-library' ),
				array(
					'status' => 500,
					$created ? 'creation_committed' : 'update_committed' => true,
					'id'     => $id,
				)
			);
		}

		$read_request = $request;
		if ( $created ) {
			$read_request = new WP_REST_Request( 'GET', $request->get_route() . '/' . $id );
			$read_request->set_url_params( array( 'id' => $id ) );
		} else {
			// Re-read the URL target, never a body id the caller may have echoed.
			$read_request = clone $request;
			$read_request->set_url_params( array( 'id' => $id ) );
		}
		try {
			$response = $this->get_collection( $read_request );
			$data     = $response instanceof WP_REST_Response ? $response->get_data() : null;
		} catch ( Throwable $error ) {
			$response = null;
			$data     = null;
		}
		if ( get_current_user_id() !== $actor_id ) {
			return $this->collection_record_unverified_error( $created );
		}
		if ( ! ( $response instanceof WP_REST_Response ) || 200 !== $response->get_status() || ! is_array( $data ) || ( ( $data['id'] ?? null ) !== $id && ( $data['id'] ?? null ) !== (string) $id ) ) {
			return new WP_Error(
				$created ? 'collection_creation_committed_read_failed' : 'collection_update_committed_read_failed',
				$created ? __( 'The collection was created, but its details could not be refreshed.', 'free-library' ) : __( 'The collection was updated, but its details could not be refreshed.', 'free-library' ),
				array(
					'status' => 500,
					$created ? 'creation_committed' : 'update_committed' => true,
					'id'     => $id,
				)
			);
		}
		$response->set_status( $created ? 201 : 200 );
		$data['message'] = $created ? __( 'Collection added successfully.', 'free-library' ) : __( 'Collection updated successfully.', 'free-library' );
		$response->set_data( $data );
		return $response;
	}

	/**
	 * Avoid disclosing a saved identity after the request principal changes.
	 *
	 * @param bool $created Whether this was creation.
	 * @return WP_Error Unverified completion without an identity receipt.
	 */
	private function collection_record_unverified_error( $created ) {
		return new WP_Error(
			'db_error',
			$created ? __( 'The collection could not be created.', 'free-library' ) : __( 'The collection could not be updated.', 'free-library' ),
			array(
				'status'              => 500,
				'transaction_outcome' => 'unverified',
			)
		);
	}

	/**
	 * Apply bounded direct-member intents under fresh locked collection authority.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function mutate_membership( $request ) {
		if ( ! is_user_logged_in() ) {
			return new WP_Error( 'rest_forbidden', __( 'Authentication required.', 'free-library' ), array( 'status' => 403 ) );
		}
		$raw_id = $request->get_url_params()['id'] ?? null;
		$id     = is_int( $raw_id ) || is_string( $raw_id ) ? filter_var( $raw_id, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) ) : false;
		$input  = $request->get_json_params();
		$query  = $request->get_query_params();
		// WordPress api-fetch may add this transport-only locale marker.
		if ( isset( $query['_locale'] ) && 'user' === $query['_locale'] ) {
			unset( $query['_locale'] );
		}
		if ( false === $id || array() !== $query ) {
			return new WP_Error( 'collection_membership_invalid', __( 'Membership changes require bounded positive item IDs.', 'free-library' ), array( 'status' => 400 ) );
		}
		$actor_id = get_current_user_id();
		$result   = Free_Library_Collection_Membership_Service::mutate( $id, $input, $actor_id );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( $result['changed'] ) {
			$cached = Free_Library_Public_Cache_Completion::complete();
			// A replacement principal cannot receive the committed target identity.
			if ( get_current_user_id() !== $actor_id ) {
				return new WP_Error(
					'collection_membership_unavailable',
					__( 'The collection could not be updated.', 'free-library' ),
					array(
						'status'              => 500,
						'transaction_outcome' => 'unverified',
					)
				);
			}
			if ( ! $cached ) {
				return new WP_Error(
					'collection_membership_committed_cache_failed',
					__( 'Collection members were saved, but the catalogue refresh is incomplete.', 'free-library' ),
					array(
						'status'               => 500,
						'membership_committed' => true,
						'receipt'              => $result,
					)
				);
			}
		}
		return new WP_REST_Response( $result, 200 );
	}

	/**
	 * Normalize a sparse metadata patch and delegate checked record persistence.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_collection( $request ) {
		$collection_id = $this->collection_route_target( $request );
		if ( is_wp_error( $collection_id ) ) {
			return $collection_id;
		}
		$params = $request->get_params();
		if ( array_key_exists( 'sharing_token', $params ) ) {
			return $this->collection_sharing_token_input_retired();
		}
		if ( array_key_exists( 'item_ids', $params ) ) {
			return new WP_Error(
				'collection_membership_replacement_retired',
				__( 'Collection membership replacement is retired. Use explicit add_item_ids and remove_item_ids.', 'free-library' ),
				array( 'status' => 410 )
			);
		}
		$patch = array();
		if ( isset( $params['title'] ) ) {
			$patch['title'] = sanitize_text_field( wp_unslash( free_library_decode_input( $params['title'] ) ) );
			if ( empty( $patch['title'] ) ) {
				return new WP_Error( 'bad_request', __( 'Title is required.', 'free-library' ), array( 'status' => 400 ) );
			}
		}
		if ( isset( $params['description'] ) ) {
			if ( ! is_string( $params['description'] ) ) {
				return new WP_Error( 'bad_request', __( 'Invalid collection description.', 'free-library' ), array( 'status' => 400 ) );
			}
			$patch['description'] = wp_kses_post( wp_unslash( free_library_decode_input( $params['description'] ) ) );
		}
		foreach ( array( 'term_id', 'parent_id', 'bp_group_id' ) as $field ) {
			if ( isset( $params[ $field ] ) ) {
				$patch[ $field ] = intval( $params[ $field ] );
				if ( $patch[ $field ] < 0 ) {
					return new WP_Error( 'bad_request', __( 'Collection identifiers cannot be negative.', 'free-library' ), array( 'status' => 400 ) );
				}
			}
		}
		if ( isset( $params['display_mode'] ) && in_array( $params['display_mode'], array( 'items', 'subcollections' ), true ) ) {
			$patch['display_mode'] = $params['display_mode'];
		}
		if ( isset( $params['visibility'] ) ) {
			$patch['visibility'] = sanitize_text_field( $params['visibility'] );
			if ( ! in_array( $patch['visibility'], array( 'public', 'private' ), true ) ) {
				return new WP_Error( 'bad_request', __( 'Invalid collection visibility.', 'free-library' ), array( 'status' => 400 ) );
			}
		}
		$actor_id = get_current_user_id();
		$result   = Free_Library_Collection_Record_Service::update( (int) $collection_id, $patch, $actor_id );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return $this->complete_collection_record( $result['id'], $actor_id, $request, false );
	}

	/**
	 * Preserve the authorized pre-delete view around checked deletion and cache completion.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function delete_collection( $request ) {
		$id = $this->collection_route_target( $request );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$actor_id = get_current_user_id();
		try {
			$read_request = clone $request;
			$read_request->set_param( 'id', $id );
			$response = $this->get_collection( $read_request );
			if ( get_current_user_id() !== $actor_id ) {
				return $this->collection_deletion_unverified_error();
			}
			if ( is_wp_error( $response ) ) {
				return $response;
			}
			$data = $response instanceof WP_REST_Response ? $response->get_data() : null;
			if ( ! ( $response instanceof WP_REST_Response ) || 200 !== $response->get_status() || ! is_array( $data ) || ( ( $data['id'] ?? null ) !== $id && ( $data['id'] ?? null ) !== (string) $id ) ) {
				return $this->collection_deletion_unverified_error();
			}
			$result = Free_Library_Collection_Deletion_Service::delete( $id, $actor_id );
		} catch ( Throwable $error ) {
			return $this->collection_deletion_unverified_error();
		}
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( array( 'id' => $id ) !== $result || $actor_id <= 0 || get_current_user_id() !== $actor_id ) {
			return $this->collection_deletion_unverified_error();
		}
		try {
			$cached = Free_Library_Public_Cache_Completion::complete();
		} catch ( Throwable $error ) {
			$cached = false;
		}
		if ( get_current_user_id() !== $actor_id ) {
			return $this->collection_deletion_unverified_error();
		}
		if ( true !== $cached ) {
			return new WP_Error(
				'collection_delete_committed_cache_failed',
				__( 'The collection was deleted, but the catalogue refresh is incomplete.', 'free-library' ),
				array(
					'status'           => 500,
					'delete_committed' => true,
					'id'               => $id,
				)
			);
		}
		$data['id']      = $id;
		$data['message'] = __( 'Collection deleted successfully.', 'free-library' );
		$response->set_data( $data );
		return $response;
	}

	/**
	 * Return no identity or deleted view when deletion is unverified.
	 *
	 * @return WP_Error
	 */
	private function collection_deletion_unverified_error() {
		return new WP_Error(
			'db_error',
			__( 'The collection could not be deleted.', 'free-library' ),
			array(
				'status'              => 500,
				'transaction_outcome' => 'unverified',
			)
		);
	}

	/**
	 * Keep existing creation/management policy with route-owned deletion identity.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return bool|WP_Error
	 */
	public function manage_collection_permissions_check( $request ) {
		$url_params = $request->get_url_params();
		if ( 'POST' === $request->get_method() && ! isset( $url_params['id'] ) ) {
			$bp_group_id = (int) $request->get_param( 'bp_group_id' );
			if ( $bp_group_id > 0 ) {
				return free_library_is_editor_or_admin() || free_library_user_can_manage_group( $bp_group_id );
			}
			$visibility = $request->get_param( 'visibility' );
			return is_user_logged_in() && ( free_library_is_editor_or_admin() || 'private' === $visibility );
		}
		$collection_id = $this->collection_route_target( $request );
		if ( is_wp_error( $collection_id ) ) {
			return false;
		}
		if ( $collection_id > 0 ) {
			if ( free_library_is_editor_or_admin() && ! Free_Library_Own_Works::are_kept() ) {
				return true;
			}
			global $wpdb;
			$collections_table = Free_Library_Database::instance()->get_table_name( 'collections' );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Current permission read; mutation ownership and authority are reproved under the target lock.
			$collection = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $collections_table, $collection_id ) );
			if ( ! empty( $wpdb->last_error ) ) {
				return new WP_Error( 'db_error', __( 'The collection could not be loaded.', 'free-library' ), array( 'status' => 500 ) );
			}
			return $collection ? free_library_user_can_manage_collection( $collection ) : false;
		}
		return false;
	}

	/**
	 * Resolve a slug and delegate to the collection read boundary.
	 *
	 * @param WP_REST_Request $request Current WordPress REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_collection_by_slug( $request ) {
		$url_params = $request->get_url_params();
		$slug       = isset( $url_params['slug'] ) && is_string( $url_params['slug'] ) ? $url_params['slug'] : '';
		if ( '' === $slug ) {
			return new WP_Error( 'rest_collection_not_found', __( 'Invalid collection slug.', 'free-library' ), array( 'status' => 404 ) );
		}
		global $wpdb;
		$db_manager        = Free_Library_Database::instance();
		$collections_table = $db_manager->get_table_name( 'collections' );
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table identifier is fixed by Free_Library_Database and the slug is prepared.
		$id = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$collections_table} WHERE slug = %s", $slug ) );

		if ( ! empty( $wpdb->last_error ) ) {
			return new WP_Error( 'db_error', __( 'The collection could not be loaded.', 'free-library' ), array( 'status' => 500 ) );
		}

		$missing = new WP_Error( 'rest_collection_not_found', __( 'Invalid collection slug.', 'free-library' ), array( 'status' => 404 ) );
		if ( empty( $id ) ) {
			return $missing;
		}
		$read_request = clone $request;
		$read_request->set_url_params( array( 'id' => (int) $id ) );
		$collection = $this->get_collection( $read_request );
		// An address is made of the name. One that is hidden is answered in the words of one that is not there.
		return is_wp_error( $collection ) && 'rest_collection_not_found' === $collection->get_error_code() ? $missing : $collection;
	}

	/**
	 * Require the current WordPress principal.
	 *
	 * @return bool
	 */
	public function check_logged_in() {
		return is_user_logged_in();
	}

	/**
	 * Admit sharing against the matched route identity.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return bool|WP_Error
	 */
	public function share_collection_permissions_check( $request ) {
		if ( ! is_user_logged_in() ) {
			return false;
		}
		$collection_id = $this->collection_route_target( $request );
		if ( is_wp_error( $collection_id ) ) {
			return false;
		}
		if ( free_library_is_editor_or_admin() && ! Free_Library_Own_Works::are_kept() ) {
			return true;
		}
		global $wpdb;
		$collections_table = Free_Library_Database::instance()->get_table_name( 'collections' );
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The collections table identifier is fixed by Free_Library_Database and the collection ID is prepared.
		$collection = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$collections_table} WHERE id = %d", $collection_id ) );
		if ( ! empty( $wpdb->last_error ) ) {
			return new WP_Error( 'db_error', __( 'The collection could not be loaded.', 'free-library' ), array( 'status' => 500 ) );
		}
		return $collection ? free_library_user_can_share_collection( $collection ) : false;
	}

	/**
	 * Read collections granted to the current principal through ordinary discovery.
	 *
	 * @param WP_REST_Request $request Current WordPress REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_shared_with_me( $request ) {
		global $wpdb;
		$db_manager          = Free_Library_Database::instance();
		$shared_access_table = $db_manager->get_table_name( 'shared_access' );
		$current_user_id     = get_current_user_id();

		$collection_ids = $wpdb->get_col(
			$wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table identifier is fixed by Free_Library_Database and the user ID is prepared.
				"SELECT entity_id FROM {$shared_access_table} WHERE entity_type = 'collection' AND user_id = %d",
				$current_user_id
			)
		);

		if ( ! empty( $wpdb->last_error ) ) {
			return new WP_Error( 'db_error', __( 'Shared collections could not be loaded.', 'free-library' ), array( 'status' => 500 ) );
		}

		$collection_ids = array_values(
			array_unique(
				array_filter(
					array_map( 'intval', (array) $collection_ids ),
					static function ( $collection_id ) {
						return $collection_id > 0;
					}
				)
			)
		);
		if ( empty( $collection_ids ) ) {
			return new WP_REST_Response( array(), 200 );
		}

		$request->set_param( 'include', $collection_ids );
		return $this->get_collections( $request );
	}

	/**
	 * Read sharing details for the route-owned collection identity.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_collection_sharing( $request ) {
		$id = $this->collection_route_target( $request );
		return is_wp_error( $id ) ? $id : $this->get_sharing_info( $id );
	}

	/**
	 * Normalize named grants and link actions before checked persistence.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function share_collection( $request ) {
		$intent = Free_Library_Sharing_Input::share(
			array_intersect_key(
				$request->get_params(),
				array(
					'user_ids'     => true,
					'rotate_token' => true,
					'revoke_token' => true,
				)
			),
			'collection'
		);
		return is_wp_error( $intent ) ? $intent : $this->mutate_collection_sharing( $request, $intent );
	}

	/**
	 * Admit only explicit named or all-user invitation removal.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function unshare_collection( $request ) {
		$intent = Free_Library_Sharing_Removal_Input::normalize(
			array_intersect_key(
				$request->get_params(),
				array(
					'user_id'   => true,
					'all_users' => true,
				)
			),
			'collection'
		);
		return is_wp_error( $intent ) ? $intent : $this->mutate_collection_sharing( $request, $intent );
	}

	/**
	 * Keep route identity independent of body/query mutation intent.
	 *
	 * @param WP_REST_Request $request Current request.
	 * @return int|WP_Error
	 */
	private function collection_route_target( $request ) {
		$raw = $request->get_url_params()['id'] ?? null;
		$id  = is_int( $raw ) || is_string( $raw ) ? filter_var( $raw, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) ) : false;
		return false === $id ? new WP_Error( 'bad_request', __( 'Invalid collection ID.', 'free-library' ), array( 'status' => 400 ) ) : $id;
	}

	/**
	 * Compose checked storage with a separately acknowledged sharing refresh.
	 *
	 * @param WP_REST_Request     $request Current request.
	 * @param array<string,mixed> $intent Normalized finite sharing intent.
	 * @return WP_REST_Response|WP_Error
	 */
	private function mutate_collection_sharing( $request, $intent ) {
		$id = $this->collection_route_target( $request );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$actor_id = get_current_user_id();
		try {
			$result = Free_Library_Sharing_Service::mutate( 'collection', $id, $intent, $actor_id );
		} catch ( Throwable $error ) {
			return $this->collection_sharing_unverified_error();
		}
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( array( 'id' => $id ) !== $result || $actor_id <= 0 || get_current_user_id() !== $actor_id ) {
			return $this->collection_sharing_unverified_error();
		}
		try {
			$response = $this->get_sharing_info( $id );
			$data     = $response instanceof WP_REST_Response ? $response->get_data() : null;
		} catch ( Throwable $error ) {
			$response = null;
			$data     = null;
		}
		if ( get_current_user_id() !== $actor_id ) {
			return $this->collection_sharing_unverified_error();
		}
		if ( ! ( $response instanceof WP_REST_Response ) || 200 !== $response->get_status() || ! is_array( $data ) || ( $data['id'] ?? null ) !== $id ) {
			return new WP_Error(
				'collection_sharing_committed_read_failed',
				__( 'Access changes were saved, but sharing details could not be refreshed.', 'free-library' ),
				array(
					'status'            => 500,
					'sharing_committed' => true,
					'id'                => $id,
				)
			);
		}
		return $response;
	}

	/**
	 * Reject legacy raw link-secret writes through metadata endpoints.
	 *
	 * @return WP_Error
	 */
	private function collection_sharing_token_input_retired() {
		return new WP_Error(
			'collection_sharing_token_input_retired',
			__( 'Raw collection sharing tokens are retired. Use collection sharing link rotation or revocation.', 'free-library' ),
			array( 'status' => 410 )
		);
	}

	/**
	 * Return no identity when the operation's acknowledgement is unverified.
	 *
	 * @return WP_Error
	 */
	private function collection_sharing_unverified_error() {
		return new WP_Error(
			'db_error',
			__( 'The collection could not be updated.', 'free-library' ),
			array(
				'status'              => 500,
				'transaction_outcome' => 'unverified',
			)
		);
	}

	/**
	 * Observe the captured read boundary after each native or provider call.
	 *
	 * @param wpdb $db Captured database handle.
	 * @param int  $actor_id Original request principal.
	 * @return bool
	 * @phpstan-impure
	 */
	private function collection_sharing_read_clean( $db, $actor_id ) {
		global $wpdb;
		return '' === $db->last_error && $wpdb === $db && get_current_user_id() === $actor_id;
	}

	/**
	 * Validate the actual WordPress user projection, including filtered values.
	 *
	 * @param mixed $user Returned user value.
	 * @param int   $user_id Exact granted identity.
	 * @return string|null Valid display name or malformed projection.
	 */
	private function collection_sharing_user_name( $user, $user_id ) {
		if ( ! is_object( $user ) || ( ( $user->ID ?? null ) !== $user_id && ( $user->ID ?? null ) !== (string) $user_id ) || ! is_string( $user->display_name ?? null ) ) {
			return null;
		}
		return $user->display_name;
	}

	/**
	 * Normalize a healthy absent avatar without accepting malformed providers.
	 *
	 * @param mixed $avatar Actual provider value.
	 * @return string|null Presentation URL or malformed provider result.
	 */
	private function collection_sharing_avatar( $avatar ) {
		return false === $avatar ? '' : ( is_string( $avatar ) ? $avatar : null );
	}

	/**
	 * Read actor-owned sharing details without guessing absent or malformed data.
	 *
	 * @param int $collection_id Exact target identity.
	 * @return WP_REST_Response|WP_Error
	 */
	private function get_sharing_info( $collection_id ) {
		global $wpdb;
		$db       = $wpdb;
		$actor_id = get_current_user_id();
		$previous = null;
		$failure  = new WP_Error( 'db_error', __( 'The collection sharing details could not be loaded.', 'free-library' ), array( 'status' => 500 ) );
		try {
			$previous = $db->suppress_errors( true );
			if ( ! is_bool( $previous ) || $wpdb !== $db ) {
				return $failure;
			}
			$db->last_error = '';
			$table          = Free_Library_Database::instance()->get_table_name( 'collections' );
			$sql            = $db->prepare( 'SELECT * FROM %i WHERE id = %d', $table, $collection_id );
			if ( ! is_string( $sql ) || '' === $sql || ! $this->collection_sharing_read_clean( $db, $actor_id ) ) {
				return $failure;
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery -- Prepared exact identity read; no cache of actor-sensitive secret-link data.
			$collection = $db->get_row( $sql );
			if ( ! $this->collection_sharing_read_clean( $db, $actor_id ) ) {
				return $failure;
			}
			if ( null === $collection ) {
				return new WP_Error( 'not_found', __( 'Collection not found.', 'free-library' ), array( 'status' => 404 ) );
			}
			if ( ! is_object( $collection ) || ( ( $collection->id ?? null ) !== $collection_id && ( $collection->id ?? null ) !== (string) $collection_id ) || ! property_exists( $collection, 'visibility' ) || ! property_exists( $collection, 'sharing_token' ) || ( null !== $collection->visibility && ! is_string( $collection->visibility ) ) || ( null !== $collection->sharing_token && ! is_string( $collection->sharing_token ) ) ) {
				return $failure;
			}
			foreach ( array( 'author_id', 'bp_group_id' ) as $field ) {
				$raw_policy_id = $collection->$field ?? null;
				$policy_id     = is_int( $raw_policy_id ) || is_string( $raw_policy_id ) ? filter_var( $raw_policy_id, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 0 ) ) ) : false;
				if ( false === $policy_id || (string) $policy_id !== (string) $raw_policy_id ) {
					return $failure;
				}
			}
			$allowed = $actor_id > 0 && get_current_user_id() === $actor_id && true === free_library_user_can_share_collection( $collection, $actor_id );
			if ( ! $this->collection_sharing_read_clean( $db, $actor_id ) ) {
				return $failure;
			}
			if ( ! $allowed ) {
				return new WP_Error( 'forbidden', __( 'You do not have permission to share this collection.', 'free-library' ), array( 'status' => 403 ) );
			}
			$table = Free_Library_Database::instance()->get_table_name( 'shared_access' );
			$sql   = $db->prepare( 'SELECT user_id FROM %i WHERE entity_type = %s AND entity_id = %d ORDER BY user_id ASC', $table, 'collection', $collection_id );
			if ( ! is_string( $sql ) || '' === $sql || ! $this->collection_sharing_read_clean( $db, $actor_id ) ) {
				return $failure;
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery -- Prepared exact grant projection; no actor-sensitive sharing cache.
			$shared_users = $db->get_results( $sql );
			if ( ! $this->collection_sharing_read_clean( $db, $actor_id ) || ! is_array( $shared_users ) || ! array_is_list( $shared_users ) ) {
				return $failure;
			}
			$users_data = array();
			$seen       = array();
			foreach ( $shared_users as $row ) {
				$raw_id  = is_object( $row ) ? ( $row->user_id ?? null ) : null;
				$user_id = is_int( $raw_id ) || is_string( $raw_id ) ? filter_var( $raw_id, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) ) : false;
				if ( false === $user_id || isset( $seen[ $user_id ] ) ) {
					return $failure;
				}
				$seen[ $user_id ] = true;
				$user             = get_userdata( $user_id );
				if ( ! $this->collection_sharing_read_clean( $db, $actor_id ) ) {
					return $failure;
				}
				if ( false === $user ) {
					continue;
				}
				$name = $this->collection_sharing_user_name( $user, $user_id );
				if ( null === $name ) {
					return $failure;
				}
				$avatar = $this->collection_sharing_avatar( get_avatar_url( $user_id ) );
				if ( null === $avatar || ! $this->collection_sharing_read_clean( $db, $actor_id ) ) {
					return $failure;
				}
				$users_data[] = array(
					'id'     => $user_id,
					'name'   => $name,
					'avatar' => $avatar,
				);
			}
			return new WP_REST_Response(
				array(
					'id'            => $collection_id,
					'visibility'    => $collection->visibility,
					'sharing_token' => $collection->sharing_token,
					'shared_users'  => Free_Library_Share_Notification_Store::with_notices( $users_data, 'collection', (int) $collection_id ),
				),
				200
			);
		} catch ( Throwable $error ) {
			return $failure;
		} finally {
			$clean          = $this->collection_sharing_read_clean( $db, $actor_id );
			$db->last_error = '';
			if ( is_bool( $previous ) ) {
				try {
					$db->suppress_errors( $previous );
				} catch ( Throwable $error ) {
					return $failure;
				}
			}
			if ( ! $clean || $wpdb !== $db || get_current_user_id() !== $actor_id ) {
				return $failure;
			}
		}
	}
}

<?php
/**
 * Public catalogue and entity discovery helpers.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Get the configured catalogue URL.
 *
 * @return string The catalogue URL, or an empty string when no page is configured.
 */
function free_library_get_catalogue_url() {
	$page_id = absint( get_option( 'free_library_page_id', 0 ) );
	return $page_id ? (string) get_permalink( $page_id ) : '';
}

/**
 * Maximum marker rows one bounded LMS marker read may return.
 *
 * The same bound as the anonymous index specification: a larger marker set is
 * a failed read, never a truncated allow-list.
 *
 * @return int Positive row limit.
 */
function free_library_lms_marker_row_limit() {
	return 10000;
}

/**
 * Read the classifier kind of every LMS marker-bearing item, bounded and memoised.
 *
 * One scan serves every caller in the request, shared across facet builds
 * through the request memo. It feeds access decisions, so it is deliberately
 * never kept across requests: a stale marker answer could briefly expose an
 * LMS-held item. A failed or overflowing read is memoised as not ready and
 * callers fail closed.
 *
 * @return array{ready:bool,kinds:array<int,string>} Whether the scan completed, and item ID => classifier kind.
 */
function free_library_lms_marker_kinds() {
	if ( function_exists( 'free_library_request_memo_bucket' ) ) {
		$memo = &free_library_request_memo_bucket( 'lms_marker_kinds' );
	} else {
		static $fallback = array();
		$memo            = &$fallback;
	}
	if ( array_key_exists( 'ready', $memo ) ) {
		return $memo;
	}
	$memo = array(
		'ready' => false,
		'kinds' => array(),
	);

	global $wpdb;
	if ( ! isset( $wpdb ) || ! is_object( $wpdb ) || ! class_exists( 'Free_Library_Database' ) || ! class_exists( 'Free_Library_LMS_Projection_Classifier' ) ) {
		return $memo;
	}
	$items = Free_Library_Database::instance()->get_table_name( 'items' );
	$limit = free_library_lms_marker_row_limit() + 1;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bounded marker scan whose answer is memoised for the request only.
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT id, lms_mode, extra_data
            FROM %i
            WHERE (COALESCE(lms_mode, 0) NOT IN (0, 1)
                OR COALESCE(extra_data, '') LIKE %s
                OR COALESCE(extra_data, '') LIKE %s
                OR COALESCE(extra_data, '') LIKE %s)
            ORDER BY id ASC
            LIMIT %d",
			$items,
			'%lms_course_id%',
			'%lms_sync_mode%',
			'%lms_entity_type%',
			$limit
		),
		ARRAY_A
	);
	if ( ! is_array( $rows ) || ! empty( $wpdb->last_error ) || count( $rows ) > free_library_lms_marker_row_limit() ) {
		return $memo;
	}

	$kinds = array();
	foreach ( $rows as $row ) {
		$row = is_array( $row ) ? $row : ( is_object( $row ) ? (array) $row : null );
		if ( null === $row ) {
			return $memo;
		}
		$item_id = (int) ( $row['id'] ?? 0 );
		if ( $item_id < 1 ) {
			return $memo;
		}
		$projection       = Free_Library_LMS_Projection_Classifier::classify( $row );
		$kinds[ $item_id ] = (string) $projection['kind'];
	}

	$memo = array(
		'ready' => true,
		'kinds' => $kinds,
	);
	return $memo;
}

/**
 * Read classifier-confirmed linked LMS marker item IDs from the shared scan.
 *
 * @return array{ready:bool,linked_ids:list<int>} Whether the scan completed, and the linked IDs.
 */
function free_library_lms_linked_item_ids() {
	$marker = free_library_lms_marker_kinds();
	if ( ! $marker['ready'] ) {
		return array(
			'ready'      => false,
			'linked_ids' => array(),
		);
	}
	$linked = array();
	foreach ( $marker['kinds'] as $item_id => $kind ) {
		if ( 'linked' === $kind ) {
			$linked[] = (int) $item_id;
		}
	}
	return array(
		'ready'      => true,
		'linked_ids' => $linked,
	);
}

/**
 * SQL predicate for records whose public discovery remains Library-owned.
 *
 * Explicit linked records stay local even when legacy data retained
 * `lms_mode=1`. The SQL base admits only rows with no LMS marker; the shared
 * bounded classifier scan adds back explicit linked IDs. Owned, incomplete,
 * malformed, and invalid-mode rows therefore fail closed without building an
 * external-projection-sized NOT IN list.
 *
 * @param string $alias Sanitized items-table alias.
 * @return string Safe SQL predicate without placeholders.
 */
function free_library_library_owned_discovery_sql( $alias = 'i' ) {
	$alias = preg_replace( '/[^a-z0-9_]/i', '', (string) $alias );
	if ( '' === $alias ) {
		$alias = 'i';
	}

	$marker     = free_library_lms_linked_item_ids();
	$linked_ids = $marker['ready'] ? $marker['linked_ids'] : array();

	$standalone = "(COALESCE({$alias}.lms_mode, 0) IN (0, 1)
        AND COALESCE({$alias}.extra_data, '') NOT LIKE '%lms_course_id%'
        AND COALESCE({$alias}.extra_data, '') NOT LIKE '%lms_sync_mode%'
        AND COALESCE({$alias}.extra_data, '') NOT LIKE '%lms_entity_type%')";
	if ( empty( $linked_ids ) ) {
		return $standalone;
	}

	$clauses = array();
	foreach ( array_chunk( $linked_ids, 500 ) as $chunk ) {
		$clauses[] = "{$alias}.id IN (" . implode( ',', $chunk ) . ')';
	}
	return '(' . $standalone . ' OR ' . implode( ' OR ', $clauses ) . ')';
}

/**
 * Return the anonymous-safe catalogue query result and its operation status.
 *
 * This deliberately bypasses the current user's privileges so HTML, schema,
 * sitemaps, and social previews never vary when an editor happens to visit.
 *
 * Supported arguments: `limit`, `author_id`, `collection_id`,
 * `exclude_recommendations`, `top_level`, and `offset`.
 *
 * @param mixed $args Query arguments.
 * @return array{items:array<int,array<string,mixed>>,query_failed:bool,cache_hit:bool}
 */
function free_library_get_public_catalogue_items_for_seo_result( $args = array() ) {
	global $wpdb;

	$args                  = wp_parse_args(
		$args,
		array(
			'limit'                   => 12,
			'author_id'               => 0,
			'collection_id'           => 0,
			'exclude_recommendations' => false,
			'top_level'               => true,
			'offset'                  => 0,
		)
	);
	$args['limit']         = max( 1, min( 100, absint( $args['limit'] ) ) );
	$args['author_id']     = absint( $args['author_id'] );
	$args['collection_id'] = absint( $args['collection_id'] );
	$args['offset']        = max( 0, min( PHP_INT_MAX - 100, (int) $args['offset'] ) );

	// The result envelope deliberately uses a new namespace so pre-offset
	// cache entries cannot be mistaken for a clean query.
	$cache_key = free_library_public_cache_key( 'seo_catalogue_v5', $args );
	$cached    = free_library_public_cache_enabled() ? free_library_public_cache_get( $cache_key ) : false;
	if (
		is_array( $cached )
		&& isset( $cached['items'], $cached['query_failed'], $cached['cache_hit'] )
		&& is_array( $cached['items'] )
		&& false === $cached['query_failed']
	) {
		return array(
			'items'        => $cached['items'],
			'query_failed' => false,
			'cache_hit'    => true,
		);
	}

	$spec = Free_Library_Policy_Service::begin_anonymous_index_query( $args );
	if ( ! $spec->is_valid() ) {
		return array(
			'items'        => array(),
			'query_failed' => true,
			'cache_hit'    => false,
		);
	}

	$query = $spec->item_query( $args['limit'], $args['offset'] );
    // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- The policy-owned query contains only fixed SQL fragments and typed constraint/page values.
	$rows = $wpdb->get_results( $wpdb->prepare( $query['sql'], $query['params'] ), ARRAY_A );
	if ( ! is_array( $rows ) || ! empty( $wpdb->last_error ) ) {
		return array(
			'items'        => array(),
			'query_failed' => true,
			'cache_hit'    => false,
		);
	}
	$rows = array_values( array_filter( $rows, array( $spec, 'allows_item_result' ) ) );
	if ( free_library_public_cache_enabled() ) {
		free_library_public_cache_set(
			$cache_key,
			array(
				'items'        => $rows,
				'query_failed' => false,
				'cache_hit'    => false,
			)
		);
	}
	return array(
		'items'        => $rows,
		'query_failed' => false,
		'cache_hit'    => false,
	);
}

/**
 * Return anonymous-safe, indexable catalogue records.
 *
 * @param mixed $args Query arguments.
 * @return array<int,array<string,mixed>>
 */
function free_library_get_public_catalogue_items_for_seo( $args = array() ) {
	$result = free_library_get_public_catalogue_items_for_seo_result( $args );
	return $result['items'];
}

/**
 * Return authors who are attached to at least one anonymous-indexable work.
 *
 * The projection is intentionally small and never exposes host IDs,
 * aliases, override controls, or other editorial metadata.
 *
 * @param int $limit Maximum records.
 * @return array<int,array<string,mixed>>
 */
function free_library_get_public_authors_for_seo( $limit = 100 ) {
	$result = free_library_get_public_authors_for_seo_result( $limit );
	return $result['authors'];
}

/**
 * Return the anonymous-safe author index result and operation status.
 *
 * A clean empty author index is cacheable. Marker or query failures are
 * explicit and are never written to the public cache.
 *
 * @param int $limit Maximum records.
 * @return array{authors:array<int,array<string,mixed>>,query_failed:bool,cache_hit:bool}
 */
function free_library_get_public_authors_for_seo_result( $limit = 100 ) {
	global $wpdb;

	$limit = max( 1, min( 500, absint( $limit ) ) );
	// A versioned envelope prevents a pre-policy raw author-list cache entry
	// from being treated as authoritative after this boundary is upgraded.
	$cache_key = free_library_public_cache_key( 'seo_authors_v3', array( 'limit' => $limit ) );
	$cached    = free_library_public_cache_enabled() ? free_library_public_cache_get( $cache_key ) : false;
	if (
		is_array( $cached )
		&& isset( $cached['authors'], $cached['query_failed'], $cached['cache_hit'] )
		&& is_array( $cached['authors'] )
		&& false === $cached['query_failed']
	) {
		return array(
			'authors'      => $cached['authors'],
			'query_failed' => false,
			'cache_hit'    => true,
		);
	}

	$spec = Free_Library_Policy_Service::begin_anonymous_index_query(
		array( 'top_level' => false )
	);
	if ( ! $spec->is_valid() ) {
		return array(
			'authors'      => array(),
			'query_failed' => true,
			'cache_hit'    => false,
		);
	}

	$query = $spec->author_query( $limit );
    // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- The policy-owned query contains only fixed SQL fragments and typed constraint/page values.
	$rows = $wpdb->get_results( $wpdb->prepare( $query['sql'], $query['params'] ), ARRAY_A );
	if ( ! is_array( $rows ) || ! empty( $wpdb->last_error ) ) {
		return array(
			'authors'      => array(),
			'query_failed' => true,
			'cache_hit'    => false,
		);
	}
	if ( free_library_public_cache_enabled() ) {
		free_library_public_cache_set(
			$cache_key,
			array(
				'authors'      => $rows,
				'query_failed' => false,
				'cache_hit'    => false,
			)
		);
	}
	return array(
		'authors'      => $rows,
		'query_failed' => false,
		'cache_hit'    => false,
	);
}

/**
 * Return the public collection index without actor-specific collections.
 *
 * @param int $limit Maximum records.
 * @return array<int,array<string,mixed>>
 */
function free_library_get_public_collections_for_seo( $limit = 100 ) {
	global $wpdb;

	$limit     = max( 1, min( 500, absint( $limit ) ) );
	$cache_key = free_library_public_cache_key( 'seo_collections_v2', array( 'limit' => $limit ) );
	$cached    = free_library_public_cache_enabled() ? free_library_public_cache_get( $cache_key ) : false;
	if ( false !== $cached && is_array( $cached ) ) {
		return $cached;
	}

	$collections = Free_Library_Database::instance()->get_table_name( 'collections' );
	$open        = free_library_open_collections_sql();
	$rows        = $wpdb->get_results(
		$wpdb->prepare(
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The condition is the Library's own and holds no value of the request.
			"SELECT id, title, slug, description, date_modified
            FROM %i
            WHERE {$open}
            ORDER BY title ASC, id ASC
            LIMIT %d",
			// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$collections,
			$limit
		),
		ARRAY_A
	);
	if ( ! is_array( $rows ) || ! empty( $wpdb->last_error ) ) {
		return array();
	}
	if ( free_library_public_cache_enabled() ) {
		free_library_public_cache_set( $cache_key, $rows );
	}
	return $rows;
}

/**
 * Determine whether an item detail page is anonymously indexable.
 *
 * Direct catalogue works use the canonical item-index decision unchanged. A
 * subsidiary work may additionally inherit detail-page indexability through
 * one immediate, top-level parent which independently satisfies that same
 * canonical decision. This does not place the child in catalogue listings or
 * item sitemaps; it only describes the public page reached from its parent.
 *
 * @param mixed $item Item record or response-shaped item.
 * @return array{indexable:bool,query_failed:bool}
 */
function free_library_item_public_detail_indexability_result( $item ) {
	global $wpdb;
	/**
	 * Optional bootstraps may not expose a usable driver.
	 *
	 * @var mixed $wpdb
	 */

	$decision    = Free_Library_Policy_Service::decide_item_index( $item );
	$reason_code = (string) ( $decision['reason']['code'] ?? '' );
	if ( ! empty( $decision['allowed'] ) ) {
		return array(
			'indexable'    => true,
			'query_failed' => false,
		);
	}
	if ( 'item_index_query_failed' === $reason_code ) {
		return array(
			'indexable'    => false,
			'query_failed' => true,
		);
	}
	if ( 'item_index_no_public_type' !== $reason_code || ! isset( $wpdb ) || ! is_object( $wpdb ) ) {
		return array(
			'indexable'    => false,
			'query_failed' => false,
		);
	}

	$row       = is_array( $item ) ? $item : ( is_object( $item ) ? (array) $item : array() );
	$item_id   = (int) ( $row['id'] ?? 0 );
	$parent_id = (int) ( $row['parent_id'] ?? 0 );
	if ( $item_id < 1 || $parent_id < 1 || ! class_exists( 'Free_Library_Database' ) ) {
		return array(
			'indexable'    => false,
			'query_failed' => false,
		);
	}

	$database            = Free_Library_Database::instance();
	$items_table         = $database->get_table_name( 'items' );
	$terms_table         = $database->get_table_name( 'terms' );
	$relationships_table = $database->get_table_name( 'term_relationships' );
	if ( ! is_string( $items_table ) || '' === $items_table || ! is_string( $terms_table ) || '' === $terms_table || ! is_string( $relationships_table ) || '' === $relationships_table ) {
		return array(
			'indexable'    => false,
			'query_failed' => false,
		);
	}

	// Load only the parent fields consumed by decide_item_index(). The child
	// relationship is authenticated in the same bounded query, so an orphan,
	// a nested parent, or an item without an explicit subsidiary type fails
	// cleanly before parent policy is evaluated.
    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Canonical plugin-owned table names; both item IDs are prepared.
	$parent = $wpdb->get_row(
		$wpdb->prepare(
			"SELECT p.id, p.parent_id, p.status, p.visibility, p.is_unlisted, p.access_level, p.lms_mode, p.extra_data
             FROM {$items_table} p
             WHERE p.id = %d
               AND p.parent_id = 0
               AND EXISTS (
                   SELECT 1
                   FROM {$relationships_table} tr_detail_child
                   INNER JOIN {$terms_table} t_detail_child ON t_detail_child.term_id = tr_detail_child.term_id
                   WHERE tr_detail_child.item_id = %d
                     AND t_detail_child.taxonomy = 'type'
                     AND t_detail_child.is_subsidiary = 1
               )
             LIMIT 1",
			$parent_id,
			$item_id
		)
	);
    // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	if ( ! empty( $wpdb->last_error ) ) {
		return array(
			'indexable'    => false,
			'query_failed' => true,
		);
	}
	if ( ! is_object( $parent ) && ! is_array( $parent ) ) {
		return array(
			'indexable'    => false,
			'query_failed' => false,
		);
	}

	$parent_decision = Free_Library_Policy_Service::decide_item_index( $parent );
	return array(
		'indexable'    => ! empty( $parent_decision['allowed'] ),
		'query_failed' => 'item_index_query_failed' === (string) ( $parent_decision['reason']['code'] ?? '' ),
	);
}

/**
 * Build the current author URL beneath the configured catalogue page.
 *
 * @param mixed $author_slug Raw author slug input.
 * @return string
 */
function free_library_get_author_permalink( $author_slug ) {
	if ( ! $author_slug ) {
		return '';
	}

	$page_id = get_option( 'free_library_page_id', 0 );
	if ( ! $page_id ) {
		return ''; // Base page not set.
	}

	$base_url = get_permalink( $page_id );
	if ( ! $base_url ) {
		return '';
	}

	// `user_trailingslashit` will add a trailing slash if the permalink structure requires it.
	return user_trailingslashit( trailingslashit( $base_url ) . 'author/' . $author_slug );
}

/**
 * Build the current collection URL beneath the configured catalogue page.
 *
 * @param mixed $collection_slug Raw collection slug input.
 * @return string
 */
function free_library_get_collection_permalink( $collection_slug ) {
	if ( ! $collection_slug ) {
		return '';
	}

	$page_id = get_option( 'free_library_page_id', 0 );
	if ( ! $page_id ) {
		return ''; // Base page not set.
	}

	$base_url = get_permalink( $page_id );
	if ( ! $base_url ) {
		return '';
	}

	return user_trailingslashit( trailingslashit( $base_url ) . 'collection/' . $collection_slug );
}

/**
 * Resolve an item ID and build its current catalogue URL.
 *
 * Integer IDs are looked up directly. A string is a slug. Legacy callers may
 * still pass a database row ID as a decimal string; that compatibility path
 * resolves an exact matching slug first so a numeric slug remains a slug.
 *
 * @param mixed $item_id_or_slug Raw item ID or slug input.
 * @return string
 */
function free_library_get_item_permalink( $item_id_or_slug ) {
	if ( is_int( $item_id_or_slug ) ) {
		if ( $item_id_or_slug < 1 ) {
			return '';
		}
		global $wpdb;
		$db_manager  = Free_Library_Database::instance();
		$items_table = $db_manager->get_table_name( 'items' );
		if ( ! is_object( $wpdb ) || ! is_string( $items_table ) || '' === trim( $items_table ) ) {
			return '';
		}
		$slug = $wpdb->get_var( $wpdb->prepare( 'SELECT slug FROM %i WHERE id = %d', $items_table, $item_id_or_slug ) );
		return free_library_get_item_permalink_from_slug( is_string( $slug ) ? $slug : '' );
	}

	if ( ! is_string( $item_id_or_slug ) || '' === $item_id_or_slug ) {
		return '';
	}

	if ( ! is_numeric( $item_id_or_slug ) ) {
		return free_library_get_item_permalink_from_slug( $item_id_or_slug );
	}

	global $wpdb;
	$db_manager  = Free_Library_Database::instance();
	$items_table = $db_manager->get_table_name( 'items' );
	if ( ! is_object( $wpdb ) || ! is_string( $items_table ) || '' === trim( $items_table ) ) {
		return '';
	}

	$existing_slug = $wpdb->get_var( $wpdb->prepare( 'SELECT slug FROM %i WHERE slug = %s LIMIT 1', $items_table, $item_id_or_slug ) );
	if ( is_string( $existing_slug ) && $existing_slug === $item_id_or_slug ) {
		return free_library_get_item_permalink_from_slug( $item_id_or_slug );
	}

	$item_id = filter_var( $item_id_or_slug, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
	if ( false === $item_id ) {
		return '';
	}
	$slug = $wpdb->get_var( $wpdb->prepare( 'SELECT slug FROM %i WHERE id = %d', $items_table, $item_id ) );
	return free_library_get_item_permalink_from_slug( is_string( $slug ) ? $slug : '' );
}

/**
 * Build an item catalogue URL from an already-resolved slug, without a
 * database lookup. A numeric-looking slug is still a slug here.
 *
 * @param mixed $slug Raw item slug.
 * @return string
 */
function free_library_get_item_permalink_from_slug( $slug ) {
	if ( ! is_string( $slug ) || ! $slug ) {
		return '';
	}

	$page_id = get_option( 'free_library_page_id', 0 );
	if ( ! $page_id ) {
		return ''; // Base page not set.
	}

	$base_url = get_permalink( $page_id );
	if ( ! $base_url ) {
		return '';
	}

	// `user_trailingslashit` will add a trailing slash if the permalink structure requires it.
	return user_trailingslashit( trailingslashit( $base_url ) . 'item/' . $slug );
}


/**
 * Return the canonical public LMS URL for an LMS-owned root course record.
 *
 * Child syllabus and attachment projections remain distinct Library records.
 * The root course is a derivative of the immutable LMS publication and should
 * consolidate search signals onto the public host course overview.
 *
 * @param mixed $item_or_id Library item.
 * @return string
 */
function free_library_get_lms_projection_public_url( $item_or_id ) {
	$item = free_library_get_item_for_permissions( $item_or_id );
	if ( ! $item ) {
		return '';
	}
	$projection = Free_Library_LMS_Projection_Classifier::classify( $item );
	if ( 'owned' !== $projection['kind'] || 'course' !== $projection['entity_type'] ) {
		return '';
	}
	$canonical = Free_Library_LMS_Adapter::canonical_url( $projection['course_id'], 0 );
	return 'allow' === $canonical['decision'] ? $canonical['url'] : '';
}

/**
 * Resolve the one public URL search engines and catalogue links should use.
 *
 * @param mixed $item_or_id Library item.
 * @return string
 */
function free_library_get_item_public_url( $item_or_id ) {
	$item = free_library_get_item_for_permissions( $item_or_id );
	if ( ! $item ) {
		return '';
	}
	$projection = Free_Library_LMS_Projection_Classifier::classify( $item );
	if ( in_array( $projection['kind'], array( 'owned', 'ambiguous' ), true ) ) {
		return free_library_get_lms_projection_public_url( $item );
	}
	return ! empty( $item->slug ) ? free_library_get_item_permalink_from_slug( (string) $item->slug ) : '';
}

if ( ! function_exists( 'free_library_get_author_lms_courses' ) ) {
	/**
	 * Return anonymous public LMS courses credited to one bibliographic author.
	 *
	 * The host gateway owns published/archived course credit, explicit
	 * anonymous overview authority, and canonical URLs. Library never reads LMS
	 * tables or gateway classes directly; all access flows through
	 * Free_Library_LMS_Adapter::public_author_courses().
	 *
	 * @param int $author_id Canonical bibliographic author ID.
	 * @return array<int,array<string,mixed>> Public-only whitelisted courses.
	 */
	function free_library_get_author_lms_courses( $author_id ) {
		$author_id = (int) $author_id;
		if ( $author_id < 1 || ! class_exists( 'Free_Library_LMS_Adapter' ) ) {
			return array();
		}
		try {
			$response = Free_Library_LMS_Adapter::public_author_courses( $author_id );
		} catch ( Throwable $error ) {
			return array();
		}
		if ( empty( $response['ready'] ) || empty( $response['courses'] ) ) {
			return array();
		}
		return array_values( $response['courses'] );
	}
}


/**
 * The ID of the file version that replaced a version, or 0, read from its metadata.
 *
 * @param string $alias Alias of the versions table.
 * @return string SQL expression.
 */
function free_library_toc_superseded_sql( string $alias ): string {
	return "CASE WHEN JSON_VALID({$alias}.source_metadata)
                         THEN GREATEST(0,
                             COALESCE(CAST(JSON_UNQUOTE(JSON_EXTRACT({$alias}.source_metadata, '$.pdf_replacement.replaced_by')) AS SIGNED), 0),
                             COALESCE(CAST(JSON_UNQUOTE(JSON_EXTRACT({$alias}.source_metadata, '$.epub_replacement.replaced_by')) AS SIGNED), 0))
                         ELSE 0 END";
}

/**
 * Which of an item's contents lists comes first. The item page and the search
 * of entries both take the first that verifies, so they show the same one.
 *
 * @param array<int,mixed> $versions      Version rows with id, file_type, original_filename,
 *                                        language_code, is_primary, readiness_status and superseded_by.
 * @param string           $item_language Language of the item.
 * @return list<mixed> The rows that may be shown, in the order to try them.
 */
function free_library_order_toc_versions( array $versions, string $item_language ): array {
	$language = strtolower( str_replace( '_', '-', $item_language ) );
	$versions = array_values(
		array_filter(
			$versions,
			static function ( $version ) {
				if ( ! is_array( $version ) && ! is_object( $version ) ) {
					return false;
				}
				$row       = (array) $version;
				$file_type = strtolower( trim( (string) ( $row['file_type'] ?? '' ) ) );
				$filename  = strtolower( (string) ( $row['original_filename'] ?? '' ) );
				$format    = '';
				if ( in_array( $file_type, array( 'pdf', 'application/pdf' ), true ) ) {
					$format = 'pdf';
				} elseif ( in_array( $file_type, array( 'epub', 'application/epub+zip', 'application/x-epub+zip' ), true ) ) {
					$format = 'epub';
				} else {
					$format = strtolower( (string) pathinfo( $filename, PATHINFO_EXTENSION ) );
				}
				return (int) ( $row['id'] ?? 0 ) > 0
				&& (int) ( $row['superseded_by'] ?? 0 ) < 1
				&& in_array( $format, array( 'pdf', 'epub' ), true )
				&& 'ready' === strtolower( (string) ( $row['readiness_status'] ?? '' ) );
			}
		)
	);
	usort(
		$versions,
		static function ( $left, $right ) use ( $language ) {
			$left           = (array) $left;
			$right          = (array) $right;
			$left_language  = strtolower( str_replace( '_', '-', (string) ( $left['language_code'] ?? '' ) ) );
			$right_language = strtolower( str_replace( '_', '-', (string) ( $right['language_code'] ?? '' ) ) );
			$left_score     = ( $language && $left_language === $language ? 2 : 0 ) + ( ! empty( $left['is_primary'] ) ? 1 : 0 );
			$right_score    = ( $language && $right_language === $language ? 2 : 0 ) + ( ! empty( $right['is_primary'] ) ? 1 : 0 );
			if ( $left_score !== $right_score ) {
				return $right_score <=> $left_score;
			}
			return (int) ( $left['id'] ?? 0 ) <=> (int) ( $right['id'] ?? 0 );
		}
	);
	return $versions;
}

/**
 * The first of an item's contents lists that was made from the file its version has now.
 *
 * @param list<array<string,mixed>> $versions      Version rows as for free_library_order_toc_versions(), with
 *                                                 the columns of the source and published_source_fingerprint.
 * @param string                    $item_language Language of the item.
 * @return array<string,mixed>|null
 */
function free_library_first_fitting_toc_version( array $versions, string $item_language ): ?array {
	$tocs = new Free_Library_Version_TOC_Service();
	foreach ( free_library_order_toc_versions( $versions, $item_language ) as $version ) {
		if ( hash_equals( (string) $version['published_source_fingerprint'], $tocs->source_fingerprint( $version ) ) ) {
			return $version;
		}
	}
	return null;
}

/**
 * Return the first published TOC that belongs to an anonymously indexable
 * item version. The browser may offer other version choices after mounting;
 * this projection exists so the canonical issue contents are also present in
 * server metadata and basic noscript browsing without JavaScript.
 *
 * @param mixed $item_data Complete item response.
 * @return array<string,mixed>|null
 */
function free_library_get_item_public_toc_state( $item_data ) {
	if (
		! is_array( $item_data )
		|| (int) ( $item_data['id'] ?? 0 ) < 1
		|| ! class_exists( 'Free_Library_Version_TOC_Service' )
		|| ! class_exists( 'Free_Library_Database' )
	) {
		return null;
	}

	$indexability = free_library_item_public_detail_indexability_result( $item_data );
	if ( ! empty( $indexability['query_failed'] ) || empty( $indexability['indexable'] ) ) {
		return null;
	}

	global $wpdb;
	if ( ! isset( $wpdb ) || ! is_object( $wpdb ) ) {
		return null;
	}

	$database       = Free_Library_Database::instance();
	$versions_table = $database->get_table_name( 'item_versions' );
	$tocs_table     = $database->get_table_name( 'version_tocs' );
	if ( ! is_string( $versions_table ) || '' === $versions_table || ! is_string( $tocs_table ) || '' === $tocs_table ) {
		return null;
	}

	// Anonymous item projections intentionally omit version records. Load only
	// the bounded, non-sensitive candidate fields needed to choose a published
	// navigation tree; public_state() then re-proves the version, item policy,
	// schema, source fingerprint, and published content hash.
	// A version withdrawn from readers keeps its TOC for exact links, but is no public candidate.
	$offered_sql = Free_Library_Version_Withdrawal::sql_offered_predicate( 'v' );
    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Canonical plugin-owned table names and a fixed predicate; the item ID is prepared.
	$versions = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT v.id, v.file_type, v.original_filename, v.language_code, v.is_primary, v.readiness_status,
                    " . free_library_toc_superseded_sql( 'v' ) . " AS superseded_by
             FROM {$versions_table} v
             INNER JOIN {$tocs_table} toc ON toc.version_id = v.id
             WHERE v.item_id = %d
               AND v.readiness_status = 'ready'
               AND {$offered_sql}
               AND toc.published_json IS NOT NULL
               AND TRIM(toc.published_json) NOT IN ('', '[]')
             ORDER BY v.is_primary DESC, v.id ASC
             LIMIT 20",
			(int) $item_data['id']
		),
		ARRAY_A
	);
    // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
	if ( ! empty( $wpdb->last_error ) || ! is_array( $versions ) ) {
		return null;
	}

	$versions = free_library_order_toc_versions( $versions, (string) ( $item_data['language_code'] ?? '' ) );

	$service = new Free_Library_Version_TOC_Service();
	foreach ( $versions as $version ) {
		$state = $service->public_state( (int) ( (array) $version )['id'], '' );
		if ( ! empty( $state['entries'] ) && is_array( $state['entries'] ) ) {
			return $state;
		}
	}
	return null;
}

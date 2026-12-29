<?php
/**
 * Request-local anonymous index state and SQL query specifications.
 *
 * @package Free_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Database' ) ) {
	require_once dirname( __DIR__ ) . '/class-free-library-database.php';
}
if ( ! class_exists( 'Free_Library_LMS_Projection_Classifier' ) ) {
	require_once __DIR__ . '/class-free-library-lms-projection-classifier.php';
}
if ( ! class_exists( 'Free_Library_Recommendations' ) ) {
	require_once __DIR__ . '/class-free-library-recommendations.php';
}
if ( ! class_exists( 'Free_Library_Version_Withdrawal' ) ) {
	require_once __DIR__ . '/class-free-library-version-withdrawal.php';
}

/**
 * Request-local state for the anonymous aggregate index query specification.
 *
 * @internal
 */
final class Free_Library_Anonymous_Index_Query_State {
	/**
	 * Normalized anonymous index constraints.
	 *
	 * @var array<string,mixed>
	 */
	public $args = array();
	/**
	 * Shared anonymous item predicates in SQL order.
	 *
	 * @var array<int,string>
	 */
	public $where = array();
	/**
	 * Access predicate compiled for the primary item alias.
	 *
	 * @var string
	 */
	public $access_predicate = '';
	/**
	 * Anonymous access levels resolved for this request.
	 *
	 * @var array<int,string>
	 */
	public $access_levels = array();
	/**
	 * Whether required marker classification succeeded.
	 *
	 * @var bool
	 */
	public $valid = true;
	/**
	 * Classifier-confirmed linked item IDs.
	 *
	 * @var array<int,int>
	 */
	public $linked_ids = array();
}

/**
 * Anonymous, aggregate query specification for public SEO/index surfaces.
 *
 * The specification is intentionally separate from actor-sensitive discovery.
 * It never reads the current principal, memberships, grants, share tokens,
 * capabilities, or the LMS gateway. LMS marker ownership is resolved by one
 * bounded, request-local classifier scan and linked IDs are then bound into
 * the shared SQL predicate.
 */
final class Free_Library_Anonymous_Index_Query_Spec {
	/**
	 * Maximum number of marker candidates inspected per request.
	 *
	 * @var int Maximum number of marker candidates inspected per request.
	 */
	const MAX_MARKER_ROWS = 10000;

	/**
	 * Mutable sidecars keyed by their opaque specification objects.
	 *
	 * @var WeakMap<Free_Library_Anonymous_Index_Query_Spec,Free_Library_Anonymous_Index_Query_State>|null
	 */
	private static $states;

	/**
	 * The bounded classifier scan reused within this request.
	 *
	 * @var array{ready:bool,failed:bool,linked_ids:array<int,int>}|null
	 */
	private static $marker_scan;

	/**
	 * Normalize anonymous constraints and compile the shared item predicates.
	 *
	 * @param array<string,mixed> $args Optional anonymous index constraints.
	 */
	public function __construct( array $args = array() ) {
		if ( ! self::$states instanceof WeakMap ) {
			self::$states = new WeakMap();
		}

		$defaults                = array(
			'author_id'               => 0,
			'collection_id'           => 0,
			'exclude_recommendations' => false,
			'top_level'               => true,
		);
		$args                    = function_exists( 'wp_parse_args' )
			? wp_parse_args( $args, $defaults )
			: array_merge( $defaults, $args );
		$state                   = new Free_Library_Anonymous_Index_Query_State();
		$state->args             = array(
			'author_id'               => absint( $args['author_id'] ),
			'collection_id'           => absint( $args['collection_id'] ),
			'exclude_recommendations' => ! empty( $args['exclude_recommendations'] ),
			'top_level'               => ! empty( $args['top_level'] ),
		);
		$state->access_levels    = $this->resolve_access_levels();
		$state->access_predicate = $this->build_access_predicate( 'i', $state->access_levels );
		$marker_scan             = self::get_marker_scan();
		if ( ! $marker_scan['ready'] || $marker_scan['failed'] ) {
			$state->valid = false;
		}
		$state->linked_ids     = $marker_scan['linked_ids'];
		self::$states[ $this ] = $state;
		$state->where          = $this->build_base_where( 'i', $state->linked_ids );
	}

	/** Prevent detached copies from escaping request-local state. */
	private function __clone() {}

	/**
	 * Reject persistence of request-local anonymous query state.
	 *
	 * @throws LogicException Anonymous specs are request-local.
	 */
	public function __serialize() {
		throw new LogicException( 'Anonymous index query specs cannot be serialized.' );
	}

	/**
	 * Reject persisted representations without compiling predicates.
	 *
	 * @param array<int,mixed> $data Serialized representation.
	 * @throws LogicException Anonymous specs are request-local.
	 */
	public function __unserialize( array $data ) {
		unset( $data );
		throw new LogicException( 'Anonymous index query specs cannot be unserialized.' );
	}

	/**
	 * Keep request-local SQL and state out of debug output.
	 *
	 * @return array<int,mixed>
	 */
	public function __debugInfo(): array {
		return array();
	}

	/**
	 * Whether the marker scan and fixed predicate compilation succeeded.
	 *
	 * @return bool
	 */
	public function is_valid() {
		return $this->state()->valid;
	}

	/**
	 * Return the shared item query, including all anonymous predicates.
	 *
	 * @param int $limit  Page size.
	 * @param int $offset Page offset.
	 * @return array{sql:string,params:array<int,mixed>}
	 */
	public function item_query( $limit, $offset = 0 ) {
		$db     = Free_Library_Database::instance();
		$items  = $db->get_table_name( 'items' );
		$scope  = $this->item_scope();
		$joins  = $scope['joins'];
		$where  = $scope['where'];
		$params = $scope['params'];

		$params[] = max( 1, min( 100, absint( $limit ) ) );
		$offset   = max( 0, min( PHP_INT_MAX - 100, (int) $offset ) );
		$params[] = $offset;
		return array(
			'sql'    => "SELECT DISTINCT
                i.id, i.parent_id, i.language_code, i.title, i.slug, i.description,
                i.date_display, i.date_start, i.date_end,
                i.author_id, i.status,
                i.date_created, i.date_modified, i.item_author,
                i.container_title,
                i.part_detail_1, i.part_detail_2, i.extent,
                i.is_recommendation, i.is_unlisted, i.tags, i.thumbnail_path,
                i.og_image_path, i.access_level, i.visibility,
                i.menu_order, i.lms_mode, i.extra_data, i.publisher,
                i.identifier_1, i.identifier_2
            FROM {$items} i
            " . implode( "\n", $joins ) . '
            WHERE ' . implode( "\nAND ", $where ) . '
            ORDER BY i.date_created DESC, i.id DESC
            LIMIT %d OFFSET %d',
			'params' => $params,
		);
	}

	/**
	 * Return the shared item sitemap query.
	 *
	 * @param int $limit  Page size.
	 * @param int $offset Page offset.
	 * @return array{sql:string,params:array<int,mixed>}
	 */
	public function item_sitemap_query( $limit, $offset = 0 ) {
		$db      = Free_Library_Database::instance();
		$items   = $db->get_table_name( 'items' );
		$state   = $this->state();
		$where   = str_replace(
			array( 'tr_public', 't_public' ),
			array( 'tr', 't' ),
			$state->where
		);
		$where[] = $this->build_primary_type_predicate( 'i', 'tr', 't' );
		return array(
			'sql'    => "SELECT i.id, i.slug, i.date_modified, i.lms_mode, i.extra_data
                FROM {$items} i
                WHERE " . implode( "\nAND ", $where ) . '
                ORDER BY i.date_created DESC, i.id DESC
                LIMIT %d OFFSET %d',
			'params' => array( max( 1, absint( $limit ) ), max( 0, absint( $offset ) ) ),
		);
	}

	/**
	 * Return the shared item count query.
	 *
	 * @return array{sql:string,params:array<int,mixed>}
	 */
	public function item_count_query() {
		$db    = Free_Library_Database::instance();
		$items = $db->get_table_name( 'items' );
		$scope = $this->item_scope();
		return array(
			'sql'    => "SELECT COUNT(DISTINCT i.id) FROM {$items} i\n" . implode( "\n", $scope['joins'] ) . '
            WHERE ' . implode( "\nAND ", $scope['where'] ),
			'params' => $scope['params'],
		);
	}

	/**
	 * Compile the shared item scope used by both the listing and its count.
	 *
	 * @return array{joins:array<int,string>,where:array<int,string>,params:array<int,mixed>}
	 */
	private function item_scope() {
		$db             = Free_Library_Database::instance();
		$author_rel     = $db->get_table_name( 'item_author_relationships' );
		$collection_rel = $db->get_table_name( 'collection_relationships' );
		$state          = $this->state();
		$joins          = array();
		$where          = $state->where;
		$params         = array();

		// Author pages are attribution surfaces, not top-level catalogue
		// listings. A directly cataloguable work remains eligible, while a
		// subsidiary work is eligible only through one anonymous-indexable,
		// directly catalogued parent.
		$where[] = $state->args['author_id'] > 0
			? $this->build_author_attribution_predicate( 'i', $state->linked_ids )
			: $this->build_primary_type_predicate( 'i', 'tr_public', 't_public' );

		if ( $state->args['top_level'] ) {
			$where[] = 'i.parent_id = 0';
		}
		if ( $state->args['exclude_recommendations'] && Free_Library_Recommendations::are_used() ) {
			$where[] = 'i.is_recommendation = 0';
		}
		if ( $state->args['author_id'] > 0 ) {
			$joins[]  = "INNER JOIN {$author_rel} ar_public ON ar_public.item_id = i.id";
			$where[]  = 'ar_public.author_id = %d';
			$params[] = $state->args['author_id'];
		}
		if ( $state->args['collection_id'] > 0 ) {
			$joins[]  = "INNER JOIN {$collection_rel} cr_public ON cr_public.item_id = i.id";
			$where[]  = 'cr_public.collection_id = %d';
			$params[] = $state->args['collection_id'];
		}

		return array(
			'joins'  => $joins,
			'where'  => $where,
			'params' => $params,
		);
	}

	/**
	 * Return the shared author query, derived from the same item predicates.
	 *
	 * A person is listed through a credit on an item or through an entry of a
	 * published contents list, but public_item_count counts credited items only,
	 * so that nobody is told of works a person did not write as a whole.
	 *
	 * @param int $limit  Page size.
	 * @param int $offset Page offset.
	 * @return array{sql:string,params:array<int,mixed>}
	 */
	public function author_query( $limit, $offset = 0 ) {
		return array(
			'sql'    => 'SELECT a.id, a.name, a.slug, MAX(i.date_modified) AS date_modified,
                    COUNT(DISTINCT CASE WHEN credit.is_item_credit = 1 THEN i.id END) AS public_item_count
                ' . $this->author_from() . '
                GROUP BY a.id, a.name, a.slug
                ORDER BY a.name ASC, a.id ASC
                LIMIT %d OFFSET %d',
			'params' => array(
				max( 1, min( 500, absint( $limit ) ) ),
				max( 0, min( PHP_INT_MAX - 100, (int) $offset ) ),
			),
		);
	}

	/**
	 * Return the shared author sitemap query.
	 *
	 * @param int            $limit          Page size.
	 * @param int            $offset         Page offset.
	 * @param array<int,int> $with_biography Authors whose profile biography the reader may see.
	 * @return array{sql:string,params:array<int,mixed>}
	 */
	public function author_sitemap_query( $limit, $offset = 0, array $with_biography = array() ) {
		return array(
			'sql'    => 'SELECT a.slug, MAX(i.date_modified) AS date_modified
                ' . $this->author_from() . '
                GROUP BY a.id, a.slug
                HAVING ' . $this->says_something( $with_biography ) . '
                ORDER BY MAX(i.date_modified) DESC, a.id ASC
                LIMIT %d OFFSET %d',
			'params' => array( max( 1, absint( $limit ) ), max( 0, absint( $offset ) ) ),
		);
	}

	/**
	 * Return the shared author count query, which counts what the sitemap lists.
	 *
	 * @param array<int,int> $with_biography Authors whose profile biography the reader may see.
	 * @return array{sql:string,params:array<int,mixed>}
	 */
	public function author_count_query( array $with_biography = array() ) {
		return array(
			'sql'    => 'SELECT COUNT(*) AS public_author_count FROM (
                SELECT a.id
                ' . $this->author_from() . '
                GROUP BY a.id
                HAVING ' . $this->says_something( $with_biography ) . '
            ) indexable_authors',
			'params' => array(),
		);
	}

	/**
	 * Ask whether one person's page says enough to be indexed.
	 *
	 * @param int            $author_id      Author ID.
	 * @param array<int,int> $with_biography Authors whose profile biography the reader may see.
	 * @return array{sql:string,params:array<int,mixed>} Selects the ID, or nothing.
	 */
	public function author_indexable_query( $author_id, array $with_biography = array() ) {
		return array(
			'sql'    => 'SELECT a.id
                ' . $this->author_from() . '
                AND a.id = %d
                GROUP BY a.id
                HAVING ' . $this->says_something( $with_biography ),
			'params' => array( absint( $author_id ) ),
		);
	}

	/**
	 * List the thin authors whose biography lives in their host profile.
	 *
	 * Only PHP can tell whether the reader may see such a biography, so the
	 * caller checks these and hands the visible ones back to the queries above.
	 *
	 * @param int $author_id Narrow to one author, or 0 for all.
	 * @return array{sql:string,params:array<int,mixed>}
	 */
	public function author_profile_biography_query( $author_id = 0 ) {
		$author_id = absint( $author_id );
		return array(
			'sql'    => 'SELECT a.id, a.network_user_id
                ' . $this->author_from() . "
                AND a.author_type = 'network'
                AND COALESCE(a.override_bio, 0) = 0
                AND a.network_user_id > 0" . ( $author_id > 0 ? '
                AND a.id = %d' : '' ) . '
                GROUP BY a.id, a.network_user_id
                HAVING NOT ' . $this->says_something( array() ) . '
                LIMIT %d',
			'params' => $author_id > 0
				? array( $author_id, self::MAX_MARKER_ROWS + 1 )
				: array( self::MAX_MARKER_ROWS + 1 ),
		);
	}

	/**
	 * Join authors to the items they can be attributed to by this reader.
	 *
	 * @return string FROM and WHERE clauses over the aliases a, credit and i.
	 */
	private function author_from() {
		$db      = Free_Library_Database::instance();
		$authors = $db->get_table_name( 'authors' );
		$items   = $db->get_table_name( 'items' );
		$state   = $this->state();
		$where   = $state->where;
		$where[] = $this->build_author_attribution_predicate( 'i', $state->linked_ids );

		return "FROM {$authors} a
                INNER JOIN " . $this->credit_source() . " credit ON credit.author_id = a.id
                INNER JOIN {$items} i ON i.id = credit.item_id
                WHERE " . implode( "\nAND ", $where );
	}

	/**
	 * Every way a person is credited: on an item, or in a published entry of a
	 * version which readers are offered.
	 *
	 * SQL cannot tell which contents list an item shows, nor whether a list still
	 * fits its file. The index of entries holds that one list of each item, so
	 * nobody is listed whose page has nothing to show, and the papers which a PDF
	 * and an EPUB both list are counted once. The rule for members asks for the
	 * same credits; which works count is each caller's own condition.
	 *
	 * @return string Derived table of author_id, item_id, is_item_credit and entry_count.
	 */
	public function credit_source() {
		$db       = Free_Library_Database::instance();
		$credits  = $db->get_table_name( 'item_author_relationships' );
		$entries  = $db->get_table_name( 'version_toc_authors' );
		$index    = $db->get_table_name( 'version_toc_entries' );
		$tocs     = $db->get_table_name( 'version_tocs' );
		$versions = $db->get_table_name( 'item_versions' );
		$offered  = Free_Library_Version_Withdrawal::sql_offered_predicate( 'v_credit' );

		$credited = "SELECT ar.author_id, ar.item_id, 1 AS is_item_credit, 0 AS entry_count
            FROM {$credits} ar";
		// Without its table the index names nobody, and credits still count.
		if ( ! get_option( 'free_library_contents_index_ready' ) ) {
			return "({$credited})";
		}
		return "(
            {$credited}
            UNION ALL
            SELECT ta.author_id, v_credit.item_id, 0 AS is_item_credit, COUNT(DISTINCT ta.toc_entry_id) AS entry_count
            FROM {$entries} ta
            INNER JOIN {$versions} v_credit ON v_credit.id = ta.version_id
            INNER JOIN {$tocs} toc_credit ON toc_credit.version_id = ta.version_id
            INNER JOIN {$index} toc_row ON toc_row.version_id = ta.version_id AND toc_row.toc_entry_id = ta.toc_entry_id AND toc_row.content_hash = toc_credit.published_content_hash
            WHERE ta.entry_state = 'published'
            AND v_credit.readiness_status = 'ready'
            AND {$offered}
            GROUP BY ta.author_id, v_credit.item_id
        )";
	}

	/**
	 * The rule for telling search engines of a person: a credited item, a
	 * biography, or two entries.
	 *
	 * @param array<int,int> $with_biography Authors whose profile biography the reader may see.
	 * @return string HAVING condition over the rows of author_from().
	 */
	private function says_something( array $with_biography ) {
		$conditions = array(
			'MAX(credit.is_item_credit) = 1',
			'SUM(credit.entry_count) >= 2',
			// An emptied biography may keep its tags: only text outside them counts.
			"MAX(CASE WHEN (a.author_type = 'custom' OR (a.author_type = 'network' AND a.override_bio = 1))
                AND COALESCE(a.bio, '') REGEXP '(^|>)[^<]*[^<[:space:]]' THEN 1 ELSE 0 END) = 1",
		);
		$ids        = array_filter( array_map( 'absint', $with_biography ) );
		if ( $ids ) {
			$conditions[] = 'a.id IN (' . implode( ',', $ids ) . ')';
		}
		return '(' . implode( ' OR ', $conditions ) . ')';
	}

	/**
	 * Return the policy-owned author visibility predicate for the REST index.
	 *
	 * The supplied alias identifies the outer authors table. The returned
	 * fragment contains no request values or placeholders and remains bound to
	 * this request-local anonymous specification.
	 *
	 * @param string $author_alias Outer authors-table alias.
	 * @return string
	 */
	public function author_exists_predicate( $author_alias ) {
		$state = $this->state();
		if ( ! $state->valid ) {
			return '1 = 0';
		}

		$author_alias = $this->safe_alias( $author_alias );
		$items        = Free_Library_Database::instance()->get_table_name( 'items' );
		$where        = $state->where;
		$where[]      = $this->build_author_attribution_predicate( 'i', $state->linked_ids );

		return "EXISTS (
            SELECT 1
            FROM " . $this->credit_source() . " credit
            INNER JOIN {$items} i ON i.id = credit.item_id
            WHERE credit.author_id = {$author_alias}.id
            AND " . implode( "\nAND ", $where ) . '
        )';
	}

	/**
	 * Return the bounded classifier-backed Library ownership predicate.
	 *
	 * This is exposed only to sibling request-local policy compilers which
	 * need the same standalone/linked ownership boundary for another alias.
	 *
	 * @param string $item_alias Items-table alias.
	 * @return string Empty when the bounded marker scan was not authoritative.
	 */
	public function library_owned_predicate( $item_alias ) {
		$state = $this->state();
		return $state->valid
			? $this->build_ownership_predicate( $item_alias, $state->linked_ids )
			: '';
	}

	/**
	 * Defensively retain only classifier-confirmed Library-owned results.
	 *
	 * @param mixed $row Item-row candidate from a database or cache boundary.
	 * @return bool
	 */
	public function allows_item_result( $row ) {
		if ( ! is_array( $row ) && ! is_object( $row ) ) {
			return false;
		}
		$row_data = is_array( $row ) ? $row : (array) $row;
		if ( empty( $row_data['id'] ) ) {
			return false;
		}
		$projection = Free_Library_LMS_Projection_Classifier::classify( $row_data );
		return in_array( $projection['kind'], array( 'standalone', 'linked' ), true );
	}

	/**
	 * Return the constructed sidecar or reject a detached specification.
	 *
	 * @return Free_Library_Anonymous_Index_Query_State
	 * @throws LogicException The specification was not constructed for this request.
	 */
	private function state() {
		if ( ! self::$states instanceof WeakMap || ! isset( self::$states[ $this ] ) ) {
			throw new LogicException( 'Anonymous index query spec is detached.' );
		}
		return self::$states[ $this ];
	}

	/**
	 * Build publication/access/ownership predicates shared by all aggregates.
	 *
	 * @param string         $alias Item-table alias.
	 * @param array<int,int> $linked_ids Classifier-confirmed linked IDs.
	 * @return array<int,string>
	 */
	private function build_base_where( $alias, array $linked_ids ) {
		$alias  = $this->safe_alias( $alias );
		$state  = $this->state_if_available();
		$access = 'i' === $alias && $state
			? $state->access_predicate
			: $this->build_access_predicate( $alias, $state ? $state->access_levels : array() );
		return array(
			"{$alias}.status = 'publish'",
			"{$alias}.visibility = 'public'",
			"{$alias}.is_unlisted = 0",
			$access,
			$this->build_ownership_predicate( $alias, $linked_ids ),
		);
	}

	/**
	 * Build the exact direct-or-subsidiary author-attribution relation.
	 *
	 * The immediate parent must itself be top-level and satisfy the complete
	 * anonymous index rule. This prevents a public child from revealing an
	 * inaccessible, unlisted, or externally owned parent through an author.
	 *
	 * @param string         $alias Child items-table alias.
	 * @param array<int,int> $linked_ids Classifier-confirmed linked IDs.
	 * @return string
	 */
	private function build_author_attribution_predicate( $alias, array $linked_ids ) {
		$alias          = $this->safe_alias( $alias );
		$db             = Free_Library_Database::instance();
		$items          = $db->get_table_name( 'items' );
		$parent_alias   = 'p_author_parent';
		$parent_where   = $this->build_base_where( $parent_alias, $linked_ids );
		$parent_where[] = "{$parent_alias}.parent_id = 0";
		$parent_where[] = $this->build_primary_type_predicate(
			$parent_alias,
			'tr_author_parent',
			't_author_parent'
		);

		$direct     = $this->build_primary_type_predicate(
			$alias,
			'tr_author_direct',
			't_author_direct'
		);
		$subsidiary = $this->build_subsidiary_type_predicate(
			$alias,
			'tr_author_child',
			't_author_child'
		);

		return "({$direct} OR (
            {$alias}.parent_id > 0
            AND {$subsidiary}
            AND EXISTS (
                SELECT 1
                FROM {$items} {$parent_alias}
                WHERE {$parent_alias}.id = {$alias}.parent_id
                AND " . implode( "\nAND ", $parent_where ) . '
            )
        ))';
	}

	/**
	 * Combine standalone ownership with classifier-confirmed linked IDs.
	 *
	 * @param string         $alias Item-table alias.
	 * @param array<int,int> $linked_ids Library-owned linked item IDs.
	 * @return string
	 */
	private function build_ownership_predicate( $alias, array $linked_ids ) {
		$alias      = $this->safe_alias( $alias );
		$standalone = "(COALESCE({$alias}.lms_mode, 0) IN (0, 1)
            AND COALESCE({$alias}.extra_data, '') NOT LIKE '%lms_course_id%'
            AND COALESCE({$alias}.extra_data, '') NOT LIKE '%lms_sync_mode%'
            AND COALESCE({$alias}.extra_data, '') NOT LIKE '%lms_entity_type%')";
		if ( empty( $linked_ids ) ) {
			return $standalone;
		}

		$chunks = array();
		foreach ( array_chunk( $linked_ids, 500 ) as $chunk ) {
			$chunks[] = "{$alias}.id IN (" . implode( ',', array_map( 'absint', $chunk ) ) . ')';
		}
		return '(' . $standalone . ' OR ' . implode( ' OR ', $chunks ) . ')';
	}

	/**
	 * Build the directly cataloguable primary-type constraint.
	 *
	 * @param string $item_alias Item-table alias.
	 * @param string $relationship_alias Term-relationship-table alias.
	 * @param string $term_alias Term-table alias.
	 * @return string
	 */
	private function build_primary_type_predicate( $item_alias, $relationship_alias, $term_alias ) {
		return $this->build_type_predicate( $item_alias, $relationship_alias, $term_alias, false, true );
	}

	/**
	 * Build the subsidiary-type constraint.
	 *
	 * @param string $item_alias Item-table alias.
	 * @param string $relationship_alias Term-relationship-table alias.
	 * @param string $term_alias Term-table alias.
	 * @return string
	 */
	private function build_subsidiary_type_predicate( $item_alias, $relationship_alias, $term_alias ) {
		return $this->build_type_predicate( $item_alias, $relationship_alias, $term_alias, true, false );
	}

	/**
	 * Build an alias-bound primary or subsidiary type constraint.
	 *
	 * @param string $item_alias Item-table alias.
	 * @param string $relationship_alias Term-relationship-table alias.
	 * @param string $term_alias Term-table alias.
	 * @param bool   $subsidiary Whether the type must be subsidiary.
	 * @param bool   $show_in_catalogue Whether the type must be directly catalogued.
	 * @return string
	 */
	private function build_type_predicate( $item_alias, $relationship_alias, $term_alias, $subsidiary, $show_in_catalogue ) {
		$item_alias         = $this->safe_alias( $item_alias );
		$relationship_alias = $this->safe_alias( $relationship_alias );
		$term_alias         = $this->safe_alias( $term_alias );
		$db                 = Free_Library_Database::instance();
		$terms              = $db->get_table_name( 'terms' );
		$term_rel           = $db->get_table_name( 'term_relationships' );
		$show_predicate     = $show_in_catalogue ? "\n            AND {$term_alias}.show_in_catalogue = 1" : '';

		return "EXISTS (
            SELECT 1
            FROM {$term_rel} {$relationship_alias}
            INNER JOIN {$terms} {$term_alias} ON {$term_alias}.term_id = {$relationship_alias}.term_id
            WHERE {$relationship_alias}.item_id = {$item_alias}.id
            AND {$term_alias}.taxonomy = 'type'{$show_predicate}
            AND {$term_alias}.is_subsidiary = " . ( $subsidiary ? '1' : '0' ) . '
        )';
	}

	/**
	 * Build the anonymous access-level predicate for an item alias.
	 *
	 * @param string            $alias Item-table alias.
	 * @param array<int,string> $levels Allowed access levels.
	 * @return string
	 */
	private function build_access_predicate( $alias, array $levels = array() ) {
		$alias = $this->safe_alias( $alias );
		if ( empty( $levels ) ) {
			$levels = $this->resolve_access_levels();
		}
		return sprintf(
			"COALESCE(%s.access_level, '') IN ('%s')",
			$alias,
			implode( "','", array_map( 'esc_sql', $levels ) )
		);
	}

	/**
	 * Resolve anonymous access levels from catalogue visibility.
	 *
	 * @return array<int,string>
	 */
	private function resolve_access_levels() {
		$levels = array( 'public', 'public_view_private_access' );
		if ( 'public' === get_option( 'free_library_catalogue_visibility', 'public' ) ) {
			$levels[] = 'default';
			$levels[] = '';
		}
		return $levels;
	}

	/**
	 * Memoize one bounded LMS-marker scan for the current PHP request.
	 *
	 * @return array{ready:bool,failed:bool,linked_ids:array<int,int>}
	 */
	private static function get_marker_scan() {
		if ( is_array( self::$marker_scan ) ) {
			return self::$marker_scan;
		}
		global $wpdb;
		$items      = Free_Library_Database::instance()->get_table_name( 'items' );
		$scan_limit = self::MAX_MARKER_ROWS + 1;
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table identifier is produced by Free_Library_Database and the scan limit is a fixed class constant; no request data enters this bounded marker scan.
		$rows = $wpdb->get_results(
			"SELECT id, lms_mode, extra_data
            FROM {$items}
            WHERE LOWER(COALESCE(extra_data, ''))
                REGEXP '\"lms_sync_mode\"[[:space:]]*:[[:space:]]*\"[[:space:]]*linked[[:space:]]*\"'
            ORDER BY id ASC
            LIMIT {$scan_limit}",
			ARRAY_A
		);
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! is_array( $rows ) || ! empty( $wpdb->last_error ) || count( $rows ) > self::MAX_MARKER_ROWS ) {
			self::$marker_scan = array(
				'ready'      => false,
				'failed'     => true,
				'linked_ids' => array(),
			);
			return self::$marker_scan;
		}
		$linked_ids = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) && ! is_object( $row ) ) {
				self::$marker_scan = array(
					'ready'      => false,
					'failed'     => true,
					'linked_ids' => array(),
				);
				return self::$marker_scan;
			}
			$row_data   = is_array( $row ) ? $row : (array) $row;
			$projection = Free_Library_LMS_Projection_Classifier::classify( $row_data );
			if ( 'linked' === $projection['kind'] && ! empty( $row_data['id'] ) ) {
				$linked_ids[] = absint( $row_data['id'] );
			}
		}
		self::$marker_scan = array(
			'ready'      => true,
			'failed'     => false,
			'linked_ids' => array_values( array_unique( array_filter( $linked_ids ) ) ),
		);
		return self::$marker_scan;
	}

	/**
	 * Return state while construction is in progress, without dereferencing
	 * the object before its WeakMap entry exists.
	 *
	 * @return Free_Library_Anonymous_Index_Query_State|null
	 */
	private function state_if_available() {
		if ( self::$states instanceof WeakMap && isset( self::$states[ $this ] ) ) {
			return self::$states[ $this ];
		}
		return null;
	}

	/**
	 * Retain identifier characters and provide the default item alias.
	 *
	 * @param string $alias Candidate item-table alias.
	 * @return string
	 */
	private function safe_alias( $alias ): string {
		$alias = preg_replace( '/[^a-z0-9_]/i', '', (string) $alias );
		return '' === $alias ? 'i' : $alias;
	}
}

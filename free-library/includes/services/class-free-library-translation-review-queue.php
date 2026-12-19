<?php
/**
 * Free Library translation review: review queue SQL, paging, summary and row projection.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Review queue SQL, paging, summary and row projection */
final class Free_Library_Translation_Review_Queue {
	/**
	 * Rows read per keyset page of a bounded scan.
	 */
	private const SCAN_PAGE = 500;

	/**
	 * Classifier-confirmed linked and owned item identifiers for this request.
	 *
	 * @var array{linked:list<int>,owned:list<int>}|null
	 */
	private static ?array $marker_ids = null;

	/**
	 * Qualifying collections by identifier for this request.
	 *
	 * @var array<int,string>|null
	 */
	private static ?array $qualifying_collections = null;

	/**
	 * Anonymous gateway answers by course and action for this request.
	 *
	 * @var array<string,bool>
	 */
	private static array $course_read_cache = array();

	/** Clear request-local queue caches. */
	public static function clear_request_cache(): void {
		self::$marker_ids = null;
		self::$qualifying_collections = null;
		self::$course_read_cache = array();
	}

	/**
	 * `GET translation-review/summary` (review-v1.md section 7.1).
	 * @return WP_REST_Response|WP_Error
	 */
	public static function route_summary() {
		$user_id = (int) get_current_user_id();
		$languages = array();
		foreach ( Free_Library_Translation_Review_Access::languages_for( $user_id ) as $language ) {
			$access = Free_Library_Translation_Review_Access::access( $user_id, $language );
			if ( null === $access ) {
				continue;
			}
			$kinds = array();
			foreach ( array_keys( Free_Library_Translation_Review_Provider::KINDS ) as $kind ) {
				$named = false;
				foreach ( $access['refs'] as $ref ) {
					$parsed = Free_Library_Translation_Review_Provider::parse_ref( (string) $ref );
					$named = $named || ( null !== $parsed && $parsed['kind'] === $kind );
				}
				$in_within = false;
				if ( 'item' === $kind && array() !== $access['within_refs'] ) {
					$in_within = true;
				}
				if ( ! $access['all'] && ! in_array( $kind, (array) $access['kinds'], true ) && ! $named && ! $in_within ) {
					continue;
				}
				$counted = self::summary_counts( $language, $access, $kind );
				if ( is_wp_error( $counted ) ) {
					return $counted;
				}
				$kinds[] = array(
					'kind'   => $kind,
					'label'  => self::kind_label( $kind ),
					'opens'  => Free_Library_Translation_Review_Provider::KINDS[ $kind ]['opens'],
					'total'  => $counted['total'],
					'counts' => $counted['counts'],
				);
			}
			$languages[] = array(
				'language' => $language,
				'role'     => (string) $access['role'],
				'kinds'    => $kinds,
			);
		}
		return rest_ensure_response(
			array(
				'contract'  => Free_Library_Translation_Review_Provider::VERSION,
				'owner'     => Free_Library_Translation_Review_Provider::OWNER,
				'label'     => __( 'Library', 'free-library' ),
				'features'  => array( 'history', 'suggestions' ),
				'languages' => $languages,
			)
		);
	}

	/**
	 * Whether an anonymous visitor may read one owned course, cached per course.
	 *
	 * The Library's rule for an owned item is the LMS gateway's overview (or
	 * content, for an attachment) decision for principal 0, so the SQL
	 * population can state it instead of counts and searches leaking courses
	 * that rule refuses.
	 */
	private static function course_readable_anonymously( int $course_id, string $entity_type ): bool {
		$action = 'attachment' === $entity_type ? 'content' : 'overview';
		$key = $course_id . ':' . $action;
		if ( ! array_key_exists( $key, self::$course_read_cache ) ) {
			$allowed = false;
			if ( $course_id > 0 && class_exists( 'Free_Library_LMS_Adapter', false ) ) {
				try {
					$decision = Free_Library_LMS_Adapter::authorize_projection( $course_id, $action, 0 );
					$allowed = 'allow' === $decision['decision'];
				} catch ( Throwable $error ) {
					unset( $error );
					$allowed = false;
				}
			}
			self::$course_read_cache[ $key ] = $allowed;
		}
		return self::$course_read_cache[ $key ];
	}

	/**
	 * Classifier-confirmed linked and anonymously readable owned item identifiers.
	 *
	 * @return array{linked:list<int>,owned:list<int>}|WP_Error Markers or an unavailable read.
	 */
	private static function marker_ids() {
		if ( null !== self::$marker_ids ) {
			return self::$marker_ids;
		}
		$markers = array(
			'linked' => array(),
			'owned'  => array(),
		);
		$db = Free_Library_Translation_Review_Provider::db();
		if ( ! method_exists( $db, 'get_results' ) || ! method_exists( $db, 'prepare' ) || ! class_exists( 'Free_Library_LMS_Projection_Classifier', false ) ) {
			self::$marker_ids = $markers;
			return self::$marker_ids;
		}
		$items = Free_Library_Database::instance()->get_table_name( 'items' );
		$pattern = '%' . ( method_exists( $db, 'esc_like' ) ? $db->esc_like( 'lms_sync_mode' ) : addcslashes( 'lms_sync_mode', '_%\\' ) ) . '%';
		$after = 0;
		do {
			// One keyset page per read keeps the marker scan bounded however
			// large the catalogue is; a failed page answers unavailable rather
			// than memoising a shorter queue.
			$db->last_error = '';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Request-local bounded marker scan for kind predicates.
			$rows = $db->get_results(
				$db->prepare(
					'SELECT id, lms_mode, extra_data FROM %i WHERE id > %d AND COALESCE(extra_data, \'\') LIKE %s ORDER BY id ASC LIMIT %d',
					$items,
					$after,
					$pattern,
					self::SCAN_PAGE
				),
				ARRAY_A
			);
			if ( ! is_array( $rows ) || '' !== (string) ( $db->last_error ?? 'x' ) ) {
				return new WP_Error( 'review_unavailable', __( 'The translations could not be read.', 'free-library' ), array( 'status' => 503 ) );
			}
			$progress = false;
			foreach ( $rows as $row ) {
				if ( ! is_array( $row ) || (int) ( $row['id'] ?? 0 ) <= $after ) {
					continue;
				}
				$after    = (int) $row['id'];
				$progress = true;
				$projection = Free_Library_LMS_Projection_Classifier::classify( $row );
				if ( 'linked' === $projection['kind'] ) {
					$markers['linked'][] = $after;
				} elseif ( 'owned' === $projection['kind']
					&& self::course_readable_anonymously( (int) $projection['course_id'], (string) $projection['entity_type'] )
				) {
					$markers['owned'][] = $after;
				}
			}
		} while ( count( $rows ) === self::SCAN_PAGE && $progress );
		self::$marker_ids = $markers;
		return self::$marker_ids;
	}

	/** The standalone half of the ownership predicate, as the run domain states it. */
	private static function standalone_predicate(): string {
		return "(COALESCE(i.lms_mode, 0) IN (0, 1)"
			. " AND COALESCE(i.extra_data, '') NOT LIKE '%lms_course_id%'"
			. " AND COALESCE(i.extra_data, '') NOT LIKE '%lms_sync_mode%'"
			. " AND COALESCE(i.extra_data, '') NOT LIKE '%lms_entity_type%')";
	}

	/**
	 * The SQL predicate for one kind scope over the items alias.
	 *
	 * @param string $kind_scope item, course_item or all.
	 * @return string|WP_Error SQL predicate or an unavailable marker read.
	 */
	private static function kind_predicate( string $kind_scope ) {
		$markers = self::marker_ids();
		if ( is_wp_error( $markers ) ) {
			return $markers;
		}
		$in_list = static function ( array $ids ): string {
			if ( array() === $ids ) {
				return '';
			}
			$chunks = array();
			foreach ( array_chunk( $ids, 500 ) as $chunk ) {
				$chunks[] = 'i.id IN (' . implode( ',', array_map( 'intval', $chunk ) ) . ')';
			}
			return implode( ' OR ', $chunks );
		};
		if ( 'course_item' === $kind_scope ) {
			$owned = $in_list( $markers['owned'] );
			return '' === $owned ? '1 = 0' : '(' . $owned . ')';
		}
		$ids = 'item' === $kind_scope ? $markers['linked'] : array_merge( $markers['linked'], $markers['owned'] );
		$list = $in_list( $ids );
		return '' === $list ? self::standalone_predicate() : '(' . self::standalone_predicate() . ' OR ' . $list . ')';
	}

	/**
	 * The SQL predicate for one caller's access over the items alias.
	 *
	 * @param array<string,mixed> $access Access.
	 * @return string|WP_Error SQL predicate or an unavailable marker read.
	 */
	public static function access_predicate( array $access ) {
		if ( ! empty( $access['all'] ) ) {
			return '1 = 1';
		}
		$parts = array();
		foreach ( (array) ( $access['kinds'] ?? array() ) as $kind ) {
			$predicate = self::kind_predicate( (string) $kind );
			if ( is_wp_error( $predicate ) ) {
				return $predicate;
			}
			$parts[] = $predicate;
		}
		$ref_ids = array();
		foreach ( (array) ( $access['refs'] ?? array() ) as $ref ) {
			$parsed = Free_Library_Translation_Review_Provider::parse_ref( (string) $ref );
			if ( null !== $parsed ) {
				$ref_ids[ $parsed['kind'] ][] = $parsed['id'];
			}
		}
		foreach ( $ref_ids as $kind => $ids ) {
			// A named ref covers its own kind only, as covered() rechecks in PHP.
			$predicate = self::kind_predicate( (string) $kind );
			if ( is_wp_error( $predicate ) ) {
				return $predicate;
			}
			$parts[] = '(i.id IN (' . implode( ',', array_map( 'intval', array_unique( $ids ) ) ) . ') AND ' . $predicate . ')';
		}
		$collection_ids = array();
		foreach ( (array) ( $access['within_refs'] ?? array() ) as $ref ) {
			if ( 1 === preg_match( '/^collection\.([1-9][0-9]*)$/D', (string) $ref, $match ) ) {
				$collection_ids[] = (int) $match[1];
			}
		}
		// Only a collection whose membership staff decide counts, as within_for_items() rechecks.
		$collection_ids = array_values( array_intersect( $collection_ids, array_keys( self::qualifying_collections() ) ) );
		if ( array() !== $collection_ids ) {
			$parts[] = 'EXISTS (SELECT 1 FROM %i cr WHERE cr.item_id = i.id AND cr.collection_id IN (' . implode( ',', array_map( 'intval', $collection_ids ) ) . '))';
		}
		if ( array() === $parts ) {
			return '1 = 0';
		}
		return '(' . implode( ' OR ', $parts ) . ')';
	}

	/** One state or flag condition over the queue's aliases (review-v1.md section 5). */
	private static function condition( string $name ): string {
		$live = 'COALESCE(l.published_revision, 0) > 0';
		switch ( $name ) {
			case 'missing':
				return '(l.id IS NULL OR COALESCE(l.published_revision, 0) = 0)';
			case 'to_review':
				return "( {$live} AND l.published_mode = 'model' )";
			case 'reviewed':
				return "( {$live} AND l.published_mode = 'review' )";
			case 'source_changed':
				return "( ( {$live} AND NOT (BINARY l.published_source_hash <=> BINARY i.localization_source_hash) )"
					. " OR ( l.id IS NOT NULL AND COALESCE(l.published_revision, 0) = 0 AND NOT (BINARY l.source_hash <=> BINARY i.localization_source_hash) ) )";
			case 'has_draft':
				return "( ( {$live} AND ( BINARY l.title <> BINARY COALESCE(l.published_title, '') OR BINARY l.description <> BINARY COALESCE(l.published_description, '') ) )"
					. " OR ( l.id IS NOT NULL AND COALESCE(l.published_revision, 0) = 0 AND l.title <> '' ) )";
			case 'submitted':
				return "l.workflow_status = 'in_review'";
		}
		return '1 = 0';
	}

	/**
	 * Build the shared queue FROM and WHERE for one language, access and arguments.
	 *
	 * @param string              $db_tag Target tag as stored.
	 * @param array<string,mixed> $access Access.
	 * @param array<string,mixed> $args   filter, kind, search, within, refs.
	 * @param string              $kind_scope item, course_item or all.
	 * @return array{from:string,args:list<mixed>}|WP_Error Queue SQL or an unavailable marker read.
	 */
	private static function queue_from( string $db_tag, array $access, array $args, string $kind_scope ) {
		$database = Free_Library_Database::instance();
		$tables = array(
			'items'       => $database->get_table_name( 'items' ),
			'loc'         => $database->get_table_name( 'item_localizations' ),
			'versions'    => $database->get_table_name( 'item_localization_versions' ),
			'suggestions' => $database->get_table_name( 'item_localization_suggestions' ),
			'rels'        => $database->get_table_name( 'collection_relationships' ),
		);
		$catalogue = function_exists( 'get_option' ) ? (string) get_option( 'free_library_catalogue_visibility', 'public' ) : 'public';
		$access_level = 'members_only' === $catalogue
			? "COALESCE(i.access_level, 'default') IN ('public', 'public_view_private_access')"
			: "COALESCE(i.access_level, 'default') <> 'members_only'";
		$access_sql = self::access_predicate( $access );
		if ( is_wp_error( $access_sql ) ) {
			return $access_sql;
		}
		$kind_sql = self::kind_predicate( $kind_scope );
		if ( is_wp_error( $kind_sql ) ) {
			return $kind_sql;
		}
		$where = array(
			'i.language_code <> %s',
			"i.status = 'publish'",
			"COALESCE(i.visibility, 'public') <> 'private'",
			$access_level,
			$kind_sql,
			$access_sql,
		);
		// Placeholder arguments in textual order: the FROM lists first, then
		// the language exclusion, the access predicate's table, and the rest.
		$args_list = array( $tables['items'], $tables['loc'], $db_tag, $tables['versions'], $db_tag );
		if ( str_contains( $access_sql, '%i' ) ) {
			$args_list[] = $tables['rels'];
		}
		$filter = (string) ( $args['filter'] ?? 'all' );
		if ( 'suggestions' === $filter ) {
			$where[] = "EXISTS (SELECT 1 FROM %i sg WHERE sg.item_id = i.id AND sg.language_code = %s AND sg.state = 'open')";
			$args_list[] = $tables['suggestions'];
			$args_list[] = $db_tag;
		} elseif ( 'all' !== $filter && '' !== $filter ) {
			$where[] = self::condition( $filter );
		}
		if ( isset( $args['refs'] ) && is_array( $args['refs'] ) && array() !== $args['refs'] ) {
			$ids = array();
			foreach ( $args['refs'] as $ref ) {
				$parsed = Free_Library_Translation_Review_Provider::parse_ref( (string) $ref );
				if ( null !== $parsed ) {
					$ids[] = $parsed['id'];
				}
			}
			if ( array() === $ids ) {
				$where[] = '1 = 0';
			} else {
				$where[] = 'i.id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')';
				foreach ( $ids as $id ) {
					$args_list[] = $id;
				}
			}
		}
		if ( ! empty( $args['within_collection'] ) ) {
			$where[] = 'EXISTS (SELECT 1 FROM %i cr2 WHERE cr2.item_id = i.id AND cr2.collection_id = %d)';
			$args_list[] = $tables['rels'];
			$args_list[] = (int) $args['within_collection'];
		}
		if ( isset( $args['search'] ) && '' !== (string) $args['search'] ) {
			$wpdb = Free_Library_Translation_Review_Provider::db();
			$pattern = '%' . ( method_exists( $wpdb, 'esc_like' ) ? $wpdb->esc_like( (string) $args['search'] ) : addcslashes( (string) $args['search'], '_%\\' ) ) . '%';
			$where[] = "(i.title LIKE %s OR l.published_title LIKE %s OR (COALESCE(l.published_revision, 0) = 0 AND l.title LIKE %s))";
			$args_list[] = $pattern;
			$args_list[] = $pattern;
			$args_list[] = $pattern;
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table identifiers are fixed by Free_Library_Database; every value remains a typed placeholder.
		$from = 'FROM %i i LEFT JOIN %i l ON l.item_id = i.id AND l.language_code = %s LEFT JOIN %i v ON v.id = l.published_version_id'
			. ' /* library-review-queue kind:' . $kind_scope . ' */ WHERE ' . implode( ' AND ', $where );
		return array(
			'from' => $from,
			'args' => $args_list,
		);
	}

	/** The queue page's SELECT list. */
	private static function queue_columns(): string {
		return 'i.id AS item_id, i.title AS source_title, i.description AS source_description,'
			. ' i.language_code AS source_language_code, i.content_revision AS item_revision, i.slug,'
			. ' i.date_modified AS item_date_modified, i.extra_data, i.lms_mode, i.status, i.visibility,'
			. ' i.access_level, i.author_id, i.sharing_token, i.localization_source_hash AS item_source_hash,'
			. ' l.id AS loc_id, l.title AS loc_title, l.description AS loc_description,'
			. ' l.workflow_status AS loc_workflow, l.content_revision AS loc_revision,'
			. ' l.source_hash AS loc_source_hash, l.published_title AS loc_published_title,'
			. ' l.published_description AS loc_published_desc, l.published_source_hash AS loc_published_hash,'
			. ' l.published_revision AS loc_published_revision, l.published_at AS loc_published_at,'
			. ' l.published_mode AS loc_published_mode, l.published_unit_hashes AS loc_pub_hashes,'
			. ' l.working_unit_hashes AS loc_work_hashes, l.working_written_as AS loc_written_as,'
			. ' l.published_version_id AS loc_version_id, l.handed_in AS loc_handed_in,'
			. ' l.returned AS loc_returned, l.translator_id AS loc_translator_id,'
			. ' l.reviewer_id AS loc_reviewer_id, l.managed_by AS loc_managed_by,'
			. ' l.date_modified AS loc_date_modified,'
			. ' v.id AS version_id, v.mode AS version_mode, v.written_by AS version_written_by,'
			. ' v.accepted_by AS version_accepted_by, v.accepted_at AS version_accepted_at,'
			. ' v.accepted_via AS version_accepted_via, v.published_by AS version_published_by,'
			. ' v.published_at AS version_published_at, v.machine_check AS version_machine_check,'
			. ' v.worker AS version_worker, v.unit_hashes AS version_unit_hashes,'
			. ' v.source_hash AS version_source_hash, v.replaced_at AS version_replaced_at';
	}

	/**
	 * The collections whose membership only staff decide, by identifier to title.
	 *
	 * A collection with bp_group_id = 0, public visibility and a staff author:
	 * members may add items to collections they own or whose group they manage,
	 * so no other collection qualifies. Authors are checked once per request.
	 *
	 * @return array<int,string>
	 */
	public static function qualifying_collections(): array {
		if ( null !== self::$qualifying_collections ) {
			return self::$qualifying_collections;
		}
		self::$qualifying_collections = array();
		$db = Free_Library_Translation_Review_Provider::db();
		if ( ! method_exists( $db, 'get_results' ) || ! method_exists( $db, 'prepare' ) ) {
			return self::$qualifying_collections;
		}
		$table = Free_Library_Database::instance()->get_table_name( 'collections' );
		$db->last_error = '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned table name.
		$rows = $db->get_results(
			$db->prepare(
				"SELECT id, title, author_id FROM %i WHERE COALESCE(bp_group_id, 0) = 0 AND COALESCE(visibility, 'public') = 'public' ORDER BY title ASC",
				$table
			),
			ARRAY_A
		);
		if ( ! is_array( $rows ) || '' !== (string) ( $db->last_error ?? 'x' ) ) {
			return self::$qualifying_collections;
		}
		$staff_cache = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$author = (int) ( $row['author_id'] ?? 0 );
			if ( ! array_key_exists( $author, $staff_cache ) ) {
				$staff_cache[ $author ] = Free_Library_Translation_Review_Provider::is_staff( $author );
			}
			if ( $staff_cache[ $author ] ) {
				self::$qualifying_collections[ (int) $row['id'] ] = (string) ( $row['title'] ?? '' );
			}
		}
		return self::$qualifying_collections;
	}

	/**
	 * The qualifying collections holding each of a bounded set of items, by title.
	 *
	 * @param list<int> $item_ids Item identifiers.
	 * @return array<int,list<array{ref:string,label:string}>>
	 */
	public static function within_for_items( array $item_ids ): array {
		$out = array();
		$item_ids = array_values( array_unique( array_filter( array_map( 'intval', $item_ids ), static fn( $id ) => $id > 0 ) ) );
		if ( array() === $item_ids ) {
			return $out;
		}
		$qualifying = self::qualifying_collections();
		if ( array() === $qualifying ) {
			return $out;
		}
		$db = Free_Library_Translation_Review_Provider::db();
		$database = Free_Library_Database::instance();
		$collections = $database->get_table_name( 'collections' );
		$rels = $database->get_table_name( 'collection_relationships' );
		$db->last_error = '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Placeholder list is a fixed count of %d tokens; every value is prepared.
		$rows = $db->get_results(
			$db->prepare(
				'SELECT r.item_id AS item_id, c.id AS id, c.title AS title, c.author_id AS author_id FROM %i c INNER JOIN %i r ON r.collection_id = c.id WHERE r.item_id IN (' . implode( ',', array_fill( 0, count( $item_ids ), '%d' ) ) . ') ORDER BY c.title ASC, c.id ASC',
				array_merge( array( $collections, $rels ), $item_ids )
			),
			ARRAY_A
		);
		if ( ! is_array( $rows ) || '' !== (string) ( $db->last_error ?? 'x' ) ) {
			return $out;
		}
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$collection_id = (int) ( $row['id'] ?? 0 );
			if ( ! isset( $qualifying[ $collection_id ] ) ) {
				continue;
			}
			$ref = 'collection.' . $collection_id;
			$item_id = (int) $row['item_id'];
			if ( ! isset( $out[ $item_id ] ) ) {
				$out[ $item_id ] = array();
			}
			$exists = false;
			foreach ( $out[ $item_id ] as $entry ) {
				if ( $entry['ref'] === $ref ) {
					$exists = true;
					break;
				}
			}
			if ( ! $exists && count( $out[ $item_id ] ) < 32 ) {
				$out[ $item_id ][] = array(
					'ref'   => $ref,
					'label' => $qualifying[ $collection_id ],
				);
			}
		}
		return $out;
	}

	/**
	 * The qualifying within refs of one item, as plain ref strings.
	 * @param list<array{ref:string,label:string}> $within
	 * @return list<string>
	 */
	public static function within_refs_of( array $within ): array {
		$refs = array();
		foreach ( $within as $entry ) {
			$refs[] = $entry['ref'];
		}
		return $refs;
	}

	/**
	 * Normalise one joined queue row to item, localization and version arrays.
	 *
	 * @param array<string,mixed> $row Queue row.
	 * @return array{item:array<string,mixed>,loc:array<string,mixed>|null,version:array<string,mixed>|null}
	 */
	private static function joined_parts( array $row ): array {
		$item = array(
			'id'                         => (int) ( $row['item_id'] ?? 0 ),
			'title'                      => (string) ( $row['source_title'] ?? '' ),
			'description'                => (string) ( $row['source_description'] ?? '' ),
			'language_code'              => (string) ( $row['source_language_code'] ?? '' ),
			'content_revision'           => (int) ( $row['item_revision'] ?? 0 ),
			'slug'                       => (string) ( $row['slug'] ?? '' ),
			'date_modified'              => (string) ( $row['item_date_modified'] ?? '' ),
			'extra_data'                 => $row['extra_data'] ?? null,
			'lms_mode'                   => $row['lms_mode'] ?? 0,
			'status'                     => (string) ( $row['status'] ?? '' ),
			'visibility'                 => (string) ( $row['visibility'] ?? '' ),
			'access_level'               => (string) ( $row['access_level'] ?? '' ),
			'author_id'                  => (int) ( $row['author_id'] ?? 0 ),
			'sharing_token'              => $row['sharing_token'] ?? null,
			'localization_source_hash'   => $row['item_source_hash'] ?? null,
		);
		$loc = null;
		if ( null !== ( $row['loc_id'] ?? null ) ) {
			$loc = array(
				'id'                    => (int) $row['loc_id'],
				'item_id'               => (int) $row['item_id'],
				'title'                 => (string) ( $row['loc_title'] ?? '' ),
				'description'           => (string) ( $row['loc_description'] ?? '' ),
				'workflow_status'       => (string) ( $row['loc_workflow'] ?? '' ),
				'content_revision'      => (int) ( $row['loc_revision'] ?? 0 ),
				'source_hash'           => (string) ( $row['loc_source_hash'] ?? '' ),
				'published_title'       => null === ( $row['loc_published_title'] ?? null ) ? null : (string) $row['loc_published_title'],
				'published_description' => null === ( $row['loc_published_desc'] ?? null ) ? null : (string) $row['loc_published_desc'],
				'published_source_hash' => null === ( $row['loc_published_hash'] ?? null ) ? null : (string) $row['loc_published_hash'],
				'published_revision'    => (int) ( $row['loc_published_revision'] ?? 0 ),
				'published_at'          => $row['loc_published_at'] ?? null,
				'published_mode'        => $row['loc_published_mode'] ?? null,
				'published_unit_hashes' => $row['loc_pub_hashes'] ?? null,
				'working_unit_hashes'   => $row['loc_work_hashes'] ?? null,
				'working_written_as'    => $row['loc_written_as'] ?? null,
				'published_version_id'  => (int) ( $row['loc_version_id'] ?? 0 ),
				'handed_in'             => $row['loc_handed_in'] ?? null,
				'returned'              => $row['loc_returned'] ?? null,
				'translator_id'         => (int) ( $row['loc_translator_id'] ?? 0 ),
				'reviewer_id'           => (int) ( $row['loc_reviewer_id'] ?? 0 ),
				'managed_by'            => (string) ( $row['loc_managed_by'] ?? '' ),
				'date_modified'         => (string) ( $row['loc_date_modified'] ?? '' ),
			);
		}
		$version = null;
		if ( null !== ( $row['version_id'] ?? null ) ) {
			$version = array(
				'id'            => (int) $row['version_id'],
				'mode'          => (string) ( $row['version_mode'] ?? '' ),
				'written_by'    => $row['version_written_by'] ?? null,
				'accepted_by'   => $row['version_accepted_by'] ?? null,
				'accepted_at'   => $row['version_accepted_at'] ?? null,
				'accepted_via'  => $row['version_accepted_via'] ?? null,
				'published_by'  => $row['version_published_by'] ?? null,
				'published_at'  => $row['version_published_at'] ?? null,
				'machine_check' => $row['version_machine_check'] ?? null,
				'worker'        => $row['version_worker'] ?? null,
				'unit_hashes'   => $row['version_unit_hashes'] ?? null,
				'source_hash'   => (string) ( $row['version_source_hash'] ?? '' ),
				'replaced_at'   => $row['version_replaced_at'] ?? null,
				'title'         => (string) ( $row['loc_published_title'] ?? '' ),
				'description'   => (string) ( $row['loc_published_desc'] ?? '' ),
			);
		}
		return array(
			'item'    => $item,
			'loc'     => $loc,
			'version' => $version,
		);
	}

	/**
	 * The state, flags and live facts of one item in one language.
	 *
	 * @param array<string,mixed>      $item    Item row.
	 * @param array<string,mixed>|null $loc     Localization row (formatted shape allowed).
	 * @param array<string,mixed>|null $version Live version row.
	 * @return array<string,mixed>
	 */
	public static function facts( array $item, ?array $loc, ?array $version ): array {
		$service = Free_Library_Translation_Review_Provider::service();
		$live = null !== $loc && (int) ( $loc['published_revision'] ?? 0 ) > 0;
		$mode = null;
		if ( $live ) {
			if ( in_array( $loc['published_mode'] ?? null, array( 'model', 'review' ), true ) ) {
				$mode = (string) $loc['published_mode'];
			} elseif ( null !== $version && in_array( $version['mode'] ?? null, array( 'model', 'review' ), true ) ) {
				$mode = (string) $version['mode'];
			} else {
				$mode = 'model';
			}
		}
		$item_hash = (string) ( $item['localization_source_hash'] ?? '' );
		if ( '' === $item_hash ) {
			$item_hash = $service->get_source_hash( $item );
		}
		$source_changed = false;
		if ( null !== $loc ) {
			if ( $live ) {
				$source_changed = ! hash_equals( $item_hash, (string) ( $loc['published_source_hash'] ?? '' ) );
			} else {
				$source_changed = ! hash_equals( $item_hash, (string) ( $loc['source_hash'] ?? '' ) );
			}
		}
		$has_draft = false;
		if ( null !== $loc ) {
			if ( $live ) {
				$has_draft = (string) ( $loc['title'] ?? '' ) !== (string) ( $loc['published_title'] ?? '' )
					|| (string) ( $loc['description'] ?? '' ) !== (string) ( $loc['published_description'] ?? '' );
			} else {
				$has_draft = '' !== trim( (string) ( $loc['title'] ?? '' ) );
			}
		}
		$updated = null !== $loc ? (string) ( $loc['date_modified'] ?? '' ) : '';
		$published_at = null !== $version ? (string) ( $version['published_at'] ?? '' ) : (string) ( $loc['published_at'] ?? '' );
		$projected = null !== $loc && 'lms' === (string) ( $loc['managed_by'] ?? '' );
		if ( ! $projected ) {
			$updated      = (string) Free_Library_Translation_Review_Provider::site_to_utc( $updated );
			$published_at = (string) Free_Library_Translation_Review_Provider::site_to_utc( $published_at );
		}
		if ( $live && $published_at > $updated ) {
			$updated = $published_at;
		}
		$reviewed_by_id = null;
		$reviewed_at = null;
		$reviewed_via = null;
		if ( null !== $version ) {
			if ( null !== ( $version['accepted_by'] ?? null ) && (int) $version['accepted_by'] > 0 ) {
				$reviewed_by_id = (int) $version['accepted_by'];
				$reviewed_at = $projected ? ( $version['accepted_at'] ?? null ) : Free_Library_Translation_Review_Provider::site_to_utc( $version['accepted_at'] ?? null );
				$reviewed_via = 'agent' === (string) ( $version['accepted_via'] ?? '' ) ? 'agent' : 'person';
			} elseif ( 'review' === $mode && null !== ( $version['written_by'] ?? null ) && (int) $version['written_by'] > 0 ) {
				$reviewed_by_id = (int) $version['written_by'];
				$reviewed_at = $projected ? ( $version['accepted_at'] ?? null ) : Free_Library_Translation_Review_Provider::site_to_utc( $version['accepted_at'] ?? null );
			}
		}
		$title = $live && '' !== trim( (string) ( $loc['published_title'] ?? '' ) ) ? (string) $loc['published_title'] : null;
		return array(
			'live'           => $live,
			'mode'           => $mode,
			'state'          => ! $live ? 'missing' : ( 'model' === $mode ? 'to_review' : 'reviewed' ),
			'version_id'     => null !== $loc ? (int) ( $loc['published_version_id'] ?? 0 ) : 0,
			'published_at'   => $published_at,
			'published_by'   => null !== $version ? ( $version['published_by'] ?? null ) : null,
			'worker'         => null !== $version ? ( $version['worker'] ?? null ) : null,
			'reviewed_by_id' => $reviewed_by_id,
			'reviewed_at'    => $reviewed_at,
			'reviewed_via'   => $reviewed_via,
			'check'          => $live && null !== $version ? ( $version['machine_check'] ?? null ) : null,
			'source_changed' => $source_changed,
			'has_draft'      => $has_draft,
			'submitted'      => null !== $loc && 'in_review' === (string) ( $loc['workflow_status'] ?? '' ),
			'revision'       => null !== $loc ? (int) ( $loc['content_revision'] ?? 0 ) : 0,
			'title'          => $title,
			'updated_at'     => '' === $updated ? null : $updated,
		);
	}

	/**
	 * The item-row fields shared by the queue and the single item.
	 *
	 * @param array<string,mixed> $item    Item row.
	 * @param array<string,mixed> $facts   Facts.
	 * @param list<array{ref:string,label:string}> $within Within entries.
	 * @param array<int,string>   $users   Display names.
	 * @param array<string,string>|null $equivalents This item's public equivalents, already read.
	 * @return array<string,mixed>
	 */
	public static function describe( array $item, string $kind, string $language, array $facts, array $within, array $users, ?array $equivalents = null ): array {
		$live = null;
		if ( $facts['live'] && (int) $facts['version_id'] > 0 ) {
			$worker = $facts['worker'] ?? null;
			$live = array(
				'mode'         => (string) $facts['mode'],
				'version'      => (int) $facts['version_id'],
				'published_at' => Free_Library_Translation_Review_Provider::required_time( $facts['published_at'], $facts['updated_at'] ),
				'published_by' => Free_Library_Translation_Review_Provider::person( $facts['published_by'], $users ),
				'worker'       => is_string( $worker ) && 1 === preg_match( '~' . Free_Library_Translation_Review_Provider::WORKER_PATTERN . '~D', $worker ) ? $worker : null,
				'reviewed_by'  => Free_Library_Translation_Review_Provider::person( $facts['reviewed_by_id'], $users ),
				'reviewed_at'  => null !== $facts['reviewed_at'] ? Free_Library_Translation_Review_Provider::required_time( $facts['reviewed_at'] ) : null,
				'reviewed_via' => null !== $facts['reviewed_by_id'] ? $facts['reviewed_via'] : null,
			);
			if ( null !== $facts['reviewed_by_id'] && null === $live['reviewed_by'] ) {
				$live['reviewed_via'] = null;
			}
		}
		return array(
			'ref'             => Free_Library_Translation_Review_Provider::ref_of( $kind, (int) $item['id'] ),
			'kind'            => $kind,
			'title'           => $facts['title'],
			'source_title'    => (string) ( $item['title'] ?? '' ),
			'state'           => (string) $facts['state'],
			'flags'           => array(
				'source_changed' => (bool) $facts['source_changed'],
				'has_draft'      => (bool) $facts['has_draft'],
				'submitted'      => (bool) $facts['submitted'],
			),
			'suggestion_count' => max( 0, (int) ( $facts['suggestion_count'] ?? 0 ) ),
			'revision'         => (int) $facts['revision'],
			'live'             => $live,
			'machine_checked'  => $facts['live'] ? Free_Library_Translation_Review_Provider::machine_check( $facts['check'], $users ) : null,
			'urls'             => Free_Library_Translation_Review_Item_View::urls( $item, $language, $equivalents ),
			'within'           => $within,
			'opens'            => Free_Library_Translation_Review_Provider::KINDS[ $kind ]['opens'],
			'open_url'         => 'course_item' === $kind ? Free_Library_Translation_Review_Item_View::open_url( $item ) : null,
			'updated_at'       => null !== $facts['updated_at'] ? Free_Library_Translation_Review_Provider::required_time( $facts['updated_at'] ) : null,
		);
	}

	/**
	 * Whether one item row may be read anonymously, confirmed in PHP per row.
	 * @param array<string,mixed> $item
	 */
	public static function item_visible( array $item ): bool {
		if ( 'publish' !== (string) ( $item['status'] ?? '' ) ) {
			return false;
		}
		if ( ! class_exists( 'Free_Library_Policy_Service', false ) ) {
			return false;
		}
		try {
			$decision = Free_Library_Policy_Service::decide_item_metadata_view( $item, '', 0 );
		} catch ( Throwable $error ) {
			unset( $error );
			return false;
		}
		return true === ( $decision['allowed'] ?? false );
	}

	/**
	 * Confirm one joined row against the PHP-only predicates.
	 *
	 * @param array{item:array<string,mixed>,loc:array<string,mixed>|null,version:array<string,mixed>|null} $joined Joined row.
	 * @param array<string,mixed> $access Access.
	 * @param string $db_tag Target tag as stored.
	 * @param list<array{ref:string,label:string}> $within Within entries.
	 */
	private static function joined_visible( array $joined, array $access, string $db_tag, array $within ): bool {
		$item = $joined['item'];
		$kind = Free_Library_Translation_Review_Provider::kind_of_item( $item );
		if ( null === $kind ) {
			return false;
		}
		if ( free_library_normalize_language_code( $item['language_code'] ?? '', 'und' ) === $db_tag ) {
			return false;
		}
		if ( ! self::item_visible( $item ) ) {
			return false;
		}
		return Free_Library_Translation_Review_Provider::covered( $access, $kind, (int) $item['id'], self::within_refs_of( $within ) );
	}

	/**
	 * Run one queue page and confirm its rows in PHP.
	 *
	 * @param string              $language Canonical language.
	 * @param array<string,mixed> $access   Access.
	 * @param array<string,mixed> $args     Queue arguments.
	 * @param string              $kind_scope Kind scope.
	 * @param int                 $offset   Page offset.
	 * @param int                 $limit    Page size.
	 * @return list<array{item:array<string,mixed>,loc:array<string,mixed>|null,version:array<string,mixed>|null,kind:string,within:list<array{ref:string,label:string}>}>|WP_Error
	 */
	private static function queue_page( string $language, array $access, array $args, string $kind_scope, int $offset, int $limit ) {
		$db = Free_Library_Translation_Review_Provider::db();
		$db_tag = Free_Library_Translation_Review_Provider::db_tag( $language );
		$queue = self::queue_from( $db_tag, $access, $args, $kind_scope );
		if ( is_wp_error( $queue ) ) {
			return $queue;
		}
		$order = 'updated' === (string) ( $args['orderby'] ?? 'title' )
			? ' ORDER BY i.date_modified DESC, i.id DESC'
			: ' ORDER BY i.title ASC, i.id ASC';
		$sql = 'SELECT ' . self::queue_columns() . ' ' . $queue['from'] . $order;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- The statement is built from fixed fragments with typed placeholders.
		$rows = $db->get_results( $db->prepare( $sql . ' LIMIT %d OFFSET %d', array_merge( $queue['args'], array( $limit, $offset ) ) ), ARRAY_A );
		if ( ! is_array( $rows ) || '' !== (string) ( $db->last_error ?? '' ) ) {
			return new WP_Error( 'review_unavailable', __( 'The translations could not be read.', 'free-library' ), array( 'status' => 503 ) );
		}
		$joined_rows = array();
		$ids = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$joined = self::joined_parts( $row );
			$joined_rows[] = $joined;
			$ids[] = (int) $joined['item']['id'];
		}
		$within_map = self::within_for_items( $ids );
		$out = array();
		foreach ( $joined_rows as $joined ) {
			$kind = Free_Library_Translation_Review_Provider::kind_of_item( $joined['item'] );
			if ( null === $kind ) {
				continue;
			}
			if ( 'all' !== $kind_scope && $kind !== $kind_scope ) {
				continue;
			}
			$within = 'course_item' === $kind ? array() : ( $within_map[ (int) $joined['item']['id'] ] ?? array() );
			if ( ! self::joined_visible( $joined, $access, $db_tag, $within ) ) {
				continue;
			}
			$joined['kind'] = $kind;
			$joined['within'] = $within;
			$out[] = $joined;
		}
		return $out;
	}

	/**
	 * How many rows one queue scope matches, by the same SQL conditions.
	 * @param array<string,mixed> $access
	 * @param array<string,mixed> $args
	 * @return int|WP_Error Row count or an unavailable read.
	 */
	private static function queue_count( string $language, array $access, array $args, string $kind_scope ) {
		$db = Free_Library_Translation_Review_Provider::db();
		$queue = self::queue_from( Free_Library_Translation_Review_Provider::db_tag( $language ), $access, $args, $kind_scope );
		if ( is_wp_error( $queue ) ) {
			return $queue;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- The statement is built from fixed fragments with typed placeholders.
		$row = $db->get_row( $db->prepare( 'SELECT COUNT(*) AS total ' . $queue['from'], $queue['args'] ), ARRAY_A );
		if ( ! is_array( $row ) || '' !== (string) ( $db->last_error ?? '' ) ) {
			return new WP_Error( 'review_unavailable', __( 'The translations could not be read.', 'free-library' ), array( 'status' => 503 ) );
		}
		return (int) ( $row['total'] ?? 0 );
	}

	/**
	 * The summary counts of one kind in one language, in one aggregate query.
	 * @param array<string,mixed> $access
	 * @return array{total:int,counts:array<string,int>}|WP_Error
	 */
	private static function summary_counts( string $language, array $access, string $kind ) {
		$db = Free_Library_Translation_Review_Provider::db();
		$db_tag = Free_Library_Translation_Review_Provider::db_tag( $language );
		$queue = self::queue_from( $db_tag, $access, array(), $kind );
		if ( is_wp_error( $queue ) ) {
			return $queue;
		}
		$sum = static fn( string $name ): string => 'SUM(CASE WHEN ' . self::condition( $name ) . ' THEN 1 ELSE 0 END) AS ' . $name;
		// The suggestions placeholders precede the queue's in the statement
		// only in the sense that the SELECT list precedes the FROM.
		$sql = 'SELECT COUNT(*) AS total, '
			. implode( ', ', array_map( $sum, array( 'missing', 'to_review', 'reviewed', 'source_changed', 'has_draft', 'submitted' ) ) )
			. ", SUM(CASE WHEN EXISTS (SELECT 1 FROM %i sg WHERE sg.item_id = i.id AND sg.language_code = %s AND sg.state = 'open') THEN 1 ELSE 0 END) AS suggestions "
			. $queue['from'];
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- The statement is built from fixed fragments with typed placeholders.
		$row = $db->get_row( $db->prepare( $sql, array_merge( array( Free_Library_Translation_Review_Suggestions::suggestions_table(), $db_tag ), $queue['args'] ) ), ARRAY_A );
		if ( ! is_array( $row ) || '' !== (string) ( $db->last_error ?? '' ) ) {
			return new WP_Error( 'review_unavailable', __( 'The translations could not be read.', 'free-library' ), array( 'status' => 503 ) );
		}
		return array(
			'total'  => (int) ( $row['total'] ?? 0 ),
			'counts' => array(
				'missing'        => (int) ( $row['missing'] ?? 0 ),
				'to_review'      => (int) ( $row['to_review'] ?? 0 ),
				'reviewed'       => (int) ( $row['reviewed'] ?? 0 ),
				'source_changed' => (int) ( $row['source_changed'] ?? 0 ),
				'has_draft'      => (int) ( $row['has_draft'] ?? 0 ),
				'submitted'      => (int) ( $row['submitted'] ?? 0 ),
				'suggestions'    => (int) ( $row['suggestions'] ?? 0 ),
			),
		);
	}

	/** A kind's label for people. */
	private static function kind_label( string $kind ): string {
		return __( Free_Library_Translation_Review_Provider::KINDS[ $kind ]['label'], 'free-library' );
	}

	/**
	 * Parse the queue's arguments (review-v1.md section 7.2).
	 * @param WP_REST_Request $request
	 * @return array<string,mixed>|WP_Error
	 */
	private static function queue_args( $request ) {
		$args = array();
		$invalid = array();
		Free_Library_Translation_Review_Provider::load_helper();
		$filter = Free_Library_Translation_Review_Provider::param( $request, 'filter' );
		if ( null !== $filter ) {
			$filters = class_exists( 'IARF_Translation_Review_V1', false ) ? (array) IARF_Translation_Review_V1::FILTERS : array();
			if ( is_string( $filter ) && in_array( $filter, $filters, true ) ) {
				$args['filter'] = $filter;
			} else {
				$invalid[] = 'filter';
			}
		}
		$kind = Free_Library_Translation_Review_Provider::param( $request, 'kind' );
		if ( null !== $kind ) {
			if ( is_string( $kind ) && isset( Free_Library_Translation_Review_Provider::KINDS[ $kind ] ) ) {
				$args['kind'] = $kind;
			} else {
				$invalid[] = 'kind';
			}
		}
		$search = Free_Library_Translation_Review_Provider::param( $request, 'search' );
		if ( null !== $search ) {
			if ( is_string( $search ) && ( ! function_exists( 'mb_strlen' ) || mb_strlen( $search ) <= 100 ) ) {
				$args['search'] = $search;
			} else {
				$invalid[] = 'search';
			}
		}
		$within = Free_Library_Translation_Review_Provider::param( $request, 'within' );
		if ( null !== $within && '' !== $within ) {
			$collection_id = 0;
			if ( is_string( $within ) && 1 === preg_match( '/^collection\.([1-9][0-9]*)$/D', $within, $match ) ) {
				$collection_id = (int) $match[1];
			}
			if ( $collection_id > 0 && isset( self::qualifying_collections()[ $collection_id ] ) ) {
				$args['within_collection'] = $collection_id;
			} else {
				$invalid[] = 'within';
			}
		}
		$refs = Free_Library_Translation_Review_Provider::param( $request, 'refs' );
		if ( null !== $refs && '' !== $refs ) {
			$list = is_array( $refs ) ? $refs : explode( ',', (string) $refs );
			$bad = array() === $list || count( $list ) > 100;
			foreach ( $list as $ref ) {
				$bad = $bad || ! is_string( $ref ) || ! IARF_Translation_Review_V1::valid_ref( $ref );
			}
			if ( $bad ) {
				$invalid[] = 'refs';
			} else {
				$args['refs'] = array_values( array_unique( $list ) );
			}
		}
		$orderby = Free_Library_Translation_Review_Provider::param( $request, 'orderby' );
		if ( null !== $orderby ) {
			if ( is_string( $orderby ) && in_array( $orderby, array( 'title', 'updated' ), true ) ) {
				$args['orderby'] = $orderby;
			} else {
				$invalid[] = 'orderby';
			}
		}
		foreach ( array( 'page' => array( 1, PHP_INT_MAX ), 'per_page' => array( 1, 50 ) ) as $name => $range ) {
			$value = Free_Library_Translation_Review_Provider::param( $request, $name );
			if ( null === $value ) {
				continue;
			}
			if ( ( is_int( $value ) || ( is_string( $value ) && 1 === preg_match( '/^[0-9]{1,9}$/D', $value ) ) ) && (int) $value >= $range[0] && (int) $value <= $range[1] ) {
				$args[ $name ] = (int) $value;
			} else {
				$invalid[] = $name;
			}
		}
		return array() === $invalid ? $args : Free_Library_Translation_Review_Provider::invalid( $invalid );
	}

	/**
	 * Item rows for one confirmed page of joined rows.
	 * @param list<array<string,mixed>> $joined_rows
	 * @return list<array<string,mixed>>|WP_Error
	 */
	private static function item_rows( array $joined_rows, string $language ) {
		$users = array();
		$facts_by_index = array();
		$ids = array();
		$item_ids = array();
		foreach ( $joined_rows as $index => $joined ) {
			$facts = self::facts( $joined['item'], $joined['loc'], $joined['version'] );
			$facts_by_index[ $index ] = $facts;
			$item_ids[] = (int) $joined['item']['id'];
			$ids[] = $facts['published_by'];
			$ids[] = $facts['reviewed_by_id'];
			$check = is_string( $facts['check'] ) ? json_decode( $facts['check'], true ) : null;
			if ( is_array( $check ) ) {
				$ids[] = is_array( $check['by'] ?? null ) ? ( $check['by']['id'] ?? null ) : ( $check['by'] ?? null );
			}
		}
		$users = Free_Library_Translation_Review_Provider::user_names( $ids );
		$counts = Free_Library_Translation_Review_Suggestions::suggestion_counts( $item_ids, Free_Library_Translation_Review_Provider::db_tag( $language ) );
		if ( is_wp_error( $counts ) ) {
			return $counts;
		}
		// One batched equivalents read for the page instead of one per row.
		$equivalents = class_exists( 'Free_Library_Public_Equivalents', false )
			? (array) Free_Library_Public_Equivalents::for_items( $item_ids )
			: array();
		$out = array();
		foreach ( $joined_rows as $index => $joined ) {
			$facts_by_index[ $index ]['suggestion_count'] = $counts[ (int) $joined['item']['id'] ] ?? 0;
			$out[] = self::describe( $joined['item'], $joined['kind'], $language, $facts_by_index[ $index ], $joined['within'], $users, $equivalents[ (int) $joined['item']['id'] ] ?? null );
		}
		return $out;
	}

	/**
	 * The queue rows of one scope, paging across kinds in declaration order.
	 *
	 * @param array<string,mixed> $args Queue arguments.
	 * @return array{total:int,rows:list<array<string,mixed>>}|WP_Error
	 * @param array<string,mixed> $access
	 */
	private static function query_items( string $language, array $access, array $args ) {
		$kinds = isset( $args['kind'] ) && isset( Free_Library_Translation_Review_Provider::KINDS[ $args['kind'] ] ) ? array( (string) $args['kind'] ) : array_keys( Free_Library_Translation_Review_Provider::KINDS );
		if ( isset( $args['refs'] ) && is_array( $args['refs'] ) ) {
			$wanted = array_values( array_unique( array_map( 'strval', $args['refs'] ) ) );
			$joined = array();
			// The page reader takes a hundred rows at a time; the callable accepts more.
			foreach ( array_chunk( $wanted, 100 ) as $chunk ) {
				$chunk_rows = self::queue_page( $language, $access, array_merge( $args, array( 'refs' => $chunk ) ), 'all', 0, 100 );
				if ( is_wp_error( $chunk_rows ) ) {
					return $chunk_rows;
				}
				$joined = array_merge( $joined, $chunk_rows );
			}
			$by_ref = array();
			foreach ( $joined as $joined_row ) {
				if ( in_array( (string) $joined_row['kind'], $kinds, true ) ) {
					$by_ref[ Free_Library_Translation_Review_Provider::ref_of( $joined_row['kind'], (int) $joined_row['item']['id'] ) ] = $joined_row;
				}
			}
			$ordered = array();
			foreach ( $wanted as $ref ) {
				if ( isset( $by_ref[ (string) $ref ] ) ) {
					$ordered[] = $by_ref[ (string) $ref ];
				}
			}
			return array(
				'total' => count( $ordered ),
				'rows'  => array_slice( $ordered, 0, 200 ),
			);
		}
		$page = max( 1, (int) ( $args['page'] ?? 1 ) );
		$limit = max( 1, (int) ( $args['per_page'] ?? 25 ) );
		$totals = array();
		foreach ( $kinds as $kind ) {
			$counted = self::queue_count( $language, $access, $args, $kind );
			if ( is_wp_error( $counted ) ) {
				return $counted;
			}
			$totals[ $kind ] = $counted;
		}
		$total = array_sum( $totals );
		$offset = ( $page - 1 ) * $limit;
		$rows = array();
		foreach ( $kinds as $kind ) {
			$count = $totals[ $kind ];
			if ( $offset >= $count ) {
				$offset -= $count;
				continue;
			}
			$take = min( $limit - count( $rows ), $count - $offset );
			if ( $take < 1 ) {
				break;
			}
			$page_rows = self::queue_page( $language, $access, $args, $kind, $offset, $take );
			if ( is_wp_error( $page_rows ) ) {
				return $page_rows;
			}
			$rows = array_merge( $rows, $page_rows );
			$offset = 0;
			if ( count( $rows ) >= $limit ) {
				break;
			}
		}
		return array(
			'total' => $total,
			'rows'  => $rows,
		);
	}

	/**
	 * `GET translation-review/items` (review-v1.md section 7.2).
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public static function route_items( $request ) {
		$reader = Free_Library_Translation_Review_Provider::reader_of( Free_Library_Translation_Review_Provider::param( $request, 'language' ) );
		if ( is_wp_error( $reader ) ) {
			return $reader;
		}
		list( $language, $access ) = $reader;
		$args = self::queue_args( $request );
		if ( is_wp_error( $args ) ) {
			return $args;
		}
		$found = self::query_items( $language, $access, $args );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		$item_rows = self::item_rows( $found['rows'], $language );
		if ( is_wp_error( $item_rows ) ) {
			return $item_rows;
		}
		return rest_ensure_response(
			array(
				'contract' => Free_Library_Translation_Review_Provider::VERSION,
				'owner'    => Free_Library_Translation_Review_Provider::OWNER,
				'language' => $language,
				'page'     => isset( $args['refs'] ) ? 1 : (int) ( $args['page'] ?? 1 ),
				'per_page' => (int) ( $args['per_page'] ?? 25 ),
				'total'    => $found['total'],
				'items'    => $item_rows,
			)
		);
	}

	/**
	 * The provider's `rows` callable (review-v1.md section 6).
	 * @param list<string> $refs
	 * @return array<string,array<string,mixed>>|WP_Error Rows by ref, or an unavailable read.
	 */
	public static function rows( string $language, array $refs, int $user_id ) {
		Free_Library_Translation_Review_Provider::load_helper();
		if ( ! class_exists( 'IARF_Translation_Review_V1', false ) || ! Free_Library_Translation_Review_Provider::ready() ) {
			return array();
		}
		$tag = IARF_Translation_Review_V1::normalize_language( $language );
		if ( null === $tag ) {
			return array();
		}
		$access = Free_Library_Translation_Review_Access::access( $user_id, $tag );
		if ( null === $access ) {
			return array();
		}
		$valid = array();
		foreach ( array_slice( $refs, 0, 200 ) as $ref ) {
			if ( null !== Free_Library_Translation_Review_Provider::parse_ref( $ref ) ) {
				$valid[] = $ref;
			}
		}
		if ( array() === $valid ) {
			return array();
		}
		$found = self::query_items( $tag, $access, array( 'refs' => array_values( array_unique( $valid ) ) ) );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		$rows = self::item_rows( $found['rows'], $tag );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$out = array();
		foreach ( $rows as $row ) {
			$out[ $row['ref'] ] = $row;
		}
		return $out;
	}

	/**
	 * The next item in the same filter and kind, by English title.
	 *
	 * @param array<string,mixed> $access Access.
	 * @return array{ref:string,title:string}|null
	 */
	public static function next_item( string $language, array $access, string $filter, string $kind, string $title, int $current_id ): ?array {
		$scope = isset( Free_Library_Translation_Review_Provider::KINDS[ $kind ] ) ? $kind : 'item';
		$db = Free_Library_Translation_Review_Provider::db();
		$queue = self::queue_from( Free_Library_Translation_Review_Provider::db_tag( $language ), $access, array( 'filter' => $filter ), $scope );
		if ( is_wp_error( $queue ) ) {
			return null;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- The statement is built from fixed fragments with typed placeholders.
		$rows = $db->get_results(
			$db->prepare(
				'SELECT ' . self::queue_columns() . ' ' . $queue['from']
				. ' AND ( i.title > %s OR ( i.title = %s AND i.id > %d ) ) ORDER BY i.title ASC, i.id ASC LIMIT %d',
				array_merge( $queue['args'], array( $title, $title, $current_id, 5 ) )
			),
			ARRAY_A
		);
		if ( ! is_array( $rows ) ) {
			return null;
		}
		$ids = array();
		$joined_rows = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$joined = self::joined_parts( $row );
			$joined_rows[] = $joined;
			$ids[] = (int) $joined['item']['id'];
		}
		$within_map = self::within_for_items( $ids );
		foreach ( $joined_rows as $joined ) {
			$next_kind = Free_Library_Translation_Review_Provider::kind_of_item( $joined['item'] );
			if ( null === $next_kind || $next_kind !== $scope ) {
				continue;
			}
			$within = 'course_item' === $next_kind ? array() : ( $within_map[ (int) $joined['item']['id'] ] ?? array() );
			if ( ! self::joined_visible( $joined, $access, Free_Library_Translation_Review_Provider::db_tag( $language ), $within ) ) {
				continue;
			}
			return array(
				'ref'   => Free_Library_Translation_Review_Provider::ref_of( $next_kind, (int) $joined['item']['id'] ),
				'title' => (string) ( $joined['item']['title'] ?? '' ),
			);
		}
		return null;
	}
}

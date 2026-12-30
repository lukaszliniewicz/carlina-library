<?php
/**
 * Search of published contents entries (ADR-0203).
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Entries that answer a question, each with the item it stands in. The index
 * only finds them: who may see what is the catalogue's decision, and what is
 * shown is read from the published list.
 */
final class Free_Library_Contents_Search {
	// Items with a match that one question looks at.
	const ITEM_LIMIT   = 2000;
	const MAX_PER_PAGE = 50;
	// The filters of the catalogue that say something about the item.
	const FILTERS = array( 'content_category', 'type', 'available_in', 'is_recommendation', 'whose' );

	/**
	 * One page of the entries that answer.
	 *
	 * @param array<array-key,mixed> $params Arguments as the route receives them.
	 * @return array{entries:list<array<string,mixed>>,total:int,page:int,pages:int,complete:bool}|WP_Error
	 */
	public function find( array $params ): array|WP_Error {
		$question = $this->question( $params );
		if ( is_wp_error( $question ) ) {
			return $question;
		}
		$page     = max( 1, (int) ( $params['page'] ?? 1 ) );
		$per_page = max( 1, min( self::MAX_PER_PAGE, (int) ( $params['per_page'] ?? 10 ) ) );
		$answer   = array(
			'entries'  => array(),
			'total'    => 0,
			'page'     => $page,
			'pages'    => 0,
			'complete' => true,
		);
		// Entries have no description, so a question about descriptions has no answer here.
		if ( 'description' === $question['search_in'] ) {
			return $answer;
		}
		try {
			$match = $this->condition( $question );
			$found = $this->locate( $match, $question['filters'] );
			if ( is_wp_error( $found ) ) {
				return $found;
			}
			$answer['complete'] = $found['complete'];
			if ( array() === $found['versions'] ) {
				return $answer;
			}
			$total = $this->rows( $match, $found['versions'], 'SELECT COUNT(*) AS total' );
			if ( is_wp_error( $total ) ) {
				return $total;
			}
			$answer['total'] = (int) ( $total[0]->total ?? 0 );
			$answer['pages'] = (int) ceil( $answer['total'] / $per_page );
			$order           = $this->order( $question );
			$rows            = $this->rows(
				$match,
				$found['versions'],
				'SELECT e.version_id, e.toc_entry_id, e.content_hash, v.item_id',
				$order['sql'] . ' LIMIT %d OFFSET %d',
				array_merge( $order['values'], array( $per_page, min( $page - 1, intdiv( PHP_INT_MAX, $per_page ) - 1 ) * $per_page ) )
			);
			if ( is_wp_error( $rows ) ) {
				return $rows;
			}
			$entries = $this->present( $rows, $found['items'], (string) ( $params['lang'] ?? '' ) );
			if ( is_wp_error( $entries ) ) {
				return $entries;
			}
			$answer['entries'] = ( new Free_Library_Contributions() )->beside( $entries, (string) ( $params['lang'] ?? '' ) );
			return $answer;
		} catch ( Throwable $error ) {
			return $this->unavailable();
		}
	}

	/**
	 * Whether the present reader would be shown an entry that names this person.
	 *
	 * @param int $author_id Person.
	 * @return bool|WP_Error
	 */
	public function has_entries_by( int $author_id ): bool|WP_Error {
		if ( $author_id < 1 ) {
			return false;
		}
		try {
			$question = $this->question( array( 'author_id' => $author_id ) );
			if ( is_wp_error( $question ) ) {
				return $question;
			}
			$match = $this->condition( $question );
			$found = $this->locate( $match, $question['filters'] );
			if ( is_wp_error( $found ) ) {
				return $found;
			}
			if ( array() === $found['versions'] ) {
				return false;
			}
			$rows = $this->rows( $match, $found['versions'], 'SELECT e.version_id', ' LIMIT 1' );
			return is_wp_error( $rows ) ? $rows : array() !== $rows;
		} catch ( Throwable $error ) {
			return $this->unavailable();
		}
	}

	/**
	 * Of the named entries, those that the present reader could find by
	 * searching, oldest first and the undated last. Who may see what is decided
	 * exactly as for a search.
	 *
	 * @param list<array{0:int,1:string}> $pairs    Version and entry ID.
	 * @param string                      $language Language asked for the titles of items.
	 * @return list<array<string,mixed>>|WP_Error
	 */
	public function printings( array $pairs, string $language ): array|WP_Error {
		global $wpdb;
		if ( array() === $pairs ) {
			return array();
		}
		try {
			$match = array(
				'sql'    => '(' . implode( ' OR ', array_fill( 0, count( $pairs ), '(e.version_id = %d AND e.toc_entry_id = %s)' ) ) . ')',
				'values' => array_merge( ...$pairs ),
			);
			$found = $this->locate( $match, array() );
			if ( is_wp_error( $found ) ) {
				return $found;
			}
			if ( array() === $found['versions'] ) {
				return array();
			}
			$order = $this->order( array( 'words' => array() ) );
			$rows  = $this->rows( $match, $found['versions'], 'SELECT e.version_id, e.toc_entry_id, e.content_hash, v.item_id', $order['sql'], $order['values'] );
			if ( is_wp_error( $rows ) || array() === $rows ) {
				return $rows;
			}
			$published = $this->published( $rows );
			if ( is_wp_error( $published ) ) {
				return $published;
			}
			$item_ids = array_values( array_unique( array_map( static fn( $row ) => (int) $row->item_id, $rows ) ) );
			$localise = $this->localiser( $item_ids, $language );
			if ( is_wp_error( $localise ) ) {
				return $localise;
			}
			// Whole item rows, to decide about reading, and the larger works of
			// parts: one query for all of each.
			$whole = $this->item_rows( $item_ids );
			if ( is_wp_error( $whole ) ) {
				return $whole;
			}
			$parents = $this->item_rows( array_values( array_unique( array_filter( array_map( static fn( $item ) => (int) $item->parent_id, $whole ) ) ) ) );
			if ( is_wp_error( $parents ) ) {
				return $parents;
			}
			$items = array();
			foreach ( $whole as $item_id => $item ) {
				$items[ $item_id ] = array(
					'row'      => $item,
					'parent'   => $this->parent_link( $parents[ (int) $item->parent_id ] ?? null ),
					'readable' => ! empty( Free_Library_Policy_Service::decide_item_content_read( $item, '' )['allowed'] ),
				);
			}

			$printings = array();
			foreach ( $rows as $row ) {
				$item_id    = (int) $row->item_id;
				$version_id = (int) $row->version_id;
				$entry      = $published[ $version_id ][ (string) $row->content_hash ][ $row->toc_entry_id ] ?? null;
				if ( null === $entry || ! isset( $items[ $item_id ], $found['items'][ $item_id ] ) ) {
					continue;
				}
				$item   = $items[ $item_id ]['row'];
				$titled = $this->titled( $found['items'][ $item_id ], $localise );
				if ( is_wp_error( $titled ) ) {
					return $titled;
				}
				$printing = array(
					'version_id' => $version_id,
					'id'         => $entry['id'],
					'label'      => $entry['label'],
					'page'       => (int) ( $entry['target']['page'] ?? 0 ),
					'page_label' => (string) ( $entry['target']['page_label'] ?? '' ),
				);
				if ( $items[ $item_id ]['readable'] && ! empty( $entry['target'] ) ) {
					$printing['reader_path'] = '/reader/' . $version_id . '?toc=' . rawurlencode( $entry['id'] );
				}
				$printing['item'] = $this->link( $item_id, $titled, (string) $item->slug )
					+ array(
						'date_display'  => free_library_public_fallback_plain( (string) $item->date_display ),
						'language_code' => (string) $item->language_code,
						'parent'        => $items[ $item_id ]['parent'],
					);
				$printings[] = $printing;
			}
			return $printings;
		} catch ( Throwable $error ) {
			return $this->unavailable();
		}
	}

	/**
	 * Read and check what is asked.
	 *
	 * @param array<array-key,mixed> $params Arguments.
	 * @return array{words:list<string>,excluded:list<string>,rank:string,search_in:string,author_ids:list<int>,filters:array<string,mixed>}|WP_Error
	 */
	private function question( array $params ): array|WP_Error {
		$search = $params['search'] ?? '';
		$parsed = Free_Library_Search_Query::parse( $search );
		if ( is_wp_error( $parsed ) ) {
			return $parsed;
		}
		$search_in = $params['search_in'] ?? 'all';
		if ( ! is_string( $search_in ) || ! in_array( $search_in, array( 'all', 'title', 'description', 'author' ), true ) ) {
			return new WP_Error( 'search_invalid_field', __( 'The selected search fields are invalid.', 'free-library' ), array( 'status' => 400 ) );
		}
		$words = array_merge( $parsed['search_terms'], $parsed['search_exact'] );
		// One person, or any of those chosen in the catalogue.
		$author_ids = array_values( array_unique( array_filter( array_map( 'absint', (array) ( $params['bibliographic_author_ids'] ?? $params['author_id'] ?? array() ) ) ) ) );
		if ( array() === $words && array() === $author_ids ) {
			return new WP_Error( 'toc_entries_no_question', __( 'Give words to search for, or a person.', 'free-library' ), array( 'status' => 400 ) );
		}
		return array(
			'words'      => $words,
			'excluded'   => $parsed['search_exclude'],
			'rank'       => $parsed['search_rank_term'],
			'search_in'  => $search_in,
			'author_ids' => $author_ids,
			'filters'    => array_intersect_key( $params, array_flip( self::FILTERS ) ),
		);
	}

	/**
	 * The items with a matching entry, and of each the version whose list counts.
	 *
	 * @param array{sql:string,values:list<mixed>} $match   What an entry has to fulfil.
	 * @param array<string,mixed>                  $filters Filters of the catalogue.
	 * @return array{versions:list<int>,items:array<int,object>,complete:bool}|WP_Error
	 */
	private function locate( array $match, array $filters ): array|WP_Error {
		global $wpdb;
		$offered = Free_Library_Version_Withdrawal::sql_offered_predicate( 'v' );
		$tables  = $this->tables();
		$items   = ( new Free_Library_Item_Read_Service() )->get_items_with_entries(
			$filters,
			"EXISTS (SELECT 1 FROM {$tables['versions']} v
				INNER JOIN {$tables['tocs']} t ON t.version_id = v.id
				INNER JOIN {$tables['entries']} e ON e.version_id = v.id AND e.content_hash = t.published_content_hash
				WHERE v.item_id = i.id AND v.readiness_status = 'ready' AND {$offered} AND {$match['sql']})",
			$match['values'],
			self::ITEM_LIMIT
		);
		if ( is_wp_error( $items ) ) {
			return $this->unavailable();
		}
		$found = array(
			'versions' => array(),
			'items'    => array(),
			'complete' => $items['complete'],
		);
		foreach ( $items['rows'] as $item ) {
			$found['items'][ (int) $item->id ] = $item;
		}
		if ( array() === $found['items'] ) {
			return $found;
		}

		// The index holds one list of an item. Just after a change it may be the
		// former one or a second one, so the choice is made again here, among all
		// lists: one that has no rows yet has no entries to show either.
		$ids = implode( ',', array_fill( 0, count( $found['items'] ), '%d' ) );
		$sql = 'SELECT v.id, v.item_id, v.source_type, v.source_value, v.source_hash, v.is_encrypted, v.file_type, v.original_filename,
				v.language_code, v.is_primary, v.readiness_status, t.published_source_fingerprint, t.published_content_hash, ' . free_library_toc_superseded_sql( 'v' ) . " AS superseded_by
			FROM {$tables['versions']} v INNER JOIN {$tables['tocs']} t ON t.version_id = v.id
			WHERE v.item_id IN ({$ids}) AND v.readiness_status = 'ready' AND {$offered}
				AND t.published_json IS NOT NULL AND TRIM(t.published_json) NOT IN ('', '[]')";
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Fixed clauses and typed placeholders over the plugin's own tables.
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, array_keys( $found['items'] ) ), ARRAY_A );
		if ( ! is_array( $rows ) || '' !== (string) $wpdb->last_error ) {
			return $this->unavailable();
		}
		$stored     = get_option( Free_Library_Contents_Index::UNREADABLE, array() );
		$unreadable = is_array( $stored ) ? $stored : array();
		$by_item    = array();
		foreach ( $rows as $row ) {
			if ( ( $unreadable[ (int) $row['id'] ] ?? null ) === $row['published_content_hash'] ) {
				continue;
			}
			$by_item[ (int) $row['item_id'] ][] = $row;
		}
		foreach ( $by_item as $item_id => $versions ) {
			$shown = free_library_first_fitting_toc_version( $versions, (string) $found['items'][ $item_id ]->language_code );
			if ( null !== $shown ) {
				$found['versions'][] = (int) $shown['id'];
			}
		}
		return $found;
	}

	/**
	 * What an entry `e` of item `i` has to fulfil.
	 *
	 * @param array<string,mixed> $question Checked question.
	 * @return array{sql:string,values:list<mixed>}
	 */
	private function condition( array $question ): array {
		global $wpdb;
		$links   = (string) Free_Library_Database::instance()->get_table_name( 'version_toc_authors' );
		$authors = (string) Free_Library_Database::instance()->get_table_name( 'authors' );
		$aliases = (string) Free_Library_Database::instance()->get_table_name( 'author_aliases' );
		$link    = "SELECT 1 FROM {$links} r INNER JOIN {$authors} a ON a.id = r.author_id
			WHERE r.version_id = e.version_id AND r.toc_entry_id = e.toc_entry_id AND r.entry_state = 'published'";
		$person  = "EXISTS ({$link} AND (a.name LIKE %s OR EXISTS (SELECT 1 FROM {$aliases} al WHERE al.author_id = a.id AND al.alias_name LIKE %s)))";

		// Where a word may match the entry itself, and where else it may match.
		$own   = array(
			'all'    => array( array( 'e.label LIKE %s', 1 ), array( 'e.names LIKE %s', 1 ), array( $person, 2 ) ),
			'title'  => array( array( 'e.label LIKE %s', 1 ) ),
			'author' => array( array( 'e.names LIKE %s', 1 ), array( $person, 2 ) ),
		)[ $question['search_in'] ];
		$whole = 'author' === $question['search_in'] ? array() : array( array( 'i.title LIKE %s', 1 ) );
		if ( 'all' === $question['search_in'] ) {
			$whole[] = array( "COALESCE(i.date_display, '') LIKE %s", 1 );
		}

		$any    = static function ( array $places, string $word ) use ( $wpdb ): array {
			$like = '%' . $wpdb->esc_like( $word ) . '%';
			return array(
				'sql'    => '(' . implode( ' OR ', array_column( $places, 0 ) ) . ')',
				'values' => array_fill( 0, array_sum( array_column( $places, 1 ) ), $like ),
			);
		};
		$where  = array();
		$values = array();
		foreach ( $question['words'] as $word ) {
			$part    = $any( array_merge( $own, $whole ), $word );
			$where[] = $part['sql'];
			array_push( $values, ...$part['values'] );
		}
		// A name and a year find a paper in that year's volume, a year alone does not find them all.
		if ( $whole && $question['words'] ) {
			$some = array();
			foreach ( $question['words'] as $word ) {
				$part   = $any( $own, $word );
				$some[] = $part['sql'];
				array_push( $values, ...$part['values'] );
			}
			$where[] = '(' . implode( ' OR ', $some ) . ')';
		}
		foreach ( $question['excluded'] as $word ) {
			$part    = $any( array_merge( $own, $whole ), $word );
			$where[] = 'NOT ' . $part['sql'];
			array_push( $values, ...$part['values'] );
		}
		if ( array() !== $question['author_ids'] ) {
			$places  = implode( ', ', array_fill( 0, count( $question['author_ids'] ), '%d' ) );
			$where[] = "EXISTS ({$link} AND r.author_id IN ({$places}))";
			array_push( $values, ...$question['author_ids'] );
		}
		return array(
			'sql'    => implode( ' AND ', $where ),
			'values' => $values,
		);
	}

	/**
	 * Select from the matching entries of the chosen versions.
	 *
	 * @param array{sql:string,values:list<mixed>} $match What an entry has to fulfil.
	 * @param list<int>           $versions    Chosen versions.
	 * @param string              $select      SELECT clause, fixed in the code.
	 * @param string              $tail        Order and limit, fixed in the code.
	 * @param list<mixed>         $tail_values Values for the tail.
	 * @return list<object>|WP_Error
	 */
	private function rows( array $match, array $versions, string $select, string $tail = '', array $tail_values = array() ): array|WP_Error {
		global $wpdb;
		$tables = $this->tables();
		$sql    = "{$select} FROM {$tables['entries']} e
			INNER JOIN {$tables['tocs']} t ON t.version_id = e.version_id AND t.published_content_hash = e.content_hash
			INNER JOIN {$tables['versions']} v ON v.id = e.version_id
			INNER JOIN {$tables['items']} i ON i.id = v.item_id
			WHERE e.version_id IN (" . implode( ',', array_fill( 0, count( $versions ), '%d' ) ) . ") AND {$match['sql']}{$tail}";
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Fixed clauses and typed placeholders over the plugin's own tables.
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, array_merge( $versions, $match['values'], $tail_values ) ) );
		return is_array( $rows ) && '' === (string) $wpdb->last_error ? $rows : $this->unavailable();
	}

	/**
	 * With words, the best title first and then the newest. A person's entries
	 * alone read as a list of works, oldest first. Undated items come last.
	 *
	 * @param array<string,mixed> $question Checked question.
	 * @return array{sql:string,values:list<string>}
	 */
	private function order( array $question ): array {
		global $wpdb;
		// A printed date is read only where it begins with a year: "Spring 1990" has no place in the order.
		$date   = "COALESCE(NULLIF(NULLIF(CAST(i.date_start AS CHAR), ''), '0000-00-00 00:00:00'), CASE WHEN i.date_display REGEXP '^[0-9]{4}' THEN i.date_display END)";
		$undate = "CASE WHEN {$date} IS NULL THEN 1 ELSE 0 END";
		if ( ! $question['words'] ) {
			return array(
				'sql'    => " ORDER BY {$undate}, {$date}, i.id, e.position",
				'values' => array(),
			);
		}
		$rank = $wpdb->esc_like( $question['rank'] );
		return array(
			'sql'    => " ORDER BY CASE WHEN LOWER(e.label) = LOWER(%s) THEN 0 WHEN e.label LIKE %s THEN 1 WHEN e.label LIKE %s THEN 2 ELSE 3 END,
				{$undate}, {$date} DESC, i.id, e.position",
			'values' => array( $question['rank'], $rank . '%', '%' . $rank . '%' ),
		);
	}

	/**
	 * Turn the rows of a page into entries, read from the published lists.
	 *
	 * @param list<object>      $rows     Rows of the page.
	 * @param array<int,object> $items    Item rows by ID.
	 * @param string            $language Language asked for the titles of items.
	 * @return list<array<string,mixed>>|WP_Error A row whose list does not verify is dropped.
	 */
	private function present( array $rows, array $items, string $language ): array|WP_Error {
		global $wpdb;
		if ( ! $rows ) {
			return array();
		}
		$published = $this->published( $rows );
		if ( is_wp_error( $published ) ) {
			return $published;
		}
		$tocs = new Free_Library_Version_TOC_Service();

		$localise = $this->localiser( array_map( static fn( $row ) => (int) $row->item_id, $rows ), $language );
		if ( is_wp_error( $localise ) ) {
			return $localise;
		}
		$seen    = array();
		$entries = array();
		foreach ( $rows as $row ) {
			$item_id    = (int) $row->item_id;
			$version_id = (int) $row->version_id;
			// A list published again since the search may say something else under the same ID.
			$entry = $published[ $version_id ][ (string) $row->content_hash ][ $row->toc_entry_id ] ?? null;
			if ( null === $entry ) {
				continue;
			}
			if ( ! isset( $seen[ $item_id ] ) ) {
				$seen[ $item_id ] = $this->item( $tocs, $items[ $item_id ], $localise );
				if ( is_wp_error( $seen[ $item_id ] ) ) {
					return $seen[ $item_id ];
				}
			}
			$resolved = $tocs->resolve_contributor_metadata( array( array_merge( $entry, array( 'children' => array() ) ) ) );
			$shown    = array(
				'id'           => $entry['id'],
				'version_id'   => $version_id,
				'label'        => $entry['label'],
				'page'         => (int) ( $entry['target']['page'] ?? 0 ),
				'page_label'   => (string) ( $entry['target']['page_label'] ?? '' ),
				'contributors' => $resolved[0]['contributors'],
			);
			if ( $seen[ $item_id ]['readable'] && ! empty( $entry['target'] ) ) {
				// As the contents of a version link into the reader.
				$shown['reader_path'] = '/reader/' . $version_id . '?toc=' . rawurlencode( $entry['id'] );
			}
			$shown['item'] = $seen[ $item_id ]['item'];
			$entries[]     = $shown;
		}
		return $entries;
	}

	/**
	 * The published entries of the versions of some rows, from lists that verify.
	 *
	 * @param list<object> $rows Rows with a version_id.
	 * @return array<int,array<string,array<string,array<string,mixed>>>>|WP_Error By version, hash and entry ID.
	 */
	private function published( array $rows ): array|WP_Error {
		global $wpdb;
		$tables   = $this->tables();
		$versions = array_values( array_unique( array_map( static fn( $row ) => (int) $row->version_id, $rows ) ) );
		$ids      = implode( ',', array_fill( 0, count( $versions ), '%d' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders -- A table of the plugin's own and one placeholder for each ID.
		$lists = $wpdb->get_results( $wpdb->prepare( "SELECT version_id, published_json, published_content_hash FROM {$tables['tocs']} WHERE version_id IN ({$ids})", $versions ) );
		if ( ! is_array( $lists ) || '' !== (string) $wpdb->last_error ) {
			return $this->unavailable();
		}
		$tocs      = new Free_Library_Version_TOC_Service();
		$published = array();
		foreach ( $lists as $list ) {
			$hash = (string) $list->published_content_hash;

			$published[ (int) $list->version_id ][ $hash ] = $this->by_id( $tocs->verify_stored_entries( (string) $list->published_json, $hash ) ?? array() );
		}
		return $published;
	}

	/**
	 * Every entry of a tree by its ID.
	 *
	 * @param array<int,array<string,mixed>> $entries Verified tree.
	 * @return array<string,array<string,mixed>>
	 */
	private function by_id( array $entries ): array {
		$by_id = array();
		foreach ( $entries as $entry ) {
			$by_id[ $entry['id'] ] = $entry;
			$by_id                += $this->by_id( $entry['children'] );
		}
		return $by_id;
	}

	/**
	 * The titles of items in the language asked for, as the list of items gives them.
	 *
	 * @param list<int> $item_ids Items of the page.
	 * @param string    $language Language asked for.
	 * @return Closure|WP_Error
	 */
	private function localiser( array $item_ids, string $language ): Closure|WP_Error {
		$batch = ( new Free_Library_Localization_Service() )->prepare_decoration_batch( array_values( array_unique( $item_ids ) ), $language );
		return is_wp_error( $batch ) ? $this->unavailable() : $batch['decorate'];
	}

	/**
	 * The item of an entry, and whether its file may be read.
	 *
	 * @param Free_Library_Version_TOC_Service $tocs     Reader of item rows.
	 * @param object                           $found    Item row of the catalogue query.
	 * @param Closure                          $localise Puts the title in the language asked for.
	 * @return array{item:array<string,mixed>,readable:bool}|WP_Error
	 */
	private function item( Free_Library_Version_TOC_Service $tocs, object $found, Closure $localise ): array|WP_Error {
		$item = $tocs->get_item_record( (int) $found->id );
		if ( ! is_object( $item ) || is_wp_error( $item ) ) {
			return $this->unavailable();
		}
		$title = $this->titled( $found, $localise );
		if ( is_wp_error( $title ) ) {
			return $title;
		}
		$parent = null;
		if ( (int) $found->parent_id > 0 ) {
			$whole = $tocs->get_item_record( (int) $found->parent_id );
			if ( is_wp_error( $whole ) ) {
				return $this->unavailable();
			}
			$parent = $this->parent_link( $whole );
		}
		return array(
			'item'     => $this->link( (int) $found->id, $title, (string) $found->slug )
				+ array(
					'date_display'  => free_library_public_fallback_plain( (string) $found->date_display ),
					'language_code' => (string) $found->language_code,
					'parent'        => $parent,
				),
			'readable' => ! empty( Free_Library_Policy_Service::decide_item_content_read( $item, '' )['allowed'] ),
		);
	}

	/**
	 * The title of an item in the language asked for.
	 *
	 * @param object  $found    Item row of the catalogue query.
	 * @param Closure $localise Puts the title in the language asked for.
	 * @return string|WP_Error
	 */
	private function titled( object $found, Closure $localise ): string|WP_Error {
		$titled = $localise(
			array(
				'id'            => (int) $found->id,
				'title'         => (string) $found->title,
				'description'   => '',
				'language_code' => (string) $found->language_code,
				'versions'      => array(),
			)
		);
		return is_wp_error( $titled ) ? $this->unavailable() : (string) $titled['title'];
	}

	/**
	 * Whole rows of items.
	 *
	 * @param list<int> $ids Items.
	 * @return array<int,object>|WP_Error By ID.
	 */
	private function item_rows( array $ids ): array|WP_Error {
		global $wpdb;
		if ( array() === $ids ) {
			return array();
		}
		$places = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders -- A table of the plugin's own and one placeholder for each ID.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$this->tables()['items']} WHERE id IN ({$places})", $ids ) );
		if ( ! is_array( $rows ) || '' !== (string) $wpdb->last_error ) {
			return $this->unavailable();
		}
		$items = array();
		foreach ( $rows as $row ) {
			$items[ (int) $row->id ] = $row;
		}
		return $items;
	}

	/**
	 * The larger work of a part, by the same rule as for the parent of an item in
	 * the list of items.
	 *
	 * @param object|null $whole Its row.
	 * @return array{id:int,title:string,slug:string,url:string}|null
	 */
	private function parent_link( ?object $whole ): ?array {
		if ( null === $whole || 'publish' !== (string) $whole->status || empty( Free_Library_Policy_Service::decide_item_metadata_view( $whole, '' )['allowed'] ) ) {
			return null;
		}
		return $this->link( (int) $whole->id, (string) $whole->title, (string) $whole->slug );
	}

	/**
	 * What names and links an item.
	 *
	 * @param int    $id    Item.
	 * @param string $title Stored title.
	 * @param string $slug  Slug.
	 * @return array{id:int,title:string,slug:string,url:string}
	 */
	private function link( int $id, string $title, string $slug ): array {
		return array(
			'id'    => $id,
			'title' => free_library_public_fallback_plain( $title ),
			'slug'  => $slug,
			'url'   => free_library_get_item_permalink( '' !== $slug ? $slug : $id ),
		);
	}

	/**
	 * The tables the queries join.
	 *
	 * @return array{items:string,versions:string,tocs:string,entries:string}
	 */
	private function tables(): array {
		$database = Free_Library_Database::instance();
		return array(
			'items'    => (string) $database->get_table_name( 'items' ),
			'versions' => (string) $database->get_table_name( 'item_versions' ),
			'tocs'     => (string) $database->get_table_name( 'version_tocs' ),
			'entries'  => (string) $database->get_table_name( 'version_toc_entries' ),
		);
	}

	/**
	 * A failed read is said, never answered with nothing.
	 */
	private function unavailable(): WP_Error {
		return new WP_Error( 'toc_entries_unavailable', __( 'The contents entries are temporarily unavailable.', 'free-library' ), array( 'status' => 503 ) );
	}
}

<?php
/**
 * Read canonical taxonomy values and configuration.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/core/class-free-library-account-reach.php';
require_once dirname( __DIR__ ) . '/core/class-free-library-own-works.php';

/** Read canonical taxonomy values and configuration. */
class Free_Library_Taxonomy_Service {
	/** Current public collection columns; other native properties stay internal. */
	private const PUBLIC_TERM_FIELDS = array(
		'id'                => true,
		'name'              => true,
		'slug'              => true,
		'description'       => true,
		'parent'            => true,
		'media_type'        => true,
		'allowed_formats'   => true,
		'allowed_roles'     => true,
		'is_subsidiary'     => true,
		'show_in_catalogue' => true,
		'logical_archetype' => true,
		'type_config'       => true,
		'item_count'        => true,
	);

	/**
	 * Read the complete current public term collection and its native status.
	 *
	 * Discovery keeps its existing ownership predicate and request-local fallback.
	 * This operation admits its own SELECT without owning any caller transaction.
	 *
	 * @param string $taxonomy Admitted public taxonomy.
	 * @return array{terms:list<stdClass>,query_failed:bool} Current public rows or unavailable read.
	 */
	public function get_public_terms_result( string $taxonomy ): array {
		$failure = array(
			'terms'        => array(),
			'query_failed' => true,
		);
		if ( ! in_array( $taxonomy, array( 'type', 'content_category', 'collection_type' ), true ) ) {
			return $failure;
		}
		global $wpdb;
		$db = $wpdb;
		try {
			$db_manager    = Free_Library_Database::instance();
			$terms_table   = $db_manager->get_table_name( 'terms' );
			$rel_table     = $db_manager->get_table_name( 'term_relationships' );
			$items_table   = $db_manager->get_table_name( 'items' );
			$ownership_sql = free_library_library_owned_discovery_sql( 'i' );
			if ( $wpdb !== $db || '' === trim( $ownership_sql ) ) {
				return $failure;
			}
			$db->last_error = '';
			// A catalogue for members tells a stranger only the names that stand with a work made public by itself.
			$closed = 'public' !== (string) get_option( 'free_library_catalogue_visibility', 'public' ) && ! free_library_current_user_has_member_access();
			$levels = $closed ? "'public', 'public_view_private_access'" : "'', 'default', 'public'";
			$used   = $closed && 'collection_type' !== $taxonomy ? ' HAVING COUNT(DISTINCT i.id) > 0' : '';
			// A type of collections stands with collections, not with works.
			$named = $closed && 'collection_type' === $taxonomy
				? ' AND t.term_id IN (SELECT c.term_id FROM ' . $db_manager->get_table_name( 'collections' ) . ' c WHERE ' . free_library_open_collections_sql( 'c' ) . ')'
				: '';
			$values = array( $taxonomy );
			$within = '';
			// An account that is limited counts what it sees. It is told of its own subjects, and of those that stand with these works (ADR-0220).
			$account = $closed || free_library_is_editor_or_admin() ? 0 : (int) get_current_user_id();
			$open    = 'public' === (string) get_option( 'free_library_catalogue_visibility', 'public' ) ? array( '', 'default', 'public', 'public_view_private_access' ) : array( 'public', 'public_view_private_access' );
			$reach   = Free_Library_Account_Reach::works_sql( 'i', $account, $open );
			if ( null !== $reach ) {
				// What is kept for members is counted as well, as far as the account sees it.
				$levels = "'', 'default', 'public', 'public_view_private_access', 'members_only'";
				$within = ' AND ' . $reach['sql'];
				$values = array_merge( $reach['query_params'], $values );
				if ( 'content_category' === $taxonomy ) {
					$chosen = (array) Free_Library_Account_Reach::chosen( $account, 'categories' );
					$used   = ' HAVING COUNT(DISTINCT i.id) > 0' . ( array() === $chosen ? '' : ' OR t.term_id IN (' . implode( ',', array_fill( 0, count( $chosen ), '%d' ) ) . ')' );
					$values = array_merge( $values, $chosen );
				}
			}
			if ( Free_Library_Account_Reach::was_unread() ) {
				return $failure;
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Registry-owned identifiers and internal discovery predicates; their numbers and the taxonomy are prepared.
			$sql      = $db->prepare(
				"SELECT t.term_id as id, t.name, t.slug, t.description, t.parent, t.media_type, t.allowed_formats, t.allowed_roles, t.is_subsidiary, t.show_in_catalogue, t.logical_archetype, t.type_config, COUNT(DISTINCT i.id) as item_count
            FROM {$terms_table} t
            LEFT JOIN {$rel_table} r ON t.term_id = r.term_id
            LEFT JOIN {$items_table} i ON r.item_id = i.id
                AND i.status = 'publish'
                AND i.visibility = 'public'
                AND i.is_unlisted = 0
                AND {$ownership_sql}
                AND i.access_level IN ({$levels}){$within}
            WHERE t.taxonomy = %s{$named}
            GROUP BY t.term_id, t.name, t.slug, t.description, t.parent, t.media_type, t.allowed_formats, t.allowed_roles, t.is_subsidiary, t.show_in_catalogue, t.logical_archetype, t.type_config{$used}
            ORDER BY t.name ASC",
				...$values
			);
			$prepared = get_object_vars( $db );
			if ( $wpdb !== $db || ! is_string( $sql ) || '' === trim( $sql ) || '' !== ( $prepared['last_error'] ?? null ) ) {
				return $failure;
			}
			$db->last_error  = '';
			$db->last_result = array();
			$count           = $db->query( $sql );
			$observed        = get_object_vars( $db );
			$rows            = $observed['last_result'] ?? null;
			if ( $wpdb !== $db || '' !== ( $observed['last_error'] ?? null ) || ! is_int( $count ) || $count < 0
				|| ! is_array( $rows ) || ! array_is_list( $rows ) || count( $rows ) !== $count ) {
				return $failure;
			}
			$terms = array();
			foreach ( $rows as $row ) {
				if ( ! is_object( $row ) || stdClass::class !== get_class( $row ) ) {
					return $failure;
				}
				$fields = array_intersect_key( get_object_vars( $row ), self::PUBLIC_TERM_FIELDS );
				if ( ! self::public_term_fields_are_valid( $fields ) ) {
					return $failure;
				}
				$terms[] = (object) $fields;
			}
			$untold = 'content_category' === $taxonomy ? $this->kept_categories( $terms ) : array();
			if ( null === $untold ) {
				return $failure;
			}
			$terms = array_values( array_filter( $terms, static fn( stdClass $term ): bool => ! isset( $untold[ (int) $term->id ] ) ) );
			foreach ( $terms as $term ) {
				$config = $term->type_config;
				if ( is_string( $config ) && '' !== $config && '0' !== $config ) {
					$decoded           = json_decode( $config );
					$term->type_config = JSON_ERROR_NONE === json_last_error() ? $decoded : null;
				}
			}
			return array(
				'terms'        => $terms,
				'query_failed' => false,
			);
		} catch ( Throwable $error ) {
			return $failure;
		}
	}

	/**
	 * Categories under which there is nothing but works that somebody else keeps private (ADR-0226). One that stands above
	 * a category which is told stays, or the tree would fall apart.
	 *
	 * @param list<stdClass> $terms All categories.
	 * @return array<int,true>|null By number, or null when the database could not say.
	 */
	private function kept_categories( array $terms ): ?array {
		global $wpdb;
		$known = Free_Library_Own_Works::known_sql( 'i' );
		if ( null === $known ) {
			return array();
		}
		$database         = Free_Library_Database::instance();
		$wpdb->last_error = '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- The condition comes with a value for each of its placeholders.
		$found = $wpdb->get_col( $wpdb->prepare( "SELECT r.term_id FROM %i r INNER JOIN %i i ON i.id = r.item_id GROUP BY r.term_id HAVING MAX(CASE WHEN {$known['sql']} THEN 1 ELSE 0 END) = 0", array_merge( array( $database->get_table_name( 'term_relationships' ), $database->get_table_name( 'items' ) ), $known['query_params'] ) ) );
		if ( ! is_array( $found ) || ! empty( $wpdb->last_error ) ) {
			return null;
		}
		$kept    = array_fill_keys( array_map( 'intval', $found ), true );
		$parents = array();
		foreach ( $terms as $term ) {
			$parents[ (int) $term->id ] = (int) $term->parent;
		}
		foreach ( array_keys( array_diff_key( $parents, $kept ) ) as $told ) {
			for ( $above = $parents[ $told ]; isset( $kept[ $above ] ); $above = $parents[ $above ] ?? 0 ) {
				unset( $kept[ $above ] );
			}
		}
		return $kept;
	}

	/**
	 * Admit native columns before projecting public configuration.
	 *
	 * @param array<string,mixed> $fields Selected current public columns.
	 * @return bool Whether every current column has its native representation.
	 */
	private static function public_term_fields_are_valid( array $fields ): bool {
		if ( count( self::PUBLIC_TERM_FIELDS ) !== count( $fields ) ) {
			return false;
		}
		foreach ( array( 'name', 'slug', 'media_type' ) as $key ) {
			if ( ! is_string( $fields[ $key ] ) ) {
				return false;
			}
		}
		foreach ( array( 'description', 'allowed_formats', 'allowed_roles', 'logical_archetype', 'type_config' ) as $key ) {
			if ( null !== $fields[ $key ] && ! is_string( $fields[ $key ] ) ) {
				return false;
			}
		}
		foreach ( array( 'id', 'parent', 'is_subsidiary', 'show_in_catalogue', 'item_count' ) as $key ) {
			$value = $fields[ $key ];
			if ( ! is_int( $value ) && ! is_string( $value ) ) {
				return false;
			}
			$number = filter_var( $value, FILTER_VALIDATE_INT );
			if ( false === $number || ( is_string( $value ) && (string) $number !== $value )
				|| ( 'id' === $key && $number < 1 ) || ( in_array( $key, array( 'parent', 'item_count' ), true ) && $number < 0 ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Of these terms, the categories that a limited account is not told of, so
	 * that naming one by number tells no name (ADR-0220). What stands on the
	 * work already may stay there.
	 *
	 * @param list<int> $terms Terms of any taxonomy.
	 * @param int       $item  Work that is filed under them, or zero for a new one.
	 * @return list<int>|null Null when the database could not say.
	 */
	public function untold_categories( array $terms, int $item ): ?array {
		global $wpdb;
		if ( array() === $terms || ( ! Free_Library_Account_Reach::is_limited() && ! Free_Library_Own_Works::are_kept() ) ) {
			return array();
		}
		$told     = $this->get_public_terms_result( 'content_category' );
		$database = Free_Library_Database::instance();
		$places   = implode( ',', array_fill( 0, count( $terms ), '%d' ) );

		$wpdb->last_error = '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Generated placeholders.
		$filed = $wpdb->get_col( $wpdb->prepare( "SELECT t.term_id FROM %i t WHERE t.term_id IN ({$places}) AND t.taxonomy = 'content_category' AND t.term_id NOT IN (SELECT own.term_id FROM %i own WHERE own.item_id = %d)", array_merge( array( $database->get_table_name( 'terms' ) ), $terms, array( $database->get_table_name( 'term_relationships' ), $item ) ) ) );
		if ( $told['query_failed'] || ! is_array( $filed ) || ! empty( $wpdb->last_error ) ) {
			return null;
		}
		return array_values( array_diff( array_map( 'intval', $filed ), array_map( static fn( $term ) => (int) $term->id, $told['terms'] ) ) );
	}

	/**
	 * Return a term's archetype with independent database-read status.
	 *
	 * The raw value and query failure are independent facts; both flags can be true.
	 * Preparation and native get_var retain their entry driver and fresh diagnostics.
	 *
	 * @param mixed $term_id Raw term identifier passed to the prepared lookup.
	 * @return array{value:mixed,found:bool,query_failed:bool} Raw value and lookup state.
	 */
	public function get_term_archetype_result( mixed $term_id ): array {
		return $this->scalar_lookup_result( 'archetype', array( $term_id ) );
	}

	/**
	 * Resolve a term ID from its slug with independent database-read status.
	 *
	 * The raw value and query failure are independent facts; both flags can be true.
	 * Preparation and native get_var retain their entry driver and fresh diagnostics.
	 *
	 * @param mixed $slug Raw slug passed to the prepared lookup.
	 * @param mixed $taxonomy Taxonomy passed to the prepared lookup.
	 * @return array{value:mixed,found:bool,query_failed:bool} Raw value and lookup state.
	 */
	public function get_term_id_by_slug_result( mixed $slug, mixed $taxonomy = 'type' ): array {
		return $this->scalar_lookup_result( 'slug', array( $slug, $taxonomy ) );
	}

	/**
	 * Resolve a term ID from its identity and taxonomy.
	 *
	 * @param mixed $term_id Raw term identifier passed to the prepared lookup.
	 * @param mixed $taxonomy Taxonomy passed to the prepared lookup.
	 * @return array{value:mixed,found:bool,query_failed:bool} Raw value and lookup state.
	 */
	public function get_term_id_result( mixed $term_id, mixed $taxonomy ): array {
		return $this->scalar_lookup_result( 'identity', array( $term_id, $taxonomy ) );
	}

	/**
	 * Resolve a non-excluded term ID from its slug and taxonomy.
	 *
	 * @param mixed $slug Raw slug passed to the prepared lookup.
	 * @param mixed $taxonomy Taxonomy passed to the prepared lookup.
	 * @param mixed $excluded_term_id Term identifier excluded from the lookup.
	 * @return array{value:mixed,found:bool,query_failed:bool} Raw value and lookup state.
	 */
	public function get_term_id_by_slug_excluding_result( mixed $slug, mixed $taxonomy, mixed $excluded_term_id ): array {
		return $this->scalar_lookup_result( 'slug_exclusion', array( $taxonomy, $slug, $excluded_term_id ) );
	}

	/**
	 * Resolve a term ID by its exact name and optional exact parent.
	 *
	 * @param mixed      $name Raw term name passed to the prepared lookup.
	 * @param mixed      $taxonomy Taxonomy passed to the prepared lookup.
	 * @param mixed|null $parent_id Exact parent ID, or null for the fallback lookup.
	 * @return array{value:mixed,found:bool,query_failed:bool} Raw value and lookup state.
	 */
	public function get_term_id_by_name_result( mixed $name, mixed $taxonomy, mixed $parent_id = null ): array {
		if ( null === $parent_id ) {
			return $this->scalar_lookup_result( 'fallback_name', array( $taxonomy, $name ) );
		}

		return $this->scalar_lookup_result( 'exact_parent_name', array( $taxonomy, $name, $parent_id ) );
	}

	/**
	 * Execute one of the fixed scalar taxonomy reads on its entry database driver.
	 *
	 * @param string           $selector Fixed lookup selected by a public facade.
	 * @param array<int,mixed> $values Values bound after the mapped terms table.
	 * @return array{value:mixed,found:bool,query_failed:bool} Raw value and lookup state.
	 */
	private function scalar_lookup_result( string $selector, array $values ): array {
		global $wpdb;
		$db      = $wpdb;
		$failure = array(
			'value'        => null,
			'found'        => false,
			'query_failed' => true,
		);
		try {
			$db_manager  = Free_Library_Database::instance();
			$terms_table = $db_manager->get_table_name( 'terms' );
			if ( $wpdb !== $db ) {
				return $failure;
			}
			switch ( $selector ) {
				case 'archetype':
					$query = 'SELECT logical_archetype FROM %i WHERE term_id = %d';
					break;
				case 'slug':
					$query = 'SELECT term_id FROM %i WHERE slug = %s AND taxonomy = %s';
					break;
				case 'identity':
					$query = 'SELECT term_id FROM %i WHERE term_id = %d AND taxonomy = %s';
					break;
				case 'slug_exclusion':
					$query = 'SELECT term_id FROM %i WHERE taxonomy = %s AND slug = %s AND term_id != %d';
					break;
				case 'exact_parent_name':
					$query = 'SELECT term_id FROM %i WHERE taxonomy = %s AND name = %s AND parent = %d';
					break;
				case 'fallback_name':
					$query = 'SELECT term_id FROM %i WHERE taxonomy = %s AND name = %s LIMIT 1';
					break;
				default:
					return $failure;
			}
			$db->last_error = '';
			$sql            = $db->prepare( $query, $terms_table, ...$values );
			$prepared       = get_object_vars( $db );
			if ( $wpdb !== $db || ! is_string( $sql ) || '' === trim( $sql ) || '0' === $sql
				|| ! array_key_exists( 'last_error', $prepared ) || '' !== $prepared['last_error'] ) {
				return $failure;
			}
			$db->last_error = '';
			$value          = $db->get_var( $sql );
			$observed       = get_object_vars( $db );
			$query_failed   = $wpdb !== $db || ! array_key_exists( 'last_error', $observed ) || '' !== $observed['last_error']
				|| ( null !== $value && ! is_string( $value ) && ! is_int( $value ) );

			return array(
				'value'        => $value,
				'found'        => null !== $value && false !== $value,
				'query_failed' => $query_failed,
			);
		} catch ( Throwable $error ) {
			return $failure;
		}
	}
}

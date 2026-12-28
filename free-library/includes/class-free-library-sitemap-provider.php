<?php
/**
 * Custom Sitemap Provider for Free Library.
 *
 * Item and author sitemap aggregates share the anonymous index query
 * specification. Collections deliberately retain their visibility-only
 * compatibility semantics until their own product/policy contract exists.
 * Modification dates are omitted because stored timestamps do not carry reliable
 * clock provenance. URL eligibility and stored date values remain unchanged.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Author_Page_Rule' ) ) {
	require_once __DIR__ . '/core/class-free-library-author-page-rule.php';
}
if ( ! class_exists( 'Free_Library_Public_Equivalents' ) ) {
	require_once __DIR__ . '/class-free-library-public-equivalents.php';
}

/** Supplies the existing anonymous Library sitemap subtypes to WordPress. */
class Free_Library_Sitemap_Provider extends WP_Sitemaps_Provider {

	/** Register the established WordPress provider name. */
	public function __construct() {
		$this->name = 'freelibrary';
	}

	/**
	 * Read a bounded page for one recognized sitemap subtype.
	 *
	 * @param mixed $page_num Requested page; each reader retains its normalization.
	 * @param mixed $object_subtype Requested sitemap subtype.
	 * @return list<array<string, mixed>>
	 */
	public function get_url_list( $page_num, $object_subtype = '' ) {
		switch ( $object_subtype ) {
			case 'items':
				return $this->get_items_urls( $page_num );
			case 'authors':
				return $this->get_authors_urls( $page_num );
			case 'collections':
				return $this->get_collections_urls( $page_num );
			case 'item-translations':
				return $this->get_item_translation_urls( $page_num );
			case 'catalogue-translations':
				return $this->get_catalogue_translation_urls( $page_num );
		}

		return array();
	}

	/**
	 * Describe the existing Library sitemap subtypes.
	 *
	 * The translation subtype exists only when at least one current equivalent
	 * does: WordPress 404s an empty sitemap page, and a release with a launch
	 * set but no published translation would otherwise publish dead pages.
	 * The prefixed catalogue listings follow the same rule: only a listing
	 * that is an equivalent of the bare one is listed.
	 *
	 * @return array<string, object>
	 */
	public function get_object_subtypes() {
		$subtypes = array(
			'items'       => (object) array( 'title' => 'Library Items' ),
			'authors'     => (object) array( 'title' => 'Library Authors' ),
			'collections' => (object) array( 'title' => 'Library Collections' ),
		);
		if ( array() !== Free_Library_Public_Equivalents::current_equivalents() ) {
			$subtypes['item-translations'] = (object) array( 'title' => 'Library Item Translations' );
		}
		if ( array() !== Free_Library_Public_Equivalents::listing_equivalent_languages() ) {
			$subtypes['catalogue-translations'] = (object) array( 'title' => 'Library Catalogue Translations' );
		}
		return $subtypes;
	}

	/**
	 * Count pages through the subtype's existing discovery boundary.
	 *
	 * @param mixed $object_subtype Requested sitemap subtype.
	 * @return int
	 */
	public function get_max_num_pages( $object_subtype = '' ) {
		global $wpdb;

		$limit = 2000;
		if ( 'collections' === $object_subtype ) {
			$db_manager = Free_Library_Database::instance();
			$table      = $db_manager->get_table_name( 'collections' );
			$open = free_library_open_collections_sql();
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table and the condition are the Library's own; nothing comes from the request.
			$count = $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE {$open}" );
			if ( null === $count || ! empty( $wpdb->last_error ) ) {
				return 0;
			}
			return (int) ceil( (int) $count / $limit );
		}

		if ( 'item-translations' === $object_subtype ) {
			return (int) ceil( count( Free_Library_Public_Equivalents::current_equivalents() ) / $limit );
		}

		if ( 'catalogue-translations' === $object_subtype ) {
			return array() === Free_Library_Public_Equivalents::listing_equivalent_languages() ? 0 : 1;
		}

		if ( ! in_array( $object_subtype, array( 'items', 'authors' ), true ) ) {
			return 0;
		}

		$spec = Free_Library_Policy_Service::begin_anonymous_index_query(
			array( 'top_level' => false )
		);
		if ( ! $spec->is_valid() ) {
			return 0;
		}
		if ( 'authors' === $object_subtype ) {
			$with_biography = Free_Library_Author_Page_Rule::visible_profile_biographies( $spec );
			if ( null === $with_biography ) {
				return 0;
			}
			$query = $spec->author_count_query( $with_biography );
		} else {
			$query = $spec->item_count_query();
		}
		// Count specifications contain no caller-provided values and therefore
		// no placeholders; calling wpdb::prepare() on them would trigger
		// WordPress's placeholder contract warning.
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The policy-owned count query contains fixed identifiers and enumerated predicates only.
		$count = $wpdb->get_var( $query['sql'] );
		if ( null === $count || ! empty( $wpdb->last_error ) ) {
			return 0;
		}

		return (int) ceil( (int) $count / $limit );
	}

	/**
	 * Read a page of canonical anonymously indexable items.
	 *
	 * @param mixed $page_num Requested page, normalized with absint().
	 * @return list<array<string, mixed>>
	 */
	private function get_items_urls( $page_num ) {
		global $wpdb;

		$limit  = 2000;
		$offset = max( 0, ( absint( $page_num ) - 1 ) * $limit );
		$spec   = Free_Library_Policy_Service::begin_anonymous_index_query(
			array( 'top_level' => false )
		);
		if ( ! $spec->is_valid() ) {
			return array();
		}
		$query = $spec->item_sitemap_query( $limit, $offset );
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- The policy-owned query contains only fixed SQL fragments and typed page values.
		$results = $wpdb->get_results( $wpdb->prepare( $query['sql'], $query['params'] ) );
		if ( ! is_array( $results ) || ! empty( $wpdb->last_error ) ) {
			return array();
		}

		$urls = array();
		foreach ( $results as $row ) {
			// Keep a defensive in-memory classifier check for malformed or
			// stale rows returned by a replica or a test double.
			if ( ! $spec->allows_item_result( $row ) ) {
				continue;
			}
			$row_data      = is_object( $row ) ? (array) $row : $row;
			$slug          = isset( $row_data['slug'] ) ? (string) $row_data['slug'] : '';
			$date_modified = isset( $row_data['date_modified'] ) ? (string) $row_data['date_modified'] : '';
			if ( '' === $slug || '' === $date_modified ) {
				continue;
			}
			$permalink = free_library_get_item_permalink( $slug );
			if ( empty( $permalink ) ) {
				continue;
			}
			$urls[] = array(
				'loc' => $permalink,
			);
		}

		return $urls;
	}

	/**
	 * Read a page of one URL per current item equivalent.
	 *
	 * The list is the request-local ordered equivalents list: admission is the
	 * single equivalence decision, and pagination follows that same list, so a
	 * page is empty only past its end.
	 *
	 * @param mixed $page_num Requested page, normalized with absint().
	 * @return list<array<string, mixed>>
	 */
	private function get_item_translation_urls( $page_num ) {
		$limit  = 2000;
		$offset = max( 0, ( absint( $page_num ) - 1 ) * $limit );
		$urls   = array();
		foreach ( array_slice( Free_Library_Public_Equivalents::current_equivalents(), $offset, $limit ) as $entry ) {
			$url = array( 'loc' => $entry['url'] );
			if ( '' !== $entry['lastmod'] ) {
				$url['lastmod'] = $entry['lastmod'];
			}
			$urls[] = $url;
		}
		return $urls;
	}

	/**
	 * List the prefixed catalogue listings that are equivalents of the bare one.
	 *
	 * The set is at most one URL per launch language, so it has one page.
	 *
	 * @param mixed $page_num Requested page, normalized with absint().
	 * @return list<array<string, mixed>>
	 */
	private function get_catalogue_translation_urls( $page_num ) {
		if ( 1 !== absint( $page_num ) ) {
			return array();
		}
		$listing_urls = Free_Library_Public_Equivalents::listing_urls();
		$urls         = array();
		foreach ( Free_Library_Public_Equivalents::listing_equivalent_languages() as $language ) {
			if ( isset( $listing_urls[ $language ] ) ) {
				$urls[] = array( 'loc' => $listing_urls[ $language ] );
			}
		}
		return $urls;
	}

	/**
	 * Read a page of authors from the canonical anonymous index specification.
	 *
	 * @param mixed $page_num Requested page, normalized with absint().
	 * @return list<array<string, mixed>>
	 */
	private function get_authors_urls( $page_num ) {
		global $wpdb;

		$limit  = 2000;
		$offset = max( 0, ( absint( $page_num ) - 1 ) * $limit );
		$spec   = Free_Library_Policy_Service::begin_anonymous_index_query(
			array( 'top_level' => false )
		);
		if ( ! $spec->is_valid() ) {
			return array();
		}
		$with_biography = Free_Library_Author_Page_Rule::visible_profile_biographies( $spec );
		if ( null === $with_biography ) {
			return array();
		}
		$query = $spec->author_sitemap_query( $limit, $offset, $with_biography );
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- The policy-owned query contains only fixed SQL fragments and typed page values.
		$results = $wpdb->get_results( $wpdb->prepare( $query['sql'], $query['params'] ) );
		if ( ! is_array( $results ) || ! empty( $wpdb->last_error ) ) {
			return array();
		}

		$urls = array();
		foreach ( $results as $row ) {
			$permalink = free_library_get_author_permalink( $row->slug );
			if ( empty( $permalink ) ) {
				continue;
			}
			$urls[] = array(
				'loc' => $permalink,
			);
		}

		return $urls;
	}

	/**
	 * Read a page using the retained collection-visibility semantics.
	 *
	 * @param mixed $page_num Requested page, normalized with absint().
	 * @return list<array<string, mixed>>
	 */
	private function get_collections_urls( $page_num ) {
		global $wpdb;

		$db_manager = Free_Library_Database::instance();
		$table      = $db_manager->get_table_name( 'collections' );
		$limit      = 2000;
		$offset     = max( 0, ( absint( $page_num ) - 1 ) * $limit );
		$open       = free_library_open_collections_sql();
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The collection table identifier is fixed by Free_Library_Database; only the typed page values are prepared arguments.
		$results = $wpdb->get_results(
			$wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table identifier is fixed by Free_Library_Database; only the typed page values are prepared arguments.
				"SELECT slug, date_modified FROM {$table} WHERE {$open} ORDER BY date_created DESC, id ASC LIMIT %d OFFSET %d",
				$limit,
				$offset
			)
		);
		if ( ! is_array( $results ) || ! empty( $wpdb->last_error ) ) {
			return array();
		}

		$urls = array();
		foreach ( $results as $row ) {
			$permalink = free_library_get_collection_permalink( $row->slug );
			if ( empty( $permalink ) ) {
				continue;
			}
			$urls[] = array(
				'loc' => $permalink,
			);
		}

		return $urls;
	}
}

<?php
/**
 * Language-prefixed public equivalents for Library items.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Resolve the launch set and the prefixed equivalents of public Library items.
 *
 * This is the only owner of the equivalent decision. The shared
 * IARF_Public_Equivalents_V1 helper supplies pure URL and tagging primitives;
 * the Library keeps its own routes, policy, storage and release lifecycle.
 */
final class Free_Library_Public_Equivalents {
	/**
	 * Object cache group for list-read translation answers.
	 */
	const LIST_CACHE_GROUP = 'free_library_list_equivalents';

	/**
	 * Request-local launch-set memo.
	 *
	 * @var list<string>|null
	 */
	private static ?array $launch_set = null;

	/**
	 * Request-local languages whose prefixed listing is an equivalent.
	 *
	 * @var list<string>|null
	 */
	private static ?array $listing_equivalent_languages = null;

	/**
	 * Request-local canonical item rows, keyed by item ID.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	private static array $item_rows = array();

	/**
	 * Item IDs whose canonical row lookup has already run this request.
	 *
	 * @var array<int,bool>
	 */
	private static array $item_row_lookups = array();

	/**
	 * Request-local published localizations, grouped by item ID.
	 *
	 * @var array<int,list<array<string,mixed>>>
	 */
	private static array $localizations = array();

	/**
	 * Item IDs whose published-localization lookup has already run this request.
	 *
	 * @var array<int,bool>
	 */
	private static array $localization_lookups = array();

	/**
	 * Request-local resolved equivalents, keyed by item ID.
	 *
	 * @var array<int,array<string,string>>
	 */
	private static array $equivalents = array();

	/**
	 * Request-local ordered list of every current equivalent.
	 *
	 * @var list<array{item_id:int,language:string,url:string,lastmod:string}>|null
	 */
	private static ?array $current_equivalents = null;

	/**
	 * Load and validate the vendored shared helper.
	 *
	 * The host's must-use plugin may already have defined the class on a
	 * shared install, so the guarded copy is loaded only when it is absent.
	 *
	 * @return bool Whether the helper is present at the required revision.
	 */
	public static function helper_ready(): bool {
		if ( ! class_exists( 'IARF_Public_Equivalents_V1', false ) ) {
			$copy = __DIR__ . '/equivalents-v1/class-public-equivalents-v1.php';
			if ( is_file( $copy ) ) {
				require_once $copy;
			}
		}
		if ( ! class_exists( 'IARF_Public_Equivalents_V1', false ) || ! defined( 'IARF_Public_Equivalents_V1::REVISION' ) ) {
			return false;
		}
		try {
			$revision = ( new ReflectionClass( 'IARF_Public_Equivalents_V1' ) )->getConstant( 'REVISION' );
		} catch ( ReflectionException $error ) {
			return false;
		}
		return is_int( $revision ) && $revision >= 1
			&& in_array( 'normalize_launch_set', get_class_methods( 'IARF_Public_Equivalents_V1' ), true )
			&& in_array( 'prefixed_url', get_class_methods( 'IARF_Public_Equivalents_V1' ), true )
			&& in_array( 'alternates', get_class_methods( 'IARF_Public_Equivalents_V1' ), true )
			&& in_array( 'language_versions', get_class_methods( 'IARF_Public_Equivalents_V1' ), true )
			&& in_array( 'language_meta', get_class_methods( 'IARF_Public_Equivalents_V1' ), true )
			&& in_array( 'render_head', get_class_methods( 'IARF_Public_Equivalents_V1' ), true );
	}

	/**
	 * Return the request-local launch set.
	 *
	 * @return list<string> Enabled prefix languages in canonical order.
	 */
	public static function launch_set(): array {
		if ( null !== self::$launch_set ) {
			return self::$launch_set;
		}
		if ( ! self::helper_ready() || ! function_exists( 'free_library_localization_feature_enabled' ) || ! free_library_localization_feature_enabled() ) {
			self::$launch_set = array();
			return self::$launch_set;
		}
		if ( ! function_exists( 'apply_filters' ) || ! function_exists( 'get_option' ) ) {
			self::$launch_set = array();
			return self::$launch_set;
		}
		$configured = apply_filters(
			'iarf_public_content_languages',
			get_option( 'free_library_public_content_languages', array() )
		);
		$launch     = IARF_Public_Equivalents_V1::normalize_launch_set( $configured );
		$enabled    = (array) ( function_exists( 'free_library_get_languages' ) ? free_library_get_languages() : array() );
		$admitted   = array();
		foreach ( $launch as $language ) {
			if ( isset( $enabled[ $language ] ) ) {
				$admitted[] = $language;
			}
		}
		self::$launch_set = $admitted;
		return self::$launch_set;
	}

	/**
	 * Primary language of a locale when the launch set contains it.
	 *
	 * A reader locale such as `de_DE` or `pl-PL` yields its primary subtag; an
	 * English, undetermined, non-content or unlaunched locale yields an empty
	 * string, which means no localisation.
	 *
	 * @param string $locale WordPress locale or language tag.
	 * @return string Launch language, or an empty string.
	 */
	public static function launched_language( string $locale ): string {
		$language = self::primary_language( $locale );
		return in_array( $language, self::launch_set(), true ) ? $language : '';
	}

	/**
	 * Drop every request-local memo.
	 *
	 * The launch set, the observed item rows, the published localizations and
	 * the resolved equivalents are all request-scoped: a later request may see
	 * different rows, different localizations or a different configuration.
	 *
	 * @return void
	 */
	public static function reset_launch_set(): void {
		self::$launch_set                   = null;
		self::$item_rows                    = array();
		self::$item_row_lookups             = array();
		self::$localizations                = array();
		self::$localization_lookups         = array();
		self::$equivalents                  = array();
		self::$current_equivalents          = null;
		self::$listing_equivalent_languages = null;
	}

	/**
	 * Return the home-relative catalogue path, for example `library`.
	 *
	 * A catalogue at the site root has no path of its own, so it has no
	 * prefixed listing: `/<language>/` belongs to the site's home page.
	 *
	 * @return string Path without slashes at its ends, or an empty string.
	 */
	public static function catalogue_path(): string {
		if ( ! function_exists( 'free_library_get_catalogue_url' ) ) {
			return '';
		}
		$catalogue = (string) free_library_get_catalogue_url();
		if ( '' === $catalogue ) {
			return '';
		}
		$home_path      = untrailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );
		$catalogue_path = (string) wp_parse_url( $catalogue, PHP_URL_PATH );
		if ( '' !== $home_path && 0 === strpos( $catalogue_path, $home_path . '/' ) ) {
			$catalogue_path = substr( $catalogue_path, strlen( $home_path ) );
		}
		return trim( $catalogue_path, '/' );
	}

	/**
	 * Return the prefixed catalogue listing of every launched language.
	 *
	 * Every launched language serves its listing: the interface is translated
	 * and untranslated items fall back to their source text. Whether a listing
	 * is also an equivalent of the bare one is listing_equivalent_languages().
	 *
	 * @return array<string,string> Launch language => absolute prefixed listing URL, in launch order.
	 */
	public static function listing_urls(): array {
		$launch = self::launch_set();
		if ( array() === $launch ) {
			return array();
		}
		$path = self::catalogue_path();
		if ( '' === $path ) {
			return array();
		}
		$urls = array();
		foreach ( $launch as $language ) {
			try {
				$urls[ $language ] = IARF_Public_Equivalents_V1::prefixed_url( home_url( '/' ), $language, $path . '/' );
			} catch ( InvalidArgumentException $error ) {
				continue;
			}
		}
		return $urls;
	}

	/**
	 * Return the launched languages whose prefixed listing is an equivalent.
	 *
	 * A prefixed listing is an equivalent of the bare one when at least one
	 * public, indexable item has an equivalent in its language, by the same
	 * rule item pages use. That is a yes/no per language, so the catalogue is
	 * not walked: each undecided language is probed in item order with a
	 * bounded LIMIT/OFFSET page, and rounds that double resolve the next
	 * candidates of every undecided language until each is decided or
	 * exhausted. The first candidate usually settles a language, so a round
	 * starts with one per language (shared items are resolved once) and
	 * doubles, which keeps a run of candidates that are not equivalents, such
	 * as LMS courses, to a few rounds. A failed read decides nothing, so no
	 * listing is claimed as an equivalent. Memoised for the request and, for a
	 * completed read, under the public cache generation.
	 *
	 * @return list<string> Languages in launch order.
	 */
	public static function listing_equivalent_languages(): array {
		if ( null !== self::$listing_equivalent_languages ) {
			return self::$listing_equivalent_languages;
		}
		self::$listing_equivalent_languages = array();
		$launch                             = array_keys( self::listing_urls() );
		if ( array() === $launch ) {
			return self::$listing_equivalent_languages;
		}

		$cache_key = function_exists( 'free_library_public_cache_key' ) ? free_library_public_cache_key( 'listing_equivalent_languages_v1', $launch ) : '';
		if ( '' !== $cache_key && function_exists( 'free_library_public_cache_get' ) ) {
			$cached = free_library_public_cache_get( $cache_key );
			if ( is_array( $cached ) ) {
				$languages = array();
				foreach ( $cached as $language ) {
					if ( is_string( $language ) && in_array( $language, $launch, true ) ) {
						$languages[] = $language;
					}
				}
				self::$listing_equivalent_languages = $languages;
				return self::$listing_equivalent_languages;
			}
		}

		$offsets   = array_fill_keys( $launch, 0 );
		$exhausted = array_fill_keys( $launch, false );
		$found     = array();
		$clean     = true;
		$size      = 1;
		$active    = $launch;
		while ( array() !== $active ) {
			$round = array();
			foreach ( $active as $language ) {
				$ids = self::read_listing_candidate_page( $language, $size, $offsets[ $language ] );
				if ( null === $ids ) {
					$clean                  = false;
					$exhausted[ $language ] = true;
					continue;
				}
				$offsets[ $language ] += count( $ids );
				if ( count( $ids ) < $size ) {
					$exhausted[ $language ] = true;
				}
				foreach ( $ids as $item_id ) {
					$round[ $item_id ] = $item_id;
				}
			}
			$size *= 2;
			ksort( $round );
			if ( array() !== $round ) {
				foreach ( self::for_items( array_values( $round ) ) as $equivalents ) {
					foreach ( array_keys( $equivalents ) as $language ) {
						$found[ $language ] = true;
					}
				}
			}
			$active = array_values(
				array_filter(
					$launch,
					static function ( $language ) use ( $found, $exhausted ) {
						return ! isset( $found[ $language ] ) && ! $exhausted[ $language ];
					}
				)
			);
		}
		foreach ( $launch as $language ) {
			if ( isset( $found[ $language ] ) ) {
				self::$listing_equivalent_languages[] = $language;
			}
		}
		if ( $clean && '' !== $cache_key && function_exists( 'free_library_public_cache_set' ) ) {
			free_library_public_cache_set( $cache_key, self::$listing_equivalent_languages );
		}
		return self::$listing_equivalent_languages;
	}

	/**
	 * Whether a list read asked for each item's equivalents.
	 *
	 * Only a language-prefixed listing does (`equivalents=1` with its prefix
	 * language as `lang`), to link the items that have a page in that
	 * language. Every other list read skips the annotation.
	 *
	 * @param mixed $requested_flag The read's `equivalents` argument.
	 * @param mixed $language       The read's `lang` argument.
	 * @return bool
	 */
	public static function list_read_wants_equivalents( $requested_flag, $language ): bool {
		if ( ! is_scalar( $requested_flag ) || ! filter_var( $requested_flag, FILTER_VALIDATE_BOOLEAN ) ) {
			return false;
		}
		if ( ! is_string( $language ) || '' === trim( $language ) ) {
			return false;
		}
		$primary = self::primary_language( $language );
		return '' !== $primary && in_array( $primary, self::launch_set(), true );
	}

	/**
	 * Return the object cache key of one item's translation answer in one language.
	 *
	 * The stamp is the Library's public modification stamp, which every item,
	 * translation and taxonomy write advances, so a publication or withdrawal
	 * is a new key and nothing needs invalidating.
	 *
	 * @param int    $item_id  Item identifier.
	 * @param string $stamp    Public modification stamp.
	 * @param string $language Prefix language.
	 * @return string
	 */
	public static function list_cache_key( int $item_id, string $stamp, string $language ): string {
		return $item_id . ':' . $stamp . ':' . $language;
	}

	/**
	 * Return each listed item's equivalents for a list read.
	 *
	 * The list read already says which languages each item has a published
	 * localization in (`available_languages`), so items without one in a
	 * launch language cost nothing: when no listed item has one, nothing is
	 * read. For the rest, whether the published localization carries text in
	 * that language comes from the object cache (one day, keyed by item,
	 * public modification stamp and language) and otherwise from one batched
	 * read; a failed read is not cached. The access part of the rule —
	 * publication, LMS ownership, the public URL and indexability — is decided
	 * from the canonical rows on every call and is never cached.
	 *
	 * @param array<int|string,mixed> $items Response-shaped list items.
	 * @return array<int,array<string,string>> Item ID => launch language => absolute prefixed URL.
	 */
	public static function for_list_items( array $items ): array {
		$launch = self::launch_set();
		if ( array() === $launch ) {
			return array();
		}
		$candidates = array();
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$item_id = (int) ( $item['id'] ?? 0 );
			$source  = self::primary_language( (string) ( $item['source_language'] ?? $item['language_code'] ?? '' ) );
			if ( $item_id < 1 || '' === $source || ! is_array( $item['available_languages'] ?? null ) ) {
				continue;
			}
			foreach ( $item['available_languages'] as $coverage ) {
				$language = is_array( $coverage ) ? (string) ( $coverage['language'] ?? '' ) : '';
				if ( ! empty( $coverage['text'] ) && $language !== $source && in_array( $language, $launch, true ) ) {
					$candidates[ $item_id ][ $language ] = true;
				}
			}
		}
		if ( array() === $candidates ) {
			return array();
		}

		$stamp   = function_exists( 'free_library_get_public_cache_version' ) ? (string) free_library_get_public_cache_version() : '';
		$texts   = array();
		$missing = array();
		foreach ( $candidates as $item_id => $languages ) {
			foreach ( array_keys( $languages ) as $language ) {
				$found  = false;
				$cached = '' === $stamp ? false : wp_cache_get( self::list_cache_key( $item_id, $stamp, $language ), self::LIST_CACHE_GROUP, false, $found );
				if ( $found ) {
					$texts[ $item_id ][ $language ] = (bool) $cached;
				} else {
					$missing[ $item_id ] = true;
				}
			}
		}
		if ( array() !== $missing ) {
			$rows = self::read_published_localization_result( array_keys( $missing ) );
			if ( null !== $rows ) {
				foreach ( array_keys( $missing ) as $item_id ) {
					foreach ( array_keys( $candidates[ $item_id ] ) as $language ) {
						$has_text                       = null !== self::published_row_for( $rows[ $item_id ] ?? array(), $language );
						$texts[ $item_id ][ $language ] = $has_text;
						if ( '' !== $stamp ) {
							wp_cache_set( self::list_cache_key( $item_id, $stamp, $language ), $has_text ? 1 : 0, self::LIST_CACHE_GROUP, DAY_IN_SECONDS );
						}
					}
				}
			}
		}

		$translated = array();
		foreach ( $texts as $item_id => $languages ) {
			$languages = array_keys( array_filter( $languages ) );
			if ( array() !== $languages ) {
				$translated[ $item_id ] = $languages;
			}
		}
		if ( array() === $translated ) {
			return array();
		}
		$rows = self::read_item_rows( array_keys( $translated ) );
		$out  = array();
		foreach ( $translated as $item_id => $languages ) {
			if ( ! isset( $rows[ $item_id ] ) ) {
				continue;
			}
			$base = self::equivalent_base( $rows[ $item_id ] );
			if ( null === $base ) {
				continue;
			}
			foreach ( $launch as $language ) {
				if ( $language === $base['source'] || ! in_array( $language, $languages, true ) ) {
					continue;
				}
				try {
					$out[ $item_id ][ $language ] = IARF_Public_Equivalents_V1::prefixed_url( home_url( '/' ), $language, $base['path'] );
				} catch ( InvalidArgumentException $error ) {
					continue;
				}
			}
		}
		return $out;
	}

	/**
	 * Return the published localized text of one item in one language.
	 *
	 * Reads through the request-local localization memo, so an item whose
	 * equivalents were just resolved costs nothing more.
	 *
	 * @param int    $item_id  Item identifier.
	 * @param string $language Exact language code.
	 * @return array{title:string,description:string}|null Published text, or null when there is none.
	 */
	public static function published_text( int $item_id, string $language ): ?array {
		if ( $item_id < 1 || '' === $language ) {
			return null;
		}
		$rows = self::read_published_localizations( array( $item_id ) );
		$row  = self::published_row_for( $rows[ $item_id ] ?? array(), $language );
		if ( null === $row ) {
			return null;
		}
		return array(
			'title'       => (string) ( $row['title'] ?? '' ),
			'description' => (string) ( $row['description'] ?? '' ),
		);
	}

	/**
	 * Select the published localization row that carries text in one language.
	 *
	 * @param list<array<string,mixed>> $rows     Published localization rows of one item.
	 * @param string                    $language Exact language code.
	 * @return array<string,mixed>|null
	 */
	private static function published_row_for( array $rows, string $language ): ?array {
		foreach ( $rows as $row ) {
			if ( (string) ( $row['language_code'] ?? '' ) === $language && self::published_row_has_text( $row ) ) {
				return $row;
			}
		}
		return null;
	}

	/**
	 * Read one bounded page of a prefixed listing's published-localization candidates.
	 *
	 * The same publication definition as the sitemap candidate read, for one
	 * language and in item order. A failed read returns null so the caller
	 * decides nothing from it.
	 *
	 * @param string $language Launch language.
	 * @param int    $limit    Positive page size.
	 * @param int    $offset   Non-negative offset.
	 * @return list<int>|null Candidate item IDs, or null on an unavailable read.
	 */
	private static function read_listing_candidate_page( string $language, int $limit, int $offset ): ?array {
		global $wpdb;
		if ( '' === $language || $limit < 1 || $offset < 0 || ! is_object( $wpdb ) || ! class_exists( 'Free_Library_Database' ) ) {
			return null;
		}
		$table = Free_Library_Database::instance()->get_table_name( 'item_localizations' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table is prepared; only the fixed statement text follows it.
		$query = $wpdb->prepare( 'SELECT item_id FROM %i WHERE published_revision > 0 AND TRIM(COALESCE(published_title, \'\')) <> \'\' AND language_code = %s ORDER BY item_id ASC LIMIT %d OFFSET %d', $table, $language, $limit, $offset );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Request-local bounded listing probe; the query is prepared above.
		$rows = $wpdb->get_results( $query, ARRAY_A );
		if ( ! is_array( $rows ) || ! empty( $wpdb->last_error ) ) {
			return null;
		}
		$ids = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				return null;
			}
			$item_id = (int) ( $row['item_id'] ?? 0 );
			if ( $item_id < 1 ) {
				return null;
			}
			$ids[] = $item_id;
		}
		return $ids;
	}

	/**
	 * Return every equivalent of one item row.
	 *
	 * @param array<string,mixed> $item_row Item row or response-shaped item.
	 * @return array<string,string> Launch language => absolute prefixed URL.
	 */
	public static function for_item( array $item_row ): array {
		$item_id = (int) ( $item_row['id'] ?? 0 );
		if ( $item_id < 1 ) {
			return array();
		}
		return self::decide_equivalents( $item_row, $item_id );
	}

	/**
	 * Return the item's page under every launched language prefix.
	 *
	 * Every item that could have an equivalent is served under each launched
	 * prefix. In a language with a published translation that page is the
	 * equivalent: translated and indexed. In any other language it shows the
	 * item's own text with the interface in the prefix language, is not
	 * indexed and names the bare URL as canonical. The gates are those of an
	 * equivalent (access checks), so callers never cache the answer.
	 *
	 * @param array<string,mixed> $item_row Canonical item row.
	 * @return array<string,string> Launch language => absolute prefixed URL.
	 */
	public static function language_pages( array $item_row ): array {
		$base = self::equivalent_base( $item_row );
		if ( null === $base ) {
			return array();
		}
		$out = array();
		foreach ( self::launch_set() as $language ) {
			$out[ $language ] = IARF_Public_Equivalents_V1::prefixed_url( home_url( '/' ), $language, $base['path'] );
		}
		return $out;
	}

	/**
	 * Return every equivalent of one canonical item ID.
	 *
	 * The decision is made from the stored row, never from a public response:
	 * a public response has the LMS projection markers stripped, so classifying
	 * it would advertise equivalents for an LMS-owned item that the router
	 * then refuses. The canonical row also replaces any decision an earlier
	 * caller made from a different shape of the same item.
	 *
	 * @param int $item_id Item identifier.
	 * @return array<string,string> Launch language => absolute prefixed URL.
	 */
	public static function for_item_id( int $item_id ): array {
		if ( $item_id < 1 ) {
			return array();
		}
		$rows = self::read_item_rows( array( $item_id ) );
		if ( ! isset( $rows[ $item_id ] ) ) {
			return array();
		}
		return self::decide_equivalents( $rows[ $item_id ], $item_id, true );
	}

	/**
	 * Return the primary content language of one item row.
	 *
	 * The activity card marks the item's own title and description with this
	 * tag when the reader asked for a language without published text.
	 *
	 * @param array<string,mixed> $item_row Canonical item row.
	 * @return string Primary language subtag, or an empty string for a non-content tag.
	 */
	public static function source_language( array $item_row ): string {
		return self::primary_language( (string) ( $item_row['language_code'] ?? '' ) );
	}

	/**
	 * Return the existing public item URL of one canonical item ID.
	 *
	 * @param int $item_id Item identifier.
	 * @return string Absolute bare URL, or an empty string when unavailable.
	 */
	public static function bare_url_for_id( int $item_id ): string {
		if ( $item_id < 1 ) {
			return '';
		}
		$rows = self::read_item_rows( array( $item_id ) );
		if ( ! isset( $rows[ $item_id ] ) ) {
			return '';
		}
		return self::bare_url( $rows[ $item_id ] );
	}

	/**
	 * Decide and memoise the equivalents of one item row.
	 *
	 * @param array<string,mixed> $item_row Item row or response-shaped item.
	 * @param int                 $item_id  Item identifier.
	 * @param bool                $recompute Whether the canonical row must win over a memo entry.
	 * @return array<string,string> Launch language => absolute prefixed URL.
	 */
	private static function decide_equivalents( array $item_row, int $item_id, bool $recompute = false ): array {
		if ( ! $recompute && array_key_exists( $item_id, self::$equivalents ) ) {
			return self::$equivalents[ $item_id ];
		}
		$localizations = self::read_published_localizations( array( $item_id ) );
		if ( array() === self::launch_set() || array() === $localizations ) {
			self::$equivalents[ $item_id ] = array();
			return self::$equivalents[ $item_id ];
		}
		self::$equivalents[ $item_id ] = self::equivalents_for_row( $item_row, $localizations[ $item_id ] ?? array() );
		return self::$equivalents[ $item_id ];
	}

	/**
	 * Return every equivalent for a list of item identifiers.
	 *
	 * @param array<int,mixed> $item_ids Item identifiers.
	 * @return array<int,array<string,string>> Item ID => launch language => absolute prefixed URL.
	 */
	public static function for_items( array $item_ids ): array {
		$result = self::for_items_with_lastmod( $item_ids );
		$urls   = array();
		foreach ( $result as $item_id => $languages ) {
			foreach ( $languages as $language => $entry ) {
				$urls[ $item_id ][ $language ] = $entry['url'];
			}
		}
		return $urls;
	}

	/**
	 * Return equivalents with the publication time used by the sitemap.
	 *
	 * @param array<int,mixed> $item_ids Item identifiers.
	 * @return array<int,array<string,array{url:string,lastmod:string}>> Grouped equivalents; empty on an unavailable read.
	 */
	public static function for_items_with_lastmod( array $item_ids ): array {
		return self::for_items_with_lastmod_result( $item_ids ) ?? array();
	}

	/**
	 * Resolve equivalents with publication times, telling a failed read from none.
	 *
	 * @param array<int,mixed> $item_ids Item identifiers.
	 * @return array<int,array<string,array{url:string,lastmod:string}>>|null Grouped equivalents, or null on an unavailable read.
	 */
	private static function for_items_with_lastmod_result( array $item_ids ): ?array {
		$launch = self::launch_set();
		if ( array() === $launch ) {
			return array();
		}
		$ids = array();
		foreach ( $item_ids as $item_id ) {
			$item_id = (int) $item_id;
			if ( $item_id > 0 ) {
				$ids[ $item_id ] = $item_id;
			}
		}
		if ( array() === $ids ) {
			return array();
		}
		$localizations = self::read_published_localization_result( array_values( $ids ) );
		if ( null === $localizations ) {
			return null;
		}
		if ( array() === $localizations ) {
			return array();
		}

		$candidates = array();
		foreach ( $localizations as $item_id => $rows ) {
			foreach ( $rows as $row ) {
				if ( self::published_row_has_text( $row ) && in_array( (string) ( $row['language_code'] ?? '' ), $launch, true ) ) {
					$candidates[ $item_id ] = true;
					break;
				}
			}
		}
		if ( array() === $candidates ) {
			return array();
		}

		$rows = self::read_item_rows( array_keys( $candidates ) );
		$out  = array();
		foreach ( $rows as $item_id => $item_row ) {
			$equivalents = self::equivalents_for_row( $item_row, $localizations[ $item_id ] ?? array(), true );
			if ( array() !== $equivalents ) {
				$out[ $item_id ] = $equivalents;
			}
		}
		return $out;
	}

	/**
	 * Return every current equivalent as one ordered list.
	 *
	 * Candidate items are selected once from the localizations table: only a
	 * published snapshot with a published title in a launch language can carry
	 * an equivalent. Each candidate is then resolved through the ordinary
	 * equivalence rules, so indexability, LMS ownership, the source language and
	 * the launch set are still decided in exactly one place.
	 *
	 * The list is ordered by item ID and then by launch order, so it paginates
	 * deterministically. It is memoised for the request and, when every read
	 * completed, kept under the public cache generation so the sitemap index,
	 * its count and its pages share one resolution. The decision reads no
	 * principal (see decide_item_index()), so the answer is the same for every
	 * viewer.
	 *
	 * @return list<array{item_id:int,language:string,url:string,lastmod:string}>
	 */
	public static function current_equivalents(): array {
		if ( null !== self::$current_equivalents ) {
			return self::$current_equivalents;
		}
		self::$current_equivalents = array();
		$launch                    = self::launch_set();
		if ( array() === $launch ) {
			return self::$current_equivalents;
		}

		$cache_key = function_exists( 'free_library_public_cache_key' ) ? free_library_public_cache_key( 'current_equivalents_v1', $launch ) : '';
		if ( '' !== $cache_key && function_exists( 'free_library_public_cache_get' ) ) {
			$cached = free_library_public_cache_get( $cache_key );
			if ( is_array( $cached ) ) {
				$entries = array();
				$valid   = true;
				foreach ( $cached as $entry ) {
					if ( ! is_array( $entry )
						|| ! is_int( $entry['item_id'] ?? null )
						|| ! is_string( $entry['language'] ?? null )
						|| ! is_string( $entry['url'] ?? null )
						|| ! is_string( $entry['lastmod'] ?? null ) ) {
						$valid = false;
						break;
					}
					$entries[] = array(
						'item_id'  => $entry['item_id'],
						'language' => $entry['language'],
						'url'      => $entry['url'],
						'lastmod'  => $entry['lastmod'],
					);
				}
				if ( $valid ) {
					self::$current_equivalents = $entries;
					return self::$current_equivalents;
				}
			}
		}

		$item_ids = self::read_equivalent_item_ids( $launch );
		if ( null === $item_ids ) {
			return self::$current_equivalents;
		}

		$list = array();
		foreach ( array_chunk( $item_ids, 100 ) as $chunk ) {
			$resolved = self::for_items_with_lastmod_result( $chunk );
			if ( null === $resolved ) {
				// A failed read is never a cached "no equivalents".
				return self::$current_equivalents;
			}
			foreach ( $chunk as $item_id ) {
				foreach ( ( $resolved[ $item_id ] ?? array() ) as $language => $entry ) {
					$list[] = array(
						'item_id'  => $item_id,
						'language' => (string) $language,
						'url'      => $entry['url'],
						'lastmod'  => $entry['lastmod'],
					);
				}
			}
		}
		self::$current_equivalents = $list;
		if ( '' !== $cache_key && function_exists( 'free_library_public_cache_set' ) ) {
			free_library_public_cache_set( $cache_key, $list );
		}
		return self::$current_equivalents;
	}

	/**
	 * Select the item IDs that carry a published localization in a launch language.
	 *
	 * This uses the same publication definition as the public batch reader: an
	 * immutable published snapshot, here additionally requiring a published
	 * title, because the equivalent page always presents one.
	 *
	 * @param list<string> $launch Launch languages in canonical order.
	 * @return list<int>|null Ordered item IDs, or null on an unavailable read.
	 */
	private static function read_equivalent_item_ids( array $launch ): ?array {
		global $wpdb;
		if ( array() === $launch ) {
			return array();
		}
		if ( ! is_object( $wpdb ) || ! class_exists( 'Free_Library_Database' ) ) {
			return null;
		}
		$table        = Free_Library_Database::instance()->get_table_name( 'item_localizations' );
		$placeholders = implode( ', ', array_fill( 0, count( $launch ), '%s' ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Only generated typed placeholders are interpolated; the table and every language are prepared.
		$query = $wpdb->prepare( "SELECT DISTINCT item_id FROM %i WHERE published_revision > 0 AND TRIM(COALESCE(published_title, '')) <> '' AND language_code IN ({$placeholders}) ORDER BY item_id ASC", array_merge( array( $table ), $launch ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Request-local bounded sitemap candidate read; the query is prepared above.
		$rows = $wpdb->get_results( $query, ARRAY_A );
		if ( ! is_array( $rows ) || ! empty( $wpdb->last_error ) ) {
			return null;
		}
		$ids  = array();
		$seen = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$item_id = (int) ( $row['item_id'] ?? 0 );
			if ( $item_id < 1 || isset( $seen[ $item_id ] ) ) {
				continue;
			}
			$seen[ $item_id ] = true;
			$ids[]            = $item_id;
		}
		return $ids;
	}

	/**
	 * Return the existing public item URL.
	 *
	 * @param array<string,mixed> $item_row Item row or response-shaped item.
	 * @return string Absolute bare URL, or an empty string when unavailable.
	 */
	public static function bare_url( array $item_row ): string {
		if ( function_exists( 'free_library_get_item_public_url' ) ) {
			return (string) free_library_get_item_public_url( $item_row );
		}
		if ( ! empty( $item_row['slug'] ) && function_exists( 'free_library_get_item_permalink' ) ) {
			return (string) free_library_get_item_permalink( (string) $item_row['slug'] );
		}
		return '';
	}

	/**
	 * Convert an absolute Library item URL into a home-relative prefixed path.
	 *
	 * @param string $url Absolute bare item URL.
	 * @return string Home-relative path, or an empty string when not an item URL.
	 */
	public static function home_relative_item_path( string $url ): string {
		$home_host = strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
		$url_host  = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		if ( '' === $home_host || $home_host !== $url_host ) {
			return '';
		}
		$home_path = untrailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );
		$url_path  = (string) wp_parse_url( $url, PHP_URL_PATH );
		if ( '' !== $home_path ) {
			if ( 0 !== strpos( $url_path, $home_path . '/' ) ) {
				return '';
			}
			$url_path = substr( $url_path, strlen( $home_path ) );
		}
		$url_path = ltrim( $url_path, '/' );
		if ( '' === $url_path || 0 !== strpos( $url_path, self::item_base_path() ) ) {
			return '';
		}
		return $url_path;
	}

	/**
	 * Return the home-relative Library item route prefix, for example `library/item/`.
	 *
	 * @return string Relative route prefix with a trailing slash, or an empty string.
	 */
	public static function item_base_path(): string {
		if ( ! function_exists( 'free_library_get_catalogue_url' ) || '' === (string) free_library_get_catalogue_url() ) {
			return '';
		}
		$catalogue_path = self::catalogue_path();
		return '' === $catalogue_path ? 'item/' : $catalogue_path . '/item/';
	}

	/**
	 * Decide the equivalents of one item from prepared public localizations.
	 *
	 * @param array<string,mixed>                          $item_row Item row or response-shaped item.
	 * @param list<array<string,mixed>>                    $rows     Published localization rows.
	 * @param bool                                         $with_lastmod Whether to retain publication times.
	 * @return array<string,array{url:string,lastmod:string}>|array<string,string>
	 */
	private static function equivalents_for_row( array $item_row, array $rows, bool $with_lastmod = false ): array {
		if ( array() === $rows ) {
			return array();
		}
		$base = self::equivalent_base( $item_row );
		if ( null === $base ) {
			return array();
		}
		$out = array();
		foreach ( self::launch_set() as $language ) {
			if ( $language === $base['source'] ) {
				continue;
			}
			$selected = self::published_row_for( $rows, $language );
			if ( null === $selected ) {
				continue;
			}
			$url = IARF_Public_Equivalents_V1::prefixed_url( home_url( '/' ), $language, $base['path'] );
			if ( $with_lastmod ) {
				$out[ $language ] = array(
					'url'     => $url,
					'lastmod' => self::publication_time( (string) ( $selected['published_at'] ?? '' ) ),
				);
			} else {
				$out[ $language ] = $url;
			}
		}
		return $out;
	}

	/**
	 * Decide the item-level part of the equivalence rule from a canonical row.
	 *
	 * Every gate here reads the row or the policy, never a translation:
	 * publication, LMS ownership, the public URL being the Library alias,
	 * indexability and a source language with content. These are access
	 * checks, so callers never cache their answer.
	 *
	 * @param array<string,mixed> $item_row Canonical item row.
	 * @return array{path:string,source:string}|null Home-relative item path and source language, or null when no equivalent can exist.
	 */
	private static function equivalent_base( array $item_row ): ?array {
		$item_id = (int) ( $item_row['id'] ?? 0 );
		if ( $item_id < 1 ) {
			return null;
		}
		if ( 'publish' !== (string) ( $item_row['status'] ?? 'publish' ) ) {
			return null;
		}
		$projection = Free_Library_LMS_Projection_Classifier::classify( $item_row );
		if ( in_array( $projection['kind'], array( 'owned', 'ambiguous' ), true ) ) {
			return null;
		}
		if ( ! function_exists( 'free_library_item_public_detail_indexability_result' ) || ! function_exists( 'free_library_get_item_permalink' ) ) {
			return null;
		}
		$bare_url = self::bare_url( $item_row );
		$alias    = ! empty( $item_row['slug'] ) ? free_library_get_item_permalink( (string) $item_row['slug'] ) : '';
		if ( '' === $bare_url || '' === $alias || untrailingslashit( $bare_url ) !== untrailingslashit( $alias ) ) {
			return null;
		}
		$indexability = free_library_item_public_detail_indexability_result( $item_row );
		if ( ! empty( $indexability['query_failed'] ) || empty( $indexability['indexable'] ) ) {
			return null;
		}
		$path = self::home_relative_item_path( $bare_url );
		if ( '' === $path ) {
			return null;
		}
		$source = self::primary_language( (string) ( $item_row['language_code'] ?? '' ) );
		if ( '' === $source ) {
			// An undetermined source language has no content language to
			// contrast with, so the shared helper prints no alternate and the
			// pages must not be served or listed.
			return null;
		}
		return array(
			'path'   => $path,
			'source' => $source,
		);
	}

	/**
	 * Read published localizations for a bounded item list.
	 *
	 * Each item ID is observed at most once per request. A failed read is not
	 * remembered as an empty result, so a later call can still retry it.
	 *
	 * @param array<int,mixed> $item_ids Item identifiers.
	 * @return array<int,list<array<string,mixed>>> Grouped rows; empty on an unavailable read.
	 */
	private static function read_published_localizations( array $item_ids ): array {
		return self::read_published_localization_result( $item_ids ) ?? array();
	}

	/**
	 * Read published localizations, telling a failed read from an empty one.
	 *
	 * @param array<int,mixed> $item_ids Item identifiers.
	 * @return array<int,list<array<string,mixed>>>|null Grouped rows, or null on an unavailable read.
	 */
	private static function read_published_localization_result( array $item_ids ): ?array {
		if ( ! class_exists( 'Free_Library_Localization_Service' ) ) {
			return null;
		}
		$wanted = array();
		foreach ( $item_ids as $item_id ) {
			$item_id = (int) $item_id;
			if ( $item_id > 0 ) {
				$wanted[ $item_id ] = $item_id;
			}
		}
		if ( array() === $wanted ) {
			return array();
		}

		$missing = array();
		foreach ( $wanted as $item_id ) {
			if ( ! isset( self::$localization_lookups[ $item_id ] ) ) {
				$missing[] = $item_id;
			}
		}
		if ( array() !== $missing ) {
			foreach ( $missing as $item_id ) {
				self::$localization_lookups[ $item_id ] = true;
			}
			$rows = null;
			try {
				$rows = ( new Free_Library_Localization_Service() )->read_public_localizations_batch( $missing );
			} catch ( Throwable $error ) {
				$rows = null;
			}
			if ( ! is_array( $rows ) ) {
				foreach ( $missing as $item_id ) {
					unset( self::$localization_lookups[ $item_id ] );
				}
				return null;
			}
			foreach ( $missing as $item_id ) {
				self::$localizations[ $item_id ] = is_array( $rows[ $item_id ] ?? null ) ? $rows[ $item_id ] : array();
			}
		}

		$out = array();
		foreach ( $wanted as $item_id ) {
			if ( ! empty( self::$localizations[ $item_id ] ) ) {
				$out[ $item_id ] = self::$localizations[ $item_id ];
			}
		}
		return $out;
	}

	/**
	 * Read canonical item rows for the supplied identifiers.
	 *
	 * Each item ID is observed at most once per request. A failed read is not
	 * remembered as an absent row, so a later call can still retry it.
	 *
	 * @param array<int,mixed> $item_ids Item identifiers.
	 * @return array<int,array<string,mixed>> Item ID => row.
	 */
	private static function read_item_rows( array $item_ids ): array {
		global $wpdb;
		$wanted = array();
		foreach ( $item_ids as $item_id ) {
			$item_id = (int) $item_id;
			if ( $item_id > 0 ) {
				$wanted[ $item_id ] = $item_id;
			}
		}
		if ( array() === $wanted ) {
			return array();
		}

		$missing = array();
		foreach ( $wanted as $item_id ) {
			if ( ! isset( self::$item_row_lookups[ $item_id ] ) ) {
				$missing[] = $item_id;
			}
		}
		if ( array() !== $missing && is_object( $wpdb ) && class_exists( 'Free_Library_Database' ) ) {
			foreach ( $missing as $item_id ) {
				self::$item_row_lookups[ $item_id ] = true;
			}
			$table        = Free_Library_Database::instance()->get_table_name( 'items' );
			$placeholders = implode( ', ', array_fill( 0, count( $missing ), '%d' ) );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Only generated typed placeholders are interpolated; the table and every ID are prepared.
			$query = $wpdb->prepare( "SELECT * FROM %i WHERE id IN ({$placeholders})", array_merge( array( $table ), $missing ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Request-local bounded public equivalents read; the query is prepared above.
			$rows = $wpdb->get_results( $query, ARRAY_A );
			if ( ! is_array( $rows ) || ! empty( $wpdb->last_error ) ) {
				foreach ( $missing as $item_id ) {
					unset( self::$item_row_lookups[ $item_id ] );
				}
				return array();
			}
			foreach ( $rows as $row ) {
				if ( is_array( $row ) && (int) ( $row['id'] ?? 0 ) > 0 ) {
					self::$item_rows[ (int) $row['id'] ] = $row;
				}
			}
		}

		$out = array();
		foreach ( $wanted as $item_id ) {
			if ( isset( self::$item_rows[ $item_id ] ) ) {
				$out[ $item_id ] = self::$item_rows[ $item_id ];
			}
		}
		return $out;
	}

	/**
	 * Check that a published localization carries public text.
	 *
	 * @param array<string,mixed> $row Public localization row.
	 * @return bool Whether the row carries text.
	 */
	private static function published_row_has_text( array $row ): bool {
		return '' !== trim( wp_strip_all_tags( (string) ( $row['title'] ?? '' ) ) )
			|| '' !== trim( wp_strip_all_tags( (string) ( $row['description'] ?? '' ) ) );
	}

	/**
	 * Format a stored publication time for a sitemap lastmod value.
	 *
	 * @param string $value Stored local time.
	 * @return string W3C value, or an empty string when absent.
	 */
	private static function publication_time( string $value ): string {
		$value = trim( $value );
		if ( '' === $value || '0000-00-00 00:00:00' === $value ) {
			return '';
		}
		$formatted = mysql2date( DATE_W3C, $value, false );
		return is_string( $formatted ) ? $formatted : '';
	}

	/**
	 * Return the lowercased primary language subtag.
	 *
	 * A tag that does not identify content — empty, `und`, `mul` or `zxx` —
	 * returns an empty string: the shared helper prints no alternate or language
	 * version for those, so no equivalent may exist either.
	 *
	 * @param string $language Language tag.
	 * @return string Primary subtag, or an empty string for a non-content tag.
	 */
	private static function primary_language( string $language ): string {
		if ( function_exists( 'free_library_normalize_language_code' ) ) {
			$language = (string) free_library_normalize_language_code( $language, 'und' );
		}
		$parts = explode( '-', strtolower( trim( $language ) ) );
		$code  = (string) $parts[0];
		return in_array( $code, array( '', 'und', 'mul', 'zxx' ), true ) ? '' : $code;
	}
}

if ( ! function_exists( 'free_library_public_content_languages' ) ) {
	/**
	 * Return the Library's enabled language-prefix launch set.
	 *
	 * @return list<string> Enabled prefix languages in canonical order.
	 */
	function free_library_public_content_languages(): array {
		return Free_Library_Public_Equivalents::launch_set();
	}
}

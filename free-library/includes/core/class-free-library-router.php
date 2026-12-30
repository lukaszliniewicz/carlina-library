<?php
/**
 * WordPress virtual routes, public metadata and synthetic page integration.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-free-library-own-works.php';

if ( ! class_exists( 'Free_Library_Author_Page_Rule' ) ) {
	require_once __DIR__ . '/class-free-library-author-page-rule.php';
}
if ( ! class_exists( 'Free_Library_Author_Identifiers' ) ) {
	require_once __DIR__ . '/class-free-library-author-identifiers.php';
}
if ( ! class_exists( 'Free_Library_Author_Addresses' ) ) {
	require_once __DIR__ . '/class-free-library-author-addresses.php';
}
if ( ! class_exists( 'Free_Library_Public_Equivalents' ) ) {
	require_once dirname( __DIR__ ) . '/class-free-library-public-equivalents.php';
}

if ( ! class_exists( 'Free_Library_Catalogue_Seed_Service' ) ) {
	require_once dirname( __DIR__ ) . '/services/class-free-library-catalogue-seed-service.php';
}

require_once __DIR__ . '/class-free-library-share-link-token.php';

/**
 * Integrate the current Library catalogue with the WordPress request lifecycle.
 */
class Free_Library_Router {
	/**
	 * Registered rewrite-rule version; a stored mismatch flushes once.
	 */
	const REWRITE_RULES_VERSION = 8;

	/**
	 * The prefix language of a served prefixed request: the listing, an item,
	 * the reader or My Library. The interface follows it.
	 *
	 * @var string|null
	 */
	private ?string $content_language = null;

	/**
	 * The item's own language when a prefixed item page shows it untranslated.
	 *
	 * Empty on every other request, including a prefixed equivalent, whose
	 * text is in the prefix language.
	 *
	 * @var string
	 */
	private string $item_text_language = '';

	/**
	 * The bare address a prefixed item request is sent to when that item has
	 * no page under the prefix, or an empty string.
	 *
	 * @var string
	 */
	private string $prefixed_item_redirect = '';

	/**
	 * Where the address of a merged record leads, or an empty string.
	 *
	 * @var string
	 */
	private string $former_author_redirect = '';

	/**
	 * The current request's router.
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Whether the explicit public presentation has been read this request.
	 *
	 * @var bool
	 */
	private static bool $public_presentation_memo_loaded = false;

	/**
	 * Request-local explicit public presentation projection.
	 *
	 * @var array{catalogue_name:string,catalogue_summary:string}|null
	 */
	private static ?array $public_presentation_memo = null;

	/**
	 * Request-local explicit public presentation projections by language.
	 *
	 * @var array<string,array{catalogue_name:string,catalogue_summary:string,display_language:string}|null>
	 */
	private static array $public_presentation_language_memo = array();

	/**
	 * Read public catalogue navigation without using WordPress's reserved page/s keys.
	 *
	 * @return array{page:int,filtered:bool}
	 */
	public static function catalogue_request_context(): array {
		$query       = wp_unslash( $_GET ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only catalogue navigation.
		$raw_page    = $query['fl_page'] ?? '1';
		$valid_page  = is_scalar( $raw_page ) && 1 === preg_match( '/\A[1-9][0-9]{0,8}\z/', (string) $raw_page );
		$filter_keys = array( 'q', 's', 'search_in', 'orderby', 'order', 'category', 'type', 'available_in', 'language', 'lang', 'include_recommendations', 'authors', 'whose' );
		return array(
			'page'     => $valid_page ? (int) $raw_page : 1,
			'filtered' => ! $valid_page || (bool) array_intersect( $filter_keys, array_keys( $query ) ),
		);
	}

	/**
	 * Return the request-local router.
	 *
	 * @return self
	 */
	public static function instance(): self {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Register the current route and metadata hooks.
	 */
	private function __construct() {
		add_filter( 'query_vars', array( $this, 'add_query_vars' ) );
		add_action( 'pre_get_posts', array( $this, 'override_main_query_for_item' ) );
		add_action( 'template_redirect', array( $this, 'maybe_redirect_unserved_prefixed_item' ), 0 );
		add_action( 'template_redirect', array( $this, 'maybe_redirect_former_author_address' ), 0 );
		add_action( 'template_redirect', array( $this, 'maybe_redirect_legacy_language' ), 1 );
		add_action( 'wp_head', array( $this, 'add_item_meta_tags' ), 1 );
		add_filter( 'iarf_theme_seo_document', array( $this, 'filter_seo_document' ), 30 );
		add_filter( 'pre_get_shortlink', array( $this, 'filter_virtual_shortlink' ), 10, 4 );
		add_filter( 'iarf_app_route_roots', array( $this, 'filter_app_route_roots' ) );
		add_filter( 'iarf_theme_language_versions', array( $this, 'filter_theme_language_versions' ), 10, 2 );
		add_filter( 'iarf_theme_served_review_item', array( $this, 'filter_theme_served_review_item' ), 10, 1 );
		add_filter( 'iarf_content_language', array( $this, 'filter_content_language' ) );
		add_filter( 'redirect_canonical', array( $this, 'filter_prefixed_redirect_canonical' ) );
		add_filter( 'pre_handle_404', array( $this, 'filter_missing_item_status' ) );
		add_filter( 'language_attributes', array( $this, 'filter_language_attributes' ), 20, 2 );
		add_filter( 'iarf_app_equivalent_url', array( $this, 'filter_app_equivalent_url' ), 10, 3 );
		add_filter( 'pre_get_document_title', array( $this, 'filter_neutral_document_title' ) );
		add_filter( 'iarf_theme_language_links', array( $this, 'filter_theme_language_links' ), 10, 2 );
		add_action( 'parse_request', array( $this, 'handle_prefixed_fallback' ) );
	}

	/**
	 * Return the language resolved for a prefixed item or listing request.
	 *
	 * @return string|null Prefix language, or null for every other route.
	 */
	public function content_language(): ?string {
		return $this->content_language;
	}

	/**
	 * Return the item's own language when a prefixed item page shows it untranslated.
	 *
	 * @return string The item's full language tag (for example en-GB), or an empty string.
	 */
	public function item_text_language(): string {
		return $this->item_text_language;
	}

	/**
	 * Answer a prefixed request with a plain 404.
	 *
	 * A 404 page belongs to the site, not to an equivalent: the document
	 * language, the language list and the document title must all fall back to
	 * the site's own defaults, so the resolved language is dropped first.
	 *
	 * @param WP_Query $query Current request query.
	 * @return void
	 */
	private function fail_prefixed_request( $query ): void {
		$this->content_language = null;
		$query->set_404();
		status_header( 404 );
	}

	/**
	 * Register virtual routes below the configured catalogue page.
	 *
	 * @return void
	 */
	public function init_rewrite(): void {
		$page_id = get_option( 'free_library_page_id', 0 );
		if ( $page_id ) {
			$page_slug = get_post_field( 'post_name', $page_id );
			if ( $page_slug ) {
				add_rewrite_rule( self::opds_rule( $page_slug ), 'index.php?' . FREE_LIBRARY_PREFIX . '_opds=$matches[1]', 'top' );
				add_rewrite_rule( self::shared_rule( $page_slug ), 'index.php?' . FREE_LIBRARY_PREFIX . '_shared=1', 'top' );
				add_rewrite_rule( self::invited_rule( $page_slug ), 'index.php?' . FREE_LIBRARY_PREFIX . '_invited=1', 'top' );
				add_rewrite_rule( self::sync_rule( $page_slug ), 'index.php?' . FREE_LIBRARY_PREFIX . '_sync=$matches[1]', 'top' );
				add_rewrite_rule( '^' . $page_slug . '/item/([^/]+)/?$', 'index.php?page_id=' . $page_id . '&' . FREE_LIBRARY_PREFIX . '_item_slug=$matches[1]', 'top' );
				add_rewrite_rule( '^' . $page_slug . '/edit-item/([^/]+)/?$', 'index.php?page_id=' . $page_id . '&' . FREE_LIBRARY_PREFIX . '_view=edit-item', 'top' );
				add_rewrite_rule( '^' . $page_slug . '/add-item/?$', 'index.php?page_id=' . $page_id . '&' . FREE_LIBRARY_PREFIX . '_view=add-item', 'top' );
				add_rewrite_rule( self::reader_rule( $page_slug ), 'index.php?page_id=' . $page_id . '&' . FREE_LIBRARY_PREFIX . '_view=reader&' . FREE_LIBRARY_PREFIX . '_reader_version_id=$matches[1]', 'top' );
				add_rewrite_rule( self::listen_rule( $page_slug ), 'index.php?page_id=' . $page_id . '&' . FREE_LIBRARY_PREFIX . '_view=listen&' . FREE_LIBRARY_PREFIX . '_reader_version_id=$matches[1]', 'top' );
				add_rewrite_rule( '^' . $page_slug . '/author/([^/]+)/?$', 'index.php?page_id=' . $page_id . '&' . FREE_LIBRARY_PREFIX . '_author_slug=$matches[1]', 'top' );
				add_rewrite_rule( '^' . $page_slug . '/collection/([^/]+)/?$', 'index.php?page_id=' . $page_id . '&' . FREE_LIBRARY_PREFIX . '_collection_slug=$matches[1]', 'top' );
				add_rewrite_rule( '^' . $page_slug . '/(collections|authors|folders|recommendations|manage|my-library)/?$', 'index.php?page_id=' . $page_id . '&' . FREE_LIBRARY_PREFIX . '_view=$matches[1]', 'top' );
				if ( Free_Library_Public_Equivalents::helper_ready() ) {
					$prefixes = self::prefix_pattern();
					add_rewrite_rule( '^(' . $prefixes . ')/' . $page_slug . '/item/([^/]+)/?$', 'index.php?page_id=' . $page_id . '&' . FREE_LIBRARY_PREFIX . '_item_slug=$matches[2]&' . FREE_LIBRARY_PREFIX . '_content_language=$matches[1]', 'top' );
					add_rewrite_rule( self::prefixed_listing_rule( $page_slug ), 'index.php?page_id=' . $page_id . '&' . FREE_LIBRARY_PREFIX . '_content_language=$matches[1]', 'top' );
					add_rewrite_rule( self::prefixed_reader_rule( $page_slug ), 'index.php?page_id=' . $page_id . '&' . FREE_LIBRARY_PREFIX . '_view=reader&' . FREE_LIBRARY_PREFIX . '_reader_version_id=$matches[2]&' . FREE_LIBRARY_PREFIX . '_content_language=$matches[1]', 'top' );
					add_rewrite_rule( self::prefixed_listen_rule( $page_slug ), 'index.php?page_id=' . $page_id . '&' . FREE_LIBRARY_PREFIX . '_view=listen&' . FREE_LIBRARY_PREFIX . '_reader_version_id=$matches[2]&' . FREE_LIBRARY_PREFIX . '_content_language=$matches[1]', 'top' );
					add_rewrite_rule( self::prefixed_view_rule( $page_slug ), 'index.php?page_id=' . $page_id . '&' . FREE_LIBRARY_PREFIX . '_view=$matches[2]&' . FREE_LIBRARY_PREFIX . '_content_language=$matches[1]', 'top' );
					// Last among the Library's rules. A `bottom` rule would come
					// after core's page rule, which matches any path, so it would
					// never see a path with more than one segment below the prefix.
					add_rewrite_rule( self::prefixed_fallback_rule( $page_slug ), 'index.php?' . FREE_LIBRARY_PREFIX . '_content_language=$matches[1]&' . FREE_LIBRARY_PREFIX . '_prefixed_fallback=1', 'top' );
				}
			}
		}
	}

	/**
	 * Address of the reading-app feed.
	 *
	 * @return string|null Null without a published catalogue page or pretty permalinks.
	 */
	public static function opds_url(): ?string {
		return self::app_url( 'opds' );
	}

	/**
	 * Address of the page that links open.
	 *
	 * @return string|null As opds_url().
	 */
	public static function shared_url(): ?string {
		return self::app_url( 'shared' );
	}

	/**
	 * Address of the page that invitations open.
	 *
	 * @return string|null As opds_url().
	 */
	public static function invited_url(): ?string {
		return self::app_url( 'invited' );
	}

	/**
	 * Address of reading-position sync.
	 *
	 * @return string|null As opds_url().
	 */
	public static function sync_url(): ?string {
		return self::app_url( 'sync' );
	}

	/**
	 * An address for reading apps below the catalogue page. Built from the page's
	 * slug, as the rewrite rules are, so it also holds for a catalogue page below
	 * another page.
	 *
	 * @param string $tree Path below the page.
	 */
	private static function app_url( string $tree ): ?string {
		$page_id = (int) get_option( 'free_library_page_id', 0 );
		$page    = $page_id > 0 ? get_post( $page_id ) : null;
		if ( ! $page || 'publish' !== $page->post_status || '' === $page->post_name || '' === (string) get_option( 'permalink_structure' ) ) {
			return null;
		}
		// Sites without URL rewriting have `index.php/` in front of every path.
		return home_url( '/' . ( $GLOBALS['wp_rewrite']->root ?? '' ) . $page->post_name . '/' . $tree . '/' );
	}

	/**
	 * The rewrite rule for the reading-app feed below the catalogue page.
	 *
	 * @param string $page_slug Catalogue page slug.
	 * @return string
	 */
	public static function opds_rule( string $page_slug ): string {
		return '^' . $page_slug . '/opds(?:/(.*))?$';
	}

	/**
	 * The rewrite rule for the page that links open, with what it shows below it.
	 *
	 * @param string $page_slug Catalogue page slug.
	 * @return string
	 */
	public static function shared_rule( string $page_slug ): string {
		return '^' . $page_slug . '/shared(?:/.*)?$';
	}

	/**
	 * The rewrite rule for the page that invitations open.
	 *
	 * @param string $page_slug Catalogue page slug.
	 * @return string
	 */
	public static function invited_rule( string $page_slug ): string {
		return '^' . $page_slug . '/invited(?:/.*)?$';
	}

	/**
	 * The rewrite rule for reading-position sync below the catalogue page.
	 *
	 * @param string $page_slug Catalogue page slug.
	 * @return string
	 */
	public static function sync_rule( string $page_slug ): string {
		return '^' . $page_slug . '/sync(?:/(.*))?$';
	}

	/**
	 * The rewrite rule that serves the reader below the catalogue page.
	 *
	 * @param string $page_slug Catalogue page slug.
	 * @return string
	 */
	public static function reader_rule( string $page_slug ): string {
		return '^' . $page_slug . '/reader/([0-9]+)/?$';
	}

	/**
	 * Whether this request is the reader's own address.
	 *
	 * Decided from the matched route, not from the query variables: those can
	 * be sent to any address, and only the reader's address starts the reader.
	 *
	 * @return bool
	 */
	public static function is_reader_document(): bool {
		global $wp;
		if ( is_admin() || is_404() || ! is_object( $wp ) || ! isset( $wp->matched_rule ) || ! is_string( $wp->matched_rule ) ) {
			return false;
		}
		$page_id   = absint( get_option( 'free_library_page_id', 0 ) );
		$page_slug = $page_id ? (string) get_post_field( 'post_name', $page_id ) : '';
		if ( '' === $page_slug ) {
			return false;
		}
		if ( self::reader_rule( $page_slug ) === $wp->matched_rule ) {
			return true;
		}
		// The prefixed reader is the reader only once its language was
		// accepted; an unlaunched or decoded prefix is a 404 (checked above).
		return Free_Library_Public_Equivalents::helper_ready()
			&& self::prefixed_reader_rule( $page_slug ) === $wp->matched_rule
			&& null !== self::instance()->content_language();
	}

	/**
	 * The rewrite rule that serves the reader under a language prefix.
	 *
	 * @param string $page_slug Catalogue page slug.
	 * @return string
	 */
	public static function prefixed_reader_rule( string $page_slug ): string {
		return '^(' . self::prefix_pattern() . ')/' . $page_slug . '/reader/([0-9]+)/?$';
	}

	/**
	 * The rewrite rule that serves the player of a recording. It is an ordinary
	 * page of the application: nothing of the reader's full screen applies.
	 *
	 * @param string $page_slug Catalogue page slug.
	 * @return string
	 */
	public static function listen_rule( string $page_slug ): string {
		return '^' . $page_slug . '/listen/([0-9]+)/?$';
	}

	/**
	 * The rewrite rule that serves the player under a language prefix.
	 *
	 * @param string $page_slug Catalogue page slug.
	 * @return string
	 */
	public static function prefixed_listen_rule( string $page_slug ): string {
		return '^(' . self::prefix_pattern() . ')/' . $page_slug . '/listen/([0-9]+)/?$';
	}

	/**
	 * The rewrite rule for the Library views served under a language prefix.
	 *
	 * My Library only: the interface follows the prefix and the member's own
	 * list is the same in every language.
	 *
	 * @param string $page_slug Catalogue page slug.
	 * @return string
	 */
	public static function prefixed_view_rule( string $page_slug ): string {
		return '^(' . self::prefix_pattern() . ')/' . $page_slug . '/(my-library)/?$';
	}

	/**
	 * Whether WordPress matched the prefixed reader or view rule for this request.
	 *
	 * @return bool
	 */
	private function matched_prefixed_view_rule(): bool {
		global $wp;
		if ( ! Free_Library_Public_Equivalents::helper_ready() || ! is_object( $wp ) || ! isset( $wp->matched_rule ) || ! is_string( $wp->matched_rule ) || '^(' !== substr( $wp->matched_rule, 0, 2 ) ) {
			return false;
		}
		$page_id   = absint( get_option( 'free_library_page_id', 0 ) );
		$page_slug = $page_id ? (string) get_post_field( 'post_name', $page_id ) : '';
		return '' !== $page_slug
			&& in_array( $wp->matched_rule, array( self::prefixed_reader_rule( $page_slug ), self::prefixed_listen_rule( $page_slug ), self::prefixed_view_rule( $page_slug ) ), true );
	}

	/**
	 * Return the prefix languages as a regex alternation.
	 *
	 * The rules cover every prefix language; the launch set is enforced at
	 * request time, so a launch-set change never needs a rules flush.
	 *
	 * @return string
	 */
	private static function prefix_pattern(): string {
		return implode( '|', IARF_Public_Equivalents_V1::PREFIX_LANGUAGES );
	}

	/**
	 * Return the rewrite rule for the language-prefixed catalogue listing.
	 *
	 * @param string $page_slug Catalogue page slug.
	 * @return string
	 */
	public static function prefixed_listing_rule( string $page_slug ): string {
		return '^(' . self::prefix_pattern() . ')/' . $page_slug . '/?$';
	}

	/**
	 * Return the rewrite rule for every other language-prefixed Library path.
	 *
	 * Registered after every other Library rule, so it sees only prefixed
	 * Library paths that no rule serves: authors, collections, the reader and
	 * the view roots. Items keep their own rule and its 404. The registration
	 * and the request check share this string, because WordPress reports the
	 * matched rule verbatim.
	 *
	 * @param string $page_slug Catalogue page slug.
	 * @return string
	 */
	public static function prefixed_fallback_rule( string $page_slug ): string {
		return '^(' . self::prefix_pattern() . ')/' . $page_slug . '/(.+)$';
	}

	/**
	 * Append the Library query variables to the WordPress filter payload.
	 *
	 * @param array<int|string,mixed> $vars Query variables after earlier filters.
	 * @return array<int|string,mixed>
	 */
	public function add_query_vars( $vars ) {
		$vars[] = FREE_LIBRARY_PREFIX . '_item_slug';
		$vars[] = FREE_LIBRARY_PREFIX . '_opds';
		$vars[] = FREE_LIBRARY_PREFIX . '_shared';
		$vars[] = FREE_LIBRARY_PREFIX . '_invited';
		$vars[] = FREE_LIBRARY_PREFIX . '_sync';
		$vars[] = FREE_LIBRARY_PREFIX . '_author_slug';
		$vars[] = FREE_LIBRARY_PREFIX . '_collection_slug';
		$vars[] = FREE_LIBRARY_PREFIX . '_view';
		$vars[] = FREE_LIBRARY_PREFIX . '_reader_version_id';
		$vars[] = FREE_LIBRARY_PREFIX . '_content_language';
		$vars[] = FREE_LIBRARY_PREFIX . '_prefixed_fallback';
		return $vars;
	}

	/**
	 * Read the language prefix from the request path.
	 *
	 * WordPress lets a query argument override a rewrite variable, so
	 * `?free_library_content_language=` on a bare item URL would otherwise turn
	 * it into a prefixed, indexable page. The path alone decides: its first
	 * segment must be exactly a lowercase prefix language, and the remainder
	 * must be the item route below the catalogue path. A query variable that is
	 * empty, different or absent changes nothing.
	 *
	 * @return string Prefix language, or an empty string.
	 */
	private function requested_content_language(): string {
		$request = $this->requested_prefix();
		return null === $request ? '' : $request['language'];
	}

	/**
	 * Read the language of a request for the prefixed listing itself.
	 *
	 * Like requested_content_language(), the path alone decides: it must be
	 * exactly `/<language>/<catalogue path>/`, with or without the final slash.
	 *
	 * @return string Prefix language, or an empty string.
	 */
	private function requested_listing_language(): string {
		$request = $this->requested_prefix();
		return null !== $request && '' === trim( $request['rest'], '/' ) ? $request['language'] : '';
	}

	/**
	 * Whether WordPress matched this request with the prefixed listing rule.
	 *
	 * @return bool
	 */
	private function matched_prefixed_listing_rule(): bool {
		global $wp;
		if ( ! Free_Library_Public_Equivalents::helper_ready() || ! is_object( $wp ) || ! isset( $wp->matched_rule ) || ! is_string( $wp->matched_rule ) || '^(' !== substr( $wp->matched_rule, 0, 2 ) ) {
			return false;
		}
		$page_id   = absint( get_option( 'free_library_page_id', 0 ) );
		$page_slug = $page_id ? (string) get_post_field( 'post_name', $page_id ) : '';
		return '' !== $page_slug && self::prefixed_listing_rule( $page_slug ) === $wp->matched_rule;
	}

	/**
	 * Split the request path into its prefix language and the path below the catalogue.
	 *
	 * @return array{language:string,rest:string}|null Null when the path is not a prefixed Library path.
	 */
	private function requested_prefix(): ?array {
		if ( ! Free_Library_Public_Equivalents::helper_ready() ) {
			return null;
		}
		$request_path = isset( $_SERVER['REQUEST_URI'] )
			? (string) wp_parse_url( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH )
			: '';
		if ( '' === $request_path ) {
			return null;
		}

		$home_path = untrailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );
		if ( '' !== $home_path ) {
			if ( 0 !== strpos( $request_path, $home_path . '/' ) ) {
				return null;
			}
			$request_path = substr( $request_path, strlen( $home_path ) );
		}
		$request_path = ltrim( $request_path, '/' );
		if ( '' === $request_path ) {
			return null;
		}

		$slash    = strpos( $request_path, '/' );
		$language = strtolower( false === $slash ? $request_path : substr( $request_path, 0, $slash ) );
		if ( ! in_array( $language, IARF_Public_Equivalents_V1::PREFIX_LANGUAGES, true ) ) {
			return null;
		}
		if ( false === $slash ) {
			return null;
		}

		$catalogue_path = Free_Library_Public_Equivalents::catalogue_path();
		if ( '' === $catalogue_path ) {
			return null;
		}
		$remainder = (string) substr( $request_path, $slash + 1 );
		if ( $remainder === $catalogue_path ) {
			return array(
				'language' => $language,
				'rest'     => '',
			);
		}
		// The boundary is the catalogue segment followed by `/`: `library` must
		// not match `libraryx`.
		if ( 0 !== strpos( $remainder, $catalogue_path . '/' ) ) {
			return null;
		}
		return array(
			'language' => $language,
			'rest'     => (string) substr( $remainder, strlen( $catalogue_path ) + 1 ),
		);
	}

	/**
	 * Resolve one published virtual entity through its existing read authority.
	 *
	 * @param WP_Query $query Current WordPress query.
	 * @return void
	 */
	public function override_main_query_for_item( $query ): void {
		if ( ! is_admin() && $query->is_main_query() ) {
			$item_slug        = get_query_var( FREE_LIBRARY_PREFIX . '_item_slug' );
			$author_slug      = get_query_var( FREE_LIBRARY_PREFIX . '_author_slug' );
			$collection_slug  = get_query_var( FREE_LIBRARY_PREFIX . '_collection_slug' );
			$view             = get_query_var( FREE_LIBRARY_PREFIX . '_view' );
			$listing_language = $this->requested_listing_language();
			if ( '' === $listing_language && $this->matched_prefixed_listing_rule() ) {
				// WordPress matches rules against the decoded path, so
				// `/p%6C/library/` reaches the listing rule without being a
				// prefixed listing. Like the fallback's decoded paths, a 404.
				$this->fail_prefixed_request( $query );
				return;
			}
			if ( '' !== $listing_language && ! $item_slug && ! $author_slug && ! $collection_slug && ! $view ) {
				// The prefixed listing is served in every launched language;
				// any other prefix is the same finite 404 as an item route.
				$catalogue_page = absint( get_option( 'free_library_page_id', 0 ) );
				if ( ! isset( Free_Library_Public_Equivalents::listing_urls()[ $listing_language ] ) ) {
					$this->fail_prefixed_request( $query );
				} elseif ( $catalogue_page > 0 && (int) $query->get( 'page_id' ) === $catalogue_page ) {
					$this->content_language = $listing_language;
				}
				return;
			}
			if ( $this->matched_prefixed_view_rule() ) {
				// The prefixed reader, player and My Library take their language from
				// the path, as the listing does: a decoded or unlaunched prefix
				// is the same finite 404.
				$view_language = $this->requested_content_language();
				if ( '' === $view_language || ! isset( Free_Library_Public_Equivalents::listing_urls()[ $view_language ] ) ) {
					$this->fail_prefixed_request( $query );
					return;
				}
				$this->content_language = $view_language;
			}
			$content_language = $this->requested_content_language();

			global $wpdb, $free_library_current_entity;
			$db_manager   = Free_Library_Database::instance();
			$entity_found = false;
			$share_token  = isset( $_GET['share_token'] ) ? (string) free_library_without_link_token( sanitize_text_field( wp_unslash( $_GET['share_token'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( '' !== $content_language ) {
				// A prefixed equivalent never forwards a share credential. The
				// item below is re-proved and any denial is a 404, not a shell.
				$share_token = '';
			}
			if ( '' !== $share_token ) {
				if ( function_exists( 'nocache_headers' ) ) {
					nocache_headers();
				}
				if ( ! defined( 'DONOTCACHEPAGE' ) ) {
					define( 'DONOTCACHEPAGE', true );
				}
			}

			if ( $item_slug ) {
				$items_table = $db_manager->get_table_name( 'items' );
				// A draft has a page for whoever may edit it. To anybody else it is an unknown address.
				$published = '' === $content_language && is_user_logged_in() ? '' : " AND status = 'publish'";
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The item table identifier is fixed by Free_Library_Database, the condition is one of two constants and the route slug is a typed placeholder.
				$item_query = $wpdb->prepare( "SELECT * FROM {$items_table} WHERE slug = %s{$published}", sanitize_title( $item_slug ) );
				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The route query is prepared immediately above with the sanitized slug.
				$item = $wpdb->get_row( $item_query, ARRAY_A );
				if ( $wpdb->last_error ) {
					$query->set_404();
					status_header( 404 );
					return;
				}
				if ( $item && 'publish' !== $item['status'] && ! Free_Library_Policy_Service::allows_publication_state( $item, (int) get_current_user_id() ) ) {
					$item = null;
				}
				if ( '' !== $content_language ) {
					if ( ! isset( Free_Library_Public_Equivalents::listing_urls()[ $content_language ] ) ) {
						// A language outside the launch set serves nothing, as
						// for its listing: a finite 404.
						$this->fail_prefixed_request( $query );
						return;
					}
					$language_pages = $item ? Free_Library_Public_Equivalents::language_pages( $item ) : array();
					if ( ! isset( $language_pages[ $content_language ] ) ) {
						// An unknown slug, or an unindexable, private or
						// LMS-owned item, has no page under a prefix. The bare
						// address decides, as for every other unserved prefixed
						// path, so this answer tells nothing the bare one would
						// not.
						$this->prefixed_item_redirect = $this->bare_target_for_prefixed_request();
						if ( '' === $this->prefixed_item_redirect ) {
							$this->fail_prefixed_request( $query );
						}
						return;
					}
					$this->content_language = $content_language;
					$equivalents            = Free_Library_Public_Equivalents::for_item( $item );
					if ( ! isset( $equivalents[ $content_language ] ) ) {
						// No translation in this language: the item's own text,
						// the interface in the prefix language, not indexed.
						// The full tag (en-GB), as the item read resolves it.
						$this->item_text_language = $this->source_language_for_item( $item );
					}
				}
				$metadata_view_decision = $item
					? Free_Library_Policy_Service::decide_item_metadata_view( $item, $share_token )
					: array( 'allowed' => false );
				// A mistyped or retired item address renders the Library's own
				// not-found view, answered with a 404 status in
				// filter_missing_item_status(). Core's canonical guess would
				// otherwise 301 it to the catalogue.
				$missing_item_entity = array(
					'type' => 'view',
					'data' => array(
						'view'    => 'item',
						'missing' => true,
					),
				);
				// A prefixed request reaches here only with an item that has a
				// page under the prefix; every other one has returned above.
				if ( ! $item ) {
					$free_library_current_entity = $missing_item_entity;
					$entity_found                = true;
				} elseif ( ! empty( $metadata_view_decision['allowed'] ) ) {
					$free_library_current_entity = array(
						'type' => 'item',
						'data' => $item,
					);
					$entity_found                = true;
				} else {
					if ( '' !== $content_language ) {
						$this->fail_prefixed_request( $query );
						return;
					}
					$projection = Free_Library_LMS_Projection_Classifier::classify( $item );
					if (
						( in_array( $projection['kind'], array( 'owned', 'ambiguous' ), true ) && (int) get_current_user_id() < 1 )
						|| Free_Library_Policy_Service::conceals_item( $item )
					) {
						// What an account is not let see does not exist for it,
						// and a public Library alias must not reveal a degraded or
						// unresolvable LMS projection, so it answers exactly
						// like an unknown address. The LMS owns any canonical
						// route once it is healthy again.
						$free_library_current_entity = $missing_item_entity;
						$entity_found                = true;
					} else {
						// Fragment-based secret links are intentionally invisible
						// to PHP. Render only the generic application shell; the
						// client must still prove access to the REST endpoint.
						$free_library_current_entity = array(
							'type' => 'view',
							'data' => array( 'view' => 'item' ),
						);
						$entity_found                = true;
					}
				}
			} elseif ( $author_slug ) {
				$authors_table = $db_manager->get_table_name( 'authors' );
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The author table identifier is fixed by Free_Library_Database; the route slug is a typed placeholder.
				$author_query = $wpdb->prepare( "SELECT * FROM {$authors_table} WHERE slug = %s", sanitize_title( $author_slug ) );
				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The route query is prepared immediately above with the sanitized slug.
				$author = $wpdb->get_row( $author_query, ARRAY_A );
				if ( $wpdb->last_error ) {
					$query->set_404();
					status_header( 404 );
					return;
				}
				// A merged record's address leads to the person who remains. A
				// living record with the same slug went first, above.
				$former_address = false;
				if ( ! $author ) {
					$former_id = Free_Library_Author_Addresses::find( sanitize_title( $author_slug ) );
					if ( null !== $former_id ) {
						$former_query = $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $authors_table, $former_id );
						// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared immediately above.
						$author         = $wpdb->get_row( $former_query, ARRAY_A );
						$former_address = (bool) $author;
					}
				}
				$author_has_public_work = false;
				if ( $author ) {
					$public_author_items_result = free_library_get_public_catalogue_items_for_seo_result(
						array(
							'author_id' => (int) $author['id'],
							'limit'     => 1,
							'top_level' => false,
						)
					);
					if ( $public_author_items_result['query_failed'] ) {
						$query->set_404();
						status_header( 404 );
						return;
					}
					$author_has_public_work = ! empty( $public_author_items_result['items'] );
					if ( ! $author_has_public_work && function_exists( 'free_library_get_author_lms_courses' ) ) {
						/**
						 * Optional host overrides remain unvalidated.
						 *
						 * @var mixed $author_lms_courses
						 */
						$author_lms_courses     = free_library_get_author_lms_courses( (int) $author['id'] );
						$author_has_public_work = is_array( $author_lms_courses ) && ! empty( $author_lms_courses );
					}
					if ( ! $author_has_public_work && ! free_library_is_editor_or_admin() ) {
						// In a catalogue for members, a member finds more than the public does.
						$author_has_public_work = free_library_current_user_has_member_access() && Free_Library_Policy_Service::finds_author( (int) $author['id'] );
					}
					if ( ! $author_has_public_work && ! free_library_is_editor_or_admin() ) {
						$author_has_entries = Free_Library_Author_Page_Rule::has_contents_entries( (int) $author['id'] );
						if ( is_wp_error( $author_has_entries ) ) {
							$query->set_404();
							status_header( 404 );
							return;
						}
						$author_has_public_work = $author_has_entries;
					}
				}
				if ( $author && ( $author_has_public_work || ( free_library_is_editor_or_admin() && Free_Library_Policy_Service::tells_of_author( (int) $author['id'] ) ) ) ) {
					if ( $former_address ) {
						// Only a visitor who may see the person learns where
						// they are now; others get the plain 404.
						$this->former_author_redirect = free_library_get_author_permalink( $author['slug'] );
						return;
					}
					$free_library_current_entity = array(
						'type' => 'author',
						'data' => self::author_as_shown( $author ),
					);
					$entity_found                = true;
				}
			} elseif ( $collection_slug ) {
				$collections_table = $db_manager->get_table_name( 'collections' );
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The collection table identifier is fixed by Free_Library_Database; the route slug is a typed placeholder.
				$collection_query = $wpdb->prepare( "SELECT * FROM {$collections_table} WHERE slug = %s", sanitize_title( $collection_slug ) );
				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The route query is prepared immediately above with the sanitized slug.
				$collection = $wpdb->get_row( $collection_query, ARRAY_A );
				if ( $wpdb->last_error ) {
					$query->set_404();
					status_header( 404 );
					return;
				}
				$collection_token_matches = $collection
					&& $share_token
					&& ! empty( $collection['sharing_token'] )
					&& hash_equals( (string) $collection['sharing_token'], $share_token );
				$can_read_collection      = $collection && function_exists( 'free_library_user_can_read_collection' )
					? free_library_user_can_read_collection( (int) $collection['id'] )
					: false;
				$is_open = $collection && 'public' === $collection['visibility']
					&& ( free_library_current_user_has_member_access()
						? true === Free_Library_Account_Reach::names_collection( (int) $collection['id'], (int) get_current_user_id() )
						: true === free_library_collection_is_open( (int) $collection['id'] ) );
				if ( $collection && ( $is_open || $collection_token_matches || $can_read_collection ) ) {
					$free_library_current_entity = array(
						'type' => 'collection',
						'data' => $collection,
					);
					$entity_found                = true;
				} elseif ( $collection || Free_Library_Account_Reach::is_limited() || Free_Library_Own_Works::are_kept() ) {
					// The page has to come, since a secret link is in the part of the
					// address that PHP does not see. To an account with a limit it is
					// the same whether or not there is such a collection, and so it is
					// for everybody with a shelf that somebody else keeps private.
					$hidden = Free_Library_Account_Reach::is_limited() || ! $collection || Free_Library_Own_Works::is_anothers( $collection );

					$free_library_current_entity = array(
						'type' => 'view',
						'data' => array( 'view' => 'collection' ) + ( $hidden ? array( 'missing' => true ) : array() ),
					);
					$entity_found                = true;
				}
			} elseif ( $view && in_array( $view, array( 'collections', 'authors', 'folders', 'recommendations', 'reader', 'listen' ) ) ) {
				$free_library_current_entity = array(
					'type' => 'view',
					'data' => array( 'view' => $view ),
				);
				if ( 'listen' === $view ) {
					$free_library_current_entity['data']['title'] = $this->listen_title( absint( get_query_var( FREE_LIBRARY_PREFIX . '_reader_version_id' ) ) );
				}
				$entity_found                = true;
			}

			if ( $entity_found ) {
				// The virtual entity uses a synthetic post ID. Core would
				// otherwise advertise /wp-json/wp/v2/pages/-1 as an alternate,
				// in the head and in the Link response header.
				add_filter( 'rest_queried_resource_route', '__return_empty_string' );
				remove_action( 'wp_head', 'rest_output_link_wp_head', 10 );
				remove_action( 'wp_head', 'wp_oembed_add_discovery_links', 10 );
				add_filter( 'the_posts', array( $this, 'setup_dummy_post' ), 10, 2 );
				add_filter( 'get_post_metadata', array( $this, 'filter_dummy_post_metadata' ), 10, 4 );
				add_filter( 'page_link', array( $this, 'filter_dummy_post_link' ), 10, 2 );
				add_filter( 'post_thumbnail_html', array( $this, 'filter_dummy_post_thumbnail_html' ), 10, 5 );
				add_filter( 'wp_get_attachment_image_src', array( $this, 'filter_dummy_attachment_src' ), 10, 4 );
			} elseif ( $author_slug || $collection_slug ) {
				$query->set_404();
				status_header( 404 );
			}
		}
	}

	/**
	 * Supply a synthetic page and the authorized initial data for React.
	 *
	 * @param WP_Post[] $posts Posts supplied by the main query.
	 * @param WP_Query  $query Current WordPress query.
	 * @return WP_Post[]
	 */
	public function setup_dummy_post( $posts, $query ): array {
		remove_filter( 'the_posts', array( $this, 'setup_dummy_post' ), 10 );
		global $free_library_current_entity, $free_library_initial_state, $free_library_item_read;

		if ( ! is_admin() && $query->is_main_query() && ! empty( $posts ) && ! empty( $free_library_current_entity ) ) {
			$entity_data                = $free_library_current_entity['data'];
			$entity_type                = $free_library_current_entity['type'];
			$free_library_initial_state = null;
			$free_library_item_read     = null;

			if ( 'item' === $entity_type ) {
				$item_request = new WP_REST_Request( 'GET', '/free-library/v1/items/' . $entity_data['id'] );
				$item_request->set_url_params( array( 'id' => $entity_data['id'] ) );
				$item_query_params = array();
				if ( null !== $this->content_language ) {
					// A prefixed request selects its language explicitly and never
					// forwards a share credential: the equivalent's language, or
					// the item's own where it has no translation in the prefix.
					$item_query_params['lang'] = '' !== $this->item_text_language ? $this->item_text_language : $this->content_language;
				} else {
					if ( isset( $_GET['share_token'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
						$item_query_params['share_token'] = free_library_without_link_token( sanitize_text_field( wp_unslash( $_GET['share_token'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
					}
					if ( isset( $_GET['lang'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
						$item_query_params['lang'] = sanitize_text_field( wp_unslash( $_GET['lang'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
					}
				}
				if ( is_user_logged_in() || isset( $item_query_params['share_token'] ) ) {
					// Never offered to the browser, so the root alone is all the page needs.
					$item_query_params['hierarchy'] = 'omit';
				}
				$item_request->set_query_params( $item_query_params );
				// The read the browser would make for this page, with its hierarchy, so an
				// anonymous first view can start from it. A hierarchy too large to print,
				// or one the read refuses, falls back to the root alone for the server's
				// own use and is not offered to the browser.
				$items_controller = new Free_Library_REST_Items_Controller();
				$response         = $items_controller->get_item( $item_request );
				$offer_item_read  = ! is_wp_error( $response ) && ! is_user_logged_in() && ! isset( $item_query_params['share_token'] );
				if ( ! is_wp_error( $response ) ) {
					$encoded = wp_json_encode( $response->get_data() );
					if ( ! is_string( $encoded ) || strlen( $encoded ) > 262144 ) {
						$offer_item_read = false;
						$response        = new WP_Error( 'free_library_item_seed_too_large', '', array( 'status' => 413 ) );
					}
				}
				if ( is_wp_error( $response ) && in_array( $response->get_error_code(), array( 'catalogue_hierarchy_limit', 'catalogue_output_limit', 'free_library_item_seed_too_large' ), true ) ) {
					$offer_item_read = false;
					$item_request->set_query_params( array_merge( $item_query_params, array( 'hierarchy' => 'omit' ) ) );
					$response = $items_controller->get_item( $item_request );
				}
				if ( is_wp_error( $response ) ) {
					if ( null !== $this->content_language ) {
						// A prefixed equivalent whose authorized read failed must
						// not print the target language over source text.
						$free_library_current_entity = null;
						$this->fail_prefixed_request( $query );
						return $posts;
					}
				} else {
					$initial_state = $response->get_data();
					if ( null !== $this->content_language && is_array( $initial_state ) ) {
						$resolved = sanitize_text_field( (string) ( $initial_state['resolved_language'] ?? '' ) );
						$wrong    = '' !== $this->item_text_language
							// The item's own text, asked for in its own full tag.
							? strtolower( $resolved ) !== strtolower( $this->item_text_language )
							: $resolved !== $this->content_language;
						if ( $wrong || ! empty( $initial_state['fallback_used'] ) ) {
							// The localized title and description are part of the
							// equivalent's contract; a fallback is not this page.
							$free_library_current_entity = null;
							$this->fail_prefixed_request( $query );
							return $posts;
						}
					}
					$free_library_initial_state = $initial_state;
					if ( $offer_item_read && is_array( $initial_state ) ) {
						// What the browser's own read of this page would ask and be answered.
						$free_library_item_read = array(
							'requested_language' => (string) ( $item_query_params['lang'] ?? '' ),
							'fresh_until'        => Free_Library_Catalogue_Seed_Service::fresh_until( $initial_state, time() ),
						);
					}
				}
			} elseif ( 'collection' === $entity_type ) {
				$collection_request = new WP_REST_Request( 'GET', '/free-library/v1/collections/slug/' . $entity_data['slug'] );
				$collection_request->set_url_params( array( 'slug' => $entity_data['slug'] ) );
				if ( isset( $_GET['share_token'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
					$collection_request->set_query_params( array( 'share_token' => free_library_without_link_token( sanitize_text_field( wp_unslash( $_GET['share_token'] ) ) ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				}
				$response = ( new Free_Library_REST_Collections_Controller() )->get_collection_by_slug( $collection_request );
				if ( ! is_wp_error( $response ) ) {
					$col_data = $response->get_data();
					$item_ids = is_array( $col_data ) && is_array( $col_data['items'] ?? null ) ? wp_list_pluck( $col_data['items'], 'id' ) : array();
					// Only the items-mode seed with one bounded item page is
					// consumed by the browser; other collections fetch normally.
					if ( is_array( $col_data ) && 'subcollections' !== ( $col_data['display_mode'] ?? '' ) && count( $item_ids ) <= 100 ) {
						$items = array();
						if ( ! empty( $item_ids ) ) {
							$items_req = new WP_REST_Request( 'GET', '/free-library/v1/items' );
							$items_req->set_query_params(
								array(
									'include'   => $item_ids,
									'per_page'  => 100,
									'hierarchy' => 'omit',
								)
							);
							$items_res = ( new Free_Library_REST_Items_Controller() )->get_items( $items_req );
							if ( ! is_wp_error( $items_res ) ) {
								$items = $items_res->get_data();
							}
						}
						$free_library_initial_state = array(
							'collection' => $col_data,
							'items'      => $items,
						);
					}
				}
			}

			$dummy_post                 = new stdClass();
			$dummy_post->ID             = -1;
			$dummy_post->post_status    = 'publish';
			$dummy_post->comment_status = 'closed';
			$dummy_post->ping_status    = 'closed';
			$dummy_post->post_type      = 'page';
			$dummy_post->filter         = 'raw';
			$dummy_post->post_password  = '';
			$dummy_post->post_parent    = $posts[0]->ID;
			$dummy_post->post_content   = '[' . FREE_LIBRARY_PREFIX . ']';

			if ( 'item' === $entity_type ) {
				$dummy_post->post_author  = $entity_data['author_id'];
				$dummy_post->post_date    = $entity_data['date_created'];
				$dummy_post->post_title   = $entity_data['title'];
				$dummy_post->post_excerpt = wp_trim_words( stripslashes( $entity_data['description'] ), 55 );
			} elseif ( 'author' === $entity_type ) {
				$dummy_post->post_author  = 1;
				$dummy_post->post_date    = $entity_data['date_created'];
				$dummy_post->post_title   = $entity_data['name'];
				$dummy_post->post_excerpt = wp_trim_words( stripslashes( $entity_data['bio'] ), 55 );
			} elseif ( 'collection' === $entity_type ) {
				$dummy_post->post_author = $entity_data['author_id'];
				$dummy_post->post_date   = $entity_data['date_created'];
				$dummy_post->post_title  = $entity_data['title'];
			} elseif ( 'view' === $entity_type ) {
				$dummy_post->post_author = 1;
				$dummy_post->post_date   = current_time( 'mysql' );
				$dummy_post->post_title  = self::says_missing( $entity_data ) ? __( 'Item not found', 'free-library' ) : ( $entity_data['title'] ?? ucwords( $entity_data['view'] ) );
			}
			// Keep virtual posts distinct from native page slugs. Theme
			// template routers commonly use is_page( 'slug' ); reusing an
			// entity slug here can otherwise select an unrelated page template.
			$entity_route_slug     = 'view' === $entity_type
				? (string) ( $entity_data['view'] ?? '' )
				: (string) ( $entity_data['slug'] ?? '' );
			$dummy_post->post_name = sanitize_title( 'free-library-' . $entity_type . '-' . $entity_route_slug );

			$posts                    = array( new WP_Post( $dummy_post ) );
			$query->is_singular       = true;
			$query->is_page           = true;
			$query->is_home           = false;
			$query->is_archive        = false;
			$query->post_count        = 1;
			$query->posts             = $posts;
			$query->queried_object    = $posts[0];
			$query->queried_object_id = $posts[0]->ID;
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The WordPress loop must expose this authorized synthetic page as its global post.
			$GLOBALS['post'] = $posts[0];
			wp_cache_set( $dummy_post->ID, $dummy_post, 'posts' );
		}
		return $posts;
	}

	/**
	 * Project thumbnail metadata for a synthetic page.
	 *
	 * @param mixed $value Earlier metadata filter result.
	 * @param mixed $object_id Raw requested post ID.
	 * @param mixed $meta_key Requested metadata key.
	 * @param mixed $single WordPress single-value flag.
	 * @return mixed
	 */
	public function filter_dummy_post_metadata( $value, $object_id, $meta_key, $single ) {
		global $free_library_current_entity;
		if ( -1 !== $object_id || empty( $free_library_current_entity ) ) {
			return $value;
		}
		if ( defined( 'ELEMENTOR_VERSION' ) && '_elementor_page_settings' === $meta_key ) {
			return array( 'template' => 'elementor_header_footer' );
		}

		$data = $free_library_current_entity['data'];
		$type = $free_library_current_entity['type'];

		if ( '_thumbnail_id' === $meta_key ) {
			if ( 'item' === $type ) {
				if ( ! empty( $data['thumbnail_path'] ) ) {
					return -1;
				}
			} elseif ( 'author' === $type ) {
				if ( ! empty( $data['photo_path'] ) ) {
					return -1;
				}
			}
		}
		return $value;
	}

	/**
	 * Return the authorized entity URL for a synthetic page.
	 *
	 * @param mixed $link Earlier page-link result.
	 * @param mixed $post_id Raw requested post ID.
	 * @return mixed
	 */
	public function filter_dummy_post_link( $link, $post_id ) {
		if ( -1 === $post_id ) {
			global $free_library_current_entity;
			if ( ! empty( $free_library_current_entity ) ) {
				if ( 'item' === $free_library_current_entity['type'] ) {
					return function_exists( 'free_library_get_item_public_url' )
						? free_library_get_item_public_url( $free_library_current_entity['data'] )
						: free_library_get_item_permalink( $free_library_current_entity['data']['slug'] );
				}
				if ( 'author' === $free_library_current_entity['type'] ) {
					return free_library_get_author_permalink( $free_library_current_entity['data']['slug'] );
				}
				if ( 'collection' === $free_library_current_entity['type'] ) {
					return free_library_get_collection_permalink( $free_library_current_entity['data']['slug'] );
				}
			}
		}
		return $link;
	}

	/**
	 * Stop core from resolving the synthetic post ID through get_post().
	 *
	 * WordPress rejects the negative ID used by Library virtual routes. Without
	 * this early result, wp_get_shortlink() retains that non-zero ID and then
	 * dereferences the null post returned by get_post().
	 *
	 * @param false|string $shortlink   Existing preempted shortlink.
	 * @param int          $id          Requested post ID.
	 * @param string       $context     Shortlink context.
	 * @param bool         $allow_slugs Whether post slugs may be used.
	 * @return false|string
	 */
	public function filter_virtual_shortlink( $shortlink, $id, $context, $allow_slugs ) {
		unset( $allow_slugs );

		global $free_library_current_entity;
		$is_virtual_request = -1 === (int) $id
			|| ( 'query' === $context && -1 === (int) get_queried_object_id() );
		if ( ! $is_virtual_request || empty( $free_library_current_entity ) ) {
			return $shortlink;
		}

		// An empty string is a deliberate preemption for non-canonical views.
		return $this->filter_dummy_post_link( '', -1 );
	}

	/**
	 * Render a synthetic thumbnail from the canonical managed primary path.
	 *
	 * @param mixed $html Earlier thumbnail HTML.
	 * @param mixed $post_id Raw requested post ID.
	 * @param mixed $post_thumbnail_id Unused WordPress thumbnail ID.
	 * @param mixed $size Unused requested image size.
	 * @param mixed $attr Unused requested attributes.
	 * @return mixed
	 */
	public function filter_dummy_post_thumbnail_html( $html, $post_id, $post_thumbnail_id, $size, $attr ) {
		if ( intval( $post_id ) !== -1 || ! empty( $html ) ) {
			return $html;
		}
		global $free_library_current_entity;
		if ( empty( $free_library_current_entity ) ) {
			return $html;
		}

		$data = $free_library_current_entity['data'];
		$type = $free_library_current_entity['type'];

		if ( 'item' === $type && ! empty( $data['thumbnail_path'] ) ) {
			return '<img src="' . esc_url( free_library_get_local_file_url( $data['thumbnail_path'] ) ) . '" alt="' . esc_attr( $data['title'] ) . '">';
		} elseif ( 'author' === $type && ! empty( $data['photo_path'] ) ) {
			return '<img src="' . esc_url( free_library_get_local_file_url( $data['photo_path'] ) ) . '" alt="' . esc_attr( $data['name'] ) . '">';
		}
		return $html;
	}

	/**
	 * Expose a synthetic attachment source from the canonical primary path.
	 *
	 * @param mixed $image Earlier attachment source result.
	 * @param mixed $attachment_id Raw requested attachment ID.
	 * @param mixed $size Unused requested image size.
	 * @param mixed $icon Unused icon flag.
	 * @return mixed
	 */
	public function filter_dummy_attachment_src( $image, $attachment_id, $size, $icon ) {
		if ( intval( $attachment_id ) !== -1 ) {
			return $image;
		}
		global $free_library_current_entity;
		if ( empty( $free_library_current_entity ) ) {
			return false;
		}

		$data = $free_library_current_entity['data'];
		$type = $free_library_current_entity['type'];

		if ( 'item' === $type && ! empty( $data['thumbnail_path'] ) ) {
			return array( free_library_get_local_file_url( $data['thumbnail_path'] ), 1200, 630, false );
		} elseif ( 'author' === $type && ! empty( $data['photo_path'] ) ) {
			return array( free_library_get_local_file_url( $data['photo_path'] ), 1200, 630, false );
		}
		return false;
	}

	/**
	 * Declare the Library catalogue page as an application route root.
	 *
	 * @param mixed $roots Roots declared by other products.
	 * @return array<int,array<string,mixed>>
	 */
	public function filter_app_route_roots( $roots ) {
		$roots   = is_array( $roots ) ? $roots : array();
		$page_id = absint( get_option( 'free_library_page_id', 0 ) );
		$page    = $page_id ? get_post( $page_id ) : null;
		if ( ! is_object( $page ) || 'page' !== $page->post_type || 'publish' !== $page->post_status ) {
			return $roots;
		}
		$path = get_page_uri( $page_id );
		if ( ! is_string( $path ) || '' === trim( $path ) ) {
			return $roots;
		}
		$roots[] = array(
			'owner'   => 'free-library',
			'path'    => trim( $path, '/' ),
			'page_id' => $page_id,
		);
		return $roots;
	}

	/**
	 * Report the language a prefixed product route resolved, or the language a
	 * bare item route's read resolved.
	 *
	 * @param mixed $language Incoming caller value.
	 * @return mixed Resolved route language, or the incoming value.
	 */
	public function filter_content_language( $language ) {
		if ( null !== $this->content_language ) {
			return $this->content_language;
		}
		// A bare item route reports the language its read resolved (a `?lang`
		// variant, or an item whose source is not English), so the document
		// language and the language control describe what the page shows.
		// ISO 639's special codes (undetermined, multiple, no linguistic
		// content, uncoded) name no language the control can match, so the
		// incoming value stands for them, as source_language_for_item() does
		// for `und`.
		global $free_library_current_entity, $free_library_initial_state;
		if (
			is_array( $free_library_current_entity )
			&& 'item' === ( $free_library_current_entity['type'] ?? '' )
			&& is_array( $free_library_initial_state )
		) {
			$resolved = sanitize_text_field( (string) ( $free_library_initial_state['resolved_language'] ?? '' ) );
			if (
				1 === preg_match( '/^[a-z]{2,3}(?:-[A-Za-z0-9]{2,8})*$/D', $resolved )
				&& ! in_array( strtok( $resolved, '-' ), array( 'und', 'mul', 'zxx', 'mis' ), true )
			) {
				return $resolved;
			}
		}
		return $language;
	}

	/**
	 * Keep a missing prefixed equivalent or Library entity a 404.
	 *
	 * Core's canonical redirect would otherwise guess a permalink from the
	 * catalogue page and answer a withdrawn or unknown translation, author,
	 * collection or hidden item with a 301 to the catalogue.
	 *
	 * @param mixed $redirect_url Proposed canonical redirect.
	 * @return mixed False on a prefixed or Library entity 404, else the incoming value.
	 */
	public function filter_prefixed_redirect_canonical( $redirect_url ) {
		if ( is_404() && '' !== $this->requested_content_language() ) {
			return false;
		}
		if ( is_404() && ( get_query_var( FREE_LIBRARY_PREFIX . '_item_slug' ) || get_query_var( FREE_LIBRARY_PREFIX . '_author_slug' ) || get_query_var( FREE_LIBRARY_PREFIX . '_collection_slug' ) ) ) {
			// An unknown or hidden author, collection or item stays a 404 at
			// its own address; a 301 to the catalogue hid the broken link.
			return false;
		}
		return $redirect_url;
	}

	/**
	 * Answer the not-found item view with a 404 status.
	 *
	 * The view renders the Library page so a reader can search from it, which
	 * gives the main query a post; core would then send 200. Crawlers and
	 * link checkers need the 404.
	 *
	 * @param mixed $preempt Earlier short-circuit decision.
	 * @return mixed True after sending the 404, else the incoming value.
	 */
	public function filter_missing_item_status( $preempt ) {
		if ( ! self::is_missing_item_view() ) {
			return $preempt;
		}
		status_header( 404 );
		nocache_headers();
		return true;
	}

	/**
	 * Whether the title of the page says that nothing is there. For an account
	 * with a limit it does not, since a secret link may still open the page, nor
	 * where people keep works to themselves.
	 *
	 * @param array<array-key,mixed> $data What the page shows.
	 */
	private static function says_missing( array $data ): bool {
		return ! empty( $data['missing'] ) && ! Free_Library_Account_Reach::is_limited() && ! Free_Library_Own_Works::are_kept();
	}

	/**
	 * Whether this request renders the view of a work or collection that is not there.
	 *
	 * @return bool
	 */
	public static function is_missing_item_view(): bool {
		global $free_library_current_entity;
		return is_array( $free_library_current_entity )
			&& 'view' === ( $free_library_current_entity['type'] ?? null )
			&& ! empty( $free_library_current_entity['data']['missing'] );
	}

	/**
	 * Replace the document language on a prefixed Library request.
	 *
	 * @param mixed  $output Language attribute markup.
	 * @param string $doctype Document type.
	 * @return mixed
	 */
	public function filter_language_attributes( $output, $doctype = 'html' ) {
		unset( $doctype );
		$output = (string) $output;
		if ( null === $this->content_language || ! Free_Library_Public_Equivalents::helper_ready() ) {
			return $output;
		}
		$meta        = IARF_Public_Equivalents_V1::language_meta( $this->content_language );
		$html_lang   = esc_attr( $meta['html_lang'] );
		$replacement = 'lang="' . $html_lang . '"';
		$count       = 0;
		$replaced    = preg_replace( '/\blang=("|\')[^"\']*\1/i', $replacement, $output, 1, $count );
		if ( is_string( $replaced ) && $count > 0 ) {
			return $replaced;
		}
		return '' === trim( $output ) ? $replacement : $replacement . ' ' . $output;
	}

	/**
	 * Supply language versions for an item page to the theme.
	 *
	 * @param mixed $versions Incoming versions.
	 * @param mixed $post_id  Queried entry ID.
	 * @return mixed
	 */
	public function filter_theme_language_versions( $versions, $post_id ) {
		unset( $post_id );
		global $free_library_current_entity, $free_library_initial_state;
		if ( empty( $free_library_current_entity ) || 'item' !== ( $free_library_current_entity['type'] ?? '' ) ) {
			return $versions;
		}
		$item_row = is_array( $free_library_current_entity['data'] ?? null ) ? $free_library_current_entity['data'] : array();
		$source   = $this->source_language_for_item( $item_row );
		$bare     = Free_Library_Public_Equivalents::bare_url( $item_row );
		$equivalents = Free_Library_Public_Equivalents::for_item( $item_row );
		if ( '' === $source || '' === $bare || array() === $equivalents || ! Free_Library_Public_Equivalents::helper_ready() ) {
			return $versions;
		}
		$current = '' !== $this->item_text_language ? $this->item_text_language : $this->content_language;
		if ( null === $current && is_array( $free_library_initial_state ) ) {
			$current = sanitize_text_field( (string) ( $free_library_initial_state['resolved_language'] ?? '' ) );
		}
		if ( null === $current || '' === $current ) {
			$current = $source;
		}
		return IARF_Public_Equivalents_V1::language_versions( $source, $bare, $equivalents, $current );
	}

	/**
	 * Name the Library item behind a translated item page served here, for
	 * the theme's reader suggestion form (review contract section 7.6).
	 *
	 * The theme gives this filter its own site item, or null, and reads
	 * exactly three string keys back: owner, ref and language. Another
	 * owner's item stands untouched. This answer is given for anyone on a
	 * page that serves a published translation of the item in a language
	 * that is not the item's own and not the English; whether a reader may
	 * suggest is the review routes' answer, never this filter's.
	 *
	 * @param mixed $item The theme's site item, or null.
	 * @return mixed The incoming item where another owner named one, the
	 *               Library's three keys on a translated item page, or null.
	 */
	public function filter_theme_served_review_item( $item ) {
		if ( null !== $item ) {
			return $item;
		}
		global $free_library_current_entity, $free_library_initial_state;
		if ( empty( $free_library_current_entity ) || 'item' !== ( $free_library_current_entity['type'] ?? '' ) ) {
			return null;
		}
		$item_row = is_array( $free_library_current_entity['data'] ?? null ) ? $free_library_current_entity['data'] : array();
		$item_id = (int) ( $item_row['id'] ?? 0 );
		if ( $item_id < 1 ) {
			return null;
		}
		// Only an `item` kind may be named: an owned course item is a
		// `course_item` (link) kind, whose suggestions belong to the course
		// workspace. A bare translated page can serve one, so the kind is
		// proved here on every branch, never assumed from the route.
		if ( ! class_exists( 'Free_Library_LMS_Projection_Classifier', false ) ) {
			return null;
		}
		$projection = Free_Library_LMS_Projection_Classifier::classify( $item_row );
		if ( ! in_array( (string) $projection['kind'], array( 'standalone', 'linked' ), true ) ) {
			return null;
		}
		$language = '';
		if ( '' === $this->item_text_language && null !== $this->content_language ) {
			$language = $this->content_language;
		} elseif ( null === $this->content_language && is_array( $free_library_initial_state ) && empty( $free_library_initial_state['fallback_used'] ) ) {
			$resolved = sanitize_text_field( (string) ( $free_library_initial_state['resolved_language'] ?? '' ) );
			if ( 1 === preg_match( '/^[a-z]{2,3}(?:-[A-Za-z0-9]{2,8})*$/D', $resolved ) ) {
				$language = $resolved;
			}
		}
		if ( '' === $language ) {
			return null;
		}
		$source = $this->source_language_for_item( $item_row );
		if ( '' === $source || 'en' === strtolower( (string) strtok( $language, '-' ) ) || strtolower( (string) strtok( $language, '-' ) ) === strtolower( (string) strtok( $source, '-' ) ) ) {
			return null;
		}
		if ( ! Free_Library_Public_Equivalents::helper_ready() || null === Free_Library_Public_Equivalents::published_text( $item_id, $language ) ) {
			return null;
		}
		return array(
			'owner'    => 'library',
			'ref'      => 'item.' . $item_id,
			'language' => $language,
		);
	}

	/**
	 * Link a Library page in every launched language for the theme's language control.
	 *
	 * The listing, an item page and My Library are served under each launched
	 * prefix with the interface in that language. A prefixed page with no
	 * translated content is not an equivalent and so not an hreflang
	 * alternate; these links let a visitor reach it. Links another product
	 * already set, and the alternates, are kept.
	 *
	 * @param mixed $links    Primary language tag => absolute URL.
	 * @param mixed $document The page's SEO document (unused).
	 * @return mixed
	 */
	public function filter_theme_language_links( $links, $document = array() ) {
		unset( $document );
		if ( ! is_array( $links ) || is_404() ) {
			return $links;
		}
		global $free_library_current_entity;
		if ( is_array( $free_library_current_entity ) && 'item' === ( $free_library_current_entity['type'] ?? '' ) ) {
			// Every launched language serves the item: translated where it
			// has a translation, otherwise its own text in that interface.
			$item_row = is_array( $free_library_current_entity['data'] ?? null ) ? $free_library_current_entity['data'] : array();
			$pages    = Free_Library_Public_Equivalents::language_pages( $item_row );
			$source   = Free_Library_Public_Equivalents::source_language( $item_row );
			$bare     = Free_Library_Public_Equivalents::bare_url( $item_row );
			if ( array() === $pages || '' === $source || '' === $bare ) {
				return $links;
			}
			$links += array( $source => $bare );
			if ( null !== $this->content_language ) {
				// Under a prefix, English (the site's own language) reads the
				// bare page too, so it is reachable whatever the item's language.
				// Not on the bare page, where the theme would mark it current.
				$links += array( $this->listing_source_language() => $bare );
			}
			return $links + $pages;
		}
		$library_page_id = absint( get_option( 'free_library_page_id', 0 ) );
		if ( 'my-library' === get_query_var( FREE_LIBRARY_PREFIX . '_view' ) && $library_page_id && is_page( $library_page_id ) ) {
			$urls     = Free_Library_Public_Equivalents::listing_urls();
			$bare_url = (string) free_library_get_catalogue_url();
			if ( array() === $urls || '' === $bare_url ) {
				return $links;
			}
			$my_library = array( $this->listing_source_language() => trailingslashit( $bare_url ) . 'my-library/' );
			foreach ( $urls as $language => $listing_url ) {
				$my_library[ $language ] = trailingslashit( $listing_url ) . 'my-library/';
			}
			return $links + $my_library;
		}
		if ( ! $this->is_listing_request() ) {
			return $links;
		}
		$urls     = Free_Library_Public_Equivalents::listing_urls();
		$bare_url = (string) free_library_get_catalogue_url();
		if ( array() === $urls || '' === $bare_url ) {
			return $links;
		}
		return $links + array( $this->listing_source_language() => $bare_url ) + $urls;
	}

	/**
	 * Whether this request renders the catalogue listing, bare or prefixed.
	 *
	 * @return bool
	 */
	private function is_listing_request(): bool {
		global $free_library_current_entity;
		$page_id = absint( get_option( 'free_library_page_id', 0 ) );
		return empty( $free_library_current_entity ) && $page_id > 0 && ! is_404() && is_page( $page_id );
	}

	/**
	 * Answer another product's equivalent request for one Library item URL.
	 *
	 * @param mixed $value    Existing value from another product.
	 * @param mixed $url      Local URL the caller could not map.
	 * @param mixed $language Requested prefix language.
	 * @return mixed
	 */
	public function filter_app_equivalent_url( $value, $url, $language ) {
		if ( is_string( $value ) && '' !== $value ) {
			return $value;
		}
		if ( ! is_string( $url ) || ! is_string( $language ) || '' === $language || ! Free_Library_Public_Equivalents::helper_ready() ) {
			return $value;
		}
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		$base = Free_Library_Public_Equivalents::item_base_path();
		$home_host = strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
		$url_host  = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		if ( '' === $base || '' === $home_host || $home_host !== $url_host ) {
			return $value;
		}
		$home_path = untrailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );
		if ( '' !== $home_path ) {
			if ( 0 !== strpos( $path, $home_path . '/' ) ) {
				return $value;
			}
			$path = substr( $path, strlen( $home_path ) );
		}
		$path = ltrim( $path, '/' );
		if ( 0 !== strpos( $path, $base ) ) {
			return $value;
		}
		$slug = trim( substr( $path, strlen( $base ) ), '/' );
		if ( '' === $slug || false !== strpos( $slug, '/' ) ) {
			return $value;
		}
		$item_row = $this->read_item_row_by_slug( rawurldecode( $slug ) );
		if ( array() === $item_row ) {
			return $value;
		}
		$equivalents = Free_Library_Public_Equivalents::for_item( $item_row );
		if ( ! isset( $equivalents[ strtolower( $language ) ] ) ) {
			return $value;
		}
		$fragment = wp_parse_url( $url, PHP_URL_FRAGMENT );
		return $equivalents[ strtolower( $language ) ] . ( is_string( $fragment ) && '' !== $fragment ? '#' . $fragment : '' );
	}

	/**
	 * Send an unserved prefixed Library path to its bare path, or answer 404.
	 *
	 * The redirect stays here because it needs `exit` after the headers.
	 *
	 * @param mixed $wp Current WordPress environment.
	 * @return void
	 */
	public function handle_prefixed_fallback( $wp ): void {
		$decision = $this->prefixed_fallback_decision( $wp );
		if ( null === $decision ) {
			// A request the fallback rule matched but this check cannot place
			// (the catalogue slug changed before the rules were flushed) would
			// otherwise fall through to the blog index; it is a 404 instead.
			if ( is_object( $wp ) && isset( $wp->query_vars ) && is_array( $wp->query_vars ) && ! empty( $wp->query_vars[ FREE_LIBRARY_PREFIX . '_prefixed_fallback' ] ) ) {
				$wp->query_vars = array( 'error' => '404' );
			}
			return;
		}
		if ( '' === $decision['redirect'] ) {
			// WordPress sends the 404 from the `error` query variable.
			$wp->query_vars = array( 'error' => '404' );
			return;
		}
		// Temporary, like other unserved pages on the site: these addresses may
		// be served in their language later, and a cached 301 would hide that.
		nocache_headers();
		wp_safe_redirect( $decision['redirect'], 302, 'Free Library' );
		exit;
	}

	/**
	 * Decide what an unserved prefixed Library path does.
	 *
	 * Only a request WordPress matched with the fallback rule qualifies, so the
	 * item and listing rules keep their own decisions. The target comes from
	 * the raw request path, never from query variables: WordPress also matches
	 * rules against the decoded path, so `/p%6C/library/x/` reaches the rule
	 * without being a prefixed path, and that is a 404. A launched language
	 * redirects to the same path without the prefix, keeping the query string
	 * without `lang`; any other prefix is a 404, like its item routes.
	 *
	 * @param mixed $wp Current WordPress environment.
	 * @return array{redirect:string}|null Redirect target, an empty target for a 404, or null when the fallback rule did not match.
	 */
	public function prefixed_fallback_decision( $wp ): ?array {
		// Every request passes here: leave anything without a prefixed match
		// before reading the catalogue page.
		if ( ! is_object( $wp ) || ! isset( $wp->matched_rule ) || ! is_string( $wp->matched_rule ) || '^(' !== substr( $wp->matched_rule, 0, 2 ) || ! Free_Library_Public_Equivalents::helper_ready() ) {
			return null;
		}
		$page_id   = absint( get_option( 'free_library_page_id', 0 ) );
		$page_slug = $page_id ? (string) get_post_field( 'post_name', $page_id ) : '';
		if ( '' === $page_slug ) {
			return null;
		}
		if ( self::prefixed_fallback_rule( $page_slug ) !== $wp->matched_rule ) {
			return null;
		}
		return array( 'redirect' => $this->bare_target_for_prefixed_request() );
	}

	/**
	 * The bare address of this prefixed Library request, or an empty string.
	 *
	 * The target comes from the raw request path, never from query variables:
	 * WordPress also matches rules against the decoded path, so `/p%6C/library/x/`
	 * matches a prefixed rule without being a prefixed path, and that has no
	 * target. A launched language gives the same path without the prefix,
	 * keeping the query string without `lang`; any other prefix has none.
	 *
	 * @return string Absolute bare URL, or an empty string for a 404.
	 */
	private function bare_target_for_prefixed_request(): string {
		$page_id   = absint( get_option( 'free_library_page_id', 0 ) );
		$page_slug = $page_id ? (string) get_post_field( 'post_name', $page_id ) : '';
		if ( '' === $page_slug ) {
			return '';
		}
		$raw_path  = isset( $_SERVER['REQUEST_URI'] )
			? (string) wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Raw path; percent-encoded octets must survive into the redirect target, which wp_safe_redirect() sanitises.
			: '';
		$home_path = untrailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );
		if ( '' !== $home_path ) {
			if ( 0 !== strpos( $raw_path, $home_path . '/' ) ) {
				return '';
			}
			$raw_path = substr( $raw_path, strlen( $home_path ) );
		}
		if ( 1 !== preg_match( '#' . self::prefixed_fallback_rule( $page_slug ) . '#', ltrim( $raw_path, '/' ), $matches ) ) {
			return '';
		}
		if ( ! isset( Free_Library_Public_Equivalents::listing_urls()[ $matches[1] ] ) ) {
			return '';
		}
		$target = home_url( '/' . Free_Library_Public_Equivalents::catalogue_path() . '/' . $matches[2] );
		$args   = (array) wp_unslash( $_GET ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only redirect that keeps the visitor's own query.
		unset( $args['lang'] );
		if ( array() !== $args ) {
			// Keys and values encoded exactly once (add_query_arg() writes both verbatim).
			$target .= '?' . http_build_query( $args, '', '&', PHP_QUERY_RFC3986 );
		}
		return $target;
	}

	/**
	 * Send the address of a merged record to the person who remains.
	 *
	 * @return void
	 */
	public function maybe_redirect_former_author_address(): void {
		if ( '' === $this->former_author_redirect ) {
			return;
		}
		if ( is_user_logged_in() ) {
			// What this reader may see is not everybody's answer.
			nocache_headers();
		}
		wp_safe_redirect( $this->former_author_redirect, 301, 'Free Library' );
		exit;
	}

	/**
	 * Send a prefixed item address that has no page under its prefix to the bare address.
	 *
	 * Temporary, like the fallback: the item may be translated or made public
	 * later, and a cached 301 would hide that.
	 *
	 * @return void
	 */
	public function maybe_redirect_unserved_prefixed_item(): void {
		if ( '' === $this->unserved_prefixed_item_redirect() ) {
			return;
		}
		nocache_headers();
		wp_safe_redirect( $this->prefixed_item_redirect, 302, 'Free Library' );
		exit;
	}

	/**
	 * The bare address this prefixed item request is sent to, or an empty string.
	 *
	 * @return string
	 */
	public function unserved_prefixed_item_redirect(): string {
		return $this->prefixed_item_redirect;
	}


	/**
	 * Redirect a legacy `?lang` request on a bare item page.
	 *
	 * Only anonymous GET/HEAD requests without a share credential are eligible.
	 * Every other request renders as before and relies on the SEO document.
	 *
	 * @return void
	 */
	public function maybe_redirect_legacy_language(): void {
		$target = $this->legacy_language_redirect_target();
		if ( null === $target ) {
			return;
		}
		wp_safe_redirect( $target, 301 );
		exit;
	}

	/**
	 * Decide the legacy `?lang` redirect target for the current request.
	 *
	 * @return string|null Absolute target, or null when the request renders.
	 */
	public function legacy_language_redirect_target(): ?string {
		if ( null !== $this->content_language || is_404() ) {
			return null;
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		if ( ! in_array( $method, array( 'GET', 'HEAD' ), true ) ) {
			return null;
		}
		if ( is_user_logged_in() || isset( $_GET['share_token'] ) || ! isset( $_GET['lang'] ) || ! is_string( $_GET['lang'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return null;
		}
		global $free_library_current_entity;
		if ( empty( $free_library_current_entity ) || 'item' !== ( $free_library_current_entity['type'] ?? '' ) ) {
			return null;
		}
		$item_row = is_array( $free_library_current_entity['data'] ?? null ) ? $free_library_current_entity['data'] : array();
		$launch   = Free_Library_Public_Equivalents::launch_set();
		$raw      = sanitize_text_field( wp_unslash( $_GET['lang'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$primary  = strtolower( (string) strtok( $raw, '-' ) );
		$source   = $this->source_language_for_item( $item_row );
		$target   = '';
		if ( '' !== $source && $primary === strtolower( (string) strtok( $source, '-' ) ) ) {
			$target = Free_Library_Public_Equivalents::bare_url( $item_row );
		} elseif ( in_array( $primary, $launch, true ) ) {
			$equivalents = Free_Library_Public_Equivalents::for_item( $item_row );
			$target      = $equivalents[ $primary ] ?? '';
		}
		if ( '' === $target ) {
			return null;
		}
		// The target host is fixed by the equivalent, so the remaining arguments
		// travel exactly as the visitor sent them: encode each value once and
		// never sanitise it. add_query_arg() inserts values without encoding, so
		// `ref=a%26b%3Dc`, `%2541` and `a+b` would otherwise split, empty or
		// gain a space.
		$args = (array) wp_unslash( $_GET ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		unset( $args['lang'] );
		if ( array() !== $args ) {
			$target = add_query_arg( rawurlencode_deep( $args ), $target );
		}
		return $target;
	}

	/**
	 * Supply the neutral document title for a Library page.
	 *
	 * The neutral printer prints no `<title>`; this filter is the only title
	 * source on that path. An item page and a private item shell both take the
	 * title the theme path gives them: a shell carries the catalogue name, never
	 * the bare site name.
	 *
	 * @param mixed $title Incoming document title.
	 * @return mixed
	 */
	public function filter_neutral_document_title( $title ) {
		if ( function_exists( 'iarf_theme_get_seo_document' ) ) {
			return $title;
		}
		global $free_library_current_entity;
		if ( empty( $free_library_current_entity ) ) {
			return $title;
		}
		$type          = (string) ( $free_library_current_entity['type'] ?? '' );
		$data          = is_array( $free_library_current_entity['data'] ?? null ) ? $free_library_current_entity['data'] : array();
		$is_view_shell = 'view' === $type;
		if ( 'item' !== $type && ! $is_view_shell ) {
			return $title;
		}
		$document = $this->neutral_seo_document();
		$resolved = $document['document_title'] ?? null;
		return is_string( $resolved ) && '' !== $resolved ? $resolved : $title;
	}

	/**
	 * Return the request-local neutral SEO document for the current page.
	 *
	 * @return array<string,mixed>
	 */
	private function neutral_seo_document(): array {
		$document = $this->filter_seo_document(
			array(
				'site_name' => get_bloginfo( 'name' ),
				'robots'    => array(
					'noindex'  => false,
					'nofollow' => false,
				),
				'schema'    => array(),
			)
		);
		return $document;
	}

	/**
	 * What the player's page is called: the recording's item for somebody who
	 * may listen to it, "Listen" for anybody else.
	 *
	 * @param int $version_id Version in the address.
	 */
	private function listen_title( int $version_id ): string {
		global $wpdb;
		$title = __( 'Listen', 'free-library' );
		if ( $version_id < 1 || ! class_exists( 'Free_Library_Version_Navigation_Service' ) ) {
			return $title;
		}
		$version = ( new Free_Library_Version_Navigation_Service() )->authorize_version( $version_id );
		if ( is_wp_error( $version ) || '' === free_library_audio_format_for_version( $version ) ) {
			return $title;
		}
		$item  = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Free_Library_Database::instance()->get_table_name( 'items' ), (int) $version->item_id ), ARRAY_A );
		$named = is_array( $item ) ? trim( (string) ( $item['title'] ?? '' ) ) : '';
		return '' !== $named ? $named : $title;
	}

	/**
	 * Read one published item row by slug for an integration lookup.
	 *
	 * @param string $slug Item slug.
	 * @return array<string,mixed> Item row, or an empty array.
	 */
	private function read_item_row_by_slug( string $slug ): array {
		global $wpdb;
		$slug = sanitize_title( $slug );
		if ( '' === $slug || ! is_object( $wpdb ) ) {
			return array();
		}
		$items_table = Free_Library_Database::instance()->get_table_name( 'items' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The item table identifier is fixed by Free_Library_Database; the slug remains a typed placeholder.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$items_table} WHERE slug = %s AND status = 'publish'", $slug ), ARRAY_A );
		if ( ! is_array( $row ) || ! empty( $wpdb->last_error ) ) {
			return array();
		}
		return $row;
	}

	/**
	 * Return the normalized source language of one item row.
	 *
	 * @param array<string,mixed> $item_row Item row.
	 * @return string Source language, or an empty string.
	 */
	private function source_language_for_item( array $item_row ): string {
		$source = function_exists( 'free_library_normalize_language_code' )
			? (string) free_library_normalize_language_code( (string) ( $item_row['language_code'] ?? '' ), 'und' )
			: (string) ( $item_row['language_code'] ?? '' );
		return in_array( $source, array( '', 'und' ), true ) ? '' : $source;
	}

	/**
	 * Emit the Library fallback metadata when the host theme does not own it.
	 *
	 * @return void
	 */
	public function add_item_meta_tags(): void {
		if ( function_exists( 'iarf_theme_get_seo_document' ) ) {
			return;
		}
		global $free_library_current_entity;
		if ( is_admin() ) {
			return;
		}

		$library_page_id = 0;
		if ( empty( $free_library_current_entity ) ) {
			$library_page_id = absint( get_option( 'free_library_page_id', 0 ) );
			if ( ! $library_page_id || ! is_page( $library_page_id ) ) {
				return;
			}
			$type = 'catalogue';
			$data = array();
		} else {
			$type = $free_library_current_entity['type'];
			$data = $free_library_current_entity['data'];
		}
		$presentation = $this->public_presentation();

		// The neutral printer owns the same document as the theme filter. It
		// prints no <title>; pre_get_document_title supplies that. A listing
		// with language versions prints that document too, so its alternates,
		// robots and Open Graph locale match the theme path.
		$listing_languages = 'catalogue' === $type && array() !== Free_Library_Public_Equivalents::listing_urls();
		if ( ( 'item' === $type || $listing_languages ) && Free_Library_Public_Equivalents::helper_ready() ) {
			$document = $this->neutral_seo_document();
			if ( $listing_languages && empty( $document['image']['url'] ) && function_exists( 'get_site_icon_url' ) ) {
				// The listing keeps the site icon the generic path gave it.
				$document['image'] = array( 'url' => (string) get_site_icon_url( 512 ) );
			}
			remove_action( 'wp_head', 'rel_canonical' );
			echo "\n<!-- Free Library SEO Tags -->\n";
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The shared printer escapes every value it emits.
			echo IARF_Public_Equivalents_V1::render_head( $document );
			echo "<!-- End Free Library Tags -->\n\n";
			return;
		}

		$title          = '';
		$description    = '';
		$image_url      = '';
		$page_url       = '';
		$should_noindex = false;

		if ( 'catalogue' === $type ) {
			$page_title  = get_the_title( $library_page_id );
			$title       = $page_title ? $page_title : free_library_product_name();
			$description = get_post_field( 'post_excerpt', $library_page_id );
			if ( ! $description ) {
				$description = is_array( $presentation ) ? $presentation['catalogue_summary'] : __( 'Explore public books, articles, reports, recordings, and learning resources on freedom of religion or belief.', 'free-library' );
			}
			$catalogue_document = $this->filter_catalogue_seo_document( array(), $library_page_id );
			$page_url           = $catalogue_document['canonical'] ?? '';
			$should_noindex     = $catalogue_document['robots']['noindex'] ?? true;
			remove_action( 'wp_head', 'rel_canonical' );
			if ( $page_url ) {
				echo '<link rel="canonical" href="' . esc_url( $page_url ) . '">' . "\n";
			}
		} elseif ( 'item' === $type ) {
			$title       = stripslashes( $data['title'] );
			$description = wp_trim_words( strip_tags( stripslashes( $data['description'] ) ), 55, '...' );
			$page_url    = function_exists( 'free_library_get_item_public_url' )
				? free_library_get_item_public_url( $data )
				: free_library_get_item_permalink( $data['slug'] );

			$projection = Free_Library_LMS_Projection_Classifier::classify( $data );
			if ( in_array( $projection['kind'], array( 'owned', 'ambiguous' ), true ) && ! $page_url ) {
				$should_noindex = true;
			}

			$item_indexability = free_library_item_public_detail_indexability_result( $data );
			if ( ! empty( $item_indexability['query_failed'] ) ) {
				// A failed indexability check must not produce crawlable
				// metadata or an apparently authoritative canonical URL.
				$should_noindex = true;
				$page_url       = '';
			} elseif ( empty( $item_indexability['indexable'] ) ) {
				$should_noindex = true;
			}

			$image_url = $this->get_entity_image_url( $type, $data );
		} elseif ( 'author' === $type ) {
			$title       = stripslashes( $data['name'] );
			$description = wp_trim_words( strip_tags( stripslashes( $data['bio'] ) ), 55, '...' );
			$credit      = class_exists( 'Free_Library_People_Lookup' ) ? ( new Free_Library_People_Lookup() )->credits( (int) ( $data['id'] ?? 0 ) ) : array();
			$credit_line = class_exists( 'Free_Library_People_Lookup' ) ? Free_Library_People_Lookup::credit_line( $credit['bio_credit'] ?? null ) : '';
			if ( '' !== $credit_line ) {
				$description .= ' ' . $credit_line;
			}
			$page_url    = free_library_get_author_permalink( $data['slug'] );

			$image_url = $this->get_entity_image_url( $type, $data );

			$author_lms_courses = function_exists( 'free_library_get_author_lms_courses' )
				? free_library_get_author_lms_courses( (int) ( $data['id'] ?? 0 ) )
				: array();
			$should_noindex     = empty( $author_lms_courses )
				&& ! Free_Library_Author_Page_Rule::is_indexable( (int) ( $data['id'] ?? 0 ) );
		} elseif ( 'collection' === $type ) {
			$title       = stripslashes( $data['title'] );
			$description = wp_trim_words( strip_tags( stripslashes( $data['description'] ) ), 55, '...' );
			$page_url    = free_library_get_collection_permalink( $data['slug'] );
		} elseif ( 'view' === $type ) {
			$view           = sanitize_key( $data['view'] ?? '' );
			$should_noindex = ! in_array( $view, array( 'authors', 'collections' ), true );
			if ( ! $should_noindex ) {
				$title       = 'authors' === $view ? __( 'Library authors', 'free-library' ) : __( 'Library collections', 'free-library' );
				$description = $this->configured_presentation_description( $type, $title, $data, $presentation );
				if ( null === $description ) {
					/* translators: 1: entity kind (authors or collections), 2: Library name. */
					$description = sprintf( __( 'Browse %1$s in the %2$s.', 'free-library' ), 'authors' === $view ? __( 'authors', 'free-library' ) : __( 'collections', 'free-library' ), free_library_product_name() );
				}
				$page_url = trailingslashit( free_library_get_catalogue_url() ) . $view . '/';
			}
		}

		if ( '' === trim( wp_strip_all_tags( (string) $description ) ) ) {
			$configured_description = $this->configured_presentation_description( $type, $title, $data, $presentation );
			if ( null !== $configured_description ) {
				$description = $configured_description;
			}
		}
		$is_configured_index_view = 'view' === $type
			&& is_array( $presentation )
			&& in_array( sanitize_key( $data['view'] ?? '' ), array( 'authors', 'collections' ), true );
		$open_graph_type          = 'catalogue' === $type || $is_configured_index_view ? 'website' : 'article';

		if ( empty( $image_url ) && function_exists( 'get_site_icon_url' ) ) {
			$image_url = get_site_icon_url( 512 );
		}

		echo "\n<!-- Free Library SEO Tags -->\n";
		if ( $should_noindex ) {
			echo '<meta name="robots" content="noindex, nofollow" />' . "\n";
		}
		if ( ! empty( $description ) ) {
			echo '<meta name="description" content="' . esc_attr( $description ) . '" />' . "\n";
		}
		if ( '' !== trim( (string) $title ) ) {
			echo '<meta property="og:title" content="' . esc_attr( $title ) . '" />' . "\n";
		}
		if ( ! empty( $description ) ) {
			echo '<meta property="og:description" content="' . esc_attr( $description ) . '" />' . "\n";
		}
		if ( '' !== trim( (string) $page_url ) ) {
			echo '<meta property="og:url" content="' . esc_url( $page_url ) . '" />' . "\n";
		}
		echo '<meta property="og:type" content="' . esc_attr( $open_graph_type ) . '" />' . "\n";
		echo '<meta property="og:site_name" content="' . esc_attr( get_bloginfo( 'name' ) ) . '" />' . "\n";
		if ( ! empty( $image_url ) ) {
			echo '<meta property="og:image" content="' . esc_url( $image_url ) . '" />' . "\n";
		}
		if ( '' !== trim( (string) $title ) || ! empty( $description ) ) {
			echo '<meta name="twitter:card" content="summary_large_image" />' . "\n";
		}
		if ( '' !== trim( (string) $title ) ) {
			echo '<meta name="twitter:title" content="' . esc_attr( $title ) . '" />' . "\n";
		}
		if ( ! empty( $description ) ) {
			echo '<meta name="twitter:description" content="' . esc_attr( $description ) . '" />' . "\n";
		}
		if ( ! empty( $image_url ) ) {
			echo '<meta name="twitter:image" content="' . esc_url( $image_url ) . '" />' . "\n";
		}
		echo "<!-- End Free Library Tags -->\n\n";
	}

	/**
	 * Contribute entity metadata to the theme-owned SEO document.
	 *
	 * @param array<string,mixed> $document Theme document.
	 * @return array<string,mixed>
	 */
	public function filter_seo_document( $document ): array {
		global $free_library_current_entity, $free_library_initial_state, $wpdb;
		if ( empty( $free_library_current_entity ) ) {
			$library_page_id = absint( get_option( 'free_library_page_id', 0 ) );
			if ( ! $library_page_id || ! is_page( $library_page_id ) ) {
				return $document;
			}
			if ( 'my-library' === get_query_var( FREE_LIBRARY_PREFIX . '_view' ) ) {
				// A member's own page, bare or under a prefix: not indexed, and
				// without the catalogue's canonical or language alternates, which
				// would send the theme's language forwarder to a listing.
				unset( $document['alternates'] );
				// The tab keeps the catalogue's title, as before (the app does not
				// retitle the page when a member moves on within it); under a
				// prefix, the catalogue heading where that is translated.
				$title = (string) get_the_title( $library_page_id );
				if ( null !== $this->content_language ) {
					$translated = $this->public_presentation_for_request_language();
					$stored     = $this->public_presentation();
					if ( is_array( $translated ) && is_array( $stored ) && '' !== trim( $translated['catalogue_name'] ) && $translated['catalogue_name'] !== $stored['catalogue_name'] ) {
						$title = $translated['catalogue_name'];
					}
				}
				$document                      = $this->with_document_title( $document, $title, '', get_bloginfo( 'name' ), free_library_product_name() );
				$document['schema']            = array();
				$document['robots']['noindex'] = true;
				$document['canonical']         = '';
				return $document;
			}
			return $this->filter_catalogue_seo_document( $document, $library_page_id );
		}

		$type                = $free_library_current_entity['type'];
		$data                = $free_library_current_entity['data'];
		$presentation        = $this->public_presentation();
		$catalogue_name      = is_array( $presentation ) ? $presentation['catalogue_name'] : null;
		$site_name           = get_bloginfo( 'name' );
		$title               = '';
		$description         = '';
		$canonical           = '';
		$image               = array();
		$noindex             = false;
		$entity_schema       = array();
		$is_derivative_alias = false;
		$page_language       = '';
		$og_locale           = '';
		$og_locale_alternates = array();
		$fallback_title      = is_string( $catalogue_name ) && '' !== trim( $catalogue_name )
			? $catalogue_name
			: free_library_product_name();

		if ( 'item' === $type ) {
			$item_data     = is_array( $free_library_initial_state ) ? $free_library_initial_state : $data;
			$title         = stripslashes( (string) ( $item_data['title'] ?? $data['title'] ?? '' ) );
			$description   = stripslashes( (string) ( $item_data['description'] ?? $data['description'] ?? '' ) );
			$item_base_url = function_exists( 'free_library_get_item_public_url' )
				? free_library_get_item_public_url( $data )
				: free_library_get_item_permalink( $data['slug'] );
			$projection    = Free_Library_LMS_Projection_Classifier::classify( $data );
			if ( in_array( $projection['kind'], array( 'owned', 'ambiguous' ), true ) && ! $item_base_url ) {
				// The title contract holds on every early return, including the
				// degraded LMS branch that owns no canonical Library URL.
				unset( $document['alternates'] );
				$document                      = $this->with_document_title( $document, $title, $description, $site_name, $fallback_title );
				$document['robots']['noindex'] = true;
				$document['canonical']         = '';
				return $document;
			}
			$canonical           = $item_base_url;
			$library_alias       = free_library_get_item_permalink( $data['slug'] );
			$is_derivative_alias = function_exists( 'free_library_is_lms_root_course_projection' )
				&& free_library_is_lms_root_course_projection( $data )
				&& untrailingslashit( $library_alias ) !== untrailingslashit( $canonical );
			$image_url           = $this->get_entity_image_url( $type, $data );
			$image               = $this->prepare_seo_image( $image_url, $title );
			$item_indexability   = free_library_item_public_detail_indexability_result( $data );
			if ( $item_indexability['query_failed'] ) {
				// Do not publish a canonical or structured-data graph when the
				// primary taxonomy check could not establish indexability.
				unset( $document['alternates'] );
				$document                      = $this->with_document_title( $document, $title, $description, $site_name, $fallback_title );
				$document['robots']['noindex'] = true;
				$document['canonical']         = '';
				return $document;
			}
			$noindex = ! $item_indexability['indexable'];

			$source_language    = $this->source_language_for_item( $data );
			$resolved_language  = sanitize_text_field( (string) ( $item_data['resolved_language'] ?? $source_language ) );
			$requested_language = isset( $_GET['lang'] ) && is_string( $_GET['lang'] ) ? sanitize_text_field( wp_unslash( $_GET['lang'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$equivalents        = Free_Library_Public_Equivalents::for_item( $data );
			$prefixed_language  = $this->content_language;
			// The language of the item's text: the equivalent's, or its own.
			$page_language = null !== $prefixed_language && '' === $this->item_text_language ? $prefixed_language : $resolved_language;

			if ( null !== $prefixed_language && '' !== $this->item_text_language ) {
				// The item under a prefix with no translation in it: the
				// interface is translated, the text is the item's own. Not
				// indexed; the bare URL stays canonical and the alternates
				// name only real translations, as on the bare page.
				$canonical = $item_base_url;
				$noindex   = true;
				$og_locale = $this->language_meta_og_locale( $source_language );
			} elseif ( null !== $prefixed_language ) {
				// A prefixed equivalent is canonical at its equivalent URL.
				$canonical = $equivalents[ $prefixed_language ] ?? $item_base_url;
				$og_locale = $this->language_meta_og_locale( $prefixed_language );
				$source_og = $this->language_meta_og_locale( $source_language );
				if ( '' !== $source_og ) {
					$og_locale_alternates[] = $source_og;
				}
				foreach ( Free_Library_Public_Equivalents::launch_set() as $equivalent_language ) {
					if ( $equivalent_language === $prefixed_language || ! isset( $equivalents[ $equivalent_language ] ) ) {
						continue;
					}
					$alternative = $this->language_meta_og_locale( $equivalent_language );
					if ( '' !== $alternative ) {
						$og_locale_alternates[] = $alternative;
					}
				}
				$og_locale_alternates = array_values( array_unique( $og_locale_alternates ) );
			} else {
				// The bare URL is always canonical. A non-source `?lang` renders
				// the fallback view, which must not be indexed under that URL.
				$canonical = $item_base_url;
				if ( '' !== $requested_language && '' !== $source_language ) {
					$normalised_request = function_exists( 'free_library_normalize_language_code' )
						? (string) free_library_normalize_language_code( $requested_language, 'und' )
						: $requested_language;
					if ( strtolower( $normalised_request ) !== strtolower( $source_language ) ) {
						$noindex = true;
					}
				}
				$og_locale = $this->language_meta_og_locale( $source_language );
			}

			unset( $document['alternates'] );
			if ( array() !== $equivalents && '' !== $source_language && Free_Library_Public_Equivalents::helper_ready() ) {
				try {
					$document['alternates'] = IARF_Public_Equivalents_V1::alternates( $source_language, $item_base_url, $equivalents );
				} catch ( InvalidArgumentException $error ) {
					unset( $document['alternates'] );
				}
			}

			$authors      = array();
			$editors      = array();
			$translators  = array();
			$contributors = array();
			foreach ( (array) ( $item_data['authors_full'] ?? $item_data['authors'] ?? array() ) as $author ) {
				$node = array_filter(
					array(
						'@type' => ( $author['entity_type'] ?? '' ) === 'corporate' ? 'Organization' : 'Person',
						'name'  => $author['display_name'] ?? $author['name'] ?? '',
						'url'   => ! empty( $author['slug'] ) ? free_library_get_author_permalink( $author['slug'] ) : '',
					)
				);
				if ( empty( $node['name'] ) ) {
					continue;
				}
				// Only an explicit item-level author role becomes
				// schema.org author. Editors, translators, and other
				// contributor roles use their own properties so whole-issue
				// authorship is never claimed for them.
				$role = strtolower( trim( (string) ( $author['role'] ?? $author['author_role'] ?? 'author' ) ) );
				if ( in_array( $role, array( 'author', 'corporate_author' ), true ) ) {
					$authors[] = $node;
				} elseif ( 'editor' === $role ) {
					$editors[] = $node;
				} elseif ( 'translator' === $role ) {
					$translators[] = $node;
				} else {
					$contributors[] = $node;
				}
			}
			if ( empty( $authors ) && empty( $editors ) && empty( $translators ) && empty( $contributors ) && ! empty( $data['item_author'] ) ) {
				$authors[] = array(
					'@type' => 'Person',
					'name'  => wp_strip_all_tags( $data['item_author'] ),
				);
			}
			$publication_date = $this->explicit_schema_publication_date( $item_data['date_display'] ?? '' );
			$schema_type      = $this->schema_type_for_item( $item_data );
			$entity_schema_id = trailingslashit( $canonical ) . ( 'Course' === $schema_type ? '#course' : '#creativework' );
			$publisher_name   = wp_strip_all_tags( $item_data['publisher'] ?? '' );
			$isbn             = 'Book' === $schema_type ? wp_strip_all_tags( $item_data['identifier_1'] ?? '' ) : '';
			$issn             = 'Periodical' === $schema_type ? wp_strip_all_tags( $item_data['identifier_1'] ?? '' ) : '';
			$extent           = trim( (string) ( $item_data['extent'] ?? '' ) );
			$pagination       = in_array( $schema_type, array( 'Article', 'Periodical' ), true )
				? wp_strip_all_tags( $extent )
				: '';
			$entity_schema    = array_filter(
				array(
					'@type'            => $schema_type,
					'@id'              => $entity_schema_id,
					'name'             => $title,
					'description'      => $this->plain_text( $description ),
					'url'              => $canonical,
					'mainEntityOfPage' => array( '@id' => trailingslashit( $canonical ) . '#webpage' ),
					'image'            => $image['url'] ?? null,
					'author'           => $authors ? $authors : null,
					'editor'           => $editors ? $editors : null,
					'translator'       => $translators ? $translators : null,
					'contributor'      => $contributors ? $contributors : null,
					'hasPart'          => $this->toc_entry_articles_for_item( $item_data, $canonical ),
					'publisher'        => 'Course' !== $schema_type && $publisher_name ? array(
						'@type' => 'Organization',
						'name'  => $publisher_name,
					) : null,
					'provider'         => 'Course' === $schema_type ? array( '@id' => trailingslashit( home_url( '/' ) ) . '#organization' ) : null,
					'identifier'       => $this->item_schema_identifiers( $item_data ),
					'numberOfPages'    => 'Book' === $schema_type && ctype_digit( $extent ) ? (int) $extent : null,
					'pagination'       => $pagination ? $pagination : null,
					'isPartOf'         => 'Article' === $schema_type && ! empty( $item_data['container_title'] )
						? array(
							'@type' => 'Periodical',
							'name'  => wp_strip_all_tags( $item_data['container_title'] ),
						)
						: null,
					'keywords'         => ! empty( $item_data['tags'] ) ? array_values( array_filter( array_map( 'trim', explode( ',', wp_strip_all_tags( $item_data['tags'] ) ) ) ) ) : null,
					'inLanguage'       => $this->resource_languages_for_seo( $item_data, $data ),
					'datePublished'    => 'Course' === $schema_type ? null : $publication_date,
					'dateModified'     => ! empty( $data['date_modified'] ) ? mysql2date( DATE_W3C, $data['date_modified'], false ) : null,
				)
			);
			if ( '' !== $isbn ) {
				$entity_schema['isbn'] = $isbn;
			}
			if ( '' !== $issn ) {
				$entity_schema['issn'] = $issn;
			}

			// The compatibility Library URL for an LMS-owned course points to
			// the authoritative host course. Let that canonical page own
			// Course/WebPage structured data rather than publishing a second,
			// partial creative-work graph from the derivative alias.
			if ( $is_derivative_alias ) {
				$entity_schema = array();
			}
		} elseif ( 'author' === $type ) {
			$title               = stripslashes( $data['name'] );
			$description         = stripslashes( $data['bio'] ?? '' );
			$credit              = class_exists( 'Free_Library_People_Lookup' ) ? ( new Free_Library_People_Lookup() )->credits( (int) ( $data['id'] ?? 0 ) ) : array();
			$short_credit        = class_exists( 'Free_Library_People_Lookup' ) ? Free_Library_People_Lookup::short_credit( $credit['bio_credit'] ?? null ) : '';
			if ( '' !== $short_credit ) {
				// Shortened here, or the credit would be what is cut off.
				$description = wp_html_excerpt( $description, 160 - mb_strlen( $short_credit, 'UTF-8' ), '…' ) . ' (' . $short_credit . ')';
			}
			$canonical           = free_library_get_author_permalink( $data['slug'] );
			$image               = $this->prepare_seo_image( $this->get_entity_image_url( $type, $data ), $title );
			$public_items_result = free_library_get_public_catalogue_items_for_seo_result(
				array(
					'author_id' => (int) $data['id'],
					'limit'     => 1,
					'top_level' => false,
				)
			);
			if ( $public_items_result['query_failed'] ) {
				// The title contract holds on every early return, including a
				// failed supporting read: an author page keeps the author's own
				// title and never falls back to the bare site name.
				unset( $document['alternates'] );
				$document                      = $this->with_document_title( $document, $title, $description, $site_name, $fallback_title );
				$document['robots']['noindex'] = true;
				$document['canonical']         = '';
				return $document;
			}
			$author_lms_courses = function_exists( 'free_library_get_author_lms_courses' )
				? free_library_get_author_lms_courses( (int) $data['id'] )
				: array();
			$noindex            = empty( $public_items_result['items'] ) && empty( $author_lms_courses )
				&& ! Free_Library_Author_Page_Rule::is_indexable( (int) $data['id'] );
			$entity_schema      = array_filter(
				array(
					'@type'       => ( $data['entity_type'] ?? '' ) === 'corporate' ? 'Organization' : 'Person',
					'@id'         => trailingslashit( $canonical ) . '#author',
					'name'        => $title,
					'description' => $this->plain_text( $description ),
					'url'         => $canonical,
					'image'       => $image['url'] ?? null,
					'sameAs'      => $this->author_same_as( $data ),
				)
			);
		} elseif ( 'collection' === $type ) {
			$title        = stripslashes( $data['title'] );
			$description  = stripslashes( $data['description'] ?? '' );
			$canonical    = free_library_get_collection_permalink( $data['slug'] );
			$noindex      = 'public' !== ( $data['visibility'] ?? 'public' );
			$list_items   = array();
			$items_result = free_library_get_public_catalogue_items_for_seo_result(
				array(
					'collection_id' => (int) $data['id'],
					'limit'         => 100,
					'top_level'     => false,
				)
			);
			if ( $items_result['query_failed'] ) {
				// The title contract holds on every early return, including a
				// failed supporting read: a collection page keeps the
				// collection's own title and never falls back to the site name.
				unset( $document['alternates'] );
				$document                      = $this->with_document_title( $document, $title, $description, $site_name, $fallback_title );
				$document['robots']['noindex'] = true;
				$document['canonical']         = '';
				return $document;
			}
			foreach ( array_slice( $items_result['items'], 0, 100 ) as $position => $item ) {
				$list_items[] = array(
					'@type'    => 'ListItem',
					'position' => $position + 1,
					'name'     => $item['title'] ?? '',
					'url'      => function_exists( 'free_library_get_item_public_url' ) ? free_library_get_item_public_url( $item ) : ( ! empty( $item['slug'] ) ? free_library_get_item_permalink( $item['slug'] ) : '' ),
				);
			}
			$entity_schema = array_filter(
				array(
					'@type'           => 'ItemList',
					'@id'             => trailingslashit( $canonical ) . '#items',
					'name'            => $title,
					'description'     => $this->plain_text( $description ),
					'itemListElement' => $list_items,
				)
			);
		} elseif ( 'view' === $type ) {
			$view = sanitize_key( $data['view'] ?? '' );
			if ( ! in_array( $view, array( 'authors', 'collections' ), true ) ) {
				// A denied or private item shell is still a Library page and
				// must carry the catalogue name rather than the bare site name.
				$description                   = '';
				unset( $document['alternates'] );
				$shell_title                   = self::says_missing( $data ) ? __( 'Item not found', 'free-library' ) : (string) ( $data['title'] ?? '' );
				$document                      = $this->with_document_title( $document, $shell_title, $description, $site_name, $fallback_title );
				$document['schema']            = array();
				$document['robots']['noindex'] = true;
				$document['canonical']         = '';
				return $document;
			}
			$title                  = 'authors' === $view ? __( 'Library authors', 'free-library' ) : __( 'Library collections', 'free-library' );
			$canonical              = trailingslashit( free_library_get_catalogue_url() ) . $view . '/';
			$configured_description = $this->configured_presentation_description( $type, $title, $data, $presentation );
			if ( null !== $configured_description ) {
				$description = $configured_description;
			} else {
				/* translators: 1: entity kind (authors or collections), 2: Library name. */
				$description = sprintf( __( 'Browse %1$s in the %2$s.', 'free-library' ), 'authors' === $view ? __( 'authors', 'free-library' ) : __( 'collections', 'free-library' ), free_library_product_name() );
			}
		}

		if ( '' === trim( wp_strip_all_tags( (string) $title ) ) ) {
			$title = $fallback_title;
		}
		if ( '' === trim( wp_strip_all_tags( (string) $description ) ) ) {
			$configured_description = $this->configured_presentation_description( $type, $title, $data, $presentation );
			if ( null !== $configured_description ) {
				$description = $configured_description;
			} elseif ( 'author' === $type ) {
				$description = sprintf(
					/* translators: 1: author name, 2: Library name. */
					__( 'Explore works by %1$s in the %2$s.', 'free-library' ),
					$title,
					free_library_product_name()
				);
			} elseif ( 'collection' === $type ) {
				$description = sprintf(
					/* translators: 1: collection title, 2: Library name. */
					__( 'Explore the %1$s collection in the %2$s.', 'free-library' ),
					$title,
					free_library_product_name()
				);
			} else {
				$description = sprintf(
					/* translators: 1: Library item title, 2: Library name. */
					__( 'Explore “%1$s” in the %2$s.', 'free-library' ),
					$title,
					free_library_product_name()
				);
			}
		}
		$description = $this->plain_text( $description );
		if ( empty( $image ) && function_exists( 'iarf_theme_seo_default_image' ) ) {
			$image = iarf_theme_seo_default_image( 0, $title );
		}

		$document['title']             = $title;
		$document['document_title']    = $title . ' – ' . $site_name;
		$document['description']       = $description;
		$document['canonical']         = $canonical;
		$document['type']              = 'item' === $type ? 'article' : 'website';
		$document['image']             = $image;
		$document['published']         = 'item' === $type
			? ( $entity_schema['datePublished'] ?? '' )
			: ( ! empty( $data['date_created'] ) ? mysql2date( DATE_W3C, $data['date_created'], false ) : '' );
		$document['modified']          = ! empty( $data['date_modified'] ) ? mysql2date( DATE_W3C, $data['date_modified'], false ) : '';
		$document['robots']['noindex'] = $noindex;
		if ( 'item' === $type ) {
			$document['og_locale'] = $og_locale;
			if ( array() !== $og_locale_alternates ) {
				$document['og_locale_alternates'] = $og_locale_alternates;
			} else {
				unset( $document['og_locale_alternates'] );
			}
		}

		$base_schema        = isset( $document['schema'] ) && is_array( $document['schema'] ) ? $document['schema'] : array();
		$base_schema        = array_values(
			array_filter(
				$base_schema,
				static function ( $node ) {
					return ! isset( $node['@type'] ) || ! in_array( $node['@type'], array( 'WebPage', 'BreadcrumbList' ), true );
				}
			)
		);
		$webpage_id         = trailingslashit( $canonical ) . '#webpage';
		$webpage            = $is_derivative_alias ? array() : array_filter(
			array(
				'@type'       => in_array( $type, array( 'collection', 'view' ), true ) ? 'CollectionPage' : 'WebPage',
				'@id'         => $webpage_id,
				'url'         => $canonical,
				'name'        => $title,
				'description' => $description,
				'mainEntity'  => $entity_schema ? array( '@id' => $entity_schema['@id'] ) : null,
				'isPartOf'    => array( '@id' => trailingslashit( home_url( '/' ) ) . '#website' ),
				'inLanguage'  => 'item' === $type && '' !== $page_language ? $page_language : null,
			)
		);
		$breadcrumb         = $is_derivative_alias ? array() : array(
			'@type'           => 'BreadcrumbList',
			'@id'             => trailingslashit( $canonical ) . '#breadcrumb',
			'itemListElement' => array(
				array(
					'@type'    => 'ListItem',
					'position' => 1,
					'name'     => $site_name,
					'item'     => home_url( '/' ),
				),
				array(
					'@type'    => 'ListItem',
					'position' => 2,
					'name'     => null !== $catalogue_name ? $catalogue_name : free_library_product_name(),
					'item'     => free_library_get_catalogue_url(),
				),
				array(
					'@type'    => 'ListItem',
					'position' => 3,
					'name'     => $title,
					'item'     => $canonical,
				),
			),
		);
		$document['schema'] = array_merge( $base_schema, array_values( array_filter( array( $webpage, $entity_schema, $breadcrumb ) ) ) );
		return $document;
	}

	/**
	 * Apply the title contract shared by every item document early return.
	 *
	 * @param array<string,mixed> $document       Theme document.
	 * @param string              $title          Plain entity title.
	 * @param string              $description    Raw description.
	 * @param string              $site_name      Site name.
	 * @param string              $fallback_title Catalogue name or neutral fallback.
	 * @return array<string,mixed>
	 */
	private function with_document_title( array $document, string $title, string $description, string $site_name, string $fallback_title ): array {
		$title = trim( wp_strip_all_tags( $title ) );
		if ( '' === $title ) {
			$title = $fallback_title;
		}
		$document['title']          = $title;
		$document['document_title'] = $title . ' – ' . $site_name;
		$document['description']    = $this->plain_text( $description );
		return $document;
	}

	/**
	 * Return the Open Graph locale for a language tag where defined.
	 *
	 * @param string $language Language tag.
	 * @return string Locale, or an empty string.
	 */
	private function language_meta_og_locale( string $language ): string {
		if ( '' === $language || ! Free_Library_Public_Equivalents::helper_ready() ) {
			return '';
		}
		try {
			$meta = IARF_Public_Equivalents_V1::language_meta( $language );
		} catch ( InvalidArgumentException $error ) {
			return '';
		}
		return is_string( $meta['og_locale'] ) ? $meta['og_locale'] : '';
	}

	/**
	 * Return the item's resource-language projection for structured data.
	 *
	 * @param array<string,mixed>|mixed $item_data Response-shaped item.
	 * @param array<string,mixed>       $data      Canonical item row.
	 * @return string|list<string>|null One language, several, or no claim.
	 */
	private function resource_languages_for_seo( $item_data, $data ) {
		$languages = array();
		if ( is_array( $item_data ) && ! empty( $item_data['resource_languages'] ) && is_array( $item_data['resource_languages'] ) ) {
			foreach ( $item_data['resource_languages'] as $language ) {
				if ( is_string( $language ) && '' !== trim( $language ) ) {
					$languages[] = trim( $language );
				}
			}
		}
		if ( array() === $languages && ! empty( $data['available_in'] ) ) {
			foreach ( (array) $data['available_in'] as $language ) {
				if ( is_string( $language ) && '' !== trim( $language ) ) {
					$languages[] = trim( $language );
				}
			}
		}
		if ( array() === $languages && ! empty( $data['extra_data'] ) ) {
			$extra = is_array( $data['extra_data'] ) ? $data['extra_data'] : json_decode( (string) $data['extra_data'], true );
			if ( is_array( $extra ) && ! empty( $extra['bibliography_language_codes'] ) && is_array( $extra['bibliography_language_codes'] ) ) {
				foreach ( $extra['bibliography_language_codes'] as $language ) {
					if ( is_string( $language ) && '' !== trim( $language ) ) {
						$languages[] = trim( $language );
					}
				}
			}
		}
		if ( array() === $languages && is_array( $item_data ) && ! empty( $item_data['language_code'] ) ) {
			$languages[] = (string) $item_data['language_code'];
		}
		if ( array() === $languages && ! empty( $data['language_code'] ) ) {
			$languages[] = (string) $data['language_code'];
		}
		$languages = array_values( array_unique( array_filter( $languages ) ) );
		if ( array() === $languages ) {
			return null;
		}
		return 1 === count( $languages ) ? $languages[0] : $languages;
	}

	/**
	 * Add native metadata and a stable ItemList for the public catalogue root.
	 *
	 * @param array<string,mixed> $document Theme document.
	 * @param int                 $page_id Library page ID.
	 * @return array<string,mixed>
	 */
	private function filter_catalogue_seo_document( $document, $page_id ): array {
		$bare_url = free_library_get_catalogue_url();
		if ( ! $bare_url ) {
			return $document;
		}
		// A prefixed listing is its own canonical; the bare one stays as it was.
		$listing_urls = Free_Library_Public_Equivalents::listing_urls();
		$prefix       = null !== $this->content_language && isset( $listing_urls[ $this->content_language ] ) ? $this->content_language : null;
		$canonical    = null !== $prefix ? $listing_urls[ $prefix ] : $bare_url;

		$context = self::catalogue_request_context();
		$offset  = ( $context['page'] - 1 ) * 10;
		if ( $context['page'] > 1 ) {
			$canonical = add_query_arg( 'fl_page', $context['page'], $canonical );
		}
		$page_title   = get_the_title( $page_id );
		$title        = $page_title ? $page_title : free_library_product_name();
		$presentation = $this->public_presentation_for_request_language();
		if ( null !== $prefix && is_array( $presentation ) ) {
			// The page title has no translation of its own, so a prefixed
			// listing is named by its heading where that is translated.
			$stored = $this->public_presentation();
			if ( is_array( $stored ) && '' !== trim( $presentation['catalogue_name'] ) && $presentation['catalogue_name'] !== $stored['catalogue_name'] ) {
				$title = $presentation['catalogue_name'];
			}
		}
		$description = get_post_field( 'post_excerpt', $page_id );
		if ( ! $description ) {
			$description = is_array( $presentation )
				? $presentation['catalogue_summary']
				: __( 'Explore public books, articles, reports, recordings, and learning resources on freedom of religion or belief.', 'free-library' );
		}
		$description  = $this->plain_text( $description );
		$items_result = free_library_get_public_catalogue_items_for_seo_result(
			array(
				'limit'                   => 10,
				'offset'                  => $offset,
				'exclude_recommendations' => true,
				'top_level'               => true,
			)
		);
		if ( $items_result['query_failed'] ) {
			if ( array() !== $listing_urls ) {
				unset( $document['alternates'] );
			}
			$document['robots']['noindex'] = true;
			$document['canonical']         = '';
			return $document;
		}
		// A prefixed listing lists each item's page in its language where the
		// item has one, under its published title there.
		$item_equivalents = null !== $prefix
			? Free_Library_Public_Equivalents::for_items( wp_list_pluck( $items_result['items'], 'id' ) )
			: array();
		$list             = array();
		foreach ( $items_result['items'] as $position => $item ) {
			$item_id    = (int) ( $item['id'] ?? 0 );
			$equivalent = null !== $prefix ? ( $item_equivalents[ $item_id ][ $prefix ] ?? '' ) : '';
			$localized  = '' !== $equivalent ? Free_Library_Public_Equivalents::published_text( $item_id, $prefix ) : null;
			$list[]     = array(
				'@type'    => 'ListItem',
				'position' => $offset + $position + 1,
				'name'     => null !== $localized && '' !== $localized['title'] ? $localized['title'] : stripslashes( $item['title'] ?? '' ),
				'url'      => '' !== $equivalent
					? $equivalent
					: ( function_exists( 'free_library_get_item_public_url' ) ? free_library_get_item_public_url( $item ) : free_library_get_item_permalink( $item['slug'] ?? '' ) ),
			);
		}

		$is_filtered = $context['filtered'] || ( $context['page'] > 1 && empty( $items_result['items'] ) );
		if ( $is_filtered ) {
			$list = array();
		}
		$site_name  = get_bloginfo( 'name' );
		$image      = function_exists( 'iarf_theme_seo_default_image' )
			? iarf_theme_seo_default_image( $page_id, $title )
			: array();
		$website_id = trailingslashit( home_url( '/' ) ) . '#website';
		$webpage_id = $canonical . '#webpage';
		$list_id    = $canonical . '#items';

		$base_schema = isset( $document['schema'] ) && is_array( $document['schema'] ) ? $document['schema'] : array();
		$base_schema = array_values(
			array_filter(
				$base_schema,
				static function ( $node ) {
					return ! isset( $node['@type'] ) || ! in_array( $node['@type'], array( 'WebPage', 'CollectionPage', 'BreadcrumbList', 'ItemList' ), true );
				}
			)
		);

		$document['title']             = $title;
		$document['document_title']    = $title . ' – ' . $site_name;
		$document['description']       = $description;
		$document['canonical']         = $canonical;
		$document['type']              = 'website';
		$document['image']             = $image;
		$document['robots']['noindex'] = $is_filtered;
		$document['schema']            = array_merge(
			$base_schema,
			array(
				array(
					'@type'       => 'CollectionPage',
					'@id'         => $webpage_id,
					'url'         => $canonical,
					'name'        => $title,
					'description' => $description,
					'mainEntity'  => array( '@id' => $list_id ),
					'isPartOf'    => array( '@id' => $website_id ),
				),
				array(
					'@type'           => 'ItemList',
					'@id'             => $list_id,
					'name'            => $title,
					'numberOfItems'   => count( $list ),
					'itemListOrder'   => 'https://schema.org/ItemListOrderDescending',
					'itemListElement' => $list,
				),
				array(
					'@type'           => 'BreadcrumbList',
					'@id'             => $canonical . '#breadcrumb',
					'itemListElement' => array(
						array(
							'@type'    => 'ListItem',
							'position' => 1,
							'name'     => $site_name,
							'item'     => home_url( '/' ),
						),
						array(
							'@type'    => 'ListItem',
							'position' => 2,
							'name'     => $title,
							'item'     => $canonical,
						),
					),
				),
			)
		);
		if ( array() !== $listing_urls ) {
			$document = $this->with_listing_languages( $document, $bare_url, $listing_urls, $prefix, $context['page'] );
		}
		return $document;
	}

	/**
	 * Add the listing's language versions, robots and Open Graph locale.
	 *
	 * The bare listing and every prefixed one list the bare listing, every
	 * prefixed listing that is an equivalent (listing_equivalent_languages())
	 * and `x-default`. A prefixed listing that is not an equivalent is still
	 * served, but it is not indexed and is not an alternate anywhere; the
	 * theme's language control reaches it through iarf_theme_language_links.
	 * A later page of the listing points at the same page in each language.
	 *
	 * @param array<string,mixed>  $document     Catalogue document.
	 * @param string               $bare_url     Bare listing URL.
	 * @param array<string,string> $listing_urls Launch language => prefixed listing URL.
	 * @param string|null          $prefix       Accepted prefix language, if any.
	 * @param int                  $page         Listing page.
	 * @return array<string,mixed>
	 */
	private function with_listing_languages( array $document, string $bare_url, array $listing_urls, ?string $prefix, int $page ): array {
		unset( $document['alternates'] );
		$equivalent_urls = array_intersect_key( $listing_urls, array_flip( Free_Library_Public_Equivalents::listing_equivalent_languages() ) );
		if ( null !== $prefix && ! isset( $equivalent_urls[ $prefix ] ) ) {
			$document['robots']['noindex']  = true;
			$document['robots']['nofollow'] = false;
		}
		$paged  = static function ( string $url ) use ( $page ): string {
			return $page > 1 ? add_query_arg( 'fl_page', $page, $url ) : $url;
		};
		$source = $this->listing_source_language();
		if ( array() !== $equivalent_urls ) {
			try {
				$document['alternates'] = IARF_Public_Equivalents_V1::alternates( $source, $paged( $bare_url ), array_map( $paged, $equivalent_urls ) );
			} catch ( InvalidArgumentException $error ) {
				unset( $document['alternates'] );
			}
		}
		// As on the host catalogue, only an equivalent listing names its
		// Open Graph locale and the others; a noindex listing keeps the base.
		if ( null === $prefix || ! isset( $equivalent_urls[ $prefix ] ) ) {
			return $document;
		}
		$page_locale = $this->language_meta_og_locale( $prefix );
		if ( '' === $page_locale ) {
			return $document;
		}
		$document['og_locale'] = $page_locale;
		$og_alternates         = array();
		foreach ( array_merge( array( $source ), array_keys( $equivalent_urls ) ) as $language ) {
			$locale = $this->language_meta_og_locale( (string) $language );
			if ( '' !== $locale && $locale !== $page_locale && ! in_array( $locale, $og_alternates, true ) ) {
				$og_alternates[] = $locale;
			}
		}
		unset( $document['og_locale_alternates'] );
		if ( array() !== $og_alternates ) {
			$document['og_locale_alternates'] = $og_alternates;
		}
		return $document;
	}

	/**
	 * Return the language of the bare listing: the site's own language.
	 *
	 * Read from the stored site language, not the request locale, which a
	 * language prefix changes.
	 *
	 * @return string Primary language subtag.
	 */
	private function listing_source_language(): string {
		$locale  = (string) get_option( 'WPLANG', '' );
		$primary = strtolower( (string) strtok( str_replace( '_', '-', '' !== $locale ? $locale : 'en' ), '-' ) );
		return 1 === preg_match( '/^[a-z]{2,3}$/D', $primary ) ? $primary : 'en';
	}

	/**
	 * Admit an explicit ISO day or zoned instant without inventing precision.
	 *
	 * @param string $value Canonical catalogue date.
	 * @return string|null Exact date value, or omitted schema metadata.
	 */
	private function explicit_schema_publication_date( string $value ): ?string {
		if ( 1 !== preg_match( '/\A([0-9]{4})-([0-9]{2})-([0-9]{2})(?:T(?:[01][0-9]|2[0-3]):[0-5][0-9]:[0-5][0-9](?:\.[0-9]{1,6})?(?:Z|[+-](?:[01][0-9]|2[0-3]):[0-5][0-9]))?\z/D', $value, $matches ) ) {
			return null;
		}
		if ( ! checkdate( (int) $matches[2], (int) $matches[3], (int) $matches[1] ) ) {
			return null;
		}
		return $value;
	}

	/**
	 * Map the Library taxonomy to the closest Schema.org creative-work type.
	 *
	 * @param array<string,mixed> $item Enriched item.
	 * @return string
	 */
	private function schema_type_for_item( $item ): string {
		$slugs = array();
		foreach ( (array) ( $item['terms']['type'] ?? array() ) as $term ) {
			$slugs[] = sanitize_key( is_array( $term ) ? ( $term['slug'] ?? $term['name'] ?? '' ) : $term );
		}
		$joined = implode( ' ', $slugs );
		if ( false !== strpos( $joined, 'book' ) ) {
			return 'Book';
		}
		if ( false !== strpos( $joined, 'article' ) ) {
			return 'Article';
		}
		if ( false !== strpos( $joined, 'report' ) ) {
			return 'Report';
		}
		if ( preg_match( '/video|webinar|recording/', $joined ) ) {
			return 'VideoObject';
		}
		if ( preg_match( '/audio|podcast/', $joined ) ) {
			return 'AudioObject';
		}
		if ( false !== strpos( $joined, 'periodical' ) ) {
			return 'Periodical';
		}
		if ( false !== strpos( $joined, 'course' ) ) {
			return 'Course';
		}
		return 'CreativeWork';
	}

	/**
	 * Build hasPart Article nodes for published TOC entries with a
	 * canonical author. Entry authors are scoped to their Article part
	 * so whole-issue authorship is never claimed.
	 *
	 * @param mixed  $item Raw enriched item.
	 * @param string $canonical Canonical issue URL.
	 * @return array<int,array<string,mixed>>|null
	 */
	private function toc_entry_articles_for_item( $item, $canonical ): ?array {
		if ( ! class_exists( 'Free_Library_Version_TOC_Service' ) || ! function_exists( 'free_library_get_item_public_toc_state' ) ) {
			return null;
		}
		$toc_state = free_library_get_item_public_toc_state( is_array( $item ) ? $item : array() );
		if ( empty( $toc_state['entries'] ) || ! is_array( $toc_state['entries'] ) ) {
			return null;
		}
		$parts = array();
		$walk  = function ( $nodes ) use ( &$walk, &$parts, $canonical ) {
			foreach ( (array) $nodes as $entry ) {
				if ( ! is_array( $entry ) ) {
					continue;
				}
				if ( count( $parts ) >= 50 ) {
					return;
				}
				$entry_label   = trim( (string) ( $entry['label'] ?? '' ) );
				$entry_authors = array();
				foreach ( (array) ( $entry['contributors'] ?? array() ) as $contributor ) {
					if ( ! is_array( $contributor ) || (int) ( $contributor['author_id'] ?? 0 ) < 1 ) {
						continue;
					}
					if ( empty( $contributor['author_url'] ) && empty( $contributor['author_slug'] ) ) {
						continue;
					}
					$url = '';
					if ( ! empty( $contributor['author_url'] ) ) {
						$url = (string) $contributor['author_url'];
					} elseif ( function_exists( 'free_library_get_author_permalink' ) ) {
						$url = free_library_get_author_permalink( (string) $contributor['author_slug'] );
					}
					if ( '' === $url ) {
						continue;
					}
					// Only entry-level author roles become Article authors;
					// editors and other roles use the matching property.
					$role = strtolower( trim( (string) ( $contributor['role'] ?? 'author' ) ) );
					$name = (string) ( $contributor['author_name'] ?? $contributor['display_name'] ?? $contributor['name'] ?? '' );
					if ( '' === trim( $name ) ) {
						continue;
					}
					$entry_authors[] = array(
						'role' => $role,
						'node' => array_filter(
							array(
								'@type' => 'Person',
								'name'  => wp_strip_all_tags( $name ),
								'url'   => $url,
							)
						),
					);
				}
				if ( '' !== $entry_label && ! empty( $entry_authors ) ) {
					$article_authors      = array();
					$article_editors      = array();
					$article_contributors = array();
					foreach ( $entry_authors as $candidate ) {
						if ( in_array( $candidate['role'], array( 'author', 'corporate_author' ), true ) ) {
							$article_authors[] = $candidate['node'];
						} elseif ( 'editor' === $candidate['role'] ) {
							$article_editors[] = $candidate['node'];
						} else {
							$article_contributors[] = $candidate['node'];
						}
					}
					$part_id = trailingslashit( $canonical ) . '#toc-' . rawurlencode( (string) ( $entry['id'] ?? '' ) );
					$parts[] = array_filter(
						array(
							'@type'       => 'Article',
							'@id'         => $part_id,
							'headline'    => wp_strip_all_tags( $entry_label ),
							'url'         => $canonical,
							'author'      => $article_authors ? $article_authors : null,
							'editor'      => $article_editors ? $article_editors : null,
							'contributor' => $article_contributors ? $article_contributors : null,
							'isPartOf'    => array( '@id' => trailingslashit( $canonical ) . '#creativework' ),
						)
					);
				}
				if ( ! empty( $entry['children'] ) ) {
					$walk( $entry['children'] );
				}
			}
		};
		$walk( $toc_state['entries'] );
		return $parts ? $parts : null;
	}

	/**
	 * Normalize bibliographic identifiers for structured data.
	 *
	 * @param array<string,mixed> $item Enriched item.
	 * @return array<int,array<string,mixed>>
	 */
	private function item_schema_identifiers( $item ): array {
		$identifiers = array();
		foreach (
			array(
				'identifier_1' => 'Primary identifier',
				'identifier_2' => 'Secondary identifier',
			) as $field => $label
		) {
			if ( empty( $item[ $field ] ) ) {
				continue;
			}
			$identifiers[] = array(
				'@type'      => 'PropertyValue',
				'propertyID' => $label,
				'value'      => wp_strip_all_tags( $item[ $field ] ),
			);
		}
		return $identifiers;
	}

	/**
	 * Return the allowlisted explicit public catalogue copy, if configured.
	 *
	 * @return array{catalogue_name:string,catalogue_summary:string}|null
	 */
	private function public_presentation() {
		if ( ! self::$public_presentation_memo_loaded ) {
			self::$public_presentation_memo_loaded = true;
			self::$public_presentation_memo        = class_exists( 'Free_Library_Public_Presentation' )
				? Free_Library_Public_Presentation::public_projection()
				: null;
		}
		return self::$public_presentation_memo;
	}

	/**
	 * Forget the per-request public presentation memo.
	 *
	 * @return void
	 */
	public static function reset_public_presentation_memo(): void {
		self::$public_presentation_memo_loaded = false;
		self::$public_presentation_memo        = null;
		self::$public_presentation_language_memo = array();
	}

	/**
	 * Return the explicit public catalogue copy in this request's language.
	 *
	 * @return array{catalogue_name:string,catalogue_summary:string,display_language:string}|null
	 */
	private function public_presentation_for_request_language() {
		if ( ! class_exists( 'Free_Library_Public_Presentation' ) ) {
			return null;
		}
		$language = class_exists( 'Free_Library_Catalogue_Site_Text' )
			? Free_Library_Catalogue_Site_Text::request_language()
			: '';
		if ( ! array_key_exists( $language, self::$public_presentation_language_memo ) ) {
			self::$public_presentation_language_memo[ $language ] = Free_Library_Public_Presentation::public_projection_for_language( $language );
		}
		return self::$public_presentation_language_memo[ $language ];
	}

	/**
	 * Build configured Library-only description copy without changing site,
	 * page-title, canonical, or root-schema ownership.
	 *
	 * @param string                                                     $type Entity type.
	 * @param string                                                     $title Public entity title.
	 * @param array<string,mixed>                                        $data Public entity/view data.
	 * @param array{catalogue_name:string,catalogue_summary:string}|null $presentation Explicit public copy.
	 * @return string|null
	 */
	private function configured_presentation_description( $type, $title, $data, $presentation ): ?string {
		if ( ! is_array( $presentation ) ) {
			return null;
		}

		$catalogue_name = $presentation['catalogue_name'];
		if ( 'view' === $type ) {
			$view = sanitize_key( $data['view'] ?? '' );
			if ( ! in_array( $view, array( 'authors', 'collections' ), true ) ) {
				return null;
			}
			return sprintf(
				/* translators: 1: entity kind (authors or collections), 2: Library name. */
				__( 'Browse %1$s in the %2$s.', 'free-library' ),
				'authors' === $view ? __( 'authors', 'free-library' ) : __( 'collections', 'free-library' ),
				$catalogue_name
			);
		}
		if ( 'author' === $type ) {
			return sprintf(
				/* translators: 1: author name, 2: Library name. */
				__( 'Explore works by %1$s in the %2$s.', 'free-library' ),
				$title,
				$catalogue_name
			);
		}
		if ( 'collection' === $type ) {
			return sprintf(
				/* translators: 1: collection title, 2: Library name. */
				__( 'Explore the %1$s collection in the %2$s.', 'free-library' ),
				$title,
				$catalogue_name
			);
		}
		if ( 'item' === $type ) {
			return sprintf(
				/* translators: 1: Library item title, 2: Library name. */
				__( 'Explore “%1$s” in the %2$s.', 'free-library' ),
				$title,
				$catalogue_name
			);
		}

		return null;
	}

	/**
	 * The addresses at which a confirmed person is also described. Nothing for
	 * anybody else, and nothing when they cannot be read.
	 *
	 * @param array<array-key,mixed> $data Stored person.
	 * @return list<string>|null
	 */
	private function author_same_as( array $data ): ?array {
		if ( 'confirmed' !== ( $data['certainty'] ?? null ) ) {
			return null;
		}
		$author_id   = (int) ( $data['id'] ?? 0 );
		$identifiers = Free_Library_Author_Identifiers::of( array( $author_id ) );
		if ( is_wp_error( $identifiers ) ) {
			return null;
		}
		$same_as = array_column( Free_Library_Author_Identifiers::published( 'confirmed', $identifiers[ $author_id ] ?? array() ), 'url' );
		return array() === $same_as ? null : $same_as;
	}

	/**
	 * An author without what their page does not show. Whoever is linked to an account shows what the account says, and an
	 * earlier text or photograph of the library is no matter for the description, for previews or for the page without scripts.
	 *
	 * @param array<string,mixed> $author Stored row.
	 * @return array<string,mixed>
	 */
	public static function author_as_shown( array $author ): array {
		if ( 'custom' === ( $author['author_type'] ?? '' ) ) {
			return $author;
		}
		if ( empty( $author['override_bio'] ) ) {
			$author['bio'] = '';
		}
		if ( empty( $author['override_photo'] ) ) {
			$author['photo_path']    = '';
			$author['og_photo_path'] = '';
		}
		return $author;
	}

	/**
	 * Prepare text through the optional theme formatter or the local fallback.
	 *
	 * @param mixed $value Raw description value.
	 * @return mixed
	 */
	private function plain_text( $value ) {
		if ( function_exists( 'iarf_theme_seo_plain_text' ) ) {
			return iarf_theme_seo_plain_text( $value, 170 );
		}
		return wp_html_excerpt( trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( strip_shortcodes( (string) $value ), true ) ) ), 167, '…' );
	}

	/**
	 * Prepare an image while retaining the optional theme formatter result.
	 *
	 * @param mixed $url Raw canonical image URL.
	 * @param mixed $alt Raw image description.
	 * @return mixed
	 */
	private function prepare_seo_image( $url, $alt ) {
		if ( ! $url ) {
			return array();
		}
		$attachment_id = attachment_url_to_postid( $url );
		if ( $attachment_id && function_exists( 'iarf_theme_seo_attachment_image' ) ) {
			return iarf_theme_seo_attachment_image( $attachment_id, $alt, 'iarf_theme_social_card' );
		}
		return array(
			'url' => esc_url_raw( $url ),
			'alt' => $alt,
		);
	}

	/**
	 * Select the canonical social image, then the managed primary image.
	 *
	 * @param string              $type Resolved entity type.
	 * @param array<string,mixed> $data Current entity record.
	 * @return mixed
	 */
	private function get_entity_image_url( $type, $data ) {
		if ( 'item' === $type ) {
			if ( ! empty( $data['og_image_path'] ) ) {
				return free_library_get_local_file_url( $data['og_image_path'] );
			}
			if ( ! empty( $data['thumbnail_path'] ) ) {
				return free_library_get_local_file_url( $data['thumbnail_path'] );
			}
		}
		if ( 'author' === $type ) {
			if ( ! empty( $data['og_photo_path'] ) ) {
				return free_library_get_local_file_url( $data['og_photo_path'] );
			}
			if ( ! empty( $data['photo_path'] ) ) {
				return free_library_get_local_file_url( $data['photo_path'] );
			}
		}
		return '';
	}
}

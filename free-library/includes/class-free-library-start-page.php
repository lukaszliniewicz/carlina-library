<?php
/**
 * Lead the start address, and a login, to the catalogue for themes that ask,
 * and the start address of a site that has the catalogue as its front page.
 *
 * A theme for a site that is only a library declares
 * `add_theme_support( 'carlina-library-start-page' )`.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The catalogue page as the place where visitors arrive.
 */
final class Free_Library_Start_Page {
	/**
	 * The theme feature that asks for it.
	 */
	public const THEME_FEATURE = 'carlina-library-start-page';

	/**
	 * Register the redirects.
	 */
	public static function register_hooks(): void {
		add_action( 'template_redirect', array( self::class, 'maybe_redirect' ) );
		add_filter( 'login_redirect', array( self::class, 'filter_login_redirect' ), 10, 2 );
		add_filter( 'page_link', array( self::class, 'filter_page_link' ), 10, 2 );
		add_filter( 'redirect_canonical', array( self::class, 'filter_canonical' ) );
	}

	/**
	 * Keep the catalogue's own address where it is the front page of a site.
	 *
	 * WordPress says `/` for a front page. Works, authors and everything else
	 * stand below the page's own address, so that is the catalogue's address.
	 *
	 * @param mixed $link    Address so far.
	 * @param mixed $page_id Page.
	 * @return mixed
	 */
	public static function filter_page_link( $link, $page_id ) {
		return self::is_front( (int) $page_id ) ? _get_page_link( (int) $page_id ) : $link;
	}

	/**
	 * Leave a visitor at the catalogue's own address, which WordPress would
	 * send to `/`.
	 *
	 * @param mixed $redirect_url Proposed address.
	 * @return mixed False where it is the start address, else the incoming value.
	 */
	public static function filter_canonical( $redirect_url ) {
		return is_string( $redirect_url ) && is_page() && self::is_front( (int) get_queried_object_id() ) && self::is_start( $redirect_url ) ? false : $redirect_url;
	}

	/**
	 * Redirect when the current request calls for it.
	 */
	public static function maybe_redirect(): void {
		$target = self::target();
		if ( null === $target ) {
			return;
		}
		// The theme or the settings may change, so no cache may keep this.
		nocache_headers();
		wp_safe_redirect( $target, 302, 'Free Library' );
		exit;
	}

	/**
	 * Land a login that asked for no destination in the catalogue.
	 *
	 * WordPress asks for the destination twice: when it shows the form, which
	 * then carries the answer, and after the login. So this answers before
	 * anybody is logged in, too.
	 *
	 * @param mixed $redirect_to           Destination so far.
	 * @param mixed $requested_redirect_to Destination the request asked for.
	 * @return mixed The catalogue page's address, or the destination unchanged.
	 */
	public static function filter_login_redirect( $redirect_to, $requested_redirect_to ) {
		if ( ! current_theme_supports( self::THEME_FEATURE ) || '' !== $requested_redirect_to ) {
			return $redirect_to;
		}
		return self::catalogue_url() ?? $redirect_to;
	}

	/**
	 * Address of the published catalogue page.
	 */
	private static function catalogue_url(): ?string {
		$page_id = absint( get_option( 'free_library_page_id', 0 ) );
		$page    = $page_id > 0 ? get_post( $page_id ) : null;
		if ( ! $page || 'publish' !== $page->post_status ) {
			return null;
		}
		$url = (string) get_permalink( $page_id );
		return '' === $url ? null : $url;
	}

	/**
	 * Where the current request is to be sent.
	 *
	 * @return string|null Null when the request is left alone.
	 */
	private static function target(): ?string {
		$front = is_page() && self::is_front( (int) get_queried_object_id() );
		if ( ! $front && ! current_theme_supports( self::THEME_FEATURE ) ) {
			return null;
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		if ( 'get' !== $method && 'head' !== $method ) {
			return null;
		}
		// The blog on the front means that no static front page was chosen.
		if ( ! is_front_page() || is_home() === $front || is_paged() || is_preview() ) {
			return null;
		}
		$request = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Compared, and its query only goes back to where it came from.
		$query   = (string) wp_parse_url( $request, PHP_URL_QUERY );
		// Other paths (feeds, unknown addresses) can look like the blog too, and
		// beside the blog a query string asks for something else.
		if ( ! self::is_start( $request ) || ( ! $front && str_contains( $request, '?' ) ) ) {
			return null;
		}
		$url = self::catalogue_url();
		// A catalogue at the start address itself would redirect for ever.
		if ( null === $url || ( null === wp_parse_url( $url, PHP_URL_QUERY ) && self::is_start( $url ) ) ) {
			return null;
		}
		return '' === $query ? $url : $url . '?' . $query;
	}

	/**
	 * Whether a page is the catalogue and the front page of a site with
	 * readable addresses. Without those nothing stands below a page.
	 *
	 * @param int $page_id Page.
	 */
	private static function is_front( int $page_id ): bool {
		return $page_id > 0
			&& absint( get_option( 'free_library_page_id', 0 ) ) === $page_id
			&& 'page' === get_option( 'show_on_front' )
			&& absint( get_option( 'page_on_front', 0 ) ) === $page_id
			&& '' !== (string) get_option( 'permalink_structure', '' );
	}

	/**
	 * Whether an address has the path of the site's start.
	 *
	 * @param string $url Address, or a path with its query.
	 */
	private static function is_start( string $url ): bool {
		return untrailingslashit( (string) wp_parse_url( $url, PHP_URL_PATH ) ) === untrailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );
	}
}

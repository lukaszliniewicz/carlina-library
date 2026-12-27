<?php
/**
 * Lead the start address, and a login, to the catalogue for themes that ask.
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
		if ( ! current_theme_supports( self::THEME_FEATURE ) ) {
			return null;
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		if ( 'get' !== $method && 'head' !== $method ) {
			return null;
		}
		// The blog on the front, which means no static front page was chosen.
		if ( ! is_front_page() || ! is_home() || is_paged() ) {
			return null;
		}
		// Only the bare address: any query string asks for something else, and
		// other paths (feeds, unknown addresses) can look like the blog too.
		$request = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only compared, never stored or printed.
		$home    = untrailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );
		if ( str_contains( $request, '?' ) || untrailingslashit( (string) wp_parse_url( $request, PHP_URL_PATH ) ) !== $home ) {
			return null;
		}
		$url = self::catalogue_url();
		// A catalogue at the start address itself would redirect for ever.
		if ( null === $url || ( null === wp_parse_url( $url, PHP_URL_QUERY ) && untrailingslashit( (string) wp_parse_url( $url, PHP_URL_PATH ) ) === $home ) ) {
			return null;
		}
		return $url;
	}
}

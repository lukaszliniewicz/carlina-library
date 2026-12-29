<?php
/**
 * Carlina Library App: looks for a site that is only a library.
 *
 * What the site does stays with the plugin. The theme asks it for the library's
 * name, an account menu and a start page, because it has no header that would
 * offer them.
 *
 * @package Carlina_Library_App
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'after_setup_theme',
	static function (): void {
		add_theme_support( 'carlina-library-name' );
		add_theme_support( 'carlina-library-account-menu' );
		add_theme_support( 'carlina-library-start-page' );
		// A library has no news to subscribe to; reading apps have their own feed.
		remove_theme_support( 'automatic-feed-links' );
	},
	20
);

add_action(
	'wp_enqueue_scripts',
	static function (): void {
		wp_enqueue_style( 'carlina-library-app', get_stylesheet_uri(), array(), wp_get_theme()->get( 'Version' ) );
	}
);

// WordPress's bar would take a strip of the window; the account menu leads to the administration.
add_filter( 'show_admin_bar', '__return_false' );

/**
 * Give the page that holds the Library the template without header and title.
 *
 * @param string[] $templates Template file names, the first that exists is used.
 * @return string[]
 */
function carlina_library_app_page_template( $templates ) {
	$page = get_post();
	if ( $page instanceof WP_Post && has_shortcode( $page->post_content, 'free_library' ) ) {
		array_unshift( $templates, 'library.php' );
	}
	return $templates;
}
add_filter( 'page_template_hierarchy', 'carlina_library_app_page_template' );

/**
 * The address of an icon: the site's own when one was chosen.
 *
 * @param int $size Width in pixels, 192 or 512.
 * @return string
 */
function carlina_library_app_icon_url( int $size ): string {
	return has_site_icon() ? get_site_icon_url( $size ) : get_theme_file_uri( "assets/icon-{$size}.png" );
}

/** Print the icons, the colours of the window's frame and the manifest for "Add to home screen". */
function carlina_library_app_head(): void {
	if ( ! has_site_icon() ) {
		printf( '<link rel="icon" type="image/svg+xml" href="%s">' . "\n", esc_url( get_theme_file_uri( 'assets/icon.svg' ) ) );
		printf( '<link rel="apple-touch-icon" href="%s">' . "\n", esc_url( carlina_library_app_icon_url( 192 ) ) );
	}
	echo '<meta name="theme-color" content="#ffffff" media="(prefers-color-scheme: light)">' . "\n";
	echo '<meta name="theme-color" content="#111820" media="(prefers-color-scheme: dark)">' . "\n";
	// With the cookies of the person, in case the site shows visitors nothing but the login page.
	printf( '<link rel="manifest" crossorigin="use-credentials" href="%s">' . "\n", esc_url( home_url( '/?carlina-library-app=manifest' ) ) );
}
add_action( 'wp_head', 'carlina_library_app_head' );
add_action( 'login_head', 'carlina_library_app_head' );

/** Answer the address of the manifest, which carries the site's name and start address. */
function carlina_library_app_manifest(): void {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reads a fixed word and changes nothing.
	if ( ! isset( $_GET['carlina-library-app'] ) || 'manifest' !== $_GET['carlina-library-app'] ) {
		return;
	}
	$name  = html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' );
	$icons = array();
	foreach ( array( 192, 512 ) as $size ) {
		foreach ( has_site_icon() ? array( 'any' ) : array( 'any', 'maskable' ) as $purpose ) {
			$icons[] = array(
				'src'     => carlina_library_app_icon_url( $size ),
				'sizes'   => "{$size}x{$size}",
				'purpose' => $purpose,
			);
		}
	}
	nocache_headers();
	header( 'Content-Type: application/manifest+json; charset=utf-8' );
	echo wp_json_encode(
		array(
			'name'             => $name,
			'short_name'       => $name,
			'start_url'        => home_url( '/' ),
			'scope'            => home_url( '/' ),
			'display'          => 'standalone',
			'background_color' => '#ffffff',
			'theme_color'      => '#ffffff',
			'icons'            => $icons,
		)
	);
	exit;
}
add_action( 'template_redirect', 'carlina_library_app_manifest', 0 );

add_action(
	'login_enqueue_scripts',
	static function (): void {
		wp_enqueue_style( 'carlina-library-app-login', get_theme_file_uri( 'assets/login.css' ), array( 'login' ), wp_get_theme()->get( 'Version' ) );
	}
);
add_filter( 'login_headerurl', static fn(): string => home_url( '/' ) );
add_filter( 'login_headertext', static fn(): string => get_bloginfo( 'name', 'display' ) );

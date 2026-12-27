<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Descriptive contract fixture follows the repository test filename convention.
/**
 * The start address leads to the catalogue only for a theme that asks, and only
 * when every condition holds.
 *
 * @package FreeLibraryTests
 */

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/' );

final class Start_Page_Redirected extends RuntimeException {}

$GLOBALS['site']  = array();
$GLOBALS['hooks'] = array();
$GLOBALS['sent']  = array();

function add_action( $hook, $callback ) {
	$GLOBALS['hooks'][] = array( $hook, $callback );
}

function add_filter( $hook, $callback, $priority = 10, $arguments = 1 ) {
	$GLOBALS['hooks'][] = array( $hook, $callback, $priority, $arguments );
}


function current_theme_supports( $feature ) {
	return 'carlina-library-start-page' === $feature && $GLOBALS['site']['support'];
}

function is_front_page() {
	return $GLOBALS['site']['front'];
}

function is_home() {
	return $GLOBALS['site']['home'];
}

function is_paged() {
	return $GLOBALS['site']['paged'];
}

function get_option( $name, $fallback = false ) {
	return 'free_library_page_id' === $name ? $GLOBALS['site']['page_id'] : $fallback;
}

function get_post( $id ) {
	return 7 === $id && null !== $GLOBALS['site']['status'] ? (object) array( 'post_status' => $GLOBALS['site']['status'] ) : null;
}

function get_permalink( $id ) {
	unset( $id );
	return $GLOBALS['site']['permalink'];
}

function home_url( $path = '' ) {
	return $GLOBALS['site']['home_url'] . $path;
}

function wp_parse_url( $url, $component = -1 ) {
	return parse_url( $url, $component ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Stub of the WordPress wrapper.
}

function untrailingslashit( $value ) {
	return rtrim( $value, '/\\' );
}

function absint( $value ) {
	return abs( (int) $value );
}

function sanitize_key( $value ) {
	return strtolower( (string) preg_replace( '/[^a-zA-Z0-9_\-]/', '', $value ) );
}

function wp_unslash( $value ) {
	return $value;
}

function nocache_headers() {
	$GLOBALS['sent'][] = 'nocache';
}

function wp_safe_redirect( $location, $status = 302 ) {
	$GLOBALS['sent'][] = array( $location, $status );
	// Stands in for the exit that follows.
	throw new Start_Page_Redirected();
}

require_once dirname( __DIR__ ) . '/free-library/includes/class-free-library-start-page.php';

Free_Library_Start_Page::register_hooks();
$hooks = array(
	array( 'template_redirect', array( Free_Library_Start_Page::class, 'maybe_redirect' ) ),
	array( 'login_redirect', array( Free_Library_Start_Page::class, 'filter_login_redirect' ), 10, 2 ),
);
if ( $hooks !== $GLOBALS['hooks'] ) {
	fwrite( STDERR, "FAIL: unexpected hooks.\n" );
	exit( 1 );
}

/**
 * Visit once and compare what was sent.
 *
 * @param string              $label    Case name.
 * @param array<string,mixed> $changes  Differences from the redirecting site.
 * @param string|null         $expected Target, or null for no redirect.
 */
function start_page_case( string $label, array $changes, ?string $expected ): void {
	$site              = $changes + array(
		'support'   => true,
		'method'    => 'GET',
		'uri'       => '/',
		'front'     => true,
		'home'      => true,
		'paged'     => false,
		'page_id'   => 7,
		'status'    => 'publish',
		'home_url'  => 'https://example.org',
		'permalink' => 'https://example.org/library/',
	);
	$GLOBALS['site']   = $site;
	$GLOBALS['sent']   = array();
	$_SERVER['REQUEST_METHOD'] = $site['method'];
	$_SERVER['REQUEST_URI']    = $site['uri'];
	try {
		Free_Library_Start_Page::maybe_redirect();
	} catch ( Start_Page_Redirected $redirected ) {
		unset( $redirected );
	}
	$wanted = null === $expected ? array() : array( 'nocache', array( $expected, 302 ) );
	if ( $wanted !== $GLOBALS['sent'] ) {
		fwrite( STDERR, "FAIL: {$label}.\n" );
		exit( 1 );
	}
}

$catalogue = 'https://example.org/library/';
start_page_case( 'a plain visit is led to the catalogue', array(), $catalogue );
start_page_case( 'so is HEAD', array( 'method' => 'HEAD' ), $catalogue );
start_page_case(
	'so is a site in a folder',
	array(
		'home_url'  => 'https://example.org/site',
		'uri'       => '/site/',
		'permalink' => 'https://example.org/site/library/',
	),
	'https://example.org/site/library/'
);
start_page_case( 'so is a site with plain permalinks', array( 'permalink' => 'https://example.org/?page_id=7' ), 'https://example.org/?page_id=7' );

start_page_case( 'the theme did not ask', array( 'support' => false ), null );
start_page_case( 'POST', array( 'method' => 'POST' ), null );
start_page_case( 'a static front page', array( 'home' => false ), null );
start_page_case( 'the posts page', array( 'front' => false ), null );
foreach ( array( '/?free_library_manage=1', '/?page_id=2', '/?s=x', '/?feed=rss2', '/?rest_route=/', '/?preview=true', '/?' ) as $uri ) {
	start_page_case( "query string {$uri}", array( 'uri' => $uri ), null );
}
foreach ( array( '/feed/', '/wp-json/', '/robots.txt', '/page/2/' ) as $uri ) {
	start_page_case( "another path {$uri}", array( 'uri' => $uri ), null );
}
start_page_case( 'a paged address', array( 'paged' => true ), null );
start_page_case( 'no catalogue page', array( 'page_id' => 0 ), null );
start_page_case( 'a deleted catalogue page', array( 'status' => null ), null );
start_page_case( 'a draft catalogue page', array( 'status' => 'draft' ), null );
start_page_case( 'a private catalogue page', array( 'status' => 'private' ), null );
start_page_case( 'no permalink', array( 'permalink' => false ), null );
start_page_case( 'the catalogue at the start address', array( 'permalink' => 'https://example.org/' ), null );

/**
 * Log in once and compare where the person is sent.
 *
 * @param string              $label     Case name.
 * @param array<string,mixed> $changes   Differences from the redirecting site.
 * @param mixed               $requested Destination the request asked for.
 * @param string              $expected  Destination after the filter.
 */
function start_page_login_case( string $label, array $changes, $requested, string $expected ): void {
	$GLOBALS['site'] = $changes + array(
		'support'   => true,
		'page_id'   => 7,
		'status'    => 'publish',
		'permalink' => 'https://example.org/library/',
	);
	if ( Free_Library_Start_Page::filter_login_redirect( 'https://example.org/wp-admin/', $requested ) !== $expected ) {
		fwrite( STDERR, "FAIL: {$label}.\n" );
		exit( 1 );
	}
}

$admin = 'https://example.org/wp-admin/';
start_page_login_case( 'a login that asked for nothing lands in the catalogue', array(), '', $catalogue );
start_page_login_case( 'login: the theme did not ask', array( 'support' => false ), '', $admin );
start_page_login_case( 'login: a destination was asked for', array(), $admin, $admin );
start_page_login_case( 'login: no catalogue page', array( 'page_id' => 0 ), '', $admin );
start_page_login_case( 'login: a deleted catalogue page', array( 'status' => null ), '', $admin );
start_page_login_case( 'login: a draft catalogue page', array( 'status' => 'draft' ), '', $admin );
start_page_login_case( 'login: no permalink', array( 'permalink' => false ), '', $admin );

echo "Start page redirect passed.\n";

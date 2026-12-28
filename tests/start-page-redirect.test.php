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

function is_page() {
	return ! $GLOBALS['site']['home'];
}

function is_preview() {
	return $GLOBALS['site']['preview'] ?? false;
}

function get_queried_object_id() {
	return $GLOBALS['site']['queried'] ?? 0;
}

function _get_page_link( $id ) {
	return "https://example.org/own/{$id}/";
}

function get_option( $name, $fallback = false ) {
	if ( 'free_library_page_id' === $name ) {
		return $GLOBALS['site']['page_id'];
	}
	return $GLOBALS['site']['options'][ $name ] ?? $fallback;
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
	array( 'page_link', array( Free_Library_Start_Page::class, 'filter_page_link' ), 10, 2 ),
	array( 'redirect_canonical', array( Free_Library_Start_Page::class, 'filter_canonical' ), 10, 1 ),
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

// The catalogue as the front page of a site: it keeps its own address, and `/` leads there under any theme.
$front = array(
	'support' => false,
	'home'    => false,
	'queried' => 7,
	'options' => array(
		'show_on_front'       => 'page',
		'page_on_front'       => '7',
		'permalink_structure' => '/%postname%/',
	),
);
start_page_case( 'front: `/` leads to the catalogue', $front, $catalogue );
start_page_case( 'front: with what the address carried', array( 'uri' => '/?utm_source=a&b=1' ) + $front, $catalogue . '?utm_source=a&b=1' );
start_page_case( 'front: the catalogue itself stays', array( 'uri' => '/library/' ) + $front, null );
start_page_case( 'front: a work stays', array( 'uri' => '/library/item/a/' ) + $front, null );
start_page_case( 'front: a preview stays', array( 'preview' => true ) + $front, null );
start_page_case( 'front: no loop when another plugin says `/`', array( 'permalink' => 'https://example.org/' ) + $front, null );
/**
 * The site above with other options.
 *
 * @param array<string,string> $options Options.
 */
$other = static fn( array $options ): array => array( 'options' => $options + $front['options'] ) + $front;
foreach (
	array(
		'the catalogue is the front page' => array( $front, 'https://example.org/own/7/', false ),
		'another page is'                 => array( $other( array( 'page_on_front' => '8' ) ), 'https://example.org/', 'https://example.org/?a=1' ),
		'the blog is'                     => array( $other( array( 'show_on_front' => 'posts' ) ), 'https://example.org/', 'https://example.org/?a=1' ),
		'plain addresses'                 => array( $other( array( 'permalink_structure' => '' ) ), 'https://example.org/', 'https://example.org/?a=1' ),
	) as $label => list( $site, $address, $canonical )
) {
	$GLOBALS['site'] = $site + array(
		'page_id'  => 7,
		'home_url' => 'https://example.org',
	);
	if ( Free_Library_Start_Page::filter_page_link( 'https://example.org/', 7 ) !== $address
		|| Free_Library_Start_Page::filter_page_link( 'https://example.org/about/', 8 ) !== 'https://example.org/about/'
		|| Free_Library_Start_Page::filter_canonical( 'https://example.org/?a=1' ) !== $canonical
		|| Free_Library_Start_Page::filter_canonical( 'https://example.org/library/item/a/' ) !== 'https://example.org/library/item/a/'
		|| false !== Free_Library_Start_Page::filter_canonical( false ) ) {
		fwrite( STDERR, "FAIL: addresses when {$label}.\n" );
		exit( 1 );
	}
}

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

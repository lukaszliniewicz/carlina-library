<?php
/**
 * What WordPress hears about new versions: only of this plugin, only of a whole release, and nothing where a host installs them.
 *
 * @package FreeLibraryTests
 */

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/' );
define( 'KB_IN_BYTES', 1024 );
define( 'FREE_LIBRARY_PLUGIN_DIR', dirname( __DIR__ ) . '/free-library/' );
define( 'FREE_LIBRARY_VERSION', '1.2.3' );

$GLOBALS['asked'] = array();

function add_filter( $hook, $callback, $priority = 10, $arguments = 1 ) {
	$GLOBALS['hooks'][ $hook ] = array( $callback, $arguments );
}
function apply_filters( $hook, $value ) {
	return $GLOBALS['wanted'][ $hook ] ?? $value;
}
function plugin_basename( $file ) {
	return basename( dirname( $file ) ) . '/' . basename( $file );
}
function wp_safe_remote_get( $url, $arguments ) {
	$GLOBALS['asked'][] = array( $url, $arguments );
	return $GLOBALS['response'];
}
function wp_remote_retrieve_response_code( $response ) {
	return is_array( $response ) ? $response['code'] : '';
}
function wp_remote_retrieve_body( $response ) {
	return is_array( $response ) ? $response['body'] : '';
}
function get_file_data( $file, $headers ) {
	$text = (string) file_get_contents( $file );
	return array_map( static fn( $header ) => 1 === preg_match( '/^ \* ' . $header . ':\s+(.+)$/m', $text, $found ) ? $found[1] : '', $headers );
}
function esc_html( $text ) {
	return htmlspecialchars( $text, ENT_QUOTES );
}
function esc_html__( $text, $domain ) {
	return 'free-library' === $domain ? $text : '';
}
function esc_url( $url ) {
	return $url;
}
final class Free_Library_Installation_Context {
	const COMPATIBILITY_PROFILE_IARF = 'iarf';
	public static function get_current(): array {
		return array( 'compatibility_profile' => $GLOBALS['profile'] );
	}
}

require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/class-free-library-update-notice.php';

function update_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

/**
 * What the filter answers.
 *
 * @param mixed $release  Body of GitHub's answer, or an object for a failed request.
 * @param array{code?:int,file?:string,profile?:string,known?:mixed} $changes Differences from an ordinary question.
 */
function update_answer( mixed $release, array $changes = array() ): mixed {
	$GLOBALS['response'] = is_object( $release ) ? $release : array( 'code' => $changes['code'] ?? 200, 'body' => is_string( $release ) ? $release : json_encode( $release ) );
	$GLOBALS['profile']  = $changes['profile'] ?? 'neutral';
	$GLOBALS['asked']    = array();
	return call_user_func( $GLOBALS['hooks']['update_plugins_github.com'][0], $changes['known'] ?? false, array(), $changes['file'] ?? 'free-library/free-library.php' );
}

Free_Library_Update_Notice::register_hooks();
update_assert( 3 === $GLOBALS['hooks']['update_plugins_github.com'][1], 'the filter gets the name of the plugin' );

$release = array(
	'tag_name' => 'v1.7.195',
	'html_url' => 'https://elsewhere.example/',
	'assets'   => array( array( 'name' => 'SHA256SUMS.txt' ), array( 'name' => 'free-library.zip', 'browser_download_url' => 'https://elsewhere.example/free-library.zip' ) ),
);
$whole   = array(
	'slug'    => 'carlina-library',
	'version' => '1.7.195',
	'url'     => 'https://github.com/lukaszliniewicz/carlina-library/releases/tag/v1.7.195',
	'package' => 'https://github.com/lukaszliniewicz/carlina-library/releases/download/v1.7.195/free-library.zip',
);
update_assert( $whole === update_answer( $release ), 'a whole release is told, with addresses of the Library\'s own repository only' );
list( $url, $arguments ) = $GLOBALS['asked'][0];
update_assert( 1 === count( $GLOBALS['asked'] ) && 'https://api.github.com/repos/lukaszliniewicz/carlina-library/releases/latest' === $url, 'one question is asked' );
update_assert( 'Carlina-Library/1.2.3' === $arguments['user-agent'] && $arguments['timeout'] <= 5 && 0 === $arguments['redirection'], 'without the address of the site, and without waiting long' );

$other = array( 'version' => '9' );
foreach (
	array(
		'another plugin from GitHub'       => array( $release, array( 'file' => 'other/other.php' ), 0 ),
		'a site whose host installs it'    => array( $release, array( 'profile' => 'iarf' ), 0 ),
		'a request that failed'            => array( new stdClass(), array(), 1 ),
		'an answer that is no success'     => array( $release, array( 'code' => 403 ), 1 ),
		'an answer that is no data'        => array( '<html>', array(), 1 ),
		'a release without the plugin yet' => array( array( 'assets' => array() ) + $release, array(), 1 ),
		'a version that is none'           => array( array( 'tag_name' => "v1.7.195\n" ) + $release, array(), 1 ),
		'a trial version'                  => array( array( 'tag_name' => 'v1.8.0-rc.1' ) + $release, array(), 1 ),
	) as $case => list( $body, $changes, $questions )
) {
	update_assert( $other === update_answer( $body, $changes + array( 'known' => $other ) ) && count( $GLOBALS['asked'] ) === $questions, "{$case} changes nothing" );
}
$GLOBALS['wanted']['free_library_update_check'] = false;
update_assert( false === update_answer( $release ) && array() === $GLOBALS['asked'], 'a site can switch it off' );

// The window "View details" is filled here, for this plugin and no other: WordPress.org does not know it.
list( $details, $accepted ) = $GLOBALS['hooks']['plugins_api'];
update_assert( 3 === $accepted, 'the window gets the question' );
$window = $details( false, 'plugin_information', (object) array( 'slug' => $whole['slug'] ) );
update_assert( 'Carlina Library' === $window->name && $whole['slug'] === $window->slug && 'Lukasz Liniewicz' === $window->author, 'the window names the plugin and its author' );
update_assert( 'https://github.com/lukaszliniewicz/carlina-library' === $window->homepage && str_contains( $window->sections['changelog'], '<a href="https://github.com/lukaszliniewicz/carlina-library/releases" target="_blank">' ), 'and links to the releases' );
update_assert( ! isset( $window->download_link ), 'it offers no download of its own' );
foreach ( array( array( 'plugin_information', (object) array( 'slug' => 'other' ) ), array( 'query_plugins', (object) array( 'slug' => $whole['slug'] ) ), array( 'plugin_information', new stdClass() ), array( 'plugin_information', array() ) ) as list( $action, $question ) ) {
	update_assert( 'known' === $details( 'known', $action, $question ), 'other questions are left alone' );
}

// WordPress asks this filter because of the header, by the host in it.
$header = (string) file_get_contents( FREE_LIBRARY_PLUGIN_DIR . 'free-library.php' );
update_assert( 1 === preg_match( '#^ \* Update URI:\s+https://github\.com/lukaszliniewicz/carlina-library$#m', $header ), 'the header leads to the filter' );

fwrite( STDOUT, "Update notice passed.\n" );

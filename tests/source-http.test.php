<?php
/**
 * One bounded, pinned request, against a real server on the loopback address.
 *
 * With `--without-curl` it runs as a child in which cURL is disabled.
 */

require __DIR__ . '/fixtures/source-connector-bootstrap.php';
require dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-source-http.php';

// Names that no DNS knows: a request can only arrive if its address is pinned.
define( 'CARLINA_LIBRARY_ALLOWED_HOSTS', 'pinned.invalid, localhost' );
$http = new Free_Library_Source_HTTP( new Free_Library_Source_Egress( static fn( string $host ) => array( '127.0.0.1' ) ) );

if ( '--without-curl' === ( $argv[1] ?? '' ) ) {
	connector_same( array( 'state' => 'failed', 'reason' => 'no_pinning' ), $http->request( 'GET', 'http://pinned.invalid/echo' ), 'Without cURL nothing is sent.' );
	connector_same( array(), $GLOBALS['connector_requests'], 'Without cURL WordPress is not asked.' );
	exit( 0 );
}

list( $port, $log ) = connector_server();
$base = 'http://pinned.invalid:' . $port . '/';

connector_same( array( 'state' => 'failed', 'reason' => 'refused_address' ), $http->request( 'GET', 'http://unlisted.invalid:' . $port . '/echo' ), 'An address that is not admitted is not asked.' );
connector_same( array(), $GLOBALS['connector_requests'], 'Nothing was sent to it.' );

$answer = $http->request( 'GET', $base . 'echo' );
connector_same( array( 'answered', 200, 'hello' ), array( $answer['state'], $answer['status'], $answer['body'] ), 'The pinned address answers.' );
connector_same( 'yes', $answer['headers']['x-mixed-case'], 'Header names are lower case.' );
$http->request( 'GET', $base . 'echo' );
connector_assert( ! str_contains( (string) file_get_contents( $log ), 'session=1' ), 'No cookie is kept.' );
connector_assert( str_contains( (string) file_get_contents( $log ), 'agent=Carlina-Library/9.9.9' . "\n" ), 'The agent names the product and version only.' );
connector_same( 0, connector_filter_count(), 'Every hook is removed again.' );

$weaken = static function ( $args ) {
	$args['sslverify']   = false;
	$args['redirection'] = 5;
	return $args;
};
add_filter( 'http_request_args', $weaken );
$http->request( 'GET', $base . 'echo' );
$sent = end( $GLOBALS['connector_requests'] )[1];
connector_same( array( true, 0 ), array( $sent['sslverify'], $sent['redirection'] ), 'No filter switches off verification or follows redirects.' );
remove_filter( 'http_request_args', $weaken );

$answer = $http->request( 'GET', $base . 'redirect' );
connector_same( 302, $answer['status'], 'A redirect is returned, not followed.' );
connector_assert( ! str_contains( (string) file_get_contents( $log ), 'elsewhere' ), 'The redirect target was not asked.' );

$started = microtime( true );
connector_same( array( 'state' => 'failed', 'reason' => 'too_large' ), $http->request( 'GET', $base . 'large', array( 'max_bytes' => 100000 ) ), 'The byte limit is enforced.' );
$file = tempnam( sys_get_temp_dir(), 'cl-test' );
register_shutdown_function( static fn() => is_file( $file ) && unlink( $file ) );
connector_same( 'too_large', $http->request( 'GET', $base . 'large', array( 'max_bytes' => 100000, 'to_file' => $file ) )['reason'], 'The byte limit holds for a file.' );
clearstatcache();
connector_assert( filesize( $file ) <= 100000, 'No more than the limit is written.' );

$answer = $http->request( 'GET', $base . 'whole', array( 'stop_on' => array( 200 ), 'to_file' => $file ) );
connector_same( array( 'answered', 200 ), array( $answer['state'], $answer['status'] ), 'A status that is not wanted is reported.' );
clearstatcache();
connector_same( 0, filesize( $file ), 'Its body is not received.' );

$logged = static fn(): string => (string) file_get_contents( $log );
$before = strlen( $logged() );
connector_same( "\x1f\x8b", substr( $http->request( 'GET', $base . 'gzip' )['body'], 0, 2 ), 'A compressed body nobody asked for is passed on as it is.' );
connector_same( 'not gzip', substr( $http->request( 'GET', $base . 'broken-gzip' )['body'], -8 ), 'A broken one too.' );
connector_same( 2, substr_count( substr( $logged(), $before ), 'gzip' ), 'And neither is asked for twice.' );
$answer = $http->request( 'GET', $base . 'echo', array( 'to_file' => $file ) );
connector_same( array( $file, 'hello' ), array( $answer['file'], file_get_contents( $file ) ), 'The body can go to a file.' );

connector_same( array( 'state' => 'failed', 'reason' => 'timed_out' ), $http->request( 'GET', $base . 'slow', array( 'timeout' => 1 ) ), 'A slow body times out.' );
connector_same( 'unreachable', $http->request( 'GET', 'http://pinned.invalid:1/' )['reason'], 'A closed port is unreachable.' );

// A body from a file, whole or in part.
$upload = tempnam( sys_get_temp_dir(), 'cl-test' );
register_shutdown_function( static fn() => is_file( $upload ) && unlink( $upload ) );
$content = random_bytes( 3000000 );
file_put_contents( $upload, $content );
$put = static fn( array $options, string $path = 'upload', string $method = 'PUT' ): array => $http->request( $method, $base . $path, array( 'body_file' => $upload ) + $options );
connector_same( 'PUT 3000000 ' . hash( 'sha256', $content ) . ' 3000000 -', $put( array() )['body'], 'The whole file, with its length and nothing to wait for.' );
connector_same( 'PUT 1000 ' . hash( 'sha256', substr( $content, 500, 1000 ) ) . ' 1000 -', $put( array( 'body_offset' => 500, 'body_length' => 1000 ) )['body'], 'A part of it.' );
connector_same( 'PUT 0 ' . hash( 'sha256', '' ) . ' 0 -', $put( array( 'body_offset' => 3000000 ) )['body'], 'Nothing of it.' );
foreach ( array(
	$put( array( 'body_offset' => 3000001 ) ),
	$put( array( 'body_offset' => 1, 'body_length' => 3000000 ) ),
	$put( array(), 'upload', 'POST' ),
	$http->request( 'PUT', $base . 'upload', array( 'body_file' => $upload . '.not' ) ),
) as $answer ) {
	connector_same( array( 'state' => 'failed', 'reason' => 'unreachable' ), $answer, 'What cannot be sent is not sent.' );
}
connector_same( array( 'state' => 'failed', 'reason' => 'timed_out' ), $put( array( 'body_length' => 100, 'timeout' => 1 ), 'upload-slow' ), 'An upload that stands still is given up.' );
connector_same( 0, connector_filter_count(), 'Every hook is removed again.' );

$GLOBALS['connector_transport'] = 'streams';
$other = new Free_Library_Source_HTTP( new Free_Library_Source_Egress( static fn() => array( '93.184.216.34' ) ) );
$blocked = static function ( $pre ) {
	return new WP_Error( 'blocked', 'blocked' );
};
add_filter( 'pre_http_request', $blocked );
connector_same( 'unreachable', $other->request( 'GET', 'https://cloud.example/' )['reason'], 'A site filter can block a request.' );
remove_filter( 'pre_http_request', $blocked );
$mock = static function () {
	return array(
		'headers'  => array( 'X-Test' => 'a' ),
		'body'     => 'mocked',
		'response' => array( 'code' => 200 ),
	);
};
add_filter( 'pre_http_request', $mock );
connector_same( 'mocked', $other->request( 'GET', 'https://cloud.example/' )['body'], 'A site filter can answer a request.' );
connector_same( 'too_large', $other->request( 'GET', 'https://cloud.example/', array( 'max_bytes' => 3 ) )['reason'], 'The limit holds for a filtered answer.' );
connector_same( array( 200, '' ), array_values( array_intersect_key( $other->request( 'GET', 'https://cloud.example/', array( 'max_bytes' => 3, 'stop_on' => array( 200 ) ) ), array_flip( array( 'status', 'body' ) ) ) ), 'A body that is not wanted is not taken from it.' );
remove_filter( 'pre_http_request', $mock );
connector_same( array( 'state' => 'failed', 'reason' => 'no_pinning' ), $http->request( 'GET', 'http://localhost:' . $port . '/echo' ), 'An answer from an unpinned transport is dropped.' );
$GLOBALS['connector_transport'] = 'curl';

$secret = 'do-not-repeat-this';
$answer = $http->request( 'GET', 'http://pinned.invalid:1/', array( 'headers' => array( 'Authorization' => $secret ) ) );
connector_assert( ! str_contains( var_export( $answer, true ), $secret ), 'No credential comes back.' );

passthru( escapeshellarg( PHP_BINARY ) . ' -d disable_functions=curl_init ' . escapeshellarg( __FILE__ ) . ' --without-curl', $status );
connector_same( 0, $status, 'The child without cURL passes.' );

echo "Source HTTP contract passed.\n";

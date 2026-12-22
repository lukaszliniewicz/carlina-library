<?php
/**
 * The few WordPress functions the source connector tests need.
 *
 * `wp_remote_request` behaves like the WordPress cURL transport where it
 * matters here: the same filters, its own header and body callbacks set before
 * `http_api_curl`, and a WP_Error carrying the cURL error number.
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'FREE_LIBRARY_VERSION', '9.9.9' );

$GLOBALS['connector_environment'] = 'local';
$GLOBALS['connector_filters']     = array();
$GLOBALS['connector_requests']    = array();
$GLOBALS['connector_transport']   = 'curl';

function connector_assert( $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

function connector_same( $expected, $actual, string $message ): void {
	connector_assert( $expected === $actual, $message . ' (expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ')' );
}

function wp_get_environment_type() {
	return $GLOBALS['connector_environment'];
}

function wp_parse_url( $url, $component = -1 ) {
	return parse_url( $url, $component );
}

function add_filter( $name, $callback, $priority = 10, $arguments = 1 ) {
	$GLOBALS['connector_filters'][ $name ][ $priority ][] = array( $callback, $arguments );
	return true;
}

function remove_filter( $name, $callback, $priority = 10 ) {
	foreach ( $GLOBALS['connector_filters'][ $name ][ $priority ] ?? array() as $index => $filter ) {
		if ( $filter[0] === $callback ) {
			unset( $GLOBALS['connector_filters'][ $name ][ $priority ][ $index ] );
		}
	}
	return true;
}

function add_action( $name, $callback, $priority = 10, $arguments = 1 ) {
	return add_filter( $name, $callback, $priority, $arguments );
}

function remove_action( $name, $callback, $priority = 10 ) {
	return remove_filter( $name, $callback, $priority );
}

function apply_filters( $name, $value, ...$arguments ) {
	$priorities = $GLOBALS['connector_filters'][ $name ] ?? array();
	ksort( $priorities );
	foreach ( $priorities as $filters ) {
		foreach ( $filters as $filter ) {
			$value = $filter[0]( ...array_slice( array_merge( array( $value ), $arguments ), 0, $filter[1] ) );
		}
	}
	return $value;
}

function connector_filter_count(): int {
	return array_sum( array_map( static fn( $priorities ) => array_sum( array_map( 'count', $priorities ) ), $GLOBALS['connector_filters'] ) );
}

final class WP_Error {
	public function __construct( public string $code, private string $message = '', public array $data = array() ) {}
	public function get_error_code(): string {
		return $this->code;
	}
	public function get_error_data(): array {
		return $this->data;
	}
	public function get_error_message(): string {
		return $this->message;
	}
}

function is_wp_error( $value ): bool {
	return $value instanceof WP_Error;
}

function wp_remote_retrieve_response_code( $response ) {
	return $response['response']['code'];
}

function wp_remote_retrieve_headers( $response ) {
	return $response['headers'];
}

function wp_remote_retrieve_body( $response ) {
	return $response['body'];
}

function wp_remote_request( $url, $args ) {
	$args                            = apply_filters( 'http_request_args', $args, $url );
	$GLOBALS['connector_requests'][] = array( $url, $args );
	$pre                             = apply_filters( 'pre_http_request', false, $args, $url );
	if ( false !== $pre ) {
		return $pre;
	}
	$handle  = curl_init( $url );
	$headers = array();
	$body    = '';
	$lines   = array();
	foreach ( $args['headers'] as $name => $value ) {
		$lines[] = $name . ': ' . $value;
	}
	curl_setopt_array(
		$handle,
		array(
			CURLOPT_CUSTOMREQUEST  => $args['method'],
			CURLOPT_HTTPHEADER     => $lines,
			CURLOPT_USERAGENT      => $args['user-agent'],
			CURLOPT_TIMEOUT        => $args['timeout'],
			CURLOPT_HEADERFUNCTION => static function ( $handle, $line ) use ( &$headers ) {
				if ( str_contains( $line, ':' ) ) {
					list( $name, $value )                 = explode( ':', $line, 2 );
					$headers[ strtolower( trim( $name ) ) ] = trim( $value );
				}
				return strlen( $line );
			},
			CURLOPT_WRITEFUNCTION  => static function ( $handle, $chunk ) use ( &$body ) {
				$body .= $chunk;
				return strlen( $chunk );
			},
		)
	);
	// As the WordPress transport does: a HEAD answer has no body to wait for.
	if ( 'HEAD' === $args['method'] ) {
		curl_setopt( $handle, CURLOPT_NOBODY, true );
	}
	if ( null !== $args['body'] ) {
		curl_setopt( $handle, CURLOPT_POSTFIELDS, $args['body'] );
	}
	if ( 'curl' === $GLOBALS['connector_transport'] ) {
		$hook = array( $handle, $args, $url );
		foreach ( $GLOBALS['connector_filters']['http_api_curl'] ?? array() as $filters ) {
			foreach ( $filters as $filter ) {
				$filter[0]( ...array_slice( $hook, 0, $filter[1] ) );
			}
		}
	}
	curl_exec( $handle );
	if ( 0 !== curl_errno( $handle ) ) {
		return new WP_Error( 'http_request_failed', 'cURL error ' . curl_errno( $handle ) . ': ' . curl_error( $handle ) );
	}
	return array(
		'headers'  => $headers,
		'body'     => $body,
		'response' => array( 'code' => curl_getinfo( $handle, CURLINFO_RESPONSE_CODE ) ),
	);
}

/** Start the test server on a free loopback port; it is stopped when the test ends. */
function connector_server( string $router = 'webdav-test-server.php' ): array {
	$socket = stream_socket_server( 'tcp://127.0.0.1:0' );
	$port   = (int) substr( strrchr( (string) stream_socket_get_name( $socket, false ), ':' ), 1 );
	fclose( $socket );
	$log     = tempnam( sys_get_temp_dir(), 'cl-server' );
	$process = proc_open(
		array( PHP_BINARY, '-n', '-S', '127.0.0.1:' . $port, __DIR__ . '/' . $router ),
		array(
			0 => array( 'file', '/dev/null', 'r' ),
			1 => array( 'file', '/dev/null', 'w' ),
			2 => array( 'file', '/dev/null', 'w' ),
		),
		$pipes,
		null,
		array( 'WEBDAV_TEST_LOG' => $log )
	);
	connector_assert( is_resource( $process ), 'The test server could not start.' );
	register_shutdown_function(
		static function () use ( $process, $log ): void {
			proc_terminate( $process );
			proc_close( $process );
			unlink( $log );
		}
	);
	for ( $attempt = 0; $attempt < 200; $attempt++ ) {
		$connection = @fsockopen( '127.0.0.1', $port );
		if ( $connection ) {
			fclose( $connection );
			return array( $port, $log );
		}
		usleep( 25000 );
	}
	connector_assert( false, 'The test server did not listen.' );
}

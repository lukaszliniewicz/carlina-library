<?php
/**
 * Synthetic HTTP/TLS peer confined to the owned internal native-test network.
 *
 * @package FreeLibrary\Tests\Integration
 */

declare( strict_types=1 );

$context = stream_context_create(
	array(
		'ssl' => array(
			'local_cert' => '/fixture/tls/server.pem',
			'local_pk'   => '/fixture/tls/server.key',
		),
	)
);
$plain   = stream_socket_server( 'tcp://0.0.0.0:80', $error_number, $error_message );
$tls     = stream_socket_server( 'tls://0.0.0.0:443', $error_number, $error_message, STREAM_SERVER_BIND | STREAM_SERVER_LISTEN, $context );
if ( ! is_resource( $plain ) || ! is_resource( $tls ) ) {
	throw new RuntimeException( 'Owned native listeners unavailable.' );
}
file_put_contents( '/evidence/ready', 'ready' );
$deadline = microtime( true ) + 100;
while ( microtime( true ) < $deadline ) {
	$read   = array( $plain, $tls );
	$write  = array();
	$except = array();
	if ( 0 === stream_select( $read, $write, $except, 1 ) ) {
		continue;
	}
	foreach ( $read as $listener ) {
		// The untrusted-CA and hostname cases deliberately abort a TLS handshake.
		set_error_handler( static fn(): bool => true );
		try {
			$connection = stream_socket_accept( $listener, 2 );
		} finally {
			restore_error_handler();
		}
		if ( ! is_resource( $connection ) ) {
			continue;
		}
		stream_set_timeout( $connection, 3 );
		$first = fgets( $connection, 4096 );
		if ( ! is_string( $first ) || ! preg_match( '~\AGET ([^ ]+) HTTP/1\.[01]\r?\n\z~', $first, $match ) ) {
			fclose( $connection );
			continue;
		}
		$header_bytes = 0;
		while ( is_string( $line = fgets( $connection, 4096 ) ) && "\r\n" !== $line && "\n" !== $line ) {
			$header_bytes += strlen( $line );
			if ( $header_bytes > 32768 ) {
				break;
			}
		}
		$request_path = parse_url( $match[1], PHP_URL_PATH );
		$request_path = is_string( $request_path ) ? $request_path : '/unknown';
		$body         = 'native-cover-payload';
		$code         = 200;
		$headers      = array( 'Content-Type: image/png', 'Connection: close' );
		$label        = ltrim( $request_path, '/' );
		if ( ! in_array( $request_path, array( '/ok', '/keep//ok', '/root', '/relative', '/query', '/cdn', '/private', '/rebind', '/bad-status', '/bad-mime', '/empty', '/declared', '/overflow', '/headers', '/gzip', '/stall' ), true ) && ! preg_match( '~\A/hop/[0-4]\z~', $request_path ) ) {
			$request_path = '/unknown';
			$label        = 'unknown';
		}
		file_put_contents(
			'/evidence/requests.jsonl',
			json_encode(
				array(
					'label'  => $label,
					'method' => 'GET',
				)
			) . "\n",
			FILE_APPEND | LOCK_EX
		);
		if ( '/keep//ok' === $request_path ) {
			$body = 'native-empty-segment-payload';
		} elseif ( in_array( $request_path, array( '/root', '/relative', '/query', '/cdn', '/private', '/rebind' ), true ) ) {
			$code      = 302;
			$locations = array(
				'/root'     => '/ok',
				'/relative' => 'ok',
				'/query'    => '?complete=1',
				'/cdn'      => 'https://cdn.fixture.invalid/ok',
				'/private'  => 'http://127.0.0.1/ok',
				'/rebind'   => '/ok',
			);
			if ( '/query' === $request_path && str_contains( $match[1], 'complete=1' ) ) {
				$code = 200;
			} else {
				$headers[] = 'Location: ' . $locations[ $request_path ];
			}
		} elseif ( preg_match( '~\A/hop/([0-4])\z~', $request_path, $hop ) ) {
			$code      = 302;
			$headers[] = 'Location: /hop/' . ( (int) $hop[1] + 1 );
		} elseif ( '/bad-status' === $request_path || '/unknown' === $request_path ) {
			$code = 404;
		} elseif ( '/bad-mime' === $request_path ) {
			$headers[0] = 'Content-Type: text/html';
		} elseif ( '/empty' === $request_path ) {
			$body = '';
		} elseif ( '/overflow' === $request_path || '/declared' === $request_path ) {
			$body = str_repeat( 'x', 8388609 );
		} elseif ( '/headers' === $request_path ) {
			$headers[] = 'X-Filler: ' . str_repeat( 'h', 32768 );
		} elseif ( '/gzip' === $request_path ) {
			$body      = gzencode( str_repeat( 'g', 8388609 ) );
			$headers[] = 'Content-Encoding: gzip';
		} elseif ( '/stall' === $request_path ) {
			usleep( 18000000 );
		}
		if ( '/overflow' !== $request_path ) {
			$headers[] = 'Content-Length: ' . strlen( $body );
		}
		$response        = 'HTTP/1.1 ' . $code . ' Synthetic' . "\r\n" . implode( "\r\n", $headers ) . "\r\n\r\n" . $body;
		$offset          = 0;
		$response_length = strlen( $response );
		// Deliberate cap/time/TLS aborts may close the peer before the write ends.
		set_error_handler( static fn(): bool => true );
		try {
			while ( $offset < $response_length ) {
				$written = fwrite( $connection, substr( $response, $offset, 65536 ) );
				if ( ! is_int( $written ) || $written < 1 ) {
					break;
				}
				$offset += $written;
			}
		} finally {
			restore_error_handler();
			fclose( $connection );
		}
	}
}
fclose( $plain );
fclose( $tls );

<?php
/**
 * A mail server for container/test.sh and nothing else: it takes one message at
 * a time and prints what it got.
 *
 *   php test-mail-server.php <port> <starttls|tls|plain> <password>
 *
 * @package Carlina_Library_Container
 */

list( , $port, $mode, $password ) = $argv;
$context = stream_context_create(
	array(
		'ssl' => array(
			'local_cert' => __DIR__ . '/mail.crt',
			'local_pk'   => __DIR__ . '/mail.key',
		),
	)
);
// Docker lets a container's ordinary user listen on the low ports too.
$server = stream_socket_server( "tcp://0.0.0.0:{$port}", $code, $message, STREAM_SERVER_BIND | STREAM_SERVER_LISTEN, $context );
if ( ! $server ) {
	fwrite( STDERR, "{$message}\n" );
	exit( 1 );
}

while ( true ) {
	$client = @stream_socket_accept( $server, 3600 );
	if ( ! $client ) {
		continue;
	}
	$encrypted = 'tls' === $mode;
	if ( $encrypted && ! @stream_socket_enable_crypto( $client, true, STREAM_CRYPTO_METHOD_TLS_SERVER ) ) {
		continue;
	}
	$say = static function ( string $line ) use ( $client ): void {
		@fwrite( $client, "{$line}\r\n" );
	};
	$say( '220 mail ready' );
	$login = '';
	while ( false !== ( $line = fgets( $client ) ) ) {
		$line = rtrim( $line, "\r\n" );
		$verb = strtoupper( substr( $line, 0, 4 ) );
		if ( 'EHLO' === $verb ) {
			$say( '250-mail' );
			if ( 'starttls' === $mode && ! $encrypted ) {
				$say( '250-STARTTLS' );
			}
			$say( '250 AUTH LOGIN PLAIN' );
		} elseif ( 'STAR' === $verb && 'starttls' === $mode ) {
			$say( '220 go on' );
			$encrypted = (bool) @stream_socket_enable_crypto( $client, true, STREAM_CRYPTO_METHOD_TLS_SERVER );
		} elseif ( 'AUTH' === $verb ) {
			if ( str_starts_with( strtoupper( $line ), 'AUTH LOGIN' ) ) {
				$say( '334 VXNlcm5hbWU6' );
				fgets( $client );
				$say( '334 UGFzc3dvcmQ6' );
				$login = (string) base64_decode( trim( (string) fgets( $client ) ) );
			} else {
				$parts = explode( "\0", (string) base64_decode( (string) substr( $line, 11 ) ) );
				$login = (string) end( $parts );
			}
			echo 'login over ', $encrypted ? 'TLS' : 'plain text', $login === $password ? ' ok' : ' wrong', "\n";
			$say( $login === $password ? '235 welcome' : '535 no' );
		} elseif ( 'DATA' === $verb ) {
			$say( '354 go on' );
			while ( false !== ( $data = fgets( $client ) ) && '.' !== rtrim( $data, "\r\n" ) ) {
				echo $data;
			}
			$say( '250 taken' );
		} elseif ( 'QUIT' === $verb ) {
			$say( '221 bye' );
			break;
		} else {
			$say( '250 ok' );
		}
	}
	fclose( $client );
}

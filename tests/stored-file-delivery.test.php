<?php
/**
 * What a reader is sent for a stored file, on the download route and on the
 * in-app reader's route: the status, every header, the bytes or the refusal,
 * and the Library's own log lines. The answers are recorded in
 * fixtures/stored-file-delivery.json.
 *
 * Each request runs in its own php-cgi process, so the headers are real.
 * Run with --record only when what is sent is meant to change.
 *
 * @package FreeLibrary
 */

declare(strict_types=1);

const RECORD_FILE = __DIR__ . '/fixtures/stored-file-delivery.json';
const SHORT_BYTES = "%PDF-1.7\n\x00\x01\xfe\xff stored file bytes 0123456789\n";
const ROUTES      = array( 'download', 'reader' );
const STORAGES    = array( 'server', 'media', 'drive' );

if ( 'cgi-fcgi' === PHP_SAPI ) {
	stored_file_answer( (array) json_decode( (string) getenv( 'STORED_FILE_CASE' ), true ) );
	exit;
}

exit( stored_file_run( in_array( '--record', $argv, true ) ) );

/** The bytes of a named file. */
function stored_file_bytes( string $name ): string {
	if ( 'empty' === $name ) {
		return '';
	}
	if ( 'large' === $name ) {
		return substr( str_repeat( "0123456789abcdefghijklmnopqrstuv\x00\xff", 80000 ), 0, 2500000 );
	}
	return SHORT_BYTES;
}

/** Every request that is asked. */
function stored_file_cases(): array {
	$requests = array(
		'no-range'     => array(),
		'first-bytes'  => array( 'range' => 'bytes=0-4' ),
		'middle'       => array( 'range' => 'bytes=9-20' ),
		'open-end'     => array( 'range' => 'bytes=13-' ),
		'whole-range'  => array( 'range' => 'bytes=0-' ),
		'last-bytes'   => array( 'range' => 'bytes=-7' ),
		'several'      => array( 'range' => 'bytes=0-1,4-5' ),
		'beyond'       => array( 'range' => 'bytes=500-' ),
		'malformed'    => array( 'range' => 'pages=1-2' ),
		'head'         => array( 'method' => 'HEAD' ),
		'head-range'   => array(
			'method' => 'HEAD',
			'range'  => 'bytes=9-20',
		),
	);
	$cases    = array();
	foreach ( ROUTES as $route ) {
		foreach ( STORAGES as $storage ) {
			foreach ( array( 'plain', 'encrypted' ) as $form ) {
				$base = compact( 'route', 'storage', 'form' );
				$name = "$route $storage $form";
				foreach ( $requests as $label => $request ) {
					$cases[ "$name $label" ] = $base + $request;
				}
				$cases[ "$name empty" ]       = $base + array( 'file' => 'empty' );
				$cases[ "$name empty-range" ] = $base + array(
					'file'  => 'empty',
					'range' => 'bytes=0-4',
				);
				$cases[ "$name gone" ]        = $base + array( 'fault' => 'gone' );
				if ( 'encrypted' === $form ) {
					$cases[ "$name damaged" ]   = $base + array( 'fault' => 'damaged' );
					$cases[ "$name too-large" ] = $base + array( 'limit' => 20 );
				} else {
					$cases[ "$name large" ]       = $base + array( 'file' => 'large' );
					$cases[ "$name large-range" ] = $base + array(
						'file'  => 'large',
						'range' => 'bytes=1048000-2100000',
					);
				}
			}
		}
		$cases[ "$route media plain unreadable" ] = array(
			'route'   => $route,
			'storage' => 'media',
			'form'    => 'plain',
			'fault'   => 'unreadable',
		);
		$cases[ "$route media encrypted unreadable" ] = array(
			'route'   => $route,
			'storage' => 'media',
			'form'    => 'encrypted',
			'fault'   => 'unreadable',
		);
		foreach ( array( 'plain', 'encrypted' ) as $form ) {
			$base = array(
				'route'   => $route,
				'storage' => 'drive',
				'form'    => $form,
			);
			foreach ( array( 'not-connected', 'details-error', 'no-size', 'stream-error', 'not-a-stream', 'status', 'length', 'no-length', 'longer-file', 'range-on-whole', 'half', 'stall', 'throws' ) as $fault ) {
				$cases[ "$route drive $form $fault" ] = $base + array( 'fault' => $fault );
			}
		}
		foreach ( array( 'status', 'length', 'no-length', 'content-range', 'no-content-range', 'stream-error', 'half', 'stall', 'longer-file' ) as $fault ) {
			$cases[ "$route drive plain $fault of a range" ] = array(
				'route'   => $route,
				'storage' => 'drive',
				'form'    => 'plain',
				'range'   => 'bytes=9-20',
				'fault'   => $fault,
			);
		}
		foreach ( array( 'application/epub+zip', 'text/html' ) as $type ) {
			$cases[ "$route drive plain says $type" ] = array(
				'route'   => $route,
				'storage' => 'drive',
				'form'    => 'plain',
				'type'    => $type,
			);
		}
		$cases[ "$route drive encrypted over the limit by one read" ] = array(
			'route'   => $route,
			'storage' => 'drive',
			'form'    => 'encrypted',
			'fault'   => 'longer-file',
			'limit'   => strlen( SHORT_BYTES ) + 40,
		);
	}
	// A stream that hands out more than it was asked for is cut off by the reader's route.
	$cases['reader drive plain long-chunk']      = array(
		'route'   => 'reader',
		'storage' => 'drive',
		'form'    => 'plain',
		'fault'   => 'long-chunk',
	);
	$cases['download server encrypted reading-app'] = array(
		'route'       => 'download',
		'storage'     => 'server',
		'form'        => 'encrypted',
		'range'       => 'bytes=0-4',
		'reading_app' => true,
	);
	return $cases;
}

/**
 * Ask every request and compare with, or write, the record.
 *
 * @param bool $record Whether to write the record.
 */
function stored_file_run( bool $record ): int {
	$cgi = getenv( 'PHP_CGI' ) ?: PHP_BINDIR . '/php-cgi';
	if ( ! is_executable( $cgi ) ) {
		fwrite( STDERR, "FAIL: php-cgi is needed (set PHP_CGI).\n" );
		return 1;
	}
	$folder = sys_get_temp_dir() . '/stored-file-delivery-' . bin2hex( random_bytes( 6 ) );
	mkdir( $folder, 0700 );
	$answers = array();
	try {
		foreach ( stored_file_cases() as $name => $case ) {
			// Root reads what nobody may, so these two cannot be asked as root.
			if ( 'unreadable' === ( $case['fault'] ?? '' ) && function_exists( 'posix_geteuid' ) && 0 === posix_geteuid() ) {
				continue;
			}
			$answers[ $name ] = stored_file_ask( $cgi, $folder, $case );
		}
	} finally {
		foreach ( (array) glob( "$folder/*" ) as $file ) {
			unlink( (string) $file );
		}
		rmdir( $folder );
	}

	if ( $record ) {
		file_put_contents( RECORD_FILE, json_encode( $answers, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR ) . "\n" );
		echo 'Recorded ' . count( $answers ) . " answers.\n";
		return 0;
	}
	$recorded = json_decode( (string) file_get_contents( RECORD_FILE ), true, 512, JSON_THROW_ON_ERROR );
	$failed   = 0;
	foreach ( $answers as $name => $answer ) {
		if ( ( $recorded[ $name ] ?? null ) !== $answer ) {
			++$failed;
			fwrite( STDERR, "FAIL: $name\n  recorded: " . json_encode( $recorded[ $name ] ?? null ) . "\n  now:      " . json_encode( $answer ) . "\n" );
		}
	}
	$unasked = array_diff( array_keys( $recorded ), array_keys( stored_file_cases() ) );
	if ( $failed || $unasked ) {
		fwrite( STDERR, "FAIL: $failed answers differ, " . count( $unasked ) . " recorded answers are no longer asked.\n" );
		return 1;
	}
	echo 'OK: ' . count( $answers ) . " stored-file answers are as recorded.\n";
	return 0;
}

/**
 * Run one request and take what it sent.
 *
 * @return array<string,mixed>
 */
function stored_file_ask( string $cgi, string $folder, array $case ): array {
	$case['folder'] = $folder;
	$bytes          = stored_file_bytes( $case['file'] ?? 'short' );
	$stored         = $bytes;
	if ( 'encrypted' === $case['form'] ) {
		$stored = 'FLG1' . str_repeat( 'i', 12 );
		$tag    = '';
		$cipher = openssl_encrypt( $bytes, 'aes-256-gcm', str_repeat( 'k', 32 ), OPENSSL_RAW_DATA, str_repeat( 'i', 12 ), $tag, 'free-library-v1', 16 );
		$stored .= $tag . $cipher;
		if ( 'damaged' === ( $case['fault'] ?? '' ) ) {
			$stored[ strlen( $stored ) - 1 ] = chr( ord( $stored[ strlen( $stored ) - 1 ] ) ^ 1 );
		}
	}
	if ( 'gone' === ( $case['fault'] ?? '' ) && 'drive' !== $case['storage'] ) {
		@unlink( "$folder/stored.pdf" );
	} else {
		file_put_contents( "$folder/stored.pdf", $stored );
		chmod( "$folder/stored.pdf", 'unreadable' === ( $case['fault'] ?? '' ) ? 0000 : 0600 );
	}
	foreach ( array( 'log', 'refused' ) as $side ) {
		file_put_contents( "$folder/$side", '' );
	}

	$environment = array(
		'STORED_FILE_CASE' => (string) json_encode( $case ),
		'SCRIPT_FILENAME'  => __FILE__,
		'REDIRECT_STATUS'  => '200',
		'REQUEST_METHOD'   => $case['method'] ?? 'GET',
	);
	if ( isset( $case['range'] ) ) {
		$environment['HTTP_RANGE'] = $case['range'];
	}
	$process = proc_open(
		array( $cgi, '-d', 'expose_php=0', '-d', 'output_buffering=0', '-d', 'display_errors=0', '-d', 'log_errors=1', '-d', "error_log=$folder/log", '-d', 'error_reporting=E_ALL', '-d', 'memory_limit=256M' ),
		array( 1 => array( 'pipe', 'w' ), 2 => array( 'file', "$folder/stderr", 'w' ) ),
		$pipes,
		null,
		$environment
	);
	$sent    = (string) stream_get_contents( $pipes[1] );
	fclose( $pipes[1] );
	$ended = proc_close( $process );
	if ( is_file( "$folder/stored.pdf" ) ) {
		chmod( "$folder/stored.pdf", 0600 );
	}

	list( $head, $body ) = array_pad( explode( "\r\n\r\n", $sent, 2 ), 2, '' );
	preg_match_all( '/(?:PHP )?(Free Library:[^\n]*)/', (string) file_get_contents( "$folder/log" ), $lines );
	$refused = (string) file_get_contents( "$folder/refused" );
	return array(
		// Zero is not written, so a request that dies of an error stands out against the record.
		...( 0 === $ended ? array() : array( 'exit' => $ended ) ),
		'headers' => explode( "\r\n", $head ),
		'body'    => strlen( $body ) > 200 ? strlen( $body ) . ' bytes, sha256 ' . hash( 'sha256', $body ) : addcslashes( $body, "\0..\37\177..\377" ),
		'refused' => '' === $refused ? null : json_decode( $refused, true ),
		'log'     => $lines[1],
	);
}

/** Answer one request with the two controllers, inside php-cgi. */
function stored_file_answer( array $case ): void {
	define( 'ABSPATH', __DIR__ . '/' );
	define( 'MB_IN_BYTES', 1048576 );
	$GLOBALS['stored_case'] = $case;
	stored_file_stubs();

	$includes = dirname( __DIR__ ) . '/free-library/includes';
	require $includes . '/free-library-encryption.php';
	$encrypted = 'encrypted' === $case['form'];
	$sources   = array(
		'server' => array( 'local_file', 'stored.pdf' ),
		'media'  => array( 'media_library_id', '55' ),
		'drive'  => array( 'google_drive', 'drive-file' ),
	);

	$GLOBALS['stored_version'] = (object) array(
		'id'                => 111,
		'item_id'           => 41,
		'readiness_status'  => 'ready',
		'file_type'         => 'application/pdf',
		'source_type'       => $sources[ $case['storage'] ][0],
		'source_value'      => $sources[ $case['storage'] ][1],
		'is_encrypted'      => $encrypted ? '1' : '0',
		'original_filename' => 'A stored file.pdf' . ( $encrypted ? '.enc' : '' ),
		'language_code'     => 'en',
		'version_role'      => 'main',
	);

	if ( 'reader' === $case['route'] ) {
		require $includes . '/rest-api/class-free-library-rest-reader-controller.php';
		$result = ( new Free_Library_REST_Reader_Controller() )->stream_reader_asset( new Stored_File_Request() );
	} else {
		require $includes . '/rest-api/class-free-library-rest-downloads-controller.php';
		$controller = new Free_Library_REST_Downloads_Controller();
		if ( ! empty( $case['reading_app'] ) ) {
			( new ReflectionProperty( $controller, 'reading_app' ) )->setValue( $controller, true );
		}
		$result = $controller->download_encrypted_file( new Stored_File_Request() );
	}
	if ( is_wp_error( $result ) ) {
		file_put_contents(
			$case['folder'] . '/refused',
			json_encode( array( $result->get_error_code(), $result->get_error_message(), $result->get_error_data() ) )
		);
	}
}

/** The parts of WordPress and of the Library that the two routes reach for. */
function stored_file_stubs(): void {
	require __DIR__ . '/fixtures/stored-file-delivery-stubs.php';
}

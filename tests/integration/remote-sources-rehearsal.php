<?php
/**
 * The clients, files and enumerators of remote sources against real servers.
 * Run by run-remote-sources-rehearsal.sh inside its containers.
 *
 * @package FreeLibrary
 */

require __DIR__ . '/../fixtures/source-connector-bootstrap.php';
require __DIR__ . '/../fixtures/source-reconciliation-world.php';
require __DIR__ . '/../fixtures/source-scan-chain.php';
$includes = dirname( __DIR__, 2 ) . '/free-library/includes/core/';
foreach ( array( 'source-http', 'webdav-client', 's3-client', 'webdav-storage-client', 'remote-source-files' ) as $name ) {
	require_once $includes . "class-free-library-{$name}.php";
}
define( 'CARLINA_LIBRARY_ALLOWED_HOSTS', array( '127.0.0.1' ) );

/** The real transport, with a note of what was asked. */
$http = new class() implements Free_Library_Source_HTTP_Port {
	public array $asked = array();
	public function request( string $method, string $url, array $options = array() ): array {
		$this->asked[] = $method . ' ' . ( $options['headers']['Depth'] ?? '' );
		return ( new Free_Library_Source_HTTP( new Free_Library_Source_Egress() ) )->request( $method, $url, $options );
	}
};

/** A plain request of the rehearsal's own, to set the servers up. */
$send = static function ( string $method, string $url, array $headers, ?string $body = null ): int {
	$handle = curl_init( $url );
	curl_setopt_array(
		$handle,
		array(
			CURLOPT_CUSTOMREQUEST  => $method,
			CURLOPT_HTTPHEADER     => $headers,
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_POSTFIELDS     => $body ?? '',
		)
	);
	curl_exec( $handle );
	return (int) curl_getinfo( $handle, CURLINFO_RESPONSE_CODE );
};

$wait = static function ( int $port ): void {
	// Nextcloud only listens once it has installed itself.
	for ( $attempt = 0; $attempt < 1500; ++$attempt ) {
		$connection = @fsockopen( '127.0.0.1', $port );
		if ( $connection ) {
			fclose( $connection );
			return;
		}
		usleep( 200000 );
	}
	connector_assert( false, "Nothing listens on port {$port}." );
};

// ---- How each server is reached and changed. ----

// The plain server: its folder is changed on disk, as by any other program.
$webdav = array(
	'client' => static fn( bool $wrong = false ) => new Free_Library_WebDAV_Client( 'http://127.0.0.1:8080/', 'reader', getenv( 'WEBDAV_PASSWORD' ) . ( $wrong ? 'x' : '' ), $http ),
	'put'    => static function ( string $path, string $bytes ): void {
		$file = "/data/webdav/{$path}";
		is_dir( dirname( $file ) ) || mkdir( dirname( $file ), 0700, true );
		file_put_contents( $file, $bytes );
	},
	'delete' => static function ( string $path ): void {
		unlink( "/data/webdav/{$path}" );
	},
	'disk'   => static fn( string $path ): string => file_get_contents( "/data/webdav/{$path}" ),
);

// Files go in through S3, as into any storage, so that the gateway gives each its ETag.
$s3_send = static function ( string $method, string $path, ?string $bytes = null ) use ( $send ): void {
	$encoded = '/rehearsal/' . Free_Library_S3_Signer::encode_path( $path );
	$headers = Free_Library_S3_Signer::headers( $method, '127.0.0.1:7070', $encoded, '', array( 'x-amz-content-sha256' => hash( 'sha256', (string) $bytes ) ), 'rehearsal', new SensitiveParameterValue( getenv( 'S3_SECRET' ) ), 'eu-test-1', time() );
	$lines   = array_map( static fn( $name, $value ) => "{$name}: {$value}", array_keys( $headers ), $headers );
	$status  = $send( $method, 'http://127.0.0.1:7070' . $encoded, $lines, $bytes );
	connector_assert( $status >= 200 && $status < 300, "S3 {$method} of {$path} answered {$status}." );
};
$s3      = array(
	'client' => static fn( bool $wrong = false, string $key = 'rehearsal' ) => new Free_Library_S3_Client( 'http://127.0.0.1:7070', 'eu-test-1', 'rehearsal', 'path', $key, getenv( 'S3_SECRET' ) . ( $wrong ? 'x' : '' ), $http ),
	'put'    => static fn( string $path, string $bytes ) => $s3_send( 'PUT', $path, $bytes ),
	'delete' => static fn( string $path ) => $s3_send( 'DELETE', $path ),
	'disk'   => static fn( string $path ): string => file_get_contents( "/data/s3/rehearsal/{$path}" ),
);

// Nextcloud only knows of files that came in through it. Its disk is its own, so what was sent stands for it.
$sent      = new ArrayObject();
$root      = 'http://127.0.0.1/remote.php/dav/files/reader/';
$nc_send   = static function ( string $method, string $path, ?string $bytes = null ) use ( $send, $root ): int {
	$login = 'Authorization: Basic ' . base64_encode( 'reader:' . getenv( 'NEXTCLOUD_PASSWORD' ) );
	return $send( $method, $root . Free_Library_S3_Signer::encode_path( $path ), array( $login ), $bytes );
};
$nextcloud = array(
	'client' => static fn( bool $wrong = false ) => new Free_Library_WebDAV_Client( $root, 'reader', getenv( 'NEXTCLOUD_PASSWORD' ) . ( $wrong ? 'x' : '' ), $http ),
	'put'    => static function ( string $path, string $bytes ) use ( $nc_send, $sent ): void {
		$folder = '';
		foreach ( array_slice( explode( '/', $path ), 0, -1 ) as $segment ) {
			$folder .= $segment . '/';
			$nc_send( 'MKCOL', $folder );
		}
		$status = $nc_send( 'PUT', $path, $bytes );
		connector_assert( 201 === $status || 204 === $status, "Nextcloud PUT of {$path} answered {$status}." );
		$sent[ $path ] = $bytes;
	},
	'delete' => static function ( string $path ) use ( $nc_send ): void {
		connector_same( 204, $nc_send( 'DELETE', $path ), "Nextcloud DELETE of {$path}." );
	},
	'disk'   => static fn( string $path ): string => $sent[ $path ],
);

// ---- What every server has to do. ----

/** Scan `books` with the real enumerator: what was recorded, in the order it was found. */
$scan = static function ( Free_Library_Remote_Source_Files $files ): array {
	$world      = new Model_World( '/tmp' );
	$enumerator = $files->enumerator( $world->scans );
	$traversal  = $enumerator->traversal();
	$session    = $world->scans->create_session(
		array(
			'schema_version'                  => 1,
			'scan_ref'                        => 'scan_v1_rehearsal_000001',
			'source_uuid'                     => MODEL_SOURCE,
			'source_configuration_generation' => 1,
			'traversal_contract_version'      => $traversal['contract_version'],
			'traversal_policy_fingerprint'    => $traversal['policy_fingerprint'],
			'initial_cursor'                  => $traversal['initial_cursor'],
			'actor'                           => 7,
		)
	)['session'];
	for ( $page = 0; $page < 100; ++$page ) {
		$at     = array(
			'schema_version' => 1,
			'scan_ref'       => $session['scan_ref'],
		);
		$cursor = $world->scans->load_cursor(
			$at + array(
				'revision'           => $session['revision'],
				'cursor_fingerprint' => $session['cursor_fingerprint'],
			)
		)['cursor'];
		if ( array() === $cursor['frames'] ) {
			connector_same( 0, $session['counts']['finding_count'], 'A scan without findings.' );
			return array_column( $world->all( 'SELECT locator_ref, size_bytes, etag_fingerprint FROM wp_free_library_source_objects ORDER BY id' ), null, 'locator_ref' );
		}
		$result = $enumerator->enumerate_page(
			$at + array(
				'expected_revision'           => $session['revision'],
				'expected_cursor_fingerprint' => $session['cursor_fingerprint'],
				'actor'                       => 7,
				'limit'                       => 100,
			)
		);
		connector_same( 'ok', $result['state'], 'A page of the scan: ' . ( $result['reason_code'] ?? '' ) );
		$session = $result['session'];
	}
	connector_assert( false, 'The scan did not end.' );
};
$files_of = static fn( Free_Library_Remote_Source_Client $client ) => new Free_Library_Remote_Source_Files( $client, MODEL_SOURCE, 1, 'books' );

$tree = array(
	'books/a b.txt'                   => 'space',
	'books/R&D.txt'                   => 'ampersand',
	'books/1+1.txt'                   => 'plus',
	'books/100% sure %20.txt'         => 'percent',
	'books/#1.txt'                    => 'hash',
	'books/Zażółć gęślą é.txt'        => 'accents',
	'books/a folder & more/x.txt'     => 'in a folder',
	'books/deep/er/still/more/y.txt'  => 'deep',
	'books/other/z.txt'               => 'beside',
	// Longer than one request of the reader, which asks for 8 MiB.
	'books/large.bin'                 => random_bytes( 9000000 ),
);

$rehearse = static function ( string $name, array $server ) use ( $tree, $scan, $files_of ): void {
	$started = microtime( true );
	foreach ( $tree as $path => $bytes ) {
		$server['put']( $path, $bytes );
	}
	$client = $server['client']();
	$probe  = $client->probe();
	echo "{$name} probe: " . json_encode( $probe ) . "\n";
	connector_same( array( 'ok', true, true ), array( $probe['state'], $probe['ranges'] ?? null, $probe['conditional'] ?? null ), "{$name}: ranges and conditional reads." );
	connector_same( 'refused', $server['client']( true )->probe()['state'], "{$name}: a wrong password." );
	connector_same( 'refused', $files_of( $server['client']( true ) )->answers(), "{$name}: the folder with a wrong password." );

	$files = $files_of( $client );
	connector_same( 'ready', $files->answers(), "{$name}: the folder answers." );
	$found    = $scan( $files );
	$listed   = array_keys( $found );
	$expected = array_keys( $tree );
	sort( $listed, SORT_STRING );
	sort( $expected, SORT_STRING );
	connector_same( $expected, $listed, "{$name}: every file, by its exact name." );
	// The scan may have taken the tree at once; browsing, and large trees, go folder by folder.
	$walked  = array();
	$folders = array( 'books' );
	while ( $folders ) {
		$result = $client->list_folder(
			array_pop( $folders ),
			static function ( array $entry ) use ( &$walked, &$folders ): void {
				if ( $entry['is_folder'] ) {
					$folders[] = $entry['path'];
				} else {
					$walked[] = $entry['path'];
				}
			}
		);
		connector_same( 'ok', $result['state'], "{$name}: a folder is listed." );
	}
	sort( $walked, SORT_STRING );
	connector_same( $expected, $walked, "{$name}: every file, folder by folder." );

	foreach ( $found as $path => $row ) {
		$disk  = $server['disk']( $path );
		$entry = $client->stat_file( $path )['entry'];
		connector_same( $row['etag_fingerprint'], Free_Library_Remote_Source_Files::fingerprint( $entry ), "{$name}: listing and file agree on {$path}." );
		$read = $files->read( $path, $row['size_bytes'], $row['etag_fingerprint'] );
		connector_same( array( 'ok', hash( 'sha256', $disk ) ), array( $read['state'], 'ok' === $read['state'] ? hash_file( 'sha256', $read['path'] ) : null ), "{$name}: the whole of {$path}." );
		$files->release();
	}

	$path   = 'books/large.bin';
	$disk   = $server['disk']( $path );
	$entry  = $client->stat_file( $path )['entry'];
	$length = 4096;
	foreach ( array( 0, intdiv( strlen( $disk ), 2 ), strlen( $disk ) - $length ) as $offset ) {
		$got  = '';
		$read = $client->read_range(
			$path,
			$offset,
			$length,
			$entry['etag'],
			static function ( string $piece ) use ( &$got ): void {
				$got .= $piece;
			}
		);
		connector_same( array( 'ok', hash( 'sha256', substr( $disk, $offset, $length ) ) ), array( $read['state'], hash( 'sha256', $got ) ), "{$name}: a range at {$offset}." );
	}

	// The same size, so only the ETag can tell.
	$server['put']( $path, strrev( $disk ) );
	connector_same( 'changed', $client->read_range( $path, 0, $length, $entry['etag'], static function (): void {} )['state'], "{$name}: a range of a replaced file." );
	connector_same( array( 'state' => 'changed' ), $files->read( $path, $found[ $path ]['size_bytes'], $found[ $path ]['etag_fingerprint'] ), "{$name}: a replaced file." );
	$server['delete']( $path );
	connector_same( array( 'state' => 'vanished' ), $files->read( $path, $found[ $path ]['size_bytes'], $found[ $path ]['etag_fingerprint'] ), "{$name}: a deleted file." );
	connector_same( 'absent', $files->look( $path ), "{$name}: a deleted file looked for." );
	printf( "%s passed in %.1f s.\n", $name, microtime( true ) - $started );
};

/** Which listing a scan asked for: one of the whole tree, or folder by folder. */
$listings = static function ( array $server ) use ( $scan, $files_of, $http ): array {
	$files       = $files_of( $server['client']() );
	$http->asked = array();
	$scan( $files );
	return array_count_values( $http->asked );
};

$wait( 8080 );
$rehearse( 'WebDAV (rclone)', $webdav );
echo 'WebDAV (rclone) requests of one scan: ' . json_encode( $listings( $webdav ) ) . "\n";

$wait( 7070 );
$rehearse( 'S3 (versitygw)', $s3 );
foreach ( array(
	'signature'  => $s3['client']( true ),
	'access_key' => $s3['client']( false, 'nobody' ),
) as $reason => $client ) {
	$probe = $client->probe();
	connector_same( array( 'refused', $reason ), array( $probe['state'], $probe['reason'] ?? null ), 'S3: what was wrong is named.' );
}
// More keys than one answer of S3 holds.
$many = array();
for ( $n = 0; $n < 1100; ++$n ) {
	$many[] = sprintf( 'many/%04d.txt', $n );
	$s3['put']( end( $many ), (string) $n );
}
$client      = $s3['client']();
$listed      = array();
$http->asked = array();
$result      = $client->list_folder(
	'many',
	static function ( array $entry ) use ( &$listed ): void {
		$listed[] = $entry['path'];
	}
);
connector_same( array( 'ok', $many, 2 ), array( $result['state'], $listed, count( $http->asked ) ), 'S3: a folder listed over two pages.' );
$files = new Free_Library_Remote_Source_Files( $client, MODEL_SOURCE, 1, 'many' );
connector_same( $many, array_keys( $scan( $files ) ), 'S3: a scan over two pages, complete and in order.' );
echo "S3 (versitygw): 1,100 keys over two pages, listed and scanned.\n";

$wait( 80 );
$rehearse( 'Nextcloud', $nextcloud );
// Only a real Nextcloud shows these two: folder ETags that follow a change far below, and a whole tree at once.
$client = $nextcloud['client']();
$etags  = static fn(): array => array_map( static fn( string $folder ) => $client->stat_folder( $folder )['entry']['etag'], array( 'books', 'books/deep', 'books/deep/er/still', 'books/other' ) );
$before = $etags();
$nextcloud['put']( 'books/deep/er/still/more/y.txt', 'changed far below' );
$after = $etags();
foreach ( array( 0, 1, 2 ) as $above ) {
	connector_assert( $before[ $above ] !== $after[ $above ], "Nextcloud: folder {$above} above a change has a new ETag." );
}
connector_same( $before[3], $after[3], 'Nextcloud: the folder beside keeps its ETag.' );
$asked = $listings( $nextcloud );
connector_same( array( 'PROPFIND infinity' => 1 ), $asked, 'Nextcloud: a scan takes one request.' );
echo "Nextcloud: folder ETags follow a deep change; one request listed the tree.\n";

// ---- Uploads (ADR-0200, ADR-0230): what the Library writes, against each server. ----

$small = (string) tempnam( sys_get_temp_dir(), 'small' );
$large = (string) tempnam( sys_get_temp_dir(), 'large' );
register_shutdown_function( static fn() => array_map( 'unlink', array( $small, $large ) ) );
file_put_contents( $small, str_repeat( 'A page about rivers. ', 400 ) );
$handle = fopen( $large, 'wb' );
for ( $piece = 0; $piece < 41; ++$piece ) {
	fwrite( $handle, str_repeat( hash( 'sha256', (string) $piece, true ), 32768 ) );
}
fwrite( $handle, 'the end' );
fclose( $handle );
$stores = array(
	'WebDAV (rclone)' => static fn( bool $wrong = false ) => new Free_Library_WebDAV_Storage_Client( 'http://127.0.0.1:8080/', 'reader', getenv( 'WEBDAV_PASSWORD' ) . ( $wrong ? 'x' : '' ), $http ),
	'S3 (versitygw)'  => $s3['client'],
	'Nextcloud'       => static fn( bool $wrong = false ) => new Free_Library_WebDAV_Storage_Client( $root, 'reader', getenv( 'NEXTCLOUD_PASSWORD' ) . ( $wrong ? 'x' : '' ), $http ),
);
foreach ( $stores as $server => $store ) {
	$client = $store();
	$new    = array(
		'content_type' => 'application/pdf',
		'if_absent'    => true,
	);
	$put    = $client->put_file( 'Uploads/Carlina Library/2026/12/ä b.pdf', $small, $new );
	connector_same( array( 'ok', filesize( $small ) ), array( $put['state'], $put['size'] ?? null ), "{$server}: a small file, and the folders above it." );
	$again = $client->put_file( 'Uploads/Carlina Library/2026/12/ä b.pdf', $large, $new );
	connector_same( 'exists', $again['state'], "{$server}: nothing is written over." );
	$http->asked = array();
	$put         = $client->put_file( 'Uploads/Carlina Library/2027/01/large.djvu', $large, array( 'if_absent' => true ) );
	connector_same( array( 'ok', filesize( $large ) ), array( $put['state'], $put['size'] ?? null ), "{$server}: a file of 41 MB." );
	if ( 'Nextcloud' === $server ) {
		connector_same( 3, count( preg_grep( '/^PUT/', $http->asked ) ), 'Nextcloud: it went there in three parts.' );
	}
	$found = $client->stat_file( 'Uploads/Carlina Library/2027/01/large.djvu' );
	connector_same( filesize( $large ), $found['entry']['size'], "{$server}: all of it is there." );
	$context = hash_init( 'sha256' );
	for ( $offset = 0; $offset < filesize( $large ); $offset += 8388608 ) {
		$read = $client->read_range( 'Uploads/Carlina Library/2027/01/large.djvu', $offset, min( 8388608, filesize( $large ) - $offset ), $found['entry']['etag'], static fn( string $bytes ) => hash_update( $context, $bytes ) );
		connector_same( 'ok', $read['state'], "{$server}: it is read piece by piece." );
	}
	connector_same( hash_file( 'sha256', $large ), hash_final( $context ), "{$server}: as it was sent." );
	$listed = array();
	$next   = null;
	do {
		$page = $client->list_page(
			'Uploads/Carlina Library',
			static function ( array $entry ) use ( &$listed ): void {
				$listed[] = $entry['path'];
			},
			$next
		);
		connector_same( 'ok', $page['state'], "{$server}: the files are listed." );
		$next = $page['next'];
	} while ( null !== $next );
	sort( $listed );
	connector_same( array( 'Uploads/Carlina Library/2026/12/ä b.pdf', 'Uploads/Carlina Library/2027/01/large.djvu' ), $listed, "{$server}: those two." );
	connector_same( false, $client->open_to_strangers( 'Uploads/Carlina Library/2026/12/ä b.pdf' ), "{$server}: strangers get nothing." );
	connector_same( 'refused', $store( true )->put_file( 'Uploads/Carlina Library/no.pdf', $small, $new )['state'], "{$server}: nor does a wrong password." );
	foreach ( array( ...$listed, 'Uploads/Carlina Library/never.pdf' ) as $path ) {
		connector_same( array( 'state' => 'ok' ), $client->delete_file( $path ), "{$server}: {$path} is gone." );
	}
	connector_same( 'not_found', $client->stat_file( $listed[1] )['state'], "{$server}: and stays so." );
	echo "{$server}: uploads written, read back, listed and deleted.\n";
}

<?php
/**
 * The WebDAV client against a real server that misbehaves.
 */

require __DIR__ . '/fixtures/source-connector-bootstrap.php';
require dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-source-http.php';
require dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-webdav-client.php';

define( 'CARLINA_LIBRARY_ALLOWED_HOSTS', array( '127.0.0.1' ) );
list( $port, $log ) = connector_server();
$http   = new Free_Library_Source_HTTP( new Free_Library_Source_Egress() );
$client = new Free_Library_WebDAV_Client( 'http://127.0.0.1:' . $port . '/dav/files/u/', 'u', 'secret', $http );
$list   = static function ( string $path ) use ( $client ): array {
	$entries = array();
	$result  = $client->list_folder(
		$path,
		static function ( array $entry ) use ( &$entries ): void {
			$entries[] = $entry;
		}
	);
	return array( $result, $entries );
};
$logged = static fn(): string => (string) file_get_contents( $log );

// Hostile answers first.
list( $result, $entries ) = $list( 'hostile' );
connector_same( array( 'good' ), array_column( $entries, 'name' ), 'Only the member that lies directly in the folder is an entry.' );
connector_same( array( 'state' => 'ok', 'entries' => 1, 'odd' => 16 ), $result, 'Everything else is counted.' );

connector_same( array( 'state' => 'malformed', 'reason' => 'doctype' ), $list( 'bomb' )[0], 'A document type ends the reading.' );
connector_same( 'doctype', $list( 'external' )[0]['reason'], 'An external entity ends the reading.' );
connector_assert( ! str_contains( $logged(), 'leaked' ), 'No entity or DTD was fetched.' );
connector_same( 'malformed', $list( 'broken' )[0]['state'], 'Truncated XML is malformed.' );
connector_same( 'malformed', $list( 'html' )[0]['state'], 'Another document is malformed.' );
connector_same( 'malformed', $list( 'ok-200' )[0]['state'], 'Only 207 answers a PROPFIND.' );
connector_same( array( 'state' => 'malformed', 'reason' => 'status_302' ), $list( 'redirect' )[0], 'A redirect is not followed.' );
connector_assert( ! str_contains( $logged(), 'elsewhere' ), 'The redirect target was not asked.' );

$before = strlen( $logged() );
foreach ( array( '..', 'a/../b', '/a', 'a/', 'a//b', '.', "a\n" ) as $path ) {
	connector_same( 'invalid_path', $client->stat( $path )['reason'], 'Refused path.' );
}
connector_same( $before, strlen( $logged() ), 'A refused path sends nothing.' );

foreach ( array(
	'status-401' => array( 'state' => 'refused', 'reason' => 'login' ),
	'status-403' => array( 'state' => 'refused' ),
	'status-404' => array( 'state' => 'not_found' ),
	'status-500' => array( 'state' => 'unreachable', 'reason' => 'status_500' ),
	'status-429-after-30' => array( 'state' => 'busy', 'retry_after' => 30 ),
	'status-429-after-86400' => array( 'state' => 'busy', 'retry_after' => 3600 ),
	'status-503' => array( 'state' => 'busy', 'retry_after' => 60 ),
) as $path => $expected ) {
	connector_same( $expected, $client->stat( $path ), 'State of ' . $path );
}
$after = $client->stat( 'status-503-after-date' )['retry_after'];
connector_assert( $after > 100 && $after <= 120, 'Retry-After may be a date.' );
$closed = new Free_Library_WebDAV_Client( 'http://127.0.0.1:1/', 'u', 'secret', $http );
connector_same( array( 'state' => 'unreachable', 'reason' => 'unreachable' ), $closed->stat( '' ), 'A closed port is unreachable.' );

// Names and properties.
list( $result, $entries ) = $list( 'folder one' );
connector_same( 0, $result['odd'], 'Absolute and relative hrefs name members.' );
connector_same( array( "a+b \u{e9}.pdf", "e\u{301}", '100%25', 'bare' ), array_column( $entries, 'name' ), 'Names are decoded once and kept byte for byte.' );
connector_same(
	array(
		'path'        => "folder one/a+b \u{e9}.pdf",
		'name'        => "a+b \u{e9}.pdf",
		'is_folder'   => false,
		'size'        => 12,
		'modified_at' => '2022-07-20 05:12:23',
		'etag'        => 'W/"weak"',
		'file_id'     => '7',
		'mount_type'  => '',
	),
	$entries[0],
	'An entry, with its weak ETag as sent.'
);
connector_same( array( null, null, null, null, null ), array( $entries[3]['size'], $entries[3]['modified_at'], $entries[3]['etag'], $entries[3]['file_id'], $entries[3]['mount_type'] ), 'Missing properties are null.' );
connector_same( array( 'sub', true, 'external' ), array( $list( '' )[1][0]['path'], $list( '' )[1][0]['is_folder'], $list( '' )[1][0]['mount_type'] ), 'The root itself is left out.' );
connector_same( 'root', trim( $client->stat( '' )['entry']['etag'], '"' ), 'The root can be read.' );
connector_same( 'sub', $client->stat( 'sub' )['entry']['name'], 'A folder can be read.' );
connector_same( 'not_found', $list( 'plain' )[0]['state'], 'A file is not a folder.' );
connector_same( array( 'ok', 'slashed/one.pdf' ), array( $list( 'slashed' )[0]['state'], $list( 'slashed' )[1][0]['path'] ), 'A folder is listed under its address with a slash.' );
connector_same( true, $client->stat( 'slashed' )['entry']['is_folder'], 'And found where only that address answers.' );
connector_same( 'malformed', $client->stat( 'redirect' )['state'], 'No other redirect is followed.' );
connector_same( 'malformed', $list( 'no-self' )[0]['state'], 'A listing that leaves out the folder itself is not one of it.' );

// Ranges.
$read = static function ( string $path, int $offset, int $length, ?string $etag = '"file"' ) use ( $client ): array {
	$bytes  = '';
	$result = $client->read_range(
		$path,
		$offset,
		$length,
		$etag,
		static function ( string $piece ) use ( &$bytes ): void {
			$bytes .= $piece;
		}
	);
	connector_assert( 'ok' === $result['state'] || '' === $bytes, 'A failed read passes no bytes.' );
	return array( $result, $bytes );
};
connector_same( 'range_ignored', $read( 'whole', 0, 10 )[0]['reason'], 'A 200 is refused.' );
connector_same( 'changed', $read( 'sub/file.bin', 0, 10, '"old"' )[0]['state'], 'A 412 is a change.' );
connector_same( 'changed', $read( 'unsatisfiable', 0, 10 )[0]['state'], 'A 416 is a change.' );
connector_same( 'changed', $read( 'other-etag', 0, 10 )[0]['state'], 'Another ETag is a change.' );
connector_same( array( 'state' => 'unreadable', 'reason' => 'status_503' ), $read( 'unreadable', 0, 10 )[0], 'A file that the storage will not open is not a busy server.' );
connector_same( array( 'state' => 'busy', 'retry_after' => 60 ), $read( 'maintenance', 0, 10 )[0], 'Maintenance is.' );
connector_same( 'busy', $client->stat( 'maintenance' )['state'], 'Also for a listing.' );
connector_same( 'busy', $read( 'status-503', 0, 10 )[0]['state'], 'So is a 503 that does not come from sabre/dav.' );
connector_same( 'busy', $read( 'status-503-after-30', 0, 10 )[0]['state'], 'And one that names a wait.' );
connector_same( 'unreadable', $read( 'status-423', 0, 10 )[0]['state'], 'A locked file is unreadable for now.' );
connector_same( 'no_etag', $read( 'no-etag', 0, 10 )[0]['reason'], 'An answer without ETag does not count.' );
connector_same( 'encoded', $read( 'encoded', 0, 10 )[0]['reason'], 'Compressed bytes are not the ones asked for.' );
connector_same( 'no_etag', $read( 'no-etag', 0, 10, null )[0]['reason'], 'Nor when none was named.' );
$learned = $read( 'other-etag', 0, 10, null )[0];
connector_same( 'ok', $learned['state'], 'Any version is read when none is named.' );
connector_same( '"new"', $learned['etag'], 'And which one it was is told.' );
connector_same( 'bad_range', $read( 'wrong-range', 0, 10 )[0]['reason'], 'Another range does not count.' );
connector_same( 'bad_range', $read( 'short', 0, 10 )[0]['reason'], 'A short body does not count.' );
connector_same( 'bad_range', $read( 'sub/file.bin', 4090, 10 )[0]['reason'], 'A range cut off at the end does not count.' );
$before = strlen( $logged() );
connector_same( 'weak_etag', $read( 'sub/file.bin', 0, 10, 'W/"file"' )[0]['reason'], 'A weak ETag conditions nothing.' );
connector_same( 'invalid_request', $read( 'sub/file.bin', 0, 0 )[0]['reason'], 'An empty range is not asked for.' );
connector_same( $before, strlen( $logged() ), 'Neither is sent.' );
connector_same( array( array( 'state' => 'ok', 'bytes' => 5, 'etag' => '"file"' ), 'bcdef' ), $read( 'sub/file.bin', 1, 5 ), 'A range is read.' );
connector_same( array( array( 'state' => 'ok', 'bytes' => 1, 'etag' => '"file"' ), 'a' ), $read( 'sub/file.bin', 0, 1 ), 'The first byte alone is read.' );
connector_same( 'a', $read( 'one-byte', 0, 1 )[1], 'A one-byte file is read.' );

connector_same(
	array(
		'state'        => 'ok',
		'file_ids'     => true,
		'folder_etags' => true,
		'mount_types'  => true,
		'ranges'       => true,
		'conditional'  => true,
	),
	$client->probe(),
	'The probe finds a file one folder down and tries it.'
);

$deaf = new class( $http ) implements Free_Library_Source_HTTP_Port {
	public function __construct( private Free_Library_Source_HTTP_Port $http ) {}
	public function request( string $method, string $url, array $options = array() ): array {
		unset( $options['headers']['If-Match'] );
		return $this->http->request( $method, $url, $options );
	}
};
$probe = ( new Free_Library_WebDAV_Client( 'http://127.0.0.1:' . $port . '/dav/files/u/', 'u', 'secret', $deaf ) )->probe();
connector_same( array( true, false ), array( $probe['ranges'], $probe['conditional'] ), 'A server that ignores If-Match conditions nothing.' );

$same = new class( $http ) implements Free_Library_Source_HTTP_Port {
	public function __construct( private Free_Library_Source_HTTP_Port $http ) {}
	public function request( string $method, string $url, array $options = array() ): array {
		// The file's tag is the one the probe would make up.
		if ( isset( $options['headers']['If-Match'] ) ) {
			$options['headers']['If-Match'] = str_replace( '"carlina-probe"', '"file"', $options['headers']['If-Match'] );
		}
		$answer = $this->http->request( $method, $url, $options );
		if ( isset( $answer['headers']['etag'] ) ) {
			$answer['headers']['etag'] = str_replace( '"file"', '"carlina-probe"', $answer['headers']['etag'] );
		}
		if ( isset( $answer['file'] ) && 'PROPFIND' === $method ) {
			file_put_contents( $answer['file'], preg_replace( '/("|&quot;)file(\\1)/', '$1carlina-probe$2', (string) file_get_contents( $answer['file'] ) ) );
		}
		return $answer;
	}
};
$probe = ( new Free_Library_WebDAV_Client( 'http://127.0.0.1:' . $port . '/dav/files/u/', 'u', 'secret', $same ) )->probe();
connector_same( array( true, true ), array( $probe['ranges'], $probe['conditional'] ), 'The made-up tag is never the file\'s own.' );

// 20,000 entries in flat memory.
$count  = 0;
$memory = static function (): int {
	$status = is_readable( '/proc/self/status' ) ? (string) file_get_contents( '/proc/self/status' ) : '';
	return preg_match( '/VmRSS:\s+(\d+)/', $status, $match ) ? (int) $match[1] * 1024 : memory_get_usage();
};
$marks  = array();
$result = $client->list_folder(
	'many',
	static function () use ( &$count, &$marks, $memory ): void {
		if ( 0 === ++$count % 1000 ) {
			$marks[] = array( $memory(), memory_get_usage() );
		}
	}
);
connector_same( array( 'state' => 'ok', 'entries' => 20000, 'odd' => 0 ), $result, 'Every entry of a large folder arrives.' );
$process = $marks[19][0] - $marks[0][0];
$heap    = $marks[19][1] - $marks[0][1];
connector_assert( $process < 4194304 && $heap < 262144, "Memory stays flat over 19,000 entries (process {$process}, heap {$heap} bytes)." );

echo "WebDAV client contract passed.\n";

<?php
/**
 * Scanning a bucket (ADR-0189): its files, its one list of keys, and the chain
 * of jobs over it, with the real client, stores and jobs against a server that
 * serves a folder on disk as a bucket and fails on request.
 *
 * @package FreeLibrary
 */

require __DIR__ . '/fixtures/source-connector-bootstrap.php';

$temp = realpath( getenv( 'TMPDIR' ) ? getenv( 'TMPDIR' ) : '/tmp' ) . '/fl-s3-scan-' . bin2hex( random_bytes( 6 ) );
mkdir( $temp . '/tmp', 0700, true );
putenv( "TMPDIR={$temp}/tmp" );

require __DIR__ . '/fixtures/source-reconciliation-world.php';
require __DIR__ . '/fixtures/source-scan-chain.php';
$includes = dirname( __DIR__ ) . '/free-library/includes/';
foreach ( array( 'source-http', 's3-client', 's3-configuration-handler', 'source-opener', 'source-proposal-store', 'source-discovery-job-handler', 'source-analysis-job-handler', 'source-matching-job-handler' ) as $name ) {
	require_once $includes . "core/class-free-library-{$name}.php";
}
require_once $includes . 'free-library-language-normalization.php';

define( 'CARLINA_LIBRARY_ALLOWED_HOSTS', array( '127.0.0.1' ) );
list( $port, $log ) = connector_server( 's3-test-server.php' );
$tree               = $log . '.tree';
mkdir( $tree, 0700 );

register_shutdown_function(
	static function () use ( $temp, $log, $tree ): void {
		model_clean( $temp );
		model_clean( $tree );
		foreach ( array( '.faults', '.parts' ) as $suffix ) {
			is_file( $log . $suffix ) && unlink( $log . $suffix );
		}
	}
);

$file_of = static fn( string $key ): string => $tree . '/' . rawurlencode( $key );
$put     = static function ( string $key, string $content ) use ( $file_of ): void {
	file_put_contents( $file_of( $key ), $content );
};
$drop    = static function ( string ...$keys ) use ( $file_of ): void {
	foreach ( $keys as $key ) {
		unlink( $file_of( $key ) );
	}
};
$empty   = static function () use ( $tree ): void {
	array_map( 'unlink', glob( $tree . '/*' ) );
};
$faults  = static function ( array $set = array() ) use ( $log ): void {
	file_put_contents( $log . '.faults', json_encode( (object) $set ) );
};
/** Requests made since the last call: `LIST prefix [after]`, `HEAD key`, `GET key`. */
$requests = static function () use ( $log ): array {
	static $seen = 0;
	$all         = (string) file_get_contents( $log );
	preg_match_all( '~^(\S+) /tree(\S*) range=~m', substr( $all, $seen ), $matches, PREG_SET_ORDER );
	$seen = strlen( $all );
	return array_map(
		static function ( array $found ): string {
			list( $path, $query ) = explode( '?', $found[2], 2 ) + array( 1 => null );
			if ( null === $query ) {
				return $found[1] . ' ' . rawurldecode( substr( $path, 1 ) );
			}
			parse_str( $query, $fields );
			return 'LIST ' . $fields['prefix'] . ( isset( $fields['start-after'] ) ? ' after ' . $fields['start-after'] : '' );
		},
		$matches
	);
};

$http      = new Free_Library_Source_HTTP( new Free_Library_Source_Egress() );
$client    = static fn( string $key = 'AKIDTEST' ): Free_Library_S3_Client => new Free_Library_S3_Client( 'http://127.0.0.1:' . $port, 'eu-test-1', 'tree', 'path', $key, 'test+secret/key', $http );
$files_of  = static fn( ?string $folder = 'books' ): Free_Library_Remote_Source_Files => new Free_Library_Remote_Source_Files( $client(), MODEL_SOURCE, 1, $folder );
$seen_as   = static function ( string $key ) use ( $client ): array {
	$entry = $client()->stat_file( $key )['entry'];
	return array( $entry['size'], Free_Library_Remote_Source_Files::fingerprint( $entry ) );
};

// ---- Whether the folder answers. ----
connector_same( 'ready', $files_of( null )->answers(), 'An empty bucket answers.' );
connector_same( 'missing', $files_of()->answers(), 'A folder without a key is missing.' );
$put( 'books', 'a key of the folder\'s own name' );
connector_same( 'missing', $files_of()->answers(), 'A key of that name is no folder.' );
$put( 'books/a', 'the file a' );
$put( 'books/a/b', 'the file b' );
connector_same( 'ready', $files_of()->answers(), 'A folder with keys below it.' );
foreach ( array(
	'403 InvalidAccessKeyId'    => 'refused',
	'403 SignatureDoesNotMatch' => 'refused',
	'404 NoSuchBucket'          => 'unreachable',
	'503 SlowDown'              => 'unreachable',
) as $fault => $expected ) {
	$faults( array( '*' => $fault ) );
	connector_same( $expected, $files_of()->answers(), "A folder answers {$fault}." );
}
$faults();

// ---- A key and keys below it. ----
$files = $files_of();
connector_same( 'present', $files->look( 'books/a' ), 'The file beside the folder of its name.' );
connector_same( 'present', $files->look( 'books/a/b' ), 'And the file below.' );
list( $size, $fingerprint ) = $seen_as( 'books/a' );
connector_same( 'ok', $files->read( 'books/a', $size, $fingerprint )['state'], 'The file is read.' );
$files->release();
$drop( 'books/a' );
connector_same( 'absent', $files->look( 'books/a' ), 'A key that is gone, though keys lie below it.' );
connector_same( array( 'state' => 'vanished' ), $files->read( 'books/a', $size, $fingerprint ), 'And it cannot be read.' );
$put( 'books/sub/c', 'c' );
$put( 'books/sub/d', 'd' );
$drop( 'books/sub/c', 'books/sub/d' );
$files->answers();
$requests();
connector_same( array( 'absent', 'absent' ), array( $files->look( 'books/sub/c' ), $files->look( 'books/sub/d' ) ), 'A folder whose keys are gone.' );
connector_same( array( 'HEAD books/sub/c', 'LIST books/sub/c/', 'LIST books/sub/' ), $requests(), 'It is looked at once, and never with HEAD.' );
$faults( array( 'HEAD books/a/b' => '503' ) );
connector_same( 'unreachable', $files->look( 'books/a/b' ), 'A busy server says nothing of a file.' );
$faults();

// ---- The enumerator: one list, however many keys and however deep. ----
$empty();
$keys = array();
for ( $n = 0; $n < 2300; ++$n ) {
	$keys[] = sprintf( 'books/%s%04d', $n % 3 ? 'deep/er/' : '', $n );
}
sort( $keys, SORT_STRING );
foreach ( $keys as $key ) {
	$put( $key, $key );
}

$world = new Model_World( $tree );
/** A scan of its own, driven page by page. */
$session = static function ( Free_Library_Source_Scan_Store $store, ?string $folder ) use ( $client ): array {
	static $number = 0;
	$traversal     = ( new Free_Library_S3_Scan_Enumerator( MODEL_SOURCE, 1, $client(), $store, $folder ) )->traversal();
	$created       = $store->create_session(
		array(
			'schema_version'                  => 1,
			'scan_ref'                        => 'scan_v1_pages_' . str_pad( (string) ++$number, 6, '0', STR_PAD_LEFT ),
			'source_uuid'                     => MODEL_SOURCE,
			'source_configuration_generation' => 1,
			'traversal_contract_version'      => $traversal['contract_version'],
			'traversal_policy_fingerprint'    => $traversal['policy_fingerprint'],
			'initial_cursor'                  => $traversal['initial_cursor'],
			'actor'                           => 7,
		)
	);
	connector_same( 'ok', $created['state'], 'A session: ' . $created['reason_code'] );
	return $created['session'];
};
$page    = static function ( Free_Library_S3_Scan_Enumerator $enumerator, array &$session ): array {
	$result = $enumerator->enumerate_page(
		array(
			'schema_version'              => 1,
			'scan_ref'                    => $session['scan_ref'],
			'expected_revision'           => $session['revision'],
			'expected_cursor_fingerprint' => $session['cursor_fingerprint'],
			'actor'                       => 7,
			'limit'                       => 100,
		)
	);
	if ( 'ok' === $result['state'] ) {
		$session = $result['session'];
	}
	return $result;
};
$enumerator = static function ( ?string $folder = 'books' ) use ( $client, &$world ): Free_Library_S3_Scan_Enumerator {
	return new Free_Library_S3_Scan_Enumerator( MODEL_SOURCE, 1, $client(), $world->scans, $folder );
};
$complete   = static function ( Free_Library_Source_Scan_Store $store, array $session ): bool {
	$cursor = $store->load_cursor(
		array(
			'schema_version'     => 1,
			'scan_ref'           => $session['scan_ref'],
			'revision'           => $session['revision'],
			'cursor_fingerprint' => $session['cursor_fingerprint'],
		)
	)['cursor'];
	return array() === $cursor['frames'];
};
$observed   = static function () use ( &$world ): array {
	return array_column( $world->all( 'SELECT locator_ref FROM wp_free_library_source_objects ORDER BY locator_ref' ), 'locator_ref' );
};

$scan  = $session( $world->scans, 'books' );
$first = $enumerator();
$requests();
for ( $i = 0; $i < 11; ++$i ) {
	connector_same( 'ok', $page( $first, $scan )['state'], 'A page.' );
}
connector_same( array( 'LIST books/', 'LIST books/ after ' . $keys[999] ), $requests(), 'One request serves ten pages.' );
connector_same( 1100, count( $observed() ), 'Eleven pages of a hundred.' );

// The server fails in the middle: nothing is written, and the scan stands where it was.
$second = $enumerator();
foreach ( array(
	'503 SlowDown:30',
	'500 InternalError',
	'403 AccessDenied',
	'404 NoSuchBucket',
	'cut',
	'again',
) as $fault ) {
	$faults( array( '*' => $fault ) );
	$before = $scan;
	$result = $page( $enumerator(), $scan );
	connector_same( array( 'unavailable', 'transient_failure' ), array( $result['state'], $result['reason_code'] ), "A {$fault} ends the page unwritten." );
	connector_same( str_starts_with( $fault, '503' ) ? 30 : null, $result['retry_after'] ?? null, 'With the wait the server asked for.' );
	connector_same( array( $before, 1100 ), array( $scan, count( $observed() ) ), "Nothing moved by {$fault}." );
}
$faults();

// A new object goes on after the last key passed.
$requests();
connector_same( 'ok', $page( $second, $scan )['state'], 'The scan goes on.' );
connector_same( array( 'LIST books/ after ' . $keys[1099] ), $requests(), 'With start-after.' );
while ( ! $complete( $world->scans, $scan ) ) {
	connector_same( 'ok', $page( $second, $scan )['state'], 'A page.' );
}
connector_same( $keys, $observed(), 'Every key once, more than 1,000 of them.' );
connector_same( 0, $scan['counts']['finding_count'], 'And nothing else.' );

// Keys that cannot be paths are findings; markers of folders are nothing.
$empty();
$world = new Model_World( $tree );
foreach ( array( 'books/fine', 'books/back\\slash', 'books/x//y', 'books/./dot', "books/latin\xe9", "books/control\x01" ) as $key ) {
	$put( $key, 'x' );
}
$put( 'books/folder/', '' );
$scan = $session( $world->scans, 'books' );
connector_same( 'ok', $page( $enumerator(), $scan )['state'], 'The page with odd keys.' );
connector_same( array( 'books/fine' ), $observed(), 'One file.' );
connector_same(
	array(
		'invalid_utf8'   => 1,
		'unsafe_locator' => 4,
	),
	array_column( $world->all( "SELECT reason_code, COUNT(*) AS n FROM wp_free_library_source_scan_entries WHERE entry_state = 'finding' GROUP BY reason_code ORDER BY reason_code" ), 'n', 'reason_code' ),
	'The others are told of.'
);
connector_assert( $complete( $world->scans, $scan ), 'The marker at the end is passed too.' );

// Forty pages of nothing but markers: a page of the scan asks 32 times at most, keeps its place, and the next goes on.
$markers = new class() implements Free_Library_Source_HTTP_Port {
	public int $asked = 0;
	public function request( string $method, string $url, array $options = array() ): array {
		++$this->asked;
		parse_str( (string) parse_url( $url, PHP_URL_QUERY ), $fields );
		$number = 1 + (int) substr( $fields['start-after'] ?? '', strlen( 'books/' ), 3 );
		$key    = $number > 40 ? 'books/file' : sprintf( 'books/%03d/', $number );
		$list   = '<ListBucketResult><IsTruncated>' . ( $number > 40 ? 'false' : 'true' ) . "</IsTruncated><KeyCount>1</KeyCount><Contents><Key>{$key}</Key><LastModified>2026-01-01T00:00:00.000Z</LastModified><ETag>\"e\"</ETag><Size>" . ( $number > 40 ? 1 : 0 ) . '</Size></Contents></ListBucketResult>';
		file_put_contents( $options['to_file'], $list );
		return array(
			'state'   => 'answered',
			'status'  => 200,
			'headers' => array( 'content-type' => 'application/xml' ),
		);
	}
};
$world   = new Model_World( $tree );
$scan    = $session( $world->scans, 'books' );
$walker  = static fn(): Free_Library_S3_Scan_Enumerator => new Free_Library_S3_Scan_Enumerator( MODEL_SOURCE, 1, new Free_Library_S3_Client( 'http://127.0.0.1:1', 'eu-test-1', 'tree', 'path', 'AKIDTEST', 'secret', $markers ), $world->scans, 'books' );
connector_same( array( 'ok', 32, array() ), array( $page( $walker(), $scan )['state'], $markers->asked, $observed() ), 'A page of the scan ends after 32 requests.' );
connector_same( array( 'ok', 41, array( 'books/file' ) ), array( $page( $walker(), $scan )['state'], $markers->asked, $observed() ), 'The next goes on where it stood.' );
connector_assert( $complete( $world->scans, $scan ), 'And comes to the end.' );

$empty();
$world = new Model_World( $tree );
$scan  = $session( $world->scans, null );
connector_same( 'ok', $page( $enumerator( null ), $scan )['state'], 'An empty bucket.' );
connector_assert( $complete( $world->scans, $scan ), 'Is an empty scan that is complete.' );

// ---- The chain of jobs over a bucket. ----
$folder   = 'books';
$registry = new class() {
	public ?string $folder = 'books';
	public function read_configuration( array $command ): array {
		return array(
			'state'         => 'ok',
			'reason_code'   => 'accepted',
			'source'        => array(
				'source_type'              => 's3',
				'label'                    => 'Bucket',
				'enabled'                  => true,
				'configuration_generation' => 1,
			),
			'configuration' => array(
				'endpoint'   => 'https://unused.example',
				'region'     => 'eu-test-1',
				'bucket'     => 'tree',
				'addressing' => 'path',
			) + ( null === $this->folder ? array() : array( 'folder' => $this->folder ) ),
		);
	}
};
$opener   = new Free_Library_Source_Opener(
	static fn() => null,
	static fn(): array => array( 'client' => $client() )
);
$opened   = static fn(): Free_Library_Source_Files => $opener->open(
	array(
		'source_id'                => MODEL_SOURCE,
		'source_type'              => 's3',
		'configuration_generation' => 1,
	),
	$registry->read_configuration( array() )['configuration']
)['files'];

$empty();
$chain = new Source_Scan_Chain( new Model_World( $tree ), $opener, $opened, $registry );
$w     = $chain->world;
for ( $n = 0; $n < 1100; ++$n ) {
	$put( sprintf( 'books/many/%04d.txt', $n ), "many {$n}" );
}
$put( 'books/a.txt', 'the file a' );
$put( 'books/a.txt/b.txt', 'below a' );
$put( 'books/moved.txt', 'it will move' );
$put( 'books/gone.txt', 'it will go' );
$put( 'books/parts.txt', 'uploaded in parts later' );
$put( 'books/again.txt', 'uploaded again later' );
$put( 'books/sub/one.txt', 'one' );
$put( 'books/sub/two.txt', 'two' );
connector_same( 'done', $chain->scan(), 'A first scan: ' . json_encode( $chain->ran ) );
$rows = static fn(): array => array_column( $w->all( 'SELECT locator_ref, observation_revision, observation_state, size_bytes, modified_at, etag_fingerprint, updated_at - updated_at AS same FROM wp_free_library_source_objects ORDER BY locator_ref' ), null, 'locator_ref' );
connector_same( 1108, count( $rows() ), 'Every file.' );
$links    = array();
foreach ( array( 'a.txt', 'a.txt/b.txt', 'moved.txt', 'gone.txt', 'parts.txt', 'again.txt', 'sub/one.txt', 'sub/two.txt' ) as $name ) {
	$links[ $name ] = $w->link( "books/{$name}", array( 'status' => 'publish' ) );
}
$linked = static fn(): array => array_column( $w->all( 'SELECT l.item_id, l.link_state, o.locator_ref FROM wp_free_library_source_links l INNER JOIN wp_free_library_source_objects o ON o.id = l.source_object_id' ), null, 'item_id' );
$gone   = static fn(): int => (int) $w->all( "SELECT COUNT(*) AS n FROM wp_free_library_source_objects WHERE observation_state = 'missing'" )[0]['n'];

$before = $rows();
connector_same( 'done', $chain->scan(), 'An unchanged bucket: ' . json_encode( $chain->ran ) );
connector_same( $before, $rows(), 'No file row is made or changed.' );

// The listing fails after its first page: the scan waits, and no file is taken for gone.
foreach ( array( '503 SlowDown:600', 'cut', 'again' ) as $fault ) {
	$faults( array( 'later' => $fault ) );
	connector_same( 'retry', $chain->scan(), "A listing that fails half way ({$fault})." );
	connector_same( array( 'source_discovery retry' ), $chain->ran, 'During discovery.' );
	if ( str_starts_with( $fault, '503' ) ) {
		connector_same( 600, $chain->last['retry_delay_seconds'], 'For as long as the server asks.' );
	}
	connector_same( 0, $gone(), 'Nothing is gone.' );
	$faults();
	connector_same( 'done', $chain->go(), 'The scan goes on.' );
	connector_same( 0, $gone(), 'Still nothing.' );
}

// The same bytes again, in parts or at a new time; a moved and a deleted file.
file_put_contents( $log . '.parts', "books/parts.txt\n" );
touch( $file_of( 'books/again.txt' ), time() + 100 );
rename( $file_of( 'books/moved.txt' ), $file_of( 'books/elsewhere.txt' ) );
$drop( 'books/gone.txt', 'books/a.txt', 'books/sub/one.txt', 'books/sub/two.txt' );
connector_same( 'done', $chain->scan(), 'After changes: ' . json_encode( $chain->ran ) );
connector_same( $before['books/again.txt'], $rows()['books/again.txt'], 'The same bytes at a new time are no change.' );
$now = $linked();
connector_same( array( 'current', 'books/parts.txt' ), array( $now[ $links['parts.txt'] ]['link_state'], $now[ $links['parts.txt'] ]['locator_ref'] ), 'A new ETag over the same bytes keeps the link.' );
connector_assert( $before['books/parts.txt']['etag_fingerprint'] !== $rows()['books/parts.txt']['etag_fingerprint'], 'The ETag did change.' );
connector_same( array( 'current', 'books/elsewhere.txt' ), array( $now[ $links['moved.txt'] ]['link_state'], $now[ $links['moved.txt'] ]['locator_ref'] ), 'A moved file keeps its item.' );
foreach ( array( 'gone.txt', 'a.txt', 'sub/one.txt', 'sub/two.txt' ) as $name ) {
	connector_same( 'missing', $now[ $links[ $name ] ]['link_state'], "{$name} is gone." );
}
connector_same( 'current', $now[ $links['a.txt/b.txt'] ]['link_state'], 'The key below a gone key stays.' );

// A source folder whose keys are all gone.
$count = $gone();
foreach ( glob( $tree . '/*' ) as $file ) {
	rename( $file, $temp . '/' . basename( $file ) );
}
$chain->start();
connector_same( 'source_discovery fail', $chain->go(), 'A folder without a key is missing.' );
connector_same( $count, $gone(), 'And nothing is gone for it.' );

// A whole bucket that turns out empty completes, and a person is asked.
$registry->folder = null;
foreach ( array( 'one', 'two', 'three' ) as $name ) {
	$put( $name, $name );
}
$chain = new Source_Scan_Chain( new Model_World( $tree ), $opener, $opened, $registry );
$w     = $chain->world;
connector_same( 'done', $chain->scan(), 'A whole bucket: ' . json_encode( $chain->ran ) );
$empty();
connector_same( 'done', $chain->scan(), 'Emptied: ' . json_encode( $chain->ran ) );
connector_same( 0, (int) $w->all( "SELECT COUNT(*) AS n FROM wp_free_library_source_objects WHERE observation_state = 'missing'" )[0]['n'], 'Nothing is marked without a person.' );

fwrite( STDOUT, "PASS: scanning a bucket\n" );

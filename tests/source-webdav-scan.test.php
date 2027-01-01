<?php
/**
 * Scanning a folder on a WebDAV server (ADR-0185): its files, its listing, and
 * the chain of jobs over it, with the real client, stores and jobs against a
 * server that serves a folder on disk and fails on request.
 *
 * @package FreeLibrary
 */

require __DIR__ . '/fixtures/source-connector-bootstrap.php';

/** Where the temporary files of this run go. PHP reads TMPDIR once, at the first use. */
$temp = realpath( getenv( 'TMPDIR' ) ? getenv( 'TMPDIR' ) : '/tmp' ) . '/fl-webdav-scan-' . bin2hex( random_bytes( 6 ) );
mkdir( $temp . '/tmp', 0700, true );
mkdir( $temp . '/local', 0700 );
putenv( "TMPDIR={$temp}/tmp" );

require __DIR__ . '/fixtures/source-reconciliation-world.php';
require __DIR__ . '/fixtures/source-scan-chain.php';
$includes = dirname( __DIR__ ) . '/free-library/includes/';
foreach ( array( 'source-http', 'webdav-client', 'source-opener', 'source-proposal-store', 'source-discovery-job-handler', 'source-analysis-job-handler', 'source-matching-job-handler' ) as $name ) {
	require_once $includes . "core/class-free-library-{$name}.php";
}
require_once $includes . 'free-library-language-normalization.php';

define( 'CARLINA_LIBRARY_ALLOWED_HOSTS', array( '127.0.0.1' ) );
list( $port, $log ) = connector_server();
$tree               = $log . '.tree';
mkdir( $tree, 0700 );

register_shutdown_function(
	static function () use ( $temp, $log, $tree ): void {
		model_clean( $temp );
		model_clean( $tree );
		foreach ( array( '.faults', '.password', '.depth' ) as $suffix ) {
			is_file( $log . $suffix ) && unlink( $log . $suffix );
		}
	}
);

/** Put a file in the server's folder. */
$put    = static function ( string $locator, string $content ) use ( $tree ): void {
	is_dir( dirname( "{$tree}/{$locator}" ) ) || mkdir( dirname( "{$tree}/{$locator}" ), 0700, true );
	file_put_contents( "{$tree}/{$locator}", $content );
};
$faults = static function ( array $set = array() ) use ( $log ): void {
	file_put_contents( $log . '.faults', json_encode( (object) $set ) );
};
/** Requests made since the last call, as `METHOD path` with the path below the root. */
$requests = static function () use ( $log ): array {
	static $seen = 0;
	$all         = (string) file_get_contents( $log );
	preg_match_all( '~^(\S+) /tree/(\S*)~m', substr( $all, $seen ), $matches, PREG_SET_ORDER );
	$seen = strlen( $all );
	return array_map( static fn( array $found ): string => $found[1] . ' ' . rawurldecode( rtrim( $found[2], '/' ) ), $matches );
};
// The server keeps its log here too; these are the files of reading and of the client.
$leftover = static fn(): array => array_merge( (array) glob( $temp . '/tmp/cl-file*' ), (array) glob( $temp . '/tmp/cl-dav*' ) );

$http     = new Free_Library_Source_HTTP( new Free_Library_Source_Egress() );
$client   = static fn( string $password = 'secret' ): Free_Library_WebDAV_Client => new Free_Library_WebDAV_Client( 'http://127.0.0.1:' . $port . '/tree/', 'reader', $password, $http );
$reported = array();
$files_of = static function ( ?string $folder = 'books', ?callable $clock = null, string $password = 'secret' ) use ( $client, &$reported ): Free_Library_Remote_Source_Files {
	return new Free_Library_Remote_Source_Files(
		$client( $password ),
		MODEL_SOURCE,
		1,
		$folder,
		static function ( string $answer ) use ( &$reported ): void {
			$reported[] = $answer;
		},
		$clock
	);
};
/** The fingerprint a scan would record for a file. */
$seen = static function ( string $locator ) use ( $client ): array {
	$entry = $client()->stat( $locator )['entry'];
	return array( $entry['size'], Free_Library_Remote_Source_Files::fingerprint( $entry ) );
};

// ---- Fingerprints. ----
$entry = array(
	'etag'        => '"a"',
	'size'        => 3,
	'modified_at' => '2026-01-01 00:00:00',
);
connector_same( hash( 'sha256', "carlina-library/webdav-file/v1\n\"a\"" ), Free_Library_Remote_Source_Files::fingerprint( $entry ), 'The fingerprint is of the ETag.' );
$bare = array( 'etag' => null ) + $entry;
connector_assert( Free_Library_Remote_Source_Files::fingerprint( $bare ) !== Free_Library_Remote_Source_Files::fingerprint( array( 'size' => 4 ) + $bare ), 'Without an ETag the size counts.' );
connector_assert( Free_Library_Remote_Source_Files::fingerprint( $bare ) !== Free_Library_Remote_Source_Files::fingerprint( array( 'modified_at' => null ) + $bare ), 'And the time.' );

// ---- Whether the folder answers. ----
$put( 'books/a.pdf', 'a' );
$put( 'books/sub/deep/b.pdf', 'b' );
$put( 'books/sub/deep/c.pdf', 'c' );
$put( 'books/sub/d.pdf', 'd' );
foreach ( array(
	array( 'books', array(), 'secret', 'ready' ),
	array( null, array(), 'secret', 'ready' ),
	array( 'gone', array(), 'secret', 'missing' ),
	array( 'books/a.pdf', array(), 'secret', 'missing' ),
	array( 'books', array(), 'wrong', 'refused' ),
	array( 'books', array( 'books' => '403' ), 'secret', 'refused' ),
	array( 'books', array( 'books' => '503' ), 'secret', 'unreachable' ),
	array( 'books', array( 'books' => '500' ), 'secret', 'unreachable' ),
	array( 'books', array( '*' => '404' ), 'secret', 'unreachable' ),
	array( null, array( '*' => '404' ), 'secret', 'unreachable' ),
) as list( $folder, $fault, $password, $expected ) ) {
	$faults( $fault );
	connector_same( $expected, $files_of( $folder, null, $password )->answers(), 'A folder answers: ' . json_encode( array( $folder, $fault ) ) );
	connector_same( $expected, end( $reported ), 'And the answer is reported.' );
}
$faults();

// ---- Looking for files. ----
$files = $files_of();
$files->answers();
connector_same( 'present', $files->look( 'books/a.pdf' ), 'A file that is there.' );
connector_same( 'present', $files->look( 'elsewhere/x.pdf' ), 'A file outside the folder is not looked for.' );
connector_same( 'unreachable', $files->look( 'books/../x' ), 'Not a locator.' );
$requests();
connector_same( 'absent', $files->look( 'books/gone.pdf' ), 'A file that is not.' );
connector_same( array( 'PROPFIND books/gone.pdf' ), $requests(), 'The source folder is not asked about again: answers() does that.' );
rename( "{$tree}/books/sub", "{$temp}/kept" );
connector_same( 'absent', $files->look( 'books/sub/d.pdf' ), 'A file of a folder that is gone.' );
connector_same( array( 'PROPFIND books/sub/d.pdf', 'PROPFIND books/sub' ), $requests(), 'The folder is looked at once.' );
foreach ( array( 'books/sub/e.pdf', 'books/sub/deep/b.pdf', 'books/sub/deep/c.pdf' ) as $locator ) {
	connector_same( 'absent', $files->look( $locator ), 'Another file of it.' );
}
connector_same( array(), $requests(), 'And needs no request.' );
rename( "{$temp}/kept", "{$tree}/books/sub" );
$files->answers();
connector_same( 'present', $files->look( 'books/sub/d.pdf' ), 'answers() forgets what was gone.' );
foreach ( array( '503', '500', '403', '302' ) as $status ) {
	$faults( array( 'books/a.pdf' => $status ) );
	connector_same( 'unreachable', $files->look( 'books/a.pdf' ), "A {$status} says nothing of the file." );
}
$faults( array( 'books/sub' => '503' ) );
connector_same( 'unreachable', $files->look( 'books/sub/gone.pdf' ), 'Nor is a file gone while its folder cannot be asked about.' );
$faults();

// ---- Reading: the same bytes give what the local reader gives. ----
$big = static function ( string $name, int $size ) use ( $tree ): void {
	$handle = fopen( "{$tree}/books/{$name}", 'wb' );
	ftruncate( $handle, $size );
	foreach ( array( 0, intdiv( $size, 2 ) - 3, $size - 6, 8388608 - 3 ) as $offset ) {
		if ( $offset < $size - 5 ) {
			fseek( $handle, $offset );
			fwrite( $handle, 'marker' );
		}
	}
	fclose( $handle );
};
$put( 'books/empty.txt', '' );
$put( 'books/one.txt', 'x' );
$put( 'books/small.txt', str_repeat( 'small ', 100 ) );
$big( 'sampled.bin', 200000 );
$big( 'ranged.bin', 17000000 );
$big( 'large.bin', Free_Library_Remote_Source_Files::MAX_FETCH_BYTES + 1000 );
$roots = new Free_Library_Source_Roots_Reader( array( 'tree' => $tree ), array( 'abspath' => ABSPATH ) );
$local = new Free_Library_Source_File_Reader( new Free_Library_Local_Mount_Allowlist( $roots->accepted_roots() ) );
foreach ( array(
	'empty.txt'   => 0,
	'one.txt'     => 1,
	'small.txt'   => 1,
	'sampled.bin' => 1,
	'ranged.bin'  => 3,
	'large.bin'   => 3,
) as $name => $gets ) {
	clearstatcache();
	$expected = $local->read( 'tree', "books/{$name}", filesize( "{$tree}/books/{$name}" ), Free_Library_Local_Mount_Scan_Enumerator::stat_fingerprint( lstat( "{$tree}/books/{$name}" ) ) );
	connector_same( 'ok', $expected['state'], "The local reader reads {$name}." );
	list( $size, $fingerprint ) = $seen( "books/{$name}" );
	$requests();
	$read = $files->read( "books/{$name}", $size, $fingerprint );
	connector_same( 'ok', $read['state'], "{$name} is read." );
	$asked = $requests();
	connector_same( $gets, count( preg_grep( '/^GET /', $asked ) ), "Ranges asked for {$name}." );
	connector_same( in_array( $name, array( 'empty.txt', 'large.bin' ), true ) ? 1 : 0, count( $asked ) - $gets, "Questions about {$name}." );
	foreach ( array( 'head', 'size', 'sample_fingerprint' ) as $key ) {
		connector_same( $expected[ $key ], $read[ $key ], "{$key} of {$name} as locally." );
	}
	if ( 'large.bin' === $name ) {
		connector_same( array( null, null ), array( $read['path'], $read['full_hash'] ), 'A file too large is not fetched.' );
		connector_same( array(), $leftover(), 'And no temporary file is made.' );
		continue;
	}
	connector_same( $expected['full_hash'], $read['full_hash'], "Full hash of {$name} as locally." );
	connector_same( md5_file( "{$tree}/books/{$name}" ), md5_file( $read['path'] ), "The copy of {$name}." );
	connector_same( 0600, fileperms( $read['path'] ) & 0777, 'Only this user reads the copy.' );
	connector_same( "{$temp}/tmp", dirname( $read['path'] ), 'In the temporary folder.' );
	connector_assert( $files->unchanged( $size, $fingerprint ) && ! $files->unchanged( $size + 1, $fingerprint ) && ! $files->unchanged( $size, str_repeat( '0', 64 ) ), 'unchanged() is about the copy.' );
	connector_same( null, $files->read( "books/{$name}", $size, $fingerprint, false )['full_hash'], 'No hash when none is wanted.' );
	connector_same( 1, count( $leftover() ), 'The next read removes the copy before.' );
	$files->release();
	connector_same( array(), $leftover(), 'release() removes the copy.' );
	connector_assert( ! $files->unchanged( $size, $fingerprint ), 'There is no copy left to compare.' );
}
list( $size, $fingerprint ) = $seen( 'books/small.txt' );
$other                      = $files_of();
$other->read( 'books/small.txt', $size, $fingerprint );
connector_same( 1, count( $leftover() ), 'A copy is kept while its object lives.' );
unset( $other );
connector_same( array(), $leftover(), 'The destructor removes the copy.' );

// Past the deadline a file is treated like a larger one, also half way through.
$now      = 0.0;
$slow     = static function () use ( &$now ): float {
	$now += 25.0;
	return $now;
};
$expected = $files->read( 'books/ranged.bin', ...$seen( 'books/ranged.bin' ) );
$requests();
$late = $files_of( 'books', $slow )->read( 'books/ranged.bin', ...$seen( 'books/ranged.bin' ) );
connector_same( array( 'ok', null, null, $expected['sample_fingerprint'] ), array( $late['state'], $late['path'], $late['full_hash'], $late['sample_fingerprint'] ), 'Too slow to fetch: the samples only.' );
connector_same( 5, count( preg_grep( '/^GET /', $requests() ) ), 'Two ranges and three samples.' );
$files->release();
connector_same( array(), $leftover(), 'Nothing is left of the half copy.' );

// What goes wrong, and what each leaves behind.
list( $size, $fingerprint ) = $seen( 'books/ranged.bin' );
$put( 'books/weak.txt', 'weak' );
$put( 'books/noetag.txt', 'noetag' );
foreach ( array(
	'a changed file'       => array( 'books/small.txt', 600, str_repeat( '0', 64 ), array(), 'changed' ),
	'a file that is gone'  => array( 'books/gone.txt', 1, $fingerprint, array(), 'vanished' ),
	'gone with its root'   => array( 'books/small.txt', 600, $fingerprint, array( '*' => '404' ), 'unreachable' ),
	'a busy server'        => array( 'books/ranged.bin', $size, $fingerprint, array( 'books/ranged.bin' => '429:30' ), 'unreachable' ),
	'a failing download'   => array( 'books/ranged.bin', $size, $fingerprint, array( 'GET books/ranged.bin' => '500' ), 'unreachable' ),
	'a refused download'   => array( 'books/ranged.bin', $size, $fingerprint, array( 'GET books/ranged.bin' => '401' ), 'unreachable' ),
	'a locked file'        => array( 'books/ranged.bin', $size, $fingerprint, array( 'GET books/ranged.bin' => '423' ), 'read_failed' ),
	'a weak ETag'          => array( 'books/weak.txt', ...array_merge( $seen( 'books/weak.txt' ), array( array(), 'read_failed' ) ) ),
	'no ETag'              => array( 'books/noetag.txt', ...array_merge( $seen( 'books/noetag.txt' ), array( array(), 'read_failed' ) ) ),
	'a change between two' => array( 'books/ranged.bin', $size, $fingerprint, array( 'GET books/ranged.bin' => 'mutate' ), 'changed' ),
) as $what => list( $locator, $bytes, $expected_print, $fault, $state ) ) {
	$faults( $fault );
	connector_same( array( 'state' => $state ), $files->read( $locator, $bytes, $expected_print ), "Reading {$what}." );
	connector_same( array(), $leftover(), "Nothing is left after {$what}." );
}
$faults( array( 'GET books/ranged.bin' => '423' ) );
$requests();
$files->read( 'books/ranged.bin', $size, $fingerprint );
connector_same( array( 'GET books/ranged.bin' ), $requests(), 'A file that cannot be opened is tried once.' );
$faults();

// ---- The listing. ----
model_clean( $tree );
mkdir( $tree );
$put( 'books/b.txt', 'b' );
$put( 'books/10.txt', 'ten' );
$put( 'books/9', 'nine' );
$put( 'books/a/x.txt', 'x' );
$put( 'books/a/deeper/y.pdf', 'y' );
mkdir( "{$tree}/books/empty" );
$put( 'books/shut/z.pdf', 'z' );
$put( 'books/lost/z.pdf', 'z' );
$put( 'books/back\\slash.pdf', 'bad' );
$put( "books/line\nbreak.pdf", 'odd' );
$put( "books/not-utf8-\xff.pdf", 'odd' );

$world    = static function () use ( $tree ): Model_World {
	return new Model_World( $tree );
};
$registry = new class() {
	public bool $enabled = true;
	public function read_configuration( array $command ): array {
		return array(
			'state'         => 'ok',
			'reason_code'   => 'accepted',
			'source'        => array(
				'source_type'              => 'webdav',
				'label'                    => 'Far',
				'enabled'                  => $this->enabled,
				'configuration_generation' => 1,
			),
			'configuration' => array(
				'root'    => 'unused by the test opener',
				'login'   => 'reader',
				'service' => 'webdav',
				'folder'  => 'books',
			),
		);
	}
};
$password = 'secret';
$opener   = new Free_Library_Source_Opener(
	static function (): Free_Library_Source_Roots_Reader {
		connector_assert( false, 'A source on another server needs no roots.' );
	},
	static function () use ( $client, &$password ): array {
		return array( 'client' => $client( $password ) );
	}
);
$opened   = static fn(): Free_Library_Source_Files => $opener->open(
	array(
		'source_id'                => MODEL_SOURCE,
		'source_type'              => 'webdav',
		'configuration_generation' => 1,
	),
	array( 'folder' => 'books' )
)['files'];

// A password that cannot be read is noted, since only a person can help. A passing trouble is not.
$noted = array();
foreach ( array( array( 'refusal' => 'key_unavailable' ), array( 'refusal' => 'credential_missing' ), array( 'refusal' => 'invalid_configuration' ), array( 'retry' => 'database_unavailable' ) ) as $answer ) {
	$locked = new Free_Library_Source_Opener(
		static fn() => null,
		static fn(): array => $answer,
		static function ( string $source, string $said ) use ( &$noted ): void {
			$noted[] = array( $source, $said );
		}
	);
	connector_same( $answer, $locked->open( array( 'source_id' => MODEL_SOURCE, 'source_type' => 'webdav' ), array() ), 'Passed on.' );
}
connector_same( array_fill( 0, 2, array( MODEL_SOURCE, 'locked' ) ), $noted, 'Noted twice.' );

$chain = new Source_Scan_Chain( $world(), $opener, $opened, $registry );
$w     = $chain->world;
$found = static fn(): array => array_column( $w->all( "SELECT locator_ref FROM wp_free_library_source_objects WHERE observation_state = 'available' AND last_observed_at >= (SELECT created_at FROM wp_free_library_source_scan_sessions ORDER BY id DESC LIMIT 1) ORDER BY locator_ref" ), 'locator_ref' );
$rows  = static fn(): array => array_column( $w->all( 'SELECT o.locator_ref, a.state, a.reason_code, a.attempts, a.format, a.full_hash, o.observation_revision FROM wp_free_library_source_objects o LEFT JOIN wp_free_library_source_object_analyses a ON a.source_object_id = o.id' ), null, 'locator_ref' );
$notes = static function () use ( $w ): array {
	$counts = array_column( $w->all( "SELECT reason_code, COUNT(*) AS n FROM wp_free_library_source_scan_entries WHERE entry_state = 'finding' AND scan_id = (SELECT MAX(id) FROM wp_free_library_source_scan_sessions) GROUP BY reason_code" ), 'n', 'reason_code' );
	ksort( $counts );
	return $counts;
};

// ---- A first scan, with a folder that may not be listed and one that went away. ----
$faults(
	array(
		'PROPFIND books/shut' => '403',
		'PROPFIND books/lost' => '404',
	)
);
$requests();
connector_same( 'done', $chain->scan(), 'A first scan runs to the end: ' . json_encode( $chain->ran ) );
connector_same( array( 'books/10.txt', 'books/9', 'books/a/deeper/y.pdf', 'books/a/x.txt', 'books/b.txt' ), $found(), 'Every file is found.' );
connector_same(
	array(
		'unreadable'     => 1,
		'unsafe_locator' => 1,
		'vanished'       => 1,
	),
	$notes(),
	'Folders that cannot be listed are findings; names the client cannot give are left out.'
);
$listed = array_count_values( preg_grep( '/^PROPFIND books(\/a|\/a\/deeper|\/empty)?$/', $requests() ) );
connector_assert( 1 === $listed['PROPFIND books/a/deeper'] && 1 === $listed['PROPFIND books/empty'], 'One listing serves all pages of a folder.' );
connector_same( array( 'analysed', 'unsupported' ), array( $rows()['books/b.txt']['state'], $rows()['books/9']['state'] ), 'Every file is analysed.' );
connector_same( hash( 'xxh128', 'b' ), $rows()['books/b.txt']['full_hash'], 'With the hash of its bytes.' );
connector_same( array(), $leftover(), 'No temporary file stays.' );
$faults();
connector_same( 'done', $chain->scan(), 'The folders that failed are listed again.' );
connector_same( 7, count( $found() ), 'All files.' );

// ---- Everything below a folder in one listing. ----
mkdir( "{$tree}/books/void" );
$lists = static fn(): array => array_count_values( preg_grep( '/^PROPFIND books(\/a|\/a\/deeper|\/empty|\/void|\/shut|\/lost)?$/', $requests() ) );
$all   = $found();
file_put_contents( $log . '.depth', 'all' );
$faults( array( 'PROPFIND books/shut' => '403' ) );
$requests();
connector_same( 'done', $chain->scan(), 'A scan by one listing.' );
connector_same( array( 'unreadable' => 1 ), array_diff_key( $notes(), array( 'unsafe_locator' => 1 ) ), 'A folder that came without its files is asked about, and is a finding.' );
$asked = $lists();
connector_assert( ! isset( $asked['PROPFIND books/a'] ) && ! isset( $asked['PROPFIND books/a/deeper'] ) && ! isset( $asked['PROPFIND books/lost'] ), 'No folder that came with its files is asked for again.' );
connector_assert( isset( $asked['PROPFIND books/empty'], $asked['PROPFIND books/shut'] ) && ! isset( $asked['PROPFIND books/void'] ), 'One that came empty is, unless it says that it holds nothing.' );
connector_same( array(), array_diff( $all, $found(), array( 'books/shut/z.pdf' ) ), 'The other files are found.' );
connector_same( array(), $transients, 'Nothing is remembered.' );
$faults();
file_put_contents( $log . '.depth', '403' );
$requests();
connector_same( 'done', $chain->scan(), 'A server that refuses such a listing is scanned level by level.' );
connector_same( $all, $found(), 'With the same files.' );
connector_same( array( 1, array() ), array( $lists()['PROPFIND books/a'], $transients ), 'It is asked for one once in a slice.' );
file_put_contents( $log . '.depth', 'cut' );
connector_same( 'done', $chain->scan(), 'A listing that breaks off is not used.' );
connector_same( $all, $found(), 'With the same files again.' );
$requests();
$known = count( $transients );
connector_same( 'done', $chain->scan(), 'The next scan.' );
connector_assert( 0 < $known && count( $transients ) === $known && 1 === $lists()['PROPFIND books/a'], 'Does not ask for it again.' );
$faults( array( 'LIST books' => '500' ) );
$transients = array();
connector_same( 'retry', $chain->scan(), 'A folder that gives no listing at all.' );
connector_same( array(), $transients, 'Teaches nothing about the longer one.' );
$faults();
$chain->go();
unlink( $log . '.depth' );

// A subfolder that fails is only a finding while the source's own folder answers.
$session = $w->scans->inspect_session(
	array(
		'schema_version' => 1,
		'scan_ref'       => $chain->start(),
	)
)['session'];
$page    = array(
	'schema_version'              => 1,
	'scan_ref'                    => $session['scan_ref'],
	'expected_revision'           => $session['revision'],
	'expected_cursor_fingerprint' => $session['cursor_fingerprint'],
	'actor'                       => 7,
	'limit'                       => 100,
);
foreach ( array( '401', '404', '403' ) as $status ) {
	$faults(
		array(
			'LIST books/a' => $status,
			'STAT books'   => $status,
		)
	);
	$result = $opened()->enumerator( $w->scans )->enumerate_page( $page );
	connector_same( array( 'unavailable', 'transient_failure' ), array( $result['state'], $result['reason_code'] ), "A {$status} that the source folder gives too ends the page unwritten." );
}
$faults();
$chain->go();

// ---- A rename, a deletion and a change. ----
$moved   = $w->link( 'books/a/x.txt', array( 'status' => 'publish' ) );
$deleted = $w->link( 'books/b.txt', array( 'status' => 'publish' ) );
$changed = $w->link( 'books/10.txt', array( 'status' => 'publish' ) );
$links   = static fn(): array => array_column( $w->all( 'SELECT l.item_id, l.link_state, o.locator_ref FROM wp_free_library_source_links l INNER JOIN wp_free_library_source_objects o ON o.id = l.source_object_id' ), null, 'item_id' );
rename( "{$tree}/books/a/x.txt", "{$tree}/books/a/renamed.txt" );
unlink( "{$tree}/books/b.txt" );
$put( 'books/10.txt', 'TEN' );
connector_same( 'done', $chain->scan(), 'The second scan: ' . json_encode( $chain->ran ) );
connector_same( array( 'current', 'books/a/renamed.txt' ), array( $links()[ $moved ]['link_state'], $links()[ $moved ]['locator_ref'] ), 'The link follows a renamed file.' );
connector_same( 'missing', $links()[ $deleted ]['link_state'], 'A deleted file is missing.' );
connector_same( 'held', $links()[ $changed ]['link_state'], 'A changed file of a published item is held.' );

// ---- A server that goes away in the middle. ----
$gone_count = static fn(): int => (int) $w->all( "SELECT COUNT(*) AS n FROM wp_free_library_source_objects WHERE observation_state = 'missing'" )[0]['n'];
$before     = $gone_count();
$faults( array( 'PROPFIND books/a' => '429:600' ) );
connector_same( 'retry', $chain->scan(), 'A busy folder ends the slice.' );
connector_same( array( 'source_discovery retry' ), $chain->ran, 'During discovery.' );
connector_same( 600, $chain->last['retry_delay_seconds'], 'And waits as long as the server asks.' );
connector_same( array(), $notes(), 'It is not a finding.' );
$faults( array( '*' => '503' ) );
connector_same( 'retry', $chain->go(), 'A server away is a retry.' );
connector_same( 60, $chain->last['retry_delay_seconds'], 'In a minute.' );
$faults();
$put( 'books/c.txt', 'new file' );
$put( 'books/d.txt', 'another new file' );
// The listing of books/ was made before these, so scan again from the start.
connector_same( 'done', $chain->go(), 'The scan goes on when the server is back.' );
connector_same( 'done', $chain->scan(), 'And the next one.' );
$faults( array( 'GET books/c.txt' => '500' ) );
$put( 'books/c.txt', 'new file, edited' );
$put( 'books/d.txt', 'another new file, edited' );
connector_same( 'retry', $chain->scan(), 'A download that fails ends the analysis slice.' );
connector_same( array( 'started', 'deferred', 1 ), array( $rows()['books/c.txt']['state'], $rows()['books/c.txt']['reason_code'], (int) $rows()['books/c.txt']['attempts'] ), 'The file waits.' );
connector_same( 'retry', $chain->go(), 'Still failing.' );
connector_same( 1, (int) $rows()['books/c.txt']['attempts'], 'None of its attempts is used up.' );
connector_same( array(), $leftover(), 'No temporary file stays.' );
$faults( array( '*' => '503' ) );
connector_same( 'retry', $chain->go(), 'A server away altogether.' );
$faults();
connector_same( 'done', $chain->go(), 'The analysis goes on.' );
connector_same( array( 'analysed', null, 1 ), array( $rows()['books/c.txt']['state'], $rows()['books/c.txt']['reason_code'], (int) $rows()['books/c.txt']['attempts'] ), 'The file is analysed at its first attempt.' );

// A file that fails on every attempt of a job while its folder answers must not hold up the rest.
$faults( array( 'GET books/c.txt' => '500' ) );
$put( 'books/c.txt', 'edited again' );
$put( 'books/d.txt', 'edited again too' );
$chain->scan();
for ( $i = 0; $i < 4; ++$i ) {
	$end = $chain->go();
}
connector_same( 'done', $end, 'The last attempt records the failure and goes on: ' . json_encode( $chain->ran ) );
connector_same( array( 'failed', 'read_failed' ), array( $rows()['books/c.txt']['state'], $rows()['books/c.txt']['reason_code'] ), 'The file failed.' );
connector_same( 'analysed', $rows()['books/d.txt']['state'], 'The next one is read.' );
connector_same( $before, $gone_count(), 'Nothing was taken for gone by any of this.' );
$faults();

// The server goes away while reconciliation looks for files.
unlink( "{$tree}/books/c.txt" );
unlink( "{$tree}/books/d.txt" );
$faults( array( 'PROPFIND books/c.txt' => '503' ) );
// Analysis still reads the file that failed before, waits for the server, and at its last attempt goes on.
$chain->scan();
for ( $i = 0; $i < 4; ++$i ) {
	$end = $chain->go();
}
connector_same( 'done', $end, 'A file the server will not speak of is left unseen: ' . json_encode( $chain->ran ) );
connector_same( $before + 1, $gone_count(), 'Only the one it said is gone is marked.' );
$faults();
connector_same( 'done', $chain->scan(), 'A scan after it.' );
connector_same( $before + 2, $gone_count(), 'And the other once the server speaks.' );

// ---- A slow server: the time is checked between files. ----
for ( $n = 10; $n < 40; ++$n ) {
	$put( "books/many/{$n}.txt", "many {$n}" );
}
connector_same( 'done', $chain->scan(), 'Thirty more files.' );
$before = $gone_count();
for ( $n = 10; $n < 14; ++$n ) {
	unlink( "{$tree}/books/many/{$n}.txt" );
}
rename( "{$tree}/books/many/14.txt", "{$tree}/books/many/moved.txt" );
$now         = 0.0;
$chain->time = static function () use ( &$now ): float {
	$now += 10.0;
	return $now;
};
// The folder is left out of the next listing, so that all its files have to be looked for one by one.
$faults( array( 'LIST books/many' => '403' ) );
$requests();
connector_same( 'done', $chain->scan(), 'Reconciliation ends: ' . json_encode( $chain->ran ) );
connector_assert( count( array_keys( $chain->ran, 'source_reconciliation complete', true ) ) > 3, 'In many short slices: ' . json_encode( $chain->ran ) );
connector_same( $before + 5, $gone_count(), 'The files that are gone are marked, and no others.' );
// A server that answers for the folder and for none of its files: the slice ends all the same.
$silent = array( 'LIST books/many' => '403' );
for ( $n = 14; $n < 40; ++$n ) {
	$silent[ "PROPFIND books/many/{$n}.txt" ] = '500';
}
$faults( $silent );
$requests();
connector_same( 'done', $chain->scan(), 'Reconciliation ends: ' . json_encode( $chain->ran ) );
connector_assert( 5 > count( preg_grep( '~^PROPFIND books/many/\d+~', $requests() ) ), 'Without asking for every file.' );
connector_same( $before + 5, $gone_count(), 'And marks nothing.' );
$chain->time = null;
$faults();

// ---- A refused password, and a source folder that is gone. ----
$before   = $gone_count();
$password = 'old';
$chain->start();
connector_same( 'source_discovery fail', $chain->go(), 'A refused password ends the scan.' );
connector_same( 'failed', $w->all( 'SELECT lifecycle_state FROM wp_free_library_source_scan_sessions ORDER BY id DESC LIMIT 1' )[0]['lifecycle_state'], 'The session is closed.' );
$password = 'secret';
connector_same( 'done', $chain->scan(), 'The right one scans.' );
$password     = 'old';
$chain->queue = array( array( Free_Library_Source_Analysis_Job_Handler::build_command( MODEL_SOURCE, 1, $w->scan, null, 100 ), 1 ) );
connector_same( 'source_analysis fail', $chain->go(), 'It ends the analysis.' );
$chain->queue = array( array( Free_Library_Source_Reconciliation_Job_Handler::build_command( MODEL_SOURCE, 1, $w->scan, 8 ), 1 ) );
connector_same( 'source_reconciliation fail', $chain->go(), 'And the reconciliation.' );
$password = 'secret';
rename( "{$tree}/books", "{$temp}/books" );
$chain->start();
connector_same( 'source_discovery fail', $chain->go(), 'A source folder that is gone ends the scan.' );
rename( "{$temp}/books", "{$tree}/books" );
connector_same( $before, $gone_count(), 'Nothing is gone.' );
connector_same( array(), $leftover(), 'No temporary file stays.' );

// ---- A file too large to fetch keeps what its format and name tell. ----
$handle = fopen( "{$tree}/books/huge.pdf", 'wb' );
fwrite( $handle, '%PDF-1.7' );
ftruncate( $handle, Free_Library_Remote_Source_Files::MAX_FETCH_BYTES + 1 );
fclose( $handle );
connector_same( 'done', $chain->scan(), 'A large file: ' . json_encode( $chain->ran ) );
connector_same( array( 'analysed', 'too_large_to_fetch', 'pdf', null ), array( $rows()['books/huge.pdf']['state'], $rows()['books/huge.pdf']['reason_code'], $rows()['books/huge.pdf']['format'], $rows()['books/huge.pdf']['full_hash'] ), 'Analysed without its content.' );

// ---- Covers. ----
require_once $includes . 'services/class-free-library-source-cover-service.php';
$picture = (string) base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==' );
$put( 'books/cover.png', $picture );
connector_same( 'done', $chain->scan(), 'With an image.' );
$covers = new Free_Library_Source_Cover_Service( $w->db, 'wp_', $registry, $opener );
$cover  = static fn(): array => $covers->read(
	array(
		'source_id' => MODEL_SOURCE,
		'payload'   => array( 'cover' => array( 'object_uuid' => $w->all( "SELECT object_uuid FROM wp_free_library_source_objects WHERE locator_ref = 'books/cover.png'" )[0]['object_uuid'] ) ),
	)
);
connector_same( array( 'ok', $picture ), array( $cover()['state'], $cover()['bytes'] ?? null ), 'A cover comes from the server.' );
connector_same( array(), $leftover(), 'And leaves nothing.' );
$faults( array( 'GET books/cover.png' => '503' ) );
connector_same( array( 'state' => 'unavailable' ), $cover(), 'A busy server.' );
$faults( array( 'books' => '401' ) );
connector_same( array( 'state' => 'unavailable' ), $cover(), 'A refused password.' );
$faults();

// An EPUB's cover is kept while the book is analysed, so showing it fetches nothing.
require __DIR__ . '/fixtures/source-cover-storage.php';
putenv( "FREE_LIBRARY_PRIVATE_MEDIA_DIR={$temp}/private" );
$book = "{$temp}/book.epub";
$zip  = new ZipArchive();
$zip->open( $book, ZipArchive::CREATE );
$zip->addFromString( 'mimetype', 'application/epub+zip' );
$zip->setCompressionName( 'mimetype', ZipArchive::CM_STORE );
$zip->addFromString( 'META-INF/container.xml', '<?xml version="1.0"?><container xmlns="urn:oasis:names:tc:opendocument:xmlns:container" version="1.0"><rootfiles><rootfile full-path="package.opf" media-type="application/oebps-package+xml"/></rootfiles></container>' );
$zip->addFromString( 'package.opf', '<?xml version="1.0"?><package xmlns="http://www.idpf.org/2007/opf" version="3.0"><metadata xmlns:dc="http://purl.org/dc/elements/1.1/"><dc:title>T</dc:title></metadata><manifest><item id="c" href="c.png" media-type="image/png" properties="cover-image"/></manifest><spine/></package>' );
$zip->addFromString( 'c.png', $picture );
$zip->close();
$put( 'books/inside.epub', (string) file_get_contents( $book ) );
$chain->covers = new Free_Library_Source_Cover_Store( 'wp_' );
$requests();
connector_same( 'done', $chain->scan(), 'With an EPUB: ' . json_encode( $chain->ran ) );
$gets     = static fn( array $made ): int => count( preg_grep( '~^GET books/inside\.epub$~', $made ) );
$covers   = new Free_Library_Source_Cover_Service( $w->db, 'wp_', $registry, $opener );
$inside   = static fn(): array => $covers->read(
	array(
		'source_id' => MODEL_SOURCE,
		'payload'   => array( 'cover' => array( 'embedded_in' => $w->all( "SELECT object_uuid FROM wp_free_library_source_objects WHERE locator_ref = 'books/inside.epub'" )[0]['object_uuid'] ) ),
	)
);
$analysed = $gets( $requests() );
$first    = $inside();
$inside();
connector_same( array( 1, 'ok', $picture, 0 ), array( $analysed, $first['state'], $first['bytes'] ?? null, $gets( $requests() ) ), 'The book is fetched once, for its analysis.' );
connector_same( array(), $leftover(), 'And leaves nothing.' );

// A PDF has a cover only once that is kept, since it is not fetched again to draw it.
$chain->covers = new Free_Library_Source_Cover_Store( 'wp_', static fn(): string => $picture );
$has_cover     = static fn( string $file ): bool => ! empty( json_decode( (string) $w->all( "SELECT a.metadata FROM wp_free_library_source_objects o INNER JOIN wp_free_library_source_object_analyses a ON a.source_object_id = o.id WHERE o.locator_ref = '{$file}'" )[0]['metadata'], true )['has_cover'] );
$pdf           = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 200 300] >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n";
$put( 'books/kept.pdf', $pdf );
connector_same( 'done', $chain->scan(), 'With a PDF: ' . json_encode( $chain->ran ) );
putenv( "FREE_LIBRARY_PRIVATE_MEDIA_DIR={$book}/no-folder" );
$put( 'books/not-kept.pdf', $pdf . '%other' );
connector_same( 'done', $chain->scan(), 'Without storage: ' . json_encode( $chain->ran ) );
connector_same( array( true, false ), array( $has_cover( 'books/kept.pdf' ), $has_cover( 'books/not-kept.pdf' ) ), 'Only the kept one.' );
putenv( "FREE_LIBRARY_PRIVATE_MEDIA_DIR={$temp}/private" );

// ---- A book of several recordings is read by samples, and is one work. ----
$sound = static fn( string $name ): string => (string) file_get_contents( __DIR__ . '/fixtures/audio/' . $name );
// Ten minutes of the same three seconds.
$long  = $sound( 'tagged.mp3' ) . str_repeat( substr( $sound( 'tagged.mp3' ), -2000 ), 400 );
$put( 'books/Walk/b.mp3', $long );
$put( 'books/Walk/a.mp3', substr_replace( $long, 'x', -9, 1 ) );
$put( 'books/Walk/notes.mp3', str_repeat( 'These are notes. ', 300 ) );
$put( 'books/Walk/metadata.json', json_encode( array( 'title' => 'The Long Walk Home', 'authors' => array( 'Ann Author' ), 'narrators' => array( 'Nora Narrator' ) ) ) );
$heard = static fn(): array => array_column( $w->all( "SELECT o.locator_ref, a.state, a.reason_code, a.format, a.sample_fingerprint, a.full_hash, a.metadata, a.attempts FROM wp_free_library_source_objects o INNER JOIN wp_free_library_source_object_analyses a ON a.source_object_id = o.id WHERE o.locator_ref LIKE 'books/Walk/%'" ), null, 'locator_ref' );
$requests();
connector_same( 'done', $chain->scan(), 'With recordings: ' . json_encode( $chain->ran ) );
$asked = array_count_values( preg_grep( '/^GET books\/Walk\//', $requests() ) );
$found = $heard();
connector_same( array( 'analysed', 'analysed', 'failed', 'analysed' ), array( $found['books/Walk/a.mp3']['state'], $found['books/Walk/b.mp3']['state'], $found['books/Walk/notes.mp3']['state'], $found['books/Walk/metadata.json']['state'] ), 'Each is analysed, and a text that is named like one is not taken for it.' );
connector_same( array( 'mp3', 'json', 'invalid_file' ), array( $found['books/Walk/b.mp3']['format'], $found['books/Walk/metadata.json']['format'], $found['books/Walk/notes.mp3']['reason_code'] ), 'With what it is.' );
connector_same( $found['books/Walk/b.mp3']['sample_fingerprint'], $found['books/Walk/b.mp3']['full_hash'], 'The samples stand in for the hash.' );
connector_assert( $asked['GET books/Walk/b.mp3'] > 2 && $asked['GET books/Walk/b.mp3'] < 8, 'A few short ranges were asked for: ' . $asked['GET books/Walk/b.mp3'] );
connector_same( array(), $leftover(), 'No file was fetched.' );
$works = array_map( static fn( array $row ): array => json_decode( $row['payload'], true ), $w->all( "SELECT payload FROM wp_free_library_source_proposals WHERE proposal_state = 'open' AND payload LIKE '%books/Walk%'" ) );
connector_same( array( 1, 'The Long Walk Home', 'audiobook', array( 'a.mp3', 'b.mp3', 'notes.mp3' ), true ), array( count( $works ), $works[0]['fields']['title'], $works[0]['item_type'], array_column( $works[0]['files'], 'name' ), $works[0]['needs_check'] ), 'They are one book, which a person should look at for the file that is none.' );

// Its cover is the picture inside the first file that has one, taken out by short reads and then kept.
$shown = static fn(): array => $covers->read(
	array(
		'source_id' => MODEL_SOURCE,
		'payload'   => array( 'cover' => $works[0]['cover'] ),
	)
);
$requests();
$first = $shown();
$taken = count( preg_grep( '/^GET /', $requests() ) );
connector_same( array( 'ok', 40, 60, true ), array( $first['state'], $first['width'] ?? 0, $first['height'] ?? 0, $taken < 6 ), "A cover by {$taken} short reads." );
connector_same( array( $first, 0 ), array( $shown(), count( preg_grep( '/^GET /', $requests() ) ) ), 'And none the next time.' );

// What was of no use before the scan could read it is read now, once.
$w->db->exec( "UPDATE wp_free_library_source_object_analyses SET state = 'unsupported', format = NULL, metadata = NULL, scan_id = 1 WHERE format IN ('mp3', 'json')" );
$requests();
connector_same( 'done', $chain->scan(), 'After the change: ' . json_encode( $chain->ran ) );
connector_same( array( 'analysed', 'analysed' ), array( $heard()['books/Walk/a.mp3']['state'], $heard()['books/Walk/metadata.json']['state'] ), 'They are read.' );
$requests();
connector_same( 'done', $chain->scan(), 'Once more.' );
connector_same( array(), array_values( preg_grep( '/^GET books\/Walk\//', $requests() ) ), 'And not again.' );

// A server that fails while a recording is looked into says nothing of the recording.
$put( 'books/Walk/c.mp3', substr_replace( $long, 'y', -9, 1 ) );
$faults( array( 'GET books/Walk/c.mp3' => '500' ) );
$chain->scan();
connector_assert( 'invalid_file' !== ( $heard()['books/Walk/c.mp3']['reason_code'] ?? null ), 'It is not called damaged.' );
$faults();
$chain->go();
connector_same( 'done', $chain->scan(), 'The server answers again: ' . json_encode( $chain->ran ) );
connector_same( 'analysed', $heard()['books/Walk/c.mp3']['state'], 'And it is read.' );

// ---- A folder with more entries than a scan takes. ----
mkdir( "{$tree}/books/flood" );
for ( $n = 0; $n <= Free_Library_Source_Scan_Session_Enumerator::MAX_DIRECTORY_ENTRIES; ++$n ) {
	touch( "{$tree}/books/flood/{$n}" );
}
connector_same( 'source_discovery fail', $chain->scan(), 'Too many entries end the scan, as for a server folder.' );
connector_same( $before, $gone_count(), 'And mark nothing.' );

fwrite( STDOUT, "PASS: scanning a WebDAV source\n" );

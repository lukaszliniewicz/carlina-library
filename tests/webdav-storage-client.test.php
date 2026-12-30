<?php
/**
 * Files of the Library in a Nextcloud (ADR-0230): what the client writes, deletes and lists, against a server that misbehaves.
 */

require __DIR__ . '/fixtures/source-connector-bootstrap.php';
require dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-source-http.php';
require dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-webdav-storage-client.php';

define( 'CARLINA_LIBRARY_ALLOWED_HOSTS', array( '127.0.0.1' ) );
list( $port, $log ) = connector_server( 'webdav-store-server.php' );
$clear              = static function ( string $folder ) use ( &$clear ): void {
	foreach ( is_dir( $folder ) ? array_diff( scandir( $folder ), array( '.', '..' ) ) : array() as $name ) {
		is_dir( $folder . '/' . $name ) ? $clear( $folder . '/' . $name ) : unlink( $folder . '/' . $name );
	}
	is_dir( $folder ) && rmdir( $folder );
};
register_shutdown_function(
	static function () use ( $log, $clear ): void {
		$clear( $log . '.cloud' );
		array_map( 'unlink', glob( $log . '.faults*' ) );
	}
);
$http   = new Free_Library_Source_HTTP( new Free_Library_Source_Egress() );
$pauses = array();
$client = static function ( string $root = '/remote.php/dav/files/keeper/', string $password = 'app password' ) use ( $port, $http, &$pauses ): Free_Library_WebDAV_Storage_Client {
	return new Free_Library_WebDAV_Storage_Client(
		'http://127.0.0.1:' . $port . $root,
		'keeper',
		$password,
		$http,
		static function ( int $seconds ) use ( &$pauses ): void {
			$pauses[] = $seconds;
		}
	);
};
$fault  = static function ( array $faults = array() ) use ( $log ): void {
	array_map( 'unlink', glob( $log . '.faults*' ) );
	file_put_contents( $log . '.faults', json_encode( $faults ) );
};
$from   = 0;
$asked  = static function () use ( $log, &$from ): array {
	$all  = explode( "\n", trim( (string) file_get_contents( $log ) ) );
	$new  = array_slice( $all, $from );
	$from = count( $all );
	return array_map( static fn( string $line ): string => (string) preg_replace( '~ /remote\.php/dav/(files|uploads)/keeper/?|carlina-[0-9a-f]{32}~', ' ', (string) strstr( $line, ' {', true ) ), $new );
};
$file   = static function ( int $size, string $seed = 'a' ): string {
	$path = tempnam( sys_get_temp_dir(), 'cl-test' );
	register_shutdown_function( static fn() => is_file( $path ) && unlink( $path ) );
	$handle = fopen( $path, 'wb' );
	for ( $written = 0, $i = 0; $written < $size; $written += strlen( $piece ), $i++ ) {
		$piece = substr( str_repeat( hash( 'sha256', $seed . $i, true ), 32768 ), 0, min( 1048576, $size - $written ) );
		fwrite( $handle, $piece );
	}
	fclose( $handle );
	return $path;
};
$disk   = $log . '.cloud/files/';
$new    = array( 'content_type' => 'application/pdf', 'if_absent' => true );
$both   = static fn( array $answer ): array => array( $answer['state'], $answer['reason'] ?? null );

// One request, and the folders above the file.
$fault();
$small = $file( 5000 );
$put   = $client()->put_file( 'Library/2026/12/ä b.pdf', $small, $new );
connector_same( array( 'ok', 5000 ), array( $put['state'], $put['size'] ), 'A small file is written.' );
connector_same( file_get_contents( $small ), file_get_contents( $disk . 'Library/2026/12/ä b.pdf' ), 'As it was.' );
connector_same( array( 'MKCOL Library/', 'MKCOL Library/2026/', 'MKCOL Library/2026/12/', 'PUT Library/2026/12/%C3%A4%20b.pdf' ), array_values( preg_grep( '/^(MKCOL|PUT)/', $asked() ) ), 'The folders are made from the top.' );
connector_same( $put['etag'], $client()->stat_file( 'Library/2026/12/ä b.pdf' )['entry']['etag'], 'With the tag that it is known by.' );
$one = $client();
$one->put_file( 'Library/2026/12/two.pdf', $small, $new );
$asked();
$one->put_file( 'Library/2026/12/three.pdf', $small, $new );
connector_same( 2, count( $asked() ), 'A folder is asked about once.' );
connector_same( array( 'exists', null ), $both( $client()->put_file( 'Library/2026/12/two.pdf', $file( 9 ), $new ) ), 'A name that is taken is left alone.' );
connector_same( 5000, filesize( $disk . 'Library/2026/12/two.pdf' ), 'With what it holds.' );
$fault( array( 'answers' => array( 'PROPFIND taken.pdf' => 404 ) ) );
file_put_contents( $disk . 'taken.pdf', 'x' );
connector_same( array( 'exists', null ), $both( $client()->put_file( 'taken.pdf', $small, $new ) ), 'Also when it is taken after the question.' );
connector_same( 'x', file_get_contents( $disk . 'taken.pdf' ), 'And that file stays.' );
$fault();
connector_same( 'ok', $client()->put_file( 'empty', $file( 0 ), $new )['state'], 'An empty file.' );
connector_same( array( 'refused', 'not_a_folder' ), $both( $client()->put_file( 'empty/x.pdf', $small ) ), 'A file is no folder.' );
connector_same( array( 'malformed', 'no_file' ), $both( $client()->put_file( 'x', '/nowhere' ) ), 'No file.' );
foreach ( array( '../x', '', 'a//b', "a\nb" ) as $path ) {
	connector_same( array( 'malformed', 'invalid_request' ), $both( $client()->put_file( $path, $small ) ), 'No such path.' );
}
connector_same( array( 'malformed', 'invalid_request' ), $both( $client()->put_file( 'x', $small, array( 'content_type' => "a\r\nb: c" ) ) ), 'No header of its own.' );

// What goes wrong, each with a word of its own.
foreach ( array(
	401 => array( 'refused', 'login' ),
	403 => array( 'refused', null ),
	413 => array( 'refused', 'too_large' ),
	423 => array( 'busy', null ),
	503 => array( 'busy', null ),
	507 => array( 'refused', 'full' ),
	500 => array( 'unreachable', 'status_500' ),
	418 => array( 'malformed', 'status_418' ),
) as $status => $expected ) {
	$fault( array( 'answers' => array( 'PUT' => $status ) ) );
	connector_same( $expected, $both( $client()->put_file( 'Library/no.pdf', $small, $new ) ), 'Status ' . $status . '.' );
}
$fault();
connector_same( 'refused', $client( '/remote.php/dav/files/keeper/', 'other' )->put_file( 'Library/no.pdf', $small, $new )['state'], 'A wrong password.' );
connector_assert( ! file_exists( $disk . 'Library/no.pdf' ), 'Nothing came of these.' );

// In parts.
$large = $file( 2 * Free_Library_WebDAV_Storage_Client::PART_BYTES + 12345, 'b' );
$asked();
$put = $client()->put_file( 'Library/2027/large.djvu', $large, $new );
connector_same( array( 'ok', filesize( $large ) ), array( $put['state'], $put['size'] ), 'A large file is written.' );
connector_same( md5_file( $large ), md5_file( $disk . 'Library/2027/large.djvu' ), 'As it was.' );
connector_same( array( 'PUT  /00001', 'PUT  /00002', 'PUT  /00003', 'MOVE  /.file' ), array_values( preg_grep( '/^(PUT|MOVE)/', $asked() ) ), 'In three parts that are put together.' );
connector_same( array(), array_diff( scandir( $log . '.cloud/uploads' ), array( '.', '..' ) ), 'No part is left.' );
connector_same( array( 'exists', null ), $both( $client()->put_file( 'Library/2027/large.djvu', $large, $new ) ), 'It is not written twice.' );
$fault( array( 'answers' => array( 'PUT 00002' => array( 503, 2 ) ) ) );
$pauses = array();
connector_same( 'ok', $client()->put_file( 'again.djvu', $large, $new )['state'], 'A part that was refused twice is taken the third time.' );
connector_same( 2, count( $pauses ), 'After two pauses.' );
$fault( array( 'answers' => array( 'PUT 00002' => 503 ) ) );
connector_same( array( 'busy', null ), $both( $client()->put_file( 'never.djvu', $large, $new ) ), 'And given up after that.' );
$fault( array( 'answers' => array( 'PUT 00003' => 507 ) ) );
connector_same( array( 'refused', 'full' ), $both( $client()->put_file( 'never.djvu', $large, $new ) ), 'No room for the last part.' );
$fault( array( 'appears' => true ) );
connector_same( array( 'exists', null ), $both( $client()->put_file( 'first.djvu', $large, $new ) ), 'Somebody else was faster.' );
connector_same( 'somebody else', file_get_contents( $disk . 'first.djvu' ), 'Theirs stays.' );
connector_assert( ! file_exists( $disk . 'never.djvu' ), 'No file came of the others.' );
connector_same( array(), array_diff( scandir( $log . '.cloud/uploads' ), array( '.', '..' ) ), 'And no part is left of any.' );
$fault( array( 'late' => true ) );
connector_same( array( 'ok', filesize( $large ) ), array_slice( array_values( $client()->put_file( 'late.djvu', $large, $new ) ), 0, 2 ), 'The file is there although the answer came too late.' );
$fault( array( 'answers' => array( 'MOVE' => 504 ) ) );
connector_same( array( 'unreachable', 'status_504' ), $both( $client()->put_file( 'never.djvu', $large, $new ) ), 'Or it is not, and then this is said.' );
$fault( array( 'answers' => array( 'MKCOL' => 501 ) ) );
$asked();
connector_same( 'ok', $client()->put_file( 'old.djvu', $large, $new )['state'], 'A Nextcloud without parts gets it whole.' );
$fault();
connector_same( 'ok', $client( '/plain/' )->put_file( 'plain.djvu', $large, $new )['state'], 'And so does another server.' );
connector_same( 0, count( preg_grep( '/^MOVE/', $asked() ) ), 'Without parts.' );
connector_same( md5_file( $large ), md5_file( $disk . 'plain.djvu' ), 'As it was.' );

// Reading and strangers.
$read = '';
connector_same( 'ok', $client()->read_range( 'plain.djvu', 100, 50, null, static function ( string $piece ) use ( &$read ): void { $read .= $piece; } )['state'], 'A part is read.' );
connector_same( file_get_contents( $large, false, null, 100, 50 ), $read, 'The right one.' );
connector_same( false, $client()->open_to_strangers( 'plain.djvu' ), 'A stranger gets nothing.' );
foreach ( array( 200 => true, 302 => false, 404 => null, 500 => null ) as $status => $expected ) {
	$fault( array( 'strangers' => $status ) );
	connector_same( $expected, $client()->open_to_strangers( 'plain.djvu' ), 'A stranger is told ' . $status . '.' );
}

// Deleting.
$fault();
connector_same( array( 'state' => 'ok' ), $client()->delete_file( 'plain.djvu' ), 'A file is deleted.' );
connector_same( array( 'state' => 'ok' ), $client()->delete_file( 'plain.djvu' ), 'One that is gone counts as deleted.' );
$fault( array( 'answers' => array( 'DELETE' => 423 ) ) );
connector_same( 'busy', $client()->delete_file( 'old.djvu' )['state'], 'A locked one is not.' );
$fault();
mkdir( $disk . 'now-a-folder.pdf' );
file_put_contents( $disk . 'now-a-folder.pdf/diary.txt', 'Mine.' );
connector_same( 'unreadable', $client()->delete_file( 'now-a-folder.pdf' )['state'], 'A folder that somebody put there is not a file of ours.' );
connector_same( 'Mine.', file_get_contents( $disk . 'now-a-folder.pdf/diary.txt' ), 'And keeps what lies in it.' );

// Listing: all files once, however small the pages, and whatever is made or taken away in between.
$fault();
$clear( $log . '.cloud' );
mkdir( $disk, 0777, true );
$paths = array();
for ( $year = 2020; $year < 2026; $year++ ) {
	for ( $month = 1; $month <= 12; $month++ ) {
		$folder = sprintf( 'Library/%d/%02d', $year, $month );
		mkdir( $disk . $folder, 0777, true );
		file_put_contents( $disk . $folder . '/a.pdf', 'x' );
		$paths[] = $folder . '/a.pdf';
	}
	file_put_contents( $disk . 'Library/' . $year . '/z.pdf', 'xx' );
	$paths[] = 'Library/' . $year . '/z.pdf';
}
file_put_contents( $disk . 'elsewhere.pdf', 'not of the Library' );
file_put_contents( $disk . 'Library/2020/odd\\name.pdf', 'x' );
sort( $paths );
$found = array();
$pages = 0;
$next  = null;
$odd   = 0;
do {
	$page = $client()->list_page( 'Library', static function ( array $entry ) use ( &$found ): void { $found[] = $entry['path']; }, $next );
	connector_same( 'ok', $page['state'], 'A page.' );
	++$pages;
	$odd += $page['odd'];
	$next = $page['next'];
	if ( 1 === $pages ) {
		$clear( $disk . $next['after'] ); // Read already.
		$clear( $disk . 'Library/2024' );
		mkdir( $disk . 'Library/2026' );
		file_put_contents( $disk . 'Library/2026/new.pdf', 'x' );
	}
} while ( null !== $next );
sort( $found );
$expected   = array_values( array_filter( $paths, static fn( string $path ): bool => ! str_starts_with( $path, 'Library/2024/' ) ) );
$expected[] = 'Library/2026/new.pdf';
connector_same( $expected, $found, 'Every file is passed once.' );
connector_assert( $pages > 2, 'In pages.' );
connector_same( 1, $odd, 'A name that no reference can hold is counted.' );
connector_same( array( 'state' => 'ok', 'entries' => 0, 'odd' => 0, 'next' => null ), $client()->list_page( 'Library/2026', static function (): void {}, array( 'after' => 'Library/2026' ) ), 'After the last folder comes nothing.' );
connector_same( 'not_found', $client()->list_page( 'gone', static function (): void {} )['state'], 'A folder that is not there.' );
$fault( array( 'answers' => array( 'PROPFIND 07' => 503 ) ) );
$passed = 0;
connector_same( 'busy', $client()->list_page( 'Library', static function () use ( &$passed ): void { ++$passed; } )['state'], 'A page that fails on the way.' );
connector_same( 0, $passed, 'Passes nothing.' );

echo "WebDAV storage client contract passed.\n";

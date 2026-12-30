<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Standalone contract with its own small doubles.
/**
 * Files of the Library that lie in a bucket (ADR-0200): where uploads go, reading
 * them, the look, deleting, the settings, and a bucket that cannot be reached.
 *
 * The classes under test are real: the bucket is the signed test server over
 * HTTP, and the records are SQL against SQLite in memory.
 *
 * @package FreeLibraryTests
 */

declare( strict_types=1 );

define( 'CARLINA_LIBRARY_ALLOWED_HOSTS', array( '127.0.0.1' ) );
define( 'CARLINA_LIBRARY_SECRETS_KEY', base64_encode( str_repeat( 'k', 32 ) ) );
define( 'ARRAY_N', 'ARRAY_N' );
function sanitize_file_name( $name ) { return str_replace( ' ', '-', trim( (string) $name ) ); }
function sanitize_key( $key ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) ); }
function get_temp_dir() { return sys_get_temp_dir() . '/'; }
function wp_json_encode( $value ) { return json_encode( $value ); }
function delete_option( $name ) {
	unset( $GLOBALS['options'][ $name ] );
	return true;
}
function free_library_should_encrypt() { return false; }
// Decryption is tested elsewhere; here it hands back what it is given.
function free_library_decrypt( $bytes ) { return $bytes; }
function wp_mkdir_p( $dir ) { return is_dir( $dir ) || mkdir( $dir, 0700, true ); }
function wp_unique_filename( $dir, $name ) { return $name; }
function size_format( $bytes ) { return $bytes . ' B'; }
function _n( $one, $many, $number ) { return 1 === $number ? $one : $many; }

require __DIR__ . '/fixtures/source-connector-bootstrap.php';
require __DIR__ . '/fixtures/stored-files-harness.php';

foreach ( array(
	'free_library_private_media_root',
	'free_library_document_root',
) as $hook ) {
	add_filter( $hook, static fn( $value ) => filtered( $hook, $value ) );
}
require_once $root . 'core/class-free-library-source-http.php';
require_once $root . 'core/class-free-library-local-mount-allowlist.php';
require_once $root . 'services/class-free-library-bucket-storage.php';
require_once $root . 'services/class-free-library-stored-file.php';
require_once $root . 'services/class-free-library-file-store.php';
require_once $root . 'services/class-free-library-upload-storage.php';
require_once $root . 'core/class-free-library-document-fingerprints.php';
require_once $root . 'services/class-free-library-catalogue-export-service.php';

list( $port, $log ) = connector_server( 's3-test-server.php' );
register_shutdown_function(
	static function () use ( $log ): void {
		array_map( 'unlink', glob( $log . '.store/*' ) );
		is_dir( $log . '.store' ) && rmdir( $log . '.store' );
		is_file( $log . '.faults' ) && unlink( $log . '.faults' );
	}
);
$fault    = static function ( array $faults = array() ) use ( $log ): void {
	file_put_contents( $log . '.faults', json_encode( $faults ) );
};
$down     = array( 'fail' => array( 'method' => 'HEAD', 'status' => 403, 'code' => 'AccessDenied' ) );
$secret   = 'test+secret/key';
$given    = array(
	'address'    => 'http://127.0.0.1:' . $port,
	'region'     => 'eu-test-1',
	'bucket'     => 'store',
	'folder'     => 'books',
	'access_key' => 'AKIDTEST',
);
$upload   = static function ( string $content ): string {
	$path = $GLOBALS['dir'] . '/upload-' . bin2hex( random_bytes( 4 ) );
	file_put_contents( $path, $content );
	return $path;
};
$pdf      = '%PDF-1.4' . "\n" . str_repeat( 'A page about rivers. ', 9000 ) . "\n%%EOF\n";
$keys     = static function () use ( $log ): array {
	$names = array_map( 'file_get_contents', glob( $log . '.store/store-*.key' ) );
	sort( $names );
	return $names;
};
$said     = array();
$version  = static fn( string $reference, int $encrypted = 0 ): object => (object) array(
	'id'           => 30,
	'source_type'  => 'local_file',
	'source_value' => $reference,
	'is_encrypted' => $encrypted,
);
$all      = static function ( $file ): string {
	check( ! is_wp_error( $file ), 'The file opens.' );
	check( null === $file->ready( 0, $file->size() ), 'And is ready.' );
	$bytes = '';
	while ( '' !== ( $piece = $file->piece() ) ) {
		$bytes .= $piece;
	}
	$file->close();
	return $bytes;
};
$code     = static fn( $result ): string => is_wp_error( $result ) ? $result->get_error_code() . ' ' . $result->get_error_data()['status'] : 'no error';

$drive = library();
$pdo   = $GLOBALS['wpdb']->pdo;
// What the search before a deletion expects of a database.
$pdo->exec( 'ALTER TABLE wp_free_library_items ADD content_revision INTEGER DEFAULT 1' );
$pdo->exec( 'CREATE TABLE wp_options (option_id INTEGER PRIMARY KEY, option_name VARCHAR(191), option_value LONGTEXT)' );
$pdo->exec( 'CREATE TABLE wp_posts (ID INTEGER PRIMARY KEY, post_content LONGTEXT)' );

// ------------------------------------------------------------ Where uploads go.

// No source reads the bucket. That one may is tested in nextcloud-storage.test.php.
$no_source = new class() {
	public function source_at( string $type, array $configuration ): array { return array( 'state' => 'ok', 'label' => null ); }
};
$storage = new Free_Library_Upload_Storage( array( 'drive' => $drive, 'sources' => $no_source ) );
$view    = $storage->view();
same( array( 'destination', 'choices', 'bucket', 'nextcloud', 'connect' ), array_keys( $view ), 'What the screen reads.' );
same( array( 'server', null, array( 'ready' => true, 'reason' => null ) ), array( $view['destination'], $view['bucket'], $view['connect'] ), 'No bucket yet.' );
same( array( 'server', 'google_drive', 'bucket', 'nextcloud' ), array_column( $view['choices'], 'id' ), 'Four places.' );
same( array( true, true, false, false ), array_column( $view['choices'], 'usable' ), 'A bucket that is not set cannot be chosen.' );
same( 'bucket_not_set', $storage->choose( 'bucket' )->get_error_code(), 'Nor saved.' );
same( 'server', ( new Free_Library_File_Store( $drive ) )->destination(), 'As before.' );
$GLOBALS['options']['free_library_gdrive_only_uploads'] = '1';
same( 'google_drive', ( new Free_Library_File_Store( $drive ) )->destination(), 'The old switch decides while nothing is chosen.' );
same( true, $storage->choose( 'server' ), 'Chosen.' );
same( array( 'server', '0' ), array( ( new Free_Library_File_Store( $drive ) )->destination(), $GLOBALS['options']['free_library_gdrive_only_uploads'] ), 'The switch follows.' );
$storage->choose( 'google_drive' );
same( '1', $GLOBALS['options']['free_library_gdrive_only_uploads'], 'And for Drive.' );
$GLOBALS['stuck'] = true;
same( 'storage_not_saved', $storage->choose( 'server' )->get_error_code(), 'A choice that was not written is not said to be.' );
$GLOBALS['stuck'] = false;
$drive->connected = false;
same( 'server', ( new Free_Library_File_Store( $drive ) )->destination(), 'Drive that is not connected: the server.' );
same( 'storage_drive_not_connected', $storage->choose( 'google_drive' )->get_error_code(), 'Nor chosen.' );
$drive->connected = true;

$refused = $storage->connect( array( 'bucket' => 'public-store' ) + $given, $secret );
same( 'bucket_public', $refused->get_error_code(), 'A public bucket is refused.' );
$said[] = $refused->get_error_message();
same( true, $storage->connect( array( 'region' => '' ) + $given, $secret ), 'Connected, the region found out.' );
$view = $storage->view();
same( array( 'address', 'region', 'bucket', 'folder', 'access_key', 'files', 'bytes' ), array_keys( $view['bucket'] ), 'What is told of the bucket.' );
same( array( 'eu-test-1', 0, 0 ), array( $view['bucket']['region'], $view['bucket']['files'], $view['bucket']['bytes'] ), 'Empty.' );
check( ! str_contains( json_encode( $view ) . json_encode( $said ), $secret ), 'No answer holds the secret.' );
same( true, $storage->choose( 'bucket' ), 'Chosen.' );

$store  = new Free_Library_File_Store( $drive );
$stored = $store->put( $upload( $pdf ), 'On rivers.pdf', 'application/pdf', false );
$month  = date( 'Y/m' ); // phpcs:ignore WordPress.DateTime.RestrictedFunctions.date_date
same(
	array(
		'source_type'  => 'local_file',
		'source_value' => "bucket://{$month}/On-rivers.pdf",
		'is_encrypted' => false,
		'name'         => 'On rivers.pdf',
		'size'         => strlen( $pdf ),
	),
	$stored,
	'Stored in the bucket, whatever the item is to be.'
);
$second = $store->put( $upload( 'other text' ), 'On rivers.pdf', 'text/plain', true );
same( 'unsupported_file_type', ( $store->put( $upload( 'other text' ), 'run.php', 'text/plain', true ) )->get_error_code(), 'The same names are refused as on the server.' );
$second = $store->put( $upload( $pdf . 'x' ), 'On rivers.pdf', 'application/pdf', true );
check( $second['source_value'] !== $stored['source_value'], 'Nothing is written over.' );
same( $pdf, ( new Free_Library_Bucket_Storage() )->read( $stored['source_value'], 0, strlen( $pdf ) + 10 ), 'The first file is as it was.' );
check( $store->discard( $second ), 'An upload that is not kept is deleted.' );
$subtitle = $store->put( $upload( "WEBVTT\n\n00:00.000 --> 00:01.000\nHi\n" ), 'talk.vtt', 'text/vtt', false );
check( str_starts_with( $subtitle['source_value'], 'protected-local://' ), 'Subtitles stay on the server, private.' );
same( array( "books/{$month}/On-rivers.pdf" ), $keys(), 'One object.' );
version( 30, 1, 'local_file', $stored['source_value'] );

// ------------------------------------------------------------ Private as a protected file is.

$reference = $stored['source_value'];
$local     = new Free_Library_Local_Storage( false );
check( Free_Library_Local_Storage::is_protected_reference( $reference ), 'Private.' );
same( array( '', '', '' ), array( $local->get_path( $reference ), $local->get_readable_path( $reference ), $local->get_writable_path( $reference ) instanceof WP_Error ? '' : $local->get_writable_path( $reference ) ), 'No place on this disk.' );
check( is_wp_error( $local->delete_file( $reference ) ), 'Deleting it as a file here does not pass for done.' );
$export = new ReflectionMethod( Free_Library_Catalogue_Export_Service::class, 'media_public_projection' );
same( array( false, null, null ), $export->invoke( ( new ReflectionClass( Free_Library_Catalogue_Export_Service::class ) )->newInstanceWithoutConstructor(), 'local', $reference ), 'The catalogue export publishes no address of it.' );

// ------------------------------------------------------------ Reading it: reader, downloads and reading apps.

foreach ( array( false, true ) as $reader ) {
	$opened = ( new Free_Library_Stored_File( $reader ) );
	same( null, $opened->unreachable( $version( $reference ) ), 'Found out by reading.' );
	same( $pdf, $all( $opened->open( $version( $reference ) ) ), 'Read whole.' );
}
$file = ( new Free_Library_Stored_File() )->open( $version( $reference ) );
check( null === $file->ready( 5, 7 ), 'A range.' );
same( substr( $pdf, 5, 7 ), $file->piece(), 'Those bytes.' );
$file->close();
same( $pdf, ( new Free_Library_Stored_File() )->contents( $version( $reference ), 1 << 20 ), 'All of it for decrypting.' );
same( 'download_buffer_limit 413', $code( ( new Free_Library_Stored_File() )->contents( $version( $reference ), 100 ) ), 'Too large for memory.' );

require_once $root . 'rest-api/class-free-library-rest-reader-controller.php';
$reader = ( new ReflectionClass( Free_Library_REST_Reader_Controller::class ) )->newInstanceWithoutConstructor();
$sized  = new ReflectionMethod( $reader, 'reader_file_size' );
same( strlen( $pdf ), $sized->invoke( $reader, $version( $reference ) ), 'The reader is told the size, as of a protected file.' );

public_file( 'items/1_book/same.pdf', 0 );
file_put_contents( $GLOBALS['dir'] . '/wp/uploads/free-library/items/1_book/same.pdf', $pdf );
$sampled = new ReflectionMethod( Free_Library_Document_Fingerprints::class, 'of_version' );
$sampler = static fn( string $key ): string => $sampled->invoke( null, $version( $key ) );
$sample  = $sampler( 'free-library/items/1_book/same.pdf' );
check( '' !== $sample, 'A sample of the file on the server.' );
same( $sample, $sampler( $reference ), 'The same from the bucket.' );
unlink( $GLOBALS['dir'] . '/wp/uploads/free-library/items/1_book/same.pdf' );

// ------------------------------------------------------------ The look.

$orphan = $store->put( $upload( 'left behind' ), 'left.txt', 'text/plain', true )['source_value'];
$record = static function ( string $key ): array {
	$found = select( 'SELECT * FROM wp_free_library_stored_files WHERE file_key = ' . $GLOBALS['wpdb']->pdo->quote( $key ) );
	return $found ? $found[0] : array();
};
$fault( array( 'page_size' => 1 ) );
look( $drive );
$fault();
$row = $record( $reference );
same( array( 'bucket', 'present', 'used', 'private', (string) strlen( $pdf ) ), array( $row['storage'], $row['state'], $row['standing'], $row['visibility'], $row['size_bytes'] ), 'Listed page by page and used.' );
same( 'unused', $record( $orphan )['standing'], 'The other is used by nothing.' );
$view = $storage->view();
same( array( 2, strlen( $pdf ) + 11 ), array( $view['bucket']['files'], $view['bucket']['bytes'] ), 'Counted.' );
$refused = $storage->disconnect();
same( array( 'bucket_in_use', 2 ), array( $refused->get_error_code(), $refused->get_error_data()['files'] ), 'Not disconnected while files lie there.' );
same( 'bucket_in_use', $storage->connect( array( 'folder' => 'other' ) + $given, $secret )->get_error_code(), 'Nor moved.' );

// ------------------------------------------------------------ A bucket that cannot be reached.

$fault( $down );
same( 'library_file_unavailable 503', $code( ( new Free_Library_Stored_File() )->open( $version( $reference ) ) ), 'Not to be had at the moment.' );
same( 'library_file_unavailable 503', $code( ( new Free_Library_Stored_File( true ) )->contents( $version( $reference ), 1 << 20 ) ), 'Nor for decrypting.' );
same( '', $sampler( $reference ), 'No sample.' );
same( null, $sized->invoke( $reader, $version( $reference ) ), 'No size for the reader.' );
look( $drive );
same( 'present', $record( $reference )['state'], 'Listed, so still there.' );
$fault( array( 'fail' => array( 'method' => 'GET', 'status' => 403, 'code' => 'AccessDenied' ) ) );
$before = $GLOBALS['options']['free_library_bucket_storage'];
// A listing that fails says nothing about any file.
$GLOBALS['options']['free_library_bucket_storage']['bucket'] = 'no-such';
look( $drive );
same( array( 'present', 'present' ), array( $record( $reference )['state'], $record( $orphan )['state'] ), 'Nothing is called missing.' );
check( in_array( 'bucket bucket_failed', problems(), true ), 'And the look says why.' );
$GLOBALS['options']['free_library_bucket_storage'] = $before;
$fault( $down );

$asked = ( new Free_Library_Stored_Files() )->delete( array( (int) $record( $orphan )['id'] ), 1 );
same( 1, $asked['accepted'], 'Asked to be deleted.' );
( new Free_Library_Stored_Files_Deletion( $drive ) )->pass();
same( array( 'present', 'bucket_unavailable' ), array( $record( $orphan )['state'], $record( $orphan )['reason'] ), 'Kept, and not recorded as gone.' );
check( in_array( 'books/' . substr( $orphan, 9 ), $keys(), true ), 'The object is there.' );
$fault();

// ------------------------------------------------------------ Deleting, and what is missing.

same( 0, ( new Free_Library_Stored_Files() )->delete( array( (int) $record( $reference )['id'] ), 1 )['accepted'], 'A used file stays.' );
look( $drive );
// A name of it anywhere in the database keeps a file, as it does one on the server.
$pdo->exec( 'INSERT INTO wp_posts (ID, post_content) VALUES (1, ' . $pdo->quote( "See {$orphan} for more." ) . ')' );
( new Free_Library_Stored_Files() )->delete( array( (int) $record( $orphan )['id'] ), 1 );
( new Free_Library_Stored_Files_Deletion( $drive ) )->pass();
same( array( 'present', 'named_elsewhere' ), array( $record( $orphan )['state'], $record( $orphan )['reason'] ), 'Named in a post, so kept.' );
$pdo->exec( 'DELETE FROM wp_posts' );
look( $drive );
// Nor is a file deleted that cannot be told from one stored after the look.
$pdo->exec( 'UPDATE wp_free_library_stored_files SET modified_at = NULL WHERE id = ' . (int) $record( $orphan )['id'] );
( new Free_Library_Stored_Files() )->delete( array( (int) $record( $orphan )['id'] ), 1 );
( new Free_Library_Stored_Files_Deletion( $drive ) )->pass();
same( array( 'present', 'bucket_changed' ), array( $record( $orphan )['state'], $record( $orphan )['reason'] ), 'Its time of change is not known, so kept.' );
// Taken into use between the search and the claim, by an address with its name in escapes.
look( $drive );
( new Free_Library_Stored_Files() )->delete( array( (int) $record( $orphan )['id'] ), 1 );
$name    = basename( $orphan );
$escaped = str_replace( $name, preg_replace_callback( '/[A-Za-z0-9]/', static fn( array $letter ): string => '&#x' . bin2hex( $letter[0] ) . ';', $name ), $orphan );
$used    = new ReflectionMethod( Free_Library_Stored_Files_Deletion::class, 'used' );
$columns = array( 'items' => array( 'description' ) );
$claim   = new Free_Library_Stored_Files_Deletion( $drive );
same( false, $used->invoke( $claim, $record( $orphan ), $columns ), 'Not in use.' );
$pdo->exec( 'INSERT INTO wp_free_library_items (id, title, description) VALUES (77, ' . $pdo->quote( 'Rivers' ) . ', ' . $pdo->quote( "<p>{$escaped}</p>" ) . ')' );
same( true, $used->invoke( $claim, $record( $orphan ), $columns ), 'The claim sees it as well as the search does.' );
( new Free_Library_Stored_Files_Deletion( $drive ) )->pass();
same( 'present', $record( $orphan )['state'], 'Named in escapes, so kept.' );
$pdo->exec( 'DELETE FROM wp_free_library_items WHERE id = 77' );
look( $drive );
same( 1, ( new Free_Library_Stored_Files() )->delete( array( (int) $record( $orphan )['id'] ), 1 )['accepted'], 'Asked again.' );
( new Free_Library_Stored_Files_Deletion( $drive ) )->pass();
same( 'gone', $record( $orphan )['state'], 'Deleted.' );
same( array( "books/{$month}/On-rivers.pdf" ), $keys(), 'From the bucket.' );

( new Free_Library_Bucket_Storage() )->delete( $reference );
look( $drive );
same( 'missing', $record( $reference )['state'], 'Missing after a whole listing.' );
same( 'library_file_missing 404', $code( ( new Free_Library_Stored_File() )->open( $version( $reference ) ) ), 'And a reader is told so.' );

// ------------------------------------------------------------ A place that cannot be used.

$sealed = $GLOBALS['options']['free_library_bucket_storage'];
unset( $GLOBALS['options']['free_library_bucket_storage'] );
same( 'server', ( new Free_Library_File_Store( $drive ) )->destination(), 'Falls back to the server.' );
same( 'bucket', ( new Free_Library_Stored_Files() )->summary()['upload_fallback'], 'And the summary says so.' );
$GLOBALS['options']['free_library_bucket_storage'] = $sealed;
check( ! isset( ( new Free_Library_Stored_Files() )->summary()['upload_fallback'] ), 'Not otherwise.' );

$GLOBALS['wpdb']->pdo->exec( "DELETE FROM wp_free_library_item_versions WHERE source_value LIKE 'bucket://%'" );
version( 90, 0, 'local_file', $orphan, 'pending_delete' );
same( true, $storage->disconnect(), 'Disconnected once nothing lies there.' );
look( $drive );
same( array( 'gone', array() ), array( $record( $orphan )['state'], preg_grep( '/^bucket /', problems() ) ), 'A removed version that names a deleted file does not make a look ask for the bucket.' );
same( array(), $record( $reference ), 'What was missing is forgotten once nothing names it.' );
version( 91, 1, 'local_file', $reference );
look( $drive );
check( in_array( 'bucket bucket_failed', problems(), true ), 'An item that names a file in a bucket that is not there is told.' );
same( '', Free_Library_File_Store::chosen(), 'And no longer chosen.' );

$logged = is_file( $GLOBALS['dir'] . '/errors.log' ) ? (string) file_get_contents( $GLOBALS['dir'] . '/errors.log' ) : '';
check( ! str_contains( $logged, $secret ) && ! str_contains( $logged, (string) $port ), 'No log names the bucket or the key.' );

echo "Bucket files: {$assertions} assertions passed.\n";

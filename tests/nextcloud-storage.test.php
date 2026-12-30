<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Standalone contract with its own small doubles.
/**
 * Files of the Library in a folder of a Nextcloud (ADR-0230): connecting it, what is tried before it is kept, where
 * uploads go, reading and deleting, a new password, and letting it go.
 *
 * The classes under test are real: the Nextcloud is a small server that takes files over HTTP.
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
function free_library_decrypt( $bytes ) { return $bytes; }
function wp_mkdir_p( $dir ) { return is_dir( $dir ) || mkdir( $dir, 0700, true ); }
function wp_unique_filename( $dir, $name ) { return $name; }
function size_format( $bytes ) { return $bytes . ' B'; }
function _n( $one, $many, $number ) { return 1 === $number ? $one : $many; }

require __DIR__ . '/fixtures/source-connector-bootstrap.php';
require __DIR__ . '/fixtures/stored-files-harness.php';

foreach ( array( 'free_library_private_media_root', 'free_library_document_root' ) as $hook ) {
	add_filter( $hook, static fn( $value ) => filtered( $hook, $value ) );
}
require_once $root . 'core/class-free-library-source-http.php';
require_once $root . 'core/class-free-library-local-mount-allowlist.php';
require_once $root . 'services/class-free-library-bucket-storage.php';
require_once $root . 'services/class-free-library-stored-file.php';
require_once $root . 'services/class-free-library-file-store.php';
require_once $root . 'services/class-free-library-upload-storage.php';
require_once $root . 'services/class-free-library-source-connections.php';

/** Holds connections as the sources do, and writes down which passwords are withdrawn. */
final class Test_Connections {
	public array $held    = array();
	public array $revoked = array();
	public bool $confirms = true;
	public function readiness(): array { return array( 'ready' => true, 'reason' => null ); }
	public function account( int $user, string $id ): array {
		return isset( $this->held[ $user . ':' . $id ] ) ? array( 'state' => 'ok', 'account' => $this->held[ $user . ':' . $id ] ) : array( 'state' => 'error', 'code' => 'connection_expired' );
	}
	public function take( int $user, string $id ): array {
		$account = $this->account( $user, $id );
		unset( $this->held[ $user . ':' . $id ] );
		return $account;
	}
	public function give_back( int $user, string $id, array $account ): void {
		$this->held[ $user . ':' . $id ] = $account;
	}
	public function revoke( string $root, string $login, string $password ): bool {
		$this->revoked[] = $password;
		return $this->confirms;
	}
}

/** Says which source reads a folder. */
final class Test_Sources {
	public ?string $label = null;
	public ?string $later = null;
	public array $asked   = array();
	public function source_at( string $type, array $configuration ): array {
		$this->asked[] = array( $type, $configuration );
		if ( null !== $this->later && 0 === count( $this->asked ) % 2 ) {
			return array( 'state' => 'ok', 'label' => $this->later );
		}
		return array( 'state' => 'ok', 'label' => $this->label );
	}
}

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
$fault  = static function ( array $faults = array() ) use ( $log ): void {
	array_map( 'unlink', glob( $log . '.faults*' ) );
	file_put_contents( $log . '.faults', json_encode( $faults ) );
};
$disk   = $log . '.cloud/files/';
$inside = static function ( string $folder ) use ( $disk ): array {
	$found = array();
	if ( is_dir( $disk . $folder ) ) {
		foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $disk . $folder, FilesystemIterator::SKIP_DOTS ) ) as $file ) {
			$found[] = substr( $file->getPathname(), strlen( $disk ) );
		}
	}
	sort( $found );
	return $found;
};
$upload = static function ( string $content ): string {
	$path = $GLOBALS['dir'] . '/upload-' . bin2hex( random_bytes( 4 ) );
	file_put_contents( $path, $content );
	return $path;
};
$pdf         = '%PDF-1.4' . "\n" . str_repeat( 'A page about rivers. ', 9000 ) . "\n%%EOF\n";
$account     = array(
	'root'     => 'http://127.0.0.1:' . $port . '/remote.php/dav/files/keeper/',
	'login'    => 'keeper',
	'password' => 'app password',
	'service'  => 'nextcloud',
);
$connections = new Test_Connections();
$sources     = new Test_Sources();
$drive       = library();
$pdo         = $GLOBALS['wpdb']->pdo;
$pdo->exec( 'ALTER TABLE wp_free_library_items ADD content_revision INTEGER DEFAULT 1' );
$pdo->exec( 'CREATE TABLE wp_options (option_id INTEGER PRIMARY KEY, option_name VARCHAR(191), option_value LONGTEXT)' );
$pdo->exec( 'CREATE TABLE wp_posts (ID INTEGER PRIMARY KEY, post_content LONGTEXT)' );
$storage = new Free_Library_Upload_Storage(
	array(
		'drive'       => $drive,
		'connections' => $connections,
		'sources'     => $sources,
	)
);
$bucket  = static fn(): Free_Library_Bucket_Storage => new Free_Library_Bucket_Storage();
$hold    = static function ( array $change = array() ) use ( $connections, $account ): string {
	$id                               = bin2hex( random_bytes( 16 ) );
	$connections->held[ '1:' . $id ] = $change + $account;
	return $id;
};

// ------------------------------------------------------------ What is tried before it is kept.

$fault();
same( 'bucket_not_set', $storage->choose( 'nextcloud' )->get_error_code(), 'None is connected.' );
same( 'connection_expired', $storage->connect_nextcloud( 1, str_repeat( 'a', 32 ), '' )->get_error_code(), 'No such connection.' );
same( 'connection_expired', $storage->connect_nextcloud( 2, $hold(), '' )->get_error_code(), 'Nor one of somebody else.' );
same( 'connection_not_nextcloud', $storage->connect_nextcloud( 1, $hold( array( 'service' => 's3', 'root' => null ) ), '' )->get_error_code(), 'A bucket of the sources is none.' );
same( 'bucket_folder_invalid', $storage->connect_nextcloud( 1, $hold(), null )->get_error_code(), 'A new password needs a place that is set.' );
foreach ( array(
	'bucket_login'         => array( array( 'answers' => array( 'PROPFIND' => 401 ) ), 'login' ),
	'bucket_full'          => array( array( 'answers' => array( 'PUT' => 507 ) ), 'room' ),
	'bucket_too_large'     => array( array( 'answers' => array( 'PUT' => 413 ) ), 'size' ),
	'bucket_write_failed'  => array( array( 'answers' => array( 'PUT' => 403 ) ), 'write' ),
	'bucket_read_failed'   => array( array( 'short' => true ), 'read back' ),
	'bucket_delete_failed' => array( array( 'answers' => array( 'DELETE' => 403 ) ), 'delete' ),
	'bucket_public'        => array( array( 'strangers' => 200 ), 'anyone' ),
	'bucket_busy'          => array( array( 'answers' => array( 'PUT' => 503 ) ), 'busy' ),
) as $expected => list( $faults, $word ) ) {
	$fault( $faults );
	$id      = $hold();
	$refused = $storage->connect_nextcloud( 1, $id, 'Books' );
	same( $expected, $refused->get_error_code(), 'Refused: ' . $expected . '.' );
	check( str_contains( $refused->get_error_message(), $word ) && ! str_contains( $refused->get_error_message(), 'bucket' ), 'In words for a Nextcloud: ' . $expected . '.' );
	check( isset( $connections->held[ '1:' . $id ] ), 'The connection can be used again.' );
	same( null, $bucket()->public_settings(), 'And nothing is kept.' );
}
$fault();
foreach ( $inside( '' ) as $left ) {
	unlink( $disk . $left ); // What could not be deleted.
}

$sources->label = 'My books';
same( 'bucket_in_source', $storage->connect_nextcloud( 1, $hold(), 'Books' )->get_error_code(), 'A source would find the files a second time.' );
same(
	array( 'webdav', array( 'root' => $account['root'], 'login' => 'keeper', 'service' => 'nextcloud', 'folder' => 'Books/Carlina Library' ) ),
	end( $sources->asked ),
	'It is asked for the folder that the Library makes.'
);
$sources->label = null;
$sources->asked = array();
$sources->later = 'My books';
same( 'bucket_in_source', $storage->connect_nextcloud( 1, $hold(), 'Books' )->get_error_code(), 'Nor when the source was made while the folder was tried.' );
$sources->later = null;

// ------------------------------------------------------------ Connected.

file_put_contents( $disk . 'Books/holiday.pdf', 'Nobody asked the Library to look at this.' );
$id = $hold();
same( true, $storage->connect_nextcloud( 1, $id, 'Books' ), 'Connected.' );
same( array( 'Books/holiday.pdf' ), $inside( '' ), 'Of the trial nothing is left, and what was there stays.' );
check( ! isset( $connections->held[ '1:' . $id ] ), 'The connection is used up, so that giving it up withdraws nothing.' );
$view = $storage->view();
same( array( null, array( 'service' => 'nextcloud', 'address' => $account['root'], 'login' => 'keeper', 'folder' => 'Books/Carlina Library', 'files' => 0, 'bytes' => 0 ) ), array( $view['bucket'], $view['nextcloud'] ), 'What is told of it.' );
check( ! str_contains( json_encode( $view ) . json_encode( $GLOBALS['options'] ), 'app password' ), 'The password is neither told nor stored in clear.' );
same( array( true, true, false, true ), array_column( $view['choices'], 'usable' ), 'It can be chosen, and a bucket cannot beside it.' );
check( str_contains( $view['choices'][2]['why_not'], 'a Nextcloud is connected' ), 'Which is said.' );
same( 'bucket_not_set', $storage->choose( 'bucket' )->get_error_code(), 'A bucket is not what is set.' );
same( true, $storage->choose( 'nextcloud' ), 'Chosen.' );
same( 'nextcloud', $storage->view()['destination'], 'New files go there.' );
same( 'bucket', $GLOBALS['options']['free_library_upload_storage'], 'As the place elsewhere.' );

// ------------------------------------------------------------ A file from beginning to end.

$store  = new Free_Library_File_Store( $drive );
$stored = $store->put( $upload( $pdf ), 'On rivers.pdf', 'application/pdf', false );
$month  = date( 'Y/m' ); // phpcs:ignore WordPress.DateTime.RestrictedFunctions.date_date
same( "bucket://{$month}/On-rivers.pdf", $stored['source_value'], 'The reference is as for a bucket.' );
$second = $store->put( $upload( $pdf . 'x' ), 'On rivers.pdf', 'application/pdf', true );
check( $second['source_value'] !== $stored['source_value'], 'Nothing is written over.' );
same( 3, count( $inside( '' ) ), 'Both lie there.' );
same( $pdf, file_get_contents( $disk . "Books/Carlina Library/{$month}/On-rivers.pdf" ), 'In the folder of the Library, as it was.' );
same( substr( $pdf, 100, 50 ), $bucket()->read( $stored['source_value'], 100, 50 ), 'A part is read.' );
$listed = array();
same( 'ok', $bucket()->each_file( static function ( array $entry ) use ( &$listed ): void { $listed[] = $entry['path'] ?? $entry['key'] ?? ''; } )['state'], 'The look lists them.' );
same( 2, count( $listed ), 'Those of the Library, and no others.' );
check( $store->discard( $second ), 'One that is not kept is deleted.' );
same( array( "Books/Carlina Library/{$month}/On-rivers.pdf", 'Books/holiday.pdf' ), $inside( '' ), 'Only that one.' );
version( 30, 1, 'local_file', $stored['source_value'] );

// ------------------------------------------------------------ Another password, another place, and none.

same( 'bucket_in_use', $storage->connect_nextcloud( 1, $hold(), 'Other' )->get_error_code(), 'Another folder is refused while files lie in this one.' );
same( 'bucket_in_use', $storage->connect_nextcloud( 1, $hold( array( 'login' => 'else' ) ), null )->get_error_code(), 'And so is another account.' );
$refused = $storage->connect( array( 'address' => 'http://127.0.0.1:' . $port, 'region' => 'eu-test-1', 'bucket' => 'store', 'folder' => '', 'access_key' => 'AKIDTEST' ), 'secret' );
same( 'bucket_in_use', $refused->get_error_code(), 'And a bucket.' );
same( array(), $connections->revoked, 'No password was withdrawn.' );
$sources->label = 'My books';
same( true, $storage->connect_nextcloud( 1, $hold(), null ), 'The same place again, whatever reads it.' );
$sources->label = null;
same( array(), $connections->revoked, 'The password that is still used stays.' );
$stale = $GLOBALS['options']['free_library_bucket_storage'];
same( $pdf, $bucket()->read( $stored['source_value'], 0, strlen( $pdf ) ), 'Its files are read as before.' );
$refused = $storage->disconnect();
same( array( 'bucket_in_use', 1 ), array( $refused->get_error_code(), $refused->get_error_data()['files'] ), 'It stays connected while a file lies in it.' );
check( str_contains( $refused->get_error_message(), 'Nextcloud' ), 'In its own words.' );
$pdo->exec( 'DELETE FROM wp_free_library_item_versions WHERE id = 30' );
same( 'ok', $bucket()->delete( $stored['source_value'] )['state'], 'Deleted.' );
same( true, $storage->disconnect(), 'Let go.' );
same( array( 'app password' ), $connections->revoked, 'And its password is withdrawn.' );
same( 'withdrawn', $storage->app_password(), 'Which is said.' );
same( array( 'server', null ), array( $storage->view()['destination'], $storage->view()['nextcloud'] ), 'New files go to the server.' );
same( array( 'Books/holiday.pdf' ), $inside( '' ), 'What was never the Library’s is still there.' );

// A password that somebody typed is not the Library's to withdraw.
same( true, $storage->connect_nextcloud( 1, $hold( array( 'service' => 'webdav', 'root' => 'http://127.0.0.1:' . $port . '/plain/' ) ), '' ), 'Another server.' );
same( 'Carlina Library', $storage->view()['nextcloud']['folder'], 'In the root of the account.' );
same( true, $storage->disconnect(), 'Let go.' );
same( array( 'app password' ), $connections->revoked, 'The password is left alone.' );

// The server does not answer when the password is given back.
$again = static fn(): Free_Library_Upload_Storage => new Free_Library_Upload_Storage( array( 'drive' => $drive, 'connections' => $connections, 'sources' => $sources ) );
same( true, $again()->connect_nextcloud( 1, $hold(), '' ), 'Connected once more.' );
$connections->confirms = false;
$fault( array( 'password' => 'another password' ) );
$service = $again();
same( true, $service->connect_nextcloud( 1, $hold( array( 'password' => 'another password' ) ), null ), 'With another password.' );
same( array( 'left', 'app password' ), array( $service->app_password(), end( $connections->revoked ) ), 'The one before may still work, and somebody is told.' );
$service = $again();
same( null, $service->app_password(), 'Nothing is said before anything is let go.' );
same( true, $service->disconnect(), 'It is let go all the same.' );
same( array( 'left', 'another password' ), array( $service->app_password(), end( $connections->revoked ) ), 'And that is said as well.' );
$fault();
same( true, $service->connect_nextcloud( 1, $hold(), '' ), 'The next change' );
same( null, $service->app_password(), 'says nothing of the one before.' );
same( true, $service->disconnect(), 'Let go.' );
$connections->confirms = true;
$fault();

// ------------------------------------------------------------ What somebody does in the Nextcloud itself.

mkdir( $disk . 'Shelf/Carlina Library/2025/01', 0700, true );
file_put_contents( $disk . 'Shelf/Carlina Library/2025/01/theirs.pdf', $pdf );
$refused = $storage->connect_nextcloud( 1, $hold(), 'Shelf' );
same( 'bucket_not_empty', $refused->get_error_code(), 'The files of another library would be unused ones here, and could be deleted.' );
check( str_contains( $refused->get_error_message(), 'another folder' ), 'With what to do.' );
same( array( 'Books/holiday.pdf', 'Shelf/Carlina Library/2025/01/theirs.pdf' ), $inside( '' ), 'And they are still there.' );
version( 31, 1, 'local_file', 'bucket://2025/01/theirs.pdf' );
same( true, $storage->connect_nextcloud( 1, $hold(), 'Shelf' ), 'Files that versions name are welcome.' );
same( true, $storage->choose( 'nextcloud' ), 'Chosen.' );

// A catalogue that was brought here may be older than the files.
same( true, $storage->choose( 'server' ) && delete_option( 'free_library_bucket_storage' ), 'Not connected yet.' );
for ( $number = 1; $number <= 25; $number++ ) {
	file_put_contents( $disk . sprintf( 'Shelf/Carlina Library/2025/01/known-%02d.pdf', $number ), $pdf );
	version( 100 + $number, 1, 'local_file', sprintf( 'bucket://2025/01/known-%02d.pdf', $number ) );
}
mkdir( $disk . 'Shelf/Carlina Library/2025/02' );
file_put_contents( $disk . 'Shelf/Carlina Library/2025/02/later.pdf', $pdf );
same( 'bucket_not_empty', $storage->connect_nextcloud( 1, $hold(), 'Shelf' )->get_error_code(), 'One that it does not know is found behind many that it knows.' );
$clear( $disk . 'Shelf/Carlina Library/2025/02' );
same( true, $storage->connect_nextcloud( 1, $hold(), 'Shelf' ), 'Without it the place is taken.' );
same( true, $storage->choose( 'nextcloud' ), 'Chosen.' );
array_map( 'unlink', glob( $disk . 'Shelf/Carlina Library/2025/01/known-*' ) );
$pdo->exec( 'DELETE FROM wp_free_library_item_versions WHERE id > 100' );

unlink( $disk . 'Shelf/Carlina Library/2025/01/theirs.pdf' );
same( 'bucket://2025/01/theirs-2.pdf', $bucket()->put( $upload( 'private' ), 'bucket://2025/01/theirs.pdf', 'application/pdf' )['reference'], 'A version whose file is gone does not open another one that came later.' );
look( $drive );
$pdo->exec( 'DELETE FROM wp_free_library_item_versions WHERE id = 31' );
same( 'bucket://2025/01/theirs-3.pdf', $bucket()->put( $upload( 'private' ), 'bucket://2025/01/theirs.pdf', 'application/pdf' )['reference'], 'Nor while the list of files has it.' );

rename( $disk . 'Shelf/Carlina Library', $disk . 'Shelf/Old library' );
$refused = $store->put( $upload( $pdf ), 'Now.pdf', 'application/pdf', true );
check( is_wp_error( $refused ) && str_contains( $refused->get_error_message(), 'no longer in the Nextcloud' ), 'A folder that is away is not begun anew.' );
check( ! is_dir( $disk . 'Shelf/Carlina Library' ), 'Nothing was made.' );
rename( $disk . 'Shelf', $disk . 'Attic' );
same( 'bucket_folder_gone', $bucket()->put( $upload( $pdf ), 'bucket://now.pdf', 'application/pdf' )['code'], 'Nor the one above it.' );
check( ! is_dir( $disk . 'Shelf' ), 'Nothing was made there either.' );
rename( $disk . 'Attic', $disk . 'Shelf' );
rename( $disk . 'Shelf/Old library', $disk . 'Shelf/Carlina Library' );
same( 'ok', $bucket()->put( $upload( $pdf ), 'bucket://now.pdf', 'application/pdf', true )['state'], 'It goes on when the folder is back, and the copy is the same.' );

$fault( array( 'zeros' => true ) );
same( 'bucket_size_wrong', $bucket()->put( $upload( $pdf ), 'bucket://spoilt.pdf', 'application/pdf', true )['code'], 'A copy for whose sake the original may go is read back.' );
check( ! is_file( $disk . 'Shelf/Carlina Library/spoilt.pdf' ), 'And does not stay when it differs.' );
$fault();
$is_copy = new ReflectionMethod( Free_Library_Bucket_Storage::class, 'is_copy' );
file_put_contents( $disk . 'Shelf/Carlina Library/emptied.pdf', '' );
same( array( false, true ), array( $is_copy->invoke( $bucket(), 'bucket://emptied.pdf', $upload( $pdf ) ), $is_copy->invoke( $bucket(), 'bucket://emptied.pdf', $upload( '' ) ) ), 'An emptied copy is none, unless the file was empty.' );
$steady = new ReflectionMethod( Free_Library_Bucket_Storage::class, 'steady' );
foreach ( array( 'e\u0301tude.pdf' => 'etude.pdf', '\u65e5\u672c.pdf' => 'file.pdf', 'On rivers.pdf' => 'On rivers.pdf', 'Hu\u0301s-ve\u0301r' => 'Hus-ver' ) as $name => $expected ) {
	same( $expected, $steady->invoke( null, json_decode( '"' . $name . '"' ), false ), 'Where names cannot be composed, they are plain: ' . $expected );
}
if ( class_exists( 'Normalizer' ) ) {
	same( "\u{e9}tude.pdf", $steady->invoke( null, "e\u{301}tude.pdf", true ), 'Elsewhere they are composed, as the Nextcloud does.' );
}
$clear( $disk . 'Shelf' );
$pdo->exec( "DELETE FROM wp_free_library_stored_files WHERE storage = 'bucket'" );
same( true, $storage->disconnect(), 'Let go.' );

// Settings that were moved to another account open nothing.
$GLOBALS['options']['free_library_bucket_storage'] = array( 'login' => 'else' ) + $stale;
same( 'bucket_secret_unreadable', $bucket()->unusable(), 'The secret is bound to the account.' );

echo "Nextcloud storage: {$assertions} assertions passed.\n";

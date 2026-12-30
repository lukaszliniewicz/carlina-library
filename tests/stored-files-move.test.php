<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Standalone contract with its own small doubles.
/**
 * Moving stored files between places (ADR-0201): what may move, the copy and its
 * checks, the switch of every version, interruptions, and the routes.
 *
 * The classes under test are real: this server is a temporary folder, the bucket
 * is the signed test server over HTTP, Drive is a double and the records are SQL
 * against SQLite in memory.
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
function wp_json_encode( $value, $flags = 0 ) { return json_encode( $value, $flags ); }
function delete_option( $name ) {
	unset( $GLOBALS['options'][ $name ] );
	return true;
}
function wp_mkdir_p( $dir ) { return is_dir( $dir ) || mkdir( $dir, 0700, true ); }
function wp_unique_filename( $dir, $name ) {
	$unique = $name;
	for ( $n = 1; file_exists( $dir . '/' . $unique ); $n++ ) {
		$unique = $n . '-' . $name;
	}
	return $unique;
}
function size_format( $bytes ) { return $bytes . ' B'; }
function _n( $one, $many, $number ) { return 1 === $number ? $one : $many; }
function wp_delete_file( $path ) {
	if ( is_file( $path ) ) {
		unlink( $path );
	}
}
function wp_tempnam( $name ) { return tempnam( $GLOBALS['dir'], 'enc' ); }
function wp_convert_hr_to_bytes( $value ) { return 512 * 1024 * 1024; }
function wp_check_filetype( $name ) {
	return array( 'type' => str_ends_with( (string) $name, '.pdf' ) ? 'application/pdf' : false );
}
function free_library_should_encrypt() { return $GLOBALS['encrypt'] ?? false; }
function free_library_encrypt( $bytes ) { return "FLG1\x00\x01\x02\x03" . strrev( $bytes ); }
function free_library_decrypt( $bytes ) {
	return str_starts_with( $bytes, 'FLG1' ) ? strrev( substr( $bytes, 8 ) ) : new WP_Error( 'decryption_failed' );
}
function free_library_bump_public_cache_version() { $GLOBALS['bumps'] = ( $GLOBALS['bumps'] ?? 0 ) + 1; }

/** The fingerprint of a version, and no tables of contents. */
final class Free_Library_Version_TOC_Service {
	public function source_fingerprint( $version ) {
		$version = (array) $version;
		return hash( 'sha256', $version['source_type'] . '|' . $version['source_value'] . '|' . $version['is_encrypted'] );
	}
	public function readiness() { return array( 'ready' => false ); }
}

require __DIR__ . '/fixtures/source-connector-bootstrap.php';
require __DIR__ . '/fixtures/stored-files-harness.php';

foreach ( array(
	'free_library_private_media_root',
	'free_library_document_root',
) as $hook ) {
	add_filter( $hook, static fn( $value ) => filtered( $hook, $value ) );
}
foreach ( array(
	'core/class-free-library-source-http.php',
	'core/class-free-library-local-mount-allowlist.php',
	'services/class-free-library-bucket-storage.php',
	'services/class-free-library-open-drive-file.php',
	'services/class-free-library-stored-file.php',
	'services/class-free-library-file-store.php',
	'services/class-free-library-upload-storage.php',
	'services/class-free-library-version-toc-rebind.php',
	'services/class-free-library-media-storage-migration.php',
) as $file ) {
	require_once $root . $file;
}

/** Drive that keeps what is put into it. */
final class Kept_Drive extends Test_Drive {
	public $contents = array();
	public $private  = array();
	/** Answers that are wrong: `put`, `md5`, `stream`. */
	public $broken   = '';
	private $next    = 0;
	public function upload_file( $path, $name, $type, $chunk = 1, $private = false ) {
		if ( 'die' === $this->broken ) {
			throw new Error( 'the process died' );
		}
		if ( 'put' === $this->broken ) {
			return new WP_Error( 'upload_failed' );
		}
		$id = drive_id( 'moved' . str_repeat( 'n', ++$this->next ) );
		$this->keep( $id, (string) file_get_contents( $path ), (string) $name );
		$this->private[ $id ] = $private;
		return array( 'id' => $id );
	}
	public function keep( string $id, string $content, string $name = 'file.pdf' ): void {
		$this->contents[ $id ] = $content;
		$this->files[ $id ]    = array(
			'name'          => $name,
			'size'          => (string) strlen( $content ),
			'modifiedTime'  => '2025-01-01T00:00:00.000Z',
			'permissionIds' => array( 'owner' ),
		);
	}
	public function delete_file( $id ) {
		unset( $this->files[ $id ], $this->contents[ $id ] );
		return true;
	}
	public function get_file_details( $id, $fields, &$not_found = null ) {
		$not_found = ! $this->fail && ! isset( $this->contents[ $id ] );
		if ( $this->fail || $not_found ) {
			return new WP_Error( 'get_details_failed' );
		}
		$md5 = 'md5' === $this->broken ? md5( 'other' ) : md5( $this->contents[ $id ] );
		return new class( $this->files[ $id ], $md5 ) {
			public function __construct( private array $file, private string $md5 ) {}
			public function getSize() { return $this->file['size']; }
			public function getMd5Checksum() { return $this->md5; }
			public function getModifiedTime() { return $this->file['modifiedTime']; }
			public function getTrashed() { return false; }
		};
	}
	public function open_file_stream( $id, $start = null, $end = null ) {
		if ( $this->fail || 'stream' === $this->broken ) {
			return new WP_Error( 'stream_failed' );
		}
		$whole  = $this->contents[ $id ];
		$bytes  = null === $start ? $whole : substr( $whole, $start, $end - $start + 1 );
		$stream = new class( $bytes ) {
			private int $at = 0;
			public function __construct( private string $bytes ) {}
			public function read( int $most ): string {
				$piece     = substr( $this->bytes, $this->at, min( $most, 10 ) );
				$this->at += strlen( $piece );
				return $piece;
			}
			public function eof(): bool { return $this->at >= strlen( $this->bytes ); }
		};
		return array(
			'stream'         => $stream,
			'status'         => null === $start ? 200 : 206,
			'content_length' => strlen( $bytes ),
			'content_range'  => null === $start ? '' : "bytes {$start}-{$end}/" . strlen( $whole ),
		);
	}
}

list( $port, $log ) = connector_server( 's3-test-server.php' );
register_shutdown_function(
	static function () use ( $log ): void {
		array_map( 'unlink', glob( $log . '.store/*' ) );
		is_dir( $log . '.store' ) && rmdir( $log . '.store' );
		is_file( $log . '.faults' ) && unlink( $log . '.faults' );
	}
);
$fault = static function ( array $faults = array() ) use ( $log ): void {
	file_put_contents( $log . '.faults', json_encode( $faults ) );
};
$keys  = static function () use ( $log ): array {
	return array_map( 'file_get_contents', glob( $log . '.store/store-*.key' ) );
};

const CONTENT = "%PDF-1.4\nA page about rivers, and one about the sea.\n%%EOF\n";

/**
 * A fresh library of two books that name one file: version 1 of the first,
 * version 2 of the second, both on the server in the public folder.
 */
$world = static function ( array $with = array() ) use ( $port, $log ): array {
	$fault = $log . '.faults';
	is_file( $fault ) && unlink( $fault );
	array_map( 'unlink', glob( $log . '.store/*' ) );
	foreach ( array( 'wp/uploads', 'private' ) as $folder ) {
		$found = $GLOBALS['dir'] . '/' . $folder;
		is_dir( $found ) && exec( 'rm -rf ' . escapeshellarg( $found ) );
		mkdir( $found, 0700, true );
	}
	$GLOBALS['wpdb']    = new Test_WPDB();
	$GLOBALS['options'] = array();
	$GLOBALS['cron']    = array();
	$GLOBALS['encrypt'] = false;
	create_tables();
	$pdo = $GLOBALS['wpdb']->pdo;
	$pdo->exec( "CREATE TABLE wp_free_library_items (id INTEGER PRIMARY KEY, title TEXT, status TEXT DEFAULT 'publish', visibility TEXT DEFAULT 'public', access_level TEXT DEFAULT 'default')" );
	$pdo->exec( "CREATE TABLE wp_free_library_item_versions (id INTEGER PRIMARY KEY, item_id INTEGER, source_type TEXT, source_value TEXT, readiness_status TEXT DEFAULT 'ready', source_metadata TEXT, version_role TEXT DEFAULT 'main', file_type TEXT DEFAULT 'pdf', original_filename TEXT DEFAULT 'river.pdf', is_encrypted INTEGER DEFAULT 0, source_hash TEXT DEFAULT '', provider_managed INTEGER DEFAULT 0)" );
	$drive   = new Kept_Drive();
	// No source reads the bucket. That one may is tested in nextcloud-storage.test.php.
	$no_source = new class() {
		public function source_at( string $type, array $configuration ): array { return array( 'state' => 'ok', 'label' => null ); }
	};
	$storage = new Free_Library_Upload_Storage( array( 'drive' => $drive, 'sources' => $no_source ) );
	check( true === $storage->connect( array( 'address' => 'http://127.0.0.1:' . $port, 'region' => 'eu-test-1', 'bucket' => 'store', 'folder' => 'books', 'access_key' => 'AKIDTEST' ), 'test+secret/key' ), 'The bucket is set.' );
	row( 'items', array( 'id' => 1, 'title' => 'Rivers', 'visibility' => $with['visibility'] ?? 'public' ) );
	row( 'items', array( 'id' => 2, 'title' => 'Rivers again' ) );
	return array( $drive, $pdo );
};

/** Put a file somewhere and record it as the look would, with versions 1 and 2 of items 1 and 2 naming it. */
$place = static function ( Kept_Drive $drive, string $where, string $content = CONTENT ) use ( $log ): int {
	$visibility = 'private';
	if ( 'google_drive' === $where ) {
		$storage    = 'google_drive';
		$key        = drive_id( 'original' );
		$visibility = '';
		$drive->keep( $key, $content, 'river.pdf' );
	} elseif ( 'bucket' === $where ) {
		$source = tempnam( $GLOBALS['dir'], 'up' );
		file_put_contents( $source, $content );
		$storage = 'bucket';
		$key     = ( new Free_Library_Bucket_Storage() )->put( $source, 'bucket://2025/01/river.pdf', 'application/pdf' )['reference'];
	} else {
		$storage    = 'server';
		$visibility = 'server_public' === $where ? 'public' : 'private';
		$key        = ( 'public' === $visibility ? 'free-library/' : 'protected-local://' ) . 'old/river.pdf';
		put( ( 'public' === $visibility ? 'wp/uploads/free-library/' : 'private/' ) . 'old/river.pdf', 1 );
		file_put_contents( $GLOBALS['dir'] . '/' . ( 'public' === $visibility ? 'wp/uploads/free-library/' : 'private/' ) . 'old/river.pdf', $content );
	}
	$type = 'google_drive' === $storage ? 'google_drive' : 'local_file';
	foreach ( array( 1, 2 ) as $id ) {
		version( $id, $id, $type, $key, 'ready', array( 'kept' => new stdClass() ) );
	}
	Free_Library_Stored_Files_Table::save_files( array( Free_Library_Stored_Files_Table::file( $storage, $key, array( 'name' => 'river.pdf', 'size_bytes' => strlen( $content ), 'visibility' => $visibility, 'standing' => 'used' ) ) ) );
	$file = Free_Library_Stored_Files_Table::ids( $storage, array( $key ) )[ $key ];
	Free_Library_Stored_Files_Table::save_uses(
		array_map(
			static fn( int $id ): array => array( 'file_id' => $file, 'owner_type' => 'item', 'owner_id' => $id, 'version_id' => $id, 'role' => 'file', 'look' => 0 ),
			array( 1, 2 )
		)
	);
	return $file;
};

$record   = static fn( int $id ): array => Free_Library_Stored_Files_Table::rows( 'SELECT * FROM %i WHERE id = %d', 'wp_free_library_stored_files', $id )[0];
$version_row = static fn( int $id ): array => Free_Library_Stored_Files_Table::rows( 'SELECT * FROM %i WHERE id = %d', 'wp_free_library_item_versions', $id )[0];
$mover    = static fn( Kept_Drive $drive, array $ports = array() ) => new Free_Library_Stored_Files_Moving( $ports + array( 'drive' => $drive ) );
$sentence = static fn( string $code ): string => Free_Library_Stored_File_Eligibility::sentence( $code );
$kept     = static fn(): array => array_column( Free_Library_Stored_Files_Moving::progress()['kept'], 'reason' );
/** What a version's file holds now, read as readers read it. */
$read = static function ( Kept_Drive $drive, array $version ): string {
	$value = $version['source_value'];
	if ( 'google_drive' === $version['source_type'] ) {
		$bytes = $drive->contents[ $value ];
	} elseif ( str_starts_with( $value, 'bucket://' ) ) {
		$bytes = ( new Free_Library_Bucket_Storage() )->read( $value, 0, (int) ( new Free_Library_Bucket_Storage() )->stat( $value )['size'] );
	} else {
		$bytes = file_get_contents( ( new Free_Library_Stored_File() )->server_path( $value ) );
	}
	return $version['is_encrypted'] ? free_library_decrypt( $bytes ) : $bytes;
};
/** Passes until what may pass by itself has had its tries. */
$settle = static function ( Kept_Drive $drive ) use ( &$mover ): int {
	$busy = 0;
	while ( 'busy' === $mover( $drive )->pass() ) {
		++$busy;
		check( $busy < Free_Library_Stored_Files_Moving::TRIES, 'It is not tried for ever.' );
	}
	return $busy;
};
$partials = static fn(): array => glob( $GLOBALS['dir'] . '/private/moving/*' );

// ------------------------------------------------------------ Whose file it is to read.

// Everybody may see these items, and not everybody may read their file.
foreach ( array( 'for members only' => "access_level = 'members_only'", 'not published' => "status = 'draft'" ) as $case => $set ) {
	list( $drive, $pdo ) = $world();
	$file                = $place( $drive, 'bucket' );
	$pdo->exec( "UPDATE wp_free_library_items SET {$set} WHERE id = 2" );
	$mover( $drive )->request( array( $file ), 'server', 1 );
	same( 'done', $mover( $drive )->pass(), "Moved: {$case}" );
	check( str_starts_with( $version_row( 1 )['source_value'], 'protected-local://' ), "The Library alone hands it out: {$case}" );
	list( $drive, $pdo ) = $world();
	$file                = $place( $drive, 'bucket' );
	$pdo->exec( "UPDATE wp_free_library_items SET {$set} WHERE id = 2" );
	$mover( $drive )->request( array( $file ), 'google_drive', 1 );
	same( 'done', $mover( $drive )->pass(), "Moved to Drive: {$case}" );
	same( true, json_decode( $version_row( 1 )['source_metadata'] )->library_private, "Marked as private there: {$case}" );
	same( true, $drive->private[ $version_row( 1 )['source_value'] ], "And stored so: {$case}" );
	list( $drive, $pdo ) = $world();
	$file                = $place( $drive, 'server_public' );
	$pdo->exec( "UPDATE wp_free_library_items SET {$set} WHERE id = 1" );
	$mover( $drive )->request( array( $file ), 'server', 1 );
	same( 'done', $mover( $drive )->pass(), "Moved out of the open folder: {$case}" );
	check( str_starts_with( $version_row( 1 )['source_value'], 'protected-local://' ), "It lies in the private one: {$case}" );
}

// ------------------------------------------------------------ Every pair of places.

$pairs = array(
	// From, to, the item's visibility, where it then is.
	array( 'server_public', 'bucket', 'public', 'bucket://' ),
	array( 'server_public', 'google_drive', 'public', 'moved' ),
	array( 'server_private', 'server', 'public', 'free-library/' ),
	array( 'server_public', 'server', 'private', 'protected-local://' ),
	array( 'server_private', 'bucket', 'private', 'bucket://' ),
	array( 'bucket', 'server', 'public', 'free-library/' ),
	array( 'bucket', 'server', 'private', 'protected-local://' ),
	array( 'bucket', 'google_drive', 'public', 'moved' ),
	array( 'google_drive', 'server', 'public', 'free-library/' ),
	array( 'google_drive', 'server', 'private', 'protected-local://' ),
	array( 'google_drive', 'bucket', 'public', 'bucket://' ),
);
foreach ( $pairs as list( $from, $to, $visibility, $expected ) ) {
	list( $drive ) = $world( array( 'visibility' => $visibility ) );
	$file          = $place( $drive, $from );
	$old           = $version_row( 1 );
	$label         = "{$from} to {$to}, {$visibility}";
	$answer        = $mover( $drive )->request( array( $file ), $to, 1 );
	same( array( 1, array() ), array( $answer['accepted'], $answer['refused'] ), "Accepted: {$label}" );
	same( 'done', $mover( $drive )->pass(), "Done: {$label}" );
	same( array(), $kept(), "Nothing kept: {$label}" );
	$now = $version_row( 1 );
	check( str_starts_with( $now['source_value'], $expected ) && $now['source_value'] !== $old['source_value'], "The version names the new file: {$label} {$now['source_value']}" );
	check( CONTENT === $read( $drive, $now ), "Equal: {$label}" );
	same( array( $now['source_value'], $now['source_type'] ), array( $version_row( 2 )['source_value'], $version_row( 2 )['source_type'] ), "Both versions: {$label}" );
	same( array( hash( 'sha256', $now['source_type'] . ':' . $now['source_value'] ), '1', '0' ), array( $now['source_hash'], $now['provider_managed'], $now['is_encrypted'] ), "Its columns: {$label}" );
	$metadata = json_decode( $now['source_metadata'] );
	check( $metadata->kept instanceof stdClass && array( ( new Free_Library_Version_TOC_Service() )->source_fingerprint( $old ) ) === $metadata->former_fingerprints->was, "What it knew, and its former fingerprint: {$label}" );
	same( 'google_drive' === $to && 'private' === $visibility, isset( $metadata->library_private ), "The mark of Drive: {$label}" );
	$gone = $record( $file );
	same( array( 'present', 'unused', 'moved', '' ), array( $gone['state'], $gone['standing'], $gone['reason'], $gone['moving_to'] ), "The old record: {$label}" );
	$new = Free_Library_Stored_Files_Table::rows( "SELECT * FROM %i WHERE id <> %d", 'wp_free_library_stored_files', $file )[0];
	same( array( 'used', 'library', strlen( CONTENT ) ), array( $new['standing'], $new['origin'], (int) $new['size_bytes'] ), "The new record: {$label}" );
	same( 2, (int) Free_Library_Stored_Files_Table::rows( 'SELECT COUNT(*) AS n FROM %i WHERE file_id = %d', 'wp_free_library_stored_file_uses', (int) $new['id'] )[0]['n'], "The uses go along: {$label}" );
	same( array(), $partials(), "No working file: {$label}" );
	// The original stays where it was.
	$there = array(
		'google_drive'   => static fn() => isset( $drive->contents[ drive_id( 'original' ) ] ),
		'bucket'         => static fn() => 'ok' === ( new Free_Library_Bucket_Storage() )->stat( $old['source_value'] )['state'],
		'server_public'  => static fn() => is_file( $GLOBALS['dir'] . '/wp/uploads/free-library/old/river.pdf' ),
		'server_private' => static fn() => is_file( $GLOBALS['dir'] . '/private/old/river.pdf' ),
	);
	check( $there[ $from ](), "The original stays: {$label}" );
}

// ------------------------------------------------------------ Encryption.

foreach ( array( 'server', 'google_drive' ) as $to ) {
	list( $drive )      = $world( array( 'visibility' => 'private' ) );
	$file               = $place( $drive, 'bucket' );
	$GLOBALS['encrypt'] = true;
	$mover( $drive )->request( array( $file ), $to, 1 );
	same( 'done', $mover( $drive )->pass(), "Sealed on the way to {$to}." );
	$sealed = $version_row( 1 );
	same( array( '1', CONTENT ), array( $sealed['is_encrypted'], $read( $drive, $sealed ) ), "Encrypted by the rule of an upload: {$to}. " . implode( ' ', $kept() ) );
	// And back: read as readers read it, plain in the bucket.
	$new = (int) Free_Library_Stored_Files_Table::rows( "SELECT id FROM %i WHERE standing = 'used'", 'wp_free_library_stored_files' )[0]['id'];
	$mover( $drive )->request( array( $new ), 'bucket', 1 );
	same( 'done', $mover( $drive )->pass(), "Back from {$to}." );
	$plain = $version_row( 1 );
	same( array( '0', CONTENT ), array( $plain['is_encrypted'], $read( $drive, $plain ) ), "Plain again: {$to}. " . implode( ' ', $kept() ) );
	same( array(), $partials(), 'No working files.' );
}

// ------------------------------------------------------------ Who may not move, and the arguments.

list( $drive, $pdo ) = $world();
$file                = $place( $drive, 'server_public' );
$refused             = static function ( int $id, string $to ) use ( $mover, &$drive ): array {
	$answer = $mover( $drive )->request( array( $id ), $to, 1 );
	return array( $answer['accepted'], array_column( $answer['refused'], 'reason' ) );
};
$use                 = static fn( string $role ) => $GLOBALS['wpdb']->pdo->exec( "UPDATE wp_free_library_stored_file_uses SET role = '{$role}' WHERE version_id = 2" );
foreach ( array( 'cover', 'photo', 'course', 'upload', 'subtitle_archive', 'other' ) as $role ) {
	$use( $role );
	same( array( 0, array( $sentence( 'move_other_use' ) ) ), $refused( $file, 'bucket' ), "A {$role} holds it." );
}
$use( 'file' );
$pdo->exec( "UPDATE wp_free_library_item_versions SET version_role = 'subtitle' WHERE id = 2" );
same( array( 0, array( $sentence( 'move_other_use' ) ) ), $refused( $file, 'bucket' ), 'A subtitle.' );
$pdo->exec( "UPDATE wp_free_library_item_versions SET version_role = 'main'" );
$pdo->exec( 'DELETE FROM wp_free_library_stored_file_uses' );
same( array( 0, array( $sentence( 'move_unused' ) ) ), $refused( $file, 'bucket' ), 'No use.' );
$pdo->exec( "UPDATE wp_free_library_stored_files SET storage = 'media_library'" );
same( array( 0, array( $sentence( 'move_media' ) ) ), $refused( $file, 'bucket' ), 'WordPress looks after it.' );
same( array( 0, array( $sentence( 'unknown' ) ) ), $refused( 999, 'bucket' ), 'No such record.' );

list( $drive ) = $world();
$file          = $place( $drive, 'bucket' );
same( array( 0, array( $sentence( 'move_there' ) ) ), $refused( $file, 'bucket' ), 'There already.' );
$drive->connected = false;
same( array( 0, array( $sentence( 'move_no_drive' ) ) ), $refused( $file, 'google_drive' ), 'No Drive.' );

list( $drive ) = $world( array( 'visibility' => 'private' ) );
$file          = $place( $drive, 'server_private' );
same( array( 1, array() ), $refused( $file, 'google_drive' ), 'Told in the pass.' );
$mover( $drive )->pass();
same( array( $sentence( 'move_private_drive' ) ), $kept(), 'A private item keeps no plain file in Drive.' );
same( 'protected-local://old/river.pdf', $version_row( 1 )['source_value'], 'Nothing changed.' );
$mover( $drive )->request( array( $file ), 'server', 1 );
$mover( $drive )->pass();
same( array( $sentence( 'move_there' ) ), $kept(), 'On the server already, and in the right folder.' );

// Waiting: not to be deleted, not to be asked twice; stopped, it is let go.
list( $drive ) = $world();
$file          = $place( $drive, 'server_public' );
$mover( $drive )->request( array( $file ), 'bucket', 1 );
same( array( 'moving', 'bucket', 1, 0 ), array_values( array_slice( Free_Library_Stored_Files_Moving::progress(), 0, 4 ) ), 'It waits.' );
same( array( 0, array( $sentence( 'moving' ) ) ), $refused( $file, 'server' ), 'Asked already.' );
same( 'It is being moved.', Free_Library_Stored_File_Eligibility::of( array( $record( $file ) ), array() )[ $file ]['why'] === 'moving' ? $sentence( 'moving' ) : '', 'And it may not be deleted.' );
$row = ( new Free_Library_Stored_Files() )->page( array( 'list' => 'all', 'place' => '', 'q' => '', 'sort' => 'size', 'order' => 'desc', 'page' => 1, 'per_page' => 50 ) )['rows'][0];
same( array( false, true, 'present' ), array( $row['can_move'], $row['moving'], $row['state'] ), 'The row says it waits.' );
$mover( $drive )->stop();
same( array( 'idle', null, 0 ), array_values( array_slice( Free_Library_Stored_Files_Moving::progress(), 0, 3 ) ), 'Stopped.' );
same( 'done', $mover( $drive )->pass(), 'Nothing left to do.' );
same( array( 'free-library/old/river.pdf', array() ), array( $version_row( 1 )['source_value'], $keys() ), 'Nothing was moved.' );
$mover( $drive )->request( array( $file ), 'server', 1 );
$mover( $drive )->pass();
same( array( 'It is already there.' ), $kept(), 'A sentence of its own.' );
$counted = Free_Library_Stored_Files_Moving::progress();
$refused( 999, 'bucket' );
same( $counted, Free_Library_Stored_Files_Moving::progress(), 'A request that takes nothing leaves the counts as they were.' );
$summary = ( new Free_Library_Stored_Files() )->summary();
same( array( 'files' => 1, 'bytes' => strlen( CONTENT ) ), $summary['places'][0]['movable'], 'The place says what may move.' );

// ------------------------------------------------------------ The look and the deletion beside it.

$mover( $drive )->request( array( $file ), 'bucket', 1 );
$GLOBALS['options'][ Free_Library_Stored_Files_Look::OPTION ] = array( 'phase' => 'walk', 'look' => 3 );
check( null !== Free_Library_Stored_Files_Look::state(), 'A look is under way.' );
same( 'busy', $mover( $drive )->pass(), 'Nothing moves during a look.' );
unset( $GLOBALS['options'][ Free_Library_Stored_Files_Look::OPTION ] );
$GLOBALS['wpdb']->locked = true;
same( 'busy', $mover( $drive )->pass(), 'Nor during another pass.' );
check( isset( $GLOBALS['cron'][ Free_Library_Stored_Files_Moving::HOOK ] ), 'It comes back.' );
$GLOBALS['wpdb']->locked = false;
$GLOBALS['wpdb']->held   = array( 'free_library_item_storage_2' );
same( 'busy', $mover( $drive )->pass(), 'An item whose storage is being changed waits.' );
same( array(), $keys(), 'And the copy is taken back.' );
$GLOBALS['wpdb']->held = array();
same( 'done', $mover( $drive )->pass(), 'Then it goes.' );

// ------------------------------------------------------------ Changes between copying and switching.

$meanwhile = static function ( string $statement ) use ( $world, $place, $mover ): array {
	list( $drive, $pdo ) = $world();
	$file                = $place( $drive, 'server_public' );
	$mover( $drive )->request( array( $file ), 'bucket', 1 );
	$done = false;
	// Just before the versions are read under the lock.
	$GLOBALS['wpdb']->on_statement = static function ( $sql ) use ( &$done, $pdo, $statement ): void {
		if ( ! $done && str_contains( $sql, 'FROM `wp_free_library_items` WHERE id IN (1,2) ORDER BY id FOR UPDATE' ) ) {
			$done = true;
			$pdo->exec( $statement );
		}
	};
	return array( $drive, $file, $pdo );
};
foreach ( array(
	'A version changes.'              => "UPDATE wp_free_library_item_versions SET original_filename = 'other.pdf' WHERE id = 2",
	'A version begins to name it.'    => "INSERT INTO wp_free_library_item_versions (id, item_id, source_type, source_value) VALUES (3, 1, 'local_file', 'old/river.pdf')",
	'An item is left to its members.' => "UPDATE wp_free_library_items SET access_level = 'members_only' WHERE id = 2",
	'An item is shut to the public.'  => "UPDATE wp_free_library_items SET visibility = 'private' WHERE id = 2",
) as $case => $statement ) {
	list( $drive, $file ) = $meanwhile( $statement );
	same( 'busy', $mover( $drive )->pass(), "Again: {$case}" );
	same( array( 'free-library/old/river.pdf', array(), 'bucket' ), array( $version_row( 1 )['source_value'], $keys(), $record( $file )['moving_to'] ), "Nothing switched, the copy taken back: {$case}" );
	$GLOBALS['wpdb']->on_statement = null;
	same( 'done', $mover( $drive )->pass(), "The next pass moves it: {$case}" );
	same( 1, Free_Library_Stored_Files_Moving::progress()['moved'], "Moved: {$case}" );
}
check( str_starts_with( $version_row( 1 )['source_value'], 'bucket://' ), 'Switched.' );

// A commit that cannot be told.
foreach ( array( 'made', 'lost', 'unreadable' ) as $case ) {
	list( $drive ) = $world();
	$file          = $place( $drive, 'server_public' );
	$mover( $drive )->request( array( $file ), 'bucket', 1 );
	$pdo                           = $GLOBALS['wpdb']->pdo;
	$GLOBALS['wpdb']->on_statement = static function ( $sql ) use ( $case, $pdo ): void {
		if ( 'COMMIT' === $sql ) {
			if ( 'made' === $case ) {
				$pdo->exec( 'COMMIT' );
			}
			if ( 'unreadable' === $case ) {
				$GLOBALS['wpdb']->fault = 'SELECT source_value';
			}
			throw new RuntimeException( 'the answer was lost' );
		}
	};
	$settle( $drive );
	$GLOBALS['wpdb']->on_statement = null;
	$GLOBALS['wpdb']->fault        = '';
	same(
		array(
			'made'       => array( 1, array(), 1 ),
			'lost'       => array( 0, array( $sentence( 'move_storage_failed' ) ), 0 ),
			'unreadable' => array( 0, array( $sentence( 'move_unknown' ) ), 1 ),
		)[ $case ],
		array( Free_Library_Stored_Files_Moving::progress()['moved'], $kept(), count( $keys() ) ),
		"A commit {$case}."
	);
}

// WordPress connects again by itself, and then the transaction is gone with its locks.
foreach ( array( 'the switch' => 'SET source_type', 'the records' => 'stored_file_uses` SET file_id', 'the commit' => 'COMMIT' ) as $case => $words ) {
	list( $drive ) = $world();
	$file          = $place( $drive, 'server_public' );
	$mover( $drive )->request( array( $file ), 'bucket', 1 );
	$switched                      = false;
	$GLOBALS['wpdb']->on_statement = static function ( $sql ) use ( $words, &$switched ): void {
		$switched = $switched || str_contains( $sql, 'SET source_type' );
		if ( $switched && str_contains( $sql, $words ) ) {
			$GLOBALS['wpdb']->on_statement = null;
			$GLOBALS['wpdb']->pdo->exec( 'ROLLBACK' );
			$GLOBALS['wpdb']->pdo->exec( 'BEGIN' );
			++$GLOBALS['wpdb']->connection;
		}
	};
	same( 'busy', $mover( $drive )->pass(), "Lost at {$case}: it is tried again." );
	same( array( null, 'free-library/old/river.pdf', array(), 'bucket' ), array( $GLOBALS['wpdb']->on_statement, $version_row( 1 )['source_value'], $keys(), $record( $file )['moving_to'] ), "Lost at {$case}: nothing is switched and the copy is taken back." );
	same( array( 'done', 1, 1 ), array( $mover( $drive )->pass(), Free_Library_Stored_Files_Moving::progress()['moved'], count( $keys() ) ), "Lost at {$case}: then it goes, once." );
}

// ------------------------------------------------------------ Storage that fails.

list( $drive ) = $world();
$file          = $place( $drive, 'server_public' );
$attempt       = static function ( string $to ) use ( $mover, $settle, &$drive, &$file, $kept, $version_row, $record ): array {
	$mover( $drive )->request( array( $file ), $to, 1 );
	$settle( $drive );
	return array( $kept(), $record( $file )['moving_to'] );
};
$drive->broken = 'put';
same( array( array( $sentence( 'move_storage_failed' ) ), '' ), $attempt( 'google_drive' ), 'Drive takes nothing.' );
$drive->broken = 'md5';
same( array( array( $sentence( 'move_not_whole' ) ), '' ), $attempt( 'google_drive' ), 'Drive holds something else.' );
same( array( 'free-library/old/river.pdf', array() ), array( $version_row( 1 )['source_value'], array_keys( $drive->contents ) ), 'Taken back.' );
$fault( array( 'fail' => array( 'method' => 'PUT', 'status' => 500, 'code' => 'InternalError' ) ) );
same( array( array( $sentence( 'move_storage_failed' ) ), '' ), $attempt( 'bucket' ), 'The bucket takes nothing.' );
$fault();

list( $drive ) = $world();
$file          = $place( $drive, 'bucket' );
$fault( array( 'fail' => array( 'method' => 'HEAD', 'status' => 403, 'code' => 'AccessDenied' ) ) );
$mover( $drive )->request( array( $file ), 'server', 1 );
same( 2, $settle( $drive ), 'It is tried three times.' );
same( array( $sentence( 'move_unavailable' ) ), $kept(), 'A bucket that does not answer.' );
$mover( $drive )->request( array( $file ), 'server', 1 );
same( array( 'busy', array() ), array( $mover( $drive )->pass(), $kept() ), 'A short outage loses nothing.' );
$fault();
same( array( 'done', 1 ), array( $mover( $drive )->pass(), Free_Library_Stored_Files_Moving::progress()['moved'] ), 'It goes on when the bucket answers.' );
list( $drive ) = $world();
$file          = $place( $drive, 'google_drive' );
$drive->broken = 'stream';
same( array( array( $sentence( 'move_unavailable' ) ), '' ), $attempt( 'server' ), 'Drive does not give the file.' );
$drive->broken = '';
$drive->fail   = true;
same( array( array( $sentence( 'move_unavailable' ) ), '' ), $attempt( 'server' ), 'Drive does not answer.' );
$drive->fail = false;
unset( $drive->contents[ drive_id( 'original' ) ] );
same( array( array( $sentence( 'move_missing' ) ), '' ), $attempt( 'server' ), 'The file is gone.' );

list( $drive ) = $world();
$file          = $place( $drive, 'server_public' );
$drive->broken = 'die';
$mover( $drive )->request( array( $file ), 'google_drive', 1 );
foreach ( range( 1, Free_Library_Stored_Files_Moving::TRIES ) as $attempted ) {
	same( 'failed', $mover( $drive )->pass(), "The process dies while storing: {$attempted}." );
}
same( 'done', $mover( $drive )->pass(), 'Then the file is given up.' );
same( array( $sentence( 'move_interrupted' ) ), $kept(), 'And the reason is told.' );

// ------------------------------------------------------------ Room, resuming.

list( $drive ) = $world();
$file          = $place( $drive, 'google_drive' );
$mover( $drive )->request( array( $file ), 'server', 1 );
$mover( $drive, array( 'free' => static fn() => Free_Library_Stored_Files_Moving::MARGIN + strlen( CONTENT ) ) )->pass();
same( array( $sentence( 'move_no_space' ) ), $kept(), 'No room for the working file and the copy.' );

$mover( $drive )->request( array( $file ), 'server', 1 );
$time = 0;
// Every look at the clock takes ten seconds.
$slow = array(
	'clock' => static function () use ( &$time ) {
		$time += 10;
		return $time;
	},
);
same( 'more', $mover( $drive, $slow )->pass( 25 ), 'The time is up.' );
$held = $partials();
check( 1 === count( $held ) && filesize( $held[0] ) > 0 && filesize( $held[0] ) < strlen( CONTENT ), 'What came stays.' );
$passes = 1;
while ( 'more' === $mover( $drive, $slow )->pass( 25 ) && $passes < 20 ) {
	++$passes;
}
same( array( 1, array(), CONTENT ), array( Free_Library_Stored_Files_Moving::progress()['moved'], $partials(), $read( $drive, $version_row( 1 ) ) ), 'It went on where it stopped.' );

// An encrypted upload is called after the encrypted file; the copy is not.
list( $drive, $pdo ) = $world();
$file                = $place( $drive, 'server_public' );
$pdo->exec( "UPDATE wp_free_library_item_versions SET original_filename = 'river.pdf.enc'" );
$mover( $drive )->request( array( $file ), 'bucket', 1 );
$mover( $drive )->pass();
same( array( array(), true ), array( $kept(), str_ends_with( $version_row( 1 )['source_value'], '/river.pdf' ) ), 'Stored under its own name.' );

// An upload without details has them as an empty list; its former fingerprint is noted all the same.
list( $drive, $pdo ) = $world();
$file                = $place( $drive, 'server_public' );
$pdo->exec( "UPDATE wp_free_library_item_versions SET source_metadata = '[]'" );
$old = ( new Free_Library_Version_TOC_Service() )->source_fingerprint( $version_row( 1 ) );
$mover( $drive )->request( array( $file ), 'bucket', 1 );
$mover( $drive )->pass();
same( array( $old ), json_decode( $version_row( 1 )['source_metadata'] )->former_fingerprints->was ?? null, 'Noted on an empty list too.' );

list( $drive, $pdo ) = $world( array( 'visibility' => 'private' ) );
$file                = $place( $drive, 'bucket' );
$pdo->exec( "UPDATE wp_free_library_item_versions SET source_metadata = '[]'" );
$GLOBALS['encrypt'] = true;
$mover( $drive )->request( array( $file ), 'google_drive', 1 );
$mover( $drive )->pass();
same( array( 'google_drive', true ), array( $version_row( 1 )['source_type'], json_decode( $version_row( 1 )['source_metadata'] )->library_private ?? null ), 'And a private file in Drive has its mark.' );

// The sites of a network clear up only their own files.
list( $drive ) = $world();
$file          = $place( $drive, 'google_drive' );
$GLOBALS['multisite'] = true;
$mover( $drive )->request( array( $file ), 'server', 1 );
$time = 0;
$mover( $drive, $slow )->pass( 25 );
$half = glob( $GLOBALS['dir'] . '/private/moving/1/*' );
check( 1 === count( $half ), 'In a folder of the site.' );
$GLOBALS['site'] = 2;
$GLOBALS['wpdb']->pdo->exec( "UPDATE wp_free_library_stored_files SET moving_to = ''" );
Free_Library_Stored_Files_Moving::daily();
check( is_file( $half[0] ), 'Another site leaves it alone.' );
$GLOBALS['site'] = 1;
Free_Library_Stored_Files_Moving::daily();
check( ! is_file( $half[0] ), 'Its own site clears it up.' );
$GLOBALS['multisite'] = false;

// Stopped halfway, nothing of the file is left lying about.
list( $drive ) = $world();
$file          = $place( $drive, 'google_drive' );
$mover( $drive )->request( array( $file ), 'server', 1 );
$time = 0;
$mover( $drive, $slow )->pass( 25 );
check( 1 === count( $partials() ), 'Half a file.' );
$GLOBALS['wpdb']->locked = true;
$mover( $drive )->stop();
check( 1 === count( $partials() ), 'A pass under way keeps its file.' );
$GLOBALS['wpdb']->locked = false;
Free_Library_Stored_Files_Moving::daily();
same( array(), $partials(), 'The daily cleanup takes it.' );
$mover( $drive )->request( array( $file ), 'server', 1 );
$time = 0;
$mover( $drive, $slow )->pass( 25 );
$mover( $drive )->stop();
same( array(), $partials(), 'Or stopping itself.' );
$mover( $drive )->request( array( $file ), 'server', 1 );
$time                          = 0;
$GLOBALS['wpdb']->on_statement = static function ( $sql ) use ( &$time ): void {
	if ( $time > 20 ) {
		$GLOBALS['wpdb']->on_statement = null;
		$GLOBALS['wpdb']->pdo->exec( "UPDATE wp_free_library_stored_files SET moving_to = ''" );
	}
};
same( 'done', $mover( $drive, $slow )->pass( 25 ), 'Stopped during a pass.' );
same( array(), $partials(), 'Then the pass clears up.' );
$GLOBALS['wpdb']->on_statement = null;

// The file changes while it is received.
list( $drive ) = $world();
$file          = $place( $drive, 'google_drive' );
$mover( $drive )->request( array( $file ), 'server', 1 );
$time = 0;
$mover( $drive, $slow )->pass( 25 );
$drive->keep( drive_id( 'original' ), str_replace( 'rivers', 'fields', CONTENT ) );
same( 'done', $mover( $drive )->pass(), 'Begun again.' );
same( str_replace( 'rivers', 'fields', CONTENT ), $read( $drive, $version_row( 1 ) ), 'With what the file holds now, and nothing of before.' );
same( array(), $partials(), 'The old working file is gone.' );

// ------------------------------------------------------------ The routes.

list( $drive ) = $world();
$file          = $place( $drive, 'server_public' );
$rest          = new Free_Library_REST_Stored_Files_Controller( $drive );
foreach ( array(
	'Nothing named.'   => array( 'to' => 'bucket' ),
	'Both named.'      => array( 'ids' => array( $file ), 'place' => 'server_public', 'to' => 'bucket' ),
	'No such place.'   => array( 'place' => 'moon', 'to' => 'bucket' ),
	'No destination.'  => array( 'ids' => array( $file ) ),
	'Too many.'        => array( 'ids' => range( 1, 201 ), 'to' => 'bucket' ),
	'Media as target.' => array( 'ids' => array( $file ), 'to' => 'media_library' ),
) as $case => $params ) {
	same( 400, $rest->move_files( new Test_Request( $params ) )->get_error_data()['status'], $case );
}
Free_Library_Stored_Files_Table::save_files( array( Free_Library_Stored_Files_Table::file( 'server', 'free-library/old/cover.jpg', array( 'name' => 'cover.jpg', 'visibility' => 'public', 'standing' => 'unused' ) ) ), array( 'standing' ) );
$answer = $rest->move_files( new Test_Request( array( 'place' => 'server_public', 'to' => 'bucket' ) ) );
same( array( 202, 1, array(), 'moving', 0 ), array( $answer->status, $answer->data['accepted'], $answer->data['refused'], $answer->data['summary']['moving']['state'], $answer->data['summary']['moving']['moved'] ), 'A whole place is asked for, and nothing is carried in the request.' );
check( isset( $GLOBALS['cron'][ Free_Library_Stored_Files_Moving::HOOK ] ), 'WP-Cron carries it.' );
same( 'done', $mover( $drive )->pass(), 'And does.' );
$rows   = array_column( ( new Free_Library_Stored_Files() )->page( array( 'list' => 'all', 'place' => '', 'q' => '', 'sort' => 'size', 'order' => 'desc', 'page' => 1, 'per_page' => 50 ) )['rows'], 'moved', 'id' );
same( array( $file ), array_keys( array_filter( $rows ) ), 'The old row says that it was moved, and no other.' );
$all = ( new Free_Library_Stored_Files() )->page( array( 'list' => 'all', 'place' => '', 'q' => '', 'sort' => 'size', 'order' => 'desc', 'page' => 1, 'per_page' => 50 ) )['rows'];
same( array( null, null, null ), array_column( $all, 'kept' ), 'A moved file is not one that stayed.' );
$answer = $rest->stop_moving( new Test_Request() );
same( array( 200, 'idle' ), array( $answer->status, $answer->data['moving']['state'] ), 'Stopped.' );
$GLOBALS['can'] = false;
same( 403, $rest->manage_permissions_check( new Test_Request() )->get_error_data()['status'], 'Administrators only.' );
$GLOBALS['can'] = true;

echo "Stored files moving: {$assertions} assertions passed.\n";

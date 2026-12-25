<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Standalone contract with its own small doubles.
/**
 * The record of where a file came from (ADR-0204), and the look back at files
 * that were there before it.
 *
 * The service and the server's storage are real and run over SQLite and a
 * temporary folder. WordPress and Google Drive are doubles.
 *
 * @package FreeLibraryTests
 */

declare( strict_types=1 );

$work = sys_get_temp_dir() . '/free-library-origins-' . bin2hex( random_bytes( 6 ) );
mkdir( $work . '/uploads/free-library', 0700, true );
define( 'ABSPATH', $work . '/site/' );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'MINUTE_IN_SECONDS', 60 );

$GLOBALS['work']       = $work;
$GLOBALS['options']    = array();
$GLOBALS['cron']       = array();
$GLOBALS['logged']     = array();

final class WP_Error {
	public function __construct( private $code = '', private $message = '' ) {}
	public function get_error_code() { return $this->code; }
}
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function __( $text ) { return $text; }
function get_option( $name, $fallback = false ) { return $GLOBALS['options'][ $name ] ?? $fallback; }
function update_option( $name, $value ) { $GLOBALS['options'][ $name ] = $value; return true; }
function wp_next_scheduled( $hook ) { return $GLOBALS['cron'][ $hook ] ?? false; }
function wp_schedule_single_event( $at, $hook ) { $GLOBALS['cron'][ $hook ] = $at; return true; }
function get_current_user_id() { return 3; }
function get_userdata( $id ) { return 3 === $id ? (object) array( 'display_name' => 'Ada' ) : false; }
function wp_json_encode( $value, $flags = 0 ) { return json_encode( $value, $flags ); }
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $value ) ); }
function wp_date( $format, $at ) { return gmdate( $format, $at ); }
function wp_upload_dir() { return array( 'basedir' => $GLOBALS['work'] . '/uploads' ); }
function wp_normalize_path( $path ) { return str_replace( '\\', '/', $path ); }
function trailingslashit( $path ) { return rtrim( $path, '/' ) . '/'; }
function apply_filters( $hook, $value ) { return $value; }

/** The part of wpdb the service uses, on SQLite. */
final class Origins_WPDB {
	public $prefix     = 'wp_';
	public $last_error = '';
	public PDO $pdo;

	public function __construct() {
		$this->pdo = new PDO( 'sqlite::memory:', null, null, array( PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_STRINGIFY_FETCHES => true ) );
	}
	public function prepare( $query, ...$args ) {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		return preg_replace_callback(
			'/%[dsi]/',
			function ( $found ) use ( &$args ) {
				$value = array_shift( $args );
				return match ( $found[0] ) {
					'%d' => (string) (int) $value,
					'%i' => '`' . $value . '`',
					default => $this->pdo->quote( (string) $value ),
				};
			},
			$query
		);
	}
	private function attempt( Closure $work, $failed ) {
		$this->last_error = '';
		try {
			return $work();
		} catch ( PDOException $error ) {
			$this->last_error = $error->getMessage();
			return $failed;
		}
	}
	public function query( $sql ) {
		return $this->attempt( fn() => $this->pdo->exec( $sql ), false );
	}
	public function get_results( $sql ) {
		return $this->attempt( fn() => $this->pdo->query( $sql )->fetchAll( PDO::FETCH_ASSOC ), array() );
	}
	public function get_col( $sql ) {
		return $this->attempt( fn() => $this->pdo->query( $sql )->fetchAll( PDO::FETCH_COLUMN ), array() );
	}
	public function esc_like( $text ) { return addcslashes( (string) $text, '_%\\' ); }
}

final class Free_Library_Database {
	public static function instance() { return new self(); }
	public function get_table_name( $name ) { return 'wp_free_library_' . $name; }
}

final class Test_Drive_File {
	public function __construct( private array $said ) {}
	public function getName() { return $this->said['name'] ?? null; }
	public function getMimeType() { return 'application/pdf'; }
	public function getSize() { return $this->said['size'] ?? null; }
	public function getTrashed() { return $this->said['trashed'] ?? false; }
	public function getOriginalFilename() { return $this->said['originalFilename'] ?? null; }
	public function getCreatedTime() { return '2020-05-06T07:08:09.000Z'; }
	public function getMd5Checksum() { return str_repeat( 'b', 32 ); }
	public function getSha256Checksum() { return $this->said['sha256'] ?? null; }
}
final class Free_Library_Google_Drive_API {
	public static bool $connected = true;
	/** Drive ID => what Drive says, `gone`, or `refused`. */
	public static array $files = array();
	public static array $asked = array();
	public static function instance() { return new self(); }
	public function is_authorized() { return self::$connected; }
	public function get_file_details( $id, $fields, &$not_found = null ) {
		self::$asked[] = $id;
		$said          = self::$files[ $id ] ?? 'gone';
		$not_found     = 'gone' === $said;
		return is_array( $said ) ? new Test_Drive_File( $said ) : new WP_Error( 'get_details_failed' );
	}
}

require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-local-storage.php';
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-origins.php';

ini_set( 'error_log', $work . '/log' );

$GLOBALS['wpdb'] = new Origins_WPDB();
$db              = $GLOBALS['wpdb'];
$db->pdo->exec( 'CREATE TABLE wp_free_library_origins (id INTEGER PRIMARY KEY, item_id INT, version_id INT, route TEXT NOT NULL, place TEXT NOT NULL, name TEXT NOT NULL, user_id INT NOT NULL, arrived_at TEXT NOT NULL, size_bytes INT, content_hash TEXT, facts TEXT, found_later INT NOT NULL)' );
$db->pdo->exec( 'CREATE TABLE wp_free_library_item_versions (id INTEGER PRIMARY KEY, item_id INT, source_type TEXT, source_value TEXT, is_encrypted INT, readiness_status TEXT, date_created TEXT)' );
$db->pdo->exec( 'CREATE TABLE wp_free_library_items (id INTEGER PRIMARY KEY)' );

$assertions = 0;
function same( $expected, $actual, $message ) {
	++$GLOBALS['assertions'];
	if ( $expected !== $actual ) {
		fwrite( STDERR, "FAIL: {$message}\n  expected " . json_encode( $expected ) . "\n  got      " . json_encode( $actual ) . "\n" );
		exit( 1 );
	}
}
function version( int $id, string $type, string $value, array $row = array() ): void {
	$row += array( 'id' => $id, 'item_id' => 1, 'source_type' => $type, 'source_value' => $value, 'is_encrypted' => 0, 'readiness_status' => 'ready', 'date_created' => '2020-01-01 00:00:00' );
	$GLOBALS['wpdb']->pdo->prepare( 'INSERT INTO wp_free_library_item_versions (' . implode( ',', array_keys( $row ) ) . ') VALUES (?,?,?,?,?,?,?)' )->execute( array_values( $row ) );
}
function rows( string $where = '1' ): array {
	return $GLOBALS['wpdb']->pdo->query( "SELECT * FROM wp_free_library_origins WHERE {$where} ORDER BY id" )->fetchAll( PDO::FETCH_ASSOC );
}
function reset_all(): void {
	foreach ( array( 'origins', 'item_versions', 'items' ) as $table ) {
		$GLOBALS['wpdb']->pdo->exec( "DELETE FROM wp_free_library_{$table}" );
	}
	$GLOBALS['wpdb']->pdo->exec( 'INSERT INTO wp_free_library_items VALUES (1)' );
	$GLOBALS['options']                       = array();
	$GLOBALS['cron']                          = array();
	Free_Library_Google_Drive_API::$connected = true;
	Free_Library_Google_Drive_API::$files     = array();
	Free_Library_Google_Drive_API::$asked     = array();
}
$hash = 'sha256:' . str_repeat( 'a', 64 );

// A record is written once, unless another arrival is meant.
reset_all();
version( 10, 'local_file', 'a.pdf' );
same( true, Free_Library_Origins::record_file( 10, array( 'route' => 'upload', 'name' => "scan 12\x07 (final).pdf", 'size_bytes' => '123', 'content_hash' => $hash ) ), 'a record is written' );
same( true, Free_Library_Origins::record_file( 10, array( 'route' => 'upload', 'name' => 'second.pdf' ) ), 'a version that has one keeps it' );
same( array( 'scan 12 (final).pdf' ), array_column( rows(), 'name' ), 'without control characters and with nothing added' );
same( true, Free_Library_Origins::record_file( 10, array( 'route' => 'source', 'name' => 'again.pdf' ), true ), 'another arrival is added when asked for' );
same( 2, count( rows() ), 'so there are two' );

// An arrival whose file was found a moment before it could be written down is still kept, once.
version( 15, 'google_drive', 'late' );
Free_Library_Origins::record_file( 15, array( 'found_later' => true, 'user_id' => 0 ) );
Free_Library_Origins::record_file( 15, array( 'route' => 'upload', 'name' => 'late.pdf' ) );
Free_Library_Origins::record_file( 15, array( 'route' => 'upload', 'name' => 'late again.pdf' ) );
Free_Library_Origins::record_file( 15, array( 'found_later' => true, 'user_id' => 0 ) );
same( array( '', 'late.pdf' ), array_column( rows( 'version_id = 15' ), 'name' ), 'what was found later does not hide who brought it' );
$db->pdo->exec( 'DELETE FROM wp_free_library_origins WHERE version_id = 15' );

// An agent's uploads are marked, and the mark ends with the call.
try {
	Free_Library_Origins::by_agent(
		static function () {
			Free_Library_Origins::by_agent( static fn() => null );
			Free_Library_Origins::record_file( 11, array( 'route' => 'upload', 'name' => 'by-agent.pdf' ) );
			Free_Library_Origins::record_file( 12, array( 'route' => 'drive', 'name' => 'chosen.pdf' ) );
			throw new RuntimeException( 'stop' );
		}
	);
} catch ( RuntimeException $error ) {
	Free_Library_Origins::record_file( 13, array( 'route' => 'upload', 'name' => 'by-hand.pdf' ) );
}
same( array( 'agent', 'drive', 'upload' ), array_column( rows( 'version_id > 10' ), 'route' ), 'uploads by an agent are marked, other routes are not' );

// What is wrong is left out, never guessed. A long name is cut.
Free_Library_Origins::record_file( 14, array( 'route' => 'email', 'name' => str_repeat( 'é', 600 ), 'size_bytes' => -1, 'content_hash' => 'sha256:abc', 'facts' => array( 'folder' => array( 'x' ), 'secret' => 'x', 'drive' => array( 'name' => 'n', 'other' => 'x', 'md5' => '' ) ) ) );
$row = rows( 'version_id = 14' )[0];
same( array( '', 512, null, null, '{"drive":{"name":"n"}}' ), array( $row['route'], mb_strlen( $row['name'] ), $row['size_bytes'], $row['content_hash'], $row['facts'] ), 'invalid values are left out' );

// The details of an item have one row, and the read shows the newest of each.
reset_all();
Free_Library_Origins::record_details( 1, array( 'route' => 'list', 'name' => 'Old books', 'facts' => array( 'fields' => array( 'title' => 'catalogue' ), 'lookups' => array( array( 'provider' => 'crossref', 'at' => '2026-12-25T18:00:00Z' ) ) ) ) );
Free_Library_Origins::record_details( 1, array( 'route' => 'source', 'name' => 'later' ) );
Free_Library_Origins::record_file( 20, array( 'route' => 'upload', 'name' => 'first.pdf' ) );
Free_Library_Origins::record_file( 20, array( 'route' => 'source', 'name' => 'newest.pdf', 'place' => 'Shelf', 'user_id' => 9, 'size_bytes' => 5, 'content_hash' => 'xxh128:' . str_repeat( 'c', 32 ), 'facts' => array( 'folder' => 'a/b' ) ), true );
Free_Library_Origins::record_file( 21, array( 'name' => '', 'found_later' => true, 'user_id' => 0 ) );
$of = Free_Library_Origins::of_item( 1, array( 20, 21, 22 ) );
same( array( 'list', 'Old books', 'Ada' ), array( $of['details']['route'], $of['details']['name'], $of['details']['by']['name'] ), 'one row for the details' );
same( 'crossref', $of['details']['lookups'][0]['provider'], 'with its lookups' );
$file = $of['files'][20];
unset( $file['at'] );
same(
	array( 'route' => 'source', 'place' => 'Shelf', 'name' => 'newest.pdf', 'by' => array( 'id' => 9, 'name' => '' ), 'found_later' => false, 'size' => 5, 'content_hash' => 'xxh128:' . str_repeat( 'c', 32 ), 'folder' => 'a/b' ),
	$file,
	'the newest record of a version, with an account that is gone'
);
same( 1, preg_match( '/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/', $of['files'][20]['at'] ), 'dated in GMT' );
same( array( null, true, false ), array( $of['files'][21]['by'], $of['files'][21]['found_later'], isset( $of['files'][21]['size'] ) ), 'found later, by nobody known' );
same( array( 20, 21 ), array_keys( $of['files'] ), 'a version without a record is not there' );

// A table that cannot be used says so and throws nothing.
$db->pdo->exec( 'ALTER TABLE wp_free_library_origins RENAME TO away' );
same( array( false, null ), array( Free_Library_Origins::record_file( 30, array( 'route' => 'upload' ) ), Free_Library_Origins::of_item( 1, array() ) ), 'a failed write is false and a failed read is null' );
$db->pdo->exec( 'ALTER TABLE away RENAME TO wp_free_library_origins' );

// The look back: Drive.
reset_all();
version( 1, 'google_drive', 'one' );
version( 2, 'google_drive', 'one', array( 'item_id' => 0 ) );
version( 3, 'google_drive', 'locked', array( 'is_encrypted' => 1 ) );
version( 4, 'google_drive', 'missing' );
version( 5, 'google_drive', 'binned' );
version( 6, 'google_drive', 'one', array( 'readiness_status' => 'pending' ) );
version( 7, 'local_file', 'bucket://private/x.pdf' );
version( 8, 'google_drive', 'one', array( 'date_created' => gmdate( 'Y-m-d H:i:s' ) ) );
version( 9, 'youtube', 'abc' );
Free_Library_Google_Drive_API::$files = array(
	'one'    => array( 'name' => 'Now.pdf', 'originalFilename' => 'as it came.pdf', 'size' => '77', 'sha256' => str_repeat( 'A', 64 ) ),
	'locked' => array( 'name' => 'x.enc', 'originalFilename' => 'secret.pdf.enc', 'size' => '99', 'sha256' => str_repeat( 'd', 64 ) ),
	'binned' => array( 'trashed' => true ),
);
same( array( 'done' => 5, 'left' => 0 ), ( new Free_Library_Origins() )->look_back(), 'all that can be asked about is' );
same( array( 'one', 'locked', 'missing', 'binned' ), Free_Library_Google_Drive_API::$asked, 'one request for a file, however many versions hold it' );
$found = rows();
same( array( '1', '2', '3' ), array_column( $found, 'version_id' ), 'records for what is there' );
same( array( '', 'as it came.pdf', '0', '1', '77', 'sha256:' . str_repeat( 'a', 64 ) ), array( $found[0]['route'], $found[0]['name'], $found[0]['user_id'], $found[0]['found_later'], $found[0]['size_bytes'], $found[0]['content_hash'] ), 'as Drive remembers it' );
same( 'as it came.pdf', json_decode( $found[0]['facts'], true )['drive']['uploaded_as'], 'with what Drive said' );
same( array( 'secret.pdf', null, null, 'sha256:' . str_repeat( 'd', 64 ) ), array( $found[2]['name'], $found[2]['size_bytes'], $found[2]['content_hash'], json_decode( $found[2]['facts'], true )['stored_hash'] ), 'an encrypted file has only the hash of what is stored' );
same( array( 4, 5 ), $GLOBALS['options'][ Free_Library_Origins::UNANSWERED ], 'what is gone is remembered' );
Free_Library_Google_Drive_API::$asked = array();
( new Free_Library_Origins() )->look_back();
same( array(), Free_Library_Google_Drive_API::$asked, 'and not asked about again' );

// The look back: files on this server, open and private.
reset_all();
file_put_contents( $work . '/uploads/free-library/plain.pdf', 'plain bytes' );
file_put_contents( $work . '/uploads/free-library/locked.pdf.enc', 'cipher' );
version( 1, 'local_file', 'free-library/plain.pdf' );
version( 2, 'local_file', 'free-library/locked.pdf.enc', array( 'is_encrypted' => 1 ) );
version( 3, 'local_file', 'free-library/nowhere.pdf' );
( new Free_Library_Origins() )->look_back();
$found = rows();
same( array( '', '11', 'sha256:' . hash( 'sha256', 'plain bytes' ), null ), array( $found[0]['name'], $found[0]['size_bytes'], $found[0]['content_hash'], $found[0]['facts'] ), 'a plain file is read' );
same( array( null, '{"stored_hash":"sha256:' . hash( 'sha256', 'cipher' ) . '"}' ), array( $found[1]['content_hash'], $found[1]['facts'] ), 'an encrypted one too, as it is stored' );
same( array( 3 ), $GLOBALS['options'][ Free_Library_Origins::UNANSWERED ], 'a file with no path is gone' );

// A file that is there and cannot be read waits for a later run.
reset_all();
version( 1, 'local_file', 'free-library/plain.pdf' );
chmod( $work . '/uploads/free-library/plain.pdf', 0 );
same( array( 'done' => 0, 'left' => 1 ), ( new Free_Library_Origins() )->look_back(), 'a file that cannot be read is not given up' );
same( false, isset( $GLOBALS['options'][ Free_Library_Origins::UNANSWERED ] ), 'nor remembered as gone' );
chmod( $work . '/uploads/free-library/plain.pdf', 0644 );
same( array( 'done' => 1, 'left' => 0 ), ( new Free_Library_Origins() )->look_back(), 'and is recorded once it can be read' );

// One file that Drive always refuses holds back no other.
reset_all();
version( 1, 'google_drive', 'refused' );
version( 2, 'google_drive', 'other' );
Free_Library_Google_Drive_API::$files = array(
	'refused' => 'refused',
	'other'   => 'gone',
);
( new Free_Library_Origins() )->look_back();
same( array( 'refused', 'other' ), Free_Library_Google_Drive_API::$asked, 'the next file is asked about' );
same( array( 2 ), $GLOBALS['options'][ Free_Library_Origins::UNANSWERED ], 'and only a file that is gone is given up' );

// Refusing again and again, Drive is left alone for this run; the server goes on.
reset_all();
for ( $id = 1; $id <= 5; $id++ ) {
	version( $id, 'google_drive', "refused{$id}" );
	Free_Library_Google_Drive_API::$files[ "refused{$id}" ] = 'refused';
}
version( 6, 'local_file', 'free-library/plain.pdf' );
version( 7, 'local_file', 'free-library/plain.pdf' );
same( array( 'done' => 2, 'left' => 5 ), ( new Free_Library_Origins() )->look_back( 5 ), 'Drive files do not hold back the others' );
same( array( 'refused1', 'refused2', 'refused3' ), Free_Library_Google_Drive_API::$asked, 'three refusals are enough' );
same( false, isset( $GLOBALS['options'][ Free_Library_Origins::UNANSWERED ] ), 'and nothing is given up' );
Free_Library_Google_Drive_API::$connected = false;
Free_Library_Google_Drive_API::$asked     = array();
same( array( 'done' => 0, 'left' => 5 ), ( new Free_Library_Origins() )->look_back(), 'nothing is done while Drive is not connected' );
same( array(), Free_Library_Google_Drive_API::$asked, 'and it is not asked' );

// While Drive refuses, the next run is not a minute away.
reset_all();
for ( $id = 1; $id <= 5; $id++ ) {
	version( $id, 'google_drive', "refused{$id}" );
	Free_Library_Google_Drive_API::$files[ "refused{$id}" ] = 'refused';
}
version( 6, 'local_file', 'free-library/plain.pdf' );
Free_Library_Origins::run();
same( true, $GLOBALS['cron'][ Free_Library_Origins::HOOK ] >= time() + 3500, 'Drive is left alone for an hour' );
$GLOBALS['cron'] = array();

// A run comes back while it gets somewhere, sweeps, and forgets what is gone.
reset_all();
for ( $id = 1; $id <= 26; $id++ ) {
	version( $id, 'local_file', 'free-library/plain.pdf' );
}
Free_Library_Origins::run();
same( array( 25, true ), array( count( rows() ), isset( $GLOBALS['cron'][ Free_Library_Origins::HOOK ] ) ), 'a batch, then another run' );
$GLOBALS['cron'] = array();
Free_Library_Origins::run();
same( array( 26, false ), array( count( rows() ), isset( $GLOBALS['cron'][ Free_Library_Origins::HOOK ] ) ), 'none are left' );
Free_Library_Origins::record_details( 1, array( 'route' => 'list' ) );
Free_Library_Origins::record_details( 2, array( 'route' => 'list' ) );
$GLOBALS['options'][ Free_Library_Origins::UNANSWERED ] = array( 2, 900 );
$db->pdo->exec( 'DELETE FROM wp_free_library_item_versions WHERE id = 1' );
Free_Library_Origins::run();
same( array( 0, 1 ), array( count( rows( 'version_id = 1' ) ), count( rows( 'item_id IS NOT NULL' ) ) ), 'records go with their version or item' );
same( array( 2 ), $GLOBALS['options'][ Free_Library_Origins::UNANSWERED ], 'and so does the memory of a version that is gone' );

array_map( 'unlink', glob( $work . '/uploads/free-library/*' ) );
@unlink( $work . '/log' );
rmdir( $work . '/uploads/free-library' );
rmdir( $work . '/uploads' );
rmdir( $work );
echo "Origins: {$assertions} assertions passed.\n";

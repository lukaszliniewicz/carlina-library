<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Standalone contract with its own small doubles.
/**
 * Reading-position sync (ADR-0193): fingerprints, the protocol, the two places and privacy.
 *
 * The classes under test are real and run their SQL against SQLite in memory;
 * WordPress and the policy services are doubles.
 *
 * @package FreeLibraryTests
 */

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'MB_IN_BYTES', 1048576 );
define( 'FREE_LIBRARY_PREFIX', 'free_library' );

$GLOBALS['options']    = array( 'free_library_reading_apps_enabled' => true );
$GLOBALS['transients'] = array();
$GLOBALS['actions']    = array();
$GLOBALS['cron']       = array();
$GLOBALS['current']    = 0;
$GLOBALS['readable']   = array();
$GLOBALS['attached']   = array();
$GLOBALS['users']      = array(
	3 => (object) array( 'ID' => 3, 'user_login' => 'reader', 'user_email' => 'reader@example.test' ),
	4 => (object) array( 'ID' => 4, 'user_login' => 'other', 'user_email' => 'other@example.test' ),
);

class WP_Error {
	public function __construct( private $code = '', private $message = '', private $data = array() ) {}
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
	public function get_error_data() { return $this->data; }
}
class WP_REST_Response {
	public $headers = array();
	public function __construct( public $data = null, public $status = 200 ) {}
	public function header( $name, $value ) { $this->headers[ $name ] = $value; }
}
class Test_Request {
	public function __construct( private array $params ) {}
	public function get_params() { return $this->params; }
	public function get_param( $name ) { return $this->params[ $name ] ?? null; }
}

/** The part of wpdb these classes use, on SQLite, answering as WordPress does. */
final class Test_WPDB {
	public $prefix     = 'wp_';
	public $last_error = '';
	public $insert_id  = 0;
	/** Part of a query that fails. */
	public $fault = '';
	public PDO $pdo;

	public function __construct() {
		$options   = array( PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_STRINGIFY_FETCHES => true );
		$modern    = method_exists( PDO::class, 'connect' );
		$this->pdo = $modern ? PDO::connect( 'sqlite::memory:', null, null, $options ) : new PDO( 'sqlite::memory:', null, null, $options );
		$define    = array( $this->pdo, $modern ? 'createFunction' : 'sqliteCreateFunction' );
		$define( 'SHA2', static fn( $value ) => hash( 'sha256', (string) $value ), 2 );
		$define( 'CONCAT_WS', static fn( $glue, ...$parts ) => implode( $glue, array_filter( $parts, static fn( $part ) => null !== $part ) ), -1 );
		$define( 'SUBSTRING_INDEX', static fn( $value, $glue ) => explode( $glue, (string) $value )[0], 3 );
		$define( 'REGEXP', static fn( $pattern, $value ) => (int) preg_match( '#' . $pattern . '#', (string) $value ), 2 );
	}
	public function prepare( $query, ...$args ) {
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
	/** SQLite has neither of MySQL's two forms of DELETE used here. */
	private function translate( string $sql ): string {
		if ( preg_match( '/^DELETE f FROM (\S+) f (LEFT JOIN .+)$/s', $sql, $m ) ) {
			return "DELETE FROM {$m[1]} WHERE version_id IN (SELECT f.version_id FROM {$m[1]} f {$m[2]})";
		}
		if ( preg_match( '/^DELETE FROM (\S+) WHERE (.+ ORDER BY .+ LIMIT \d+)$/s', $sql, $m ) ) {
			return "DELETE FROM {$m[1]} WHERE rowid IN (SELECT rowid FROM {$m[1]} WHERE {$m[2]})";
		}
		return $sql;
	}
	public function query( $sql ) { return $this->pdo->exec( $this->translate( $sql ) ); }
	public function get_results( $sql, $output = 'OBJECT' ) {
		$this->last_error = '' !== $this->fault && str_contains( $sql, $this->fault ) ? 'lost' : '';
		if ( '' !== $this->last_error ) {
			return array();
		}
		return $this->pdo->query( $sql )->fetchAll( 'ARRAY_A' === $output ? PDO::FETCH_ASSOC : PDO::FETCH_OBJ );
	}
	public function get_row( $sql, $output = 'OBJECT' ) { return $this->get_results( $sql, $output )[0] ?? null; }
	public function esc_like( $text ) { return addcslashes( $text, '_%\\' ); }
	public function get_var( $sql ) {
		if ( preg_match( "/^SHOW TABLES LIKE '(.+)'$/", $sql, $m ) ) {
			// What prepare() and esc_like() escaped is the plain name here.
			$sql = 'SELECT name FROM sqlite_master WHERE name = ' . $this->pdo->quote( str_replace( '\\', '', $m[1] ) );
		}
		$value = $this->pdo->query( $sql )->fetchColumn(); return false === $value ? null : $value; }
	public function get_col( $sql ) { return $this->pdo->query( $sql )->fetchAll( PDO::FETCH_COLUMN ); }
	/** As MySQL counts: one for a new row, two for a replaced one. */
	public function replace( $table, $data ) {
		$key   = isset( $data['version_id'] ) ? array( 'version_id' ) : ( isset( $data['document'] ) ? array( 'user_id', 'document' ) : array( 'id' ) );
		$where = implode( ' AND ', array_map( fn( $column ) => $column . ' = ' . $this->pdo->quote( (string) $data[ $column ] ), $key ) );
		$old   = (int) $this->get_var( "SELECT COUNT(*) FROM {$table} WHERE {$where}" );
		$this->write( 'REPLACE', $table, $data );
		return 1 + $old;
	}
	public function insert( $table, $data ) {
		$this->write( 'INSERT', $table, $data );
		$this->insert_id = (int) $this->pdo->lastInsertId();
		return 1;
	}
	public function update( $table, $data, $where ) {
		unset( $table, $data, $where );
		return 1;
	}
	private function write( string $verb, string $table, array $data ): void {
		$values = array_map( fn( $value ) => null === $value ? 'NULL' : $this->pdo->quote( (string) $value ), $data );
		$this->pdo->exec( "{$verb} INTO {$table} (" . implode( ',', array_keys( $data ) ) . ') VALUES (' . implode( ',', $values ) . ')' );
	}
}
final class Free_Library_Database {
	public static function instance() { return new self(); }
	public function get_table_name( $name ) { return 'wp_free_library_' . $name; }
}
final class Free_Library_Membership_Adapter {
	public static function is_approved_principal( $user_id ) { return isset( $GLOBALS['users'][ $user_id ] ); }
}
final class Free_Library_Policy_Service {
	/** Nobody is limited here (ADR-0220). */
	public static function conceals_item( $item, int $user = 0 ): bool {
		return false;
	}
	public static function decide_item_content_read( $item, $token = '' ) {
		unset( $token );
		return array( 'allowed' => ! empty( $GLOBALS['readable'][ get_current_user_id() ][ (int) $item->id ] ) );
	}
	public static function allows_publication_state( $item, int $user_id ) { unset( $item, $user_id ); return false; }
}
final class Free_Library_Local_Storage {
	public function __construct( $create = true ) { unset( $create ); }
	public function get_path( $value ) { return is_file( $GLOBALS['dir'] . '/' . $value ) ? $GLOBALS['dir'] . '/' . $value : false; }
}
/** Stands in for the service that sends a linked file: the states it answers, and its real remote reader. */
final class Free_Library_Linked_File_Service {
	public static function refusal( string $state ): WP_Error { return new WP_Error( $state ); }
	public function open( object $version ): array {
		$GLOBALS['opened'][] = (int) $version->id;
		$linked              = $GLOBALS['linked'][ $version->source_value ];
		if ( 'ok' !== $linked->state ) {
			return array( 'state' => $linked->state, 'file' => null, 'size' => null, 'retry_after' => 0 );
		}
		$size = strlen( $linked->content );
		return array( 'state' => 'ok', 'file' => new Free_Library_Open_Remote_File( $linked, 'book', '"v1"', $size, static fn() => array( 'state' => 'unavailable' ) ), 'size' => $size, 'retry_after' => 0 );
	}
}
final class Free_Library_REST_API {
	public static function instance() { return new self(); }
	public function get_namespace() { return 'free-library/v1'; }
}

function __( $text ) { return $text; }
function _x( $text, $context ) { unset( $context ); return $text; }
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function get_option( $name, $fallback = false ) { return $GLOBALS['options'][ $name ] ?? $fallback; }
function get_transient( $key ) { return $GLOBALS['transients'][ $key ] ?? false; }
function set_transient( $key, $value ) { $GLOBALS['transients'][ $key ] = $value; return true; }
function wp_unslash( $value ) { return stripslashes( $value ); }
function sanitize_text_field( $value ) { return trim( preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( (string) $value ) ) ); }
function wp_json_encode( $value ) { return json_encode( $value ); }
function get_userdata( $id ) { return $GLOBALS['users'][ $id ] ?? false; }
function get_user_by( $field, $value ) {
	foreach ( $GLOBALS['users'] as $user ) {
		if ( 'email' === $field && $value === $user->user_email ) {
			return $user;
		}
	}
	return false;
}
function sanitize_email( $value ) { return trim( (string) $value ); }
function absint( $value ) { return abs( (int) $value ); }
function is_email( $value ) { return str_contains( (string) $value, '@' ) ? $value : false; }
function get_current_user_id() { return $GLOBALS['current']; }
function wp_set_current_user( $id ) { $GLOBALS['current'] = (int) $id; }
function get_bloginfo() { return 'Reading &amp; Room'; }
function wp_specialchars_decode( $value, $flags = ENT_NOQUOTES ) { return htmlspecialchars_decode( $value, $flags ); }
function wp_timezone() { return new DateTimeZone( 'Asia/Kolkata' ); }
function get_attached_file( $id ) { return $GLOBALS['attached'][ $id ] ?? false; }
function apply_filters( $hook, $value ) { unset( $hook ); return $value; }
function free_library_decrypt( $content ) { return str_starts_with( $content, 'SEALED:' ) ? strrev( substr( $content, 7 ) ) : new WP_Error( 'decrypt' ); }
function free_library_get_request_share_token() { return ''; }
function free_library_reader_format_for_version( $version ) { return $version->file_type; }
function add_action( $hook, $callback, $priority = 10, $args = 1 ) { unset( $priority, $args ); $GLOBALS['actions'][ $hook ][] = $callback; }
function wp_next_scheduled( $hook ) { return $GLOBALS['cron'][ $hook ] ?? false; }
function wp_schedule_single_event( $at, $hook ) { $GLOBALS['cron'][ $hook ] = $at; return true; }
function wp_unschedule_event( $at, $hook ) { unset( $at, $GLOBALS['cron'][ $hook ] ); return true; }

$root = dirname( __DIR__ ) . '/free-library/includes/';
foreach ( array(
	'core/class-free-library-source-boundary-migration.php',
	'core/interface-free-library-remote-source-client.php',
	'services/class-free-library-open-remote-file.php',
	'core/class-free-library-app-connection-store.php',
	'core/class-free-library-app-access.php',
	'core/class-free-library-version-withdrawal.php',
	'core/class-free-library-document-files.php',
	'core/class-free-library-document-fingerprints.php',
	'core/class-free-library-app-positions.php',
	'core/class-free-library-privacy-service.php',
	'services/class-free-library-opds-feed.php',
	'services/class-free-library-reading-sync.php',
	'rest-api/class-free-library-rest-downloads-controller.php',
	'rest-api/class-free-library-rest-reading-controller.php',
) as $file ) {
	require_once $root . $file;
}

$assertions = 0;
function check( $condition, $message ) {
	++$GLOBALS['assertions'];
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

$GLOBALS['dir'] = sys_get_temp_dir() . '/reading-sync-' . bin2hex( random_bytes( 6 ) );
mkdir( $GLOBALS['dir'] );
register_shutdown_function(
	static function () {
		array_map( 'unlink', glob( $GLOBALS['dir'] . '/*' ) );
		rmdir( $GLOBALS['dir'] );
	}
);
/** Fixed content, so that the fingerprints below can be worked out elsewhere. */
function bytes( int $length ): string {
	$content = '';
	for ( $i = 0; $i < $length; $i++ ) {
		$content .= chr( ( $i * 7 + ( $i >> 8 ) * 13 ) % 256 );
	}
	return $content;
}
function file_of( string $name, string $content ): string {
	file_put_contents( $GLOBALS['dir'] . '/' . $name, $content );
	return $GLOBALS['dir'] . '/' . $name;
}

// Worked out with coreutils, not with the code under test: for each offset below the size,
// `dd iflag=skip_bytes,count_bytes skip=<offset> count=1024`, all piped into `md5sum`.
$known = array(
	0     => 'd41d8cd98f00b204e9800998ecf8427e',
	500   => '0131bdba3d8f463a2e7b165ca3df938e',
	1024  => '08da22d8978f7417f5f035946d36103d',
	5000  => '036456d1c6b08b33dc7ca9b798178367',
	70000 => '0d844fc0bc422898590cededf259d026',
);
foreach ( $known as $size => $expected ) {
	check( Free_Library_Document_Fingerprints::of_file( file_of( "size{$size}", bytes( $size ) ) ) === $expected, "the fingerprint of {$size} bytes is KOReader's" );
}
check( '' === Free_Library_Document_Fingerprints::of_file( $GLOBALS['dir'] . '/missing' ), 'a file that cannot be read has none' );

$wpdb = new Test_WPDB();
foreach ( array(
	'CREATE TABLE wp_free_library_app_connections (id INTEGER PRIMARY KEY, user_id INT, name TEXT, secret_hash TEXT, created_at TEXT, last_used_at TEXT, last_used_for TEXT)',
	'CREATE TABLE wp_free_library_app_positions (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INT, document TEXT, progress TEXT, percentage REAL, device TEXT, device_id TEXT, updated_at INT, UNIQUE (user_id, document))',
	'CREATE TABLE wp_free_library_document_fingerprints (version_id INT PRIMARY KEY, fingerprint TEXT, source_hash TEXT, made_at INT)',
	'CREATE TABLE wp_free_library_items (id INTEGER PRIMARY KEY, status TEXT)',
	'CREATE TABLE wp_free_library_item_versions (id INTEGER PRIMARY KEY, item_id INT, file_type TEXT, source_type TEXT, source_value TEXT, is_encrypted INT DEFAULT 0, original_filename TEXT, readiness_status TEXT DEFAULT \'ready\', version_role TEXT DEFAULT \'main\', source_metadata TEXT)',
	'CREATE TABLE wp_free_library_reading_progress (id INTEGER PRIMARY KEY, user_id INT, item_id INT, version_id INT, format TEXT, locator_json TEXT, progress_percent TEXT, last_read_at TEXT, created_at TEXT, updated_at TEXT)',
) as $ddl ) {
	$wpdb->pdo->exec( $ddl );
}
function add_version( int $id, int $item, string $type, string $name, array $more = array() ): void {
	global $wpdb;
	$wpdb->insert( 'wp_free_library_item_versions', $more + array( 'id' => $id, 'item_id' => $item, 'file_type' => $type, 'source_type' => 'local_file', 'source_value' => $name, 'original_filename' => "book.{$type}" ) );
}
function fingerprint_of( int $version_id ) {
	global $wpdb;
	return $wpdb->get_var( "SELECT fingerprint FROM wp_free_library_document_fingerprints WHERE version_id = {$version_id}" );
}
function count_rows( string $table, string $where = '1=1' ): int {
	global $wpdb;
	return (int) $wpdb->get_var( "SELECT COUNT(*) FROM wp_free_library_{$table} WHERE {$where}" );
}

$passwords = array();
foreach ( array( 3 => 'reader', 4 => 'other' ) as $id => $login ) {
	$passwords[ $login ] = md5( Free_Library_App_Connection_Store::create( $id, 'e-reader' )['password'] );
}
/** One request, as KOReader makes it. */
function call( string $method, string $path, $body = null, string $login = 'reader', ?string $key = null ) {
	global $passwords;
	$GLOBALS['current']    = 0;
	$_SERVER['REMOTE_ADDR'] = '192.0.2.1';
	$response = ( new Free_Library_Reading_Sync() )->respond( $path, $method, $login, $key ?? ( $passwords[ $login ] ?? '' ), null === $body ? '' : ( is_string( $body ) ? $body : json_encode( $body ) ) );
	return null === $response ? null : array( $response['status'], $response['body'], $response['headers'] );
}
function answered( $response, int $status, string $body ): bool {
	return null !== $response && $response[0] === $status && $response[1] === $body && 'private, no-store' === $response[2]['Cache-Control'];
}

// The protocol.
check( answered( call( 'GET', 'healthcheck', null, '' ), 200, '{"state":"OK"}' ), 'the health check needs no password' );
check( answered( call( 'POST', 'users/create', array( 'username' => 'x', 'password' => 'y' ), '' ), 402, '{"code":2005,"message":"Accounts are made on the library\'s website. Sign in with your user name and an app password from My Library."}' ), 'accounts cannot be made here' );
check( answered( call( 'GET', 'users/auth' ), 200, '{"authorized":"OK"}' ), 'the app password signs in' );
check( answered( call( 'GET', 'users/auth', null, 'reader', strtoupper( $passwords['reader'] ) ), 200, '{"authorized":"OK"}' ), 'whatever the case of the key' );
check( answered( call( 'GET', 'users/auth', null, 'reader', md5( 'wrong' ) ), 401, '{"code":2001,"message":"Unauthorized"}' ), 'a wrong key does not' );
check( answered( call( 'GET', 'users/auth', null, '' ), 401, '{"code":2001,"message":"Unauthorized"}' ), 'nor none' );
$document = str_repeat( 'ab', 16 );
check( answered( call( 'GET', "syncs/progress/{$document}" ), 200, '{}' ), 'nothing known is an empty object' );
check( answered( call( 'GET', '/users/auth' ), 200, '{"authorized":"OK"}' ), 'a server address typed with a closing slash works' );
check( null === call( 'GET', 'syncs' ) && null === call( 'GET', 'users/me' ), 'there is nothing at other addresses' );
check( 405 === call( 'DELETE', "syncs/progress/{$document}" )[0] && 405 === call( 'POST', 'syncs/progress' )[0], 'other methods are refused' );

$place = array( 'document' => $document, 'progress' => '/body/DocFragment[4]/body/div/p[3]/text().0', 'percentage' => 0.3125, 'device' => 'Kobo', 'device_id' => 'K1' );
foreach ( array( 'document' => array( '../etc', 'abc', $document . "\n", str_repeat( 'g', 32 ), null ) ) as $field => $values ) {
	foreach ( $values as $value ) {
		check( answered( call( 'PUT', 'syncs/progress', array( $field => $value ) + $place ), 403, '{"code":2004,"message":"Field \'document\' not provided."}' ), 'a document is 32 hexadecimal characters' );
	}
}
foreach ( array( 'progress' => array( '', str_repeat( 'x', 1001 ), null, array() ), 'percentage' => array( -0.1, 1.01, 'half', null ), 'device' => array( '', null, 7 ) ) as $field => $values ) {
	foreach ( $values as $value ) {
		check( answered( call( 'PUT', 'syncs/progress', array( $field => $value ) + $place ), 403, '{"code":2003,"message":"Invalid request"}' ), "a bad {$field} is refused" );
	}
}
check( 403 === call( 'PUT', 'syncs/progress', 'not json' )[0], 'a body that is not JSON is refused' );
check( 403 === call( 'GET', 'syncs/progress/nothex' )[0], 'also in the address' );
check( 401 === call( 'PUT', 'syncs/progress', $place, 'reader', md5( 'wrong' ) )[0] && 0 === count_rows( 'app_positions' ), 'nothing is kept without the password' );

$put = call( 'PUT', 'syncs/progress', $place );
check( 200 === $put[0] && 1 === preg_match( '/\A\{"document":"' . $document . '","timestamp":(\d+)\}\z/', $put[1], $m ) && abs( time() - (int) $m[1] ) < 5, 'a place is stamped on arrival' );
$get = call( 'GET', "syncs/progress/{$document}" );
check( answered( $get, 200, '{"document":"' . $document . '","percentage":0.3125,"progress":"\/body\/DocFragment[4]\/body\/div\/p[3]\/text().0","device":"Kobo","device_id":"K1","timestamp":' . $m[1] . '}' ), 'and given back as it was sent' );
check( answered( call( 'GET', "syncs/progress/{$document}", null, 'other' ), 200, '{}' ), 'nobody else sees it' );

call( 'PUT', 'syncs/progress', array( 'progress' => 12, 'percentage' => 0.5, 'device' => str_repeat( 'é', 120 ), 'device_id' => 'P' ) + $place );
$second = json_decode( call( 'GET', "syncs/progress/{$document}" )[1], true );
check( '12' === $second['progress'] && str_repeat( 'é', 100 ) === $second['device'] && 1 === count_rows( 'app_positions' ), 'a second device replaces the place; a page number is kept as text and names are cut' );

// Wrong passwords are limited.
for ( $i = 0; $i < 10; $i++ ) {
	call( 'GET', 'users/auth', null, 'other', md5( 'wrong' ) );
}
$limited = call( 'GET', 'users/auth', null, 'other' );
check( 429 === $limited[0] && (int) $limited[2]['Retry-After'] > 0, 'too many wrong passwords answer 429 with Retry-After' );
$GLOBALS['transients'] = array();

$GLOBALS['options']['free_library_reading_apps_enabled'] = false;
check( null === call( 'GET', 'healthcheck' ) && null === call( 'GET', 'users/auth' ), 'off, the addresses do not exist' );
$GLOBALS['options']['free_library_reading_apps_enabled'] = true;

// A place that arrives before its book has a fingerprint.
$pdf = bytes( 5000 );
file_of( 'a.pdf', $pdf );
$wpdb->insert( 'wp_free_library_items', array( 'id' => 20, 'status' => 'publish' ) );
add_version( 1, 20, 'pdf', 'a.pdf' );
$pdf_print = $known[5000];
call( 'PUT', 'syncs/progress', array( 'document' => $pdf_print, 'progress' => '7', 'percentage' => 0.2, 'device' => 'Kobo', 'device_id' => 'K1' ) );
check( null === Free_Library_App_Positions::for_item( 3, 20 ) && null === fingerprint_of( 1 ), 'the work is not yet known by that name, and the request read no file' );

// Recognising after a delivery: only once the response is out.
Free_Library_Document_Fingerprints::after_delivery( 1 );
check( null === fingerprint_of( 1 ) && 1 === count( $GLOBALS['actions']['shutdown'] ), 'nothing is read while the file is sent' );
$GLOBALS['actions']['shutdown'][0]();
check( fingerprint_of( 1 ) === $pdf_print, 'the delivered file is recognised afterwards' );
check( 7 === (int) Free_Library_App_Positions::for_item( 3, 20 )['progress'], 'and the earlier place finds its work' );
check( null === Free_Library_App_Positions::for_item( 4, 20 ), "another person's place is never found" );
$GLOBALS['options']['free_library_reading_apps_enabled'] = false;
$wpdb->pdo->exec( 'DELETE FROM wp_free_library_document_fingerprints' );
Free_Library_Document_Fingerprints::ensure( 1 );
Free_Library_Document_Fingerprints::run();
Free_Library_Document_Fingerprints::schedule();
check( null === fingerprint_of( 1 ) && array() === $GLOBALS['cron'], 'nothing runs while reading apps are off' );
$GLOBALS['options']['free_library_reading_apps_enabled'] = true;

// The cron run: encrypted, media library, unreadable and unsuitable files.
$plain = bytes( 70000 );
file_of( 'b.epub.enc', 'SEALED:' . strrev( $plain ) );
$GLOBALS['attached'][55] = file_of( 'c.pdf', bytes( 500 ) );
$wpdb->insert( 'wp_free_library_items', array( 'id' => 21, 'status' => 'publish' ) );
add_version( 2, 21, 'epub', 'b.epub.enc', array( 'is_encrypted' => 1 ) );
add_version( 3, 22, 'pdf', '55', array( 'source_type' => 'media_library_id' ) );
add_version( 4, 23, 'pdf', 'gone.pdf' );
add_version( 5, 24, 'mobi', 'a.pdf' );
add_version( 6, 25, 'pdf', 'https://elsewhere.test/a.pdf', array( 'source_type' => 'url' ) );
Free_Library_Document_Fingerprints::run();
check( fingerprint_of( 2 ) === $known[70000], 'an encrypted file is recognised by its plain content' );
check( $known[500] === fingerprint_of( 3 ) && fingerprint_of( 1 ) === $pdf_print, 'files in the media library too' );
check( '' === fingerprint_of( 4 ) && null === fingerprint_of( 5 ) && 0 === count_rows( 'document_fingerprints', 'version_id = 6' ), 'only EPUB and PDF files the Library holds' );
$due = $GLOBALS['cron'][ Free_Library_Document_Fingerprints::HOOK ];
check( abs( $due - ( time() + 86400 ) ) < 5, 'a file that cannot be read is tried again a day later, not at once' );
file_of( 'gone.pdf', bytes( 1024 ) );
Free_Library_Document_Fingerprints::run();
check( '' === fingerprint_of( 4 ), 'and not before' );
$wpdb->pdo->exec( 'UPDATE wp_free_library_document_fingerprints SET made_at = made_at - 86401 WHERE version_id = 4' );
$GLOBALS['cron'] = array();
Free_Library_Document_Fingerprints::run();
check( fingerprint_of( 4 ) === $known[1024] && array() === $GLOBALS['cron'], 'then it is read, and with nothing left no run is scheduled' );

// A delivery may read what a cron run could not, and does not repeat its own failure on every download.
function deliver( int $version_id ): void {
	Free_Library_Document_Fingerprints::after_delivery( $version_id );
	Free_Library_Document_Fingerprints::after_response();
}
add_version( 7, 26, 'pdf', 'late.pdf' );
Free_Library_Document_Fingerprints::run();
file_of( 'late.pdf', bytes( 1024 ) );
deliver( 7 );
check( fingerprint_of( 7 ) === $known[1024], 'a delivery tries a file that the run has just failed on' );
unlink( $GLOBALS['dir'] . '/late.pdf' );
$wpdb->pdo->exec( 'DELETE FROM wp_free_library_document_fingerprints WHERE version_id = 7' );
deliver( 7 );
file_of( 'late.pdf', bytes( 1024 ) );
deliver( 7 );
check( $known[1024] !== fingerprint_of( 7 ), 'but not one that a delivery has just failed on' );
$GLOBALS['cron'] = array();
Free_Library_Document_Fingerprints::run();
check( $known[1024] !== fingerprint_of( 7 ) && abs( $GLOBALS['cron'][ Free_Library_Document_Fingerprints::HOOK ] - time() - 86400 ) < 5, 'the run waits a day for that one too' );
$wpdb->pdo->exec( 'UPDATE wp_free_library_document_fingerprints SET made_at = made_at - 86401 WHERE version_id = 7' );
Free_Library_Document_Fingerprints::run();
check( fingerprint_of( 7 ) === $known[1024], 'and then reads it' );

for ( $i = 100; $i < 130; $i++ ) {
	add_version( $i, 30, 'pdf', 'a.pdf' );
}
Free_Library_Document_Fingerprints::run();
check( 25 === count_rows( 'document_fingerprints', 'version_id >= 100' ) && abs( $GLOBALS['cron'][ Free_Library_Document_Fingerprints::HOOK ] - time() - 60 ) < 5, 'a run takes 25 files and schedules the next while some are left' );
$wpdb->pdo->exec( 'DELETE FROM wp_free_library_item_versions WHERE id >= 100' );

// A replaced file is read again; a deleted or replaced version loses its fingerprint.
file_of( 'new.pdf', bytes( 500 ) );
$wpdb->pdo->exec( "UPDATE wp_free_library_item_versions SET source_value = 'new.pdf' WHERE id = 4" );
Free_Library_Document_Fingerprints::run();
check( fingerprint_of( 4 ) === $known[500], 'a new file under the same version is noticed' );
touch( file_of( 'new.pdf', bytes( 1024 ) ), time() - 5 );
clearstatcache();
Free_Library_Document_Fingerprints::ensure( 4 );
check( fingerprint_of( 4 ) === $known[500], 'a file as old as its fingerprint is not read again' );
touch( file_of( 'new.pdf', bytes( 1024 ) ), time() + 5 );
clearstatcache();
Free_Library_Document_Fingerprints::ensure( 4 );
check( fingerprint_of( 4 ) === $known[1024], 'a file written over the old one is' );
$wpdb->pdo->exec( "UPDATE wp_free_library_item_versions SET source_metadata = '{\"pdf_replacement\":{\"replaced_by\":9}}' WHERE id = 4" );
$wpdb->pdo->exec( 'DELETE FROM wp_free_library_item_versions WHERE id = 3' );
Free_Library_Document_Fingerprints::run();
check( null === fingerprint_of( 4 ) && 0 === count_rows( 'document_fingerprints', 'version_id IN (3, 100)' ), 'replaced and deleted versions lose theirs' );

// The Library's place for an app.
function save_progress( int $user, int $item, int $version, string $format, array $locator, float $percent, int $seconds_from_now ): void {
	global $wpdb;
	$wpdb->pdo->exec( "DELETE FROM wp_free_library_reading_progress WHERE user_id = {$user} AND version_id = {$version}" );
	$at = ( new DateTimeImmutable( '@' . ( time() + $seconds_from_now ) ) )->setTimezone( wp_timezone() )->format( 'Y-m-d H:i:s' );
	$wpdb->insert( 'wp_free_library_reading_progress', array( 'user_id' => $user, 'item_id' => $item, 'version_id' => $version, 'format' => $format, 'locator_json' => json_encode( $locator ), 'progress_percent' => number_format( $percent, 2, '.', '' ), 'last_read_at' => $at, 'created_at' => $at, 'updated_at' => $at ) );
}
function app_gets( string $document ): array {
	return json_decode( call( 'GET', "syncs/progress/{$document}" )[1], true );
}
$GLOBALS['readable'][3] = array( 20 => true, 21 => true );
save_progress( 3, 20, 1, 'pdf', array( 'page' => 30 ), 60, -3600 );
check( '7' === app_gets( $pdf_print )['progress'], 'an older Library place is not sent' );
save_progress( 3, 20, 1, 'pdf', array( 'page' => 30 ), 60, 3600 );
$library = app_gets( $pdf_print );
check( array( 'document', 'percentage', 'progress', 'device', 'device_id', 'timestamp' ) === array_keys( $library ) && '30' === $library['progress'] && 0.6 === $library['percentage'] && 'Reading & Room' === $library['device'] && 'library' === $library['device_id'] && abs( $library['timestamp'] - time() - 3600 ) < 5, 'a later one is, as a page, under the site name' );
check( answered( call( 'GET', "syncs/progress/{$pdf_print}", null, 'other' ), 200, '{}' ), 'never to somebody else' );
foreach ( array( 'SELECT progress, percentage' => 'the app\'s place', 'SELECT p.item_id, p.format' => 'its own' ) as $fault => $which ) {
	$wpdb->fault = $fault;
	check( 502 === call( 'GET', "syncs/progress/{$pdf_print}" )[0], "a failed lookup of {$which} is not an answer" );
}
$wpdb->fault = '';
$wpdb->pdo->exec( "UPDATE wp_free_library_item_versions SET source_metadata = '{\"changed\":1}' WHERE id = 1" );
check( '7' === app_gets( $pdf_print )['progress'] && null === Free_Library_App_Positions::for_item( 3, 20 ), 'a changed file is not taken for the one that was recognised' );
Free_Library_Document_Fingerprints::ensure( 1 );
check( '30' === app_gets( $pdf_print )['progress'] && null !== Free_Library_App_Positions::for_item( 3, 20 ), 'until it is recognised again' );
$GLOBALS['readable'][3][20] = false;
check( '7' === app_gets( $pdf_print )['progress'], 'nor for a work this person may no longer open' );
$GLOBALS['readable'][3][20] = true;

$epub_print = $known[70000];
save_progress( 3, 21, 2, 'epub', array( 'cfi' => 'epubcfi(/6/2[cover]!/4/2)' ), 1, 100 );
check( array() === app_gets( $epub_print ), 'the first chapter is where an app starts anyway' );
save_progress( 3, 21, 2, 'epub', array( 'cfi' => 'epubcfi(/6/14[c7]!/4/2/6,/1:0,/1:9)' ), 44.5, 100 );
$library = app_gets( $epub_print );
check( '/body/DocFragment[7]/body' === $library['progress'] && 0.445 === $library['percentage'], 'a later chapter is sent as its beginning' );
foreach ( array( '/body/DocFragment[7]/body/p[9]/text().4' => 'the same', '/body/DocFragment[9]/body' => 'a later', '/FictionBook/body' => 'an unreadable' ) as $progress => $which ) {
	call( 'PUT', 'syncs/progress', array( 'document' => $epub_print, 'progress' => $progress, 'percentage' => 0.1, 'device' => 'Kobo' ) );
	save_progress( 3, 21, 2, 'epub', array( 'cfi' => 'epubcfi(/6/14!/4/2)' ), 44, 100 );
	check( app_gets( $epub_print )['progress'] === $progress, "nobody is thrown back from {$which} chapter" );
}
call( 'PUT', 'syncs/progress', array( 'document' => $epub_print, 'progress' => '/body/DocFragment/body/p', 'percentage' => 0.1, 'device' => 'Kobo' ) );
check( '/body/DocFragment[7]/body' === app_gets( $epub_print )['progress'], 'a path without a number is the first chapter' );

// The app's place for the reader.
function reader( array $params, int $user = 3 ) {
	$GLOBALS['current'] = $user;
	return ( new Free_Library_REST_Reading_Controller() )->get_progress( new Test_Request( $params ) );
}
call( 'PUT', 'syncs/progress', array( 'document' => $pdf_print, 'progress' => '12', 'percentage' => 0.25, 'device' => 'Kobo' ) );
save_progress( 3, 20, 1, 'pdf', array( 'page' => 30 ), 60, -3600 );
$offered = reader( array( 'version_id' => 1 ) )->data['app_position'];
check( array( 'kind', 'page', 'percentage', 'device', 'at' ) === array_keys( $offered ) && 'page' === $offered['kind'] && 12 === $offered['page'] && 0.25 === $offered['percentage'] && 'Kobo' === $offered['device'] && 1 === preg_match( '/\A\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ\z/', $offered['at'] ), "the reader is offered the app's later page" );
check( 12 === reader( array( 'item_id' => 20 ) )->data['app_position']['page'], 'also when asked by work' );
$elsewhere = array( 'format' => 'epub', 'locator_json' => '{"cfi":"epubcfi(/6/24!/4/2)"}', 'updated_at' => '2020-01-01 00:00:00' );
check( 12 === ( Free_Library_App_Positions::for_reader( 3, 20, 0, $elsewhere )['page'] ?? null ), "a place in the work's EPUB does not hide one in its PDF" );
save_progress( 3, 20, 1, 'pdf', array( 'page' => 30 ), 60, 3600 );
check( null === reader( array( 'version_id' => 1 ) )->data['app_position'], 'not an older one' );
save_progress( 3, 20, 1, 'pdf', array( 'page' => 12 ), 25, -3600 );
check( null === reader( array( 'version_id' => 1 ) )->data['app_position'], 'nor the same page' );
call( 'PUT', 'syncs/progress', array( 'document' => $epub_print, 'progress' => '/body/DocFragment[5]/body/p', 'percentage' => 0.4, 'device' => 'Kobo' ) );
save_progress( 3, 21, 2, 'epub', array( 'cfi' => 'epubcfi(/6/14!/4/2)' ), 44, -3600 );
$offered = reader( array( 'version_id' => 2 ) )->data['app_position'];
check( 'chapter' === $offered['kind'] && 5 === $offered['chapter'] && ! isset( $offered['page'] ), 'an EPUB is offered by chapter, earlier chapters too' );
$wpdb->pdo->exec( 'DELETE FROM wp_free_library_reading_progress' );
check( 204 === reader( array( 'version_id' => 2 ) )->status, 'without a saved place the answer stays empty for an unaware reader' );
check( 5 === reader( array( 'version_id' => 2, 'with_app_position' => '1' ) )->data['app_position']['chapter'], 'and names the app\'s place for one that asks' );
$GLOBALS['readable'][4] = array( 21 => true );
check( 204 === reader( array( 'version_id' => 2, 'with_app_position' => '1' ), 4 )->status, "another person's place is not offered" );
check( 403 === reader( array( 'version_id' => 1 ), 4 )->get_error_data()['status'], 'the route keeps its own checks' );

// A place in a recording is for clients that ask for it (ADR-0210).
save_progress( 3, 20, 1, 'pdf', array( 'page' => 30 ), 60, -3600 );
save_progress( 3, 20, 8, 'audio', array( 'format' => 'audio', 'seconds' => 725.5, 'duration' => 3600 ), 20, 0 );
check( 1 === (int) reader( array( 'item_id' => 20 ) )->data['version_id'], 'a client that knows only text is told of the place in the text' );
$latest = reader( array( 'item_id' => 20, 'with_recordings' => '1' ) )->data;
check( 8 === (int) $latest['version_id'] && 'audio' === $latest['format'] && 725.5 === $latest['locator']['seconds'], 'one that asks is told of the later one in the recording' );
$wpdb->pdo->exec( "DELETE FROM wp_free_library_reading_progress WHERE format = 'pdf'" );
check( 204 === reader( array( 'item_id' => 20 ) )->status, 'and without another place there is none' );
$wpdb->pdo->exec( 'DELETE FROM wp_free_library_reading_progress' );

// Five thousand documents a person; the oldest go.
$wpdb->pdo->exec( 'DELETE FROM wp_free_library_app_positions' );
$wpdb->pdo->beginTransaction();
for ( $i = 1; $i <= 5000; $i++ ) {
	$wpdb->insert( 'wp_free_library_app_positions', array( 'user_id' => 3, 'document' => md5( (string) $i ), 'progress' => '1', 'percentage' => 0, 'device' => 'd', 'device_id' => '', 'updated_at' => 1000 + $i ) );
}
$wpdb->pdo->commit();
call( 'PUT', 'syncs/progress', array( 'document' => $document, 'progress' => '1', 'percentage' => 0, 'device' => 'd' ), 'other' );
call( 'PUT', 'syncs/progress', array( 'document' => $document, 'progress' => '1', 'percentage' => 0, 'device' => 'd' ) );
check( 5000 === count_rows( 'app_positions', 'user_id = 3' ) && 0 === count_rows( 'app_positions', "document = '" . md5( '1' ) . "'" ) && 1 === count_rows( 'app_positions', "document = '" . md5( '2' ) . "'" ) && 1 === count_rows( 'app_positions', 'user_id = 4' ), "the person's oldest document makes room" );

// Privacy.
$wpdb->pdo->exec( "DELETE FROM wp_free_library_app_positions WHERE user_id = 3 AND document <> '{$document}'" );
$export = Free_Library_Privacy_Service::export_app_positions( 'reader@example.test', 1 );
check( $export['done'] && 1 === count( $export['data'] ) && array( $document, '1' ) === array_slice( array_column( $export['data'][0]['data'], 'value' ), 0, 2 ), 'the export holds the person\'s own places' );
check( isset( Free_Library_Privacy_Service::register_exporters( array() )['free-library-reading-positions'], Free_Library_Privacy_Service::register_erasers( array() )['free-library-reading-positions'] ), 'exporter and eraser are registered' );
check( true === Free_Library_Privacy_Service::erase_app_positions( 'reader@example.test', 1 )['items_removed'] && 0 === count_rows( 'app_positions', 'user_id = 3' ) && 1 === count_rows( 'app_positions', 'user_id = 4' ), 'erasure removes them and nobody else\'s' );
check( 1 === preg_match( "/'app_connections', 'app_positions' \\) as \\\$workspace/", file_get_contents( $root . 'core/class-free-library-privacy-service.php' ) ), 'they go with a deleted account' );

// Linked files (ADR-0185): only the samples are asked of the source.
final class Test_Source implements Free_Library_Remote_Source_Client {
	public array $ranges = array();
	public function __construct( public string $content, public string $state = 'ok' ) {}
	public function read_range( string $path, int $offset, int $length, ?string $etag, callable $write ): array {
		$this->ranges[] = array( $offset, $length );
		$write( substr( $this->content, $offset, $length ) );
		return array( 'state' => 'ok' );
	}
	public function stat_file( string $path ): array { return array(); }
	public function stat_folder( string $path ): array { return array(); }
	public function list_folder( string $path, callable $each, ?int $most_pages = null ): array { return array(); }
}
foreach ( array(
	'CREATE TABLE wp_free_library_source_links (item_version_id INT PRIMARY KEY, source_id INT, source_object_id INT, revision INT, link_state TEXT, accepted_size_bytes INT, accepted_etag_fingerprint TEXT)',
	'CREATE TABLE wp_free_library_source_objects (id INT PRIMARY KEY, size_bytes INT, modified_at TEXT, etag_fingerprint TEXT)',
	'CREATE TABLE wp_free_library_source_link_events (id INT)',
	'CREATE TABLE wp_free_library_catalogue_sources (id INT PRIMARY KEY, readiness_state TEXT)',
	"INSERT INTO wp_free_library_catalogue_sources VALUES (1, 'ready'), (2, 'ready'), (3, 'ready')",
	'DELETE FROM wp_free_library_item_versions',
	'DELETE FROM wp_free_library_document_fingerprints',
) as $ddl ) {
	$wpdb->pdo->exec( $ddl );
}
$GLOBALS['options']['free_library_source_boundary_schema'] = array( 'ready' );
function add_linked( int $id, int $source, Test_Source $behind ): void {
	global $wpdb;
	$GLOBALS['linked'][ "link-{$id}" ] = $behind;
	add_version( $id, 40, 'epub', "link-{$id}", array( 'source_type' => 'source_object' ) );
	$wpdb->insert( 'wp_free_library_source_links', array( 'item_version_id' => $id, 'source_id' => $source, 'source_object_id' => $id, 'revision' => 1, 'link_state' => 'current', 'accepted_size_bytes' => strlen( $behind->content ), 'accepted_etag_fingerprint' => 'a' ) );
	$wpdb->insert( 'wp_free_library_source_objects', array( 'id' => $id, 'size_bytes' => strlen( $behind->content ), 'modified_at' => '2026-12-01 00:00:00', 'etag_fingerprint' => 'a' ) );
}
$GLOBALS['opened'] = array();
$remote            = new Test_Source( bytes( 70000 ) );
add_linked( 200, 1, $remote );
Free_Library_Document_Fingerprints::run();
check( fingerprint_of( 200 ) === $known[70000], 'a linked file is recognised' );
check( array( array( 0, 1024 ), array( 1024, 1024 ), array( 4096, 1024 ), array( 16384, 1024 ), array( 65536, 1024 ) ) === $remote->ranges, 'from its samples alone' );
Free_Library_Document_Fingerprints::run();
check( array( 200 ) === $GLOBALS['opened'], 'and not asked again while nothing moves' );
foreach ( array( "modified_at = '2026-12-02 00:00:00'", "etag_fingerprint = 'b'", 'size_bytes = 500' ) as $moved ) {
	$GLOBALS['opened'] = array();
	$wpdb->pdo->exec( "UPDATE wp_free_library_source_objects SET {$moved} WHERE id = 200" );
	Free_Library_Document_Fingerprints::run();
	check( array( 200 ) === $GLOBALS['opened'], "a scan that saw another {$moved} has it read again" );
}

// A source that fails is left after one file; the others are still read.
$GLOBALS['opened'] = array();
$GLOBALS['cron']   = array();
$down              = new Test_Source( 'x', 'unavailable' );
add_linked( 201, 2, $down );
add_linked( 202, 2, $down );
add_linked( 203, 2, $down );
add_linked( 204, 3, new Test_Source( bytes( 500 ) ) );
Free_Library_Document_Fingerprints::run();
check( array( 201, 204 ) === $GLOBALS['opened'] && fingerprint_of( 204 ) === $known[500], 'one try for the failing source, and the next source is served in the same run' );
check( '' === fingerprint_of( 201 ) && null === fingerprint_of( 202 ) && abs( $GLOBALS['cron'][ Free_Library_Document_Fingerprints::HOOK ] - time() - 3600 ) < 5, 'its other files wait, and not for a minute-by-minute run' );
$GLOBALS['opened'] = array();
Free_Library_Document_Fingerprints::run();
Free_Library_Document_Fingerprints::run();
Free_Library_Document_Fingerprints::run();
$GLOBALS['cron'] = array();
Free_Library_Document_Fingerprints::run();
check( array( 202, 203 ) === $GLOBALS['opened'] && abs( $GLOBALS['cron'][ Free_Library_Document_Fingerprints::HOOK ] - time() - 86400 ) < 5, 'each is tried once, then a day later' );

// While its source is being removed the password is gone already, so a changed file is not tried.
$GLOBALS['opened'] = array();
$wpdb->pdo->exec( "UPDATE wp_free_library_catalogue_sources SET readiness_state = 'quarantined' WHERE id = 1" );
$wpdb->pdo->exec( 'UPDATE wp_free_library_source_objects SET size_bytes = 501 WHERE id = 200' );
Free_Library_Document_Fingerprints::run();
Free_Library_Document_Fingerprints::ensure( 200 );
check( array() === $GLOBALS['opened'] && $known[70000] === fingerprint_of( 200 ), 'a file whose source is on its way out keeps what was made of it' );

// Its source removed, a file keeps what was made of it and is not waited for.
$wpdb->insert( 'wp_free_library_items', array( 'id' => 40, 'status' => 'publish' ) );
$wpdb->pdo->exec( 'DELETE FROM wp_free_library_source_links' );
$wpdb->pdo->exec( 'UPDATE wp_free_library_document_fingerprints SET made_at = made_at - 86401 WHERE version_id IN (201, 202, 203)' );
$wpdb->pdo->exec( 'DELETE FROM wp_free_library_document_fingerprints WHERE version_id = 204' );
$GLOBALS['opened'] = array();
$GLOBALS['cron']   = array();
Free_Library_Document_Fingerprints::run();
Free_Library_Document_Fingerprints::ensure( 200 );
Free_Library_Document_Fingerprints::ensure( 200, true );
check( array() === $GLOBALS['opened'] && array() === $GLOBALS['cron'], 'nothing waits for a file without a link, not even one that failed before' );
check( $known[70000] === fingerprint_of( 200 ) && null === fingerprint_of( 204 ), 'what it had stays and nothing is added' );
call( 'PUT', 'syncs/progress', array( 'document' => $known[70000], 'progress' => '/body/DocFragment[2]', 'percentage' => 0.4, 'device' => 'Kobo', 'device_id' => 'K1' ) );
check( null !== Free_Library_App_Positions::for_item( 3, 40 ), 'and an app that holds the file still finds its work' );
$GLOBALS['options']['free_library_source_boundary_schema'] = false;

// Where it is wired in: both delivery routes, the reasons for a run and the address.
foreach ( array( 'downloads', 'reader' ) as $controller ) {
	check( str_contains( file_get_contents( $root . "rest-api/class-free-library-rest-{$controller}-controller.php" ), 'Free_Library_Document_Fingerprints::after_delivery( (int)' ), "the {$controller} route asks for its file to be recognised" );
}
Free_Library_Document_Fingerprints::register_hooks();
foreach ( array( Free_Library_Document_Fingerprints::HOOK, 'free_library_daily_gc', 'add_option_free_library_reading_apps_enabled', 'update_option_free_library_reading_apps_enabled' ) as $hook ) {
	check( isset( $GLOBALS['actions'][ $hook ] ), "{$hook} is listened for" );
}
$GLOBALS['cron'] = array( Free_Library_Document_Fingerprints::HOOK => time() + 86400 );
Free_Library_Document_Fingerprints::schedule();
check( $GLOBALS['cron'][ Free_Library_Document_Fingerprints::HOOK ] <= time() + 60, 'new work is not left until a distant retry' );
$router = file_get_contents( $root . 'core/class-free-library-router.php' );
check( str_contains( $router, "add_rewrite_rule( self::sync_rule( \$page_slug ), 'index.php?' . FREE_LIBRARY_PREFIX . '_sync=\$matches[1]', 'top' );" ) && str_contains( $router, "\$vars[] = FREE_LIBRARY_PREFIX . '_sync';" ), 'the address is routed' );

echo "Reading sync tests passed ({$assertions} assertions).\n";

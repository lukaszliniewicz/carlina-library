<?php
/**
 * Contract of files that an agent sends to an address made for one file (ADR-0232).
 *
 * The file system and the service are real; WordPress, the connection and the ordinary upload are stand-ins.
 */

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );
define( 'MINUTE_IN_SECONDS', 60 );

$root = sys_get_temp_dir() . '/sent-files-' . bin2hex( random_bytes( 6 ) );
mkdir( $root );
register_shutdown_function(
	static function () use ( $root ): void {
		array_map( 'unlink', array_filter( (array) glob( $root . '/sent-files/{*,2/*}', GLOB_BRACE ), 'is_file' ) );
		array_map( static fn( string $folder ): bool => is_dir( $root . $folder ) && rmdir( $root . $folder ), array( '/sent-files/2', '/sent-files' ) );
		rmdir( $root );
	}
);

final class WP_Error {
	public function __construct( private string $code, private string $message = '', private mixed $data = null ) {}
	public function get_error_code(): string { return $this->code; }
	public function get_error_data(): mixed { return $this->data; }
}
final class WP_REST_Response {
	public function __construct( private mixed $data, private int $status = 200 ) {}
	public function get_data(): mixed { return $this->data; }
	public function get_status(): int { return $this->status; }
}
final class Free_Library_Local_Storage {
	public static ?object $folders = null;
	public static function allowed_extensions(): array { return array( 'pdf', 'epub', 'djvu' ); }
	public function protected_folder( string $name, bool $create ): ?string { return self::$folders->protected_folder( $name, $create ); }
}
final class Free_Library_MCP_Connect_Adapter {
	public static array $eligible = array( 7, 8 );
	public static function account_eligible( int $user ): bool { return in_array( $user, self::$eligible, true ); }
}
final class Free_Library_OAuth_Context {
	public static ?array $current = null;
	public static bool $good      = true;
	public static function capture( array $scopes ): ?array { return self::$current; }
	public static function verify( $reference, int $user, array $scopes ): bool {
		return self::$good && $reference === self::$current && array( 'library.read', 'library.content.write', 'library.import' ) === $scopes;
	}
}
final class WP_Application_Passwords {
	public static array $there = array( '7:pw-1' );
	public static function get_user_application_password( int $user, string $uuid ): ?array { return in_array( $user . ':' . $uuid, self::$there, true ) ? array( 'uuid' => $uuid ) : null; }
}
final class Free_Library_Origins {
	public static bool $agent = false;
	public static function by_agent( callable $work ): mixed {
		self::$agent = true;
		try {
			return $work();
		} finally {
			self::$agent = false;
		}
	}
}
$GLOBALS['password'] = 'pw-1';
$GLOBALS['user']     = 0;
$GLOBALS['server']   = 64;
$GLOBALS['most']     = 1000;
$GLOBALS['site']     = 0;
$GLOBALS['events']   = array();
$GLOBALS['switched'] = true;
function is_multisite(): bool { return $GLOBALS['site'] > 0; }
function get_current_blog_id(): int { return $GLOBALS['site']; }
function get_sites( array $asked ): array {
	same( array( 'fields' => 'ids', 'number' => 0 ), $asked, 'All sites of the network.' );
	return array( 1, 2 );
}
function switch_to_blog( int $site ): void {
	$GLOBALS['before'] = $GLOBALS['site'];
	$GLOBALS['site']   = $site;
}
function restore_current_blog(): void { $GLOBALS['site'] = $GLOBALS['before']; }
function wp_is_application_passwords_available_for_user( int $user ): bool { return $GLOBALS['switched']; }
function wp_next_scheduled( string $hook ): int|false { return array() === $GLOBALS['events'] ? false : min( $GLOBALS['events'] ); }
function wp_schedule_single_event( int $time, string $hook ): bool {
	same( 'free_library_sent_files', $hook, 'The event.' );
	$GLOBALS['events'][] = $time;
	return true;
}
function wp_clear_scheduled_hook( string $hook ): void { $GLOBALS['events'] = array(); }
function rest_get_authenticated_app_password() { return $GLOBALS['password']; }
function is_wp_error( $value ): bool { return $value instanceof WP_Error; }
function apply_filters( string $hook, $value ) { return 'free_library_max_sent_file_bytes' === $hook ? $GLOBALS['most'] : $value; }
function wp_max_upload_size(): int { return $GLOBALS['server']; }
function get_current_user_id(): int { return $GLOBALS['user']; }
function wp_set_current_user( int $user ): void { $GLOBALS['user'] = $user; }
function wp_json_encode( $value ) { return json_encode( $value ); }
function wp_delete_file( string $path ): void { unlink( $path ); }
function rest_url( string $path ): string { return 'https://library.example/wp-json/' . $path; }
function add_query_arg( string $name, string $value, string $url ): string { return $url . ( str_contains( $url, '?' ) ? '&' : '?' ) . $name . '=' . $value; }

require dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-sent-files.php';

$assertions = 0;
function same( $expected, $actual, string $what ): void {
	++$GLOBALS['assertions'];
	if ( $expected !== $actual ) {
		throw new RuntimeException( $what . "\nExpected " . var_export( $expected, true ) . "\nactual   " . var_export( $actual, true ) );
	}
}

$storage = new class( $root ) {
	public bool $there = true;
	public function __construct( private string $root ) {}
	public function protected_folder( string $name, bool $create ): ?string {
		if ( ! $this->there ) {
			return null;
		}
		$create && ! is_dir( $this->root . '/' . $name ) && mkdir( $this->root . '/' . $name, 0700, true );
		return is_dir( $this->root . '/' . $name ) ? $this->root . '/' . $name . '/' : null;
	}
};
Free_Library_Local_Storage::$folders = $storage;
$uploads = array();
$answer  = null;
$may     = array( 7, 8 );
$service = new Free_Library_Sent_Files(
	$storage,
	static function ( string $path, string $name, int $limit, bool $cover ) use ( &$uploads, &$answer ) {
		$uploads[] = array( file_get_contents( $path ), $name, $limit, $cover, get_current_user_id(), Free_Library_Origins::$agent );
		return $answer ?? array( 'file_id' => 40 + count( $uploads ), 'original_filename' => $name );
	},
	static function () use ( &$may ): bool {
		return in_array( get_current_user_id(), $may, true );
	}
);
$open    = static function ( string $bytes, string $name = 'On rivers.pdf', array $more = array() ) use ( $service ): array {
	$place = $service->expect( $more['user'] ?? 7, $name, strlen( $bytes ), $more['sha256'] ?? '', $more['cover'] ?? false );
	if ( is_wp_error( $place ) ) {
		return array( $place->get_error_code(), $place->get_error_data()['status'] );
	}
	preg_match( '~/sent-files/([0-9a-f]{32})\?upload_cap=([0-9a-f]{64})\z~', $place['upload_url'], $found );
	return array( $found[1], $found[2], $place );
};
$send    = static function ( array $place, string $range, string $bytes ) use ( $service ): array {
	$said = $service->take( $place[0], $place[1], $range, $bytes );
	return is_wp_error( $said ) ? array( $said->get_error_data()['status'], $said->get_error_code() ) : array( $said->get_status(), $said->get_data() );
};
$files   = static fn(): array => array_map( 'basename', (array) glob( $root . '/sent-files/*' ) );

// In one go.
$text  = str_repeat( 'river ', 10 );
$place = $open( $text, 'On rivers.pdf', array( 'cover' => true ) );
same( array( 'PUT', 64, 'On rivers.pdf', 60 ), array( $place[2]['upload_method'], $place[2]['maximum_piece_bytes'], $place[2]['file_name'], $place[2]['file_size'] ), 'What an agent is told.' );
same( true, abs( $place[2]['expires_at'] - time() - 3600 ) < 5, 'It lasts an hour.' );
same( true, Free_Library_Sent_Files::is_own_address( $place[2]['upload_url'] ), 'The address is known as one of these.' );
foreach ( array( 'https://elsewhere.example/wp-json/free-library/v1/uploads/sent-files/' . $place[0] . '?upload_cap=' . $place[1], $place[2]['upload_url'] . '0', substr( $place[2]['upload_url'], 0, -70 ), null ) as $other ) {
	same( false, Free_Library_Sent_Files::is_own_address( $other ), 'Another is not: ' . var_export( $other, true ) );
}
same( false, str_contains( (string) file_get_contents( $root . '/sent-files/' . $place[0] . '.json' ), $place[1] ), 'The key is not written down.' );
same( array( $place[2]['expires_at'] + 60 ), $GLOBALS['events'], 'A minute after it is over somebody cleans up.' );
same( array( 201, array( 'complete' => true, 'file_id' => 41, 'original_filename' => 'On rivers.pdf' ) ), $send( $place, '', $text ), 'Sent whole.' );
same( array( $text, 'On rivers.pdf', 1000, true, 7, true ), $uploads[0], 'The ordinary upload gets it, as the person, from an agent.' );
same( 0, $GLOBALS['user'], 'Nobody stays signed in.' );
same( 41, $send( $place, 'bytes */60', '' )[1]['file_id'], 'Asked again, the same answer.' );
same( 41, $send( $place, '', $text )[1]['file_id'], 'Sent again as well.' );
same( 1, count( $uploads ), 'It is stored once.' );
same( 0, filesize( $root . '/sent-files/' . $place[0] . '.part' ), 'The bytes do not stay.' );

// In pieces.
$long  = implode( '', array_map( static fn( int $number ): string => sprintf( '%07d,', $number ), range( 1, 20 ) ) );
$place = $open( $long, 'Long.epub', array( 'sha256' => hash( 'sha256', $long ) ) );
same( array( 413, 'free_library_sent_file_piece_too_large' ), $send( $place, '', $long ), 'Too much for one request.' );
same( array( 202, array( 'complete' => false, 'received_bytes' => 64 ) ), $send( $place, 'bytes 0-63/160', substr( $long, 0, 64 ) ), 'The first piece.' );
same( array( 202, 64 ), array( $send( $place, 'bytes */160', '' )[0], $send( $place, 'bytes */160', '' )[1]['received_bytes'] ), 'How far it has come.' );
same( array( 409, array( 'complete' => false, 'received_bytes' => 64 ) ), $send( $place, 'bytes 128-159/160', substr( $long, 128 ) ), 'A piece that leaves a gap is not taken.' );
same( 64, $send( $place, 'bytes 0-63/160', str_repeat( 'x', 64 ) )[1]['received_bytes'], 'One that is there already changes nothing.' );
same( 96, $send( $place, 'bytes 32-95/160', substr( $long, 32, 64 ) )[1]['received_bytes'], 'One that overlaps goes on.' );
foreach ( array( 'bytes 96-159/161', 'bytes 96-158/160', 'bytes 96-160/160', 'bytes=96-159', 'bytes 159-96/160', 'bytes */161' ) as $range ) {
	same( array( 400, 'free_library_sent_file_range' ), $send( $place, $range, substr( $long, 96 ) ), 'Refused: ' . $range );
}
same( 42, $send( $place, 'bytes 96-159/160', substr( $long, 96 ) )[1]['file_id'], 'The last piece brings the answer.' );
same( $long, $uploads[1][0], 'All of it, in order.' );

// Something went wrong.
$place = $open( $text, 'On rivers.pdf', array( 'sha256' => str_repeat( 'a', 64 ) ) );
same( array( 422, 'free_library_sent_file_differs' ), $send( $place, '', $text ), 'Another file than was announced.' );
same( 0, $send( $place, 'bytes */60', '' )[1]['received_bytes'], 'It begins again.' );
same( 2, count( $uploads ), 'Nothing was stored.' );
$place  = $open( $text );
$answer = new WP_Error( 'upload_failed', '', array( 'status' => 503 ) );
same( array( 503, 'upload_failed' ), $send( $place, '', $text ), 'The place does not answer.' );
$answer = null;
same( 44, $send( $place, 'bytes */60', '' )[1]['file_id'], 'It is stored without sending it again.' );
$place  = $open( $text );
$answer = new WP_Error( 'upload_failed', '', array( 'status' => 503 ) );
$send( $place, '', $text );
$answer = null;
same( 201, $send( $place, '', strrev( $text ) )[0], 'The whole file may come again,' );
same( strrev( $text ), $uploads[ count( $uploads ) - 1 ][0], 'and then the last one counts.' );
$place = $open( $text );
$note  = $root . '/sent-files/' . $place[0];
mkdir( $note . '.new' );
same( 201, $send( $place, '', $text )[0], 'It is stored, but that cannot be written down.' );
rmdir( $note . '.new' );
$stored = count( $uploads );
same( array( 410, 'free_library_sent_file_gone' ), $send( $place, 'bytes */60', '' ), 'So the address is over,' );
same( array( $stored, 0 ), array( count( $uploads ), filesize( $note . '.part' ) ), 'and nothing is stored twice.' );
unlink( $note . '.part' );
$place  = $open( $text );
$answer = new WP_Error( 'invalid_mime', '', array( 'status' => 415 ) );
same( array( 415, 'invalid_mime' ), $send( $place, '', $text ), 'No PDF after all.' );
$answer = null;
same( 0, $send( $place, 'bytes */60', '' )[1]['received_bytes'], 'That is not tried again.' );
$place = $open( $text );
$hold  = fopen( $root . '/sent-files/' . $place[0] . '.part', 'c+b' );
flock( $hold, LOCK_EX );
same( array( 409, 'free_library_sent_file_busy' ), $send( $place, '', $text ), 'One request at a time.' );
fclose( $hold );

// Who may.
same( array( 410, 'free_library_sent_file_gone' ), $send( array( $place[0], str_repeat( '0', 64 ) ), '', $text ), 'A wrong key.' );
same( array( 410, 'free_library_sent_file_gone' ), $send( array( str_repeat( '0', 32 ), $place[1] ), '', $text ), 'No such address.' );
same( array( 410, 'free_library_sent_file_gone' ), $send( array( '../' . $place[0], $place[1] ), '', $text ), 'Nor a path.' );
WP_Application_Passwords::$there = array();
same( array( 403, 'free_library_sent_file_refused' ), $send( $place, '', $text ), 'The password was withdrawn meanwhile.' );
WP_Application_Passwords::$there = array( '7:pw-1' );
$GLOBALS['switched']             = false;
same( array( 403, 'free_library_sent_file_refused' ), $send( $place, '', $text ), 'Or such passwords were switched off.' );
$GLOBALS['switched'] = true;
$GLOBALS['site']     = 2;
same( array( 410, 'free_library_sent_file_gone' ), $send( $place, '', $text ), 'Another site of a network does not know the address,' );
same( 32, strlen( $open( $text )[0] ), 'and has its own.' );
$GLOBALS['site'] = 0;
Free_Library_MCP_Connect_Adapter::$eligible = array( 8 );
same( array( 403, 'free_library_sent_file_refused' ), $send( $place, '', $text ), 'Or the account.' );
same( array( 'free_library_sent_file_refused', 403 ), $open( $text ), 'Such an account gets no address.' );
Free_Library_MCP_Connect_Adapter::$eligible = array( 7, 8 );
$may                                      = array( 8 );
same( array( 403, 'free_library_sent_file_refused' ), $send( $place, '', $text ), 'Or whoever may not upload any more.' );
same( 0, $GLOBALS['user'], 'Nobody stays signed in after that either.' );
$may                 = array( 7, 8 );
$GLOBALS['password'] = null;
same( array( 'free_library_sent_file_refused', 403 ), $open( $text ), 'Nor does a browser, which has a form.' );
Free_Library_OAuth_Context::$current = array( 'id' => 'grant', 'exp' => time() + 600, 'binding' => str_repeat( 'b', 64 ) );
$place                               = $open( $text );
same( Free_Library_OAuth_Context::$current['exp'], $place[2]['expires_at'], 'It does not outlast the connection.' );
Free_Library_OAuth_Context::$good = false;
same( array( 403, 'free_library_sent_file_refused' ), $send( $place, '', $text ), 'A connection that was ended.' );
Free_Library_OAuth_Context::$good = true;
same( 201, $send( $place, '', $text )[0], 'And one that was not.' );
Free_Library_OAuth_Context::$current = null;
$GLOBALS['password']                 = 'pw-1';

// What is asked for.
same( array( 'free_library_sent_file_name', 400 ), $open( $text, 'program.exe' ), 'A format that is not taken.' );
same( array( 'free_library_sent_file_name', 400 ), $open( $text, 'pdf' ), 'No ending.' );
same( '.. etc ä b.pdf', $open( $text, "../etc/ä\nb.pdf" )[2]['file_name'], 'A name, and no path.' );
same( array( 'free_library_sent_file_name', 400 ), $open( $text, "\xff.pdf" ), 'Nor something that is no text.' );
same( array( 'free_library_sent_file_request', 400 ), $open( '' ), 'An empty file.' );
same( array( 'free_library_sent_file_request', 400 ), $open( $text, 'a.pdf', array( 'sha256' => 'none' ) ), 'A hash that is none.' );
same( array( 'free_library_sent_file_too_large', 413 ), $open( str_repeat( 'x', 1001 ) ), 'Too large.' );
$storage->there = false;
same( array( 'free_library_sent_file_no_folder', 503 ), $open( $text ), 'No private folder.' );
$storage->there = true;

// Room on the disk.
$GLOBALS['most'] = PHP_INT_MAX;
$free            = (int) disk_free_space( $root );
$large           = (int) ( $free * 0.3 );
same( true, is_array( $service->expect( 7, 'Large.pdf', $large, '', false ) ), 'There is room for one large file and its copy,' );
$second = $service->expect( 8, 'Large.pdf', (int) ( $free * 0.4 ), '', false );
same( array( 'free_library_sent_file_no_room', 507 ), is_wp_error( $second ) ? array( $second->get_error_code(), $second->get_error_data()['status'] ) : null, 'and what one was promised is not promised to another.' );
$GLOBALS['most'] = 1000;

// Leftovers.
foreach ( (array) glob( $root . '/sent-files/*.json' ) as $path ) {
	$note = json_decode( (string) file_get_contents( $path ), true );
	file_put_contents( $path, json_encode( array( 'expires' => time() - 1 ) + $note ) );
}
same( array( 410, 'free_library_sent_file_gone' ), $send( $place, '', $text ), 'After an hour it is over.' );
touch( $root . '/sent-files/' . str_repeat( 'e', 32 ) . '.part', time() - 7200 );
touch( $root . '/sent-files/' . str_repeat( 'f', 32 ) . '.part' );
touch( $root . '/sent-files/keep.txt' );
$stored = fopen( $root . '/sent-files/' . str_repeat( 'e', 32 ) . '.part', 'r+b' );
flock( $stored, LOCK_EX );
$GLOBALS['events'] = array();
$service->sweep();
same( array( str_repeat( 'e', 32 ) . '.part', str_repeat( 'f', 32 ) . '.part', 'keep.txt' ), array_values( array_diff( $files(), array( '2' ) ) ), 'What is being stored right now may outlast its address.' );
same( true, 1 === count( $GLOBALS['events'] ) && abs( $GLOBALS['events'][0] - time() - 60 ) < 5, 'It is looked at again soon.' );
fclose( $stored );
$service->sweep();
same( array( str_repeat( 'f', 32 ) . '.part', 'keep.txt' ), array_values( array_diff( $files(), array( '2' ) ) ), 'What is over is deleted, and nothing else.' );
for ( $number = 0; $number < 20; $number++ ) {
	$open( $text );
}
same( array( 'free_library_sent_file_too_many', 429 ), $open( $text ), 'Twenty at a time.' );
WP_Application_Passwords::$there[] = '8:pw-1';
same( 32, strlen( $open( $text, 'a.pdf', array( 'user' => 8 ) )[0] ), 'Somebody else is not held up.' );

// The Library is switched off.
Free_Library_Sent_Files::switched_off();
same( array( array( 'keep.txt' ), array() ), array( array_values( array_diff( $files(), array( '2' ) ) ), $GLOBALS['events'] ), 'Nothing is left behind.' );
$GLOBALS['site'] = 2;
same( 32, strlen( $open( $text )[0] ), 'Another site of the network has an address.' );
$GLOBALS['site'] = 1;
Free_Library_Sent_Files::switched_off();
same( true, array() !== glob( $root . '/sent-files/2/*' ), 'One site switches the Library off for itself.' );
Free_Library_Sent_Files::switched_off( true );
same( array( array(), 1 ), array( glob( $root . '/sent-files/2/*' ), $GLOBALS['site'] ), 'The network does it for all.' );

echo "Sent files: {$assertions} assertions passed.\n";

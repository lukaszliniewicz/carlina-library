<?php
/**
 * Files of the Library in a bucket (ADR-0200): the client's writes and the storage, against a server that misbehaves.
 */

require __DIR__ . '/fixtures/source-connector-bootstrap.php';
require dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-source-http.php';
require dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-local-mount-allowlist.php';
require dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-bucket-storage.php';

$GLOBALS['options'] = array();
/** Gives every lock but the next ones that another request holds. */
define( 'ARRAY_A', 'ARRAY_A' );
/** Names of the tables. */
final class Free_Library_Database {
	public static function instance(): self { return new self(); }
	public function get_table_name( string $name ): string { return 'wp_free_library_' . $name; }
}
$GLOBALS['wpdb'] = new class() {
	public string $last_error = '';
	/** References that a version has. */
	public array $named = array();
	public string $prefix = 'wp_';
	public int $held      = 0;
	public bool $lost     = false;
	public array $asked   = array();
	public function prepare( $sql, ...$args ) { return vsprintf( str_replace( array( '%s', '%i' ), array( "'%s'", '%s' ), $sql ), $args ); }
	public bool $broken = false;
	public function get_results( $sql ) {
		$this->last_error = $this->broken ? 'gone away' : '';
		return array_filter( $this->named, static fn( string $name ): bool => str_ends_with( $sql, "source_value = '{$name}' LIMIT 1" ) );
	}
	public function get_var( $sql ) {
		$this->asked[] = $sql;
		if ( $this->lost ) {
			return null;
		}
		return str_starts_with( $sql, 'SELECT GET_LOCK' ) && $this->held-- > 0 ? '0' : '1';
	}
};
function get_option( $name, $default = false ) {
	return array_key_exists( $name, $GLOBALS['options'] ) ? $GLOBALS['options'][ $name ] : $default;
}
function update_option( $name, $value, $autoload = null ) {
	$GLOBALS['autoload'][ $name ] = $autoload;
	$GLOBALS['options'][ $name ]  = $value;
	return true;
}
function delete_option( $name ) {
	unset( $GLOBALS['options'][ $name ] );
	return true;
}
function wp_cache_delete( $name, $group ) {
	return true;
}
function __( $text ) {
	return $text;
}
function wp_json_encode( $value ) {
	return json_encode( $value );
}
function get_temp_dir() {
	return sys_get_temp_dir() . '/';
}

ini_set( 'zend.exception_ignore_args', '0' );
ini_set( 'zend.exception_string_param_max_len', '1000' );
define( 'CARLINA_LIBRARY_ALLOWED_HOSTS', array( '127.0.0.1' ) );
list( $port, $log ) = connector_server( 's3-test-server.php' );
register_shutdown_function(
	static function () use ( $log ): void {
		foreach ( glob( $log . '.store/upload-*/*' ) as $file ) {
			unlink( $file );
		}
		array_map( 'rmdir', glob( $log . '.store/upload-*' ) );
		array_map( 'unlink', glob( $log . '.store/*' ) );
		is_dir( $log . '.store' ) && rmdir( $log . '.store' );
		is_file( $log . '.faults' ) && unlink( $log . '.faults' );
	}
);

$secret = 'test+secret/key';
$http   = new Free_Library_Source_HTTP( new Free_Library_Source_Egress() );
$pauses = array();
$pause  = static function ( int $seconds ) use ( &$pauses ): void {
	$pauses[] = $seconds;
};
$fault  = static function ( array $faults = array() ) use ( $log ): void {
	file_put_contents( $log . '.faults', json_encode( $faults ) );
};
$logged = static fn(): string => (string) file_get_contents( $log );
$seen   = static function ( int $from, string $pattern ) use ( $logged ): int {
	return preg_match_all( $pattern, substr( $logged(), $from ) );
};
$said   = array();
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
$client = static function ( string $bucket = 'store', array $with = array() ) use ( $port, $http, $secret, $pause ): Free_Library_S3_Client {
	return new Free_Library_S3_Client( 'http://127.0.0.1:' . $port, $with['region'] ?? 'eu-test-1', $bucket, 'path', 'AKIDTEST', $with['secret'] ?? $secret, $http, null, $pause );
};
$bytes  = static function ( string $key, int $length, string $bucket = 'store' ) use ( $client ): string {
	$read = '';
	$client( $bucket )->read_range(
		$key,
		0,
		$length,
		null,
		static function ( string $piece ) use ( &$read ): void {
			$read .= $piece;
		}
	);
	return $read;
};

// The client: one request.
$fault();
$small = $file( 5000 );
$from  = strlen( $logged() );
$put   = $client()->put_file( 'one/small.bin', $small, array( 'content_type' => 'application/pdf', 'if_absent' => true ) );
connector_same( array( 'ok', 5000, '"' . md5_file( $small ) . '"' ), array( $put['state'], $put['size'], $put['etag'] ), 'A small file is written.' );
connector_same( 1, $seen( $from, '~^PUT ~m' ), 'In one request.' );
connector_same( file_get_contents( $small ), $bytes( 'one/small.bin', 5000 ), 'As it was.' );
connector_same( array( 'state' => 'exists' ), $client()->put_file( 'one/small.bin', $file( 10 ), array( 'if_absent' => true ) ), 'A name that is taken is left alone.' );
connector_same( file_get_contents( $small ), $bytes( 'one/small.bin', 5000 ), 'The object is as before.' );
connector_same( 'ok', $client()->put_file( 'one/empty', $file( 0 ), array( 'if_absent' => true ) )['state'], 'An empty file.' );
connector_same( 'no_file', $client()->put_file( 'x', '/nowhere' )['reason'], 'No file.' );
connector_same( 'invalid_request', $client()->put_file( '../x', $small )['reason'], 'No such key.' );
connector_same( 'invalid_request', $client()->put_file( 'x', $small, array( 'content_type' => "a\r\nb: c" ) )['reason'], 'No header of its own.' );

// A server that ignores the condition is asked first, one that does not know it gets the file without.
$fault( array( 'ignore_condition' => true ) );
connector_same( array( 'state' => 'exists' ), $client()->put_file( 'one/small.bin', $file( 10 ), array( 'if_absent' => true ) ), 'Ignored: the question holds.' );
foreach ( array( 501, 400 ) as $status ) {
	$fault( array( 'refuse_condition' => $status ) );
	$from = strlen( $logged() );
	connector_same( 'ok', $client()->put_file( "unknown/$status", $small, array( 'if_absent' => true ) )['state'], "Not known, answered $status." );
	connector_same( array( 2, 2 ), array( $seen( $from, '~^PUT ~m' ), $seen( $from, '~^HEAD ~m' ) ), 'Asked again, then written without.' );
	$big = $file( 17 * 1048576 );
	connector_same( 'ok', $client()->put_file( "unknown/big$status", $big, array( 'if_absent' => true ) )['state'], 'Also on completing.' );
}
connector_same( array( 'state' => 'exists' ), $client()->put_file( 'unknown/501', $small, array( 'if_absent' => true ) ), 'What is there stays.' );

// Parts.
$fault();
$large = $file( 33 * 1048576, 'large' );
$from  = strlen( $logged() );
$put   = $client()->put_file( 'parts/large.bin', $large, array( 'if_absent' => true ) );
connector_same( array( 'ok', 34603008 ), array( $put['state'], $put['size'] ), 'A large file.' );
connector_same( array( 1, 3, 1 ), array( $seen( $from, '~^POST \S+\?uploads= ~m' ), $seen( $from, '~^PUT \S+partNumber=~m' ), $seen( $from, '~^POST \S+\?uploadId=~m' ) ), 'Create, three parts, complete.' );
connector_same( hash_file( 'sha256', $large ), hash( 'sha256', $bytes( 'parts/large.bin', 34603008 ) ), 'Whole and in order.' );
$exact = $file( 16 * 1048576 );
$from  = strlen( $logged() );
$client()->put_file( 'parts/exact', $exact );
connector_same( 0, $seen( $from, '~uploads=~' ), '16 MB goes in one request.' );

$two = $file( 17 * 1048576, 'two' );
foreach ( array( 'InternalError' => 500, 'SlowDown' => 503, 'RequestTimeout' => 400 ) as $code => $status ) {
	$fault( array( 'fail_part' => array( 'number' => 2, 'times' => 2, 'status' => $status, 'code' => $code ) ) );
	$pauses = array();
	$from   = strlen( $logged() );
	connector_same( 'ok', $client()->put_file( "retry/$code", $two, array( 'if_absent' => true ) )['state'], "Twice again after $code." );
	connector_same( array( 4, array( 1, 2 ) ), array( $seen( $from, '~^PUT \S+partNumber=~m' ), $pauses ), 'With a pause.' );
}
foreach ( array(
	array( array( 'fail_part' => array( 'number' => 2, 'times' => 3, 'status' => 500, 'code' => 'InternalError' ) ), 4, 'unreachable' ),
	array( array( 'fail_part' => array( 'number' => 2, 'times' => 1, 'status' => 403, 'code' => 'AccessDenied' ) ), 2, 'refused' ),
	array( array( 'complete_error' => 'InternalError' ), 2, 'unreachable' ),
	array( array( 'complete_error' => 'PreconditionFailed' ), 2, 'exists' ),
	array( array( 'appears' => true ), 2, 'exists' ),
) as $number => $case ) {
	$fault( $case[0] );
	$from   = strlen( $logged() );
	$result = $client()->put_file( "fail/$number", $two, array( 'if_absent' => true ) );
	connector_same( $case[2], $result['state'], "Failure $number." );
	connector_same( $case[1], $seen( $from, '~^PUT \S+partNumber=~m' ), "Parts sent in failure $number." );
	connector_same( 1, $seen( $from, '~^DELETE \S+\?uploadId=~m' ), "Given up after failure $number." );
	connector_same( array(), glob( $log . '.store/upload-*' ), "No parts stay after failure $number." );
	$fault();
	connector_same( 'appears' === key( $case[0] ) ? 'ok' : 'not_found', $client()->stat_file( "fail/$number" )['state'], "No object of ours after failure $number." );
}
connector_same( 'somebody else', $bytes( 'fail/4', 13 ), 'The other writer keeps the object.' );
// An exception on the way gives the upload up too.
$throws = new class( $http ) implements Free_Library_Source_HTTP_Port {
	public function __construct( private Free_Library_Source_HTTP_Port $http ) {}
	public function request( string $method, string $url, array $options = array() ): array {
		if ( str_contains( $url, 'partNumber=2' ) ) {
			throw new RuntimeException( 'gone' );
		}
		return $this->http->request( $method, $url, $options );
	}
};
$from = strlen( $logged() );
try {
	( new Free_Library_S3_Client( 'http://127.0.0.1:' . $port, 'eu-test-1', 'store', 'path', 'AKIDTEST', $secret, $throws ) )->put_file( 'fail/thrown', $two );
	connector_assert( false, 'Thrown.' );
} catch ( RuntimeException $error ) {
	connector_assert( ! str_contains( (string) $error, $secret ), 'No secret in a trace.' );
}
connector_same( 1, $seen( $from, '~^DELETE \S+\?uploadId=~m' ), 'Given up after an exception.' );

// Delete and strangers.
connector_same( array( 'state' => 'ok' ), $client()->delete_file( 'one/small.bin' ), 'Deleted.' );
connector_same( array( 'state' => 'ok' ), $client()->delete_file( 'one/small.bin' ), 'Gone already.' );
connector_same( 'no_bucket', $client( 'no-such' )->delete_file( 'a' )['state'], 'A missing bucket is not a deletion.' );
$fault( array( 'fail' => array( 'method' => 'DELETE', 'status' => 404, 'code' => '' ) ) );
connector_same( 'malformed', $client()->delete_file( 'one/small.bin' )['state'], 'Nor is the 404 of something in between.' );
$fault();
$client()->put_file( 'seen', $small );
$client( 'public-store' )->put_file( 'seen', $small );
connector_same( false, $client()->open_to_strangers( 'seen' ), 'A private bucket refuses.' );
connector_same( true, $client( 'public-store' )->open_to_strangers( 'seen' ), 'A public one hands out.' );
$client( 'public-store' )->put_file( 'blank', $file( 0 ) );
connector_same( true, $client( 'public-store' )->open_to_strangers( 'blank' ), 'Also an empty object.' );
$fault( array( 'strangers' => 400 ) );
connector_same( false, $client()->open_to_strangers( 'seen' ), 'A refusal as a bad request.' );
$fault( array( 'strangers' => 400, 'strangers_code' => 'RequestTimeout' ) );
connector_same( null, $client()->open_to_strangers( 'seen' ), 'A request that took too long says nothing.' );
foreach ( array( 404, 500, 301 ) as $status ) {
	$fault( array( 'strangers' => $status ) );
	connector_same( null, $client()->open_to_strangers( 'seen' ), "Nobody can say after $status." );
}
$client( 'public-store' )->delete_file( 'seen' );
$client( 'public-store' )->delete_file( 'blank' );
$fault();

// The storage.
$key      = new Free_Library_Source_Secret_Key( base64_encode( str_repeat( 'k', 32 ) ) );
$ports    = array(
	'http'   => $http,
	'key'    => $key,
	'crypto' => new Free_Library_Source_Secret_Crypto( $key ),
	'pause'  => $pause,
);
$storage  = new Free_Library_Bucket_Storage( $ports );
$folder   = "our books/\u{65e5}\u{672c} \u{e9}";
$settings = array(
	'address'    => '127.0.0.1:' . $port,
	'region'     => 'eu-test-1',
	'bucket'     => 'store',
	'folder'     => '/' . $folder . '/',
	'addressing' => 'path',
	'access_key' => 'AKIDTEST',
);
$settings['address'] = 'http://' . $settings['address'];
$no_files = static fn(): bool => false;
$files    = static fn(): bool => true;
$answer   = static function ( $result ) use ( &$said ) {
	$said[] = $result;
	return $result;
};
$code     = static fn( array $result ): ?string => $result['code'] ?? null;

connector_same( null, $storage->public_settings(), 'Nothing set.' );
connector_same( 'bucket_not_set', $code( $storage->put( $small, 'bucket://a', 'text/plain' ) ), 'Nothing to put into.' );
$unkeyed = new Free_Library_Bucket_Storage( array( 'http' => $http, 'key' => new Free_Library_Source_Secret_Key( 'short' ) ) );
$from    = strlen( $logged() );
foreach ( array(
	$unkeyed->configure( $settings, $secret, $no_files ),
	$unkeyed->forget( $no_files ),
	$unkeyed->put( $small, 'bucket://a', 'text/plain' ),
	$unkeyed->stat( 'bucket://a' ),
	$unkeyed->delete( 'bucket://a' ),
	$unkeyed->each_file( static function (): void {} ),
) as $result ) {
	connector_same( 'bucket_no_key', $code( $answer( $result ) ), 'Without a key.' );
}
connector_same( 'library_file_unavailable', $unkeyed->open( 'bucket://a' )->get_error_code(), 'Nor is anything opened.' );
connector_same( array( 0, array() ), array( strlen( $logged() ) - $from, $GLOBALS['options'] ), 'Nothing is asked or stored.' );

foreach ( array(
	'bucket_address_invalid'    => array( 'address' => 'http://127.0.0.1/path' ),
	'bucket_not_https'          => array( 'address' => 'http://93.184.216.34' ),
	'bucket_private_address'    => array( 'address' => 'https://10.0.0.1' ),
	'bucket_region_invalid'     => array( 'region' => 'a b' ),
	'bucket_name_invalid'       => array( 'bucket' => 'No' ),
	'bucket_addressing_invalid' => array( 'addressing' => 'auto' ),
	'bucket_folder_invalid'     => array( 'folder' => 'a/../b' ),
	'bucket_keys_invalid'       => array( 'access_key' => 'a b' ),
	'bucket_missing'            => array( 'bucket' => 'no-such' ),
	'bucket_key_unknown'        => array( 'access_key' => 'NOBODY' ),
	'bucket_public'             => array( 'bucket' => 'public-store' ),
) as $expected => $change ) {
	connector_same( $expected, $code( $answer( $storage->configure( $change + $settings, $secret, $no_files ) ) ), $expected );
}
connector_same( 'bucket_secret_wrong', $code( $answer( $storage->configure( $settings, 'not-' . $secret, $no_files ) ) ), 'Wrong secret.' );
$wrong = $answer( $storage->configure( array( 'region' => 'us-east-1' ) + $settings, $secret, $no_files ) );
connector_same( array( 'bucket_wrong_region', 'eu-test-1' ), array( $wrong['code'], $wrong['region'] ), 'Wrong region, and the right one named.' );
foreach ( array(
	'bucket_write_failed'      => array( 'fail' => array( 'method' => 'PUT', 'status' => 403, 'code' => 'AccessDenied' ) ),
	'bucket_read_failed'       => array( 'fail' => array( 'method' => 'GET', 'status' => 400, 'code' => 'InvalidRequest' ) ),
	'bucket_delete_failed'     => array( 'fail' => array( 'method' => 'DELETE', 'status' => 403, 'code' => 'AccessDenied' ) ),
	'bucket_strangers_unknown' => array( 'strangers' => 500 ),
) as $expected => $faults ) {
	$fault( $faults );
	connector_same( $expected, $code( $answer( $storage->configure( $settings, $secret, $no_files ) ) ), $expected );
}
$fault();
connector_same( array(), $GLOBALS['options'], 'Nothing that failed is kept.' );
$left = array_filter( glob( $log . '.store/store-*.key' ), static fn( $path ) => str_contains( (string) file_get_contents( $path ), '.carlina-check-' ) );
connector_same( 1, count( $left ), 'Only the one that could not be deleted is left of the trials.' );
array_map( static fn( $path ) => array_map( 'unlink', array( $path, substr( $path, 0, -4 ) ) ), $left );

$kept = $answer( $storage->configure( $settings, $secret, $files ) );
connector_same( array( 'ok', $folder ), array( $kept['state'], $kept['settings']['folder'] ), 'Kept, though files are said to lie somewhere: nothing was set.' );
connector_same( false, $GLOBALS['autoload']['free_library_bucket_storage'], 'Not loaded with every request.' );
connector_same( array( 'address', 'region', 'bucket', 'folder', 'addressing', 'access_key' ), array_keys( $storage->public_settings() ), 'No secret among the public settings.' );
connector_assert( ! str_contains( serialize( $GLOBALS['options'] ), $secret ), 'Sealed.' );
connector_same( 'ok', $storage->configure( $settings, $secret, $files )['state'], 'A new secret for the same place.' );
foreach ( array( 'folder' => 'other', 'bucket' => 'public-store', 'address' => 'https://s3.example.org' ) as $name => $value ) {
	$other = new Free_Library_Bucket_Storage( $ports + array( 'egress' => new Free_Library_Source_Egress( static fn() => array( '93.184.216.34' ) ) ) );
	connector_same( 'bucket_in_use', $code( $other->configure( array( $name => $value ) + $settings, $secret, $files ) ), "Another $name." );
}
// Another administrator sets a bucket while this one is tried, and a file is stored there.
$present = $GLOBALS['options']['free_library_bucket_storage'];
unset( $GLOBALS['options']['free_library_bucket_storage'] );
$meanwhile = static function () use ( $present ): bool {
	$GLOBALS['options']['free_library_bucket_storage'] = $present;
	return true;
};
$racing = new Free_Library_Bucket_Storage(
	array(
		'clock' => static function () use ( $meanwhile ): int {
			$meanwhile();
			return time();
		},
	) + $ports
);
connector_same( 'bucket_in_use', $code( $racing->configure( array( 'folder' => 'other' ) + $settings, $secret, $files ) ), 'Not over a bucket that was set meanwhile.' );
connector_same( $present, $GLOBALS['options']['free_library_bucket_storage'], 'Which stays.' );
connector_same( 'bucket_in_use', $code( $storage->forget( $files ) ), 'Not forgotten while files lie there.' );

// A sealed value of another use, or moved to another place, does not open.
$sealed = $GLOBALS['options']['free_library_bucket_storage'];
$GLOBALS['options']['free_library_bucket_storage']['address'] = 'https://elsewhere.example';
connector_same( 'bucket_secret_unreadable', $code( $storage->stat( 'bucket://a' ) ), 'The secret does not follow another address.' );
$GLOBALS['options']['free_library_bucket_storage'] = $sealed;
$crypto = new Free_Library_Source_Secret_Crypto( $key );
connector_same( 'error', $crypto->decrypt( $sealed['secret'], 'bucket_storage', '00000000-0000-4000-8000-000000000000', 'sec_v1_a', 'webdav_connection' )['status'], 'Nor open as a source secret.' );

// Put, under a folder with spaces and non-Latin names.
$reference = "bucket://items/12/A book \u{e9}.pdf";
$first     = $answer( $storage->put( $small, $reference, 'application/pdf' ) );
connector_same( array( 'ok', $reference, 5000 ), array( $first['state'], $first['reference'], $first['size'] ), 'Stored.' );
$second = $storage->put( $exact, $reference, 'application/pdf' );
$wpdb        = $GLOBALS['wpdb'];
$wpdb->asked = array();
$wpdb->held  = 1;
$beside      = $storage->put( $small, 'bucket://beside.pdf', 'application/pdf' );
connector_same( 'bucket://beside-2.pdf', $beside['reference'], 'A name that another request is writing is left to it.' );
connector_same( array( 'GET', 'GET', 'RELEASE' ), array_map( static fn( string $sql ): string => explode( '_', substr( $sql, 7 ) )[0], $wpdb->asked ), 'What was not held is not given back.' );
connector_same( 'ok', $storage->delete( 'bucket://beside-2.pdf' )['state'] ?? 'ok', 'Gone again.' );
$wpdb->lost = true;
connector_same( 'bucket_busy', $code( $storage->put( $small, 'bucket://beside.pdf', 'application/pdf' ) ), 'Nothing is written when nobody can say who holds the name.' );
$wpdb->lost = false;
$third  = $storage->put( $two, $reference, 'application/pdf' );
connector_same( array( "bucket://items/12/A book \u{e9}-2.pdf", "bucket://items/12/A book \u{e9}-3.pdf" ), array( $second['reference'], $third['reference'] ), 'Names that are taken get a number.' );
connector_same( 5000, $storage->stat( $reference )['size'], 'The first is as before.' );
$wpdb->named = array( 'bucket://lost.pdf' );
$later       = $storage->put( $small, 'bucket://lost.pdf', 'application/pdf' );
connector_same( 'bucket://lost-2.pdf', $later['reference'], 'A name that a version still has is not given to another file, though nothing lies there.' );
$wpdb->broken = true;
connector_same( 'bucket_write_failed', $code( $storage->put( $small, 'bucket://unsure.pdf', 'application/pdf' ) ), 'Nor when nobody can say.' );
$wpdb->broken = false;
$wpdb->named  = array();
connector_same( 'ok', $storage->delete( 'bucket://lost-2.pdf' )['state'] ?? 'ok', 'Gone again.' );
connector_same( file_get_contents( $small ), $bytes( $folder . "/items/12/A book \u{e9}.pdf", 5000 ), 'Below the folder.' );
$long = $storage->put( $small, 'bucket://' . str_repeat( "\u{e9}", 125 ) . '.pdf', 'application/pdf' );
$more = $storage->put( $small, 'bucket://' . str_repeat( "\u{e9}", 125 ) . '.pdf', 'application/pdf' );
connector_assert( 'ok' === $more['state'] && str_ends_with( $more['reference'], "\u{e9}-2.pdf" ) && strlen( $more['reference'] ) <= 9 + 255, 'A long name is shortened by whole characters.' );
$storage->delete( $long['reference'] );
$storage->delete( $more['reference'] );
foreach ( array( 'bucket://', 'bucket://a/../b', 'bucket://a..b', 'bucket:///a', 'bucket://a//b', "bucket://a\n", "bucket://a\xff", 'bucket://a/', 'protected-local://a', 'bucket://' . str_repeat( 'a/', 500 ) . 'a' ) as $bad ) {
	connector_same( 'bucket_reference_invalid', $code( $storage->put( $small, $bad, 'text/plain' ) ), 'Refused: ' . var_export( $bad, true ) );
	connector_same( 'bucket_reference_invalid', $code( $storage->stat( $bad ) ), 'Not looked for.' );
	connector_same( 'bucket_reference_invalid', $code( $storage->delete( $bad ) ), 'Nor deleted.' );
}
connector_assert( Free_Library_Bucket_Storage::is_reference( 'bucket://a' ) && ! Free_Library_Bucket_Storage::is_reference( 'protected-local://a' ) && ! Free_Library_Bucket_Storage::is_reference( null ), 'Told by the scheme.' );
$fault( array( 'short' => true ) );
connector_same( 'bucket_size_wrong', $code( $answer( $storage->put( $small, 'bucket://short', 'text/plain' ) ) ), 'The size is checked.' );
$fault();
connector_same( 'bucket_not_found', $code( $storage->stat( 'bucket://short' ) ), 'And what is short does not stay.' );
$fault( array( 'fail_part' => array( 'number' => 1, 'times' => 3, 'status' => 500, 'code' => 'InternalError' ) ) );
connector_same( 'bucket_no_answer', $code( $answer( $storage->put( $two, 'bucket://never', 'text/plain' ) ) ), 'A failing part.' );
$fault();
connector_same( 'bucket_not_found', $code( $storage->stat( 'bucket://never' ) ), 'Leaves nothing.' );

// Reading.
$open = $storage->open( $reference );
connector_same( 5000, $open->size(), 'Opened.' );
connector_same( null, $open->ready( 100, 50 ), 'A range.' );
connector_same( substr( (string) file_get_contents( $small ), 100, 50 ), $open->piece(), 'Its bytes.' );
connector_same( '', $open->piece(), 'And no more.' );
$client()->put_file( $folder . "/items/12/A book \u{e9}.pdf", $file( 5000, 'other' ) );
connector_same( 'library_file_unavailable', $open->ready( 0, 10 )->get_error_code(), 'A changed file is not sent.' );
connector_same( 'library_file_missing', $storage->open( 'bucket://nothing' )->get_error_code(), 'A missing one.' );

// The listing.
$fault( array( 'page_size' => 2 ) );
$found  = array();
$cursor = null;
$pages  = 0;
do {
	$listed = $storage->each_file(
		static function ( array $entry ) use ( &$found ): void {
			$found[] = $entry['reference'];
		},
		$cursor
	);
	connector_same( 'ok', $listed['state'], 'A page.' );
	$cursor = $listed['next'];
	++$pages;
} while ( null !== $cursor );
$fault();
connector_same( array( "bucket://items/12/A book \u{e9}-2.pdf", "bucket://items/12/A book \u{e9}-3.pdf", $reference ), $found, 'Every file of the folder, once.' );
connector_same( 2, $pages, 'Page by page.' );
connector_same( array( 'state' => 'ok' ), $storage->delete( $reference ), 'Deleted.' );
connector_same( array( 'state' => 'ok' ), $storage->delete( $reference ), 'Twice.' );
connector_same( 'bucket_not_found', $code( $storage->stat( $reference ) ), 'Gone.' );
connector_same( array( 'state' => 'ok' ), $storage->forget( $no_files ), 'Forgotten.' );
connector_same( null, $storage->public_settings(), 'Nothing is left.' );

ob_start();
var_dump( $said, $storage );
print_r( $storage );
$dumps = ob_get_clean() . json_encode( $said );
connector_assert( ! str_contains( $dumps, $secret ), 'No answer or dump holds the secret.' );
connector_assert( ! str_contains( $logged(), $secret ), 'It is never sent.' );

echo "Bucket storage contract passed.\n";

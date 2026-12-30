<?php
/**
 * A server that writes down speech: what is sent, what is kept, and what is refused (ADR-0235).
 */

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'DAY_IN_SECONDS', 86400 );
define( 'DB_NAME', 'library' );
define( 'CARLINA_LIBRARY_ALLOWED_HOSTS', 'parakeet:8080, quiet' );

final class WP_Error {
	public function __construct( public string $code = '', public string $message = '', public array $data = array() ) {}
	public function get_error_code(): string { return $this->code; }
}
function is_wp_error( $value ): bool { return $value instanceof WP_Error; }
function __( string $text ): string { return $text; }
function get_option( string $name, $fallback = false ) { return $GLOBALS['options'][ $name ] ?? $fallback; }
function update_option( string $name, $value, $autoload = null ): bool { $GLOBALS['options'][ $name ] = $value; return true; }
function delete_option( string $name ): bool { unset( $GLOBALS['options'][ $name ] ); return true; }
function get_transient( string $name ) { return $GLOBALS['transients'][ $name ] ?? false; }
function set_transient( string $name, $value, int $seconds ): bool { $GLOBALS['transients'][ $name ] = $value; return true; }
function apply_filters( string $name, $value, ...$more ) { return isset( $GLOBALS['filters'][ $name ] ) ? $GLOBALS['filters'][ $name ]( $value, ...$more ) : $value; }
function current_user_can( string $capability ): bool { return 'manage_options' === $capability && $GLOBALS['administrator']; }
function get_current_user_id(): int { return $GLOBALS['who']; }
function wp_parse_url( string $url, int $part = -1 ) { return parse_url( $url, $part ); }
function wp_check_invalid_utf8( string $text, bool $strip = false ): string { return mb_check_encoding( $text, 'UTF-8' ) ? $text : mb_scrub( $text, 'UTF-8' ); }
function wp_get_environment_type(): string { return 'production'; }

$includes = dirname( __DIR__ ) . '/free-library/includes/';
/** Decides what is a public address: here, all but those that begin with 10. */
final class Free_Library_Cover_Fetcher {
	public static function is_public_address( string $address ): bool { return ! str_starts_with( $address, '10.' ); }
}
require_once $includes . 'core/interface-free-library-source-secret-key-provider.php';
require_once $includes . 'core/class-free-library-source-secret-key.php';
require_once $includes . 'core/class-free-library-source-canonical-json.php';
require_once $includes . 'core/class-free-library-source-secret-crypto.php';
require_once $includes . 'services/class-free-library-speech-service.php';

/** Database that knows locks only. `others` are held by another request. */
final class Speech_Database {
	public string $prefix = 'wp_';
	public array $held    = array();
	public int $others    = 0;
	public function prepare( string $query, string $name ): array { return array( $query, $name ); }
	public function get_var( array $query ): string {
		list( $sql, $name ) = $query;
		if ( str_contains( $sql, 'RELEASE_LOCK' ) ) {
			unset( $this->held[ $name ] );
			return '1';
		}
		if ( isset( $this->held[ $name ] ) || ( count( $this->held ) > 0 && $this->others-- > 0 ) ) {
			return '0';
		}
		$this->held[ $name ] = true;
		return '1';
	}
}

/** The server at the other end. */
final class Speech_Server implements Free_Library_Source_HTTP_Port {
	public array $asked  = array();
	public array $answer = array();
	/** @var callable|null */
	public $meanwhile = null;
	public function request( string $method, string $url, array $options = array() ): array {
		$this->asked[] = array( $method, $url, $options );
		if ( null !== $this->meanwhile ) {
			( $this->meanwhile )();
		}
		return $this->answer;
	}
	public function says( string $body, int $status = 200 ): void {
		$this->answer = array( 'state' => 'answered', 'status' => $status, 'headers' => array(), 'body' => $body );
	}
}

$failed = 0;
$check  = static function ( bool $ok, string $what ) use ( &$failed ): void {
	if ( ! $ok ) {
		++$failed;
		fwrite( STDERR, "FAIL {$what}\n" );
	}
};
$code   = static fn( $result ): string => $result instanceof WP_Error ? substr( $result->code, 15 ) . ' ' . $result->data['status'] : 'answer';
$wav    = static fn( int $bytes ): string => 'RIFF' . pack( 'V', 36 + $bytes ) . 'WAVEfmt ' . pack( 'VvvVVvv', 16, 1, 1, 16000, 32000, 2, 16 ) . 'data' . pack( 'V', $bytes ) . str_repeat( "\1", $bytes );

$GLOBALS['options']       = array();
$GLOBALS['transients']    = array();
$GLOBALS['filters']       = array();
$GLOBALS['administrator'] = true;
$GLOBALS['wpdb']          = new Speech_Database();
$server                   = new Speech_Server();
$egress                   = new Free_Library_Source_Egress( static fn( string $host ): array => array( 'speech.example.org' => array( '93.184.216.34' ), 'other.example.org' => array( '93.184.216.35' ), 'parakeet' => array( '10.0.0.7' ), 'quiet' => array( '10.0.0.8' ), 'hidden.example.org' => array( '10.0.0.9' ) )[ $host ] ?? array(), true );
$with_key                 = new Free_Library_Source_Secret_Crypto( new Free_Library_Source_Secret_Key( base64_encode( str_repeat( 'k', 32 ) ) ) );
$service                  = new Free_Library_Speech_Service( array( 'http' => $server, 'egress' => $egress, 'crypto' => $with_key ) );
$option                   = 'free_library_speech_service';
// What a page that was loaded just now would send.
$say    = static function ( Free_Library_Speech_Service $by, string $sound, int $user, string $service ): string|WP_Error {
	$GLOBALS['who'] = $user;
	return $by->write_down( $sound, $user, $service );
};
$agreed = static fn( int $user ): string => (string) ( $service->offered( $user )['id'] ?? '' );

// Nothing is set.
$check( null === $service->offered( 7 ) && null === $service->view(), 'nothing is offered at first' );
$check( 'off 404' === $code( $say( $service, $wav( 32000 ), 7, $agreed( 7 ) ) ), 'and nothing is written down' );

// Trying a service.
$server->says( '{"text":""}' );
$check( true === $service->configure( ' https://Speech.example.org/v1/audio/transcriptions/ ', ' parakeet-tdt ', 'sk-123' ), 'a service that answers is kept' );
$check( array( 'address' => 'https://speech.example.org/v1', 'model' => 'parakeet-tdt', 'has_key' => true, 'encrypted' => true ) === $service->view(), 'with its address in one shape, and without its key' );
$check( ! str_contains( serialize( $GLOBALS['options'] ), 'sk-123' ), 'the key is sealed' );
$offer = $service->offered( 7 );
$check( 32 === strlen( $offer['id'] ) && array( 'id' => $offer['id'], 'host' => 'speech.example.org', 'seconds' => 120 ) === $offer, 'a reader hears the name of the server' );
list( $method, $url, $sent ) = $server->asked[0];
$check( 'POST https://speech.example.org/v1/audio/transcriptions' === "{$method} {$url}" && 'Bearer sk-123' === $sent['headers']['Authorization'], 'it was tried with the key' );
$check( 1 === preg_match( '~^multipart/form-data; boundary=(carlina[0-9a-f]{32})$~', $sent['headers']['Content-Type'], $edge ), 'as a form' );
$parts = explode( "--{$edge[1]}", $sent['body'] );
$check( 5 === count( $parts ) && "--\r\n" === $parts[4] && str_ends_with( $parts[1], "name=\"model\"\r\n\r\nparakeet-tdt\r\n" ) && str_contains( $parts[2], "name=\"response_format\"\r\n\r\njson" ) && str_contains( $parts[3], "name=\"file\"; filename=\"note.wav\"\r\nContent-Type: audio/wav\r\n\r\nRIFF" ), 'with the model and a recording' );

// What cannot be kept.
$kept = $GLOBALS['options'][ $option ];
foreach ( array(
	'address 400'  => array( '', 'ftp://speech.example.org', 'https://user:pass@speech.example.org/v1', 'https://speech.example.org/v1?x=1', 'https://speech.example.org/v 1' ),
	'plain 400'    => array( 'http://speech.example.org/v1', 'http://quiet:8080/v1', 'http://hidden.example.org/v1' ),
	'private 400'  => array( 'https://hidden.example.org/v1' ),
	'unreachable 502' => array( 'https://nowhere.example.org/v1' ),
) as $reason => $addresses ) {
	foreach ( $addresses as $address ) {
		$asked = count( $server->asked );
		$check( $reason === $code( $service->configure( $address, 'm', '' ) ) && count( $server->asked ) === $asked, "{$address} is refused as {$reason}" );
	}
}
$check( 'model 400' === $code( $service->configure( 'https://speech.example.org', "a\nb", '' ) ) && 'model 400' === $code( $service->configure( 'https://speech.example.org', ' ', '' ) ), 'a model needs a name' );
$check( 'key 400' === $code( $service->configure( 'https://speech.example.org', 'm', "a\r\nX-Other: b" ) ), 'a key cannot carry another header' );
$server->says( '', 401 );
$check( 'key_refused 502' === $code( $service->configure( 'https://other.example.org/v1', 'm', null ) ) && ! isset( end( $server->asked )[2]['headers']['Authorization'] ), 'the key does not go to another server, which is tried without' );
foreach ( array(
	'key_refused 502' => array( 401, '' ),
	'not_found 502'   => array( 404, '{"error":"x"}' ),
	'refused 502'     => array( 400, '' ),
	'server_busy 503' => array( 429, '' ),
	'answer 502'      => array( 200, '<html>' ),
) as $reason => list( $status, $body ) ) {
	$server->says( $body, $status );
	$check( $reason === $code( $service->configure( 'https://speech.example.org/v1', 'new', 'sk-9' ) ), "{$status} is told as {$reason}" );
}
$server->answer = array( 'state' => 'failed', 'reason' => 'timed_out' );
$check( 'silent 502' === $code( $service->configure( 'https://speech.example.org/v1', 'new', 'sk-9' ) ), 'no answer is told' );
$GLOBALS['administrator'] = false;
$check( 'forbidden 403' === $code( $service->configure( 'https://speech.example.org/v1', 'new', '' ) ) && 'forbidden 403' === $code( $service->forget() ), 'others set and remove nothing' );
$GLOBALS['administrator'] = true;
$check( $kept === $GLOBALS['options'][ $option ], 'and none of this changed what was kept' );

// Another model with the present key.
$server->says( '{"text":"x"}' );
$check( true === $service->configure( 'https://speech.example.org/v1', 'canary', null ) && 'Bearer sk-123' === end( $server->asked )[2]['headers']['Authorization'], 'the key stays when none is given' );

// Whoever removes it while somebody else tries one is asked to wait, or it would come back with its key.
$meanwhile         = null;
$server->meanwhile = static function () use ( $service, &$meanwhile, $server ): void {
	$server->meanwhile = null;
	$meanwhile         = array( $service->forget(), $service->configure( 'https://other.example.org', 'm', '' ) );
};
$check( true === $service->configure( 'https://speech.example.org/v1', 'canary', null ) && array( 'being_set 409', 'being_set 409' ) === array_map( $code, $meanwhile ) && array() === $GLOBALS['wpdb']->held, 'one change at a time' );

// Speaking.
$GLOBALS['administrator'] = false;
$server->says( '{"text":"  First line.\u0007\nSecond   line. "}' );
$sound = $wav( 48000 );
$check( "First line. \nSecond   line." === $say( $service, $sound, 7, $agreed( 7 ) ), 'the text comes back, without control characters' );
$check( str_contains( end( $server->asked )[2]['body'], $sound ) && ! str_contains( end( $server->asked )[2]['body'], 'name="language"' ), 'the recording was sent as it is' );
$check( 2 === $GLOBALS['transients']['free_library_spoken_7']['seconds'] && array() === $GLOBALS['wpdb']->held, 'two seconds are counted, and the locks are free' );
$other = $sound;
$other[22] = "\2";
foreach ( array( 'nothing' => '', 'only a head' => $wav( 0 ), 'half a sample' => $wav( 33 ), 'two channels' => $other, 'a wrong length' => $sound . 'xx', 'too long' => $wav( 32000 * 120 + 2 ), 'something else' => str_repeat( 'x', 5000 ) ) as $what => $given ) {
	$check( 'sound 400' === $code( $say( $service, $given, 7, $agreed( 7 ) ) ), "{$what} is not sent" );
}
$check( 'answer' === $code( $say( $service, $wav( 32000 * 120 ), 8, $agreed( 8 ) ) ), 'two minutes are' );

// One at a time for a person, two for the library.
$again             = null;
$server->meanwhile = static function () use ( $service, $wav, &$again, $server, $agreed, $say ): void {
	$server->meanwhile = null;
	$again             = array( $say( $service, $wav( 32000 ), 7, $agreed( 7 ) ), $say( $service, $wav( 32000 ), 8, $agreed( 8 ) ) );
};
$say( $service, $wav( 32000 ), 7, $agreed( 7 ) );
$check( 'busy 429' === $code( $again[0] ) && 'answer' === $code( $again[1] ), 'a person waits for their own recording, another one does not' );
$GLOBALS['wpdb']->others = 2;
$check( 'busy 429' === $code( $say( $service, $wav( 32000 ), 9, $agreed( 9 ) ) ) && array() === $GLOBALS['wpdb']->held && ! isset( $GLOBALS['transients']['free_library_spoken_9'] ), 'a third one of the library waits, and is not counted' );
$GLOBALS['wpdb']->others = 0;

// Whoever calls the service has to be the person who spoke.
$GLOBALS['who'] = 8;
$asked          = count( $server->asked );
$check( 'nobody 403' === $code( $service->write_down( $sound, 7, $agreed( 7 ) ) ), 'nobody speaks for somebody else' );
$GLOBALS['who'] = 0;
$check( 'nobody 403' === $code( $service->write_down( $sound, 0, $agreed( 0 ) ) ) && count( $server->asked ) === $asked, 'nor a visitor' );

// Somebody agreed to one service, and it is another one by now.
$page = $agreed( 7 );
$GLOBALS['administrator'] = true;
$was = $GLOBALS['options'][ $option ];
foreach ( array( 'another server' => 'https://other.example.org/v1', 'another port' => 'https://speech.example.org:8443/v1' ) as $what => $address ) {
	$check( true === $service->configure( $address, 'm', '' ), "{$what} is set" );
	$asked  = count( $server->asked );
	$counts = $GLOBALS['transients'];
	$refused = $say( $service, $sound, 7, $page );
	$check( 'changed 409' === $code( $refused ) && count( $server->asked ) === $asked && $GLOBALS['transients'] === $counts, "{$what} gets nothing that was said for the first" );
	$check( $service->offered( 7 ) === $refused->data['service'] && $page !== $refused->data['service']['id'], 'and the page hears which one it is now' );
	$check( 'answer' === $code( $say( $service, $sound, 7, $refused->data['service']['id'] ) ), 'which takes it once somebody agreed' );
}
$GLOBALS['options'][ $option ] = $was;
$check( 'changed 409' === $code( $say( $service, $sound, 8, $page ) ) && 'changed 409' === $code( $say( $service, $sound, 7, '' ) ), 'nobody agrees for somebody else, or without a word' );
$check( true === $service->configure( 'https://speech.example.org/v2', 'other', null ) && $page === $agreed( 7 ), 'another model of the same server asks nobody again' );
$GLOBALS['options'][ $option ] = $was;
$GLOBALS['administrator']      = false;

// What cost the server nothing costs nobody minutes.
$before = $GLOBALS['transients']['free_library_spoken_7']['seconds'];
foreach ( array( 400, 401, 404, 413, 429 ) as $status ) {
	$server->says( '', $status );
	$say( $service, $sound, 7, $agreed( 7 ) );
}
$server->answer = array( 'state' => 'failed', 'reason' => 'unreachable' );
$check( 'unreachable 502' === $code( $say( $service, $sound, 7, $agreed( 7 ) ) ) && $before === $GLOBALS['transients']['free_library_spoken_7']['seconds'], 'a server that did nothing is not counted' );
$server->answer = array( 'state' => 'failed', 'reason' => 'timed_out' );
$check( 'silent 502' === $code( $say( $service, $sound, 7, $agreed( 7 ) ) ) && $before + 2 === $GLOBALS['transients']['free_library_spoken_7']['seconds'], 'one that worked until nobody waited any longer is' );
$server->says( '', 500 );
$check( 'failed 502' === $code( $say( $service, $sound, 7, $agreed( 7 ) ) ) && $before + 4 === $GLOBALS['transients']['free_library_spoken_7']['seconds'], 'and one that failed at its work too' );
$server->says( '{"text":"x"}' );

// A day has its measure.
$GLOBALS['filters']['free_library_speech_minutes_a_day'] = static fn( int $minutes, int $user ): int => 60 === $minutes && 10 === $user ? 1 : 0;
$check( 'answer' === $code( $say( $service, $wav( 32000 * 40 ), 10, $agreed( 10 ) ) ) && 'spent 429' === $code( $say( $service, $wav( 32000 * 21 ), 10, $agreed( 10 ) ) ) && 'answer' === $code( $say( $service, $wav( 32000 * 20 ), 10, $agreed( 10 ) ) ), 'no more than a minute' );
$GLOBALS['transients']['free_library_spoken_10']['day'] = '2026-01-01';
$check( 'answer' === $code( $say( $service, $wav( 32000 * 40 ), 10, $agreed( 10 ) ) ), 'and tomorrow again' );
$GLOBALS['filters'] = array();

// The key of the configuration changed.
$elsewhere = new Free_Library_Speech_Service( array( 'http' => $server, 'egress' => $egress, 'crypto' => new Free_Library_Source_Secret_Crypto( new Free_Library_Source_Secret_Key( base64_encode( str_repeat( 'x', 32 ) ) ) ) ) );
$asked     = count( $server->asked );
$check( 'key_unreadable 503' === $code( $say( $elsewhere, $wav( 32000 ), 7, $agreed( 7 ) ) ) && count( $server->asked ) === $asked, 'a key that cannot be read is told, and nothing is sent without it' );

// A service of one's own, without a key and without encryption.
$GLOBALS['administrator'] = true;
$none                     = new Free_Library_Speech_Service( array( 'http' => $server, 'egress' => $egress, 'crypto' => new Free_Library_Source_Secret_Crypto( new Free_Library_Source_Secret_Key( '' ) ) ) );
$check( 'no_secret_key 409' === $code( $none->configure( 'http://parakeet:8080', 'm', 'sk-1' ) ), 'a key needs a secret to be sealed with' );
$check( true === $none->configure( 'http://parakeet:8080', 'm', '' ) && array( 'address' => 'http://parakeet:8080/v1', 'model' => 'm', 'has_key' => false, 'encrypted' => false ) === $none->view(), 'without a key none is needed' );
$check( ! isset( end( $server->asked )[2]['headers']['Authorization'] ) && 'answer' === $code( $say( $none, $wav( 32000 ), 7, $agreed( 7 ) ) ), 'and none is sent' );
$check( true === $none->forget() && array() === $GLOBALS['options'] && null === $none->offered( 7 ) && true === $none->forget(), 'it can be forgotten' );
$GLOBALS['options'][ $option ] = array( 'address' => 7 );
$check( null === $none->offered( 7 ) && 'off 404' === $code( $say( $none, $wav( 32000 ), 7, $agreed( 7 ) ) ), 'damaged settings are none' );

// Only this one may speak without encryption.
$check( 'insecure_scheme' === ( new Free_Library_Source_Egress( static fn(): array => array( '10.0.0.7' ) ) )->admit( 'http://parakeet:8080/' )['reason'], 'for everything else plain HTTP stays refused' );

if ( $failed > 0 ) {
	exit( 1 );
}
echo "Speech service contract passed.\n";

<?php
/**
 * Language packs for speech: fetched in pieces from one revision, checked, offered and removed (ADR-0234).
 */

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/' );

final class WP_Error {
	public function __construct( public string $code = '', public string $message = '', public array $data = array() ) {}
	public function get_error_code(): string { return $this->code; }
}
function is_wp_error( $value ): bool { return $value instanceof WP_Error; }
function __( string $text ): string { return $text; }
function get_option( string $name, $fallback = false ) { return $GLOBALS['options'][ $name ] ?? $fallback; }
function update_option( string $name, $value, $autoload = null ): bool { if ( $GLOBALS['stuck'] ?? false ) { return false; } $GLOBALS['options'][ $name ] = $value; return true; }
function current_user_can( string $capability ): bool { return 'manage_options' === $capability && ( $GLOBALS['administrator'] ?? true ); }
function delete_option( string $name ): bool { unset( $GLOBALS['options'][ $name ] ); return true; }
function wp_delete_file( string $path ): void { if ( ! ( $GLOBALS['stuck'] ?? false ) ) { unlink( $path ); } }
function set_url_scheme( string $url ): string { return $url; }

final class Free_Library_Local_Storage {}
require dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-speech-models.php';

$GLOBALS['options'] = array();
$root               = sys_get_temp_dir() . '/fl-speech-' . bin2hex( random_bytes( 6 ) );
mkdir( $root );

final class Speech_Storage {
	public function __construct( public string $root ) {}
	public function guarded_folder( string $name, bool $create ): ?string {
		$folder = $this->root . '/' . $name . '/';
		if ( ! is_dir( $folder ) && ( ! $create || ! mkdir( $folder ) ) ) {
			return null;
		}
		return $folder;
	}
	public function get_url( string $path ): string { return 'https://library.example/uploads/' . $path; }
}

/** Answers for parts of files, as GitHub does. */
final class Speech_HTTP implements Free_Library_Source_HTTP_Port {
	public array $files   = array();
	public array $asked   = array();
	public ?array $instead = null;
	public function request( string $method, string $url, array $options = array() ): array {
		$range         = (string) ( $options['headers']['Range'] ?? '' );
		$this->asked[] = $method . ' ' . $url . ' ' . $range;
		if ( null !== $this->instead ) {
			return $this->instead;
		}
		preg_match( '/^bytes=(\d+)-(\d+)$/', $range, $at );
		$whole = $this->files[ basename( $url ) ];
		return array(
			'state'   => 'answered',
			'status'  => 206,
			'headers' => array( 'content-range' => "bytes {$at[1]}-{$at[2]}/" . strlen( $whole ) ),
			'body'    => substr( $whole, (int) $at[1], $at[2] - $at[1] + 1 ),
		);
	}
}

$failed = 0;
$check  = static function ( bool $ok, string $what ) use ( &$failed ): void {
	if ( ! $ok ) {
		++$failed;
		fwrite( STDERR, "FAIL {$what}\n" );
	}
};
$code   = static fn( $result ): string => $result instanceof WP_Error ? $result->code . ' ' . $result->data['status'] : 'answer';

$piece     = Free_Library_Speech_Models::PIECE_BYTES;
$detector  = random_bytes( 500 );
$large     = str_repeat( random_bytes( 1024 ), 8192 ) . random_bytes( 700 );
$small     = random_bytes( 900 );
$describe  = static fn( string $bytes, array $more ): array => $more + array( 'bytes' => strlen( $bytes ), 'sha256' => hash( 'sha256', $bytes ) );
$http      = new Speech_HTTP();
$storage   = new Speech_Storage( $root );
$packs     = array(
	'pl-cs' => $describe( $large, array( 'languages' => array( 'pl', 'cs' ) ) ),
	'ja'    => $describe( $small, array( 'languages' => array( 'ja' ) ) ),
);
$http->files = array( 'vad.gz' => $detector, 'pl-cs.tzf.gz' => $large, 'ja.tzf.gz' => $small );
$models      = new Free_Library_Speech_Models( $http, $storage, $packs, $describe( $detector, array( 'file' => 'vad.gz' ) ) );
$folder      = $root . '/speech-models/';
$source      = Free_Library_Speech_Models::SOURCE;

// The table itself.
$languages = array_merge( ...array_column( Free_Library_Speech_Models::PACKS, 'languages' ) );
$check( array() === array_diff( array( 'en', 'de', 'hi', 'hu', 'ja', 'nl', 'pl' ), $languages ) && count( $languages ) === count( array_unique( $languages ) ), 'every language of the Library is in exactly one pack' );
$check( 1 === preg_match( '~^https://raw\.githubusercontent\.com/dkaraush/tinyasr/[0-9a-f]{40}/models/$~', $source ), 'the files come from one revision' );
foreach ( array_merge( array( Free_Library_Speech_Models::DETECTOR ), array_values( Free_Library_Speech_Models::PACKS ) ) as $file ) {
	$check( 1 === preg_match( '/^[0-9a-f]{64}$/', $file['sha256'] ) && $file['bytes'] > 1000000, 'every file has a checksum and a size' );
}

// Nobody can speak before something is here, and asking makes no folder.
$check( null === $models->offered() && ! is_dir( $folder ), 'nothing is offered at first' );
$check( array( false, false ) === array_column( $models->all(), 'here' ), 'the settings show every pack as not here' );
$check( 'speech_model_unknown 404' === $code( $models->fetch( '../ja' ) ) && 'speech_model_unknown 404' === $code( $models->remove( 'xx' ) ), 'an unknown pack is refused' );

// In pieces: what finds speech first, then the pack.
$total = 500 + strlen( $large );
$steps = array( $models->fetch( 'pl-cs' ), $models->fetch( 'pl-cs' ) );
$check( array( false, 500, $total ) === array( $steps[0]['complete'], $steps[0]['received_bytes'], $steps[0]['total_bytes'] ), 'the detector comes first' );
$check( array( false, 500 + $piece ) === array( $steps[1]['complete'], $steps[1]['received_bytes'] ), 'then a piece of the pack' );
$check( null === $models->offered() && array() === $GLOBALS['options'], 'half a pack is not offered' );

// A break keeps what is here.
foreach ( array(
	'no connection'      => array( 'state' => 'failed', 'reason' => 'unreachable' ),
	'the whole file'     => array( 'state' => 'answered', 'status' => 200, 'headers' => array(), 'body' => $large ),
	'another part'       => array( 'state' => 'answered', 'status' => 206, 'headers' => array( 'content-range' => 'bytes 0-699/' . strlen( $large ) ), 'body' => str_repeat( 'x', 700 ) ),
	'fewer bytes'        => array( 'state' => 'answered', 'status' => 206, 'headers' => array( 'content-range' => "bytes {$piece}-" . ( strlen( $large ) - 1 ) . '/' . strlen( $large ) ), 'body' => 'x' ),
	'a page of an error' => array( 'state' => 'answered', 'status' => 503, 'headers' => array(), 'body' => 'busy' ),
) as $what => $answer ) {
	$http->instead = $answer;
	$check( 'speech_model_not_reached 502' === $code( $models->fetch( 'pl-cs' ) ), "{$what} is told as not reached" );
	$check( filesize( glob( $folder . '*.part' )[0] ) === $piece, "{$what} leaves what is here alone" );
}
$http->instead = null;
$last          = $models->fetch( 'pl-cs' );
$check( array( 'id' => 'pl-cs', 'complete' => true, 'received_bytes' => $total, 'total_bytes' => $total ) === $last, 'and it goes on where it was' );
$check( end( $http->asked ) === "GET {$source}pl-cs.tzf.gz bytes={$piece}-" . ( strlen( $large ) - 1 ), 'only the rest is asked for' );
$check( "GET {$source}vad.gz bytes=0-499" === $http->asked[0], 'from the fixed revision' );

// What the browser is told.
$offered = $models->offered();
$name    = substr( hash( 'sha256', $large ), 0, 24 ) . '.bin';
$check( array( array( 'id' => 'pl-cs', 'url' => 'https://library.example/uploads/free-library/speech-models/' . $name, 'bytes' => strlen( $large ), 'languages' => array( 'pl', 'cs' ) ) ) === $offered['packs'], 'the pack with its address and languages' );
$check( 500 === $offered['detector']['bytes'] && str_ends_with( $offered['detector']['url'], '.bin' ), 'and what finds speech' );
$check( file_get_contents( $folder . $name ) === $large && array() === glob( $folder . '*.part' ), 'the file is what was sent' );
$asked = count( $http->asked );
$check( true === $models->fetch( 'pl-cs' )['complete'] && count( $http->asked ) === $asked && array( 'pl-cs' ) === $GLOBALS['options'][ Free_Library_Speech_Models::OPTION ], 'asking again fetches nothing and notes nothing twice' );

// Somebody else is at it.
$other = fopen( $folder . 'lock', 'c' );
flock( $other, LOCK_EX );
$check( 'speech_model_busy 409' === $code( $models->fetch( 'ja' ) ), 'one at a time' );
$check( 'speech_model_busy 409' === $code( $models->remove( 'pl-cs' ) ) && 1 === count( $models->offered()['packs'] ), 'and nothing is removed meanwhile' );
fclose( $other );

// Nobody but an administrator, wherever the call comes from.
$GLOBALS['administrator'] = false;
$check( 'speech_model_forbidden 403' === $code( $models->fetch( 'ja' ) ) && 'speech_model_forbidden 403' === $code( $models->remove( 'pl-cs' ) ) && 1 === count( $models->offered()['packs'] ), 'others change nothing' );
$GLOBALS['administrator'] = true;

// Something else than expected.
$http->files['ja.tzf.gz'] = strrev( $small );
$check( 'speech_model_wrong 502' === $code( $models->fetch( 'ja' ) ) && array() === glob( $folder . '*.part' ) && 1 === count( $models->offered()['packs'] ), 'a wrong file is thrown away' );
$http->files['ja.tzf.gz'] = $small;
$GLOBALS['stuck'] = true;
$check( 'speech_model_not_saved 500' === $code( $models->fetch( 'ja' ) ) && 1 === count( $models->offered()['packs'] ), 'a choice that was not saved is told' );
$GLOBALS['stuck'] = false;
$asked            = count( $http->asked );
$check( true === $models->fetch( 'ja' )['complete'] && count( $http->asked ) === $asked && array( true, true ) === array_column( $models->all(), 'here' ), 'and can be fetched again' );

// A part longer than the file, from another version.
unlink( $folder . substr( hash( 'sha256', $small ), 0, 24 ) . '.bin' );
$check( 1 === count( $models->offered()['packs'] ), 'a pack whose file is gone is not offered' );
file_put_contents( $folder . substr( hash( 'sha256', $small ), 0, 24 ) . '.bin.part', str_repeat( 'x', 2000 ) );
$check( true === $models->fetch( 'ja' )['complete'] && 2 === count( $models->offered()['packs'] ), 'a part that is too long is started again' );

// Removing.
$check( true === $models->remove( 'pl-cs' ) && array( 'ja' ) === array_column( $models->offered()['packs'], 'id' ) && ! is_file( $folder . $name ), 'one goes, the other stays' );
$GLOBALS['stuck'] = true;
$check( 'speech_model_files_left 500' === $code( $models->remove( 'ja' ) ) && null === $models->offered() && 2 === count( glob( $folder . '*.bin' ) ), 'files that stay are told, and the pack is off all the same' );
$GLOBALS['stuck'] = false;
$check( true === $models->remove( 'ja' ) && null === $models->offered() && array() === $GLOBALS['options'] && array() === glob( $folder . '*.bin' ), 'with the last one everything goes' );
$GLOBALS['options'][ Free_Library_Speech_Models::OPTION ] = array( 'gone-pack', 7, 'ja' );
$check( null === $models->offered(), 'an option without files offers nothing' );
$GLOBALS['options'][ Free_Library_Speech_Models::OPTION ] = 'broken';
$check( null === $models->offered(), 'nor does a damaged one' );

// No folder to write to.
rename( $root . '/speech-models', $root . '/elsewhere' );
$nowhere = new Free_Library_Speech_Models( $http, new Speech_Storage( $root . '/missing' ), $packs, $describe( $detector, array( 'file' => 'vad.gz' ) ) );
$check( 'speech_model_no_folder 500' === $code( @$nowhere->fetch( 'ja' ) ), 'no folder is told' );

array_map( 'unlink', glob( $root . '/elsewhere/*' ) );
rmdir( $root . '/elsewhere' );
rmdir( $root );
if ( $failed > 0 ) {
	exit( 1 );
}
echo "Speech models contract passed.\n";

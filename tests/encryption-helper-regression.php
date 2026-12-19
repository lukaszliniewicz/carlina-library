<?php
/**
 * Standalone regression fixture for Free Library encryption helpers.
 *
 * @package Free_Library
 */

define( 'ABSPATH', __DIR__ . '/' );

// Define a small error class with a runtime alias so the fixture stays standalone.
$encryption_helper_fixture_error_stub = new class( '' ) {
	/**
	 * Error code.
	 *
	 * @var string
	 */
	private $code;
	/**
	 * Error message.
	 *
	 * @var string
	 */
	private $message;

	/**
	 * Store a fixture error.
	 *
	 * @param string $code    Error code.
	 * @param string $message Error message.
	 */
	public function __construct( $code, $message = '' ) {
		$this->code    = $code;
		$this->message = $message;
	}

	/**
	 * Retrieve the fixture error code.
	 *
	 * @return string Error code.
	 */
	public function get_error_code() {
		return $this->code;
	}

	/**
	 * Retrieve the fixture error message.
	 *
	 * @return string Error message.
	 */
	public function get_error_message() {
		return $this->message;
	}
};
class_alias( get_class( $encryption_helper_fixture_error_stub ), 'WP_Error' );
unset( $encryption_helper_fixture_error_stub );

/**
 * Retrieve options from the fixture's in-memory map.
 *
 * @param string $option        Option name.
 * @param mixed  $default_value Default value.
 * @return mixed Option value or default.
 */
function get_option( $option, $default_value = false ) {
	global $encryption_helper_fixture_options;

	if ( array_key_exists( $option, $encryption_helper_fixture_options ) ) {
		return $encryption_helper_fixture_options[ $option ];
	}

	return $default_value;
}

require_once __DIR__ . '/../free-library/includes/free-library-encryption.php';

$encryption_helper_fixture_assertions = 0;
$encryption_helper_fixture_assert     = static function ( $condition, string $message ) use ( &$encryption_helper_fixture_assertions ) {
	++$encryption_helper_fixture_assertions;
	if ( ! $condition ) {
		fwrite( STDERR, 'FAIL: ' . $message . PHP_EOL );
		exit( 1 );
	}
};
$encryption_helper_fixture_options    = array(
	'free_library_encryption_enable'    => true,
	'free_library_encryption_key'       => str_repeat( 'K', 32 ),
	'free_library_encryption_mimetypes' => " text/plain \n application/json \n",
);

$encryption_helper_fixture_assert( free_library_is_video_file( 'video/mp4' ), 'Video MIME should be recognized.' );
$encryption_helper_fixture_assert( free_library_is_video_file( 'application/octet-stream', 'CLIP.MP4.ENC' ), 'Encrypted video extension should be recognized case-insensitively.' );
$encryption_helper_fixture_assert( ! free_library_is_video_file( 'application/octet-stream', 'notes.pdf' ), 'Ordinary document should not be recognized as video.' );

$encryption_helper_fixture_assert( ! free_library_should_encrypt( 'text/vtt', 100, 'captions.vtt' ), 'WebVTT subtitles should be exempt.' );
$encryption_helper_fixture_assert( ! free_library_should_encrypt( 'application/x-subrip', 100, 'captions.srt' ), 'SubRip subtitles should be exempt.' );
$encryption_helper_fixture_assert( ! free_library_should_encrypt( 'application/octet-stream', 100, 'clip.mp4' ), 'Video should be exempt while encryption is enabled.' );

$encryption_helper_fixture_options['free_library_encryption_enable'] = false;
$encryption_helper_fixture_assert( ! free_library_should_encrypt( 'text/plain', 100, 'notes.txt' ), 'Disabled encryption should not admit a MIME type.' );

$encryption_helper_fixture_options['free_library_encryption_enable'] = true;
$encryption_helper_fixture_options['free_library_encryption_key']    = 'short';
$encryption_helper_fixture_assert( ! free_library_should_encrypt( 'text/plain', 100, 'notes.txt' ), 'A wrong-length key should not admit a MIME type.' );

$encryption_helper_fixture_options['free_library_encryption_key'] = str_repeat( 'K', 32 );
$encryption_helper_fixture_assert( free_library_should_encrypt( 'application/json', 100, 'record.json' ), 'Configured newline-delimited MIME type should be admitted after trimming.' );
$encryption_helper_fixture_assert( ! free_library_should_encrypt( 'image/png', 100, 'image.png' ), 'Unconfigured MIME type should not be admitted.' );

$binary_plaintext = "binary\0payload\xFF";
$encrypted_binary = free_library_encrypt( $binary_plaintext );
$encryption_helper_fixture_assert( is_string( $encrypted_binary ), 'Binary plaintext should encrypt.' );
$encryption_helper_fixture_assert( 'FLG1' === substr( $encrypted_binary, 0, 4 ), 'GCM payload should use the FLG1 marker.' );
$encryption_helper_fixture_assert( strlen( substr( $encrypted_binary, 4, 12 ) ) === 12, 'GCM payload should contain a 12-byte IV.' );
$encryption_helper_fixture_assert( strlen( substr( $encrypted_binary, 16, 16 ) ) === 16, 'GCM payload should contain a 16-byte tag.' );
$encryption_helper_fixture_assert( strlen( $encrypted_binary ) === 32 + strlen( $binary_plaintext ), 'GCM layout should be marker, IV, tag, then ciphertext.' );
$encryption_helper_fixture_assert(
	openssl_decrypt( substr( $encrypted_binary, 32 ), 'aes-256-gcm', $encryption_helper_fixture_options['free_library_encryption_key'], OPENSSL_RAW_DATA, substr( $encrypted_binary, 4, 12 ), substr( $encrypted_binary, 16, 16 ), 'free-library-v1' ) === $binary_plaintext,
	'An independent OpenSSL consumer should read the established GCM layout and authenticated context.'
);
$encryption_helper_fixture_assert( free_library_decrypt( $encrypted_binary ) === $binary_plaintext, 'Binary plaintext should round-trip.' );

$encrypted_empty = free_library_encrypt( '' );
$encryption_helper_fixture_assert( is_string( $encrypted_empty ), 'Empty plaintext should encrypt.' );
$encryption_helper_fixture_assert( 'FLG1' === substr( $encrypted_empty, 0, 4 ), 'Empty plaintext payload should use the FLG1 marker.' );
$encryption_helper_fixture_assert( strlen( $encrypted_empty ) === 32, 'Empty plaintext payload should contain only marker, IV, and tag.' );
$encryption_helper_fixture_assert( free_library_decrypt( $encrypted_empty ) === '', 'Empty plaintext should round-trip.' );

$mutated_tag      = substr_replace( $encrypted_binary, chr( ord( $encrypted_binary[16] ) ^ 1 ), 16, 1 );
$decryption_error = free_library_decrypt( $mutated_tag );
$encryption_helper_fixture_assert( $decryption_error instanceof WP_Error, 'Mutated GCM tag should fail decryption.' );
$encryption_helper_fixture_assert( 'decryption_error' === $decryption_error->get_error_code(), 'Mutated GCM tag should keep the decryption_error code.' );
$encryption_helper_fixture_assert( 'OpenSSL decryption failed. The key may have been changed since this file was uploaded.' === $decryption_error->get_error_message(), 'Mutated GCM tag should keep the existing decryption message.' );

$truncated_error = free_library_decrypt( 'FLG1' . str_repeat( 'x', 27 ) );
$encryption_helper_fixture_assert( $truncated_error instanceof WP_Error, 'Truncated FLG1 payload should fail decryption.' );
$encryption_helper_fixture_assert( 'decryption_error' === $truncated_error->get_error_code(), 'Truncated FLG1 payload should keep the decryption_error code.' );
$encryption_helper_fixture_assert( 'Encrypted content is truncated.' === $truncated_error->get_error_message(), 'Truncated FLG1 payload should keep the existing message.' );

$legacy_iv         = str_repeat( "\x11", 16 );
$legacy_plaintext  = 'legacy CBC content';
$legacy_ciphertext = openssl_encrypt( $legacy_plaintext, 'aes-256-cbc', $encryption_helper_fixture_options['free_library_encryption_key'], OPENSSL_RAW_DATA, $legacy_iv );
$encryption_helper_fixture_assert( is_string( $legacy_ciphertext ), 'Fixture should create legacy CBC ciphertext through OpenSSL.' );
$legacy_bytes = $legacy_iv . $legacy_ciphertext;
foreach ( array( $legacy_bytes, '', 'plaintext', 'FLG0' . substr( $encrypted_binary, 4 ) ) as $unsupported_bytes ) {
	$unsupported_error = free_library_decrypt( $unsupported_bytes );
	$encryption_helper_fixture_assert( $unsupported_error instanceof WP_Error && 'decryption_error' === $unsupported_error->get_error_code(), 'Ordinary decryption rejects CBC, plaintext, empty and unknown-format input.' );
	$encryption_helper_fixture_assert( 'Encrypted content requires the authenticated FLG1 format. Convert historical content before reading it.' === $unsupported_error->get_error_message(), 'Unsupported formats require explicit conversion without a fallback decoder.' );
}

// Recovery is an explicit conversion outside ordinary delivery. Preserve the
// retained original while the real writer produces a new authenticated copy.
$recovered_plaintext = openssl_decrypt( substr( $legacy_bytes, 16 ), 'aes-256-cbc', $encryption_helper_fixture_options['free_library_encryption_key'], OPENSSL_RAW_DATA, substr( $legacy_bytes, 0, 16 ) );
$encryption_helper_fixture_assert( $recovered_plaintext === $legacy_plaintext, 'The independent offline fixture can recover the historical input.' );
$converted_bytes = free_library_encrypt( $recovered_plaintext );
$encryption_helper_fixture_assert( is_string( $converted_bytes ) && 'FLG1' === substr( $converted_bytes, 0, 4 ) && free_library_decrypt( $converted_bytes ) === $legacy_plaintext, 'Explicit conversion preserves decoded identity through the current authenticated writer and reader.' );
$encryption_helper_fixture_assert( $legacy_bytes === $legacy_iv . $legacy_ciphertext && free_library_decrypt( $legacy_bytes ) instanceof WP_Error, 'Conversion preserves the original without reopening ordinary CBC delivery.' );

unset( $encryption_helper_fixture_options['free_library_encryption_key'] );
$encryption_helper_fixture_assert( ! free_library_should_encrypt( 'text/plain', 100, 'notes.txt' ), 'Missing key should not produce an encryption decision.' );
$missing_encryption_error = free_library_encrypt( 'content' );
$missing_decryption_error = free_library_decrypt( 'encrypted' );
$encryption_helper_fixture_assert( $missing_encryption_error instanceof WP_Error && 'encryption_error' === $missing_encryption_error->get_error_code(), 'Missing key should keep the encryption_error code.' );
$encryption_helper_fixture_assert( $missing_decryption_error instanceof WP_Error && 'decryption_error' === $missing_decryption_error->get_error_code(), 'Missing key should keep the decryption_error code.' );
$encryption_helper_fixture_assert( 'Invalid encryption key.' === $missing_encryption_error->get_error_message(), 'Missing key should keep the existing encryption message.' );
$encryption_helper_fixture_assert( 'Invalid encryption key.' === $missing_decryption_error->get_error_message(), 'Missing key should keep the existing decryption message.' );

$encryption_helper_fixture_options['free_library_encryption_key'] = 'short';
$encryption_helper_fixture_assert( ! free_library_should_encrypt( 'text/plain', 100, 'notes.txt' ), 'Short key should not produce an encryption decision.' );
$short_encryption_error = free_library_encrypt( 'content' );
$short_decryption_error = free_library_decrypt( 'encrypted' );
$encryption_helper_fixture_assert( $short_encryption_error instanceof WP_Error && 'encryption_error' === $short_encryption_error->get_error_code(), 'Short key should keep the encryption_error code.' );
$encryption_helper_fixture_assert( $short_decryption_error instanceof WP_Error && 'decryption_error' === $short_decryption_error->get_error_code(), 'Short key should keep the decryption_error code.' );
$encryption_helper_fixture_assert( 'Invalid encryption key.' === $short_encryption_error->get_error_message(), 'Short key should keep the existing encryption message.' );
$encryption_helper_fixture_assert( 'Invalid encryption key.' === $short_decryption_error->get_error_message(), 'Short key should keep the existing decryption message.' );

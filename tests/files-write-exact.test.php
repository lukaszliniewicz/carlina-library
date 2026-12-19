<?php
/**
 * Standalone contract for exact file writes.
 *
 * @package FreeLibrary
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}

/**
 * Minimal WordPress error for this standalone fixture.
 */
final class WP_Error {
	/**
	 * Create an error.
	 *
	 * @param string $code    Error code.
	 * @param string $message Error message.
	 * @param array  $data    Error data.
	 */
	public function __construct(
		private string $code,
		private string $message = '',
		private array $data = array()
	) {}

	/**
	 * Error code.
	 *
	 * @return string
	 */
	public function get_error_code(): string {
		return $this->code;
	}

	/**
	 * Error message.
	 *
	 * @return string
	 */
	public function get_error_message(): string {
		return $this->message;
	}

	/**
	 * Error data.
	 *
	 * @return array
	 */
	public function get_error_data(): array {
		return $this->data;
	}
}

/**
 * Translate without a WordPress bootstrap.
 *
 * @param string $text   Text to return.
 * @param string $domain Unused text domain.
 * @return string Original text.
 */
function __( string $text, string $domain = '' ): string {
	unset( $domain );
	return $text;
}

/**
 * Stream wrapper whose writes always stop after the first byte.
 */
final class Free_Library_Short_Write_Wrapper {
	/**
	 * Files known to the wrapper, keyed by path.
	 *
	 * @var array<string,string>
	 */
	public static array $files = array();

	/**
	 * Context set by PHP.
	 *
	 * @var resource|null
	 */
	public $context;

	/**
	 * Current path.
	 *
	 * @var string
	 */
	private string $path = '';

	/**
	 * Bytes accepted so far.
	 *
	 * @var int
	 */
	private int $written = 0;

	/**
	 * Open one wrapper file.
	 *
	 * @param string $path        Wrapper path.
	 * @param string $mode        Open mode.
	 * @param int    $options     Stream options.
	 * @param string $opened_path Opened path.
	 * @return bool
	 */
	public function stream_open( $path, $mode, $options, &$opened_path ): bool {
		unset( $mode, $options );
		$this->path           = (string) $path;
		$opened_path          = $this->path;
		self::$files[ $this->path ] = self::$files[ $this->path ] ?? '';
		return true;
	}

	/**
	 * Accept one byte, then report no progress so the total stays short.
	 *
	 * @param string $data Requested bytes.
	 * @return int Bytes accepted.
	 */
	public function stream_write( string $data ): int {
		if ( 0 < $this->written || '' === $data ) {
			return 0;
		}
		$this->written            += 1;
		self::$files[ $this->path ] .= substr( $data, 0, 1 );
		return 1;
	}

	/**
	 * Current position.
	 *
	 * @return int
	 */
	public function stream_tell(): int {
		return $this->written;
	}

	/**
	 * Whether the stream is at its end.
	 *
	 * @return bool
	 */
	public function stream_eof(): bool {
		return true;
	}

	/**
	 * Minimal stat answer.
	 *
	 * @return array
	 */
	public function stream_stat(): array {
		return array();
	}

	/**
	 * Delete one wrapper file.
	 *
	 * @param string $path Wrapper path.
	 * @return bool
	 */
	public function unlink( $path ): bool {
		unset( self::$files[ (string) $path ] );
		return true;
	}
}

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-files.php';

$failures = array();
$check    = static function ( bool $passed, string $case ) use ( &$failures ): void {
	if ( ! $passed ) {
		$failures[] = $case;
	}
};

$directory = sys_get_temp_dir() . '/free-library-files-' . bin2hex( random_bytes( 6 ) );
if ( ! mkdir( $directory, 0700 ) ) {
	fwrite( STDERR, "FAIL: could not create the temporary directory\n" );
	exit( 1 );
}
$remove_tree = static function ( string $path ) use ( &$remove_tree ): void {
	if ( is_dir( $path ) && ! is_link( $path ) ) {
		foreach ( array_diff( scandir( $path ) ?: array(), array( '.', '..' ) ) as $entry ) {
			$remove_tree( $path . '/' . $entry );
		}
		rmdir( $path );
		return;
	}
	if ( file_exists( $path ) ) {
		unlink( $path );
	}
};

try {
	// A complete write of binary bytes succeeds and preserves the exact content.
	$path = $directory . '/complete.bin';
	$bytes = "a\x00b\xFFc";
	$check( true === Free_Library_Files::write_exact( $path, $bytes ), 'complete: returns true' );
	$check( $bytes === file_get_contents( $path ), 'complete: exact bytes' );

	// The locked variant is the same proof on a real file.
	$locked_path = $directory . '/locked.txt';
	$check( true === Free_Library_Files::write_exact( $locked_path, 'locked', true ), 'locked: returns true' );
	$check( 'locked' === file_get_contents( $locked_path ), 'locked: exact bytes' );

	// Zero bytes is a complete write, not a failure.
	$empty_path = $directory . '/empty.txt';
	$check( true === Free_Library_Files::write_exact( $empty_path, '' ), 'empty: returns true' );
	$check( 0 === filesize( $empty_path ), 'empty: file exists with zero bytes' );

	// A stream that stops after one byte is never reported as a complete write.
	// PHP 8.2 turns any short write into a false return, so this exercises the
	// failure path; the short-write error exists for runtimes that report the count.
	stream_wrapper_register( 'flshort', Free_Library_Short_Write_Wrapper::class );
	$short_path = 'flshort://short.txt';
	set_error_handler( static fn(): bool => true );
	$short = Free_Library_Files::write_exact( $short_path, 'abcdef' );
	restore_error_handler();
	$check( $short instanceof WP_Error, 'partial: returns an error' );
	$check( $short instanceof WP_Error && ! str_contains( $short->get_error_message(), 'flshort://' ), 'partial: message names no path' );
	if ( $short instanceof WP_Error && 'free_library_short_write' === $short->get_error_code() ) {
		$check( ! array_key_exists( $short_path, Free_Library_Short_Write_Wrapper::$files ), 'partial: short write removes the file' );
	}
	unlink( $short_path );
	stream_wrapper_unregister( 'flshort' );

	// A refused open is a plain write failure.
	$missing_path = $directory . '/missing/file.txt';
	set_error_handler( static fn(): bool => true );
	$failed = Free_Library_Files::write_exact( $missing_path, 'x' );
	restore_error_handler();
	$check( $failed instanceof WP_Error, 'failed: returns an error' );
	$check( $failed instanceof WP_Error && 'free_library_write_failed' === $failed->get_error_code(), 'failed: error code' );
	$check( $failed instanceof WP_Error && ! str_contains( $failed->get_error_message(), $directory ), 'failed: message names no path' );
} finally {
	$remove_tree( $directory );
}

if ( array() !== $failures ) {
	foreach ( $failures as $failure ) {
		fwrite( STDERR, "FAIL: {$failure}\n" );
	}
	exit( 1 );
}

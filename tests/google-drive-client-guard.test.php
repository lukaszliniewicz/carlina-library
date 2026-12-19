<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Descriptive contract fixture follows the repository test filename convention.
/**
 * A failed token refresh yields no SDK client. Every Drive operation that
 * constructs an SDK service must return a finite retryable error rather than
 * passing null into the client constructor (which throws TypeError, not Exception).
 *
 * @package FreeLibraryTests
 */

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/' );

/**
 * Minimal WordPress error value for this fixture.
 */
final class WP_Error {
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
	 * Error data.
	 *
	 * @var mixed
	 */
	private $data;

	/**
	 * Create one fixture error.
	 *
	 * @param string $code    Error code.
	 * @param string $message Error message.
	 * @param mixed  $data    Error data.
	 */
	public function __construct( $code = '', $message = '', $data = null ) {
		$this->code    = (string) $code;
		$this->message = (string) $message;
		$this->data    = $data;
	}

	/**
	 * Return the fixture error code.
	 *
	 * @return string Error code.
	 */
	public function get_error_code() {
		return $this->code;
	}

	/**
	 * Return the fixture error message.
	 *
	 * @return string Error message.
	 */
	public function get_error_message() {
		return $this->message;
	}

	/**
	 * Return the fixture error data.
	 *
	 * @return mixed Error data.
	 */
	public function get_error_data() {
		return $this->data;
	}
}

/**
 * Identify fixture error values.
 *
 * @param mixed $value Candidate value.
 * @return bool Whether the value is a WP_Error.
 */
function is_wp_error( $value ) {
	return $value instanceof WP_Error;
}

/**
 * Return the fixture translated message unchanged.
 *
 * @param string      $text   Message.
 * @param string|null $domain Text domain.
 * @return string Message.
 */
function __( $text, $domain = null ) {
	unset( $domain );
	return (string) $text;
}

/**
 * Return a controlled fixture option.
 *
 * @param string $name    Option name.
 * @param mixed  $default Default value.
 * @return mixed Option value.
 */
function get_option( $name, $default = false ) {
	return array_key_exists( $name, $GLOBALS['drive_guard_options'] ?? array() ) ? $GLOBALS['drive_guard_options'][ $name ] : $default;
}

/**
 * Update a controlled fixture option.
 *
 * @param string $name  Option name.
 * @param mixed  $value Option value.
 * @return bool Whether the option changed.
 */
function update_option( $name, $value ) {
	$GLOBALS['drive_guard_options'][ $name ] = $value;
	return true;
}

require_once dirname( __DIR__ ) . '/free-library/includes/class-free-library-google-drive-api.php';

/**
 * SDK service double rejecting a missing client with the real SDK constructor
 * behavior: TypeError rather than an Exception.
 */
final class Google_Service_Drive {
	/**
	 * Throw an Error from construction to prove callers catch Throwable.
	 *
	 * @var bool
	 */
	public static $throw_error = false;

	/**
	 * Require a non-null SDK client.
	 *
	 * @param mixed $client Current SDK client.
	 * @throws TypeError When the client is absent.
	 * @throws Error When the fixture selects an SDK Error.
	 */
	public function __construct( $client ) {
		if ( ! $client ) {
			throw new TypeError( 'Google Drive service requires a client.' );
		}
		if ( self::$throw_error ) {
			throw new Error( 'Synthetic SDK error.' );
		}
	}
}

/**
 * Expose controlled authorization and client state to the fixture.
 */
final class Google_Drive_Client_Guard_API extends Free_Library_Google_Drive_API {
	/**
	 * Controlled authorization state.
	 *
	 * @var bool
	 */
	public $authorized = true;

	/**
	 * Controlled client result.
	 *
	 * @var mixed
	 */
	public $client = null;

	/**
	 * Return the controlled authorization state.
	 *
	 * @return bool Whether authorized.
	 */
	public function is_authorized() {
		return $this->authorized;
	}

	/**
	 * Return the controlled client.
	 *
	 * @return mixed Client or null.
	 */
	public function get_client() {
		return $this->client;
	}

	/**
	 * Create a fixture instance without constructor work.
	 *
	 * @return self Fixture API.
	 */
	public static function fixture(): self {
		return ( new ReflectionClass( self::class ) )->newInstanceWithoutConstructor();
	}
}

$GLOBALS['drive_guard_failures'] = array();
$GLOBALS['drive_guard_options']  = array( 'free_library_subtitle_archive_folder_initializing' => 'archive-folder-1' );

/**
 * Assert one fixture expectation and record a stable failure label.
 *
 * @param bool   $condition Whether the expectation held.
 * @param string $label     Failure label.
 * @return void
 */
function drive_guard_check( bool $condition, string $label ): void {
	if ( ! $condition ) {
		$GLOBALS['drive_guard_failures'][] = $label;
	}
}

/**
 * Call one operation and classify its result.
 *
 * @param callable $operation Operation to invoke.
 * @return mixed Result or caught Throwable.
 */
function drive_guard_call( callable $operation ) {
	try {
		return $operation();
	} catch ( Throwable $error ) {
		return $error;
	}
}

$api = Google_Drive_Client_Guard_API::fixture();

$null_client_operations = array(
	'get_file_details'        => static fn() => $api->get_file_details( 'file-1' ),
	'download_file_content'   => static fn() => $api->download_file_content( 'file-1' ),
	'delete_file'             => static fn() => $api->delete_file( 'file-1' ),
	'upload_file'             => static fn() => $api->upload_file( '/tmp/synthetic.bin', 'synthetic.bin', 'application/octet-stream' ),
	'move_file'               => static fn() => $api->move_file( 'file-1', 'parent-1' ),
	'rename_folder'           => static fn() => $api->rename_folder( 'folder-1', 'New Name' ),
	'is_folder_private'       => static fn() => $api->is_folder_private( 'folder-1' ),
	'set_file_visibility'     => static fn() => $api->set_file_visibility( 'file-1', 'private' ),
	'get_resumable_upload_url' => static fn() => $api->get_resumable_upload_url( 'synthetic.pdf', 'application/pdf', 10, '' ),
);
foreach ( $null_client_operations as $label => $operation ) {
	$result = drive_guard_call( $operation );
	drive_guard_check(
		$result instanceof WP_Error && 'google_client_unavailable' === $result->get_error_code() && 503 === ( $result->get_error_data()['status'] ?? null ),
		$label . ' returns finite retryable google_client_unavailable on a null client'
	);
}

$finalize = new ReflectionMethod( Free_Library_Google_Drive_API::class, 'finalize_archive_folder' );
$result   = drive_guard_call(
	static function () use ( $finalize, $api ) {
		return $finalize->invoke( $api, 'archive-folder-1', 'subtitle' );
	}
);
drive_guard_check(
	$result instanceof WP_Error && 'google_client_unavailable' === $result->get_error_code() && 503 === ( $result->get_error_data()['status'] ?? null ),
	'finalize_archive_folder returns finite retryable google_client_unavailable on a null client'
);

// A Throwable from the SDK constructor must also become a finite provider
// failure rather than escaping as a fatal Error.
$api->client         = (object) array( 'stub' => true );
Google_Service_Drive::$throw_error = true;
$result              = drive_guard_call( static fn() => $api->delete_file( 'file-1' ) );
drive_guard_check( $result instanceof WP_Error && 'delete_failed' === $result->get_error_code(), 'SDK Throwable is caught and returned as finite delete_failed' );
Google_Service_Drive::$throw_error = false;

require_once dirname( __DIR__ ) . '/free-library/includes/class-free-library-youtube-api.php';

/**
 * SDK service double rejecting a missing client with the real SDK constructor
 * behavior: TypeError rather than an Exception.
 */
final class Google_Service_YouTube {
	/**
	 * Throw an Error from construction to prove callers catch Throwable.
	 *
	 * @var bool
	 */
	public static $throw_error = false;

	/**
	 * Require a non-null SDK client.
	 *
	 * @param mixed $client Current SDK client.
	 * @throws TypeError When the client is absent.
	 * @throws Error When the fixture selects an SDK Error.
	 */
	public function __construct( $client ) {
		if ( ! $client ) {
			throw new TypeError( 'Google YouTube service requires a client.' );
		}
		if ( self::$throw_error ) {
			throw new Error( 'Synthetic YouTube SDK error.' );
		}
	}
}

/**
 * Expose controlled authorization and client state to the YouTube fixture.
 */
final class YouTube_Client_Guard_API extends Free_Library_YouTube_API {
	/**
	 * Controlled authorization state.
	 *
	 * @var bool
	 */
	public $authorized = true;

	/**
	 * Controlled client result.
	 *
	 * @var mixed
	 */
	public $client = null;

	/**
	 * Return the controlled authorization state.
	 *
	 * @return bool Whether authorized.
	 */
	public function is_authorized() {
		return $this->authorized;
	}

	/**
	 * Return the controlled client.
	 *
	 * @return mixed Client or null.
	 */
	public function get_client() {
		return $this->client;
	}

	/**
	 * Create a fixture instance without constructor work.
	 *
	 * @return self Fixture API.
	 */
	public static function fixture(): self {
		return ( new ReflectionClass( self::class ) )->newInstanceWithoutConstructor();
	}
}

$youtube_api = YouTube_Client_Guard_API::fixture();

$youtube_null_client_operations = array(
	'delete_video'             => static fn() => $youtube_api->delete_video( 'video-1' ),
	'list_caption_tracks'      => static fn() => $youtube_api->list_caption_tracks( 'video-1' ),
	'upload_subtitle_track'    => static fn() => $youtube_api->upload_subtitle_track( 'video-1', '/tmp/synthetic.vtt', 'en', 'synthetic' ),
	'set_subtitle_track_draft' => static fn() => $youtube_api->set_subtitle_track_draft( 'caption-1', true ),
	'delete_subtitle_track'    => static fn() => $youtube_api->delete_subtitle_track_by_id( 'caption-1' ),
);
foreach ( $youtube_null_client_operations as $label => $operation ) {
	$result = drive_guard_call( $operation );
	drive_guard_check(
		$result instanceof WP_Error && 'google_client_unavailable' === $result->get_error_code() && 503 === ( $result->get_error_data()['status'] ?? null ),
		$label . ' returns finite retryable google_client_unavailable on a null client'
	);
}

$youtube_api->client                = (object) array( 'stub' => true );
Google_Service_YouTube::$throw_error = true;
$result                              = drive_guard_call( static fn() => $youtube_api->delete_video( 'video-1' ) );
drive_guard_check( $result instanceof WP_Error && 'delete_failed' === $result->get_error_code(), 'YouTube SDK Throwable is caught and returned as finite delete_failed' );
Google_Service_YouTube::$throw_error = false;

if ( array() !== $GLOBALS['drive_guard_failures'] ) {
	foreach ( $GLOBALS['drive_guard_failures'] as $failure ) {
		fwrite( STDERR, "FAIL: {$failure}\n" );
	}
	exit( 1 );
}

fwrite( STDOUT, "Google Drive null-client guards passed.\n" );

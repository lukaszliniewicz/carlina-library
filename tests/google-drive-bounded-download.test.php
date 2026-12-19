<?php
/**
 * Host-side fixture for bounded and unbounded Google Drive downloads.
 *
 * @package FreeLibrary
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'FREE_LIBRARY_PLUGIN_DIR', dirname( __DIR__ ) . '/free-library/' );

/**
 * Minimal WordPress error double for standalone download tests.
 */
class WP_Error {
	/**
	 * Holds the synthetic error code.
	 *
	 * @var string
	 */
	private $code;
	/**
	 * Holds the synthetic error message.
	 *
	 * @var string
	 */
	private $message;
	/**
	 * Holds the synthetic error data.
	 *
	 * @var mixed
	 */
	private $data;
	/**
	 * Stores the synthetic error fields.
	 *
	 * @param string $code Error code.
	 * @param string $message Error message.
	 * @param mixed  $data Error data.
	 */
	public function __construct( $code, $message = '', $data = array() ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
	}
	/**
	 * Returns the synthetic error code.
	 *
	 * @return string Error code.
	 */
	public function get_error_code() {
		return $this->code;
	}
	/**
	 * Returns the synthetic error message.
	 *
	 * @return string Error message.
	 */
	public function get_error_message() {
		return $this->message;
	}
	/**
	 * Returns the synthetic error data.
	 *
	 * @return mixed Error data.
	 */
	public function get_error_data() {
		return $this->data;
	}
}

/**
 * Reports whether a value is the fixture's WordPress error double.
 *
 * @param mixed $value Value to check.
 * @return bool Whether the value is a fixture error.
 */
function is_wp_error( $value ) {
	return $value instanceof WP_Error;
}

/**
 * Returns fixture messages without requiring a WordPress bootstrap.
 *
 * @param string $message The synthetic message to return.
 * @param string $domain The translation domain supplied by the caller.
 * @return string The unchanged synthetic message.
 */
function __( $message, $domain ) {
	unset( $domain );
	return $message;
}


/**
 * Models the bounded synthetic Drive response body.
 */
class Google_Drive_Bounded_Test_Body {
	/**
	 * Holds the synthetic provider payload.
	 *
	 * @var string
	 */
	public $contents;
	/**
	 * Tracks the byte offset consumed by provider reads.
	 *
	 * @var int
	 */
	public $offset = 0;
	/**
	 * Controls whether provider reads should return false.
	 *
	 * @var bool
	 */
	public $read_failure = false;
	/**
	 * Counts provider-body read attempts for fixture assertions.
	 *
	 * @var int
	 */
	public $read_count = 0;
	/**
	 * Controls whether provider reads throw a synthetic exception.
	 *
	 * @var bool
	 */
	public $throw_on_read = false;
	/**
	 * Controls whether provider reads return empty before EOF.
	 *
	 * @var bool
	 */
	public $empty_read_before_eof = false;
	/**
	 * Stores the synthetic provider payload.
	 *
	 * @param string $contents Synthetic response bytes.
	 */
	public function __construct( $contents ) {
		$this->contents = $contents;
	}
	/**
	 * Reports whether the synthetic provider body reached EOF.
	 *
	 * @return bool Whether all payload bytes have been consumed.
	 */
	public function eof() {
		return $this->offset >= strlen( $this->contents );
	}
	/**
	 * Returns the next synthetic provider chunk or configured failure.
	 *
	 * @param int $length Maximum number of payload bytes to return.
	 * @return string|false Provider bytes, or false when read failure is selected.
	 * @throws RuntimeException When the synthetic thrown-read mode is selected.
	 */
	public function read( $length ) {
		++$this->read_count;
		if ( $this->throw_on_read ) {
			throw new RuntimeException( 'synthetic drive read marker' );
		}
		if ( $this->read_failure ) {
			return false;
		}
		if ( $this->empty_read_before_eof ) {
			return '';
		}
		$chunk         = substr( $this->contents, $this->offset, (int) $length );
		$this->offset += strlen( $chunk );
		return $chunk;
	}
}


/**
 * Returns the synthetic body using the Google SDK response method name.
 */
class Google_Drive_Bounded_Test_Response {
	/**
	 * Holds the synthetic response body.
	 *
	 * @var Google_Drive_Bounded_Test_Body
	 */
	private $body;
	/**
	 * Holds the synthetic HTTP status code.
	 *
	 * @var int
	 */
	private $status_code;
	/**
	 * Stores the synthetic response body.
	 *
	 * @param Google_Drive_Bounded_Test_Body $body Synthetic response body.
	 * @param int                            $status_code Synthetic HTTP status.
	 */
	public function __construct( $body, $status_code = 200 ) {
		$this->body        = $body;
		$this->status_code = $status_code;
	}
	/**
	 * Returns the synthetic response body.
	 *
	 * @return Google_Drive_Bounded_Test_Body Synthetic response body.
	 */
	public function getBody() {
		return $this->body;
	}
	/**
	 * Returns the synthetic HTTP status code.
	 *
	 * @return int HTTP status code.
	 */
	public function getStatusCode() {
		return $this->status_code;
	}
}

/**
 * Records bounded streaming HTTP requests and returns the synthetic response.
 */
class Google_Drive_Bounded_Test_HTTP_Client {
	/**
	 * Records the bounded HTTP requests made by the fixture.
	 *
	 * @var array<int,array{method:string,url:string,options:array}>
	 */
	public static $requests = array();

	/**
	 * Returns the configured synthetic Drive response.
	 *
	 * @param string $method HTTP method.
	 * @param string $url Requested URL.
	 * @param array  $options HTTP request options.
	 * @return Google_Drive_Bounded_Test_Response Synthetic response.
	 */
	public function request( $method, $url, $options ) {
		self::$requests[] = array(
			'method'  => $method,
			'url'     => $url,
			'options' => $options,
		);
		return new Google_Drive_Bounded_Test_Response( Google_Service_Drive::$body );
	}
}

/**
 * Exposes the Google client authorization method used by bounded downloads.
 */
class Google_Drive_Bounded_Test_Client {
	/**
	 * Counts authorization calls in the current fixture case.
	 *
	 * @var int
	 */
	public static $authorize_calls = 0;
	/**
	 * Holds the value returned by authorize().
	 *
	 * @var mixed
	 */
	private $authorize_result;

	/**
	 * Stores the configured authorization result.
	 *
	 * @param mixed $authorize_result Synthetic HTTP client or invalid result.
	 */
	public function __construct( $authorize_result ) {
		$this->authorize_result = $authorize_result;
	}

	/**
	 * Returns the configured authorized HTTP client.
	 *
	 * @return mixed Configured authorization result.
	 */
	public function authorize() {
		++self::$authorize_calls;
		return $this->authorize_result;
	}
}

/**
 * Supplies the response endpoint expected by the Google Drive API double.
 */
class Google_Drive_Bounded_Test_Files {
	/**
	 * Returns a synthetic Drive file response.
	 *
	 * @param string $file_id Synthetic Drive file ID.
	 * @param array  $options Provider request options.
	 * @return Google_Drive_Bounded_Test_Response Synthetic response.
	 */
	public function get( $file_id, $options ) {
		unset( $file_id, $options );
		return new Google_Drive_Bounded_Test_Response( Google_Service_Drive::$body );
	}
}


/**
 * Provides the minimal service surface consumed by the API fixture.
 */
class Google_Service_Drive {
	/**
	 * Holds the synthetic body used by file requests.
	 *
	 * @var Google_Drive_Bounded_Test_Body
	 */
	public static $body;
	/**
	 * Counts service constructions for bounded fallback assertions.
	 *
	 * @var int
	 */
	public static $service_count = 0;
	/**
	 * Holds the synthetic Drive files endpoint.
	 *
	 * @var Google_Drive_Bounded_Test_Files
	 */
	public $files;
	/**
	 * Initializes the synthetic Drive endpoint.
	 *
	 * @param object $client Synthetic authorized client.
	 */
	public function __construct( $client ) {
		unset( $client );
		++self::$service_count;
		$this->files = new Google_Drive_Bounded_Test_Files();
	}
}

require_once dirname( __DIR__ ) . '/free-library/includes/class-free-library-google-drive-api.php';


/**
 * Supplies configured authorization and client state to host-side API tests.
 */
class Google_Drive_Bounded_Test_API extends Free_Library_Google_Drive_API {
	/**
	 * Controls whether API authorization is allowed.
	 *
	 * @var bool
	 */
	public $authorized = true;
	/**
	 * Controls whether the fake client accessor returns null.
	 *
	 * @var bool
	 */
	public $return_null_client = false;
	/**
	 * Controls whether the fake client lacks authorize().
	 *
	 * @var bool
	 */
	public $return_client_without_authorize = false;
	/**
	 * Controls whether authorize() returns an overridden value.
	 *
	 * @var bool
	 */
	public $override_authorize_result = false;
	/**
	 * Stores the configured invalid authorize() result.
	 *
	 * @var mixed
	 */
	public $authorize_result_override;
	/**
	 * Supplies the configured body to the synthetic Google service.
	 *
	 * @param Google_Drive_Bounded_Test_Body $body Synthetic response body.
	 */
	public function __construct( $body ) {
		Google_Service_Drive::$body                        = $body;
		Google_Service_Drive::$service_count               = 0;
		Google_Drive_Bounded_Test_HTTP_Client::$requests   = array();
		Google_Drive_Bounded_Test_Client::$authorize_calls = 0;
	}
	/**
	 * Returns the configured authorization result.
	 *
	 * @return bool Whether the fixture API is authorized.
	 */
	public function is_authorized() {
		return $this->authorized;
	}
	/**
	 * Returns the synthetic client used by the host fixture.
	 *
	 * @return object|null The configured fake client, or null when requested.
	 */
	public function get_client() {
		if ( $this->return_null_client ) {
			return null;
		}
		if ( $this->return_client_without_authorize ) {
			return (object) array( 'bounded_test' => true );
		}
		$authorize_result = $this->override_authorize_result ? $this->authorize_result_override : new Google_Drive_Bounded_Test_HTTP_Client();
		return new Google_Drive_Bounded_Test_Client( $authorize_result );
	}
}


/**
 * Rejects writes by acknowledging zero destination bytes.
 */
class Google_Drive_Bounded_Short_Stream {
	/**
	 * Holds the stream context supplied by PHP.
	 *
	 * @var resource|null
	 */
	public $context;
	/**
	 * Records whether PHP closed the synthetic destination stream.
	 *
	 * @var bool
	 */
	public static $closed = false;
	/**
	 * Opens the synthetic destination stream.
	 *
	 * @param string $path Stream path supplied by PHP.
	 * @param string $mode Open mode supplied by PHP.
	 * @param int    $options Stream open flags supplied by PHP.
	 * @param string $opened_path Resolved path output supplied by PHP.
	 * @return bool Whether the synthetic stream opened.
	 */
	public function stream_open( $path, $mode, $options, &$opened_path ) {
		unset( $path, $mode, $options, $opened_path );
		self::$closed = false;
		return true;
	}
	/**
	 * Acknowledges no destination bytes.
	 *
	 * @param string $data Bytes offered by PHP.
	 * @return int Number of bytes acknowledged for this call.
	 */
	public function stream_write( $data ) {
		unset( $data );
		return 0;
	}
	/** Records closure of the synthetic destination stream. */
	public function stream_close() {
		self::$closed = true;
	}
}


/**
 * Acknowledges a short prefix and then rejects remaining destination bytes.
 */
class Google_Drive_Unbounded_Partial_Stream {
	/**
	 * Holds the stream context supplied by PHP.
	 *
	 * @var resource|null
	 */
	public $context;
	/**
	 * Records whether PHP closed the synthetic destination stream.
	 *
	 * @var bool
	 */
	public static $closed = false;
	/**
	 * Counts writes attempted by PHP.
	 *
	 * @var int
	 */
	public static $write_calls = 0;
	/**
	 * Counts bytes acknowledged by the wrapper.
	 *
	 * @var int
	 */
	public static $acknowledged_bytes = 0;

	/**
	 * Opens the synthetic destination and resets its observations.
	 *
	 * @param string $path Stream path supplied by PHP.
	 * @param string $mode Open mode supplied by PHP.
	 * @param int    $options Stream open flags supplied by PHP.
	 * @param string $opened_path Resolved path output supplied by PHP.
	 * @return bool Whether the synthetic destination opened.
	 */
	public function stream_open( $path, $mode, $options, &$opened_path ) {
		unset( $path, $mode, $options, $opened_path );
		self::$closed             = false;
		self::$write_calls        = 0;
		self::$acknowledged_bytes = 0;
		return true;
	}

	/**
	 * Acknowledges a prefix once, then reports that no more bytes were written.
	 *
	 * @param string $data Bytes offered by PHP.
	 * @return int Number of bytes acknowledged for this call.
	 */
	public function stream_write( $data ) {
		++self::$write_calls;
		if ( 1 === self::$write_calls ) {
			$accepted                  = min( 2, strlen( $data ) );
			self::$acknowledged_bytes += $accepted;
			return $accepted;
		}
		return 0;
	}

	/** Records closure of the synthetic destination. */
	public function stream_close() {
		self::$closed = true;
	}
}


/**
 * Acknowledges writes and rejects the destination flush.
 */
class Google_Drive_Unbounded_Flush_Failure_Stream {
	/**
	 * Holds the stream context supplied by PHP.
	 *
	 * @var resource|null
	 */
	public $context;
	/**
	 * Records whether PHP closed the synthetic destination stream.
	 *
	 * @var bool
	 */
	public static $closed = false;

	/**
	 * Opens the synthetic destination and resets its close observation.
	 *
	 * @param string $path Stream path supplied by PHP.
	 * @param string $mode Open mode supplied by PHP.
	 * @param int    $options Stream open flags supplied by PHP.
	 * @param string $opened_path Resolved path output supplied by PHP.
	 * @return bool Whether the synthetic destination opened.
	 */
	public function stream_open( $path, $mode, $options, &$opened_path ) {
		unset( $path, $mode, $options, $opened_path );
		self::$closed = false;
		return true;
	}

	/**
	 * Acknowledges every byte offered by PHP.
	 *
	 * @param string $data Bytes offered by PHP.
	 * @return int Number of bytes acknowledged for this call.
	 */
	public function stream_write( $data ) {
		return strlen( $data );
	}

	/** Reports a synthetic destination flush failure. */
	public function stream_flush() {
		return false;
	}

	/** Records closure of the synthetic destination. */
	public function stream_close() {
		self::$closed = true;
	}
}

/**
 * Stops the standalone fixture after a failed assertion.
 *
 * @param bool   $condition Assertion result.
 * @param string $message Failure detail.
 * @return void
 */
function google_drive_bounded_assert( $condition, $message ) {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

/**
 * Returns the error code for a fixture result.
 *
 * @param mixed $result Fixture result.
 * @return string Error code, or an empty string for success.
 */
function google_drive_bounded_error_code( $result ) {
	return is_wp_error( $result ) ? $result->get_error_code() : '';
}

/**
 * Asserts one direct, true-streaming Drive media request was made.
 *
 * @param string $expected_url Expected synthetic Drive media URL.
 * @return void
 */
function google_drive_bounded_assert_stream_request( $expected_url ) {
	$requests = Google_Drive_Bounded_Test_HTTP_Client::$requests;
	google_drive_bounded_assert( 1 === count( $requests ), 'A bounded download must issue exactly one HTTP request.' );
	$request = $requests[0];
	google_drive_bounded_assert( 'GET' === $request['method'], 'A bounded Drive media request must use GET.' );
	google_drive_bounded_assert( $expected_url === $request['url'], 'A bounded Drive media request must use the expected media URL.' );
	google_drive_bounded_assert( true === $request['options']['stream'], 'A bounded Drive request must enable response streaming.' );
	google_drive_bounded_assert( false === $request['options']['allow_redirects'], 'A bounded Drive request must disable redirects.' );
	google_drive_bounded_assert( 0 === Google_Service_Drive::$service_count, 'A bounded download must not use the buffered Drive service fallback.' );
}

/**
 * Asserts bounded authorization failure before destination or body access.
 *
 * @param mixed  $result API result.
 * @param object $body Synthetic provider body.
 * @param string $destination_path Allocated path that must remain absent.
 * @param int    $expected_authorize_calls Expected authorization call count.
 * @param string $message Failure detail for the assertion.
 * @return void
 */
function google_drive_bounded_assert_unavailable_before_open( $result, $body, $destination_path, $expected_authorize_calls, $message ) {
	$error_data = is_wp_error( $result ) ? $result->get_error_data() : null;
	google_drive_bounded_assert( 'gdrive_bounded_download_unavailable' === google_drive_bounded_error_code( $result ), $message );
	google_drive_bounded_assert( is_array( $error_data ) && isset( $error_data['status'] ) && 502 === $error_data['status'], 'An unavailable bounded client must carry status 502.' );
	google_drive_bounded_assert( ! file_exists( $destination_path ), 'An unavailable bounded client must fail before destination creation.' );
	google_drive_bounded_assert( 0 === $body->read_count && 0 === count( Google_Drive_Bounded_Test_HTTP_Client::$requests ), 'An unavailable bounded client must not read the provider body or issue HTTP.' );
	google_drive_bounded_assert( 0 === Google_Service_Drive::$service_count, 'An unavailable bounded client must not fall back to the buffered Drive service.' );
	google_drive_bounded_assert( $expected_authorize_calls === Google_Drive_Bounded_Test_Client::$authorize_calls, 'The bounded client must make only the expected authorization calls.' );
}

/**
 * Allocates and tracks a temporary path owned by this fixture.
 *
 * @param string $prefix Prefix for the temporary filename.
 * @return string Allocated temporary path.
 */
function google_drive_bounded_temp_path( $prefix ) {
	global $google_drive_bounded_temporary_paths;
	$path = tempnam( sys_get_temp_dir(), $prefix );
	google_drive_bounded_assert( false !== $path, 'The fixture must allocate a temporary path.' );
	$google_drive_bounded_temporary_paths[] = $path;
	return $path;
}

/**
 * Checks whether the selected synthetic destination still has an open stream.
 *
 * @param string $selected_path Temporary path allocated by this fixture.
 * @return bool Whether an open stream still names the selected path.
 */
function google_drive_bounded_path_is_open( $selected_path ) {
	foreach ( get_resources( 'stream' ) as $stream ) {
		$metadata = stream_get_meta_data( $stream );
		if ( isset( $metadata['uri'] ) && $selected_path === $metadata['uri'] ) {
			return true;
		}
	}
	return false;
}

$google_drive_bounded_temporary_paths = array();
register_shutdown_function(
	function () use ( &$google_drive_bounded_temporary_paths ) {
		foreach ( $google_drive_bounded_temporary_paths as $temporary_path ) {
			if ( is_dir( $temporary_path ) ) {
				rmdir( $temporary_path );
			} elseif ( is_file( $temporary_path ) ) {
				unlink( $temporary_path );
			}
		}
	}
);

$factory_api = Free_Library_Google_Drive_API::instance();
google_drive_bounded_assert( Free_Library_Google_Drive_API::class === get_class( $factory_api ), 'The lazy factory must return the actual base API without OAuth or provider initialization.' );
google_drive_bounded_assert( Free_Library_Google_Drive_API::instance() === $factory_api, 'Repeated factory calls must return the same cached API object.' );

$body             = new Google_Drive_Bounded_Test_Body( '123456' );
$api              = new Google_Drive_Bounded_Test_API( $body );
$destination_path = tempnam( sys_get_temp_dir(), 'gdrive-bounded-success-' );
$result           = $api->download_file_to_path_bounded( 'drive-1', $destination_path, 10 );
google_drive_bounded_assert( 6 === $result && 6 === filesize( $destination_path ), 'A bounded download must return and write its exact byte count.' );
google_drive_bounded_assert( ! google_drive_bounded_path_is_open( $destination_path ), 'A successful bounded download must close its destination before returning the count.' );
google_drive_bounded_assert_stream_request( 'https://www.googleapis.com/drive/v3/files/drive-1?alt=media' );
@unlink( $destination_path );

$body             = new Google_Drive_Bounded_Test_Body( '1234567890X' );
$api              = new Google_Drive_Bounded_Test_API( $body );
$destination_path = tempnam( sys_get_temp_dir(), 'gdrive-bounded-limit-' );
$result           = $api->download_file_to_path_bounded( 'drive-1', $destination_path, 10 );
google_drive_bounded_assert( 'gdrive_bounded_download_limit' === google_drive_bounded_error_code( $result ) && 0 === filesize( $destination_path ), 'An over-limit chunk must not be written beyond the positive ceiling.' );
google_drive_bounded_assert( false === strpos( $result->get_error_message(), $destination_path ), 'Bounded download errors must not expose destination paths.' );
google_drive_bounded_assert( 413 === $result->get_error_data()['status'], 'An over-limit bounded response must report status 413.' );
google_drive_bounded_assert_stream_request( 'https://www.googleapis.com/drive/v3/files/drive-1?alt=media' );
@unlink( $destination_path );

$body               = new Google_Drive_Bounded_Test_Body( 'read failure' );
$body->read_failure = true;
$api                = new Google_Drive_Bounded_Test_API( $body );
$destination_path   = tempnam( sys_get_temp_dir(), 'gdrive-bounded-read-' );
$result             = $api->download_file_to_path_bounded( 'drive-1', $destination_path, 50 );
google_drive_bounded_assert( 'gdrive_bounded_download_read_failed' === google_drive_bounded_error_code( $result ), 'A provider read failure must return a finite bounded-download error.' );
google_drive_bounded_assert( 1 === $body->read_count, 'A false bounded provider read must not be retried.' );
google_drive_bounded_assert( ! google_drive_bounded_path_is_open( $destination_path ) && file_exists( $destination_path ), 'A false bounded provider read must close and retain its partial destination.' );
google_drive_bounded_assert( false === strpos( $result->get_error_message(), $destination_path ), 'A bounded read failure must not expose the destination path.' );
google_drive_bounded_assert_stream_request( 'https://www.googleapis.com/drive/v3/files/drive-1?alt=media' );
@unlink( $destination_path );

$body                = new Google_Drive_Bounded_Test_Body( 'synthetic bounded read exception' );
$body->throw_on_read = true;
$api                 = new Google_Drive_Bounded_Test_API( $body );
$destination_path    = google_drive_bounded_temp_path( 'gdrive-bounded-thrown-read-' );
$result              = $api->download_file_to_path_bounded( 'drive-1', $destination_path, 50 );
google_drive_bounded_assert( 'gdrive_bounded_download_read_failed' === google_drive_bounded_error_code( $result ), 'A thrown bounded provider read must return a finite read error.' );
google_drive_bounded_assert( false === strpos( $result->get_error_message(), 'synthetic drive read marker' ) && false === strpos( $result->get_error_message(), $destination_path ), 'A thrown bounded read must keep exception markers and destination paths private.' );
google_drive_bounded_assert( 1 === $body->read_count && ! google_drive_bounded_path_is_open( $destination_path ) && file_exists( $destination_path ), 'A thrown bounded provider read must stop, close and retain the partial destination.' );
google_drive_bounded_assert_stream_request( 'https://www.googleapis.com/drive/v3/files/drive-1?alt=media' );

$body                        = new Google_Drive_Bounded_Test_Body( 'synthetic bounded empty read' );
$body->empty_read_before_eof = true;
$api                         = new Google_Drive_Bounded_Test_API( $body );
$destination_path            = google_drive_bounded_temp_path( 'gdrive-bounded-empty-read-' );
$result                      = $api->download_file_to_path_bounded( 'drive-1', $destination_path, 50 );
google_drive_bounded_assert( 'gdrive_bounded_download_read_failed' === google_drive_bounded_error_code( $result ), 'An empty bounded provider read before EOF must fail.' );
google_drive_bounded_assert( 1 === $body->read_count && ! google_drive_bounded_path_is_open( $destination_path ) && file_exists( $destination_path ), 'An empty bounded read before EOF must not loop and must close and retain the partial destination.' );
google_drive_bounded_assert( false === strpos( $result->get_error_message(), $destination_path ) && false === strpos( $result->get_error_message(), 'synthetic bounded empty read' ), 'An empty bounded read error must remain generic and path-free.' );
google_drive_bounded_assert_stream_request( 'https://www.googleapis.com/drive/v3/files/drive-1?alt=media' );

stream_wrapper_register( 'gdrive-short', 'Google_Drive_Bounded_Short_Stream' );
$body   = new Google_Drive_Bounded_Test_Body( 'short write' );
$api    = new Google_Drive_Bounded_Test_API( $body );
$result = $api->download_file_to_path_bounded( 'drive-1', 'gdrive-short://destination', 50 );
google_drive_bounded_assert( 'gdrive_bounded_download_write_failed' === google_drive_bounded_error_code( $result ) && Google_Drive_Bounded_Short_Stream::$closed, 'A short destination write must fail and close the destination handle.' );
google_drive_bounded_assert_stream_request( 'https://www.googleapis.com/drive/v3/files/drive-1?alt=media' );

google_drive_bounded_assert( true === stream_wrapper_register( 'gdrive-flush-failure', 'Google_Drive_Unbounded_Flush_Failure_Stream' ), 'The fixture must register its flush-failure stream.' );
$body   = new Google_Drive_Bounded_Test_Body( 'synthetic bounded flush-failure payload' );
$api    = new Google_Drive_Bounded_Test_API( $body );
$result = $api->download_file_to_path_bounded( 'drive-1', 'gdrive-flush-failure://bounded-flush-failure', 50 );
google_drive_bounded_assert( 'gdrive_bounded_download_write_failed' === google_drive_bounded_error_code( $result ) && is_wp_error( $result ), 'A failed bounded destination flush must return a write error rather than a byte count.' );
google_drive_bounded_assert( 502 === $result->get_error_data()['status'] && Google_Drive_Unbounded_Flush_Failure_Stream::$closed, 'A bounded flush failure must report status 502 and close the destination.' );
google_drive_bounded_assert_stream_request( 'https://www.googleapis.com/drive/v3/files/drive-1?alt=media' );

$body          = new Google_Drive_Bounded_Test_Body( 'bytes' );
$api           = new Google_Drive_Bounded_Test_API( $body );
$invalid_limit = $api->download_file_to_path_bounded( 'drive-1', 'gdrive-short://invalid-limit', 0 );
google_drive_bounded_assert( 'gdrive_bounded_download_invalid_limit' === google_drive_bounded_error_code( $invalid_limit ), 'A non-positive bounded limit must be rejected before provider access.' );
$invalid_limit_data = $invalid_limit->get_error_data();
google_drive_bounded_assert( is_array( $invalid_limit_data ) && 400 === $invalid_limit_data['status'] && 0 === $body->read_count && 0 === count( Google_Drive_Bounded_Test_HTTP_Client::$requests ) && 0 === Google_Service_Drive::$service_count, 'An invalid limit must be rejected without a streaming request or buffered fallback.' );
$api->authorized  = false;
$destination_path = google_drive_bounded_temp_path( 'gdrive-bounded-unauthorized-' );
unlink( $destination_path );
$unauthorized = $api->download_file_to_path_bounded( 'drive-1', $destination_path, 10 );
google_drive_bounded_assert( 'not_authorized' === google_drive_bounded_error_code( $unauthorized ), 'An unauthorized bounded download must fail closed.' );
google_drive_bounded_assert( ! file_exists( $destination_path ) && 0 === $body->read_count && 0 === count( Google_Drive_Bounded_Test_HTTP_Client::$requests ) && 0 === Google_Drive_Bounded_Test_Client::$authorize_calls && 0 === Google_Service_Drive::$service_count, 'An unauthorized bounded download must fail before destination creation or provider access.' );

$body                    = new Google_Drive_Bounded_Test_Body( 'synthetic bounded null-client body' );
$api                     = new Google_Drive_Bounded_Test_API( $body );
$api->return_null_client = true;
$destination_path        = google_drive_bounded_temp_path( 'gdrive-bounded-null-client-' );
unlink( $destination_path );
$result = $api->download_file_to_path_bounded( 'drive-1', $destination_path, 50 );
google_drive_bounded_assert_unavailable_before_open( $result, $body, $destination_path, 0, 'A null bounded client must be unavailable before destination access.' );

$body                                 = new Google_Drive_Bounded_Test_Body( 'synthetic bounded no-authorize body' );
$api                                  = new Google_Drive_Bounded_Test_API( $body );
$api->return_client_without_authorize = true;
$destination_path                     = google_drive_bounded_temp_path( 'gdrive-bounded-no-authorize-' );
unlink( $destination_path );
$result = $api->download_file_to_path_bounded( 'drive-1', $destination_path, 50 );
google_drive_bounded_assert_unavailable_before_open( $result, $body, $destination_path, 0, 'A bounded client without authorize() must be unavailable before destination access.' );

$body                           = new Google_Drive_Bounded_Test_Body( 'synthetic bounded invalid-authorize body' );
$api                            = new Google_Drive_Bounded_Test_API( $body );
$api->override_authorize_result = true;
$api->authorize_result_override = false;
$destination_path               = google_drive_bounded_temp_path( 'gdrive-bounded-invalid-authorize-' );
unlink( $destination_path );
$result = $api->download_file_to_path_bounded( 'drive-1', $destination_path, 50 );
google_drive_bounded_assert_unavailable_before_open( $result, $body, $destination_path, 1, 'An invalid bounded authorize() result must be unavailable before destination access.' );

$body                           = new Google_Drive_Bounded_Test_Body( 'synthetic bounded scalar-authorize body' );
$api                            = new Google_Drive_Bounded_Test_API( $body );
$api->override_authorize_result = true;
$api->authorize_result_override = true;
$destination_path               = google_drive_bounded_temp_path( 'gdrive-bounded-scalar-authorize-' );
unlink( $destination_path );
$result = $api->download_file_to_path_bounded( 'drive-1', $destination_path, 50 );
google_drive_bounded_assert_unavailable_before_open( $result, $body, $destination_path, 1, 'A truthy scalar bounded authorize() result must be unavailable before destination access.' );

$payload          = "synthetic Drive payload\n";
$body             = new Google_Drive_Bounded_Test_Body( $payload );
$api              = new Google_Drive_Bounded_Test_API( $body );
$destination_path = google_drive_bounded_temp_path( 'gdrive-unbounded-success-' );
$result           = $api->download_file_to_path( 'drive-1', $destination_path );
google_drive_bounded_assert( true === $result, 'A complete unbounded download must return exact boolean true.' );
google_drive_bounded_assert( $payload === file_get_contents( $destination_path ), 'A complete unbounded download must preserve the exact payload bytes.' );
google_drive_bounded_assert( ! google_drive_bounded_path_is_open( $destination_path ), 'A successful unbounded download must close its selected destination.' );

$body             = new Google_Drive_Bounded_Test_Body( '' );
$api              = new Google_Drive_Bounded_Test_API( $body );
$destination_path = google_drive_bounded_temp_path( 'gdrive-unbounded-empty-' );
$result           = $api->download_file_to_path( 'drive-1', $destination_path );
google_drive_bounded_assert( true === $result && 0 === filesize( $destination_path ), 'A zero-byte unbounded download must return true and create an empty file.' );
google_drive_bounded_assert( ! google_drive_bounded_path_is_open( $destination_path ), 'A zero-byte unbounded download must close its selected destination.' );

$body             = new Google_Drive_Bounded_Test_Body( 'no body reads on open failure' );
$api              = new Google_Drive_Bounded_Test_API( $body );
$destination_path = google_drive_bounded_temp_path( 'gdrive-unbounded-open-failure-' );
unlink( $destination_path );
google_drive_bounded_assert( true === mkdir( $destination_path ), 'The fixture must create its synthetic output directory.' );
$result = $api->download_file_to_path( 'drive-1', $destination_path );
google_drive_bounded_assert( 'file_error' === google_drive_bounded_error_code( $result ), 'An output-directory open failure must return file_error.' );
google_drive_bounded_assert( false === strpos( $result->get_error_message(), $destination_path ), 'An output-directory failure must not expose its path.' );
google_drive_bounded_assert( 0 === $body->read_count, 'An output-directory open failure must not read the provider body.' );

$body               = new Google_Drive_Bounded_Test_Body( 'synthetic provider read failure' );
$body->read_failure = true;
$api                = new Google_Drive_Bounded_Test_API( $body );
$destination_path   = google_drive_bounded_temp_path( 'gdrive-unbounded-read-failure-' );
$result             = $api->download_file_to_path( 'drive-1', $destination_path );
google_drive_bounded_assert( 'download_failed' === google_drive_bounded_error_code( $result ), 'A false provider read must return a finite unbounded-download error.' );
google_drive_bounded_assert( 1 === $body->read_count, 'A false provider read must not be retried.' );
google_drive_bounded_assert( ! google_drive_bounded_path_is_open( $destination_path ) && file_exists( $destination_path ), 'A false provider read must close and retain its selected temporary file.' );

$body                = new Google_Drive_Bounded_Test_Body( 'synthetic provider read exception' );
$body->throw_on_read = true;
$api                 = new Google_Drive_Bounded_Test_API( $body );
$destination_path    = google_drive_bounded_temp_path( 'gdrive-unbounded-thrown-read-' );
$result              = $api->download_file_to_path( 'drive-1', $destination_path );
google_drive_bounded_assert( 'download_failed' === google_drive_bounded_error_code( $result ), 'A thrown provider read must return download_failed.' );
google_drive_bounded_assert( false === strpos( $result->get_error_message(), 'synthetic drive read marker' ), 'A thrown provider-read marker must not appear in the public error.' );
google_drive_bounded_assert( false === strpos( $result->get_error_message(), $destination_path ), 'A thrown provider-read error must not expose the destination path.' );
google_drive_bounded_assert( ! google_drive_bounded_path_is_open( $destination_path ) && file_exists( $destination_path ), 'A thrown provider read must close and retain its selected temporary file.' );

$body                        = new Google_Drive_Bounded_Test_Body( 'synthetic empty read' );
$body->empty_read_before_eof = true;
$api                         = new Google_Drive_Bounded_Test_API( $body );
$destination_path            = google_drive_bounded_temp_path( 'gdrive-unbounded-empty-read-' );
$result                      = $api->download_file_to_path( 'drive-1', $destination_path );
google_drive_bounded_assert( 'download_failed' === google_drive_bounded_error_code( $result ), 'An empty provider read before EOF must return download_failed.' );
google_drive_bounded_assert( 1 === $body->read_count, 'An empty provider read before EOF must not loop.' );
google_drive_bounded_assert( ! google_drive_bounded_path_is_open( $destination_path ) && file_exists( $destination_path ), 'An empty provider read before EOF must close and retain its selected temporary file.' );

$body   = new Google_Drive_Bounded_Test_Body( 'synthetic zero-write payload' );
$api    = new Google_Drive_Bounded_Test_API( $body );
$result = $api->download_file_to_path( 'drive-1', 'gdrive-short://unbounded-zero-write' );
google_drive_bounded_assert( 'download_failed' === google_drive_bounded_error_code( $result ) && Google_Drive_Bounded_Short_Stream::$closed, 'A zero-byte destination write must fail and close the destination.' );

google_drive_bounded_assert( true === stream_wrapper_register( 'gdrive-partial', 'Google_Drive_Unbounded_Partial_Stream' ), 'The fixture must register its partial-write stream.' );
$body   = new Google_Drive_Bounded_Test_Body( 'synthetic partial-write payload' );
$api    = new Google_Drive_Bounded_Test_API( $body );
$result = $api->download_file_to_path( 'drive-1', 'gdrive-partial://unbounded-partial-write' );
google_drive_bounded_assert( 'download_failed' === google_drive_bounded_error_code( $result ), 'A partial destination write followed by zero must fail.' );
google_drive_bounded_assert( 2 === Google_Drive_Unbounded_Partial_Stream::$acknowledged_bytes && Google_Drive_Unbounded_Partial_Stream::$write_calls >= 2, 'The partial-write stream must acknowledge a prefix and then return zero.' );
google_drive_bounded_assert( Google_Drive_Unbounded_Partial_Stream::$closed, 'A partial destination write must close the destination.' );

$body   = new Google_Drive_Bounded_Test_Body( 'synthetic flush-failure payload' );
$api    = new Google_Drive_Bounded_Test_API( $body );
$result = $api->download_file_to_path( 'drive-1', 'gdrive-flush-failure://unbounded-flush-failure' );
google_drive_bounded_assert( 'download_failed' === google_drive_bounded_error_code( $result ), 'A failed destination flush must return download_failed.' );
google_drive_bounded_assert( Google_Drive_Unbounded_Flush_Failure_Stream::$closed, 'A failed destination flush must still close the destination.' );

$body             = new Google_Drive_Bounded_Test_Body( 'synthetic unauthorized body' );
$api              = new Google_Drive_Bounded_Test_API( $body );
$api->authorized  = false;
$destination_path = google_drive_bounded_temp_path( 'gdrive-unbounded-unauthorized-' );
unlink( $destination_path );
$result = $api->download_file_to_path( 'drive-1', $destination_path );
google_drive_bounded_assert( 'not_authorized' === google_drive_bounded_error_code( $result ), 'An unauthorized unbounded download must return not_authorized.' );
google_drive_bounded_assert( ! file_exists( $destination_path ) && 0 === $body->read_count, 'An unauthorized unbounded download must not open its destination or read the provider body.' );

$body                    = new Google_Drive_Bounded_Test_Body( 'synthetic null-client body' );
$api                     = new Google_Drive_Bounded_Test_API( $body );
$api->return_null_client = true;
$destination_path        = google_drive_bounded_temp_path( 'gdrive-unbounded-null-client-' );
unlink( $destination_path );
$result = $api->download_file_to_path( 'drive-1', $destination_path );
google_drive_bounded_assert( 'download_failed' === google_drive_bounded_error_code( $result ), 'A null Drive client must return download_failed.' );
google_drive_bounded_assert( ! file_exists( $destination_path ) && 0 === $body->read_count, 'A null Drive client must fail before opening the destination or reading the provider body.' );

$body   = new Google_Drive_Bounded_Test_Body( 'synthetic invalid-path body' );
$api    = new Google_Drive_Bounded_Test_API( $body );
$result = $api->download_file_to_path( 'drive-1', '' );
google_drive_bounded_assert( 'file_error' === google_drive_bounded_error_code( $result ) && 0 === $body->read_count, 'An empty destination path must return file_error before reading the provider body.' );

echo "Google Drive bounded-download tests passed.\n";

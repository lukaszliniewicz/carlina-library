<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Descriptive contract fixture follows the repository test filename convention.
/**
 * The Google SDK's default Guzzle client leaves connect_timeout and timeout at
 * zero (unbounded). Building the client must install a bounded Guzzle client
 * while preserving the SDK's base_uri and http_errors defaults.
 *
 * @package FreeLibraryTests
 */

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/' );
$timeout_root = sys_get_temp_dir() . '/free-library-google-timeout-' . bin2hex( random_bytes( 8 ) );
mkdir( $timeout_root . '/vendor', 0700, true );
file_put_contents( $timeout_root . '/vendor/autoload.php', "<?php\n" );
define( 'FREE_LIBRARY_PLUGIN_DIR', trailingslashit( $timeout_root ) );

/**
 * Return a path with one trailing slash.
 *
 * @param string $path Path to normalize.
 * @return string Normalized path.
 */
function trailingslashit( $path ) {
	return rtrim( (string) $path, '/\\' ) . '/';
}

/**
 * Return a synthetic admin URL.
 *
 * @param string $path Relative path.
 * @return string URL.
 */
function admin_url( $path = '' ) {
	return 'https://example.test/wp-admin/' . ltrim( (string) $path, '/' );
}

/**
 * Return the translated text unchanged.
 *
 * @param string      $text   Message.
 * @param string|null $domain Domain.
 * @return string Message.
 */
function __( $text, $domain = null ) {
	unset( $domain );
	return (string) $text;
}

/**
 * Return synthetic OAuth option values.
 *
 * @param string $name    Option name.
 * @param mixed  $default Default value.
 * @return mixed Option value.
 */
function get_option( $name, $default = false ) {
	$values = array(
		'free_library_google_oauth_client_id'     => 'synthetic-client-id',
		'free_library_google_oauth_client_secret' => 'synthetic-client-secret',
	);
	return $values[ $name ] ?? $default;
}

/**
 * Return a synthetic OAuth nonce.
 *
 * @param string $action Nonce action.
 * @return string Synthetic nonce.
 */
function wp_create_nonce( $action ) {
	unset( $action );
	return 'synthetic-nonce';
}

/**
 * Controlled token coordinator double.
 */
final class Free_Library_Google_Token_Coordinator {
	/**
	 * Return no cached access token.
	 *
	 * @param string $service Service name.
	 * @return null
	 */
	public static function get_cached_access_token( $service ) {
		unset( $service );
		return null;
	}
}

/**
 * Google Drive scope constant double.
 */
final class Google_Service_Drive {
	const DRIVE = 'https://www.googleapis.com/auth/drive';
}

/**
 * YouTube scope constants double.
 */
final class Google_Service_YouTube {
	const YOUTUBE_UPLOAD    = 'https://www.googleapis.com/auth/youtube.upload';
	const YOUTUBE_FORCE_SSL = 'https://www.googleapis.com/auth/youtube.force-ssl';
}

/**
 * Record a bounded Guzzle client construction.
 */
final class GuzzleHttp_Client_Record {
	/**
	 * Recorded Guzzle options.
	 *
	 * @var array<string,mixed>
	 */
	public static $options = array();
}

/**
 * Minimal Google_Client double recording the installed HTTP client.
 */
final class Google_Client {
	/**
	 * Recorded HTTP client instance.
	 *
	 * @var mixed
	 */
	public $http_client = null;

	/**
	 * Recorded configured scope(s).
	 *
	 * @var mixed
	 */
	public $scopes = null;

	/**
	 * Accept any fluent SDK setter.
	 *
	 * @param string       $name      Method name.
	 * @param array<mixed> $arguments Arguments.
	 * @return mixed Setter result.
	 * @throws BadMethodCallException For an unexpected method.
	 */
	public function __call( $name, $arguments ) {
		if ( in_array( $name, array( 'setApplicationName', 'setClientId', 'setClientSecret', 'setRedirectUri', 'setScopes', 'setAccessType', 'setPrompt', 'setIncludeGrantedScopes', 'setState' ), true ) ) {
			if ( 'setScopes' === $name ) {
				$this->scopes = $arguments[0] ?? null;
			}
			return null;
		}
		throw new BadMethodCallException( 'Unexpected synthetic Google_Client method.' );
	}

	/**
	 * Return the SDK base path config.
	 *
	 * @param string $name    Config key.
	 * @param mixed  $default Default value.
	 * @return mixed Config value.
	 */
	public function getConfig( $name, $default = null ) {
		return 'base_path' === $name ? 'https://www.googleapis.com' : $default;
	}

	/**
	 * Install a bounded HTTP client.
	 *
	 * @param mixed $http HTTP client.
	 * @return void
	 */
	public function setHttpClient( $http ) {
		$this->http_client = $http;
	}

	/**
	 * Return a synthetic authorization URL.
	 *
	 * @return string URL.
	 */
	public function createAuthUrl() {
		return 'https://accounts.example.test/authorize';
	}
}

// The harness maps this stub name to the production import path.
if ( ! class_exists( 'GuzzleHttp\\Client' ) ) {
	eval( 'namespace GuzzleHttp; final class Client { public static $options = array(); public function __construct( array $config = array() ) { self::$options = $config; } }' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- Defines only the isolated namespace stub without a second test file.
}
if ( ! interface_exists( 'Psr\\Http\\Message\\RequestInterface' ) ) {
	eval( 'namespace Psr\Http\Message; interface RequestInterface { public function getUri(); }' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- Defines only the isolated namespace stub without a second test file.
}
if ( ! class_exists( 'GuzzleHttp\\HandlerStack' ) ) {
	eval( 'namespace GuzzleHttp; final class HandlerStack { public static $middleware = null; public static function create() { return new self(); } public function push( callable $middleware, string $name = "" ): void { self::$middleware = $middleware; } }' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- Defines only the isolated namespace stub without a second test file.
}

/**
 * Minimal PSR-7 request carrying only the URI the middleware classifies.
 */
final class Google_Timeout_Request implements Psr\Http\Message\RequestInterface {
	/**
	 * Request URI.
	 *
	 * @var string
	 */
	private $uri;

	/**
	 * Store the request URI.
	 *
	 * @param string $uri Request URI.
	 */
	public function __construct( string $uri ) {
		$this->uri = $uri;
	}

	/**
	 * Return the request URI.
	 *
	 * @return string URI.
	 */
	public function getUri() {
		return $this->uri;
	}
}

/**
 * Prepare a fixture Google_Client class alias matching the production namespace.
 *
 * @param string $class Class name.
 * @return void
 */
function google_timeout_autoload( $class ) {
	unset( $class );
}

spl_autoload_register( 'google_timeout_autoload' );
require_once dirname( __DIR__ ) . '/free-library/includes/class-free-library-google-drive-api.php';
require_once dirname( __DIR__ ) . '/free-library/includes/class-free-library-youtube-api.php';

$api     = Free_Library_Google_Drive_API::instance();
$auth    = $api->get_auth_url();
$options = GuzzleHttp\Client::$options;

/**
 * Assert one fixture condition.
 *
 * @param bool   $condition Whether the condition holds.
 * @param string $message   Failure label.
 * @return void
 */
function google_timeout_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

google_timeout_assert( '#https://accounts.example.test/authorize' === '#' . $auth || 'https://accounts.example.test/authorize' === $auth, 'authorization URL was generated through the SDK client' );
google_timeout_assert( is_array( $options ) && ! empty( $options ), 'ensure_client installed a Guzzle HTTP client' );
google_timeout_assert( 'https://www.googleapis.com' === ( $options['base_uri'] ?? null ), 'bounded Guzzle client preserves the SDK base_uri default' );
google_timeout_assert( false === ( $options['http_errors'] ?? null ), 'bounded Guzzle client preserves the SDK http_errors default' );
google_timeout_assert( 10 === ( $options['connect_timeout'] ?? null ) && 60 === ( $options['timeout'] ?? null ), 'bounded Guzzle client sets connect and total timeouts' );

// Control calls keep their total deadline; media transfers keep only the
// connect deadline so a large file on a slow link is never cut at 60 seconds.
$middleware = GuzzleHttp\HandlerStack::$middleware;
google_timeout_assert( is_callable( $middleware ), 'bounded client installs a media-aware handler middleware' );
$captured = array();
$next     = $middleware(
	static function ( $request, array $options ) use ( &$captured ) {
		unset( $request );
		$captured = $options;
		return 'handled';
	}
);
$dispatch = static function ( string $uri, array $options ) use ( $next, &$captured ): array {
	$captured = array();
	$next( new Google_Timeout_Request( $uri ), $options );
	return $captured;
};
$metadata = $dispatch( 'https://www.googleapis.com/drive/v3/files/1?fields=id', array( 'timeout' => 60, 'connect_timeout' => 10 ) );
google_timeout_assert( 60 === ( $metadata['timeout'] ?? null ) && 10 === ( $metadata['connect_timeout'] ?? null ), 'metadata calls keep the 60-second total deadline' );
$media = $dispatch( 'https://www.googleapis.com/drive/v3/files/1?alt=media', array( 'timeout' => 60, 'connect_timeout' => 10 ) );
google_timeout_assert( 0 === ( $media['timeout'] ?? null ) && 10 === ( $media['connect_timeout'] ?? null ), 'media downloads keep the connect deadline without a 60-second total' );
$upload = $dispatch( 'https://www.googleapis.com/upload/drive/v3/files?uploadType=resumable', array( 'timeout' => 60, 'connect_timeout' => 10 ) );
google_timeout_assert( 0 === ( $upload['timeout'] ?? null ), 'uploads are not cut at the control-call deadline' );
$explicit = $dispatch( 'https://www.googleapis.com/drive/v3/files/1?alt=media', array( 'timeout' => 300, 'connect_timeout' => 10 ) );
google_timeout_assert( 300 === ( $explicit['timeout'] ?? null ), 'an explicit longer per-request media deadline is preserved' );

// The shared authorization base installs the same bounded HTTP client for
// YouTube and preserves the YouTube upload/force-SSL scope pair.
$youtube_api     = Free_Library_YouTube_API::instance();
$youtube_auth    = $youtube_api->get_auth_url();
$youtube_options = GuzzleHttp\Client::$options;
google_timeout_assert( '#https://accounts.example.test/authorize' === '#' . $youtube_auth || 'https://accounts.example.test/authorize' === $youtube_auth, 'YouTube authorization URL was generated through the SDK client' );
google_timeout_assert( is_array( $youtube_options ) && ! empty( $youtube_options ), 'YouTube ensure_client installed a Guzzle HTTP client' );
google_timeout_assert( 'https://www.googleapis.com' === ( $youtube_options['base_uri'] ?? null ), 'YouTube bounded Guzzle client preserves the SDK base_uri default' );
google_timeout_assert( false === ( $youtube_options['http_errors'] ?? null ), 'YouTube bounded Guzzle client preserves the SDK http_errors default' );
google_timeout_assert( 10 === ( $youtube_options['connect_timeout'] ?? null ) && 60 === ( $youtube_options['timeout'] ?? null ), 'YouTube bounded Guzzle client sets connect and total timeouts' );

// Clean up only the disposable fixture root.
unlink( $timeout_root . '/vendor/autoload.php' );
rmdir( $timeout_root . '/vendor' );
rmdir( $timeout_root );

fwrite( STDOUT, "Google Drive SDK HTTP timeouts passed.\n" );

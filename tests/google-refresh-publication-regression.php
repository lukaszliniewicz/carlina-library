<?php
/**
 * Host-only Google OAuth refresh publication regressions for the real callers.
 *
 * The fixture uses only synthetic options, native-protocol doubles and a private
 * no-op SDK autoloader. It never loads a real Google SDK or performs HTTP.
 *
 * @package FreeLibrary
 */

/** Synthetic settings-scope boundary; the production lock is deliberately bypassed here. */
class Free_Library_Settings_Lock {
	/**
	 * Current synthetic owner.
	 *
	 * @var self|null
	 */
	private static $held = null;
	/**
	 * One forced admission result.
	 *
	 * @var string|null
	 */
	public static $next_result = null;
	/**
	 * Number of synthetic acquisitions.
	 *
	 * @var int
	 */
	public static $acquire_calls = 0;
	/**
	 * Number of synthetic releases.
	 *
	 * @var int
	 */
	public static $release_calls = 0;
	/**
	 * Captured original wpdb handle.
	 *
	 * @var object
	 */
	private $database;
	/**
	 * Captured options table.
	 *
	 * @var string
	 */
	private $options;
	/**
	 * Whether ownership was deliberately lost.
	 *
	 * @var bool
	 */
	private $lost = false;
	/**
	 * Whether the handle was released.
	 *
	 * @var bool
	 */
	private $released = false;

	/**
	 * Capture the database and options binding at admission.
	 *
	 * @param object $database Original synthetic database.
	 */
	private function __construct( $database ) {
		$this->database = $database;
		$this->options  = $database->options;
	}

	/**
	 * Acquire one non-reentrant synthetic settings owner.
	 *
	 * @return self|string Owned handle or busy/unavailable refusal.
	 */
	public static function acquire(): self|string {
		++self::$acquire_calls;
		if ( null !== self::$held ) {
			return 'busy';
		}
		if ( null !== self::$next_result ) {
			$result            = self::$next_result;
			self::$next_result = null;
			return $result;
		}
		$database = $GLOBALS['wpdb'] ?? null;
		if ( ! is_object( $database ) || ! isset( $database->options ) ) {
			return 'unavailable';
		}
		self::$held = new self( $database );
		return self::$held;
	}

	/**
	 * Return only the still-current captured handle.
	 *
	 * @return self|null Current synthetic owner.
	 */
	public static function current(): ?self {
		$held = self::$held;
		return null !== $held && $held->is_current() && self::$held === $held ? $held : null;
	}

	/**
	 * Prove this handle still owns the same original wpdb and table.
	 *
	 * @return bool Whether the captured synthetic owner is current.
	 */
	public function is_current(): bool {
		return ! $this->released
			&& ! $this->lost
			&& self::$held === $this
			&& ( $GLOBALS['wpdb'] ?? null ) === $this->database
			&& $this->database->options === $this->options;
	}

	/**
	 * Release this synthetic handle without touching any database image.
	 *
	 * @return void
	 */
	public function release(): void {
		++self::$release_calls;
		$this->released = true;
		if ( self::$held === $this ) {
			self::$held = null;
		}
	}

	/** Mark the currently-held handle lost while retaining its cleanup tombstone. */
	public static function lose_current(): void {
		if ( null !== self::$held ) {
			self::$held->lost = true;
		}
	}

	/** Reset only this fixture's synthetic owner and counters. */
	public static function reset(): void {
		if ( null !== self::$held ) {
			self::$held->release();
		}
		self::$held          = null;
		self::$next_result   = null;
		self::$acquire_calls = 0;
		self::$release_calls = 0;
	}
}

/** Minimal WordPress error value used by the actual callers. */
class WP_Error {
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
	 * Create a finite host-fixture error.
	 *
	 * @param string $code    Error family.
	 * @param string $message Safe synthetic message.
	 * @param mixed  $data    Safe synthetic error data.
	 */
	public function __construct( $code = '', $message = '', $data = null ) {
		$this->code    = (string) $code;
		$this->message = (string) $message;
		$this->data    = $data;
	}
	/**
	 * Return the synthetic error code.
	 *
	 * @return string Error code.
	 */
	public function get_error_code() {
		return $this->code;
	}
	/**
	 * Return the synthetic error message.
	 *
	 * @return string Error message.
	 */
	public function get_error_message() {
		return $this->message;
	}
	/**
	 * Return the synthetic error data.
	 *
	 * @return mixed Error data.
	 */
	public function get_error_data() {
		return $this->data;
	}
}

/** Exact OAuth scopes consumed by the real API constructors. */
class Google_Service_Drive {
	public const DRIVE = 'https://www.googleapis.com/auth/drive';
}

/** Exact OAuth scopes consumed by the real API constructors. */
class Google_Service_YouTube {
	public const YOUTUBE_UPLOAD    = 'https://www.googleapis.com/auth/youtube.upload';
	public const YOUTUBE_FORCE_SSL = 'https://www.googleapis.com/auth/youtube.force-ssl';
}

/** Synthetic Google client; every token operation is a fixture callback, never HTTP. */
class Google_Client {
	/**
	 * Constructed synthetic clients.
	 *
	 * @var list<self>
	 */
	public static $instances = array();
	/**
	 * Controlled refresh response.
	 *
	 * @var Closure|null
	 */
	public static $refresh_handler = null;
	/**
	 * Controlled authorization-code response.
	 *
	 * @var Closure|null
	 */
	public static $auth_handler = null;
	/**
	 * Controlled revocation callback.
	 *
	 * @var Closure|null
	 */
	public static $revoke_handler = null;
	/**
	 * Initial expiration state for new clients.
	 *
	 * @var bool
	 */
	public static $default_expired = true;
	/**
	 * Refresh-token fetch count.
	 *
	 * @var int
	 */
	public $refresh_fetches = 0;
	/**
	 * Authorization-code fetch count.
	 *
	 * @var int
	 */
	public $auth_fetches = 0;
	/**
	 * Revoke call count.
	 *
	 * @var int
	 */
	public $revoke_calls = 0;
	/**
	 * Current access-only service token.
	 *
	 * @var array<mixed>
	 */
	public $access_token = array();
	/**
	 * Configured client id.
	 *
	 * @var mixed
	 */
	public $client_id = '';
	/**
	 * Configured client secret.
	 *
	 * @var mixed
	 */
	public $client_secret = '';
	/**
	 * Configured scope(s).
	 *
	 * @var mixed
	 */
	public $scopes = array();
	/**
	 * Configured OAuth state.
	 *
	 * @var mixed
	 */
	public $state = '';
	/**
	 * Whether this synthetic token is expired.
	 *
	 * @var bool
	 */
	public $expired = true;

	/** Create and record a synthetic SDK client. */
	public function __construct() {
		$this->expired     = self::$default_expired;
		self::$instances[] = $this;
	}

	/**
	 * Simulate only SDK methods used by the real API callers.
	 *
	 * @param string       $name      Requested SDK method.
	 * @param array<mixed> $arguments Positional SDK arguments.
	 * @return mixed Result matching the selected SDK method.
	 * @throws BadMethodCallException For an unrecognized SDK method.
	 */
	public function __call( $name, $arguments ) {
		switch ( $name ) {
			case 'setApplicationName':
			case 'setRedirectUri':
			case 'setAccessType':
			case 'setPrompt':
			case 'setIncludeGrantedScopes':
				return null;
			case 'setClientId':
				$this->client_id = $arguments[0] ?? '';
				return null;
			case 'setClientSecret':
				$this->client_secret = $arguments[0] ?? '';
				return null;
			case 'setScopes':
				$this->scopes = $arguments[0] ?? array();
				return null;
			case 'setState':
				$this->state = $arguments[0] ?? '';
				return null;
			case 'createAuthUrl':
				return 'https://fixture.invalid/google-auth';
			case 'setAccessToken':
				$token              = $arguments[0] ?? array();
				$this->access_token = is_array( $token ) ? $token : array();
				$created            = (int) ( $this->access_token['created'] ?? 0 );
				$expires            = (int) ( $this->access_token['expires_in'] ?? 0 );
				if ( ! empty( $this->access_token['access_token'] ) && $created > 0 && $expires > 0 ) {
					$this->expired = ( $created + $expires ) <= time() + 60;
				}
				return null;
			case 'isAccessTokenExpired':
				return $this->expired;
			case 'getAccessToken':
				return $this->access_token;
			case 'fetchAccessTokenWithRefreshToken':
				++$this->refresh_fetches;
				if ( self::$refresh_handler instanceof Closure ) {
					return ( self::$refresh_handler )( $this, $arguments[0] ?? '' );
				}
				return array();
			case 'fetchAccessTokenWithAuthCode':
				++$this->auth_fetches;
				if ( self::$auth_handler instanceof Closure ) {
					return ( self::$auth_handler )( $this, $arguments[0] ?? '' );
				}
				return array();
			case 'revokeToken':
				++$this->revoke_calls;
				if ( self::$revoke_handler instanceof Closure ) {
					( self::$revoke_handler )( $this, $arguments[0] ?? null );
				}
				return null;
			default:
				throw new BadMethodCallException( 'Unexpected synthetic Google SDK method.' );
		}
	}
}

if ( ! function_exists( 'esc_html' ) ) {
	/**
	 * Escape an assertion label for a non-WordPress host run.
	 *
	 * @param string $text Diagnostic label.
	 * @return string
	 */
	function esc_html( string $text ): string {
		return htmlspecialchars( $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
	}
}

require_once __DIR__ . '/fixtures/google-token-coordinator-runtime.php';

/**
 * Enforce a fixture invariant without printing private state.
 *
 * @param bool   $condition Whether the behavioral assertion passed.
 * @param string $code      Safe assertion label.
 * @return void
 * @throws RuntimeException When the assertion fails.
 */
function google_refresh_assert( bool $condition, string $code ): void {
	if ( ! $condition ) {
		throw new RuntimeException( 'google_refresh_publication:' . esc_html( $code ) );
	}
}

/**
 * Write one controlled option as exact serialized bytes and update its local cache.
 *
 * @param string $name Option key.
 * @param mixed  $value Synthetic option value.
 * @return void
 */
function google_refresh_option_set( string $name, $value ): void {
	$raw                                    = serialize( $value );
	$GLOBALS['wpdb']->images->rows[ $name ] = $raw;
	unset( $GLOBALS['google_token_option_cache']['notoptions'][ $name ] );
	unset( $GLOBALS['google_token_option_cache']['alloptions'][ $name ] );
	$GLOBALS['google_token_option_cache'][ $name ] = $raw;
}

/**
 * Remove one controlled option and its positive cache views.
 *
 * @param string $name Option key.
 * @return void
 */
function google_refresh_option_remove( string $name ): void {
	unset( $GLOBALS['wpdb']->images->rows[ $name ] );
	unset( $GLOBALS['google_token_option_cache'][ $name ] );
	unset( $GLOBALS['google_token_option_cache']['alloptions'][ $name ] );
	$GLOBALS['google_token_option_cache']['notoptions'][ $name ] = true;
}

/**
 * Reset an API singleton between bounded host cases.
 *
 * @param string $class_name API class name.
 * @return void
 */
function google_refresh_reset_api( string $class_name ): void {
	$property = new ReflectionProperty( $class_name, '_instance' );

	$property->setValue( null, null );
}

/** Reset request-local coordinator grants between isolated synthetic images. */
function google_refresh_reset_coordinator(): void {
	$property = new ReflectionProperty( Free_Library_Google_Token_Coordinator::class, 'grants' );

	$property->setValue( null, array() );
}

/**
 * Read the actual caller's private in-memory SDK client for a discard assertion.
 *
 * @param object $api Actual API instance.
 * @return mixed Current client or null.
 */
function google_refresh_private_client( $api ) {
	$property = new ReflectionProperty( get_class( $api ), 'client' );

	return $property->getValue( $api );
}

/**
 * Select the exact finite API and authorization option names for a service.
 *
 * @param string $service Exact service name.
 * @return array<string,mixed> Controlled API contract.
 */
function google_refresh_provider( string $service ): array {
	if ( 'youtube' === $service ) {
		return array(
			'api'        => Free_Library_YouTube_API::class,
			'refresh'    => 'free_library_youtube_refresh_token',
			'client_id'  => 'free_library_youtube_token_client_id',
			'expires_at' => 'free_library_youtube_refresh_token_expires_at',
			'lock'       => 'free_library_google_refresh_lock_youtube',
			'cache'      => 'free_library_google_access_token_youtube',
			'scopes'     => array( Google_Service_YouTube::YOUTUBE_UPLOAD, Google_Service_YouTube::YOUTUBE_FORCE_SSL ),
		);
	}
	return array(
		'api'        => Free_Library_Google_Drive_API::class,
		'refresh'    => 'free_library_google_drive_refresh_token',
		'client_id'  => 'free_library_google_drive_token_client_id',
		'expires_at' => 'free_library_google_drive_refresh_token_expires_at',
		'lock'       => 'free_library_google_refresh_lock_drive',
		'cache'      => 'free_library_google_access_token_drive',
		'scopes'     => Google_Service_Drive::DRIVE,
	);
}

/**
 * Start one isolated synthetic caller case with current shared credentials.
 *
 * @param array<string,mixed> $provider      Exact service contract.
 * @param string              $service       Service name.
 * @param string              $client_id     Synthetic OAuth client id.
 * @param string              $refresh_token Synthetic refresh token.
 * @param bool                $bind_metadata Whether to seed client-id metadata.
 * @return array{0:wpdb,1:object} Original database and actual API singleton.
 */
function google_refresh_begin_case( array $provider, string $service, string $client_id, string $refresh_token, bool $bind_metadata = true ): array {
	Free_Library_Settings_Lock::reset();
	google_refresh_reset_coordinator();
	google_refresh_reset_api( Free_Library_Google_Drive_API::class );
	google_refresh_reset_api( Free_Library_YouTube_API::class );
	Google_Client::$instances                       = array();
	Google_Client::$refresh_handler                 = null;
	Google_Client::$auth_handler                    = null;
	Google_Client::$revoke_handler                  = null;
	Google_Client::$default_expired                 = true;
	$GLOBALS['google_token_transients']             = array();
	$GLOBALS['google_token_ttls']                   = array();
	$GLOBALS['google_token_transient_ack']          = true;
	$GLOBALS['google_token_option_writes']          = array();
	$GLOBALS['google_token_option_deletes']         = array();
	$GLOBALS['google_token_option_update_failures'] = array();
	$GLOBALS['google_token_option_delete_failures'] = array();
	$GLOBALS['google_token_option_actor']           = 'product';
	$database                                       = google_token_context();
	google_refresh_option_set( 'free_library_google_oauth_client_id', $client_id );
	google_refresh_option_set( 'free_library_google_oauth_client_secret', 'fixture-client-secret' );
	google_refresh_option_set( $provider['refresh'], $refresh_token );
	if ( $bind_metadata ) {
		google_refresh_option_set( $provider['client_id'], $client_id );
	}
	google_refresh_option_set( $provider['expires_at'], 0 );
	$api = call_user_func( array( $provider['api'], 'instance' ) );
	return array( $database, $api );
}

/**
 * Attempt a controlled option update through the same synthetic serialized image.
 *
 * @param string $option Option name.
 * @param mixed  $value New synthetic value.
 * @param mixed  $autoload Ignored WordPress compatibility argument.
 * @return bool Native-like update acknowledgment.
 */
function update_option( $option, $value, $autoload = null ): bool {
	$GLOBALS['google_token_option_autoload'][] = $autoload;
	$mode                                    = $GLOBALS['google_token_option_update_failures'][ $option ] ?? false;
	$index                                   = count( $GLOBALS['google_token_option_writes'] );
	$scope                                   = Free_Library_Settings_Lock::current();
	$GLOBALS['google_token_option_writes'][] = array(
		'name'          => $option,
		'mode'          => $mode,
		'ack'           => false,
		'changed'       => false,
		'scope'         => $scope,
		'scope_current' => null !== $scope && $scope->is_current(),
		'actor'         => $GLOBALS['google_token_option_actor'] ?? 'product',
	);
	if ( false !== $mode ) {
		return false;
	}
	$missing = new stdClass();
	$old     = get_option( $option, $missing );
	if ( $missing !== $old && $old === $value ) {
		return false;
	}
	google_refresh_option_set( (string) $option, $value );
	$GLOBALS['google_token_option_writes'][ $index ]['ack']     = true;
	$GLOBALS['google_token_option_writes'][ $index ]['changed'] = true;
	return true;
}

/**
 * Add one option without replacing an existing physical image.
 *
 * @param string $option Option name.
 * @param mixed  $value Synthetic value.
 * @param string $deprecated Compatibility argument.
 * @param mixed  $autoload Compatibility argument.
 * @return bool Native-like add acknowledgment.
 */
function add_option( $option, $value, $deprecated = '', $autoload = 'yes' ): bool {
	unset( $deprecated, $autoload );
	$GLOBALS['google_token_option_writes'][] = array(
		'name'          => $option,
		'mode'          => 'add',
		'scope'         => Free_Library_Settings_Lock::current(),
		'scope_current' => null !== Free_Library_Settings_Lock::current(),
		'actor'         => $GLOBALS['google_token_option_actor'] ?? 'product',
	);
	if ( array_key_exists( $option, $GLOBALS['wpdb']->images->rows ) ) {
		return false;
	}
	google_refresh_option_set( (string) $option, $value );
	return true;
}

/**
 * Delete one option with a finite controllable refusal.
 *
 * @param string $option Option name.
 * @return bool Native-like delete acknowledgment.
 */
function delete_option( $option ): bool {
	$mode                                     = $GLOBALS['google_token_option_delete_failures'][ $option ] ?? false;
	$GLOBALS['google_token_option_deletes'][] = array(
		'name'  => $option,
		'mode'  => $mode,
		'scope' => Free_Library_Settings_Lock::current(),
		'actor' => $GLOBALS['google_token_option_actor'] ?? 'product',
	);
	if ( false !== $mode ) {
		return false;
	}
	$exists = array_key_exists( $option, $GLOBALS['wpdb']->images->rows );
	google_refresh_option_remove( (string) $option );
	return $exists;
}

/**
 * Convert a value to the existing non-negative integer behavior.
 *
 * @param mixed $value Input.
 * @return int Absolute integer.
 */
function absint( $value ): int {
	return abs( (int) $value );
}

/**
 * Return a synthetic administrator URL.
 *
 * @param string $path Relative URL path.
 * @return string Synthetic admin URL.
 */
function admin_url( $path = '' ): string {
	return 'https://fixture.invalid/wp-admin/' . ltrim( (string) $path, '/' );
}

/**
 * Return the untranslated fixture message.
 *
 * @param string $text   Source message.
 * @param string $domain Translation domain.
 * @return string Untranslated source message.
 */
function __( $text, $domain = 'default' ): string {
	unset( $domain );
	return (string) $text;
}

/**
 * Return a synthetic nonce.
 *
 * @param string $action Nonce action.
 * @return string Synthetic nonce.
 */
function wp_create_nonce( $action = -1 ): string {
	unset( $action );
	return 'fixture-nonce';
}

/**
 * Check whether a value is the fixture's error type.
 *
 * @param mixed $thing Candidate value.
 * @return bool Whether the value is a fixture error.
 */
function is_wp_error( $thing ): bool {
	return $thing instanceof WP_Error;
}

require_once __DIR__ . '/../free-library/includes/class-free-library-google-oauth-credentials.php';
require_once __DIR__ . '/../free-library/includes/class-free-library-google-drive-api.php';
require_once __DIR__ . '/../free-library/includes/class-free-library-youtube-api.php';

$failure    = null;
$temp_root  = null;
$initial_db = null;
$cleanup_ok = false;
try {
	$temp_root = sys_get_temp_dir() . '/free-library-google-sdk-fixture-' . bin2hex( random_bytes( 8 ) );
	google_refresh_assert( mkdir( $temp_root, 0700 ), 'private_tempdir_create' );
	$vendor_dir = $temp_root . '/vendor';
	google_refresh_assert( mkdir( $vendor_dir, 0700 ), 'private_vendor_dir_create' );
	$autoload = $vendor_dir . '/autoload.php';
	$stub     = "<?php\n// Fixture-owned no-op autoloader; the SDK classes are declared in this test.\n";
	google_refresh_assert( false !== file_put_contents( $autoload, $stub ) && chmod( $autoload, 0600 ), 'private_autoload_stub_create' );
	google_refresh_assert( 0700 === ( fileperms( $temp_root ) & 0777 ) && 0600 === ( fileperms( $autoload ) & 0777 ), 'private_tempdir_modes' );
	define( 'FREE_LIBRARY_PLUGIN_DIR', $temp_root . '/' );
	$initial_db = google_token_context();

	$providers = array( google_refresh_provider( 'drive' ), google_refresh_provider( 'youtube' ) );
	foreach ( $providers as $provider ) {
		$service   = 'free_library_youtube_refresh_token' === $provider['refresh'] ? 'youtube' : 'drive';
		$client_id = 'fixture-client-' . $service;

		foreach ( array( 'rotated', 'omitted' ) as $rotation ) {
			list( $database, $api )                      = google_refresh_begin_case( $provider, $service, $client_id, 'fixture-old-refresh-' . $service );
			$stale_marker                                = serialize(
				array(
					'owner'      => 'fixture-expired-owner',
					'expires_at' => time() - 1,
				)
			);
			$database->images->rows[ $provider['lock'] ] = $stale_marker;
			$expected_refresh                            = 'rotated' === $rotation ? 'fixture-new-refresh-' . $service : 'fixture-old-refresh-' . $service;
			$scope                                       = null;
			$nested_result                               = null;
			$release_observation                         = null;
			$fresh_option_lease_visible                  = false;
			$received_refresh                            = '';
			$created                                     = time();
			$google_client_refresh_handler               = static function ( Google_Client $client, string $refresh_token ) use ( $database, $provider, $service, $expected_refresh, &$scope, &$nested_result, &$received_refresh, &$fresh_option_lease_visible, $created ): array {
				$scope                      = Free_Library_Settings_Lock::current();
				$lease                      = $database->images->rows[ $provider['lock'] ] ?? '';
				$lease_payload              = is_string( $lease ) ? unserialize( $lease, array( 'allowed_classes' => false ) ) : null;
				$fresh_option_lease_visible = is_array( $lease_payload )
					&& isset( $lease_payload['owner'], $lease_payload['expires_at'] )
					&& 'fixture-expired-owner' !== $lease_payload['owner']
					&& is_int( $lease_payload['expires_at'] )
					&& $lease_payload['expires_at'] > time();
				$nested_result              = Free_Library_Settings_Lock::acquire();
				$received_refresh           = $refresh_token;
				return array(
					'access_token'  => 'fixture-access-' . $service,
					'expires_in'    => 3600,
					'created'       => $created,
					'scope'         => 'fixture-scope-' . $service,
					'token_type'    => 'Bearer',
					'fixture_extra' => 'discard-from-cache',
				) + ( 'fixture-old-refresh-' . $service !== $expected_refresh ? array(
					'refresh_token'            => $expected_refresh,
					'refresh_token_expires_in' => 7200,
				) : array() );
			};
			Google_Client::$refresh_handler              = $google_client_refresh_handler;
			$database->callbacks['query_delete'][1]      = static function () use ( &$release_observation, $database, $provider, &$scope ): void {
				$cached              = get_transient( $provider['cache'] );
				$release_observation = array(
					'cache_present'        => is_array( $cached ) && ! empty( $cached['access_token'] ),
					'scope_current'        => null !== $scope && Free_Library_Settings_Lock::current() === $scope,
					'option_lease_present' => isset( $database->images->rows[ $provider['lock'] ] ),
				);
			};
			$result                                      = $api->refresh_access_token_if_needed();
			google_refresh_assert( ! is_wp_error( $result ) && is_array( $result ), 'healthy_refresh_result' );
			google_refresh_assert( 'fixture-old-refresh-' . $service === $received_refresh && ( $result['refresh_token'] ?? null ) === $expected_refresh, 'healthy_refresh_input_and_output_tokens' );
			$client = google_refresh_private_client( $api );
			google_refresh_assert( $client instanceof Google_Client && 1 === $client->refresh_fetches, 'healthy_refresh_fetch_once' );
			google_refresh_assert( 'busy' === $nested_result, 'nested_settings_scope_busy' );
			google_refresh_assert( true === $fresh_option_lease_visible && 1 === ( $database->calls['query_replace'] ?? 0 ), 'sdk_fetch_follows_atomic_expired_lease_takeover' );
			google_refresh_assert( get_option( $provider['refresh'] ) === $expected_refresh, 'refresh_rotation_or_omission' );
			google_refresh_assert( get_option( $provider['client_id'] ) === $client_id, 'metadata_client_binding' );
			if ( 'rotated' === $rotation ) {
				google_refresh_assert( (int) get_option( $provider['expires_at'] ) > time(), 'metadata_expiry_published' );
			} else {
				google_refresh_assert( 0 === (int) get_option( $provider['expires_at'] ), 'omitted_expiry_preserved' );
			}
			$cached = get_transient( $provider['cache'] );
			google_refresh_assert( array( 'access_token', 'expires_in', 'created', 'scope', 'token_type' ) === array_keys( $cached ), 'cache_allowlist_exact' );
			google_refresh_assert(
				array(
					'access_token' => 'fixture-access-' . $service,
					'expires_in'   => 3600,
					'created'      => $created,
					'scope'        => 'fixture-scope-' . $service,
					'token_type'   => 'Bearer',
				) === $cached,
				'cache_allowed_values_exact'
			);
			google_refresh_assert( ! array_key_exists( 'refresh_token', $client->access_token ), 'sdk_token_omits_refresh_token' );
			google_refresh_assert( null === Free_Library_Settings_Lock::current() && 1 === Free_Library_Settings_Lock::$release_calls, 'healthy_settings_scope_released' );
			google_refresh_assert( ! isset( $database->images->rows[ $provider['lock'] ] ), 'refresh_option_lease_released' );
			google_refresh_assert( is_array( $release_observation ), 'lease_release_observation_captured' );
			google_refresh_assert( $release_observation['cache_present'], 'cache_published_before_option_lease_release' );
			google_refresh_assert( $release_observation['scope_current'], 'settings_scope_held_during_option_lease_release' );
			google_refresh_assert( $release_observation['option_lease_present'], 'option_lease_present_during_its_release' );
			foreach ( $GLOBALS['google_token_option_writes'] as $write ) {
				google_refresh_assert( 'product' === $write['actor'] && $write['scope'] === $scope && true === $write['scope_current'], 'option_publication_inside_settings_scope' );
			}
		}
	}

	foreach ( $providers as $provider ) {
		$service                                = 'free_library_youtube_refresh_token' === $provider['refresh'] ? 'youtube' : 'drive';
		list( $database, $api )                 = google_refresh_begin_case( $provider, $service, 'fixture-cleanup-client-' . $service, 'fixture-cleanup-old-refresh-' . $service );
		$rotated_refresh                        = 'fixture-cleanup-rotated-refresh-' . $service;
		$created                                = time();
		$settings_scope_held_at_cleanup         = false;
		$database->callbacks['query_delete'][1] = static function () use ( $service, &$settings_scope_held_at_cleanup ): void {
			$settings_scope_held_at_cleanup = null !== Free_Library_Settings_Lock::current();
			google_refresh_option_set( 'free_library_google_oauth_client_id', 'fixture-client-changed-during-cleanup-' . $service );
		};
		Google_Client::$refresh_handler         = static function () use ( $service, $rotated_refresh, $created ): array {
			return array(
				'access_token'             => 'fixture-cleanup-access-' . $service,
				'refresh_token'            => $rotated_refresh,
				'refresh_token_expires_in' => 7200,
				'expires_in'               => 3600,
				'created'                  => $created,
				'scope'                    => 'fixture-cleanup-scope-' . $service,
				'token_type'               => 'Bearer',
			);
		};
		$result                                 = $api->refresh_access_token_if_needed();
		google_refresh_assert( is_wp_error( $result ) && 'token_refresh_failed' === $result->get_error_code(), 'cleanup_context_drift_refuses_staged_success' );
		google_refresh_assert( get_option( 'free_library_google_oauth_client_id' ) === 'fixture-client-changed-during-cleanup-' . $service, 'cleanup_foreign_credential_change_retained' );
		google_refresh_assert( get_option( $provider['refresh'] ) === $rotated_refresh && get_option( $provider['client_id'] ) === 'fixture-cleanup-client-' . $service && (int) get_option( $provider['expires_at'] ) > time(), 'cleanup_keeps_prior_refresh_and_metadata_publication' );
		google_refresh_assert(
			array(
				'access_token' => 'fixture-cleanup-access-' . $service,
				'expires_in'   => 3600,
				'created'      => $created,
				'scope'        => 'fixture-cleanup-scope-' . $service,
				'token_type'   => 'Bearer',
			) === get_transient( $provider['cache'] ),
			'cleanup_keeps_prior_access_cache_publication'
		);
		google_refresh_assert( null === google_refresh_private_client( $api ) && ! isset( $database->images->rows[ $provider['lock'] ] ), 'cleanup_drift_discards_sdk_and_releases_owned_option_lease' );
		google_refresh_assert( true === $settings_scope_held_at_cleanup, 'settings_scope_remains_held_through_option_lease_cleanup' );
		google_refresh_assert( 1 === ( $database->calls['query_insert'] ?? 0 ) && 1 === ( $database->calls['query_delete'] ?? 0 ) && array( 'insert', 'delete' ) === array_column( $database->prepared, 'operation' ) && $GLOBALS['wpdb'] === $database && array() === $GLOBALS['google_token_option_deletes'], 'cleanup_drift_has_only_owned_lease_lifecycle_and_no_foreign_or_token_cleanup' );
		google_refresh_assert( null === Free_Library_Settings_Lock::current(), 'cleanup_drift_releases_owned_settings_scope_after_recheck' );
		foreach ( $GLOBALS['google_token_option_writes'] as $write ) {
			google_refresh_assert( true === $write['scope_current'], 'cleanup_prior_publication_stayed_under_settings_scope' );
		}
	}

	foreach ( $providers as $provider ) {
		$service                = 'free_library_youtube_refresh_token' === $provider['refresh'] ? 'youtube' : 'drive';
		list( $database, $api ) = google_refresh_begin_case( $provider, $service, 'fixture-client-' . $service, 'fixture-refresh-' . $service );
		$cached                 = array(
			'access_token' => 'fixture-cached-access-' . $service,
			'expires_in'   => 3600,
			'created'      => time(),
			'scope'        => 'fixture-scope-' . $service,
			'token_type'   => 'Bearer',
		);
		$cache_input            = $cached + array(
			'refresh_token' => 'fixture-cached-refresh-' . $service,
			'fixture_extra' => 'discard-from-cache',
		);
		google_refresh_assert( true === Free_Library_Google_Token_Coordinator::store_access_token( $service, $cache_input ), 'fresh_cache_seed' );
		google_refresh_assert( get_transient( $provider['cache'] ) === $cached && Free_Library_Google_Token_Coordinator::get_cached_access_token( $service ) === $cached, 'cache_persists_only_exact_access_allowlist' );
		$result = $api->refresh_access_token_if_needed();
		google_refresh_assert( $cached === $result && 0 === Google_Client::$instances[0]->refresh_fetches, 'fresh_cache_reused_without_fetch' );
		google_refresh_assert( 0 === Free_Library_Settings_Lock::$acquire_calls && array() === $GLOBALS['google_token_option_writes'], 'fresh_cache_avoids_write_scope' );
		google_refresh_assert( get_transient( $provider['cache'] ) === $cached, 'fresh_cache_unchanged' );

		list( $database, $api )                  = google_refresh_begin_case( $provider, $service, 'fixture-client-' . $service, 'fixture-refresh-' . $service );
		Free_Library_Settings_Lock::$next_result = 'busy';
		$result                                  = $api->refresh_access_token_if_needed();
		google_refresh_assert( is_wp_error( $result ) && 'token_refresh_in_progress' === $result->get_error_code(), 'shared_settings_busy_error_family' );
		google_refresh_assert( 1 === Free_Library_Settings_Lock::$acquire_calls && 0 === Free_Library_Settings_Lock::$release_calls, 'shared_settings_busy_refuses_scope' );
		google_refresh_assert( 0 === Google_Client::$instances[0]->refresh_fetches && array() === $GLOBALS['google_token_option_writes'], 'shared_settings_busy_no_sdk_or_option_write' );
		google_refresh_assert( array() === $database->prepared, 'shared_settings_busy_no_refresh_lease_sql' );

		list( $database, $api )         = google_refresh_begin_case( $provider, $service, 'fixture-client-' . $service, 'fixture-noop-refresh-' . $service );
		$noop_access                    = array(
			'access_token' => 'fixture-noop-access-' . $service,
			'expires_in'   => 3600,
			'created'      => time(),
			'scope'        => 'fixture-scope-' . $service,
			'token_type'   => 'Bearer',
		);
		Google_Client::$refresh_handler = static function () use ( $service, $noop_access ): array {
			return $noop_access;
		};
		$result                         = $api->refresh_access_token_if_needed();
		google_refresh_assert( is_array( $result ) && $noop_access['access_token'] === $result['access_token'] && 'fixture-noop-refresh-' . $service === $result['refresh_token'], 'exact_noop_publication_accepted' );
		google_refresh_assert( 2 === count( $GLOBALS['google_token_option_writes'] ), 'exact_noop_checked_writes_attempted_once' );
		foreach ( $GLOBALS['google_token_option_writes'] as $write ) {
			google_refresh_assert( false === $write['ack'] && false === $write['changed'] && true === $write['scope_current'], 'exact_noop_is_verified_without_mutation' );
		}
		google_refresh_assert( get_option( $provider['refresh'] ) === 'fixture-noop-refresh-' . $service && get_transient( $provider['cache'] )['access_token'] === $noop_access['access_token'], 'exact_noop_state_preserved' );
	}

	foreach ( $providers as $provider ) {
		$service = 'free_library_youtube_refresh_token' === $provider['refresh'] ? 'youtube' : 'drive';
		foreach ( array( 'token', 'metadata' ) as $failure_point ) {
			list( $database, $api ) = google_refresh_begin_case( $provider, $service, 'fixture-client-' . $service, 'fixture-stable-refresh-' . $service, 'metadata' !== $failure_point );
			$cache_before           = array(
				'access_token' => 'fixture-retained-cache-' . $service,
				'expires_in'   => 0,
				'created'      => time() - 7200,
				'scope'        => 'fixture-scope-' . $service,
				'token_type'   => 'Bearer',
			);
			$GLOBALS['google_token_transients'][ $provider['cache'] ] = $cache_before;
			$before_rows = $database->images->rows;
			if ( 'token' === $failure_point ) {
				$GLOBALS['google_token_option_update_failures'][ $provider['refresh'] ] = 'refuse';
			} else {
				google_refresh_option_remove( $provider['client_id'] );
				$GLOBALS['google_token_option_update_failures'][ $provider['client_id'] ] = 'refuse';
				$before_rows = $database->images->rows;
			}
			Google_Client::$refresh_handler = static function () use ( $service ): array {
				return array(
					'access_token'  => 'fixture-failed-access-' . $service,
					'refresh_token' => 'fixture-rejected-refresh-' . $service,
					'expires_in'    => 3600,
					'created'       => time(),
					'scope'         => 'fixture-scope-' . $service,
					'token_type'    => 'Bearer',
				);
			};
			$result                         = $api->refresh_access_token_if_needed();
			google_refresh_assert( is_wp_error( $result ) && 'token_refresh_failed' === $result->get_error_code(), 'failed_publication_error_family:' . ( is_wp_error( $result ) ? $result->get_error_code() : gettype( $result ) ) );
			google_refresh_assert( array() === $GLOBALS['google_token_option_deletes'], 'failed_publication_has_no_compensating_delete' );
			google_refresh_assert( get_transient( $provider['cache'] ) === $cache_before, 'failed_publication_retains_prior_cache' );
			google_refresh_assert( null === google_refresh_private_client( $api ), 'failed_publication_discards_sdk_client' );
			if ( 'token' === $failure_point ) {
				google_refresh_assert( $before_rows === $database->images->rows, 'failed_refresh_token_write_retains_exact_options' );
				google_refresh_assert( 1 === count( $GLOBALS['google_token_option_writes'] ) && $provider['refresh'] === $GLOBALS['google_token_option_writes'][0]['name'], 'refresh_token_write_failed_before_metadata' );
			} else {
				google_refresh_assert( get_option( $provider['refresh'] ) === 'fixture-rejected-refresh-' . $service, 'metadata_failure_keeps_established_refresh_rotation' );
				google_refresh_assert( ! array_key_exists( $provider['client_id'], $database->images->rows ), 'metadata_failure_leaves_failed_binding_absent' );
				google_refresh_assert( 2 === count( $GLOBALS['google_token_option_writes'] ) && $provider['client_id'] === $GLOBALS['google_token_option_writes'][1]['name'], 'metadata_failure_stops_before_cache_publication' );
			}
		}
	}

	list( $database, $api ) = google_refresh_begin_case( google_refresh_provider( 'drive' ), 'drive', 'fixture-client-drive', 'fixture-expiry-old-refresh' );
	$provider               = google_refresh_provider( 'drive' );
	$cache_before           = array(
		'access_token' => 'fixture-expiry-retained-cache',
		'expires_in'   => 0,
		'created'      => time() - 7200,
		'scope'        => 'fixture-scope-drive',
		'token_type'   => 'Bearer',
	);
	$GLOBALS['google_token_transients'][ $provider['cache'] ] = $cache_before;
	Google_Client::$refresh_handler                           = static function (): array {
		return array(
			'access_token'             => 'fixture-expiry-access',
			'refresh_token'            => 'fixture-expiry-rotated-refresh',
			'refresh_token_expires_in' => true,
			'expires_in'               => 3600,
			'created'                  => time(),
			'scope'                    => 'fixture-scope-drive',
			'token_type'               => 'Bearer',
		);
	};
	$result = $api->refresh_access_token_if_needed();
	google_refresh_assert( is_wp_error( $result ) && 'token_refresh_failed' === $result->get_error_code(), 'malformed_refresh_expiry_refused' );
	google_refresh_assert( 'fixture-expiry-rotated-refresh' === get_option( $provider['refresh'] ), 'malformed_expiry_retains_already_published_refresh_rotation' );
	google_refresh_assert( 1 === count( $GLOBALS['google_token_option_writes'] ) && $provider['refresh'] === $GLOBALS['google_token_option_writes'][0]['name'], 'malformed_expiry_precedes_metadata_writes' );
	google_refresh_assert( get_transient( $provider['cache'] ) === $cache_before && null === google_refresh_private_client( $api ), 'malformed_expiry_has_no_cache_or_sdk_publication' );

	foreach ( $providers as $provider ) {
		$service = 'free_library_youtube_refresh_token' === $provider['refresh'] ? 'youtube' : 'drive';
		foreach ( array( 'success', 'returned_invalid_grant', 'thrown_invalid_grant' ) as $drift ) {
			list( $database, $api )         = google_refresh_begin_case( $provider, $service, 'fixture-client-' . $service, 'fixture-original-refresh-' . $service );
			$foreign_expiry                 = time() + 86400;
			$foreign_cache                  = array(
				'access_token' => 'fixture-foreign-access-' . $service,
				'expires_in'   => 3600,
				'created'      => time(),
				'scope'        => 'fixture-foreign-scope',
				'token_type'   => 'Bearer',
			);
			Google_Client::$refresh_handler = static function () use ( $provider, $service, $foreign_cache, $foreign_expiry, $drift ): array {
				google_refresh_option_set( $provider['refresh'], 'fixture-foreign-refresh-' . $service );
				google_refresh_option_set( $provider['client_id'], 'fixture-foreign-client-' . $service );
				google_refresh_option_set( $provider['expires_at'], $foreign_expiry );
				$GLOBALS['google_token_transients'][ $provider['cache'] ] = $foreign_cache;
				if ( 'returned_invalid_grant' === $drift ) {
					return array( 'error' => 'invalid_grant' );
				}
				if ( 'thrown_invalid_grant' === $drift ) {
					throw new RuntimeException( 'fixture invalid_grant exception' );
				}
				return array(
					'access_token'  => 'fixture-inflight-access-' . $service,
					'refresh_token' => 'fixture-inflight-refresh-' . $service,
					'expires_in'    => 3600,
					'created'       => time(),
					'scope'         => 'fixture-scope-' . $service,
					'token_type'    => 'Bearer',
				);
			};
			$result                         = $api->refresh_access_token_if_needed();
			google_refresh_assert( is_wp_error( $result ) && 'token_refresh_failed' === $result->get_error_code(), 'drifted_refresh_error_family:' . ( is_wp_error( $result ) ? $result->get_error_code() : gettype( $result ) ) . ':service=' . $service . ':case=' . $drift );
			google_refresh_assert( get_option( $provider['refresh'] ) === 'fixture-foreign-refresh-' . $service && get_option( $provider['client_id'] ) === 'fixture-foreign-client-' . $service && get_option( $provider['expires_at'] ) === $foreign_expiry, 'drifted_refresh_preserves_foreign_token_and_metadata' );
			google_refresh_assert( get_transient( $provider['cache'] ) === $foreign_cache && array() === $GLOBALS['google_token_option_writes'] && array() === $GLOBALS['google_token_option_deletes'], 'drifted_refresh_preserves_foreign_cache_without_publication_or_cleanup' );
			google_refresh_assert( null === google_refresh_private_client( $api ) && ! isset( $database->images->rows[ $provider['lock'] ] ), 'drifted_refresh_discards_sdk_and_releases_only_own_lease' );
		}
	}

	foreach ( $providers as $provider ) {
		$service = 'free_library_youtube_refresh_token' === $provider['refresh'] ? 'youtube' : 'drive';
		foreach ( array( 'owner_loss', 'global_replacement' ) as $loss ) {
			list( $database, $api ) = google_refresh_begin_case( $provider, $service, 'fixture-client-' . $service, 'fixture-owned-refresh-' . $service );
			$cache_before           = array(
				'access_token' => 'fixture-loss-cache-' . $service,
				'expires_in'   => 0,
				'created'      => time() - 7200,
				'scope'        => 'fixture-scope-' . $service,
				'token_type'   => 'Bearer',
			);
			$GLOBALS['google_token_transients'][ $provider['cache'] ] = $cache_before;
			$original_marker                = null;
			$foreign                        = null;
			Google_Client::$refresh_handler = static function () use ( $database, &$original_marker, &$foreign, $loss ): array {
				$original_marker = $database->images->rows['fixture_lock_placeholder'] ?? null;
				$provider_marker = array_filter( $database->images->rows, static fn( $key ): bool => str_contains( $key, 'google_refresh_lock' ), ARRAY_FILTER_USE_KEY );
				$original_marker = reset( $provider_marker );
				if ( 'owner_loss' === $loss ) {
					Free_Library_Settings_Lock::lose_current();
					$database->active = true;
				} else {
					$foreign = new wpdb( $database->images );
					wpdb::bind( $foreign );
				}
				return array(
					'access_token'  => 'fixture-loss-access',
					'refresh_token' => 'fixture-loss-rotated',
					'expires_in'    => 3600,
					'created'       => time(),
					'scope'         => 'fixture-scope-' . $loss,
					'token_type'    => 'Bearer',
				);
			};
			$result                         = $api->refresh_access_token_if_needed();
			google_refresh_assert( is_wp_error( $result ) && 'token_refresh_failed' === $result->get_error_code(), 'lost_owner_refresh_error_family' );
			if ( null !== $foreign ) {
				google_refresh_assert( $foreign === $GLOBALS['wpdb'] && array() === $foreign->queries && array() === $foreign->prepared, 'global_replacement_receives_no_foreign_sql' );
				wpdb::bind( $database );
			} else {
				google_refresh_assert( true === $database->active, 'owner_loss_preserves_caller_transaction_state' );
			}
			google_refresh_assert( is_string( $original_marker ) && ( $database->images->rows[ $provider['lock'] ] ?? null ) === $original_marker, 'lost_owner_retains_uncertain_original_lease_marker' );
			google_refresh_assert( get_transient( $provider['cache'] ) === $cache_before && array() === $GLOBALS['google_token_option_writes'] && array() === $GLOBALS['google_token_option_deletes'], 'lost_owner_has_no_publication_or_cleanup' );
			google_refresh_assert( null === google_refresh_private_client( $api ), 'lost_owner_discards_sdk_client' );
		}
	}

	foreach ( $providers as $provider ) {
		$service                = 'free_library_youtube_refresh_token' === $provider['refresh'] ? 'youtube' : 'drive';
		list( $database, $api ) = google_refresh_begin_case( $provider, $service, 'fixture-client-' . $service, 'fixture-expiring-refresh-' . $service );
		google_refresh_option_set( $provider['expires_at'], time() - 10 );
		$before_rows = $database->images->rows;
		google_refresh_assert( false === $api->is_authorized(), 'expired_is_authorized_denied' );
		google_refresh_assert( $database->images->rows === $before_rows && array() === $GLOBALS['google_token_option_writes'] && array() === $GLOBALS['google_token_option_deletes'], 'expired_is_authorized_retains_stored_state' );

		list( $database, $api ) = google_refresh_begin_case( $provider, $service, 'fixture-client-' . $service, 'fixture-to-remove-' . $service );
		google_refresh_option_remove( $provider['refresh'] );
		google_refresh_assert( null === $api->get_client(), 'unauthorized_get_client_is_null' );
		google_refresh_assert( null === google_refresh_private_client( $api ) && 0 === Google_Client::$instances[0]->refresh_fetches, 'unauthorized_client_not_retained_or_refreshed' );
	}

	foreach ( $providers as $provider ) {
		$service                = 'free_library_youtube_refresh_token' === $provider['refresh'] ? 'youtube' : 'drive';
		list( $database, $api ) = google_refresh_begin_case( $provider, $service, 'fixture-client-before-' . $service, 'fixture-context-refresh-' . $service );
		$first_url              = $api->get_auth_url();
		$first_client           = google_refresh_private_client( $api );
		google_refresh_option_set( 'free_library_google_oauth_client_id', 'fixture-client-after-' . $service );
		$second_url    = $api->get_auth_url();
		$second_client = google_refresh_private_client( $api );
		google_refresh_assert( is_string( $first_url ) && is_string( $second_url ) && $first_client instanceof Google_Client && $second_client instanceof Google_Client && $first_client !== $second_client, 'credential_context_rebuilds_client' );
		google_refresh_assert( 'fixture-client-after-' . $service === $second_client->client_id && $provider['scopes'] === $second_client->scopes, 'rebuilt_client_uses_current_credentials_and_scopes' );
		google_refresh_assert( 0 === $second_client->refresh_fetches && 0 === $second_client->auth_fetches, 'client_rebuild_is_lazy' );
	}

	foreach ( $providers as $provider ) {
		$service                = 'free_library_youtube_refresh_token' === $provider['refresh'] ? 'youtube' : 'drive';
		list( $database, $api ) = google_refresh_begin_case( $provider, $service, 'fixture-client-' . $service, 'fixture-callback-old-' . $service );
		$before_clients         = count( Google_Client::$instances );
		$before_rows            = $database->images->rows;
		google_refresh_assert( false === $api->handle_oauth_callback( 'fixture-code' ), 'callback_without_scope_refused' );
		google_refresh_assert( count( Google_Client::$instances ) === $before_clients && array() === $GLOBALS['google_token_option_writes'] && array() === $GLOBALS['google_token_option_deletes'] && $database->images->rows === $before_rows, 'callback_without_scope_has_no_sdk_or_option_mutation' );

		$scope = Free_Library_Settings_Lock::acquire();
		google_refresh_assert( $scope instanceof Free_Library_Settings_Lock, 'callback_scope_acquired' );
		$new_refresh                 = 'fixture-callback-new-' . $service;
		$callback_created            = time();
		Google_Client::$auth_handler = static function () use ( $service, $new_refresh, $callback_created ): array {
			return array(
				'access_token'             => 'fixture-callback-access-' . $service,
				'refresh_token'            => $new_refresh,
				'refresh_token_expires_in' => 7200,
				'expires_in'               => 3600,
				'created'                  => $callback_created,
				'scope'                    => 'fixture-scope-' . $service,
				'token_type'               => 'Bearer',
				'fixture_extra'            => 'discard-from-cache',
			);
		};
		google_refresh_assert( true === $api->handle_oauth_callback( 'fixture-code' ), 'callback_with_current_scope_publishes' );
		google_refresh_assert( Free_Library_Settings_Lock::current() === $scope && get_option( $provider['refresh'] ) === $new_refresh, 'callback_preserves_caller_scope_and_rotation' );
		google_refresh_assert( 1 === Google_Client::$instances[0]->auth_fetches && ! array_key_exists( 'refresh_token', Google_Client::$instances[0]->access_token ), 'callback_uses_access_only_sdk_token' );
		$callback_cache = Free_Library_Google_Token_Coordinator::get_cached_access_token( $service );
		google_refresh_assert(
			array(
				'access_token' => 'fixture-callback-access-' . $service,
				'expires_in'   => 3600,
				'created'      => $callback_created,
				'scope'        => 'fixture-scope-' . $service,
				'token_type'   => 'Bearer',
			) === $callback_cache,
			'callback_public_cache_has_exact_access_allowlist'
		);
		foreach ( $GLOBALS['google_token_option_writes'] as $write ) {
			google_refresh_assert( $scope === $write['scope'] && true === $write['scope_current'], 'callback_metadata_published_under_caller_scope' );
		}
		$scope->release();
		google_refresh_assert( null === Free_Library_Settings_Lock::current(), 'callback_caller_releases_scope' );

		list( $database, $api ) = google_refresh_begin_case( $provider, $service, 'fixture-client-' . $service, 'fixture-callback-drift-old-' . $service );
		$scope                  = Free_Library_Settings_Lock::acquire();
		$foreign_refresh        = 'fixture-callback-foreign-' . $service;
		$foreign_expiry         = time() + 86400;
		$foreign_client_id      = 'fixture-callback-foreign-client-' . $service;
		$foreign_cache          = array(
			'access_token' => 'fixture-callback-foreign-access-' . $service,
			'expires_in'   => 3600,
			'created'      => time(),
			'scope'        => 'fixture-foreign-scope',
			'token_type'   => 'Bearer',
		);
		$GLOBALS['google_token_transients'][ $provider['cache'] ] = $foreign_cache;
		Google_Client::$auth_handler                              = static function () use ( $provider, $service, $foreign_refresh, $foreign_expiry, $foreign_client_id, $foreign_cache ): array {
			google_refresh_option_set( $provider['refresh'], $foreign_refresh );
			google_refresh_option_set( $provider['client_id'], $foreign_client_id );
			google_refresh_option_set( $provider['expires_at'], $foreign_expiry );
			$GLOBALS['google_token_transients'][ $provider['cache'] ] = $foreign_cache;
			return array(
				'access_token'  => 'fixture-callback-inflight-access-' . $service,
				'refresh_token' => 'fixture-callback-inflight-refresh-' . $service,
				'expires_in'    => 3600,
				'created'       => time(),
				'scope'         => 'fixture-scope-' . $service,
				'token_type'    => 'Bearer',
			);
		};
		google_refresh_assert( false === $api->handle_oauth_callback( 'fixture-code' ), 'drifted_callback_refused' );
		google_refresh_assert( get_option( $provider['refresh'] ) === $foreign_refresh && get_option( $provider['client_id'] ) === $foreign_client_id && get_option( $provider['expires_at'] ) === $foreign_expiry && get_transient( $provider['cache'] ) === $foreign_cache, 'drifted_callback_preserves_foreign_token_metadata_and_cache' );
		google_refresh_assert( 1 === Google_Client::$instances[0]->auth_fetches && array() === $GLOBALS['google_token_option_writes'] && array() === $GLOBALS['google_token_option_deletes'] && null === google_refresh_private_client( $api ), 'drifted_callback_executes_once_without_publication_and_discards_client' );
		$scope->release();
	}

	// A fresh authorization-code grant without refresh_token_expires_in must
	// replace stale expiry metadata from an earlier Testing-status grant.
	foreach ( $providers as $provider ) {
		$service                 = 'free_library_youtube_refresh_token' === $provider['refresh'] ? 'youtube' : 'drive';
		list( $database, $api )  = google_refresh_begin_case( $provider, $service, 'fixture-client-' . $service, 'fixture-callback-expiry-old-' . $service );
		$stale_expiry            = time() + 86400;
		google_refresh_option_set( $provider['expires_at'], $stale_expiry );
		$scope = Free_Library_Settings_Lock::acquire();
		google_refresh_assert( $scope instanceof Free_Library_Settings_Lock, 'expiry_callback_scope_acquired' );
		$expiry_created = time();
		Google_Client::$auth_handler = static function () use ( $service, $expiry_created ): array {
			return array(
				'access_token'  => 'fixture-callback-expiry-access-' . $service,
				'refresh_token' => 'fixture-callback-expiry-refresh-' . $service,
				'expires_in'    => 3600,
				'created'       => $expiry_created,
				'scope'         => 'fixture-expiry-scope-' . $service,
				'token_type'    => 'Bearer',
			);
		};
		google_refresh_assert( true === $api->handle_oauth_callback( 'fixture-code' ), 'expiry_callback_publishes_without_new_expiry' );
		google_refresh_assert( false === get_option( $provider['expires_at'] ), 'code_grant_without_expiry_removes_stale_refresh_expiry' );
		google_refresh_assert( array() !== $GLOBALS['google_token_option_deletes'] && in_array( $provider['expires_at'], array_column( $GLOBALS['google_token_option_deletes'], 'name' ), true ), 'code_grant_expiry_cleanup_records_deletion' );
		$scope->release();

		// A silent refresh that omits the expiry keeps the stored expiry untouched.
		list( $database, $api ) = google_refresh_begin_case( $provider, $service, 'fixture-client-' . $service, 'fixture-silent-expiry-old-' . $service );
		$retained_expiry        = time() + 86400;
		google_refresh_option_set( $provider['expires_at'], $retained_expiry );
		$silent_created = time();
		Google_Client::$refresh_handler = static function () use ( $service, $silent_created ): array {
			return array(
				'access_token'  => 'fixture-silent-expiry-access-' . $service,
				'refresh_token' => 'fixture-silent-expiry-refresh-' . $service,
				'expires_in'    => 3600,
				'created'       => $silent_created,
				'scope'         => 'fixture-silent-scope-' . $service,
				'token_type'    => 'Bearer',
			);
		};
		$silent_result = $api->refresh_access_token_if_needed();
		google_refresh_assert( is_array( $silent_result ) && $retained_expiry === get_option( $provider['expires_at'] ), 'silent_refresh_without_expiry_preserves_existing_expiry' );
	}

	foreach ( $providers as $provider ) {
		$service                = 'free_library_youtube_refresh_token' === $provider['refresh'] ? 'youtube' : 'drive';
		list( $database, $api ) = google_refresh_begin_case( $provider, $service, 'fixture-client-' . $service, 'fixture-deauthorize-refresh-' . $service );
		$scope                  = Free_Library_Settings_Lock::acquire();
		google_refresh_assert( $scope instanceof Free_Library_Settings_Lock, 'deauthorize_scope_acquired' );
		$GLOBALS['google_token_option_delete_failures'][ $provider['refresh'] ] = 'refuse';
		$result = $api->deauthorize();
		google_refresh_assert( false === $result, 'deauthorize_propagates_clear_failure' );
		google_refresh_assert( 1 === count( $GLOBALS['google_token_option_deletes'] ) && $provider['refresh'] === $GLOBALS['google_token_option_deletes'][0]['name'], 'deauthorize_does_not_retry_clear' );
		google_refresh_assert( 1 === Google_Client::$instances[0]->revoke_calls && null === google_refresh_private_client( $api ), 'deauthorize_revokes_once_and_discards_client' );
		google_refresh_assert( get_option( $provider['refresh'] ) === 'fixture-deauthorize-refresh-' . $service, 'deauthorize_failure_retains_unconfirmed_option' );
		google_refresh_assert( Free_Library_Settings_Lock::current() === $scope, 'deauthorize_preserves_caller_scope' );
		$scope->release();
	}

	foreach ( $providers as $provider ) {
		$service = 'free_library_youtube_refresh_token' === $provider['refresh'] ? 'youtube' : 'drive';
		foreach ( array( 'context_change', 'owner_loss' ) as $drift ) {
			list( $database, $api ) = google_refresh_begin_case( $provider, $service, 'fixture-deauthorize-client-' . $service, 'fixture-deauthorize-owned-refresh-' . $service );
			$scope                  = Free_Library_Settings_Lock::acquire();
			google_refresh_assert( $scope instanceof Free_Library_Settings_Lock, 'drifted_deauthorize_scope_acquired' );
			$foreign_refresh               = 'fixture-deauthorize-foreign-refresh-' . $service;
			$foreign_client                = 'fixture-deauthorize-foreign-client-' . $service;
			$foreign_expiry                = time() + 86400;
			$foreign_cache                 = array(
				'access_token' => 'fixture-deauthorize-foreign-access-' . $service,
				'expires_in'   => 3600,
				'created'      => time(),
				'scope'        => 'fixture-deauthorize-foreign-scope',
				'token_type'   => 'Bearer',
			);
			Google_Client::$revoke_handler = static function () use ( $provider, $service, $drift, $foreign_refresh, $foreign_client, $foreign_expiry, $foreign_cache ): void {
				$GLOBALS['google_token_transients'][ $provider['cache'] ] = $foreign_cache;
				if ( 'context_change' === $drift ) {
					google_refresh_option_set( 'free_library_google_oauth_client_id', 'fixture-deauthorize-client-changed-' . $service );
					google_refresh_option_set( $provider['refresh'], $foreign_refresh );
					google_refresh_option_set( $provider['client_id'], $foreign_client );
					google_refresh_option_set( $provider['expires_at'], $foreign_expiry );
					return;
				}
				Free_Library_Settings_Lock::lose_current();
			};
			$rows_before                   = $database->images->rows;
			$result                        = $api->deauthorize();
			google_refresh_assert( false === $result || is_wp_error( $result ), 'drifted_deauthorize_reports_wrapper_failure' );
			google_refresh_assert( 1 === Google_Client::$instances[0]->revoke_calls && null === google_refresh_private_client( $api ), 'drifted_deauthorize_revokes_once_and_discards_client' );
			google_refresh_assert( array() === $GLOBALS['google_token_option_writes'] && array() === $GLOBALS['google_token_option_deletes'], 'drifted_deauthorize_has_no_late_option_cleanup' );
			google_refresh_assert( get_transient( $provider['cache'] ) === $foreign_cache, 'drifted_deauthorize_preserves_replacement_cache' );
			if ( 'context_change' === $drift ) {
				google_refresh_assert( get_option( 'free_library_google_oauth_client_id' ) === 'fixture-deauthorize-client-changed-' . $service, 'deauthorize_context_change_retained' );
				google_refresh_assert( get_option( $provider['refresh'] ) === $foreign_refresh && get_option( $provider['client_id'] ) === $foreign_client && get_option( $provider['expires_at'] ) === $foreign_expiry, 'deauthorize_preserves_replacement_token_and_metadata' );
				google_refresh_assert( Free_Library_Settings_Lock::current() === $scope, 'deauthorize_context_drift_preserves_caller_scope' );
			} else {
				google_refresh_assert( $database->images->rows === $rows_before && null === Free_Library_Settings_Lock::current(), 'deauthorize_owner_loss_retains_exact_options' );
			}
			if ( null !== Free_Library_Settings_Lock::current() ) {
				google_refresh_assert( Free_Library_Settings_Lock::current() === $scope, 'deauthorize_keeps_original_scope_current' );
			}
			$scope->release();
		}
	}

	foreach ( $providers as $provider ) {
		$service                = 'free_library_google_drive_refresh_token' === $provider['refresh'] ? 'drive' : 'youtube';
		list( $database, $api ) = google_refresh_begin_case( $provider, $service, 'fixture-orphan-client-' . $service, 'fixture-orphan-refresh-' . $service );
		google_refresh_option_remove( 'free_library_google_oauth_client_id' );
		google_refresh_option_remove( 'free_library_google_oauth_client_secret' );
		$scope = Free_Library_Settings_Lock::acquire();
		google_refresh_assert( $scope instanceof Free_Library_Settings_Lock, 'orphan_deauthorize_scope_acquired' );
		$result = $api->deauthorize();
		google_refresh_assert( true === $result, 'orphan_deauthorize_returns_verified_clear_result' );
		$provider_calls = 0;
		foreach ( Google_Client::$instances as $client ) {
			$provider_calls += $client->revoke_calls + $client->refresh_fetches + $client->auth_fetches;
		}
		google_refresh_assert( 0 === $provider_calls, 'orphan_deauthorize_makes_no_provider_call' );
		google_refresh_assert( array( $provider['refresh'], $provider['client_id'], $provider['expires_at'] ) === array_column( $GLOBALS['google_token_option_deletes'], 'name' ), 'orphan_deauthorize_clears_only_local_token_options' );
		google_refresh_assert( ! isset( $database->images->rows[ $provider['refresh'] ] ) && ! isset( $database->images->rows[ $provider['client_id'] ] ) && ! isset( $database->images->rows[ $provider['expires_at'] ] ), 'orphan_deauthorize_removes_local_state' );
		google_refresh_assert( Free_Library_Settings_Lock::current() === $scope, 'orphan_deauthorize_preserves_caller_scope' );
		$scope->release();
	}

	// OAuth client secrets, refresh tokens and their metadata are private
	// options and must never join the autoloaded alloptions cache.
	google_refresh_assert( array() !== $GLOBALS['google_token_option_autoload'], 'secret_option_writes_were_observed' );
	foreach ( $GLOBALS['google_token_option_autoload'] as $autoload_value ) {
		google_refresh_assert( false === $autoload_value, 'google_secret_option_writes_are_not_autoloaded' );
	}
} catch ( Throwable $error ) {
	$failure = $error;
} finally {
	Free_Library_Settings_Lock::reset();
	if ( $initial_db instanceof wpdb ) {
		wpdb::bind( $initial_db );
	}
	Google_Client::$refresh_handler = null;
	Google_Client::$auth_handler    = null;
	Google_Client::$revoke_handler  = null;
	Google_Client::$instances       = array();
	Google_Client::$default_expired = true;
	if ( null !== $temp_root ) {
		$autoload   = $temp_root . '/vendor/autoload.php';
		$vendor_dir = $temp_root . '/vendor';
		if ( file_exists( $autoload ) ) {
			unlink( $autoload );
		}
		if ( is_dir( $vendor_dir ) ) {
			rmdir( $vendor_dir );
		}
		if ( is_dir( $temp_root ) ) {
			rmdir( $temp_root );
		}
		$cleanup_ok = ! file_exists( $temp_root );
	}
}
if ( null !== $failure ) {
	throw $failure;
}
google_refresh_assert( $cleanup_ok, 'private_tempdir_cleanup' );

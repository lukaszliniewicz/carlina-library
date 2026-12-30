<?php

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/' );

$GLOBALS['settings_test_options']                = array(
	'free_library_page_id'                               => 7,
	'free_library_items_per_page'                        => 24,
	'free_library_catalogue_visibility'                  => 'public',
	'free_library_access_visibility'                     => 'public',
	'free_library_google_oauth_client_id'                => 'client-old',
	'free_library_google_oauth_client_secret'            => 'shared-secret',
	'free_library_google_drive_client_id'                => 'client-old',
	'free_library_google_drive_client_secret'            => 'drive-secret',
	'free_library_youtube_client_id'                     => 'client-old',
	'free_library_youtube_client_secret'                 => 'youtube-secret',
	'free_library_google_api_key'                        => 'books-secret',
	'free_library_google_drive_refresh_token'            => 'drive-token',
	'free_library_youtube_refresh_token'                 => 'youtube-token',
	'free_library_google_drive_token_client_id'          => 'client-old',
	'free_library_youtube_token_client_id'               => 'client-old',
	'free_library_google_drive_refresh_token_expires_at' => time() + 3600,
	'free_library_youtube_refresh_token_expires_at'      => time() + 3600,
	'free_library_encryption_key'                        => '',
	'free_library_recommendation_settings'               => array(
		'enabled'      => false,
		'label'        => 'Editorial selection',
		'curator_name' => '',
		'show_note'    => true,
	),
);
$GLOBALS['settings_test_events']                 = array();
$GLOBALS['settings_test_logged_in']              = true;
$GLOBALS['settings_test_manage_options']         = true;
$GLOBALS['settings_test_localization_ready']     = false;
$GLOBALS['settings_test_update_failure']         = false;
$GLOBALS['settings_test_add_failure']            = false;
$GLOBALS['settings_test_trace_reads']            = false;
$GLOBALS['settings_test_lock_acquired']          = false;
$GLOBALS['settings_test_lock_held']              = false;
$GLOBALS['settings_test_lock_busy']              = false;
$GLOBALS['settings_test_provider_instances']     = array(
	'drive'   => 0,
	'youtube' => 0,
);
$GLOBALS['settings_test_provider_lock_states']   = array();
$GLOBALS['settings_test_callback_calls']         = 0;
$GLOBALS['settings_test_deauthorize_calls']      = 0;
$GLOBALS['settings_test_nested_callback']        = false;
$GLOBALS['settings_test_nested_callback_result'] = null;
$GLOBALS['settings_test_clear_calls']            = array();
$GLOBALS['settings_test_clear_lock_states']      = array();
$GLOBALS['settings_test_routes']                 = array();
$GLOBALS['settings_test_hook']                   = null;
$GLOBALS['settings_test_page_queries']           = array();
$GLOBALS['settings_test_pages']                  = array(
	(object) array(
		'ID'           => 7,
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_title'   => '<b>Library</b>',
		'post_content' => '[free_library]',
	),
	(object) array(
		'ID'           => 8,
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_title'   => 'Other',
		'post_content' => '',
	),
);

class Settings_Test_Error {
	public $code;
	public $message;
	public $data;

	public function __construct( $code, $message = '', $data = array() ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
	}

	public function get_error_code() {
		return $this->code; }
	public function get_error_message() {
		return $this->message; }
	public function get_error_data() {
		return $this->data; }
}

class WP_Error extends Settings_Test_Error {}

function is_wp_error( $value ) {
	return $value instanceof WP_Error; }
function __( $text, $domain = '' ) {
	unset( $domain );
	return (string) $text; }
function is_user_logged_in() {
	return (bool) $GLOBALS['settings_test_logged_in']; }
function current_user_can( $capability ) {
	return 'manage_options' === $capability && (bool) $GLOBALS['settings_test_manage_options']; }
function get_current_blog_id() {
	return 1; }
function wp_salt( $scheme = 'auth' ) {
	unset( $scheme );
	return 'settings-test-salt'; }
function wp_json_encode( $value ) {
	return json_encode( $value ); }
function wp_generate_password( $length, $special = true ) {
	unset( $special );
	return str_repeat( 'K', (int) $length ); }
/**
 * Invoke one explicitly selected synthetic WordPress boundary callback.
 *
 * @param string $event Boundary category.
 * @param string $name Option or provider selector when relevant.
 * @return void
 */
function settings_test_inject( $event, $name = '' ) {
	$hook = $GLOBALS['settings_test_hook'];
	if ( is_callable( $hook ) ) {
		$hook( $event, $name );
	}
}
function get_option( $name, $default = false ) {
	if ( $GLOBALS['settings_test_trace_reads'] ) {
		$GLOBALS['settings_test_events'][] = array( 'read', $name );
	}
	$value = array_key_exists( $name, $GLOBALS['settings_test_options'] ) ? $GLOBALS['settings_test_options'][ $name ] : $default;
	settings_test_inject( 'read', $name );
	return $value;
}
function wp_cache_delete( $key, $group = '' ) {
	$GLOBALS['settings_test_events'][] = array( 'cache', $key, $group );
	settings_test_inject( 'cache', $key );
	return true;
}
function update_option( $name, $value, $autoload = null ) {
	$GLOBALS['settings_test_events'][] = array( 'update', $name, $value, $autoload );
	if ( true === $GLOBALS['settings_test_update_failure'] || $name === $GLOBALS['settings_test_update_failure'] ) {
		return false;
	}
	$GLOBALS['settings_test_options'][ $name ] = $value;
	settings_test_inject( 'write', $name );
	return true;
}
function delete_option( $name ) {
	$GLOBALS['settings_test_events'][] = array( 'delete', $name );
	unset( $GLOBALS['settings_test_options'][ $name ] );
	settings_test_inject( 'delete', $name );
	return true;
}
function add_option( $name, $value, $deprecated = '', $autoload = null ) {
	unset( $deprecated, $autoload );
	$GLOBALS['settings_test_events'][] = array( 'add', $name, $value );
	if ( $GLOBALS['settings_test_add_failure'] || array_key_exists( $name, $GLOBALS['settings_test_options'] ) ) {
		return false;
	}
	$GLOBALS['settings_test_options'][ $name ] = $value;
	settings_test_inject( 'write', $name );
	return true;
}
function get_pages( $args = array() ) {
	$GLOBALS['settings_test_page_queries'][] = $args;
	settings_test_inject( 'pages' );
	return $GLOBALS['settings_test_pages']; }
function get_post( $id ) {
	foreach ( $GLOBALS['settings_test_pages'] as $page ) {
		if ( (int) $page->ID === (int) $id ) {
			return $page;
		}
	}
	return null;
}
function has_shortcode( $content, $tag ) {
	return false !== strpos( (string) $content, '[' . $tag ); }
function wp_strip_all_tags( $value ) {
	return strip_tags( (string) $value ); }
function admin_url( $path = '' ) {
	return 'https://example.test/wp-admin/' . ltrim( (string) $path, '/' ); }
function free_library_get_catalogue_url() {
	return 'https://example.test/library/'; }
function free_library_localization_migration_ready() {
	return (bool) $GLOBALS['settings_test_localization_ready']; }
function free_library_bump_public_cache_version() {
	$GLOBALS['settings_test_events'][] = array( 'cache_bump' );
	settings_test_inject( 'cache_bump' );
	return 'next'; }
spl_autoload_register(
	static function ( $class ) {
		if ( 'Google_Client' === $class ) {
			eval( 'class Google_Client {}' );
		}
	}
);

final class Settings_Test_WPDB {
	public $prefix  = 'wp_';
	public $queries = array();

	public function prepare( $query, ...$args ) {
		return $query . '|' . implode( '|', array_map( 'strval', $args ) );
	}

	public function get_var( $query ) {
		$this->queries[] = (string) $query;
		if ( false !== strpos( (string) $query, 'GET_LOCK' ) ) {
			if ( $GLOBALS['settings_test_lock_busy'] || $GLOBALS['settings_test_lock_held'] ) {
				$GLOBALS['settings_test_events'][] = array( 'lock_busy' );
				return 0;
			}
			$GLOBALS['settings_test_events'][]      = array( 'lock' );
			$GLOBALS['settings_test_lock_acquired'] = true;
			$GLOBALS['settings_test_lock_held']     = true;
		}
		if ( false !== strpos( (string) $query, 'RELEASE_LOCK' ) ) {
			$GLOBALS['settings_test_lock_held'] = false;
		}
		return 1;
	}
}

$GLOBALS['wpdb'] = new Settings_Test_WPDB();

/**
 * Keep settings-command behavior isolated from the real lock protocol fixture.
 */
final class Free_Library_Settings_Lock {
	/**
	 * Current synthetic command owner.
	 *
	 * @var self|null
	 */
	private static ?self $held = null;

	/**
	 * Captured synthetic database.
	 *
	 * @var Settings_Test_WPDB
	 */
	private Settings_Test_WPDB $database;

	/**
	 * Capture one admitted synthetic command.
	 *
	 * @param Settings_Test_WPDB $database Synthetic database.
	 */
	private function __construct( Settings_Test_WPDB $database ) {
		$this->database = $database;
	}

	/**
	 * Admit a synthetic zero-wait command using the existing event double.
	 *
	 * @return self|string Command handle, busy or unavailable.
	 */
	public static function acquire(): self|string {
		if ( null !== self::$held ) {
			$GLOBALS['settings_test_events'][] = array( 'lock_busy' );
			return 'busy';
		}
		$database = $GLOBALS['wpdb'] ?? null;
		if ( ! $database instanceof Settings_Test_WPDB ) {
			return 'unavailable';
		}
		if ( 1 !== $database->get_var( $database->prepare( 'SELECT GET_LOCK(%s, %d)', 'synthetic-settings', 0 ) ) ) {
			return 'busy';
		}
		self::$held = new self( $database );
		return self::$held;
	}

	/**
	 * Return the current synthetic owner.
	 *
	 * @return self|null Current owner, if still held.
	 */
	public static function current(): ?self {
		return null !== self::$held && self::$held->is_current() ? self::$held : null;
	}

	/**
	 * Prove the synthetic owner used by settings-command assertions.
	 *
	 * @return bool Whether the captured command remains current.
	 */
	public function is_current(): bool {
		return self::$held === $this && ( $GLOBALS['wpdb'] ?? null ) === $this->database && $GLOBALS['settings_test_lock_held'];
	}

	/**
	 * Release only the admitted synthetic command once.
	 *
	 * @return void
	 */
	public function release(): void {
		if ( self::$held !== $this ) {
			return;
		}
		$this->database->get_var( $this->database->prepare( 'SELECT RELEASE_LOCK(%s)', 'synthetic-settings' ) );
		self::$held = null;
	}
}

final class Free_Library_Recommendations {
	public static function settings() {
		return get_option(
			'free_library_recommendation_settings',
			array(
				'enabled'      => false,
				'label'        => 'Editorial selection',
				'curator_name' => '',
				'show_note'    => true,
			)
		); }
	public static function sanitize_settings( $value ) {
		return array(
			'enabled'      => ! empty( $value['enabled'] ),
			'label'        => isset( $value['label'] ) ? trim( strip_tags( (string) $value['label'] ) ) : '',
			'curator_name' => isset( $value['curator_name'] ) ? trim( strip_tags( (string) $value['curator_name'] ) ) : '',
			'show_note'    => ! empty( $value['show_note'] ),
		);
	}
}

final class Free_Library_Google_OAuth_Credentials {
	public static function get_client_credentials( $service ) {
		$shared = array(
			'client_id'     => (string) get_option( 'free_library_google_oauth_client_id', '' ),
			'client_secret' => (string) get_option( 'free_library_google_oauth_client_secret', '' ),
		);
		if ( '' !== $shared['client_id'] && '' !== $shared['client_secret'] ) {
			$shared['source'] = 'shared';
			return $shared;
		}
		$prefix = 'youtube' === $service ? 'youtube' : 'google_drive';
		return array(
			'client_id'     => (string) get_option( 'free_library_' . $prefix . '_client_id', '' ),
			'client_secret' => (string) get_option( 'free_library_' . $prefix . '_client_secret', '' ),
			'source'        => $prefix,
		);
	}
	public static function token_matches_current_credentials( $service ) {
		unset( $service );
		return true; }
	public static function get_refresh_token_expires_at( $service ) {
		return (int) get_option( 'youtube' === $service ? 'free_library_youtube_refresh_token_expires_at' : 'free_library_google_drive_refresh_token_expires_at', 0 ); }
	public static function clear_token( $service, ?Free_Library_Settings_Lock $owner = null ) {
		$owner = $owner ?? Free_Library_Settings_Lock::current();
		if ( null === $owner || ! $owner->is_current() ) {
			return false;
		}
		$GLOBALS['settings_test_clear_calls'][]       = $service;
		$GLOBALS['settings_test_clear_lock_states'][] = (bool) $GLOBALS['settings_test_lock_held'];
		delete_option( 'youtube' === $service ? 'free_library_youtube_refresh_token' : 'free_library_google_drive_refresh_token' );
		if ( ! $owner->is_current() ) {
			return false;
		}
		delete_option( 'youtube' === $service ? 'free_library_youtube_token_client_id' : 'free_library_google_drive_token_client_id' );
		if ( ! $owner->is_current() ) {
			return false;
		}
		delete_option( 'youtube' === $service ? 'free_library_youtube_refresh_token_expires_at' : 'free_library_google_drive_refresh_token_expires_at' );
		if ( ! $owner->is_current() ) {
			return false;
		}
		return true;
	}
	public static function migrate_to_shared_credentials( $service, ?Free_Library_Settings_Lock $owner = null ) {
		settings_test_inject( 'migration', $service );
		return null !== $owner && $owner->is_current(); }
}

final class Settings_Test_Provider {
	public $service;
	public function __construct( $service ) {
		$this->service = $service;
		++$GLOBALS['settings_test_provider_instances'][ $service ];
		$GLOBALS['settings_test_provider_lock_states'][] = (bool) $GLOBALS['settings_test_lock_held'];
	}
	public function get_auth_url() {
		return 'https://accounts.google.example/authorize'; }
	public function handle_oauth_callback( $code ) {
		++$GLOBALS['settings_test_callback_calls'];
		$GLOBALS['settings_test_events'][] = array( 'callback', (bool) $GLOBALS['settings_test_lock_held'], (string) $code );
		if ( 'fail' === $code ) {
			return false;
		}
		update_option( 'youtube' === $this->service ? 'free_library_youtube_refresh_token' : 'free_library_google_drive_refresh_token', 'callback-token' );
		settings_test_inject( 'provider_callback', $this->service );
		return true;
	}
	public function deauthorize() {
		++$GLOBALS['settings_test_deauthorize_calls'];
		$GLOBALS['settings_test_events'][] = array( 'deauthorize', (bool) $GLOBALS['settings_test_lock_held'] );
		if ( $GLOBALS['settings_test_nested_callback'] ) {
			$GLOBALS['settings_test_nested_callback_result'] = Free_Library_Settings_Service::complete_google_authorization( $this->service, 'nested-callback' );
		}
		$result = true === Free_Library_Google_OAuth_Credentials::clear_token( $this->service );
		settings_test_inject( 'provider_disconnect', $this->service );
		return $result;
	}
}
final class Settings_Test_Request {
	private $params;

	public function __construct( $params ) {
		$this->params = $params; }
	public function get_json_params() {
		return $this->params; }
}
final class Free_Library_Google_Drive_API {
	public static function instance() {
		return new Settings_Test_Provider( 'drive' ); }
}
final class Free_Library_YouTube_API {
	public static function instance() {
		return new Settings_Test_Provider( 'youtube' ); }
}
final class Free_Library_Local_Storage {
	public function __construct( $initialize_storage = true ) {
		unset( $initialize_storage ); }
	public function protected_root_status(): array {
		return array(
			'path'   => '/srv/library-private',
			'ready'  => false,
			'reason' => 'parent_not_writable',
		); }
}

class WP_REST_Controller {}
class WP_REST_Server {
	const READABLE  = 'GET';
	const CREATABLE = 'POST';
}
class WP_REST_Response {
	public $data;
	public $status;
	public $headers = array();
	public function __construct( $data = null, $status = 200 ) {
		$this->data   = $data;
		$this->status = $status; }
	public function header( $name, $value ) {
		$this->headers[ $name ] = $value; }
}
final class Free_Library_REST_API {
	public static function instance() {
		return new self(); }
	public function get_namespace() {
		return 'free-library/v1'; }
}
function register_rest_route( $namespace, $route, $definitions ) {
	$GLOBALS['settings_test_routes'][ $namespace . $route ] = $definitions; }
function rest_convert_error_to_response( $error ) {
	$data = $error->get_error_data();
	return new WP_REST_Response(
		array(
			'code'    => $error->get_error_code(),
			'message' => $error->get_error_message(),
		),
		is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 500
	);
}

require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-settings-service.php';
require_once dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-settings-controller.php';

$GLOBALS['settings_test_assertions'] = 0;
function settings_test_assert( $condition, $message ) {
	++$GLOBALS['settings_test_assertions'];
	if ( ! $condition ) {
		fwrite( STDERR, 'FAIL: ' . $message . "\n" );
		exit( 1 ); }
}
function settings_test_error( $value, $code ) {
	return is_wp_error( $value ) && $value->get_error_code() === $code; }
function settings_test_reset_events() {
	$GLOBALS['settings_test_events'] = array(); }

$GLOBALS['settings_test_logged_in'] = false;
settings_test_assert( settings_test_error( Free_Library_Settings_Service::read(), 'rest_not_logged_in' ), 'anonymous settings read is denied' );
$GLOBALS['settings_test_logged_in']      = true;
$GLOBALS['settings_test_manage_options'] = false;
settings_test_assert( settings_test_error( Free_Library_Settings_Service::read(), 'rest_forbidden' ), 'non-admin settings read is denied' );
$GLOBALS['settings_test_manage_options'] = true;

settings_test_reset_events();
$snapshot = Free_Library_Settings_Service::read();
settings_test_assert( is_array( $snapshot ) && preg_match( '/\A[0-9a-f]{64}\z/', $snapshot['revision'] ), 'snapshot revision is an opaque hex fingerprint' );
settings_test_assert( ! isset( $snapshot['values']['google_api_key'] ) && ! isset( $snapshot['values']['google_oauth_client_secret'] ), 'snapshot values omit raw secrets' );
settings_test_assert( true === $snapshot['secrets']['google_api_key'] && false === $snapshot['secrets']['encryption_key'], 'snapshot exposes only secret presence flags' );
settings_test_assert( true === $snapshot['status']['google_client_available'], 'Google client availability may use Composer autoloading' );
settings_test_assert( array( 'path' => '/srv/library-private', 'ready' => false, 'reason' => 'parent_not_writable' ) === $snapshot['status']['protected_media'], 'the settings status reports the protected media root and why it is unusable' );
settings_test_assert( array( 'google_api_key', 'google_oauth_client_secret', 'google_drive_client_secret', 'youtube_client_secret', 'encryption_key' ) === array_keys( $snapshot['secrets'] ), 'snapshot secret flags use the exact public key set' );
settings_test_assert( array() === $GLOBALS['settings_test_events'] && 0 === $GLOBALS['settings_test_provider_instances']['drive'] && 0 === $GLOBALS['settings_test_provider_instances']['youtube'], 'GET performs no writes or provider construction' );
$page_query = end( $GLOBALS['settings_test_page_queries'] );
settings_test_assert( is_array( $page_query ) && 200 === ( $page_query['number'] ?? null ) && false === ( $page_query['hierarchical'] ?? null ), 'page choices bound the query itself instead of truncating fetched rows' );

$retired = Free_Library_Settings_Service::update(
	array(
		'expected_revision' => $snapshot['revision'],
		'changes'           => array( 'items_per_page' => 25 ),
	)
);
settings_test_assert( settings_test_error( $retired, 'invalid_settings_field' ), 'a retired items_per_page change is rejected as an unknown field' );
settings_test_assert( 24 === get_option( 'free_library_items_per_page' ), 'a stored items_per_page option is left untouched' );
settings_test_assert( ! array_key_exists( 'items_per_page', $snapshot['values'] ), 'the retired items_per_page field is absent from the settings snapshot' );

settings_test_assert( false === $snapshot['values']['reading_apps_enabled'], 'reading apps are off until an administrator turns them on' );
$invalid = Free_Library_Settings_Service::update(
	array(
		'expected_revision' => $snapshot['revision'],
		'changes'           => array( 'reading_apps_enabled' => 'yes' ),
	)
);
settings_test_assert( settings_test_error( $invalid, 'invalid_settings_field' ), 'the reading apps switch takes a boolean only' );
$switched = Free_Library_Settings_Service::update(
	array(
		'expected_revision' => $snapshot['revision'],
		'changes'           => array( 'reading_apps_enabled' => true ),
	)
);
settings_test_assert( is_array( $switched ) && true === $switched['values']['reading_apps_enabled'] && true === (bool) get_option( 'free_library_reading_apps_enabled' ), 'an administrator can turn reading apps on' );
$snapshot = Free_Library_Settings_Service::read();

settings_test_assert( false === $snapshot['values']['hide_catalogue_intro'], 'the catalogue has its heading and description until an administrator leaves them out' );
$switched = Free_Library_Settings_Service::update(
	array(
		'expected_revision' => $snapshot['revision'],
		'changes'           => array( 'hide_catalogue_intro' => true ),
	)
);
settings_test_assert( is_array( $switched ) && true === $switched['values']['hide_catalogue_intro'] && true === (bool) get_option( 'free_library_hide_catalogue_intro' ), 'an administrator can leave out the heading and description' );
$snapshot = Free_Library_Settings_Service::read();

// Accounts can be looked after here, for what follows; the real rules have their own test.
if ( ! class_exists( 'Free_Library_Invitations', false ) ) {
	/** Invitations that there can be. */
	class Free_Library_Invitations {
		public static function available(): bool {
			return true; }
		public static function is_enabled(): bool {
			return false; }
	}
}
if ( ! class_exists( 'Free_Library_Accounts', false ) ) {
	/** Accounts that are looked after as the option says. */
	class Free_Library_Accounts {
		public static function are_looked_after(): bool {
			return 'on' === get_option( 'free_library_accounts_here', '' ); }
	}
}
foreach ( array( 'catalogue_paging', 'personal_ratings', 'accounts_here' ) as $key ) {
	$snapshot = Free_Library_Settings_Service::read();
	$as_it_is = $snapshot['values'][ $key ];
	$chosen   = Free_Library_Settings_Service::update(
		array(
			'expected_revision' => $snapshot['revision'],
			'changes'           => array( $key => $as_it_is ),
		)
	);
	settings_test_assert( is_array( $chosen ) && '' !== $as_it_is && get_option( 'free_library_' . $key ) === $as_it_is, "a choice that is the same as the default is kept, because the default can change ({$key})" );
	unset( $GLOBALS['settings_test_options'][ 'free_library_' . $key ] );
}
$snapshot = Free_Library_Settings_Service::read();

$revision = $snapshot['revision'];
$invalid  = Free_Library_Settings_Service::update(
	array(
		'expected_revision' => $revision,
		'changes'           => array( 'unknown' => true ),
	)
);
settings_test_assert( settings_test_error( $invalid, 'invalid_settings_field' ), 'unknown fields are rejected' );
$invalid = Free_Library_Settings_Service::update(
	array(
		'expected_revision' => $revision,
		'changes'           => array( 'direct_upload_threshold' => '20' ),
	)
);
settings_test_assert( settings_test_error( $invalid, 'invalid_settings_field' ), 'wrong scalar types are rejected' );
$invalid = Free_Library_Settings_Service::update(
	array(
		'expected_revision' => $revision,
		'changes'           => array( 'video_stream_provider' => 'proxy' ),
	)
);
settings_test_assert( settings_test_error( $invalid, 'invalid_settings_field' ), 'provider enum values are allowlisted' );

$GLOBALS['settings_test_options']['free_library_google_api_key']             = 'keep-me';
$GLOBALS['settings_test_options']['free_library_google_oauth_client_secret'] = 'keep-shared';
$snapshot                             = Free_Library_Settings_Service::read();
$GLOBALS['settings_test_trace_reads'] = true;
settings_test_reset_events();
$saved                                = Free_Library_Settings_Service::update(
	array(
		'expected_revision' => $snapshot['revision'],
		'changes'           => array(
			'direct_upload_threshold'    => 20,
			'google_api_key'             => '',
			'google_oauth_client_secret' => '',
		),
	)
);
$GLOBALS['settings_test_trace_reads'] = false;
settings_test_assert( is_array( $saved ) && 20 === $saved['values']['direct_upload_threshold'], 'valid scalar setting is saved' );
settings_test_assert( 24 === get_option( 'free_library_items_per_page' ), 'updating other fields leaves the retired stored option untouched' );
settings_test_assert( 'keep-me' === get_option( 'free_library_google_api_key' ) && 'keep-shared' === get_option( 'free_library_google_oauth_client_secret' ), 'omitted and blank secrets preserve existing values' );
$lock_index  = false;
$cache_index = false;
$read_index  = false;
foreach ( $GLOBALS['settings_test_events'] as $index => $event ) {
	if ( 'lock' === $event[0] && false === $lock_index ) {
		$lock_index = $index;
	}
	if ( 'cache' === $event[0] && false === $cache_index ) {
		$cache_index = $index;
	}
	if ( 'read' === $event[0] && false === $read_index ) {
		$read_index = $index;
	}
}
settings_test_assert( false !== $lock_index && false !== $cache_index && false !== $read_index && $lock_index < $cache_index && $cache_index < $read_index, 'locked updates refresh option caches before the first option read' );

$GLOBALS['settings_test_pages'][] = (object) array(
	'ID'           => 9,
	'post_type'    => 'page',
	'post_status'  => 'publish',
	'post_title'   => 'Library replacement',
	'post_content' => '[free_library]',
);
$snapshot                         = Free_Library_Settings_Service::read();
settings_test_reset_events();
$page_saved = Free_Library_Settings_Service::update(
	array(
		'expected_revision' => $snapshot['revision'],
		'changes'           => array( 'page_id' => 9 ),
	)
);
settings_test_assert( is_array( $page_saved ) && 9 === $page_saved['values']['page_id'] && 'true' === get_option( 'free_library_needs_flush' ), 'page changes schedule the catalogue rewrite marker' );

$snapshot = Free_Library_Settings_Service::read();
$cleared  = Free_Library_Settings_Service::update(
	array(
		'expected_revision' => $snapshot['revision'],
		'changes'           => array(),
		'clear_secrets'     => array( 'google_api_key' ),
	)
);
settings_test_assert( is_array( $cleared ) && ! array_key_exists( 'free_library_google_api_key', $GLOBALS['settings_test_options'] ), 'explicit clear removes only the selected secret' );

$snapshot = Free_Library_Settings_Service::read();
settings_test_reset_events();
$secret_saved = Free_Library_Settings_Service::update(
	array(
		'expected_revision' => $snapshot['revision'],
		'changes'           => array( 'google_api_key' => 'new-books-secret' ),
	)
);
$secret_write = null;
foreach ( $GLOBALS['settings_test_events'] as $event ) {
	if ( 'update' === $event[0] && 'free_library_google_api_key' === $event[1] ) {
		$secret_write = $event;
	}
}
settings_test_assert( is_array( $secret_saved ) && is_array( $secret_write ) && false === $secret_write[3], 'secret option writes disable autoload' );
$stale = Free_Library_Settings_Service::update(
	array(
		'expected_revision' => $snapshot['revision'],
		'changes'           => array( 'direct_upload_threshold' => 21 ),
	)
);
settings_test_assert( settings_test_error( $stale, 'settings_revision_conflict' ), 'stale revisions are rejected' );

// The switch for Drive and the place for uploads: when only one can be written, the next try makes it good.
$snapshot                                = Free_Library_Settings_Service::read();
$to_drive                                = array(
	'expected_revision' => $snapshot['revision'],
	'changes'           => array( 'gdrive_only_uploads' => true ),
);
$GLOBALS['settings_test_update_failure'] = 'free_library_upload_storage';
$half                                    = Free_Library_Settings_Service::update( $to_drive );
$GLOBALS['settings_test_update_failure'] = false;
settings_test_assert( settings_test_error( $half, 'settings_write_unverified' ) && $snapshot['revision'] === Free_Library_Settings_Service::read()['revision'], 'a place for uploads that was not written leaves the switch as it was' );
$whole = Free_Library_Settings_Service::update( $to_drive );
settings_test_assert( is_array( $whole ) && true === $whole['values']['gdrive_only_uploads'] && 'google_drive' === get_option( 'free_library_upload_storage' ), 'the same request then writes both' );

$snapshot                                = Free_Library_Settings_Service::read();
$GLOBALS['settings_test_update_failure'] = true;
$failed                                  = Free_Library_Settings_Service::update(
	array(
		'expected_revision' => $snapshot['revision'],
		'changes'           => array( 'direct_upload_threshold' => 22 ),
	)
);
$GLOBALS['settings_test_update_failure'] = false;
settings_test_assert( settings_test_error( $failed, 'settings_write_unverified' ), 'readback failure is not reported as success' );

$snapshot = Free_Library_Settings_Service::read();
$blocked  = Free_Library_Settings_Service::update(
	array(
		'expected_revision' => $snapshot['revision'],
		'changes'           => array( 'localization_enabled' => true ),
	)
);
settings_test_assert( settings_test_error( $blocked, 'localization_not_ready' ), 'localization enablement requires migration readiness' );
$GLOBALS['settings_test_localization_ready'] = true;
$snapshot                                    = Free_Library_Settings_Service::read();
$enabled                                     = Free_Library_Settings_Service::update(
	array(
		'expected_revision' => $snapshot['revision'],
		'changes'           => array( 'localization_enabled' => true ),
	)
);
settings_test_assert( is_array( $enabled ) && true === $enabled['values']['localization_enabled'], 'ready localization can be enabled' );

unset( $GLOBALS['settings_test_options']['free_library_encryption_key'] );
$generated = Free_Library_Settings_Service::encryption_key_action( array( 'action' => 'generate' ) );
settings_test_assert( is_array( $generated ) && 32 === strlen( (string) get_option( 'free_library_encryption_key' ) ) && ! isset( $generated['key'] ), 'encryption generation adds a key without revealing it' );
$key   = get_option( 'free_library_encryption_key' );
$again = Free_Library_Settings_Service::encryption_key_action( array( 'action' => 'generate' ) );
settings_test_assert( $key === get_option( 'free_library_encryption_key' ) && is_array( $again ), 'encryption generation never replaces an existing key' );
$revealed = Free_Library_Settings_Service::encryption_key_action( array( 'action' => 'reveal' ) );
settings_test_assert( array( 'key' => $key ) === $revealed, 'explicit reveal returns only the valid key' );
$GLOBALS['settings_test_options']['free_library_encryption_key'] = 'invalid-existing-key';
$invalid_existing = Free_Library_Settings_Service::encryption_key_action( array( 'action' => 'generate' ) );
settings_test_assert( settings_test_error( $invalid_existing, 'encryption_key_invalid' ) && 'invalid-existing-key' === get_option( 'free_library_encryption_key' ), 'invalid existing encryption key is preserved and rejected' );
unset( $GLOBALS['settings_test_options']['free_library_encryption_key'] );
$GLOBALS['settings_test_add_failure'] = true;
$failed_add                           = Free_Library_Settings_Service::encryption_key_action( array( 'action' => 'generate' ) );
$GLOBALS['settings_test_add_failure'] = false;
settings_test_assert( settings_test_error( $failed_add, 'encryption_key_failed' ) && ! array_key_exists( 'free_library_encryption_key', $GLOBALS['settings_test_options'] ), 'failed encryption key add is not reported as success' );

settings_test_assert(
	settings_test_error(
		Free_Library_Settings_Service::google_action(
			array(
				'service' => 'drive',
				'action'  => 'unknown',
			)
		),
		'invalid_google_action'
	),
	'Google actions use a closed allowlist'
);
$before_provider = $GLOBALS['settings_test_provider_instances'];
Free_Library_Settings_Service::read();
settings_test_assert( $before_provider === $GLOBALS['settings_test_provider_instances'], 'provider instances remain untouched by reads' );
$invalid_callback = Free_Library_Settings_Service::complete_google_authorization( 'drive', '' );
settings_test_assert( settings_test_error( $invalid_callback, 'invalid_google_callback' ), 'empty callbacks are rejected before provider construction' );
$invalid_callback = Free_Library_Settings_Service::complete_google_authorization( 'other', 'callback-code' );
settings_test_assert( settings_test_error( $invalid_callback, 'invalid_google_callback' ), 'callback services use a closed allowlist' );
$invalid_callback = Free_Library_Settings_Service::complete_google_authorization( 'drive', str_repeat( 'x', 2049 ) );
settings_test_assert( settings_test_error( $invalid_callback, 'invalid_google_callback' ), 'oversized callbacks are rejected' );
$GLOBALS['settings_test_logged_in'] = false;
settings_test_assert( settings_test_error( Free_Library_Settings_Service::complete_google_authorization( 'drive', '' ), 'rest_not_logged_in' ), 'anonymous malformed callback is denied by the admin gate' );
$GLOBALS['settings_test_logged_in']      = true;
$GLOBALS['settings_test_manage_options'] = false;
settings_test_assert( settings_test_error( Free_Library_Settings_Service::complete_google_authorization( 'drive', '' ), 'rest_forbidden' ), 'editor malformed callback is denied by the admin gate' );
$GLOBALS['settings_test_manage_options'] = true;
$callback_provider_before                = $GLOBALS['settings_test_provider_instances']['drive'];
settings_test_reset_events();
$callback_result = Free_Library_Settings_Service::complete_google_authorization( 'drive', 'callback-code' );
settings_test_assert( true === $callback_result && $callback_provider_before + 1 === $GLOBALS['settings_test_provider_instances']['drive'] && true === end( $GLOBALS['settings_test_provider_lock_states'] ), 'provider callback runs under the settings lock' );
$callback_lock_index  = false;
$callback_cache_index = false;
$callback_event_index = false;
foreach ( $GLOBALS['settings_test_events'] as $index => $event ) {
	if ( 'lock' === $event[0] && false === $callback_lock_index ) {
		$callback_lock_index = $index;
	}
	if ( 'cache' === $event[0] && false === $callback_cache_index ) {
		$callback_cache_index = $index;
	}
	if ( 'callback' === $event[0] && false === $callback_event_index ) {
		$callback_event_index = $index;
	}
}
settings_test_assert( false !== $callback_lock_index && false !== $callback_cache_index && false !== $callback_event_index && $callback_lock_index < $callback_cache_index && $callback_cache_index < $callback_event_index, 'callback refreshes option caches before provider work' );
$GLOBALS['settings_test_lock_busy'] = true;
$busy_provider_before               = $GLOBALS['settings_test_provider_instances']['drive'];
$busy_callback                      = Free_Library_Settings_Service::complete_google_authorization( 'drive', 'callback-code' );
$GLOBALS['settings_test_lock_busy'] = false;
settings_test_assert( settings_test_error( $busy_callback, 'settings_busy' ) && $busy_provider_before === $GLOBALS['settings_test_provider_instances']['drive'], 'contended callbacks fail before provider construction' );

$GLOBALS['settings_test_options']['free_library_google_oauth_client_id']     = 'client-old';
$GLOBALS['settings_test_options']['free_library_google_drive_client_id']     = 'client-old';
$GLOBALS['settings_test_options']['free_library_youtube_client_id']          = 'client-old';
$GLOBALS['settings_test_options']['free_library_google_drive_refresh_token'] = 'drive-token';
$GLOBALS['settings_test_options']['free_library_youtube_refresh_token']      = 'youtube-token';
$snapshot = Free_Library_Settings_Service::read();
settings_test_reset_events();
$switched = Free_Library_Settings_Service::update(
	array(
		'expected_revision' => $snapshot['revision'],
		'changes'           => array( 'google_oauth_client_id' => 'client-new' ),
	)
);
settings_test_assert( is_array( $switched ) && array( 'drive', 'youtube' ) === $GLOBALS['settings_test_clear_calls'], 'OAuth credential changes clear both provider tokens' );
$first_update = false;
foreach ( $GLOBALS['settings_test_events'] as $index => $event ) {
	if ( 'update' === $event[0] && 'free_library_google_oauth_client_id' === $event[1] ) {
		$first_update = $index;
		break; }
}
$last_delete = -1;
foreach ( $GLOBALS['settings_test_events'] as $index => $event ) {
	if ( 'delete' === $event[0] && false !== strpos( $event[1], 'refresh_token' ) ) {
		$last_delete = $index;
	}
}
settings_test_assert( false !== $first_update && $last_delete < $first_update, 'token cleanup precedes credential writes' );

$GLOBALS['settings_test_options']['free_library_google_drive_refresh_token']            = 'drive-token';
$GLOBALS['settings_test_options']['free_library_google_drive_token_client_id']          = 'client-new';
$GLOBALS['settings_test_options']['free_library_google_drive_refresh_token_expires_at'] = time() + 3600;
$GLOBALS['settings_test_clear_calls']          = array();
$GLOBALS['settings_test_clear_lock_states']    = array();
$GLOBALS['settings_test_provider_lock_states'] = array();
$GLOBALS['settings_test_deauthorize_calls']    = 0;
$GLOBALS['settings_test_nested_callback']      = false;
settings_test_reset_events();
$disconnected = Free_Library_Settings_Service::google_action(
	array(
		'service' => 'drive',
		'action'  => 'disconnect',
	)
);
settings_test_assert( is_array( $disconnected ) && 1 === $GLOBALS['settings_test_deauthorize_calls'] && array( 'drive' ) === $GLOBALS['settings_test_clear_calls'] && array( true ) === $GLOBALS['settings_test_clear_lock_states'] && true === end( $GLOBALS['settings_test_provider_lock_states'] ), 'provider revocation and its single local clear run under the settings lock' );
$disconnect_lock_index     = false;
$disconnect_cache_index    = false;
$disconnect_provider_index = false;
foreach ( $GLOBALS['settings_test_events'] as $index => $event ) {
	if ( 'lock' === $event[0] && false === $disconnect_lock_index ) {
		$disconnect_lock_index = $index;
	}
	if ( 'cache' === $event[0] && false === $disconnect_cache_index ) {
		$disconnect_cache_index = $index;
	}
	if ( 'deauthorize' === $event[0] && false === $disconnect_provider_index ) {
		$disconnect_provider_index = $index;
	}
}
settings_test_assert( false !== $disconnect_lock_index && false !== $disconnect_cache_index && false !== $disconnect_provider_index && $disconnect_lock_index < $disconnect_cache_index && $disconnect_cache_index < $disconnect_provider_index, 'disconnect refreshes option caches before provider revocation' );
settings_test_assert( ! array_key_exists( 'free_library_google_drive_refresh_token', $GLOBALS['settings_test_options'] ) && ! array_key_exists( 'free_library_google_drive_token_client_id', $GLOBALS['settings_test_options'] ), 'disconnect verifies provider token metadata was cleared' );

$GLOBALS['settings_test_options']['free_library_google_drive_refresh_token']            = 'drive-token';
$GLOBALS['settings_test_options']['free_library_google_drive_token_client_id']          = 'client-new';
$GLOBALS['settings_test_options']['free_library_google_drive_refresh_token_expires_at'] = time() + 3600;
$GLOBALS['settings_test_clear_calls']            = array();
$GLOBALS['settings_test_clear_lock_states']      = array();
$GLOBALS['settings_test_nested_callback']        = true;
$GLOBALS['settings_test_nested_callback_result'] = null;
$nested_provider_before                          = $GLOBALS['settings_test_provider_instances']['drive'];
$nested_disconnect                               = Free_Library_Settings_Service::google_action(
	array(
		'service' => 'drive',
		'action'  => 'disconnect',
	)
);
$GLOBALS['settings_test_nested_callback']        = false;
settings_test_assert( is_array( $nested_disconnect ) && settings_test_error( $GLOBALS['settings_test_nested_callback_result'], 'settings_busy' ) && $nested_provider_before + 1 === $GLOBALS['settings_test_provider_instances']['drive'] && array( 'drive' ) === $GLOBALS['settings_test_clear_calls'], 'callback contention during disconnect is rejected without a second provider or clear' );

$GLOBALS['settings_test_lock_busy'] = true;
$contended_provider_before          = $GLOBALS['settings_test_provider_instances']['drive'];
$contended_disconnect               = Free_Library_Settings_Service::google_action(
	array(
		'service' => 'drive',
		'action'  => 'disconnect',
	)
);
$GLOBALS['settings_test_lock_busy'] = false;
settings_test_assert( settings_test_error( $contended_disconnect, 'settings_busy' ) && $contended_provider_before === $GLOBALS['settings_test_provider_instances']['drive'], 'contended disconnects fail before provider construction' );

$controller = new Free_Library_REST_Settings_Controller();
$controller->register_routes();
settings_test_assert( isset( $GLOBALS['settings_test_routes']['free-library/v1/settings'], $GLOBALS['settings_test_routes']['free-library/v1/settings/google'], $GLOBALS['settings_test_routes']['free-library/v1/settings/encryption-key'] ), 'settings routes are registered' );
$response = $controller->get_settings( null );
settings_test_assert( $response instanceof WP_REST_Response && 'private, no-store, max-age=0' === $response->headers['Cache-Control'], 'successful settings responses are private and non-cacheable' );
$GLOBALS['settings_test_logged_in'] = false;
settings_test_assert( settings_test_error( $controller->update_settings( new Settings_Test_Request( array() ) ), 'rest_not_logged_in' ), 'anonymous mutating controller request is denied' );
settings_test_assert(
	settings_test_error(
		$controller->google_action(
			new Settings_Test_Request(
				array(
					'service' => 'drive',
					'action'  => 'connect',
				)
			)
		),
		'rest_not_logged_in'
	),
	'anonymous provider mutation is denied'
);
settings_test_assert( settings_test_error( $controller->encryption_key_action( new Settings_Test_Request( array( 'action' => 'generate' ) ) ), 'rest_not_logged_in' ), 'anonymous encryption mutation is denied' );
$GLOBALS['settings_test_logged_in']      = true;
$GLOBALS['settings_test_manage_options'] = false;
settings_test_assert( settings_test_error( $controller->update_settings( new Settings_Test_Request( array() ) ), 'rest_forbidden' ), 'editor mutating controller request is denied' );
settings_test_assert(
	settings_test_error(
		$controller->google_action(
			new Settings_Test_Request(
				array(
					'service' => 'drive',
					'action'  => 'connect',
				)
			)
		),
		'rest_forbidden'
	),
	'editor provider mutation is denied'
);
settings_test_assert( settings_test_error( $controller->encryption_key_action( new Settings_Test_Request( array( 'action' => 'generate' ) ) ), 'rest_forbidden' ), 'editor encryption mutation is denied' );
$GLOBALS['settings_test_manage_options'] = true;
$error_snapshot                          = Free_Library_Settings_Service::read();
$error_response                          = $controller->update_settings(
	new Settings_Test_Request(
		array(
			'expected_revision' => $error_snapshot['revision'],
			'changes'           => array( 'unknown' => true ),
		)
	)
);
settings_test_assert( $error_response instanceof WP_REST_Response && 400 === $error_response->status && 'private, no-store, max-age=0' === $error_response->headers['Cache-Control'], 'REST errors are bounded and non-cacheable' );
$retired_snapshot = Free_Library_Settings_Service::read();
$retired_response = $controller->update_settings(
	new Settings_Test_Request(
		array(
			'expected_revision' => $retired_snapshot['revision'],
			'changes'           => array( 'items_per_page' => 25 ),
		)
	)
);
settings_test_assert( $retired_response instanceof WP_REST_Response && 400 === $retired_response->status && 'invalid_settings_field' === ( $retired_response->data['code'] ?? '' ), 'REST settings refuse the retired items_per_page field as unknown' );


// A hook can end the original command even while a later settings owner is valid.
$owner_options = $GLOBALS['settings_test_options'];
foreach ( array(
	array( 'cache', 'alloptions', array( 'access_visibility' => 'members_only' ), array() ),
	array( 'read', 'free_library_access_visibility', array( 'access_visibility' => 'members_only' ), array() ),
	array(
		'write',
		'free_library_access_visibility',
		array(
			'access_visibility'      => 'members_only',
			'google_drive_folder_id' => 'later-folder',
		),
		array(),
	),
	array( 'delete', 'free_library_google_api_key', array( 'google_drive_folder_id' => 'later-folder' ), array( 'google_api_key' ) ),
	array( 'cache_bump', '', array( 'access_visibility' => 'members_only' ), array() ),
	array( 'pages', '', array( 'access_visibility' => 'members_only' ), array() ),
) as $case ) {
	$GLOBALS['settings_test_options']                                = $owner_options;
	$GLOBALS['settings_test_options']['free_library_google_api_key'] = 'owned-secret';
	$before                        = $GLOBALS['settings_test_options'];
	$state                         = Free_Library_Settings_Service::read();
	$successor                     = null;
	$injected                      = false;
	$GLOBALS['settings_test_hook'] = static function ( $event, $name ) use ( $case, &$successor, &$injected ) {
		if ( $case[0] !== $event || $case[1] !== $name ) {
			return;
		}
		$GLOBALS['settings_test_hook'] = null;
		$injected                      = true;
		$original                      = Free_Library_Settings_Lock::current();
		$original->release();
		$successor = Free_Library_Settings_Lock::acquire();
	};
	settings_test_reset_events();
	$result                        = Free_Library_Settings_Service::update(
		array(
			'expected_revision' => $state['revision'],
			'changes'           => $case[2],
			'clear_secrets'     => $case[3],
		)
	);
	$GLOBALS['settings_test_hook'] = null;
	settings_test_assert( $injected && settings_test_error( $result, 'settings_state_changed' ) && $successor instanceof Free_Library_Settings_Lock && $successor->is_current(), 'settings refuse a lost original owner and preserve its successor at ' . $case[0] );
	if ( in_array( $case[0], array( 'cache', 'read' ), true ) ) {
		settings_test_assert( $before === $GLOBALS['settings_test_options'], 'admission/read owner loss performs no option mutation' );
	}
	if ( 'write' === $case[0] ) {
		settings_test_assert( 'members_only' === get_option( 'free_library_access_visibility' ) && ( $before['free_library_google_drive_folder_id'] ?? false ) === get_option( 'free_library_google_drive_folder_id' ), 'owner loss retains completed write and stops subsequent fields' );
	}
	$successor->release();
}
foreach ( array( 'migration', 'provider_disconnect', 'provider_callback' ) as $event_name ) {
	$GLOBALS['settings_test_options'] = $owner_options;
	$GLOBALS['settings_test_hook']    = static function ( $event ) use ( $event_name ) {
		if ( $event !== $event_name ) {
			return;
		}
		$GLOBALS['settings_test_hook']      = null;
		$GLOBALS['settings_test_lock_held'] = false;
	};
	$result                           = 'provider_callback' === $event_name
		? Free_Library_Settings_Service::complete_google_authorization( 'drive', 'owned-code' )
		: Free_Library_Settings_Service::google_action(
			array(
				'service' => 'drive',
				'action'  => 'migration' === $event_name ? 'migrate' : 'disconnect',
			)
		);
	$GLOBALS['settings_test_hook']    = null;
	settings_test_assert( settings_test_error( $result, 'settings_state_changed' ), 'settings refuse provider completion after original owner loss: ' . $event_name );
}
$GLOBALS['settings_test_options'] = $owner_options;
unset( $GLOBALS['settings_test_options']['free_library_encryption_key'] );
$GLOBALS['settings_test_hook'] = static function ( $event, $name ) {
	if ( 'write' !== $event || 'free_library_encryption_key' !== $name ) {
		return;
	}
	$GLOBALS['settings_test_hook']      = null;
	$GLOBALS['settings_test_lock_held'] = false;
};
$result                        = Free_Library_Settings_Service::encryption_key_action( array( 'action' => 'generate' ) );
$GLOBALS['settings_test_hook'] = null;
settings_test_assert( settings_test_error( $result, 'settings_state_changed' ) && 32 === strlen( get_option( 'free_library_encryption_key' ) ), 'key generation retains its established key but refuses lost completion' );
$GLOBALS['settings_test_options'] = $owner_options;

echo 'Settings REST boundary tests passed (' . $GLOBALS['settings_test_assertions'] . " assertions).\n";

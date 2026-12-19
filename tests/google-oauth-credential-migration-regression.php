<?php

declare(strict_types=1);

/**
 * Focused Google credential migration harness. The production credential and
 * provider classes are loaded unchanged; WordPress option storage and the
 * access-token coordinator are deterministic in-memory boundaries.
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'FREE_LIBRARY_PLUGIN_DIR', dirname( __DIR__ ) . '/free-library/' );

class Google_OAuth_Migration_Test_Error {
	private $code;
	private $message;
	private $data;

	public function __construct( $code, $message = '', $data = null ) {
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

class WP_Error extends Google_OAuth_Migration_Test_Error {}

function is_wp_error( $value ) {
	return $value instanceof WP_Error;
}

/**
 * Return the deterministic translation input.
 *
 * @param string $message Synthetic message.
 * @param string $domain Existing text domain.
 * @return string Unchanged message.
 */
function __( $message, $domain ) {
	unset( $domain );
	return $message;
}

function absint( $value ) {
	return abs( (int) $value );
}

function wp_generate_uuid4() {
	$GLOBALS['google_oauth_uuid_counter']++;
	return 'owner-' . $GLOBALS['google_oauth_uuid_counter'];
}

function wp_create_nonce( $action ) {
	return 'nonce-' . $action;
}

function wp_verify_nonce( $nonce, $action ) {
	return 'nonce-' . $action === $nonce;
}

/** Synthetic existing scope; real native lock behavior is tested separately. */
final class Free_Library_Settings_Lock {
	/**
	 * Current synthetic identity.
	 *
	 * @var self|null
	 */
	private static ?self $held = null;

	/**
	 * Admit a fresh synthetic identity.
	 *
	 * @return self New scope identity.
	 */
	public static function grant(): self {
		self::$held = new self();
		return self::$held;
	}

	/**
	 * Remove the admitted scope.
	 *
	 * @return void
	 */
	public static function revoke(): void {
		self::$held = null;
	}

	/**
	 * Capture the admitted identity and count lookups.
	 *
	 * @return self|null Current scope, if admitted.
	 */
	public static function current(): ?self {
		++$GLOBALS['google_oauth_owner_lookups'];
		return self::$held;
	}

	/**
	 * Prove this identity is still the admitted scope.
	 *
	 * @return bool Whether identity is unchanged.
	 */
	public function is_current(): bool {
		return self::$held === $this;
	}
}

/**
 * Invoke the selected finite boundary callback.
 *
 * @param string $operation Observed operation.
 * @param string $name Existing option or service.
 * @return void
 */
function google_oauth_boundary( $operation, $name ) {
	$key = $operation . ':' . $name;
	$GLOBALS['google_oauth_boundary_counts'][ $key ] = ( $GLOBALS['google_oauth_boundary_counts'][ $key ] ?? 0 ) + 1;
	$callback                                        = $GLOBALS['google_oauth_callbacks'][ $key ] ?? null;
	if ( null !== $callback ) {
		$callback( $GLOBALS['google_oauth_boundary_counts'][ $key ] );
	}
}

function get_option( $name, $default = false ) {
	$value = array_key_exists( $name, $GLOBALS['google_oauth_options'] )
		? $GLOBALS['google_oauth_options'][ $name ]
		: $default;
	google_oauth_boundary( 'read', $name );
	return $value;
}

function update_option( $name, $value ) {
	$GLOBALS['google_oauth_events'][] = array( 'update', $name, $value );
	$mode                             = $GLOBALS['google_oauth_update_modes'][ $name ] ?? '';
	if ( 'before' === $mode ) {
		google_oauth_boundary( 'update', $name );
		return false;
	}

	$unchanged                                = array_key_exists( $name, $GLOBALS['google_oauth_options'] )
		&& $GLOBALS['google_oauth_options'][ $name ] === $value;
	$GLOBALS['google_oauth_options'][ $name ] = $value;
	google_oauth_boundary( 'update', $name );
	return 'after' === $mode || $unchanged ? false : true;
}

function delete_option( $name ) {
	$GLOBALS['google_oauth_events'][] = array( 'delete', $name );
	$mode                             = $GLOBALS['google_oauth_delete_modes'][ $name ] ?? '';
	if ( 'before' === $mode ) {
		google_oauth_boundary( 'delete', $name );
		return false;
	}

	$existed = array_key_exists( $name, $GLOBALS['google_oauth_options'] );
	unset( $GLOBALS['google_oauth_options'][ $name ] );
	google_oauth_boundary( 'delete', $name );
	return 'after' === $mode ? false : $existed;
}

function add_option( $name, $value, $deprecated = '', $autoload = null ) {
	$GLOBALS['google_oauth_events'][] = array( 'add', $name, $value, $autoload );
	if ( ! empty( $GLOBALS['google_oauth_add_failures'][ $name ] ) || array_key_exists( $name, $GLOBALS['google_oauth_options'] ) ) {
		google_oauth_boundary( 'add', $name );
		return false;
	}
	$GLOBALS['google_oauth_options'][ $name ] = $value;
	google_oauth_boundary( 'add', $name );
	return true;
}

final class Free_Library_Google_Token_Coordinator {
	public static function clear( $service ) {
		$GLOBALS['google_oauth_coordinator_clears'][] = $service;
		google_oauth_boundary( 'cache_clear', $service );
		return true;
	}
}

function google_oauth_assert( $condition, $message ) {
	++$GLOBALS['google_oauth_assertions'];
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

function google_oauth_reset( array $options = array() ) {
	Free_Library_Settings_Lock::grant();
	$GLOBALS['google_oauth_owner_lookups']      = 0;
	$GLOBALS['google_oauth_callbacks']          = array();
	$GLOBALS['google_oauth_boundary_counts']    = array();
	$GLOBALS['google_oauth_options']            = $options;
	$GLOBALS['google_oauth_events']             = array();
	$GLOBALS['google_oauth_update_modes']       = array();
	$GLOBALS['google_oauth_delete_modes']       = array();
	$GLOBALS['google_oauth_add_failures']       = array();
	$GLOBALS['google_oauth_coordinator_clears'] = array();
}

function google_oauth_event_position( $operation, $option_name ) {
	foreach ( $GLOBALS['google_oauth_events'] as $index => $event ) {
		if ( $operation === $event[0] && $option_name === $event[1] ) {
			return $index;
		}
	}
	return false;
}

function google_oauth_error_code( $value ) {
	return is_wp_error( $value ) ? $value->get_error_code() : '';
}

$GLOBALS['google_oauth_assertions']   = 0;
$GLOBALS['google_oauth_uuid_counter'] = 0;

require_once dirname( __DIR__ ) . '/free-library/includes/class-free-library-google-oauth-credentials.php';

// Manual migration stages token-client identity before touching credentials,
// replaces the non-source legacy pair safely, commits shared last, and clears
// only the authorization tied to the replaced client.
google_oauth_reset(
	array(
		'free_library_google_drive_client_id'           => 'client-a',
		'free_library_google_drive_client_secret'       => 'secret-a',
		'free_library_youtube_client_id'                => 'client-b',
		'free_library_youtube_client_secret'            => 'secret-b',
		'free_library_google_drive_refresh_token'       => 'drive-token',
		'free_library_youtube_refresh_token'            => 'youtube-token',
		'free_library_google_drive_token_client_id'     => 'client-a',
		'free_library_youtube_token_client_id'          => 'client-b',
		'free_library_google_drive_refresh_token_expires_at' => 100,
		'free_library_youtube_refresh_token_expires_at' => 100,
	)
);
$result = Free_Library_Google_OAuth_Credentials::migrate_to_shared_credentials( 'drive' );
google_oauth_assert( is_array( $result ) && array( 'youtube' ) === $result['requires_reauthorization'], 'Manual migration must report exactly the authorization whose client changed.' );
foreach ( array( 'free_library_google_drive', 'free_library_youtube', 'free_library_google_oauth' ) as $prefix ) {
	google_oauth_assert( 'client-a' === get_option( $prefix . '_client_id' ) && 'secret-a' === get_option( $prefix . '_client_secret' ), "{$prefix} must contain the selected credential pair." );
}
google_oauth_assert( 'drive-token' === get_option( 'free_library_google_drive_refresh_token' ), 'An unchanged-client refresh token must remain authorized.' );
google_oauth_assert( false === get_option( 'free_library_youtube_refresh_token', false ), 'A changed-client refresh token must be removed.' );
google_oauth_assert( array( 'youtube' ) === $GLOBALS['google_oauth_coordinator_clears'], 'Changed-client cleanup must clear its short-lived access-token state.' );
google_oauth_assert( ! array_key_exists( Free_Library_Google_OAuth_Credentials::MIGRATION_LOCK, $GLOBALS['google_oauth_options'] ), 'Manual migration must release its lock.' );

// A missing legacy token-client marker is persisted before the first
// credential-pair deletion, closing the fail-closed recovery gap.
google_oauth_reset(
	array(
		'free_library_google_drive_client_id'     => 'client-a',
		'free_library_google_drive_client_secret' => 'secret-a',
		'free_library_youtube_client_id'          => 'client-b',
		'free_library_youtube_client_secret'      => 'secret-b',
		'free_library_youtube_refresh_token'      => 'youtube-token',
	)
);
$result                  = Free_Library_Google_OAuth_Credentials::migrate_to_shared_credentials( 'drive' );
$stage_metadata          = google_oauth_event_position( 'update', 'free_library_youtube_token_client_id' );
$first_credential_delete = google_oauth_event_position( 'delete', 'free_library_youtube_client_id' );
google_oauth_assert( is_array( $result ) && false !== $stage_metadata && $stage_metadata < $first_credential_delete, 'Legacy token identity must be staged before credential mutation.' );

// A failed destination commit never activates shared credentials. The selected
// source remains complete, the target remains an incomplete safe fallback, and
// a retry can finish without repair tooling.
google_oauth_reset(
	array(
		'free_library_google_drive_client_id'     => 'client-a',
		'free_library_google_drive_client_secret' => 'secret-a',
		'free_library_youtube_client_id'          => 'client-b',
		'free_library_youtube_client_secret'      => 'secret-b',
	)
);
$GLOBALS['google_oauth_update_modes']['free_library_youtube_client_id'] = 'before';
$result = Free_Library_Google_OAuth_Credentials::migrate_to_shared_credentials( 'drive' );
google_oauth_assert( 'google_oauth_credential_write_failed' === google_oauth_error_code( $result ), 'A failed legacy target commit must be observable.' );
google_oauth_assert( ! Free_Library_Google_OAuth_Credentials::has_shared_credentials(), 'Shared credentials must remain inactive after legacy target failure.' );
google_oauth_assert( 'client-a' === Free_Library_Google_OAuth_Credentials::get_client_credentials( 'youtube' )['client_id'], 'An incomplete target pair must fall back to the complete selected source.' );
$GLOBALS['google_oauth_update_modes'] = array();
$result                               = Free_Library_Google_OAuth_Credentials::migrate_to_shared_credentials( 'drive' );
google_oauth_assert( is_array( $result ) && Free_Library_Google_OAuth_Credentials::has_shared_credentials(), 'A failed manual target commit must be retryable.' );

// Cleanup failure occurs only after credentials are synchronized. The staged
// token-client marker makes that stale refresh token unusable, and the normal
// admin-init reconciliation retries the deletion successfully.
google_oauth_reset(
	array(
		'free_library_google_drive_client_id'     => 'client-a',
		'free_library_google_drive_client_secret' => 'secret-a',
		'free_library_youtube_client_id'          => 'client-b',
		'free_library_youtube_client_secret'      => 'secret-b',
		'free_library_youtube_refresh_token'      => 'youtube-token',
		'free_library_youtube_token_client_id'    => 'client-b',
	)
);
$GLOBALS['google_oauth_delete_modes']['free_library_youtube_refresh_token'] = 'before';
$result = Free_Library_Google_OAuth_Credentials::migrate_to_shared_credentials( 'drive' );
google_oauth_assert( 'google_oauth_token_cleanup_failed' === google_oauth_error_code( $result ), 'Failed stale-token deletion must be reported after credential commit.' );
google_oauth_assert( Free_Library_Google_OAuth_Credentials::has_shared_credentials(), 'Verified credentials must remain committed when later token cleanup fails.' );
google_oauth_assert( ! Free_Library_Google_OAuth_Credentials::token_matches_current_credentials( 'youtube' ), 'A retained old-client refresh token must fail closed under new credentials.' );
google_oauth_assert( 'client-b' === get_option( 'free_library_youtube_token_client_id' ), 'Failed refresh-token deletion must preserve mismatch metadata.' );
$GLOBALS['google_oauth_delete_modes'] = array();

// If the refresh token is already gone but a later metadata delete failed, the
// orphan itself remains a retry candidate. Otherwise an old expiry could poison
// a future authorization even though the migration appeared recoverable.
google_oauth_reset(
	array(
		'free_library_google_drive_client_id'           => 'client-a',
		'free_library_google_drive_client_secret'       => 'secret-a',
		'free_library_youtube_client_id'                => 'client-b',
		'free_library_youtube_client_secret'            => 'secret-b',
		'free_library_youtube_refresh_token'            => 'youtube-token',
		'free_library_youtube_token_client_id'          => 'client-b',
		'free_library_youtube_refresh_token_expires_at' => 12345,
	)
);
$GLOBALS['google_oauth_delete_modes']['free_library_youtube_refresh_token_expires_at'] = 'before';
$result = Free_Library_Google_OAuth_Credentials::migrate_to_shared_credentials( 'drive' );
google_oauth_assert( 'google_oauth_token_cleanup_failed' === google_oauth_error_code( $result ), 'A retained expiry marker after refresh deletion must be observable.' );
google_oauth_assert( false === get_option( 'free_library_youtube_refresh_token', false ) && 12345 === get_option( 'free_library_youtube_refresh_token_expires_at' ), 'Partial cleanup fixture must retain only the failed orphan metadata.' );
$GLOBALS['google_oauth_delete_modes'] = array();

// Lock contention is bounded and does not touch credentials.
google_oauth_reset(
	array(
		'free_library_google_drive_client_id'     => 'client-a',
		'free_library_google_drive_client_secret' => 'secret-a',
		'free_library_youtube_client_id'          => 'client-b',
		'free_library_youtube_client_secret'      => 'secret-b',
		Free_Library_Google_OAuth_Credentials::MIGRATION_LOCK => array(
			'owner'      => 'other-owner',
			'expires_at' => time() + 60,
		),
	)
);
$result = Free_Library_Google_OAuth_Credentials::migrate_to_shared_credentials( 'drive' );
google_oauth_assert( 'google_oauth_migration_busy' === google_oauth_error_code( $result ), 'A live migration lock must return a bounded busy result.' );
google_oauth_assert( 'client-b' === get_option( 'free_library_youtube_client_id' ) && false === get_option( 'free_library_google_oauth_client_id', false ), 'Lock contention must not mutate credentials.' );

// Deletion false is accepted only when post-read proves absence. A failed
// refresh-token delete preserves client metadata for fail-closed retry.
google_oauth_reset();
google_oauth_assert( true === Free_Library_Google_OAuth_Credentials::clear_token( 'drive' ), 'Clearing an already absent token family must be idempotent.' );
google_oauth_reset(
	array(
		'free_library_google_drive_refresh_token'   => 'drive-token',
		'free_library_google_drive_token_client_id' => 'client-a',
	)
);
$GLOBALS['google_oauth_delete_modes']['free_library_google_drive_refresh_token'] = 'before';
$result = Free_Library_Google_OAuth_Credentials::clear_token( 'drive' );
google_oauth_assert( 'google_oauth_token_cleanup_failed' === google_oauth_error_code( $result ), 'A retained refresh token must make clear_token fail.' );
google_oauth_assert( 'client-a' === get_option( 'free_library_google_drive_token_client_id' ), 'A failed refresh delete must retain the client marker.' );

require_once dirname( __DIR__ ) . '/free-library/includes/class-free-library-google-drive-api.php';
require_once dirname( __DIR__ ) . '/free-library/includes/class-free-library-youtube-api.php';

// Provider authorization checks enforce the same client binding before any
// remote client or token refresh path can be used.
google_oauth_reset(
	array(
		'free_library_google_oauth_client_id'       => 'client-a',
		'free_library_google_oauth_client_secret'   => 'secret-a',
		'free_library_google_drive_refresh_token'   => 'drive-token',
		'free_library_google_drive_token_client_id' => 'client-b',
		'free_library_youtube_refresh_token'        => 'youtube-token',
		'free_library_youtube_token_client_id'      => 'client-b',
	)
);
$drive_api   = Free_Library_Google_Drive_API::instance();
$youtube_api = Free_Library_YouTube_API::instance();
google_oauth_assert( false === $drive_api->is_authorized(), 'Drive must reject a refresh token bound to another client.' );
google_oauth_assert( false === $youtube_api->is_authorized(), 'YouTube must reject a refresh token bound to another client.' );
google_oauth_assert( false !== strpos( $drive_api->get_authorization_error_message(), 'different OAuth client' ), 'Drive mismatch must expose a bounded reconnect diagnostic.' );
google_oauth_assert( false !== strpos( $youtube_api->get_authorization_error_message(), 'different OAuth client' ), 'YouTube mismatch must expose a bounded reconnect diagnostic.' );

$skipped_settings_assertions = 0;
if ( '1' !== getenv( 'FREE_LIBRARY_SKIP_GOOGLE_OAUTH_SETTINGS_UI_ASSERTIONS' ) ) {
	$settings_source = file_get_contents( dirname( __DIR__ ) . '/free-library/includes/class-free-library-settings.php' );
	google_oauth_assert( 1 === preg_match( '/sanitize_key\(\s*\$result->get_error_code\(\)\s*\)/', $settings_source ), 'The settings redirect must carry only the bounded migration error code.' );
	google_oauth_assert( 1 === preg_match( '/\$notice_data\[\s*\x27google_oauth_migration_error\x27\s*\]\s*=\s*\$notice\[\s*\x27data\x27\s*\]\[\s*\x27error\x27\s*\]/', $settings_source ), 'The one-use frontend notice must preserve the bounded migration error code.' );
} else {
	$skipped_settings_assertions = 2;
}
google_oauth_assert( false === strpos( json_encode( $GLOBALS['google_oauth_events'] ), 'secret SQL' ), 'Migration diagnostics must not emit dependency or credential details.' );

// Incomplete credential resolution keeps its historical service priority and PHP truthiness.
$resolution_cases   = array(
	array(
		'drive',
		array(),
		array(
			'client_id'     => '',
			'client_secret' => '',
			'source'        => 'incomplete',
		),
	),
	array(
		'drive',
		array(
			'free_library_google_oauth_client_id' => '0',
			'free_library_google_drive_client_id' => 'drive-only-id',
			'free_library_youtube_client_secret'  => 'youtube-only-secret',
		),
		array(
			'client_id'     => 'drive-only-id',
			'client_secret' => 'youtube-only-secret',
			'source'        => 'incomplete',
		),
	),
	array(
		'drive',
		array(
			'free_library_google_oauth_client_id'     => 'shared-only-id',
			'free_library_google_oauth_client_secret' => '0',
			'free_library_google_drive_client_secret' => 'drive-only-secret',
			'free_library_youtube_client_id'          => 'youtube-only-id',
		),
		array(
			'client_id'     => 'shared-only-id',
			'client_secret' => 'drive-only-secret',
			'source'        => 'incomplete',
		),
	),
);
$zero_options       = array(
	'free_library_google_oauth_client_id'     => '0',
	'free_library_google_oauth_client_secret' => '0',
	'free_library_google_drive_client_id'     => '0',
	'free_library_google_drive_client_secret' => '0',
	'free_library_youtube_client_secret'      => '0',
);
$resolution_cases[] = array(
	'drive',
	$zero_options,
	array(
		'client_id'     => '',
		'client_secret' => '0',
		'source'        => 'incomplete',
	),
);
$resolution_cases[] = array(
	'youtube',
	$zero_options,
	array(
		'client_id'     => '0',
		'client_secret' => '0',
		'source'        => 'incomplete',
	),
);
foreach ( $resolution_cases as $case ) {
	google_oauth_reset( $case[1] );
	$result = Free_Library_Google_OAuth_Credentials::get_client_credentials( $case[0] );
	google_oauth_assert( $case[2] === $result, 'Incomplete resolution must preserve existing shared/service/other priority, including zero values.' );
	google_oauth_assert( $case[1] === $GLOBALS['google_oauth_options'] && array() === $GLOBALS['google_oauth_events'] && array() === $GLOBALS['google_oauth_coordinator_clears'] && 0 === $GLOBALS['google_oauth_owner_lookups'], 'Credential resolution must remain passive and acquire no settings scope.' );
}

// Every mutation entry refuses an absent scope and an explicit consumed owner.
$mutators = array(
	static fn( $owner = null ) => Free_Library_Google_OAuth_Credentials::store_token_metadata( 'drive', array(), $owner ),
	static fn( $owner = null ) => Free_Library_Google_OAuth_Credentials::clear_token( 'drive', $owner ),
	static fn( $owner = null ) => Free_Library_Google_OAuth_Credentials::migrate_to_shared_credentials( 'drive', $owner ),
);
foreach ( $mutators as $mutator ) {
	google_oauth_reset( array( 'untouched' => 'witness' ) );
	Free_Library_Settings_Lock::revoke();
	$result = $mutator();
	google_oauth_assert( 'google_oauth_state_changed' === google_oauth_error_code( $result ), 'Missing current scope must refuse each mutation entry.' );
	google_oauth_assert( array( 'untouched' => 'witness' ) === $GLOBALS['google_oauth_options'] && array() === $GLOBALS['google_oauth_events'] && array() === $GLOBALS['google_oauth_coordinator_clears'], 'Missing scope must leave all option and cache work untouched.' );
	google_oauth_assert( 1 === $GLOBALS['google_oauth_owner_lookups'], 'An omitted owner must capture current exactly once.' );

	google_oauth_reset();
	$old_owner = Free_Library_Settings_Lock::grant();
	Free_Library_Settings_Lock::grant();
	$result = $mutator( $old_owner );
	google_oauth_assert( 'google_oauth_state_changed' === google_oauth_error_code( $result ) && 0 === $GLOBALS['google_oauth_owner_lookups'], 'An explicit old owner must never adopt a new current scope.' );
	google_oauth_assert( array() === $GLOBALS['google_oauth_events'] && array() === $GLOBALS['google_oauth_coordinator_clears'], 'An old explicit owner must perform no mutation.' );
}

$shared_options = array(
	'free_library_google_oauth_client_id'     => 'client-a',
	'free_library_google_oauth_client_secret' => 'secret-a',
);
$legacy_options = array(
	'free_library_google_drive_client_id'     => 'client-a',
	'free_library_google_drive_client_secret' => 'secret-a',
	'free_library_youtube_client_id'          => 'client-b',
	'free_library_youtube_client_secret'      => 'secret-b',
);

// A successful metadata operation also propagates one captured handle.
google_oauth_reset( $shared_options );
$result = Free_Library_Google_OAuth_Credentials::store_token_metadata( 'drive', array( 'refresh_token_expires_in' => '60' ) );
google_oauth_assert( true === $result && 1 === $GLOBALS['google_oauth_owner_lookups'], 'Metadata persistence must capture one scope and accept decimal expiry.' );
google_oauth_assert( 'client-a' === $GLOBALS['google_oauth_options']['free_library_google_drive_token_client_id'] && is_int( $GLOBALS['google_oauth_options']['free_library_google_drive_refresh_token_expires_at'] ), 'Metadata success must persist binding and integer expiry.' );

foreach ( array( -1, 1.5, 'invalid', (string) PHP_INT_MAX ) as $duration ) {
	google_oauth_reset( $shared_options );
	$result = Free_Library_Google_OAuth_Credentials::store_token_metadata( 'drive', array( 'refresh_token_expires_in' => $duration ) );
	google_oauth_assert( 'google_oauth_token_metadata_invalid' === google_oauth_error_code( $result ) && array() === $GLOBALS['google_oauth_events'], 'Invalid nonempty expiry must fail before metadata writes.' );
}

// Loss in update and in verified readback both retain established first writes.
foreach ( array( 'update', 'read' ) as $boundary ) {
	google_oauth_reset( $shared_options );
	$GLOBALS['google_oauth_callbacks'][ $boundary . ':free_library_google_drive_token_client_id' ] = static function () {
		Free_Library_Settings_Lock::grant();
	};
	$result = Free_Library_Google_OAuth_Credentials::store_token_metadata( 'drive', array( 'refresh_token_expires_in' => 60 ) );
	google_oauth_assert( 'google_oauth_state_changed' === google_oauth_error_code( $result ), 'Metadata write or readback owner loss must be observable.' );
	google_oauth_assert( 'client-a' === $GLOBALS['google_oauth_options']['free_library_google_drive_token_client_id'] && ! array_key_exists( 'free_library_google_drive_refresh_token_expires_at', $GLOBALS['google_oauth_options'] ), 'Established binding must remain without a follow-up expiry write.' );
	google_oauth_assert( 1 === count( $GLOBALS['google_oauth_events'] ) && 1 === $GLOBALS['google_oauth_owner_lookups'], 'Metadata owner loss must stop subsequent writes without recapturing a scope.' );
	if ( 'update' === $boundary ) {
		google_oauth_assert( ! isset( $GLOBALS['google_oauth_boundary_counts']['read:free_library_google_drive_token_client_id'] ), 'Post-write owner loss must stop before readback.' );
	}
}

// A cache-clear callback can publish a successor token under another scope.
google_oauth_reset( $shared_options + array( 'free_library_google_drive_refresh_token' => 'old-token' ) );
$GLOBALS['google_oauth_callbacks']['cache_clear:drive'] = static function () {
	Free_Library_Settings_Lock::grant();
	$GLOBALS['google_oauth_options']['free_library_google_drive_refresh_token']            = 'new-token';
	$GLOBALS['google_oauth_options']['free_library_google_drive_token_client_id']          = 'new-client';
	$GLOBALS['google_oauth_options']['free_library_google_drive_refresh_token_expires_at'] = 999;
};
$result = Free_Library_Google_OAuth_Credentials::clear_token( 'drive' );
google_oauth_assert( 'google_oauth_state_changed' === google_oauth_error_code( $result ) && array() === $GLOBALS['google_oauth_events'], 'Cache-clear handoff must stop before refresh or metadata deletion.' );
google_oauth_assert( 'new-token' === $GLOBALS['google_oauth_options']['free_library_google_drive_refresh_token'] && 'new-client' === $GLOBALS['google_oauth_options']['free_library_google_drive_token_client_id'] && 999 === $GLOBALS['google_oauth_options']['free_library_google_drive_refresh_token_expires_at'], 'The successor token family must survive the old clear operation.' );

// Credential reads can lose authority before the first credential mutation.
google_oauth_reset( $legacy_options );
$GLOBALS['google_oauth_callbacks']['read:free_library_google_drive_client_id'] = static function () {
	Free_Library_Settings_Lock::grant();
};
$result = Free_Library_Google_OAuth_Credentials::migrate_to_shared_credentials( 'drive' );
google_oauth_assert( 'google_oauth_state_changed' === google_oauth_error_code( $result ) && array() === $GLOBALS['google_oauth_events'], 'Credential read handoff must stop before migration lease or credential writes.' );

// A lease established before scope loss is retained for its existing TTL.
google_oauth_reset( $legacy_options );
$GLOBALS['google_oauth_callbacks'][ 'add:' . Free_Library_Google_OAuth_Credentials::MIGRATION_LOCK ] = static function () {
	Free_Library_Settings_Lock::grant();
};
$result = Free_Library_Google_OAuth_Credentials::migrate_to_shared_credentials( 'drive' );
google_oauth_assert( 'google_oauth_state_changed' === google_oauth_error_code( $result ) && 1 === count( $GLOBALS['google_oauth_events'] ), 'Post-acquisition scope loss must stop further migration writes.' );
google_oauth_assert( isset( $GLOBALS['google_oauth_options'][ Free_Library_Google_OAuth_Credentials::MIGRATION_LOCK ] ) && ! isset( $GLOBALS['google_oauth_boundary_counts'][ 'read:' . Free_Library_Google_OAuth_Credentials::MIGRATION_LOCK ] ), 'Lost scope must retain the lease without attempting cleanup reads.' );

// Staged metadata and a destination secret remain established on later loss.
foreach ( array( 'free_library_youtube_token_client_id', 'free_library_youtube_client_secret' ) as $option_name ) {
	google_oauth_reset( $legacy_options + array( 'free_library_youtube_refresh_token' => 'old-token' ) );
	$GLOBALS['google_oauth_callbacks'][ 'update:' . $option_name ] = static function () {
		Free_Library_Settings_Lock::grant();
	};
	$result = Free_Library_Google_OAuth_Credentials::migrate_to_shared_credentials( 'drive' );
	google_oauth_assert( 'google_oauth_state_changed' === google_oauth_error_code( $result ), 'Migration mutation handoff must fail with the original scope error.' );
	google_oauth_assert( isset( $GLOBALS['google_oauth_options'][ Free_Library_Google_OAuth_Credentials::MIGRATION_LOCK ] ) && false === google_oauth_event_position( 'update', 'free_library_google_oauth_client_id' ) && false === google_oauth_event_position( 'update', 'free_library_youtube_client_id' ), 'Lost migration scope must retain its lease and avoid subsequent commit markers.' );
	google_oauth_assert( array_key_exists( $option_name, $GLOBALS['google_oauth_options'] ), 'Prior successful migration writes must not be compensated.' );
}

// Cleanup read handoff preserves a successor marker and changes the final result.
google_oauth_reset( $legacy_options );
$GLOBALS['google_oauth_callbacks'][ 'read:' . Free_Library_Google_OAuth_Credentials::MIGRATION_LOCK ] = static function () {
	Free_Library_Settings_Lock::grant();
	$GLOBALS['google_oauth_options'][ Free_Library_Google_OAuth_Credentials::MIGRATION_LOCK ] = array(
		'owner'      => 'successor',
		'expires_at' => time() + 60,
	);
};
$result = Free_Library_Google_OAuth_Credentials::migrate_to_shared_credentials( 'drive' );
google_oauth_assert( 'google_oauth_state_changed' === google_oauth_error_code( $result ), 'Cleanup drift must replace an otherwise successful migration result.' );
google_oauth_assert( 'successor' === $GLOBALS['google_oauth_options'][ Free_Library_Google_OAuth_Credentials::MIGRATION_LOCK ]['owner'] && false === google_oauth_event_position( 'delete', Free_Library_Google_OAuth_Credentials::MIGRATION_LOCK ), 'Cleanup must not delete a successor lease after scope handoff.' );
google_oauth_assert( 'client-a' === $GLOBALS['google_oauth_options']['free_library_google_oauth_client_id'] && 'secret-a' === $GLOBALS['google_oauth_options']['free_library_google_oauth_client_secret'], 'Cleanup scope loss must preserve the already committed credential pair.' );

fwrite( STDOUT, 'Google OAuth credential migration regression tests passed (' . $GLOBALS['google_oauth_assertions'] . ' assertions; skipped ' . $skipped_settings_assertions . " settings UI-source assertions).\n" );

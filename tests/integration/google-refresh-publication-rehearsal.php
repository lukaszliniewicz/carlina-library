<?php
/**
 * Native database rehearsal for Google OAuth refresh publication.
 *
 * @package FreeLibrary
 */

/**
 * Exercise shared settings ownership and Google refresh publication on a
 * disposable, explicitly named WordPress database.
 *
 * This file defines no bootstrap or installation behavior. The caller must
 * supply an already-bootstrapped CLI WordPress runtime and the real plugin
 * source plus vendor tree.
 *
 * @return array<string, mixed> Redacted named measurements.
 * @throws RuntimeException When a native precondition, assertion, or cleanup proof fails.
 */
function filecmd_google_refresh_publication_cases(): array {
	if (
		PHP_SAPI !== 'cli'
		|| ! defined( 'ABSPATH' )
		|| ! defined( 'DB_NAME' )
		|| 1 !== preg_match( '/\Afl_token_rehearsal_[a-f0-9]{8}\z/', (string) DB_NAME )
		|| '1' !== getenv( 'FL_GOOGLE_REFRESH_REHEARSAL' )
	) {
		throw new RuntimeException( 'Google refresh rehearsal requires its exact disposable CLI guard.' );
	}

	$repository_root = dirname( __DIR__, 2 );
	$plugin_root     = $repository_root . '/free-library/';
	if ( ! defined( 'FREE_LIBRARY_PLUGIN_DIR' ) ) {
		define( 'FREE_LIBRARY_PLUGIN_DIR', $plugin_root );
	} elseif ( rtrim( FREE_LIBRARY_PLUGIN_DIR, '/' ) . '/' !== $plugin_root ) {
		throw new RuntimeException( 'Google refresh rehearsal has an unexpected plugin source root.' );
	}

	$required_files = array(
		FREE_LIBRARY_PLUGIN_DIR . 'vendor/autoload.php',
		FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-settings-lock.php',
		FREE_LIBRARY_PLUGIN_DIR . 'includes/class-free-library-google-token-coordinator.php',
		FREE_LIBRARY_PLUGIN_DIR . 'includes/class-free-library-google-oauth-credentials.php',
		FREE_LIBRARY_PLUGIN_DIR . 'includes/class-free-library-google-drive-api.php',
		FREE_LIBRARY_PLUGIN_DIR . 'includes/class-free-library-youtube-api.php',
		FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-settings-service.php',
	);
	foreach ( $required_files as $required_file ) {
		if ( ! is_file( $required_file ) || ! is_readable( $required_file ) ) {
			throw new RuntimeException( 'Google refresh rehearsal is missing a required local module.' );
		}
	}

	require_once FREE_LIBRARY_PLUGIN_DIR . 'vendor/autoload.php';
	require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-settings-lock.php';
	require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/class-free-library-google-token-coordinator.php';
	require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/class-free-library-google-oauth-credentials.php';
	require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/class-free-library-google-drive-api.php';
	require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/class-free-library-youtube-api.php';
	require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-settings-service.php';

	$original_database = $GLOBALS['wpdb'] ?? null;
	if ( ! $original_database instanceof wpdb || wpdb::class !== get_class( $original_database ) ) {
		throw new RuntimeException( 'Google refresh rehearsal requires the real WordPress database driver.' );
	}

	$properties = get_object_vars( $original_database );
	$table      = $properties['options'] ?? null;
	$prefix     = $properties['prefix'] ?? null;
	if ( ! defined( 'DB_USER' ) || ! defined( 'DB_PASSWORD' ) || ! defined( 'DB_HOST' )
		|| ! is_string( DB_USER ) || ! is_string( DB_PASSWORD ) || ! is_string( DB_HOST )
		|| ! is_string( $table ) || 1 !== preg_match( '/\A[A-Za-z0-9_]+\z/', $table ) || ! is_string( $prefix ) ) {
		throw new RuntimeException( 'Google refresh rehearsal database bindings are not admitted.' );
	}

	$observer_database = new wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
	if ( ! $observer_database instanceof wpdb ) {
		throw new RuntimeException( 'Google refresh rehearsal could not create its independent observer.' );
	}

	$assert                   = static function ( $condition, string $case_name, string $measurement ): void {
		if ( ! $condition ) {
			throw new RuntimeException( esc_html( $case_name ) . ': ' . esc_html( $measurement ) );
		}
	};
	$bind_database            = static function ( wpdb $database ): void {
		$global_name             = 'wpdb';
		$GLOBALS[ $global_name ] = $database;
	};
	$connection_id            = static function ( wpdb $database ): ?string {
		$value = $database->get_var( 'SELECT CONNECTION_ID()' );
		if ( is_int( $value ) && $value > 0 ) {
			return (string) $value;
		}
		return is_string( $value ) && 1 === preg_match( '/\A[1-9][0-9]*\z/', $value ) ? $value : null;
	};
	$private_static           = static function ( string $class_name, string $method_name, ...$arguments ) {
		$method = new ReflectionMethod( $class_name, $method_name );

		return $method->invokeArgs( null, $arguments );
	};
	$set_private              = static function ( object $target, string $property_name, $value ): void {
		$property = new ReflectionProperty( $target, $property_name );

		$property->setValue( $target, $value );
	};
	$get_private              = static function ( object $target, string $property_name ) {
		$property = new ReflectionProperty( $target, $property_name );

		return $property->getValue( $target );
	};
	$read_option              = static function ( string $name ) {
		$missing = new stdClass();
		$value   = get_option( $name, $missing );
		return $missing === $value ? null : $value;
	};
	$write_option             = static function ( string $name, $value ) use ( $assert ): void {
		update_option( $name, $value, false );
		$stored = get_option( $name, new stdClass() );
		$assert( $stored === $value, 'selected-option-write', 'verified-option-value' );
	};
	$option_snapshot          = static function ( wpdb $database, array $names, string $options_table ): array {
		$names        = array_values( array_unique( $names ) );
		$placeholders = implode( ', ', array_fill( 0, count( $names ), '%s' ) );
		$sql          = $database->prepare(
			'SELECT * FROM %i WHERE option_name IN (' . $placeholders . ') ORDER BY option_name',
			$options_table,
			...$names
		);
		$rows         = $database->get_results( $sql, ARRAY_A );
		if ( ! is_array( $rows ) ) {
			throw new RuntimeException( 'selected-options-read-failed' );
		}
		return $rows;
	};
	$complete_option_snapshot = static function ( wpdb $database, string $options_table ): array {
		$rows = $database->get_results( $database->prepare( 'SELECT * FROM %i ORDER BY option_name LIMIT 2001', $options_table ), ARRAY_A );
		if ( ! is_array( $rows ) || count( $rows ) > 2000 || '' !== $database->last_error ) {
			throw new RuntimeException( 'complete-options-read-not-bounded-or-verified' );
		}
		return $rows;
	};
	$observer_get_lock        = static function ( string $key ) use ( $observer_database ) {
		return $observer_database->get_var( $observer_database->prepare( 'SELECT GET_LOCK(%s, 0)', $key ) );
	};
	$observer_release_lock    = static function ( string $key ) use ( $observer_database ) {
		return $observer_database->get_var( $observer_database->prepare( 'SELECT RELEASE_LOCK(%s)', $key ) );
	};
	$observer_lock_owner      = static function ( string $key ) use ( $observer_database ) {
		return $observer_database->get_var( $observer_database->prepare( 'SELECT IS_USED_LOCK(%s)', $key ) );
	};
	$api_classes              = array(
		'drive'   => Free_Library_Google_Drive_API::class,
		'youtube' => Free_Library_YouTube_API::class,
	);
	$cache_keys               = array(
		'drive'   => $private_static( Free_Library_Google_Token_Coordinator::class, 'cache_key', 'drive' ),
		'youtube' => $private_static( Free_Library_Google_Token_Coordinator::class, 'cache_key', 'youtube' ),
	);
	$refresh_lock_keys        = array(
		'drive'   => $private_static( Free_Library_Google_Token_Coordinator::class, 'lock_key', 'drive' ),
		'youtube' => $private_static( Free_Library_Google_Token_Coordinator::class, 'lock_key', 'youtube' ),
	);
	$settings_lock_key        = 'free_library_settings_' . substr(
		hash( 'sha256', DB_NAME . '|' . $prefix . '|' . (string) get_current_blog_id() ),
		0,
		40
	);
	$option_names             = array(
		'free_library_google_oauth_client_id',
		'free_library_google_oauth_client_secret',
		'free_library_google_drive_client_id',
		'free_library_google_drive_client_secret',
		'free_library_youtube_client_id',
		'free_library_youtube_client_secret',
		'free_library_google_drive_refresh_token',
		'free_library_google_drive_token_client_id',
		'free_library_google_drive_refresh_token_expires_at',
		'free_library_youtube_refresh_token',
		'free_library_youtube_token_client_id',
		'free_library_youtube_refresh_token_expires_at',
		$refresh_lock_keys['drive'],
		$refresh_lock_keys['youtube'],
	);
	foreach ( $cache_keys as $cache_key ) {
		$option_names[] = '_transient_' . $cache_key;
		$option_names[] = '_transient_timeout_' . $cache_key;
	}
	$witness_name   = 'free_library_google_refresh_rehearsal_' . bin2hex( random_bytes( 12 ) );
	$option_names[] = $witness_name;
	$option_names   = array_values( array_unique( $option_names ) );

	$start_connection    = null;
	$observer_connection = null;
	$baseline_rows       = array();
	try {
		$start_connection    = $connection_id( $original_database );
		$observer_connection = $connection_id( $observer_database );
		$assert(
			null !== $start_connection
				&& null !== $observer_connection
				&& $start_connection !== $observer_connection
				&& (string) DB_NAME === (string) $original_database->get_var( 'SELECT DATABASE()' )
				&& (string) DB_NAME === (string) $observer_database->get_var( 'SELECT DATABASE()' ),
			'preflight',
			'distinct-real-session-and-selected-database'
		);
		$baseline_complete = $complete_option_snapshot( $original_database, $table );
		$baseline_rows     = $option_snapshot( $original_database, $option_names, $table );
		$assert( array() === $baseline_rows, 'preflight', 'selected-private-option-keys-absent-before-seed' );
		$baseline_json = wp_json_encode( $baseline_rows );
		$assert( is_string( $baseline_json ) && strlen( $baseline_json ) <= 2000, 'preflight', 'selected-options-row-image-at-most-2000-bytes' );
	} catch ( Throwable ) {
		$observer_database->close();
		throw new RuntimeException( 'preflight: native WordPress database verification failed.' );
	}

	$baseline_image                   = $baseline_rows;
	$helper_handles                   = array();
	$observer_locks                   = array();
	$owned_refresh_markers            = array();
	$installed_filters                = array();
	$successful_apis                  = array();
	$measurements                     = array();
	$active_case                      = 'preflight';
	$own_transaction_open             = false;
	$foreign_transaction_control_seen = false;
	$observer_lock_acquired           = static function ( string $key ) use ( $observer_get_lock, &$observer_locks ) {
		$result = $observer_get_lock( $key );
		if ( in_array( $result, array( 1, '1' ), true ) ) {
			$observer_locks[ $key ] = true;
		}
		return $result;
	};
	$release_observer_lock            = static function ( string $key ) use ( $observer_release_lock, $observer_lock_owner, $observer_connection, &$observer_locks ) {
		$owner = $observer_lock_owner( $key );
		if ( isset( $observer_locks[ $key ] ) && (string) $observer_connection === (string) $owner ) {
			$result = $observer_release_lock( $key );
			if ( in_array( $result, array( 1, '1' ), true ) ) {
				unset( $observer_locks[ $key ] );
			}
			return $result;
		}
		return null;
	};
	$service_option                   = static function ( string $service, string $suffix ): string {
		$prefix = 'youtube' === $service ? 'free_library_youtube_' : 'free_library_google_drive_';
		return $prefix . $suffix;
	};
	$seed_shared_credentials          = static function () use ( $write_option ): void {
		$write_option( 'free_library_google_oauth_client_id', 'fixture-shared-client-id' );
		$write_option( 'free_library_google_oauth_client_secret', 'fixture-shared-client-secret' );
	};
	$seed_service                     = static function ( string $service ) use ( $seed_shared_credentials, $service_option, $write_option, $cache_keys, $refresh_lock_keys, $read_option, &$owned_refresh_markers ): void {
		if ( isset( $owned_refresh_markers[ $service ] ) && $read_option( $refresh_lock_keys[ $service ] ) === $owned_refresh_markers[ $service ] ) {
			delete_option( $refresh_lock_keys[ $service ] );
			wp_cache_delete( $refresh_lock_keys[ $service ], 'options' );
			unset( $owned_refresh_markers[ $service ] );
		}
		$seed_shared_credentials();
		$write_option( $service_option( $service, 'refresh_token' ), 'fixture-' . $service . '-refresh-original' );
		$write_option( $service_option( $service, 'token_client_id' ), 'fixture-shared-client-id' );
		$write_option( $service_option( $service, 'refresh_token_expires_at' ), time() + 86400 );
		Free_Library_Google_Token_Coordinator::clear( $service );
		delete_transient( $cache_keys[ $service ] );
	};
	$api_for_refresh                  = static function ( string $service, callable $request_callback ) use ( $api_classes, $set_private ) {
		$mock_handler = new \GuzzleHttp\Handler\MockHandler(
			array(
				static function ( $request, $options ) use ( $request_callback ) {
					return $request_callback( $request, $options );
				},
			)
		);
		$stack        = \GuzzleHttp\HandlerStack::create( $mock_handler );
		$http_client  = new \GuzzleHttp\Client(
			array(
				'handler'     => $stack,
				'http_errors' => false,
			)
		);
		$credentials  = Free_Library_Google_OAuth_Credentials::get_client_credentials( $service );
		$client       = new \Google_Client();
		$client->setClientId( $credentials['client_id'] );
		$client->setClientSecret( $credentials['client_secret'] );
		$client->setRedirectUri( 'http://localhost/google-refresh-rehearsal' );
		$client->setAccessType( 'offline' );
		$client->setHttpClient( $http_client );
		$client->setAccessToken(
			array(
				'access_token' => 'fixture-' . $service . '-old-access',
				'token_type'   => 'Bearer',
				'expires_in'   => 1,
				'created'      => time() - 86400,
			)
		);
		$api_reflection = new ReflectionClass( $api_classes[ $service ] );
		$api            = $api_reflection->newInstanceWithoutConstructor();
		$set_private( $api, 'client', $client );
		$set_private( $api, 'client_credentials', $credentials );
		return array(
			'api'    => $api,
			'client' => $client,
		);
	};
	$assert_replacement_state         = static function ( string $service, string $replacement_id, string $replacement_secret, string $replacement_token, int $replacement_expiry, string $replacement_access ) use ( $service_option, $cache_keys ): bool {
		$cached                 = get_transient( $cache_keys[ $service ] );
		$stored_refresh_token   = get_option( $service_option( $service, 'refresh_token' ) );
		$stored_client_id       = get_option( 'free_library_google_oauth_client_id' );
		$stored_client_secret   = get_option( 'free_library_google_oauth_client_secret' );
		$stored_token_client_id = get_option( $service_option( $service, 'token_client_id' ) );
		$stored_refresh_expiry  = get_option( $service_option( $service, 'refresh_token_expires_at' ) );
		$stored_access_token    = is_array( $cached ) ? ( $cached['access_token'] ?? null ) : null;
		return hash_equals( $replacement_token, (string) $stored_refresh_token )
			&& hash_equals( $replacement_id, (string) $stored_client_id )
			&& hash_equals( $replacement_secret, (string) $stored_client_secret )
			&& hash_equals( $replacement_id, (string) $stored_token_client_id )
			&& (string) $replacement_expiry === (string) $stored_refresh_expiry
			&& is_array( $cached )
			&& hash_equals( $replacement_access, (string) $stored_access_token );
	};

	try {
		$active_case   = 'settings_scope';
		$settings_lock = Free_Library_Settings_Lock::acquire();
		$assert( $settings_lock instanceof Free_Library_Settings_Lock, $active_case, 'native-helper-acquired-idle-session' );
		$helper_handles[] = $settings_lock;
		$assert( Free_Library_Settings_Lock::current() === $settings_lock && $settings_lock->is_current(), $active_case, 'fresh-current-owner-proof' );
		$assert( 'busy' === Free_Library_Settings_Lock::acquire(), $active_case, 'nested-acquisition-is-busy' );
		$assert( in_array( $observer_get_lock( $settings_lock_key ), array( 0, '0' ), true ), $active_case, 'observer-cannot-acquire-while-held' );
		$settings_lock->release();
		$assert( null === Free_Library_Settings_Lock::current(), $active_case, 'release-consumes-current-handle' );
		$assert( in_array( $observer_lock_acquired( $settings_lock_key ), array( 1, '1' ), true ), $active_case, 'release-permits-independent-observer' );
		$assert( in_array( $release_observer_lock( $settings_lock_key ), array( 1, '1' ), true ), $active_case, 'observer-releases-its-own-lock' );

		$observer_held = $observer_lock_acquired( $settings_lock_key );
		$assert( in_array( $observer_held, array( 1, '1' ), true ), $active_case, 'observer-held-probe-lock' );
		$service_acquire = new ReflectionMethod( Free_Library_Settings_Service::class, 'acquire_lock' );

		$service_release = new ReflectionMethod( Free_Library_Settings_Service::class, 'release_lock' );

		$busy_result = $service_acquire->invoke( null );
		$assert( is_wp_error( $busy_result ) && 'settings_busy' === $busy_result->get_error_code(), $active_case, 'settings-wrapper-maps-observer-owner-to-busy' );
		$assert( in_array( $release_observer_lock( $settings_lock_key ), array( 1, '1' ), true ), $active_case, 'observer-busy-probe-cleaned' );

		$wrapped_lock = $service_acquire->invoke( null );
		$assert( $wrapped_lock instanceof Free_Library_Settings_Lock, $active_case, 'settings-wrapper-acquires-shared-helper' );
		$helper_handles[] = $wrapped_lock;
		try {
			$bind_database( $observer_database );
			$service_release->invoke( null, $wrapped_lock );
		} finally {
			$bind_database( $original_database );
		}
		$assert( in_array( $observer_lock_acquired( $settings_lock_key ), array( 1, '1' ), true ), $active_case, 'wrapper-releases-captured-original-session' );
		$assert( in_array( $release_observer_lock( $settings_lock_key ), array( 1, '1' ), true ), $active_case, 'wrapper-release-probe-cleaned' );
		$measurements[ $active_case ] = array(
			'nested_refusal'               => 'busy',
			'observer_blocked_while_held'  => true,
			'release_enabled_observer'     => true,
			'settings_wrapper_busy_code'   => 'settings_busy',
			'wrapper_release_used_capture' => true,
		);

		$active_case                      = 'global_rebind_boundary';
		$boundary_triggered               = false;
		$foreign_transaction_control_seen = false;
		$filter                           = static function ( $query ) use ( &$boundary_triggered, &$foreign_transaction_control_seen, &$own_transaction_open, $original_database, $observer_database, $bind_database, $witness_name, $table ) {
			$trimmed_query = ltrim( (string) $query );
			if ( 0 === stripos( $trimmed_query, 'COMMIT' ) || 0 === stripos( $trimmed_query, 'ROLLBACK' ) ) {
				$foreign_transaction_control_seen = true;
			}
			if ( ! $boundary_triggered && false !== stripos( (string) $query, 'GET_LOCK' ) ) {
				$boundary_triggered   = true;
				$started              = $original_database->query( 'START TRANSACTION' );
				$own_transaction_open = false !== $started;
				if ( $own_transaction_open ) {
					$original_database->insert(
						$table,
						array(
							'option_name'  => $witness_name,
							'option_value' => 'fixture-uncommitted-witness',
							'autoload'     => 'no',
						),
						array( '%s', '%s', '%s' )
					);
				}
				$bind_database( $observer_database );
			}
			return $query;
		};
		add_filter( 'query', $filter, 99 );
		$installed_filters[] = $filter;
		$boundary_result     = null;
		try {
			$boundary_result = Free_Library_Settings_Lock::acquire();
		} finally {
			remove_filter( 'query', $filter, 99 );
			$bind_database( $original_database );
			$installed_filters = array_values( array_filter( $installed_filters, static fn( $item ) => $item !== $filter ) );
		}
		if ( $boundary_result instanceof Free_Library_Settings_Lock ) {
			$helper_handles[] = $boundary_result;
		}
			$assert( $boundary_triggered && 'unavailable' === $boundary_result, $active_case, 'global-rebind-yields-no-helper-handle' );
		$assert( null === Free_Library_Settings_Lock::current(), $active_case, 'global-rebind-left-no-current-helper-owner' );
		$assert( $own_transaction_open && true === Free_Library_Transaction_State::is_active( $original_database ), $active_case, 'foreign-caller-transaction-remains-active' );
		$assert( 'fixture-uncommitted-witness' === $original_database->get_var( $original_database->prepare( 'SELECT option_value FROM %i WHERE option_name=%s', $table, $witness_name ) ), $active_case, 'original-session-sees-uncommitted-witness' );
		$assert( null === $observer_database->get_var( $observer_database->prepare( 'SELECT option_value FROM %i WHERE option_name=%s', $table, $witness_name ) ), $active_case, 'observer-cannot-see-uncommitted-witness' );
		$assert( ! $foreign_transaction_control_seen, $active_case, 'helper-did-not-commit-or-rollback-foreign-work' );
		$assert( null === $observer_database->get_var( $observer_database->prepare( 'SELECT IS_USED_LOCK(%s)', $settings_lock_key ) ), $active_case, 'failed-acquisition-left-no-settings-lock' );
		$rollback_result = $original_database->query( 'ROLLBACK' );
		if ( false !== $rollback_result ) {
			$own_transaction_open = false;
		}
		$assert( false !== $rollback_result, $active_case, 'fixture-rolled-back-only-its-witness-transaction' );
		$assert( null === $original_database->get_var( $original_database->prepare( 'SELECT option_value FROM %i WHERE option_name=%s', $table, $witness_name ) ), $active_case, 'fixture-rollback-removed-witness' );
		$measurements[ $active_case ] = array(
			'acquisition_refused'                        => true,
			'foreign_transaction_preserved'              => true,
			'witness_uncommitted_until_fixture_rollback' => true,
			'helper_transaction_control_seen'            => false,
		);

		$active_case  = 'release_reconnect_boundary';
		$release_lock = Free_Library_Settings_Lock::acquire();
		$assert( $release_lock instanceof Free_Library_Settings_Lock, $active_case, 'native-helper-acquired-before-reconnect' );
		$helper_handles[]     = $release_lock;
		$old_connection       = $connection_id( $original_database );
		$release_interleaving = false;
		$new_connection       = null;
		$filter               = static function ( $query ) use ( &$release_interleaving, &$new_connection, $original_database, $observer_lock_acquired, $settings_lock_key, $connection_id ) {
			if ( ! $release_interleaving && false !== stripos( (string) $query, 'RELEASE_LOCK' ) ) {
				$release_interleaving = true;
				$original_database->close();
				$observer_lock_acquired( $settings_lock_key );
				$original_database->db_connect( false );
				$new_connection = $connection_id( $original_database );
			}
			return $query;
		};
		add_filter( 'query', $filter, 99 );
		$installed_filters[] = $filter;
		try {
			$release_lock->release();
		} finally {
			remove_filter( 'query', $filter, 99 );
			$bind_database( $original_database );
			$installed_filters = array_values( array_filter( $installed_filters, static fn( $item ) => $item !== $filter ) );
		}
		$assert( $release_interleaving && null !== $old_connection && null !== $new_connection && $old_connection !== $new_connection, $active_case, 'release-boundary-reconnected-to-distinct-native-session' );
		$assert( null === Free_Library_Settings_Lock::current() && ! $release_lock->is_current(), $active_case, 'old-helper-handle-consumed' );
		$assert( (string) $observer_connection === (string) $observer_lock_owner( $settings_lock_key ), $active_case, 'guarded-release-preserved-successor-owner' );
		$assert( $new_connection === $connection_id( $original_database ), $active_case, 'reconnected-session-snapshot-remains-current' );
		$release_lock->release();
		$assert( (string) $observer_connection === (string) $observer_lock_owner( $settings_lock_key ), $active_case, 'old-handle-repeat-release-is-idempotent' );
		$assert( in_array( $release_observer_lock( $settings_lock_key ), array( 1, '1' ), true ), $active_case, 'successor-owner-released-by-observer' );
		$assert( null === $observer_lock_owner( $settings_lock_key ), $active_case, 'successor-lock-cleaned' );
		$measurements[ $active_case ] = array(
			'connection_changed'            => true,
			'old_handle_consumed'           => true,
			'successor_owner_preserved'     => true,
			'repeat_release_was_idempotent' => true,
		);

		$active_case = 'provider_success';
		$seed_service( 'drive' );
		$seed_service( 'youtube' );
		foreach ( array( 'drive', 'youtube' ) as $service ) {
			$service_start         = time();
			$callback_observations = array(
				'oauth_requests'      => 0,
				'nested_busy'         => false,
				'observer_blocked'    => false,
				'lease_expired'       => false,
				'settings_owner_seen' => false,
			);
			$api_bundle            = $api_for_refresh(
				$service,
				static function ( $request ) use ( &$callback_observations, $service, $observer_get_lock, $settings_lock_key, $refresh_lock_keys, $read_option, $write_option, &$helper_handles, &$owned_refresh_markers ) {
					$path = $request->getUri()->getPath();
					if ( ! str_ends_with( $path, '/token' ) ) {
						return new \GuzzleHttp\Psr7\Response( 500, array( 'Content-Type' => 'application/json' ), '{}' );
					}
					++$callback_observations['oauth_requests'];
					$held = Free_Library_Settings_Lock::current();
					$callback_observations['settings_owner_seen'] = $held instanceof Free_Library_Settings_Lock;
					if ( $held instanceof Free_Library_Settings_Lock ) {
						$helper_handles[] = $held;
					}
					$callback_observations['nested_busy']      = 'busy' === Free_Library_Settings_Lock::acquire();
					$callback_observations['observer_blocked'] = in_array( $observer_get_lock( $settings_lock_key ), array( 0, '0' ), true );
					$lease                                     = $read_option( $refresh_lock_keys[ $service ] );
					if ( is_array( $lease ) && isset( $lease['owner'], $lease['expires_at'] ) && is_string( $lease['owner'] ) && is_int( $lease['expires_at'] ) ) {
						$lease['expires_at'] = time() - 1;
						$write_option( $refresh_lock_keys[ $service ], $lease );
						$owned_refresh_markers[ $service ]      = $lease;
						$callback_observations['lease_expired'] = true;
					}
					$response = array(
						'access_token'             => 'fixture-' . $service . '-access-rotated',
						'expires_in'               => 3600,
						'created'                  => time(),
						'token_type'               => 'Bearer',
						'scope'                    => 'fixture-scope',
						'refresh_token'            => 'fixture-' . $service . '-refresh-rotated',
						'refresh_token_expires_in' => 7200,
					);
					return new \GuzzleHttp\Psr7\Response(
						200,
						array( 'Content-Type' => 'application/json' ),
						wp_json_encode( $response )
					);
				}
			);
			$assert( true === $api_bundle['client']->isAccessTokenExpired(), $service . '-success', 'injected-real-sdk-token-starts-expired' );
			$result = $api_bundle['api']->refresh_access_token_if_needed();
			$assert( is_array( $result ) && ! is_wp_error( $result ), $service . '-success', 'real-provider-refresh-completed' );
			$assert( 1 === $callback_observations['oauth_requests'], $service . '-success', 'one-mocked-oauth-token-request' );
			$assert( $callback_observations['settings_owner_seen'] && $callback_observations['nested_busy'], $service . '-success', 'settings-scope-remained-nonrecursive-during-sdk-call' );
			$assert( $callback_observations['observer_blocked'], $service . '-success', 'observer-could-not-enter-during-sdk-call' );
			$assert( $callback_observations['lease_expired'], $service . '-success', 'refresh-marker-expired-without-sleep' );
			$rotated_refresh_token = 'fixture-' . $service . '-refresh-rotated';
			$stored_refresh_token  = get_option( $service_option( $service, 'refresh_token' ) );
			$assert( hash_equals( $rotated_refresh_token, (string) $stored_refresh_token ), $service . '-success', 'rotated-refresh-token-persisted' );
			$assert( 'fixture-shared-client-id' === get_option( $service_option( $service, 'token_client_id' ) ), $service . '-success', 'token-client-metadata-persisted' );
			$expiry = get_option( $service_option( $service, 'refresh_token_expires_at' ) );
			$assert( is_numeric( $expiry ) && (int) $expiry >= $service_start + 7000, $service . '-success', 'refresh-expiry-metadata-persisted' );
			$cached              = get_transient( $cache_keys[ $service ] );
			$cached_access_token = is_array( $cached ) ? ( $cached['access_token'] ?? '' ) : '';
			$assert( is_array( $cached ) && hash_equals( 'fixture-' . $service . '-access-rotated', (string) $cached_access_token ) && ! array_key_exists( 'refresh_token', $cached ), $service . '-success', 'access-only-coordinator-cache-persisted' );
			$sdk_token        = $api_bundle['client']->getAccessToken();
			$sdk_access_token = is_array( $sdk_token ) ? ( $sdk_token['access_token'] ?? '' ) : '';
			$assert( is_array( $sdk_token ) && hash_equals( 'fixture-' . $service . '-access-rotated', (string) $sdk_access_token ) && ! array_key_exists( 'refresh_token', $sdk_token ), $service . '-success', 'real-sdk-client-exposes-no-refresh-token' );
			$expired_marker = $read_option( $refresh_lock_keys[ $service ] );
			$assert( is_array( $expired_marker ) && is_int( $expired_marker['expires_at'] ?? null ) && $expired_marker['expires_at'] < time(), $service . '-success', 'expired-lease-did-not-revoke-current-settings-owner' );
			$owned_expired_marker = $owned_refresh_markers[ $service ] ?? null;
			$assert( $expired_marker === $owned_expired_marker, $service . '-success', 'expired-marker-matches-exact-synthetic-mutation' );
			$successful_apis[ $service ]                   = $api_bundle;
			$measurements[ $service . '_refresh_success' ] = array(
				'oauth_token_requests'                     => 1,
				'rotated_refresh_token_persisted'          => true,
				'client_binding_and_expiry_saved'          => true,
				'access_cache_saved_without_refresh_token' => true,
				'sdk_client_has_no_refresh_token'          => true,
				'advisory_owner_survived_expired_refresh_marker' => true,
			);
			delete_option( $refresh_lock_keys[ $service ] );
			wp_cache_delete( $refresh_lock_keys[ $service ], 'options' );
			$assert( null === $read_option( $refresh_lock_keys[ $service ] ), $service . '-success', 'fixture-removed-exact-expired-marker-after-assertion' );
			unset( $owned_refresh_markers[ $service ] );
		}

		$active_case   = 'implicit_refresh';
		$drive_client  = $successful_apis['drive']['client'];
		$exposed_token = $drive_client->getAccessToken();
		$assert( is_array( $exposed_token ) && ! empty( $exposed_token['access_token'] ) && ! array_key_exists( 'refresh_token', $exposed_token ), $active_case, 'exposed-sdk-token-is-access-only' );
		$drive_client->setAccessToken(
			array(
				'access_token' => $exposed_token['access_token'],
				'token_type'   => 'Bearer',
				'expires_in'   => 1,
				'created'      => time() - 86400,
			)
		);
		$assert( true === $drive_client->isAccessTokenExpired(), $active_case, 'same-sdk-client-token-marked-expired' );
		$implicit_counts = array(
			'oauth_requests'    => 0,
			'ordinary_requests' => 0,
		);
		$mock_handler    = new \GuzzleHttp\Handler\MockHandler(
			array(
				static function ( $request ) use ( &$implicit_counts ) {
					if ( str_ends_with( $request->getUri()->getPath(), '/token' ) ) {
						++$implicit_counts['oauth_requests'];
						return new \GuzzleHttp\Psr7\Response(
							200,
							array( 'Content-Type' => 'application/json' ),
							wp_json_encode(
								array(
									'access_token' => 'fixture-unexpected-implicit-access',
									'expires_in'   => 3600,
									'token_type'   => 'Bearer',
								)
							)
						);
					}
					++$implicit_counts['ordinary_requests'];
					return new \GuzzleHttp\Psr7\Response( 200, array( 'Content-Type' => 'text/plain' ), 'fixture response' );
				},
			)
		);
		$implicit_http   = new \GuzzleHttp\Client(
			array(
				'handler'     => \GuzzleHttp\HandlerStack::create( $mock_handler ),
				'http_errors' => false,
			)
		);
		$drive_client->setHttpClient( $implicit_http );
		$authorized_http   = $drive_client->authorize( $implicit_http );
		$ordinary_response = $authorized_http->send( new \GuzzleHttp\Psr7\Request( 'GET', 'https://api.invalid/google-refresh-rehearsal' ) );
		$assert( 200 === $ordinary_response->getStatusCode() && 1 === $implicit_counts['ordinary_requests'], $active_case, 'mocked-ordinary-sdk-request-completed' );
		$assert( 0 === $implicit_counts['oauth_requests'], $active_case, 'expired-access-only-token-caused-no-oauth-refresh' );
		$measurements[ $active_case ] = array(
			'ordinary_request_completed'    => true,
			'oauth_token_requests'          => 0,
			'exposed_token_was_access_only' => true,
		);

		$active_case = 'deauthorize_revoke_context_drift';
		$service     = 'drive';
		$seed_service( $service );
		$replacement_id      = 'fixture-replacement-client-drive-revoke';
		$replacement_secret  = 'fixture-replacement-secret-drive-revoke';
		$replacement_token   = 'fixture-drive-replacement-refresh-revoke';
		$replacement_access  = 'fixture-drive-replacement-access-revoke';
		$replacement_expiry  = time() + 7200;
		$revoke_observations = array(
			'requests'            => 0,
			'settings_owner_seen' => false,
			'nested_busy'         => false,
			'observer_blocked'    => false,
		);
		$api_bundle          = $api_for_refresh(
			$service,
			static function ( $request ) use ( &$revoke_observations, $replacement_id, $replacement_secret, $replacement_token, $replacement_expiry, $replacement_access, $write_option, $service_option, $cache_keys, $observer_get_lock, $settings_lock_key, &$helper_handles ) {
				if ( '/revoke' !== $request->getUri()->getPath() ) {
					return new \GuzzleHttp\Psr7\Response( 500, array( 'Content-Type' => 'text/plain' ), 'unexpected mocked request' );
				}
				++$revoke_observations['requests'];
				$held                                       = Free_Library_Settings_Lock::current();
				$revoke_observations['settings_owner_seen'] = $held instanceof Free_Library_Settings_Lock && $held->is_current();
				if ( $held instanceof Free_Library_Settings_Lock ) {
					$helper_handles[] = $held;
				}
				$revoke_observations['nested_busy']      = 'busy' === Free_Library_Settings_Lock::acquire();
				$revoke_observations['observer_blocked'] = in_array( $observer_get_lock( $settings_lock_key ), array( 0, '0' ), true );
				$write_option( 'free_library_google_oauth_client_id', $replacement_id );
				$write_option( 'free_library_google_oauth_client_secret', $replacement_secret );
				$write_option( $service_option( 'drive', 'refresh_token' ), $replacement_token );
				$write_option( $service_option( 'drive', 'token_client_id' ), $replacement_id );
				$write_option( $service_option( 'drive', 'refresh_token_expires_at' ), $replacement_expiry );
				set_transient(
					$cache_keys['drive'],
					array(
						'access_token' => $replacement_access,
						'token_type'   => 'Bearer',
						'expires_in'   => 3600,
						'created'      => time(),
					),
					3600
				);
				return new \GuzzleHttp\Psr7\Response( 200, array( 'Content-Type' => 'text/plain' ), '' );
			}
		);
		$deauthorize_lock    = Free_Library_Settings_Lock::acquire();
		$assert( $deauthorize_lock instanceof Free_Library_Settings_Lock, $active_case, 'disconnect-command-acquired-settings-owner' );
		$helper_handles[] = $deauthorize_lock;
		try {
			$deauthorize_result = $api_bundle['api']->deauthorize();
		} finally {
			$deauthorize_lock->release();
		}
		$assert( false === $deauthorize_result, $active_case, 'disconnect-completion-matches-current-context-proof' );
		$revoke_state_preserved = $assert_replacement_state( $service, $replacement_id, $replacement_secret, $replacement_token, $replacement_expiry, $replacement_access );
		$assert( 1 === $revoke_observations['requests'], $active_case, 'one-mocked-real-sdk-revoke-request' );
		$assert( $revoke_observations['settings_owner_seen'] && $revoke_observations['nested_busy'] && $revoke_observations['observer_blocked'], $active_case, 'revoke-ran-under-shared-nonrecursive-settings-scope' );
		$assert( $revoke_state_preserved, $active_case, 'newer-replacement-grant-retained-after-revoke-context-drift' );
		$measurements[ $active_case ] = array(
			'revoke_requests'                   => 1,
			'settings_scope_held_during_revoke' => true,
			'replacement_grant_retained'        => true,
			'response_kind'                     => 'mocked-sdk-success-with-context-drift',
		);

		$active_case = 'deauthorize_missing_credentials';
		$service     = 'drive';
		$seed_service( $service );
		$missing_credentials_requests = 0;
		$api_bundle                   = $api_for_refresh(
			$service,
			static function () use ( &$missing_credentials_requests ) {
				++$missing_credentials_requests;
				return new \GuzzleHttp\Psr7\Response( 200, array( 'Content-Type' => 'text/plain' ), '' );
			}
		);
		delete_option( 'free_library_google_oauth_client_id' );
		delete_option( 'free_library_google_oauth_client_secret' );
		$set_private( $api_bundle['api'], 'client_credentials', Free_Library_Google_OAuth_Credentials::get_client_credentials( $service ) );
		$deauthorize_lock = Free_Library_Settings_Lock::acquire();
		$assert( $deauthorize_lock instanceof Free_Library_Settings_Lock, $active_case, 'disconnect-command-acquired-settings-owner' );
		$helper_handles[] = $deauthorize_lock;
		try {
			$deauthorize_result = $api_bundle['api']->deauthorize();
		} finally {
			$deauthorize_lock->release();
		}
		$assert( true === $deauthorize_result, $active_case, 'disconnect-completion-matches-current-context-proof' );
		$assert( 0 === $missing_credentials_requests, $active_case, 'no-mocked-provider-request-with-missing-credentials' );
		$assert( null === $read_option( 'free_library_google_oauth_client_id' ), $active_case, 'missing-client-id-remains-absent' );
		$assert( null === $read_option( 'free_library_google_oauth_client_secret' ), $active_case, 'missing-client-secret-remains-absent' );
		$assert( null === $read_option( $service_option( $service, 'refresh_token' ) ), $active_case, 'orphan-refresh-token-cleared-without-provider-request' );
		$assert( null === $read_option( $service_option( $service, 'token_client_id' ) ), $active_case, 'orphan-client-metadata-cleared-without-provider-request' );
		$assert( null === $read_option( $service_option( $service, 'refresh_token_expires_at' ) ), $active_case, 'orphan-expiry-metadata-cleared-without-provider-request' );
		$assert( false === get_transient( $cache_keys[ $service ] ), $active_case, 'orphan-access-cache-cleared-without-provider-request' );
		$assert( null === $get_private( $api_bundle['api'], 'client' ), $active_case, 'sdk-client-discarded-after-local-clear' );
		$measurements[ $active_case ] = array(
			'provider_requests'                         => 0,
			'orphan_refresh_token_and_metadata_cleared' => true,
			'orphan_access_cache_cleared'               => true,
		);

		$active_case        = 'stale_publication_refusal';
		$stale_scenarios    = array(
			array(
				'service'  => 'drive',
				'response' => 'success',
				'suffix'   => 'drive-success',
			),
			array(
				'service'  => 'youtube',
				'response' => 'invalid_grant',
				'suffix'   => 'youtube-invalid-grant',
			),
			array(
				'service'  => 'drive',
				'response' => 'throw',
				'suffix'   => 'drive-throw',
			),
		);
		$stale_measurements = array();
		foreach ( $stale_scenarios as $scenario ) {
			$service = $scenario['service'];
			$kind    = $scenario['response'];
			$seed_service( $service );
			$replacement_id     = 'fixture-replacement-client-' . $scenario['suffix'];
			$replacement_secret = 'fixture-replacement-secret-' . $scenario['suffix'];
			$replacement_token  = 'fixture-' . $service . '-replacement-refresh';
			$replacement_access = 'fixture-' . $service . '-replacement-access';
			$replacement_expiry = time() + 7200;
			$callback_count     = 0;
			$api_bundle         = $api_for_refresh(
				$service,
				static function () use ( &$callback_count, $kind, $service, $replacement_id, $replacement_secret, $replacement_token, $replacement_expiry, $replacement_access, $write_option, $service_option, $cache_keys ) {
					++$callback_count;
					$write_option( 'free_library_google_oauth_client_id', $replacement_id );
					$write_option( 'free_library_google_oauth_client_secret', $replacement_secret );
					$write_option( $service_option( $service, 'refresh_token' ), $replacement_token );
					$write_option( $service_option( $service, 'token_client_id' ), $replacement_id );
					$write_option( $service_option( $service, 'refresh_token_expires_at' ), $replacement_expiry );
					set_transient(
						$cache_keys[ $service ],
						array(
							'access_token' => $replacement_access,
							'token_type'   => 'Bearer',
							'expires_in'   => 3600,
							'created'      => time(),
						),
						3600
					);
					if ( 'throw' === $kind ) {
						throw new RuntimeException( 'Synthetic invalid_grant transport failure.' );
					}
					if ( 'invalid_grant' === $kind ) {
						return new \GuzzleHttp\Psr7\Response(
							400,
							array( 'Content-Type' => 'application/json' ),
							wp_json_encode( array( 'error' => 'invalid_grant' ) )
						);
					}
					return new \GuzzleHttp\Psr7\Response(
						200,
						array( 'Content-Type' => 'application/json' ),
						wp_json_encode(
							array(
								'access_token'             => 'fixture-' . $service . '-stale-access',
								'expires_in'               => 3600,
								'token_type'               => 'Bearer',
								'refresh_token'            => 'fixture-' . $service . '-stale-refresh',
								'refresh_token_expires_in' => 3600,
							)
						)
					);
				}
			);
			$result             = $api_bundle['api']->refresh_access_token_if_needed();
			$state_preserved    = $assert_replacement_state( $service, $replacement_id, $replacement_secret, $replacement_token, $replacement_expiry, $replacement_access );
			$assert( 1 === $callback_count, $active_case, 'mock-handler-mutated-selected-state-once' );
			$assert( is_wp_error( $result ), $active_case, 'stale-sdk-result-refused' );
			$assert( $state_preserved, $active_case, 'replacement-credentials-token-metadata-and-cache-preserved' );
			$assert( null === $get_private( $api_bundle['api'], 'client' ), $active_case, 'stale-sdk-client-discarded' );
			$stale_measurements[ $scenario['suffix'] ] = array(
				'stale_result_refused'        => true,
				'replacement_state_preserved' => true,
				'sdk_client_discarded'        => true,
				'response_kind'               => $kind,
			);
		}
		$measurements[ $active_case ] = $stale_measurements;

		$active_case = 'metadata_write_failure';
		$service     = 'drive';
		$seed_service( $service );
		$token_client_id_option = $service_option( $service, 'token_client_id' );
		$seeded_expiry          = get_option( $service_option( $service, 'refresh_token_expires_at' ) );
		delete_option( $token_client_id_option );
		wp_cache_delete( $token_client_id_option, 'options' );
		$metadata_failure_count        = 0;
		$metadata_oauth_requests       = 0;
		$metadata_connection           = $connection_id( $original_database );
		$metadata_lease_before_failure = null;
		$metadata_failure_filter       = static function ( $query ) use ( &$metadata_failure_count, $token_client_id_option, $table, $original_database ) {
			$sql = ltrim( (string) $query );
			if (
				0 === stripos( $sql, 'INSERT' ) || 0 === stripos( $sql, 'UPDATE' )
			) {
				if ( false !== strpos( $sql, $token_client_id_option ) ) {
					++$metadata_failure_count;
					return $original_database->prepare(
						'INSERT INTO %i (%i) VALUES (1)',
						$table,
						'free_library_rehearsal_missing_column'
					);
				}
			}
			return $query;
		};
		$previous_suppression          = $original_database->suppress_errors( true );
		$assert( is_bool( $previous_suppression ), $active_case, 'captured-original-suppression-state' );
		add_filter( 'query', $metadata_failure_filter, 99 );
		$installed_filters[] = $metadata_failure_filter;
		$api_bundle          = null;
		$result              = null;
		try {
			$api_bundle = $api_for_refresh(
				$service,
				static function ( $request ) use ( &$metadata_oauth_requests, &$metadata_lease_before_failure, $refresh_lock_keys, $service, $read_option ) {
					if ( str_ends_with( $request->getUri()->getPath(), '/token' ) ) {
						++$metadata_oauth_requests;
						$metadata_lease_before_failure = $read_option( $refresh_lock_keys[ $service ] );
					}
					return new \GuzzleHttp\Psr7\Response(
						200,
						array( 'Content-Type' => 'application/json' ),
						wp_json_encode(
							array(
								'access_token'             => 'fixture-drive-access-before-metadata-failure',
								'expires_in'               => 3600,
								'token_type'               => 'Bearer',
								'refresh_token'            => 'fixture-drive-refresh-retained-after-metadata-failure',
								'refresh_token_expires_in' => 3600,
							)
						)
					);
				}
			);
			$result     = $api_bundle['api']->refresh_access_token_if_needed();
		} finally {
			remove_filter( 'query', $metadata_failure_filter, 99 );
			$installed_filters    = array_values( array_filter( $installed_filters, static fn( $item ) => $item !== $metadata_failure_filter ) );
			$restored_suppression = $original_database->suppress_errors( $previous_suppression );
		}
		$current_suppression = get_object_vars( $original_database )['suppress_errors'] ?? null;
		$assert( true === $restored_suppression && $current_suppression === $previous_suppression, $active_case, 'captured-original-suppression-restored' );
		$assert( 1 === $metadata_failure_count, $active_case, 'one-real-engine-invalid-column-metadata-attempt' );
		$assert( 1 === $metadata_oauth_requests, $active_case, 'one-mocked-sdk-oauth-token-request' );
		$assert( is_wp_error( $result ), $active_case, 'metadata-failure-returned-finite-error' );
		$assert( 'fixture-shared-client-id' === get_option( 'free_library_google_oauth_client_id' ), $active_case, 'shared-client-id-retained' );
		$assert( 'fixture-shared-client-secret' === get_option( 'free_library_google_oauth_client_secret' ), $active_case, 'shared-client-secret-retained' );
		$stored_refresh_token = get_option( $service_option( $service, 'refresh_token' ) );
		$assert( hash_equals( 'fixture-drive-refresh-retained-after-metadata-failure', (string) $stored_refresh_token ), $active_case, 'already-rotated-refresh-token-retained' );
		$assert( null === $read_option( $token_client_id_option ), $active_case, 'failed-metadata-not-fabricated' );
		$stored_expiry = get_option( $service_option( $service, 'refresh_token_expires_at' ) );
		$assert( (string) $seeded_expiry === (string) $stored_expiry, $active_case, 'preexisting-expiry-metadata-retained' );
		$assert( false === get_transient( $cache_keys[ $service ] ), $active_case, 'metadata-failure-did-not-write-access-cache' );
		$assert( null === $get_private( $api_bundle['api'], 'client' ), $active_case, 'metadata-failure-discarded-sdk-client' );
		$assert( $metadata_connection === $connection_id( $original_database ), $active_case, 'metadata-failure-remained-on-captured-original-session' );
		$assert( null === $original_database->get_var( $original_database->prepare( 'SELECT IS_USED_LOCK(%s)', $settings_lock_key ) ), $active_case, 'metadata-failure-released-settings-scope-on-captured-original-session' );
		$assert( null === $observer_lock_owner( $settings_lock_key ), $active_case, 'metadata-failure-released-owned-settings-scope' );
		$retained_marker = $read_option( $refresh_lock_keys[ $service ] );
		$assert( null === $retained_marker || $retained_marker === $metadata_lease_before_failure, $active_case, 'refresh-marker-absent-or-exactly-fixture-owned-retained-marker' );
		if ( null !== $retained_marker ) {
			$owned_refresh_markers[ $service ] = $retained_marker;
			delete_option( $refresh_lock_keys[ $service ] );
			wp_cache_delete( $refresh_lock_keys[ $service ], 'options' );
			$assert( null === $read_option( $refresh_lock_keys[ $service ] ), $active_case, 'fixture-removed-exact-retained-marker-after-assertion' );
			unset( $owned_refresh_markers[ $service ] );
		}
		$measurements[ $active_case ] = array(
			'invalid_column_attempts'                => 1,
			'oauth_token_requests'                   => 1,
			'partial_rotated_refresh_token_retained' => true,
			'metadata_absent_after_failed_write'     => true,
			'preexisting_expiry_retained'            => true,
			'access_cache_not_written'               => true,
			'sdk_client_discarded'                   => true,
			'captured_original_session_released'     => true,
			'refresh_marker_retention_was_scoped'    => true,
			'captured_suppression_restored'          => true,
		);
	} catch ( Throwable $error ) {
		$failure = new RuntimeException( null !== $failed_assertion ? esc_html( $failed_assertion ) : $active_case . ': rehearsal stopped after a runtime failure.' );
	} finally {
		try {
			foreach ( $installed_filters as $filter ) {
				remove_filter( 'query', $filter, 99 );
			}
			$bind_database( $original_database );
			if ( $own_transaction_open && true === Free_Library_Transaction_State::is_active( $original_database ) ) {
				if ( false !== $original_database->query( 'ROLLBACK' ) ) {
					$own_transaction_open = false;
				}
			}
			foreach ( $helper_handles as $handle ) {
				if ( $handle instanceof Free_Library_Settings_Lock ) {
					$handle->release();
				}
			}
			foreach ( array_keys( $observer_locks ) as $key ) {
				$release_observer_lock( $key );
			}
			foreach ( $option_names as $option_name ) {
				delete_option( $option_name );
				wp_cache_delete( $option_name, 'options' );
			}
			foreach ( $cache_keys as $cache_key ) {
				delete_transient( $cache_key );
				wp_cache_delete( $cache_key, 'transient' );
				wp_cache_delete( '_transient_' . $cache_key, 'options' );
				wp_cache_delete( '_transient_timeout_' . $cache_key, 'options' );
			}
			wp_cache_delete( 'alloptions', 'options' );
			wp_cache_delete( 'notoptions', 'options' );
			$cleanup_rows = $option_snapshot( $original_database, $option_names, $table );
			if ( $cleanup_rows !== $baseline_image ) {
				$failure = new RuntimeException( 'cleanup: selected option rows did not return to their exact baseline image.' );
			}
			if ( $complete_option_snapshot( $original_database, $table ) !== $baseline_complete ) {
				$failure = new RuntimeException( 'cleanup: complete options image changed outside the owned synthetic rows.' );
			}
			$original_transaction_state = Free_Library_Transaction_State::is_active( $original_database );
			$observer_transaction_state = Free_Library_Transaction_State::is_active( $observer_database );
			if (
				Free_Library_Settings_Lock::current() !== null
				|| false !== $original_transaction_state
				|| false !== $observer_transaction_state
				|| null !== $observer_lock_owner( $settings_lock_key )
			) {
				$failure = new RuntimeException( 'cleanup: helper, transaction, or advisory ownership remained unresolved.' );
			}
			$probe_lock = Free_Library_Settings_Lock::acquire();
			if ( ! ( $probe_lock instanceof Free_Library_Settings_Lock ) ) {
				$failure = new RuntimeException( 'cleanup: fresh helper acquisition did not prove an empty owner state.' );
			} else {
				$probe_lock->release();
			}
		} catch ( Throwable $cleanup_error ) {
			$failure = new RuntimeException( 'cleanup: rehearsal could not prove complete scoped cleanup.' );
		} finally {
			$bind_database( $original_database );
			$observer_database->close();
		}
	}

	if ( isset( $failure ) ) {
		throw $failure;
	}

	$measurements['cleanup'] = array(
		'selected_options_restored_exactly'       => true,
		'complete_options_image_restored'         => true,
		'helper_scope_and_observer_locks_clear'   => true,
		'original_and_observer_transactions_idle' => true,
		'witness_and_transient_rows_removed'      => true,
	);
	return $measurements;
}

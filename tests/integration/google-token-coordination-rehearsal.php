<?php
/**
 * Native WordPress rehearsal for Google token cache and refresh coordination.
 *
 * The caller must provide an already bootstrapped, disposable WordPress CLI.
 * This file never bootstraps or installs WordPress.
 *
 * @package FreeLibraryTests
 */

declare( strict_types=1 );

/**
 * Exercise native token-lock contention, release, cache and transaction behavior.
 *
 * @return array<string,int|bool> Named behavioral results without token or owner values.
 * @throws RuntimeException When a native precondition or behavioral assertion fails.
 */
function filecmd_google_token_coordination_cases(): array {
	$assert = static function ( bool $condition, string $code ): void {
		if ( ! $condition ) {
			if ( function_exists( 'esc_html' ) ) {
				throw new RuntimeException( 'filecmd_google_token_coordination:' . esc_html( $code ) );
			}
			throw new RuntimeException( 'filecmd_google_token_coordination:precondition_failed' );
		}
	};

	$assert(
		'cli' === PHP_SAPI
		&& defined( 'ABSPATH' )
		&& defined( 'DB_NAME' )
		&& 1 === preg_match( '/\Afl_token_rehearsal_[a-f0-9]{8}\z/', (string) DB_NAME )
		&& '1' === getenv( 'FL_GOOGLE_TOKEN_REHEARSAL' ),
		'native_cli_guard'
	);
	$assert(
		defined( 'DB_USER' ) && defined( 'DB_PASSWORD' ) && defined( 'DB_HOST' ),
		'database_constants_missing'
	);

	$original = $GLOBALS['wpdb'] ?? null;
	$assert( $original instanceof wpdb, 'original_wpdb_missing' );
	if ( ! class_exists( 'Free_Library_Google_Token_Coordinator', false ) ) {
		require_once dirname( __DIR__, 2 ) . '/free-library/includes/class-free-library-google-token-coordinator.php';
	}
	$assert( class_exists( 'Free_Library_Google_Token_Coordinator', false ), 'coordinator_missing' );
	$assert( class_exists( 'Free_Library_Transaction_State', false ), 'transaction_state_missing' );
	$assert( is_string( $original->prefix ) && is_string( $original->options ) && '' === $original->last_error, 'original_database_unready' );
	$assert( false === Free_Library_Transaction_State::is_active( $original ), 'original_entry_transaction_active' );

	$observer             = null;
	$filters              = array();
	$grants               = array();
	$baseline             = null;
	$fixture_scope_proved = false;
	$fixture_tx_open      = false;
	$fixture_tx_owned     = false;
	$witness_name         = 'filecmd_google_token_tx_' . bin2hex( random_bytes( 8 ) );
	$witness_value        = 'fixture-witness-' . bin2hex( random_bytes( 8 ) );
	$lock_names           = array(
		'drive'   => 'free_library_google_refresh_lock_drive',
		'youtube' => 'free_library_google_refresh_lock_youtube',
	);
	$cache_names          = array(
		'drive'   => 'free_library_google_access_token_drive',
		'youtube' => 'free_library_google_access_token_youtube',
	);
	$selected_names       = array_values( $lock_names );
	foreach ( $cache_names as $cache_name ) {
		$selected_names[] = '_transient_' . $cache_name;
		$selected_names[] = '_transient_timeout_' . $cache_name;
	}
	$cleanup_errors = array();
	$failure        = null;
	$measurements   = array();
	$bind_database  = static function ( wpdb $connection ): void {
		// Keep every synthetic connection swap at this one fixture boundary.
		$GLOBALS['wpdb'] = $connection;
	};

	$option_rows = static function ( wpdb $connection, string $name ): array {
		$table = get_object_vars( $connection )['options'] ?? null;
		if ( ! is_string( $table ) || '' === $table ) {
			throw new RuntimeException( 'filecmd_google_token_coordination:options_table_missing' );
		}
		$rows = $connection->get_results(
			$connection->prepare( 'SELECT * FROM %i WHERE option_name=%s ORDER BY option_id LIMIT 2', $table, $name ),
			ARRAY_A
		);
		if ( ! is_array( $rows ) || count( $rows ) > 1 || '' !== $connection->last_error ) {
			throw new RuntimeException( 'filecmd_google_token_coordination:option_read_' . esc_html( $name ) );
		}
		return $rows;
	};

	$option_row = static function ( wpdb $connection, string $name ) use ( $option_rows ): ?array {
		$rows = $option_rows( $connection, $name );
		return $rows[0] ?? null;
	};

	$options_image = static function ( wpdb $connection ): array {
		$table = get_object_vars( $connection )['options'] ?? null;
		if ( ! is_string( $table ) || '' === $table ) {
			throw new RuntimeException( 'filecmd_google_token_coordination:options_table_missing' );
		}
		$rows = $connection->get_results(
			$connection->prepare( 'SELECT * FROM %i ORDER BY option_id LIMIT 2001', $table ),
			ARRAY_A
		);
		if ( ! is_array( $rows ) || count( $rows ) > 2000 || '' !== $connection->last_error ) {
			throw new RuntimeException( 'filecmd_google_token_coordination:options_image_unavailable_or_out_of_bounds' );
		}
		return $rows;
	};

	$has_option = static function ( array $rows, string $name ): bool {
		foreach ( $rows as $row ) {
			if ( isset( $row['option_name'] ) && $name === $row['option_name'] ) {
				return true;
			}
		}
		return false;
	};

	$remember_grant = static function ( string $service, string $owner, wpdb $connection ) use ( &$grants ): void {
		if ( '' !== $owner ) {
			$grants[] = array(
				'service'  => $service,
				'owner'    => $owner,
				'database' => $connection,
			);
		}
	};

	$marker_for_owner = static function ( ?array $row, string $owner, int $started, int $finished, string $code ) use ( $assert ): array {
		$assert( is_array( $row ) && isset( $row['option_value'] ) && is_string( $row['option_value'] ), $code . '_row_missing' );
		$marker = maybe_unserialize( $row['option_value'] );
		$assert(
			is_array( $marker )
			&& isset( $marker['owner'], $marker['expires_at'] )
			&& is_string( $marker['owner'] )
			&& $owner === $marker['owner']
			&& is_int( $marker['expires_at'] )
			&& $marker['expires_at'] >= $started + Free_Library_Google_Token_Coordinator::LOCK_TTL
			&& $marker['expires_at'] <= $finished + Free_Library_Google_Token_Coordinator::LOCK_TTL,
			$code . '_grant_marker_invalid'
		);
		return $marker;
	};

	$cache_has_exact_fields = static function ( $actual, array $expected, string $code ) use ( $assert ): void {
		$assert( is_array( $actual ), $code . '_cache_missing' );
		$actual_keys   = array_keys( $actual );
		$expected_keys = array_keys( $expected );
		sort( $actual_keys );
		sort( $expected_keys );
		$assert( $expected_keys === $actual_keys, $code . '_cache_field_set_invalid' );
		foreach ( $expected as $key => $value ) {
			$assert( $value === $actual[ $key ], $code . '_cache_value_invalid' );
		}
	};

	$is_lock_statement = static function ( string $query, string $operation, string $key ) use ( $original ): bool {
		$table = get_object_vars( $original )['options'] ?? null;
		if ( ! is_string( $table ) || '' === $table ) {
			return false;
		}
		$quoted_table = '`' . str_replace( '`', '``', $table ) . '`';
		$prefixes     = array(
			'insert' => 'INSERT IGNORE INTO ' . $quoted_table . ' ',
			'update' => 'UPDATE ' . $quoted_table . ' SET ',
			'delete' => 'DELETE FROM ' . $quoted_table . ' WHERE ',
		);
		$prefix       = $prefixes[ $operation ] ?? null;
		return is_string( $prefix )
			&& str_starts_with( ltrim( $query ), $prefix )
			&& str_contains( $query, "'" . esc_sql( $key ) . "'" );
	};

	$add_query_filter = static function ( callable $filter ) use ( &$filters ): void {
		$filters[] = $filter;
		add_filter( 'query', $filter, PHP_INT_MAX, 1 );
	};

	$remove_query_filter = static function ( callable $filter ) use ( &$filters ): void {
		remove_filter( 'query', $filter, PHP_INT_MAX );
		$filters = array_values(
			array_filter(
				$filters,
				static fn( $existing ): bool => $existing !== $filter
			)
		);
	};

	$release_grant = static function ( string $service, string $owner, wpdb $connection ) use ( $bind_database ): void {
		$previous = $GLOBALS['wpdb'] ?? null;
		$bind_database( $connection );
		try {
			Free_Library_Google_Token_Coordinator::release_refresh_lock( $service, $owner );
		} finally {
			$bind_database( $previous instanceof wpdb ? $previous : $connection );
		}
	};

	try {
		$observer = new wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
		$observer->set_prefix( $original->prefix );
		$assert(
			$observer instanceof wpdb
			&& $observer !== $original
			&& $observer->prefix === $original->prefix
			&& $observer->options === $original->options
			&& '' === $observer->last_error,
			'observer_connection_unready'
		);
		$original_connection_id = $original->get_var( 'SELECT CONNECTION_ID()' );
		$assert( '' === $original->last_error && is_scalar( $original_connection_id ), 'original_connection_id_unavailable' );
		$observer_connection_id = $observer->get_var( 'SELECT CONNECTION_ID()' );
		$assert( '' === $observer->last_error && is_scalar( $observer_connection_id ), 'observer_connection_id_unavailable' );
		$assert( (string) $original_connection_id !== (string) $observer_connection_id, 'connections_not_distinct' );
		$assert( false === Free_Library_Transaction_State::is_active( $observer ), 'observer_entry_transaction_active' );

		$baseline          = $options_image( $original );
		$observer_baseline = $options_image( $observer );
		$assert( $baseline === $observer_baseline, 'entry_options_images_differ' );
		foreach ( $selected_names as $name ) {
			$assert( ! $has_option( $baseline, $name ), 'selected_private_option_exists' );
		}
		foreach ( $lock_names as $name ) {
			$assert( false === get_option( $name, false ), 'selected_private_lock_cache_exists' );
		}
		foreach ( $cache_names as $name ) {
			$assert( false === get_transient( $name ), 'selected_private_transient_exists' );
		}
		$assert( ! $has_option( $baseline, $witness_name ), 'transaction_witness_collision' );
		$fixture_scope_proved = true;

		$drive_key      = $lock_names['drive'];
		$filter_hits    = 0;
		$hook_error     = '';
		$observer_owner = '';
		$observer_row   = null;
		$armed          = true;
		$filter         = static function ( $query ) use ( &$armed, &$filter_hits, &$hook_error, &$observer_owner, &$observer_row, $is_lock_statement, $original, $observer, $drive_key, $option_row, $remember_grant, $marker_for_owner, $bind_database ): string {
			if ( ! is_string( $query ) || ! $armed || ! $is_lock_statement( $query, 'insert', $drive_key ) ) {
				return (string) $query;
			}
			$armed = false;
			++$filter_hits;
			if ( ( $GLOBALS['wpdb'] ?? null ) !== $original ) {
				$hook_error = 'original_driver_not_current';
				return $query;
			}
			$bind_database( $observer );
			try {
				$started        = time();
				$observer_owner = Free_Library_Google_Token_Coordinator::acquire_refresh_lock( 'drive' );
				$finished       = time();
				if ( ! is_string( $observer_owner ) || '' === $observer_owner ) {
					$hook_error = 'observer_initial_grant_missing';
					return $query;
				}
				$remember_grant( 'drive', $observer_owner, $observer );
				$observer_row = $option_row( $observer, $drive_key );
				$marker_for_owner( $observer_row, $observer_owner, $started, $finished, 'initial_observer' );
			} catch ( Throwable $error ) {
				$hook_error = 'initial_observer_exception';
			} finally {
				$bind_database( $original );
			}
			return $query;
		};
		$add_query_filter( $filter );
		$started        = time();
		$original_owner = Free_Library_Google_Token_Coordinator::acquire_refresh_lock( 'drive' );
		$finished       = time();
		$remove_query_filter( $filter );
		$assert( 1 === $filter_hits && '' === $hook_error, 'initial_contention_hook_failed' );
		$assert( is_string( $original_owner ) && '' === $original_owner, 'initial_contention_original_granted' );
		$assert( 0 === $original->rows_affected && '' === $original->last_error, 'initial_contention_native_result_invalid' );
		$initial_row    = $option_row( $observer, $drive_key );
		$initial_marker = is_array( $initial_row ) ? maybe_unserialize( $initial_row['option_value'] ) : null;
		$assert(
			is_array( $initial_marker )
			&& isset( $initial_marker['owner'] )
			&& $observer_owner === $initial_marker['owner']
			&& is_int( $initial_marker['expires_at'] ?? null )
			&& $initial_marker['expires_at'] >= time()
			&& $observer_row === $initial_row,
			'initial_observer_marker_not_preserved'
		);
		$release_grant( 'drive', $initial_marker['owner'], $observer );
		$assert( null === $option_row( $observer, $drive_key ), 'initial_observer_release_failed' );
		$measurements['initial_insert_contention'] = true;

		$youtube_key  = $lock_names['youtube'];
		$expired_seed = array(
			'owner'      => 'fixture-expired-' . bin2hex( random_bytes( 8 ) ),
			'expires_at' => time() - 10,
		);
		$assert( true === update_option( $youtube_key, $expired_seed, false ), 'expired_seed_write_failed' );
		$seed_row    = $option_row( $original, $youtube_key );
		$seed_marker = is_array( $seed_row ) ? maybe_unserialize( $seed_row['option_value'] ) : null;
		$assert(
			is_array( $seed_marker )
			&& ( $seed_marker['owner'] ?? null ) === $expired_seed['owner']
			&& ( $seed_marker['expires_at'] ?? null ) === $expired_seed['expires_at'],
			'expired_seed_native_value_invalid'
		);
		$filter_hits    = 0;
		$hook_error     = '';
		$observer_owner = '';
		$observer_row   = null;
		$armed          = true;
		$filter         = static function ( $query ) use ( &$armed, &$filter_hits, &$hook_error, &$observer_owner, &$observer_row, $is_lock_statement, $original, $observer, $youtube_key, $option_row, $remember_grant, $marker_for_owner, $bind_database ): string {
			if ( ! is_string( $query ) || ! $armed || ! $is_lock_statement( $query, 'update', $youtube_key ) ) {
				return (string) $query;
			}
			$armed = false;
			++$filter_hits;
			if ( ( $GLOBALS['wpdb'] ?? null ) !== $original ) {
				$hook_error = 'original_driver_not_current';
				return $query;
			}
			$bind_database( $observer );
			try {
				$started        = time();
				$observer_owner = Free_Library_Google_Token_Coordinator::acquire_refresh_lock( 'youtube' );
				$finished       = time();
				if ( ! is_string( $observer_owner ) || '' === $observer_owner ) {
					$hook_error = 'observer_expired_takeover_missing';
					return $query;
				}
				$remember_grant( 'youtube', $observer_owner, $observer );
				$observer_row = $option_row( $observer, $youtube_key );
				$marker_for_owner( $observer_row, $observer_owner, $started, $finished, 'expired_observer' );
			} catch ( Throwable $error ) {
				$hook_error = 'expired_observer_exception';
			} finally {
				$bind_database( $original );
			}
			return $query;
		};
		$add_query_filter( $filter );
		$original_owner = Free_Library_Google_Token_Coordinator::acquire_refresh_lock( 'youtube' );
		$remove_query_filter( $filter );
		$assert( 1 === $filter_hits && '' === $hook_error, 'expired_contention_hook_failed' );
		$assert( is_string( $original_owner ) && '' === $original_owner, 'expired_contention_original_replaced' );
		$assert( 0 === $original->rows_affected && '' === $original->last_error, 'expired_contention_native_result_invalid' );
		$takeover_row    = $option_row( $observer, $youtube_key );
		$takeover_marker = is_array( $takeover_row ) ? maybe_unserialize( $takeover_row['option_value'] ) : null;
		$assert(
			is_array( $takeover_marker )
			&& isset( $takeover_marker['owner'] )
			&& $observer_owner === $takeover_marker['owner']
			&& is_int( $takeover_marker['expires_at'] ?? null )
			&& $takeover_marker['expires_at'] >= time()
			&& $observer_row === $takeover_row,
			'expired_observer_marker_not_preserved'
		);
		$release_grant( 'youtube', $takeover_marker['owner'], $observer );
		$assert( null === $option_row( $observer, $youtube_key ), 'expired_observer_release_failed' );
		$measurements['expired_compare_takeover_contention'] = true;

		$started  = time();
		$owner_a  = Free_Library_Google_Token_Coordinator::acquire_refresh_lock( 'drive' );
		$finished = time();
		$assert( is_string( $owner_a ) && '' !== $owner_a, 'release_race_initial_grant_missing' );
		$remember_grant( 'drive', $owner_a, $original );
		$row_a = $option_row( $original, $drive_key );
		$marker_for_owner( $row_a, $owner_a, $started, $finished, 'release_race_owner_a' );
		$expired_a     = array(
			'owner'      => $owner_a,
			'expires_at' => time() - 10,
		);
		$filter_hits   = 0;
		$hook_error    = '';
		$armed         = true;
		$owner_b       = '';
		$successor_row = null;
		$filter        = static function ( $query ) use ( &$armed, &$filter_hits, &$hook_error, &$owner_b, &$successor_row, $is_lock_statement, $original, $observer, $drive_key, $expired_a, $option_row, $remember_grant, $marker_for_owner, $bind_database ): string {
			if ( ! is_string( $query ) || ! $armed || ! $is_lock_statement( $query, 'delete', $drive_key ) ) {
				return (string) $query;
			}
			$armed = false;
			++$filter_hits;
			if ( ( $GLOBALS['wpdb'] ?? null ) !== $original ) {
				$hook_error = 'original_driver_not_current';
				return $query;
			}
			$bind_database( $observer );
			try {
				$updated = update_option( $drive_key, $expired_a, false );
				$row     = $option_row( $observer, $drive_key );
				$marker  = is_array( $row ) ? maybe_unserialize( $row['option_value'] ) : null;
				if ( ! $updated || ! is_array( $marker ) || ( $marker['owner'] ?? null ) !== $expired_a['owner'] || ( $marker['expires_at'] ?? null ) !== $expired_a['expires_at'] ) {
					$hook_error = 'owner_a_expiry_seed_failed';
					return $query;
				}
				$started  = time();
				$owner_b  = Free_Library_Google_Token_Coordinator::acquire_refresh_lock( 'drive' );
				$finished = time();
				if ( ! is_string( $owner_b ) || '' === $owner_b ) {
					$hook_error = 'successor_grant_missing';
					return $query;
				}
				$remember_grant( 'drive', $owner_b, $observer );
				$successor_row = $option_row( $observer, $drive_key );
				$marker_for_owner( $successor_row, $owner_b, $started, $finished, 'successor_owner_b' );
			} catch ( Throwable $error ) {
				$hook_error = 'release_race_hook_exception';
			} finally {
				$bind_database( $original );
			}
			return $query;
		};
		$add_query_filter( $filter );
		$release_grant( 'drive', $owner_a, $original );
		$remove_query_filter( $filter );
		$assert( 1 === $filter_hits && '' === $hook_error && '' !== $owner_b, 'release_race_hook_failed' );
		$assert( 0 === $original->rows_affected && '' === $original->last_error, 'stale_release_native_result_invalid' );
		$row_b    = $option_row( $observer, $drive_key );
		$marker_b = is_array( $row_b ) ? maybe_unserialize( $row_b['option_value'] ) : null;
		$assert( $successor_row === $row_b && is_array( $marker_b ) && ( $marker_b['owner'] ?? null ) === $owner_b, 'stale_release_deleted_successor' );
		$release_grant( 'drive', $owner_a, $original );
		$assert( $row_b === $option_row( $observer, $drive_key ), 'duplicate_stale_release_changed_successor' );
		$release_grant( 'drive', $owner_b, $observer );
		$assert( null === $option_row( $observer, $drive_key ), 'successor_release_failed' );
		$measurements['stale_release_preserves_successor'] = true;

		$started     = time();
		$drive_owner = Free_Library_Google_Token_Coordinator::acquire_refresh_lock( 'drive' );
		$finished    = time();
		$assert( is_string( $drive_owner ) && '' !== $drive_owner, 'cache_case_drive_grant_missing' );
		$remember_grant( 'drive', $drive_owner, $original );
		$marker_for_owner( $option_row( $original, $lock_names['drive'] ), $drive_owner, $started, $finished, 'cache_drive_lock' );
		$started       = time();
		$youtube_owner = Free_Library_Google_Token_Coordinator::acquire_refresh_lock( 'youtube' );
		$finished      = time();
		$assert( is_string( $youtube_owner ) && '' !== $youtube_owner, 'cache_case_youtube_grant_missing' );
		$remember_grant( 'youtube', $youtube_owner, $original );
		$marker_for_owner( $option_row( $original, $lock_names['youtube'] ), $youtube_owner, $started, $finished, 'cache_youtube_lock' );
		$drive_lock_before   = $option_row( $original, $lock_names['drive'] );
		$youtube_lock_before = $option_row( $original, $lock_names['youtube'] );
		$created             = time();
		$drive_expected      = array(
			'access_token' => 'fixture-drive-access-token',
			'expires_in'   => 3600,
			'created'      => $created,
			'scope'        => 'https://www.googleapis.com/auth/drive',
			'token_type'   => 'Bearer',
		);
		$youtube_expected    = array(
			'access_token' => 'fixture-youtube-access-token',
			'expires_in'   => 3600,
			'created'      => $created,
			'scope'        => 'https://www.googleapis.com/auth/youtube.upload',
			'token_type'   => 'Bearer',
		);
		$drive_input         = $drive_expected + array(
			'refresh_token'  => 'fixture-drive-refresh-token',
			'id_token'       => 'fixture-drive-id-token',
			'provider_extra' => 'fixture-drive-extra',
		);
		$youtube_input       = $youtube_expected + array(
			'refresh_token'  => 'fixture-youtube-refresh-token',
			'id_token'       => 'fixture-youtube-id-token',
			'provider_extra' => 'fixture-youtube-extra',
		);
		$assert( true === Free_Library_Google_Token_Coordinator::store_access_token( 'drive', $drive_input ), 'drive_cache_store_failed' );
		$assert( true === Free_Library_Google_Token_Coordinator::store_access_token( 'youtube', $youtube_input ), 'youtube_cache_store_failed' );
		$cache_has_exact_fields( get_transient( $cache_names['drive'] ), $drive_expected, 'drive_raw_transient' );
		$cache_has_exact_fields( get_transient( $cache_names['youtube'] ), $youtube_expected, 'youtube_raw_transient' );
		$cache_has_exact_fields( Free_Library_Google_Token_Coordinator::get_cached_access_token( 'drive' ), $drive_expected, 'drive_public_cache' );
		$cache_has_exact_fields( Free_Library_Google_Token_Coordinator::get_cached_access_token( 'youtube' ), $youtube_expected, 'youtube_public_cache' );
		Free_Library_Google_Token_Coordinator::clear( 'drive' );
		$assert( false === get_transient( $cache_names['drive'] ), 'drive_cache_clear_failed' );
		$assert( null === Free_Library_Google_Token_Coordinator::get_cached_access_token( 'drive' ), 'drive_public_cache_clear_failed' );
		$cache_has_exact_fields( get_transient( $cache_names['youtube'] ), $youtube_expected, 'youtube_cache_cross_clear' );
		$cache_has_exact_fields( Free_Library_Google_Token_Coordinator::get_cached_access_token( 'youtube' ), $youtube_expected, 'youtube_public_cache_cross_clear' );
		$assert(
			$drive_lock_before === $option_row( $original, $lock_names['drive'] )
			&& $youtube_lock_before === $option_row( $original, $lock_names['youtube'] ),
			'cache_clear_changed_active_lock'
		);
		$release_grant( 'drive', $drive_owner, $original );
		$release_grant( 'youtube', $youtube_owner, $original );
		$assert(
			null === $option_row( $original, $lock_names['drive'] )
			&& null === $option_row( $original, $lock_names['youtube'] ),
			'cache_case_lock_release_failed'
		);
		Free_Library_Google_Token_Coordinator::clear( 'youtube' );
		$assert( false === get_transient( $cache_names['youtube'] ), 'youtube_cache_final_clear_failed' );
		$assert( null === Free_Library_Google_Token_Coordinator::get_cached_access_token( 'youtube' ), 'youtube_public_cache_final_clear_failed' );
		Free_Library_Google_Token_Coordinator::clear( 'drive' );
		$measurements['cache_clear_isolated_from_locks_and_services'] = true;

		$start_result = $original->query( 'START TRANSACTION' );
		$assert( false !== $start_result && '' === $original->last_error, 'fixture_transaction_start_failed' );
		$fixture_tx_owned = true;
		$fixture_tx_open  = true;
		$assert( true === Free_Library_Transaction_State::is_active( $original ), 'fixture_transaction_not_active' );
		$assert( true === add_option( $witness_name, $witness_value, '', false ), 'transaction_witness_write_failed' );
		$assert( ( $option_row( $original, $witness_name )['option_value'] ?? null ) === $witness_value, 'transaction_witness_original_missing' );
		$assert( null === $option_row( $observer, $witness_name ), 'uncommitted_witness_visible_to_observer' );
		$transaction_controls    = 0;
		$transaction_lock_writes = 0;
		$filter                  = static function ( $query ) use ( &$transaction_controls, &$transaction_lock_writes, $is_lock_statement, $drive_key, $youtube_key ): string {
			if ( ! is_string( $query ) ) {
				return (string) $query;
			}
			$statement = strtoupper( ltrim( $query ) );
			if (
				str_starts_with( $statement, 'BEGIN' )
				|| str_starts_with( $statement, 'START TRANSACTION' )
				|| str_starts_with( $statement, 'COMMIT' )
				|| str_starts_with( $statement, 'ROLLBACK' )
			) {
				++$transaction_controls;
			}
			foreach ( array( $drive_key, $youtube_key ) as $key ) {
				foreach ( array( 'insert', 'update', 'delete' ) as $operation ) {
					if ( $is_lock_statement( $query, $operation, $key ) ) {
						++$transaction_lock_writes;
					}
				}
			}
			return $query;
		};
		$add_query_filter( $filter );
		$transaction_owner = Free_Library_Google_Token_Coordinator::acquire_refresh_lock( 'drive' );
		$remove_query_filter( $filter );
		$assert( is_string( $transaction_owner ) && '' === $transaction_owner, 'borrowed_transaction_granted_lock' );
		$assert( 0 === $transaction_controls && 0 === $transaction_lock_writes, 'borrowed_transaction_mutated_connection_or_lock' );
		$assert( true === Free_Library_Transaction_State::is_active( $original ), 'borrowed_transaction_was_completed' );
		$assert( ( $option_row( $original, $witness_name )['option_value'] ?? null ) === $witness_value, 'borrowed_transaction_witness_lost' );
		$assert( null === $option_row( $observer, $witness_name ), 'borrowed_transaction_witness_committed' );
		$rollback_result = $original->query( 'ROLLBACK' );
		$assert( false !== $rollback_result && '' === $original->last_error, 'fixture_transaction_rollback_failed' );
		$fixture_tx_open = false;
		$assert( false === Free_Library_Transaction_State::is_active( $original ), 'fixture_transaction_still_active' );
		$assert( null === $option_row( $original, $witness_name ) && null === $option_row( $observer, $witness_name ), 'transaction_witness_survived_rollback' );
		$measurements['borrowed_transaction_refused_without_control'] = true;

		$fault_before = $options_image( $observer );
		$fault_hits   = 0;
		$fault_armed  = true;
		$filter       = static function ( $query ) use ( &$fault_armed, &$fault_hits, $is_lock_statement, $drive_key, $original ): string {
			if ( ! is_string( $query ) || ! $fault_armed || ! $is_lock_statement( $query, 'insert', $drive_key ) ) {
				return (string) $query;
			}
			$fault_armed = false;
			++$fault_hits;
			return $original->prepare( 'INSERT INTO %i (free_library_fixture_missing_column) VALUES (1)', $original->options );
		};
		$add_query_filter( $filter );
		$fault_owner = Free_Library_Google_Token_Coordinator::acquire_refresh_lock( 'drive' );
		$remove_query_filter( $filter );
		$native_error_seen = is_string( $original->last_error ) && '' !== $original->last_error;
		$assert( is_string( $fault_owner ) && '' === $fault_owner, 'native_failure_returned_grant' );
		$assert( 1 === $fault_hits && $native_error_seen, 'native_failure_not_executed_by_engine' );
		$original->flush();
		$assert( null === $option_row( $observer, $drive_key ), 'native_failure_left_lock_marker' );
		$assert( $fault_before === $options_image( $observer ), 'native_failure_mutated_options_image' );
		$measurements['native_insert_failure_is_uncertain_and_clean'] = true;
	} catch ( Throwable $error ) {
		if ( $error instanceof RuntimeException && str_starts_with( $error->getMessage(), 'filecmd_google_token_coordination:' ) ) {
			$failure = $error;
		} else {
			$failure = new RuntimeException( 'filecmd_google_token_coordination:unexpected_' . esc_html( get_class( $error ) ) );
		}
	} finally {

		foreach ( $filters as $filter ) {
			remove_filter( 'query', $filter, PHP_INT_MAX );
		}
		$filters = array();
		$bind_database( $original );

		$cleanup_step = static function ( callable $callback, string $code ) use ( &$cleanup_errors ): void {
			try {
				$callback();
			} catch ( Throwable $error ) {
				$cleanup_errors[] = $code;
			}
		};

		if ( $fixture_tx_owned && $fixture_tx_open ) {
			$cleanup_step(
				static function () use ( $original, &$fixture_tx_open ): void {
					if ( true === Free_Library_Transaction_State::is_active( $original ) ) {
						$result = $original->query( 'ROLLBACK' );
						if ( false === $result || '' !== $original->last_error ) {
							throw new RuntimeException( 'fixture_rollback_failed' );
						}
					}
					$fixture_tx_open = false;
				},
				'fixture_transaction_rollback'
			);
		}

		foreach ( array_reverse( $grants ) as $grant ) {
			$cleanup_step(
				static function () use ( $grant, $release_grant ): void {
					$release_grant( $grant['service'], $grant['owner'], $grant['database'] );
				},
				'grant_release'
			);
		}
		$bind_database( $original );

		if ( $fixture_scope_proved && class_exists( 'Free_Library_Google_Token_Coordinator', false ) ) {
			foreach ( array( 'drive', 'youtube' ) as $service ) {
				$cleanup_step(
					static function () use ( $service ): void {
						Free_Library_Google_Token_Coordinator::clear( $service );
					},
					'transient_clear'
				);
			}
		}

		if ( $fixture_scope_proved ) {
			foreach ( array( 'drive', 'youtube' ) as $service ) {
				$cleanup_step(
					static function () use ( $service, $lock_names ): void {
						wp_cache_delete( $lock_names[ $service ], 'options' );
						delete_option( $lock_names[ $service ] );
					},
					'private_lock_cleanup'
				);
			}
		}
		if ( $fixture_scope_proved && $fixture_tx_owned ) {
			$cleanup_step(
				static function () use ( $witness_name, $witness_value, $option_row, $original ): void {
					$row = $option_row( $original, $witness_name );
					if ( null === $row ) {
						return;
					}
					if ( ( $row['option_value'] ?? null ) !== $witness_value ) {
						throw new RuntimeException( 'witness_preimage_changed' );
					}
					delete_option( $witness_name );
				},
				'transaction_witness_cleanup'
			);
		}

		if ( $fixture_scope_proved ) {
			$cleanup_step(
				static function () use ( $selected_names, $option_row, $original ): void {
					foreach ( $selected_names as $name ) {
						if ( null !== $option_row( $original, $name ) ) {
							throw new RuntimeException( 'selected_private_option_retained' );
						}
					}
				},
				'selected_private_option_postcondition'
			);
			$cleanup_step(
				static function () use ( $cache_names ): void {
					foreach ( $cache_names as $name ) {
						if ( false !== get_transient( $name ) ) {
							throw new RuntimeException( 'selected_private_transient_retained' );
						}
					}
					foreach ( array( 'drive', 'youtube' ) as $service ) {
						if ( null !== Free_Library_Google_Token_Coordinator::get_cached_access_token( $service ) ) {
							throw new RuntimeException( 'selected_public_cache_retained' );
						}
					}
				},
				'selected_private_transient_postcondition'
			);
			$cleanup_step(
				static function () use ( $baseline, $options_image, $original, $observer ): void {
					if ( $baseline !== $options_image( $original ) || $baseline !== $options_image( $observer ) ) {
						throw new RuntimeException( 'options_image_not_restored' );
					}
				},
				'options_image_postcondition'
			);
		}

		if ( null !== $observer ) {
			$cleanup_step(
				static function () use ( $observer ): void {
					$observer->close();
				},
				'observer_close'
			);
		}
		$bind_database( $original );
	}

	if ( null !== $failure ) {
		$message = $failure->getMessage();
		if ( $cleanup_errors ) {
			$message .= ' cleanup=' . implode( ',', $cleanup_errors );
		}
		throw new RuntimeException( esc_html( $message ) );
	}
	if ( $cleanup_errors ) {
		throw new RuntimeException( 'filecmd_google_token_coordination:cleanup_' . esc_html( implode( ',', $cleanup_errors ) ) );
	}

	$measurements['distinct_native_connections']  = true;
	$measurements['final_options_image_restored'] = true;
	$measurements['baseline_option_rows']         = count( $baseline );
	return $measurements;
}

<?php
/**
 * Native WordPress rehearsal for highlights-lock session ownership.
 *
 * The caller provides an already bootstrapped disposable WordPress CLI. This
 * file is passive until `filecmd_highlight_owner_cases()` is called.
 *
 * @package FreeLibraryTests
 */

declare( strict_types=1 );

/**
 * Exercise highlights ownership and bounded mutation failures on native sessions.
 *
 * @return array<string,mixed> Compact passed-case and operation measurements.
 * @throws RuntimeException When a fixed precondition or behavioral assertion fails.
 */
function filecmd_highlight_owner_cases(): array {
	$assert = static function ( bool $condition, string $code ): void {
		if ( ! $condition ) {
			throw new RuntimeException( esc_html( 'filecmd_highlight_owner:' . $code ) );
		}
	};

	$assert(
		'cli' === PHP_SAPI
		&& defined( 'WP_CLI' )
		&& true === WP_CLI
		&& defined( 'DB_NAME' )
		&& 1 === preg_match( '/\Afl_token_rehearsal_[a-f0-9]{8}\z/', (string) DB_NAME )
		&& '1' === getenv( 'FL_HIGHLIGHT_OWNER_REHEARSAL' ),
		'native_cli_guard'
	);
	$assert(
		defined( 'DB_USER' ) && defined( 'DB_PASSWORD' ) && defined( 'DB_HOST' ),
		'database_constants_missing'
	);

	$root        = dirname( __DIR__, 2 );
	$plugin_root = realpath( $root . '/free-library' );
	$assert( is_string( $plugin_root ), 'plugin_root_missing' );
	if ( defined( 'FREE_LIBRARY_PLUGIN_DIR' ) ) {
		$configured_plugin_root = realpath( rtrim( (string) FREE_LIBRARY_PLUGIN_DIR, '/\\' ) );
		$assert( is_string( $configured_plugin_root ) && $plugin_root === $configured_plugin_root, 'plugin_root_mismatch' );
	}

	$declarations = array(
		$plugin_root . '/includes/free-library-helpers.php',
		$plugin_root . '/includes/core/class-free-library-settings-lock.php',
		$plugin_root . '/includes/services/class-free-library-highlight-service.php',
		$plugin_root . '/includes/free-library-public-cache.php',
	);
	foreach ( $declarations as $declaration ) {
		$assert( is_file( $declaration ) && is_readable( $declaration ), 'required_declaration_missing' );
		require_once $declaration;
	}

	$original = $GLOBALS['wpdb'] ?? null;
	$assert( is_object( $original ) && 'wpdb' === get_class( $original ), 'original_wpdb_not_native' );
	$assert(
		class_exists( 'Free_Library_Settings_Lock', false )
		&& class_exists( 'Free_Library_Highlight_Service', false )
		&& class_exists( 'Free_Library_Transaction_State', false )
		&& class_exists( 'Free_Library_Membership_Adapter', false )
		&& function_exists( 'free_library_is_editor_or_admin' )
		&& function_exists( 'free_library_bump_public_cache_version' ),
		'actual_declarations_unavailable'
	);
	$assert( ! function_exists( 'iarf_user_is_approved' ), 'network_membership_authority_present' );
	$assert( class_exists( 'Free_Library_Google_OAuth_Credentials', false ), 'actual_google_credential_mutator_unavailable' );

	$original_properties = get_object_vars( $original );
	$options_table       = $original_properties['options'] ?? null;
	$prefix              = $original_properties['prefix'] ?? null;
	$assert(
		is_string( $options_table )
		&& '' !== $options_table
		&& is_string( $prefix )
		&& '' !== $prefix
		&& $options_table === $prefix . 'options'
		&& '' === ( $original_properties['last_error'] ?? null ),
		'original_database_binding_invalid'
	);

	$previous_actor = get_current_user_id();
	$admin          = get_user_by( 'id', 1 );
	$assert( $admin instanceof WP_User && 1 === (int) $admin->ID && user_can( $admin, 'manage_options' ), 'administrator_one_unavailable' );

	$observer    = null;
	$replacement = null;
	$suppression = array();
	$hooks       = array();
	$transaction_open = false;
	$successor_lock_owned = false;
	$successor_connection_id = null;
	$baseline_options = null;
	$baseline_tables  = null;
	$baseline_selected = null;
	$baseline_caches  = null;
	$measurements     = array();
	$operation_measurements = array();

	$set_suppressed = static function ( wpdb $connection ) use ( &$suppression, $assert ): void {
		$previous = $connection->suppress_errors( true );
		$assert( is_bool( $previous ), 'database_error_state_unreadable' );
		$suppression[] = array( $connection, $previous );
	};

	$database_name = static function ( wpdb $connection ) use ( $assert ): string {
		$connection->last_error = '';
		$value                  = $connection->get_var( 'SELECT DATABASE()' );
		$assert( is_string( $value ) && '' !== $value && '' === $connection->last_error, 'native_database_name_unavailable' );
		return $value;
	};

	$connection_id = static function ( wpdb $connection ) use ( $assert ): string {
		$connection->last_error = '';
		$value                  = $connection->get_var( 'SELECT CONNECTION_ID()' );
		$id                     = is_int( $value ) || is_string( $value ) ? (string) $value : '';
		$assert( 1 === preg_match( '/\A[1-9][0-9]*\z/', $id ) && '' === $connection->last_error, 'native_connection_id_unavailable' );
		return $id;
	};

	$measure_operation = static function ( callable $operation ) use ( $original ): array {
		$before_properties = get_object_vars( $original );
		$before_queries    = $before_properties['num_queries'] ?? null;
		$started_at        = hrtime( true );
		$result            = $operation();
		$elapsed_ns        = hrtime( true ) - $started_at;
		$after_properties  = get_object_vars( $original );
		$after_queries     = $after_properties['num_queries'] ?? null;
		$delta             = is_int( $before_queries ) && is_int( $after_queries ) ? $after_queries - $before_queries : null;
		return array(
			'result'            => $result,
			'num_queries_delta' => $delta,
			'elapsed_ms'        => round( $elapsed_ns / 1000000, 3 ),
		);
	};

	$assert_options_table = static function ( wpdb $connection, string $table ) use ( $assert ): void {
		$connection->last_error = '';
		$count                  = $connection->get_var( $connection->prepare( 'SELECT COUNT(*) FROM %i', $table ) );
		$assert(
			( is_int( $count ) || is_string( $count ) )
			&& 1 === preg_match( '/\A[0-9]+\z/', (string) $count )
			&& '' === $connection->last_error,
			'selected_options_table_unavailable'
		);
	};

	$option_rows = static function ( wpdb $connection, string $name ) use ( $assert, $options_table ): array {
		$connection->last_error = '';
		$rows                   = $connection->get_results(
			$connection->prepare(
				'SELECT option_id, option_name, option_value, autoload FROM %i WHERE option_name=%s ORDER BY option_id LIMIT 2',
				$options_table,
				$name
			),
			ARRAY_A
		);
		$assert( is_array( $rows ) && count( $rows ) <= 1 && '' === $connection->last_error, 'selected_option_read_failed' );
		if ( isset( $rows[0] ) ) {
			$assert(
				is_array( $rows[0] )
				&& array( 'option_id', 'option_name', 'option_value', 'autoload' ) === array_keys( $rows[0] )
				&& $name === $rows[0]['option_name'],
				'selected_option_row_invalid'
			);
		}
		return $rows;
	};

	$option_row = static function ( wpdb $connection, string $name ) use ( $option_rows ): ?array {
		$rows = $option_rows( $connection, $name );
		return $rows[0] ?? null;
	};

	$options_image = static function ( wpdb $connection ) use ( $assert, $options_table ): array {
		$connection->last_error = '';
		$rows                   = $connection->get_results(
			$connection->prepare( 'SELECT option_id, option_name, option_value, autoload FROM %i ORDER BY option_id', $options_table ),
			ARRAY_A
		);
		$assert( is_array( $rows ) && '' === $connection->last_error, 'complete_options_snapshot_unavailable' );
		foreach ( $rows as $row ) {
			$assert(
				is_array( $row )
				&& array( 'option_id', 'option_name', 'option_value', 'autoload' ) === array_keys( $row ),
				'complete_options_row_invalid'
			);
		}
		return $rows;
	};

	$table_image = static function ( wpdb $connection ) use ( $assert ): array {
		$connection->last_error = '';
		$tables                 = $connection->get_col( 'SHOW TABLES' );
		$assert( is_array( $tables ) && '' === $connection->last_error, 'database_table_snapshot_unavailable' );
		sort( $tables, SORT_STRING );
		return $tables;
	};

	$named_lock_owner = static function ( wpdb $connection ) use ( $assert ): ?string {
		$connection->last_error = '';
		$value                  = $connection->get_var( $connection->prepare( 'SELECT IS_USED_LOCK(%s)', 'free_library_highlights' ) );
		$assert( null === $value || is_int( $value ) || is_string( $value ), 'native_lock_owner_unavailable' );
		if ( null === $value ) {
			$assert( '' === $connection->last_error, 'native_lock_owner_query_failed' );
			return null;
		}
		$owner = (string) $value;
		$assert( 1 === preg_match( '/\A[1-9][0-9]*\z/', $owner ) && '' === $connection->last_error, 'native_lock_owner_invalid' );
		return $owner;
	};

	$selected_names = array(
		'free_library_highlights',
		'free_library_public_cache_version',
	);

	$cache_keys = array(
		'options' => array_merge( array( 'alloptions', 'notoptions' ), $selected_names ),
		free_library_public_cache_group() => array( 'last_changed' ),
	);

	$cache_image = static function ( array $keys ) use ( $assert ): array {
		$image = array();
		foreach ( $keys as $group => $group_keys ) {
			foreach ( $group_keys as $key ) {
				$found = false;
				$value = wp_cache_get( $key, $group, false, $found );
				$assert( is_bool( $found ), 'object_cache_presence_unavailable' );
				$image[ $group ][ $key ] = array(
					'found' => $found,
					'value' => $value,
				);
			}
		}
		return $image;
	};

	$restore_caches = static function ( array $image ) use ( $assert ): void {
		foreach ( $image as $group => $entries ) {
			foreach ( $entries as $key => $entry ) {
				if ( $entry['found'] ) {
					$assert( true === wp_cache_set( $key, $entry['value'], $group ), 'object_cache_restore_failed' );
				} else {
					wp_cache_delete( $key, $group );
				}
			}
		}
	};

	$restore_selected = static function () use ( $assert, $original, $options_table, $selected_names, &$baseline_selected ): void {
		$assert( is_array( $baseline_selected ), 'selected_preimages_unavailable' );
		$placeholders = implode( ',', array_fill( 0, count( $selected_names ), '%s' ) );
		$arguments    = array_merge( array( $options_table ), $selected_names );
		$original->last_error = '';
		$deleted             = $original->query( $original->prepare( "DELETE FROM %i WHERE option_name IN ({$placeholders})", ...$arguments ) );
		$assert( is_int( $deleted ) && '' === $original->last_error, 'selected_preimage_delete_failed' );
		foreach ( $baseline_selected as $row ) {
			if ( null === $row ) {
				continue;
			}
			$original->last_error = '';
			$inserted             = $original->insert(
				$options_table,
				array(
					'option_id'    => (int) $row['option_id'],
					'option_name'  => (string) $row['option_name'],
					'option_value' => (string) $row['option_value'],
					'autoload'     => (string) $row['autoload'],
				),
				array( '%d', '%s', '%s', '%s' )
			);
			$assert( 1 === $inserted && '' === $original->last_error, 'selected_preimage_restore_failed' );
		}
	};

	$hooks = array();
	$add_hook = static function ( string $name, callable $callback, int $priority = PHP_INT_MAX, int $accepted_args = 1 ) use ( &$hooks ): void {
		add_filter( $name, $callback, $priority, $accepted_args );
		$hooks[] = array( $name, $callback, $priority );
	};
	$remove_hooks = static function () use ( &$hooks ): void {
		foreach ( $hooks as $hook ) {
			remove_filter( $hook[0], $hook[1], $hook[2] );
		}
		$hooks = array();
	};

	$runtime_watch = array(
		'enabled'                          => false,
		'acquire_queries'                  => 0,
		'release_queries'                  => 0,
		'mutations_after_drift'             => 0,
		'replacement_release_queries'       => 0,
		'replacement_mutations_after_drift'  => 0,
		'watch_after_drift'                 => false,
	);
	$query_filter = static function ( $query ) use ( &$runtime_watch, &$replacement ): string {
		if ( ! is_string( $query ) ) {
			return (string) $query;
		}
		$query_database = null;
		foreach ( debug_backtrace( DEBUG_BACKTRACE_PROVIDE_OBJECT, 16 ) as $frame ) {
			if ( 'query' === ( $frame['function'] ?? null ) && ( $frame['object'] ?? null ) instanceof wpdb ) {
				$query_database = $frame['object'];
				break;
			}
		}
		if ( $runtime_watch['enabled'] && false !== stripos( $query, 'GET_LOCK' ) && false !== strpos( $query, "'free_library_highlights'" ) ) {
			++$runtime_watch['acquire_queries'];
		}
		if ( $runtime_watch['enabled'] && false !== stripos( $query, 'RELEASE_LOCK' ) && false !== strpos( $query, "'free_library_highlights'" ) ) {
			++$runtime_watch['release_queries'];
			if ( $query_database === $replacement ) {
				++$runtime_watch['replacement_release_queries'];
			}
		}
		if (
			$runtime_watch['enabled']
			&& $runtime_watch['watch_after_drift']
			&& 1 === preg_match( '/\A\s*(?:INSERT|UPDATE|DELETE|REPLACE|CREATE|ALTER|DROP|TRUNCATE|RENAME)\b/i', $query )
		) {
			++$runtime_watch['mutations_after_drift'];
			if ( $query_database === $replacement ) {
				++$runtime_watch['replacement_mutations_after_drift'];
			}
		}
		return $query;
	};

	$start_runtime_watch = static function () use ( &$runtime_watch, $add_hook, $query_filter ): void {
		$runtime_watch = array(
			'enabled'                          => true,
			'acquire_queries'                  => 0,
			'release_queries'                  => 0,
			'mutations_after_drift'             => 0,
			'replacement_release_queries'       => 0,
			'replacement_mutations_after_drift'  => 0,
			'watch_after_drift'                 => false,
		);
		$add_hook( 'query', $query_filter );
	};

	$prepare_case = static function () use ( $assert, $original, $restore_selected, $restore_caches, &$baseline_caches ): void {
		$GLOBALS['wpdb'] = $original;
		$restore_selected();
		$restore_caches( $baseline_caches );
		Free_Library_Highlight_Service::reset_request_cache();
		$assert( false === Free_Library_Transaction_State::is_active( $original ), 'case_entry_transaction_active' );
	};

	$cleanup_case = static function () use (
		$assert,
		$original,
		&$observer,
		$named_lock_owner,
		$restore_selected,
		$restore_caches,
		&$baseline_caches,
		$remove_hooks,
		&$transaction_open,
		&$successor_lock_owned,
		&$successor_connection_id
	): void {
		$GLOBALS['wpdb'] = $original;
		$remove_hooks();
		$rollback_ok = true;
		if ( $transaction_open ) {
			$original->last_error = '';
			$rolled_back         = $original->query( 'ROLLBACK' );
			$rollback_ok         = is_int( $rolled_back ) && '' === $original->last_error;
			if ( $rollback_ok ) {
				$transaction_open = false;
			}
		}
		$successor_release_ok = true;
		if ( $successor_lock_owned ) {
			$assert( is_string( $successor_connection_id ), 'successor_connection_id_missing' );
			$original->last_error = '';
			$released             = $original->get_var(
				$original->prepare(
					"SELECT CASE WHEN CAST(CONNECTION_ID() AS CHAR)=%s AND CAST(IS_USED_LOCK(%s) AS CHAR)=%s THEN RELEASE_LOCK(%s) ELSE NULL END AS released",
					$successor_connection_id,
					'free_library_highlights',
					$successor_connection_id,
					'free_library_highlights'
				)
			);
			$successor_release_ok = in_array( $released, array( 1, '1' ), true ) && '' === $original->last_error;
			if ( $successor_release_ok ) {
				$successor_lock_owned    = false;
				$successor_connection_id = null;
			}
		}
		$restore_selected();
		$restore_caches( $baseline_caches );
		Free_Library_Highlight_Service::reset_request_cache();
		$assert( $rollback_ok && false === Free_Library_Transaction_State::is_active( $original ), 'case_cleanup_transaction_active' );
		$assert( $successor_release_ok && ! $successor_lock_owned, 'fixture_successor_lock_release_failed' );
		$assert( $GLOBALS['wpdb'] === $original, 'case_global_database_not_restored' );
		$assert( null === Free_Library_Settings_Lock::current(), 'case_cleanup_settings_owner_retained' );
		$assert( $observer instanceof wpdb && null === $named_lock_owner( $observer ), 'case_cleanup_named_lock_retained' );
	};

	$run_case = static function ( string $name, callable $body ) use (
		$assert,
		$prepare_case,
		$cleanup_case,
		$options_image,
		$table_image,
		$original,
		&$baseline_options,
		&$baseline_tables,
		&$measurements
	): void {
		try {
			$prepare_case();
			$body();
			$measurements[ $name ] = true;
		} finally {
			$cleanup_case();
		}
		$assert( $baseline_options === $options_image( $original ), $name . '_options_snapshot_not_restored' );
		$assert( $baseline_tables === $table_image( $original ), $name . '_tables_snapshot_not_restored' );
	};

	try {
		wp_set_current_user( 1 );
		$assert(
			1 === get_current_user_id()
			&& user_can( 1, 'manage_options' )
			&& Free_Library_Highlight_Service::user_can_manage_highlights( 1 ),
			'actual_highlight_authority_denied_administrator'
		);

		$observer    = new wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
		$replacement = new wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
		$assert( 'wpdb' === get_class( $observer ) && 'wpdb' === get_class( $replacement ), 'fixture_connections_not_native_wpdb' );
		$observer->set_prefix( $prefix );
		$replacement->set_prefix( $prefix );
		$set_suppressed( $original );
		$set_suppressed( $observer );
		$set_suppressed( $replacement );

		$assert(
			$database_name( $original ) === (string) DB_NAME
			&& $database_name( $observer ) === (string) DB_NAME
			&& $database_name( $replacement ) === (string) DB_NAME,
			'database_name_mismatch'
		);
		$assert(
			$observer->prefix === $prefix
			&& $observer->options === $options_table
			&& $replacement->prefix === $prefix
			&& $replacement->options === $options_table,
			'fixture_options_binding_mismatch'
		);
		$assert_options_table( $original, $options_table );
		$assert_options_table( $observer, $options_table );
		$assert_options_table( $replacement, $options_table );
		$original_connection_id    = $connection_id( $original );
		$observer_connection_id    = $connection_id( $observer );
		$replacement_connection_id = $connection_id( $replacement );
		$assert(
			$original_connection_id !== $observer_connection_id
			&& $original_connection_id !== $replacement_connection_id
			&& $observer_connection_id !== $replacement_connection_id,
			'fixture_connections_not_distinct'
		);
		$assert(
			false === Free_Library_Transaction_State::is_active( $original )
			&& false === Free_Library_Transaction_State::is_active( $observer )
			&& false === Free_Library_Transaction_State::is_active( $replacement ),
			'fixture_entry_transaction_not_idle'
		);

		get_option( 'siteurl', false );
		get_option( 'home', false );
		get_user_by( 'id', 1 );
		wp_get_current_user();
		get_current_user_id();
		foreach ( $selected_names as $selected_name ) {
			get_option( $selected_name, false );
		}
		$assert( 1 === get_current_user_id() && Free_Library_Highlight_Service::user_can_manage_highlights( 1 ), 'warm_authority_read_failed' );

		$baseline_options = $options_image( $original );
		$assert( $baseline_options === $options_image( $observer ), 'entry_options_images_differ' );
		$baseline_tables = $table_image( $original );
		$assert( $baseline_tables === $table_image( $observer ), 'entry_table_images_differ' );
		$baseline_selected = array();
		foreach ( $selected_names as $selected_name ) {
			$rows                         = $option_rows( $original, $selected_name );
			$baseline_selected[ $selected_name ] = $rows[0] ?? null;
		}
		$baseline_caches = $cache_image( $cache_keys );
		$assert( null === $named_lock_owner( $original ), 'entry_highlight_lock_already_held' );

		$run_case(
			'lock_scope_and_google_refusal',
			static function () use ( $assert, $options_image, $original, $observer, $named_lock_owner, $start_runtime_watch, &$runtime_watch ): void {
				$assert( null === Free_Library_Settings_Lock::current(), 'default_settings_owner_not_empty' );
				$owner = Free_Library_Settings_Lock::acquire_highlights();
				$assert( $owner instanceof Free_Library_Settings_Lock, 'highlights_owner_acquisition_failed' );
				try {
					$assert( $owner->is_highlights_current(), 'highlights_owner_not_current' );
					$assert( ! $owner->is_current() && null === Free_Library_Settings_Lock::current(), 'highlights_owner_leaked_into_settings_scope' );
					$assert( 'busy' === Free_Library_Settings_Lock::acquire_highlights(), 'nested_highlights_acquisition_not_busy' );
					$assert( 'busy' === Free_Library_Settings_Lock::acquire(), 'nested_settings_acquisition_not_busy' );
					$credential_preimage = $options_image( $original );
					$result             = Free_Library_Google_OAuth_Credentials::store_token_metadata( 'drive', array(), $owner );
					$assert( is_wp_error( $result ) && 'google_oauth_state_changed' === $result->get_error_code(), 'highlights_owner_accepted_by_google_mutator' );
					$assert( $credential_preimage === $options_image( $observer ), 'google_mutator_changed_options' );
					$assert( $owner->is_highlights_current() && ! $owner->is_current(), 'cross_scope_check_changed_owner' );
				} finally {
					$start_runtime_watch();
					$owner->release();
				}
				$assert( 1 === $runtime_watch['release_queries'], 'highlights_owner_release_count_invalid' );
				$assert( null === Free_Library_Settings_Lock::current() && ! $owner->is_highlights_current(), 'settings_owner_not_cleared' );
				$assert( null === $named_lock_owner( $observer ), 'highlights_lock_not_released' );
				$settings = Free_Library_Settings_Lock::acquire();
				$assert( $settings instanceof Free_Library_Settings_Lock, 'settings_owner_acquisition_failed' );
				try {
					$assert( $settings->is_current() && Free_Library_Settings_Lock::current() === $settings, 'settings_owner_not_current' );
					$assert( ! $settings->is_highlights_current(), 'settings_owner_satisfied_highlights_predicate' );
				} finally {
					$settings->release();
				}
				$assert( null === Free_Library_Settings_Lock::current(), 'released_settings_owner_retained' );
			}
		);

		$run_case(
			'happy_settings_repeat_and_removal',
				static function () use ( $assert, $original, $observer, $option_row, $named_lock_owner, $start_runtime_watch, &$runtime_watch, $measure_operation, &$operation_measurements ): void {
				$seeded = array(
					'enabled' => false,
					'mode'    => 'carousel',
					'limit'   => 8,
					'ids'     => array( 7 ),
				);
				update_option( 'free_library_highlights', $seeded, false );
				$assert( $seeded === get_option( 'free_library_highlights', false ), 'happy_state_seed_failed' );
				$before_version = $option_row( $observer, 'free_library_public_cache_version' );
				$before_last_changed = wp_cache_get( 'last_changed', free_library_public_cache_group() );
				Free_Library_Highlight_Service::reset_request_cache();
				$start_runtime_watch();
				$first_measurement = $measure_operation(
					static function () {
						return Free_Library_Highlight_Service::update_settings(
							array(
								'enabled' => true,
								'mode'    => 'cards',
								'limit'   => 5,
							),
							1
						);
					}
				);
				$first = $first_measurement['result'];
				$operation_measurements['settings_update'] = array(
					'num_queries_delta' => $first_measurement['num_queries_delta'],
					'elapsed_ms'        => $first_measurement['elapsed_ms'],
				);
				$expected = array(
					'enabled' => true,
					'mode'    => 'cards',
					'limit'   => 5,
					'ids'     => array( 7 ),
				);
				$assert( array( 'settings' => array( 'enabled' => true, 'mode' => 'cards', 'limit' => 5 ) ) === $first, 'settings_update_response_invalid' );
				$assert( $expected === get_option( 'free_library_highlights', false ), 'settings_update_option_invalid' );
				$first_row = $option_row( $observer, 'free_library_highlights' );
				$assert( is_array( $first_row ) && $expected === maybe_unserialize( $first_row['option_value'] ), 'settings_update_physical_option_invalid' );
				$first_version = $option_row( $observer, 'free_library_public_cache_version' );
				$assert( $first_version !== $before_version, 'settings_update_did_not_bump_public_cache' );
				$first_last_changed = wp_cache_get( 'last_changed', free_library_public_cache_group() );
				$assert( $first_last_changed !== $before_last_changed, 'settings_update_did_not_update_public_cache_group' );
				$assert( 1 === $runtime_watch['release_queries'], 'settings_update_lock_release_count_invalid' );
				$assert( null === $named_lock_owner( $observer ), 'settings_update_lock_retained' );

				$before_repeat         = $option_row( $observer, 'free_library_highlights' );
				$before_repeat_version = $option_row( $observer, 'free_library_public_cache_version' );
				$before_repeat_changed = wp_cache_get( 'last_changed', free_library_public_cache_group() );
				$runtime_watch['release_queries'] = 0;
				$repeat_measurement = $measure_operation(
					static function () {
						return Free_Library_Highlight_Service::update_settings(
							array(
								'enabled' => true,
								'mode'    => 'cards',
								'limit'   => 5,
							),
							1
						);
					}
				);
				$repeat = $repeat_measurement['result'];
				$operation_measurements['settings_repeat'] = array(
					'num_queries_delta' => $repeat_measurement['num_queries_delta'],
					'elapsed_ms'        => $repeat_measurement['elapsed_ms'],
				);
				$assert( array( 'settings' => array( 'enabled' => true, 'mode' => 'cards', 'limit' => 5 ) ) === $repeat, 'settings_repeat_response_invalid' );
				$assert( $before_repeat === $option_row( $observer, 'free_library_highlights' ), 'settings_repeat_changed_option' );
				$assert( $before_repeat_version === $option_row( $observer, 'free_library_public_cache_version' ), 'settings_repeat_bumped_public_cache' );
				$assert( $before_repeat_changed === wp_cache_get( 'last_changed', free_library_public_cache_group() ), 'settings_repeat_changed_public_cache_group' );
				$assert( 1 === $runtime_watch['release_queries'], 'settings_repeat_lock_release_count_invalid' );
				$assert( null === $named_lock_owner( $observer ), 'settings_repeat_lock_retained' );

				$runtime_watch['release_queries'] = 0;
				$before_removal_version = $option_row( $observer, 'free_library_public_cache_version' );
				$before_removal_changed = wp_cache_get( 'last_changed', free_library_public_cache_group() );
				$removal_measurement = $measure_operation(
					static function () {
						return Free_Library_Highlight_Service::set_item_highlighted( 7, array( 'highlighted' => false ), 1 );
					}
				);
				$removed = $removal_measurement['result'];
				$operation_measurements['highlight_removal'] = array(
					'num_queries_delta' => $removal_measurement['num_queries_delta'],
					'elapsed_ms'        => $removal_measurement['elapsed_ms'],
				);
				$expected['ids'] = array();
				$assert( array( 'id' => 7, 'is_highlighted' => false ) === $removed, 'highlight_removal_response_invalid' );
				$assert( $expected === get_option( 'free_library_highlights', false ), 'highlight_removal_changed_other_fields' );
				$removal_row = $option_row( $observer, 'free_library_highlights' );
				$assert( is_array( $removal_row ) && $expected === maybe_unserialize( $removal_row['option_value'] ), 'highlight_removal_physical_option_invalid' );
				$assert( $before_removal_version !== $option_row( $observer, 'free_library_public_cache_version' ), 'highlight_removal_did_not_bump_public_cache' );
				$assert( $before_removal_changed !== wp_cache_get( 'last_changed', free_library_public_cache_group() ), 'highlight_removal_did_not_update_public_cache_group' );
				$assert( 1 === $runtime_watch['release_queries'], 'highlight_removal_lock_release_count_invalid' );
				$assert( null === $named_lock_owner( $observer ), 'highlight_removal_lock_retained' );
		}
		);

		$run_case(
			'locked_read_global_drift',
			static function () use ( $assert, $replacement, $observer, $add_hook, $start_runtime_watch, &$runtime_watch, $option_row ): void {
				$seeded = array(
					'enabled' => false,
					'mode'    => 'carousel',
					'limit'   => 8,
					'ids'     => array(),
				);
				update_option( 'free_library_highlights', $seeded, false );
				$assert( $seeded === get_option( 'free_library_highlights', false ), 'read_drift_state_seed_failed' );
				$option_before  = $option_row( $observer, 'free_library_highlights' );
				$version_before = $option_row( $observer, 'free_library_public_cache_version' );
				$swapped        = false;
				$swap           = static function ( $pre_option ) use ( &$swapped, $replacement, &$runtime_watch ) {
					if ( ! $swapped ) {
						$swapped = true;
						$GLOBALS['wpdb'] = $replacement;
						$runtime_watch['watch_after_drift'] = true;
					}
					return $pre_option;
				};
				$add_hook( 'pre_option_free_library_highlights', $swap );
				$start_runtime_watch();
				$runtime_watch['watch_after_drift'] = false;
				$result = Free_Library_Highlight_Service::update_settings( array( 'enabled' => true ), 1 );
				$runtime_watch['watch_after_drift'] = true;
				$assert( $swapped && $GLOBALS['wpdb'] === $replacement, 'read_drift_hook_not_reached' );
				$assert( is_wp_error( $result ) && 'highlight_lock_failed' === $result->get_error_code() && 500 === ( $result->get_error_data()['status'] ?? null ), 'read_drift_response_invalid' );
				$assert( $option_before === $option_row( $observer, 'free_library_highlights' ), 'read_drift_changed_highlight_option' );
				$assert( $version_before === $option_row( $observer, 'free_library_public_cache_version' ), 'read_drift_bumped_public_cache' );
				$assert( 1 === $runtime_watch['release_queries'], 'read_drift_lock_release_count_invalid' );
				$assert( 0 === $runtime_watch['mutations_after_drift'], 'read_drift_had_later_mutation' );
				$assert( 0 === $runtime_watch['replacement_release_queries'], 'read_drift_replacement_received_release' );
				$assert( 0 === $runtime_watch['replacement_mutations_after_drift'], 'read_drift_replacement_received_mutation' );
			}
		);

		$run_case(
			'added_option_drift',
			static function () use ( $assert, $original, $replacement, $observer, $add_hook, $start_runtime_watch, &$runtime_watch, $option_row ): void {
				delete_option( 'free_library_highlights' );
				$assert( false === get_option( 'free_library_highlights', false ), 'add_drift_option_remove_failed' );
				$version_before = $option_row( $observer, 'free_library_public_cache_version' );
				$swapped        = false;
				$swap           = static function ( $option, $value ) use ( &$swapped, &$runtime_watch, $original, $replacement, $assert ): void {
					if ( 'free_library_highlights' === $option && ! $swapped ) {
						$swapped = true;
						$assert( $GLOBALS['wpdb'] === $original, 'added_option_global_not_original' );
						$GLOBALS['wpdb'] = $replacement;
						$runtime_watch['watch_after_drift'] = true;
					}
				};
				$add_hook( 'added_option', $swap, PHP_INT_MAX, 2 );
				$start_runtime_watch();
				$expected = array(
					'enabled' => true,
					'mode'    => 'cards',
					'limit'   => 5,
					'ids'     => array(),
				);
				$result = Free_Library_Highlight_Service::update_settings( array( 'enabled' => true, 'mode' => 'cards', 'limit' => 5 ), 1 );
				$assert( $swapped, 'added_option_hook_not_reached' );
				$assert( is_wp_error( $result ) && 'highlight_lock_failed' === $result->get_error_code() && 500 === ( $result->get_error_data()['status'] ?? null ), 'added_option_drift_response_invalid' );
				$persisted_row = $option_row( $observer, 'free_library_highlights' );
				$assert( is_array( $persisted_row ) && $expected === maybe_unserialize( $persisted_row['option_value'] ), 'added_option_drift_lost_committed_write' );
				$assert( $version_before === $option_row( $observer, 'free_library_public_cache_version' ), 'added_option_drift_bumped_public_cache' );
				$assert( 1 === $runtime_watch['release_queries'], 'added_option_drift_lock_release_count_invalid' );
				$assert( 0 === $runtime_watch['mutations_after_drift'], 'added_option_drift_had_later_mutation' );
				$assert( 0 === $runtime_watch['replacement_release_queries'], 'added_option_replacement_received_release' );
				$assert( 0 === $runtime_watch['replacement_mutations_after_drift'], 'added_option_replacement_received_mutation' );
			}
		);

		$run_case(
			'updated_option_drift',
			static function () use ( $assert, $original, $replacement, $observer, $add_hook, $start_runtime_watch, &$runtime_watch, $option_row ): void {
				$seeded = array(
					'enabled' => false,
					'mode'    => 'carousel',
					'limit'   => 8,
					'ids'     => array( 7 ),
				);
				update_option( 'free_library_highlights', $seeded, false );
				$assert( $seeded === get_option( 'free_library_highlights', false ), 'update_drift_state_seed_failed' );
				$version_before = $option_row( $observer, 'free_library_public_cache_version' );
				$swapped        = false;
				$swap           = static function ( $option, $old_value = null, $value = null ) use ( &$swapped, &$runtime_watch, $original, $replacement, $assert ): void {
					if ( 'free_library_highlights' === $option && ! $swapped ) {
						$swapped = true;
						$assert( $GLOBALS['wpdb'] === $original, 'updated_option_global_not_original' );
						$GLOBALS['wpdb'] = $replacement;
						$runtime_watch['watch_after_drift'] = true;
					}
				};
				$add_hook( 'updated_option', $swap, PHP_INT_MAX, 3 );
				$start_runtime_watch();
				$expected = array(
					'enabled' => true,
					'mode'    => 'cards',
					'limit'   => 5,
					'ids'     => array( 7 ),
				);
				$result = Free_Library_Highlight_Service::update_settings( array( 'enabled' => true, 'mode' => 'cards', 'limit' => 5 ), 1 );
				$assert( $swapped, 'updated_option_hook_not_reached' );
				$assert( is_wp_error( $result ) && 'highlight_lock_failed' === $result->get_error_code() && 500 === ( $result->get_error_data()['status'] ?? null ), 'updated_option_drift_response_invalid' );
				$persisted_row = $option_row( $observer, 'free_library_highlights' );
				$assert( is_array( $persisted_row ) && $expected === maybe_unserialize( $persisted_row['option_value'] ), 'updated_option_drift_lost_committed_write' );
				$assert( $version_before === $option_row( $observer, 'free_library_public_cache_version' ), 'updated_option_drift_bumped_public_cache' );
				$assert( 1 === $runtime_watch['release_queries'], 'updated_option_drift_lock_release_count_invalid' );
				$assert( 0 === $runtime_watch['mutations_after_drift'], 'updated_option_drift_had_later_mutation' );
				$assert( 0 === $runtime_watch['replacement_release_queries'], 'updated_option_replacement_received_release' );
				$assert( 0 === $runtime_watch['replacement_mutations_after_drift'], 'updated_option_replacement_received_mutation' );
			}
		);

		$run_case(
			'updated_option_throw',
			static function () use ( $assert, $original, $observer, $add_hook, $start_runtime_watch, &$runtime_watch, $option_row ): void {
				$seeded = array(
					'enabled' => false,
					'mode'    => 'carousel',
					'limit'   => 8,
					'ids'     => array(),
				);
				update_option( 'free_library_highlights', $seeded, false );
				$assert( $seeded === get_option( 'free_library_highlights', false ), 'throw_case_state_seed_failed' );
				$version_before = $option_row( $observer, 'free_library_public_cache_version' );
				$marker         = 'fixture-highlight-callback-marker';
				$throws         = false;
				$throw          = static function ( $option ) use ( &$throws, &$runtime_watch ): void {
					if ( 'free_library_highlights' === $option && ! $throws ) {
						$throws = true;
						$runtime_watch['watch_after_drift'] = true;
						throw new RuntimeException( esc_html( 'fixture-highlight-callback-marker' ) );
					}
				};
				$add_hook( 'updated_option', $throw, PHP_INT_MAX, 3 );
				$start_runtime_watch();
				$expected = array(
					'enabled' => true,
					'mode'    => 'cards',
					'limit'   => 5,
					'ids'     => array(),
				);
				$result = Free_Library_Highlight_Service::update_settings( array( 'enabled' => true, 'mode' => 'cards', 'limit' => 5 ), 1 );
				$assert( $throws, 'throwing_updated_option_hook_not_reached' );
				$assert(
					is_wp_error( $result )
					&& 'highlight_persist_failed' === $result->get_error_code()
					&& 500 === ( $result->get_error_data()['status'] ?? null )
					&& ! str_contains( $result->get_error_message(), $marker ),
					'updated_option_throw_response_invalid'
				);
				$persisted_row = $option_row( $observer, 'free_library_highlights' );
				$assert( is_array( $persisted_row ) && $expected === maybe_unserialize( $persisted_row['option_value'] ), 'updated_option_throw_lost_committed_write' );
				$assert( $version_before === $option_row( $observer, 'free_library_public_cache_version' ), 'updated_option_throw_bumped_public_cache' );
				$assert( 1 === $runtime_watch['release_queries'], 'updated_option_throw_lock_release_count_invalid' );
				$assert( 0 === $runtime_watch['mutations_after_drift'], 'updated_option_throw_had_later_mutation' );
			}
		);

		$run_case(
			'reconnect_successor_preservation',
			static function () use (
				$assert,
				$original,
				$observer,
				$observer_connection_id,
				$prefix,
				$options_table,
				$database_name,
				$assert_options_table,
				$named_lock_owner,
				$add_hook,
				$start_runtime_watch,
				&$runtime_watch,
				&$successor_lock_owned,
				&$successor_connection_id,
				$connection_id,
				$option_row
			): void {
				$seeded = array(
					'enabled' => false,
					'mode'    => 'carousel',
					'limit'   => 8,
					'ids'     => array(),
				);
				update_option( 'free_library_highlights', $seeded, false );
				$assert( $seeded === get_option( 'free_library_highlights', false ), 'reconnect_case_state_seed_failed' );
				$old_connection_id = $connection_id( $original );
				$version_before    = $option_row( $observer, 'free_library_public_cache_version' );
				$reconnected       = false;
				$reconnect         = static function ( $value ) use (
					&$reconnected,
					&$runtime_watch,
					&$successor_lock_owned,
					&$successor_connection_id,
					$original,
					$prefix,
					$options_table,
					$database_name,
					$assert_options_table,
					$old_connection_id,
					$connection_id,
					$assert
				) {
					if ( $reconnected ) {
						return $value;
					}
					$reconnected = true;
					$original->close();
					$assert( true === $original->db_connect(), 'original_database_reconnect_failed' );
					$GLOBALS['wpdb'] = $original;
					$assert(
						$database_name( $original ) === (string) DB_NAME
						&& $original->prefix === $prefix
						&& $original->options === $options_table,
						'reconnected_database_binding_changed'
					);
					$assert_options_table( $original, $options_table );
					$successor_connection_id = $connection_id( $original );
					$assert( $successor_connection_id !== $old_connection_id, 'reconnected_session_id_not_new' );
					$original->last_error = '';
					$acquired             = $original->get_var( $original->prepare( 'SELECT GET_LOCK(%s,0)', 'free_library_highlights' ) );
					$assert( in_array( $acquired, array( 1, '1' ), true ) && '' === $original->last_error, 'successor_lock_acquisition_failed' );
					$successor_lock_owned = true;
					$runtime_watch['watch_after_drift'] = false;
					return $value;
				};
				$add_hook( 'pre_update_option_free_library_highlights', $reconnect, PHP_INT_MAX, 3 );
				$start_runtime_watch();
				$expected = array(
					'enabled' => true,
					'mode'    => 'cards',
					'limit'   => 5,
					'ids'     => array(),
				);
				$result = Free_Library_Highlight_Service::update_settings( array( 'enabled' => true, 'mode' => 'cards', 'limit' => 5 ), 1 );
				$assert( $reconnected && $successor_lock_owned, 'reconnect_hook_not_completed' );
				$assert( is_wp_error( $result ) && 'highlight_lock_failed' === $result->get_error_code() && 500 === ( $result->get_error_data()['status'] ?? null ), 'reconnect_drift_response_invalid' );
				$persisted_row = $option_row( $observer, 'free_library_highlights' );
				$assert( is_array( $persisted_row ) && $expected === maybe_unserialize( $persisted_row['option_value'] ), 'reconnect_drift_lost_inflight_write' );
				$assert( $observer_connection_id === $connection_id( $observer ), 'observer_session_changed' );
				$assert( $successor_connection_id === $connection_id( $original ), 'reconnected_session_changed_again' );
				$assert( 0 === $runtime_watch['release_queries'], 'runtime_released_successor_lock' );
				$assert( $version_before === $option_row( $observer, 'free_library_public_cache_version' ), 'reconnect_drift_bumped_public_cache' );
				$assert( $successor_connection_id === $named_lock_owner( $observer ), 'successor_lock_owner_not_observed' );
			}
		);

		$run_case(
			'caller_transaction_refusal',
			static function () use ( $assert, $original, $observer, $option_row, $named_lock_owner, &$transaction_open, $options_table, $start_runtime_watch, &$runtime_watch ): void {
				$preimage = $option_row( $observer, 'free_library_highlights' );
				$original->last_error = '';
				$started              = $original->query( 'START TRANSACTION' );
				$assert( is_int( $started ) && '' === $original->last_error, 'caller_transaction_start_failed' );
				$transaction_open = true;
				$assert( true === Free_Library_Transaction_State::is_active( $original ), 'caller_transaction_not_detected' );
				$witness = array(
					'enabled' => true,
					'mode'    => 'cards',
					'limit'   => 7,
					'ids'     => array(),
				);
				if ( is_array( $preimage ) && $witness === maybe_unserialize( $preimage['option_value'] ) ) {
					$witness['limit'] = 9;
				}
				$witness_raw = maybe_serialize( $witness );
				$original->last_error = '';
				if ( null === $preimage ) {
					$written = $original->insert(
						$options_table,
						array(
							'option_name'  => 'free_library_highlights',
							'option_value' => $witness_raw,
							'autoload'     => 'no',
						),
						array( '%s', '%s', '%s' )
					);
				} else {
					$written = $original->update(
						$options_table,
						array( 'option_value' => $witness_raw ),
						array( 'option_name' => 'free_library_highlights' ),
						array( '%s' ),
						array( '%s' )
					);
				}
				$assert( 1 === $written && '' === $original->last_error, 'caller_transaction_witness_write_failed' );
				wp_cache_delete( 'free_library_highlights', 'options' );
				wp_cache_delete( 'alloptions', 'options' );
				wp_cache_delete( 'notoptions', 'options' );
				$start_runtime_watch();
				$result = Free_Library_Highlight_Service::update_settings( array( 'enabled' => false ), 1 );
				$assert( is_wp_error( $result ) && 'highlight_lock_failed' === $result->get_error_code() && 500 === ( $result->get_error_data()['status'] ?? null ), 'caller_transaction_refusal_response_invalid' );
				$assert( true === Free_Library_Transaction_State::is_active( $original ), 'highlight_command_ended_caller_transaction' );
				$own_row = $option_row( $original, 'free_library_highlights' );
				$seen_row = $option_row( $observer, 'free_library_highlights' );
				$assert( is_array( $own_row ) && $witness_raw === $own_row['option_value'], 'caller_transaction_witness_not_pending' );
				$assert( $preimage === $seen_row, 'observer_saw_uncommitted_witness' );
				$assert( null === $named_lock_owner( $observer ), 'caller_transaction_took_highlight_lock' );
				$assert( 0 === $runtime_watch['acquire_queries'], 'caller_transaction_attempted_lock_acquire' );
				$assert( 0 === $runtime_watch['release_queries'], 'caller_transaction_attempted_lock_release' );
				$original->last_error = '';
				$rolled_back          = $original->query( 'ROLLBACK' );
				$assert( is_int( $rolled_back ) && '' === $original->last_error, 'caller_transaction_explicit_rollback_failed' );
				$transaction_open = false;
				$assert( false === Free_Library_Transaction_State::is_active( $original ), 'caller_transaction_rollback_not_complete' );
				$assert( $preimage === $option_row( $observer, 'free_library_highlights' ), 'caller_transaction_rollback_changed_preimage' );
		}
		);

		$cleanup_case();
		$assert( $baseline_options === $options_image( $original ), 'final_options_snapshot_not_restored' );
		$assert( $baseline_options === $options_image( $observer ), 'final_observer_options_snapshot_not_restored' );
		$assert( $baseline_tables === $table_image( $original ), 'final_tables_snapshot_not_restored' );
		$assert( false === Free_Library_Transaction_State::is_active( $original ), 'final_original_transaction_active' );
		$assert( false === Free_Library_Transaction_State::is_active( $observer ), 'final_observer_transaction_active' );
		$assert( false === Free_Library_Transaction_State::is_active( $replacement ), 'final_replacement_transaction_active' );
		$assert( null === $named_lock_owner( $observer ), 'final_highlight_lock_retained' );
		$assert( null === Free_Library_Settings_Lock::current(), 'final_settings_owner_retained' );
		Free_Library_Highlight_Service::reset_request_cache();

		return array(
			'passed_cases'           => count( $measurements ),
			'case_measurements'      => $measurements,
			'operation_measurements' => $operation_measurements,
			'initial_native_sessions' => 3,
			'options_rows'           => count( $baseline_options ),
			'options_restored'       => true,
			'tables_unchanged'       => true,
			'locks_and_transactions_closed' => true,
		);
	} finally {
		try {
			if ( is_array( $baseline_selected ) && $observer instanceof wpdb ) {
				$cleanup_case();
			}
		} finally {
			try {
				$GLOBALS['wpdb'] = $original;
				$remove_hooks();
				if ( $transaction_open ) {
					$original->query( 'ROLLBACK' );
					$transaction_open = false;
				}
				if ( $successor_lock_owned && is_string( $successor_connection_id ) ) {
					$original->last_error = '';
					$released             = $original->get_var(
						$original->prepare(
							"SELECT CASE WHEN CAST(CONNECTION_ID() AS CHAR)=%s AND CAST(IS_USED_LOCK(%s) AS CHAR)=%s THEN RELEASE_LOCK(%s) ELSE NULL END AS released",
							$successor_connection_id,
							'free_library_highlights',
							$successor_connection_id,
							'free_library_highlights'
						)
					);
					if ( in_array( $released, array( 1, '1' ), true ) ) {
						$successor_lock_owned    = false;
						$successor_connection_id = null;
					}
				}
			} finally {
				$GLOBALS['wpdb'] = $original;
				$remove_hooks();
				Free_Library_Highlight_Service::reset_request_cache();
				wp_set_current_user( $previous_actor );
				foreach ( $suppression as $saved ) {
					$saved[0]->suppress_errors( $saved[1] );
				}
				if ( $observer instanceof wpdb ) {
					$observer->close();
				}
				if ( $replacement instanceof wpdb ) {
					$replacement->close();
				}
			}
		}
	}
}

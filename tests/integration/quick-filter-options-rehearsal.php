<?php
/**
 * Native WordPress REST rehearsal for quick-filter option ownership.
 *
 * @package FreeLibrary\Tests\Integration
 */

declare( strict_types=1 );

/**
 * Read only the three owned option rows through the captured native connection.
 *
 * @param wpdb   $database Captured WordPress database.
 * @param string $table Captured options table.
 * @return array<string,array{exists:bool,value:string,autoload:?string}> Exact cells.
 */
function filecmd_quick_filter_native_snapshot( wpdb $database, string $table ): array {
	$names                 = array(
		'free_library_quick_filters',
		'free_library_quick_filters_enabled',
		'free_library_public_cache_version',
	);
	$database->last_error  = '';
	$database->last_result = array();
	$database->num_rows    = 0;
	$sql                   = $database->prepare(
		'SELECT option_name, option_value, autoload FROM %i WHERE option_name IN (%s,%s,%s) ORDER BY option_name LIMIT 4',
		$table,
		$names[0],
		$names[1],
		$names[2]
	);
	filecmd_assert( is_string( $sql ) && '' !== $sql, 'Quick-filter option snapshot could not be prepared.' );
	$count      = $database->query( $sql );
	$properties = get_object_vars( $database );
	$rows       = $properties['last_result'] ?? null;
	filecmd_assert(
		'' === ( $properties['last_error'] ?? null )
		&& is_int( $count )
		&& 0 <= $count
		&& 3 >= $count
		&& ( $properties['num_rows'] ?? null ) === $count
		&& is_array( $rows )
		&& array_is_list( $rows )
		&& count( $rows ) === $count,
		'Quick-filter option snapshot was not an exact native observation.'
	);

	$snapshot = array_fill_keys(
		$names,
		array(
			'exists'   => false,
			'value'    => '',
			'autoload' => null,
		)
	);
	foreach ( $rows as $row ) {
		filecmd_assert( $row instanceof stdClass && stdClass::class === get_class( $row ), 'Quick-filter option row shape was unexpected.' );
		$fields = get_object_vars( $row );
		filecmd_assert(
			array( 'option_name', 'option_value', 'autoload' ) === array_keys( $fields )
			&& is_string( $fields['option_name'] )
			&& in_array( $fields['option_name'], $names, true )
			&& is_string( $fields['option_value'] )
			&& is_string( $fields['autoload'] )
			&& ! $snapshot[ $fields['option_name'] ]['exists'],
			'Quick-filter option row was malformed or duplicated.'
		);
		$snapshot[ $fields['option_name'] ] = array(
			'exists'   => true,
			'value'    => $fields['option_value'],
			'autoload' => $fields['autoload'],
		);
	}
	return $snapshot;
}

/**
 * Clear only fixed WordPress option cache entries needed by this fixture.
 *
 * @param string[] $names Owned option names.
 * @return void
 */
function filecmd_quick_filter_clear_option_caches( array $names ): void {
	wp_cache_delete( 'alloptions', 'options' );
	wp_cache_delete( 'notoptions', 'options' );
	foreach ( $names as $name ) {
		wp_cache_delete( $name, 'options' );
	}
}

/**
 * Execute a prepared native deletion of the two quick-filter rows.
 *
 * @param wpdb   $database Captured WordPress database.
 * @param string $table Captured options table.
 * @return void
 */
function filecmd_quick_filter_remove_initial_pair( wpdb $database, string $table ): void {
	$database->last_error = '';
	$sql                  = $database->prepare(
		'DELETE FROM %i WHERE option_name IN (%s,%s)',
		$table,
		'free_library_quick_filters',
		'free_library_quick_filters_enabled'
	);
	filecmd_assert( is_string( $sql ) && '' !== $sql, 'Initial quick-filter cleanup could not be prepared.' );
	$result = $database->query( $sql );
	filecmd_assert( is_int( $result ) && 0 <= $result && '' === (string) $database->last_error, 'Initial quick-filter cleanup failed.' );
	filecmd_quick_filter_clear_option_caches(
		array( 'free_library_quick_filters', 'free_library_quick_filters_enabled' )
	);
	$snapshot = filecmd_quick_filter_native_snapshot( $database, $table );
	filecmd_assert(
		! $snapshot['free_library_quick_filters']['exists']
		&& ! $snapshot['free_library_quick_filters_enabled']['exists'],
		'Quick-filter options were not physically absent at fixture start.'
	);
}

/**
 * Restore the exact presence, raw bytes and autoload cell for the three owned rows.
 *
 * @param wpdb                                                           $database Captured WordPress database.
 * @param string                                                         $table Captured options table.
 * @param array<string,array{exists:bool,value:string,autoload:?string}> $preimage Original native cells.
 * @return void
 */
function filecmd_quick_filter_restore_options( wpdb $database, string $table, array $preimage ): void {
	$names                = array(
		'free_library_quick_filters',
		'free_library_quick_filters_enabled',
		'free_library_public_cache_version',
	);
	$previous_suppression = $database->suppress_errors( true );
	filecmd_assert( is_bool( $previous_suppression ), 'Could not capture database error suppression for cleanup.' );
	try {
		foreach ( $names as $name ) {
			$database->last_error = '';
			$delete               = $database->prepare( 'DELETE FROM %i WHERE option_name = %s', $table, $name );
			filecmd_assert( is_string( $delete ) && '' !== $delete, 'Option restoration delete could not be prepared.' );
			$deleted = $database->query( $delete );
			filecmd_assert( is_int( $deleted ) && 0 <= $deleted && '' === (string) $database->last_error, 'Option restoration delete failed.' );
			if ( $preimage[ $name ]['exists'] ) {
				filecmd_assert( is_string( $preimage[ $name ]['autoload'] ), 'Original option autoload cell was unavailable.' );
				$insert = $database->prepare(
					'INSERT INTO %i (option_name, option_value, autoload) VALUES (%s,%s,%s)',
					$table,
					$name,
					$preimage[ $name ]['value'],
					$preimage[ $name ]['autoload']
				);
				filecmd_assert( is_string( $insert ) && '' !== $insert, 'Option restoration insert could not be prepared.' );
				$inserted = $database->query( $insert );
				filecmd_assert( 1 === $inserted && '' === (string) $database->last_error, 'Option restoration insert failed.' );
			}
		}
		$restored = filecmd_quick_filter_native_snapshot( $database, $table );
		foreach ( $names as $name ) {
			filecmd_assert( $restored[ $name ] === $preimage[ $name ], 'An owned option did not return to its exact native preimage.' );
		}
	} finally {
		$database->suppress_errors( $previous_suppression );
	}
	filecmd_quick_filter_clear_option_caches( $names );
}

/**
 * Build and execute one actual WordPress REST request with a native JSON body.
 *
 * @param string                   $method HTTP method.
 * @param string                   $route Registered REST route.
 * @param array<string,mixed>|null $payload Native JSON payload, or null for GET.
 * @param int                      $actor Expected current actor.
 * @param string                   $label Evidence label for the scoped SQL observer.
 * @param array<string,mixed>|null $active_observation Active native query counters by reference.
 * @param int                      $http_calls Number of blocked external HTTP calls by reference.
 * @return array<string,mixed> Bounded native response and query evidence.
 */
function filecmd_quick_filter_rest_request(
	string $method,
	string $route,
	?array $payload,
	int $actor,
	string $label,
	?array &$active_observation,
	int &$http_calls
): array {
	wp_set_current_user( $actor );
	$request = new WP_REST_Request( $method, $route );
	if ( null !== $payload ) {
		$body = wp_json_encode( $payload );
		filecmd_assert( is_string( $body ), 'Quick-filter REST body could not be encoded as JSON.' );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body( $body );
	}

	$original_database = $GLOBALS['wpdb'] ?? null;
	filecmd_assert( $original_database instanceof wpdb, 'Quick-filter REST request requires the original WordPress wpdb connection.' );
	$http_before        = $http_calls;
	$mail_before        = (int) ( $GLOBALS['filecmd_mail_calls'] ?? 0 );
	$active_observation = filecmd_quick_filter_observation( $label );
	try {
		$response = rest_do_request( $request );
	} finally {
		$metrics            = $active_observation;
		$active_observation = null;
		filecmd_assert( ( $GLOBALS['wpdb'] ?? null ) === $original_database, 'Quick-filter REST handling replaced the global database connection.' );
	}
	filecmd_assert( $response instanceof WP_REST_Response, 'Native quick-filter request did not return a REST response.' );
	filecmd_assert( get_current_user_id() === $actor, 'Quick-filter REST handling changed the current actor.' );
	filecmd_assert( $http_calls === $http_before, 'Quick-filter REST handling attempted external HTTP.' );
	filecmd_assert(
		(int) ( $GLOBALS['filecmd_mail_calls'] ?? 0 ) === $mail_before,
		'Quick-filter REST handling changed the harness mail count.'
	);
	$data       = $response->get_data();
	$error_data = is_array( $data ) && is_array( $data['data'] ?? null ) ? $data['data'] : array();
	return array(
		'status'     => $response->get_status(),
		'data'       => $data,
		'code'       => is_array( $data ) && is_string( $data['code'] ?? null ) ? $data['code'] : '',
		'error_data' => $error_data,
		'metrics'    => is_array( $metrics ) ? $metrics : array(),
	);
}

/**
 * Create a zeroed set of bounded SQL observations for one REST operation.
 *
 * @param string $label Fixed evidence label.
 * @return array<string,mixed> Native query counters.
 */
function filecmd_quick_filter_observation( string $label ): array {
	return array(
		'label'                   => $label,
		'queries'                 => 0,
		'dml'                     => 0,
		'ddl'                     => 0,
		'transaction'             => array(
			'start'             => 0,
			'begin'             => 0,
			'commit'            => 0,
			'rollback'          => 0,
			'savepoint'         => 0,
			'release_savepoint' => 0,
			'set'               => 0,
			'other'             => 0,
		),
		'savepoint_names'         => array(),
		'release_savepoint_names' => array(),
		'non_contract_savepoint'  => 0,
		'locks'                   => array(
			'get'       => 0,
			'release'   => 0,
			'is_used'   => 0,
			'other'     => 0,
			'key_match' => true,
		),
	);
}

/**
 * Assert a public read or early refusal had no persistent or transaction effects.
 *
 * @param array<string,mixed> $metrics Measured native query counts.
 * @return void
 */
function filecmd_quick_filter_assert_no_effects( array $metrics ): void {
	$lock_counts = $metrics['locks'];
	unset( $lock_counts['key_match'] );
	filecmd_assert(
		0 === $metrics['dml']
		&& 0 === $metrics['ddl']
		&& 0 === array_sum( $metrics['transaction'] )
		&& 0 === array_sum( $lock_counts ),
		'Quick-filter read or early refusal issued persistent or transaction-control SQL.'
	);
}

/**
 * Admit only the existing random transaction-state probes and fixed lock reads.
 *
 * @param array<string,mixed> $metrics Measured native query counts.
 * @param bool                $allow_lock_acquire Whether one owned lock acquisition is expected.
 * @param bool                $allow_lock_release Whether one owned lock release is expected.
 * @param bool                $allow_lock_check Whether fixed owner checks are expected.
 * @param bool                $allow_dml Whether the operation is expected to write its admitted options.
 * @return void
 */
function filecmd_quick_filter_assert_lock_protocol(
	array $metrics,
	bool $allow_lock_acquire,
	bool $allow_lock_release,
	bool $allow_lock_check,
	bool $allow_dml = false
): void {
	$saves    = $metrics['savepoint_names'];
	$releases = $metrics['release_savepoint_names'];
	sort( $saves );
	sort( $releases );
	filecmd_assert(
		( $allow_dml || 0 === $metrics['dml'] )
		&& 0 === $metrics['ddl']
		&& 0 === $metrics['transaction']['start']
		&& 0 === $metrics['transaction']['begin']
		&& 0 === $metrics['transaction']['commit']
		&& 0 === $metrics['transaction']['rollback']
		&& 0 === $metrics['transaction']['set']
		&& 0 === $metrics['transaction']['other']
		&& 0 === $metrics['non_contract_savepoint']
		&& count( $saves ) === $metrics['transaction']['savepoint']
		&& count( $releases ) === $metrics['transaction']['release_savepoint']
		&& $saves === $releases
		&& $metrics['locks']['key_match'],
		'Quick-filter lock request exceeded the shared idle-probe and fixed-lock protocol.'
	);
	filecmd_assert(
		$allow_lock_acquire ? 1 === $metrics['locks']['get'] : 0 === $metrics['locks']['get'],
		'Quick-filter lock acquisition count was unexpected.'
	);
	filecmd_assert(
		$allow_lock_release ? 1 === $metrics['locks']['release'] : 0 === $metrics['locks']['release'],
		'Quick-filter lock release count was unexpected.'
	);
	filecmd_assert(
		$allow_lock_check ? 0 < $metrics['locks']['is_used'] : 0 === $metrics['locks']['is_used'],
		'Quick-filter lock ownership query count was unexpected.'
	);
	filecmd_assert( 0 === $metrics['locks']['other'], 'Quick-filter lock request called an unrecognized advisory-lock function.' );
}

/**
 * Assert one finite REST error.
 *
 * @param array<string,mixed> $result Native REST result.
 * @param int                 $status Expected HTTP status.
 * @param string              $code Expected public error code, or empty for status-only checks.
 * @return void
 */
function filecmd_quick_filter_assert_error( array $result, int $status, string $code = '' ): void {
	filecmd_assert( $result['status'] === $status, 'Quick-filter REST status did not match the native contract.' );
	if ( '' !== $code ) {
		filecmd_assert( $result['code'] === $code, 'Quick-filter REST error code did not match the native contract.' );
	}
}

/**
 * Assert the exact public schema-v1 state fields and basic native types.
 *
 * @param mixed $data REST response data.
 * @param bool  $enabled Expected enabled value.
 * @param int   $filter_count Expected number of admitted rows.
 * @return array<string,mixed> Admitted state.
 */
function filecmd_quick_filter_assert_state( $data, bool $enabled, int $filter_count ): array {
	filecmd_assert(
		is_array( $data )
		&& array( 'schema_version', 'revision', 'enabled', 'filters' ) === array_keys( $data )
		&& 1 === $data['schema_version']
		&& is_string( $data['revision'] )
		&& 1 === preg_match( '/\A[a-f0-9]{64}\z/', $data['revision'] )
		&& is_bool( $data['enabled'] )
		&& $data['enabled'] === $enabled
		&& is_array( $data['filters'] )
		&& array_is_list( $data['filters'] )
		&& count( $data['filters'] ) === $filter_count,
		'Quick-filter REST state did not match the admitted public schema.'
	);
	foreach ( $data['filters'] as $row ) {
		filecmd_assert(
			is_array( $row )
			&& array( 'label', 'icon', 'params' ) === array_keys( $row )
			&& is_string( $row['label'] )
			&& is_string( $row['icon'] )
			&& $row['params'] instanceof stdClass,
			'Quick-filter REST row did not retain JSON object parameter maps.'
		);
	}
	return $data;
}

/**
 * Assert a public response contains no physical or private diagnostics.
 *
 * @param mixed  $data REST response data.
 * @param string $table Captured options table.
 * @return void
 */
function filecmd_quick_filter_assert_public_output( $data, string $table ): void {
	$json = wp_json_encode( $data );
	filecmd_assert( is_string( $json ), 'Quick-filter response could not be inspected as JSON.' );
	$haystack  = strtolower( $json );
	$forbidden = array(
		strtolower( $table ),
		strtolower( (string) DB_NAME ),
		strtolower( ABSPATH ),
		'option_name',
		'option_value',
		'last_error',
		'select ',
		'update ',
		'delete ',
		'create ',
	);
	foreach ( $forbidden as $needle ) {
		if ( '' !== $needle ) {
			filecmd_assert( ! str_contains( $haystack, $needle ), 'Quick-filter response exposed a physical or private diagnostic.' );
		}
	}
}

/**
 * Verify only the requested option cells are unchanged across a request.
 *
 * @param array<string,array{exists:bool,value:string,autoload:?string}> $before Pre-request cells.
 * @param array<string,array{exists:bool,value:string,autoload:?string}> $after Post-request cells.
 * @param string[]                                                       $names Fixed option names to compare.
 * @return void
 */
function filecmd_quick_filter_assert_unchanged( array $before, array $after, array $names ): void {
	foreach ( $names as $name ) {
		filecmd_assert( $before[ $name ] === $after[ $name ], 'Quick-filter request changed an option outside its admitted effect.' );
	}
}

/**
 * Assert that both real native options exist with exact desired serialized bytes.
 *
 * @param array<string,array{exists:bool,value:string,autoload:?string}>             $snapshot Current cells.
 * @param array<int,array{label:string,icon:string,params:array<int|string,string>}> $filters Expected filter rows.
 * @param string                                                                     $enabled_raw Expected exact enabled bytes.
 * @return void
 */
function filecmd_quick_filter_assert_pair( array $snapshot, array $filters, string $enabled_raw ): void {
	$serialized = maybe_serialize( $filters );
	filecmd_assert(
		is_string( $serialized )
		&& $snapshot['free_library_quick_filters']['exists']
		&& $snapshot['free_library_quick_filters']['value'] === $serialized
		&& $snapshot['free_library_quick_filters_enabled']['exists']
		&& $snapshot['free_library_quick_filters_enabled']['value'] === $enabled_raw,
		'Quick-filter option pair did not match the exact native target.'
	);
}

/**
 * Verify a set of admitted fixture-owned settings using WordPress option APIs.
 *
 * @param string                         $filters_option Stored filters option.
 * @param array<int,array<string,mixed>> $filters Admitted rows.
 * @param bool                           $enabled Enabled value.
 * @return void
 */
function filecmd_quick_filter_seed_healthy( string $filters_option, array $filters, bool $enabled ): void {
	filecmd_quick_filter_clear_option_caches(
		array( 'free_library_quick_filters', 'free_library_quick_filters_enabled' )
	);
	update_option( $filters_option, $filters, false );
	update_option( 'free_library_quick_filters_enabled', $enabled, false );
	filecmd_quick_filter_clear_option_caches(
		array( 'free_library_quick_filters', 'free_library_quick_filters_enabled' )
	);
}

/**
 * Run the real WordPress quick-filter option and REST protocol against native MySQL.
 *
 * @param array<string,int> $users Existing admin, subscriber-owner and generic user IDs.
 * @return array<string,mixed> Bounded native response, option, lock and side-effect evidence.
 */
function filecmd_quick_filter_option_cases( array $users ): array {
	$database = $GLOBALS['wpdb'] ?? null;
	filecmd_assert( $database instanceof wpdb, 'Quick-filter native fixture requires the real WordPress wpdb connection.' );
	filecmd_assert(
		defined( 'DB_NAME' ) && 1 === preg_match( '/\Afl_filecmd_[a-f0-9]{8}\z/', (string) DB_NAME ),
		'Quick-filter native fixture refused an unexpected database name.'
	);
	$database_properties = get_object_vars( $database );
	$table               = $database_properties['options'] ?? null;
	$prefix              = $database_properties['prefix'] ?? null;
	$show_errors         = $database_properties['show_errors'] ?? null;
	$suppression         = $database_properties['suppress_errors'] ?? null;
	filecmd_assert(
		is_string( $table )
		&& '' !== $table
		&& is_string( $prefix )
		&& is_bool( $show_errors )
		&& is_bool( $suppression )
		&& '' === ( $database_properties['last_error'] ?? null ),
		'Quick-filter native fixture requires a clean original database binding.'
	);
	filecmd_assert(
		class_exists( 'Free_Library_Transaction_State' )
		&& false === Free_Library_Transaction_State::is_active( $database ),
		'Quick-filter native fixture requires an idle native session.'
	);
	foreach ( array( 'admin', 'owner', 'generic' ) as $role ) {
		filecmd_assert( is_int( $users[ $role ] ?? null ) && 0 < $users[ $role ], 'Quick-filter fixture user set is incomplete.' );
	}

	$had_current_user      = array_key_exists( 'current_user', $GLOBALS );
	$original_current_user = $GLOBALS['current_user'] ?? null;
	$original_actor        = get_current_user_id();
	$preimage              = filecmd_quick_filter_native_snapshot( $database, $table );
	$http_calls            = 0;
	$mail_before           = (int) ( $GLOBALS['filecmd_mail_calls'] ?? 0 );
	$editor_id             = 0;
	$peer_database         = null;
	$peer_connection_id    = '';
	$peer_lock_key         = '';
	$peer_lock_owned       = false;
	$transaction_started   = false;
	$active_observation    = null;
	$fault_armed           = false;
	$fault_hits            = 0;
	$cache_fault_hits      = 0;
	$cleanup_errors        = array();
	$lock_key              = 'fl_quick_filters_' . substr(
		hash( 'sha256', DB_NAME . '|' . $prefix . '|' . get_current_blog_id() ),
		0,
		40
	);
	$owned_names           = array(
		'free_library_quick_filters',
		'free_library_quick_filters_enabled',
		'free_library_public_cache_version',
	);

	$query_observer       = static function ( $query ) use ( &$active_observation, $lock_key ) {
		if ( ! is_array( $active_observation ) || ! is_string( $query ) ) {
			return $query;
		}
		$sql = trim( $query );
		++$active_observation['queries'];
		if ( 1 === preg_match( '/\A(?:INSERT|UPDATE|DELETE|REPLACE)\b/i', $sql ) ) {
			++$active_observation['dml'];
		}
		if ( 1 === preg_match( '/\A(?:ALTER|CREATE|DROP|TRUNCATE|RENAME|ANALYZE|OPTIMIZE|REPAIR)\b/i', $sql ) ) {
			++$active_observation['ddl'];
		}
		if ( 1 === preg_match( '/\ASTART\s+TRANSACTION\b/i', $sql ) ) {
			++$active_observation['transaction']['start'];
		} elseif ( 1 === preg_match( '/\ABEGIN(?:\s+WORK)?\b/i', $sql ) ) {
			++$active_observation['transaction']['begin'];
		} elseif ( 1 === preg_match( '/\ACOMMIT\b/i', $sql ) ) {
			++$active_observation['transaction']['commit'];
		} elseif ( 1 === preg_match( '/\AROLLBACK\b/i', $sql ) ) {
			++$active_observation['transaction']['rollback'];
		} elseif ( 1 === preg_match( '/\ASAVEPOINT\b/i', $sql ) ) {
			++$active_observation['transaction']['savepoint'];
			if ( 1 === preg_match( '/\ASAVEPOINT\s+(?:\x60)?([A-Za-z0-9_]+)(?:\x60)?\s*\z/i', $sql, $matches ) ) {
				$name = strtolower( $matches[1] );
				if ( 1 === preg_match( '/\Afree_library_command_guard_[a-f0-9]{32}\z/', $name ) ) {
					$active_observation['savepoint_names'][] = $name;
				} else {
					++$active_observation['non_contract_savepoint'];
				}
			} else {
				++$active_observation['non_contract_savepoint'];
			}
		} elseif ( 1 === preg_match( '/\ARELEASE\s+SAVEPOINT\b/i', $sql ) ) {
			++$active_observation['transaction']['release_savepoint'];
			if ( 1 === preg_match( '/\ARELEASE\s+SAVEPOINT\s+(?:\x60)?([A-Za-z0-9_]+)(?:\x60)?\s*\z/i', $sql, $matches ) ) {
				$name = strtolower( $matches[1] );
				if ( 1 === preg_match( '/\Afree_library_command_guard_[a-f0-9]{32}\z/', $name ) ) {
					$active_observation['release_savepoint_names'][] = $name;
				} else {
					++$active_observation['non_contract_savepoint'];
				}
			} else {
				++$active_observation['non_contract_savepoint'];
			}
		} elseif ( 1 === preg_match( '/\ASET\b/i', $sql ) ) {
			++$active_observation['transaction']['set'];
		} elseif ( 1 === preg_match( '/\A(?:LOCK|UNLOCK)\s+TABLES\b/i', $sql ) ) {
			++$active_observation['transaction']['other'];
		}

		$has_fixed_lock = str_contains( $sql, "'" . $lock_key . "'" );
		if ( 1 === preg_match( '/\bGET_LOCK\s*\(/i', $sql ) ) {
			++$active_observation['locks']['get'];
			$active_observation['locks']['key_match'] = $active_observation['locks']['key_match'] && $has_fixed_lock;
		}
		if ( 1 === preg_match( '/\bRELEASE_LOCK\s*\(/i', $sql ) ) {
			++$active_observation['locks']['release'];
			$active_observation['locks']['key_match'] = $active_observation['locks']['key_match'] && $has_fixed_lock;
		}
		if ( 1 === preg_match( '/\bIS_USED_LOCK\s*\(/i', $sql ) ) {
			++$active_observation['locks']['is_used'];
			$active_observation['locks']['key_match'] = $active_observation['locks']['key_match'] && $has_fixed_lock;
		}
		if (
			1 === preg_match( '/\b(?:IS_FREE_LOCK|RELEASE_ALL_LOCKS|GET_LOCKS)\s*\(/i', $sql )
		) {
			++$active_observation['locks']['other'];
		}

		return $query;
	};
	$fault_filter         = static function ( $query ) use ( &$fault_armed, &$fault_hits, $database, $table ) {
		if ( ! $fault_armed || ! is_string( $query ) ) {
			return $query;
		}
		$flat_sql       = str_replace( chr( 96 ), '', trim( $query ) );
		$enabled_update = 1 === preg_match(
			'/\AUPDATE\s+' . preg_quote( $table, '/' ) . '\s+SET\b[\s\S]*\bWHERE\s+option_name\s*=\s*\'free_library_quick_filters_enabled\'\s*\z/i',
			$flat_sql
		);
		if ( ! $enabled_update ) {
			return $query;
		}
		$fault_armed = false;
		++$fault_hits;
		$invalid = $database->prepare(
			'SELECT filecmd_quick_filter_invalid_column FROM %i LIMIT 1',
			$table
		);
		return is_string( $invalid ) ? $invalid : $query;
	};
	$http_filter          = static function ( $preempt, $args, $url ) use ( &$http_calls ) {
		unset( $preempt, $args, $url );
		++$http_calls;
		return new WP_Error( 'filecmd_quick_filter_http_blocked', 'External HTTP is blocked in this native fixture.' );
	};
	$cache_fault          = static function ( $value, $old_value, $option ) use ( &$cache_fault_hits ) {
		if ( 'free_library_public_cache_version' === $option ) {
			++$cache_fault_hits;
			return $old_value;
		}
		return $value;
	};
	$filters_name         = 'free_library_quick_filters';
	$filters_original     = array(
		array(
			'label'  => 'Native quick filter',
			'icon'   => 'dashicons-filter',
			'params' => array(),
		),
	);
	$filters_changed      = array(
		array(
			'label'  => 'Changed native filter',
			'icon'   => 'dashicons-book',
			'params' => array(
				'future_parameter' => 'preserve this string',
				'19'               => 'numeric map value',
			),
		),
		array(
			'label'  => 'Numeric map',
			'icon'   => 'dashicons-admin-generic',
			'params' => array( 19 => 'numeric only value' ),
		),
	);
	$filters_fault_before = array(
		array(
			'label'  => 'Healthy before partial fault',
			'icon'   => 'dashicons-filter',
			'params' => array( 'existing_unknown' => 'retained value' ),
		),
	);
	$filters_fault_after  = array(
		array(
			'label'  => 'First option effect retained',
			'icon'   => 'dashicons-book',
			'params' => array( 'fault_case' => 'first option written' ),
		),
	);
	$filters_cache_before = array(
		array(
			'label'  => 'Healthy before cache fault',
			'icon'   => 'dashicons-filter',
			'params' => array( 'cache_case' => 'before' ),
		),
	);
	$filters_cache_after  = array(
		array(
			'label'  => 'Committed before cache fault',
			'icon'   => 'dashicons-book',
			'params' => array( 'cache_case' => 'committed' ),
		),
	);
	$editor_login         = 'filecmd_qf_editor_' . bin2hex( random_bytes( 6 ) );
	$result               = array();

	try {
		add_filter( 'query', $query_observer, PHP_INT_MIN, 1 );
		add_filter( 'pre_http_request', $http_filter, PHP_INT_MIN, 3 );
		filecmd_quick_filter_remove_initial_pair( $database, $table );

		$editor = wp_insert_user(
			array(
				'user_login'   => $editor_login,
				'user_pass'    => wp_generate_password( 32, true, true ),
				'user_email'   => $editor_login . '@example.invalid',
				'display_name' => 'Quick Filter Fixture Editor',
				'role'         => 'editor',
			)
		);
		filecmd_assert( is_int( $editor ) && 0 < $editor, 'Synthetic quick-filter editor could not be created.' );
		$editor_id = $editor;
		filecmd_assert(
			user_can( $editor_id, 'edit_others_posts' )
			&& ! user_can( $editor_id, 'manage_options' ),
			'Synthetic quick-filter principal was not an approved non-admin editor.'
		);

		$active_observation = filecmd_quick_filter_observation( 'wordpress_route_option_user_init' );
		$server             = rest_get_server();
		filecmd_assert( $server instanceof WP_REST_Server, 'WordPress REST server did not initialize.' );
		$routes = $server->get_routes();
		filecmd_assert(
			isset( $routes['/free-library/v1/quick-filters'] )
			&& isset( $routes['/free-library/v1/items/settings/quick-filters'] ),
			'Quick-filter public route or finite legacy alias was not registered.'
		);
		filecmd_assert( is_array( wp_load_alloptions() ), 'WordPress option cache did not initialize.' );
		filecmd_assert( wp_get_current_user() instanceof WP_User, 'WordPress current-user state did not initialize.' );
		$user_actors = array_unique(
			array(
				$users['admin'],
				$users['owner'],
				$users['generic'],
				$editor_id,
			)
		);
		foreach ( $user_actors as $user_actor ) {
			wp_set_current_user( $user_actor );
			filecmd_assert( wp_get_current_user() instanceof WP_User, 'WordPress current-user state did not initialize for a fixture actor.' );
		}
		wp_set_current_user( $original_actor );
		$init_metrics       = $active_observation;
		$active_observation = null;
		filecmd_quick_filter_assert_no_effects( $init_metrics );

		$healthy = filecmd_quick_filter_rest_request(
			'GET',
			'/free-library/v1/quick-filters',
			null,
			0,
			'healthy_default_get',
			$active_observation,
			$http_calls
		);
		filecmd_quick_filter_assert_no_effects( $healthy['metrics'] );
		filecmd_assert( 200 === $healthy['status'], 'Healthy default quick-filter GET failed.' );
		$initial_state = filecmd_quick_filter_assert_state( $healthy['data'], true, 0 );
		filecmd_quick_filter_assert_public_output( $healthy['data'], $table );
		$initial_cells = filecmd_quick_filter_native_snapshot( $database, $table );
		filecmd_assert(
			! $initial_cells['free_library_quick_filters']['exists']
			&& ! $initial_cells['free_library_quick_filters_enabled']['exists'],
			'Healthy default GET created a quick-filter option.'
		);

		$alias = filecmd_quick_filter_rest_request(
			'GET',
			'/free-library/v1/items/settings/quick-filters',
			null,
			0,
			'legacy_read_alias',
			$active_observation,
			$http_calls
		);
		filecmd_quick_filter_assert_no_effects( $alias['metrics'] );
		filecmd_assert( 200 === $alias['status'] && $alias['data'] === $healthy['data'], 'Legacy quick-filter GET did not exactly alias the public state.' );
		filecmd_quick_filter_assert_public_output( $alias['data'], $table );

		$invalid_input   = array(
			'filters'           => array(
				array(
					'label'  => 'Invalid parameter type',
					'icon'   => 'dashicons-filter',
					'params' => (object) array( 'future_parameter' => 7 ),
				),
			),
			'enabled'           => true,
			'expected_revision' => $initial_state['revision'],
			'expected_user_id'  => $editor_id,
		);
		$malformed_input = filecmd_quick_filter_rest_request(
			'POST',
			'/free-library/v1/quick-filters',
			$invalid_input,
			$editor_id,
			'malformed_input',
			$active_observation,
			$http_calls
		);
		filecmd_quick_filter_assert_error( $malformed_input, 400, 'quick_filters_invalid' );
		filecmd_quick_filter_assert_no_effects( $malformed_input['metrics'] );
		$after_invalid_input = filecmd_quick_filter_native_snapshot( $database, $table );
		filecmd_quick_filter_assert_unchanged( $initial_cells, $after_invalid_input, $owned_names );

		$first_body = array(
			'filters'           => array(
				array(
					'label'  => 'Native quick filter',
					'icon'   => 'dashicons-filter',
					'params' => (object) array(),
				),
			),
			'enabled'           => false,
			'expected_revision' => $initial_state['revision'],
			'expected_user_id'  => $editor_id,
		);
		$first_save = filecmd_quick_filter_rest_request(
			'POST',
			'/free-library/v1/quick-filters',
			$first_body,
			$editor_id,
			'approved_editor_save',
			$active_observation,
			$http_calls
		);
		filecmd_assert( 200 === $first_save['status'] && '' === $first_save['code'], 'Approved editor quick-filter save failed.' );
		filecmd_quick_filter_assert_lock_protocol( $first_save['metrics'], true, true, true, true );
		filecmd_assert(
			is_array( $first_save['data'] )
			&& 'Quick filters updated.' === ( $first_save['data']['message'] ?? null ),
			'Quick-filter save omitted the established success message.'
		);
		$first_state = $first_save['data'];
		filecmd_assert(
			array( 'message', 'schema_version', 'revision', 'enabled', 'filters' ) === array_keys( $first_state ),
			'Quick-filter save returned an unexpected response envelope.'
		);
		$first_public_state = array(
			'schema_version' => $first_state['schema_version'] ?? null,
			'revision'       => $first_state['revision'] ?? null,
			'enabled'        => $first_state['enabled'] ?? null,
			'filters'        => $first_state['filters'] ?? null,
		);
		$first_public_state = filecmd_quick_filter_assert_state( $first_public_state, false, 1 );
		filecmd_assert(
			$first_public_state['filters'][0]['params'] instanceof stdClass
			&& '{}' === wp_json_encode( $first_public_state['filters'][0]['params'] )
			&& $initial_state['revision'] !== $first_public_state['revision'],
			'Quick-filter save did not preserve empty params as a JSON object or advance revision.'
		);
		$after_first_save = filecmd_quick_filter_native_snapshot( $database, $table );
		filecmd_quick_filter_assert_pair( $after_first_save, $filters_original, '' );
		filecmd_assert(
			null !== $after_first_save['free_library_quick_filters']['autoload']
			&& null !== $after_first_save['free_library_quick_filters_enabled']['autoload'],
			'Quick-filter option creation omitted native autoload cells.'
		);
		filecmd_quick_filter_clear_option_caches(
			array( 'free_library_quick_filters', 'free_library_quick_filters_enabled' )
		);
		$fresh_get = filecmd_quick_filter_rest_request(
			'GET',
			'/free-library/v1/quick-filters',
			null,
			0,
			'fresh_false_get',
			$active_observation,
			$http_calls
		);
		filecmd_quick_filter_assert_no_effects( $fresh_get['metrics'] );
		$fresh_state = filecmd_quick_filter_assert_state( $fresh_get['data'], false, 1 );
		filecmd_assert(
			wp_json_encode( $fresh_state ) === wp_json_encode( $first_public_state ),
			'Fresh quick-filter GET did not read back the native false option.'
		);

		$repeat_body                      = $first_body;
		$repeat_body['expected_revision'] = $fresh_state['revision'];
		$repeat_save                      = filecmd_quick_filter_rest_request(
			'POST',
			'/free-library/v1/quick-filters',
			$repeat_body,
			$editor_id,
			'identical_save',
			$active_observation,
			$http_calls
		);
		filecmd_assert( 200 === $repeat_save['status'], 'Identical quick-filter save was not acknowledged.' );
		filecmd_quick_filter_assert_lock_protocol( $repeat_save['metrics'], true, true, true, true );
		$repeat_state = $repeat_save['data'];
		unset( $repeat_state['message'] );
		filecmd_assert(
			wp_json_encode( $repeat_state ) === wp_json_encode( $fresh_state ),
			'Identical quick-filter save changed the exact target state.'
		);
		$after_repeat = filecmd_quick_filter_native_snapshot( $database, $table );
		filecmd_quick_filter_assert_unchanged(
			$after_first_save,
			$after_repeat,
			array( 'free_library_quick_filters', 'free_library_quick_filters_enabled' )
		);

		$stale_body                      = $repeat_body;
		$stale_body['expected_revision'] = $initial_state['revision'];
		$before_stale                    = filecmd_quick_filter_native_snapshot( $database, $table );
		$stale                           = filecmd_quick_filter_rest_request(
			'POST',
			'/free-library/v1/quick-filters',
			$stale_body,
			$editor_id,
			'stale_revision',
			$active_observation,
			$http_calls
		);
		filecmd_quick_filter_assert_error( $stale, 409, 'quick_filters_conflict' );
		filecmd_quick_filter_assert_lock_protocol( $stale['metrics'], true, true, true );
		$after_stale = filecmd_quick_filter_native_snapshot( $database, $table );
		filecmd_quick_filter_assert_unchanged( $before_stale, $after_stale, $owned_names );

		$principal_body                     = $repeat_body;
		$principal_body['expected_user_id'] = $users['owner'];
		$before_principal                   = filecmd_quick_filter_native_snapshot( $database, $table );
		$principal                          = filecmd_quick_filter_rest_request(
			'POST',
			'/free-library/v1/quick-filters',
			$principal_body,
			$editor_id,
			'principal_changed',
			$active_observation,
			$http_calls
		);
		filecmd_quick_filter_assert_error( $principal, 403, 'quick_filters_principal_changed' );
		filecmd_quick_filter_assert_no_effects( $principal['metrics'] );
		$after_principal = filecmd_quick_filter_native_snapshot( $database, $table );
		filecmd_quick_filter_assert_unchanged( $before_principal, $after_principal, $owned_names );

		$subscriber_body = $repeat_body;
		unset( $subscriber_body['expected_user_id'] );
		$before_subscriber = filecmd_quick_filter_native_snapshot( $database, $table );
		$subscriber        = filecmd_quick_filter_rest_request(
			'POST',
			'/free-library/v1/quick-filters',
			$subscriber_body,
			$users['owner'],
			'subscriber_write',
			$active_observation,
			$http_calls
		);
		filecmd_quick_filter_assert_error( $subscriber, 403, 'quick_filters_forbidden' );
		filecmd_quick_filter_assert_no_effects( $subscriber['metrics'] );
		$after_subscriber = filecmd_quick_filter_native_snapshot( $database, $table );
		filecmd_quick_filter_assert_unchanged( $before_subscriber, $after_subscriber, $owned_names );

		$before_anonymous = filecmd_quick_filter_native_snapshot( $database, $table );
		$anonymous        = filecmd_quick_filter_rest_request(
			'POST',
			'/free-library/v1/quick-filters',
			$subscriber_body,
			0,
			'anonymous_write',
			$active_observation,
			$http_calls
		);
		filecmd_quick_filter_assert_error( $anonymous, 403, 'quick_filters_forbidden' );
		filecmd_quick_filter_assert_no_effects( $anonymous['metrics'] );
		$after_anonymous = filecmd_quick_filter_native_snapshot( $database, $table );
		filecmd_quick_filter_assert_unchanged( $before_anonymous, $after_anonymous, $owned_names );

		$legacy_writer = filecmd_quick_filter_rest_request(
			'POST',
			'/free-library/v1/items/settings/quick-filters',
			$repeat_body,
			$users['admin'],
			'legacy_admin_write',
			$active_observation,
			$http_calls
		);
		filecmd_quick_filter_assert_error( $legacy_writer, 410, 'quick_filter_legacy_write_retired' );
		filecmd_quick_filter_assert_no_effects( $legacy_writer['metrics'] );
		$legacy_subscriber = filecmd_quick_filter_rest_request(
			'POST',
			'/free-library/v1/items/settings/quick-filters',
			$repeat_body,
			$users['owner'],
			'legacy_subscriber_write',
			$active_observation,
			$http_calls
		);
		filecmd_quick_filter_assert_error( $legacy_subscriber, 403 );
		filecmd_quick_filter_assert_no_effects( $legacy_subscriber['metrics'] );
		$after_legacy = filecmd_quick_filter_native_snapshot( $database, $table );
		filecmd_quick_filter_assert_unchanged( $before_anonymous, $after_legacy, $owned_names );

		$changed_body = array(
			'filters'           => array(
				array(
					'label'  => 'Changed native filter',
					'icon'   => 'dashicons-book',
					'params' => (object) array(
						'future_parameter' => 'preserve this string',
						'19'               => 'numeric map value',
					),
				),
				array(
					'label'  => 'Numeric map',
					'icon'   => 'dashicons-admin-generic',
					'params' => (object) array( '19' => 'numeric only value' ),
				),
			),
			'enabled'           => false,
			'expected_revision' => $fresh_state['revision'],
			'expected_user_id'  => $editor_id,
		);
		$changed      = filecmd_quick_filter_rest_request(
			'POST',
			'/free-library/v1/quick-filters',
			$changed_body,
			$editor_id,
			'unknown_and_numeric_params',
			$active_observation,
			$http_calls
		);
		filecmd_assert( 200 === $changed['status'], 'Quick-filter replacement with unknown parameters failed.' );
		filecmd_quick_filter_assert_lock_protocol( $changed['metrics'], true, true, true, true );
		$changed_state = $changed['data'];
		unset( $changed_state['message'] );
		$changed_state  = filecmd_quick_filter_assert_state( $changed_state, false, 2 );
		$named_params   = get_object_vars( $changed_state['filters'][0]['params'] );
		$numeric_params = get_object_vars( $changed_state['filters'][1]['params'] );
		filecmd_assert(
			'preserve this string' === ( $named_params['future_parameter'] ?? null )
			&& 'numeric map value' === ( $named_params[19] ?? null )
			&& 'numeric only value' === ( $numeric_params[19] ?? null )
			&& 1 === preg_match( '/"params":\{"19":"numeric only value"\}/', (string) wp_json_encode( $changed_state['filters'][1] ) )
			&& $fresh_state['revision'] !== $changed_state['revision'],
			'Quick-filter save did not preserve unknown string parameters or a numeric-only JSON object.'
		);
		$changed_cells = filecmd_quick_filter_native_snapshot( $database, $table );
		filecmd_quick_filter_assert_pair( $changed_cells, $filters_changed, '' );

		$malformed_stored = array(
			array(
				'label'  => 'Malformed stored row',
				'icon'   => 'dashicons-filter',
				'params' => array( 'nested' => array( 'not admitted' ) ),
			),
		);
		filecmd_assert( true === update_option( $filters_name, $malformed_stored, false ), 'Fixture could not store malformed quick-filter rows.' );
		filecmd_quick_filter_clear_option_caches(
			array( 'free_library_quick_filters', 'free_library_quick_filters_enabled' )
		);
		$before_malformed_read = filecmd_quick_filter_native_snapshot( $database, $table );
		$malformed_read        = filecmd_quick_filter_rest_request(
			'GET',
			'/free-library/v1/quick-filters',
			null,
			0,
			'malformed_stored_read',
			$active_observation,
			$http_calls
		);
		filecmd_quick_filter_assert_error( $malformed_read, 503, 'quick_filters_unavailable' );
		filecmd_quick_filter_assert_no_effects( $malformed_read['metrics'] );
		$after_malformed_read = filecmd_quick_filter_native_snapshot( $database, $table );
		filecmd_quick_filter_assert_unchanged( $before_malformed_read, $after_malformed_read, $owned_names );
		$malformed_json = wp_json_encode( $malformed_read['data'] );
		filecmd_assert(
			is_string( $malformed_json )
			&& ! str_contains( strtolower( $malformed_json ), 'last_error' )
			&& ! str_contains( strtolower( $malformed_json ), strtolower( $table ) ),
			'Malformed quick-filter read exposed raw database diagnostics.'
		);
		filecmd_quick_filter_assert_public_output( $malformed_read['data'], $table );

		filecmd_quick_filter_seed_healthy( $filters_name, $filters_fault_before, true );
		$healthy_before_fault = filecmd_quick_filter_rest_request(
			'GET',
			'/free-library/v1/quick-filters',
			null,
			0,
			'healthy_before_partial_fault',
			$active_observation,
			$http_calls
		);
		filecmd_quick_filter_assert_no_effects( $healthy_before_fault['metrics'] );
		$healthy_fault_state  = filecmd_quick_filter_assert_state( $healthy_before_fault['data'], true, 1 );
		$before_partial_fault = filecmd_quick_filter_native_snapshot( $database, $table );
		$partial_body         = array(
			'filters'           => array(
				array(
					'label'  => 'First option effect retained',
					'icon'   => 'dashicons-book',
					'params' => (object) array( 'fault_case' => 'first option written' ),
				),
			),
			'enabled'           => false,
			'expected_revision' => $healthy_fault_state['revision'],
			'expected_user_id'  => $editor_id,
		);
		$fault_armed          = true;
		add_filter( 'query', $fault_filter, 10, 1 );
		try {
			$partial = filecmd_quick_filter_rest_request(
				'POST',
				'/free-library/v1/quick-filters',
				$partial_body,
				$editor_id,
				'enabled_native_update_failure',
				$active_observation,
				$http_calls
			);
		} finally {
			remove_filter( 'query', $fault_filter, 10 );
			$fault_armed = false;
		}
		filecmd_quick_filter_assert_error( $partial, 500, 'quick_filters_unconfirmed' );
		filecmd_assert(
			! array_key_exists( 'configuration_written', $partial['error_data'] ),
			'Unconfirmed quick-filter write was mislabeled as fully committed.'
		);
		filecmd_quick_filter_assert_lock_protocol( $partial['metrics'], true, true, true, true );
		filecmd_assert( 1 === $fault_hits, 'Native enabled-option SQL fault did not fire exactly once.' );
		$native_fault_diagnostic = (string) $database->last_error;
		$database->last_error    = '';
		$database->last_result   = array();
		$after_partial_fault     = filecmd_quick_filter_native_snapshot( $database, $table );
		filecmd_assert(
			$after_partial_fault['free_library_quick_filters']['exists']
			&& maybe_serialize( $filters_fault_after ) === $after_partial_fault['free_library_quick_filters']['value']
			&& $after_partial_fault['free_library_quick_filters_enabled'] === $before_partial_fault['free_library_quick_filters_enabled']
			&& $after_partial_fault['free_library_public_cache_version'] === $before_partial_fault['free_library_public_cache_version'],
			'Failed second option effect did not retain only the first write without a public cache bump.'
		);
		$partial_json = wp_json_encode( $partial['data'] );
		filecmd_assert(
			is_string( $partial_json )
			&& ! str_contains( $partial_json, 'filecmd_quick_filter_invalid_column' )
			&& ( '' === $native_fault_diagnostic || ! str_contains( $partial_json, $native_fault_diagnostic ) ),
			'Unconfirmed quick-filter response exposed native SQL diagnostics.'
		);
		filecmd_quick_filter_assert_public_output( $partial['data'], $table );

		filecmd_quick_filter_seed_healthy( $filters_name, $filters_cache_before, true );
		$healthy_before_cache_fault = filecmd_quick_filter_rest_request(
			'GET',
			'/free-library/v1/quick-filters',
			null,
			0,
			'healthy_before_cache_fault',
			$active_observation,
			$http_calls
		);
		filecmd_quick_filter_assert_no_effects( $healthy_before_cache_fault['metrics'] );
		$cache_base_state = filecmd_quick_filter_assert_state( $healthy_before_cache_fault['data'], true, 1 );
		$cache_body       = array(
			'filters'           => array(
				array(
					'label'  => 'Committed before cache fault',
					'icon'   => 'dashicons-book',
					'params' => (object) array( 'cache_case' => 'committed' ),
				),
			),
			'enabled'           => false,
			'expected_revision' => $cache_base_state['revision'],
			'expected_user_id'  => $editor_id,
		);
		add_filter( 'pre_update_option_free_library_public_cache_version', $cache_fault, 10, 3 );
		try {
			$cache_failure = filecmd_quick_filter_rest_request(
				'POST',
				'/free-library/v1/quick-filters',
				$cache_body,
				$editor_id,
				'public_cache_completion_failure',
				$active_observation,
				$http_calls
			);
		} finally {
			remove_filter( 'pre_update_option_free_library_public_cache_version', $cache_fault, 10 );
		}
		filecmd_quick_filter_assert_error( $cache_failure, 500, 'quick_filters_committed_cache_failed' );
		filecmd_assert(
			1 === $cache_fault_hits
			&& 500 === ( $cache_failure['error_data']['status'] ?? null )
			&& true === ( $cache_failure['error_data']['configuration_written'] ?? null )
			&& isset( $cache_failure['error_data']['state'] ),
			'Quick-filter cache failure did not return the exact known-written marker and state.'
		);
		filecmd_quick_filter_assert_lock_protocol( $cache_failure['metrics'], true, true, true, true );
		$cache_failure_state = filecmd_quick_filter_assert_state( $cache_failure['error_data']['state'], false, 1 );
		$after_cache_fault   = filecmd_quick_filter_native_snapshot( $database, $table );
		filecmd_quick_filter_assert_pair( $after_cache_fault, $filters_cache_after, '' );
		$cache_readback = filecmd_quick_filter_rest_request(
			'GET',
			'/free-library/v1/quick-filters',
			null,
			0,
			'cache_failure_state_readback',
			$active_observation,
			$http_calls
		);
		filecmd_quick_filter_assert_no_effects( $cache_readback['metrics'] );
		$cache_readback_state = filecmd_quick_filter_assert_state( $cache_readback['data'], false, 1 );
		filecmd_assert(
			wp_json_encode( $cache_failure_state ) === wp_json_encode( $cache_readback_state )
			&& $cache_failure_state['revision'] !== $cache_base_state['revision'],
			'Known-written quick-filter cache failure state did not match physical readback.'
		);
		$cache_failure_json = wp_json_encode( $cache_failure['data'] );
		filecmd_assert(
			is_string( $cache_failure_json )
			&& ! str_contains( strtolower( $cache_failure_json ), 'last_error' )
			&& ! str_contains( strtolower( $cache_failure_json ), strtolower( $table ) )
			&& ! str_contains( strtolower( $cache_failure_json ), strtolower( (string) DB_NAME ) ),
			'Known-written quick-filter cache failure exposed raw diagnostics.'
		);
		filecmd_quick_filter_assert_public_output( $cache_failure['data'], $table );

		$busy_base     = filecmd_quick_filter_rest_request(
			'GET',
			'/free-library/v1/quick-filters',
			null,
			0,
			'healthy_before_busy',
			$active_observation,
			$http_calls
		);
		$busy_state    = filecmd_quick_filter_assert_state( $busy_base['data'], false, 1 );
		$peer_database = new wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
		$peer_database->set_prefix( $prefix );
		$peer_connection_id = (string) $peer_database->get_var( 'SELECT CONNECTION_ID()' );
		filecmd_assert(
			'' !== $peer_connection_id
			&& '' === (string) $peer_database->last_error,
			'Independent quick-filter lock connection did not initialize.'
		);
		$peer_lock_key    = $lock_key;
		$peer_lock_result = $peer_database->get_var(
			$peer_database->prepare( 'SELECT GET_LOCK(%s,0)', $peer_lock_key )
		);
		filecmd_assert(
			'1' === (string) $peer_lock_result
			&& '' === (string) $peer_database->last_error,
			'Independent quick-filter lock connection did not acquire the exact fixed lock.'
		);
		$peer_lock_owned = true;
		$before_busy     = filecmd_quick_filter_native_snapshot( $database, $table );
		$busy_body       = array(
			'filters'           => $cache_body['filters'],
			'enabled'           => false,
			'expected_revision' => $busy_state['revision'],
			'expected_user_id'  => $editor_id,
		);
		$busy            = filecmd_quick_filter_rest_request(
			'POST',
			'/free-library/v1/quick-filters',
			$busy_body,
			$editor_id,
			'peer_lock_busy',
			$active_observation,
			$http_calls
		);
		filecmd_quick_filter_assert_error( $busy, 409, 'quick_filters_busy' );
		filecmd_quick_filter_assert_lock_protocol( $busy['metrics'], false, false, true );
		$after_busy = filecmd_quick_filter_native_snapshot( $database, $table );
		filecmd_quick_filter_assert_unchanged( $before_busy, $after_busy, $owned_names );

		$main_transaction_sql = $database->query( 'START TRANSACTION' );
		filecmd_assert( false !== $main_transaction_sql && '' === (string) $database->last_error, 'Fixture-owned transaction could not start.' );
		$transaction_started = true;
		$sentinel            = 'filecmd_quick_filter_sentinel_' . bin2hex( random_bytes( 8 ) );
		$sentinel_sql        = $database->prepare( 'SAVEPOINT %i', $sentinel );
		filecmd_assert(
			is_string( $sentinel_sql )
			&& false !== $database->query( $sentinel_sql )
			&& '' === (string) $database->last_error,
			'Fixture-owned caller savepoint could not be established.'
		);
		filecmd_assert( true === Free_Library_Transaction_State::is_active( $database ), 'Fixture transaction was not active before refusal case.' );
		$transaction_cells                     = filecmd_quick_filter_native_snapshot( $database, $table );
		$transaction_body                      = $busy_body;
		$transaction_body['expected_revision'] = $busy_state['revision'];
		$transaction                           = filecmd_quick_filter_rest_request(
			'POST',
			'/free-library/v1/quick-filters',
			$transaction_body,
			$editor_id,
			'caller_transaction_refusal',
			$active_observation,
			$http_calls
		);
		filecmd_quick_filter_assert_error( $transaction, 503, 'quick_filters_unavailable' );
		filecmd_quick_filter_assert_lock_protocol( $transaction['metrics'], false, false, false );
		filecmd_assert(
			0 === $transaction['metrics']['locks']['get']
			&& 0 === $transaction['metrics']['locks']['release'],
			'Active caller transaction reached advisory-lock acquisition.'
		);
		$after_transaction = filecmd_quick_filter_native_snapshot( $database, $table );
		filecmd_quick_filter_assert_unchanged( $transaction_cells, $after_transaction, $owned_names );
		filecmd_assert( true === Free_Library_Transaction_State::is_active( $database ), 'Quick-filter command ended or altered the caller transaction.' );
		$prove_sentinel = $database->prepare( 'ROLLBACK TO SAVEPOINT %i', $sentinel );
		filecmd_assert(
			is_string( $prove_sentinel )
			&& false !== $database->query( $prove_sentinel )
			&& '' === (string) $database->last_error,
			'Quick-filter command took over the fixture-owned caller savepoint.'
		);

		$result = array(
			'healthy_get_initialization'        => array(
				'status'               => $healthy['status'],
				'no_dml_ddl_controls'  => true,
				'native_query_count'   => $healthy['metrics']['queries'] + $init_metrics['queries'],
				'state_revision_valid' => 1 === preg_match( '/\A[a-f0-9]{64}\z/', $initial_state['revision'] ),
			),
			'legacy_get_alias'                  => array(
				'status'              => $alias['status'],
				'identical_state'     => true,
				'no_dml_ddl_controls' => true,
			),
			'malformed_input'                   => array(
				'status'              => $malformed_input['status'],
				'no_effects'          => true,
				'native_dml_attempts' => $malformed_input['metrics']['dml'],
			),
			'approved_editor_save'              => array(
				'status'                      => $first_save['status'],
				'physical_pair_created'       => true,
				'enabled_false_raw_empty'     => '' === $after_first_save['free_library_quick_filters_enabled']['value'],
				'empty_params_is_json_object' => '{}' === wp_json_encode( $first_public_state['filters'][0]['params'] ),
				'fresh_get_enabled_false'     => false === $fresh_state['enabled'],
				'native_dml_attempts'         => $first_save['metrics']['dml'],
				'shared_probe_count'          => $first_save['metrics']['transaction']['savepoint'],
				'shared_probe_release_count'  => $first_save['metrics']['transaction']['release_savepoint'],
			),
			'identical_save'                    => array(
				'status'                     => $repeat_save['status'],
				'pair_bytes_unchanged'       => true,
				'public_cache_cell_present'  => $after_repeat['free_library_public_cache_version']['exists'],
				'shared_probe_count'         => $repeat_save['metrics']['transaction']['savepoint'],
				'shared_probe_release_count' => $repeat_save['metrics']['transaction']['release_savepoint'],
			),
			'stale_revision'                    => array(
				'status'                      => $stale['status'],
				'only_shared_probe_controls'  => true,
				'shared_probe_count'          => $stale['metrics']['transaction']['savepoint'],
				'shared_probe_release_count'  => $stale['metrics']['transaction']['release_savepoint'],
				'fixed_lock_acquire_count'    => $stale['metrics']['locks']['get'],
				'no_option_or_cache_mutation' => true,
			),
			'principal_and_permission_refusals' => array(
				'principal_status'         => $principal['status'],
				'subscriber_status'        => $subscriber['status'],
				'anonymous_status'         => $anonymous['status'],
				'legacy_admin_status'      => $legacy_writer['status'],
				'legacy_subscriber_status' => $legacy_subscriber['status'],
				'no_effects'               => true,
			),
			'unknown_parameter_preservation'    => array(
				'status'                        => $changed['status'],
				'named_unknown_string_kept'     => true,
				'numeric_only_params_is_object' => true,
				'revision_advanced'             => true,
				'native_dml_attempts'           => $changed['metrics']['dml'],
			),
			'malformed_stored_read'             => array(
				'status'                        => $malformed_read['status'],
				'preimage_preserved'            => true,
				'no_dml_ddl_or_transaction_sql' => true,
				'native_query_count'            => $malformed_read['metrics']['queries'],
			),
			'partial_native_write_failure'      => array(
				'status'                       => $partial['status'],
				'fault_fired_once'             => 1 === $fault_hits,
				'first_option_effect_retained' => true,
				'enabled_unchanged'            => true,
				'public_cache_unchanged'       => true,
				'configuration_marker_absent'  => ! array_key_exists( 'configuration_written', $partial['error_data'] ),
				'native_dml_attempts'          => $partial['metrics']['dml'],
				'shared_probe_count'           => $partial['metrics']['transaction']['savepoint'],
			),
			'cache_completion_failure'          => array(
				'status'                  => $cache_failure['status'],
				'fault_fired_once'        => 1 === $cache_fault_hits,
				'configuration_written'   => true,
				'complete_state_returned' => true,
				'raw_diagnostics_absent'  => true,
				'native_dml_attempts'     => $cache_failure['metrics']['dml'],
				'shared_probe_count'      => $cache_failure['metrics']['transaction']['savepoint'],
			),
			'peer_lock_busy'                    => array(
				'status'                      => $busy['status'],
				'peer_owned_exact_lock'       => $peer_lock_owned,
				'no_main_lock_acquire'        => 0 === $busy['metrics']['locks']['get'],
				'no_option_or_cache_mutation' => true,
				'shared_probe_count'          => $busy['metrics']['transaction']['savepoint'],
				'shared_probe_release_count'  => $busy['metrics']['transaction']['release_savepoint'],
			),
			'caller_transaction_refusal'        => array(
				'status'                      => $transaction['status'],
				'transaction_remained_active' => true,
				'fixture_savepoint_remained'  => true,
				'no_advisory_lock_acquire'    => 0 === $transaction['metrics']['locks']['get'],
				'shared_probe_count'          => $transaction['metrics']['transaction']['savepoint'],
				'shared_probe_release_count'  => $transaction['metrics']['transaction']['release_savepoint'],
			),
			'external_effects'                  => array(
				'blocked_http_attempts'       => $http_calls,
				'mail_count_delta'            => (int) ( $GLOBALS['filecmd_mail_calls'] ?? 0 ) - $mail_before,
				'actor_preserved_per_request' => true,
			),
		);
	} finally {
		$active_observation = null;
		$fault_armed        = false;
		remove_filter( 'query', $query_observer, PHP_INT_MIN );
		remove_filter( 'query', $fault_filter, 10 );
		remove_filter( 'pre_update_option_free_library_public_cache_version', $cache_fault, 10 );
		$database->last_error  = '';
		$database->last_result = array();

		if ( ( $GLOBALS['wpdb'] ?? null ) !== $database ) {
			$cleanup_errors[] = 'original_database_owner';
		}

		if ( $peer_database instanceof wpdb ) {
			try {
				$owner = $peer_database->get_var(
					$peer_database->prepare( 'SELECT IS_USED_LOCK(%s)', $peer_lock_key )
				);
				if ( $peer_lock_owned && (string) $owner === $peer_connection_id ) {
					$released = $peer_database->get_var(
						$peer_database->prepare( 'SELECT RELEASE_LOCK(%s)', $peer_lock_key )
					);
					filecmd_assert( '1' === (string) $released && '' === (string) $peer_database->last_error, 'Fixture-owned peer lock could not be released.' );
				}
				$peer_database->close();
			} catch ( Throwable $error ) {
				$cleanup_errors[] = 'peer_lock';
			}
		}

		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore only this disposable fixture's captured database before owned cleanup or final proof.
		$GLOBALS['wpdb'] = $database;
		wp_set_current_user( $original_actor );
		if ( $had_current_user ) {
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore only the captured principal object; no live or foreign user state is adopted.
			$GLOBALS['current_user'] = $original_current_user;
		} else {
			unset( $GLOBALS['current_user'] );
		}
		if ( $transaction_started ) {
			try {
				$database->last_error = '';
				$rolled_back          = $database->query( 'ROLLBACK' );
				filecmd_assert( false !== $rolled_back && '' === (string) $database->last_error, 'Fixture-owned transaction did not roll back.' );
				filecmd_assert( false === Free_Library_Transaction_State::is_active( $database ), 'Fixture-owned transaction remained active after rollback.' );
			} catch ( Throwable $error ) {
				$cleanup_errors[] = 'transaction';
			}
		}
		try {
			filecmd_quick_filter_restore_options( $database, $table, $preimage );
		} catch ( Throwable $error ) {
			$cleanup_errors[] = 'options';
		}
		if ( 0 < $editor_id ) {
			try {
				if ( ! function_exists( 'wp_delete_user' ) ) {
					require_once ABSPATH . 'wp-admin/includes/user.php';
				}
				filecmd_assert( true === wp_delete_user( $editor_id, 0 ), 'Synthetic quick-filter editor could not be removed.' );
			} catch ( Throwable $error ) {
				$cleanup_errors[] = 'editor';
			}
		}
		remove_filter( 'pre_http_request', $http_filter, PHP_INT_MIN );
		$suppression_before_restore = $database->suppress_errors( $suppression );
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore only this disposable fixture's captured database before owned cleanup or final proof.
		$GLOBALS['wpdb'] = $database;
		wp_set_current_user( $original_actor );
		if ( $had_current_user ) {
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore only the captured principal object; no live or foreign user state is adopted.
			$GLOBALS['current_user'] = $original_current_user;
		} else {
			unset( $GLOBALS['current_user'] );
		}
		filecmd_assert( empty( $cleanup_errors ), 'Quick-filter native fixture cleanup could not be fully confirmed.' );
		$restored_properties = get_object_vars( $database );
		filecmd_assert(
			$suppression_before_restore === $suppression
			&& ( $restored_properties['show_errors'] ?? null ) === $show_errors
			&& ( $restored_properties['suppress_errors'] ?? null ) === $suppression,
			'Quick-filter fixture changed database error display or suppression state.'
		);
		filecmd_assert( $GLOBALS['wpdb'] === $database, 'Quick-filter fixture did not restore the original global database.' );
		filecmd_assert( get_current_user_id() === $original_actor, 'Quick-filter fixture did not restore the original actor.' );
		filecmd_assert(
			(int) ( $GLOBALS['filecmd_mail_calls'] ?? 0 ) === $mail_before,
			'Quick-filter fixture changed the harness mail count.'
		);
		filecmd_assert( 0 === $http_calls, 'Quick-filter fixture attempted external HTTP.' );
	}

	return $result;
}

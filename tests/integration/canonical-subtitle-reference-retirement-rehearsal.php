<?php
/**
 * Native subtitle retirement rehearsal against the real Library and host tables.
 *
 * @package FreeLibraryTests
 */

declare( strict_types=1 );

/**
 * Prove canonical subtitle retirement preserves every live or retained LMS reference.
 *
 * The caller owns host bootstrap/readiness. This fixture adds only disposable
 * rows and uses the real Library service and loaded host authoring gateway.
 *
 * @param array $users Disposable WordPress principals from the common bootstrap.
 * @param array $network_tables Qualified Library and host table map.
 * @return array Bounded native measurements without row identities or payloads.
 */
function editorial_rehearsal_network_subtitle_retirement( array $users, array $network_tables ): array {
	global $wpdb;
	$original                 = $wpdb;
	$previous_user            = get_current_user_id();
	$original_suppression     = $original->suppress_errors;
	$original_last_error      = $original->last_error;
	$observer                 = editorial_rehearsal_prepare_child_db();
	$observer_suppression     = $observer->suppress_errors;
	$observer_last_error      = $observer->last_error;
	$http_attempts            = 0;
	$block_http               = static function () use ( &$http_attempts ) {
		++$http_attempts;
		return new WP_Error( 'fixture_http_prohibited', 'Fixture HTTP prohibited.' );
	};
	$tables                   = $network_tables;
	$items_table              = $tables['items'] ?? '';
	$versions_table           = $tables['item_versions'] ?? '';
	$owned_rows               = array();
	$observing                = false;
	$service_transaction_seen = false;
	$operation_events         = array();
	$operation_indices        = array();
	$operation_mutations      = 0;
	$operation_schema_changes = 0;
	$ownership_controls       = 0;
	$operation_reference_ids  = null;
	$operation_item_reference = false;
	$network_table_names      = array();
	foreach ( $tables as $key => $table ) {
		if ( is_string( $key ) && 0 === strpos( $key, 'network_' ) && is_string( $table ) && '' !== $table ) {
			$network_table_names[] = strtolower( $table );
		}
	}
	$observe_query = static function ( $query ) use (
		&$observing,
		&$service_transaction_seen,
		&$operation_events,
		&$operation_indices,
		&$operation_mutations,
		&$operation_schema_changes,
		&$ownership_controls,
		&$operation_reference_ids,
		&$operation_item_reference,
		$tables,
		$items_table,
		$versions_table,
		$network_table_names
	) {
		if ( ! $observing ) {
			return $query;
		}
		$sql                = (string) $query;
		$lower              = strtolower( $sql );
		$index              = count( $operation_events );
		$operation_events[] = 'query';
		if ( preg_match( '/^\s*(START\s+TRANSACTION|BEGIN)\b/i', $sql ) ) {
			$service_transaction_seen = true;
		}
		if ( preg_match( '/^\s*(START\s+TRANSACTION|BEGIN|COMMIT|ROLLBACK)\b/i', $sql ) ) {
			++$ownership_controls;
		}
		if ( preg_match( '/^\s*(INSERT|UPDATE|DELETE|REPLACE|ALTER|CREATE|DROP|TRUNCATE)\b/i', $sql ) ) {
			++$operation_mutations;
		}
		if ( preg_match( '/^\s*(ALTER|CREATE|DROP|TRUNCATE)\b/i', $sql ) ) {
			++$operation_schema_changes;
		}
		if ( is_string( $items_table ) && '' !== $items_table && false !== strpos( $lower, strtolower( $items_table ) ) && false !== strpos( $lower, 'for update' ) && preg_match( '/^\s*SELECT\s+id\s+FROM\b/i', $sql ) ) {
			$operation_indices['item_lock'] = $index;
		}
		if ( is_string( $versions_table ) && '' !== $versions_table && false !== strpos( $lower, strtolower( $versions_table ) ) && false !== strpos( $lower, 'for update' ) && preg_match( '/WHERE\s+id\s*=\s*[0-9]+\s+AND\s+item_id\s*=/i', $sql ) ) {
			$operation_indices['keeper_lock'] = $index;
		}
		if ( is_string( $versions_table ) && '' !== $versions_table && false !== strpos( $lower, strtolower( $versions_table ) ) && false !== strpos( $lower, 'source_metadata' ) && false !== strpos( $lower, 'order by id asc' ) && false !== strpos( $lower, 'for update' ) ) {
			$operation_indices['candidate_lock'] = $index;
		}
		foreach ( $network_table_names as $table_name ) {
			if ( false !== strpos( $lower, $table_name ) && preg_match( '/^\s*(SELECT|SHOW|DESCRIBE)\b/i', $sql ) ) {
				if ( ! array_key_exists( 'network_read', $operation_indices ) ) {
					$operation_indices['network_read'] = $index;
				}
				break;
			}
		}
		$media_sources_table = strtolower( (string) ( $tables['network_media_sources'] ?? '' ) );
		if ( '' !== $media_sources_table && false !== strpos( $lower, $media_sources_table ) && preg_match( '/WHERE\s+library_version_id\s+IN\s*\(([^)]*)\)/i', $sql, $match ) ) {
			$raw_ids = array_map( 'trim', explode( ',', $match[1] ) );
			if ( array() !== $raw_ids && array_reduce(
				$raw_ids,
				static function ( bool $valid, string $value ): bool {
					return $valid && 1 === preg_match( '/^[0-9]+$/D', $value ); },
				true
			) ) {
				$operation_reference_ids = array_map( 'intval', $raw_ids );
				sort( $operation_reference_ids, SORT_NUMERIC );
			}
		}
		foreach ( array( 'network_courses', 'network_syllabus', 'network_attachments' ) as $item_table_key ) {
			$item_table_name = strtolower( (string) ( $tables[ $item_table_key ] ?? '' ) );
			if ( '' !== $item_table_name && false !== strpos( $lower, $item_table_name ) && false !== strpos( $lower, 'library_item_id' ) ) {
				$operation_item_reference = true;
				break;
			}
		}
		return $query;
	};
	add_filter( 'query', $observe_query );
	add_filter( 'pre_http_request', $block_http, PHP_INT_MAX );
	$sort_rows          = static function ( array $rows ): array {
		usort(
			$rows,
			static function ( array $left, array $right ): int {
				return strcmp( (string) wp_json_encode( $left ), (string) wp_json_encode( $right ) );
			}
		);
		return $rows;
	};
	$read_census        = static function () use ( &$tables, $observer, $sort_rows ): array {
		$census = array();
		foreach ( $tables as $key => $table ) {
			$rows = $observer->get_results( $observer->prepare( 'SELECT * FROM %i LIMIT 1025', $table ), ARRAY_A );
			editorial_rehearsal_assert( is_array( $rows ) && '' === $observer->last_error && count( $rows ) <= 1024, 'subtitle_retirement:census_unavailable_or_out_of_bounds' );
			$census[ $key ] = $sort_rows( $rows );
		}
		return $census;
	};
	$include_owned_rows = static function ( array $expected, array $observed, array $owned_ids ) use ( $sort_rows ): array {
		foreach ( $owned_ids as $key => $ids ) {
			foreach ( $ids as $id ) {
				$found = array();
				foreach ( $observed[ $key ] as $row ) {
					if ( (int) ( $row['id'] ?? 0 ) === (int) $id ) {
						$found[] = $row;
					}
				}
				editorial_rehearsal_assert( 1 === count( $found ), 'subtitle_retirement:owned_row_not_uniquely_observed' );
				foreach ( $expected[ $key ] as $existing ) {
					editorial_rehearsal_assert( (int) ( $existing['id'] ?? 0 ) !== (int) $id, 'subtitle_retirement:owned_identity_was_not_new' );
				}
				$expected[ $key ][] = $found[0];
			}
			$expected[ $key ] = $sort_rows( $expected[ $key ] );
		}
		return $expected;
	};
	$assert_idle        = static function ( string $label ) use ( $original, $observer, $original_suppression, $observer_suppression ): void {
		editorial_rehearsal_assert( $GLOBALS['wpdb'] === $original, $label . ':database_global_changed' );
		editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $original ) && false === Free_Library_Transaction_State::is_active( $observer ), $label . ':transaction_not_idle' );
		editorial_rehearsal_assert( $original_suppression === $original->suppress_errors && $observer_suppression === $observer->suppress_errors, $label . ':error_suppression_changed' );
		editorial_rehearsal_assert( '1' === (string) $original->get_var( 'SELECT @@autocommit' ) && '1' === (string) $observer->get_var( 'SELECT @@autocommit' ), $label . ':autocommit_not_restored' );
	};
	$insert             = static function ( string $key, array $data, ?wpdb $connection = null ) use ( &$tables, &$owned_rows, $original ): int {
		$database = $connection ?? $original;
		editorial_rehearsal_assert( isset( $tables[ $key ] ) && is_string( $tables[ $key ] ), 'subtitle_retirement:seed_table_missing' );
		editorial_rehearsal_assert( 1 === $database->insert( $tables[ $key ], $data ) && '' === $database->last_error, 'subtitle_retirement:seed_failed' );
		$id = (int) $database->insert_id;
		editorial_rehearsal_assert( $id > 0, 'subtitle_retirement:seed_identity_missing' );
		$owned_rows[ $key ][] = $id;
		return $id;
	};
	$seed_version       = static function (
		int $item_id,
		string $tag,
		string $language = 'en',
		string $timeline = 'original',
		string $readiness = 'ready',
		?string $metadata = null,
		int $is_primary = 1
	) use (
		$insert,
		$users
): int {
		return $insert(
			'item_versions',
			array(
				'item_id'             => $item_id,
				'author_id'           => (int) $users['admin'],
				'file_type'           => 'text/vtt',
				'source_type'         => 'local_file',
				'source_value'        => 'fixture/' . $tag . '.vtt',
				'is_encrypted'        => 0,
				'original_filename'   => $tag . '.vtt',
				'language_code'       => $language,
				'variant_label'       => '',
				'version_role'        => 'subtitle',
				'is_primary'          => $is_primary,
				'timeline_group'      => $timeline,
				'source_version_id'   => null,
				'source_metadata'     => $metadata,
				'readiness_status'    => $readiness,
				'playback_compatible' => 0,
				'provider_managed'    => 0,
				'source_hash'         => hash( 'sha256', $tag ),
				'date_created'        => current_time( 'mysql' ),
			)
		);
	};
	$seed_set            = static function ( string $case_marker, array $candidate_metadata, int $candidate_count ) use ( &$owned_rows, $seed_version, $users ): array {
		$item_id               = editorial_rehearsal_item( 'subtitle-retirement-' . $case_marker, (int) $users['admin'] );
		$owned_rows['items'][] = $item_id;
		$keeper_id             = $seed_version( $item_id, $case_marker . '-keeper' );
		$candidate_ids         = array();
		for ( $index = 0; $index < $candidate_count; ++$index ) {
			$metadata        = $candidate_metadata[ $index ] ?? null;
			$candidate_ids[] = $seed_version( $item_id, $case_marker . '-candidate-' . $index, 'en', 'original', 'ready', $metadata );
		}
		$unready_id     = $seed_version( $item_id, $case_marker . '-unready', 'en', 'original', 'pending', null, 1 );
		$other_track_id = $seed_version( $item_id, $case_marker . '-other-track', 'fr', 'original', 'ready', null, 1 );
		return array(
			'item_id'        => $item_id,
			'keeper_id'      => $keeper_id,
			'candidate_ids'  => $candidate_ids,
			'unready_id'     => $unready_id,
			'other_track_id' => $other_track_id,
		);
	};
	$seed_working_pin    = static function ( int $version_id, ?wpdb $connection = null ) use ( $insert, $users ): array {
		$course_id     = $insert(
			'network_courses',
			array(
				'title'             => 'Subtitle retirement native fixture',
				'instructor_id'     => (int) $users['admin'],
				'library_sync_mode' => 'linked',
				'library_item_id'   => 0,
			),
			$connection
		);
		$attachment_id = $insert(
			'network_attachments',
			array(
				'course_id'         => $course_id,
				'library_sync_mode' => 'linked',
				'library_item_id'   => 0,
				'file_version_id'   => 0,
			),
			$connection
		);
		$track_id      = $insert(
			'network_media_tracks',
			array(
				'course_id'        => $course_id,
				'entity_type'      => 'attachment',
				'entity_id'        => $attachment_id,
				'role'             => 'subtitle',
				'language_code'    => 'en',
				'timeline_group'   => 'original',
				'is_default'       => 1,
				'readiness_status' => 'ready',
			),
			$connection
		);
		$source_id     = $insert(
			'network_media_sources',
			array(
				'track_id'           => $track_id,
				'provider'           => 'library',
				'library_version_id' => $version_id,
				'is_default'         => 1,
				'readiness_status'   => 'ready',
				'provider_managed'   => 0,
			),
			$connection
		);
		return array(
			'course_id'     => $course_id,
			'attachment_id' => $attachment_id,
			'track_id'      => $track_id,
			'source_id'     => $source_id,
		);
	};
	$seed_published_pin  = static function ( string $payload, string $state = 'superseded' ) use ( $insert, $users ): array {
		$course_id   = $insert(
			'network_courses',
			array(
				'title'             => 'Subtitle retirement retained snapshot fixture',
				'instructor_id'     => (int) $users['admin'],
				'library_sync_mode' => 'linked',
				'library_item_id'   => 0,
			)
		);
		$revision_id = $insert(
			'network_course_revisions',
			array(
				'course_id'        => $course_id,
				'content_revision' => 1,
				'revision_state'   => $state,
				'published_at'     => '2026-10-03 12:00:00',
				'payload'          => $payload,
				'checksum'         => hash( 'sha256', $payload ),
			)
		);
		return array(
			'course_id'   => $course_id,
			'revision_id' => $revision_id,
		);
	};
	$run_service         = static function (
		Free_Library_Media_Service $service,
		int $item_id,
		int $keeper_id,
		array $expected_candidate_ids = array()
	) use (
		&$observing,
		&$service_transaction_seen,
		&$operation_events,
		&$operation_indices,
		&$operation_mutations,
		&$operation_schema_changes,
		&$ownership_controls,
		&$operation_reference_ids,
		&$operation_item_reference
	): array {
		$service_transaction_seen = false;
		$operation_events         = array();
		$operation_indices        = array();
		$operation_mutations      = 0;
		$operation_schema_changes = 0;
		$ownership_controls       = 0;
		$operation_reference_ids  = null;
		$operation_item_reference = false;
		$observing                = true;
		try {
			$result = $service->enforce_canonical_subtitle( $item_id, 'en', 'original', $keeper_id );
		} finally {
			$observing = false;
		}
		$network_read = array_key_exists( 'network_read', $operation_indices );
		editorial_rehearsal_assert( 0 === $operation_schema_changes, 'subtitle_retirement:operation_ran_ddl' );
		$expected_ids = array_values( array_unique( array_map( 'intval', $expected_candidate_ids ) ) );
		sort( $expected_ids, SORT_NUMERIC );
		$lock_ordered = $network_read
			&& isset( $operation_indices['item_lock'], $operation_indices['keeper_lock'], $operation_indices['candidate_lock'] )
			&& $operation_indices['item_lock'] < $operation_indices['keeper_lock']
			&& $operation_indices['keeper_lock'] < $operation_indices['candidate_lock']
			&& $operation_indices['candidate_lock'] < $operation_indices['network_read'];
		return array(
			'result'                      => $result,
			'network_read'                => $network_read,
			'lock_before_adapter_read'    => $lock_ordered,
			'ownership_controls'          => $ownership_controls,
			'mutation_queries'            => $operation_mutations,
			'schema_changes'              => $operation_schema_changes,
			'service_transaction_started' => $service_transaction_seen,
			'version_ids_only'            => is_array( $operation_reference_ids ) && ! $operation_item_reference,
			'reference_ids_match'         => is_array( $operation_reference_ids ) && $operation_reference_ids === $expected_ids,
		);
	};
	$assert_error        = static function ( $result, string $code, int $status, string $label ): void {
		$error = editorial_rehearsal_error( $result );
		editorial_rehearsal_assert( $code === $error['error_code'] && $status === $error['status'], $label . ':unexpected_finite_error' );
		if ( is_wp_error( $result ) && in_array( $code, array( 'subtitle_retirement_referenced', 'library_lms_reference_check_failed' ), true ) ) {
			editorial_rehearsal_assert( array( 'status' => $status ) === $result->get_error_data(), $label . ':error_data_not_finite' );
		}
	};
	$expected_quarantine = static function ( array $snapshot, array $version_ids ) use ( $sort_rows ): array {
		$expected = $snapshot;
		$found    = 0;
		foreach ( $expected['item_versions'] as &$row ) {
			if ( in_array( (int) $row['id'], $version_ids, true ) ) {
				editorial_rehearsal_assert( 'ready' === $row['readiness_status'] && 'subtitle' === $row['version_role'] && 'en' === $row['language_code'] && 'original' === $row['timeline_group'], 'subtitle_retirement:expected_competitor_preimage_invalid' );
				$row['readiness_status'] = 'quarantined';
				$row['is_primary']       = '0';
				++$found;
			}
		}
		unset( $row );
		editorial_rehearsal_assert( count( $version_ids ) === $found, 'subtitle_retirement:expected_competitor_missing' );
		$expected['item_versions'] = $sort_rows( $expected['item_versions'] );
		return $expected;
	};
	$run_case            = static function (
		string $label,
		array $candidate_metadata,
		int $candidate_count,
		callable $exercise
	) use (
		&$owned_rows,
		&$service_transaction_seen,
		&$observing,
		&$tables,
		$original,
		$observer,
		$read_census,
		$include_owned_rows,
		$assert_idle,
		$seed_set
	): array {
		$baseline                  = $read_census();
		$owned_rows                = array();
		$fixture_transaction_open  = false;
		$observer_transaction_open = false;
		$service_transaction_seen  = false;
		try {
			$case_marker = strtolower( $label ) . '-' . bin2hex( random_bytes( 6 ) );
			$fixture     = $seed_set( $case_marker, $candidate_metadata, $candidate_count );
			$after_seed  = $read_census();
			editorial_rehearsal_assert( $after_seed === $include_owned_rows( $baseline, $after_seed, $owned_rows ), $label . ':seed_changed_unowned_rows' );
			$find_version = static function ( int $version_id ) use ( $after_seed ): array {
				foreach ( $after_seed['item_versions'] as $row ) {
					if ( (int) $row['id'] === $version_id ) {
						return $row;
					}
				}
				editorial_rehearsal_assert( false, 'subtitle_retirement:seeded_version_missing' );
				return array();
			};
			$keeper       = $find_version( $fixture['keeper_id'] );
			editorial_rehearsal_assert( (string) $fixture['item_id'] === $keeper['item_id'] && 'subtitle' === $keeper['version_role'] && 'ready' === $keeper['readiness_status'] && 'en' === $keeper['language_code'] && 'original' === $keeper['timeline_group'] && null === $keeper['source_metadata'], $label . ':keeper_preimage_invalid' );
			foreach ( $fixture['candidate_ids'] as $index => $candidate_id ) {
				$candidate         = $find_version( $candidate_id );
				$expected_metadata = $candidate_metadata[ $index ] ?? null;
				editorial_rehearsal_assert( (string) $fixture['item_id'] === $candidate['item_id'] && 'subtitle' === $candidate['version_role'] && 'ready' === $candidate['readiness_status'] && 'en' === $candidate['language_code'] && 'original' === $candidate['timeline_group'] && $expected_metadata === $candidate['source_metadata'], $label . ':candidate_preimage_invalid' );
			}
			$unready = $find_version( $fixture['unready_id'] );
			$other   = $find_version( $fixture['other_track_id'] );
			editorial_rehearsal_assert( 'pending' === $unready['readiness_status'] && 'en' === $unready['language_code'] && 'ready' === $other['readiness_status'] && 'fr' === $other['language_code'], $label . ':preserved_row_seed_invalid' );
			$result = $exercise( $fixture, $after_seed, $fixture_transaction_open, $observer_transaction_open );
			return is_array( $result ) ? $result : array( 'completed' => true );
		} finally {
			$observing = false;
			$state     = Free_Library_Transaction_State::is_active( $original );
			if ( ( true === $state || null === $state ) && ( $fixture_transaction_open || $service_transaction_seen ) ) {
				$original->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
			}
			$observer_state = Free_Library_Transaction_State::is_active( $observer );
			if ( ( true === $observer_state || null === $observer_state ) && $observer_transaction_open ) {
				$observer->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
			}
			$cleanup_ok = true;
			foreach ( array_reverse( $owned_rows, true ) as $key => $ids ) {
				foreach ( array_reverse( $ids ) as $id ) {
					$deleted = $original->delete( $tables[ $key ], array( 'id' => $id ) );
					if ( false === $deleted || 1 !== (int) $original->rows_affected ) {
						$cleanup_ok = false;
					}
				}
			}
			$owned_rows = array();
			$assert_idle( 'subtitle_retirement:' . $label );
			editorial_rehearsal_assert( $cleanup_ok && $baseline === $read_census(), $label . ':fixture_cleanup_or_preimage_failed' );
		}
	};
	$case_results        = array();
	$service             = null;
	try {
		$required_tables = array( 'items', 'item_versions', 'network_courses', 'network_attachments', 'network_media_tracks', 'network_media_sources', 'network_course_revisions' );
		editorial_rehearsal_assert( is_object( $original ) && get_class( $original ) === 'wpdb' && get_class( $observer ) === 'wpdb' && $observer !== $original, 'subtitle_retirement:native_connections_required' );
		editorial_rehearsal_assert( is_int( $users['admin'] ?? null ) && $users['admin'] > 0, 'subtitle_retirement:principal_missing' );
		foreach ( $tables as $key => $table ) {
			editorial_rehearsal_assert( is_string( $key ) && is_string( $table ) && '' !== $table, 'subtitle_retirement:table_map_invalid' );
		}
		foreach ( $required_tables as $key ) {
			editorial_rehearsal_assert( isset( $tables[ $key ] ) && is_string( $tables[ $key ] ) && '' !== $tables[ $key ], 'subtitle_retirement:required_table_missing' );
		}
		editorial_rehearsal_assert( class_exists( 'IARF_LMS_Library_Authoring_Gateway', false ) && ! class_exists( 'IARF_LMS_Loader', false ), 'subtitle_retirement:actual_network_gateway_not_loaded' );
		$connection_id = $original->get_var( 'SELECT CONNECTION_ID()' );
		$observer_id   = $observer->get_var( 'SELECT CONNECTION_ID()' );
		editorial_rehearsal_assert( is_numeric( $connection_id ) && is_numeric( $observer_id ) && $connection_id !== $observer_id, 'subtitle_retirement:independent_observer_required' );
		editorial_rehearsal_assert( '' === $original->last_error && '' === $observer->last_error && '1' === (string) $original->get_var( 'SELECT @@autocommit' ) && '1' === (string) $observer->get_var( 'SELECT @@autocommit' ), 'subtitle_retirement:native_session_not_clean' );
		wp_set_current_user( $users['admin'] );
		$assert_idle( 'subtitle_retirement:start' );
		$service = new Free_Library_Media_Service( false );

		$case_results['owned_success']         = $run_case(
			'owned-success',
			array(),
			2,
			static function ( array $fixture, array $before, bool &$fixture_transaction_open, bool &$observer_transaction_open ) use ( $run_service, $service, $expected_quarantine, $read_census, $assert_idle ): array {
				unset( $fixture_transaction_open, $observer_transaction_open );
				$expected  = $expected_quarantine( $before, $fixture['candidate_ids'] );
				$operation = $run_service( $service, $fixture['item_id'], $fixture['keeper_id'], $fixture['candidate_ids'] );
				editorial_rehearsal_assert( 2 === $operation['result'], 'subtitle_retirement:owned_success_count_mismatch' );
				editorial_rehearsal_assert( true === $operation['service_transaction_started'] && true === $operation['network_read'] && true === $operation['lock_before_adapter_read'] && true === $operation['version_ids_only'] && true === $operation['reference_ids_match'], 'subtitle_retirement:owned_success_authority_or_lock_order_missing' );
				$assert_idle( 'subtitle_retirement:owned_success' );
				editorial_rehearsal_assert( $expected === $read_census(), 'subtitle_retirement:owned_success_postimage_mismatch' );
				$repeat = $run_service( $service, $fixture['item_id'], $fixture['keeper_id'], array() );
				editorial_rehearsal_assert( 0 === $repeat['result'] && false === $repeat['network_read'] && 0 === $repeat['mutation_queries'], 'subtitle_retirement:repeat_not_empty_read_only' );
				$assert_idle( 'subtitle_retirement:owned_repeat' );
				editorial_rehearsal_assert( $expected === $read_census(), 'subtitle_retirement:owned_repeat_changed_postimage' );
				return array(
					'retired'      => 2,
					'repeat_empty' => true,
				);
			}
		);
		$case_results['borrowed_success']      = $run_case(
			'borrowed-success',
			array(),
			1,
			static function ( array $fixture, array $before, bool &$fixture_transaction_open, bool &$observer_transaction_open ) use ( $run_service, $service, $expected_quarantine, $read_census, $original, $observer ): array {
				unset( $observer_transaction_open );
				$expected = $expected_quarantine( $before, $fixture['candidate_ids'] );
				editorial_rehearsal_assert( false !== $original->query( 'START TRANSACTION' ) && '' === $original->last_error, 'subtitle_retirement:borrowed_start_failed' );
				$fixture_transaction_open = true;
				$sentinel                 = 'subtitle_fixture_sentinel_' . bin2hex( random_bytes( 6 ) );
				editorial_rehearsal_assert( false !== $original->query( "SAVEPOINT {$sentinel}" ) && '' === $original->last_error, 'subtitle_retirement:borrowed_sentinel_failed' );
				$operation = $run_service( $service, $fixture['item_id'], $fixture['keeper_id'], $fixture['candidate_ids'] );
				editorial_rehearsal_assert( 1 === $operation['result'] && false === $operation['service_transaction_started'] && 0 === $operation['ownership_controls'] && true === $operation['network_read'] && true === $operation['lock_before_adapter_read'] && true === $operation['version_ids_only'] && true === $operation['reference_ids_match'], 'subtitle_retirement:borrowed_success_took_ownership_or_skipped_authority' );
				editorial_rehearsal_assert( true === Free_Library_Transaction_State::is_active( $original ), 'subtitle_retirement:borrowed_transaction_not_preserved' );
				editorial_rehearsal_assert( false !== $original->query( "RELEASE SAVEPOINT {$sentinel}" ) && '' === $original->last_error, 'subtitle_retirement:borrowed_sentinel_not_preserved' );
				editorial_rehearsal_assert( $before === $read_census(), 'subtitle_retirement:borrowed_write_visible_before_commit' );
				editorial_rehearsal_assert( false !== $original->query( 'COMMIT AND NO CHAIN NO RELEASE' ) && '' === $original->last_error, 'subtitle_retirement:borrowed_commit_failed' );
				$fixture_transaction_open = false;
				editorial_rehearsal_assert( $expected === $read_census(), 'subtitle_retirement:borrowed_commit_postimage_mismatch' );
				editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $observer ), 'subtitle_retirement:observer_transaction_changed' );
				return array(
					'retired'               => 1,
					'caller_commit_visible' => true,
				);
			}
		);
		$case_results['working_pin']           = $run_case(
			'working-pin',
			array(),
			1,
			static function ( array $fixture, array $before, bool &$fixture_transaction_open, bool &$observer_transaction_open ) use ( $seed_working_pin, $run_service, $service, $assert_error, $read_census, $include_owned_rows, $assert_idle ): array {
				unset( $fixture_transaction_open, $observer_transaction_open );
				$pin      = $seed_working_pin( $fixture['candidate_ids'][0] );
				$preimage = $read_census();
				$expected = $include_owned_rows(
					$before,
					$preimage,
					array(
						'network_courses'       => array( $pin['course_id'] ),
						'network_attachments'   => array( $pin['attachment_id'] ),
						'network_media_tracks'  => array( $pin['track_id'] ),
						'network_media_sources' => array( $pin['source_id'] ),
					)
				);
				editorial_rehearsal_assert( $expected === $preimage, 'subtitle_retirement:working_pin_seed_changed_unowned_rows' );
				$operation = $run_service( $service, $fixture['item_id'], $fixture['keeper_id'], $fixture['candidate_ids'] );
				$assert_error( $operation['result'], 'subtitle_retirement_referenced', 409, 'subtitle_retirement:working_pin' );
				editorial_rehearsal_assert( true === $operation['network_read'] && true === $operation['lock_before_adapter_read'] && true === $operation['version_ids_only'] && true === $operation['reference_ids_match'] && 0 === $operation['mutation_queries'], 'subtitle_retirement:working_pin_inspection_order_or_write' );
				$assert_idle( 'subtitle_retirement:working_pin' );
				editorial_rehearsal_assert( $preimage === $read_census(), 'subtitle_retirement:working_pin_changed_rows' );
				return array(
					'blocked'                      => true,
					'status'                       => 409,
					'locks_precede_reference_read' => true,
				);
			}
		);
		$case_results['retained_snapshot_pin'] = $run_case(
			'retained-snapshot-pin',
			array(),
			1,
			static function ( array $fixture, array $before, bool &$fixture_transaction_open, bool &$observer_transaction_open ) use ( $seed_published_pin, $run_service, $service, $assert_error, $read_census, $include_owned_rows, $assert_idle ): array {
				unset( $fixture_transaction_open, $observer_transaction_open );
				$encoded = wp_json_encode( array( 'subtitle_version_id' => $fixture['candidate_ids'][0] ) );
				editorial_rehearsal_assert( is_string( $encoded ), 'subtitle_retirement:snapshot_payload_encode_failed' );
				$payload  = $encoded;
				$pin      = $seed_published_pin( $payload, 'superseded' );
				$preimage = $read_census();
				$expected = $include_owned_rows(
					$before,
					$preimage,
					array(
						'network_courses'          => array( $pin['course_id'] ),
						'network_course_revisions' => array( $pin['revision_id'] ),
					)
				);
				editorial_rehearsal_assert( $expected === $preimage, 'subtitle_retirement:snapshot_seed_changed_unowned_rows' );
				$revision_row = $preimage['network_course_revisions'];
				$operation    = $run_service( $service, $fixture['item_id'], $fixture['keeper_id'], $fixture['candidate_ids'] );
				$assert_error( $operation['result'], 'subtitle_retirement_referenced', 409, 'subtitle_retirement:retained_snapshot_pin' );
				editorial_rehearsal_assert( true === $operation['network_read'] && true === $operation['lock_before_adapter_read'] && true === $operation['version_ids_only'] && true === $operation['reference_ids_match'] && 0 === $operation['mutation_queries'], 'subtitle_retirement:retained_snapshot_order_or_write' );
				$assert_idle( 'subtitle_retirement:retained_snapshot_pin' );
				editorial_rehearsal_assert( $preimage === $read_census(), 'subtitle_retirement:retained_snapshot_changed_rows' );
				$matched = array_filter(
					$revision_row,
					static function ( array $row ) use ( $pin, $payload ): bool {
						return (int) $row['id'] === $pin['revision_id'] && 'superseded' === $row['revision_state'] && null !== $row['published_at'] && $payload === $row['payload'];
					}
				);
				editorial_rehearsal_assert( 1 === count( $matched ), 'subtitle_retirement:retained_snapshot_payload_not_exact' );
				return array(
					'blocked'                => true,
					'status'                 => 409,
					'retained_payload_exact' => true,
				);
			}
		);
		$case_results['marker_pins']           = array();
		foreach ( array( 'lms_upload_claim', 'lms_projection', 'lms_source_subtitle_revision', 'lms_resource_copy_claim' ) as $marker ) {
			$marker_metadata = wp_json_encode( array( $marker => array( 'fixture' => true ) ) );
			editorial_rehearsal_assert( is_string( $marker_metadata ), 'subtitle_retirement:marker_metadata_encode_failed' );
			$case_results['marker_pins'][ $marker ] = $run_case(
				'marker-' . $marker,
				array( $marker_metadata ),
				1,
				static function ( array $fixture, array $before, bool &$fixture_transaction_open, bool &$observer_transaction_open ) use ( $run_service, $service, $assert_error, $read_census, $assert_idle ): array {
						unset( $fixture_transaction_open, $observer_transaction_open );
						$operation = $run_service( $service, $fixture['item_id'], $fixture['keeper_id'], $fixture['candidate_ids'] );
						$assert_error( $operation['result'], 'subtitle_retirement_referenced', 409, 'subtitle_retirement:marker_pin' );
						editorial_rehearsal_assert( false === $operation['network_read'] && 0 === $operation['mutation_queries'], 'subtitle_retirement:marker_did_not_short_circuit' );
						$assert_idle( 'subtitle_retirement:marker_pin' );
						editorial_rehearsal_assert( $before === $read_census(), 'subtitle_retirement:marker_changed_rows' );
						return array(
							'blocked'         => true,
							'status'          => 409,
							'adapter_skipped' => true,
						);
				}
			);
		}
		$case_results['malformed_competitor_metadata'] = $run_case(
			'malformed-competitor-metadata',
			array( '{invalid-json' ),
			1,
			static function ( array $fixture, array $before, bool &$fixture_transaction_open, bool &$observer_transaction_open ) use ( $run_service, $service, $assert_error, $read_census, $assert_idle ): array {
					unset( $fixture_transaction_open, $observer_transaction_open );
					$operation = $run_service( $service, $fixture['item_id'], $fixture['keeper_id'], $fixture['candidate_ids'] );
					$assert_error( $operation['result'], 'media_version_save_failed', 500, 'subtitle_retirement:malformed_competitor_metadata' );
					editorial_rehearsal_assert( false === $operation['network_read'] && 0 === $operation['mutation_queries'], 'subtitle_retirement:malformed_metadata_did_not_fail_closed' );
					$assert_idle( 'subtitle_retirement:malformed_competitor_metadata' );
					editorial_rehearsal_assert( $before === $read_census(), 'subtitle_retirement:malformed_metadata_changed_rows' );
					return array(
						'blocked'         => true,
						'status'          => 500,
						'adapter_skipped' => true,
					);
			}
		);
		$case_results['malformed_retained_snapshot']   = $run_case(
			'malformed-retained-snapshot',
			array(),
			1,
			static function ( array $fixture, array $before, bool &$fixture_transaction_open, bool &$observer_transaction_open ) use ( $seed_published_pin, $run_service, $service, $assert_error, $read_census, $include_owned_rows, $assert_idle ): array {
				unset( $fixture_transaction_open, $observer_transaction_open );
				$pin      = $seed_published_pin( '{invalid-json', 'superseded' );
				$preimage = $read_census();
				$expected = $include_owned_rows(
					$before,
					$preimage,
					array(
						'network_courses'          => array( $pin['course_id'] ),
						'network_course_revisions' => array( $pin['revision_id'] ),
					)
				);
				editorial_rehearsal_assert( $expected === $preimage, 'subtitle_retirement:malformed_snapshot_seed_changed_unowned_rows' );
				$operation = $run_service( $service, $fixture['item_id'], $fixture['keeper_id'], $fixture['candidate_ids'] );
				$assert_error( $operation['result'], 'library_lms_reference_check_failed', 503, 'subtitle_retirement:malformed_retained_snapshot' );
				editorial_rehearsal_assert( true === $operation['network_read'] && true === $operation['lock_before_adapter_read'] && true === $operation['version_ids_only'] && true === $operation['reference_ids_match'] && 0 === $operation['mutation_queries'], 'subtitle_retirement:malformed_snapshot_order_or_write' );
				$assert_idle( 'subtitle_retirement:malformed_retained_snapshot' );
				editorial_rehearsal_assert( $preimage === $read_census(), 'subtitle_retirement:malformed_snapshot_changed_rows' );
				return array(
					'blocked'             => true,
					'status'              => 503,
					'gateway_unavailable' => true,
				);
			}
		);
		$case_results['repeatable_read_working_pin']   = $run_case(
			'repeatable-read-working-pin',
			array(),
			1,
			static function ( array $fixture, array $before, bool &$fixture_transaction_open, bool &$observer_transaction_open ) use ( $seed_working_pin, $run_service, $service, $assert_error, $read_census, $include_owned_rows, $original, $observer, $tables ): array {
				$working_source_table = $tables['network_media_sources'];
				$level                = $original->query( 'SET TRANSACTION ISOLATION LEVEL REPEATABLE READ' );
				editorial_rehearsal_assert( false !== $level && '' === $original->last_error, 'subtitle_retirement:repeatable_isolation_setup_failed' );
				editorial_rehearsal_assert( false !== $original->query( 'START TRANSACTION' ) && '' === $original->last_error, 'subtitle_retirement:repeatable_transaction_start_failed' );
				$fixture_transaction_open = true;
				$sentinel                 = 'subtitle_fixture_repeatable_' . bin2hex( random_bytes( 6 ) );
				editorial_rehearsal_assert( false !== $original->query( "SAVEPOINT {$sentinel}" ) && '' === $original->last_error, 'subtitle_retirement:repeatable_sentinel_failed' );
				$stale_count = $original->get_var( $original->prepare( 'SELECT COUNT(*) FROM %i WHERE library_version_id = %d', $working_source_table, $fixture['candidate_ids'][0] ) );
				editorial_rehearsal_assert( '0' === (string) $stale_count && '' === $original->last_error, 'subtitle_retirement:repeatable_absence_not_established' );
				editorial_rehearsal_assert( false !== $observer->query( 'START TRANSACTION' ) && '' === $observer->last_error, 'subtitle_retirement:observer_transaction_start_failed' );
				$observer_transaction_open = true;
				$pin                       = $seed_working_pin( $fixture['candidate_ids'][0], $observer );
				editorial_rehearsal_assert( false !== $observer->query( 'COMMIT AND NO CHAIN NO RELEASE' ) && '' === $observer->last_error, 'subtitle_retirement:observer_pin_commit_failed' );
				$observer_transaction_open = false;
				$committed_pin_image       = $read_census();
				$expected_pin_image        = $include_owned_rows(
					$before,
					$committed_pin_image,
					array(
						'network_courses'       => array( $pin['course_id'] ),
						'network_attachments'   => array( $pin['attachment_id'] ),
						'network_media_tracks'  => array( $pin['track_id'] ),
						'network_media_sources' => array( $pin['source_id'] ),
					)
				);
				editorial_rehearsal_assert( $expected_pin_image === $committed_pin_image, 'subtitle_retirement:observer_pin_seed_changed_unowned_rows' );
				$operation = $run_service( $service, $fixture['item_id'], $fixture['keeper_id'], $fixture['candidate_ids'] );
				$assert_error( $operation['result'], 'subtitle_retirement_referenced', 409, 'subtitle_retirement:repeatable_current_pin' );
				editorial_rehearsal_assert( false === $operation['service_transaction_started'] && 0 === $operation['ownership_controls'] && 0 === $operation['mutation_queries'], 'subtitle_retirement:repeatable_borrowed_ownership_or_write' );
				editorial_rehearsal_assert( true === $operation['network_read'] && true === $operation['lock_before_adapter_read'] && true === $operation['version_ids_only'] && true === $operation['reference_ids_match'], 'subtitle_retirement:repeatable_current_read_not_ordered' );
				editorial_rehearsal_assert( true === Free_Library_Transaction_State::is_active( $original ), 'subtitle_retirement:repeatable_caller_transaction_lost' );
				editorial_rehearsal_assert( false !== $original->query( "RELEASE SAVEPOINT {$sentinel}" ) && '' === $original->last_error, 'subtitle_retirement:repeatable_caller_sentinel_lost' );
				editorial_rehearsal_assert( $committed_pin_image === $read_census(), 'subtitle_retirement:repeatable_pin_case_changed_rows' );
				editorial_rehearsal_assert( false !== $original->query( 'ROLLBACK AND NO CHAIN NO RELEASE' ) && '' === $original->last_error, 'subtitle_retirement:repeatable_fixture_rollback_failed' );
				$fixture_transaction_open = false;
				return array(
					'blocked'         => true,
					'status'          => 409,
					'current_reference_seen_after_stale_absence' => true,
					'caller_rollback' => true,
				);
			}
		);
		editorial_rehearsal_assert( 0 === $http_attempts, 'subtitle_retirement:wordpress_http_attempted' );
		$assert_idle( 'subtitle_retirement:complete' );
		return array(
			'owned_success'               => $case_results['owned_success'],
			'borrowed_success'            => $case_results['borrowed_success'],
			'working_pin'                 => $case_results['working_pin'],
			'retained_snapshot_pin'       => $case_results['retained_snapshot_pin'],
			'marker_pins'                 => $case_results['marker_pins'],
			'malformed_competitor'        => $case_results['malformed_competitor_metadata'],
			'malformed_retained_snapshot' => $case_results['malformed_retained_snapshot'],
			'repeatable_read_pin'         => $case_results['repeatable_read_working_pin'],
			'independent_native_readback' => true,
			'actual_network_gateway'      => true,
			'wordpress_http_attempts'     => $http_attempts,
			'owned_cleanup_verified'      => true,
		);
	} finally {
		$observing = false;
		remove_filter( 'query', $observe_query );
		remove_filter( 'pre_http_request', $block_http, PHP_INT_MAX );
		if ( ( $GLOBALS['wpdb'] ?? null ) !== $original ) {
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the original native connection after this isolated fixture.
			$GLOBALS['wpdb'] = $original;
		}
		wp_set_current_user( $previous_user );
		$original->suppress_errors( $original_suppression );
		$observer->suppress_errors( $observer_suppression );
		$original->last_error = $original_last_error;
		$observer->last_error = $observer_last_error;
		$observer->close();
	}
}

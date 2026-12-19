<?php
/**
 * Installed canonical-version admission through the real publication worker.
 *
 * This module has no top-level execution. Native rows and connection identities
 * stay memory-only; receipts contain finite observations, never row payloads.
 *
 * @package FreeLibraryTests
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Disposable installed-database measurements and guarded restoration require exact uncached native records.
// phpcs:disable WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Census primary keys serialize trusted native scalar/null identities in memory only.

/**
 * Read one exact native record, treating errors as failures rather than absence.
 *
 * @param wpdb   $database Independent or primary native WordPress connection.
 * @param string $table Canonical installed table.
 * @param int    $id Persisted fixture identity.
 * @param bool   $locked Whether a current locking read is required.
 * @return array Native row, never emitted.
 */
function fl_publication_version_native_row( wpdb $database, string $table, int $id, bool $locked = false ): array {
	if ( $locked ) {
		$row = $database->get_row( $database->prepare( 'SELECT * FROM %i WHERE id = %d FOR UPDATE', $table, $id ), ARRAY_A );
	} else {
		$row = $database->get_row( $database->prepare( 'SELECT * FROM %i WHERE id = %d', $table, $id ), ARRAY_A );
	}
	fl_publication_assert( is_array( $row ) && hash_equals( (string) $id, (string) ( $row['id'] ?? '' ) ) && '' === $database->last_error, 'version_native_row_failed' );
	return $row;
}

/**
 * Admit a native UTC timestamp within a finite dispatch interval.
 *
 * @param mixed $value Native datetime.
 * @param int   $before Dispatch lower wallclock bound.
 * @param int   $after Dispatch upper wallclock bound.
 * @param int   $delay Expected future delay.
 * @return int Parsed timestamp.
 */
function fl_publication_version_time( $value, int $before, int $after, int $delay = 0 ): int {
	fl_publication_assert( is_string( $value ) && 1 === preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D', $value ), 'version_timestamp_invalid' );
	$stamp = strtotime( $value . ' UTC' );
	fl_publication_assert( false !== $stamp && $stamp >= $before + $delay - 2 && $stamp <= $after + $delay + 2, 'version_timestamp_out_of_bounds' );
	return $stamp;
}

/**
 * Replace only an exact previously witnessed census identity.
 *
 * @param array  $census Expected complete census, changed in memory.
 * @param string $table Admitted installed table.
 * @param array  $before Checked preimage.
 * @param array  $after Checked postimage.
 * @return void
 */
function fl_publication_version_expected_row( array &$census, string $table, array $before, array $after ): void {
	$primary = array_flip( $census[ $table ]['primary'] );
	$key     = serialize( array_intersect_key( $before, $primary ) );
	fl_publication_assert( serialize( array_intersect_key( $after, $primary ) ) === $key && ( $census[ $table ]['rows'][ $key ] ?? null ) === $before, 'version_expected_identity_invalid' );
	$census[ $table ]['rows'][ $key ] = $after;
}

/**
 * Verify failed first-attempt persistence and the complete exact database delta.
 *
 * @param array  $before Complete census immediately before promote dispatch.
 * @param array  $after Complete census immediately after promote dispatch.
 * @param array  $identity Fixture row identities, memory-only.
 * @param array  $version_before Canonical preimage.
 * @param array  $version_after Independently committed canonical postimage.
 * @param string $code Established Library admission error.
 * @param int    $started Dispatch lower UTC bound.
 * @param int    $finished Dispatch upper UTC bound.
 * @return array Finite failure receipt.
 */
function fl_publication_version_failed_delta( array $before, array $after, array $identity, array $version_before, array $version_after, string $code, int $started, int $finished ): array {
	global $wpdb;
	$jobs_table    = $wpdb->prefix . 'iarf_lms_sync_jobs';
	$courses_table = $wpdb->prefix . 'iarf_lms_courses';
	$metrics_table = $wpdb->prefix . 'iarf_lms_metrics';
	$job_before    = $identity['promote_before'];
	$job_after     = fl_publication_row( $jobs_table, $identity['promote_id'] );
	fl_publication_assert( 'queued' === $job_before['job_status'] && 0 === (int) $job_before['attempts'] && null === $job_before['completed_at'], 'version_promote_preimage_invalid' );
	fl_publication_assert( 'failed' === $job_after['job_status'] && 1 === (int) $job_after['attempts'] && null === $job_after['lease_token'] && null === $job_after['locked_at'] && null === $job_after['completed_at'] && str_starts_with( (string) $job_after['last_error'], '[' . $code . '] ' ) && 1 === preg_match( '/^[0-9]+$/D', (string) $job_after['duration_ms'] ), 'version_failed_job_invalid' );
	$due = fl_publication_version_time( $job_after['next_attempt_at'], $started, $finished, 30 );
	foreach ( array( 'started_at', 'updated_at' ) as $field ) {
		if ( array_key_exists( $field, $job_after ) ) {
			fl_publication_version_time( $job_after[ $field ], $started, $finished );
		}
	}
	$mutable_job = array( 'job_status', 'attempts', 'started_at', 'locked_at', 'lease_token', 'last_error', 'next_attempt_at', 'duration_ms', 'updated_at' );
	fl_publication_assert( array_replace( $job_before, array_intersect_key( $job_after, array_flip( $mutable_job ) ) ) === $job_after, 'version_failed_job_unexpected_field' );
	$course_before = $identity['course_before'];
	$course_after  = fl_publication_row( $courses_table, $identity['course_id'] );
	fl_publication_assert( 'running' === $course_after['sync_state'], 'version_failed_course_not_running' );
	if ( ( $course_after['updated_at'] ?? null ) !== ( $course_before['updated_at'] ?? null ) ) {
		fl_publication_version_time( $course_after['updated_at'], $started, $finished );
	}
	fl_publication_assert( array_replace( $course_before, array_intersect_key( $course_after, array_flip( array( 'sync_state', 'updated_at' ) ) ) ) === $course_after, 'version_failed_course_unexpected_field' );
	$metric_rows = array_diff_key( $after[ $metrics_table ]['rows'], $before[ $metrics_table ]['rows'] );
	fl_publication_assert( 1 === count( $metric_rows ), 'version_failure_metric_count_invalid' );
	$metric = reset( $metric_rows );
	fl_publication_assert(
		array( 'id', 'course_id', 'metric_name', 'duration_ms', 'context', 'created_at' ) === array_keys( $metric ) && (int) $metric['id'] > 0 && $identity['course_id'] === (int) $metric['course_id'] && 'publication_job' === $metric['metric_name'] && (string) $job_after['duration_ms'] === (string) $metric['duration_ms'] && array(
			'job_type'   => 'promote',
			'status'     => 'failed',
			'error_code' => $code,
			'retryable'  => true,
		) === json_decode( $metric['context'], true ),
		'version_failure_metric_invalid'
	);
	fl_publication_version_time( $metric['created_at'], $started, $finished );
	$expected = $before;
	fl_publication_version_expected_row( $expected, $wpdb->prefix . 'free_library_item_versions', $version_before, $version_after );
	fl_publication_version_expected_row( $expected, $courses_table, $course_before, $course_after );
	fl_publication_version_expected_row( $expected, $jobs_table, $job_before, $job_after );
	$expected[ $metrics_table ]['rows'] += $metric_rows;
	ksort( $expected[ $metrics_table ]['rows'], SORT_STRING );
	fl_publication_assert( $expected === $after, 'version_failed_census_unexpected_mutation' );
	return array(
		'observed_error_code'  => $code,
		'job_status'           => 'failed',
		'attempts'             => 1,
		'lease_cleared'        => true,
		'candidate_preserved'  => true,
		'stage_preserved'      => true,
		'other_jobs_preserved' => true,
		'scheduler_preserved'  => true,
		'exact_failure_census' => true,
		'metric_insertions'    => 1,
		'duration_ms'          => (int) $job_after['duration_ms'],
		'next_delay_range'     => array( $due - $finished, $due - $started ),
	);
}

/**
 * Observe the real promote transaction without substituting any SQL/result.
 *
 * @param wpdb           $primary Real caller connection.
 * @param wpdb           $child Independent native connection.
 * @param array          $identity Fixture identities, memory-only.
 * @param array          $version Exact canonical seed row.
 * @param string         $scenario Fixed mutation choice.
 * @param array          $observation Finite observations updated before assertions.
 * @param array          $current_version Independent checked postimage, memory-only.
 * @param Throwable|null $failure Independently retained filter failure.
 * @return Closure Pass-through WordPress query observer.
 */
function fl_publication_version_observer( wpdb $primary, wpdb $child, array $identity, array $version, string $scenario, array &$observation, array &$current_version, ?Throwable &$failure ): Closure {
	$guard = false;
	// Observe before the host retains the version. A later deferred-job probe runs
	// after its shared lock and would block this synchronous independent writer.
	$probe_query = 'SELECT id,item_id FROM ' . $primary->prefix . 'free_library_item_versions WHERE id=' . $identity['version_id'] . ' LOCK IN SHARE MODE';
	$lock_query  = 'SELECT * FROM ' . $primary->prefix . 'free_library_item_versions WHERE id IN (' . $identity['version_id'] . ') ORDER BY id ASC FOR UPDATE';
	return static function ( $query ) use ( $primary, $child, $identity, $version, $scenario, &$observation, &$current_version, &$failure, &$guard, $probe_query, $lock_query ) {
		if ( $guard ) {
			return $query;
		}
		try {
			fl_publication_assert( $GLOBALS['wpdb'] === $primary, 'version_primary_connection_replaced' );
			$statement = preg_replace( '/\s+/', ' ', trim( str_replace( '`', '', $query ) ) );
			++$observation['query_count'];
			fl_publication_assert( $observation['query_count'] <= 1500, 'version_query_bound_exceeded' );
			if ( $observation['probe_count'] > 0 ) {
				if ( 1 === preg_match( '/^COMMIT(?: WORK| AND NO CHAIN NO RELEASE)?$/iD', $statement ) ) {
					++$observation['commit_count'];
					$observation['termination_order'][] = 'commit';
				} elseif ( 1 === preg_match( '/^ROLLBACK(?: WORK| AND NO CHAIN NO RELEASE)?$/iD', $statement ) ) {
					++$observation['rollback_count'];
					$observation['termination_order'][] = 'rollback';
				}
			}
			if ( $statement === $lock_query ) {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace -- Bounded no-argument trace proves the real Library method owns the observed canonical lock query.
				$callers = debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 12 );
				$owned   = false;
				foreach ( $callers as $caller ) {
					$owned = $owned || ( 'Free_Library_LMS_Projection_Service' === ( $caller['class'] ?? '' ) && 'rows_by_ids' === ( $caller['function'] ?? '' ) );
				}
				fl_publication_assert( $owned, 'version_lock_wrong_owner' );
				++$observation['canonical_lock_reads'];
			}
			if ( $statement !== $probe_query ) {
				return $query;
			}
			$guard = true;
			if ( true !== Free_Library_Transaction_State::is_active( $primary ) ) {
				return $query;
			}
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace -- Bounded argument-free trace admits only the real promotion reference-retention read.
			$callers = debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 16 );
			$owners  = array(
				'read'             => false,
				'retain'           => false,
				'promote_revision' => false,
			);
			foreach ( $callers as $caller ) {
				$method = $caller['function'] ?? '';
				if ( in_array( $method, array( 'read', 'retain' ), true ) && 'IARF_LMS_Publication_Reference_Admission' === ( $caller['class'] ?? '' ) ) {
					$owners[ $method ] = true;
				} elseif ( 'promote_revision' === $method && 'IARF_LMS_Publication_Service' === ( $caller['class'] ?? '' ) ) {
					$owners[ $method ] = true;
				}
			}
			$observation['probe_owner_verified'] = ! in_array( false, $owners, true );
			fl_publication_assert( $observation['probe_owner_verified'], 'version_probe_wrong_owner' );
			++$observation['probe_count'];
			fl_publication_assert( 1 === $observation['probe_count'], 'version_probe_repeated' );
			$old                                 = fl_publication_version_native_row( $primary, $primary->prefix . 'free_library_item_versions', $identity['version_id'] );
			$observation['old_view_established'] = $old === $version;
			fl_publication_assert( $observation['old_view_established'], 'version_old_view_preimage_changed' );
			fl_publication_assert( false === Free_Library_Transaction_State::is_active( $child ) && false !== $child->query( 'START TRANSACTION' ) && '' === $child->last_error && true === Free_Library_Transaction_State::is_active( $child ), 'version_child_begin_failed' );
			$child_before = fl_publication_version_native_row( $child, $primary->prefix . 'free_library_item_versions', $identity['version_id'], true );
			fl_publication_assert( $child_before === $version, 'version_child_preimage_changed' );
			$course_before = fl_publication_version_native_row( $child, $primary->prefix . 'iarf_lms_courses', $identity['course_id'] );
			$expected      = $version;
			if ( 'healthy' !== $scenario ) {
				$field = 'readiness_at_promotion' === $scenario ? 'readiness_status' : 'version_role';
				$value = 'readiness_at_promotion' === $scenario ? 'processing' : 'main';
				fl_publication_assert(
					1 === $child->update(
						$primary->prefix . 'free_library_item_versions',
						array( $field => $value ),
						array(
							'id'   => $identity['version_id'],
							$field => $version[ $field ],
						),
						array( '%s' ),
						array( '%d', '%s' )
					) && '' === $child->last_error,
					'version_child_mutation_failed'
				);
				$expected[ $field ] = $value;
			}
			$child_after = fl_publication_version_native_row( $child, $primary->prefix . 'free_library_item_versions', $identity['version_id'], true );
			fl_publication_assert( $expected === $child_after, 'version_child_unexpected_field_changed' );
			fl_publication_assert( false !== $child->query( 'COMMIT' ) && '' === $child->last_error && false === Free_Library_Transaction_State::is_active( $child ), 'version_child_commit_failed' );
			$current_version                        = fl_publication_version_native_row( $child, $primary->prefix . 'free_library_item_versions', $identity['version_id'], true );
			$observation['current_commit_verified'] = $current_version === $expected;
			fl_publication_assert( $observation['current_commit_verified'], 'version_child_committed_row_invalid' );
			fl_publication_assert( fl_publication_version_native_row( $child, $primary->prefix . 'iarf_lms_courses', $identity['course_id'] ) === $course_before && 1 === (int) $course_before['content_revision'], 'version_child_course_revision_changed' );
			$observation['course_revision_unchanged']  = true;
			$observation['source_only_selected_field'] = true;
			$old_after                                 = fl_publication_version_native_row( $primary, $primary->prefix . 'free_library_item_versions', $identity['version_id'] );
			$observation['old_view_retained']          = $old_after === $version;
			fl_publication_assert( $observation['old_view_retained'], 'version_old_view_not_retained' );
		} catch ( Throwable $caught ) {
			if ( null === $failure ) {
				$failure = $caught;
			}
			$guard = true;
			try {
				if ( true === Free_Library_Transaction_State::is_active( $child ) ) {
					$child->query( 'ROLLBACK' );
				}
			} catch ( Throwable $ignored ) {
				// Preserve the first observer failure; the case's cleanup separately
				// checks child idleness and guarded full-state restoration.
				$observation['child_cleanup_failed'] = true;
			}
		} finally {
			$guard = false;
		}
		return $query;
	};
}

/**
 * Reprove the exact owned native file before delivery checks or unlink.
 *
 * @param array $file Exact synthetic cleanup witness, memory-only.
 * @return bool Whether the owned path and bytes still match.
 */
function fl_publication_version_file_matches( array $file ): bool {
	if ( empty( $file['owned'] ) || ! isset( $file['canonical_path'] ) || ! is_file( $file['path'] ) || is_link( $file['path'] ) ) {
		return false;
	}
	clearstatcache( true, $file['path'] );
	$storage = new Free_Library_Local_Storage( false );
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Read at most the exact fixed synthetic bytes plus one probe byte; no user content.
	$bytes = file_get_contents( $file['path'], false, null, 0, strlen( $file['bytes'] ) + 1 );
	return $file['bytes'] === $bytes
		&& 0600 === ( fileperms( $file['path'] ) & 0777 )
		&& wp_normalize_path( (string) realpath( $file['path'] ) ) === $file['canonical_path']
		&& $storage->get_path( $file['reference'] ) === $file['canonical_path']
		&& hash_equals( $file['hash'], (string) hash_file( 'sha256', $file['path'] ) );
}

/**
 * Seed one guarded physical transcript plus ordinary canonical/working records.
 *
 * @param int    $admin_id Real WordPress user owner and request principal.
 * @param string $scenario Fixed case identity.
 * @param array  $file Owned file cleanup state, updated immediately on creation.
 * @return array Fixture identities and exact native seed rows, memory-only.
 */
function fl_publication_version_seed( int $admin_id, string $scenario, array &$file ): array {
	global $wpdb;
	$slug      = 'fl-version-admission-' . $scenario . '-' . bin2hex( random_bytes( 8 ) );
	$reference = 'free-library/' . $slug . '.txt';
	$bytes     = "Synthetic installed publication transcript.\n";
	$storage   = new Free_Library_Local_Storage( false );
	$path      = $storage->get_readable_path( $reference );
	fl_publication_assert( is_string( $path ) && '' !== $path && ! file_exists( $path ) && ! is_link( $path ), 'version_file_candidate_invalid' );
	$directory = dirname( $path );
	fl_publication_assert( is_dir( $directory ) && ! is_link( $directory ) && wp_normalize_path( (string) realpath( $directory ) ) === wp_normalize_path( $directory ), 'version_file_directory_invalid' );
	$ancestor = $directory;
	while ( '/' !== $ancestor && '.' !== $ancestor ) {
		fl_publication_assert( ! is_link( $ancestor ), 'version_file_ancestor_symlink' );
		$ancestor = dirname( $ancestor );
	}
	$mask = umask( 0077 );
	try {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Exclusive creation of one admitted synthetic fixture file; no storage root creation.
		$stream = fopen( $path, 'x+b' );
		fl_publication_assert( is_resource( $stream ), 'version_file_create_failed' );
		$file = array(
			'path'      => $path,
			'reference' => $reference,
			'bytes'     => $bytes,
			'hash'      => hash( 'sha256', $bytes ),
			'owned'     => true,
		);
		try {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Restrict the newly owned disposable file before writing bytes.
			fl_publication_assert( chmod( $path, 0600 ), 'version_file_chmod_failed' );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Write only fixed synthetic fixture bytes through the exclusive stream.
			fl_publication_assert( strlen( $bytes ) === fwrite( $stream, $bytes ) && fflush( $stream ), 'version_file_write_failed' );
		} finally {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the fixture-owned native stream.
			fclose( $stream );
		}
	} finally {
		umask( $mask );
	}
	clearstatcache( true, $path );
	$file['canonical_path'] = wp_normalize_path( (string) realpath( $path ) );
	fl_publication_assert( $storage->get_path( $reference ) === wp_normalize_path( (string) realpath( $path ) ) && 0600 === ( fileperms( $path ) & 0777 ) && hash_equals( $file['hash'], (string) hash_file( 'sha256', $path ) ), 'version_file_canonical_proof_failed' );
	fl_publication_assert( fl_publication_version_file_matches( $file ), 'version_file_exact_bytes_invalid' );
	$now = current_time( 'mysql', true );
	fl_publication_assert(
		1 === $wpdb->insert(
			$wpdb->prefix . 'free_library_items',
			array(
				'title'         => 'Synthetic transcript publication',
				'slug'          => $slug,
				'author_id'     => $admin_id,
				'parent_id'     => 0,
				'lms_mode'      => 0,
				'status'        => 'private',
				'visibility'    => 'private',
				'extra_data'    => '{}',
				'date_created'  => $now,
				'date_modified' => $now,
			)
		) && '' === $wpdb->last_error,
		'version_root_seed_failed'
	);
	$root_id = (int) $wpdb->insert_id;
	fl_publication_assert(
		1 === $wpdb->insert(
			$wpdb->prefix . 'free_library_item_versions',
			array(
				'item_id'             => $root_id,
				'author_id'           => $admin_id,
				'file_type'           => 'text/plain',
				'source_type'         => 'local_file',
				'source_value'        => $reference,
				'is_encrypted'        => 0,
				'original_filename'   => $slug . '.txt',
				'language_code'       => 'en',
				'version_role'        => 'transcript',
				'is_primary'          => 1,
				'timeline_group'      => 'original',
				'readiness_status'    => 'ready',
				'playback_compatible' => 0,
				'provider_managed'    => 0,
				'source_hash'         => $file['hash'],
				'date_created'        => $now,
			)
		) && '' === $wpdb->last_error,
		'version_canonical_seed_failed'
	);
	$version_id = (int) $wpdb->insert_id;
	fl_publication_assert(
		1 === $wpdb->insert(
			$wpdb->prefix . 'iarf_lms_courses',
			array(
				'title'                 => 'Synthetic transcript publication',
				'slug'                  => $slug,
				'type'                  => 'self-paced',
				'status'                => 'draft',
				'instructor_id'         => 0,
				'manager_user_id'       => $admin_id,
				'library_item_id'       => $root_id,
				'library_sync_mode'     => 'linked',
				'source_language'       => 'en',
				'content_revision'      => 1,
				'published_revision_id' => 0,
				'publication_state'     => 'draft',
				'sync_state'            => 'idle',
			)
		) && '' === $wpdb->last_error,
		'version_course_seed_failed'
	);
	$course_id = (int) $wpdb->insert_id;
	fl_publication_assert(
		1 === $wpdb->insert(
			$wpdb->prefix . 'iarf_lms_media_tracks',
			array(
				'course_id'           => $course_id,
				'entity_type'         => 'course',
				'entity_id'           => $course_id,
				'role'                => 'transcript',
				'language_code'       => 'en',
				'timeline_group'      => 'original',
				'readiness_status'    => 'ready',
				'is_default'          => 1,
				'announce_on_publish' => 0,
				'source_hash'         => $file['hash'],
			)
		) && '' === $wpdb->last_error,
		'version_track_seed_failed'
	);
	$track_id = (int) $wpdb->insert_id;
	fl_publication_assert(
		1 === $wpdb->insert(
			$wpdb->prefix . 'iarf_lms_media_sources',
			array(
				'track_id'           => $track_id,
				'provider'           => 'library',
				'provider_ref'       => '',
				'library_version_id' => $version_id,
				'readiness_status'   => 'ready',
				'source_hash'        => $file['hash'],
				'provider_managed'   => 0,
				'is_default'         => 1,
			)
		) && '' === $wpdb->last_error,
		'version_source_seed_failed'
	);
	$source_id = (int) $wpdb->insert_id;
	return array(
		'root_id'    => $root_id,
		'version_id' => $version_id,
		'course_id'  => $course_id,
		'track_id'   => $track_id,
		'source_id'  => $source_id,
		'root'       => fl_publication_row( $wpdb->prefix . 'free_library_items', $root_id ),
		'version'    => fl_publication_row( $wpdb->prefix . 'free_library_item_versions', $version_id ),
		'track'      => fl_publication_row( $wpdb->prefix . 'iarf_lms_media_tracks', $track_id ),
		'source'     => fl_publication_row( $wpdb->prefix . 'iarf_lms_media_sources', $source_id ),
	);
}

/**
 * Run a single installed request/registered-worker case with guarded restoration.
 *
 * @param int    $admin_id Real administrator principal.
 * @param string $engine Installed engine row.
 * @param array  $io_preimage Fixed harness I/O witness.
 * @param string $scenario Fixed case identity.
 * @return array Bounded receipt, failure survives cleanup.
 * @throws Throwable Rethrows a retained observer failure into this case's failure receipt.
 */
function fl_publication_version_case( int $admin_id, string $engine, array $io_preimage, string $scenario ): array {
	global $wpdb, $wp_object_cache;
	$primary         = $wpdb;
	$principal       = get_current_user_id();
	$cache           = $wp_object_cache;
	$suppression     = $primary->suppress_errors( true );
	$baseline        = null;
	$session         = null;
	$child           = null;
	$observer        = null;
	$file            = array();
	$current_version = array();
	$filter_failure  = null;
	$failure         = null;
	$receipt         = array(
		'passed'                        => false,
		'error_code'                    => null,
		'cleanup_error'                 => null,
		'cleanup_verified'              => false,
		'file_removed'                  => false,
		'file_count'                    => 0,
		'file_hash'                     => null,
		'query_count'                   => 0,
		'probe_count'                   => 0,
		'probe_owner_verified'          => false,
		'canonical_lock_reads'          => 0,
		'commit_count'                  => 0,
		'rollback_count'                => 0,
		'termination_order'             => array(),
		'old_view_established'          => false,
		'current_commit_verified'       => false,
		'old_view_retained'             => false,
		'transaction_idle'              => false,
		'independent_native_connection' => false,
	);
	$allow           = array_map( static fn( $suffix ) => $primary->prefix . $suffix, array( 'free_library_items', 'free_library_item_versions', 'iarf_lms_courses', 'iarf_lms_media_tracks', 'iarf_lms_media_sources', 'iarf_lms_course_revisions', 'iarf_lms_sync_jobs', 'iarf_lms_metrics', 'iarf_lms_course_languages', 'iarf_lms_learning_profiles', 'free_library_lms_projection_revisions', 'options', 'actionscheduler_actions', 'actionscheduler_groups', 'actionscheduler_logs', 'actionscheduler_claims', 'bp_activity', 'bp_activity_meta', 'usermeta', 'iarf_analytics_daily', 'iarf_analytics_events' ) );
	// Isolate the request-local cache; the original installed cache object is
	// reattached after cleanup rather than flushed or replaced permanently.
	// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Isolate only this disposable installed fixture's request-local cache and restore its original object afterwards.
	$wp_object_cache = clone $cache;
	try {
		fl_publication_assert( 'wpdb' === get_class( $primary ) && ! wp_using_ext_object_cache() && in_array( $scenario, array( 'healthy', 'readiness_at_promotion', 'role_at_promotion' ), true ), 'version_environment_invalid' );
		$session = fl_publication_session( $engine );
		fl_publication_assert( '1' === $session['autocommit'] && 'REPEATABLE-READ' === $session['isolation_level'] && false === Free_Library_Transaction_State::is_active( $primary ), 'version_entry_session_invalid' );
		fl_publication_assert( fl_publication_io_counts() === $io_preimage, 'version_entry_io_changed' );
		$baseline               = fl_publication_census();
		$receipt['table_count'] = count( $baseline );
		wp_set_current_user( $admin_id );
		fl_publication_assert( get_current_user_id() === $admin_id && current_user_can( 'manage_options' ), 'version_request_principal_invalid' );
		$identity              = fl_publication_version_seed( $admin_id, $scenario, $file );
		$receipt['file_count'] = 1;
		$receipt['file_hash']  = $file['hash'];
		$next                  = fl_publication_census();
		fl_publication_admit_delta( fl_publication_delta( $baseline, $next ), array_map( static fn( $suffix ) => $primary->prefix . $suffix, array( 'free_library_items', 'free_library_item_versions', 'iarf_lms_courses', 'iarf_lms_media_tracks', 'iarf_lms_media_sources' ) ) );
		$seed_delta = fl_publication_delta( $baseline, $next );
		foreach ( array( 'free_library_items', 'free_library_item_versions', 'iarf_lms_courses', 'iarf_lms_media_tracks', 'iarf_lms_media_sources' ) as $suffix ) {
			fl_publication_assert( 1 === $seed_delta[ $primary->prefix . $suffix ]['inserted'] && 0 === $seed_delta[ $primary->prefix . $suffix ]['changed'] && 0 === $seed_delta[ $primary->prefix . $suffix ]['deleted'], 'version_seed_row_delta_invalid' );
		}

		$data                    = fl_publication_request( $identity['course_id'] )->get_data();
		$identity['revision_id'] = (int) ( $data['revision_id'] ?? 0 );
		$revision                = fl_publication_row( $primary->prefix . 'iarf_lms_course_revisions', $identity['revision_id'] );
		$snapshot                = json_decode( $revision['payload'], true );
		fl_publication_assert( 'candidate' === $revision['revision_state'] && $admin_id === (int) $revision['author_user_id'] && 1 === (int) $revision['content_revision'] && hash_equals( $revision['checksum'], hash( 'sha256', $revision['payload'] ) ) && is_array( $snapshot ) && 2 === ( $snapshot['schema'] ?? null ) && 1 === count( $snapshot['media_tracks'] ?? array() ), 'version_candidate_invalid' );
		$track_snapshot = $snapshot['media_tracks'][0];
		fl_publication_assert( $identity['track_id'] === (int) $track_snapshot['id'] && 'transcript' === $track_snapshot['role'] && false === $track_snapshot['announce_on_publish'] && 1 === count( $track_snapshot['sources'] ) && $identity['source_id'] === (int) $track_snapshot['sources'][0]['id'] && $identity['version_id'] === (int) $track_snapshot['sources'][0]['library_version_id'] && 'ready' === $track_snapshot['sources'][0]['readiness_status'] && hash_equals( $file['hash'], $track_snapshot['sources'][0]['source_hash'] ) && array() === $snapshot['syllabus'] && array() === $snapshot['attachments'], 'version_candidate_pin_invalid' );
		$jobs = $primary->get_results( $primary->prepare( 'SELECT * FROM %i WHERE course_id = %d ORDER BY job_order,id', $primary->prefix . 'iarf_lms_sync_jobs', $identity['course_id'] ), ARRAY_A );
		fl_publication_assert( is_array( $jobs ) && '' === $primary->last_error && array( 'library_stage', 'media_validate', 'caption_publish', 'promote' ) === array_column( $jobs, 'job_type' ), 'version_job_sequence_invalid' );
		foreach ( $jobs as $job ) {
			fl_publication_assert( 'queued' === $job['job_status'] && 0 === (int) $job['attempts'] && $identity['revision_id'] === (int) $job['revision_id'], 'version_initial_job_invalid' );
		}
		$next = fl_publication_census();
		fl_publication_admit_delta( fl_publication_delta( $baseline, $next ), $allow );
		wp_set_current_user( 0 );
		foreach ( array_slice( $jobs, 0, 3 ) as $job ) {
			do_action( IARF_LMS_Publication_Service::ACTION_HOOK, (int) $job['id'] );
			$stored = fl_publication_row( $primary->prefix . 'iarf_lms_sync_jobs', (int) $job['id'] );
			fl_publication_assert( 'succeeded' === $stored['job_status'] && 1 === (int) $stored['attempts'] && null === $stored['lease_token'] && null === $stored['locked_at'] && null === $stored['last_error'] && ! empty( $stored['completed_at'] ) && 0 === get_current_user_id() && false === Free_Library_Transaction_State::is_active( $primary ), 'version_preceding_worker_failed' );
			fl_publication_assert( fl_publication_io_counts() === $io_preimage, 'version_preceding_worker_io' );
		}
		$identity['promote_id']     = (int) $jobs[3]['id'];
		$identity['promote_before'] = fl_publication_row( $primary->prefix . 'iarf_lms_sync_jobs', $identity['promote_id'] );
		$identity['course_before']  = fl_publication_row( $primary->prefix . 'iarf_lms_courses', $identity['course_id'] );
		$revision_before            = fl_publication_row( $primary->prefix . 'iarf_lms_course_revisions', $identity['revision_id'] );
		$stages                     = $primary->get_results( $primary->prepare( 'SELECT * FROM %i WHERE lms_course_id = %d AND lms_revision_id = %d', $primary->prefix . 'free_library_lms_projection_revisions', $identity['course_id'], $identity['revision_id'] ), ARRAY_A );
		fl_publication_assert( is_array( $stages ) && 1 === count( $stages ) && '' === $primary->last_error, 'version_staged_row_missing' );
		$stage_before   = $stages[0];
		$stage_snapshot = json_decode( $stage_before['payload'], true );
		fl_publication_assert( 'staged' === $stage_before['projection_state'] && hash_equals( $stage_before['checksum'], hash( 'sha256', $stage_before['payload'] ) ) && is_array( $stage_snapshot ) && 1 === $stage_snapshot['schema'] && $snapshot['media_tracks'] === $stage_snapshot['media_tracks'], 'version_staged_pin_invalid' );
		$child = new wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
		$child->suppress_errors( true );
		$child->set_prefix( $primary->prefix );
		$primary_id                               = $primary->get_var( 'SELECT CONNECTION_ID()' );
		$child_id                                 = $child->get_var( 'SELECT CONNECTION_ID()' );
		$child_session                            = $child->get_row( 'SELECT @@SESSION.autocommit AS autocommit', ARRAY_A );
		$receipt['independent_native_connection'] = 'wpdb' === get_class( $child ) && is_numeric( $primary_id ) && is_numeric( $child_id ) && (int) $primary_id > 0 && (int) $child_id > 0 && (string) $primary_id !== (string) $child_id;
		fl_publication_assert( $receipt['independent_native_connection'] && '' === $primary->last_error && '' === $child->last_error && is_array( $child_session ) && '1' === $child_session['autocommit'] && false === Free_Library_Transaction_State::is_active( $child ), 'version_child_connection_invalid' );
		$before_promote = fl_publication_census();
		$pending        = 0;
		foreach ( $before_promote[ $primary->prefix . 'actionscheduler_actions' ]['rows'] as $action ) {
			if ( IARF_LMS_Publication_Service::ACTION_HOOK === $action['hook'] && 'pending' === $action['status'] && array( 'job_id' => $identity['promote_id'] ) === json_decode( $action['args'], true ) ) {
				++$pending;
			}
		}
		fl_publication_assert( 1 === $pending, 'version_pending_promote_action_missing' );
		$receipt['pending_promote_actions'] = $pending;
		$observer                           = fl_publication_version_observer( $primary, $child, $identity, $identity['version'], $scenario, $receipt, $current_version, $filter_failure );
		add_filter( 'query', $observer, PHP_INT_MAX );
		$started = time();
		try {
			do_action( IARF_LMS_Publication_Service::ACTION_HOOK, $identity['promote_id'] );
		} finally {
			$finished = time();
			remove_filter( 'query', $observer, PHP_INT_MAX );
			$observer = null;
			$GLOBALS['fl_publication_version_observations'][ $scenario ] = $receipt;
		}
		if ( null !== $filter_failure ) {
			throw $filter_failure;
		}
		$receipt['transaction_idle'] = false === Free_Library_Transaction_State::is_active( $primary );
		fl_publication_assert( $receipt['transaction_idle'] && 0 === get_current_user_id() && $GLOBALS['wpdb'] === $primary && 1 === $receipt['probe_count'] && $receipt['probe_owner_verified'] && 1 === $receipt['canonical_lock_reads'] && $receipt['old_view_established'] && $receipt['old_view_retained'] && $receipt['current_commit_verified'], 'version_promotion_observation_invalid' );
		$after_promote = fl_publication_census();
		fl_publication_assert( fl_publication_row( $primary->prefix . 'free_library_items', $identity['root_id'] ) === $identity['root'] && fl_publication_row( $primary->prefix . 'free_library_item_versions', $identity['version_id'] ) === $current_version && fl_publication_row( $primary->prefix . 'iarf_lms_media_tracks', $identity['track_id'] ) === $identity['track'] && fl_publication_row( $primary->prefix . 'iarf_lms_media_sources', $identity['source_id'] ) === $identity['source'], 'version_working_graph_mutated' );
		$receipt['working_graph_preserved'] = true;
		if ( 'healthy' === $scenario ) {
			fl_publication_assert( array( 'commit' ) === $receipt['termination_order'] && 1 === $receipt['commit_count'] && 0 === $receipt['rollback_count'], 'version_healthy_termination_invalid' );
			$stored    = fl_publication_row( $primary->prefix . 'iarf_lms_sync_jobs', $identity['promote_id'] );
			$published = fl_publication_row( $primary->prefix . 'iarf_lms_course_revisions', $identity['revision_id'] );
			$course    = fl_publication_row( $primary->prefix . 'iarf_lms_courses', $identity['course_id'] );
			$stage     = fl_publication_row( $primary->prefix . 'free_library_lms_projection_revisions', (int) $stage_before['id'] );
			fl_publication_assert( 'succeeded' === $stored['job_status'] && 1 === (int) $stored['attempts'] && null === $stored['lease_token'] && null === $stored['locked_at'] && null === $stored['last_error'] && ! empty( $stored['completed_at'] ) && 'published' === $published['revision_state'] && 'published' === $course['status'] && 'published' === $course['publication_state'] && 'idle' === $course['sync_state'] && $identity['revision_id'] === (int) $course['published_revision_id'], 'version_healthy_publication_invalid' );
			$final = json_decode( $published['payload'], true );
			fl_publication_assert( is_array( $final ) && hash_equals( $published['checksum'], hash( 'sha256', $published['payload'] ) ) && $final['media_tracks'] === $snapshot['media_tracks'], 'version_healthy_immutable_pin_changed' );
			$expected_final                              = $snapshot;
			$expected_final['course']['library_item_id'] = $identity['root_id'];
			$expected_final['publication_options']['zoom_deferred']              = false;
			$expected_final['publication_options']['integrations_reconciled_at'] = $final['publication_options']['integrations_reconciled_at'] ?? null;
			unset( $expected_final['publication_options']['zoom_deferred_code'] );
			fl_publication_assert( false === $final['publication_options']['zoom_deferred'] && is_string( $expected_final['publication_options']['integrations_reconciled_at'] ) && $expected_final === $final, 'version_healthy_finalization_invalid' );
			fl_publication_assert( 'promoted' === $stage['projection_state'] && $stage['payload'] === $stage_before['payload'] && $stage['checksum'] === $stage_before['checksum'] && $identity['root_id'] === (int) $stage['root_item_id'], 'version_healthy_projection_invalid' );
			$mapping = json_decode( (string) $stage['result_map'], true );
			fl_publication_assert( is_array( $mapping ) && 'linked_validate' === $mapping['projection_mode'] && $identity['root_id'] === (int) $mapping['root_item_id'] && array() === $mapping['media_track_versions'], 'version_healthy_link_mapping_invalid' );
			$outbox = $primary->get_results( $primary->prepare( 'SELECT * FROM %i WHERE course_id = %d ORDER BY job_order,id', $primary->prefix . 'iarf_lms_sync_jobs', $identity['course_id'] ), ARRAY_A );
			fl_publication_assert( is_array( $outbox ) && '' === $primary->last_error && array( 'library_stage', 'media_validate', 'caption_publish', 'promote', 'caption_sync_deferred' ) === array_column( $outbox, 'job_type' ) && 'queued' === $outbox[4]['job_status'] && 0 === (int) $outbox[4]['attempts'] && null === $outbox[4]['lease_token'] && null === $outbox[4]['last_error'], 'version_healthy_deferred_outbox_invalid' );
			fl_publication_admit_delta( fl_publication_delta( $before_promote, $after_promote ), $allow );
			foreach ( array_slice( $jobs, 0, 3 ) as $prior_job ) {
				$job_key   = serialize( array( 'id' => (string) $prior_job['id'] ) );
				$job_table = $primary->prefix . 'iarf_lms_sync_jobs';
				fl_publication_assert( isset( $before_promote[ $job_table ]['rows'][ $job_key ] ) && ( $after_promote[ $job_table ]['rows'][ $job_key ] ?? null ) === $before_promote[ $job_table ]['rows'][ $job_key ], 'version_healthy_prior_job_changed' );
			}

			$receipt['job_status']             = 'succeeded';
			$receipt['published']              = true;
			$receipt['optional_outbox_queued'] = true;
		} else {
			fl_publication_assert( array( 'rollback' ) === $receipt['termination_order'] && 0 === $receipt['commit_count'] && 1 === $receipt['rollback_count'], 'version_failed_termination_invalid' );
			fl_publication_assert( fl_publication_row( $primary->prefix . 'iarf_lms_course_revisions', $identity['revision_id'] ) === $revision_before && fl_publication_row( $primary->prefix . 'free_library_lms_projection_revisions', (int) $stage_before['id'] ) === $stage_before, 'version_failed_candidate_or_stage_changed' );
			$code     = 'readiness_at_promotion' === $scenario ? 'library_projection_version_not_ready' : 'library_projection_version_role_mismatch';
			$receipt += fl_publication_version_failed_delta( $before_promote, $after_promote, $identity, $identity['version'], $current_version, $code, $started, $finished );
		}
		fl_publication_assert( fl_publication_io_counts() === $io_preimage && fl_publication_version_file_matches( $file ) && fl_publication_session( $engine ) === $session, 'version_post_worker_state_changed' );
		$receipt['io_preserved'] = true;
	} catch ( Throwable $caught ) {
		$failure               = $caught;
		$code                  = $caught->getMessage();
		$receipt['error_code'] = $caught instanceof RuntimeException && 1 === preg_match( '/^[a-z_]{1,80}$/D', $code ) ? $code : 'version_unexpected_runtime_failure';
	} finally {
		if ( $observer instanceof Closure ) {
			remove_filter( 'query', $observer, PHP_INT_MAX );
		}
		try {
			fl_publication_assert( $GLOBALS['wpdb'] === $primary, 'version_cleanup_connection_replaced' );
			if ( true === Free_Library_Transaction_State::is_active( $primary ) ) {
				fl_publication_assert( false !== $primary->query( 'ROLLBACK' ) && false === Free_Library_Transaction_State::is_active( $primary ), 'version_cleanup_primary_rollback_failed' );
			}
			if ( $child instanceof wpdb && true === Free_Library_Transaction_State::is_active( $child ) ) {
				fl_publication_assert( false !== $child->query( 'ROLLBACK' ) && false === Free_Library_Transaction_State::is_active( $child ), 'version_cleanup_child_rollback_failed' );
			}
			if ( is_array( $baseline ) ) {
				$observed = fl_publication_census();
				fl_publication_restore( $baseline, $observed, $allow );
				fl_publication_assert( fl_publication_census() === $baseline, 'version_cleanup_census_mismatch' );
			}
			if ( ! empty( $file['owned'] ) ) {
				fl_publication_assert( fl_publication_version_file_matches( $file ), 'version_cleanup_file_guard_failed' );
				// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Delete only the exact owned, still-matching synthetic native fixture file.
				fl_publication_assert( unlink( $file['path'] ), 'version_cleanup_file_unlink_failed' );
				$receipt['file_removed'] = ! file_exists( $file['path'] ) && ! is_link( $file['path'] );
				fl_publication_assert( $receipt['file_removed'], 'version_cleanup_file_retained' );
			}
			if ( $child instanceof wpdb ) {
				fl_publication_assert( $child->close(), 'version_child_close_failed' );
			}
			fl_publication_assert( null === $session || fl_publication_session( $engine ) === $session, 'version_cleanup_session_mismatch' );
			fl_publication_assert( fl_publication_io_counts() === $io_preimage, 'version_cleanup_io_changed' );
			$receipt['file_witness']     = fl_publication_file_witness();
			$receipt['cleanup_verified'] = true;
		} catch ( Throwable $cleanup ) {
			$receipt['cleanup_error'] = $cleanup instanceof RuntimeException && 1 === preg_match( '/^[a-z_]{1,80}$/D', $cleanup->getMessage() ) ? $cleanup->getMessage() : 'version_cleanup_runtime_failure';
		}
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Reattach the exact entry cache object after guarded fixture cleanup.
		$wp_object_cache = $cache;
		wp_set_current_user( $principal );
		$primary->suppress_errors( $suppression );
		$receipt['principal_restored']   = get_current_user_id() === $principal;
		$receipt['cache_restored']       = $GLOBALS['wp_object_cache'] === $cache;
		$receipt['suppression_restored'] = $primary->suppress_errors === $suppression;
		$receipt['passed']               = null === $failure && $receipt['cleanup_verified'] && $receipt['principal_restored'] && $receipt['cache_restored'] && $receipt['suppression_restored'];
		$GLOBALS['fl_publication_version_observations'][ $scenario ] = $receipt;
	}
	return $receipt;
}

/**
 * Run the three fixed native publication admission cases without top-level work.
 *
 * @param int    $admin_id Real administrator principal.
 * @param string $engine Installed engine row.
 * @param array  $io_preimage Fixed harness I/O witness.
 * @return array Aggregate pass and bounded keyed case receipts.
 */
function fl_publication_version_admission_cases( int $admin_id, string $engine, array $io_preimage ): array {
	$result = array(
		'pass'  => false,
		'cases' => array(),
	);
	$safe   = true;
	foreach ( array( 'healthy', 'readiness_at_promotion', 'role_at_promotion' ) as $scenario ) {
		if ( ! $safe ) {
			$result['cases'][ $scenario ] = array(
				'passed'           => false,
				'error_code'       => 'not_run_after_cleanup_failure',
				'cleanup_verified' => false,
			);
			continue;
		}
		$result['cases'][ $scenario ] = fl_publication_version_case( $admin_id, $engine, $io_preimage, $scenario );
		$safe                         = $result['cases'][ $scenario ]['cleanup_verified'];
	}
	$result['pass'] = ! array_filter( $result['cases'], static fn( $receipt ) => empty( $receipt['passed'] ) );
	return $result;
}

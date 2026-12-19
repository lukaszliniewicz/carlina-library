<?php
/**
 * Installed, provider-free publication control, invoked only by WP-CLI eval-file.
 *
 * All declarations and hooks must come from ordinary activated plugins. This
 * dispatches the registered worker hook manually; it does not prove scheduling.
 * Full database row preimages stay in memory and are never emitted. Cleanup
 * restores rows, including option presence, but never rewinds AUTO_INCREMENT.
 *
 * @package FreeLibraryTests
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Native disposable-database evidence and guarded restoration require uncached exact rows.
// phpcs:disable WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Exact typed native scalar/null row bytes remain memory-only; no unserialize or object inputs.
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared -- Census statements use validated SHOW identifiers and native prepared value predicates.

require_once __DIR__ . '/installed-publication-version-admission.php';

/**
 * Fail with a finite fixture-owned code, never database/provider diagnostics.
 *
 * @param bool   $condition Required predicate.
 * @param string $code Closed assertion code.
 * @return void
 * @throws RuntimeException Finite assertion failure.
 */
function fl_publication_assert( bool $condition, string $code ): void {
	++$GLOBALS['fl_publication_assertions'];
	if ( ! $condition ) {
		throw new RuntimeException( esc_html( $code ) );
	}
}

/**
 * Capture all real tables, exact native row bytes, and deterministic primary keys.
 *
 * @return array Complete bounded census.
 */
function fl_publication_census(): array {
	global $wpdb;
	$names = $wpdb->get_col( 'SHOW TABLES' );
	fl_publication_assert( is_array( $names ) && count( $names ) > 0 && count( $names ) <= 200 && '' === $wpdb->last_error, 'census_tables_invalid' );
	sort( $names, SORT_STRING );
	$census = array();
	$bytes  = 0;
	foreach ( $names as $name ) {
		fl_publication_assert( 1 === preg_match( '/^[A-Za-z0-9_]{1,64}$/D', $name ) && str_starts_with( $name, $wpdb->prefix ), 'census_identifier_invalid' );
		$status = $wpdb->get_row( $wpdb->prepare( 'SHOW TABLE STATUS WHERE Name=%s', $name ), ARRAY_A );
		fl_publication_assert( is_array( $status ) && 'InnoDB' === $status['Engine'] && '' === $wpdb->last_error, 'census_engine_invalid' );
		$columns = $wpdb->get_results( $wpdb->prepare( 'SHOW FULL COLUMNS FROM %i', $name ), ARRAY_A );
		fl_publication_assert( is_array( $columns ) && count( $columns ) > 0 && '' === $wpdb->last_error, 'census_columns_failed' );
		$indexes = $wpdb->get_results( $wpdb->prepare( 'SHOW INDEX FROM %i WHERE Key_name=%s', $name, 'PRIMARY' ), ARRAY_A );
		fl_publication_assert( is_array( $indexes ) && count( $indexes ) > 0 && '' === $wpdb->last_error, 'census_primary_missing' );
		usort( $indexes, static fn( $left, $right ) => (int) $left['Seq_in_index'] <=> (int) $right['Seq_in_index'] );
		$primary = array_column( $indexes, 'Column_name' );
		$lengths = array();
		foreach ( $columns as $column ) {
			fl_publication_assert( 1 === preg_match( '/^[A-Za-z0-9_]{1,64}$/D', $column['Field'] ), 'census_column_invalid' );
			$lengths[] = $wpdb->prepare( 'COALESCE(OCTET_LENGTH(%i),0)', $column['Field'] );
		}
		$size = $wpdb->get_row( 'SELECT COUNT(*) AS n, COALESCE(SUM(' . implode( '+', $lengths ) . '),0) AS bytes FROM ' . $wpdb->prepare( '%i', $name ), ARRAY_A );
		fl_publication_assert( is_array( $size ) && (int) $size['n'] <= 5000 && '' === $wpdb->last_error, 'census_rows_exceeded' );
		$bytes += (int) $size['bytes'];
		fl_publication_assert( $bytes <= 64 * 1024 * 1024, 'census_bytes_exceeded' );
		$order = implode( ',', array_map( static fn( $column ) => $wpdb->prepare( '%i', $column ), $primary ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i', $name ) . ' ORDER BY ' . $order . ' LIMIT 5001', ARRAY_A );
		fl_publication_assert( is_array( $rows ) && count( $rows ) === (int) $size['n'] && count( $rows ) <= 5000 && '' === $wpdb->last_error, 'census_read_failed' );
		$map = array();
		foreach ( $rows as $row ) {
			$key = serialize( array_intersect_key( $row, array_flip( $primary ) ) );
			fl_publication_assert( ! isset( $map[ $key ] ), 'census_primary_duplicate' );
			$map[ $key ] = $row;
		}
		ksort( $map, SORT_STRING );
		$census[ $name ] = array(
			'primary' => $primary,
			'columns' => $columns,
			'rows'    => $map,
		);
		// Serialized representation includes keys and PHP overhead; bound it too.
		fl_publication_assert( strlen( serialize( $census ) ) <= 64 * 1024 * 1024, 'census_memory_exceeded' );
	}
	return $census;
}

/**
 * Redacted deterministic per-table receipts; every table remains visible.
 *
 * @param array $before Complete previous census.
 * @param array $after Complete next census.
 * @return array Digests and exact inserted/changed/deleted row counts.
 */
function fl_publication_delta( array $before, array $after ): array {
	fl_publication_assert( array_keys( $before ) === array_keys( $after ), 'census_schema_changed' );
	$result = array();
	foreach ( $after as $table => $state ) {
		fl_publication_assert( $before[ $table ]['primary'] === $state['primary'] && $before[ $table ]['columns'] === $state['columns'], 'census_schema_changed' );
		$old     = $before[ $table ]['rows'];
		$new     = $state['rows'];
		$changed = 0;
		foreach ( array_intersect_key( $new, $old ) as $key => $row ) {
			$changed += (int) ( $row !== $old[ $key ] );
		}
		$result[ $table ] = array(
			'before'   => hash( 'sha256', serialize( $old ) ),
			'after'    => hash( 'sha256', serialize( $new ) ),
			'inserted' => count( array_diff_key( $new, $old ) ),
			'changed'  => $changed,
			'deleted'  => count( array_diff_key( $old, $new ) ),
		);
	}
	return $result;
}

/**
 * Capture engine-specific session state without reading credentials.
 *
 * @param string $engine Fixed harness database row.
 * @return array Session preimage.
 */
function fl_publication_session( string $engine ): array {
	global $wpdb;
	$isolation = 'mariadb10.11' === $engine ? '@@SESSION.tx_isolation' : '@@SESSION.transaction_isolation';
	$row       = $wpdb->get_row( 'SELECT @@SESSION.autocommit AS autocommit, ' . $isolation . ' AS isolation_level, @@SESSION.sql_mode AS sql_mode', ARRAY_A );
	fl_publication_assert( is_array( $row ) && '' === $wpdb->last_error, 'session_read_failed' );
	return $row;
}

/**
 * Require every observed mutation to have an explicitly admitted owner.
 *
 * @param array $delta Census receipt.
 * @param array $allow Exact allowed table identifiers.
 * @return void
 */
function fl_publication_admit_delta( array $delta, array $allow ): void {
	foreach ( $delta as $table => $receipt ) {
		if ( $receipt['inserted'] + $receipt['changed'] + $receipt['deleted'] > 0 ) {
			fl_publication_assert( in_array( $table, $allow, true ), 'unexpected_table_mutation' );
		}
	}
}

/**
 * Restore admitted changed rows with exact locked current/post-state guards.
 *
 * @param array $before Complete entry preimage.
 * @param array $observed Last complete observation, never a guessed post-state.
 * @param array $allow Exact admitted table names.
 * @return void
 * @throws Throwable Original failure after transactional rollback.
 */
function fl_publication_restore( array $before, array $observed, array $allow ): void {
	global $wpdb;
	fl_publication_assert( false === Free_Library_Transaction_State::is_active( $wpdb ), 'cleanup_entry_transaction_active' );
	fl_publication_assert( false !== $wpdb->query( 'START TRANSACTION' ), 'cleanup_begin_failed' );
	fl_publication_assert( true === Free_Library_Transaction_State::is_active( $wpdb ), 'cleanup_begin_not_active' );
	try {
		foreach ( $before as $table => $state ) {
			if ( ! in_array( $table, $allow, true ) ) {
				continue;
			}
			$old = $state['rows'];
			$new = $observed[ $table ]['rows'];
			foreach ( array_unique( array_merge( array_keys( $old ), array_keys( $new ) ) ) as $key ) {
				$pre  = $old[ $key ] ?? null;
				$post = $new[ $key ] ?? null;
				if ( $pre === $post ) {
					continue;
				}
				$identity = array_intersect_key( $post ?? $pre, array_flip( $state['primary'] ) );
				$clauses  = array();
				foreach ( $identity as $column => $value ) {
					$clauses[] = $wpdb->prepare( '%i=%s', $column, $value );
				}
				$current = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE ', $table ) . implode( ' AND ', $clauses ) . ' FOR UPDATE', ARRAY_A );
				fl_publication_assert( $current === $post && '' === $wpdb->last_error, 'cleanup_stale_row' );
				if ( null === $pre ) {
					$written = $wpdb->delete( $table, $identity );
				} elseif ( null === $post ) {
					$written = $wpdb->insert( $table, $pre );
				} else {
					$written = $wpdb->update( $table, $pre, $identity );
				}
				fl_publication_assert( 1 === $written && '' === $wpdb->last_error, 'cleanup_write_failed' );
			}
		}
		$restored_owned = fl_publication_census();
		foreach ( $before as $table => $state ) {
			if ( in_array( $table, $allow, true ) ) {
				fl_publication_assert( $restored_owned[ $table ] === $state, 'cleanup_row_preimage_mismatch' );
			}
		}
		fl_publication_assert( false !== $wpdb->query( 'COMMIT' ), 'cleanup_commit_failed' );
		fl_publication_assert( false === Free_Library_Transaction_State::is_active( $wpdb ), 'cleanup_commit_not_idle' );
	} catch ( Throwable $failure ) {
		$wpdb->query( 'ROLLBACK' );
		throw $failure;
	}
	wp_cache_flush();
}

/**
 * Fetch the single persisted native row for one exact primary ID.
 *
 * @param string $table Validated installed table.
 * @param int    $id Positive persisted identifier.
 * @return array Exact native row.
 */
function fl_publication_row( string $table, int $id ): array {
	global $wpdb;
	$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d', $table, $id ), ARRAY_A );
	fl_publication_assert( is_array( $row ) && '' === $wpdb->last_error, 'native_row_unavailable' );
	return $row;
}

/**
 * Request through registered normal REST permissions and controller gates.
 *
 * @param int $course_id Synthetic persisted course.
 * @return WP_REST_Response Native response.
 */
function fl_publication_request( int $course_id ): WP_REST_Response {
	$request = new WP_REST_Request( 'POST', '/iarf-lms/v1/courses/' . $course_id . '/publication-requests' );
	$request->set_header( 'Content-Type', 'application/json' );
	$request->set_body( '{"expected_revision":1,"zoom_policy":"required"}' );
	$response = rest_do_request( $request );
	fl_publication_assert( 202 === $response->get_status(), 'publication_rest_rejected' );
	return $response;
}

/**
 * Recheck the entry content preimage without booting WordPress in the child.
 *
 * @return array Finite content witness receipt.
 */
function fl_publication_file_witness(): array {
	$pipes       = array();
	$descriptors = array( array( 'pipe', 'r' ), array( 'pipe', 'w' ), array( 'pipe', 'w' ) );
	// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_open -- Fixed direct PHP argv invokes only the existing standalone, bounded entry-preimage witness; no shell or supplied environment.
	$process = proc_open( array( PHP_BINARY, '/fixtures/installed-publication-files.php', 'after' ), $descriptors, $pipes );
	fl_publication_assert( is_resource( $process ), 'deletion_file_witness_start_failed' );
	$stdout    = '';
	$stderr    = '';
	$exit_code = null;
	try {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Native child stdin pipe; WP_Filesystem does not manage process pipes.
		fclose( $pipes[0] );
		unset( $pipes[0] );
		fl_publication_assert( stream_set_blocking( $pipes[1], false ) && stream_set_blocking( $pipes[2], false ), 'deletion_file_witness_stream_failed' );
		$deadline = microtime( true ) + 60;
		while ( true ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Bounded nonblocking direct-child stdout pipe, never a content file read.
			$chunk = fread( $pipes[1], 4096 );
			fl_publication_assert( false !== $chunk, 'deletion_file_witness_read_failed' );
			$stdout .= $chunk;
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Bounded nonblocking direct-child stderr pipe; diagnostics remain memory-only.
			$chunk = fread( $pipes[2], 4096 );
			fl_publication_assert( false !== $chunk, 'deletion_file_witness_read_failed' );
			$stderr .= $chunk;
			fl_publication_assert( strlen( $stdout ) <= 4096 && strlen( $stderr ) <= 4096, 'deletion_file_witness_output_exceeded' );
			$status = proc_get_status( $process );
			fl_publication_assert( is_array( $status ), 'deletion_file_witness_status_failed' );
			if ( ! $status['running'] && null === $exit_code ) {
				$exit_code = $status['exitcode'];
			}
			if ( ! $status['running'] && feof( $pipes[1] ) && feof( $pipes[2] ) ) {
				break;
			}
			fl_publication_assert( microtime( true ) < $deadline, 'deletion_file_witness_timeout' );
			usleep( 10000 );
		}
	} finally {
		$status = proc_get_status( $process );
		if ( $status['running'] ) {
			proc_terminate( $process, 9 );
		}
		foreach ( $pipes as $pipe ) {
			if ( is_resource( $pipe ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Native child pipe cleanup on success or failure.
				fclose( $pipe );
			}
		}
		$closed = proc_close( $process );
		if ( null === $exit_code || -1 === $exit_code ) {
			$exit_code = $closed;
		}
	}
	fl_publication_assert( 0 === $exit_code && '' === $stderr, 'deletion_file_witness_failed' );
	$receipt = json_decode( $stdout, true );
	fl_publication_assert(
		is_array( $receipt ) && array( 'content_phase', 'entries', 'bytes', 'sha256' ) === array_keys( $receipt ) && 'after' === $receipt['content_phase'] && is_int( $receipt['entries'] ) && $receipt['entries'] >= 2 && $receipt['entries'] <= 30002 && is_int( $receipt['bytes'] ) && $receipt['bytes'] >= 0 && $receipt['bytes'] <= 536870912 && is_string( $receipt['sha256'] ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $receipt['sha256'] ),
		'deletion_file_witness_receipt_invalid'
	);
	return $receipt;
}

/**
 * Admit only the installed policy's exact database-backed security counter.
 *
 * A denied domain operation still consumes its REST rate allowance. Never
 * suppress, warm away or restore that counter between requests.
 *
 * @param array $before Complete entry census.
 * @param array $after Complete response census.
 * @param int   $admin_id Actual policy principal.
 * @param int   $started Native request-start epoch.
 * @param int   $finished Native response-end epoch.
 * @return array Finite counter effect receipt.
 */
function fl_publication_rate_effect( array $before, array $after, int $admin_id, int $started, int $finished ): array {
	global $wpdb;
	fl_publication_assert( ! wp_using_ext_object_cache() && $finished >= $started && $finished - $started <= 60, 'deletion_rate_backend_invalid' );
	$old_rows    = $before[ $wpdb->options ]['rows'];
	$new_rows    = $after[ $wpdb->options ]['rows'];
	$prefix      = 'iarf_rate_rest_relationship-write_c2fabd6ffdfb0c7a94fe_' . substr( hash( 'sha256', 'user:' . $admin_id ), 0, 20 ) . '_';
	$matches     = array();
	$last_window = (int) floor( $finished / 60 );
	for ( $window = (int) floor( $started / 60 ); $window <= $last_window; ++$window ) {
		$name = '_transient_' . $prefix . $window;
		$old  = array_filter( $old_rows, static fn( $row ) => $name === $row['option_name'] );
		$new  = array_filter( $new_rows, static fn( $row ) => $name === $row['option_name'] );
		if ( $old !== $new ) {
			$matches[] = array( $window, $old, $new );
		}
	}
	fl_publication_assert( 1 === count( $matches ), 'deletion_rate_counter_ambiguous' );
	list( $window, $old_counter, $new_counter ) = $matches[0];
	$expected                                   = $before;
	$inserted                                   = 0;
	$updated                                    = 0;
	$count_before                               = 0;
	$count_after                                = 0;
	foreach ( array( '_transient_', '_transient_timeout_' ) as $kind ) {
		$name = $kind . $prefix . $window;
		$old  = array_filter( $old_rows, static fn( $row ) => $name === $row['option_name'] );
		$new  = array_filter( $new_rows, static fn( $row ) => $name === $row['option_name'] );
		fl_publication_assert( count( $old ) <= 1 && 1 === count( $new ), 'deletion_rate_row_invalid' );
		$pre  = $old ? reset( $old ) : null;
		$post = reset( $new );
		fl_publication_assert( 'off' === $post['autoload'] && 1 === preg_match( '/^[1-9][0-9]{0,11}$/D', $post['option_value'] ), 'deletion_rate_value_invalid' );
		if ( null !== $pre ) {
			$expected_row                 = $pre;
			$expected_row['option_value'] = $post['option_value'];
			fl_publication_assert( array_keys( $old ) === array_keys( $new ) && $post === $expected_row, 'deletion_rate_identity_changed' );
			$updated += (int) ( $pre !== $post );
		} else {
			++$inserted;
		}
		if ( '_transient_' === $kind ) {
			$count_before = null === $pre ? 0 : (int) $pre['option_value'];
			$count_after  = (int) $post['option_value'];
			fl_publication_assert( $count_before < 120 && $count_after === $count_before + 1, 'deletion_rate_increment_invalid' );
		} else {
			fl_publication_assert( (int) $post['option_value'] >= $started + 65 && (int) $post['option_value'] <= $finished + 65, 'deletion_rate_expiry_invalid' );
			fl_publication_assert( null === $pre || (int) $pre['option_value'] > $started, 'deletion_rate_preimage_expired' );
		}
		$expected[ $wpdb->options ]['rows'] = array_replace( $expected[ $wpdb->options ]['rows'], $new );
	}
	fl_publication_assert( ( 0 === count( $old_counter ) ) === ( 2 === $inserted ) && 1 === count( $new_counter ), 'deletion_rate_pair_invalid' );
	ksort( $expected[ $wpdb->options ]['rows'], SORT_STRING );
	fl_publication_assert( $expected === $after, 'deletion_database_changed' );
	return array(
		'counter_before'           => $count_before,
		'counter_after'            => $count_after,
		'inserted'                 => $inserted,
		'updated'                  => $updated,
		'window_seconds'           => 60,
		'ttl_seconds'              => 65,
		'only_exact_security_rows' => true,
	);
}

/**
 * Prove an actual permission-checked DELETE refusal preserves state except its security counter.
 *
 * @param string $state Exact publication lifecycle boundary.
 * @param int    $root_id Same existing unmarked canonical Library root.
 * @param int    $course_id Real persisted linked course.
 * @param int    $revision_id Actual candidate/published revision, or zero in draft.
 * @param int    $admin_id Existing authorized administrator.
 * @param string $engine Fixed database engine row.
 * @param array  $expected Previous census, updated only after accepted response.
 * @param array  $expected_io Entry provider-I/O counts.
 * @return array Finite refusal receipt, without raw IDs or SQL.
 */
function fl_publication_deletion_refusal( string $state, int $root_id, int $course_id, int $revision_id, int $admin_id, string $engine, array &$expected, array $expected_io ): array {
	global $wpdb;
	fl_publication_assert( in_array( $state, array( 'draft', 'candidate', 'published' ), true ) && ( 'draft' === $state ? 0 === $revision_id : 0 < $revision_id ), 'deletion_boundary_invalid' );
	fl_publication_assert( get_current_user_id() === $admin_id && current_user_can( 'manage_options' ), 'deletion_principal_invalid' );
	fl_publication_assert( false === Free_Library_Transaction_State::is_active( $wpdb ), 'deletion_entry_transaction_active' );
	$root   = fl_publication_row( $wpdb->prefix . 'free_library_items', $root_id );
	$course = fl_publication_row( $wpdb->prefix . 'iarf_lms_courses', $course_id );
	fl_publication_assert( 0 === (int) $root['lms_mode'] && '{}' === $root['extra_data'] && $root_id === (int) $course['library_item_id'], 'deletion_root_identity_changed' );
	$before  = fl_publication_census();
	$session = fl_publication_session( $engine );
	$io      = fl_publication_io_counts();
	fl_publication_assert( $before === $expected && $io === $expected_io, 'deletion_entry_state_drift' );
	$revisions = array_values( array_filter( $before[ $wpdb->prefix . 'iarf_lms_course_revisions' ]['rows'], static fn( $row ) => $course_id === (int) $row['course_id'] ) );
	if ( 'draft' === $state ) {
		fl_publication_assert( array() === $revisions && 'draft' === $course['status'] && 'draft' === $course['publication_state'] && 0 === (int) $course['published_revision_id'], 'deletion_draft_state_invalid' );
	} else {
		fl_publication_assert( 1 === count( $revisions ) && $revision_id === (int) $revisions[0]['id'] && $state === $revisions[0]['revision_state'], 'deletion_revision_state_invalid' );
		if ( 'candidate' === $state ) {
			fl_publication_assert( 0 === (int) $course['published_revision_id'], 'deletion_candidate_pointer_invalid' );
		} else {
			fl_publication_assert( 'published' === $course['status'] && 'published' === $course['publication_state'] && $revision_id === (int) $course['published_revision_id'], 'deletion_published_state_invalid' );
		}
	}
	$queries       = array(
		'total'                => 0,
		'transaction_begins'   => 0,
		'transaction_ends'     => 0,
		'transaction_controls' => 0,
		'transaction_probes'   => 0,
		'insert'               => 0,
		'update'               => 0,
		'delete'               => 0,
		'replace'              => 0,
		'ddl'                  => 0,
		'locking'              => 0,
	);
	$write_callers = array();
	$probes        = array();
	$observer      = static function ( $query ) use ( &$queries, &$write_callers, &$probes ) {
		++$queries['total'];
		// Observe only; never substitute a SQL statement, result, lock or transaction.
		$statement                        = preg_replace( '#\A(?:\s+|/\*.*?\*/|--[^\r\n]*(?:\r?\n|$)|\#[^\r\n]*(?:\r?\n|$))*#s', '', $query );
		$queries['transaction_begins']   += (int) ( 1 === preg_match( '/\A(?:START\s+TRANSACTION|BEGIN)\b/i', $statement ) );
		$queries['transaction_ends']     += (int) ( 1 === preg_match( '/\A(?:COMMIT|ROLLBACK)\b/i', $statement ) );
		$queries['transaction_controls'] += (int) ( 1 === preg_match( '/\A(?:SAVEPOINT|RELEASE\s+SAVEPOINT|SET\s+(?:(?:SESSION|LOCAL|GLOBAL)\s+)?(?:TRANSACTION|(?:@@(?:SESSION\.)?)?AUTOCOMMIT))\b/i', $statement ) );
		if ( 1 === preg_match( '/\A(SAVEPOINT|RELEASE SAVEPOINT) (free_library_command_guard_[a-f0-9]{32})\z/D', $statement, $probe ) ) {
			++$queries['transaction_probes'];
			$probes[] = array( $probe[1], $probe[2] );
		}
		foreach ( array( 'insert', 'update', 'delete', 'replace' ) as $operation ) {
			$queries[ $operation ] += (int) ( 1 === preg_match( '/\A' . $operation . '\b/i', $statement ) );
		}
		$queries['ddl']     += (int) ( 1 === preg_match( '/\A(?:CREATE|ALTER|DROP|TRUNCATE|RENAME|GRANT|REVOKE|ANALYZE|OPTIMIZE|REPAIR|INSTALL|UNINSTALL)\b/i', $statement ) );
		$queries['locking'] += (int) ( 1 === preg_match( '/\b(?:FOR\s+(?:UPDATE|SHARE)|LOCK\s+IN\s+SHARE\s+MODE|(?:GET_LOCK|RELEASE_LOCK|RELEASE_ALL_LOCKS|IS_USED_LOCK|IS_FREE_LOCK)\s*\()|\A(?:LOCK|UNLOCK)\s+TABLES\b/i', $statement ) );
		if ( 1 === preg_match( '/\A(?:INSERT|UPDATE|DELETE|REPLACE|CREATE|ALTER|DROP|TRUNCATE|RENAME)\b/i', $statement ) ) {
			$callers = array();
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace -- Bounded, argument-free fixture evidence; no SQL, option values, paths or provider locators.
			foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 24 ) as $frame ) {
				$caller = ( $frame['class'] ?? '' ) . ( $frame['type'] ?? '' ) . ( $frame['function'] ?? '' );
				if ( 1 === preg_match( '/^[A-Za-z0-9_\\\\:>-]{1,180}$/D', $caller ) ) {
					$callers[] = $caller;
				}
			}
			fl_publication_assert( count( $write_callers ) < 32, 'deletion_write_diagnostic_limit' );
			$write_callers[] = $callers;
		}
		return $query;
	};
	$request       = new WP_REST_Request( 'DELETE', '/' . Free_Library_REST_API::instance()->get_namespace() . '/items/' . $root_id );
	$started       = time();
	add_filter( 'query', $observer, PHP_INT_MAX );
	try {
		$response = rest_do_request( $request );
	} finally {
		remove_filter( 'query', $observer, PHP_INT_MAX );
	}
	$finished = time();
	// Census, session, transaction-state and filesystem witness reads are unobserved.
	$after        = fl_publication_census();
	$option_delta = array();
	$old_options  = $before[ $wpdb->options ]['rows'];
	$new_options  = $after[ $wpdb->options ]['rows'];
	foreach ( array_unique( array_merge( array_keys( $old_options ), array_keys( $new_options ) ) ) as $key ) {
		$old = $old_options[ $key ] ?? null;
		$new = $new_options[ $key ] ?? null;
		if ( $old === $new ) {
			continue;
		}
		$option_delta[] = array(
			'kind'        => null === $old ? 'inserted' : ( null === $new ? 'deleted' : 'changed' ),
			'name_sha256' => hash( 'sha256', (string) ( $new ?? $old )['option_name'] ),
		);
	}
	$data = $response->get_data();
	$GLOBALS['fl_publication_deletion_observations'][ $state ] = array(
		'status'        => $response->get_status(),
		'code'          => is_array( $data ) && 'library_media_referenced_by_lms' === ( $data['code'] ?? null ) ? 'library_media_referenced_by_lms' : 'unexpected_rest_code',
		'query_counts'  => $queries,
		'write_callers' => $write_callers,
		'option_delta'  => $option_delta,
		'table_delta'   => fl_publication_delta( $before, $after ),
	);
	$rate_effect = fl_publication_rate_effect( $before, $after, $admin_id, $started, $finished );
	fl_publication_assert( fl_publication_session( $engine ) === $session, 'deletion_session_changed' );
	fl_publication_assert( get_current_user_id() === $admin_id, 'deletion_principal_changed' );
	fl_publication_assert( fl_publication_io_counts() === $io, 'deletion_io_detected' );
	fl_publication_assert( false === Free_Library_Transaction_State::is_active( $wpdb ), 'deletion_transaction_not_idle' );
	$nonread_count = array_sum( array_intersect_key( $queries, array_flip( array( 'transaction_begins', 'transaction_ends', 'delete', 'replace', 'ddl' ) ) ) );
	fl_publication_assert( 0 < $queries['total'] && 0 === $nonread_count && $queries['locking'] <= $queries['total'], 'deletion_nonread_query_detected' );
	fl_publication_assert( 2 === $queries['transaction_controls'] && 2 === $queries['transaction_probes'] && 2 === count( $probes ) && 'SAVEPOINT' === $probes[0][0] && 'RELEASE SAVEPOINT' === $probes[1][0] && $probes[0][1] === $probes[1][1], 'deletion_probe_pair_invalid' );
	fl_publication_assert( $queries['insert'] === $rate_effect['inserted'] && $queries['update'] === $rate_effect['updated'] && count( $write_callers ) === $queries['insert'] + $queries['update'], 'deletion_rate_sql_invalid' );
	foreach ( $write_callers as $callers ) {
		fl_publication_assert( in_array( 'iarf_rate_limit_identity', $callers, true ) && in_array( 'set_transient', $callers, true ), 'deletion_unexpected_write_owner' );
	}
	$data = $response->get_data();
	fl_publication_assert( 409 === $response->get_status() && is_array( $data ) && 'library_media_referenced_by_lms' === ( $data['code'] ?? null ), 'deletion_refusal_invalid' );
	fl_publication_assert(
		array(
			'status'                   => 409,
			'library_version_ids'      => array(),
			'library_item_ids'         => array( $root_id ),
			'working_media_source_ids' => array(),
			'working_media_track_ids'  => array(),
			'published_revision_ids'   => 'published' === $state ? array( $revision_id ) : array(),
			'published_course_ids'     => 'published' === $state ? array( $course_id ) : array(),
		) === ( $data['data'] ?? null ),
		'deletion_reference_data_invalid'
	);
	$file_witness = fl_publication_file_witness();
	$expected     = $after;
	return array(
		'status'                        => 409,
		'code'                          => 'library_media_referenced_by_lms',
		'references_exact'              => true,
		'non_security_census_preserved' => true,
		'security_counter'              => $rate_effect,
		'session_preserved'             => true,
		'principal_preserved'           => true,
		'io_preserved'                  => true,
		'transaction_idle'              => true,
		'query_counts'                  => $queries,
		'file_witness'                  => $file_witness,
	);
}

$GLOBALS['fl_publication_assertions']            = 0;
$GLOBALS['fl_publication_deletion_observations'] = array();
$GLOBALS['fl_publication_version_observations']  = array();
$fl_publication_report                           = array(
	'schema'               => 1,
	'pass'                 => false,
	'error_code'           => null,
	'jobs'                 => array(),
	'stages'               => array(),
	'deletion_refusals'    => array(),
	'root_invariant'       => false,
	'replay'               => false,
	'redispatch'           => false,
	'cleanup'              => array(
		'rows_restored'          => false,
		'error_code'             => null,
		'auto_increment_rewound' => false,
	),
	'scheduler_acceptance' => 'manual_registered_hook_only',
);
$fl_publication_baseline                         = null;
$fl_publication_observed                         = null;
$fl_publication_allow                            = array();
$fl_publication_original_principal               = get_current_user_id();
$fl_publication_session_preimage                 = null;
$fl_publication_suppression                      = $GLOBALS['wpdb']->suppress_errors( true );
$fl_publication_engine                           = (string) getenv( 'FL_PUBLICATION_DB_ENGINE' );
$fl_publication_io_preimage                      = null;

try {
	global $wpdb, $wp_version;
	fl_publication_assert( defined( 'WP_CLI' ) && WP_CLI && 'wpdb' === get_class( $wpdb ) && function_exists( 'fl_publication_io_counts' ), 'installed_environment_invalid' );
	fl_publication_assert( in_array( $fl_publication_engine, array( 'mysql8.0', 'mariadb10.11' ), true ) && 'wp_' === $wpdb->prefix, 'database_row_invalid' );
	fl_publication_assert( '7.1.3' === $wp_version && 8 === PHP_MAJOR_VERSION && 2 === PHP_MINOR_VERSION, 'runtime_version_invalid' );
	$fl_publication_report['row']    = array(
		'engine'    => $fl_publication_engine,
		'wordpress' => $wp_version,
		'php'       => PHP_VERSION,
		'database'  => $wpdb->get_var( 'SELECT VERSION()' ),
	);
	$fl_publication_session_preimage = fl_publication_session( $fl_publication_engine );
	fl_publication_assert( class_exists( 'Free_Library_Transaction_State', false ) && '1' === $fl_publication_session_preimage['autocommit'] && false === Free_Library_Transaction_State::is_active( $wpdb ), 'entry_transaction_invalid' );
	$database_prefix = 'mariadb10.11' === $fl_publication_engine ? '10.11.18-MariaDB' : '8.0.45';
	fl_publication_assert( str_starts_with( (string) $fl_publication_report['row']['database'], $database_prefix ), 'database_version_invalid' );
	$fl_publication_baseline              = fl_publication_census();
	$fl_publication_observed              = $fl_publication_baseline;
	$fl_publication_report['table_count'] = count( $fl_publication_baseline );
	$fl_publication_cron_preimage         = get_option( 'cron' );
	$fl_publication_async_preimage        = get_option( 'iarf_lms_async_publication_enabled', null );
	foreach ( array( 'free-library/free-library.php', 'iarf-network/iarf-network.php', 'buddypress/bp-loader.php' ) as $fl_publication_plugin ) {
		fl_publication_assert( in_array( $fl_publication_plugin, (array) get_option( 'active_plugins' ), true ), 'required_plugin_inactive' );
	}
	fl_publication_assert( defined( 'BP_VERSION' ) && '14.5.2' === BP_VERSION && defined( 'FREE_LIBRARY_VERSION' ), 'plugin_version_invalid' );
	fl_publication_assert( function_exists( 'bp_get_db_version_raw' ) && (int) bp_get_db_version_raw() === (int) bp_get_db_version() && ! bp_is_install() && ! bp_is_update(), 'buddypress_schema_not_ready' );
	fl_publication_assert( function_exists( 'bp_is_active' ) && bp_is_active( 'groups' ) && function_exists( 'groups_get_groups' ), 'healthy_network_groups_configuration_missing' );
	foreach ( array( 'IARF_LMS_Loader', 'IARF_LMS_API_Controller', 'IARF_LMS_Publication_Service', 'IARF_LMS_DB_Installer', 'IARF_LMS_Library_Gateway', 'Free_Library_Installation_Lifecycle', 'Free_Library_LMS_Projection_Service' ) as $class ) {
		fl_publication_assert( class_exists( $class, false ), 'installed_declaration_absent' );
	}
	$callback = array( 'IARF_LMS_Publication_Service', 'run_scheduled_job' );
	fl_publication_assert( 10 === has_action( IARF_LMS_Publication_Service::ACTION_HOOK, $callback ), 'worker_hook_absent' );
	$fl_publication_readiness = IARF_LMS_Library_Gateway::readiness();
	fl_publication_assert( 1 === IARF_LMS_Library_Gateway::contract_version() && true === ( $fl_publication_readiness['ready'] ?? false ), 'gateway_not_ready' );
	fl_publication_assert( version_compare( (string) get_option( 'iarf_lms_db_version' ), '1.14.0', '>=' ) && version_compare( (string) get_option( 'iarf_lms_db_version' ), IARF_LMS_DB_Installer::db_version(), '>=' ), 'network_schema_behind' );
	foreach ( array( 'localization', 'state', 'learning' ) as $migration ) {
		fl_publication_assert( '0' === (string) get_option( 'iarf_lms_' . $migration . '_migration_pending', 'absent' ), 'network_migration_pending' );
	}
	$marker = get_option( Free_Library_Installation_Lifecycle::OPTION_NAME );
	fl_publication_assert( Free_Library_Installation_Lifecycle::has_valid_marker() && is_array( $marker ) && 'ready' === ( $marker['bootstrap_status'] ?? '' ) && FREE_LIBRARY_VERSION === get_option( 'free_library_version' ) && 'no' === get_option( 'free_library_localization_migration_pending' ), 'library_lifecycle_not_ready' );
	$fl_publication_report['versions']        = array(
		'buddypress'         => BP_VERSION,
		'buddypress_schema'  => bp_get_db_version_raw(),
		'library'            => FREE_LIBRARY_VERSION,
		'network_lms_schema' => get_option( 'iarf_lms_db_version' ),
	);
	$fl_publication_report['network_profile'] = 'buddypress_groups_explicitly_enabled';
	$fl_publication_allow                     = array_map(
		static fn( $suffix ) => $wpdb->prefix . $suffix,
		array( 'free_library_items', 'free_library_item_versions', 'iarf_lms_media_tracks', 'iarf_lms_media_sources', 'iarf_lms_courses', 'iarf_lms_course_revisions', 'iarf_lms_sync_jobs', 'iarf_lms_metrics', 'iarf_lms_course_languages', 'iarf_lms_learning_profiles', 'free_library_lms_projection_revisions', 'options', 'actionscheduler_actions', 'actionscheduler_groups', 'actionscheduler_logs', 'actionscheduler_claims', 'bp_activity', 'bp_activity_meta', 'usermeta', 'iarf_analytics_daily', 'iarf_analytics_events' )
	);
	foreach ( array( 'free_library_items', 'iarf_lms_courses', 'iarf_lms_course_revisions', 'iarf_lms_sync_jobs', 'free_library_lms_projection_revisions', 'free_library_item_versions', 'iarf_lms_media_tracks', 'free_library_youtube_caption_bindings' ) as $suffix ) {
		fl_publication_assert( isset( $fl_publication_baseline[ $wpdb->prefix . $suffix ] ), 'required_schema_missing' );
	}
	$fl_publication_io_preimage = fl_publication_io_counts();
	fl_publication_assert(
		array(
			'http'                  => 2,
			'mail'                  => 0,
			'installation_loopback' => 2,
		) === $fl_publication_io_preimage,
		'entry_io_detected'
	);
	$fl_publication_report['installation_io'] = $fl_publication_io_preimage;
	$admin                                    = get_user_by( 'login', 'fl_publication_admin' );
	fl_publication_assert( $admin instanceof WP_User && $admin->ID > 0, 'existing_admin_missing' );
	wp_set_current_user( $admin->ID );
	fl_publication_assert( current_user_can( 'manage_options' ), 'existing_admin_unauthorized' );
	update_option( 'iarf_lms_async_publication_enabled', '1' );
	fl_publication_assert( '1' === get_option( 'iarf_lms_async_publication_enabled' ), 'async_option_enable_failed' );
	$slug = 'fl-publication-control-' . bin2hex( random_bytes( 8 ) );
	fl_publication_assert(
		1 === $wpdb->insert(
			$wpdb->prefix . 'free_library_items',
			array(
				'title'         => 'Synthetic publication control',
				'slug'          => $slug,
				'author_id'     => $admin->ID,
				'parent_id'     => 0,
				'lms_mode'      => 0,
				'status'        => 'private',
				'visibility'    => 'private',
				'extra_data'    => '{}',
				'date_created'  => current_time( 'mysql', true ),
				'date_modified' => current_time( 'mysql', true ),
			)
		),
		'root_seed_failed'
	);
	$root_id = (int) $wpdb->insert_id;
	$root    = fl_publication_row( $wpdb->prefix . 'free_library_items', $root_id );
	fl_publication_assert(
		1 === $wpdb->insert(
			$wpdb->prefix . 'iarf_lms_courses',
			array(
				'title'                 => 'Synthetic publication control',
				'slug'                  => $slug,
				'type'                  => 'self-paced',
				'status'                => 'draft',
				'instructor_id'         => 0,
				'manager_user_id'       => $admin->ID,
				'library_item_id'       => $root_id,
				'library_sync_mode'     => 'linked',
				'source_language'       => 'en',
				'content_revision'      => 1,
				'published_revision_id' => 0,
				'publication_state'     => 'draft',
				'sync_state'            => 'idle',
			)
		),
		'course_seed_failed'
	);
	$course_id                                = (int) $wpdb->insert_id;
	$next                                     = fl_publication_census();
	$fl_publication_report['stages']['setup'] = fl_publication_delta( $fl_publication_observed, $next );
	$fl_publication_observed                  = $next;
	fl_publication_admit_delta( $fl_publication_report['stages']['setup'], $fl_publication_allow );
	$fl_publication_seeded_items                         = $next[ $wpdb->prefix . 'free_library_items' ];
	$fl_publication_report['deletion_refusals']['draft'] = fl_publication_deletion_refusal( 'draft', $root_id, $course_id, 0, $admin->ID, $fl_publication_engine, $fl_publication_observed, $fl_publication_io_preimage );
	$response    = fl_publication_request( $course_id );
	$data        = $response->get_data();
	$revision_id = (int) ( $data['revision_id'] ?? 0 );
	$revision    = fl_publication_row( $wpdb->prefix . 'iarf_lms_course_revisions', $revision_id );
	fl_publication_assert( 'candidate' === $revision['revision_state'] && 1 === (int) $revision['content_revision'] && $admin->ID === (int) $revision['author_user_id'] && hash_equals( $revision['checksum'], hash( 'sha256', $revision['payload'] ) ), 'candidate_invalid' );
	$candidate_snapshot = json_decode( $revision['payload'], true );
	fl_publication_assert( is_array( $candidate_snapshot ) && 2 === ( $candidate_snapshot['schema'] ?? null ), 'candidate_snapshot_invalid' );
	foreach ( array( 'syllabus', 'attachments', 'media_tracks' ) as $empty_key ) {
		fl_publication_assert( array() === ( $candidate_snapshot[ $empty_key ] ?? null ), 'candidate_not_metadata_only' );
	}
	$jobs = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE course_id=%d ORDER BY job_order,id', $wpdb->prefix . 'iarf_lms_sync_jobs', $course_id ), ARRAY_A );
	fl_publication_assert( is_array( $jobs ) && '' === $wpdb->last_error && array( 'library_stage', 'media_validate', 'caption_publish', 'promote' ) === array_column( $jobs, 'job_type' ), 'required_job_sequence_invalid' );
	foreach ( $jobs as $job ) {
		fl_publication_assert( 'queued' === $job['job_status'] && 0 === (int) $job['attempts'] && $revision_id === (int) $job['revision_id'], 'initial_job_invalid' );
	}
	$next                                       = fl_publication_census();
	$fl_publication_report['stages']['request'] = fl_publication_delta( $fl_publication_observed, $next );
	$fl_publication_observed                    = $next;
	fl_publication_admit_delta( $fl_publication_report['stages']['request'], $fl_publication_allow );
	$fl_publication_report['deletion_refusals']['candidate'] = fl_publication_deletion_refusal( 'candidate', $root_id, $course_id, $revision_id, $admin->ID, $fl_publication_engine, $fl_publication_observed, $fl_publication_io_preimage );
	wp_set_current_user( 0 );
	foreach ( $jobs as $job ) {
		do_action( IARF_LMS_Publication_Service::ACTION_HOOK, (int) $job['id'] );
		$stored = fl_publication_row( $wpdb->prefix . 'iarf_lms_sync_jobs', (int) $job['id'] );
		$next   = fl_publication_census();
		$fl_publication_report['stages'][ $job['job_type'] ] = fl_publication_delta( $fl_publication_observed, $next );
		$fl_publication_observed                             = $next;
		$fl_publication_report['jobs'][]                     = array(
			'type'               => $stored['job_type'],
			'status'             => $stored['job_status'],
			'attempts'           => (int) $stored['attempts'],
			'lease_cleared'      => null === $stored['lease_token'] && null === $stored['locked_at'],
			'error_empty'        => empty( $stored['last_error'] ),
			'principal_restored' => 0 === get_current_user_id(),
		);
		fl_publication_admit_delta( $fl_publication_report['stages'][ $job['job_type'] ], $fl_publication_allow );
		fl_publication_assert( false === Free_Library_Transaction_State::is_active( $wpdb ), 'worker_transaction_not_idle' );
		fl_publication_assert( 'succeeded' === $stored['job_status'] && 1 === (int) $stored['attempts'] && null === $stored['lease_token'] && null === $stored['locked_at'] && null === $stored['last_error'] && ! empty( $stored['completed_at'] ) && 0 === get_current_user_id(), 'registered_worker_failed' );
		fl_publication_assert(
			fl_publication_io_counts() === $fl_publication_io_preimage,
			'publication_io_detected'
		);
	}
	// First course activity invokes the installed synchronous analytics hooks.
	// No contributor roster means public_actor_user_id() supplies explicit zero;
	// publication authority still uses the immutable request's administrator.
	foreach ( array( 'iarf_analytics_daily', 'iarf_analytics_events' ) as $suffix ) {
		$table = $wpdb->prefix . $suffix;
		$delta = $fl_publication_report['stages']['promote'][ $table ];
		fl_publication_assert( 1 === $delta['inserted'] && 0 === $delta['changed'] && 0 === $delta['deleted'], 'activity_analytics_delta_invalid' );
		$inserted = array_values( array_diff_key( $fl_publication_observed[ $table ]['rows'], $fl_publication_baseline[ $table ]['rows'] ) );
		fl_publication_assert( 1 === count( $inserted ) && 0 === (int) $inserted[0]['user_id'], 'activity_analytics_actor_invalid' );
		if ( 'iarf_analytics_daily' === $suffix ) {
			fl_publication_assert( 'post_global' === $inserted[0]['metric'] && 1 === (int) $inserted[0]['value'] && current_time( 'Y-m-d' ) === $inserted[0]['date'], 'activity_analytics_metric_invalid' );
		} else {
			fl_publication_assert(
				'post_created' === $inserted[0]['event_type'] && 0 === (int) $inserted[0]['reference_id'] && array(
					'type'      => 'new_course',
					'component' => 'iarf_rich_media',
				) === json_decode( $inserted[0]['meta'], true ),
				'activity_analytics_event_invalid'
			);
		}
	}
	$fl_publication_report['activity_analytics'] = true;
	// Diagnose real post-commit cleanup without replacing its provider or SQL results.
	$finalization                                  = ( new Free_Library_LMS_Projection_Service() )->finalize_staged_captions( $course_id, $revision_id );
	$fl_publication_report['caption_finalization'] = is_wp_error( $finalization )
		? array( 'error_code' => sanitize_key( $finalization->get_error_code() ) )
		: array(
			'finalized'         => $finalization['finalized'] ?? null,
			'already_finalized' => $finalization['already_finalized'] ?? null,
		);
	fl_publication_assert( ! is_wp_error( $finalization ), 'caption_finalization_failed' );
	fl_publication_assert( 0 === ( $finalization['finalized'] ?? null ) && 0 === ( $finalization['already_finalized'] ?? null ), 'metadata_only_caption_work' );
	fl_publication_assert( fl_publication_census() === $fl_publication_observed, 'finalization_retry_changed_state' );
	$published = fl_publication_row( $wpdb->prefix . 'iarf_lms_course_revisions', $revision_id );
	$course    = fl_publication_row( $wpdb->prefix . 'iarf_lms_courses', $course_id );
	fl_publication_assert( 'published' === $published['revision_state'] && ! empty( $published['published_at'] ) && hash_equals( $published['checksum'], hash( 'sha256', $published['payload'] ) ) && 'published' === $course['publication_state'] && 'published' === $course['status'] && 'idle' === $course['sync_state'] && $revision_id === (int) $course['published_revision_id'], 'published_revision_invalid' );
	$final_snapshot = json_decode( $published['payload'], true );
	fl_publication_assert( is_array( $final_snapshot ) && false === ( $final_snapshot['publication_options']['zoom_deferred'] ?? null ) && ! isset( $final_snapshot['publication_options']['zoom_deferred_code'] ) && 1 === preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\+00:00$/D', (string) ( $final_snapshot['publication_options']['integrations_reconciled_at'] ?? '' ) ), 'finalization_fields_invalid' );
	$expected_final                              = $candidate_snapshot;
	$expected_final['course']['library_item_id'] = $root_id;
	$expected_final['publication_options']['zoom_deferred']              = false;
	$expected_final['publication_options']['integrations_reconciled_at'] = $final_snapshot['publication_options']['integrations_reconciled_at'];
	unset( $expected_final['publication_options']['zoom_deferred_code'] );
	fl_publication_assert( $final_snapshot === $expected_final, 'unexpected_snapshot_finalization' );
	fl_publication_assert( $fl_publication_observed[ $wpdb->prefix . 'free_library_items' ] === $fl_publication_seeded_items, 'additional_library_root_changes' );
	$fl_publication_report['publication'] = array(
		'candidate_checksum'           => $revision['checksum'],
		'published_checksum'           => $published['checksum'],
		'published_checksum_valid'     => true,
		'only_documented_finalization' => true,
	);
	fl_publication_assert( 1 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE course_id=%d', $wpdb->prefix . 'iarf_lms_course_revisions', $course_id ) ), 'publication_extra_revision' );
	$outbox = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE course_id=%d ORDER BY job_order,id', $wpdb->prefix . 'iarf_lms_sync_jobs', $course_id ), ARRAY_A );
	fl_publication_assert( is_array( $outbox ) && '' === $wpdb->last_error && array( 'library_stage', 'media_validate', 'caption_publish', 'promote', 'caption_sync_deferred' ) === array_column( $outbox, 'job_type' ), 'publication_extra_work' );
	$deferred = $outbox[4];
	fl_publication_assert( 'queued' === $deferred['job_status'] && 0 === (int) $deferred['attempts'] && $revision_id === (int) $deferred['revision_id'] && null === $deferred['lease_token'] && null === $deferred['last_error'], 'optional_job_invalid' );
	$due  = strtotime( $deferred['next_attempt_at'] . ' UTC' );
	$wait = false === $due ? -1 : max( 0, $due - time() + 1 );
	fl_publication_assert( $wait >= 0 && $wait <= 40, 'optional_due_time_invalid' );
	// Respect the real stored cooldown; never rewrite due time or manufacture a claim.
	if ( $wait > 0 ) {
		sleep( $wait );
	}
	do_action( IARF_LMS_Publication_Service::ACTION_HOOK, (int) $deferred['id'] );
	$stored = fl_publication_row( $wpdb->prefix . 'iarf_lms_sync_jobs', (int) $deferred['id'] );
	$next   = fl_publication_census();
	$fl_publication_report['stages']['caption_sync_deferred'] = fl_publication_delta( $fl_publication_observed, $next );
	fl_publication_admit_delta( $fl_publication_report['stages']['caption_sync_deferred'], $fl_publication_allow );
	foreach ( array( 'free_library_items', 'iarf_lms_courses', 'iarf_lms_course_revisions', 'free_library_lms_projection_revisions', 'free_library_youtube_caption_bindings', 'free_library_youtube_caption_sagas', 'iarf_analytics_daily', 'iarf_analytics_events' ) as $suffix ) {
		fl_publication_assert( $next[ $wpdb->prefix . $suffix ] === $fl_publication_observed[ $wpdb->prefix . $suffix ], 'optional_job_domain_changed' );
	}
	$fl_publication_observed = $next;
	fl_publication_assert( 'succeeded' === $stored['job_status'] && 1 === (int) $stored['attempts'] && null === $stored['lease_token'] && null === $stored['locked_at'] && null === $stored['last_error'] && ! empty( $stored['completed_at'] ) && 0 === get_current_user_id() && false === Free_Library_Transaction_State::is_active( $wpdb ), 'optional_worker_failed' );
	fl_publication_assert( fl_publication_io_counts() === $fl_publication_io_preimage, 'optional_worker_io_detected' );
	$fl_publication_report['jobs'][] = array(
		'type'               => 'caption_sync_deferred',
		'status'             => $stored['job_status'],
		'attempts'           => (int) $stored['attempts'],
		'lease_cleared'      => true,
		'error_empty'        => true,
		'principal_restored' => true,
		'due_wait_seconds'   => $wait,
	);
	$jobs[]                          = $deferred;
	$projections                     = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE lms_course_id=%d', $wpdb->prefix . 'free_library_lms_projection_revisions', $course_id ), ARRAY_A );
	fl_publication_assert( is_array( $projections ) && 1 === count( $projections ) && '' === $wpdb->last_error, 'projection_count_invalid' );
	$projection                           = $projections[0];
	$projection_snapshot                  = json_decode( $projection['payload'], true );
	$expected_projection_course           = $candidate_snapshot['course'];
	$expected_projection_course['status'] = 'published';
	fl_publication_assert( is_array( $projection_snapshot ) && 1 === ( $projection_snapshot['schema'] ?? null ) && $projection_snapshot['course'] === $expected_projection_course && array() === ( $projection_snapshot['media_tracks'] ?? null ), 'projection_snapshot_invalid' );
	$result_map = json_decode( (string) $projection['result_map'], true );
	fl_publication_assert( 'promoted' === $projection['projection_state'] && $revision_id === (int) $projection['lms_revision_id'] && $root_id === (int) $projection['root_item_id'] && hash_equals( $projection['checksum'], hash( 'sha256', $projection['payload'] ) ) && is_array( $result_map ) && (int) ( $result_map['root_item_id'] ?? 0 ) === $root_id && 'linked_validate' === ( $result_map['projection_mode'] ?? '' ) && array() === ( $result_map['media_track_versions'] ?? null ), 'projection_result_invalid' );
	fl_publication_assert( fl_publication_row( $wpdb->prefix . 'free_library_items', $root_id ) === $root, 'canonical_root_mutated' );
	$fl_publication_report['root_invariant'] = true;
	fl_publication_assert( 0 === get_current_user_id(), 'published_deletion_worker_principal_invalid' );
	wp_set_current_user( $admin->ID );
	try {
		$fl_publication_report['deletion_refusals']['published'] = fl_publication_deletion_refusal( 'published', $root_id, $course_id, $revision_id, $admin->ID, $fl_publication_engine, $fl_publication_observed, $fl_publication_io_preimage );
	} finally {
		wp_set_current_user( 0 );
	}
	fl_publication_assert( 0 === get_current_user_id(), 'published_deletion_worker_principal_changed' );
	wp_set_current_user( $admin->ID );
	$replayed                                  = fl_publication_request( $course_id )->get_data();
	$next                                      = fl_publication_census();
	$fl_publication_report['stages']['replay'] = fl_publication_delta( $fl_publication_observed, $next );
	fl_publication_admit_delta( $fl_publication_report['stages']['replay'], $fl_publication_allow );
	foreach ( array( 'free_library_items', 'iarf_lms_courses', 'iarf_lms_course_revisions', 'iarf_lms_sync_jobs', 'free_library_lms_projection_revisions' ) as $suffix ) {
		fl_publication_assert( $next[ $wpdb->prefix . $suffix ] === $fl_publication_observed[ $wpdb->prefix . $suffix ], 'replay_domain_changed' );
	}
	$fl_publication_observed = $next;
	fl_publication_assert( (int) ( $replayed['revision_id'] ?? 0 ) === $revision_id && 'published' === ( $replayed['revision_state'] ?? '' ), 'replay_revision_changed' );
	$fl_publication_report['replay'] = true;
	wp_set_current_user( 0 );
	foreach ( $jobs as $job ) {
		do_action( IARF_LMS_Publication_Service::ACTION_HOOK, (int) $job['id'] );
		fl_publication_assert( 0 === get_current_user_id(), 'redispatch_principal_changed' );
	}
	$next = fl_publication_census();
	$fl_publication_report['stages']['redispatch'] = fl_publication_delta( $fl_publication_observed, $next );
	fl_publication_assert( $fl_publication_observed === $next, 'redispatch_database_changed' );
	$fl_publication_observed                    = $next;
	$fl_publication_report['redispatch']        = true;
	$fl_publication_report['version_admission'] = fl_publication_version_admission_cases( $admin->ID, $fl_publication_engine, $fl_publication_io_preimage );
	fl_publication_assert( true === ( $fl_publication_report['version_admission']['pass'] ?? false ), 'installed_version_admission_failed' );
	fl_publication_assert( fl_publication_census() === $fl_publication_observed, 'version_admission_controls_not_restored' );
} catch ( Throwable $fl_publication_failure ) {
	$fl_publication_code                 = $fl_publication_failure->getMessage();
	$fl_publication_report['error_code'] = $fl_publication_failure instanceof RuntimeException && 1 === preg_match( '/^[a-z_]{1,80}$/D', $fl_publication_code ) ? $fl_publication_code : 'unexpected_runtime_failure';
} finally {
	try {
		if ( is_array( $fl_publication_baseline ) ) {
			// Observe after any partial failure before attempting bounded restoration.
			$fl_publication_observed                           = fl_publication_census();
			$fl_publication_report['stages']['before_cleanup'] = fl_publication_delta( $fl_publication_baseline, $fl_publication_observed );
			fl_publication_restore( $fl_publication_baseline, $fl_publication_observed, $fl_publication_allow );
			$fl_publication_report['cleanup']['owned_rows_restored'] = true;
			$restored = fl_publication_census();
			fl_publication_assert( $restored === $fl_publication_baseline, 'cleanup_verification_failed' );
			$fl_publication_report['stages']['cleanup']                = fl_publication_delta( $fl_publication_baseline, $restored );
			$fl_publication_report['cleanup']['rows_restored']         = true;
			$fl_publication_report['cleanup']['cron_restored']         = get_option( 'cron' ) === $fl_publication_cron_preimage;
			$fl_publication_report['cleanup']['async_option_restored'] = get_option( 'iarf_lms_async_publication_enabled', null ) === $fl_publication_async_preimage;
		}
	} catch ( Throwable $fl_publication_cleanup_failure ) {
		$fl_publication_report['cleanup']['error_code'] = $fl_publication_cleanup_failure instanceof RuntimeException && 1 === preg_match( '/^[a-z_]{1,80}$/D', $fl_publication_cleanup_failure->getMessage() ) ? $fl_publication_cleanup_failure->getMessage() : 'cleanup_runtime_failure';
	}
	wp_set_current_user( $fl_publication_original_principal );
	try {
		if ( is_array( $fl_publication_session_preimage ) ) {
			global $wpdb;
			$wpdb->query( 'ROLLBACK' );
			$isolation = str_replace( '-', ' ', $fl_publication_session_preimage['isolation_level'] );
			fl_publication_assert( in_array( $isolation, array( 'READ UNCOMMITTED', 'READ COMMITTED', 'REPEATABLE READ', 'SERIALIZABLE' ), true ), 'session_isolation_invalid' );
			fl_publication_assert( false !== $wpdb->query( 'SET SESSION TRANSACTION ISOLATION LEVEL ' . $isolation ) && false !== $wpdb->query( $wpdb->prepare( 'SET SESSION sql_mode=%s', $fl_publication_session_preimage['sql_mode'] ) ) && false !== $wpdb->query( $wpdb->prepare( 'SET SESSION autocommit=%d', (int) $fl_publication_session_preimage['autocommit'] ) ), 'session_restore_failed' );
			$fl_publication_report['session_restored'] = fl_publication_session( $fl_publication_engine ) === $fl_publication_session_preimage;
		}
	} catch ( Throwable $fl_publication_session_failure ) {
		$fl_publication_report['session_restored'] = false;
	}
	$fl_publication_report['principal_restored'] = get_current_user_id() === $fl_publication_original_principal;
	$fl_publication_report['io']                 = function_exists( 'fl_publication_io_counts' ) ? fl_publication_io_counts() : null;
	$fl_publication_report['publication_io']     = is_array( $fl_publication_io_preimage ) && is_array( $fl_publication_report['io'] ) ? array(
		'http' => $fl_publication_report['io']['http'] - $fl_publication_io_preimage['http'],
		'mail' => $fl_publication_report['io']['mail'] - $fl_publication_io_preimage['mail'],
	) : null;
	$GLOBALS['wpdb']->suppress_errors( $fl_publication_suppression );
}
$fl_publication_report['deletion_observations'] = $GLOBALS['fl_publication_deletion_observations'];
$fl_publication_report['version_observations']  = $GLOBALS['fl_publication_version_observations'];
$fl_publication_report['assertion_count']       = $GLOBALS['fl_publication_assertions'];
$fl_publication_report['pass']                  = null === $fl_publication_report['error_code'] && true === $fl_publication_report['cleanup']['rows_restored'] && true === ( $fl_publication_report['cleanup']['cron_restored'] ?? false ) && true === ( $fl_publication_report['cleanup']['async_option_restored'] ?? false ) && true === ( $fl_publication_report['session_restored'] ?? false ) && true === $fl_publication_report['principal_restored'] && is_array( $fl_publication_io_preimage ) && $fl_publication_io_preimage === $fl_publication_report['io'];
if ( ! $fl_publication_report['pass'] && null === $fl_publication_report['error_code'] ) {
	$fl_publication_report['error_code'] = 'final_restoration_failed';
}
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Private CLI emits only finite codes, digests, versions and counts; no HTML or raw rows.
echo wp_json_encode( $fl_publication_report, JSON_UNESCAPED_SLASHES ) . "\n";
exit( $fl_publication_report['pass'] ? 0 : 1 );

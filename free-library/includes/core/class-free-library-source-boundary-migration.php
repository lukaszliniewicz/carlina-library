<?php
/**
 * Explicit maintenance lifecycle for the Phase 3 source-boundary schema.
 *
 * This class is never called by activation, upgrade, bootstrap, REST, MCP, or
 * an ordinary read. Its public phases are the only lifecycle owners of the
 * current tables and their private non-autoloaded schema marker.
 *
 * @package Free_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Explicit source-schema maintenance and version-bound private marker transitions.
 */
final class Free_Library_Source_Boundary_Migration {
	const LEGACY_SCHEMA_VERSION    = 1;
	const V8_SCHEMA_VERSION        = 8;
	const V9_SCHEMA_VERSION        = 9;
	const V10_SCHEMA_VERSION       = 10;
	const V11_SCHEMA_VERSION       = 11;
	const V12_SCHEMA_VERSION       = 12;
	const V13_SCHEMA_VERSION       = 13;
	const SCHEMA_VERSION           = 14;
	const TARGET_SCHEMA_VERSION    = 14;
	const V3_SCHEMA_VERSION        = 3;
	const V4_SCHEMA_VERSION        = 4;
	const V5_SCHEMA_VERSION        = 5;
	const V6_SCHEMA_VERSION        = 6;
	const V7_SCHEMA_VERSION        = 7;
	const SCAN_BACKFILL_BATCH_SIZE = 100;
	const OPTION_NAME              = 'free_library_source_boundary_schema';
	const LOCK_NAME_PREFIX         = 'free_library_source_boundary_v1_';
	const STATUS_INITIALIZING      = 'initializing';
	const STATUS_READY             = 'ready';

	/** Seconds for which a worker reuses one verified report. */
	const WORKER_REPORT_SECONDS = 60;

	/**
	 * The verified report a worker reuses, with the database it describes.
	 *
	 * @var array{database:mixed,prefix:mixed,until:int|float,report:array<string,mixed>}|null
	 */
	private static $worker_report = null;

	/**
	 * Read schema and marker state without a lock, cache invalidation, or any
	 * write.  The report is deliberately finite and redacted.
	 *
	 * @return array<string,mixed>
	 */
	public static function preflight() {
		$schema          = Free_Library_Source_Boundary_Storage::inspect();
		$legacy_schema   = self::historical_schema( Free_Library_Source_Boundary_Storage::inspect( self::LEGACY_SCHEMA_VERSION ), $schema );
		$previous_schema = self::historical_schema( Free_Library_Source_Boundary_Storage::inspect( 2 ), $schema );
		$v3_schema       = self::historical_schema( Free_Library_Source_Boundary_Storage::inspect( self::V3_SCHEMA_VERSION ), $schema );
		$v5_schema       = self::historical_schema( Free_Library_Source_Boundary_Storage::inspect( self::V5_SCHEMA_VERSION ), $schema );
		$v6_schema       = self::historical_schema( Free_Library_Source_Boundary_Storage::inspect( self::V6_SCHEMA_VERSION ), $schema );
		$v7_schema       = self::historical_schema( Free_Library_Source_Boundary_Storage::inspect( self::V7_SCHEMA_VERSION ), $schema );
		$v8_schema       = self::historical_schema( Free_Library_Source_Boundary_Storage::inspect( self::V8_SCHEMA_VERSION ), $schema );
		$marker          = self::read_marker();
		$report          = self::base_report( 'preflight', $schema, $marker );

		if ( 'unavailable' === $schema['schema_state'] || 'unavailable' === $legacy_schema['schema_state'] || 'unavailable' === $previous_schema['schema_state'] || 'unavailable' === $v3_schema['schema_state'] || 'unavailable' === $v5_schema['schema_state'] || 'unavailable' === $v6_schema['schema_state'] || 'unavailable' === $v7_schema['schema_state'] || 'unavailable' === $v8_schema['schema_state'] || 'unavailable' === $marker['state'] || 'invalid' === $marker['state'] ) {
			$report['status']      = 'unavailable';
			$report['phase_state'] = 'unavailable';
			return $report;
		}
		if ( 'ready' === $schema['schema_state'] && self::SCHEMA_VERSION === $marker['schema_version'] && 'ready' === $marker['status'] ) {
			$report['status']      = 'ready';
			$report['phase_state'] = 'ready';
			return $report;
		}
		if ( self::is_clean_legacy_upgrade_candidate( $schema, $legacy_schema, $previous_schema, $v3_schema, $v5_schema, $v6_schema, $v7_schema, $v8_schema, $marker ) ) {
			$report['status']       = 'upgrade_available';
			$report['phase_state']  = 'upgrade_available';
			$report['schema_state'] = 'legacy_ready';
			return $report;
		}
		if ( 'absent' === $schema['schema_state'] && 'absent' === $marker['state'] ) {
			$report['status']         = 'not_applied';
			$report['phase_state']    = 'not_applied';
			$report['planned_tables'] = array_keys( Free_Library_Source_Boundary_Storage::schema_descriptor()['tables'] );
			return $report;
		}

		$report['status']         = 'repair_required';
		$report['phase_state']    = 'repair_required';
		$report['planned_tables'] = array_keys( Free_Library_Source_Boundary_Storage::schema_descriptor()['tables'] );
		return $report;
	}

	/**
	 * Apply the complete current schema only after explicit confirmation.
	 *
	 * @param bool $confirmed Explicit operator confirmation (--yes).
	 * @return array<string,mixed>
	 */
	public static function apply( $confirmed = false ) {
		if ( true !== $confirmed ) {
			$report                = self::base_report(
				'apply',
				array(
					'schema_state' => 'unavailable',
					'tables'       => array(),
					'extra_tables' => array(),
					'errors'       => array(),
				),
				array(
					'state'  => 'unavailable',
					'status' => null,
				)
			);
			$report['status']      = 'confirmation_required';
			$report['phase_state'] = 'confirmation_required';
			return $report;
		}

		global $wpdb;
		$lock_name = self::lock_name();
		if ( null === $lock_name || ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_var' ) || ! method_exists( $wpdb, 'prepare' ) ) {
			return self::failure_report( 'apply', 'unavailable', 'wpdb_unavailable' );
		}

		$lock_acquired = false;
		$report        = self::failure_report( 'apply', 'unavailable', 'database_unavailable' );
		try {
			$lock_query = $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $lock_name, 0 );
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The lock statement is prepared immediately above with a fixed subsystem name and zero timeout.
			$locked = $wpdb->get_var( $lock_query );
			if ( ! empty( $wpdb->last_error ) ) {
				return self::failure_report( 'apply', 'unavailable', 'lock_probe_failed' );
			}
			if ( '1' !== (string) $locked ) {
				return self::failure_report( 'apply', 'lock_busy', 'lock_busy' );
			}
			$lock_acquired = true;

			// The lock is advisory only. DDL can implicitly commit, so every
			// decision below is made from a fresh post-lock read.
			$schema          = Free_Library_Source_Boundary_Storage::inspect();
			$legacy_schema   = self::historical_schema( Free_Library_Source_Boundary_Storage::inspect( self::LEGACY_SCHEMA_VERSION ), $schema );
			$previous_schema = self::historical_schema( Free_Library_Source_Boundary_Storage::inspect( 2 ), $schema );
			$v3_schema       = self::historical_schema( Free_Library_Source_Boundary_Storage::inspect( self::V3_SCHEMA_VERSION ), $schema );
			$v5_schema       = self::historical_schema( Free_Library_Source_Boundary_Storage::inspect( self::V5_SCHEMA_VERSION ), $schema );
			$v6_schema       = self::historical_schema( Free_Library_Source_Boundary_Storage::inspect( self::V6_SCHEMA_VERSION ), $schema );
			$v7_schema       = self::historical_schema( Free_Library_Source_Boundary_Storage::inspect( self::V7_SCHEMA_VERSION ), $schema );
			$v8_schema       = self::historical_schema( Free_Library_Source_Boundary_Storage::inspect( self::V8_SCHEMA_VERSION ), $schema );
			$marker          = self::read_marker();
			$report          = self::base_report( 'apply', $schema, $marker );
			if ( 'unavailable' === $schema['schema_state'] || 'unavailable' === $legacy_schema['schema_state'] || 'unavailable' === $previous_schema['schema_state'] || 'unavailable' === $v3_schema['schema_state'] || 'unavailable' === $v5_schema['schema_state'] || 'unavailable' === $v6_schema['schema_state'] || 'unavailable' === $v7_schema['schema_state'] || 'unavailable' === $v8_schema['schema_state'] || 'unavailable' === $marker['state'] ) {
				$report['status']      = 'unavailable';
				$report['phase_state'] = 'unavailable';
				$report['errors'][]    = 'database_unavailable';
				return $report;
			}
			if ( 'invalid' === $marker['state'] ) {
				$report['status']      = 'unavailable';
				$report['phase_state'] = 'unavailable';
				$report['errors'][]    = 'invalid_marker';
				return $report;
			}
			if ( 'ready' === $schema['schema_state'] && self::SCHEMA_VERSION === $marker['schema_version'] && 'ready' === $marker['status'] ) {
				$report['status']      = 'already_ready';
				$report['phase_state'] = 'already_ready';
				$report['verified']    = true;
				return $report;
			}
			if ( 'valid' === $marker['state'] && self::SCHEMA_VERSION === $marker['schema_version'] && self::STATUS_READY === $marker['status'] && 'ready' !== $schema['schema_state'] ) {
				// A legitimate schema transition always retains an
				// initializing marker until final verification. A current
				// ready marker beside any non-ready schema is post-ready drift,
				// not resumable migration authority.
				$report['status']      = 'repair_required';
				$report['phase_state'] = 'repair_required';
				$report['errors'][]    = 'ready_marker_schema_mismatch';
				return $report;
			}
			if ( in_array( $marker['schema_version'], array( self::LEGACY_SCHEMA_VERSION, 2, self::V3_SCHEMA_VERSION, self::V4_SCHEMA_VERSION, self::V5_SCHEMA_VERSION, self::V6_SCHEMA_VERSION, self::V7_SCHEMA_VERSION, self::V8_SCHEMA_VERSION, self::V9_SCHEMA_VERSION, self::V10_SCHEMA_VERSION, self::V11_SCHEMA_VERSION, self::V12_SCHEMA_VERSION, self::V13_SCHEMA_VERSION, self::SCHEMA_VERSION ), true ) && ! self::is_clean_legacy_upgrade_candidate( $schema, $legacy_schema, $previous_schema, $v3_schema, $v5_schema, $v6_schema, $v7_schema, $v8_schema, $marker ) ) {
				$report['status']      = 'repair_required';
				$report['phase_state'] = 'repair_required';
				if ( self::SCHEMA_VERSION === $marker['schema_version'] ) {
					$report['errors'][] = 'ready' === $schema['schema_state'] ? 'import_review_upgrade_shape_mismatch' : 'current_initialization_shape_mismatch';
				} else {
					$report['errors'][] = self::STATUS_READY === $marker['status'] && in_array( $marker['schema_version'], array( self::V4_SCHEMA_VERSION, self::V5_SCHEMA_VERSION, self::V6_SCHEMA_VERSION, self::V7_SCHEMA_VERSION ), true ) ? 'ready_marker_schema_mismatch' : 'predecessor_schema_mismatch';
				}
				return $report;
			}

			// A retained v8 initializing marker is authority only for its
			// historical empty-application completion. Do not rewrite it to
			// v9 until that exact v8 checkpoint is independently ready.
			if ( self::V8_SCHEMA_VERSION === $marker['schema_version'] && self::STATUS_INITIALIZING === $marker['status'] ) {
				if ( self::is_v7_application_upgrade_stage( $schema ) ) {
					$report = self::apply_v7_to_v8( $report );
					if ( 'incomplete_retryable' === $report['status'] ) {
						return $report;
					}
					$schema                 = Free_Library_Source_Boundary_Storage::inspect();
					$v8_schema              = self::historical_schema( Free_Library_Source_Boundary_Storage::inspect( self::V8_SCHEMA_VERSION ) );
					$report['schema_state'] = $schema['schema_state'];
					$report['table_report'] = $schema['tables'];
				}
				if ( ! self::is_v8_direct_source_proof_upgrade_stage( $schema, $v8_schema ) || ! self::current_application_table_empty( $v8_schema ) ) {
					$report['status']      = 'repair_required';
					$report['phase_state'] = 'repair_required';
					$report['errors'][]    = 'application_upgrade_shape_mismatch';
					return $report;
				}
				if ( ! self::compare_and_swap_marker( self::STATUS_INITIALIZING, self::STATUS_READY, self::V8_SCHEMA_VERSION, self::V8_SCHEMA_VERSION ) ) {
					$report['status']      = 'incomplete_retryable';
					$report['phase_state'] = 'repair_required';
					$report['errors'][]    = 'marker_ready_cas_failed';
					return $report;
				}
				self::record_option_write( $report );
				$marker                          = self::read_marker();
				$report['marker_state']          = $marker['state'];
				$report['marker_status']         = $marker['status'];
				$report['marker_schema_version'] = $marker['schema_version'];
				if ( 'valid' !== $marker['state'] || self::V8_SCHEMA_VERSION !== $marker['schema_version'] || self::STATUS_READY !== $marker['status'] ) {
					$report['status']      = 'incomplete_retryable';
					$report['phase_state'] = 'repair_required';
					$report['errors'][]    = 'marker_ready_readback_failed';
					return $report;
				}
			}

			$marker_ready = self::ensure_initializing_marker( $marker, $schema['schema_state'], $report );
			if ( false === $marker_ready ) {
				$report['status']      = 'incomplete_retryable';
				$report['phase_state'] = 'repair_required';
				return $report;
			}

			$marker                          = self::read_marker();
			$report['marker_state']          = $marker['state'];
			$report['marker_status']         = $marker['status'];
			$report['marker_schema_version'] = $marker['schema_version'];
			if ( 'valid' !== $marker['state'] || self::SCHEMA_VERSION !== $marker['schema_version'] || self::STATUS_INITIALIZING !== $marker['status'] ) {
				$report['status']      = 'incomplete_retryable';
				$report['phase_state'] = 'repair_required';
				$report['errors'][]    = 'marker_readback_failed';
				return $report;
			}

			if ( 'ready' === $schema['schema_state'] ) {
				if ( ! self::current_lookup_table_empty( $schema ) ) {
					$report['status']      = 'repair_required';
					$report['phase_state'] = 'repair_required';
					$report['errors'][]    = 'retention_upgrade_shape_mismatch';
					return $report;
				}
				if ( ! self::compare_and_swap_marker( self::STATUS_INITIALIZING, self::STATUS_READY, self::SCHEMA_VERSION, self::SCHEMA_VERSION ) ) {
					$report['status']      = 'incomplete_retryable';
					$report['phase_state'] = 'repair_required';
					$report['errors'][]    = 'marker_ready_cas_failed';
					return $report;
				}
				self::record_option_write( $report );
				$marker                  = self::read_marker();
				$report['marker_state']  = $marker['state'];
				$report['marker_status'] = $marker['status'];
				if ( 'valid' === $marker['state'] && self::SCHEMA_VERSION === $marker['schema_version'] && self::STATUS_READY === $marker['status'] ) {
					$report['status']      = 'applied';
					$report['phase_state'] = 'applied';
					$report['verified']    = true;
					return $report;
				}
				$report['status']      = 'incomplete_retryable';
				$report['phase_state'] = 'repair_required';
				$report['errors'][]    = 'marker_ready_readback_failed';
				return $report;
			}

			if ( self::is_v3_missing_scan_table_stage( $schema, $v3_schema ) ) {
				$report = self::apply_missing_v3_scan_table( $report );
				if ( 'incomplete_retryable' === $report['status'] ) {
					return $report;
				}
				$v3_schema              = self::historical_schema( Free_Library_Source_Boundary_Storage::inspect( self::V3_SCHEMA_VERSION ) );
				$v5_schema              = self::historical_schema( Free_Library_Source_Boundary_Storage::inspect( self::V5_SCHEMA_VERSION ) );
				$schema                 = Free_Library_Source_Boundary_Storage::inspect();
				$report['schema_state'] = $schema['schema_state'];
				$report['table_report'] = $schema['tables'];
			}

			// The marker is deliberately already v7 initializing. DDL and
			// bounded v3->v4 backfill can fail after that durable CAS, so a
			// later process must re-prove and resume the retained predecessor
			// shape from schema evidence rather than an in-memory old version.
			if ( 'ready' === $v3_schema['schema_state'] || self::is_v4_scan_stage( $v5_schema ) ) {
				$report = self::apply_v3_to_v4( $report, $v3_schema );
				if ( 'incomplete_retryable' === $report['status'] ) {
					return $report;
				}
				$schema                 = Free_Library_Source_Boundary_Storage::inspect();
				$v5_schema              = self::historical_schema( Free_Library_Source_Boundary_Storage::inspect( self::V5_SCHEMA_VERSION ) );
				$report['schema_state'] = $schema['schema_state'];
				$report['table_report'] = $schema['tables'];
			}

			if ( self::is_v5_spool_upgrade_stage( $schema ) ) {
				return self::apply_v4_to_v5( $report );
			}

			if ( self::is_v5_analysis_upgrade_stage( $schema ) ) {
				return self::apply_v5_to_v6( $report );
			}

			if ( self::is_v6_import_review_upgrade_stage( $schema ) ) {
				return self::apply_v6_to_v7( $report );
			}

			if ( self::is_v7_application_upgrade_stage( $schema ) ) {
				$report = self::apply_v7_to_v8( $report );
				if ( 'incomplete_retryable' === $report['status'] ) {
					return $report;
				}
				if ( 'applied' === $report['status'] ) {
					return $report;
				}
				$schema                 = Free_Library_Source_Boundary_Storage::inspect();
				$v8_schema              = self::historical_schema( Free_Library_Source_Boundary_Storage::inspect( self::V8_SCHEMA_VERSION ) );
				$report['schema_state'] = $schema['schema_state'];
				$report['table_report'] = $schema['tables'];
			}

			if ( self::is_v8_direct_source_proof_upgrade_stage( $schema, $v8_schema ) ) {
				return self::apply_v8_to_v9( $report );
			}

			if ( self::is_v9_retention_upgrade_stage( $schema, false ) ) {
				return self::apply_v9_to_v10( $report );
			}

			if ( self::is_v13_lookup_upgrade_stage( $schema, false ) ) {
				return self::apply_v13_to_v14( $report );
			}

			if ( self::is_v12_object_analysis_upgrade_stage( $schema, false ) ) {
				return self::apply_v12_to_v13( $report );
			}

			if ( self::is_v11_link_model_upgrade_stage( $schema, false ) ) {
				return self::apply_v11_to_v12( $report );
			}

			if ( self::is_v10_cleanup_request_upgrade_stage( $schema, false ) ) {
				return self::apply_v10_to_v11( $report );
			}

			$has_exact_legacy_predecessor = 'ready' === $legacy_schema['schema_state'] || 'ready' === $previous_schema['schema_state'];
			if ( ! $has_exact_legacy_predecessor && ! self::is_clean_empty_current_initialization_candidate( $schema ) ) {
				$report['status']      = 'repair_required';
				$report['phase_state'] = 'repair_required';
				$report['errors'][]    = 'current_initialization_shape_mismatch';
				return $report;
			}

			$sql = Free_Library_Source_Boundary_Storage::schema_sql();
			if ( null === $sql ) {
				$report['status']      = 'incomplete_retryable';
				$report['phase_state'] = 'repair_required';
				$report['errors'][]    = 'schema_sql_unavailable';
				return $report;
			}
			try {
				if ( ! function_exists( 'dbDelta' ) ) {
					require_once ABSPATH . 'wp-admin/includes/upgrade.php';
				}
				if ( ! function_exists( 'dbDelta' ) ) {
					$report['status']      = 'incomplete_retryable';
					$report['phase_state'] = 'repair_required';
					$report['errors'][]    = 'dbdelta_unavailable';
					return $report;
				}
				foreach ( $sql as $logical_name => $statement ) {
					dbDelta( $statement );
					$report['writes']['tables'][] = $logical_name;
					// dbDelta reports a failed statement without throwing. Stop at
					// the first table that does not read back, so an interrupted
					// install leaves the ordered prefix that a retry resumes.
					$readback = Free_Library_Source_Boundary_Storage::inspect();
					if ( 'ready' !== ( $readback['tables'][ $logical_name ]['state'] ?? null ) ) {
						$report['schema_state'] = $readback['schema_state'];
						$report['table_report'] = $readback['tables'];
						$report['status']       = 'incomplete_retryable';
						$report['phase_state']  = 'repair_required';
						$report['errors'][]     = 'schema_verify_failed';
						return $report;
					}
				}
			} catch ( Throwable $exception ) {
				$readback               = Free_Library_Source_Boundary_Storage::inspect();
				$report['schema_state'] = $readback['schema_state'];
				$report['table_report'] = $readback['tables'];
				$report['status']       = 'incomplete_retryable';
				$report['phase_state']  = 'repair_required';
				$report['errors'][]     = 'ddl_failed';
				return $report;
			}

			$post_schema            = Free_Library_Source_Boundary_Storage::inspect();
			$report['schema_state'] = $post_schema['schema_state'];
			$report['table_report'] = $post_schema['tables'];
			if ( 'ready' !== $post_schema['schema_state'] ) {
				$report['status']      = 'incomplete_retryable';
				$report['phase_state'] = 'repair_required';
				$report['errors'][]    = 'schema_verify_failed';
				return $report;
			}
			if ( ! self::compare_and_swap_marker( self::STATUS_INITIALIZING, self::STATUS_READY, self::SCHEMA_VERSION, self::SCHEMA_VERSION ) ) {
				$report['status']      = 'incomplete_retryable';
				$report['phase_state'] = 'repair_required';
				$report['errors'][]    = 'marker_ready_cas_failed';
				return $report;
			}
			self::record_option_write( $report );
			$final_marker            = self::read_marker();
			$report['marker_state']  = $final_marker['state'];
			$report['marker_status'] = $final_marker['status'];
			if ( 'valid' !== $final_marker['state'] || self::SCHEMA_VERSION !== $final_marker['schema_version'] || self::STATUS_READY !== $final_marker['status'] ) {
				$report['status']      = 'incomplete_retryable';
				$report['phase_state'] = 'repair_required';
				$report['errors'][]    = 'marker_ready_readback_failed';
				return $report;
			}
			$report['status']      = 'applied';
			$report['phase_state'] = 'applied';
			$report['verified']    = true;
			return $report;
		} catch ( Throwable $exception ) {
			$report['status']      = 'unavailable';
			$report['phase_state'] = 'unavailable';
			$report['errors'][]    = 'database_unavailable';
			return $report;
		} finally {
			if ( $lock_acquired ) {
				try {
					$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock_name ) );
				} catch ( Throwable $exception ) {
					// The report remains redacted; the next explicit pass will
					// determine whether the schema and marker are actually ready.
				}
			}
		}
	}

	/**
	 * Verify all current tables and the exact version-14 ready marker without
	 * writes.
	 *
	 * @return array<string,mixed>
	 */
	public static function verify() {
		$schema = Free_Library_Source_Boundary_Storage::inspect();
		$marker = self::read_marker();
		$report = self::base_report( 'verify', $schema, $marker );
		if ( 'ready' === $schema['schema_state'] && 'valid' === $marker['state'] && self::SCHEMA_VERSION === $marker['schema_version'] && self::STATUS_READY === $marker['status'] ) {
			$report['status']      = 'verified';
			$report['phase_state'] = 'verified';
			$report['verified']    = true;
			return $report;
		}
		if ( 'unavailable' === $schema['schema_state'] || 'unavailable' === $marker['state'] || 'invalid' === $marker['state'] ) {
			$report['status']      = 'unavailable';
			$report['phase_state'] = 'unavailable';
			return $report;
		}
		$report['status']      = 'not_ready';
		$report['phase_state'] = 'not_ready';
		return $report;
	}

	/**
	 * Verify for a worker whose stores ask before every operation.
	 *
	 * verify() inspects every table, close to a hundred queries. A verified
	 * report is therefore reused for a minute, while the marker is still read
	 * each time: a migration moves it before it touches a table.
	 *
	 * @return array<string,mixed>
	 */
	public static function verify_for_worker(): array {
		global $wpdb;
		$held   = self::$worker_report;
		$prefix = is_object( $wpdb ) && isset( $wpdb->prefix ) ? $wpdb->prefix : null;
		if ( null !== $held && $held['database'] === $wpdb && $held['prefix'] === $prefix && hrtime( true ) < $held['until'] ) {
			$marker = self::read_marker();
			if ( 'valid' === $marker['state'] && self::SCHEMA_VERSION === $marker['schema_version'] && self::STATUS_READY === $marker['status'] ) {
				return $held['report'];
			}
		}
		$report              = self::verify();
		self::$worker_report = true === $report['verified'] ? array(
			'database' => $wpdb,
			'prefix'   => $prefix,
			'until'    => hrtime( true ) + self::WORKER_REPORT_SECONDS * 1000000000,
			'report'   => $report,
		) : null;
		return $report;
	}

	/**
	 * Build the finite phase report from current schema and private marker observations.
	 *
	 * @param string              $phase Maintenance phase reported to the operator.
	 * @param array<string,mixed> $schema Current storage-descriptor inspection.
	 * @param array<string,mixed> $marker Decoded private marker observation, including absence and uncertainty.
	 * @return array<string,mixed>
	 */
	private static function base_report( string $phase, array $schema, array $marker ): array {
		$table_report = isset( $schema['tables'] ) && is_array( $schema['tables'] ) ? $schema['tables'] : array();
		return array(
			'phase'                 => $phase,
			'schema_version'        => self::SCHEMA_VERSION,
			'target_schema_version' => self::TARGET_SCHEMA_VERSION,
			'status'                => 'unavailable',
			'phase_state'           => 'unavailable',
			'schema_state'          => isset( $schema['schema_state'] ) ? $schema['schema_state'] : 'unavailable',
			'marker_state'          => isset( $marker['state'] ) ? $marker['state'] : 'unavailable',
			'marker_status'         => isset( $marker['status'] ) && is_string( $marker['status'] ) ? $marker['status'] : null,
			'marker_schema_version' => isset( $marker['schema_version'] ) ? $marker['schema_version'] : null,
			'table_report'          => $table_report,
			'extra_tables'          => isset( $schema['extra_tables'] ) && is_array( $schema['extra_tables'] ) ? $schema['extra_tables'] : array(),
			'planned_tables'        => array(),
			'writes'                => array(
				'tables'  => array(),
				'options' => array(),
			),
			'errors'                => isset( $schema['errors'] ) && is_array( $schema['errors'] ) ? $schema['errors'] : array(),
			'verified'              => false,
		);
	}

	/**
	 * Build a finite failure report without claiming schema or marker completion.
	 *
	 * @param string $phase Maintenance phase reported to the operator.
	 * @param string $status Finite phase status or exact marker lifecycle status.
	 * @param string $error Finite reason appended to the inspection or phase errors.
	 * @return array<string,mixed>
	 */
	private static function failure_report( string $phase, string $status, string $error ): array {
		$report                = self::base_report(
			$phase,
			array(
				'schema_state' => 'unavailable',
				'tables'       => array(),
				'extra_tables' => array(),
				'errors'       => array(),
			),
			array(
				'state'  => 'unavailable',
				'status' => null,
			)
		);
		$report['status']      = $status;
		$report['phase_state'] = 'lock_busy' === $status ? 'lock_busy' : 'unavailable';
		$report['errors'][]    = $error;
		return $report;
	}

	/**
	 * A clean predecessor upgrade is an exact addressable v1 through v6 shape
	 * with its matching marker. An exact v7 initializing marker may additionally
	 * resume every finite shape that apply() can re-prove after the marker CAS.
	 * A partial or mismatched surface is repair work, not an upgrade candidate.
	 *
	 * @param array<string,mixed> $schema Current storage-descriptor inspection.
	 * @param array<string,mixed> $legacy_schema Separate storage-v1 predecessor inspection.
	 * @param array<string,mixed> $previous_schema Separate storage-v2 predecessor inspection.
	 * @param array<string,mixed> $v3_schema Separate storage-v3 checkpoint inspection.
	 * @param array<string,mixed> $v5_schema Separate storage-v5 spool-predecessor inspection.
	 * @param array<string,mixed> $v6_schema Separate storage-v6 analysis-predecessor inspection.
	 * @param array<string,mixed> $v7_schema Separate storage-v7 import-review inspection.
	 * @param array<string,mixed> $v8_schema Separate storage-v8 application-predecessor inspection.
	 * @param array<string,mixed> $marker Decoded private marker observation, including absence and uncertainty.
	 * @return bool
	 */
	private static function is_clean_legacy_upgrade_candidate( array $schema, array $legacy_schema, array $previous_schema, array $v3_schema, array $v5_schema, array $v6_schema, array $v7_schema, array $v8_schema, array $marker ): bool {
		if ( 'valid' !== $marker['state'] || ! in_array( $marker['schema_version'], array( self::LEGACY_SCHEMA_VERSION, 2, self::V3_SCHEMA_VERSION, self::V4_SCHEMA_VERSION, self::V5_SCHEMA_VERSION, self::V6_SCHEMA_VERSION, self::V7_SCHEMA_VERSION, self::V8_SCHEMA_VERSION, self::V9_SCHEMA_VERSION, self::V10_SCHEMA_VERSION, self::V11_SCHEMA_VERSION, self::V12_SCHEMA_VERSION, self::V13_SCHEMA_VERSION, self::SCHEMA_VERSION ), true ) || ! in_array( $marker['status'], array( self::STATUS_INITIALIZING, self::STATUS_READY ), true ) ) {
			return false;
		}
		if ( self::V9_SCHEMA_VERSION === $marker['schema_version'] ) {
			if ( self::STATUS_READY === $marker['status'] ) {
				// A v9 ready marker can advance only from the exact
				// populated-or-empty v9 predecessor with the complete v10
				// suffix absent. Once v10 DDL exists, only its own
				// initializing marker may resume it.
				return self::is_v9_retention_upgrade_stage( $schema, true );
			}
			// Preserve the historical v9 crash boundary: an old initializing
			// marker may still finish only the absent/empty proof sidecar
			// before the v10 marker CAS begins. A populated proof remains
			// repair work because it was not valid until v9 ready existed.
			return self::is_v8_direct_source_proof_upgrade_stage( $schema, $v8_schema )
				|| ( self::is_v9_retention_upgrade_stage( $schema, true ) && self::current_direct_source_proof_table_empty( $schema ) );
		}
		if ( self::V10_SCHEMA_VERSION === $marker['schema_version'] ) {
			if ( self::STATUS_READY === $marker['status'] ) {
				return self::is_v10_cleanup_request_upgrade_stage( $schema, true );
			}
			// A historical v10 initializing marker may resume only its exact
			// ordered empty retention suffix, or the new exact empty v11
			// append after a complete v10 surface was already durable.
			return self::is_v9_retention_upgrade_stage( $schema, false )
				|| self::is_v10_cleanup_request_upgrade_stage( $schema, false );
		}
		if ( self::V11_SCHEMA_VERSION === $marker['schema_version'] ) {
			if ( self::STATUS_READY === $marker['status'] ) {
				return self::is_v11_link_model_upgrade_stage( $schema, true );
			}
			// A historical v11 initializing marker may resume its exact empty
			// cleanup-request append, or the new link-model surface after a
			// complete v11 boundary was already durable. The cleanup relation
			// must still be empty in either crash shape.
			return self::is_v10_cleanup_request_upgrade_stage( $schema, false )
				|| ( self::current_cleanup_request_table_empty( $schema ) && self::is_v11_link_model_upgrade_stage( $schema, false ) );
		}
		if ( self::V12_SCHEMA_VERSION === $marker['schema_version'] && self::STATUS_READY === $marker['status'] ) {
			return self::is_v12_object_analysis_upgrade_stage( $schema, true );
		}
		if ( self::V13_SCHEMA_VERSION === $marker['schema_version'] && self::STATUS_READY === $marker['status'] ) {
			return self::is_v13_lookup_upgrade_stage( $schema, true );
		}
		// Schemas 13 and 14 each only add, so an initializing v12 or v13 marker
		// resumes through the same proofs as the current one.
		$current_initializing = in_array( $marker['schema_version'], array( self::V12_SCHEMA_VERSION, self::V13_SCHEMA_VERSION, self::SCHEMA_VERSION ), true );
		if ( $current_initializing ) {
			if ( self::STATUS_INITIALIZING !== $marker['status'] ) {
				return false;
			}
			// No link rows can exist before v12 was ever ready, and no analysis
			// rows before v13 was; under a later marker they are preserved rows.
			$links_admissible    = self::V12_SCHEMA_VERSION !== $marker['schema_version'] || self::current_link_model_tables_empty( $schema );
			$analyses_admissible = ! in_array( $marker['schema_version'], array( self::V12_SCHEMA_VERSION, self::V13_SCHEMA_VERSION ), true ) || self::current_object_analysis_table_empty( $schema );
			if ( 'ready' === $schema['schema_state'] ) {
				return $links_admissible && $analyses_admissible && self::current_lookup_table_empty( $schema );
			}
			if ( self::is_v9_retention_upgrade_stage( $schema, false ) || self::is_v10_cleanup_request_upgrade_stage( $schema, false ) || self::is_v11_link_model_upgrade_stage( $schema, false ) || ( $links_admissible && ( self::is_v12_object_analysis_upgrade_stage( $schema, false ) || ( $analyses_admissible && self::is_v13_lookup_upgrade_stage( $schema, false ) ) ) ) ) {
				return true;
			}
		}
		if ( self::V11_SCHEMA_VERSION > $marker['schema_version'] && self::link_model_suffix_present( $schema ) ) {
			// No historical predecessor marker may authorize an out-of-order
			// v12, v13 or v14 relation.
			return false;
		}
		if ( self::V10_SCHEMA_VERSION > $marker['schema_version'] && self::retention_suffix_present( $schema ) ) {
			// No historical predecessor marker may authorize an out-of-order
			// v10 relation.
			return false;
		}
		if ( $current_initializing ) {
			return 'ready' === $legacy_schema['schema_state']
				|| 'ready' === $previous_schema['schema_state']
				|| 'ready' === $v3_schema['schema_state']
				|| self::is_v3_missing_scan_table_stage( $schema, $v3_schema )
				|| self::is_v4_scan_stage( $v5_schema )
				|| self::is_v5_spool_upgrade_stage( $schema )
				|| self::is_v5_analysis_upgrade_stage( $schema )
				|| self::is_v6_import_review_upgrade_stage( $schema )
				|| self::is_v7_application_upgrade_stage( $schema )
				|| self::is_v8_direct_source_proof_upgrade_stage( $schema, $v8_schema )
				|| self::is_clean_empty_current_initialization_candidate( $schema );
		}
		if ( self::V8_SCHEMA_VERSION === $marker['schema_version'] ) {
			$proof_upgrade = self::is_v8_direct_source_proof_upgrade_stage( $schema, $v8_schema );
			if ( self::STATUS_READY === $marker['status'] ) {
				return $proof_upgrade;
			}
			// A retained v8 initializing marker still owns only the old
			// v7->v8 empty-application append. It must first reach exact v8
			// ready before the independent v8->v9 proof transition begins.
			return self::is_v7_application_upgrade_stage( $schema )
				|| ( $proof_upgrade && self::current_application_table_empty( $v8_schema ) );
		}
		if ( self::V7_SCHEMA_VERSION === $marker['schema_version'] ) {
			// A v7-ready installation is an exact fifteen-table predecessor;
			// an already-present v8 table is out-of-order pre-marker drift.
			$application_upgrade = self::is_v7_application_upgrade_stage( $schema );
			if ( self::STATUS_READY === $marker['status'] ) {
				return $application_upgrade;
			}
			// A retained v7 initializing marker still represents the old
			// v6->v7 crash boundary. A complete review suffix is resumable
			// only while both then-new tables remain empty; populated reviews
			// become legitimate only after the v7 ready marker existed.
			return ( $application_upgrade && self::current_import_review_tables_empty( $schema ) )
				|| (
					self::is_v3_missing_scan_table_stage( $schema, $v3_schema )
					|| self::is_v5_spool_upgrade_stage( $schema )
					|| self::is_v5_analysis_upgrade_stage( $schema )
					|| self::is_v6_import_review_upgrade_stage( $schema )
				);
		}
		if ( ! in_array( $marker['schema_version'], array( self::V4_SCHEMA_VERSION, self::V5_SCHEMA_VERSION, self::V6_SCHEMA_VERSION ), true ) && 'ready' === $schema['schema_state'] ) {
			// A retained v1-v3 marker may accompany an already-created current
			// surface only while both the formerly appended v6 analysis tables
			// and the newly appended v7 review tables are still empty.
			// Otherwise preflight must not authorize the marker write that
			// apply() would subsequently reject as an ambiguous populated
			// protected surface.
			return self::current_analysis_tables_empty( $schema )
				&& self::current_import_review_tables_empty( $schema )
				&& self::current_application_table_empty( $schema );
		}
		if ( self::V3_SCHEMA_VERSION === $marker['schema_version'] ) {
			if ( 'ready' === $v3_schema['schema_state'] ) {
				return true;
			}
			// A v3 initializing marker with only the final scan table absent
			// is the bounded, known DDL-interruption shape. Other partial
			// v3 surfaces remain repair-required rather than guessed through.
			if ( self::STATUS_INITIALIZING !== $marker['status'] || 'missing' !== ( $v3_schema['tables']['source_scan_entries']['state'] ?? null ) ) {
				return false;
			}
			foreach ( $v3_schema['tables'] as $logical => $table ) {
				if ( 'source_scan_entries' !== $logical && 'ready' !== ( $table['state'] ?? null ) ) {
					return false;
				}
			}
			return true;
		}
		if ( self::V4_SCHEMA_VERSION === $marker['schema_version'] ) {
			if ( self::is_exact_v4_predecessor( $v5_schema ) ) {
				return true;
			}
			return self::STATUS_INITIALIZING === $marker['status'] && self::is_v4_scan_stage( $v5_schema );
		}
		if ( self::V5_SCHEMA_VERSION === $marker['schema_version'] ) {
			$analysis_upgrade = self::is_v5_analysis_upgrade_stage( $schema ) || ( 'ready' === $schema['schema_state'] && self::current_analysis_tables_empty( $schema ) && self::current_import_review_tables_empty( $schema ) && self::current_application_table_empty( $schema ) );
			if ( self::STATUS_READY === $marker['status'] ) {
				return $analysis_upgrade;
			}
			return $analysis_upgrade || self::is_v5_spool_upgrade_stage( $schema ) || self::is_v4_scan_stage( $v5_schema ) || self::is_v3_missing_scan_table_stage( $schema, $v3_schema );
		}
		if ( self::V6_SCHEMA_VERSION === $marker['schema_version'] ) {
			$exact_v6_preimage = 'ready' === $v6_schema['schema_state']
				&& self::is_v6_import_review_upgrade_stage( $schema )
				&& 'missing' === ( $schema['tables']['source_import_reviews']['state'] ?? null )
				&& 'missing' === ( $schema['tables']['source_import_review_entries']['state'] ?? null );
			if ( self::STATUS_READY === $marker['status'] ) {
				// A ready v6 writer may have populated its analysis tables, but
				// no v7 DDL may precede the durable v7 initializing marker.
				return $exact_v6_preimage;
			}
			// An interrupted v5->v6 transition may expose the complete v6
			// declaration only while its then-new analysis tables are empty.
			// Preserve that old crash invariant before advancing to v7.
			return ( $exact_v6_preimage && self::current_analysis_tables_empty( $v6_schema ) ) || self::is_v5_analysis_upgrade_stage( $schema ) || self::is_v5_spool_upgrade_stage( $schema ) || self::is_v4_scan_stage( $v5_schema ) || self::is_v3_missing_scan_table_stage( $schema, $v3_schema );
		}
		// A v1 marker may already accompany a complete v2 surface because a
		// prior marker-only transition was interrupted. Preserve that narrow
		// compatibility case while refusing arbitrary partial schemas.
		if ( 2 === $marker['schema_version'] ) {
			return 'ready' === $previous_schema['schema_state'];
		}
		return 'ready' === $legacy_schema['schema_state'] || 'ready' === $previous_schema['schema_state'];
	}

	/**
	 * Derive a bounded per-site advisory-lock name without exposing the site
	 * table prefix in the lock namespace or any operator-facing report.
	 *
	 * @return string|null
	 */
	private static function lock_name(): ?string {
		global $wpdb;

		if ( ! is_object( $wpdb ) || ! isset( $wpdb->prefix ) || ! is_string( $wpdb->prefix ) || '' === $wpdb->prefix || 1 !== preg_match( '/^[a-z0-9_]+$/i', $wpdb->prefix ) ) {
			return null;
		}

		return self::LOCK_NAME_PREFIX . substr( hash( 'sha256', $wpdb->prefix ), 0, 32 );
	}

	/**
	 * The v3 scan-entry table is upgraded in three finite, restart-safe
	 * shapes. Every other predecessor table must already be exact, both v5
	 * spool tables must be absent, and the raw scan-entry columns/indexes must
	 * match a recognized stage before this predicate grants any DDL. DDL may
	 * implicitly commit, so every shape is reread rather than inferred from
	 * the attempted statement.
	 *
	 * @param array<string,mixed> $schema Current storage-descriptor inspection.
	 * @return bool
	 */
	private static function is_v4_scan_stage( array $schema ): bool {
		$schema = self::historical_schema( $schema );
		$descriptor      = Free_Library_Source_Boundary_Storage::schema_descriptor( self::V5_SCHEMA_VERSION );
		$all_table_names = Free_Library_Source_Boundary_Storage::table_names();
		$table_names     = is_array( $all_table_names ) ? array_intersect_key( $all_table_names, $descriptor['tables'] ) : null;
		if ( ! isset( $schema['tables'], $descriptor['tables'] ) || ! is_array( $schema['tables'] ) || ! is_array( $descriptor['tables'] ) || ! is_array( $table_names ) || array_keys( $schema['tables'] ) !== array_keys( $descriptor['tables'] ) || array_keys( $table_names ) !== array_keys( $descriptor['tables'] ) || ! empty( $schema['extra_tables'] ) || ! empty( $schema['errors'] ) ) {
			return false;
		}
		foreach ( array_slice( array_keys( $descriptor['tables'] ), 0, 9 ) as $logical_name ) {
			if ( 'source_scan_entries' !== $logical_name && 'ready' !== ( $schema['tables'][ $logical_name ]['state'] ?? null ) ) {
				return false;
			}
		}
		if ( 'missing' !== ( $schema['tables']['source_scan_spools']['state'] ?? null ) || 'missing' !== ( $schema['tables']['source_scan_spool_entries']['state'] ?? null ) ) {
			return false;
		}
		$columns = self::scan_entry_columns( $table_names['source_scan_entries'] );
		$indexes = self::scan_entry_indexes( $table_names['source_scan_entries'] );
		if ( null === $columns || null === $indexes ) {
			return false;
		}
		return in_array( self::scan_entry_stage( $columns, $indexes ), array( 'exact_v3', 'v4_backfill_pending', 'v4_index_pending' ), true );
	}

	/**
	 * Re-prove the one retained v3 DDL-prefix checkpoint after its marker may
	 * already have advanced to v7 initializing. All eight preceding v3 tables
	 * must be exact, the final scan-entry table and every appended v5/v6/v7
	 * table must be absent, and no unknown table/error may be present. Predecessor tables
	 * may contain valid rows.
	 *
	 * @param array<string,mixed> $schema Current storage-descriptor inspection.
	 * @param array<string,mixed> $v3_schema Separate storage-v3 checkpoint inspection.
	 * @return bool
	 */
	private static function is_v3_missing_scan_table_stage( array $schema, array $v3_schema ): bool {
		$schema = self::historical_schema( $schema );
		$current_descriptor = Free_Library_Source_Boundary_Storage::schema_descriptor();
		$v3_descriptor      = Free_Library_Source_Boundary_Storage::schema_descriptor( self::V3_SCHEMA_VERSION );
		if ( ! isset( $schema['tables'], $v3_schema['tables'], $current_descriptor['tables'], $v3_descriptor['tables'] ) || ! is_array( $schema['tables'] ) || ! is_array( $v3_schema['tables'] ) || ! is_array( $current_descriptor['tables'] ) || ! is_array( $v3_descriptor['tables'] ) || array_keys( $schema['tables'] ) !== array_keys( $current_descriptor['tables'] ) || array_keys( $v3_schema['tables'] ) !== array_keys( $v3_descriptor['tables'] ) || ! empty( $schema['extra_tables'] ) || ! empty( $schema['errors'] ) || ! empty( $v3_schema['extra_tables'] ) || ! empty( $v3_schema['errors'] ) ) {
			return false;
		}
		foreach ( $v3_schema['tables'] as $logical_name => $table ) {
			$expected = 'source_scan_entries' === $logical_name ? 'missing' : 'ready';
			if ( ( $table['state'] ?? null ) !== $expected ) {
				return false;
			}
		}
		foreach ( $schema['tables'] as $logical_name => $table ) {
			$expected = in_array( $logical_name, array( 'source_scan_entries', 'source_scan_spools', 'source_scan_spool_entries', 'source_scan_entry_analyses', 'source_scan_duplicate_candidates', 'source_import_reviews', 'source_import_review_entries', 'source_import_applications', 'direct_source_delivery_proofs', 'source_retention_cases', 'source_retention_evidence', 'source_retention_reviews', 'managed_blob_cleanup_requests', 'source_version_links', 'source_link_events', 'source_folders', 'source_proposals', 'source_proposal_objects', 'source_apply_reservations', 'source_ignores', 'source_object_analyses', 'source_lookups' ), true ) ? 'missing' : 'ready';
			if ( ( $table['state'] ?? null ) !== $expected ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * The v5 descriptor includes two appended spool tables. An exact v4
	 * predecessor therefore has all original tables ready and neither new
	 * table present; no v5 table is allowed to be silently inferred here.
	 *
	 * @param array<string,mixed> $schema Current storage-descriptor inspection.
	 * @return bool
	 */
	private static function is_exact_v4_predecessor( array $schema ): bool {
		// The v4 preimage has a distinct scan-entry shape; always re-read that
		// addressable descriptor instead of comparing it with the current v7
		// projection supplied by the caller.
		$schema     = self::historical_schema( Free_Library_Source_Boundary_Storage::inspect( self::V4_SCHEMA_VERSION ) );
		$v5_schema  = self::historical_schema( Free_Library_Source_Boundary_Storage::inspect( self::V5_SCHEMA_VERSION ) );
		$descriptor = Free_Library_Source_Boundary_Storage::schema_descriptor( self::V4_SCHEMA_VERSION );
		if ( ! isset( $descriptor['tables'], $schema['tables'], $v5_schema['tables'] ) || ! is_array( $descriptor['tables'] ) || ! is_array( $schema['tables'] ) || ! is_array( $v5_schema['tables'] ) || array_keys( $descriptor['tables'] ) !== array_keys( $schema['tables'] ) || ! empty( $schema['extra_tables'] ) || ! empty( $schema['errors'] ) || ! empty( $v5_schema['extra_tables'] ) || ! empty( $v5_schema['errors'] ) ) {
			return false;
		}
		$names = array_keys( $descriptor['tables'] );
		foreach ( array_slice( $names, 0, 9 ) as $logical_name ) {
			if ( 'ready' !== ( $schema['tables'][ $logical_name ]['state'] ?? null ) ) {
				return false;
			}
		}
		return 'missing' === ( $v5_schema['tables']['source_scan_spools']['state'] ?? null ) && 'missing' === ( $v5_schema['tables']['source_scan_spool_entries']['state'] ?? null );
	}

	/**
	 * An initializing predecessor marker may resume only the ordered v5 spool
	 * prefix over a complete exact v4 surface. The v6 analysis and v7 review
	 * tables must be absent at this stage, and any present spool table must be
	 * exact and empty because no legitimate writer exists during this migration.
	 *
	 * @param array<string,mixed> $schema Current storage-descriptor inspection.
	 * @return bool
	 */
	private static function is_v5_spool_upgrade_stage( array $schema ): bool {
		$schema = self::historical_schema( $schema );
		$descriptor  = Free_Library_Source_Boundary_Storage::schema_descriptor();
		$table_names = Free_Library_Source_Boundary_Storage::table_names();
		if ( ! isset( $descriptor['tables'], $schema['tables'] ) || ! is_array( $descriptor['tables'] ) || ! is_array( $schema['tables'] ) || ! is_array( $table_names ) || array_keys( $descriptor['tables'] ) !== array_keys( $schema['tables'] ) || array_keys( $table_names ) !== array_keys( $descriptor['tables'] ) || ! empty( $schema['extra_tables'] ) || ! empty( $schema['errors'] ) ) {
			return false;
		}
		$names = array_keys( $descriptor['tables'] );
		foreach ( array_slice( $names, 0, 9 ) as $logical_name ) {
			if ( 'ready' !== ( $schema['tables'][ $logical_name ]['state'] ?? null ) ) {
				return false;
			}
		}
		if ( 'missing' !== ( $schema['tables']['source_scan_entry_analyses']['state'] ?? null ) || 'missing' !== ( $schema['tables']['source_scan_duplicate_candidates']['state'] ?? null ) || 'missing' !== ( $schema['tables']['source_import_reviews']['state'] ?? null ) || 'missing' !== ( $schema['tables']['source_import_review_entries']['state'] ?? null ) ) {
			return false;
		}
		if ( 'missing' !== ( $schema['tables']['source_import_applications']['state'] ?? null ) || self::retention_suffix_present( $schema ) ) {
			return false;
		}
		$seen_missing = false;
		$has_missing  = false;
		foreach ( array_slice( $names, 9, 2 ) as $logical_name ) {
			$state = $schema['tables'][ $logical_name ]['state'] ?? null;
			if ( 'missing' === $state ) {
				$seen_missing = true;
				$has_missing  = true;
				continue;
			}
			if ( 'ready' !== $state || $seen_missing || true !== self::current_initialization_table_empty( $table_names[ $logical_name ] ) ) {
				return false;
			}
		}
		return $has_missing;
	}

	/**
	 * An initializing v5 marker may resume only the ordered appended-analysis
	 * prefix over an exact eleven-table v5 surface. The predecessor may carry
	 * legitimate rows; each newly present analysis table must nevertheless be
	 * exact and empty.
	 *
	 * @param array<string,mixed> $schema Current storage-descriptor inspection.
	 * @return bool
	 */
	private static function is_v5_analysis_upgrade_stage( array $schema ): bool {
		$schema = self::historical_schema( $schema );
		$descriptor  = Free_Library_Source_Boundary_Storage::schema_descriptor();
		$table_names = Free_Library_Source_Boundary_Storage::table_names();
		if ( ! isset( $descriptor['tables'], $schema['tables'] ) || ! is_array( $descriptor['tables'] ) || ! is_array( $schema['tables'] ) || ! is_array( $table_names ) || array_keys( $descriptor['tables'] ) !== array_keys( $schema['tables'] ) || array_keys( $table_names ) !== array_keys( $descriptor['tables'] ) || ! empty( $schema['extra_tables'] ) || ! empty( $schema['errors'] ) ) {
			return false;
		}
		$names = array_keys( $descriptor['tables'] );
		foreach ( array_slice( $names, 0, 11 ) as $logical_name ) {
			if ( 'ready' !== ( $schema['tables'][ $logical_name ]['state'] ?? null ) ) {
				return false;
			}
		}
		$seen_missing = false;
		$has_missing  = false;
		foreach ( array_slice( $names, 11, 2 ) as $logical_name ) {
			$state = $schema['tables'][ $logical_name ]['state'] ?? null;
			if ( 'missing' === $state ) {
				$seen_missing = true;
				$has_missing  = true;
				continue;
			}
			if ( 'ready' !== $state || $seen_missing || true !== self::current_initialization_table_empty( $table_names[ $logical_name ] ) ) {
				return false;
			}
		}
		return $has_missing && 'missing' === ( $schema['tables']['source_import_reviews']['state'] ?? null ) && 'missing' === ( $schema['tables']['source_import_review_entries']['state'] ?? null ) && 'missing' === ( $schema['tables']['source_import_applications']['state'] ?? null ) && ! self::retention_suffix_present( $schema );
	}

	/**
	 * A completed v5 DDL interruption may be promoted only while both
	 * appended tables remain demonstrably empty. The prior v4 tables are
	 * intentionally not constrained because upgrades preserve their rows.
	 *
	 * @param array<string,mixed> $schema Current storage-descriptor inspection.
	 * @return bool
	 */
	private static function current_analysis_tables_empty( array $schema ): bool {
		$table_names = Free_Library_Source_Boundary_Storage::table_names();
		if ( ! is_array( $table_names ) ) {
			return false;
		}
		foreach ( array( 'source_scan_entry_analyses', 'source_scan_duplicate_candidates' ) as $logical_name ) {
			if ( 'ready' !== ( $schema['tables'][ $logical_name ]['state'] ?? null ) || true !== self::current_initialization_table_empty( $table_names[ $logical_name ] ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * An initializing v7 marker may append only the ordered two-table import
	 * review suffix over an exact populated v6 surface. The new tables must
	 * remain empty because no review writer exists at schema-foundation time.
	 *
	 * @param array<string,mixed> $schema Current storage-descriptor inspection.
	 * @return bool
	 */
	private static function is_v6_import_review_upgrade_stage( array $schema ): bool {
		$schema = self::historical_schema( $schema );
		$descriptor  = Free_Library_Source_Boundary_Storage::schema_descriptor();
		$table_names = Free_Library_Source_Boundary_Storage::table_names();
		if ( ! isset( $descriptor['tables'], $schema['tables'] ) || ! is_array( $descriptor['tables'] ) || ! is_array( $schema['tables'] ) || ! is_array( $table_names ) || array_keys( $descriptor['tables'] ) !== array_keys( $schema['tables'] ) || array_keys( $table_names ) !== array_keys( $descriptor['tables'] ) || ! empty( $schema['extra_tables'] ) || ! empty( $schema['errors'] ) ) {
			return false;
		}
		$names = array_keys( $descriptor['tables'] );
		foreach ( array_slice( $names, 0, 13 ) as $logical_name ) {
			if ( 'ready' !== ( $schema['tables'][ $logical_name ]['state'] ?? null ) ) {
				return false;
			}
		}
		$seen_missing = false;
		$has_missing  = false;
		foreach ( array_slice( $names, 13, 2 ) as $logical_name ) {
			$state = $schema['tables'][ $logical_name ]['state'] ?? null;
			if ( 'missing' === $state ) {
				$seen_missing = true;
				$has_missing  = true;
				continue;
			}
			if ( 'ready' !== $state || $seen_missing || true !== self::current_initialization_table_empty( $table_names[ $logical_name ] ) ) {
				return false;
			}
		}
		return $has_missing && 'missing' === ( $schema['tables']['source_import_applications']['state'] ?? null ) && ! self::retention_suffix_present( $schema );
	}

	/**
	 * Reprove both ready import-review tables are empty before recovery promotion.
	 *
	 * @param array<string,mixed> $schema Current storage-descriptor inspection.
	 * @return bool
	 */
	private static function current_import_review_tables_empty( array $schema ): bool {
		$table_names = Free_Library_Source_Boundary_Storage::table_names();
		if ( ! is_array( $table_names ) ) {
			return false;
		}
		foreach ( array( 'source_import_reviews', 'source_import_review_entries' ) as $logical_name ) {
			if ( 'ready' !== ( $schema['tables'][ $logical_name ]['state'] ?? null ) || true !== self::current_initialization_table_empty( $table_names[ $logical_name ] ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * An exact v7 predecessor may advance to v8 only while the new
	 * application table is still absent.  Inspecting the addressable v7
	 * descriptor separately is intentional: the v7 review journal may contain
	 * legitimate rows and must not be mistaken for an empty DDL suffix.
	 *
	 * @param array<string,mixed> $schema Current storage-descriptor inspection.
	 * @return bool
	 */
	private static function is_v7_application_upgrade_stage( array $schema ): bool {
		$descriptor  = Free_Library_Source_Boundary_Storage::schema_descriptor();
		$v7_schema   = self::historical_schema( Free_Library_Source_Boundary_Storage::inspect( self::V7_SCHEMA_VERSION ) );
		$table_names = Free_Library_Source_Boundary_Storage::table_names();
		if ( ! isset( $descriptor['tables'], $schema['tables'], $v7_schema['tables'] ) || ! is_array( $descriptor['tables'] ) || ! is_array( $schema['tables'] ) || ! is_array( $v7_schema['tables'] ) || ! is_array( $table_names ) || array_keys( $descriptor['tables'] ) !== array_keys( $schema['tables'] ) || array_keys( $table_names ) !== array_keys( $descriptor['tables'] ) || ! empty( $schema['extra_tables'] ) || ! empty( $schema['errors'] ) || ! empty( $v7_schema['extra_tables'] ) || ! empty( $v7_schema['errors'] ) ) {
			return false;
		}
		foreach ( $v7_schema['tables'] as $table ) {
			if ( 'ready' !== ( $table['state'] ?? null ) ) {
				return false;
			}
		}
		return 'missing' === ( $schema['tables']['source_import_applications']['state'] ?? null )
			&& 'missing' === ( $schema['tables']['direct_source_delivery_proofs']['state'] ?? null )
			&& ! self::retention_suffix_present( $schema );
	}

	/**
	 * Reprove the ready application relation is empty before recovery promotion.
	 *
	 * @param array<string,mixed> $schema Current storage-descriptor inspection.
	 * @return bool
	 */
	private static function current_application_table_empty( array $schema ): bool {
		$table_names = Free_Library_Source_Boundary_Storage::table_names();
		return is_array( $table_names )
			&& 'ready' === ( $schema['tables']['source_import_applications']['state'] ?? null )
			&& true === self::current_initialization_table_empty( $table_names['source_import_applications'] );
	}

	/**
	 * A proven v8 surface may contain legitimate application rows. It may
	 * advance to v9 only while the new immutable proof relation is absent.
	 *
	 * @param array<string,mixed> $schema Current storage-descriptor inspection.
	 * @param array<string,mixed> $v8_schema Separate storage-v8 application-predecessor inspection.
	 * @return bool
	 */
	private static function is_v8_direct_source_proof_upgrade_stage( array $schema, array $v8_schema ): bool {
		$descriptor  = Free_Library_Source_Boundary_Storage::schema_descriptor();
		$table_names = Free_Library_Source_Boundary_Storage::table_names();
		if ( ! isset( $descriptor['tables'], $schema['tables'], $v8_schema['tables'] ) || ! is_array( $descriptor['tables'] ) || ! is_array( $schema['tables'] ) || ! is_array( $v8_schema['tables'] ) || ! is_array( $table_names ) || array_keys( $descriptor['tables'] ) !== array_keys( $schema['tables'] ) || array_keys( $table_names ) !== array_keys( $descriptor['tables'] ) || ! empty( $schema['extra_tables'] ) || ! empty( $schema['errors'] ) || ! empty( $v8_schema['extra_tables'] ) || ! empty( $v8_schema['errors'] ) ) {
			return false;
		}
		foreach ( $v8_schema['tables'] as $table ) {
			if ( 'ready' !== ( $table['state'] ?? null ) ) {
				return false;
			}
		}
		return 'missing' === ( $schema['tables']['direct_source_delivery_proofs']['state'] ?? null ) && ! self::retention_suffix_present( $schema );
	}

	/**
	 * Reprove the ready immutable-proof relation is empty before recovery promotion.
	 *
	 * @param array<string,mixed> $schema Current storage-descriptor inspection.
	 * @return bool
	 */
	private static function current_direct_source_proof_table_empty( array $schema ): bool {
		$table_names = Free_Library_Source_Boundary_Storage::table_names();
		return is_array( $table_names )
			&& 'ready' === ( $schema['tables']['direct_source_delivery_proofs']['state'] ?? null )
			&& true === self::current_initialization_table_empty( $table_names['direct_source_delivery_proofs'] );
	}

	/**
	 * Detect any observed retention or cleanup-request suffix relation.
	 *
	 * @param array<string,mixed> $schema Current storage-descriptor inspection.
	 * @return bool
	 */
	private static function retention_suffix_present( array $schema ): bool {
		foreach ( array( 'source_retention_cases', 'source_retention_evidence', 'source_retention_reviews', 'managed_blob_cleanup_requests' ) as $logical_name ) {
			if ( 'missing' !== ( $schema['tables'][ $logical_name ]['state'] ?? null ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Reprove the ready retention suffix is empty before recovery promotion.
	 *
	 * @param array<string,mixed> $schema Current storage-descriptor inspection.
	 * @return bool
	 */
	private static function current_retention_tables_empty( array $schema ): bool {
		$table_names = Free_Library_Source_Boundary_Storage::table_names();
		if ( ! is_array( $table_names ) ) {
			return false;
		}
		foreach ( array( 'source_retention_cases', 'source_retention_evidence', 'source_retention_reviews' ) as $logical_name ) {
			if ( 'ready' !== ( $schema['tables'][ $logical_name ]['state'] ?? null ) || true !== self::current_initialization_table_empty( $table_names[ $logical_name ] ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Reprove the ready cleanup-request relation is empty before recovery promotion.
	 *
	 * @param array<string,mixed> $schema Current storage-descriptor inspection.
	 * @return bool
	 */
	private static function current_cleanup_request_table_empty( array $schema ): bool {
		$table_names = Free_Library_Source_Boundary_Storage::table_names();
		return is_array( $table_names )
			&& 'ready' === ( $schema['tables']['managed_blob_cleanup_requests']['state'] ?? null )
			&& true === self::current_initialization_table_empty( $table_names['managed_blob_cleanup_requests'] );
	}

	/**
	 * Detect any observed link-model or object-analysis suffix relation.
	 *
	 * @param array<string,mixed> $schema Current storage-descriptor inspection.
	 * @return bool
	 */
	private static function link_model_suffix_present( array $schema ): bool {
		foreach ( array( 'source_version_links', 'source_link_events', 'source_folders', 'source_proposals', 'source_proposal_objects', 'source_apply_reservations', 'source_ignores', 'source_object_analyses', 'source_lookups' ) as $logical_name ) {
			if ( 'missing' !== ( $schema['tables'][ $logical_name ]['state'] ?? 'missing' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Reprove every new link-model relation is empty before recovery promotion.
	 *
	 * @param array<string,mixed> $schema Current storage-descriptor inspection.
	 * @return bool
	 */
	private static function current_link_model_tables_empty( array $schema ): bool {
		$table_names = Free_Library_Source_Boundary_Storage::table_names();
		if ( ! is_array( $table_names ) ) {
			return false;
		}
		foreach ( array( 'source_version_links', 'source_link_events', 'source_folders', 'source_proposals', 'source_proposal_objects', 'source_apply_reservations', 'source_ignores' ) as $logical_name ) {
			if ( 'ready' !== ( $schema['tables'][ $logical_name ]['state'] ?? null ) || true !== self::current_initialization_table_empty( $table_names[ $logical_name ] ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Project the current inspection back to its earlier view for a stage before
	 * v12 or v14. The two observation tables gain nullable evidence columns and
	 * indexes at v12 and the sources a switch at v14; a historical stage proves
	 * only their earlier shape.
	 *
	 * Against a historical descriptor the additions appear as extra columns and
	 * keys, known only by name; their definitions are then proven against the
	 * current descriptor before the table may count as its earlier shape.
	 *
	 * @param array<string,mixed>      $schema  Inspection against the current or a historical descriptor.
	 * @param array<string,mixed>|null $current Current-descriptor inspection, read on demand when omitted.
	 * @return array<string,mixed>
	 */
	private static function historical_schema( array $schema, ?array $current = null ): array {
		$added = array(
			'catalogue_sources'    => array( array( 'lookups' ), array() ),
			'source_objects'       => array( array( 'provider_file_id', 'local_identity', 'sample_fingerprint' ), array( 'source_provider_file', 'source_local_identity', 'source_size_sample' ) ),
			'source_scan_sessions' => array( array( 'active_source_id' ), array( 'active_source' ) ),
		);
		foreach ( $added as $logical_name => $suffix ) {
			$table = $schema['tables'][ $logical_name ] ?? null;
			// Only an InnoDB table may be projected as its historical shape; any other engine stays drift.
			if ( ! is_array( $table ) || 'mismatch' !== ( $table['state'] ?? null ) || 'innodb' !== ( $table['engine'] ?? null ) ) {
				continue;
			}
			if ( array() !== $table['mismatched_indexes'] || ( array() !== $table['mismatched_columns'] && array( 'column_order' ) !== $table['mismatched_columns'] ) || array() !== array_diff( $table['extra_columns'], $suffix[0] ) || array() !== array_diff( $table['extra_indexes'], $suffix[1] ) || array() !== array_diff( $table['missing_columns'], $suffix[0] ) || array() !== array_diff( $table['missing_indexes'], $suffix[1] ) ) {
				continue;
			}
			if ( array() !== $table['extra_columns'] || array() !== $table['extra_indexes'] ) {
				if ( null === $current ) {
					$current = Free_Library_Source_Boundary_Storage::inspect();
				}
				$now = $current['tables'][ $logical_name ] ?? null;
				if ( ! is_array( $now ) || ! in_array( $now['state'] ?? null, array( 'ready', 'mismatch' ), true ) || 'innodb' !== ( $now['engine'] ?? null ) || array() !== ( $now['mismatched_indexes'] ?? null ) || ( array() !== ( $now['mismatched_columns'] ?? null ) && array( 'column_order' ) !== ( $now['mismatched_columns'] ?? null ) ) || array() !== ( $now['extra_columns'] ?? null ) || array() !== ( $now['extra_indexes'] ?? null ) || ! is_array( $now['missing_columns'] ?? null ) || ! is_array( $now['missing_indexes'] ?? null ) || array() !== array_diff( $now['missing_columns'], $suffix[0] ) || array() !== array_diff( $now['missing_indexes'], $suffix[1] ) ) {
					continue;
				}
			}
			$schema['tables'][ $logical_name ] = array(
				'state'              => 'ready',
				'missing_columns'    => array(),
				'extra_columns'      => array(),
				'mismatched_columns' => array(),
				'missing_indexes'    => array(),
				'extra_indexes'      => array(),
				'mismatched_indexes' => array(),
				'engine'             => 'innodb',
			);
		}
		if ( array() === ( $schema['errors'] ?? array() ) && array() === ( $schema['extra_tables'] ?? array() ) ) {
			$all_ready = true;
			foreach ( $schema['tables'] as $table ) {
				if ( ! is_array( $table ) || 'ready' !== ( $table['state'] ?? null ) ) {
					$all_ready = false;
					break;
				}
			}
			if ( $all_ready ) {
				$schema['schema_state'] = 'ready';
			}
		}
		return $schema;
	}

	/**
	 * Re-prove an exact v9 predecessor inside the current descriptor.  The
	 * prefix may resume only under a v10 initializing marker; a v9 ready
	 * marker must have no v10 table at all.
	 *
	 * @param array<string,mixed> $schema Current storage-descriptor inspection.
	 * @param bool                $require_absent_suffix Whether this proof requires the new suffix to remain absent.
	 * @return bool
	 */
	private static function is_v9_retention_upgrade_stage( array $schema, bool $require_absent_suffix ): bool {
		$descriptor    = Free_Library_Source_Boundary_Storage::schema_descriptor();
		$schema = self::historical_schema( $schema );
		$v9_descriptor = Free_Library_Source_Boundary_Storage::schema_descriptor( self::V9_SCHEMA_VERSION );
		$table_names   = Free_Library_Source_Boundary_Storage::table_names();
		if ( ! isset( $descriptor['tables'], $v9_descriptor['tables'], $schema['tables'] ) || ! is_array( $descriptor['tables'] ) || ! is_array( $v9_descriptor['tables'] ) || ! is_array( $schema['tables'] ) || ! is_array( $table_names ) || array_keys( $descriptor['tables'] ) !== array_keys( $schema['tables'] ) || array_keys( $descriptor['tables'] ) !== array_keys( $table_names ) || ! empty( $schema['extra_tables'] ) || ! empty( $schema['errors'] ) ) {
			return false;
		}
		foreach ( array_keys( $v9_descriptor['tables'] ) as $logical_name ) {
			if ( 'ready' !== ( $schema['tables'][ $logical_name ]['state'] ?? null ) ) {
				return false;
			}
		}
		$seen_missing = false;
		$has_missing  = false;
		foreach ( array( 'source_retention_cases', 'source_retention_evidence', 'source_retention_reviews' ) as $logical_name ) {
			$state = $schema['tables'][ $logical_name ]['state'] ?? null;
			if ( 'missing' === $state ) {
				$seen_missing = true;
				$has_missing  = true;
				continue;
			}
			if ( $require_absent_suffix || 'ready' !== $state || $seen_missing || true !== self::current_initialization_table_empty( $table_names[ $logical_name ] ) ) {
				return false;
			}
		}
		return $has_missing && 'missing' === ( $schema['tables']['managed_blob_cleanup_requests']['state'] ?? null ) && ! self::link_model_suffix_present( $schema );
	}

	/**
	 * Re-prove a complete populated-or-empty v10 predecessor before appending
	 * the one empty v11 cleanup-request relation. A v10 ready marker requires
	 * the suffix to be absent; only v11 initializing may resume its exact
	 * empty DDL interruption.
	 *
	 * @param array<string,mixed> $schema Current storage-descriptor inspection.
	 * @param bool                $require_absent_suffix Whether this proof requires the new suffix to remain absent.
	 * @return bool
	 */
	private static function is_v10_cleanup_request_upgrade_stage( array $schema, bool $require_absent_suffix ): bool {
		$descriptor     = Free_Library_Source_Boundary_Storage::schema_descriptor();
		$schema = self::historical_schema( $schema );
		$v10_descriptor = Free_Library_Source_Boundary_Storage::schema_descriptor( self::V10_SCHEMA_VERSION );
		$table_names    = Free_Library_Source_Boundary_Storage::table_names();
		if ( ! isset( $descriptor['tables'], $v10_descriptor['tables'], $schema['tables'] ) || ! is_array( $descriptor['tables'] ) || ! is_array( $v10_descriptor['tables'] ) || ! is_array( $schema['tables'] ) || ! is_array( $table_names ) || array_keys( $descriptor['tables'] ) !== array_keys( $schema['tables'] ) || array_keys( $descriptor['tables'] ) !== array_keys( $table_names ) || ! empty( $schema['extra_tables'] ) || ! empty( $schema['errors'] ) ) {
			return false;
		}
		foreach ( array_keys( $v10_descriptor['tables'] ) as $logical_name ) {
			if ( 'ready' !== ( $schema['tables'][ $logical_name ]['state'] ?? null ) ) {
				return false;
			}
		}
		if ( self::link_model_suffix_present( $schema ) ) {
			return false;
		}
		$state = $schema['tables']['managed_blob_cleanup_requests']['state'] ?? null;
		if ( 'missing' === $state ) {
			return true;
		}
		return ! $require_absent_suffix && 'ready' === $state && self::current_cleanup_request_table_empty( $schema );
	}

	/**
	 * Re-prove a complete populated-or-empty v11 predecessor before appending
	 * the link-model tables and the two observation columns. A v11 ready marker
	 * requires the new suffix to be absent; only v12 initializing may resume a
	 * partially created or already complete empty suffix.
	 *
	 * @param array<string,mixed> $schema Current storage-descriptor inspection.
	 * @param bool                $require_absent_suffix Whether this proof requires the new suffix to remain absent.
	 * @return bool
	 */
	private static function is_v11_link_model_upgrade_stage( array $schema, bool $require_absent_suffix ): bool {
		$descriptor     = Free_Library_Source_Boundary_Storage::schema_descriptor();
		$v11_descriptor = Free_Library_Source_Boundary_Storage::schema_descriptor( self::V11_SCHEMA_VERSION );
		$table_names    = Free_Library_Source_Boundary_Storage::table_names();
		if ( ! isset( $descriptor['tables'], $v11_descriptor['tables'], $schema['tables'] ) || ! is_array( $descriptor['tables'] ) || ! is_array( $v11_descriptor['tables'] ) || ! is_array( $schema['tables'] ) || ! is_array( $table_names ) || array_keys( $descriptor['tables'] ) !== array_keys( $schema['tables'] ) || array_keys( $descriptor['tables'] ) !== array_keys( $table_names ) || ! empty( $schema['extra_tables'] ) || ! empty( $schema['errors'] ) ) {
			return false;
		}
		foreach ( array_keys( $v11_descriptor['tables'] ) as $logical_name ) {
			$table = $schema['tables'][ $logical_name ] ?? null;
			if ( ! is_array( $table ) ) {
				return false;
			}
			if ( 'ready' === ( $table['state'] ?? null ) ) {
				continue;
			}
			$allowed_columns = 'source_objects' === $logical_name
				? array( 'provider_file_id', 'local_identity', 'sample_fingerprint' )
				: ( 'source_scan_sessions' === $logical_name ? array( 'active_source_id' ) : ( 'catalogue_sources' === $logical_name ? array( 'lookups' ) : array() ) );
			$allowed_indexes = 'source_objects' === $logical_name
				? array( 'source_provider_file', 'source_local_identity', 'source_size_sample' )
				: ( 'source_scan_sessions' === $logical_name ? array( 'active_source' ) : array() );
			// A resumed v12 DDL pass may already have added a subset of the
			// declared columns and keys, but never anything else, and the
			// table must already be InnoDB: engine drift is repair work.
			if ( array() === $allowed_columns || 'mismatch' !== ( $table['state'] ?? null ) || 'innodb' !== ( $table['engine'] ?? null ) || array() !== $table['mismatched_indexes'] || ( array() !== $table['mismatched_columns'] && array( 'column_order' ) !== $table['mismatched_columns'] ) || array() !== array_diff( $table['missing_columns'], $allowed_columns ) || array() !== array_diff( $table['missing_indexes'], $allowed_indexes ) || array() !== array_diff( $table['extra_columns'], $allowed_columns ) || array() !== array_diff( $table['extra_indexes'], $allowed_indexes ) ) {
				return false;
			}
		}
		if ( 'missing' !== ( $schema['tables']['source_object_analyses']['state'] ?? null ) || 'missing' !== ( $schema['tables']['source_lookups']['state'] ?? null ) ) {
			return false;
		}
		$seen_missing = false;
		foreach ( array( 'source_version_links', 'source_link_events', 'source_folders', 'source_proposals', 'source_proposal_objects', 'source_apply_reservations', 'source_ignores' ) as $logical_name ) {
			$state = $schema['tables'][ $logical_name ]['state'] ?? null;
			if ( 'missing' === $state ) {
				$seen_missing = true;
				continue;
			}
			if ( $require_absent_suffix || 'ready' !== $state || $seen_missing || true !== self::current_initialization_table_empty( $table_names[ $logical_name ] ) ) {
				return false;
			}
		}
		// Reaching this line means every present suffix table was empty and
		// ordered; a required-absent proof has just verified all are missing.
		return true;
	}

	/**
	 * Re-prove a complete populated-or-empty v12 predecessor before appending
	 * the object-analysis relation. A v12 ready marker requires it to be
	 * absent; only an initializing marker may resume its exact empty DDL.
	 *
	 * @param array<string,mixed> $schema Current storage-descriptor inspection.
	 * @param bool                $require_absent_suffix Whether this proof requires the new suffix to remain absent.
	 * @return bool
	 */
	private static function is_v12_object_analysis_upgrade_stage( array $schema, bool $require_absent_suffix ): bool {
		$schema         = self::historical_schema( $schema );
		$descriptor     = Free_Library_Source_Boundary_Storage::schema_descriptor();
		$v12_descriptor = Free_Library_Source_Boundary_Storage::schema_descriptor( self::V12_SCHEMA_VERSION );
		$table_names    = Free_Library_Source_Boundary_Storage::table_names();
		if ( ! isset( $descriptor['tables'], $v12_descriptor['tables'], $schema['tables'] ) || ! is_array( $descriptor['tables'] ) || ! is_array( $v12_descriptor['tables'] ) || ! is_array( $schema['tables'] ) || ! is_array( $table_names ) || array_keys( $descriptor['tables'] ) !== array_keys( $schema['tables'] ) || array_keys( $descriptor['tables'] ) !== array_keys( $table_names ) || ! empty( $schema['extra_tables'] ) || ! empty( $schema['errors'] ) ) {
			return false;
		}
		foreach ( array_keys( $v12_descriptor['tables'] ) as $logical_name ) {
			if ( 'ready' !== ( $schema['tables'][ $logical_name ]['state'] ?? null ) ) {
				return false;
			}
		}
		if ( 'missing' !== ( $schema['tables']['source_lookups']['state'] ?? null ) ) {
			return false;
		}
		if ( 'missing' === ( $schema['tables']['source_object_analyses']['state'] ?? null ) ) {
			return true;
		}
		return ! $require_absent_suffix && self::current_object_analysis_table_empty( $schema );
	}

	/**
	 * Reprove the ready object-analysis relation is empty before recovery promotion.
	 *
	 * @param array<string,mixed> $schema Current storage-descriptor inspection.
	 * @return bool
	 */
	private static function current_object_analysis_table_empty( array $schema ): bool {
		$table_names = Free_Library_Source_Boundary_Storage::table_names();
		return is_array( $table_names )
			&& 'ready' === ( $schema['tables']['source_object_analyses']['state'] ?? null )
			&& true === self::current_initialization_table_empty( $table_names['source_object_analyses'] );
	}

	/**
	 * Re-prove a complete populated-or-empty v13 predecessor before adding the
	 * lookup switch and its answers. A v13 ready marker requires the answers to
	 * be absent; only an initializing marker may resume their exact empty DDL.
	 *
	 * @param array<string,mixed> $schema Current storage-descriptor inspection.
	 * @param bool                $require_absent_suffix Whether this proof requires the new relation to remain absent.
	 * @return bool
	 */
	private static function is_v13_lookup_upgrade_stage( array $schema, bool $require_absent_suffix ): bool {
		$schema         = self::historical_schema( $schema );
		$descriptor     = Free_Library_Source_Boundary_Storage::schema_descriptor();
		$v13_descriptor = Free_Library_Source_Boundary_Storage::schema_descriptor( self::V13_SCHEMA_VERSION );
		$table_names    = Free_Library_Source_Boundary_Storage::table_names();
		if ( ! isset( $descriptor['tables'], $v13_descriptor['tables'], $schema['tables'] ) || ! is_array( $descriptor['tables'] ) || ! is_array( $v13_descriptor['tables'] ) || ! is_array( $schema['tables'] ) || ! is_array( $table_names ) || array_keys( $descriptor['tables'] ) !== array_keys( $schema['tables'] ) || array_keys( $descriptor['tables'] ) !== array_keys( $table_names ) || ! empty( $schema['extra_tables'] ) || ! empty( $schema['errors'] ) ) {
			return false;
		}
		foreach ( array_keys( $v13_descriptor['tables'] ) as $logical_name ) {
			if ( 'ready' !== ( $schema['tables'][ $logical_name ]['state'] ?? null ) ) {
				return false;
			}
		}
		if ( 'missing' === ( $schema['tables']['source_lookups']['state'] ?? null ) ) {
			return true;
		}
		return ! $require_absent_suffix && self::current_lookup_table_empty( $schema );
	}

	/**
	 * Reprove the ready lookup relation is empty before recovery promotion.
	 *
	 * @param array<string,mixed> $schema Current storage-descriptor inspection.
	 * @return bool
	 */
	private static function current_lookup_table_empty( array $schema ): bool {
		$table_names = Free_Library_Source_Boundary_Storage::table_names();
		return is_array( $table_names )
			&& 'ready' === ( $schema['tables']['source_lookups']['state'] ?? null )
			&& true === self::current_initialization_table_empty( $table_names['source_lookups'] );
	}

	/**
	 * A fresh current-schema apply may crash after any complete table DDL. Its
	 * exact initializing marker may resume only an ordered prefix of verified
	 * current tables followed by missing tables. An arbitrary partial or
	 * non-prefix surface is repair work.
	 *
	 * @param array<string,mixed> $schema Current storage-descriptor inspection.
	 * @return bool
	 */
	private static function is_clean_empty_current_initialization_candidate( array $schema ): bool {
		$descriptor  = Free_Library_Source_Boundary_Storage::schema_descriptor();
		$table_names = Free_Library_Source_Boundary_Storage::table_names();
		if ( ! isset( $descriptor['tables'] ) || ! is_array( $descriptor['tables'] ) || ! is_array( $table_names ) || array_keys( $table_names ) !== array_keys( $descriptor['tables'] ) || ! isset( $schema['tables'] ) || ! is_array( $schema['tables'] ) || array_keys( $schema['tables'] ) !== array_keys( $descriptor['tables'] ) || ! empty( $schema['extra_tables'] ) || ! empty( $schema['errors'] ) ) {
			return false;
		}
		$seen_missing = false;
		foreach ( $schema['tables'] as $logical_name => $table ) {
			$state = is_array( $table ) ? ( $table['state'] ?? null ) : null;
			if ( 'missing' === $state ) {
				$seen_missing = true;
				continue;
			}
			if ( 'ready' !== $state || $seen_missing || true !== self::current_initialization_table_empty( $table_names[ $logical_name ] ) ) {
				return false;
			}
		}
		return $seen_missing;
	}

	/**
	 * Probe exact empty/nonempty table state while preserving an unavailable result.
	 *
	 * @param string $table Descriptor-selected table identifier.
	 * @return bool|null
	 */
	private static function current_initialization_table_empty( string $table ): ?bool {
		global $wpdb;
		if ( ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_var' ) ) {
			return null;
		}
		try {
			$wpdb->last_error = '';
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table identifier comes only from the exact storage descriptor; the fixed bounded probe has no runtime values.
			$value = $wpdb->get_var( "SELECT 1 FROM {$table} LIMIT 1" );
		} catch ( Throwable $exception ) {
			return null;
		}
		if ( ! empty( $wpdb->last_error ) ) {
			return null;
		}
		if ( null === $value ) {
			return true;
		}
		return '1' === (string) $value ? false : null;
	}

	/**
	 * Finish only ADR-0033's exact missing-final-table v3 checkpoint. The
	 * current v5 declaration must not be used here because populated v3
	 * predecessor state is legitimate and the retained v3->v4 transform owns
	 * the scan-entry evolution.
	 *
	 * @param array<string,mixed> $report Phase reproof and write-accounting report.
	 * @return array<string,mixed>
	 */
	private static function apply_missing_v3_scan_table( array $report ): array {
		$sql = Free_Library_Source_Boundary_Storage::schema_sql( self::V3_SCHEMA_VERSION );
		if ( ! is_array( $sql ) || ! isset( $sql['source_scan_entries'] ) ) {
			return self::v4_failure( $report, 'schema_sql_unavailable' );
		}
		try {
			if ( ! function_exists( 'dbDelta' ) ) {
				require_once ABSPATH . 'wp-admin/includes/upgrade.php';
			}
			if ( ! function_exists( 'dbDelta' ) ) {
				return self::v4_failure( $report, 'dbdelta_unavailable' );
			}
			dbDelta( $sql['source_scan_entries'] );
			if ( ! in_array( 'source_scan_entries', $report['writes']['tables'], true ) ) {
				$report['writes']['tables'][] = 'source_scan_entries';
			}
		} catch ( Throwable $exception ) {
			return self::v4_failure( $report, 'ddl_failed' );
		}
		$post_schema = self::historical_schema( Free_Library_Source_Boundary_Storage::inspect( self::V3_SCHEMA_VERSION ) );
		if ( 'ready' !== $post_schema['schema_state'] ) {
			return self::v4_failure( $report, 'schema_verify_failed' );
		}
		return $report;
	}

	/**
	 * Advance only the admitted historical scan-entry checkpoint through its fixed stages.
	 *
	 * @param array<string,mixed> $report Phase reproof and write-accounting report.
	 * @param array<string,mixed> $v3_schema Separate storage-v3 checkpoint inspection.
	 * @return array<string,mixed>
	 */
	private static function apply_v3_to_v4( array $report, array $v3_schema ): array {
		global $wpdb;
		$tables = Free_Library_Source_Boundary_Storage::table_names();
		if ( null === $tables || ! is_object( $wpdb ) || ! method_exists( $wpdb, 'query' ) || ! method_exists( $wpdb, 'prepare' ) ) {
			return self::v4_failure( $report, 'wpdb_unavailable' );
		}
		$table   = $tables['source_scan_entries'];
		$columns = self::scan_entry_columns( $table );
		$indexes = self::scan_entry_indexes( $table );
		if ( null === $columns || null === $indexes ) {
			return self::v4_failure( $report, 'scan_entry_probe_failed' );
		}
		$stage = self::scan_entry_stage( $columns, $indexes );
		if ( 'unknown' === $stage ) {
			return self::v4_failure( $report, 'scan_entry_partial_shape' );
		}
		if ( 'exact_v3' === $stage ) {
			if ( 'ready' !== $v3_schema['schema_state'] || ! self::alter_v3_scan_entries( $table ) ) {
				return self::v4_failure( $report, 'scan_entry_prepare_failed' );
			}
			if ( ! in_array( 'source_scan_entries', $report['writes']['tables'], true ) ) {
				$report['writes']['tables'][] = 'source_scan_entries';
			}
			$columns = self::scan_entry_columns( $table );
			$indexes = self::scan_entry_indexes( $table );
			$stage   = self::scan_entry_stage( $columns, $indexes );
			if ( 'v4_backfill_pending' !== $stage ) {
				return self::v4_failure( $report, 'scan_entry_prepare_readback_failed' );
			}
		}
		if ( in_array( $stage, array( 'v4_backfill_pending', 'v4_index_pending', 'exact_v4' ), true ) ) {
			if ( ! self::ensure_scan_entry_nullable_objects( $table ) ) {
				return self::v4_failure( $report, 'scan_entry_prepare_failed' );
			}
			if ( ! self::backfill_scan_entry_fingerprints( $table ) ) {
				return self::v4_failure( $report, 'scan_entry_backfill_failed' );
			}
			if ( 'exact_v4' !== $stage ) {
				if ( ! self::ensure_scan_entry_index_and_nullability( $table ) ) {
					return self::v4_failure( $report, 'scan_entry_finalize_failed' );
				}
				if ( ! in_array( 'source_scan_entries', $report['writes']['tables'], true ) ) {
					$report['writes']['tables'][] = 'source_scan_entries';
				}
			}
		}
		$post_schema = self::historical_schema( Free_Library_Source_Boundary_Storage::inspect( self::V4_SCHEMA_VERSION ) );
		if ( 'ready' !== $post_schema['schema_state'] ) {
			return self::v4_failure( $report, 'schema_verify_failed' );
		}
		return $report;
	}

	/**
	 * Append the two v5 spool tables only after an exact v4 predecessor or a
	 * known empty appended-table interruption has been proved. The v7 review
	 * append owns the final marker transition.
	 *
	 * @param array<string,mixed> $report Phase reproof and write-accounting report.
	 * @return array<string,mixed>
	 */
	private static function apply_v4_to_v5( array $report ): array {
		$current_schema = Free_Library_Source_Boundary_Storage::inspect();
		if ( ! self::is_v5_spool_upgrade_stage( $current_schema ) ) {
			$report['status']      = 'repair_required';
			$report['phase_state'] = 'repair_required';
			$report['errors'][]    = 'spool_upgrade_shape_mismatch';
			return $report;
		}
		$schema = self::historical_schema( Free_Library_Source_Boundary_Storage::inspect( self::V5_SCHEMA_VERSION ) );
		$sql    = Free_Library_Source_Boundary_Storage::schema_sql( self::V5_SCHEMA_VERSION );
		if ( null === $sql ) {
			return self::v4_failure( $report, 'schema_sql_unavailable' );
		}
		$pending = array();
		foreach ( array( 'source_scan_spools', 'source_scan_spool_entries' ) as $logical_name ) {
			if ( 'missing' === ( $schema['tables'][ $logical_name ]['state'] ?? null ) ) {
				if ( ! isset( $sql[ $logical_name ] ) ) {
					return self::v4_failure( $report, 'schema_sql_unavailable' );
				}
				$pending[ $logical_name ] = $sql[ $logical_name ];
			}
		}
		if ( array() === $pending ) {
			$report['status']      = 'repair_required';
			$report['phase_state'] = 'repair_required';
			$report['errors'][]    = 'spool_upgrade_shape_mismatch';
			return $report;
		}
		try {
			if ( ! function_exists( 'dbDelta' ) ) {
				require_once ABSPATH . 'wp-admin/includes/upgrade.php';
			}
			if ( ! function_exists( 'dbDelta' ) ) {
				return self::v4_failure( $report, 'dbdelta_unavailable' );
			}
			foreach ( $pending as $logical_name => $statement ) {
				dbDelta( $statement );
				$report['writes']['tables'][] = $logical_name;
			}
		} catch ( Throwable $exception ) {
			return self::v4_failure( $report, 'ddl_failed' );
		}
		$post_schema = self::historical_schema( Free_Library_Source_Boundary_Storage::inspect( self::V5_SCHEMA_VERSION ) );
		if ( 'ready' !== $post_schema['schema_state'] ) {
			return self::v4_failure( $report, 'schema_verify_failed' );
		}
		$schema                 = Free_Library_Source_Boundary_Storage::inspect();
		$report['schema_state'] = $schema['schema_state'];
		$report['table_report'] = $schema['tables'];
		return self::apply_v5_to_v6( $report );
	}

	/**
	 * Append the two v6 analysis tables only after an exact v5 prefix or a
	 * known empty appended-table interruption has been proved. The v7 import
	 * review append owns the final marker transition.
	 *
	 * @param array<string,mixed> $report Phase reproof and write-accounting report.
	 * @return array<string,mixed>
	 */
	private static function apply_v5_to_v6( array $report ): array {
		$schema = Free_Library_Source_Boundary_Storage::inspect();
		if ( ! self::is_v5_analysis_upgrade_stage( $schema ) ) {
			$report['status']      = 'repair_required';
			$report['phase_state'] = 'repair_required';
			$report['errors'][]    = 'analysis_upgrade_shape_mismatch';
			return $report;
		}
		$sql = Free_Library_Source_Boundary_Storage::schema_sql();
		if ( null === $sql ) {
			return self::v4_failure( $report, 'schema_sql_unavailable' );
		}
		$pending = array();
		foreach ( array( 'source_scan_entry_analyses', 'source_scan_duplicate_candidates' ) as $logical_name ) {
			if ( 'missing' === ( $schema['tables'][ $logical_name ]['state'] ?? null ) ) {
				if ( ! isset( $sql[ $logical_name ] ) ) {
					return self::v4_failure( $report, 'schema_sql_unavailable' );
				}
				$pending[ $logical_name ] = $sql[ $logical_name ];
			}
		}
		if ( array() === $pending ) {
			$report['status']      = 'repair_required';
			$report['phase_state'] = 'repair_required';
			$report['errors'][]    = 'analysis_upgrade_shape_mismatch';
			return $report;
		}
		try {
			if ( ! function_exists( 'dbDelta' ) ) {
				require_once ABSPATH . 'wp-admin/includes/upgrade.php';
			}
			if ( ! function_exists( 'dbDelta' ) ) {
				return self::v4_failure( $report, 'dbdelta_unavailable' );
			}
			foreach ( $pending as $logical_name => $statement ) {
				dbDelta( $statement );
				$report['writes']['tables'][] = $logical_name;
			}
		} catch ( Throwable $exception ) {
			return self::v4_failure( $report, 'ddl_failed' );
		}
		$post_schema            = self::historical_schema( Free_Library_Source_Boundary_Storage::inspect( self::V6_SCHEMA_VERSION ) );
		$current_schema         = Free_Library_Source_Boundary_Storage::inspect();
		$report['schema_state'] = $current_schema['schema_state'];
		$report['table_report'] = $current_schema['tables'];
		if ( 'ready' !== $post_schema['schema_state'] || ! self::current_analysis_tables_empty( $post_schema ) ) {
			return self::v4_failure( $report, 'schema_verify_failed' );
		}
		return self::apply_v6_to_v7( $report );
	}

	/**
	 * Append the two v7 reviewed-import tables only after an exact v6 prefix
	 * or a known empty ordered interruption has been proved. The v8
	 * application append owns the final marker transition; this stage must
	 * never falsely terminalize a v8 initializing marker.
	 *
	 * @param array<string,mixed> $report Phase reproof and write-accounting report.
	 * @return array<string,mixed>
	 */
	private static function apply_v6_to_v7( array $report ): array {
		$schema = Free_Library_Source_Boundary_Storage::inspect();
		if ( ! self::is_v6_import_review_upgrade_stage( $schema ) ) {
			$report['status']      = 'repair_required';
			$report['phase_state'] = 'repair_required';
			$report['errors'][]    = 'import_review_upgrade_shape_mismatch';
			return $report;
		}
		$sql = Free_Library_Source_Boundary_Storage::schema_sql();
		if ( null === $sql ) {
			return self::v4_failure( $report, 'schema_sql_unavailable' );
		}
		$pending = array();
		foreach ( array( 'source_import_reviews', 'source_import_review_entries' ) as $logical_name ) {
			if ( 'missing' === ( $schema['tables'][ $logical_name ]['state'] ?? null ) ) {
				if ( ! isset( $sql[ $logical_name ] ) ) {
					return self::v4_failure( $report, 'schema_sql_unavailable' );
				}
				$pending[ $logical_name ] = $sql[ $logical_name ];
			}
		}
		if ( array() === $pending ) {
			$report['status']      = 'repair_required';
			$report['phase_state'] = 'repair_required';
			$report['errors'][]    = 'import_review_upgrade_shape_mismatch';
			return $report;
		}
		try {
			if ( ! function_exists( 'dbDelta' ) ) {
				require_once ABSPATH . 'wp-admin/includes/upgrade.php';
			}
			if ( ! function_exists( 'dbDelta' ) ) {
				return self::v4_failure( $report, 'dbdelta_unavailable' );
			}
			foreach ( $pending as $logical_name => $statement ) {
				dbDelta( $statement );
				$report['writes']['tables'][] = $logical_name;
			}
		} catch ( Throwable $exception ) {
			return self::v4_failure( $report, 'ddl_failed' );
		}
		$post_v7_schema         = self::historical_schema( Free_Library_Source_Boundary_Storage::inspect( self::V7_SCHEMA_VERSION ) );
		$post_schema            = Free_Library_Source_Boundary_Storage::inspect();
		$report['schema_state'] = $post_schema['schema_state'];
		$report['table_report'] = $post_schema['tables'];
		if ( 'ready' !== $post_v7_schema['schema_state'] || ! self::current_import_review_tables_empty( $post_schema ) ) {
			return self::v4_failure( $report, 'schema_verify_failed' );
		}
		return self::apply_v7_to_v8( $report );
	}

	/**
	 * Append the v8 application table only after an exact v7 predecessor has
	 * been proved. This helper owns no marker transition: a current v9
	 * transition must separately prove the v8 predecessor before appending its
	 * proof sidecar, while a retained v8 initializing marker is finalized by
	 * the explicit historical-resume branch in apply().
	 *
	 * @param array<string,mixed> $report Phase reproof and write-accounting report.
	 * @return array<string,mixed>
	 */
	private static function apply_v7_to_v8( array $report ): array {
		$schema = Free_Library_Source_Boundary_Storage::inspect();
		if ( ! self::is_v7_application_upgrade_stage( $schema ) ) {
			return self::v4_failure( $report, 'application_upgrade_shape_mismatch' );
		}
		$sql = Free_Library_Source_Boundary_Storage::schema_sql();
		if ( null === $sql || ! isset( $sql['source_import_applications'] ) ) {
			return self::v4_failure( $report, 'schema_sql_unavailable' );
		}
		try {
			if ( ! function_exists( 'dbDelta' ) ) {
				require_once ABSPATH . 'wp-admin/includes/upgrade.php';
			}
			if ( ! function_exists( 'dbDelta' ) ) {
				return self::v4_failure( $report, 'dbdelta_unavailable' );
			}
			dbDelta( $sql['source_import_applications'] );
			$report['writes']['tables'][] = 'source_import_applications';
		} catch ( Throwable $exception ) {
			return self::v4_failure( $report, 'ddl_failed' );
		}
		$post_schema            = Free_Library_Source_Boundary_Storage::inspect();
		$post_v8_schema         = self::historical_schema( Free_Library_Source_Boundary_Storage::inspect( self::V8_SCHEMA_VERSION ) );
		$report['schema_state'] = $post_schema['schema_state'];
		$report['table_report'] = $post_schema['tables'];
		if ( 'ready' !== $post_v8_schema['schema_state'] || ! self::current_application_table_empty( $post_v8_schema ) || 'missing' !== ( $post_schema['tables']['direct_source_delivery_proofs']['state'] ?? null ) || self::retention_suffix_present( $post_schema ) ) {
			return self::v4_failure( $report, 'schema_verify_failed' );
		}
		$marker = self::read_marker();
		if ( 'valid' === $marker['state'] && self::SCHEMA_VERSION === $marker['schema_version'] && self::STATUS_INITIALIZING === $marker['status'] ) {
			return self::apply_v8_to_v9( $report );
		}
		return $report;
	}

	/**
	 * Append the immutable v9 direct-delivery proof relation only after a
	 * separately inspected, complete v8 predecessor. Earlier applications
	 * may be populated; only the newly appended proof table must be empty
	 * before finalizing the v9 marker.
	 *
	 * @param array<string,mixed> $report Phase reproof and write-accounting report.
	 * @return array<string,mixed>
	 */
	private static function apply_v8_to_v9( array $report ): array {
		$schema    = Free_Library_Source_Boundary_Storage::inspect();
		$v8_schema = self::historical_schema( Free_Library_Source_Boundary_Storage::inspect( self::V8_SCHEMA_VERSION ) );
		if ( ! self::is_v8_direct_source_proof_upgrade_stage( $schema, $v8_schema ) ) {
			return self::v4_failure( $report, 'direct_source_proof_upgrade_shape_mismatch' );
		}
		$sql = Free_Library_Source_Boundary_Storage::schema_sql();
		if ( null === $sql || ! isset( $sql['direct_source_delivery_proofs'] ) ) {
			return self::v4_failure( $report, 'schema_sql_unavailable' );
		}
		try {
			if ( ! function_exists( 'dbDelta' ) ) {
				require_once ABSPATH . 'wp-admin/includes/upgrade.php';
			}
			if ( ! function_exists( 'dbDelta' ) ) {
				return self::v4_failure( $report, 'dbdelta_unavailable' );
			}
			dbDelta( $sql['direct_source_delivery_proofs'] );
			$report['writes']['tables'][] = 'direct_source_delivery_proofs';
		} catch ( Throwable $exception ) {
			return self::v4_failure( $report, 'ddl_failed' );
		}
		$post_schema            = Free_Library_Source_Boundary_Storage::inspect();
		$post_v9_schema         = self::historical_schema( Free_Library_Source_Boundary_Storage::inspect( self::V9_SCHEMA_VERSION ) );
		$report['schema_state'] = $post_schema['schema_state'];
		$report['table_report'] = $post_schema['tables'];
		if ( 'ready' !== $post_v9_schema['schema_state'] || ! self::current_direct_source_proof_table_empty( $post_schema ) || ! self::is_v9_retention_upgrade_stage( $post_schema, false ) ) {
			return self::v4_failure( $report, 'schema_verify_failed' );
		}
		return self::apply_v9_to_v10( $report );
	}

	/**
	 * Append ADR-0051's empty retention suffix only after a complete v9
	 * predecessor. v9 tables may contain legitimate application and proof
	 * rows; only the three newly appended tables are required to be empty.
	 *
	 * @param array<string,mixed> $report Phase reproof and write-accounting report.
	 * @return array<string,mixed>
	 */
	private static function apply_v9_to_v10( array $report ): array {
		$schema = Free_Library_Source_Boundary_Storage::inspect();
		if ( ! self::is_v9_retention_upgrade_stage( $schema, false ) ) {
			return self::v4_failure( $report, 'retention_upgrade_shape_mismatch' );
		}
		$sql = Free_Library_Source_Boundary_Storage::schema_sql();
		if ( null === $sql ) {
			return self::v4_failure( $report, 'schema_sql_unavailable' );
		}
		$pending = array();
		foreach ( array( 'source_retention_cases', 'source_retention_evidence', 'source_retention_reviews' ) as $logical_name ) {
			if ( 'missing' === ( $schema['tables'][ $logical_name ]['state'] ?? null ) ) {
				if ( ! isset( $sql[ $logical_name ] ) ) {
					return self::v4_failure( $report, 'schema_sql_unavailable' );
				}
				$pending[ $logical_name ] = $sql[ $logical_name ];
			}
		}
		if ( array() === $pending ) {
			return self::v4_failure( $report, 'retention_upgrade_shape_mismatch' );
		}
		try {
			if ( ! function_exists( 'dbDelta' ) ) {
				require_once ABSPATH . 'wp-admin/includes/upgrade.php';
			}
			if ( ! function_exists( 'dbDelta' ) ) {
				return self::v4_failure( $report, 'dbdelta_unavailable' );
			}
			foreach ( $pending as $logical_name => $statement ) {
				dbDelta( $statement );
				$report['writes']['tables'][] = $logical_name;
			}
		} catch ( Throwable $exception ) {
			return self::v4_failure( $report, 'ddl_failed' );
		}
		$post_schema            = Free_Library_Source_Boundary_Storage::inspect();
		$post_v10_schema        = self::historical_schema( Free_Library_Source_Boundary_Storage::inspect( self::V10_SCHEMA_VERSION ) );
		$report['schema_state'] = $post_schema['schema_state'];
		$report['table_report'] = $post_schema['tables'];
		if ( 'ready' !== $post_v10_schema['schema_state'] || ! self::current_retention_tables_empty( $post_v10_schema ) || ! self::is_v10_cleanup_request_upgrade_stage( $post_schema, false ) ) {
			return self::v4_failure( $report, 'schema_verify_failed' );
		}
		return self::apply_v10_to_v11( $report );
	}

	/**
	 * Append ADR-0054's empty cleanup-request relation after a complete v10
	 * predecessor, verify the exact v11 boundary, and continue with the v12
	 * link-model upgrade that owns the final marker transition.
	 *
	 * @param array<string,mixed> $report Phase reproof and write-accounting report.
	 * @return array<string,mixed>
	 */
	private static function apply_v10_to_v11( array $report ): array {
		$schema = Free_Library_Source_Boundary_Storage::inspect();
		if ( ! self::is_v10_cleanup_request_upgrade_stage( $schema, false ) ) {
			return self::v4_failure( $report, 'cleanup_request_upgrade_shape_mismatch' );
		}
		if ( 'missing' === ( $schema['tables']['managed_blob_cleanup_requests']['state'] ?? null ) ) {
			$sql = Free_Library_Source_Boundary_Storage::schema_sql();
			if ( null === $sql || ! isset( $sql['managed_blob_cleanup_requests'] ) ) {
				return self::v4_failure( $report, 'schema_sql_unavailable' );
			}
			try {
				if ( ! function_exists( 'dbDelta' ) ) {
					require_once ABSPATH . 'wp-admin/includes/upgrade.php';
				}
				if ( ! function_exists( 'dbDelta' ) ) {
					return self::v4_failure( $report, 'dbdelta_unavailable' );
				}
				dbDelta( $sql['managed_blob_cleanup_requests'] );
				$report['writes']['tables'][] = 'managed_blob_cleanup_requests';
			} catch ( Throwable $exception ) {
				return self::v4_failure( $report, 'ddl_failed' );
			}
		}
		$post_schema            = Free_Library_Source_Boundary_Storage::inspect();
		$post_v11_schema        = self::historical_schema( Free_Library_Source_Boundary_Storage::inspect( self::V11_SCHEMA_VERSION ) );
		$report['schema_state'] = $post_schema['schema_state'];
		$report['table_report'] = $post_schema['tables'];
		if ( 'ready' !== $post_v11_schema['schema_state'] || ! self::current_cleanup_request_table_empty( $post_v11_schema ) ) {
			return self::v4_failure( $report, 'schema_verify_failed' );
		}
		return self::apply_v11_to_v12( $report );
	}

	/**
	 * Upgrade the observation columns and append the link-model tables after a
	 * complete v11 predecessor, then continue with the v13 append that owns the
	 * final marker transition.
	 *
	 * @param array<string,mixed> $report Phase reproof and write-accounting report.
	 * @return array<string,mixed>
	 */
	private static function apply_v11_to_v12( array $report ): array {
		$schema = Free_Library_Source_Boundary_Storage::inspect();
		if ( ! self::is_v11_link_model_upgrade_stage( $schema, false ) ) {
			return self::v4_failure( $report, 'link_model_upgrade_shape_mismatch' );
		}
		$sql = Free_Library_Source_Boundary_Storage::schema_sql();
		if ( null === $sql ) {
			return self::v4_failure( $report, 'schema_sql_unavailable' );
		}
		$new_tables = array( 'source_version_links', 'source_link_events', 'source_folders', 'source_proposals', 'source_proposal_objects', 'source_apply_reservations', 'source_ignores' );
		$pending    = array();
		foreach ( array_merge( array( 'source_objects', 'source_scan_sessions' ), $new_tables ) as $logical_name ) {
			$state = $schema['tables'][ $logical_name ]['state'] ?? null;
			$needs = in_array( $logical_name, $new_tables, true ) ? 'missing' === $state : 'ready' !== $state;
			if ( $needs ) {
				if ( ! isset( $sql[ $logical_name ] ) ) {
					return self::v4_failure( $report, 'schema_sql_unavailable' );
				}
				$pending[ $logical_name ] = $sql[ $logical_name ];
			}
		}
		try {
			if ( ! function_exists( 'dbDelta' ) ) {
				require_once ABSPATH . 'wp-admin/includes/upgrade.php';
			}
			if ( ! function_exists( 'dbDelta' ) ) {
				return self::v4_failure( $report, 'dbdelta_unavailable' );
			}
			foreach ( $pending as $logical_name => $statement ) {
				dbDelta( $statement );
				$report['writes']['tables'][] = $logical_name;
				// dbDelta reports a failed statement without throwing. Read each
				// table back before the next one, so an interrupted pass always
				// leaves the ordered prefix that a retry can resume.
				$readback = Free_Library_Source_Boundary_Storage::inspect();
				if ( 'ready' !== ( $readback['tables'][ $logical_name ]['state'] ?? null ) ) {
					$report['schema_state'] = $readback['schema_state'];
					$report['table_report'] = $readback['tables'];
					return self::v4_failure( $report, 'schema_verify_failed' );
				}
			}
		} catch ( Throwable $exception ) {
			$readback               = Free_Library_Source_Boundary_Storage::inspect();
			$report['schema_state'] = $readback['schema_state'];
			$report['table_report'] = $readback['tables'];
			return self::v4_failure( $report, 'ddl_failed' );
		}
		$post_schema            = Free_Library_Source_Boundary_Storage::inspect();
		$report['schema_state'] = $post_schema['schema_state'];
		$report['table_report'] = $post_schema['tables'];
		if ( ! self::is_v12_object_analysis_upgrade_stage( $post_schema, true ) || ! self::current_link_model_tables_empty( $post_schema ) ) {
			return self::v4_failure( $report, 'schema_verify_failed' );
		}
		return self::apply_v12_to_v13( $report );
	}

	/**
	 * Append the empty object-analysis relation after a complete v12
	 * predecessor, then continue with the v14 step that owns the final marker
	 * transition. Link-model rows already present are preserved.
	 *
	 * @param array<string,mixed> $report Phase reproof and write-accounting report.
	 * @return array<string,mixed>
	 */
	private static function apply_v12_to_v13( array $report ): array {
		$schema = Free_Library_Source_Boundary_Storage::inspect();
		if ( ! self::is_v12_object_analysis_upgrade_stage( $schema, false ) ) {
			return self::v4_failure( $report, 'object_analysis_upgrade_shape_mismatch' );
		}
		if ( 'missing' === ( $schema['tables']['source_object_analyses']['state'] ?? null ) ) {
			$sql = Free_Library_Source_Boundary_Storage::schema_sql();
			if ( null === $sql || ! isset( $sql['source_object_analyses'] ) ) {
				return self::v4_failure( $report, 'schema_sql_unavailable' );
			}
			try {
				if ( ! function_exists( 'dbDelta' ) ) {
					require_once ABSPATH . 'wp-admin/includes/upgrade.php';
				}
				if ( ! function_exists( 'dbDelta' ) ) {
					return self::v4_failure( $report, 'dbdelta_unavailable' );
				}
				dbDelta( $sql['source_object_analyses'] );
				$report['writes']['tables'][] = 'source_object_analyses';
			} catch ( Throwable $exception ) {
				$readback               = Free_Library_Source_Boundary_Storage::inspect();
				$report['schema_state'] = $readback['schema_state'];
				$report['table_report'] = $readback['tables'];
				return self::v4_failure( $report, 'ddl_failed' );
			}
		}
		$post_schema            = Free_Library_Source_Boundary_Storage::inspect();
		$report['schema_state'] = $post_schema['schema_state'];
		$report['table_report'] = $post_schema['tables'];
		if ( ! self::is_v13_lookup_upgrade_stage( $post_schema, true ) || ! self::current_object_analysis_table_empty( $post_schema ) ) {
			return self::v4_failure( $report, 'schema_verify_failed' );
		}
		return self::apply_v13_to_v14( $report );
	}

	/**
	 * Give sources their lookup switch and add the empty table of answers after
	 * a complete v13 predecessor, then promote only the exact verified v14
	 * marker. Rows of earlier tables are preserved; every switch starts off.
	 *
	 * @param array<string,mixed> $report Phase reproof and write-accounting report.
	 * @return array<string,mixed>
	 */
	private static function apply_v13_to_v14( array $report ): array {
		$schema = Free_Library_Source_Boundary_Storage::inspect();
		if ( ! self::is_v13_lookup_upgrade_stage( $schema, false ) ) {
			return self::v4_failure( $report, 'lookup_upgrade_shape_mismatch' );
		}
		$sql     = Free_Library_Source_Boundary_Storage::schema_sql();
		$pending = array();
		if ( 'ready' !== ( $schema['tables']['catalogue_sources']['state'] ?? null ) ) {
			$pending[] = 'catalogue_sources';
		}
		if ( 'missing' === ( $schema['tables']['source_lookups']['state'] ?? null ) ) {
			$pending[] = 'source_lookups';
		}
		try {
			if ( ! function_exists( 'dbDelta' ) ) {
				require_once ABSPATH . 'wp-admin/includes/upgrade.php';
			}
			if ( ! function_exists( 'dbDelta' ) ) {
				return self::v4_failure( $report, 'dbdelta_unavailable' );
			}
			foreach ( $pending as $logical_name ) {
				if ( ! isset( $sql[ $logical_name ] ) ) {
					return self::v4_failure( $report, 'schema_sql_unavailable' );
				}
				dbDelta( $sql[ $logical_name ] );
				$report['writes']['tables'][] = $logical_name;
			}
		} catch ( Throwable $exception ) {
			$readback               = Free_Library_Source_Boundary_Storage::inspect();
			$report['schema_state'] = $readback['schema_state'];
			$report['table_report'] = $readback['tables'];
			return self::v4_failure( $report, 'ddl_failed' );
		}
		$post_schema            = Free_Library_Source_Boundary_Storage::inspect();
		$report['schema_state'] = $post_schema['schema_state'];
		$report['table_report'] = $post_schema['tables'];
		if ( 'ready' !== $post_schema['schema_state'] || ! self::current_lookup_table_empty( $post_schema ) ) {
			return self::v4_failure( $report, 'schema_verify_failed' );
		}
		if ( ! self::compare_and_swap_marker( self::STATUS_INITIALIZING, self::STATUS_READY, self::SCHEMA_VERSION, self::SCHEMA_VERSION ) ) {
			return self::v4_failure( $report, 'marker_ready_cas_failed' );
		}
		self::record_option_write( $report );
		$final_marker            = self::read_marker();
		$report['marker_state']  = $final_marker['state'];
		$report['marker_status'] = $final_marker['status'];
		if ( 'valid' !== $final_marker['state'] || self::SCHEMA_VERSION !== $final_marker['schema_version'] || self::STATUS_READY !== $final_marker['status'] ) {
			return self::v4_failure( $report, 'marker_ready_readback_failed' );
		}
		$report['status']      = 'applied';
		$report['phase_state'] = 'applied';
		$report['verified']    = true;
		return $report;
	}

	/**
	 * Retain the phase report and append the finite scan-upgrade failure reason.
	 *
	 * @param array<string,mixed> $report Phase reproof and write-accounting report.
	 * @param string              $error Finite reason appended to the inspection or phase errors.
	 * @return array<string,mixed>
	 */
	private static function v4_failure( array $report, string $error ): array {
		$report['status']      = 'incomplete_retryable';
		$report['phase_state'] = 'repair_required';
		$report['errors'][]    = $error;
		return $report;
	}

	/**
	 * Read native scan-entry column metadata for historical checkpoint reproof.
	 *
	 * @param string $table Descriptor-selected table identifier.
	 * @return array<int,array<string,mixed>>|null
	 */
	private static function scan_entry_columns( string $table ): ?array {
		global $wpdb;
		try {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The private caller supplies only the exact scan-entry table identifier from the verified storage descriptor; SHOW identifiers cannot be value placeholders.
			$rows = $wpdb->get_results( "SHOW COLUMNS FROM {$table}", ARRAY_A );
		} catch ( Throwable $exception ) {
			return null;
		}
		return is_array( $rows ) && empty( $wpdb->last_error ) ? array_values( $rows ) : null;
	}

	/**
	 * Read native scan-entry index metadata for historical checkpoint reproof.
	 *
	 * @param string $table Descriptor-selected table identifier.
	 * @return array<int,array<string,mixed>>|null
	 */
	private static function scan_entry_indexes( string $table ): ?array {
		global $wpdb;
		try {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The private caller supplies only the exact scan-entry table identifier from the verified storage descriptor; SHOW identifiers cannot be value placeholders.
			$rows = $wpdb->get_results( "SHOW INDEX FROM {$table}", ARRAY_A );
		} catch ( Throwable $exception ) {
			return null;
		}
		return is_array( $rows ) && empty( $wpdb->last_error ) ? array_values( $rows ) : null;
	}

	/**
	 * Classify the exact retained scan-entry column and index preimages.
	 *
	 * @param array<int,array<string,mixed>> $columns Native scan-entry column rows.
	 * @param array<int,array<string,mixed>> $indexes Native scan-entry index rows or their projected definitions.
	 * @return string
	 */
	private static function scan_entry_stage( array $columns, array $indexes ): string {
		$names                    = array_map(
			static function ( $row ) {
				return (string) ( $row['Field'] ?? '' );
			},
			$columns
		);
		$v3                       = array( 'id', 'scan_id', 'source_object_id', 'source_object_observation_revision', 'entry_state', 'evidence_fingerprint', 'reason_code', 'created_at' );
		$v4                       = array( 'id', 'scan_id', 'entry_fingerprint', 'source_object_id', 'source_object_observation_revision', 'entry_state', 'evidence_fingerprint', 'reason_code', 'created_at' );
		$v3_indexes               = array(
			'PRIMARY'     => array(
				'unique'  => true,
				'columns' => array( 'id' ),
			),
			'scan_object' => array(
				'unique'  => true,
				'columns' => array( 'scan_id', 'source_object_id' ),
			),
			'object_scan' => array(
				'unique'  => false,
				'columns' => array( 'source_object_id', 'scan_id' ),
			),
		);
		$v4_indexes               = $v3_indexes;
		$v4_indexes['scan_entry'] = array(
			'unique'  => true,
			'columns' => array( 'scan_id', 'entry_fingerprint' ),
		);
		if ( $names === $v3 && self::scan_entry_indexes_match( $indexes, $v3_indexes ) ) {
			return 'exact_v3'; }
		if ( $names !== $v4 ) {
			return 'unknown'; }
		$by_name = array();
		foreach ( $columns as $column ) {
			$by_name[ (string) ( $column['Field'] ?? '' ) ] = $column; }
		$types        = array(
			'id'                                 => 'bigint unsigned',
			'scan_id'                            => 'bigint unsigned',
			'entry_fingerprint'                  => 'char(64)',
			'source_object_id'                   => 'bigint unsigned',
			'source_object_observation_revision' => 'bigint unsigned',
			'entry_state'                        => 'varchar(24)',
			'evidence_fingerprint'               => 'char(64)',
			'reason_code'                        => 'varchar(64)',
			'created_at'                         => 'datetime',
		);
		$defaults     = array(
			'id'                                 => null,
			'scan_id'                            => null,
			'entry_fingerprint'                  => null,
			'source_object_id'                   => null,
			'source_object_observation_revision' => null,
			'entry_state'                        => 'observed',
			'evidence_fingerprint'               => null,
			'reason_code'                        => null,
			'created_at'                         => null,
		);
		$extras       = array_fill_keys( array_keys( $types ), '' );
		$extras['id'] = 'auto_increment';
		foreach ( $types as $field => $type ) {
			$default = array_key_exists( 'Default', $by_name[ $field ] ?? array() ) ? $by_name[ $field ]['Default'] : '__missing__';
			if ( ! isset( $by_name[ $field ] ) || self::normalize_scan_entry_type( $by_name[ $field ]['Type'] ?? null ) !== $type || $default !== $defaults[ $field ] || strtolower( (string) ( $by_name[ $field ]['Extra'] ?? '' ) ) !== $extras[ $field ] ) {
				return 'unknown';
			}
		}
		foreach ( array(
			'id'                   => 'NO',
			'scan_id'              => 'NO',
			'entry_state'          => 'NO',
			'evidence_fingerprint' => 'NO',
			'created_at'           => 'NO',
			'reason_code'          => 'YES',
		) as $field => $nullability ) {
			if ( strtoupper( (string) ( $by_name[ $field ]['Null'] ?? '' ) ) !== $nullability ) {
				return 'unknown'; }
		}
		$nullability  = array(
			strtoupper( (string) ( $by_name['entry_fingerprint']['Null'] ?? '' ) ),
			strtoupper( (string) ( $by_name['source_object_id']['Null'] ?? '' ) ),
			strtoupper( (string) ( $by_name['source_object_observation_revision']['Null'] ?? '' ) ),
		);
		$index_shapes = self::scan_entry_index_shapes( $indexes );
		ksort( $index_shapes );
		ksort( $v3_indexes );
		ksort( $v4_indexes );
		if ( $index_shapes !== $v3_indexes && $index_shapes !== $v4_indexes ) {
			return 'unknown'; }
		$has_scan_entry = isset( $index_shapes['scan_entry'] );
		if ( ! $has_scan_entry && in_array( $nullability, array( array( 'YES', 'NO', 'NO' ), array( 'YES', 'YES', 'NO' ), array( 'YES', 'YES', 'YES' ) ), true ) ) {
			return 'v4_backfill_pending';
		}
		if ( $has_scan_entry && array( 'YES', 'YES', 'YES' ) === $nullability ) {
			return 'v4_index_pending';
		}
		return $has_scan_entry && array( 'NO', 'YES', 'YES' ) === $nullability ? 'exact_v4' : 'unknown';
	}

	/**
	 * Project native scan-entry index rows into ordered unique/nonunique definitions.
	 *
	 * @param array<int,array<string,mixed>> $indexes Native scan-entry index rows or their projected definitions.
	 * @return array<string,array<string,mixed>>
	 */
	private static function scan_entry_index_shapes( array $indexes ): array {
		$shapes = array();
		foreach ( $indexes as $index ) {
			$name       = (string) ( $index['Key_name'] ?? '' );
			$column     = (string) ( $index['Column_name'] ?? '' );
			$sequence   = (int) ( $index['Seq_in_index'] ?? 0 );
			$non_unique = (string) ( $index['Non_unique'] ?? '' );
			if ( '' === $name || '' === $column || $sequence < 1 || ! in_array( $non_unique, array( '0', '1' ), true ) ) {
				return array(); }
			foreach ( array( 'Sub_part', 'Index_type', 'Collation', 'Visible', 'Ignored' ) as $field ) {
				if ( array_key_exists( $field, $index ) ) {
					$value = $index[ $field ];
					if ( 'Sub_part' === $field && null !== $value && '' !== (string) $value ) {
						return array(); }
					if ( 'Index_type' === $field && '' !== (string) $value && 'BTREE' !== strtoupper( (string) $value ) ) {
						return array(); }
					if ( 'Collation' === $field && '' !== (string) $value && 'A' !== strtoupper( (string) $value ) ) {
						return array(); }
					if ( 'Visible' === $field && '' !== (string) $value && 'YES' !== strtoupper( (string) $value ) ) {
						return array(); }
					if ( 'Ignored' === $field && '' !== (string) $value && 'NO' !== strtoupper( (string) $value ) ) {
						return array(); }
				}
			}
			if ( isset( $shapes[ $name ]['columns'][ $sequence ] ) ) {
				return array(); }
			if ( ! isset( $shapes[ $name ] ) ) {
				$shapes[ $name ] = array(
					'unique'  => '0' === $non_unique,
					'columns' => array(),
				); }
			if ( ( '0' === $non_unique ) !== $shapes[ $name ]['unique'] ) {
				return array(); }
			$shapes[ $name ]['columns'][ $sequence ] = $column;
		}
		foreach ( $shapes as &$shape ) {
			ksort( $shape['columns'] );
			$shape['columns'] = array_values( $shape['columns'] ); }
		unset( $shape );
		return $shapes;
	}

	/**
	 * Compare observed scan-entry indexes with the exact migration-owned definitions.
	 *
	 * @param array<int,array<string,mixed>>    $indexes Native scan-entry index rows or their projected definitions.
	 * @param array<string,array<string,mixed>> $expected Exact migration-owned index definitions.
	 * @return bool
	 */
	private static function scan_entry_indexes_match( array $indexes, array $expected ): bool {
		$actual = self::scan_entry_index_shapes( $indexes );
		ksort( $actual );
		ksort( $expected );
		return $actual === $expected;
	}

	/**
	 * Normalize historical scan-entry type spelling for exact stage comparison.
	 *
	 * @param mixed $type Retained scan-entry column type.
	 * @return string
	 */
	private static function normalize_scan_entry_type( $type ): string {
		$type       = strtolower( trim( (string) $type ) );
		$type       = preg_replace( '/\b(bigint|tinyint|smallint|mediumint|int)\(\d+\)/', '$1', $type );
		$normalized = preg_replace( '/\s+/', ' ', (string) $type );
		return is_string( $normalized ) ? $normalized : '';
	}

	/**
	 * Apply only the fixed scan-entry alterations admitted by the historical stage.
	 *
	 * @param string $table Descriptor-selected table identifier.
	 * @return bool
	 */
	private static function alter_v3_scan_entries( string $table ): bool {
		global $wpdb;
		$queries = array(
			"ALTER TABLE {$table} ADD COLUMN entry_fingerprint CHAR(64) DEFAULT NULL AFTER scan_id",
			"ALTER TABLE {$table} MODIFY source_object_id BIGINT UNSIGNED DEFAULT NULL",
			"ALTER TABLE {$table} MODIFY source_object_observation_revision BIGINT UNSIGNED DEFAULT NULL",
		);
		foreach ( $queries as $query ) {
			try {
				$wpdb->last_error = '';
                // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Each statement is constructed above from the exact scan-entry table identifier and a closed migration-owned DDL suffix; no runtime value is interpolated.
				$wpdb->query( $query );
			} catch ( Throwable $exception ) {
				return false;
			}
			if ( ! empty( $wpdb->last_error ) ) {
				return false; }
		}
		return true;
	}

	/**
	 * Backfill bounded scan-entry batches after reproof of their retained identities.
	 *
	 * @param string $table Descriptor-selected table identifier.
	 * @return bool
	 */
	private static function backfill_scan_entry_fingerprints( string $table ): bool {
		global $wpdb;
		$last_id = 0;
		while ( true ) {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- Both identifiers come from the exact storage descriptor; the cursor and bounded batch size are prepared as values.
			$query = $wpdb->prepare( "SELECT e.id, e.scan_id, e.entry_fingerprint, e.source_object_id, e.source_object_observation_revision, e.entry_state, e.evidence_fingerprint, e.reason_code, e.created_at, o.object_uuid FROM {$table} e LEFT JOIN " . Free_Library_Source_Boundary_Storage::table_names()['source_objects'] . ' o ON o.id = e.source_object_id WHERE e.id > %d ORDER BY e.id ASC LIMIT %d', $last_id, self::SCAN_BACKFILL_BATCH_SIZE );
			try {
				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The value-bearing statement is prepared immediately above; only storage-descriptor identifiers remain literal.
				$rows = $wpdb->get_results( $query, ARRAY_A );
			} catch ( Throwable $exception ) {
				return false; }
			if ( ! is_array( $rows ) || ! empty( $wpdb->last_error ) ) {
				return false; }
			if ( array() === $rows ) {
				return true; }
			foreach ( $rows as $row ) {
				$id          = self::positive_int( $row['id'] ?? null );
				$scan_id     = self::positive_int( $row['scan_id'] ?? null );
				$object_id   = self::positive_int( $row['source_object_id'] ?? null );
				$revision    = self::positive_int( $row['source_object_observation_revision'] ?? null );
				$object_uuid = $row['object_uuid'] ?? null;
				if ( null === $id || null === $scan_id || null === $object_id || null === $revision || 'observed' !== ( $row['entry_state'] ?? null ) || ! self::valid_fingerprint( $row['evidence_fingerprint'] ?? null ) || null !== ( $row['reason_code'] ?? null ) || ! self::valid_timestamp( $row['created_at'] ?? null ) || ! self::valid_uuid( $object_uuid ) ) {
					return false; }
				$fingerprint = self::entry_fingerprint( $object_uuid );
				$existing    = $row['entry_fingerprint'] ?? null;
				if ( null !== $existing && ( ! self::valid_fingerprint( $existing ) || ! hash_equals( $existing, $fingerprint ) ) ) {
					return false; }
				if ( null === $existing ) {
                    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table identifier is the exact scan-entry descriptor; fingerprint and row identity are prepared as values.
					$update = $wpdb->prepare( "UPDATE {$table} SET entry_fingerprint = %s WHERE id = %d AND entry_fingerprint IS NULL", $fingerprint, $id );
					try {
						$wpdb->last_error = '';
						// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The update is prepared immediately above and contains no unbound runtime values.
						$result = $wpdb->query( $update );
					} catch ( Throwable $exception ) {
						return false; }
					if ( false === $result || ! empty( $wpdb->last_error ) ) {
						return false; }
				}
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table identifier is the exact scan-entry descriptor; the row identity is prepared as a value.
				$readback = $wpdb->prepare( "SELECT entry_fingerprint FROM {$table} WHERE id = %d LIMIT 1", $id );
				try {
					// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The readback is prepared immediately above and contains no unbound runtime values.
					$check = $wpdb->get_row( $readback, ARRAY_A );
				} catch ( Throwable $exception ) {
					return false; }
				if ( ! is_array( $check ) || ! hash_equals( $fingerprint, (string) ( $check['entry_fingerprint'] ?? '' ) ) ) {
					return false; }
				$duplicate = self::duplicate_scan_entry_identity( $table, $scan_id, $fingerprint, $id );
				if ( null === $duplicate || $duplicate ) {
					return false; }
				$last_id = $id;
			}
			if ( count( $rows ) < self::SCAN_BACKFILL_BATCH_SIZE ) {
				return true; }
		}
	}

	/**
	 * Apply the closed nullable-object column changes to the scan-entry relation.
	 *
	 * @param string $table Descriptor-selected table identifier.
	 * @return bool
	 */
	private static function ensure_scan_entry_nullable_objects( string $table ): bool {
		global $wpdb;
		$columns = self::scan_entry_columns( $table );
		if ( null === $columns ) {
			return false; }
		$by_name = array();
		foreach ( $columns as $column ) {
			$by_name[ (string) ( $column['Field'] ?? '' ) ] = $column; }
		foreach ( array( 'source_object_id', 'source_object_observation_revision' ) as $field ) {
			if ( 'YES' === strtoupper( (string) ( $by_name[ $field ]['Null'] ?? '' ) ) ) {
				continue; }
			try {
				$wpdb->last_error = '';
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table is the exact scan-entry descriptor and the column is selected from the closed two-member migration list above.
				$wpdb->query( "ALTER TABLE {$table} MODIFY {$field} BIGINT UNSIGNED DEFAULT NULL" );
			} catch ( Throwable $exception ) {
				return false; }
			if ( ! empty( $wpdb->last_error ) ) {
				return false; }
		}
		return true;
	}

	/**
	 * Probe conflicting scan-entry identity without treating a failed read as absence.
	 *
	 * @param string $table Descriptor-selected table identifier.
	 * @param int    $scan_id Recorded scan identity.
	 * @param string $fingerprint Canonical entry fingerprint being checked.
	 * @param int    $entry_id Current scan-entry identity being checked for conflict.
	 * @return bool|null
	 */
	private static function duplicate_scan_entry_identity( string $table, int $scan_id, string $fingerprint, int $entry_id ): ?bool {
		global $wpdb;
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table identifier is the exact scan-entry descriptor; all row identity values are prepared.
		$query = $wpdb->prepare( "SELECT id FROM {$table} WHERE scan_id = %d AND entry_fingerprint = %s AND id <> %d ORDER BY id ASC LIMIT 1", $scan_id, $fingerprint, $entry_id );
		try {
			$wpdb->last_error = '';
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The bounded duplicate probe is prepared immediately above and contains no unbound runtime values.
			$row = $wpdb->get_row( $query, ARRAY_A );
		} catch ( Throwable $exception ) {
			return null;
		}
		if ( ! empty( $wpdb->last_error ) ) {
			return null;
		}
		if ( null === $row ) {
			return false;
		}
		return is_array( $row ) && self::positive_int( $row['id'] ?? null ) !== $entry_id ? true : null;
	}

	/**
	 * Finish the fixed unique identity index and non-null fingerprint transition.
	 *
	 * @param string $table Descriptor-selected table identifier.
	 * @return bool
	 */
	private static function ensure_scan_entry_index_and_nullability( string $table ): bool {
		global $wpdb;
		$indexes = self::scan_entry_indexes( $table );
		if ( null === $indexes ) {
			return false; }
		$has_scan_entry = false;
		foreach ( $indexes as $index ) {
			if ( 'scan_entry' === (string) ( $index['Key_name'] ?? '' ) ) {
				$has_scan_entry = true;
				break; }
		}
		if ( ! $has_scan_entry ) {
			try {
				$wpdb->last_error = '';
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table identifier is the exact scan-entry descriptor and the DDL suffix is migration-owned and constant.
				$wpdb->query( "ALTER TABLE {$table} ADD UNIQUE KEY scan_entry (scan_id, entry_fingerprint)" );
			} catch ( Throwable $exception ) {
				return false; }
			if ( ! empty( $wpdb->last_error ) ) {
				return false; }
		}
		try {
			$wpdb->last_error = '';
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table identifier is the exact scan-entry descriptor and the DDL suffix is migration-owned and constant.
			$wpdb->query( "ALTER TABLE {$table} MODIFY entry_fingerprint CHAR(64) NOT NULL" );
		} catch ( Throwable $exception ) {
			return false; }
		return empty( $wpdb->last_error );
	}

	/**
	 * Derive the domain-separated entry fingerprint from its durable source-object UUID.
	 *
	 * @param string $object_uuid Durable source-object UUID used for domain-separated entry identity.
	 * @return string
	 */
	private static function entry_fingerprint( string $object_uuid ): string {
		// Domain-separated and deterministically backfillable from the durable
		// source-object UUID.
		return hash( 'sha256', "free-library/source-scan-entry/v1\0{$object_uuid}" );
	}

	/**
	 * Validate the UUID spelling admitted from retained scan data.
	 *
	 * @param mixed $value UUID value from retained scan data.
	 * @return bool
	 */
	private static function valid_uuid( $value ): bool {
		return is_string( $value ) && strtolower( $value ) === $value && 1 === preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $value );
	}

	/**
	 * Require the retained lowercase hexadecimal fingerprint spelling.
	 *
	 * @param mixed $value Stored fingerprint spelling.
	 * @return bool
	 */
	private static function valid_fingerprint( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $value );
	}

	/**
	 * Validate the recorded timestamp before migration backfill writes.
	 *
	 * @param mixed $value Stored timestamp spelling.
	 * @return bool
	 */
	private static function valid_timestamp( $value ): bool {
		if ( ! is_string( $value ) || 1 !== preg_match( '/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D', $value ) ) {
			return false;
		}
		try {
			$date = DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $value, new DateTimeZone( 'UTC' ) );
		} catch ( Throwable $exception ) {
			return false;
		}
		$errors = DateTimeImmutable::getLastErrors();
		return false !== $date && ( false === $errors || ( 0 === $errors['warning_count'] && 0 === $errors['error_count'] ) ) && $date->format( 'Y-m-d H:i:s' ) === $value;
	}

	/**
	 * Admit a positive native or short decimal-text identity, otherwise returning null.
	 *
	 * @param mixed $value Native or database-text identity.
	 * @return int|null
	 */
	private static function positive_int( $value ): ?int {
		if ( is_int( $value ) && $value > 0 ) {
			return $value; }
		if ( is_string( $value ) && 1 === preg_match( '/^[1-9][0-9]*$/D', $value ) && strlen( $value ) < 17 ) {
			return (int) $value; }
		return null;
	}

	/**
	 * Resolve the permitted initializing-marker transition and record its option writes.
	 *
	 * @param array<string,mixed> $marker Decoded private marker observation, including absence and uncertainty.
	 * @param string              $schema_state Observed schema state constraining the marker transition.
	 * @param array<string,mixed> $report Phase reproof and write-accounting report.
	 * @return bool
	 */
	private static function ensure_initializing_marker( array $marker, string $schema_state, array &$report ): bool {
		if ( 'valid' === $marker['state'] && self::STATUS_INITIALIZING === $marker['status'] ) {
			if ( self::SCHEMA_VERSION === $marker['schema_version'] ) {
				return true;
			}
			if ( ! in_array( $marker['schema_version'], array( self::LEGACY_SCHEMA_VERSION, 2, self::V3_SCHEMA_VERSION, self::V4_SCHEMA_VERSION, self::V5_SCHEMA_VERSION, self::V6_SCHEMA_VERSION, self::V7_SCHEMA_VERSION, self::V8_SCHEMA_VERSION, self::V9_SCHEMA_VERSION, self::V10_SCHEMA_VERSION, self::V11_SCHEMA_VERSION, self::V12_SCHEMA_VERSION, self::V13_SCHEMA_VERSION ), true ) || ! self::compare_and_swap_marker( self::STATUS_INITIALIZING, self::STATUS_INITIALIZING, $marker['schema_version'], self::SCHEMA_VERSION ) ) {
				$report['errors'][] = 'marker_initializing_cas_failed';
				return false;
			}
			$report['writes']['options'][] = self::OPTION_NAME;
			return true;
		}
		if ( 'valid' === $marker['state'] && self::STATUS_READY === $marker['status'] ) {
			if ( self::SCHEMA_VERSION === $marker['schema_version'] && ( 'ready' === $schema_state || 'unavailable' === $schema_state ) ) {
				return false;
			}
			if ( ! self::compare_and_swap_marker( self::STATUS_READY, self::STATUS_INITIALIZING, $marker['schema_version'], self::SCHEMA_VERSION ) ) {
				$report['errors'][] = 'marker_initializing_cas_failed';
				return false;
			}
			$report['writes']['options'][] = self::OPTION_NAME;
			return true;
		}
		if ( 'absent' !== $marker['state'] ) {
			return false;
		}
		if ( 'absent' !== $schema_state || ! self::insert_initializing_marker() ) {
			$report['errors'][] = 'marker_initializing_insert_failed';
			return false;
		}
		$report['writes']['options'][] = self::OPTION_NAME;
		return true;
	}

	/**
	 * Build the exact private marker payload for a selected version and status.
	 *
	 * @param string $status Finite phase status or exact marker lifecycle status.
	 * @param int    $version Exact marker schema version to serialize.
	 * @return array<string,int|string>
	 */
	private static function marker_payload( string $status, int $version = self::SCHEMA_VERSION ): array {
		return array(
			'schema_version'        => $version,
			'target_schema_version' => $version,
			'status'                => $status,
		);
	}

	/**
	 * Record the fixed marker option once in the phase write census.
	 *
	 * @param array<string,mixed> $report Phase reproof and write-accounting report.
	 * @return void
	 */
	private static function record_option_write( array &$report ): void {
		if ( ! in_array( self::OPTION_NAME, $report['writes']['options'], true ) ) {
			$report['writes']['options'][] = self::OPTION_NAME;
		}
	}

	/**
	 * Attempt absent-marker insertion and reprove the exact resulting marker.
	 *
	 * @return bool
	 */
	private static function insert_initializing_marker(): bool {
		global $wpdb;
		$options = self::options_table();
		if ( null === $options || ! method_exists( $wpdb, 'query' ) || ! method_exists( $wpdb, 'prepare' ) ) {
			return false;
		}
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The options table is the validated fixed WordPress options table; every value remains prepared.
		$query = $wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The options table is the validated fixed WordPress options table; every value remains prepared.
			"INSERT INTO {$options} (option_name, option_value, autoload) VALUES (%s, %s, %s)",
			self::OPTION_NAME,
			serialize( self::marker_payload( self::STATUS_INITIALIZING ) ),
			'no'
		);
		try {
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The INSERT is prepared immediately above with the fixed marker name and serialized value.
			$wpdb->query( $query );
		} catch ( Throwable $exception ) {
			// A duplicate or ambiguous result is resolved only by the exact
			// raw readback below.
		}
		self::invalidate_option_caches();
		$marker = self::read_marker();
		return 'valid' === $marker['state'] && self::SCHEMA_VERSION === $marker['schema_version'] && self::STATUS_INITIALIZING === $marker['status'];
	}

	/**
	 * Attempt the exact serialized marker transition between selected versions and statuses.
	 *
	 * @param string $from_status Exact serialized marker preimage status.
	 * @param string $to_status Exact target marker status.
	 * @param int    $from_version Exact serialized marker preimage version.
	 * @param int    $to_version Exact target marker version.
	 * @return bool
	 */
	private static function compare_and_swap_marker( string $from_status, string $to_status, int $from_version = self::SCHEMA_VERSION, int $to_version = self::SCHEMA_VERSION ): bool {
		global $wpdb;
		$options = self::options_table();
		if ( null === $options || ! method_exists( $wpdb, 'query' ) || ! method_exists( $wpdb, 'prepare' ) ) {
			return false;
		}
		$from = serialize( self::marker_payload( $from_status, $from_version ) );
		$to   = serialize( self::marker_payload( $to_status, $to_version ) );
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The options table is the validated fixed WordPress options table; every value remains prepared.
		$query = $wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The options table is the validated fixed WordPress options table; every value remains prepared.
			"UPDATE {$options} SET option_value = %s WHERE option_name = %s AND BINARY option_value = BINARY %s AND autoload IN ('no', 'off', 'auto-off')",
			$to,
			self::OPTION_NAME,
			$from
		);
		try {
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The CAS is prepared immediately above with exact serialized marker values.
			$wpdb->query( $query );
		} catch ( Throwable $exception ) {
			// Exact raw readback below is authoritative for ambiguous writes.
		}
		self::invalidate_option_caches();
		$marker = self::read_marker();
		return 'valid' === $marker['state'] && $to_status === $marker['status'] && $to_version === $marker['schema_version'];
	}

	/**
	 * Read the private marker while distinguishing absence, invalidity and unavailability.
	 *
	 * @return array{state:string,status:string|null,schema_version:int|null}
	 */
	private static function read_marker(): array {
		global $wpdb;
		$options = self::options_table();
		if ( null === $options || ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_row' ) || ! method_exists( $wpdb, 'prepare' ) ) {
			return array(
				'state'          => 'unavailable',
				'status'         => null,
				'schema_version' => null,
			);
		}
		try {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The options table is the validated fixed WordPress options table; the option name remains prepared.
			$row = $wpdb->get_row(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The options table is the validated fixed WordPress options table; the option name remains prepared.
				$wpdb->prepare( "SELECT option_value, autoload FROM {$options} WHERE option_name = %s LIMIT 1", self::OPTION_NAME ),
				defined( 'ARRAY_A' ) ? ARRAY_A : 'ARRAY_A'
			);
		} catch ( Throwable $exception ) {
			return array(
				'state'          => 'unavailable',
				'status'         => null,
				'schema_version' => null,
			);
		}
		if ( ! empty( $wpdb->last_error ) ) {
			return array(
				'state'          => 'unavailable',
				'status'         => null,
				'schema_version' => null,
			);
		}
		if ( null === $row || array() === $row ) {
			return array(
				'state'          => 'absent',
				'status'         => null,
				'schema_version' => null,
			);
		}
		if ( is_object( $row ) ) {
			$row = get_object_vars( $row );
		}
		if ( ! is_array( $row ) || ! array_key_exists( 'option_value', $row ) || ! array_key_exists( 'autoload', $row ) || ! self::is_non_autoloaded( $row['autoload'] ) ) {
			return array(
				'state'          => 'invalid',
				'status'         => null,
				'schema_version' => null,
			);
		}
		$payload = is_string( $row['option_value'] ) ? @unserialize( $row['option_value'], array( 'allowed_classes' => false ) ) : null;
		if ( ! is_array( $payload ) || array( 'schema_version', 'target_schema_version', 'status' ) !== array_keys( $payload ) || ! in_array( $payload['schema_version'], array( self::LEGACY_SCHEMA_VERSION, 2, self::V3_SCHEMA_VERSION, self::V4_SCHEMA_VERSION, self::V5_SCHEMA_VERSION, self::V6_SCHEMA_VERSION, self::V7_SCHEMA_VERSION, self::V8_SCHEMA_VERSION, self::V9_SCHEMA_VERSION, self::V10_SCHEMA_VERSION, self::V11_SCHEMA_VERSION, self::V12_SCHEMA_VERSION, self::V13_SCHEMA_VERSION, self::SCHEMA_VERSION ), true ) || $payload['schema_version'] !== $payload['target_schema_version'] || ! in_array( $payload['status'], array( self::STATUS_INITIALIZING, self::STATUS_READY ), true ) ) {
			return array(
				'state'          => 'invalid',
				'status'         => null,
				'schema_version' => null,
			);
		}
		if ( serialize( self::marker_payload( $payload['status'], (int) $payload['schema_version'] ) ) !== $row['option_value'] ) {
			return array(
				'state'          => 'invalid',
				'status'         => null,
				'schema_version' => null,
			);
		}
		return array(
			'state'          => 'valid',
			'status'         => $payload['status'],
			'schema_version' => (int) $payload['schema_version'],
		);
	}

	/**
	 * Resolve a valid options-table identifier, or retain an unavailable result.
	 *
	 * @return string|null
	 */
	private static function options_table(): ?string {
		global $wpdb;
		if ( ! is_object( $wpdb ) || ! isset( $wpdb->options ) || ! is_string( $wpdb->options ) || '' === $wpdb->options || 1 !== preg_match( '/^[a-z0-9_]+$/i', $wpdb->options ) ) {
			return null;
		}
		return $wpdb->options;
	}

	/**
	 * Recognize the stored non-autoload spellings admitted for private markers.
	 *
	 * @param mixed $autoload Stored marker autoload spelling.
	 * @return bool
	 */
	private static function is_non_autoloaded( mixed $autoload ): bool {
		return is_string( $autoload ) && in_array( strtolower( $autoload ), array( 'no', 'off', 'auto-off' ), true );
	}

	/**
	 * Invalidate the schema-marker entry and aggregate option caches when available.
	 *
	 * @return void
	 */
	private static function invalidate_option_caches(): void {
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( self::OPTION_NAME, 'options' );
			wp_cache_delete( 'alloptions', 'options' );
			wp_cache_delete( 'notoptions', 'options' );
		}
	}
}

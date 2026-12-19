<?php
/**
 * Explicit reconciliation for the historical media and localization migration.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
if ( ! class_exists( 'Free_Library_Transaction_State' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-transaction-state.php';
}

/**
 * Explicit, idempotent 1.7 reconciliation used only by WP-CLI.
 *
 * @phpstan-type DriveAudit array{checked:bool,valid:int,missing:int,errors:array<array<string,mixed>>}
 * @phpstan-type AuditReport array{mode:string,plugin_version:string|null,tables:array<string,bool>,counts:array<string,int|null>,unknown_subtitle_languages:array<array<string,mixed>>,drive:DriveAudit,errors:array<array<string,mixed>>,warnings:array<string>,verified?:bool}
 * @phpstan-type ApplyReport array{mode:string,updated:array<string,int>,errors:array<array<string,mixed>>,warnings:array<string|array<string,mixed>>,drive?:DriveAudit}
 * @phpstan-type EffectCandidate array{expected:array<string,mixed>,canonicalize:bool,playback:bool,legacy:bool}
 * @phpstan-type EffectOutcome array{committed:bool,canonicalized:bool,validated:bool,warning:bool,errors:array<WP_Error>}
 */
class Free_Library_Reconciliation {
	/**
	 * Return only the public audit; exact provider snapshots remain invocation-local.
	 *
	 * @param bool $check_drive Whether the operator requests provider inspection.
	 * @return AuditReport Established public report.
	 */
	public static function preflight( $check_drive = false ) {
		$audit = self::build_reconciliation_audit( $check_drive );
		return $audit['report'];
	}

	/**
	 * Build one contained audit with private schema and provider companions.
	 *
	 * @param bool $check_drive Requested Drive inspection.
	 * @return array{report:AuditReport,drive_claims:array<int,array<string,mixed>>,schema_complete:bool} Public report and private admitted companions.
	 */
	private static function build_reconciliation_audit( $check_drive ) {
		global $wpdb;
		$count_names     = array( 'items', 'versions', 'legacy_youtube_without_version', 'youtube_legacy_conflicts', 'youtube_projection_mismatches', 'invalid_provider_values', 'orphan_versions', 'active_orphan_versions', 'google_drive_versions', 'non_bcp47_item_languages', 'non_bcp47_version_languages', 'unverified_local_video_versions', 'invalid_version_roles', 'duplicate_ready_subtitles', 'noncanonical_ready_subtitles', 'unknown_subtitle_languages' );
		$report          = array(
			'mode'                       => 'preflight',
			'plugin_version'             => defined( 'FREE_LIBRARY_VERSION' ) ? FREE_LIBRARY_VERSION : null,
			'tables'                     => array_fill_keys( array( 'item_localizations', 'youtube_caption_bindings', 'youtube_caption_sagas', 'content_languages', 'lms_projection_revisions' ), false ),
			'counts'                     => array_fill_keys( $count_names, null ),
			'unknown_subtitle_languages' => array(),
			'drive'                      => array(
				'checked' => false,
				'valid'   => 0,
				'missing' => 0,
				'errors'  => array(),
			),
			'errors'                     => array(),
			'warnings'                   => array(),
		);
		$query_errors    = array();
		$claims          = array();
		$schema_complete = false;
		try {
			$db        = Free_Library_Database::instance();
			$items     = $db->get_table_name( 'items' );
			$versions  = $db->get_table_name( 'item_versions' );
			$languages = $db->get_table_name( 'content_languages' );
			foreach ( $report['tables'] as $name => $unused ) {
				$table                     = 'lms_projection_revisions' === $name ? $wpdb->prefix . 'free_library_lms_projection_revisions' : $db->get_table_name( $name );
				$report['tables'][ $name ] = self::reconciliation_audit_presence( $table, null, $query_errors );
			}
			$has_items              = self::reconciliation_audit_presence( $items, null, $query_errors );
			$has_item_language      = self::reconciliation_audit_presence( $items, 'language_code', $query_errors );
			$has_legacy_language    = $has_items && self::reconciliation_audit_presence( $items, 'book_language', $query_errors );
			$has_legacy_youtube     = $has_items && self::reconciliation_audit_presence( $items, 'youtube_id', $query_errors );
			$has_playback           = self::reconciliation_audit_presence( $versions, 'playback_compatible', $query_errors );
			$has_readiness          = self::reconciliation_audit_presence( $versions, 'readiness_status', $query_errors );
			$has_timeline           = self::reconciliation_audit_presence( $versions, 'timeline_group', $query_errors );
			$has_source_hash        = self::reconciliation_audit_presence( $versions, 'source_hash', $query_errors );
			$probe_failures         = array_column( $query_errors, 'context' );
			$youtube_storage_absent = $has_items && ! $has_legacy_youtube && ! in_array( 'probe_column_youtube_id', $probe_failures, true );
			$has_new_version_schema = $has_playback && $has_readiness && $has_timeline && $has_source_hash;
			$schema_complete        = $has_item_language && $has_new_version_schema && ! in_array( false, $report['tables'], true );
			$invalid_values         = "LOWER(TRIM(COALESCE(source_value,''))) IN ('','0','null','undefined')";
			$specifications         = array(
				'items'                           => array( 'SELECT COUNT(*) AS issue_count FROM %i', array( $items ), 'count_items', true ),
				'versions'                        => array( 'SELECT COUNT(*) AS issue_count FROM %i', array( $versions ), 'count_versions', true ),
				'invalid_provider_values'         => array( "SELECT COUNT(*) AS issue_count FROM %i WHERE {$invalid_values}", array( $versions ), 'count_invalid_provider_values', true ),
				'orphan_versions'                 => array( 'SELECT COUNT(*) AS issue_count FROM %i v LEFT JOIN %i i ON i.id=v.item_id WHERE v.item_id>0 AND i.id IS NULL', array( $versions, $items ), 'count_orphan_versions', true ),
				'active_orphan_versions'          => array( 'SELECT COUNT(*) AS issue_count FROM %i v LEFT JOIN %i i ON i.id=v.item_id WHERE v.item_id>0 AND i.id IS NULL' . ( $has_readiness ? " AND v.readiness_status!='quarantined'" : '' ), array( $versions, $items ), 'count_active_orphan_versions', ! in_array( 'probe_column_readiness_status', $probe_failures, true ) ),
				'google_drive_versions'           => array( "SELECT COUNT(*) AS issue_count FROM %i WHERE source_type='google_drive' AND LOWER(TRIM(COALESCE(source_value,''))) NOT IN ('','0','null','undefined')", array( $versions ), 'count_google_drive_versions', true ),
				'unverified_local_video_versions' => array( "SELECT COUNT(*) AS issue_count FROM %i WHERE source_type IN ('local_file','media_library_id','google_drive') AND version_role IN ('main','dub') AND playback_compatible=0 AND (LOWER(file_type) IN ('mp4','video/mp4') OR LOWER(original_filename) LIKE '%%.mp4')", array( $versions ), 'count_unverified_local_video_versions', $has_playback ),
				'invalid_version_roles'           => array( "SELECT COUNT(*) AS issue_count FROM %i WHERE version_role NOT IN ('main','dub','subtitle','transcript','translated_document') OR version_role IS NULL OR version_role=''", array( $versions ), 'count_invalid_version_roles', true ),
				'duplicate_ready_subtitles'       => array( "SELECT COUNT(*) AS issue_count FROM (SELECT item_id, timeline_group, language_code FROM %i WHERE version_role='subtitle' AND readiness_status='ready' GROUP BY item_id, timeline_group, language_code HAVING COUNT(*) > 1) duplicate_subtitles", array( $versions ), 'count_duplicate_ready_subtitles', $has_readiness && $has_timeline ),
				'noncanonical_ready_subtitles'    => array( "SELECT COUNT(*) AS issue_count FROM %i WHERE version_role='subtitle' AND readiness_status='ready' AND (COALESCE(source_type,'') != 'local_file' OR LOWER(COALESCE(file_type,'')) != 'text/vtt' OR LOWER(COALESCE(original_filename,'')) NOT LIKE '%%.vtt' OR COALESCE(source_hash,'') = '' OR COALESCE(source_hash,'') = SHA2(CONCAT(COALESCE(source_type,''),':',COALESCE(source_value,'')), 256))", array( $versions ), 'count_noncanonical_ready_subtitles', $has_readiness && $has_source_hash ),
			);
			foreach ( $specifications as $key => $specification ) {
				if ( $specification[3] ) {
					// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Each reviewed fixed specification above supplies its canonical identifiers.
					$sql                      = $wpdb->prepare( $specification[0], ...$specification[1] );
					$report['counts'][ $key ] = self::reconciliation_audit_count( $sql, $query_errors, $specification[2] );
				}
			}
			$youtube_counts   = array(
				'legacy_youtube_without_version' => $has_legacy_youtube ? self::youtube_audit_count(
					function () use ( $wpdb, $items, $versions ) {
						// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Current required audit count is uncached and prepared.
						return $wpdb->query( $wpdb->prepare( "SELECT COUNT(*) AS issue_count FROM %i i WHERE i.youtube_id IS NOT NULL AND LOWER(TRIM(i.youtube_id)) NOT IN ('','0','null','undefined') AND NOT EXISTS (SELECT 1 FROM %i v WHERE v.item_id=i.id AND v.source_type='youtube' AND CAST(v.source_value AS BINARY)=CAST(i.youtube_id AS BINARY))", $items, $versions ) );
					},
					$query_errors,
					'count_legacy_youtube'
				) : ( $youtube_storage_absent ? 0 : null ),
				'youtube_legacy_conflicts'       => $has_new_version_schema && $has_legacy_youtube ? self::youtube_audit_count(
					function () use ( $wpdb, $items, $versions ) {
						// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Current required audit count is uncached and prepared.
						return $wpdb->query( $wpdb->prepare( "SELECT COUNT(*) AS issue_count FROM %i i WHERE i.youtube_id IS NOT NULL AND LOWER(TRIM(i.youtube_id)) NOT IN ('','0','null','undefined') AND EXISTS (SELECT 1 FROM %i v WHERE v.item_id=i.id AND v.source_type='youtube' AND CAST(v.source_value AS BINARY)=CAST(i.youtube_id AS BINARY)) AND NOT EXISTS (SELECT 1 FROM %i eligible WHERE eligible.item_id=i.id AND eligible.source_type='youtube' AND CAST(eligible.source_value AS BINARY)=CAST(i.youtube_id AS BINARY) AND eligible.version_role IN ('main','dub') AND eligible.readiness_status='ready' AND LOWER(TRIM(eligible.source_value)) NOT IN ('','0','null','undefined'))", $items, $versions, $versions ) );
					},
					$query_errors,
					'count_youtube_legacy_conflicts'
				) : ( $has_new_version_schema && $youtube_storage_absent ? 0 : null ),
				'youtube_projection_mismatches'  => $has_new_version_schema && ( $has_legacy_youtube || $youtube_storage_absent ) ? self::youtube_audit_count(
					function () use ( $wpdb, $items, $versions, $has_legacy_youtube ) {
						if ( ! $has_legacy_youtube ) {
							// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Canonical flag audit remains required after proved legacy-column absence.
							return $wpdb->query( $wpdb->prepare( "SELECT COUNT(*) AS issue_count FROM %i i WHERE COALESCE((SELECT NOT(CAST(v.source_type AS BINARY)=CAST('youtube' AS BINARY) AND CAST(v.version_role AS BINARY) IN(CAST('main' AS BINARY),CAST('dub' AS BINARY)) AND CAST(v.readiness_status AS BINARY)=CAST('ready' AS BINARY)) FROM %i v WHERE v.item_id=i.id AND v.source_type='youtube' AND v.version_role IN ('main','dub') AND v.readiness_status='ready' AND LOWER(TRIM(v.source_value)) NOT IN ('','0','null','undefined') ORDER BY v.is_primary DESC,v.id ASC LIMIT 1),0)=1", $items, $versions ) );
						}
						// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Current required audit count is uncached and prepared.
						return $wpdb->query( $wpdb->prepare( "SELECT COUNT(*) AS issue_count FROM %i i WHERE (i.youtube_id IS NOT NULL AND NOT (CAST(i.youtube_id AS BINARY) <=> (SELECT CAST(v.source_value AS BINARY) FROM %i v WHERE v.item_id=i.id AND v.source_type='youtube' AND v.version_role IN ('main','dub') AND v.readiness_status='ready' AND LOWER(TRIM(v.source_value)) NOT IN ('','0','null','undefined') ORDER BY v.is_primary DESC,v.id ASC LIMIT 1))) OR COALESCE((SELECT NOT(CAST(v.source_type AS BINARY)=CAST('youtube' AS BINARY) AND CAST(v.version_role AS BINARY) IN(CAST('main' AS BINARY),CAST('dub' AS BINARY)) AND CAST(v.readiness_status AS BINARY)=CAST('ready' AS BINARY)) FROM %i v WHERE v.item_id=i.id AND v.source_type='youtube' AND v.version_role IN ('main','dub') AND v.readiness_status='ready' AND LOWER(TRIM(v.source_value)) NOT IN ('','0','null','undefined') ORDER BY v.is_primary DESC,v.id ASC LIMIT 1),0)=1", $items, $versions, $versions ) );
					},
					$query_errors,
					'count_youtube_projection_mismatches'
				) : null,
			);
			$report['counts'] = array_merge( $report['counts'], $youtube_counts );
			self::reconciliation_audit_languages( $report, $query_errors, $items, $versions, $languages, $has_item_language, $has_legacy_language, $has_timeline, $has_readiness );
			if ( $report['counts']['unknown_subtitle_languages'] ) {
				$report['warnings'][] = 'Subtitle versions with unknown languages require explicit review and remain non-captionable.';
			}
			if ( $report['counts']['unverified_local_video_versions'] ) {
				$report['warnings'][] = 'Local MP4 rows remain download-only until codec/fast-start validation marks playback_compatible=1.';
			}
			if ( ! $has_new_version_schema ) {
				$report['warnings'][] = 'The additive 1.7 media schema is pending; apply must be run explicitly with --yes.';
			}
			if ( $check_drive && ! $query_errors ) {
				$claims = self::append_drive_audit( $report, $versions, $has_readiness, $query_errors );
			}
		} catch ( Throwable $error ) {
			self::record_query_error( $query_errors, 'audit_setup', 'audit_setup' );
		}
		$report['errors'] = array_values(
			array_map(
				static function ( $error ) {
					unset( $error['_key'] );
					return $error;
				},
				$query_errors
			)
		);
		if ( $report['errors'] ) {
			$report['warnings'][] = 'Database errors made this report incomplete; verification is blocked.';
			$claims               = array();
		}
		return array(
			'report'          => $report,
			'drive_claims'    => $claims,
			'schema_complete' => $schema_complete,
		);
	}

	/**
	 * Admit one uncached prepared audit collection with finite contextual diagnostics.
	 *
	 * @param string                     $sql Reviewed prepared statement.
	 * @param array<array<string,mixed>> $errors Root finite diagnostics.
	 * @param string                     $context Stable read family.
	 * @param bool                       $ids Whether identities are selected.
	 * @param int|null                   $limit Maximum admitted native rows.
	 * @return array<array-key,stdClass>|WP_Error Native admitted rows or finite failure.
	 */
	private static function reconciliation_audit_rows( $sql, &$errors, $context, $ids = true, $limit = null ) {
		global $wpdb;
		$rows = self::youtube_rows(
			static function () use ( $wpdb, $sql ) {
				$wpdb->last_result = array();
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Callers supply only reviewed prepared audit statements; exact native payload proof cannot use cache.
				return $wpdb->query( $sql );
			},
			$context,
			0,
			$limit,
			$ids,
			'reconciliation_failed'
		);
		if ( is_wp_error( $rows ) ) {
			self::record_query_error( $errors, $context, $sql );
		}
		return $rows;
	}

	/**
	 * Prove exact binary table/column presence, including genuine clean absence.
	 *
	 * @param string                     $table Canonical table.
	 * @param string|null                $column Required column, or table presence.
	 * @param array<array<string,mixed>> $errors Root diagnostics.
	 * @return bool Proven presence; uncertainty records a root error.
	 */
	private static function reconciliation_audit_presence( $table, $column, &$errors ) {
		global $wpdb;
		if ( null === $column ) {
			$sql = $wpdb->prepare( 'SELECT TABLE_NAME AS table_name FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND CAST(TABLE_NAME AS BINARY) = CAST(%s AS BINARY)', $table );
		} else {
			$sql = $wpdb->prepare( 'SELECT TABLE_NAME AS table_name,COLUMN_NAME AS column_name FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND CAST(TABLE_NAME AS BINARY) = CAST(%s AS BINARY) AND CAST(COLUMN_NAME AS BINARY) = CAST(%s AS BINARY)', $table, $column );
		}
		$context = null === $column ? 'probe_table_' . $table : 'probe_column_' . $column;
		$rows    = self::reconciliation_audit_rows( $sql, $errors, $context, false, 1 );
		if ( is_wp_error( $rows ) || ! $rows ) {
			return false;
		}
		$fields = get_object_vars( reset( $rows ) );
		if ( ( $fields['table_name'] ?? null ) !== $table || ( null !== $column && ( $fields['column_name'] ?? null ) !== $column ) ) {
			self::record_query_error( $errors, $context, $sql );
			return false;
		}
		return true;
	}

	/**
	 * Count only a complete native single-row canonical COUNT payload.
	 *
	 * @param string                     $sql Prepared count statement.
	 * @param array<array<string,mixed>> $errors Root diagnostics.
	 * @param string                     $context Stable family.
	 * @return int|null Exact count or incomplete family.
	 */
	private static function reconciliation_audit_count( $sql, &$errors, $context ) {
		$rows = self::reconciliation_audit_rows( $sql, $errors, $context, false, 1 );
		if ( is_wp_error( $rows ) ) {
			return null;
		}
		$fields = $rows ? get_object_vars( reset( $rows ) ) : array();
		if ( 1 !== count( $rows ) || ! self::youtube_database_integer( $fields['issue_count'] ?? null ) ) {
			self::record_query_error( $errors, $context, $sql );
			return null;
		}
		return (int) $fields['issue_count'];
	}

	/**
	 * Admit whole language families before normalization/counting, preserving legacy aliases.
	 *
	 * @param AuditReport                $report Public audit.
	 * @param array<array<string,mixed>> $errors Root diagnostics.
	 * @param string                     $items Item table.
	 * @param string                     $versions Version table.
	 * @param string                     $languages Registry.
	 * @param bool                       $item_language Column presence.
	 * @param bool                       $legacy_language Optional legacy column presence.
	 * @param bool                       $timeline Column presence.
	 * @param bool                       $readiness Column presence.
	 * @return void
	 * @throws RuntimeException Internal malformed payload is caught and recorded within this helper.
	 */
	private static function reconciliation_audit_languages( &$report, &$errors, $items, $versions, $languages, $item_language, $legacy_language, $timeline, $readiness ) {
		global $wpdb;
		$item_column      = $item_language ? 'language_code' : 'NULL AS language_code';
		$legacy_column    = $legacy_language ? 'book_language' : 'NULL AS book_language';
		$timeline_column  = $timeline ? 'timeline_group' : "'original' AS timeline_group";
		$readiness_column = $readiness ? 'readiness_status' : "'legacy' AS readiness_status";
		$specifications   = array(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Schema aliases are fixed literal expressions.
			'non_bcp47_item_languages'    => array( $wpdb->prepare( "SELECT id, {$item_column}, {$legacy_column} FROM %i", $items ), 'read_item_languages' ),
			'non_bcp47_version_languages' => array( $wpdb->prepare( 'SELECT id, language_code FROM %i', $versions ), 'read_version_languages' ),
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Schema aliases are fixed literal expressions.
			'unknown_subtitle_languages'  => array( $wpdb->prepare( "SELECT id,item_id,language_code,{$timeline_column},{$readiness_column} FROM %i WHERE version_role='subtitle'", $versions ), 'read_subtitle_languages' ),
		);
		$known          = array();
		$probe_failures = array_column( $errors, 'context' );
		$registry_valid = ! in_array( 'probe_table_' . $languages, $probe_failures, true );
		if ( $report['tables']['content_languages'] ) {
			$sql            = $wpdb->prepare( 'SELECT language_code FROM %i ORDER BY language_code', $languages );
			$rows           = self::reconciliation_audit_rows( $sql, $errors, 'read_language_registry', false );
			$registry_valid = ! is_wp_error( $rows );
			if ( $registry_valid ) {
				foreach ( $rows as $row ) {
					$fields = get_object_vars( $row );
					if ( ! is_string( $fields['language_code'] ?? null ) || '' === $fields['language_code'] || isset( $known[ $fields['language_code'] ] ) ) {
						self::record_query_error( $errors, 'read_language_registry', $sql );
						$registry_valid = false;
						break;
					}
					$known[ $fields['language_code'] ] = true;
				}
			}
		}
		foreach ( $specifications as $key => $specification ) {
			list( $sql, $context ) = $specification;
			if ( ( 'non_bcp47_item_languages' === $key && ( in_array( 'probe_column_language_code', $probe_failures, true ) || in_array( 'probe_column_book_language', $probe_failures, true ) || in_array( 'probe_table_' . $items, $probe_failures, true ) ) ) || ( 'unknown_subtitle_languages' === $key && ( in_array( 'probe_column_timeline_group', $probe_failures, true ) || in_array( 'probe_column_readiness_status', $probe_failures, true ) ) ) ) {
				continue;
			}
			$rows = self::reconciliation_audit_rows( $sql, $errors, $context );
			if ( is_wp_error( $rows ) || ( 'unknown_subtitle_languages' === $key && ! $registry_valid ) ) {
				continue;
			}
			try {
				$admitted = array();
				foreach ( $rows as $row ) {
					$fields = get_object_vars( $row );
					foreach ( 'non_bcp47_item_languages' === $key ? array( 'language_code', 'book_language' ) : array( 'language_code' ) as $field ) {
						if ( ! array_key_exists( $field, $fields ) || ( null !== $fields[ $field ] && ! is_string( $fields[ $field ] ) ) ) {
							throw new RuntimeException( 'Invalid language payload.' );
						}
					}
					if ( 'unknown_subtitle_languages' === $key && ( ! self::youtube_database_integer( $fields['item_id'] ?? null ) || ! is_string( $fields['timeline_group'] ?? null ) || ! is_string( $fields['readiness_status'] ?? null ) ) ) {
						throw new RuntimeException( 'Invalid subtitle payload.' );
					}
					$admitted[] = $fields;
				}
				$count   = 0;
				$unknown = array();
				foreach ( $admitted as $fields ) {
					if ( 'non_bcp47_version_languages' === $key && null === $fields['language_code'] ) {
						continue;
					}
					$input = 'non_bcp47_item_languages' === $key && ! $fields['language_code'] ? $fields['book_language'] : $fields['language_code'];
					/**
					 * Preserve the raw normalizer result until this audit validates it.
					 *
					 * @var mixed $normalized
					 */
					$normalized = free_library_normalize_language_code( $input, 'und' );
					if ( ! is_string( $normalized ) || '' === $normalized ) {
						throw new RuntimeException( 'Invalid normalization.' );
					}
					if ( 'unknown_subtitle_languages' !== $key ) {
						$count += (int) ( $normalized !== (string) $fields['language_code'] );
					} elseif ( 'und' === $normalized || ( $report['tables']['content_languages'] && ! isset( $known[ $normalized ] ) ) ) {
						$unknown[] = array(
							'version_id'       => (int) $fields['id'],
							'item_id'          => (int) $fields['item_id'],
							'language_code'    => $normalized,
							'timeline_group'   => $fields['timeline_group'] ? $fields['timeline_group'] : 'original',
							'readiness_status' => $fields['readiness_status'],
							'reason'           => 'und' === $normalized ? 'language_undetermined' : 'language_not_in_registry',
						);
					}
				}
				$report['counts'][ $key ] = 'unknown_subtitle_languages' === $key ? count( $unknown ) : $count;
				if ( 'unknown_subtitle_languages' === $key ) {
					$report['unknown_subtitle_languages'] = $unknown;
				}
			} catch ( Throwable $error ) {
				self::record_query_error( $errors, $context, $sql );
			}
		}
	}

	/**
	 * Apply the explicit compatibility and localization reconciliation.
	 *
	 * @param bool $check_drive Whether the operator requests provider inspection.
	 * @return ApplyReport Established apply report.
	 */
	public static function apply( $check_drive = false ) {
		global $wpdb;
		$report = array(
			'mode'     => 'apply',
			'updated'  => array(),
			'errors'   => array(),
			'warnings' => array(),
		);
		if ( false !== Free_Library_Transaction_State::is_active( $wpdb ) ) {
			$report['errors'][] = array(
				'code'    => 'reconciliation_transaction_failed',
				'stage'   => 'apply_entry',
				'message' => 'Reconciliation requires a proven idle database connection.',
			);
			return $report;
		}

		try {
			$migration = Free_Library_Migration::run_result();
		} catch ( Throwable $error ) {
			$migration = new WP_Error( 'free_library_migration_failed', 'Free Library migration failed.', array( 'status' => 500 ) );
		}
		if ( true !== $migration ) {
			$report['errors'][] = self::migration_failure_report( $migration );
			return $report;
		}

		// The migration above is the normal repeatable upgrade path: besides
		// creating missing schema it can backfill localization records and
		// item source hashes. This command reaches apply() only after the
		// operator's explicit --yes confirmation, and the row changes below
		// are the reconciliation's own.
		$owned_attempt = false;
		try {
			$db       = Free_Library_Database::instance();
			$items    = $db->get_table_name( 'items' );
			$versions = $db->get_table_name( 'item_versions' );
			// Historical imports alone may inspect the retired physical table.
			$translations    = $wpdb->prefix . 'free_library_item_translations';
			$bindings        = $db->get_table_name( 'youtube_caption_bindings' );
			$languages       = $db->get_table_name( 'content_languages' );
			$known_languages = self::required_reconciliation_languages( $languages );
			if ( is_wp_error( $known_languages ) ) {
				return self::reconciliation_apply_failure( $report, $known_languages );
			}
		} catch ( Throwable $error ) {
			return self::reconciliation_apply_failure( $report, self::reconciliation_error( 'reconciliation_failed', 'preparation' ) );
		}

		$started = self::begin_reconciliation_transaction( $owned_attempt, 'main_start' );
		if ( is_wp_error( $started ) ) {
			return self::reconciliation_apply_failure( $report, $started, $owned_attempt );
		}
		try {
			$item_rows = self::required_reconciliation_items( $items );
			if ( is_wp_error( $item_rows ) ) {
				return self::reconciliation_apply_failure( $report, $item_rows, $owned_attempt );
			}
			$version_rows = self::required_reconciliation_versions( $versions );
			if ( is_wp_error( $version_rows ) ) {
				return self::reconciliation_apply_failure( $report, $version_rows, $owned_attempt );
			}
			$item_updates = 0;
			foreach ( $item_rows as $item_id => $row ) {
				$input      = $row['language_code'] ? $row['language_code'] : $row['book_language'];
				$normalized = free_library_normalize_language_code( $input, 'und' );
				if ( $normalized !== (string) $row['language_code'] ) {
					$persisted = self::required_item_language_update( $items, $item_id, $normalized );
					if ( is_wp_error( $persisted ) ) {
						return self::reconciliation_apply_failure( $report, $persisted, $owned_attempt );
					}
					++$item_updates;
				}
			}
			$report['updated']['item_languages'] = $item_updates;

			$version_updates               = 0;
			$subtitles_canonicalized       = 0;
			$unknown_subtitles_quarantined = 0;
			$playback_validated            = 0;
			$effect_candidates             = array();
			$normalized_versions           = array();
			foreach ( $version_rows as $version_id => $row ) {
				if ( in_array( $row['readiness_status'] ?? '', array( 'trashed', 'pending_delete' ), true ) ) {
					continue;
				}
				$updates     = array();
				$quarantined = false;
				if ( ! empty( $row['is_encrypted'] ) ) {
					if ( 'quarantined' !== ( $row['readiness_status'] ?? null ) ) {
						$updates['readiness_status'] = 'quarantined';
					}
					if ( ! in_array( $row['is_primary'] ?? null, array( 0, '0' ), true ) ) {
						$updates['is_primary'] = 0;
					}
					$report['warnings'][] = array(
						'version_id' => (int) $row['id'],
						'message'    => 'Encrypted historical content requires explicit validation and conversion before publication.',
					);
				}
				$normalized = free_library_normalize_language_code( $row['language_code'], 'und' );
				if ( null !== $row['language_code'] && $normalized !== (string) $row['language_code'] ) {
					$updates['language_code'] = $normalized;
				}
				if ( empty( $row['timeline_group'] ) ) {
					$updates['timeline_group'] = 'original';
				}
				if ( empty( $row['version_role'] ) ) {
					$updates['version_role'] = 'main';
				} elseif ( 'translation' === $row['version_role'] ) {
					$updates['version_role'] = 'translated_document';
				}
				if ( ! self::valid_provider_value( $row['source_value'] ) ) {
					$updates['readiness_status'] = 'quarantined';
				}
				if ( 'youtube' === $row['source_type'] ) {
					$updates['playback_compatible'] = 1;
				}
				if ( empty( $row['source_hash'] ) && self::valid_provider_value( $row['source_value'] ) && 'subtitle' !== ( $updates['version_role'] ?? $row['version_role'] ) ) {
					$updates['source_hash'] = hash( 'sha256', $row['source_type'] . ':' . $row['source_value'] );
				}
				$role                      = $updates['version_role'] ?? $row['version_role'];
				$unknown_subtitle_language = 'subtitle' === $role && ( 'und' === $normalized || ! isset( $known_languages[ $normalized ] ) );
				if ( $unknown_subtitle_language ) {
					if ( empty( $row['is_encrypted'] ) || 'quarantined' !== ( $row['readiness_status'] ?? null ) ) {
						$updates['readiness_status'] = 'quarantined';
					}
					if ( empty( $row['is_encrypted'] ) || ! in_array( $row['is_primary'] ?? null, array( 0, '0' ), true ) ) {
						$updates['is_primary'] = 0;
					}
					$quarantined          = 'quarantined' !== ( $row['readiness_status'] ?? '' );
					$report['warnings'][] = array(
						'version_id'        => (int) $row['id'],
						'subtitle_language' => $normalized,
						'message'           => 'Subtitle language is unknown; assign a registered language before caption publication.',
					);
				}
				$stored_subtitle_hash = (string) ( $row['source_hash'] ?? '' );
				$provenance_hash     = hash( 'sha256', (string) $row['source_type'] . ':' . (string) $row['source_value'] );
				$canonical_subtitle = 'local_file' === $row['source_type']
					&& 'text/vtt' === $row['file_type']
					&& preg_match( '/\.vtt$/i', (string) $row['original_filename'] )
					&& '' !== $stored_subtitle_hash
					&& ! hash_equals( $provenance_hash, $stored_subtitle_hash );
				$has_owner          = isset( $item_rows[ (int) $row['item_id'] ] );
				$convert            = self::valid_provider_value( $row['source_value'] ) && 'subtitle' === $role && ! $unknown_subtitle_language && ! $canonical_subtitle && $has_owner;
				$is_mp4             = in_array( strtolower( (string) $row['file_type'] ), array( 'mp4', 'video/mp4' ), true ) || preg_match( '/\.mp4$/i', (string) $row['original_filename'] );
				$playback           = $has_owner && ! $unknown_subtitle_language && self::valid_provider_value( $row['source_value'] ) && ( ( $is_mp4 && in_array( $row['source_type'], array( 'local_file', 'media_library_id' ), true ) ) || ( $is_mp4 && $check_drive && 'google_drive' === $row['source_type'] ) );
				if ( ! empty( $updates ) ) {
					$persisted = self::required_version_update( $versions, $row['id'], $row['item_id'], $updates );
					if ( is_wp_error( $persisted ) ) {
						return self::reconciliation_apply_failure( $report, $persisted, $owned_attempt );
					}
					++$version_updates;
					$unknown_subtitles_quarantined          += (int) $quarantined;
					$normalized_versions[ (int) $row['id'] ] = true;
				}
				$version_rows[ $version_id ] = array_merge( $row, $updates );
				if ( empty( $row['is_encrypted'] ) && ( $convert || $playback ) ) {
					$effect_candidates[] = array(
						'expected'     => array_merge( $row, $updates ),
						'canonicalize' => $convert,
						'playback'     => (bool) $playback,
						'legacy'       => false,
					);
				}
			}
			$report['updated']['versions_normalized']           = $version_updates;
			$report['updated']['subtitles_canonicalized']       = $subtitles_canonicalized;
			$report['updated']['unknown_subtitles_quarantined'] = $unknown_subtitles_quarantined;
			$report['updated']['playback_versions_validated']   = $playback_validated;

			// Orphans retain their source and owner while quarantine disables provider management.
			$orphans = 0;
			foreach ( $version_rows as $row ) {
				if ( 0 === (int) $row['item_id'] || isset( $item_rows[ (int) $row['item_id'] ] ) || in_array( $row['readiness_status'], array( 'trashed', 'pending_delete' ), true ) ) {
					continue;
				}
				if ( 'quarantined' === $row['readiness_status'] && 0 === (int) $row['provider_managed'] ) {
					continue;
				}
				$persisted = self::required_version_update(
					$versions,
					$row['id'],
					$row['item_id'],
					array(
						'readiness_status' => 'quarantined',
						'provider_managed' => 0,
					),
					'orphan_version_write',
					'orphan_version_readback'
				);
				if ( is_wp_error( $persisted ) ) {
					return self::reconciliation_apply_failure( $report, $persisted, $owned_attempt );
				}
				++$orphans;
			}
			$report['updated']['orphan_versions_quarantined'] = $orphans;

			$binding_rows = self::required_reconciliation_bindings( $bindings );
			if ( is_wp_error( $binding_rows ) ) {
				return self::reconciliation_apply_failure( $report, $binding_rows, $owned_attempt );
			}
			$binding_updates = 0;
			foreach ( $binding_rows as $binding ) {
				$video_id    = (int) $binding['youtube_video_version_id'];
				$subtitle_id = (int) $binding['subtitle_version_id'];
				$target      = isset( $version_rows[ $video_id ] ) ? (int) $version_rows[ $video_id ]['item_id'] : ( isset( $version_rows[ $subtitle_id ] ) ? (int) $version_rows[ $subtitle_id ]['item_id'] : 0 );
				if ( 0 === $target ) {
					continue;
				}
				$persisted = self::required_caption_binding_update( $bindings, $binding, $target );
				if ( is_wp_error( $persisted ) ) {
					return self::reconciliation_apply_failure( $report, $persisted, $owned_attempt );
				}
				++$binding_updates;
			}
			$report['updated']['caption_binding_item_ids'] = $binding_updates;
			$legacy_versions                               = 0;
			$legacy_table                                  = self::required_legacy_translation_table( $translations );
			if ( is_wp_error( $legacy_table ) ) {
				return self::reconciliation_apply_failure( $report, $legacy_table, $owned_attempt );
			}
			if ( $legacy_table ) {
				$legacy_rows = self::required_legacy_translation_rows( $translations );
				if ( is_wp_error( $legacy_rows ) ) {
					return self::reconciliation_apply_failure( $report, $legacy_rows, $owned_attempt );
				}
				foreach ( $legacy_rows as $legacy ) {
					if ( ! self::valid_provider_value( $legacy['source_value'] ) ) {
						continue;
					}
					$legacy_target = self::legacy_translation_target( $items, $legacy['item_id'] ?? null );
					if ( is_wp_error( $legacy_target ) ) {
						return self::reconciliation_apply_failure( $report, $legacy_target, $owned_attempt );
					}
					$is_subtitle      = in_array( $legacy['type'], array( 'subtitle', 'subtitles' ), true );
					$is_encrypted     = ! empty( $legacy['is_encrypted'] );
					$legacy_extension = strtolower( pathinfo( (string) $legacy['original_filename'], PATHINFO_EXTENSION ) );
					$language         = free_library_normalize_language_code( $legacy['language'], 'und' );
					$version_role     = $is_subtitle ? 'subtitle' : 'translated_document';
					$replay           = self::find_legacy_version_id( $versions, $legacy, $version_role, $language );
					if ( is_wp_error( $replay ) ) {
						return self::reconciliation_apply_failure( $report, $replay, $owned_attempt );
					}
					if ( $replay ) {
						continue;
					}
					$legacy_marker = array(
						'legacy_translation' => array(
							'id'           => (int) $legacy['id'],
							'source_type'  => (string) $legacy['source_type'],
							'source_value' => (string) $legacy['source_value'],
						),
					);
					$version_row   = array(
						'item_id'           => (int) $legacy['item_id'],
						'author_id'         => 0,
						'file_type'         => $legacy_extension ? $legacy_extension : 'document',
						'source_type'       => $legacy['source_type'],
						'source_value'      => $legacy['source_value'],
						'is_encrypted'      => ! empty( $legacy['is_encrypted'] ) ? 1 : 0,
						'original_filename' => $legacy['original_filename'],
						'language_code'     => $language,
						'variant_label'     => $legacy['notes'],
						'version_role'      => $version_role,
						'is_primary'        => 0,
						// A legacy subtitle is not ready until its bytes have
						// been read, converted and stored as canonical VTT.
						'timeline_group'    => 'original',
						'readiness_status'  => $is_encrypted ? 'quarantined' : ( $is_subtitle ? 'processing' : 'ready' ),
						'provider_managed'  => 0,
						'source_hash'       => hash( 'sha256', $legacy['source_type'] . ':' . $legacy['source_value'] ),
						'source_metadata'   => wp_json_encode( $legacy_marker ),
						'source_version_id' => null,
						'date_created'      => current_time( 'mysql' ),
					);
					$version_id    = self::required_legacy_version_insert( $versions, $version_row );
					if ( is_wp_error( $version_id ) ) {
						return self::reconciliation_apply_failure( $report, $version_id, $owned_attempt );
					}
					if ( $is_encrypted ) {
						$report['warnings'][] = array(
							'version_id' => $version_id,
							'message'    => 'Encrypted historical content requires explicit validation and conversion before publication.',
						);
					}
					if ( $is_subtitle ) {
						if ( 'und' === $language || ! isset( $known_languages[ $language ] ) ) {
							$quarantine = self::required_version_update(
								$versions,
								$version_id,
								$legacy['item_id'],
								array(
									'readiness_status' => 'quarantined',
									'is_primary'       => 0,
								),
								'legacy_translation_write',
								'legacy_translation_readback'
							);
							if ( is_wp_error( $quarantine ) ) {
								return self::reconciliation_apply_failure( $report, $quarantine, $owned_attempt );
							}
							++$unknown_subtitles_quarantined;
							$report['warnings'][] = array(
								'version_id'        => $version_id,
								'subtitle_language' => $language,
								'message'           => 'Subtitle language is unknown; assign a registered language before caption publication.',
							);
						} elseif ( ! $is_encrypted ) {
							$effect_candidates[] = array(
								'expected'     => array_merge( $version_row, array( 'id' => $version_id ) ),
								'canonicalize' => true,
								'playback'     => false,
								'legacy'       => true,
							);
						}
					}
					++$legacy_versions;
				}
			}
			$report['updated']['legacy_translation_versions_backfilled'] = $legacy_versions;
			$report['updated']['unknown_subtitles_quarantined']          = $unknown_subtitles_quarantined;

			$committed = self::commit_reconciliation_transaction( $owned_attempt, 'main_commit' );
			if ( is_wp_error( $committed ) ) {
				return self::reconciliation_apply_failure( $report, $committed, $owned_attempt );
			}
		} catch ( Throwable $error ) {
			return self::reconciliation_apply_failure( $report, self::reconciliation_error( 'reconciliation_failed', 'main_rows' ), $owned_attempt );
		}

		foreach ( $effect_candidates as $candidate ) {
			$outcome = self::detached_reconciliation_effect( $items, $versions, $candidate );
			if ( $outcome['committed'] ) {
				$id = (int) $candidate['expected']['id'];
				if ( ! $candidate['legacy'] && ! isset( $normalized_versions[ $id ] ) ) {
					$normalized_versions[ $id ] = true;
					++$report['updated']['versions_normalized'];
				}
				$report['updated']['subtitles_canonicalized']     += (int) $outcome['canonicalized'];
				$report['updated']['playback_versions_validated'] += (int) $outcome['validated'];
			}
			if ( $outcome['warning'] ) {
				$report['warnings'][] = array(
					'version_id' => (int) $candidate['expected']['id'],
					'message'    => 'The subtitle source could not be converted; its version was retained in quarantine.',
				);
			}
			if ( $outcome['errors'] ) {
				return self::confirmed_reconciliation_failure( $report, $outcome['errors'] );
			}
		}
		$duplicates = self::final_reconciliation_subtitle_duplicates( $versions );
		if ( $duplicates['errors'] ) {
			return self::confirmed_reconciliation_failure( $report, $duplicates['errors'] );
		}
		$report['updated']['duplicate_subtitles_quarantined'] = $duplicates['count'];

		if ( $check_drive ) {
			$drive_owned_attempt = false;
			try {
				$audit           = self::build_reconciliation_audit( true );
				$report['drive'] = $audit['report']['drive'];
				if ( $audit['report']['errors'] || true !== $report['drive']['checked'] ) {
					$report['errors'] = array_merge( $report['errors'], $audit['report']['errors'] );
					return self::reconciliation_apply_failure( $report, self::reconciliation_error( 'reconciliation_failed', 'drive_audit' ), false, true );
				}
				$quarantined = self::quarantine_reconciliation_drive_claims( $items, $versions, $audit['drive_claims'], $drive_owned_attempt );
				if ( is_wp_error( $quarantined ) ) {
					return self::reconciliation_apply_failure( $report, $quarantined, $drive_owned_attempt, true );
				}
				$report['updated']['drive_versions_quarantined'] = $quarantined;
				if ( $quarantined ) {
					$report['warnings'][] = 'Missing Google Drive versions were retained as non-owning quarantined audit records; no remote asset was deleted.';
				}
			} catch ( Throwable $error ) {
				return self::reconciliation_apply_failure( $report, self::reconciliation_error( 'reconciliation_failed', 'drive_audit' ), $drive_owned_attempt, true );
			}
		}
		self::complete_reconciliation_cache( $report, 'success_cache_invalidation' );
		return $report;
	}

	/**
	 * Return only finite reconciliation diagnostics, never database/provider messages.
	 *
	 * @param string $code Stable finite error code.
	 * @param string $stage Stable operation stage.
	 * @param int    $item_id Optional positive item identity.
	 * @return WP_Error Finite error without database/provider messages.
	 */
	private static function reconciliation_error( $code, $stage, $item_id = 0 ) {
		$messages = array(
			'youtube_reconciliation_failed'        => 'YouTube compatibility reconciliation did not complete.',
			'reconciliation_transaction_failed'    => 'Reconciliation requires a proven idle database connection.',
			'reconciliation_rollback_failed'       => 'The reconciliation rollback could not be verified.',
			'reconciliation_promotion_failed'      => 'The reconciliation readiness state could not be verified.',
			'reconciliation_legacy_target_failed'  => 'The legacy translation target could not be verified.',
			'reconciliation_legacy_target_missing' => 'The legacy translation target no longer exists.',
			'reconciliation_failed'                => 'Reconciliation did not complete.',
		);
		$data     = array( 'stage' => $stage );
		if ( $item_id > 0 ) {
			$data['item_id'] = (int) $item_id;
		}
		return new WP_Error( $code, $messages[ $code ], $data );
	}

	/**
	 * Prove the canonical legacy item identity and lock its current item row.
	 *
	 * @param string $items   Items table name.
	 * @param mixed  $item_id Legacy item identifier.
	 * @return true|WP_Error True when the exact item row is locked, otherwise a finite error.
	 */
	private static function legacy_translation_target( $items, $item_id ) {
		global $wpdb;

		if ( is_int( $item_id ) && 0 < $item_id ) {
			$target_item_id = $item_id;
		} elseif ( is_string( $item_id ) && preg_match( '/^[1-9][0-9]*$/D', $item_id ) ) {
			$target_item_id = (int) $item_id;
			if ( 1 > $target_item_id || $item_id !== (string) $target_item_id ) {
				return self::reconciliation_error( 'reconciliation_legacy_target_failed', 'legacy_translation_identity' );
			}
		} else {
			return self::reconciliation_error( 'reconciliation_legacy_target_failed', 'legacy_translation_identity' );
		}

		$previous_suppression = $wpdb->suppress_errors( true );
		try {
			$wpdb->last_error = '';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Current locking proof must use the owned transaction, not cached item state.
			$count = $wpdb->query( $wpdb->prepare( 'SELECT id FROM %i WHERE id = %d FOR UPDATE', $items, $target_item_id ) );
			/**
			 * Preserve the native diagnostic type for the explicit comparison below.
			 *
			 * @var mixed $diagnostic
			 */
			$diagnostic = $wpdb->last_error;
			if ( is_wp_error( $count ) || '' !== $diagnostic ) {
				return self::reconciliation_error( 'reconciliation_legacy_target_failed', 'legacy_translation_target', $target_item_id );
			}
			if ( ! is_int( $count ) || ( 0 !== $count && 1 !== $count ) || ! is_array( $wpdb->last_result ) || count( $wpdb->last_result ) !== $count ) {
				return self::reconciliation_error( 'reconciliation_legacy_target_failed', 'legacy_translation_target', $target_item_id );
			}
			if ( 0 === $count ) {
				return self::reconciliation_error( 'reconciliation_legacy_target_missing', 'legacy_translation_target', $target_item_id );
			}

			$row = reset( $wpdb->last_result );
			if ( ! $row instanceof stdClass || stdClass::class !== get_class( $row ) ) {
				return self::reconciliation_error( 'reconciliation_legacy_target_failed', 'legacy_translation_target', $target_item_id );
			}
			$fields           = get_object_vars( $row );
			$row_id           = $fields['id'] ?? null;
			$canonical_row_id = ( is_int( $row_id ) && 0 < $row_id )
				|| ( is_string( $row_id ) && preg_match( '/^[1-9][0-9]*$/D', $row_id ) && (string) (int) $row_id === $row_id );
			if ( ! array_key_exists( 'id', $fields ) || ! $canonical_row_id || $target_item_id !== (int) $row_id ) {
				return self::reconciliation_error( 'reconciliation_legacy_target_failed', 'legacy_translation_target', $target_item_id );
			}
			return true;
		} catch ( Throwable $error ) {
			return self::reconciliation_error( 'reconciliation_legacy_target_failed', 'legacy_translation_target', $target_item_id );
		} finally {
			$wpdb->suppress_errors( $previous_suppression );
		}
	}

	/**
	 * Admit only the version fields owned by normalization and legacy backfill.
	 *
	 * @param mixed $data Intended version fields.
	 * @return bool Whether all intended values use their native protocol types.
	 */
	private static function required_version_fields( $data ) {
		if ( ! is_array( $data ) || ! $data ) {
			return false;
		}
		$strings          = array( 'file_type', 'source_type', 'source_value', 'language_code', 'version_role', 'timeline_group', 'source_hash', 'readiness_status', 'date_created' );
		$nullable_strings = array( 'original_filename', 'variant_label', 'source_metadata' );
		$integers         = array( 'item_id', 'author_id', 'is_encrypted', 'is_primary', 'playback_compatible', 'provider_managed' );
		foreach ( $data as $field => $value ) {
			if ( in_array( $field, $strings, true ) && is_string( $value ) ) {
				continue;
			}
			if ( in_array( $field, $nullable_strings, true ) && ( null === $value || is_string( $value ) ) ) {
				continue;
			}
			if ( in_array( $field, $integers, true ) && is_int( $value ) && 0 <= $value ) {
				continue;
			}
			if ( 'source_version_id' === $field && ( null === $value || ( is_int( $value ) && 0 < $value ) ) ) {
				continue;
			}
			return false;
		}
		return true;
	}

	/**
	 * Validate the real canonicalizer's complete patch and retain legacy provenance.
	 *
	 * @param mixed $canonical Canonicalizer result.
	 * @param mixed $previous_metadata Prior stored metadata.
	 * @param int   $item_id Exact item for finite diagnostics.
	 * @return array<string,mixed>|WP_Error Valid canonical fields or finite failure.
	 */
	private static function canonical_version_patch( $canonical, $previous_metadata, $item_id ) {
		$fields = array( 'file_type', 'source_type', 'source_value', 'source_version_id', 'is_encrypted', 'original_filename', 'source_metadata', 'source_hash', 'readiness_status', 'playback_compatible', 'provider_managed' );
		if ( ! self::required_version_fields( $canonical ) || count( $fields ) !== count( $canonical ) || array_diff( $fields, array_keys( $canonical ) ) ) {
			return self::reconciliation_error( 'reconciliation_failed', 'subtitle_canonical_result', $item_id );
		}
		if ( 'text/vtt' !== $canonical['file_type'] || 'local_file' !== $canonical['source_type'] || ! self::valid_provider_value( $canonical['source_value'] ) || null !== $canonical['source_version_id'] || 0 !== $canonical['is_encrypted'] || ! is_string( $canonical['original_filename'] ) || ! preg_match( '/\.vtt$/i', $canonical['original_filename'] ) || ! is_string( $canonical['source_metadata'] ) || ! preg_match( '/^[a-f0-9]{64}$/D', $canonical['source_hash'] ) || 'ready' !== $canonical['readiness_status'] || 1 !== $canonical['playback_compatible'] || 1 !== $canonical['provider_managed'] ) {
			return self::reconciliation_error( 'reconciliation_failed', 'subtitle_canonical_result', $item_id );
		}
		$metadata = json_decode( $canonical['source_metadata'], true );
		if ( ! is_array( $metadata ) ) {
			return self::reconciliation_error( 'reconciliation_failed', 'subtitle_canonical_result', $item_id );
		}
		$previous = json_decode( (string) $previous_metadata, true );
		foreach ( array( 'legacy_translation', 'lms_upload_claim' ) as $claim ) {
			if ( is_array( $previous ) && array_key_exists( $claim, $previous ) ) {
				$metadata[ $claim ] = $previous[ $claim ];
			}
		}
		$canonical['source_metadata'] = wp_json_encode( $metadata );
		if ( ! is_string( $canonical['source_metadata'] ) ) {
			return self::reconciliation_error( 'reconciliation_failed', 'subtitle_canonical_result', $item_id );
		}
		return $canonical;
	}

	/**
	 * Prove exact identity, item ownership and all intended fields with a current lock.
	 *
	 * @param string              $versions Version table.
	 * @param int                 $version_id Exact version ID.
	 * @param int                 $item_id Exact item ID.
	 * @param array<string,mixed> $data Intended owned fields.
	 * @param string              $stage Finite readback stage.
	 * @return true|WP_Error Exact proof or finite failure.
	 */
	private static function required_version_readback( $versions, $version_id, $item_id, $data, $stage ) {
		global $wpdb;
		$rows = self::youtube_rows(
			static function () use ( $wpdb, $versions, $version_id, $item_id ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Required uncached locking readback in the caller-owned transaction.
				return $wpdb->query( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d AND item_id = %d FOR UPDATE', $versions, $version_id, $item_id ) );
			},
			$stage,
			$item_id,
			1,
			true,
			'reconciliation_failed'
		);
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		if ( 1 !== count( $rows ) ) {
			return self::reconciliation_error( 'reconciliation_failed', $stage, $item_id );
		}
		$fields = get_object_vars( reset( $rows ) );
		foreach ( array_merge(
			$data,
			array(
				'id'      => $version_id,
				'item_id' => $item_id,
			)
		) as $field => $value ) {
			if ( ! array_key_exists( $field, $fields ) || ! self::youtube_field_matches( $fields[ $field ], $value ) ) {
				return self::reconciliation_error( 'reconciliation_failed', $stage, $item_id );
			}
		}
		return true;
	}

	/**
	 * Require a native UPDATE protocol and exact persisted fields before counting.
	 *
	 * @param string              $versions Version table.
	 * @param mixed               $version_id Selected version identity.
	 * @param mixed               $item_id Selected owner identity.
	 * @param array<string,mixed> $data Intended owned fields.
	 * @param string              $write_stage Finite write stage.
	 * @param string              $read_stage Finite readback stage.
	 * @return true|WP_Error Exact completion or finite failure.
	 */
	private static function required_version_update( $versions, $version_id, $item_id, $data, $write_stage = 'version_write', $read_stage = 'version_readback' ) {
		global $wpdb;
		$owner = self::youtube_database_integer( $item_id ) ? (int) $item_id : 0;
		if ( ! self::youtube_database_integer( $version_id, true ) || ! self::youtube_database_integer( $item_id ) || ! self::required_version_fields( $data ) ) {
			return self::reconciliation_error( 'reconciliation_failed', $write_stage, $owner );
		}
		$id    = (int) $version_id;
		$write = self::youtube_database_operation(
			static function () use ( $wpdb, $versions, $data, $id, $owner ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Required owned version patch; exact current readback follows.
				return $wpdb->update(
					$versions,
					$data,
					array(
						'id'      => $id,
						'item_id' => $owner,
					)
				);
			},
			$write_stage,
			$owner,
			'reconciliation_failed'
		);
		if ( is_wp_error( $write ) ) {
			return $write;
		}
		if ( ! is_int( $write ) || ( 0 !== $write && 1 !== $write ) ) {
			return self::reconciliation_error( 'reconciliation_failed', $write_stage, $owner );
		}
		return self::required_version_readback( $versions, $id, $owner, $data, $read_stage );
	}

	/**
	 * Require a fresh native INSERT identity and exact owned-field persistence.
	 *
	 * @param string              $versions Version table.
	 * @param array<string,mixed> $data Intended legacy version fields.
	 * @return int|WP_Error Proven positive version ID or finite failure.
	 */
	private static function required_legacy_version_insert( $versions, $data ) {
		global $wpdb;
		$item_id = isset( $data['item_id'] ) && is_int( $data['item_id'] ) ? $data['item_id'] : 0;
		if ( 0 >= $item_id || ! self::required_version_fields( $data ) ) {
			return self::reconciliation_error( 'reconciliation_failed', 'legacy_translation_insert', $item_id );
		}
		$write = self::youtube_database_operation(
			static function () use ( $wpdb, $versions, $data ) {
				$wpdb->insert_id = 0;
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Required legacy backfill; exact current row proof follows.
				return $wpdb->insert( $versions, $data );
			},
			'legacy_translation_insert',
			$item_id,
			'reconciliation_failed'
		);
		if ( is_wp_error( $write ) ) {
			return $write;
		}
		if ( 1 !== $write || ! self::youtube_database_integer( $wpdb->insert_id, true ) ) {
			return self::reconciliation_error( 'reconciliation_failed', 'legacy_translation_insert', $item_id );
		}
		$id    = (int) $wpdb->insert_id;
		$proof = self::required_version_readback( $versions, $id, $item_id, $data, 'legacy_translation_insert_readback' );
		return is_wp_error( $proof ) ? $proof : $id;
	}

	/**
	 * Admit the exact registered language collection before opening the main transaction.
	 *
	 * @param string $languages Registry table.
	 * @return array<string,bool>|WP_Error Registered codes or finite failure.
	 */
	private static function required_reconciliation_languages( $languages ) {
		global $wpdb;
		$rows = self::youtube_rows(
			static function () use ( $wpdb, $languages ) {
				$wpdb->last_result = array();
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Required native registry admission cannot use a cached collection.
				return $wpdb->query( $wpdb->prepare( 'SELECT language_code FROM %i ORDER BY language_code', $languages ) );
			},
			'languages_read',
			0,
			null,
			false,
			'reconciliation_failed'
		);
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$known = array();
		foreach ( $rows as $row ) {
			$fields = get_object_vars( $row );
			if ( ! is_string( $fields['language_code'] ?? null ) || '' === $fields['language_code'] || isset( $known[ $fields['language_code'] ] ) ) {
				return self::reconciliation_error( 'reconciliation_failed', 'languages_read' );
			}
			$known[ $fields['language_code'] ] = true;
		}
		return $known;
	}

	/**
	 * Lock and admit every item before the version collection is locked.
	 *
	 * @param string $items Item table.
	 * @return array<int,array<string,mixed>>|WP_Error Exact admitted owner map.
	 */
	private static function required_reconciliation_items( $items ) {
		global $wpdb;
		$probe_errors    = array();
		$legacy_language = self::reconciliation_audit_presence( $items, 'book_language', $probe_errors );
		if ( $probe_errors ) {
			return self::reconciliation_error( 'reconciliation_failed', 'main_items_read' );
		}

		$rows = self::youtube_rows(
			static function () use ( $wpdb, $items, $legacy_language ) {
				$wpdb->last_result = array();
				if ( $legacy_language ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Fixed prepared all-item locking admission owns the main lock order after the legacy column is proved present.
					return $wpdb->query( $wpdb->prepare( 'SELECT id,language_code,book_language FROM %i ORDER BY id ASC FOR UPDATE', $items ) );
				}
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Proved optional-column absence retains the same locked virtual row shape through a fixed NULL alias.
				return $wpdb->query( $wpdb->prepare( 'SELECT id,language_code,NULL AS book_language FROM %i ORDER BY id ASC FOR UPDATE', $items ) );
			},
			'main_items_read',
			0,
			null,
			true,
			'reconciliation_failed'
		);
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$owners = array();
		foreach ( $rows as $row ) {
			$fields = get_object_vars( $row );
			foreach ( array( 'language_code', 'book_language' ) as $field ) {
				if ( ! array_key_exists( $field, $fields ) || ( null !== $fields[ $field ] && ! is_string( $fields[ $field ] ) ) ) {
					return self::reconciliation_error( 'reconciliation_failed', 'main_items_read', (int) $fields['id'] );
				}
			}
			$owners[ (int) $fields['id'] ] = $fields;
		}
		return $owners;
	}

	/**
	 * Admit the complete locked version collection before any main row writes.
	 *
	 * @param string $versions Version table.
	 * @return array<int,array<string,mixed>>|WP_Error Complete retained snapshots.
	 */
	private static function required_reconciliation_versions( $versions ) {
		global $wpdb;
		$rows = self::youtube_rows(
			static function () use ( $wpdb, $versions ) {
				$wpdb->last_result = array();
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Fixed prepared locking collection admits every consumed field before writes.
				return $wpdb->query( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id ASC FOR UPDATE', $versions ) );
			},
			'main_versions_read',
			0,
			null,
			true,
			'reconciliation_failed'
		);
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$admitted = array();
		foreach ( $rows as $row ) {
			$fields = get_object_vars( $row );
			if ( ! self::youtube_database_integer( $fields['item_id'] ?? null ) || ! self::youtube_database_integer( $fields['provider_managed'] ?? null ) ) {
				return self::reconciliation_error( 'reconciliation_failed', 'main_versions_read' );
			}
			$item_id = (int) $fields['item_id'];
			foreach ( $fields as $value ) {
				if ( null !== $value && ! is_scalar( $value ) ) {
					return self::reconciliation_error( 'reconciliation_failed', 'main_versions_read', $item_id );
				}
			}
			foreach ( array( 'file_type', 'timeline_group', 'readiness_status' ) as $field ) {
				if ( ! is_string( $fields[ $field ] ?? null ) ) {
					return self::reconciliation_error( 'reconciliation_failed', 'main_versions_read', $item_id );
				}
			}
			foreach ( array( 'language_code', 'version_role', 'source_type', 'source_value', 'original_filename', 'source_hash' ) as $field ) {
				if ( ! array_key_exists( $field, $fields ) || ( null !== $fields[ $field ] && ! is_string( $fields[ $field ] ) ) ) {
					return self::reconciliation_error( 'reconciliation_failed', 'main_versions_read', $item_id );
				}
			}
			$admitted[ (int) $fields['id'] ] = $fields;
		}
		return $admitted;
	}

	/**
	 * Require an item-language write and exact current locking readback.
	 *
	 * @param string $items Item table.
	 * @param int    $item_id Exact admitted owner.
	 * @param string $language Intended normalized language.
	 * @return true|WP_Error Confirmed persisted language or finite failure.
	 */
	private static function required_item_language_update( $items, $item_id, $language ) {
		global $wpdb;
		$write = self::youtube_database_operation(
			static function () use ( $wpdb, $items, $item_id, $language ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The item is already locked and its required write has exact native readback below.
				return $wpdb->update( $items, array( 'language_code' => $language ), array( 'id' => $item_id ) );
			},
			'item_language_write',
			$item_id,
			'reconciliation_failed'
		);
		if ( is_wp_error( $write ) ) {
			return $write;
		}
		if ( 0 !== $write && 1 !== $write ) {
			return self::reconciliation_error( 'reconciliation_failed', 'item_language_write', $item_id );
		}
		$rows = self::youtube_rows(
			static function () use ( $wpdb, $items, $item_id ) {
				$wpdb->last_result = array();
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Exact prepared locked readback proves the stored item language.
				return $wpdb->query( $wpdb->prepare( 'SELECT id,language_code FROM %i WHERE id = %d FOR UPDATE', $items, $item_id ) );
			},
			'item_language_readback',
			$item_id,
			1,
			true,
			'reconciliation_failed'
		);
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$fields = $rows ? get_object_vars( reset( $rows ) ) : array();
		if ( 1 !== count( $rows ) || (int) $fields['id'] !== $item_id || ( $fields['language_code'] ?? null ) !== $language ) {
			return self::reconciliation_error( 'reconciliation_failed', 'item_language_readback', $item_id );
		}
		return true;
	}

	/**
	 * Admit every zero-owner caption binding before updating compatibility metadata.
	 *
	 * @param string $bindings Binding table.
	 * @return array<array<string,mixed>>|WP_Error Complete zero-owner binding collection.
	 */
	private static function required_reconciliation_bindings( $bindings ) {
		global $wpdb;
		$rows = self::youtube_rows(
			static function () use ( $wpdb, $bindings ) {
				$wpdb->last_result = array();
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Native prepared row locking admits zero-owner compatibility backfills only.
				return $wpdb->query( $wpdb->prepare( 'SELECT id,item_id,youtube_video_version_id,subtitle_version_id FROM %i WHERE item_id = 0 ORDER BY id ASC FOR UPDATE', $bindings ) );
			},
			'caption_bindings_read',
			0,
			null,
			true,
			'reconciliation_failed'
		);
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$admitted = array();
		foreach ( $rows as $row ) {
			$fields = get_object_vars( $row );
			foreach ( array( 'item_id', 'youtube_video_version_id', 'subtitle_version_id' ) as $field ) {
				if ( ! self::youtube_database_integer( $fields[ $field ] ?? null ) ) {
					return self::reconciliation_error( 'reconciliation_failed', 'caption_bindings_read' );
				}
			}
			if ( 0 !== (int) $fields['item_id'] ) {
				return self::reconciliation_error( 'reconciliation_failed', 'caption_bindings_read', (int) $fields['item_id'] );
			}
			$admitted[] = $fields;
		}
		return $admitted;
	}

	/**
	 * Prove one binding owner update while retaining both admitted reference identities.
	 *
	 * @param string              $bindings Binding table.
	 * @param array<string,mixed> $binding Exact admitted binding.
	 * @param int                 $item_id Derived compatibility owner.
	 * @return true|WP_Error Exact confirmed binding or finite failure.
	 */
	private static function required_caption_binding_update( $bindings, $binding, $item_id ) {
		global $wpdb;
		$binding_id = (int) $binding['id'];
		$write      = self::youtube_database_operation(
			static function () use ( $wpdb, $bindings, $binding_id, $item_id ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Exact zero-owner conditional write has native reference/owner readback below.
				return $wpdb->update(
					$bindings,
					array( 'item_id' => $item_id ),
					array(
						'id'      => $binding_id,
						'item_id' => 0,
					)
				);
			},
			'caption_binding_write',
			$item_id,
			'reconciliation_failed'
		);
		if ( is_wp_error( $write ) ) {
			return $write;
		}
		if ( 0 !== $write && 1 !== $write ) {
			return self::reconciliation_error( 'reconciliation_failed', 'caption_binding_write', $item_id );
		}
		$rows = self::youtube_rows(
			static function () use ( $wpdb, $bindings, $binding_id ) {
				$wpdb->last_result = array();
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared current readback proves owner and both unchanged binding references.
				return $wpdb->query( $wpdb->prepare( 'SELECT id,item_id,youtube_video_version_id,subtitle_version_id FROM %i WHERE id = %d FOR UPDATE', $bindings, $binding_id ) );
			},
			'caption_binding_readback',
			$item_id,
			1,
			true,
			'reconciliation_failed'
		);
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$expected = array_merge( $binding, array( 'item_id' => $item_id ) );
		$fields   = $rows ? get_object_vars( reset( $rows ) ) : array();
		foreach ( array( 'id', 'item_id', 'youtube_video_version_id', 'subtitle_version_id' ) as $field ) {
			if ( ! self::youtube_database_integer( $fields[ $field ] ?? null ) || (int) $fields[ $field ] !== (int) $expected[ $field ] ) {
				return self::reconciliation_error( 'reconciliation_failed', 'caption_binding_readback', $item_id );
			}
		}
		return true;
	}

	/**
	 * Prove exact optional legacy-table presence rather than treating query errors as absence.
	 *
	 * @param string $translations Canonical legacy table name.
	 * @return bool|WP_Error Proven presence or finite failure.
	 */
	private static function required_legacy_translation_table( $translations ) {
		global $wpdb;
		$rows = self::youtube_rows(
			static function () use ( $wpdb, $translations ) {
				$wpdb->last_result = array();
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Exact binary schema discovery is required admission, not cached optional absence.
				return $wpdb->query( $wpdb->prepare( 'SELECT TABLE_NAME AS table_name FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND CAST(TABLE_NAME AS BINARY) = CAST(%s AS BINARY)', $translations ) );
			},
			'legacy_translation_schema',
			0,
			1,
			false,
			'reconciliation_failed'
		);
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		if ( ! $rows ) {
			return false;
		}
		$fields = get_object_vars( reset( $rows ) );
		if ( ! is_string( $fields['table_name'] ?? null ) || $fields['table_name'] !== $translations ) {
			return self::reconciliation_error( 'reconciliation_failed', 'legacy_translation_schema' );
		}
		return true;
	}

	/**
	 * Admit all selected legacy rows before replay or insertion, retaining their originals.
	 *
	 * @param string $translations Legacy table.
	 * @return array<array<string,mixed>>|WP_Error Admitted source records.
	 */
	private static function required_legacy_translation_rows( $translations ) {
		global $wpdb;
		$rows = self::youtube_rows(
			static function () use ( $wpdb, $translations ) {
				$wpdb->last_result = array();
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Fixed provider selection locks and validates the full retained legacy family.
				return $wpdb->query( $wpdb->prepare( "SELECT * FROM %i WHERE source_type IN ('google_drive','media_library_id','local_file','url') ORDER BY id ASC FOR UPDATE", $translations ) );
			},
			'legacy_translation_read',
			0,
			null,
			true,
			'reconciliation_failed'
		);
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$admitted = array();
		foreach ( $rows as $row ) {
			$fields = get_object_vars( $row );
			foreach ( array( 'type', 'language', 'source_type' ) as $field ) {
				if ( ! is_string( $fields[ $field ] ?? null ) ) {
					return self::reconciliation_error( 'reconciliation_failed', 'legacy_translation_read' );
				}
			}
			if ( ! in_array( $fields['source_type'], array( 'google_drive', 'media_library_id', 'local_file', 'url' ), true ) || ! self::youtube_database_integer( $fields['is_encrypted'] ?? null ) ) {
				return self::reconciliation_error( 'reconciliation_failed', 'legacy_translation_read' );
			}
			foreach ( array( 'source_value', 'notes', 'original_filename' ) as $field ) {
				if ( ! array_key_exists( $field, $fields ) || ( null !== $fields[ $field ] && ! is_string( $fields[ $field ] ) ) ) {
					return self::reconciliation_error( 'reconciliation_failed', 'legacy_translation_read' );
				}
			}
			$admitted[] = $fields;
		}
		return $admitted;
	}

	/**
	 * Compare admitted scalar fields without losing NULL, source or integer identity.
	 *
	 * @param array<array-key,mixed> $current Current plain row fields.
	 * @param array<array-key,mixed> $expected Admitted fields.
	 * @param bool                   $complete Require the complete same key set.
	 * @return bool Exact field agreement.
	 */
	private static function reconciliation_snapshot_matches( $current, $expected, $complete = false ) {
		$integers = array( 'id', 'item_id', 'author_id', 'is_encrypted', 'is_primary', 'playback_compatible', 'provider_managed', 'source_version_id' );
		if ( $complete ) {
			$current_keys  = array_keys( $current );
			$expected_keys = array_keys( $expected );
			sort( $current_keys );
			sort( $expected_keys );
			if ( $current_keys !== $expected_keys ) {
				return false;
			}
		}
		foreach ( $expected as $field => $value ) {
			if ( ! is_string( $field ) || ! array_key_exists( $field, $current ) || ( null !== $value && ! is_scalar( $value ) ) ) {
				return false;
			}
			$actual = $current[ $field ];
			if ( in_array( $field, $integers, true ) && null !== $value ) {
				if ( ! self::youtube_database_integer( $actual ) || ! self::youtube_database_integer( $value ) || (int) $actual !== (int) $value ) {
					return false;
				}
			} elseif ( $actual !== $value ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Read a complete current item or owned version without caching.
	 *
	 * @param string   $table Canonical table name.
	 * @param int      $id Exact row ID.
	 * @param int|null $item_id Exact version owner, or NULL for the item read.
	 * @param bool     $locked Whether the caller owns the short transaction.
	 * @param string   $stage Finite read stage.
	 * @return array<string,mixed>|WP_Error Complete scalar snapshot or finite error.
	 */
	private static function reconciliation_effect_row( $table, $id, $item_id, $locked, $stage ) {
		global $wpdb;
		$owner = null === $item_id ? $id : $item_id;
		$rows  = self::youtube_rows(
			static function () use ( $wpdb, $table, $id, $item_id, $locked ) {
				$wpdb->last_result = array();
				if ( null === $item_id ) {
					$sql = $locked ? 'SELECT * FROM %i WHERE id = %d FOR UPDATE' : 'SELECT * FROM %i WHERE id = %d';
					// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Both branches select one fixed full-row statement with prepared identifiers and identity.
					$query = $wpdb->prepare( $sql, $table, $id );
				} else {
					$sql = $locked ? 'SELECT * FROM %i WHERE id = %d AND item_id = %d FOR UPDATE' : 'SELECT * FROM %i WHERE id = %d AND item_id = %d';
					// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Both branches select one fixed full-row statement with prepared identifiers and ownership.
					$query = $wpdb->prepare( $sql, $table, $id, $item_id );
				}
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Only the fixed prepared full-row statements above reach this uncached current read.
				return $wpdb->query( $query );
			},
			$stage,
			$owner,
			1,
			true,
			'reconciliation_failed'
		);
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		if ( 1 !== count( $rows ) ) {
			return self::reconciliation_error( 'reconciliation_failed', $stage, $owner );
		}
		$fields = get_object_vars( reset( $rows ) );
		foreach ( $fields as $field => $value ) {
			if ( ! is_string( $field ) || ( null !== $value && ! is_scalar( $value ) ) ) {
				return self::reconciliation_error( 'reconciliation_failed', $stage, $owner );
			}
		}
		if ( (int) $fields['id'] !== $id || ( null !== $item_id && ( ! self::youtube_database_integer( $fields['item_id'] ?? null, true ) || (int) $fields['item_id'] !== $item_id ) ) ) {
			return self::reconciliation_error( 'reconciliation_failed', $stage, $owner );
		}
		return $fields;
	}

	/**
	 * Admit the exact archive option, including a clean absent row.
	 *
	 * @param bool $locked Whether the caller owns the short transaction.
	 * @param int  $item_id Finite diagnostic item.
	 * @return array{exists:bool,value:string}|WP_Error Current configuration envelope.
	 */
	private static function reconciliation_archive_configuration( $locked, $item_id ) {
		global $wpdb;
		$options = $wpdb->options;
		$name    = 'free_library_google_drive_folder_id';
		$rows    = self::youtube_rows(
			static function () use ( $wpdb, $options, $name, $locked ) {
				$wpdb->last_result = array();
				$sql               = $locked ? 'SELECT option_name, option_value FROM %i WHERE option_name = %s FOR UPDATE' : 'SELECT option_name, option_value FROM %i WHERE option_name = %s';
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Fixed prepared option statements provide exact archive configuration admission and stale reproof cannot use an option cache.
				return $wpdb->query( $wpdb->prepare( $sql, $options, $name ) );
			},
			'effect_archive_configuration',
			$item_id,
			1,
			false,
			'reconciliation_failed'
		);
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		if ( ! $rows ) {
			return array(
				'exists' => false,
				'value'  => '',
			);
		}
		$fields = get_object_vars( reset( $rows ) );
		if ( ( $fields['option_name'] ?? null ) !== $name || ! is_string( $fields['option_value'] ?? null ) ) {
			return self::reconciliation_error( 'reconciliation_failed', 'effect_archive_configuration', $item_id );
		}
		return array(
			'exists' => true,
			'value'  => $fields['option_value'],
		);
	}

	/**
	 * Observe the replaceable media processor before admitting its result.
	 *
	 * @param Free_Library_Media_Service $media Current processing owner.
	 * @param array<string,mixed>        $version Current version snapshot.
	 * @return mixed Raw playback result, including a malformed provider override.
	 */
	private static function observe_media_playback_result( Free_Library_Media_Service $media, array $version ): mixed {
		return $media->validate_version_playback( (object) $version );
	}

	/**
	 * Execute one admitted effect with idle SQL, then persist under exact stale fences.
	 *
	 * @param string          $items Item table.
	 * @param string          $versions Version table.
	 * @param EffectCandidate $candidate Main-pass expected fields and finite operations.
	 * @param bool            $owned_attempt Short transaction ownership.
	 * @param EffectOutcome   $outcome Confirmed effect flags.
	 * @return true|WP_Error Accepted completion or finite failure.
	 */
	private static function perform_detached_reconciliation_effect( $items, $versions, $candidate, &$owned_attempt, &$outcome ) {
		global $wpdb;
		$expected   = $candidate['expected'];
		$item_id    = (int) $expected['item_id'];
		$version_id = (int) $expected['id'];
		if ( false !== Free_Library_Transaction_State::is_active( $wpdb ) ) {
			return self::reconciliation_error( 'reconciliation_transaction_failed', 'effect_admission', $item_id );
		}
		$item = self::reconciliation_effect_row( $items, $item_id, null, false, 'effect_item' );
		if ( is_wp_error( $item ) ) {
			return $item;
		}
		$version = self::reconciliation_effect_row( $versions, $version_id, $item_id, false, 'effect_version' );
		if ( is_wp_error( $version ) ) {
			return $version;
		}
		if ( ! self::reconciliation_snapshot_matches( $version, $expected ) || in_array( $version['readiness_status'] ?? null, array( 'trashed', 'pending_delete' ), true ) ) {
			return self::reconciliation_error( 'reconciliation_failed', 'effect_version_stale', $item_id );
		}
		foreach ( array( 'source_type', 'source_value', 'language_code', 'timeline_group', 'version_role', 'readiness_status', 'file_type' ) as $field ) {
			if ( ! is_string( $version[ $field ] ?? null ) ) {
				return self::reconciliation_error( 'reconciliation_failed', 'effect_version', $item_id );
			}
		}
		foreach ( array( 'original_filename', 'source_metadata' ) as $field ) {
			if ( ! array_key_exists( $field, $version ) || ( null !== $version[ $field ] && ! is_string( $version[ $field ] ) ) ) {
				return self::reconciliation_error( 'reconciliation_failed', 'effect_version', $item_id );
			}
		}
		if ( ! self::valid_provider_value( $version['source_value'] ) || ( $candidate['canonicalize'] && 'subtitle' !== $version['version_role'] ) ) {
			return self::reconciliation_error( 'reconciliation_failed', 'effect_version', $item_id );
		}
		$config = self::reconciliation_archive_configuration( false, $item_id );
		if ( is_wp_error( $config ) ) {
			return $config;
		}
		if ( get_option( 'free_library_google_drive_folder_id', '' ) !== $config['value'] ) {
			return self::reconciliation_error( 'reconciliation_failed', 'effect_archive_cache', $item_id );
		}
		if ( false !== Free_Library_Transaction_State::is_active( $wpdb ) ) {
			return self::reconciliation_error( 'reconciliation_transaction_failed', 'effect_constructor', $item_id );
		}
		$failed = false;
		try {
			$media = new Free_Library_Media_Service();
		} catch ( Throwable $error ) {
			$failed = true;
		}
		if ( false !== Free_Library_Transaction_State::is_active( $wpdb ) ) {
			return self::reconciliation_error( 'reconciliation_transaction_failed', 'effect_constructor_state', $item_id );
		}
		if ( $failed ) {
			return self::reconciliation_error( 'reconciliation_failed', 'effect_constructor', $item_id );
		}
		$patch         = array();
		$canonicalized = false;
		$validated     = false;
		if ( $candidate['canonicalize'] ) {
			if ( false !== Free_Library_Transaction_State::is_active( $wpdb ) ) {
				return self::reconciliation_error( 'reconciliation_transaction_failed', 'effect_conversion_state', $item_id );
			}
			$failed = false;
			try {
				$canonical = $media->canonicalize_subtitle_version( (object) $version, $item_id, $version['language_code'], $version['timeline_group'] );
			} catch ( Throwable $error ) {
				$failed = true;
			}
			if ( false !== Free_Library_Transaction_State::is_active( $wpdb ) ) {
				return self::reconciliation_error( 'reconciliation_transaction_failed', 'effect_conversion_state', $item_id );
			}
			if ( $failed ) {
				return self::reconciliation_error( 'reconciliation_failed', 'effect_conversion', $item_id );
			}
			if ( is_wp_error( $canonical ) ) {
				$patch              = array( 'readiness_status' => 'quarantined' );
				$outcome['warning'] = true;
			} else {
				$patch = self::canonical_version_patch( $canonical, $version['source_metadata'] ?? null, $item_id );
				if ( is_wp_error( $patch ) ) {
					return $patch;
				}
				$canonicalized = true;
			}
		}
		if ( $candidate['playback'] ) {
			if ( false !== Free_Library_Transaction_State::is_active( $wpdb ) ) {
				return self::reconciliation_error( 'reconciliation_transaction_failed', 'effect_playback_state', $item_id );
			}
			$failed = false;
			try {
				$validation = self::observe_media_playback_result( $media, $version );
			} catch ( Throwable $error ) {
				$failed = true;
			}
			if ( false !== Free_Library_Transaction_State::is_active( $wpdb ) ) {
				return self::reconciliation_error( 'reconciliation_transaction_failed', 'effect_playback_state', $item_id );
			}
			if ( $failed ) {
				return self::reconciliation_error( 'reconciliation_failed', 'effect_playback', $item_id );
			}
			if ( true !== $validation && false !== $validation && ! is_wp_error( $validation ) ) {
				return self::reconciliation_error( 'reconciliation_failed', 'effect_playback_result', $item_id );
			}
			$validated                    = true === $validation;
			$patch['playback_compatible'] = (int) $validated;
		}
		$started = self::begin_reconciliation_transaction( $owned_attempt, 'effect_start' );
		if ( is_wp_error( $started ) ) {
			return $started;
		}
		$current_item = self::reconciliation_effect_row( $items, $item_id, null, true, 'effect_item_reproof' );
		if ( is_wp_error( $current_item ) ) {
			return $current_item;
		}
		$current_version = self::reconciliation_effect_row( $versions, $version_id, $item_id, true, 'effect_version_reproof' );
		if ( is_wp_error( $current_version ) ) {
			return $current_version;
		}
		if ( ! self::reconciliation_snapshot_matches( $current_item, $item, true ) || ! self::reconciliation_snapshot_matches( $current_version, $version, true ) ) {
			return self::reconciliation_error( 'reconciliation_failed', 'effect_snapshot_stale', $item_id );
		}
		$current_config = self::reconciliation_archive_configuration( true, $item_id );
		if ( is_wp_error( $current_config ) ) {
			return $current_config;
		}
		if ( $config !== $current_config ) {
			return self::reconciliation_error( 'reconciliation_failed', 'effect_archive_stale', $item_id );
		}
		$write = self::required_version_update( $versions, $version_id, $item_id, $patch, 'effect_version_write', 'effect_version_readback' );
		if ( is_wp_error( $write ) ) {
			return $write;
		}
		if ( $candidate['legacy'] && $canonicalized ) {
			/**
			 * Preserve the helper's raw return until this effect validates it.
			 *
			 * @var mixed $completion
			 */
			$completion = $media->enforce_canonical_subtitle( $item_id, $version['language_code'], $version['timeline_group'], $version_id );
			if ( is_wp_error( $completion ) || ! is_int( $completion ) || $completion < 0 ) {
				return self::reconciliation_error( 'reconciliation_failed', 'subtitle_canonical_completion', $item_id );
			}
		}
		$commit = self::commit_reconciliation_transaction( $owned_attempt, 'effect_commit' );
		if ( is_wp_error( $commit ) ) {
			return $commit;
		}
		$outcome['committed']     = true;
		$outcome['canonicalized'] = $canonicalized;
		$outcome['validated']     = $validated;
		return true;
	}

	/**
	 * Hold only this effect's item lock and contain every release/compensation outcome.
	 *
	 * @param string          $items Item table.
	 * @param string          $versions Version table.
	 * @param EffectCandidate $candidate Main-pass operation descriptor.
	 * @return EffectOutcome Confirmed flags and finite errors.
	 */
	private static function detached_reconciliation_effect( $items, $versions, $candidate ) {
		$outcome       = array(
			'committed'     => false,
			'canonicalized' => false,
			'validated'     => false,
			'warning'       => false,
			'errors'        => array(),
		);
		$owned_attempt = false;
		$acquired      = false;
		$item_id       = self::youtube_database_integer( $candidate['expected']['item_id'] ?? null, true ) ? (int) $candidate['expected']['item_id'] : 0;
		try {
			if ( 0 === $item_id || ! self::youtube_database_integer( $candidate['expected']['id'] ?? null, true ) ) {
				$outcome['errors'][] = self::reconciliation_error( 'reconciliation_failed', 'effect_identity', $item_id );
			} elseif ( true !== Free_Library_Media_Storage_Migration::acquire_item_storage_lock( $item_id ) ) {
				$outcome['errors'][] = self::reconciliation_error( 'reconciliation_failed', 'effect_storage_lock', $item_id );
			} else {
				$acquired = true;
				$result   = self::perform_detached_reconciliation_effect( $items, $versions, $candidate, $owned_attempt, $outcome );
				if ( is_wp_error( $result ) ) {
					$outcome['errors'][] = $result;
				}
			}
		} catch ( Throwable $error ) {
			$outcome['errors'][] = self::reconciliation_error( 'reconciliation_failed', $acquired ? 'effect_execution' : 'effect_storage_lock', $item_id );
		} finally {
			if ( $owned_attempt && ! self::rollback_reconciliation_attempt( $owned_attempt ) ) {
				$outcome['errors'][] = self::reconciliation_error( 'reconciliation_rollback_failed', 'effect_rollback', $item_id );
			}
			if ( $acquired ) {
				try {
					Free_Library_Media_Storage_Migration::release_item_storage_lock( $item_id );
				} catch ( Throwable $error ) {
					$outcome['errors'][] = self::reconciliation_error( 'reconciliation_failed', 'effect_storage_unlock', $item_id );
				}
			}
		}
		return $outcome;
	}

	/**
	 * Retire deterministic ready competitors only after all detached effects complete.
	 *
	 * @param string $versions Version table.
	 * @return array{count:int,errors:array<WP_Error>} Confirmed count or finite failure.
	 */
	private static function final_reconciliation_subtitle_duplicates( $versions ) {
		global $wpdb;
		$outcome       = array(
			'count'  => 0,
			'errors' => array(),
		);
		$owned_attempt = false;
		try {
			$start = self::begin_reconciliation_transaction( $owned_attempt, 'subtitle_duplicates_start' );
			if ( is_wp_error( $start ) ) {
				$outcome['errors'][] = $start;
			} else {
				$rows = self::youtube_rows(
					static function () use ( $wpdb, $versions ) {
						$wpdb->last_result = array();
						// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Required ordered collection proof inside this database-only transaction.
						return $wpdb->query( $wpdb->prepare( "SELECT id,item_id,language_code,timeline_group FROM %i WHERE item_id > 0 AND version_role='subtitle' AND readiness_status='ready' ORDER BY is_primary DESC,date_created DESC,id DESC FOR UPDATE", $versions ) );
					},
					'subtitle_duplicates_rows',
					0,
					null,
					true,
					'reconciliation_failed'
				);
				if ( is_wp_error( $rows ) ) {
					$outcome['errors'][] = $rows;
				} else {
					foreach ( $rows as $row ) {
						$fields = get_object_vars( $row );
						if ( ! self::youtube_database_integer( $fields['item_id'] ?? null, true ) || ! array_key_exists( 'language_code', $fields ) || ( null !== $fields['language_code'] && ! is_string( $fields['language_code'] ) ) || ! array_key_exists( 'timeline_group', $fields ) || ( null !== $fields['timeline_group'] && ! is_string( $fields['timeline_group'] ) ) ) {
							$outcome['errors'][] = self::reconciliation_error( 'reconciliation_failed', 'subtitle_duplicates_rows' );
							break;
						}
					}
					if ( ! $outcome['errors'] ) {
						$seen  = array();
						$count = 0;
						foreach ( $rows as $row ) {
							$key = (int) $row->item_id . '|' . ( $row->timeline_group ? $row->timeline_group : 'original' ) . '|' . free_library_normalize_language_code( $row->language_code, 'und' );
							if ( ! isset( $seen[ $key ] ) ) {
								$seen[ $key ] = true;
								continue;
							}
							$patch = self::required_version_update(
								$versions,
								$row->id,
								$row->item_id,
								array(
									'readiness_status' => 'quarantined',
									'is_primary'       => 0,
								),
								'subtitle_duplicates_write',
								'subtitle_duplicates_readback'
							);
							if ( is_wp_error( $patch ) ) {
								$outcome['errors'][] = $patch;
								break;
							}
							++$count;
						}
						if ( ! $outcome['errors'] ) {
							$commit = self::commit_reconciliation_transaction( $owned_attempt, 'subtitle_duplicates_commit' );
							if ( is_wp_error( $commit ) ) {
								$outcome['errors'][] = $commit;
							} else {
								$outcome['count'] = $count;
							}
						}
					}
				}
			}
		} catch ( Throwable $error ) {
			$outcome['errors'][] = self::reconciliation_error( 'reconciliation_failed', 'subtitle_duplicates' );
		} finally {
			if ( $owned_attempt && ! self::rollback_reconciliation_attempt( $owned_attempt ) ) {
				$outcome['errors'][] = self::reconciliation_error( 'reconciliation_rollback_failed', 'subtitle_duplicates_rollback' );
			}
		}
		return $outcome;
	}

	/**
	 * Prove fixed failed-attempt cache completion without erasing the primary error.
	 *
	 * @param ApplyReport $report Existing failure report.
	 * @return void
	 */
	private static function invalidate_failed_reconciliation_cache( &$report ) {
		self::complete_reconciliation_cache( $report, 'failure_cache_invalidation' );
	}

	/**
	 * Compensate only an owned attempted start while its state is active or unknown.
	 *
	 * @param bool $owned_attempt Caller-owned start attempt.
	 * @return bool Idle compensation proof, including an already idle connection.
	 */
	private static function rollback_reconciliation_attempt( &$owned_attempt ) {
		global $wpdb;
		try {
			if ( ! $owned_attempt ) {
				return false;
			}
			if ( false === Free_Library_Transaction_State::is_active( $wpdb ) ) {
				$owned_attempt = false;
				return true;
			}
			if ( ! self::reconciliation_transaction_query( 'rollback' ) || false !== Free_Library_Transaction_State::is_active( $wpdb ) ) {
				return false;
			}
			$owned_attempt = false;
			return true;
		} catch ( Throwable $error ) {
			return false;
		}
	}

	/**
	 * Preserve committed main/effect counts while reporting all finite later failures.
	 *
	 * @param ApplyReport     $report Existing public report.
	 * @param array<WP_Error> $errors Finite later-phase failures.
	 * @return ApplyReport Established report with confirmed counts retained.
	 */
	private static function confirmed_reconciliation_failure( $report, $errors ) {
		$first = array_shift( $errors );
		if ( ! is_wp_error( $first ) ) {
			return self::reconciliation_apply_failure( $report, self::reconciliation_error( 'reconciliation_failed', 'confirmed_failure' ), false, false, true );
		}
		$report = self::reconciliation_apply_failure( $report, $first, false, false, true );
		foreach ( $errors as $error ) {
			$data  = $error->get_error_data();
			$entry = array(
				'code'    => $error->get_error_code(),
				'stage'   => $data['stage'],
				'message' => $error->get_error_message(),
			);
			if ( isset( $data['item_id'] ) ) {
				$entry['item_id'] = $data['item_id'];
			}
			$report['errors'][] = $entry;
		}
		return $report;
	}

	/**
	 * Scope diagnostics around one required YouTube database proof.
	 *
	 * @param callable():mixed $operation Required database operation.
	 * @param string           $stage Finite operation stage.
	 * @param int              $item_id Optional item identity.
	 * @param string           $code Finite error code.
	 * @return mixed Operation result or finite error.
	 */
	private static function youtube_database_operation( $operation, $stage, $item_id = 0, $code = 'youtube_reconciliation_failed' ) {
		global $wpdb;
		$previous = $wpdb->suppress_errors( true );
		try {
			$wpdb->last_error = '';
			$result           = $operation();
			/**
			 * Preserve the native diagnostic type for the explicit comparison below.
			 *
			 * @var mixed $diagnostic
			 */
			$diagnostic = $wpdb->last_error;
			if ( is_wp_error( $result ) || '' !== $diagnostic ) {
				return self::reconciliation_error( $code, $stage, $item_id );
			}
			return $result;
		} catch ( Throwable $error ) {
			return self::reconciliation_error( $code, $stage, $item_id );
		} finally {
			$wpdb->suppress_errors( $previous );
		}
	}

	/**
	 * Prove a wpdb integer is canonical and representable without lossy casts.
	 *
	 * @param mixed $value Untrusted native database value.
	 * @param bool  $positive Require a strictly positive integer.
	 * @return bool Whether the value is canonical.
	 */
	private static function youtube_database_integer( $value, $positive = false ) {
		return ( is_int( $value ) && $value >= ( $positive ? 1 : 0 ) )
			|| ( is_string( $value ) && preg_match( '/^(?:0|[1-9][0-9]*)$/D', $value ) && (string) (int) $value === $value && ( ! $positive || (int) $value > 0 ) );
	}

	/**
	 * Prove one native SELECT result envelope, including all row identities before writes.
	 *
	 * @param callable():mixed $operation Native database operation.
	 * @param string           $stage Finite operation stage.
	 * @param int              $item_id Optional item identity.
	 * @param int|null         $limit Maximum admitted row count.
	 * @param bool             $ids Whether every row must have a unique positive ID.
	 * @param string           $code Finite error code.
	 * @return array<array-key,stdClass>|WP_Error Admitted rows or finite failure.
	 */
	private static function youtube_rows( $operation, $stage, $item_id = 0, $limit = null, $ids = true, $code = 'youtube_reconciliation_failed' ) {
		global $wpdb;
		$count = self::youtube_database_operation( $operation, $stage, $item_id, $code );
		if ( is_wp_error( $count ) ) {
			return $count;
		}
		if ( ! is_int( $count ) || $count < 0 || ( null !== $limit && $count > $limit ) || ! is_array( $wpdb->last_result ) || count( $wpdb->last_result ) !== $count ) {
			return self::reconciliation_error( $code, $stage, $item_id );
		}
		$seen = array();
		foreach ( $wpdb->last_result as $row ) {
			if ( ! $row instanceof stdClass || stdClass::class !== get_class( $row ) ) {
				return self::reconciliation_error( $code, $stage, $item_id );
			}
			if ( $ids ) {
				$fields = get_object_vars( $row );
				if ( ! self::youtube_database_integer( $fields['id'] ?? null, true ) || isset( $seen[ (int) $fields['id'] ] ) ) {
					return self::reconciliation_error( $code, $stage, $item_id );
				}
				$seen[ (int) $fields['id'] ] = true;
			}
		}
		return $wpdb->last_result;
	}

	/**
	 * Compare NULL/strings exactly, permitting native digit strings only for integers.
	 *
	 * @param mixed $actual Untrusted native database value.
	 * @param mixed $expected Expected canonical field value.
	 * @return bool Whether the field matches exactly.
	 */
	private static function youtube_field_matches( $actual, $expected ) {
		return is_int( $expected ) ? ( self::youtube_database_integer( $actual ) && (int) $actual === $expected ) : $actual === $expected;
	}

	/**
	 * Prove one current YouTube COUNT envelope without guessing zero.
	 *
	 * @param callable                   $operation Native prepared count query.
	 * @param array<array<string,mixed>> $errors Finite audit diagnostics.
	 * @param string                     $context Fixed query context.
	 * @return int|null Proven count or uncertainty.
	 */
	private static function youtube_audit_count( $operation, &$errors, $context ) {
		global $wpdb;
		$rows = self::youtube_rows(
			static function () use ( $wpdb, $operation ) {
				$wpdb->last_result = array();
				return $operation();
			},
			$context,
			0,
			1,
			false
		);
		if ( is_wp_error( $rows ) || 1 !== count( $rows ) ) {
			$errors[] = array(
				'code'    => 'youtube_reconciliation_failed',
				'context' => $context,
				'message' => 'YouTube compatibility reconciliation did not complete.',
			);
			return null;
		}
		$fields = get_object_vars( reset( $rows ) );
		if ( ! array_key_exists( 'issue_count', $fields ) || ! self::youtube_database_integer( $fields['issue_count'] ) ) {
			$errors[] = array(
				'code'    => 'youtube_reconciliation_failed',
				'context' => $context,
				'message' => 'YouTube compatibility reconciliation did not complete.',
			);
			return null;
		}
		return (int) $fields['issue_count'];
	}

	/**
	 * Execute only the three owned transaction commands and prove native success.
	 *
	 * @param string $command Owned start, commit or rollback command.
	 * @return bool Native success with a fresh empty diagnostic.
	 */
	private static function reconciliation_transaction_query( $command ) {
		global $wpdb;
		$previous = $wpdb->suppress_errors( true );
		try {
			$wpdb->last_error = '';
			if ( 'start' === $command ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Fixed caller-owned transaction control is uncached.
				$result = $wpdb->query( 'START TRANSACTION' );
			} elseif ( 'commit' === $command ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Fixed caller-owned transaction control is uncached.
				$result = $wpdb->query( 'COMMIT AND NO CHAIN NO RELEASE' );
			} else {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Fixed caller-owned transaction control is uncached.
				$result = $wpdb->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
			}
			/**
			 * Preserve the native diagnostic type for the explicit comparison below.
			 *
			 * @var mixed $diagnostic
			 */
			$diagnostic = $wpdb->last_error;
			return 0 === $result && '' === $diagnostic;
		} catch ( Throwable $error ) {
			return false;
		} finally {
			$wpdb->suppress_errors( $previous );
		}
	}

	/**
	 * An idle proof precedes every owned attempt; the caller flag permits only its compensation.
	 *
	 * @param bool   $owned_attempt Caller-owned start attempt.
	 * @param string $stage Finite transaction stage.
	 * @return true|WP_Error Confirmed start or finite failure.
	 */
	private static function begin_reconciliation_transaction( &$owned_attempt, $stage ) {
		global $wpdb;
		if ( false !== Free_Library_Transaction_State::is_active( $wpdb ) ) {
			return self::reconciliation_error( 'reconciliation_transaction_failed', $stage );
		}
		$owned_attempt = true;
		if ( ! self::reconciliation_transaction_query( 'start' ) || true !== Free_Library_Transaction_State::is_active( $wpdb ) ) {
			return self::reconciliation_error( 'reconciliation_transaction_failed', $stage );
		}
		return true;
	}

	/**
	 * Confirm commit only for an owned active attempt with native zero and idle proof.
	 *
	 * @param bool   $owned_attempt Caller-owned start attempt.
	 * @param string $stage Finite transaction stage.
	 * @return true|WP_Error Confirmed commit or finite failure.
	 */
	private static function commit_reconciliation_transaction( &$owned_attempt, $stage ) {
		global $wpdb;
		if ( ! $owned_attempt || true !== Free_Library_Transaction_State::is_active( $wpdb ) || ! self::reconciliation_transaction_query( 'commit' ) || false !== Free_Library_Transaction_State::is_active( $wpdb ) ) {
			return self::reconciliation_error( 'reconciliation_transaction_failed', $stage );
		}
		$owned_attempt = false;
		return true;
	}

	/**
	 * Fail an owned family without claiming provider rollback or unconfirmed counts.
	 *
	 * @param ApplyReport $report Existing reconciliation report.
	 * @param WP_Error    $error Finite required failure.
	 * @param bool        $owned_attempt Caller-owned start attempt.
	 * @param bool        $drive Whether only the optional Drive count is unconfirmed.
	 * @param bool        $preserve_confirmed Preserve earlier accepted main/effect counts.
	 * @return ApplyReport Finite report with only proved counters.
	 */
	private static function reconciliation_apply_failure( $report, $error, $owned_attempt = false, $drive = false, $preserve_confirmed = false ) {
		global $wpdb;
		$data  = $error->get_error_data();
		$entry = array(
			'code'    => $error->get_error_code(),
			'stage'   => $data['stage'],
			'message' => $error->get_error_message(),
		);
		if ( isset( $data['item_id'] ) ) {
			$entry['item_id'] = $data['item_id'];
		}
		$report['errors'][] = $entry;
		if ( $owned_attempt && ! self::rollback_reconciliation_attempt( $owned_attempt ) ) {
			$report['errors'][] = array(
				'code'    => 'reconciliation_rollback_failed',
				'stage'   => $drive ? 'drive_rollback' : 'main_rollback',
				'message' => 'The reconciliation rollback could not be verified.',
			);
		}
		if ( $drive ) {
			$report['updated']['drive_versions_quarantined'] = 0;
		} elseif ( ! $preserve_confirmed ) {
			$report['updated'] = array();
		}
		$report['warnings'][] = 'Earlier schema or media effects may remain; inspect the installation before retrying.';
		self::invalidate_failed_reconciliation_cache( $report );
		return $report;
	}

	/**
	 * Prove the established fixed readiness option promotion uncached.
	 *
	 * @param string $name Fixed option name.
	 * @param string $value Intended option value.
	 * @return true|WP_Error Proven outcome or finite failure.
	 */
	private static function promote_reconciliation_option( $name, $value ) {
		global $wpdb;
		if ( false !== Free_Library_Transaction_State::is_active( $wpdb ) ) {
			return self::reconciliation_error( 'reconciliation_promotion_failed', 'option_write' );
		}
		$updated = self::youtube_database_operation(
			function () use ( $name, $value ) {
				return update_option( $name, $value );
			},
			'option_write',
			0,
			'reconciliation_promotion_failed'
		);
		if ( is_wp_error( $updated ) ) {
			return $updated;
		}
		if ( ! is_bool( $updated ) ) {
			return self::reconciliation_error( 'reconciliation_promotion_failed', 'option_write' );
		}
		$options = $wpdb->options;
		$rows    = self::youtube_rows(
			function () use ( $wpdb, $options, $name ) {
				$wpdb->last_result = array();
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Fixed prepared readiness promotion proof is uncached.
				return $wpdb->query( $wpdb->prepare( 'SELECT option_name, option_value FROM %i WHERE option_name = %s FOR UPDATE', $options, $name ) );
			},
			'option_readback',
			0,
			1,
			false,
			'reconciliation_promotion_failed'
		);
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		if ( 1 !== count( $rows ) ) {
			return self::reconciliation_error( 'reconciliation_promotion_failed', 'option_readback' );
		}
		$fields = get_object_vars( reset( $rows ) );
		// phpcs:ignore WordPress.PHP.YodaConditions.NotYoda -- Both intended and current values are variables compared strictly.
		return $name === ( $fields['option_name'] ?? null ) && $value === ( $fields['option_value'] ?? null ) ? true : self::reconciliation_error( 'reconciliation_promotion_failed', 'option_readback' );
	}

	/**
	 * Keep migration diagnostics useful to operators while excluding raw messages.
	 *
	 * @param mixed $migration Migration result or error.
	 * @return array{code:string,stage:string,message:string} Finite report error.
	 */
	private static function migration_failure_report( $migration ) {
		$stage    = 'unknown';
		$is_error = function_exists( 'is_wp_error' ) ? is_wp_error( $migration ) : ( $migration instanceof WP_Error );
		if ( $is_error ) {
			$data = $migration->get_error_data();
			if ( is_array( $data ) && isset( $data['stage'] ) ) {
				$candidate = preg_replace( '/[^a-z0-9_]+/i', '_', strtolower( (string) $data['stage'] ) );
				$candidate = trim( (string) $candidate, '_' );
				if ( '' !== $candidate ) {
					$stage = $candidate;
				}
			}
		}

		return array(
			'code'    => 'migration_failed',
			'stage'   => $stage,
			'message' => 'Core migration failed before reconciliation could begin.',
		);
	}

	/**
	 * Admit all exact-track replay claims before choosing the newest matching derivative.
	 *
	 * @param string              $versions Version table.
	 * @param array<string,mixed> $legacy Retained legacy identity.
	 * @param string              $version_role Expected role.
	 * @param string              $language Expected normalized language.
	 * @return int|WP_Error Zero, exact newest ID or finite uncertain replay failure.
	 */
	private static function find_legacy_version_id( $versions, array $legacy, $version_role, $language ) {
		global $wpdb;
		$item_id = (int) $legacy['item_id'];
		$rows    = self::youtube_rows(
			static function () use ( $wpdb, $versions, $item_id, $version_role, $language ) {
				$wpdb->last_result = array();
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Exact binary track selection and native locking claims prevent uncertain duplicate imports.
				return $wpdb->query( $wpdb->prepare( 'SELECT id,item_id,version_role,language_code,source_type,source_value,source_metadata FROM %i WHERE item_id = %d AND CAST(version_role AS BINARY) = CAST(%s AS BINARY) AND CAST(language_code AS BINARY) = CAST(%s AS BINARY) ORDER BY id DESC FOR UPDATE', $versions, $item_id, $version_role, $language ) );
			},
			'legacy_translation_replay',
			$item_id,
			null,
			true,
			'reconciliation_failed'
		);
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$matched = 0;
		foreach ( $rows as $row ) {
			$candidate = get_object_vars( $row );
			if ( ! self::youtube_database_integer( $candidate['item_id'] ?? null, true ) || (int) $candidate['item_id'] !== $item_id || ( $candidate['version_role'] ?? null ) !== $version_role || ( $candidate['language_code'] ?? null ) !== $language ) {
				return self::reconciliation_error( 'reconciliation_failed', 'legacy_translation_replay', $item_id );
			}
			foreach ( array( 'source_type', 'source_value', 'source_metadata' ) as $field ) {
				if ( ! array_key_exists( $field, $candidate ) || ( null !== $candidate[ $field ] && ! is_string( $candidate[ $field ] ) ) ) {
					return self::reconciliation_error( 'reconciliation_failed', 'legacy_translation_replay', $item_id );
				}
			}
			$metadata = array();
			if ( null !== $candidate['source_metadata'] && '' !== $candidate['source_metadata'] ) {
				$metadata = json_decode( $candidate['source_metadata'], true );
				if ( ! is_array( $metadata ) ) {
					return self::reconciliation_error( 'reconciliation_failed', 'legacy_translation_replay', $item_id );
				}
			}
			$marker_match = false;
			if ( array_key_exists( 'legacy_translation', $metadata ) ) {
				$marker = $metadata['legacy_translation'];
				if ( ! is_array( $marker ) || ! self::youtube_database_integer( $marker['id'] ?? null, true ) ) {
					return self::reconciliation_error( 'reconciliation_failed', 'legacy_translation_replay', $item_id );
				}
				$marker_match = (int) $marker['id'] === (int) $legacy['id'];
			}
			$original_match = false;
			if ( array_key_exists( 'original_source_type', $metadata ) || array_key_exists( 'original_source_value', $metadata ) ) {
				if ( ! is_string( $metadata['original_source_type'] ?? null ) || ! is_string( $metadata['original_source_value'] ?? null ) ) {
					return self::reconciliation_error( 'reconciliation_failed', 'legacy_translation_replay', $item_id );
				}
				$original_match = $metadata['original_source_type'] === $legacy['source_type'] && $metadata['original_source_value'] === $legacy['source_value'];
			}
			$direct_match = $candidate['source_type'] === $legacy['source_type'] && $candidate['source_value'] === $legacy['source_value'];
			if ( 0 === $matched && ( $direct_match || $marker_match || $original_match ) ) {
				$matched = (int) $candidate['id'];
			}
		}
		return $matched;
	}
	/**
	 * Promote only a complete exact audit on an idle connection; option completion remains partial.
	 *
	 * @param bool $check_drive Requested provider inspection.
	 * @return AuditReport Established verify report.
	 */
	public static function verify( $check_drive = false ) {
		global $wpdb;
		$audit          = self::build_reconciliation_audit( $check_drive );
		$report         = $audit['report'];
		$report['mode'] = 'verify';
		$complete       = $audit['schema_complete'];
		$critical       = 0;
		foreach ( array( 'legacy_youtube_without_version', 'youtube_legacy_conflicts', 'youtube_projection_mismatches', 'active_orphan_versions', 'invalid_version_roles', 'non_bcp47_item_languages', 'non_bcp47_version_languages', 'unknown_subtitle_languages', 'duplicate_ready_subtitles', 'noncanonical_ready_subtitles' ) as $key ) {
			$value = $report['counts'][ $key ];
			if ( ! is_int( $value ) || $value < 0 ) {
				$complete = false;
			} elseif ( $value > 0 ) {
				$critical = 1;
			}
		}
		$drive_count    = $report['counts']['google_drive_versions'];
		$drive_required = ! $check_drive && is_int( $drive_count ) && $drive_count > 0;
		if ( $drive_required ) {
			$report['warnings'][] = 'Verification requires --check-drive while retained Google Drive versions exist.';
		}
		$drive_failed       = ! is_int( $drive_count ) || $drive_count < 0 || $drive_required || ( $check_drive && ( true !== $report['drive']['checked'] || 0 !== $report['drive']['missing'] || $report['drive']['errors'] ) );
		$report['verified'] = $complete && 0 === $critical && ! $drive_failed && ! $report['errors'];
		if ( false !== Free_Library_Transaction_State::is_active( $wpdb ) ) {
			$report['verified'] = false;
			$report['errors'][] = array(
				'code'    => 'reconciliation_transaction_failed',
				'stage'   => 'verify_entry',
				'message' => 'Reconciliation requires a proven idle database connection.',
			);
		}
		if ( $report['verified'] ) {
			foreach ( array(
				'free_library_version' => FREE_LIBRARY_VERSION,
				'free_library_localization_migration_pending' => 'no',
			) as $name => $value ) {
				$promotion = self::promote_reconciliation_option( $name, $value );
				if ( is_wp_error( $promotion ) ) {
					$report['verified'] = false;
					$report['errors'][] = array(
						'code'    => 'reconciliation_promotion_failed',
						'stage'   => $promotion->get_error_data()['stage'],
						'message' => 'The reconciliation readiness state could not be verified.',
					);
					break;
				}
			}
		}
		return $report;
	}

	/**
	 * Contain one Drive call while proving SQL idle on both sides, without taking ownership.
	 *
	 * @param callable $operation Fixed provider operation.
	 * @return array{result:mixed}|WP_Error Admitted result envelope or finite uncertainty.
	 */
	private static function reconciliation_drive_call( $operation ) {
		global $wpdb;
		try {
			if ( false !== Free_Library_Transaction_State::is_active( $wpdb ) ) {
				return self::reconciliation_error( 'reconciliation_failed', 'drive_audit' );
			}
			$result     = $operation();
			$diagnostic = $wpdb->last_error;
			$idle       = Free_Library_Transaction_State::is_active( $wpdb );
			if ( '' !== $diagnostic || false !== $idle ) {
				return self::reconciliation_error( 'reconciliation_failed', 'drive_audit' );
			}
			return array( 'result' => $result );
		} catch ( Throwable $error ) {
			return self::reconciliation_error( 'reconciliation_failed', 'drive_audit' );
		}
	}

	/**
	 * Inspect a fully admitted Drive collection and retain unavailable snapshots privately.
	 *
	 * @param AuditReport                $report Public report.
	 * @param string                     $versions_table Canonical version table.
	 * @param bool                       $has_readiness Lifecycle column presence.
	 * @param array<array<string,mixed>> $errors Root finite diagnostics.
	 * @return array<int,array<string,mixed>> Private unavailable claims, or none on uncertainty.
	 */
	private static function append_drive_audit( &$report, $versions_table, $has_readiness, &$errors ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The lifecycle clause is selected only from two fixed literal strings.
		$sql  = $wpdb->prepare( "SELECT * FROM %i WHERE source_type='google_drive'" . ( $has_readiness ? " AND readiness_status NOT IN ('quarantined','trashed','pending_delete')" : '' ), $versions_table );
		$rows = self::reconciliation_audit_rows( $sql, $errors, 'read_google_drive_versions' );
		if ( is_wp_error( $rows ) ) {
			return array();
		}
		$snapshots = array();
		foreach ( $rows as $row ) {
			$fields = get_object_vars( $row );
			if ( ! is_string( $fields['source_type'] ?? null ) || ! is_string( $fields['source_value'] ?? null ) || ! self::valid_provider_value( $fields['source_value'] ) ) {
				self::record_query_error( $errors, 'read_google_drive_versions', $sql );
				return array();
			}
			foreach ( $fields as $value ) {
				if ( null !== $value && ! is_scalar( $value ) ) {
					self::record_query_error( $errors, 'read_google_drive_versions', $sql );
					return array();
				}
			}
			$snapshots[ (int) $fields['id'] ] = $fields;
		}
		if ( ! $snapshots ) {
			$report['drive']['checked'] = true;
			return array();
		}
		$factory = self::reconciliation_drive_call(
			static function () {
				return class_exists( 'Free_Library_Google_Drive_API' ) ? Free_Library_Google_Drive_API::instance() : null;
			}
		);
		if ( is_wp_error( $factory ) || ! $factory['result'] instanceof Free_Library_Google_Drive_API ) {
			self::record_query_error( $errors, 'drive_factory', 'drive_factory' );
			return array();
		}
		$drive         = $factory['result'];
		$authorization = self::reconciliation_drive_call(
			static function () use ( $drive ) {
				return $drive->is_authorized();
			}
		);
		if ( is_wp_error( $authorization ) || true !== $authorization['result'] ) {
			self::record_query_error( $errors, 'drive_authorization', 'drive_authorization' );
			return array();
		}
		$claims = array();
		foreach ( $snapshots as $version_id => $fields ) {
			$not_found  = false;
			$inspection = self::reconciliation_drive_call(
				static function () use ( $drive, $fields, &$not_found ) {
					return $drive->get_file_details( $fields['source_value'], 'id', $not_found );
				}
			);
			if ( is_wp_error( $inspection ) ) {
				self::record_query_error( $errors, 'drive_inspection', 'drive_inspection' );
				return array();
			}
			$details = $inspection['result'];
			if ( is_wp_error( $details ) ) {
				if ( true === $not_found ) {
					++$report['drive']['missing'];
					$report['drive']['errors'][] = array(
						'version_id' => $version_id,
						'code'       => 'drive_file_unavailable',
						'message'    => 'The Google Drive file is unavailable or inaccessible.',
					);
					$claims[ $version_id ] = $fields;
					continue;
				}
				$errors[]                    = array(
					'_key'       => 'drive_inspection|' . (int) $version_id,
					'context'    => 'drive_inspection',
					'message'    => 'The reconciliation audit could not inspect a Google Drive file.',
					'query_hash' => hash( 'sha256', (string) $details->get_error_code() ),
				);
				$report['drive']['errors'][] = array(
					'version_id' => $version_id,
					'code'       => 'drive_inspection_failed',
					'message'    => 'The Google Drive file could not be inspected.',
				);
				continue;
			}
			if ( ! is_object( $details ) || ! is_a( $details, 'Google\\Service\\Drive\\DriveFile' ) ) {
				self::record_query_error( $errors, 'drive_identity', 'drive_identity' );
				return array();
			}
			$identity = self::reconciliation_drive_call(
				static function () use ( $details ) {
					return $details->getId();
				}
			);
			if ( is_wp_error( $identity ) || ! is_string( $identity['result'] ) || $identity['result'] !== $fields['source_value'] ) {
				self::record_query_error( $errors, 'drive_identity', 'drive_identity' );
				return array();
			}
			++$report['drive']['valid'];
		}
		$report['drive']['checked'] = true;
		return $claims;
	}

	/**
	 * Lock one current optional Drive version, allowing only proved disappearance to skip.
	 *
	 * @param string $versions Version table.
	 * @param int    $version_id Exact selected identity.
	 * @return array<string,mixed>|null|WP_Error Admitted current row, clean absence or failure.
	 */
	private static function reconciliation_drive_version( $versions, $version_id ) {
		global $wpdb;
		$rows = self::youtube_rows(
			static function () use ( $wpdb, $versions, $version_id ) {
				$wpdb->last_result = array();
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Exact prepared optional version locking proof is uncached.
				return $wpdb->query( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d FOR UPDATE', $versions, $version_id ) );
			},
			'drive_rows',
			0,
			1,
			true,
			'reconciliation_failed'
		);
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		if ( ! $rows ) {
			return null;
		}
		$fields = get_object_vars( reset( $rows ) );
		if ( (int) $fields['id'] !== $version_id || ! self::youtube_database_integer( $fields['item_id'] ?? null ) ) {
			return self::reconciliation_error( 'reconciliation_failed', 'drive_rows' );
		}
		foreach ( $fields as $value ) {
			if ( null !== $value && ! is_scalar( $value ) ) {
				return self::reconciliation_error( 'reconciliation_failed', 'drive_rows' );
			}
		}
		foreach ( array( 'source_type', 'source_value', 'readiness_status' ) as $field ) {
			if ( ! is_string( $fields[ $field ] ?? null ) ) {
				return self::reconciliation_error( 'reconciliation_failed', 'drive_rows' );
			}
		}
		foreach ( array( 'is_primary', 'playback_compatible', 'provider_managed' ) as $field ) {
			if ( ! self::youtube_database_integer( $fields[ $field ] ?? null ) ) {
				return self::reconciliation_error( 'reconciliation_failed', 'drive_rows' );
			}
		}
		return $fields;
	}

	/**
	 * Persist only exact private unavailable claims after all owner locks precede versions.
	 *
	 * @param string                         $items Item table.
	 * @param string                         $versions Version table.
	 * @param array<int,array<string,mixed>> $claims Private selected snapshots.
	 * @param bool                           $owned_attempt Optional transaction ownership.
	 * @return int|WP_Error Proved committed count or finite failure.
	 */
	private static function quarantine_reconciliation_drive_claims( $items, $versions, $claims, &$owned_attempt ) {
		global $wpdb;
		if ( ! $claims ) {
			return 0;
		}
		$owners = array();
		foreach ( $claims as $snapshot ) {
			if ( ! self::youtube_database_integer( $snapshot['item_id'] ?? null ) ) {
				return self::reconciliation_error( 'reconciliation_failed', 'drive_rows' );
			}
			if ( (int) $snapshot['item_id'] > 0 ) {
				$owners[ (int) $snapshot['item_id'] ] = true;
			}
		}
		ksort( $owners );
		ksort( $claims );
		$started = self::begin_reconciliation_transaction( $owned_attempt, 'drive_start' );
		if ( is_wp_error( $started ) ) {
			return $started;
		}
		foreach ( $owners as $owner => $unused ) {
			$target = self::legacy_translation_target( $items, $owner );
			if ( is_wp_error( $target ) ) {
				return self::reconciliation_error( 'reconciliation_failed', 'drive_rows', $owner );
			}
		}
		$count = 0;
		foreach ( $claims as $version_id => $snapshot ) {
			$current = self::reconciliation_drive_version( $versions, $version_id );
			if ( is_wp_error( $current ) ) {
				return $current;
			}
			if ( null === $current || in_array( $current['readiness_status'], array( 'quarantined', 'trashed', 'pending_delete' ), true ) ) {
				continue;
			}
			if ( ! self::reconciliation_snapshot_matches( $current, $snapshot, true ) ) {
				return self::reconciliation_error( 'reconciliation_failed', 'drive_rows', (int) $snapshot['item_id'] );
			}
			$write = self::youtube_database_operation(
				static function () use ( $wpdb, $versions, $version_id, $current ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Fixed conditional prepared quarantine retains owner and exact opaque source identity; full readback follows.
					return $wpdb->query( $wpdb->prepare( 'UPDATE %i SET readiness_status = %s,is_primary = 0,playback_compatible = 0,provider_managed = 0 WHERE id = %d AND item_id = %d AND CAST(source_type AS BINARY) = CAST(%s AS BINARY) AND CAST(source_value AS BINARY) = CAST(%s AS BINARY) AND readiness_status = %s', $versions, 'quarantined', $version_id, $current['item_id'], $current['source_type'], $current['source_value'], $current['readiness_status'] ) );
				},
				'drive_rows',
				(int) $snapshot['item_id'],
				'reconciliation_failed'
			);
			if ( is_wp_error( $write ) ) {
				return $write;
			}
			if ( 0 !== $write && 1 !== $write ) {
				return self::reconciliation_error( 'reconciliation_failed', 'drive_rows', (int) $snapshot['item_id'] );
			}
			$expected = array_merge(
				$snapshot,
				array(
					'readiness_status'    => 'quarantined',
					'is_primary'          => 0,
					'playback_compatible' => 0,
					'provider_managed'    => 0,
				)
			);
			$readback = self::reconciliation_drive_version( $versions, $version_id );
			if ( is_wp_error( $readback ) ) {
				return $readback;
			}
			if ( null === $readback || ! self::reconciliation_snapshot_matches( $readback, $expected, true ) ) {
				return self::reconciliation_error( 'reconciliation_failed', 'drive_rows', (int) $snapshot['item_id'] );
			}
			++$count;
		}
		$commit = self::commit_reconciliation_transaction( $owned_attempt, 'drive_commit' );
		return is_wp_error( $commit ) ? $commit : $count;
	}

	/**
	 * Complete fixed public cache effects once, preserving primary failures/counts.
	 *
	 * @param ApplyReport $report Public report.
	 * @param string      $stage Success or failure cache context.
	 * @return void
	 */
	private static function complete_reconciliation_cache( &$report, $stage ) {
		try {
			if ( ! class_exists( 'Free_Library_Public_Cache_Completion' ) ) {
				require_once __DIR__ . '/class-free-library-public-cache-completion.php';
			}
			$completed = Free_Library_Public_Cache_Completion::complete();
		} catch ( Throwable $error ) {
			$completed = false;
		}
		if ( $completed ) {
			return;
		}
		$report['errors'][]   = array(
			'code'    => 'reconciliation_failed',
			'stage'   => $stage,
			'message' => 'Public cache invalidation could not be verified.',
		);
		$report['warnings'][] = 'Public cache invalidation could not be verified.';
	}

	/**
	 * Append one finite audit read failure without provider or database values.
	 *
	 * @param array<array<string,mixed>> $errors Finite audit diagnostics.
	 * @param string                     $context Fixed query context.
	 * @param string                     $sql Reviewed query used only for a blinded hash.
	 * @return void
	 */
	private static function record_query_error( array &$errors, $context, $sql ) {
		$key = (string) $context . '|' . hash( 'sha256', (string) $sql );
		foreach ( $errors as $error ) {
			if ( ( $error['_key'] ?? '' ) === $key ) {
				return;
			}
		}
		$errors[] = array(
			'_key'       => $key,
			'context'    => (string) $context,
			'message'    => 'The reconciliation audit could not complete a database read.',
			'query_hash' => hash( 'sha256', (string) $sql ),
		);
	}

	/**
	 * Validate a provider value without normalizing or exposing its contents.
	 *
	 * @param mixed $value Untrusted provider value.
	 * @return bool Whether the value passes the existing validity rules.
	 */
	private static function valid_provider_value( $value ) {
		return is_scalar( $value ) && '' !== trim( (string) $value ) && ! in_array( strtolower( trim( (string) $value ) ), array( '0', 'null', 'undefined' ), true );
	}
}

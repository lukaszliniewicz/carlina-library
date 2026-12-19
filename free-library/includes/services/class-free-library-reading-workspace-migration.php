<?php
/**
 * Reading-workspace schema and locator migration service.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Explicit, resumable maintenance for reading-workspace schema and locator sort
 * keys. This service is deliberately not invoked by REST requests.
 *
 * @phpstan-type ReadingWorkspaceSchemaStatus array{
 *     progress_table:bool,
 *     annotations_table:bool,
 *     tags_column:bool,
 *     sort_key_column:bool,
 *     item_location_index:bool,
 *     ready:bool
 * }
 * @phpstan-type ReadingWorkspaceMigrationReport array{
 *     mode:'preflight'|'apply'|'verify',
 *     schema:ReadingWorkspaceSchemaStatus,
 *     migration_required:bool,
 *     scanned:int,
 *     derivable:int,
 *     updated:int,
 *     stale:int,
 *     unresolved:int,
 *     warnings:int,
 *     errors:int,
 *     scan_failed:bool,
 *     next_cursor:int,
 *     verified:bool
 * }
 * @phpstan-type ReadingWorkspaceScanResult array{rows:list<mixed>,failed:bool}
 */
class Free_Library_Reading_Workspace_Migration {
	const DEFAULT_LIMIT = 500;
	const MAX_LIMIT     = 1000;
	// The schema changes only through this maintenance service, so a short
	// memory of a ready probe is refreshed by apply() rather than re-probed on
	// every annotation request.
	const SCHEMA_STATUS_CACHE_KEY = 'free_library_reading_workspace_schema_status';
	const SCHEMA_STATUS_CACHE_TTL = 60;

	/**
	 * Read the current reading-workspace schema status without changing it.
	 *
	 * @return ReadingWorkspaceSchemaStatus
	 */
	public static function schema_status(): array {
		$cached = get_transient( self::SCHEMA_STATUS_CACHE_KEY );
		if ( is_array( $cached ) && array_key_exists( 'ready', $cached ) ) {
			return self::normalized_schema_status( $cached );
		}

		$status = Free_Library_Database::instance()->reading_workspace_schema_status();
		// Only a fully ready schema is remembered: a missing table or column
		// stays visible at once, and its presence is cheap to re-check.
		if ( ! empty( $status['ready'] ) ) {
			set_transient( self::SCHEMA_STATUS_CACHE_KEY, $status, self::SCHEMA_STATUS_CACHE_TTL );
		}

		return $status;
	}

	/**
	 * Drop the remembered schema status, for example after maintenance changed it.
	 */
	public static function forget_schema_status(): void {
		delete_transient( self::SCHEMA_STATUS_CACHE_KEY );
	}

	/**
	 * Keep a cached status to the exact canonical shape.
	 *
	 * @param array<string,mixed> $cached Stored status array.
	 * @return ReadingWorkspaceSchemaStatus
	 */
	private static function normalized_schema_status( array $cached ): array {
		return array(
			'progress_table'      => ! empty( $cached['progress_table'] ),
			'annotations_table'   => ! empty( $cached['annotations_table'] ),
			'tags_column'         => ! empty( $cached['tags_column'] ),
			'sort_key_column'     => ! empty( $cached['sort_key_column'] ),
			'item_location_index' => ! empty( $cached['item_location_index'] ),
			'ready'               => ! empty( $cached['ready'] ),
		);
	}

	/**
	 * Classify remaining reading-workspace schema and sort-key work.
	 *
	 * @return ReadingWorkspaceMigrationReport
	 */
	public static function preflight(): array {
		$status = self::schema_status();
		$report = self::base_report( 'preflight', $status );
		if ( ! empty( $report['migration_required'] ) ) {
			++$report['warnings'];
		}
		if ( empty( $status['annotations_table'] ) || empty( $status['sort_key_column'] ) ) {
			return $report;
		}

		$report                       = self::inspect_all_blank_rows( $report );
		$report['migration_required'] = ! empty( $report['migration_required'] ) || $report['derivable'] > 0 || $report['errors'] > 0;

		return $report;
	}

	/**
	 * Ensure the schema and apply one bounded batch of derivable sort keys.
	 *
	 * @param mixed $cursor Cursor values retain integer-cast and non-negative normalization.
	 * @param mixed $limit Limit values retain integer-cast and bounded normalization.
	 * @return ReadingWorkspaceMigrationReport
	 */
	public static function apply( mixed $cursor = 0, mixed $limit = self::DEFAULT_LIMIT ): array {
		// Maintenance is the one path that changes the schema: never trust a remembered status.
		self::forget_schema_status();
		$status = Free_Library_Database::instance()->ensure_reading_workspace_schema();
		self::forget_schema_status();
		$report = self::base_report( 'apply', $status );
		if ( empty( $status['ready'] ) ) {
			$report['errors'] = 1;
			return $report;
		}

		global $wpdb;
		$table = Free_Library_Database::instance()->get_table_name( 'reading_annotations' );
		$scan  = self::blank_sort_key_rows( $table, $cursor, $limit );
		if ( ! empty( $scan['failed'] ) ) {
			++$report['errors'];
			$report['scan_failed'] = true;
			return $report;
		}
		$rows    = $scan['rows'];
		$last_id = self::normalized_cursor( $cursor );

		foreach ( $rows as $row ) {
			$row = is_object( $row ) ? get_object_vars( $row ) : $row;
			if ( ! is_array( $row ) || empty( $row['id'] ) ) {
				++$report['errors'];
				continue;
			}

			$last_id = (int) $row['id'];
			++$report['scanned'];
			$locator_json = isset( $row['locator_json'] ) ? (string) $row['locator_json'] : '';
			$sort_key     = self::derive_sort_key( $locator_json );
			if ( '' === $sort_key ) {
				++$report['unresolved'];
				++$report['warnings'];
				continue;
			}

			$result = $wpdb->query(
				$wpdb->prepare(
                    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The annotations table identifier is fixed by Free_Library_Database; sort key, row ID, and byte-exact locator remain typed placeholders.
					"UPDATE {$table} SET sort_key = %s WHERE id = %d AND (sort_key IS NULL OR sort_key = '') AND BINARY locator_json = BINARY %s",
					$sort_key,
					(int) $row['id'],
					$locator_json
				)
			);
			if ( false === $result ) {
				++$report['errors'];
			} elseif ( 0 === (int) $result ) {
				++$report['stale'];
			} else {
				++$report['updated'];
			}
		}

		$report['next_cursor']        = count( $rows ) >= self::normalized_limit( $limit ) ? $last_id : 0;
		$report['migration_required'] = self::normalized_cursor( $cursor ) > 0 || $report['next_cursor'] > 0 || $report['stale'] > 0 || $report['errors'] > 0;
		return $report;
	}

	/**
	 * Verify schema readiness and remaining derivable blank sort keys.
	 *
	 * @return ReadingWorkspaceMigrationReport
	 */
	public static function verify(): array {
		$status = self::schema_status();
		$report = self::base_report( 'verify', $status );
		if ( empty( $status['ready'] ) ) {
			$report['errors']   = 1;
			$report['verified'] = false;
			return $report;
		}

		$report                       = self::inspect_all_blank_rows( $report );
		$report['verified']           = empty( $report['errors'] ) && 0 === $report['derivable'];
		$report['migration_required'] = ! $report['verified'];
		return $report;
	}

	/**
	 * Canonical locator vocabulary used by both the maintenance command and
	 * reader responses/writes. Keep aliases and normalization compatible.
	 *
	 * @param mixed $locator_json Locator JSON is rejected unless it is a non-empty string.
	 */
	public static function derive_sort_key( mixed $locator_json ): string {
		if ( ! is_string( $locator_json ) || '' === $locator_json ) {
			return '';
		}

		$locator = json_decode( $locator_json, true );
		if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $locator ) ) {
			return '';
		}

		foreach ( array( 'page', 'page_number', 'pageNumber' ) as $page_key ) {
			if ( isset( $locator[ $page_key ] ) && is_numeric( $locator[ $page_key ] ) ) {
				return 'pdf:' . str_pad( (string) absint( $locator[ $page_key ] ), 8, '0', STR_PAD_LEFT );
			}
		}

		foreach ( array( 'progress_percent', 'percentage', 'progress' ) as $progress_key ) {
			if ( isset( $locator[ $progress_key ] ) && is_numeric( $locator[ $progress_key ] ) ) {
				$scaled = (int) round( self::clamp_progress_percent( $locator[ $progress_key ] ) * 1000 );
				return 'pct:' . str_pad( (string) $scaled, 8, '0', STR_PAD_LEFT );
			}
		}

		foreach ( array( 'cfi', 'epub_cfi', 'epubCfi' ) as $cfi_key ) {
			if ( ! empty( $locator[ $cfi_key ] ) && is_string( $locator[ $cfi_key ] ) ) {
				return self::sanitize_short_text( 'epub:' . $locator[ $cfi_key ], 191 );
			}
		}

		return '';
	}

	/**
	 * Build a zero-count report around the current schema status.
	 *
	 * @param string $mode Maintenance operation name.
	 * @param array  $status Current schema state.
	 * @phpstan-param ReadingWorkspaceSchemaStatus $status
	 * @return ReadingWorkspaceMigrationReport
	 */
	private static function base_report( string $mode, array $status ): array {
		return array(
			'mode'               => $mode,
			'schema'             => $status,
			'migration_required' => empty( $status['ready'] ),
			'scanned'            => 0,
			'derivable'          => 0,
			'updated'            => 0,
			'stale'              => 0,
			'unresolved'         => 0,
			'warnings'           => 0,
			'errors'             => 0,
			'scan_failed'        => false,
			'next_cursor'        => 0,
			'verified'           => false,
		);
	}

	/**
	 * Classify one bounded batch of blank sort-key rows.
	 *
	 * @param array $report Current accumulated report.
	 * @phpstan-param ReadingWorkspaceMigrationReport $report
	 * @param mixed $cursor Resume cursor before normalization.
	 * @param mixed $limit Batch size before normalization.
	 * @return ReadingWorkspaceMigrationReport
	 */
	private static function inspect_blank_rows( array $report, mixed $cursor, mixed $limit ): array {
		$table = Free_Library_Database::instance()->get_table_name( 'reading_annotations' );
		$scan  = self::blank_sort_key_rows( $table, $cursor, $limit );
		if ( ! empty( $scan['failed'] ) ) {
			++$report['errors'];
			$report['scan_failed'] = true;
			return $report;
		}
		$rows    = $scan['rows'];
		$last_id = self::normalized_cursor( $cursor );
		foreach ( $rows as $row ) {
			$row = is_object( $row ) ? get_object_vars( $row ) : $row;
			if ( ! is_array( $row ) || empty( $row['id'] ) ) {
				++$report['errors'];
				$report['scan_failed'] = true;
				break;
			}
			$last_id = (int) $row['id'];
			++$report['scanned'];
			if ( '' === self::derive_sort_key( isset( $row['locator_json'] ) ? (string) $row['locator_json'] : '' ) ) {
				++$report['unresolved'];
				++$report['warnings'];
			} else {
				++$report['derivable'];
			}
		}
		$report['next_cursor'] = count( $rows ) >= self::normalized_limit( $limit ) ? $last_id : 0;

		return $report;
	}

	/**
	 * Inspect every blank sort-key row in bounded batches.
	 *
	 * @param array $report Current accumulated report.
	 * @phpstan-param ReadingWorkspaceMigrationReport $report
	 * @return ReadingWorkspaceMigrationReport
	 */
	private static function inspect_all_blank_rows( array $report ): array {
		$cursor = 0;
		do {
			$batch                 = self::inspect_blank_rows( self::base_report( $report['mode'], $report['schema'] ), $cursor, self::MAX_LIMIT );
			$report['scanned']    += $batch['scanned'];
			$report['derivable']  += $batch['derivable'];
			$report['unresolved'] += $batch['unresolved'];
			$report['warnings']   += $batch['warnings'];
			$report['errors']     += $batch['errors'];
			$report['scan_failed'] = ! empty( $batch['scan_failed'] );
			$cursor                = (int) $batch['next_cursor'];
		} while ( $cursor > 0 && empty( $report['scan_failed'] ) );

		$report['next_cursor'] = 0;
		return $report;
	}

	/**
	 * Read one bounded batch of rows whose sort key is blank.
	 *
	 * @param string|null $table Annotation table identifier from the database map.
	 * @param mixed       $cursor Resume cursor before normalization.
	 * @param mixed       $limit Batch size before normalization.
	 * @return ReadingWorkspaceScanResult
	 */
	private static function blank_sort_key_rows( ?string $table, mixed $cursor, mixed $limit ): array {
		global $wpdb;

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The annotations table identifier is fixed by Free_Library_Database; cursor and bounded limit remain typed placeholders.
				"SELECT id, locator_json FROM {$table} WHERE id > %d AND (sort_key IS NULL OR sort_key = '') ORDER BY id ASC LIMIT %d",
				self::normalized_cursor( $cursor ),
				self::normalized_limit( $limit )
			),
			ARRAY_A
		);

		if ( ! is_array( $rows ) || ! empty( $wpdb->last_error ) ) {
			return array(
				'rows'   => array(),
				'failed' => true,
			);
		}

		return array(
			'rows'   => $rows,
			'failed' => false,
		);
	}

	/**
	 * Normalize a mixed cursor to a non-negative integer.
	 *
	 * @param mixed $cursor Resume cursor before normalization.
	 */
	private static function normalized_cursor( mixed $cursor ): int {
		return max( 0, (int) $cursor );
	}

	/**
	 * Normalize a mixed batch limit to the supported bounds.
	 *
	 * @param mixed $limit Batch size before normalization.
	 */
	private static function normalized_limit( mixed $limit ): int {
		$normalized_limit = (int) $limit;
		if ( 0 === $normalized_limit ) {
			$normalized_limit = self::DEFAULT_LIMIT;
		}

		return min( self::MAX_LIMIT, max( 1, $normalized_limit ) );
	}

	/**
	 * Clamp a numeric progress value to its supported percentage range.
	 *
	 * @param mixed $value Percentage-like value from a locator.
	 */
	private static function clamp_progress_percent( mixed $value ): float {
		$progress = is_numeric( $value ) ? (float) $value : 0.0;
		return min( max( $progress, 0.0 ), 100.0 );
	}

	/**
	 * Sanitize and truncate a short text value.
	 *
	 * @param mixed $value Text-like value from a locator.
	 * @param int   $max_length Maximum output length.
	 */
	private static function sanitize_short_text( mixed $value, int $max_length ): string {
		if ( is_array( $value ) || is_object( $value ) ) {
			return '';
		}

		return mb_substr( sanitize_text_field( (string) $value ), 0, $max_length );
	}
}

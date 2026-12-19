<?php
/**
 * Localization record backfill for existing item localizations.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/services/class-free-library-localization-service.php';

/**
 * Fills the working and published record introduced for translation review.
 *
 * The run is idempotent and fills only NULL columns, except where the review
 * contract's own rule decides a projected row's live facts. It also stores
 * every item's current English source hash, which the review queue filters on
 * instead of analysing a source. A second run writes nothing and reports zero
 * changes.
 */
final class Free_Library_Localization_Record_Migration {
	/**
	 * Rows read per batch.
	 */
	const BATCH_SIZE = 100;

	/**
	 * Fill the record of existing localizations.
	 *
	 * @return array<string,int>|WP_Error Counts per filled outcome, or a bounded failure.
	 */
	public static function backfill() {
		global $wpdb;
		$counts = array(
			'source_hash'         => 0,
			'working_written_as'  => 0,
			'working_unit_hashes' => 0,
			'handed_in'           => 0,
			'versions_review'     => 0,
			'versions_model'      => 0,
			'conflict'            => 0,
		);
		$db     = Free_Library_Database::instance();
		$l10n   = $db->get_table_name( 'item_localizations' );
		$vers   = $db->get_table_name( 'item_localization_versions' );
		$items  = $db->get_table_name( 'items' );
		if ( ! is_string( $l10n ) || ! is_string( $vers ) || ! is_string( $items ) ) {
			return self::backfill_failed();
		}
		$service = new Free_Library_Localization_Service();
		$source  = self::fill_item_source_hashes( $wpdb, $service, $items );
		if ( is_wp_error( $source ) ) {
			return $source;
		}
		$counts['source_hash'] = (int) $source;
		$last                  = 0;
		do {
			$wpdb->last_error = '';
			$rows             = $wpdb->get_results(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table identifiers are fixed by Free_Library_Database; the cursor and batch size remain typed placeholders.
					"SELECT l.*, i.title AS item_title, i.description AS item_description, i.language_code AS item_language_code, v.title AS live_title, v.description AS live_description FROM %i l INNER JOIN %i i ON i.id = l.item_id LEFT JOIN %i v ON v.id = l.published_version_id WHERE (l.working_written_as IS NULL OR l.working_unit_hashes IS NULL OR (l.published_revision > 0 AND l.published_version_id IS NULL) OR (l.workflow_status = 'in_review' AND l.handed_in IS NULL) OR (l.managed_by = 'lms' AND l.published_revision > 0 AND l.published_version_id > 0 AND (BINARY COALESCE(v.title, '') <> BINARY COALESCE(l.published_title, '') OR BINARY COALESCE(v.description, '') <> BINARY COALESCE(l.published_description, '')))) AND l.id > %d ORDER BY l.id ASC LIMIT %d",
					$l10n,
					$items,
					$vers,
					$last,
					self::BATCH_SIZE
				),
				ARRAY_A
			);
			if ( ! is_array( $rows ) || ! empty( $wpdb->last_error ) ) {
				return self::backfill_failed();
			}
			foreach ( $rows as $row ) {
				if ( ! is_array( $row ) || (int) ( $row['id'] ?? 0 ) < 1 ) {
					return self::backfill_failed();
				}
				$outcome = self::fill_row( $wpdb, $service, $row, $l10n, $vers );
				if ( is_wp_error( $outcome ) ) {
					return $outcome;
				}
				$last = (int) $row['id'];
				foreach ( $counts as $key => $unused ) {
					$counts[ $key ] += (int) ( $outcome[ $key ] ?? 0 );
				}
			}
		} while ( count( $rows ) === self::BATCH_SIZE );
		return $counts;
	}

	/**
	 * Store every item's current English source hash where it is missing.
	 *
	 * @param wpdb                              $wpdb    Database connection.
	 * @param Free_Library_Localization_Service $service Localization service.
	 * @param string                            $items   Items table.
	 * @return int|WP_Error Filled item count or a bounded failure.
	 */
	private static function fill_item_source_hashes( $wpdb, Free_Library_Localization_Service $service, $items ) {
		$filled = 0;
		$last   = 0;
		do {
			$wpdb->last_error = '';
			$rows             = $wpdb->get_results(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The items table identifier is fixed by Free_Library_Database; the cursor and batch size remain typed placeholders.
					'SELECT id, language_code, title, description FROM %i WHERE localization_source_hash IS NULL AND id > %d ORDER BY id ASC LIMIT %d',
					$items,
					$last,
					self::BATCH_SIZE
				),
				ARRAY_A
			);
			if ( ! is_array( $rows ) || ! empty( $wpdb->last_error ) ) {
				return self::backfill_failed();
			}
			foreach ( $rows as $row ) {
				if ( (int) ( $row['id'] ?? 0 ) < 1 ) {
					return self::backfill_failed();
				}
				$last             = (int) $row['id'];
				$wpdb->last_error = '';
				$updated          = $wpdb->update(
					$items,
					array( 'localization_source_hash' => $service->get_source_hash( $row ) ),
					array(
						'id'                       => (int) $row['id'],
						'localization_source_hash' => null,
					)
				);
				if ( ! empty( $wpdb->last_error ) || ! is_int( $updated ) || $updated < 0 || $updated > 1 ) {
					return self::backfill_failed();
				}
				$filled += $updated;
			}
		} while ( count( $rows ) === self::BATCH_SIZE );
		return $filled;
	}

	/**
	 * Fill one localization row and, when due, append its version.
	 *
	 * @param wpdb                              $wpdb    Database connection.
	 * @param Free_Library_Localization_Service $service Localization service.
	 * @param array<string,mixed>               $row     Joined localization, item and live-version row.
	 * @param string                            $l10n    Localizations table.
	 * @param string                            $vers    Versions table.
	 * @return array<string,int>|WP_Error Filled counts or a bounded failure.
	 */
	private static function fill_row( $wpdb, Free_Library_Localization_Service $service, array $row, $l10n, $vers ) {
		$outcome = array(
			'working_written_as'  => 0,
			'working_unit_hashes' => 0,
			'handed_in'           => 0,
			'versions_review'     => 0,
			'versions_model'      => 0,
			'conflict'            => 0,
		);
		$item    = array(
			'id'            => (int) $row['item_id'],
			'language_code' => (string) ( $row['item_language_code'] ?? '' ),
			'title'         => (string) ( $row['item_title'] ?? '' ),
			'description'   => (string) ( $row['item_description'] ?? '' ),
		);
		$current = $service->get_source_hash( $item );
		$hashes  = $service->unit_hashes( $item );
		$updates = array();
		$where   = array( 'id' => (int) $row['id'] );
		if ( null === ( $row['working_written_as'] ?? null ) ) {
			$updates['working_written_as'] = 'mcp' === ( $row['provenance'] ?? '' ) ? 'model' : 'person';
			$where['working_written_as']   = null;
			++$outcome['working_written_as'];
		}
		if ( null === ( $row['working_unit_hashes'] ?? null ) && hash_equals( $current, (string) ( $row['source_hash'] ?? '' ) ) && array() !== $hashes ) {
			$updates['working_unit_hashes'] = (string) wp_json_encode( $hashes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
			$where['working_unit_hashes']   = null;
			++$outcome['working_unit_hashes'];
		}
		$written_as = (string) ( $updates['working_written_as'] ?? $row['working_written_as'] ?? '' );
		if ( 'in_review' === (string) ( $row['workflow_status'] ?? '' ) && null === ( $row['handed_in'] ?? null ) ) {
			$by                         = 'person' === $written_as && (int) ( $row['translator_id'] ?? 0 ) > 0 ? (int) $row['translator_id'] : null;
			$updates['handed_in']       = (string) wp_json_encode(
				array(
					'by'     => $by,
					'via'    => 'person' === $written_as ? 'person' : 'agent',
					'worker' => null,
					'at'     => self::contract_time( (string) ( $row['date_modified'] ?? '' ) ),
					'note'   => '',
				),
				JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
			);
			$where['handed_in']         = null;
			$where['workflow_status']   = 'in_review';
			++$outcome['handed_in'];
		}
		$published  = (int) ( $row['published_revision'] ?? 0 );
		$version_id = (int) ( $row['published_version_id'] ?? 0 );
		$projected  = 'lms' === ( $row['managed_by'] ?? '' );
		$differs    = (string) ( $row['live_title'] ?? '' ) !== (string) ( $row['published_title'] ?? '' )
			|| (string) ( $row['live_description'] ?? '' ) !== (string) ( $row['published_description'] ?? '' );
		$due        = $published > 0 && ( $version_id < 1 || ( $projected && $differs ) );
		$superseded = $projected && $differs && $version_id > 0 ? $version_id : 0;
		$version    = null;
		if ( $due ) {
			$version                          = $projected ? self::projected_version_row( $row, $current, $hashes ) : self::version_row( $row, $current, $hashes );
			$updates['published_mode']        = $version['mode'];
			$updates['published_unit_hashes'] = $version['unit_hashes'];
			$where['published_version_id']    = $version_id > 0 ? $version_id : null;
			// The publication this version describes must still be the one
			// that was read. An unpublish between the read and the update
			// leaves a draft, and its version must not survive.
			$where['published_revision']    = $published;
			$where['published_title']       = $row['published_title'] ?? null;
			$where['published_description'] = $row['published_description'] ?? null;
			$where['published_source_hash'] = $row['published_source_hash'] ?? null;
			if ( $projected ) {
				// A projection's working text is the live text it just
				// published; whose it is follows the version's own mode.
				$updates['working_written_as'] = 'review' === $version['mode'] ? 'person' : 'model';
				$where['working_written_as']   = $row['working_written_as'] ?? null;
			}
		}
		if ( array() === $updates ) {
			return $outcome;
		}

		$in_transaction = null !== $version;
		if ( $in_transaction ) {
			$started = $wpdb->query( 'START TRANSACTION' );
			if ( false === $started ) {
				return self::backfill_failed();
			}
			$wpdb->last_error = '';
			if ( 1 !== $wpdb->insert( $vers, $version ) ) {
				$wpdb->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
				return self::backfill_failed();
			}
			$version_id = (int) $wpdb->insert_id;
			if ( $version_id < 1 ) {
				$wpdb->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
				return self::backfill_failed();
			}
			$updates['published_version_id'] = $version_id;
			if ( $superseded > 0 ) {
				$wpdb->last_error = '';
				$closed           = $wpdb->update(
					$vers,
					array( 'replaced_at' => $version['published_at'] ),
					array(
						'id'          => $superseded,
						'replaced_at' => null,
					)
				);
				if ( ! empty( $wpdb->last_error ) || 1 !== $closed ) {
					$wpdb->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
					return self::backfill_failed();
				}
			}
		}

		$wpdb->last_error = '';
		$filled           = $wpdb->update( $l10n, $updates, $where );
		if ( ! empty( $wpdb->last_error ) || ! is_int( $filled ) || $filled < 0 || $filled > 1 ) {
			if ( $in_transaction ) {
				$wpdb->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
			}
			return self::backfill_failed();
		}
		if ( 0 === $filled ) {
			// The row is no longer the one that was read. Its version goes
			// with the rolled-back transaction and a later run fills it.
			if ( $in_transaction ) {
				$wpdb->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
			}
			return array(
				'working_written_as'  => 0,
				'working_unit_hashes' => 0,
				'handed_in'           => 0,
				'versions_review'     => 0,
				'versions_model'      => 0,
				'conflict'            => 1,
			);
		}
		if ( $in_transaction ) {
			if ( false === $wpdb->query( 'COMMIT AND NO CHAIN NO RELEASE' ) ) {
				$wpdb->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
				return self::backfill_failed();
			}
			$outcome[ 'model' === $version['mode'] ? 'versions_model' : 'versions_review' ] = 1;
		}
		return $outcome;
	}

	/**
	 * Build the version a published library row is missing.
	 *
	 * @param array<string,mixed> $row     Joined localization and item row.
	 * @param string              $current Current item source hash.
	 * @param array<string,string> $hashes Current item fingerprints.
	 * @return array<string,mixed> Version row.
	 */
	private static function version_row( array $row, $current, array $hashes ): array {
		$reviewer     = (int) ( $row['reviewer_id'] ?? 0 );
		$published_at = self::published_time( $row );
		$model        = 'mcp' === ( $row['provenance'] ?? '' )
			&& (string) ( $row['published_title'] ?? '' ) === (string) ( $row['title'] ?? '' )
			&& (string) ( $row['published_description'] ?? '' ) === (string) ( $row['description'] ?? '' );
		$mode         = $model ? 'model' : 'review';
		$unit_hashes  = null;
		if ( array() !== $hashes && hash_equals( $current, (string) ( $row['published_source_hash'] ?? '' ) ) ) {
			$unit_hashes = (string) wp_json_encode( $hashes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		}
		return array(
			'item_id'       => (int) $row['item_id'],
			'language_code' => (string) ( $row['language_code'] ?? '' ),
			'title'         => (string) ( $row['published_title'] ?? '' ),
			'description'   => (string) ( $row['published_description'] ?? '' ),
			'unit_hashes'   => $unit_hashes,
			'source_hash'   => (string) ( $row['published_source_hash'] ?? '' ),
			'mode'          => $mode,
			'written_by'    => null,
			'accepted_by'   => 'review' === $mode && $reviewer > 0 ? $reviewer : null,
			'accepted_at'   => 'review' === $mode ? $published_at : null,
			'accepted_via'  => 'review' === $mode ? 'person' : null,
			'published_by'  => $reviewer > 0 ? $reviewer : null,
			'published_at'  => $published_at,
			'replaced_at'   => null,
			'machine_check' => null,
			'worker'        => null,
		);
	}

	/**
	 * Build the version one projected row is missing.
	 *
	 * The course owns its text, so the bookkeeping follows the review
	 * contract's rule for a projected publication rather than the library's
	 * channel heuristic: a manual text with a reviewer is a person's version,
	 * and everything else is a model's.
	 *
	 * @param array<string,mixed> $row     Joined localization and item row.
	 * @param string              $current Current item source hash.
	 * @param array<string,string> $hashes Current item fingerprints.
	 * @return array<string,mixed> Version row.
	 */
	private static function projected_version_row( array $row, $current, array $hashes ): array {
		$reviewer     = (int) ( $row['reviewer_id'] ?? 0 );
		$translator   = (int) ( $row['translator_id'] ?? 0 );
		$published_at = self::published_time( $row );
		$mode         = 'manual' === ( $row['provenance'] ?? '' ) && $reviewer > 0 ? 'review' : 'model';
		$unit_hashes  = null;
		if ( array() !== $hashes && hash_equals( $current, (string) ( $row['published_source_hash'] ?? '' ) ) ) {
			$unit_hashes = (string) wp_json_encode( $hashes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		}
		return array(
			'item_id'       => (int) $row['item_id'],
			'language_code' => (string) ( $row['language_code'] ?? '' ),
			'title'         => (string) ( $row['published_title'] ?? '' ),
			'description'   => (string) ( $row['published_description'] ?? '' ),
			'unit_hashes'   => $unit_hashes,
			'source_hash'   => (string) ( $row['published_source_hash'] ?? '' ),
			'mode'          => $mode,
			'written_by'    => 'review' === $mode && $translator > 0 ? $translator : null,
			'accepted_by'   => 'review' === $mode ? $reviewer : null,
			'accepted_at'   => 'review' === $mode ? $published_at : null,
			'accepted_via'  => 'review' === $mode ? 'person' : null,
			'published_by'  => null,
			'published_at'  => $published_at,
			'replaced_at'   => null,
			'machine_check' => null,
			'worker'        => null,
		);
	}

	/**
	 * Read the publication time a version records.
	 *
	 * @param array<string,mixed> $row Joined localization row.
	 * @return string Stored publication time.
	 */
	private static function published_time( array $row ): string {
		$published_at = (string) ( $row['published_at'] ?? '' );
		if ( '' === $published_at ) {
			$published_at = (string) ( $row['date_modified'] ?? '' );
		}
		if ( '' === $published_at ) {
			$published_at = current_time( 'mysql' );
		}
		return $published_at;
	}

	/**
	 * Convert a stored site time to the review contract's UTC shape.
	 *
	 * @param string $stored Stored site time.
	 * @return string Contract time.
	 */
	private static function contract_time( string $stored ): string {
		$contract = function_exists( 'get_gmt_from_date' ) ? (string) get_gmt_from_date( $stored, 'Y-m-d\TH:i:s\Z' ) : '';
		if ( 1 === preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $contract ) ) {
			return $contract;
		}
		return 1 === preg_match( '/^(\d{4}-\d{2}-\d{2})[T ](\d{2}:\d{2}:\d{2})/', $stored, $parts )
			? $parts[1] . 'T' . $parts[2] . 'Z'
			: gmdate( 'Y-m-d\TH:i:s\Z' );
	}

	/**
	 * Build a bounded backfill failure.
	 *
	 * @return WP_Error Backfill failure.
	 */
	private static function backfill_failed() {
		return new WP_Error( 'localization_record_backfill_failed', __( 'The localization record backfill could not complete.', 'free-library' ), array( 'status' => 500 ) );
	}
}

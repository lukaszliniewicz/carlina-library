<?php
/**
 * Keeping the tables of contents of a version whose identity changes while its content does not.
 *
 * A table of contents names what it was made from. A renamed file, or one that
 * was copied into the Library, is the same content under another name.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Rebind the fingerprints of one locked version.
 *
 * @phpstan-type TocFingerprintRebindScope 'draft'|'published'|'draft_stale_preserved'|'published_stale_preserved'
 * @phpstan-type TocFingerprintRebindResult array{rebound:false,reason:'toc_unavailable'|'unchanged'|'no_toc'}|array{rebound:false,reason:'stale_preserved',details:list<TocFingerprintRebindScope>}|array{rebound:true,scopes:list<TocFingerprintRebindScope>}
 */
final class Free_Library_Version_TOC_Rebind {
	/**
	 * Rebind only matching, content-verified TOC fingerprints in the caller's transaction.
	 *
	 * @param object              $version Raw locked version row as it is now.
	 * @param array<string,mixed> $changes Columns as they will be.
	 * @return array<string,mixed>|WP_Error Rebind outcome or a database/TOC error.
	 * @phpstan-return TocFingerprintRebindResult|WP_Error
	 */
	public static function locked( object $version, array $changes ) {
		if ( ! class_exists( 'Free_Library_Version_TOC_Service' ) ) {
			return array(
				'rebound' => false,
				'reason'  => 'toc_unavailable',
			);
		}
		$toc = new Free_Library_Version_TOC_Service();
		try {
			$readiness = $toc->readiness();
		} catch ( Throwable $error ) {
			return array(
				'rebound' => false,
				'reason'  => 'toc_unavailable',
			);
		}
		if ( empty( $readiness['ready'] ) ) {
			return array(
				'rebound' => false,
				'reason'  => 'toc_unavailable',
			);
		}
		$old_fingerprint = $toc->source_fingerprint( $version );
		$new_fingerprint = $toc->source_fingerprint( $changes + (array) $version );
		if ( hash_equals( (string) $old_fingerprint, (string) $new_fingerprint ) ) {
			return array(
				'rebound' => false,
				'reason'  => 'unchanged',
			);
		}
		global $wpdb;
		$table = $toc->table_name();

		$version_id = (int) $version->id;

		$valid_row_identity = static function ( $candidate ) use ( $version_id ) {
			if ( ! $candidate instanceof stdClass || ! property_exists( $candidate, 'version_id' ) || $version_id < 1 ) {
				return false;
			}
			$stored_id = $candidate->version_id;
			if ( is_int( $stored_id ) ) {
				return $stored_id > 0 && $stored_id === $version_id;
			}
			return is_string( $stored_id )
				&& 1 === preg_match( '/^[1-9][0-9]*$/D', $stored_id )
				&& $stored_id === (string) $version_id;
		};
		try {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The locked transaction read uses the canonical TOC table and must bypass cache.
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE version_id = %d FOR UPDATE", $version_id ) );
		} catch ( Throwable $error ) {
			return self::failure( 'item_file_database_unavailable' );
		}
		if ( ! empty( $wpdb->last_error ) ) {
			return self::failure( 'item_file_database_unavailable' );
		}
		if ( null === $row ) {
			return array(
				'rebound' => false,
				'reason'  => 'no_toc',
			);
		}
		if ( ! $valid_row_identity( $row ) ) {
			return self::failure( 'item_file_database_unavailable' );
		}
		$updates = array();
		$rebound = array();
		// Draft: rebind only when the stored fingerprint exactly matched the
		// pre-rename identity and the stored content hash verifies.
		$draft_fp   = (string) ( $row->draft_source_fingerprint ?? '' );
		$draft_json = (string) ( $row->draft_json ?? '' );
		$draft_hash = (string) ( $row->draft_content_hash ?? '' );
		if ( '' !== $draft_json && '' !== $draft_fp && hash_equals( $draft_fp, (string) $old_fingerprint ) ) {
			if ( '' !== $draft_hash && hash_equals( strtolower( $draft_hash ), strtolower( hash( 'sha256', $draft_json ) ) ) ) {
				$updates['draft_source_fingerprint'] = $new_fingerprint;
				$rebound[]                           = 'draft';
			} else {
				$rebound[] = 'draft_stale_preserved';
			}
		} elseif ( '' !== $draft_json && '' !== $draft_fp ) {
			$rebound[] = 'draft_stale_preserved';
		}
		$pub_fp   = (string) ( $row->published_source_fingerprint ?? '' );
		$pub_json = (string) ( $row->published_json ?? '' );
		$pub_hash = (string) ( $row->published_content_hash ?? '' );
		if ( '' !== $pub_json && '' !== $pub_fp && hash_equals( $pub_fp, (string) $old_fingerprint ) ) {
			if ( '' !== $pub_hash && hash_equals( strtolower( $pub_hash ), strtolower( hash( 'sha256', $pub_json ) ) ) ) {
				$updates['published_source_fingerprint'] = $new_fingerprint;
				$rebound[]                               = 'published';
			} else {
				$rebound[] = 'published_stale_preserved';
			}
		} elseif ( '' !== $pub_json && '' !== $pub_fp ) {
			$rebound[] = 'published_stale_preserved';
		}
		if ( empty( $updates ) ) {
			return array(
				'rebound' => false,
				'reason'  => 'stale_preserved',
				'details' => $rebound,
			);
		}
		try {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The TOC fingerprint update is part of the caller-owned transaction.
			$ok = $wpdb->update( $table, $updates, array( 'version_id' => $version_id ) );
		} catch ( Throwable $error ) {
			return self::failure( 'item_file_toc_rebind_failed' );
		}
		if ( ! is_int( $ok ) || ! in_array( $ok, array( 0, 1 ), true ) || ! empty( $wpdb->last_error ) ) {
			return self::failure( 'item_file_toc_rebind_failed' );
		}
		try {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The locked read verifies persistence in the same transaction without cache.
			$persisted = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE version_id = %d FOR UPDATE", $version_id ) );
		} catch ( Throwable $error ) {
			return self::failure( 'item_file_toc_rebind_failed' );
		}
		if ( ! empty( $wpdb->last_error ) || ! $valid_row_identity( $persisted ) ) {
			return self::failure( 'item_file_toc_rebind_failed' );
		}
		$expected = (array) $row;
		foreach ( $updates as $field => $value ) {
			$expected[ $field ] = $value;
		}
		$actual = (array) $persisted;
		ksort( $expected, SORT_STRING );
		ksort( $actual, SORT_STRING );
		if ( $expected !== $actual ) {
			return self::failure( 'item_file_toc_rebind_failed' );
		}
		return array(
			'rebound' => true,
			'scopes'  => $rebound,
		);
	}

	/**
	 * The error of a command on an item's files.
	 *
	 * @param string $code Error code.
	 */
	private static function failure( string $code ): WP_Error {
		return new WP_Error( $code, __( 'The file command could not be completed.', 'free-library' ), array( 'status' => 500 ) );
	}
}

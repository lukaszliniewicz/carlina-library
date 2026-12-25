<?php
/**
 * Keeping the tables of contents of a version whose identity changes while its content does not.
 *
 * A table of contents names what it was made from. A renamed file, one that was
 * copied into the Library or one that was moved is the same content under
 * another name. What was chosen in it elsewhere names it too, so the version
 * remembers the names it had (`former_fingerprints` in its metadata), and an
 * outline that was read out of the file is kept under the new name too.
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
	 * Rebind only matching, content-verified TOC fingerprints in the caller's transaction,
	 * and note the former fingerprint on the version. A caller that writes
	 * `source_metadata` itself does so before this, never after.
	 *
	 * @param object              $version Raw locked version row as it is now.
	 * @param array<string,mixed> $changes Columns as they will be.
	 * @param int                 $connection Number of the connection that holds the locks, when the caller knows it. On another one nothing is written.
	 * @return array<string,mixed>|WP_Error Rebind outcome or a database/TOC error.
	 * @phpstan-return TocFingerprintRebindResult|WP_Error
	 */
	public static function locked( object $version, array $changes, int $connection = 0 ) {
		if ( ! class_exists( 'Free_Library_Version_TOC_Service' ) ) {
			return array(
				'rebound' => false,
				'reason'  => 'toc_unavailable',
			);
		}
		$toc             = new Free_Library_Version_TOC_Service();
		$old_fingerprint = $toc->source_fingerprint( $version );
		$new_fingerprint = $toc->source_fingerprint( $changes + (array) $version );
		if ( ! hash_equals( (string) $old_fingerprint, (string) $new_fingerprint ) ) {
			// Whether there is a table of contents or not.
			$remembered = self::remember( (int) $version->id, (string) $old_fingerprint, (string) $new_fingerprint, $connection );
			if ( is_wp_error( $remembered ) ) {
				return $remembered;
			}
			self::keep_outline( $toc, $version, $changes );
		}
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
			// The TOC fingerprint update is part of the caller-owned transaction.
			$ok = self::write( $table, $updates, 'version_id', $version_id, $connection );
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
	 * Copy the cached outline of a version to the name it will have. Should the
	 * transaction be undone, the copy stands under a name no version has.
	 *
	 * @param object              $toc     Table of contents service.
	 * @param object              $version Version as it was.
	 * @param array<string,mixed> $changes Columns as they will be.
	 */
	private static function keep_outline( object $toc, object $version, array $changes ): void {
		if ( ! method_exists( $toc, 'navigation_cache_key' ) || ! function_exists( 'add_option' ) ) {
			return;
		}
		$outline = get_option( $toc->navigation_cache_key( $version ), null );
		if ( null === $outline ) {
			return;
		}
		// Adds only: what stands under the new name stays.
		add_option( $toc->navigation_cache_key( (object) ( $changes + (array) $version ) ), $outline, '', false );
	}

	/**
	 * Note on a version which fingerprints it had, newest last. The row is read
	 * again under the lock, so that nothing just written to it is lost.
	 *
	 * @param int    $version_id Version.
	 * @param string $old        Fingerprint it had.
	 * @param string $current    Fingerprint it has now.
	 * @param int    $connection Number of the connection, or 0.
	 * @return true|WP_Error
	 */
	private static function remember( int $version_id, string $old, string $current, int $connection ) {
		global $wpdb;
		$table = $wpdb->prefix . 'free_library_item_versions';
		try {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Locked read of the caller's transaction, on the canonical table.
			$raw = $wpdb->get_var( $wpdb->prepare( "SELECT source_metadata FROM {$table} WHERE id = %d FOR UPDATE", $version_id ) );
			if ( ! empty( $wpdb->last_error ) ) {
				return self::failure( 'item_file_database_unavailable' );
			}
			$metadata = '' === (string) $raw ? new stdClass() : json_decode( (string) $raw );
			if ( array() === $metadata ) {
				// Uploads write no details as a list.
				$metadata = new stdClass();
			}
			// What cannot be read as fields, or holds something else under the name, is left alone.
			if ( ! $metadata instanceof stdClass ) {
				return true;
			}
			$entry = $metadata->former_fingerprints ?? null;
			if ( null !== $entry && ! ( $entry instanceof stdClass && is_string( $entry->now ?? null ) && is_array( $entry->was ?? null ) ) ) {
				return true;
			}
			$was   = null !== $entry && $entry->now === $old ? $entry->was : array();
			$was[] = $old;
			$was   = array_slice( array_values( array_unique( array_diff( array_filter( $was, 'is_string' ), array( $current ) ) ) ), -10 );

			$metadata->former_fingerprints = (object) array(
				'now' => $current,
				'was' => $was,
			);
			$written = self::write( $table, array( 'source_metadata' => wp_json_encode( $metadata, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ), 'id', $version_id, $connection );
			return false === $written || ! empty( $wpdb->last_error ) ? self::failure( 'item_file_toc_rebind_failed' ) : true;
		} catch ( Throwable $error ) {
			return self::failure( 'item_file_database_unavailable' );
		}
	}

	/**
	 * Write one row in the caller's transaction. WordPress repeats a statement on
	 * a new connection when the old one is lost, and there it would be kept
	 * although the transaction is gone.
	 *
	 * @param string              $table      Table.
	 * @param array<string,mixed> $changes    Texts by column.
	 * @param string              $key        Column that names the row.
	 * @param int                 $id         Row.
	 * @param int                 $connection Number of the connection that may write, or 0 for any.
	 * @return int|false Rows changed. False as well when the connection was another one.
	 */
	private static function write( string $table, array $changes, string $key, int $id, int $connection ) {
		global $wpdb;
		if ( 0 === $connection ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Part of the caller's transaction.
			return $wpdb->update( $table, $changes, array( $key => $id ) );
		}
		$args = array( $table );
		foreach ( $changes as $column => $value ) {
			array_push( $args, $column, $value );
		}
		array_push( $args, $key, $id, $connection );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Fixed clauses and typed placeholders.
		$changed = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET ' . implode( ', ', array_fill( 0, count( $changes ), '%i = %s' ) ) . ' WHERE %i = %d AND CONNECTION_ID() = %d', ...$args ) );
		if ( 0 === $changed ) {
			// The row was so already, unless this is another connection.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Asks the connection itself.
			return (int) $wpdb->get_var( 'SELECT CONNECTION_ID()' ) === $connection ? 0 : false;
		}
		return 1 === $changed ? 1 : false;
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

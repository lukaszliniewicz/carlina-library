<?php
/**
 * Database-only withdrawal of one LMS-owned Library root.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The host publisher retains policy and transaction ownership. */
final class Free_Library_LMS_Projection_Withdrawal {
	/**
	 * Hide the exact current root without changing its retained media or history.
	 *
	 * The caller must lock and authorize the published host course first. This
	 * boundary never starts, completes or compensates the caller's transaction.
	 *
	 * @param int $course_id LMS course identity.
	 * @param int $published_revision_id Retained immutable host revision.
	 * @param int $root_item_id Exact root from the locked host course.
	 * @return array{root_item_id:int,content_revision:int}|WP_Error Caller-pending result.
	 */
	public static function withdraw( int $course_id, int $published_revision_id, int $root_item_id ): array|WP_Error {
		global $wpdb;
		if ( $course_id < 1 || $published_revision_id < 1 || $root_item_id < 1 ) {
			return self::failure( 'library_projection_withdrawal_invalid', 400 );
		}
		try {
			if ( true !== Free_Library_Transaction_State::is_active( $wpdb ) ) {
				return self::failure( 'library_projection_transaction_required', 503 );
			}
			$table       = Free_Library_Database::instance()->get_table_name( 'items' );
			$engine      = self::read(
				$wpdb,
				$wpdb->prepare( 'SELECT TABLE_NAME AS table_name, ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', $table )
			);
			$engine_name = $engine[0]['table_name'] ?? null;
			if ( null === $engine || 1 !== count( $engine ) || $table !== $engine_name || 'InnoDB' !== ( $engine[0]['engine'] ?? null ) ) {
				return self::failure( 'library_projection_withdrawal_unavailable', 503 );
			}
			$rows = self::read( $wpdb, $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d LIMIT 2 FOR UPDATE', $table, $root_item_id ) );
			if ( null === $rows ) {
				return self::failure();
			}
			if ( 1 !== count( $rows ) ) {
				return self::failure( 'library_projection_item_missing', 409 );
			}
			$row = $rows[0];
			if ( ! self::integer( $row['id'] ?? null ) || $root_item_id !== (int) $row['id'] || ! self::integer( $row['content_revision'] ?? null ) || ! is_string( $row['extra_data'] ?? null ) ) {
				return self::failure();
			}
			$classification = Free_Library_LMS_Projection_Classifier::classify( $row );
			$marker         = json_decode( $row['extra_data'], true );
			if ( 'owned' !== $classification['kind'] || $course_id !== $classification['course_id'] || ! is_array( $marker ) || ! in_array( $classification['entity_type'], array( '', 'course' ), true ) ) {
				return self::failure( 'library_projection_item_ownership_conflict', 409 );
			}
			if ( isset( $marker['lms_projection_detached_revision'] ) || ( array_key_exists( 'lms_entity_id', $marker ) && ( ! self::integer( $marker['lms_entity_id'] ) || $course_id !== (int) $marker['lms_entity_id'] ) ) || ( array_key_exists( 'lms_revision_id', $marker ) && ( ! self::integer( $marker['lms_revision_id'] ) || $published_revision_id !== (int) $marker['lms_revision_id'] ) ) ) {
				return self::failure( 'library_projection_stale_revision', 409 );
			}
			$revision = (int) $row['content_revision'];
			if ( 'draft' === ( $row['status'] ?? null ) && in_array( $row['is_unlisted'] ?? null, array( 1, '1' ), true ) ) {
				return self::active( $wpdb ) ? array(
					'root_item_id'     => $root_item_id,
					'content_revision' => $revision,
				) : self::failure();
			}
			if ( 'publish' !== ( $row['status'] ?? null ) || ! in_array( $row['is_unlisted'] ?? null, array( 0, '0', 1, '1' ), true ) || PHP_INT_MAX === $revision || ! self::active( $wpdb ) ) {
				return self::failure( 'library_projection_stale_revision', 409 );
			}
			$date_modified = current_time( 'mysql', true );
			$updated       = self::query( $wpdb, $wpdb->prepare( 'UPDATE %i SET status = %s, is_unlisted = %d, content_revision = %d, date_modified = %s WHERE id = %d AND content_revision = %d AND status = %s', $table, 'draft', 1, $revision + 1, $date_modified, $root_item_id, $revision, 'publish' ) );
			if ( 1 !== $updated['count'] || '' !== $updated['error'] || ! self::active( $wpdb ) ) {
				return self::failure();
			}
			$after = self::read( $wpdb, $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d LIMIT 2 FOR UPDATE', $table, $root_item_id ) );
			if ( null === $after || 1 !== count( $after ) || array_keys( $row ) !== array_keys( $after[0] ) ) {
				return self::failure();
			}
			$postimage   = $after[0];
			$stored_date = $postimage['date_modified'] ?? null;
			if ( 'draft' !== ( $postimage['status'] ?? null ) || ! in_array( $postimage['is_unlisted'] ?? null, array( 1, '1' ), true ) || ! self::integer( $postimage['content_revision'] ?? null ) || $revision + 1 !== (int) $postimage['content_revision'] || $date_modified !== $stored_date ) {
				return self::failure();
			}
			foreach ( $row as $field => $value ) {
				if ( ! in_array( $field, array( 'status', 'is_unlisted', 'content_revision', 'date_modified' ), true ) && $value !== $postimage[ $field ] ) {
					return self::failure();
				}
			}
			return self::active( $wpdb ) ? array(
				'root_item_id'     => $root_item_id,
				'content_revision' => $revision + 1,
			) : self::failure();
		} catch ( Throwable $error ) {
			return self::failure();
		}
	}

	/**
	 * Capture native result evidence before a state probe can clear diagnostics.
	 *
	 * @param wpdb   $database Current WordPress database connection.
	 * @param string $sql Prepared finite query.
	 * @return list<array<string,mixed>>|null Exact native rows or invalid evidence.
	 */
	private static function read( wpdb $database, string $sql ): ?array {
		$native = self::query( $database, $sql );
		$count  = $native['count'];
		$rows   = $native['rows'];
		if ( ! is_int( $count ) || $count < 0 || $count > 2 || '' !== $native['error'] || ! is_array( $rows ) || ! array_is_list( $rows ) || count( $rows ) !== $count ) {
			return null;
		}
		$result = array();
		foreach ( $rows as $row ) {
			if ( ! $row instanceof stdClass || stdClass::class !== get_class( $row ) ) {
				return null;
			}
			$result[] = get_object_vars( $row );
		}
		return $result;
	}

	/**
	 * Capture wpdb's actual public native evidence, including malformed values.
	 *
	 * @phpstan-impure
	 * @param wpdb   $database Current caller connection.
	 * @param string $sql Prepared fixed-table statement.
	 * @return array{count:mixed,error:mixed,rows:mixed} Native result evidence.
	 */
	private static function query( wpdb $database, string $sql ): array {
		$database->last_error = '';
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Every caller supplies a prepared statement over the canonical items table or its exact engine admission.
		$count  = $database->query( $sql );
		$native = get_object_vars( $database );
		return array(
			'count' => $count,
			'error' => $native['last_error'] ?? null,
			'rows'  => $native['last_result'] ?? null,
		);
	}

	/**
	 * Prove a positive canonical identity without coercing malformed values.
	 *
	 * @param mixed $value Native positive canonical decimal integer.
	 * @return bool Whether conversion retains its exact identity.
	 */
	private static function integer( $value ): bool {
		return ( is_int( $value ) && $value > 0 ) || ( is_string( $value ) && 1 === preg_match( '/^[1-9][0-9]*$/D', $value ) && (string) (int) $value === $value );
	}

	/**
	 * Reprove the caller's current transaction.
	 *
	 * @phpstan-impure
	 * @param wpdb $database Retained caller connection.
	 * @return bool Whether the caller scope remains active.
	 */
	private static function active( wpdb $database ): bool {
		return true === Free_Library_Transaction_State::is_active( $database );
	}

	/**
	 * Keep diagnostics finite and independent of wpdb or provider error text.
	 *
	 * @param string $code Finite failure code.
	 * @param int    $status Finite HTTP status.
	 * @return WP_Error Safe public failure without database diagnostics.
	 */
	private static function failure( string $code = 'library_projection_withdrawal_failed', int $status = 500 ): WP_Error {
		return new WP_Error( $code, 'The Library projection could not be withdrawn safely.', array( 'status' => $status ) );
	}
}

<?php
/**
 * Atomic cleanup for the trusted BuddyPress group-deletion event.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Removes only the captured group-owned collection cohort and direct records. */
final class Free_Library_Group_Collection_Cleanup {
	/**
	 * Handle an already-authorized internal group-deletion event.
	 *
	 * @param int $group_id Deleted BuddyPress group.
	 * @return array{group_id:int,collection_ids:int[],removed_collections:int,removed_relationships:int,removed_grants:int}|WP_Error
	 */
	public static function remove( int $group_id ): array|WP_Error {
		if ( $group_id <= 0 ) {
			return new WP_Error( 'group_collection_cleanup_invalid', __( 'Invalid group collection cleanup.', 'free-library' ), array( 'status' => 400 ) );
		}
		$db = $GLOBALS['wpdb'] ?? null;
		if ( ! $db instanceof wpdb ) {
			return self::unavailable();
		}
		try {
			$tables = self::tables();
			if ( is_wp_error( $tables ) ) {
				return $tables;
			}
			$token = self::admit( $db, $tables );
		} catch ( Throwable $error ) {
			return self::unavailable();
		}
		if ( is_wp_error( $token ) ) {
			return $token;
		}
		try {
			$started = self::db( $db, 'query', array( 'START TRANSACTION' ) );
			$active  = self::transaction_state( $db );
			$owned   = self::owns_session( $db, $token );
			if ( ! in_array( $started, array( 0, 1 ), true ) || true !== $active || ! $owned ) {
				return self::abort( $db, self::unavailable( null === $active || ! $owned ), $token );
			}
			$result = self::apply_locked( $db, $group_id, $tables, $token );
			if ( is_wp_error( $result ) ) {
				return self::abort( $db, $result, $token );
			}
			if ( true !== self::transaction_state( $db ) || ! self::owns_session( $db, $token ) ) {
				return self::abort( $db, self::unavailable( true ), $token );
			}
			$committed = self::db( $db, 'query', array( 'COMMIT AND NO CHAIN NO RELEASE' ) );
			$idle      = self::transaction_state( $db );
			if ( ! in_array( $committed, array( 0, 1 ), true ) || false !== $idle || ! self::owns_session( $db, $token ) ) {
				return self::abort( $db, self::unavailable( true ), $token );
			}
			if ( class_exists( 'Free_Library_Share_Links', false ) ) {
				Free_Library_Share_Links::delete_of_objects( 'collection', $result['collection_ids'] );
			}
			return $result;
		} catch ( Throwable $error ) {
			return self::abort( $db, self::unavailable(), $token );
		}
	}

	/**
	 * Resolve only this operation's fixed table map.
	 *
	 * @return array{collections:string,collection_relationships:string,shared_access:string}|WP_Error
	 */
	private static function tables(): array|WP_Error {
		$tables = array();
		foreach ( array( 'collections', 'collection_relationships', 'shared_access' ) as $name ) {
			$table = Free_Library_Database::instance()->get_table_name( $name );
			if ( ! is_string( $table ) || '' === $table ) {
				return self::unavailable();
			}
			$tables[ $name ] = $table;
		}
		return array(
			'collections'              => $tables['collections'],
			'collection_relationships' => $tables['collection_relationships'],
			'shared_access'            => $tables['shared_access'],
		);
	}

	/**
	 * Check a finite call on the captured object and contain its diagnostics.
	 *
	 * @param wpdb         $owner Captured database object.
	 * @param string       $method Finite database method.
	 * @param array<mixed> $arguments Arguments.
	 * @return mixed
	 */
	private static function db( wpdb $owner, string $method, array $arguments ): mixed {
		if ( ! self::same_object( $owner ) ) {
			return self::unavailable();
		}
		$previous = null;
		try {
			$previous = $owner->suppress_errors( true );
			if ( ! self::valid_suppression( $previous ) || ! self::same_object( $owner ) ) {
				return self::unavailable();
			}
			$owner->last_error = '';
			$result           = $owner->$method( ...$arguments );
			if ( ! self::clean( $owner ) ) {
				return self::unavailable();
			}
			return $result;
		} catch ( Throwable $error ) {
			return self::unavailable();
		} finally {
			$owner->last_error = '';
			if ( self::valid_suppression( $previous ) ) {
				try {
					$owner->suppress_errors( $previous );
				} catch ( Throwable $error ) {
					return self::unavailable();
				}
			}
		}
	}

	/**
	 * Require idle transactional storage, then establish fresh session ownership.
	 *
	 * @param wpdb                $db Captured database object.
	 * @param array<string,string> $tables Fixed table map.
	 * @return string|WP_Error Private token or unavailable storage.
	 */
	private static function admit( wpdb $db, array $tables ): string|WP_Error {
		$autocommit = self::db( $db, 'get_var', array( 'SELECT @@SESSION.autocommit' ) );
		if ( ! in_array( $autocommit, array( 1, '1' ), true ) || false !== self::transaction_state( $db ) ) {
			return self::unavailable();
		}
		foreach ( $tables as $table ) {
			$sql = self::db( $db, 'prepare', array( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', $table ) );
			if ( ! is_string( $sql ) || '' === $sql ) {
				return self::unavailable();
			}
			$engine = self::db( $db, 'get_var', array( $sql ) );
			if ( null === $engine || ( is_string( $engine ) && 'innodb' !== strtolower( $engine ) ) ) {
				return new WP_Error( 'collection_storage_unavailable', __( 'The collection storage is not ready.', 'free-library' ), array( 'status' => 503 ) );
			}
			if ( ! is_string( $engine ) ) {
				return self::unavailable();
			}
		}
		try {
			$token = bin2hex( random_bytes( 16 ) );
		} catch ( Throwable $error ) {
			return self::unavailable();
		}
		$sql = self::db( $db, 'prepare', array( 'SET @free_library_group_collection_cleanup_owner = %s', $token ) );
		if ( ! is_string( $sql ) || '' === $sql || ! in_array( self::db( $db, 'query', array( $sql ) ), array( 0, 1 ), true ) ) {
			return self::unavailable();
		}
		$autocommit = self::db( $db, 'get_var', array( 'SELECT @@SESSION.autocommit' ) );
		return in_array( $autocommit, array( 1, '1' ), true ) && false === self::transaction_state( $db ) && self::owns_session( $db, $token ) ? $token : self::unavailable();
	}

	/**
	 * Reuse the established passive transaction probe on the captured object.
	 *
	 * @param wpdb $db Captured database object.
	 * @return bool|null Active, idle, or unavailable.
	 * @phpstan-impure
	 */
	private static function transaction_state( wpdb $db ): ?bool {
		try {
			return Free_Library_Transaction_State::is_active( $db );
		} catch ( Throwable $error ) {
			return null;
		}
	}

	/**
	 * Prove this invocation still owns the same session.
	 *
	 * @param wpdb   $db Captured database object.
	 * @param string $token Admitted token.
	 * @return bool
	 */
	private static function owns_session( wpdb $db, string $token ): bool {
		return self::db( $db, 'get_var', array( 'SELECT @free_library_group_collection_cleanup_owner' ) ) === $token;
	}

	/**
	 * End only an owned attempt, and confirm rollback only on the same session.
	 *
	 * @param wpdb     $db Captured database object.
	 * @param WP_Error $error Original failure.
	 * @param string   $token Admitted token.
	 * @return WP_Error
	 */
	private static function abort( wpdb $db, WP_Error $error, string $token ): WP_Error {
		if ( ! self::owns_session( $db, $token ) ) {
			return self::unavailable( true );
		}
		$active = self::transaction_state( $db );
		if ( null === $active ) {
			return self::unavailable( true );
		}
		if ( false === $active ) {
			return self::owns_session( $db, $token ) ? $error : self::unavailable( true );
		}
		if ( ! self::owns_session( $db, $token ) ) {
			return self::unavailable( true );
		}
		$result = self::db( $db, 'query', array( 'ROLLBACK AND NO CHAIN NO RELEASE' ) );
		return in_array( $result, array( 0, 1 ), true ) && false === self::transaction_state( $db ) && self::owns_session( $db, $token ) ? $error : self::unavailable( true );
	}

	/**
	 * Admit canonical database IDs without narrowing malformed or oversized data.
	 *
	 * @param mixed $value Database value.
	 * @param bool  $positive Require a positive value instead of allowing zero.
	 * @return int|false
	 */
	private static function stored_id( mixed $value, bool $positive = true ): int|false {
		if ( is_int( $value ) ) {
			return $value >= ( $positive ? 1 : 0 ) ? $value : false;
		}
		if ( ! is_string( $value ) || 1 !== preg_match( '/^(0|[1-9][0-9]*)$/D', $value ) ) {
			return false;
		}
		$maximum = (string) PHP_INT_MAX;
		if ( strlen( $value ) > strlen( $maximum ) || ( strlen( $value ) === strlen( $maximum ) && strcmp( $value, $maximum ) > 0 ) || ( $positive && '0' === $value ) ) {
			return false;
		}
		return (int) $value;
	}

	/**
	 * Validate an ascending bounded native ID result without coercion.
	 *
	 * @param mixed $rows Native associative rows.
	 * @param int   $limit Maximum accepted rows.
	 * @return int[]|WP_Error
	 */
	private static function ids( mixed $rows, int $limit ): array|WP_Error {
		if ( ! is_array( $rows ) || ! array_is_list( $rows ) || count( $rows ) > $limit ) {
			return self::unavailable();
		}
		$ids      = array();
		$previous = 0;
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || array( 'id' ) !== array_keys( $row ) ) {
				return self::unavailable();
			}
			$id = self::stored_id( $row['id'] );
			if ( false === $id || $id <= $previous ) {
				return self::unavailable();
			}
			$ids[]    = $id;
			$previous = $id;
		}
		return $ids;
	}

	/**
	 * Execute one bounded prepared native-row read.
	 *
	 * @param wpdb         $db Captured database object.
	 * @param string       $template Fixed SQL template.
	 * @param array<mixed> $arguments Bound values.
	 * @return mixed
	 */
	private static function rows( wpdb $db, string $template, array $arguments ): mixed {
		$sql = self::db( $db, 'prepare', array_merge( array( $template ), $arguments ) );
		return is_string( $sql ) && '' !== $sql ? self::db( $db, 'get_results', array( $sql, ARRAY_A ) ) : self::unavailable();
	}

	/**
	 * Lock, remove, and prove the captured cohort without a later group-wide write.
	 *
	 * @param wpdb                 $db Captured database object.
	 * @param int                  $group_id Deleted group.
	 * @param array<string,string> $tables Fixed table map.
	 * @param string               $token Admitted session token.
	 * @return array{group_id:int,collection_ids:int[],removed_collections:int,removed_relationships:int,removed_grants:int}|WP_Error
	 */
	private static function apply_locked( wpdb $db, int $group_id, array $tables, string $token ): array|WP_Error {
		$ids = self::ids( self::rows( $db, 'SELECT id FROM %i WHERE bp_group_id = %d ORDER BY id ASC LIMIT 201 FOR UPDATE', array( $tables['collections'], $group_id ) ), 200 );
		if ( is_wp_error( $ids ) ) {
			return $ids;
		}
		$receipt = array(
			'group_id'              => $group_id,
			'collection_ids'        => $ids,
			'removed_collections'   => count( $ids ),
			'removed_relationships' => 0,
			'removed_grants'        => 0,
		);
		if ( array() === $ids ) {
			return $receipt;
		}
		$placeholders = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );
		$children     = self::ids( self::rows( $db, 'SELECT id FROM %i WHERE parent_id IN (' . $placeholders . ') AND id NOT IN (' . $placeholders . ') ORDER BY id ASC LIMIT 1 FOR UPDATE', array_merge( array( $tables['collections'] ), $ids, $ids ) ), 1 );
		if ( is_wp_error( $children ) ) {
			return $children;
		}
		if ( array_intersect( $children, $ids ) ) {
			return self::unavailable();
		}
		if ( array() !== $children ) {
			return new WP_Error( 'group_collection_cleanup_children', __( 'A group collection still has child collections outside the group.', 'free-library' ), array( 'status' => 409 ) );
		}
		foreach ( array( 'collection_relationships', 'shared_access', 'collections' ) as $name ) {
			if ( true !== self::transaction_state( $db ) || ! self::owns_session( $db, $token ) ) {
				return self::unavailable( true );
			}
			$column    = 'collection_relationships' === $name ? 'collection_id' : ( 'shared_access' === $name ? 'entity_id' : 'id' );
			$condition = 'shared_access' === $name ? "entity_type = 'collection' AND " : '';
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Finite internal identifiers and generated placeholders; every value is bound below.
			$template  = 'DELETE FROM %i WHERE ' . $condition . $column . ' IN (' . $placeholders . ')';
			$arguments = array_merge( array( $tables[ $name ] ), $ids );
			if ( 'collections' === $name ) {
				$template   .= ' AND bp_group_id = %d';
				$arguments[] = $group_id;
			}
			$template   .= ' AND @free_library_group_collection_cleanup_owner = %s';
			$arguments[] = $token;
			$sql         = self::db( $db, 'prepare', array_merge( array( $template ), $arguments ) );
			$removed     = is_string( $sql ) && '' !== $sql ? self::db( $db, 'query', array( $sql ) ) : false;
			if ( ! is_int( $removed ) || $removed < 0 || ( 'collections' === $name && count( $ids ) !== $removed ) ) {
				return self::unavailable();
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Finite internal identifiers and generated placeholders; every value is bound below.
			$remaining = self::rows( $db, 'SELECT ' . $column . ' AS id FROM %i WHERE ' . $condition . $column . ' IN (' . $placeholders . ') ORDER BY ' . $column . ' ASC LIMIT 1', array_merge( array( $tables[ $name ] ), $ids ) );
			if ( array() !== $remaining ) {
				return self::unavailable();
			}
			if ( 'collection_relationships' === $name ) {
				$receipt['removed_relationships'] = $removed;
			} elseif ( 'shared_access' === $name ) {
				$receipt['removed_grants'] = $removed;
			}
		}
		return $receipt;
	}

	/**
	 * Return only a neutral transaction failure.
	 *
	 * @param bool $uncertain Completion could not be verified.
	 * @return WP_Error
	 */
	private static function unavailable( bool $uncertain = false ): WP_Error {
		$data = array( 'status' => 500 );
		if ( $uncertain ) {
			$data['transaction_outcome'] = 'unverified';
		}
		return new WP_Error( 'group_collection_cleanup_unavailable', __( 'Group collections could not be removed.', 'free-library' ), $data );
	}

	/**
	 * Validate the native suppression result before using it for restoration.
	 *
	 * @param mixed $value Native response.
	 * @return bool
	 */
	private static function valid_suppression( mixed $value ): bool {
		return is_bool( $value );
	}

	/**
	 * Inspect diagnostics and object continuity at their native boundary.
	 *
	 * @param wpdb $owner Captured database object.
	 * @return bool
	 */
	private static function clean( wpdb $owner ): bool {
		return '' === $owner->last_error && self::same_object( $owner );
	}

	/**
	 * Prove captured object continuity without using a replacement global handle.
	 *
	 * @param wpdb $owner Captured database object.
	 * @return bool
	 * @phpstan-impure
	 */
	private static function same_object( wpdb $owner ): bool {
		return ( $GLOBALS['wpdb'] ?? null ) === $owner;
	}
}

<?php
/**
 * Checked, bounded desired-state changes to direct collection membership.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Owns only explicit direct-member additions and removals. */
final class Free_Library_Collection_Membership_Service {
	/**
	 * Canonicalize an explicit intent without database or policy effects.
	 *
	 * @param mixed $input Supplied add/remove intent.
	 * @return array{add_item_ids:int[],remove_item_ids:int[]}|WP_Error
	 */
	public static function normalize( mixed $input ): array|WP_Error {
		$intent = self::intent( $input );
		return is_wp_error( $intent ) ? $intent : array(
			'add_item_ids'    => $intent['add'],
			'remove_item_ids' => $intent['remove'],
		);
	}

	/**
	 * Mutate only requested pairs under current-principal collection authority.
	 *
	 * @param int   $collection_id Target collection.
	 * @param mixed $input Bounded add/remove intent.
	 * @param int   $actor_id Explicit current WordPress principal.
	 * @return array{id:int,add_item_ids:int[],remove_item_ids:int[],added_count:int,removed_count:int,changed:bool}|WP_Error
	 */
	public static function mutate( int $collection_id, mixed $input, int $actor_id ): array|WP_Error {
		$intent = self::intent( $input );
		if ( $collection_id <= 0 || is_wp_error( $intent ) ) {
			return self::invalid();
		}
		$db = $GLOBALS['wpdb'] ?? null;
		if ( ! $db instanceof wpdb ) {
			return self::unavailable();
		}
		try {
			$principal = self::principal( $db, $actor_id );
			if ( is_wp_error( $principal ) ) {
				return $principal;
			}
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
			$result = self::apply_locked( $db, $collection_id, $intent, $actor_id, $tables, $token );
			if ( is_wp_error( $result ) ) {
				return self::abort( $db, true === self::transaction_state( $db ) ? $result : self::unavailable( true ), $token );
			}
			if ( true !== self::transaction_state( $db ) || ! self::owns_session( $db, $token ) ) {
				return self::abort( $db, self::unavailable( true ), $token );
			}
			$principal = self::principal( $db, $actor_id );
			if ( is_wp_error( $principal ) ) {
				return self::abort( $db, $principal, $token );
			}
			$committed = self::db( $db, 'query', array( 'COMMIT AND NO CHAIN NO RELEASE' ) );
			$idle      = self::transaction_state( $db );
			if ( ! in_array( $committed, array( 0, 1 ), true ) || false !== $idle || ! self::owns_session( $db, $token ) ) {
				return self::abort( $db, self::unavailable( true ), $token );
			}
			// A replacement principal cannot receive the committed target identity.
			return true === self::principal( $db, $actor_id ) ? $result : self::unavailable( true );
		} catch ( Throwable $error ) {
			return self::abort( $db, self::unavailable( true !== self::transaction_state( $db ) ), $token );
		}
	}

	/**
	 * Validate the supplied bound before deduplicating and canonicalizing intent.
	 *
	 * @param mixed $input Supplied intent.
	 * @return array{add:int[],remove:int[],union:int[]}|WP_Error
	 */
	private static function intent( mixed $input ): array|WP_Error {
		if ( ! is_array( $input ) || array_is_list( $input ) || array_diff( array_keys( $input ), array( 'add_item_ids', 'remove_item_ids' ) ) ) {
			return self::invalid();
		}
		$lists = array();
		$total = 0;
		foreach ( array( 'add_item_ids', 'remove_item_ids' ) as $key ) {
			$list = array_key_exists( $key, $input ) ? $input[ $key ] : array();
			if ( ! is_array( $list ) || ! array_is_list( $list ) ) {
				return self::invalid();
			}
			$total += count( $list );
			if ( $total > 200 ) {
				return self::invalid();
			}
			$unique = array();
			foreach ( $list as $id ) {
				if ( ! is_int( $id ) || $id <= 0 ) {
					return self::invalid();
				}
				$unique[ $id ] = $id;
			}
			$lists[ $key ] = array_values( $unique );
			sort( $lists[ $key ], SORT_NUMERIC );
		}
		$add    = $lists['add_item_ids'];
		$remove = $lists['remove_item_ids'];
		if ( array_intersect( $add, $remove ) ) {
			return self::invalid();
		}
		$union = array_merge( $add, $remove );
		sort( $union, SORT_NUMERIC );
		return array(
			'add'    => $add,
			'remove' => $remove,
			'union'  => $union,
		);
	}

	/**
	 * Resolve only the fixed table map consumed by this owner.
	 *
	 * @return array{items:string,collections:string,collection_relationships:string}|WP_Error
	 */
	private static function tables(): array|WP_Error {
		$tables = array();
		foreach ( array( 'items', 'collections', 'collection_relationships' ) as $name ) {
			$table = Free_Library_Database::instance()->get_table_name( $name );
			if ( ! is_string( $table ) || '' === $table ) {
				return self::unavailable();
			}
			$tables[ $name ] = $table;
		}
		return array(
			'items'                    => $tables['items'],
			'collections'              => $tables['collections'],
			'collection_relationships' => $tables['collection_relationships'],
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
			if ( '' === $engine ) {
				return self::unavailable();
			}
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
		$sql = self::db( $db, 'prepare', array( 'SET @free_library_collection_membership_owner = %s', $token ) );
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
		return self::db( $db, 'get_var', array( 'SELECT @free_library_collection_membership_owner' ) ) === $token;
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
	 * Verify native row values without introducing a wider schema validator.
	 *
	 * @param mixed $row Database row.
	 * @return bool
	 */
	private static function native_row( mixed $row ): bool {
		if ( ! is_array( $row ) ) {
			return false;
		}
		foreach ( $row as $value ) {
			if ( null !== $value && ! is_scalar( $value ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Lock the complete requested item set in ascending identity order.
	 *
	 * @param wpdb  $db Captured database object.
	 * @param string $table Items table.
	 * @param int[]  $union Requested IDs.
	 * @return array<int,array<string,mixed>>|WP_Error
	 */
	private static function lock_items( wpdb $db, string $table, array $union ): array|WP_Error {
		if ( array() === $union ) {
			return array();
		}
		$placeholders = implode( ', ', array_fill( 0, count( $union ), '%d' ) );
		$sql          = self::db( $db, 'prepare', array_merge( array( 'SELECT * FROM %i WHERE id IN (' . $placeholders . ') ORDER BY id ASC FOR UPDATE', $table ), $union ) );
		if ( ! is_string( $sql ) || '' === $sql ) {
			return self::unavailable();
		}
		$rows = self::db( $db, 'get_results', array( $sql, ARRAY_A ) );
		if ( ! is_array( $rows ) || ! array_is_list( $rows ) ) {
			return self::unavailable();
		}
		$items = array();
		foreach ( $rows as $row ) {
			if ( ! self::native_row( $row ) ) {
				return self::unavailable();
			}
			$id = self::stored_id( $row['id'] ?? null );
			if ( false === $id || ! in_array( $id, $union, true ) || isset( $items[ $id ] ) ) {
				return self::unavailable();
			}
			$items[ $id ] = $row;
		}
		return $items;
	}

	/**
	 * Read the exact collection row under its lock.
	 *
	 * @param wpdb  $db Captured database object.
	 * @param string $table Collections table.
	 * @param int    $collection_id Target ID.
	 * @return array<string,mixed>|WP_Error
	 */
	private static function collection( wpdb $db, string $table, int $collection_id ): array|WP_Error {
		$sql = self::db( $db, 'prepare', array( 'SELECT * FROM %i WHERE id = %d LIMIT 2 FOR UPDATE', $table, $collection_id ) );
		if ( ! is_string( $sql ) || '' === $sql ) {
			return self::unavailable();
		}
		$rows = self::db( $db, 'get_results', array( $sql, ARRAY_A ) );
		if ( ! is_array( $rows ) || ! array_is_list( $rows ) || count( $rows ) > 1 ) {
			return self::unavailable();
		}
		if ( array() === $rows ) {
			return new WP_Error( 'rest_collection_not_found', __( 'Invalid collection ID.', 'free-library' ), array( 'status' => 404 ) );
		}
		$row = $rows[0];
		if ( ! self::native_row( $row ) || self::stored_id( $row['id'] ?? null ) !== $collection_id || false === self::stored_id( $row['author_id'] ?? null, false ) || false === self::stored_id( $row['bp_group_id'] ?? null, false ) || ! isset( $row['date_modified'] ) || ! is_string( $row['date_modified'] ) ) {
			return self::unavailable();
		}
		return $row;
	}

	/**
	 * Read only the requested direct relationship pairs.
	 *
	 * @param wpdb  $db Captured database object.
	 * @param string $table Relationships table.
	 * @param int    $collection_id Target collection.
	 * @param int[]  $union Requested IDs.
	 * @return array<int,true>|WP_Error
	 */
	private static function pairs( wpdb $db, string $table, int $collection_id, array $union ): array|WP_Error {
		if ( array() === $union ) {
			return array();
		}
		$placeholders = implode( ', ', array_fill( 0, count( $union ), '%d' ) );
		$sql          = self::db( $db, 'prepare', array_merge( array( 'SELECT collection_id, item_id FROM %i WHERE collection_id = %d AND item_id IN (' . $placeholders . ') ORDER BY item_id FOR UPDATE', $table, $collection_id ), $union ) );
		if ( ! is_string( $sql ) || '' === $sql ) {
			return self::unavailable();
		}
		$rows = self::db( $db, 'get_results', array( $sql, ARRAY_A ) );
		if ( ! is_array( $rows ) || ! array_is_list( $rows ) ) {
			return self::unavailable();
		}
		$members = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || self::stored_id( $row['collection_id'] ?? null ) !== $collection_id ) {
				return self::unavailable();
			}
			$id = self::stored_id( $row['item_id'] ?? null );
			if ( false === $id || ! in_array( $id, $union, true ) || isset( $members[ $id ] ) ) {
				return self::unavailable();
			}
			$members[ $id ] = true;
		}
		ksort( $members, SORT_NUMERIC );
		return $members;
	}

	/**
	 * Evaluate only the existing collection-management or new-attachment policy.
	 *
	 * @param wpdb                $db Captured database object.
	 * @param bool                $collection Whether to evaluate collection authority.
	 * @param array<string,mixed> $row Locked raw row.
	 * @param int                 $collection_id Target collection.
	 * @param int                 $actor_id Current principal.
	 * @return bool|WP_Error Exact allow or a contained failure.
	 */
	private static function permitted( wpdb $db, bool $collection, array $row, int $collection_id, int $actor_id ): bool|WP_Error {
		$previous = null;
		try {
			if ( ! self::same_object( $db ) ) {
				return self::unavailable();
			}
			$previous = $db->suppress_errors( true );
			if ( ! self::valid_suppression( $previous ) ) {
				return self::unavailable();
			}
			$db->last_error = '';
			$principal      = self::principal( $db, $actor_id );
			if ( is_wp_error( $principal ) ) {
				return $principal;
			}
			$result    = $collection ? free_library_user_can_manage_collection( (object) $row, $actor_id ) : free_library_user_can_attach_item_to_collection( (object) $row, $collection_id, $actor_id, false );
			$principal = self::principal( $db, $actor_id );
			if ( is_wp_error( $principal ) ) {
				return $principal;
			}
			return self::clean_diagnostics( $db ) ? true === $result : self::unavailable();
		} catch ( Throwable $error ) {
			return self::unavailable();
		} finally {
			$db->last_error = '';
			if ( self::valid_suppression( $previous ) ) {
				try {
					$db->suppress_errors( $previous );
				} catch ( Throwable $error ) {
					return self::unavailable();
				}
			}
		}
	}

	/**
	 * Inspect fresh diagnostics after a policy callback may have used storage.
	 *
	 * @param wpdb $db Captured database object.
	 * @return bool
	 */
	private static function clean_diagnostics( wpdb $db ): bool {
		return '' === $db->last_error && self::same_object( $db );
	}

	/**
	 * Validate the clock result at its native boundary before SQL binding.
	 *
	 * @param mixed $value Clock response.
	 * @return bool
	 */
	private static function valid_time( mixed $value ): bool {
		return is_string( $value ) && '' !== $value;
	}

	/**
	 * Apply the finite intent, preserving every omitted relationship and raw field.
	 *
	 * @param wpdb                                      $db Captured database object.
	 * @param int                                       $collection_id Target collection.
	 * @param array{add:int[],remove:int[],union:int[]} $intent Canonical intent.
	 * @param int                                       $actor_id Current principal.
	 * @param array<string,string>                      $tables Fixed table map.
	 * @param string                                    $token Admitted session token.
	 * @return array{id:int,add_item_ids:int[],remove_item_ids:int[],added_count:int,removed_count:int,changed:bool}|WP_Error
	 */
	private static function apply_locked( wpdb $db, int $collection_id, array $intent, int $actor_id, array $tables, string $token ): array|WP_Error {
		$items = self::lock_items( $db, $tables['items'], $intent['union'] );
		if ( is_wp_error( $items ) ) {
			return $items;
		}
		$collection = self::collection( $db, $tables['collections'], $collection_id );
		if ( is_wp_error( $collection ) ) {
			return $collection;
		}
		$allowed = self::permitted( $db, true, $collection, $collection_id, $actor_id );
		if ( is_wp_error( $allowed ) || ! $allowed ) {
			return is_wp_error( $allowed ) ? $allowed : self::forbidden();
		}
		$before = self::pairs( $db, $tables['collection_relationships'], $collection_id, $intent['union'] );
		if ( is_wp_error( $before ) ) {
			return $before;
		}
		foreach ( $intent['add'] as $id ) {
			if ( isset( $before[ $id ] ) ) {
				continue;
			}
			if ( ! isset( $items[ $id ] ) ) {
				return self::item_forbidden();
			}
			if ( ! isset( $items[ $id ]['status'], $items[ $id ]['visibility'] ) || ! is_string( $items[ $id ]['status'] ) || ! is_string( $items[ $id ]['visibility'] ) ) {
				return self::unavailable();
			}
			$allowed = self::permitted( $db, false, $items[ $id ], $collection_id, $actor_id );
			if ( is_wp_error( $allowed ) || ! $allowed ) {
				return is_wp_error( $allowed ) ? $allowed : self::item_forbidden();
			}
		}
		$added   = 0;
		$removed = 0;
		foreach ( $intent['add'] as $id ) {
			if ( ! isset( $before[ $id ] ) ) {
				$sql = self::db( $db, 'prepare', array( 'INSERT INTO %i (collection_id, item_id) SELECT %d, %d WHERE @free_library_collection_membership_owner = %s', $tables['collection_relationships'], $collection_id, $id, $token ) );
				if ( ! is_string( $sql ) || '' === $sql || 1 !== self::db( $db, 'query', array( $sql ) ) ) {
					return self::unavailable();
				}
				++$added;
			}
		}
		foreach ( $intent['remove'] as $id ) {
			if ( isset( $before[ $id ] ) ) {
				$sql = self::db( $db, 'prepare', array( 'DELETE FROM %i WHERE collection_id = %d AND item_id = %d AND @free_library_collection_membership_owner = %s', $tables['collection_relationships'], $collection_id, $id, $token ) );
				if ( ! is_string( $sql ) || '' === $sql || 1 !== self::db( $db, 'query', array( $sql ) ) ) {
					return self::unavailable();
				}
				++$removed;
			}
		}
		$after = self::pairs( $db, $tables['collection_relationships'], $collection_id, $intent['union'] );
		if ( is_wp_error( $after ) || array_fill_keys( $intent['add'], true ) !== $after ) {
			return self::unavailable();
		}
		if ( $added + $removed > 0 ) {
			$now = current_time( 'mysql' );
			if ( ! self::valid_time( $now ) ) {
				return self::unavailable();
			}
			$sql = self::db( $db, 'prepare', array( 'UPDATE %i SET date_modified = %s WHERE id = %d AND @free_library_collection_membership_owner = %s', $tables['collections'], $now, $collection_id, $token ) );
			if ( ! is_string( $sql ) || '' === $sql || ! in_array( self::db( $db, 'query', array( $sql ) ), array( 0, 1 ), true ) ) {
				return self::unavailable();
			}
			$expected                  = $collection;
			$expected['date_modified'] = $now;
			$fresh                     = self::collection( $db, $tables['collections'], $collection_id );
			if ( is_wp_error( $fresh ) || $expected !== $fresh ) {
				return self::unavailable();
			}
		}
		$principal = self::principal( $db, $actor_id );
		if ( is_wp_error( $principal ) ) {
			return $principal;
		}
		return array(
			'id'              => $collection_id,
			'add_item_ids'    => $intent['add'],
			'remove_item_ids' => $intent['remove'],
			'added_count'     => $added,
			'removed_count'   => $removed,
			'changed'         => $added + $removed > 0,
		);
	}

	/**
	 * Reject malformed intent before any database work.
	 *
	 * @return WP_Error
	 */
	private static function invalid(): WP_Error {
		return new WP_Error( 'collection_membership_invalid', __( 'Membership changes require bounded positive item IDs.', 'free-library' ), array( 'status' => 400 ) );
	}

	/**
	 * Reject a principal without current collection-management authority.
	 *
	 * @return WP_Error
	 */
	private static function forbidden(): WP_Error {
		return new WP_Error( 'rest_forbidden', __( 'You do not have permission to manage this collection.', 'free-library' ), array( 'status' => 403 ) );
	}

	/**
	 * Conceal missing or denied new additions behind the same finite failure.
	 *
	 * @return WP_Error
	 */
	private static function item_forbidden(): WP_Error {
		return new WP_Error( 'rest_forbidden_collection_item', __( 'You do not have permission to add one or more items to this collection.', 'free-library' ), array( 'status' => 403 ) );
	}

	/**
	 * Return only a neutral storage or transaction failure.
	 *
	 * @param bool $uncertain Completion could not be verified.
	 * @return WP_Error
	 */
	private static function unavailable( bool $uncertain = false ): WP_Error {
		$data = array( 'status' => 500 );
		if ( $uncertain ) {
			$data['transaction_outcome'] = 'unverified';
		}
		return new WP_Error( 'collection_membership_unavailable', __( 'The collection could not be updated.', 'free-library' ), $data );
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

	/**
	 * Re-prove the same positive current principal on the captured object.
	 *
	 * @param wpdb $owner Captured database object.
	 * @param int  $actor_id Explicit principal.
	 * @return true|WP_Error
	 */
	private static function principal( wpdb $owner, int $actor_id ): true|WP_Error {
		if ( ! self::same_object( $owner ) ) {
			return self::unavailable();
		}
		return $actor_id > 0 && get_current_user_id() === $actor_id ? true : self::forbidden();
	}
}

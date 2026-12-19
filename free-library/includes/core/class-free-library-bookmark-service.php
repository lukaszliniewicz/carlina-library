<?php
/**
 * Checked persistence for the existing per-user bookmark list.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Owns only first-party bookmark setters and privacy erasure.
 *
 * The users row serializes these operations, including absent usermeta rows.
 * Arbitrary third-party SQL and external side effects are not covered.
 */
final class Free_Library_Bookmark_Service {
	/** Existing WordPress metadata key. */
	private const META_KEY = '_free_library_bookmarks';

	/**
	 * Read normalized IDs without persistent changes or transaction controls.
	 *
	 * @param int $user_id WordPress principal.
	 * @return int[]|WP_Error
	 */
	public static function read_ids( int $user_id ): array|WP_Error {
		if ( $user_id <= 0 ) {
			return self::unavailable();
		}
		$state = self::read_state( $user_id );
		return is_wp_error( $state ) ? $state : $state['ids'];
	}

	/**
	 * Set one explicit state while preserving other bookmark IDs.
	 *
	 * @param int  $user_id WordPress principal supplied by the caller.
	 * @param int  $item_id Positive item identity authorized by the caller.
	 * @param bool $is_bookmarked Desired state.
	 * @return true|WP_Error
	 */
	public static function set_state( int $user_id, int $item_id, bool $is_bookmarked ): true|WP_Error {
		if ( $user_id <= 0 || $item_id <= 0 ) {
			return self::unavailable();
		}
		return self::mutate( $user_id, $item_id, $is_bookmarked, false );
	}

	/**
	 * Erase only this metadata key for a resolved privacy principal.
	 *
	 * @param int $user_id Resolved WordPress principal.
	 * @return true|WP_Error
	 */
	public static function erase( int $user_id ): true|WP_Error {
		if ( $user_id <= 0 ) {
			return self::unavailable();
		}
		return self::mutate( $user_id, 0, false, true );
	}

	/**
	 * Neutral failure without database diagnostics or stored values.
	 *
	 * @param bool $uncertain Completion could not be verified.
	 * @return WP_Error
	 */
	private static function unavailable( bool $uncertain = false ): WP_Error {
		$data = array( 'status' => 500 );
		if ( $uncertain ) {
			$data['transaction_outcome'] = 'unverified';
		}
		return new WP_Error( 'bookmark_storage_unavailable', __( 'Bookmarks are temporarily unavailable.', 'free-library' ), $data );
	}

	/**
	 * Contain each database call and verify its diagnostics.
	 *
	 * @param string       $method Finite private database operation.
	 * @param array<mixed> $arguments Operation arguments.
	 * @return mixed
	 */
	private static function db( string $method, array $arguments ): mixed {
		global $wpdb;
		$previous = null;
		try {
			$previous = $wpdb->suppress_errors( true );
			if ( ! is_bool( $previous ) ) {
				return self::unavailable();
			}
			$wpdb->last_error = '';
			$result           = $wpdb->$method( ...$arguments );
			if ( ! is_string( $wpdb->last_error ) || '' !== $wpdb->last_error ) {
				return self::unavailable();
			}
			return $result;
		} catch ( Throwable $error ) {
			return self::unavailable();
		} finally {
			$wpdb->last_error = '';
			if ( is_bool( $previous ) ) {
				try {
					$wpdb->suppress_errors( $previous );
				} catch ( Throwable $error ) {
					return self::unavailable();
				}
			}
		}
	}

	/**
	 * Read the bounded raw state; duplicate rows are never silently repaired.
	 *
	 * @param int  $user_id Principal.
	 * @param bool $lock Lock metadata inside an owned transaction.
	 * @return array{ids: int[], raw: string|null}|WP_Error
	 */
	private static function read_state( int $user_id, bool $lock = false ): array|WP_Error {
		global $wpdb;
		$sql = self::db(
			'prepare',
			array(
				' SELECT umeta_id, meta_value FROM %i WHERE user_id = %d AND meta_key = %s ORDER BY umeta_id ASC LIMIT 2' . ( $lock ? ' FOR UPDATE' : '' ),
				$wpdb->usermeta,
				$user_id,
				self::META_KEY,
			)
		);
		if ( ! is_string( $sql ) || '' === $sql ) {
			return self::unavailable();
		}
		$rows = self::db( 'get_results', array( $sql, ARRAY_A ) );
		if ( ! is_array( $rows ) || ! array_is_list( $rows ) || count( $rows ) > 1 ) {
			return self::unavailable();
		}
		if ( array() === $rows ) {
			return array(
				'ids' => array(),
				'raw' => null,
			);
		}
		$row = $rows[0];
		if ( ! is_array( $row ) || ! isset( $row['umeta_id'], $row['meta_value'] ) || ! is_string( $row['meta_value'] ) ) {
			return self::unavailable();
		}
		$id = self::normalize_id( $row['umeta_id'] );
		if ( is_wp_error( $id ) || $id <= 0 || (string) $id !== (string) $row['umeta_id'] ) {
			return self::unavailable();
		}
		$warning = false;
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- Contain malformed legacy serialization warnings and restore the installed handler in finally.
		set_error_handler(
			static function () use ( &$warning ): bool {
				$warning = true;
				return true;
			}
		);
		try {
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- Existing serialized metadata, with object construction disabled and strict shape validation.
			$value = unserialize( $row['meta_value'], array( 'allowed_classes' => false ) );
		} finally {
			restore_error_handler();
		}
		// Exact re-encoding also rejects silently ignored trailing serialized bytes.
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Verify the complete existing serialized array, not a prefix.
		if ( $warning || ! is_array( $value ) || serialize( $value ) !== $row['meta_value'] ) {
			return self::unavailable();
		}
		$ids = array();
		foreach ( $value as $candidate ) {
			$id = self::normalize_id( $candidate );
			if ( is_wp_error( $id ) ) {
				return $id;
			}
			if ( $id > 0 ) {
				$ids[ $id ] = $id;
			}
		}
		return array(
			'ids' => array_values( $ids ),
			'raw' => $row['meta_value'],
		);
	}

	/**
	 * Normalize legacy integer IDs without narrowing or absolute overflow.
	 *
	 * @param mixed $value Legacy integer or integer string.
	 * @return int|WP_Error
	 */
	private static function normalize_id( mixed $value ): int|WP_Error {
		if ( is_int( $value ) ) {
			return PHP_INT_MIN === $value ? self::unavailable() : abs( $value );
		}
		if ( ! is_string( $value ) || 1 !== preg_match( '/^[+-]?[0-9]+$/D', $value ) ) {
			return self::unavailable();
		}
		$digits  = ltrim( ltrim( $value, '+-' ), '0' );
		$maximum = (string) PHP_INT_MAX;
		if ( strlen( $digits ) > strlen( $maximum ) || ( strlen( $digits ) === strlen( $maximum ) && strcmp( $digits, $maximum ) > 0 ) ) {
			return self::unavailable();
		}
		return (int) $digits;
	}

	/**
	 * Reuse the established passive probe and contain throwing connections.
	 *
	 * @phpstan-impure
	 *
	 * @return bool|null Active, idle, or unavailable.
	 */
	private static function transaction_state(): ?bool {
		global $wpdb;
		try {
			return Free_Library_Transaction_State::is_active( $wpdb );
		} catch ( Throwable $error ) {
			return null;
		}
	}

	/**
	 * Prove that the current connection still owns this invocation's session.
	 *
	 * @param string $token Private invocation token, never persisted or returned.
	 * @return bool
	 */
	private static function owns_session( string $token ): bool {
		return self::db( 'get_var', array( 'SELECT @free_library_bookmark_owner' ) ) === $token;
	}

	/**
	 * Verify idle admission, session behavior and both storage engines.
	 *
	 * @return string|WP_Error Private invocation token or admission failure.
	 */
	private static function admit(): string|WP_Error {
		global $wpdb;
		$autocommit = self::db( 'get_var', array( 'SELECT @@SESSION.autocommit' ) );
		if ( ! in_array( $autocommit, array( 1, '1' ), true ) || false !== self::transaction_state() ) {
			return self::unavailable();
		}
		foreach ( array( $wpdb->users, $wpdb->usermeta ) as $table ) {
			$sql = self::db( 'prepare', array( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', $table ) );
			if ( ! is_string( $sql ) || '' === $sql ) {
				return self::unavailable();
			}
			$engine = self::db( 'get_var', array( $sql ) );
			if ( ! is_string( $engine ) || 'innodb' !== strtolower( $engine ) ) {
				return self::unavailable();
			}
		}
		try {
			$token = bin2hex( random_bytes( 16 ) );
		} catch ( Throwable $error ) {
			return self::unavailable();
		}
		$sql = self::db( 'prepare', array( 'SET @free_library_bookmark_owner = %s', $token ) );
		if ( ! is_string( $sql ) || '' === $sql || ! in_array( self::db( 'query', array( $sql ) ), array( 0, 1 ), true ) ) {
			return self::unavailable();
		}
		$autocommit = self::db( 'get_var', array( 'SELECT @@SESSION.autocommit' ) );
		if ( ! in_array( $autocommit, array( 1, '1' ), true ) || false !== self::transaction_state() || ! self::owns_session( $token ) ) {
			return self::unavailable();
		}
		return $token;
	}

	/**
	 * Roll back only after this owner has admitted idle and attempted start.
	 *
	 * @param WP_Error $error Original failure, preserving earlier uncertainty.
	 * @param string   $token Admitted invocation token.
	 * @return WP_Error
	 */
	private static function abort( WP_Error $error, string $token ): WP_Error {
		$result = self::db( 'query', array( 'ROLLBACK AND NO CHAIN NO RELEASE' ) );
		if ( ! in_array( $result, array( 0, 1 ), true ) || false !== self::transaction_state() || ! self::owns_session( $token ) ) {
			return self::unavailable( true );
		}
		return $error;
	}

	/**
	 * Invalidate WordPress's user metadata cache without retaining a local copy.
	 *
	 * @param int $user_id Principal.
	 * @return bool Whether the cache call completed.
	 */
	private static function invalidate( int $user_id ): bool {
		try {
			wp_cache_delete( $user_id, 'user_meta' );
			return true;
		} catch ( Throwable $error ) {
			return false;
		}
	}

	/**
	 * Execute the finite setter/eraser with checked owned completion.
	 *
	 * @param int  $user_id Principal.
	 * @param int  $item_id Setter item (unused by erasure).
	 * @param bool $desired Setter state.
	 * @param bool $erase Erase the key instead of setting one ID.
	 * @return true|WP_Error
	 */
	private static function mutate( int $user_id, int $item_id, bool $desired, bool $erase ): true|WP_Error {
		global $wpdb;
		$admission = self::admit();
		if ( is_wp_error( $admission ) ) {
			return $admission;
		}
		$token   = $admission;
		$outcome = self::unavailable();
		try {
			$started = self::db( 'query', array( 'START TRANSACTION' ) );
			$active  = self::transaction_state();
			$owned   = self::owns_session( $token );
			if ( ! in_array( $started, array( 0, 1 ), true ) || true !== $active || ! $owned ) {
				$outcome = self::abort( self::unavailable( null === $active || ! $owned ), $token );
			} else {
				$outcome = self::write_locked( $user_id, $item_id, $desired, $erase, $token );
				if ( is_wp_error( $outcome ) ) {
					$outcome = self::abort( true === self::transaction_state() ? $outcome : self::unavailable( true ), $token );
				} elseif ( true !== self::transaction_state() || ! self::owns_session( $token ) ) {
					$outcome = self::abort( self::unavailable( true ), $token );
				} else {
					$committed = self::db( 'query', array( 'COMMIT AND NO CHAIN NO RELEASE' ) );
					$idle      = self::transaction_state();
					$outcome   = in_array( $committed, array( 0, 1 ), true ) && false === $idle && self::owns_session( $token ) ? true : self::abort( self::unavailable( true ), $token );
				}
			}
		} catch ( Throwable $error ) {
			$outcome = self::abort( self::unavailable( true !== self::transaction_state() ), $token );
		} finally {
			if ( ! self::invalidate( $user_id ) ) {
				$outcome = self::unavailable( is_wp_error( $outcome ) && 'unverified' === ( $outcome->get_error_data()['transaction_outcome'] ?? null ) );
			}
		}
		return $outcome;
	}

	/**
	 * Re-read under the user lock, fence each private-key write, prove postimage.
	 *
	 * @param int    $user_id Principal.
	 * @param int    $item_id Setter item.
	 * @param bool   $desired Desired state.
	 * @param bool   $erase Erase the key.
	 * @param string $token Admitted invocation token.
	 * @return true|WP_Error
	 */
	private static function write_locked( int $user_id, int $item_id, bool $desired, bool $erase, string $token ): true|WP_Error {
		global $wpdb;
		$sql = self::db( 'prepare', array( 'SELECT ID FROM %i WHERE ID = %d LIMIT 2 FOR UPDATE', $wpdb->users, $user_id ) );
		if ( ! is_string( $sql ) || '' === $sql ) {
			return self::unavailable();
		}
		$users = self::db( 'get_results', array( $sql, ARRAY_A ) );
		if ( ! is_array( $users ) || ! array_is_list( $users ) || 1 !== count( $users ) || ! is_array( $users[0] ) || ! isset( $users[0]['ID'] ) || ! in_array( $users[0]['ID'], array( $user_id, (string) $user_id ), true ) ) {
			return self::unavailable();
		}
		$state = self::read_state( $user_id, true );
		if ( is_wp_error( $state ) ) {
			return $state;
		}
		$ids = $state['ids'];
		if ( ! $erase ) {
			$position = array_search( $item_id, $ids, true );
			if ( $desired && false === $position ) {
				$ids[] = $item_id;
			} elseif ( ! $desired && false !== $position ) {
				unset( $ids[ $position ] );
				$ids = array_values( $ids );
			}
		}
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Canonical serialized int-array postimage for the existing WordPress metadata key.
		$expected = $erase ? null : serialize( $ids );
		if ( $expected === $state['raw'] || ( ! $erase && null === $state['raw'] && array() === $ids ) ) {
			return true;
		}
		if ( ! self::invalidate( $user_id ) ) {
			return self::unavailable();
		}
		// The SQL predicate survives wpdb's transparent reconnect/replay: a new
		// session has no invocation token and therefore cannot apply stale bytes.
		if ( $erase ) {
			$arguments = array( 'DELETE FROM %i WHERE user_id = %d AND meta_key = %s AND @free_library_bookmark_owner = %s', $wpdb->usermeta, $user_id, self::META_KEY, $token );
		} elseif ( null === $state['raw'] ) {
			$arguments = array( 'INSERT INTO %i (user_id, meta_key, meta_value) SELECT %d, %s, %s WHERE @free_library_bookmark_owner = %s', $wpdb->usermeta, $user_id, self::META_KEY, $expected, $token );
		} else {
			$arguments = array( 'UPDATE %i SET meta_value = %s WHERE user_id = %d AND meta_key = %s AND @free_library_bookmark_owner = %s', $wpdb->usermeta, $expected, $user_id, self::META_KEY, $token );
		}
		$sql = self::db( 'prepare', $arguments );
		if ( ! is_string( $sql ) || '' === $sql || 1 !== self::db( 'query', array( $sql ) ) ) {
			return self::unavailable();
		}
		$postimage = self::read_state( $user_id, true );
		return ! is_wp_error( $postimage ) && $expected === $postimage['raw'] ? true : self::unavailable();
	}
}

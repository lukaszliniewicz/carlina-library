<?php
/**
 * Current-state absence proof for explicitly requested optional activity cleanup.
 *
 * Loading is passive. Callers retain authority, lifecycle and transaction ownership.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Prove absence after narrowly scoped item or comment activity removal. */
final class Free_Library_Activity_Cleanup_Proof {
	/**
	 * Remove activity scoped to one item identity.
	 *
	 * @param array<array-key,mixed> $criteria Exact component and positive native item ID.
	 * @return bool Whether matching activity is proven absent.
	 */
	public static function remove_item_activity( array $criteria ): bool {
		return self::remove_matching_activity( $criteria, 'item_id' );
	}

	/**
	 * Remove activity scoped to one comment identity.
	 *
	 * @param array<array-key,mixed> $criteria Exact component and positive native comment ID.
	 * @return bool Whether matching activity is proven absent.
	 */
	public static function remove_comment_activity( array $criteria ): bool {
		return self::remove_matching_activity( $criteria, 'secondary_item_id' );
	}

	/**
	 * Remove matching activity and prove current absence through the optional host.
	 *
	 * @param array<array-key,mixed> $criteria Exact component and positive native identity.
	 * @param string                 $identity_key Fixed internal item or comment identity column.
	 * @return bool Whether matching activity is proven absent.
	 */
	private static function remove_matching_activity( array $criteria, string $identity_key ) {
		if (
			2 !== count( $criteria ) ||
			! array_key_exists( 'component', $criteria ) ||
			! array_key_exists( $identity_key, $criteria ) ||
			! defined( 'FREE_LIBRARY_PREFIX' ) ||
			FREE_LIBRARY_PREFIX !== $criteria['component'] ||
			! is_int( $criteria[ $identity_key ] ) ||
			0 >= $criteria[ $identity_key ]
		) {
			return false;
		}

		$activity_host_present =
			function_exists( 'bp_activity_delete' ) ||
			function_exists( 'bp_activity_add' ) ||
			function_exists( 'bp_activity_get' ) ||
			class_exists( 'BP_Activity_Activity', false );

		if ( ! $activity_host_present ) {
			return true;
		}

		if ( ! function_exists( 'bp_activity_delete' ) || ! function_exists( 'buddypress' ) ) {
			return false;
		}

		try {
			$buddypress = buddypress();

			if (
				! is_object( $buddypress ) ||
				! isset( $buddypress->activity ) ||
				! is_object( $buddypress->activity ) ||
				! isset( $buddypress->activity->table_name ) ||
				! is_string( $buddypress->activity->table_name ) ||
				'' === trim( $buddypress->activity->table_name )
			) {
				return false;
			}

			$activity_table_name = $buddypress->activity->table_name;
		} catch ( Throwable $exception ) {
			unset( $exception );
			return false;
		}

		global $wpdb;

		try {
			if (
				! is_object( $wpdb ) ||
				! is_callable( array( $wpdb, 'prepare' ) ) ||
				! is_callable( array( $wpdb, 'query' ) ) ||
				! is_callable( array( $wpdb, 'suppress_errors' ) ) ||
				! property_exists( $wpdb, 'last_error' ) ||
				! is_string( $wpdb->last_error )
			) {
				return false;
			}

			$previous_error_suppression = null;
			if ( property_exists( $wpdb, 'suppress_errors' ) ) {
				if ( ! is_bool( $wpdb->suppress_errors ) ) {
					return false;
				}
				$previous_error_suppression = $wpdb->suppress_errors;
			}
		} catch ( Throwable $exception ) {
			unset( $exception );
			return false;
		}

		$restore_error_suppression = null;
		$completed                 = false;

		try {
			$restore_error_suppression  = $previous_error_suppression;
			$wpdb->last_error           = '';
			$reported_error_suppression = $wpdb->suppress_errors( true );

			if (
				! self::has_clear_database_error( $wpdb ) ||
				! is_bool( $reported_error_suppression ) ||
				( null !== $previous_error_suppression && $previous_error_suppression !== $reported_error_suppression ) ||
				( null !== $previous_error_suppression && true !== $wpdb->suppress_errors )
			) {
				if ( is_bool( $previous_error_suppression ) ) {
					$restore_error_suppression = $previous_error_suppression;
				} elseif ( is_bool( $reported_error_suppression ) ) {
					$restore_error_suppression = $reported_error_suppression;
				}
			} else {
				$restore_error_suppression = $reported_error_suppression;
				$preflight_rows            = self::probe_activity_row_count(
					$wpdb,
					$activity_table_name,
					$criteria['component'],
					$identity_key,
					$criteria[ $identity_key ]
				);

				if ( 0 === $preflight_rows ) {
					$completed = true;
				} elseif ( 1 === $preflight_rows ) {
					$wpdb->last_error = '';
					$provider_result  = bp_activity_delete( $criteria );

					if ( ! self::has_clear_database_error( $wpdb ) || ! is_bool( $provider_result ) ) {
						$completed = false;
					} else {
						$postflight_rows = self::probe_activity_row_count(
							$wpdb,
							$activity_table_name,
							$criteria['component'],
							$identity_key,
							$criteria[ $identity_key ]
						);
						$completed       = 0 === $postflight_rows;
					}
				}
			}
		} catch ( Throwable $exception ) {
			unset( $exception );
			$completed = false;
		} finally {
			try {
				if ( is_bool( $restore_error_suppression ) ) {
					$wpdb->last_error     = '';
					$restored_suppression = $wpdb->suppress_errors( $restore_error_suppression );
					if (
						! is_bool( $restored_suppression ) ||
						true !== $restored_suppression ||
						( null !== $previous_error_suppression && $previous_error_suppression !== $wpdb->suppress_errors )
					) {
						$completed = false;
					}
				} else {
					$completed = false;
				}
				if ( ! self::has_clear_database_error( $wpdb ) ) {
					$completed = false;
				}
			} catch ( Throwable $exception ) {
				unset( $exception );
				$completed = false;
			}
		}

		return $completed;
	}

	/**
	 * Check whether the database reports no current error.
	 *
	 * Optional provider callbacks can mutate this shared driver between reads.
	 *
	 * @phpstan-impure
	 * @param object $wpdb WordPress database connection.
	 * @return bool Whether the current error diagnostic is empty.
	 */
	private static function has_clear_database_error( object $wpdb ): bool {
		return is_string( $wpdb->last_error ) && '' === $wpdb->last_error;
	}

	/**
	 * Check whether any matching host activity row currently exists.
	 *
	 * @param object $wpdb WordPress database connection.
	 * @param string $table_name BuddyPress activity table name.
	 * @param string $component Activity component.
	 * @param string $identity_key Fixed internal identity column.
	 * @param int    $identity_id Item or comment ID.
	 * @return int|null Exact row count, or null when the checked read failed.
	 */
	private static function probe_activity_row_count( $wpdb, string $table_name, string $component, string $identity_key, int $identity_id ) {
		try {
			$wpdb->last_error = '';
			$query            = $wpdb->prepare(
				'SELECT id FROM %i WHERE component = %s AND %i = %d LIMIT 1 FOR UPDATE',
				$table_name,
				$component,
				$identity_key,
				$identity_id
			);

			if ( ! self::has_clear_database_error( $wpdb ) || ! is_string( $query ) || '' === $query ) {
				return null;
			}

			$wpdb->last_error = '';
			// Keep execution visibly prepared to WPCS after checking the prepared form above.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Current uncached host-row absence is the explicit cleanup postcondition.
			$row_count = $wpdb->query(
				$wpdb->prepare(
					'SELECT id FROM %i WHERE component = %s AND %i = %d LIMIT 1 FOR UPDATE',
					$table_name,
					$component,
					$identity_key,
					$identity_id
				)
			);

			if (
				! self::has_clear_database_error( $wpdb ) ||
				! is_int( $row_count ) ||
				( 0 !== $row_count && 1 !== $row_count )
			) {
				return null;
			}

			return $row_count;
		} catch ( Throwable $exception ) {
			unset( $exception );
			return null;
		}
	}
}

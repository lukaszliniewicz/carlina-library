<?php
/**
 * Persist an admitted item-order batch on one owned physical transaction.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
if ( ! class_exists( 'Free_Library_Transaction_State' ) ) {
	require_once __DIR__ . '/../core/class-free-library-transaction-state.php';
}
if ( ! class_exists( 'Free_Library_Public_Cache_Completion' ) ) {
	require_once __DIR__ . '/class-free-library-public-cache-completion.php';
}

/**
 * Preserve current Library authority and prove every stored order before commit.
 *
 * @phpstan-type ItemOrderContext array{db:wpdb,connection:string,savepoint:string}
 * @phpstan-type ItemOrderEntry array{id:int,menu_order:int,expected_menu_order?:int}
 * @phpstan-type ItemOrderAck array{id:int,parent_id:int,menu_order:int}
 */
final class Free_Library_Item_Order_Service {
	/** Largest admitted reorder batch, matching the relation command. */
	const MAX_BATCH = 500;

	/**
	 * Reorder a complete admitted batch without joining a caller transaction.
	 *
	 * @param wpdb   $db Captured global database driver.
	 * @param string $table Registry-owned items table.
	 * @param mixed  $items Ordered request entries.
	 * @param mixed  $parent_id Optional current-parent guard.
	 * @return list<ItemOrderAck>|WP_Error Stored acknowledgements or finite refusal.
	 */
	public function reorder( wpdb $db, string $table, mixed $items, mixed $parent_id = null ): array|WP_Error {
		$entries = $this->admit( $items, $parent_id );
		if ( is_wp_error( $entries ) ) {
			return $entries;
		}
		$context  = null;
		$possible = false;
		try {
			if ( '' === $table || ! $this->current( $db ) || ! $this->clean( $db ) ) {
				return $this->failure();
			}
			foreach ( $entries as $entry ) {
				$writable = free_library_assert_item_library_writable( $entry['id'] );
				if ( ! $this->current( $db ) || ! $this->clean( $db ) ) {
					return $this->failure();
				}
				if ( is_wp_error( $writable ) ) {
					return $writable;
				}
			}
			$connection = $this->positive( $this->db( $db, 'get_var', array( 'SELECT CONNECTION_ID()' ) ) );
			if ( false === $connection ) {
				return $this->failure();
			}
			$context    = array(
				'db'         => $db,
				'connection' => $connection,
				'savepoint'  => 'free_library_item_order_' . bin2hex( random_bytes( 16 ) ),
			);
			$autocommit = $this->db( $db, 'get_var', array( 'SELECT @@SESSION.autocommit' ) );
			if ( ! in_array( $autocommit, array( 1, '1' ), true ) || false !== $this->state( $context ) ) {
				return $this->failure();
			}
			$sql = $this->db( $db, 'prepare', array( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', $table ) );
			if ( ! is_string( $sql ) || '' === $sql || ! $this->session( $context ) ) {
				return $this->failure();
			}
			$engine = $this->db( $db, 'get_var', array( $sql ) );
			if ( 'InnoDB' !== $engine || false !== $this->state( $context ) ) {
				return $this->failure();
			}
			$started = $this->db( $db, 'query', array( 'START TRANSACTION' ) );
			if ( ! in_array( $started, array( 0, 1 ), true ) || true !== $this->state( $context ) ) {
				return $this->abort( $context, $possible );
			}
			$sql = $this->db( $db, 'prepare', array( 'SAVEPOINT %i', $context['savepoint'] ) );
			if ( ! is_string( $sql ) || '' === $sql || true !== $this->state( $context ) ) {
				return $this->abort( $context, $possible );
			}
			$saved = $this->db( $db, 'query', array( $sql ) );
			if ( ! in_array( $saved, array( 0, 1 ), true ) || ! $this->transaction( $context ) ) {
				return $this->abort( $context, $possible );
			}
			$ids = array_column( $entries, 'id' );
			sort( $ids, SORT_NUMERIC );
			$locked = array();
			foreach ( $ids as $id ) {
				$row = $this->row( $context, $table, $id, true );
				if ( false === $row ) {
					return $this->abort( $context, $possible );
				}
				if ( null === $row ) {
					return $this->abort( $context, $possible, new WP_Error( 'rest_item_not_found', __( 'The Library item does not exist.', 'free-library' ), array( 'status' => 404 ) ) );
				}
				$writable = free_library_assert_item_library_writable( $row );
				if ( ! $this->clean( $db ) || ! $this->transaction( $context ) ) {
					return $this->abort( $context, $possible );
				}
				if ( is_wp_error( $writable ) ) {
					return $this->abort( $context, $possible, $writable );
				}
				$locked[ $id ] = $row;
			}
			foreach ( $entries as $entry ) {
				$row = $locked[ $entry['id'] ];
				if ( ( null !== $parent_id && (int) $parent_id !== (int) $row->parent_id )
					|| ( array_key_exists( 'expected_menu_order', $entry ) && $entry['expected_menu_order'] !== (int) $row->menu_order ) ) {
					return $this->abort( $context, $possible, new WP_Error( 'item_order_conflict', __( 'The child archive changed. Reload it before reordering.', 'free-library' ), array( 'status' => 409 ) ) );
				}
			}
			$acknowledgements = array();
			foreach ( $entries as $entry ) {
				$row = $locked[ $entry['id'] ];
				if ( ! $this->transaction( $context ) ) {
					return $this->abort( $context, $possible );
				}
				$possible = true;
				$updated  = $this->db(
					$db,
					'update',
					array(
						$table,
						array( 'menu_order' => $entry['menu_order'] ),
						array(
							'id'         => $entry['id'],
							'parent_id'  => $row->parent_id,
							'menu_order' => $row->menu_order,
						),
						array( '%d' ),
						array( '%d', '%d', '%d' ),
					)
				);
				if ( ! in_array( $updated, array( 0, 1 ), true ) || ! $this->transaction( $context ) ) {
					return $this->abort( $context, $possible );
				}
			}
			foreach ( $entries as $entry ) {
				$row = $this->row( $context, $table, $entry['id'], false );
				if ( ! is_object( $row ) || $row->parent_id !== $locked[ $entry['id'] ]->parent_id || (int) $row->menu_order !== $entry['menu_order'] ) {
					return $this->abort( $context, $possible );
				}
				$acknowledgements[] = array(
					'id'         => (int) $row->id,
					'parent_id'  => (int) $row->parent_id,
					'menu_order' => (int) $row->menu_order,
				);
			}
			if ( ! $this->transaction( $context ) ) {
				return $this->abort( $context, $possible );
			}
			$committed = $this->db( $db, 'query', array( 'COMMIT AND NO CHAIN NO RELEASE' ) );
			if ( ! in_array( $committed, array( 0, 1 ), true ) || false !== $this->state( $context ) ) {
				return $this->abort( $context, $possible );
			}
		} catch ( Throwable $error ) {
			return null === $context ? $this->failure() : $this->abort( $context, $possible );
		}
		return $this->complete( $context ) ? $acknowledgements : $this->failure();
	}

	/**
	 * Admit all request values before Library guards or database observations.
	 *
	 * @param mixed $items Raw request list.
	 * @param mixed $parent_id Optional parent guard.
	 * @return list<ItemOrderEntry>|WP_Error Canonical entries or input refusal.
	 */
	private function admit( mixed $items, mixed $parent_id ): array|WP_Error {
		$bad = new WP_Error( 'bad_request', __( 'Every ordered item requires a valid ID and menu order.', 'free-library' ), array( 'status' => 400 ) );
		if ( array() === $items || null === $items ) {
			return new WP_Error( 'bad_request', __( 'No items provided.', 'free-library' ), array( 'status' => 400 ) );
		}
		if ( ! is_array( $items ) || ! array_is_list( $items ) || ( null !== $parent_id && false === $this->integer( $parent_id ) ) ) {
			return $bad;
		}
		if ( count( $items ) > self::MAX_BATCH ) {
			return new WP_Error( 'item_order_batch_too_large', __( 'Too many items in one reorder request.', 'free-library' ), array( 'status' => 400 ) );
		}
		$entries = array();
		$seen    = array();
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				return $bad;
			}
			$id    = $this->positive( $item['id'] ?? null );
			$order = $this->order( $item['menu_order'] ?? null );
			if ( false === $id || false === $order || isset( $seen[ $id ] ) ) {
				return $bad;
			}
			$entry = array(
				'id'         => (int) $id,
				'menu_order' => $order,
			);
			if ( array_key_exists( 'expected_menu_order', $item ) ) {
				$expected = $this->order( $item['expected_menu_order'] );
				if ( false === $expected ) {
					return $bad;
				}
				$entry['expected_menu_order'] = $expected;
			}
			$seen[ $id ] = true;
			$entries[]   = $entry;
		}
		return $entries;
	}

	/**
	 * Admit one canonical signed storage INT, preserving native zero.
	 *
	 * @param mixed $value Raw menu order.
	 * @return int|false Native signed order or refusal.
	 */
	private function order( mixed $value ): int|false {
		if ( ! is_int( $value ) && ! is_string( $value ) ) {
			return false;
		}
		$integer = filter_var(
			$value,
			FILTER_VALIDATE_INT,
			array(
				'options' => array(
					'min_range' => -2147483648,
					'max_range' => 2147483647,
				),
			)
		);
		return false !== $integer && (string) $integer === (string) $value ? $integer : false;
	}

	/**
	 * Read a complete uncached native row and prove the ownership envelope.
	 *
	 * @param array  $context Captured transaction ownership.
	 * @param string $table Registry-owned items table.
	 * @param int    $id Admitted identity.
	 * @param bool   $lock Whether to lock the current preimage.
	 * @return object|null|false Raw row, clean absence or uncertainty.
	 * @phpstan-param ItemOrderContext $context
	 */
	private function row( array $context, string $table, int $id, bool $lock ): object|null|false {
		$db  = $context['db'];
		$sql = $this->db( $db, 'prepare', array( $lock ? 'SELECT * FROM %i WHERE id = %d FOR UPDATE' : 'SELECT * FROM %i WHERE id = %d', $table, $id ) );
		if ( ! is_string( $sql ) || '' === $sql || ! $this->transaction( $context ) ) {
			return false;
		}
		$db->last_result = array();
		$count           = $this->db( $db, 'query', array( $sql ) );
		$rows            = get_object_vars( $db )['last_result'] ?? null;
		if ( ! $this->transaction( $context ) || ! in_array( $count, array( 0, 1 ), true ) || ! is_array( $rows ) || ! array_is_list( $rows ) || count( $rows ) !== $count ) {
			return false;
		}
		if ( 0 === $count ) {
			return null;
		}
		$row = $rows[0];
		return is_object( $row ) && stdClass::class === get_class( $row ) && $this->positive( $row->id ?? null ) === (string) $id
			&& property_exists( $row, 'parent_id' ) && ( null === $row->parent_id || false !== $this->integer( $row->parent_id ) )
			&& property_exists( $row, 'extra_data' ) && ( null === $row->extra_data || is_string( $row->extra_data ) )
			&& property_exists( $row, 'lms_mode' ) && ( null === $row->lms_mode || is_int( $row->lms_mode ) || is_string( $row->lms_mode ) )
			&& false !== $this->order( $row->menu_order ?? null ) ? $row : false;
	}

	/**
	 * Admit one nonnegative canonical native integer in the PHP range.
	 *
	 * @param mixed $value Raw identity or parent.
	 * @return int|false Canonical number or uncertainty.
	 */
	private function integer( mixed $value ): int|false {
		if ( ! is_int( $value ) && ! is_string( $value ) ) {
			return false;
		}
		$integer = filter_var( $value, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 0 ) ) );
		return false !== $integer && (string) $integer === (string) $value ? $integer : false;
	}

	/**
	 * Admit a positive canonical native identity.
	 *
	 * @param mixed $value Raw connection or item identity.
	 * @return string|false Canonical identity or uncertainty.
	 */
	private function positive( mixed $value ): string|false {
		$integer = $this->integer( $value );
		return false !== $integer && $integer > 0 ? (string) $integer : false;
	}

	/**
	 * Check original object identity as a fresh temporal observation.
	 *
	 * @param wpdb $db Captured driver.
	 * @return bool
	 * @phpstan-impure
	 */
	private function current( wpdb $db ): bool {
		return ( $GLOBALS['wpdb'] ?? null ) === $db;
	}

	/**
	 * Require clean native diagnostics without clearing uncertain evidence.
	 *
	 * @param wpdb $db Captured driver.
	 * @return bool
	 * @phpstan-impure
	 */
	private function clean( wpdb $db ): bool {
		return '' === $this->diagnostic( $db );
	}

	/**
	 * Read the factual raw driver diagnostic without coercion.
	 *
	 * @param wpdb $db Captured driver.
	 * @return mixed Native diagnostic value.
	 * @phpstan-impure
	 */
	private function diagnostic( wpdb $db ): mixed {
		return get_object_vars( $db )['last_error'] ?? null;
	}

	/**
	 * Check native suppression results at the raw driver boundary.
	 *
	 * @param mixed $value Native result.
	 * @return bool
	 */
	private function suppression( mixed $value ): bool {
		return is_bool( $value );
	}

	/**
	 * Contain only the admitted native calls on the captured driver.
	 *
	 * @param wpdb         $db Captured driver.
	 * @param string       $method Finite native operation.
	 * @param array<mixed> $arguments Native arguments.
	 * @return mixed Native result or false on uncertainty.
	 * @phpstan-impure
	 */
	private function db( wpdb $db, string $method, array $arguments ): mixed {
		$previous = null;
		$result   = false;
		try {
			if ( ! is_string( $this->diagnostic( $db ) ) ) {
				return false;
			}
			$db->last_error = '';
			$previous       = $db->suppress_errors( true );
			if ( ! $this->suppression( $previous ) || ! $this->clean( $db ) ) {
				return false;
			}
			$result = match ( $method ) {
				'prepare' => match ( $arguments[0] ?? null ) {
					'SAVEPOINT %i' => $db->prepare( 'SAVEPOINT %i', ...array_slice( $arguments, 1 ) ),
					'RELEASE SAVEPOINT %i' => $db->prepare( 'RELEASE SAVEPOINT %i', ...array_slice( $arguments, 1 ) ),
					'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s' => $db->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', ...array_slice( $arguments, 1 ) ),
					'SELECT * FROM %i WHERE id = %d FOR UPDATE' => $db->prepare( 'SELECT * FROM %i WHERE id = %d FOR UPDATE', ...array_slice( $arguments, 1 ) ),
					'SELECT * FROM %i WHERE id = %d' => $db->prepare( 'SELECT * FROM %i WHERE id = %d', ...array_slice( $arguments, 1 ) ),
					default => false,
				},
				'query' => $db->query( ...$arguments ),
				'get_var' => $db->get_var( ...$arguments ),
				'update' => $db->update( ...$arguments ),
				default => false,
			};
			if ( ! $this->clean( $db ) ) {
				$result = false;
			}
		} catch ( Throwable $error ) {
			$result = false;
		} finally {
			if ( is_bool( $previous ) ) {
				try {
					if ( is_string( $this->diagnostic( $db ) ) ) {
						$db->last_error = '';
					}
					$restored = $db->suppress_errors( $previous );
					if ( ! $this->suppression( $restored ) || ! $this->clean( $db ) ) {
						$result = false;
					}
				} catch ( Throwable $error ) {
					$result = false;
				}
			}
		}
		return $result;
	}

	/**
	 * Prove the original physical session around callback-bearing reads.
	 *
	 * @param array $context Captured ownership.
	 * @param bool  $require_current Require the original global driver too.
	 * @return bool
	 * @phpstan-impure
	 * @phpstan-param ItemOrderContext $context
	 */
	private function session( array $context, bool $require_current = true ): bool {
		$db = $context['db'];
		if ( ( $require_current && ! $this->current( $db ) ) || ! is_string( $this->diagnostic( $db ) ) ) {
			return false;
		}
		$connection = $this->positive( $this->db( $db, 'get_var', array( 'SELECT CONNECTION_ID()' ) ) );
		return $connection === $context['connection'] && $this->clean( $db ) && ( ! $require_current || $this->current( $db ) );
	}

	/**
	 * Observe shared active state only within the exact captured session.
	 *
	 * @param array $context Captured ownership.
	 * @param bool  $require_current Require the original global driver too.
	 * @return bool|null
	 * @phpstan-impure
	 * @phpstan-param ItemOrderContext $context
	 */
	private function state( array $context, bool $require_current = true ): ?bool {
		if ( ! $this->session( $context, $require_current ) ) {
			return null;
		}
		try {
			$active = Free_Library_Transaction_State::is_active( $context['db'] );
			return $this->session( $context, $require_current ) ? $active : null;
		} catch ( Throwable $error ) {
			return null;
		}
	}

	/**
	 * Renew only a surviving private transaction-generation witness.
	 *
	 * @param array $context Captured ownership.
	 * @param bool  $require_current Require the original global driver too.
	 * @return bool
	 * @phpstan-impure
	 * @phpstan-param ItemOrderContext $context
	 */
	private function transaction( array $context, bool $require_current = true ): bool {
		if ( ! $this->session( $context, $require_current ) ) {
			return false;
		}
		$db  = $context['db'];
		$sql = $this->db( $db, 'prepare', array( 'RELEASE SAVEPOINT %i', $context['savepoint'] ) );
		if ( ! is_string( $sql ) || '' === $sql || ! $this->session( $context, $require_current ) ) {
			return false;
		}
		$released = $this->db( $db, 'query', array( $sql ) );
		if ( ! in_array( $released, array( 0, 1 ), true ) || ! $this->session( $context, $require_current ) ) {
			return false;
		}
		$sql = $this->db( $db, 'prepare', array( 'SAVEPOINT %i', $context['savepoint'] ) );
		if ( ! is_string( $sql ) || '' === $sql || ! $this->session( $context, $require_current ) ) {
			return false;
		}
		$saved = $this->db( $db, 'query', array( $sql ) );
		return in_array( $saved, array( 0, 1 ), true ) && $this->session( $context, $require_current );
	}

	/**
	 * Roll back only the surviving original owned generation.
	 *
	 * @param array         $context Captured ownership.
	 * @param bool          $possible Whether a write may have occurred.
	 * @param WP_Error|null $refusal Established semantic refusal.
	 * @return WP_Error Finite failure, never reconstructed success.
	 * @phpstan-param ItemOrderContext $context
	 */
	private function abort( array $context, bool $possible, ?WP_Error $refusal = null ): WP_Error {
		try {
			if ( $this->transaction( $context, false ) ) {
				$rolled_back = $this->db( $context['db'], 'query', array( 'ROLLBACK AND NO CHAIN NO RELEASE' ) );
				if ( in_array( $rolled_back, array( 0, 1 ), true ) && false === $this->state( $context, false ) ) {
					return $this->current( $context['db'] ) && null !== $refusal ? $refusal : $this->failure();
				}
			}
		} catch ( Throwable $error ) {
			// Uncertain completion retains its error and possible effects.
			if ( $possible ) {
				$this->complete( $context );
			}
			return $this->failure();
		}
		if ( $possible ) {
			$this->complete( $context );
		}
		return $this->failure();
	}

	/**
	 * Attempt the existing fixed cache effect once on the original idle session.
	 *
	 * @param array $context Captured physical owner.
	 * @return bool Whether all completion and physical-session checks passed.
	 * @phpstan-param ItemOrderContext $context
	 */
	private function complete( array $context ): bool {
		try {
			if ( false !== $this->state( $context ) ) {
				return false;
			}
			$completed = Free_Library_Public_Cache_Completion::complete();
			return true === $completed && false === $this->state( $context );
		} catch ( Throwable $error ) {
			return false;
		}
	}

	/**
	 * Keep SQL, paths and native diagnostics out of uncertain public failures.
	 *
	 * @return WP_Error Existing finite public failure.
	 */
	private function failure(): WP_Error {
		return new WP_Error( 'item_reorder_failed', __( 'The item order could not be saved.', 'free-library' ), array( 'status' => 500 ) );
	}
}

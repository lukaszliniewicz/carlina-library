<?php
/**
 * Checked transaction and database steps shared by the writers of author records.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Transaction_State' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-transaction-state.php';
}

/**
 * Transactions, checked queries and the printed author strings of items.
 */
trait Free_Library_Author_Writes {
	/**
	 * Whether the database gave up on this transaction because of another one.
	 *
	 * @var bool
	 */
	private $author_contention = false;

	/**
	 * Note a deadlock or a lock that took too long before its message is cleared.
	 *
	 * @param mixed $owner Captured connection.
	 */
	private function note_author_contention( $owner ): void {
		$message = is_object( $owner ) ? ( get_object_vars( $owner )['last_error'] ?? '' ) : '';
		if ( is_string( $message ) && ( false !== stripos( $message, 'deadlock' ) || false !== stripos( $message, 'lock wait timeout' ) ) ) {
			$this->author_contention = true;
		}
	}

	/**
	 * Admit the existing fixed cache completion on the operation's captured owner.
	 *
	 * @param mixed $owner Original database owner.
	 * @return bool Whether cache completion and current ownership were confirmed.
	 */
	private function complete_author_cache( $owner ): bool {
		try {
			if ( ! class_exists( 'Free_Library_Public_Cache_Completion' ) ) {
				require_once __DIR__ . '/class-free-library-public-cache-completion.php';
			}
			return $this->author_profile_driver_is_current( $owner )
				&& true === Free_Library_Public_Cache_Completion::complete()
				&& $this->author_profile_driver_is_current( $owner );
		} catch ( Throwable $error ) {
			return false;
		}
	}

	/**
	 * Rebuild related item credits from complete reads and prove each stored result.
	 *
	 * @param mixed $owner Captured original database.
	 * @param mixed $author_id Raw Library author ID used to find linked items.
	 * @return true|WP_Error Whether synchronization succeeded or an error.
	 */
	private function sync_item_author_strings( $owner, $author_id ) {
		$load_error   = new WP_Error( 'author_sync_failed', __( 'Related Library items could not be loaded.', 'free-library' ), array( 'status' => 500 ) );
		$credit_error = new WP_Error( 'author_sync_failed', __( 'Related Library author strings could not be rebuilt.', 'free-library' ), array( 'status' => 500 ) );
		$save_error   = new WP_Error( 'author_sync_failed', __( 'A related Library author string could not be saved.', 'free-library' ), array( 'status' => 500 ) );
		$author_id    = $this->author_list_nonnegative_total( $author_id );
		if ( null === $author_id || $author_id < 1 ) {
			return $load_error;
		}
		try {
			$db_manager            = Free_Library_Database::instance();
			$items_table           = $db_manager->get_table_name( 'items' );
			$item_author_rel_table = $db_manager->get_table_name( 'item_author_relationships' );
			$authors_table         = $db_manager->get_table_name( 'authors' );
			foreach ( array( $items_table, $item_author_rel_table, $authors_table ) as $table ) {
				if ( ! is_string( $table ) || '' === trim( $table ) ) {
					return $load_error;
				}
			}
		} catch ( Throwable $error ) {
			return $load_error;
		}
		$sql       = $this->author_sync_db( $owner, 'prepare', array( $item_author_rel_table, $author_id ), 'SELECT item_id FROM %i WHERE author_id = %d' );
		$item_rows = is_string( $sql ) ? $this->author_sync_db( $owner, 'rows', array( $sql ) ) : false;
		if ( ! is_array( $item_rows ) ) {
			return $load_error;
		}
		$item_ids = array();
		foreach ( $item_rows as $row ) {
			$values  = get_object_vars( $row );
			$item_id = $this->author_list_nonnegative_total( $values['item_id'] ?? null );
			if ( null === $item_id || $item_id < 1 ) {
				return $load_error;
			}
			$item_ids[] = $item_id;
		}
		$credits_by_item = array();
		if ( ! empty( $item_ids ) ) {
			$credit_item_ids     = array_values( array_unique( $item_ids ) );
			$credit_placeholders = implode( ',', array_fill( 0, count( $credit_item_ids ), '%d' ) );
			$sql                 = $this->author_sync_db( $owner, 'prepare', array_merge( array( $authors_table, $item_author_rel_table ), $credit_item_ids ), 'SELECT r.item_id, a.name, r.display_name FROM %i a JOIN %i r ON a.id = r.author_id WHERE r.item_id IN (' . $credit_placeholders . ') ORDER BY r.item_id ASC, r.sort_order ASC, r.id ASC' );
			$credit_rows         = is_string( $sql ) ? $this->author_sync_db( $owner, 'rows', array( $sql ) ) : false;
			if ( ! is_array( $credit_rows ) ) {
				return $credit_error;
			}
			try {
				foreach ( $credit_rows as $row ) {
					if ( ! $row instanceof stdClass ) {
						return $credit_error;
					}
					$values  = get_object_vars( $row );
					$item_id = $this->author_list_nonnegative_total( $values['item_id'] ?? null );
					if ( null === $item_id || ! in_array( $item_id, $item_ids, true )
						|| ! array_key_exists( 'name', $values ) || ! array_key_exists( 'display_name', $values )
						|| ( null !== $values['name'] && ! is_string( $values['name'] ) ) || ( null !== $values['display_name'] && ! is_string( $values['display_name'] ) ) ) {
						return $credit_error;
					}
					$credits_by_item[ $item_id ][] = array(
						'name'         => $values['name'],
						'display_name' => $values['display_name'],
					);
				}
				if ( ! $this->author_profile_driver_is_current( $owner ) ) {
					return $credit_error;
				}
			} catch ( Throwable $error ) {
				return $credit_error;
			}
		}
		foreach ( $item_ids as $item_id ) {
			$author_names = array();
			try {
				foreach ( $credits_by_item[ $item_id ] ?? array() as $credit ) {
					$display_name = trim( (string) $credit['display_name'] );
					$name         = sanitize_text_field( '' !== $display_name ? $display_name : (string) $credit['name'] );
					if ( '' !== $name ) {
						$author_names[] = $name;
					}
				}
				$final_string = implode( ', ', $author_names );
				if ( ! $this->author_profile_driver_is_current( $owner ) ) {
					return $credit_error;
				}
			} catch ( Throwable $error ) {
				return $credit_error;
			}
			$updated = $this->author_sync_db( $owner, 'update', array( $items_table, array( 'item_author' => $final_string ), array( 'id' => $item_id ), array( '%s' ), array( '%d' ) ) );
			if ( false === $updated ) {
				return $save_error;
			}
			$sql    = $this->author_sync_db( $owner, 'prepare', array( $items_table, $item_id ), 'SELECT id, item_author FROM %i WHERE id = %d LIMIT 2' );
			$stored = is_string( $sql ) ? $this->author_sync_db( $owner, 'rows', array( $sql ) ) : false;
			if ( ! is_array( $stored ) || 1 !== count( $stored ) ) {
				return $save_error;
			}
			$values = get_object_vars( $stored[0] );
			if ( $item_id !== $this->author_list_nonnegative_total( $values['id'] ?? null ) || ! array_key_exists( 'item_author', $values ) || ! is_string( $values['item_author'] ) || $final_string !== $values['item_author'] ) {
				return $save_error;
			}
		}
		return true;
	}

	/**
	 * Execute only finite author prepare, checked read and native write operations.
	 *
	 * @param wpdb                $owner Captured original database.
	 * @param string              $operation Fixed prepare, rows, write or update operation.
	 * @param array<mixed>        $arguments Fixed native values.
	 * @param literal-string|null $template Fixed SQL template for preparation only.
	 * @return mixed Admitted native result or false on any uncertain boundary.
	 * @phpstan-impure
	 */
	private function author_sync_db( $owner, string $operation, array $arguments, ?string $template = null ): mixed {
		$previous = null;
		$result   = false;
		try {
			if ( ! in_array( $operation, array( 'prepare', 'rows', 'write', 'update' ), true ) || ! $this->author_profile_driver_is_current( $owner, false ) ) {
				return false;
			}
			$previous = $owner->suppress_errors( true );
			if ( ! $this->author_sync_suppression( $previous ) || ! $this->author_profile_driver_is_current( $owner, false ) ) {
				return false;
			}
			$owner->last_error = '';
			$native            = match ( $operation ) {
				'prepare' => null === $template ? false : $owner->prepare( $template, ...$arguments ),
				'rows', 'write' => $owner->query( ...$arguments ),
				'update' => $owner->update( ...$arguments ),
			};
			$this->note_author_contention( $owner );
			if ( $this->author_profile_driver_is_current( $owner ) ) {
				if ( 'prepare' === $operation && is_string( $native ) && '' !== trim( $native ) ) {
					$result = $native;
				} elseif ( 'update' === $operation && in_array( $native, array( 0, 1 ), true ) ) {
					$result = $native;
				} elseif ( 'write' === $operation && is_int( $native ) && $native >= 0 ) {
					$result = $native;
				} elseif ( 'rows' === $operation && is_int( $native ) && $native >= 0 ) {
					$properties = get_object_vars( $owner );
					$rows       = $properties['last_result'] ?? null;
					$count      = $properties['num_rows'] ?? null;
					if ( is_int( $count ) && $native === $count && is_array( $rows ) && array_is_list( $rows ) && count( $rows ) === $native ) {
						$result = $rows;
						foreach ( $rows as $row ) {
							if ( ! $row instanceof stdClass ) {
								$result = false;
								break;
							}
						}
					}
				}
			}
		} catch ( Throwable $error ) {
			$result = false;
		} finally {
			try {
				if ( is_bool( $previous ) ) {
					$owner->last_error = '';
					$restored          = $owner->suppress_errors( $previous );
					if ( ! $this->author_sync_suppression( $restored ) || ! $this->author_profile_driver_is_current( $owner ) ) {
						$result = false;
					}
				}
			} catch ( Throwable $error ) {
				$result = false;
			}
		}
		return $result;
	}

	/**
	 * Require an actual native boolean suppression acknowledgment.
	 *
	 * @param mixed $value Native suppression result.
	 * @return bool
	 */
	private function author_sync_suppression( $value ): bool {
		return is_bool( $value );
	}

	/**
	 * Start an owned transaction only on the admitted current connection.
	 *
	 * @param mixed $owner Captured original connection.
	 * @return bool Whether the transaction started.
	 */
	private function begin_author_transaction( $owner ): bool {
		$wpdb      = $owner;
		$attempted = false;
		$accepted  = false;
		try {
			if ( ! $this->author_profile_driver_is_current( $wpdb, false ) || false !== Free_Library_Transaction_State::is_active( $wpdb ) || ! $this->author_profile_driver_is_current( $wpdb ) ) {
				return false;
			}
			$wpdb->last_error = '';
			$attempted        = true;
			$started          = $wpdb->query( 'START TRANSACTION' );
			$accepted         = in_array( $started, array( 0, 1 ), true )
				&& $this->author_profile_driver_is_current( $wpdb )
				&& true === Free_Library_Transaction_State::is_active( $wpdb )
				&& $this->author_profile_driver_is_current( $wpdb );
			return $accepted;
		} catch ( Throwable $error ) {
			return false;
		} finally {
			if ( $attempted && ! $accepted ) {
				$this->rollback_author_transaction( $wpdb );
			}
		}
	}

	/**
	 * Prove current original ownership around a fresh active transaction check.
	 *
	 * @phpstan-impure
	 *
	 * @param mixed $owner Captured original connection.
	 * @return bool Whether the current original transaction is active.
	 */
	private function author_transaction_is_current( $owner ): bool {
		return $this->author_profile_driver_is_current( $owner )
			&& true === Free_Library_Transaction_State::is_active( $owner )
			&& $this->author_profile_driver_is_current( $owner );
	}

	/**
	 * Complete only the current owned active transaction and prove its idle state.
	 *
	 * @param mixed $owner Captured original connection.
	 * @return bool Whether commit and current ownership are confirmed.
	 */
	private function commit_author_transaction( $owner ): bool {
		try {
			if ( ! $this->author_transaction_is_current( $owner ) ) {
				return false;
			}
			$committed = $this->author_sync_db( $owner, 'write', array( 'COMMIT AND NO CHAIN NO RELEASE' ) );
			return in_array( $committed, array( 0, 1 ), true )
				&& false === Free_Library_Transaction_State::is_active( $owner )
				&& $this->author_profile_driver_is_current( $owner );
		} catch ( Throwable $error ) {
			return false;
		}
	}

	/**
	 * Attempt one original-handle rollback and admit only its acknowledged idle state.
	 *
	 * @param mixed $wpdb Captured connection owning the attempted transaction.
	 * @return bool Whether cleanup and current connection ownership are confirmed.
	 */
	private function rollback_author_transaction( $wpdb ): bool {
		try {
			if ( ! is_object( $wpdb ) ) {
				return false;
			}
			$wpdb->last_error = '';
			$rolled_back      = $wpdb->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
			$diagnostics      = get_object_vars( $wpdb );
			return in_array( $rolled_back, array( 0, 1 ), true )
				&& '' === ( $diagnostics['last_error'] ?? null )
				&& false === Free_Library_Transaction_State::is_active( $wpdb )
				&& $this->author_profile_driver_is_current( $wpdb );
		} catch ( Throwable $error ) {
			return false;
		}
	}

	/**
	 * Admit a nonnegative scalar identity or count as a representable integer.
	 *
	 * @param mixed $value Raw scalar identity or count.
	 * @return int|null A representable nonnegative identity or count, or null when invalid.
	 */
	private function author_list_nonnegative_total( $value ) {
		if ( is_int( $value ) ) {
			return 0 <= $value ? $value : null;
		}

		if ( ! is_string( $value ) || 1 !== preg_match( '/\A(?:0|[1-9][0-9]*)\z/', $value ) ) {
			return null;
		}

		$maximum = (string) PHP_INT_MAX;
		if ( strlen( $value ) > strlen( $maximum ) || ( strlen( $value ) === strlen( $maximum ) && strcmp( $value, $maximum ) > 0 ) ) {
			return null;
		}

		return (int) $value;
	}

	/**
	 * Require the captured driver and its diagnostic to remain current.
	 *
	 * @param mixed $wpdb Database driver captured by the caller.
	 * @param bool  $require_clean Whether the diagnostic must be empty.
	 * @return bool Whether the captured driver and diagnostic are current.
	 * @phpstan-impure Reads the mutable current driver and native diagnostic.
	 */
	private function author_profile_driver_is_current( $wpdb, bool $require_clean = true ): bool {
		if ( ! is_object( $wpdb ) || ( $GLOBALS['wpdb'] ?? null ) !== $wpdb ) {
			return false;
		}

		$diagnostics = get_object_vars( $wpdb );
		if ( ! array_key_exists( 'last_error', $diagnostics ) || ! is_string( $diagnostics['last_error'] ) ) {
			return false;
		}

		return ! $require_clean || '' === $diagnostics['last_error'];
	}
}

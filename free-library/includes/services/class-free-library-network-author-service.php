<?php
/**
 * Resolve canonical Library authors for host users.
 *
 * @package Free_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Transaction_State' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-transaction-state.php';
}

/**
 * Persistence-only resolver for the one Library author belonging to a
 * WordPress/host user.
 *
 * Authorization is deliberately owned by the caller. This service performs
 * only the checked, identity-bound database operation and never invokes the
 * broad author save path or any provider/storage side effect.
 *
 * @phpstan-type NetworkAuthorWarning array{code:string,message:string,candidates:array<int,array{id:int,slug:string,name:string}>}
 * @phpstan-type NetworkAuthorResolution array{created:bool,author:object,warnings:array<int,NetworkAuthorWarning>}
 */
final class Free_Library_Network_Author_Service {

	/**
	 * Resolve the canonical author for a real WordPress user, creating the
	 * minimal host/person row when no mapping exists.
	 *
	 * @param mixed $user_id WordPress user ID to resolve.
	 * @return array<string,mixed>|WP_Error
	 * @phpstan-return NetworkAuthorResolution|WP_Error
	 */
	public function ensure( $user_id ) {
		$user_id = $this->positive_id( $user_id );
		if ( $user_id <= 0 ) {
			return $this->error( 'rest_network_user_not_found', static fn() => __( 'Network user not found.', 'free-library' ), 404 );
		}

		$user = get_userdata( $user_id );
		if ( ! $user || (int) $user->ID !== $user_id ) {
			return $this->error( 'rest_network_user_not_found', static fn() => __( 'Network user not found.', 'free-library' ), 404 );
		}

		$display_name = trim( (string) ( $user->display_name ?? '' ) );
		if ( '' === $display_name ) {
			$display_name = trim( (string) ( $user->user_login ?? '' ) );
		}
		if ( '' === $display_name ) {
			$display_name = 'Network user ' . $user_id;
		}
		$display_name = sanitize_text_field( $display_name );
		if ( '' === $display_name ) {
			$display_name = 'Network user ' . $user_id;
		}

		$wpdb = $GLOBALS['wpdb'] ?? null;
		if ( ! is_object( $wpdb ) ) {
			return $this->error( 'rest_network_author_transaction_failed', static fn() => __( 'The author identity transaction could not be checked.', 'free-library' ), 503 );
		}

		$db_manager    = Free_Library_Database::instance();
		$authors_table = $db_manager->get_table_name( 'authors' );
		$users_table   = $this->users_table( $wpdb );

		$active = $this->transaction_state( $wpdb );
		if ( ! $this->is_current_driver( $wpdb ) || null === $active ) {
			return $this->error( 'rest_network_author_transaction_failed', static fn() => __( 'The author identity transaction could not be checked.', 'free-library' ), 503 );
		}
		if ( true === $active ) {
			return $this->error( 'rest_network_author_transaction_active', static fn() => __( 'The author identity resolver cannot run inside an existing transaction.', 'free-library' ), 409 );
		}

		$owns_transaction = false;
		if ( ! $this->is_current_driver( $wpdb ) || ! $this->clear_db_error( $wpdb ) || ! $this->is_current_driver( $wpdb ) ) {
			return $this->error( 'rest_network_author_transaction_failed', static fn() => __( 'The author identity transaction could not be checked.', 'free-library' ), 503 );
		}

		// Mark the attempted begin before calling the driver so an ambiguous START
		// can receive one cleanup attempt on this captured object.
		$owns_transaction = true;
		try {
			$started = $wpdb->query( 'START TRANSACTION' );
		} catch ( Throwable $exception ) {
			$started = null;
		}
		$start_diagnostic_clean = $this->has_clean_db_error( $wpdb );
		if ( ! $this->is_control_ack( $started ) || ! $start_diagnostic_clean || ! $this->is_current_driver( $wpdb ) ) {
			return $this->abort( $wpdb, $owns_transaction, 'rest_network_author_transaction_failed', static fn() => __( 'The author identity transaction could not be started.', 'free-library' ), 503 );
		}

		$active = $this->transaction_state( $wpdb );
		if ( true !== $active || ! $this->is_current_driver( $wpdb ) ) {
			return $this->abort( $wpdb, $owns_transaction, 'rest_network_author_transaction_failed', static fn() => __( 'The author identity transaction could not be checked.', 'free-library' ), 503 );
		}

		try {
			$prepared_user_lock = $this->prepare_sql( $wpdb, "SELECT ID FROM {$users_table} WHERE ID = %d FOR UPDATE", array( $user_id ) );
			if ( null === $prepared_user_lock ) {
				if ( ! $this->is_current_driver( $wpdb ) ) {
					return $this->abort( $wpdb, $owns_transaction, 'rest_network_author_transaction_failed', static fn() => __( 'The author identity transaction could not be checked.', 'free-library' ), 503 );
				}
				return $this->abort( $wpdb, $owns_transaction, 'rest_network_author_lookup_failed', static fn() => __( 'The Network user could not be locked.', 'free-library' ), 503 );
			}
			if ( ! $this->is_current_driver( $wpdb ) || ! $this->clear_db_error( $wpdb ) || ! $this->is_current_driver( $wpdb ) ) {
				return $this->abort( $wpdb, $owns_transaction, 'rest_network_author_transaction_failed', static fn() => __( 'The author identity transaction could not be checked.', 'free-library' ), 503 );
			}
			try {
				$locked_user = $wpdb->get_var( $prepared_user_lock ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepare_sql() binds the user ID in the fixed canonical users-table query and admits the exact prepared result.
			} catch ( Throwable $exception ) {
				$locked_user = false;
			}
			$lock_diagnostic_clean = $this->has_clean_db_error( $wpdb );
			if ( ! $this->is_current_driver( $wpdb ) ) {
				return $this->abort( $wpdb, $owns_transaction, 'rest_network_author_transaction_failed', static fn() => __( 'The author identity transaction could not be checked.', 'free-library' ), 503 );
			}
			if ( false === $locked_user || ! $lock_diagnostic_clean ) {
				return $this->abort( $wpdb, $owns_transaction, 'rest_network_author_lookup_failed', static fn() => __( 'The Network user could not be locked.', 'free-library' ), 503 );
			}
			if ( (int) $locked_user !== $user_id ) {
				return $this->abort( $wpdb, $owns_transaction, 'rest_network_user_not_found', static fn() => __( 'Network user not found.', 'free-library' ), 404 );
			}

			$prepared_mapped_rows = $this->prepare_sql( $wpdb, "SELECT * FROM {$authors_table} WHERE network_user_id = %d ORDER BY id ASC FOR UPDATE", array( $user_id ) );
			if ( null === $prepared_mapped_rows ) {
				if ( ! $this->is_current_driver( $wpdb ) ) {
					return $this->abort( $wpdb, $owns_transaction, 'rest_network_author_transaction_failed', static fn() => __( 'The author identity transaction could not be checked.', 'free-library' ), 503 );
				}
				return $this->abort( $wpdb, $owns_transaction, 'rest_network_author_lookup_failed', static fn() => __( 'The Network author identity could not be checked.', 'free-library' ), 503 );
			}
			if ( ! $this->is_current_driver( $wpdb ) || ! $this->clear_db_error( $wpdb ) || ! $this->is_current_driver( $wpdb ) ) {
				return $this->abort( $wpdb, $owns_transaction, 'rest_network_author_transaction_failed', static fn() => __( 'The author identity transaction could not be checked.', 'free-library' ), 503 );
			}
			try {
				$rows = $wpdb->get_results( $prepared_mapped_rows ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepare_sql() binds the user ID in the fixed canonical author-map query and admits the exact prepared result.
			} catch ( Throwable $exception ) {
				$rows = false;
			}
			$rows_diagnostic_clean = $this->has_clean_db_error( $wpdb );
			if ( ! $this->is_current_driver( $wpdb ) ) {
				return $this->abort( $wpdb, $owns_transaction, 'rest_network_author_transaction_failed', static fn() => __( 'The author identity transaction could not be checked.', 'free-library' ), 503 );
			}
			if ( false === $rows || ! $rows_diagnostic_clean || ! is_array( $rows ) ) {
				return $this->abort( $wpdb, $owns_transaction, 'rest_network_author_lookup_failed', static fn() => __( 'The Network author identity could not be checked.', 'free-library' ), 503 );
			}

			if ( count( $rows ) > 1 ) {
				return $this->abort( $wpdb, $owns_transaction, 'rest_network_author_identity_conflict', static fn() => __( 'Multiple Library author mappings require explicit repair.', 'free-library' ), 409 );
			}

			$created = false;
			if ( 1 === count( $rows ) ) {
				$author = is_object( $rows[0] ) ? $rows[0] : (object) $rows[0];
				if ( 'network' !== (string) ( $author->author_type ?? '' ) || $this->positive_id( $author->network_user_id ?? 0 ) !== $user_id ) {
					return $this->abort( $wpdb, $owns_transaction, 'rest_network_author_identity_conflict', static fn() => __( 'The existing author mapping is not a canonical Network identity.', 'free-library' ), 409 );
				}
				$author_id = $this->positive_id( $author->id ?? 0 );
				if ( $author_id <= 0 ) {
					return $this->abort( $wpdb, $owns_transaction, 'rest_network_author_identity_conflict', static fn() => __( 'The existing author mapping is malformed.', 'free-library' ), 409 );
				}
			} else {
				$slug = $this->unique_slug( $wpdb, $authors_table, $display_name, $user_id );
				if ( is_wp_error( $slug ) ) {
					if ( ! $this->is_current_driver( $wpdb ) ) {
						return $this->abort( $wpdb, $owns_transaction, 'rest_network_author_transaction_failed', static fn() => __( 'The author identity transaction could not be checked.', 'free-library' ), 503 );
					}
					return $this->abort( $wpdb, $owns_transaction, $slug->get_error_code(), $slug->get_error_message(), (int) ( $slug->get_error_data()['status'] ?? 503 ) );
				}

				$timestamp = current_time( 'mysql' );
				$data      = array(
					'name'            => $display_name,
					'slug'            => $slug,
					'author_type'     => 'network',
					'entity_type'     => 'person',
					'is_structured'   => 0,
					'network_user_id' => $user_id,
					'photo_path'      => '',
					'og_photo_path'   => '',
					'date_created'    => $timestamp,
					'date_modified'   => $timestamp,
				);
				if ( ! $this->is_current_driver( $wpdb ) || ! $this->clear_db_error( $wpdb ) || ! $this->is_current_driver( $wpdb ) ) {
					return $this->abort( $wpdb, $owns_transaction, 'rest_network_author_transaction_failed', static fn() => __( 'The author identity transaction could not be checked.', 'free-library' ), 503 );
				}
				try {
					$inserted = $wpdb->insert( $authors_table, $data );
				} catch ( Throwable $exception ) {
					$inserted = false;
				}
				$insert_diagnostic_clean = $this->has_clean_db_error( $wpdb );
				if ( ! $this->is_current_driver( $wpdb ) ) {
					return $this->abort( $wpdb, $owns_transaction, 'rest_network_author_transaction_failed', static fn() => __( 'The author identity transaction could not be checked.', 'free-library' ), 503 );
				}
				$author_id = $this->positive_id( $wpdb->insert_id ?? 0 );
				if ( false === $inserted || 1 !== (int) $inserted || ! $insert_diagnostic_clean || $author_id <= 0 ) {
					return $this->abort( $wpdb, $owns_transaction, 'rest_network_author_save_failed', static fn() => __( 'The canonical Library author could not be saved.', 'free-library' ), 500 );
				}
				$created = true;
			}

			$prepared_locked_row = $this->prepare_sql( $wpdb, "SELECT * FROM {$authors_table} WHERE id = %d FOR UPDATE", array( $author_id ) );
			if ( null === $prepared_locked_row ) {
				if ( ! $this->is_current_driver( $wpdb ) ) {
					return $this->abort( $wpdb, $owns_transaction, 'rest_network_author_transaction_failed', static fn() => __( 'The author identity transaction could not be checked.', 'free-library' ), 503 );
				}
				return $this->abort( $wpdb, $owns_transaction, 'rest_network_author_lookup_failed', static fn() => __( 'The canonical Library author could not be read back.', 'free-library' ), 503 );
			}
			if ( ! $this->is_current_driver( $wpdb ) || ! $this->clear_db_error( $wpdb ) || ! $this->is_current_driver( $wpdb ) ) {
				return $this->abort( $wpdb, $owns_transaction, 'rest_network_author_transaction_failed', static fn() => __( 'The author identity transaction could not be checked.', 'free-library' ), 503 );
			}
			try {
				$stored = $wpdb->get_row( $prepared_locked_row ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepare_sql() binds the persisted ID in the fixed canonical author query and admits the exact prepared result.
			} catch ( Throwable $exception ) {
				$stored = false;
			}
			$stored_diagnostic_clean = $this->has_clean_db_error( $wpdb );
			if ( ! $this->is_current_driver( $wpdb ) ) {
				return $this->abort( $wpdb, $owns_transaction, 'rest_network_author_transaction_failed', static fn() => __( 'The author identity transaction could not be checked.', 'free-library' ), 503 );
			}
			if ( ! $stored || ! $stored_diagnostic_clean ) {
				return $this->abort( $wpdb, $owns_transaction, 'rest_network_author_lookup_failed', static fn() => __( 'The canonical Library author could not be read back.', 'free-library' ), 503 );
			}
			$stored = is_object( $stored ) ? $stored : (object) $stored;
			if ( 'network' !== (string) ( $stored->author_type ?? '' ) || $this->positive_id( $stored->network_user_id ?? 0 ) !== $user_id ) {
				return $this->abort( $wpdb, $owns_transaction, 'rest_network_author_identity_conflict', static fn() => __( 'The canonical Library author identity changed while it was being saved.', 'free-library' ), 409 );
			}

			if ( ! $this->is_current_driver( $wpdb ) || ! $this->clear_db_error( $wpdb ) || ! $this->is_current_driver( $wpdb ) ) {
				return $this->abort( $wpdb, $owns_transaction, 'rest_network_author_transaction_failed', static fn() => __( 'The author identity transaction could not be checked.', 'free-library' ), 503 );
			}
			try {
				$committed = $wpdb->query( 'COMMIT AND NO CHAIN NO RELEASE' );
			} catch ( Throwable $exception ) {
				$committed = null;
			}
			$commit_diagnostic_clean = $this->has_clean_db_error( $wpdb );
			if ( ! $this->is_control_ack( $committed ) || ! $commit_diagnostic_clean ) {
				return $this->abort( $wpdb, $owns_transaction, 'rest_network_author_commit_failed', static fn() => __( 'The author identity transaction could not be committed.', 'free-library' ), 503 );
			}

			// Acknowledged commit ends this invocation's ownership immediately. Any
			// later failure must leave subsequent or unrelated transaction work alone.
			$owns_transaction = false;
			if ( ! $this->is_current_driver( $wpdb ) ) {
				return $this->error( 'rest_network_author_commit_failed', static fn() => __( 'The author identity transaction could not be committed.', 'free-library' ), 503 );
			}
			$active = $this->transaction_state( $wpdb );
			if ( false !== $active || ! $this->is_current_driver( $wpdb ) ) {
				return $this->error( 'rest_network_author_commit_failed', static fn() => __( 'The author identity transaction could not be committed.', 'free-library' ), 503 );
			}

			$prepared_readback = $this->prepare_sql( $wpdb, "SELECT * FROM {$authors_table} WHERE id = %d", array( $author_id ) );
			if ( null === $prepared_readback ) {
				if ( ! $this->is_current_driver( $wpdb ) ) {
					return $this->error( 'rest_network_author_commit_failed', static fn() => __( 'The author identity transaction could not be committed.', 'free-library' ), 503 );
				}
				return $this->error( 'rest_network_author_lookup_failed', static fn() => __( 'The canonical Library author could not be read back.', 'free-library' ), 503 );
			}
			if ( ! $this->is_current_driver( $wpdb ) || ! $this->clear_db_error( $wpdb ) || ! $this->is_current_driver( $wpdb ) ) {
				return $this->error( 'rest_network_author_lookup_failed', static fn() => __( 'The canonical Library author could not be read back.', 'free-library' ), 503 );
			}
			try {
				$author = $wpdb->get_row( $prepared_readback ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepare_sql() binds the persisted ID in the fixed canonical author query and admits the exact prepared result.
			} catch ( Throwable $exception ) {
				$author = false;
			}
			$readback_diagnostic_clean = $this->has_clean_db_error( $wpdb );
			if ( ! $this->is_current_driver( $wpdb ) || ! $author || ! $readback_diagnostic_clean ) {
				return $this->error( 'rest_network_author_lookup_failed', static fn() => __( 'The canonical Library author could not be read back.', 'free-library' ), 503 );
			}
			$author = is_object( $author ) ? $author : (object) $author;
			if ( 'network' !== (string) ( $author->author_type ?? '' ) || $this->positive_id( $author->network_user_id ?? 0 ) !== $user_id ) {
				return $this->error( 'rest_network_author_identity_conflict', static fn() => __( 'The canonical Library author identity changed while it was being saved.', 'free-library' ), 409 );
			}

			$warnings = $this->namesake_warnings( $wpdb, $authors_table, $author );
			if ( is_wp_error( $warnings ) ) {
				return $warnings;
			}
			if ( ! $this->is_current_driver( $wpdb ) ) {
				return $this->error( 'rest_network_author_warning_lookup_failed', static fn() => __( 'Same-name author warnings could not be read.', 'free-library' ), 503 );
			}

			return array(
				'created'  => $created,
				'author'   => $author,
				'warnings' => $warnings,
			);
		} catch ( Throwable $exception ) {
			if ( $owns_transaction ) {
				return $this->abort( $wpdb, $owns_transaction, 'rest_network_author_persistence_failed', static fn() => __( 'The canonical Library author could not be persisted.', 'free-library' ), 503 );
			}
			return $this->error( 'rest_network_author_persistence_failed', static fn() => __( 'The canonical Library author could not be persisted.', 'free-library' ), 503 );
		}
	}

	/**
	 * Allocate the first available stable slug for a host user.
	 *
	 * @param object $wpdb Captured WordPress-compatible database driver.
	 * @param string $authors_table Canonical author table name.
	 * @param string $name Display name used as the slug base.
	 * @param int    $user_id Positive WordPress user ID.
	 * @return string|WP_Error
	 */
	private function unique_slug( object $wpdb, string $authors_table, string $name, int $user_id ) {
		$base = sanitize_title( $name );
		if ( '' === $base ) {
			$base = 'network-user';
		}
		$base .= '-' . $user_id;
		for ( $suffix = 0; $suffix < 100; $suffix++ ) {
			$slug          = 0 === $suffix ? $base : $base . '-' . ( $suffix + 1 );
			$prepared_slug = $this->prepare_sql( $wpdb, "SELECT id FROM {$authors_table} WHERE slug = %s LIMIT 1 FOR UPDATE", array( $slug ) );
			if ( null === $prepared_slug ) {
				return $this->error( 'rest_network_author_lookup_failed', static fn() => __( 'The author slug could not be checked.', 'free-library' ), 503 );
			}
			if ( ! $this->is_current_driver( $wpdb ) || ! $this->clear_db_error( $wpdb ) || ! $this->is_current_driver( $wpdb ) ) {
				return $this->error( 'rest_network_author_lookup_failed', static fn() => __( 'The author slug could not be checked.', 'free-library' ), 503 );
			}
			try {
				$found = $wpdb->get_var( $prepared_slug ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepare_sql() binds the candidate slug in the fixed canonical author query and admits the exact prepared result.
			} catch ( Throwable $exception ) {
				$found = false;
			}
			$slug_diagnostic_clean = $this->has_clean_db_error( $wpdb );
			if ( ! $this->is_current_driver( $wpdb ) || false === $found || ! $slug_diagnostic_clean ) {
				return $this->error( 'rest_network_author_lookup_failed', static fn() => __( 'The author slug could not be checked.', 'free-library' ), 503 );
			}
			if ( null === $found || '' === (string) $found || 0 === (int) $found ) {
				return $slug;
			}
		}

		return $this->error( 'rest_network_author_identity_conflict', static fn() => __( 'A stable author slug could not be allocated.', 'free-library' ), 409 );
	}

	/**
	 * Read same-name custom author candidates after ownership has completed.
	 *
	 * @param object $wpdb Captured WordPress-compatible database driver.
	 * @param string $authors_table Canonical author table name.
	 * @param object $author Persisted canonical author row.
	 * @return array<int,NetworkAuthorWarning>|WP_Error
	 */
	private function namesake_warnings( object $wpdb, string $authors_table, object $author ) {
		if ( ! $this->is_current_driver( $wpdb ) ) {
			return $this->error( 'rest_network_author_warning_lookup_failed', static fn() => __( 'Same-name author warnings could not be read.', 'free-library' ), 503 );
		}

		$prepared_warning_rows = $this->prepare_sql( $wpdb, "SELECT id,slug,name FROM {$authors_table} WHERE id <> %d AND author_type = 'custom' AND LOWER(name) = LOWER(%s) ORDER BY id ASC LIMIT 20", array( (int) $author->id, (string) $author->name ) );
		if ( null === $prepared_warning_rows || ! $this->is_current_driver( $wpdb ) ) {
			return $this->error( 'rest_network_author_warning_lookup_failed', static fn() => __( 'Same-name author warnings could not be read.', 'free-library' ), 503 );
		}
		if ( ! $this->clear_db_error( $wpdb ) || ! $this->is_current_driver( $wpdb ) ) {
			return $this->error( 'rest_network_author_warning_lookup_failed', static fn() => __( 'Same-name author warnings could not be read.', 'free-library' ), 503 );
		}
		try {
			$rows = $wpdb->get_results( $prepared_warning_rows, defined( 'ARRAY_A' ) ? ARRAY_A : 'ARRAY_A' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepare_sql() binds the author ID and name in the fixed canonical warning query and admits the exact prepared result.
		} catch ( Throwable $exception ) {
			$rows = false;
		}
		$warning_diagnostic_clean = $this->has_clean_db_error( $wpdb );
		if ( ! $this->is_current_driver( $wpdb ) || false === $rows || ! $warning_diagnostic_clean || ! is_array( $rows ) ) {
			return $this->error( 'rest_network_author_warning_lookup_failed', static fn() => __( 'Same-name author warnings could not be read.', 'free-library' ), 503 );
		}

		try {
			$warnings = array();
			foreach ( $rows as $row ) {
				if ( ! $this->is_current_driver( $wpdb ) ) {
					return $this->error( 'rest_network_author_warning_lookup_failed', static fn() => __( 'Same-name author warnings could not be read.', 'free-library' ), 503 );
				}
				$row = is_array( $row ) ? $row : (array) $row;
				$id  = $this->positive_id( $row['id'] ?? 0 );
				if ( $id <= 0 ) {
					continue;
				}
				$slug = substr( sanitize_text_field( (string) ( $row['slug'] ?? '' ) ), 0, 255 );
				if ( ! $this->is_current_driver( $wpdb ) ) {
					return $this->error( 'rest_network_author_warning_lookup_failed', static fn() => __( 'Same-name author warnings could not be read.', 'free-library' ), 503 );
				}
				$name = substr( sanitize_text_field( (string) ( $row['name'] ?? '' ) ), 0, 255 );
				if ( ! $this->is_current_driver( $wpdb ) ) {
					return $this->error( 'rest_network_author_warning_lookup_failed', static fn() => __( 'Same-name author warnings could not be read.', 'free-library' ), 503 );
				}
				$warnings[] = array(
					'id'   => $id,
					'slug' => $slug,
					'name' => $name,
				);
			}

			if ( ! $this->is_current_driver( $wpdb ) ) {
				return $this->error( 'rest_network_author_warning_lookup_failed', static fn() => __( 'Same-name author warnings could not be read.', 'free-library' ), 503 );
			}
			if ( empty( $warnings ) ) {
				return array();
			}

			$message = __( 'Same-name custom author profiles remain separate; review them manually before any merge.', 'free-library' );
			if ( ! $this->is_current_driver( $wpdb ) ) {
				return $this->error( 'rest_network_author_warning_lookup_failed', static fn() => __( 'Same-name author warnings could not be read.', 'free-library' ), 503 );
			}
			return array(
				array(
					'code'       => 'same_name_custom_authors',
					'message'    => $message,
					'candidates' => $warnings,
				),
			);
		} catch ( Throwable $exception ) {
			return $this->error( 'rest_network_author_warning_lookup_failed', static fn() => __( 'Same-name author warnings could not be read.', 'free-library' ), 503 );
		}
	}

	/**
	 * Attempt one rollback on the captured driver and confirm it is idle.
	 *
	 * @param object $wpdb Captured WordPress-compatible database driver.
	 * @return bool Whether rollback and restored driver state were confirmed.
	 */
	private function rollback_owned_transaction( object $wpdb ): bool {
		$previous_suppression  = null;
		$can_restore           = false;
		$restored              = false;
		$rollback_ack          = false;
		$rollback_clean        = false;
		$active_after_rollback = null;

		try {
			if ( method_exists( $wpdb, 'suppress_errors' ) ) {
				$suppression = $wpdb->suppress_errors( true );
				if ( is_bool( $suppression ) ) {
					$previous_suppression = $suppression;
					$can_restore          = true;
				}
			}
		} catch ( Throwable $exception ) {
			$can_restore = false;
		}

		try {
			$diagnostic_cleared = $this->clear_db_error( $wpdb );
			try {
				$rolled_back = $wpdb->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
			} catch ( Throwable $exception ) {
				$rolled_back = null;
			}
			$rollback_ack   = $this->is_control_ack( $rolled_back );
			$rollback_clean = $diagnostic_cleared && $this->has_clean_db_error( $wpdb );
			try {
				$active_after_rollback = Free_Library_Transaction_State::is_active( $wpdb );
			} catch ( Throwable $exception ) {
				$active_after_rollback = null;
			}
		} catch ( Throwable $exception ) {
			$rollback_clean = false;
		} finally {
			if ( $can_restore ) {
				try {
					$restored = is_bool( $wpdb->suppress_errors( $previous_suppression ) );
				} catch ( Throwable $exception ) {
					$restored = false;
				}
			}
		}

		return $can_restore && $restored && $rollback_ack && $rollback_clean && false === $active_after_rollback && $this->has_clean_db_error( $wpdb );
	}

	/**
	 * Abort a precommit operation and return its finite error when cleanup is proven.
	 *
	 * @param object         $wpdb Captured WordPress-compatible database driver.
	 * @param bool           $owns_transaction Whether this invocation attempted a begin.
	 * @param string         $code Error code to retain after confirmed cleanup.
	 * @param Closure|string $message Error text or deferred translation to retain after confirmed cleanup.
	 * @phpstan-param (Closure():string)|string $message
	 * @param int            $status HTTP status to retain after confirmed cleanup.
	 * @return WP_Error
	 */
	private function abort( object $wpdb, bool &$owns_transaction, string $code, Closure|string $message, int $status ): WP_Error {
		if ( ! $owns_transaction ) {
			return $this->error( $code, $message, $status );
		}

		// Retire ownership before cleanup so a thrown driver callback cannot retry it.
		$owns_transaction = false;
		if ( ! $this->rollback_owned_transaction( $wpdb ) ) {
			return $this->error( 'rest_network_author_transaction_failed', static fn() => __( 'The author identity transaction could not be checked.', 'free-library' ), 503 );
		}

		return $this->error( $code, $message, $status );
	}

	/**
	 * Prepare a fixed statement only while the captured object remains current.
	 *
	 * @param object                 $wpdb Captured WordPress-compatible database driver.
	 * @param string                 $sql Fixed SQL structure with placeholders.
	 * @param array<array-key,mixed> $values Bound values for the placeholders.
	 * @return string|null Nonempty prepared SQL, or null when preparation is untrusted.
	 */
	private function prepare_sql( object $wpdb, string $sql, array $values ): ?string {
		if ( ! $this->is_current_driver( $wpdb ) || ! $this->clear_db_error( $wpdb ) || ! $this->is_current_driver( $wpdb ) ) {
			return null;
		}

		try {
			$prepared = $wpdb->prepare( $sql, ...$values ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- All private callers supply fixed clauses and canonical table identifiers; every data value is passed as a placeholder argument.
		} catch ( Throwable $exception ) {
			return null;
		}

		if ( ! is_string( $prepared ) || '' === trim( $prepared ) || ! $this->has_clean_db_error( $wpdb ) || ! $this->is_current_driver( $wpdb ) ) {
			return null;
		}

		return $prepared;
	}

	/**
	 * Probe transaction state only while the captured database object is current.
	 *
	 * @phpstan-impure
	 *
	 * @param object $wpdb Captured WordPress-compatible database driver.
	 * @return bool|null Exact active/idle observation, or null when unavailable.
	 */
	private function transaction_state( object $wpdb ): ?bool {
		if ( ! $this->is_current_driver( $wpdb ) ) {
			return null;
		}

		try {
			$active = Free_Library_Transaction_State::is_active( $wpdb );
		} catch ( Throwable $exception ) {
			return null;
		}

		if ( ! is_bool( $active ) || ! $this->is_current_driver( $wpdb ) ) {
			return null;
		}

		return $active;
	}

	/**
	 * Whether the captured database object is still the WordPress global driver.
	 *
	 * @phpstan-impure
	 *
	 * @param object $wpdb Captured WordPress-compatible database driver.
	 * @return bool
	 */
	private function is_current_driver( object $wpdb ): bool {
		return isset( $GLOBALS['wpdb'] ) && $GLOBALS['wpdb'] === $wpdb;
	}

	/**
	 * Require a writable, present database diagnostic cell and clear it.
	 *
	 * @phpstan-impure
	 *
	 * @param object $wpdb Captured WordPress-compatible database driver.
	 * @return bool Whether a string diagnostic cell was cleared.
	 */
	private function clear_db_error( object $wpdb ): bool {
		try {
			if ( ! property_exists( $wpdb, 'last_error' ) ) {
				return false;
			}
			$wpdb->last_error = '';
			$diagnostic       = $this->db_error( $wpdb );
			return is_string( $diagnostic ) && '' === $diagnostic;
		} catch ( Throwable $exception ) {
			return false;
		}
	}

	/**
	 * Admit only an exactly empty string in the native diagnostic cell.
	 *
	 * @phpstan-impure
	 *
	 * @param object $wpdb Captured WordPress-compatible database driver.
	 * @return bool
	 */
	private function has_clean_db_error( object $wpdb ): bool {
		$diagnostic = $this->db_error( $wpdb );
		return is_string( $diagnostic ) && '' === $diagnostic;
	}

	/**
	 * Read the current diagnostic cell without normalizing its raw type.
	 *
	 * @param object $wpdb Captured WordPress-compatible database driver.
	 * @return mixed Raw diagnostic value, or null when absent/unreadable.
	 */
	private function db_error( object $wpdb ) {
		try {
			if ( ! property_exists( $wpdb, 'last_error' ) ) {
				return null;
			}
			return $wpdb->last_error;
		} catch ( Throwable $exception ) {
			return null;
		}
	}

	/**
	 * Admit native zero/one acknowledgments only.
	 *
	 * @param mixed $result Raw control-query result.
	 * @return bool
	 */
	private function is_control_ack( $result ): bool {
		return 0 === $result || 1 === $result;
	}

	/**
	 * Preserve WordPress's configured users table mapping and existing fallback.
	 *
	 * @param object $wpdb Captured WordPress-compatible database driver.
	 * @return string
	 */
	private function users_table( object $wpdb ): string {
		if ( isset( $wpdb->users ) && is_string( $wpdb->users ) && '' !== $wpdb->users ) {
			return $wpdb->users;
		}
		if ( isset( $wpdb->prefix ) && is_string( $wpdb->prefix ) ) {
			return $wpdb->prefix . 'users';
		}
		return 'wp_users';
	}

	/**
	 * Normalize only a positive integer or decimal-string identity.
	 *
	 * @param mixed $value Raw identity value.
	 * @return int
	 */
	private function positive_id( $value ): int {
		if ( is_int( $value ) ) {
			return $value > 0 ? $value : 0;
		}
		if ( is_string( $value ) && preg_match( '/^[0-9]+$/D', $value ) ) {
			$value = (int) $value;
			return $value > 0 ? $value : 0;
		}
		return 0;
	}

	/**
	 * Construct the existing translated REST error envelope.
	 *
	 * @param string         $code Stable REST error code.
	 * @param Closure|string $message Existing source message or deferred translation.
	 * @phpstan-param (Closure():string)|string $message
	 * @param int            $status HTTP status.
	 * @return WP_Error
	 */
	private function error( string $code, Closure|string $message, int $status ): WP_Error {
		return new WP_Error( $code, $message instanceof Closure ? $message() : $message, array( 'status' => (int) $status ) );
	}
}

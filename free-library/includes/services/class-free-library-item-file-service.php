<?php
/**
 * Existing-item file commands and guarded recovery.
 *
 * @package Free_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-free-library-item-file-materializer.php';
require_once dirname( __DIR__ ) . '/core/class-free-library-derived-editions.php';

if ( ! class_exists( 'Free_Library_Version_TOC_Rebind' ) ) {
	require_once __DIR__ . '/class-free-library-version-toc-rebind.php';
}

if ( ! class_exists( 'Free_Library_Version_Withdrawal' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-version-withdrawal.php';
}

if ( ! class_exists( 'Free_Library_Transaction_State' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-transaction-state.php';
}

/**
 * Persist bounded idempotency receipts and revision-bound item metadata.
 */
final class Free_Library_Item_File_Receipt_Journal {

	const RECEIPTS_KEY = 'file_operation_receipts_v1';
	const MAX_RECEIPTS = 20;

	/**
	 * Bind the actor and exact normalized request to the existing receipt hash.
	 *
	 * @param string              $command Existing command selector.
	 * @param mixed               $item_id Item identity, cast to integer.
	 * @param mixed               $actor_id Actor identity, cast to integer.
	 * @param array<string,mixed> $normalized Admitted command fields.
	 * @return string SHA-256 of the existing sorted JSON material.
	 */
	public static function operation_hash( $command, $item_id, $actor_id, $normalized ) {
		$material = array(
			'command'  => $command,
			'item_id'  => (int) $item_id,
			'actor_id' => (int) $actor_id,
		);
		foreach ( $normalized as $key => $value ) {
			if ( 'idempotency_key' === $key ) {
				continue;
			}
			$material[ $key ] = $value;
		}
		ksort( $material );
		$encoded = function_exists( 'wp_json_encode' ) ? wp_json_encode( $material ) : json_encode( $material );
		return hash( 'sha256', false === $encoded ? '' : $encoded );
	}

	/**
	 * Decode item metadata while preserving already-decoded fields.
	 *
	 * @param mixed $raw Stored JSON or already-decoded metadata.
	 * @return array<array-key,mixed>|WP_Error
	 */
	public static function decode_extra_data( $raw ) {
		if ( is_array( $raw ) ) {
			return $raw;
		}
		if ( null === $raw || '' === trim( (string) $raw ) ) {
			return array();
		}
		$decoded = json_decode( (string) $raw, true );
		if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $decoded ) ) {
			return self::invalid( 'item_file_extra_data_invalid', 500 );
		}
		return $decoded;
	}

	/**
	 * Find a matching historical receipt or refuse a conflicting key.
	 *
	 * @param array<array-key,mixed> $extra Decoded item metadata.
	 * @param string                 $key Admitted idempotency key.
	 * @param string                 $op_hash Exact current request hash.
	 * @return array<array-key,mixed>|WP_Error|null Stored result, conflict, or no match.
	 */
	public static function find_receipt( $extra, $key, $op_hash ) {
		$receipts = isset( $extra[ self::RECEIPTS_KEY ] ) && is_array( $extra[ self::RECEIPTS_KEY ] ) ? $extra[ self::RECEIPTS_KEY ] : array();
		foreach ( $receipts as $receipt ) {
			if ( ! is_array( $receipt ) || ! isset( $receipt['idempotency_key'] ) || ! hash_equals( (string) $receipt['idempotency_key'], (string) $key ) ) {
				continue;
			}
			if ( ! isset( $receipt['op_hash'] ) || ! hash_equals( (string) $receipt['op_hash'], (string) $op_hash ) ) {
				return self::invalid( 'item_file_idempotency_conflict', 409 );
			}
			return isset( $receipt['result'] ) && is_array( $receipt['result'] ) ? $receipt['result'] : array();
		}
		return null;
	}

	/**
	 * Refuse new keys at capacity without evicting or recycling stored keys.
	 *
	 * @param array<array-key,mixed> $extra Decoded item metadata.
	 * @param string                 $key Admitted idempotency key.
	 * @return true|WP_Error
	 */
	public static function assert_receipt_capacity( $extra, $key ) {
		$receipts = isset( $extra[ self::RECEIPTS_KEY ] ) && is_array( $extra[ self::RECEIPTS_KEY ] ) ? $extra[ self::RECEIPTS_KEY ] : array();
		foreach ( $receipts as $receipt ) {
			if ( is_array( $receipt ) && isset( $receipt['idempotency_key'] ) && hash_equals( (string) $receipt['idempotency_key'], (string) $key ) ) {
				return true;
			}
		}
		if ( count( $receipts ) >= self::MAX_RECEIPTS ) {
			return self::invalid( 'item_file_receipt_capacity', 409 );
		}
		return true;
	}

	/**
	 * Append one current receipt while preserving unrelated metadata and old entries.
	 *
	 * @param array<array-key,mixed> $extra Decoded item metadata.
	 * @param string                 $key Admitted idempotency key.
	 * @param string                 $op_hash Exact current request hash.
	 * @param array<array-key,mixed> $result Constructed operation-specific result.
	 * @return array<array-key,mixed>|WP_Error Updated metadata or capacity error.
	 */
	public static function store_receipt( $extra, $key, $op_hash, $result ) {
		$receipts = isset( $extra[ self::RECEIPTS_KEY ] ) && is_array( $extra[ self::RECEIPTS_KEY ] ) ? array_values( $extra[ self::RECEIPTS_KEY ] ) : array();
		if ( count( $receipts ) >= self::MAX_RECEIPTS ) {
			return self::invalid( 'item_file_receipt_capacity', 409 );
		}
		$receipts[]                  = array(
			'idempotency_key' => $key,
			'op_hash'         => $op_hash,
			'result'          => $result,
		);
		$extra[ self::RECEIPTS_KEY ] = $receipts;
		return $extra;
	}

	/**
	 * Persist receipt metadata and revision through CAS, with exact readback when the update affects zero rows.
	 *
	 * @param string                 $items_table Canonical items table name.
	 * @param int                    $item_id Item ID used by the CAS predicate.
	 * @param int                    $current_revision Expected current revision.
	 * @param array<array-key,mixed> $extra Decoded extra-data payload to encode.
	 * @param int                    $new_revision Revision value to persist.
	 * @param array<string,mixed>    $column_updates Additional item columns included in the update.
	 * @param string                 $idempotency_key Receipt lookup key for exact readback.
	 * @param string                 $op_hash Operation hash for exact readback.
	 * @return true|WP_Error Write/readback success or conflict/database error.
	 */
	public static function persist_extra_and_revision( $items_table, $item_id, $current_revision, $extra, $new_revision, $column_updates = array(), $idempotency_key = '', $op_hash = '' ) {
		global $wpdb;
		$payload = array_merge(
			$column_updates,
			array(
				'extra_data'       => wp_json_encode( $extra ),
				'content_revision' => $new_revision,
			)
		);
		$where   = array(
			'id'               => (int) $item_id,
			'content_revision' => (int) $current_revision,
		);
		if ( isset( $wpdb->last_error ) ) {
			$wpdb->last_error = '';
		}
		try {
			$ok = $wpdb->update( $items_table, $payload, $where );
		} catch ( Throwable $error ) {
			$ok = false;
		}
		if ( false === $ok || ! empty( $wpdb->last_error ) ) {
			return self::invalid( 'item_file_database_unavailable', 500 );
		}
		if ( 0 === (int) $ok ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table identifiers come from the canonical database map.
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$items_table} WHERE id = %d", (int) $item_id ) );
			if ( empty( $wpdb->last_error ) && $row && (int) ( $row->content_revision ?? 0 ) === (int) $new_revision ) {
				$rebound = self::decode_extra_data( $row->extra_data ?? null );
				if ( ! is_wp_error( $rebound ) ) {
					$found = self::find_receipt( $rebound, (string) $idempotency_key, (string) $op_hash );
					if ( is_array( $found ) ) {
						$columns_match = true;
						foreach ( $column_updates as $column => $want ) {
							$have = is_array( $row ) ? ( $row[ $column ] ?? null ) : ( $row->{$column} ?? null );
							if ( (string) $have !== (string) $want ) {
								$columns_match = false;
								break;
							}
						}
						if ( $columns_match ) {
							return true;
						}
					} elseif ( is_wp_error( $found ) ) {
						return $found;
					}
				} else {
					return $rebound;
				}
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table identifiers come from the canonical database map.
			$fresh = $wpdb->get_var( $wpdb->prepare( "SELECT content_revision FROM {$items_table} WHERE id = %d", (int) $item_id ) );
			return self::conflict( false === $fresh || null === $fresh ? $current_revision : (int) $fresh );
		}
		return true;
	}

	/**
	 * Build the existing file-command error envelope.
	 *
	 * @param string                 $code Existing finite error code.
	 * @param int                    $status Existing HTTP status.
	 * @param array<array-key,mixed> $data Additional error data.
	 * @return WP_Error
	 */
	private static function invalid( $code, $status, $data = array() ) {
		return new WP_Error( $code, __( 'The file command could not be completed.', 'free-library' ), array_merge( array( 'status' => $status ), $data ) );
	}

	/**
	 * Report the current revision using the existing conflict envelope.
	 *
	 * @param mixed $current_revision Current revision, cast to integer.
	 * @return WP_Error
	 */
	private static function conflict( $current_revision ) {
		return new WP_Error(
			'item_revision_conflict',
			__( 'The item was changed by another editor.', 'free-library' ),
			array(
				'status'            => 409,
				'expected_revision' => (int) $current_revision,
			)
		);
	}
}

/**
 * Own the bundled item storage lock and checked transaction boundaries.
 */
final class Free_Library_Item_File_Transaction_Guard {

	/**
	 * Request the bundled per-item storage lock when its migration service is available.
	 *
	 * @param int $item_id Item ID supplied to the lock helper.
	 * @return true|WP_Error Helper admission result.
	 */
	public static function acquire_item_lock( $item_id ) {
		if ( class_exists( 'Free_Library_Media_Storage_Migration' ) ) {
			try {
				return Free_Library_Media_Storage_Migration::acquire_item_storage_lock( (int) $item_id );
			} catch ( Throwable $error ) {
				return self::invalid( 'item_file_lock_failed', 503 );
			}
		}
		return true;
	}

	/**
	 * Attempt to release the bundled per-item storage lock when its migration service is available.
	 *
	 * @param int $item_id Item ID supplied to the lock helper.
	 * @return void
	 */
	public static function release_item_lock( $item_id ) {
		if ( class_exists( 'Free_Library_Media_Storage_Migration' ) ) {
			try {
				Free_Library_Media_Storage_Migration::release_item_storage_lock( (int) $item_id );
			} catch ( Throwable $error ) {
				return;
			}
		}
	}

	/**
	 * Reject active or indeterminate transaction state before issuing START TRANSACTION.
	 *
	 * @return true|WP_Error Transaction-start result.
	 */
	public static function begin_transaction() {
		global $wpdb;
		if ( ! class_exists( 'Free_Library_Transaction_State' ) ) {
			return self::invalid( 'item_file_transaction_state_failed', 500 );
		}
		try {
			$state = Free_Library_Transaction_State::is_active( $wpdb );
		} catch ( Throwable $error ) {
			$state = null;
		}
		if ( true === $state ) {
			return self::invalid( 'item_file_nested_transaction', 500 );
		}
		if ( false !== $state ) {
			return self::invalid( 'item_file_transaction_state_failed', 500 );
		}
		if ( isset( $wpdb->last_error ) ) {
			$wpdb->last_error = '';
		}
		try {
			$started = $wpdb->query( 'START TRANSACTION' );
		} catch ( Throwable $error ) {
			$started = false;
		}
		if ( false === $started || ! empty( $wpdb->last_error ) ) {
			return self::invalid( 'item_file_transaction_start_failed', 500 );
		}
		return true;
	}

	/**
	 * Issue COMMIT AND NO CHAIN NO RELEASE and attempt rollback when the checked query reports failure.
	 *
	 * @return true|WP_Error Commit-query result.
	 */
	public static function commit_transaction() {
		global $wpdb;
		if ( isset( $wpdb->last_error ) ) {
			$wpdb->last_error = '';
		}
		try {
			$committed = $wpdb->query( 'COMMIT AND NO CHAIN NO RELEASE' );
		} catch ( Throwable $error ) {
			$committed = false;
		}
		if ( false === $committed || ! empty( $wpdb->last_error ) ) {
			self::rollback_transaction();
			return self::invalid( 'item_file_commit_failed', 500 );
		}
		return true;
	}

	/**
	 * Attempt ROLLBACK AND NO CHAIN NO RELEASE while swallowing query exceptions.
	 *
	 * @return void
	 */
	public static function rollback_transaction() {
		global $wpdb;
		try {
			$wpdb->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
		} catch ( Throwable $error ) {
			return;
		}
	}

	/**
	 * Roll back when marked in-transaction, release the item lock, and return the supplied error.
	 *
	 * @param bool     $in_transaction Whether this caller requests rollback.
	 * @param int      $item_id Item ID whose lock is released.
	 * @param WP_Error $error Existing operation error returned unchanged.
	 * @return WP_Error The supplied error instance.
	 */
	public static function abort( $in_transaction, $item_id, $error ) {
		if ( $in_transaction ) {
			self::rollback_transaction();
		}
		self::release_item_lock( $item_id );
		return $error;
	}

	/**
	 * Build the existing file-command error envelope.
	 *
	 * @param string $code Existing finite error code.
	 * @param int    $status Existing HTTP status.
	 * @return WP_Error
	 */
	private static function invalid( $code, $status ) {
		return new WP_Error( $code, __( 'The file command could not be completed.', 'free-library' ), array( 'status' => $status ) );
	}
}

/**
 * Validate and build schema-versioned attached-file trash markers.
 */
final class Free_Library_Item_File_Trash_State {

	const TRASH_SCHEMA_VERSION         = 2;
	const DEFAULT_TRASH_RETENTION_DAYS = 30;
	const MAX_TRASH_RETENTION_DAYS     = 3650;

	/**
	 * Validate exact schema-1 or schema-2 trash metadata and its row binding.
	 *
	 * @param mixed  $marker Candidate marker value.
	 * @param object $version Raw SELECT * trashed version row with dynamic properties.
	 * @return array<string,mixed>|WP_Error Validated marker or fail-closed error.
	 */
	public static function validate_marker( $marker, $version ) {
		if ( ! is_array( $marker ) ) {
			return self::invalid( 'item_file_trash_marker_invalid', 409 );
		}
		$schema_version = $marker['schema_version'] ?? null;
		if ( 1 === $schema_version ) {
			$expected_keys = array( 'schema_version', 'trashed_at', 'trashed_by', 'purge_after', 'retention_days', 'previous_is_primary', 'previous_legacy_source' );
		} elseif ( 2 === $schema_version ) {
			$expected_keys = array( 'schema_version', 'trashed_at', 'trashed_by', 'purge_after', 'retention_days', 'previous_is_primary' );
		} else {
			return self::invalid( 'item_file_trash_marker_invalid', 409 );
		}
		$keys = array_keys( $marker );
		sort( $keys );
		sort( $expected_keys );
		if ( $keys !== $expected_keys
			|| ! is_string( $marker['trashed_at'] ?? null )
			|| false === self::parse_utc_datetime( $marker['trashed_at'] )
			|| ! is_int( $marker['trashed_by'] ?? null ) || $marker['trashed_by'] < 1
			|| ! is_bool( $marker['previous_is_primary'] ?? null )
			|| ( 1 === $schema_version && ! is_bool( $marker['previous_legacy_source'] ?? null ) )
		) {
			return self::invalid( 'item_file_trash_marker_invalid', 409 );
		}
		$retention   = $marker['retention_days'];
		$purge_after = $marker['purge_after'];
		if ( null === $retention ) {
			if ( null !== $purge_after ) {
				return self::invalid( 'item_file_trash_marker_invalid', 409 );
			}
		} elseif ( ! is_int( $retention ) || $retention < 1 || $retention > self::MAX_TRASH_RETENTION_DAYS || ! is_string( $purge_after ) ) {
			return self::invalid( 'item_file_trash_marker_invalid', 409 );
		} else {
			$expected_purge_after = self::retention_deadline( $marker['trashed_at'], $retention );
			if ( is_wp_error( $expected_purge_after ) || ! hash_equals( $expected_purge_after, $purge_after ) ) {
				return self::invalid( 'item_file_trash_marker_invalid', 409 );
			}
		}
		if ( 'trashed' !== strtolower( trim( (string) ( $version->readiness_status ?? '' ) ) ) || (int) ( $version->item_id ?? 0 ) < 1 ) {
			return self::invalid( 'item_file_trash_marker_invalid', 409 );
		}
		return $marker;
	}

	/**
	 * Build a schema-versioned trash marker after computing its optional deadline.
	 *
	 * @param mixed $trashed_at Timestamp value stored as supplied.
	 * @param mixed $actor_id Actor selector cast to an integer.
	 * @param mixed $retention_days Raw interval checked by the deadline helper unless null.
	 * @param mixed $previous_is_primary Prior primary flag cast to bool.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function make_marker( $trashed_at, $actor_id, $retention_days, $previous_is_primary ) {
		$purge_after = self::retention_deadline( $trashed_at, $retention_days );
		if ( is_wp_error( $purge_after ) ) {
			return $purge_after;
		}
		return array(
			'schema_version'      => self::TRASH_SCHEMA_VERSION,
			'trashed_at'          => $trashed_at,
			'trashed_by'          => (int) $actor_id,
			'purge_after'         => $purge_after,
			'retention_days'      => $retention_days,
			'previous_is_primary' => (bool) $previous_is_primary,
		);
	}

	/**
	 * Compute the UTC purge deadline after the requested retention interval.
	 *
	 * @param mixed $trashed_at Timestamp input parsed when retention is finite.
	 * @param mixed $retention_days Null for indefinite retention; otherwise checked as a bounded integer.
	 * @return string|null|WP_Error
	 */
	public static function retention_deadline( $trashed_at, $retention_days ) {
		if ( null === $retention_days ) {
			return null;
		}
		if ( ! is_int( $retention_days ) || $retention_days < 1 || $retention_days > self::MAX_TRASH_RETENTION_DAYS ) {
			return self::invalid( 'item_file_invalid_retention_days', 400 );
		}
		$date = self::parse_utc_datetime( $trashed_at );
		if ( false === $date ) {
			return self::invalid( 'item_file_trash_timestamp_invalid', 500 );
		}
		return $date->modify( '+' . $retention_days . ' days' )->format( 'Y-m-d H:i:s' );
	}

	/**
	 * Parse the strict UTC database timestamp format used by trash metadata.
	 *
	 * @param mixed $value Candidate timestamp.
	 * @return DateTimeImmutable|false
	 */
	public static function parse_utc_datetime( $value ) {
		if ( ! is_string( $value ) || 1 !== preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $value ) ) {
			return false;
		}
		$utc    = new DateTimeZone( 'UTC' );
		$date   = DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $value, $utc );
		$errors = DateTimeImmutable::getLastErrors();
		if ( ! $date || ( is_array( $errors ) && ( $errors['warning_count'] > 0 || $errors['error_count'] > 0 ) ) ) {
			return false;
		}
		return $date->format( 'Y-m-d H:i:s' ) === $value ? $date : false;
	}

	/**
	 * Determine whether a validated trash marker has expired at the current UTC time.
	 *
	 * @param array<string,mixed> $marker Validated schema-1 or schema-2 marker.
	 * @return bool Indefinite retention is never considered expired.
	 */
	public static function trash_expired( $marker ) {
		if ( null === ( $marker['purge_after'] ?? null ) ) {
			return false;
		}
		$now = current_time( 'mysql', true );
		if ( false === self::parse_utc_datetime( $now ) ) {
			return false;
		}
		return strcmp( $marker['purge_after'], $now ) <= 0;
	}

	/**
	 * Decide whether restoring a version may make it primary.
	 *
	 * @param bool                $has_primary Whether another ready primary exists.
	 * @param array<string,mixed> $marker Validated trash marker.
	 * @return array{primary:bool}
	 */
	public static function restore_decision( $has_primary, $marker ) {
		return array(
			'primary' => ! $has_primary && ! empty( $marker['previous_is_primary'] ),
		);
	}

	/**
	 * Build the existing file-command error envelope.
	 *
	 * @param string $code Existing finite error code.
	 * @param int    $status Existing HTTP status.
	 * @return WP_Error
	 */
	private static function invalid( $code, $status ) {
		return new WP_Error( $code, __( 'The file command could not be completed.', 'free-library' ), array( 'status' => $status ) );
	}
}

/**
 * Inspect, clear and restore the prior item cover tuple, with exact provenance checks.
 */
final class Free_Library_Item_File_Cover_Recovery {

	const COVER_PROVENANCE_KEY = 'item_pdf_cover_v1';

	/**
	 * Check for a path or positive attachment ID in the normalized cover tuple.
	 *
	 * @param object|array<array-key,mixed> $item Raw item row.
	 * @return bool Whether the tuple contains a cover reference.
	 */
	public static function item_has_cover( $item ) {
		$tuple = self::cover_tuple( $item );
		return self::cover_tuple_present( $tuple );
	}

	/**
	 * Clear a present cover only when it belongs to the replaced primary version or its provenance.
	 *
	 * @param object $item Raw item row.
	 * @param object $old_version Raw predecessor version row.
	 * @return bool Whether replacement may clear this cover.
	 */
	public static function cover_clear_decision( $item, $old_version ) {
		if ( ! self::item_has_cover( $item ) ) {
			return false;
		}
		if ( ! empty( $old_version->is_primary ) ) {
			return true;
		}
		$tuple      = self::cover_tuple( $item );
		$provenance = $tuple['provenance'];
		$old_id     = (int) ( $old_version->id ?? 0 );
		return $old_id > 0 && is_array( $provenance ) && (int) ( $provenance['version_id'] ?? 0 ) === $old_id;
	}

	/**
	 * Normalize cover columns and retain provenance only when decoded metadata contains an array.
	 *
	 * @param object|array<array-key,mixed> $item Raw item row.
	 * @return array<string,mixed> Constructed cover fields.
	 */
	public static function cover_tuple( $item ) {
		$get        = function ( $key ) use ( $item ) {
			return is_array( $item ) ? ( $item[ $key ] ?? null ) : ( $item->{$key} ?? null );
		};
		$provenance = null;
		$extra      = Free_Library_Item_File_Receipt_Journal::decode_extra_data( $get( 'extra_data' ) );
		if ( ! is_wp_error( $extra ) && isset( $extra[ self::COVER_PROVENANCE_KEY ] ) && is_array( $extra[ self::COVER_PROVENANCE_KEY ] ) ) {
			$provenance = $extra[ self::COVER_PROVENANCE_KEY ];
		}
		return array(
			'thumbnail_path'      => trim( (string) ( $get( 'thumbnail_path' ) ?? '' ) ),
			'thumbnail_id'        => (int) ( $get( 'thumbnail_id' ) ?? 0 ),
			'thumbnail_gdrive_id' => trim( (string) ( $get( 'thumbnail_gdrive_id' ) ?? '' ) ),
			'og_image_path'       => trim( (string) ( $get( 'og_image_path' ) ?? '' ) ),
			'og_thumbnail_id'     => (int) ( $get( 'og_thumbnail_id' ) ?? 0 ),
			'provenance'          => $provenance,
		);
	}

	/**
	 * Check whether a constructed cover tuple has a path or positive attachment ID.
	 *
	 * @param array<array-key,mixed> $tuple Tuple keys are read with defaults when absent.
	 * @return bool Whether the tuple contains a cover reference.
	 */
	public static function cover_tuple_present( $tuple ) {
		return '' !== ( $tuple['thumbnail_path'] ?? '' )
			|| (int) ( $tuple['thumbnail_id'] ?? 0 ) > 0
			|| '' !== ( $tuple['thumbnail_gdrive_id'] ?? '' )
			|| '' !== ( $tuple['og_image_path'] ?? '' )
			|| (int) ( $tuple['og_thumbnail_id'] ?? 0 ) > 0;
	}

	/**
	 * Merge supported prior-cover values into caller-owned updates when the locked schema can represent them.
	 *
	 * @param array<string,mixed>    $item_updates Caller-owned updates.
	 * @param array<array-key,mixed> $tuple Stored prior-cover fields.
	 * @param object                 $locked_item Raw locked item row whose columns govern compatibility.
	 * @return true|WP_Error
	 */
	public static function apply_cover_tuple( &$item_updates, $tuple, $locked_item ) {
		$marker_values = array(
			'thumbnail_id'        => (int) ( $tuple['thumbnail_id'] ?? 0 ),
			'thumbnail_gdrive_id' => (string) ( $tuple['thumbnail_gdrive_id'] ?? '' ),
			'og_thumbnail_id'     => (int) ( $tuple['og_thumbnail_id'] ?? 0 ),
		);
		foreach ( $marker_values as $field => $value ) {
			if ( ! property_exists( $locked_item, $field ) && 0 !== $value && '' !== $value ) {
				return self::invalid( 'item_file_cover_recovery_requires_conversion', 409 );
			}
		}
		$updates = array( 'thumbnail_path' => (string) ( $tuple['thumbnail_path'] ?? '' ) );
		if ( property_exists( $locked_item, 'thumbnail_id' ) ) {
			$updates['thumbnail_id'] = $marker_values['thumbnail_id'];
		}
		if ( property_exists( $locked_item, 'thumbnail_gdrive_id' ) ) {
			$updates['thumbnail_gdrive_id'] = $marker_values['thumbnail_gdrive_id'];
		}
		$updates['og_image_path'] = (string) ( $tuple['og_image_path'] ?? '' );
		if ( property_exists( $locked_item, 'og_thumbnail_id' ) ) {
			$updates['og_thumbnail_id'] = $marker_values['og_thumbnail_id'];
		}
		$item_updates = array_merge( $item_updates, $updates );
		return true;
	}

	/**
	 * Permit restoration only when the current cover is empty or its provenance names the successor.
	 *
	 * @param object $item Raw locked item row.
	 * @param object $successor Raw successor version row.
	 * @return bool Whether the stashed cover may be restored.
	 */
	public static function cover_restore_decision( $item, $successor ) {
		$current = self::cover_tuple( $item );
		if ( ! self::cover_tuple_present( $current ) ) {
			return true;
		}
		$provenance = $current['provenance'];
		if ( is_array( $provenance ) && (int) ( $provenance['version_id'] ?? 0 ) === (int) ( $successor->id ?? 0 ) ) {
			return true;
		}
		return false;
	}

	/**
	 * Build the existing file-command error envelope.
	 *
	 * @param string $code Existing finite error code.
	 * @param int    $status Existing HTTP status.
	 * @return WP_Error
	 */
	private static function invalid( $code, $status ) {
		return new WP_Error( $code, __( 'The file command could not be completed.', 'free-library' ), array( 'status' => $status ) );
	}
}

/**
 * Bounded existing-item file commands: safe rename, staged PDF/EPUB
 * replacement with inverse guarded rollback, and explicit attached-file
 * trash, restore, listing, and retention-gated purge.
 *
 * Transport (exact, settled for gateway wiring):
 * - POST /free-library/v1/items/{id}/files/rename
 *   { version_id:int>0, file_name:string, expected_revision:int>0, idempotency_key:string }
 * - POST /free-library/v1/items/{id}/files/replace-pdf and /replace-epub
 *   { old_version_id:int>0, staged_version_id:int>0, expected_revision:int>0,
 *     idempotency_key:string, expected_sha256:string(64 hex plaintext digest),
 *     file_name?:string, retention_days?:int|null }
 * - POST /free-library/v1/items/{id}/files/rollback-pdf and /rollback-epub
 *   { replacement_version_id:int>0, expected_revision:int>0, idempotency_key:string }
 * - Trash/restore/purge use { version_id, expected_revision,
 *   idempotency_key }; trash accepts retention_days (default 30).
 * - POST /free-library/v1/items/{id}/files/withdraw and /reinstate use
 *   { version_id, expected_revision, idempotency_key }. Withdrawal keeps the
 *   version ready and referenced (course history, exact links, TOCs and
 *   annotations keep resolving it) and only stops the Library offering it to
 *   readers; see Free_Library_Version_Withdrawal. It never runs the deletion
 *   reference guard, and a primary version cannot be withdrawn.
 *
 * Mutations and listing require the canonical item-edit authority for an
 * explicit actor.
 * There is no legacy magic-flag bypass; public live authorization stays at the
 * MCP gateway. DELETE /uploads/staged-file/{id} is reused untouched, and the
 * LMS-only gdrive-adopt/provider-claim paths are never weakened by this
 * neutral command.
 *
 * Semantics preserved by this service:
 * - No full item PUT; bibliography, taxonomies, authors, and private state are
 *   never rewritten. Only the exact canonical version row(s), a narrow TOC
 *   fingerprint rebind on rename, explicitly bound cover stash/clear (replace)
 *   or guarded restore (rollback), and a bounded idempotency receipt list in
 *   items.extra_data change, plus content_revision +1.
 * - source_hash keeps its provider-reference meaning
 *   (hash('sha256', source_type + ':' + source_value), e.g. 'google_drive:ID').
 *   Verified plaintext digests are stored separately in
 *   source_metadata.pdf_replacement.verified_sha256 and never overwrite
 *   source_hash.
 * - Provider I/O (bounded Drive/local/media-library materialization with
 *   fail-closed ID/MIME/size parity to the cover service, decrypt of
 *   encrypted staged bytes, PDF signature/type/size checks, SHA-256) always
 *   runs before the DB transaction. Inside the transaction the service
 *   rechecks version identity, readiness, actor ownership, staged identity,
 *   and the item revision CAS under row locks.
 * - Replacement attaches the actor-owned unattached ready staged version as
 *   the successor with source_version_id lineage to the predecessor. The
 *   default 30-day retention marks that predecessor trashed so old delivery
 *   stops while its bytes, annotations, and TOC rows retain the same version
 *   identity; explicit null retention keeps it ready. No TOC/bookmark copying
 *   to new content; results warn that the new TOC needs review. Permanent
 *   deletion occurs only through explicit, retention-gated purge.
 * - Rename only changes the canonical version's original_filename. It never
 *   touches provider IDs, storage paths, version/reader
 *   links, or source hashes. TOC draft/published fingerprints are rebound in
 *   the same transaction only when they exactly matched the pre-rename
 *   fingerprint and their content hashes verify; already-stale TOCs stay stale.
 * - Prior cover handling: replace stashes the exact prior cover tuple
 *   (thumbnail/OG paths, IDs, and item_pdf_cover_v1 provenance) into the old
 *   version's replacement marker as recovery information, then clears the item
 *   cover columns and provenance so the existing generate_item_pdf_cover step
 *   can run for the successor (the cover service otherwise returns
 *   item_pdf_cover_conflict). Clearing happens only when the old version is
 *   the canonical source or owns the cover provenance; an unrelated cover is
 *   preserved. Rollback restores the stashed tuple only when
 *   the current cover is empty or bound to the successor; unrelated cover
 *   edits are never overwritten and the recovery record is retained.
 * - Idempotency receipts live in items.extra_data.file_operation_receipts_v1,
 *   bounded at 20 entries. At capacity a new key is refused; keys are never
 *   evicted or recycled. The operation hash binds the actor and the exact
 *   request including expected_revision: same key + identical request replays
 *   the stored receipt (checked before revision/stage/provider validation so
 *   repeats cannot fail, and rechecked under lock for same-key races); same
 *   key + differing input is a 409.
 *
 * @phpstan-type CoverTuple array{thumbnail_path:string,thumbnail_id:int,thumbnail_gdrive_id:string,og_image_path:string,og_thumbnail_id:int,provenance:array<array-key,mixed>|null}
 * @phpstan-type PositiveInteger int<1,max>
 * @phpstan-type NormalizedRename array{
 *     version_id: PositiveInteger,
 *     file_name: string,
 *     expected_revision: PositiveInteger,
 *     idempotency_key: string
 * }
 * @phpstan-type NormalizedReplacement array{
 *     old_version_id: PositiveInteger,
 *     staged_version_id: PositiveInteger,
 *     expected_revision: PositiveInteger,
 *     idempotency_key: string,
 *     expected_sha256: string,
 *     file_name?: string,
 *     retention_days?: int<1,3650>|null
 * }
 * @phpstan-type NormalizedLifecycleBase array{
 *     version_id: PositiveInteger,
 *     expected_revision: PositiveInteger,
 *     idempotency_key: string
 * }
 * @phpstan-type NormalizedTrash array{
 *     version_id: PositiveInteger,
 *     expected_revision: PositiveInteger,
 *     idempotency_key: string,
 *     retention_days: int<1,3650>
 * }
 * @phpstan-type NormalizedRollback array{
 *     replacement_version_id: PositiveInteger,
 *     expected_revision: PositiveInteger,
 *     idempotency_key: string
 * }
 * @phpstan-type NormalizedEpubAttachment array{
 *     staged_version_id: PositiveInteger,
 *     expected_revision: PositiveInteger,
 *     idempotency_key: string,
 *     expected_sha256: string,
 *     file_name?: string
 * }
 * @phpstan-type SupportedFileExtension 'pdf'|'epub'|'mobi'|'azw3'|'djvu'|'mp3'|'m4a'|'m4b'|'mp4'|'txt'|'html'|'vtt'|'jpg'|'jpeg'|'png'|'gif'|'webp'|'wav'|'ogg'|'oga'|'opus'|'flac'|''
 * @phpstan-type PreviewRename array{
 *     preview:true,
 *     dry_run:true,
 *     executed:false,
 *     command:'files/rename',
 *     item_id:int,
 *     version_id:PositiveInteger,
 *     file_name:string,
 *     provider_renamed:false,
 *     content_revision:int
 * }
 * @phpstan-type PreviewReplacement array{
 *     preview:true,
 *     dry_run:true,
 *     executed:false,
 *     command:'files/replace-pdf'|'files/replace-epub',
 *     item_id:int,
 *     old_version_id:PositiveInteger,
 *     staged_version_id:PositiveInteger,
 *     content_revision:int,
 *     cover_will_clear:bool,
 *     toc_warning:string
 * }
 * @phpstan-type PreviewRollback array{
 *     preview:true,
 *     dry_run:true,
 *     executed:false,
 *     command:'files/rollback-pdf'|'files/rollback-epub',
 *     item_id:int,
 *     replacement_version_id:PositiveInteger,
 *     predecessor_version_id:int,
 *     content_revision:int,
 *     cover_will_restore:bool
 * }
 * @phpstan-type PreviewEpubAttachment array{
 *     preview:true,
 *     dry_run:true,
 *     executed:false,
 *     command:'files/attach-epub',
 *     item_id:int,
 *     staged_version_id:PositiveInteger,
 *     file_name:string,
 *     will_become_primary:false,
 *     content_revision:int,
 *     toc_note:string
 * }
 * @phpstan-type PreviewTrash array{
 *     preview:true,
 *     dry_run:true,
 *     executed:false,
 *     command:'files/trash',
 *     item_id:int,
 *     version_id:PositiveInteger,
 *     retention_days:int<1,3650>,
 *     purge_after:string|null,
 *     content_revision:int
 * }
 * @phpstan-type PreviewRestore array{
 *     preview:true,
 *     dry_run:true,
 *     executed:false,
 *     command:'files/restore',
 *     item_id:int,
 *     version_id:PositiveInteger,
 *     will_become_primary:bool,
 *     content_revision:int
 * }
 * @phpstan-type PreviewPurge array{
 *     preview:true,
 *     dry_run:true,
 *     executed:false,
 *     command:'files/purge',
 *     item_id:int,
 *     version_id:PositiveInteger,
 *     purge_after:string|null,
 *     content_revision:int
 * }
 * @phpstan-type PreviewReaderOffer array{
 *     preview:true,
 *     dry_run:true,
 *     executed:false,
 *     command:'files/withdraw'|'files/reinstate',
 *     item_id:int,
 *     version_id:PositiveInteger,
 *     withdrawn:bool,
 *     content_revision:int
 * }
 * @phpstan-type ValidatedTrashMarker array{
 *         schema_version:1,
 *         trashed_at:string,
 *         trashed_by:PositiveInteger,
 *         purge_after:string|null,
 *         retention_days:int<1,3650>|null,
 *         previous_is_primary:bool,
 *         previous_legacy_source:bool
 *     }
 *     | array{
 *         schema_version:2,
 *         trashed_at:string,
 *         trashed_by:PositiveInteger,
 *         purge_after:string|null,
 *         retention_days:int<1,3650>|null,
 *         previous_is_primary:bool
 *     }
 * @phpstan-type TrashListEntry array{
 *     id:int,
 *     filename:string,
 *     file_type:string,
 *     trashed_at:string,
 *     purge_after:string|null,
 *     retention_days:int<1,3650>|null,
 *     expired:bool,
 *     superseded:bool
 * }
 * @phpstan-type TrashListing array{
 *     item_id:int,
 *     content_revision:int,
 *     entries:list<TrashListEntry>,
 *     limit:int<1,100>,
 *     offset:int<0,max>
 * }
 * @phpstan-type RestoreDecision array{primary:bool}
 * @phpstan-type PriorCoverRecovery array{
 *     thumbnail_path:string,
 *     thumbnail_id:int,
 *     thumbnail_gdrive_id:string,
 *     og_image_path:string,
 *     og_thumbnail_id:int,
 *     provenance:array<array-key,mixed>|null
 * }
 */
class Free_Library_Item_File_Service {

	const RECEIPTS_KEY                 = Free_Library_Item_File_Receipt_Journal::RECEIPTS_KEY;
	const MAX_RECEIPTS                 = Free_Library_Item_File_Receipt_Journal::MAX_RECEIPTS;
	const MAX_FILENAME_BYTES           = 255;
	const MAX_PDF_BYTES                = Free_Library_Item_File_Materializer::MAX_PDF_BYTES;
	const MAX_EPUB_BYTES               = Free_Library_Item_File_Materializer::MAX_EPUB_BYTES;
	const REPLACEMENT_SCHEMA_VERSION   = 1;
	const EPUB_ATTACH_SCHEMA_VERSION   = 1;
	const TRASH_SCHEMA_VERSION         = Free_Library_Item_File_Trash_State::TRASH_SCHEMA_VERSION;
	const DEFAULT_TRASH_RETENTION_DAYS = Free_Library_Item_File_Trash_State::DEFAULT_TRASH_RETENTION_DAYS;
	const MAX_TRASH_RETENTION_DAYS     = Free_Library_Item_File_Trash_State::MAX_TRASH_RETENTION_DAYS;
	const COVER_PROVENANCE_KEY         = Free_Library_Item_File_Cover_Recovery::COVER_PROVENANCE_KEY;

	/**
	 * Byte acquisition and validation; policy and transactions stay in this service.
	 *
	 * @var Free_Library_Item_File_Materializer
	 */
	private $materializer;

	/**
	 * Initialize the byte materializer without provider or filesystem work.
	 *
	 * @param mixed $drive_api Raw injectable Drive API value.
	 * @param mixed $local_storage Raw injectable local-storage value.
	 */
	public function __construct( $drive_api = null, $local_storage = null ) {
		$this->materializer = new Free_Library_Item_File_Materializer(
			$drive_api,
			$local_storage,
			static function ( string $code, int $status, array $data = array() ): WP_Error {
				return self::invalid( $code, $status, $data );
			}
		);
	}

	/**
	 * Materialize authorized navigation bytes without replacement staging grants.
	 * Retain temporary ownership until post-copy authority and identity reproof
	 * completes, including when a dependency throws.
	 *
	 * @param int $version_id Exact ready version.
	 * @param int $course_id Explicit working course context.
	 * @return array{path:string,bytes:int,sha256:string,own:bool}|WP_Error Internal plaintext bytes.
	 */
	public function materialize_navigation_version( int $version_id, int $course_id = 0 ) {
		if ( get_current_user_id() < 1 ) {
			return self::invalid( 'navigation_authentication_required', 401 );
		}
		$navigation = new Free_Library_Version_Navigation_Service();
		$version    = $navigation->authorize_version( $version_id, $course_id );
		if ( is_wp_error( $version ) ) {
			return $version;
		}
		$type = strtolower( (string) ( $version->file_type ?? '' ) );
		if ( in_array( $type, array( 'pdf', 'application/pdf' ), true ) ) {
			$result = $this->materializer->materialize_pdf( $version );
		} elseif ( in_array( $type, array( 'epub', 'application/epub+zip', 'application/x-epub+zip' ), true ) ) {
			$result = $this->materializer->materialize_epub( $version );
		} else {
			return self::invalid( 'navigation_format_unsupported', 415 );
		}
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$handed_off = false;
		try {
			$fresh = $navigation->authorize_version( $version_id, $course_id );
			$toc   = new Free_Library_Version_TOC_Service();
			if ( is_wp_error( $fresh ) || ! hash_equals( $toc->source_fingerprint( $version ), $toc->source_fingerprint( $fresh ) ) || (int) $version->item_id !== (int) $fresh->item_id ) {
				return is_wp_error( $fresh ) ? $fresh : self::invalid( 'navigation_source_changed', 409 );
			}
			$handed_off = true;
			return $result;
		} finally {
			if ( ! $handed_off && ! empty( $result['own'] ) ) {
				wp_delete_file( $result['path'] );
			}
		}
	}

	// ------------------------------------------------------------------
	// Normalizers (pure; also used for strict dry-run preview resolution).
	// ------------------------------------------------------------------

	/**
	 * Normalize the exact rename fields; request input stays untrusted until admitted.
	 *
	 * @param mixed $data Raw command input; non-arrays are rejected.
	 * @return NormalizedRename|WP_Error
	 */
	public static function normalize_rename( $data ) {
		if ( ! is_array( $data ) ) {
			return self::invalid( 'item_file_invalid_rename', 400 );
		}
		foreach ( array_keys( $data ) as $key ) {
			if ( ! in_array( $key, array( 'version_id', 'file_name', 'expected_revision', 'idempotency_key' ), true ) ) {
				return self::invalid( 'item_file_unknown_field', 400, array( 'field' => (string) $key ) );
			}
		}
		$version_id = self::positive_integer( $data['version_id'] ?? null );
		if ( false === $version_id ) {
			return self::invalid( 'item_file_invalid_version', 400 );
		}
		$revision = self::positive_integer( $data['expected_revision'] ?? null );
		if ( false === $revision ) {
			return self::invalid( 'item_file_revision_required', 400 );
		}
		$key = self::idempotency_key( $data['idempotency_key'] ?? null );
		if ( is_wp_error( $key ) ) {
			return $key;
		}
		if ( ! isset( $data['file_name'] ) || ! is_string( $data['file_name'] ) ) {
			return self::invalid( 'item_file_invalid_filename', 400 );
		}
		return array(
			'version_id'        => $version_id,
			'file_name'         => $data['file_name'],
			'expected_revision' => $revision,
			'idempotency_key'   => $key,
		);
	}

	/**
	 * Normalize a staged PDF replacement command.
	 *
	 * @param mixed $data Raw command input; non-arrays are rejected.
	 * @return NormalizedReplacement|WP_Error
	 */
	public static function normalize_replace( $data ) {
		return self::normalize_replacement( $data );
	}

	/**
	 * Normalize a staged EPUB replacement command.
	 *
	 * @param mixed $data Raw command input; non-arrays are rejected.
	 * @return NormalizedReplacement|WP_Error
	 */
	public static function normalize_replace_epub( $data ) {
		return self::normalize_replacement( $data );
	}

	/**
	 * Normalize the common fields for a staged PDF or EPUB replacement.
	 *
	 * The normalized SHA-256 is lowercase; its fixed hexadecimal length is not
	 * represented by this PHPStan string shape.
	 *
	 * @param mixed $data Raw command input; non-arrays are rejected.
	 * @return NormalizedReplacement|WP_Error
	 */
	private static function normalize_replacement( $data ) {
		if ( ! is_array( $data ) ) {
			return self::invalid( 'item_file_invalid_replace', 400 );
		}
		foreach ( array_keys( $data ) as $key ) {
			$allowed = array( 'old_version_id', 'staged_version_id', 'expected_revision', 'idempotency_key', 'expected_sha256', 'file_name', 'retention_days' );
			if ( ! in_array( $key, $allowed, true ) ) {
				return self::invalid( 'item_file_unknown_field', 400, array( 'field' => (string) $key ) );
			}
		}
		$old = self::positive_integer( $data['old_version_id'] ?? null );
		if ( false === $old ) {
			return self::invalid( 'item_file_invalid_version', 400 );
		}
		$staged = self::positive_integer( $data['staged_version_id'] ?? null );
		if ( false === $staged ) {
			return self::invalid( 'item_file_invalid_staged_version', 400 );
		}
		if ( $old === $staged ) {
			return self::invalid( 'item_file_same_version', 400 );
		}
		$revision = self::positive_integer( $data['expected_revision'] ?? null );
		if ( false === $revision ) {
			return self::invalid( 'item_file_revision_required', 400 );
		}
		$key = self::idempotency_key( $data['idempotency_key'] ?? null );
		if ( is_wp_error( $key ) ) {
			return $key;
		}
		$sha = $data['expected_sha256'] ?? null;
		if ( ! is_string( $sha ) || 1 !== preg_match( '/^[a-f0-9]{64}$/', $sha ) ) {
			return self::invalid( 'item_file_invalid_sha256', 400 );
		}
		$normalized = array(
			'old_version_id'    => $old,
			'staged_version_id' => $staged,
			'expected_revision' => $revision,
			'idempotency_key'   => $key,
			'expected_sha256'   => strtolower( $sha ),
		);
		if ( array_key_exists( 'file_name', $data ) ) {
			if ( ! is_string( $data['file_name'] ) ) {
				return self::invalid( 'item_file_invalid_filename', 400 );
			}
			$normalized['file_name'] = $data['file_name'];
		}
		// Omitted retention_days deliberately stays absent so pre-retention
		// PDF replacement receipts keep their exact historical operation hash.
		if ( array_key_exists( 'retention_days', $data ) ) {
			$retention = $data['retention_days'];
			if ( null !== $retention && ( ! is_int( $retention ) || $retention < 1 || $retention > self::MAX_TRASH_RETENTION_DAYS ) ) {
				return self::invalid( 'item_file_invalid_retention_days', 400 );
			}
			$normalized['retention_days'] = $retention;
		}
		return $normalized;
	}

	/**
	 * Normalize the trash command, including its required effective retention.
	 *
	 * @param mixed $data Raw command input; non-arrays are rejected.
	 * @return NormalizedTrash|WP_Error
	 */
	public static function normalize_trash( $data ) {
		return self::normalize_lifecycle( $data, 'trash' );
	}

	/**
	 * Normalize a restore command without a retention field.
	 *
	 * @param mixed $data Raw command input; non-arrays are rejected.
	 * @return NormalizedLifecycleBase|WP_Error
	 */
	public static function normalize_restore( $data ) {
		return self::normalize_lifecycle( $data, 'restore' );
	}

	/**
	 * Normalize a purge command without a retention field.
	 *
	 * @param mixed $data Raw command input; non-arrays are rejected.
	 * @return NormalizedLifecycleBase|WP_Error
	 */
	public static function normalize_purge( $data ) {
		return self::normalize_lifecycle( $data, 'purge' );
	}

	/**
	 * Normalize a reader-withdrawal command.
	 *
	 * @param mixed $data Raw command input; non-arrays are rejected.
	 * @return NormalizedLifecycleBase|WP_Error
	 */
	public static function normalize_withdraw( $data ) {
		return self::normalize_lifecycle( $data, 'withdraw' );
	}

	/**
	 * Normalize a command that offers a withdrawn version to readers again.
	 *
	 * @param mixed $data Raw command input; non-arrays are rejected.
	 * @return NormalizedLifecycleBase|WP_Error
	 */
	public static function normalize_reinstate( $data ) {
		return self::normalize_lifecycle( $data, 'reinstate' );
	}

	/**
	 * Normalize the common trash, restore, purge, withdraw and reinstate fields.
	 *
	 * @template TOperation of 'trash'|'restore'|'purge'|'withdraw'|'reinstate'
	 * @param mixed      $data      Raw command input; non-arrays are rejected.
	 * @param TOperation $operation One of the lifecycle operations.
	 * @return (TOperation is 'trash' ? NormalizedTrash : NormalizedLifecycleBase)|WP_Error
	 */
	private static function normalize_lifecycle( $data, $operation ) {
		if ( ! is_array( $data ) ) {
			return self::invalid( 'item_file_invalid_' . $operation, 400 );
		}
		$allowed = array( 'version_id', 'expected_revision', 'idempotency_key' );
		if ( 'trash' === $operation ) {
			$allowed[] = 'retention_days';
		}
		foreach ( array_keys( $data ) as $key ) {
			if ( ! in_array( $key, $allowed, true ) ) {
				return self::invalid( 'item_file_unknown_field', 400, array( 'field' => (string) $key ) );
			}
		}
		$version_id = self::positive_integer( $data['version_id'] ?? null );
		if ( false === $version_id ) {
			return self::invalid( 'item_file_invalid_version', 400 );
		}
		$revision = self::positive_integer( $data['expected_revision'] ?? null );
		if ( false === $revision ) {
			return self::invalid( 'item_file_revision_required', 400 );
		}
		$key = self::idempotency_key( $data['idempotency_key'] ?? null );
		if ( is_wp_error( $key ) ) {
			return $key;
		}
		$normalized = array(
			'version_id'        => $version_id,
			'expected_revision' => $revision,
			'idempotency_key'   => $key,
		);
		if ( 'trash' === $operation ) {
			$retention = array_key_exists( 'retention_days', $data ) ? $data['retention_days'] : self::DEFAULT_TRASH_RETENTION_DAYS;
			if ( ! is_int( $retention ) || $retention < 1 || $retention > self::MAX_TRASH_RETENTION_DAYS ) {
				return self::invalid( 'item_file_invalid_retention_days', 400 );
			}
			$normalized['retention_days'] = $retention;
		}
		return $normalized;
	}

	/**
	 * Normalize the selected replacement version and revision for rollback.
	 *
	 * @param mixed $data Raw command input; non-arrays are rejected.
	 * @return NormalizedRollback|WP_Error
	 */
	public static function normalize_rollback( $data ) {
		if ( ! is_array( $data ) ) {
			return self::invalid( 'item_file_invalid_rollback', 400 );
		}
		foreach ( array_keys( $data ) as $key ) {
			if ( ! in_array( $key, array( 'replacement_version_id', 'expected_revision', 'idempotency_key' ), true ) ) {
				return self::invalid( 'item_file_unknown_field', 400, array( 'field' => (string) $key ) );
			}
		}
		$version_id = self::positive_integer( $data['replacement_version_id'] ?? null );
		if ( false === $version_id ) {
			return self::invalid( 'item_file_invalid_version', 400 );
		}
		$revision = self::positive_integer( $data['expected_revision'] ?? null );
		if ( false === $revision ) {
			return self::invalid( 'item_file_revision_required', 400 );
		}
		$key = self::idempotency_key( $data['idempotency_key'] ?? null );
		if ( is_wp_error( $key ) ) {
			return $key;
		}
		return array(
			'replacement_version_id' => $version_id,
			'expected_revision'      => $revision,
			'idempotency_key'        => $key,
		);
	}

	/**
	 * Normalize an EPUB attach command.
	 *
	 * An attach binds one actor-owned unattached ready EPUB staged version
	 * as an additional item format. It never steals primary status, never
	 * deletes or supersedes an existing version, and stores the verified
	 * plaintext digest separately from the provider-identity source_hash.
	 *
	 * The normalized digest is lowercase; its fixed hexadecimal length is not
	 * represented by this PHPStan string shape.
	 *
	 * @param mixed $data Raw command input; non-arrays are rejected.
	 * @return NormalizedEpubAttachment|WP_Error
	 */
	public static function normalize_attach_epub( $data ) {
		if ( ! is_array( $data ) ) {
			return self::invalid( 'item_file_invalid_attach', 400 );
		}
		foreach ( array_keys( $data ) as $key ) {
			if ( ! in_array( $key, array( 'staged_version_id', 'expected_revision', 'idempotency_key', 'expected_sha256', 'file_name' ), true ) ) {
				return self::invalid( 'item_file_unknown_field', 400, array( 'field' => (string) $key ) );
			}
		}
		$staged = self::positive_integer( $data['staged_version_id'] ?? null );
		if ( false === $staged ) {
			return self::invalid( 'item_file_invalid_staged_version', 400 );
		}
		$revision = self::positive_integer( $data['expected_revision'] ?? null );
		if ( false === $revision ) {
			return self::invalid( 'item_file_revision_required', 400 );
		}
		$key = self::idempotency_key( $data['idempotency_key'] ?? null );
		if ( is_wp_error( $key ) ) {
			return $key;
		}
		$sha = $data['expected_sha256'] ?? null;
		if ( ! is_string( $sha ) || 1 !== preg_match( '/^[a-f0-9]{64}$/', $sha ) ) {
			return self::invalid( 'item_file_invalid_sha256', 400 );
		}
		$normalized = array(
			'staged_version_id' => $staged,
			'expected_revision' => $revision,
			'idempotency_key'   => $key,
			'expected_sha256'   => strtolower( $sha ),
		);
		if ( array_key_exists( 'file_name', $data ) ) {
			if ( ! is_string( $data['file_name'] ) ) {
				return self::invalid( 'item_file_invalid_filename', 400 );
			}
			$normalized['file_name'] = $data['file_name'];
		}
		return $normalized;
	}

	// ------------------------------------------------------------------
	// Read-only previews (no provider-byte acquisition or command writes).
	// ------------------------------------------------------------------

	/**
	 * Preview a validated filename change without renaming provider bytes.
	 *
	 * @param mixed $item_id Raw item selector passed to service authorization.
	 * @param mixed $data Untrusted command payload normalized by the service.
	 * @param mixed $actor_id Raw actor selector passed to service authorization.
	 * @return PreviewRename|WP_Error
	 */
	public function preview_rename( $item_id, $data, $actor_id ) {
		$normalized = self::normalize_rename( $data );
		if ( is_wp_error( $normalized ) ) {
			return $normalized;
		}
		$check = $this->authorize( $item_id, $actor_id );
		if ( is_wp_error( $check ) ) {
			return $check;
		}
		$item    = $check['item'];
		$version = $this->load_version( $normalized['version_id'] );
		if ( is_wp_error( $version ) ) {
			return $version;
		}
		if ( ! $version ) {
			return self::invalid( 'library_version_not_found', 404 );
		}
		if ( (int) ( $version->item_id ?? 0 ) !== (int) $item_id ) {
			return self::invalid( 'library_version_item_mismatch', 409 );
		}
		// An edition that waits to be published is named like any file (ADR-0209).
		if ( ! in_array( strtolower( trim( (string) ( $version->readiness_status ?? 'ready' ) ) ), array( 'ready', Free_Library_Derived_Editions::WAITING ), true ) ) {
			return self::invalid( 'library_version_not_ready', 409 );
		}
		if ( self::version_is_superseded( $version ) ) {
			return self::invalid( 'item_file_version_superseded', 409 );
		}
		$claim = self::assert_no_claim_markers( self::decode_version_meta( $version->source_metadata ?? null ), 'item_file_claimed_version' );
		if ( is_wp_error( $claim ) ) {
			return $claim;
		}
		$safe = self::normalize_filename( $normalized['file_name'], (string) ( $version->file_type ?? '' ), (string) ( $version->original_filename ?? '' ) );
		if ( is_wp_error( $safe ) ) {
			return $safe;
		}
		if ( (int) ( $item->content_revision ?? 1 ) !== $normalized['expected_revision'] ) {
			return self::conflict( (int) ( $item->content_revision ?? 1 ) );
		}
		$capacity = self::assert_receipt_capacity_for_item( $item, $normalized['idempotency_key'] );
		if ( is_wp_error( $capacity ) ) {
			return $capacity;
		}
		return array(
			'preview'          => true,
			'dry_run'          => true,
			'executed'         => false,
			'command'          => 'files/rename',
			'item_id'          => (int) $item_id,
			'version_id'       => $normalized['version_id'],
			'file_name'        => $safe,
			'provider_renamed' => false,
			'content_revision' => (int) ( $item->content_revision ?? 1 ),
		);
	}

	/**
	 * Preview a staged PDF replacement.
	 *
	 * @param mixed $item_id Raw item selector passed to service authorization.
	 * @param mixed $data Untrusted command payload normalized by the service.
	 * @param mixed $actor_id Raw actor selector passed to service authorization.
	 * @return PreviewReplacement|WP_Error
	 */
	public function preview_replace( $item_id, $data, $actor_id ) {
		return $this->preview_replace_format( $item_id, $data, $actor_id, 'pdf' );
	}

	/**
	 * Preview a staged EPUB replacement.
	 *
	 * @param mixed $item_id Raw item selector passed to service authorization.
	 * @param mixed $data Untrusted command payload normalized by the service.
	 * @param mixed $actor_id Raw actor selector passed to service authorization.
	 * @return PreviewReplacement|WP_Error
	 */
	public function preview_replace_epub( $item_id, $data, $actor_id ) {
		return $this->preview_replace_format( $item_id, $data, $actor_id, 'epub' );
	}

	/**
	 * Preview replacement after current authority and row validation.
	 *
	 * @param mixed        $item_id Raw item selector passed to service authorization.
	 * @param mixed        $data Untrusted command payload normalized by the service.
	 * @param mixed        $actor_id Raw actor selector passed to service authorization.
	 * @param 'pdf'|'epub' $format File format selected by the public wrapper.
	 * @return PreviewReplacement|WP_Error
	 */
	private function preview_replace_format( $item_id, $data, $actor_id, $format ) {
		$normalized = 'epub' === $format ? self::normalize_replace_epub( $data ) : self::normalize_replace( $data );
		if ( is_wp_error( $normalized ) ) {
			return $normalized;
		}
		$check = $this->authorize( $item_id, $actor_id );
		if ( is_wp_error( $check ) ) {
			return $check;
		}
		$item = $check['item'];
		$old  = $this->load_version( $normalized['old_version_id'] );
		if ( is_wp_error( $old ) ) {
			return $old;
		}
		if ( ! $old ) {
			return self::invalid( 'library_version_not_found', 404 );
		}
		if ( (int) ( $old->item_id ?? 0 ) !== (int) $item_id ) {
			return self::invalid( 'library_version_item_mismatch', 409 );
		}
		$staged = $this->load_version( $normalized['staged_version_id'] );
		if ( is_wp_error( $staged ) ) {
			return $staged;
		}
		if ( ! $staged ) {
			return self::invalid( 'library_staged_version_not_found', 404 );
		}
		$stage_check = 'epub' === $format
			? $this->validate_epub_staged_row( $staged, $actor_id )
			: $this->validate_staged_row( $staged, $actor_id );
		if ( is_wp_error( $stage_check ) ) {
			return $stage_check;
		}
		$old_check = $this->validate_replaceable_old_row( $old, $format );
		if ( ! is_wp_error( $old_check ) ) {
			$old_check = $this->assert_rights_stated( $item, $old );
		}
		if ( is_wp_error( $old_check ) ) {
			return $old_check;
		}
		$retention_days = array_key_exists( 'retention_days', $normalized ) ? $normalized['retention_days'] : self::DEFAULT_TRASH_RETENTION_DAYS;
		if ( null !== $retention_days ) {
			$reference_guard = $this->assert_versions_deletable( array( (int) $old->id ), array() );
			if ( is_wp_error( $reference_guard ) ) {
				return $reference_guard;
			}
		}
		if ( array_key_exists( 'file_name', $normalized ) ) {
			$safe = self::normalize_filename( $normalized['file_name'], $format, (string) ( $staged->original_filename ?? '' ) );
			if ( is_wp_error( $safe ) ) {
				return $safe;
			}
		}
		if ( (int) ( $item->content_revision ?? 1 ) !== $normalized['expected_revision'] ) {
			return self::conflict( (int) ( $item->content_revision ?? 1 ) );
		}
		$capacity = self::assert_receipt_capacity_for_item( $item, $normalized['idempotency_key'] );
		if ( is_wp_error( $capacity ) ) {
			return $capacity;
		}
		return array(
			'preview'           => true,
			'dry_run'           => true,
			'executed'          => false,
			'command'           => 'files/replace-' . $format,
			'item_id'           => (int) $item_id,
			'old_version_id'    => $normalized['old_version_id'],
			'staged_version_id' => $normalized['staged_version_id'],
			'content_revision'  => (int) ( $item->content_revision ?? 1 ),
			'cover_will_clear'  => 'pdf' === $format ? Free_Library_Item_File_Cover_Recovery::cover_clear_decision( $item, $old ) : false,
			'toc_warning'       => 'The replacement has changed content; its table of contents needs review and is not copied automatically.',
		);
	}

	/**
	 * Preview reversal of the selected PDF replacement.
	 *
	 * @param mixed $item_id Raw item selector passed to service authorization.
	 * @param mixed $data Untrusted command payload normalized by the service.
	 * @param mixed $actor_id Raw actor selector passed to service authorization.
	 * @return PreviewRollback|WP_Error
	 */
	public function preview_rollback( $item_id, $data, $actor_id ) {
		return $this->preview_rollback_format( $item_id, $data, $actor_id, 'pdf' );
	}

	/**
	 * Preview reversal of the selected EPUB replacement.
	 *
	 * @param mixed $item_id Raw item selector passed to service authorization.
	 * @param mixed $data Untrusted command payload normalized by the service.
	 * @param mixed $actor_id Raw actor selector passed to service authorization.
	 * @return PreviewRollback|WP_Error
	 */
	public function preview_rollback_epub( $item_id, $data, $actor_id ) {
		return $this->preview_rollback_format( $item_id, $data, $actor_id, 'epub' );
	}

	/**
	 * Preview rollback after current lineage and reference validation.
	 *
	 * @param mixed        $item_id Raw item selector passed to service authorization.
	 * @param mixed        $data Untrusted command payload normalized by the service.
	 * @param mixed        $actor_id Raw actor selector passed to service authorization.
	 * @param 'pdf'|'epub' $format File format selected by the public wrapper.
	 * @return PreviewRollback|WP_Error
	 */
	private function preview_rollback_format( $item_id, $data, $actor_id, $format ) {
		$normalized = self::normalize_rollback( $data );
		if ( is_wp_error( $normalized ) ) {
			return $normalized;
		}
		$check = $this->authorize( $item_id, $actor_id );
		if ( is_wp_error( $check ) ) {
			return $check;
		}
		$item      = $check['item'];
		$successor = $this->load_version( $normalized['replacement_version_id'] );
		if ( is_wp_error( $successor ) ) {
			return $successor;
		}
		if ( ! $successor ) {
			return self::invalid( 'library_version_not_found', 404 );
		}
		if ( (int) ( $successor->item_id ?? 0 ) !== (int) $item_id ) {
			return self::invalid( 'library_version_item_mismatch', 409 );
		}
		$metadata_check = $this->validate_version_metadata( $successor );
		if ( is_wp_error( $metadata_check ) ) {
			return $metadata_check;
		}
		if ( self::version_is_superseded( $successor ) ) {
			return self::invalid( 'item_file_rollback_superseded', 409 );
		}
		$successor_check = $this->validate_replacement_successor_row( $successor );
		if ( is_wp_error( $successor_check ) ) {
			return $successor_check;
		}
		$predecessor_id = $this->replacement_predecessor_id( $successor, $format );
		if ( $predecessor_id < 1 ) {
			return self::invalid( 'item_file_not_a_replacement', 409 );
		}
		$format_check = $this->validate_replacement_format_pair( $successor, $predecessor_id, $format );
		if ( is_wp_error( $format_check ) ) {
			return $format_check;
		}
		$successor_check = $this->assert_versions_deletable( array( (int) $successor->id ), array() );
		if ( is_wp_error( $successor_check ) ) {
			return $successor_check;
		}
		if ( (int) ( $item->content_revision ?? 1 ) !== $normalized['expected_revision'] ) {
			return self::conflict( (int) ( $item->content_revision ?? 1 ) );
		}
		$capacity = self::assert_receipt_capacity_for_item( $item, $normalized['idempotency_key'] );
		if ( is_wp_error( $capacity ) ) {
			return $capacity;
		}
		$predecessor = $this->load_version( $predecessor_id );
		if ( is_wp_error( $predecessor ) ) {
			return $predecessor;
		}
		if ( ! $predecessor ) {
			return self::invalid( 'library_version_not_found', 404 );
		}
		if ( 'trashed' === strtolower( trim( (string) ( $predecessor->readiness_status ?? '' ) ) ) ) {
			$trash_marker = $this->validated_trash_marker( $predecessor );
			if ( is_wp_error( $trash_marker ) ) {
				return $trash_marker;
			}
		} elseif ( 'ready' !== strtolower( trim( (string) ( $predecessor->readiness_status ?? '' ) ) ) ) {
			return self::invalid( 'library_version_not_ready', 409 );
		} elseif ( array_key_exists( 'file_trash_v1', self::decode_version_meta( $predecessor->source_metadata ?? null ) ) ) {
			return self::invalid( 'item_file_trash_marker_invalid', 409 );
		}
		$rights_check = $this->assert_rights_stated( $item, $predecessor );
		if ( is_wp_error( $rights_check ) ) {
			return $rights_check;
		}
		$prior_cover = 'pdf' === $format ? self::replacement_prior_cover( $predecessor ) : null;
		return array(
			'preview'                => true,
			'dry_run'                => true,
			'executed'               => false,
			'command'                => 'files/rollback-' . $format,
			'item_id'                => (int) $item_id,
			'replacement_version_id' => $normalized['replacement_version_id'],
			'predecessor_version_id' => $predecessor_id,
			'content_revision'       => (int) ( $item->content_revision ?? 1 ),
			'cover_will_restore'     => 'pdf' === $format && null !== $prior_cover && Free_Library_Item_File_Cover_Recovery::cover_restore_decision( $item, $successor ),
		);
	}

	/**
	 * Preview an additional EPUB format without changing the primary source.
	 *
	 * @param mixed $item_id Raw item selector passed to service authorization.
	 * @param mixed $data Untrusted command payload normalized by the service.
	 * @param mixed $actor_id Raw actor selector passed to service authorization.
	 * @return PreviewEpubAttachment|WP_Error
	 */
	public function preview_attach_epub( $item_id, $data, $actor_id ) {
		$normalized = self::normalize_attach_epub( $data );
		if ( is_wp_error( $normalized ) ) {
			return $normalized;
		}
		$check = $this->authorize( $item_id, $actor_id );
		if ( is_wp_error( $check ) ) {
			return $check;
		}
		$item   = $check['item'];
		$staged = $this->load_version( $normalized['staged_version_id'] );
		if ( is_wp_error( $staged ) ) {
			return $staged;
		}
		if ( ! $staged ) {
			return self::invalid( 'library_staged_version_not_found', 404 );
		}
		$stage_check = $this->validate_epub_staged_row( $staged, $actor_id );
		if ( is_wp_error( $stage_check ) ) {
			return $stage_check;
		}
		$wanted_name = array_key_exists( 'file_name', $normalized )
			? $normalized['file_name']
			: self::uploaded_name( $staged );
		$safe        = self::normalize_filename( $wanted_name, 'epub', (string) ( $staged->original_filename ?? '' ) );
		if ( is_wp_error( $safe ) ) {
			return $safe;
		}
		if ( (int) ( $item->content_revision ?? 1 ) !== $normalized['expected_revision'] ) {
			return self::conflict( (int) ( $item->content_revision ?? 1 ) );
		}
		$capacity = self::assert_receipt_capacity_for_item( $item, $normalized['idempotency_key'] );
		if ( is_wp_error( $capacity ) ) {
			return $capacity;
		}
		return array(
			'preview'             => true,
			'dry_run'             => true,
			'executed'            => false,
			'command'             => 'files/attach-epub',
			'item_id'             => (int) $item_id,
			'staged_version_id'   => $normalized['staged_version_id'],
			'file_name'           => $safe,
			'will_become_primary' => false,
			'content_revision'    => (int) ( $item->content_revision ?? 1 ),
			'toc_note'            => 'An EPUB TOC draft persisted at processing time stays bound to the staged version ID and is preserved by the attach; publication remains a separate reviewed action.',
		);
	}

	/**
	 * Preview retention and current reference admission for attached-file trash.
	 *
	 * @param mixed $item_id Raw item selector passed to service authorization.
	 * @param mixed $data Untrusted command payload normalized by the service.
	 * @param mixed $actor_id Raw actor selector passed to service authorization.
	 * @return PreviewTrash|WP_Error
	 */
	public function preview_trash( $item_id, $data, $actor_id ) {
		$normalized = self::normalize_trash( $data );
		if ( is_wp_error( $normalized ) ) {
			return $normalized;
		}
		$check = $this->authorize( $item_id, $actor_id );
		if ( is_wp_error( $check ) ) {
			return $check;
		}
		$item     = $check['item'];
		$revision = (int) ( $item->content_revision ?? 1 );
		if ( $revision !== $normalized['expected_revision'] ) {
			return self::conflict( $revision );
		}
		$version = $this->load_version( $normalized['version_id'] );
		if ( is_wp_error( $version ) ) {
			return $version;
		}
		if ( ! $version ) {
			return self::invalid( 'library_version_not_found', 404 );
		}
		$valid = $this->validate_trashable_row( $item, $version, true );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}
		$purge_after = Free_Library_Item_File_Trash_State::retention_deadline( current_time( 'mysql', true ), $normalized['retention_days'] );
		if ( is_wp_error( $purge_after ) ) {
			return $purge_after;
		}
		$capacity = self::assert_receipt_capacity_for_item( $item, $normalized['idempotency_key'] );
		if ( is_wp_error( $capacity ) ) {
			return $capacity;
		}
		return array(
			'preview'          => true,
			'dry_run'          => true,
			'executed'         => false,
			'command'          => 'files/trash',
			'item_id'          => (int) $item_id,
			'version_id'       => $normalized['version_id'],
			'retention_days'   => $normalized['retention_days'],
			'purge_after'      => $purge_after,
			'content_revision' => $revision,
		);
	}

	/**
	 * Preview restoring the same attached-file identity.
	 *
	 * @param mixed $item_id Raw item selector passed to service authorization.
	 * @param mixed $data Untrusted command payload normalized by the service.
	 * @param mixed $actor_id Raw actor selector passed to service authorization.
	 * @return PreviewRestore|WP_Error
	 */
	public function preview_restore( $item_id, $data, $actor_id ) {
		$normalized = self::normalize_restore( $data );
		if ( is_wp_error( $normalized ) ) {
			return $normalized;
		}
		$check = $this->authorize( $item_id, $actor_id );
		if ( is_wp_error( $check ) ) {
			return $check;
		}
		$item     = $check['item'];
		$revision = (int) ( $item->content_revision ?? 1 );
		if ( $revision !== $normalized['expected_revision'] ) {
			return self::conflict( $revision );
		}
		$version = $this->load_version( $normalized['version_id'] );
		if ( is_wp_error( $version ) ) {
			return $version;
		}
		if ( ! $version || (int) ( $version->item_id ?? 0 ) !== (int) $item_id ) {
			return self::invalid( 'library_version_item_mismatch', 409 );
		}
		$marker = $this->validated_trash_marker( $version );
		if ( is_wp_error( $marker ) ) {
			return $marker;
		}
		if ( self::version_is_superseded( $version ) ) {
			return self::invalid( 'item_file_restore_requires_rollback', 409 );
		}
		$decision = $this->restore_decision( $item, $version, $marker );
		if ( is_wp_error( $decision ) ) {
			return $decision;
		}
		$capacity = self::assert_receipt_capacity_for_item( $item, $normalized['idempotency_key'] );
		if ( is_wp_error( $capacity ) ) {
			return $capacity;
		}
		return array(
			'preview'             => true,
			'dry_run'             => true,
			'executed'            => false,
			'command'             => 'files/restore',
			'item_id'             => (int) $item_id,
			'version_id'          => $normalized['version_id'],
			'will_become_primary' => $decision['primary'],
			'content_revision'    => $revision,
		);
	}

	/**
	 * Preview expired-file purge after reference and annotation admission.
	 *
	 * @param mixed $item_id Raw item selector passed to service authorization.
	 * @param mixed $data Untrusted command payload normalized by the service.
	 * @param mixed $actor_id Raw actor selector passed to service authorization.
	 * @return PreviewPurge|WP_Error
	 */
	public function preview_purge( $item_id, $data, $actor_id ) {
		$normalized = self::normalize_purge( $data );
		if ( is_wp_error( $normalized ) ) {
			return $normalized;
		}
		$check = $this->authorize( $item_id, $actor_id );
		if ( is_wp_error( $check ) ) {
			return $check;
		}
		$item     = $check['item'];
		$revision = (int) ( $item->content_revision ?? 1 );
		if ( $revision !== $normalized['expected_revision'] ) {
			return self::conflict( $revision );
		}
		$version = $this->load_version( $normalized['version_id'] );
		if ( is_wp_error( $version ) ) {
			return $version;
		}
		if ( ! $version || (int) ( $version->item_id ?? 0 ) !== (int) $item_id ) {
			return self::invalid( 'library_version_item_mismatch', 409 );
		}
		$marker = $this->validated_trash_marker( $version );
		if ( is_wp_error( $marker ) ) {
			return $marker;
		}
		if ( ! Free_Library_Item_File_Trash_State::trash_expired( $marker ) ) {
			return self::invalid( 'item_file_retention_not_expired', 409 );
		}
		$annotations = $this->assert_no_annotations( (int) $version->id );
		if ( is_wp_error( $annotations ) ) {
			return $annotations;
		}
		$references = $this->assert_versions_deletable( array( (int) $version->id ), array() );
		if ( is_wp_error( $references ) ) {
			return $references;
		}
		$capacity = self::assert_receipt_capacity_for_item( $item, $normalized['idempotency_key'] );
		if ( is_wp_error( $capacity ) ) {
			return $capacity;
		}
		return array(
			'preview'          => true,
			'dry_run'          => true,
			'executed'         => false,
			'command'          => 'files/purge',
			'item_id'          => (int) $item_id,
			'version_id'       => $normalized['version_id'],
			'purge_after'      => $marker['purge_after'],
			'content_revision' => $revision,
		);
	}

	/**
	 * Preview withdrawing a ready non-primary version from readers.
	 *
	 * @param mixed $item_id Raw item selector passed to service authorization.
	 * @param mixed $data Untrusted command payload normalized by the service.
	 * @param mixed $actor_id Raw actor selector passed to service authorization.
	 * @return PreviewReaderOffer|WP_Error
	 */
	public function preview_withdraw( $item_id, $data, $actor_id ) {
		return $this->preview_reader_offer( 'withdraw', $item_id, $data, $actor_id );
	}

	/**
	 * Preview offering a withdrawn version to readers again.
	 *
	 * @param mixed $item_id Raw item selector passed to service authorization.
	 * @param mixed $data Untrusted command payload normalized by the service.
	 * @param mixed $actor_id Raw actor selector passed to service authorization.
	 * @return PreviewReaderOffer|WP_Error
	 */
	public function preview_reinstate( $item_id, $data, $actor_id ) {
		return $this->preview_reader_offer( 'reinstate', $item_id, $data, $actor_id );
	}

	/**
	 * Shared read-only preview for withdraw and reinstate.
	 *
	 * @param 'withdraw'|'reinstate' $operation Reader-offer operation.
	 * @param mixed                  $item_id Raw item selector passed to service authorization.
	 * @param mixed                  $data Untrusted command payload normalized by the service.
	 * @param mixed                  $actor_id Raw actor selector passed to service authorization.
	 * @return PreviewReaderOffer|WP_Error
	 */
	private function preview_reader_offer( $operation, $item_id, $data, $actor_id ) {
		$normalized = self::normalize_lifecycle( $data, $operation );
		if ( is_wp_error( $normalized ) ) {
			return $normalized;
		}
		$check = $this->authorize( $item_id, $actor_id );
		if ( is_wp_error( $check ) ) {
			return $check;
		}
		$item     = $check['item'];
		$revision = (int) ( $item->content_revision ?? 1 );
		if ( $revision !== $normalized['expected_revision'] ) {
			return self::conflict( $revision );
		}
		$version = $this->load_version( $normalized['version_id'] );
		if ( is_wp_error( $version ) ) {
			return $version;
		}
		if ( ! $version ) {
			return self::invalid( 'library_version_not_found', 404 );
		}
		$valid = 'withdraw' === $operation
			? $this->validate_withdrawable_row( $item, $version )
			: $this->validate_reinstatable_row( $item, $version );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}
		$capacity = self::assert_receipt_capacity_for_item( $item, $normalized['idempotency_key'] );
		if ( is_wp_error( $capacity ) ) {
			return $capacity;
		}
		return array(
			'preview'          => true,
			'dry_run'          => true,
			'executed'         => false,
			'command'          => 'files/' . $operation,
			'item_id'          => (int) $item_id,
			'version_id'       => $normalized['version_id'],
			'withdrawn'        => 'withdraw' === $operation,
			'content_revision' => $revision,
		);
	}

	/**
	 * Return redacted trashed versions in stable ascending ID order.
	 *
	 * @param mixed $item_id Raw item selector passed to service authorization.
	 * @param mixed $actor_id Raw actor selector passed to service authorization.
	 * @param mixed $limit Strictly integer page size, capped at 100.
	 * @param mixed $offset Strictly integer zero-based row offset.
	 * @return TrashListing|WP_Error
	 */
	public function list_trash( $item_id, $actor_id, $limit = 50, $offset = 0 ) {
		if ( ! is_int( $limit ) || $limit < 1 || ! is_int( $offset ) || $offset < 0 ) {
			return self::invalid( 'item_file_invalid_trash_page', 400 );
		}
		$limit = min( 100, $limit );
		$check = $this->authorize( $item_id, $actor_id );
		if ( is_wp_error( $check ) ) {
			return $check;
		}
		global $wpdb;
		$versions_table = Free_Library_Database::instance()->get_table_name( 'item_versions' );
		try {
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table identifier comes from the canonical database map; page values are typed placeholders.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$versions_table} WHERE item_id = %d AND readiness_status = %s ORDER BY id ASC LIMIT %d OFFSET %d",
					(int) $item_id,
					'trashed',
					$limit,
					$offset
				)
			);
			// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		} catch ( Throwable $error ) {
			return self::invalid( 'item_file_database_unavailable', 500 );
		}
		if ( false === $rows || ! empty( $wpdb->last_error ) ) {
			return self::invalid( 'item_file_database_unavailable', 500 );
		}
		$entries = array();
		foreach ( (array) $rows as $version ) {
			$marker = $this->validated_trash_marker( $version );
			if ( is_wp_error( $marker ) ) {
				return $marker;
			}
			$entries[] = array(
				'id'             => (int) $version->id,
				'filename'       => (string) ( $version->original_filename ?? '' ),
				'file_type'      => (string) ( $version->file_type ?? '' ),
				'trashed_at'     => $marker['trashed_at'],
				'purge_after'    => $marker['purge_after'],
				'retention_days' => $marker['retention_days'],
				'expired'        => Free_Library_Item_File_Trash_State::trash_expired( $marker ),
				'superseded'     => self::version_is_superseded( $version ),
			);
		}
		return array(
			'item_id'          => (int) $item_id,
			'content_revision' => (int) ( $check['item']->content_revision ?? 1 ),
			'entries'          => $entries,
			'limit'            => $limit,
			'offset'           => $offset,
		);
	}

	// ------------------------------------------------------------------
	// Mutations.
	// ------------------------------------------------------------------

	/**
	 * Rename a ready version after authorization, replay checks, and locked identity/revision reproof.
	 *
	 * @param mixed $item_id Item ID cast to an integer before authorization.
	 * @param mixed $data Raw request payload passed to the operation normalizer.
	 * @param mixed $actor_id Actor ID cast to an integer before authorization.
	 * @return array<array-key,mixed>|WP_Error Stored or historical replay receipt, or operation error.
	 */
	public function execute_rename( $item_id, $data, $actor_id ) {
		$normalized = self::normalize_rename( $data );
		if ( is_wp_error( $normalized ) ) {
			return $normalized;
		}
		$item_id  = (int) $item_id;
		$actor_id = (int) $actor_id;
		if ( $item_id < 1 ) {
			return self::invalid( 'rest_item_not_found', 404 );
		}

		// Actor-bound receipt check before any revision/stage validation so an
		// identical replay can never conflict with its own prior commit.
		$auth = $this->authorize( $item_id, $actor_id );
		if ( is_wp_error( $auth ) ) {
			return $auth;
		}
		$early = $this->early_replay_check( $auth['item'], 'rename', $item_id, $actor_id, $normalized );
		if ( is_wp_error( $early ) ) {
			return $early;
		}
		if ( is_array( $early ) ) {
			return $early;
		}

		global $wpdb;
		$db             = Free_Library_Database::instance();
		$items_table    = $db->get_table_name( 'items' );
		$versions_table = $db->get_table_name( 'item_versions' );
		$lock           = Free_Library_Item_File_Transaction_Guard::acquire_item_lock( $item_id );
		if ( is_wp_error( $lock ) ) {
			return $lock;
		}
		$begun = Free_Library_Item_File_Transaction_Guard::begin_transaction();
		if ( is_wp_error( $begun ) ) {
			Free_Library_Item_File_Transaction_Guard::release_item_lock( $item_id );
			return $begun;
		}
		$in_transaction = true;
		try {
			$locked_auth = $this->authorize_locked( $item_id, $actor_id );
			if ( is_wp_error( $locked_auth ) ) {
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, $locked_auth );
			}
			$locked_item = $locked_auth['item'];
			// Same-key race recheck under lock before revision validation.
			$locked_extra = Free_Library_Item_File_Receipt_Journal::decode_extra_data( $locked_item->extra_data ?? null );
			if ( is_wp_error( $locked_extra ) ) {
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, $locked_extra );
			}
			$op_hash       = Free_Library_Item_File_Receipt_Journal::operation_hash( 'rename', $item_id, $actor_id, $normalized );
			$locked_replay = Free_Library_Item_File_Receipt_Journal::find_receipt( $locked_extra, $normalized['idempotency_key'], $op_hash );
			if ( is_wp_error( $locked_replay ) ) {
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, $locked_replay );
			}
			if ( is_array( $locked_replay ) ) {
				$result = $this->refresh_replay( $locked_replay, (int) ( $locked_item->content_revision ?? 1 ) );
				Free_Library_Item_File_Transaction_Guard::rollback_transaction();
				$in_transaction = false;
				Free_Library_Item_File_Transaction_Guard::release_item_lock( $item_id );
				return $result;
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table identifiers come from the canonical database map.
			$version = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$versions_table} WHERE id = %d FOR UPDATE", $normalized['version_id'] ) );
			if ( ! empty( $wpdb->last_error ) ) {
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, self::invalid( 'item_file_database_unavailable', 500 ) );
			}
			if ( ! $version ) {
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, self::invalid( 'library_version_not_found', 404 ) );
			}
			if ( (int) ( $version->item_id ?? 0 ) !== $item_id ) {
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, self::invalid( 'library_version_item_mismatch', 409 ) );
			}
			if ( ! in_array( strtolower( trim( (string) ( $version->readiness_status ?? 'ready' ) ) ), array( 'ready', Free_Library_Derived_Editions::WAITING ), true ) ) {
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, self::invalid( 'library_version_not_ready', 409 ) );
			}
			if ( self::version_is_superseded( $version ) ) {
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, self::invalid( 'item_file_version_superseded', 409 ) );
			}
			$claim = self::assert_no_claim_markers( self::decode_version_meta( $version->source_metadata ?? null ), 'item_file_claimed_version' );
			if ( is_wp_error( $claim ) ) {
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, $claim );
			}

			$safe = self::normalize_filename( $normalized['file_name'], (string) ( $version->file_type ?? '' ), (string) ( $version->original_filename ?? '' ) );
			if ( is_wp_error( $safe ) ) {
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, $safe );
			}

			$current_revision = (int) ( $locked_item->content_revision ?? 1 );
			if ( $normalized['expected_revision'] !== $current_revision ) {
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, self::conflict( $current_revision ) );
			}

			$capacity = Free_Library_Item_File_Receipt_Journal::assert_receipt_capacity( $locked_extra, $normalized['idempotency_key'] );
			if ( is_wp_error( $capacity ) ) {
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, $capacity );
			}

			$old_filename = (string) ( $version->original_filename ?? '' );
			if ( hash_equals( $old_filename, $safe ) ) {
				$receipt = array(
					'command'          => 'files/rename',
					'item_id'          => $item_id,
					'version_id'       => $normalized['version_id'],
					'file_name'        => $safe,
					'changed'          => false,
					'content_revision' => $current_revision,
					'provider_renamed' => false,
				);
				$stored  = Free_Library_Item_File_Receipt_Journal::store_receipt( $locked_extra, $normalized['idempotency_key'], $op_hash, $receipt );
				if ( is_wp_error( $stored ) ) {
					return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, $stored );
				}
				$write = Free_Library_Item_File_Receipt_Journal::persist_extra_and_revision( $items_table, $item_id, $current_revision, $stored, $current_revision, array(), $normalized['idempotency_key'], $op_hash );
				if ( is_wp_error( $write ) ) {
					return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, $write );
				}
				$committed = Free_Library_Item_File_Transaction_Guard::commit_transaction();
				if ( is_wp_error( $committed ) ) {
					$in_transaction = false;
					Free_Library_Item_File_Transaction_Guard::release_item_lock( $item_id );
					return $committed;
				}
				$in_transaction = false;
				Free_Library_Item_File_Transaction_Guard::release_item_lock( $item_id );
				$this->bump_caches();
				$receipt['replay'] = false;
				return $receipt;
			}

			// Narrow TOC rebind: only fingerprints that exactly matched the
			// pre-rename identity and whose content hashes verify move to the
			// post-rename fingerprint. Already-stale TOCs stay stale.
			$toc_result = Free_Library_Version_TOC_Rebind::locked( $version, array( 'original_filename' => $safe ) );
			if ( is_wp_error( $toc_result ) ) {
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, $toc_result );
			}

			$updated = $wpdb->update(
				$versions_table,
				array( 'original_filename' => $safe ),
				array( 'id' => $normalized['version_id'] )
			);
			if ( false === $updated || ! empty( $wpdb->last_error ) ) {
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, self::invalid( 'item_file_rename_failed', 500 ) );
			}

			$item_updates = array();
			$new_revision = $current_revision + 1;
			$receipt      = array(
				'command'            => 'files/rename',
				'item_id'            => $item_id,
				'version_id'         => $normalized['version_id'],
				'file_name'          => $safe,
				'previous_file_name' => $old_filename,
				'changed'            => true,
				'content_revision'   => $new_revision,
				'provider_renamed'   => false,
				'toc_rebound'        => $toc_result,
				'expected_revision'  => $new_revision,
				'next_step'          => 'Read the item to confirm the new download filename.',
			);
			$stored       = Free_Library_Item_File_Receipt_Journal::store_receipt( $locked_extra, $normalized['idempotency_key'], $op_hash, $receipt );
			if ( is_wp_error( $stored ) ) {
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, $stored );
			}
			$write = Free_Library_Item_File_Receipt_Journal::persist_extra_and_revision( $items_table, $item_id, $current_revision, $stored, $new_revision, $item_updates, $normalized['idempotency_key'], $op_hash );
			if ( is_wp_error( $write ) ) {
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, $write );
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table identifiers come from the canonical database map.
			$verify = $wpdb->get_row( $wpdb->prepare( "SELECT content_revision FROM {$items_table} WHERE id = %d", $item_id ) );
			if ( ! empty( $wpdb->last_error ) || ! $verify || (int) ( $verify->content_revision ?? 0 ) !== $new_revision ) {
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, self::invalid( 'item_file_commit_unverified', 500 ) );
			}
			$committed = Free_Library_Item_File_Transaction_Guard::commit_transaction();
			if ( is_wp_error( $committed ) ) {
				$in_transaction = false;
				Free_Library_Item_File_Transaction_Guard::release_item_lock( $item_id );
				return $committed;
			}
			$in_transaction = false;
			Free_Library_Item_File_Transaction_Guard::release_item_lock( $item_id );
			$this->bump_caches();
			$receipt['replay'] = false;
			return $receipt;
		} catch ( Throwable $error ) {
			return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, self::invalid( 'item_file_rename_failed', 500 ) );
		}
	}

	/**
	 * Normalize a trash request and dispatch it through the shared lifecycle command.
	 *
	 * @param mixed $item_id Item ID passed to the lifecycle command for integer coercion.
	 * @param mixed $data Raw request payload passed to the trash normalizer.
	 * @param mixed $actor_id Actor ID passed to the lifecycle command for integer coercion.
	 * @return array<array-key,mixed>|WP_Error Stored or replayed lifecycle receipt, or operation error.
	 */
	public function execute_trash( $item_id, $data, $actor_id ) {
		$normalized = self::normalize_trash( $data );
		if ( is_wp_error( $normalized ) ) {
			return $normalized;
		}
		return $this->execute_lifecycle( 'trash', $item_id, $normalized, $actor_id );
	}

	/**
	 * Normalize a restore request and dispatch it through the shared lifecycle command.
	 *
	 * @param mixed $item_id Item ID passed to the lifecycle command for integer coercion.
	 * @param mixed $data Raw request payload passed to the restore normalizer.
	 * @param mixed $actor_id Actor ID passed to the lifecycle command for integer coercion.
	 * @return array<array-key,mixed>|WP_Error Stored or replayed lifecycle receipt, or operation error.
	 */
	public function execute_restore( $item_id, $data, $actor_id ) {
		$normalized = self::normalize_restore( $data );
		if ( is_wp_error( $normalized ) ) {
			return $normalized;
		}
		return $this->execute_lifecycle( 'restore', $item_id, $normalized, $actor_id );
	}

	/**
	 * Normalize a purge request and dispatch it through the shared lifecycle command.
	 *
	 * @param mixed $item_id Item ID passed to the lifecycle command for integer coercion.
	 * @param mixed $data Raw request payload passed to the purge normalizer.
	 * @param mixed $actor_id Actor ID passed to the lifecycle command for integer coercion.
	 * @return array<array-key,mixed>|WP_Error Stored or replayed lifecycle receipt, or operation error.
	 */
	public function execute_purge( $item_id, $data, $actor_id ) {
		$normalized = self::normalize_purge( $data );
		if ( is_wp_error( $normalized ) ) {
			return $normalized;
		}
		return $this->execute_lifecycle( 'purge', $item_id, $normalized, $actor_id );
	}

	/**
	 * Normalize a withdrawal request and dispatch it through the shared lifecycle command.
	 *
	 * @param mixed $item_id Item ID passed to the lifecycle command for integer coercion.
	 * @param mixed $data Raw request payload passed to the withdrawal normalizer.
	 * @param mixed $actor_id Actor ID passed to the lifecycle command for integer coercion.
	 * @return array<array-key,mixed>|WP_Error Stored or replayed lifecycle receipt, or operation error.
	 */
	public function execute_withdraw( $item_id, $data, $actor_id ) {
		$normalized = self::normalize_withdraw( $data );
		if ( is_wp_error( $normalized ) ) {
			return $normalized;
		}
		return $this->execute_lifecycle( 'withdraw', $item_id, $normalized, $actor_id );
	}

	/**
	 * Normalize a reinstatement request and dispatch it through the shared lifecycle command.
	 *
	 * @param mixed $item_id Item ID passed to the lifecycle command for integer coercion.
	 * @param mixed $data Raw request payload passed to the reinstatement normalizer.
	 * @param mixed $actor_id Actor ID passed to the lifecycle command for integer coercion.
	 * @return array<array-key,mixed>|WP_Error Stored or replayed lifecycle receipt, or operation error.
	 */
	public function execute_reinstate( $item_id, $data, $actor_id ) {
		$normalized = self::normalize_reinstate( $data );
		if ( is_wp_error( $normalized ) ) {
			return $normalized;
		}
		return $this->execute_lifecycle( 'reinstate', $item_id, $normalized, $actor_id );
	}

	/**
	 * Execute trash, restore, purge, withdraw or reinstate with locked authorization, revision, row, and receipt reproof.
	 *
	 * @param 'trash'|'restore'|'purge'|'withdraw'|'reinstate' $operation Lifecycle operation selected by its normalizing wrapper.
	 * @param mixed                                            $item_id Item ID cast to an integer before authorization.
	 * @param array<string,mixed>                              $normalized Fields returned by the selected lifecycle normalizer.
	 * @param mixed                                            $actor_id Actor ID cast to an integer before authorization.
	 * @return array<array-key,mixed>|WP_Error Stored operation receipt, historical replay receipt, or operation error.
	 */
	private function execute_lifecycle( $operation, $item_id, $normalized, $actor_id ) {
		$item_id  = (int) $item_id;
		$actor_id = (int) $actor_id;
		if ( $item_id < 1 ) {
			return self::invalid( 'rest_item_not_found', 404 );
		}
		$auth = $this->authorize( $item_id, $actor_id );
		if ( is_wp_error( $auth ) ) {
			return $auth;
		}
		$early = $this->early_replay_check( $auth['item'], $operation, $item_id, $actor_id, $normalized );
		if ( is_wp_error( $early ) ) {
			return $early;
		}
		if ( is_array( $early ) ) {
			return $early;
		}
		$early_revision = (int) ( $auth['item']->content_revision ?? 1 );
		if ( $normalized['expected_revision'] !== $early_revision ) {
			return self::conflict( $early_revision );
		}

		global $wpdb;
		$db             = Free_Library_Database::instance();
		$items_table    = $db->get_table_name( 'items' );
		$versions_table = $db->get_table_name( 'item_versions' );
		$version_id     = (int) $normalized['version_id'];
		$lock           = Free_Library_Item_File_Transaction_Guard::acquire_item_lock( $item_id );
		if ( is_wp_error( $lock ) ) {
			return $lock;
		}
		$begun = Free_Library_Item_File_Transaction_Guard::begin_transaction();
		if ( is_wp_error( $begun ) ) {
			Free_Library_Item_File_Transaction_Guard::release_item_lock( $item_id );
			return $begun;
		}
		$in_transaction = true;
		try {
			$locked_auth = $this->authorize_locked( $item_id, $actor_id );
			if ( is_wp_error( $locked_auth ) ) {
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, $locked_auth );
			}
			$locked_item  = $locked_auth['item'];
			$locked_extra = Free_Library_Item_File_Receipt_Journal::decode_extra_data( $locked_item->extra_data ?? null );
			if ( is_wp_error( $locked_extra ) ) {
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, $locked_extra );
			}
			$op_hash       = Free_Library_Item_File_Receipt_Journal::operation_hash( $operation, $item_id, $actor_id, $normalized );
			$locked_replay = Free_Library_Item_File_Receipt_Journal::find_receipt( $locked_extra, $normalized['idempotency_key'], $op_hash );
			if ( is_wp_error( $locked_replay ) ) {
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, $locked_replay );
			}
			if ( is_array( $locked_replay ) ) {
				$result = $this->refresh_replay( $locked_replay, (int) ( $locked_item->content_revision ?? 1 ) );
				Free_Library_Item_File_Transaction_Guard::rollback_transaction();
				$in_transaction = false;
				Free_Library_Item_File_Transaction_Guard::release_item_lock( $item_id );
				return $result;
			}
			$current_revision = (int) ( $locked_item->content_revision ?? 1 );
			if ( $normalized['expected_revision'] !== $current_revision ) {
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, self::conflict( $current_revision ) );
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table identifiers come from the canonical database map.
			$version = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$versions_table} WHERE id = %d FOR UPDATE", $version_id ) );
			if ( ! empty( $wpdb->last_error ) ) {
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, self::invalid( 'item_file_database_unavailable', 500 ) );
			}
			if ( ! $version ) {
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, self::invalid( 'library_version_not_found', 404 ) );
			}
			if ( (int) ( $version->item_id ?? 0 ) !== $item_id ) {
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, self::invalid( 'library_version_item_mismatch', 409 ) );
			}

			$item_updates    = array();
			$version_updates = array();
			$media           = null;
			$receipt         = array();
			$trash_marker    = null;
			if ( 'trash' === $operation ) {
				$valid = $this->validate_trashable_row( $locked_item, $version, false );
				if ( is_wp_error( $valid ) ) {
					return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, $valid );
				}
				$references = $this->assert_versions_deletable( array( $version_id ), array() );
				if ( is_wp_error( $references ) ) {
					return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, $references );
				}
				$trash_marker = Free_Library_Item_File_Trash_State::make_marker(
					current_time( 'mysql', true ),
					$actor_id,
					$normalized['retention_days'],
					! empty( $version->is_primary )
				);
				if ( is_wp_error( $trash_marker ) ) {
					return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, $trash_marker );
				}
				$metadata                  = self::decode_version_meta( $version->source_metadata ?? null );
				$metadata['file_trash_v1'] = $trash_marker;
				$version_updates           = array(
					'is_primary'       => 0,
					'readiness_status' => 'trashed',
					'source_metadata'  => wp_json_encode( $metadata ),
				);
				$receipt                   = array(
					'command'        => 'files/trash',
					'item_id'        => $item_id,
					'version_id'     => $version_id,
					'changed'        => true,
					'retention_days' => $trash_marker['retention_days'],
					'purge_after'    => $trash_marker['purge_after'],
				);
			} elseif ( 'restore' === $operation ) {
				$trash_marker = $this->validated_trash_marker( $version );
				if ( is_wp_error( $trash_marker ) ) {
					return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, $trash_marker );
				}
				if ( self::version_is_superseded( $version ) ) {
					return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, self::invalid( 'item_file_restore_requires_rollback', 409 ) );
				}
				$decision = $this->restore_decision( $locked_item, $version, $trash_marker );
				if ( is_wp_error( $decision ) ) {
					return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, $decision );
				}
				$metadata = self::decode_version_meta( $version->source_metadata ?? null );
				unset( $metadata['file_trash_v1'] );
				$version_updates = array(
					'readiness_status' => $decision['state'],
					'is_primary'       => $decision['primary'] ? 1 : 0,
					'source_metadata'  => wp_json_encode( $metadata ),
				);
				$receipt         = array(
					'command'             => 'files/restore',
					'item_id'             => $item_id,
					'version_id'          => $version_id,
					'changed'             => true,
					'restored_as_primary' => $decision['primary'],
				);
			} elseif ( 'withdraw' === $operation ) {
				$valid = $this->validate_withdrawable_row( $locked_item, $version );
				if ( is_wp_error( $valid ) ) {
					return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, $valid );
				}
				$marker   = Free_Library_Version_Withdrawal::make_marker( current_time( 'mysql', true ), $actor_id );
				$metadata = self::decode_version_meta( $version->source_metadata ?? null );

				$metadata[ Free_Library_Version_Withdrawal::MARKER_KEY ] = $marker;

				$version_updates = array( 'source_metadata' => wp_json_encode( $metadata ) );
				$receipt         = array(
					'command'      => 'files/withdraw',
					'item_id'      => $item_id,
					'version_id'   => $version_id,
					'changed'      => true,
					'withdrawn'    => true,
					'withdrawn_at' => $marker['withdrawn_at'],
				);
			} elseif ( 'reinstate' === $operation ) {
				$valid = $this->validate_reinstatable_row( $locked_item, $version );
				if ( is_wp_error( $valid ) ) {
					return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, $valid );
				}
				$metadata = self::decode_version_meta( $version->source_metadata ?? null );
				unset( $metadata[ Free_Library_Version_Withdrawal::MARKER_KEY ] );
				$version_updates = array( 'source_metadata' => wp_json_encode( $metadata ) );
				$receipt         = array(
					'command'    => 'files/reinstate',
					'item_id'    => $item_id,
					'version_id' => $version_id,
					'changed'    => true,
					'withdrawn'  => false,
				);
			} else {
				$trash_marker = $this->validated_trash_marker( $version );
				if ( is_wp_error( $trash_marker ) ) {
					return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, $trash_marker );
				}
				if ( ! Free_Library_Item_File_Trash_State::trash_expired( $trash_marker ) ) {
					return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, self::invalid( 'item_file_retention_not_expired', 409 ) );
				}
				$annotations = $this->assert_no_annotations( $version_id, true );
				if ( is_wp_error( $annotations ) ) {
					return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, $annotations );
				}
				$media = $this->media_service();
				if ( is_wp_error( $media ) ) {
					return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, $media );
				}
				$references = $this->assert_versions_deletable( array( $version_id ), array() );
				if ( is_wp_error( $references ) ) {
					return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, $references );
				}
				$staged = $media->delete_versions( array( $version_id ), $item_id, true );
				if ( is_wp_error( $staged ) ) {
					return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, $staged );
				}
				if ( ! is_array( $staged ) || ! in_array( $version_id, array_map( 'intval', $staged ), true ) ) {
					return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, self::invalid( 'item_file_purge_stage_failed', 500 ) );
				}
				$receipt = array(
					'command'         => 'files/purge',
					'item_id'         => $item_id,
					'version_id'      => $version_id,
					'changed'         => true,
					'pending_cleanup' => true,
				);
			}

			$capacity = Free_Library_Item_File_Receipt_Journal::assert_receipt_capacity( $locked_extra, $normalized['idempotency_key'] );
			if ( is_wp_error( $capacity ) ) {
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, $capacity );
			}
			if ( $version_updates ) {
				$updated = $wpdb->update( $versions_table, $version_updates, array( 'id' => $version_id ) );
				if ( false === $updated || ! empty( $wpdb->last_error ) ) {
					return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, self::invalid( 'item_file_' . $operation . '_failed', 500 ) );
				}
			}
			$new_revision                 = $current_revision + 1;
			$receipt['content_revision']  = $new_revision;
			$receipt['expected_revision'] = $new_revision;
			$stored                       = Free_Library_Item_File_Receipt_Journal::store_receipt( $locked_extra, $normalized['idempotency_key'], $op_hash, $receipt );
			if ( is_wp_error( $stored ) ) {
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, $stored );
			}
			$write = Free_Library_Item_File_Receipt_Journal::persist_extra_and_revision( $items_table, $item_id, $current_revision, $stored, $new_revision, $item_updates, $normalized['idempotency_key'], $op_hash );
			if ( is_wp_error( $write ) ) {
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, $write );
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table identifiers come from the canonical database map.
			$verify = $wpdb->get_row( $wpdb->prepare( "SELECT content_revision FROM {$items_table} WHERE id = %d", $item_id ) );
			if ( ! empty( $wpdb->last_error ) || ! $verify || (int) ( $verify->content_revision ?? 0 ) !== $new_revision ) {
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, self::invalid( 'item_file_commit_unverified', 500 ) );
			}
			$committed = Free_Library_Item_File_Transaction_Guard::commit_transaction();
			if ( is_wp_error( $committed ) ) {
				$in_transaction = false;
				Free_Library_Item_File_Transaction_Guard::release_item_lock( $item_id );
				return $committed;
			}
			$in_transaction = false;
			Free_Library_Item_File_Transaction_Guard::release_item_lock( $item_id );
			$this->bump_caches();
			if ( 'purge' === $operation ) {
				try {
					$cleanup = $media->finalize_pending_deletions( array( $version_id ) );
				} catch ( Throwable $error ) {
					$cleanup = null;
				}
				$receipt['pending_cleanup'] = true !== $cleanup;
				if ( is_wp_error( $cleanup ) ) {
					$receipt['cleanup_code'] = $cleanup->get_error_code();
				} elseif ( true !== $cleanup ) {
					$receipt['cleanup_code'] = 'item_file_cleanup_unconfirmed';
				}
			}
			$receipt['replay'] = false;
			return $receipt;
		} catch ( Throwable $error ) {
			return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, self::invalid( 'item_file_' . $operation . '_failed', 500 ) );
		}
	}

	/**
	 * Execute the PDF replacement through the shared format-specific implementation.
	 *
	 * @param mixed $item_id Item ID passed to the implementation for integer coercion.
	 * @param mixed $data Raw request payload passed to the replacement normalizer.
	 * @param mixed $actor_id Actor ID passed to the implementation for coercion and authorization.
	 * @return array<array-key,mixed>|WP_Error Stored or replayed replacement receipt, or operation error.
	 */
	public function execute_replace( $item_id, $data, $actor_id ) {
		return $this->execute_replace_format( $item_id, $data, $actor_id, 'pdf' );
	}

	/**
	 * Execute the EPUB replacement through the shared format-specific implementation.
	 *
	 * @param mixed $item_id Item ID passed to the implementation for integer coercion.
	 * @param mixed $data Raw request payload passed to the replacement normalizer.
	 * @param mixed $actor_id Actor ID passed to the implementation for coercion and authorization.
	 * @return array<array-key,mixed>|WP_Error Stored or replayed replacement receipt, or operation error.
	 */
	public function execute_replace_epub( $item_id, $data, $actor_id ) {
		return $this->execute_replace_format( $item_id, $data, $actor_id, 'epub' );
	}

	/**
	 * Materialize and replace one format, then reprove the staged row and revision under lock.
	 *
	 * @param mixed        $item_id Item ID cast to an integer before authorization.
	 * @param mixed        $data Raw request payload passed to the format-specific normalizer.
	 * @param mixed        $actor_id Actor ID cast to an integer before authorization.
	 * @param 'pdf'|'epub' $format Format selected by one of the public wrappers.
	 * @return array<array-key,mixed>|WP_Error Stored or historical replay replacement receipt, or operation error.
	 */
	private function execute_replace_format( $item_id, $data, $actor_id, $format ) {
		$normalized = 'epub' === $format ? self::normalize_replace_epub( $data ) : self::normalize_replace( $data );
		if ( is_wp_error( $normalized ) ) {
			return $normalized;
		}
		$item_id  = (int) $item_id;
		$actor_id = (int) $actor_id;
		if ( $item_id < 1 ) {
			return self::invalid( 'rest_item_not_found', 404 );
		}

		// Authorize, then check the actor-bound receipt before any stage,
		// revision, or provider work so an identical replay returns early.
		$auth = $this->authorize( $item_id, $actor_id );
		if ( is_wp_error( $auth ) ) {
			return $auth;
		}
		$command = 'replace-' . $format;
		$early   = $this->early_replay_check( $auth['item'], $command, $item_id, $actor_id, $normalized );
		if ( is_wp_error( $early ) ) {
			return $early;
		}
		if ( is_array( $early ) ) {
			return $early;
		}
		// Fail stale requests before any bounded provider download.
		$early_revision = (int) ( $auth['item']->content_revision ?? 1 );
		if ( $normalized['expected_revision'] !== $early_revision ) {
			return self::conflict( $early_revision );
		}

		$old = $this->load_version( $normalized['old_version_id'] );
		if ( is_wp_error( $old ) ) {
			return $old;
		}
		if ( ! $old ) {
			return self::invalid( 'library_version_not_found', 404 );
		}
		if ( (int) ( $old->item_id ?? 0 ) !== $item_id ) {
			return self::invalid( 'library_version_item_mismatch', 409 );
		}
		$old_check = $this->validate_replaceable_old_row( $old, $format );
		if ( ! is_wp_error( $old_check ) ) {
			$old_check = $this->assert_rights_stated( $auth['item'], $old );
		}
		if ( is_wp_error( $old_check ) ) {
			return $old_check;
		}
		$retention_days = array_key_exists( 'retention_days', $normalized ) ? $normalized['retention_days'] : self::DEFAULT_TRASH_RETENTION_DAYS;
		if ( null !== $retention_days ) {
				$reference_guard = $this->assert_versions_deletable( array( (int) $old->id ), array() );
			if ( is_wp_error( $reference_guard ) ) {
				return $reference_guard;
			}
		}
		$staged = $this->load_version( $normalized['staged_version_id'] );
		if ( is_wp_error( $staged ) ) {
			return $staged;
		}
		if ( ! $staged ) {
			return self::invalid( 'library_staged_version_not_found', 404 );
		}
		$stage_check = 'epub' === $format
			? $this->validate_epub_staged_row( $staged, $actor_id )
			: $this->validate_staged_row( $staged, $actor_id );
		if ( is_wp_error( $stage_check ) ) {
			return $stage_check;
		}
		$wanted_name = array_key_exists( 'file_name', $normalized )
			? $normalized['file_name']
			: self::uploaded_name( $staged );
		$safe_name   = self::normalize_filename( $wanted_name, $format, (string) ( $staged->original_filename ?? '' ) );
		if ( is_wp_error( $safe_name ) ) {
			return $safe_name;
		}

		// Provider I/O before the DB transaction: bounded materialization with
		// fail-closed ID/MIME/size parity, decryption, format validation, and
		// plaintext SHA-256.
		$materialized = 'epub' === $format
			? $this->materializer->materialize_epub( $staged )
			: $this->materializer->materialize_pdf( $staged );
		if ( is_wp_error( $materialized ) ) {
			return $materialized;
		}
		if ( ! hash_equals( $normalized['expected_sha256'], $materialized['sha256'] ) ) {
			$this->cleanup_temp( $materialized );
			return self::invalid( 'item_file_hash_mismatch', 409, array( 'expected_sha256' => $normalized['expected_sha256'] ) );
		}

		global $wpdb;
		$db             = Free_Library_Database::instance();
		$items_table    = $db->get_table_name( 'items' );
		$versions_table = $db->get_table_name( 'item_versions' );
		$lock           = Free_Library_Item_File_Transaction_Guard::acquire_item_lock( $item_id );
		if ( is_wp_error( $lock ) ) {
			$this->cleanup_temp( $materialized );
			return $lock;
		}
		$begun = Free_Library_Item_File_Transaction_Guard::begin_transaction();
		if ( is_wp_error( $begun ) ) {
			Free_Library_Item_File_Transaction_Guard::release_item_lock( $item_id );
			$this->cleanup_temp( $materialized );
			return $begun;
		}
		$in_transaction = true;
		try {
			$locked_auth = $this->authorize_locked( $item_id, $actor_id );
			if ( is_wp_error( $locked_auth ) ) {
				$this->cleanup_temp( $materialized );
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, $locked_auth );
			}
			$locked_item = $locked_auth['item'];
			// Same-key race recheck under lock before revision validation.
			$locked_extra = Free_Library_Item_File_Receipt_Journal::decode_extra_data( $locked_item->extra_data ?? null );
			if ( is_wp_error( $locked_extra ) ) {
				$this->cleanup_temp( $materialized );
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, $locked_extra );
			}
			$op_hash       = Free_Library_Item_File_Receipt_Journal::operation_hash( $command, $item_id, $actor_id, $normalized );
			$locked_replay = Free_Library_Item_File_Receipt_Journal::find_receipt( $locked_extra, $normalized['idempotency_key'], $op_hash );
			if ( is_wp_error( $locked_replay ) ) {
				$this->cleanup_temp( $materialized );
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, $locked_replay );
			}
			if ( is_array( $locked_replay ) ) {
				$this->cleanup_temp( $materialized );
				$result = $this->refresh_replay( $locked_replay, (int) ( $locked_item->content_revision ?? 1 ) );
				Free_Library_Item_File_Transaction_Guard::rollback_transaction();
				$in_transaction = false;
				Free_Library_Item_File_Transaction_Guard::release_item_lock( $item_id );
				return $result;
			}
			$current_revision = (int) ( $locked_item->content_revision ?? 1 );
			if ( $normalized['expected_revision'] !== $current_revision ) {
				$this->cleanup_temp( $materialized );
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, self::conflict( $current_revision ) );
			}

			// Exact recheck under lock: identity, readiness, actor, item link.
			$locked_old = $this->locked_version_or_error( $versions_table, (int) $normalized['old_version_id'] );
			if ( is_wp_error( $locked_old ) ) {
				$this->cleanup_temp( $materialized );
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, $locked_old );
			}
			$locked_staged = $this->locked_version_or_error( $versions_table, (int) $normalized['staged_version_id'] );
			if ( is_wp_error( $locked_staged ) ) {
				$this->cleanup_temp( $materialized );
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, $locked_staged );
			}
			if ( ! $locked_old || ! $locked_staged ) {
				$this->cleanup_temp( $materialized );
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, self::invalid( 'library_version_not_found', 404 ) );
			}
			if ( (int) ( $locked_old->item_id ?? 0 ) !== $item_id ) {
				$this->cleanup_temp( $materialized );
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, self::invalid( 'library_version_item_mismatch', 409 ) );
			}
			$locked_old_check = $this->validate_replaceable_old_row( $locked_old, $format );
			if ( ! is_wp_error( $locked_old_check ) ) {
				$locked_old_check = $this->assert_rights_stated( $locked_item, $locked_old );
			}
			if ( is_wp_error( $locked_old_check ) ) {
				$this->cleanup_temp( $materialized );
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, $locked_old_check );
			}
			if ( self::version_is_superseded( $locked_old ) ) {
				$this->cleanup_temp( $materialized );
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, self::invalid( 'item_file_version_superseded', 409 ) );
			}
			$locked_stage_check = 'epub' === $format
				? $this->validate_epub_staged_row( $locked_staged, $actor_id )
				: $this->validate_staged_row( $locked_staged, $actor_id );
			if ( is_wp_error( $locked_stage_check ) ) {
				$this->cleanup_temp( $materialized );
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, $locked_stage_check );
			}
			// Staged identity must be unchanged since the pre-transaction byte
			// proof (source locator + provider hash + encryption flag).
			if (
				(string) ( $locked_staged->source_type ?? '' ) !== (string) ( $staged->source_type ?? '' )
				|| (string) ( $locked_staged->source_value ?? '' ) !== (string) ( $staged->source_value ?? '' )
				|| (string) ( $locked_staged->source_hash ?? '' ) !== (string) ( $staged->source_hash ?? '' )
				|| (int) ( $locked_staged->is_encrypted ?? 0 ) !== (int) ( $staged->is_encrypted ?? 0 )
			) {
				$this->cleanup_temp( $materialized );
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, self::invalid( 'item_file_staged_changed', 409 ) );
			}

			$capacity = Free_Library_Item_File_Receipt_Journal::assert_receipt_capacity( $locked_extra, $normalized['idempotency_key'] );
			if ( is_wp_error( $capacity ) ) {
				$this->cleanup_temp( $materialized );
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, $capacity );
			}
			if ( null !== $retention_days ) {
				$reference_guard = $this->assert_versions_deletable( array( (int) $locked_old->id ), array() );
				if ( is_wp_error( $reference_guard ) ) {
					$this->cleanup_temp( $materialized );
					return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, $reference_guard );
				}
			}

			$now         = current_time( 'mysql', true );
			$old_meta    = self::decode_version_meta( $locked_old->source_metadata ?? null );
			$staged_meta = self::decode_version_meta( $locked_staged->source_metadata ?? null );
			// Prior cover stash (scoped): retain the exact cover tuple as
			// recovery information on the old marker, then clear the item
			// columns and provenance so the existing cover step can run for
			// the successor. Clearing happens only when the old version is
			// the canonical source or owns the cover provenance; an
			// unrelated cover is preserved untouched.
			$prior_cover            = 'pdf' === $format ? Free_Library_Item_File_Cover_Recovery::cover_tuple( $locked_item ) : null;
			$cover_cleared          = 'pdf' === $format && Free_Library_Item_File_Cover_Recovery::cover_clear_decision( $locked_item, $locked_old );
			$replacement_key        = $this->replacement_metadata_key( $format );
			$history_key            = $format . '_replacement_history';
			$replacement_marker_new = array(
				'schema_version'    => self::REPLACEMENT_SCHEMA_VERSION,
				'replaces'          => $normalized['old_version_id'],
				'verified_sha256'   => $materialized['sha256'],
				'verified_bytes'    => $materialized['bytes'],
				'replaced_at'       => $now,
				'replaced_by_actor' => $actor_id,
				'idempotency_key'   => $normalized['idempotency_key'],
			);
			$replacement_marker_old = array(
				'schema_version'    => self::REPLACEMENT_SCHEMA_VERSION,
				'replaced_by'       => $normalized['staged_version_id'],
				'successor_sha256'  => $materialized['sha256'],
				'replaced_at'       => $now,
				'replaced_by_actor' => $actor_id,
				'idempotency_key'   => $normalized['idempotency_key'],
			);
			if ( $cover_cleared ) {
				$replacement_marker_old['prior_cover'] = $prior_cover;
			}
			$new_meta                                  = $staged_meta;
			$new_meta[ $replacement_key ]              = $replacement_marker_new;
			$new_meta[ $format . '_verified_receipt' ] = array(
				'sha256'      => $materialized['sha256'],
				'bytes'       => $materialized['bytes'],
				'verified_at' => $now,
			);
			// Chain merge: an old version that is itself a replacement
			// successor (A->B->C) keeps its inbound predecessor proof. The
			// prior inbound marker moves to bounded history; outbound
			// successor fields merge over it while inbound keys (replaces,
			// verified plaintext receipt) are preserved.
			$old_meta_updated = $old_meta;
			$prev_marker      = isset( $old_meta[ $replacement_key ] ) && is_array( $old_meta[ $replacement_key ] ) ? $old_meta[ $replacement_key ] : array();
			if ( isset( $prev_marker['replaces'] ) ) {
				$chain_history                    = isset( $old_meta_updated[ $history_key ] ) && is_array( $old_meta_updated[ $history_key ] ) ? $old_meta_updated[ $history_key ] : array();
				$chain_history[]                  = array(
					'event'           => 'superseded',
					'at'              => $now,
					'actor'           => $actor_id,
					'successor'       => $normalized['staged_version_id'],
					'idempotency_key' => $normalized['idempotency_key'],
					'prior_marker'    => $prev_marker,
				);
				$old_meta_updated[ $history_key ] = array_slice( $chain_history, -10 );
			}
			$old_meta_updated[ $replacement_key ] = array_merge( $prev_marker, $replacement_marker_old );
			if ( ! $cover_cleared ) {
				unset( $old_meta_updated[ $replacement_key ]['prior_cover'] );
			}

			$old_is_primary = ! empty( $locked_old->is_primary );
			if ( null !== $retention_days ) {
				$trash_marker = Free_Library_Item_File_Trash_State::make_marker( $now, $actor_id, $retention_days, $old_is_primary );
				if ( is_wp_error( $trash_marker ) ) {
					$this->cleanup_temp( $materialized );
					return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, $trash_marker );
				}
				$old_meta_updated['file_trash_v1'] = $trash_marker;
			}
			$old_updates = array(
				'is_primary'      => 0,
				'source_metadata' => wp_json_encode( $old_meta_updated ),
			);
			if ( null !== $retention_days ) {
				$old_updates['readiness_status'] = 'trashed';
			}
			// The attached successor inherits exactly the old primary flag.
			// A staged is_primary flag is never trusted: honoring it could
			// create dual primaries on a non-primary replacement.
			$attach = $wpdb->update(
				$versions_table,
				array(
					'item_id'           => $item_id,
					'source_version_id' => $normalized['old_version_id'],
					'is_primary'        => $old_is_primary ? 1 : 0,
					'version_role'      => $locked_old->version_role ?? $locked_staged->version_role,
					'variant_label'     => $locked_old->variant_label ?? $locked_staged->variant_label ?? '',
					'language_code'     => $locked_old->language_code ?? $locked_staged->language_code,
					'timeline_group'    => $locked_old->timeline_group ?? $locked_staged->timeline_group,
					'original_filename' => $safe_name,
					'source_metadata'   => wp_json_encode( $new_meta ),
				),
				array( 'id' => $normalized['staged_version_id'] )
			);
			if ( false === $attach || ! empty( $wpdb->last_error ) ) {
				$this->cleanup_temp( $materialized );
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, self::invalid( 'item_file_replace_failed', 500 ) );
			}
			// A contents list that was read from the upload goes on with it under its own name.
			$toc_result = Free_Library_Version_TOC_Rebind::locked( $locked_staged, array( 'original_filename' => $safe_name ) );
			if ( is_wp_error( $toc_result ) ) {
				$this->cleanup_temp( $materialized );
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, $toc_result );
			}
			$mark_old = $wpdb->update(
				$versions_table,
				$old_updates,
				array( 'id' => $normalized['old_version_id'] )
			);
			if ( false === $mark_old || ! empty( $wpdb->last_error ) ) {
				$this->cleanup_temp( $materialized );
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, self::invalid( 'item_file_replace_failed', 500 ) );
			}
			// A corrected e-book made by machine is still one, so the record goes with it.
			if ( 'epub' === $format && ! Free_Library_Derived_Editions::inherit( $locked_old, $normalized['staged_version_id'], $materialized['sha256'], (int) $materialized['bytes'] ) ) {
				$this->cleanup_temp( $materialized );
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, self::invalid( 'item_file_replace_failed', 500 ) );
			}

			$item_updates = array();
			if ( $cover_cleared ) {
				$item_updates['thumbnail_path'] = '';
				if ( property_exists( $locked_item, 'thumbnail_id' ) ) {
					$item_updates['thumbnail_id'] = 0;
				}
				if ( property_exists( $locked_item, 'thumbnail_gdrive_id' ) ) {
					$item_updates['thumbnail_gdrive_id'] = '';
				}
				$item_updates['og_image_path'] = '';
				if ( property_exists( $locked_item, 'og_thumbnail_id' ) ) {
					$item_updates['og_thumbnail_id'] = 0;
				}
				unset( $locked_extra[ self::COVER_PROVENANCE_KEY ] );
			}

			$new_revision = $current_revision + 1;
			$receipt      = array(
				'command'               => 'files/replace-' . $format,
				'item_id'               => $item_id,
				'old_version_id'        => $normalized['old_version_id'],
				'new_version_id'        => $normalized['staged_version_id'],
				'verified_sha256'       => $materialized['sha256'],
				'verified_bytes'        => $materialized['bytes'],
				'changed'               => true,
				'content_revision'      => $new_revision,
				'old_provider_ref'      => $this->provider_ref( $locked_old ),
				'new_provider_ref'      => $this->provider_ref( $locked_staged ),
				'cover_cleared'         => $cover_cleared,
				'cover_preserve_reason' => $cover_cleared ? '' : 'unrelated_cover_preserved',
				'toc_warning'           => 'The replacement has changed content; its table of contents needs review and is not copied automatically.',
				'expected_revision'     => $new_revision,
				'next_step'             => 'pdf' === $format
					? ( $cover_cleared
						? 'Generate a new first-page cover for the replacement version via uploads/item-pdf-cover, then read the item to confirm.'
						: 'Optionally generate a first-page cover for the replacement version, then read the item to confirm.' )
					: 'Read the item to confirm the replacement version.',
			);
			if ( 'pdf' === $format ) {
				$receipt['cover_cleared']         = $cover_cleared;
				$receipt['cover_preserve_reason'] = $cover_cleared ? '' : 'unrelated_cover_preserved';
			}
			$stored = Free_Library_Item_File_Receipt_Journal::store_receipt( $locked_extra, $normalized['idempotency_key'], $op_hash, $receipt );
			if ( is_wp_error( $stored ) ) {
				$this->cleanup_temp( $materialized );
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, $stored );
			}
			$write = Free_Library_Item_File_Receipt_Journal::persist_extra_and_revision( $items_table, $item_id, $current_revision, $stored, $new_revision, $item_updates, $normalized['idempotency_key'], $op_hash );
			if ( is_wp_error( $write ) ) {
				$this->cleanup_temp( $materialized );
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, $write );
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table identifiers come from the canonical database map.
			$verify = $wpdb->get_row( $wpdb->prepare( "SELECT content_revision FROM {$items_table} WHERE id = %d", $item_id ) );
			if ( ! empty( $wpdb->last_error ) || ! $verify || (int) ( $verify->content_revision ?? 0 ) !== $new_revision ) {
				$this->cleanup_temp( $materialized );
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, self::invalid( 'item_file_commit_unverified', 500 ) );
			}
			$committed = Free_Library_Item_File_Transaction_Guard::commit_transaction();
			$this->cleanup_temp( $materialized );
			if ( is_wp_error( $committed ) ) {
				$in_transaction = false;
				Free_Library_Item_File_Transaction_Guard::release_item_lock( $item_id );
				return $committed;
			}
			$in_transaction = false;
			Free_Library_Item_File_Transaction_Guard::release_item_lock( $item_id );
			$this->bump_caches();
			$receipt['replay'] = false;
			return $receipt;
		} catch ( Throwable $error ) {
			$this->cleanup_temp( $materialized );
			return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, self::invalid( 'item_file_replace_failed', 500 ) );
		}
	}

	/**
	 * Execute the PDF rollback through the shared format-specific implementation.
	 *
	 * @param mixed $item_id Item ID passed to the implementation for integer coercion.
	 * @param mixed $data Raw request payload passed to the rollback normalizer.
	 * @param mixed $actor_id Actor ID passed to the implementation for coercion and authorization.
	 * @return array<array-key,mixed>|WP_Error Stored or replayed rollback receipt, or operation error.
	 */
	public function execute_rollback( $item_id, $data, $actor_id ) {
		return $this->execute_rollback_format( $item_id, $data, $actor_id, 'pdf' );
	}

	/**
	 * Execute the EPUB rollback through the shared format-specific implementation.
	 *
	 * @param mixed $item_id Item ID passed to the implementation for integer coercion.
	 * @param mixed $data Raw request payload passed to the rollback normalizer.
	 * @param mixed $actor_id Actor ID passed to the implementation for coercion and authorization.
	 * @return array<array-key,mixed>|WP_Error Stored or replayed rollback receipt, or operation error.
	 */
	public function execute_rollback_epub( $item_id, $data, $actor_id ) {
		return $this->execute_rollback_format( $item_id, $data, $actor_id, 'epub' );
	}

	/**
	 * Roll back a replacement after checking lineage, format, references, and locked state.
	 *
	 * @param mixed        $item_id Item ID cast to an integer before authorization.
	 * @param mixed        $data Raw request payload passed to the rollback normalizer.
	 * @param mixed        $actor_id Actor ID cast to an integer before authorization.
	 * @param 'pdf'|'epub' $format Format selected by one of the public wrappers.
	 * @return array<array-key,mixed>|WP_Error Stored or historical replay rollback receipt, or operation error.
	 */
	private function execute_rollback_format( $item_id, $data, $actor_id, $format ) {
		$normalized = self::normalize_rollback( $data );
		if ( is_wp_error( $normalized ) ) {
			return $normalized;
		}
		$item_id  = (int) $item_id;
		$actor_id = (int) $actor_id;
		if ( $item_id < 1 ) {
			return self::invalid( 'rest_item_not_found', 404 );
		}

		$auth = $this->authorize( $item_id, $actor_id );
		if ( is_wp_error( $auth ) ) {
			return $auth;
		}
		$command = 'rollback-' . $format;
		$early   = $this->early_replay_check( $auth['item'], $command, $item_id, $actor_id, $normalized );
		if ( is_wp_error( $early ) ) {
			return $early;
		}
		if ( is_array( $early ) ) {
			return $early;
		}

		$successor = $this->load_version( $normalized['replacement_version_id'] );
		if ( is_wp_error( $successor ) ) {
			return $successor;
		}
		if ( ! $successor ) {
			return self::invalid( 'library_version_not_found', 404 );
		}
		if ( (int) ( $successor->item_id ?? 0 ) !== $item_id ) {
			return self::invalid( 'library_version_item_mismatch', 409 );
		}
		$metadata_check = $this->validate_version_metadata( $successor );
		if ( is_wp_error( $metadata_check ) ) {
			return $metadata_check;
		}
		if ( self::version_is_superseded( $successor ) ) {
			return self::invalid( 'item_file_rollback_superseded', 409 );
		}
		$successor_check = $this->validate_replacement_successor_row( $successor );
		if ( is_wp_error( $successor_check ) ) {
			return $successor_check;
		}
		$predecessor_id = $this->replacement_predecessor_id( $successor, $format );
		if ( $predecessor_id < 1 ) {
			return self::invalid( 'item_file_not_a_replacement', 409 );
		}
		$pair_check = $this->validate_replacement_format_pair( $successor, $predecessor_id, $format );
		if ( is_wp_error( $pair_check ) ) {
			return $pair_check;
		}
		$reference_guard = $this->assert_versions_deletable( array( (int) $successor->id ), array() );
		if ( is_wp_error( $reference_guard ) ) {
			return $reference_guard;
		}

		global $wpdb;
		$db             = Free_Library_Database::instance();
		$items_table    = $db->get_table_name( 'items' );
		$versions_table = $db->get_table_name( 'item_versions' );
		$lock           = Free_Library_Item_File_Transaction_Guard::acquire_item_lock( $item_id );
		if ( is_wp_error( $lock ) ) {
			return $lock;
		}
		$begun = Free_Library_Item_File_Transaction_Guard::begin_transaction();
		if ( is_wp_error( $begun ) ) {
			Free_Library_Item_File_Transaction_Guard::release_item_lock( $item_id );
			return $begun;
		}
		$in_transaction = true;
		try {
			$locked_auth = $this->authorize_locked( $item_id, $actor_id );
			if ( is_wp_error( $locked_auth ) ) {
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, $locked_auth );
			}
			$locked_item = $locked_auth['item'];
			// Same-key race recheck under lock before revision validation.
			$locked_extra = Free_Library_Item_File_Receipt_Journal::decode_extra_data( $locked_item->extra_data ?? null );
			if ( is_wp_error( $locked_extra ) ) {
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, $locked_extra );
			}
			$op_hash       = Free_Library_Item_File_Receipt_Journal::operation_hash( $command, $item_id, $actor_id, $normalized );
			$locked_replay = Free_Library_Item_File_Receipt_Journal::find_receipt( $locked_extra, $normalized['idempotency_key'], $op_hash );
			if ( is_wp_error( $locked_replay ) ) {
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, $locked_replay );
			}
			if ( is_array( $locked_replay ) ) {
				$result = $this->refresh_replay( $locked_replay, (int) ( $locked_item->content_revision ?? 1 ) );
				Free_Library_Item_File_Transaction_Guard::rollback_transaction();
				$in_transaction = false;
				Free_Library_Item_File_Transaction_Guard::release_item_lock( $item_id );
				return $result;
			}
			$current_revision = (int) ( $locked_item->content_revision ?? 1 );
			if ( $normalized['expected_revision'] !== $current_revision ) {
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, self::conflict( $current_revision ) );
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table identifiers come from the canonical database map.
			$locked_new = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$versions_table} WHERE id = %d FOR UPDATE", $normalized['replacement_version_id'] ) );
			if ( ! empty( $wpdb->last_error ) ) {
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, self::invalid( 'item_file_database_unavailable', 500 ) );
			}
			if ( ! $locked_new || (int) ( $locked_new->item_id ?? 0 ) !== $item_id ) {
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, self::invalid( 'library_version_item_mismatch', 409 ) );
			}
			$locked_metadata_check = $this->validate_version_metadata( $locked_new );
			if ( is_wp_error( $locked_metadata_check ) ) {
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, $locked_metadata_check );
			}
			if ( self::version_is_superseded( $locked_new ) ) {
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, self::invalid( 'item_file_rollback_superseded', 409 ) );
			}
			$successor_check = $this->validate_replacement_successor_row( $locked_new );
			if ( is_wp_error( $successor_check ) ) {
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, $successor_check );
			}
			$locked_predecessor_id = $this->replacement_predecessor_id( $locked_new, $format );
			if ( $locked_predecessor_id < 1 ) {
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, self::invalid( 'item_file_not_a_replacement', 409 ) );
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table identifiers come from the canonical database map.
			$locked_old = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$versions_table} WHERE id = %d FOR UPDATE", $locked_predecessor_id ) );
			if ( ! empty( $wpdb->last_error ) ) {
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, self::invalid( 'item_file_database_unavailable', 500 ) );
			}
			if ( ! $locked_old || (int) ( $locked_old->item_id ?? 0 ) !== $item_id ) {
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, self::invalid( 'library_version_item_mismatch', 409 ) );
			}
			$pair_check = $this->validate_replacement_format_rows( $locked_new, $locked_old, $format );
			if ( is_wp_error( $pair_check ) ) {
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, $pair_check );
			}
			// The rollback is only valid while the successor is still the
			// canonical version (predecessor superseded by this successor).
			if ( ! $this->version_replaced_by( $locked_old, (int) $locked_new->id, $format ) ) {
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, self::invalid( 'item_file_rollback_superseded', 409 ) );
			}
			$old_status              = strtolower( trim( (string) ( $locked_old->readiness_status ?? '' ) ) );
			$predecessor_was_trashed = 'trashed' === $old_status;
			if ( $predecessor_was_trashed ) {
				$trash_marker = $this->validated_trash_marker( $locked_old );
				if ( is_wp_error( $trash_marker ) ) {
					return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, $trash_marker );
				}
			} elseif ( 'ready' !== $old_status ) {
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, self::invalid( 'library_version_not_ready', 409 ) );
			} elseif ( array_key_exists( 'file_trash_v1', self::decode_version_meta( $locked_old->source_metadata ?? null ) ) ) {
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, self::invalid( 'item_file_trash_marker_invalid', 409 ) );
			}
			$rights_check = $this->assert_rights_stated( $locked_item, $locked_old );
			if ( is_wp_error( $rights_check ) ) {
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, $rights_check );
			}

			$capacity = Free_Library_Item_File_Receipt_Journal::assert_receipt_capacity( $locked_extra, $normalized['idempotency_key'] );
			if ( is_wp_error( $capacity ) ) {
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, $capacity );
			}
			$reference_guard = $this->assert_versions_deletable( array( (int) $locked_new->id ), array() );
			if ( is_wp_error( $reference_guard ) ) {
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, $reference_guard );
			}

			$now             = current_time( 'mysql', true );
			$old_meta        = self::decode_version_meta( $locked_old->source_metadata ?? null );
			$new_meta        = self::decode_version_meta( $locked_new->source_metadata ?? null );
			$replacement_key = $this->replacement_metadata_key( $format );
			$history_key     = $format . '_replacement_history';
			$prior_cover     = 'pdf' === $format ? self::replacement_prior_cover( $locked_old ) : null;
			// Preserve exact lineage: keep the original replacement receipt in
			// history, record the inverse rollback, and point the successor at
			// the restored predecessor without deleting either artifact.
			$old_history   = isset( $old_meta[ $history_key ] ) && is_array( $old_meta[ $history_key ] ) ? $old_meta[ $history_key ] : array();
			$history_entry = array(
				'event'                => 'rollback',
				'at'                   => $now,
				'actor'                => $actor_id,
				'restored_predecessor' => (int) $locked_old->id,
				'superseded_successor' => (int) $locked_new->id,
				'idempotency_key'      => $normalized['idempotency_key'],
			);
			$new_history   = isset( $new_meta[ $history_key ] ) && is_array( $new_meta[ $history_key ] ) ? $new_meta[ $history_key ] : array();
			if ( isset( $new_meta[ $replacement_key ] ) && is_array( $new_meta[ $replacement_key ] ) ) {
				$new_history[] = $new_meta[ $replacement_key ];
				$new_history   = array_slice( $new_history, -10 );
			}
			// Successor-side merge: the restored successor keeps its own
			// inbound predecessor proof (replaces, verified receipt) while
			// the stale outbound succession fields give way to the inverse.
			$prev_new_marker = isset( $new_meta[ $replacement_key ] ) && is_array( $new_meta[ $replacement_key ] ) ? $new_meta[ $replacement_key ] : array();
			foreach ( array( 'replaced_by', 'successor_sha256', 'replaced_at', 'replaced_by_actor' ) as $stale_outbound ) {
				unset( $prev_new_marker[ $stale_outbound ] );
			}
			$new_meta[ $replacement_key ] = array_merge(
				$prev_new_marker,
				array(
					'schema_version'    => self::REPLACEMENT_SCHEMA_VERSION,
					'replaced_by'       => (int) $locked_old->id,
					'rollback_at'       => $now,
					'rollback_by_actor' => $actor_id,
					'idempotency_key'   => $normalized['idempotency_key'],
				)
			);
			$new_meta[ $history_key ]     = $new_history;

			// Guarded cover restore: only when the current cover is empty or
			// bound to the successor. An unrelated cover edit is never
			// overwritten; the stashed tuple stays in history as recovery.
			$cover_restore        = 'pdf' === $format && Free_Library_Item_File_Cover_Recovery::cover_restore_decision( $locked_item, $locked_new );
			$cover_restored       = false;
			$cover_restore_reason = 'no_prior_cover';
			$item_updates         = array();
			if ( null !== $prior_cover ) {
				$history_entry['prior_cover'] = $prior_cover;
				if ( $cover_restore ) {
					$cover_result = Free_Library_Item_File_Cover_Recovery::apply_cover_tuple( $item_updates, $prior_cover, $locked_item );
					if ( is_wp_error( $cover_result ) ) {
						return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, $cover_result );
					}
					if ( null !== $prior_cover['provenance'] ) {
						$locked_extra[ self::COVER_PROVENANCE_KEY ] = $prior_cover['provenance'];
					} else {
						unset( $locked_extra[ self::COVER_PROVENANCE_KEY ] );
					}
					$cover_restored                  = true;
					$cover_restore_reason            = 'restored';
					$history_entry['cover_restored'] = true;
				} else {
					$cover_restore_reason                  = 'unrelated_cover_edit_preserved';
					$history_entry['cover_restored']       = false;
					$history_entry['prior_cover_retained'] = $prior_cover;
				}
			}
			$old_history[] = $history_entry;
			$old_history   = array_slice( $old_history, -10 );
			// Remove only the outbound supersede fields so a chained
			// predecessor (A->B->C rolling back C) keeps its inbound
			// predecessor proof. A marker left with no fields is dropped.
			if ( isset( $old_meta[ $replacement_key ] ) && is_array( $old_meta[ $replacement_key ] ) ) {
				$restored_marker = $old_meta[ $replacement_key ];
				foreach ( array( 'schema_version', 'replaced_by', 'successor_sha256', 'replaced_at', 'replaced_by_actor', 'idempotency_key', 'prior_cover' ) as $outbound_field ) {
					unset( $restored_marker[ $outbound_field ] );
				}
				if ( array() === $restored_marker ) {
					unset( $old_meta[ $replacement_key ] );
				} else {
					$old_meta[ $replacement_key ] = $restored_marker;
				}
			}
			$old_meta[ $history_key ] = $old_history;
			if ( $predecessor_was_trashed ) {
				unset( $old_meta['file_trash_v1'] );
			}

			$new_is_primary  = ! empty( $locked_new->is_primary );
			$successor_trash = Free_Library_Item_File_Trash_State::make_marker( $now, $actor_id, self::DEFAULT_TRASH_RETENTION_DAYS, $new_is_primary );
			if ( is_wp_error( $successor_trash ) ) {
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, $successor_trash );
			}
			$new_meta['file_trash_v1'] = $successor_trash;
			$restore_old               = $wpdb->update(
				$versions_table,
				array(
					'is_primary'       => $new_is_primary ? 1 : (int) ( $locked_old->is_primary ?? 0 ),
					'readiness_status' => 'ready',
					'source_metadata'  => wp_json_encode( $old_meta ),
				),
				array( 'id' => (int) $locked_old->id )
			);
			if ( false === $restore_old || ! empty( $wpdb->last_error ) ) {
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, self::invalid( 'item_file_rollback_failed', 500 ) );
			}
			$mark_new = $wpdb->update(
				$versions_table,
				array(
					'is_primary'       => 0,
					'readiness_status' => 'trashed',
					'source_metadata'  => wp_json_encode( $new_meta ),
				),
				array( 'id' => (int) $locked_new->id )
			);
			if ( false === $mark_new || ! empty( $wpdb->last_error ) ) {
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, self::invalid( 'item_file_rollback_failed', 500 ) );
			}

			$new_revision = $current_revision + 1;
			$receipt      = array(
				'command'                 => 'files/rollback-' . $format,
				'item_id'                 => $item_id,
				'replacement_version_id'  => (int) $locked_new->id,
				'restored_version_id'     => (int) $locked_old->id,
				'changed'                 => true,
				'content_revision'        => $new_revision,
				'expected_revision'       => $new_revision,
				'restored_provider_ref'   => $this->provider_ref( $locked_old ),
				'superseded_provider_ref' => $this->provider_ref( $locked_new ),
				'next_step'               => 'Read the item to confirm the restored download source.',
			);
			if ( 'pdf' === $format ) {
				$receipt['cover_restored']       = $cover_restored;
				$receipt['cover_restore_reason'] = $cover_restore_reason;
			}
			$stored = Free_Library_Item_File_Receipt_Journal::store_receipt( $locked_extra, $normalized['idempotency_key'], $op_hash, $receipt );
			if ( is_wp_error( $stored ) ) {
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, $stored );
			}
			$write = Free_Library_Item_File_Receipt_Journal::persist_extra_and_revision( $items_table, $item_id, $current_revision, $stored, $new_revision, $item_updates, $normalized['idempotency_key'], $op_hash );
			if ( is_wp_error( $write ) ) {
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, $write );
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table identifiers come from the canonical database map.
			$verify = $wpdb->get_row( $wpdb->prepare( "SELECT content_revision FROM {$items_table} WHERE id = %d", $item_id ) );
			if ( ! empty( $wpdb->last_error ) || ! $verify || (int) ( $verify->content_revision ?? 0 ) !== $new_revision ) {
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, self::invalid( 'item_file_commit_unverified', 500 ) );
			}
			$committed = Free_Library_Item_File_Transaction_Guard::commit_transaction();
			if ( is_wp_error( $committed ) ) {
				$in_transaction = false;
				Free_Library_Item_File_Transaction_Guard::release_item_lock( $item_id );
				return $committed;
			}
			$in_transaction = false;
			Free_Library_Item_File_Transaction_Guard::release_item_lock( $item_id );
			$this->bump_caches();
			$receipt['replay'] = false;
			return $receipt;
		} catch ( Throwable $error ) {
			return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, self::invalid( 'item_file_rollback_failed', 500 ) );
		}
	}

	/**
	 * Attach one staged EPUB as an additional format after byte proof and locked identity/revision reproof.
	 *
	 * The staged source identity and role/language are retained. The attached version is not made primary, has no replacement lineage, and does not clear the item cover.
	 * Materialization and EPUB validation occur before the transaction; row and actor checks are repeated under lock.
	 *
	 * @param mixed $item_id Item ID cast to an integer before authorization.
	 * @param mixed $data Raw request payload passed to the EPUB attachment normalizer.
	 * @param mixed $actor_id Actor ID cast to an integer before authorization.
	 * @return array<array-key,mixed>|WP_Error Stored or historical replay attachment receipt, or operation error.
	 */
	public function execute_attach_epub( $item_id, $data, $actor_id ) {
		$normalized = self::normalize_attach_epub( $data );
		if ( is_wp_error( $normalized ) ) {
			return $normalized;
		}
		$item_id  = (int) $item_id;
		$actor_id = (int) $actor_id;
		if ( $item_id < 1 ) {
			return self::invalid( 'rest_item_not_found', 404 );
		}

		// Actor-bound receipt check before any revision/stage validation so an
		// identical replay can never conflict with its own prior commit.
		$auth = $this->authorize( $item_id, $actor_id );
		if ( is_wp_error( $auth ) ) {
			return $auth;
		}
		$early = $this->early_replay_check( $auth['item'], 'attach-epub', $item_id, $actor_id, $normalized );
		if ( is_wp_error( $early ) ) {
			return $early;
		}
		if ( is_array( $early ) ) {
			return $early;
		}
		// Fail stale requests before any bounded provider download.
		$early_revision = (int) ( $auth['item']->content_revision ?? 1 );
		if ( $normalized['expected_revision'] !== $early_revision ) {
			return self::conflict( $early_revision );
		}

		$staged = $this->load_version( $normalized['staged_version_id'] );
		if ( is_wp_error( $staged ) ) {
			return $staged;
		}
		if ( ! $staged ) {
			return self::invalid( 'library_staged_version_not_found', 404 );
		}
		$stage_check = $this->validate_epub_staged_row( $staged, $actor_id );
		if ( is_wp_error( $stage_check ) ) {
			return $stage_check;
		}
		$wanted_name = array_key_exists( 'file_name', $normalized )
			? $normalized['file_name']
			: self::uploaded_name( $staged );
		$safe_name   = self::normalize_filename( $wanted_name, 'epub', (string) ( $staged->original_filename ?? '' ) );
		if ( is_wp_error( $safe_name ) ) {
			return $safe_name;
		}

		// Provider I/O before the DB transaction: bounded materialization
		// with fail-closed ID/MIME/size parity, decrypt of encrypted staged
		// bytes, EPUB structural validation, and plaintext SHA-256.
		$materialized = $this->materializer->materialize_epub( $staged );
		if ( is_wp_error( $materialized ) ) {
			return $materialized;
		}
		if ( ! hash_equals( $normalized['expected_sha256'], $materialized['sha256'] ) ) {
			$this->cleanup_temp( $materialized );
			return self::invalid( 'item_file_hash_mismatch', 409, array( 'expected_sha256' => $normalized['expected_sha256'] ) );
		}

		global $wpdb;
		$db             = Free_Library_Database::instance();
		$items_table    = $db->get_table_name( 'items' );
		$versions_table = $db->get_table_name( 'item_versions' );
		$lock           = Free_Library_Item_File_Transaction_Guard::acquire_item_lock( $item_id );
		if ( is_wp_error( $lock ) ) {
			$this->cleanup_temp( $materialized );
			return $lock;
		}
		$begun = Free_Library_Item_File_Transaction_Guard::begin_transaction();
		if ( is_wp_error( $begun ) ) {
			Free_Library_Item_File_Transaction_Guard::release_item_lock( $item_id );
			$this->cleanup_temp( $materialized );
			return $begun;
		}
		$in_transaction = true;
		try {
			$locked_auth = $this->authorize_locked( $item_id, $actor_id );
			if ( is_wp_error( $locked_auth ) ) {
				$this->cleanup_temp( $materialized );
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, $locked_auth );
			}
			$locked_item = $locked_auth['item'];
			// Same-key race recheck under lock before revision validation.
			$locked_extra = Free_Library_Item_File_Receipt_Journal::decode_extra_data( $locked_item->extra_data ?? null );
			if ( is_wp_error( $locked_extra ) ) {
				$this->cleanup_temp( $materialized );
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, $locked_extra );
			}
			$op_hash       = Free_Library_Item_File_Receipt_Journal::operation_hash( 'attach-epub', $item_id, $actor_id, $normalized );
			$locked_replay = Free_Library_Item_File_Receipt_Journal::find_receipt( $locked_extra, $normalized['idempotency_key'], $op_hash );
			if ( is_wp_error( $locked_replay ) ) {
				$this->cleanup_temp( $materialized );
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, $locked_replay );
			}
			if ( is_array( $locked_replay ) ) {
				$this->cleanup_temp( $materialized );
				$result = $this->refresh_replay( $locked_replay, (int) ( $locked_item->content_revision ?? 1 ) );
				Free_Library_Item_File_Transaction_Guard::rollback_transaction();
				$in_transaction = false;
				Free_Library_Item_File_Transaction_Guard::release_item_lock( $item_id );
				return $result;
			}
			$current_revision = (int) ( $locked_item->content_revision ?? 1 );
			if ( $normalized['expected_revision'] !== $current_revision ) {
				$this->cleanup_temp( $materialized );
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, self::conflict( $current_revision ) );
			}

			// Exact recheck under lock: identity, readiness, actor, unattached.
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table identifiers come from the canonical database map.
			$locked_staged = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$versions_table} WHERE id = %d FOR UPDATE", $normalized['staged_version_id'] ) );
			if ( ! empty( $wpdb->last_error ) ) {
				$this->cleanup_temp( $materialized );
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, self::invalid( 'item_file_database_unavailable', 500 ) );
			}
			if ( ! $locked_staged ) {
				$this->cleanup_temp( $materialized );
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, self::invalid( 'library_staged_version_not_found', 404 ) );
			}
			$locked_stage_check = $this->validate_epub_staged_row( $locked_staged, $actor_id );
			if ( is_wp_error( $locked_stage_check ) ) {
				$this->cleanup_temp( $materialized );
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, $locked_stage_check );
			}
			// Staged identity must be unchanged since the pre-transaction byte
			// proof (source locator + provider hash + encryption flag).
			if (
				(string) ( $locked_staged->source_type ?? '' ) !== (string) ( $staged->source_type ?? '' )
				|| (string) ( $locked_staged->source_value ?? '' ) !== (string) ( $staged->source_value ?? '' )
				|| (string) ( $locked_staged->source_hash ?? '' ) !== (string) ( $staged->source_hash ?? '' )
				|| (int) ( $locked_staged->is_encrypted ?? 0 ) !== (int) ( $staged->is_encrypted ?? 0 )
			) {
				$this->cleanup_temp( $materialized );
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, self::invalid( 'item_file_staged_changed', 409 ) );
			}

			$capacity = Free_Library_Item_File_Receipt_Journal::assert_receipt_capacity( $locked_extra, $normalized['idempotency_key'] );
			if ( is_wp_error( $capacity ) ) {
				$this->cleanup_temp( $materialized );
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, $capacity );
			}

			$now                     = current_time( 'mysql', true );
			$staged_meta             = self::decode_version_meta( $locked_staged->source_metadata ?? null );
			$new_meta                = $staged_meta;
			$new_meta['epub_attach'] = array(
				'schema_version'    => self::EPUB_ATTACH_SCHEMA_VERSION,
				'attached_to_item'  => $item_id,
				'verified_sha256'   => $materialized['sha256'],
				'verified_bytes'    => $materialized['bytes'],
				'attached_at'       => $now,
				'attached_by_actor' => $actor_id,
				'idempotency_key'   => $normalized['idempotency_key'],
			);
			// Verified plaintext digests are stored separately and never
			// overwrite the provider-identity source_hash.
			$new_meta['epub_verified_receipt'] = array(
				'sha256'      => $materialized['sha256'],
				'bytes'       => $materialized['bytes'],
				'verified_at' => $now,
			);

			$attach = $wpdb->update(
				$versions_table,
				array(
					'item_id'           => $item_id,
					'is_primary'        => 0,
					'original_filename' => $safe_name,
					'source_metadata'   => wp_json_encode( $new_meta ),
				),
				array( 'id' => $normalized['staged_version_id'] )
			);
			if ( false === $attach || ! empty( $wpdb->last_error ) ) {
				$this->cleanup_temp( $materialized );
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, self::invalid( 'item_file_attach_failed', 500 ) );
			}
			// A contents list that was read from the upload goes on with it under its own name.
			$toc_result = Free_Library_Version_TOC_Rebind::locked( $locked_staged, array( 'original_filename' => $safe_name ) );
			if ( is_wp_error( $toc_result ) ) {
				$this->cleanup_temp( $materialized );
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, $toc_result );
			}

			$new_revision = $current_revision + 1;
			$receipt      = array(
				'command'               => 'files/attach-epub',
				'item_id'               => $item_id,
				'version_id'            => $normalized['staged_version_id'],
				'file_name'             => $safe_name,
				'verified_sha256'       => $materialized['sha256'],
				'verified_bytes'        => $materialized['bytes'],
				'changed'               => true,
				'became_primary'        => false,
				'content_revision'      => $new_revision,
				'attached_provider_ref' => $this->provider_ref( $locked_staged ),
				'toc_note'              => 'An EPUB TOC draft persisted at processing time stays bound to this version ID; publication remains a separate reviewed action.',
				'expected_revision'     => $new_revision,
				'next_step'             => 'Review the extracted EPUB TOC draft with library_toc read, then read the item to confirm the new format.',
			);
			$stored       = Free_Library_Item_File_Receipt_Journal::store_receipt( $locked_extra, $normalized['idempotency_key'], $op_hash, $receipt );
			if ( is_wp_error( $stored ) ) {
				$this->cleanup_temp( $materialized );
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, $stored );
			}
			$write = Free_Library_Item_File_Receipt_Journal::persist_extra_and_revision( $items_table, $item_id, $current_revision, $stored, $new_revision, array(), $normalized['idempotency_key'], $op_hash );
			if ( is_wp_error( $write ) ) {
				$this->cleanup_temp( $materialized );
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, $write );
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table identifiers come from the canonical database map.
			$verify = $wpdb->get_row( $wpdb->prepare( "SELECT content_revision FROM {$items_table} WHERE id = %d", $item_id ) );
			if ( ! empty( $wpdb->last_error ) || ! $verify || (int) ( $verify->content_revision ?? 0 ) !== $new_revision ) {
				$this->cleanup_temp( $materialized );
				return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, self::invalid( 'item_file_commit_unverified', 500 ) );
			}
			$committed = Free_Library_Item_File_Transaction_Guard::commit_transaction();
			$this->cleanup_temp( $materialized );
			if ( is_wp_error( $committed ) ) {
				$in_transaction = false;
				Free_Library_Item_File_Transaction_Guard::release_item_lock( $item_id );
				return $committed;
			}
			$in_transaction = false;
			Free_Library_Item_File_Transaction_Guard::release_item_lock( $item_id );
			$this->bump_caches();
			$receipt['replay'] = false;
			return $receipt;
		} catch ( Throwable $error ) {
			$this->cleanup_temp( $materialized );
			return Free_Library_Item_File_Transaction_Guard::abort( $in_transaction, $item_id, self::invalid( 'item_file_attach_failed', 500 ) );
		}
	}

	// ------------------------------------------------------------------
	// Filename + header helpers.
	// ------------------------------------------------------------------

	/**
	 * The name an upload had. One that the server encrypted is stored with
	 * `.enc` behind it, which no reader should see.
	 *
	 * @param object $staged Version row of the upload.
	 */
	public static function uploaded_name( object $staged ): string {
		$name = (string) ( $staged->original_filename ?? '' );
		return (int) ( $staged->is_encrypted ?? 0 ) > 0 ? (string) preg_replace( '/\.enc$/i', '', $name ) : $name;
	}

	/**
	 * Validate a canonical stored/download basename.
	 *
	 * Rules: Unicode-safe basename, 1-255 bytes, no path separators, no
	 * traversal, no control characters, no header injection (CR/LF), and an
	 * extension that matches the actual file type. The provider physical name
	 * is never renamed; only original_filename changes.
	 *
	 * Inputs arrive as decoded JSON/MCP strings and are therefore already
	 * unslashed: this helper never strips slashes, so 'folder\name.pdf'
	 * fails the separator check instead of silently collapsing. Raw
	 * separators and controls are rejected before trimming, so trailing CRLF
	 * is refused rather than silently accepted.
	 *
	 * @param mixed $raw Raw proposed basename; non-strings are rejected.
	 * @param mixed $file_type Exact MIME or bare extension token; cast to string.
	 * @param mixed $current_filename Existing filename context; cast to string.
	 * @return string|WP_Error
	 */
	public static function normalize_filename( $raw, $file_type = '', $current_filename = '' ) {
		if ( ! is_string( $raw ) ) {
			return self::invalid( 'item_file_invalid_filename', 400 );
		}
		if ( false !== strpos( $raw, '/' ) || false !== strpos( $raw, '\\' ) ) {
			return self::invalid( 'item_file_invalid_filename', 400 );
		}
		if ( preg_match( '/[\x00-\x1F\x7F]/', $raw ) ) {
			return self::invalid( 'item_file_invalid_filename', 400 );
		}
		$name = trim( $raw );
		if ( '' === $name ) {
			return self::invalid( 'item_file_invalid_filename', 400 );
		}
		if ( strlen( $name ) > self::MAX_FILENAME_BYTES ) {
			return self::invalid( 'item_file_filename_too_long', 400 );
		}
		if ( function_exists( 'mb_strlen' ) && mb_strlen( $name, 'UTF-8' ) > 255 ) {
			return self::invalid( 'item_file_filename_too_long', 400 );
		}
		if ( '.' === $name || '..' === $name ) {
			return self::invalid( 'item_file_invalid_filename', 400 );
		}
		$base = basename( $name );
		if ( ! hash_equals( $name, $base ) ) {
			return self::invalid( 'item_file_invalid_filename', 400 );
		}
		if ( '.' === substr( $name, 0, 1 ) ) {
			return self::invalid( 'item_file_invalid_filename', 400 );
		}
		$dot = strrpos( $name, '.' );
		if ( false === $dot || strlen( $name ) - 1 === $dot ) {
			return self::invalid( 'item_file_invalid_filename', 400 );
		}
		$extension = strtolower( substr( $name, $dot + 1 ) );
		if ( 1 !== preg_match( '/^[a-z0-9]{2,5}$/', $extension ) ) {
			return self::invalid( 'item_file_invalid_filename', 400 );
		}
		$expected = self::expected_extension( (string) $file_type, (string) $current_filename );
		if ( '' !== $expected && ! hash_equals( $expected, $extension ) ) {
			return self::invalid( 'item_file_extension_mismatch', 400, array( 'expected_extension' => $expected ) );
		}
		if ( '' === $expected ) {
			return self::invalid( 'item_file_unsupported_type', 400 );
		}
		return $name;
	}

	/**
	 * Exact supported extension for a file type. MIME parameters are
	 * stripped before lookup; matching is exact, never substring-based.
	 * Unknown types preserve the existing stored extension when it is itself
	 * supported, otherwise the rename is rejected (arbitrary extensions such
	 * as .exe are never allowed).
	 *
	 * @param mixed $file_type Exact MIME or bare extension token; cast to string.
	 * @param mixed $current_filename Existing filename context; cast to string.
	 * @return SupportedFileExtension Supported extension or '' when unresolved.
	 */
	public static function expected_extension( $file_type, $current_filename = '' ) {
		$supported = array( 'pdf', 'epub', 'mobi', 'azw3', 'djvu', 'mp3', 'm4a', 'm4b', 'mp4', 'txt', 'html', 'vtt', 'jpg', 'jpeg', 'png', 'gif', 'webp', 'wav', 'ogg', 'oga', 'opus', 'flac' );
		$token     = strtolower( trim( (string) $file_type ) );
		if ( false !== strpos( $token, ';' ) ) {
			$parts = explode( ';', $token, 2 );
			$token = trim( (string) $parts[0] );
		}
		$mimes = array(
			'application/pdf'                => 'pdf',
			'application/epub+zip'           => 'epub',
			'application/epub'               => 'epub',
			'application/x-epub+zip'         => 'epub',
			'application/x-mobipocket-ebook' => 'mobi',
			'application/vnd.amazon.mobi8-ebook' => 'azw3',
			'image/vnd.djvu'                 => 'djvu',
			'audio/mpeg'                     => 'mp3',
			'audio/mp3'                      => 'mp3',
			'audio/mp4'                      => 'm4a',
			'audio/x-m4a'                    => 'm4a',
			'audio/m4b'                      => 'm4b',
			'audio/x-m4b'                    => 'm4b',
			'video/mp4'                      => 'mp4',
			'text/plain'                     => 'txt',
			'text/html'                      => 'html',
			'text/vtt'                       => 'vtt',
			'image/jpeg'                     => 'jpg',
			'image/png'                      => 'png',
			'image/gif'                      => 'gif',
			'image/webp'                     => 'webp',
			'audio/wav'                      => 'wav',
			'audio/x-wav'                    => 'wav',
			'audio/ogg'                      => 'ogg',
			'audio/opus'                     => 'opus',
			'audio/flac'                     => 'flac',
			'audio/x-flac'                   => 'flac',
		);
		if ( isset( $mimes[ $token ] ) ) {
			return $mimes[ $token ];
		}
		if ( in_array( $token, $supported, true ) ) {
			return $token;
		}
		$current = strtolower( trim( (string) $current_filename ) );
		$dot     = strrpos( $current, '.' );
		if ( false !== $dot && $dot < strlen( $current ) - 1 ) {
			$old_extension = substr( $current, $dot + 1 );
			if ( 1 === preg_match( '/^[a-z0-9]{2,5}$/', $old_extension ) && in_array( $old_extension, $supported, true ) ) {
				return $old_extension;
			}
		}
		return '';
	}

	/**
	 * Build a Content-Disposition value with an ASCII filename fallback and encoded UTF-8 filename.
	 *
	 * @param mixed $filename Value cast to a string for the fallback and encoded filename parameter.
	 * @param mixed $inline Truthy values select inline disposition; other values select attachment.
	 * @return string Header value.
	 */
	public static function download_disposition( $filename, $inline = false ) {
		$fallback = preg_replace( '/[^\x20-\x7E]/', '_', (string) $filename );
		$fallback = preg_replace( '/["\\\\]/', '_', (string) $fallback );
		$fallback = trim( (string) $fallback );
		if ( '' === $fallback ) {
			$fallback = 'download';
		}
		if ( strlen( $fallback ) > 180 ) {
			$fallback = substr( $fallback, 0, 180 );
		}
		$encoded = rawurlencode( (string) $filename );
		$kind    = $inline ? 'inline' : 'attachment';
		return $kind . '; filename="' . $fallback . '"; filename*=UTF-8\'\'' . $encoded;
	}

	/**
	 * Read historical replacement markers without inferring a new ownership grant.
	 *
	 * @param object|array<array-key,mixed> $version Raw version row or row array.
	 * @return bool
	 */
	public static function version_is_superseded( $version ) {
		$meta = self::decode_version_meta( is_array( $version ) ? ( $version['source_metadata'] ?? null ) : ( $version->source_metadata ?? null ) );
		foreach ( array( 'pdf_replacement', 'epub_replacement' ) as $key ) {
			if ( ! isset( $meta[ $key ] ) || ! is_array( $meta[ $key ] ) ) {
				continue;
			}
			if ( isset( $meta[ $key ]['replaced_by'] ) && (int) $meta[ $key ]['replaced_by'] > 0 ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Project the existing PDF marker's stashed prior-cover recovery tuple.
	 *
	 * @param object|array<array-key,mixed> $old_version Raw predecessor row or row array.
	 * @return PriorCoverRecovery|null
	 */
	public static function replacement_prior_cover( $old_version ) {
		$meta = self::decode_version_meta( is_array( $old_version ) ? ( $old_version['source_metadata'] ?? null ) : ( $old_version->source_metadata ?? null ) );
		if ( ! isset( $meta['pdf_replacement'] ) || ! is_array( $meta['pdf_replacement'] ) ) {
			return null;
		}
		$prior = $meta['pdf_replacement']['prior_cover'] ?? null;
		if ( ! is_array( $prior ) ) {
			return null;
		}
		return array(
			'thumbnail_path'      => (string) ( $prior['thumbnail_path'] ?? '' ),
			'thumbnail_id'        => (int) ( $prior['thumbnail_id'] ?? 0 ),
			'thumbnail_gdrive_id' => (string) ( $prior['thumbnail_gdrive_id'] ?? '' ),
			'og_image_path'       => (string) ( $prior['og_image_path'] ?? '' ),
			'og_thumbnail_id'     => (int) ( $prior['og_thumbnail_id'] ?? 0 ),
			'provenance'          => isset( $prior['provenance'] ) && is_array( $prior['provenance'] ) ? $prior['provenance'] : null,
		);
	}

	// ------------------------------------------------------------------
	// Internals.
	// ------------------------------------------------------------------

	/**
	 * Check an actor-bound receipt before revision, stage or provider work.
	 *
	 * The stored result remains an operation-specific historical array. A matching
	 * key with differing input conflicts; no matching key permits normal execution.
	 *
	 * @param object              $item Raw authorized item row.
	 * @param string              $command Existing command selector.
	 * @param mixed               $item_id Item identity bound after its existing integer cast.
	 * @param mixed               $actor_id Actor identity bound after its existing integer cast.
	 * @param array<string,mixed> $normalized Admitted command fields, including the idempotency key.
	 * @return array<array-key,mixed>|WP_Error|null
	 */
	private function early_replay_check( $item, $command, $item_id, $actor_id, $normalized ) {
		$extra = Free_Library_Item_File_Receipt_Journal::decode_extra_data( $item->extra_data ?? null );
		if ( is_wp_error( $extra ) ) {
			return $extra;
		}
		$op_hash = Free_Library_Item_File_Receipt_Journal::operation_hash( $command, $item_id, $actor_id, $normalized );
		$replay  = Free_Library_Item_File_Receipt_Journal::find_receipt( $extra, $normalized['idempotency_key'], $op_hash );
		if ( is_wp_error( $replay ) ) {
			return $replay;
		}
		if ( is_array( $replay ) ) {
			return $this->refresh_replay( $replay, (int) ( $item->content_revision ?? 1 ) );
		}
		return null;
	}

	/**
	 * Refresh current revision and known cleanup state in a historical result.
	 *
	 * An uncertain cleanup lookup preserves the stored fields. Historical payloads
	 * are not assumed to have a complete current command-result shape.
	 *
	 * @param array<array-key,mixed> $stored Existing operation-specific receipt result.
	 * @param mixed                  $current_revision Current revision, cast to integer.
	 * @return array<array-key,mixed>
	 */
	private function refresh_replay( $stored, $current_revision ) {
		$stored['replay']           = true;
		$stored['content_revision'] = (int) $current_revision;
		if ( array_key_exists( 'expected_revision', $stored ) ) {
			$stored['expected_revision'] = (int) $current_revision;
		}
		if ( 'files/purge' === ( $stored['command'] ?? '' ) && isset( $stored['version_id'] ) ) {
			$pending = $this->pending_cleanup_exists( (int) $stored['version_id'] );
			if ( null !== $pending ) {
				$stored['pending_cleanup'] = $pending;
				if ( ! $pending ) {
					unset( $stored['cleanup_code'] );
				}
			}
		}
		return $stored;
	}

	/**
	 * Inspect the existing purge tombstone without changing cleanup state.
	 *
	 * @param mixed $version_id Exact version selector, cast to integer.
	 * @return bool|null True when staged, false when absent, null on an uncertain read.
	 */
	private function pending_cleanup_exists( $version_id ) {
		global $wpdb;
		$versions_table = Free_Library_Database::instance()->get_table_name( 'item_versions' );
		try {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table identifier is canonical; version ID and state are typed placeholders.
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT id FROM {$versions_table} WHERE id = %d AND item_id = %d AND readiness_status = %s", (int) $version_id, 0, 'pending_delete' ) );
		} catch ( Throwable $error ) {
			return null;
		}
		if ( ! empty( $wpdb->last_error ) ) {
			return null;
		}
		return (bool) $row;
	}

	/**
	 * Check an explicit actor's item-edit authority and load the current item row.
	 *
	 * @param mixed $item_id Raw item selector cast to an integer.
	 * @param mixed $actor_id Raw actor selector cast to an integer.
	 * @return array{item:object}|WP_Error Loaded raw item row or an authorization/database error.
	 */
	private function authorize( $item_id, $actor_id ) {
		$item_id  = (int) $item_id;
		$actor_id = (int) $actor_id;
		if ( $item_id < 1 || $actor_id < 1 ) {
			return self::invalid( 'item_file_actor_required', 403 );
		}
		$writable = function_exists( 'free_library_assert_item_library_writable' )
			? free_library_assert_item_library_writable( $item_id )
			: true;
		if ( is_wp_error( $writable ) ) {
			return $writable;
		}
		try {
			$can = function_exists( 'free_library_user_can_edit_item' )
				? free_library_user_can_edit_item( $item_id, array(), $actor_id )
				: false;
		} catch ( Throwable $error ) {
			return self::invalid( 'item_file_forbidden', 403 );
		}
		if ( ! $can ) {
			return self::invalid( 'item_file_forbidden', 403 );
		}
		global $wpdb;
		$db          = Free_Library_Database::instance();
		$items_table = $db->get_table_name( 'items' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table identifiers come from the canonical database map.
		$item = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$items_table} WHERE id = %d", $item_id ) );
		if ( ! empty( $wpdb->last_error ) ) {
			return self::invalid( 'item_file_database_unavailable', 500 );
		}
		if ( ! $item ) {
			return self::invalid( 'rest_item_not_found', 404 );
		}
		return array( 'item' => $item );
	}

	/**
	 * Load and authorize an item row under a database row lock.
	 *
	 * @param mixed $item_id Raw item selector cast to an integer for the query.
	 * @param mixed $actor_id Raw actor selector cast for the edit-authority check.
	 * @return array{item:object}|WP_Error Locked raw item row or an authorization/database error.
	 */
	private function authorize_locked( $item_id, $actor_id ) {
		global $wpdb;
		$db          = Free_Library_Database::instance();
		$items_table = $db->get_table_name( 'items' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table identifiers come from the canonical database map.
		$item = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$items_table} WHERE id = %d FOR UPDATE", (int) $item_id ) );
		if ( ! empty( $wpdb->last_error ) ) {
			return self::invalid( 'item_file_database_unavailable', 500 );
		}
		if ( ! $item ) {
			return self::invalid( 'rest_item_not_found', 404 );
		}
		$writable = function_exists( 'free_library_assert_item_library_writable' )
			? free_library_assert_item_library_writable( $item )
			: true;
		if ( is_wp_error( $writable ) ) {
			return $writable;
		}
		try {
			$can = function_exists( 'free_library_user_can_edit_item' )
				? free_library_user_can_edit_item( $item, array(), (int) $actor_id )
				: false;
		} catch ( Throwable $error ) {
			return self::invalid( 'item_file_forbidden', 403 );
		}
		if ( ! $can ) {
			return self::invalid( 'item_file_forbidden', 403 );
		}
		return array( 'item' => $item );
	}

	/**
	 * Load one raw item-version row by its ID.
	 *
	 * @param mixed $version_id Raw version selector cast to an integer for the query.
	 * @return object|null|WP_Error Raw SELECT * row, null when absent, or a database error.
	 */
	private function load_version( $version_id ) {
		global $wpdb;
		$db             = Free_Library_Database::instance();
		$versions_table = $db->get_table_name( 'item_versions' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table identifiers come from the canonical database map.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$versions_table} WHERE id = %d", (int) $version_id ) );
		if ( ! empty( $wpdb->last_error ) ) {
			return self::invalid( 'item_file_database_unavailable', 500 );
		}
		return $row ? $row : null;
	}

	/**
	 * Check that source metadata is absent, an array, or valid JSON decoding to an array.
	 * This validates encoding and top-level shape only; it does not validate metadata keys.
	 *
	 * @param object $version Raw SELECT * item-version row with dynamic properties.
	 * @return true|WP_Error
	 */
	private function validate_version_metadata( $version ) {
		$raw = $version->source_metadata ?? null;
		if ( null === $raw || '' === $raw || is_array( $raw ) ) {
			return true;
		}
		if ( ! is_string( $raw ) ) {
			return self::invalid( 'item_file_metadata_invalid', 409 );
		}
		$decoded = json_decode( $raw, true );
		if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $decoded ) ) {
			return self::invalid( 'item_file_metadata_invalid', 409 );
		}
		return true;
	}

	/**
	 * Validate an unattached ready PDF stage, including source, role, and uploader-or-editor access.
	 *
	 * @param object $staged Raw SELECT * item-version row with dynamic properties.
	 * @param mixed  $actor_id Actor selector cast by this method for ownership checks.
	 * @return true|WP_Error
	 */
	private function validate_staged_row( $staged, $actor_id ) {
		$metadata_check = $this->validate_version_metadata( $staged );
		if ( is_wp_error( $metadata_check ) ) {
			return $metadata_check;
		}
		if ( ! empty( $staged->source_version_id ) ) {
			return self::invalid( 'item_file_staged_lineage_conflict', 409 );
		}
		if ( (int) ( $staged->item_id ?? 0 ) !== 0 ) {
			return self::invalid( 'item_file_staged_attached', 409 );
		}
		if ( 'ready' !== strtolower( trim( (string) ( $staged->readiness_status ?? '' ) ) ) ) {
			return self::invalid( 'library_version_not_ready', 409 );
		}
		$file_type = strtolower( trim( (string) ( $staged->file_type ?? '' ) ) );
		if ( ! in_array( $file_type, array( 'pdf', 'application/pdf' ), true ) ) {
			return self::invalid( 'library_version_pdf_required', 409 );
		}
		if ( 'google_drive' !== strtolower( trim( (string) ( $staged->source_type ?? '' ) ) )
			&& 'local_file' !== strtolower( trim( (string) ( $staged->source_type ?? '' ) ) )
			&& 'media_library_id' !== strtolower( trim( (string) ( $staged->source_type ?? '' ) ) ) ) {
			return self::invalid( 'item_file_staged_source_unsupported', 409 );
		}
		$source_value = trim( (string) ( $staged->source_value ?? '' ) );
		if ( '' === $source_value || in_array( strtolower( $source_value ), array( '0', 'null', 'undefined' ), true ) ) {
			return self::invalid( 'library_version_source_required', 409 );
		}
		$role = strtolower( trim( (string) ( $staged->version_role ?? 'main' ) ) );
		if ( ! in_array( $role, array( 'main', 'dub' ), true ) ) {
			return self::invalid( 'item_file_staged_role_invalid', 409 );
		}
		// Actor-owned unattached stage: the uploader or a Library editor/admin.
		$owner = (int) ( $staged->author_id ?? 0 );
		if ( $owner !== (int) $actor_id && ! $this->actor_is_editor( (int) $actor_id ) ) {
			return self::invalid( 'item_file_staged_forbidden', 403 );
		}
		// Guard LMS/provider-claim imports: staged rows carrying LMS claim or
		// private-import markers never enter the neutral replacement path.
		// Existing gdrive-adopt/provider-claim remain the only LMS-owned route.
		$meta = self::decode_version_meta( $staged->source_metadata ?? null );
		foreach ( array( 'lms_claim', 'lms_upload_claim', 'lms_resource_copy_claim', 'provider_claim', 'mcp_private_import' ) as $guard ) {
			if ( array_key_exists( $guard, $meta ) ) {
				return self::invalid( 'item_file_staged_claimed', 409 );
			}
		}
		if ( self::version_is_superseded( $staged ) ) {
			return self::invalid( 'item_file_version_superseded', 409 );
		}
		return true;
	}

	/**
	 * Validate the old version's readiness, source, role, and format-specific markers.
	 * Only exact 'epub' selects the EPUB type branch; other values use the PDF branch.
	 *
	 * @param object $old Raw SELECT * item-version row with dynamic properties.
	 * @param mixed  $format Raw format selector compared with the exact EPUB literal.
	 * @return true|WP_Error
	 */
	private function validate_replaceable_old_row( $old, $format = 'pdf' ) {
		$metadata_check = $this->validate_version_metadata( $old );
		if ( is_wp_error( $metadata_check ) ) {
			return $metadata_check;
		}
		if ( 'ready' !== strtolower( trim( (string) ( $old->readiness_status ?? 'ready' ) ) ) ) {
			return self::invalid( 'library_version_not_ready', 409 );
		}
		if ( 'source_object' === ( $old->source_type ?? '' ) ) {
			return self::invalid( 'item_file_read_from_folder', 409 );
		}
		$file_type     = strtolower( trim( (string) ( $old->file_type ?? '' ) ) );
		$allowed_types = 'epub' === $format
			? array( 'epub', 'application/epub+zip', 'application/x-epub+zip' )
			: array( 'pdf', 'application/pdf' );
		if ( ! in_array( $file_type, $allowed_types, true ) ) {
			if ( '' !== free_library_audio_format_for_version( $old ) ) {
				return self::invalid( 'item_file_recording_not_replaceable', 409 );
			}
			return self::invalid( 'epub' === $format ? 'library_version_epub_required' : 'library_version_pdf_required', 409 );
		}
		if ( 'google_drive' !== strtolower( trim( (string) ( $old->source_type ?? '' ) ) )
			&& 'local_file' !== strtolower( trim( (string) ( $old->source_type ?? '' ) ) )
			&& 'media_library_id' !== strtolower( trim( (string) ( $old->source_type ?? '' ) ) ) ) {
			return self::invalid( 'item_file_source_unsupported', 409 );
		}
		$role = strtolower( trim( (string) ( $old->version_role ?? 'main' ) ) );
		if ( ! in_array( $role, array( 'main', 'dub' ), true ) ) {
			return self::invalid( 'item_file_role_invalid', 409 );
		}
		$meta = self::decode_version_meta( $old->source_metadata ?? null );
		foreach ( array( 'lms_claim', 'lms_upload_claim', 'lms_resource_copy_claim', 'provider_claim', 'mcp_private_import' ) as $guard ) {
			if ( array_key_exists( $guard, $meta ) ) {
				return self::invalid( 'item_file_claimed_version', 409 );
			}
		}
		if ( array_key_exists( 'file_trash_v1', $meta ) ) {
			return self::invalid( 'item_file_trash_marker_invalid', 409 );
		}
		return true;
	}

	/**
	 * Require an active rollback successor to remain ready and untrashed.
	 *
	 * @param object $successor Raw SELECT * item-version row with dynamic properties.
	 * @return true|WP_Error
	 */
	private function validate_replacement_successor_row( $successor ) {
		$metadata_check = $this->validate_version_metadata( $successor );
		if ( is_wp_error( $metadata_check ) ) {
			return $metadata_check;
		}
		if ( 'ready' !== strtolower( trim( (string) ( $successor->readiness_status ?? '' ) ) ) ) {
			return self::invalid( 'library_version_not_ready', 409 );
		}
		if ( array_key_exists( 'file_trash_v1', self::decode_version_meta( $successor->source_metadata ?? null ) ) ) {
			return self::invalid( 'item_file_trash_marker_invalid', 409 );
		}
		return true;
	}

	/**
	 * Validate an attached ordinary file before trashing and optionally check references.
	 *
	 * @param object $item Raw SELECT * item row with dynamic properties.
	 * @param object $version Raw SELECT * item-version row with dynamic properties.
	 * @param mixed  $check_references Truthy values request the media-service reference check.
	 * @return true|WP_Error
	 */
	private function validate_trashable_row( $item, $version, $check_references = false ) {
		$metadata_check = $this->validate_version_metadata( $version );
		if ( is_wp_error( $metadata_check ) ) {
			return $metadata_check;
		}
		if ( (int) ( $version->item_id ?? 0 ) < 1 || (int) ( $version->item_id ?? 0 ) !== (int) ( $item->id ?? 0 ) ) {
			return self::invalid( 'library_version_item_mismatch', 409 );
		}
		// A waiting edition is discarded by putting it in the trash (ADR-0209).
		if ( ! in_array( strtolower( trim( (string) ( $version->readiness_status ?? '' ) ) ), array( 'ready', Free_Library_Derived_Editions::WAITING ), true ) ) {
			return self::invalid( 'library_version_not_ready', 409 );
		}
		$source_type = strtolower( trim( (string) ( $version->source_type ?? '' ) ) );
		if ( ! in_array( $source_type, array( 'local_file', 'google_drive', 'media_library_id' ), true ) ) {
			return self::invalid( 'item_file_source_unsupported', 409 );
		}
		$source_value = trim( (string) ( $version->source_value ?? '' ) );
		if ( '' === $source_value || in_array( strtolower( $source_value ), array( '0', 'null', 'undefined' ), true ) ) {
			return self::invalid( 'library_version_source_required', 409 );
		}
		$role = strtolower( trim( (string) ( $version->version_role ?? 'main' ) ) );
		if ( ! in_array( $role, array( 'main', 'dub' ), true ) ) {
			return self::invalid( 'item_file_role_invalid', 409 );
		}
		$file_type = strtolower( trim( (string) ( $version->file_type ?? '' ) ) );
		if ( in_array( $file_type, array( 'subtitle', 'transcript', 'translated_document', 'text/vtt', 'application/x-subrip' ), true ) ) {
			return self::invalid( 'item_file_trash_format_unsupported', 409 );
		}
		$metadata = self::decode_version_meta( $version->source_metadata ?? null );
		foreach ( array( 'lms_claim', 'lms_upload_claim', 'lms_resource_copy_claim', 'provider_claim', 'mcp_private_import' ) as $guard ) {
			if ( array_key_exists( $guard, $metadata ) ) {
				return self::invalid( 'item_file_claimed_version', 409 );
			}
		}
		if ( array_key_exists( 'file_trash_v1', $metadata ) ) {
			return self::invalid( 'item_file_trash_marker_invalid', 409 );
		}
		if ( self::version_is_superseded( $version ) ) {
			return self::invalid( 'item_file_version_superseded', 409 );
		}
		if ( $check_references ) {
			return $this->assert_versions_deletable( array( (int) $version->id ), array() );
		}
		return true;
	}

	/**
	 * Validate a ready non-primary version before withdrawing it from readers.
	 *
	 * Deliberately no deletion-reference guard: withdrawal keeps the version
	 * ready, so course history and exact links keep resolving it.
	 *
	 * @param object $item Raw SELECT * item row with dynamic properties.
	 * @param object $version Raw SELECT * item-version row with dynamic properties.
	 * @return true|WP_Error
	 */
	private function validate_withdrawable_row( $item, $version ) {
		$base = $this->validate_reader_offer_row( $item, $version );
		if ( is_wp_error( $base ) ) {
			return $base;
		}
		if ( Free_Library_Version_Withdrawal::is_withdrawn( $version ) ) {
			return self::invalid( 'item_file_already_withdrawn', 409 );
		}
		if ( ! empty( $version->is_primary ) ) {
			return self::invalid( 'item_file_withdraw_primary', 409 );
		}
		if ( 'subtitle' === strtolower( trim( (string) ( $version->version_role ?? 'main' ) ) ) ) {
			return self::invalid( 'item_file_withdraw_role_unsupported', 409 );
		}
		$metadata = self::decode_version_meta( $version->source_metadata ?? null );
		foreach ( array( 'lms_claim', 'lms_upload_claim', 'lms_resource_copy_claim', 'provider_claim', 'mcp_private_import' ) as $guard ) {
			if ( array_key_exists( $guard, $metadata ) ) {
				return self::invalid( 'item_file_claimed_version', 409 );
			}
		}
		return true;
	}

	/**
	 * Validate a withdrawn ready version before offering it to readers again.
	 *
	 * Any present marker can be removed, so a damaged marker never strands a file.
	 *
	 * @param object $item Raw SELECT * item row with dynamic properties.
	 * @param object $version Raw SELECT * item-version row with dynamic properties.
	 * @return true|WP_Error
	 */
	private function validate_reinstatable_row( $item, $version ) {
		$base = $this->validate_reader_offer_row( $item, $version );
		if ( is_wp_error( $base ) ) {
			return $base;
		}
		if ( ! Free_Library_Version_Withdrawal::is_withdrawn( $version ) ) {
			return self::invalid( 'item_file_not_withdrawn', 409 );
		}
		// The statement of rights may have been taken back while the file was withdrawn.
		return $this->assert_rights_stated( $item, $version );
	}

	/**
	 * Refuse to offer readers a file that a program made while the item does not say by what right (ADR-0209).
	 *
	 * @param object $item Raw SELECT * item row with dynamic properties.
	 * @param object $version Version to be offered, or the one whose correction takes its place.
	 * @return true|WP_Error
	 */
	private function assert_rights_stated( $item, $version ) {
		$covered = Free_Library_Bibliography_Service::rights_cover( $version, $item->extra_data ?? null );
		if ( null === $covered ) {
			return self::invalid( 'item_file_database_unavailable', 500 );
		}
		return $covered ? true : self::invalid( 'item_file_rights_missing', 409 );
	}

	/**
	 * Shared metadata, item binding and readiness checks for withdraw and reinstate.
	 *
	 * @param object $item Raw SELECT * item row with dynamic properties.
	 * @param object $version Raw SELECT * item-version row with dynamic properties.
	 * @return true|WP_Error
	 */
	private function validate_reader_offer_row( $item, $version ) {
		$metadata_check = $this->validate_version_metadata( $version );
		if ( is_wp_error( $metadata_check ) ) {
			return $metadata_check;
		}
		if ( (int) ( $version->item_id ?? 0 ) < 1 || (int) ( $version->item_id ?? 0 ) !== (int) ( $item->id ?? 0 ) ) {
			return self::invalid( 'library_version_item_mismatch', 409 );
		}
		if ( 'ready' !== strtolower( trim( (string) ( $version->readiness_status ?? '' ) ) ) ) {
			return self::invalid( 'library_version_not_ready', 409 );
		}
		return true;
	}

	/**
	 * Validate exact schema-1 or schema-2 trash metadata and its row binding.
	 *
	 * @param object $version Raw SELECT * trashed version row with dynamic properties.
	 * @return ValidatedTrashMarker|WP_Error Validated marker or fail-closed error.
	 */
	private function validated_trash_marker( $version ) {
		$metadata_check = $this->validate_version_metadata( $version );
		if ( is_wp_error( $metadata_check ) ) {
			return $metadata_check;
		}
		$metadata = self::decode_version_meta( $version->source_metadata ?? null );
		return Free_Library_Item_File_Trash_State::validate_marker( $metadata['file_trash_v1'] ?? null, $version );
	}

	/**
	 * Decide whether restoring this version may make it primary.
	 *
	 * @param object               $item Raw SELECT * item row with dynamic properties.
	 * @param object               $version Raw SELECT * item-version row with dynamic properties.
	 * @param ValidatedTrashMarker $marker Validated trash marker.
	 * @return array{primary:bool,state:'ready'|'waiting'}|WP_Error
	 */
	private function restore_decision( $item, $version, $marker ) {
		$has_primary = $this->other_active_primary_exists( (int) $item->id, (int) $version->id );
		if ( is_wp_error( $has_primary ) ) {
			return $has_primary;
		}
		// Restoring never publishes: an edition that nobody published, or whose
		// item no longer says why it may be, waits again and is not the main file (ADR-0209).
		$records = Free_Library_Derived_Editions::of_files( array( $version ) );
		if ( null === $records ) {
			return self::invalid( 'item_file_database_unavailable', 500 );
		}
		$record  = $records[ (int) $version->id ] ?? null;
		$covered = null === $record || null !== Free_Library_Bibliography_Service::rights_from_extra( $item->extra_data ?? null );
		if ( null !== $record && (int) $record['version_id'] !== (int) $version->id ) {
			// A link to an edition of another item has no record of its own, so nobody could publish it here.
			if ( ! $covered ) {
				return self::invalid( 'item_file_rights_missing', 409 );
			}
		} elseif ( null !== $record && ( null === ( $record['published_at'] ?? null ) || ! $covered ) ) {
			return array(
				'primary' => false,
				'state'   => Free_Library_Derived_Editions::WAITING,
			);
		}
		return Free_Library_Item_File_Trash_State::restore_decision( (bool) $has_primary, $marker ) + array( 'state' => 'ready' );
	}

	/**
	 * Check whether another ready primary version exists for the item.
	 *
	 * @param mixed $item_id Item selector cast to an integer for the query.
	 * @param mixed $exclude_version_id Version selector excluded after integer casting.
	 * @return bool|WP_Error Whether another ready primary row exists, or a database error.
	 */
	private function other_active_primary_exists( $item_id, $exclude_version_id ) {
		global $wpdb;
		$versions_table = Free_Library_Database::instance()->get_table_name( 'item_versions' );
		try {
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table identifier comes from the canonical database map; item and version IDs are typed placeholders.
			$count = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$versions_table} WHERE item_id = %d AND id <> %d AND is_primary = %d AND readiness_status = %s",
					(int) $item_id,
					(int) $exclude_version_id,
					1,
					'ready'
				)
			);
			// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		} catch ( Throwable $error ) {
			return self::invalid( 'item_file_database_unavailable', 500 );
		}
		if ( false === $count || ! empty( $wpdb->last_error ) || ! is_numeric( $count ) ) {
			return self::invalid( 'item_file_database_unavailable', 500 );
		}
		return (int) $count > 0;
	}

	/**
	 * Check whether any annotation remains for a version.
	 * A row lock is requested only when $for_update is truthy.
	 *
	 * @param mixed $version_id Version selector cast to an integer for the query.
	 * @param mixed $for_update Truthiness controls whether the query appends FOR UPDATE.
	 * @return true|WP_Error True when no annotation row exists, otherwise an error.
	 */
	private function assert_no_annotations( $version_id, $for_update = false ) {
		global $wpdb;
		$annotations_table = Free_Library_Database::instance()->get_table_name( 'reading_annotations' );
		try {
			$lock_suffix = $for_update ? ' FOR UPDATE' : '';
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table identifiers come from the canonical database map; version ID is a typed placeholder.
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT id FROM {$annotations_table} WHERE version_id = %d ORDER BY id ASC LIMIT 1{$lock_suffix}", (int) $version_id ) );
		} catch ( Throwable $error ) {
			return self::invalid( 'item_file_annotation_check_failed', 503 );
		}
		if ( ! empty( $wpdb->last_error ) ) {
			return self::invalid( 'item_file_annotation_check_failed', 503 );
		}
		if ( $row ) {
			return self::invalid( 'item_file_annotations_block_purge', 409 );
		}
		return true;
	}

	/**
	 * Construct the bundled media service with storage initialization disabled.
	 *
	 * @return Free_Library_Media_Service|WP_Error
	 */
	private function media_service() {
		if ( ! class_exists( 'Free_Library_Media_Service' ) ) {
			return self::invalid( 'item_file_media_guard_unavailable', 503 );
		}
		try {
			$service = new Free_Library_Media_Service( false );
		} catch ( Throwable $error ) {
			return self::invalid( 'item_file_media_guard_unavailable', 503 );
		}
		return $service;
	}

	/**
	 * Delegate version and item deletion-reference checks to the media service.
	 *
	 * @param array<int,int> $version_ids Integer version targets assembled by this service.
	 * @param array<int,int> $item_ids Integer item targets assembled by this service.
	 * @return true|WP_Error
	 */
	private function assert_versions_deletable( $version_ids, $item_ids = array() ) {
		$media = $this->media_service();
		if ( is_wp_error( $media ) ) {
			return $media;
		}
		try {
			return $media->assert_versions_deletable( $version_ids, $item_ids );
		} catch ( Throwable $error ) {
			return self::invalid( 'item_file_media_guard_unavailable', 503 );
		}
	}

	/**
	 * Validate an unattached ready EPUB stage against actor ownership or editor access.
	 *
	 * Mirrors the PDF staged-row guards (ownership, readiness, role,
	 * source allow-list, LMS/private-import exclusion) with the EPUB
	 * file-type contract. The byte-level EPUB structural proof happens
	 * in materialize_epub, never here.
	 *
	 * @param object $staged Raw SELECT * item-version row with dynamic properties.
	 * @param mixed  $actor_id Actor selector cast by this method for ownership checks.
	 * @param bool   $audio    Ask for a recording in place of an EPUB; every other rule is the same.
	 * @return true|WP_Error
	 */
	private function validate_epub_staged_row( $staged, $actor_id, $audio = false ) {
		$metadata_check = $this->validate_version_metadata( $staged );
		if ( is_wp_error( $metadata_check ) ) {
			return $metadata_check;
		}
		if ( ! empty( $staged->source_version_id ) ) {
			return self::invalid( 'item_file_staged_lineage_conflict', 409 );
		}
		if ( (int) ( $staged->item_id ?? 0 ) !== 0 ) {
			return self::invalid( 'item_file_staged_attached', 409 );
		}
		if ( 'ready' !== strtolower( trim( (string) ( $staged->readiness_status ?? '' ) ) ) ) {
			return self::invalid( 'library_version_not_ready', 409 );
		}
		$file_type = strtolower( trim( (string) ( $staged->file_type ?? '' ) ) );
		if ( $audio ) {
			if ( '' === free_library_audio_format_for_version( $staged ) ) {
				return self::invalid( 'library_version_audio_required', 409 );
			}
		} elseif ( ! in_array( $file_type, array( 'epub', 'application/epub+zip', 'application/x-epub+zip' ), true ) ) {
			return self::invalid( 'library_version_epub_required', 409 );
		}
		if ( 'google_drive' !== strtolower( trim( (string) ( $staged->source_type ?? '' ) ) )
			&& 'local_file' !== strtolower( trim( (string) ( $staged->source_type ?? '' ) ) )
			&& 'media_library_id' !== strtolower( trim( (string) ( $staged->source_type ?? '' ) ) ) ) {
			return self::invalid( 'item_file_staged_source_unsupported', 409 );
		}
		$source_value = trim( (string) ( $staged->source_value ?? '' ) );
		if ( '' === $source_value || in_array( strtolower( $source_value ), array( '0', 'null', 'undefined' ), true ) ) {
			return self::invalid( 'library_version_source_required', 409 );
		}
		$role = strtolower( trim( (string) ( $staged->version_role ?? 'main' ) ) );
		if ( ! in_array( $role, array( 'main', 'dub' ), true ) ) {
			return self::invalid( 'item_file_staged_role_invalid', 409 );
		}
		// Actor-owned unattached stage: the uploader or a Library editor/admin.
		$owner = (int) ( $staged->author_id ?? 0 );
		if ( $owner !== (int) $actor_id && ! $this->actor_is_editor( (int) $actor_id ) ) {
			return self::invalid( 'item_file_staged_forbidden', 403 );
		}
		// Guard LMS/provider-claim imports: staged rows carrying LMS claim,
		// provider-claim, or private-import markers never enter the neutral
		// attach path. Existing gdrive-adopt/provider-claim remain the only
		// LMS-owned route.
		$meta = self::decode_version_meta( $staged->source_metadata ?? null );
		foreach ( array( 'lms_claim', 'lms_upload_claim', 'lms_resource_copy_claim', 'provider_claim', 'mcp_private_import' ) as $guard ) {
			if ( array_key_exists( $guard, $meta ) ) {
				return self::invalid( 'item_file_staged_claimed', 409 );
			}
		}
		if ( self::version_is_superseded( $staged ) ) {
			return self::invalid( 'item_file_version_superseded', 409 );
		}
		return true;
	}

	/**
	 * The checks an uploaded EPUB must pass before another command may attach it.
	 *
	 * @param object $staged   Raw version row.
	 * @param int    $actor_id Who attaches it.
	 * @return true|WP_Error
	 */
	public function check_staged_epub( $staged, $actor_id ) {
		return $this->validate_epub_staged_row( $staged, $actor_id );
	}

	/**
	 * The same checks for an uploaded recording.
	 *
	 * @param object $staged   Raw version row.
	 * @param int    $actor_id Who wants to attach it.
	 * @return true|WP_Error
	 */
	public function check_staged_audio( $staged, $actor_id ) {
		return $this->validate_epub_staged_row( $staged, $actor_id, true );
	}

	/**
	 * Lock the item's row for this transaction and repeat the right to edit it.
	 *
	 * @param int $item_id  Item.
	 * @param int $actor_id Who.
	 * @return array{item:object}|WP_Error
	 */
	public function authorize_item_locked( $item_id, $actor_id ) {
		return $this->authorize_locked( $item_id, $actor_id );
	}

	/**
	 * Best-effort removal of a materialized temporary file when its result marks the path as owned.
	 *
	 * @param mixed $materialized Raw materializer result checked for an owned path.
	 * @return void
	 */
	private function cleanup_temp( $materialized ) {
		if ( is_array( $materialized ) && ! empty( $materialized['own'] ) && ! empty( $materialized['path'] ) && is_file( $materialized['path'] ) ) {
			@unlink( $materialized['path'] );
		}
	}

	/**
	 * Read the predecessor ID from the selected replacement marker or marked version lineage.
	 *
	 * @param object|array<array-key,mixed> $successor Raw successor version row.
	 * @param mixed                         $format Exact 'epub' selects EPUB metadata; every other value selects PDF metadata.
	 * @return int Positive predecessor ID when found, or 0.
	 */
	private function replacement_predecessor_id( $successor, $format = 'pdf' ) {
		$meta = self::decode_version_meta( is_array( $successor ) ? ( $successor['source_metadata'] ?? null ) : ( $successor->source_metadata ?? null ) );
		$key  = $this->replacement_metadata_key( $format );
		if ( isset( $meta[ $key ] ) && is_array( $meta[ $key ] ) && isset( $meta[ $key ]['replaces'] ) ) {
			return max( 0, (int) $meta[ $key ]['replaces'] );
		}
		$via_lineage = (int) ( is_array( $successor ) ? ( $successor['source_version_id'] ?? 0 ) : ( $successor->source_version_id ?? 0 ) );
		if ( $via_lineage > 0 && isset( $meta[ $key ] ) && is_array( $meta[ $key ] ) ) {
			return $via_lineage;
		}
		return 0;
	}

	/**
	 * Check whether the selected replacement marker points to the supplied successor ID.
	 *
	 * @param object|array<array-key,mixed> $old Raw predecessor version row.
	 * @param mixed                         $successor_id Value cast to an integer for comparison.
	 * @param mixed                         $format Exact 'epub' selects EPUB metadata; every other value selects PDF metadata.
	 * @return bool Whether the marker points to the cast successor ID.
	 */
	private function version_replaced_by( $old, $successor_id, $format = 'pdf' ) {
		$meta = self::decode_version_meta( is_array( $old ) ? ( $old['source_metadata'] ?? null ) : ( $old->source_metadata ?? null ) );
		$key  = $this->replacement_metadata_key( $format );
		return isset( $meta[ $key ] ) && is_array( $meta[ $key ] )
			&& (int) ( $meta[ $key ]['replaced_by'] ?? 0 ) === (int) $successor_id;
	}

	/**
	 * Select the replacement metadata key, using the PDF key for every non-EPUB value.
	 *
	 * @param mixed $format Exact 'epub' selects the EPUB key; every other value selects the PDF key.
	 * @return 'epub_replacement'|'pdf_replacement' Metadata key.
	 */
	private function replacement_metadata_key( $format ) {
		return 'epub' === $format ? 'epub_replacement' : 'pdf_replacement';
	}

	/**
	 * Load the predecessor and require both replacement rows to use the selected format.
	 *
	 * @param object $successor Raw successor version row.
	 * @param int    $predecessor_id Predecessor ID extracted from marker metadata or lineage.
	 * @param mixed  $format Exact 'epub' selects EPUB file types; every other value selects PDF file types.
	 * @return true|WP_Error True when the item and format checks pass.
	 */
	private function validate_replacement_format_pair( $successor, $predecessor_id, $format ) {
		$predecessor = $this->load_version( $predecessor_id );
		if ( is_wp_error( $predecessor ) ) {
			return $predecessor;
		}
		if ( ! $predecessor ) {
			return self::invalid( 'library_version_not_found', 404 );
		}
		return $this->validate_replacement_format_rows( $successor, $predecessor, $format );
	}

	/**
	 * Require both raw version rows to belong to one item and use an allowed file type for the format.
	 *
	 * @param object $successor Raw successor version row.
	 * @param object $predecessor Raw predecessor version row.
	 * @param mixed  $format Exact 'epub' selects EPUB file types; every other value selects PDF file types.
	 * @return true|WP_Error True when the item and format checks pass.
	 */
	private function validate_replacement_format_rows( $successor, $predecessor, $format ) {
		if ( (int) ( $successor->item_id ?? 0 ) !== (int) ( $predecessor->item_id ?? 0 ) ) {
			return self::invalid( 'library_version_item_mismatch', 409 );
		}
		$successor_type   = strtolower( trim( (string) ( $successor->file_type ?? '' ) ) );
		$predecessor_type = strtolower( trim( (string) ( $predecessor->file_type ?? '' ) ) );
		$allowed_types    = 'epub' === $format
			? array( 'epub', 'application/epub+zip', 'application/x-epub+zip' )
			: array( 'pdf', 'application/pdf' );
		if ( ! in_array( $successor_type, $allowed_types, true ) || ! in_array( $predecessor_type, $allowed_types, true ) ) {
			return self::invalid( 'item_file_replacement_format_mismatch', 409 );
		}
		return true;
	}

	/**
	 * Build an editor-visible provider reference without exposing local paths, attachments, URLs, or video IDs.
	 *
	 * @param object $version Raw version row whose reference is being described.
	 * @return array{source_type:string,source_hash:string,google_drive_id?:string} Provider fields; Drive ID is added only for a non-empty Google Drive source value.
	 */
	private function provider_ref( $version ) {
		$ref = array(
			'source_type' => (string) ( $version->source_type ?? '' ),
			'source_hash' => (string) ( $version->source_hash ?? '' ),
		);
		if ( 'google_drive' === strtolower( trim( (string) ( $version->source_type ?? '' ) ) ) ) {
			$drive_id = trim( (string) ( $version->source_value ?? '' ) );
			if ( '' !== $drive_id ) {
				$ref['google_drive_id'] = $drive_id;
			}
		}
		return $ref;
	}

	/**
	 * Best-effort public cache invalidation after a successful command.
	 *
	 * Available callbacks run in order; an exception stops this helper and is not reported to the caller.
	 *
	 * @return void
	 */
	private function bump_caches() {
		if ( function_exists( 'free_library_bump_public_cache_version' ) ) {
			try {
				free_library_bump_public_cache_version();
			} catch ( Throwable $error ) {
				return;
			}
		}
	}

	/**
	 * Resolve editor access through the Library callback, falling back to user_can only when it is absent.
	 *
	 * Callback exceptions and missing authorization helpers deny editor access.
	 *
	 * @param int $actor_id Actor ID supplied to the authorization callback.
	 * @return bool Whether the active callback grants editor access.
	 */
	private function actor_is_editor( $actor_id ) {
		if ( function_exists( 'free_library_is_editor_or_admin' ) ) {
			try {
				return (bool) free_library_is_editor_or_admin( (int) $actor_id );
			} catch ( Throwable $error ) {
				return false;
			}
		}
		if ( function_exists( 'user_can' ) ) {
			try {
				return (bool) user_can( (int) $actor_id, 'edit_others_posts' );
			} catch ( Throwable $error ) {
				return false;
			}
		}
		return false;
	}

	// ------------------------------------------------------------------
	// Pure receipt helpers.
	// ------------------------------------------------------------------

	/**
	 * Keep only native positive integer values.
	 *
	 * @param mixed $value Raw value to validate.
	 * @return PositiveInteger|false
	 */
	private static function positive_integer( $value ) {
		if ( ! is_int( $value ) || $value < 1 ) {
			return false;
		}
		return $value;
	}

	/**
	 * Keep only printable ASCII idempotency keys of the accepted length.
	 *
	 * @param mixed $value Raw value to validate.
	 * @return string|WP_Error
	 */
	private static function idempotency_key( $value ) {
		if ( ! is_string( $value ) || 1 !== preg_match( '/^[\x20-\x7E]{16,128}$/', $value ) ) {
			return self::invalid( 'item_file_invalid_idempotency_key', 400 );
		}
		return $value;
	}

	/**
	 * Decode version metadata while preserving already-decoded fields.
	 *
	 * @param mixed $raw Stored JSON or already-decoded metadata.
	 * @return array<array-key,mixed>
	 */
	private static function decode_version_meta( $raw ) {
		if ( is_array( $raw ) ) {
			return $raw;
		}
		if ( null === $raw || '' === trim( (string) $raw ) ) {
			return array();
		}
		$decoded = json_decode( (string) $raw, true );
		if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $decoded ) ) {
			return array();
		}
		return $decoded;
	}

	/**
	 * Read one locked version row, distinguishing a database error from absence.
	 *
	 * @param string $versions_table Canonical versions table name.
	 * @param int    $version_id Exact version ID to lock.
	 * @return object|WP_Error|null Locked row, finite database error, or null when absent.
	 */
	private function locked_version_or_error( $versions_table, $version_id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table identifier comes from the canonical database map; the version ID is a typed placeholder.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$versions_table} WHERE id = %d FOR UPDATE", (int) $version_id ) );
		if ( ! empty( $wpdb->last_error ) ) {
			return self::invalid( 'item_file_database_unavailable', 500 );
		}
		return $row;
	}

	/**
	 * Refuse a version carrying an LMS, provider or private-import claim.
	 *
	 * @param array<array-key,mixed> $meta Decoded version metadata.
	 * @param string                 $code Existing finite error code for this path.
	 * @return true|WP_Error
	 */
	private static function assert_no_claim_markers( array $meta, $code ) {
		foreach ( array( 'lms_claim', 'lms_upload_claim', 'lms_resource_copy_claim', 'provider_claim', 'mcp_private_import' ) as $guard ) {
			if ( array_key_exists( $guard, $meta ) ) {
				return self::invalid( $code, 409 );
			}
		}
		return true;
	}

	/**
	 * Re-run the read-only receipt-capacity admission that execution applies.
	 *
	 * @param object $item Raw item row.
	 * @param string $idempotency_key Admitted idempotency key.
	 * @return true|WP_Error
	 */
	private static function assert_receipt_capacity_for_item( $item, $idempotency_key ) {
		$extra = Free_Library_Item_File_Receipt_Journal::decode_extra_data( $item->extra_data ?? null );
		if ( is_wp_error( $extra ) ) {
			return $extra;
		}
		return Free_Library_Item_File_Receipt_Journal::assert_receipt_capacity( $extra, $idempotency_key );
	}

	/**
	 * Build the existing file-command error envelope.
	 *
	 * @param string                 $code Existing finite error code.
	 * @param int                    $status Existing HTTP status.
	 * @param array<array-key,mixed> $data Additional operation-specific error data.
	 * @return WP_Error
	 */
	private static function invalid( $code, $status, $data = array() ) {
		$messages = array(
			'rest_item_not_found'                 => __( 'The item was not found.', 'free-library' ),
			'library_version_not_found'           => __( 'The media version was not found.', 'free-library' ),
			'library_staged_version_not_found'    => __( 'The staged file was not found.', 'free-library' ),
			'library_version_audio_required'      => __( 'The uploaded file is not a recording. Upload an MP3, M4A, M4B, Ogg, WAV or FLAC file.', 'free-library' ),
			'item_file_recording_not_replaceable' => __( 'A recording cannot be replaced in place. Add the new one beside it and move the old one to the trash.', 'free-library' ),
			'item_file_read_from_folder'          => __( 'This file is read from a folder on the server. Remove it and add another file instead.', 'free-library' ),
			'item_file_withdraw_primary'          => __( 'The primary file cannot be withdrawn from readers. Make another file primary first.', 'free-library' ),
			'item_file_withdraw_role_unsupported' => __( 'Subtitle files cannot be withdrawn from readers on their own.', 'free-library' ),
			'item_file_already_withdrawn'         => __( 'This file is already withdrawn from readers.', 'free-library' ),
			'item_file_not_withdrawn'             => __( 'This file is not withdrawn from readers.', 'free-library' ),
			'item_file_rights_missing'            => __( 'A program made this file. State by what right the Library may publish the work, then offer it again.', 'free-library' ),
		);
		$message  = $messages[ $code ] ?? __( 'The file command could not be completed.', 'free-library' );
		return new WP_Error( $code, $message, array_merge( array( 'status' => $status ), $data ) );
	}

	/**
	 * Report the current revision using the existing conflict envelope.
	 *
	 * @param mixed $current_revision Current revision, cast to integer.
	 * @return WP_Error
	 */
	private static function conflict( $current_revision ) {
		return new WP_Error(
			'item_revision_conflict',
			__( 'The item was changed by another editor.', 'free-library' ),
			array(
				'status'            => 409,
				'expected_revision' => (int) $current_revision,
			)
		);
	}
}

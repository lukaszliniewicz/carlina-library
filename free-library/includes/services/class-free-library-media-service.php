<?php
/**
 * Canonical media persistence, processing and retained deletion lifecycles.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/core/class-free-library-own-works.php';
require_once dirname( __DIR__ ) . '/core/class-free-library-derived-editions.php';
require_once dirname( __DIR__ ) . '/core/class-free-library-recording-parts.php';
if ( ! class_exists( 'Free_Library_Media_Storage_Migration' ) ) {
	require_once __DIR__ . '/class-free-library-media-storage-migration.php';
}
if ( ! class_exists( 'Free_Library_External_Media_Cleanup' ) ) {
	require_once __DIR__ . '/class-free-library-external-media-cleanup.php';
}

if ( ! class_exists( 'Free_Library_Version_Withdrawal' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-version-withdrawal.php';
}
if ( ! class_exists( 'Free_Library_Transaction_State' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-transaction-state.php';
}
if ( ! class_exists( 'Free_Library_Source_Link_Store' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-source-link-store.php';
}
if ( ! class_exists( 'Free_Library_Item_Input' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-item-input.php';
}
if ( ! class_exists( 'Free_Library_Files' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-files.php';
}

/**
 * Coordinate media operations while preserving their separate effect boundaries.
 *
 * @phpstan-type FLMediaRevisionIdentity array{
 *     item_id: int,
 *     expected_version_id: int,
 *     expected_source_hash: string,
 *     language_code: string,
 *     timeline_group: string,
 *     actor_user_id: int,
 *     actor_context: string,
 *     revision_key: string
 * }
 * @phpstan-type FLMediaRevisionUpload array{
 *     canonical_vtt: string,
 *     original_bytes: string,
 *     original_sha256: string,
 *     original_filename: string,
 *     declared_mime: string,
 *     source_hash: string
 * }
 * @phpstan-type FLMediaRevisionReceipt array{
 *     new_version_id: int,
 *     predecessor_version_id: int,
 *     old_source_hash: string,
 *     new_source_hash: string,
 *     language_code: string,
 *     timeline_group: string,
 *     revision_key: string,
 *     idempotent_replay: bool
 * }
 * @phpstan-type FLMediaSubtitleArchive array{
 *     schema_version: int,
 *     original_drive_id: string,
 *     canonical_drive_id: string,
 *     original_sha256: string,
 *     canonical_sha256: string,
 *     original_bytes: int,
 *     canonical_bytes: int,
 *     cue_count: int
 * }
 */
class Free_Library_Media_Service {

	const DELETE_PENDING_STATUS = 'pending_delete';

	/**
	 * Last finalized tombstone ID of the default retry batch.
	 *
	 * The oldest-first batch would otherwise be refilled by the same
	 * permanently deferred managed tombstones on every run.
	 */
	const FINALIZER_CURSOR_OPTION = 'free_library_media_finalizer_cursor';

	/** Maximum tombstones in one default retry batch. */
	const FINALIZER_BATCH_SIZE = 100;

	/**
	 * Versioned envelope key for durable Drive-backed subtitle archives.
	 * Stored under source_metadata['subtitle_archive']; every field is
	 * server-derived and never accepted from a client payload.
	 */
	const SUBTITLE_ARCHIVE_SCHEMA_VERSION = 1;

	/** Upper bound for any single Drive subtitle fetch or archive. */
	const SUBTITLE_DRIVE_BYTE_LIMIT = 2097152;

	/**
	 * Configured local storage owner.
	 *
	 * @var Free_Library_Local_Storage
	 */
	protected $local_storage;

	/**
	 * Construct the local storage owner with the requested initialization posture.
	 *
	 * @param bool $initialize_storage Whether to initialize local storage.
	 */
	public function __construct( $initialize_storage = true ) {
		if ( ! class_exists( 'Free_Library_Local_Storage' ) ) {
			require_once __DIR__ . '/class-free-library-local-storage.php';
		}
		$this->local_storage = new Free_Library_Local_Storage( (bool) $initialize_storage );
	}

	/**
	 * Check current authority for a staged claim or foreign reference.
	 *
	 * @param object    $existing Current checked version row.
	 * @param mixed     $item_id Candidate target item identity.
	 * @param int       $current_user Current WordPress principal.
	 * @param bool|null $lms_claim_allowed Per-operation finite override cache.
	 * @return true|WP_Error
	 */
	private function assert_version_claim_allowed( $existing, $item_id, $current_user, &$lms_claim_allowed = null ) {
		$metadata = json_decode( (string) ( $existing->source_metadata ?? '' ), true );
		if ( ( 0 === (int) $existing->item_id || (int) $existing->item_id !== (int) $item_id ) && is_array( $metadata ) && array_key_exists( 'lms_resource_copy_claim', $metadata ) ) {
			return new WP_Error( 'rest_forbidden_staged_version', __( 'You do not have permission to claim this staged file.', 'free-library' ), array( 'status' => 403 ) );
		}
		$is_staged            = 0 === (int) $existing->item_id;
		$is_foreign_staged    = $is_staged && ( $current_user <= 0 || (int) $existing->author_id !== (int) $current_user );
		$is_foreign_reference = (int) $existing->item_id > 0 && (int) $existing->item_id !== (int) $item_id;
		if ( ! $is_foreign_staged && ! $is_foreign_reference ) {
			return true;
		}

		// Editors retain the established Library bypass. They should not
		// need the optional LMS host merely to claim an ordinary version.
		// Yet not for the files of a work that somebody else keeps private.
		$kept = $is_foreign_reference && Free_Library_Own_Works::are_kept() && Free_Library_Own_Works::is_anothers( free_library_get_item_for_permissions( (int) $existing->item_id ), (int) $current_user );
		if ( ! $kept && free_library_is_editor_or_admin() ) {
			return true;
		}

		// The LMS operation is consulted only for the legacy manager escape
		// hatch. An absent, unhealthy, malformed, or denied authority is
		// deliberately indistinguishable from an ordinary authorization
		// failure at this boundary.
		if ( null === $lms_claim_allowed ) {
			$lms_claim_allowed = $this->is_lms_staged_media_claim_allowed( $current_user );
		}
		if ( $lms_claim_allowed ) {
			return true;
		}
		// To whoever may take the file of any other work, a refusal would say that there is one more.
		if ( $kept && free_library_is_editor_or_admin() ) {
			return new WP_Error( 'media_version_not_found', __( 'The requested media version no longer exists.', 'free-library' ), array( 'status' => 404 ) );
		}

		if ( $is_foreign_staged ) {
			return new WP_Error( 'rest_forbidden_staged_version', __( 'You do not have permission to claim this staged file.', 'free-library' ), array( 'status' => 403 ) );
		}
		return new WP_Error( 'rest_forbidden_version_reference', __( 'You do not have permission to link this media version.', 'free-library' ), array( 'status' => 403 ) );
	}

	/**
	 * Whether an uploaded file that belongs to no item yet can be attached. Reads only.
	 *
	 * @param object $existing Version row.
	 * @param bool   $private  Whether the item that takes it is private.
	 * @return true|WP_Error
	 */
	public function assert_staged_version_claimable( object $existing, bool $private ): true|WP_Error {
		if ( (int) $existing->item_id > 0 ) {
			return new WP_Error( 'rest_forbidden_version_reference', __( 'This media version belongs to another item.', 'free-library' ), array( 'status' => 403 ) );
		}
		if ( 'trashed' === (string) ( $existing->readiness_status ?? '' ) ) {
			return new WP_Error( 'media_version_trashed', __( 'Restore this file from trash before attaching it.', 'free-library' ), array( 'status' => 409 ) );
		}
		if ( self::DELETE_PENDING_STATUS === (string) ( $existing->readiness_status ?? '' ) ) {
			return new WP_Error( 'media_version_deletion_pending', __( 'This media version is already pending physical deletion and cannot be attached again.', 'free-library' ), array( 'status' => 409 ) );
		}
		$allowed = $this->assert_version_claim_allowed( $existing, 0, get_current_user_id() );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}
		return $private ? Free_Library_Media_Storage_Migration::assert_version_private_storage_safe( $existing ) : true;
	}

	/**
	 * Check the finite LMS manager override without exposing its envelope.
	 *
	 * @param mixed $user_id Explicit WordPress principal.
	 * @return bool
	 */
	private function is_lms_staged_media_claim_allowed( $user_id ) {
		if ( (int) $user_id < 1 || ! class_exists( 'Free_Library_LMS_Authoring_Adapter' ) ) {
			return false;
		}
		try {
			$decision = Free_Library_LMS_Authoring_Adapter::authorize_library_operation( 'lms_staged_media_claim', (int) $user_id );
		} catch ( Throwable $error ) {
			return false;
		}
		$keys = array_keys( $decision );
		sort( $keys );
		$expected = array( 'action', 'contract_version', 'decision', 'reason', 'source' );
		if ( $keys !== $expected ) {
			return false;
		}
		return 'allow' === $decision['decision']
			&& 'legacy_global_lms_authoring' === $decision['reason']
			&& 'lms_staged_media_claim' === $decision['action']
			&& 1 === $decision['contract_version']
			&& 'gateway' === ( $decision['source'] ?? null );
	}

	/**
	 * Keep database diagnostics out of the finite attachment error contract.
	 *
	 * @param mixed $item_id Target identity for the finite error.
	 * @param bool  $reference Whether this is the reference error family.
	 * @return WP_Error
	 */
	private function media_version_persistence_error( $item_id, $reference = false ) {
		if ( $reference ) {
			return new WP_Error( 'media_reference_save_failed', __( 'The linked media reference could not be saved.', 'free-library' ), array( 'status' => 500 ) );
		}
		return new WP_Error(
			'media_version_save_failed',
			__( 'The media version could not be saved.', 'free-library' ),
			array(
				'status'  => 500,
				'item_id' => (int) $item_id,
			)
		);
	}

	/**
	 * Run one database operation with scoped error suppression and fresh diagnostics.
	 *
	 * @param callable(): mixed $operation One native database operation.
	 * @param mixed             $item_id Target identity for finite failures.
	 * @param bool              $reference Whether to use the reference error family.
	 * @return mixed Native result or finite failure; each caller admits its own envelope.
	 */
	private function checked_media_database_operation( $operation, $item_id, $reference = false ) {
		global $wpdb;
		$database             = $wpdb;
		$previous_suppression = $database->suppress_errors( true );
		try {
			if ( ( $GLOBALS['wpdb'] ?? null ) !== $database ) {
				return $this->media_version_persistence_error( $item_id, $reference );
			}
			$database->last_error = '';
			$result               = $operation();
			$error                = $this->current_media_database_error( $database );
			if ( ( $GLOBALS['wpdb'] ?? null ) !== $database || is_wp_error( $result ) || '' !== $error ) {
				return $this->media_version_persistence_error( $item_id, $reference );
			}
			return $result;
		} catch ( Throwable $error ) {
			return $this->media_version_persistence_error( $item_id, $reference );
		} finally {
			$database->suppress_errors( $previous_suppression );
		}
	}

	/**
	 * Observe the fresh native diagnostic after a database operation.
	 *
	 * @param wpdb $database Current media database connection.
	 * @return string|null Native diagnostic, or an inadmissible diagnostic cell.
	 * @phpstan-impure The preceding callback or native query changes this public cell.
	 */
	private function current_media_database_error( $database ): ?string {
		$properties = get_object_vars( $database );
		$error      = $properties['last_error'] ?? null;
		return is_string( $error ) ? $error : null;
	}

	/**
	 * Accept only canonical nonnegative database integer representations.
	 *
	 * @param mixed $value Untrusted database cell.
	 * @return bool
	 */
	private function is_media_database_integer( $value ) {
		return ( is_int( $value ) && $value >= 0 )
			|| ( is_string( $value ) && preg_match( '/^(?:0|[1-9][0-9]*)$/D', $value ) && (string) (int) $value === $value );
	}

	/**
	 * A single current SELECT must prove one well-formed row or clean absence.
	 *
	 * @param callable(): mixed   $operation One current native row query.
	 * @param mixed               $item_id Target identity for finite failures.
	 * @param array<string,mixed> $expected Exact fields required by the caller.
	 * @param bool                $version_row Whether to check the version row envelope.
	 * @param bool                $reference Whether to use the reference error family.
	 * @return stdClass|null|WP_Error
	 */
	private function checked_media_row_read( $operation, $item_id, $expected = array(), $version_row = true, $reference = false ) {
		global $wpdb;
		$result = $this->checked_media_database_operation( $operation, $item_id, $reference );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( ! is_int( $result ) || $result < 0 || $result > 1 || ! is_array( $wpdb->last_result ) || count( $wpdb->last_result ) !== $result ) {
			return $this->media_version_persistence_error( $item_id, $reference );
		}
		if ( 0 === $result ) {
			return null;
		}
		$row = reset( $wpdb->last_result );
		if ( ! is_object( $row ) || stdClass::class !== get_class( $row ) ) {
			return $this->media_version_persistence_error( $item_id, $reference );
		}
		foreach ( $version_row ? array( 'id', 'item_id', 'author_id' ) : array( 'id' ) as $field ) {
			if ( ! property_exists( $row, $field ) || ! $this->is_media_database_integer( $row->$field ) || ( 'id' === $field && (int) $row->$field < 1 ) ) {
				return $this->media_version_persistence_error( $item_id, $reference );
			}
		}
		if ( $version_row ) {
			foreach ( array( 'file_type', 'source_type', 'source_value', 'is_encrypted', 'original_filename', 'language_code', 'variant_label', 'version_role', 'is_primary', 'timeline_group', 'source_version_id', 'source_metadata', 'readiness_status', 'playback_compatible', 'provider_managed', 'source_hash' ) as $field ) {
				if ( ! property_exists( $row, $field ) || ( null !== $row->$field && ! is_scalar( $row->$field ) ) ) {
					return $this->media_version_persistence_error( $item_id, $reference );
				}
			}
		}
		if ( $version_row && property_exists( $row, 'source_version_id' ) && null !== $row->source_version_id && ! $this->is_media_database_integer( $row->source_version_id ) ) {
			return $this->media_version_persistence_error( $item_id, $reference );
		}
		foreach ( $expected as $field => $value ) {
			if ( ! property_exists( $row, $field ) || ! $this->media_database_value_matches( $row->$field, $value ) ) {
				return $this->media_version_persistence_error( $item_id, $reference );
			}
		}
		return $row;
	}

	/**
	 * NULL and strings stay exact; integers permit canonical wpdb digit strings.
	 *
	 * @param mixed $actual Observed raw database cell.
	 * @param mixed $expected Intended value for exact comparison.
	 * @return bool
	 */
	private function media_database_value_matches( $actual, $expected ) {
		if ( is_int( $expected ) ) {
			return $this->is_media_database_integer( $actual ) && (int) $actual === $expected;
		}
		return $actual === $expected;
	}

	/**
	 * A clean affected count is necessary; current exact field readback is decisive.
	 *
	 * @param string              $table Plugin-owned versions table.
	 * @param array<string,mixed> $data Constructed fields to persist and re-read.
	 * @param int|null            $version_id Existing version identity, or null for insertion.
	 * @param mixed               $item_id Target identity for finite failures.
	 * @param bool                $reference Whether to use the reference error family.
	 * @return int|WP_Error
	 */
	private function checked_media_version_write( $table, $data, $version_id, $item_id, $reference = false ) {
		global $wpdb;
		$insert = null === $version_id;
		$result = $this->checked_media_database_operation(
			function () use ( $wpdb, $table, $data, $version_id, $insert ) {
				if ( $insert ) {
						$wpdb->insert_id = 0;
						return $wpdb->insert( $table, $data );
				}
				return $wpdb->update( $table, $data, array( 'id' => $version_id ) );
			},
			$item_id,
			$reference
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( ! is_int( $result ) || ( $insert ? 1 !== $result : ( 0 !== $result && 1 !== $result ) ) ) {
			return $this->media_version_persistence_error( $item_id, $reference );
		}
		if ( $insert ) {
			if ( ! $this->is_media_database_integer( $wpdb->insert_id ) || (int) $wpdb->insert_id < 1 ) {
				return $this->media_version_persistence_error( $item_id, $reference );
			}
			$version_id = (int) $wpdb->insert_id;
		}
		$readback = $this->checked_media_row_read(
			function () use ( $wpdb, $table, $version_id ) {
				return $wpdb->query( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d FOR UPDATE', $table, $version_id ) );
			},
			$item_id,
			array_merge( $data, array( 'id' => $version_id ) ),
			true,
			$reference
		);
		if ( is_wp_error( $readback ) ) {
			return $readback;
		}
		return null === $readback ? $this->media_version_persistence_error( $item_id, $reference ) : $version_id;
	}

	/**
	 * Require current content authority for supplied and canonical item owners.
	 *
	 * Version locks already retain their owning identities. Current item locks
	 * retain policy inputs through the caller's write. This preserves existing
	 * target/version ordering; it does not promise universal deadlock freedom.
	 * Global LMS claim authority never grants access to private Library content.
	 *
	 * @param string            $items Canonical item table.
	 * @param array<int,object> $versions Held supplied and canonical version rows.
	 * @param int               $target_id Target item identifier for finite errors.
	 * @param int               $actor_id Current explicit WordPress principal.
	 * @return true|WP_Error Proven authority or a finite refusal.
	 */
	private function assert_cross_reference_content_allowed( string $items, array $versions, int $target_id, int $actor_id ): true|WP_Error {
		global $wpdb;
		$ids = array_values( array_unique( array_map( static fn( object $version ): int => (int) $version->item_id, $versions ) ) );
		sort( $ids, SORT_NUMERIC );
		foreach ( $ids as $id ) {
			if ( $id < 1 || $actor_id < 1 || get_current_user_id() !== $actor_id || true !== Free_Library_Transaction_State::is_active( $wpdb ) ) {
				return $this->media_version_persistence_error( $target_id, true );
			}
			$item = $this->checked_media_row_read(
				static function () use ( $wpdb, $items, $id ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The current policy row must remain locked; a cached read cannot prove this boundary.
					return $wpdb->query( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d LOCK IN SHARE MODE', $items, $id ) );
				},
				$target_id,
				array( 'id' => $id ),
				false,
				true
			);
			if ( is_wp_error( $item ) ) {
				return $item;
			}
			if ( null === $item ) {
				return new WP_Error( 'media_reference_source_changed', __( 'The media source changed before it could be linked. Please try again.', 'free-library' ), array( 'status' => 409 ) );
			}
			if ( ! property_exists( $item, 'author_id' ) || ! $this->is_media_database_integer( $item->author_id ) ) {
				return $this->media_version_persistence_error( $target_id, true );
			}
			foreach ( array( 'visibility', 'access_level', 'sharing_token', 'extra_data', 'lms_mode' ) as $field ) {
				if ( ! property_exists( $item, $field ) || ( null !== $item->$field && ! is_scalar( $item->$field ) ) || ( in_array( $field, array( 'visibility', 'access_level' ), true ) && ! is_string( $item->$field ) ) ) {
					return $this->media_version_persistence_error( $target_id, true );
				}
			}
			if ( true !== Free_Library_Transaction_State::is_active( $wpdb ) ) {
				return $this->media_version_persistence_error( $target_id, true );
			}
			$decision = $this->checked_media_database_operation( fn(): mixed => $this->cross_reference_policy_decision( $item ), $target_id, true );
			if ( is_wp_error( $decision ) ) {
				return $decision;
			}
			if ( get_current_user_id() !== $actor_id || true !== Free_Library_Transaction_State::is_active( $wpdb ) || ! is_array( $decision ) || 1 !== ( $decision['schema_version'] ?? null ) || 'content.read' !== ( $decision['operation'] ?? null ) || 'item' !== ( $decision['subject']['kind'] ?? null ) || ( $decision['subject']['id'] ?? null ) !== $id || 'wp_user' !== ( $decision['principal']['kind'] ?? null ) || 'canonical_policy_service.item_access' !== ( $decision['authority'] ?? null ) || ! is_bool( $decision['allowed'] ?? null ) ) {
				return $this->media_version_persistence_error( $target_id, true );
			}
			if ( ! $decision['allowed'] ) {
				return new WP_Error( 'rest_forbidden_version_reference', __( 'You do not have permission to link this media version.', 'free-library' ), array( 'status' => 403 ) );
			}
		}
		return true;
	}

	/**
	 * Observe the current policy envelope before trusting its declared return type.
	 *
	 * @phpstan-impure
	 * @param object $item Locked current item.
	 * @return mixed Untrusted policy result.
	 */
	private function cross_reference_policy_decision( object $item ): mixed {
		return Free_Library_Policy_Service::decide_item_content_read( $item );
	}

	/**
	 * Link one currently attached foreign version using a short database scope.
	 *
	 * Reprove current row facts and passive authority under current locks. Borrowed
	 * SQL stays caller-owned, including rollback responsibility. Owned completion
	 * requires exact native controls and idle proof; uncertain completion never
	 * becomes a persistence claim. The canonical hint is one-hop identity only,
	 * not a snapshot grant, and retained trashed canonical predecessors are valid.
	 * This operation performs no provider, filesystem, cache or subtitle byte conversion.
	 *
	 * @param int                 $item_id Current target item identifier.
	 * @param int                 $version_id Supplied attached version identifier.
	 * @param array<string,mixed> $payload Raw version payload.
	 * @param int                 $canonical_hint Preliminary validated one-hop identity.
	 * @param int                 $expected_actor Original WordPress principal from batch admission.
	 * @return int|WP_Error Saved reference identifier or a finite failure.
	 */
	private function save_cross_item_reference( int $item_id, int $version_id, array $payload, int $canonical_hint, int $expected_actor ): int|WP_Error {
		global $wpdb;
		$database   = $wpdb;
		$owned      = false;
		$started    = false;
		$committing = false;
		$result     = $this->media_version_persistence_error( $item_id, true );
		$previous   = $database->suppress_errors( true );
		$scope      = static function () use ( $database, $expected_actor ): bool {
			return ( $GLOBALS['wpdb'] ?? null ) === $database
				&& get_current_user_id() === $expected_actor
				&& ( $GLOBALS['wpdb'] ?? null ) === $database;
		};
		$active     = static function () use ( $database, $scope ): bool {
			return $scope() && true === Free_Library_Transaction_State::is_active( $database ) && $scope();
		};
		$unknown    = static function (): WP_Error {
			return new WP_Error(
				'media_reference_save_failed',
				__( 'The linked media reference could not be saved.', 'free-library' ),
				array(
					'status'              => 500,
					'transaction_outcome' => 'unknown',
				)
			);
		};
		$changed    = static function (): WP_Error {
			return new WP_Error( 'media_reference_source_changed', __( 'The media source changed before it could be linked. Please try again.', 'free-library' ), array( 'status' => 409 ) );
		};
		$missing    = static function (): WP_Error {
			return new WP_Error( 'media_version_not_found', __( 'The requested media version no longer exists.', 'free-library' ), array( 'status' => 404 ) );
		};
		try {
			do {
				if ( ! $scope() ) {
					break;
				}
				$initial = Free_Library_Transaction_State::is_active( $database );
				if ( ! $scope() || null === $initial ) {
					break;
				}
				$db       = Free_Library_Database::instance();
				$items    = $db->get_table_name( 'items' );
				$versions = $db->get_table_name( 'item_versions' );
				foreach ( array( $items, $versions ) as $table ) {
					if ( ! $scope() || ! is_string( $table ) || '' === $table ) {
						break 2;
					}
					$engine = $this->checked_media_database_operation(
						static function () use ( $database, $table ) {
							$database->last_result = array();
							$count                 = $database->query( $database->prepare( 'SELECT TABLE_NAME AS table_name,ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND CAST(TABLE_NAME AS BINARY)=CAST(%s AS BINARY) LIMIT 2', $table ) );
							return array( $count, $database->last_result );
						},
						$item_id,
						true
					);
					if ( ! $scope() || ! is_array( $engine ) || array( 0, 1 ) !== array_keys( $engine ) || 1 !== $engine[0] || ! is_array( $engine[1] ) || array( 0 ) !== array_keys( $engine[1] ) || ! $engine[1][0] instanceof stdClass || stdClass::class !== get_class( $engine[1][0] ) || array(
						'table_name' => $table,
						'engine'     => 'InnoDB',
					) !== get_object_vars( $engine[1][0] ) ) {
						break 2;
					}
				}
				if ( false === $initial ) {
					// Intent precedes START so a lost start acknowledgement is contained.
					$owned = true;
					if ( ! $this->media_reference_control( $database, 'start' ) || ! $active() ) {
						break;
					}
					$started = true;
				}
				if ( ! $active() ) {
					break;
				}
				$target = $this->checked_media_row_read(
					static function () use ( $database, $items, $item_id ) {
						return $database->query( $database->prepare( 'SELECT id,visibility,language_code,extra_data FROM %i WHERE id = %d FOR UPDATE', $items, $item_id ) );
					},
					$item_id,
					array( 'id' => $item_id ),
					false,
					true
				);
				if ( ! $active() ) {
					break;
				}
				if ( is_wp_error( $target ) ) {
					$result = $target;
					break;
				}
				if ( null === $target ) {
					$result = new WP_Error( 'rest_item_not_found', __( 'Invalid item ID for media attachment.', 'free-library' ), array( 'status' => 404 ) );
					break;
				}
				if ( ! property_exists( $target, 'visibility' ) || ! is_string( $target->visibility ) || ! property_exists( $target, 'language_code' ) || ( null !== $target->language_code && ! is_string( $target->language_code ) ) ) {
					break;
				}
				$ids = array_values( array_unique( array( $version_id, $canonical_hint ) ) );
				sort( $ids, SORT_NUMERIC );
				$locked = array();
				foreach ( $ids as $id ) {
					if ( $id < 1 || ! $active() ) {
						break 2;
					}
					$row = $this->checked_media_row_read(
						static function () use ( $database, $versions, $id ) {
							return $database->query( $database->prepare( 'SELECT * FROM %i WHERE id = %d FOR UPDATE', $versions, $id ) );
						},
						$item_id,
						array( 'id' => $id ),
						true,
						true
					);
					if ( ! $active() ) {
						break 2;
					}
					if ( is_wp_error( $row ) || null === $row ) {
						$result = is_wp_error( $row ) ? $row : $missing();
						break 2;
					}
					$locked[ $id ] = $row;
				}
				$source    = $locked[ $version_id ];
				$canonical = $locked[ $canonical_hint ];
				if ( (int) $source->item_id < 1 || (int) $source->item_id === $item_id || ( ! empty( $source->source_version_id ) ? (int) $source->source_version_id : (int) $source->id ) !== $canonical_hint || (int) $canonical->item_id < 1 ) {
					$result = $changed();
					break;
				}
				if ( 'trashed' === (string) $source->readiness_status ) {
					$result = new WP_Error( 'media_version_trashed', __( 'Restore this file from trash before attaching it.', 'free-library' ), array( 'status' => 409 ) );
					break;
				}
				// A copy would not be hidden with its original once that is published elsewhere (ADR-0209).
				if ( Free_Library_Derived_Editions::WAITING === (string) $source->readiness_status || Free_Library_Derived_Editions::WAITING === (string) $canonical->readiness_status ) {
					$result = new WP_Error( 'media_version_waiting', __( 'This edition is waiting to be published. Publish it before linking it.', 'free-library' ), array( 'status' => 409 ) );
					break;
				}
				if ( Free_Library_Version_Withdrawal::is_withdrawn( $source ) || Free_Library_Version_Withdrawal::is_withdrawn( $canonical ) ) {
					$result = new WP_Error( 'media_version_withdrawn', __( 'This file is withdrawn from readers. Offer it to readers again before linking it.', 'free-library' ), array( 'status' => 409 ) );
					break;
				}
				$covered = Free_Library_Bibliography_Service::rights_cover( $source, $target->extra_data ?? null );
				if ( null === $covered || ! $active() ) {
					break;
				}
				if ( ! $covered ) {
					$result = new WP_Error( 'media_version_rights_missing', __( 'A program made this file. State at this item by what right the Library may publish the work, then link the file.', 'free-library' ), array( 'status' => 409 ) );
					break;
				}
				if ( self::DELETE_PENDING_STATUS === (string) $source->readiness_status || self::DELETE_PENDING_STATUS === (string) $canonical->readiness_status ) {
					$result = new WP_Error( 'media_version_deletion_pending', __( 'This media version is already pending physical deletion and cannot be attached again.', 'free-library' ), array( 'status' => 409 ) );
					break;
				}
				// A source link belongs to one version, so a copy of this row would have nothing to read.
				if ( 'source_object' === $source->source_type || 'source_object' === $canonical->source_type ) {
					$result = new WP_Error( 'media_version_linked_file', __( 'A file that is read from a source cannot be copied to another item.', 'free-library' ), array( 'status' => 409 ) );
					break;
				}
				// The copy of a recording would be its first file alone, and that of a later file a book that begins in the middle.
				$copied     = array( (int) $source->id, (int) $canonical->id );
				$with_parts = Free_Library_Recording_Parts::with_parts( $copied );
				if ( null === $with_parts ) {
					$result = $changed();
					break;
				}
				if ( array_diff( $with_parts, $copied ) || Free_Library_Recording_Parts::PART === $source->readiness_status || Free_Library_Recording_Parts::PART === $canonical->readiness_status ) {
					$result = new WP_Error( 'media_version_of_several_files', __( 'A recording of several files cannot be copied to another item.', 'free-library' ), array( 'status' => 409 ) );
					break;
				}
				$actor             = get_current_user_id();
				$lms_claim_allowed = null;
				if ( ! $active() ) {
					break;
				}
				$authority = $this->assert_version_claim_allowed( $source, $item_id, $actor, $lms_claim_allowed );
				if ( ! $active() || get_current_user_id() !== $actor ) {
					break;
				}
				if ( is_wp_error( $authority ) ) {
					$result = $authority;
					break;
				}
				$content = $this->assert_cross_reference_content_allowed( $items, array( $source, $canonical ), $item_id, $actor );
				if ( is_wp_error( $content ) ) {
					$result = $content;
					break;
				}
				if ( 'private' === $target->visibility ) {
					$guard = Free_Library_Media_Storage_Migration::assert_version_private_storage_safe( $source );
					if ( ! $active() || get_current_user_id() !== $actor ) {
						break;
					}
					if ( is_wp_error( $guard ) ) {
						$result = $guard;
						break;
					}
				}
				$language_present = array_key_exists( 'language_code', $payload );
				$language_input   = '';
				if ( array_key_exists( 'language_code', $payload ) && is_scalar( $payload['language_code'] ) && '' !== trim( (string) $payload['language_code'] ) ) {
					$language_input = $payload['language_code'];
				}
				$language = $language_present
					? ( '' !== (string) $language_input ? free_library_normalize_language_code( $language_input, 'und' ) : free_library_normalize_language_code( $target->language_code ?? '', 'und' ) )
					: free_library_normalize_language_code( $source->language_code ?? '', 'und' );
				if ( array_key_exists( 'version_role', $payload ) ) {
					$role = $payload['version_role'];
				} else {
					$role = $source->version_role;
					if ( ! is_string( $role ) || ! in_array( $role, array( 'main', 'dub', 'subtitle', 'transcript', 'translated_document' ), true ) ) {
						$result = $changed();
						break;
					}
				}
				$timeline = isset( $payload['timeline_group'] ) ? sanitize_key( $payload['timeline_group'] ) : sanitize_key( $source->timeline_group ?? 'original' );
				$timeline = $timeline ? $timeline : 'original';
				if ( ! $active() || get_current_user_id() !== $actor ) {
					break;
				}
				$reference = $this->checked_media_row_read(
					static function () use ( $database, $versions, $item_id, $canonical_hint, $role, $language, $timeline ) {
						return $database->query( $database->prepare( 'SELECT * FROM %i WHERE item_id = %d AND source_version_id = %d AND version_role = %s AND language_code = %s AND timeline_group = %s ORDER BY id ASC LIMIT 1 FOR UPDATE', $versions, $item_id, $canonical_hint, $role, $language, $timeline ) );
					},
					$item_id,
					array(
						'item_id'           => $item_id,
						'source_version_id' => $canonical_hint,
						'version_role'      => $role,
						'language_code'     => $language,
						'timeline_group'    => $timeline,
					),
					true,
					true
				);
				if ( ! $active() || get_current_user_id() !== $actor ) {
					break;
				}
				if ( is_wp_error( $reference ) ) {
					$result = $reference;
					break;
				}
				$data = array(
					'item_id'             => $item_id,
					'author_id'           => $actor,
					'file_type'           => (string) $source->file_type,
					'source_type'         => (string) $source->source_type,
					'source_value'        => (string) $source->source_value,
					'is_encrypted'        => (int) $source->is_encrypted,
					'original_filename'   => (string) $source->original_filename,
					'language_code'       => $language,
					'variant_label'       => isset( $payload['variant_label'] ) ? sanitize_text_field( $payload['variant_label'] ) : (string) $source->variant_label,
					'version_role'        => $role,
					'is_primary'          => ! empty( $payload['is_primary'] ) ? 1 : 0,
					'timeline_group'      => $timeline,
					'source_version_id'   => $canonical_hint,
					'source_metadata'     => $source->source_metadata,
					'readiness_status'    => in_array( $source->readiness_status ?? 'ready', array( 'pending', 'processing', 'ready', 'failed', 'quarantined', 'draft', 'superseded' ), true ) ? $source->readiness_status : 'pending',
					'playback_compatible' => (int) ( $source->playback_compatible ?? 0 ),
					'provider_managed'    => 0,
					'source_hash'         => ! empty( $source->source_hash ) ? $source->source_hash : hash( 'sha256', (string) $source->source_type . ':' . (string) $source->source_value ),
				);
				if ( null === $reference ) {
					$data['date_created'] = current_time( 'mysql' );
				}
				if ( ! $active() || get_current_user_id() !== $actor ) {
					break;
				}
				if ( 'subtitle' === $role && 'ready' === $data['readiness_status'] ) {
					$available = $this->assert_reference_subtitle_track_available( $database, $versions, $item_id, $language, $timeline, null === $reference ? 0 : (int) $reference->id );
					if ( ! $active() ) {
						break;
					}
					if ( is_wp_error( $available ) ) {
						$result = $available;
						break;
					}
				}
				$saved = $this->checked_media_version_write( $versions, $data, null === $reference ? null : (int) $reference->id, $item_id, true );
				if ( ! $active() || get_current_user_id() !== $actor ) {
					break;
				}
				if ( is_wp_error( $saved ) ) {
					$result = $saved;
					break;
				}
				if ( $saved > 0 ) {
					if ( 'subtitle' === $data['version_role'] && 'ready' === $data['readiness_status'] ) {
						$completion = $this->assert_reference_subtitle_track_available( $database, $versions, $item_id, $language, $timeline, $saved );
						if ( ! $active() ) {
							break;
						}
						if ( is_wp_error( $completion ) ) {
							$result = $completion;
							break;
						}
					}
					$result = $saved;
				}
			} while ( false );
			if ( is_int( $result ) && $owned ) {
				if ( ! $active() ) {
					$result = $this->media_version_persistence_error( $item_id, true );
				} else {
					$committing = true;
					if ( ! $this->media_reference_control( $database, 'commit' ) || ! $scope() || false !== Free_Library_Transaction_State::is_active( $database ) || ! $scope() ) {
						$result = $unknown();
					} else {
						$owned = false;
					}
				}
			}
		} catch ( Throwable $error ) {
			$result = $this->media_version_persistence_error( $item_id, true );
		} finally {
			if ( $owned && is_wp_error( $result ) ) {
				$state = Free_Library_Transaction_State::is_active( $database );
				if ( true === $state ) {
					if ( ! $this->media_reference_control( $database, 'rollback' ) || false !== Free_Library_Transaction_State::is_active( $database ) ) {
						$result = $unknown();
					}
				} elseif ( null === $state || $started || $committing ) {
					$result = $unknown();
				}
				if ( $committing ) {
					$result = $unknown();
				}
			}
			$database->suppress_errors( $previous );
		}
		return $result;
	}

	/**
	 * Admit a subtitle reference only when its effective track is unoccupied.
	 *
	 * Attachment does not authorize retirement of ready versions that may remain
	 * pinned by immutable course snapshots. Existing references may keep their ID.
	 * The caller owns its transaction and rechecks its original principal/driver.
	 *
	 * @param wpdb   $database Original reference connection.
	 * @param string $versions Current version table.
	 * @param int    $item_id Positive target item identifier.
	 * @param string $language Effective normalized source or payload language.
	 * @param string $timeline Effective normalized source or payload timeline.
	 * @param int    $keep_id Existing/saved reference; zero before a new insert.
	 * @return true|WP_Error Current absence or a finite conflict/failure.
	 */
	private function assert_reference_subtitle_track_available( $database, string $versions, int $item_id, string $language, string $timeline, int $keep_id ): true|WP_Error {
		$competitor = $this->checked_media_row_read(
			static function () use ( $database, $versions, $item_id, $language, $timeline, $keep_id ) {
				return $database->query( $database->prepare( "SELECT id FROM %i WHERE item_id = %d AND version_role = 'subtitle' AND language_code = %s AND timeline_group = %s AND readiness_status = 'ready' AND id <> %d LIMIT 1 FOR UPDATE", $versions, $item_id, $language, $timeline, $keep_id ) );
			},
			$item_id,
			array(),
			false,
			true
		);
		if ( is_wp_error( $competitor ) ) {
			return $competitor;
		}
		if ( null !== $competitor ) {
			return new WP_Error( 'media_reference_subtitle_track_conflict', __( 'This item already has a ready subtitle for that language and timeline. Review the existing track before attaching another.', 'free-library' ), array( 'status' => 409 ) );
		}
		return true;
	}

	/**
	 * Execute only one finite media transaction control with exact native zero.
	 *
	 * Diagnostics are captured on the original connection before any passive probe.
	 * Neither a successful write count nor the deletion helper's zero-or-one
	 * acknowledgement is a valid control acknowledgement here.
	 *
	 * @param wpdb   $database Original media connection, including detached rollback.
	 * @param string $command Finite local start/commit/rollback selection.
	 */
	private function media_reference_control( $database, string $command ): bool {
		$previous_suppression = $database->suppress_errors( true );
		try {
			$database->last_error = '';
			$result               = match ( $command ) {
				'start' => $database->query( 'START TRANSACTION' ),
				'commit' => $database->query( 'COMMIT AND NO CHAIN NO RELEASE' ),
				'rollback' => $database->query( 'ROLLBACK AND NO CHAIN NO RELEASE' ),
				default => false,
			};
			return 0 === $result && '' === $this->current_media_database_error( $database );
		} catch ( Throwable $error ) {
			return false;
		} finally {
			$database->suppress_errors( $previous_suppression );
		}
	}

	/**
	 * Validate candidate media claims before they are attached to a private item.
	 *
	 * @param mixed $item_id Candidate private item identity.
	 * @param mixed $versions Candidate versions; absent IDs are skipped.
	 * @return true|WP_Error
	 */
	public function assert_private_version_claims_safe( $item_id, $versions ) {
		global $wpdb;
		$versions_table    = Free_Library_Database::instance()->get_table_name( 'item_versions' );
		$current_user      = get_current_user_id();
		$lms_claim_allowed = null;

		foreach ( (array) $versions as $version ) {
			$version_id = is_array( $version ) ? (int) ( $version['id'] ?? 0 ) : 0;
			if ( $version_id < 1 ) {
				continue;
			}
			$existing = $this->checked_media_row_read(
				function () use ( $wpdb, $versions_table, $version_id ) {
					return $wpdb->query( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d FOR UPDATE', $versions_table, $version_id ) );
				},
				$item_id,
				array( 'id' => $version_id )
			);
			if ( is_wp_error( $existing ) ) {
				return $existing;
			}
			if ( null === $existing ) {
				return new WP_Error( 'media_version_not_found', __( 'The requested media version no longer exists.', 'free-library' ), array( 'status' => 404 ) );
			}
			if ( 'trashed' === (string) ( $existing->readiness_status ?? '' ) ) {
				return new WP_Error( 'media_version_trashed', __( 'Restore this file from trash before attaching it.', 'free-library' ), array( 'status' => 409 ) );
			}
			if ( self::DELETE_PENDING_STATUS === (string) ( $existing->readiness_status ?? '' ) ) {
				return new WP_Error( 'media_version_deletion_pending', __( 'This media version is already pending physical deletion and cannot be attached again.', 'free-library' ), array( 'status' => 409 ) );
			}
			$claim_allowed = $this->assert_version_claim_allowed( $existing, $item_id, $current_user, $lms_claim_allowed );
			if ( is_wp_error( $claim_allowed ) ) {
				return $claim_allowed;
			}
			$private_storage = Free_Library_Media_Storage_Migration::assert_version_private_storage_safe( $existing );
			if ( is_wp_error( $private_storage ) ) {
				return $private_storage;
			}
		}
		return true;
	}

	/**
	 * Save admitted canonical version upserts under the item storage lock.
	 *
	 * Valid batches retain their existing partial-save and caller-transaction semantics.
	 *
	 * @param mixed $item_id Candidate target item identity.
	 * @param mixed $versions Raw records admitted before locking or persistence.
	 * @param mixed $gdrive_api Optional existing provider used for folder placement.
	 * @param mixed $parent_folder_id Optional provider folder identity.
	 * @return true|WP_Error
	 */
	public function save_versions( $item_id, $versions, $gdrive_api = null, $parent_folder_id = null ) {
		global $wpdb;
		$versions = Free_Library_Item_Input::normalize_versions( $versions );
		if ( is_wp_error( $versions ) ) {
			return $versions;
		}

		$storage_lock = Free_Library_Media_Storage_Migration::acquire_item_storage_lock( $item_id );
		if ( is_wp_error( $storage_lock ) ) {
			return $storage_lock;
		}
		try {
			$db_manager     = Free_Library_Database::instance();
			$versions_table = $db_manager->get_table_name( 'item_versions' );
			$items_table    = $db_manager->get_table_name( 'items' );
			$item_id        = (int) $item_id;
			$target_item    = $this->checked_media_row_read(
				function () use ( $wpdb, $items_table, $item_id ) {
					return $wpdb->query( $wpdb->prepare( 'SELECT id, visibility, language_code, is_recommendation FROM %i WHERE id = %d FOR UPDATE', $items_table, $item_id ) );
				},
				$item_id,
				array( 'id' => $item_id ),
				false
			);
			if ( is_wp_error( $target_item ) ) {
				return $target_item;
			}
			if ( ! $target_item ) {
				return new WP_Error( 'rest_item_not_found', __( 'Invalid item ID for media attachment.', 'free-library' ), array( 'status' => 404 ) );
			}
			if ( ! property_exists( $target_item, 'visibility' ) || ! is_string( $target_item->visibility ) || ! property_exists( $target_item, 'language_code' ) || ( null !== $target_item->language_code && ! is_string( $target_item->language_code ) ) ) {
				return $this->media_version_persistence_error( $item_id );
			}
			if ( ! property_exists( $target_item, 'is_recommendation' ) || ! in_array( $target_item->is_recommendation, array( 0, 1, '0', '1' ), true ) ) {
				return $this->media_version_persistence_error( $item_id );
			}
			$recommendation_primary = 0;
			$is_recommendation      = 1 === (int) $target_item->is_recommendation;
			$target_language_code   = free_library_normalize_language_code( $target_item->language_code ?? '', 'und' );
			$current_user           = get_current_user_id();
			$lms_claim_allowed      = null;

			foreach ( $versions as $v ) {
				$version_id     = isset( $v['id'] ) ? intval( $v['id'] ) : 0;
				$language_input = '';
				if ( array_key_exists( 'language_code', $v ) && is_scalar( $v['language_code'] ) && '' !== trim( (string) $v['language_code'] ) ) {
					$language_input = $v['language_code'];
				}
				$language_code  = '' !== (string) $language_input
				? free_library_normalize_language_code( $language_input, 'und' )
				: $target_language_code;
				$version_role   = array_key_exists( 'version_role', $v ) ? $v['version_role'] : 'main';
				$timeline_group = sanitize_key( $v['timeline_group'] ?? 'original' );
				if ( ! $timeline_group ) {
					$timeline_group = 'original';
				}

				if ( $version_id > 0 ) {
					// Claim existing/staged file.
					$existing = $this->checked_media_row_read(
						function () use ( $wpdb, $versions_table, $version_id ) {
							return $wpdb->query( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d FOR UPDATE', $versions_table, $version_id ) );
						},
						$item_id,
						array( 'id' => $version_id )
					);
					if ( is_wp_error( $existing ) ) {
						return $existing;
					}
					if ( null === $existing ) {
						return new WP_Error( 'media_version_not_found', __( 'The requested media version no longer exists.', 'free-library' ), array( 'status' => 404 ) );
					}
					if ( ! array_key_exists( 'version_role', $v ) ) {
						$version_role = $existing->version_role;
					}
					if ( ! array_key_exists( 'timeline_group', $v ) ) {
						$timeline_group = (string) ( $existing->timeline_group ?? 'original' );
						if ( '' === $timeline_group ) {
							$timeline_group = 'original';
						}
					}

					if ( (int) $existing->item_id > 0 && (int) $existing->item_id !== $item_id ) {
						$canonical_hint  = ! empty( $existing->source_version_id ) ? (int) $existing->source_version_id : (int) $existing->id;
						$saved_reference = $this->save_cross_item_reference( $item_id, $version_id, $v, $canonical_hint, $current_user );
						if ( is_wp_error( $saved_reference ) ) {
							return $saved_reference;
						}
						if ( $is_recommendation && 0 === $recommendation_primary && 'url' === $existing->source_type && 'main' === $version_role && ! empty( $v['is_primary'] ) ) {
							$recommendation_primary = $saved_reference;
						}
						continue;
					}
					if ( 'trashed' === (string) ( $existing->readiness_status ?? '' ) ) {
						return new WP_Error( 'media_version_trashed', __( 'Restore this file from trash before attaching it.', 'free-library' ), array( 'status' => 409 ) );
					}
					if ( ! empty( $v['is_primary'] ) && Free_Library_Version_Withdrawal::is_withdrawn( $existing ) ) {
						return new WP_Error( 'media_version_withdrawn_primary', __( 'A file withdrawn from readers cannot be the primary file. Offer it to readers again first.', 'free-library' ), array( 'status' => 409 ) );
					}
					if ( self::DELETE_PENDING_STATUS === (string) ( $existing->readiness_status ?? '' ) ) {
						return new WP_Error( 'media_version_deletion_pending', __( 'This media version is already pending physical deletion and cannot be attached again.', 'free-library' ), array( 'status' => 409 ) );
					}
					$waits = Free_Library_Derived_Editions::WAITING === (string) ( $existing->readiness_status ?? '' );
					if ( $waits && ! empty( $v['is_primary'] ) ) {
						return new WP_Error( 'media_version_waiting_primary', __( 'An edition that is waiting to be published cannot be the primary file. Publish it first.', 'free-library' ), array( 'status' => 409 ) );
					}
					// As a subtitle it would be rewritten and made ready, which only publishing may do.
					if ( $waits && 'subtitle' === $version_role ) {
						return new WP_Error( 'media_version_waiting_role', __( 'An edition that is waiting to be published cannot be turned into a subtitle.', 'free-library' ), array( 'status' => 409 ) );
					}
					$claim_allowed = $this->assert_version_claim_allowed( $existing, $item_id, $current_user, $lms_claim_allowed );
					if ( is_wp_error( $claim_allowed ) ) {
						return $claim_allowed;
					}
					if ( 'private' === (string) $target_item->visibility ) {
						$private_storage = Free_Library_Media_Storage_Migration::assert_version_private_storage_safe( $existing );
						if ( is_wp_error( $private_storage ) ) {
							return $private_storage;
						}
					}

						$storage_language_code = $language_code;
					if ( (int) $existing->item_id === $item_id && 'subtitle' !== $version_role && 'subtitle' !== $existing->version_role ) {
						if ( ! array_key_exists( 'language_code', $v ) ) {
							$storage_language_code = $existing->language_code;
						} elseif ( null === $v['language_code'] ) {
							$storage_language_code = null;
						}
					}

					$variant_label = array_key_exists( 'variant_label', $v )
						? sanitize_text_field( (string) $v['variant_label'] )
						: $existing->variant_label;
					$is_primary    = array_key_exists( 'is_primary', $v )
						? ( ! empty( $v['is_primary'] ) ? 1 : 0 )
						: ( ! empty( $existing->is_primary ) ? 1 : 0 );
					$updates       = array(
						'item_id'              => $item_id,
						'language_code'        => $storage_language_code,
						'variant_label'        => $variant_label,
						'version_role'         => $version_role,
						'is_primary'           => $is_primary,
						'timeline_group'       => $timeline_group,
						'source_version_id'    => ! empty( $existing->source_version_id ) ? (int) $existing->source_version_id : null,
						// Readiness, codec validation and provider ownership are
						// server-managed facts, never client assertions.
							'readiness_status' => in_array( $existing->readiness_status ?? 'ready', array( 'pending', 'processing', 'ready', 'failed', 'quarantined', 'draft', 'superseded', Free_Library_Derived_Editions::WAITING ), true ) ? $existing->readiness_status : 'pending',
						'playback_compatible'  => 'youtube' === $existing->source_type ? 1 : (int) ( $existing->playback_compatible ?? 0 ),
						'provider_managed'     => (int) ( $existing->provider_managed ?? 0 ),
						'source_hash'          => ! empty( $existing->source_hash ) ? $existing->source_hash : hash( 'sha256', (string) $existing->source_type . ':' . (string) $existing->source_value ),
					);
					if ( 'subtitle' === $version_role ) {
						$already_canonical = 'local_file' === $existing->source_type
						&& 'text/vtt' === $existing->file_type
						&& preg_match( '/\.vtt$/i', (string) $existing->original_filename )
						&& ! empty( $existing->source_hash );
						if ( ! $already_canonical ) {
							$canonical = $this->canonicalize_subtitle_version( $existing, $item_id, $language_code, $timeline_group );
							if ( is_wp_error( $canonical ) ) {
								return $canonical;
							}
							$updates = array_merge( $updates, $canonical );
						}
					}
					$saved_version = $this->checked_media_version_write( $versions_table, $updates, $version_id, $item_id );
					if ( is_wp_error( $saved_version ) ) {
						return $saved_version;
					}
					if ( $is_recommendation && 0 === $recommendation_primary && 'url' === $existing->source_type && 'main' === $version_role && ! empty( $v['is_primary'] ) ) {
						$recommendation_primary = $saved_version;
					}
					if ( 'subtitle' === $version_role && 'ready' === $updates['readiness_status'] ) {
							$retired = $this->enforce_canonical_subtitle( $item_id, $language_code, $timeline_group, $version_id );
						if ( is_wp_error( $retired ) ) {
							return $retired;
						}
					}

					// Move GDrive file to final folder if applicable. A private one stays in its closed
					// folder, because that of the item passes its own sharing on (ADR-0202).
					$existing_metadata = json_decode( (string) ( $existing->source_metadata ?? '' ), true );
					$kept_private      = is_array( $existing_metadata ) && true === ( $existing_metadata['library_private'] ?? null );
					if ( 'google_drive' === $existing->source_type && $gdrive_api && $parent_folder_id && ! $kept_private ) {
						$gdrive_api->move_file( $existing->source_value, $parent_folder_id );
					}
				} elseif ( isset( $v['source_type'] ) && in_array( $v['source_type'], array( 'url', 'youtube' ), true ) ) {
					$source_type = $v['source_type'];
					if ( 'subtitle' === $version_role ) {
						return new WP_Error( 'subtitle_upload_required', __( 'Subtitles must be uploaded so they can be validated and converted to WebVTT.', 'free-library' ), array( 'status' => 422 ) );
					}
					$source_value = 'youtube' === $source_type ? sanitize_text_field( $v['source_value'] ) : esc_url_raw( $v['source_value'] );
					if ( 'youtube' === $source_type && ! preg_match( '/^[A-Za-z0-9_-]{6,32}$/', $source_value ) ) {
						continue;
					}
					if ( empty( $source_value ) ) {
						continue;
					}

					$existing_url = $this->checked_media_row_read(
						function () use ( $wpdb, $versions_table, $item_id, $source_type, $source_value, $version_role ) {
							return $wpdb->query(
								$wpdb->prepare(
									'SELECT * FROM %i WHERE item_id = %d AND source_type = %s AND source_value = %s AND version_role = %s LIMIT 1 FOR UPDATE',
									$versions_table,
									$item_id,
									$source_type,
									$source_value,
									$version_role
								)
							);
						},
						$item_id,
						array(
							'item_id'      => $item_id,
							'source_type'  => $source_type,
							'source_value' => $source_value,
							'version_role' => $version_role,
						)
					);
					if ( is_wp_error( $existing_url ) ) {
						return $existing_url;
					}
					$existing_url_id = $existing_url ? (int) $existing_url->id : 0;

					$url_data = array(
						'item_id'             => $item_id,
						'author_id'           => $current_user,
						'file_type'           => 'youtube' === $source_type ? 'video' : 'url',
						'source_type'         => $source_type,
						'source_value'        => $source_value,
						'language_code'       => $language_code,
						'version_role'        => $version_role,
						'variant_label'       => isset( $v['variant_label'] ) ? sanitize_text_field( $v['variant_label'] ) : '',
						'is_primary'          => ! empty( $v['is_primary'] ) ? 1 : 0,
						'timeline_group'      => $timeline_group,
						'source_version_id'   => null,
						'readiness_status'    => 'ready',
						'playback_compatible' => 'youtube' === $source_type ? 1 : 0,
						'provider_managed'    => 0,
						'source_hash'         => hash( 'sha256', $source_type . ':' . $source_value ),
						'date_created'        => current_time( 'mysql' ),
					);

					if ( $existing_url_id > 0 ) {
						unset( $url_data['date_created'] );
					}
					$saved_url = $this->checked_media_version_write( $versions_table, $url_data, $existing_url_id > 0 ? $existing_url_id : null, $item_id );
					if ( is_wp_error( $saved_url ) ) {
						return $saved_url;
					}
					if ( $is_recommendation && 0 === $recommendation_primary && 'url' === $source_type && 'main' === $version_role && ! empty( $v['is_primary'] ) ) {
						$recommendation_primary = $saved_url;
					}
				}
			}
			return $recommendation_primary > 0 ? $this->complete_recommendation_url_primary( $versions_table, $item_id, $recommendation_primary ) : true;
		} finally {
			Free_Library_Media_Storage_Migration::release_item_storage_lock( $item_id );
		}
	}

	/**
	 * Finish the first explicitly selected recommendation URL after all upserts.
	 *
	 * @param string $table Registry-owned versions table.
	 * @param int    $item_id Locked current recommendation identity.
	 * @param int    $selected_id Acknowledged stored URL version identity.
	 * @return true|WP_Error Verified primary pointer or unconfirmed completion.
	 */
	private function complete_recommendation_url_primary( string $table, int $item_id, int $selected_id ): true|WP_Error {
		global $wpdb;
		$updated = $this->checked_media_database_operation(
			static function () use ( $wpdb, $table, $item_id, $selected_id ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Current completion under the existing item storage lock must bypass cache.
				return $wpdb->query( $wpdb->prepare( "UPDATE %i SET is_primary = CASE WHEN id = %d THEN 1 ELSE 0 END WHERE item_id = %d AND source_type = 'url' AND version_role = 'main' AND ((id = %d AND COALESCE(is_primary,0) <> 1) OR (id <> %d AND COALESCE(is_primary,0) <> 0))", $table, $selected_id, $item_id, $selected_id, $selected_id ) );
			},
			$item_id
		);
		if ( ! is_int( $updated ) || $updated < 0 ) {
			return $this->media_version_persistence_error( $item_id );
		}
		$count = $this->checked_media_database_operation(
			static function () use ( $wpdb, $table, $item_id, $selected_id ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Current completion under the existing item storage lock must bypass cache.
				return $wpdb->query( $wpdb->prepare( "SELECT COUNT(CASE WHEN id = %d AND is_primary = 1 THEN 1 END) AS selected_primary, SUM(CASE WHEN id <> %d AND COALESCE(is_primary,0) <> 0 THEN 1 ELSE 0 END) AS other_primary FROM %i WHERE item_id = %d AND source_type = 'url' AND version_role = 'main'", $selected_id, $selected_id, $table, $item_id ) );
			},
			$item_id
		);
		$rows  = $wpdb->last_result;
		if ( 1 !== $count || ! is_array( $rows ) || ! array_is_list( $rows ) || 1 !== count( $rows ) || ! $rows[0] instanceof stdClass || stdClass::class !== get_class( $rows[0] ) ) {
			return $this->media_version_persistence_error( $item_id );
		}
		$fields = get_object_vars( $rows[0] );
		if ( array( 'selected_primary', 'other_primary' ) !== array_keys( $fields ) || ! $this->is_media_database_integer( $fields['selected_primary'] ) || 1 !== (int) $fields['selected_primary'] || ! $this->is_media_database_integer( $fields['other_primary'] ) || 0 !== (int) $fields['other_primary'] ) {
			return $this->media_version_persistence_error( $item_id );
		}
		return true;
	}

	/**
	 * Advertise the exact prepared source-revision handoff independently of plugin version.
	 *
	 * @return int Same-process revision contract supported by the completed owner.
	 */
	public static function lms_source_subtitle_revision_contract_version(): int {
		return 2;
	}

	/**
	 * Fork an exactly authorized LMS source caption into a private canonical successor.
	 *
	 * This same-process boundary consumes the host's current prepared revision
	 * authority. The operation owner preserves the complete predecessor and the
	 * established actor-bound receipt; no generic version mutation is accepted.
	 *
	 * Required input keys:
	 * - item_id (zero is valid), expected_version_id, expected_source_hash
	 * - canonical_language_code, canonical_timeline_group
	 * - actor_user_id, actor_context, revision_key, prepared_revision_id
	 * - exactly one of file (name, tmp_name, type) or subtitle_bytes
	 *
	 * A matching committed receipt remains replayable without prepared_revision_id.
	 *
	 * @param array<array-key,mixed> $input Server-owned revision request.
	 * @return FLMediaRevisionReceipt|WP_Error Finite receipt without provider/storage data.
	 */
	public function replace_lms_source_subtitle_revision( array $input ): array|WP_Error {
		global $wpdb;
		require_once __DIR__ . '/class-free-library-lms-source-subtitle-revision.php';
		$revision = new Free_Library_LMS_Source_Subtitle_Revision( $wpdb, get_current_user_id(), $this, $this->local_storage );
		return $revision->replace( $input );
	}

	/**
	 * Fail closed when working LMS media or an immutable published snapshot
	 * still references a Library identity.
	 *
	 * Published revision payloads are deliberately read, never rewritten. A
	 * superseded revision with published_at set remains part of the immutable
	 * last-known-good history and therefore continues to protect its assets.
	 *
	 * @param array<array-key,mixed> $version_ids Library version candidates normalized locally.
	 * @param array<array-key,mixed> $item_ids Library item candidates normalized locally.
	 * @return true|WP_Error
	 */
	public function assert_versions_deletable( $version_ids, $item_ids = array() ) {
		$version_ids = array_values( array_unique( array_filter( array_map( 'intval', (array) $version_ids ) ) ) );
		$item_ids    = array_values( array_unique( array_filter( array_map( 'intval', (array) $item_ids ) ) ) );
		if ( empty( $version_ids ) && empty( $item_ids ) ) {
			return true;
		}

		$lineage_guard = $this->assert_no_surviving_derived_versions( $version_ids );
		if ( is_wp_error( $lineage_guard ) ) {
			return $lineage_guard;
		}

		$subtitle_revision_history_guard = $this->assert_lms_source_subtitle_revision_versions_retained( $version_ids );
		if ( is_wp_error( $subtitle_revision_history_guard ) ) {
			return $subtitle_revision_history_guard;
		}

		$reference = $this->checked_lms_reference_decision( $version_ids, $item_ids );
		if ( is_wp_error( $reference ) ) {
			return $reference;
		}
		if ( 'allow' === $reference['decision'] ) {
			return true;
		}

		return new WP_Error(
			'library_media_referenced_by_lms',
			__( 'This Library item or media version is still referenced by the LMS and cannot be deleted.', 'free-library' ),
			array(
				'status'                   => 409,
				'library_version_ids'      => $reference['library_version_ids'],
				'library_item_ids'         => $reference['library_item_ids'],
				'working_media_source_ids' => $reference['working_media_source_ids'],
				'working_media_track_ids'  => $reference['working_media_track_ids'],
				'published_revision_ids'   => $reference['published_revision_ids'],
				'published_course_ids'     => $reference['published_course_ids'],
			)
		);
	}

	/**
	 * Inspect and validate the exact shared LMS reference decision envelope.
	 *
	 * @param int[] $version_ids Normalized Library version candidates to inspect.
	 * @param int[] $item_ids Normalized Library item candidates to inspect.
	 * @return array<string,mixed>|WP_Error Validated allow/blocked decision or a finite failure.
	 */
	private function checked_lms_reference_decision( array $version_ids, array $item_ids ): array|WP_Error {
		$reference_error = function () {
			return $this->lms_reference_check_error( '' );
		};
		if ( ! class_exists( 'Free_Library_LMS_Authoring_Adapter' ) ) {
			return $reference_error();
		}

		try {
			$reference = Free_Library_LMS_Authoring_Adapter::inspect_library_reference_deletion( $version_ids, $item_ids );
		} catch ( Throwable $error ) {
			return $reference_error();
		}

		$expected_keys = array(
			'decision',
			'reason',
			'library_version_ids',
			'library_item_ids',
			'working_media_source_ids',
			'working_media_track_ids',
			'published_revision_ids',
			'published_course_ids',
			'contract_version',
			'source',
		);

		$actual_keys = array_keys( $reference );
		sort( $actual_keys );
		$sorted_expected_keys = $expected_keys;
		sort( $sorted_expected_keys );
		if ( $actual_keys !== $sorted_expected_keys || 1 !== ( $reference['contract_version'] ?? 0 ) || ! in_array( $reference['source'] ?? null, array( 'gateway', 'none' ), true ) ) {
			return $reference_error();
		}

		$reference_fields = array(
			'library_version_ids',
			'library_item_ids',
			'working_media_source_ids',
			'working_media_track_ids',
			'published_revision_ids',
			'published_course_ids',
		);
		foreach ( $reference_fields as $field ) {
			if ( ! $this->is_bounded_reference_id_list( $reference[ $field ] ?? null ) ) {
				return $reference_error();
			}
		}

		if ( 'allow' === $reference['decision'] && in_array( $reference['reason'], array( 'no_references_requested', 'no_references' ), true ) ) {
			foreach ( $reference_fields as $field ) {
				if ( ! empty( $reference[ $field ] ) ) {
					return $reference_error();
				}
			}
			return $reference;
		}

		if ( 'blocked' !== $reference['decision'] || 'lms_reference_exists' !== $reference['reason'] ) {
			return $reference_error();
		}
		// Working document options need no media-track or published-revision ID.
		if ( empty( $reference['working_media_source_ids'] ) && empty( $reference['published_revision_ids'] ) && empty( $reference['library_item_ids'] ) && empty( $reference['library_version_ids'] ) ) {
			return $reference_error();
		}

		return $reference;
	}

	/**
	 * Check the bounded canonical identifier-list envelope.
	 *
	 * @param mixed $value Untrusted reference decision field.
	 * @return bool
	 */
	private function is_bounded_reference_id_list( $value ) {
		if ( ! is_array( $value ) ) {
			return false;
		}
		$sorted = $value;
		foreach ( $sorted as $id ) {
			if ( ! is_int( $id ) || $id < 1 ) {
				return false;
			}
		}
		sort( $sorted, SORT_NUMERIC );
		return array_values( array_unique( $value ) ) === $sorted;
	}

	/**
	 * The source_version_id field records either a non-owning reference to the same
	 * provider object or derivation lineage for a distinct translated asset.
	 * Only the first category may inherit provider ownership automatically.
	 *
	 * @param array<array-key,mixed> $version_ids Source identities normalized locally.
	 * @return true|WP_Error
	 */
	private function assert_no_surviving_derived_versions( array $version_ids ) {
		global $wpdb;
		if ( empty( $version_ids ) ) {
			return true;
		}

		$versions_table = Free_Library_Database::instance()->get_table_name( 'item_versions' );
		$sources        = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id, source_type, source_value, provider_managed, readiness_status ' .
				'FROM %i WHERE id IN (' . implode( ',', array_fill( 0, count( $version_ids ), '%d' ) ) . ') ORDER BY id ASC FOR UPDATE',
				...array_merge( array( $versions_table ), $version_ids )
			),
			ARRAY_A
		);
		if ( false === $sources || ! empty( $wpdb->last_error ) ) {
			return new WP_Error( 'library_version_lineage_check_failed', __( 'Media lineage could not be checked before deletion.', 'free-library' ), array( 'status' => 503 ) );
		}
		$sources_by_id = array();
		foreach ( (array) $sources as $source ) {
			$sources_by_id[ (int) $source['id'] ] = $source;
		}
		if ( ! $sources_by_id ) {
			return true;
		}

		$dependents = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id, item_id, source_version_id, source_type, source_value, ' .
				'provider_managed, version_role, readiness_status FROM %i WHERE source_version_id IN (' .
				implode( ',', array_fill( 0, count( $version_ids ), '%d' ) ) . ') ORDER BY id ASC FOR UPDATE',
				...array_merge( array( $versions_table ), $version_ids )
			),
			ARRAY_A
		);
		if ( false === $dependents || ! empty( $wpdb->last_error ) ) {
			return new WP_Error( 'library_version_lineage_check_failed', __( 'Media lineage could not be checked before deletion.', 'free-library' ), array( 'status' => 503 ) );
		}

		$delete_set  = array_fill_keys( array_map( 'intval', $version_ids ), true );
		$derived_ids = array();
		foreach ( (array) $dependents as $dependent ) {
			$dependent_id = (int) ( $dependent['id'] ?? 0 );
			if ( isset( $delete_set[ $dependent_id ] ) || self::DELETE_PENDING_STATUS === (string) ( $dependent['readiness_status'] ?? '' ) ) {
				continue;
			}
			$source_id = (int) ( $dependent['source_version_id'] ?? 0 );
			$source    = $sources_by_id[ $source_id ] ?? null;
			if ( $source && ! $this->is_same_asset_reference( $source, $dependent ) ) {
				$derived_ids[] = $dependent_id;
			}
		}
		if ( ! $derived_ids ) {
			return true;
		}

		return new WP_Error(
			'library_media_has_derived_versions',
			__( 'Delete the translated or derived media versions before deleting their canonical source.', 'free-library' ),
			array(
				'status'              => 409,
				'source_version_ids'  => array_map( 'intval', array_keys( $sources_by_id ) ),
				'derived_version_ids' => array_values( array_unique( $derived_ids ) ),
			)
		);
	}

	/**
	 * Compare provider identity without transferring ownership of derived assets.
	 *
	 * @param mixed $source Source row or projection.
	 * @param mixed $dependent Dependent row or projection.
	 * @return bool
	 */
	private function is_same_asset_reference( $source, $dependent ) {
		$source    = is_object( $source ) ? get_object_vars( $source ) : (array) $source;
		$dependent = is_object( $dependent ) ? get_object_vars( $dependent ) : (array) $dependent;
		return empty( $dependent['provider_managed'] )
			&& (string) ( $dependent['source_type'] ?? '' ) === (string) ( $source['source_type'] ?? '' )
			&& (string) ( $dependent['source_value'] ?? '' ) === (string) ( $source['source_value'] ?? '' );
	}

	/**
	 * Retain both endpoints of immutable LMS subtitle-revision receipts.
	 *
	 * The caller owns the deletion transaction. A locking current read sees
	 * receipts committed while deletion waited for the version locks.
	 *
	 * @param int[] $version_ids Version endpoints proposed for deletion.
	 * @return true|WP_Error
	 */
	private function assert_lms_source_subtitle_revision_versions_retained( array $version_ids ) {
		global $wpdb;
		$version_ids = array_values( array_unique( array_filter( array_map( 'intval', $version_ids ) ) ) );
		if ( empty( $version_ids ) ) {
			return true;
		}

		$audit_table  = Free_Library_Database::instance()->get_table_name( 'lms_subtitle_revisions' );
		$table_exists = $this->table_exists( $audit_table );
		if ( is_wp_error( $table_exists ) ) {
			return $table_exists;
		}
		// A pre-1.7.17 database cannot contain a receipt from this primitive.
		if ( ! $table_exists ) {
			return true;
		}

		$previous_suppression = $wpdb->suppress_errors( true );
		try {
			$wpdb->last_error = '';
			$result           = $wpdb->query(
				$wpdb->prepare(
					'SELECT predecessor_version_id, successor_version_id FROM %i ' .
					'WHERE predecessor_version_id IN (' . implode( ',', array_fill( 0, count( $version_ids ), '%d' ) ) . ') ' .
					'OR successor_version_id IN (' . implode( ',', array_fill( 0, count( $version_ids ), '%d' ) ) . ') ' .
					'LIMIT 1 FOR UPDATE',
					...array_merge( array( $audit_table ), $version_ids, $version_ids )
				)
			);
			if ( is_wp_error( $result ) || '' !== $this->current_media_database_error( $wpdb ) ) {
				return $this->lms_reference_check_error( '' );
			}
			if ( ! is_int( $result ) || $result < 0 || $result > 1 || ! is_array( $wpdb->last_result ) || count( $wpdb->last_result ) !== $result ) {
				return $this->lms_reference_check_error( '' );
			}
			if ( 0 === $result ) {
				return true;
			}

			$row = reset( $wpdb->last_result );
			if ( ! is_object( $row ) || stdClass::class !== get_class( $row ) || 2 !== count( get_object_vars( $row ) ) ) {
				return $this->lms_reference_check_error( '' );
			}
			foreach ( array( 'predecessor_version_id', 'successor_version_id' ) as $field ) {
				if ( ! property_exists( $row, $field ) || ! $this->is_media_database_integer( $row->$field ) || (int) $row->$field < 1 ) {
					return $this->lms_reference_check_error( '' );
				}
			}
			if ( ! in_array( (int) $row->predecessor_version_id, $version_ids, true ) && ! in_array( (int) $row->successor_version_id, $version_ids, true ) ) {
				return $this->lms_reference_check_error( '' );
			}

			return new WP_Error(
				'lms_source_subtitle_revision_history_retained',
				__( 'LMS source subtitle revision history is retained and cannot be deleted.', 'free-library' ),
				array(
					'status'      => 409,
					'version_ids' => $version_ids,
				)
			);
		} catch ( Throwable $error ) {
			return $this->lms_reference_check_error( '' );
		} finally {
			$wpdb->suppress_errors( $previous_suppression );
		}
	}

	/**
	 * Check the exact named table without creating or repairing schema.
	 *
	 * @param string $table Plugin-owned table identity.
	 * @return bool|WP_Error
	 */
	private function table_exists( $table ) {
		global $wpdb;
		$pattern = method_exists( $wpdb, 'esc_like' ) ? $wpdb->esc_like( $table ) : $table;
		$found   = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $pattern ) );
		if ( ! empty( $wpdb->last_error ) ) {
			return $this->lms_reference_check_error( $wpdb->last_error );
		}
		return $found === $table;
	}

	/**
	 * Build a finite reference failure without exposing database diagnostics.
	 *
	 * @param mixed $message Discarded legacy diagnostic input.
	 * @return WP_Error
	 */
	private function lms_reference_check_error( $message ) {
		unset( $message );
		return new WP_Error(
				'library_lms_reference_check_failed',
			__( 'The LMS reference check failed, so deletion was stopped.', 'free-library' ),
			array( 'status' => 503 )
		);
	}

	/**
	 * Cancel one staged upload in an owned transaction, then retry cleanup.
	 *
	 * An active or unavailable caller transaction is refused before row reads.
	 * Physical cleanup starts only after the logical deletion commits.
	 *
	 * @param int  $version_id    Exact staged version or already missing version.
	 * @param int  $actor_user_id Explicit WordPress principal.
	 * @param bool $can_manage    Whether the caller may manage another user's upload.
	 * @return array{deleted: true, file_id: int}|WP_Error Deletion receipt or finite admission/deletion failure.
	 */
	public function cancel_staged_upload( $version_id, $actor_user_id, $can_manage = false ) {
		global $wpdb;

		$version_id    = (int) $version_id;
		$actor_user_id = (int) $actor_user_id;
		if ( $version_id < 1 || $actor_user_id < 1 ) {
			return new WP_Error( 'invalid_staged_version', __( 'A valid staged media version is required.', 'free-library' ), array( 'status' => 400 ) );
		}
		if ( false !== Free_Library_Transaction_State::is_active( $wpdb ) ) {
			return new WP_Error( 'library_media_delete_transaction_failed', __( 'The media deletion transaction could not be started.', 'free-library' ), array( 'status' => 500 ) );
		}
		$transaction_open = true;
		$commit_attempted = false;
		$result           = null;
		try {
			if ( ! $this->media_deletion_control( 'START TRANSACTION' ) ) {
				$result = new WP_Error( 'library_media_delete_transaction_failed', __( 'The media deletion transaction could not be started.', 'free-library' ), array( 'status' => 500 ) );
				return $result;
			}
			$versions_table = Free_Library_Database::instance()->get_table_name( 'item_versions' );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Current transaction or cleanup checkpoint requires uncached database evidence.
			$version = $wpdb->get_row(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned table and internally generated placeholder list; all values remain prepared.
					"SELECT * FROM {$versions_table} WHERE id = %d FOR UPDATE",
					$version_id
				)
			);
			if ( false === $version || ! empty( $wpdb->last_error ) ) {
				$result = new WP_Error( 'library_version_lookup_failed', __( 'The staged media version could not be checked before cancellation.', 'free-library' ), array( 'status' => 500 ) );
				return $result;
			}

			// A repeated cancellation after physical deletion is intentionally a
			// success. It neither finds nor finalizes any other tombstone.
			if ( ! $version ) {
				$commit_attempted = true;
				if ( ! $this->media_deletion_control( 'COMMIT AND NO CHAIN NO RELEASE' ) ) {
					$result = new WP_Error( 'library_media_delete_commit_failed', __( 'The media deletion request could not be committed.', 'free-library' ), array( 'status' => 500 ) );
					return $result;
				}
				$transaction_open = false;
				return array(
					'deleted' => true,
					'file_id' => $version_id,
				);
			}

			if ( 0 !== (int) $version->item_id ) {
				$result = new WP_Error( 'staged_version_attached', __( 'Attached media cannot be cancelled as a staged upload.', 'free-library' ), array( 'status' => 409 ) );
				return $result;
			}
			if ( ! $can_manage && (int) $version->author_id !== $actor_user_id ) {
				$result = new WP_Error( 'rest_forbidden_staged_version', __( 'You do not have permission to cancel this staged upload.', 'free-library' ), array( 'status' => 403 ) );
				return $result;
			}

			$source_guard = $this->assert_cancellable_staged_source( $version );
			if ( is_wp_error( $source_guard ) ) {
				$result = $source_guard;
				return $result;
			}
			if ( self::DELETE_PENDING_STATUS === (string) ( $version->readiness_status ?? '' ) ) {
				$metadata = $this->decode_source_metadata( $version->source_metadata ?? '' );
				if ( 0 !== (int) ( $metadata['delete_pending']['requested_item_id'] ?? 0 ) ) {
					$result = new WP_Error( 'staged_version_not_cancellable', __( 'This media deletion was requested from an attached item and cannot be cancelled through staged upload cleanup.', 'free-library' ), array( 'status' => 409 ) );
					return $result;
				}
			}

			// Unlike ordinary item deletion, cancellation must not transfer
			// provider ownership to a surviving reference. A staged upload that
			// is already referenced is no longer an isolated staged object.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Current transaction or cleanup checkpoint requires uncached database evidence.
			$references = $wpdb->get_results(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned table and internally generated placeholder list; all values remain prepared.
					"SELECT id, item_id, readiness_status FROM {$versions_table} WHERE source_version_id = %d FOR UPDATE",
					$version_id
				)
			);
			if ( false === $references || ! empty( $wpdb->last_error ) ) {
				$result = new WP_Error( 'library_version_lineage_check_failed', __( 'Media references could not be checked before staged cancellation.', 'free-library' ), array( 'status' => 503 ) );
				return $result;
			}
			foreach ( (array) $references as $reference ) {
				if ( self::DELETE_PENDING_STATUS !== (string) ( $reference->readiness_status ?? '' ) ) {
					$result = new WP_Error( 'staged_version_referenced', __( 'A referenced media version cannot be cancelled as a staged upload.', 'free-library' ), array( 'status' => 409 ) );
					return $result;
				}
			}

			// Reuse the normal staging guard while retaining this row lock. That
			// verifies LMS/lineage references, writes a durable tombstone, and
			// never performs provider I/O before the transaction commits.
			$staged = $this->delete_versions( array( $version_id ), 0, true );
			if ( is_wp_error( $staged ) ) {
				$result = $staged;
				return $result;
			}
			$commit_attempted = true;
			if ( ! $this->media_deletion_control( 'COMMIT AND NO CHAIN NO RELEASE' ) ) {
				$result = new WP_Error( 'library_media_delete_commit_failed', __( 'The media deletion request could not be committed.', 'free-library' ), array( 'status' => 500 ) );
				return $result;
			}

			$transaction_open = false;
			if ( $staged ) {
				try {
					$cleanup = $this->finalize_pending_deletions( $staged );
					if ( true !== $cleanup ) {
						// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Fixed diagnostic contains no provider or database details.
						error_log( 'Free Library staged upload cleanup deferred.' );
						if ( $this->should_schedule_deletion_retry( $cleanup ) ) {
							$this->schedule_deletion_retry();
						}
					}
				} catch ( Throwable $error ) {
					// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Fixed diagnostic contains no provider or database details.
					error_log( 'Free Library staged upload cleanup deferred.' );
					$this->schedule_deletion_retry();
				}
			}
			return array(
				'deleted' => true,
				'file_id' => $version_id,
			);
		} finally {
			if ( $transaction_open ) {
				$transaction_open = false;
				$active           = Free_Library_Transaction_State::is_active( $wpdb );
				$closed           = false === $active || ( true === $active && $this->media_deletion_control( 'ROLLBACK AND NO CHAIN NO RELEASE' ) );
				if ( ! $closed || $commit_attempted ) {
					if ( is_wp_error( $result ) ) {
						$data                        = (array) $result->get_error_data();
						$data['transaction_outcome'] = 'unverified';
						$result->add_data( $data );
					}
					// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Fixed diagnostic contains no provider or database details.
					error_log( 'Free Library media deletion transaction outcome unverified.' );
				}
			}
		}
	}

	/**
	 * Limit cancellation to Library-owned local or Drive staging records.
	 *
	 * @param object $version Current staged row; provider fields remain raw.
	 * @return true|WP_Error
	 */
	private function assert_cancellable_staged_source( $version ) {
		$metadata = json_decode( (string) ( $version->source_metadata ?? '' ), true );
		if ( is_array( $metadata ) && array_key_exists( 'lms_resource_copy_claim', $metadata ) ) {
			return new WP_Error( 'staged_source_not_cancellable', __( 'Only Library-managed local or Google Drive staged uploads can be cancelled.', 'free-library' ), array( 'status' => 409 ) );
		}
		$source_type  = (string) ( $version->source_type ?? '' );
		$source_value = trim( (string) ( $version->source_value ?? '' ) );
		if ( empty( $version->provider_managed ) || '' === $source_value || ! in_array( $source_type, array( 'local_file', 'google_drive' ), true ) ) {
			return new WP_Error( 'staged_source_not_cancellable', __( 'Only Library-managed local or Google Drive staged uploads can be cancelled.', 'free-library' ), array( 'status' => 409 ) );
		}
		if ( 'google_drive' === $source_type && ! preg_match( '/^[A-Za-z0-9_-]{3,255}$/', $source_value ) ) {
			return new WP_Error( 'staged_source_invalid', __( 'The staged Google Drive reference is invalid.', 'free-library' ), array( 'status' => 409 ) );
		}
		if ( 'local_file' === $source_type ) {
			$is_known_root = 0 === strpos( $source_value, 'free-library/' )
				|| ( class_exists( 'Free_Library_Local_Storage' ) && Free_Library_Local_Storage::is_protected_reference( $source_value ) );
			if ( ! $is_known_root || false !== strpos( $source_value, "\0" ) || false !== strpos( $source_value, '\\' ) || preg_match( '#(^|/)\.\.(?:/|$)#', $source_value ) ) {
				return new WP_Error( 'staged_source_invalid', __( 'The staged local storage reference is invalid.', 'free-library' ), array( 'status' => 409 ) );
			}
		}
		return true;
	}

	/**
	 * Stage logical deletion and finalize only after a proved owned commit.
	 *
	 * @param mixed $ids_to_delete Candidate IDs normalized by the existing lifecycle.
	 * @param int   $item_id Expected owner item.
	 * @param bool  $defer_physical_cleanup Whether the caller owns staging.
	 * @return bool|int[]|WP_Error Existing logical deletion result.
	 */
	public function delete_versions( $ids_to_delete, $item_id = 0, $defer_physical_cleanup = false ) {
		global $wpdb;
		$ids_to_delete = $this->normalize_delete_ids( $ids_to_delete );
		if ( empty( $ids_to_delete ) ) {
			return $defer_physical_cleanup ? array() : true;
		}
		if ( $defer_physical_cleanup ) {
			return $this->stage_versions_for_deletion( $ids_to_delete, (int) $item_id );
		}
		if ( false !== Free_Library_Transaction_State::is_active( $wpdb ) ) {
			return new WP_Error( 'library_media_delete_transaction_failed', __( 'The media deletion transaction could not be started.', 'free-library' ), array( 'status' => 500 ) );
		}
		$transaction_open = true;
		$commit_attempted = false;
		$result           = null;
		try {
			if ( ! $this->media_deletion_control( 'START TRANSACTION' ) ) {
				$result = new WP_Error( 'library_media_delete_transaction_failed', __( 'The media deletion transaction could not be started.', 'free-library' ), array( 'status' => 500 ) );
				return $result;
			}
			$staged = $this->stage_versions_for_deletion( $ids_to_delete, (int) $item_id );
			if ( is_wp_error( $staged ) ) {
				$result = $staged;
				return $result;
			}
			$commit_attempted = true;
			if ( ! $this->media_deletion_control( 'COMMIT AND NO CHAIN NO RELEASE' ) ) {
				$result = new WP_Error( 'library_media_delete_commit_failed', __( 'The media deletion request could not be committed.', 'free-library' ), array( 'status' => 500 ) );
				return $result;
			}
			$transaction_open = false;
			if ( $staged ) {
				try {
					$cleanup = $this->finalize_pending_deletions( $staged );
					if ( true !== $cleanup ) {
						// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Fixed diagnostic contains no provider or database details.
						error_log( 'Free Library media cleanup deferred.' );
						if ( $this->should_schedule_deletion_retry( $cleanup ) ) {
							$this->schedule_deletion_retry();
						}
					}
				} catch ( Throwable $error ) {
					// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Fixed diagnostic contains no provider or database details.
					error_log( 'Free Library media cleanup deferred.' );
					$this->schedule_deletion_retry();
				}
			}
			return true;
		} finally {
			if ( $transaction_open ) {
				$transaction_open = false;
				$active           = Free_Library_Transaction_State::is_active( $wpdb );
				$closed           = false === $active || ( true === $active && $this->media_deletion_control( 'ROLLBACK AND NO CHAIN NO RELEASE' ) );
				if ( ! $closed || $commit_attempted ) {
					if ( is_wp_error( $result ) ) {
						$data                        = (array) $result->get_error_data();
						$data['transaction_outcome'] = 'unverified';
						$result->add_data( $data );
					}
					// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Fixed diagnostic contains no provider or database details.
					error_log( 'Free Library media deletion transaction outcome unverified.' );
				}
			}
		}
	}

	/**
	 * Stage selected logical deletions while retaining reference guards.
	 *
	 * @param int[] $ids_to_delete Locally normalized version identities.
	 * @param int   $item_id Expected owner, or zero for the existing broad path.
	 * @return int[]|WP_Error
	 */
	private function stage_versions_for_deletion( array $ids_to_delete, $item_id ) {
		global $wpdb;
		$db_manager     = Free_Library_Database::instance();
		$versions_table = $db_manager->get_table_name( 'item_versions' );
		$bindings_table = $db_manager->get_table_name( 'youtube_caption_bindings' );
		// A recording goes with all of its files.
		$with_parts     = Free_Library_Recording_Parts::with_parts( $ids_to_delete );
		if ( null === $with_parts ) {
			return new WP_Error( 'library_version_lookup_failed', __( 'The media versions could not be checked before deletion.', 'free-library' ), array( 'status' => 500 ) );
		}
		$ids_to_delete = $with_parts;
		$rows           = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE id IN (' . implode( ',', array_fill( 0, count( $ids_to_delete ), '%d' ) ) . ') FOR UPDATE',
				...array_merge( array( $versions_table ), $ids_to_delete )
			)
		);
		if ( false === $rows || ! empty( $wpdb->last_error ) ) {
			return new WP_Error( 'library_version_lookup_failed', __( 'The media versions could not be checked before deletion.', 'free-library' ), array( 'status' => 500 ) );
		}

		$versions_by_id = array();
		$owner_item_ids = array();
		foreach ( (array) $rows as $version ) {
			$version_id                    = (int) $version->id;
			$versions_by_id[ $version_id ] = $version;
			$version_item_id               = (int) $version->item_id;
			if ( $version_item_id > 0 ) {
				$owner_item_ids[] = $version_item_id;
			}
			if ( $item_id > 0 && $version_item_id !== $item_id ) {
				$metadata          = $this->decode_source_metadata( $version->source_metadata ?? '' );
				$requested_item_id = (int) ( $metadata['delete_pending']['requested_item_id'] ?? 0 );
				$is_retry          = 0 === $version_item_id
					&& self::DELETE_PENDING_STATUS === (string) ( $version->readiness_status ?? '' )
					&& $requested_item_id === $item_id;
				if ( ! $is_retry ) {
					return new WP_Error( 'rest_forbidden_version_delete', __( 'You do not have permission to delete one or more files from this item.', 'free-library' ), array( 'status' => 403 ) );
				}
			}
		}

		foreach ( array_values( array_unique( $owner_item_ids ) ) as $owner_item_id ) {
			$writable = free_library_assert_item_library_writable( $owner_item_id );
			if ( is_wp_error( $writable ) ) {
				return $writable;
			}
		}
		$reference_guard = $this->assert_versions_deletable( $ids_to_delete, $owner_item_ids );
		if ( is_wp_error( $reference_guard ) ) {
			return $reference_guard;
		}

		$delete_set = array_fill_keys( $ids_to_delete, true );
		$staged_ids = array();
		foreach ( $ids_to_delete as $id ) {
			$version = $versions_by_id[ $id ] ?? null;
			if ( ! $version ) {
				continue;
			}
			if ( self::DELETE_PENDING_STATUS === (string) ( $version->readiness_status ?? '' ) && 0 === (int) $version->item_id ) {
				$staged_ids[] = (int) $id;
				continue;
			}

			$dependents = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT * FROM %i WHERE source_version_id = %d ORDER BY id ASC FOR UPDATE',
					$versions_table,
					(int) $id
				),
				ARRAY_A
			);
			if ( false === $dependents || ! empty( $wpdb->last_error ) ) {
				return new WP_Error( 'library_version_lineage_check_failed', __( 'Media lineage could not be locked for deletion.', 'free-library' ), array( 'status' => 503 ) );
			}
			$shared_references = array();
			foreach ( (array) $dependents as $dependent ) {
				$dependent_id = (int) ( $dependent['id'] ?? 0 );
				if ( isset( $delete_set[ $dependent_id ] ) || self::DELETE_PENDING_STATUS === (string) ( $dependent['readiness_status'] ?? '' ) ) {
					continue;
				}
				if ( $this->is_same_asset_reference( $version, $dependent ) ) {
					$shared_references[] = $dependent;
				}
			}

			$provider_managed = ! empty( $version->provider_managed ) ? 1 : 0;
			if ( $shared_references ) {
				$successor       = array_shift( $shared_references );
				$successor_id    = (int) $successor['id'];
				$successor_saved = $wpdb->update(
					$versions_table,
					array(
						'source_version_id' => null,
						'provider_managed'  => $provider_managed,
					),
					array( 'id' => $successor_id )
				);
				if ( false === $successor_saved || ! Free_Library_Derived_Editions::pass_on( (int) $id, $successor_id, (int) ( $successor['item_id'] ?? 0 ) ) ) {
					return new WP_Error( 'library_version_successor_failed', __( 'Provider ownership could not be transferred to a surviving media reference.', 'free-library' ), array( 'status' => 500 ) );
				}

				foreach ( $shared_references as $reference ) {
					if ( false === $wpdb->update( $versions_table, array( 'source_version_id' => $successor_id ), array( 'id' => (int) $reference['id'] ) ) ) {
						return new WP_Error( 'library_version_successor_failed', __( 'A surviving media reference could not be rewired.', 'free-library' ), array( 'status' => 500 ) );
					}
				}
				$successor_item_id = (int) ( $successor['item_id'] ?? 0 );
				if ( false === $wpdb->query(
					$wpdb->prepare(
						'UPDATE %i SET youtube_video_version_id = %d, item_id = %d WHERE youtube_video_version_id = %d',
						$bindings_table,
						$successor_id,
						$successor_item_id,
						(int) $id
					)
				) ) {
					return new WP_Error( 'library_caption_binding_transfer_failed', __( 'A managed caption binding could not be transferred.', 'free-library' ), array( 'status' => 500 ) );
				}
				if ( false === $wpdb->query(
					$wpdb->prepare(
						'UPDATE %i SET subtitle_version_id = %d, item_id = %d WHERE subtitle_version_id = %d',
						$bindings_table,
						$successor_id,
						$successor_item_id,
						(int) $id
					)
				) ) {
					return new WP_Error( 'library_caption_binding_transfer_failed', __( 'A managed caption binding could not be transferred.', 'free-library' ), array( 'status' => 500 ) );
				}
				$provider_managed = 0;
			}

			$metadata                   = $this->decode_source_metadata( $version->source_metadata ?? '' );
			$metadata['delete_pending'] = array(
				'requested_item_id' => $item_id > 0 ? (int) $item_id : (int) $version->item_id,
				'requested_at_gmt'  => current_time( 'mysql', true ),
				'attempts'          => (int) ( $metadata['delete_pending']['attempts'] ?? 0 ),
				'last_error'        => '',
			);
			$staged                     = $wpdb->update(
				$versions_table,
				array(
					'item_id'          => 0,
					'is_primary'       => 0,
					'readiness_status' => self::DELETE_PENDING_STATUS,
					'provider_managed' => $provider_managed,
					'source_metadata'  => wp_json_encode( $metadata, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
				),
				array( 'id' => (int) $id )
			);
			if ( false === $staged ) {
				return new WP_Error( 'library_version_delete_stage_failed', __( 'The media version could not be staged for deletion.', 'free-library' ), array( 'status' => 500 ) );
			}
			$staged_ids[] = (int) $id;
		}
		$staged_ids = array_values( array_unique( $staged_ids ) );
		// The links of versions read from a source go in the same transaction. The files are never touched.
		if ( $staged_ids && ! ( new Free_Library_Source_Link_Store( $wpdb, $wpdb->prefix ) )->remove_for_versions( $staged_ids ) ) {
			return new WP_Error( 'library_version_link_delete_failed', __( 'The media version could not be staged for deletion.', 'free-library' ), array( 'status' => 500 ) );
		}
		return $staged_ids;
	}

	/**
	 * Create durable tombstones for legacy cover attachments.
	 *
	 * @param mixed $attachment_ids Legacy attachment identities normalized locally.
	 * @param mixed $item_id Requesting item identity for the tombstone.
	 * @return int[]|WP_Error
	 */
	public function stage_managed_attachment_deletions( $attachment_ids, $item_id = 0 ) {
		global $wpdb;
		$attachment_ids = $this->normalize_delete_ids( $attachment_ids );
		if ( ! $attachment_ids ) {
			return array();
		}
		$versions_table = Free_Library_Database::instance()->get_table_name( 'item_versions' );
		$staged_ids     = array();
		foreach ( $attachment_ids as $attachment_id ) {
			$existing = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM %i WHERE item_id = 0 AND source_type = 'media_library_id' " .
					'AND source_value = %s AND readiness_status = %s ORDER BY id ASC LIMIT 1',
					$versions_table,
					(string) $attachment_id,
					self::DELETE_PENDING_STATUS
				)
			);
			if ( $existing > 0 ) {
				$staged_ids[] = $existing;
				continue;
			}
			$metadata = array(
				'delete_pending' => array(
					'requested_item_id' => (int) $item_id,
					'requested_at_gmt'  => current_time( 'mysql', true ),
					'attempts'          => 0,
					'last_error'        => '',
					'asset_role'        => 'legacy_cover',
				),
			);
			$inserted = $wpdb->insert(
				$versions_table,
				array(
					'item_id'             => 0,
					'author_id'           => (int) get_current_user_id(),
					'file_type'           => 'image',
					'source_type'         => 'media_library_id',
					'source_value'        => (string) $attachment_id,
					'is_encrypted'        => 0,
					'original_filename'   => '',
					'language_code'       => 'und',
					'version_role'        => 'main',
					'is_primary'          => 0,
					'timeline_group'      => 'original',
					'source_version_id'   => null,
					'source_metadata'     => wp_json_encode( $metadata, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
					'readiness_status'    => self::DELETE_PENDING_STATUS,
					'playback_compatible' => 0,
					'provider_managed'    => 1,
					'source_hash'         => hash( 'sha256', 'media_library_id:' . $attachment_id ),
					'date_created'        => current_time( 'mysql' ),
				)
			);
			if ( false === $inserted ) {
				return new WP_Error( 'library_attachment_delete_stage_failed', __( 'A legacy cover attachment could not be staged for deletion.', 'free-library' ), array( 'status' => 500 ) );
			}
			$staged_ids[] = (int) $wpdb->insert_id;
		}
		return $staged_ids;
	}

	/**
	 * Observe an overridable deletion decision before trusting its documented type.
	 *
	 * @param int[] $version_ids Exact candidate version identities.
	 * @param int[] $item_ids Exact candidate item identities.
	 * @return mixed Current decision, including a malformed override.
	 */
	private function observe_version_deletion_admission( array $version_ids, array $item_ids ): mixed {
		return $this->assert_versions_deletable( $version_ids, $item_ids );
	}

	/**
	 * Finalize committed tombstones after reference-safety checks.
	 *
	 * @param mixed $version_ids Named IDs or the existing bounded default batch.
	 * @return bool|WP_Error True or retained pending cleanup failures.
	 */
	public function finalize_pending_deletions( $version_ids = array() ) {
		global $wpdb;
		if ( false !== Free_Library_Transaction_State::is_active( $wpdb ) ) {
			return new WP_Error( 'library_media_cleanup_transaction_unready', __( 'Physical media cleanup requires an idle database connection.', 'free-library' ), array( 'status' => 503 ) );
		}
		$version_ids    = $this->normalize_delete_ids( $version_ids );
		$versions_table = Free_Library_Database::instance()->get_table_name( 'item_versions' );
		$cursor         = 0;
		$rows           = null;
		try {
			$wpdb->last_error = '';
			if ( $version_ids ) {
				$placeholders = implode( ',', array_fill( 0, count( $version_ids ), '%d' ) );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Current transaction or cleanup checkpoint requires uncached database evidence.
				$rows = $wpdb->get_results(
					$wpdb->prepare(
						// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned table and internally generated placeholder list; all values remain prepared.
						"SELECT * FROM {$versions_table} WHERE id IN ({$placeholders}) AND item_id = 0 AND readiness_status = %s ORDER BY id ASC",
						...array_merge( $version_ids, array( self::DELETE_PENDING_STATUS ) )
					)
				);
			} else {
				// Continue after the previous batch so permanently deferred
				// tombstones cannot refill the window on every run. The
				// cursor wraps after a short batch, so every row is revisited
				// once a full cycle completes.
				$cursor = max( 0, (int) get_option( self::FINALIZER_CURSOR_OPTION, 0 ) );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Current transaction or cleanup checkpoint requires uncached database evidence.
				$rows = $wpdb->get_results(
					$wpdb->prepare(
						// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned table and internally generated placeholder list; all values remain prepared.
						"SELECT * FROM {$versions_table} WHERE item_id = 0 AND readiness_status = %s AND id > %d ORDER BY id ASC LIMIT %d",
						self::DELETE_PENDING_STATUS,
						$cursor,
						self::FINALIZER_BATCH_SIZE
					)
				);
			}
			$diagnostics = get_object_vars( $wpdb );
			$valid       = is_array( $rows ) && '' === ( $diagnostics['last_error'] ?? null );
			$seen        = array();
			foreach ( $valid ? $rows : array() as $version ) {
				$id      = $version instanceof stdClass ? ( $version->id ?? null ) : null;
				$item_id = $version instanceof stdClass ? ( $version->item_id ?? null ) : null;
				if ( ! ( is_int( $id ) || is_string( $id ) ) || ! preg_match( '/^[1-9][0-9]*$/D', (string) $id ) || (string) (int) $id !== (string) $id
					|| ! in_array( $item_id, array( 0, '0' ), true ) || self::DELETE_PENDING_STATUS !== ( $version->readiness_status ?? null )
					|| ! is_string( $version->source_type ?? null ) || ! is_string( $version->source_value ?? null )
					|| isset( $seen[ (int) $id ] ) || ( $version_ids && ! in_array( (int) $id, $version_ids, true ) ) ) {
					$valid = false;
					break;
				}
				$seen[ (int) $id ] = true;
			}
		} catch ( Throwable $error ) {
			$valid = false;
		}
		if ( ! $valid ) {
			$this->schedule_deletion_retry();
			return new WP_Error( 'library_pending_delete_lookup_failed', __( 'Pending media deletions could not be loaded.', 'free-library' ), array( 'status' => 503 ) );
		}
		if ( ! $version_ids ) {
			$next_cursor = count( $rows ) < self::FINALIZER_BATCH_SIZE ? 0 : (int) $rows[ count( $rows ) - 1 ]->id;
			if ( $next_cursor !== $cursor ) {
				update_option( self::FINALIZER_CURSOR_OPTION, $next_cursor, false );
			}
		}
		$failures  = array();
		$retryable = false;
		foreach ( $rows as $version ) {
			try {
				$wpdb->last_error = '';
				$guard            = $this->observe_version_deletion_admission( array( (int) $version->id ), array() );
				$deleted          = true === $guard ? $this->finalize_version_deletion( $version ) : $guard;
				if ( true !== $deleted && ! is_wp_error( $deleted ) ) {
					$deleted = new WP_Error( 'library_media_cleanup_exception', __( 'Physical media cleanup could not be completed.', 'free-library' ), array( 'status' => 503 ) );
				}
			} catch ( Throwable $error ) {
				$deleted = new WP_Error( 'library_media_cleanup_exception', __( 'Physical media cleanup could not be completed.', 'free-library' ), array( 'status' => 503 ) );
			}
			if ( is_wp_error( $deleted ) ) {
				$this->record_deletion_failure( $version, $deleted );
				if ( 'reference_write_coordination_required' !== $deleted->get_error_code() ) {
					$retryable = true;
				}
				$failures[] = array(
					'version_id' => (int) $version->id,
					'code'       => $deleted->get_error_code(),
					'message'    => __( 'Physical media cleanup could not be completed.', 'free-library' ),
				);
			}
		}
		if ( ! $failures ) {
			return true;
		}
		if ( $retryable ) {
			$this->schedule_deletion_retry();
		}
		return new WP_Error(
			'library_media_cleanup_pending',
			__( 'One or more physical media deletions remain pending.', 'free-library' ),
			array(
				'status'    => 503,
				'failures'  => $failures,
				'retryable' => $retryable,
			)
		);
	}

	/**
	 * Finalize one committed tombstone after current reference admission.
	 *
	 * @param stdClass $version Exact tombstone; raw provider fields remain checked locally.
	 * @return true|WP_Error
	 */
	private function finalize_version_deletion( $version ) {
		global $wpdb;
		$db_manager     = Free_Library_Database::instance();
		$bindings_table = $db_manager->get_table_name( 'youtube_caption_bindings' );
		$versions_table = $db_manager->get_table_name( 'item_versions' );
		$version_id     = (int) $version->id;
		$preflight      = $this->preflight_finalizer_references( $version );
		if ( is_wp_error( $preflight ) ) {
			return $preflight;
		}

		$bindings = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE youtube_video_version_id = %d OR subtitle_version_id = %d',
				$bindings_table,
				$version_id,
				$version_id
			),
			ARRAY_A
		);
		if ( false === $bindings || ! empty( $wpdb->last_error ) ) {
			return new WP_Error( 'library_caption_cleanup_lookup_failed', __( 'Managed caption bindings could not be loaded for cleanup.', 'free-library' ) );
		}

		// Inspect the complete binding result before removing any row. A
		// remotely managed caption keeps every binding and this tombstone.
		foreach ( (array) $bindings as $binding ) {
			if ( ! empty( $binding['youtube_caption_id'] ) ) {
				return $this->reference_write_coordination_error();
			}
		}

		foreach ( (array) $bindings as $binding ) {
			if ( false === $wpdb->delete( $bindings_table, array( 'id' => (int) $binding['id'] ) ) ) {
				return new WP_Error( 'library_caption_binding_delete_failed', __( 'A managed caption binding could not be deleted.', 'free-library' ) );
			}
		}

		// TOC state is version-owned. Remove it after caption-binding cleanup
		// and before the tombstone itself, so a database failure retains the
		// tombstone for a later retry.
		if ( class_exists( 'Free_Library_Version_TOC_Service' ) ) {
			$toc_deleted = ( new Free_Library_Version_TOC_Service() )->delete( $version_id );
			if ( is_wp_error( $toc_deleted ) ) {
				return $toc_deleted;
			}
		}
		if ( false === $wpdb->delete( $versions_table, array( 'id' => $version_id ) ) ) {
			return new WP_Error( 'library_version_delete_failed', __( 'The cleaned-up media tombstone could not be deleted.', 'free-library' ) );
		}
		return true;
	}

	/**
	 * Refuse physical reference deletion until all reference writers coordinate.
	 *
	 * @param stdClass $version Exact committed tombstone.
	 * @return true|WP_Error Finite preflight result.
	 */
	private function preflight_finalizer_references( $version ) {
		$source_type = (string) ( $version->source_type ?? '' );
		if ( ! empty( $version->provider_managed ) ) {
			// A file that a person has deleted for good leaves nothing to coordinate (ADR-0199).
			$storage = array(
				'local_file'   => str_starts_with( (string) ( $version->source_value ?? '' ), 'bucket://' ) ? 'bucket' : 'server',
				'google_drive' => 'google_drive',
			)[ $source_type ] ?? '';
			$deleted = '' !== $storage && class_exists( 'Free_Library_Stored_Files_Table' )
				&& Free_Library_Stored_Files_Table::is_gone( $storage, (string) ( $version->source_value ?? '' ) );
			if ( ! $deleted && in_array( $source_type, array( 'local_file', 'google_drive', 'media_library_id' ), true ) ) {
				return $this->reference_write_coordination_error();
			}
			if ( ! $deleted && ! in_array( $source_type, array( 'youtube', 'url', '' ), true ) ) {
				return new WP_Error( 'library_provider_delete_unsupported', __( 'The managed provider type does not support safe deletion.', 'free-library' ), array( 'status' => 503 ) );
			}
		}

		$metadata = $this->decode_source_metadata( $version->source_metadata ?? '' );
		$pending  = (array) ( $metadata['delete_pending'] ?? array() );
		if ( 0 === (int) ( $pending['requested_item_id'] ?? 0 ) ) {
			$preview_path = $metadata['staged_preview_path'] ?? null;
			if ( null !== $preview_path && '' !== $preview_path ) {
				return $this->reference_write_coordination_error();
			}
		}

		return true;
	}

	/**
	 * Build the finite deferred result used by the finalizer and its callers.
	 *
	 * @return WP_Error
	 */
	private function reference_write_coordination_error() {
		return new WP_Error(
			'reference_write_coordination_required',
			__( 'Media cleanup is deferred until reference writes are coordinated.', 'free-library' ),
			array( 'status' => 503 )
		);
	}

	/**
	 * Checkpoint a sanitized finite failure without aborting independent rows.
	 *
	 * @param stdClass $version Exact tombstone.
	 * @param WP_Error $error Original row failure.
	 * @return void
	 */
	private function record_deletion_failure( $version, $error ) {
		global $wpdb;
		try {
			$metadata   = $this->decode_source_metadata( $version->source_metadata ?? '' );
			$pending    = (array) ( $metadata['delete_pending'] ?? array() );
			$error_code = sanitize_key( (string) $error->get_error_code() );
			if ( 'reference_write_coordination_required' === $error_code && 'reference_write_coordination_required' === ( $pending['last_error'] ?? null ) ) {
				return;
			}
			$pending['attempts']            = (int) ( $pending['attempts'] ?? 0 ) + 1;
			$pending['last_attempt_at_gmt'] = current_time( 'mysql', true );
			$pending['last_error']          = $error_code;
			$metadata['delete_pending']     = $pending;
			$wpdb->last_error               = '';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Current transaction or cleanup checkpoint requires uncached database evidence.
			$updated     = $wpdb->update(
				Free_Library_Database::instance()->get_table_name( 'item_versions' ),
				array( 'source_metadata' => wp_json_encode( $metadata, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ),
				array(
					'id'               => (int) $version->id,
					'readiness_status' => self::DELETE_PENDING_STATUS,
				)
			);
			$diagnostics = get_object_vars( $wpdb );
			if ( false === $updated || '' !== ( $diagnostics['last_error'] ?? null ) ) {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Fixed diagnostic contains no provider or database details.
				error_log( 'Free Library could not checkpoint failed media cleanup.' );
			}
		} catch ( Throwable $error ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Fixed diagnostic contains no provider or database details.
			error_log( 'Free Library could not checkpoint failed media cleanup.' );
		}
	}

	/**
	 * Attempt the existing deduplicated retry hook without propagating faults.
	 *
	 * @return void
	 */
	private function schedule_deletion_retry() {
		try {
			if ( ! function_exists( 'wp_schedule_single_event' ) ) {
				return;
			}
			if ( function_exists( 'wp_next_scheduled' ) && wp_next_scheduled( 'free_library_finalize_media_deletions' ) ) {
				return;
			}
			wp_schedule_single_event( time() + 5 * MINUTE_IN_SECONDS, 'free_library_finalize_media_deletions' );
		} catch ( Throwable $error ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Fixed diagnostic contains no provider or database details.
			error_log( 'Free Library media cleanup retry scheduling failed.' );
		}
	}

	/**
	 * Suppress only a well-formed aggregate containing coordination deferrals.
	 *
	 * @param mixed $result Finalizer result.
	 * @return bool Whether the existing retry event should be scheduled.
	 */
	private function should_schedule_deletion_retry( $result ) {
		if ( ! is_wp_error( $result ) || 'library_media_cleanup_pending' !== $result->get_error_code() ) {
			return true;
		}
		$data = $result->get_error_data();
		return ! ( is_array( $data ) && array_key_exists( 'retryable', $data ) && false === $data['retryable'] );
	}

	/**
	 * Prove one fixed, owned transaction control and its current state.
	 *
	 * @param string $sql Fixed internal transaction statement.
	 * @return bool Whether the native result and passive state agree.
	 */
	private function media_deletion_control( $sql ) {
		global $wpdb;
		if ( ! in_array( $sql, array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE', 'ROLLBACK AND NO CHAIN NO RELEASE' ), true ) ) {
			return false;
		}
		$previous = null;
		try {
			$previous         = $wpdb->suppress_errors( true );
			$wpdb->last_error = '';
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Only the three admitted fixed controls; current uncached state proof is required.
			$result      = $wpdb->query( $sql );
			$diagnostics = get_object_vars( $wpdb );
			return in_array( $result, array( 0, 1 ), true ) && '' === ( $diagnostics['last_error'] ?? null )
				&& ( 'START TRANSACTION' === $sql ) === Free_Library_Transaction_State::is_active( $wpdb );
		} catch ( Throwable $error ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Fixed diagnostic contains no provider or database details.
			error_log( 'Free Library media deletion transaction control failed.' );
			return false;
		} finally {
			if ( null !== $previous ) {
				$wpdb->suppress_errors( $previous );
			}
		}
	}

	/**
	 * Decode optional metadata while preserving existing array inputs.
	 *
	 * @param mixed $raw_metadata Raw database metadata or a decoded array.
	 * @return array<array-key,mixed>
	 */
	private function decode_source_metadata( $raw_metadata ) {
		if ( is_array( $raw_metadata ) ) {
			return $raw_metadata;
		}
		$metadata = json_decode( (string) $raw_metadata, true );
		return is_array( $metadata ) ? $metadata : array();
	}

	/**
	 * Retain the existing integer conversion and deduplication semantics.
	 *
	 * @param mixed $ids Candidate identifiers.
	 * @return list<int>
	 */
	private function normalize_delete_ids( $ids ) {
		return array_values( array_unique( array_filter( array_map( 'intval', (array) $ids ) ) ) );
	}

	/**
	 * Delete item media with either owned or explicitly borrowed staging.
	 *
	 * @param int  $item_id Exact item owner.
	 * @param bool $defer_physical_cleanup Whether the caller owns the transaction.
	 * @return bool|int[]|WP_Error Existing logical deletion result.
	 */
	public function delete_all_media_for_item( $item_id, $defer_physical_cleanup = false ) {
		global $wpdb;
		$owns_transaction = ! $defer_physical_cleanup;
		if ( ( $owns_transaction ? false : true ) !== Free_Library_Transaction_State::is_active( $wpdb ) ) {
			$result = new WP_Error( 'library_media_delete_transaction_failed', __( 'The media deletion transaction could not be started.', 'free-library' ), array( 'status' => 500 ) );
			return $result;
		}
		$transaction_open  = false;
		$commit_attempted  = false;
		$result            = null;
		$rollback_database = $wpdb;
		$db_manager        = Free_Library_Database::instance();
		$versions_table    = $db_manager->get_table_name( 'item_versions' );
		$item_id           = (int) $item_id;
		$writable          = free_library_assert_item_library_writable( $item_id );
		if ( is_wp_error( $writable ) ) {
			return $writable;
		}
		try {
			if ( $owns_transaction ) {
				$transaction_open = true;
				if ( ! $this->media_deletion_control( 'START TRANSACTION' ) ) {
					$result = new WP_Error( 'library_media_delete_transaction_failed', __( 'The media deletion transaction could not be started.', 'free-library' ), array( 'status' => 500 ) );
					return $result;
				}
			}
			$wpdb->last_error = '';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Current transaction requires uncached evidence from a plugin-owned table with prepared item values.
			$version_ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$versions_table} WHERE item_id = %d ORDER BY id ASC FOR UPDATE", $item_id ) );
			if ( ! is_array( $version_ids ) || ! empty( $wpdb->last_error ) ) {
				$result = new WP_Error( 'library_version_lookup_failed', __( 'The item media could not be checked before deletion.', 'free-library' ), array( 'status' => 503 ) );
				return $result;
			}

			$reference_guard = $this->assert_versions_deletable( $version_ids, array( $item_id ) );
			if ( is_wp_error( $reference_guard ) ) {
				$result = $reference_guard;
				return $result;
			}

			$staged_ids = array();
			if ( ! empty( $version_ids ) ) {
				$deleted = $this->delete_versions( $version_ids, $item_id, true );
				if ( is_wp_error( $deleted ) || false === $deleted ) {
						$result = $deleted;
						return $result;
				}
				$staged_ids = (array) $deleted;
			}

			if ( ! $owns_transaction ) {
				return $staged_ids;
			}
			$commit_attempted = true;
			if ( ! $this->media_deletion_control( 'COMMIT AND NO CHAIN NO RELEASE' ) ) {
				$result = new WP_Error( 'library_media_delete_commit_failed', __( 'The media deletion request could not be committed.', 'free-library' ), array( 'status' => 500 ) );
				return $result;
			}
			$transaction_open = false;
			if ( $staged_ids ) {
				try {
					$cleanup = $this->finalize_pending_deletions( $staged_ids );
					if ( is_wp_error( $cleanup ) ) {
						// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Fixed diagnostic contains no provider or database details.
						error_log( 'Free Library media cleanup deferred.' );
						$this->schedule_deletion_retry();
					}
				} catch ( Throwable $error ) {
					// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Fixed diagnostic contains no provider or database details.
					error_log( 'Free Library media cleanup deferred.' );
					$this->schedule_deletion_retry();
				}
			}
			return true;
		} finally {
			$this->rollback_all_media_deletion( $rollback_database, $transaction_open, $commit_attempted, $result );
		}
	}

	/**
	 * Close owned all-media staging while preserving uncertain completion.
	 *
	 * @param wpdb  $database Database object captured before staging.
	 * @param bool  $transaction_open Whether this operation still owns an open unit.
	 * @param bool  $commit_attempted Whether a commit receipt was requested.
	 * @param mixed $result Current result whose error data may require qualification.
	 * @return void
	 */
	private function rollback_all_media_deletion( $database, bool &$transaction_open, bool $commit_attempted, $result ): void {
		if ( ! $transaction_open ) {
			return;
		}
		$transaction_open = false;
		$active           = Free_Library_Transaction_State::is_active( $database );
		$closed           = false === $active || ( true === $active && $this->media_deletion_control( 'ROLLBACK AND NO CHAIN NO RELEASE' ) );
		if ( ! $closed || $commit_attempted ) {
			if ( is_wp_error( $result ) ) {
				$data                        = (array) $result->get_error_data();
				$data['transaction_outcome'] = 'unverified';
				$result->add_data( $data );
			}
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Fixed diagnostic contains no provider or database details.
			error_log( 'Free Library media deletion transaction outcome unverified.' );
		}
	}

	/**
	 * Normalize the server-only processing context used by private LMS documents.
	 *
	 * @param mixed $is_private Whether the provider object is private.
	 * @param mixed $options Internal LMS document processing options.
	 * @return array<string, mixed>|null|WP_Error Validated context, no context, or an error.
	 */
	private function get_lms_document_processing_context( $is_private, $options ) {
		if ( ! is_array( $options ) || empty( $options['lms_document_upload'] ) ) {
			return null;
		}

		$expected_size     = $options['expected_size'] ?? null;
		$expected_filename = $options['expected_filename'] ?? null;
		$expected_mime     = $options['expected_mime'] ?? null;
		$expected_sha256   = $options['expected_sha256'] ?? null;
		if ( ! $is_private
			|| 'resource' !== ( $options['private_archive_purpose'] ?? null )
			|| ! is_callable( $options['prepare_provider_write'] ?? null )
			|| ! is_int( $expected_size ) || $expected_size < 1
			|| ! is_string( $expected_filename ) || '' === $expected_filename
			|| ! is_string( $expected_mime ) || '' === $expected_mime
			|| ( null !== $expected_sha256 && ( ! is_string( $expected_sha256 ) || 1 !== preg_match( '/^[a-f0-9]{64}$/D', $expected_sha256 ) ) ) ) {
			return new WP_Error( 'lms_document_processing_context_invalid', __( 'The protected LMS document processing context is invalid.', 'free-library' ), array( 'status' => 400 ) );
		}

		return $options;
	}
	/**
	 * Process a Google Drive object and return its canonical file details.
	 *
	 * @param mixed $gdrive_id The provider file identifier.
	 * @param mixed $auto_select_cover Whether to select a generated cover automatically.
	 * @param mixed $is_private Whether the resulting provider object should be private.
	 * @param mixed $force_encryption Whether to force encryption before storage.
	 * @param mixed $lms_document_options Server-only processing context for an LMS document.
	 * @param mixed $private_pdf_processing_filename Server-only staged filename for the private PDF processing limit.
	 * @return mixed Raw processing result; callers validate processed data or an error.
	 */
	public function process_gdrive_file( $gdrive_id, $auto_select_cover = false, $is_private = false, $force_encryption = false, $lms_document_options = null, $private_pdf_processing_filename = null ) {
		if ( empty( $gdrive_id ) ) {
			return new WP_Error( 'no_gdrive_id', __( 'Google Drive file ID is required.', 'free-library' ), array( 'status' => 400 ) );
		}

		$document_options = $this->get_lms_document_processing_context( $is_private, $lms_document_options );
		if ( is_wp_error( $document_options ) ) {
			return $document_options;
		}
		$processing_filename = null;
		if ( null !== $private_pdf_processing_filename ) {
			if ( ! $force_encryption || null !== $lms_document_options
				|| ! is_string( $private_pdf_processing_filename ) || '' === trim( $private_pdf_processing_filename )
				|| false !== strpos( $private_pdf_processing_filename, "\0" )
				|| false !== strpos( $private_pdf_processing_filename, '/' ) || false !== strpos( $private_pdf_processing_filename, '\\' ) ) {
				return new WP_Error( 'private_pdf_processing_context_invalid', __( 'The protected PDF processing context is invalid.', 'free-library' ), array( 'status' => 400 ) );
			}
			$processing_filename = sanitize_file_name( $private_pdf_processing_filename );
			if ( '' === $processing_filename ) {
				return new WP_Error( 'private_pdf_processing_context_invalid', __( 'The protected PDF processing context is invalid.', 'free-library' ), array( 'status' => 400 ) );
			}
		}

		$gdrive_api = Free_Library_Google_Drive_API::instance();
		if ( ! $gdrive_api->is_authorized() ) {
			return new WP_Error( 'gdrive_error', __( 'Google Drive API is not configured or authorized.', 'free-library' ), array( 'status' => 500 ) );
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';

		// The extra fields say where the file came from. They are read before the object is replaced.
		$details_fields = ( $document_options ? 'id,name,mimeType,size,trashed' : 'name, mimeType, size' ) . ',originalFilename,createdTime,md5Checksum,sha256Checksum';
		$details        = $gdrive_api->get_file_details( $gdrive_id, $details_fields );
		if ( is_wp_error( $details ) ) {
			return new WP_Error( 'gdrive_details_failed', __( 'Failed to get file details from Google Drive: ', 'free-library' ) . $details->get_error_message(), array( 'status' => 500 ) );
		}
		if ( ! is_object( $details ) || ! method_exists( $details, 'getName' ) || ! method_exists( $details, 'getMimeType' ) || ! method_exists( $details, 'getSize' ) ) {
			return new WP_Error( 'gdrive_details_failed', __( 'Google Drive returned incomplete file details.', 'free-library' ), array( 'status' => 502 ) );
		}
		$original_filename = $details->getName();
		$file_type         = $details->getMimeType();
		$file_size         = (int) $details->getSize();
		if ( $document_options ) {
			if ( ! method_exists( $details, 'getId' ) || ! method_exists( $details, 'getTrashed' )
				|| (string) $details->getId() !== (string) $gdrive_id || $details->getTrashed()
				|| (string) $original_filename !== (string) $document_options['expected_filename']
				|| strtolower( trim( (string) $file_type ) ) !== strtolower( trim( (string) $document_options['expected_mime'] ) ) ) {
				return new WP_Error( 'lms_document_provider_mismatch', __( 'The Drive document no longer matches its staged declaration.', 'free-library' ), array( 'status' => 409 ) );
			}
			if ( $file_size !== (int) $document_options['expected_size'] ) {
				return new WP_Error( 'lms_document_size_mismatch', __( 'The Drive document size does not match its staged declaration.', 'free-library' ), array( 'status' => 409 ) );
			}
		}

		if ( ! $document_options && $file_size < 1 ) {
			// Drive has the file, empty, before its bytes arrive.
			return new WP_Error( 'gdrive_upload_incomplete', __( 'No file arrived. Choose it again; if that does not help, it may be larger than this server accepts.', 'free-library' ), array( 'status' => 409 ) );
		}

		$arrival = self::gdrive_arrival( $details );

		$file_name_for_upload = $original_filename;
		$file_name_no_ext     = pathinfo( $original_filename, PATHINFO_FILENAME );
		$is_encrypted         = false;
		$mime_type_for_upload = $file_type;
		$previews             = array();
		$extracted_metadata   = null;

		$file_ext         = strtolower( pathinfo( $original_filename, PATHINFO_EXTENSION ) );
		$is_pdf           = ( 'application/pdf' === $file_type || 'pdf' === $file_ext );
		$is_epub          = 'epub' === $file_ext || in_array( strtolower( $file_type ), array( 'application/epub+zip', 'application/x-epub+zip' ), true );
		$should_encrypt   = (bool) $force_encryption || free_library_should_encrypt( $file_type, $file_size, $original_filename );
		$needs_processing = $is_pdf || $is_epub || $should_encrypt || strpos( $file_type, 'image/' ) === 0;

		$processing_limit = max(
			1,
			(int) apply_filters(
				'free_library_max_gdrive_processing_bytes',
				128 * MB_IN_BYTES,
				$file_type,
				$processing_filename ?? $original_filename
			)
		);
		if ( $needs_processing && ( $file_size < 1 || $file_size > $processing_limit ) ) {
			return new WP_Error(
				'gdrive_processing_size_limit',
				__( 'This file requires server-side processing and exceeds the configured processing limit.', 'free-library' ),
				array(
					'status'        => 413,
					'maximum_bytes' => $processing_limit,
				)
			);
		}

		$gdrive_result                = null;
		$selected_thumbnail_id        = 0;
		$selected_thumbnail_gdrive_id = null;
		$previews                     = array();

		if ( ! $needs_processing ) {
			try {
				$client  = $gdrive_api->get_client();
				$service = new Google_Service_Drive( $client );

				if ( ! $is_private ) {
					$permission = new Google_Service_Drive_Permission(
						array(
							'type' => 'anyone',
							'role' => 'reader',
						)
					);
					$service->permissions->create( $gdrive_id, $permission );
				}

				return array(
					'gdrive_file_id'      => $gdrive_id,
					'is_encrypted'        => false,
					'original_filename'   => $original_filename,
					'previews'            => array(),
					'extracted_metadata'  => $extracted_metadata,
					'thumbnail_id'        => 0,
					'thumbnail_path'      => '',
					'thumbnail_url'       => '',
					'thumbnail_gdrive_id' => null,
					'og_attachment_id'    => 0,
					'message'             => 'File processed successfully (skipped).',
					'arrival'             => $arrival,
				);

			} catch ( Exception $e ) {
				error_log( 'Free Library: Failed to set permissions in fast-path: ' . $e->getMessage() );
			}
		}

		$temp_file_path = wp_tempnam( $original_filename );
		if ( ! $temp_file_path ) {
			return new WP_Error( 'temp_file_error', __( 'Could not create temporary file.', 'free-library' ), array( 'status' => 500 ) );
		}

		$download_result = $document_options
			? $gdrive_api->download_file_to_path_bounded( $gdrive_id, $temp_file_path, (int) $document_options['expected_size'] )
			: $gdrive_api->download_file_to_path( $gdrive_id, $temp_file_path );
		if ( is_wp_error( $download_result ) ) {
			unlink( $temp_file_path );
			if ( $document_options && 'gdrive_bounded_download_limit' === $download_result->get_error_code() ) {
				return new WP_Error( 'lms_document_size_mismatch', __( 'The downloaded document size exceeds its staged declaration.', 'free-library' ), array( 'status' => 409 ) );
			}
			return new WP_Error( 'gdrive_download_failed', __( 'Failed to download file from Google Drive: ', 'free-library' ) . $download_result->get_error_message(), array( 'status' => 500 ) );
		}

		$original_sha256 = null;
		if ( $document_options ) {
			clearstatcache( true, $temp_file_path );
			$downloaded_size = filesize( $temp_file_path );
			$original_sha256 = hash_file( 'sha256', $temp_file_path );
			if ( false === $downloaded_size || (int) $downloaded_size !== (int) $document_options['expected_size']
				|| ! is_int( $download_result ) || $download_result !== (int) $document_options['expected_size'] ) {
				unlink( $temp_file_path );
				return new WP_Error( 'lms_document_size_mismatch', __( 'The downloaded document size does not match its staged declaration.', 'free-library' ), array( 'status' => 409 ) );
			}
			if ( ! is_string( $original_sha256 ) || 1 !== preg_match( '/^[a-f0-9]{64}$/D', $original_sha256 ) ) {
				unlink( $temp_file_path );
				return new WP_Error( 'lms_document_hash_unavailable', __( 'The downloaded document checksum could not be verified.', 'free-library' ), array( 'status' => 502 ) );
			}
			if ( isset( $document_options['expected_sha256'] )
				&& ! hash_equals( (string) $document_options['expected_sha256'], $original_sha256 ) ) {
				unlink( $temp_file_path );
				return new WP_Error( 'lms_document_hash_mismatch', __( 'The downloaded document does not match its staged checksum.', 'free-library' ), array( 'status' => 409 ) );
			}
		}

		// The download is the file as it came. Drive's facts may be of an earlier state of it.
		$arrived_sha256 = $original_sha256 ?? hash_file( 'sha256', $temp_file_path );
		$arrived_size   = filesize( $temp_file_path );
		if ( is_string( $arrived_sha256 ) ) {
			$arrival['content_hash'] = 'sha256:' . $arrived_sha256;
		}
		if ( is_int( $arrived_size ) ) {
			$arrival['size'] = $arrived_size;
		}

		// This is a bounded static feature report, not a renderer probe. It
		// helps callers distinguish storage readiness from likely decoder
		// requirements without pretending that the deployed browser rendered
		// the document successfully.
		$detected_pdf_features = $is_pdf ? $this->detect_pdf_filter_features( $temp_file_path ) : array();

		if ( $is_epub ) {
			$epub_validation = Free_Library_EPUB_Validator::validate( $temp_file_path );
			if ( is_wp_error( $epub_validation ) ) {
				unlink( $temp_file_path );
				return $epub_validation;
			}
			if ( $document_options ) {
				// LMS documents keep metadata and TOC extraction while refusing
				// the extractor's ordinary public temporary-cover storage.
				$extracted_metadata = Free_Library_EPUB_Extractor::extract( $temp_file_path, new stdClass() );
			} else {
				$extracted_metadata = Free_Library_EPUB_Extractor::extract( $temp_file_path );
			}
			if ( ! empty( $extracted_metadata['cover'] ) ) {
				$previews[] = $extracted_metadata['cover'];
			}
		}

		if ( $is_pdf && ! $document_options ) {
			$cover_results = free_library_generate_pdf_covers( $temp_file_path, $file_name_no_ext );
			if ( ! is_wp_error( $cover_results ) ) {
				foreach ( $cover_results as $cover ) {
					$previews[] = array(
						'id'   => $cover['path'],
						'url'  => $cover['url'],
						'path' => $cover['path'],
					);
				}
			} else {
				error_log( 'Free Library: PDF Cover Gen Error from process_gdrive_file: ' . $cover_results->get_error_message() );
			}
		}

		$selected_thumbnail_path = '';
		if ( ! empty( $previews ) && $auto_select_cover ) {
			$selected_thumbnail_path = $previews[0]['path'];

			// Delete the unused generated previews immediately.
			$preview_count = count( $previews );
			for ( $i = 1; $i < $preview_count; $i++ ) {
				$this->local_storage->delete_file( $previews[ $i ]['path'] );
			}
			$previews = array(); // Hide from UI response.
		}

		if ( $should_encrypt ) {
			$plaintext_content = file_get_contents( $temp_file_path );
			$encrypted_content = false === $plaintext_content
				? new WP_Error( 'encryption_read_failed', __( 'The plaintext file could not be read for encryption.', 'free-library' ) )
				: free_library_encrypt( $plaintext_content );
			if ( ! is_wp_error( $encrypted_content ) ) {
				$written = @file_put_contents( $temp_file_path, $encrypted_content );
				if ( false === $written || strlen( $encrypted_content ) !== $written ) {
					$encrypted_content = new WP_Error( 'encryption_write_failed', __( 'The encrypted file could not be written completely.', 'free-library' ) );
				}
			}
			if ( is_wp_error( $encrypted_content ) ) {
				error_log( 'Free Library: Encryption failed in process_gdrive_file: ' . $encrypted_content->get_error_message() );
				@unlink( $temp_file_path );
				foreach ( $previews as $preview ) {
					$this->local_storage->delete_file( $preview['path'] );
				}
				if ( $selected_thumbnail_path ) {
					$this->local_storage->delete_file( $selected_thumbnail_path );
				}
				return $force_encryption
					? new WP_Error( 'private_encryption_failed', __( 'The private file could not be encrypted.', 'free-library' ), array( 'status' => 503 ) )
					: new WP_Error( 'encryption_failed', __( 'The file could not be encrypted.', 'free-library' ), array( 'status' => 500 ) );
			}
			clearstatcache( true, $temp_file_path );
			$file_name_for_upload = $original_filename . '.enc';
			$is_encrypted         = true;
			$mime_type_for_upload = 'application/octet-stream';
		}

		$canonical_sha256  = null;
		$canonical_size    = null;
		$archive_folder_id = null;
		if ( $document_options ) {
			clearstatcache( true, $temp_file_path );
			$canonical_size   = filesize( $temp_file_path );
			$canonical_sha256 = hash_file( 'sha256', $temp_file_path );
			if ( false === $canonical_size || (int) $canonical_size < 1 || ! is_string( $canonical_sha256 )
				|| 1 !== preg_match( '/^[a-f0-9]{64}$/D', $canonical_sha256 ) ) {
				@unlink( $temp_file_path );
				foreach ( $previews as $preview ) {
					$this->local_storage->delete_file( $preview['path'] );
				}
				if ( $selected_thumbnail_path ) {
					$this->local_storage->delete_file( $selected_thumbnail_path );
				}
				return new WP_Error( 'lms_document_canonical_checksum_failed', __( 'The processed document checksum could not be verified.', 'free-library' ), array( 'status' => 502 ) );
			}
			try {
				$archive_folder_id = call_user_func( $document_options['prepare_provider_write'] );
			} catch ( Throwable $error ) {
				$archive_folder_id = new WP_Error( 'lms_document_archive_unavailable', __( 'The private resource archive could not be resolved.', 'free-library' ), array( 'status' => 503 ) );
			}
			if ( is_wp_error( $archive_folder_id ) ) {
				@unlink( $temp_file_path );
				foreach ( $previews as $preview ) {
					$this->local_storage->delete_file( $preview['path'] );
				}
				if ( $selected_thumbnail_path ) {
					$this->local_storage->delete_file( $selected_thumbnail_path );
				}
				return $archive_folder_id;
			}
			if ( ! is_string( $archive_folder_id ) || ! Free_Library_Google_Drive_API::is_valid_archive_folder_option( $archive_folder_id ) ) {
				@unlink( $temp_file_path );
				foreach ( $previews as $preview ) {
					$this->local_storage->delete_file( $preview['path'] );
				}
				if ( $selected_thumbnail_path ) {
					$this->local_storage->delete_file( $selected_thumbnail_path );
				}
				return new WP_Error( 'lms_document_archive_unavailable', __( 'The private resource archive could not be resolved.', 'free-library' ), array( 'status' => 503 ) );
			}
		}
		if ( $document_options ) {
			$gdrive_result = $gdrive_api->upload_file(
				$temp_file_path,
				$file_name_for_upload,
				$mime_type_for_upload,
				1 * 1024 * 1024,
				$is_private,
				$archive_folder_id,
				'resource'
			);
		} else {
			$gdrive_result = $gdrive_api->upload_file( $temp_file_path, $file_name_for_upload, $mime_type_for_upload, 1 * 1024 * 1024, $is_private );
		}
		if ( is_wp_error( $gdrive_result ) || ! is_array( $gdrive_result ) || empty( $gdrive_result['id'] ) ) {
			unlink( $temp_file_path );
			if ( ! empty( $previews ) ) {
				foreach ( $previews as $p ) {
					$this->local_storage->delete_file( $p['path'] );
				}
			}
			// An auto-selected cover was moved out of $previews; it is still
			// this failed operation's temporary file.
			if ( $selected_thumbnail_path ) {
				$this->local_storage->delete_file( $selected_thumbnail_path );
			}
			$detail = is_wp_error( $gdrive_result ) ? ': ' . $gdrive_result->get_error_message() : '';
			return new WP_Error( 'gdrive_upload_failed', __( 'Google Drive re-upload failed', 'free-library' ) . $detail, array( 'status' => 500 ) );
		}

		$replacement_id = (string) $gdrive_result['id'];
		if ( ! $document_options ) {
			$replacement_guard = Free_Library_External_Media_Cleanup::enqueue_google_drive_orphan_guard(
				$replacement_id,
				'gdrive_processing_uncommitted_replacement'
			);
			if ( is_wp_error( $replacement_guard ) ) {
				try {
					$gdrive_api->delete_file( $replacement_id );
				} catch ( Throwable $error ) {
					// The original failure remains authoritative after best-effort compensation.
					unset( $error );
				}
					@unlink( $temp_file_path );
				foreach ( $previews as $preview ) {
					$this->local_storage->delete_file( $preview['path'] );
				}
				if ( $selected_thumbnail_path ) {
					$this->local_storage->delete_file( $selected_thumbnail_path );
				}
					return new WP_Error( 'gdrive_cleanup_journal_failed', __( 'The processed Google Drive object could not be journalled safely.', 'free-library' ), array( 'status' => 503 ) );
			}
			$source_retirement = Free_Library_External_Media_Cleanup::enqueue_google_drive_retirement(
				$gdrive_id,
				'gdrive_processing_replaced_source'
			);
			if ( is_wp_error( $source_retirement ) ) {
				Free_Library_External_Media_Cleanup::process_google_drive_id( $replacement_id, true );
				@unlink( $temp_file_path );
				foreach ( $previews as $preview ) {
					$this->local_storage->delete_file( $preview['path'] );
				}
				if ( $selected_thumbnail_path ) {
					$this->local_storage->delete_file( $selected_thumbnail_path );
				}
				return new WP_Error( 'gdrive_cleanup_journal_failed', __( 'The original Google Drive object could not be journalled safely.', 'free-library' ), array( 'status' => 503 ) );
			}
		}

		unlink( $temp_file_path );

		$result = array(
			'gdrive_file_id'            => $replacement_id,
			'is_encrypted'              => $is_encrypted,
			'original_filename'         => $original_filename,
			'previews'                  => $previews,
			'extracted_metadata'        => $extracted_metadata,
			'thumbnail_path'            => $selected_thumbnail_path,
			'thumbnail_url'             => $selected_thumbnail_path ? $this->local_storage->get_url( $selected_thumbnail_path ) : '',
			'thumbnail_id'              => 0,
			'thumbnail_gdrive_id'       => null,
			'og_attachment_id'          => 0,
			'cleanup_replaced_source'   => $gdrive_id,
			'cleanup_replacement_guard' => $replacement_id,
			'detected_pdf_features'     => $detected_pdf_features,
			'message'                   => 'File processed successfully.',
			'arrival'                   => $arrival,
		);
		if ( $document_options ) {
			$result['original_sha256']  = $original_sha256;
			$result['canonical_sha256'] = $canonical_sha256;
			$result['canonical_size']   = (int) $canonical_size;
		}
		return $result;
	}

	/**
	 * What Google Drive says about a file that arrived, for its record. The
	 * caller takes it out of the result before it answers.
	 *
	 * @param object $details Drive file.
	 * @return array{size:int,content_hash?:string,facts:array{drive:array<string,string>}}
	 */
	private static function gdrive_arrival( object $details ): array {
		$said = static fn( string $getter ): string => method_exists( $details, $getter ) ? (string) $details->$getter() : '';
		$drive = array_filter(
			array(
				'name'        => $said( 'getName' ),
				'uploaded_as' => $said( 'getOriginalFilename' ),
				'created'     => $said( 'getCreatedTime' ),
				'md5'         => $said( 'getMd5Checksum' ),
				'type'        => $said( 'getMimeType' ),
			),
			static fn( string $value ): bool => '' !== $value
		);
		$arrival = array(
			'size'  => (int) $said( 'getSize' ),
			'facts' => array( 'drive' => $drive ),
		);
		$sha256  = $said( 'getSha256Checksum' );
		if ( '' !== $sha256 ) {
			$arrival['content_hash'] = 'sha256:' . $sha256;
		}
		return $arrival;
	}

	/**
	 * Detect a finite set of PDF filter tokens without parsing or executing the
	 * document. The processing ceiling already bounds the file size; chunked
	 * reads avoid a second whole-file allocation.
	 *
	 * @param mixed $path Current bounded local file path.
	 * @return list<string>
	 */
	private function detect_pdf_filter_features( $path ) {
		$tokens   = array(
			'/CCITTFaxDecode' => 'ccitt_fax',
			'/DCTDecode'      => 'jpeg_dct',
			'/FlateDecode'    => 'flate',
			'/JBIG2Decode'    => 'jbig2',
			'/JPXDecode'      => 'jpeg2000_jpx',
		);
		$detected = array();
		$handle   = @fopen( $path, 'rb' );
		if ( false === $handle ) {
			return $detected;
		}

		$overlap = '';
		try {
			while ( ! feof( $handle ) ) {
				$chunk = fread( $handle, 1024 * 1024 );
				if ( false === $chunk ) {
					return array();
				}
				$window = $overlap . $chunk;
				foreach ( $tokens as $token => $feature ) {
					if ( ! isset( $detected[ $feature ] ) && false !== strpos( $window, $token ) ) {
						$detected[ $feature ] = true;
					}
				}
				$overlap = substr( $window, -32 );
			}
		} finally {
			fclose( $handle );
		}

		$features = array_keys( $detected );
		sort( $features, SORT_STRING );
		return $features;
	}

	/**
	 * Construct the existing bounded title and author folder label.
	 *
	 * @param mixed $item_id Existing item identity.
	 * @param mixed $title Existing title input.
	 * @param mixed $author_string Existing contributor text.
	 * @param mixed $prefix Existing folder prefix.
	 * @return string
	 */
	public function generate_gdrive_folder_name( $item_id, $title, $author_string = '', $prefix = '' ) {
		$clean_title = sanitize_title( substr( $title, 0, 50 ) ); // Limit title length.

		// Sanitize author (take first author if multiple, simplify string).
		$clean_author = '';
		if ( ! empty( $author_string ) ) {
			$authors      = explode( ',', $author_string );
			$first_author = trim( $authors[0] );
			$clean_author = '_' . sanitize_title( $first_author );
		}

		// Format: [Prefix]_[ID]_[Title]_[Author]
		// Example: 104_War_and_Peace_Tolstoy
		// Example: course_89_History_101.
		return $prefix . $item_id . '_' . $clean_title . $clean_author;
	}

	/**
	 * Resolve the configured provider folder after checked taxonomy reads.
	 *
	 * @param mixed $item_id Existing item identity.
	 * @param mixed $title Existing item title.
	 * @param mixed $type_slug Existing taxonomy slug.
	 * @param mixed $parent_id Existing parent identity.
	 * @return mixed
	 */
	public function resolve_item_folder( $item_id, $title, $type_slug, $parent_id ) {
		// Resolve taxonomy before touching the provider. A failed type read must
		// not trigger parent-folder discovery or self-healing folder creation.
		$archetype = 'singular';
		if ( '' !== (string) $type_slug ) {
			$taxonomy_service = new Free_Library_Taxonomy_Service();
			$type_result      = $taxonomy_service->get_term_id_by_slug_result( $type_slug );
			if ( $type_result['query_failed'] ) {
				return $this->taxonomy_resolution_error();
			}
			if ( $type_result['found'] && (int) $type_result['value'] > 0 ) {
				$archetype_result = $taxonomy_service->get_term_archetype_result( (int) $type_result['value'] );
				if ( $archetype_result['query_failed'] ) {
					return $this->taxonomy_resolution_error();
				}
				if ( $archetype_result['found'] && '' !== (string) $archetype_result['value'] ) {
					$archetype = $archetype_result['value'];
				}
			}
		}

		$gdrive_api = Free_Library_Google_Drive_API::instance();
		if ( ! $gdrive_api->is_authorized() ) {
			return null;
		}

		$main_folder_id = get_option( 'free_library_google_drive_folder_id' );
		if ( ! $main_folder_id ) {
			return null;
		}

		$target_parent_folder_id = $main_folder_id;
		$folder_prefix           = '';
		$should_create_folder    = false;

		// Fetch item author for folder naming.
		global $wpdb;
		$db_manager        = Free_Library_Database::instance();
		$items_table       = $db_manager->get_table_name( 'items' );
		$item_row          = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT item_author, is_recommendation FROM %i WHERE id = %d',
				$items_table,
				$item_id
			)
		);
		$item_author       = $item_row ? $item_row->item_author : '';
		$is_recommendation = $item_row ? $item_row->is_recommendation : 0;

		// 1. Determine Parent Folder Context (Nesting)
		if ( $parent_id > 0 ) {
			// Logic: If parent is a container, we might need to put this inside the parent's folder.
			$terms_table = $db_manager->get_table_name( 'terms' );
			$rel_table   = $db_manager->get_table_name( 'term_relationships' );

			$parent_data = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT i.title, i.item_author, t.slug as type_slug\nFROM %i i\nINNER JOIN %i r ON i.id = r.item_id\nINNER JOIN %i t ON r.term_id = t.term_id AND t.taxonomy = 'type'\nWHERE i.id = %d LIMIT 1",
					$items_table,
					$rel_table,
					$terms_table,
					$parent_id
				)
			);

			if ( $parent_data ) {
				// Prefer the parent folder for Course/Periodical children; retain root fallback.
				if ( in_array( $parent_data->type_slug, array( 'course', 'periodical', 'session', 'lesson' ) ) ) {

					// Determine parent folder prefix based on its type.
					$parent_prefix = '';
					if ( 'course' === $parent_data->type_slug ) {
						$parent_prefix = 'course_';
					} elseif ( 'periodical' === $parent_data->type_slug ) {
						$parent_prefix = 'periodical_';
					} elseif ( 'session' === $parent_data->type_slug ) {
						$parent_prefix = 'session_'; // For sub-sessions.
					} elseif ( 'lesson' === $parent_data->type_slug ) {
						$parent_prefix = 'lesson_';
					}

					// Find Parent Folder.
					$found_parent = $gdrive_api->find_item_subfolder_by_id( $parent_id, $main_folder_id, $parent_prefix );

					// Self-healing: Create parent folder if missing.
					if ( ! $found_parent ) {
						$p_folder_name = $this->generate_gdrive_folder_name( $parent_id, $parent_data->title, $parent_data->item_author, $parent_prefix );
						$found_parent  = $gdrive_api->create_folder( $p_folder_name, $main_folder_id );
					}

					if ( $found_parent && ! is_wp_error( $found_parent ) ) {
						$target_parent_folder_id = $found_parent;
					}
				}
			}
		}

		// Preferred placement when provider lookup/creation succeeds:
		// containers and singular items get a folder; units prefer their parent.
		// Auxiliary items use the selected parent directly. Recommendations
		// change the prefix only for the archetypes admitted by the gate below.
		// Lookup/creation failure retains the configured parent/root fallback.

		if ( Free_Library_Type_Registry::is_container( $archetype ) || 'unit' === $archetype || 'singular' === $archetype ) {
			$should_create_folder = true;

			// Determine Prefix.
			if ( $is_recommendation ) {
				$folder_prefix = 'recomm_';
			} elseif ( 'course' === $type_slug ) {
				$folder_prefix = 'course_';
			} elseif ( 'periodical' === $type_slug ) {
				$folder_prefix = 'periodical_';
			} elseif ( 'periodical-issue' === $type_slug ) {
				$folder_prefix = 'issue_';
			} elseif ( 'session' === $type_slug ) {
				$folder_prefix = 'session_';
			} elseif ( 'lesson' === $type_slug ) {
				$folder_prefix = 'lesson_';
			} else {
				$folder_prefix = ''; // Standard Books/Videos have no type prefix, just ID_Title.
			}
		}

		// Auxiliary items (Handouts) imply $should_create_folder = false.
		// They will return $target_parent_folder_id, placing the file inside the Course/Session folder.

		if ( $should_create_folder ) {
			$folder_name = $this->generate_gdrive_folder_name( $item_id, $title, $item_author, $folder_prefix );

			// Search specifically within the target parent (Root or Course Folder).
			$found_id = $gdrive_api->find_item_subfolder_by_id( $item_id, $target_parent_folder_id, $folder_prefix );

			if ( $found_id && ! is_wp_error( $found_id ) ) {
				return $found_id;
			} else {
				$created = $gdrive_api->create_folder( $folder_name, $target_parent_folder_id );
				if ( ! is_wp_error( $created ) ) {
					return $created;
				}
			}
		}

		// If no folder created, return the parent (files go here directly).
		return $target_parent_folder_id;
	}

	/**
	 * Return an internal error that callers can propagate without SQL detail.
	 *
	 * @return WP_Error
	 */
	private function taxonomy_resolution_error() {
		return new WP_Error( 'free_library_taxonomy_resolution_failed', __( 'The item type could not be resolved.', 'free-library' ), array( 'status' => 500 ) );
	}

	/**
	 * Prove the keeper and retire competing ready subtitles for its exact track.
	 *
	 * Borrow caller transactions or own only this short retirement unit. Current
	 * item/version locks precede passive LMS inspection. Managed or referenced
	 * versions remain ready; retirement never rewrites their owning workflows.
	 *
	 * @param mixed $item_id Current item identifier; validated as a positive database integer.
	 * @param mixed $language_code Nullable track language; validated before normalization.
	 * @param mixed $timeline_group Nullable track timeline; validated before normalization.
	 * @param mixed $keep_version_id Exact keeper identifier; validated as a positive database integer.
	 * @return int|WP_Error Native retirement count or finite completion failure.
	 */
	public function enforce_canonical_subtitle( $item_id, $language_code, $timeline_group, $keep_version_id ) {
		global $wpdb;
		$error_item_id = $this->is_media_database_integer( $item_id ) ? (int) $item_id : 0;
		if ( $error_item_id < 1 || ! $this->is_media_database_integer( $keep_version_id ) || (int) $keep_version_id < 1
			|| ( null !== $language_code && ! is_string( $language_code ) ) || ( null !== $timeline_group && ! is_string( $timeline_group ) ) ) {
			return $this->media_version_persistence_error( $error_item_id );
		}
		$item_id         = $error_item_id;
		$keep_version_id = (int) $keep_version_id;
		$database        = $wpdb;
		$actor           = get_current_user_id();
		$owned           = false;
		$started         = false;
		$committing      = false;
		$previous        = null;
		$result          = $this->media_version_persistence_error( $item_id );
		$scope           = static function () use ( $database, $actor ): bool {
			return ( $GLOBALS['wpdb'] ?? null ) === $database
				&& get_current_user_id() === $actor
				&& ( $GLOBALS['wpdb'] ?? null ) === $database;
		};
		$unknown         = static function () use ( $item_id ): WP_Error {
			return new WP_Error(
			'media_version_save_failed',
				__( 'The media version could not be saved.', 'free-library' ),
				array(
					'status'              => 500,
					'item_id'             => $item_id,
					'transaction_outcome' => 'unknown',
				)
			);
		};
		try {
			$previous       = $database->suppress_errors( true );
			$language_code  = free_library_normalize_language_code( $language_code, 'und' );
			$timeline_group = sanitize_key( $timeline_group );
			$timeline_group = $timeline_group ? $timeline_group : 'original';
			do {
				if ( ! $scope() ) {
					break;
				}
				$initial = Free_Library_Transaction_State::is_active( $database );
				if ( ! $scope() || null === $initial ) {
					break;
				}
				$db       = Free_Library_Database::instance();
				$items    = $db->get_table_name( 'items' );
				$versions = $db->get_table_name( 'item_versions' );
				foreach ( array( $items, $versions ) as $table ) {
					if ( ! $scope() || ! is_string( $table ) || '' === $table ) {
						break 2;
					}
					$engine = $this->checked_media_database_operation(
						static function () use ( $database, $table ) {
							$database->last_result = array();
							$count                 = $database->query( $database->prepare( 'SELECT TABLE_NAME AS table_name,ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND CAST(TABLE_NAME AS BINARY)=CAST(%s AS BINARY) LIMIT 2', $table ) );
							return array( $count, $database->last_result );
						},
						$item_id
					);
					if ( ! $scope() || ! is_array( $engine ) || array( 0, 1 ) !== array_keys( $engine ) || 1 !== $engine[0] || ! is_array( $engine[1] ) || array( 0 ) !== array_keys( $engine[1] ) || ! $engine[1][0] instanceof stdClass || stdClass::class !== get_class( $engine[1][0] ) || array(
						'table_name' => $table,
						'engine'     => 'InnoDB',
					) !== get_object_vars( $engine[1][0] ) ) {
						break 2;
					}
				}
				if ( ! $scope() || Free_Library_Transaction_State::is_active( $database ) !== $initial || ! $scope() ) {
					break;
				}
				if ( false === $initial ) {
					$owned = true;
					if ( ! $this->media_reference_control( $database, 'start' ) || ! $this->canonical_subtitle_transaction_is_active( $database, $actor ) ) {
						break;
					}
					$started = true;
				}
				if ( ! $this->canonical_subtitle_transaction_is_active( $database, $actor ) ) {
					break;
				}
				$result = $this->complete_canonical_subtitle_retirement( $database, $items, $versions, $item_id, $language_code, $timeline_group, $keep_version_id, $actor );
			} while ( false );
			if ( is_int( $result ) && $owned ) {
				if ( ! $this->canonical_subtitle_transaction_is_active( $database, $actor ) ) {
					$result = $this->media_version_persistence_error( $item_id );
				} else {
					$committing = true;
					if ( ! $this->media_reference_control( $database, 'commit' ) || ! $scope() || false !== Free_Library_Transaction_State::is_active( $database ) || ! $scope() ) {
						$result = $unknown();
					} else {
						$owned = false;
					}
				}
			}
		} catch ( Throwable $error ) {
			$result = $this->media_version_persistence_error( $item_id );
		} finally {
			if ( $owned ) {
				$state = Free_Library_Transaction_State::is_active( $database );
				if ( true === $state ) {
					if ( ! $this->media_reference_control( $database, 'rollback' ) || false !== Free_Library_Transaction_State::is_active( $database ) ) {
						$result = $unknown();
					}
				} elseif ( null === $state || $started || $committing ) {
					$result = $unknown();
				}
				if ( $committing ) {
					$result = $unknown();
				}
			}
			if ( is_bool( $previous ) ) {
				try {
					$database->suppress_errors( $previous );
				} catch ( Throwable $error ) {
					$result = $this->media_version_persistence_error( $item_id );
				}
			}
		}
		return $scope() ? $result : $this->media_version_persistence_error( $item_id );
	}

	/**
	 * Complete only the locked, reference-free canonical retirement.
	 *
	 * @param wpdb   $database Original connection with an active transaction.
	 * @param string $items Current item table.
	 * @param string $versions Current canonical version table.
	 * @param int    $item_id Positive item identity.
	 * @param string $language_code Normalized track language.
	 * @param string $timeline_group Normalized track timeline.
	 * @param int    $keep_version_id Exact ready keeper identity.
	 * @param int    $actor Original WordPress principal; callers retain authority.
	 * @return int|WP_Error Native retirement count or a finite refusal.
	 */
	private function complete_canonical_subtitle_retirement( $database, string $items, string $versions, int $item_id, string $language_code, string $timeline_group, int $keep_version_id, int $actor ): int|WP_Error {
		$item = $this->checked_media_row_read(
			static fn() => $database->query( $database->prepare( 'SELECT id FROM %i WHERE id = %d FOR UPDATE', $items, $item_id ) ),
			$item_id,
			array( 'id' => $item_id ),
			false
		);
		if ( ! $this->canonical_subtitle_transaction_is_active( $database, $actor ) || is_wp_error( $item ) || null === $item ) {
			return $this->media_version_persistence_error( $item_id );
		}
		$keeper = $this->checked_media_row_read(
			static fn() => $database->query( $database->prepare( "SELECT id FROM %i WHERE id = %d AND item_id = %d AND version_role = 'subtitle' AND language_code = %s AND timeline_group = %s AND readiness_status = 'ready' LIMIT 1 FOR UPDATE", $versions, $keep_version_id, $item_id, $language_code, $timeline_group ) ),
			$item_id,
			array( 'id' => $keep_version_id ),
			false
		);
		if ( ! $this->canonical_subtitle_transaction_is_active( $database, $actor ) || is_wp_error( $keeper ) || null === $keeper ) {
			return $this->media_version_persistence_error( $item_id );
		}
		$candidates = $this->checked_media_database_operation(
			static function () use ( $database, $versions, $item_id, $language_code, $timeline_group, $keep_version_id ) {
				$database->last_result = array();
				$count                 = $database->query( $database->prepare( "SELECT id,source_metadata FROM %i WHERE item_id = %d AND version_role = 'subtitle' AND language_code = %s AND timeline_group = %s AND readiness_status = 'ready' AND id <> %d ORDER BY id ASC LIMIT 1001 FOR UPDATE", $versions, $item_id, $language_code, $timeline_group, $keep_version_id ) );
				return array( $count, $database->last_result );
			},
			$item_id
		);
		if ( ! $this->canonical_subtitle_transaction_is_active( $database, $actor ) || ! is_array( $candidates ) || array( 0, 1 ) !== array_keys( $candidates ) || ! is_int( $candidates[0] ) || $candidates[0] < 0 || $candidates[0] > 1000 || ! is_array( $candidates[1] ) || array_values( $candidates[1] ) !== $candidates[1] || count( $candidates[1] ) !== $candidates[0] ) {
			return $this->media_version_persistence_error( $item_id );
		}
		$ids = array();
		foreach ( $candidates[1] as $candidate ) {
			if ( ! $candidate instanceof stdClass || stdClass::class !== get_class( $candidate ) || array( 'id', 'source_metadata' ) !== array_keys( get_object_vars( $candidate ) ) || ! $this->is_media_database_integer( $candidate->id ) || (int) $candidate->id <= ( empty( $ids ) ? 0 : end( $ids ) ) || (int) $candidate->id === $keep_version_id || ( null !== $candidate->source_metadata && ! is_string( $candidate->source_metadata ) ) ) {
				return $this->media_version_persistence_error( $item_id );
			}
			$metadata = null === $candidate->source_metadata || '' === $candidate->source_metadata ? array() : json_decode( $candidate->source_metadata, true, 512, JSON_THROW_ON_ERROR );
			if ( ! is_array( $metadata ) ) {
				return $this->media_version_persistence_error( $item_id );
			}
			foreach ( array( 'lms_upload_claim', 'lms_projection', 'lms_source_subtitle_revision', 'lms_resource_copy_claim' ) as $marker ) {
				if ( array_key_exists( $marker, $metadata ) ) {
					return $this->subtitle_retirement_reference_error();
				}
			}
			$ids[] = (int) $candidate->id;
		}
		if ( empty( $ids ) ) {
			return 0;
		}
		$reference = $this->checked_lms_reference_decision( $ids, array() );
		if ( ! $this->canonical_subtitle_transaction_is_active( $database, $actor ) ) {
			return $this->media_version_persistence_error( $item_id );
		}
		if ( is_wp_error( $reference ) ) {
			return new WP_Error(
				'library_lms_reference_check_failed',
				__( 'The LMS reference check failed, so subtitle replacement was stopped.', 'free-library' ),
				array( 'status' => 503 )
			);
		}
		if ( 'allow' !== $reference['decision'] ) {
			return $this->subtitle_retirement_reference_error();
		}
		$retired = $this->checked_media_database_operation(
			static function () use ( $database, $versions, $item_id, $language_code, $timeline_group, $keep_version_id, $ids ) {
				$query = $database->prepare( "UPDATE %i SET readiness_status = 'quarantined', is_primary = 0 WHERE item_id = %d AND version_role = 'subtitle' AND language_code = %s AND timeline_group = %s AND readiness_status = 'ready' AND id <> %d AND id IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', $versions, $item_id, $language_code, $timeline_group, $keep_version_id, ...$ids );
				if ( ! is_string( $query ) || '' !== $database->last_error ) {
					return false;
				}
				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- This checked prepared write contains only the locked, reference-free candidate identities.
				return $database->query( $query );
			},
			$item_id
		);
		if ( ! $this->canonical_subtitle_transaction_is_active( $database, $actor ) || ! is_int( $retired ) || count( $ids ) !== $retired ) {
			return $this->media_version_persistence_error( $item_id );
		}
		$other_subtitle = $this->checked_media_row_read(
			static fn() => $database->query( $database->prepare( "SELECT id FROM %i WHERE item_id = %d AND version_role = 'subtitle' AND language_code = %s AND timeline_group = %s AND readiness_status = 'ready' AND id <> %d LIMIT 1 FOR UPDATE", $versions, $item_id, $language_code, $timeline_group, $keep_version_id ) ),
			$item_id,
			array(),
			false
		);
		if ( ! $this->canonical_subtitle_transaction_is_active( $database, $actor ) || is_wp_error( $other_subtitle ) || null !== $other_subtitle ) {
			return $this->media_version_persistence_error( $item_id );
		}
		return $retired;
	}

	/**
	 * Observe the original principal, connection and native transaction together.
	 *
	 * @phpstan-impure
	 * @param wpdb $database Original retirement connection.
	 * @param int  $actor Original WordPress principal, including an admitted CLI actor.
	 * @return bool Current original scope with an active native transaction.
	 */
	private function canonical_subtitle_transaction_is_active( $database, int $actor ): bool {
		if ( ( $GLOBALS['wpdb'] ?? null ) !== $database || get_current_user_id() !== $actor || ( $GLOBALS['wpdb'] ?? null ) !== $database ) {
			return false;
		}
		return true === Free_Library_Transaction_State::is_active( $database )
			&& ( $GLOBALS['wpdb'] ?? null ) === $database
			&& get_current_user_id() === $actor
			&& ( $GLOBALS['wpdb'] ?? null ) === $database;
	}

	/**
	 * Refuse retirement without disclosing host course or revision identifiers.
	 *
	 * @return WP_Error
	 */
	private function subtitle_retirement_reference_error(): WP_Error {
		return new WP_Error(
			'subtitle_retirement_referenced',
			__( 'This subtitle track contains LMS-managed or referenced versions and cannot be replaced here.', 'free-library' ),
			array( 'status' => 409 )
		);
	}

	/**
	 * Convert uploaded SRT/VTT timed text to canonical UTF-8 WebVTT while
	 * preserving the original provider reference in source_metadata.
	 *
	 * @param object $version Existing subtitle source descriptor.
	 * @param int    $item_id Library item identity.
	 * @param string $language_code Canonical subtitle language.
	 * @param string $timeline_group Canonical subtitle timeline.
	 * @return array<string,mixed>|WP_Error Canonical version fields or a finite error.
	 */
	public function canonicalize_subtitle_version( $version, $item_id, $language_code, $timeline_group = 'original' ) {
		$content = $this->read_subtitle_conversion_bytes( $version );
		if ( is_wp_error( $content ) ) {
			return $content;
		}

		$canonical_vtt = $this->convert_timed_text_to_vtt( $content );
		if ( is_wp_error( $canonical_vtt ) ) {
			return $canonical_vtt;
		}

		return $this->store_canonical_subtitle_bytes( $version, $item_id, $language_code, $timeline_group, $content, $canonical_vtt );
	}

	/**
	 * Read bounded source bytes for explicit subtitle conversion.
	 *
	 * @param mixed $version Existing subtitle source descriptor.
	 * @return string|WP_Error Original timed-text bytes or a finite error.
	 */
	private function read_subtitle_conversion_bytes( $version ) {
		$source_unavailable = new WP_Error( 'subtitle_source_unavailable', __( 'The subtitle source could not be read.', 'free-library' ), array( 'status' => 422 ) );
		$invalid_subtitle   = new WP_Error( 'invalid_subtitle', __( 'Subtitle bytes must be non-empty and no larger than 2 MiB.', 'free-library' ), array( 'status' => 422 ) );
		$invalid_timed_text = new WP_Error( 'invalid_subtitle', __( 'Only valid SRT or WebVTT subtitles are accepted.', 'free-library' ), array( 'status' => 422 ) );
		if ( ! is_object( $version )
			|| ! isset( $version->source_type, $version->source_value )
			|| ! is_string( $version->source_type ) || '' === $version->source_type
			|| ! is_string( $version->source_value ) || '' === $version->source_value ) {
			return $source_unavailable;
		}

		$encrypted = 0;
		if ( isset( $version->is_encrypted ) ) {
			$flag = $version->is_encrypted;
			if ( 1 === $flag || '1' === $flag || true === $flag ) {
				$encrypted = 1;
			} elseif ( 0 !== $flag && '0' !== $flag && false !== $flag ) {
				return $source_unavailable;
			}
		}
		$wire_limit   = self::SUBTITLE_DRIVE_BYTE_LIMIT + ( 1 === $encrypted ? 32 : 0 );
		$source_type  = $version->source_type;
		$source_value = $version->source_value;
		$content      = null;

		if ( 'local_file' === $source_type && str_starts_with( $source_value, 'bucket://' ) ) {
			$content = ( new Free_Library_Bucket_Storage() )->read( $source_value, 0, $wire_limit + 1 );
			if ( is_wp_error( $content ) ) {
				return $source_unavailable;
			}
		} elseif ( 'local_file' === $source_type || 'media_library_id' === $source_type ) {
			$path = 'local_file' === $source_type
				? $this->local_storage->get_path( $source_value )
				: get_attached_file( (int) $source_value );
			if ( ! is_string( $path ) || '' === $path || ! is_readable( $path ) ) {
				return $source_unavailable;
			}
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Read only the bounded prefix needed to enforce the subtitle conversion ceiling.
			$content = file_get_contents( $path, false, null, 0, $wire_limit + 1 );
		} elseif ( 'google_drive' === $source_type && class_exists( 'Free_Library_Google_Drive_API' ) ) {
			$tmp = Free_Library_Files::temporary( 'subtitle-source-read' );
			if ( ! $tmp ) {
				return $source_unavailable;
			}
			try {
				$drive = Free_Library_Google_Drive_API::instance();
				if ( ! $drive->is_authorized() ) {
					return $source_unavailable;
				}
				$downloaded = $drive->download_file_to_path_bounded( $source_value, $tmp, $wire_limit );
				if ( is_wp_error( $downloaded ) ) {
					return 'gdrive_bounded_download_limit' === $downloaded->get_error_code() ? $invalid_subtitle : $source_unavailable;
				}
				if ( ! is_readable( $tmp ) ) {
					return $source_unavailable;
				}
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Read only the bounded prefix needed to verify the bounded Drive download.
				$content = file_get_contents( $tmp, false, null, 0, $wire_limit + 1 );
				if ( ! is_string( $content ) || strlen( $content ) !== $downloaded || $downloaded > $wire_limit ) {
					return $source_unavailable;
				}
			} catch ( Throwable $error ) {
				return $source_unavailable;
			} finally {
				// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink -- Remove only this operation's temporary source download.
				@unlink( $tmp );
			}
		}

		if ( ! is_string( $content ) ) {
			return $source_unavailable;
		}
		if ( strlen( $content ) > $wire_limit ) {
			return $invalid_subtitle;
		}
		if ( 1 !== $encrypted ) {
			return $content;
		}
		if ( strlen( $content ) < 32 || 'FLG1' !== substr( $content, 0, 4 ) || ! function_exists( 'free_library_decrypt' ) ) {
			return $invalid_timed_text;
		}
		/**
		 * Type the guarded global helper while leaving its runtime result mixed.
		 *
		 * @var callable(string):mixed $decrypt
		 */
		$decrypt = 'free_library_decrypt';
		try {
			$decrypted = $decrypt( $content );
		} catch ( Throwable $error ) {
			return $invalid_timed_text;
		}
		if ( is_wp_error( $decrypted ) || 'string' !== gettype( $decrypted ) || strlen( $decrypted ) > self::SUBTITLE_DRIVE_BYTE_LIMIT ) {
			return $invalid_timed_text;
		}
		return $decrypted;
	}

	/**
	 * Stage caller-reviewed original bytes and canonical WebVTT in protected storage.
	 *
	 * This is a trusted server byte-staging helper, not a policy or conversion
	 * authority. Callers must establish their own authority and conversion proof.
	 *
	 * @param mixed $version Candidate existing subtitle source descriptor.
	 * @param mixed $item_id Candidate Library item identity.
	 * @param mixed $language_code Candidate canonical subtitle language.
	 * @param mixed $timeline_group Candidate canonical subtitle timeline.
	 * @param mixed $original_bytes Untouched source bytes reviewed by the caller.
	 * @param mixed $canonical_vtt Caller-reviewed canonical WebVTT bytes.
	 * @return array<string,mixed>|WP_Error Canonical version fields or a finite error.
	 */
	public function store_canonical_subtitle_bytes( $version, $item_id, $language_code, $timeline_group, $original_bytes, $canonical_vtt ) {
		if ( ! is_object( $version )
			|| ! isset( $version->source_type, $version->source_value )
			|| ! is_string( $version->source_type ) || '' === $version->source_type
			|| ! is_string( $version->source_value ) || '' === $version->source_value ) {
			return new WP_Error( 'subtitle_source_unavailable', __( 'The subtitle source identity is unavailable.', 'free-library' ), array( 'status' => 422 ) );
		}
		if ( ! is_int( $item_id ) || $item_id < 1
			|| ! is_string( $language_code ) || '' === $language_code
			|| ! is_string( $timeline_group ) || '' === $timeline_group ) {
			return new WP_Error( 'invalid_subtitle', __( 'The canonical subtitle identity is invalid.', 'free-library' ), array( 'status' => 422 ) );
		}
		if ( ! is_string( $original_bytes ) || '' === $original_bytes || strlen( $original_bytes ) > self::SUBTITLE_DRIVE_BYTE_LIMIT
			|| ! is_string( $canonical_vtt ) || '' === $canonical_vtt || strlen( $canonical_vtt ) > self::SUBTITLE_DRIVE_BYTE_LIMIT ) {
			return new WP_Error( 'invalid_subtitle', __( 'Subtitle bytes must be non-empty and no larger than 2 MiB.', 'free-library' ), array( 'status' => 422 ) );
		}

		$cue_count = $this->count_canonical_subtitle_cues( $canonical_vtt );
		if ( is_wp_error( $cue_count ) ) {
			return $cue_count;
		}

		$name = sanitize_file_name( $language_code . '-' . $timeline_group . '.vtt' );
		$tmp  = Free_Library_Files::temporary( 'subtitle.vtt' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Create the bounded server-side canonical staging file.
		$written = $tmp ? file_put_contents( $tmp, $canonical_vtt ) : false;
		if ( strlen( $canonical_vtt ) !== $written ) {
			if ( $tmp ) {
				// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink -- Remove this operation's incomplete temporary staging file.
				@unlink( $tmp );
			}
			return new WP_Error( 'subtitle_write_failed', __( 'Could not create canonical WebVTT.', 'free-library' ), array( 'status' => 500 ) );
		}
		$target = 'items/item_' . $item_id . '/subtitles/';
		$stored = $this->local_storage->upload_file(
			array(
				'name'     => $name,
				'tmp_name' => $tmp,
				'type'     => 'text/vtt',
			),
			$target,
			$name,
			'private'
		);
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink -- Remove the temporary file after the protected copy is made.
		@unlink( $tmp );
		if ( is_wp_error( $stored ) ) {
			return $stored;
		}

		// A Drive-backed installation keeps a durable private archive of the
		// original bytes and the canonical WebVTT beside the protected local
		// copy. Standalone installations skip this and remain local-only. A
		// configured but failing archive fails the canonicalization closed so
		// it can never masquerade as durably archived success.
		$subtitle_archive = null;
		$archive_state    = self::subtitle_drive_archive_state();
		if ( is_wp_error( $archive_state ) ) {
			// The operator configured an archive destination that is not
			// usable (auth expired or folder shared/unverifiable). Never
			// record this as a durably archived success.
			$this->local_storage->delete_file( $stored );
			return $archive_state;
		}
		if ( 'ready' === $archive_state ) {
			$archived = $this->archive_subtitle_bytes_to_drive(
				$original_bytes,
				$canonical_vtt,
				pathinfo( (string) ( $version->original_filename ?? $name ), PATHINFO_FILENAME )
			);
			if ( is_wp_error( $archived ) ) {
				$this->local_storage->delete_file( $stored );
				return $archived;
			}
			$subtitle_archive = $this->build_subtitle_archive_envelope(
				$archived['original_drive_id'],
				$archived['canonical_drive_id'],
				hash( 'sha256', $original_bytes ),
				hash( 'sha256', $canonical_vtt ),
				strlen( $original_bytes ),
				strlen( $canonical_vtt ),
				$cue_count
			);
			if ( is_wp_error( $subtitle_archive ) ) {
				$this->delete_drive_archive_if_unreferenced( $archived['original_drive_id'] );
				$this->delete_drive_archive_if_unreferenced( $archived['canonical_drive_id'] );
				$this->local_storage->delete_file( $stored );
				return $subtitle_archive;
			}
		}

		// Preserve the LMS claim because it carries upload ownership facts.
		$previous_metadata  = json_decode( (string) ( $version->source_metadata ?? '' ), true );
		$lms_upload_claim   = is_array( $previous_metadata ) && isset( $previous_metadata['lms_upload_claim'] ) && is_array( $previous_metadata['lms_upload_claim'] )
			? $previous_metadata['lms_upload_claim']
			: array();
		$canonical_metadata = array(
			'original_source_type'  => $version->source_type,
			'original_source_value' => $version->source_value,
			'original_filename'     => $version->original_filename ?? null,
			'original_sha256'       => hash( 'sha256', $original_bytes ),
			'canonical_sha256'      => hash( 'sha256', $canonical_vtt ),
			'cue_count'             => $cue_count,
		);
		if ( $lms_upload_claim ) {
			$canonical_metadata['lms_upload_claim'] = $lms_upload_claim;
		}
		if ( $subtitle_archive ) {
			$canonical_metadata['subtitle_archive'] = $subtitle_archive;
		}

		return array(
			'file_type'           => 'text/vtt',
			'source_type'         => 'local_file',
			'source_value'        => $stored,
			'source_version_id'   => null,
			'is_encrypted'        => 0,
			'original_filename'   => $name,
			'source_metadata'     => wp_json_encode( $canonical_metadata ),
			'source_hash'         => hash( 'sha256', $canonical_vtt ),
			'readiness_status'    => 'ready',
			'playback_compatible' => 1,
			'provider_managed'    => 1,
		);
	}
	/**
	 * Strictly validate canonical WebVTT bytes and return the cue count.
	 *
	 * Unlike convert_timed_text_to_vtt() this never transcodes: invalid UTF-8
	 * or missing timed cues fail closed so a corrupt fetch cannot become a
	 * durable canonical version.
	 *
	 * @param mixed $canonical_vtt Candidate canonical bytes.
	 * @return int|WP_Error Positive cue count, or a finite error.
	 */
	public function count_canonical_subtitle_cues( $canonical_vtt ) {
		if ( ! is_string( $canonical_vtt ) || '' === $canonical_vtt ) {
			return new WP_Error( 'invalid_subtitle', __( 'Only valid SRT or WebVTT subtitles are accepted.', 'free-library' ), array( 'status' => 422 ) );
		}
		if ( false !== strpos( $canonical_vtt, "\0" ) || ! preg_match( '//u', $canonical_vtt ) ) {
			return new WP_Error( 'invalid_subtitle_encoding', __( 'Subtitle text is not valid UTF-8.', 'free-library' ), array( 'status' => 422 ) );
		}
		if ( 0 !== strpos( $canonical_vtt, 'WEBVTT' ) ) {
			return new WP_Error( 'invalid_subtitle', __( 'Only valid SRT or WebVTT subtitles are accepted.', 'free-library' ), array( 'status' => 422 ) );
		}
		$timestamp         = '(?:(\\d{2}):)?([0-5]\\d):([0-5]\\d)\\.(\\d{3})';
		$timing_line       = '/^' . $timestamp . '\\s+-->\\s+' . $timestamp . '(?:\\s+.*)?$/';
		$to_ms             = static function ( array $m, $offset ) {
			$hours = '' !== (string) ( $m[ $offset ] ?? '' ) ? (int) $m[ $offset ] : 0;
			return ( ( $hours * 60 ) + (int) $m[ $offset + 1 ] ) * 60000 + (int) $m[ $offset + 2 ] * 1000 + (int) $m[ $offset + 3 ];
		};
		$cue_count         = 0;
		$previous_start_ms = -1;
		foreach ( preg_split( '/\n{2,}/', trim( $canonical_vtt ) ) as $block ) {
			$lines = array_values(
				array_filter(
					explode( "\n", trim( (string) $block ) ),
					static function ( $line ) {
						return '' !== $line;
					}
				)
			);
			if ( empty( $lines ) || 0 === strpos( $lines[0], 'WEBVTT' ) || 0 === strpos( $lines[0], 'NOTE' ) || 0 === strpos( $lines[0], 'STYLE' ) || 0 === strpos( $lines[0], 'REGION' ) ) {
				continue;
			}
			// Exactly one timing line per cue block, optionally preceded by a
			// single cue identifier. Any other embedded --> is malformed.
			$timing_index = false !== strpos( $lines[0], '-->' ) ? 0 : 1; // Optional cue identifier.
			if ( ! isset( $lines[ $timing_index ] ) || 1 !== preg_match( $timing_line, $lines[ $timing_index ], $timing_matches ) ) {
				return new WP_Error( 'invalid_subtitle', __( 'Only valid SRT or WebVTT subtitles are accepted.', 'free-library' ), array( 'status' => 422 ) );
			}
			foreach ( $lines as $index => $line ) {
				if ( $index !== $timing_index && false !== strpos( $line, '-->' ) ) {
					return new WP_Error( 'invalid_subtitle', __( 'Only valid SRT or WebVTT subtitles are accepted.', 'free-library' ), array( 'status' => 422 ) );
				}
			}
			// Timestamps are bounded (minutes/seconds 00-59) and ordered: the
			// start must precede the end, and cues must not step backwards.
			$start_ms = $to_ms( $timing_matches, 1 );
			$end_ms   = $to_ms( $timing_matches, 5 );
			if ( $start_ms >= $end_ms || $start_ms < $previous_start_ms ) {
				return new WP_Error( 'invalid_subtitle', __( 'Only valid SRT or WebVTT subtitles are accepted.', 'free-library' ), array( 'status' => 422 ) );
			}
			$previous_start_ms = $start_ms;
			// A cue without payload text carries no subtitle.
			if ( count( $lines ) < $timing_index + 2 ) {
				return new WP_Error( 'invalid_subtitle', __( 'Only valid SRT or WebVTT subtitles are accepted.', 'free-library' ), array( 'status' => 422 ) );
			}
			++$cue_count;
		}
		if ( $cue_count < 1 ) {
			return new WP_Error( 'invalid_subtitle', __( 'Only valid SRT or WebVTT subtitles are accepted.', 'free-library' ), array( 'status' => 422 ) );
		}
		return $cue_count;
	}

	/**
	 * Validate a decoded source_metadata subtitle_archive envelope.
	 *
	 * @param mixed $archive Candidate envelope.
	 * @return FLMediaSubtitleArchive|null Exact envelope fields, or null when absent/invalid.
	 */
	public static function extract_subtitle_archive( $archive ) {
		if ( is_string( $archive ) ) {
			$archive = json_decode( $archive, true );
		}
		if ( is_array( $archive ) && isset( $archive['subtitle_archive'] ) && is_array( $archive['subtitle_archive'] ) ) {
			$archive = $archive['subtitle_archive'];
		}
		if ( ! is_array( $archive ) ) {
			return null;
		}
		$id_pattern   = '/^[A-Za-z0-9_-]{3,255}$/';
		$hash_pattern = '/^[a-f0-9]{64}$/';
		if ( self::SUBTITLE_ARCHIVE_SCHEMA_VERSION !== (int) ( $archive['schema_version'] ?? 0 ) ) {
			return null;
		}
		if ( ! isset( $archive['original_drive_id'], $archive['canonical_drive_id'] )
			|| ! is_string( $archive['original_drive_id'] ) || ! is_string( $archive['canonical_drive_id'] )
			|| 1 !== preg_match( $id_pattern, $archive['original_drive_id'] )
			|| 1 !== preg_match( $id_pattern, $archive['canonical_drive_id'] ) ) {
			return null;
		}
		if ( ! isset( $archive['original_sha256'], $archive['canonical_sha256'] )
			|| ! is_string( $archive['original_sha256'] ) || ! is_string( $archive['canonical_sha256'] )
			|| 1 !== preg_match( $hash_pattern, strtolower( $archive['original_sha256'] ) )
			|| 1 !== preg_match( $hash_pattern, strtolower( $archive['canonical_sha256'] ) ) ) {
			return null;
		}
		$original_bytes  = (int) ( $archive['original_bytes'] ?? 0 );
		$canonical_bytes = (int) ( $archive['canonical_bytes'] ?? 0 );
		$cue_count       = (int) ( $archive['cue_count'] ?? 0 );
		if ( $original_bytes < 1 || $original_bytes > self::SUBTITLE_DRIVE_BYTE_LIMIT
			|| $canonical_bytes < 1 || $canonical_bytes > self::SUBTITLE_DRIVE_BYTE_LIMIT
			|| $cue_count < 1 ) {
			return null;
		}
		return array(
			'schema_version'     => self::SUBTITLE_ARCHIVE_SCHEMA_VERSION,
			'original_drive_id'  => $archive['original_drive_id'],
			'canonical_drive_id' => $archive['canonical_drive_id'],
			'original_sha256'    => strtolower( $archive['original_sha256'] ),
			'canonical_sha256'   => strtolower( $archive['canonical_sha256'] ),
			'original_bytes'     => $original_bytes,
			'canonical_bytes'    => $canonical_bytes,
			'cue_count'          => $cue_count,
		);
	}

	/**
	 * Build a server-derived subtitle archive envelope. Drive IDs and hashes
	 * come only from provider responses and byte verification, never from a
	 * client payload.
	 *
	 * @return FLMediaSubtitleArchive|WP_Error Exact envelope, or a finite error.
	 * @param mixed $original_drive_id Candidate original archive identity.
	 * @param mixed $canonical_drive_id Candidate canonical archive identity.
	 * @param mixed $original_sha256 Candidate original byte fingerprint.
	 * @param mixed $canonical_sha256 Candidate canonical byte fingerprint.
	 * @param mixed $original_bytes Candidate original byte count.
	 * @param mixed $canonical_bytes Candidate canonical byte count.
	 * @param mixed $cue_count Candidate canonical cue count.
	 */
	public static function build_subtitle_archive_envelope( $original_drive_id, $canonical_drive_id, $original_sha256, $canonical_sha256, $original_bytes, $canonical_bytes, $cue_count ) {
		$envelope = self::extract_subtitle_archive(
			array(
				'schema_version'     => self::SUBTITLE_ARCHIVE_SCHEMA_VERSION,
				'original_drive_id'  => $original_drive_id,
				'canonical_drive_id' => $canonical_drive_id,
				'original_sha256'    => $original_sha256,
				'canonical_sha256'   => $canonical_sha256,
				'original_bytes'     => $original_bytes,
				'canonical_bytes'    => $canonical_bytes,
				'cue_count'          => $cue_count,
			)
		);
		if ( null === $envelope ) {
			return new WP_Error( 'subtitle_archive_invalid', __( 'The subtitle archive envelope could not be verified.', 'free-library' ), array( 'status' => 500 ) );
		}
		return $envelope;
	}

	/**
	 * Whether Drive-backed subtitle archiving is currently available.
	 *
	 * @return bool
	 */
	public static function is_subtitle_drive_archive_available() {
		return 'ready' === self::subtitle_drive_archive_state( true );
	}

	/**
	 * Tri-state Drive archive readiness for subtitle writes.
	 *
	 * - 'absent': no Google support or no media folder configured. Local-only
	 *   flows proceed without any Google dependency.
	 * - 'ready': folder configured and authorized. The dedicated private
	 *   subtitle archive folder is ensured lazily at write time (never from
	 *   read paths), where its privacy is proven before any bytes land.
	 * - WP_Error: the operator configured Drive but it is unusable (auth
	 *   expired). Callers fail closed here: this must never become silent
	 *   local success.
	 *
	 * @param bool $skip_folder_privacy_check Reserved; privacy is proven by
	 *                                        the archive-folder ensure step.
	 * @return string|WP_Error 'absent', 'ready', or a finite error.
	 */
	public static function subtitle_drive_archive_state( $skip_folder_privacy_check = false ) {
		unset( $skip_folder_privacy_check );
		if ( ! class_exists( 'Free_Library_Google_Drive_API' ) ) {
			return 'absent';
		}
		$folder_id = function_exists( 'get_option' ) ? trim( (string) get_option( 'free_library_google_drive_folder_id' ) ) : '';
		if ( '' === $folder_id || ! preg_match( '/^[A-Za-z0-9_-]+$/', $folder_id ) ) {
			return 'absent';
		}
		try {
			$api = Free_Library_Google_Drive_API::instance();
		} catch ( Throwable $error ) {
			return new WP_Error( 'subtitle_archive_unavailable', __( 'The subtitle archive store is unavailable. Please retry.', 'free-library' ), array( 'status' => 503 ) );
		}
		if ( ! $api->is_authorized() ) {
			return new WP_Error( 'subtitle_archive_unavailable', __( 'Subtitle archiving is configured but Google Drive is not authorized. Reconnect Drive; the subtitle was not saved as archived.', 'free-library' ), array( 'status' => 503 ) );
		}
		return 'ready';
	}

	/**
	 * Upload original + canonical subtitle bytes as new private Drive objects.
	 *
	 * Both objects are created (never overwritten) with private visibility so
	 * a folder-public default cannot expose them. Callers compensate failures
	 * reference-aware; success alone never marks a version ready.
	 *
	 * @param mixed  $original_bytes Original SRT/VTT bytes to validate.
	 * @param mixed  $canonical_vtt Canonical WebVTT bytes to validate.
	 * @param string $filename_base Human filename base for the archived objects.
	 * @param bool   $retain_on_failure Keep newly created archives for a caller-owned revision whose outcome requires separate reconciliation.
	 * @return array{original_drive_id: string, canonical_drive_id: string}|WP_Error Drive IDs keyed by original/canonical, or a finite error.
	 */
	public function archive_subtitle_bytes_to_drive( $original_bytes, $canonical_vtt, $filename_base, bool $retain_on_failure = false ) {
		if ( ! is_string( $original_bytes ) || '' === $original_bytes || ! is_string( $canonical_vtt ) || '' === $canonical_vtt ) {
			return new WP_Error( 'subtitle_archive_failed', __( 'The subtitle archive could not be stored. Please retry.', 'free-library' ), array( 'status' => 502 ) );
		}
		// Re-prove full archive readiness immediately before creating provider
		// objects, then resolve the dedicated private archive folder (created
		// on first use, outside the publicly shared media root).
		$archive_state = self::subtitle_drive_archive_state();
		if ( 'ready' !== $archive_state ) {
			return is_wp_error( $archive_state ) ? $archive_state : new WP_Error( 'subtitle_archive_unavailable', __( 'The subtitle archive store is unavailable. Please retry.', 'free-library' ), array( 'status' => 503 ) );
		}
		try {
			$api = Free_Library_Google_Drive_API::instance();
		} catch ( Throwable $error ) {
			return new WP_Error( 'subtitle_archive_unavailable', __( 'The subtitle archive store is unavailable. Please retry.', 'free-library' ), array( 'status' => 503 ) );
		}
		try {
			$archive_folder = $api->ensure_subtitle_archive_folder();
		} catch ( Throwable $error ) {
			return new WP_Error( 'subtitle_archive_unavailable', __( 'The subtitle archive store is unavailable. Please retry.', 'free-library' ), array( 'status' => 503 ) );
		}
		if ( is_wp_error( $archive_folder ) ) {
			return $archive_folder;
		}
		$base = sanitize_file_name( (string) $filename_base );
		if ( '' === $base ) {
			$base = 'subtitle';
		}
		$base  = substr( $base, 0, 80 );
		$stamp = gmdate( 'Ymd-His' ) . '-' . substr( hash( 'sha256', $canonical_vtt ), 0, 8 );

		$original_tmp  = Free_Library_Files::temporary( 'subtitle-archive-original' );
		$canonical_tmp = Free_Library_Files::temporary( 'subtitle-archive-canonical' );
		if ( ! $original_tmp || ! $canonical_tmp ) {
			if ( $original_tmp ) {
				@unlink( $original_tmp );
			}
			if ( $canonical_tmp ) {
				@unlink( $canonical_tmp );
			}
			return new WP_Error( 'subtitle_archive_failed', __( 'The subtitle archive could not be staged. Please retry.', 'free-library' ), array( 'status' => 502 ) );
		}
		if ( true !== Free_Library_Files::write_exact( $original_tmp, $original_bytes )
			|| true !== Free_Library_Files::write_exact( $canonical_tmp, $canonical_vtt ) ) {
			@unlink( $original_tmp );
			@unlink( $canonical_tmp );
			return new WP_Error( 'subtitle_archive_failed', __( 'The subtitle archive could not be staged. Please retry.', 'free-library' ), array( 'status' => 502 ) );
		}

		$original_id  = '';
		$canonical_id = '';
		try {
			$original_upload = $api->upload_file( $original_tmp, $base . '-original-' . $stamp, 'text/plain', 1 * 1024 * 1024, true, $archive_folder );
			if ( is_wp_error( $original_upload ) || ! is_array( $original_upload ) || empty( $original_upload['id'] ) ) {
				return new WP_Error( 'subtitle_archive_failed', __( 'The original subtitle could not be archived. Please retry.', 'free-library' ), array( 'status' => 502 ) );
			}
			$original_id     = (string) $original_upload['id'];
			$staged_original = Free_Library_External_Media_Cleanup::enqueue_google_drive_staging( $original_id, 'subtitle_archive_original' );
			if ( is_wp_error( $staged_original ) ) {
				if ( ! $retain_on_failure ) {
					try {
						$api->delete_file( $original_id );
					} catch ( Throwable $error ) {
						// The original failure remains authoritative after best-effort compensation.
						unset( $error );
					}
				}
					return new WP_Error( 'subtitle_archive_failed', __( 'The original subtitle archive could not be journalled. Please retry.', 'free-library' ), array( 'status' => 503 ) );
			}
			$canonical_upload = $api->upload_file( $canonical_tmp, $base . '-canonical-' . $stamp . '.vtt', 'text/vtt', 1 * 1024 * 1024, true, $archive_folder );
			if ( is_wp_error( $canonical_upload ) || ! is_array( $canonical_upload ) || empty( $canonical_upload['id'] ) ) {
				if ( ! $retain_on_failure ) {
					$this->delete_drive_archive_if_unreferenced( $original_id );
				}
				return new WP_Error( 'subtitle_archive_failed', __( 'The canonical subtitle could not be archived. Please retry.', 'free-library' ), array( 'status' => 502 ) );
			}
			$canonical_id     = (string) $canonical_upload['id'];
			$staged_canonical = Free_Library_External_Media_Cleanup::enqueue_google_drive_staging( $canonical_id, 'subtitle_archive_canonical' );
			if ( is_wp_error( $staged_canonical ) ) {
				if ( ! $retain_on_failure ) {
					$this->delete_drive_archive_if_unreferenced( $canonical_id );
					$this->delete_drive_archive_if_unreferenced( $original_id );
				}
				return new WP_Error( 'subtitle_archive_failed', __( 'The canonical subtitle archive could not be journalled. Please retry.', 'free-library' ), array( 'status' => 503 ) );
			}
		} catch ( Throwable $error ) {
			if ( ! $retain_on_failure && '' !== $canonical_id ) {
				$this->delete_drive_archive_if_unreferenced( $canonical_id );
			}
			if ( ! $retain_on_failure && '' !== $original_id ) {
				$this->delete_drive_archive_if_unreferenced( $original_id );
			}
			return new WP_Error( 'subtitle_archive_failed', __( 'The subtitle archive could not be stored. Please retry.', 'free-library' ), array( 'status' => 502 ) );
		} finally {
			@unlink( $original_tmp );
			@unlink( $canonical_tmp );
		}

		return array(
			'original_drive_id'  => $original_id,
			'canonical_drive_id' => $canonical_id,
		);
	}

	/**
	 * Delete a newly created archive object only after a fresh audit proves
	 * no surviving version references it. Never touches adopted sources.
	 *
	 * @param mixed $drive_id Candidate archive Drive ID to validate.
	 * @return true|WP_Error
	 */
	public function delete_drive_archive_if_unreferenced( $drive_id ) {
		if ( ! is_string( $drive_id ) || 1 !== preg_match( '/^[A-Za-z0-9_-]{3,255}$/', $drive_id ) ) {
			return true;
		}
		if ( ! class_exists( 'Free_Library_External_Media_Cleanup' ) ) {
			return new WP_Error( 'subtitle_archive_cleanup_unavailable', __( 'The subtitle archive cleanup check is unavailable.', 'free-library' ), array( 'status' => 503 ) );
		}
		$references = Free_Library_External_Media_Cleanup::count_drive_references( $drive_id );
		if ( is_wp_error( $references ) ) {
			return $references;
		}
		if ( $references > 0 ) {
			return true;
		}
		if ( ! self::is_subtitle_drive_archive_available() ) {
			return new WP_Error( 'subtitle_archive_cleanup_unavailable', __( 'The subtitle archive store is unavailable. Please retry.', 'free-library' ), array( 'status' => 503 ) );
		}
		try {
			$api     = Free_Library_Google_Drive_API::instance();
			$deleted = $api->delete_file( $drive_id );
		} catch ( Throwable $error ) {
			return new WP_Error( 'subtitle_archive_cleanup_failed', __( 'The unreferenced subtitle archive could not be removed. Please retry.', 'free-library' ), array( 'status' => 502 ) );
		}
		if ( is_wp_error( $deleted ) ) {
			return $deleted;
		}
		return true;
	}

	/**
	 * Read validated canonical WebVTT bytes for one version.
	 *
	 * Accepts an object or array carrying local source_value, source_hash and
	 * source_metadata. Reads the protected local copy first with SHA-256
	 * verification; when it is missing or corrupt, falls back to ONLY the
	 * exact canonical Drive archive recorded in that version's own metadata,
	 * fetched bounded and hash-verified. Performs no persistent writes: a
	 * fallback read uses a temporary file only.
	 *
	 * @param object|array<array-key,mixed> $version Raw version row or projection.
	 * @return string|WP_Error Validated UTF-8 canonical WebVTT bytes, or a finite error.
	 */
	public function read_canonical_subtitle_contents( $version ) {
		$record       = is_object( $version ) ? get_object_vars( $version ) : (array) $version;
		$source_value = (string) ( $record['source_value'] ?? '' );
		$source_hash  = strtolower( trim( (string) ( $record['source_hash'] ?? '' ) ) );
		$metadata     = $record['source_metadata'] ?? '';
		if ( is_string( $metadata ) ) {
			$metadata = json_decode( $metadata, true );
		}
		if ( ! is_array( $metadata ) ) {
			$metadata = array();
		}

		$not_reached = null;
		if ( Free_Library_Local_Storage::is_protected_reference( $source_value ) && 1 === preg_match( '/^[a-f0-9]{64}$/', $source_hash ) ) {
			// Bound the read exactly like the archive fetch: a corrupt oversize
			// file must not allocate unbounded memory. One probe byte over the
			// ceiling distinguishes oversize.
			$bytes = null;
			if ( str_starts_with( $source_value, 'bucket://' ) ) {
				$bytes = ( new Free_Library_Bucket_Storage() )->read( $source_value, 0, self::SUBTITLE_DRIVE_BYTE_LIMIT + 1 );
				if ( is_wp_error( $bytes ) && 'library_file_unavailable' === $bytes->get_error_code() ) {
					$not_reached = $bytes;
				}
			} else {
				$path = $this->local_storage->get_path( $source_value );
				if ( $path && is_readable( $path ) ) {
					$bytes = file_get_contents( $path, false, null, 0, self::SUBTITLE_DRIVE_BYTE_LIMIT + 1 );
				}
			}
			if ( is_string( $bytes ) && '' !== $bytes && strlen( $bytes ) <= self::SUBTITLE_DRIVE_BYTE_LIMIT
				&& hash_equals( $source_hash, hash( 'sha256', $bytes ) ) ) {
				$cues = $this->count_canonical_subtitle_cues( $bytes );
				if ( ! is_wp_error( $cues ) ) {
					return $bytes;
				}
			}
		}

		$archive = self::extract_subtitle_archive( $metadata );
		if ( null === $archive ) {
			// Not to be had at the moment is not the same as not there.
			if ( null !== $not_reached ) {
				return $not_reached;
			}
			return new WP_Error( 'subtitle_canonical_unavailable', __( 'The canonical subtitle is unavailable.', 'free-library' ), array( 'status' => 404 ) );
		}
		// The envelope must not change canonical identity: its recorded
		// canonical digest must equal the version's own source hash before any
		// provider fetch. A stale or tampered envelope fails closed here.
		if ( 1 !== preg_match( '/^[a-f0-9]{64}$/', $source_hash )
			|| ! hash_equals( $source_hash, $archive['canonical_sha256'] ) ) {
			return new WP_Error( 'subtitle_archive_mismatch', __( 'The archived subtitle does not match its recorded digest.', 'free-library' ), array( 'status' => 502 ) );
		}
		if ( ! self::is_subtitle_drive_archive_available() ) {
			return new WP_Error( 'subtitle_archive_unavailable', __( 'The subtitle archive store is unavailable.', 'free-library' ), array( 'status' => 503 ) );
		}
		try {
			$api = Free_Library_Google_Drive_API::instance();
		} catch ( Throwable $error ) {
			return new WP_Error( 'subtitle_archive_unavailable', __( 'The subtitle archive store is unavailable.', 'free-library' ), array( 'status' => 503 ) );
		}
		$tmp = Free_Library_Files::temporary( 'subtitle-canonical-read' );
		if ( ! $tmp ) {
			return new WP_Error( 'subtitle_canonical_unavailable', __( 'The canonical subtitle is unavailable.', 'free-library' ), array( 'status' => 503 ) );
		}
		$downloaded = $api->download_file_to_path_bounded( $archive['canonical_drive_id'], $tmp, self::SUBTITLE_DRIVE_BYTE_LIMIT );
		if ( is_wp_error( $downloaded ) ) {
			@unlink( $tmp );
			return $downloaded;
		}
		$bytes = file_get_contents( $tmp, false, null, 0, self::SUBTITLE_DRIVE_BYTE_LIMIT + 1 );
		@unlink( $tmp );
		$byte_length = is_string( $bytes ) ? strlen( $bytes ) : null;
		if ( null === $byte_length || (int) $downloaded !== $byte_length || (int) $archive['canonical_bytes'] !== $byte_length ) {
			return new WP_Error( 'subtitle_archive_mismatch', __( 'The archived subtitle does not match its recorded size.', 'free-library' ), array( 'status' => 502 ) );
		}
		if ( ! hash_equals( $archive['canonical_sha256'], hash( 'sha256', $bytes ) )
			|| ! hash_equals( $source_hash, hash( 'sha256', $bytes ) ) ) {
			return new WP_Error( 'subtitle_archive_mismatch', __( 'The archived subtitle does not match its recorded digest.', 'free-library' ), array( 'status' => 502 ) );
		}
		$cues = $this->count_canonical_subtitle_cues( $bytes );
		if ( is_wp_error( $cues ) ) {
			return $cues;
		}
		if ( (int) $cues !== (int) $archive['cue_count'] ) {
			return new WP_Error( 'subtitle_archive_mismatch', __( 'The archived subtitle does not match its recorded cue count.', 'free-library' ), array( 'status' => 502 ) );
		}
		return $bytes;
	}

	/**
	 * Convert candidate timed text using the existing encoding and cue rules.
	 *
	 * @param mixed $content Raw subtitle content.
	 * @return string|WP_Error
	 */
	public function convert_timed_text_to_vtt( $content ) {
		if ( ! is_string( $content ) ) {
			return new WP_Error( 'invalid_subtitle', __( 'Subtitle content must be text.', 'free-library' ), array( 'status' => 422 ) );
		}
		$content = preg_replace( '/^\xEF\xBB\xBF/', '', $content );
		if ( ! preg_match( '//u', $content ) ) {
			if ( function_exists( 'mb_detect_encoding' ) && function_exists( 'mb_convert_encoding' ) ) {
				$encoding = mb_detect_encoding( $content, array( 'UTF-8', 'Windows-1252', 'ISO-8859-1' ), true );
				if ( false !== $encoding ) {
					$content = mb_convert_encoding( $content, 'UTF-8', $encoding );
				}
			}
		}
		if ( ! preg_match( '//u', $content ) ) {
			return new WP_Error( 'invalid_subtitle_encoding', __( 'Subtitle text could not be converted to UTF-8.', 'free-library' ), array( 'status' => 422 ) );
		}
		$content = str_replace( array( "\r\n", "\r" ), "\n", trim( $content ) );
		if ( 0 === strpos( ltrim( $content ), 'WEBVTT' ) ) {
			return rtrim( $content ) . "\n";
		}
		if ( ! preg_match( '/\d{1,2}:\d{2}:\d{2},\d{3}\s+-->\s+\d{1,2}:\d{2}:\d{2},\d{3}/', $content ) ) {
			return new WP_Error( 'invalid_subtitle', __( 'Only valid SRT or WebVTT subtitles are accepted.', 'free-library' ), array( 'status' => 422 ) );
		}
		$content = preg_replace_callback(
			'/(\d{1,2}:\d{2}:\d{2}),(\d{3})(\s+-->\s+)(\d{1,2}:\d{2}:\d{2}),(\d{3})/',
			static function ( $m ) {
				return $m[1] . '.' . $m[2] . $m[3] . $m[4] . '.' . $m[5]; },
			$content
		);
		return "WEBVTT\n\n" . rtrim( $content ) . "\n";
	}

	/**
	 * Check existing playback eligibility using bounded file inspection.
	 *
	 * @param mixed $version Raw version row or projection.
	 * @return true|WP_Error
	 */
	public function validate_version_playback( $version ) {
		$version = (object) $version;
		if ( 'youtube' === $version->source_type ) {
			return true;
		}
		if ( ! empty( $version->is_encrypted ) || ( ! preg_match( '/\.mp4$/i', (string) $version->original_filename ) && ! in_array( strtolower( (string) $version->file_type ), array( 'mp4', 'video/mp4' ), true ) ) ) {
			return new WP_Error( 'unsupported_playback_format', __( 'Only unencrypted H.264/AAC fast-start MP4 can be marked playback compatible.', 'free-library' ), array( 'status' => 422 ) );
		}
		$path    = '';
		$cleanup = false;
		if ( 'local_file' === $version->source_type && str_starts_with( (string) $version->source_value, 'bucket://' ) ) {
			// The same prefix as is asked of Drive.
			$prefix = ( new Free_Library_Bucket_Storage() )->read( (string) $version->source_value, 0, 8 * 1024 * 1024 );
			if ( is_wp_error( $prefix ) ) {
				return $prefix;
			}
			$path    = Free_Library_Files::temporary( 'mp4-validation' );
			$cleanup = true;
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- This operation's own temporary validation prefix.
			if ( ! $path || strlen( $prefix ) !== file_put_contents( $path, $prefix ) ) {
				if ( $path ) {
					wp_delete_file( $path );
				}
				return new WP_Error( 'temp_file_error', __( 'Could not create validation buffer.', 'free-library' ), array( 'status' => 500 ) );
			}
		} elseif ( 'local_file' === $version->source_type ) {
			$path = $this->local_storage->get_path( $version->source_value );
		} elseif ( 'media_library_id' === $version->source_type ) {
			$path = get_attached_file( (int) $version->source_value );
		} elseif ( 'google_drive' === $version->source_type ) {
			$api = Free_Library_Google_Drive_API::instance();
			if ( ! $api->is_authorized() ) {
				return new WP_Error( 'gdrive_not_configured', __( 'Google Drive is not configured.', 'free-library' ), array( 'status' => 503 ) );
			}
			$details = $api->get_file_details( $version->source_value, 'size' );
			if ( is_wp_error( $details ) ) {
				return $details;
			}
			$path    = Free_Library_Files::temporary( 'mp4-validation' );
			$cleanup = true;
			if ( ! $path ) {
				return new WP_Error( 'temp_file_error', __( 'Could not create validation buffer.', 'free-library' ), array( 'status' => 500 ) );
			}
			$end      = min( max( 0, (int) $details->getSize() - 1 ), 8 * 1024 * 1024 - 1 );
			$download = $api->download_file_range_to_path( $version->source_value, $path, 0, $end );
			if ( is_wp_error( $download ) ) {
				// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Best-effort removal of this operation's temporary validation prefix must not replace its result.
				@unlink( $path );
				return $download; }
		}
		if ( ! $path || ! is_readable( $path ) ) {
			return new WP_Error( 'file_not_readable', __( 'The MP4 could not be read for validation.', 'free-library' ), array( 'status' => 422 ) );
		}
		$valid = $this->validate_fast_start_mp4_path( $path );
		if ( $cleanup ) {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Best-effort removal of this operation's temporary validation prefix must not replace its result.
			@unlink( $path );
		}
		return $valid;
	}

	/**
	 * Inspect the existing bounded MP4 prefix for required playback markers.
	 *
	 * @param mixed $path Candidate local validation path.
	 * @return true|WP_Error
	 */
	public function validate_fast_start_mp4_path( $path ) {
		$handle = fopen( $path, 'rb' );
		if ( ! $handle ) {
			return new WP_Error( 'file_not_readable', __( 'The MP4 could not be read for validation.', 'free-library' ), array( 'status' => 422 ) );
		}
		$head = fread( $handle, 8 * 1024 * 1024 );
		fclose( $handle );
		$ftyp     = strpos( $head, 'ftyp' );
		$moov     = strpos( $head, 'moov' );
		$mdat     = strpos( $head, 'mdat' );
		$has_h264 = false !== strpos( $head, 'avc1' ) || false !== strpos( $head, 'avc3' );
		$has_aac  = false !== strpos( $head, 'mp4a' );
		if ( false === $ftyp || $ftyp > 64 || false === $moov || false === $mdat || $moov > $mdat || ! $has_h264 || ! $has_aac ) {
			return new WP_Error( 'incompatible_mp4', __( 'MP4 must be fast-start and contain H.264 video plus AAC audio.', 'free-library' ), array( 'status' => 422 ) );
		}
		return true;
	}
}

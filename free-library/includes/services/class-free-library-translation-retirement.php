<?php
/**
 * Bounded, exact retirement of the current legacy translation table.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
if ( ! class_exists( 'Free_Library_Transaction_State' ) ) {
	require_once __DIR__ . '/../core/class-free-library-transaction-state.php';
}
if ( ! class_exists( 'Free_Library_Media_Storage_Migration' ) ) {
	require_once __DIR__ . '/class-free-library-media-storage-migration.php';
}
if ( ! class_exists( 'Free_Library_Local_Storage' ) ) {
	require_once __DIR__ . '/class-free-library-local-storage.php';
}

/**
 * Retire one completely reviewed family without changing canonical content.
 *
 * The private manifest is a recovery record, not an authority grant. Every
 * operation rechecks the explicit WordPress principal and current item policy.
 *
 * @phpstan-type LegacyRow array{id:int,item_id:int,language:string,type:string,source_type:string|null,source_value:string|null,notes:string|null,is_encrypted:int,original_filename:string|null}
 * @phpstan-type ItemSnapshot array{id:int,parent_id:int|null,author_id:int,content_revision:int,status:string,visibility:string|null,lms_mode:int|null,extra_data:string|null,date_modified:string}
 * @phpstan-type VersionSnapshot array{id:int,item_id:int,author_id:int,file_type:string|null,source_type:string|null,source_value:string|null,is_encrypted:int,original_filename:string|null,language_code:string|null,variant_label:string|null,version_role:string|null,is_primary:int|null,timeline_group:string|null,source_version_id:int|null,source_metadata:string|null,readiness_status:string|null,playback_compatible:int,provider_managed:int,source_hash:string|null,date_created:string|null}
 * @phpstan-type FileProof array{sha256:string,bytes:int}
 * @phpstan-type TranslationRecord array{legacy:LegacyRow,item:ItemSnapshot|null,versions:list<VersionSnapshot>,action:'canonical'|'archive_placeholder',version_id:int|null,file_proof:FileProof|null}
 * @phpstan-type TranslationManifest array{schema_version:1,family:'translation_table',installation_binding:string,actor_id:int,records:list<TranslationRecord>,aliases_before:string|null,created_at:string}
 * @phpstan-type TableMap array{items:string,versions:string,translations:string,old_translations:string,options:string}
 */
final class Free_Library_Translation_Retirement {
	public const ALIASES_OPTION      = 'free_library_translation_retirement_aliases_v1';
	private const MAX_RECORDS        = 100;
	private const MAX_MANIFEST_BYTES = 1048576;
	private const MAX_ROW_TEXT_BYTES = 65536;
	private const MAX_ALIAS_BYTES    = 65536;
	/**
	 * Alias entries a merged map may hold across families.
	 *
	 * One family admits MAX_RECORDS records; the byte limit is the real
	 * storage bound, so this count only stops a pathological map.
	 */
	private const MAX_ALIASES        = 1000;
	private const MAX_RECEIPT_BYTES  = 1187840;
	private const MAX_FILE_BYTES     = 8388608;
	private const FAMILY             = 'translation_table';

	/** Exact ordered fields required in the current legacy table. @var list<string> */
	private const LEGACY_FIELDS = array( 'id', 'item_id', 'language', 'type', 'source_type', 'source_value', 'notes', 'is_encrypted', 'original_filename' );
	/** Exact ordered item preimage fields used for policy reproof. @var list<string> */
	private const ITEM_FIELDS = array( 'id', 'parent_id', 'author_id', 'content_revision', 'status', 'visibility', 'lms_mode', 'extra_data', 'date_modified' );
	/** Exact ordered fields captured for every canonical version. @var list<string> */
	private const VERSION_FIELDS = array( 'id', 'item_id', 'author_id', 'file_type', 'source_type', 'source_value', 'is_encrypted', 'original_filename', 'language_code', 'variant_label', 'version_role', 'is_primary', 'timeline_group', 'source_version_id', 'source_metadata', 'readiness_status', 'playback_compatible', 'provider_managed', 'source_hash', 'date_created' );

	/**
	 * Build the full current-table manifest without persistent writes.
	 *
	 * @param int $actor Explicit WordPress principal.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function plan( int $actor ): array|WP_Error {
		global $wpdb;
		$stage    = 'actor';
		$previous = null;
		try {
			self::suppress_errors( $previous );
			self::actor( $actor );
			$stage   = 'binding';
			$binding = self::installation_binding();
			$stage   = 'schema';
			$tables  = self::tables();
			self::assert_current_schema( $tables['translations'] );
			self::assert_old_table_empty( $tables['old_translations'] );
			$stage    = 'snapshot';
			$manifest = self::build_manifest( $actor, $binding, $tables, false );
			self::validate_manifest( $manifest, $actor );
			return $manifest;
		} catch ( Throwable $throwable ) {
			return self::failure( 'plan', $stage, 'not_committed' );
		} finally {
			self::restore_error_suppression( $previous );
		}
	}

	/**
	 * Apply the complete reviewed family or prove its exact committed replay.
	 *
	 * @param array<mixed> $manifest Reviewed private manifest.
	 * @param int          $actor Explicit WordPress principal.
	 * @return array<string,mixed>|WP_Error
	 * @throws RuntimeException When the operation cannot produce a finite result.
	 */
	public static function apply( array $manifest, int $actor ): array|WP_Error {
		return self::mutate( $manifest, $actor, 'apply' );
	}

	/**
	 * Restore the exact original family rows and alias option.
	 *
	 * @param array<mixed> $manifest Original private manifest.
	 * @param int          $actor Explicit WordPress principal.
	 * @return array<string,mixed>|WP_Error
	 * @throws RuntimeException When the operation cannot produce a finite result.
	 */
	public static function restore( array $manifest, int $actor ): array|WP_Error {
		return self::mutate( $manifest, $actor, 'restore' );
	}

	/**
	 * Read-only proof of the exact applied postimage.
	 *
	 * @param array<mixed> $manifest Original private manifest.
	 * @param int          $actor Explicit WordPress principal.
	 * @return array<string,mixed>|WP_Error
	 * @throws RuntimeException Internal invariant exceptions are returned as finite WP_Error results.
	 */
	public static function verify( array $manifest, int $actor ): array|WP_Error {
		global $wpdb;
		$stage    = 'input';
		$previous = null;
		try {
			self::suppress_errors( $previous );
			$digest = self::validate_manifest( $manifest, $actor );
			$stage  = 'actor';
			self::actor( $actor );
			$stage = 'binding';
			if ( ! hash_equals( $manifest['installation_binding'], self::installation_binding() ) ) {
				throw new RuntimeException();
			}
			$stage  = 'schema';
			$tables = self::tables();
			self::assert_current_schema( $tables['translations'] );
			self::assert_old_table_empty( $tables['old_translations'] );
			$stage   = 'receipt';
			$receipt = self::read_receipt( $tables['options'], self::receipt_name( $digest ), false );
			if ( null === $receipt ) {
				throw new RuntimeException();
			}
			$applied = self::decode_apply_receipt( $receipt, $manifest, $actor, $digest );
			$stage   = 'postimage';
			self::assert_postimage( $manifest, $actor, $tables, $applied['aliases_after'], false );
			return self::result( $manifest, $digest, 'verify', false );
		} catch ( Throwable $throwable ) {
			return self::failure( 'verify', $stage, 'not_committed' );
		} finally {
			self::restore_error_suppression( $previous );
		}
	}

	/**
	 * Resolve one private legacy ID alias without querying legacy tables.
	 *
	 * @param int $id Legacy translation ID.
	 * @return array{item_id:int,version_id:int|null}|null|WP_Error
	 * @throws RuntimeException When the option query cannot be proved.
	 */
	public static function download_alias( int $id ): array|null|WP_Error {
		global $wpdb;
		$previous = null;
		try {
			if ( $id < 1 ) {
				return null;
			}
			if ( ! isset( $wpdb ) || ! is_object( $wpdb ) || ! is_string( $wpdb->options ?? null ) || '' === $wpdb->options ) {
				throw new RuntimeException();
			}
			self::suppress_errors( $previous );
			$state = self::read_alias_state( $wpdb->options, false );
			if ( null === $state ) {
				return null;
			}
			$aliases = self::decode_aliases( $state['raw'] );
			$key     = (string) $id;
			return array_key_exists( $key, $aliases ) ? $aliases[ $key ] : null;
		} catch ( Throwable $throwable ) {
			return new WP_Error( 'translation_download_unavailable', __( 'The download could not be verified. Please try again.', 'free-library' ), array( 'status' => 503 ) );
		} finally {
			self::restore_error_suppression( $previous );
		}
	}

	/**
	 * Own only this family transaction and its ordered coordination locks.
	 *
	 * @param array<mixed> $manifest Reviewed private manifest.
	 * @param int          $actor Explicit principal.
	 * @param string       $operation apply or restore.
	 * @return array<string,mixed>|WP_Error
	 * @throws RuntimeException When an internal operation cannot be proved.
	 */
	private static function mutate( array $manifest, int $actor, string $operation ): array|WP_Error {
		global $wpdb;
		$stage             = 'input';
		$previous          = null;
		$family_locked     = false;
		$item_locks        = array();
		$owned_transaction = false;
		$commit_attempted  = false;
		$committed         = false;
		$failure           = false;
		$outcome           = 'not_committed';
		$result            = null;
		try {
			self::suppress_errors( $previous );
			$digest = self::validate_manifest( $manifest, $actor );
			$stage  = 'actor';
			self::actor( $actor );
			$stage = 'binding';
			if ( ! hash_equals( $manifest['installation_binding'], self::installation_binding() ) ) {
				throw new RuntimeException();
			}
			$stage  = 'schema';
			$tables = self::tables();
			self::assert_current_schema( $tables['translations'] );
			self::assert_old_table_empty( $tables['old_translations'] );
			self::assert_transactional_engines( $tables );
			$stage = 'transaction_probe';
			if ( false !== Free_Library_Transaction_State::is_active( $wpdb ) ) {
				throw new RuntimeException();
			}
			$stage = 'family_lock';
			self::acquire_family_lock( $manifest['installation_binding'] );
			$family_locked = true;
			$stage         = 'item_storage_locks';
			foreach ( self::item_ids( $manifest ) as $item_id ) {
				$locked = Free_Library_Media_Storage_Migration::acquire_item_storage_lock( $item_id, 0 );
				if ( true !== $locked ) {
					throw new RuntimeException();
				}
				$item_locks[] = $item_id;
			}
			$stage             = 'transaction_start';
			$owned_transaction = true;
			self::write( 'START TRANSACTION', array( 0 ) );
			if ( true !== Free_Library_Transaction_State::is_active( $wpdb ) ) {
				throw new RuntimeException();
			}
			self::assert_current_schema( $tables['translations'] );
			self::assert_old_table_empty( $tables['old_translations'] );
			$stage       = 'receipt_lock';
			$receipt_key = self::receipt_name( $digest );
			$receipt_raw = self::read_receipt( $tables['options'], $receipt_key, true );
			$inverse_key = self::restore_name( $digest );
			$inverse_raw = self::read_receipt( $tables['options'], $inverse_key, true );

			if ( 'apply' === $operation && null === $receipt_raw ) {
				if ( null !== $inverse_raw ) {
					throw new RuntimeException();
				}
				$stage   = 'reproof';
				$current = self::build_manifest( $actor, $manifest['installation_binding'], $tables, true );
				self::validate_manifest( $current, $actor );
				if ( self::structural_json( $current ) !== self::structural_json( $manifest ) ) {
					throw new RuntimeException();
				}
				$aliases_after = self::aliases_after( $manifest );
				$stage         = 'legacy_delete';
				self::delete_legacy_rows( $tables['translations'], $manifest['records'] );
				$stage = 'alias_write';
				self::write_alias_state( $tables['options'], $manifest['aliases_before'], $aliases_after );
				$stage = 'postimage';
				self::assert_postimage( $manifest, $actor, $tables, $aliases_after, true );
				$result  = self::result( $manifest, $digest, 'apply', false );
				$receipt = self::apply_receipt( $manifest, $digest, $actor, $aliases_after, $result );
				$stage   = 'receipt_insert';
				self::insert_receipt( $tables['options'], $receipt_key, $receipt );
				$stage = 'receipt_readback';
				if ( self::read_receipt( $tables['options'], $receipt_key, true ) !== $receipt ) {
					throw new RuntimeException();
				}
			} elseif ( 'apply' === $operation ) {
				if ( null !== $inverse_raw ) {
					throw new RuntimeException();
				}
				$stored = self::decode_apply_receipt( $receipt_raw, $manifest, $actor, $digest );
				$stage  = 'replay_postimage';
				self::assert_postimage( $manifest, $actor, $tables, $stored['aliases_after'], true );
				$result = self::result( $manifest, $digest, 'apply', true );
			} elseif ( 'restore' === $operation && null === $receipt_raw ) {
				throw new RuntimeException();
			} elseif ( 'restore' === $operation ) {
				$stored = self::decode_apply_receipt( $receipt_raw, $manifest, $actor, $digest );
				if ( null !== $inverse_raw ) {
					$inverse = self::decode_restore_receipt( $inverse_raw, $manifest, $actor, $digest, $stored['aliases_after'] );
					$stage   = 'restore_replay_postimage';
					self::assert_restored_preimage( $manifest, $actor, $tables, $inverse['aliases_after'], true );
					$result = self::result( $manifest, $digest, 'restore', true );
				} else {
					$stage = 'restore_postimage';
					self::assert_postimage( $manifest, $actor, $tables, $stored['aliases_after'], true );
					$stage = 'restore_legacy_insert';
					self::insert_legacy_rows( $tables['translations'], $manifest['records'] );
					$stage = 'restore_alias_write';
					self::write_alias_state( $tables['options'], $stored['aliases_after'], $manifest['aliases_before'] );
					$stage = 'restore_preimage';
					self::assert_restored_preimage( $manifest, $actor, $tables, $manifest['aliases_before'], true );
					$result  = self::result( $manifest, $digest, 'restore', false );
					$inverse = self::restore_receipt( $manifest, $digest, $actor, $stored['aliases_after'], $manifest['aliases_before'], $result );
					$stage   = 'restore_receipt_insert';
					self::insert_receipt( $tables['options'], $inverse_key, $inverse );
					$stage = 'restore_receipt_readback';
					if ( self::read_receipt( $tables['options'], $inverse_key, true ) !== $inverse ) {
						throw new RuntimeException();
					}
				}
			}

			$stage            = 'commit';
			$commit_attempted = true;
			self::write( 'COMMIT AND NO CHAIN NO RELEASE', array( 0 ) );
			if ( false !== Free_Library_Transaction_State::is_active( $wpdb ) ) {
				throw new RuntimeException();
			}
			$committed         = true;
			$owned_transaction = false;
			$outcome           = 'completed';
		} catch ( Throwable $throwable ) {
			$failure = true;
			if ( $commit_attempted ) {
				$outcome = 'unknown';
			} elseif ( $owned_transaction ) {
				try {
					// The connection was proven idle before this operation issued START.
					// Therefore rollback can only target the transaction this service owns,
					// even when the follow-up state probe itself was inconclusive.
					self::write( 'ROLLBACK AND NO CHAIN NO RELEASE', array( 0 ) );
					$outcome = false === Free_Library_Transaction_State::is_active( $wpdb ) ? 'not_committed' : 'unknown';
				} catch ( Throwable $rollback_error ) {
					$outcome = 'unknown';
				}
			}
		} finally {
			$release_failed = false;
			foreach ( array_reverse( $item_locks ) as $item_id ) {
				try {
					Free_Library_Media_Storage_Migration::release_item_storage_lock( $item_id );
				} catch ( Throwable $throwable ) {
					$release_failed = true;
				}
			}
			if ( $family_locked ) {
				try {
					self::release_family_lock( $manifest['installation_binding'] );
				} catch ( Throwable $throwable ) {
					$release_failed = true;
				}
			}
			self::restore_error_suppression( $previous );
			if ( $release_failed ) {
				$failure = true;
				$stage   = 'lock_release';
				$outcome = $committed ? 'committed_drift' : ( $commit_attempted ? 'unknown' : 'not_committed' );
			}
		}
		if ( $failure ) {
			return self::failure( $operation, $stage, $outcome );
		}
		return $result ?? self::failure( $operation, 'result', 'committed_drift' );
	}

	/**
	 * Build a reviewed full-family manifest from strict native reads.
	 *
	 * @param int                  $actor Explicit principal.
	 * @param string               $binding Current installation binding.
	 * @param array<string,string> $tables Physical table names.
	 * @param bool                 $lock Whether reads are made under owned row locks.
	 * @return array<string,mixed>
	 * @throws RuntimeException When the complete family cannot be proved.
	 */
	private static function build_manifest( int $actor, string $binding, array $tables, bool $lock ): array {
		self::assert_current_schema( $tables['translations'] );
		self::assert_old_table_empty( $tables['old_translations'] );
		$manifest_bytes = 0;
		$legacy_rows    = self::read_legacy_rows( $tables['translations'], $lock, $manifest_bytes );
		if ( count( $legacy_rows ) < 1 || count( $legacy_rows ) > self::MAX_RECORDS ) {
			throw new RuntimeException();
		}
		$legacy = array();
		$ids    = array();
		$last   = 0;
		foreach ( $legacy_rows as $row ) {
			$normalized = $row;
			if ( $normalized['id'] <= $last ) {
				throw new RuntimeException();
			}
			$last                          = $normalized['id'];
			$legacy[]                      = $normalized;
			$ids[ $normalized['item_id'] ] = $normalized['item_id'];
		}
		$ids = array_values( $ids );
		sort( $ids, SORT_NUMERIC );
		$items    = array();
		$versions = array();
		foreach ( $ids as $item_id ) {
			$items[ $item_id ] = self::read_item( $tables['items'], $item_id, $lock, $actor, $manifest_bytes );
		}
		foreach ( $ids as $item_id ) {
			$versions[ $item_id ] = self::read_versions( $tables['versions'], $item_id, $lock, $manifest_bytes );
		}
		$alias_state = self::read_alias_state( $tables['options'], $lock );
		$alias_map   = null === $alias_state ? array() : self::decode_aliases( $alias_state['raw'] );
		$records     = array();
		foreach ( $legacy as $row ) {
			$item_id = $row['item_id'];
			$record  = self::classify( $row, $items[ $item_id ], $versions[ $item_id ] );
			$key     = (string) $row['id'];
			$target  = array(
				'item_id'    => $item_id,
				'version_id' => $record['version_id'],
			);
			if ( array_key_exists( $key, $alias_map ) && $alias_map[ $key ] !== $target ) {
				throw new RuntimeException();
			}
			$record       = array(
				'legacy'     => $row,
				'item'       => $items[ $item_id ],
				'versions'   => $versions[ $item_id ],
				'action'     => $record['action'],
				'version_id' => $record['version_id'],
				'file_proof' => $record['file_proof'],
			);
			$record_bytes = strlen( self::canonical_json( $record ) );
			$records[]       = $record;
		}
		$manifest = array(
			'schema_version'       => 1,
			'family'               => self::FAMILY,
			'installation_binding' => $binding,
			'actor_id'             => $actor,
			'records'              => $records,
			'aliases_before'       => null === $alias_state ? null : $alias_state['raw'],
			'created_at'           => gmdate( 'Y-m-d H:i:s' ),
		);
		$bytes    = self::canonical_json( $manifest );
		if ( strlen( $bytes ) > self::MAX_MANIFEST_BYTES ) {
			throw new RuntimeException();
		}
		self::decode_aliases( (string) self::aliases_after( $manifest ) );
		return $manifest;
	}

	/**
	 * Find the unique canonical counterpart or the exact source-less archive.
	 *
	 * @param array<mixed>       $legacy Normalized current-table row.
	 * @param array<mixed>|null  $item Normalized item snapshot.
	 * @param list<array<mixed>> $versions Normalized complete version census.
	 * @return array{action:string,version_id:int|null,file_proof:array<string,mixed>|null}
	 * @throws RuntimeException When correspondence or its proof is ambiguous.
	 */
	private static function classify( array $legacy, ?array $item, array $versions ): array {
		if ( self::source_less( $legacy['source_value'] ) ) {
			return array(
				'action'     => 'archive_placeholder',
				'version_id' => null,
				'file_proof' => null,
			);
		}
		if ( ! in_array( $legacy['type'], array( 'subtitle', 'subtitles', 'text_translation' ), true ) || null === $legacy['source_type'] || '' === $legacy['source_type'] ) {
			throw new RuntimeException();
		}
		$role       = in_array( $legacy['type'], array( 'subtitle', 'subtitles' ), true ) ? 'subtitle' : 'translated_document';
		$language   = self::language( $legacy['language'] );
		$candidates = array();
		foreach ( $versions as $version ) {
			if ( $version['version_role'] !== $role || self::language( $version['language_code'] ) !== $language || $version['variant_label'] !== $legacy['notes'] || $version['is_encrypted'] !== $legacy['is_encrypted'] ) {
				continue;
			}
			$direct   = is_string( $version['source_type'] ) && '' !== $version['source_type'] && is_string( $version['source_value'] ) && ! self::source_less( $version['source_value'] ) && $version['source_type'] === $legacy['source_type'] && $version['source_value'] === $legacy['source_value'];
			$original = false;
			$metadata = self::metadata_object( $version['source_metadata'] );
			if ( null !== $metadata && property_exists( $metadata, 'original_source_type' ) && property_exists( $metadata, 'original_source_value' ) ) {
				$original = 'local_file' === $version['source_type'] && is_string( $metadata->original_source_type ) && '' !== $metadata->original_source_type && is_string( $metadata->original_source_value ) && ! self::source_less( $metadata->original_source_value ) && $metadata->original_source_type === $legacy['source_type'] && $metadata->original_source_value === $legacy['source_value'];
			}
			if ( $direct || $original ) {
				$candidates[] = array(
					'version' => $version,
					'method'  => $direct ? 'direct' : 'original',
				);
			}
		}
		if ( 1 !== count( $candidates ) ) {
			throw new RuntimeException();
		}
		$candidate = $candidates[0];
		$version   = $candidate['version'];
		$method    = $candidate['method'];
		if ( 'direct' === $method && $version['original_filename'] !== $legacy['original_filename'] ) {
			throw new RuntimeException();
		}
		if ( null === $item && 'quarantined' !== $version['readiness_status'] ) {
			throw new RuntimeException();
		}
		if ( ! in_array( $version['readiness_status'], array( 'ready', 'quarantined' ), true ) ) {
			throw new RuntimeException();
		}
		if ( 'original' === $method && ( 'local_file' !== $version['source_type'] || 'ready' !== $version['readiness_status'] || 0 !== $version['is_encrypted'] || 'subtitle' !== $role ) ) {
			throw new RuntimeException();
		}
		$file_proof = null;
		if ( 'local_file' === $version['source_type'] && 'ready' === $version['readiness_status'] ) {
			$file_proof = self::prove_local_file( $version['source_value'], 'subtitle' === $role );
		}
		return array(
			'action'     => 'canonical',
			'version_id' => $version['id'],
			'file_proof' => $file_proof,
		);
	}

	/**
	 * Strictly read and normalize one legacy row, preserving all text and NULLs.
	 *
	 * @param array<string,mixed> $row Native row.
	 * @return array<string,mixed>
	 * @throws RuntimeException When the database row is malformed.
	 */
	private static function normalize_legacy( array $row ): array {
		self::exact_keys( $row, self::LEGACY_FIELDS );
		$row['id']           = self::integer( $row['id'], 1 );
		$row['item_id']      = self::integer( $row['item_id'], 1 );
		$row['is_encrypted'] = self::bit( $row['is_encrypted'] );
		foreach ( array( 'language', 'type', 'source_type', 'source_value', 'notes', 'original_filename' ) as $field ) {
			self::nullable_string( $row, $field );
		}
		if ( ! is_string( $row['language'] ) || ! is_string( $row['type'] ) ) {
			throw new RuntimeException();
		}
		return $row;
	}

	/**
	 * Normalize the exact item preimage and its numeric database fields.
	 *
	 * @param array<string,mixed> $row Native item row.
	 * @return array<string,mixed>
	 * @throws RuntimeException The database row is malformed.
	 */
	private static function normalize_item( array $row ): array {
		self::exact_keys( $row, self::ITEM_FIELDS );
		$row['id']               = self::integer( $row['id'], 1 );
		$row['parent_id']        = null === $row['parent_id'] ? null : self::integer( $row['parent_id'] );
		$row['author_id']        = self::integer( $row['author_id'] );
		$row['content_revision'] = self::integer( $row['content_revision'], 1 );
		$row['lms_mode']         = null === $row['lms_mode'] ? null : self::integer( $row['lms_mode'] );
		foreach ( array( 'status', 'visibility', 'extra_data', 'date_modified' ) as $field ) {
			self::nullable_string( $row, $field );
		}
		if ( ! is_string( $row['status'] ) || ! is_string( $row['date_modified'] ) ) {
			throw new RuntimeException();
		}
		return $row;
	}

	/**
	 * Normalize one complete canonical version census row.
	 *
	 * @param array<string,mixed> $row Native version row.
	 * @return array<string,mixed>
	 * @throws RuntimeException When the database row is malformed.
	 */
	private static function normalize_version( array $row ): array {
		self::exact_keys( $row, self::VERSION_FIELDS );
		$row['id']                  = self::integer( $row['id'], 1 );
		$row['item_id']             = self::integer( $row['item_id'], 1 );
		$row['author_id']           = self::integer( $row['author_id'] );
		$row['is_encrypted']        = self::bit( $row['is_encrypted'] );
		$row['is_primary']          = null === $row['is_primary'] ? null : self::bit( $row['is_primary'] );
		$row['source_version_id']   = null === $row['source_version_id'] ? null : self::integer( $row['source_version_id'] );
		$row['playback_compatible'] = self::bit( $row['playback_compatible'] );
		$row['provider_managed']    = self::bit( $row['provider_managed'] );
		foreach ( array( 'file_type', 'source_type', 'source_value', 'original_filename', 'language_code', 'variant_label', 'version_role', 'timeline_group', 'source_metadata', 'readiness_status', 'source_hash', 'date_created' ) as $field ) {
			self::nullable_string( $row, $field );
		}
		if ( null !== $row['source_metadata'] ) {
			self::metadata_object( $row['source_metadata'] );
		}
		return $row;
	}

	/**
	 * Validate exact manifest shapes without coercing manifest values.
	 *
	 * @param array<mixed> $manifest Candidate manifest.
	 * @param int          $actor Explicit principal.
	 * @return string Canonical manifest digest.
	 * @throws RuntimeException The manifest fails exact structural or correspondence validation.
	 */
	private static function validate_manifest( array $manifest, int $actor ): string {
		self::exact_keys( $manifest, array( 'schema_version', 'family', 'installation_binding', 'actor_id', 'records', 'aliases_before', 'created_at' ) );
		if ( 1 !== $manifest['schema_version'] || self::FAMILY !== $manifest['family'] || ! self::is_hash( $manifest['installation_binding'] ) || ! is_int( $manifest['actor_id'] ) || $actor !== $manifest['actor_id'] || ! is_array( $manifest['records'] ) || ! array_is_list( $manifest['records'] ) || count( $manifest['records'] ) < 1 || count( $manifest['records'] ) > self::MAX_RECORDS || ( null !== $manifest['aliases_before'] && ! is_string( $manifest['aliases_before'] ) ) || ! is_string( $manifest['created_at'] ) ) {
			throw new RuntimeException();
		}
		self::valid_timestamp( $manifest['created_at'] );
		if ( null !== $manifest['aliases_before'] ) {
			self::decode_aliases( $manifest['aliases_before'] );
		}
		$last_id = 0;
		$by_item = array();
		foreach ( $manifest['records'] as $record ) {
			if ( ! is_array( $record ) ) {
				throw new RuntimeException();
			}
			self::exact_keys( $record, array( 'legacy', 'item', 'versions', 'action', 'version_id', 'file_proof' ) );
			$legacy = self::manifest_legacy( $record['legacy'] );
			if ( $legacy['id'] <= $last_id ) {
				throw new RuntimeException();
			}
			$last_id    = $legacy['id'];
			$item       = null === $record['item'] ? null : self::manifest_item( $record['item'], $legacy['item_id'] );
			$versions   = self::manifest_versions( $record['versions'], $legacy['item_id'] );
			$classified = self::classify( $legacy, $item, $versions );
			if ( $record['action'] !== $classified['action'] || $record['version_id'] !== $classified['version_id'] || self::canonical_json( $record['file_proof'] ) !== self::canonical_json( $classified['file_proof'] ) ) {
				throw new RuntimeException();
			}
			if ( isset( $by_item[ $legacy['item_id'] ] ) && ( self::canonical_json( $by_item[ $legacy['item_id'] ]['item'] ) !== self::canonical_json( $item ) || self::canonical_json( $by_item[ $legacy['item_id'] ]['versions'] ) !== self::canonical_json( $versions ) ) ) {
				throw new RuntimeException();
			}
			$by_item[ $legacy['item_id'] ] = array(
				'item'     => $item,
				'versions' => $versions,
			);
		}
		$bytes = self::canonical_json( $manifest );
		if ( strlen( $bytes ) > self::MAX_MANIFEST_BYTES ) {
			throw new RuntimeException();
		}
		return hash( 'sha256', $bytes );
	}

	/**
	 * Validate the nine manifest legacy fields, which are already normalized.
	 *
	 * @param mixed $row Candidate legacy row.
	 * @return LegacyRow Validated normalized row.
	 * @throws RuntimeException When the row is malformed.
	 */
	private static function manifest_legacy( mixed $row ): array {
		if ( ! is_array( $row ) ) {
			throw new RuntimeException();
		}
		self::exact_keys( $row, self::LEGACY_FIELDS );
		if ( ! is_int( $row['id'] ) || $row['id'] < 1 || ! is_int( $row['item_id'] ) || $row['item_id'] < 1 || ! is_int( $row['is_encrypted'] ) || ! in_array( $row['is_encrypted'], array( 0, 1 ), true ) ) {
			throw new RuntimeException();
		}
		foreach ( array( 'language', 'type' ) as $field ) {
			if ( ! is_string( $row[ $field ] ) ) {
				throw new RuntimeException();
			}
		}
		foreach ( array( 'source_type', 'source_value', 'notes', 'original_filename' ) as $field ) {
			if ( null !== $row[ $field ] && ! is_string( $row[ $field ] ) ) {
				throw new RuntimeException();
			}
		}
		return $row;
	}

	/**
	 * Validate one manifest item projection.
	 *
	 * @param mixed $row Candidate item projection.
	 * @param int   $expected_id Expected legacy item ID.
	 * @return ItemSnapshot Validated normalized snapshot.
	 * @throws RuntimeException When the snapshot is malformed.
	 */
	private static function manifest_item( mixed $row, int $expected_id ): array {
		if ( ! is_array( $row ) ) {
			throw new RuntimeException();
		}
		self::exact_keys( $row, self::ITEM_FIELDS );
		if ( ! is_int( $row['id'] ) || $expected_id !== $row['id'] || ! is_int( $row['author_id'] ) || $row['author_id'] < 0 || ! is_int( $row['content_revision'] ) || $row['content_revision'] < 1 || ( null !== $row['parent_id'] && ( ! is_int( $row['parent_id'] ) || $row['parent_id'] < 0 ) ) ) {
			throw new RuntimeException();
		}
		foreach ( array( 'status', 'date_modified' ) as $field ) {
			if ( ! is_string( $row[ $field ] ) ) {
				throw new RuntimeException();
			}
		}
		if ( null !== $row['lms_mode'] && ! is_int( $row['lms_mode'] ) ) {
			throw new RuntimeException();
		}
		foreach ( array( 'visibility', 'extra_data' ) as $field ) {
			if ( null !== $row[ $field ] && ! is_string( $row[ $field ] ) ) {
				throw new RuntimeException();
			}
		}
		return $row;
	}

	/**
	 * Validate the full ordered 20-field version census.
	 *
	 * @param mixed $rows Candidate ordered version rows.
	 * @param int   $item_id Expected owner item ID.
	 * @return list<VersionSnapshot> Validated sorted version census.
	 * @throws RuntimeException When the census is malformed.
	 */
	private static function manifest_versions( mixed $rows, int $item_id ): array {
		if ( ! is_array( $rows ) || ! array_is_list( $rows ) || count( $rows ) > 100 ) {
			throw new RuntimeException();
		}
		$last = 0;
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				throw new RuntimeException();
			}
			self::exact_keys( $row, self::VERSION_FIELDS );
			if ( ! is_int( $row['id'] ) || $row['id'] <= $last || ! is_int( $row['item_id'] ) || $item_id !== $row['item_id'] || ! is_int( $row['author_id'] ) || $row['author_id'] < 0 || ! is_int( $row['is_encrypted'] ) || ! in_array( $row['is_encrypted'], array( 0, 1 ), true ) || ( null !== $row['is_primary'] && ( ! is_int( $row['is_primary'] ) || ! in_array( $row['is_primary'], array( 0, 1 ), true ) ) ) || ( null !== $row['source_version_id'] && ( ! is_int( $row['source_version_id'] ) || $row['source_version_id'] < 0 ) ) || ! is_int( $row['playback_compatible'] ) || ! in_array( $row['playback_compatible'], array( 0, 1 ), true ) || ! is_int( $row['provider_managed'] ) || ! in_array( $row['provider_managed'], array( 0, 1 ), true ) ) {
				throw new RuntimeException();
			}
			foreach ( array( 'file_type', 'source_type', 'source_value', 'original_filename', 'language_code', 'variant_label', 'version_role', 'timeline_group', 'source_metadata', 'readiness_status', 'source_hash', 'date_created' ) as $field ) {
				if ( null !== $row[ $field ] && ! is_string( $row[ $field ] ) ) {
					throw new RuntimeException();
				}
			}
			if ( null !== $row['source_metadata'] ) {
				self::metadata_object( $row['source_metadata'] );
			}
			$last = $row['id'];
		}
		return $rows;
	}

	/**
	 * Reprove the exact canonical/item/file preimages for every manifest item.
	 *
	 * @param array<mixed>         $manifest Original manifest.
	 * @param int                  $actor Explicit principal.
	 * @param array<string,string> $tables Current table names.
	 * @param bool                 $lock Whether to use locking reads.
	 * @throws RuntimeException The locked or read-only canonical preimages have drifted.
	 */
	private static function assert_manifest_snapshots( array $manifest, int $actor, array $tables, bool $lock ): void {
		$expected = array();
		foreach ( $manifest['records'] as $record ) {
			$legacy = $record['legacy'];
			$id     = $legacy['item_id'];
			if ( ! isset( $expected[ $id ] ) ) {
				$expected[ $id ] = array(
					'item'     => $record['item'],
					'versions' => $record['versions'],
				);
			}
		}
		ksort( $expected, SORT_NUMERIC );
		$snapshot_bytes = 0;
		foreach ( $expected as $item_id => $snapshot ) {
			$item     = self::read_item( $tables['items'], (int) $item_id, $lock, $actor, $snapshot_bytes );
			$versions = self::read_versions( $tables['versions'], (int) $item_id, $lock, $snapshot_bytes );
			if ( self::canonical_json( $item ) !== self::canonical_json( $snapshot['item'] ) || self::canonical_json( $versions ) !== self::canonical_json( $snapshot['versions'] ) ) {
				throw new RuntimeException();
			}
		}
		foreach ( $manifest['records'] as $record ) {
			$reclassified = self::classify( $record['legacy'], $record['item'], $record['versions'] );
			if ( $reclassified['action'] !== $record['action'] || $reclassified['version_id'] !== $record['version_id'] || self::canonical_json( $reclassified['file_proof'] ) !== self::canonical_json( $record['file_proof'] ) ) {
				throw new RuntimeException();
			}
		}
	}

	/**
	 * Prove an applied postimage and the unchanged canonical/file preimages.
	 *
	 * @param array<mixed>         $manifest Original manifest.
	 * @param int                  $actor Explicit principal.
	 * @param array<string,string> $tables Physical tables.
	 * @param string|null          $aliases_after Exact expected alias option value.
	 * @param bool                 $lock Whether to use locking reads.
	 * @throws RuntimeException The applied legacy, alias or canonical postimage has drifted.
	 */
	private static function assert_postimage( array $manifest, int $actor, array $tables, ?string $aliases_after, bool $lock ): void {
		$payload_bytes = 0;
		$rows          = self::read_legacy_rows( $tables['translations'], $lock, $payload_bytes );
		if ( array() !== $rows ) {
			throw new RuntimeException();
		}
		self::assert_manifest_snapshots( $manifest, $actor, $tables, $lock );
		$aliases = self::read_alias_state( $tables['options'], $lock );
		$actual  = null === $aliases ? null : $aliases['raw'];
		if ( $actual !== $aliases_after ) {
			throw new RuntimeException();
		}
	}

	/**
	 * Prove the exact restored legacy rows and original alias option.
	 *
	 * @param array<mixed>         $manifest Original manifest.
	 * @param int                  $actor Explicit principal.
	 * @param array<string,string> $tables Physical tables.
	 * @param string|null          $aliases_before Exact original alias bytes.
	 * @param bool                 $lock Whether to use locking reads.
	 * @throws RuntimeException The restored legacy, alias or canonical preimage has drifted.
	 */
	private static function assert_restored_preimage( array $manifest, int $actor, array $tables, ?string $aliases_before, bool $lock ): void {
		$payload_bytes = 0;
		$rows          = self::read_legacy_rows( $tables['translations'], $lock, $payload_bytes );
		if ( count( $rows ) !== count( $manifest['records'] ) ) {
			throw new RuntimeException();
		}
		foreach ( $rows as $index => $row ) {
			if ( self::canonical_json( self::normalize_legacy( $row ) ) !== self::canonical_json( $manifest['records'][ $index ]['legacy'] ) ) {
				throw new RuntimeException();
			}
		}
		self::assert_manifest_snapshots( $manifest, $actor, $tables, $lock );
		$aliases = self::read_alias_state( $tables['options'], $lock );
		$actual  = null === $aliases ? null : $aliases['raw'];
		if ( $actual !== $aliases_before ) {
			throw new RuntimeException();
		}
	}

	/**
	 * Build the exact merged alias JSON without exposing provenance.
	 *
	 * @param array<mixed> $manifest Validated full-family manifest.
	 * @return string Nonempty alias option value for the nonempty family.
	 * @throws RuntimeException When the map conflicts or exceeds its limit.
	 */
	private static function aliases_after( array $manifest ): string {
		$map        = null === $manifest['aliases_before'] ? array() : self::decode_aliases( $manifest['aliases_before'] );
		$map_before = null === $manifest['aliases_before'] ? null : self::decode_aliases( $manifest['aliases_before'] );
		foreach ( $manifest['records'] as $record ) {
			$key    = (string) $record['legacy']['id'];
			$target = array(
				'item_id'    => $record['legacy']['item_id'],
				'version_id' => $record['version_id'],
			);
			if ( array_key_exists( $key, $map ) && $map[ $key ] !== $target ) {
				throw new RuntimeException();
			}
			$map[ $key ] = $target;
		}
		if ( null !== $map_before && $map_before === $map ) {
			return $manifest['aliases_before'];
		}
		if ( array() === $map ) {
			throw new RuntimeException();
		}
		uksort( $map, 'strcmp' );
		$object = new stdClass();
		foreach ( $map as $key => $value ) {
			$object->{ (string) $key} = (object) $value;
		}
		$raw = self::canonical_json( $object );
		self::decode_aliases( $raw );
		return $raw;
	}

	/**
	 * Decode and strictly validate the private alias map.
	 *
	 * @return array<string,array{item_id:int,version_id:int|null}>
	 * @param string $raw Raw private JSON bytes.
	 * @throws RuntimeException The private alias data is malformed.
	 */
	private static function decode_aliases( string $raw ): array {
		if ( '' === $raw || strlen( $raw ) > self::MAX_ALIAS_BYTES ) {
			throw new RuntimeException();
		}
		self::assert_no_duplicate_json_keys( $raw );
		$value = json_decode( $raw, false, 16, JSON_THROW_ON_ERROR );
		if ( ! $value instanceof stdClass || count( get_object_vars( $value ) ) > self::MAX_ALIASES ) {
			throw new RuntimeException();
		}
		$aliases = array();
		foreach ( get_object_vars( $value ) as $key => $entry ) {
			$key = (string) $key;
			if ( ! self::is_positive_decimal( $key ) || ! $entry instanceof stdClass ) {
				throw new RuntimeException();
			}
			$fields = get_object_vars( $entry );
			self::exact_keys( $fields, array( 'item_id', 'version_id' ) );
			if ( ! is_int( $entry->item_id ) || $entry->item_id < 1 || ( null !== $entry->version_id && ( ! is_int( $entry->version_id ) || $entry->version_id < 1 ) ) ) {
				throw new RuntimeException();
			}
			$aliases[ $key ] = array(
				'item_id'    => $entry->item_id,
				'version_id' => $entry->version_id,
			);
		}
		return $aliases;
	}

	/**
	 * Read one bounded private option while distinguishing absence from failure.
	 *
	 * @return array{raw:string}|null Exact validated option preimage.
	 * @throws RuntimeException When the query or option value is malformed.
	 * @param string $options Physical WordPress options table.
	 * @param bool   $lock Whether rows are locked for update.
	 */
	private static function read_alias_state( string $options, bool $lock ): ?array {
		global $wpdb;
		$args = array( self::MAX_ALIAS_BYTES + 1, $options, self::ALIASES_OPTION );
		$sql  = $lock
			? self::prepare( 'SELECT option_name, SUBSTRING(CAST(option_value AS BINARY),1,%d) AS option_value, OCTET_LENGTH(option_value) AS text_bytes, autoload FROM %i WHERE BINARY option_name=BINARY %s LIMIT 2 FOR UPDATE', ...$args )
			: self::prepare( 'SELECT option_name, SUBSTRING(CAST(option_value AS BINARY),1,%d) AS option_value, OCTET_LENGTH(option_value) AS text_bytes, autoload FROM %i WHERE BINARY option_name=BINARY %s LIMIT 2', ...$args );
		$rows = self::rows( $sql );
		if ( array() === $rows ) {
			return null;
		}
		if ( 1 !== count( $rows ) || array( 'option_name', 'option_value', 'text_bytes', 'autoload' ) !== array_keys( $rows[0] ) || self::ALIASES_OPTION !== $rows[0]['option_name'] || 'no' !== $rows[0]['autoload'] || ! is_string( $rows[0]['option_value'] ) || self::integer( $rows[0]['text_bytes'] ) > self::MAX_ALIAS_BYTES || strlen( $rows[0]['option_value'] ) !== self::integer( $rows[0]['text_bytes'] ) ) {
			throw new RuntimeException();
		}
		$raw = $rows[0]['option_value'];
		self::decode_aliases( $raw );
		return array( 'raw' => $raw );
	}

	/**
	 * Read one private receipt with a strict byte limit and optional row lock.
	 *
	 * @param string $options Physical WordPress options table.
	 * @param string $key Exact private option key.
	 * @param bool   $lock Whether rows are locked for update.
	 * @throws RuntimeException When the query or receipt cannot be proved.
	 */
	private static function read_receipt( string $options, string $key, bool $lock ): ?string {
		global $wpdb;
		$args = array( self::MAX_RECEIPT_BYTES + 1, $options, $key );
		$sql  = $lock
			? self::prepare( 'SELECT option_name, SUBSTRING(CAST(option_value AS BINARY),1,%d) AS option_value, OCTET_LENGTH(option_value) AS text_bytes, autoload FROM %i WHERE BINARY option_name=BINARY %s LIMIT 2 FOR UPDATE', ...$args )
			: self::prepare( 'SELECT option_name, SUBSTRING(CAST(option_value AS BINARY),1,%d) AS option_value, OCTET_LENGTH(option_value) AS text_bytes, autoload FROM %i WHERE BINARY option_name=BINARY %s LIMIT 2', ...$args );
		$rows = self::rows( $sql );
		if ( array() === $rows ) {
			return null;
		}
		if ( 1 !== count( $rows ) || array( 'option_name', 'option_value', 'text_bytes', 'autoload' ) !== array_keys( $rows[0] ) || $key !== $rows[0]['option_name'] || 'no' !== $rows[0]['autoload'] || ! is_string( $rows[0]['option_value'] ) || self::integer( $rows[0]['text_bytes'] ) > self::MAX_RECEIPT_BYTES || strlen( $rows[0]['option_value'] ) !== self::integer( $rows[0]['text_bytes'] ) ) {
			throw new RuntimeException();
		}
		return $rows[0]['option_value'];
	}

	/**
	 * Validate an immutable apply receipt and its alias postimage.
	 *
	 * @param string       $raw Stored canonical receipt bytes.
	 * @param array<mixed> $manifest Reviewed preimage manifest.
	 * @param int          $actor Explicit principal.
	 * @param string       $digest Manifest digest.
	 * @return array<string,mixed> Validated receipt fields.
	 * @throws RuntimeException When the receipt does not exactly match.
	 */
	private static function decode_apply_receipt( string $raw, array $manifest, int $actor, string $digest ): array {
		$receipt = self::decode_receipt_json( $raw );
		self::exact_keys( $receipt, array( 'schema_version', 'family', 'operation', 'manifest_digest', 'actor_id', 'installation_binding', 'preimage', 'aliases_before', 'aliases_after', 'result' ) );
		if ( 1 !== $receipt['schema_version'] || self::FAMILY !== $receipt['family'] || 'apply' !== $receipt['operation'] || $digest !== $receipt['manifest_digest'] || $actor !== $receipt['actor_id'] || $manifest['installation_binding'] !== $receipt['installation_binding'] || self::canonical_json( $manifest ) !== self::canonical_json( $receipt['preimage'] ) || $manifest['aliases_before'] !== $receipt['aliases_before'] || ( null !== $receipt['aliases_after'] && ! is_string( $receipt['aliases_after'] ) ) ) {
			throw new RuntimeException();
		}
		self::decode_aliases( (string) $receipt['aliases_after'] );
		$expected = self::result( $manifest, $digest, 'apply', false );
		if ( self::canonical_json( $expected ) !== self::canonical_json( $receipt['result'] ) ) {
			throw new RuntimeException();
		}
		if ( self::aliases_after( $manifest ) !== $receipt['aliases_after'] ) {
			throw new RuntimeException();
		}
		return $receipt;
	}

	/**
	 * Validate an immutable inverse receipt.
	 *
	 * @param string       $raw Stored canonical receipt bytes.
	 * @param array<mixed> $manifest Reviewed preimage manifest.
	 * @param int          $actor Explicit principal.
	 * @param string       $digest Manifest digest.
	 * @param string|null  $applied_aliases Exact applied alias value.
	 * @return array<string,mixed> Validated receipt fields.
	 * @throws RuntimeException When the inverse receipt does not exactly match.
	 */
	private static function decode_restore_receipt( string $raw, array $manifest, int $actor, string $digest, ?string $applied_aliases ): array {
		$receipt = self::decode_receipt_json( $raw );
		self::exact_keys( $receipt, array( 'schema_version', 'family', 'operation', 'manifest_digest', 'actor_id', 'installation_binding', 'preimage', 'aliases_before', 'aliases_after', 'result' ) );
		if ( 1 !== $receipt['schema_version'] || self::FAMILY !== $receipt['family'] || 'restore' !== $receipt['operation'] || $digest !== $receipt['manifest_digest'] || $actor !== $receipt['actor_id'] || $manifest['installation_binding'] !== $receipt['installation_binding'] || self::canonical_json( $manifest ) !== self::canonical_json( $receipt['preimage'] ) || $applied_aliases !== $receipt['aliases_before'] || $manifest['aliases_before'] !== $receipt['aliases_after'] ) {
			throw new RuntimeException();
		}
		$expected = self::result( $manifest, $digest, 'restore', false );
		if ( self::canonical_json( $expected ) !== self::canonical_json( $receipt['result'] ) ) {
			throw new RuntimeException();
		}
		return $receipt;
	}

	/**
	 * Decode only canonical JSON receipts and reject duplicate object keys.
	 *
	 * @param string $raw Canonical JSON bytes.
	 * @return array<string,mixed> Receipt object fields.
	 * @throws RuntimeException When JSON is invalid or noncanonical.
	 */
	private static function decode_receipt_json( string $raw ): array {
		self::assert_no_duplicate_json_keys( $raw );
		$value = json_decode( $raw, true, 128, JSON_THROW_ON_ERROR );
		if ( ! is_array( $value ) || array_is_list( $value ) || self::canonical_json( $value ) !== $raw ) {
			throw new RuntimeException();
		}
		return $value;
	}

	/**
	 * Build the insert-once applied-state receipt.
	 *
	 * @param array<mixed>        $manifest Reviewed preimage manifest.
	 * @param string              $digest Manifest digest.
	 * @param int                 $actor Explicit principal.
	 * @param string|null         $aliases_after Exact postimage alias JSON.
	 * @param array<string,mixed> $result Finite apply result.
	 * @return string Canonical receipt JSON.
	 * @throws RuntimeException When bounded JSON encoding fails.
	 */
	private static function apply_receipt( array $manifest, string $digest, int $actor, ?string $aliases_after, array $result ): string {
		return self::canonical_json(
			array(
				'schema_version'       => 1,
				'family'               => self::FAMILY,
				'operation'            => 'apply',
				'manifest_digest'      => $digest,
				'actor_id'             => $actor,
				'installation_binding' => $manifest['installation_binding'],
				'preimage'             => $manifest,
				'aliases_before'       => $manifest['aliases_before'],
				'aliases_after'        => $aliases_after,
				'result'               => $result,
			)
		);
	}

	/**
	 * Build the immutable inverse receipt.
	 *
	 * @param array<mixed>        $manifest Reviewed preimage manifest.
	 * @param string              $digest Manifest digest.
	 * @param int                 $actor Explicit principal.
	 * @param string|null         $aliases_before Exact applied alias JSON.
	 * @param string|null         $aliases_after Exact original alias JSON.
	 * @param array<string,mixed> $result Finite restore result.
	 * @return string Canonical receipt JSON.
	 * @throws RuntimeException When bounded JSON encoding fails.
	 */
	private static function restore_receipt( array $manifest, string $digest, int $actor, ?string $aliases_before, ?string $aliases_after, array $result ): string {
		return self::canonical_json(
			array(
				'schema_version'       => 1,
				'family'               => self::FAMILY,
				'operation'            => 'restore',
				'manifest_digest'      => $digest,
				'actor_id'             => $actor,
				'installation_binding' => $manifest['installation_binding'],
				'preimage'             => $manifest,
				'aliases_before'       => $aliases_before,
				'aliases_after'        => $aliases_after,
				'result'               => $result,
			)
		);
	}

	/**
	 * Insert and exactly read back one private no-autoload receipt.
	 *
	 * @param string $options Physical WordPress options table.
	 * @param string $key Exact private option key.
	 * @param string $bytes Exact serialized private value.
	 * @throws RuntimeException The immutable receipt insert cannot be verified.
	 */
	private static function insert_receipt( string $options, string $key, string $bytes ): void {
		global $wpdb;
		if ( strlen( $bytes ) > self::MAX_RECEIPT_BYTES ) {
			throw new RuntimeException();
		}
		self::write( $wpdb->prepare( "INSERT INTO %i (option_name,option_value,autoload) VALUES (%s,%s,'no')", $options, $key, $bytes ), array( 1 ) );
	}

	/**
	 * Atomically replace the alias option from its exact locked preimage.
	 *
	 * @param string  $options Physical WordPress options table.
	 * @param ?string $before Exact option preimage.
	 * @param ?string $after Exact option postimage.
	 * @throws RuntimeException The exact alias option transition cannot be verified.
	 */
	private static function write_alias_state( string $options, ?string $before, ?string $after ): void {
		global $wpdb;
		$current = self::read_alias_state( $options, true );
		$actual  = null === $current ? null : $current['raw'];
		if ( $actual !== $before ) {
			throw new RuntimeException();
		}
		if ( $before === $after ) {
			return;
		}
		if ( null === $after ) {
			if ( null !== $before ) {
				self::write( $wpdb->prepare( "DELETE FROM %i WHERE option_name=%s AND BINARY option_value=BINARY %s AND autoload='no'", $options, self::ALIASES_OPTION, $before ), array( 1 ) );
			}
			if ( null !== self::read_alias_state( $options, true ) ) {
				throw new RuntimeException();
			}
			return;
		}
		self::decode_aliases( $after );
		if ( null === $before ) {
			self::write( $wpdb->prepare( "INSERT INTO %i (option_name,option_value,autoload) VALUES (%s,%s,'no')", $options, self::ALIASES_OPTION, $after ), array( 1 ) );
		} else {
			self::write( $wpdb->prepare( "UPDATE %i SET option_value=%s,autoload='no' WHERE option_name=%s AND BINARY option_value=BINARY %s AND autoload='no'", $options, $after, self::ALIASES_OPTION, $before ), array( 1 ) );
		}
		$readback = self::read_alias_state( $options, true );
		if ( null === $readback || $after !== $readback['raw'] ) {
			throw new RuntimeException();
		}
	}

	/**
	 * Delete only the exact sorted reviewed family identities.
	 *
	 * @param string       $table Current translation table.
	 * @param array<mixed> $records Reviewed records.
	 * @throws RuntimeException When the exact delete is not acknowledged.
	 */
	private static function delete_legacy_rows( string $table, array $records ): void {
		global $wpdb;
		$ids     = array_map( static fn( array $record ): int => $record['legacy']['id'], $records );
		$holders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Placeholder count is derived only from the bounded, validated family ID list.
		$sql = $wpdb->prepare( 'DELETE FROM %i WHERE id IN (' . $holders . ')', array_merge( array( $table ), $ids ) );
		self::write( $sql, array( count( $ids ) ) );
	}

	/**
	 * Restore each exact nine-field row using its original primary key.
	 *
	 * @param string       $table Current translation table.
	 * @param array<mixed> $records Reviewed records.
	 * @throws RuntimeException When an insert is not acknowledged.
	 */
	private static function insert_legacy_rows( string $table, array $records ): void {
		global $wpdb;
		foreach ( $records as $record ) {
			$row = $record['legacy'];
			self::write(
				self::prepare_legacy_insert( $table, $row ),
				array( 1 )
			);
		}
	}

	/**
	 * Read the exact physical tables selected by this family.
	 *
	 * @return TableMap Exact physical family tables.
	 * @throws RuntimeException When WordPress table state is unavailable.
	 */
	private static function tables(): array {
		global $wpdb;
		if ( ! isset( $wpdb ) || ! is_object( $wpdb ) || ! is_string( $wpdb->prefix ?? null ) || '' === $wpdb->prefix || ! is_string( $wpdb->options ?? null ) || '' === $wpdb->options || ! class_exists( 'Free_Library_Database' ) ) {
			throw new RuntimeException();
		}
		$db           = Free_Library_Database::instance();
		$items        = $db->get_table_name( 'items' );
		$versions     = $db->get_table_name( 'item_versions' );
		$translations = $wpdb->prefix . 'free_library_item_translations';
		$old          = $wpdb->prefix . 'free_library_translations';
		foreach ( array( $items, $versions, $translations, $old, $wpdb->options ) as $table ) {
			if ( '' === $table ) {
				throw new RuntimeException();
			}
		}
		return array(
			'items'            => $items,
			'versions'         => $versions,
			'translations'     => $translations,
			'old_translations' => $old,
			'options'          => $wpdb->options,
		);
	}

	/**
	 * Require the exact nine-column legacy table schema by binary name/order.
	 *
	 * @param string $table Exact physical table name.
	 * @throws RuntimeException The current translation table schema is unsupported.
	 */
	private static function assert_current_schema( string $table ): void {
		$tables = self::rows( self::prepare( 'SELECT TABLE_NAME AS table_name,TABLE_TYPE AS table_type FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND CAST(TABLE_NAME AS BINARY)=CAST(%s AS BINARY) LIMIT 2', $table ) );
		if ( 1 !== count( $tables ) || array( 'table_name', 'table_type' ) !== array_keys( $tables[0] ) || $table !== $tables[0]['table_name'] || 'BASE TABLE' !== $tables[0]['table_type'] ) {
			throw new RuntimeException();
		}
		$columns = self::rows( self::prepare( 'SELECT COLUMN_NAME AS column_name,ORDINAL_POSITION AS ordinal_position FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND CAST(TABLE_NAME AS BINARY)=CAST(%s AS BINARY) ORDER BY ORDINAL_POSITION ASC LIMIT 10', $table ) );
		if ( count( $columns ) !== count( self::LEGACY_FIELDS ) ) {
			throw new RuntimeException();
		}
		foreach ( self::LEGACY_FIELDS as $index => $field ) {
			if ( array( 'column_name', 'ordinal_position' ) !== array_keys( $columns[ $index ] ) || $field !== $columns[ $index ]['column_name'] || self::integer( $columns[ $index ]['ordinal_position'], 1 ) !== $index + 1 ) {
				throw new RuntimeException();
			}
		}
	}

	/**
	 * Oldest table presence is exact; query failure is never absence.
	 *
	 * @param string $table Exact physical table name.
	 * @throws RuntimeException The optional historical table is present or cannot be proved empty.
	 */
	private static function assert_old_table_empty( string $table ): void {
		$found = self::rows( self::prepare( 'SELECT TABLE_NAME AS table_name,TABLE_TYPE AS table_type FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND CAST(TABLE_NAME AS BINARY)=CAST(%s AS BINARY) LIMIT 2', $table ) );
		if ( array() === $found ) {
			return;
		}
		if ( 1 !== count( $found ) || array( 'table_name', 'table_type' ) !== array_keys( $found[0] ) || $table !== $found[0]['table_name'] || 'BASE TABLE' !== $found[0]['table_type'] ) {
			throw new RuntimeException();
		}
		$rows = self::rows( self::prepare( 'SELECT 1 AS present FROM %i LIMIT 1', $table ) );
		if ( array() !== $rows ) {
			throw new RuntimeException();
		}
	}

	/**
	 * Require InnoDB for every table a mutation can touch.
	 *
	 * @param array<mixed> $tables Physical family tables.
	 * @throws RuntimeException When any mutation table is not InnoDB.
	 */
	private static function assert_transactional_engines( array $tables ): void {
		foreach ( array( $tables['items'], $tables['versions'], $tables['translations'], $tables['options'] ) as $table ) {
			$rows = self::rows( self::prepare( 'SELECT TABLE_NAME AS table_name,ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND CAST(TABLE_NAME AS BINARY)=CAST(%s AS BINARY) LIMIT 2', $table ) );
			if ( 1 !== count( $rows ) || array( 'table_name', 'engine' ) !== array_keys( $rows[0] ) || $table !== $rows[0]['table_name'] || 'InnoDB' !== $rows[0]['engine'] ) {
				throw new RuntimeException();
			}
		}
	}

	/**
	 * Read the full current legacy table in primary-key order.
	 *
	 * @param string $table Current translation table.
	 * @param bool   $lock Whether to lock rows for update.
	 * @param int    $payload_bytes Bytes already admitted to the bounded manifest.
	 * @return list<array<string,mixed>> Normalized rows in primary-key order.
	 * @throws RuntimeException When query or row validation fails.
	 */
	private static function read_legacy_rows( string $table, bool $lock, int &$payload_bytes ): array {
		$text_fields = array( 'language', 'type', 'source_type', 'source_value', 'notes', 'original_filename' );
		$text_bytes  = implode( '+', array_map( static fn( string $field ): string => 'COALESCE(OCTET_LENGTH(`' . $field . '`),0)', $text_fields ) );
		$projected   = array_map(
			static fn( string $field ): string => 'CASE WHEN (' . $text_bytes . ') <= ' . self::MAX_ROW_TEXT_BYTES . ' THEN `' . $field . '` ELSE NULL END AS `' . $field . '`',
			$text_fields
		);
		$select      = 'SELECT id,item_id,' . implode( ',', $projected ) . ',is_encrypted,CASE WHEN (' . $text_bytes . ') <= ' . self::MAX_ROW_TEXT_BYTES . ' THEN 0 ELSE 1 END AS __fl_oversize FROM %i ORDER BY id ASC LIMIT 101' . ( $lock ? ' FOR UPDATE' : '' );
		$rows        = self::rows( self::prepare( $select, $table ) );
		if ( count( $rows ) > self::MAX_RECORDS ) {
			throw new RuntimeException();
		}
		$normalized_rows = array();
		foreach ( $rows as $row ) {
			if ( ! array_key_exists( '__fl_oversize', $row ) || 0 !== self::integer( $row['__fl_oversize'] ) ) {
				throw new RuntimeException();
			}
			unset( $row['__fl_oversize'] );
			$normalized = self::normalize_legacy( $row );
			$bytes      = strlen( self::canonical_json( $normalized ) );
			if ( $bytes > self::MAX_MANIFEST_BYTES - $payload_bytes ) {
				throw new RuntimeException();
			}
			$payload_bytes    += $bytes;
			$normalized_rows[] = $normalized;
		}
		return $normalized_rows;
	}

	/**
	 * Read one exact item snapshot, returning null only for a proven absence.
	 *
	 * @param string $table Canonical item table.
	 * @param int    $item_id Exact item ID.
	 * @param bool   $lock Whether to lock the row.
	 * @param int    $actor Explicit principal.
	 * @param int    $payload_bytes Bytes already admitted to the bounded manifest.
	 * @return ItemSnapshot|null Normalized snapshot or proven absence.
	 * @throws RuntimeException When query, row or authority proof fails.
	 */
	private static function read_item( string $table, int $item_id, bool $lock, int $actor, int &$payload_bytes ): ?array {
		$text_fields = array( 'status', 'visibility', 'extra_data', 'date_modified' );
		$text_bytes  = implode( '+', array_map( static fn( string $field ): string => 'COALESCE(OCTET_LENGTH(`' . $field . '`),0)', $text_fields ) );
		$projected   = array_map(
			static fn( string $field ): string => 'CASE WHEN (' . $text_bytes . ') <= ' . self::MAX_ROW_TEXT_BYTES . ' THEN `' . $field . '` ELSE NULL END AS `' . $field . '`',
			$text_fields
		);
		$columns     = array_merge(
			array( 'id', 'parent_id', 'author_id', 'content_revision' ),
			array_slice( $projected, 0, 2 ),
			array( 'lms_mode' ),
			array_slice( $projected, 2 ),
			array( 'CASE WHEN (' . $text_bytes . ') <= ' . self::MAX_ROW_TEXT_BYTES . ' THEN 0 ELSE 1 END AS __fl_oversize' )
		);
		$select      = 'SELECT ' . implode( ',', $columns ) . ' FROM %i WHERE id=%d LIMIT 2' . ( $lock ? ' FOR UPDATE' : '' );
		$rows        = self::rows( self::prepare( $select, $table, $item_id ) );
		if ( array() === $rows ) {
			return null;
		}
		if ( 1 !== count( $rows ) || ! array_key_exists( '__fl_oversize', $rows[0] ) || 0 !== self::integer( $rows[0]['__fl_oversize'] ) ) {
			throw new RuntimeException();
		}
		unset( $rows[0]['__fl_oversize'] );
		$item = self::normalize_item( $rows[0] );
		if ( $item['id'] !== $item_id ) {
			throw new RuntimeException();
		}
		$bytes = strlen( self::canonical_json( $item ) );
		if ( $bytes > self::MAX_MANIFEST_BYTES - $payload_bytes ) {
			throw new RuntimeException();
		}
		$payload_bytes += $bytes;
		self::assert_item_authority( $item, $actor );
		return $item;
	}

	/**
	 * Read the full sorted canonical version census for one legacy item ID.
	 *
	 * @param string $table Canonical versions table.
	 * @param int    $item_id Exact owner item ID.
	 * @param bool   $lock Whether to lock matching versions.
	 * @param int    $payload_bytes Bytes already admitted to the bounded manifest.
	 * @return list<VersionSnapshot> Complete normalized census.
	 * @throws RuntimeException When the census cannot be proved.
	 */
	private static function read_versions( string $table, int $item_id, bool $lock, int &$payload_bytes ): array {
		$text_fields = array( 'file_type', 'source_type', 'source_value', 'original_filename', 'language_code', 'variant_label', 'version_role', 'timeline_group', 'source_metadata', 'readiness_status', 'source_hash', 'date_created' );
		$text_bytes  = implode( '+', array_map( static fn( string $field ): string => 'COALESCE(OCTET_LENGTH(`' . $field . '`),0)', $text_fields ) );
		$projected   = array_map(
			static fn( string $field ): string => 'CASE WHEN (' . $text_bytes . ') <= ' . self::MAX_ROW_TEXT_BYTES . ' THEN `' . $field . '` ELSE NULL END AS `' . $field . '`',
			$text_fields
		);
		$columns     = array();
		foreach ( self::VERSION_FIELDS as $field ) {
			$columns[] = in_array( $field, $text_fields, true ) ? $projected[ array_search( $field, $text_fields, true ) ] : '`' . $field . '`';
		}
		$columns[] = 'CASE WHEN (' . $text_bytes . ') <= ' . self::MAX_ROW_TEXT_BYTES . ' THEN 0 ELSE 1 END AS __fl_oversize';
		$rows      = self::rows( self::prepare( 'SELECT ' . implode( ',', $columns ) . ' FROM %i WHERE item_id=%d ORDER BY id ASC LIMIT 101' . ( $lock ? ' FOR UPDATE' : '' ), $table, $item_id ) );
		if ( count( $rows ) > 100 ) {
			throw new RuntimeException();
		}
		$versions = array();
		$last     = 0;
		foreach ( $rows as $row ) {
			if ( ! array_key_exists( '__fl_oversize', $row ) || 0 !== self::integer( $row['__fl_oversize'] ) ) {
				throw new RuntimeException();
			}
			unset( $row['__fl_oversize'] );
			$version = self::normalize_version( $row );
			if ( $version['id'] <= $last || $version['item_id'] !== $item_id ) {
				throw new RuntimeException();
			}
			$bytes = strlen( self::canonical_json( $version ) );
			if ( $bytes > self::MAX_MANIFEST_BYTES - $payload_bytes ) {
				throw new RuntimeException();
			}
			$payload_bytes += $bytes;
			$last           = $version['id'];
			$versions[]     = $version;
		}
		return $versions;
	}

	/**
	 * Require both explicit item operation decisions for each existing item.
	 *
	 * @param array<mixed> $item Exact item snapshot.
	 * @param int          $actor Explicit principal.
	 * @throws RuntimeException When either policy denies or is unavailable.
	 */
	private static function assert_item_authority( array $item, int $actor ): void {
		if ( ! class_exists( 'Free_Library_LMS_Projection_Classifier' ) ) {
			throw new RuntimeException();
		}
		$projection = self::classify_item( $item );
		if ( ! is_array( $projection ) ) {
			throw new RuntimeException();
		}
		self::exact_keys( $projection, array( 'kind', 'course_id', 'sync_mode', 'entity_type', 'reason' ) );
		if ( ! is_string( $projection['kind'] ) || ! is_int( $projection['course_id'] ) || $projection['course_id'] < 0 || ! is_string( $projection['sync_mode'] ) || ! is_string( $projection['entity_type'] ) || ! is_string( $projection['reason'] ) ) {
			throw new RuntimeException();
		}
		if ( 'ambiguous' === $projection['kind'] ) {
			throw new RuntimeException();
		}
		if ( 'owned' === $projection['kind'] ) {
			$course_id = $projection['course_id'];
			if ( $course_id < 1 || ! class_exists( 'Free_Library_LMS_Adapter' ) ) {
				throw new RuntimeException();
			}
			$decision = self::authorize_owned_projection( $course_id, $actor );
			if ( ! is_array( $decision ) ) {
				throw new RuntimeException();
			}
			self::exact_keys( $decision, array( 'decision', 'reason', 'course_id', 'published_revision_id', 'source' ) );
			if ( 'allow' !== ( $decision['decision'] ?? null ) || 'gateway' !== ( $decision['source'] ?? null ) || ! is_string( $decision['reason'] ?? null ) || '' === $decision['reason'] || ! is_int( $decision['course_id'] ?? null ) || $course_id !== $decision['course_id'] || ! is_int( $decision['published_revision_id'] ?? null ) || $decision['published_revision_id'] < 1 ) {
				throw new RuntimeException();
			}
			return;
		}
		if ( ! in_array( $projection['kind'], array( 'standalone', 'linked' ), true ) ) {
			throw new RuntimeException();
		}
		if ( ! function_exists( 'free_library_assert_item_library_writable' ) || ! function_exists( 'free_library_user_can_edit_item' ) ) {
			throw new RuntimeException();
		}
		$writable = free_library_assert_item_library_writable( (object) $item );
		$editable = free_library_user_can_edit_item( (object) $item, array(), $actor );
		if ( true !== $writable || true !== $editable ) {
			throw new RuntimeException();
		}
	}

	/**
	 * Preserve the classifier response for strict runtime shape validation.
	 *
	 * @param array<mixed> $item Exact item projection.
	 * @return mixed Original classifier response.
	 */
	private static function classify_item( array $item ): mixed {
		return Free_Library_LMS_Projection_Classifier::classify( (object) $item );
	}

	/**
	 * Preserve the gateway result for strict runtime shape and value validation.
	 *
	 * @param int $course_id Explicit course identity.
	 * @param int $actor Explicit WordPress principal.
	 * @return mixed Original normalized adapter result.
	 */
	private static function authorize_owned_projection( int $course_id, int $actor ): mixed {
		return Free_Library_LMS_Adapter::authorize_projection( $course_id, 'content', $actor );
	}

	/**
	 * Validate the explicit existing WordPress administrator principal.
	 *
	 * @param int $actor Explicit WordPress principal.
	 * @throws RuntimeException The explicit actor is unavailable or lacks required authority.
	 */
	private static function actor( int $actor ): void {
		if ( $actor < 1 || ! function_exists( 'get_userdata' ) || ! function_exists( 'user_can' ) ) {
			throw new RuntimeException();
		}
		$user = get_userdata( $actor );
		if ( ! $user instanceof WP_User || self::integer( $user->ID, 1 ) !== $actor || true !== user_can( $actor, 'manage_options' ) ) {
			throw new RuntimeException();
		}
	}

	/**
	 * Prepare exact legacy restoration values while retaining SQL NULLs.
	 *
	 * @param string       $table Current translation table.
	 * @param array<mixed> $row Exact reviewed row.
	 * @return string Prepared insert SQL.
	 * @throws RuntimeException When SQL preparation fails.
	 */
	private static function prepare_legacy_insert( string $table, array $row ): string {
		global $wpdb;
		$columns = array( 'id', 'item_id', 'language', 'type', 'source_type', 'source_value', 'notes', 'is_encrypted', 'original_filename' );
		$formats = array( '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%s' );
		$values  = array();
		$used    = array();
		foreach ( $columns as $index => $column ) {
			if ( null === $row[ $column ] ) {
				$values[] = 'NULL';
				continue;
			}
			$values[] = $formats[ $index ];
			$used[]   = $row[ $column ];
		}
		$sql = 'INSERT INTO %i (' . implode( ',', $columns ) . ') VALUES (' . implode( ',', $values ) . ')';
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Column names and per-field placeholders come from fixed schema constants; all non-NULL values remain prepared.
		$prepared = $wpdb->prepare( $sql, ...array_merge( array( $table ), $used ) );
		if ( ! is_string( $prepared ) || '' === $prepared ) {
			throw new RuntimeException();
		}
		return $prepared;
	}

	/**
	 * Resolve the immutable installation binding using existing key material only.
	 *
	 * @throws RuntimeException The installation binding cannot be derived safely.
	 */
	private static function installation_binding(): string {
		global $wpdb;
		$key     = self::read_only_key();
		$url     = function_exists( 'home_url' ) ? home_url( '/' ) : null;
		$blog_id = function_exists( 'get_current_blog_id' ) ? get_current_blog_id() : null;
		if ( ! is_string( $url ) || '' === $url || strlen( $url ) > 4096 || ! is_int( $blog_id ) || $blog_id < 1 || ! is_string( $wpdb->prefix ?? null ) || '' === $wpdb->prefix ) {
			throw new RuntimeException();
		}
		return hash_hmac(
			'sha256',
			self::canonical_json(
				array(
					'home_url'     => $url,
					'blog_id'      => $blog_id,
					'table_prefix' => $wpdb->prefix,
				)
			),
			$key
		);
	}

	/**
	 * Read AUTH_KEY/AUTH_SALT or their already-persisted site options.
	 *
	 * @throws RuntimeException No existing authentication key material is available.
	 */
	private static function read_only_key(): string {
		$placeholder = __( 'put your unique phrase here', 'default' );
		$material    = array();
		foreach ( array(
			'key'  => 'AUTH_KEY',
			'salt' => 'AUTH_SALT',
		) as $name => $constant ) {
			$value = defined( $constant ) ? constant( $constant ) : null;
			if ( ! is_string( $value ) || '' === $value || 'put your unique phrase here' === $value || $placeholder === $value ) {
				if ( ! function_exists( 'get_site_option' ) ) {
					throw new RuntimeException();
				}
				$value = get_site_option( 'auth_' . $name, null );
			}
			if ( ! is_string( $value ) || '' === $value || 'put your unique phrase here' === $value || $placeholder === $value ) {
				throw new RuntimeException();
			}
			$material[ $name ] = $value;
		}
		return hash( 'sha256', self::canonical_json( $material ) );
	}

	/**
	 * Prove local file identity and bytes through a bounded held stream.
	 *
	 * @param mixed $reference Canonical local-file reference.
	 * @param bool  $subtitle Whether the payload must begin with WEBVTT.
	 * @return FileProof Exact bounded byte count and digest.
	 * @throws RuntimeException When path identity, bytes or format cannot be proved.
	 */
	private static function prove_local_file( mixed $reference, bool $subtitle ): array {
		if ( ! is_string( $reference ) || '' === $reference ) {
			throw new RuntimeException();
		}
		if ( str_starts_with( $reference, 'bucket://' ) ) {
			return self::prove_bucket_file( $reference, $subtitle );
		}
		$storage = new Free_Library_Local_Storage( false );
		/**
		 * Retain admission of the untyped storage result before retirement proof.
		 *
		 * @var mixed $path Raw storage result.
		 */
		$path = $storage->get_path( $reference );
		if ( ! is_string( $path ) || '' === $path || ! is_readable( $path ) ) {
			throw new RuntimeException();
		}
		$real = realpath( $path );
		if ( ! is_string( $real ) || $real !== $path ) {
			throw new RuntimeException();
		}
		clearstatcache( true, $path );
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- The exact path identity check must treat stat failures as a closed refusal.
		$before = @lstat( $path );
		if ( ! self::valid_file_stat( $before ) || $before['size'] > self::MAX_FILE_BYTES ) {
			throw new RuntimeException();
		}
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- A held native stream is required to prove inode identity across the bounded read.
		$handle = @fopen( $path, 'rb' );
		if ( ! is_resource( $handle ) ) {
			throw new RuntimeException();
		}
		try {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A failed held-descriptor stat must refuse the proof.
			$opened = @fstat( $handle );
			if ( ! self::same_file_stat( $before, $opened ) ) {
				throw new RuntimeException();
			}
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A failed bounded held-stream read must refuse the proof.
			$bytes = @stream_get_contents( $handle, self::MAX_FILE_BYTES + 1 );
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A failed held-descriptor stat must refuse the proof.
			$after = @fstat( $handle );
			clearstatcache( true, $path );
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- The exact path identity check must treat stat failures as a closed refusal.
			$path_after = @lstat( $path );
			if ( ! is_string( $bytes ) || strlen( $bytes ) !== $before['size'] || ! self::same_file_stat( $before, $after ) || ! self::same_file_stat( $before, $path_after ) || realpath( $path ) !== $path ) {
				throw new RuntimeException();
			}
			return self::proof( $bytes, $subtitle );
		} finally {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- A native held stream must be closed after inode-bound verification.
			@fclose( $handle );
		}
	}

	/**
	 * The same proof for a file in the bucket, whose reading is bound to one version of it.
	 *
	 * @param string $reference Reference.
	 * @param bool   $subtitle  Whether the payload must begin with WEBVTT.
	 * @return FileProof Exact bounded byte count and digest.
	 * @throws RuntimeException When the file cannot be read whole or is too large.
	 */
	private static function prove_bucket_file( string $reference, bool $subtitle ): array {
		$bytes = ( new Free_Library_Bucket_Storage() )->read( $reference, 0, self::MAX_FILE_BYTES + 1 );
		if ( ! is_string( $bytes ) || strlen( $bytes ) > self::MAX_FILE_BYTES ) {
			throw new RuntimeException();
		}
		return self::proof( $bytes, $subtitle );
	}

	/**
	 * Size and digest of the bytes read.
	 *
	 * @param string $bytes    Whole file.
	 * @param bool   $subtitle Whether it must begin with WEBVTT.
	 * @return FileProof
	 * @throws RuntimeException When it does not.
	 */
	private static function proof( string $bytes, bool $subtitle ): array {
		if ( $subtitle ) {
			$payload = str_starts_with( $bytes, "\xEF\xBB\xBF" ) ? substr( $bytes, 3 ) : $bytes;
			if ( ! str_starts_with( $payload, 'WEBVTT' ) ) {
				throw new RuntimeException();
			}
		}
		return array(
			'sha256' => hash( 'sha256', $bytes ),
			'bytes'  => strlen( $bytes ),
		);
	}

	/**
	 * Validate the exact regular-file stat fields used during the held read.
	 *
	 * @param mixed $stat Native file stat result.
	 */
	private static function valid_file_stat( mixed $stat ): bool {
		return is_array( $stat ) && isset( $stat['dev'], $stat['ino'], $stat['size'], $stat['mode'] ) && is_int( $stat['dev'] ) && is_int( $stat['ino'] ) && is_int( $stat['size'] ) && is_int( $stat['mode'] ) && $stat['dev'] >= 0 && $stat['ino'] > 0 && $stat['size'] >= 0 && 0100000 === ( $stat['mode'] & 0170000 );
	}

	/**
	 * Compare held file device, inode, size and file kind.
	 *
	 * @param mixed $left First file stat result.
	 * @param mixed $right Second file stat result.
	 */
	private static function same_file_stat( mixed $left, mixed $right ): bool {
		return self::valid_file_stat( $left ) && self::valid_file_stat( $right ) && $left['dev'] === $right['dev'] && $left['ino'] === $right['ino'] && $left['size'] === $right['size'];
	}

	/**
	 * Parse every nonempty canonical metadata cell as one JSON object.
	 *
	 * @param mixed $raw Raw private JSON bytes.
	 * @throws RuntimeException The source metadata is malformed.
	 */
	private static function metadata_object( mixed $raw ): ?stdClass {
		if ( null === $raw || '' === $raw ) {
			return null;
		}
		if ( ! is_string( $raw ) || strlen( $raw ) > self::MAX_MANIFEST_BYTES ) {
			throw new RuntimeException();
		}
		self::assert_no_duplicate_json_keys( $raw );
		$value = json_decode( $raw, false, 128, JSON_THROW_ON_ERROR );
		if ( ! $value instanceof stdClass ) {
			throw new RuntimeException();
		}
		$has_type  = property_exists( $value, 'original_source_type' );
		$has_value = property_exists( $value, 'original_source_value' );
		if ( $has_type !== $has_value ) {
			throw new RuntimeException();
		}
		if ( $has_type && ( ! is_string( $value->original_source_type ) || '' === $value->original_source_type || ! is_string( $value->original_source_value ) || self::source_less( $value->original_source_value ) ) ) {
			throw new RuntimeException();
		}
		return $value;
	}

	/**
	 * Scan the bounded JSON bytes for repeated keys within any object.
	 *
	 * @param string $json Bounded JSON bytes.
	 * @throws RuntimeException The bounded JSON input contains malformed or duplicate object keys.
	 */
	private static function assert_no_duplicate_json_keys( string $json ): void {
		$length = strlen( $json );
		$stack  = array();
		for ( $i = 0; $i < $length; ++$i ) {
			$char = $json[ $i ];
			if ( '"' !== $char ) {
				if ( '{' === $char ) {
					$stack[] = array();
				}
				if ( '}' === $char && array() !== $stack ) {
					array_pop( $stack );
				}
				continue;
			}
			$start   = $i;
			$escaped = false;
			for ( $string_index = $i + 1; $string_index < $length; ++$string_index ) {
				$current = $json[ $string_index ];
				if ( $escaped ) {
					$escaped = false;
				} elseif ( '\\' === $current ) {
					$escaped = true;
				} elseif ( '"' === $current ) {
					break;
				}
			}
			if ( $string_index >= $length ) {
				throw new RuntimeException();
			}
			$token = substr( $json, $start, $string_index - $start + 1 );
			$next  = $string_index + 1;
			while ( $next < $length && ctype_space( $json[ $next ] ) ) {
				++$next;
			}
			if ( $next < $length && ':' === $json[ $next ] && array() !== $stack ) {
				$key = json_decode( $token, true, 2, JSON_THROW_ON_ERROR );
				$top = count( $stack ) - 1;
				if ( ! is_string( $key ) || isset( $stack[ $top ][ $key ] ) ) {
					throw new RuntimeException();
				}
				$stack[ $top ][ $key ] = true;
			}
			$i = $string_index;
		}
	}

	/**
	 * Require the actual language helper and its exact returned string.
	 *
	 * @param mixed $value Candidate value to validate.
	 * @throws RuntimeException The language helper is unavailable or returns an invalid value.
	 */
	private static function language( mixed $value ): string {
		if ( ! function_exists( 'free_library_normalize_language_code' ) ) {
			throw new RuntimeException();
		}
		$normalized = free_library_normalize_language_code( $value, 'und' );
		if ( '' === $normalized ) {
			throw new RuntimeException();
		}
		return $normalized;
	}

	/**
	 * Recognize only the explicitly source-less placeholders.
	 *
	 * @param ?string $value Candidate value to validate.
	 */
	private static function source_less( ?string $value ): bool {
		return null === $value || in_array( strtolower( trim( $value ) ), array( '', '0', 'null', 'undefined' ), true );
	}

	/**
	 * Canonical database integer parser with no PHP coercion.
	 *
	 * @param mixed $value Candidate value to validate.
	 * @param int   $minimum Minimum accepted integer.
	 * @throws RuntimeException The database integer is not canonical.
	 */
	private static function integer( mixed $value, int $minimum = 0 ): int {
		if ( is_int( $value ) && $value >= $minimum ) {
			return $value;
		}
		if ( ! is_string( $value ) || 1 !== preg_match( '/\A(?:0|[1-9][0-9]*)\z/D', $value ) || strlen( $value ) > strlen( (string) PHP_INT_MAX ) || ( strlen( $value ) === strlen( (string) PHP_INT_MAX ) && strcmp( $value, (string) PHP_INT_MAX ) > 0 ) || (int) $value < $minimum ) {
			throw new RuntimeException();
		}
		return (int) $value;
	}

	/**
	 * Canonical one-bit DB value.
	 *
	 * @param mixed $value Candidate value to validate.
	 * @throws RuntimeException The database bit field is not canonical.
	 */
	private static function bit( mixed $value ): int {
		$integer = self::integer( $value );
		if ( ! in_array( $integer, array( 0, 1 ), true ) ) {
			throw new RuntimeException();
		}
		return $integer;
	}

	/**
	 * Require a present nullable string without changing its bytes.
	 *
	 * @param array<string,mixed> $row Normalized row.
	 * @param string              $field Exact field name.
	 * @throws RuntimeException When the field is absent or malformed.
	 */
	private static function nullable_string( array $row, string $field ): void {
		if ( ! array_key_exists( $field, $row ) || ( null !== $row[ $field ] && ! is_string( $row[ $field ] ) ) ) {
			throw new RuntimeException();
		}
	}

	/**
	 * Exact keys, independent of insertion order.
	 *
	 * @param array<string,mixed> $value Object fields.
	 * @param array<mixed>        $expected Exact expected keys.
	 * @throws RuntimeException When keys differ.
	 */
	private static function exact_keys( array $value, array $expected ): void {
		$actual = array_keys( $value );
		sort( $actual, SORT_STRING );
		sort( $expected, SORT_STRING );
		if ( $actual !== $expected ) {
			throw new RuntimeException();
		}
	}

	/**
	 * Strictly recognize an installation or content SHA-256.
	 *
	 * @param mixed $value Candidate value to validate.
	 */
	private static function is_hash( mixed $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/\A[a-f0-9]{64}\z/D', $value );
	}

	/**
	 * Strictly recognize positive canonical decimal identifiers.
	 *
	 * @param string $value Candidate value to validate.
	 */
	private static function is_positive_decimal( string $value ): bool {
		if ( 1 !== preg_match( '/\A[1-9][0-9]*\z/D', $value ) || strlen( $value ) > strlen( (string) PHP_INT_MAX ) || ( strlen( $value ) === strlen( (string) PHP_INT_MAX ) && strcmp( $value, (string) PHP_INT_MAX ) > 0 ) ) {
			return false;
		}
		return (string) (int) $value === $value;
	}

	/**
	 * Strict MySQL UTC timestamp used by the private manifest.
	 *
	 * @param string $value Candidate value to validate.
	 * @throws RuntimeException The timestamp is not an exact UTC value.
	 */
	private static function valid_timestamp( string $value ): void {
		if ( 1 !== preg_match( '/\A[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}\z/D', $value ) ) {
			throw new RuntimeException();
		}
		$date = DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $value, new DateTimeZone( 'UTC' ) );
		if ( false === $date || $date->format( 'Y-m-d H:i:s' ) !== $value ) {
			throw new RuntimeException();
		}
	}

	/**
	 * Canonically encode the bounded schema value through wp_json_encode.
	 *
	 * @param mixed $value Candidate value to validate.
	 * @throws RuntimeException The value cannot be encoded as bounded canonical JSON.
	 */
	private static function canonical_json( mixed $value ): string {
		$normalized = self::canonicalize( $value );
		if ( ! function_exists( 'wp_json_encode' ) ) {
			throw new RuntimeException();
		}
		$encoded = wp_json_encode( $normalized, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR );
		if ( ! is_string( $encoded ) ) {
			throw new RuntimeException();
		}
		return $encoded;
	}

	/**
	 * Recursively sort object keys while preserving list order and scalar types.
	 *
	 * @param mixed $value Candidate value to validate.
	 * @param int   $depth Current canonicalization depth.
	 * @throws RuntimeException The value contains an unsupported or excessive structure.
	 */
	private static function canonicalize( mixed $value, int $depth = 0 ): mixed {
		if ( $depth > 128 ) {
			throw new RuntimeException();
		}
		if ( $value instanceof stdClass ) {
			$properties = get_object_vars( $value );
			ksort( $properties, SORT_STRING );
			$object = new stdClass();
			foreach ( $properties as $key => $entry ) {
				$object->{ (string) $key} = self::canonicalize( $entry, $depth + 1 );
			}
			return $object;
		}
		if ( is_array( $value ) ) {
			if ( ! array_is_list( $value ) ) {
				ksort( $value, SORT_STRING );
			}
			foreach ( $value as &$entry ) {
				$entry = self::canonicalize( $entry, $depth + 1 );
			}
			unset( $entry );
		}
		return $value;
	}

	/**
	 * Compare manifests structurally without the fresh generation timestamp.
	 *
	 * @param array<mixed> $manifest Full-family manifest.
	 * @return string Canonical JSON bytes.
	 * @throws RuntimeException When encoding fails.
	 */
	private static function structural_json( array $manifest ): string {
		unset( $manifest['created_at'] );
		return self::canonical_json( $manifest );
	}

	/**
	 * Count result values from the reviewed fixed action vocabulary.
	 *
	 * @param array<mixed> $manifest Full-family manifest.
	 * @param string       $digest Manifest digest.
	 * @param string       $operation apply, verify or restore.
	 * @param bool         $replay Whether this is a receipt replay.
	 * @return array<string,mixed> Finite result envelope.
	 */
	private static function result( array $manifest, string $digest, string $operation, bool $replay ): array {
		$canonical = 0;
		foreach ( $manifest['records'] as $record ) {
			if ( 'canonical' === $record['action'] ) {
				++$canonical;
			}
		}
		return array(
			'schema_version'    => 1,
			'family'            => self::FAMILY,
			'operation'         => $operation,
			'outcome'           => 'completed',
			'manifest_digest'   => $digest,
			'selected_count'    => count( $manifest['records'] ),
			'canonical_count'   => $canonical,
			'placeholder_count' => count( $manifest['records'] ) - $canonical,
			'replay'            => $replay,
		);
	}

	/**
	 * Finite error envelope; no row, provider, file or database data escapes.
	 *
	 * @param string $operation Finite operation name.
	 * @param string $stage Finite error stage.
	 * @param string $outcome Finite operation outcome.
	 */
	private static function failure( string $operation, string $stage, string $outcome ): WP_Error {
		return new WP_Error(
			'translation_retirement_' . $operation . '_failed',
			__( 'The translation conversion could not be verified.', 'free-library' ),
			array(
				'stage'   => $stage,
				'outcome' => $outcome,
			)
		);
	}

	/**
	 * Capture one native result envelope, including query errors before next read.
	 *
	 * @param string $sql Exact prepared SELECT statement.
	 * @return list<array<string,mixed>> Associative native result rows.
	 * @throws RuntimeException When query or row envelope is invalid.
	 */
	private static function rows( string $sql ): array {
		global $wpdb;
		$wpdb->last_error = '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.NoCaching -- Exact current rows, metadata and transaction readbacks are the retirement proof; callers pass prepared SQL only.
		$native = $wpdb->get_results( $sql, ARRAY_A );
		$state  = get_object_vars( $wpdb );
		$error  = $state['last_error'] ?? null;
		if ( ! is_array( $native ) || ! array_is_list( $native ) || ! is_string( $error ) || '' !== $error ) {
			throw new RuntimeException();
		}
		return $native;
	}

	/**
	 * Capture one exact native write acknowledgement and diagnostics.
	 *
	 * @param string       $sql Exact prepared write or transaction control statement.
	 * @param array<mixed> $accepted Exact accepted affected-row counts.
	 * @throws RuntimeException When diagnostics or count differ.
	 */
	private static function write( string $sql, array $accepted ): void {
		global $wpdb;
		$wpdb->last_error  = '';
		$wpdb->last_result = array();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.NotPrepared -- The SQL is fixed or created by the exact prepared family helpers.
		$count = $wpdb->query( $sql );
		$state = get_object_vars( $wpdb );
		$error = $state['last_error'] ?? null;
		if ( ! is_int( $count ) || ! in_array( $count, $accepted, true ) || ! is_string( $error ) || '' !== $error ) {
			throw new RuntimeException();
		}
	}

	/**
	 * Build a query through wpdb's identifier/value-aware preparer.
	 *
	 * @param string $query Prepared SQL template.
	 * @param mixed  ...$args Exact ordered placeholder values.
	 * @return string Prepared SQL.
	 * @throws RuntimeException When preparation fails.
	 */
	private static function prepare( string $query, mixed ...$args ): string {
		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- All callers pass fixed SQL templates with ordered placeholder arguments.
		$sql = $wpdb->prepare( $query, ...$args );
		if ( ! is_string( $sql ) ) {
			throw new RuntimeException();
		}
		return $sql;
	}

	/**
	 * Enable native error suppression while preserving the exact prior state.
	 *
	 * @param mixed $previous Previous database diagnostic suppression state.
	 * @throws RuntimeException The database error suppression state cannot be managed.
	 */
	private static function suppress_errors( mixed &$previous ): void {
		global $wpdb;
		if ( ! isset( $wpdb ) || ! is_object( $wpdb ) || ! method_exists( $wpdb, 'suppress_errors' ) ) {
			throw new RuntimeException();
		}
		$previous = $wpdb->suppress_errors( true );
		if ( ! is_bool( $previous ) ) {
			throw new RuntimeException();
		}
	}

	/**
	 * Restore precisely the prior wpdb diagnostic-suppression setting.
	 *
	 * @param mixed $previous Previous database diagnostic suppression state.
	 */
	private static function restore_error_suppression( mixed $previous ): void {
		global $wpdb;
		if ( null !== $previous && isset( $wpdb ) && is_object( $wpdb ) ) {
			$wpdb->suppress_errors( $previous );
		}
	}

	/**
	 * Family lock is scoped to the already-proven installation binding.
	 *
	 * @param string $binding Installation binding.
	 * @throws RuntimeException The family lock could not be acquired.
	 */
	private static function acquire_family_lock( string $binding ): void {
		$name = self::family_lock_name( $binding );
		$rows = self::rows( self::prepare( 'SELECT GET_LOCK(%s,0) AS acquired', $name ) );
		if ( 1 !== count( $rows ) || array( 'acquired' ) !== array_keys( $rows[0] ) || ! in_array( $rows[0]['acquired'], array( 1, '1' ), true ) ) {
			throw new RuntimeException();
		}
	}

	/**
	 * Release the family lock in the same connection's finally path.
	 *
	 * @param string $binding Installation binding.
	 * @throws RuntimeException The family lock could not be released.
	 */
	private static function release_family_lock( string $binding ): void {
		$name = self::family_lock_name( $binding );
		$rows = self::rows( self::prepare( 'SELECT RELEASE_LOCK(%s) AS released', $name ) );
		if ( 1 !== count( $rows ) || array( 'released' ) !== array_keys( $rows[0] ) || ! in_array( $rows[0]['released'], array( 1, '1' ), true ) ) {
			throw new RuntimeException();
		}
	}

	/**
	 * A MySQL advisory lock name remains within its 64-byte limit.
	 *
	 * @param string $binding Installation binding.
	 */
	private static function family_lock_name( string $binding ): string {
		return 'fltr1_' . substr( hash( 'sha256', $binding ), 0, 58 );
	}

	/**
	 * Stable digest-specific receipt option keys.
	 *
	 * @param string $digest Manifest digest.
	 */
	private static function receipt_name( string $digest ): string {
		return 'free_library_translation_retirement_receipt_v1_' . $digest;
	}

	/**
	 * Stable digest-specific inverse receipt option keys.
	 *
	 * @param string $digest Manifest digest.
	 */
	private static function restore_name( string $digest ): string {
		return 'free_library_translation_retirement_restore_v1_' . $digest;
	}

	/**
	 * Sorted unique item IDs, including missing-item placeholders.
	 *
	 * @param array<mixed> $manifest Full-family manifest.
	 * @return list<int> Sorted unique IDs.
	 */
	private static function item_ids( array $manifest ): array {
		$ids = array();
		foreach ( $manifest['records'] as $record ) {
			$id         = $record['legacy']['item_id'];
			$ids[ $id ] = $id;
		}
		$ids = array_values( $ids );
		sort( $ids, SORT_NUMERIC );
		return $ids;
	}
}

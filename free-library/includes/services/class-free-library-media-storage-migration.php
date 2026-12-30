<?php
/**
 * Coordinate safe media storage visibility transitions and reconciliation.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Files' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-files.php';
}
require_once dirname( __DIR__ ) . '/core/class-free-library-own-works.php';

/** Manage item storage locks, safety checks, and explicit reconciliation. */
class Free_Library_Media_Storage_Migration {
	/**
	 * Track held lock counts by item ID.
	 *
	 * @var array<int,int>
	 */
	private static $held_item_locks = array();

	/**
	 * Retain the original connection for each held advisory lock.
	 *
	 * @var array<int,wpdb>
	 */
	private static $held_item_lock_databases = array();

	/**
	 * Serialize visibility transitions with media attachment for one item.
	 *
	 * @param int|string $item_id  Item ID whose storage state needs a lock.
	 * @param int|string $timeout  Maximum seconds to wait for the lock.
	 * @return true|WP_Error True when acquired, or an error when unavailable.
	 */
	public static function acquire_item_storage_lock( $item_id, $timeout = 5 ) {
		global $wpdb;
		$database = $wpdb;
		$item_id  = (int) $item_id;
		if ( $item_id < 1 ) {
			return new WP_Error( 'free_library_item_missing', __( 'The Library item does not exist.', 'free-library' ) );
		}
		if ( ! empty( self::$held_item_locks[ $item_id ] ) ) {
			$acquired = ( self::$held_item_lock_databases[ $item_id ] ?? null ) === $database ? '1' : '0';
		} else {
			$lock_name = 'free_library_item_storage_' . $item_id;
			$acquired  = $database->get_var( $database->prepare( 'SELECT GET_LOCK(%s, %d)', $lock_name, max( 0, (int) $timeout ) ) );
		}
		if ( '1' !== (string) $acquired ) {
			return new WP_Error(
				'free_library_item_storage_busy',
				__( 'The item storage state is being changed by another request. Please retry.', 'free-library' ),
				array(
					'status'  => 409,
					'item_id' => $item_id,
				)
			);
		}
		self::$held_item_locks[ $item_id ]          = ( self::$held_item_locks[ $item_id ] ?? 0 ) + 1;
		self::$held_item_lock_databases[ $item_id ] = $database;
		return true;
	}

	/**
	 * Release one held storage lock count for an item.
	 *
	 * @param int|string $item_id Item ID whose storage lock should be released.
	 * @return void
	 */
	public static function release_item_storage_lock( $item_id ) {
		$item_id = (int) $item_id;
		if ( empty( self::$held_item_locks[ $item_id ] ) ) {
			return;
		}
		if ( self::$held_item_locks[ $item_id ] > 1 ) {
			--self::$held_item_locks[ $item_id ];
			return;
		}
		$database = self::$held_item_lock_databases[ $item_id ];
		unset( self::$held_item_locks[ $item_id ], self::$held_item_lock_databases[ $item_id ] );
		$lock_name = 'free_library_item_storage_' . $item_id;
		$database->get_var( $database->prepare( 'SELECT RELEASE_LOCK(%s)', $lock_name ) );
	}

	/**
	 * Evaluate a version only after its normal claim/ownership checks pass.
	 * The error deliberately exposes no foreign row ID or storage type.
	 *
	 * @param stdClass $version SQL row for the item version being checked.
	 * @return true|WP_Error True when the version is safe for private storage.
	 */
	public static function assert_version_private_storage_safe( $version ) {
		$source_type     = (string) ( $version->source_type ?? '' );
		$is_public_local = 'local_file' === $source_type && ! Free_Library_Local_Storage::is_protected_reference( (string) ( $version->source_value ?? '' ) );
		$is_attachment   = 'media_library_id' === $source_type;
		$is_plain_drive  = 'google_drive' === $source_type && empty( $version->is_encrypted );
		if ( ! $is_public_local && ! $is_attachment && ! $is_plain_drive ) {
			return true;
		}

		return new WP_Error(
			'free_library_private_storage_transition_required',
			__( 'Publicly addressable media cannot be attached to a private item until a controlled storage transition is available.', 'free-library' ),
			array( 'status' => 409 )
		);
	}

	/**
	 * Refuse to label publicly addressable media private before a durable
	 * storage transition exists. This is intentionally read-only: ordinary
	 * item writes must never become implicit provider or file jobs.
	 *
	 * @param object|int|string   $item      Item object or item ID.
	 * @param array<string,mixed> $candidate Candidate item/version input for the same write.
	 * @return true|WP_Error
	 */
	public static function assert_private_transition_safe( $item, $candidate = array() ) {
		global $wpdb;
		$db             = Free_Library_Database::instance();
		$items_table    = $db->get_table_name( 'items' );
		$versions_table = $db->get_table_name( 'item_versions' );

		if ( ! is_object( $item ) ) {
			$item = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $items_table, (int) $item ) );
		}
		if ( ! $item ) {
			return new WP_Error( 'free_library_item_missing', __( 'The Library item does not exist.', 'free-library' ) );
		}

		$versions = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id, source_type, source_value, is_encrypted FROM %i WHERE item_id = %d',
				$versions_table,
				(int) $item->id
			)
		);
		if ( ! is_array( $versions ) || ! empty( $wpdb->last_error ) ) {
			return new WP_Error(
				'free_library_private_storage_preflight_failed',
				__( 'The item storage references could not be verified, so its visibility was not changed.', 'free-library' ),
				array(
					'status'  => 503,
					'item_id' => (int) $item->id,
				)
			);
		}

		$blockers = array();
		foreach ( $versions as $version ) {
			if ( is_wp_error( self::assert_version_private_storage_safe( $version ) ) ) {
				$blockers[] = array( 'scope' => 'version' );
			}
		}

		$candidate_fields = array(
			'thumbnail_path' => array( 'thumbnail_path' ),
			'og_image_path'  => array( 'og_image_path' ),
		);
		$effective        = array();
		foreach ( $candidate_fields as $field => $aliases ) {
			$effective[ $field ] = $item->$field ?? '';
			foreach ( $aliases as $alias ) {
				// The cover writer uses isset(), so a null candidate keeps
				// the stored value instead of clearing it.
				if ( isset( $candidate[ $alias ] ) ) {
					$effective[ $field ] = $candidate[ $alias ];
					break;
				}
			}
		}
		// Ordinary item saves never persist the legacy marker columns, so
		// only the stored row describes what the item will still carry.
		$effective['thumbnail_id']        = $item->thumbnail_id ?? 0;
		$effective['og_thumbnail_id']     = $item->og_thumbnail_id ?? 0;
		$effective['thumbnail_gdrive_id'] = $item->thumbnail_gdrive_id ?? '';

		foreach ( array( 'thumbnail_path', 'og_image_path' ) as $field ) {
			$reference = (string) $effective[ $field ];
			if ( '' !== $reference && ! Free_Library_Local_Storage::is_protected_reference( $reference ) ) {
				$blockers[] = array(
					'scope'       => 'cover',
					'field'       => $field,
					'source_type' => 'local_file',
				);
			}
		}
		foreach ( array( 'thumbnail_id', 'og_thumbnail_id' ) as $field ) {
			if ( (int) $effective[ $field ] > 0 ) {
				$blockers[] = array(
					'scope'       => 'cover',
					'field'       => $field,
					'source_type' => 'media_library_id',
				);
			}
		}
		if ( '' !== (string) $effective['thumbnail_gdrive_id'] ) {
			$blockers[] = array(
				'scope'       => 'cover',
				'field'       => 'thumbnail_gdrive_id',
				'source_type' => 'google_drive',
			);
		}

		$extra_data_raw = array_key_exists( 'extra_data', $candidate ) ? $candidate['extra_data'] : ( $item->extra_data ?? array() );
		$extra_data     = is_array( $extra_data_raw ) ? $extra_data_raw : ( ! empty( $extra_data_raw ) ? json_decode( (string) $extra_data_raw, true ) : array() );
		$cover_source   = is_array( $extra_data ) ? (string) ( $extra_data['cover_derivatives']['source_path'] ?? '' ) : '';
		if ( '' !== $cover_source && ! Free_Library_Local_Storage::is_protected_reference( $cover_source ) ) {
			$blockers[] = array(
				'scope'       => 'cover',
				'field'       => 'cover_derivatives.source_path',
				'source_type' => 'local_file',
			);
		}

		if ( empty( $blockers ) ) {
			return true;
		}

		return new WP_Error(
			'free_library_private_storage_transition_required',
			__( 'This item has publicly addressable media. Its visibility was not changed because a controlled private-storage transition is required.', 'free-library' ),
			array(
				'status'   => 409,
				'item_id'  => (int) $item->id,
				'blockers' => $blockers,
			)
		);
	}

	/**
	 * Reconcile historical bindings explicitly, with detached copies and owned writes.
	 *
	 * @param int  $item_id Selected item.
	 * @param bool $dry_run Whether to inspect without side effects.
	 * @param bool $delete_source Compatibility cleanup request only.
	 * @param bool $sync_external Whether existing provider actions are admitted.
	 * @param string $as `private` to treat the item as one, before it is made one. Empty for what it is.
	 * @return array<string,mixed>|WP_Error Finite partial report or admission failure.
	 */
	public static function reconcile_item( $item_id, $dry_run = true, $delete_source = false, $sync_external = false, string $as = '' ) {
		global $wpdb;
		$item_id = (int) $item_id;
		$item    = self::reconcile_read_row( $item_id, false, false );
		if ( is_wp_error( $item ) ) {
			return self::reconcile_cleanup_report( $item, $delete_source );
		}
		if ( ! self::reconcile_item_valid( $item, $item_id ) ) {
			return self::reconcile_cleanup_report( self::reconcile_failure( true ), $delete_source );
		}
		if ( ! $dry_run && ( ! self::reconcile_idle() || ! self::reconcile_engines() ) ) {
			return self::reconcile_cleanup_report( self::reconcile_failure( true ), $delete_source );
		}
		$held   = false;
		$stats  = null;
		$result = self::reconcile_failure( true );
		try {
			$wpdb->last_error = '';
			$lock             = $dry_run ? true : self::acquire_item_storage_lock( $item_id );
			$held             = ! $dry_run && true === $lock;
			if ( is_wp_error( $lock ) ) {
				$result = $lock;
			} elseif ( ! empty( $wpdb->last_error ) ) {
				$result = self::reconcile_failure( true );
			} else {
				$result = self::reconcile_item_work( $item_id, (bool) $dry_run, (bool) $sync_external, $stats, $as );
			}
		} catch ( Throwable $error ) {
			if ( is_array( $stats ) ) {
				self::record_error( $stats, 'storage', self::reconcile_failure() );
				$result = $stats;
			} else {
				$result = self::reconcile_failure( true );
			}
		} finally {
			if ( $held ) {
				try {
					$wpdb->last_error = '';
					self::release_item_storage_lock( $item_id );
					$released = empty( $wpdb->last_error );
				} catch ( Throwable $error ) {
					$released = false;
				}
				if ( ! $released && is_array( $result ) ) {
					self::record_error( $result, 'storage-lock', self::reconcile_failure() );
				}
			}
		}
		return self::reconcile_cleanup_report( $result, $delete_source );
	}

	/**
	 * Run only after mutating admission/lock, or as an explicitly read-only pass.
	 *
	 * @param int                      $item_id Selected item.
	 * @param bool                     $dry_run Whether no effects are permitted.
	 * @param bool                     $sync_external Whether existing provider actions are admitted.
	 * @param array<string,mixed>|null $stats Partial counters retained on exceptions.
	 * @param string                   $as `private` to treat the item as one.
	 * @return array<string,mixed>|WP_Error
	 */
	private static function reconcile_item_work( $item_id, $dry_run, $sync_external, &$stats, string $as = '' ) {
		$item = self::reconcile_read_row( $item_id, false, false );
		if ( is_wp_error( $item ) ) {
			return $item;
		}
		if ( ! self::reconcile_item_valid( $item, $item_id ) ) {
			return self::reconcile_failure( true );
		}
		// What is only for the people of a library where they have books of their own stays out of the open folder too (ADR-0226).
		$closed     = 'private' === $as || ( Free_Library_Own_Works::are_kept() && 'members_only' === ( $item->access_level ?? '' ) );
		$visibility = $closed ? 'private' : $item->visibility;
		$selected   = self::reconcile_selected_versions( $item_id, $visibility );
		if ( is_wp_error( $selected ) ) {
			return $selected;
		}
		$stats                 = array(
			'item_id'    => $item_id,
			'visibility' => $visibility,
			'scanned'    => 0,
			'migrated'   => 0,
			'skipped'    => 0,
			'failed'     => 0,
			'errors'     => array(),
		);
		$storage               = new Free_Library_Local_Storage( ! $dry_run );
		$folder                = 'items/item_' . $item_id . '/';
		$cover_source_to_queue = '';
		foreach ( $selected['local_file'] as $version ) {
			++$stats['scanned'];
			// Visibility does not tell who may read the file, so a private one is never opened here (ADR-0202).
			if ( Free_Library_Local_Storage::is_protected_reference( (string) $version->source_value ) ) {
				++$stats['skipped'];
				continue;
			}
			$result = self::reconcile_reference( $storage, (string) $version->source_value, $visibility, $folder, (string) $version->original_filename, $dry_run );
			if ( is_wp_error( $result ) ) {
				self::record_error( $stats, 'version:' . (int) $version->id, $result );
			} elseif ( 'skipped' === $result ) {
				++$stats['skipped'];
			} else {
				if ( ! $dry_run ) {
					$bound = self::reconcile_bind( $item, $version, array( 'source_value' => $result['reference'] ) );
					if ( is_wp_error( $bound ) ) {
						self::record_error( $stats, 'version:' . (int) $version->id, $bound );
						return $stats;
					}
				}
				++$stats['migrated'];
			}
		}
		foreach ( $selected['media_library_id'] as $version ) {
			++$stats['scanned'];
			$source = get_attached_file( (int) $version->source_value );
			if ( ! is_string( $source ) || '' === $source || ! is_readable( $source ) ) {
				self::record_error( $stats, 'attachment-version:' . (int) $version->id, new WP_Error( 'free_library_storage_source_missing', __( 'The WordPress attachment source is missing.', 'free-library' ) ) );
				continue;
			}
			if ( ! $dry_run ) {
				$result = self::import_path( $storage, $source, 'private', $folder, $version->original_filename ? $version->original_filename : basename( $source ) );
				if ( is_wp_error( $result ) ) {
					self::record_error( $stats, 'attachment-version:' . (int) $version->id, $result );
					continue;
				}
				$bound = self::reconcile_bind(
					$item,
					$version,
					array(
						'source_type'  => 'local_file',
						'source_value' => $result['reference'],
					)
				);
				if ( is_wp_error( $bound ) ) {
					self::record_error( $stats, 'attachment-version:' . (int) $version->id, $bound );
					return $stats;
				}
			}
			++$stats['migrated'];
		}
		foreach ( $selected['google_drive'] as $version ) {
			++$stats['scanned'];
			$metadata = json_decode( (string) ( $version->source_metadata ?? '' ), true );
			if ( 'public' === $visibility && is_array( $metadata ) && true === ( $metadata['library_private'] ?? null ) ) {
				++$stats['skipped'];
				continue;
			}
			if ( ! empty( $version->is_encrypted ) || ( free_library_is_video_file( $version->file_type, $version->original_filename ) && 'google_drive' === get_option( 'free_library_video_archive_provider', 'google_drive' ) ) || ! $sync_external ) {
				++$stats['skipped'];
				continue;
			}
			if ( $dry_run ) {
				++$stats['migrated'];
				continue;
			}
			$api = Free_Library_Google_Drive_API::instance();
			if ( 'public' === $visibility ) {
				$result = $api->set_file_visibility( $version->source_value, 'public' );
				if ( is_wp_error( $result ) ) {
					self::record_error( $stats, 'gdrive:' . (int) $version->id, $result );
				} else {
					++$stats['migrated'];
				}
				continue;
			}
			$filename  = self::drive_import_filename( $version );
			$temporary = Free_Library_Files::temporary( $filename );
			if ( ! $temporary ) {
				self::record_error( $stats, 'gdrive:' . (int) $version->id, new WP_Error( 'free_library_storage_temp_failed', __( 'A temporary file could not be created.', 'free-library' ) ) );
				continue;
			}
			try {
				$downloaded = $api->download_file_to_path( $version->source_value, $temporary );
				if ( is_wp_error( $downloaded ) ) {
					$result = $downloaded;
				} elseif ( true !== $downloaded ) {
					$result = new WP_Error( 'download_failed', __( 'The file could not be downloaded.', 'free-library' ) );
				} else {
					$result = self::import_path( $storage, $temporary, 'private', $folder, $filename );
				}
			} finally {
				// Only the temporary download allocated above is owned for cleanup.
				// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink -- Only this allocated temporary download is owned for cleanup.
				@unlink( $temporary );
			}
			if ( is_wp_error( $result ) ) {
				self::record_error( $stats, 'gdrive:' . (int) $version->id, $result );
				continue;
			}
			$bound = self::reconcile_bind(
				$item,
				$version,
				array(
					'source_type'  => 'local_file',
					'source_value' => $result['reference'],
				)
			);
			if ( is_wp_error( $bound ) ) {
				self::record_error( $stats, 'gdrive:' . (int) $version->id, $bound );
				return $stats;
			}
			++$stats['migrated'];
		}
		$extra_data   = null !== $item->extra_data && '' !== $item->extra_data ? json_decode( $item->extra_data, true ) : array();
		$cover_source = is_array( $extra_data ) ? (string) ( $extra_data['cover_derivatives']['source_path'] ?? '' ) : '';
		if ( '' !== $cover_source ) {
			++$stats['scanned'];
			$result = self::reconcile_reference( $storage, $cover_source, $visibility, $folder, basename( str_replace( '\\', '/', $cover_source ) ), $dry_run );
			if ( is_wp_error( $result ) ) {
				self::record_error( $stats, 'cover:source', $result );
			} elseif ( 'skipped' === $result ) {
				$cover_source_to_queue = $cover_source;
				++$stats['skipped'];
			} else {
				if ( ! $dry_run ) {
					$extra_data['cover_derivatives']['source_path'] = $result['reference'];
					$encoded                                        = wp_json_encode( $extra_data );
					if ( ! is_string( $encoded ) ) {
						self::record_error( $stats, 'cover:source', self::reconcile_failure() );
						return $stats;
					}
					$bound = self::reconcile_bind( $item, null, array( 'extra_data' => $encoded ) );
					if ( is_wp_error( $bound ) ) {
						self::record_error( $stats, 'cover:source', $bound );
						return $stats;
					}
					$cover_source_to_queue = $result['reference'];
				}
				++$stats['migrated'];
			}
		}
		foreach ( array( 'thumbnail_path', 'og_image_path' ) as $field ) {
			$reference = (string) $item->$field;
			if ( '' === $reference ) {
				continue;
			}
			++$stats['scanned'];
			$result = self::reconcile_reference( $storage, $reference, $visibility, $folder, basename( str_replace( '\\', '/', $reference ) ), $dry_run );
			if ( is_wp_error( $result ) ) {
				self::record_error( $stats, 'cover:' . $field, $result );
			} elseif ( 'skipped' === $result ) {
				++$stats['skipped'];
			} else {
				if ( ! $dry_run ) {
					$bound = self::reconcile_bind( $item, null, array( $field => $result['reference'] ) );
					if ( is_wp_error( $bound ) ) {
						self::record_error( $stats, 'cover:' . $field, $bound );
						return $stats;
					}
				}
				++$stats['migrated'];
			}
		}
		if ( 'private' === $visibility ) {
			foreach ( array(
				'thumbnail_id'    => 'thumbnail_path',
				'og_thumbnail_id' => 'og_image_path',
			) as $id_field => $path_field ) {
				$attachment_id = (int) ( $item->$id_field ?? 0 );
				if ( $attachment_id <= 0 ) {
					continue;
				}
				++$stats['scanned'];
				$source = get_attached_file( $attachment_id );
				if ( ! is_string( $source ) || '' === $source || ! is_readable( $source ) ) {
					self::record_error( $stats, 'cover-attachment:' . $id_field, new WP_Error( 'free_library_storage_source_missing', __( 'The WordPress cover attachment is missing.', 'free-library' ) ) );
					continue;
				}
				if ( ! $dry_run ) {
					$result = self::import_path( $storage, $source, 'private', $folder, basename( $source ) );
					if ( is_wp_error( $result ) ) {
						self::record_error( $stats, 'cover-attachment:' . $id_field, $result );
						continue;
					}
					$bound = self::reconcile_bind(
						$item,
						null,
						array(
							$path_field => $result['reference'],
							$id_field   => 0,
						)
					);
					if ( is_wp_error( $bound ) ) {
						self::record_error( $stats, 'cover-attachment:' . $id_field, $bound );
						return $stats;
					}
				}
				++$stats['migrated'];
			}
		}
		if ( ! $dry_run && 0 === $stats['failed'] && $stats['migrated'] > 0 ) {
			$source = $cover_source_to_queue ? $cover_source_to_queue : Free_Library_Cover_Derivatives::pick_source_path( $item->thumbnail_path, $item->og_image_path, $storage, true );
			if ( '' !== $source ) {
				if ( ! self::reconcile_idle() ) {
					self::record_error( $stats, 'cover-queue', self::reconcile_failure() );
					return $stats;
				}
				$queued = Free_Library_Cover_Derivatives::queue_item_cover( $item_id, $source, 'storage_reconciled', true );
				if ( true !== $queued ) {
					self::record_error( $stats, 'cover-queue', self::reconcile_failure() );
				}
			}
		}
		return $stats;
	}

	/**
	 * Checked historical scan; source cleanup remains an unexecuted request.
	 *
	 * @param int  $cursor Item cursor.
	 * @param int  $limit Maximum selected items.
	 * @param bool $dry_run Whether no effects are permitted.
	 * @param bool $delete_source Compatibility cleanup request.
	 * @param bool $sync_external Whether existing provider actions are admitted.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function scan( $cursor = 0, $limit = 100, $dry_run = true, $delete_source = false, $sync_external = false ) {
		global $wpdb;
		$cursor = max( 0, (int) $cursor );
		$limit  = max( 1, min( 500, (int) $limit ) );
		try {
			$items            = Free_Library_Database::instance()->get_table_name( 'items' );
			$wpdb->last_error = '';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Fixed uncached database steps prove exact owned persistence.
			$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE id > %d ORDER BY id ASC LIMIT %d', $items, max( 0, (int) $cursor ), max( 1, min( 500, (int) $limit ) ) ) );
		} catch ( Throwable $error ) {
			return self::reconcile_cleanup_report( self::reconcile_failure( true ), $delete_source );
		}
		if ( ! is_array( $ids ) || ! empty( $wpdb->last_error ) ) {
			return self::reconcile_cleanup_report( self::reconcile_failure( true ), $delete_source );
		}
		$seen = array();
		foreach ( $ids as $id ) {
			$parsed = self::reconcile_id( $id );
			if ( null === $parsed || isset( $seen[ $parsed ] ) ) {
				return self::reconcile_cleanup_report( self::reconcile_failure( true ), $delete_source );
			}
			$seen[ $parsed ] = true;
		}
		$result = array(
			'cursor'      => (int) $cursor,
			'next_cursor' => (int) $cursor,
			'done'        => count( $ids ) < $limit,
			'items'       => array(),
			'failed'      => 0,
		);
		foreach ( $ids as $id ) {
			$item_result           = self::reconcile_item( (int) $id, $dry_run, $delete_source, $sync_external );
			$result['next_cursor'] = (int) $id;
			if ( is_wp_error( $item_result ) || ! empty( $item_result['failed'] ) ) {
				++$result['failed'];
			}
			$entry             = is_wp_error( $item_result ) ? array(
				'item_id' => (int) $id,
				'error'   => $item_result->get_error_message(),
			) : $item_result;
			$result['items'][] = self::reconcile_cleanup_report( $entry, $delete_source );
		}
		return self::reconcile_cleanup_report( $result, $delete_source );
	}

	/**
	 * Return a finite request status, including admission errors, without cleanup.
	 *
	 * @param array<string,mixed>|WP_Error $report Item/scan result.
	 * @param bool                         $requested Whether cleanup was requested.
	 * @return array<string,mixed>|WP_Error
	 */
	private static function reconcile_cleanup_report( $report, $requested ) {
		if ( $requested ) {
			$cleanup = array(
				'status' => 'deferred',
				'reason' => 'reference_write_coordination_required',
			);
			if ( is_wp_error( $report ) ) {
				$data                   = $report->get_error_data();
				$data                   = is_array( $data ) ? $data : array();
				$data['source_cleanup'] = $cleanup;
				$report->add_data( $data );
			} else {
				$report['source_cleanup'] = $cleanup;
			}
		}
		return $report;
	}

	/**
	 * Build a finite storage failure.
	 *
	 * @param bool $preflight Whether admission failed.
	 * @return WP_Error Finite diagnostics, never driver messages or locators.
	 */
	private static function reconcile_failure( $preflight = false ) {
		return $preflight
			? new WP_Error( 'free_library_private_storage_preflight_failed', __( 'The item storage references could not be verified.', 'free-library' ), array( 'status' => 503 ) )
			: new WP_Error( 'free_library_storage_db_failed', __( 'The storage binding could not be verified.', 'free-library' ), array( 'status' => 503 ) );
	}

	/**
	 * Admit a canonical positive SQL identity.
	 *
	 * @param mixed $value SQL positive identity.
	 * @return int|null
	 */
	private static function reconcile_id( $value ) {
		if ( ! is_int( $value ) && ! is_string( $value ) ) {
			return null;
		}
		$text = (string) $value;
		return 1 === preg_match( '/\A[1-9][0-9]*\z/', $text ) && (string) (int) $text === $text ? (int) $text : null;
	}

	/**
	 * Admit a full canonical item row.
	 *
	 * @param mixed $row Native full item.
	 * @param int   $id Identity.
	 * @return bool
	 */
	private static function reconcile_item_valid( $row, $id ) {
		if ( ! $row instanceof stdClass || self::reconcile_id( $row->id ?? null ) !== $id || ! isset( $row->visibility ) || ! in_array( $row->visibility, array( 'public', 'private' ), true ) ) {
			return false;
		}
		foreach ( array( 'extra_data', 'thumbnail_path', 'og_image_path' ) as $field ) {
			if ( ! property_exists( $row, $field ) || ( null !== $row->$field && ! is_string( $row->$field ) ) ) {
				return false;
			}
		}
		foreach ( array( 'thumbnail_id', 'og_thumbnail_id' ) as $field ) {
			if ( isset( $row->$field ) && 0 !== $row->$field && '0' !== $row->$field && null === self::reconcile_id( $row->$field ) ) {
				return false;
			}
		}
		$extra  = null !== $row->extra_data && '' !== $row->extra_data ? json_decode( $row->extra_data, true ) : array();
		$source = is_array( $extra ) ? ( $extra['cover_derivatives']['source_path'] ?? null ) : null;
		return null === $source || is_string( $source );
	}

	/**
	 * Admit a selected full version row.
	 *
	 * @param mixed $row Native full version.
	 * @param int   $item_id Owner.
	 * @return bool
	 */
	private static function reconcile_version_valid( $row, $item_id ) {
		if ( ! $row instanceof stdClass || null === self::reconcile_id( $row->id ?? null ) || self::reconcile_id( $row->item_id ?? null ) !== $item_id ) {
			return false;
		}
		foreach ( array( 'source_type', 'source_value', 'original_filename', 'file_type' ) as $field ) {
			if ( ! property_exists( $row, $field ) || ( null !== $row->$field && ! is_string( $row->$field ) ) ) {
				return false;
			}
		}
		return property_exists( $row, 'is_encrypted' ) && ( 0 === $row->is_encrypted || '0' === $row->is_encrypted || null !== self::reconcile_id( $row->is_encrypted ) );
	}

	/**
	 * Read an exact full row without cached state.
	 *
	 * @param int  $id Identity.
	 * @param bool $version Version table.
	 * @param bool $lock Row lock.
	 * @return stdClass|WP_Error
	 */
	private static function reconcile_read_row( $id, $version, $lock ) {
		global $wpdb;
		try {
			$table            = Free_Library_Database::instance()->get_table_name( $version ? 'item_versions' : 'items' );
			$wpdb->last_error = '';
			$query            = $lock ? 'SELECT * FROM %i WHERE id = %d FOR UPDATE' : 'SELECT * FROM %i WHERE id = %d';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Fixed uncached database steps prove exact owned persistence.
			$row = $wpdb->get_row( $wpdb->prepare( $query, $table, $id ) );
		} catch ( Throwable $error ) {
			return self::reconcile_failure();
		}
		if ( ! empty( $wpdb->last_error ) || ! $row instanceof stdClass || self::reconcile_id( $row->id ?? null ) !== $id ) {
			return self::reconcile_failure();
		}
		return $row;
	}

	/**
	 * Read and validate each selected historical source family.
	 *
	 * @param int    $item_id Owner.
	 * @param string $visibility Canonical visibility.
	 * @return array<string,list<stdClass>>|WP_Error
	 */
	private static function reconcile_selected_versions( $item_id, $visibility ) {
		global $wpdb;
		try {
			$table = Free_Library_Database::instance()->get_table_name( 'item_versions' );
		} catch ( Throwable $error ) {
			return self::reconcile_failure( true );
		}
		$selected = array(
			'local_file'       => array(),
			'media_library_id' => array(),
			'google_drive'     => array(),
		);
		$seen     = array();
		foreach ( array_keys( $selected ) as $type ) {
			if ( 'media_library_id' === $type && 'public' === $visibility ) {
				continue;
			}
			try {
				$wpdb->last_error = '';
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Fixed uncached database steps prove exact owned persistence.
				$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE item_id = %d AND source_type = %s ORDER BY id ASC', $table, $item_id, $type ) );
			} catch ( Throwable $error ) {
				return self::reconcile_failure( true );
			}
			if ( ! is_array( $rows ) || ! empty( $wpdb->last_error ) ) {
				return self::reconcile_failure( true );
			}
			foreach ( $rows as $row ) {
				if ( ! self::reconcile_version_valid( $row, $item_id ) || $type !== $row->source_type ) {
					return self::reconcile_failure( true );
				}
				$id = (int) $row->id;
				if ( isset( $seen[ $id ] ) ) {
					return self::reconcile_failure( true );
				}
				$seen[ $id ]         = true;
				$selected[ $type ][] = $row;
			}
		}
		return $selected;
	}

	/**
	 * Prove the connection is idle without ending caller work.
	 *
	 * @return bool Whether the current connection is provably idle.
	 */
	private static function reconcile_idle() {
		global $wpdb;
		try {
			if ( ! class_exists( 'Free_Library_Transaction_State' ) ) {
				$path = __DIR__ . '/../core/class-free-library-transaction-state.php';
				if ( ! is_file( $path ) ) {
					return false;
				}
				require_once $path;
			}
			return class_exists( 'Free_Library_Transaction_State' ) && false === Free_Library_Transaction_State::is_active( $wpdb );
		} catch ( Throwable $error ) {
			return false;
		}
	}

	/**
	 * Prove both exact write participants use InnoDB.
	 *
	 * @return bool Whether both exact participants use InnoDB.
	 */
	private static function reconcile_engines() {
		global $wpdb;
		try {
			$db       = Free_Library_Database::instance();
			$items    = $db->get_table_name( 'items' );
			$versions = $db->get_table_name( 'item_versions' );
			if ( ! is_string( $items ) || '' === $items || ! is_string( $versions ) || '' === $versions || $items === $versions ) {
				return false;
			}
			$wpdb->last_error = '';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Fixed uncached database steps prove exact owned persistence.
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN (%s, %s)', $items, $versions ), ARRAY_A );
		} catch ( Throwable $error ) {
			return false;
		}
		if ( ! is_array( $rows ) || ! empty( $wpdb->last_error ) || 2 !== count( $rows ) ) {
			return false;
		}
		$expected = array_fill_keys( array( $items, $versions ), true );
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || 2 !== count( $row ) || ! isset( $row['TABLE_NAME'], $row['ENGINE'] ) || ! is_string( $row['TABLE_NAME'] ) || ! is_string( $row['ENGINE'] ) || ! isset( $expected[ $row['TABLE_NAME'] ] ) || 'innodb' !== strtolower( $row['ENGINE'] ) ) {
				return false;
			}
			unset( $expected[ $row['TABLE_NAME'] ] );
		}
		return empty( $expected );
	}

	/**
	 * Execute one fixed transaction-control statement.
	 *
	 * @param string $query Fixed transaction control.
	 * @return bool
	 */
	private static function reconcile_control( $query ) {
		global $wpdb;
		try {
			$wpdb->last_error = '';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Fixed uncached database steps prove exact owned persistence.
			$result = $wpdb->query( $query );
			return is_int( $result ) && $result >= 0 && empty( $wpdb->last_error );
		} catch ( Throwable $error ) {
			return false;
		}
	}

	/**
	 * Compare full native rows with deterministic key order.
	 *
	 * @param stdClass $row Native full row.
	 * @return array<string,mixed>
	 */
	private static function reconcile_row_map( $row ) {
		$values = (array) $row;
		ksort( $values, SORT_STRING );
		return $values;
	}

	/**
	 * Persist one detached copy with exact full-row proof; perform no file/provider I/O.
	 *
	 * @param stdClass                 $item Current full item, updated only after verified item commits.
	 * @param stdClass|null            $version Selected full version, or null for an item binding.
	 * @param array<string,int|string> $updates Only the intended binding fields.
	 * @return true|WP_Error
	 */
	private static function reconcile_bind( &$item, $version, $updates ) {
		global $wpdb;
		if ( ! self::reconcile_idle() ) {
			return self::reconcile_failure();
		}
		$item_id          = (int) $item->id;
		$before_item      = self::reconcile_row_map( $item );
		$before_version   = null === $version ? null : self::reconcile_row_map( $version );
		$expected_item    = $before_item;
		$expected_version = $before_version;
		$allowed          = null === $version ? array( 'extra_data', 'thumbnail_path', 'og_image_path', 'thumbnail_id', 'og_thumbnail_id' ) : array( 'source_type', 'source_value' );
		if ( array() === $updates || array_diff( array_keys( $updates ), $allowed ) ) {
			return self::reconcile_failure();
		}
		$expected = null === $version ? $expected_item : $expected_version;
		foreach ( $updates as $field => $value ) {
			if ( ! array_key_exists( $field, $expected ) ) {
				return self::reconcile_failure();
			}
			// Preserve the connection's SQL integer representation for cleared historical markers.
			$expected[ $field ] = is_int( $value ) && is_string( $expected[ $field ] ) ? (string) $value : $value;
		}
		if ( null === $version ) {
			$expected_item = $expected;
		} else {
			$expected_version = $expected;
		}
		$rollback = true;
		try {
			if ( ! self::reconcile_control( 'START TRANSACTION' ) ) {
				return self::reconcile_failure();
			}
			$locked_item = self::reconcile_read_row( $item_id, false, true );
			if ( is_wp_error( $locked_item ) || self::reconcile_row_map( $locked_item ) !== $before_item ) {
				return self::reconcile_failure();
			}
			if ( null !== $version ) {
				$locked_version = self::reconcile_read_row( (int) $version->id, true, true );
				if ( is_wp_error( $locked_version ) || self::reconcile_row_map( $locked_version ) !== $before_version ) {
					return self::reconcile_failure();
				}
			}
			$table   = Free_Library_Database::instance()->get_table_name( null === $version ? 'items' : 'item_versions' );
			$id      = null === $version ? $item_id : (int) $version->id;
			$formats = array();
			foreach ( $updates as $value ) {
				$formats[] = is_int( $value ) ? '%d' : '%s';
			}
			// The file is the same under another name: what was chosen in it still holds.
			// This runs before the write, so that the check after it still sees the write alone.
			if ( null !== $version && class_exists( 'Free_Library_Version_TOC_Rebind' ) ) {
				if ( is_wp_error( Free_Library_Version_TOC_Rebind::locked( (object) $before_version, $updates ) ) ) {
					return self::reconcile_failure();
				}
				$noted = self::reconcile_read_row( (int) $version->id, true, true );
				if ( is_wp_error( $noted ) ) {
					return self::reconcile_failure();
				}
				$expected_version['source_metadata'] = self::reconcile_row_map( $noted )['source_metadata'] ?? null;
			}
			$wpdb->last_error = '';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Fixed uncached database steps prove exact owned persistence.
			$updated = $wpdb->update( $table, $updates, array( 'id' => $id ), $formats, array( '%d' ) );
			if ( ! is_int( $updated ) || ! in_array( $updated, array( 0, 1 ), true ) || ! empty( $wpdb->last_error ) ) {
				return self::reconcile_failure();
			}
			$after_item = self::reconcile_read_row( $item_id, false, true );
			if ( is_wp_error( $after_item ) || self::reconcile_row_map( $after_item ) !== $expected_item ) {
				return self::reconcile_failure();
			}
			if ( null !== $version ) {
				$after_version = self::reconcile_read_row( (int) $version->id, true, true );
				if ( is_wp_error( $after_version ) || self::reconcile_row_map( $after_version ) !== $expected_version ) {
					return self::reconcile_failure();
				}
			}
			if ( ! self::reconcile_control( 'COMMIT AND NO CHAIN NO RELEASE' ) ) {
				return self::reconcile_failure();
			}
			$rollback = false;
			if ( null === $version ) {
				$item = (object) $expected_item;
			}
			return true;
		} catch ( Throwable $error ) {
			return self::reconcile_failure();
		} finally {
			if ( $rollback && ! self::reconcile_control( 'ROLLBACK AND NO CHAIN NO RELEASE' ) ) {
				return self::reconcile_failure();
			}
		}
	}
	/**
	 * Derive a safe filename for a Drive version import.
	 *
	 * @param stdClass $version SQL row for the Drive item version.
	 * @return string Sanitized filename, including the encrypted suffix if needed.
	 */
	private static function drive_import_filename( $version ) {
		$filename = sanitize_file_name( (string) ( $version->original_filename ? $version->original_filename : 'drive-file-' . (int) $version->id ) );
		if ( ! empty( $version->is_encrypted ) && 'enc' !== strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) ) ) {
			$filename .= '.enc';
		}
		return $filename;
	}

	/**
	 * Reconcile one local storage reference to the requested visibility.
	 *
	 * @param Free_Library_Local_Storage $storage   Storage driver for the reference.
	 * @param string                     $reference Existing local storage reference.
	 * @param string                     $visibility Requested item visibility.
	 * @param string                     $folder    Target folder for an imported copy.
	 * @param string                     $filename  Target filename for an imported copy.
	 * @param bool                       $dry_run   Whether to inspect without copying.
	 * @return array{reference:string,path:string}|'skipped'|WP_Error Imported copy, skipped result, or error.
	 */
	private static function reconcile_reference( $storage, $reference, $visibility, $folder, $filename, $dry_run ) {
		$is_protected = Free_Library_Local_Storage::is_protected_reference( $reference );
		// A file in the bucket stays there, private whoever may read the item.
		if ( str_starts_with( (string) $reference, 'bucket://' ) || ( 'private' === $visibility ) === $is_protected ) {
			return 'skipped';
		}
		$source = $storage->get_path( $reference );
		if ( ! $source ) {
			return new WP_Error( 'free_library_storage_source_missing', __( 'The source file is missing.', 'free-library' ) );
		}
		if ( $dry_run ) {
			return array(
				'reference' => $reference,
				'path'      => $source,
			);
		}

		return self::import_path( $storage, $source, $visibility, $folder, $filename );
	}

	/**
	 * Copy with exact checksum admission; uncertain destinations are always retained.
	 *
	 * @param Free_Library_Local_Storage $storage Selected storage driver.
	 * @param mixed                      $source Detached source path.
	 * @param string                     $visibility Canonical target visibility.
	 * @param string                     $folder Target folder.
	 * @param string                     $filename Target basename.
	 * @return array{reference:string,path:string}|WP_Error
	 */
	private static function import_path( $storage, $source, $visibility, $folder, $filename ) {
		if ( ! is_string( $source ) || '' === $source || ! is_readable( $source ) ) {
			return new WP_Error( 'free_library_storage_source_missing', __( 'The source file is missing.', 'free-library' ) );
		}
		$filename = sanitize_file_name( $filename ? $filename : basename( $source ) );
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Missing/unreadable files fail finite admission below; no path diagnostics escape.
		$mime             = function_exists( 'mime_content_type' ) ? @mime_content_type( $source ) : 'application/octet-stream';
		$target_reference = $storage->upload_file(
			array(
				'name'     => $filename,
				'tmp_name' => $source,
				'type'     => is_string( $mime ) ? $mime : 'application/octet-stream',
			),
			$folder,
			$filename,
			$visibility
		);
		if ( is_wp_error( $target_reference ) ) {
			return $target_reference;
		}
		if ( '' === $target_reference ) {
			return new WP_Error( 'free_library_storage_checksum_failed', __( 'The copied file failed checksum verification.', 'free-library' ) );
		}
		/**
		 * Admit the untyped storage result before checksum I/O.
		 *
		 * @var mixed $target Raw storage result.
		 */
		$target = $storage->get_path( $target_reference );
		if ( ! is_string( $target ) || '' === $target ) {
			return new WP_Error( 'free_library_storage_checksum_failed', __( 'The copied file failed checksum verification.', 'free-library' ) );
		}
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Missing/unreadable files fail finite admission below; no path diagnostics escape.
		$source_hash = @hash_file( 'sha256', $source );
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Missing/unreadable files fail finite admission below; no path diagnostics escape.
		$target_hash = @hash_file( 'sha256', $target );
		if ( ! is_string( $source_hash ) || ! is_string( $target_hash ) || 1 !== preg_match( '/\A[a-f0-9]{64}\z/i', $source_hash ) || 1 !== preg_match( '/\A[a-f0-9]{64}\z/i', $target_hash ) || ! hash_equals( $source_hash, $target_hash ) ) {
			return new WP_Error( 'free_library_storage_checksum_failed', __( 'The copied file failed checksum verification.', 'free-library' ) );
		}
		return array(
			'reference' => $target_reference,
			'path'      => $target,
		);
	}
	/**
	 * Record a bounded reconciliation error in the current report.
	 *
	 * @param array<string,mixed> $stats Report counters and accumulated errors.
	 * @param string              $scope Scope label for the failed operation.
	 * @param WP_Error            $error Error to add to the report.
	 * @return void
	 */
	private static function record_error( &$stats, $scope, $error ) {
		++$stats['failed'];
		if ( count( $stats['errors'] ) < 20 ) {
			$stats['errors'][] = array(
				'scope'   => $scope,
				'message' => $error->get_error_message(),
			);
		}
	}
}

<?php
/**
 * Copy legacy attachment media into Free Library local storage.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-free-library-image-marker-schema.php';

/**
 * Copies legacy WordPress attachments into Free Library storage.
 *
 * File copying and database updates are separate operations. Uncertain linkage
 * retains the copied destination and original for review; source cleanup only
 * reports intent while reference-writer coordination remains unavailable.
 *
 * @phpstan-type MigrationStorageError array{code: string, record_id: int, attachment_id: int}
 * @phpstan-type MigrationStorageUncertainReference array{record_id: int, reference: string}
 * @phpstan-type MigrationStorageImageReference array{ok: bool, attempted: bool, reference: string, created: bool, attachment_id: int}
 * @phpstan-type MigrationStorageUpdateResult array{success: bool, durable: bool, cleanup_safe: bool}
 * @phpstan-type MigrationStorageReferenceAudit array{ok: bool, references: int}
 * @phpstan-type MigrationStorageFileArgs array{name: string, tmp_name: string, type: string|false}
 * @phpstan-type MigrationStorageReport array{
 *     scanned: int,
 *     migrated: int,
 *     skipped: int,
 *     failed: int,
 *     cleanup_pending: int,
 *     cleanup_completed: int,
 *     cleanup_candidates: list<int>,
 *     cleanup_candidate_count: int,
 *     local_reference_uncertain: list<MigrationStorageUncertainReference>,
 *     errors: list<MigrationStorageError>
 * }
 * @package FreeLibrary
 */
class Free_Library_Migration_Storage {
	/** Whether this invocation observes migration behavior without writes.
	 *
	 * @var bool
	 */
	private static bool $dry_run = true;

	/** Whether source-cleanup reporting was requested for this invocation.
	 *
	 * @var bool
	 */
	private static bool $delete_source = false;

	/** Report state for the current public migration invocation.
	 *
	 * @var MigrationStorageReport
	 */
	private static array $report;

	/** Deduplicated source attachment IDs and their first referencing record.
	 *
	 * @var array<int, int>
	 */
	private static array $cleanup_candidates = array();

	/** Source attachment IDs blocked by a durable database failure.
	 *
	 * @var array<int, bool>
	 */
	private static array $cleanup_blocked_attachment_ids = array();

	/** Source attachment IDs already marked pending in this invocation.
	 *
	 * @var array<int, bool>
	 */
	private static array $cleanup_pending_marked_attachment_ids = array();

	/** Local destination references already considered for cleanup.
	 *
	 * @var array<string, bool>
	 */
	private static array $cleanup_attempted_references = array();
	/**
	 * Destination copies retained while their database linkage is uncertain.
	 *
	 * @var array<string, bool>
	 */
	private static array $uncertain_destination_references = array();

	/** Maximum number of diagnostic entries retained in the report.
	 *
	 * @var int
	 */
	private static int $max_errors = 50;

	/**
	 * Copy legacy attachment media and retain all original attachments.
	 *
	 * @param mixed $dry_run Public compatibility flag, cast to bool.
	 * @param mixed $delete_source Public compatibility flag, cast to bool.
	 * @param mixed $offline_confirmed Deprecated and ignored compatibility input.
	 * @return MigrationStorageReport Migration counters, candidate IDs and bounded errors.
	 */
	public static function migrate_all_media_to_custom_storage( mixed $dry_run = true, mixed $delete_source = false, mixed $offline_confirmed = false ): array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Deprecated offline-confirmation argument preserves caller compatibility without granting deletion authority.
		self::$dry_run       = (bool) $dry_run;
		self::$delete_source = (bool) $delete_source && ! self::$dry_run;
		self::reset_report();
		self::$cleanup_candidates                    = array();
		self::$cleanup_blocked_attachment_ids        = array();
		self::$cleanup_pending_marked_attachment_ids = array();
		self::$cleanup_attempted_references          = array();

		Free_Library_Database::instance();
		try {
			$item_marker_schema = Free_Library_Image_Marker_Schema::present_columns( 'items' );
		} catch ( Throwable $error ) {
			$item_marker_schema = new WP_Error( 'library_image_marker_schema_unavailable' );
		}
		try {
			$author_marker_schema = Free_Library_Image_Marker_Schema::present_columns( 'authors' );
		} catch ( Throwable $error ) {
			$author_marker_schema = new WP_Error( 'library_image_marker_schema_unavailable' );
		}
		if ( is_wp_error( $item_marker_schema ) ) {
			self::fail( 'item_query_failed', 0, 0 );
			return self::$report;
		}
		if ( is_wp_error( $author_marker_schema ) ) {
			self::fail( 'author_query_failed', 0, 0 );
			return self::$report;
		}

		require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-local-storage.php';
		$storage = new Free_Library_Local_Storage( ! self::$dry_run );

		// 1. Migrate Item Versions.
		self::migrate_table_column( $storage, 'item_versions', 'source_type', 'source_value', 'item_id' );

		// 2. Migrate Item Covers / Thumbnails.
		self::migrate_item_thumbnails( $storage, $item_marker_schema );

		// 3. Migrate Author Photos.
		self::migrate_author_photos( $storage, $author_marker_schema );

		// Source attachments are considered only after every migration family
		// has finished. A fresh cross-table audit is performed per attachment.
		if ( self::$delete_source ) {
			self::finalize_attachment_cleanup();
		}

		return self::$report;
	}

	/** Reset report state for one migration invocation. */
	private static function reset_report(): void {
		self::$uncertain_destination_references = array();
		self::$report                           = array(
			'scanned'                   => 0,
			'migrated'                  => 0,
			'skipped'                   => 0,
			'failed'                    => 0,
			'cleanup_pending'           => 0,
			'cleanup_completed'         => 0,
			'cleanup_candidates'        => array(),
			'cleanup_candidate_count'   => 0,
			'local_reference_uncertain' => array(),
			'errors'                    => array(),
		);
	}

	/**
	 * Observe bounded cleanup intent without deleting original attachments.
	 *
	 * @param mixed $attachment_ids Values cast to int, filtered, deduplicated and bounded.
	 * @param mixed $dry_run Public compatibility flag, cast to bool.
	 * @param mixed $delete_source Public compatibility flag, cast to bool.
	 * @param mixed $offline_confirmed Deprecated and ignored compatibility input.
	 * @return MigrationStorageReport Cleanup counters, candidate IDs and bounded errors.
	 */
	public static function retry_attachment_cleanup( mixed $attachment_ids, mixed $dry_run = true, mixed $delete_source = false, mixed $offline_confirmed = false ): array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Deprecated offline-confirmation argument preserves caller compatibility without granting deletion authority.
		self::$dry_run       = (bool) $dry_run;
		self::$delete_source = (bool) $delete_source && ! self::$dry_run;
		self::reset_report();
		self::$cleanup_candidates                    = array();
		self::$cleanup_blocked_attachment_ids        = array();
		self::$cleanup_pending_marked_attachment_ids = array();
		self::$cleanup_attempted_references          = array();

		$unique_attachment_ids                   = array_values(
			array_unique(
				array_filter(
					array_map( 'intval', (array) $attachment_ids ),
					static function ( $id ) {
						return $id > 0;
					}
				)
			)
		);
		self::$report['cleanup_candidates']      = $unique_attachment_ids;
		self::$report['cleanup_candidate_count'] = count( $unique_attachment_ids );
		if ( count( $unique_attachment_ids ) > 100 ) {
			self::fail( 'retry_cleanup_batch_too_large', 0, 0 );
			return self::$report;
		}

		foreach ( $unique_attachment_ids as $attachment_id ) {
			++self::$report['scanned'];
			if ( self::$dry_run || ! self::$delete_source ) {
				self::skip();
				continue;
			}
			self::attempt_attachment_cleanup( $attachment_id, 0 );
		}

		return self::$report;
	}

	/**
	 * Migrate one legacy source column into the local storage reference.
	 *
	 * @param Free_Library_Local_Storage $storage Local copy destination.
	 * @param string                     $table_alias Database table alias.
	 * @param string                     $type_col Source-type column.
	 * @param string                     $val_col Source-value column.
	 * @param string                     $item_id_col Owning item identifier column.
	 * @return void
	 */
	private static function migrate_table_column( Free_Library_Local_Storage $storage, string $table_alias, string $type_col, string $val_col, string $item_id_col ): void {
		global $wpdb;
		$db          = Free_Library_Database::instance();
		$table       = $db->get_table_name( $table_alias );
		$items_table = $db->get_table_name( 'items' );

		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE %i = 'media_library_id'", $table, $type_col ) );
		if ( ! self::database_has_no_diagnostic() || ! is_array( $rows ) ) {
			self::fail( 'table_query_failed', 0, 0 );
			return;
		}

		foreach ( $rows as $row ) {
			++self::$report['scanned'];
			$attachment_id = isset( $row->$val_col ) ? (int) $row->$val_col : 0;
			$row_id        = isset( $row->id ) ? (int) $row->id : 0;
			$file_path     = self::attachment_path( $attachment_id );

			if ( ! $attachment_id || ! self::is_regular_readable_file( $file_path ) ) {
				self::fail( 'source_unavailable', $row_id, $attachment_id );
				continue;
			}

			$item = $wpdb->get_row( $wpdb->prepare( 'SELECT title, id, parent_id, visibility FROM %i WHERE id = %d', $items_table, $row->$item_id_col ) );
			if ( ! self::database_has_no_diagnostic() ) {
				self::fail( 'item_query_failed', $row_id, 0 );
				continue;
			}
			if ( ! $item ) {
				self::skip();
				continue;
			}
			if ( self::$dry_run ) {
				self::skip();
				continue;
			}

			$type_slug          = self::get_item_type_slug( $item->id );
			$relative_folder    = $storage->get_item_folder_path( $item->id, $item->title, '', $type_slug );
			$file_args          = array(
				'name'     => basename( $file_path ),
				'tmp_name' => $file_path,
				'type'     => get_post_mime_type( $attachment_id ),
			);
			$expected_reference = self::expected_reference( $relative_folder, basename( $file_path ), 'private' === $item->visibility );
			$preexisting        = self::reference_exists( $storage, $expected_reference );
			$new_path           = self::safe_upload( $storage, $file_args, $relative_folder, null, 'private' === $item->visibility ? 'private' : 'public' );
			$created            = ! $preexisting || ( is_string( $new_path ) && $new_path !== $expected_reference );

			if ( is_wp_error( $new_path ) || ! self::is_verified_copy( $storage, $file_path, $new_path ) ) {
				self::fail( 'copy_or_checksum_failed', $row_id, $attachment_id );
				self::cleanup_destination( $storage, $new_path, $created, $row_id, $attachment_id );
				continue;
			}

			$updates       = array(
				$type_col => 'local_file',
				$val_col  => $new_path,
			);
			$update_result = self::apply_verified_update( $table, $updates, array( 'id' => $row_id ), $row_id, $attachment_id, array( $type_col => 'media_library_id', $val_col => $row->$val_col ) );
			if ( ! $update_result['success'] ) {
				if ( $update_result['durable'] ) {
					self::queue_attachment_cleanup( $attachment_id, $row_id );
					self::$cleanup_blocked_attachment_ids[ (int) $attachment_id ] = true;
					if ( ! self::$delete_source ) {
						self::mark_cleanup_pending( 'source_retained_after_database_failure', $row_id, $attachment_id );
					}
				} elseif ( $update_result['cleanup_safe'] ) {
					self::cleanup_destination( $storage, $new_path, $created, $row_id, $attachment_id );
				} else {
					self::retain_uncertain_destination( $new_path, $row_id, $attachment_id );
				}
				continue;
			}

			++self::$report['migrated'];
			self::queue_attachment_cleanup( $attachment_id, $row_id );
		}
	}

	/**
	 * Migrate only item attachment markers proven present in the current schema.
	 *
	 * @param Free_Library_Local_Storage $storage Local copy destination.
	 * @param array<int, string>         $present_columns Present item markers.
	 * @return void
	 */
	private static function migrate_item_thumbnails( Free_Library_Local_Storage $storage, array $present_columns ): void {
		global $wpdb;
		$db                 = Free_Library_Database::instance();
		$items_table        = $db->get_table_name( 'items' );
		$attachment_columns = array_values( array_intersect( array( 'thumbnail_id', 'og_thumbnail_id' ), $present_columns ) );
		if ( empty( $attachment_columns ) ) {
			return;
		}
		$base_columns       = array( 'id', 'title', 'parent_id', 'visibility' );
		$select_columns     = array_merge( $base_columns, $attachment_columns );
		$select_identifiers = implode( ', ', array_fill( 0, count( $select_columns ), '%i' ) );
		$source_predicates  = implode( ' OR ', array_fill( 0, count( $attachment_columns ), '%i > 0' ) );
		$query              = 'SELECT ' . $select_identifiers . ' FROM %i WHERE (' . $source_predicates . ')';
		$query_args         = array_merge( $select_columns, array( $items_table ), $attachment_columns );
		try {
				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Identifiers come from the fixed base and schema-marker allowlists above and are prepared here.
				$prepared = $wpdb->prepare( $query, ...$query_args );
			if ( ! is_string( $prepared ) || '' === $prepared ) {
				self::fail( 'item_query_failed', 0, 0 );
				return;
			}
				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This is the checked prepared scan for current marker references.
			$items = $wpdb->get_results( $prepared );
		} catch ( Throwable $error ) {
			self::fail( 'item_query_failed', 0, 0 );
			return;
		}
		if ( ! self::database_has_no_diagnostic() || ! is_array( $items ) ) {
			self::fail( 'item_query_failed', 0, 0 );
			return;
		}
		foreach ( $items as $item ) {
			if ( ! is_object( $item ) ) {
				self::fail( 'item_query_failed', 0, 0 );
				return;
			}
			foreach ( $select_columns as $column ) {
				if ( ! property_exists( $item, $column ) ) {
					self::fail( 'item_query_failed', 0, 0 );
					return;
				}
			}
		}

		foreach ( $items as $item ) {
			++self::$report['scanned'];
			$type_slug       = self::get_item_type_slug( $item->id );
			$relative_folder = $storage->get_item_folder_path( $item->id, $item->title, '', $type_slug );
			if ( self::$dry_run ) {
				self::skip();
				continue;
			}

			$visibility       = 'private' === $item->visibility ? 'private' : 'public';
			$updates          = array();
			$successful_roles = array();
			$failed_roles     = array();

			$thumbnail_id    = (int) ( $item->thumbnail_id ?? 0 );
			$og_thumbnail_id = (int) ( $item->og_thumbnail_id ?? 0 );
			if ( $thumbnail_id > 0 ) {
				$result = self::prepare_image_reference( $storage, $thumbnail_id, $relative_folder, 'cover', $visibility );
				if ( $result['ok'] ) {
					$updates['thumbnail_path'] = $result['reference'];
					if ( in_array( 'thumbnail_id', $attachment_columns, true ) ) {
						$updates['thumbnail_id'] = 0;
					}
					$successful_roles['thumbnail'] = $result;
					if ( $thumbnail_id === $og_thumbnail_id ) {
						$updates['og_image_path'] = $result['reference'];
						if ( in_array( 'og_thumbnail_id', $attachment_columns, true ) ) {
							$updates['og_thumbnail_id'] = 0;
						}
						$successful_roles['og'] = $result;
					}
				} elseif ( $result['attempted'] ) {
					$failed_roles['thumbnail'] = $result;
				}
			}

			if ( $og_thumbnail_id > 0 && ! isset( $updates['og_thumbnail_id'] ) ) {
				$result = ( $og_thumbnail_id === $thumbnail_id && isset( $failed_roles['thumbnail'] ) )
					? $failed_roles['thumbnail']
					: self::prepare_image_reference( $storage, $og_thumbnail_id, $relative_folder, 'og_cover', $visibility );
				if ( $result['ok'] ) {
					$updates['og_image_path'] = $result['reference'];
					if ( in_array( 'og_thumbnail_id', $attachment_columns, true ) ) {
						$updates['og_thumbnail_id'] = 0;
					}
					$successful_roles['og'] = $result;
				} elseif ( $result['attempted'] ) {
					$failed_roles['og'] = $result;
				}
			}

			if ( empty( $updates ) ) {
				if ( ! empty( $failed_roles ) ) {
					self::fail( 'cover_migration_failed', (int) $item->id, self::first_attachment_id( $failed_roles ) );
				} else {
					self::skip();
				}
				foreach ( $failed_roles as $failed ) {
					self::cleanup_destination( $storage, $failed['reference'], $failed['created'], $item->id, $failed['attachment_id'] );
				}
				continue;
			}

			$preimage = array();
			foreach ( $attachment_columns as $column ) {
				if ( (int) ( $item->$column ?? 0 ) > 0 ) {
					$preimage[ $column ] = (int) $item->$column;
				}
			}
			$update_result = self::apply_verified_update( $items_table, $updates, array( 'id' => (int) $item->id ), (int) $item->id, self::first_attachment_id( $successful_roles ), $preimage );
			if ( ! $update_result['success'] ) {
				if ( $update_result['durable'] ) {
					foreach ( $successful_roles as $successful ) {
						self::queue_attachment_cleanup( $successful['attachment_id'], (int) $item->id );
						self::$cleanup_blocked_attachment_ids[ (int) $successful['attachment_id'] ] = true;
						if ( ! self::$delete_source ) {
							self::mark_cleanup_pending( 'source_retained_after_database_failure', (int) $item->id, $successful['attachment_id'] );
						}
					}
				} elseif ( $update_result['cleanup_safe'] ) {
					foreach ( $successful_roles as $successful ) {
						self::cleanup_destination( $storage, $successful['reference'], $successful['created'], $item->id, $successful['attachment_id'] );
					}
				} else {
					foreach ( $successful_roles as $successful ) {
						self::retain_uncertain_destination( $successful['reference'], $item->id, $successful['attachment_id'] );
					}
				}
				foreach ( $failed_roles as $failed ) {
					self::cleanup_destination( $storage, $failed['reference'], $failed['created'], $item->id, $failed['attachment_id'] );
				}
				continue;
			}

			++self::$report['migrated'];
			foreach ( $failed_roles as $failed ) {
				self::fail( 'cover_role_migration_failed', (int) $item->id, $failed['attachment_id'] );
			}
			foreach ( $successful_roles as $successful ) {
				self::queue_attachment_cleanup( $successful['attachment_id'], (int) $item->id );
			}
			foreach ( $failed_roles as $failed ) {
				self::cleanup_destination( $storage, $failed['reference'], $failed['created'], $item->id, $failed['attachment_id'] );
			}
		}
	}

	/**
	 * Migrate only author attachment markers proven present in the current schema.
	 *
	 * @param Free_Library_Local_Storage $storage Local copy destination.
	 * @param array<int, string>         $present_columns Present author markers.
	 * @return void
	 */
	private static function migrate_author_photos( Free_Library_Local_Storage $storage, array $present_columns ): void {
		global $wpdb;
		$db                 = Free_Library_Database::instance();
		$authors_table      = $db->get_table_name( 'authors' );
		$attachment_columns = array_values( array_intersect( array( 'photo_id', 'og_photo_id' ), $present_columns ) );
		if ( empty( $attachment_columns ) ) {
			return;
		}
		$base_columns       = array( 'id', 'name', 'slug' );
		$select_columns     = array_merge( $base_columns, $attachment_columns );
		$select_identifiers = implode( ', ', array_fill( 0, count( $select_columns ), '%i' ) );
		$source_predicates  = implode( ' OR ', array_fill( 0, count( $attachment_columns ), '%i > 0' ) );
		$query              = 'SELECT ' . $select_identifiers . ' FROM %i WHERE (' . $source_predicates . ')';
		$query_args         = array_merge( $select_columns, array( $authors_table ), $attachment_columns );
		try {
				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Identifiers come from the fixed base and schema-marker allowlists above and are prepared here.
				$prepared = $wpdb->prepare( $query, ...$query_args );
			if ( ! is_string( $prepared ) || '' === $prepared ) {
				self::fail( 'author_query_failed', 0, 0 );
				return;
			}
				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This is the checked prepared scan for current marker references.
			$authors = $wpdb->get_results( $prepared );
		} catch ( Throwable $error ) {
			self::fail( 'author_query_failed', 0, 0 );
			return;
		}
		if ( ! self::database_has_no_diagnostic() || ! is_array( $authors ) ) {
			self::fail( 'author_query_failed', 0, 0 );
			return;
		}
		foreach ( $authors as $author ) {
			if ( ! is_object( $author ) ) {
				self::fail( 'author_query_failed', 0, 0 );
				return;
			}
			foreach ( $select_columns as $column ) {
				if ( ! property_exists( $author, $column ) ) {
					self::fail( 'author_query_failed', 0, 0 );
					return;
				}
			}
		}

		foreach ( $authors as $author ) {
			++self::$report['scanned'];
			$relative_folder = $storage->get_author_folder_path( $author->id, $author->slug );
			if ( self::$dry_run ) {
				self::skip();
				continue;
			}

			$updates          = array();
			$successful_roles = array();
			$failed_roles     = array();
			$photo_id         = (int) ( $author->photo_id ?? 0 );
			$og_photo_id      = (int) ( $author->og_photo_id ?? 0 );
			if ( $photo_id > 0 ) {
				$result = self::prepare_image_reference( $storage, $photo_id, $relative_folder, 'photo', 'public' );
				if ( $result['ok'] ) {
					$updates['photo_path'] = $result['reference'];
					if ( in_array( 'photo_id', $attachment_columns, true ) ) {
						$updates['photo_id'] = 0;
					}
					$successful_roles['photo'] = $result;
					if ( $photo_id === $og_photo_id ) {
						$updates['og_photo_path'] = $result['reference'];
						if ( in_array( 'og_photo_id', $attachment_columns, true ) ) {
							$updates['og_photo_id'] = 0;
						}
						$successful_roles['og'] = $result;
					}
				} elseif ( $result['attempted'] ) {
					$failed_roles['photo'] = $result;
				}
			}

			if ( $og_photo_id > 0 && ! isset( $updates['og_photo_id'] ) ) {
				$result = ( $og_photo_id === $photo_id && isset( $failed_roles['photo'] ) )
					? $failed_roles['photo']
					: self::prepare_image_reference( $storage, $og_photo_id, $relative_folder, 'og_photo', 'public' );
				if ( $result['ok'] ) {
					$updates['og_photo_path'] = $result['reference'];
					if ( in_array( 'og_photo_id', $attachment_columns, true ) ) {
						$updates['og_photo_id'] = 0;
					}
					$successful_roles['og'] = $result;
				} elseif ( $result['attempted'] ) {
					$failed_roles['og'] = $result;
				}
			}

			if ( empty( $updates ) ) {
				if ( ! empty( $failed_roles ) ) {
					self::fail( 'author_photo_migration_failed', (int) $author->id, self::first_attachment_id( $failed_roles ) );
				} else {
					self::skip();
				}
				foreach ( $failed_roles as $failed ) {
					self::cleanup_destination( $storage, $failed['reference'], $failed['created'], $author->id, $failed['attachment_id'] );
				}
				continue;
			}

			$preimage = array();
			foreach ( $attachment_columns as $column ) {
				if ( (int) ( $author->$column ?? 0 ) > 0 ) {
					$preimage[ $column ] = (int) $author->$column;
				}
			}
			$update_result = self::apply_verified_update( $authors_table, $updates, array( 'id' => (int) $author->id ), (int) $author->id, self::first_attachment_id( $successful_roles ), $preimage );
			if ( ! $update_result['success'] ) {
				if ( $update_result['durable'] ) {
					foreach ( $successful_roles as $successful ) {
						self::queue_attachment_cleanup( $successful['attachment_id'], (int) $author->id );
						self::$cleanup_blocked_attachment_ids[ (int) $successful['attachment_id'] ] = true;
						if ( ! self::$delete_source ) {
							self::mark_cleanup_pending( 'source_retained_after_database_failure', (int) $author->id, $successful['attachment_id'] );
						}
					}
				} elseif ( $update_result['cleanup_safe'] ) {
					foreach ( $successful_roles as $successful ) {
						self::cleanup_destination( $storage, $successful['reference'], $successful['created'], $author->id, $successful['attachment_id'] );
					}
				} else {
					foreach ( $successful_roles as $successful ) {
						self::retain_uncertain_destination( $successful['reference'], $author->id, $successful['attachment_id'] );
					}
				}
				foreach ( $failed_roles as $failed ) {
					self::cleanup_destination( $storage, $failed['reference'], $failed['created'], $author->id, $failed['attachment_id'] );
				}
				continue;
			}

			++self::$report['migrated'];
			foreach ( $failed_roles as $failed ) {
				self::fail( 'author_photo_role_migration_failed', (int) $author->id, $failed['attachment_id'] );
			}
			foreach ( $successful_roles as $successful ) {
				self::queue_attachment_cleanup( $successful['attachment_id'], (int) $author->id );
			}
			foreach ( $failed_roles as $failed ) {
				self::cleanup_destination( $storage, $failed['reference'], $failed['created'], $author->id, $failed['attachment_id'] );
			}
		}
	}

	/**
	 * Copy one image attachment into its local reference and classify the result.
	 *
	 * @param Free_Library_Local_Storage $storage Local copy destination.
	 * @param mixed                      $attachment_id Legacy attachment identifier.
	 * @param string                     $relative_folder Destination folder.
	 * @param string                     $filename_prefix Destination filename prefix.
	 * @param string                     $visibility Storage visibility.
	 * @return MigrationStorageImageReference Copy outcome.
	 */
	private static function prepare_image_reference( Free_Library_Local_Storage $storage, mixed $attachment_id, string $relative_folder, string $filename_prefix, string $visibility ): array {
		$file_path = self::attachment_path( $attachment_id );
		$result    = array(
			'ok'            => false,
			'attempted'     => true,
			'reference'     => '',
			'created'       => false,
			'attachment_id' => (int) $attachment_id,
		);
		if ( ! self::is_regular_readable_file( $file_path ) ) {
			return $result;
		}

		$extension           = pathinfo( $file_path, PATHINFO_EXTENSION );
		$filename            = $filename_prefix . ( $extension ? '.' . $extension : '' );
		$expected_reference  = self::expected_reference( $relative_folder, $filename, 'private' === $visibility );
		$preexisting         = self::reference_exists( $storage, $expected_reference );
		$new_path            = self::safe_upload(
			$storage,
			array(
				'name'     => $filename,
				'tmp_name' => $file_path,
				'type'     => get_post_mime_type( $attachment_id ),
			),
			$relative_folder,
			$filename,
			$visibility
		);
		$result['reference'] = is_string( $new_path ) ? $new_path : '';
		$result['created']   = ! $preexisting || ( is_string( $new_path ) && $new_path !== $expected_reference );
		if ( is_wp_error( $new_path ) || ! self::is_verified_copy( $storage, $file_path, $new_path ) ) {
			return $result;
		}
		$result['ok'] = true;
		return $result;
	}

	/**
	 * Apply an update and classify its checked post-write state.
	 *
	 * The optional preimage is added to the WHERE clause so a row changed
	 * between the scan and this write is not overwritten by stale values.
	 *
	 * @param mixed                $table Database table name, including nullable lookups.
	 * @param array<string, mixed> $updates Fields to update.
	 * @param array<string, mixed> $where Exact row identity.
	 * @param mixed                $record_id Record being updated.
	 * @param mixed                $attachment_id Source media identifier.
	 * @param array<string, mixed> $preimage Scanned values that must still hold.
	 * @return MigrationStorageUpdateResult Update outcome.
	 */
	private static function apply_verified_update( mixed $table, array $updates, array $where, mixed $record_id, mixed $attachment_id, array $preimage = array() ): array {
		global $wpdb;
		$result = null;
		$threw  = false;
		$guard  = $where;
		foreach ( $preimage as $column => $value ) {
			if ( '' !== $column && is_scalar( $value ) ) {
				$guard[ $column ] = $value;
			}
		}
		try {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The migration writes only these verified fields and checks the exact row afterward.
			$result = $wpdb->update( $table, $updates, $guard );
		} catch ( Throwable $error ) {
			$threw = true;
		}
		$write_error            = self::database_last_error();
		$post_row               = null;
		$post_read              = self::post_read_matches( $table, $where, $updates, $post_row );
		$durable                = true === $post_read;
		$valid_result           = is_int( $result ) && in_array( $result, array( 0, 1 ), true );
		$clear_write_diagnostic = null !== $write_error && '' === $write_error;

		// A zero-row write whose post-read no longer matches either the
		// intended values or the scanned preimage is a concurrent change, not
		// an orphan: retain the copied destination for review.
		if ( ! $threw && $clear_write_diagnostic && is_int( $result ) && 0 === $result && false === $post_read
			&& is_object( $post_row ) && ! self::row_matches_fields( $post_row, $preimage ) ) {
			self::fail( 'row_changed_during_migration', $record_id, $attachment_id );
			return array(
				'success'      => false,
				'durable'      => false,
				'cleanup_safe' => false,
			);
		}

		if ( ! $threw && $clear_write_diagnostic && $valid_result && $durable ) {
			return array(
				'success'      => true,
				'durable'      => true,
				'cleanup_safe' => false,
			);
		}

		$code         = $threw || false === $result || ! $clear_write_diagnostic || ! $valid_result
			? 'database_update_failed'
			: 'database_update_unverified';
		$cleanup_safe = ! $threw
			&& $clear_write_diagnostic
			&& false === $post_read
			&& ( false === $result || ( is_int( $result ) && 0 === $result ) );
		self::fail( $code, $record_id, $attachment_id );
		return array(
			'success'      => false,
			'durable'      => $durable,
			'cleanup_safe' => $cleanup_safe,
		);
	}

	/**
	 * Compare scalar fields of one current row against expected values.
	 *
	 * @param object               $row Current database row.
	 * @param array<string, mixed> $fields Expected column values.
	 * @return bool Whether every supplied field matches.
	 */
	private static function row_matches_fields( object $row, array $fields ): bool {
		foreach ( $fields as $column => $expected ) {
			if ( ! property_exists( $row, (string) $column ) || ! is_scalar( $row->{$column} ) || ! is_scalar( $expected ) ) {
				return false;
			}
			if ( (string) $row->{$column} !== (string) $expected ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Check exact updated fields in the current row after a database write.
	 *
	 * @param mixed                $table Database table name, including nullable lookups.
	 * @param array<string, mixed> $where Exact row identity.
	 * @param array<string, mixed> $updates Expected updated values.
	 * @param object|null          $row_out Current row when it could be read.
	 * @return bool|null True for an exact match, false for a readable mismatch, or null when unavailable.
	 */
	private static function post_read_matches( mixed $table, array $where, array $updates, &$row_out = null ): ?bool {
		global $wpdb;
		$row_out = null;
		if ( 1 !== count( $where ) || 'id' !== (string) key( $where ) || empty( $updates ) ) {
			return null;
		}
		$id = reset( $where );
		if ( ! is_scalar( $id ) || ! is_numeric( $id ) || (int) $id <= 0 ) {
			return null;
		}
		try {
			$prepared = $wpdb->prepare( 'SELECT * FROM %i WHERE %i = %d FOR UPDATE', $table, 'id', (int) $id );
			if ( ! is_string( $prepared ) || '' === $prepared ) {
				return null;
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Exact current-row proof uses checked prepared identifiers and must not read a cached value.
			$row = $wpdb->get_row( $prepared );
		} catch ( Throwable $error ) {
			return null;
		}
		$query_error = self::database_last_error();
		if ( null !== $query_error && '' !== $query_error ) {
			return null;
		}
		if ( null === $query_error || ! ( $row instanceof stdClass ) || ! property_exists( $row, 'id' ) || ! is_scalar( $row->id ) || (string) (int) $id !== (string) $row->id ) {
			return null;
		}
		$row_out = $row;
		$matches = true;
		foreach ( $updates as $column => $expected ) {
			if ( ! property_exists( $row, $column ) || ! is_scalar( $row->$column ) || ! is_scalar( $expected ) ) {
				return null;
			}
			if ( (string) $row->$column !== (string) $expected ) {
				$matches = false;
			}
		}
		return $matches;
	}

	/**
	 * Return the current wpdb diagnostic when it is available and well formed.
	 *
	 * @return string|null Current diagnostic, or null when the state is unknown.
	 */
	private static function database_last_error(): ?string {
		global $wpdb;
		if ( ! is_object( $wpdb ) ) {
			return null;
		}
		$state = get_object_vars( $wpdb );
		if ( ! array_key_exists( 'last_error', $state ) || ! is_string( $state['last_error'] ) ) {
			return null;
		}
		return $state['last_error'];
	}

	/**
	 * Check whether the current wpdb state has an empty diagnostic.
	 *
	 * @return bool True only when the diagnostic is known to be empty.
	 */
	private static function database_has_no_diagnostic(): bool {
		return '' === self::database_last_error();
	}

	/**
	 * Add one positive source attachment to the deduplicated cleanup report.
	 *
	 * @param mixed $attachment_id Legacy attachment identifier.
	 * @param mixed $record_id Record that references the attachment.
	 * @return void
	 */
	private static function queue_attachment_cleanup( mixed $attachment_id, mixed $record_id ): void {
		$attachment_id = (int) $attachment_id;
		if ( $attachment_id <= 0 ) {
			return;
		}
		if ( ! isset( self::$cleanup_candidates[ $attachment_id ] ) ) {
			self::$cleanup_candidates[ $attachment_id ] = (int) $record_id;
			self::$report['cleanup_candidates'][]       = $attachment_id;
			self::$report['cleanup_candidate_count']    = count( self::$report['cleanup_candidates'] );
		}
	}

	/**
	 * Retain and report a copied reference when its database linkage is uncertain.
	 *
	 * @param string $reference Copied local reference.
	 * @param mixed  $record_id Record whose linkage could not be verified.
	 * @param mixed  $attachment_id Original attachment identifier.
	 * @return void
	 */
	private static function retain_uncertain_destination( string $reference, mixed $record_id, mixed $attachment_id ): void {
		if ( '' === $reference ) {
			return;
		}
		$key = (int) $record_id . "\0" . $reference;
		if ( isset( self::$uncertain_destination_references[ $key ] ) ) {
			return;
		}
		self::$uncertain_destination_references[ $key ] = true;
		self::$report['local_reference_uncertain'][]    = array(
			'record_id' => (int) $record_id,
			'reference' => $reference,
		);
		++self::$report['cleanup_pending'];
		self::error( 'destination_reference_uncertain', $record_id, $attachment_id );
	}

	/** Finish the bounded source-cleanup audit after every migration family. */
	private static function finalize_attachment_cleanup(): void {
		foreach ( self::$cleanup_candidates as $attachment_id => $record_id ) {
			if ( isset( self::$cleanup_blocked_attachment_ids[ $attachment_id ] ) ) {
				self::mark_cleanup_pending( 'source_retained_after_database_failure', $record_id, $attachment_id );
				continue;
			}
			self::attempt_attachment_cleanup( $attachment_id, $record_id );
		}
	}

	/**
	 * Keep original source media when canonical references remain or are unknown.
	 *
	 * @param int   $attachment_id Source media identifier.
	 * @param mixed $record_id Record that requested cleanup.
	 * @return void
	 */
	private static function attempt_attachment_cleanup( int $attachment_id, mixed $record_id ): void {
		$audit = self::audit_attachment_references( (int) $attachment_id );
		if ( ! $audit['ok'] ) {
			++self::$report['cleanup_pending'];
			self::error( 'attachment_reference_audit_failed', $record_id, $attachment_id );
			return;
		}
		if ( $audit['references'] > 0 ) {
			++self::$report['cleanup_pending'];
			self::error( 'attachment_reference_remaining', $record_id, $attachment_id );
			return;
		}
		// Physical external-media cleanup requires shared reference-writer coordination.
		self::mark_cleanup_pending( 'reference_write_coordination_required', $record_id, $attachment_id );
	}

	/**
	 * Count and report one pending source-cleanup candidate.
	 *
	 * @param string $code Finite cleanup reason.
	 * @param mixed  $record_id Record that references the attachment.
	 * @param mixed  $attachment_id Legacy attachment identifier.
	 * @return void
	 */
	private static function mark_cleanup_pending( string $code, mixed $record_id, mixed $attachment_id ): void {
		$attachment_id = (int) $attachment_id;
		if ( isset( self::$cleanup_pending_marked_attachment_ids[ $attachment_id ] ) ) {
			return;
		}
		self::$cleanup_pending_marked_attachment_ids[ $attachment_id ] = true;
		++self::$report['cleanup_pending'];
		self::error( $code, $record_id, $attachment_id );
	}

	/**
	 * Count canonical source references through the shared cleanup audit.
	 *
	 * @param int $attachment_id Source media identifier.
	 * @return MigrationStorageReferenceAudit Audit result.
	 */
	private static function audit_attachment_references( int $attachment_id ): array {
		try {
			$references = Free_Library_External_Media_Cleanup::count_all_source_references( 'media_library_id', (string) $attachment_id );
		} catch ( Throwable $error ) {
			return array(
				'ok'         => false,
				'references' => 0,
			);
		}
		if ( is_wp_error( $references ) || $references < 0 ) {
			return array(
				'ok'         => false,
				'references' => 0,
			);
		}
		return array(
			'ok'         => true,
			'references' => $references,
		);
	}

	/**
	 * Remove only a newly created, verified-as-unlinked local destination.
	 *
	 * @param Free_Library_Local_Storage $storage Local copy destination.
	 * @param mixed                      $reference Candidate local reference or storage error.
	 * @param bool                       $created Whether this call created the destination.
	 * @param mixed                      $record_id Record being migrated.
	 * @param mixed                      $attachment_id Original attachment identifier.
	 * @return void
	 */
	private static function cleanup_destination( Free_Library_Local_Storage $storage, mixed $reference, bool $created, mixed $record_id, mixed $attachment_id ): void {
		if ( ! $created || ! is_string( $reference ) || '' === $reference ) {
			return;
		}
		if ( isset( self::$cleanup_attempted_references[ $reference ] ) ) {
			return;
		}
		self::$cleanup_attempted_references[ $reference ] = true;
		try {
			/**
			 * The untyped storage method may be overridden; retain completion admission.
			 *
			 * @var mixed $deleted Raw storage result.
			 */
			$deleted = $storage->delete_file( $reference );
			if ( false === $deleted || null === $deleted || is_wp_error( $deleted ) ) {
				++self::$report['cleanup_pending'];
				self::error( 'destination_cleanup_pending', $record_id, $attachment_id );
			}
		} catch ( Throwable $e ) {
			++self::$report['cleanup_pending'];
			self::error( 'destination_cleanup_pending', $record_id, $attachment_id );
		}
	}

	/**
	 * Resolve an attachment path without allowing lookup failures to escape.
	 *
	 * @param mixed $attachment_id WordPress attachment identifier.
	 * @return mixed Filtered WordPress path before local file admission.
	 */
	private static function attachment_path( mixed $attachment_id ): mixed {
		try {
			return $attachment_id > 0 ? get_attached_file( $attachment_id ) : '';
		} catch ( Throwable $e ) {
			return '';
		}
	}

	/**
	 * Upload a validated local source while converting thrown failures to WP_Error.
	 *
	 * @param Free_Library_Local_Storage $storage Local copy destination.
	 * @param array                      $file_args Local source filename, path and MIME type.
	 * @phpstan-param MigrationStorageFileArgs $file_args Local source filename, path and MIME type.
	 * @param string                     $folder Destination folder.
	 * @param string|null                $filename Optional destination filename.
	 * @param string                     $visibility Storage visibility.
	 * @return string|WP_Error Storage reference or finite failure.
	 */
	private static function safe_upload( Free_Library_Local_Storage $storage, array $file_args, string $folder, ?string $filename, string $visibility ): string|WP_Error {
		try {
			return $storage->upload_file( $file_args, $folder, $filename, $visibility );
		} catch ( Throwable $e ) {
			return new WP_Error( 'copy_failed', 'The attachment could not be copied.' );
		}
	}

	/**
	 * Build the canonical local reference used for collision classification.
	 *
	 * @param mixed $folder Storage-relative destination folder.
	 * @param mixed $filename Destination basename.
	 * @param mixed $is_private Whether the target is protected.
	 * @return string Canonical storage reference.
	 */
	private static function expected_reference( mixed $folder, mixed $filename, mixed $is_private ): string {
		$folder = trim( str_replace( '\\', '/', (string) $folder ), '/' ) . '/';
		return ( $is_private ? 'protected-local://' : 'free-library/' ) . $folder . sanitize_file_name( $filename );
	}

	/**
	 * Check whether an existing storage reference resolves to a path.
	 *
	 * @param Free_Library_Local_Storage $storage Local copy destination.
	 * @param mixed                      $reference Candidate storage reference.
	 * @return bool Whether the reference already resolves.
	 */
	private static function reference_exists( Free_Library_Local_Storage $storage, mixed $reference ): bool {
		if ( ! is_string( $reference ) || '' === $reference ) {
			return false;
		}
		try {
			return '' !== (string) $storage->get_path( $reference );
		} catch ( Throwable $e ) {
			return false;
		}
	}

	/**
	 * Check for a readable non-empty regular file.
	 *
	 * @param mixed $path Candidate filesystem path.
	 * @return bool Whether the path is a readable regular file with content.
	 */
	private static function is_regular_readable_file( mixed $path ): bool {
		if ( ! is_string( $path ) || '' === $path || ! is_file( $path ) || ! is_readable( $path ) ) {
			return false;
		}
		$size = @filesize( $path );
		return false !== $size && $size > 0;
	}

	/**
	 * Verify source and destination content using non-empty SHA-256 checksums.
	 *
	 * @param Free_Library_Local_Storage $storage Local copy destination.
	 * @param mixed                      $source_path Source filesystem path.
	 * @param mixed                      $reference Destination storage reference.
	 * @return bool Whether both files are readable and their digests match.
	 */
	private static function is_verified_copy( Free_Library_Local_Storage $storage, mixed $source_path, mixed $reference ): bool {
		try {
			$target_path = $storage->get_path( $reference );
		} catch ( Throwable $e ) {
			return false;
		}
		if ( ! self::is_regular_readable_file( $source_path ) || ! self::is_regular_readable_file( $target_path ) ) {
			return false;
		}
		$source_hash = hash_file( 'sha256', $source_path );
		$target_hash = hash_file( 'sha256', $target_path );
		return is_string( $source_hash ) && is_string( $target_hash ) && hash_equals( $source_hash, $target_hash );
	}

	/**
	 * Read the assigned item type slug, retaining the legacy generic fallback.
	 *
	 * @param mixed $item_id Item identifier from the database row.
	 * @return mixed Database value or the generic fallback, preserving wpdb behavior.
	 */
	private static function get_item_type_slug( mixed $item_id ): mixed {
		global $wpdb;
		$db          = Free_Library_Database::instance();
		$terms_table = $db->get_table_name( 'terms' );
		$rel_table   = $db->get_table_name( 'term_relationships' );
		$type_slug   = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT t.slug FROM %i t JOIN %i r ON t.term_id = r.term_id WHERE r.item_id = %d AND t.taxonomy = 'type' LIMIT 1",
				$terms_table,
				$rel_table,
				$item_id
			)
		);
		return $type_slug ? $type_slug : 'generic';
	}

	/**
	 * Return the first role's source attachment ID, if present.
	 *
	 * @param array<string, MigrationStorageImageReference> $roles Prepared image roles.
	 * @return int First attachment ID, or zero when there are no roles.
	 */
	private static function first_attachment_id( array $roles ): int {
		foreach ( $roles as $role ) {
			return (int) $role['attachment_id'];
		}
		return 0;
	}

	/** Increment the skipped-row counter. */
	private static function skip(): void {
		++self::$report['skipped'];
	}

	/**
	 * Increment the failed-row counter and retain a bounded diagnostic.
	 *
	 * @param string $code Finite failure reason.
	 * @param mixed  $record_id Record that failed.
	 * @param mixed  $attachment_id Associated attachment identifier.
	 * @return void
	 */
	private static function fail( string $code, mixed $record_id, mixed $attachment_id ): void {
		++self::$report['failed'];
		self::error( $code, $record_id, $attachment_id );
	}

	/**
	 * Append one sanitized diagnostic while below the fixed error cap.
	 *
	 * @param string $code Finite failure reason.
	 * @param mixed  $record_id Record that failed.
	 * @param mixed  $attachment_id Associated attachment identifier.
	 * @return void
	 */
	private static function error( string $code, mixed $record_id, mixed $attachment_id ): void {
		if ( count( self::$report['errors'] ) >= self::$max_errors ) {
			return;
		}
		$safe_code                = preg_replace( '/[^a-z0-9_]+/', '_', strtolower( (string) $code ) );
		self::$report['errors'][] = array(
			'code'          => trim( $safe_code, '_' ),
			'record_id'     => (int) $record_id,
			'attachment_id' => (int) $attachment_id,
		);
	}
}

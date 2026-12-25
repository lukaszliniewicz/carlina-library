<?php
/**
 * External-media cleanup service.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/core/class-free-library-image-marker-schema.php';

/**
 * Durable, reference-audited cleanup for Library-managed external assets.
 *
 * Provider/attachment deletion cannot participate in the database transaction
 * that moves a canonical media reference. Callers therefore journal cleanup
 * intent before changing or exposing that reference. Multiple canonical
 * writers can still accept an existing provider or attachment ID without
 * sharing this queue lock, so a fresh zero-reference audit is not a stable
 * deletion proof. Until that writer-coordination protocol exists, the worker
 * retains every zero-reference job as deferred and performs no physical
 * provider or attachment deletion.
 *
 * @phpstan-type ExternalMediaCleanupProvider 'google_drive'|'media_library_id'
 * @phpstan-type ExternalMediaCleanupMode 'retire_when_unreferenced'|'delete_if_unreferenced'
 * @phpstan-type ExternalMediaCleanupQueueEntry array{
 *     provider:ExternalMediaCleanupProvider,
 *     source_value:string,
 *     mode:ExternalMediaCleanupMode,
 *     reason:string,
 *     owner_id:int,
 *     created_at:int,
 *     not_before:int,
 *     attempts:int,
 *     last_attempt_at:int,
 *     last_error:string
 * }
 * @phpstan-type ExternalMediaCleanupQueue array<array-key,ExternalMediaCleanupQueueEntry>
 * @phpstan-type ExternalMediaCleanupResult array{status:'absent'}
 *     |array{status:'deferred'}
 *     |array{status:'deleted'}
 *     |array{status:'deferred',reason:'reference_write_coordination_required'}
 *     |array{status:'committed',references:int}
 *     |array{status:'referenced',references:int}
 * @phpstan-type ExternalMediaCleanupStats array{
 *     scanned:int,
 *     deleted:int,
 *     committed:int,
 *     referenced:int,
 *     deferred:int,
 *     failed:int,
 *     pending:int
 * }
 * @package FreeLibrary
 */
final class Free_Library_External_Media_Cleanup {
	const QUEUE_OPTION          = 'free_library_external_media_cleanup_queue';
	const RETRY_HOOK            = 'free_library_retry_external_media_cleanup';
	const MODE_RETIRE           = 'retire_when_unreferenced';
	const MODE_ORPHAN_GUARD     = 'delete_if_unreferenced';
	// Retired objects stay listed until they can be deleted safely, and a full queue refuses uploads.
	const MAX_QUEUE_ITEMS       = 10000;
	const DEFAULT_PROCESS_LIMIT = 20;
	const RETRY_DELAY           = 5 * MINUTE_IN_SECONDS;
	const DEFAULT_STAGING_DELAY = 86400;
	const LOCK_NAME             = 'free_library_external_media_cleanup_queue';

	/**
	 * Queue retirement of a Google Drive object.
	 *
	 * @param mixed $source_value Drive identifier before compatibility normalization.
	 * @param mixed $reason Cleanup reason before sanitization.
	 * @return true|WP_Error Whether the intent was persisted or a finite failure.
	 */
	public static function enqueue_google_drive_retirement( mixed $source_value, mixed $reason ): true|WP_Error {
		return self::enqueue_google_drive( $source_value, $reason, self::MODE_RETIRE, 0 );
	}

	/**
	 * Queue a Drive orphan guard until its replacement is committed.
	 *
	 * @param mixed $source_value Drive identifier before compatibility normalization.
	 * @param mixed $reason Cleanup reason before sanitization.
	 * @param mixed $delay Delay before execution; null selects the retry delay.
	 * @return true|WP_Error Whether the intent was persisted or a finite failure.
	 */
	public static function enqueue_google_drive_orphan_guard( mixed $source_value, mixed $reason, mixed $delay = null ): true|WP_Error {
		$delay = null === $delay ? self::RETRY_DELAY : max( 0, (int) $delay );
		return self::enqueue_asset( 'google_drive', $source_value, $reason, self::MODE_ORPHAN_GUARD, $delay );
	}

	/**
	 * Journal a newly created auxiliary asset until it becomes unreferenced.
	 *
	 * Unlike a replacement orphan guard, managed staging remains durable while
	 * the object is referenced. This preserves the ownership proof required to
	 * retire a cover/photo provider object after a later local conversion or
	 * reference change.
	 *
	 * @param mixed $source_value Drive identifier before compatibility normalization.
	 * @param mixed $reason Cleanup reason before sanitization.
	 * @param mixed $delay Delay before execution; values are integer-cast and bounded at zero.
	 * @return true|WP_Error Whether the intent was persisted or a finite failure.
	 */
	public static function enqueue_google_drive_staging( mixed $source_value, mixed $reason, mixed $delay = self::DEFAULT_STAGING_DELAY ): true|WP_Error {
		return self::enqueue_asset( 'google_drive', $source_value, $reason, self::MODE_RETIRE, max( 0, (int) $delay ) );
	}

	/**
	 * Queue a WordPress attachment as managed staging media.
	 *
	 * @param mixed $attachment_id Attachment identifier before compatibility normalization.
	 * @param mixed $reason Cleanup reason before sanitization.
	 * @param mixed $delay Delay before execution; values are integer-cast and bounded at zero.
	 * @return true|WP_Error Whether the intent was persisted or a finite failure.
	 */
	public static function enqueue_media_library_staging( mixed $attachment_id, mixed $reason, mixed $delay = self::DEFAULT_STAGING_DELAY ): true|WP_Error {
		return self::enqueue_asset( 'media_library_id', $attachment_id, $reason, self::MODE_RETIRE, max( 0, (int) $delay ) );
	}

	/**
	 * Remove an orphan guard after its new canonical reference is committed.
	 * A failed acknowledgement remains safe: the worker observes the new
	 * reference and removes the guard without deleting the provider object.
	 *
	 * @param mixed $source_value Drive identifier before compatibility normalization.
	 * @return true|WP_Error Whether the guard was removed or a finite failure.
	 */
	public static function acknowledge_google_drive_reference( mixed $source_value ): true|WP_Error {
		$source_value = self::normalize_source_value( 'google_drive', $source_value );
		if ( is_wp_error( $source_value ) ) {
			return $source_value;
		}
		$queue_key = self::queue_key( 'google_drive', $source_value );

		$locked = self::acquire_lock();
		if ( is_wp_error( $locked ) ) {
			return $locked;
		}
		try {
			$queue = self::load_queue();
			if ( is_wp_error( $queue ) ) {
				return $queue;
			}
			if ( ! isset( $queue[ $queue_key ] ) ) {
				return true;
			}
			if ( self::MODE_ORPHAN_GUARD !== $queue[ $queue_key ]['mode'] ) {
				return new WP_Error( 'external_media_cleanup_mode_mismatch', __( 'The provider cleanup entry cannot be acknowledged as a committed replacement.', 'free-library' ) );
			}
			unset( $queue[ $queue_key ] );
			return self::persist_queue( $queue );
		} finally {
			self::release_lock();
		}
	}

	/**
	 * Process one exact Google Drive object.
	 *
	 * @param mixed $source_value Drive identifier before compatibility normalization.
	 * @param mixed $ignore_not_before Whether to bypass only the queued delay.
	 * @return ExternalMediaCleanupResult|WP_Error Status or a finite failure.
	 */
	public static function process_google_drive_id( mixed $source_value, mixed $ignore_not_before = false ): array|WP_Error {
		return self::process_asset( 'google_drive', $source_value, $ignore_not_before );
	}

	/**
	 * Process one exact WordPress attachment.
	 *
	 * @param mixed $attachment_id Attachment identifier before compatibility normalization.
	 * @param mixed $ignore_not_before Whether to bypass only the queued delay.
	 * @return ExternalMediaCleanupResult|WP_Error Status or a finite failure.
	 */
	public static function process_media_library_id( mixed $attachment_id, mixed $ignore_not_before = false ): array|WP_Error {
		return self::process_asset( 'media_library_id', $attachment_id, $ignore_not_before );
	}

	/**
	 * Process a queued asset after its delay and reference audit.
	 *
	 * @param string $provider Fixed asset provider.
	 * @param mixed  $source_value Provider identifier before normalization.
	 * @param mixed  $ignore_not_before Whether to bypass only the queued delay.
	 * @return ExternalMediaCleanupResult|WP_Error Status or a finite failure.
	 */
	private static function process_asset( string $provider, mixed $source_value, mixed $ignore_not_before = false ): array|WP_Error {
		$source_value = self::normalize_source_value( $provider, $source_value );
		if ( is_wp_error( $source_value ) ) {
			return $source_value;
		}
		$queue_key = self::queue_key( $provider, $source_value );

		$queue = self::load_queue();
		if ( is_wp_error( $queue ) ) {
			return $queue;
		}
		if ( ! isset( $queue[ $queue_key ] ) ) {
			return array( 'status' => 'absent' );
		}
		$job = $queue[ $queue_key ];
		// A file that a person has deleted for good is done with (ADR-0199).
		if ( 'google_drive' === $provider && class_exists( 'Free_Library_Stored_Files_Table' ) && Free_Library_Stored_Files_Table::is_gone( 'google_drive', $source_value ) ) {
			$removed = self::remove_job( $queue_key );
			return is_wp_error( $removed ) ? $removed : array( 'status' => 'deleted' );
		}
		if ( ! $ignore_not_before && (int) $job['not_before'] > time() ) {
			return array( 'status' => 'deferred' );
		}

		$references = self::count_all_source_references( $provider, $source_value );
		if ( is_wp_error( $references ) ) {
			self::record_failure( $queue_key, $references );
			self::schedule_retry();
			return $references;
		}

		if ( $references > 0 ) {
			if ( self::MODE_ORPHAN_GUARD === $job['mode'] ) {
				$removed = self::remove_job( $queue_key );
				if ( is_wp_error( $removed ) ) {
					self::schedule_retry();
					return $removed;
				}
				return array(
					'status'     => 'committed',
					'references' => $references,
				);
			}
			return array(
				'status'     => 'referenced',
				'references' => $references,
			);
		}

		// A zero-reference audit is not enough to exclude a concurrent
		// canonical writer that can accept this existing asset ID. Keep the
		// durable intent for a later coordinated execution phase; do not
		// schedule an immediate retry or report a deletion that did not occur.
		return array(
			'status' => 'deferred',
			'reason' => 'reference_write_coordination_required',
		);
	}

	/**
	 * Process a bounded number of queued cleanup entries.
	 *
	 * @param mixed $limit Requested batch size before integer-cast normalization.
	 * @return ExternalMediaCleanupStats Scan counters after this pass.
	 */
	public static function process_pending( mixed $limit = self::DEFAULT_PROCESS_LIMIT ): array {
		$limit = max( 1, min( 100, (int) $limit ) );
		$queue = self::load_queue();
		$stats = array(
			'scanned'    => 0,
			'deleted'    => 0,
			'committed'  => 0,
			'referenced' => 0,
			'deferred'   => 0,
			'failed'     => 0,
			'pending'    => 0,
		);
		if ( is_wp_error( $queue ) ) {
			$stats['failed'] = 1;
			return $stats;
		}

		$scanned_keys = array();
		foreach ( $queue as $queue_key => $job ) {
			if ( $stats['scanned'] >= $limit ) {
				break;
			}
			++$stats['scanned'];
			$scanned_keys[] = $queue_key;
			$result         = self::process_asset( $job['provider'], $job['source_value'] );
			if ( is_wp_error( $result ) ) {
				++$stats['failed'];
				continue;
			}
			$status = (string) $result['status'];
			if ( isset( $stats[ $status ] ) ) {
				++$stats[ $status ];
			} else {
				++$stats['failed'];
			}
		}

		// Managed staging/retirement entries can remain referenced for a long
		// time. Move every surviving scanned entry behind untouched work so a
		// bounded worker cannot starve later queue keys indefinitely.
		$rotated = self::rotate_scanned_jobs( $scanned_keys );
		if ( is_wp_error( $rotated ) ) {
			++$stats['failed'];
		}

		$remaining        = self::load_queue();
		$stats['pending'] = is_array( $remaining ) ? count( $remaining ) : count( $queue );
		if ( $stats['failed'] > 0 ) {
			self::schedule_retry();
		}
		return $stats;
	}

	/**
	 * Schedule the focused cleanup retry if no retry is pending.
	 *
	 * @return bool Whether a retry is already scheduled or was scheduled now.
	 */
	public static function schedule_retry(): bool {
		if ( ! function_exists( 'wp_schedule_single_event' ) ) {
			return false;
		}
		if ( function_exists( 'wp_next_scheduled' ) && wp_next_scheduled( self::RETRY_HOOK ) ) {
			return true;
		}
		return false !== wp_schedule_single_event( time() + self::RETRY_DELAY, self::RETRY_HOOK );
	}

	/**
	 * Queue a Drive cleanup intent with a fixed provider.
	 *
	 * @param mixed  $source_value Drive identifier before compatibility normalization.
	 * @param mixed  $reason Cleanup reason before sanitization.
	 * @param string $mode Cleanup mode.
	 * @param mixed  $delay Delay before integer-cast normalization.
	 * @return true|WP_Error Whether the intent was persisted or a finite failure.
	 */
	private static function enqueue_google_drive( mixed $source_value, mixed $reason, string $mode, mixed $delay ): true|WP_Error {
		return self::enqueue_asset( 'google_drive', $source_value, $reason, $mode, $delay );
	}

	/**
	 * Persist a validated cleanup intent.
	 *
	 * @param string $provider Fixed asset provider.
	 * @param mixed  $source_value Provider identifier before normalization.
	 * @param mixed  $reason Cleanup reason before sanitization.
	 * @param string $mode Cleanup mode.
	 * @param mixed  $delay Delay before integer-cast normalization.
	 * @return true|WP_Error Whether the intent was persisted or a finite failure.
	 */
	private static function enqueue_asset( string $provider, mixed $source_value, mixed $reason, string $mode, mixed $delay ): true|WP_Error {
		$source_value = self::normalize_source_value( $provider, $source_value );
		if ( is_wp_error( $source_value ) ) {
			return $source_value;
		}
		$queue_key = self::queue_key( $provider, $source_value );
		if ( ! in_array( $mode, array( self::MODE_RETIRE, self::MODE_ORPHAN_GUARD ), true ) ) {
			return new WP_Error( 'external_media_cleanup_mode_invalid', __( 'The provider cleanup mode is invalid.', 'free-library' ) );
		}

		$reason = substr( sanitize_key( (string) $reason ), 0, 80 );
		if ( '' === $reason ) {
			$reason = 'unspecified';
		}
		$now = time();

		$locked = self::acquire_lock();
		if ( is_wp_error( $locked ) ) {
			return $locked;
		}
		try {
			$queue = self::load_queue();
			if ( is_wp_error( $queue ) ) {
				return $queue;
			}
			if ( isset( $queue[ $queue_key ] ) ) {
				return $mode === $queue[ $queue_key ]['mode']
					? true
					: new WP_Error( 'external_media_cleanup_mode_conflict', __( 'The provider object already has a different cleanup intent; no media reference was changed.', 'free-library' ) );
			}
			if ( count( $queue ) >= self::MAX_QUEUE_ITEMS ) {
				return new WP_Error( 'external_media_cleanup_queue_full', __( 'The deferred provider cleanup queue is full; no media reference was changed.', 'free-library' ) );
			}

			$queue[ $queue_key ] = array(
				'provider'        => $provider,
				'source_value'    => $source_value,
				'mode'            => $mode,
				'reason'          => $reason,
				'owner_id'        => function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0,
				'created_at'      => $now,
				'not_before'      => $now + max( 0, (int) $delay ),
				'attempts'        => 0,
				'last_attempt_at' => 0,
				'last_error'      => '',
			);
			$persisted           = self::persist_queue( $queue );
			if ( is_wp_error( $persisted ) ) {
				return $persisted;
			}
		} finally {
			self::release_lock();
		}

		self::schedule_retry();
		return true;
	}

	/**
	 * Audit fixed canonical, item, author and retained archive references.
	 *
	 * @param string $provider Validated provider family.
	 * @param string $source_value Validated provider identifier.
	 * @return int|WP_Error Reference count or failed proof.
	 */
	public static function count_all_source_references( string $provider, string $source_value ): int|WP_Error {
		$canonical = self::count_canonical_source_references( $provider, $source_value );
		if ( is_wp_error( $canonical ) ) {
			return $canonical;
		}
		$references = $canonical;
		foreach ( array( 'items', 'authors' ) as $table_family ) {
			$count = self::count_stored_image_references( $provider, $source_value, $table_family );
			if ( is_wp_error( $count ) || $count > PHP_INT_MAX - $references ) {
				return new WP_Error( 'external_media_cleanup_audit_failed', __( 'Provider references could not be verified; cleanup was deferred.', 'free-library' ) );
			}
			$references += $count;
		}
		// Durable subtitle archives are referenced from version metadata, not
		// from a source_value column. A canonical or history version carrying
		// the Drive ID in its subtitle_archive envelope protects the provider
		// object exactly like a direct source reference.
		if ( 'google_drive' === $provider ) {
			$archived = self::count_subtitle_archive_references( $source_value );
			if ( is_wp_error( $archived ) || $archived < 0 || $archived > PHP_INT_MAX - $references ) {
				return new WP_Error( 'external_media_cleanup_audit_failed', __( 'Provider references could not be verified; cleanup was deferred.', 'free-library' ) );
			}
			$references += $archived;
		}
		return $references;
	}
	/**
	 * Count one fixed table family's current stored image-marker references.
	 *
	 * @param string $provider Validated provider family.
	 * @param string $source_value Validated provider identifier.
	 * @param string $table_family Fixed item or author table family.
	 * @return int|WP_Error Reference count or failed schema/query proof.
	 */
	private static function count_stored_image_references( string $provider, string $source_value, string $table_family ): int|WP_Error {
		global $wpdb;
		$failure = new WP_Error( 'external_media_cleanup_audit_failed', __( 'Provider references could not be verified; cleanup was deferred.', 'free-library' ) );
		$markers = array(
			'items'   => array(
				'google_drive'     => array( 'thumbnail_gdrive_id' ),
				'media_library_id' => array( 'thumbnail_id', 'og_thumbnail_id' ),
			),
			'authors' => array(
				'google_drive'     => array( 'photo_gdrive_id' ),
				'media_library_id' => array( 'photo_id', 'og_photo_id' ),
			),
		);
		if ( ! isset( $markers[ $table_family ][ $provider ] ) ) {
			return $failure;
		}

		try {
			$available_markers = Free_Library_Image_Marker_Schema::present_columns( $table_family );
			if ( is_wp_error( $available_markers ) ) {
				return $failure;
			}
			$marker_columns = array_values( array_intersect( $markers[ $table_family ][ $provider ], $available_markers ) );
			if ( empty( $marker_columns ) ) {
				return 0;
			}

			$table             = Free_Library_Database::instance()->get_table_name( $table_family );
			$value_placeholder = 'google_drive' === $provider ? '%s' : '%d';
			$value             = 'google_drive' === $provider ? $source_value : (int) $source_value;
			$predicates        = array_fill( 0, count( $marker_columns ), '%i = ' . $value_placeholder );
			$query             = 'SELECT COUNT(*) FROM %i WHERE (' . implode( ' OR ', $predicates ) . ')';
			$args              = array( $table );
			foreach ( $marker_columns as $marker_column ) {
				$args[] = $marker_column;
				$args[] = $value;
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The table and columns are fixed internal identifiers proven by SHOW COLUMNS; the source uses a typed placeholder.
			$prepared       = $wpdb->prepare( $query, ...$args );
			$database_state = get_object_vars( $wpdb );
			if ( ! is_string( $prepared ) || '' === $prepared || ! array_key_exists( 'last_error', $database_state ) || ! is_string( $database_state['last_error'] ) || '' !== $database_state['last_error'] ) {
				return $failure;
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The count must be fresh after the checked table schema proof.
			$count          = $wpdb->get_var( $prepared );
			$database_state = get_object_vars( $wpdb );
			if ( ! array_key_exists( 'last_error', $database_state ) || ! is_string( $database_state['last_error'] ) || '' !== $database_state['last_error'] ) {
				return $failure;
			}
			if ( is_int( $count ) ) {
				return $count >= 0 ? $count : $failure;
			}
			if ( ! is_string( $count ) || 1 !== preg_match( '/\A(?:0|[1-9][0-9]*)\z/D', $count ) ) {
				return $failure;
			}
			$maximum = (string) PHP_INT_MAX;
			if ( strlen( $count ) > strlen( $maximum ) || ( strlen( $count ) === strlen( $maximum ) && strcmp( $count, $maximum ) > 0 ) ) {
				return $failure;
			}
			return (int) $count;
		} catch ( Throwable $error ) {
			return $failure;
		}
	}
	/**
	 * Count current, retained original and recovery-cover version references.
	 *
	 * Converted subtitles retain their original provider tuple in metadata. It
	 * protects the original after relational retirement. Invalid or non-object JSON
	 * conservatively retains the candidate; this audit never deletes a provider.
	 *
	 * @param string $provider Google Drive or WordPress attachment provider.
	 * @param string $source_value Validated provider identifier.
	 * @return int|WP_Error Reference count or finite failed proof.
	 */
	public static function count_canonical_source_references( string $provider, string $source_value ): int|WP_Error {
		global $wpdb;
		$failure = new WP_Error( 'external_media_cleanup_audit_failed', __( 'Provider references could not be verified; cleanup was deferred.', 'free-library' ) );
		if ( ! in_array( $provider, array( 'google_drive', 'media_library_id' ), true ) ) {
			return $failure;
		}
		$validated = self::normalize_source_value( $provider, $source_value );
		if ( is_wp_error( $validated ) || $validated !== $source_value ) {
			return $failure;
		}
		try {
			// MariaDB can alias adjacent JSON integers above the portable
			// exact range. Uncertain identifier comparisons retain the asset.
			if ( 1 === preg_match( '/\A(?:0|-?[1-9][0-9]*)\z/D', $source_value ) ) {
				$magnitude = ltrim( $source_value, '-' );
				if ( strlen( $magnitude ) > 16 || ( 16 === strlen( $magnitude ) && strcmp( $magnitude, '9007199254740991' ) > 0 ) ) {
					return $failure;
				}
			}
			$table                = Free_Library_Database::instance()->get_table_name( 'item_versions' );
			$numeric_cover_needle = null;
			if ( 'google_drive' === $provider ) {
				$cover_needles = array( array( 'thumbnail_gdrive_id' => $source_value ) );
				if ( 1 === preg_match( '/\A(?:0|-?[1-9][0-9]*)\z/D', $source_value ) ) {
					$numeric_cover_needle = '{"thumbnail_gdrive_id":' . $source_value . '}';
				}
			} else {
				$cover_needles = array(
					array( 'thumbnail_id' => (int) $source_value ),
					array( 'og_thumbnail_id' => (int) $source_value ),
					array( 'thumbnail_id' => $source_value ),
					array( 'og_thumbnail_id' => $source_value ),
				);
			}
			$args = array( $table, $provider, $source_value, $provider, $source_value, $provider, $source_value );
			foreach ( $cover_needles as $needle ) {
				$encoded = wp_json_encode( $needle );
				if ( ! is_string( $encoded ) ) {
					return $failure;
				}
				$args[] = $encoded;
			}
			if ( null !== $numeric_cover_needle ) {
				$args[] = $numeric_cover_needle;
			}
			// Only these fixed recovery envelopes participate; unrelated metadata cannot match.
			$cover_objects = "JSON_ARRAY(JSON_EXTRACT(source_metadata, '$.pdf_replacement.prior_cover'), JSON_EXTRACT(source_metadata, '$.pdf_replacement_history[*].prior_cover'), JSON_EXTRACT(source_metadata, '$.pdf_replacement_history[*].prior_cover_retained'), JSON_EXTRACT(source_metadata, '$.pdf_replacement_history[*].prior_marker.prior_cover'))";
			$cover_sql     = implode( ' OR ', array_fill( 0, count( $args ) - 7, 'JSON_CONTAINS(' . $cover_objects . ', %s)' ) );
			$query         = "SELECT COUNT(*) FROM %i WHERE (source_type = %s AND source_value = %s) OR (source_metadata IS NOT NULL AND source_metadata <> '' AND CASE WHEN JSON_VALID(source_metadata) THEN CASE WHEN JSON_TYPE(source_metadata) = 'OBJECT' THEN ((JSON_UNQUOTE(JSON_EXTRACT(source_metadata, '$.original_source_type')) = %s AND JSON_UNQUOTE(JSON_EXTRACT(source_metadata, '$.original_source_value')) = %s) OR (JSON_UNQUOTE(JSON_EXTRACT(source_metadata, '$.legacy_translation.source_type')) = %s AND JSON_UNQUOTE(JSON_EXTRACT(source_metadata, '$.legacy_translation.source_value')) = %s) OR (" . $cover_sql . ')) ELSE 1 END ELSE 1 END)';
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Composed SQL uses fixed internal expressions only; the table and every source/JSON needle are prepared arguments.
			$prepared = $wpdb->prepare( $query, ...$args );
			if ( ! is_string( $prepared ) || '' === $prepared ) {
				return $failure;
			}
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared canonical-table reference audit requires fresh results; a cached zero is not valid deletion proof.
			$count = $wpdb->get_var( $prepared );
			if ( '' !== ( $wpdb->last_error ?? '' ) || ( ! is_int( $count ) && ! is_string( $count ) ) || 1 !== preg_match( '/\A(?:0|[1-9][0-9]*)\z/D', (string) $count ) || (string) (int) $count !== (string) $count ) {
				return $failure;
			}
			return (int) $count;
		} catch ( Throwable $error ) {
			return $failure;
		}
	}

	/**
	 * Count direct and subtitle-archive references for one Drive object.
	 *
	 * Failed pre-commit archives consult this before compensating so only a
	 * provably unreferenced object can be removed; adopted or foreign sources
	 * are never deleted through this path.
	 *
	 * @param mixed $source_value Candidate Drive identifier before normalization.
	 * @return int|WP_Error Total reference count or a finite error.
	 */
	public static function count_drive_references( mixed $source_value ): int|WP_Error {
		$source_value = self::normalize_source_value( 'google_drive', $source_value );
		if ( is_wp_error( $source_value ) ) {
			return $source_value;
		}
		$references = self::count_all_source_references( 'google_drive', $source_value );
		if ( is_wp_error( $references ) ) {
			return $references;
		}
		return $references;
	}

	/**
	 * Count versions carrying a Drive ID in their server-derived
	 * subtitle_archive envelope. The needle is the exact JSON member encoding
	 * produced by wp_json_encode, so Drive-ID substrings elsewhere cannot match.
	 *
	 * @param string $source_value Validated Drive identifier.
	 * @return int|WP_Error Matching version count, or a finite error.
	 */
	private static function count_subtitle_archive_references( string $source_value ): int|WP_Error {
		global $wpdb;
		try {
			$versions = Free_Library_Database::instance()->get_table_name( 'item_versions' );
		} catch ( Throwable $error ) {
			return new WP_Error( 'external_media_cleanup_audit_failed', __( 'Provider references could not be verified; cleanup was deferred.', 'free-library' ) );
		}
		$esc_like         = method_exists( $wpdb, 'esc_like' ) ? array( $wpdb, 'esc_like' ) : null;
		$original_needle  = '"original_drive_id":"' . $source_value . '"';
		$canonical_needle = '"canonical_drive_id":"' . $source_value . '"';
		$original_like    = '%' . ( $esc_like ? call_user_func( $esc_like, $original_needle ) : $original_needle ) . '%';
		$canonical_like   = '%' . ( $esc_like ? call_user_func( $esc_like, $canonical_needle ) : $canonical_needle ) . '%';
		try {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table identifier is fixed by Free_Library_Database; both needles are LIKE-escaped prepared values.
			$count = $wpdb->get_var(
				$wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Canonical table identifier; both LIKE values are escaped and prepared.
					"SELECT COUNT(*) FROM {$versions} WHERE source_metadata LIKE %s OR source_metadata LIKE %s",
					$original_like,
					$canonical_like
				)
			);
		} catch ( Throwable $error ) {
			return new WP_Error( 'external_media_cleanup_audit_failed', __( 'Provider references could not be verified; cleanup was deferred.', 'free-library' ) );
		}
		if ( false === $count || null === $count || ! is_numeric( $count ) ) {
			return new WP_Error( 'external_media_cleanup_audit_failed', __( 'Provider references could not be verified; cleanup was deferred.', 'free-library' ) );
		}
		return (int) $count;
	}


	/**
	 * Record one failed reference audit and preserve the queued intent.
	 *
	 * @param string   $queue_key Normalized provider-qualified queue key.
	 * @param WP_Error $error Failure from the fresh reference audit.
	 * @return ExternalMediaCleanupQueue|true|WP_Error Current queue, persisted success, or finite failure.
	 */
	private static function record_failure( string $queue_key, WP_Error $error ): array|true|WP_Error {
		$locked = self::acquire_lock();
		if ( is_wp_error( $locked ) ) {
			return $locked;
		}
		try {
			$queue = self::load_queue();
			if ( is_wp_error( $queue ) || ! isset( $queue[ $queue_key ] ) ) {
				return $queue;
			}
			++$queue[ $queue_key ]['attempts'];
			$queue[ $queue_key ]['last_attempt_at'] = time();
			$queue[ $queue_key ]['last_error']      = substr( sanitize_text_field( $error->get_error_message() ), 0, 190 );
			return self::persist_queue( $queue );
		} finally {
			self::release_lock();
		}
	}

	/**
	 * Remove a committed orphan guard from the durable queue.
	 *
	 * @param string $queue_key Normalized provider-qualified queue key.
	 * @return true|WP_Error Whether the postimage was persisted or a finite failure.
	 */
	private static function remove_job( string $queue_key ): true|WP_Error {
		$locked = self::acquire_lock();
		if ( is_wp_error( $locked ) ) {
			return $locked;
		}
		try {
			$queue = self::load_queue();
			if ( is_wp_error( $queue ) ) {
				return $queue;
			}
			if ( ! isset( $queue[ $queue_key ] ) ) {
				return true;
			}
			unset( $queue[ $queue_key ] );
			return self::persist_queue( $queue );
		} finally {
			self::release_lock();
		}
	}

	/**
	 * Move surviving scanned jobs behind entries not yet visited.
	 *
	 * @param array<array-key> $queue_keys Queue keys visited in this pass.
	 * @return true|WP_Error Whether rotation was persisted or a finite failure.
	 */
	private static function rotate_scanned_jobs( array $queue_keys ): true|WP_Error {
		$queue_keys = array_values( array_unique( array_map( 'strval', (array) $queue_keys ) ) );
		if ( ! $queue_keys ) {
			return true;
		}

		$locked = self::acquire_lock();
		if ( is_wp_error( $locked ) ) {
			return $locked;
		}
		try {
			$queue = self::load_queue();
			if ( is_wp_error( $queue ) ) {
				return $queue;
			}
			foreach ( $queue_keys as $queue_key ) {
				if ( ! isset( $queue[ $queue_key ] ) ) {
					continue;
				}
				$job = $queue[ $queue_key ];
				unset( $queue[ $queue_key ] );
				$queue[ $queue_key ] = $job;
			}
			return self::persist_queue( $queue );
		} finally {
			self::release_lock();
		}
	}

	/**
	 * Read and normalize the current cleanup queue.
	 *
	 * @return ExternalMediaCleanupQueue|WP_Error Normalized queue or a finite read failure.
	 */
	private static function load_queue(): array|WP_Error {
		try {
			$raw = get_option( self::QUEUE_OPTION, array() );
		} catch ( Throwable $error ) {
			return new WP_Error( 'external_media_cleanup_queue_unavailable', __( 'The deferred provider cleanup queue could not be read.', 'free-library' ) );
		}
		return self::normalize_queue( $raw );
	}

	/**
	 * Normalize current and legacy queue entries without relaxing malformed state.
	 *
	 * @param mixed $raw Stored option value.
	 * @return ExternalMediaCleanupQueue|WP_Error Normalized queue or invalid-state failure.
	 */
	private static function normalize_queue( mixed $raw ): array|WP_Error {
		if ( ! is_array( $raw ) ) {
			return new WP_Error( 'external_media_cleanup_queue_invalid', __( 'The deferred provider cleanup queue is malformed and was not changed.', 'free-library' ) );
		}

		$queue = array();
		foreach ( $raw as $key => $value ) {
			if ( is_int( $value ) || ( is_string( $value ) && ctype_digit( $value ) ) ) {
				$source_value = self::normalize_source_value( 'google_drive', (string) $key );
				if ( is_wp_error( $source_value ) ) {
					return $source_value;
				}
				$timestamp              = max( 0, (int) $value );
				$queue[ $source_value ] = array(
					'provider'        => 'google_drive',
					'source_value'    => $source_value,
					'mode'            => self::MODE_RETIRE,
					'reason'          => 'legacy_media_storage_migration',
					'owner_id'        => 0,
					'created_at'      => $timestamp,
					'not_before'      => 0,
					'attempts'        => 0,
					'last_attempt_at' => 0,
					'last_error'      => '',
				);
				continue;
			}
			$provider = is_array( $value ) ? (string) ( $value['provider'] ?? '' ) : '';
			if ( ! is_array( $value ) || ! in_array( $provider, array( 'google_drive', 'media_library_id' ), true ) ) {
				return new WP_Error( 'external_media_cleanup_queue_invalid', __( 'The deferred provider cleanup queue is malformed and was not changed.', 'free-library' ) );
			}
			$fallback_value = 'media_library_id' === $provider && 0 === strpos( (string) $key, 'media_library_id:' )
				? substr( (string) $key, strlen( 'media_library_id:' ) )
				: $key;
			$source_value   = self::normalize_source_value( $provider, (string) ( $value['source_value'] ?? $fallback_value ) );
			if ( is_wp_error( $source_value ) ) {
				return $source_value;
			}
			$queue_key = self::queue_key( $provider, $source_value );
			$mode      = (string) ( $value['mode'] ?? '' );
			if ( ! in_array( $mode, array( self::MODE_RETIRE, self::MODE_ORPHAN_GUARD ), true ) ) {
				return new WP_Error( 'external_media_cleanup_queue_invalid', __( 'The deferred provider cleanup queue is malformed and was not changed.', 'free-library' ) );
			}
			if ( isset( $queue[ $queue_key ] ) ) {
				return new WP_Error( 'external_media_cleanup_queue_invalid', __( 'The deferred provider cleanup queue contains duplicate asset identities and was not changed.', 'free-library' ) );
			}
			$queue[ $queue_key ] = array(
				'provider'        => $provider,
				'source_value'    => $source_value,
				'mode'            => $mode,
				'reason'          => substr( sanitize_key( (string) ( $value['reason'] ?? 'unspecified' ) ), 0, 80 ),
				'owner_id'        => max( 0, (int) ( $value['owner_id'] ?? 0 ) ),
				'created_at'      => max( 0, (int) ( $value['created_at'] ?? 0 ) ),
				'not_before'      => max( 0, (int) ( $value['not_before'] ?? 0 ) ),
				'attempts'        => max( 0, (int) ( $value['attempts'] ?? 0 ) ),
				'last_attempt_at' => max( 0, (int) ( $value['last_attempt_at'] ?? 0 ) ),
				'last_error'      => substr( sanitize_text_field( (string) ( $value['last_error'] ?? '' ) ), 0, 190 ),
			);
		}
		return $queue;
	}

	/**
	 * Persist a normalized queue and verify its exact stored postimage.
	 *
	 * @param array<array-key,ExternalMediaCleanupQueueEntry> $queue Queue postimage candidate.
	 * @return true|WP_Error Verified success or a finite persistence failure.
	 */
	private static function persist_queue( array $queue ): true|WP_Error {
		$queue = self::normalize_queue( $queue );
		if ( is_wp_error( $queue ) ) {
			return $queue;
		}
		try {
			update_option( self::QUEUE_OPTION, $queue, false );
			$stored = self::load_queue();
		} catch ( Throwable $error ) {
			return new WP_Error( 'external_media_cleanup_queue_write_failed', __( 'The deferred provider cleanup queue could not be saved.', 'free-library' ) );
		}
		if ( is_wp_error( $stored ) || $stored !== $queue ) {
			return new WP_Error( 'external_media_cleanup_queue_write_failed', __( 'The deferred provider cleanup queue could not be verified.', 'free-library' ) );
		}
		// update_option() returns false for an unchanged value; the exact
		// post-read is authoritative for both unchanged and ambiguous writes.
		return true;
	}

	/**
	 * Normalize a provider ID without narrowing historical input casting.
	 *
	 * @param string $provider Provider family.
	 * @param mixed  $source_value Candidate provider ID.
	 * @return string|WP_Error Canonical provider ID or invalid-input failure.
	 */
	private static function normalize_source_value( string $provider, mixed $source_value ): string|WP_Error {
		if ( 'media_library_id' === $provider ) {
			$attachment_id = (int) $source_value;
			if ( 1 > $attachment_id || trim( (string) $source_value ) !== (string) $attachment_id ) {
				return new WP_Error( 'external_media_cleanup_source_invalid', __( 'The provider cleanup reference is invalid.', 'free-library' ) );
			}
			return (string) $attachment_id;
		}
		if ( 'google_drive' !== $provider ) {
			return new WP_Error( 'external_media_cleanup_source_invalid', __( 'The provider cleanup reference is invalid.', 'free-library' ) );
		}
		$source_value = trim( (string) $source_value );
		if ( '' === $source_value || strlen( $source_value ) > 255 || ! preg_match( '/^[A-Za-z0-9._-]+$/', $source_value ) ) {
			return new WP_Error( 'external_media_cleanup_source_invalid', __( 'The provider cleanup reference is invalid.', 'free-library' ) );
		}
		return $source_value;
	}

	/**
	 * Build the stable option key for one normalized provider ID.
	 *
	 * @param string $provider Provider family.
	 * @param string $source_value Canonical provider ID.
	 * @return string Queue option key.
	 */
	private static function queue_key( string $provider, string $source_value ): string {
		return 'google_drive' === $provider
			? (string) $source_value
			: 'media_library_id:' . (string) $source_value;
	}

	/**
	 * Scope an advisory lock name to this installation.
	 *
	 * GET_LOCK names are server-wide, so two installations sharing one
	 * MySQL server (including dev and production) must not collide. The
	 * inputs match the existing settings-lock key algorithm.
	 *
	 * @param string $name Stable logical lock name.
	 * @return string Bounded installation-scoped lock name.
	 */
	public static function scoped_lock_name( string $name ): string {
		global $wpdb;
		$scope = ( defined( 'DB_NAME' ) ? (string) DB_NAME : '' )
			. '|' . ( is_object( $wpdb ) ? (string) ( $wpdb->prefix ?? '' ) : '' )
			. '|' . ( function_exists( 'get_current_blog_id' ) ? (string) get_current_blog_id() : '0' );
		return $name . '_' . substr( hash( 'sha256', $scope ), 0, 12 );
	}

	/**
	 * Acquire the bounded queue mutation lock.
	 *
	 * @return true|WP_Error Acquired lock or a finite busy failure.
	 */
	private static function acquire_lock(): true|WP_Error {
		global $wpdb;
		try {
			$locked = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', self::scoped_lock_name( self::LOCK_NAME ), 2 ) );
		} catch ( Throwable $error ) {
			$locked = null;
		}
		return '1' === (string) $locked
			? true
			: new WP_Error( 'external_media_cleanup_queue_busy', __( 'The deferred provider cleanup queue is busy. Please retry.', 'free-library' ) );
	}

	/** Release the queue mutation lock, relying on connection close after errors. */
	private static function release_lock(): void {
		global $wpdb;
		try {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', self::scoped_lock_name( self::LOCK_NAME ) ) );
		} catch ( Throwable $error ) {
			// MySQL releases named locks when the connection closes.
			return;
		}
	}
}

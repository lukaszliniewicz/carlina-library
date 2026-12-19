<?php
/**
 * Generated periodical-cover ownership and durable reconciliation.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Durable, policy-safe aggregate covers for periodical parent records.
 *
 * A collage may copy pixels only from direct issue children that pass every
 * anonymous item-index gate except the expected subsidiary-type gate. A valid
 * internal marker distinguishes generated covers from editor-supplied covers;
 * any manual cover always wins.
 *
 * @phpstan-type Source array{item_id:int,reference:string,full_path:string,sha256:string}
 * @phpstan-type QueueJob array{parent_id:int,job_id:string,reason:string,attempts:int,terminal:bool,queued_at:string,queued_at_ts:int,last_error:string}
 */
final class Free_Library_Periodical_Cover_Collage {

	const PROVENANCE_KEY                = 'periodical_cover_collage_v1';
	const CRON_HOOK                     = 'free_library_process_periodical_cover_collages';
	const QUEUE_OPTION                  = 'free_library_periodical_cover_collage_queue';
	const PROCESS_LOCK_NAME             = 'free_library_periodical_cover_collage_processor_v1';
	const LEGACY_PROCESS_LOCK_TRANSIENT = 'free_library_periodical_cover_collage_process_lock';
	const QUEUE_LOCK_NAME               = 'free_library_periodical_cover_collage_queue_v1';
	const MAX_COVERS                    = 4;
	const MAX_ATTEMPTS                  = 3;
	const MAX_SOURCE_BYTES              = 20971520;
	const MAX_SOURCE_PIXELS             = 20000000;
	const DEFAULT_BATCH_SIZE            = 5;
	const DEFAULT_TIME_BUDGET           = 30;

	/**
	 * Content hashes already computed in this request, keyed by path identity.
	 *
	 * @var array<string,string>
	 */
	private static array $source_hash_cache = array();

	/**
	 * Register only the bounded asynchronous processor.
	 *
	 * @return void
	 */
	public static function register_hooks(): void {
		add_action( 'free_library_process_periodical_cover_collages', array( __CLASS__, 'handle_scheduled_queue' ) );
	}

	/**
	 * Run the existing bounded scheduled processor.
	 *
	 * @return void
	 */
	public static function handle_scheduled_queue(): void {
		self::process_queue();
	}

	/**
	 * Clear the scheduled event and retired process-lock transient.
	 *
	 * @return void
	 */
	public static function clear_scheduled_jobs(): void {
		wp_clear_scheduled_hook( self::CRON_HOOK );
		delete_transient( self::LEGACY_PROCESS_LOCK_TRANSIENT );
	}

	/**
	 * Queue a parent for deterministic reconciliation.
	 *
	 * @param mixed $parent_id Raw parent identifier, cast before use.
	 * @param mixed $reason    Raw queue reason, normalized before storage.
	 * @return true|WP_Error
	 */
	public static function queue_parent( mixed $parent_id, mixed $reason = 'issue_changed' ): true|WP_Error {
		$parent_id = (int) $parent_id;
		if ( $parent_id < 1 ) {
			return true;
		}
		$is_periodical = self::item_has_type_result( $parent_id, 'periodical' );
		if ( is_wp_error( $is_periodical ) ) {
			return $is_periodical;
		}
		if ( ! $is_periodical ) {
			return true;
		}

		$locked = self::acquire_queue_lock();
		if ( is_wp_error( $locked ) ) {
			return $locked;
		}
		try {
			$queue               = self::get_queue();
			$queue[ $parent_id ] = array(
				'parent_id'    => $parent_id,
				'job_id'       => self::new_job_id(),
				'reason'       => sanitize_key( $reason ? $reason : 'issue_changed' ),
				'attempts'     => 0,
				'terminal'     => false,
				'queued_at'    => current_time( 'mysql' ),
				'queued_at_ts' => time(),
				'last_error'   => '',
			);
			$saved               = self::save_queue( $queue );
			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
		} finally {
			self::release_queue_lock();
		}

		self::schedule_queue_processing();
		return true;
	}

	/**
	 * Queue the current parent of a child after its cover derivative commits.
	 *
	 * @param mixed $item_id Raw child identifier, cast before use.
	 * @param mixed $reason  Raw queue reason, normalized before storage.
	 * @return true|WP_Error
	 */
	public static function queue_parent_for_child( mixed $item_id, mixed $reason = 'issue_cover_ready' ): true|WP_Error {
		global $wpdb;
		$items     = self::items_table();
		$parent_id = $wpdb->get_var(
			$wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Canonical table identifier; item ID remains prepared.
				"SELECT parent_id FROM {$items} WHERE id = %d",
				(int) $item_id
			)
		);
		if ( ! empty( $wpdb->last_error ) ) {
			return new WP_Error( 'periodical_cover_parent_query_failed', 'The periodical parent could not be resolved.' );
		}
		return self::queue_parent( (int) $parent_id, $reason );
	}

	/**
	 * Run after a successful ordinary or internal item write.
	 *
	 * @param mixed $item_id       Saved item identifier, cast before use.
	 * @param mixed $previous_item Raw pre-write row when updating.
	 * @return true|object
	 */
	public static function after_item_saved( mixed $item_id, mixed $previous_item = null ): true|object {
		$current = self::load_item( (int) $item_id );
		if ( is_wp_error( $current ) || ! $current ) {
			return $current ? $current : true;
		}

		$old_marker = $previous_item ? self::managed_marker( $previous_item ) : null;
		$new_marker = self::managed_marker( $current );
		if ( $old_marker && ( ! $new_marker || ! hash_equals( (string) $old_marker['fingerprint'], (string) $new_marker['fingerprint'] ) ) ) {
			try {
				self::delete_marker_files_if_detached( $old_marker, $current );
			} catch ( Throwable $error ) {
                // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Fixed optional cleanup diagnostic; independent parent dispatch continues.
				error_log( 'Free Library periodical collage cleanup deferred.' );
			}
		}

		$targets = array();
		if ( $previous_item && (int) ( $previous_item->parent_id ?? 0 ) > 0 ) {
			$targets[ (int) $previous_item->parent_id ] = 'issue_reassigned';
		}
		if ( (int) ( $current->parent_id ?? 0 ) > 0 ) {
			$targets[ (int) $current->parent_id ] = 'issue_saved';
		}
		try {
			if ( self::item_has_type( (int) $item_id, 'periodical' ) ) {
				$targets[ (int) $item_id ] = 'periodical_saved';
			}
		} catch ( Throwable $error ) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Type uncertainty must not skip known old/new parent targets.
			error_log( 'Free Library periodical cover target lookup deferred.' );
		}
		foreach ( $targets as $parent_id => $reason ) {
			try {
				$queued = self::queue_parent( $parent_id, $reason );
				if ( is_wp_error( $queued ) ) {
                    // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Fixed optional queue diagnostic without provider details.
					error_log( 'Free Library periodical cover queue deferred.' );
				}
			} catch ( Throwable $error ) {
                // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- One parent failure cannot skip another independent target.
				error_log( 'Free Library periodical cover queue deferred.' );
			}
		}
		return true;
	}

	/**
	 * Return only verified generated references for post-commit deletion.
	 *
	 * @param mixed $item Raw item row.
	 * @return list<string>
	 */
	public static function deleted_item_references( mixed $item ): array {
		$marker = self::managed_marker( $item );
		if ( ! $marker ) {
			return array();
		}
		return array_values(
			array_unique(
				array_filter(
					array(
						(string) $marker['thumbnail_path'],
						(string) $marker['og_image_path'],
					)
				)
			)
		);
	}

	/**
	 * Delete generated references only after their owning item commit.
	 *
	 * @param array<array-key, mixed> $references Raw generated-file references.
	 * @return void
	 */
	public static function cleanup_deleted_item_references( array $references ): void {
		self::delete_references( $references );
	}

	/**
	 * Sanitize the internal marker at the generic item-writer boundary.
	 * Caller-supplied provenance is always discarded; an existing verified
	 * marker survives only when the cover tuple itself was not changed.
	 *
	 * @param array<array-key, mixed> $payload        Submitted item fields.
	 * @param mixed                   $existing_item  Existing raw item row.
	 * @param mixed                   $cover_changed  Existing cover-change decision.
	 * @return mixed Existing raw value or the JSON encoder result.
	 */
	public static function prepare_extra_data_json( array $payload, mixed $existing_item, mixed $cover_changed ): mixed {
		$submitted = array_key_exists( 'extra_data', $payload );
		if ( ! $submitted && ! $cover_changed ) {
			return $existing_item ? ( $existing_item->extra_data ?? null ) : null;
		}

		$existing_extra_data = $existing_item ? ( $existing_item->extra_data ?? '' ) : '';
		$value               = $submitted ? $payload['extra_data'] : self::decode_extra_data( $existing_extra_data );
		if ( ! is_array( $value ) ) {
			// A non-object legacy value cannot contain trusted provenance.
			return wp_json_encode( $value );
		}
		unset( $value[ self::PROVENANCE_KEY ] );
		$existing_marker = $existing_item ? self::managed_marker( $existing_item ) : null;
		if ( $existing_marker && ! $cover_changed ) {
			$value[ self::PROVENANCE_KEY ] = $existing_marker;
		}
		return wp_json_encode( $value );
	}

	/**
	 * Whether a submitted cover tuple differs from the locked existing row.
	 *
	 * @param array<array-key, mixed> $payload       Submitted item fields.
	 * @param mixed                   $existing_item Existing raw item row.
	 * @return bool
	 */
	public static function cover_claim_changed( array $payload, mixed $existing_item ): bool {
		if ( ! $existing_item ) {
			foreach ( array( 'thumbnail_path', 'thumbnail_gdrive_id', 'item_image_gdrive_id' ) as $key ) {
				if ( array_key_exists( $key, $payload ) && '' !== trim( (string) $payload[ $key ] ) ) {
					return true;
				}
			}
			foreach ( array( 'thumbnail_id', 'item_image_id', 'og_thumbnail_id', 'item_og_image_id' ) as $key ) {
				if ( array_key_exists( $key, $payload ) && 0 !== (int) $payload[ $key ] ) {
					return true;
				}
			}
			return false;
		}

		$comparisons = array(
			'thumbnail_path'       => (string) ( $existing_item->thumbnail_path ?? '' ),
			'thumbnail_id'         => (int) ( $existing_item->thumbnail_id ?? 0 ),
			'item_image_id'        => (int) ( $existing_item->thumbnail_id ?? 0 ),
			'thumbnail_gdrive_id'  => (string) ( $existing_item->thumbnail_gdrive_id ?? '' ),
			'item_image_gdrive_id' => (string) ( $existing_item->thumbnail_gdrive_id ?? '' ),
			'og_thumbnail_id'      => (int) ( $existing_item->og_thumbnail_id ?? 0 ),
			'item_og_image_id'     => (int) ( $existing_item->og_thumbnail_id ?? 0 ),
		);
		foreach ( $comparisons as $key => $current ) {
			if ( ! array_key_exists( $key, $payload ) ) {
				continue;
			}
			$candidate = is_int( $current ) ? (int) $payload[ $key ] : sanitize_text_field( (string) $payload[ $key ] );
			if ( $candidate !== $current ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Queue every periodical parent; intended for explicit CLI backfill.
	 *
	 * @param mixed $reason Raw queue reason, normalized before storage.
	 * @return WP_Error|array{periodicals: int, queued: int, errors: list<array{parent_id: int, code: int|string}>}
	 */
	public static function queue_all_periodicals( mixed $reason = 'explicit_backfill' ): array|WP_Error {
		$ids = self::periodical_ids();
		if ( is_wp_error( $ids ) ) {
			return $ids;
		}
		$queued = 0;
		$errors = array();
		foreach ( $ids as $id ) {
			try {
				$result = self::queue_parent( $id, $reason );
			} catch ( Throwable $error ) {
				$errors[] = array(
					'parent_id' => (int) $id,
					'code'      => 'periodical_cover_queue_exception',
				);
				continue;
			}
			if ( is_wp_error( $result ) ) {
				$errors[] = array(
					'parent_id' => (int) $id,
					'code'      => $result->get_error_code(),
				);
			} else {
				++$queued;
			}
		}
		return array(
			'periodicals' => count( $ids ),
			'queued'      => $queued,
			'errors'      => $errors,
		);
	}

	/**
	 * Read-only status report for an explicit preflight or verify command.
	 *
	 * @return WP_Error|array{
	 *     periodicals: int,
	 *     counts: array{current: int, missing: int, stale: int, manual: int, empty: int, error: int},
	 *     queue: array{total: int, processable: int, terminal: int, invalid: int},
	 *     parents: list<array{parent_id: int, status: 'current'|'missing'|'stale'|'manual'|'empty'|'error', covers: int, code: int|string}>
	 * }
	 */
	public static function audit_all_periodicals(): array|WP_Error {
		$ids = self::periodical_ids();
		if ( is_wp_error( $ids ) ) {
			return $ids;
		}
		$counts  = array(
			'current' => 0,
			'missing' => 0,
			'stale'   => 0,
			'manual'  => 0,
			'empty'   => 0,
			'error'   => 0,
		);
		$parents = array();
		foreach ( $ids as $id ) {
			$inspection = self::inspect_parent( $id );
			$status     = is_wp_error( $inspection ) ? 'error' : (string) $inspection['status'];
			++$counts[ $status ];
			$parents[] = array(
				'parent_id' => (int) $id,
				'status'    => $status,
				'covers'    => is_wp_error( $inspection ) ? 0 : (int) $inspection['covers'],
				'code'      => is_wp_error( $inspection ) ? $inspection->get_error_code() : '',
			);
		}
		$queue        = self::get_queue();
		$queue_counts = array(
			'total'       => count( $queue ),
			'processable' => 0,
			'terminal'    => 0,
			'invalid'     => 0,
		);
		foreach ( $queue as $key => $raw_job ) {
			$job = self::admit_queue_job( $key, $raw_job );
			if ( null === $job ) {
				++$queue_counts['invalid'];
				continue;
			}
			if ( $job['terminal'] ) {
				++$queue_counts['terminal'];
			} else {
				++$queue_counts['processable'];
			}
		}
		return array(
			'periodicals' => count( $ids ),
			'counts'      => $counts,
			'queue'       => $queue_counts,
			'parents'     => $parents,
		);
	}

	/**
	 * Best-effort scheduling; the durable queue remains authoritative.
	 *
	 * @param mixed $delay Raw scheduling delay, cast before use.
	 * @return void
	 */
	public static function schedule_queue_processing( mixed $delay = 30 ): void {
		if ( ! self::queue_has_work( self::get_queue() ) || ! function_exists( 'wp_schedule_single_event' ) ) {
			return;
		}
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_single_event( time() + max( 0, (int) $delay ), self::CRON_HOOK );
		}
	}

	/**
	 * Process a bounded queue batch.
	 *
	 * @param mixed $limit       Raw batch limit, cast before use.
	 * @param mixed $time_budget Raw time budget, cast before use.
	 * @return array{processed: int, success: int, failed: int, skipped: int, remaining: int, terminal: int, locked: bool, time_budget_hit: bool}
	 */
	public static function process_queue( mixed $limit = null, mixed $time_budget = null ): array {
		$limit        = max( 1, (int) ( $limit ? $limit : self::DEFAULT_BATCH_SIZE ) );
		$time_budget  = max( 5, (int) ( $time_budget ? $time_budget : self::DEFAULT_TIME_BUDGET ) );
		$stats        = array(
			'processed'       => 0,
			'success'         => 0,
			'failed'          => 0,
			'skipped'         => 0,
			'remaining'       => 0,
			'terminal'        => 0,
			'locked'          => false,
			'time_budget_hit' => false,
		);
		$process_lock = self::acquire_process_lock();
		if ( is_wp_error( $process_lock ) ) {
			$stats['locked']    = true;
			$stats['remaining'] = count( self::get_queue() );
			self::schedule_queue_processing( 60 );
			return $stats;
		}
		$started = microtime( true );
		try {
			$jobs = array();
			foreach ( self::get_queue() as $key => $raw_job ) {
				$job = self::admit_queue_job( $key, $raw_job );
				if ( null === $job ) {
					++$stats['skipped'];
					continue;
				}
				$jobs[] = $job;
			}
			usort(
				$jobs,
				static function ( $left, $right ) {
					return $left['queued_at_ts'] <=> $right['queued_at_ts'];
				}
			);
			foreach ( $jobs as $job ) {
				if ( $stats['processed'] >= $limit ) {
					break;
				}
				if ( microtime( true ) - $started >= $time_budget ) {
					$stats['time_budget_hit'] = true;
					break;
				}
				if ( $job['terminal'] ) {
					++$stats['skipped'];
					continue;
				}
				if ( ! self::job_is_current( $job ) ) {
					++$stats['skipped'];
					continue;
				}
				$result = self::reconcile_parent( $job['parent_id'] );
				if ( is_wp_error( $result ) && 'free_library_item_storage_busy' === $result->get_error_code() ) {
					// Contention is not a failed generation attempt. Leave the
					// exact job untouched so a later worker can retry it.
					++$stats['skipped'];
					continue;
				}
				++$stats['processed'];
				$checkpoint = self::checkpoint_job( $job, $result );
				if ( is_wp_error( $checkpoint ) || 'failed' === $checkpoint || 'terminal' === $checkpoint ) {
					++$stats['failed'];
				} elseif ( 'success' === $checkpoint ) {
					++$stats['success'];
				} else {
					++$stats['skipped'];
				}
			}
		} finally {
			self::release_process_lock();
		}
		$queue              = self::get_queue();
		$stats['remaining'] = count( $queue );
		foreach ( $queue as $key => $raw_job ) {
			$job = self::admit_queue_job( $key, $raw_job );
			if ( null !== $job && $job['terminal'] ) {
				++$stats['terminal'];
			}
		}
		if ( self::queue_has_work( $queue ) ) {
			self::schedule_queue_processing();
		}
		return $stats;
	}

	/**
	 * Reconcile one periodical under the shared per-item storage lock.
	 *
	 * @param mixed $parent_id Raw parent identifier, cast before use.
	 * @return WP_Error|array{status: 'skipped'|'manual'|'empty'|'detached'}|array{status: 'current', fingerprint: string}|array{status: 'generated', fingerprint: string, covers: int}
	 */
	public static function reconcile_parent( mixed $parent_id ): array|WP_Error {
		$parent_id = (int) $parent_id;
		if ( $parent_id < 1 ) {
			return new WP_Error( 'periodical_cover_parent_invalid', 'A valid periodical parent is required.' );
		}
		$lock = Free_Library_Media_Storage_Migration::acquire_item_storage_lock( $parent_id );
		if ( is_wp_error( $lock ) ) {
			return $lock;
		}
		try {
			return self::reconcile_parent_locked( $parent_id );
		} finally {
			Free_Library_Media_Storage_Migration::release_item_storage_lock( $parent_id );
		}
	}

	/**
	 * Deterministically choose no more than four chronological sources.
	 *
	 * @template TValue
	 * @param array<array-key,TValue> $sources Ordered caller-owned values.
	 * @return list<TValue> Selected values without changing their contents.
	 */
	public static function select_representative_sources( array $sources ): array {
		$count = count( $sources );
		if ( $count <= self::MAX_COVERS ) {
			return array_values( $sources );
		}
		$last     = $count - 1;
		$indexes  = array( 0, (int) round( $last / 3 ), (int) round( 2 * $last / 3 ), $last );
		$selected = array();
		foreach ( array_values( array_unique( $indexes ) ) as $index ) {
			if ( isset( $sources[ $index ] ) ) {
				$selected[] = $sources[ $index ];
			}
		}
		return array_slice( $selected, 0, self::MAX_COVERS );
	}

	/**
	 * Return the fixed 1–4 panel geometry used by both output profiles.
	 *
	 * @param mixed $count Raw count before the existing integer clamp.
	 * @param mixed $width Raw width before the existing integer clamp.
	 * @param mixed $height Raw height before the existing integer clamp.
	 * @return list<array{int,int,int,int}> X, Y, width and height cells.
	 */
	public static function layout_cells( mixed $count, mixed $width = 1200, mixed $height = 1600 ): array {
		$count        = max( 1, min( self::MAX_COVERS, (int) $count ) );
		$width        = max( 120, (int) $width );
		$height       = max( 160, (int) $height );
		$margin       = max( 10, (int) round( $width * 0.04 ) );
		$gutter       = max( 6, (int) round( $width * 0.024 ) );
		$inner_width  = $width - 2 * $margin;
		$inner_height = $height - 2 * $margin;
		if ( 1 === $count ) {
			return array( array( $margin, $margin, $inner_width, $inner_height ) );
		}
		if ( 2 === $count ) {
			$cell_height = (int) floor( ( $inner_height - $gutter ) / 2 );
			return array(
				array( $margin, $margin, $inner_width, $cell_height ),
				array( $margin, $margin + $cell_height + $gutter, $inner_width, $inner_height - $cell_height - $gutter ),
			);
		}
		$half_width = (int) floor( ( $inner_width - $gutter ) / 2 );
		if ( 3 === $count ) {
			$top_height    = (int) floor( ( $inner_height - $gutter ) * 0.54 );
			$bottom_height = $inner_height - $top_height - $gutter;
			return array(
				array( $margin, $margin, $inner_width, $top_height ),
				array( $margin, $margin + $top_height + $gutter, $half_width, $bottom_height ),
				array( $margin + $half_width + $gutter, $margin + $top_height + $gutter, $inner_width - $half_width - $gutter, $bottom_height ),
			);
		}
		$half_height = (int) floor( ( $inner_height - $gutter ) / 2 );
		return array(
			array( $margin, $margin, $half_width, $half_height ),
			array( $margin + $half_width + $gutter, $margin, $inner_width - $half_width - $gutter, $half_height ),
			array( $margin, $margin + $half_height + $gutter, $half_width, $inner_height - $half_height - $gutter ),
			array( $margin + $half_width + $gutter, $margin + $half_height + $gutter, $inner_width - $half_width - $gutter, $inner_height - $half_height - $gutter ),
		);
	}

	/**
	 * Reconcile a parent after acquiring its per-item storage lock.
	 *
	 * @param int $parent_id Current parent identifier.
	 * @return WP_Error|array{status: 'skipped'|'manual'|'empty'|'detached'}|array{status: 'current', fingerprint: string}|array{status: 'generated', fingerprint: string, covers: int}
	 */
	private static function reconcile_parent_locked( int $parent_id ): array|WP_Error {
		$parent = self::load_item( $parent_id );
		if ( is_wp_error( $parent ) ) {
			return $parent;
		}
		if ( ! $parent ) {
			return array( 'status' => 'skipped' );
		}
		$is_periodical = self::item_has_type_result( $parent_id, 'periodical' );
		if ( is_wp_error( $is_periodical ) ) {
			return $is_periodical;
		}
		if ( ! $is_periodical ) {
			return array( 'status' => 'skipped' );
		}
		$marker = self::managed_marker( $parent );
		if ( self::item_has_cover( $parent ) && ! $marker ) {
			return array( 'status' => 'manual' );
		}

		$sources = self::eligible_issue_sources( $parent_id );
		if ( is_wp_error( $sources ) ) {
			return $sources;
		}
		$selected = self::with_source_hashes( self::select_representative_sources( $sources ) );
		if ( empty( $selected ) ) {
			return $marker ? self::detach_managed_cover( $parent, $marker ) : array( 'status' => 'empty' );
		}
		$fingerprint = self::source_fingerprint( $parent_id, $selected );
		if ( $marker && hash_equals( $marker['fingerprint'], $fingerprint ) && self::marker_files_exist( $marker ) ) {
			return array(
				'status'      => 'current',
				'fingerprint' => $fingerprint,
			);
		}

		$rendered = self::render_profiles( $selected );
		if ( is_wp_error( $rendered ) ) {
			return $rendered;
		}
		$storage  = new Free_Library_Local_Storage();
		$uploaded = array();
		try {
			$reprobe = self::eligible_issue_sources( $parent_id );
			if ( is_wp_error( $reprobe ) ) {
				return $reprobe;
			}
			$reselected = self::with_source_hashes( self::select_representative_sources( $reprobe ) );
			if ( ! hash_equals( $fingerprint, self::source_fingerprint( $parent_id, $reselected ) ) ) {
				return new WP_Error( 'periodical_cover_sources_changed', 'Issue covers changed while the periodical collage was being rendered.' );
			}

			$folder     = $storage->get_item_folder_path( $parent_id, (string) $parent->title, (string) ( $parent->item_author ?? '' ), 'periodical' );
			$prefix     = 'periodical-collage-' . substr( $fingerprint, 0, 16 );
			$visibility = 'private' === (string) ( $parent->visibility ?? 'public' ) ? 'private' : 'public';
			$thumb      = $storage->upload_file(
				array(
					'name'     => $prefix . '-thumb.jpg',
					'tmp_name' => $rendered['thumbnail'],
					'type'     => 'image/jpeg',
				),
				$folder,
				$prefix . '-thumb.jpg',
				$visibility
			);
			if ( is_wp_error( $thumb ) ) {
				return $thumb;
			}
			$uploaded[] = $thumb;
			$og         = $storage->upload_file(
				array(
					'name'     => $prefix . '-og.jpg',
					'tmp_name' => $rendered['og'],
					'type'     => 'image/jpeg',
				),
				$folder,
				$prefix . '-og.jpg',
				$visibility
			);
			if ( is_wp_error( $og ) ) {
				$storage->delete_file( $thumb );
				return $og;
			}
			$uploaded[] = $og;

			$fresh_parent = self::load_item( $parent_id );
			if ( is_wp_error( $fresh_parent ) ) {
				return $fresh_parent;
			}
			$fresh_marker = $fresh_parent ? self::managed_marker( $fresh_parent ) : null;
			if (
				! $fresh_parent
				|| self::item_snapshot( $fresh_parent ) !== self::item_snapshot( $parent )
				|| ( self::item_has_cover( $fresh_parent ) && ! $fresh_marker )
			) {
				self::delete_references( $uploaded );
				$uploaded = array();
				return new WP_Error( 'periodical_cover_parent_changed', 'The periodical changed while its collage was being generated.' );
			}
			$final_sources = self::eligible_issue_sources( $parent_id );
			if ( is_wp_error( $final_sources ) || ! hash_equals( $fingerprint, self::source_fingerprint( $parent_id, self::with_source_hashes( self::select_representative_sources( $final_sources ) ) ) ) ) {
				self::delete_references( $uploaded );
				$uploaded = array();
				return is_wp_error( $final_sources ) ? $final_sources : new WP_Error( 'periodical_cover_sources_changed', 'Issue covers changed before the periodical collage could be attached.' );
			}

			$selected_marker = array_map(
				static function ( $source ) {
					return array(
						'item_id' => (int) $source['item_id'],
						'sha256'  => (string) $source['sha256'],
					);
				},
				$selected
			);
			$extra           = self::decode_extra_data( $fresh_parent->extra_data ?? '' );
			unset( $extra['cover_derivatives'], $extra['item_pdf_cover_v1'] );
			$extra[ self::PROVENANCE_KEY ] = array(
				'schema_version' => 1,
				'parent_id'      => $parent_id,
				'fingerprint'    => $fingerprint,
				'thumbnail_path' => $thumb,
				'og_image_path'  => $og,
				'selected'       => $selected_marker,
				'generated_at'   => current_time( 'mysql' ),
			);
			$encoded                       = wp_json_encode( $extra );
			global $wpdb;
			// Canonical persistence leaves retained manual markers to explicit conversion.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- This required current-parent write uses wpdb's prepared update; the exact tuple is read back below.
			$updated  = $wpdb->update(
				self::items_table(),
				array(
					'thumbnail_path'   => $thumb,
					'og_image_path'    => $og,
					'extra_data'       => $encoded,
					'date_modified'    => current_time( 'mysql' ),
					// Advance the optimistic revision so a form loaded before
					// this background cover write gets a revision conflict
					// instead of a misleading cover-path refusal.
					'content_revision' => max( 1, (int) ( $fresh_parent->content_revision ?? 0 ) + 1 ),
				),
				array( 'id' => $parent_id ),
				array( '%s', '%s', '%s', '%s', '%d' ),
				array( '%d' )
			);
			$observed = self::load_item( $parent_id );
			if (
				false === $updated
				|| is_wp_error( $observed )
				|| ! $observed
				|| ! hash_equals( (string) $thumb, (string) $observed->thumbnail_path )
				|| ! hash_equals( (string) $og, (string) $observed->og_image_path )
				|| ! hash_equals( (string) $encoded, (string) $observed->extra_data )
			) {
				// Commit state may be ambiguous; retain generated files rather
				// than risk deleting a path that the item now references.
				$uploaded = array();
				return new WP_Error( 'periodical_cover_commit_unverified', 'The periodical collage attachment could not be verified.' );
			}
			$uploaded = array();
			if ( $marker ) {
				self::delete_marker_files_if_detached( $marker, $observed );
			}
			free_library_bump_public_cache_version();
			return array(
				'status'      => 'generated',
				'fingerprint' => $fingerprint,
				'covers'      => count( $selected ),
			);
		} finally {
			foreach ( $rendered as $temp_path ) {
				if ( file_exists( $temp_path ) ) {
					@unlink( $temp_path );
				}
			}
			if ( $uploaded ) {
				self::delete_references( $uploaded );
			}
		}
	}

	/**
	 * Inspect one parent without changing it.
	 *
	 * @param int $parent_id Current parent identifier.
	 * @return WP_Error|array{status: 'error'|'manual'|'stale'|'empty'|'missing'|'current', covers: int}
	 */
	private static function inspect_parent( int $parent_id ): array|WP_Error {
		$parent = self::load_item( $parent_id );
		if ( is_wp_error( $parent ) ) {
			return $parent;
		}
		if ( ! $parent ) {
			return array(
				'status' => 'error',
				'covers' => 0,
			);
		}
		$marker = self::managed_marker( $parent );
		if ( self::item_has_cover( $parent ) && ! $marker ) {
			return array(
				'status' => 'manual',
				'covers' => 0,
			);
		}
		$sources = self::eligible_issue_sources( $parent_id );
		if ( is_wp_error( $sources ) ) {
			return $sources;
		}
		$selected = self::with_source_hashes( self::select_representative_sources( $sources ) );
		if ( empty( $selected ) ) {
			return array(
				'status' => $marker ? 'stale' : 'empty',
				'covers' => 0,
			);
		}
		if ( ! $marker ) {
			return array(
				'status' => 'missing',
				'covers' => count( $selected ),
			);
		}
		$fingerprint = self::source_fingerprint( $parent_id, $selected );
		return array(
			'status' => hash_equals( $marker['fingerprint'], $fingerprint ) && self::marker_files_exist( $marker ) ? 'current' : 'stale',
			'covers' => count( $selected ),
		);
	}

	/**
	 * Read direct issue children admitted by the canonical anonymous index policy.
	 *
	 * @param int $parent_id Current periodical parent identifier.
	 * @return WP_Error|list<Source>
	 */
	private static function eligible_issue_sources( int $parent_id ): array|WP_Error {
		global $wpdb;
		$db            = Free_Library_Database::instance();
		$items         = $db->get_table_name( 'items' );
		$relationships = $db->get_table_name( 'term_relationships' );
		$terms         = $db->get_table_name( 'terms' );
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Canonical identifiers; parent and term slug remain prepared.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT DISTINCT i.*
             FROM {$items} i
             INNER JOIN {$relationships} tr ON tr.item_id = i.id
             INNER JOIN {$terms} t ON t.term_id = tr.term_id
             WHERE i.parent_id = %d AND t.taxonomy = 'type' AND t.slug = %s
             ORDER BY COALESCE(NULLIF(NULLIF(CAST(i.date_start AS CHAR), ''), '0000-00-00 00:00:00'), NULLIF(i.date_display, ''), i.date_created) ASC, i.id ASC",
				(int) $parent_id,
				'periodical-issue'
			)
		);
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! is_array( $rows ) || ! empty( $wpdb->last_error ) ) {
			return new WP_Error( 'periodical_cover_issue_query_failed', 'Periodical issue covers could not be inspected.' );
		}
		$storage = new Free_Library_Local_Storage( false );
		$sources = array();
		foreach ( $rows as $row ) {
			$indexability     = Free_Library_Policy_Service::decide_item_index( $row );
			$policy_admission = self::index_decision_allows_issue_cover( $indexability );
			if ( is_wp_error( $policy_admission ) ) {
				return $policy_admission;
			}
			if ( ! $policy_admission ) {
				continue;
			}
			// The enclosing SQL has already authenticated this direct child as
			// periodical-issue. That type is intentionally subsidiary, so it
			// cannot satisfy the final top-level catalogue-type gate. Admit only
			// that exact terminal denial: publication, public visibility,
			// listing, LMS ownership, access-level, and catalogue gates have all
			// already passed in the canonical anonymous policy decision.
			$reference = Free_Library_Cover_Derivatives::pick_source_path( $row->thumbnail_path ?? '', $row->og_image_path ?? '', $storage, true );
			if ( '' === $reference ) {
				continue;
			}
			/**
			 * Retain admission of the untyped storage result before filesystem I/O.
			 *
			 * @var mixed $path Raw storage result.
			 */
			$path = $storage->get_path( $reference );
			if ( is_wp_error( $path ) || ! $path || ! is_file( $path ) || ! is_readable( $path ) ) {
				continue;
			}
			$bytes = filesize( $path );
			if ( false === $bytes || $bytes < 1 || $bytes > self::MAX_SOURCE_BYTES ) {
				continue;
			}
			$dimensions = @getimagesize( $path );
			if ( ! is_array( $dimensions ) || (int) $dimensions[0] < 1 || (int) $dimensions[1] < 1 ) {
				continue;
			}
			$pixels        = (int) $dimensions[0] * (int) $dimensions[1];
			$allowed_types = array( IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF );
			if ( defined( 'IMAGETYPE_WEBP' ) ) {
				$allowed_types[] = IMAGETYPE_WEBP;
			}
			if ( $pixels > self::MAX_SOURCE_PIXELS || ! in_array( (int) $dimensions[2], $allowed_types, true ) ) {
				continue;
			}
			// The content hash is filled only for the sources that are
			// actually selected; hashing every admitted issue was the
			// dominant cost of a scan.
			$sources[] = array(
				'item_id'   => (int) $row->id,
				'reference' => $reference,
				'full_path' => $path,
				'sha256'    => '',
			);
		}
		return $sources;
	}

	/**
	 * Reduce the canonical anonymous decision to the one permitted issue rule.
	 *
	 * @param array<array-key, mixed> $decision Raw canonical policy decision.
	 * @return bool|WP_Error
	 */
	private static function index_decision_allows_issue_cover( array $decision ): bool|WP_Error {
		$reason_code = (string) ( $decision['reason']['code'] ?? '' );
		if ( 'item_index_query_failed' === $reason_code ) {
			return new WP_Error( 'periodical_cover_policy_unavailable', 'Issue cover indexability could not be verified.' );
		}
		return ! empty( $decision['allowed'] ) || 'item_index_no_public_type' === $reason_code;
	}

	/**
	 * Attach content hashes to the selected sources only.
	 *
	 * @param array $sources Selected issue source records.
	 * @phpstan-param list<Source> $sources
	 * @return list<Source>
	 */
	private static function with_source_hashes( array $sources ): array {
		foreach ( $sources as $index => $source ) {
			$sources[ $index ]['sha256'] = self::source_sha256( (string) $source['full_path'] );
		}
		return $sources;
	}

	/**
	 * Hash one admitted source file once per path and file identity.
	 *
	 * @param string $path Admitted full path.
	 * @return string Lowercase SHA-256, or an empty string when unreadable.
	 */
	private static function source_sha256( string $path ): string {
		if ( '' === $path ) {
			return '';
		}
		$key = $path . '|' . (string) @filesize( $path ) . '|' . (string) @filemtime( $path );
		if ( isset( self::$source_hash_cache[ $key ] ) ) {
			return self::$source_hash_cache[ $key ];
		}
		$hash = @hash_file( 'sha256', $path );
		return self::$source_hash_cache[ $key ] = is_string( $hash ) ? $hash : '';
	}

	/**
	 * Bind a parent and selected issue source tuple to one stable fingerprint.
	 *
	 * @param int   $parent_id Current periodical parent identifier.
	 * @param array $sources Selected issue source records.
	 * @phpstan-param list<Source> $sources
	 * @return string
	 */
	private static function source_fingerprint( int $parent_id, array $sources ): string {
		$identity = array(
			'schema_version' => 1,
			'parent_id'      => (int) $parent_id,
			'sources'        => array_map(
				static function ( $source ) {
					return array(
						'item_id'   => (int) $source['item_id'],
						'reference' => (string) $source['reference'],
						'sha256'    => (string) $source['sha256'],
					);
				},
				$sources
			),
		);
		return hash( 'sha256', wp_json_encode( $identity, JSON_UNESCAPED_SLASHES ) );
	}

	/**
	 * Render the two existing output profiles into owned temporary files.
	 *
	 * @param array $sources Selected and admitted local sources.
	 * @phpstan-param list<Source> $sources
	 * @return array{thumbnail:string,og:string}|WP_Error Owned paths or existing failure.
	 */
	private static function render_profiles( array $sources ): array|WP_Error {
		$og    = self::temp_path();
		$thumb = self::temp_path();
		if ( ! $og || ! $thumb ) {
			return new WP_Error( 'periodical_cover_temp_failed', 'Temporary collage files could not be created.' );
		}
		$og_result = self::render_canvas( $sources, 1200, 1600, $og );
		if ( is_wp_error( $og_result ) ) {
			@unlink( $og );
			@unlink( $thumb );
			return $og_result; }
		$thumb_result = self::render_canvas( $sources, 300, 400, $thumb );
		if ( is_wp_error( $thumb_result ) ) {
			@unlink( $og );
			@unlink( $thumb );
			return $thumb_result; }
		return array(
			'thumbnail' => $thumb,
			'og'        => $og,
		);
	}

	/**
	 * Use the existing GD-first renderer and optional Imagick fallback.
	 *
	 * @param array  $sources Selected and admitted local sources.
	 * @phpstan-param list<Source> $sources
	 * @param int    $width Existing fixed output width.
	 * @param int    $height Existing fixed output height.
	 * @param string $target Owned temporary output path.
	 * @return true|WP_Error Existing completion or finite rendering failure.
	 */
	private static function render_canvas( array $sources, int $width, int $height, string $target ): bool|WP_Error {
		if ( function_exists( 'imagecreatetruecolor' ) && function_exists( 'imagecreatefromstring' ) && function_exists( 'imagejpeg' ) ) {
			$result = self::render_canvas_gd( $sources, $width, $height, $target );
			if ( ! is_wp_error( $result ) ) {
				return $result;
			}
		}
		if ( class_exists( 'Imagick' ) ) {
			return self::render_canvas_imagick( $sources, $width, $height, $target );
		}
		return new WP_Error( 'periodical_cover_renderer_unavailable', 'No supported image renderer is available for periodical collages.' );
	}

	/**
	 * Render the existing letterboxed collage with GD.
	 *
	 * @param array  $sources Selected and admitted local sources.
	 * @phpstan-param list<Source> $sources
	 * @param int    $width Existing fixed output width.
	 * @param int    $height Existing fixed output height.
	 * @param string $target Owned temporary output path.
	 * @return true|WP_Error Existing completion or finite rendering failure.
	 */
	private static function render_canvas_gd( array $sources, int $width, int $height, string $target ): bool|WP_Error {
		$canvas = imagecreatetruecolor( $width, $height );
		if ( ! $canvas ) {
			return new WP_Error( 'periodical_cover_render_failed', 'The collage canvas could not be created.' );
		}
		$background = imagecolorallocate( $canvas, 238, 233, 223 );
		$panel      = imagecolorallocate( $canvas, 250, 248, 244 );
		$border     = imagecolorallocate( $canvas, 201, 192, 178 );
		imagefilledrectangle( $canvas, 0, 0, $width, $height, $background );
		$cells = self::layout_cells( count( $sources ), $width, $height );
		foreach ( $cells as $index => $cell ) {
			list( $x, $y, $cell_width, $cell_height ) = $cell;
			imagefilledrectangle( $canvas, $x, $y, $x + $cell_width - 1, $y + $cell_height - 1, $panel );
			imagerectangle( $canvas, $x, $y, $x + $cell_width - 1, $y + $cell_height - 1, $border );
			$bytes = file_get_contents( $sources[ $index ]['full_path'] );
			if ( false === $bytes || strlen( $bytes ) > self::MAX_SOURCE_BYTES ) {
				unset( $canvas );
				return new WP_Error( 'periodical_cover_source_invalid', 'An issue cover could not be read safely.' );
			}
			$source = @imagecreatefromstring( $bytes );
			if ( ! $source ) {
				unset( $canvas );
				return new WP_Error( 'periodical_cover_source_invalid', 'An issue cover image could not be decoded.' );
			}
			// GD composes decoded pixels directly, so the EXIF orientation
			// that Imagick applies has to be applied here as well.
			$source = self::orient_gd_image( $source, self::gd_exif_orientation( $sources[ $index ]['full_path'] ) );
			$source_width  = imagesx( $source );
			$source_height = imagesy( $source );
			if ( $source_width * $source_height > self::MAX_SOURCE_PIXELS ) {
				unset( $source, $canvas );
				return new WP_Error( 'periodical_cover_source_invalid', 'An issue cover has unsafe image dimensions.' );
			}
			$padding     = max( 6, (int) round( $width * 0.02 ) );
			$scale       = min( ( $cell_width - 2 * $padding ) / $source_width, ( $cell_height - 2 * $padding ) / $source_height );
			$draw_width  = max( 1, (int) floor( $source_width * $scale ) );
			$draw_height = max( 1, (int) floor( $source_height * $scale ) );
			$draw_x      = $x + (int) floor( ( $cell_width - $draw_width ) / 2 );
			$draw_y      = $y + (int) floor( ( $cell_height - $draw_height ) / 2 );
			imagecopyresampled( $canvas, $source, $draw_x, $draw_y, 0, 0, $draw_width, $draw_height, $source_width, $source_height );
			unset( $source );
		}
		$written = imagejpeg( $canvas, $target, 88 );
		unset( $canvas );
		return $written ? true : new WP_Error( 'periodical_cover_render_failed', 'The collage image could not be written.' );
	}

	/**
	 * Read the EXIF orientation of one admitted source.
	 *
	 * @param string $path Full source path.
	 * @return int Orientation 1-8, defaulting to 1.
	 */
	private static function gd_exif_orientation( string $path ): int {
		if ( ! function_exists( 'exif_read_data' ) || ! is_file( $path ) ) {
			return 1;
		}
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Non-JPEG sources have no EXIF block; the bounded default below applies.
		$exif        = @exif_read_data( $path );
		$orientation = is_array( $exif ) ? (int) ( $exif['Orientation'] ?? 1 ) : 1;
		return $orientation >= 1 && $orientation <= 8 ? $orientation : 1;
	}

	/**
	 * Apply an EXIF orientation to a decoded GD image.
	 *
	 * @param resource|\GdImage $image       Decoded image.
	 * @param int               $orientation EXIF orientation 1-8.
	 * @return resource|\GdImage Oriented image.
	 */
	private static function orient_gd_image( $image, int $orientation ) {
		switch ( $orientation ) {
			case 2:
				imageflip( $image, IMG_FLIP_HORIZONTAL );
				break;
			case 3:
				$image = self::rotate_gd_image( $image, 180 );
				break;
			case 4:
				imageflip( $image, IMG_FLIP_VERTICAL );
				break;
			case 5:
				$image = self::rotate_gd_image( $image, -90 );
				imageflip( $image, IMG_FLIP_HORIZONTAL );
				break;
			case 6:
				$image = self::rotate_gd_image( $image, -90 );
				break;
			case 7:
				$image = self::rotate_gd_image( $image, 90 );
				imageflip( $image, IMG_FLIP_HORIZONTAL );
				break;
			case 8:
				$image = self::rotate_gd_image( $image, 90 );
				break;
		}
		return $image;
	}

	/**
	 * Rotate a GD image while retaining the original on refusal.
	 *
	 * @param resource|\GdImage $image Decoded image.
	 * @param int               $angle Counter-clockwise degrees.
	 * @return resource|\GdImage Rotated image or the original.
	 */
	private static function rotate_gd_image( $image, int $angle ) {
		$rotated = imagerotate( $image, $angle, 0 );
		return false === $rotated ? $image : $rotated;
	}

	/**
	 * Apply orientation only when the native build exposes that method.
	 *
	 * Imagick compiles autoOrient conditionally on its ImageMagick library.
	 * The generic object boundary preserves that runtime capability check.
	 *
	 * @param object $image Native image with build-dependent optional methods.
	 * @return void
	 */
	private static function auto_orient_if_supported( object $image ): void {
		if ( method_exists( $image, 'autoOrient' ) ) {
			$image->autoOrient();
		}
	}

	/**
	 * Render the existing letterboxed collage with Imagick.
	 *
	 * @param array  $sources Selected and admitted local sources.
	 * @phpstan-param list<Source> $sources
	 * @param int    $width Existing fixed output width.
	 * @param int    $height Existing fixed output height.
	 * @param string $target Owned temporary output path.
	 * @return true|WP_Error Existing completion or finite rendering failure.
	 */
	private static function render_canvas_imagick( array $sources, int $width, int $height, string $target ): bool|WP_Error {
		try {
			$canvas = new Imagick();
			$canvas->newImage( $width, $height, new ImagickPixel( '#eee9df' ) );
			$canvas->setImageColorspace( Imagick::COLORSPACE_SRGB );
			foreach ( self::layout_cells( count( $sources ), $width, $height ) as $index => $cell ) {
				list( $x, $y, $cell_width, $cell_height ) = $cell;
				$draw                                     = new ImagickDraw();
				$draw->setFillColor( new ImagickPixel( '#faf8f4' ) );
				$draw->setStrokeColor( new ImagickPixel( '#c9c0b2' ) );
				$draw->setStrokeWidth( 1 );
				$draw->rectangle( $x, $y, $x + $cell_width - 1, $y + $cell_height - 1 );
				$canvas->drawImage( $draw );
				$image = new Imagick();
				$image->readImage( $sources[ $index ]['full_path'] . '[0]' );
				$image->setIteratorIndex( 0 );
				self::auto_orient_if_supported( $image );
				$padding = max( 6, (int) round( $width * 0.02 ) );
				$image->thumbnailImage( max( 1, $cell_width - 2 * $padding ), max( 1, $cell_height - 2 * $padding ), true, true );
				$draw_x = $x + (int) floor( ( $cell_width - $image->getImageWidth() ) / 2 );
				$draw_y = $y + (int) floor( ( $cell_height - $image->getImageHeight() ) / 2 );
				$canvas->compositeImage( $image, Imagick::COMPOSITE_OVER, $draw_x, $draw_y );
				$image->clear();
				$image->destroy();
			}
			$canvas->setImageFormat( 'jpeg' );
			$canvas->setImageCompressionQuality( 88 );
			$canvas->stripImage();
			$written = $canvas->writeImage( $target );
			$canvas->clear();
			$canvas->destroy();
			return $written ? true : new WP_Error( 'periodical_cover_render_failed', 'The collage image could not be written.' );
		} catch ( Throwable $error ) {
			return new WP_Error( 'periodical_cover_render_failed', 'An issue cover image could not be rendered.' );
		}
	}

	/**
	 * Detach a stale generated cover and retain files unless detachment verifies.
	 *
	 * @param mixed                   $parent_item Raw current parent row.
	 * @param array<array-key, mixed> $marker Accepted raw provenance marker.
	 * @return WP_Error|array{status: 'detached'}
	 */
	private static function detach_managed_cover( mixed $parent_item, array $marker ): array|WP_Error {
		$extra = self::decode_extra_data( $parent_item->extra_data ?? '' );
		unset( $extra[ self::PROVENANCE_KEY ] );
		global $wpdb;
		$updated = $wpdb->update(
			self::items_table(),
			array(
				'thumbnail_path' => '',
				'og_image_path'  => '',
				'extra_data'     => wp_json_encode( $extra ),
				'date_modified'  => current_time( 'mysql' ),
			),
			array( 'id' => (int) $parent_item->id ),
			array( '%s', '%s', '%s', '%s' ),
			array( '%d' )
		);
		$fresh   = self::load_item( (int) $parent_item->id );
		if ( false === $updated || is_wp_error( $fresh ) || ! $fresh || '' !== (string) $fresh->thumbnail_path || '' !== (string) $fresh->og_image_path || self::managed_marker( $fresh ) ) {
			return new WP_Error( 'periodical_cover_detach_unverified', 'The obsolete periodical collage could not be detached safely.' );
		}
		self::delete_marker_files_if_detached( $marker, $fresh );
		free_library_bump_public_cache_version();
		return array( 'status' => 'detached' );
	}

	/**
	 * Return an accepted raw marker when its identity and ownership checks pass.
	 *
	 * @param mixed $item Raw item row.
	 * @return array<array-key, mixed>|null
	 */
	private static function managed_marker( mixed $item ): ?array {
		$item   = (object) $item;
		$extra  = self::decode_extra_data( $item->extra_data ?? '' );
		$marker = $extra[ self::PROVENANCE_KEY ] ?? null;
		if ( ! is_array( $marker ) || 1 !== (int) ( $marker['schema_version'] ?? 0 ) || (int) ( $marker['parent_id'] ?? 0 ) !== (int) ( $item->id ?? 0 ) ) {
			return null;
		}
		$fingerprint = (string) ( $marker['fingerprint'] ?? '' );
		$thumb       = (string) ( $marker['thumbnail_path'] ?? '' );
		$og          = (string) ( $marker['og_image_path'] ?? '' );
		$selected    = $marker['selected'] ?? null;
		if ( 1 !== preg_match( '/^[a-f0-9]{64}$/', $fingerprint ) || ! is_array( $selected ) || count( $selected ) < 1 || count( $selected ) > self::MAX_COVERS ) {
			return null;
		}
		if (
			(int) ( $item->thumbnail_id ?? 0 ) > 0
			|| (int) ( $item->og_thumbnail_id ?? 0 ) > 0
			|| '' !== (string) ( $item->thumbnail_gdrive_id ?? '' )
		) {
			// Any independently attached cover is a manual claim. Treat the
			// marker as stale metadata so reconciliation can never overwrite it.
			return null;
		}
		if ( ! hash_equals( $thumb, (string) ( $item->thumbnail_path ?? '' ) ) || ! hash_equals( $og, (string) ( $item->og_image_path ?? '' ) ) ) {
			return null;
		}
		$prefix = 'periodical-collage-' . substr( $fingerprint, 0, 16 );
		if ( 1 !== preg_match( '/^' . preg_quote( $prefix, '/' ) . '-thumb(?:-\d+)?\.jpg$/', basename( $thumb ) ) || 1 !== preg_match( '/^' . preg_quote( $prefix, '/' ) . '-og(?:-\d+)?\.jpg$/', basename( $og ) ) ) {
			return null;
		}
		foreach ( $selected as $source ) {
			if ( ! is_array( $source ) || (int) ( $source['item_id'] ?? 0 ) < 1 || 1 !== preg_match( '/^[a-f0-9]{64}$/', (string) ( $source['sha256'] ?? '' ) ) ) {
				return null;
			}
		}
		return $marker;
	}

	/**
	 * Check whether both paths named by an accepted marker currently exist.
	 *
	 * @param array<array-key, mixed> $marker Accepted raw provenance marker.
	 * @return bool
	 */
	private static function marker_files_exist( array $marker ): bool {
		$storage = new Free_Library_Local_Storage( false );
		foreach ( array( $marker['thumbnail_path'], $marker['og_image_path'] ) as $reference ) {
			/**
			 * Retain admission of the untyped storage result before filesystem I/O.
			 *
			 * @var mixed $path Raw storage result.
			 */
			$path = $storage->get_path( $reference );
			if ( is_wp_error( $path ) || ! $path || ! is_file( $path ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Delete only marker references no longer present on the current item.
	 *
	 * @param array<array-key, mixed> $marker       Accepted raw provenance marker.
	 * @param mixed                   $current_item Raw current item row.
	 * @return void
	 */
	private static function delete_marker_files_if_detached( array $marker, mixed $current_item ): void {
		$current    = array( (string) ( $current_item->thumbnail_path ?? '' ), (string) ( $current_item->og_image_path ?? '' ) );
		$references = array_values( array_diff( array_unique( array( (string) $marker['thumbnail_path'], (string) $marker['og_image_path'] ) ), $current ) );
		self::delete_references( $references );
	}

	/**
	 * Attempt each independently owned generated reference.
	 *
	 * @param array<array-key, mixed> $references Existing generated-file references.
	 * @return void
	 */
	private static function delete_references( array $references ): void {
		$storage = new Free_Library_Local_Storage();
		foreach ( array_unique( array_filter( $references ) ) as $reference ) {
			try {
				$deleted = $storage->delete_file( $reference );
				if ( is_wp_error( $deleted ) ) {
                    // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Fixed optional cleanup diagnostic without provider details.
					error_log( 'Free Library periodical collage cleanup deferred.' );
				}
			} catch ( Throwable $error ) {
                // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Retain this uncertain file and continue independent references.
				error_log( 'Free Library periodical collage cleanup deferred.' );
			}
		}
	}

	/**
	 * Whether a raw item row currently claims any supported cover field.
	 *
	 * @param mixed $item Raw item row.
	 * @return bool
	 */
	private static function item_has_cover( mixed $item ): bool {
		return '' !== (string) ( $item->thumbnail_path ?? '' )
			|| '' !== (string) ( $item->og_image_path ?? '' )
			|| (int) ( $item->thumbnail_id ?? 0 ) > 0
			|| (int) ( $item->og_thumbnail_id ?? 0 ) > 0
			|| '' !== (string) ( $item->thumbnail_gdrive_id ?? '' );
	}

	/**
	 * Fingerprint the parent tuple used to recheck ownership before attachment.
	 *
	 * @param mixed $item Raw item row.
	 * @return string
	 */
	private static function item_snapshot( mixed $item ): string {
		return hash(
			'sha256',
			wp_json_encode(
				array(
					'id'                  => (int) ( $item->id ?? 0 ),
					'parent_id'           => (int) ( $item->parent_id ?? 0 ),
					'title'               => (string) ( $item->title ?? '' ),
					'item_author'         => (string) ( $item->item_author ?? '' ),
					'status'              => (string) ( $item->status ?? '' ),
					'access_level'        => (string) ( $item->access_level ?? '' ),
					'is_unlisted'         => (int) ( $item->is_unlisted ?? 0 ),
					'visibility'          => (string) ( $item->visibility ?? '' ),
					'thumbnail_id'        => (int) ( $item->thumbnail_id ?? 0 ),
					'thumbnail_gdrive_id' => (string) ( $item->thumbnail_gdrive_id ?? '' ),
					'thumbnail_path'      => (string) ( $item->thumbnail_path ?? '' ),
					'og_thumbnail_id'     => (int) ( $item->og_thumbnail_id ?? 0 ),
					'og_image_path'       => (string) ( $item->og_image_path ?? '' ),
					'extra_data'          => (string) ( $item->extra_data ?? '' ),
				),
				JSON_UNESCAPED_SLASHES
			)
		);
	}

	/**
	 * Check whether an item has a type, treating query failures as no match.
	 *
	 * @param int    $item_id Current item identifier.
	 * @param string $slug    Current type slug.
	 * @return bool
	 */
	private static function item_has_type( int $item_id, string $slug ): bool {
		$result = self::item_has_type_result( $item_id, $slug );
		return ! is_wp_error( $result ) && $result;
	}

	/**
	 * Check an item's type while retaining query failures for callers that need them.
	 *
	 * @param int    $item_id Current item identifier.
	 * @param string $slug    Current type slug.
	 * @return bool|WP_Error
	 */
	private static function item_has_type_result( int $item_id, string $slug ): bool|WP_Error {
		global $wpdb;
		$db            = Free_Library_Database::instance();
		$relationships = $db->get_table_name( 'term_relationships' );
		$terms         = $db->get_table_name( 'terms' );
		$found         = $wpdb->get_var(
			$wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Canonical identifiers; item ID and slug remain prepared.
				"SELECT 1 FROM {$relationships} tr INNER JOIN {$terms} t ON t.term_id = tr.term_id WHERE tr.item_id = %d AND t.taxonomy = 'type' AND t.slug = %s LIMIT 1",
				(int) $item_id,
				(string) $slug
			)
		);
		if ( ! empty( $wpdb->last_error ) ) {
			return new WP_Error( 'periodical_cover_type_query_failed', 'The item type could not be verified.' );
		}
		return ! empty( $found );
	}

	/**
	 * List periodical item identifiers in deterministic ascending order.
	 *
	 * @return WP_Error|list<int>
	 */
	private static function periodical_ids(): array|WP_Error {
		global $wpdb;
		$db            = Free_Library_Database::instance();
		$items         = $db->get_table_name( 'items' );
		$relationships = $db->get_table_name( 'term_relationships' );
		$terms         = $db->get_table_name( 'terms' );
		$ids           = $wpdb->get_col(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Canonical identifiers and fixed taxonomy literals only.
			"SELECT DISTINCT i.id FROM {$items} i INNER JOIN {$relationships} tr ON tr.item_id = i.id INNER JOIN {$terms} t ON t.term_id = tr.term_id WHERE t.taxonomy = 'type' AND t.slug = 'periodical' ORDER BY i.id ASC"
		);
		if ( ! is_array( $ids ) || ! empty( $wpdb->last_error ) ) {
			return new WP_Error( 'periodical_cover_parent_query_failed', 'Periodical records could not be listed.' );
		}
		return array_map( 'intval', $ids );
	}

	/**
	 * Load one raw item row by its canonical identifier.
	 *
	 * @param int $item_id Current item identifier.
	 * @return WP_Error|object|null
	 */
	private static function load_item( int $item_id ): ?object {
		global $wpdb;
		$items = self::items_table();
		$item  = $wpdb->get_row(
			$wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Canonical table identifier; item ID remains prepared.
				"SELECT * FROM {$items} WHERE id = %d",
				(int) $item_id
			)
		);
		if ( ! empty( $wpdb->last_error ) ) {
			return new WP_Error( 'periodical_cover_item_query_failed', 'The periodical record could not be read.' );
		}
		return $item;
	}

	/**
	 * Resolve the configured items table name when the bundled database exposes it.
	 *
	 * @return string|null
	 */
	private static function items_table(): ?string {
		return Free_Library_Database::instance()->get_table_name( 'items' );
	}

	/**
	 * Decode legacy extra-data values without validating their individual fields.
	 *
	 * @param mixed $raw Existing raw extra-data value.
	 * @return array<array-key, mixed>
	 */
	private static function decode_extra_data( mixed $raw ): array {
		if ( is_array( $raw ) ) {
			return $raw;
		}
		if ( ! is_string( $raw ) || '' === trim( $raw ) ) {
			return array();
		}
		$decoded = json_decode( $raw, true );
		return is_array( $decoded ) ? $decoded : array();
	}

	/**
	 * Allocate an owned temporary path or return an empty failure.
	 *
	 * @return string
	 */
	private static function temp_path(): string {
		$path = function_exists( 'wp_tempnam' ) ? wp_tempnam( 'free-library-periodical-collage.jpg' ) : tempnam( sys_get_temp_dir(), 'flpc-' );
		return is_string( $path ) && '' !== $path ? $path : '';
	}

	/**
	 * Create the current unique queue identity.
	 *
	 * @return string
	 */
	private static function new_job_id(): string {
		return function_exists( 'wp_generate_uuid4' ) ? wp_generate_uuid4() : hash( 'sha256', uniqid( 'free-library-periodical-cover-', true ) );
	}

	/**
	 * Read only the top-level queue container; persisted entries remain unvalidated.
	 *
	 * @return array<array-key, mixed>
	 */
	private static function get_queue(): array {
		$queue = get_option( self::QUEUE_OPTION, array() );
		return is_array( $queue ) ? $queue : array();
	}

	/**
	 * Persist a top-level queue array and verify ambiguous update outcomes.
	 *
	 * @param array<array-key, mixed> $queue Raw queue container and entries.
	 * @return true|WP_Error
	 */
	private static function save_queue( array $queue ): true|WP_Error {
		if ( update_option( self::QUEUE_OPTION, $queue, false ) ) {
			return true;
		}
		$persisted = get_option( self::QUEUE_OPTION, null );
		return is_array( $persisted ) && wp_json_encode( $persisted ) === wp_json_encode( $queue )
			? true
			: new WP_Error( 'periodical_cover_queue_not_persisted', 'The periodical cover queue could not be persisted.' );
	}

	/**
	 * Check whether the raw queue contains a complete non-terminal job.
	 *
	 * @param array<array-key, mixed> $queue Raw queue container and entries.
	 * @return bool
	 */
	private static function queue_has_work( array $queue ): bool {
		foreach ( $queue as $key => $raw_job ) {
			$job = self::admit_queue_job( $key, $raw_job );
			if ( null !== $job && ! $job['terminal'] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Admit one current-producer record without rewriting retained queue state.
	 *
	 * Missing identity grants no work authority. Unknown fields are retained;
	 * malformed entries require explicit operator repair or producer requeue.
	 *
	 * @param mixed $key Raw option key.
	 * @param mixed $job Raw persisted entry.
	 * @return QueueJob|null Original entry after complete field admission.
	 */
	private static function admit_queue_job( mixed $key, mixed $job ): ?array {
		if ( ! is_int( $key ) || 1 > $key || ! is_array( $job ) || ( $job['parent_id'] ?? null ) !== $key ) {
			return null;
		}
		if (
			! is_string( $job['job_id'] ?? null ) || '' === trim( $job['job_id'] )
			|| ! is_string( $job['reason'] ?? null )
			|| ! is_string( $job['queued_at'] ?? null )
			|| ! is_string( $job['last_error'] ?? null )
			|| ! is_int( $job['attempts'] ?? null ) || 0 > $job['attempts'] || self::MAX_ATTEMPTS < $job['attempts']
			|| ! is_int( $job['queued_at_ts'] ?? null ) || 0 > $job['queued_at_ts']
			|| ! is_bool( $job['terminal'] ?? null )
		) {
			return null;
		}
		return $job;
	}

	/**
	 * Reprove the complete job and its current identity under the queue lock.
	 *
	 * @param array<array-key, mixed> $job Raw queue entry; its fields are unvalidated.
	 * @return bool
	 */
	private static function job_is_current( array $job ): bool {
		$expected = self::admit_queue_job( $job['parent_id'] ?? null, $job );
		if ( null === $expected ) {
			return false;
		}
		$locked = self::acquire_queue_lock();
		if ( is_wp_error( $locked ) ) {
			return false;
		}
		try {
			$queue     = self::get_queue();
			$parent_id = $expected['parent_id'];
			$current   = self::admit_queue_job( $parent_id, $queue[ $parent_id ] ?? null );
			return null !== $current && hash_equals( $expected['job_id'], $current['job_id'] );
		} finally {
			self::release_queue_lock();
		}
	}

	/**
	 * Persist the existing retry or completion outcome for one array queue job.
	 *
	 * @param array<array-key, mixed> $job    Raw queue entry; its fields are unvalidated.
	 * @param mixed                   $result Raw reconciliation result.
	 * @return WP_Error|'superseded'|'terminal'|'failed'|'success'
	 */
	private static function checkpoint_job( array $job, mixed $result ): string|WP_Error {
		$expected = self::admit_queue_job( $job['parent_id'] ?? null, $job );
		if ( null === $expected ) {
			return 'superseded';
		}
		$locked = self::acquire_queue_lock();
		if ( is_wp_error( $locked ) ) {
			return $locked;
		}
		try {
			$queue     = self::get_queue();
			$parent_id = $expected['parent_id'];
			$current   = self::admit_queue_job( $parent_id, $queue[ $parent_id ] ?? null );
			if ( null === $current || ! hash_equals( $expected['job_id'], $current['job_id'] ) ) {
				return 'superseded';
			}
			if ( is_wp_error( $result ) ) {
				$attempts                          = $current['attempts'] + 1;
				$queue[ $parent_id ]['attempts']   = $attempts;
				$queue[ $parent_id ]['terminal']   = $attempts >= self::MAX_ATTEMPTS;
				$queue[ $parent_id ]['last_error'] = substr( sanitize_text_field( $result->get_error_message() ), 0, 190 );
				$status                            = $queue[ $parent_id ]['terminal'] ? 'terminal' : 'failed';
			} else {
				unset( $queue[ $parent_id ] );
				$status = 'success';
			}
			$saved = self::save_queue( $queue );
			return is_wp_error( $saved ) ? $saved : $status;
		} finally {
			self::release_queue_lock();
		}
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
	 * Acquire the named lock for serialized queue updates.
	 *
	 * @param int $timeout Bounded named-lock timeout in seconds.
	 * @return true|WP_Error
	 */
	private static function acquire_queue_lock( int $timeout = 2 ): true|WP_Error {
		global $wpdb;
		try {
			$locked = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', self::scoped_lock_name( self::QUEUE_LOCK_NAME ), max( 0, (int) $timeout ) ) );
		} catch ( Throwable $error ) {
			$locked = null;
		}
		return '1' === (string) $locked ? true : new WP_Error( 'periodical_cover_queue_busy', 'The periodical cover queue is busy.' );
	}

	/**
	 * Admit only one queue processor without consuming any job retry.
	 *
	 * @return true|WP_Error
	 */
	private static function acquire_process_lock(): true|WP_Error {
		global $wpdb;
		try {
			$locked = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', self::scoped_lock_name( self::PROCESS_LOCK_NAME ), 0 ) );
		} catch ( Throwable $error ) {
			$locked = null;
		}
		return '1' === (string) $locked
			? true
			: new WP_Error( 'periodical_cover_processor_busy', 'Another periodical cover processor is active.' );
	}

	/**
	 * Release the named processor lock on the current connection.
	 *
	 * @return void
	 */
	private static function release_process_lock(): void {
		global $wpdb;
		try {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', self::scoped_lock_name( self::PROCESS_LOCK_NAME ) ) );
		} catch ( Throwable $error ) {
			// MySQL releases named locks with the connection.
			return;
		}
	}

	/**
	 * Release the named queue lock on the current connection.
	 *
	 * @return void
	 */
	private static function release_queue_lock(): void {
		global $wpdb;
		try {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', self::scoped_lock_name( self::QUEUE_LOCK_NAME ) ) );
		} catch ( Throwable $error ) {
			// MySQL releases named locks with the connection.
			return;
		}
	}
}

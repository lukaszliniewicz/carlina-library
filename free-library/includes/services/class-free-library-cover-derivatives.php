<?php
/**
 * Generate cover derivatives and manage their durable work queue.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
if ( ! class_exists( 'Free_Library_Media_Storage_Migration' ) ) {
	require_once __DIR__ . '/class-free-library-media-storage-migration.php';
}
if ( ! class_exists( 'Free_Library_Bounded_Native_Command' ) ) {
	require_once __DIR__ . '/class-free-library-bounded-native-command.php';
}

/**
 * Generate deterministic cover files and preserve repair state.
 *
 * @phpstan-type CoverSource array{path:string,mime:string,width:int,height:int}
 * @phpstan-type CoverOutputFormat array{extension:string,mime_type:string}
 * @phpstan-type CoverDerivativePaths array{thumbnail_path:string,og_image_path:string}
 * @phpstan-type CoverConversionResult array{width:int,height:int,bytes:int,converter:string}
 * @phpstan-type CoverDerivativeResult array{width:int,height:int,bytes:int,converter:string,path:string,profile:string}
 * @phpstan-type CoverTargetPaths array{thumbnail_path:string,og_image_path:string,format:CoverOutputFormat}
 * @phpstan-type CoverDerivativePair array{
 *     thumbnail_path:string,
 *     og_image_path:string,
 *     profiles:array{thumbnail:CoverDerivativeResult,og:CoverDerivativeResult},
 *     converter:string
 * }
 * @phpstan-type CoverProcessStats array{
 *     processed:int,success:int,failed:int,skipped:int,remaining:int,terminal:int,
 *     locked:bool,time_budget_hit:bool
 * }
 * @phpstan-type CoverCheckpointResult array{status:'superseded'|'success'|'terminal'|'failed'}
 * @phpstan-type CoverConverterMode 'auto'|'wp'|'cwebp'|'cwebp-only'
 */
class Free_Library_Cover_Derivatives {
	const CRON_HOOK           = 'free_library_process_cover_derivatives';
	const QUEUE_OPTION        = 'free_library_cover_derivative_queue';
	const QUEUE_LOCK_NAME     = 'free_library_cover_derivative_queue_v1';
	const PROCESS_LOCK_NAME   = 'free_library_cover_derivative_process_v1';
	const DEFAULT_BATCH_SIZE  = 10;
	const DEFAULT_TIME_BUDGET = 20;
	const MAX_ATTEMPTS        = 3;
	const DEFAULT_QUALITY     = 82;
	const MAX_SOURCE_BYTES    = 20971520;
	const MAX_SOURCE_PIXELS   = 20000000;
	/** Maximum cwebp capability-probe deadline in milliseconds. */
	private const NATIVE_PROBE_TIMEOUT_MS = 2000;
	/** Maximum cwebp conversion deadline in milliseconds. */
	private const NATIVE_CONVERSION_TIMEOUT_MS = 20000;
	/** Maximum bytes admitted separately from either native output stream. */
	private const NATIVE_OUTPUT_LIMIT = 65536;

	/**
	 * Register the scheduled queue action.
	 *
	 * @return void
	 */
	public static function register_hooks(): void {
		add_action( self::CRON_HOOK, array( __CLASS__, 'handle_scheduled_queue' ) );
	}

	/**
	 * Process the scheduled cover derivative queue.
	 *
	 * @return void
	 */
	public static function handle_scheduled_queue(): void {
		self::process_queue();
	}

	/**
	 * Persist and schedule derivative generation for one item.
	 *
	 * @param mixed $item_id Raw item identifier admitted by this method.
	 * @param mixed $source_relative_path Raw source path normalized by this method.
	 * @param mixed $reason Raw queue reason passed through the existing sanitizer.
	 * @param mixed $force Whether to replace the existing queue identity and retry state.
	 * @return true|WP_Error True when queued state is persisted, or a finite error.
	 */
	public static function queue_item_cover( mixed $item_id, mixed $source_relative_path, mixed $reason = 'item_saved', mixed $force = true ): true|WP_Error {
		$item_id = (int) $item_id;
		if ( $item_id <= 0 ) {
			return new WP_Error( 'free_library_invalid_item_id', 'A valid item ID is required.' );
		}

		$source_relative_path = self::normalize_relative_path( $source_relative_path );
		if ( '' === $source_relative_path ) {
			return new WP_Error( 'free_library_invalid_cover_source', 'A valid cover source path is required.' );
		}

		$item_lock = Free_Library_Media_Storage_Migration::acquire_item_storage_lock( $item_id );
		if ( is_wp_error( $item_lock ) ) {
			return $item_lock;
		}
		try {
			$queue_lock = self::acquire_queue_lock();
			if ( is_wp_error( $queue_lock ) ) {
				return $queue_lock;
			}
			try {
				$queue          = self::get_queue();
				$existing       = isset( $queue[ $item_id ] ) && is_array( $queue[ $item_id ] ) ? $queue[ $item_id ] : array();
				$source_changed = empty( $existing['source_path'] ) || $existing['source_path'] !== $source_relative_path;
				$reset          = $force || $source_changed;
				$queued_at      = current_time( 'mysql' );

				$queue[ $item_id ] = array(
					'item_id'      => $item_id,
					'job_id'       => $reset || empty( $existing['job_id'] ) ? self::new_job_id() : (string) $existing['job_id'],
					'source_path'  => $source_relative_path,
					'reason'       => sanitize_key( $reason ? $reason : 'manual' ),
					'attempts'     => $reset ? 0 : (int) ( $existing['attempts'] ?? 0 ),
					'terminal'     => $reset ? false : ! empty( $existing['terminal'] ),
					'queued_at'    => $queued_at,
					'queued_at_ts' => time(),
					'last_error'   => $reset ? '' : (string) ( $existing['last_error'] ?? '' ),
				);

				$saved = self::save_queue( $queue );
				if ( is_wp_error( $saved ) ) {
					// Queue durability is part of the write contract. Do not
					// mark or schedule work when the requested option state
					// cannot be observed exactly after the update attempt.
					return $saved;
				}
				self::mark_item_cover_state(
					$item_id,
					array(
						'status'      => ! empty( $queue[ $item_id ]['terminal'] ) ? 'failed' : 'queued',
						'source_path' => $source_relative_path,
						'reason'      => sanitize_key( $reason ? $reason : 'manual' ),
						'queued_at'   => $queued_at,
						'last_error'  => (string) $queue[ $item_id ]['last_error'],
						'attempts'    => (int) $queue[ $item_id ]['attempts'],
					)
				);
			} finally {
				self::release_queue_lock();
			}
		} finally {
			Free_Library_Media_Storage_Migration::release_item_storage_lock( $item_id );
		}
		self::schedule_queue_processing();

		return true;
	}

	/**
	 * Schedule processing when the stored queue has an active job.
	 *
	 * @param mixed $delay Optional raw delay in seconds normalized by this method.
	 * @return void
	 */
	public static function schedule_queue_processing( mixed $delay = 30 ): void {
		if ( ! self::queue_has_processable_jobs( self::get_queue() ) || ! function_exists( 'wp_schedule_single_event' ) ) {
			return;
		}

		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_single_event( time() + max( 0, (int) $delay ), self::CRON_HOOK );
		}
	}

	/**
	 * Clear the scheduled derivative queue event.
	 *
	 * @return void
	 */
	public static function clear_scheduled_jobs(): void {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	/**
	 * Process a bounded batch of queued cover derivative jobs.
	 *
	 * @param mixed $limit Optional raw job limit normalized by this method.
	 * @param mixed $time_budget Optional raw time budget normalized by this method.
	 * @return CoverProcessStats Processing counters and stop state.
	 */
	public static function process_queue( mixed $limit = null, mixed $time_budget = null ): array {
		$queue_lock = self::acquire_queue_lock();
		if ( is_wp_error( $queue_lock ) ) {
			self::schedule_queue_processing( 60 );
			return array(
				'processed'       => 0,
				'success'         => 0,
				'failed'          => 0,
				'skipped'         => 0,
				'remaining'       => count( self::get_queue() ),
				'terminal'        => 0,
				'locked'          => true,
				'time_budget_hit' => false,
			);
		}
		try {
			$queue = self::get_queue();
		} finally {
			self::release_queue_lock();
		}
		$stats = array(
			'processed'       => 0,
			'success'         => 0,
			'failed'          => 0,
			'skipped'         => 0,
			'remaining'       => count( $queue ),
			'terminal'        => self::count_terminal_jobs( $queue ),
			'locked'          => false,
			'time_budget_hit' => false,
		);

		if ( ! self::queue_has_processable_jobs( $queue ) ) {
			return $stats;
		}

		$limit       = max( 1, (int) ( $limit ? $limit : self::DEFAULT_BATCH_SIZE ) );
		$time_budget = max( 5, (int) ( $time_budget ? $time_budget : self::DEFAULT_TIME_BUDGET ) );

		if ( ! self::acquire_process_lock() ) {
			$stats['locked'] = true;
			self::schedule_queue_processing( 60 );
			return $stats;
		}

		$jobs = array_values( $queue );
		usort(
			$jobs,
			function ( $left, $right ) {
				return (int) ( $left['queued_at_ts'] ?? 0 ) <=> (int) ( $right['queued_at_ts'] ?? 0 );
			}
		);

		$started_at = microtime( true );

		try {
			foreach ( $jobs as $job ) {
				if ( $stats['processed'] >= $limit ) {
					break;
				}

				if ( ( microtime( true ) - $started_at ) >= $time_budget ) {
					$stats['time_budget_hit'] = true;
					break;
				}

				$item_id = (int) ( $job['item_id'] ?? 0 );
				if ( $item_id <= 0 || ! isset( $queue[ $item_id ] ) ) {
					continue;
				}
				if ( ! empty( $job['terminal'] ) ) {
					++$stats['skipped'];
					continue;
				}

				$item_lock = Free_Library_Media_Storage_Migration::acquire_item_storage_lock( $item_id );
				if ( is_wp_error( $item_lock ) ) {
					++$stats['processed'];
					++$stats['failed'];
					continue;
				}
				try {
					if ( ! self::job_is_current( $job ) ) {
						++$stats['skipped'];
						continue;
					}

					$result = self::process_job_locked( $job );
					++$stats['processed'];
					if ( is_wp_error( $result ) && 'free_library_cover_item_read_failed' === $result->get_error_code() ) {
						// A transient item-read fault must not consume the
						// bounded attempt budget; the queue retries it.
						++$stats['skipped'];
						continue;
					}
					$checkpoint = self::checkpoint_job_result( $job, $result );
					if ( is_wp_error( $checkpoint ) ) {
						++$stats['failed'];
					} elseif ( 'superseded' === $checkpoint['status'] ) {
						++$stats['skipped'];
					} elseif ( 'success' === $checkpoint['status'] ) {
						++$stats['success'];
					} else {
						++$stats['failed'];
					}
				} finally {
					Free_Library_Media_Storage_Migration::release_item_storage_lock( $item_id );
				}
			}
		} finally {
			self::release_process_lock();
		}

		$latest_queue       = self::get_queue();
		$stats['remaining'] = count( $latest_queue );
		$stats['terminal']  = self::count_terminal_jobs( $latest_queue );
		if ( self::queue_has_processable_jobs( $latest_queue ) ) {
			self::schedule_queue_processing();
		}

		return $stats;
	}

	/**
	 * Process one queued job while holding its item storage lock.
	 *
	 * @param mixed $job Raw queue entry; malformed values retain existing handling.
	 * @return CoverDerivativePair|WP_Error Generated derivative paths or a finite error.
	 */
	public static function process_job( mixed $job ): array|WP_Error {
		$item_id = (int) ( $job['item_id'] ?? 0 );
		if ( $item_id <= 0 ) {
			return new WP_Error( 'free_library_invalid_cover_job', 'The queued cover job is missing required fields.' );
		}
		$item_lock = Free_Library_Media_Storage_Migration::acquire_item_storage_lock( $item_id );
		if ( is_wp_error( $item_lock ) ) {
			return $item_lock;
		}
		try {
			return self::process_job_locked( $job );
		} finally {
			Free_Library_Media_Storage_Migration::release_item_storage_lock( $item_id );
		}
	}

	/**
	 * Process a job while its item storage lock is held.
	 *
	 * @param mixed $job Raw queue entry; malformed values retain existing handling.
	 * @return CoverDerivativePair|WP_Error Generated derivative paths or a finite error.
	 */
	private static function process_job_locked( mixed $job ): array|WP_Error {
		$item_id     = (int) ( $job['item_id'] ?? 0 );
		$source_path = self::normalize_relative_path( $job['source_path'] ?? '' );
		if ( $item_id <= 0 || '' === $source_path ) {
			return new WP_Error( 'free_library_invalid_cover_job', 'The queued cover job is missing required fields.' );
		}

		$items_table = self::get_items_table();
		if ( ! $items_table ) {
			return new WP_Error( 'free_library_missing_items_table', 'Could not resolve the Free Library items table.' );
		}

		global $wpdb;
		$item = $wpdb->get_row(
			$wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- get_items_table() returns only the canonical database-map or WordPress-prefix items identifier; the item ID remains a typed placeholder.
				"SELECT id, thumbnail_path, og_image_path, extra_data FROM {$items_table} WHERE id = %d",
				$item_id
			)
		);
		if ( ! empty( $wpdb->last_error ) ) {
			return new WP_Error( 'free_library_cover_item_read_failed', 'The queued Free Library item could not be read; the job remains retryable.' );
		}
		if ( ! $item ) {
			return new WP_Error( 'free_library_missing_item', 'The queued Free Library item no longer exists.' );
		}

		$current_extra_data       = self::decode_extra_data( $item->extra_data ?? '' );
		$current_derivative_state = isset( $current_extra_data['cover_derivatives'] ) && is_array( $current_extra_data['cover_derivatives'] )
			? $current_extra_data['cover_derivatives']
			: array();
		$current_source           = self::normalize_relative_path( $current_derivative_state['source_path'] ?? '' );
		$targets                  = self::get_target_relative_paths( $source_path );
		if ( is_wp_error( $targets ) ) {
			return $targets;
		}
		$current_thumbnail = self::normalize_relative_path( $item->thumbnail_path ?? '' );
		$current_og        = self::normalize_relative_path( $item->og_image_path ?? '' );
		if (
			( '' !== $current_source && $current_source !== $source_path )
			|| (
				! in_array( $current_thumbnail, array( '', $source_path, $targets['thumbnail_path'] ), true )
				&& ! self::is_derivative_family_path( $current_thumbnail, $source_path, 'cover-thumb' )
			)
			|| (
				! in_array( $current_og, array( '', $source_path, $targets['og_image_path'] ), true )
				&& ! self::is_derivative_family_path( $current_og, $source_path, 'cover-og' )
			)
		) {
			return new WP_Error( 'free_library_cover_job_superseded', 'The queued cover source is no longer current for this item.' );
		}

		$derivatives = self::generate_derivatives_for_source( $source_path );
		if ( is_wp_error( $derivatives ) ) {
			return $derivatives;
		}

		// The tuple change advances the optimistic revision so a form loaded
		// before this background write gets a revision conflict on save
		// instead of a misleading cover-path refusal. The caller holds the
		// item storage lock, so this read cannot race a save.
		$content_revision = $wpdb->get_var(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- get_items_table() returns only the canonical database-map or WordPress-prefix items identifier; the item ID remains a typed placeholder.
				"SELECT content_revision FROM {$items_table} WHERE id = %d",
				$item_id
			)
		);
		$diagnostics = get_object_vars( $wpdb );
		if ( ( ! is_int( $content_revision ) && ! is_string( $content_revision ) ) || ! empty( $diagnostics['last_error'] ) ) {
			return new WP_Error( 'free_library_cover_item_read_failed', 'The queued Free Library item could not be read; the job remains retryable.' );
		}
		$next_revision                   = max( 1, (int) $content_revision + 1 );
		$extra_data                      = $current_extra_data;
		$extra_data['cover_derivatives'] = array(
			'status'        => 'ready',
			'source_path'   => $source_path,
			'processed_at'  => current_time( 'mysql' ),
			'profiles'      => $derivatives['profiles'],
			'converter'     => $derivatives['converter'],
			'last_error'    => '',
			// The revision this write makes, so that it can be told from an editor's.
			'item_revision' => $next_revision,
		);

		$encoded_extra_data = wp_json_encode( $extra_data );
		$updated            = $wpdb->update(
			$items_table,
			array(
				'thumbnail_path'   => $derivatives['thumbnail_path'],
				'og_image_path'    => $derivatives['og_image_path'],
				'extra_data'       => $encoded_extra_data,
				'content_revision' => $next_revision,
			),
			array( 'id' => $item_id ),
			array( '%s', '%s', '%s', '%d' ),
			array( '%d' )
		);

		if ( 1 !== $updated ) {
			try {
				$observed = $wpdb->get_row(
					$wpdb->prepare(
                        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- get_items_table() returns only the canonical database-map or WordPress-prefix items identifier; the item ID remains a typed placeholder.
						"SELECT thumbnail_path, og_image_path, extra_data FROM {$items_table} WHERE id = %d",
						$item_id
					)
				);
			} catch ( Throwable $error ) {
				$observed = null;
			}
			$committed = $observed
				&& hash_equals( (string) $derivatives['thumbnail_path'], (string) $observed->thumbnail_path )
				&& hash_equals( (string) $derivatives['og_image_path'], (string) $observed->og_image_path )
				&& hash_equals( (string) $encoded_extra_data, (string) $observed->extra_data );
			if ( ! $committed ) {
				// The deterministic derivative paths may still be referenced
				// by an older item state, so unverified files are retained and
				// the durable queue owns the retry. Deleting them here could
				// turn a database ambiguity into a broken live cover.
				return new WP_Error(
					'free_library_cover_commit_unverified',
					'The generated cover derivatives could not be attached durably; the files were retained for retry.'
				);
			}
		}

		if ( function_exists( 'free_library_bump_public_cache_version' ) ) {
			free_library_bump_public_cache_version();
		}
		if ( class_exists( 'Free_Library_Periodical_Cover_Collage' ) ) {
			try {
				$parent_queued = Free_Library_Periodical_Cover_Collage::queue_parent_for_child( $item_id, 'issue_cover_ready' );
				if ( is_wp_error( $parent_queued ) ) {
					// The derivative is already committed; an optional parent
					// notification must not turn it into a retried failure.
					error_log( 'Free Library cover parent collage enqueue deferred: ' . $parent_queued->get_error_code() );
				}
			} catch ( Throwable $error ) {
				error_log( 'Free Library cover parent collage enqueue deferred: ' . $error->getMessage() );
			}
		}

		return $derivatives;
	}

	/**
	 * Pick the first existing cover source from the current path candidates.
	 *
	 * @param mixed $thumbnail_path Raw thumbnail path candidate.
	 * @param mixed $og_image_path Raw Open Graph path candidate.
	 * @param mixed $storage Optional storage-like resolver passed to the path helper.
	 * @param mixed $read_only Existing read-only signal forwarded to path helpers.
	 * @return string Existing source path, or an empty string when none is usable.
	 */
	public static function pick_source_path( mixed $thumbnail_path = '', mixed $og_image_path = '', mixed $storage = null, mixed $read_only = false ): string {
		$candidates = array(
			self::normalize_relative_path( $og_image_path, $read_only ),
			self::normalize_relative_path( $thumbnail_path, $read_only ),
		);

		foreach ( $candidates as $candidate ) {
			if ( '' === $candidate ) {
				continue;
			}

			$full_path = self::resolve_full_path( $candidate, $storage, $read_only );
			if ( ! is_wp_error( $full_path ) && file_exists( $full_path ) && is_file( $full_path ) ) {
				return $candidate;
			}
		}

		return '';
	}

	/**
	 * Determine whether the current derivative files need refreshing.
	 *
	 * @param mixed $source_relative_path Raw source path used to resolve targets.
	 * @param mixed $current_thumb Raw current thumbnail path.
	 * @param mixed $current_og Raw current Open Graph path.
	 * @param mixed $regenerate Raw regeneration request.
	 * @param mixed $storage Optional storage-like resolver passed to the path helper.
	 * @param mixed $read_only Existing read-only signal forwarded to path helpers.
	 * @return bool Whether regeneration is required by the existing path and file checks.
	 */
	public static function needs_derivative_refresh( mixed $source_relative_path, mixed $current_thumb = '', mixed $current_og = '', mixed $regenerate = false, mixed $storage = null, mixed $read_only = false ): bool {
		if ( $regenerate ) {
			return true;
		}

		$targets = self::get_target_relative_paths( $source_relative_path, $storage, $read_only );
		if ( is_wp_error( $targets ) ) {
			return true;
		}

		$current_thumb = self::normalize_relative_path( $current_thumb, $read_only );
		$current_og    = self::normalize_relative_path( $current_og, $read_only );

		if ( $current_thumb !== $targets['thumbnail_path'] || $current_og !== $targets['og_image_path'] ) {
			return true;
		}

		$thumb_full = self::resolve_full_path( $targets['thumbnail_path'], $storage, $read_only );
		$og_full    = self::resolve_full_path( $targets['og_image_path'], $storage, $read_only );

		return is_wp_error( $thumb_full ) || is_wp_error( $og_full ) || ! file_exists( $thumb_full ) || ! file_exists( $og_full );
	}

	/**
	 * Build fallback paths that point both roles at the source.
	 *
	 * @param mixed $source_relative_path Raw source path normalized by this method.
	 * @return CoverDerivativePaths Same-source thumbnail and Open Graph fallback paths.
	 */
	public static function build_fallback_paths( mixed $source_relative_path ): array {
		$source_relative_path = self::normalize_relative_path( $source_relative_path );

		return array(
			'thumbnail_path' => $source_relative_path,
			'og_image_path'  => $source_relative_path,
		);
	}

	/**
	 * Generate the thumbnail and Open Graph derivatives for one source.
	 *
	 * @param mixed $source_relative_path Raw source path normalized by this method.
	 * @return CoverDerivativePair|WP_Error Generated paths, profile results, and converter, or a finite error.
	 */
	public static function generate_derivatives_for_source( mixed $source_relative_path ): array|WP_Error {
		$source_relative_path = self::normalize_relative_path( $source_relative_path );
		$source_full_path     = self::resolve_full_path( $source_relative_path );
		if ( is_wp_error( $source_full_path ) ) {
			return $source_full_path;
		}

		$source = self::inspect_source( $source_full_path );
		if ( is_wp_error( $source ) ) {
			return $source;
		}

		$targets = self::get_target_relative_paths( $source_relative_path );
		if ( is_wp_error( $targets ) ) {
			return $targets;
		}

		$og_result = self::create_derivative( $source, $targets['og_image_path'], 1200, 'og' );
		if ( is_wp_error( $og_result ) ) {
			return $og_result;
		}

		$thumb_result = self::create_derivative( $source, $targets['thumbnail_path'], 300, 'thumbnail' );
		if ( is_wp_error( $thumb_result ) ) {
			return $thumb_result;
		}

		return array(
			'thumbnail_path' => $targets['thumbnail_path'],
			'og_image_path'  => $targets['og_image_path'],
			'profiles'       => array(
				'thumbnail' => $thumb_result,
				'og'        => $og_result,
			),
			'converter'      => $thumb_result['converter'] === $og_result['converter'] ? $thumb_result['converter'] : 'mixed',
		);
	}

	/**
	 * Resolve deterministic derivative targets and their output format.
	 *
	 * @param mixed $source_relative_path Raw source path normalized by this method.
	 * @param mixed $storage Optional storage-like resolver passed to the path helper.
	 * @param mixed $read_only Existing read-only signal forwarded to path helpers.
	 * @return CoverTargetPaths|WP_Error Target paths and selected format, or a finite error.
	 */
	public static function get_target_relative_paths( mixed $source_relative_path, mixed $storage = null, mixed $read_only = false ): array|WP_Error {
		$source_relative_path = self::normalize_relative_path( $source_relative_path, $read_only );
		$source_full_path     = self::resolve_full_path( $source_relative_path, $storage, $read_only );
		if ( is_wp_error( $source_full_path ) ) {
			return $source_full_path;
		}

		$format = self::get_preferred_output_format( $source_full_path );
		if ( is_wp_error( $format ) ) {
			return $format;
		}

		$directory = trim( dirname( str_replace( '\\', '/', $source_relative_path ) ), '/' );
		$directory = '.' === $directory ? '' : trailingslashit( $directory );

		return array(
			'thumbnail_path' => $directory . 'cover-thumb.' . $format['extension'],
			'og_image_path'  => $directory . 'cover-og.' . $format['extension'],
			'format'         => $format,
		);
	}

	/**
	 * Create one derivative profile at its deterministic target path.
	 *
	 * @param array  $source Inspected source image metadata.
	 * @phpstan-param CoverSource $source
	 * @param string $target_relative_path Relative destination path.
	 * @param int    $max_width Maximum output width.
	 * @param string $profile Profile name stored in the result.
	 * @return CoverDerivativeResult|WP_Error Output metadata with path and profile, or a finite error.
	 */
	private static function create_derivative( array $source, string $target_relative_path, int $max_width, string $profile ): array|WP_Error {
		$target_relative_path = self::normalize_relative_path( $target_relative_path );
		$target_full_path     = self::resolve_full_path( $target_relative_path );
		if ( is_wp_error( $target_full_path ) ) {
			return $target_full_path;
		}

		if ( ! wp_mkdir_p( dirname( $target_full_path ) ) ) {
			return new WP_Error( 'free_library_cover_target_dir_failed', 'Could not create the Free Library cover derivative directory.' );
		}

		$format = self::get_preferred_output_format( $source['path'] );
		if ( is_wp_error( $format ) ) {
			return $format;
		}

		$result = null;
		if ( 'image/webp' === $format['mime_type'] && self::should_try_cwebp() ) {
			$result = self::convert_with_cwebp( $source, $target_full_path, $max_width );
			if ( is_wp_error( $result ) && self::is_cwebp_required() ) {
				return $result;
			}
		}

		if ( is_wp_error( $result ) || null === $result ) {
			$result = self::convert_with_wordpress_editor( $source, $target_full_path, $max_width, $format );
		}

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$result['path']    = $target_relative_path;
		$result['profile'] = $profile;

		return $result;
	}

	/**
	 * Validate and inspect a supported source image.
	 *
	 * @param string $source_full_path Full source path.
	 * @return CoverSource|WP_Error Normalized source metadata, or a finite error.
	 */
	private static function inspect_source( string $source_full_path ): array|WP_Error {
		$source_full_path = wp_normalize_path( $source_full_path );
		if ( '' === $source_full_path || ! file_exists( $source_full_path ) || ! is_readable( $source_full_path ) ) {
			return new WP_Error( 'free_library_cover_source_missing', 'The cover source file is missing or unreadable.' );
		}

		$source_bytes = @filesize( $source_full_path );
		if ( false === $source_bytes || $source_bytes < 1 || $source_bytes > self::MAX_SOURCE_BYTES ) {
			return new WP_Error( 'free_library_cover_source_too_large', 'The cover source exceeds the supported file size limit.' );
		}

		$image = @getimagesize( $source_full_path );
		if ( empty( $image['mime'] ) ) {
			return new WP_Error( 'free_library_cover_source_invalid', 'The cover source is not a readable image.' );
		}

		if ( ! in_array( $image['mime'], array( 'image/jpeg', 'image/png', 'image/webp', 'image/gif' ), true ) ) {
			return new WP_Error( 'free_library_cover_source_unsupported', 'Only JPEG, PNG, WebP, and GIF covers are supported.' );
		}

		$width  = (int) $image[0];
		$height = (int) $image[1];
		if ( $width < 1 || $height < 1 || $width > self::MAX_SOURCE_PIXELS || $height > self::MAX_SOURCE_PIXELS || $width > intdiv( self::MAX_SOURCE_PIXELS, $height ) ) {
			return new WP_Error( 'free_library_cover_source_dimensions_exceeded', 'The cover source dimensions exceed the supported pixel limit.' );
		}

		return array(
			'path'   => $source_full_path,
			'mime'   => $image['mime'],
			'width'  => $width,
			'height' => $height,
		);
	}

	/**
	 * Select the output format supported by the active converter.
	 *
	 * @param string $source_full_path Full source path used to determine its extension.
	 * @return CoverOutputFormat|WP_Error Selected output extension and MIME type, or a finite error.
	 */
	private static function get_preferred_output_format( string $source_full_path ): array|WP_Error {
		$extension     = strtolower( pathinfo( $source_full_path, PATHINFO_EXTENSION ) );
		$mime_type     = self::mime_type_from_extension( $extension );
		$can_use_cwebp = self::should_try_cwebp() && ! is_wp_error( self::get_cwebp_binary() );

		if ( self::is_cwebp_required() && ! $can_use_cwebp ) {
			return new WP_Error( 'free_library_cover_webp_unavailable', 'WebP cover generation requires cwebp or WordPress WebP editor support.' );
		}

		if ( $can_use_cwebp || self::image_editor_supports_mime( 'image/webp' ) ) {
			return array(
				'extension' => 'webp',
				'mime_type' => 'image/webp',
			);
		}

		if ( 'webp' === $extension ) {
			return new WP_Error( 'free_library_cover_webp_unavailable', 'WebP cover generation requires cwebp or WordPress WebP editor support.' );
		}

		if ( ! $mime_type ) {
			return new WP_Error( 'free_library_cover_output_unsupported', 'Could not determine an output format for the cover derivative.' );
		}

		return array(
			'extension' => $extension,
			'mime_type' => $mime_type,
		);
	}

	/**
	 * Convert the source image to WebP with cwebp.
	 *
	 * @param array  $source Inspected source image metadata.
	 * @phpstan-param CoverSource $source
	 * @param string $target_full_path Full destination path.
	 * @param int    $max_width Maximum output width.
	 * @return CoverConversionResult|WP_Error Converter metadata, or a finite error.
	 */
	private static function convert_with_cwebp( array $source, string $target_full_path, int $max_width ): array|WP_Error {
		$binary = self::get_cwebp_binary();
		if ( is_wp_error( $binary ) ) {
			return $binary;
		}

		$fit      = self::fit_dimensions( $source['width'], $source['height'], $max_width );
		$tmp_path = $target_full_path . '.tmp-' . wp_generate_password( 8, false, false ) . '.webp';

		$command = array( $binary, '-quiet', '-mt', '-metadata', 'none', '-q', (string) self::DEFAULT_QUALITY );
		if ( ! empty( $fit['needs_resize'] ) ) {
			$command[] = '-resize';
			$command[] = (string) $fit['width'];
			$command[] = (string) $fit['height'];
		}
		$command[] = $source['path'];
		$command[] = '-o';
		$command[] = $tmp_path;

		$execution = Free_Library_Bounded_Native_Command::run( $command, self::NATIVE_CONVERSION_TIMEOUT_MS, self::NATIVE_OUTPUT_LIMIT, self::NATIVE_OUTPUT_LIMIT );
		if ( null === $execution ) {
			@unlink( $tmp_path );
			return new WP_Error( 'free_library_cover_command_failed', 'The cover conversion command could not complete within its limits.' );
		}

		if ( 0 !== (int) $execution['exit_code'] || ! file_exists( $tmp_path ) ) {
			@unlink( $tmp_path );
			return new WP_Error(
				'free_library_cover_cwebp_failed',
				'cwebp conversion failed.'
			);
		}

		if ( ! @rename( $tmp_path, $target_full_path ) ) {
			@unlink( $tmp_path );
			return new WP_Error( 'free_library_cover_cwebp_rename_failed', 'Could not move the generated WebP cover derivative into place.' );
		}

		$image = @getimagesize( $target_full_path );

		return array(
			'width'     => isset( $image[0] ) ? (int) $image[0] : (int) $fit['width'],
			'height'    => isset( $image[1] ) ? (int) $image[1] : (int) $fit['height'],
			'bytes'     => file_exists( $target_full_path ) ? (int) filesize( $target_full_path ) : 0,
			'converter' => 'cwebp',
		);
	}

	/**
	 * Convert the source image with the WordPress image editor.
	 *
	 * @param array  $source Inspected source image metadata.
	 * @phpstan-param CoverSource $source
	 * @param string $target_full_path Full destination path.
	 * @param int    $max_width Maximum output width.
	 * @param array  $format Selected output format.
	 * @phpstan-param CoverOutputFormat $format
	 * @return CoverConversionResult|WP_Error Converter metadata, or a finite error.
	 */
	private static function convert_with_wordpress_editor( array $source, string $target_full_path, int $max_width, array $format ): array|WP_Error {
		if ( ! function_exists( 'wp_get_image_editor' ) ) {
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}

		$editor = wp_get_image_editor( $source['path'] );
		if ( is_wp_error( $editor ) ) {
			return $editor;
		}

		$editor->set_quality( self::DEFAULT_QUALITY );

		$size = $editor->get_size();
		if ( ! empty( $size['width'] ) && (int) $size['width'] > (int) $max_width ) {
			$resized = $editor->resize( (int) $max_width, null, false );
			if ( is_wp_error( $resized ) ) {
				return $resized;
			}
		}

		$tmp_path = $target_full_path . '.tmp-' . wp_generate_password( 8, false, false ) . '.' . $format['extension'];
		$saved    = $editor->save( $tmp_path, $format['mime_type'] );
		if ( is_wp_error( $saved ) ) {
			@unlink( $tmp_path );
			return $saved;
		}

		$saved_path = $saved['path'];
		if ( ! @rename( $saved_path, $target_full_path ) ) {
			@unlink( $saved_path );
			if ( $saved_path !== $tmp_path ) {
				@unlink( $tmp_path );
			}
			return new WP_Error( 'free_library_cover_wp_rename_failed', 'Could not move the generated cover derivative into place.' );
		}
		if ( $saved_path !== $tmp_path ) {
			@unlink( $tmp_path );
		}

		return array(
			'width'     => (int) $saved['width'],
			'height'    => (int) $saved['height'],
			'bytes'     => file_exists( $target_full_path ) ? (int) filesize( $target_full_path ) : 0,
			'converter' => 'wp_image_editor',
		);
	}

	/**
	 * Calculate bounded dimensions while preserving the source ratio.
	 *
	 * @param int $width Source width.
	 * @param int $height Source height.
	 * @param int $max_width Maximum output width.
	 * @return array{width:int,height:int,needs_resize:bool} Fitted dimensions and resize state.
	 */
	private static function fit_dimensions( int $width, int $height, int $max_width ): array {
		$width     = max( 1, (int) $width );
		$height    = max( 1, (int) $height );
		$max_width = max( 1, (int) $max_width );

		if ( $width <= $max_width ) {
			return array(
				'width'        => $width,
				'height'       => $height,
				'needs_resize' => false,
			);
		}

		$scale = $max_width / $width;

		return array(
			'width'        => max( 1, (int) round( $width * $scale ) ),
			'height'       => max( 1, (int) round( $height * $scale ) ),
			'needs_resize' => true,
		);
	}

	/**
	 * Check whether converter configuration permits cwebp.
	 *
	 * @return bool Whether cwebp may be tried.
	 */
	private static function should_try_cwebp(): bool {
		return in_array( self::get_converter_mode(), array( 'auto', 'cwebp', 'cwebp-only' ), true );
	}

	/**
	 * Check whether converter configuration requires cwebp.
	 *
	 * @return bool Whether cwebp is required.
	 */
	private static function is_cwebp_required(): bool {
		return 'cwebp-only' === self::get_converter_mode();
	}

	/**
	 * Return the normalized image converter mode.
	 *
	 * @return CoverConverterMode Effective converter mode: auto, wp, cwebp, or cwebp-only.
	 */
	private static function get_converter_mode(): string {
		$mode = strtolower( trim( self::get_config_value( 'FREE_LIBRARY_MEDIA_CONVERTER', 'IARF_MEDIA_CONVERTER' ) ) );
		if ( '' === $mode ) {
			$mode = 'auto';
		}

		if ( in_array( $mode, array( 'wordpress', 'wp_editor', 'wp-image-editor' ), true ) ) {
			return 'wp';
		}

		if ( in_array( $mode, array( 'auto', 'wp', 'cwebp', 'cwebp-only' ), true ) ) {
			return $mode;
		}

		return 'auto';
	}

	/**
	 * Find and cache an available cwebp command.
	 *
	 * @return string|WP_Error Usable command path, or a finite error.
	 */
	private static function get_cwebp_binary(): string|WP_Error {
		static $binary = null;

		if ( null !== $binary ) {
			return $binary;
		}

		$configured = trim( self::get_config_value( 'FREE_LIBRARY_MEDIA_CWEBP_BIN', 'IARF_MEDIA_CWEBP_BIN' ) );
		$candidates = array();
		if ( '' !== $configured ) {
			$candidates[] = $configured;
		}

		$candidates[] = '/usr/bin/cwebp';
		$candidates[] = '/usr/local/bin/cwebp';
		$candidates[] = 'cwebp';

		foreach ( array_unique( $candidates ) as $candidate ) {
			$probe = Free_Library_Bounded_Native_Command::run( array( $candidate, '-version' ), self::NATIVE_PROBE_TIMEOUT_MS, self::NATIVE_OUTPUT_LIMIT, self::NATIVE_OUTPUT_LIMIT );
			if ( null !== $probe && 0 === $probe['exit_code'] ) {
				$binary = $candidate;
				return $binary;
			}
		}

		$binary = new WP_Error( 'free_library_cover_cwebp_unavailable', 'cwebp is not available on this server.' );
		return $binary;
	}

	/**
	 * Check WordPress image-editor support for one MIME type.
	 *
	 * @param string $mime_type Image MIME type.
	 * @return bool Whether an available image editor supports the MIME type.
	 */
	private static function image_editor_supports_mime( string $mime_type ): bool {
		if ( function_exists( 'free_library_image_editor_supports_mime' ) ) {
			return free_library_image_editor_supports_mime( $mime_type );
		}

		if ( ! function_exists( 'wp_image_editor_supports' ) ) {
			require_once ABSPATH . 'wp-includes/media.php';
		}

		return (bool) wp_image_editor_supports( array( 'mime_type' => $mime_type ) );
	}

	/**
	 * Normalize a raw path to the existing Free Library relative-path form.
	 *
	 * @param mixed $path Raw path value.
	 * @param mixed $read_only Existing read-only signal forwarded to uploads lookup.
	 * @return string Normalized relative path, or an empty string.
	 */
	private static function normalize_relative_path( mixed $path, mixed $read_only = false ): string {
		$path = trim( str_replace( '\\', '/', (string) $path ) );
		if ( '' === $path ) {
			return '';
		}
		if ( Free_Library_Local_Storage::is_protected_reference( $path ) ) {
			return $path;
		}

		$uploads = wp_upload_dir( null, ! $read_only );
		$basedir = ! empty( $uploads['basedir'] ) ? rtrim( str_replace( '\\', '/', $uploads['basedir'] ), '/' ) . '/' : '';
		if ( '' !== $basedir && strpos( $path, $basedir ) === 0 ) {
			$path = ltrim( substr( $path, strlen( $basedir ) ), '/' );
		}

		$path = ltrim( $path, '/' );
		if ( 0 !== strpos( $path, 'free-library/' ) && (
			0 === strpos( $path, 'items/' ) ||
			0 === strpos( $path, 'temp/' ) ||
			0 === strpos( $path, 'authors/' )
		) ) {
			$path = 'free-library/' . $path;
		}

		return $path;
	}

	/**
	 * Resolve a relative path through the existing storage-like resolver.
	 *
	 * @param mixed $relative_path Raw relative path.
	 * @param mixed $storage Optional storage-like resolver.
	 * @param mixed $read_only Existing read-only signal used by resolver selection.
	 * @return mixed Resolver result, including its existing truthy path and failure forms.
	 */
	private static function resolve_full_path( mixed $relative_path, mixed $storage = null, mixed $read_only = false ): mixed {
		$relative_path = self::normalize_relative_path( $relative_path, $read_only );
		if ( '' === $relative_path ) {
			return new WP_Error( 'free_library_cover_path_empty', 'The Free Library cover path is empty.' );
		}

		if ( ! Free_Library_Local_Storage::is_protected_reference( $relative_path ) && 0 !== strpos( $relative_path, 'free-library/' ) ) {
			return new WP_Error( 'free_library_cover_path_invalid', 'Free Library cover paths must live under uploads/free-library.' );
		}

		if ( ! is_object( $storage ) ) {
			$storage = new Free_Library_Local_Storage( ! $read_only );
		}
		$resolver = $read_only && method_exists( $storage, 'get_readable_path' ) ? 'get_readable_path' : 'get_writable_path';
		$resolved = $storage->{$resolver}( $relative_path );
		return $resolved ? $resolved : new WP_Error( 'free_library_cover_path_invalid', 'The cover path is outside Free Library storage.' );
	}

	/**
	 * Merge derivative state into the item metadata.
	 *
	 * @param int                 $item_id Item identifier.
	 * @param array<string,mixed> $state State fields merged into the stored derivative metadata.
	 * @return void
	 */
	private static function mark_item_cover_state( int $item_id, array $state ): void {
		$items_table = self::get_items_table();
		if ( ! $items_table ) {
			return;
		}

		global $wpdb;
		$current_extra = $wpdb->get_var(
			$wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- get_items_table() returns only the canonical database-map or WordPress-prefix items identifier; the item ID remains a typed placeholder.
				"SELECT extra_data FROM {$items_table} WHERE id = %d",
				(int) $item_id
			)
		);
		if ( null === $current_extra ) {
			return;
		}

		$extra_data = self::decode_extra_data( $current_extra );
		$existing   = isset( $extra_data['cover_derivatives'] ) && is_array( $extra_data['cover_derivatives'] )
			? $extra_data['cover_derivatives']
			: array();

		$extra_data['cover_derivatives'] = array_merge( $existing, $state );

		$wpdb->update(
			$items_table,
			array( 'extra_data' => wp_json_encode( $extra_data ) ),
			array( 'id' => (int) $item_id ),
			array( '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Decode extra-data JSON while retaining existing malformed-value handling.
	 *
	 * @param mixed $raw Raw JSON value.
	 * @return array<array-key,mixed> Decoded associative data, or an empty array.
	 */
	private static function decode_extra_data( mixed $raw ): array {
		if ( empty( $raw ) ) {
			return array();
		}

		$decoded = json_decode( $raw, true );
		return is_array( $decoded ) ? $decoded : array();
	}

	/**
	 * Create a new cover-derivative job identity.
	 *
	 * @return string New job identifier.
	 */
	private static function new_job_id(): string {
		if ( function_exists( 'wp_generate_uuid4' ) ) {
			return wp_generate_uuid4();
		}
		return hash( 'sha256', uniqid( 'free-library-cover-', true ) );
	}

	/**
	 * The picture an item's cover was saved as, before its sizes were made from it.
	 *
	 * Every cover that is saved has a file of its own, so this tells one from the next.
	 *
	 * @param object                 $item  Item row.
	 * @param array<array-key,mixed> $extra Its decoded `extra_data`.
	 * @return string Empty without a cover.
	 */
	public static function source_of( object $item, array $extra ): string {
		$current = self::normalize_relative_path( $item->thumbnail_path ?? '', true );
		$source  = self::normalize_relative_path( $extra['cover_derivatives']['source_path'] ?? '', true );
		return self::is_derivative_family_path( $current, $source, 'cover-thumb' ) ? $source : $current;
	}

	/**
	 * Check whether a path belongs to a source sibling derivative family.
	 *
	 * @param string $candidate Candidate relative path.
	 * @param string $source_path Source relative path.
	 * @param string $basename Required derivative basename.
	 * @return bool Whether the candidate has the expected sibling name and extension.
	 */
	private static function is_derivative_family_path( string $candidate, string $source_path, string $basename ): bool {
		$candidate   = self::normalize_relative_path( $candidate );
		$source_path = self::normalize_relative_path( $source_path );
		if ( '' === $candidate || '' === $source_path ) {
			return false;
		}
		$candidate_directory = trim( dirname( str_replace( '\\', '/', $candidate ) ), '/' );
		$source_directory    = trim( dirname( str_replace( '\\', '/', $source_path ) ), '/' );
		return $candidate_directory === $source_directory
			&& 1 === preg_match( '/^' . preg_quote( $basename, '/' ) . '\.(?:jpe?g|png|gif|webp)$/i', basename( $candidate ) );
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
	 * Acquire the named lock for short queue state operations.
	 *
	 * @param int $timeout Maximum lock wait in seconds.
	 * @return true|WP_Error True when acquired, or a finite busy error.
	 */
	private static function acquire_queue_lock( int $timeout = 2 ): true|WP_Error {
		global $wpdb;
		try {
			$locked = $wpdb->get_var(
				$wpdb->prepare(
					'SELECT GET_LOCK(%s, %d)',
					self::scoped_lock_name( self::QUEUE_LOCK_NAME ),
					max( 0, (int) $timeout )
				)
			);
		} catch ( Throwable $error ) {
			$locked = null;
		}
		return '1' === (string) $locked
			? true
			: new WP_Error( 'free_library_cover_queue_busy', 'The cover derivative queue is busy. Please retry.' );
	}

	/**
	 * Release the named queue lock.
	 *
	 * @return void
	 */
	private static function release_queue_lock(): void {
		global $wpdb;
		try {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', self::scoped_lock_name( self::QUEUE_LOCK_NAME ) ) );
		} catch ( Throwable $error ) {
			// MySQL releases named locks when the connection closes.
			return;
		}
	}

	/**
	 * Acquire the process-wide worker lock without waiting.
	 *
	 * The named lock is atomic and released by MySQL with the connection, so a
	 * crashed worker cannot leave the queue locked behind a live transient.
	 *
	 * @return bool Whether this process owns the worker.
	 */
	private static function acquire_process_lock(): bool {
		global $wpdb;
		try {
			$locked = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', self::scoped_lock_name( self::PROCESS_LOCK_NAME ), 0 ) );
		} catch ( Throwable $error ) {
			return false;
		}
		return '1' === (string) $locked;
	}

	/**
	 * Release the process-wide worker lock.
	 *
	 * @return void
	 */
	private static function release_process_lock(): void {
		global $wpdb;
		try {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', self::scoped_lock_name( self::PROCESS_LOCK_NAME ) ) );
		} catch ( Throwable $error ) {
			// MySQL releases named locks when the connection closes.
			return;
		}
	}

	/**
	 * Compare current and expected queue entries, including the legacy fingerprint.
	 *
	 * @param mixed $expected Raw expected queue entry.
	 * @param mixed $current Raw current queue entry.
	 * @return bool Whether the two queue entries identify the same job.
	 */
	private static function jobs_match( mixed $expected, mixed $current ): bool {
		if ( ! is_array( $expected ) || ! is_array( $current ) ) {
			return false;
		}
		if (
			(int) ( $expected['item_id'] ?? 0 ) !== (int) ( $current['item_id'] ?? 0 )
			|| (string) ( $expected['source_path'] ?? '' ) !== (string) ( $current['source_path'] ?? '' )
		) {
			return false;
		}

		$expected_job_id = (string) ( $expected['job_id'] ?? '' );
		$current_job_id  = (string) ( $current['job_id'] ?? '' );
		if ( '' !== $expected_job_id || '' !== $current_job_id ) {
			return '' !== $expected_job_id
				&& '' !== $current_job_id
				&& hash_equals( $expected_job_id, $current_job_id );
		}

		// Compatibility for queues written before job IDs existed.
		return (int) ( $expected['queued_at_ts'] ?? 0 ) === (int) ( $current['queued_at_ts'] ?? 0 )
			&& (string) ( $expected['queued_at'] ?? '' ) === (string) ( $current['queued_at'] ?? '' );
	}

	/**
	 * Check whether a queued job still matches the serialized queue entry.
	 *
	 * @param mixed $job Raw queue entry.
	 * @return bool Whether the job remains current.
	 */
	private static function job_is_current( mixed $job ): bool {
		$item_id    = (int) ( $job['item_id'] ?? 0 );
		$queue_lock = self::acquire_queue_lock();
		if ( is_wp_error( $queue_lock ) ) {
			return false;
		}
		try {
			$queue = self::get_queue();
			return isset( $queue[ $item_id ] ) && self::jobs_match( $job, $queue[ $item_id ] );
		} finally {
			self::release_queue_lock();
		}
	}

	/**
	 * Checkpoint the result only while the exact job remains current.
	 *
	 * @param mixed $job Raw queue entry.
	 * @param mixed $result Derivative result or WordPress error from processing.
	 * @return CoverCheckpointResult|WP_Error Checkpoint outcome, or a finite persistence error.
	 */
	private static function checkpoint_job_result( mixed $job, mixed $result ): array|WP_Error {
		$item_id    = (int) ( $job['item_id'] ?? 0 );
		$state      = null;
		$status     = 'superseded';
		$queue_lock = self::acquire_queue_lock();
		if ( is_wp_error( $queue_lock ) ) {
			return $queue_lock;
		}
		try {
			$queue = self::get_queue();
			if ( ! isset( $queue[ $item_id ] ) || ! self::jobs_match( $job, $queue[ $item_id ] ) ) {
				return array( 'status' => 'superseded' );
			}

			if ( is_wp_error( $result ) && 'free_library_missing_item' === $result->get_error_code() ) {
				// Another try would not bring a deleted item back.
				unset( $queue[ $item_id ] );
			} elseif ( is_wp_error( $result ) ) {
				$attempts                        = (int) ( $queue[ $item_id ]['attempts'] ?? 0 ) + 1;
				$terminal                        = $attempts >= self::MAX_ATTEMPTS;
				$queue[ $item_id ]['attempts']   = $attempts;
				$queue[ $item_id ]['terminal']   = $terminal;
				$queue[ $item_id ]['last_error'] = substr( sanitize_text_field( $result->get_error_message() ), 0, 190 );
				$state                           = array(
					'status'      => $terminal ? 'failed' : 'queued',
					'source_path' => $queue[ $item_id ]['source_path'],
					'reason'      => $queue[ $item_id ]['reason'] ?? 'manual',
					'queued_at'   => $queue[ $item_id ]['queued_at'] ?? current_time( 'mysql' ),
					'last_error'  => $queue[ $item_id ]['last_error'],
					'attempts'    => $attempts,
				);
				$status                          = $terminal ? 'terminal' : 'failed';
			} else {
				unset( $queue[ $item_id ] );
				$status = 'success';
			}

			$saved = self::save_queue( $queue );
			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
			if ( $state ) {
				self::mark_item_cover_state( $item_id, $state );
			}
		} finally {
			self::release_queue_lock();
		}

		return array( 'status' => $status );
	}

	/**
	 * Check whether any array entry can be processed automatically.
	 *
	 * @param mixed $queue Raw option value.
	 * @return bool Whether an active non-terminal queue entry exists.
	 */
	private static function queue_has_processable_jobs( mixed $queue ): bool {
		foreach ( (array) $queue as $job ) {
			if ( is_array( $job ) && empty( $job['terminal'] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Count well-formed terminal queue entries.
	 *
	 * @param mixed $queue Raw option value.
	 * @return int Number of entries marked terminal.
	 */
	private static function count_terminal_jobs( mixed $queue ): int {
		$count = 0;
		foreach ( (array) $queue as $job ) {
			if ( is_array( $job ) && ! empty( $job['terminal'] ) ) {
				++$count;
			}
		}
		return $count;
	}

	/**
	 * Read the queue option and retain its array members as stored.
	 *
	 * @return array<array-key,mixed> Queue array, or an empty array for a non-array option.
	 */
	private static function get_queue(): array {
		$queue = get_option( self::QUEUE_OPTION, array() );
		return is_array( $queue ) ? $queue : array();
	}

	/**
	 * Persist a queue and verify an ambiguous no-op update by exact read-back.
	 *
	 * @param mixed $queue Raw queue value normalized by this method.
	 * @return true|WP_Error True when the requested array state is durable, or a finite error.
	 */
	private static function save_queue( mixed $queue ): true|WP_Error {
		$queue   = is_array( $queue ) ? $queue : array();
		$updated = update_option( self::QUEUE_OPTION, $queue, false );
		if ( $updated ) {
			return true;
		}

		// WordPress returns false both for a failed write and for a no-op
		// update. A read-back makes that ambiguity safe: only an exact queue
		// match may be treated as durable.
		$persisted = get_option( self::QUEUE_OPTION, null );
		if ( is_array( $persisted ) && self::queues_equal( $persisted, $queue ) ) {
			return true;
		}

		return new WP_Error(
			'free_library_cover_queue_not_persisted',
			'The cover derivative queue could not be durably persisted.'
		);
	}

	/**
	 * Compare queue arrays using the existing scalar-preserving normalization.
	 *
	 * @param mixed $left Raw left queue value.
	 * @param mixed $right Raw right queue value.
	 * @return bool Whether both values are arrays with equivalent normalized contents.
	 */
	private static function queues_equal( mixed $left, mixed $right ): bool {
		return is_array( $left ) && is_array( $right )
			&& self::normalize_queue_value( $left ) === self::normalize_queue_value( $right );
	}

	/**
	 * Sort associative keys recursively while preserving list order and scalar types.
	 *
	 * @param mixed $value Raw queue value.
	 * @return mixed Normalized array or unchanged scalar/object value.
	 */
	private static function normalize_queue_value( mixed $value ): mixed {
		if ( ! is_array( $value ) ) {
			// Preserve scalar types. A stringified integer or timestamp is
			// not the exact queue state that was requested.
			return $value;
		}

		$normalized = array();
		foreach ( $value as $key => $child ) {
			$normalized[ $key ] = self::normalize_queue_value( $child );
		}

		// Queue records are associative maps; sorting their keys makes the
		// comparison deterministic without changing list ordering.
		$keys    = array_keys( $normalized );
		$is_list = empty( $keys ) || range( 0, count( $keys ) - 1 ) === $keys;
		if ( ! $is_list ) {
			uksort(
				$normalized,
				static function ( $left, $right ) {
					return strcmp( (string) $left, (string) $right );
				}
			);
		}

		return $normalized;
	}

	/**
	 * Resolve the canonical items table identifier or the prefix fallback.
	 *
	 * @return string|null Items table identifier, or null from the canonical nullable lookup.
	 */
	private static function get_items_table(): ?string {
		if ( class_exists( 'Free_Library_Database' ) ) {
			return Free_Library_Database::instance()->get_table_name( 'items' );
		}

		global $wpdb;
		return $wpdb->prefix . 'free_library_items';
	}

	/**
	 * Map a supported image extension to its MIME type.
	 *
	 * @param string $extension Extension token from the normalized source-path lookup.
	 * @return string MIME type, or an empty string for an unsupported extension.
	 */
	private static function mime_type_from_extension( string $extension ): string {
		$map = array(
			'jpg'  => 'image/jpeg',
			'jpeg' => 'image/jpeg',
			'png'  => 'image/png',
			'gif'  => 'image/gif',
			'webp' => 'image/webp',
		);

		return $map[ $extension ] ?? '';
	}

	/**
	 * Read the current configuration value with its existing legacy fallback.
	 *
	 * The IARF_MEDIA_* names are deprecated compatibility aliases retained for
	 * installations whose wp-config still defines them; the neutral
	 * FREE_LIBRARY_MEDIA_* names take precedence.
	 *
	 * @param string $key Current configuration key.
	 * @param string $legacy_key Optional legacy configuration key.
	 * @return string Filtered configuration value.
	 */
	private static function get_config_value( string $key, string $legacy_key = '' ): string {
		if ( defined( $key ) ) {
			$value = (string) constant( $key );
		} else {
			$value = getenv( $key );
			$value = false === $value ? '' : (string) $value;
		}

		if ( '' === $value && '' !== $legacy_key ) {
			if ( defined( $legacy_key ) ) {
				$value = (string) constant( $legacy_key );
			} else {
				$legacy_value = getenv( $legacy_key );
				$value        = false === $legacy_value ? '' : (string) $legacy_value;
			}
		}

		return (string) apply_filters( 'free_library_media_config_value', $value, $key, $legacy_key );
	}
}

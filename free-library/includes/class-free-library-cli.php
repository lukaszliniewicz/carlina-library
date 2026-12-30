<?php
/**
 * WP-CLI transport for explicit Free Library maintenance commands.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once __DIR__ . '/services/class-free-library-private-maintenance-manifest-file.php';
	/**
	 * Registers and handles the Free Library WP-CLI commands.
	 */
	class Free_Library_CLI {
		/**
		 * Brings the plugin's tables up to the installed version.
		 *
		 * The same upgrade runs when somebody next opens wp-admin. Run this
		 * after updating the plugin to do it at once. Safe to repeat.
		 *
		 * ## EXAMPLES
		 *
		 *     wp free-library upgrade
		 *
		 * @return void
		 */
		public function upgrade() {
			$from    = (string) get_option( 'free_library_version', '' );
			$outcome = Free_Library::instance()->upgrade_now();
			switch ( $outcome ) {
				case 'current':
					WP_CLI::success( 'Nothing to do: the data is at version ' . FREE_LIBRARY_VERSION . '.' );
					return;
				case 'upgraded':
					WP_CLI::success( 'Upgraded from ' . $from . ' to ' . FREE_LIBRARY_VERSION . '.' );
					return;
				case 'newer':
					WP_CLI::error( 'The data is at version ' . (string) get_option( 'free_library_version', '' ) . ', newer than the installed plugin (' . FREE_LIBRARY_VERSION . '). Install that version or a later one.' );
					return;
				case 'controlled':
					WP_CLI::error( 'Version ' . $from . ' needs the controlled migration. Back up, then run `wp free-library localization-migration` with `preflight`, `apply --yes` and `verify`, one after the other. If files are kept on Google Drive, add `--check-drive` to each.' );
					return;
				case 'unverified':
					WP_CLI::error( 'The data is at version ' . FREE_LIBRARY_VERSION . ', but the controlled migration has not been verified. Run `wp free-library localization-migration verify`. If files are kept on Google Drive, add `--check-drive`.' );
					return;
				case 'unrecorded':
					WP_CLI::error( 'No installed version is recorded. If the plugin was never active here, activate it. If the library has data, bring the option free_library_version back from a backup: activating the plugin again does not restore it.' );
					return;
				case 'busy':
					WP_CLI::error( 'Another process is upgrading. Try again in a few minutes.' );
					return;
				default:
					WP_CLI::error( 'The upgrade from ' . $from . ' did not complete. See the PHP error log.' );
			}
		}

		/**
		 * Runs the controlled localization/media migration lifecycle.
		 *
		 * ## OPTIONS
		 *
		 * <phase>
		 * : preflight, apply, or verify.
		 *
		 * [--yes]
		 * : Required for apply.
		 *
		 * [--check-drive]
		 * : Verify retained Google Drive IDs through the provider API.
		 *
		 * ## EXAMPLES
		 *
		 *     wp free-library localization-migration preflight --check-drive
		 *     wp free-library localization-migration apply --yes --check-drive
		 *     wp free-library localization-migration verify --check-drive
		 *
		 * @param array<int, string>   $args       Positional command arguments.
		 * @param array<string, mixed> $assoc_args Named command arguments.
		 * @return void
		 * @subcommand localization-migration
		 */
		public function localization_migration( $args, $assoc_args ) {
			$phase       = isset( $args[0] ) ? sanitize_key( $args[0] ) : '';
			$check_drive = isset( $assoc_args['check-drive'] );

			if ( ! in_array( $phase, array( 'preflight', 'apply', 'verify' ), true ) ) {
				WP_CLI::error( 'Phase must be preflight, apply, or verify.' );
				return;
			}

			if ( 'apply' === $phase ) {
				if ( ! isset( $assoc_args['yes'] ) ) {
					WP_CLI::error( 'Refusing to modify data without --yes. Run preflight and take a verified backup first.' );
					return;
				}

				$stored_version = get_option( 'free_library_version', false );
				if ( ! is_string( $stored_version ) || strlen( $stored_version ) > 32 || 1 !== preg_match( '/\A(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)\z/', $stored_version ) ) {
					WP_CLI::error( 'Stored Free Library version is missing or malformed; refusing historical localization/media apply.' );
					return;
				}

				if ( version_compare( $stored_version, '1.7.0', '>=' ) ) {
					WP_CLI::error( 'Historical localization/media apply is retired for Free Library 1.7.0 or later. Use scoped maintenance commands for any remaining work.' );
					return;
				}

				$report = Free_Library_Reconciliation::apply( $check_drive );
			} elseif ( 'preflight' === $phase ) {
				$report = Free_Library_Reconciliation::preflight( $check_drive );
			} else {
				$report = Free_Library_Reconciliation::verify( $check_drive );
			}

			WP_CLI::line( wp_json_encode( $report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
			if ( ! empty( $report['errors'] ) || ( 'verify' === $phase && empty( $report['verified'] ) ) ) {
				WP_CLI::error( 'Localization/media migration did not verify cleanly.' );
			}
			WP_CLI::success( 'Free Library localization/media migration ' . $phase . ' completed.' );
		}

		/**
		 * Builds a private, read-only manifest for selected legacy YouTube items.
		 *
		 * ## OPTIONS
		 *
		 * --item-ids=<ids>
		 * : Comma-separated canonical positive item IDs (1 to 25).
		 *
		 * --manifest=<path>
		 * : New absolute file path in an existing mode-0700 private directory.
		 *
		 * ## EXAMPLES
		 *
		 *     wp --user=123 free-library youtube-conversion-plan --item-ids=12,34 --manifest=/secure/private/youtube-plan.json
		 *
		 * Run with the core WP-CLI `--user=<administrator>` option.
		 * The manifest is a private review artifact; this command does not apply a conversion.
		 *
		 * @param mixed $args Positional arguments, which must be empty.
		 * @param mixed $assoc_args Exact required named arguments.
		 * @return void
		 * @throws RuntimeException Internally caught if the read model is unavailable.
		 * @subcommand youtube-conversion-plan
		 */
		public function youtube_conversion_plan( $args, $assoc_args ) {
			$fail = static function (): void {
				WP_CLI::error( __( 'The YouTube conversion plan could not be safely created.', 'free-library' ) );
			};

			if ( ! is_array( $args ) || array() !== $args || ! is_array( $assoc_args ) || 2 !== count( $assoc_args ) || ! array_key_exists( 'item-ids', $assoc_args ) || ! array_key_exists( 'manifest', $assoc_args ) ) {
				$fail();
				return;
			}

			$raw_ids       = $assoc_args['item-ids'];
			$manifest_path = $assoc_args['manifest'];
			if ( ! is_string( $raw_ids ) || ! is_string( $manifest_path ) || strlen( $raw_ids ) > ( 25 * strlen( (string) PHP_INT_MAX ) ) + 24 || substr_count( $raw_ids, ',' ) > 24 ) {
				$fail();
				return;
			}

			$raw_id_list = explode( ',', $raw_ids );
			if ( count( $raw_id_list ) > 25 ) {
				$fail();
				return;
			}

			$item_ids = array();
			$seen_ids = array();
			$max_id   = (string) PHP_INT_MAX;
			foreach ( $raw_id_list as $raw_id ) {
				if ( ! preg_match( '/\A[1-9][0-9]*\z/D', $raw_id ) || strlen( $raw_id ) > strlen( $max_id ) || ( strlen( $raw_id ) === strlen( $max_id ) && strcmp( $raw_id, $max_id ) > 0 ) ) {
					$fail();
					return;
				}
				$item_id = (int) $raw_id;
				if ( $item_id < 1 || (string) $item_id !== $raw_id || isset( $seen_ids[ $item_id ] ) ) {
					$fail();
					return;
				}
				$seen_ids[ $item_id ] = true;
				$item_ids[]           = $item_id;
			}

			if ( strlen( $manifest_path ) > 4096 || false !== strpbrk( $manifest_path, "\0\r\n" ) ) {
				$fail();
				return;
			}

			if ( ! Free_Library_Private_Maintenance_Manifest_File::is_private_output_path( $manifest_path ) ) {
				$fail();
				return;
			}

			/**
			 * Keep the host identity result mixed until the existing guard validates it.
			 *
			 * @var mixed $actor
			 */
			$actor = function_exists( 'get_current_user_id' ) ? get_current_user_id() : 0;
			if ( ! is_int( $actor ) || $actor < 1 ) {
				$fail();
				return;
			}

			try {
				if ( ! class_exists( 'Free_Library_YouTube_Conversion_Plan' ) ) {
					$class_file = __DIR__ . '/services/class-free-library-youtube-conversion-plan.php';
					if ( ! is_file( $class_file ) || ! is_readable( $class_file ) ) {
						throw new RuntimeException();
					}
					@require_once $class_file;
				}
				if ( ! class_exists( 'Free_Library_YouTube_Conversion_Plan' ) ) {
					throw new RuntimeException();
				}
				$manifest = Free_Library_YouTube_Conversion_Plan::create( $item_ids, $actor );
				if ( ! function_exists( 'is_wp_error' ) || is_wp_error( $manifest ) || 2 !== ( $manifest['schema_version'] ?? null ) || 'legacy_youtube' !== ( $manifest['family'] ?? null ) || ! isset( $manifest['items'] ) || ! is_array( $manifest['items'] ) || ! array_is_list( $manifest['items'] ) || count( $manifest['items'] ) > 25 ) {
					throw new RuntimeException();
				}
			} catch ( Throwable $throwable ) {
				$fail();
				return;
			}

			$state_counts = array(
				'ready'   => 0,
				'review'  => 0,
				'missing' => 0,
				'denied'  => 0,
			);
			foreach ( $manifest['items'] as $item ) {
				if ( ! is_array( $item ) || ! isset( $item['state'] ) || ! is_string( $item['state'] ) || ! array_key_exists( $item['state'], $state_counts ) ) {
					$fail();
					return;
				}
				++$state_counts[ $item['state'] ];
			}

			try {
				$json = wp_json_encode( $manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR );
			} catch ( Throwable $throwable ) {
				$fail();
				return;
			}
			if ( ! is_string( $json ) ) {
				$fail();
				return;
			}
			$json .= "\n";
			if ( strlen( $json ) > 1048576 ) {
				$fail();
				return;
			}

			$digest = hash( 'sha256', $json );

			$summary = array(
				'schema_version'  => $manifest['schema_version'],
				'manifest_sha256' => $digest,
				'selected_count'  => count( $manifest['items'] ),
				'state_counts'    => $state_counts,
			);
			try {
				$summary_json = wp_json_encode( $summary, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR );
			} catch ( Throwable $throwable ) {
				$fail();
				return;
			}
			if ( ! is_string( $summary_json ) ) {
				$fail();
				return;
			}

			if ( null === Free_Library_Private_Maintenance_Manifest_File::persist( $manifest_path, $json ) ) {
				$fail();
				return;
			}

			WP_CLI::line( $summary_json );
		}

		/**
		 * Experimental: preflights, applies, or verifies the explicit source-boundary schema.
		 *
		 * The tables hold the sources, their scans, the proposals found in them and
		 * the background jobs. An administrator may also set them up from the library.
		 *
		 * ## OPTIONS
		 *
		 * <phase>
		 * : preflight, apply, or verify.
		 *
		 * [--yes]
		 * : Required for apply.
		 *
		 * ## EXAMPLES
		 *
		 *     wp free-library source-schema preflight
		 *     wp free-library source-schema apply --yes
		 *     wp free-library source-schema verify
		 *
		 * @param array<array-key, mixed> $args Positional arguments supplied by WP-CLI.
		 * @param array<string, mixed>    $assoc_args Named arguments supplied by WP-CLI.
		 * @return void
		 * @subcommand source-schema
		 */
		public function source_schema( $args, $assoc_args ) {
			$phase = isset( $args[0] ) ? sanitize_key( $args[0] ) : '';
			if ( ! in_array( $phase, array( 'preflight', 'apply', 'verify' ), true ) ) {
				WP_CLI::error( 'Phase must be preflight, apply, or verify.' );
				return;
			}
			if ( 'apply' === $phase && ! isset( $assoc_args['yes'] ) ) {
				WP_CLI::error( 'Refusing to modify the source-boundary schema without --yes.' );
				return;
			}

			if ( 'preflight' === $phase ) {
				$report         = Free_Library_Source_Boundary_Migration::preflight();
				$success_states = array( 'not_applied', 'upgrade_available', 'repair_required', 'ready' );
			} elseif ( 'apply' === $phase ) {
				$report         = Free_Library_Source_Boundary_Migration::apply( true );
				$success_states = array( 'applied', 'already_ready' );
				// A runner event that fired before the upgrade found no usable
				// schema and booked no successor; jobs may be waiting for one.
				if ( in_array( $report['status'] ?? null, $success_states, true ) && ! Free_Library_Durable_Job_Runner_Trigger::production()->arm_fallback() ) {
					WP_CLI::warning( 'The background worker could not be scheduled. Run `wp free-library jobs work` once.' );
				}
			} else {
				$report         = Free_Library_Source_Boundary_Migration::verify();
				$success_states = array( 'verified' );
			}

			WP_CLI::line( wp_json_encode( $report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
			if ( ! isset( $report['status'] ) || ! in_array( $report['status'], $success_states, true ) ) {
				WP_CLI::error( 'Source-boundary schema ' . $phase . ' did not reach a verified state.' );
				return;
			}
			WP_CLI::success( 'Free Library source-boundary schema ' . $phase . ' completed.' );
		}

		/**
		 * Reconciles explicit reading-workspace schema and legacy locator sort keys.
		 *
		 * ## OPTIONS
		 *
		 * <phase>
		 * : preflight, apply, or verify.
		 *
		 * [--yes]
		 * : Required for apply.
		 *
		 * [--cursor=<id>]
		 * : Resume apply after this annotation ID.
		 *
		 * [--limit=<number>]
		 * : Apply at most this many annotations (maximum 1000).
		 *
		 * @param array<array-key, mixed> $args Positional arguments supplied by WP-CLI.
		 * @param array<string, mixed>    $assoc_args Named arguments supplied by WP-CLI.
		 * @return void
		 * @subcommand reading-workspace-migration
		 */
		public function reading_workspace_migration( $args, $assoc_args ) {
			$phase = isset( $args[0] ) ? sanitize_key( $args[0] ) : '';
			if ( ! in_array( $phase, array( 'preflight', 'apply', 'verify' ), true ) ) {
				WP_CLI::error( 'Phase must be preflight, apply, or verify.' );
			}
			if ( 'apply' !== $phase && ( isset( $assoc_args['cursor'] ) || isset( $assoc_args['limit'] ) ) ) {
				WP_CLI::error( '--cursor and --limit are supported only for apply.' );
			}
			if ( 'apply' === $phase && ! isset( $assoc_args['yes'] ) ) {
				WP_CLI::error( 'Refusing to modify data without --yes. Run preflight and take a verified backup first.' );
			}

			if ( 'preflight' === $phase ) {
				$report = Free_Library_Reading_Workspace_Migration::preflight();
			} elseif ( 'apply' === $phase ) {
				$report = Free_Library_Reading_Workspace_Migration::apply(
					isset( $assoc_args['cursor'] ) ? (int) $assoc_args['cursor'] : 0,
					isset( $assoc_args['limit'] ) ? (int) $assoc_args['limit'] : Free_Library_Reading_Workspace_Migration::DEFAULT_LIMIT
				);
			} else {
				$report = Free_Library_Reading_Workspace_Migration::verify();
			}

			WP_CLI::line( wp_json_encode( $report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
			if ( ! empty( $report['errors'] ) || ( 'verify' === $phase && empty( $report['verified'] ) ) ) {
				WP_CLI::error( 'Reading workspace migration did not verify cleanly.' );
			}
			if ( 'apply' === $phase && ! empty( $report['next_cursor'] ) ) {
				WP_CLI::success( 'Free Library reading workspace migration apply batch completed; resume with --cursor=' . (int) $report['next_cursor'] . '.' );
				return;
			}
			WP_CLI::success( "Free Library reading workspace migration {$phase} completed." );
		}

		/**
		 * Migrates library media to custom storage folder.
		 *
		 * ## OPTIONS
		 *
		 * [--retry-cleanup=<ids>]
		 * : Retry cleanup for comma-separated WordPress attachment IDs without running the copy migration.
		 *
		 * [--write]
		 * : Copy files and update records. The default is a dry run.
		 *
		 * [--delete-source]
		 * : Request cleanup review after conversion. Originals are retained while reference-writer coordination is unavailable. Requires --write.
		 *
		 * [--offline-confirmed]
		 * : Deprecated compatibility flag; originals remain retained pending shared reference-writer coordination.
		 *
		 * ## EXAMPLES
		 *
		 *     wp free-library migrate_storage
		 *     wp free-library migrate_storage --write
		 *     wp free-library migrate_storage --write --delete-source --offline-confirmed
		 *     wp free-library migrate_storage --retry-cleanup=123,456 --write --delete-source --offline-confirmed
		 *
		 * @param array<array-key, mixed> $args Positional arguments supplied by WP-CLI.
		 * @param array<string, mixed>    $assoc_args Named arguments supplied by WP-CLI.
		 * @return void
		 */
		public function migrate_storage( $args, $assoc_args ) {
			$write             = isset( $assoc_args['write'] );
			$delete_source     = $write && isset( $assoc_args['delete-source'] );
			$offline_confirmed = isset( $assoc_args['offline-confirmed'] );

			if ( array_key_exists( 'retry-cleanup', $assoc_args ) ) {
				$raw_ids        = trim( (string) $assoc_args['retry-cleanup'] );
				$attachment_ids = array_values(
					array_filter(
						array_map( 'intval', preg_split( '/\s*,\s*/', $raw_ids ) ),
						static function ( $id ) {
							return $id > 0;
						}
					)
				);
				if ( empty( $attachment_ids ) ) {
					WP_CLI::error( 'Provide one or more positive attachment IDs for --retry-cleanup=<ids>.' );
					return;
				}
				if ( ! class_exists( 'Free_Library_Migration_Storage' ) ) {
					require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-migration-storage.php';
				}
				$report = Free_Library_Migration_Storage::retry_attachment_cleanup( $attachment_ids, ! $write, $delete_source, $offline_confirmed );
				WP_CLI::line( wp_json_encode( $report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
				if ( ! empty( $report['failed'] ) ) {
					WP_CLI::error( 'Cleanup retry completed with failures. Review the reported codes; original attachments were retained.' );
					return;
				}
				if ( ! empty( $report['cleanup_pending'] ) ) {
					WP_CLI::warning( 'Cleanup remains deferred. Review the reported codes; original attachments were retained.' );
					return;
				}
				WP_CLI::success( 'Cleanup inspection completed; original attachments were retained.' );
				return;
			}

			WP_CLI::log( 'Starting migration to custom storage...' . ( $write ? '' : ' (DRY RUN)' ) );

			if ( ! class_exists( 'Free_Library_Migration_Storage' ) ) {
				require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-migration-storage.php';
			}

			try {
				$report = Free_Library_Migration_Storage::migrate_all_media_to_custom_storage( ! $write, $delete_source, $offline_confirmed );
				WP_CLI::line( wp_json_encode( $report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
				if ( ! empty( $report['failed'] ) ) {
					WP_CLI::error( 'Migration completed with failures. Review the reported codes before retrying; original attachments were retained.' );
					return;
				}
				if ( ! empty( $report['cleanup_pending'] ) ) {
					WP_CLI::warning( 'Migration retained cleanup intent. Review the reported codes before retrying; original attachments were retained.' );
					return;
				}
				WP_CLI::success( $write ? 'Migration complete with no reported failures.' : 'Dry run complete. Re-run with --write to copy and update records.' );
			} catch ( Throwable $e ) {
				WP_CLI::error( 'Migration failed: ' . $e->getMessage() );
			}
		}

		/**
		 * Audits or queues Free Library cover derivative jobs.
		 *
		 * ## OPTIONS
		 *
		 * [--dry-run]
		 * : Perform a dry run without writing queue state.
		 *
		 * [--regenerate]
		 * : Re-queue existing derivatives into the preferred modern format when possible.
		 *
		 * [--delete-source]
		 * : Deprecated cleanup request; originals remain retained pending shared reference-writer coordination.
		 *
		 * [--offline-confirmed]
		 * : Deprecated compatibility flag; it does not authorize physical source deletion.
		 *
		 * [--process]
		 * : Process the queued jobs immediately after queuing them.
		 *
		 * [--limit=<number>]
		 * : Maximum number of queued jobs to process when --process is set.
		 *
		 * [--time-budget=<seconds>]
		 * : Maximum number of seconds to spend processing queued jobs when --process is set.
		 *
		 * ## EXAMPLES
		 *
		 *     wp free-library generate_thumbnails --dry-run
		 *     wp free-library generate_thumbnails --regenerate
		 *     wp free-library generate_thumbnails --regenerate --process --limit=20
		 *
		 * @param array<array-key, mixed> $args Positional arguments supplied by WP-CLI.
		 * @param array<string, mixed>    $assoc_args Named arguments supplied by WP-CLI.
		 * @return void
		 */
		public function generate_thumbnails( $args, $assoc_args ) {
			$dry_run           = isset( $assoc_args['dry-run'] );
			$regenerate        = isset( $assoc_args['regenerate'] );
			$delete_source     = isset( $assoc_args['delete-source'] );
			$offline_confirmed = isset( $assoc_args['offline-confirmed'] );
			$process           = isset( $assoc_args['process'] );
			$limit             = isset( $assoc_args['limit'] ) ? max( 1, (int) $assoc_args['limit'] ) : null;
			$time_budget       = isset( $assoc_args['time-budget'] ) ? max( 5, (int) $assoc_args['time-budget'] ) : null;
			WP_CLI::log( 'Starting Free Library cover derivative backfill...' . ( $dry_run ? ' (DRY RUN)' : '' ) . ( $regenerate ? ' (REGENERATE)' : '' ) . ( $delete_source ? ' (DELETE SOURCE)' : '' ) . ( $process ? ' (PROCESS)' : '' ) );

			try {
				$results = Free_Library_Migration::migrate_and_generate_thumbnails( $dry_run, $regenerate, $delete_source, $offline_confirmed );
				WP_CLI::line( wp_json_encode( $results, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
				if ( ! empty( $results['failed'] ) ) {
					WP_CLI::error( 'Cover backfill completed with failures. Review the structured report before retrying.' );
				} elseif ( ! empty( $results['cleanup_pending'] ) ) {
					WP_CLI::warning( 'Cover backfill completed with pending provider cleanup. Review the structured report before retrying.' );
				} else {
					WP_CLI::success(
						sprintf(
							'Cover backfill finished. Queued/Planned: %d, Skipped (already current): %d, Failed: %d',
							$results['success'],
							$results['skipped'],
							$results['failed']
						)
					);
				}

				if ( $process && ! $dry_run ) {
					$queue_results = Free_Library_Cover_Derivatives::process_queue( $limit, $time_budget );
					WP_CLI::success(
						sprintf(
							'Queue processing finished. Processed: %d, Success: %d, Failed: %d, Remaining: %d',
							$queue_results['processed'],
							$queue_results['success'],
							$queue_results['failed'],
							$queue_results['remaining']
						)
					);
				}
			} catch ( Exception $e ) {
				WP_CLI::error( 'Cover derivative backfill failed: ' . $e->getMessage() );
			}
		}

		/**
		 * Processes queued Free Library cover derivative jobs.
		 *
		 * ## OPTIONS
		 *
		 * [--limit=<number>]
		 * : Maximum number of queued jobs to process.
		 *
		 * [--time-budget=<seconds>]
		 * : Maximum number of seconds to spend processing queued jobs.
		 *
		 * ## EXAMPLES
		 *
		 *     wp free-library process_cover_queue
		 *     wp free-library process_cover_queue --limit=20 --time-budget=45
		 *
		 * @param array<array-key, mixed> $args Positional arguments supplied by WP-CLI.
		 * @param array<string, mixed>    $assoc_args Named arguments supplied by WP-CLI.
		 * @return void
		 */
		public function process_cover_queue( $args, $assoc_args ) {
			$limit       = isset( $assoc_args['limit'] ) ? max( 1, (int) $assoc_args['limit'] ) : null;
			$time_budget = isset( $assoc_args['time-budget'] ) ? max( 5, (int) $assoc_args['time-budget'] ) : null;

			WP_CLI::log( 'Processing queued Free Library cover derivatives...' );

			$results = Free_Library_Cover_Derivatives::process_queue( $limit, $time_budget );
			if ( ! empty( $results['locked'] ) ) {
				WP_CLI::warning( 'Cover derivative queue is already locked by another worker.' );
			}

			WP_CLI::success(
				sprintf(
					'Queue processing finished. Processed: %d, Success: %d, Failed: %d, Remaining: %d',
					$results['processed'],
					$results['success'],
					$results['failed'],
					$results['remaining']
				)
			);
		}

		/**
		 * Audits or generates aggregate covers for periodical records.
		 *
		 * Manual periodical covers are always retained. Generated collages use
		 * at most four public direct issue covers after the anonymous policy
		 * gates and the intentional periodical-issue subsidiary exception.
		 *
		 * ## OPTIONS
		 *
		 * <phase>
		 * : preflight, apply, or verify.
		 *
		 * [--yes]
		 * : Required for apply.
		 *
		 * [--process]
		 * : Process a bounded queue batch immediately after apply.
		 *
		 * [--limit=<number>]
		 * : Maximum queued periodicals to process (maximum 100).
		 *
		 * [--time-budget=<seconds>]
		 * : Maximum processing time in seconds (maximum 300).
		 *
		 * ## EXAMPLES
		 *
		 *     wp free-library periodical-cover-collages preflight
		 *     wp free-library periodical-cover-collages apply --yes --process
		 *     wp free-library periodical-cover-collages verify
		 *
		 * @param array<array-key, mixed> $args Positional arguments supplied by WP-CLI.
		 * @param array<string, mixed>    $assoc_args Named arguments supplied by WP-CLI.
		 * @return void
		 * @subcommand periodical-cover-collages
		 */
		public function periodical_cover_collages( $args, $assoc_args ) {
			$phase = isset( $args[0] ) ? sanitize_key( $args[0] ) : '';
			if ( ! in_array( $phase, array( 'preflight', 'apply', 'verify' ), true ) ) {
				WP_CLI::error( 'Phase must be preflight, apply, or verify.' );
			}
			if ( 'apply' === $phase && ! isset( $assoc_args['yes'] ) ) {
				WP_CLI::error( 'Refusing to generate periodical covers without --yes. Run preflight and take a verified backup first.' );
			}
			if ( 'apply' !== $phase && isset( $assoc_args['process'] ) ) {
				WP_CLI::error( '--process is supported only for apply.' );
			}
			if ( ( isset( $assoc_args['limit'] ) || isset( $assoc_args['time-budget'] ) ) && ( 'apply' !== $phase || ! isset( $assoc_args['process'] ) ) ) {
				WP_CLI::error( '--limit and --time-budget require apply --process.' );
			}

			if ( 'apply' === $phase ) {
				$report = Free_Library_Periodical_Cover_Collage::queue_all_periodicals();
				if ( is_wp_error( $report ) ) {
					WP_CLI::error( $report->get_error_message() );
				}
				if ( isset( $assoc_args['process'] ) ) {
					$limit                = isset( $assoc_args['limit'] ) ? max( 1, min( 100, (int) $assoc_args['limit'] ) ) : 100;
					$time_budget          = isset( $assoc_args['time-budget'] ) ? max( 5, min( 300, (int) $assoc_args['time-budget'] ) ) : 120;
					$report['processing'] = Free_Library_Periodical_Cover_Collage::process_queue( $limit, $time_budget );
				}
				$report['audit'] = Free_Library_Periodical_Cover_Collage::audit_all_periodicals();
			} else {
				$report = Free_Library_Periodical_Cover_Collage::audit_all_periodicals();
			}

			if ( is_wp_error( $report ) ) {
				WP_CLI::error( $report->get_error_message() );
			}
			WP_CLI::line( wp_json_encode( $report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
			$audit = 'apply' === $phase ? $report['audit'] : $report;
			if ( is_wp_error( $audit ) ) {
				WP_CLI::error( $audit->get_error_message() );
			}
			$counts = $audit['counts'];
			$queue  = $audit['queue'];
			if (
				! empty( $report['errors'] )
				|| ! empty( $report['processing']['failed'] )
				|| ! empty( $report['processing']['locked'] )
				|| ! empty( $queue['invalid'] )
				|| ! empty( $queue['terminal'] )
				|| ! empty( $counts['error'] )
				|| ( 'verify' === $phase && ( ! empty( $counts['missing'] ) || ! empty( $counts['stale'] ) ) )
			) {
				WP_CLI::error( 'Periodical cover reconciliation did not verify cleanly.' );
			}
			WP_CLI::success( "Free Library periodical cover {$phase} completed." );
		}

		/**
		 * Reconciles local files and covers with item visibility.
		 *
		 * ## OPTIONS
		 *
		 * [--cursor=<id>]
		 * : Resume scan after this item ID.
		 *
		 * [--limit=<number>]
		 * : Scan at most this many items (maximum 500).
		 *
		 * [--write]
		 * : Copy files and update records. The default is a dry run.
		 *
		 * [--delete-source]
		 * : Request cleanup review after conversion. Originals are retained while reference-writer coordination is unavailable. Requires --write.
		 *
		 * [--sync-external]
		 * : Reconcile unencrypted Drive files. Encrypted Drive blobs always remain provider-backed. Disabled by default for cloned environments.
		 *
		 * @param array<mixed>        $args Positional WP-CLI arguments.
		 * @param array<string,mixed> $assoc_args Named WP-CLI arguments.
		 * @return void
		 */
		public function reconcile_media_storage( $args, $assoc_args ) {
			$cursor        = isset( $assoc_args['cursor'] ) ? max( 0, (int) $assoc_args['cursor'] ) : 0;
			$limit         = isset( $assoc_args['limit'] ) ? max( 1, min( 500, (int) $assoc_args['limit'] ) ) : 100;
			$write         = isset( $assoc_args['write'] );
			$delete_source = $write && isset( $assoc_args['delete-source'] );
			$sync_external = isset( $assoc_args['sync-external'] );
			$results       = Free_Library_Media_Storage_Migration::scan( $cursor, $limit, ! $write, $delete_source, $sync_external );
			if ( is_wp_error( $results ) ) {
				WP_CLI::error( $results->get_error_message() );
				return;
			}
			WP_CLI::line( wp_json_encode( $results, JSON_PRETTY_PRINT ) );
			if ( ! empty( $results['failed'] ) ) {
				WP_CLI::error( 'Media storage reconciliation completed with failures.' );
				return;
			}
			WP_CLI::success( $write ? 'Media storage reconciliation completed.' : 'Dry run completed.' );
		}

		/**
		 * Audits video archive and canonical YouTube source metadata without writes.
		 *
		 * ## EXAMPLES
		 *
		 *     wp free-library audit_video_storage
		 *
		 * @param array<mixed>        $args Positional arguments supplied by WP-CLI.
		 * @param array<string,mixed> $assoc_args Named arguments supplied by WP-CLI.
		 * @return void
		 */
		public function audit_video_storage( $args, $assoc_args ) {
			global $wpdb;

			$failed              = false;
			$restore_suppression = null;
			$suppression_changed = false;
			$report              = array();
			unset( $args, $assoc_args );
			$reject         = static function (): never {
				throw new UnexpectedValueException( 'Video storage audit could not read canonical storage metadata safely.' );
			};
			$parse_integer  = static function ( $value, bool $positive = false ) use ( $reject ): int {
				if ( is_int( $value ) ) {
					$integer = $value;
				} else {
					if ( ! is_string( $value ) || 1 !== preg_match( '/\A(?:0|[1-9][0-9]*)\z/D', $value ) ) {
						$reject();
					}
					$maximum = (string) PHP_INT_MAX;
					if ( strlen( $value ) > strlen( $maximum ) || ( strlen( $value ) === strlen( $maximum ) && strcmp( $value, $maximum ) > 0 ) ) {
						$reject();
					}
					$integer = (int) $value;
				}
				if ( $integer < 0 || ( $positive && 0 === $integer ) ) {
					$reject();
				}
				return $integer;
			};
			$read_rows      = static function ( $query ) use ( $wpdb, $reject ): array {
				if ( ! is_string( $query ) ) {
					$reject();
				}
				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- The only three callers pass prepared fixed SQL; fresh live reads are required for this storage census.
				$rows = $wpdb->get_results( $query, ARRAY_A );
				if (
					! is_array( $rows ) ||
					! array_is_list( $rows ) ||
					! is_string( $wpdb->last_error ) ||
					'' !== $wpdb->last_error ||
					! is_int( $wpdb->num_rows ) ||
					0 > $wpdb->num_rows ||
					count( $rows ) !== $wpdb->num_rows
				) {
					$reject();
				}
				return $rows;
			};
			$read_counts    = static function ( $query, array $fields ) use ( $parse_integer, $read_rows, $reject ): array {
				$rows = $read_rows( $query );
				if ( 1 !== count( $rows ) || ! is_array( $rows[0] ) || array_keys( $rows[0] ) !== $fields ) {
					$reject();
				}
				$counts = array();
				foreach ( $fields as $field ) {
					$counts[ $field ] = $parse_integer( $rows[0][ $field ] );
				}
				return $counts;
			};
			$summary_fields = array(
				'video_items',
				'items_with_ready_youtube_source',
				'items_with_youtube_source_needing_review',
				'items_without_youtube_source',
			);
			$archive_fields = array(
				'drive_archive_versions',
				'encrypted_drive_archive_versions',
				'unencrypted_drive_archive_versions',
				'local_archive_versions',
			);

			try {
				$restore_suppression = $wpdb->suppress_errors( true );
				if ( ! is_bool( $restore_suppression ) ) {
					$reject();
				}
				$suppression_changed = true;

				$items    = Free_Library_Database::instance()->get_table_name( 'items' );
				$versions = Free_Library_Database::instance()->get_table_name( 'item_versions' );

				// item_versions.file_type may contain a MIME value (there is no separate
				// MIME column). Preserve the legacy extension and filename census too.
				$video_condition    =
					"(LOWER(COALESCE(v.file_type, '')) IN ('mp4','m4v','mov','webm','ogv','avi','wmv','mpg','mpeg','mkv','3gp','3g2','video') " .
					"OR LOWER(COALESCE(v.original_filename, '')) REGEXP '\\\\.(mp4|m4v|mov|webm|ogv|avi|wmv|mpg|mpeg|mkv|3gp|3g2)(\\\\.enc)?$' " .
					"OR LEFT(LOWER(COALESCE(v.file_type, '')), 6) = 'video/')";
				$youtube_condition  = "CAST(v.source_type AS BINARY) = CAST('youtube' AS BINARY)";
				$eligible_condition = $youtube_condition .
					" AND CAST(v.version_role AS BINARY) IN (CAST('main' AS BINARY), CAST('dub' AS BINARY)) " .
					"AND CAST(v.readiness_status AS BINARY) = CAST('ready' AS BINARY) " .
					"AND LOWER(TRIM(COALESCE(v.source_value, ''))) NOT IN ('', '0', 'null', 'undefined')";
				$summary_query      =
					'SELECT COUNT(*) AS video_items, ' .
					'COALESCE(SUM(candidate.has_ready_youtube_source), 0) AS items_with_ready_youtube_source, ' .
					'COALESCE(SUM(candidate.has_youtube_source AND NOT candidate.has_ready_youtube_source), 0) AS items_with_youtube_source_needing_review, ' .
					'COALESCE(SUM(NOT candidate.has_youtube_source), 0) AS items_without_youtube_source ' .
					'FROM (SELECT i.id, ' .
					'MAX(CASE WHEN ' . $eligible_condition . ' THEN 1 ELSE 0 END) AS has_ready_youtube_source, ' .
					'MAX(CASE WHEN ' . $youtube_condition . ' THEN 1 ELSE 0 END) AS has_youtube_source ' .
					'FROM %i AS i INNER JOIN %i AS v ON v.item_id = i.id ' .
					'WHERE ' . $video_condition . ' OR ' . $youtube_condition . ' ' .
					'GROUP BY i.id) AS candidate';
				$archive_query      =
					"SELECT COALESCE(SUM(CASE WHEN CAST(v.source_type AS BINARY) = CAST('google_drive' AS BINARY) THEN 1 ELSE 0 END), 0) AS drive_archive_versions, " .
					"COALESCE(SUM(CASE WHEN CAST(v.source_type AS BINARY) = CAST('google_drive' AS BINARY) AND v.is_encrypted = 1 THEN 1 ELSE 0 END), 0) AS encrypted_drive_archive_versions, " .
					"COALESCE(SUM(CASE WHEN CAST(v.source_type AS BINARY) = CAST('google_drive' AS BINARY) AND v.is_encrypted = 0 THEN 1 ELSE 0 END), 0) AS unencrypted_drive_archive_versions, " .
					"COALESCE(SUM(CASE WHEN CAST(v.source_type AS BINARY) = CAST('local_file' AS BINARY) THEN 1 ELSE 0 END), 0) AS local_archive_versions " .
					'FROM %i AS v ' .
					'WHERE (' . $video_condition . ") AND CAST(v.source_type AS BINARY) IN (CAST('google_drive' AS BINARY), CAST('local_file' AS BINARY))";
				$sample_query       =
					'SELECT i.id AS id FROM %i AS i ' .
					'WHERE EXISTS (SELECT 1 FROM %i AS v WHERE v.item_id = i.id AND (' . $video_condition . ' OR ' . $youtube_condition . ')) ' .
					'AND EXISTS (SELECT 1 FROM %i AS v WHERE v.item_id = i.id AND ' . $youtube_condition . ') ' .
					'AND NOT EXISTS (SELECT 1 FROM %i AS v WHERE v.item_id = i.id AND ' . $eligible_condition . ') ' .
					'ORDER BY i.id DESC LIMIT 50';

				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Fixed SQL fragments with only canonical table identifiers as placeholders.
				$summary = $read_counts( $wpdb->prepare( $summary_query, $items, $versions ), $summary_fields );
				if ( $summary['video_items'] !== $summary['items_with_ready_youtube_source'] + $summary['items_with_youtube_source_needing_review'] + $summary['items_without_youtube_source'] ) {
					$reject();
				}
				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Fixed SQL fragments with the canonical versions table identifier as a placeholder.
				$archives = $read_counts( $wpdb->prepare( $archive_query, $versions ), $archive_fields );
				if ( $archives['encrypted_drive_archive_versions'] + $archives['unencrypted_drive_archive_versions'] > $archives['drive_archive_versions'] ) {
					$reject();
				}
				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Fixed SQL fragments with canonical table identifiers as placeholders.
				$sample_rows = $read_rows( $wpdb->prepare( $sample_query, $items, $versions, $versions, $versions ) );
				if ( 50 < count( $sample_rows ) ) {
					$reject();
				}
				$review_sample = array();
				$previous_id   = null;
				foreach ( $sample_rows as $row ) {
					if ( ! is_array( $row ) || array( 'id' ) !== array_keys( $row ) ) {
						$reject();
					}
					$id = $parse_integer( $row['id'], true );
					if ( null !== $previous_id && $id >= $previous_id ) {
						$reject();
					}
					$review_sample[] = array( 'id' => $id );
					$previous_id     = $id;
				}
				if ( count( $review_sample ) !== min( 50, $summary['items_with_youtube_source_needing_review'] ) ) {
					$reject();
				}
				$report = array_merge(
					$summary,
					$archives,
					array(
						'youtube_sources_needing_review' => $review_sample,
						'youtube_remote_state_verified'  => false,
					)
				);
			} catch ( Throwable ) {
				$failed = true;
			} finally {
				if ( $suppression_changed ) {
					try {
						if ( true !== $wpdb->suppress_errors( $restore_suppression ) ) {
							$failed = true;
						}
					} catch ( Throwable ) {
						$failed = true;
					}
				}
			}

			if ( $failed ) {
				WP_CLI::error( 'Video storage audit could not read canonical storage metadata safely.' );
				return;
			}

			$json = wp_json_encode( $report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
			if ( ! is_string( $json ) ) {
				WP_CLI::error( 'Video storage audit could not be reported safely.' );
				return;
			}
			WP_CLI::line( $json );
			WP_CLI::success( 'Video storage audit completed. No files or records were changed.' );
		}

		/**
		 * Streams a portable catalogue export to standard output or one private file.
		 *
		 * ## OPTIONS
		 *
		 * [--section=<section>]
		 * : One section name; every section in canonical order when omitted.
		 *
		 * [--scope=<scope>]
		 * : all (default) or public.
		 *
		 * [--output=<path>]
		 * : New absolute private file path; standard output when omitted.
		 *
		 * ## EXAMPLES
		 *
		 *     wp free-library catalogue-export --scope=public --output=/srv/private/catalogue.ndjson
		 *
		 * Requires a current administrator. The export is read-only; --output writes only
		 * one new mode-0600 file in an existing private directory and never prints its path.
		 *
		 * @param mixed $args Positional arguments supplied by WP-CLI.
		 * @param mixed $assoc_args Named arguments supplied by WP-CLI.
		 * @return void
		 * @subcommand catalogue-export
		 */
		public function catalogue_export( $args, $assoc_args ) {
			$handle = null;
			$owned  = null;
			// WP_CLI::error() ends the process, so the finally block below is not
			// reached on a refusal: release the partially written file first.
			$release_owned = static function ( $handle, $owned ): void {
				if ( is_resource( $handle ) ) {
					@fclose( $handle );
				}
				if ( ! is_array( $owned ) ) {
					return;
				}
				clearstatcache( true, $owned[0] );
				$current = @lstat( $owned[0] );
				if ( is_array( $current ) && $current['dev'] === $owned[1] && $current['ino'] === $owned[2] ) {
					@unlink( $owned[0] );
				}
			};
			$fail = static function () use ( $release_owned, &$handle, &$owned ): void {
				$release_owned( $handle, $owned );
				WP_CLI::error( __( 'The catalogue export could not be completed safely.', 'free-library' ) );
			};

			if ( ! is_array( $args ) || array() !== $args || ! is_array( $assoc_args ) ) {
				$fail();
				return;
			}
			$section = $assoc_args['section'] ?? null;
			$scope   = $assoc_args['scope'] ?? 'all';
			$output  = $assoc_args['output'] ?? null;
			if ( ! empty( array_diff( array_keys( $assoc_args ), array( 'section', 'scope', 'output' ) ) ) ) {
				$fail();
				return;
			}
			if ( ! class_exists( 'Free_Library_Catalogue_Export_Service' ) ) {
				$fail();
				return;
			}
			if ( null !== $section && ( ! is_string( $section ) || ! in_array( $section, Free_Library_Catalogue_Export_Service::sections(), true ) ) ) {
				$fail();
				return;
			}
			if ( ! is_string( $scope ) || ! in_array( $scope, array( 'all', 'public' ), true ) ) {
				$fail();
				return;
			}
			if ( null !== $output && ( ! is_string( $output ) || ! Free_Library_Private_Maintenance_Manifest_File::is_private_output_path( $output ) ) ) {
				$fail();
				return;
			}
			$actor = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
			if ( $actor < 1 || ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_options' ) ) {
				WP_CLI::error( __( 'Only an administrator may export the catalogue.', 'free-library' ) );
				return;
			}
			try {
				$service = new Free_Library_Catalogue_Export_Service( $scope );
			} catch ( InvalidArgumentException $error ) {
				$fail();
				return;
			}

			$write_failed = false;
			$bytes        = 0;
			$digest       = hash_init( 'sha256' );
			try {
				if ( null !== $output ) {
					$handle = @fopen( $output, 'x+b' );
					if ( ! is_resource( $handle ) ) {
						$fail();
						return;
					}
					$opened = @fstat( $handle );
					if ( ! is_array( $opened ) ) {
						$fail();
						return;
					}
					$owned     = array( $output, $opened['dev'], $opened['ino'] );
					$path_stat = @lstat( $output );
					if ( ! is_array( $path_stat ) || $opened['dev'] !== $path_stat['dev'] || $opened['ino'] !== $path_stat['ino'] || ! @chmod( $output, 0600 ) ) {
						$fail();
						return;
					}
				}
				$emit = static function ( string $line ) use ( &$handle, &$write_failed, &$bytes, $digest ): bool {
					hash_update( $digest, $line );
					if ( ! is_resource( $handle ) ) {
						WP_CLI::line( rtrim( $line, "\n" ) );
						return true;
					}
					$length  = strlen( $line );
					$written = 0;
					for ( $attempt = 0; $attempt < 64 && $written < $length; $attempt++ ) {
						$progress = @fwrite( $handle, substr( $line, $written ) );
						if ( ! is_int( $progress ) || $progress < 1 || $progress > $length - $written ) {
							$write_failed = true;
							return false;
						}
						$written += $progress;
					}
					if ( $written !== $length ) {
						$write_failed = true;
						return false;
					}
					$bytes += $written;
					return true;
				};
				$result = $service->stream( $emit, $section );
				if ( is_wp_error( $result ) || $write_failed ) {
					$fail();
					return;
				}
				if ( ! is_resource( $handle ) ) {
					hash_final( $digest );
					return;
				}
				$flushed = @fflush( $handle ) && ( ! function_exists( 'fsync' ) || @fsync( $handle ) );
				$closed  = @fclose( $handle );
				$handle  = null;
				$readback = @hash_file( 'sha256', $output );
				if ( ! $flushed || ! $closed || ! is_string( $readback ) || ! hash_equals( hash_final( $digest ), $readback ) ) {
					$fail();
					return;
				}
				$owned = null; // The verified artifact now belongs to the operator.
				// translators: %s: size of the written export file, for example "12 KB".
				WP_CLI::success( sprintf( __( 'Catalogue export written to the private output file (%s).', 'free-library' ), size_format( $bytes ) ) );
			} finally {
				$release_owned( $handle, $owned );
			}
		}

		/**
		 * Fills the anonymous read cache with what the first catalogue page preloads.
		 *
		 * The deploy scripts run this after each swap, so the first signed-out
		 * Library pages rendered (which Cloudflare keeps for ten minutes) carry
		 * their facets and highlights. Reads run as a signed-out visitor whatever
		 * --user says. Changes no content.
		 *
		 * ## EXAMPLES
		 *
		 *     wp free-library warm-public-reads
		 *
		 * @param array<array-key, mixed> $args Positional arguments supplied by WP-CLI.
		 * @param array<string, mixed>    $assoc_args Named arguments supplied by WP-CLI.
		 * @return void
		 * @subcommand warm-public-reads
		 */
		public function warm_public_reads( $args, $assoc_args ) {
			unset( $args, $assoc_args );
			$previous_user = get_current_user_id();
			wp_set_current_user( 0 );
			$started = microtime( true );
			try {
				// A site that switched the read cache off has nothing to fill.
				if ( ! free_library_public_cache_enabled() || free_library_public_read_cache_ttl() < 1 ) {
					WP_CLI::success( 'Nothing to warm: the public read cache is off.' );
					return;
				}
				$languages = Free_Library_Catalogue_Seed_Service::seed_languages();
				$results   = Free_Library_Catalogue_Seed_Service::warm_preloads( $languages );
			} finally {
				wp_set_current_user( $previous_user );
			}
			$cold = array();
			foreach ( $results as $row ) {
				if ( ! $row['ready'] ) {
					$cold[] = $row['read'] . ( '' !== $row['lang'] ? ' (' . $row['lang'] . ')' : '' );
				}
			}
			$summary = sprintf( '%d of %d catalogue reads cached in %.1f s.', count( $results ) - count( $cold ), count( $results ), microtime( true ) - $started );
			if ( array() === $results ) {
				WP_CLI::success( array() === $languages ? 'Nothing to warm: no catalogue language is offered.' : 'Nothing to warm: the catalogue is not public.' );
				return;
			}
			if ( array() !== $cold ) {
				WP_CLI::error( $summary . ' Not cached: ' . implode( ', ', $cold ) . '.' );
			}
			WP_CLI::success( $summary );
		}
	}

	WP_CLI::add_command( 'free-library', 'Free_Library_CLI' );
	require_once __DIR__ . '/class-free-library-youtube-conversion-cli.php';
	WP_CLI::add_command( 'free-library youtube-conversion', 'Free_Library_YouTube_Conversion_CLI' );
	require_once __DIR__ . '/class-free-library-translation-retirement-cli.php';
	WP_CLI::add_command( 'free-library translation-retirement', 'Free_Library_Translation_Retirement_CLI' );
	require_once __DIR__ . '/class-free-library-translation-review-cli.php';
	WP_CLI::add_command( 'free-library review', 'Free_Library_Translation_Review_CLI' );
	require_once __DIR__ . '/class-free-library-jobs-cli.php';
	WP_CLI::add_command( 'free-library jobs', 'Free_Library_Jobs_CLI' );
	require_once __DIR__ . '/class-free-library-setup-cli.php';
	WP_CLI::add_command( 'free-library setup', 'Free_Library_Setup_CLI' );
	require_once __DIR__ . '/class-free-library-sources-cli.php';
	WP_CLI::add_command( 'free-library sources', 'Free_Library_Sources_CLI' );
	require_once __DIR__ . '/class-free-library-stored-files-cli.php';
	WP_CLI::add_command( 'free-library files', 'Free_Library_Stored_Files_CLI' );
	require_once __DIR__ . '/class-free-library-move-cli.php';
	WP_CLI::add_command( 'free-library move', 'Free_Library_Move_CLI' );
	require_once __DIR__ . '/class-free-library-people-lookup-cli.php';
	WP_CLI::add_command( 'free-library people', 'Free_Library_People_Lookup_CLI' );
}

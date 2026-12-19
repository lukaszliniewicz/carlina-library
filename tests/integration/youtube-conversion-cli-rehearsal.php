<?php
/**
 * Actual WP-CLI interruption/replay through source bootstrap with capped native state proofs.
 *
 * @package FreeLibraryTests
 */

// phpcs:disable Squiz.Commenting.FunctionComment -- Private fixed native fixture functions and closures are not runtime APIs.
// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Complete uncached native preimages, receipts and exact guarded cleanup are the experiment evidence.
// phpcs:disable WordPress.WP.AlternativeFunctions -- Real owned private files/process barriers are required; no runtime/provider filesystem operation occurs.
// phpcs:disable WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_open,WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_get_status,WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_terminate,WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_close -- Only fresh owned disposable WP-CLI children are launched, bounded and reaped.
// phpcs:disable WordPress.PHP.YodaConditions.NotYoda -- Exact captured experiment preimages are compared to independently observed rows.
declare( strict_types=1 );

/**
 * Finite child-side checks without loading the recursively executable parent.
 *
 * @throws RuntimeException When the fixed child protocol fails.
 */
function editorial_youtube_cli_child_check( bool $condition ): void {
	if ( ! $condition ) {
		throw new RuntimeException( 'youtube_cli_child_protocol_failed' );
	}
}

/** Exclusively create one bounded private marker in the parent's owned directory. */
function editorial_youtube_cli_marker( string $path, array $value ): void {
	$bytes   = json_encode( $value, JSON_THROW_ON_ERROR );
	$pending = $path . '.pending';
	editorial_youtube_cli_child_check( strlen( $bytes ) <= 4096 && ! file_exists( $path ) && ! file_exists( $pending ) );
	$previous_umask = umask( 0077 );
	try {
		$stream = fopen( $pending, 'x+b' );
	} finally {
		umask( $previous_umask );
	}
	editorial_youtube_cli_child_check( is_resource( $stream ) );
	try {
		editorial_youtube_cli_child_check( chmod( $pending, 0600 ) && strlen( $bytes ) === fwrite( $stream, $bytes ) && fflush( $stream ) );
	} finally {
		fclose( $stream );
	}
	// Publish only complete marker bytes; the parent never observes an open empty marker.
	editorial_youtube_cli_child_check( ! file_exists( $path ) && rename( $pending, $path ) );
}

// The disposable child requires the plugin source bootstrap; normal package loading
// is proved separately by the historical upgrade rehearsal.
if ( defined( 'WP_CLI' ) && WP_CLI ) {
	if ( ! defined( 'DISABLE_WP_CRON' ) ) {
		define( 'DISABLE_WP_CRON', true );
	}
	WP_CLI::add_hook(
		'after_wp_load',
		static function (): void {
			$directory   = (string) getenv( 'FL_YOUTUBE_CLI_DIRECTORY' );
			$index       = (string) getenv( 'FL_YOUTUBE_CLI_INDEX' );
			$actor       = (string) getenv( 'FL_YOUTUBE_CLI_ACTOR' );
			$pause       = (string) getenv( 'FL_YOUTUBE_CLI_PAUSE' );
			$action      = (string) getenv( 'FL_YOUTUBE_CLI_ACTION' );
			$is_audit    = 'audit' === $action;
			$valid_index = $is_audit ? in_array( $index, array( '8', '9' ), true ) : 1 === preg_match( '/\A[0-7]\z/D', $index );
			$valid_pause = $is_audit ? '' === $pause : in_array( $pause, array( '', 'apply', 'restore' ), true );
			editorial_youtube_cli_child_check( 'youtube-conversion-cli' === getenv( 'FL_EDITORIAL_REHEARSAL_SCOPE' ) && '1' === getenv( 'EDITORIAL_REHEARSAL_WORKER' ) && 1 === preg_match( '~\A/tmp/free-library-youtube-cli-native-[a-f0-9]{12}\z~D', $directory ) && $valid_index && 1 === preg_match( '/\A[1-9][0-9]*\z/D', $actor ) && in_array( $action, array( 'conversion', 'audit' ), true ) && $valid_pause && realpath( $directory ) === $directory && 0700 === ( fileperms( $directory ) & 07777 ) );
			editorial_youtube_cli_child_check( ! defined( 'WP_INSTALLING' ) && get_current_user_id() > 0 && (string) get_current_user_id() === $actor && true === DISABLE_WP_CRON && did_action( 'init' ) > 0 );
			add_filter(
				'pre_http_request',
				static function () use ( $directory, $index ) {
					editorial_youtube_cli_marker( $directory . '/http-' . $index . '.json', array( 'attempted' => true ) );
					return new WP_Error( 'youtube_cli_http_forbidden', 'Fixture HTTP is forbidden.' );
				},
				PHP_INT_MAX
			);
			require_once '/fixtures/free-library/free-library.php';
			editorial_youtube_cli_child_check( ! class_exists( 'IARF_LMS_Loader', false ) && ! function_exists( 'iarf_user_is_approved' ) );
			if ( '' !== $pause ) {
				/** Intercept only AFTER the actual native conversion COMMIT succeeded. */
				$database = new class( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST ) extends wpdb {
					/**
					 * Exact private owned marker path.
					 *
					 * @var string
					 */
					public string $marker = '';
					/**
					 * Demonstrated native session identity.
					 *
					 * @var int
					 */
					public int $connection = 0;
					/**
					 * Whether the one real commit barrier was used.
					 *
					 * @var bool
					 */
					public bool $observed = false;
					public function query( $query ) {
						$result = parent::query( $query );
						if ( ! $this->observed && '' !== $this->marker && 'COMMIT AND NO CHAIN NO RELEASE' === $query && 0 === $result && '' === $this->last_error ) {
							$this->observed = true;
							editorial_youtube_cli_marker(
								$this->marker,
								array(
									'pid'        => getmypid(),
									'connection' => $this->connection,
									'committed'  => true,
								)
							);
							$deadline = microtime( true ) + 30.0;
							while ( microtime( true ) < $deadline ) {
								usleep( 10000 );
							}
							// Bounded barrier expiry exits without returning a false acknowledgement, cache work or output.
							exit( 97 );
						}
						return $result;
					}
				};
				$database->set_prefix( $GLOBALS['wpdb']->prefix );
				$database->connection = (int) $database->get_var( 'SELECT CONNECTION_ID()' );
				$database->marker     = $directory . '/commit-' . $index . '.json';
				$GLOBALS['wpdb']      = $database; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Only the disposable child selects its actual observed native session.
			}
			$connection = (int) $GLOBALS['wpdb']->get_var( 'SELECT CONNECTION_ID()' );
			editorial_youtube_cli_child_check( $connection > 0 && '' === $GLOBALS['wpdb']->last_error );
			editorial_youtube_cli_marker(
				$directory . '/session-' . $index . '.json',
				array(
					'pid'        => getmypid(),
					'connection' => $connection,
					'actor'      => get_current_user_id(),
				)
			);
			editorial_youtube_cli_child_check( class_exists( 'Free_Library_YouTube_Conversion_CLI', false ) );
		}
	);
}

/** Canonical scalar/list-preserving JSON matching immutable core receipt bytes. */
function editorial_youtube_cli_json( mixed $value ): string {
	$sort = static function ( mixed $entry ) use ( &$sort ): mixed {
		if ( is_array( $entry ) ) {
			if ( ! array_is_list( $entry ) ) {
				ksort( $entry, SORT_STRING );
			}
			return array_map( $sort, $entry );
		}
		return $entry;
	};
	return json_encode( $sort( $value ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION );
}

/** Bound and witness only an owned regular private file, excluding read atime. */
function editorial_youtube_cli_file( string $path, int $limit = 65536 ): array {
	clearstatcache( true, $path );
	editorial_rehearsal_assert( is_file( $path ) && ! is_link( $path ), 'youtube_cli:private_file_missing' );
	$stat = lstat( $path );
	editorial_rehearsal_assert( is_array( $stat ) && 0100000 === ( $stat['mode'] & 0170000 ) && 0600 === ( $stat['mode'] & 07777 ) && $stat['size'] <= $limit && $stat['uid'] === posix_geteuid(), 'youtube_cli:private_file_invalid' );
	$bytes = file_get_contents( $path, false, null, 0, $limit + 1 );
	editorial_rehearsal_assert( is_string( $bytes ) && strlen( $bytes ) === $stat['size'], 'youtube_cli:private_file_read_failed' );
	return array(
		'bytes'    => $bytes,
		'identity' => array_intersect_key( $stat, array_flip( array( 'dev', 'ino', 'uid', 'mode', 'size', 'mtime', 'ctime' ) ) ),
	);
}

/** Fresh bounded WP-CLI process; interruption occurs only after independent proof. */
function editorial_youtube_cli_process(
	string $directory,
	int $index,
	int $actor,
	array $arguments,
	string $pause,
	?callable $committed,
	array &$pids,
	array &$sessions,
	array &$files,
	bool $bootstrap = false,
	bool $audit = false
): array {
	$valid_index = $audit ? in_array( $index, array( 8, 9 ), true ) : $index >= 0 && $index <= 7;
	$valid_audit = ! $audit || ( array( 'audit_video_storage' ) === $arguments && '' === $pause && null === $committed && ! $bootstrap );
	editorial_rehearsal_assert( $valid_index && $valid_audit && hash_file( 'sha256', '/fixtures/wp-cli.phar' ) === 'ce34ddd838f7351d6759068d09793f26755463b4a4610a5a5c0a97b68220d85c', 'youtube_cli:pinned_runtime_missing' );
	foreach ( array( 'stdout', 'stderr' ) as $name ) {
		$path = $directory . '/' . $name . '-' . $index;
		editorial_rehearsal_assert( ! file_exists( $path ) && 0 === file_put_contents( $path, '' ) && chmod( $path, 0600 ), 'youtube_cli:private_output_setup_failed' );
		$files[ $path ] = editorial_youtube_cli_file( $path )['identity'];
	}
	$environment = getenv();
	editorial_rehearsal_assert( is_array( $environment ), 'youtube_cli:environment_unavailable' );
	$environment = array_merge(
		$environment,
		array(
			'WP_CLI_CONFIG_PATH'           => '/dev/null',
			'FL_EDITORIAL_REHEARSAL_SCOPE' => 'youtube-conversion-cli',
			'EDITORIAL_REHEARSAL_WORKER'   => '1',
			'FL_YOUTUBE_CLI_DIRECTORY'     => $directory,
			'FL_YOUTUBE_CLI_INDEX'         => (string) $index,
			'FL_YOUTUBE_CLI_ACTOR'         => (string) $actor,
			'FL_YOUTUBE_CLI_PAUSE'         => $pause,
			'FL_YOUTUBE_CLI_ACTION'        => $audit ? 'audit' : 'conversion',
		)
	);
	$argv        = array_merge( array( PHP_BINARY, '/fixtures/wp-cli.phar', '--skip-packages', '--no-color', '--allow-root', '--path=/var/www/html', '--skip-plugins', '--skip-themes', '--user=' . $actor, '--require=/fixtures/youtube-conversion-cli-rehearsal.php' ), $bootstrap ? array() : array( 'free-library' ), $arguments );
	$process     = proc_open(
		$argv,
		array(
			0 => array( 'file', '/dev/null', 'r' ),
			1 => array( 'file', $directory . '/stdout-' . $index, 'w' ),
			2 => array( 'file', $directory . '/stderr-' . $index, 'w' ),
		),
		$pipes,
		'/var/www/html',
		$environment,
		array( 'bypass_shell' => true )
	);
	editorial_rehearsal_assert( is_resource( $process ), 'youtube_cli:child_launch_failed' );
	$started  = microtime( true );
	$deadline = $started + 30.0;
	$killed   = false;
	$status   = proc_get_status( $process );
	try {
		editorial_rehearsal_assert( is_int( $status['pid'] ) && $status['pid'] > 0 && ! in_array( $status['pid'], $pids, true ), 'youtube_cli:child_identity_reused' );
		$pids[] = $status['pid'];
		do {
			foreach ( array( 'stdout', 'stderr' ) as $name ) {
				editorial_youtube_cli_file( $directory . '/' . $name . '-' . $index );
			}
			if ( ! $killed && '' !== $pause && is_file( $directory . '/commit-' . $index . '.json' ) ) {
				$marker_path           = $directory . '/commit-' . $index . '.json';
				$marker_file           = editorial_youtube_cli_file( $marker_path, 4096 );
				$files[ $marker_path ] = $marker_file['identity'];
				$marker                = json_decode( $marker_file['bytes'], true, 16, JSON_THROW_ON_ERROR );
				$session_file          = editorial_youtube_cli_file( $directory . '/session-' . $index . '.json', 4096 );
				$session               = json_decode( $session_file['bytes'], true, 16, JSON_THROW_ON_ERROR );
				editorial_rehearsal_assert(
					array(
						'pid'        => $status['pid'],
						'connection' => $session['connection'],
						'committed'  => true,
					) === $marker && is_callable( $committed ) && $status['running'],
					'youtube_cli:real_commit_marker_changed'
				);
				$committed();
				editorial_rehearsal_assert( microtime( true ) < $deadline && proc_terminate( $process, 9 ), 'youtube_cli:owned_sigkill_failed' );
				$killed = true;
			}
			$status = proc_get_status( $process );
			if ( ! $status['running'] ) {
				break;
			}
			usleep( 10000 );
		} while ( microtime( true ) < $deadline );
		editorial_rehearsal_assert( ! $status['running'] && ( '' === $pause ? ! $status['signaled'] : $killed && $status['signaled'] && 9 === $status['termsig'] ), 'youtube_cli:child_terminal_state_invalid' );
		$session_path           = $directory . '/session-' . $index . '.json';
		$session_file           = editorial_youtube_cli_file( $session_path, 4096 );
		$files[ $session_path ] = $session_file['identity'];
		$session                = json_decode( $session_file['bytes'], true, 16, JSON_THROW_ON_ERROR );
		editorial_rehearsal_assert(
			array(
				'pid'        => $status['pid'],
				'connection' => $session['connection'],
				'actor'      => $actor,
			) === $session && is_int( $session['connection'] ) && $session['connection'] > 0 && ! in_array( $session['connection'], $sessions, true ) && ! file_exists( $directory . '/http-' . $index . '.json' ),
			'youtube_cli:fresh_session_or_http_proof_failed'
		);
		$sessions[] = $session['connection'];
		$stdout     = editorial_youtube_cli_file( $directory . '/stdout-' . $index )['bytes'];
		$stderr     = editorial_youtube_cli_file( $directory . '/stderr-' . $index )['bytes'];
		editorial_rehearsal_assert( '' === $stderr && ( '' === $pause || '' === $stdout ), 'youtube_cli:child_emitted_unexpected_output' );
		return array(
			'exit'    => $status['exitcode'],
			'stdout'  => $stdout,
			'seconds' => microtime( true ) - $started,
			'killed'  => $killed,
		);
	} finally {
		$status = proc_get_status( $process );
		if ( $status['running'] ) {
			proc_terminate( $process, 9 );
		}
		proc_close( $process );
		// Retain exact ownership witnesses even when a selected child/proof fails.
		$known = array( $directory . '/manifest.json' );
		foreach ( array( 'session', 'commit', 'http' ) as $name ) {
			$known[] = $directory . '/' . $name . '-' . $index . '.json';
			$known[] = $directory . '/' . $name . '-' . $index . '.json.pending';
		}
		foreach ( $known as $path ) {
			if ( file_exists( $path ) && ! isset( $files[ $path ] ) ) {
				$files[ $path ] = editorial_youtube_cli_file( $path, str_ends_with( $path, '/manifest.json' ) ? 1048576 : 4096 )['identity'];
			}
		}
	}
}

/** Parse only a successful audit report followed by its exact WP-CLI line. */
function editorial_youtube_cli_audit_report( array $process ): array {
	$success_line = "Success: Video storage audit completed. No files or records were changed.\n";
	editorial_rehearsal_assert( 0 === $process['exit'] && str_ends_with( $process['stdout'], $success_line ), 'youtube_cli:audit_success_line_changed' );
	$json = substr( $process['stdout'], 0, -strlen( $success_line ) );
	editorial_rehearsal_assert( '' !== $json && "\n" === substr( $json, -1 ), 'youtube_cli:audit_json_boundary_changed' );
	$report = json_decode( $json, true, 32, JSON_THROW_ON_ERROR );
	$fields = array(
		'video_items',
		'items_with_ready_youtube_source',
		'items_with_youtube_source_needing_review',
		'items_without_youtube_source',
		'drive_archive_versions',
		'encrypted_drive_archive_versions',
		'unencrypted_drive_archive_versions',
		'local_archive_versions',
		'youtube_sources_needing_review',
		'youtube_remote_state_verified',
	);
	editorial_rehearsal_assert( is_array( $report ), 'youtube_cli:audit_report_not_an_object' );
	editorial_rehearsal_assert( $fields === array_keys( $report ), 'youtube_cli:audit_report_fields_changed' );
	foreach ( array_slice( $fields, 0, 8 ) as $field ) {
		editorial_rehearsal_assert( is_int( $report[ $field ] ) && $report[ $field ] >= 0, 'youtube_cli:audit_count_protocol_changed' );
	}
	editorial_rehearsal_assert(
		$report['video_items'] === $report['items_with_ready_youtube_source'] + $report['items_with_youtube_source_needing_review'] + $report['items_without_youtube_source'] && false === $report['youtube_remote_state_verified'] && is_array( $report['youtube_sources_needing_review'] ) && count( $report['youtube_sources_needing_review'] ) === min( 50, $report['items_with_youtube_source_needing_review'] ),
		'youtube_cli:audit_partition_or_remote_state_changed'
	);
	foreach ( $report['youtube_sources_needing_review'] as $sample ) {
		editorial_rehearsal_assert( is_array( $sample ) && array( 'id' ) === array_keys( $sample ) && is_int( $sample['id'] ) && $sample['id'] > 0, 'youtube_cli:audit_sample_privacy_changed' );
	}
	return $report;
}

/** Only fixed native cache row replacements/deletions may accompany replay. */
function editorial_youtube_cli_cache_delta( wpdb $database, array $before, array $after, array $names ): void {
	$old    = array_column( $before[ $database->options ], null, 'option_name' );
	$new    = array_column( $after[ $database->options ], null, 'option_name' );
	$remove = array();
	$add    = array();
	foreach ( $names as $name ) {
		if ( isset( $old[ $name ] ) ) {
			$remove[] = $old[ $name ];
		}
		if ( isset( $new[ $name ] ) ) {
			$add[] = $new[ $name ];
		}
	}
	$cache = 'free_library_public_cache_version';
	editorial_rehearsal_assert( isset( $old[ $cache ], $new[ $cache ] ) && '' !== $new[ $cache ]['option_value'] && $old[ $cache ]['option_value'] !== $new[ $cache ]['option_value'] && array_replace( $old[ $cache ], array( 'option_value' => $new[ $cache ]['option_value'] ) ) === $new[ $cache ] && editorial_rehearsal_import_type_delta( $before, array( $database->options => $remove ), array( $database->options => $add ) ) === $after, 'youtube_cli:replay_cache_delta_changed' );
}

/**
 * Run only the parent-specified eight-case native protocol.
 *
 * @throws Editorial_Command_Rehearsal_Failure When the fixed native protocol fails.
 */
function editorial_rehearsal_youtube_conversion_cli( array $users ): array {
	require_once '/fixtures/editorial-native-state.php';
	require_once '/fixtures/free-library/includes/services/class-free-library-youtube-conversion-plan.php';
	$database = $GLOBALS['wpdb'];
	editorial_rehearsal_assert( $database instanceof wpdb && isset( $users['admin'], $users['owner'] ) && user_can( $users['admin'], 'manage_options' ) && ! user_can( $users['owner'], 'manage_options' ) && false === Free_Library_Transaction_State::is_active( $database ) && ! class_exists( 'IARF_LMS_Loader', false ) && ! function_exists( 'iarf_user_is_approved' ), 'youtube_cli:neutral_entry_required' );
	// The parent installs WordPress in-process; exercise persistent native cache
	// rows under ordinary installed-site semantics, just like its fresh children.
	$was_installing = wp_installing();
	wp_installing( false );
	editorial_rehearsal_assert( ! wp_installing() && ! wp_using_ext_object_cache(), 'youtube_cli:native_cache_storage_required' );
	$entry          = editorial_rehearsal_canonical_delivery_census( $database );
	$items          = editorial_rehearsal_table( 'items' );
	$versions       = editorial_rehearsal_table( 'item_versions' );
	$owned          = array();
	$files          = array();
	$pids           = array();
	$sessions       = array();
	$audit_pids     = array();
	$audit_sessions = array();
	$timings        = array();
	$audit_timings  = array();
	$option_names   = array( 'free_library_public_cache_version' );
	$cache_names    = $option_names;
	$option_post    = $entry[ $database->options ];
	$directory      = '/tmp/free-library-youtube-cli-native-' . bin2hex( random_bytes( 6 ) );
	editorial_rehearsal_assert( mkdir( $directory, 0700 ) && chmod( $directory, 0700 ), 'youtube_cli:private_directory_failed' );
	$failure        = null;
	$cleanup_failed = false;
	$http_attempts  = 0;
	$block_http     = static function () use ( &$http_attempts ) {
		++$http_attempts;
		return new WP_Error( 'youtube_cli_http_forbidden', 'Fixture HTTP is forbidden.' );
	};
	add_filter( 'pre_http_request', $block_http, PHP_INT_MAX );
	try {
		// Establish ordinary installed CLI boot state before the experiment's
		// entry census. First in-process installation skipped lazy core stores;
		// do not exempt their writes inside a conversion or duplicate core init.
		$setup_pids     = array();
		$setup_sessions = array();
		$setup_files    = array();
		$setup          = editorial_youtube_cli_process( $directory, 0, $users['admin'], array( 'eval', 'echo "bootstrap-ready";' ), '', null, $setup_pids, $setup_sessions, $setup_files, true );
		editorial_rehearsal_assert( 0 === $setup['exit'] && 'bootstrap-ready' === $setup['stdout'], 'youtube_cli:installed_bootstrap_failed' );
		foreach ( $setup_files as $path => $identity ) {
			$current = editorial_youtube_cli_file( $path );
			editorial_rehearsal_assert( $identity['dev'] === $current['identity']['dev'] && $identity['ino'] === $current['identity']['ino'] && unlink( $path ), 'youtube_cli:bootstrap_file_cleanup_failed' );
		}
		$entry           = editorial_rehearsal_canonical_delivery_census( $database );
		$option_post     = $entry[ $database->options ];
		$audit_before    = editorial_rehearsal_canonical_delivery_census( $database );
		$baseline_audit  = editorial_youtube_cli_process( $directory, 8, $users['admin'], array( 'audit_video_storage' ), '', null, $audit_pids, $audit_sessions, $files, false, true );
		$baseline_report = editorial_youtube_cli_audit_report( $baseline_audit );
		$audit_timings[] = $baseline_audit['seconds'];
		$audit_after     = editorial_rehearsal_canonical_delivery_census( $database );
		editorial_rehearsal_assert( $audit_before === $audit_after, 'youtube_cli:audit_baseline_changed_persistent_state' );
		$seed          = static function ( string $literal ) use ( $database, $items, $users, &$owned ): int {
			$id                     = editorial_rehearsal_item( 'cli-native-' . bin2hex( random_bytes( 6 ) ), $users['admin'] );
			$row                    = editorial_rehearsal_row( $items, $id );
			$owned[ $items ][ $id ] = $row;
			editorial_rehearsal_assert( 1 === $database->update( $items, array( 'youtube_id' => $literal ), $row ) && '' === $database->last_error, 'youtube_cli:item_seed_failed' );
			$owned[ $items ][ $id ] = editorial_rehearsal_row( $items, $id );
			return $id;
		};
		$attach        = static function ( int $id, string $locator ) use ( $database, $versions, &$owned ): int {
			editorial_rehearsal_assert(
				1 === $database->insert(
					$versions,
					array(
						'item_id'             => $id,
						'author_id'           => 0,
						'file_type'           => 'video',
						'source_type'         => 'youtube',
						'source_value'        => $locator,
						'language_code'       => 'en',
						'version_role'        => 'main',
						'timeline_group'      => 'original',
						'is_primary'          => 1,
						'readiness_status'    => 'ready',
						'playback_compatible' => 1,
						'provider_managed'    => 1,
						'source_version_id'   => null,
						'source_metadata'     => '{"fixture":"private-retained"}',
						'date_created'        => '2026-10-06 12:00:00',
					)
				) && '' === $database->last_error,
				'youtube_cli:version_seed_failed'
			);
			$version                        = (int) $database->insert_id;
			$owned[ $versions ][ $version ] = editorial_rehearsal_row( $versions, $version );
			return $version;
		};
		$set_alias     = static function ( int $id, ?string $alias ) use ( $database, $items, &$owned ): void {
			$before = editorial_rehearsal_row( $items, $id );
			editorial_rehearsal_assert( $before === $owned[ $items ][ $id ], 'youtube_cli:audit_item_preimage_changed' );
			editorial_rehearsal_assert( 1 === $database->update( $items, array( 'youtube_id' => $alias ), $before ) && '' === $database->last_error, 'youtube_cli:audit_alias_seed_failed' );
			$owned[ $items ][ $id ] = editorial_rehearsal_row( $items, $id );
		};
		$audit_attach  = static function ( int $id, string $locator, array $updates ) use ( $attach, $database, $versions, &$owned ): int {
			$version_id = $attach( $id, $locator );
			$before     = editorial_rehearsal_row( $versions, $version_id );
			editorial_rehearsal_assert( $before === $owned[ $versions ][ $version_id ], 'youtube_cli:audit_version_preimage_changed' );
			$changes = array();
			foreach ( $updates as $field => $value ) {
				$same = null === $before[ $field ] ? null === $value : null !== $value && (string) $before[ $field ] === (string) $value;
				if ( ! $same ) {
					$changes[ $field ] = $value;
				}
			}
			if ( array() !== $changes ) {
				editorial_rehearsal_assert( 1 === $database->update( $versions, $changes, $before ) && '' === $database->last_error, 'youtube_cli:audit_version_seed_failed' );
			}
			$owned[ $versions ][ $version_id ] = editorial_rehearsal_row( $versions, $version_id );
			return $version_id;
		};
		$ready_main_id = $seed( 'LegacyReadyMain123' );
		$set_alias( $ready_main_id, null );
		$audit_attach( $ready_main_id, 'ReadyMainSource123', array() );
		$ready_dub_id = $seed( 'LegacyReadyDub1234' );
		$set_alias( $ready_dub_id, null );
		$audit_attach(
			$ready_dub_id,
			'ReadyDubSource1234',
			array(
				'file_type'    => 'video/mp4',
				'version_role' => 'dub',
			)
		);
		$local_id = $seed( 'StaleLocalAlias123' );
		$audit_attach(
			$local_id,
			'private-local-video',
			array(
				'source_type'       => 'local_file',
				'file_type'         => 'video/mp4',
				'original_filename' => null,
				'provider_managed'  => 0,
			)
		);
		$encrypted_drive_id = $seed( 'LegacyDriveEncrypted' );
		$audit_attach(
			$encrypted_drive_id,
			'private-encrypted-drive-video',
			array(
				'source_type'       => 'google_drive',
				'is_encrypted'      => 1,
				'file_type'         => 'application/octet-stream',
				'original_filename' => 'encrypted-video.mp4.enc',
			)
		);
		$unencrypted_drive_id = $seed( 'LegacyDrivePlain123' );
		$audit_attach(
			$unencrypted_drive_id,
			'private-unencrypted-drive-video',
			array(
				'source_type'       => 'google_drive',
				'file_type'         => 'video/webm',
				'original_filename' => null,
			)
		);
		$draft_id = $seed( 'LegacyDraftAlias123' );
		$audit_attach(
			$draft_id,
			'DraftSourceBefore123',
			array(
				'source_value'     => 'DraftSourceReady123',
				'readiness_status' => 'draft',
			)
		);
		$invalid_id = $seed( 'LegacyInvalidAlias' );
		$audit_attach( $invalid_id, 'InvalidSourceBefore123', array( 'source_value' => 'undefined' ) );
		$wrong_role_id = $seed( 'LegacySubtitleAlias' );
		$audit_attach( $wrong_role_id, 'SubtitleSourceReady123', array( 'version_role' => 'subtitle' ) );
		$audit_item_ids    = array( $ready_main_id, $ready_dub_id, $local_id, $encrypted_drive_id, $unencrypted_drive_id, $draft_id, $invalid_id, $wrong_role_id );
		$audit_version_ids = array();
		foreach ( $audit_item_ids as $audit_item_id ) {
			$rows = array_filter( $owned[ $versions ] ?? array(), static fn( array $row ): bool => (string) $audit_item_id === (string) $row['item_id'] );
			foreach ( array_keys( $rows ) as $audit_version_id ) {
				$audit_version_ids[] = (int) $audit_version_id;
			}
		}
		$audit_preimages   = array(
			$items    => array_intersect_key( $owned[ $items ], array_flip( $audit_item_ids ) ),
			$versions => array_intersect_key( $owned[ $versions ], array_flip( $audit_version_ids ) ),
		);
		$audit_seed_before = editorial_rehearsal_canonical_delivery_census( $database );
		$seeded_audit      = editorial_youtube_cli_process( $directory, 9, $users['admin'], array( 'audit_video_storage' ), '', null, $audit_pids, $audit_sessions, $files, false, true );
		$seeded_report     = editorial_youtube_cli_audit_report( $seeded_audit );
		$audit_timings[]   = $seeded_audit['seconds'];
		$audit_seed_after  = editorial_rehearsal_canonical_delivery_census( $database );
		editorial_rehearsal_assert( $audit_seed_before === $audit_seed_after, 'youtube_cli:audit_seeded_changed_persistent_state' );
		foreach (
			array(
				'video_items'                              => 8,
				'items_with_ready_youtube_source'          => 2,
				'items_with_youtube_source_needing_review' => 3,
				'items_without_youtube_source'             => 3,
				'drive_archive_versions'                   => 2,
				'encrypted_drive_archive_versions'         => 1,
				'unencrypted_drive_archive_versions'       => 1,
				'local_archive_versions'                   => 1,
			) as $field => $expected_delta
		) {
			editorial_rehearsal_assert( $expected_delta === $seeded_report[ $field ] - $baseline_report[ $field ], 'youtube_cli:audit_count_delta_changed' );
		}
		$sample_ids = array_column( $seeded_report['youtube_sources_needing_review'], 'id' );
		editorial_rehearsal_assert( array() === array_diff( array( $draft_id, $invalid_id, $wrong_role_id ), $sample_ids ) && array() === array_intersect( array( $ready_main_id, $ready_dub_id, $local_id, $encrypted_drive_id, $unencrypted_drive_id ), $sample_ids ), 'youtube_cli:audit_sample_membership_changed' );
		foreach ( $audit_preimages as $table => $rows ) {
			foreach ( $rows as $id => $row ) {
				editorial_rehearsal_assert( $row === editorial_rehearsal_row( $table, (int) $id ), 'youtube_cli:audit_source_row_changed' );
			}
		}
		$ids             = array( $seed( 'AbCdEfG1234' ), $seed( 'undefined' ), $seed( 'dQrStUv3456' ) );
		$control         = $seed( 'NoTouch12345' );
		$project_version = $attach( $ids[1], 'ZyXwVuT9876' );
		$retain_version  = $attach( $ids[2], 'dQrStUv3456' );
		update_option( 'free_library_public_cache_version', 'cli-native-' . bin2hex( random_bytes( 12 ) ), false );
		$baseline    = editorial_rehearsal_canonical_delivery_census( $database );
		$option_post = $baseline[ $database->options ];
		$old_map     = array_column( $entry[ $database->options ], null, 'option_name' );
		$new_map     = array_column( $option_post, null, 'option_name' );
		$remove      = array();
		$add         = array();
		foreach ( $cache_names as $name ) {
			editorial_rehearsal_assert( isset( $new_map[ $name ] ), 'youtube_cli:operative_cache_not_primed' );
			if ( isset( $old_map[ $name ] ) ) {
				$remove[] = $old_map[ $name ];
			}
			$add[] = $new_map[ $name ];
		}
		editorial_rehearsal_assert(
			editorial_rehearsal_import_type_delta(
				$entry,
				array( $database->options => $remove ),
				array(
					$items             => array_values( $owned[ $items ] ),
					$versions          => array_values( $owned[ $versions ] ),
					$database->options => $add,
				)
			) === $baseline && $control > $ids[2] && $ids[0] < $ids[1] && $ids[1] < $ids[2],
			'youtube_cli:setup_complete_delta_changed'
		);
		$manifest_path           = $directory . '/manifest.json';
		$plan                    = editorial_youtube_cli_process( $directory, 0, $users['admin'], array( 'youtube-conversion-plan', '--item-ids=' . implode( ',', $ids ), '--manifest=' . $manifest_path ), '', null, $pids, $sessions, $files );
		$timings[]               = $plan['seconds'];
		$manifest_file           = editorial_youtube_cli_file( $manifest_path, 1048576 );
		$files[ $manifest_path ] = $manifest_file['identity'];
		$file_hash               = hash( 'sha256', $manifest_file['bytes'] );
		$manifest                = json_decode( $manifest_file['bytes'], true, 128, JSON_THROW_ON_ERROR );
		$digest                  = hash( 'sha256', editorial_youtube_cli_json( $manifest ) );
		editorial_rehearsal_assert(
			0 === $plan['exit'] && array(
				'schema_version'  => 2,
				'manifest_sha256' => $file_hash,
				'selected_count'  => 3,
				'state_counts'    => array(
					'ready'   => 3,
					'review'  => 0,
					'missing' => 0,
					'denied'  => 0,
				),
			) === json_decode( trim( $plan['stdout'] ), true, 128, JSON_THROW_ON_ERROR ) && $file_hash !== $digest && $baseline === editorial_rehearsal_canonical_delivery_census( $database ) && count( $manifest['items'] ) === 3,
			'youtube_cli:actual_plan_changed_state'
		);
		foreach ( array( 'backfill_and_retire', 'retire', 'retire' ) as $index => $action ) {
			editorial_rehearsal_assert( $ids[ $index ] === $manifest['items'][ $index ]['item_id'] && 'ready' === $manifest['items'][ $index ]['state'] && $action === $manifest['items'][ $index ]['action'], 'youtube_cli:actual_plan_identity_changed' );
		}
		editorial_rehearsal_assert( $users['admin'] === $manifest['actor_id'] && array( 'AbCdEfG1234', 'undefined', 'dQrStUv3456' ) === array_column( array_column( $manifest['items'], 'preimage' ), 'youtube_id' ) && array( null, null, null ) === array_column( array_column( $manifest['items'], 'proposal' ), 'youtube_id' ) && array( true, false, false ) === array_column( array_column( $manifest['items'], 'proposal' ), 'create_attachment' ) && null === $manifest['items'][0]['proposal']['legacy_attachment_id'] && $project_version === $manifest['items'][1]['proposal']['projection_attachment_id'] && $retain_version === $manifest['items'][2]['proposal']['legacy_attachment_id'], 'youtube_cli:actual_plan_attachment_identity_changed' );
		$arguments = static fn( string $operation, string $hash ): array => array( 'youtube-conversion', $operation, '--manifest=' . $manifest_path, '--manifest-sha256=' . $hash, '--yes' );
		$finite    = static function ( array $process, string $operation, string $outcome, bool $success = false ) use ( $file_hash, $digest, $manifest_file, $manifest_path ): void {
			$expected = array(
				'schema_version' => 1,
				'family'         => 'legacy_youtube',
				'operation'      => $operation,
				'outcome'        => $outcome,
			);
			if ( $success ) {
				$expected = array_merge(
					$expected,
					array(
						'manifest_sha256'   => $file_hash,
						'manifest_digest'   => $digest,
						'selected_count'    => 3,
						'replay'            => true,
						'committed'         => true,
						'cache_completed'   => true,
						'followup_required' => false,
					)
				);
			}
			editorial_rehearsal_assert( ( $success ? 0 : 1 ) === $process['exit'] && $expected === json_decode( trim( $process['stdout'] ), true, 128, JSON_THROW_ON_ERROR ) && $manifest_file === editorial_youtube_cli_file( $manifest_path, 1048576 ), 'youtube_cli:finite_output_or_input_changed' );
		};
		foreach ( array( array( 1, $users['admin'], str_repeat( '0', 64 ) ), array( 2, $users['owner'], $file_hash ) ) as $case ) {
			$process   = editorial_youtube_cli_process( $directory, $case[0], $case[1], $arguments( 'apply', $case[2] ), '', null, $pids, $sessions, $files );
			$timings[] = $process['seconds'];
			$finite( $process, 'apply', 'not_committed' );
			editorial_rehearsal_assert( $baseline === editorial_rehearsal_canonical_delivery_census( $database ), 'youtube_cli:rejected_operation_mutated' );
		}
		$apply_name     = 'free_library_youtube_conversion_receipt_v1_' . $digest;
		$restore_name   = 'free_library_youtube_conversion_restore_v1_' . $digest;
		$option_names[] = $apply_name;
		$option_names[] = $restore_name;
		$apply_state    = null;
		$restore_state  = null;
		$created_id     = 0;
		$apply_bytes    = '';
		$prove          = static function ( string $operation, array $before ) use ( $database, $items, $versions, $ids, $users, $manifest, $digest, $apply_name, $restore_name, $project_version, &$owned, &$created_id, &$apply_bytes, &$option_post, &$apply_state, &$restore_state ): void {
			$after        = editorial_rehearsal_canonical_delivery_census( $database );
			$before_items = array_column( $before[ $items ], null, 'id' );
			$after_items  = array_column( $after[ $items ], null, 'id' );
			$remove_items = array();
			$add_items    = array();
			foreach ( $ids as $index => $id ) {
				$old      = $before_items[ $id ];
				$new      = $after_items[ $id ];
				$expected = $old;
				if ( 'retain' !== $manifest['items'][ $index ]['action'] ) {
					editorial_rehearsal_assert( 1 === preg_match( '/\A[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}\z/D', $new['date_modified'] ), 'youtube_cli:postimage_date_invalid' );
					$expected = array_replace(
						$old,
						array(
							'youtube_id'       => 'apply' === $operation ? $manifest['items'][ $index ]['proposal']['youtube_id'] : $manifest['items'][ $index ]['preimage']['youtube_id'],
							'content_revision' => (string) ( (int) $old['content_revision'] + 1 ),
							'date_modified'    => $new['date_modified'],
						)
					);
				}
				editorial_rehearsal_assert( $expected === $new, 'youtube_cli:durable_item_postimage_changed' );
				$owned[ $items ][ $id ] = $new;
				$remove_items[]         = $old;
				$add_items[]            = $new;
			}
			$before_versions = array_column( $before[ $versions ], null, 'id' );
			$after_versions  = array_column( $after[ $versions ], null, 'id' );
			$remove_versions = array();
			$add_versions    = array();
			if ( 'apply' === $operation ) {
				$new_ids = array_diff( array_keys( $after_versions ), array_keys( $before_versions ) );
				editorial_rehearsal_assert( 1 === count( $new_ids ), 'youtube_cli:created_attachment_cardinality_changed' );
				$created_id = (int) array_values( $new_ids )[0];
				$new        = $after_versions[ $created_id ];
				$expected   = array_replace(
					$before_versions[ $project_version ],
					array(
						'id'               => (string) $created_id,
						'item_id'          => (string) $ids[0],
						'source_value'     => 'AbCdEfG1234',
						'provider_managed' => '0',
						'source_metadata'  => null,
						'source_hash'      => hash( 'sha256', 'youtube:AbCdEfG1234' ),
						'date_created'     => $new['date_created'],
					)
				);
				editorial_rehearsal_assert( $expected === $new && 1 === preg_match( '/\A[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}\z/D', $new['date_created'] ), 'youtube_cli:created_attachment_tuple_changed' );
				$owned[ $versions ][ $created_id ] = $new;
				$add_versions[]                    = $new;
			} else {
				editorial_rehearsal_assert( $created_id > 0 && isset( $before_versions[ $created_id ] ) && ! isset( $after_versions[ $created_id ] ), 'youtube_cli:inverse_attachment_not_deleted' );
				$remove_versions[] = $before_versions[ $created_id ];
				unset( $owned[ $versions ][ $created_id ] );
			}
			$options = array_column( $after[ $database->options ], null, 'option_name' );
			$name    = 'apply' === $operation ? $apply_name : $restore_name;
			editorial_rehearsal_assert( isset( $options[ $name ] ) && 'no' === $options[ $name ]['autoload'], 'youtube_cli:immutable_receipt_missing' );
			$receipt      = json_decode( $options[ $name ]['option_value'], true, 512, JSON_THROW_ON_ERROR );
			$result_items = array();
			foreach ( $ids as $index => $id ) {
				$result_items[] = array(
					'item_id'          => $id,
					'action'           => $manifest['items'][ $index ]['action'],
					'content_revision' => (int) $after_items[ $id ]['content_revision'],
					'apply' === $operation ? 'created_version_id' : 'deleted_version_id' => 0 === $index ? $created_id : null,
				);
			}
			$result = array(
				'schema_version'    => $manifest['schema_version'],
				'family'            => 'legacy_youtube',
				'manifest_digest'   => $digest,
				'replay'            => false,
				'committed'         => true,
				'followup_required' => true,
				'items'             => $result_items,
			);
			if ( 'apply' === $operation ) {
				$post = Free_Library_YouTube_Conversion_Plan::create( $ids, $users['admin'] );
				editorial_rehearsal_assert( is_array( $post ), 'youtube_cli:durable_plan_read_failed' );
				$captured_at = $receipt['postimage']['created_at'] ?? null;
				editorial_rehearsal_assert( is_string( $captured_at ) && 1 === preg_match( '/\A[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}\z/D', $captured_at ) && $captured_at >= $manifest['created_at'] && $captured_at <= $post['created_at'], 'youtube_cli:receipt_capture_time_invalid' );
				$post['created_at'] = $captured_at;
				$expected_receipt   = array(
					'schema_version'       => 1,
					'manifest_digest'      => $digest,
					'actor_id'             => $users['admin'],
					'installation_binding' => $manifest['installation_binding'],
					'preimage'             => $manifest,
					'postimage'            => $post,
					'result'               => $result,
				);
				$apply_bytes        = $options[ $name ]['option_value'];
			} else {
				$post = array( 'items' => array() );
				foreach ( $ids as $id ) {
					$item = array_intersect_key( $after_items[ $id ], array_flip( array( 'id', 'content_revision', 'youtube_id', 'language_code', 'author_id', 'status', 'visibility', 'lms_mode', 'extra_data', 'date_modified', 'source_type', 'source_value' ) ) );
					foreach ( array( 'id', 'content_revision', 'author_id' ) as $field ) {
						$item[ $field ] = (int) $item[ $field ];
					}
					$proofs = array();
					$rows   = array_filter( $after_versions, static fn( array $row ): bool => (string) $id === $row['item_id'] );
					ksort( $rows, SORT_NUMERIC );
					foreach ( $rows as $row ) {
						$proofs[] = array(
							'id'    => (int) $row['id'],
							'proof' => hash( 'sha256', editorial_youtube_cli_json( $row ) ),
						);
					}
					$post['items'][] = array(
						'item_id'          => $id,
						'content_revision' => $item['content_revision'],
						'item_digest'      => hash( 'sha256', editorial_youtube_cli_json( $item ) ),
						'versions'         => $proofs,
					);
				}
				$result['operation'] = 'restore';
				$expected_receipt    = array(
					'schema_version'       => 1,
					'manifest_digest'      => $digest,
					'actor_id'             => $users['admin'],
					'installation_binding' => $manifest['installation_binding'],
					'apply_receipt_sha256' => hash( 'sha256', $apply_bytes ),
					'postimage'            => $post,
					'result'               => $result,
				);
				editorial_rehearsal_assert( $apply_bytes === $options[ $apply_name ]['option_value'], 'youtube_cli:apply_history_changed' );
			}
			editorial_rehearsal_assert( editorial_youtube_cli_json( $expected_receipt ) === $options[ $name ]['option_value'] && editorial_youtube_cli_json( $receipt ) === $options[ $name ]['option_value'], 'youtube_cli:durable_receipt_changed' );
			editorial_rehearsal_assert(
				editorial_rehearsal_import_type_delta(
					$before,
					array(
						$items    => $remove_items,
						$versions => $remove_versions,
					),
					array(
						$items             => $add_items,
						$versions          => $add_versions,
						$database->options => array( $options[ $name ] ),
					)
				) === $after,
				'youtube_cli:durable_complete_delta_or_receipt_changed'
			);
			$option_post = $after[ $database->options ];
			if ( 'apply' === $operation ) {
				$apply_state = $after;
			} else {
				$restore_state = $after;
			}
		};
		$process        = editorial_youtube_cli_process(
			$directory,
			3,
			$users['admin'],
			$arguments( 'apply', $file_hash ),
			'apply',
			static function () use ( $prove, $baseline ): void {
				$prove( 'apply', $baseline );
			},
			$pids,
			$sessions,
			$files
		);
		$timings[]      = $process['seconds'];
		editorial_rehearsal_assert( $process['killed'] && $apply_state === editorial_rehearsal_canonical_delivery_census( $database ) && $manifest_file === editorial_youtube_cli_file( $manifest_path, 1048576 ), 'youtube_cli:apply_interruption_changed_state' );
		$process   = editorial_youtube_cli_process( $directory, 4, $users['admin'], $arguments( 'apply', $file_hash ), '', null, $pids, $sessions, $files );
		$timings[] = $process['seconds'];
		$finite( $process, 'apply', 'completed', true );
		$after_apply_retry = editorial_rehearsal_canonical_delivery_census( $database );
		editorial_youtube_cli_cache_delta( $database, $apply_state, $after_apply_retry, $cache_names );
		$option_post = $after_apply_retry[ $database->options ];
		$process     = editorial_youtube_cli_process(
			$directory,
			5,
			$users['admin'],
			$arguments( 'restore', $file_hash ),
			'restore',
			static function () use ( $prove, $after_apply_retry ): void {
				$prove( 'restore', $after_apply_retry );
			},
			$pids,
			$sessions,
			$files
		);
		$timings[]   = $process['seconds'];
		editorial_rehearsal_assert( $process['killed'] && $restore_state === editorial_rehearsal_canonical_delivery_census( $database ) && $manifest_file === editorial_youtube_cli_file( $manifest_path, 1048576 ), 'youtube_cli:restore_interruption_changed_state' );
		$process   = editorial_youtube_cli_process( $directory, 6, $users['admin'], $arguments( 'restore', $file_hash ), '', null, $pids, $sessions, $files );
		$timings[] = $process['seconds'];
		$finite( $process, 'restore', 'completed', true );
		$after_restore_retry = editorial_rehearsal_canonical_delivery_census( $database );
		editorial_youtube_cli_cache_delta( $database, $restore_state, $after_restore_retry, $cache_names );
		$option_post = $after_restore_retry[ $database->options ];
		$process     = editorial_youtube_cli_process( $directory, 7, $users['admin'], $arguments( 'apply', $file_hash ), '', null, $pids, $sessions, $files );
		$timings[]   = $process['seconds'];
		$finite( $process, 'apply', 'committed_drift' );
		editorial_rehearsal_assert( $after_restore_retry === editorial_rehearsal_canonical_delivery_census( $database ) && 8 === count( $pids ) && 8 === count( $sessions ) && 2 === count( $audit_pids ) && 2 === count( $audit_sessions ) && ! in_array( $setup_pids[0], $pids, true ) && ! in_array( $setup_sessions[0], $sessions, true ) && 0 === $http_attempts, 'youtube_cli:final_protocol_state_changed' );
	} catch ( Throwable $error ) {
		$failure = $error;
	} finally {
		try {
			editorial_rehearsal_assert( $GLOBALS['wpdb'] === $database && false === Free_Library_Transaction_State::is_active( $database ), 'youtube_cli:cleanup_connection_not_idle' );
			foreach ( array( $versions, $items ) as $table ) {
				$rows = $owned[ $table ] ?? array();
				krsort( $rows, SORT_NUMERIC );
				foreach ( $rows as $id => $row ) {
					editorial_rehearsal_assert( $row === editorial_rehearsal_row( $table, (int) $id ) && 1 === $database->delete( $table, $row ) && '' === $database->last_error, 'youtube_cli:owned_cleanup_drift' );
				}
			}
			editorial_rehearsal_canonical_delivery_options_restore( $database, $entry[ $database->options ], $option_post, $option_names );
			editorial_rehearsal_assert( $entry === editorial_rehearsal_canonical_delivery_census( $database ), 'youtube_cli:complete_census_not_restored' );
		} catch ( Throwable $error ) {
			$cleanup_failed = true;
			$failure        = $failure ?? $error;
		} finally {
			remove_filter( 'pre_http_request', $block_http, PHP_INT_MAX );
			wp_installing( $was_installing );
			try {
				foreach ( array_keys( $files ) as $path ) {
					$current = editorial_youtube_cli_file( $path, str_ends_with( $path, '/manifest.json' ) ? 1048576 : 65536 );
					editorial_rehearsal_assert( $files[ $path ]['dev'] === $current['identity']['dev'] && $files[ $path ]['ino'] === $current['identity']['ino'] && unlink( $path ), 'youtube_cli:file_cleanup_drift' );
				}
				editorial_rehearsal_assert( rmdir( $directory ) && 0 === $http_attempts && false === has_filter( 'pre_http_request', $block_http ), 'youtube_cli:private_cleanup_failed' );
			} catch ( Throwable $error ) {
				$cleanup_failed = true;
				$failure        = $failure ?? $error;
			}
		}
	}
	if ( null !== $failure ) {
		$label = 'youtube_cli:protocol_failed';
		if ( $failure instanceof Editorial_Command_Rehearsal_Failure && 1 === preg_match( '/\Ayoutube_cli:[a-z_]+\z/D', $failure->getMessage() ) ) {
			$label = $failure->getMessage();
		}
		// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Only finite validated labels escape; no child bytes, IDs, paths or diagnostics.
		throw new Editorial_Command_Rehearsal_Failure( $label . ( $cleanup_failed ? '_cleanup_failed' : '' ) );
	}
	return array(
		'cases'                => 8,
		'setup_processes'      => 1,
		'selected_count'       => 3,
		'fresh_processes'      => count( $pids ),
		'fresh_sessions'       => count( $sessions ),
		'audit_cases'          => 2,
		'audit_processes'      => count( $audit_pids ),
		'audit_sessions'       => count( $audit_sessions ),
		'actual_wpcli'         => true,
		'registration_owner'   => 'plugin_cli_bootstrap',
		'packaged_bootstrap'   => false,
		'apply_sigkill'        => true,
		'restore_sigkill'      => true,
		'fresh_process_replay' => true,
		'immutable_receipts'   => true,
		'manifest_unchanged'   => true,
		'http_attempts'        => 0,
		'complete_restoration' => true,
		'seconds'              => $timings,
		'audit_seconds'        => $audit_timings,
	);
}

<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- The fixed native protocol filename is intentionally not a production class file.
/**
 * Native database admission for the bootstrap caption jobs; provider doubles only.
 *
 * @package FreeLibrary
 */

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound, Universal.Files.SeparateFunctionsFromOO.Mixed -- One self-contained native fixture bundles only passive provider doubles and its bounded protocol.
declare( strict_types=1 );

namespace FreeLibraryBootstrapCaptionRehearsal;

use WP_Error;
use Throwable;
use ReflectionMethod;
use RuntimeException;

/** Passive table mapper for the two disposable fixture tables. */
final class Free_Library_Database {
	/**
	 * Passive fixture state observed by this protocol.
	 *
	 * @var array
	 */
	public static array $tables = array();
	/**
	 * Return a passive fixture instance.
	 *
	 * @return self
	 */
	public static function instance(): self {
		return new self(); }
	/**
	 * Map an admitted logical table to its owned fixture.
	 *
	 * @param string $name Logical table selector.
	 * @return string
	 */
	public function get_table_name( $name ): string {
		return self::$tables[ $name ]; }
}
/** Provider double records only explicit managed-track calls. */
final class Free_Library_YouTube_API {
	/**
	 * Passive fixture state observed by this protocol.
	 *
	 * @var array
	 */
	public static array $deleted = array();
	/**
	 * Passive fixture state observed by this protocol.
	 *
	 * @var array
	 */
	public static array $uploaded = array();
	/**
	 * Passive fixture state observed by this protocol.
	 *
	 * @var array
	 */
	public static array $temporary_paths = array();
	/**
	 * Return a passive fixture instance.
	 *
	 * @return self
	 */
	public static function instance(): self {
		return new self(); }
	/**
	 * Return the fixed fixture authorization state.
	 *
	 * @return bool
	 */
	public function is_authorized(): bool {
		return true; }
	/**
	 * Record deletion of an explicit tracked caption.
	 *
	 * @param mixed $id Tracked synthetic caption identity.
	 * @return bool
	 */
	public function delete_subtitle_track_by_id( $id ): bool {
		self::$deleted[] = $id;
		return true; }
	/**
	 * Validate upload arguments and record a synthetic provider result.
	 *
	 * @param mixed ...$args Original provider arguments.
	 * @return string
	 */
	public function upload_subtitle_track( ...$args ): string {
		\editorial_rehearsal_assert( is_readable( $args[1] ), 'Synthetic upload requires readable temporary VTT.' );
		\editorial_rehearsal_assert( array_slice( $args, 2 ) === array( 'en', '', false ), 'Caption provider arguments changed.' );
		self::$uploaded[] = $args[0];
		return 'synthetic-new-caption';
	}
}
/** Passive Drive/local doubles may never read originals. */
final class Free_Library_Google_Drive_API {
	/**
	 * Return a passive fixture instance.
	 *
	 * @return self
	 */
	public static function instance(): self {
		return new self(); }
	/**
	 * Return the fixed fixture authorization state.
	 *
	 * @return bool
	 */
	public function is_authorized(): bool {
		return false; }
}
/** Passive local-original access sentinel. */
final class Free_Library_Local_Storage {
	/**
	 * Refuse unexpected original-file access.
	 *
	 * @param mixed $value Unused provider locator.
	 * @return never
	 * @throws RuntimeException Unexpected original/provider mutation.
	 */
	public function get_path( $value ): never {
		unset( $value );
		throw new RuntimeException( 'Unexpected local-original read.' ); }
}
/** Canonical VTT double; GC denies every destructive reference proof. */
final class Free_Library_Media_Service {
	public const DELETE_PENDING_STATUS = 'pending_delete';
	/**
	 * Passive fixture state observed by this protocol.
	 *
	 * @var array
	 */
	public static array $candidates = array();
	/**
	 * Supply synthetic subtitle bytes without reading originals.
	 *
	 * @param object $row Canonical source observation.
	 * @return string
	 */
	public function read_canonical_subtitle_contents( $row ): string {
		unset( $row );
		return "WEBVTT\n\n00:00.000 --> 00:01.000\nFixture\n"; }
	/**
	 * Record candidates while denying destructive proof.
	 *
	 * @param array<int> $ids Candidate version identities.
	 * @return bool
	 */
	public function assert_versions_deletable( $ids ): bool {
		self::$candidates = array_merge( self::$candidates, $ids );
		return false; }
	/**
	 * Record pending candidates while retaining all assets.
	 *
	 * @param array<int> $ids Candidate version identities.
	 * @return WP_Error
	 */
	public function finalize_pending_deletions( $ids ): WP_Error {
		self::$candidates = array_merge( self::$candidates, $ids );
		return new WP_Error( 'fixture_retained' ); }
	/**
	 * Refuse physical provider cleanup.
	 *
	 * @param mixed ...$args Unexpected cleanup arguments.
	 * @return never
	 * @throws RuntimeException Unexpected original/provider mutation.
	 */
	public function delete_versions( ...$args ): never {
		unset( $args );
		throw new RuntimeException( 'Unexpected physical cleanup.' ); }
}
/** Passive independent external-cleanup queue double. */
final class Free_Library_External_Media_Cleanup {
	/**
	 * Keep the independent external queue passive.
	 *
	 * @return array
	 */
	public static function process_pending(): array {
		return array(); }
}

/** Delegates to native wpdb, injecting actual failed SQL and actual zero writes. */
final class NativeProxy {
	/**
	 * Passive fixture state observed by this protocol.
	 *
	 * @var string
	 */
	public string $fault = '';
	/**
	 * Passive fixture state observed by this protocol.
	 *
	 * @var array
	 */
	public array $observations = array();
	/**
	 * Passive fixture state observed by this protocol.
	 *
	 * @var array
	 */
	public array $pairs = array();
	/**
	 * Capture the real disposable database connection.
	 *
	 * @param \wpdb $native Native disposable connection.
	 * @return void
	 */
	public function __construct( public \wpdb $native ) {}
	/**
	 * Expose the current native diagnostic or identity immediately.
	 *
	 * @param string $key Native observation property.
	 * @return mixed
	 */
	public function __get( $key ) {
		return $this->native->$key; }
	/**
	 * Delegate unrelated core calls such as temporary-directory option reads.
	 *
	 * @param string $method Native core method.
	 * @param array  $args Original arguments.
	 * @return mixed
	 */
	public function __call( $method, $args ) {
		return $this->native->$method( ...$args );
	}
	/**
	 * Delegate fixed SQL preparation to native wpdb.
	 *
	 * @param string $sql Fixed SQL text.
	 * @param mixed  ...$args Bound arguments.
	 * @return string|void
	 */
	public function prepare( $sql, ...$args ) {
		return $this->native->prepare( $sql, ...$args ); }
	/**
	 * Run the native read or the selected actual missing-table fault.
	 *
	 * @param string $sql Prepared SQL text.
	 * @param string $mode Native result mode.
	 * @return array|null
	 */
	public function get_results( $sql, $mode = OBJECT ) {
		$kind = str_contains( $sql, "source_type = 'youtube'" ) ? 'videos' : ( str_contains( $sql, "version_role = 'subtitle'" ) ? 'subtitles' : ( str_contains( $sql, 'LIMIT 2' ) ? 'pair' : 'other' ) );
		if ( 'pair' === $kind ) {
			$this->pairs[] = $sql;
		}
		$injected = $kind === $this->fault;
		if ( $injected ) {
			$sql = 'SELECT * FROM `bootstrap_caption_missing_table`';
		}
		$rows                 = $this->native->get_results( $sql, $mode );
		$this->observations[] = array(
			'kind'                => $kind,
			'fault'               => $injected,
			'type'                => get_debug_type( $rows ),
			'diagnostic_nonempty' => '' !== $this->native->last_error,
		);
		return $rows;
	}
	/**
	 * Delegate updates, optionally obtaining an actual zero-row result.
	 *
	 * @param string $table Owned physical table.
	 * @param array  $data Native update fields.
	 * @param array  $where Native update selector.
	 * @return int|false
	 */
	public function update( $table, $data, $where ) {
		$injected = ( 'processing-zero' === $this->fault && 'processing' === ( $data['sync_status'] ?? '' ) ) || ( 'publication-zero' === $this->fault && 'synced' === ( $data['sync_status'] ?? '' ) );
		if ( $injected ) {
			$where = array( 'id' => 999999 );
		}
		$result = $this->native->update( $table, $data, $where );
		if ( $injected ) {
			$this->observations[] = array(
				'kind'             => 'zero-write',
				'type'             => get_debug_type( $result ),
				'value'            => $result,
				'diagnostic_empty' => '' === $this->native->last_error,
			);
		}
		return $result;
	}
	/**
	 * Delegate insertion to the real connection.
	 *
	 * @param mixed ...$args Native insertion arguments.
	 * @return int|false
	 */
	public function insert( ...$args ) {
		return $this->native->insert( ...$args ); }
	/**
	 * Delegate owned binding removal to the real connection.
	 *
	 * @param mixed ...$args Native deletion arguments.
	 * @return int|false
	 */
	public function delete( ...$args ) {
		return $this->native->delete( ...$args ); }
}

/** Compile exact whitelisted current methods, without loading provider singletons. */
function compile_job(): object {
	$methods = array( 'handle_subtitle_sync_cron', 'run_garbage_collection', 'schedule_subtitle_sync_retry', 'subtitle_sync_rows', 'subtitle_sync_binding', 'subtitle_sync_write_acknowledged', 'subtitle_sync_positive_id', 'has_recoverable_lms_upload_claim' );
	$source  = file( ( new ReflectionMethod( \Free_Library::class, 'handle_subtitle_sync_cron' ) )->getFileName() );
	$body    = '';
	foreach ( $methods as $method ) {
		$reflection = new ReflectionMethod( \Free_Library::class, $method );
		$body      .= implode( '', array_slice( $source, $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1 ) );
	}
	// phpcs:ignore Squiz.PHP.Eval.Discouraged -- Exact reflection-whitelisted non-UI source methods; no input or copied operation logic.
	eval( 'namespace ' . __NAMESPACE__ . '; use \\WP_Error; use \\Throwable; final class ExactJob { private function allows_legacy_subtitle_sync( mixed $id ): bool { return true; } ' . $body . '}' );
	return new ExactJob();
}

/**
 * Observe core temporary allocation without changing its behavior.
 *
 * @param string $filename Core temporary-name hint.
 * @return string|false
 */
function wp_tempnam( $filename ) {
	$path                                        = \wp_tempnam( $filename );
	Free_Library_YouTube_API::$temporary_paths[] = $path;
	return $path;
}

/** Fixed native A-H protocol; owns only its two synthetic tables and retry events. */
function run(): array {
	global $wpdb;
	$native                        = $wpdb;
	$prior_suppression             = $native->suppress_errors( true );
	$tables                        = array(
		'item_versions'            => $native->prefix . 'bootstrap_caption_versions',
		'youtube_caption_bindings' => $native->prefix . 'bootstrap_caption_bindings',
	);
	Free_Library_Database::$tables = $tables;
	$versions                      = $tables['item_versions'];
	$bindings                      = $tables['youtube_caption_bindings'];
	$job                           = compile_job();
	$measurements                  = array();
	try {
		\editorial_rehearsal_assert( false !== $native->query( $native->prepare( 'CREATE TABLE %i (id BIGINT PRIMARY KEY, item_id BIGINT NOT NULL, source_type varchar(30), source_value varchar(200), version_role varchar(30), readiness_status varchar(30), timeline_group varchar(30), language_code varchar(30), is_primary int DEFAULT 0, date_created datetime, source_hash varchar(200), provider_managed int DEFAULT 1, source_metadata text)', $versions ) ), 'Create owned version fixture.' );
		\editorial_rehearsal_assert( false !== $native->query( $native->prepare( 'CREATE TABLE %i (id BIGINT AUTO_INCREMENT PRIMARY KEY, item_id BIGINT, youtube_video_version_id BIGINT, subtitle_version_id BIGINT, youtube_caption_id varchar(200), sync_status varchar(30), source_hash varchar(200), attempts int DEFAULT 0, last_error text, date_created datetime, date_modified datetime, last_synced_at datetime)', $bindings ) ), 'Create owned binding fixture.' );
		$version  = static function ( int $id, string $role, array $extra = array() ) use ( $native, $versions ): void {
			$data = array_merge(
				array(
					'id'               => $id,
					'item_id'          => 71,
					'source_type'      => 'subtitle' === $role ? 'local_file' : 'youtube',
					'source_value'     => 'fixture-' . $id,
					'version_role'     => $role,
					'readiness_status' => 'ready',
					'timeline_group'   => '',
					'language_code'    => 'en',
					'is_primary'       => 1,
					'source_hash'      => 'fixture-hash',
					'date_created'     => '2020-01-01 00:00:00',
				),
				$extra
			);
			\editorial_rehearsal_assert( 1 === $native->insert( $versions, $data ), 'Insert owned version fixture.' );
		};
		$binding  = static function ( int $id, int $item = 71, int $video = 72, int $subtitle = 73 ) use ( $native, $bindings ): void {
			\editorial_rehearsal_assert(
				1 === $native->insert(
					$bindings,
					array(
						'id'                       => $id,
						'item_id'                  => $item,
						'youtube_video_version_id' => $video,
						'subtitle_version_id'      => $subtitle,
						'youtube_caption_id'       => 'fixture-caption-' . $id,
						'sync_status'              => 'synced',
						'source_hash'              => 'fixture-hash',
						'attempts'                 => 0,
					)
				),
				'Insert owned binding fixture.'
			);
		};
		$snapshot = static fn (): array => $native->get_results( $native->prepare( 'SELECT * FROM %i ORDER BY id', $bindings ), ARRAY_A );
		foreach ( array( 'A', 'B', 'C', 'D', 'E', 'F', 'G', 'H' ) as $case ) {
			$native->query( $native->prepare( 'DELETE FROM %i', $versions ) );
			$native->query( $native->prepare( 'DELETE FROM %i', $bindings ) );
			\wp_clear_scheduled_hook( 'free_library_sync_youtube_subtitles_action', array( 71, 1 ) );
			Free_Library_YouTube_API::$deleted         = array();
			Free_Library_YouTube_API::$uploaded        = array();
			Free_Library_YouTube_API::$temporary_paths = array();
			Free_Library_Media_Service::$candidates    = array();
			if ( 'H' === $case ) {
				$version( 201, 'main', array( 'item_id' => 0 ) );
				$version(
					202,
					'main',
					array(
						'item_id'          => 0,
						'readiness_status' => 'pending_delete',
						'date_created'     => gmdate( 'Y-m-d H:i:s' ),
					)
				);
				$version(
					203,
					'main',
					array(
						'item_id'          => 0,
						'readiness_status' => 'staged',
						'date_created'     => gmdate( 'Y-m-d H:i:s' ),
					)
				);
				$version( 204, 'main' );
			} elseif ( 'A' === $case || 'B' === $case || 'C' === $case ) {
				$binding( 6 );
			} else {
				$version( 72, 'main', array( 'timeline_group' => '0' ) );
				$version( 73, 'subtitle', array( 'timeline_group' => null ) );
				$binding( 6 );
				if ( 'D' === $case ) {
					$version( 74, 'dub', array( 'timeline_group' => 'original' ) );
					$version(
						75,
						'subtitle',
						array(
							'timeline_group' => 'original',
							'is_primary'     => 0,
							'date_created'   => '2025-01-01 00:00:00',
						)
					);
					$version(
						76,
						'subtitle',
						array(
							'is_primary'   => 1,
							'date_created' => '2019-01-01 00:00:00',
						)
					);
					$binding( 7, 71, 74, 73 );
					$binding( 8, 71, 88, 89 );
					$binding( 9, 999, 72, 90 );
					$binding( 10, 999, 91, 92 );
				} else {
					$native->update( $bindings, array( 'source_hash' => 'prior-hash' ), array( 'id' => 6 ) );
					$binding( 8, 71, 88, 89 );
				}
			}
			$before_rows     = $snapshot();
			$before_versions = $native->get_results( $native->prepare( 'SELECT * FROM %i ORDER BY id', $versions ), ARRAY_A );
			$proxy           = new NativeProxy( $native );
			$proxy->fault    = array(
				'B' => 'videos',
				'C' => 'subtitles',
				'E' => 'pair',
				'F' => 'processing-zero',
				'G' => 'publication-zero',
			)[ $case ] ?? '';
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The exact job and core helpers observe this proxy; finally restores the original connection.
			$wpdb   = $proxy;
			$before = time();
			if ( 'H' === $case ) {
				$job->run_garbage_collection();
			} else {
				$job->handle_subtitle_sync_cron( 71 );
			}
			$after = time();
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the original connection before independent snapshots.
			$wpdb       = $native;
			$after_rows = $snapshot();
			$retry      = \wp_get_scheduled_event( 'free_library_sync_youtube_subtitles_action', array( 71, 1 ) );
			$failure    = in_array( $case, array( 'B', 'C', 'E', 'F', 'G' ), true );
			\editorial_rehearsal_assert( $failure ? ( false !== $retry && $retry->timestamp >= $before + 30 && $retry->timestamp <= $after + 30 && array( 71, 1 ) === $retry->args ) : false === $retry, 'Exact existing retry interval/arguments: ' . $case );
			$events = array();
			foreach ( \_get_cron_array() as $timestamp => $hooks ) {
				foreach ( $hooks['free_library_sync_youtube_subtitles_action'] ?? array() as $event ) {
					if ( 71 === ( $event['args'][0] ?? null ) ) {
						$events[] = $event;
					}
				}
			}
			\editorial_rehearsal_assert( count( $events ) === ( $failure ? 1 : 0 ), 'Exactly one retry, no silent or duplicate trigger: ' . $case );
			\editorial_rehearsal_assert( $before_versions === $native->get_results( $native->prepare( 'SELECT * FROM %i ORDER BY id', $versions ), ARRAY_A ), 'Version/reference rows untouched: ' . $case );
			if ( 'A' === $case ) {
				\editorial_rehearsal_assert( array() === $after_rows && array( 'fixture-caption-6' ) === Free_Library_YouTube_API::$deleted, 'Clean empty source reconciles only tracked binding.' );
			} elseif ( 'D' === $case ) {
				\editorial_rehearsal_assert( array( '6', '7', '10' ) === array_column( $after_rows, 'id' ) && array( 'fixture-caption-8', 'fixture-caption-9' ) === Free_Library_YouTube_API::$deleted, 'Exact OR stale membership.' );
				\editorial_rehearsal_assert( array_values( array_filter( $before_rows, static fn ( $row ) => in_array( $row['id'], array( '6', '7', '10' ), true ) ) ) === $after_rows, 'Canonical and unrelated bindings unchanged.' );
				\editorial_rehearsal_assert( 2 === count( $proxy->pairs ) && str_contains( $proxy->pairs[0], '= 72 AND subtitle_version_id = 73' ) && str_contains( $proxy->pairs[1], '= 74 AND subtitle_version_id = 73' ), 'Primary/date dedup and main/dub pair order.' );
			} elseif ( 'G' === $case ) {
				$expected                     = $before_rows;
				$expected[0]['sync_status']   = 'processing';
				$expected[0]['source_hash']   = 'fixture-hash';
				$expected[0]['attempts']      = '1';
				$expected[0]['date_modified'] = $after_rows[0]['date_modified'];
				\editorial_rehearsal_assert( $expected === $after_rows && array( 'fixture-72' ) === Free_Library_YouTube_API::$uploaded && array() === Free_Library_YouTube_API::$deleted, 'Unpublished upload retained with predecessor and stale rows.' );
			} else {
				\editorial_rehearsal_assert( $before_rows === $after_rows && array() === Free_Library_YouTube_API::$deleted, 'Refused/GC operation retains rows and captions: ' . $case );
			}
			if ( 'G' !== $case ) {
				\editorial_rehearsal_assert( array() === Free_Library_YouTube_API::$uploaded, 'No provider upload: ' . $case );
			}
			if ( in_array( $case, array( 'B', 'C', 'E' ), true ) ) {
				$faults = array_values( array_filter( $proxy->observations, static fn ( $observation ) => $observation['fault'] ?? false ) );
				\editorial_rehearsal_assert( 1 === count( $faults ) && true === $faults[0]['diagnostic_nonempty'], 'Actual native read error observed.' );
				\editorial_rehearsal_assert( end( $proxy->observations ) === $faults[0], 'Read refusal stops before another query clears its diagnostic.' );
			}
			if ( in_array( $case, array( 'F', 'G' ), true ) ) {
				\editorial_rehearsal_assert( 1 === count( Free_Library_YouTube_API::$temporary_paths ) && ! file_exists( Free_Library_YouTube_API::$temporary_paths[0] ), 'Owned iteration temporary removed after reservation/publication path.' );
				$zeros = array_values( array_filter( $proxy->observations, static fn ( $observation ) => 'zero-write' === $observation['kind'] ) );
				\editorial_rehearsal_assert(
					array(
						array(
							'kind'             => 'zero-write',
							'type'             => 'int',
							'value'            => 0,
							'diagnostic_empty' => true,
						),
					) === $zeros,
					'Actual native integer-zero acknowledgement.'
				);
			}
			if ( 'H' === $case ) {
				sort( Free_Library_Media_Service::$candidates );
				\editorial_rehearsal_assert( array( 201, 202 ) === Free_Library_Media_Service::$candidates, 'Exact original GC grace/status/attachment candidate set.' );
			}
			$measurements[ $case ] = array(
				'reads_and_faults'   => $proxy->observations,
				'retry'              => $failure,
				'provider_uploads'   => count( Free_Library_YouTube_API::$uploaded ),
				'provider_deletions' => Free_Library_YouTube_API::$deleted,
			);
		}
		return array(
			'cases'          => $measurements,
			'source_sha256'  => hash_file( 'sha256', '/fixtures/free-library/free-library.php' ),
			'fixture_sha256' => hash_file( 'sha256', __FILE__ ),
			'boundary'       => 'Native wpdb; exact current source methods; synthetic providers only.',
		);
	} finally {
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Unconditionally restore the original driver even on a failed assertion.
		$wpdb = $native;
		$native->query( $native->prepare( 'DROP TABLE IF EXISTS %i', $bindings ) );
		$native->query( $native->prepare( 'DROP TABLE IF EXISTS %i', $versions ) );
		\wp_clear_scheduled_hook( 'free_library_sync_youtube_subtitles_action', array( 71, 1 ) );
		$native->suppress_errors( $prior_suppression );
	}
}

<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- The runner mounts this fixture at its fixed test path.
/**
 * Native visibility-storage reconciliation rehearsal on the contracted schema.
 *
 * @package FreeLibrary\Tests\Integration
 */

declare( strict_types=1 );

/**
 * Scoped real-wpdb observer for exact reconciliation writes and caller state.
 */
final class Filecmd_Visibility_Storage_WPDB extends wpdb {
	/** Selected fixture fault.
	 *
	 * @var string
	 */
	public $visibility_fault = '';
	/** Canonical items table.
	 *
	 * @var string
	 */
	public $visibility_items_table = '';
	/** Canonical version table.
	 *
	 * @var string
	 */
	public $visibility_versions_table = '';
	/** Exact owned item ID.
	 *
	 * @var int
	 */
	public $visibility_item_id = 0;
	/** Exact version IDs watched by this connection.
	 *
	 * @var array<int,int>
	 */
	public $visibility_version_ids = array();
	/** Independent connection used to inspect advisory-lock ownership.
	 *
	 * @var wpdb
	 */
	private $visibility_independent_db;
	/** Whether the service invocation is being measured.
	 *
	 * @var bool
	 */
	private $visibility_observing = false;
	/** Whether the one bounded probe fault was already injected.
	 *
	 * @var bool
	 */
	private $visibility_unknown_probe_injected = false;
	/** Native DML statement count during observation.
	 *
	 * @var int
	 */
	public $visibility_dml = 0;
	/** Exact transaction-control call counts.
	 *
	 * @var array<string,int>
	 */
	public $visibility_controls = array(
		'start'             => 0,
		'commit'            => 0,
		'rollback'          => 0,
		'savepoint'         => 0,
		'release_savepoint' => 0,
	);
	/** Native return-shape facts for observed transaction controls.
	 *
	 * @var array<string,array<int,array{integer:bool,zero:bool,clean:bool}>>
	 */
	public $visibility_control_results = array();
	/** Number of intentionally failed transaction probes.
	 *
	 * @var int
	 */
	public $visibility_probe_failures = 0;
	/** Number of exact owned version update attempts.
	 *
	 * @var int
	 */
	public $visibility_version_update_attempts = 0;
	/** Native affected rows for watched version updates.
	 *
	 * @var int
	 */
	public $visibility_native_version_updates = 0;
	/**
	 * Notes of an earlier fingerprint, which come before the write of a binding.
	 *
	 * @var int
	 */
	public $visibility_version_notes = 0;
	/** Number of exact owned item update attempts.
	 *
	 * @var int
	 */
	public $visibility_item_update_attempts = 0;
	/** Native affected rows for watched item updates.
	 *
	 * @var int
	 */
	public $visibility_native_item_updates = 0;
	/** Captured protected references by exact version ID.
	 *
	 * @var array<int,string>
	 */
	public $visibility_attempted_version_references = array();
	/** Captured protected cover reference.
	 *
	 * @var string
	 */
	public $visibility_attempted_cover_reference = '';
	/** Independent observations of the held item lock.
	 *
	 * @var array<int,bool>
	 */
	public $visibility_lock_observations = array();

	/**
	 * Open a real independent connection while retaining the harness connection
	 * as the lock observer.
	 *
	 * @param string $fault Exact fixture fault.
	 * @param string $items_table Canonical items table.
	 * @param string $versions_table Canonical versions table.
	 * @param int    $item_id Exact synthetic item.
	 * @param int    $version_id Exact synthetic version, when applicable.
	 * @param wpdb   $independent_db Original harness connection.
	 */
	public function __construct( string $fault, string $items_table, string $versions_table, int $item_id, int $version_id, wpdb $independent_db ) {
		parent::__construct( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
		$this->set_prefix( $independent_db->prefix );
		$this->visibility_fault          = $fault;
		$this->visibility_items_table    = $items_table;
		$this->visibility_versions_table = $versions_table;
		$this->visibility_item_id        = $item_id;
		$this->visibility_version_ids    = 0 < $version_id ? array( $version_id ) : array();
		$this->visibility_independent_db = $independent_db;
	}

	/** Add another exact version to the same multi-binding observation.
	 *
	 * @param int $version_id Additional exact version ID.
	 */
	public function visibility_add_version_id( int $version_id ): void {
		if ( $version_id > 0 && ! in_array( $version_id, $this->visibility_version_ids, true ) ) {
			$this->visibility_version_ids[] = $version_id;
		}
	}

	/** Reset counters after all fixture and caller-transaction setup. */
	public function visibility_begin_observation(): void {
		$this->visibility_observing                    = true;
		$this->visibility_unknown_probe_injected       = false;
		$this->visibility_dml                          = 0;
		$this->visibility_controls                     = array(
			'start'             => 0,
			'commit'            => 0,
			'rollback'          => 0,
			'savepoint'         => 0,
			'release_savepoint' => 0,
		);
		$this->visibility_control_results              = array();
		$this->visibility_probe_failures               = 0;
		$this->visibility_version_update_attempts      = 0;
		$this->visibility_native_version_updates       = 0;
		$this->visibility_version_notes                = 0;
		$this->visibility_item_update_attempts         = 0;
		$this->visibility_native_item_updates          = 0;
		$this->visibility_attempted_version_references = array();
		$this->visibility_attempted_cover_reference    = '';
		$this->visibility_lock_observations            = array();
	}

	/** Stop classifying native reads used for independent verification. */
	public function visibility_end_observation(): void {
		$this->visibility_observing = false;
	}

	/**
	 * Observe bounded transaction controls, writes, and one injected unknown probe.
	 *
	 * @param string|null $query SQL from wpdb.
	 * @return int|bool Native wpdb result.
	 */
	public function query( $query ) {
		$sql      = is_string( $query ) ? trim( $query ) : '';
		$control  = '';
		$is_write = 1 === preg_match( '/\A(?:INSERT|UPDATE|DELETE|REPLACE|ALTER|CREATE|DROP|TRUNCATE)\b/i', $sql );

		if ( $this->visibility_observing ) {
			if ( 1 === preg_match( '/\A(?:START\s+TRANSACTION|BEGIN)\b/i', $sql ) ) {
				$control = 'start';
			} elseif ( 1 === preg_match( '/\ACOMMIT\b/i', $sql ) ) {
				$control = 'commit';
			} elseif ( 1 === preg_match( '/\AROLLBACK\b/i', $sql ) ) {
				$control = 'rollback';
			} elseif ( 1 === preg_match( '/\ASAVEPOINT\s/i', $sql ) ) {
				$control = 'savepoint';
			} elseif ( 1 === preg_match( '/\ARELEASE\s+SAVEPOINT\s/i', $sql ) ) {
				$control = 'release_savepoint';
			}
			if ( '' !== $control ) {
				++$this->visibility_controls[ $control ];
			}
			if ( $is_write ) {
				++$this->visibility_dml;
			}
			if (
				'unknown_savepoint' === $this->visibility_fault
				&& ! $this->visibility_unknown_probe_injected
				&& 'savepoint' === $control
			) {
				$this->visibility_unknown_probe_injected = true;
				++$this->visibility_probe_failures;
				$this->last_error    = 'FILECMD_VISIBILITY_STORAGE_DIAGNOSTIC_SAVEPOINT|FILECMD_VISIBILITY_STORAGE_DIAGNOSTIC_PROBE';
				$this->rows_affected = 0;
				return false;
			}
		}

		$result = parent::query( $query );
		if ( $this->visibility_observing && '' !== $control ) {
			$this->visibility_control_results[ $control ][] = array(
				'integer' => is_int( $result ),
				'zero'    => 0 === $result,
				'clean'   => '' === (string) $this->last_error,
			);
		}
		return $result;
	}

	/**
	 * Inject the fixed per-binding write faults on real native SQL only.
	 *
	 * @param string $table Table name.
	 * @param array  $data Update values.
	 * @param array  $where Row identity.
	 * @param array  $format Update formats.
	 * @param array  $where_format Where formats.
	 * @return int|false Native or deliberately acknowledged result.
	 */
	public function update( $table, $data, $where, $format = null, $where_format = null ) {
		$owned = $this->visibility_observing && is_array( $where ) && isset( $where['id'] );
		if ( $owned && $table === $this->visibility_versions_table && in_array( (int) $where['id'], $this->visibility_version_ids, true ) && array( 'source_metadata' ) === array_keys( $data ) ) {
			++$this->visibility_version_notes;
			return parent::update( $table, $data, $where, $format, $where_format );
		}
		if ( $owned && $table === $this->visibility_versions_table && in_array( (int) $where['id'], $this->visibility_version_ids, true ) ) {
			++$this->visibility_version_update_attempts;
			if ( isset( $data['source_value'] ) && is_scalar( $data['source_value'] ) ) {
				$this->visibility_attempted_version_references[ (int) $where['id'] ] = (string) $data['source_value'];
			}
			$this->visibility_observe_item_lock();
			if ( 'drop_version_update_ack' === $this->visibility_fault ) {
				$this->last_error    = '';
				$this->rows_affected = 1;
				return 1;
			}
			if ( 'partial_attachment_update' === $this->visibility_fault && array_key_exists( 'source_type', $data ) && array_key_exists( 'source_value', $data ) ) {
				$data   = array( 'source_type' => $data['source_type'] );
				$format = array( '%s' );
			} elseif ( 'wrong_version_reference' === $this->visibility_fault && array_key_exists( 'source_value', $data ) ) {
				$data['source_value'] = 'protected-local://fixture/wrong-reference.pdf';
			}
			$updated = parent::update( $table, $data, $where, $format, $where_format );
			if ( is_int( $updated ) ) {
				$this->visibility_native_version_updates += $updated;
			}
			return $updated;
		}

		if ( $owned && $table === $this->visibility_items_table && $this->visibility_item_id === (int) $where['id'] && array_key_exists( 'thumbnail_path', $data ) ) {
			++$this->visibility_item_update_attempts;
			$this->visibility_attempted_cover_reference = is_scalar( $data['thumbnail_path'] ) ? (string) $data['thumbnail_path'] : '';
			$this->visibility_observe_item_lock();
			if ( 'cover_unrelated_extra_data' === $this->visibility_fault ) {
				$data['extra_data'] = '{"fixture_unrelated":"must-roll-back"}';
				if ( is_array( $format ) ) {
					$format[] = '%s';
				}
			}
			$updated = parent::update( $table, $data, $where, $format, $where_format );
			if ( is_int( $updated ) ) {
				$this->visibility_native_item_updates += $updated;
			}
			return $updated;
		}

		return parent::update( $table, $data, $where, $format, $where_format );
	}

	/**
	 * Ask another connection whether the shared item lock is held mid-write.
	 */
	private function visibility_observe_item_lock(): void {
		$lock_name = 'free_library_item_storage_' . $this->visibility_item_id;
		$value     = $this->visibility_independent_db->get_var(
			$this->visibility_independent_db->prepare( 'SELECT GET_LOCK(%s, 0)', $lock_name )
		);
		$clean     = '' === (string) $this->visibility_independent_db->last_error;
		$held      = $clean && '0' === (string) $value;
		if ( $clean && '1' === (string) $value ) {
			$this->visibility_independent_db->get_var(
				$this->visibility_independent_db->prepare( 'SELECT RELEASE_LOCK(%s)', $lock_name )
			);
		}
		$this->visibility_lock_observations[] = $held;
	}
}

/**
 * The metadata of a version whose file was moved: its own, and the fingerprint it had.
 *
 * @param array $before Full version row before the move.
 * @param array $after  The same row with its new reference.
 * @return string Expected source_metadata.
 */
function filecmd_visibility_remembered( array $before, array $after ): string {
	$toc                           = new Free_Library_Version_TOC_Service();
	$metadata                      = json_decode( (string) $before['source_metadata'] );
	$metadata                      = $metadata instanceof stdClass ? $metadata : new stdClass();
	$metadata->former_fingerprints = array(
		'now' => $toc->source_fingerprint( $after ),
		'was' => array( $toc->source_fingerprint( $before ) ),
	);
	return (string) wp_json_encode( $metadata, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
}

/** Run the selected storage migration cases through real wpdb and local storage.
 *
 * @param array<string,int> $users Synthetic WordPress principals.
 * @return array<string,mixed> Bounded fixture facts and native row counts.
 */
function filecmd_visibility_storage_cases( array $users ): array { // phpcs:ignore Universal.Files.SeparateFunctionsFromOO.Mixed -- This fixture needs one proxy class and procedural assertions.
	global $wpdb;
	filecmd_assert( class_exists( 'Free_Library_Media_Storage_Migration' ), 'Visibility storage migration service is not loaded.' );
	filecmd_assert( method_exists( 'Free_Library_Media_Storage_Migration', 'reconcile_item' ), 'Visibility storage reconciliation entry point is unavailable.' );
	filecmd_assert( class_exists( 'Free_Library_Local_Storage' ), 'Actual local storage service is not loaded.' );
	filecmd_assert( 1 === preg_match( '/\Afl_filecmd_[a-f0-9]{8}\z/', (string) DB_NAME ) && false === Free_Library_Transaction_State::is_active( $wpdb ), 'Visibility storage fixture requires its idle disposable database.' );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Identify the owned synthetic database before measured operations.
	filecmd_assert( DB_NAME === $wpdb->get_var( 'SELECT DATABASE()' ) && '' === $wpdb->last_error, 'Visibility storage fixture selected an unexpected database.' );

	$original_db              = $wpdb;
	$original_user            = get_current_user_id();
	$items_table              = filecmd_table( 'items' );
	$versions_table           = filecmd_table( 'item_versions' );
	$root                     = '/tmp/fl-visibility-storage-' . bin2hex( random_bytes( 8 ) );
	$public_uploads           = $root . '/public/uploads';
	$public_library           = $public_uploads . '/free-library';
	$private_root             = $root . '/private-media';
	$created_items            = array();
	$created_versions         = array();
	$created_attachments      = array();
	$proxies                  = array();
	$http_calls               = 0;
	$schedule_calls           = 0;
	$deleted_attachments      = array();
	$expected_cleanup         = array(
		'status' => 'deferred',
		'reason' => 'reference_write_coordination_required',
	);
	$diagnostics              = array(
		'FILECMD_VISIBILITY_STORAGE_DIAGNOSTIC_SAVEPOINT',
		'FILECMD_VISIBILITY_STORAGE_DIAGNOSTIC_PROBE',
	);
	$effects_filter           = static function ( $preempt, $args, $url ) use ( &$http_calls ) {
		unset( $args, $url );
		++$http_calls;
		return new WP_Error( 'filecmd_visibility_http_blocked', 'Synthetic HTTP is blocked in this local rehearsal.' );
	};
	$upload_filter            = static function ( array $uploads ) use ( $public_uploads ): array {
		$subdir             = '/2026/10';
		$baseurl            = 'https://file-command-rehearsal.invalid/uploads';
		$uploads['basedir'] = $public_uploads;
		$uploads['baseurl'] = $baseurl;
		$uploads['subdir']  = $subdir;
		$uploads['path']    = $public_uploads . $subdir;
		$uploads['url']     = $baseurl . $subdir;
		$uploads['error']   = false;
		return $uploads;
	};
	$private_root_filter      = static function ( $configured ) use ( $private_root ): string {
		unset( $configured );
		return $private_root;
	};
	$schedule_filter          = static function ( $pre, $event, $wp_error = false ) use ( &$schedule_calls ) {
		unset( $wp_error );
		if ( is_object( $event ) && 'free_library_process_cover_derivatives' === ( $event->hook ?? '' ) ) {
			++$schedule_calls;
			return true;
		}
		return $pre;
	};
	$delete_attachment_action = static function ( $attachment_id ) use ( &$deleted_attachments ): void {
		$deleted_attachments[] = (int) $attachment_id;
	};
	$known_attachment_filter  = static function ( $attachment_id ) use ( &$created_attachments ): void {
		if ( in_array( (int) $attachment_id, $created_attachments, true ) ) {
			$GLOBALS['filecmd_visibility_deleted_attachment_count'] = (int) ( $GLOBALS['filecmd_visibility_deleted_attachment_count'] ?? 0 ) + 1;
		}
	};

	add_filter( 'pre_http_request', $effects_filter, PHP_INT_MAX, 3 );
	add_filter( 'upload_dir', $upload_filter, PHP_INT_MAX, 1 );
	add_filter( 'free_library_private_media_root', $private_root_filter, PHP_INT_MAX, 1 );
	add_filter( 'pre_schedule_event', $schedule_filter, PHP_INT_MAX, 3 );
	add_action( 'delete_attachment', $delete_attachment_action, PHP_INT_MAX, 1 );
	add_action( 'delete_attachment', $known_attachment_filter, PHP_INT_MAX - 1, 1 );
	$GLOBALS['filecmd_visibility_deleted_attachment_count'] = 0;

	$make_item    = static function ( string $label ) use ( $users, &$created_items ): int {
		$item_id         = filecmd_item( 'filecmd-visibility-' . $label . '-' . bin2hex( random_bytes( 5 ) ), $users['owner'], 'private', 'private' );
		$created_items[] = $item_id;
		return $item_id;
	};
	$make_source  = static function ( int $item_id, string $filename, string $bytes ) use ( $public_library ): array {
		$relative  = 'items/item_' . $item_id . '/' . $filename;
		$path      = $public_library . '/' . $relative;
		$directory = dirname( $path );
		filecmd_assert( file_exists( $directory ) || wp_mkdir_p( $directory ), 'Synthetic public source directory could not be created.' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Write only bounded synthetic bytes beneath this fixture's unique /tmp root.
		filecmd_assert( false !== file_put_contents( $path, $bytes, LOCK_EX ), 'Synthetic public source bytes could not be written.' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Restrict the synthetic source file to the current fixture user.
		chmod( $path, 0600 );
		return array(
			'reference' => 'free-library/' . $relative,
			'path'      => $path,
			'bytes'     => $bytes,
		);
	};
	$make_version = static function ( int $item_id, string $filename, array $source, array $overrides = array() ) use ( $users, &$created_versions ): int {
		$version_id         = filecmd_version( $item_id, $users['owner'], $filename, $source['reference'], null, $overrides );
		$created_versions[] = $version_id;
		return $version_id;
	};
	$make_proxy   = static function ( string $fault, int $item_id, int $version_id = 0 ) use ( $items_table, $versions_table, $original_db, &$proxies ): Filecmd_Visibility_Storage_WPDB {
		$proxy     = new Filecmd_Visibility_Storage_WPDB( $fault, $items_table, $versions_table, $item_id, $version_id, $original_db );
		$proxies[] = $proxy;
		return $proxy;
	};
	$call         = static function ( int $item_id, Filecmd_Visibility_Storage_WPDB $proxy, bool $dry_run = false ) use ( $original_db, &$http_calls, &$schedule_calls, $diagnostics ): array {
		global $wpdb;
		$before         = filecmd_visibility_snapshot( $item_id );
		$queue_before   = filecmd_visibility_queue_snapshot();
		$effects_before = filecmd_visibility_effect_snapshot( $http_calls );
		$proxy->visibility_begin_observation();
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Swap only the fixture-scoped real wpdb observer around the service call.
		$wpdb   = $proxy;
		$result = null;
		$thrown = null;
		try {
			$result = Free_Library_Media_Storage_Migration::reconcile_item( $item_id, $dry_run, true, false );
		} catch ( Throwable $error ) {
			$thrown = $error;
		} finally {
			$proxy->visibility_end_observation();
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the original wpdb connection before independent reads.
			$wpdb = $original_db;
		}
		$after         = filecmd_visibility_snapshot( $item_id );
		$queue_after   = filecmd_visibility_queue_snapshot();
		$effects_after = filecmd_visibility_effect_snapshot( $http_calls );
		$proxy_idle    = false === Free_Library_Transaction_State::is_active( $proxy );
		$lock_released = filecmd_visibility_item_lock_is_released( $original_db, $item_id );
		filecmd_visibility_assert_private_result(
			array(
				'result' => $result,
				'thrown' => $thrown,
			),
			$diagnostics
		);
		return array(
			'result'         => $result,
			'thrown'         => $thrown,
			'before'         => $before,
			'after'          => $after,
			'queue_before'   => $queue_before,
			'queue_after'    => $queue_after,
			'effects_before' => $effects_before,
			'effects_after'  => $effects_after,
			'proxy'          => $proxy,
			'proxy_idle'     => $proxy_idle,
			'lock_released'  => $lock_released,
			'schedule_calls' => $schedule_calls,
		);
	};

	try {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Create only the unique synthetic /tmp root with its required private mode.
		filecmd_assert( mkdir( $root, 0700 ), 'Isolated storage root could not be created.' );
		wp_set_current_user( $users['owner'] );

		// Case 1: dry-run with no selected source leaves both storage roots absent.
		$item_id        = $make_item( 'dry-run' );
		$before         = filecmd_visibility_snapshot( $item_id );
		$queue_before   = filecmd_visibility_queue_snapshot();
		$tree_before    = filecmd_visibility_tree_snapshot( $root );
		$effects_before = filecmd_visibility_effect_snapshot( $http_calls );
		$proxy          = $make_proxy( '', $item_id );
		$attempt        = $call( $item_id, $proxy, true );
		$tree_after     = filecmd_visibility_tree_snapshot( $root );
		filecmd_assert( null === $attempt['thrown'], 'Dry-run reconciliation threw unexpectedly.' );
		filecmd_visibility_assert_success_report( $attempt['result'], 0, $expected_cleanup );
		filecmd_assert( $before === $attempt['after'] && $before === $attempt['before'], 'Dry-run changed full item/version rows.' );
		filecmd_assert( ! file_exists( $public_uploads ) && ! file_exists( $public_library ) && ! file_exists( $private_root ), 'Dry-run created a public or protected storage root.' );
		filecmd_assert( $queue_before === $attempt['queue_before'] && $queue_before === $attempt['queue_after'] && $tree_before === $tree_after && 0 === $attempt['schedule_calls'], 'Dry-run changed files, the cover queue, or scheduler.' );
		filecmd_assert( $effects_before === $attempt['effects_before'] && $effects_before === $attempt['effects_after'], 'Dry-run triggered a selected external effect.' );
		filecmd_assert( 0 === $proxy->visibility_dml && 0 === array_sum( $proxy->visibility_controls ), 'Dry-run performed DML or transaction control.' );
		filecmd_assert( true === $attempt['proxy_idle'] && true === $attempt['lock_released'], 'Dry-run left a transaction or item lock active.' );
		filecmd_assert( 0 === $proxy->visibility_native_version_updates && 0 === $proxy->visibility_native_item_updates && 0 === $proxy->visibility_version_update_attempts && 0 === $proxy->visibility_item_update_attempts && array() === $proxy->visibility_lock_observations, 'Dry-run attempted a native binding write or item lock.' );
		$facts       = array( 'dry_run_inert' => true );
		$native_rows = array( 'dry_run' => 0 );
		$proxy->close();

		// Case 2: two real public-local bindings copy to protected storage and commit independently.
		$item_id        = $make_item( 'public-to-private' );
		$first_source   = $make_source( $item_id, 'draft.pdf', filecmd_pdf_bytes( 'visibility-draft' ) );
		$second_source  = $make_source( $item_id, 'quarantined.pdf', filecmd_pdf_bytes( 'visibility-quarantined' ) );
		$first_version  = $make_version(
			$item_id,
			'draft.pdf',
			$first_source,
			array(
				'language_code'       => null,
				'readiness_status'    => 'draft',
				'is_primary'          => 1,
				'playback_compatible' => 0,
				'source_metadata'     => '{"opaque":{"preserve":true},"fixture":"draft"}',
			)
		);
		$second_version = $make_version(
			$item_id,
			'quarantined.pdf',
			$second_source,
			array(
				'language_code'    => 'de',
				'readiness_status' => 'quarantined',
				'is_primary'       => 0,
				'version_role'     => 'translated_document',
				'source_metadata'  => '{"opaque":["keep",7],"fixture":"quarantined"}',
			)
		);
		$before         = filecmd_visibility_snapshot( $item_id );
		$guard_effects  = filecmd_visibility_effect_snapshot( $http_calls );
		$guard_queue    = filecmd_visibility_queue_snapshot();
		$guard_tree     = filecmd_visibility_tree_snapshot( $root );
		foreach ( array( (string) $item_id, (object) $before['item'] ) as $guard_item ) {
			$guard = Free_Library_Media_Storage_Migration::assert_private_transition_safe( $guard_item );
			filecmd_assert( is_wp_error( $guard ) && 'free_library_private_storage_transition_required' === $guard->get_error_code() && 409 === $guard->get_error_data()['status'], 'Prepared safety reads did not refuse the public version references.' );
		}
		$guard = Free_Library_Media_Storage_Migration::assert_private_transition_safe( 0 );
		filecmd_assert( is_wp_error( $guard ) && 'free_library_item_missing' === $guard->get_error_code(), 'Prepared item lookup did not preserve the missing-item outcome.' );
		filecmd_assert( filecmd_visibility_snapshot( $item_id ) === $before && filecmd_visibility_tree_snapshot( $root ) === $guard_tree, 'Refused private preflight changed rows or files.' );
		filecmd_assert( filecmd_visibility_effect_snapshot( $http_calls ) === $guard_effects && filecmd_visibility_queue_snapshot() === $guard_queue, 'Refused private preflight changed selected effects or the cover queue.' );
		$proxy = $make_proxy( '', $item_id, $first_version );
		$proxy->visibility_add_version_id( $second_version );
		$attempt = $call( $item_id, $proxy );
		filecmd_assert( null === $attempt['thrown'], 'Public-to-private reconciliation threw unexpectedly.' );
		filecmd_visibility_assert_success_report( $attempt['result'], 2, $expected_cleanup );
		$after_first     = filecmd_row( $versions_table, $first_version );
		$after_second    = filecmd_row( $versions_table, $second_version );
		$expected_first  = $before['versions'][0];
		$expected_second = $before['versions'][1];
		filecmd_assert( 2 === count( $attempt['proxy']->visibility_attempted_version_references ), 'Both local bindings did not reach their checked write path.' );
		$expected_first['source_value']  = $attempt['proxy']->visibility_attempted_version_references[ $first_version ];
		$expected_second['source_value'] = $attempt['proxy']->visibility_attempted_version_references[ $second_version ];
		// A moved file remembers its earlier fingerprint, so that course links to it keep working (ADR-0201).
		$expected_first['source_metadata']  = filecmd_visibility_remembered( $before['versions'][0], $expected_first );
		$expected_second['source_metadata'] = filecmd_visibility_remembered( $before['versions'][1], $expected_second );
		filecmd_assert( $expected_first === $after_first && $expected_second === $after_second, 'Successful migration changed fields outside the exact source_value overlays and the remembered fingerprints.' );
		filecmd_assert( $before['item'] === $attempt['after']['item'] && $after_first === $attempt['after']['versions'][0] && $after_second === $attempt['after']['versions'][1], 'Successful migration changed item or version census unexpectedly.' );
		filecmd_assert( filecmd_visibility_copy_matches( $attempt['proxy']->visibility_attempted_version_references[ $first_version ], $first_source['bytes'], $public_library, $private_root ) && filecmd_visibility_copy_matches( $attempt['proxy']->visibility_attempted_version_references[ $second_version ], $second_source['bytes'], $public_library, $private_root ), 'Successful migration did not retain exact protected copies.' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Read only the exact synthetic local sources to prove byte retention.
		filecmd_assert( is_file( $first_source['path'] ) && file_get_contents( $first_source['path'] ) === $first_source['bytes'] && is_file( $second_source['path'] ) && file_get_contents( $second_source['path'] ) === $second_source['bytes'], 'Successful cleanup request removed or altered an original source.' );
		filecmd_assert( 2 === $proxy->visibility_version_update_attempts && 2 === $proxy->visibility_native_version_updates && 2 === $proxy->visibility_version_notes, 'Successful migration did not perform both native version writes and their notes.' );
		filecmd_assert( 2 === $proxy->visibility_controls['start'] && 2 === $proxy->visibility_controls['commit'] && 0 === $proxy->visibility_controls['rollback'] && filecmd_visibility_controls_are_zero( $proxy ), 'Per-binding native transaction controls did not accept their exact zero results.' );
		filecmd_assert( 2 === count( $proxy->visibility_lock_observations ) && array( true, true ) === $proxy->visibility_lock_observations, 'Independent observer did not see the shared item lock during each binding write.' );
		filecmd_assert( $attempt['queue_before'] === $attempt['queue_after'] && 0 === $attempt['schedule_calls'], 'Successful version-only migration touched the cover queue.' );
		filecmd_assert( $attempt['effects_before'] === $attempt['effects_after'] && true === $attempt['proxy_idle'] && true === $attempt['lock_released'], 'Successful migration left a transaction, lock, or selected external effect.' );
		$guard_effects = filecmd_visibility_effect_snapshot( $http_calls );
		$guard_queue   = filecmd_visibility_queue_snapshot();
		$guard_tree    = filecmd_visibility_tree_snapshot( $root );
		foreach ( array( (string) $item_id, (object) $attempt['after']['item'] ) as $guard_item ) {
			filecmd_assert( true === Free_Library_Media_Storage_Migration::assert_private_transition_safe( $guard_item ), 'Prepared safety reads did not admit the exact protected version references.' );
		}
		filecmd_assert( filecmd_visibility_snapshot( $item_id ) === $attempt['after'] && filecmd_visibility_tree_snapshot( $root ) === $guard_tree, 'Successful private preflight changed rows or files.' );
		filecmd_assert( filecmd_visibility_effect_snapshot( $http_calls ) === $guard_effects && filecmd_visibility_queue_snapshot() === $guard_queue, 'Successful private preflight changed selected effects or the cover queue.' );
		$facts['private_copy_preserves_full_version_rows'] = true;
		$facts['per_binding_lock_and_zero_controls']       = true;
		$facts['private_preflight_prepared_identifiers']   = true;
		$native_rows['public_to_private']                  = $proxy->visibility_native_version_updates;
		$proxy->close();

		// Cases 3 and 5: acknowledged drop and wrong bytes each refuse and retain the copy.
		foreach ( array(
			'dropped_version_update_ack' => 'drop_version_update_ack',
			'wrong_version_source_value' => 'wrong_version_reference',
		) as $fact_name => $fault ) {
			$item_id    = $make_item( $fact_name );
			$source     = $make_source( $item_id, $fact_name . '.pdf', filecmd_pdf_bytes( $fact_name ) );
			$version_id = $make_version(
				$item_id,
				$fact_name . '.pdf',
				$source,
				array(
					'language_code'    => null,
					'readiness_status' => 'quarantined',
					'source_metadata'  => '{"opaque":"fault-proof"}',
				)
			);
			$before     = filecmd_visibility_snapshot( $item_id );
			$proxy      = $make_proxy( $fault, $item_id, $version_id );
			$attempt    = $call( $item_id, $proxy );
			filecmd_assert( null === $attempt['thrown'], 'Version write fault threw instead of returning a bounded failure.' );
			filecmd_visibility_assert_failed_report( $attempt['result'], $expected_cleanup );
			filecmd_assert( $before === $attempt['after'], 'Version write fault did not restore exact full item/version preimages.' );
			filecmd_assert( 1 === count( $proxy->visibility_attempted_version_references ), 'Version write fault was not reached.' );
			$copy_reference = $proxy->visibility_attempted_version_references[ $version_id ];
			filecmd_assert( filecmd_visibility_copy_matches( $copy_reference, $source['bytes'], $public_library, $private_root ), 'Uncertain protected copy was not retained after a refused update.' );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Read only the exact synthetic local source to prove byte retention.
			filecmd_assert( is_file( $source['path'] ) && file_get_contents( $source['path'] ) === $source['bytes'], 'Failed version update removed or changed the original.' );
			filecmd_assert( 1 === $proxy->visibility_version_update_attempts, 'Version write fault did not reach exactly one update attempt.' );
			if ( 'drop_version_update_ack' === $fault ) {
				filecmd_assert( 0 === $proxy->visibility_native_version_updates && 1 === $proxy->visibility_version_notes && 1 === $proxy->visibility_dml, 'Dropped acknowledgement reached a native version update besides the note that was rolled back.' );
			} else {
				filecmd_assert( 1 === $proxy->visibility_native_version_updates, 'Wrong source value did not execute one native version update.' );
			}
			filecmd_assert( 1 === $proxy->visibility_controls['start'] && 0 === $proxy->visibility_controls['commit'] && 1 === $proxy->visibility_controls['rollback'] && filecmd_visibility_controls_are_zero( $proxy ) && true === $attempt['proxy_idle'] && true === $attempt['lock_released'], 'Version write failure did not roll back cleanly and release its item lock.' );
			filecmd_assert( $attempt['queue_before'] === $attempt['queue_after'] && 0 === $attempt['schedule_calls'] && $attempt['effects_before'] === $attempt['effects_after'], 'Version write failure changed the cover queue or selected external effects.' );
			$facts[ $fact_name . '_rolled_back_copy_retained' ] = true;
			$native_rows[ $fact_name ]                          = $proxy->visibility_native_version_updates;
			$proxy->close();
		}

		// Case 4: partial attachment conversion is rolled back without deleting its source.
		$item_id        = $make_item( 'partial-attachment' );
		$attachment_dir = $public_uploads . '/2026/10';
		filecmd_assert( file_exists( $attachment_dir ) || wp_mkdir_p( $attachment_dir ), 'Synthetic attachment directory could not be created.' );
		$attachment_path  = $attachment_dir . '/filecmd-visibility-' . bin2hex( random_bytes( 4 ) ) . '.pdf';
		$attachment_bytes = filecmd_pdf_bytes( 'visibility-attachment' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Write only bounded synthetic bytes beneath this fixture's unique /tmp root.
		filecmd_assert( false !== file_put_contents( $attachment_path, $attachment_bytes, LOCK_EX ), 'Synthetic attachment bytes could not be written.' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Restrict the synthetic attachment source to the current fixture user.
		chmod( $attachment_path, 0600 );
		$attachment_id = wp_insert_post(
			array(
				'post_author'    => $users['owner'],
				'post_date'      => '2026-10-01 12:00:00',
				'post_date_gmt'  => '2026-10-01 12:00:00',
				'post_title'     => 'Synthetic visibility attachment',
				'post_status'    => 'inherit',
				'post_type'      => 'attachment',
				'post_mime_type' => 'application/pdf',
				'guid'           => 'https://file-command-rehearsal.invalid/uploads/2026/10/synthetic.pdf',
			),
			true
		);
		filecmd_assert( ! is_wp_error( $attachment_id ) && (int) $attachment_id > 0, 'Synthetic attachment row could not be created.' );
		$attachment_id         = (int) $attachment_id;
		$created_attachments[] = $attachment_id;

		$attachment_saved = update_attached_file( $attachment_id, $attachment_path );
		filecmd_assert( true === $attachment_saved || ( is_int( $attachment_saved ) && $attachment_saved > 0 ), 'Synthetic attachment path could not be recorded.' );
		$stored_attachment = get_attached_file( $attachment_id );
		filecmd_assert( is_string( $stored_attachment ) && wp_normalize_path( $stored_attachment ) === wp_normalize_path( $attachment_path ), 'Synthetic attachment source did not resolve through WordPress.' );
		$attachment_row_before  = get_post( $attachment_id, ARRAY_A );
		$attachment_meta_before = get_post_meta( $attachment_id );
		$source                 = array(
			'reference' => (string) $attachment_id,
			'path'      => $attachment_path,
			'bytes'     => $attachment_bytes,
		);
		$version_id             = $make_version(
			$item_id,
			basename( $attachment_path ),
			$source,
			array(
				'source_type'      => 'media_library_id',
				'source_value'     => (string) $attachment_id,
				'language_code'    => null,
				'readiness_status' => 'draft',
			)
		);
		$before                 = filecmd_visibility_snapshot( $item_id );
		$proxy                  = $make_proxy( 'partial_attachment_update', $item_id, $version_id );
		$attempt                = $call( $item_id, $proxy );
		filecmd_assert( null === $attempt['thrown'], 'Partial attachment update threw instead of returning a bounded failure.' );
		filecmd_visibility_assert_failed_report( $attempt['result'], $expected_cleanup );
		filecmd_assert( $before === $attempt['after'], 'Partial attachment update did not restore exact item/version preimages.' );
		filecmd_assert( 1 === $proxy->visibility_version_update_attempts && 1 === $proxy->visibility_native_version_updates, 'Partial attachment fault did not execute exactly one native update.' );
		filecmd_assert( 1 === $proxy->visibility_controls['start'] && 0 === $proxy->visibility_controls['commit'] && 1 === $proxy->visibility_controls['rollback'] && filecmd_visibility_controls_are_zero( $proxy ) && true === $attempt['proxy_idle'] && true === $attempt['lock_released'], 'Partial attachment failure did not roll back cleanly and release its item lock.' );
		filecmd_assert( 1 === count( $proxy->visibility_attempted_version_references ), 'Partial attachment write did not capture the actual protected copy reference.' );
		$attachment_copy = $proxy->visibility_attempted_version_references[ $version_id ];
		filecmd_assert( filecmd_visibility_copy_matches( $attachment_copy, $attachment_bytes, $public_library, $private_root ), 'Uncertain attachment copy was not retained after rollback.' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Read the exact synthetic local attachment to prove retention.
		filecmd_assert( is_file( $attachment_path ) && file_get_contents( $attachment_path ) === $attachment_bytes && get_post( $attachment_id, ARRAY_A ) === $attachment_row_before && get_post_meta( $attachment_id ) === $attachment_meta_before && 0 === (int) $GLOBALS['filecmd_visibility_deleted_attachment_count'], 'Attachment source, metadata, or row was deleted or changed.' );
		filecmd_assert( $attempt['queue_before'] === $attempt['queue_after'] && 0 === $attempt['schedule_calls'] && $attempt['effects_before'] === $attempt['effects_after'], 'Partial attachment failure changed the cover queue or selected effects.' );
		$facts['partial_attachment_binding_rolled_back'] = true;
		$native_rows['partial_attachment']               = $proxy->visibility_native_version_updates;
		$proxy->close();

		// Case 6: an unrelated item-column change invalidates the cover postimage.
		$item_id = $make_item( 'cover-postimage' );
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decode a fixed one-pixel PNG fixture to test a real local cover copy.
		$png_bytes = base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/p9sAAAAASUVORK5CYII=' );
		filecmd_assert( is_string( $png_bytes ) && '' !== $png_bytes, 'Synthetic PNG fixture could not be decoded.' );
		$cover      = $make_source( $item_id, 'cover.png', $png_bytes );
		$extra_data = '{"fixture":"cover-postimage","opaque":{"retain":"exact"}}';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Seed only this synthetic item in the disposable database.
		filecmd_assert(
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Seed only this synthetic item in the disposable database.
			1 === $wpdb->update(
				$items_table,
				array(
					'thumbnail_path' => $cover['reference'],
					'extra_data'     => $extra_data,
				),
				array( 'id' => $item_id )
			) && '' === $wpdb->last_error,
			'Synthetic cover source row could not be seeded.'
		);
		$before          = filecmd_visibility_snapshot( $item_id );
		$versions_before = $before['versions'];
		$proxy           = $make_proxy( 'cover_unrelated_extra_data', $item_id );
		$attempt         = $call( $item_id, $proxy );
		filecmd_assert( null === $attempt['thrown'], 'Cover postimage fault threw instead of returning a bounded failure.' );
		filecmd_visibility_assert_failed_report( $attempt['result'], $expected_cleanup );
		filecmd_assert( $before === $attempt['after'] && $versions_before === $attempt['after']['versions'], 'Cover postimage mismatch did not restore the exact full item/version preimages.' );
		filecmd_assert( 1 === $proxy->visibility_item_update_attempts && 1 === $proxy->visibility_native_item_updates, 'Cover postimage fault did not execute one native item update.' );
		filecmd_assert( 1 === $proxy->visibility_controls['start'] && 0 === $proxy->visibility_controls['commit'] && 1 === $proxy->visibility_controls['rollback'] && filecmd_visibility_controls_are_zero( $proxy ) && true === $attempt['proxy_idle'] && true === $attempt['lock_released'], 'Cover postimage failure did not roll back cleanly and release its item lock.' );
		filecmd_assert( filecmd_visibility_copy_matches( $proxy->visibility_attempted_cover_reference, $png_bytes, $public_library, $private_root ), 'Uncertain cover copy was not retained after rollback.' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Read the exact synthetic local cover to prove byte retention.
		filecmd_assert( is_file( $cover['path'] ) && file_get_contents( $cover['path'] ) === $png_bytes, 'Cover rollback removed or altered the original.' );
		filecmd_assert( $attempt['queue_before'] === $attempt['queue_after'] && 0 === $attempt['schedule_calls'], 'Failed cover binding queued later cover work.' );
		filecmd_assert( $attempt['effects_before'] === $attempt['effects_after'] && 0 === (int) $GLOBALS['filecmd_visibility_deleted_attachment_count'], 'Failed cover binding triggered a selected external effect or attachment deletion.' );
		$facts['cover_unrelated_item_drift_rolled_back'] = true;
		$native_rows['cover_postimage']                  = $proxy->visibility_native_item_updates;
		$proxy->close();

		// Cases 7 and 8: caller-owned work survives active and unknown transaction probes.
		foreach ( array(
			'caller_transaction_active'        => '',
			'caller_transaction_unknown_probe' => 'unknown_savepoint',
		) as $fact_name => $fault ) {
			$item_id        = $make_item( $fact_name );
			$source         = $make_source( $item_id, $fact_name . '.pdf', filecmd_pdf_bytes( $fact_name ) );
			$version_id     = $make_version(
				$item_id,
				$fact_name . '.pdf',
				$source,
				array(
					'language_code'    => null,
					'readiness_status' => 'quarantined',
				)
			);
			$before         = filecmd_visibility_snapshot( $item_id );
			$queue_before   = filecmd_visibility_queue_snapshot();
			$tree_before    = filecmd_visibility_tree_snapshot( $root );
			$effects_before = filecmd_visibility_effect_snapshot( $http_calls );
			$proxy          = $make_proxy( $fault, $item_id, $version_id );
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Swap only this fixture caller transaction to its observed wpdb connection.
			$wpdb    = $proxy;
			$started = $proxy->query( 'START TRANSACTION' );
			filecmd_assert( is_int( $started ) && 0 === $started && '' === (string) $proxy->last_error, 'Fixture caller transaction could not start with native zero acknowledgement.' );
			$sentinel_id = $make_item( $fact_name . '-sentinel' );
			$sentinel    = filecmd_row( $items_table, $sentinel_id );
			filecmd_assert( 'private' === $sentinel['visibility'], 'Caller sentinel was not inserted in its active transaction.' );
			$proxy->visibility_begin_observation();
			$result = null;
			$thrown = null;
			try {
				$result = Free_Library_Media_Storage_Migration::reconcile_item( $item_id, false, true, false );
			} catch ( Throwable $error ) {
				$thrown = $error;
			} finally {
				$proxy->visibility_end_observation();
			}
			if ( 'unknown_savepoint' === $fault ) {
				$proxy->visibility_fault = '';
			}
			filecmd_visibility_assert_private_result(
				array(
					'result' => $result,
					'thrown' => $thrown,
				),
				$diagnostics
			);
			filecmd_assert( null === $thrown, 'Caller-owned transaction refusal threw unexpectedly.' );
			filecmd_visibility_assert_failed_report( $result, $expected_cleanup );
			$still_active    = true === Free_Library_Transaction_State::is_active( $proxy );
			$sentinel_inside = filecmd_row( $items_table, $sentinel_id );
			filecmd_assert( $still_active && $sentinel === $sentinel_inside, 'Reconciliation ended or changed the caller transaction sentinel.' );
			filecmd_assert( 0 === $proxy->visibility_controls['start'] && 0 === $proxy->visibility_controls['commit'] && 0 === $proxy->visibility_controls['rollback'] && 0 === $proxy->visibility_dml && 0 === $proxy->visibility_version_update_attempts && 0 === $proxy->visibility_item_update_attempts, 'Reconciliation attempted transaction end or DML on caller-owned work.' );
			if ( 'unknown_savepoint' === $fault ) {
				filecmd_assert( 1 === $proxy->visibility_probe_failures && 1 === $proxy->visibility_controls['savepoint'] && 0 === $proxy->visibility_controls['release_savepoint'], 'Unknown transaction case did not exercise the fixed failed SAVEPOINT probe.' );
			} else {
				filecmd_assert( 1 === $proxy->visibility_controls['savepoint'] && 1 === $proxy->visibility_controls['release_savepoint'] && filecmd_visibility_controls_are_zero( $proxy, true ), 'Active caller case did not use the bounded SAVEPOINT state probe cleanly.' );
			}
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the original connection before independent committed reads.
			$wpdb          = $original_db;
			$after         = filecmd_visibility_snapshot( $item_id );
			$queue_after   = filecmd_visibility_queue_snapshot();
			$tree_after    = filecmd_visibility_tree_snapshot( $root );
			$effects_after = filecmd_visibility_effect_snapshot( $http_calls );
			filecmd_assert( $before === $after && $queue_before === $queue_after && $tree_before === $tree_after && $effects_before === $effects_after, 'Caller-owned transaction refusal changed rows, files, queue state, or selected effects.' );
			$rolled_back = $proxy->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
			filecmd_assert( is_int( $rolled_back ) && 0 === $rolled_back && false === Free_Library_Transaction_State::is_active( $proxy ), 'Fixture did not roll back its own caller transaction after assertions.' );
			$sentinel_count = $original_db->get_var( $original_db->prepare( 'SELECT COUNT(*) FROM %i WHERE id = %d', $items_table, $sentinel_id ) );
			filecmd_assert( 0 === (int) $sentinel_count && '' === $original_db->last_error, 'Fixture caller rollback did not remove its uncommitted sentinel.' );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Read only the exact synthetic local source to prove no caller-path effect.
			filecmd_assert( is_file( $source['path'] ) && file_get_contents( $source['path'] ) === $source['bytes'], 'Caller refusal changed or removed the original source.' );
			$facts[ $fact_name . '_preserved' ] = true;
			$native_rows[ $fact_name ]          = 0;
			$proxy->close();
		}

		filecmd_assert( array() === $deleted_attachments && 0 === (int) $GLOBALS['filecmd_visibility_deleted_attachment_count'], 'Visibility rehearsal deleted a synthetic WordPress attachment.' );
		return array(
			'facts'       => $facts,
			'native_rows' => $native_rows,
		);
	} finally {
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Always restore the fixture's original WordPress connection.
		$wpdb = $original_db;
		wp_set_current_user( $original_user );
		remove_filter( 'pre_http_request', $effects_filter, PHP_INT_MAX );
		remove_filter( 'upload_dir', $upload_filter, PHP_INT_MAX );
		remove_filter( 'free_library_private_media_root', $private_root_filter, PHP_INT_MAX );
		remove_filter( 'pre_schedule_event', $schedule_filter, PHP_INT_MAX );
		remove_action( 'delete_attachment', $delete_attachment_action, PHP_INT_MAX );
		remove_action( 'delete_attachment', $known_attachment_filter, PHP_INT_MAX - 1 );
		foreach ( array_unique( $created_versions ) as $version_id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Remove only this fixture's synthetic row after measured assertions.
			$wpdb->delete( $versions_table, array( 'id' => (int) $version_id ), array( '%d' ) );
		}
		foreach ( array_unique( $created_items ) as $item_id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Remove only this fixture's synthetic row after measured assertions.
			$wpdb->delete( $items_table, array( 'id' => (int) $item_id ), array( '%d' ) );
		}
		foreach ( array_unique( $created_attachments ) as $attachment_id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Remove only this fixture's synthetic attachment metadata after measured assertions.
			$wpdb->delete( $wpdb->postmeta, array( 'post_id' => (int) $attachment_id ), array( '%d' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Remove only this fixture's synthetic attachment after measured assertions.
			$wpdb->delete( $wpdb->posts, array( 'ID' => (int) $attachment_id ), array( '%d' ) );
		}
		foreach ( $proxies as $proxy ) {
			if ( method_exists( $proxy, 'close' ) ) {
				$proxy->close();
			}
		}
		if ( file_exists( $root ) ) {
			filecmd_visibility_remove_tree( $root, $root );
		}
		unset( $GLOBALS['filecmd_visibility_deleted_attachment_count'] );
	}
}

/** Read exact full item and attached-version row preimages.
 *
 * @param int $item_id Synthetic item ID.
 * @return array{item:array<string,mixed>,versions:array<int,array<string,mixed>>} Full native rows.
 */
function filecmd_visibility_snapshot( int $item_id ): array {
	global $wpdb;
	$items_table    = filecmd_table( 'items' );
	$versions_table = filecmd_table( 'item_versions' );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Capture the complete native postimage for this one fixture item.
	$versions = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE item_id = %d ORDER BY id ASC', $versions_table, $item_id ), ARRAY_A );
	filecmd_assert( is_array( $versions ) && '' === (string) $wpdb->last_error, 'Visibility version census failed.' );
	return array(
		'item'     => filecmd_row( $items_table, $item_id ),
		'versions' => array_values( $versions ),
	);
}

/** Capture the cover queue option bytes and the selected scheduled event. */
function filecmd_visibility_queue_snapshot(): array {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Read the exact cover-queue option postimage for this fixture.
	$row = $wpdb->get_row(
		$wpdb->prepare( 'SELECT option_value, autoload FROM %i WHERE option_name = %s LIMIT 1', $wpdb->options, 'free_library_cover_derivative_queue' ),
		ARRAY_A
	);
	filecmd_assert( null === $row || is_array( $row ), 'Cover queue option row was malformed.' );
	filecmd_assert( '' === (string) $wpdb->last_error, 'Cover queue option read failed.' );
	return array(
		'option'    => $row,
		'scheduled' => wp_next_scheduled( 'free_library_process_cover_derivatives' ),
	);
}

/** Read only selected effect counters after fixture setup.
 *
 * @param int $http_calls Number of intercepted HTTP calls.
 * @return array<string,int> Selected effect counts.
 */
function filecmd_visibility_effect_snapshot( int $http_calls ): array {
	$drive = $GLOBALS['filecmd_drive'] ?? null;
	return array(
		'wp_http'         => $http_calls,
		'wp_mail'         => (int) ( $GLOBALS['filecmd_mail_calls'] ?? 0 ),
		'drive_downloads' => $drive instanceof Filecmd_Synthetic_Drive_API ? (int) $drive->downloads : -1,
		'drive_details'   => $drive instanceof Filecmd_Synthetic_Drive_API ? (int) $drive->details_calls : -1,
	);
}

/** Ensure a successful result reports the exact additive source-cleanup deferral.
 *
 * @param mixed                $result Reconciliation result.
 * @param int                  $migrated Expected migrations.
 * @param array<string,string> $cleanup Expected cleanup deferral.
 */
function filecmd_visibility_assert_success_report( $result, int $migrated, array $cleanup ): void {
	filecmd_assert( is_array( $result ) && 0 === (int) ( $result['failed'] ?? -1 ), 'Visibility reconciliation did not return a successful bounded report.' );
	filecmd_assert( (int) ( $result['migrated'] ?? -1 ) === $migrated, 'Visibility reconciliation migration count was not exact.' );
	filecmd_assert( ( $result['source_cleanup'] ?? null ) === $cleanup, 'Visibility reconciliation omitted the source cleanup deferral.' );
}

/** Ensure a fault returns either the bounded failed report or a finite WP_Error.
 *
 * @param mixed                $result Reconciliation result.
 * @param array<string,string> $cleanup Expected cleanup deferral.
 */
function filecmd_visibility_assert_failed_report( $result, array $cleanup ): void {
	$failed = is_wp_error( $result ) || ( is_array( $result ) && 0 < (int) ( $result['failed'] ?? 0 ) );
	filecmd_assert( $failed, 'Visibility reconciliation did not report the selected write refusal.' );
	$data = is_wp_error( $result ) ? $result->get_error_data() : $result;
	filecmd_assert( is_array( $data ) && ( $data['source_cleanup'] ?? null ) === $cleanup, 'Failed visibility reconciliation omitted the source cleanup deferral.' );
}

/** Recursively reject selected DB diagnostics and credential values in results.
 *
 * @param mixed             $value Reconciliation result or thrown error.
 * @param array<int,string> $diagnostics Fixed private diagnostic markers.
 */
function filecmd_visibility_assert_private_result( $value, array $diagnostics ): void {
	$strings = array();
	filecmd_visibility_collect_strings( $value, $strings );
	$credentials = array();
	foreach ( array( 'DB_USER', 'DB_PASSWORD', 'DB_NAME', 'DB_HOST' ) as $constant ) {
		if ( defined( $constant ) ) {
			$credential = constant( $constant );
			if ( is_string( $credential ) && '' !== $credential ) {
				$credentials[] = $credential;
			}
		}
	}
	foreach ( array( 'MYSQL_USER', 'MYSQL_PASSWORD', 'MYSQL_DATABASE', 'MYSQL_HOST' ) as $environment_key ) {
		$credential = getenv( $environment_key );
		if ( is_string( $credential ) && '' !== $credential ) {
			$credentials[] = $credential;
		}
	}
	foreach ( $strings as $string ) {
		foreach ( $diagnostics as $diagnostic ) {
			filecmd_assert( false === strpos( $string, $diagnostic ), 'Visibility result exposed an injected database diagnostic.' );
		}
		foreach ( array_unique( $credentials ) as $credential ) {
			$pattern = strlen( $credential ) < 4
				? '/(?<![A-Za-z0-9_])' . preg_quote( $credential, '/' ) . '(?![A-Za-z0-9_])/'
				: null;
			$exposed = null === $pattern ? false !== strpos( $string, $credential ) : 1 === preg_match( $pattern, $string );
			filecmd_assert( ! $exposed, 'Visibility result exposed a database credential.' );
		}
	}
}

/** Collect all scalar strings, including every WP_Error message and data value.
 *
 * @param mixed             $value Result to inspect.
 * @param array<int,string> $strings Collected strings by reference.
 */
function filecmd_visibility_collect_strings( $value, array &$strings ): void {
	if ( $value instanceof Throwable ) {
		$strings[] = $value->getMessage();
		return;
	}
	if ( is_wp_error( $value ) ) {
		foreach ( $value->get_error_codes() as $code ) {
			foreach ( $value->get_error_messages( $code ) as $message ) {
				$strings[] = (string) $message;
			}
			$data = $value->get_error_data( $code );
			filecmd_visibility_collect_strings( $data, $strings );
		}
		return;
	}
	if ( is_string( $value ) ) {
		$strings[] = $value;
		return;
	}
	if ( is_array( $value ) ) {
		foreach ( $value as $child ) {
			filecmd_visibility_collect_strings( $child, $strings );
		}
		return;
	}
	if ( is_object( $value ) ) {
		foreach ( get_object_vars( $value ) as $child ) {
			filecmd_visibility_collect_strings( $child, $strings );
		}
	}
}

/** Assert that a protected reference resolves to the exact real copied bytes.
 *
 * @param string $reference Protected storage reference.
 * @param string $bytes Expected synthetic bytes.
 * @param string $public_root Public Library storage root.
 * @param string $private_root Protected storage root.
 * @return bool Whether the exact copied file is present.
 */
function filecmd_visibility_copy_matches( string $reference, string $bytes, string $public_root, string $private_root ): bool {
	$normalized_public  = trailingslashit( wp_normalize_path( $public_root ) );
	$normalized_private = trailingslashit( wp_normalize_path( $private_root ) );
	if ( 0 === strpos( $normalized_private, $normalized_public ) ) {
		return false;
	}
	$prefix = 'protected-local://';
	if ( 0 !== strpos( $reference, $prefix ) ) {
		return false;
	}
	$relative = substr( $reference, strlen( $prefix ) );
	if ( '' === $relative || false !== strpos( $relative, '..' ) || 0 === strpos( $relative, '/' ) || false !== strpos( $relative, '\\' ) ) {
		return false;
	}
	$path = $private_root . '/' . $relative;
	if ( ! is_file( $path ) ) {
		return false;
	}
	$real_root = realpath( $private_root );
	$real_path = realpath( $path );
	return is_string( $real_root ) && is_string( $real_path ) && 0 === strpos( wp_normalize_path( $real_path ), trailingslashit( wp_normalize_path( $real_root ) ) )
		&& hash_equals( hash( 'sha256', $bytes ), (string) hash_file( 'sha256', $real_path ) );
}

/** Prove the shared item advisory lock is now available to another connection.
 *
 * @param wpdb $observer Independent database connection.
 * @param int  $item_id Synthetic item ID.
 * @return bool Whether another connection acquired and released the lock.
 */
function filecmd_visibility_item_lock_is_released( wpdb $observer, int $item_id ): bool {
	$lock_name = 'free_library_item_storage_' . $item_id;
	$value     = $observer->get_var( $observer->prepare( 'SELECT GET_LOCK(%s, 0)', $lock_name ) );
	if ( '' !== (string) $observer->last_error || '1' !== (string) $value ) {
		return false;
	}
	$released = $observer->get_var( $observer->prepare( 'SELECT RELEASE_LOCK(%s)', $lock_name ) );
	return '' === (string) $observer->last_error && '1' === (string) $released;
}

/** Verify native begin/end results, with successful active-caller probes opt-in.
 *
 * @param Filecmd_Visibility_Storage_WPDB $wpdb Scoped connection proxy.
 * @param bool                            $include_probe_controls Include active-caller SAVEPOINT results; idle RELEASE intentionally fails.
 * @return bool Whether the selected controls returned clean integer zero.
 */
function filecmd_visibility_controls_are_zero( Filecmd_Visibility_Storage_WPDB $wpdb, bool $include_probe_controls = false ): bool {
	$controls = $include_probe_controls ? array_keys( $wpdb->visibility_controls ) : array( 'start', 'commit', 'rollback' );
	foreach ( $controls as $control ) {
		foreach ( $wpdb->visibility_control_results[ $control ] ?? array() as $result ) {
			if ( true !== $result['integer'] || true !== $result['zero'] || true !== $result['clean'] ) {
				return false;
			}
		}
	}
	return true;
}

/** Snapshot file names, directory names and byte hashes under the owned root.
 *
 * @param string $root Unique fixture root.
 * @return array<int,string> Sorted relative paths and file hashes.
 */
function filecmd_visibility_tree_snapshot( string $root ): array {
	if ( ! is_dir( $root ) ) {
		return array();
	}
	$entries = array();
	$walk    = static function ( string $directory, string $relative ) use ( &$walk, &$entries ): void {
		$names = scandir( $directory );
		filecmd_assert( is_array( $names ), 'Owned storage tree could not be read.' );
		$names = array_values( array_diff( $names, array( '.', '..' ) ) );
		sort( $names, SORT_STRING );
		foreach ( $names as $name ) {
			$path           = $directory . '/' . $name;
			$child_relative = '' === $relative ? $name : $relative . '/' . $name;
			if ( is_link( $path ) ) {
				$entries[] = 'L:' . $child_relative;
			} elseif ( is_dir( $path ) ) {
				$entries[] = 'D:' . $child_relative;
				$walk( $path, $child_relative );
			} elseif ( is_file( $path ) ) {
				$entries[] = 'F:' . $child_relative . ':' . (string) hash_file( 'sha256', $path );
			} else {
				$entries[] = 'O:' . $child_relative;
			}
		}
	};
	$walk( $root, '' );
	sort( $entries, SORT_STRING );
	return $entries;
}

/** Remove only the exact synthetic tree created by this fixture.
 *
 * @param string $path Path being removed.
 * @param string $root Exact unique fixture root.
 */
function filecmd_visibility_remove_tree( string $path, string $root ): void {
	$normalized_root = rtrim( wp_normalize_path( $root ), '/' );
	$normalized_path = wp_normalize_path( $path );
	filecmd_assert( $normalized_path === $normalized_root || 0 === strpos( $normalized_path, $normalized_root . '/' ), 'Fixture cleanup refused a path outside its unique root.' );
	if ( is_link( $path ) || is_file( $path ) ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Delete only a file under this fixture's unique /tmp root.
		unlink( $path );
		return;
	}
	if ( ! is_dir( $path ) ) {
		return;
	}
	$names = scandir( $path );
	filecmd_assert( is_array( $names ), 'Fixture cleanup could not inspect its owned directory.' );
	foreach ( array_diff( $names, array( '.', '..' ) ) as $name ) {
		filecmd_visibility_remove_tree( $path . '/' . $name, $root );
	}
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Remove only an empty directory under this fixture's unique /tmp root.
	rmdir( $path );
}

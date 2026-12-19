<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Standalone callback doubles require production class names.
/**
 * Independent backend cover follow-ups; no rendering or provider fixture.
 *
 * @package FreeLibrary\Tests
 */

declare(strict_types=1);

// phpcs:disable WordPress.Files.FileName.InvalidClassFileName,Universal.Files.SeparateFunctionsFromOO.Mixed,Generic.Files.OneObjectStructurePerFile.MultipleFound,WordPress.NamingConventions.PrefixAllGlobals -- Standalone finite doubles follow production callback signatures.
// phpcs:disable Generic.CodeAnalysis.UnusedFunctionParameter -- Exact production signatures include unused double arguments.
define( 'ABSPATH', __DIR__ . '/' );

/**

 * Fixed passive error double.
 */
class WP_Error {
	/**
	 * Synthetic fixture field.
	 *
	 * @var string Fixed error code.
	 */
	private $code;
	/**
	 * Synthetic fixture field.
	 *
	 * @var string Fixed error message.
	 */
	private $message;
	/**
	 * Exercise the bounded production callback.
	 *
	 * @param string $code Fixed code.
	 * @param mixed  ...$unused Ignored production constructor fields.
	 */
	public function __construct( $code, ...$unused ) {
		$this->code    = $code;
		$this->message = isset( $unused[0] ) && is_string( $unused[0] ) ? $unused[0] : '';
	}
	/**
	 * Read the passive synthetic result.
	 *
	 * @return string Fixed code.
	 */
	public function get_error_code() {
		return $this->code;
	}
	/**
	 * Read the passive synthetic result.
	 *
	 * @return string Fixed message.
	 */
	public function get_error_message() {
		return $this->message;
	}
}
/**
 * Exercise the bounded production callback.
 *
 * @param mixed $value Passive value.
 * @return bool
 */
function is_wp_error( $value ) {
	return $value instanceof WP_Error;
}
/**
 * Exercise the bounded production callback.
 *
 * @param mixed $value Synthetic data.
 * @param int   $flags JSON flags.
 * @return string|false
 */
function wp_json_encode( $value, $flags = 0 ) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Implementation of the standalone WordPress double.
	return json_encode( $value, $flags );
}
/**
 * Exercise the bounded production callback.
 *
 * @param string $value Synthetic key.
 * @return string
 */
function sanitize_key( $value ) {
	return preg_replace( '/[^a-z0-9_-]/', '', strtolower( $value ) );
}
/**
 * Exercise the bounded production callback.
 *
 * @param string $value Synthetic text.
 * @return string
 */
function sanitize_text_field( $value ) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Standalone sanitizer double with fixed fixture inputs.
	return trim( strip_tags( $value ) );
}
/**
 * Exercise the bounded production callback.
 *
 * @param string $unused Requested format.
 * @return string
 */
function current_time( $unused ) {
	return '2026-10-06 12:00:00';
}
/**
 * Exercise the bounded production callback.
 *
 * @param string $key Synthetic option.
 * @param mixed  $fallback Fallback.
 * @return mixed
 */
function get_option( $key, $fallback = false ) {
	return $GLOBALS['cover_options'][ $key ] ?? $fallback;
}
/**
 * Exercise the bounded production callback.
 *
 * @param string $key Synthetic option.
 * @param mixed  $value Proposed value.
 * @param bool   $unused Autoload.
 * @return bool
 * @throws RuntimeException Fixed synthetic fault or assertion failure.
 */
function update_option( $key, $value, $unused = false ) {
	$previous = isset( $GLOBALS['cover_options'][ $key ] ) && is_array( $GLOBALS['cover_options'][ $key ] )
		? $GLOBALS['cover_options'][ $key ]
		: array();
	$added    = is_array( $value ) ? array_keys( array_diff_key( $value, $previous ) ) : array();
	++$GLOBALS['cover_update_option_count'];
	$GLOBALS['cover_update_option_calls'][] = array(
		'key'   => $key,
		'value' => $value,
	);
	$GLOBALS['cover_queue_attempts'][]      = (int) ( $added[0] ?? 0 );
	if ( 10 === (int) ( $added[0] ?? 0 ) && 'queue_throw' === $GLOBALS['cover_mode'] ) {
		throw new RuntimeException( 'sensitive-provider-sentinel' );
	}
	if ( 'false_stale' === $GLOBALS['cover_mode'] ) {
		return false;
	}
	$GLOBALS['cover_options'][ $key ] = $value;
	if ( 'false_exact' === $GLOBALS['cover_mode'] ) {
		return false;
	}
	return true;
}
/**
 * Exercise the bounded production callback.
 *
 * @param string $unused Fixed hook.
 * @return int|false Existing event or absent hook.
 */
function wp_next_scheduled( $unused ) {
	return $GLOBALS['cover_next_scheduled'];
}
/**
 * Exercise best-effort scheduling with a fixed synthetic result.
 *
 * @param int    $timestamp Scheduled Unix timestamp.
 * @param string $hook      Fixed hook.
 * @param array  $args      Synthetic arguments.
 * @param bool   $wp_error  Error preference.
 * @return bool Fixed synthetic result.
 */
function wp_schedule_single_event( $timestamp, $hook, $args = array(), $wp_error = false ) {
	$GLOBALS['cover_schedule_attempts'][] = array(
		'time' => (int) $timestamp,
		'hook' => $hook,
		'args' => $args,
	);
	return $GLOBALS['cover_schedule_result'];
}
/**
 * Canonical table-name double only.
 */
class Free_Library_Database {
	/**
	 * Read the passive synthetic result.
	 *
	 * @return self
	 */
	public static function instance() {
		return new self();
	}
	/**
	 * Exercise the bounded production callback.
	 *
	 * @param string $name Canonical suffix.
	 * @return string
	 */
	public function get_table_name( $name ) {
		return 'fixture_' . $name;
	}
}
/**
 * Synthetic managed files; deletes actual fixture-owned bytes.
 */
class Free_Library_Local_Storage {
	/**
	 * Admit the synthetic adapter, with one fixed construction fault.
	 *
	 * @throws RuntimeException Fixed synthetic fault or assertion failure.
	 */
	public function __construct() {
		if ( 'construct_throw' === $GLOBALS['cover_mode'] ) {
			throw new RuntimeException( 'sensitive-provider-sentinel' );
		}
	}
	/**
	 * Exercise the bounded production callback.
	 *
	 * @param string $reference Fixed synthetic file.
	 * @return true|WP_Error
	 * @throws RuntimeException Fixed synthetic fault or assertion failure.
	 */
	public function delete_file( $reference ) {
		$GLOBALS['cover_delete_attempts'][] = $reference;
		$first                              = $GLOBALS['cover_refs'][0];
		if ( $first === $reference && 'delete_throw' === $GLOBALS['cover_mode'] ) {
			throw new RuntimeException( 'sensitive-provider-sentinel' );
		}
		if ( $first === $reference && 'delete_error' === $GLOBALS['cover_mode'] ) {
			return new WP_Error( 'fixture_failure', 'sensitive-provider-sentinel' );
		}
		cover_followup_assert( isset( $GLOBALS['cover_files'][ $reference ] ), 'Deletion escaped synthetic file mapping.' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Only mapped newly created synthetic bytes.
		cover_followup_assert( unlink( $GLOBALS['cover_files'][ $reference ] ), 'Fixture file deletion failed.' );
		return true;
	}
}
/**
 * Fixed busy storage lock; the fixture never enters rendering or storage.
 */
class Free_Library_Media_Storage_Migration {
	/**
	 * Exercise the bounded production callback.
	 *
	 * @param int $parent_id Synthetic parent identifier.
	 * @return WP_Error Fixed contention result.
	 */
	public static function acquire_item_storage_lock( $parent_id ) {
		$GLOBALS['cover_item_lock_attempts'][] = (int) $parent_id;
		return new WP_Error( 'free_library_item_storage_busy', 'busy' );
	}
	/**
	 * Record an unexpected release attempt after failed acquisition.
	 *
	 * @param int $parent_id Synthetic parent identifier.
	 * @return void
	 */
	public static function release_item_storage_lock( $parent_id ) {
		$GLOBALS['cover_item_lock_releases'][] = (int) $parent_id;
	}
}
/**
 * Bounded synthetic rows and lock observations.
 */
class Cover_Followup_DB {
	/**
	 * Synthetic fixture field.
	 *
	 * @var string Fresh synthetic diagnostic.
	 */
	public $last_error = '';
	/**
	 * Synthetic fixture field.
	 *
	 * @var int Released named locks.
	 */
	public $released = 0;
	/**
	 * Synthetic fixture field.
	 *
	 * @var list<string> Named locks attempted by this connection.
	 */
	public $get_lock_names = array();
	/**
	 * Synthetic fixture field.
	 *
	 * @var list<string> Named locks released by this connection.
	 */
	public $released_lock_names = array();
	/**
	 * Exercise the bounded production callback.
	 *
	 * @param string $sql Fixed query.
	 * @param mixed  ...$values Synthetic fields.
	 * @return string
	 */
	public function prepare( $sql, ...$values ) {
		foreach ( $values as $value ) {
			$sql = preg_replace( '/%[ds]/', is_int( $value ) ? (string) $value : "'" . $value . "'", $sql, 1 );
		}
		return $sql;
	}
	/**
	 * Exercise the bounded production callback.
	 *
	 * @param string $unused Fixed item lookup.
	 * @return object
	 */
	public function get_row( $unused ) {
		return $GLOBALS['cover_current'];
	}
	/**
	 * Exercise the bounded production callback.
	 *
	 * @param string $unused Fixed periodical lookup.
	 * @return array
	 */
	public function get_col( $unused ) {
		return array( 10, 20 );
	}
	/**
	 * Exercise the bounded production callback.
	 *
	 * @param string $sql Fixed synthetic query.
	 * @return string
	 * @throws RuntimeException Fixed synthetic fault or assertion failure.
	 */
	public function get_var( $sql ) {
		if ( str_contains( $sql, 'RELEASE_LOCK' ) ) {
			++$this->released;
			$this->released_lock_names[] = $this->lock_name_from_query( $sql );
			return '1';
		}
		if ( str_contains( $sql, 'GET_LOCK' ) ) {
			$this->get_lock_names[] = $this->lock_name_from_query( $sql );
			return $GLOBALS['cover_get_lock_result'];
		}
		if ( str_contains( $sql, 'item_id = 501' ) && 'type_throw' === $GLOBALS['cover_mode'] ) {
			throw new RuntimeException( 'sensitive-provider-sentinel' );
		}
		return '1';
	}
	/**
	 * Extract the fixed name from a prepared named-lock query.
	 *
	 * @param string $sql Fixed query.
	 * @return string Named lock or empty string.
	 */
	private function lock_name_from_query( $sql ) {
		if ( preg_match( "/(?:GET|RELEASE)_LOCK\\('([^']+)'/", $sql, $matches ) ) {
			return $matches[1];
		}
		return '';
	}
}
/**
 * Exercise the bounded production callback.
 *
 * @param bool   $condition Required evidence.
 * @param string $message Fixed assertion.
 * @return void
 * @throws RuntimeException Fixed synthetic fault or assertion failure.
 */
function cover_followup_assert( $condition, $message ) {
	if ( ! $condition ) {
		// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Assertion copy is fixed locally and never accepts user/provider input.
		throw new RuntimeException( $message );
	}
}
/**
 * Reset only synthetic state between fault cases.
 *
 * @param string $mode Closed fault.
 * @return void
 */
function cover_followup_reset( $mode ) {
	$GLOBALS['cover_mode']                = $mode;
	$GLOBALS['cover_options']             = array();
	$GLOBALS['cover_queue_attempts']      = array();
	$GLOBALS['cover_update_option_count'] = 0;
	$GLOBALS['cover_update_option_calls'] = array();
	$GLOBALS['cover_delete_attempts']     = array();
	$GLOBALS['cover_next_scheduled']      = 1;
	$GLOBALS['cover_schedule_attempts']   = array();
	$GLOBALS['cover_schedule_result']     = true;
	$GLOBALS['cover_get_lock_result']     = '1';
	$GLOBALS['cover_item_lock_attempts']  = array();
	$GLOBALS['cover_item_lock_releases']  = array();
	// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Standalone synthetic connection.
	$GLOBALS['wpdb'] = new Cover_Followup_DB();
	foreach ( $GLOBALS['cover_files'] as $path ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Newly created private synthetic bytes only.
		cover_followup_assert( 7 === file_put_contents( $path, 'fixture' ), 'Fixture bytes could not be reset.' );
	}
}

/**
 * Clear only queue-observation state after public producer seeding.
 *
 * @return void
 */
function cover_followup_clear_observations() {
	$GLOBALS['cover_queue_attempts']      = array();
	$GLOBALS['cover_update_option_count'] = 0;
	$GLOBALS['cover_update_option_calls'] = array();
	$GLOBALS['cover_schedule_attempts']   = array();
	$GLOBALS['cover_item_lock_attempts']  = array();
	$GLOBALS['cover_item_lock_releases']  = array();
	$GLOBALS['wpdb']->released            = 0;
	$GLOBALS['wpdb']->get_lock_names      = array();
	$GLOBALS['wpdb']->released_lock_names = array();
	$GLOBALS['wpdb']->last_error          = '';
}

/**
 * Seed queue records through the public producer and return its records.
 *
 * @param array $parent_ids Periodical identifiers.
 * @return array<array-key, mixed> Records returned by the producer.
 */
function cover_followup_seed_queue( array $parent_ids ) {
	foreach ( $parent_ids as $parent_id ) {
		cover_followup_assert( true === Free_Library_Periodical_Cover_Collage::queue_parent( $parent_id, 'fixture_queue' ), 'Public queue producer did not admit a synthetic parent.' );
	}
	return get_option( Free_Library_Periodical_Cover_Collage::QUEUE_OPTION, array() );
}

/**
 * Create malformed entries by mutating an actual public producer record.
 *
 * @param array<string, mixed> $template Producer-created queue record.
 * @return array<array-key, mixed> Malformed entries for bounded worker tests.
 */
function cover_followup_malformed_queue_entries( array $template ) {
	$make_record    = static function ( $parent_id ) use ( $template ) {
		$record              = $template;
		$record['parent_id'] = $parent_id;
		$record['job_id']    = 'fixture-malformed-' . $parent_id;
		return $record;
	};
	$missing_reason = $make_record( 1001 );
	unset( $missing_reason['reason'] );
	$missing_queued_at = $make_record( 1002 );
	unset( $missing_queued_at['queued_at'] );
	$missing_last_error = $make_record( 1003 );
	unset( $missing_last_error['last_error'] );
	$missing_attempts = $make_record( 1004 );
	unset( $missing_attempts['attempts'] );
	$missing_job_id = $make_record( 1005 );
	unset( $missing_job_id['job_id'] );
	$empty_job_id                          = $make_record( 1006 );
	$empty_job_id['job_id']                = '';
	$whitespace_job_id                     = $make_record( 1007 );
	$whitespace_job_id['job_id']           = " \t ";
	$mismatched_parent_id                  = $make_record( 1008 );
	$mismatched_parent_id['parent_id']     = 2008;
	$negative_attempts                     = $make_record( 1009 );
	$negative_attempts['attempts']         = -1;
	$string_attempts                       = $make_record( 1010 );
	$string_attempts['attempts']           = '0';
	$non_boolean_terminal                  = $make_record( 1011 );
	$non_boolean_terminal['terminal']      = 1;
	$negative_queued_at_ts                 = $make_record( 1012 );
	$negative_queued_at_ts['queued_at_ts'] = -1;
	$string_queued_at_ts                   = $make_record( 1013 );
	$string_queued_at_ts['queued_at_ts']   = '1';
	$non_string_reason                     = $make_record( 1014 );
	$non_string_reason['reason']           = 14;
	$non_string_queued_at                  = $make_record( 1015 );
	$non_string_queued_at['queued_at']     = 15;
	$non_string_last_error                 = $make_record( 1016 );
	$non_string_last_error['last_error']   = null;
	$non_integer_parent_id                 = $make_record( 1017 );
	$non_integer_parent_id['parent_id']    = '1017';
	$non_integer_parent_key                = $make_record( 1018 );
	$excess_attempts                       = $make_record( 1019 );
	$excess_attempts['attempts']           = Free_Library_Periodical_Cover_Collage::MAX_ATTEMPTS + 1;

	return array(
		990                      => 'not a queue record',
		991                      => (object) array( 'parent_id' => 991 ),
		992                      => null,
		993                      => false,
		1001                     => $missing_reason,
		1002                     => $missing_queued_at,
		1003                     => $missing_last_error,
		1004                     => $missing_attempts,
		1005                     => $missing_job_id,
		1006                     => $empty_job_id,
		1007                     => $whitespace_job_id,
		1008                     => $mismatched_parent_id,
		1009                     => $negative_attempts,
		1010                     => $string_attempts,
		1011                     => $non_boolean_terminal,
		1012                     => $negative_queued_at_ts,
		1013                     => $string_queued_at_ts,
		1014                     => $non_string_reason,
		1015                     => $non_string_queued_at,
		1016                     => $non_string_last_error,
		1017                     => $non_integer_parent_id,
		1019                     => $excess_attempts,
		'non-integer-parent-key' => $non_integer_parent_key,
	);
}

/**
 * Invoke one private queue helper for its fixed checkpoint fault protocol.
 *
 * @param string $method Private method name.
 * @param array  $arguments Fixed synthetic arguments.
 * @return mixed Private method result.
 */
function cover_followup_invoke_private( $method, array $arguments ) {
	$reflection = new ReflectionMethod( Free_Library_Periodical_Cover_Collage::class, $method );
	return $reflection->invokeArgs( null, $arguments );
}

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound,WordPress.NamingConventions.PrefixAllGlobals -- Standalone finite backend doubles, never loaded in WordPress.
$root = sys_get_temp_dir() . '/fl-cover-followup-' . bin2hex( random_bytes( 6 ) );
// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Newly created disposable fixture directory.
cover_followup_assert( mkdir( $root, 0700 ), 'Private fixture root could not be created.' );
$log = $root . '/errors.log';
// phpcs:ignore WordPress.PHP.IniSet.Risky -- Capture synthetic exception privacy evidence locally.
ini_set( 'error_log', $log );
register_shutdown_function(
	static function () use ( $root ): void {
		foreach ( glob( $root . '/*' ) as $path ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- This newly created fixture root only.
			unlink( $path );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- This newly created fixture root only.
		rmdir( $root );
	}
);
$thumb                    = 'items/501/periodical-collage-' . str_repeat( 'a', 16 ) . '-thumb.jpg';
$og                       = 'items/501/periodical-collage-' . str_repeat( 'a', 16 ) . '-og.jpg';
$GLOBALS['cover_refs']    = array( $thumb, $og );
$GLOBALS['cover_files']   = array(
	$thumb => $root . '/thumb.fixture',
	$og    => $root . '/og.fixture',
);
$previous                 = (object) array(
	'id'                  => 501,
	'parent_id'           => 10,
	'thumbnail_id'        => 0,
	'og_thumbnail_id'     => 0,
	'thumbnail_gdrive_id' => '',
	'thumbnail_path'      => $thumb,
	'og_image_path'       => $og,
	'extra_data'          => wp_json_encode(
		array(
			'periodical_cover_collage_v1' => array(
				'schema_version' => 1,
				'parent_id'      => 501,
				'fingerprint'    => str_repeat( 'a', 64 ),
				'thumbnail_path' => $thumb,
				'og_image_path'  => $og,
				'selected'       => array(
					array(
						'item_id' => 7,
						'sha256'  => str_repeat( 'b', 64 ),
					),
				),
			),
		)
	),
);
$GLOBALS['cover_current'] = (object) array(
	'id'             => 501,
	'parent_id'      => 20,
	'thumbnail_path' => '',
	'og_image_path'  => '',
	'extra_data'     => '',
);
require dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-periodical-cover-collage.php';
foreach ( array( 'delete_throw', 'delete_error' ) as $fault_mode ) {
	cover_followup_reset( $fault_mode );
	$result = Free_Library_Periodical_Cover_Collage::cleanup_deleted_item_references( array( $thumb, $thumb, '', $og ) );
	cover_followup_assert( null === $result && array( $thumb, $og ) === $GLOBALS['cover_delete_attempts'], 'Void cleanup lost deduplication or skipped the later reference.' );
	cover_followup_assert( is_file( $GLOBALS['cover_files'][ $thumb ] ) && ! is_file( $GLOBALS['cover_files'][ $og ] ), 'Uncertain reference was removed or later reference was retained.' );
}
foreach ( array( 'healthy', 'construct_throw', 'queue_throw', 'type_throw' ) as $fault_mode ) {
	cover_followup_reset( $fault_mode );
	cover_followup_assert( true === Free_Library_Periodical_Cover_Collage::after_item_saved( 501, $previous ), 'Optional follow-up escaped the caller.' );
	$expected = 'queue_throw' === $fault_mode ? array( 20, 501 ) : ( 'type_throw' === $fault_mode ? array( 10, 20 ) : array( 10, 20, 501 ) );
	$queue    = get_option( Free_Library_Periodical_Cover_Collage::QUEUE_OPTION, array() );
	cover_followup_assert( array_keys( $queue ) === $expected, 'Independent known parent queue was skipped.' );
	cover_followup_assert( ( 'type_throw' === $fault_mode ? 2 : 3 ) === $GLOBALS['wpdb']->released, 'Named lock was not released after queue fault.' );
	if ( 'construct_throw' === $fault_mode ) {
		cover_followup_assert( is_file( $GLOBALS['cover_files'][ $thumb ] ) && is_file( $GLOBALS['cover_files'][ $og ] ), 'Constructor uncertainty removed a reference.' );
	}
}
cover_followup_reset( 'queue_throw' );
$result = Free_Library_Periodical_Cover_Collage::queue_all_periodicals();
cover_followup_assert(
	array(
		'periodicals' => 2,
		'queued'      => 1,
		'errors'      => array(
			array(
				'parent_id' => 10,
				'code'      => 'periodical_cover_queue_exception',
			),
		),
	) === $result && array( 10, 20 ) === $GLOBALS['cover_queue_attempts'] && 2 === $GLOBALS['wpdb']->released,
	'Explicit backfill stopped before the healthy later parent.'
);
// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Synthetic log privacy evidence only.
cover_followup_assert( is_file( $log ) && ! str_contains( file_get_contents( $log ), 'sensitive-provider-sentinel' ), 'Optional follow-up exposed provider diagnostic.' );

// Invalid-only queues are retained without entering queue or item operations.
cover_followup_reset( 'healthy' );
$seeded          = cover_followup_seed_queue( array( 10 ) );
$invalid_entries = cover_followup_malformed_queue_entries( $seeded[10] );
$GLOBALS['cover_options'][ Free_Library_Periodical_Cover_Collage::QUEUE_OPTION ] = $invalid_entries;
$invalid_before = $invalid_entries;
cover_followup_clear_observations();
$GLOBALS['cover_next_scheduled'] = false;
$invalid_stats                   = Free_Library_Periodical_Cover_Collage::process_queue( 100, 30 );
cover_followup_assert(
	! $invalid_stats['locked']
	&& count( $invalid_entries ) === $invalid_stats['skipped']
	&& count( $invalid_entries ) === $invalid_stats['remaining']
	&& 0 === $invalid_stats['terminal']
	&& get_option( Free_Library_Periodical_Cover_Collage::QUEUE_OPTION, array() ) === $invalid_before
	&& 0 === $GLOBALS['cover_update_option_count']
	&& array() === $GLOBALS['cover_schedule_attempts']
	&& array() === $GLOBALS['cover_item_lock_attempts']
	&& array() === $GLOBALS['cover_item_lock_releases']
	&& 1 === count( $GLOBALS['wpdb']->get_lock_names )
	&& $GLOBALS['wpdb']->get_lock_names === $GLOBALS['wpdb']->released_lock_names
	&& 1 === $GLOBALS['wpdb']->released,
	'Malformed queue entries were not retained and skipped without side effects.'
);

// Mixed queues admit only the public producer records and audit invalid rows.
cover_followup_reset( 'healthy' );
$seeded                   = cover_followup_seed_queue( array( 10, 20 ) );
$pending_job              = $seeded[10];
$terminal_job             = $seeded[20];
$terminal_job['terminal'] = true;
$invalid_entries          = cover_followup_malformed_queue_entries( $pending_job );
$mixed_queue              = array(
	10 => $pending_job,
	20 => $terminal_job,
) + $invalid_entries;
$GLOBALS['cover_options'][ Free_Library_Periodical_Cover_Collage::QUEUE_OPTION ] = $mixed_queue;
$mixed_before             = $mixed_queue;
$GLOBALS['cover_current'] = (object) array(
	'id'                  => 10,
	'parent_id'           => 0,
	'thumbnail_id'        => 9401,
	'og_thumbnail_id'     => 0,
	'thumbnail_gdrive_id' => '',
	'thumbnail_path'      => '',
	'og_image_path'       => '',
	'extra_data'          => '',
);
cover_followup_clear_observations();
$GLOBALS['cover_next_scheduled'] = false;
$mixed_stats                     = Free_Library_Periodical_Cover_Collage::process_queue( 100, 30 );
$mixed_audit                     = Free_Library_Periodical_Cover_Collage::audit_all_periodicals();
cover_followup_assert(
	! $mixed_stats['locked']
	&& 0 === $mixed_stats['processed']
	&& count( $invalid_entries ) + 2 === $mixed_stats['skipped']
	&& count( $mixed_queue ) === $mixed_stats['remaining']
	&& 1 === $mixed_stats['terminal']
	&& get_option( Free_Library_Periodical_Cover_Collage::QUEUE_OPTION, array() ) === $mixed_before
	&& 0 === $GLOBALS['cover_update_option_count']
	&& array( 10 ) === $GLOBALS['cover_item_lock_attempts']
	&& array() === $GLOBALS['cover_item_lock_releases']
	&& 1 === count( $GLOBALS['cover_schedule_attempts'] )
	&& 2 === $GLOBALS['wpdb']->released
	&& is_array( $mixed_audit )
	&& count( $mixed_queue ) === $mixed_audit['queue']['total']
	&& 1 === $mixed_audit['queue']['processable']
	&& 1 === $mixed_audit['queue']['terminal']
	&& count( $invalid_entries ) === $mixed_audit['queue']['invalid'],
	'Mixed queue processing or audit counts admitted malformed work or changed the retained queue.'
);

// Scheduler failure does not undo a durable public producer write.
cover_followup_reset( 'healthy' );
$GLOBALS['cover_next_scheduled']  = false;
$GLOBALS['cover_schedule_result'] = false;
$queue_result                     = Free_Library_Periodical_Cover_Collage::queue_parent( 10, 'scheduler_failure' );
$scheduled_queue                  = get_option( Free_Library_Periodical_Cover_Collage::QUEUE_OPTION, array() );
cover_followup_assert(
	true === $queue_result
	&& isset( $scheduled_queue[10] )
	&& is_array( $scheduled_queue[10] )
	&& 1 === $GLOBALS['cover_update_option_count']
	&& 1 === count( $GLOBALS['cover_schedule_attempts'] )
	&& Free_Library_Periodical_Cover_Collage::CRON_HOOK === $GLOBALS['cover_schedule_attempts'][0]['hook'],
	'A failed best-effort schedule changed the public producer result or discarded its durable record.'
);

// Processor-lock contention preserves the pending record and requests a delayed retry.
cover_followup_reset( 'healthy' );
$seeded         = cover_followup_seed_queue( array( 10 ) );
$pending_before = $seeded;
cover_followup_clear_observations();
$GLOBALS['cover_get_lock_result'] = '0';
$GLOBALS['cover_next_scheduled']  = false;
$process_started                  = time();
$locked_stats                     = Free_Library_Periodical_Cover_Collage::process_queue( 100, 30 );
$process_finished                 = time();
$locked_queue                     = get_option( Free_Library_Periodical_Cover_Collage::QUEUE_OPTION, array() );
$retry_delay                      = $GLOBALS['cover_schedule_attempts'][0]['time'] - $process_started;
cover_followup_assert(
	$locked_stats['locked']
	&& 1 === $locked_stats['remaining']
	&& $locked_queue === $pending_before
	&& 0 === $GLOBALS['cover_update_option_count']
	&& array() === $GLOBALS['cover_item_lock_attempts']
	&& 1 === count( $GLOBALS['wpdb']->get_lock_names )
	&& 0 === $GLOBALS['wpdb']->released
	&& 1 === count( $GLOBALS['cover_schedule_attempts'] )
	&& 60 <= $retry_delay
	&& 60 + ( $process_finished - $process_started ) >= $retry_delay,
	'Processor-lock contention consumed queue state or failed to request its bounded retry.'
);

// Current, replaced, and malformed persisted identities bound checkpoint authority.
cover_followup_reset( 'healthy' );
$seeded       = cover_followup_seed_queue( array( 10 ) );
$producer_job = $seeded[10];
cover_followup_clear_observations();
$current_matches = cover_followup_invoke_private( 'job_is_current', array( $producer_job ) );
cover_followup_assert( true === $current_matches && 0 === $GLOBALS['cover_update_option_count'], 'An identical public producer job did not match its current queue identity.' );

$replacement_queue               = $seeded;
$replacement_queue[10]['job_id'] = 'fixture-replacement-job';
$GLOBALS['cover_options'][ Free_Library_Periodical_Cover_Collage::QUEUE_OPTION ] = $replacement_queue;
$replacement_before = $replacement_queue;
cover_followup_clear_observations();
$replacement_matches = cover_followup_invoke_private( 'job_is_current', array( $producer_job ) );
$replacement_status  = cover_followup_invoke_private( 'checkpoint_job', array( $producer_job, null ) );
cover_followup_assert(
	false === $replacement_matches
	&& 'superseded' === $replacement_status
	&& get_option( Free_Library_Periodical_Cover_Collage::QUEUE_OPTION, array() ) === $replacement_before
	&& 0 === $GLOBALS['cover_update_option_count'],
	'A replaced producer identity was allowed to checkpoint or mutate the queue.'
);

foreach ( array(
	'scalar'         => 'malformed-record',
	'missing_job_id' => 'missing',
	'empty_job_id'   => 'empty',
) as $identity_case => $stored_value ) {
	cover_followup_reset( 'healthy' );
	$seeded          = cover_followup_seed_queue( array( 10 ) );
	$producer_job    = $seeded[10];
	$malformed_queue = $seeded;
	if ( 'scalar' === $identity_case ) {
		$malformed_queue[10] = $stored_value;
	} else {
		$malformed_record = $seeded[10];
		if ( 'missing_job_id' === $identity_case ) {
			unset( $malformed_record['job_id'] );
		} else {
			$malformed_record['job_id'] = '';
		}
		$malformed_queue[10] = $malformed_record;
	}
	$GLOBALS['cover_options'][ Free_Library_Periodical_Cover_Collage::QUEUE_OPTION ] = $malformed_queue;
	$malformed_before = $malformed_queue;
	cover_followup_clear_observations();
	$malformed_matches = cover_followup_invoke_private( 'job_is_current', array( $producer_job ) );
	$malformed_status  = cover_followup_invoke_private( 'checkpoint_job', array( $producer_job, null ) );
	cover_followup_assert(
		false === $malformed_matches
		&& 'superseded' === $malformed_status
		&& get_option( Free_Library_Periodical_Cover_Collage::QUEUE_OPTION, array() ) === $malformed_before
		&& 0 === $GLOBALS['cover_update_option_count'],
		'A malformed stored job identity was accepted or changed during checkpointing.'
	);
}

// Retry exhaustion changes only the exact current record and terminal jobs stay inert.
cover_followup_reset( 'healthy' );
$seeded                      = cover_followup_seed_queue( array( 10, 20 ) );
$maximum_attempts            = ( new ReflectionClass( Free_Library_Periodical_Cover_Collage::class ) )->getConstant( 'MAX_ATTEMPTS' );
$seeded[10]['attempts']      = $maximum_attempts - 1;
$seeded[10]['future_field']  = array( 'retained' => true );
$seeded[20]['terminal']      = true;
$seeded['invalid-preserved'] = null;
$terminal_job                = $seeded[10];
$unrelated_job               = $seeded[20];
$GLOBALS['cover_options'][ Free_Library_Periodical_Cover_Collage::QUEUE_OPTION ] = $seeded;
cover_followup_clear_observations();
$terminal_status = cover_followup_invoke_private( 'checkpoint_job', array( $terminal_job, new WP_Error( 'fixture_generation_failed', 'fixed retry diagnostic' ) ) );
$terminal_queue  = get_option( Free_Library_Periodical_Cover_Collage::QUEUE_OPTION, array() );
cover_followup_assert(
	'terminal' === $terminal_status
	&& $maximum_attempts === $terminal_queue[10]['attempts']
	&& true === $terminal_queue[10]['terminal']
	&& 'fixed retry diagnostic' === $terminal_queue[10]['last_error']
	&& array( 'retained' => true ) === $terminal_queue[10]['future_field']
	&& $unrelated_job === $terminal_queue[20]
	&& array_key_exists( 'invalid-preserved', $terminal_queue )
	&& null === $terminal_queue['invalid-preserved']
	&& 1 === $GLOBALS['cover_update_option_count']
	&& 1 === $GLOBALS['wpdb']->released,
	'Terminal retry checkpoint changed unrelated queue entries or missed the configured attempt ceiling.'
);
$terminal_before = $terminal_queue;
cover_followup_clear_observations();
$GLOBALS['cover_next_scheduled'] = false;
$terminal_stats                  = Free_Library_Periodical_Cover_Collage::process_queue( 100, 30 );
cover_followup_assert(
	2 === $terminal_stats['terminal']
	&& 3 === $terminal_stats['remaining']
	&& 3 === $terminal_stats['skipped']
	&& get_option( Free_Library_Periodical_Cover_Collage::QUEUE_OPTION, array() ) === $terminal_before
	&& 0 === $GLOBALS['cover_update_option_count']
	&& array() === $GLOBALS['cover_item_lock_attempts']
	&& array() === $GLOBALS['cover_schedule_attempts']
	&& 1 === $GLOBALS['wpdb']->released,
	'Terminal or malformed queue rows were retried or counted as executable work.'
);

// Ambiguous option writes are verified, and successful checkpoints remove one identity only.
cover_followup_reset( 'healthy' );
$seeded = cover_followup_seed_queue( array( 10, 20 ) );
cover_followup_clear_observations();
$GLOBALS['cover_mode'] = 'false_exact';
$exact_saved           = cover_followup_invoke_private( 'save_queue', array( $seeded ) );
cover_followup_assert(
	true === $exact_saved
	&& get_option( Free_Library_Periodical_Cover_Collage::QUEUE_OPTION, array() ) === $seeded
	&& 1 === $GLOBALS['cover_update_option_count'],
	'An exact persisted false update result was reported as a failed queue write.'
);

cover_followup_reset( 'healthy' );
$seeded                          = cover_followup_seed_queue( array( 10, 20 ) );
$requested_queue                 = $seeded;
$requested_queue[10]['attempts'] = 1;
$stale_before                    = $seeded;
cover_followup_clear_observations();
$GLOBALS['cover_mode'] = 'false_stale';
$stale_saved           = cover_followup_invoke_private( 'save_queue', array( $requested_queue ) );
cover_followup_assert(
	is_wp_error( $stale_saved )
	&& 'periodical_cover_queue_not_persisted' === $stale_saved->get_error_code()
	&& get_option( Free_Library_Periodical_Cover_Collage::QUEUE_OPTION, array() ) === $stale_before
	&& 1 === $GLOBALS['cover_update_option_count'],
	'A stale false update result was treated as persisted or overwrote the prior queue.'
);

cover_followup_reset( 'healthy' );
$seeded                      = cover_followup_seed_queue( array( 10, 20 ) );
$target_job                  = $seeded[10];
$seeded['invalid-preserved'] = null;
$GLOBALS['cover_options'][ Free_Library_Periodical_Cover_Collage::QUEUE_OPTION ] = $seeded;
$unrelated_job = $seeded[20];
cover_followup_clear_observations();
$success_status = cover_followup_invoke_private( 'checkpoint_job', array( $target_job, null ) );
$success_queue  = get_option( Free_Library_Periodical_Cover_Collage::QUEUE_OPTION, array() );
cover_followup_assert(
	'success' === $success_status
	&& ! array_key_exists( 10, $success_queue )
	&& $unrelated_job === $success_queue[20]
	&& array_key_exists( 'invalid-preserved', $success_queue )
	&& null === $success_queue['invalid-preserved']
	&& 1 === $GLOBALS['cover_update_option_count'],
	'A successful checkpoint removed unrelated or malformed retained queue entries.'
);

// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Fixed CLI acceptance receipt.
fwrite( STDOUT, "Periodical backend follow-ups: 7 fault/control cases and 7 queue contract cases passed.\n" );

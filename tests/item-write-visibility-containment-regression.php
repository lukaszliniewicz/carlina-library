<?php

declare( strict_types=1 );

/**
 * Visibility-changing item writes must not become implicit media-storage jobs.
 *
 * This fixture uses the real item writer and real LMS ownership classifier;
 * storage, provider, and WordPress attachment boundaries are counters only.
 */

define( 'ARRAY_A', 'ARRAY_A' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'FREE_LIBRARY_PREFIX', 'free_library' );

$visibility_fixture_options = getopt( '', array( 'service:', 'scratch-root:' ) );
$visibility_fixture_root    = $visibility_fixture_options['scratch-root'] ?? sys_get_temp_dir();
$visibility_test_plugin_dir = $visibility_fixture_root . '/free-library-visibility-' . bin2hex( random_bytes( 5 ) ) . '/';
// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Standalone PHP fixture requires private disposable files without WordPress filesystem initialization.
mkdir( $visibility_test_plugin_dir . 'includes/services', 0700, true );
register_shutdown_function(
	static function () use ( $visibility_test_plugin_dir ) {
		foreach ( $GLOBALS['visibility_copy_handles'] ?? array() as $copy_handle ) {
			if ( is_resource( $copy_handle ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Release only synthetic copy handles owned by this fixture.
				fclose( $copy_handle );
			}
		}
		foreach ( $GLOBALS['visibility_copy_files'] ?? array() as $copy_file ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Remove only synthetic copies created inside this private fixture root.
			unlink( $copy_file );
		}
		@unlink( $visibility_test_plugin_dir . 'includes/services/class-free-library-local-storage.php' );
		foreach ( array( 'includes/services/selected-item-writer.php', 'includes/core', 'attachment-source.txt', 'staged-source.jpg', 'unsupported-image.bmp' ) as $fixture_path ) {
			$fixture_path = $visibility_test_plugin_dir . $fixture_path;
			if ( is_file( $fixture_path ) || is_link( $fixture_path ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Standalone PHP fixture has no WordPress filesystem runtime.
				unlink( $fixture_path );
			}
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Remove only the synthetic empty include created by this fixture.
		unlink( $visibility_test_plugin_dir . 'wp-admin/includes/file.php' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Remove only empty private synthetic WordPress include directories.
		rmdir( $visibility_test_plugin_dir . 'wp-admin/includes' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Remove only the empty private synthetic WordPress directory.
		rmdir( $visibility_test_plugin_dir . 'wp-admin' );
		@rmdir( $visibility_test_plugin_dir . 'includes/services' );
		@rmdir( $visibility_test_plugin_dir . 'includes' );
		@rmdir( $visibility_test_plugin_dir );
	}
);
define( 'FREE_LIBRARY_PLUGIN_DIR', $visibility_test_plugin_dir );
define( 'ABSPATH', $visibility_test_plugin_dir );
// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- The bounded fake Drive cover route requires only a private synthetic WordPress include.
mkdir( ABSPATH . 'wp-admin/includes', 0700, true );
// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- This empty synthetic include contains no provider implementation or WordPress runtime.
file_put_contents( ABSPATH . 'wp-admin/includes/file.php', '<?php // Synthetic empty WordPress file include.' );

// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- One fixture-owned source backs both public and protected synthetic staged reads.
file_put_contents( FREE_LIBRARY_PLUGIN_DIR . 'staged-source.jpg', 'synthetic-staged-cover-bytes' );

file_put_contents(
	$visibility_test_plugin_dir . 'includes/services/class-free-library-local-storage.php',
	'<?php class Free_Library_Local_Storage { '
	. 'public function __construct() { $GLOBALS["visibility_local_calls"][] = "construct"; } '
	. 'public function get_item_folder_path() { $GLOBALS["visibility_local_calls"][] = "folder"; return "items/item_501/"; } '
	. 'public function get_path( $reference ) { $GLOBALS["visibility_local_calls"][] = array( "get_path", $reference ); if ( strpos( $reference, "protected-local://staged-covers/" ) === 0 ) return ! empty( $GLOBALS["visibility_recovery_exists"] ) ? FREE_LIBRARY_PLUGIN_DIR . "staged-source.jpg" : ""; return FREE_LIBRARY_PLUGIN_DIR . "staged-source.jpg"; } '
	. 'public function move_file() { $GLOBALS["visibility_local_calls"][] = "move"; return new WP_Error( "unexpected_local_move", "Unexpected local move." ); } '
	. 'public function upload_file( $file, $folder = null, $filename = null ) { $GLOBALS["visibility_local_calls"][] = "upload"; $GLOBALS["visibility_local_calls"][] = array( "upload", $folder, $filename ); if ( "staged-covers/" === $folder ) { $GLOBALS["visibility_recovery_exists"] = true; return "protected-local://staged-covers/" . $filename; } if (!empty($GLOBALS["visibility_baseline_copy"]) && is_file($file["tmp_name"])) { $path = FREE_LIBRARY_PLUGIN_DIR . "copy-" . bin2hex(random_bytes(8)) . ".txt"; copy($file["tmp_name"], $path); $GLOBALS["visibility_copy_path"] = $path; $GLOBALS["visibility_copy_files"][] = $path; } return $GLOBALS["visibility_upload_result"] ?? "protected-local://items/item_501/cover-unique.jpg"; } '

	. <<<'SYNTHETIC_DELETE'
	/**
	 * Delete a synthetic staged retry source or expose a fixed cleanup fault.
	 *
	 * @param string $reference Synthetic staged reference.
	 * @return bool|WP_Error Fixed successful cleanup or selected error.
	 * @throws RuntimeException Selected cleanup failure.
	 */
	public function delete_file( $reference ) {
		$GLOBALS['visibility_local_calls'][] = array( 'delete', $reference );
		if ( ( $GLOBALS['visibility_delete_throw_reference'] ?? null ) === $reference ) {
			throw new RuntimeException( 'Fixed staged cleanup failure.' );
		}
		if ( ( $GLOBALS['visibility_delete_failure_reference'] ?? null ) === $reference ) {
			return new WP_Error( 'forced_delete_failure', 'Forced delete failure.' );
		}
		if ( 0 === strpos( $reference, 'protected-local://staged-covers/' ) ) {
			$GLOBALS['visibility_recovery_exists'] = false;
		}
		return true;
	}
SYNTHETIC_DELETE

	. 'public function upload_file_with_ownership( $file, $folder = null, $filename = null, $visibility = "public" ) { '
	. 'if ($folder === "temp/" && ($GLOBALS["visibility_producer_copy_mode"] ?? "") === "throw") throw new RuntimeException("Synthetic producer copy failure."); '
	. '$reference = $this->upload_file( $file, $folder, $filename ); if (is_wp_error($reference)) return $reference; '

	. '$GLOBALS["visibility_copy_reference"] = $reference = ($visibility === "private" ? "protected-local://" : "free-library/") . $folder . (($GLOBALS["visibility_copy_rename"] ?? false) ? "renamed.txt" : $filename); '
	. '$path = FREE_LIBRARY_PLUGIN_DIR . "copy-" . bin2hex(random_bytes(8)) . ".txt"; '
	. '$handle = fopen($path, "x+b"); $source = fopen($file["tmp_name"], "rb"); stream_copy_to_stream($source, $handle); fclose($source); fflush($handle); '
	. '$GLOBALS["visibility_copy_files"][] = $path; $GLOBALS["visibility_copy_path"] = $path; $GLOBALS["visibility_copy_handle"] = $handle; $GLOBALS["visibility_copy_handles"][] = $handle; '
	. '$receipt = array("reference" => $reference, "path" => $path, "handle" => $handle, "sha256" => hash_file("sha256", $path), "stat" => fstat($handle)); if (is_callable($GLOBALS["visibility_copy_hook"] ?? null)) ($GLOBALS["visibility_copy_hook"])($receipt); if ($folder === "temp/") { $mode = $GLOBALS["visibility_producer_copy_mode"] ?? ""; if ($mode === "empty") $receipt["reference"] = ""; if ($mode === "malformed") $receipt["reference"] = "free-library/temp/u999-xxxxxxxxxxxx-cover.png"; if ($mode === "scalar") { fclose($handle); return $reference; } } return $receipt; } '
	. 'public function delete_owned_upload( array $receipt ) { '
	. '$GLOBALS["visibility_owned_delete_attempts"]++; if (!empty($GLOBALS["visibility_copy_fault"])) return new WP_Error("owned_copy_changed", "Copy retained."); '
	. 'if (!is_resource($receipt["handle"]) || is_link($receipt["path"])) return false; $held = fstat($receipt["handle"]); $path = lstat($receipt["path"]); '
	. 'if (!$path || $held["dev"] !== $path["dev"] || $held["ino"] !== $path["ino"] || hash_file("sha256", $receipt["path"]) !== $receipt["sha256"]) return false; '
	. 'unlink($receipt["path"]); $GLOBALS["visibility_copy_files"] = array_values(array_diff($GLOBALS["visibility_copy_files"], array($receipt["path"]))); $GLOBALS["visibility_owned_deletes"]++; return true; } '
	. 'public function release_upload_ownership( array &$receipt ) { if (is_resource($receipt["handle"] ?? null)) fclose($receipt["handle"]); $receipt = array(); $GLOBALS["visibility_ownership_releases"]++; } '
	. 'public static function is_protected_reference( $reference ) { return is_string( $reference ) && strpos( $reference, "protected-local://" ) === 0; } '
	. '}'
);

// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Standalone PHP fixture requires private disposable files without WordPress filesystem initialization.
chmod( $visibility_test_plugin_dir . 'includes/services/class-free-library-local-storage.php', 0600 );

$GLOBALS['visibility_local_calls'] = array();
$GLOBALS['visibility_attachment_calls'] = array();
$GLOBALS['visibility_cache_bumps'] = 0;
$GLOBALS['visibility_media_result'] = true;
$GLOBALS['visibility_localization_stale_calls'] = 0;
$GLOBALS['visibility_localization_hash_calls'] = 0;
$GLOBALS['visibility_localization_hash_result'] = true;
$GLOBALS['visibility_localization_stale_result'] = 1;
$GLOBALS['visibility_upload_result'] = 'protected-local://items/item_501/cover-unique.jpg';
$GLOBALS['visibility_recovery_exists'] = false;
$GLOBALS['visibility_delete_failure_reference'] = null;
$GLOBALS['visibility_token_calls']               = 0;
$GLOBALS['visibility_ownership_releases']        = 0;
$GLOBALS['visibility_owned_delete_attempts']     = 0;
$GLOBALS['visibility_owned_deletes']             = 0;

final class WP_Error {
	private $code;
	private $message;
	private $data;

	public function __construct( $code, $message = '', $data = array() ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
	}

	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
	public function get_error_data() { return $this->data; }
	/**
	 * Preserve additional finite error data like the WordPress error boundary.
	 *
	 * @param array $data Error data.
	 * @return void
	 */
	public function add_data( $data ) {
		$this->data = $data;
	}
}

function is_wp_error( $value ) { return $value instanceof WP_Error; }
function __( $value, $domain = null ) { unset( $domain ); return $value; }
function add_action() {}
function add_filter( $hook, $callback, $priority = 10, $accepted_args = 1 ) { unset( $hook, $callback, $priority, $accepted_args ); }
function apply_filters( $hook, $value ) { unset( $hook ); return $value; }
function is_admin() { return false; }
function is_user_logged_in() { return true; }
/** Return the fixture's explicit attachment principal. */
function get_current_user_id() {
	return $GLOBALS['visibility_attachment_principal'] ?? 7;
}
function current_user_can( $capability = '' ) {
	if ( ! empty( $GLOBALS['editorial_writer_authorized'] ) ) {
		return true;
	}
	return ! empty( $GLOBALS['visibility_curator_authorized'] ) && 'free_library_curate_recommendations' === $capability;
}
function get_userdata( $user_id ) { return 17 === (int) $user_id ? (object) array( 'ID' => 17 ) : false; }
function get_user_by( $field, $value ) { unset( $field ); return 'network@example.test' === (string) $value ? (object) array( 'ID' => 17 ) : false; }
function get_option( $name, $default = false ) {
    if ( 'free_library_recommendation_settings' === $name ) return array( 'enabled' => true );
	$options = array(
		'free_library_catalogue_visibility'         => 'public',
		'free_library_localization_migration_pending' => 'no',
		'free_library_version'                      => '1.7.28',
	);
	return array_key_exists( $name, $options ) ? $options[ $name ] : $default;
}
/**
 * Record cache invalidation or throw at its fixed synthetic hook.
 *
 * @param string $name Option name.
 * @param mixed  $value Option value.
 * @param mixed  $autoload Unused autoload option.
 * @return bool Fixed successful update.
 * @throws RuntimeException Selected cache-hook failure.
 */
function update_option( $name, $value, $autoload = null ) {
	unset( $value, $autoload );
	if ( 'free_library_public_cache_version' === $name ) {
		$GLOBALS['visibility_followup_events'][] = 'cache';
		++$GLOBALS['visibility_cache_bumps'];
		if ( ! empty( $GLOBALS['visibility_cache_throw'] ) ) {
			throw new RuntimeException( 'Fixed cache hook failure.' );
		}
	}
	return true;
}

function add_option( $name, $value, $deprecated = '', $autoload = 'yes' ) { unset( $name, $value, $deprecated, $autoload ); return true; }
function delete_transient( $name ) { unset( $name ); $GLOBALS['visibility_cache_bumps']++; return true; }
function wp_cache_set( $key, $value, $group = '', $expiration = 0 ) { unset( $value, $group, $expiration ); if ( 'last_changed' === $key ) $GLOBALS['visibility_cache_bumps']++; return true; }
/**
 * Exercise only the fixed synthetic subtitle hook.
 *
 * @param int    $timestamp Unused timestamp.
 * @param string $hook Scheduled hook.
 * @param array  $args Unused arguments.
 * @return bool Successful scheduling.
 * @throws RuntimeException Selected scheduling failure.
 */
function wp_schedule_single_event( $timestamp, $hook, $args = array() ) {
	unset( $timestamp, $args );
	if ( 'free_library_sync_youtube_subtitles_action' === $hook ) {
		$GLOBALS['visibility_followup_events'][] = 'subtitle';
		if ( ! empty( $GLOBALS['visibility_subtitle_throw'] ) ) {
			throw new RuntimeException( 'Fixed subtitle scheduling failure.' );
		}
	}
	return true;
}

/** Return the synthetic optional activity host's exact table. */
function buddypress() {
	return (object) array( 'activity' => (object) array( 'table_name' => 'wp_visibility_activity' ) );
}

/** Record the fixed publication call and preserve raw legacy results. */
function bp_activity_add() {
	$GLOBALS['visibility_followup_events'][] = 'publish';
	return $GLOBALS['visibility_activity_result'];
}

/**
 * Resolve the synthetic actor or fail before publication.
 *
 * @return string Fixed actor label.
 * @throws RuntimeException Selected builder failure.
 */
function bp_core_get_userlink() {
	$GLOBALS['visibility_followup_events'][] = 'builder';
	if ( ! empty( $GLOBALS['visibility_builder_throw'] ) ) {
		throw new RuntimeException( 'Fixed activity builder failure.' );
	}
	return 'Synthetic actor';
}

/**
 * Delete only the exact synthetic activity criteria.
 *
 * @param array $criteria Exact deletion criteria.
 * @return bool Successful synthetic removal.
 * @throws RuntimeException Selected removal failure.
 */
function bp_activity_delete( $criteria ) {
	visibility_containment_assert(
		array(
			'component' => FREE_LIBRARY_PREFIX,
			'item_id'   => 501,
		) === $criteria,
		'activity removal retains exact fixture criteria'
	);
	$GLOBALS['visibility_followup_events'][] = 'remove';
	if ( ! empty( $GLOBALS['visibility_activity_remove_throw'] ) ) {
		throw new RuntimeException( 'Fixed activity removal failure.' );
	}
	$GLOBALS['visibility_activity_present'] = false;
	return true;
}


function current_time( $type = 'mysql' ) { unset( $type ); return '2026-08-20 12:00:00'; }
/**
 * Recognize the fixed synthetic serialized queue envelope.
 *
 * @param mixed $value Synthetic option value.
 * @return bool Whether it has a serialized array/object envelope.
 */
function is_serialized( $value ) {
	return is_string( $value ) && 1 === preg_match( '/^(?:a|O):[0-9]+:/', $value );
}

function wp_unslash( $value ) { return $value; }
function wp_kses_post( $value ) { return (string) $value; }
function wp_json_encode( $value, $flags = 0 ) { return json_encode( $value, $flags ); }
function sanitize_text_field( $value ) { return trim( (string) $value ); }
function sanitize_textarea_field( $value ) { return trim( (string) $value ); }
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $value ) ); }
function sanitize_title( $value ) { return trim( preg_replace( '/[^a-z0-9-]+/i', '-', strtolower( (string) $value ) ), '-' ); }
/**
 * Supply only attachment-preview filename nonces, independently of link tokens.
 *
 * @param int  $length        Requested nonce length.
 * @param bool $special       Unused WordPress flag.
 * @param bool $extra_special Unused WordPress flag.
 * @return string Filename nonce.
 */
function wp_generate_password( $length = 12, $special = true, $extra_special = true ): string {
	unset( $special, $extra_special );
	return str_repeat( 'x', (int) $length );
}

/** Same-ABI item-creation token boundary with queued native failures. */
final class Free_Library_Sharing_Token {
	/** Queued fixture values or failures.
	 *
	 * @var array
	 */
	public static array $tokens = array();

	/**
	 * Issue the next token or propagate the selected failure.
	 *
	 * @return string Token.
	 * @throws Throwable Selected generation failure.
	 */
	public static function generate(): string {
		++$GLOBALS['visibility_token_calls'];
		if ( self::$tokens ) {
			$token = array_shift( self::$tokens );
			if ( $token instanceof Throwable ) {
				throw $token;
			}
			return $token;
		}
		return str_repeat( 'x', 32 );
	}
}
function absint( $value ) { return abs( (int) $value ); }
function wp_normalize_path( $value ) { return str_replace( '\\', '/', (string) $value ); }
/**
 * Record the attachment lookup and return a backend fixture path.
 *
 * @param int $attachment_id Requested WordPress attachment.
 * @return string Existing fixture file or an absent file.
 */
function get_attached_file( $attachment_id ) {
	$GLOBALS['visibility_attachment_calls'][] = array( 'get', (int) $attachment_id );
	return $GLOBALS['visibility_attachment_path'] ?? '';
}
/**
 * Return the fixed attachment type, without WordPress post access.
 *
 * @param int $attachment_id Requested synthetic attachment.
 * @return string Fixed post type.
 */
function get_post_type( $attachment_id ) {
	unset( $attachment_id );
	return $GLOBALS['visibility_attachment_type'] ?? 'attachment';
}

/**
 * Return the fixed upload owner, without WordPress post access.
 *
 * @param string $field Requested synthetic post field.
 * @param int    $attachment_id Requested synthetic attachment.
 * @return int Fixed upload owner.
 */
function get_post_field( $field, $attachment_id ) {
	unset( $field, $attachment_id );
	return $GLOBALS['visibility_attachment_owner'] ?? 7;
}

/**
 * Probe synthetic image bytes with the native parser.
 *
 * @param string $path Synthetic source path.
 * @return array|false Native parser result.
 */
function wp_getimagesize( $path ) {
	// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Match WordPress wp_getimagesize suppression for intentionally invalid synthetic sources.
	return @getimagesize( $path );
}

function wp_delete_attachment( $attachment_id, $force = false ) { $GLOBALS['visibility_attachment_calls'][] = array( 'delete', (int) $attachment_id, (bool) $force ); return true; }
/**
 * Record the preprocessing boundary in this isolated writer fixture.
 *
 * @param mixed $value Input payload.
 * @return mixed Unchanged payload.
 */
function free_library_decode_input( $value ) {
	$GLOBALS['visibility_decode_calls'] = (int) ( $GLOBALS['visibility_decode_calls'] ?? 0 ) + 1;
	return $value;
}

final class Free_Library_Database {
	public static function instance() { return new self(); }
	public function get_table_name( $name ) { return 'wp_free_library_' . $name; }
}

/**
 * Return item columns retired from ordinary root persistence.
 *
 * @return array<int, string> Physical root source columns.
 */
function visibility_retired_root_source_columns() {
	return array(
		'source_type',
		'source_value',
		'is_encrypted',
		'original_filename',
		'subtitle_source_type',
		'subtitle_source_value',
		'subtitle_language',
	);
}

final class Visibility_Containment_DB {
	/**
	 * Synthetic WordPress options table.
	 *
	 * @var string
	 */
	public $options = 'wp_options';
	/**
	 * Fixed cover fault modes.
	 *
	 * @var array
	 */
	public $cover_faults = array();
	/**
	 * Prepared statements for the canonical staged-cover tuple.
	 *
	 * @var array<int, string>
	 */
	public $common_cover_prepared = array();
	/**
	 * Primary revision writes observed before each locked PDF identity read.
	 *
	 * @var array<int, int>
	 */
	public $pdf_current_read_primary_write_counts = array();
	/**
	 * Selected reference family.
	 *
	 * @var string
	 */
	public $reference_family = '';
	/**
	 * Fixed reference payload, containing a nonce placeholder.
	 *
	 * @var string
	 */
	public $reference_payload = '';
	/**
	 * Selected reference read failure.
	 *
	 * @var string
	 */
	public $reference_mode = '';
	/**
	 * Reference SQL observed by the fixture.
	 *
	 * @var array
	 */
	public $reference_queries = array();
	/**
	 * Raw queue option fixture.
	 *
	 * @var string|null
	 */
	public $copy_queue_raw = null;
	/**
	 * Probe at which state becomes unknown.
	 *
	 * @var int
	 */
	public $cover_probe_unknown_at = 0;
	public $prefix = 'wp_';
	public $item;
	public $insert_id = 0;
	public $versions = array();
	/**
	 * Author profiles prepared by the fixture's by-name service stub.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public $prepared_author_rows = array();
	/**
	 * Canonical author existence queries made by the public writer.
	 *
	 * @var list<string>
	 */
	public $author_id_queries = array();
	/**
	 * Next deterministic ID for a fixture-prepared author profile.
	 *
	 * @var int
	 */
	public $next_prepared_author_id = 9001;
	/**
	 * ID of the most recently inserted fixture-prepared author profile.
	 *
	 * @var int
	 */
	public $prepared_author_last_id = 0;
	/**
	 * Number of fixture-prepared author profile INSERT attempts.
	 *
	 * @var int
	 */
	public $prepared_author_insert_calls = 0;
	/**
	 * Selected item-author relationship INSERT failure.
	 *
	 * @var bool
	 */
	public $author_relationship_insert_fault = false;
	/**
	 * Whether the synthetic item schema omits physical root source columns.
	 *
	 * @var bool
	 */
	public $root_source_columns_absent = false;
	public $author_ids = array( 42 );
	public $versions_query_failed = false;
	public $last_error = '';
	public $last_result = array();
	public $youtube_faults = array();
	public $youtube_queries = array();
	/**
	 * Whether the physical YouTube alias column is present in this fixture.
	 *
	 * @var bool
	 */
	public $youtube_column_present  = true;
	public $youtube_insert_payloads = array();
	/**
	 * Item INSERT payloads observed by the synthetic database.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public $item_insert_payloads = array();
	/**
	 * Item UPDATE attempts.
	 *
	 * @var array
	 */
	public $updates = array();

	/**
	 * One peer token change before the next primary update.
	 *
	 * @var callable|null
	 */
	public $before_item_update = null;
	/**
	 * Selected row reads.
	 *
	 * @var array
	 */
	public $row_queries = array();
	/**
	 * Item snapshot for the owned fixture transaction.
	 *
	 * @var object|null
	 */
	public $transaction_item = null;
	/**
	 * Snapshot of version rows for the owned fixture transaction.
	 *
	 * @var array|null
	 */

	public $transaction_versions = null;
	/**
	 * Snapshot of fixture-prepared author rows for the owned transaction.
	 *
	 * @var array<int, array<string, mixed>>|null
	 */
	public $transaction_authors = null;

	public $fail_cover_update = false;
	public $fail_item_update = false;
	public $zero_item_update = false;
	public $item_read_mode = '';
	/**
	 * Marker values applied after the PDF preimage read and before its primary CAS.
	 *
	 * @var array<string, mixed>|null
	 */
	public $pdf_marker_drift   = null;
	public $metadata_read_mode = '';
	/**
	 * Selected failure-finalization metadata read outcome.
	 *
	 * @var string
	 */
	public $failed_activity_read_mode = '';
	/**
	 * Exact item metadata queries used by failed-save activity finalization.
	 *
	 * @var array<int, string>
	 */
	public $failed_activity_queries = array();
	public $item_update_mode = '';
	public $insert_mode = '';
	public $insert_id_after_insert = 501;
	public $slug_read_mode = '';
	public $slug_responses = array();
	public $slug_queries = array();
	public $insert_calls = 0;
	public $delete_calls = array();
	public $relationship_mutations = array();
	/**
	 * Synthetic term taxonomy owners keyed by term ID.
	 *
	 * @var array<int,string>
	 */
	public $term_taxonomies = array();
	/**
	 * Synthetic item term relationship IDs keyed by item ID.
	 *
	 * @var array<int,list<int>>
	 */
	public $item_term_relationships = array();
	public $fail_commit = false;
	public $throw_rollback = false;

	/**
	 * Probe failure selected by the test.
	 *
	 * @var string
	 */
	public $cover_probe_mode = '';

	/**
	 * Number of transaction guard probes.
	 *
	 * @var int
	 */
	public $cover_probe_count = 0;

	/**
	 * Probe at which a caller transaction appears.
	 *
	 * @var int
	 */
	public $cover_probe_drift_at = 0;

	/**
	 * Synthetic target-row cover drift when the existing storage lock is acquired.
	 *
	 * @var string|null
	 */
	public $cover_path_after_storage_lock = null;

	/**
	 * Owned transaction controls attempted by the writer.
	 *
	 * @var array
	 */
	public $ownership_controls       = array();
	private $errors_suppressed = false;
	/**
	 * Whether a selected current-read fault should make suppression restoration uncertain.
	 *
	 * @var bool
	 */
	private $suppression_restore_pending = false;
	private $relationship_savepoints = array();

	public function esc_like( $value ) {
		return addcslashes( (string) $value, '_%\\' );
	}

	public function prepare( $query, ...$args ) {
		foreach ( $args as $arg ) {
			$query = preg_replace_callback(
				'/%[dis]/',
				static function ( $match ) use ( $arg ) {
					if ( '%i' === $match[0] ) return '`' . str_replace( '`', '``', (string) $arg ) . '`';
					return '%d' === $match[0] ? (string) (int) $arg : "'" . addslashes( (string) $arg ) . "'";
				},
				$query,
				1
			);
		}
		$label = '';
		if ( str_starts_with( $query, 'UPDATE `wp_free_library_items` SET thumbnail_path = ' ) ) {
			$label = 'common-prepare-write';
		} elseif ( str_starts_with( $query, 'SELECT id, thumbnail_path, og_image_path, extra_data FROM ' ) ) {
			$label = 'common-prepare-read';
		} elseif ( str_starts_with( $query, 'SELECT * FROM `wp_free_library_items` WHERE id = ' ) && false !== strpos( $query, ' FOR UPDATE' ) ) {
			$label = 'pdf-current-prepare';
		}
		if ( '' !== $label ) {
			$this->common_cover_prepared[] = $query;
		}
		return '' === $label ? (string) $query : $this->cover_fault(
			$label,
			static function () use ( $query ) {
				return (string) $query;
			}
		);
	}

	public function get_row( $query, $output = null ) {
		unset( $output );
		$query = str_replace( '`', '', (string) $query );
		if ( 'SHOW ERRORS LIMIT 1' === $query ) {
			if ( 'malformed' === $this->cover_probe_mode ) {
				return (object) array( 'Code' => 1305 );
			}
			return array( 'Code' => 'unknown' === $this->cover_probe_mode ? 999 : 1305 );
		}
		$this->row_queries[] = (string) $query;
		if ( str_starts_with( $query, 'SELECT id, thumbnail_path, og_image_path, extra_data FROM ' ) ) {
			return $this->cover_fault(
				'common-readback',
				function () {
					if ( ! $this->item ) {
						return null;
					}
					$fields = array_fill_keys( array( 'id', 'thumbnail_path', 'og_image_path', 'extra_data' ), true );
					return (object) array_intersect_key( get_object_vars( $this->item ), $fields );
				}
			);
		}
		if ( str_starts_with( $query, 'SELECT id, status, visibility, access_level, is_unlisted, lms_mode, extra_data FROM ' ) ) {
			$this->failed_activity_queries[] = $query;
			switch ( $this->failed_activity_read_mode ) {
				case 'false':
					return false;
				case 'throw':
					throw new RuntimeException( 'sensitive failed-save metadata diagnostic' );
				case 'last_error':
					$this->last_error = 'sensitive failed-save metadata diagnostic';
					break;
				case 'missing':
					return null;
			}
			if ( ! $this->item ) {
				return null;
			}

			$fields = array_fill_keys( array( 'id', 'status', 'visibility', 'access_level', 'is_unlisted', 'lms_mode', 'extra_data' ), true );
			$row    = (object) array_intersect_key( get_object_vars( $this->item ), $fields );
			if ( 'malformed' === $this->failed_activity_read_mode ) {
				$row->visibility = 12;
			}
			if ( 'incomplete' === $this->failed_activity_read_mode ) {
				unset( $row->extra_data );
			}
			return $row;
		}
		if ( preg_match( '/^SELECT \* FROM wp_free_library_items WHERE id = ([0-9]+) LIMIT 1$/D', $query, $fresh_cover_match ) ) {
			return $this->cover_fault(
				'fresh',
				function () use ( $fresh_cover_match ) {
					if ( ! $this->item || ! isset( $this->item->id ) || (string) $this->item->id !== $fresh_cover_match[1] ) {
						return null;
					}
					return clone $this->item;
				}
			);
		}
		if ( false !== strpos( $query, 'SELECT title, item_author' ) ) {
			switch ( $this->metadata_read_mode ) {
				case 'false':
					return false;
				case 'null':
					return null;
				case 'throw':
					throw new RuntimeException( 'sensitive metadata diagnostic' );
				case 'last_error':
					$this->last_error = 'sensitive metadata diagnostic';
					break;
				case 'malformed':
					return (object) array( 'title' => 123, 'item_author' => array() );
				case 'invalid_author':
					return (object) array( 'title' => 'Saved title', 'item_author' => array() );
				case 'missing_title':
					return (object) array( 'item_author' => '' );
				case 'missing_author':
					return (object) array( 'title' => 'Saved title' );
			}
			$item_author = is_object( $this->item ) && property_exists( $this->item, 'item_author' ) ? $this->item->item_author : null;
			return (object) array( 'title' => is_object( $this->item ) ? ( $this->item->title ?? 'Saved title' ) : 'Saved title', 'item_author' => $item_author );
		}
		if ( str_starts_with( $query, 'SELECT id, item_id, source_type, source_value, readiness_status FROM ' ) ) {
			return $this->cover_fault(
				'tombstone',
				function () use ( $query ) {
					preg_match( '/WHERE id = ([0-9]+)/', $query, $match );
					foreach ( $this->versions as $version ) {
						if ( (int) $version->id === (int) $match[1] ) {
							return clone $version;
						}
					}
					return null;
				}
			);
		}
		if ( false !== strpos( $query, 'wp_free_library_item_versions' ) && preg_match( '/WHERE id = (\d+)/', $query, $match ) ) {
			foreach ( $this->versions as $version ) {
				if ( (int) $version->id === (int) $match[1] ) return $version;
			}
			return null;
		}
		if ( preg_match( '/^SELECT \* FROM wp_free_library_items WHERE id = ([0-9]+) FOR UPDATE$/D', $query, $current_cover_match ) ) {
			$this->pdf_current_read_primary_write_counts[] = visibility_primary_update_count( $this->updates );
			return $this->cover_fault(
				'pdf-current-read',
				function () use ( $current_cover_match ) {
					if ( ! $this->item || (int) $this->item->id !== (int) $current_cover_match[1] ) {
						return null;
					}
					return clone $this->item;
				}
			);
		}
		if ( false !== strpos( $query, 'SELECT * FROM wp_free_library_items' ) ) {
			switch ( $this->item_read_mode ) {
				case 'false':
					return false;
				case 'null':
					return null;
				case 'throw':
					throw new RuntimeException( 'sensitive item read diagnostic' );
				case 'last_error':
					$this->last_error = 'sensitive item read diagnostic';
					break;
				case 'nonobject':
					return array( 'id' => 501 );
				case 'missing_id':
					return (object) array( 'title' => 'Malformed row' );
				case 'mismatched_id':
					$mismatched = clone $this->item;
					$mismatched->id = 502;
					return $mismatched;
				case 'clone':
					return clone $this->item;
			}
			return $this->item;
		}
		if ( false !== strpos( $query, 'wp_free_library_items' ) ) return $this->item;
		return null;
	}

	public function get_var( $query ) {
		$query = str_replace( '`', '', (string) $query );
		if ( false !== strpos( $query, 'SELECT id FROM wp_free_library_items WHERE slug =' ) ) {
			$this->slug_queries[] = $query;
			switch ( $this->slug_read_mode ) {
				case 'false':
					return false;
				case 'throw':
					throw new RuntimeException( 'sensitive slug diagnostic' );
				case 'last_error':
					$this->last_error = 'sensitive slug diagnostic';
					return null;
				case 'malformed':
					return 'not-an-item-id';
			}
			return empty( $this->slug_responses ) ? null : array_shift( $this->slug_responses );
		}
		if ( false !== strpos( $query, 'information_schema.TABLES' ) ) return 'InnoDB';
		if ( false !== strpos( $query, 'SELECT id FROM wp_free_library_items' ) && false !== strpos( $query, 'FOR UPDATE' ) ) return $this->item->id ?? null;
		if ( false !== strpos( $query, 'GET_LOCK(' ) && null !== $this->cover_path_after_storage_lock ) {
			$this->item                 = clone $this->item;
			$this->item->thumbnail_path = $this->cover_path_after_storage_lock;
		}
		if ( false !== strpos( $query, 'GET_LOCK(' ) || false !== strpos( $query, 'RELEASE_LOCK(' ) ) return 1;
		if ( false !== strpos( $query, 'wp_free_library_authors' ) && preg_match( '/WHERE id = (\d+)/', $query, $match ) ) {
			$this->author_id_queries[] = $query;
			$author_id                 = (int) $match[1];
			return in_array( $author_id, $this->author_ids, true ) || isset( $this->prepared_author_rows[ $author_id ] ) ? $author_id : null;
		}
		if ( false !== strpos( $query, 'SHOW TABLES LIKE' ) ) {
			$query = str_replace( '\\', '', $query );
			if ( false !== strpos( $query, 'item_localization_suggestions' ) ) return 'wp_free_library_item_localization_suggestions';
			if ( false !== strpos( $query, 'item_localization_versions' ) ) return 'wp_free_library_item_localization_versions';
			if ( false !== strpos( $query, 'item_localizations' ) ) return 'wp_free_library_item_localizations';
			if ( false !== strpos( $query, 'lms_projection_revisions' ) ) return 'wp_free_library_lms_projection_revisions';
		}
		if ( false !== strpos( $query, 'SHOW COLUMNS FROM' ) ) return 'readiness_status';
		if ( false !== strpos( $query, 'SHOW INDEX FROM' ) ) return 'language_state';
		return null;
	}

	public function get_results( $query, $output = null ) {
		unset( $output );
		$query = str_replace( '`', '', (string) $query );
		if ( $this->root_source_columns_absent
			&& str_contains( $query, 'FROM wp_free_library_items ' )
			&& preg_match( '/\b(?:source_value|subtitle_source_value)\s+LIKE\b/', $query ) ) {
			throw new RuntimeException( 'Synthetic item schema omits root source columns.' );
		}
		if ( str_contains( $query, 'LIKE' ) && str_contains( $query, 'LIMIT 1' ) ) {
			$this->reference_queries[] = $query;
			return $this->cover_fault(
				'reference',
				function () use ( $query ) {
					if ( '' !== $this->reference_family && str_contains( $query, 'FROM wp_free_library_' . $this->reference_family . ' ' ) ) {
						preg_match( '/cover-([a-f0-9]{32})/', $GLOBALS['visibility_copy_reference'], $nonce_match );
						$nonce   = $nonce_match[1] ?? '';
						$encoded = $nonce;
						if ( str_contains( $this->reference_payload, '@UNICODE_NONCE@' ) ) {
							$encoded = '';
							foreach ( str_split( $nonce ) as $character ) {
								$encoded .= sprintf( '\\u%04x', ord( $character ) );
							}
						}
						$payload = str_replace( array( '@NONCE@', '@UNICODE_NONCE@' ), array( $nonce, $encoded ), $this->reference_payload );
						if ( str_contains( $payload, $nonce ) ) {
							return array( (object) array( 'id' => 9 ) );
						}
						if ( str_contains( $query, 'JSON_SEARCH' ) && str_contains( $query, 'JSON_VALID' ) ) {
							$decoded = json_decode( $payload, true );
							if ( JSON_ERROR_NONE !== json_last_error() || str_contains( wp_json_encode( $decoded ), $nonce ) ) {
								return array( (object) array( 'id' => 9 ) );
							}
						}
					}
					return array();
				}
			);
		}
		if ( str_starts_with( $query, 'SELECT option_value FROM wp_options ' ) ) {
			return $this->cover_fault(
				'queue',
				function () {
					return null === $this->copy_queue_raw ? array() : array( (object) array( 'option_value' => str_replace( '@NONCE@', preg_replace( '/^.*cover-([a-f0-9]{32}).*$/', '$1', $GLOBALS['visibility_copy_reference'] ), $this->copy_queue_raw ) ) );
				}
			);
		}
		if ( false !== strpos( $query, 'wp_free_library_item_versions' ) ) {
			if ( $this->versions_query_failed ) {
				$this->last_error = 'forced storage preflight failure';
				return null;
			}
			$this->last_error = '';
			if ( preg_match( '/WHERE item_id = (\d+)/', $query, $match ) ) {
				return array_values( array_filter( $this->versions, static function ( $version ) use ( $match ) {
					return (int) ( $version->item_id ?? 0 ) === (int) $match[1];
				} ) );
			}
			return array();
		}
		return array();
	}
	public function get_col( $query ) { unset( $query ); return array(); }

	public function suppress_errors( $suppress ) {
		$previous = $this->errors_suppressed;
		if ( false === $suppress && $this->suppression_restore_pending ) {
			$this->suppression_restore_pending = false;
			throw new RuntimeException( 'Synthetic suppression restoration uncertainty.' );
		}
		$this->errors_suppressed = $suppress;
		return $previous;
	}

	/**
	 * Reset diagnostic state between independent fixture cases.
	 */
	public function reset_suppression_state() {
		$this->errors_suppressed           = false;
		$this->suppression_restore_pending = false;
	}

	/**
	 * Execute bounded fake controls and current-state reads.
	 *
	 * @param string $query Synthetic SQL.
	 * @return mixed Fixed result or selected failure.
	 * @throws RuntimeException Selected control failure.
	 */
	public function query( $query ) {
		if ( str_contains( $query, 'wp_visibility_activity' ) ) {
			visibility_containment_assert( "SELECT id FROM `wp_visibility_activity` WHERE component = 'free_library' AND `item_id` = 501 LIMIT 1 FOR UPDATE" === $query, 'activity proof uses only exact table/component/item criteria' );
			$this->last_error = '';
			return ! empty( $GLOBALS['visibility_activity_present'] ) ? 1 : 0;
		}

		$query            = str_replace( '`', '', (string) $query );
		$this->last_error = '';
		if ( preg_match( "/^DELETE FROM wp_free_library_term_relationships WHERE item_id = ([0-9]+) AND term_id IN \(SELECT term_id FROM wp_free_library_terms WHERE taxonomy = '([^']*)'\)$/D", $query, $term_delete_match ) ) {
			$item_id  = (int) $term_delete_match[1];
			$taxonomy = $term_delete_match[2];
			$remaining = array();
			$removed   = 0;
			foreach ( $this->item_term_relationships[ $item_id ] ?? array() as $term_id ) {
				if ( ( $this->term_taxonomies[ (int) $term_id ] ?? '' ) === $taxonomy ) {
					++$removed;
					continue;
				}
				$remaining[] = (int) $term_id;
			}
			$this->item_term_relationships[ $item_id ] = $remaining;
			$this->relationship_mutations[] = array( 'delete', 'wp_free_library_term_relationships', array( 'item_id' => $item_id, 'taxonomy' => $taxonomy ) );
			return $removed;
		}
		if ( str_starts_with( $query, "SHOW COLUMNS FROM wp_free_library_items WHERE Field = 'youtube_id'" ) ) {
			$this->youtube_queries[] = $query;
			visibility_containment_assert( "SHOW COLUMNS FROM wp_free_library_items WHERE Field = 'youtube_id'" === $query, 'YouTube schema probe uses the exact bounded SHOW query' );
			return $this->youtube_fault(
				'schema',
				function () {
					$this->last_result = $this->youtube_column_present
						? array(
							(object) array(
								'Field'   => 'youtube_id',
								'Type'    => 'varchar(255)',
								'Null'    => 'YES',
								'Key'     => '',
								'Default' => null,
								'Extra'   => '',
							),
						)
						: array();
					return count( $this->last_result );
				}
			);
		}
		if ( preg_match( '/^SELECT id FROM wp_free_library_items WHERE id = ([0-9]+) LIMIT 2(?: FOR UPDATE)?$/D', $query, $youtube_identity_match ) ) {
			$this->youtube_queries[] = $query;
			return $this->youtube_fault(
				'identity',
				function () use ( $youtube_identity_match ) {
					$this->last_result = array();
					if ( $this->item && (int) $this->item->id === (int) $youtube_identity_match[1] ) {
						$this->last_result[] = (object) array( 'id' => $this->item->id );
					}
					return count( $this->last_result );
				}
			);
		}
		if ( str_starts_with( $query, 'SELECT id, youtube_id, (LOWER(TRIM(youtube_id))' ) ) {
			$this->youtube_queries[] = $query;
			return $this->youtube_fault(
				'alias',
				function () use ( $query ) {
					preg_match( '/WHERE id = (\d+)/', $query, $match );
					$this->last_result = array();
					if ( $this->item && (int) $this->item->id === (int) $match[1] ) {
						$alias               = $this->item->youtube_id;
						$this->last_result[] = (object) array(
							'id'                => $this->item->id,
							'youtube_id'        => $alias,
							'__fl_legacy_valid' => null === $alias ? null : (int) ! in_array( strtolower( trim( $alias ) ), array( '', '0', 'null', 'undefined' ), true ),
						);
					}
					return count( $this->last_result );
				}
			);
		}
		if ( str_starts_with( $query, 'SELECT id, item_id, source_type, source_value, version_role' ) || str_starts_with( $query, 'SELECT id, youtube_id FROM ' ) ) {
			$this->youtube_queries[] = $query;
			$label                   = str_starts_with( $query, 'SELECT id, youtube_id FROM ' ) ? 'readback' : ( str_contains( $query, 'CAST(source_value AS BINARY)' ) ? 'counterpart' : ( str_contains( $query, 'version_role IN' ) ? 'projection' : 'detach' ) );
			$normal                  = function () use ( $query, $label ) {
				$this->last_result = array();
				preg_match( '/(?:WHERE )?item_id = (\d+)|WHERE id = (\d+)/', $query, $item_match );
				$item_id = (int) ( $item_match[1] ? $item_match[1] : ( $item_match[2] ?? 0 ) );
				if ( 'readback' === $label ) {
					if ( $this->item && $item_id === (int) $this->item->id ) {
						$this->last_result[] = (object) array(
							'id'         => $this->item->id,
							'youtube_id' => $this->item->youtube_id ?? null,
						);
					}
					return count( $this->last_result );
				}
				preg_match( "/source_value = '([^']*)'/", $query, $source_match );
				preg_match( "/CAST\('([^']*)' AS BINARY\)/", $query, $counterpart_match );
				foreach ( $this->versions as $row ) {
					if ( (int) ( $row->item_id ?? 0 ) !== $item_id || 'youtube' !== ( $row->source_type ?? null ) ) {
						continue;
					}
					if ( 'detach' === $label ) {
						if ( 'main' !== ( $row->version_role ?? null ) || ( $source_match[1] ?? null ) !== ( $row->source_value ?? null ) ) {
							continue;
						}
					} elseif ( ! in_array( $row->version_role ?? null, array( 'main', 'dub' ), true ) || 'ready' !== ( $row->readiness_status ?? null ) || ! is_string( $row->source_value ?? null ) || in_array( strtolower( $row->source_value ), array( '', '0', 'null', 'undefined' ), true ) ) {
						continue;
					}
					if ( 'counterpart' === $label && ( $counterpart_match[1] ?? null ) !== $row->source_value ) {
						continue;
					}
					$this->last_result[] = clone $row;
				}
				if ( in_array( $label, array( 'projection', 'counterpart' ), true ) ) {
					usort(
						$this->last_result,
						static function ( $a, $b ) {
							$primary_order = (int) ( $b->is_primary ?? 0 ) <=> (int) ( $a->is_primary ?? 0 );
							return $primary_order ? $primary_order : ( (int) $a->id <=> (int) $b->id );
						}
					);
					$this->last_result = array_slice( $this->last_result, 0, 1 );
				}
				return count( $this->last_result );
			};
			return $this->youtube_fault( $label, $normal );
		}
		if ( str_starts_with( $query, 'UPDATE wp_free_library_items SET thumbnail_path = ' ) ) {
			preg_match( '/WHERE id = ([0-9]+)$/D', $query, $target );
			$data = array();
			preg_match_all( "/(thumbnail_path|og_image_path|thumbnail_gdrive_id|extra_data) = '((?:\\\\.|[^'])*)'/", $query, $strings, PREG_SET_ORDER );
			foreach ( $strings as $field ) {
				$data[ $field[1] ] = stripslashes( $field[2] );
			}
			return $this->update( 'wp_free_library_items', $data, array( 'id' => (int) $target[1] ) );
		}
		if ( preg_match( '/^SAVEPOINT free_library_command_guard_[a-f0-9]{32}$/D', $query ) ) {
			++$this->cover_probe_count;
			if ( $this->cover_probe_unknown_at === $this->cover_probe_count ) {
				$this->cover_probe_mode = 'unavailable';
			}
			if ( 'throw' === $this->cover_probe_mode ) {
				throw new RuntimeException( 'sensitive transaction probe diagnostic' );
			}
			if ( 'unavailable' === $this->cover_probe_mode ) {
				return false;
			}
			if ( $this->cover_probe_drift_at === $this->cover_probe_count ) {
				$this->transaction_item = $this->item ? clone $this->item : false;
			}
		}
		if ( str_starts_with( $query, 'SAVEPOINT ' ) ) {
			if ( null !== $this->transaction_item ) {
				$this->relationship_savepoints[ substr( $query, strlen( 'SAVEPOINT ' ) ) ] = array(
					'item'    => $this->item ? clone $this->item : false,
					'authors' => $this->prepared_author_rows,
				);
			}
			return 1;
		}
		if ( str_starts_with( $query, 'RELEASE SAVEPOINT ' ) ) {
			$name = substr( $query, strlen( 'RELEASE SAVEPOINT ' ) );
			if ( ! array_key_exists( $name, $this->relationship_savepoints ) ) {
				$this->last_error = 'fixture savepoint absent in autocommit';
				return false;
			}
			unset( $this->relationship_savepoints[ $name ] );
			return 1;
		}
		if ( str_starts_with( $query, 'ROLLBACK TO SAVEPOINT ' ) ) {
			$savepoint                  = $this->relationship_savepoints[ substr( $query, strlen( 'ROLLBACK TO SAVEPOINT ' ) ) ];
			$this->item                 = clone $savepoint['item'];
			$this->prepared_author_rows = $savepoint['authors'];
			return 1;
		}
		if ( in_array( $query, array( 'START TRANSACTION', 'ROLLBACK', 'ROLLBACK AND NO CHAIN NO RELEASE', 'COMMIT', 'COMMIT AND NO CHAIN NO RELEASE' ), true ) ) {
			$this->ownership_controls[] = $query;
		}
		if ( 'START TRANSACTION' === $query ) {
			return $this->cover_fault(
				'start',
				function () {
					$this->transaction_item     = $this->item ? clone $this->item : false;
					$this->transaction_versions = $this->versions;
					$this->transaction_authors  = $this->prepared_author_rows;
					return 0;
				}
			);
		}
		if ( ( 'ROLLBACK' === $query || 'ROLLBACK AND NO CHAIN NO RELEASE' === $query ) && $this->throw_rollback ) {
			throw new RuntimeException( 'sensitive rollback diagnostic' );
		}
		if ( 'ROLLBACK' === $query || 'ROLLBACK AND NO CHAIN NO RELEASE' === $query ) {
			return $this->cover_fault(
				'rollback',
				function () {
					if ( null !== $this->transaction_item ) {
						$this->item = $this->transaction_item ? clone $this->transaction_item : null;
					}
					$this->transaction_item = null;
					if ( null !== $this->transaction_versions ) {
						$this->versions = $this->transaction_versions;
					}
					$this->transaction_versions = null;
					if ( null !== $this->transaction_authors ) {
						$this->prepared_author_rows = $this->transaction_authors;
					}
					$this->transaction_authors = null;
					return 0;
				}
			);
		}
		if ( 'COMMIT' === $query || 'COMMIT AND NO CHAIN NO RELEASE' === $query ) {
			if ( $this->fail_commit ) {
				return false;
			}
			return $this->cover_fault(
				'commit',
				function () {
					$this->transaction_item     = null;
					$this->transaction_versions = null;
					$this->transaction_authors  = null;
					return 0;
				}
			);
		}
		throw new RuntimeException( 'Unsupported fixture query.' );
	}

	/**
	 * Apply one deterministic cover fault, optionally after its real fixture effect.
	 *
	 * @param string   $label Fixed boundary label.
	 * @param callable $normal Healthy synthetic operation.
	 * @return mixed Fixed fault result.
	 * @throws RuntimeException For a selected synthetic throw.
	 */
	public function cover_fault( $label, $normal ) {
		$mode = $this->cover_faults[ $label ] ?? '';
		if ( '' === $mode ) {
			return $normal();
		}
		if ( 'marker-nonce' === $mode ) {
			$row = $normal();
			preg_match( '/cover-([a-f0-9]{32})/', $GLOBALS['visibility_copy_reference'], $nonce_match );
			if ( is_object( $row ) && isset( $nonce_match[1] ) ) {
				$row->thumbnail_gdrive_id = 'legacy-' . $nonce_match[1];
			}
			return $row;
		}
		if ( 'suppression-uncertain' === $mode ) {
			$this->suppression_restore_pending = true;
			return $normal();
		}
		if ( str_starts_with( $mode, 'applied-' ) ) {
			$normal();
			$mode = substr( $mode, 8 );
		}
		if ( 'throw' === $mode ) {
			throw new RuntimeException( 'Fixed sensitive cover diagnostic.' );
		}
		if ( 'false' === $mode ) {
			return false;
		}
		if ( 'idle' === $mode ) {
			$normal();
			$this->transaction_item     = null;
			$this->transaction_versions = null;
			$this->transaction_authors  = null;
			return false;
		}
		if ( 'unknown' === $mode ) {
			$normal();
			$this->cover_probe_mode = 'unavailable';
			return false;
		}
		if ( 'diagnostic' === $mode ) {
			$result           = $normal();
			$this->last_error = 'Fixed sensitive cover diagnostic.';
			return $result;
		}
		if ( 'malformed' === $mode ) {
			return '0';
		}
		if ( 'empty' === $mode ) {
			return '';
		}
		if ( 'nonstring' === $mode ) {
			return array();
		}
		if ( 'null' === $mode ) {
			return null;
		}
		if ( 'row-malformed' === $mode ) {
			return (object) array( 'thumbnail_path' => 12 );
		}
		if ( 'mismatch' === $mode ) {
			$row                = $normal();
			$row->og_image_path = 'unrelated-reference';
			return $row;
		}
		if ( 'wrong-identity' === $mode || 'overflow-identity' === $mode || 'missing-id' === $mode || 'missing-thumbnail-path' === $mode || 'missing-og-path' === $mode || 'bad-optional-marker' === $mode || 'numeric-strings' === $mode || 'extra-mismatch' === $mode || 'bad-path-type' === $mode || 'array-row' === $mode || 'missing-extra' === $mode || 'bad-extra' === $mode ) {
			$row = $normal();
			if ( 'wrong-identity' === $mode ) {
				$row->id = 502;
			}
			if ( 'overflow-identity' === $mode ) {
				$row->id = (string) PHP_INT_MAX . '0';
			}
			if ( 'missing-id' === $mode ) {
				unset( $row->id );
			}
			if ( 'missing-thumbnail-path' === $mode ) {
				unset( $row->thumbnail_path );
			}
			if ( 'missing-og-path' === $mode ) {
				unset( $row->og_image_path );
			}
			if ( 'bad-optional-marker' === $mode ) {
				$row->thumbnail_gdrive_id = 12;
			}
			if ( 'numeric-strings' === $mode ) {
				$row->id = (string) $row->id;
			}
			if ( 'extra-mismatch' === $mode ) {
				$row->extra_data = '{}';
			}
			if ( 'bad-path-type' === $mode ) {
				$row->thumbnail_path = false;
			}
			if ( 'missing-extra' === $mode ) {
				unset( $row->extra_data );
			}
			if ( 'bad-extra' === $mode ) {
				$row->extra_data = array();
			}
			return 'array-row' === $mode ? (array) $row : $row;
		}
		if ( 'diagnostic-nonstring' === $mode ) {
			$result           = $normal();
			$this->last_error = false;
			return $result;
		}
		if ( 'negative' === $mode || 'multiple' === $mode || 'boolean' === $mode ) {
			$normal();
			return 'negative' === $mode ? -1 : ( 'multiple' === $mode ? 2 : true );
		}
		if ( 'active' === $mode || 'zero-mismatch' === $mode ) {
			return 0;
		}
		if ( 'stage-stale' === $mode ) {
			return array( 990 );
		}
		if ( 'stage-empty' === $mode ) {
			return array();
		}
		if ( 'stage-duplicate' === $mode ) {
			return array( 801, 801 );
		}
		if ( 'stage-string' === $mode ) {
			return array( '801' );
		}
		if ( 'stage-error' === $mode ) {
			return new WP_Error( 'fixed_stage_refusal', 'Fixed stage refusal.', array( 'status' => 503 ) );
		}
		$result = $normal();
		return 'zero' === $mode ? 0 : $result;
	}

    public function youtube_fault( $label, $normal ) {
        if ( empty( $this->youtube_faults[ $label ] ) ) return $normal();
        $fault = array_shift( $this->youtube_faults[ $label ] );
        if ( is_callable( $fault ) ) return $fault( $this, $normal );
        if ( 'throw' === $fault ) throw new RuntimeException( 'private provider/SQL diagnostic' );
        if ( 'error' === $fault ) { $result = $normal(); $this->last_error = 'private provider/SQL diagnostic'; return $result; }
        return $fault;
    }

	/**
	 * Check item writes against the selected schema with retired columns absent.
	 *
	 * @param string $table Synthetic table.
	 * @param array  $data Item write payload.
	 * @return bool Whether a retired root column was submitted to the missing schema.
	 */
	private function writes_absent_root_source_column( $table, $data ) {
		if ( ! $this->root_source_columns_absent || 'wp_free_library_items' !== $table ) {
			return false;
		}

		foreach ( visibility_retired_root_source_columns() as $column ) {
			if ( array_key_exists( $column, $data ) ) {
				return true;
			}
		}

		return false;
	}

	public function insert( $table, $data, $formats = array() ) {
		unset( $formats );
		if ( 'wp_free_library_items' === $table ) {
			$this->insert_calls++;
            $this->youtube_insert_payloads[] = $data;
			$this->item_insert_payloads[]    = $data;
			if ( $this->writes_absent_root_source_column( $table, $data ) ) {
				$this->last_error = 'Synthetic item schema omits root source columns.';
				return false;
			}
			if ( 'throw' === $this->insert_mode ) throw new RuntimeException( 'sensitive insert diagnostic' );
			if ( 'false' === $this->insert_mode ) return false;
			if ( 'zero' === $this->insert_mode ) return 0;
			$this->insert_id = $this->insert_id_after_insert;
			$this->item = (object) array_merge( $data, array( 'id' => $this->insert_id, 'item_author' => null, 'youtube_id' => null ) );
			if ( 'false_applied' === $this->insert_mode ) {
				return false;
			}
			if ( 'throw_applied' === $this->insert_mode ) {
				throw new RuntimeException( 'sensitive insert diagnostic' );
			}
			if ( 'last_error' === $this->insert_mode ) $this->last_error = 'sensitive insert diagnostic';
			if ( 'malformed_result' === $this->insert_mode ) return '1';
		} elseif ( 'wp_free_library_authors' === $table ) {
			++$this->prepared_author_insert_calls;
			$author_id                                = $this->next_prepared_author_id++;
			$this->prepared_author_last_id            = $author_id;
			$this->prepared_author_rows[ $author_id ] = array_merge( $data, array( 'id' => $author_id ) );
		} elseif ( preg_match( '/_(?:term|item_author|collection)_relationships$/', (string) $table ) ) {
			$this->relationship_mutations[] = array( 'insert', $table, $data );
			if ( 'wp_free_library_item_author_relationships' === $table && $this->author_relationship_insert_fault ) {
				$this->last_error = 'Fixture author relationship INSERT failure.';
				return false;
			}
			if ( 'wp_free_library_term_relationships' === $table && isset( $data['item_id'], $data['term_id'] ) ) {
				$item_id  = (int) $data['item_id'];
				$term_id  = (int) $data['term_id'];
				$existing = $this->item_term_relationships[ $item_id ] ?? array();
				if ( ! in_array( $term_id, $existing, true ) ) {
					$existing[] = $term_id;
				}
				$this->item_term_relationships[ $item_id ] = $existing;
			}
		}
		return 1;
	}

	public function delete( $table, $where, $where_formats = array() ) {
		$this->delete_calls[] = array( 'table' => $table, 'where' => $where, 'where_formats' => $where_formats );
		if ( preg_match( '/_(?:term|item_author|collection)_relationships$/', (string) $table ) ) {
			$this->relationship_mutations[] = array( 'delete', $table, $where );
			if ( 'wp_free_library_term_relationships' === $table && isset( $where['item_id'] ) ) {
				$item_id = (int) $where['item_id'];
				if ( array_key_exists( 'term_id', $where ) ) {
					$term_id = (int) $where['term_id'];
					$this->item_term_relationships[ $item_id ] = array_values( array_filter( $this->item_term_relationships[ $item_id ] ?? array(), static function ( $current ) use ( $term_id ) { return (int) $current !== $term_id; } ) );
				} else {
					$this->item_term_relationships[ $item_id ] = array();
				}
			}
		}
		return 1;
	}

	/**
	 * Apply selected synthetic item writes.
	 *
	 * @param string $table Synthetic table.
	 * @param array  $data Column values.
	 * @param array  $where Item criteria.
	 * @param array  $formats Unused formats.
	 * @param array  $where_formats Unused criteria formats.
	 * @return mixed Fixed write result or selected failure.
	 * @throws RuntimeException Selected write failure.
	 */
	public function update( $table, $data, $where, $formats = array(), $where_formats = array() ) {
		if ( $this->writes_absent_root_source_column( $table, $data ) ) {
			$this->last_error = 'Synthetic item schema omits root source columns.';
			return false;
		}

		if ( array( 'post_to_activity' => 0 ) === $data ) {
			$GLOBALS['visibility_followup_events'][] = 'marker';
			if ( ! empty( $GLOBALS['visibility_marker_throw'] ) ) {
				throw new RuntimeException( 'Fixed activity marker failure.' );
			}
		}

		if ( array( 'youtube_id' ) === array_keys( $data ) ) {
			return $this->youtube_fault(
				'write',
				function () use ( $data, $where ) {
					$this->updates[] = array(
						'data'  => $data,
						'where' => $where,
					);
					if ( ! $this->item || (int) $this->item->id !== (int) $where['id'] ) {
						return 0;
					}
					$same                   = ( $this->item->youtube_id ?? null ) === $data['youtube_id'];
					$this->item->youtube_id = $data['youtube_id'];
					return $same ? 0 : 1;
				}
			);
		}
		if ( array_key_exists( 'content_revision', $data ) && null !== $this->before_item_update ) {
			$before_item_update       = $this->before_item_update;
			$this->before_item_update = null;
			$before_item_update( $this );
		}
		unset( $table, $formats, $where_formats );
		$this->updates[] = array(
			'data'  => $data,
			'where' => $where,
		);
		if ( array_key_exists( 'og_image_path', $data ) && isset( $this->cover_faults['update'] ) ) {
			return $this->cover_fault(
				'update',
				function () use ( $data ) {
					foreach ( $data as $field => $value ) {
						$this->item->{$field} = $value;
					}
					return 1;
				}
			);
		}
		if ( $this->fail_cover_update && array_key_exists( 'og_image_path', $data ) ) {
			return false;
		}
		if ( $this->fail_item_update && array_key_exists( 'content_revision', $data ) ) {
			return false;
		}
		if ( $this->zero_item_update && array_key_exists( 'content_revision', $data ) ) {
			return 0;
		}
		if ( 'false' === $this->item_update_mode && array_key_exists( 'content_revision', $data ) ) {
			return false;
		}
		if ( 'zero' === $this->item_update_mode && array_key_exists( 'content_revision', $data ) ) {
			return 0;
		}
		if ( 'throw' === $this->item_update_mode && array_key_exists( 'content_revision', $data ) ) {
			throw new RuntimeException( 'sensitive update diagnostic' );
		}
		if ( array_key_exists( 'content_revision', $data ) && is_array( $this->pdf_marker_drift ) ) {
			foreach ( $this->pdf_marker_drift as $field => $value ) {
				$this->item->{$field} = $value;
			}
			$this->pdf_marker_drift = null;
		}
		foreach ( $data as $field => $value ) {
			$this->item->{$field} = $value;
		}
		if ( 'false_applied' === $this->item_update_mode && array_key_exists( 'content_revision', $data ) ) {
			return false;
		}
		if ( 'throw_applied' === $this->item_update_mode && array_key_exists( 'content_revision', $data ) ) {
			throw new RuntimeException( 'sensitive update diagnostic' );
		}
		if ( 'last_error' === $this->item_update_mode && array_key_exists( 'content_revision', $data ) ) {
			$this->last_error = 'sensitive update diagnostic';
		}
		if ( 'malformed_result' === $this->item_update_mode && array_key_exists( 'content_revision', $data ) ) {
			return '1';
		}
		return 1;
	}
}

final class Free_Library_Structure_Service {
	/**
	 * Throw only at the selected post-primary structure stage.
	 *
	 * @throws RuntimeException Selected private fixture fault.
	 */
	public function update_structure() {
		++$GLOBALS['visibility_structure_calls'];
		if ( ! empty( $GLOBALS['visibility_structure_throw'] ) ) {
			throw new RuntimeException( 'private structure fixture detail' );
		}
		return true;
	}
}

final class Free_Library_Media_Service {
	/**
	 * Record deletion preflight without exercising unrelated media logic.
	 *
	 * @return true Successful fixture admission.
	 */
	public function assert_versions_deletable() {
		++$GLOBALS['visibility_delete_preflight_calls'];
		return true;
	}
	public function assert_private_version_claims_safe( $item_id, $versions ) {
		global $wpdb;
		foreach ( (array) $versions as $version ) {
			$version_id = (int) ( $version['id'] ?? 0 );
			if ( $version_id < 1 ) continue;
			$existing = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM wp_free_library_item_versions WHERE id = %d', $version_id ) );
			if ( ! $existing ) continue;
			if ( (int) ( $existing->item_id ?? 0 ) > 0 && (int) $existing->item_id !== (int) $item_id ) {
				return new WP_Error( 'rest_forbidden_version_reference', 'This media version belongs to another item.', array( 'status' => 403 ) );
			}
			if ( 0 === (int) ( $existing->item_id ?? 0 ) && (int) ( $existing->author_id ?? 0 ) !== get_current_user_id() ) {
				return new WP_Error( 'rest_forbidden_staged_version', 'You do not have permission to claim this staged file.', array( 'status' => 403 ) );
			}
			$safe = Free_Library_Media_Storage_Migration::assert_version_private_storage_safe( $existing );
			if ( is_wp_error( $safe ) ) return $safe;
		}
		return true;
	}
	/**
	 * Apply one optional synthetic media mutation at the real writer's media stage.
	 *
	 * @param int   $item_id Owning synthetic item.
	 * @param array $versions Supplied canonical version inputs.
	 * @return mixed Selected fixture outcome.
	 */
	public function save_versions( $item_id = 0, $versions = array() ) {
		++$GLOBALS['visibility_save_versions_calls'];
		if ( is_callable( $GLOBALS['visibility_media_save_before_result'] ?? null ) ) {
			$GLOBALS['visibility_media_save_before_result']( $item_id, $versions );
		}
		if ( true === $GLOBALS['visibility_media_result'] && is_callable( $GLOBALS['visibility_media_save_effect'] ?? null ) ) {
			$GLOBALS['visibility_media_save_effect']( $item_id, $versions );
		}
		return $GLOBALS['visibility_media_result'];
	}
    public function delete_versions( $ids, $item_id = 0 ) {
        $GLOBALS['visibility_media_deletions'][] = array( $ids, $item_id );
        $result = array_key_exists( 'visibility_delete_media_result', $GLOBALS ) ? $GLOBALS['visibility_delete_media_result'] : true;
        if ( true === $result && empty( $GLOBALS['visibility_retain_deleted_rows'] ) ) {
            $GLOBALS['wpdb']->versions = array_values( array_filter( $GLOBALS['wpdb']->versions, static function( $row ) use ( $ids, $item_id ) { return (int) $row->item_id !== (int) $item_id || ! in_array( (int) $row->id, $ids, true ); } ) );
        }
        return $result;
    }
	public function resolve_item_folder() { $GLOBALS['visibility_folder_calls'] = ( $GLOBALS['visibility_folder_calls'] ?? 0 ) + 1; return null; }
	/**
	 * Record staging and return one finite cleanup identifier.
	 *
	 * @return int[] Staged fixture identifiers.
	 */
	public function stage_managed_attachment_deletions() {
		++$GLOBALS['visibility_cleanup_queue_calls'];
		return $GLOBALS['wpdb']->cover_fault(
			'stage',
			static function () {
				foreach ( $GLOBALS['wpdb']->versions as $version ) {
					if ( 801 === (int) $version->id ) {
						return array( 801 );
					}
				}
				$GLOBALS['wpdb']->versions[] = (object) array(
					'id'               => 801,
					'item_id'          => 0,
					'source_type'      => 'media_library_id',
					'source_value'     => '61',
					'readiness_status' => 'pending_delete',
				);
				return array( 801 );
			}
		);
	}

	/**
	 * Record the post-commit cleanup dispatch.
	 *
	 * @return true Successful fixture cleanup.
	 */
	public function finalize_pending_deletions() {
		++$GLOBALS['visibility_cleanup_finalize_calls'];
		if ( ! empty( $GLOBALS['visibility_finalize_throw'] ) ) {
			throw new RuntimeException( 'Fixed attachment cleanup failure.' );
		}
		return true;
	}
}

final class Free_Library_Taxonomy_Service {
}

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound -- Coordinated WordPress doubles share this fixture process.
/**
 * Model by-name author preparation and a selected post-insert photo outcome.
 */
final class Free_Library_Author_Service {
	// phpcs:enable Generic.Files.OneObjectStructurePerFile.MultipleFound
	/**
	 * Nobody in these cases shares a name or is known by another.
	 *
	 * @return array{id:int,alias:bool}
	 */
	public function resolve_name( string $name, int $network_user_id = 0, bool $oldest = false ) {
		return array( 'id' => 0, 'alias' => false );
	}

	/**
	 * Insert one synthetic profile before returning or throwing at the photo tail.
	 *
	 * @param array $data Validated by-name author data.
	 * @return array|WP_Error Healthy author identity or selected photo error.
	 * @throws RuntimeException Selected private profile-tail failure.
	 */
	public function save_author_details( $data ) {
		++$GLOBALS['visibility_author_service_calls'];
		$GLOBALS['visibility_author_service_payloads'][] = $data;

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- This modeled profile INSERT targets the fixture database double.
		$inserted = $wpdb->insert( 'wp_free_library_authors', $data );
		if ( false === $inserted ) {
			return new WP_Error( 'fixture_author_profile_insert_failed', 'The fixture author profile could not be inserted.', array( 'status' => 500 ) );
		}

		$author_id = $wpdb->prepared_author_last_id;
		if ( 'photo_error' === $GLOBALS['visibility_author_fault'] ) {
			return new WP_Error(
				'author_photo_failed',
				'The selected author photo could not be saved.',
				array(
					'status' => 422,
					'field'  => 'photo',
				)
			);
		}
		if ( 'photo_error_child' === $GLOBALS['visibility_author_fault'] ) {
			return new WP_Error(
				'author_photo_failed',
				'The selected author photo could not be saved.',
				array(
					'status'       => 422,
					'field'        => 'photo',
					'item_id'      => 777,
					'family_value' => 'preserved-child-identity',
				)
			);
		}
		if ( 'throw' === $GLOBALS['visibility_author_fault'] ) {
			throw new RuntimeException( 'private author profile tail detail' );
		}

		return array( 'id' => $author_id );
	}
}
final class Free_Library_Localization_Service {
	public function get_source_hash( $item ) { return sha1( wp_json_encode( $item ) ); }
	/**
	 * Record a stale-marker request and return the configured fixture result.
	 *
	 * @return int|WP_Error Configured stale-marker result.
	 */
	public function mark_item_localizations_stale() {
		++$GLOBALS['visibility_localization_stale_calls'];
		return $GLOBALS['visibility_localization_stale_result'];
	}
	/**
	 * Record a stored item source hash and return the configured fixture result.
	 *
	 * @param array $item Item as stored.
	 * @return mixed Configured stored-hash result.
	 */
	public function write_item_source_hash( $item ) {
		unset( $item );
		++$GLOBALS['visibility_localization_hash_calls'];
		return $GLOBALS['visibility_localization_hash_result'];
	}
}

/** Optional collage stand-in records independent dispatch without asset work. */
// phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound, Squiz.Commenting.ClassComment.Missing -- This documented standalone fixture requires separate synthetic collaborator classes.
final class Free_Library_Periodical_Cover_Collage {
	/** Keep the fixture's existing cover preparation outside the fault scope. */
	public static function cover_claim_changed() {
		return false; }
	/**
	 * Preserve the pre-existing synthetic extra-data preparation.
	 *
	 * @param array       $payload Synthetic input.
	 * @param object|null $previous Previous synthetic item.
	 * @return string|null Existing prepared extra data.
	 */
	public static function prepare_extra_data_json( $payload, $previous ) {
		return isset( $payload['extra_data'] ) ? wp_json_encode( $payload['extra_data'] ) : ( $previous->extra_data ?? null );
	}

	/**
	 * Record one save follow-up and expose bounded faults.
	 *
	 * @return bool|WP_Error Configured follow-up result.
	 * @throws RuntimeException Selected collage failure.
	 */
	public static function after_item_saved() {
		$GLOBALS['visibility_followup_events'][] = 'collage';
		if ( ! empty( $GLOBALS['visibility_collage_throw'] ) ) {
			throw new RuntimeException( 'Fixed collage failure.' );
		}
		return $GLOBALS['visibility_collage_result'] ?? true;
	}
}

final class Free_Library_Cover_Derivatives {
	/**
	 * Build the synthetic tuple or throw at the fixed precommit boundary.
	 *
	 * @param string $path Synthetic copied reference.
	 * @return array Fixed fallback tuple.
	 * @throws RuntimeException Selected precommit failure.
	 */
	public static function build_fallback_paths( $path ) {
		if ( ! empty( $GLOBALS['visibility_fallback_throw'] ) ) {
			throw new RuntimeException( 'Fixed precommit failure.' );
		}
		return array(
			'thumbnail_path' => $path,
			'og_image_path'  => $path,
		);
	}
	/**
	 * Record derivative queueing without rendering any asset.
	 *
	 * @return true Successful fixture dispatch.
	 * @throws RuntimeException Selected postcommit failure.
	 */
	public static function queue_item_cover() {
		++$GLOBALS['visibility_cover_queue_calls'];
		if ( ! empty( $GLOBALS['visibility_queue_throw'] ) ) {
			throw new RuntimeException( 'Fixed postcommit failure.' );
		}
		return true;
	}
}

final class Free_Library_LMS_Authoring_Adapter {
	/**
	 * Recorded finite authoring operation calls.
	 *
	 * @var list<array{0:string,1:int}>
	 */
	public static $calls = array();

	/**
	 * Return the configured finite operation envelope.
	 *
	 * @param string $action Requested operation.
	 * @param int    $user_id Explicit principal.
	 * @return array<string,mixed> Exact contract envelope.
	 */
	public static function authorize_library_operation( $action, $user_id = null ) {
		self::$calls[] = array( (string) $action, (int) $user_id );
		if ( in_array( (string) $action, $GLOBALS['visibility_lms_allowed_actions'] ?? array(), true ) ) {
			return array(
				'decision'         => 'allow',
				'reason'           => 'legacy_global_lms_authoring',
				'action'           => (string) $action,
				'contract_version' => 1,
				'source'           => 'gateway',
			);
		}
		return array(
			'decision'         => 'deny',
			'reason'           => 'policy_denied',
			'action'           => (string) $action,
			'contract_version' => 1,
			'source'           => 'gateway',
		);
	}
}

function visibility_containment_item( $kind, $visibility = 'public' ) {
	$extra = null;
	$lms_mode = 0;
	if ( 'linked' === $kind ) {
		$lms_mode = 1;
		$extra = wp_json_encode( array( 'lms_course_id' => 501, 'lms_sync_mode' => 'linked' ) );
	} elseif ( 'owned' === $kind ) {
		$lms_mode = 1;
		$extra = wp_json_encode( array( 'lms_course_id' => 501, 'lms_sync_mode' => 'owned' ) );
	} elseif ( 'missing_mode' === $kind ) {
		$lms_mode = 1;
		$extra = wp_json_encode( array( 'lms_course_id' => 501 ) );
	} elseif ( 'ambiguous' === $kind ) {
		$lms_mode = 1;
		$extra = wp_json_encode( array( 'lms_course_id' => 501, 'lms_sync_mode' => 'foreign' ) );
	}

	return (object) array(
		'id'                  => 501,
		'parent_id'           => 0,
		'lms_mode'            => $lms_mode,
		'extra_data'          => $extra,
		'author_id'           => 7,
		'status'              => 'publish',
		'visibility'          => $visibility,
		'access_level'        => 'default',
		'sharing_token'       => 'visibility-test-token',
		'post_to_activity'    => 0,
		'is_recommendation'   => 0,
		'is_unlisted'         => 0,
		'title'               => 'Visibility test item',
		'description'         => 'Metadata only',
		'content_revision'    => 4,
		'thumbnail_id'        => 0,
		'thumbnail_gdrive_id' => '',
		'thumbnail_path'      => '',
		'og_thumbnail_id'     => 0,
		'og_image_path'       => '',
		'youtube_id'          => null,
		'source_type'         => null,
		'source_value'        => null,
		'subtitle_source_type' => null,
		'subtitle_source_value' => null,
		'subtitle_language'   => null,
		'is_encrypted'        => 0,
		'original_filename'   => null,
		'date_display'        => '2024',
		'date_start'          => '2024-01-01 00:00:00',
		'language_code'       => 'en',
	);
}

function visibility_containment_assert( $condition, $message ) {
	if ( $condition ) return;
	fwrite( STDERR, "FAIL: {$message}\n" );
	exit( 1 );
}

function visibility_containment_error_is( $value, $code ) {
	return $value instanceof WP_Error && $code === $value->get_error_code();
}

/**
 * Build exact expected recovery fields for a known failed save outcome.
 *
 * @param array    $original_data Original and already-added uncertainty fields.
 * @param int|null $recovery_item_id Known root item ID, or null when unproved.
 * @param string   $failed_step Fixed required save family.
 * @return array Exact expected error data.
 */
function visibility_expected_recovery_data( $original_data, $recovery_item_id, $failed_step ) {
	$recovery_data = array(
		'recovery_item_id' => $recovery_item_id,
		'save_state'       => 'partial_or_unverified',
		'failed_step'      => $failed_step,
	);
	if ( 'authors' === $failed_step && ! array_key_exists( 'item_id', $original_data ) ) {
		$recovery_data['item_id'] = $recovery_item_id;
	}

	return array_merge( $original_data, $recovery_data );
}

/**
 * Count item UPDATE attempts that contain the primary revision write.
 *
 * @param array $updates Synthetic database UPDATE attempts.
 * @return int Primary update attempt count.
 */
function visibility_primary_update_count( $updates ) {
	$count = 0;
	foreach ( $updates as $update ) {
		if ( isset( $update['data'] ) && is_array( $update['data'] ) && array_key_exists( 'content_revision', $update['data'] ) ) {
			++$count;
		}
	}

	return $count;
}

/**
 * Reset only the existing synthetic primary-write host.
 *
 * @param object|null $item Synthetic current item.
 * @return void
 */
function visibility_reset_primary_write_case( $item = null ) {
	Free_Library_Sharing_Token::$tokens = array();
	$GLOBALS['visibility_token_calls']  = 0;
	$db                                = $GLOBALS['wpdb'];
	$db->reset_suppression_state();
	$db->item                          = $item;
	$db->insert_id                     = 0;
	$db->prepared_author_rows             = array();
	$db->author_id_queries                = array();
	$db->next_prepared_author_id          = 9001;
	$db->prepared_author_last_id          = 0;
	$db->prepared_author_insert_calls     = 0;
	$db->author_relationship_insert_fault = false;
	$db->last_error                    = '';
	$db->last_result                   = array();
	$db->youtube_faults                = array();
	$db->youtube_queries               = array();
	$db->youtube_column_present           = true;
	$db->youtube_insert_payloads          = array();
	$db->item_insert_payloads             = array();
	$db->updates                          = array();
	$db->before_item_update               = null;
	$db->row_queries                      = array();
	$db->delete_calls                     = array();
	$db->relationship_mutations           = array();
	$db->term_taxonomies                  = array();
	$db->item_term_relationships          = array();
	$db->transaction_item                 = null;
	$db->transaction_authors              = null;
	$db->item_read_mode                = '';
	$db->pdf_marker_drift                 = null;
	$db->metadata_read_mode            = '';
	$db->failed_activity_read_mode        = '';
	$db->failed_activity_queries          = array();
	$db->item_update_mode              = '';
	$db->insert_mode                   = '';
	$db->insert_id_after_insert        = 501;
	$db->slug_read_mode                = '';
	$db->slug_responses                = array();
	$db->slug_queries                  = array();
	$db->insert_calls                  = 0;
	$db->root_source_columns_absent    = false;
	$db->fail_item_update              = false;
	$db->zero_item_update              = false;
	$db->fail_cover_update             = false;
	$db->fail_commit                   = false;
	$db->throw_rollback                = false;
	$db->cover_probe_mode              = '';
	$db->cover_probe_count             = 0;
	$db->cover_probe_drift_at          = 0;
	$db->cover_path_after_storage_lock = null;

	$db->transaction_versions                     = null;
	$db->cover_faults                             = array();
	$db->common_cover_prepared                    = array();
	$db->pdf_current_read_primary_write_counts    = array();
	$db->reference_family                         = '';
	$db->reference_payload                        = '';
	$db->reference_mode                           = '';
	$db->reference_queries                        = array();
	$db->copy_queue_raw                           = null;
	$db->cover_probe_unknown_at                   = 0;
	$GLOBALS['visibility_owned_deletes']          = 0;
	$GLOBALS['visibility_owned_delete_attempts']  = 0;
	$GLOBALS['visibility_ownership_releases']     = 0;
	$GLOBALS['visibility_copy_reference']         = '';
	$GLOBALS['visibility_copy_path']              = '';
	$GLOBALS['visibility_copy_handle']            = null;
	$GLOBALS['visibility_copy_fault']             = '';
	$GLOBALS['visibility_copy_rename']            = false;
	$GLOBALS['visibility_copy_hook']              = null;
	$GLOBALS['visibility_fallback_throw']         = false;
	$GLOBALS['visibility_queue_throw']            = false;
	$GLOBALS['visibility_delete_throw_reference'] = null;
	$GLOBALS['visibility_finalize_throw']         = false;
	$GLOBALS['visibility_subtitle_throw']         = false;
	$GLOBALS['visibility_builder_throw']          = false;
	$GLOBALS['visibility_marker_throw']           = false;
	$GLOBALS['visibility_activity_remove_throw']  = false;
	$GLOBALS['visibility_activity_present']       = false;
	$GLOBALS['visibility_activity_result']        = true;
	$GLOBALS['visibility_collage_throw']          = false;
	$GLOBALS['visibility_collage_result']         = true;
	$GLOBALS['visibility_followup_events']        = array();
	$GLOBALS['visibility_cache_throw']            = false;
	$GLOBALS['visibility_baseline_copy']          = false;
	$GLOBALS['visibility_producer_copy_mode']     = '';
	$GLOBALS['visibility_attachment_type']        = 'attachment';
	$GLOBALS['visibility_attachment_owner']       = 7;
	$GLOBALS['visibility_attachment_principal']   = 7;

	$db->ownership_controls                          = array();
	$GLOBALS['visibility_attachment_calls']          = array();
	$GLOBALS['visibility_attachment_path']           = '';
	$GLOBALS['visibility_delete_preflight_calls']    = 0;
	$GLOBALS['visibility_cleanup_queue_calls']       = 0;
	$GLOBALS['visibility_cleanup_finalize_calls']    = 0;
	$GLOBALS['visibility_cover_queue_calls']         = 0;
	$GLOBALS['visibility_local_calls']               = array();
	$GLOBALS['visibility_save_versions_calls']       = 0;
	$GLOBALS['visibility_cache_bumps']               = 0;
	$GLOBALS['visibility_media_result']              = true;
	$GLOBALS['visibility_media_save_effect']         = null;
	$GLOBALS['visibility_media_deletions']           = array();
	$GLOBALS['visibility_delete_media_result']       = true;
	$GLOBALS['visibility_retain_deleted_rows']       = false;
	$GLOBALS['visibility_localization_stale_calls']  = 0;
	$GLOBALS['visibility_localization_stale_result'] = 1;
	$GLOBALS['visibility_author_service_calls']      = 0;
	$GLOBALS['visibility_author_service_payloads']   = array();
	$GLOBALS['visibility_author_fault']              = 'healthy';
	$GLOBALS['visibility_structure_calls']           = 0;
	$GLOBALS['visibility_structure_throw']           = false;
	$GLOBALS['visibility_media_save_before_result']  = null;
}

/**
 * Invoke the real primary-save wrapper while preserving selected throws.
 *
 * @param object           $writer Writer under test.
 * @param ReflectionMethod $save_logic Primary-save method.
 * @param array            $payload Item payload.
 * @param array|null       $internal_context Exact internal operation context.
 * @return mixed Save result or uncaught fixture exception.
 */
function visibility_run_primary_save_logic( $writer, $save_logic, $payload, $internal_context = null ) {
	try {
		return $save_logic->invoke( $writer, $payload, null, $internal_context );
	} catch ( Throwable $error ) {
		return $error;
	}
}

function visibility_item_save_failed( $value ) {
	return visibility_containment_error_is( $value, 'item_save_failed' )
		&& 500 === (int) ( $value->get_error_data()['status'] ?? 0 )
		&& 'The item could not be saved.' === $value->get_error_message();
}

$GLOBALS['visibility_delete_preflight_calls'] = 0;
$GLOBALS['visibility_cleanup_queue_calls']    = 0;
$GLOBALS['visibility_cleanup_finalize_calls'] = 0;
$GLOBALS['visibility_cover_queue_calls']      = 0;
$GLOBALS['wpdb'] = new Visibility_Containment_DB();
$GLOBALS['visibility_save_versions_calls'] = 0;
$visibility_recovery_ref = 'protected-local://staged-covers/' . hash( 'sha256', 'temp/new-cover.jpg' ) . '.jpg';

require_once dirname( __DIR__ ) . '/free-library/includes/free-library-helpers.php';
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-media-storage-migration.php';
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-item-pdf-cover-service.php';
$visibility_service_options = getopt( '', array( 'service:', 'scratch-root:' ) );
$visibility_service_path    = $visibility_service_options['service'] ?? dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-item-write-service.php';
if ( ! is_string( $visibility_service_path ) || ! str_starts_with( $visibility_service_path, '/' ) || ! is_file( $visibility_service_path ) ) {
	throw new RuntimeException( 'The service option requires an absolute existing PHP file.' );
}
// Preserve the selected source bytes beside this fixture's storage double.
copy( $visibility_service_path, $visibility_test_plugin_dir . 'includes/services/selected-item-writer.php' );
$visibility_sibling_helper = dirname( $visibility_service_path ) . '/class-free-library-item-type-proof.php';
if ( is_file( $visibility_sibling_helper ) ) {
	copy( $visibility_sibling_helper, $visibility_test_plugin_dir . 'includes/services/class-free-library-item-type-proof.php' );
}
// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Standalone PHP fixture requires private disposable files without WordPress filesystem initialization.
chmod( $visibility_test_plugin_dir . 'includes/services/selected-item-writer.php', 0600 );
symlink( dirname( __DIR__ ) . '/free-library/includes/core', $visibility_test_plugin_dir . 'includes/core' );
require_once $visibility_test_plugin_dir . 'includes/services/selected-item-writer.php';

$mcp_server_source        = file_get_contents( dirname( __DIR__ ) . '/free-library/includes/class-free-library-mcp-server.php' );
$mcp_server_route_compact = preg_replace( '/\s+/', '', (string) $mcp_server_source );
visibility_containment_assert( false !== strpos( $mcp_server_route_compact, "operation_with_id('PUT','/items/%d'" ), 'MCP item updates retain the REST PUT item dispatch boundary' );
$item_writer_source  = (string) file_get_contents( dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-item-write-service.php' );
$item_writer_compact = preg_replace( '/\s+/', '', $item_writer_source );
visibility_containment_assert( false === strpos( $item_writer_compact, 'Free_Library_Media_Storage_Migration::reconcile_item' ), 'The item writer contains no implicit media-reconciliation call' );
$policy_require     = "require_once dirname( __DIR__ ) . '/core/class-free-library-policy-service.php';";
$policy_require_pos = strpos( $item_writer_source, $policy_require );
visibility_containment_assert(
	1 === substr_count( $item_writer_source, $policy_require )
	&& false !== $policy_require_pos
	&& false !== strpos( $item_writer_source, 'class Free_Library_Item_Write_Service {' )
	&& $policy_require_pos < strpos( $item_writer_source, 'class Free_Library_Item_Write_Service {' ),
	'The item writer loads the policy service once at file load behind class_exists, not inside its save body'
);

$writer                   = new Free_Library_Item_Write_Service();
$part_extent_alias_fields = array(
	'periodical_volume'      => 'part_detail_1',
	'item_periodical_volume' => 'part_detail_1',
	'periodical_issue'       => 'part_detail_2',
	'item_periodical_issue'  => 'part_detail_2',
	'periodical_pages'       => 'extent',
	'item_periodical_pages'  => 'extent',
	'book_page_count'        => 'extent',
	'item_book_page_count'   => 'extent',
	'volume'                 => 'part_detail_1',
	'issue'                  => 'part_detail_2',
	'pages'                  => 'extent',
);
$retired_alias_inputs     = array(
	'translations'         => null,
	'delete_translations'  => array(),
	'book_language'        => null,
	'item_book_language'   => false,
	'article_journal'      => null,
	'item_article_journal' => '',
	'periodical_issn'      => null,
	'item_periodical_issn' => '',
	'book_isbn'            => null,
	'item_book_isbn'       => '',
	'item_author'          => null,
) + array_fill_keys( array_keys( $part_extent_alias_fields ), null );
foreach ( array( 'create', 'update' ) as $operation ) {
	foreach ( $retired_alias_inputs as $field => $value ) {
		$current_item = 'update' === $operation ? visibility_containment_item( 'standalone', 'public' ) : null;
		visibility_reset_primary_write_case( $current_item );
		$before_title = $current_item ? $current_item->title : null;
		$payload      = array_merge(
			array( 'title' => 'Refused legacy alias' ),
			array( $field => $value )
		);
		if ( isset( $part_extent_alias_fields[ $field ] ) ) {
			$payload[ $part_extent_alias_fields[ $field ] ] = 'Conflicting canonical value';
		}
		if ( in_array( $field, array( 'book_isbn', 'item_book_isbn' ), true ) ) {
			$payload['identifier_1'] = 'Conflicting canonical ISBN';
		}
		if ( in_array( $field, array( 'book_language', 'item_book_language' ), true ) ) {
			$payload['language_code'] = 'pl';
		}
		if ( 'item_author' === $field ) {
			$payload['authors'] = array();
		}
		$result                 = 'create' === $operation
			? $writer->create_item( $payload )
			: $writer->update_item( 501, $payload );
		$is_journal_alias       = in_array( $field, array( 'article_journal', 'item_article_journal' ), true );
		$is_language_alias      = in_array( $field, array( 'book_language', 'item_book_language' ), true );
		$is_part_extent_alias   = array_key_exists( $field, $part_extent_alias_fields );
		$is_issn_alias          = in_array( $field, array( 'periodical_issn', 'item_periodical_issn' ), true );
		$is_isbn_alias          = in_array( $field, array( 'book_isbn', 'item_book_isbn' ), true );
		$is_author_alias        = 'item_author' === $field;
		$expected_error_code    = $is_author_alias
			? 'rest_legacy_author_input'
			: ( $is_language_alias
				? 'rest_legacy_language_input'
				: ( $is_journal_alias
					? 'rest_legacy_journal_input'
					: ( $is_part_extent_alias
						? 'rest_legacy_part_extent_input'
						: ( $is_issn_alias
							? 'rest_legacy_issn_input'
							: ( $is_isbn_alias ? 'rest_legacy_isbn_input' : 'rest_legacy_media_input' ) ) ) ) );
		$expected_error_message = $is_author_alias
			? 'Use authors to supply ordered author relationships.'
			: ( $is_language_alias
				? 'Use language_code for the item language.'
				: ( $is_journal_alias
					? 'Use container_title for the journal title.'
					: ( $is_part_extent_alias
						? 'Use part_detail_1, part_detail_2 and extent for part and page metadata.'
						: ( $is_issn_alias
							? 'Use identifier_1 for ISSN and identifier_2 for DOI.'
							: ( $is_isbn_alias
								? 'Use identifier_1 for ISBN.'
								: 'Use canonical media versions and explicit deletion IDs.' ) ) ) ) );
		visibility_containment_assert(
			visibility_containment_error_is( $result, $expected_error_code )
				&& array(
					'status'     => 400,
					'field_path' => $field,
				) === $result->get_error_data()
				&& $expected_error_message === $result->get_error_message(),
			'Actual direct writer ' . $operation . ' rejects ' . $field . ' with the finite path error'
		);
		visibility_containment_assert(
			0 === $GLOBALS['wpdb']->insert_calls
				&& array() === $GLOBALS['wpdb']->updates
				&& array() === $GLOBALS['wpdb']->delete_calls
				&& array() === $GLOBALS['wpdb']->relationship_mutations
				&& array() === $GLOBALS['wpdb']->ownership_controls
				&& 0 === $GLOBALS['visibility_save_versions_calls']
				&& 0 === $GLOBALS['visibility_delete_preflight_calls']
				&& array() === $GLOBALS['visibility_local_calls']
				&& array() === $GLOBALS['visibility_attachment_calls']
				&& array() === $GLOBALS['visibility_media_deletions']
				&& 0 === $GLOBALS['visibility_cache_bumps']
				&& ( ! $current_item || $before_title === $GLOBALS['wpdb']->item->title ),
			'Actual direct writer ' . $operation . ' refusal for ' . $field . ' precedes item, media, provider, and cache effects'
		);
	}
}

foreach ( array( 'create', 'update' ) as $operation ) {
	$current_item = 'update' === $operation ? visibility_containment_item( 'standalone', 'public' ) : null;
	visibility_reset_primary_write_case( $current_item );
	$payload = array(
		'title'       => 'Refused null author array',
		'item_author' => false,
		'authors'     => null,
	);
	$result  = 'create' === $operation
		? $writer->create_item( $payload )
		: $writer->update_item( 501, $payload );
	visibility_containment_assert(
		visibility_containment_error_is( $result, 'rest_legacy_author_input' )
			&& array(
				'status'     => 400,
				'field_path' => 'item_author',
			) === $result->get_error_data()
			&& 'Use authors to supply ordered author relationships.' === $result->get_error_message(),
		'Actual direct writer ' . $operation . ' rejects item_author before validating a null authors collection'
	);
	visibility_containment_assert(
		0 === $GLOBALS['wpdb']->insert_calls
			&& array() === $GLOBALS['wpdb']->updates
			&& array() === $GLOBALS['wpdb']->delete_calls
			&& array() === $GLOBALS['wpdb']->relationship_mutations
			&& array() === $GLOBALS['wpdb']->ownership_controls
			&& 0 === $GLOBALS['visibility_save_versions_calls']
			&& 0 === $GLOBALS['visibility_delete_preflight_calls']
			&& array() === $GLOBALS['visibility_local_calls']
			&& array() === $GLOBALS['visibility_attachment_calls']
			&& array() === $GLOBALS['visibility_media_deletions']
			&& 0 === $GLOBALS['visibility_cache_bumps'],
		'Actual direct writer ' . $operation . ' refuses null authors coexistence before relationship, media, provider, and cache effects'
	);
}

foreach ( array( 'article_journal', 'item_article_journal' ) as $field ) {
	visibility_reset_primary_write_case();
	$result = $writer->validate_item_payload(
		array(
			'title' => 'Journal validation',
			$field  => 'Legacy journal',
		)
	);
	visibility_containment_assert(
		visibility_containment_error_is( $result, 'rest_legacy_journal_input' )
			&& array(
				'status'     => 400,
				'field_path' => $field,
			) === $result->get_error_data()
			&& 'Use container_title for the journal title.' === $result->get_error_message()
			&& 0 === $GLOBALS['wpdb']->insert_calls
			&& array() === $GLOBALS['wpdb']->updates
			&& array() === $GLOBALS['wpdb']->delete_calls
			&& array() === $GLOBALS['wpdb']->ownership_controls
			&& array() === $GLOBALS['visibility_local_calls']
			&& array() === $GLOBALS['visibility_attachment_calls']
			&& array() === $GLOBALS['visibility_media_deletions'],
		'Actual public writer validation rejects ' . $field . ' before metadata, provider, storage, or media effects'
	);
}

// A title that sanitises to nothing is the same refusal as an absent one.
foreach (
	array(
		'whitespace only'    => '   ' . "\t" . ' ',
		'non-string array'   => array( 'Not a scalar title' ),
		'non-string integer' => 7,
	) as $title_label => $title_value
) {
	visibility_reset_primary_write_case();
	$result = $writer->validate_item_payload( array( 'title' => $title_value ) );
	visibility_containment_assert(
		visibility_containment_error_is( $result, 'rest_title_required' )
			&& array( 'status' => 400 ) === $result->get_error_data()
			&& 0 === $GLOBALS['wpdb']->insert_calls
			&& array() === $GLOBALS['wpdb']->updates,
		'The actual writer refuses a ' . $title_label . ' title before any persistence'
	);
}
$zero_title = $writer->validate_item_payload( array( 'title' => '0' ) );
visibility_containment_assert(
	! visibility_containment_error_is( $zero_title, 'rest_title_required' ),
	'The literal title 0 is a real title, never an empty one'
);

// Policy-bearing enums are admitted exactly: a typo or non-scalar must not
// degrade to the most permissive stored default.
foreach (
	array(
		'visibility case'   => array( 'visibility' => 'Private' ),
		'visibility array'  => array( 'visibility' => array( 'public' ) ),
		'access level typo' => array( 'access_level' => 'member_only' ),
		'access level type' => array( 'access_level' => array( 'public' ) ),
		'status typo'       => array( 'status' => 'publih' ),
		'item status type'  => array( 'item_status' => array( 'publish' ) ),
	) as $enum_label => $invalid_enum
) {
	visibility_reset_primary_write_case();
	$result = $writer->validate_item_payload( array_merge( array( 'title' => 'Enum validation' ), $invalid_enum ) );
	visibility_containment_assert(
		visibility_containment_error_is( $result, 'rest_invalid_param' )
			&& 400 === ( $result->get_error_data()['status'] ?? 0 )
			&& 0 === $GLOBALS['wpdb']->insert_calls
			&& array() === $GLOBALS['wpdb']->updates,
		'The actual writer refuses a malformed ' . $enum_label . ' before any persistence'
	);
}
$valid_enum = $writer->validate_item_payload( array( 'title' => 'Enum validation', 'visibility' => 'private', 'access_level' => 'members_only' ) );
visibility_containment_assert( ! visibility_containment_error_is( $valid_enum, 'rest_invalid_param' ), 'Exact policy enum values stay admitted' );

foreach ( $part_extent_alias_fields as $field => $canonical_field ) {
	visibility_reset_primary_write_case();
	$result = $writer->validate_item_payload(
		array(
			'title'          => 'Part/extent validation',
			$field           => null,
			$canonical_field => 'Canonical conflict',
		)
	);
	visibility_containment_assert(
		visibility_containment_error_is( $result, 'rest_legacy_part_extent_input' )
			&& array(
				'status'     => 400,
				'field_path' => $field,
			) === $result->get_error_data()
			&& 'Use part_detail_1, part_detail_2 and extent for part and page metadata.' === $result->get_error_message()
			&& 0 === $GLOBALS['wpdb']->insert_calls
			&& array() === $GLOBALS['wpdb']->updates
			&& array() === $GLOBALS['wpdb']->delete_calls
			&& array() === $GLOBALS['wpdb']->ownership_controls
			&& array() === $GLOBALS['visibility_local_calls']
			&& array() === $GLOBALS['visibility_attachment_calls']
			&& array() === $GLOBALS['visibility_media_deletions'],
		'Actual public writer validation rejects conflicting ' . $field . ' before metadata or provider effects'
	);
}

$GLOBALS['editorial_writer_authorized'] = true;
foreach ( array(
	'populated' => 'DOI-123',
	'zero'      => '0',
	'empty'     => '',
) as $case => $identifier_2 ) {
	visibility_reset_primary_write_case();
	$created_identifier = $writer->create_item(
		array(
			'title'        => 'Canonical identifier create ' . $case,
			'identifier_1' => 'ISSN-123',
			'identifier_2' => $identifier_2,
		)
	);
	$created_payload    = $GLOBALS['wpdb']->item_insert_payloads[0] ?? array();
	visibility_containment_assert(
		501 === $created_identifier
			&& 'ISSN-123' === ( $created_payload['identifier_1'] ?? null )
			&& ( $created_payload['identifier_2'] ?? null ) === $identifier_2
			&& ! array_key_exists( 'periodical_issn', $created_payload )
			&& ! array_key_exists( 'item_periodical_issn', $created_payload ),
		'Ordinary create persists canonical identifiers ' . $case . ' without retired ISSN aliases'
	);
}

foreach ( array(
	'populated' => 'ISBN-1234567890123',
	'zero'      => '0',
	'empty'     => '',
) as $case => $identifier_1 ) {
	visibility_reset_primary_write_case();
	$created_identifier = $writer->create_item(
		array(
			'title'        => 'Canonical ISBN create ' . $case,
			'identifier_1' => $identifier_1,
		)
	);
	$created_payload    = $GLOBALS['wpdb']->item_insert_payloads[0] ?? array();
	visibility_containment_assert(
		501 === $created_identifier
			&& ( $created_payload['identifier_1'] ?? null ) === $identifier_1
			&& ! array_key_exists( 'book_isbn', $created_payload )
			&& ! array_key_exists( 'item_book_isbn', $created_payload ),
		'Ordinary create persists canonical identifier_1 ' . $case . ' without the retired ISBN aliases'
	);
}
$GLOBALS['editorial_writer_authorized'] = false;

$canonical_identifier_1_update_cases = array(
	'populated' => array(
		'payload'  => array(
			'identifier_1' => 'Updated ISBN',
		),
		'expected' => 'Updated ISBN',
	),
	'zero'      => array(
		'payload'  => array(
			'identifier_1' => '0',
		),
		'expected' => '0',
	),
	'empty'     => array(
		'payload'  => array(
			'identifier_1' => '',
		),
		'expected' => '',
	),
	'null'      => array(
		'payload'  => array(
			'identifier_1' => null,
		),
		'expected' => 'Stored ISBN',
	),
	'omitted'   => array(
		'payload'  => array(),
		'expected' => 'Stored ISBN',
	),
);
foreach ( $canonical_identifier_1_update_cases as $case => $details ) {
	$current_item               = visibility_containment_item( 'standalone', 'public' );
	$current_item->identifier_1 = 'Stored ISBN';
	$current_item->book_isbn    = 'Poisoned retired ISBN';
	visibility_reset_primary_write_case( $current_item );
	$result               = $writer->update_item(
		501,
		array_merge(
			array(
				'title' => 'Canonical ISBN ' . $case,
			),
			$details['payload']
		)
	);
	$identifier_1_updates = array_values(
		array_filter(
			$GLOBALS['wpdb']->updates,
			static function ( $update ) {
				return array_key_exists( 'identifier_1', $update['data'] );
			}
		)
	);
	visibility_containment_assert(
		501 === $result
			&& 1 === count( $identifier_1_updates )
			&& $details['expected'] === $identifier_1_updates[0]['data']['identifier_1']
			&& $details['expected'] === $GLOBALS['wpdb']->item->identifier_1
			&& ! array_key_exists( 'book_isbn', $identifier_1_updates[0]['data'] )
			&& ! array_key_exists( 'item_book_isbn', $identifier_1_updates[0]['data'] ),
		'Ordinary update keeps canonical identifier_1 ' . $case . ' and ignores the poisoned retired ISBN'
	);
}

$canonical_identifier_update_cases = array(
	'populated' => array(
		'payload'  => array( 'identifier_2' => 'Updated DOI' ),
		'expected' => 'Updated DOI',
	),
	'zero'      => array(
		'payload'  => array( 'identifier_2' => '0' ),
		'expected' => '0',
	),
	'empty'     => array(
		'payload'  => array( 'identifier_2' => '' ),
		'expected' => '',
	),
	'null'      => array(
		'payload'  => array( 'identifier_2' => null ),
		'expected' => 'Stored DOI',
	),
	'omitted'   => array(
		'payload'  => array(),
		'expected' => 'Stored DOI',
	),
);
foreach ( $canonical_identifier_update_cases as $case => $details ) {
	$current_item                  = visibility_containment_item( 'standalone', 'public' );
	$current_item->identifier_1    = 'Stored ISSN';
	$current_item->identifier_2    = 'Stored DOI';
	$current_item->periodical_issn = 'Poisoned retired ISSN';
	visibility_reset_primary_write_case( $current_item );
	$result             = $writer->update_item(
		501,
		array_merge( array( 'title' => 'Canonical identifier ' . $case ), $details['payload'] )
	);
	$identifier_updates = array_values(
		array_filter(
			$GLOBALS['wpdb']->updates,
			static function ( $update ) {
				return array_key_exists( 'identifier_2', $update['data'] );
			}
		)
	);
	visibility_containment_assert(
		501 === $result
			&& 1 === count( $identifier_updates )
			&& $details['expected'] === $identifier_updates[0]['data']['identifier_2']
			&& $details['expected'] === $GLOBALS['wpdb']->item->identifier_2
			&& 'Stored ISSN' === $GLOBALS['wpdb']->item->identifier_1
			&& ! array_key_exists( 'periodical_issn', $identifier_updates[0]['data'] )
			&& ! array_key_exists( 'item_periodical_issn', $identifier_updates[0]['data'] ),
		'Ordinary update preserves canonical identifier_2 ' . $case . ' semantics without reading the poisoned retired ISSN'
	);
}

$GLOBALS['editorial_writer_authorized'] = true;
visibility_reset_primary_write_case();
$canonical_journal_create = $writer->create_item(
	array(
		'title'           => 'Canonical journal create',
		'container_title' => 'Created journal',
	)
);
$canonical_create_payload = $GLOBALS['wpdb']->item_insert_payloads[0] ?? array();
visibility_containment_assert(
	501 === $canonical_journal_create
		&& 'Created journal' === ( $canonical_create_payload['container_title'] ?? null )
		&& ! array_key_exists( 'article_journal', $canonical_create_payload )
		&& ! array_key_exists( 'item_article_journal', $canonical_create_payload ),
	'Ordinary create writes a populated canonical journal title only to container_title'
);

$canonical_journal_update_cases = array(
	'populated' => array(
		'payload'  => array( 'container_title' => 'Updated journal' ),
		'expected' => 'Updated journal',
	),
	'empty'     => array(
		'payload'  => array( 'container_title' => '' ),
		'expected' => '',
	),
	'null'      => array(
		'payload'  => array( 'container_title' => null ),
		'expected' => 'Stored journal',
	),
	'omitted'   => array(
		'payload'  => array(),
		'expected' => 'Stored journal',
	),
);
foreach ( $canonical_journal_update_cases as $case => $details ) {
	$current_item                  = visibility_containment_item( 'standalone', 'public' );
	$current_item->container_title = 'Stored journal';
	$current_item->article_journal = 'Retired journal';
	visibility_reset_primary_write_case( $current_item );
	$result          = $writer->update_item(
		501,
		array_merge( array( 'title' => 'Canonical journal ' . $case ), $details['payload'] )
	);
	$journal_updates = array_values(
		array_filter(
			$GLOBALS['wpdb']->updates,
			static function ( $update ) {
				return array_key_exists( 'container_title', $update['data'] );
			}
		)
	);
	visibility_containment_assert(
		501 === $result
			&& 1 === count( $journal_updates )
			&& $details['expected'] === $journal_updates[0]['data']['container_title']
			&& $details['expected'] === $GLOBALS['wpdb']->item->container_title
			&& ! array_key_exists( 'article_journal', $journal_updates[0]['data'] )
			&& ! array_key_exists( 'item_article_journal', $journal_updates[0]['data'] ),
		'Ordinary update preserves canonical journal ' . $case . ' semantics and writes no journal alias'
	);
}

visibility_reset_primary_write_case();
$canonical_part_extent_create      = $writer->create_item(
	array(
		'title'         => 'Canonical part extent create',
		'part_detail_1' => 'Part 0',
		'part_detail_2' => 'Issue 2',
		'extent'        => '',
	)
);
$canonical_part_extent_create_data = $GLOBALS['wpdb']->item_insert_payloads[0] ?? array();
visibility_containment_assert(
	501 === $canonical_part_extent_create
		&& 'Part 0' === ( $canonical_part_extent_create_data['part_detail_1'] ?? null )
		&& 'Issue 2' === ( $canonical_part_extent_create_data['part_detail_2'] ?? null )
		&& '' === ( $canonical_part_extent_create_data['extent'] ?? null )
		&& ! array_intersect_key( $canonical_part_extent_create_data, $part_extent_alias_fields ),
	'Ordinary create persists canonical part/extent values without retired aliases'
);

visibility_reset_primary_write_case();
$empty_part_extent_create = $writer->create_item( array( 'title' => 'Empty canonical part extent create' ) );
$empty_part_extent_data   = $GLOBALS['wpdb']->item_insert_payloads[0] ?? array();
visibility_containment_assert(
	501 === $empty_part_extent_create
		&& '' === ( $empty_part_extent_data['part_detail_1'] ?? null )
		&& '' === ( $empty_part_extent_data['part_detail_2'] ?? null )
		&& '' === ( $empty_part_extent_data['extent'] ?? null ),
	'Ordinary create keeps empty canonical part/extent defaults in the writer'
);
$GLOBALS['editorial_writer_authorized'] = false;

$canonical_part_extent_update_cases = array(
	'populated' => array(
		'payload'  => array(
			'part_detail_1' => 'Volume 3',
			'part_detail_2' => 'Issue 4',
			'extent'        => '96 pages',
		),
		'expected' => array(
			'part_detail_1' => 'Volume 3',
			'part_detail_2' => 'Issue 4',
			'extent'        => '96 pages',
		),
	),
	'zero'      => array(
		'payload'  => array(
			'part_detail_1' => '0',
			'part_detail_2' => '0',
			'extent'        => '0',
		),
		'expected' => array(
			'part_detail_1' => '0',
			'part_detail_2' => '0',
			'extent'        => '0',
		),
	),
	'empty'     => array(
		'payload'  => array(
			'part_detail_1' => '',
			'part_detail_2' => '',
			'extent'        => '',
		),
		'expected' => array(
			'part_detail_1' => '',
			'part_detail_2' => '',
			'extent'        => '',
		),
	),
	'null'      => array(
		'payload'  => array(
			'part_detail_1' => null,
			'part_detail_2' => null,
			'extent'        => null,
		),
		'expected' => array(
			'part_detail_1' => 'Stored volume',
			'part_detail_2' => 'Stored issue',
			'extent'        => 'Stored extent',
		),
	),
	'omitted'   => array(
		'payload'  => array(),
		'expected' => array(
			'part_detail_1' => 'Stored volume',
			'part_detail_2' => 'Stored issue',
			'extent'        => 'Stored extent',
		),
	),
);
foreach ( $canonical_part_extent_update_cases as $case => $details ) {
	$current_item                    = visibility_containment_item( 'standalone', 'public' );
	$current_item->part_detail_1     = 'Stored volume';
	$current_item->part_detail_2     = 'Stored issue';
	$current_item->extent            = 'Stored extent';
	$current_item->periodical_volume = 'Retired volume';
	$current_item->periodical_issue  = 'Retired issue';
	$current_item->periodical_pages  = 'Retired periodical extent';
	$current_item->book_page_count   = 'Retired book extent';
	visibility_reset_primary_write_case( $current_item );
	$result            = $writer->update_item(
		501,
		array_merge( array( 'title' => 'Canonical part extent ' . $case ), $details['payload'] )
	);
	$canonical_updates = array_values(
		array_filter(
			$GLOBALS['wpdb']->updates,
			static function ( $update ) {
				return array_key_exists( 'part_detail_1', $update['data'] );
			}
		)
	);
	visibility_containment_assert(
		501 === $result
			&& 1 === count( $canonical_updates )
			&& array_intersect_key( $canonical_updates[0]['data'], $details['expected'] ) === $details['expected']
			&& ! array_intersect_key( $canonical_updates[0]['data'], $part_extent_alias_fields ),
		'Ordinary update preserves canonical part/extent ' . $case . ' semantics and writes no retired aliases'
	);
}

$GLOBALS['editorial_writer_authorized'] = true;
visibility_reset_primary_write_case();
$date_end_create         = $writer->create_item(
	array(
		'title'    => 'Canonical endpoint create',
		'date_end' => '2024-02-29',
	)
);
$date_end_create_payload = $GLOBALS['wpdb']->item_insert_payloads[0] ?? array();
visibility_containment_assert(
	501 === $date_end_create && '2024-02-29 00:00:00' === ( $date_end_create_payload['date_end'] ?? null ),
	'Ordinary create stores a canonical date_end day as midnight.'
);

visibility_reset_primary_write_case();
$date_end_omitted_create = $writer->create_item( array( 'title' => 'Omitted endpoint create' ) );
$date_end_omitted_data   = $GLOBALS['wpdb']->item_insert_payloads[0] ?? array();
visibility_containment_assert(
	501 === $date_end_omitted_create && ! array_key_exists( 'date_end', $date_end_omitted_data ),
	'Ordinary create leaves omitted date_end to the nullable schema default.'
);
$GLOBALS['editorial_writer_authorized'] = false;

$date_end_update_cases = array(
	'day'       => array(
		'payload'  => array( 'date_end' => '2024-02-29' ),
		'expected' => '2024-02-29 00:00:00',
	),
	'date-time' => array(
		'payload'  => array( 'date_end' => '2024-02-29T23:59:59' ),
		'expected' => '2024-02-29 23:59:59',
	),
	'empty'     => array(
		'payload'  => array( 'date_end' => '' ),
		'expected' => null,
	),
	'null'      => array(
		'payload'  => array( 'date_end' => null ),
		'expected' => '1983-12-31 00:00:00',
	),
	'omitted'   => array(
		'payload'  => array(),
		'expected' => '1983-12-31 00:00:00',
	),
);
foreach ( $date_end_update_cases as $case => $details ) {
	$current_item           = visibility_containment_item( 'standalone', 'public' );
	$current_item->date_end = '1983-12-31 00:00:00';
	visibility_reset_primary_write_case( $current_item );
	$result                        = $writer->update_item( 501, array_merge( array( 'title' => 'Endpoint ' . $case ), $details['payload'] ) );
	$date_end_writes               = array_values(
		array_filter(
			$GLOBALS['wpdb']->updates,
			static function ( $update ) {
				return array_key_exists( 'date_end', $update['data'] );
			}
		)
	);
	$expected_date_end_write_count = array_key_exists( 'date_end', $details['payload'] ) && null !== $details['payload']['date_end'] ? 1 : 0;
	visibility_containment_assert(
		501 === $result
			&& ( $GLOBALS['wpdb']->item->date_end ?? null ) === $details['expected']
			&& count( $date_end_writes ) === $expected_date_end_write_count
			&& ( 0 === $expected_date_end_write_count || $date_end_writes[0]['data']['date_end'] === $details['expected'] ),
		'Ordinary update preserves explicit, null, and omitted date_end semantics for ' . $case . '.'
	);
}

$invalid_date_end_item           = visibility_containment_item( 'standalone', 'public' );
$invalid_date_end_item->date_end = '1983-12-31 00:00:00';
visibility_reset_primary_write_case( $invalid_date_end_item );
$invalid_date_end_update = $writer->update_item(
	501,
	array(
		'title'    => 'Invalid endpoint',
		'date_end' => '2024-02-30',
	)
);
visibility_containment_assert(
	visibility_containment_error_is( $invalid_date_end_update, 'rest_invalid_date_end' )
		&& ! array_key_exists( 'recovery_item_id', $invalid_date_end_update->get_error_data() )
		&& ! array_key_exists( 'save_state', $invalid_date_end_update->get_error_data() )
		&& array() === $GLOBALS['wpdb']->updates
		&& array() === $GLOBALS['wpdb']->item_insert_payloads,
	'Invalid endpoint full save is rejected before persistence.'
);

$recovery_reference_method = new ReflectionMethod( Free_Library_Item_Write_Service::class, 'staged_cover_recovery_reference' );
visibility_containment_assert(
	$recovery_reference_method->invoke( $writer, 'temp/user-cover.jpg' ) === $recovery_reference_method->invoke( $writer, 'free-library/temp/user-cover.jpg' ),
	'equivalent accepted temp-path spellings derive one protected recovery reference'
);

$author_payload = array(
	'title'   => 'Author validation item',
	'authors' => array(
		array( 'name' => 'Ada <b>Lovelace</b>' ),
		array( 'is_structured' => true, 'entity_type' => 'person', 'first_name' => 'Grace', 'last_name' => 'Hopper' ),
		array( 'author_id' => 42 ),
	),
);
$author_payload_before = $author_payload;
$author_validation = $writer->validate_item_payload( $author_payload );
visibility_containment_assert( true === $author_validation, 'By-name custom and structured-person authors plus an existing ID validate before item persistence.' );
visibility_containment_assert( $author_payload_before === $author_payload, 'Author validation does not mutate the caller payload.' );

$invalid_author_entry = $writer->validate_item_payload( array( 'title' => 'Invalid author entry', 'authors' => array( 'not-an-author-object' ) ) );
visibility_containment_assert( visibility_containment_error_is( $invalid_author_entry, 'rest_invalid_author' ) && 400 === (int) $invalid_author_entry->get_error_data()['status'] && 'authors[0]' === $invalid_author_entry->get_error_data()['field'] && 0 === (int) $invalid_author_entry->get_error_data()['index'], 'A non-array author entry is rejected with an indexed field address.' );

$invalid_authors_collection = $writer->validate_item_payload( array( 'title' => 'Invalid authors collection', 'authors' => 'Ada Lovelace' ) );
visibility_containment_assert( visibility_containment_error_is( $invalid_authors_collection, 'rest_invalid_author' ) && 'authors' === $invalid_authors_collection->get_error_data()['field'], 'The authors field itself must be an array before item persistence.' );

$missing_author_identity = $writer->validate_item_payload( array( 'title' => 'Missing author identity', 'authors' => array( array( 'name' => '   ' ) ) ) );
visibility_containment_assert( visibility_containment_error_is( $missing_author_identity, 'rest_invalid_author' ) && 'authors[0].name' === $missing_author_identity->get_error_data()['field'], 'A by-name author requires a nonempty sanitized identity.' );

$invalid_author_type = $writer->validate_item_payload( array( 'title' => 'Invalid author type', 'authors' => array( array( 'name' => 'Unknown type', 'type' => 'provider' ) ) ) );
visibility_containment_assert( visibility_containment_error_is( $invalid_author_type, 'rest_invalid_author_type' ) && 'authors[0].type' === $invalid_author_type->get_error_data()['field'], 'A by-name author accepts only custom or Network types.' );

$network_without_principal = $writer->validate_item_payload( array( 'title' => 'Missing network principal', 'authors' => array( array( 'name' => 'Network author', 'type' => 'network' ) ) ) );
visibility_containment_assert( visibility_containment_error_is( $network_without_principal, 'rest_invalid_network_author' ) && 'authors[0].network_user_id' === $network_without_principal->get_error_data()['field'], 'An explicit Network author requires a valid WordPress principal.' );

$network_by_email = $writer->validate_item_payload( array( 'title' => 'Network email principal', 'authors' => array( array( 'name' => 'Network author', 'type' => 'network', 'user_email' => 'network@example.test' ) ) ) );
visibility_containment_assert( true === $network_by_email, 'An explicit Network author may use a resolvable user email.' );

foreach ( array(
	array( 'network_user_id' => 17 ),
	array(
		'network_user_id' => '17',
		'user_email'      => null,
	),
	array(
		'network_user_id' => null,
		'user_email'      => 'network@example.test',
	),
	array(
		'network_user_id' => 0,
		'user_email'      => 'network@example.test',
	),
	array(
		'network_user_id' => '0',
		'user_email'      => 'network@example.test',
	),
) as $identity_input ) {
	$result = $writer->validate_item_payload(
		array(
			'title'   => 'Canonical linked-user author',
			'authors' => array(
				$identity_input + array(
					'name' => 'Linked user',
					'type' => 'network',
				),
			),
		)
	);
	visibility_containment_assert( true === $result, 'Canonical user IDs and nullable-zero email fallback retain existing public Network author resolution.' );
}

$missing_author_id = $writer->validate_item_payload( array( 'title' => 'Missing author ID', 'authors' => array( array( 'author_id' => 999 ) ) ) );
visibility_containment_assert( visibility_containment_error_is( $missing_author_id, 'rest_author_not_found' ) && 999 === (int) $missing_author_id->get_error_data()['author_id'], 'Existing author ID validation remains unchanged.' );

foreach (
	array(
		'author_id'        => array( true, false, 42.0, 0.0, '', ' ', '+42', '042', '00', '42bad', -1, array(), new stdClass(), (string) PHP_INT_MAX . '0' ),
		'photo_id'         => array( true, false, 61.0, 0.0, -2, '', ' ', '+61', '061', '00', '61attachment', array(), new stdClass(), (string) PHP_INT_MAX . '0' ),
		'network_user_id'  => array( true, false, 17.0, 0.0, -1, '', ' ', '+17', '017', '00', '17principal', array(), new stdClass(), (string) PHP_INT_MAX . '0' ),
		'user_email'       => array( true, false, 17, 17.0, array(), new stdClass() ),
		'honorific_prefix' => array( array(), new stdClass() ),
		'first_name'       => array( array(), new stdClass() ),
		'middle_name'      => array( array(), new stdClass() ),
		'last_name_prefix' => array( array(), new stdClass() ),
		'last_name'        => array( array(), new stdClass() ),
		'honorific_suffix' => array( array(), new stdClass() ),
	) as $selector_field => $invalid_selectors
) {
	$selector_messages = array(
		'author_id'       => 'A valid author identity is required.',
		'photo_id'        => 'Select a valid photo attachment.',
		'network_user_id' => 'Select a valid linked user.',
		'user_email'      => 'Provide one email address.',
	);
	$expected_message  = $selector_messages[ $selector_field ] ?? 'Provide one value per name component.';
	$expected_code     = 'network_user_id' === $selector_field ? 'rest_invalid_network_author' : 'rest_invalid_author';
	$expected_field    = 'authors[2].' . $selector_field;
	foreach ( $invalid_selectors as $invalid_selector ) {
		foreach ( array( 'validate', 'create' ) as $operation ) {
			visibility_reset_primary_write_case();
			$payload                                  = array(
				'title'   => 'Malformed author selector',
				'authors' => array(
					array( 'author_id' => 42 ),
					array( 'name' => 'Earlier by-name profile' ),
					array(
						'network_user_id' => 17,
						'user_email'      => 'network@example.test',
						'name'            => 'Late invalid selector',
					),
				),
			);
			$payload['authors'][2][ $selector_field ] = $invalid_selector;
			$result                                   = 'validate' === $operation ? $writer->validate_item_payload( $payload ) : $writer->create_item( $payload );
			visibility_containment_assert( visibility_containment_error_is( $result, $expected_code ) && $expected_message === $result->get_error_message() && 400 === $result->get_error_data()['status'] && $expected_field === $result->get_error_data()['field'] && 2 === $result->get_error_data()['index'], 'Public author preflight admits every row before earlier by-name lookups.' );
			visibility_containment_assert( array() === $GLOBALS['wpdb']->author_id_queries && array() === $GLOBALS['wpdb']->prepared_author_rows && array() === $GLOBALS['wpdb']->item_insert_payloads && array() === $GLOBALS['wpdb']->updates && array() === $GLOBALS['wpdb']->relationship_mutations && 0 === $GLOBALS['visibility_author_service_calls'], 'Malformed public author selectors stop before author lookup, profile creation, item persistence and relationships.' );
		}
	}
}

foreach ( array( array(), new stdClass(), '61attachment' ) as $ignored_photo ) {
	visibility_reset_primary_write_case();
	$result = $writer->validate_item_payload(
		array(
			'title'   => 'Canonical reference ignores descriptive photo',
			'authors' => array(
				array(
					'author_id'        => '42',
					'photo_id'         => $ignored_photo,
					'honorific_prefix' => $ignored_photo,
					'first_name'       => $ignored_photo,
					'middle_name'      => $ignored_photo,
					'last_name_prefix' => $ignored_photo,
					'last_name'        => $ignored_photo,
					'honorific_suffix' => $ignored_photo,
					'network_user_id'  => $ignored_photo,
					'user_email'       => $ignored_photo,
					'name'             => 'Must not edit the canonical profile',
				),
			),
		)
	);
	visibility_containment_assert( true === $result && 1 === count( $GLOBALS['wpdb']->author_id_queries ) && array() === $GLOBALS['wpdb']->prepared_author_rows && 0 === $GLOBALS['visibility_author_service_calls'], 'Canonical references ignore malformed descriptive photo selectors without preparing profiles.' );
}

$invalid_relation_metadata_values = array(
	array(),
	array( 'unexpected' ),
	new stdClass(),
	(object) array( 'unexpected' => true ),
);
foreach (
	array(
		'role'         => 'Provide one role per author entry.',
		'display_name' => 'Provide one printed credit per author entry.',
	) as $metadata_field => $expected_message
) {
	foreach ( $invalid_relation_metadata_values as $invalid_value ) {
		foreach ( array( 'validate', 'create' ) as $operation ) {
			visibility_reset_primary_write_case();
			$payload    = array(
				'title'   => 'Malformed author relation metadata',
				'authors' => array(
					array( 'name' => 'Earlier by-name profile' ),
					array(
						'author_id'     => 42,
						$metadata_field => $invalid_value,
					),
				),
			);
			$result     = 'validate' === $operation ? $writer->validate_item_payload( $payload ) : $writer->create_item( $payload );
			$error_data = $result instanceof WP_Error ? $result->get_error_data() : array();
			$field_path = 'authors[1].' . $metadata_field;
			visibility_containment_assert(
				visibility_containment_error_is( $result, 'rest_invalid_author' )
					&& $result->get_error_message() === $expected_message
					&& is_array( $error_data )
					&& array(
						'status'       => 400,
						'field'        => $field_path,
						'field_path'   => $field_path,
						'index'        => 1,
						'author_index' => 1,
					) === $error_data,
				'Public author preflight returns the exact addressed scalar-metadata error for ' . $metadata_field . '.'
			);
			visibility_containment_assert(
				null === $GLOBALS['wpdb']->item
					&& array() === $GLOBALS['wpdb']->author_id_queries
					&& array() === $GLOBALS['wpdb']->prepared_author_rows
					&& array() === $GLOBALS['wpdb']->item_insert_payloads
					&& 0 === $GLOBALS['wpdb']->insert_calls
					&& array() === $GLOBALS['wpdb']->updates
					&& array() === $GLOBALS['wpdb']->relationship_mutations
					&& 0 === $GLOBALS['visibility_author_service_calls'],
				'Invalid public author relation metadata stops before canonical lookup, earlier profile creation, item persistence and relationship effects.'
			);
		}
	}
}
foreach ( array( 'not-an-author-family', array( 'not-an-author-row' ) ) as $invalid_family ) {
	visibility_reset_primary_write_case();
	$result         = $writer->create_item(
		array(
			'title'   => 'Malformed author family',
			'authors' => $invalid_family,
		)
	);
	$expected_field = is_array( $invalid_family ) ? 'authors[0]' : 'authors';
	visibility_containment_assert( visibility_containment_error_is( $result, 'rest_invalid_author' ) && 400 === $result->get_error_data()['status'] && $expected_field === $result->get_error_data()['field'], 'Direct creates reject malformed non-null author families and rows with the public address.' );
	visibility_containment_assert( null === $GLOBALS['wpdb']->item && array() === $GLOBALS['wpdb']->author_id_queries && array() === $GLOBALS['wpdb']->prepared_author_rows && array() === $GLOBALS['wpdb']->item_insert_payloads && array() === $GLOBALS['wpdb']->updates && array() === $GLOBALS['wpdb']->relationship_mutations && 0 === $GLOBALS['visibility_author_service_calls'], 'Malformed author families and rows stop before item, profile and relationship effects.' );
}
$GLOBALS['editorial_writer_authorized'] = true;
foreach ( array( array(), array( 'authors' => null ), array( 'authors' => array() ) ) as $optional_family ) {
	visibility_reset_primary_write_case();
	$result                 = $writer->create_item( $optional_family + array( 'title' => 'No supplied author family' ) );
	$expected_relationships = isset( $optional_family['authors'] )
		? array( array( 'delete', 'wp_free_library_item_author_relationships', array( 'item_id' => 501 ) ) )
		: array();
	visibility_containment_assert( 501 === $result && 1 === count( $GLOBALS['wpdb']->item_insert_payloads ) && array() === $GLOBALS['wpdb']->author_id_queries && array() === $GLOBALS['wpdb']->prepared_author_rows && $expected_relationships === $GLOBALS['wpdb']->relationship_mutations && 0 === $GLOBALS['visibility_author_service_calls'], 'Missing, null and empty direct-create author families retain their existing creation and relationship behavior without profile effects.' );
}
$GLOBALS['editorial_writer_authorized'] = false;
$result = $writer->validate_item_payload(
	array(
		'title'   => 'Explicit REST null author family',
		'authors' => null,
	)
);
visibility_containment_assert( visibility_containment_error_is( $result, 'rest_invalid_author' ) && 'authors' === $result->get_error_data()['field'], 'REST validation retains its explicit-null author-family refusal.' );

foreach ( array( array(), array( 'author_id' => null ), array( 'author_id' => 0 ), array( 'author_id' => '0' ) ) as $optional_selector ) {
	visibility_reset_primary_write_case();
	$result = $writer->validate_item_payload(
		array(
			'title'   => 'Optional author selector',
			'authors' => array( $optional_selector + array( 'name' => 'Ada Lovelace' ) ),
		)
	);
	visibility_containment_assert( true === $result && array() === $GLOBALS['wpdb']->author_id_queries, 'Absent, null and exact zero selectors validate as by-name identities without a canonical lookup.' );
}
visibility_reset_primary_write_case();
$result = $writer->validate_item_payload(
	array(
		'title'   => 'Canonical string author selector',
		'authors' => array( array( 'author_id' => '42' ) ),
	)
);
visibility_containment_assert( true === $result && 1 === count( $GLOBALS['wpdb']->author_id_queries ) && false !== strpos( $GLOBALS['wpdb']->author_id_queries[0], 'WHERE id = 42' ), 'A canonical decimal-string selector validates the exact existing author identity.' );

$GLOBALS['editorial_writer_authorized'] = true;
foreach ( array( 'standalone', 'linked' ) as $kind ) {
	$GLOBALS['wpdb']->item = visibility_containment_item( $kind, 'public' );
	$GLOBALS['wpdb']->versions = array();
	$GLOBALS['wpdb']->updates = array();
	$GLOBALS['visibility_local_calls'] = array();
	$GLOBALS['visibility_attachment_calls'] = array();
	$GLOBALS['visibility_cache_bumps'] = 0;
$GLOBALS['visibility_media_result'] = true;

	foreach ( array( 'private', 'public' ) as $next_visibility ) {
		$result = $writer->update_item(
			501,
			array(
				'title'      => 'Visibility test item',
				'visibility' => $next_visibility,
				'status'     => 'publish',
			)
		);
		visibility_containment_assert( 501 === $result, "{$kind} {$next_visibility} visibility update remains writable" );
		visibility_containment_assert( $next_visibility === $GLOBALS['wpdb']->item->visibility, "{$kind} {$next_visibility} visibility persists in the item row" );
	}

visibility_containment_assert( ! in_array( 'move', $GLOBALS['visibility_local_calls'], true ) && ! in_array( 'upload', $GLOBALS['visibility_local_calls'], true ), "{$kind} visibility updates never rehome or upload local media" );
	visibility_containment_assert( array() === $GLOBALS['visibility_attachment_calls'], "{$kind} visibility updates never inspect or delete attachments" );
}
$GLOBALS['editorial_writer_authorized'] = false;

// An editor sends back the records that the edit read showed.
$GLOBALS['wpdb']->item = visibility_containment_item( 'standalone', 'public' );
$sent_back_result      = $writer->update_item( 501, array( 'title' => 'Visibility test item', 'details_origin' => array( 'route' => 'source', 'place' => 'Shelf' ) ) );
visibility_containment_assert( 501 === $sent_back_result && ! property_exists( $GLOBALS['wpdb']->item, 'details_origin' ), 'A record of origin sent back with a save is neither refused nor stored.' );

$GLOBALS['wpdb']->item = visibility_containment_item( 'standalone', 'private' );
$GLOBALS['wpdb']->item->sharing_token = 'existing-private-token';
$GLOBALS['visibility_token_calls']    = 0;
$omitted_token_result = $writer->update_item( 501, array( 'title' => 'Visibility test item', 'visibility' => 'private' ) );
visibility_containment_assert( 501 === $omitted_token_result && 'existing-private-token' === $GLOBALS['wpdb']->item->sharing_token && 0 === $GLOBALS['visibility_token_calls'], 'An omitted token preserves the existing private token without regenerating it.' );

foreach ( array( '', null, 'caller-selected-token', false, 0, array() ) as $raw_token ) {
	foreach ( array( 'create', 'update' ) as $token_operation ) {
		visibility_reset_primary_write_case( 'create' === $token_operation ? null : visibility_containment_item( 'standalone', 'private' ) );
		$token_before  = wp_json_encode( $GLOBALS['wpdb']->item );
		$token_payload = array(
			'title'         => 'Retired full-form token input',
			'visibility'    => 'private',
			'sharing_token' => $raw_token,
		);
		$token_result  = 'create' === $token_operation ? $writer->create_item( $token_payload ) : $writer->update_item( 501, $token_payload );
		visibility_containment_assert(
			visibility_containment_error_is( $token_result, 'item_sharing_token_input_retired' ) && array(
				'status'     => 410,
				'field_path' => 'sharing_token',
			) === $token_result->get_error_data(),
			'Every present raw sharing_token value is retired with its finite field error.'
		);
		visibility_containment_assert( wp_json_encode( $GLOBALS['wpdb']->item ) === $token_before && 0 === $GLOBALS['wpdb']->insert_calls && array() === $GLOBALS['wpdb']->updates && array() === $GLOBALS['wpdb']->relationship_mutations && array() === $GLOBALS['wpdb']->ownership_controls && array() === $GLOBALS['visibility_local_calls'] && array() === $GLOBALS['visibility_attachment_calls'] && 0 === $GLOBALS['visibility_save_versions_calls'] && 0 === $GLOBALS['visibility_cache_bumps'] && 0 === $GLOBALS['visibility_token_calls'], 'Raw token refusal precedes primary, relationship, transaction, provider, version, cache and generation effects.' );
	}
}

foreach ( array( 'peer-rotated-token', null ) as $peer_token ) {
	visibility_reset_primary_write_case( visibility_containment_item( 'standalone', 'private' ) );
	$GLOBALS['wpdb']->before_item_update = static function ( $db ) use ( $peer_token ) {
		$db->item->sharing_token = $peer_token;
		++$db->item->content_revision;
	};
	$peer_result                         = $writer->update_item(
		501,
		array(
			'title'      => 'Ordinary edit after peer link change',
			'visibility' => 'private',
		)
	);
	visibility_containment_assert( 501 === $peer_result && $GLOBALS['wpdb']->item->sharing_token === $peer_token && 0 === $GLOBALS['visibility_token_calls'], 'An ordinary update preserves the intervening stored rotation or revocation after its stale read.' );
	foreach ( $GLOBALS['wpdb']->updates as $peer_update ) {
		visibility_containment_assert( ! array_key_exists( 'sharing_token', $peer_update['data'] ), 'An ordinary item update never includes sharing_token in SQL.' );
	}
}

$GLOBALS['editorial_writer_authorized'] = true;
foreach ( array( new RuntimeException( 'Private token generation failure.' ), false, null ) as $token_failure ) {
	visibility_reset_primary_write_case();
	Free_Library_Sharing_Token::$tokens = array( $token_failure );
	$private_create_failure             = $writer->create_item(
		array(
			'title'      => 'Private create entropy refusal',
			'visibility' => 'private',
		)
	);
	visibility_containment_assert( visibility_item_save_failed( $private_create_failure ) && array( 'status' => 500 ) === $private_create_failure->get_error_data(), 'Private creation token failure returns the established finite persistence error.' );
	visibility_containment_assert( 1 === $GLOBALS['visibility_token_calls'] && null === $GLOBALS['wpdb']->item && 0 === $GLOBALS['wpdb']->insert_calls && array() === $GLOBALS['wpdb']->item_insert_payloads && array() === $GLOBALS['wpdb']->updates && array() === $GLOBALS['wpdb']->relationship_mutations && array() === $GLOBALS['wpdb']->ownership_controls && array() === $GLOBALS['visibility_local_calls'] && 0 === $GLOBALS['visibility_cache_bumps'], 'Private creation entropy refusal precedes primary writes, transactions and media/cache effects.' );
}
visibility_reset_primary_write_case();
$private_create_token = $writer->create_item(
	array(
		'title'      => 'Private create default token',
		'visibility' => 'private',
	)
);
visibility_containment_assert( 501 === $private_create_token && 1 === $GLOBALS['visibility_token_calls'] && str_repeat( 'x', 32 ) === $GLOBALS['wpdb']->item->sharing_token, 'Private creation retains one generated 32-character base64url default token.' );

visibility_reset_primary_write_case();
$private_create_raw_option = $writer->create_item(
	array(
		'title'              => 'Raw policy field has no server authority',
		'visibility'         => 'private',
		'allow_secret_links' => false,
	)
);
visibility_containment_assert( 501 === $private_create_raw_option && 1 === $GLOBALS['visibility_token_calls'] && str_repeat( 'x', 32 ) === $GLOBALS['wpdb']->item->sharing_token, 'A raw allow_secret_links field cannot suppress the default private link without the trusted server argument.' );

visibility_reset_primary_write_case();
$private_create_no_link = $writer->create_item(
	array(
		'title'      => 'Server private create without link',
		'visibility' => 'private',
	),
	null,
	false
);
visibility_containment_assert( 501 === $private_create_no_link && 0 === $GLOBALS['visibility_token_calls'] && null === $GLOBALS['wpdb']->item->sharing_token && null === $GLOBALS['wpdb']->item_insert_payloads[0]['sharing_token'], 'Explicit server false creates a private item with stored NULL without token generation.' );
$GLOBALS['editorial_writer_authorized'] = false;

visibility_reset_primary_write_case( visibility_containment_item( 'standalone', 'private' ) );
$server_hardening_before = clone $GLOBALS['wpdb']->item;
$server_hardening_result = $writer->update_item(
	501,
	array(
		'title'      => 'Server hardening edit',
		'visibility' => 'private',
	),
	null,
	false
);
visibility_containment_assert( 501 === $server_hardening_result && null === $GLOBALS['wpdb']->item->sharing_token && 0 === $GLOBALS['visibility_token_calls'], 'Explicit server false clears an existing link to NULL without generating an arbitrary replacement.' );
foreach ( array( 'author_id', 'source_type', 'source_value', 'thumbnail_path', 'extra_data' ) as $preserved_token_field ) {
	visibility_containment_assert( $server_hardening_before->{$preserved_token_field} === $GLOBALS['wpdb']->item->{$preserved_token_field}, 'Server token hardening preserves unrelated ownership, source and cover references.' );
}
visibility_containment_assert( 'Server hardening edit' === $GLOBALS['wpdb']->item->title && array() === $GLOBALS['wpdb']->relationship_mutations && ! in_array( 'move', $GLOBALS['visibility_local_calls'], true ) && ! in_array( 'upload', $GLOBALS['visibility_local_calls'], true ), 'Server token hardening retains the requested edit without relationship mutation or media migration.' );

$GLOBALS['wpdb']->item                = visibility_containment_item( 'standalone', 'private' );
$GLOBALS['wpdb']->item->sharing_token = 'database-failure-token';
$GLOBALS['wpdb']->fail_item_update = true;
$database_failure = $writer->update_item( 501, array( 'title' => 'Visibility test item', 'visibility' => 'private', 'expected_revision' => 4 ) );
visibility_containment_assert( visibility_containment_error_is( $database_failure, 'item_save_failed' ) && 500 === (int) $database_failure->get_error_data()['status'], 'A database update failure is a redacted 500 item-save failure.' );
$GLOBALS['wpdb']->fail_item_update = false;

$GLOBALS['wpdb']->item = visibility_containment_item( 'standalone', 'private' );
$GLOBALS['wpdb']->item->sharing_token = 'stale-revision-token';
$GLOBALS['wpdb']->zero_item_update = true;
$stale_revision = $writer->update_item( 501, array( 'title' => 'Visibility test item', 'visibility' => 'private', 'expected_revision' => 4 ) );
visibility_containment_assert( visibility_containment_error_is( $stale_revision, 'item_revision_conflict' ) && 409 === (int) $stale_revision->get_error_data()['status'], 'A zero-row compare-and-swap update remains a 409 revision conflict.' );
$GLOBALS['wpdb']->zero_item_update = false;

$unsafe_cases = array(
	'public local version' => (object) array( 'id' => 1, 'item_id' => 501, 'author_id' => 7, 'source_type' => 'local_file', 'source_value' => 'items/item_501/book.pdf', 'is_encrypted' => 0, 'readiness_status' => 'ready' ),
	'attachment version'   => (object) array( 'id' => 2, 'item_id' => 501, 'author_id' => 7, 'source_type' => 'media_library_id', 'source_value' => '77', 'is_encrypted' => 0, 'readiness_status' => 'ready' ),
	'plain Drive version'  => (object) array( 'id' => 3, 'item_id' => 501, 'author_id' => 7, 'source_type' => 'google_drive', 'source_value' => 'drive-public', 'is_encrypted' => 0, 'readiness_status' => 'ready' ),
);
foreach ( $unsafe_cases as $label => $version ) {
	$GLOBALS['wpdb']->item = visibility_containment_item( 'standalone', 'public' );
	$GLOBALS['wpdb']->versions = array( $version );
	$GLOBALS['wpdb']->updates = array();
	$GLOBALS['visibility_local_calls'] = array();
	$result = $writer->update_item( 501, array( 'title' => 'Visibility test item', 'visibility' => 'private' ) );
	visibility_containment_assert( visibility_containment_error_is( $result, 'free_library_private_storage_transition_required' ), "{$label} blocks a misleading private transition" );
	visibility_containment_assert( array() === $GLOBALS['wpdb']->updates, "{$label} is rejected before the item metadata write" );
	visibility_containment_assert( array() === $GLOBALS['visibility_local_calls'], "{$label} rejection remains a read-only storage preflight" );
}

$GLOBALS['wpdb']->item = visibility_containment_item( 'standalone', 'public' );
$GLOBALS['wpdb']->versions = array( (object) array( 'id' => 4, 'item_id' => 501, 'author_id' => 7, 'source_type' => 'local_file', 'source_value' => 'protected-local://items/item_501/book.pdf', 'is_encrypted' => 0, 'readiness_status' => 'ready' ) );
$result = $writer->update_item( 501, array( 'title' => 'Visibility test item', 'visibility' => 'private' ) );
visibility_containment_assert( 501 === $result, 'an already-protected local version permits the private metadata transition' );

$GLOBALS['wpdb']->item = visibility_containment_item( 'standalone', 'public' );
$GLOBALS['wpdb']->versions = array( (object) array( 'id' => 5, 'item_id' => 501, 'author_id' => 7, 'source_type' => 'google_drive', 'source_value' => 'drive-encrypted', 'is_encrypted' => 1, 'readiness_status' => 'ready' ) );
$result = $writer->update_item( 501, array( 'title' => 'Visibility test item', 'visibility' => 'private' ) );
visibility_containment_assert( 501 === $result, 'an encrypted provider blob permits the private metadata transition' );

$GLOBALS['wpdb']->item = visibility_containment_item( 'standalone', 'public' );
$GLOBALS['wpdb']->item->thumbnail_path = 'items/item_501/cover.jpg';
$GLOBALS['wpdb']->versions = array();
$GLOBALS['wpdb']->updates = array();
$result = $writer->update_item( 501, array( 'title' => 'Visibility test item', 'visibility' => 'private' ) );
visibility_containment_assert( visibility_containment_error_is( $result, 'free_library_private_storage_transition_required' ), 'a public cover path blocks a misleading private transition' );
visibility_containment_assert( array() === $GLOBALS['wpdb']->updates, 'a public cover path is rejected before the item metadata write' );

// The guard follows the writer: a null cover candidate keeps the stored path
// (the writer uses isset()), and the legacy marker columns are never persisted
// by an ordinary save, so a cleared candidate cannot hide the stored marker.
$GLOBALS['wpdb']->item = visibility_containment_item( 'standalone', 'public' );
$GLOBALS['wpdb']->item->thumbnail_path = 'items/item_501/cover.jpg';
$GLOBALS['wpdb']->versions = array();
$GLOBALS['wpdb']->updates = array();
$result = $writer->update_item( 501, array( 'title' => 'Visibility test item', 'visibility' => 'private', 'thumbnail_path' => null ) );
visibility_containment_assert( visibility_containment_error_is( $result, 'free_library_private_storage_transition_required' ), 'a null cover candidate cannot clear the stored public path for the guard' );
visibility_containment_assert( array() === $GLOBALS['wpdb']->updates, 'the retained public cover path is rejected before the item metadata write' );

foreach ( array( 'thumbnail_id' => 0, 'og_thumbnail_id' => 0, 'thumbnail_gdrive_id' => '' ) as $marker_field => $cleared_value ) {
	$GLOBALS['wpdb']->item = visibility_containment_item( 'standalone', 'public' );
	$GLOBALS['wpdb']->item->{$marker_field} = 'thumbnail_gdrive_id' === $marker_field ? 'drive-public' : 77;
	$GLOBALS['wpdb']->versions = array();
	$GLOBALS['wpdb']->updates = array();
	$result = $writer->update_item( 501, array( 'title' => 'Visibility test item', 'visibility' => 'private', $marker_field => $cleared_value ) );
	visibility_containment_assert( visibility_containment_error_is( $result, 'free_library_private_storage_transition_required' ), "a candidate {$marker_field} cannot override the stored marker for a private transition" );
	visibility_containment_assert( array() === $GLOBALS['wpdb']->updates, "the stored {$marker_field} blocks before the item metadata write" );
}

$GLOBALS['wpdb']->item = visibility_containment_item( 'standalone', 'private' );
$GLOBALS['wpdb']->versions = array();
$GLOBALS['wpdb']->updates = array();
$result = $writer->update_item( 501, array( 'title' => 'Identifier normalization', 'identifier_1' => 'doi: 10.1000/xyz', 'identifier_2' => 'https://doi.org/10.1000/abc' ) );
$identifier_update = end( $GLOBALS['wpdb']->updates )['data'];
visibility_containment_assert( 501 === $result && '10.1000/xyz' === $identifier_update['identifier_1'] && '10.1000/abc' === $identifier_update['identifier_2'], 'DOI URL and scheme spellings are stored as bare identifiers' );

$GLOBALS['wpdb']->item = visibility_containment_item( 'standalone', 'private' );
$GLOBALS['wpdb']->updates = array();
$result = $writer->update_item( 501, array( 'title' => 'Identifier retention', 'identifier_1' => '1234-5678', 'identifier_2' => 'not-a-doi' ) );
$identifier_update = end( $GLOBALS['wpdb']->updates )['data'];
visibility_containment_assert( 501 === $result && '1234-5678' === $identifier_update['identifier_1'] && 'not-a-doi' === $identifier_update['identifier_2'], 'Unchecked identifier values are retained exactly' );

$GLOBALS['wpdb']->item = visibility_containment_item( 'standalone', 'private' );
$GLOBALS['wpdb']->versions = array();
$GLOBALS['wpdb']->updates = array();
$GLOBALS['visibility_local_calls'] = array();
$GLOBALS['visibility_recovery_exists'] = false;
$result = $writer->update_item( 501, array( 'title' => 'Visibility test item', 'visibility' => 'private', 'thumbnail_path' => 'temp/new-cover.jpg' ) );
visibility_containment_assert( 501 === $result, 'an existing private item retains its staged-cover replacement path' );
visibility_containment_assert( in_array( 'upload', $GLOBALS['visibility_local_calls'], true ) && ! in_array( 'move', $GLOBALS['visibility_local_calls'], true ), 'an existing private cover is copied to a unique protected destination without renaming the retry source' );
visibility_containment_assert( $GLOBALS['visibility_copy_reference'] === $GLOBALS['wpdb']->item->thumbnail_path && 0 === strpos( $GLOBALS['visibility_copy_reference'], 'protected-local://' ), 'the existing private cover replacement persists its protected reference' );
visibility_containment_assert( in_array( array( 'delete', 'temp/new-cover.jpg' ), $GLOBALS['visibility_local_calls'], true ), 'a successful staged-cover commit removes its temporary source only after attachment' );
visibility_containment_assert( in_array( array( 'delete', 'protected-local://staged-covers/' . hash( 'sha256', 'temp/new-cover.jpg' ) . '.jpg' ), $GLOBALS['visibility_local_calls'], true ), 'a successful staged-cover commit removes its protected recovery copy after attachment' );
visibility_containment_assert( ! in_array( array( 'delete', 'protected-local://items/item_501/cover-unique.jpg' ), $GLOBALS['visibility_local_calls'], true ), 'a successful staged-cover commit retains its attached unique destination' );

$GLOBALS['wpdb']->item = visibility_containment_item( 'standalone', 'private' );
$GLOBALS['wpdb']->item->post_to_activity = 1;
$GLOBALS['wpdb']->item->source_type = 'legacy-source';
$GLOBALS['wpdb']->item->source_value = 'legacy-value';
$GLOBALS['wpdb']->item->subtitle_source_type = 'legacy-subtitle';
$GLOBALS['wpdb']->item->subtitle_source_value = 'legacy-subtitle-value';
$GLOBALS['wpdb']->item->subtitle_language     = 'fr';
$GLOBALS['wpdb']->item->is_encrypted          = 1;
$GLOBALS['wpdb']->item->original_filename     = 'legacy.pdf';
$GLOBALS['wpdb']->item->youtube_id            = 'legacy-youtube';
$GLOBALS['wpdb']->item->youtube_privacy       = ' Legacy Privacy ';
$GLOBALS['wpdb']->item->title                 = '  Legacy <i>title</i>  ';
$GLOBALS['wpdb']->item->description           = '  <script>legacy</script> description  ';
$GLOBALS['wpdb']->item->publisher             = '  Legacy publisher  ';
$GLOBALS['wpdb']->item->container_title       = '  Legacy journal  ';
$GLOBALS['wpdb']->item->identifier_1          = ' ID 1 ';
$GLOBALS['wpdb']->item->identifier_2          = ' ID 2 ';
$GLOBALS['wpdb']->item->part_detail_1         = ' Vol. 1 ';
$GLOBALS['wpdb']->item->part_detail_2         = ' No. 15 ';
$GLOBALS['wpdb']->item->extent                = ' 13 pages ';
$GLOBALS['wpdb']->item->submission_reason     = '  Legacy reason  ';
$GLOBALS['wpdb']->item->language_code         = 'EN_us';
$GLOBALS['wpdb']->item->sharing_token         = '';
$GLOBALS['wpdb']->item->date_display          = '';
$GLOBALS['wpdb']->item->date_start            = '1952-04-17 12:34:56';
$GLOBALS['wpdb']->item->date_end              = '1952-04-17 23:59:59';
$GLOBALS['wpdb']->versions                    = array();
$GLOBALS['wpdb']->updates                     = array();
$GLOBALS['visibility_local_calls']            = array();
$GLOBALS['visibility_recovery_exists']        = false;
$GLOBALS['visibility_token_calls']            = 0;
$cover_preserved_fields                       = array(
	'title',
	'description',
	'publisher',
	'container_title',
	'identifier_1',
	'identifier_2',
	'part_detail_1',
	'part_detail_2',
	'extent',
	'submission_reason',
	'language_code',
	'visibility',
	'sharing_token',
	'youtube_privacy',
	'date_display',
	'date_start',
	'date_end',
	'post_to_activity',
	'source_type',
	'source_value',
	'subtitle_source_type',
	'subtitle_source_value',
	'subtitle_language',
	'is_encrypted',
	'original_filename',
	'youtube_id',
);
$cover_before = array();
foreach ( $cover_preserved_fields as $field ) $cover_before[ $field ] = $GLOBALS['wpdb']->item->{$field};
$cover_version = (object) array(
	'id'               => 20,
	'item_id'          => 501,
	'source_type'      => 'google_drive',
	'source_value'     => 'drive-pdf-20',
	'is_encrypted'     => 1,
	'file_type'        => 'pdf',
	'readiness_status' => 'ready',
	'source_hash'      => str_repeat( 'a', 64 ),
);
$GLOBALS['wpdb']->versions = array( $cover_version );
$GLOBALS['wpdb']->row_queries = array();
$cover_source_fingerprint = Free_Library_Item_PDF_Cover_Service::version_source_fingerprint( 501, 20, $cover_version );
$cover_extra = array(
	Free_Library_Item_PDF_Cover_Service::PROVENANCE_KEY => array(
		'version_id'   => 20,
		'fingerprint'  => $cover_source_fingerprint,
		'cover_sha256' => str_repeat( 'b', 64 ),
	),
);
$cover_subtitle_count         = count( array_keys( $GLOBALS['visibility_followup_events'], 'subtitle', true ) );
$cover_only_result            = $writer->update_item(
	501,
	array(
		'thumbnail_path'    => 'free-library/temp/new-cover.jpg',
		'extra_data'        => $cover_extra,
		'expected_revision' => 4,
	),
	array(
		'operation'          => 'item_pdf_cover',
		'source_fingerprint' => $cover_source_fingerprint,
		'version_id'         => 20,
	)
);
$cover_only_extra = json_decode( (string) $GLOBALS['wpdb']->item->extra_data, true );
$cover_after = array();
foreach ( $cover_preserved_fields as $field ) $cover_after[ $field ] = $GLOBALS['wpdb']->item->{$field};
visibility_containment_assert( 501 === $cover_only_result, 'the exact internal item PDF-cover operation remains writable' );
visibility_containment_assert( count( array_keys( $GLOBALS['visibility_followup_events'], 'subtitle', true ) ) === $cover_subtitle_count, 'cover-only attachment does not schedule subtitle work despite a retained legacy YouTube value' );
visibility_containment_assert( $cover_before === $cover_after, 'cover-only attachment preserves every unrelated catalogue field byte-for-byte' );
visibility_containment_assert( 0 === $GLOBALS['visibility_token_calls'], 'cover-only attachment does not generate an incidental private sharing token' );
visibility_containment_assert( '1952-04-17 12:34:56' === $GLOBALS['wpdb']->item->date_start && '' === $GLOBALS['wpdb']->item->date_display, 'cover-only attachment preserves exact legacy display and sort dates' );
visibility_containment_assert( 1 === (int) $GLOBALS['wpdb']->item->post_to_activity, 'cover-only attachment does not publish or clear pending activity state' );
visibility_containment_assert( 'legacy-source' === $GLOBALS['wpdb']->item->source_type && 'legacy-value' === $GLOBALS['wpdb']->item->source_value && 'legacy-subtitle' === $GLOBALS['wpdb']->item->subtitle_source_type && 'legacy-subtitle-value' === $GLOBALS['wpdb']->item->subtitle_source_value && 'fr' === $GLOBALS['wpdb']->item->subtitle_language && 1 === (int) $GLOBALS['wpdb']->item->is_encrypted && 'legacy.pdf' === $GLOBALS['wpdb']->item->original_filename && 'legacy-youtube' === $GLOBALS['wpdb']->item->youtube_id, 'cover-only attachment preserves every unrelated compatibility media field' );
visibility_containment_assert( 1 === preg_match( '/^[a-f0-9]{64}$/', $cover_only_extra[ Free_Library_Item_PDF_Cover_Service::PROVENANCE_KEY ]['cover_identity'] ?? '' ), 'cover-only attachment atomically binds an opaque identity for the final cover tuple' );
visibility_containment_assert( (bool) array_filter( $GLOBALS['wpdb']->row_queries, static function ( $query ) { return false !== strpos( $query, 'wp_free_library_item_versions' ) && false !== strpos( $query, 'FOR UPDATE' ); } ), 'cover-only attachment locks the exact version before its item CAS' );

$pdf_db               = $GLOBALS['wpdb'];
$pdf_original_item    = clone $pdf_db->item;
$pdf_original_updates = $pdf_db->updates;
$pdf_marker_fields    = array( 'thumbnail_id', 'thumbnail_gdrive_id', 'og_thumbnail_id' );
$pdf_marker_cases     = array(
	'positive' => array(
		'thumbnail_id'        => 71,
		'thumbnail_gdrive_id' => 'retained-pdf-marker',
		'og_thumbnail_id'     => 73,
	),
	'null'     => array(
		'thumbnail_id'        => null,
		'thumbnail_gdrive_id' => null,
		'og_thumbnail_id'     => null,
	),
	'absent'   => null,
	'drift'    => array(
		'thumbnail_id'        => 81,
		'thumbnail_gdrive_id' => 'fresh-pdf-marker',
		'og_thumbnail_id'     => 83,
	),
);
foreach ( $pdf_marker_cases as $pdf_marker_case => $current_marker_values ) {
	$pdf_item = visibility_containment_item( 'standalone', 'private' );
	if ( 'positive' === $pdf_marker_case ) {
		foreach ( $current_marker_values as $field => $value ) {
			$pdf_item->{$field} = $value;
		}
	} elseif ( 'null' === $pdf_marker_case ) {
		foreach ( $current_marker_values as $field => $value ) {
			$pdf_item->{$field} = $value;
		}
	} elseif ( 'absent' === $pdf_marker_case ) {
		foreach ( $pdf_marker_fields as $field ) {
			unset( $pdf_item->{$field} );
		}
	} elseif ( 'drift' === $pdf_marker_case ) {
		$pdf_item->thumbnail_id        = 31;
		$pdf_item->thumbnail_gdrive_id = 'stale-pdf-marker';
		$pdf_item->og_thumbnail_id     = 33;
	}
	$pdf_marker_preimage = array_intersect_key( get_object_vars( $pdf_item ), array_fill_keys( $pdf_marker_fields, true ) );
	visibility_reset_primary_write_case( $pdf_item );
	$pdf_db->versions = array( $cover_version );
	if ( 'drift' === $pdf_marker_case ) {
		$pdf_db->item_read_mode   = 'clone';
		$pdf_db->pdf_marker_drift = $current_marker_values;
	}
	$result                    = $writer->update_item(
		501,
		array(
			'thumbnail_path'    => 'free-library/temp/new-cover.jpg',
			'extra_data'        => $cover_extra,
			'expected_revision' => 4,
		),
		array(
			'operation'          => 'item_pdf_cover',
			'source_fingerprint' => $cover_source_fingerprint,
			'version_id'         => 20,
		)
	);
	$pdf_after_extra           = json_decode( (string) $pdf_db->item->extra_data, true );
	$pdf_marker_after          = array_intersect_key( get_object_vars( $pdf_db->item ), array_fill_keys( $pdf_marker_fields, true ) );
	$pdf_expected_marker_after = 'drift' === $pdf_marker_case ? $current_marker_values : $pdf_marker_preimage;
	$pdf_expected_identity     = Free_Library_Item_PDF_Cover_Service::cover_identity_fingerprint( $pdf_db->item, $cover_source_fingerprint );
	$pdf_prepared              = array_map(
		static function ( $query ) {
			return str_replace( '`', '', $query );
		},
		$pdf_db->common_cover_prepared
	);
	$pdf_marker_writes         = array_filter(
		$pdf_db->updates,
		static function ( $update ) use ( $pdf_marker_fields ) {
			return is_array( $update['data'] ?? null ) && array_intersect( $pdf_marker_fields, array_keys( $update['data'] ) );
		}
	);
	$pdf_cover_write_queries   = array_values(
		array_filter(
			$pdf_prepared,
			static function ( $query ) {
				return str_starts_with( $query, 'UPDATE wp_free_library_items SET ' );
			}
		)
	);
	$pdf_version_lock_position = null;
	$pdf_item_lock_position    = null;
	foreach ( $pdf_db->row_queries as $query_position => $query ) {
		if ( null === $pdf_version_lock_position && false !== strpos( $query, 'wp_free_library_item_versions' ) && false !== strpos( $query, 'FOR UPDATE' ) ) {
			$pdf_version_lock_position = $query_position;
		}
		if ( null === $pdf_item_lock_position && 'SELECT * FROM wp_free_library_items WHERE id = 501 FOR UPDATE' === $query ) {
			$pdf_item_lock_position = $query_position;
		}
	}
	visibility_containment_assert(
		501 === $result
		&& $pdf_db->item->thumbnail_path === $pdf_db->item->og_image_path
		&& hash_equals( (string) $GLOBALS['visibility_copy_reference'], (string) $pdf_db->item->thumbnail_path )
		&& $cover_source_fingerprint === $pdf_after_extra[ Free_Library_Item_PDF_Cover_Service::PROVENANCE_KEY ]['fingerprint']
		&& str_repeat( 'b', 64 ) === $pdf_after_extra[ Free_Library_Item_PDF_Cover_Service::PROVENANCE_KEY ]['cover_sha256']
		&& $pdf_expected_identity === $pdf_after_extra[ Free_Library_Item_PDF_Cover_Service::PROVENANCE_KEY ]['cover_identity'],
		$pdf_marker_case . ' PDF identity matches the real helper over the persisted path and current marker tuple'
	);
	visibility_containment_assert(
		$pdf_expected_marker_after === $pdf_marker_after
		&& array() === $pdf_marker_writes
		&& 1 === count( $pdf_cover_write_queries )
		&& false === strpos( $pdf_cover_write_queries[0], 'thumbnail_id' )
		&& false === strpos( $pdf_cover_write_queries[0], 'thumbnail_gdrive_id' )
		&& false === strpos( $pdf_cover_write_queries[0], 'og_thumbnail_id' ),
		$pdf_marker_case . ' PDF persistence retains marker fields without writing their columns'
	);
	visibility_containment_assert(
		3 === count( $pdf_prepared )
		&& 'SELECT * FROM wp_free_library_items WHERE id = 501 FOR UPDATE' === $pdf_prepared[0]
		&& 'SELECT id, thumbnail_path, og_image_path, extra_data FROM wp_free_library_items WHERE id = 501 FOR UPDATE' === $pdf_prepared[2]
		&& array( 1 ) === $pdf_db->pdf_current_read_primary_write_counts
		&& is_int( $pdf_version_lock_position ) && is_int( $pdf_item_lock_position ) && $pdf_version_lock_position < $pdf_item_lock_position
		&& false === $pdf_db->suppress_errors( false )
		&& null === $pdf_db->transaction_item,
		$pdf_marker_case . ' PDF cover identity reads the current row under lock and completes its owned transaction'
	);
	if ( 'drift' === $pdf_marker_case ) {
		$pdf_stale_identity = Free_Library_Item_PDF_Cover_Service::cover_identity_fingerprint(
			array(
				'thumbnail_path'      => $pdf_db->item->thumbnail_path,
				'thumbnail_id'        => $pdf_marker_preimage['thumbnail_id'] ?? 0,
				'thumbnail_gdrive_id' => $pdf_marker_preimage['thumbnail_gdrive_id'] ?? '',
				'og_image_path'       => $pdf_db->item->og_image_path,
				'og_thumbnail_id'     => $pdf_marker_preimage['og_thumbnail_id'] ?? 0,
			),
			$cover_source_fingerprint
		);
		visibility_containment_assert(
			$current_marker_values === $pdf_marker_after
			&& $pdf_expected_identity !== $pdf_stale_identity,
			'PDF identity uses the locked row after marker drift instead of the earlier item-read snapshot'
		);
	}
}

$pdf_identity_faults = array();
foreach ( array( 'false', 'throw', 'diagnostic', 'empty', 'nonstring' ) as $pdf_fault_mode ) {
	$pdf_identity_faults[] = array( 'pdf-current-prepare', $pdf_fault_mode );
}
foreach ( array( 'false', 'throw', 'diagnostic', 'null', 'malformed', 'row-malformed', 'missing-id', 'wrong-identity', 'array-row' ) as $pdf_fault_mode ) {
	$pdf_identity_faults[] = array( 'pdf-current-read', $pdf_fault_mode );
}
foreach ( $pdf_identity_faults as $pdf_identity_fault ) {
	list( $pdf_fault_boundary, $pdf_fault_mode ) = $pdf_identity_fault;
	$pdf_fault_item                              = visibility_containment_item( 'standalone', 'private' );
	$pdf_fault_item->thumbnail_id                = 91;
	$pdf_fault_item->thumbnail_gdrive_id         = 'retained-fault-marker';
	$pdf_fault_item->og_thumbnail_id             = null;
	visibility_reset_primary_write_case( $pdf_fault_item );
	$pdf_db->versions                            = array( $cover_version );
	$pdf_db->cover_faults[ $pdf_fault_boundary ] = $pdf_fault_mode;
	$pdf_fault_preimage                          = wp_json_encode( $pdf_db->item );
	$pdf_fault_marker_preimage                   = array_intersect_key( get_object_vars( $pdf_db->item ), array_fill_keys( $pdf_marker_fields, true ) );
	$pdf_previous_suppression                    = $pdf_db->suppress_errors( true );
	$pdf_fault_result                            = $writer->update_item(
		501,
		array(
			'thumbnail_path'    => 'free-library/temp/new-cover.jpg',
			'extra_data'        => $cover_extra,
			'expected_revision' => 4,
		),
		array(
			'operation'          => 'item_pdf_cover',
			'source_fingerprint' => $cover_source_fingerprint,
			'version_id'         => 20,
		)
	);
	$pdf_fault_after                             = wp_json_encode( $pdf_db->item );
	$pdf_fault_label                             = $pdf_fault_boundary . '/' . $pdf_fault_mode;
	$pdf_fault_marker_after                      = array_intersect_key( get_object_vars( $pdf_db->item ), array_fill_keys( $pdf_marker_fields, true ) );
	$pdf_fault_marker_writes                     = array_filter(
		$pdf_db->updates,
		static function ( $update ) use ( $pdf_marker_fields ) {
			return is_array( $update['data'] ?? null ) && array_intersect( $pdf_marker_fields, array_keys( $update['data'] ) );
		}
	);
	$pdf_fault_cover_updates                     = array_filter(
		$pdf_db->common_cover_prepared,
		static function ( $query ) {
			return str_starts_with( $query, 'UPDATE `wp_free_library_items` SET ' );
		}
	);
	$pdf_expected_lock_reads                     = 'pdf-current-read' === $pdf_fault_boundary ? array( 1 ) : array();
	visibility_containment_assert(
		visibility_containment_error_is( $pdf_fault_result, 'item_pdf_cover_provenance_invalid' )
		&& array( 'status' => 500 ) === $pdf_fault_result->get_error_data()
		&& 'The generated cover provenance could not be bound safely.' === $pdf_fault_result->get_error_message(),
		$pdf_fault_label . ' returns the finite PDF provenance refusal'
	);
	visibility_containment_assert(
		is_string( $pdf_fault_after )
		&& hash_equals( $pdf_fault_preimage, $pdf_fault_after )
		&& $pdf_fault_marker_preimage === $pdf_fault_marker_after
		&& $pdf_expected_lock_reads === $pdf_db->pdf_current_read_primary_write_counts
		&& array( 'START TRANSACTION', 'ROLLBACK AND NO CHAIN NO RELEASE' ) === $pdf_db->ownership_controls
		&& null === $pdf_db->transaction_item,
		$pdf_fault_label . ' rolls back metadata and retains the exact cover-marker preimage'
	);
	visibility_containment_assert(
		array() === $pdf_fault_marker_writes
		&& array() === $pdf_fault_cover_updates
		&& 0 === $GLOBALS['visibility_cover_queue_calls']
		&& 0 === $GLOBALS['visibility_save_versions_calls']
		&& 1 === $GLOBALS['visibility_owned_deletes']
		&& 1 === $GLOBALS['visibility_ownership_releases']
		&& true === $pdf_db->suppress_errors( $pdf_previous_suppression ),
		$pdf_fault_label . ' stops provenance and later effects, compensates its held copy, and restores diagnostics'
	);
}

$pdf_db->item    = $pdf_original_item;
$pdf_db->updates = $pdf_original_updates;

$cover_update_count = count( $GLOBALS['wpdb']->updates );
$GLOBALS['wpdb']->versions = array();
$cover_version_race = $writer->update_item(
	501,
	array(
		'thumbnail_path'    => 'free-library/temp/new-cover.jpg',
		'extra_data'        => $cover_extra,
		'expected_revision' => 5,
	),
	array(
		'operation'          => 'item_pdf_cover',
		'source_fingerprint' => $cover_source_fingerprint,
		'version_id'         => 20,
	)
);
visibility_containment_assert( visibility_containment_error_is( $cover_version_race, 'item_pdf_cover_version_changed' ), 'a PDF deleted after rendering but before the writer transaction cannot acquire cover provenance' );
visibility_containment_assert( 5 === (int) $GLOBALS['wpdb']->item->content_revision && $cover_update_count === count( $GLOBALS['wpdb']->updates ), 'the version race aborts before either item write' );

$cover_invalid_payload = $writer->update_item(
	501,
	array(
		'thumbnail_path'    => 'free-library/temp/new-cover.jpg',
		'extra_data'        => $cover_extra,
		'expected_revision' => 5,
		'title'             => 'Smuggled metadata mutation',
	),
	array(
		'operation'          => 'item_pdf_cover',
		'source_fingerprint' => $cover_source_fingerprint,
		'version_id'         => 20,
	)
);
visibility_containment_assert( visibility_containment_error_is( $cover_invalid_payload, 'item_pdf_cover_payload_invalid' ), 'the internal cover writer rejects any accompanying metadata mutation' );

$cover_nonstaged_payload = $writer->update_item(
	501,
	array(
		'thumbnail_path'    => 'protected-local://items/item_501/not-a-stage.jpg',
		'extra_data'        => $cover_extra,
		'expected_revision' => 5,
	),
	array(
		'operation'          => 'item_pdf_cover',
		'source_fingerprint' => $cover_source_fingerprint,
		'version_id'         => 20,
	)
);
visibility_containment_assert( visibility_containment_error_is( $cover_nonstaged_payload, 'item_pdf_cover_payload_invalid' ), 'the internal cover writer cannot bypass its version-locked transaction with a non-staged reference' );

$GLOBALS['wpdb']->item = visibility_containment_item( 'standalone', 'private' );
$GLOBALS['wpdb']->item->thumbnail_path = 'protected-local://items/item_501/original-cover.jpg';
$GLOBALS['wpdb']->versions = array();
$GLOBALS['wpdb']->updates = array();
$GLOBALS['visibility_local_calls'] = array();
$GLOBALS['visibility_recovery_exists'] = false;
$GLOBALS['visibility_upload_result'] = new WP_Error( 'forced_cover_copy_failure', 'Forced cover copy failure.' );
$result = $writer->update_item( 501, array( 'title' => 'Changed title must roll back', 'visibility' => 'private', 'thumbnail_path' => 'free-library/temp/new-cover.jpg' ) );
visibility_containment_assert( visibility_containment_error_is( $result, 'library_cover_migration_storage_failed' ), 'a failed staged-cover copy fails the item write explicitly' );
visibility_containment_assert( in_array( 'upload', $GLOBALS['visibility_local_calls'], true ), 'the failed staged-cover replacement reaches exactly the storage copy boundary' );
visibility_containment_assert( 'protected-local://items/item_501/original-cover.jpg' === $GLOBALS['wpdb']->item->thumbnail_path, 'a failed staged-cover copy preserves the existing protected cover' );
visibility_containment_assert( 'Visibility test item' === $GLOBALS['wpdb']->item->title && 4 === (int) $GLOBALS['wpdb']->item->content_revision, 'a failed staged-cover copy rolls back the accompanying metadata and revision write' );
foreach ( $GLOBALS['wpdb']->updates as $update ) {
	visibility_containment_assert( 'free-library/temp/new-cover.jpg' !== ( $update['data']['thumbnail_path'] ?? '' ), 'a staged cover path is never persisted before its storage copy succeeds' );
}

$GLOBALS['wpdb']->item = visibility_containment_item( 'standalone', 'private' );
$GLOBALS['wpdb']->item->thumbnail_path = 'free-library/temp/legacy-public-cover.jpg';
$GLOBALS['wpdb']->versions = array();
$GLOBALS['wpdb']->updates = array();
$GLOBALS['visibility_local_calls'] = array();
$GLOBALS['visibility_recovery_exists'] = false;
$result = $writer->update_item( 501, array( 'title' => 'Visibility test item', 'visibility' => 'private', 'thumbnail_path' => 'free-library/temp/new-cover.jpg' ) );
visibility_containment_assert( visibility_containment_error_is( $result, 'library_cover_migration_storage_failed' ), 'a failed replacement of a legacy public temp cover still fails explicitly' );
visibility_containment_assert( '' === $GLOBALS['wpdb']->item->thumbnail_path, 'a legacy public temp cover is durably detached before the replacement transaction' );
$GLOBALS['visibility_upload_result'] = 'protected-local://items/item_501/cover-unique.jpg';

$GLOBALS['wpdb']->item = visibility_containment_item( 'standalone', 'private' );
$GLOBALS['wpdb']->item->thumbnail_path = 'protected-local://items/item_501/original-cover.jpg';
$GLOBALS['wpdb']->versions = array();
$GLOBALS['wpdb']->updates = array();
$GLOBALS['visibility_local_calls'] = array();
$GLOBALS['visibility_recovery_exists'] = false;
$GLOBALS['visibility_delete_failure_reference'] = 'free-library/temp/new-cover.jpg';
$result = $writer->update_item( 501, array( 'title' => 'Private cleanup must precede commit', 'visibility' => 'private', 'thumbnail_path' => 'free-library/temp/new-cover.jpg' ) );
visibility_containment_assert( visibility_containment_error_is( $result, 'library_cover_public_stage_cleanup_failed' ), 'a private attachment fails before commit when its public temp source cannot be removed' );
visibility_containment_assert( 'protected-local://items/item_501/original-cover.jpg' === $GLOBALS['wpdb']->item->thumbnail_path && 'Visibility test item' === $GLOBALS['wpdb']->item->title, 'public-stage cleanup failure rolls back metadata and preserves the protected old cover' );
visibility_containment_assert( ! in_array( array( 'upload', 'items/item_501/', 'cover.jpg' ), $GLOBALS['visibility_local_calls'], true ), 'public-stage cleanup failure never copies or binds a final private cover' );
visibility_containment_assert( true === $GLOBALS['visibility_recovery_exists'], 'public-stage cleanup failure establishes a protected retry copy before refusing the private commit' );
$GLOBALS['visibility_delete_failure_reference'] = null;

$GLOBALS['wpdb']->item = visibility_containment_item( 'standalone', 'private' );
$GLOBALS['wpdb']->item->thumbnail_path = 'protected-local://items/item_501/original-cover.jpg';
$GLOBALS['wpdb']->versions = array();
$GLOBALS['wpdb']->updates = array();
$GLOBALS['wpdb']->fail_cover_update = true;
$GLOBALS['visibility_local_calls'] = array();
$GLOBALS['visibility_recovery_exists'] = false;
$result = $writer->update_item( 501, array( 'title' => 'Changed title must roll back', 'visibility' => 'private', 'thumbnail_path' => 'free-library/temp/new-cover.jpg' ) );
visibility_containment_assert( visibility_containment_error_is( $result, 'library_cover_migration_update_failed' ), 'a final cover-reference update failure is explicit' );
visibility_containment_assert( 'protected-local://items/item_501/original-cover.jpg' === $GLOBALS['wpdb']->item->thumbnail_path && 'Visibility test item' === $GLOBALS['wpdb']->item->title, 'a final cover-reference update failure rolls back item metadata and preserves the old unique cover' );
visibility_containment_assert( ! is_file( $GLOBALS['visibility_copy_path'] ) && ! is_resource( $GLOBALS['visibility_copy_handle'] ), 'a proved rollback compensates the unreferenced held staged destination and releases its receipt' );
visibility_containment_assert( in_array( array( 'delete', 'free-library/temp/new-cover.jpg' ), $GLOBALS['visibility_local_calls'], true ) && ! in_array( array( 'delete', $visibility_recovery_ref ), $GLOBALS['visibility_local_calls'], true ), 'a known pre-commit database failure removes the public temp source but retains the protected retry copy' );
$GLOBALS['wpdb']->fail_cover_update = false;

$GLOBALS['wpdb']->item = visibility_containment_item( 'standalone', 'private' );
$GLOBALS['wpdb']->item->thumbnail_path = 'protected-local://items/item_501/original-cover.jpg';
$GLOBALS['wpdb']->versions = array();
$GLOBALS['wpdb']->updates = array();
$GLOBALS['wpdb']->fail_commit = true;
$GLOBALS['visibility_local_calls'] = array();
$GLOBALS['visibility_recovery_exists'] = false;
$result = $writer->update_item( 501, array( 'title' => 'Changed title has ambiguous commit', 'visibility' => 'private', 'thumbnail_path' => 'free-library/temp/new-cover.jpg' ) );
visibility_containment_assert( visibility_containment_error_is( $result, 'library_cover_migration_commit_failed' ), 'an ambiguous staged-cover commit is explicit' );
visibility_containment_assert( 'protected-local://items/item_501/original-cover.jpg' === $GLOBALS['wpdb']->item->thumbnail_path, 'the local rollback model preserves the old cover reference on commit failure' );
visibility_containment_assert( in_array( array( 'delete', 'free-library/temp/new-cover.jpg' ), $GLOBALS['visibility_local_calls'], true ) && ! in_array( array( 'delete', 'protected-local://items/item_501/cover-unique.jpg' ), $GLOBALS['visibility_local_calls'], true ) && ! in_array( array( 'delete', $visibility_recovery_ref ), $GLOBALS['visibility_local_calls'], true ), 'ambiguous commit removes the public temp source while retaining both protected copies' );
$GLOBALS['wpdb']->fail_commit = false;

$GLOBALS['wpdb']->item = visibility_containment_item( 'standalone', 'public' );
$GLOBALS['wpdb']->versions = array( (object) array( 'id' => 91, 'item_id' => 900, 'author_id' => 8, 'source_type' => 'local_file', 'source_value' => 'items/item_900/shared.pdf', 'is_encrypted' => 0, 'readiness_status' => 'ready' ) );
$GLOBALS['wpdb']->updates = array();
$result = $writer->update_item( 501, array( 'title' => 'Visibility test item', 'visibility' => 'private', 'versions' => array( array( 'id' => 91 ) ) ) );
visibility_containment_assert( visibility_containment_error_is( $result, 'rest_forbidden_version_reference' ), 'a foreign claimed version preserves its authorization error before storage classification' );
visibility_containment_assert( array() === $GLOBALS['wpdb']->updates, 'a foreign claimed version is rejected before the item metadata write' );

$GLOBALS['wpdb']->item = visibility_containment_item( 'standalone', 'public' );
$GLOBALS['wpdb']->versions = array( (object) array( 'id' => 92, 'item_id' => 0, 'author_id' => 7, 'source_type' => 'local_file', 'source_value' => 'items/staging/public.pdf', 'is_encrypted' => 0, 'readiness_status' => 'ready' ) );
$GLOBALS['wpdb']->updates = array();
$result = $writer->update_item( 501, array( 'title' => 'Visibility test item', 'visibility' => 'private', 'versions' => array( array( 'id' => 92 ) ) ) );
visibility_containment_assert( visibility_containment_error_is( $result, 'free_library_private_storage_transition_required' ), 'an authorized staged public-backed version is rejected before the private metadata transition' );
visibility_containment_assert( array() === $GLOBALS['wpdb']->updates, 'an unsafe staged version cannot leave a partial private item update' );

$GLOBALS['wpdb']->item = visibility_containment_item( 'standalone', 'public' );
$GLOBALS['wpdb']->versions = array();
$GLOBALS['wpdb']->updates = array();
$result = $writer->update_item( 501, array( 'title' => 'Visibility test item', 'visibility' => 'private', 'extra_data' => array( 'cover_derivatives' => array( 'source_path' => 'items/item_501/request-cover.jpg' ) ) ) );
visibility_containment_assert( visibility_containment_error_is( $result, 'free_library_private_storage_transition_required' ), 'a request-supplied public derivative source is checked before the private transition' );
visibility_containment_assert( array() === $GLOBALS['wpdb']->updates, 'a request-supplied public derivative source is rejected before the item metadata write' );

$GLOBALS['wpdb']->item = visibility_containment_item( 'standalone', 'public' );
$GLOBALS['wpdb']->versions = array();
$GLOBALS['wpdb']->versions_query_failed = true;
$GLOBALS['wpdb']->updates = array();
$result = $writer->update_item( 501, array( 'title' => 'Visibility test item', 'visibility' => 'private' ) );
visibility_containment_assert( visibility_containment_error_is( $result, 'free_library_private_storage_preflight_failed' ), 'a failed storage-reference query fails the private transition closed' );
visibility_containment_assert( array() === $GLOBALS['wpdb']->updates, 'a failed storage-reference query cannot reach the item metadata write' );
$GLOBALS['wpdb']->versions_query_failed = false;
$GLOBALS['wpdb']->last_error = '';

foreach ( array( 'owned' => 'library_item_managed_by_lms', 'missing_mode' => 'library_item_lms_marker_reconciliation_required', 'ambiguous' => 'library_item_lms_marker_reconciliation_required' ) as $kind => $error_code ) {
	$GLOBALS['wpdb']->item = visibility_containment_item( $kind, 'public' );
	$GLOBALS['wpdb']->versions = array();
	$GLOBALS['wpdb']->updates = array();
	$GLOBALS['visibility_local_calls'] = array();
	$GLOBALS['visibility_attachment_calls'] = array();

	$result = $writer->update_item( 501, array( 'title' => 'Blocked item', 'visibility' => 'private' ) );
	visibility_containment_assert( visibility_containment_error_is( $result, $error_code ), "{$kind} item retains its fail-closed write error" );
	visibility_containment_assert( array() === $GLOBALS['wpdb']->updates, "{$kind} item is rejected before a metadata write" );
	visibility_containment_assert( array() === $GLOBALS['visibility_local_calls'], "{$kind} item rejection never reaches storage" );
}

$GLOBALS['wpdb']->item = null;
$GLOBALS['wpdb']->insert_id = 0;
$GLOBALS['wpdb']->updates = array();
$GLOBALS['visibility_local_calls'] = array();
$GLOBALS['visibility_save_versions_calls'] = 0;
$GLOBALS['visibility_recovery_exists'] = false;
$GLOBALS['visibility_upload_result'] = new WP_Error( 'forced_cover_copy_failure', 'Forced cover copy failure.' );
$GLOBALS['editorial_writer_authorized'] = true;
$result = $writer->create_item(
	array(
		'title'          => 'New item must roll back',
		'visibility'     => 'private',
		'thumbnail_path' => 'free-library/temp/new-cover.jpg',
		'versions'       => array(
			array( 'source_type' => 'local_file', 'source_value' => 'protected-local://staged/book.pdf', 'file_type' => 'pdf' ),
		),
	)
);
visibility_containment_assert( visibility_containment_error_is( $result, 'library_cover_migration_storage_failed' ), 'a failed staged-cover copy fails a new item explicitly' );
visibility_containment_assert( null === $GLOBALS['wpdb']->item, 'a failed staged-cover copy rolls back the new item row instead of leaving a duplicate-prone coverless item' );
visibility_containment_assert( 0 === $GLOBALS['visibility_save_versions_calls'], 'a failed staged-cover copy stops before attaching new-item versions' );
$GLOBALS['editorial_writer_authorized'] = false;
$GLOBALS['visibility_upload_result'] = 'protected-local://items/item_501/cover-unique.jpg';

// Exercise the real writer, not merely the recommendation helper.
$GLOBALS['wpdb']->item = visibility_containment_item( 'standalone', 'public' );
$GLOBALS['wpdb']->item->is_recommendation = 1;
$GLOBALS['wpdb']->item->extra_data = wp_json_encode( array( 'custom_field' => 'retained' ) );
$GLOBALS['wpdb']->versions = array();
$GLOBALS['wpdb']->updates = array();
$GLOBALS['editorial_writer_authorized'] = true;
$result = $writer->update_item( 501, array(
    'recommendation_kind' => 'editorial',
    'recommendation_provider_name' => 'Example Institute',
    'recommendation_provider_url' => 'https://provider.example/',
) );
visibility_containment_assert( ! is_wp_error( $result ), 'canonical writer accepts authorised typed editorial metadata' );
$editorial_meta = json_decode( $GLOBALS['wpdb']->item->extra_data, true );
visibility_containment_assert( 'editorial' === ( $editorial_meta['recommendation_v1']['kind'] ?? '' ), 'canonical writer persists the editorial provenance envelope' );
visibility_containment_assert( 'retained' === ( $editorial_meta['custom_field'] ?? '' ), 'editorial conversion preserves unrelated dynamic fields' );
$result = $writer->update_item( 501, array( 'title' => 'Updated editorial title', 'extra_data' => array( 'custom_field' => 'changed' ) ) );
visibility_containment_assert( ! is_wp_error( $result ), 'ordinary curator metadata changes remain supported' );
visibility_containment_assert( 'editorial' === Free_Library_Recommendations::kind( $GLOBALS['wpdb']->item ), 'unrelated extra_data replacement cannot erase editorial status' );
$GLOBALS['editorial_writer_authorized'] = false;
$GLOBALS['wpdb']->updates = array();
$GLOBALS['visibility_local_calls'] = array();
$result = $writer->update_item( 501, array( 'title' => 'Unauthorised overwrite' ) );
visibility_containment_assert( visibility_containment_error_is( $result, 'editorial_recommendation_forbidden' ), 'canonical writer rejects ordinary-owner edits to editorial material' );
visibility_containment_assert( array() === $GLOBALS['wpdb']->updates && array() === $GLOBALS['visibility_local_calls'], 'editorial authorisation fails before metadata or storage side effects' );

$GLOBALS['wpdb']->item = visibility_containment_item( 'standalone', 'public' );
foreach ( array( 'structure', 'auxiliary', 'related_materials', 'children' ) as $bucket ) {
    $GLOBALS['wpdb']->updates = array();
    $nested = array( 'title' => 'Parent', $bucket => array( array( 'title' => 'Forged child', 'is_recommendation' => true, 'recommendation_kind' => 'editorial' ) ) );
    $result = $writer->update_item( 501, $nested );
    visibility_containment_assert( visibility_containment_error_is( $result, 'editorial_recommendation_forbidden' ), 'nested editorial claims fail before writes through ' . $bucket );
    visibility_containment_assert( array() === $GLOBALS['wpdb']->updates, 'nested editorial rejection cannot leave a parent metadata write' );
}

// Exercise primary persistence failures through the actual save_item_logic
// boundary while leaving public policy/preflight behavior covered above.
$GLOBALS['editorial_writer_authorized'] = true;
$primary_save_logic = new ReflectionMethod( Free_Library_Item_Write_Service::class, 'save_item_logic' );

visibility_reset_primary_write_case( visibility_containment_item( 'standalone', 'public' ) );
$GLOBALS['wpdb']->insert_id = 501;
$GLOBALS['wpdb']->insert_mode = 'false';
$result = visibility_run_primary_save_logic( $writer, $primary_save_logic, array( 'title' => 'Create with failed insert' ) );
visibility_containment_assert( visibility_item_save_failed( $result ), 'a failed insert is rejected when insert_id begins with a stale positive value' );
visibility_containment_assert( 0 === $GLOBALS['wpdb']->insert_id, 'the writer clears stale insert_id before attempting the create' );
visibility_containment_assert(
	visibility_expected_recovery_data( array( 'status' => 500 ), null, 'save' ) === $result->get_error_data()
	&& array( 'cache' ) === $GLOBALS['visibility_followup_events']
	&& array() === $GLOBALS['wpdb']->failed_activity_queries,
	'An unacknowledged create with no proved identity invalidates cache once and reports a null recovery ID.'
);

foreach ( array( 'zero', 'throw', 'last_error', 'malformed_result' ) as $insert_mode ) {
	visibility_reset_primary_write_case( null );
	$GLOBALS['wpdb']->insert_id = 501;
	$GLOBALS['wpdb']->insert_mode = $insert_mode;
	$result = visibility_run_primary_save_logic( $writer, $primary_save_logic, array( 'title' => 'Failed insert ' . $insert_mode ) );
	visibility_containment_assert( visibility_item_save_failed( $result ), 'insert result ' . $insert_mode . ' fails with the generic save error' );
	visibility_containment_assert( 1 === $GLOBALS['wpdb']->insert_calls, 'insert result ' . $insert_mode . ' attempts only one primary insert' );
	visibility_containment_assert(
		visibility_expected_recovery_data( array( 'status' => 500 ), null, 'save' ) === $result->get_error_data()
		&& array( 'cache' ) === $GLOBALS['visibility_followup_events']
		&& array() === $GLOBALS['wpdb']->failed_activity_queries,
		'Unacknowledged create result ' . $insert_mode . ' does not guess a recovery ID or read provider state.'
	);
}

// A failed create response never turns an insert ID into a recovery identity.
foreach ( array( 'false_applied', 'throw_applied' ) as $insert_mode ) {
	visibility_reset_primary_write_case( null );
	$GLOBALS['wpdb']->insert_id_after_insert = 609;
	$GLOBALS['wpdb']->insert_mode            = $insert_mode;
	$GLOBALS['visibility_activity_present']  = true;
	$result                                  = visibility_run_primary_save_logic(
		$writer,
		$primary_save_logic,
		array( 'title' => 'Unacknowledged create ' . $insert_mode )
	);
	visibility_containment_assert(
		visibility_item_save_failed( $result )
		&& visibility_expected_recovery_data( array( 'status' => 500 ), null, 'save' ) === $result->get_error_data(),
		$insert_mode . ' create preserves its generic error and refuses to infer identity from a positive insert ID'
	);
	visibility_containment_assert(
		609 === $GLOBALS['wpdb']->insert_id
		&& $GLOBALS['wpdb']->item instanceof stdClass
		&& 609 === (int) $GLOBALS['wpdb']->item->id
		&& 'Unacknowledged create ' . $insert_mode === $GLOBALS['wpdb']->item->title
		&& 1 === $GLOBALS['wpdb']->insert_calls
		&& array( 'cache' ) === $GLOBALS['visibility_followup_events']
		&& array() === $GLOBALS['wpdb']->failed_activity_queries
		&& true === $GLOBALS['visibility_activity_present']
		&& ! array_key_exists( 'item_id', $result->get_error_data() )
		&& array() === $GLOBALS['visibility_local_calls']
		&& array() === $GLOBALS['visibility_attachment_calls']
		&& array() === $GLOBALS['visibility_media_deletions']
		&& array() === $GLOBALS['wpdb']->prepared_author_rows
		&& 0 === $GLOBALS['visibility_author_service_calls'],
		$insert_mode . ' create records only one cache attempt and performs no guessed-ID activity or author work'
	);
	visibility_containment_assert(
		false === strpos( $result->get_error_message() . wp_json_encode( $result->get_error_data() ), 'sensitive insert diagnostic' ),
		$insert_mode . ' create does not reveal the private database exception'
	);
}

foreach ( array( 0, '501', -1 ) as $insert_id ) {
	visibility_reset_primary_write_case( null );
	$GLOBALS['wpdb']->insert_id_after_insert = $insert_id;
	$result = visibility_run_primary_save_logic( $writer, $primary_save_logic, array( 'title' => 'Invalid insert ID' ) );
	visibility_containment_assert( visibility_item_save_failed( $result ), 'a non-positive or non-integer insert_id is rejected' );
	visibility_containment_assert(
		visibility_expected_recovery_data( array( 'status' => 500 ), null, 'save' ) === $result->get_error_data()
		&& array( 'cache' ) === $GLOBALS['visibility_followup_events']
		&& array() === $GLOBALS['wpdb']->failed_activity_queries,
		'An invalid create ID cannot become a guessed recovery identity.'
	);
}

visibility_reset_primary_write_case( null );
$GLOBALS['wpdb']->insert_id_after_insert = 601;
$result = visibility_run_primary_save_logic( $writer, $primary_save_logic, array( 'title' => 'Valid new item' ) );
visibility_containment_assert( 601 === $result, 'a successful create returns the fresh integer item ID' );
visibility_containment_assert( is_object( $GLOBALS['wpdb']->item ) && property_exists( $GLOBALS['wpdb']->item, 'item_author' ) && null === $GLOBALS['wpdb']->item->item_author, 'a successful create preserves nullable item_author metadata' );

visibility_reset_primary_write_case( null );
$GLOBALS['wpdb']->insert_id_after_insert = 602;
$markerless_create                       = visibility_run_primary_save_logic( $writer, $primary_save_logic, array( 'title' => 'Marker-free item create' ) );
$markerless_insert                       = $GLOBALS['wpdb']->item_insert_payloads[0] ?? array();
visibility_containment_assert(
	602 === $markerless_create
	&& ! array_key_exists( 'thumbnail_id', $markerless_insert )
	&& ! array_key_exists( 'thumbnail_gdrive_id', $markerless_insert )
	&& ! array_key_exists( 'og_thumbnail_id', $markerless_insert )
	&& ! property_exists( $GLOBALS['wpdb']->item, 'thumbnail_id' )
	&& ! property_exists( $GLOBALS['wpdb']->item, 'thumbnail_gdrive_id' )
	&& ! property_exists( $GLOBALS['wpdb']->item, 'og_thumbnail_id' ),
	'A successful create omits all stored marker keys when the schema row has no marker properties.'
);

$markerless_item = visibility_containment_item( 'standalone', 'public' );
unset( $markerless_item->thumbnail_id, $markerless_item->thumbnail_gdrive_id, $markerless_item->og_thumbnail_id );visibility_reset_primary_write_case( $markerless_item );
$markerless_update   = visibility_run_primary_save_logic(
	$writer,
	$primary_save_logic,
	array(
		'item_id' => 501,
		'title'   => 'Marker-free item update',
	)
);
$primary_updates     = array_values(
	array_filter(
		$GLOBALS['wpdb']->updates,
		static function ( $update ) {
			return array_key_exists( 'content_revision', $update['data'] );
		}
	)
);
$primary_update_data = $primary_updates[0]['data'] ?? array();
visibility_containment_assert(
	501 === $markerless_update
	&& 1 === count( $primary_updates )
	&& ! array_key_exists( 'thumbnail_id', $primary_update_data )
	&& ! array_key_exists( 'thumbnail_gdrive_id', $primary_update_data )
	&& ! array_key_exists( 'og_thumbnail_id', $primary_update_data )
	&& ! property_exists( $GLOBALS['wpdb']->item, 'thumbnail_id' )
	&& ! property_exists( $GLOBALS['wpdb']->item, 'thumbnail_gdrive_id' )
	&& ! property_exists( $GLOBALS['wpdb']->item, 'og_thumbnail_id' ),
	'A successful update omits all stored marker keys when the target row has no marker properties.'
);

// A supplied malformed policy enum is refused by the writer itself, so
// structure children that call the writer directly cannot store it either.
foreach (
	array(
		'visibility'   => array( 'Private', ' private', array( 'private' ), true ),
		'access_level' => array( 'everyone', array( 'members_only' ), false ),
		'status'       => array( 'published', array( 'publish' ), 1 ),
	) as $enum_field => $malformed_values
) {
	foreach ( $malformed_values as $malformed_value ) {
		visibility_reset_primary_write_case( visibility_containment_item( 'standalone', 'public' ) );
		$result = visibility_run_primary_save_logic(
			$writer,
			$primary_save_logic,
			array(
				'item_id' => 501,
				'title'   => 'Malformed publication enum',
				$enum_field => $malformed_value,
			)
		);
		visibility_containment_assert(
			$result instanceof WP_Error && 'rest_invalid_param' === $result->get_error_code() && 400 === (int) ( $result->get_error_data()['status'] ?? 0 ) && $enum_field === ( $result->get_error_data()['field'] ?? null ),
			'A supplied malformed ' . $enum_field . ' is refused with the finite 400 before persistence.'
		);
		visibility_containment_assert( array() === $GLOBALS['wpdb']->updates && 0 === $GLOBALS['wpdb']->insert_calls, 'A malformed ' . $enum_field . ' performs no item write.' );
	}
}
visibility_reset_primary_write_case( visibility_containment_item( 'standalone', 'public' ) );
$valid_enum_update = visibility_run_primary_save_logic(
	$writer,
	$primary_save_logic,
	array(
		'item_id'      => 501,
		'title'        => 'Valid publication enums',
		'visibility'   => 'private',
		'access_level' => 'members_only',
		'status'       => 'draft',
	)
);
visibility_containment_assert( 501 === $valid_enum_update, 'Exact publication enum values remain admissible.' );

$cover_admission                 = new ReflectionMethod( Free_Library_Item_Write_Service::class, 'validate_cover_claim' );
$markerless_item->thumbnail_path = 'free-library/items/501/current.png';
visibility_reset_primary_write_case( $markerless_item );
$admission_preimage = wp_json_encode( $GLOBALS['wpdb']->item );
$admission_result   = $cover_admission->invoke( $writer, array( 'thumbnail_path' => $markerless_item->thumbnail_path ), 501 );
visibility_containment_assert( true === $admission_result && wp_json_encode( $GLOBALS['wpdb']->item ) === $admission_preimage && array() === $GLOBALS['wpdb']->updates, 'Current canonical cover admission supports a row without retired marker properties and preserves its preimage.' );
visibility_containment_assert( 1 === count( $GLOBALS['wpdb']->row_queries ) && false !== strpos( $GLOBALS['wpdb']->row_queries[0], 'SELECT * FROM wp_free_library_items WHERE id = 501' ), 'Cover admission reads optional current fields without selecting absent marker columns.' );

$root_source_values = array(
	'source_type'           => 'local_file',
	'source_value'          => 'legacy/items/item_501/original.pdf',
	'is_encrypted'          => 1,
	'original_filename'     => 'original.pdf',
	'subtitle_source_type'  => 'google_drive',
	'subtitle_source_value' => 'legacy-caption-id',
	'subtitle_language'     => 'fr',
);
visibility_reset_primary_write_case( visibility_containment_item( 'standalone', 'public' ) );
foreach ( $root_source_values as $column => $value ) {
	$GLOBALS['wpdb']->item->{$column} = $value;
}
visibility_containment_assert(
	501 === $writer->update_item(
		501,
		array_merge(
			array(
				'title'      => 'Ordinary root-preserving update',
				'visibility' => 'public',
				'status'     => 'publish',
			),
			array(
				'is_encrypted'          => 0,
				'original_filename'     => 'poisoned.pdf',
				'subtitle_source_type'  => 'local_file',
				'subtitle_source_value' => 'poisoned-caption.vtt',
			)
		),
	),
	'an ordinary full update ignores retained root metadata without changing historical stored values'
);
foreach ( $root_source_values as $column => $value ) {
	visibility_containment_assert( $value === $GLOBALS['wpdb']->item->{$column}, 'an ordinary full update preserves the exact existing ' . $column . ' value despite a poisoned incoming alias' );
}
$primary_update_observed = false;
foreach ( $GLOBALS['wpdb']->updates as $update ) {
	if ( array_key_exists( 'title', $update['data'] ) && array_key_exists( 'content_revision', $update['data'] ) ) {
		$primary_update_observed = true;
	}
	foreach ( visibility_retired_root_source_columns() as $column ) {
		visibility_containment_assert( ! array_key_exists( $column, $update['data'] ), 'the actual item UPDATE payload omits ' . $column );
	}
}
visibility_containment_assert( $primary_update_observed, 'the ordinary full update records its actual primary UPDATE payload' );

visibility_reset_primary_write_case( visibility_containment_item( 'standalone', 'public' ) );
foreach ( visibility_retired_root_source_columns() as $column ) {
	unset( $GLOBALS['wpdb']->item->{$column} );
}
$GLOBALS['wpdb']->root_source_columns_absent = true;
visibility_containment_assert(
	501 === $writer->update_item(
		501,
		array(
			'title'      => 'Update against absent root columns',
			'visibility' => 'public',
			'status'     => 'publish',
		)
	),
	'an ordinary full update succeeds when the item row and payload omit root source properties and the fake schema rejects those columns'
);
$primary_update_observed = false;
foreach ( $GLOBALS['wpdb']->updates as $update ) {
	if ( array_key_exists( 'title', $update['data'] ) && array_key_exists( 'content_revision', $update['data'] ) ) {
		$primary_update_observed = true;
	}
	foreach ( visibility_retired_root_source_columns() as $column ) {
		visibility_containment_assert( ! array_key_exists( $column, $update['data'] ), 'the absent-column UPDATE payload omits ' . $column );
	}
}
visibility_containment_assert( $primary_update_observed, 'the absent-column update records its actual primary UPDATE payload' );

$GLOBALS['editorial_writer_authorized'] = true;
visibility_reset_primary_write_case( null );
$GLOBALS['wpdb']->root_source_columns_absent = true;
$GLOBALS['wpdb']->insert_id_after_insert     = 601;
visibility_containment_assert(
	601 === $writer->create_item( array( 'title' => 'Create against absent root columns' ) ),
	'an ordinary create succeeds when the fake schema rejects any retired root source column'
);
visibility_containment_assert( 1 === count( $GLOBALS['wpdb']->item_insert_payloads ), 'the ordinary create records exactly one item INSERT payload' );
foreach ( visibility_retired_root_source_columns() as $column ) {
	visibility_containment_assert( ! array_key_exists( $column, $GLOBALS['wpdb']->item_insert_payloads[0] ), 'the actual item INSERT payload omits ' . $column );
}

foreach ( array( 'false', 'throw', 'last_error', 'nonobject', 'missing_id', 'mismatched_id' ) as $item_read_mode ) {
	visibility_reset_primary_write_case( visibility_containment_item( 'standalone', 'public' ) );
	$GLOBALS['wpdb']->item_read_mode = $item_read_mode;
	$result = visibility_run_primary_save_logic( $writer, $primary_save_logic, array( 'item_id' => 501, 'title' => 'Read failure ' . $item_read_mode ) );
	visibility_containment_assert( visibility_item_save_failed( $result ), 'existing item read ' . $item_read_mode . ' returns the generic save error' );
	visibility_containment_assert( array( 'status' => 500 ) === $result->get_error_data(), 'existing item read ' . $item_read_mode . ' remains a prewrite failure without recovery annotation' );
	visibility_containment_assert( array() === $GLOBALS['wpdb']->updates && 0 === $GLOBALS['wpdb']->insert_calls, 'existing item read ' . $item_read_mode . ' stops before primary writes' );
	visibility_containment_assert( array() === $GLOBALS['visibility_local_calls'] && 0 === $GLOBALS['visibility_cache_bumps'], 'existing item read ' . $item_read_mode . ' stops before storage and cache effects' );
}

visibility_reset_primary_write_case( null );
$result = visibility_run_primary_save_logic( $writer, $primary_save_logic, array( 'item_id' => 501, 'title' => 'Missing item' ) );
visibility_containment_assert( visibility_containment_error_is( $result, 'rest_item_not_found' ) && 404 === (int) $result->get_error_data()['status'], 'a clean null existing-item read retains the established 404' );

foreach ( array( 'false', 'throw', 'last_error', 'malformed_result' ) as $update_mode ) {
	visibility_reset_primary_write_case( visibility_containment_item( 'standalone', 'public' ) );
	$GLOBALS['wpdb']->item_update_mode = $update_mode;
	$result = visibility_run_primary_save_logic( $writer, $primary_save_logic, array( 'item_id' => 501, 'title' => 'Update failure ' . $update_mode ) );
	visibility_containment_assert( visibility_item_save_failed( $result ), 'primary update result ' . $update_mode . ' returns the generic save error' );
	visibility_containment_assert(
		visibility_expected_recovery_data( array( 'status' => 500 ), 501, 'save' ) === $result->get_error_data()
		&& array( 'cache' ) === $GLOBALS['visibility_followup_events']
		&& array( 'SELECT id, status, visibility, access_level, is_unlisted, lms_mode, extra_data FROM wp_free_library_items WHERE id = 501' ) === $GLOBALS['wpdb']->failed_activity_queries
		&& 1 === visibility_primary_update_count( $GLOBALS['wpdb']->updates )
		&& array() === $GLOBALS['visibility_local_calls'],
		'Primary update result ' . $update_mode . ' carries the known root ID and finalizes cache once after fresh-state proof.'
	);
}

// Applied updates with lost acknowledgements keep their known root for recovery.
foreach ( array( 'false_applied', 'throw_applied' ) as $update_mode ) {
	$uncertain_update_item                   = visibility_containment_item( 'standalone', 'public' );
	$uncertain_update_item->post_to_activity = 1;
	visibility_reset_primary_write_case( $uncertain_update_item );
	$GLOBALS['wpdb']->versions              = array(
		(object) array(
			'id'           => 77,
			'item_id'      => 501,
			'source_value' => 'provider-original-reference',
		),
	);
	$uncertain_versions_before              = wp_json_encode( $GLOBALS['wpdb']->versions );
	$GLOBALS['wpdb']->item_update_mode      = $update_mode;
	$GLOBALS['visibility_activity_present'] = true;
	$result                                 = visibility_run_primary_save_logic(
		$writer,
		$primary_save_logic,
		array(
			'item_id'    => 501,
			'title'      => 'Unacknowledged update ' . $update_mode,
			'visibility' => 'private',
		)
	);
	visibility_containment_assert(
		visibility_item_save_failed( $result )
		&& visibility_expected_recovery_data( array( 'status' => 500 ), 501, 'save' ) === $result->get_error_data()
		&& false === strpos( $result->get_error_message() . wp_json_encode( $result->get_error_data() ), 'sensitive update diagnostic' ),
		$update_mode . ' update preserves the finite save error and identifies the known root after a lost acknowledgement'
	);
	visibility_containment_assert(
		'Unacknowledged update ' . $update_mode === $GLOBALS['wpdb']->item->title
		&& 5 === (int) $GLOBALS['wpdb']->item->content_revision
		&& 'private' === $GLOBALS['wpdb']->item->visibility
		&& false === $GLOBALS['visibility_activity_present']
		&& array( 'remove', 'cache' ) === $GLOBALS['visibility_followup_events']
		&& 1 === count( array_keys( $GLOBALS['visibility_followup_events'], 'cache', true ) )
		&& array( 'SELECT id, status, visibility, access_level, is_unlisted, lms_mode, extra_data FROM wp_free_library_items WHERE id = 501' ) === $GLOBALS['wpdb']->failed_activity_queries,
		$update_mode . ' update finalizes the persisted private row once from fresh metadata'
	);
	visibility_containment_assert(
		array() === $GLOBALS['wpdb']->ownership_controls
		&& wp_json_encode( $GLOBALS['wpdb']->versions ) === $uncertain_versions_before
		&& ! in_array( 'publish', $GLOBALS['visibility_followup_events'], true )
		&& ! in_array( 'collage', $GLOBALS['visibility_followup_events'], true ),
		$update_mode . ' update retains provider originals without taking transaction or publication actions'
	);
}

visibility_reset_primary_write_case( visibility_containment_item( 'standalone', 'public' ) );
$GLOBALS['wpdb']->item_update_mode = 'zero';
$result = visibility_run_primary_save_logic( $writer, $primary_save_logic, array( 'item_id' => 501, 'expected_revision' => 4, 'title' => 'CAS conflict' ) );
visibility_containment_assert(
	visibility_containment_error_is( $result, 'item_revision_conflict' )
	&& array( 'status' => 409 ) === $result->get_error_data()
	&& 0 === $GLOBALS['visibility_cache_bumps'],
	'a checked zero-row CAS conflict retains its exact data and receives no recovery guard'
);

visibility_reset_primary_write_case( visibility_containment_item( 'standalone', 'public' ) );
$GLOBALS['wpdb']->item_update_mode = 'zero';
$result = visibility_run_primary_save_logic( $writer, $primary_save_logic, array( 'item_id' => 501, 'title' => 'Unexpected zero update' ) );
visibility_containment_assert(
	visibility_item_save_failed( $result )
	&& array( 'status' => 500 ) === $result->get_error_data()
	&& 0 === $GLOBALS['visibility_cache_bumps'],
	'a checked zero-row update without expected_revision keeps exact error data and no recovery annotation'
);

$rollback_item = visibility_containment_item( 'standalone', 'public' );
visibility_reset_primary_write_case( $rollback_item );
$GLOBALS['wpdb']->item_update_mode = 'false';
$GLOBALS['wpdb']->throw_rollback = true;
$result = visibility_run_primary_save_logic( $writer, $primary_save_logic, array( 'item_id' => 501, 'title' => 'Staged update rollback throws', 'thumbnail_path' => 'temp/retry-cover.jpg' ) );
visibility_containment_assert( visibility_item_save_failed( $result ), 'a staged primary update failure returns generic500 even if its existing rollback throws' );
visibility_containment_assert( $GLOBALS['wpdb']->transaction_item instanceof stdClass, 'a failed rollback attempt is visible as an ownership limitation rather than being claimed complete' );

visibility_reset_primary_write_case( null );
$GLOBALS['wpdb']->insert_id = 501;
$GLOBALS['wpdb']->insert_mode = 'false';
$result = visibility_run_primary_save_logic( $writer, $primary_save_logic, array( 'title' => 'Staged create insert failure', 'thumbnail_path' => 'temp/retry-cover.jpg' ) );
visibility_containment_assert( visibility_item_save_failed( $result ) && null === $GLOBALS['wpdb']->transaction_item, 'a primary insert failure retains the existing owned staged-cover rollback path' );

// A required stale-marker failure preserves only established earlier writes.
foreach ( array( 'ordinary', 'staged', 'rollback-throws', 'borrowed' ) as $stale_case ) {
	visibility_reset_primary_write_case( visibility_containment_item( 'standalone', 'public' ) );
	$db          = $GLOBALS['wpdb'];
	$stale_error = new WP_Error(
		'localization_stale_write_failed',
		'The localization stale state could not be updated.',
		array( 'status' => 500 )
	);
	$GLOBALS['visibility_localization_stale_result'] = $stale_error;
	$stale_payload                                   = array(
		'item_id'        => 501,
		'title'          => 'Metadata before stale failure',
		'parent_id'      => 77,
		'translation_of' => 77,
		'taxonomies'     => array( 'free_library_type' => array( 42 ) ),
		'versions'       => array(
			array(
				'source_type'  => 'local',
				'source_value' => 'fixture',
			),
		),
	);
	if ( in_array( $stale_case, array( 'staged', 'rollback-throws' ), true ) ) {
		$stale_payload['thumbnail_path'] = 'temp/retry-cover.jpg';
	}
	if ( 'rollback-throws' === $stale_case ) {
		$db->throw_rollback = true;
	}
	if ( 'borrowed' === $stale_case ) {
		$db->transaction_item = clone $db->item;
	}
	$caller_snapshot = wp_json_encode( $db->transaction_item );
	$result          = visibility_run_primary_save_logic( $writer, $primary_save_logic, $stale_payload );
	visibility_containment_assert( $stale_error === $result, $stale_case . ' returns the original finite stale-marker error' );
	visibility_containment_assert( 1 === count( $db->updates ) && array() === $db->relationship_mutations, $stale_case . ' stops before parent timestamp, translation and relationship writes' );
	$metadata_queries = array_filter(
		$db->row_queries,
		static function ( $query ) {
			return str_contains( $query, 'SELECT title, item_author' );
		}
	);
	$expected_stale_cache_attempts = in_array( $stale_case, array( 'ordinary', 'staged' ), true ) ? 1 : 0;
	visibility_containment_assert(
		array() === $metadata_queries
		&& array() === $GLOBALS['visibility_local_calls']
		&& 0 === $GLOBALS['visibility_save_versions_calls']
		&& count( array_keys( $GLOBALS['visibility_followup_events'], 'cache', true ) ) === $expected_stale_cache_attempts,
		$stale_case . ' stops before final metadata, storage and versions and invalidates only after idle proof'
	);
	visibility_containment_assert(
		in_array( $stale_case, array( 'ordinary', 'staged' ), true )
			? array( 'cache' ) === $GLOBALS['visibility_followup_events']
			: array() === $GLOBALS['visibility_followup_events'],
		$stale_case . ' does not duplicate cache or provider effects during failure finalization'
	);
	visibility_containment_assert(
		( 'rollback-throws' === $stale_case
			? visibility_expected_recovery_data(
				array(
					'status'              => 500,
					'transaction_outcome' => 'unverified',
					'activity_cleanup'    => 'unverified',
					'cache_invalidation'  => 'unverified',
				),
				501,
				'save'
			)
			: ( 'borrowed' === $stale_case
				? visibility_expected_recovery_data(
					array(
						'status'             => 500,
						'activity_cleanup'   => 'unverified',
						'cache_invalidation' => 'unverified',
					),
					501,
					'save'
				)
				: ( 'ordinary' === $stale_case
					? visibility_expected_recovery_data( array( 'status' => 500 ), 501, 'save' )
					: array( 'status' => 500 ) ) ) ) === $result->get_error_data(),
		$stale_case . ' preserves the original failure with only evidence allowed by transaction state'
	);
	if ( in_array( $stale_case, array( 'ordinary', 'borrowed' ), true ) ) {
		visibility_containment_assert( 'Metadata before stale failure' === $db->item->title && array() === $db->ownership_controls, $stale_case . ' preserves earlier metadata without transaction controls' );
		visibility_containment_assert( wp_json_encode( $db->transaction_item ) === $caller_snapshot, $stale_case . ' retains caller transaction state' );
	} else {
		visibility_containment_assert( array( 'START TRANSACTION', 'ROLLBACK AND NO CHAIN NO RELEASE' ) === $db->ownership_controls, $stale_case . ' attempts only its established owned rollback' );
		if ( 'staged' === $stale_case ) {
			visibility_containment_assert( 'Visibility test item' === $db->item->title && null === $db->transaction_item, 'owned rollback restores the preimage' );
		} else {
			visibility_containment_assert( $db->transaction_item instanceof stdClass, 'throwing rollback remains visible without replacing the original error' );
		}
	}
}

foreach ( array( 'false', 'null', 'throw', 'last_error', 'malformed', 'missing_title', 'missing_author', 'invalid_author' ) as $metadata_read_mode ) {
	$item = visibility_containment_item( 'standalone', 'public' );
	$item->translation_group_id = 'existing-translation-group';
	visibility_reset_primary_write_case( $item );
	$GLOBALS['wpdb']->metadata_read_mode = $metadata_read_mode;
	$result = visibility_run_primary_save_logic(
		$writer,
		$primary_save_logic,
		array(
			'item_id'        => 501,
			'title'          => 'Metadata failure ' . $metadata_read_mode,
			'translation_of' => 77,
			'taxonomies'     => array( 'free_library_type' => array( 42 ) ),
			'versions'       => array( array( 'source_type' => 'local', 'source_value' => 'fixture' ) ),
		)
	);
	visibility_containment_assert( visibility_item_save_failed( $result ), 'final metadata read ' . $metadata_read_mode . ' fails closed' );
	visibility_containment_assert(
		visibility_expected_recovery_data( array( 'status' => 500 ), 501, 'save' ) === $result->get_error_data(),
		'final metadata read ' . $metadata_read_mode . ' preserves the known root as a recovery target'
	);
	visibility_containment_assert( 1 === count( $GLOBALS['wpdb']->updates ), 'final metadata read ' . $metadata_read_mode . ' occurs after only the primary update, before translation writes' );
	visibility_containment_assert( array() === $GLOBALS['wpdb']->relationship_mutations, 'final metadata read ' . $metadata_read_mode . ' stops before relationship writes' );
	visibility_containment_assert(
		array() === $GLOBALS['visibility_local_calls']
		&& 0 === $GLOBALS['visibility_save_versions_calls']
		&& array( 'cache' ) === $GLOBALS['visibility_followup_events']
		&& 1 === count( array_keys( $GLOBALS['visibility_followup_events'], 'cache', true ) )
		&& array( 'SELECT id, status, visibility, access_level, is_unlisted, lms_mode, extra_data FROM wp_free_library_items WHERE id = 501' ) === $GLOBALS['wpdb']->failed_activity_queries,
		'final metadata read ' . $metadata_read_mode . ' stops before folder/media and finalizes acknowledged metadata once'
	);
	visibility_containment_assert( 1 === $GLOBALS['visibility_localization_stale_calls'], 'existing localization invalidation remains in its established pre-metadata position' );
}

$rollback_item = visibility_containment_item( 'standalone', 'public' );
$rollback_item->translation_group_id = 'existing-translation-group';
visibility_reset_primary_write_case( $rollback_item );
$GLOBALS['wpdb']->metadata_read_mode = 'false';
$result = visibility_run_primary_save_logic( $writer, $primary_save_logic, array( 'item_id' => 501, 'title' => 'Staged metadata failure', 'thumbnail_path' => 'temp/retry-cover.jpg' ) );
visibility_containment_assert( visibility_item_save_failed( $result ) && null === $GLOBALS['wpdb']->transaction_item, 'a final metadata failure retains the existing owned staged-cover rollback path' );
visibility_containment_assert( 'Visibility test item' === $GLOBALS['wpdb']->item->title, 'the staged rollback restores the preimage item row after final metadata failure' );
visibility_containment_assert( array( 'status' => 500 ) === $result->get_error_data(), 'a proved staged rollback with no durable clear retains the exact original metadata error data' );

foreach ( array( array( 'slug_read_mode' => 'false' ), array( 'slug_read_mode' => 'throw' ), array( 'slug_read_mode' => 'last_error' ), array( 'slug_read_mode' => 'malformed' ) ) as $slug_failure ) {
	visibility_reset_primary_write_case( null );
	$GLOBALS['wpdb']->slug_read_mode = $slug_failure['slug_read_mode'];
	$result = visibility_run_primary_save_logic( $writer, $primary_save_logic, array( 'title' => 'Slug lookup failure' ) );
	visibility_containment_assert( visibility_item_save_failed( $result ), 'slug lookup ' . $slug_failure['slug_read_mode'] . ' fails before insert' );
	visibility_containment_assert( 0 === $GLOBALS['wpdb']->insert_calls && array() === $GLOBALS['visibility_local_calls'], 'slug lookup failure stops before insert and storage' );
}

visibility_reset_primary_write_case( null );
$GLOBALS['wpdb']->slug_responses = array( '77', null );
$result = visibility_run_primary_save_logic( $writer, $primary_save_logic, array( 'title' => 'Slug collision' ) );
visibility_containment_assert( 501 === $result && 2 === count( $GLOBALS['wpdb']->slug_queries ) && 'slug-collision-2' === $GLOBALS['wpdb']->item->slug, 'a positive slug collision preserves suffix generation and successful create behavior' );

visibility_containment_assert( ! method_exists( $writer, 'bulk_update_items' ), 'The retired text-bulk parser must not remain as a directly callable writer method.' );


// A failed required media stage must invalidate caches for earlier metadata.
foreach ( array( false, null, 1, new WP_Error( 'media_version_not_found', 'Missing version', array( 'status' => 404 ) ) ) as $media_result ) {
    visibility_reset_primary_write_case( visibility_containment_item( 'standalone', 'public' ) );
    $GLOBALS['visibility_media_result'] = $media_result;
    $result = visibility_run_primary_save_logic( $writer, $primary_save_logic, array( 'item_id' => 501, 'title' => 'Metadata preceding media failure', 'versions' => array( array( 'id' => 7 ) ) ) );
    visibility_containment_assert( is_wp_error( $result ), 'media stage must return exact true before save success' );
	visibility_containment_assert( ( is_wp_error( $media_result ) ? 'media_version_not_found' : 'media_version_save_failed' ) === $result->get_error_code(), 'media errors propagate and malformed success fails closed' );
	$media_error_data = is_wp_error( $media_result )
		? $media_result->get_error_data()
		: array(
			'status'  => 500,
			'item_id' => 501,
		);
	visibility_containment_assert(
		visibility_expected_recovery_data( $media_error_data, 501, 'save' ) === $result->get_error_data(),
		'media error ' . ( is_wp_error( $media_result ) ? 'WP_Error' : gettype( $media_result ) ) . ' preserves the known root recovery identity'
	);
	visibility_containment_assert( 1 === $GLOBALS['visibility_save_versions_calls'] && $GLOBALS['visibility_cache_bumps'] > 0, 'failed media stage invalidates earlier metadata cache' );
    visibility_containment_assert( 'Metadata preceding media failure' === $GLOBALS['wpdb']->item->title, 'media error does not claim whole-form rollback' );
}
$GLOBALS['visibility_media_result'] = true;

$media_child_item                   = visibility_containment_item( 'standalone', 'public' );
$media_child_item->post_to_activity = 1;
visibility_reset_primary_write_case( $media_child_item );
$GLOBALS['visibility_media_result']     = new WP_Error(
	'media_version_not_found',
	'Missing version.',
	array(
		'status'       => 404,
		'item_id'      => 777,
		'family_value' => 'preserved-child-identity',
	)
);
$GLOBALS['visibility_activity_present'] = true;
$media_child_error                      = $GLOBALS['visibility_media_result'];
$result                                 = visibility_run_primary_save_logic(
	$writer,
	$primary_save_logic,
	array(
		'item_id'          => 501,
		'title'            => 'Media error with child identity',
		'post_to_activity' => 1,
		'versions'         => array( array( 'id' => 7 ) ),
	)
);
visibility_containment_assert(
	$media_child_error === $result
	&& visibility_expected_recovery_data(
		array(
			'status'       => 404,
			'item_id'      => 777,
			'family_value' => 'preserved-child-identity',
		),
		501,
		'save'
	) === $result->get_error_data()
	&& 777 === $result->get_error_data()['item_id']
	&& 501 === $result->get_error_data()['recovery_item_id'],
	'A media-family child item_id and custom field survive beside the known root recovery ID.'
);
visibility_containment_assert(
	'Media error with child identity' === $GLOBALS['wpdb']->item->title
	&& 5 === (int) $GLOBALS['wpdb']->item->content_revision
	&& 1 === $GLOBALS['visibility_save_versions_calls']
	&& array( 'cache' ) === $GLOBALS['visibility_followup_events']
	&& true === $GLOBALS['visibility_activity_present']
	&& ! in_array( 'publish', $GLOBALS['visibility_followup_events'], true )
	&& ! in_array( 'collage', $GLOBALS['visibility_followup_events'], true ),
	'The acknowledged media failure preserves the primary row, attempts cache once, and skips successful publication follow-ups.'
);
$GLOBALS['visibility_media_result'] = true;

$db = $GLOBALS['wpdb'];

// Resolve explicit and inherited cover inputs while preserving stored markers.
$borrowed_inputs = array(
	array(),
	array(
		'thumbnail_path'      => 'items/item_501/permanent-cover.jpg',
		'thumbnail_id'        => 61,
		'item_image_id'       => 62,
		'thumbnail_gdrive_id' => 'drive-cover',
		'og_thumbnail_id'     => 63,
	),
	array(
		'thumbnail_id'  => 0,
		'item_image_id' => 61,
	),
	array(
		'thumbnail_id'  => '',
		'item_image_id' => 61,
	),
	array( 'thumbnail_gdrive_id' => 'drive-only' ),
);
foreach ( $borrowed_inputs as $cover_input ) {
	$item = visibility_containment_item( 'standalone', 'public' );
	if ( ! empty( $cover_input['thumbnail_path'] ) ) {
		$item->thumbnail_path = $cover_input['thumbnail_path'];
	}
	if ( array_key_exists( 'thumbnail_id', $cover_input ) && empty( $cover_input['thumbnail_id'] ) ) {
		$item->thumbnail_id = 64;
	}
	visibility_reset_primary_write_case( $item );
	$db->transaction_item = clone $item;
	$marker_preimage      = array( $item->thumbnail_id, $item->thumbnail_gdrive_id, $item->og_thumbnail_id );
	$before               = wp_json_encode( $db->transaction_item );
	$result               = $writer->update_item( 501, array_merge( array( 'title' => 'Ordinary borrowed save' ), $cover_input ) );
	if ( ! empty( $cover_input['thumbnail_gdrive_id'] ) || ! empty( $cover_input['og_thumbnail_id'] ) ) {
		visibility_containment_assert( visibility_containment_error_is( $result, 'rest_legacy_cover_input' ) && wp_json_encode( $db->transaction_item ) === $before && array() === $db->updates && array() === $GLOBALS['visibility_local_calls'], 'Raw Drive and OG inputs refuse before borrowed item or provider effects.' );
		continue;
	}
	visibility_containment_assert( 501 === $result && wp_json_encode( $db->transaction_item ) === $before && array() === $db->ownership_controls && 0 === $db->cover_probe_count, 'ordinary, managed, Drive-only or explicitly cleared cover retains borrowed save semantics' );
	visibility_containment_assert( array( $db->item->thumbnail_id, $db->item->thumbnail_gdrive_id, $db->item->og_thumbnail_id ) === $marker_preimage, 'ordinary cover input leaves stored markers unchanged' );
	if ( ! empty( $cover_input['thumbnail_path'] ) ) {
		visibility_containment_assert( $cover_input['thumbnail_path'] === $db->item->thumbnail_path, 'the supplied managed path remains canonical' );
	}
}

// Native-recognized synthetic image bytes exercise the attachment producer.
$GLOBALS['editorial_writer_authorized'] = false;
$attachment_source = $visibility_test_plugin_dir . 'attachment-source.txt';
// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Standalone PHP fixture requires private disposable files without WordPress filesystem initialization.
file_put_contents( $attachment_source, hex2bin( '89504e470d0a1a0a0000000d4948445200000001000000010804000000b51c0c020000000b4944415478da63fcff1f0003030200efa345990000000049454e44ae426082' ) );
// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Standalone PHP fixture requires private disposable files without WordPress filesystem initialization.
chmod( $attachment_source, 0600 );
visibility_reset_primary_write_case( visibility_containment_item( 'standalone', 'public' ) );
$GLOBALS['visibility_attachment_path'] = $attachment_source;
$result                                = $writer->update_item(
	501,
	array(
		'title'        => 'Healthy attachment cover',
		'thumbnail_id' => 61,
	)
);
visibility_containment_assert( 501 === $result && array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) === $db->ownership_controls && 0 === $GLOBALS['visibility_cleanup_queue_calls'] && 0 === $GLOBALS['visibility_cleanup_finalize_calls'] && 1 === $GLOBALS['visibility_cover_queue_calls'] && 2 === $GLOBALS['visibility_ownership_releases'], 'Healthy selection enters staged completion, releases both receipts and queues no original deletion.' );
echo "Existing cases and idle/borrowed cover controls passed.\n";
$GLOBALS['editorial_writer_authorized'] = true;

// Exercise the real public boundaries before provider normalization or private repair.
foreach ( array( 'active', 'unavailable', 'unknown', 'malformed', 'throw' ) as $probe_mode ) {
	foreach ( array( 'create', 'update' ) as $operation ) {
		foreach ( array( array( 'thumbnail_path' => 'temp/ownership-cover.jpg' ), array( 'thumbnail_id' => 61 ), array( 'item_image_id' => 61 ) ) as $cover_input ) {
			$item = 'update' === $operation ? visibility_containment_item( 'standalone', 'private' ) : null;
			if ( $item ) {
				$item->thumbnail_path = 'free-library/temp/unsafe-stored-cover.jpg';
				// An explicit attachment choice clears the stored staged path.
				if ( ! isset( $cover_input['thumbnail_path'] ) ) {
					$cover_input['thumbnail_path'] = '';
				}
			}
			visibility_reset_primary_write_case( $item );
			$db                   = $GLOBALS['wpdb'];
			$db->cover_probe_mode = 'active' === $probe_mode ? '' : $probe_mode;
			if ( 'active' === $probe_mode ) {
				$db->transaction_item = $item ? clone $item : false;
			}
			$before  = wp_json_encode( array( $db->item, $db->transaction_item, $db->versions ) );
			$payload = array_merge(
				array(
					'title'      => 'Refused cover write',
					'visibility' => 'private',
				),
				$cover_input
			);
			$result  = 'create' === $operation ? $writer->create_item( $payload ) : $writer->update_item( 501, $payload );
			$label   = $operation . ' ' . $probe_mode . ' ' . implode( ',', array_keys( $cover_input ) );
			visibility_containment_assert( visibility_containment_error_is( $result, 'library_cover_migration_transaction_failed' ) && array( 'status' => 500 ) === $result->get_error_data() && 'The cover migration transaction could not be started.' === $result->get_error_message(), $label . ' returns only the finite migration error' );
			visibility_containment_assert( wp_json_encode( array( $db->item, $db->transaction_item, $db->versions ) ) === $before, $label . ' preserves item, versions and caller snapshot' );
			visibility_containment_assert( 0 === $db->insert_calls && array() === $db->updates && array() === $db->relationship_mutations && array() === $db->delete_calls && array() === $db->ownership_controls, $label . ' performs no primary, relationship, deletion or owned control write' );
			visibility_containment_assert( array() === $GLOBALS['visibility_local_calls'] && array() === $GLOBALS['visibility_attachment_calls'] && array() === $GLOBALS['visibility_media_deletions'] && 0 === $GLOBALS['visibility_save_versions_calls'] && 0 === $GLOBALS['visibility_cleanup_queue_calls'] && 0 === $GLOBALS['visibility_cleanup_finalize_calls'] && 0 === $GLOBALS['visibility_cover_queue_calls'], $label . ' performs no copy, unsafe-cover clear, deletion or queue work' );

			// The invalid claimed Drive version would otherwise fail preprocessing first.
			$payload['versions']        = array(
				array(
					'id'          => 921,
					'source_type' => 'google_drive',
				),
			);
			$payload['delete_versions'] = array( 922 );
			$result                     = 'create' === $operation ? $writer->create_item( $payload ) : $writer->update_item( 501, $payload );
			visibility_containment_assert( visibility_containment_error_is( $result, 'library_cover_migration_transaction_failed' ) && 0 === $GLOBALS['visibility_delete_preflight_calls'], $label . ' refuses before deletion preflight and Drive preprocessing' );
			visibility_containment_assert(
				! array_filter(
					$db->row_queries,
					static function ( $query ) {
						return str_contains( $query, 'wp_free_library_item_versions' );
					}
				),
				$label . ' does not resolve the supplied Drive version'
			);
		}
	}
}

// Canonical staged paths inherit; stored attachment markers do not.
foreach ( array( 'staged', 'attachment' ) as $stored_cover ) {
	foreach ( array(
		array(),
		array(
			'thumbnail_id'   => null,
			'thumbnail_path' => null,
		),
	) as $cover_input ) {
		$item                 = visibility_containment_item( 'standalone', 'public' );
		$item->thumbnail_path = 'staged' === $stored_cover ? 'temp/inherited-cover.jpg' : '';
		$item->thumbnail_id   = 'attachment' === $stored_cover ? 61 : 0;
		visibility_reset_primary_write_case( $item );
		$db->transaction_item = clone $item;
		$before               = wp_json_encode( array( $db->item, $db->transaction_item ) );
		$borrowed_preimage    = wp_json_encode( $db->transaction_item );
		$result               = $writer->update_item( 501, array_merge( array( 'title' => 'Inherited cover' ), $cover_input ) );
		if ( 'staged' === $stored_cover ) {
			visibility_containment_assert( visibility_containment_error_is( $result, 'library_cover_migration_transaction_failed' ) && wp_json_encode( array( $db->item, $db->transaction_item ) ) === $before && array() === $db->updates, 'omitted or null staged path still requires idle before inherited migration' );
		} else {
			visibility_containment_assert(
				501 === $result
				&& 'Inherited cover' === $db->item->title
				&& 61 === (int) $db->item->thumbnail_id
				&& hash_equals( $borrowed_preimage, wp_json_encode( $db->transaction_item ) )
				&& array() === $db->ownership_controls
				&& array() === $GLOBALS['visibility_attachment_calls']
				&& ! in_array( 'upload', $GLOBALS['visibility_local_calls'], true ),
				'omitted or null attachment selectors do not migrate stored marker IDs or take transaction ownership'
			);
		}
	}
}

// Exercise canonical and alias precedence through the public update boundary.
foreach ( array(
	array(
		'thumbnail_id'  => null,
		'item_image_id' => 61,
	),
	array(
		'thumbnail_id'  => 61,
		'item_image_id' => 0,
	),
) as $cover_input ) {
	visibility_reset_primary_write_case( visibility_containment_item( 'standalone', 'public' ) );
	$db->transaction_item = clone $db->item;
	$result               = $writer->update_item( 501, array_merge( array( 'title' => 'Positive effective attachment' ), $cover_input ) );
	visibility_containment_assert( visibility_containment_error_is( $result, 'library_cover_migration_transaction_failed' ) && array() === $db->updates, 'null falls through to a positive alias and canonical positive outranks an alias clear' );
}

// Re-reading the locked row and the private save boundary independently reprove idle.
foreach ( array( 2, 3, 4 ) as $drift_at ) {
	visibility_reset_primary_write_case( visibility_containment_item( 'standalone', 'public' ) );
	$db->cover_probe_drift_at = $drift_at;
	$result                   = $writer->update_item(
		501,
		array(
			'title'          => 'State drift refusal',
			'thumbnail_path' => 'temp/drift-cover.jpg',
		)
	);
	visibility_containment_assert( visibility_containment_error_is( $result, 'library_cover_migration_transaction_failed' ) && $drift_at === $db->cover_probe_count && array() === $db->updates && array() === $db->ownership_controls && array() === $GLOBALS['visibility_local_calls'], 'state drift at guard ' . $drift_at . ' cannot reach staged persistence or owned transaction control' );
}

visibility_reset_primary_write_case( visibility_containment_item( 'standalone', 'public' ) );
$GLOBALS['visibility_attachment_path'] = $attachment_source;
$db->cover_probe_drift_at              = 4;
$result                                = $writer->update_item(
	501,
	array(
		'title'        => 'Legacy later partial save',
		'thumbnail_id' => 61,
	)
);
visibility_containment_assert( visibility_containment_error_is( $result, 'library_cover_migration_transaction_failed' ) && $db->cover_probe_count >= 4 && array() === $db->ownership_controls && 0 === $GLOBALS['visibility_cleanup_queue_calls'] && 0 === $GLOBALS['visibility_cleanup_finalize_calls'] && 0 === $GLOBALS['visibility_cover_queue_calls'], 'attachment state drift immediately before START refuses ownership and cleanup' );
visibility_containment_assert( 'Visibility test item' === $db->item->title && array() === $db->updates && array() === $GLOBALS['visibility_local_calls'], 'Producer idle refusal precedes metadata and copying.' );

// Common staged-cover persistence needs the current exact stored tuple, even at zero.
$common_cover_cases = array();
foreach ( array( 'zero-mismatch', 'diagnostic', 'false', 'throw', 'malformed', 'negative', 'multiple', 'boolean', 'diagnostic-nonstring' ) as $common_mode ) {
	$common_cover_cases[] = array( 'update', $common_mode );
}
foreach ( array( 'false', 'throw', 'diagnostic', 'diagnostic-nonstring', 'null', 'row-malformed', 'array-row', 'wrong-identity', 'overflow-identity', 'mismatch', 'missing-og-path', 'bad-path-type', 'missing-extra', 'bad-extra' ) as $common_mode ) {
	$common_cover_cases[] = array( 'common-readback', $common_mode );
}
foreach ( array( 'common-prepare-write', 'common-prepare-read' ) as $common_boundary ) {
	foreach ( array( 'false', 'throw', 'diagnostic', 'diagnostic-nonstring', 'null', 'malformed' ) as $common_mode ) {
		$common_cover_cases[] = array( $common_boundary, $common_mode );
	}
}
foreach ( array( 'public', 'private' ) as $common_visibility ) {
	foreach ( $common_cover_cases as $common_case ) {
		list( $common_boundary, $common_mode ) = $common_case;
		$item                                  = visibility_containment_item( 'standalone', $common_visibility );
		$item->thumbnail_path                  = 'private' === $common_visibility ? 'protected-local://items/item_501/original-cover.jpg' : 'free-library/items/item_501/original-cover.jpg';
		if ( 'private' === $common_visibility && 'common-prepare-write' === $common_boundary && 'false' === $common_mode ) {
			$item->thumbnail_id        = 91;
			$item->thumbnail_gdrive_id = 'retained-private-marker';
			$item->og_thumbnail_id     = null;
		}
		if ( 'private' === $common_visibility && 'common-readback' === $common_boundary && 'false' === $common_mode ) {
			$item->thumbnail_id        = null;
			$item->thumbnail_gdrive_id = null;
			$item->og_thumbnail_id     = 92;
		}
		visibility_reset_primary_write_case( $item );
		$GLOBALS['visibility_recovery_exists'] = false;
		$db->root_source_columns_absent        = true;
		$db->cover_faults[ $common_boundary ]  = $common_mode;
		$preimage                              = wp_json_encode( $db->item );
		$previous_suppression                  = $db->suppress_errors( true );
		$result                                = $writer->update_item(
			501,
			array(
				'title'          => 'Rejected common cover tuple',
				'thumbnail_path' => 'temp/common-cover.jpg',
				'versions'       => array(
					array(
						'source_type'  => 'local_file',
						'source_value' => 'protected-local://staged/book.pdf',
						'file_type'    => 'pdf',
					),
				),
			)
		);
		$label                                 = $common_visibility . '/' . $common_boundary . '/' . $common_mode;
		visibility_containment_assert( visibility_containment_error_is( $result, 'library_cover_migration_update_failed' ) && array( 'status' => 500 ) === $result->get_error_data() && 'The migrated cover could not be attached to the item.' === $result->get_error_message(), $label . ' rejects an unproved common cover tuple with the finite error' );
		visibility_containment_assert( wp_json_encode( $db->item ) === $preimage && null === $db->transaction_item, $label . ' rolls back all staged metadata and cover changes' );
		visibility_containment_assert( 0 === $GLOBALS['visibility_cover_queue_calls'] && 0 === $GLOBALS['visibility_save_versions_calls'] && 0 < $GLOBALS['visibility_cache_bumps'], $label . ' stops before later queues/versions and invalidates potentially persisted metadata' );
		visibility_containment_assert( true === $db->suppress_errors( $previous_suppression ), $label . ' restores prior diagnostic suppression' );
		visibility_containment_assert( 1 === $GLOBALS['visibility_owned_deletes'] && ! is_file( $GLOBALS['visibility_copy_path'] ) && 1 === $GLOBALS['visibility_ownership_releases'], $label . ' compensates only the proved unreferenced held destination and releases its receipt' );
		if ( 'private' === $common_visibility ) {
			visibility_containment_assert( true === $GLOBALS['visibility_recovery_exists'], $label . ' preserves the protected staged retry source' );
		} else {
			visibility_containment_assert( ! in_array( array( 'delete', 'temp/common-cover.jpg' ), $GLOBALS['visibility_local_calls'], true ), $label . ' preserves the public staged retry source' );
		}
	}
	foreach ( array( '', 'zero', 'numeric-strings' ) as $common_mode ) {
		$item = visibility_containment_item( 'standalone', $common_visibility );
		if ( '' === $common_mode ) {
			$item->thumbnail_id        = 61;
			$item->thumbnail_gdrive_id = 'retained-cover-marker';
			$item->og_thumbnail_id     = 63;
		} elseif ( 'zero' === $common_mode ) {
			$item->thumbnail_id        = null;
			$item->thumbnail_gdrive_id = null;
			$item->og_thumbnail_id     = null;
		}
		$marker_preimage = array( $item->thumbnail_id, $item->thumbnail_gdrive_id, $item->og_thumbnail_id );
		visibility_reset_primary_write_case( $item );
		$GLOBALS['visibility_recovery_exists'] = false;
		$db->cover_faults[ 'numeric-strings' === $common_mode ? 'common-readback' : 'update' ] = $common_mode;
		$result = $writer->update_item(
			501,
			array(
				'title'          => 'Proved common cover tuple',
				'thumbnail_path' => 'temp/common-cover.jpg',
			)
		);
		visibility_containment_assert(
			501 === $result
			&& hash_equals( (string) $GLOBALS['visibility_copy_reference'], (string) $db->item->thumbnail_path )
			&& $db->item->thumbnail_path === $db->item->og_image_path
			&& array( $db->item->thumbnail_id, $db->item->thumbnail_gdrive_id, $db->item->og_thumbnail_id ) === $marker_preimage,
			$common_visibility . '/' . $common_mode . ' accepts the canonical path tuple and preserves stored markers'
		);
		$prepared = array_map(
			static function ( $query ) {
				return str_replace( '`', '', $query );
			},
			$db->common_cover_prepared
		);
		visibility_containment_assert(
			2 === count( $prepared )
			&& 0 === strpos( $prepared[0], 'UPDATE wp_free_library_items SET thumbnail_path =' )
			&& false !== strpos( $prepared[0], ', og_image_path =' )
			&& false !== strpos( $prepared[0], ' WHERE id = 501' )
			&& 'SELECT id, thumbnail_path, og_image_path, extra_data FROM wp_free_library_items WHERE id = 501 FOR UPDATE' === $prepared[1]
			&& false === strpos( implode( ' ', $prepared ), 'thumbnail_id' )
			&& false === strpos( implode( ' ', $prepared ), 'thumbnail_gdrive_id' )
			&& false === strpos( implode( ' ', $prepared ), 'og_thumbnail_id' ),
			$common_visibility . '/' . $common_mode . ' prepares only canonical cover fields'
		);
		visibility_containment_assert( 1 === $GLOBALS['visibility_cover_queue_calls'] && 0 === $GLOBALS['visibility_save_versions_calls'] && null === $db->transaction_item && false === $db->suppress_errors( false ), 'healthy common cover commits, dispatches once and restores unsuppressed diagnostics' );
	}
}

// Reject arbitrary/malformed common tuples before any database write.
$common_tuple_writer   = new ReflectionMethod( Free_Library_Item_Write_Service::class, 'persist_current_cover_tuple' );
$common_tuple          = array(
	'thumbnail_path' => 'free-library/items/item_501/proved.jpg',
	'og_image_path'  => 'free-library/items/item_501/proved.jpg',
);
$invalid_common_tuples = array( array( 0, $common_tuple ), array( '501', $common_tuple ) );
foreach ( array(
	'thumbnail_path'      => '',
	'og_image_path'       => array(),
	'thumbnail_id'        => 0,
	'og_thumbnail_id'     => null,
	'thumbnail_gdrive_id' => 'retained-marker',
	'extra_data'          => array(),
	'title'               => 'Arbitrary metadata',
) as $common_field => $common_value ) {
	$invalid_common_tuples[] = array( 501, array_merge( $common_tuple, array( $common_field => $common_value ) ) );
}
$missing_common_field = $common_tuple;
unset( $missing_common_field['og_image_path'] );
$invalid_common_tuples[] = array( 501, $missing_common_field );
foreach ( $invalid_common_tuples as $common_case ) {
	visibility_reset_primary_write_case( visibility_containment_item( 'standalone' ) );
	$preimage = wp_json_encode( $db->item );
	$result   = $common_tuple_writer->invoke( $writer, $common_case[0], $common_case[1] );
	visibility_containment_assert( visibility_containment_error_is( $result, 'library_cover_migration_update_failed' ) && wp_json_encode( $db->item ) === $preimage && array() === $db->updates && array() === $db->row_queries, 'malformed target or tuple cannot reach common cover persistence' );
}

// Unverified staged rollback must retain the destination and refuse later work.
foreach ( array( 'false', 'throw', 'diagnostic', 'malformed', 'multiple', 'active', 'applied-throw' ) as $common_mode ) {
	visibility_reset_primary_write_case( visibility_containment_item( 'standalone', 'private' ) );
	$GLOBALS['visibility_recovery_exists'] = false;
	$db->cover_faults['common-readback']   = 'mismatch';
	$db->cover_faults['rollback']          = $common_mode;
	$result                                = $writer->update_item(
		501,
		array(
			'title'          => 'Uncertain rollback retained',
			'thumbnail_path' => 'temp/common-cover.jpg',
		)
	);
	$common_rollback_unverified_connection = in_array( $common_mode, array( 'false', 'throw', 'malformed', 'active' ), true );
	$common_rollback_original_data         = array(
		'status'              => 500,
		'transaction_outcome' => 'unverified',
	);
	if ( $common_rollback_unverified_connection ) {
		$common_rollback_original_data['activity_cleanup']   = 'unverified';
		$common_rollback_original_data['cache_invalidation'] = 'unverified';
	}
	$common_rollback_error_data = visibility_expected_recovery_data( $common_rollback_original_data, 501, 'save' );
	visibility_containment_assert(
		visibility_containment_error_is( $result, 'library_cover_migration_update_failed' )
		&& $common_rollback_error_data === $result->get_error_data(),
		$common_mode . ' contains an unverified common-cover rollback'
	);
	$expected_common_cache_attempts = $common_rollback_unverified_connection ? 0 : 1;
	visibility_containment_assert(
		true === $GLOBALS['visibility_recovery_exists']
		&& ! in_array( array( 'delete', $GLOBALS['visibility_upload_result'] ), $GLOBALS['visibility_local_calls'], true )
		&& 0 === $GLOBALS['visibility_cover_queue_calls']
		&& 0 === $GLOBALS['visibility_save_versions_calls']
		&& count( array_keys( $GLOBALS['visibility_followup_events'], 'cache', true ) ) === $expected_common_cache_attempts
		&& ( $common_rollback_unverified_connection ? array() : array( 'SELECT id, status, visibility, access_level, is_unlisted, lms_mode, extra_data FROM wp_free_library_items WHERE id = 501' ) ) === $db->failed_activity_queries,
		$common_mode . ' retains both copies and runs only finalizers allowed by the proved connection state'
	);
}

// Full staged-save lifecycle faults share the attachment control/receipt machinery.
$staged_lifecycle_cases = array();
foreach ( array( 'active', 'false', 'throw', 'diagnostic', 'diagnostic-nonstring', 'malformed', 'applied-false', 'applied-throw', 'multiple', 'unknown' ) as $staged_mode ) {
	$staged_lifecycle_cases[] = array( 'start', $staged_mode, 'library_cover_migration_transaction_failed' );
}
foreach ( array( 'false', 'throw', 'diagnostic', 'diagnostic-nonstring', 'applied-false', 'applied-throw', 'malformed', 'multiple', 'active', 'unknown' ) as $staged_mode ) {
	$staged_lifecycle_cases[] = array( 'commit', $staged_mode, 'library_cover_migration_commit_failed' );
}
foreach ( array( 'false', 'throw', 'diagnostic-nonstring', 'multiple', 'unknown' ) as $staged_mode ) {
	$staged_lifecycle_cases[] = array( 'rollback', $staged_mode, 'library_cover_migration_update_failed' );
}
foreach ( $staged_lifecycle_cases as $case ) {
	list( $boundary, $staged_mode, $code ) = $case;
	visibility_reset_primary_write_case( visibility_containment_item( 'standalone', 'private' ) );
	$db->cover_faults[ $boundary ] = $staged_mode;
	if ( 'rollback' === $boundary ) {
		$db->cover_faults['update'] = 'false';
	}
	$preimage = wp_json_encode( $db->item );
	$result   = $writer->update_item(
		501,
		array(
			'title'          => 'Lifecycle failure',
			'thumbnail_path' => 'temp/lifecycle.jpg',
		)
	);
	$label    = 'staged/' . $boundary . '/' . $staged_mode;
	visibility_containment_assert( visibility_containment_error_is( $result, $code ) && 500 === $result->get_error_data()['status'], $label . ' preserves the finite failure' );
	visibility_containment_assert( 0 === $GLOBALS['visibility_cover_queue_calls'] && 0 === $GLOBALS['visibility_save_versions_calls'], $label . ' stops before later queues' );
	if ( 'start' === $boundary ) {
		visibility_containment_assert( array() === $db->updates && array() === $GLOBALS['visibility_local_calls'] && 0 === $GLOBALS['visibility_ownership_releases'] && wp_json_encode( $db->item ) === $preimage, $label . ' requires exact start proof before metadata or copy' );
		$rollback_expected = in_array( $staged_mode, array( 'diagnostic', 'diagnostic-nonstring', 'applied-false', 'applied-throw', 'multiple' ), true );
		visibility_containment_assert( ( array( 'START TRANSACTION', 'ROLLBACK AND NO CHAIN NO RELEASE' ) === $db->ownership_controls ) === $rollback_expected, $label . ' controls only a proved just-attempted active start' );
		visibility_containment_assert( ( 'unverified' === ( $result->get_error_data()['transaction_outcome'] ?? '' ) ) === ( 'unknown' === $staged_mode ), $label . ' distinguishes unproved start closure' );
	} else {
		visibility_containment_assert( is_file( $GLOBALS['visibility_copy_path'] ) && true === $GLOBALS['visibility_recovery_exists'] && 0 === $GLOBALS['visibility_owned_deletes'] && 1 === $GLOBALS['visibility_ownership_releases'] && ! is_resource( $GLOBALS['visibility_copy_handle'] ), $label . ' retains ambiguous copies and releases the receipt' );
		visibility_containment_assert( 'unverified' === ( $result->get_error_data()['transaction_outcome'] ?? '' ), $label . ' marks the unproved staged outcome' );
		visibility_containment_assert( ! in_array( 'COMMIT', $db->ownership_controls, true ) && ! in_array( 'ROLLBACK', $db->ownership_controls, true ), $label . ' avoids inherited chain/release controls' );
		if ( 'commit' === $boundary && in_array( $staged_mode, array( 'applied-false', 'applied-throw', 'diagnostic', 'diagnostic-nonstring', 'multiple' ), true ) ) {
			visibility_containment_assert( $db->item->thumbnail_path === $GLOBALS['visibility_copy_reference'] && array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) === $db->ownership_controls, $label . ' never fabricates rollback after an idle applied commit' );
		}
	}
}

foreach ( array( 'public', 'private' ) as $visibility ) {
	foreach ( array( false, true ) as $create ) {
		foreach ( array( '', 'tuple-failure', 'body-throw' ) as $staged_mode ) {
			visibility_reset_primary_write_case( $create ? null : visibility_containment_item( 'standalone', $visibility ) );
			if ( 'tuple-failure' === $staged_mode ) {
				$db->cover_faults['update'] = 'false';
			}
			$GLOBALS['visibility_fallback_throw'] = 'body-throw' === $staged_mode;
			$payload                              = array(
				'title'          => 'Owned staged save',
				'visibility'     => $visibility,
				'thumbnail_path' => 'temp/lifecycle.jpg',
			);
			if ( ! $create ) {
				$payload['item_id'] = 501;
			}
			$result = visibility_run_primary_save_logic( $writer, $primary_save_logic, $payload );
			$label  = $visibility . '/' . ( $create ? 'create' : 'update' ) . '/' . $staged_mode;
			visibility_containment_assert( 1 === $GLOBALS['visibility_ownership_releases'] && ! is_resource( $GLOBALS['visibility_copy_handle'] ), $label . ' releases the exact held receipt' );
			visibility_containment_assert( 1 === preg_match( '~cover-[a-f0-9]{32}\.jpg$~', $GLOBALS['visibility_copy_reference'] ), $label . ' uses an unpredictable operation-local destination' );
			if ( '' === $staged_mode ) {
				visibility_containment_assert( 501 === $result && null === $db->transaction_item && $db->item->thumbnail_path === $GLOBALS['visibility_copy_reference'] && array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) === $db->ownership_controls && is_file( $GLOBALS['visibility_copy_path'] ) && 1 === $GLOBALS['visibility_cover_queue_calls'], $label . ' accepts native integer-zero controls with exact inactive commit proof' );
				visibility_containment_assert( 'private' === $visibility ? ! $GLOBALS['visibility_recovery_exists'] : in_array( array( 'delete', 'temp/lifecycle.jpg' ), $GLOBALS['visibility_local_calls'], true ), $label . ' keeps established successful staged retry cleanup' );
			} else {
				visibility_containment_assert( visibility_containment_error_is( $result, 'body-throw' === $staged_mode ? 'item_save_failed' : 'library_cover_migration_update_failed' ) && array( 'status' => 500 ) === $result->get_error_data() && null === $db->transaction_item && ( ! $create || null === $db->item ), $label . ' preserves required-write or contained precommit failure after verified rollback' );
				visibility_containment_assert( 1 === $GLOBALS['visibility_owned_deletes'] && ! is_file( $GLOBALS['visibility_copy_path'] ) && 0 === $GLOBALS['visibility_cover_queue_calls'], $label . ' compensates only its proved unreferenced held destination' );
				visibility_containment_assert( 'private' === $visibility ? $GLOBALS['visibility_recovery_exists'] : ! in_array( array( 'delete', 'temp/lifecycle.jpg' ), $GLOBALS['visibility_local_calls'], true ), $label . ' retains its retry source' );
			}
		}
	}
}

// Cache cleanup cannot mask the original finite staged failure or skip release.
visibility_reset_primary_write_case( visibility_containment_item( 'standalone', 'private' ) );
$db->cover_faults['update']        = 'false';
$GLOBALS['visibility_cache_throw'] = true;
$result                            = $writer->update_item(
	501,
	array(
		'title'          => 'Throwing cache hook',
		'thumbnail_path' => 'temp/lifecycle.jpg',
	)
);
visibility_containment_assert(
	visibility_containment_error_is( $result, 'library_cover_migration_update_failed' )
	&& array(
		'status'             => 500,
		'cache_invalidation' => 'unverified',
	) === $result->get_error_data()
	&& null === $db->transaction_item
	&& ! is_file( $GLOBALS['visibility_copy_path'] )
	&& 1 === $GLOBALS['visibility_owned_deletes']
	&& 1 === $GLOBALS['visibility_ownership_releases']
	&& ! is_resource( $GLOBALS['visibility_copy_handle'] )
	&& true === $GLOBALS['visibility_recovery_exists']
	&& array( 'cache' ) === $GLOBALS['visibility_followup_events'],
	'The throwing cache hook preserves the finite error, one cache uncertainty, verified rollback compensation, and receipt release.'
);

// Optional postcommit faults preserve the committed tuple, release and later work.
$followup_previous_versions = $db->versions;
foreach ( array( 'queue', 'cleanup', 'attachment' ) as $followup_fault ) {
	visibility_reset_primary_write_case( visibility_containment_item( 'standalone', 'public' ) );
	$payload = array(
		'item_id'        => 501,
		'title'          => 'Postcommit follow-up',
		'thumbnail_path' => 'temp/postcommit.jpg',
	);
	if ( 'queue' === $followup_fault ) {
		$GLOBALS['visibility_queue_throw'] = true;
	} elseif ( 'cleanup' === $followup_fault ) {
		$GLOBALS['visibility_delete_throw_reference'] = 'temp/postcommit.jpg';
	} else {
		$GLOBALS['visibility_finalize_throw']  = true;
		$GLOBALS['visibility_attachment_path'] = $attachment_source;
		$payload['thumbnail_path']             = '';
		$payload['thumbnail_id']               = 61;
	}
	$result = $primary_save_logic->invoke( $writer, $payload, null, null );
	visibility_containment_assert( 501 === $result && null === $db->transaction_item && $db->item->thumbnail_path === $GLOBALS['visibility_copy_reference'] && is_file( $GLOBALS['visibility_copy_path'] ) && 0 === $GLOBALS['visibility_owned_delete_attempts'] && ( 'attachment' === $followup_fault ? 2 : 1 ) === $GLOBALS['visibility_ownership_releases'] && ! is_resource( $GLOBALS['visibility_copy_handle'] ), $followup_fault . ' preserves committed tuple and held receipt release without compensation' );
	visibility_containment_assert( 1 === $GLOBALS['visibility_cover_queue_calls'] && array( 'cache', 'collage' ) === $GLOBALS['visibility_followup_events'], $followup_fault . ' attempts derivative dispatch and later cache/collage' );
	if ( 'attachment' === $followup_fault ) {
		visibility_containment_assert( 0 === $GLOBALS['visibility_cleanup_finalize_calls'] && 0 === $GLOBALS['visibility_cleanup_queue_calls'], 'Attachment selection never invokes original deletion finalizers or tombstones.' );
	}
}

visibility_reset_primary_write_case( visibility_containment_item( 'standalone', 'public' ) );
$GLOBALS['visibility_queue_throw']  = true;
$GLOBALS['visibility_media_result'] = new WP_Error( 'required_media_failed', 'Required media write failed.', array( 'status' => 503 ) );
$result                             = $primary_save_logic->invoke(
	$writer,
	array(
		'item_id'        => 501,
		'title'          => 'Required later failure',
		'thumbnail_path' => 'temp/later-required.jpg',
		'versions'       => array(
			array(
				'source_type'  => 'local_file',
				'source_value' => 'protected-local://staged/book.pdf',
			),
		),
	),
	null,
	null
);
visibility_containment_assert(
	$GLOBALS['visibility_media_result'] === $result
	&& visibility_expected_recovery_data( array( 'status' => 503 ), 501, 'save' ) === $result->get_error_data()
	&& null === $db->transaction_item
	&& 1 === $GLOBALS['visibility_cover_queue_calls']
	&& 1 === $GLOBALS['visibility_save_versions_calls']
	&& 0 === $GLOBALS['visibility_owned_delete_attempts'],
	'Optional queue failure preserves the required media error and adds the known-root recovery fields after committed cover.'
);

// The shared event stream proves independent save follow-ups and required failures.
foreach ( array( 'subtitle', 'builder', 'marker', 'collage', 'collage-error', 'remove', 'cache', 'remove-cache' ) as $save_followup_case ) {
	$item                   = visibility_containment_item( 'standalone', str_starts_with( $save_followup_case, 'remove' ) ? 'private' : 'public' );
	$item->post_to_activity = 1;
	visibility_reset_primary_write_case( $item );
	$db->versions = array();
	$payload      = array(
		'item_id'          => 501,
		'title'            => 'Save follow-ups',
		'post_to_activity' => 1,
	);
	if ( 'subtitle' === $save_followup_case ) {
		$GLOBALS['visibility_subtitle_throw'] = true;
		$payload['versions']                  = array(
			array(
				'id'           => 901,
				'source_type'  => 'youtube',
				'source_value' => 'abcdefghijk',
				'version_role' => 'main',
			),
		);
		$db->versions                         = array(
			(object) array(
				'id'               => 901,
				'item_id'          => 501,
				'source_type'      => 'youtube',
				'source_value'     => 'abcdefghijk',
				'readiness_status' => 'ready',
				'version_role'     => 'main',
				'is_primary'       => 1,
				'menu_order'       => 0,
			),
		);
	}
	$GLOBALS['visibility_builder_throw']         = 'builder' === $save_followup_case;
	$GLOBALS['visibility_marker_throw']          = 'marker' === $save_followup_case;
	$GLOBALS['visibility_collage_throw']         = 'collage' === $save_followup_case;
	$GLOBALS['visibility_collage_result']        = 'collage-error' === $save_followup_case ? new WP_Error( 'collage_deferred', 'Sensitive callback details.' ) : true;
	$GLOBALS['visibility_activity_present']      = str_starts_with( $save_followup_case, 'remove' );
	$GLOBALS['visibility_activity_remove_throw'] = $GLOBALS['visibility_activity_present'];
	$GLOBALS['visibility_cache_throw']           = in_array( $save_followup_case, array( 'cache', 'remove-cache' ), true );
	$result                                      = $primary_save_logic->invoke( $writer, $payload, null, null );
	$events                                      = $GLOBALS['visibility_followup_events'];
	visibility_containment_assert( array( 'cache', 'collage' ) === array_slice( $events, -2 ) && 1 === count( array_keys( $events, 'cache', true ) ), $save_followup_case . ' attempts end cache exactly once and then collage' );
	if ( str_starts_with( $save_followup_case, 'remove' ) ) {
		$expected = array(
			'status'  => 500,
			'item_id' => 501,
		);
		if ( 'remove-cache' === $save_followup_case ) {
			$expected['cache_invalidation'] = 'unverified';
		}
		$expected = visibility_expected_recovery_data( $expected, 501, 'save' );
		visibility_containment_assert( visibility_containment_error_is( $result, 'item_activity_cleanup_failed' ) && 'Public activity removal could not be verified.' === $result->get_error_message() && $expected === $result->get_error_data() && array( 'remove', 'cache', 'collage' ) === $events, $save_followup_case . ' preserves exact required activity error with optional cache evidence' );
	} elseif ( 'cache' === $save_followup_case ) {
		visibility_containment_assert(
			visibility_containment_error_is( $result, 'item_cache_invalidation_failed' )
			&& 'Public cache invalidation could not be completed.' === $result->get_error_message()
			&& visibility_expected_recovery_data(
				array(
					'status'             => 500,
					'item_id'            => 501,
					'cache_invalidation' => 'unverified',
				),
				501,
				'save'
			) === $result->get_error_data(),
			'cache-only failure returns finite uncertainty after publication/marker/collage'
		);
	} else {
		visibility_containment_assert( 501 === $result, $save_followup_case . ' optional failure retains saved identity' );
	}
	if ( 'builder' === $save_followup_case ) {
		visibility_containment_assert( array( 'builder', 'cache', 'collage' ) === $events && 1 === $db->item->post_to_activity, 'builder throw skips publication and marker' );
	}
	if ( 'subtitle' === $save_followup_case ) {
		visibility_containment_assert( array( 'subtitle', 'builder', 'publish', 'marker', 'cache', 'collage' ) === $events, 'subtitle throw retains ordered activity/cache/collage follow-ups' );
	}
}
foreach ( array( false, null, 0, new WP_Error( 'raw_publication', 'Raw publication result.' ), 19 ) as $raw_publication_result ) {
	$item                   = visibility_containment_item( 'standalone', 'public' );
	$item->post_to_activity = 1;
	visibility_reset_primary_write_case( $item );
	$GLOBALS['visibility_activity_result'] = $raw_publication_result;
	$result                                = $primary_save_logic->invoke(
		$writer,
		array(
			'item_id'          => 501,
			'title'            => 'Legacy publication result',
			'post_to_activity' => 1,
		),
		null,
		null
	);
	visibility_containment_assert( 501 === $result && 0 === $db->item->post_to_activity && array( 'builder', 'publish', 'marker', 'cache', 'collage' ) === $GLOBALS['visibility_followup_events'], 'raw publication result preserves unconditional legacy marker and later follow-ups' );
}

$db->versions = $followup_previous_versions;

// Stricter current diagnostics and actual held-file drift retain staged copies.
foreach ( array( 'reference', 'swapped', 'changed', 'closed', 'renamed' ) as $refusal ) {
	visibility_reset_primary_write_case( visibility_containment_item( 'standalone', 'private' ) );
	$db->cover_faults['update'] = 'false';
	if ( 'reference' === $refusal ) {
		$db->reference_family  = 'item_versions';
		$db->reference_payload = '{"replacement_history":"@UNICODE_NONCE@"}';

	} elseif ( 'renamed' === $refusal ) {
		$GLOBALS['visibility_copy_rename'] = true;
	} else {
		$GLOBALS['visibility_copy_hook'] = static function ( $receipt ) use ( $refusal ) {
			if ( 'swapped' === $refusal ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Replace only the current synthetic held-copy path to prove inode refusal.
				unlink( $receipt['path'] );
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A new synthetic inode must never be compensated by the old receipt.
				file_put_contents( $receipt['path'], 'substitute-copy' );
			} elseif ( 'changed' === $refusal ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Change only synthetic destination bytes while retaining its inode.
				file_put_contents( $receipt['path'], 'changed-copy' );
			} else {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- A released synthetic receipt must refuse compensation.
				fclose( $receipt['handle'] );
			}
		};
	}
	$result = $writer->update_item(
		501,
		array(
			'title'          => 'Refused staged compensation',
			'thumbnail_path' => 'temp/lifecycle.jpg',
		)
	);
	visibility_containment_assert( visibility_containment_error_is( $result, 'library_cover_migration_update_failed' ) && null === $db->transaction_item && is_file( $GLOBALS['visibility_copy_path'] ) && 0 === $GLOBALS['visibility_owned_deletes'] && 1 === $GLOBALS['visibility_ownership_releases'] && ! is_resource( $GLOBALS['visibility_copy_handle'] ) && true === $GLOBALS['visibility_recovery_exists'], $refusal . ' retains uncertain staged destination plus retry and releases the receipt' );
}

// Shared compensation keeps every original family/column nonce guard.
$reference_cases = array(
	array( 'items', 'thumbnail_path', '@NONCE@' ),
	array( 'items', 'og_image_path', '@NONCE@' ),
	array( 'item_versions', 'source_metadata', '{"original_source_type":"local_file","original_source_value":"@UNICODE_NONCE@"}' ),
	array( 'items', 'extra_data', '{"nested":{"path":"@UNICODE_NONCE@"}}' ),
	array( 'items', 'extra_data', 'invalid nonempty json' ),
	array( 'authors', 'photo_path', '@NONCE@' ),
	array( 'authors', 'og_photo_path', '@NONCE@' ),
	array( 'item_versions', 'source_value', '@NONCE@' ),
	array( 'item_versions', 'source_metadata', '{"pdf_replacement":{"prior_cover":{"thumbnail_path":"@UNICODE_NONCE@"}}}' ),
	array( 'item_versions', 'source_metadata', '{"pdf_replacement_history":[{"prior_marker":{"prior_cover":{"og_image_path":"@UNICODE_NONCE@"}}}]}' ),
	array( 'item_versions', 'source_metadata', 'invalid nonempty json' ),
	array( 'item_versions', 'source_metadata', '{"legacy_translation":{"source_value":"@UNICODE_NONCE@"}}' ),
);
foreach ( $reference_cases as $reference_case ) {
	list( $family, $column, $payload ) = $reference_case;
	visibility_reset_primary_write_case( visibility_containment_item( 'standalone', 'private' ) );
	$GLOBALS['visibility_recovery_exists'] = true;
	$db->cover_faults['update']            = 'false';
	$db->root_source_columns_absent        = true;
	$db->reference_family                  = $family;
	$db->reference_payload                 = $payload;
	$preimage                              = wp_json_encode( $db->item );
	$result                                = $writer->update_item(
		501,
		array(
			'title'          => 'Referenced staged copy retained',
			'thumbnail_path' => 'temp/lifecycle.jpg',
		)
	);
	$label                                 = $family . '/' . $column;
	visibility_containment_assert( visibility_containment_error_is( $result, 'library_cover_migration_update_failed' ) && array( 'status' => 500 ) === $result->get_error_data() && null === $db->transaction_item && wp_json_encode( $db->item ) === $preimage, $label . ' rolls back the complete item and revision after tuple-write failure' );
	visibility_containment_assert( is_file( $GLOBALS['visibility_copy_path'] ) && 0 === $GLOBALS['visibility_owned_delete_attempts'] && 1 === $GLOBALS['visibility_ownership_releases'] && ! is_resource( $GLOBALS['visibility_copy_handle'] ), $label . ' retains referenced or malformed-metadata copies and releases the receipt' );
	visibility_containment_assert( true === $GLOBALS['visibility_recovery_exists'] && 0 === $GLOBALS['visibility_cover_queue_calls'] && 0 === $GLOBALS['visibility_save_versions_calls'], $label . ' retains the protected retry source and stops later queues and media' );
	visibility_containment_assert(
		(bool) array_filter(
			$db->reference_queries,
			static function ( $query ) use ( $family, $column ) {
				return str_contains( $query, 'FROM wp_free_library_' . $family . ' ' ) && str_contains( $query, $column );
			}
		),
		$label . ' remains included in the current-reference proof'
	);
}

// Every original fail-closed freshness, reference and queue read remains covered.
foreach ( array( 'fresh', 'reference', 'queue' ) as $read_boundary ) {
	foreach ( array( 'false', 'throw', 'diagnostic', 'diagnostic-nonstring', 'malformed', 'null', 'row-malformed' ) as $read_mode ) {
		visibility_reset_primary_write_case( visibility_containment_item( 'standalone', 'private' ) );
		$GLOBALS['visibility_recovery_exists'] = true;
		$db->cover_faults['update']            = 'false';
		$db->cover_faults[ $read_boundary ]    = $read_mode;
		$preimage                              = wp_json_encode( $db->item );
		$result                                = $writer->update_item(
			501,
			array(
				'title'          => 'Unknown staged reference retained',
				'thumbnail_path' => 'temp/lifecycle.jpg',
			)
		);
		$label                                 = $read_boundary . '/' . $read_mode;
		visibility_containment_assert( visibility_containment_error_is( $result, 'library_cover_migration_update_failed' ) && array( 'status' => 500 ) === $result->get_error_data() && null === $db->transaction_item && wp_json_encode( $db->item ) === $preimage, $label . ' rolls back the complete item and revision after tuple-write failure' );
		visibility_containment_assert( is_file( $GLOBALS['visibility_copy_path'] ) && 0 === $GLOBALS['visibility_owned_delete_attempts'] && 1 === $GLOBALS['visibility_ownership_releases'] && ! is_resource( $GLOBALS['visibility_copy_handle'] ), $label . ' retains the uncertain copy and releases its receipt' );
		visibility_containment_assert( true === $GLOBALS['visibility_recovery_exists'] && 0 === $GLOBALS['visibility_cover_queue_calls'] && 0 === $GLOBALS['visibility_save_versions_calls'], $label . ' retains the protected retry source and stops later queue and media work' );
	}
}

// The current target read tolerates retired optional marker columns but fails closed on present bad data.
$markerless_fresh_item = visibility_containment_item( 'standalone', 'private' );
unset( $markerless_fresh_item->thumbnail_id, $markerless_fresh_item->thumbnail_gdrive_id, $markerless_fresh_item->og_thumbnail_id );
visibility_reset_primary_write_case( $markerless_fresh_item );
$GLOBALS['visibility_recovery_exists'] = false;
$db->cover_faults['update']            = 'false';
$markerless_fresh_result               = $writer->update_item(
	501,
	array(
		'title'          => 'Markerless failed staged replacement',
		'thumbnail_path' => 'temp/markerless-cover.jpg',
	)
);
$fresh_target_queries                  = array_values(
	array_filter(
		$db->row_queries,
		static function ( $query ) {
			return str_starts_with( $query, 'SELECT * FROM wp_free_library_items WHERE id = 501 LIMIT 1' );
		}
	)
);
visibility_containment_assert(
	visibility_containment_error_is( $markerless_fresh_result, 'library_cover_migration_update_failed' )
	&& array( 'SELECT * FROM wp_free_library_items WHERE id = 501 LIMIT 1' ) === $fresh_target_queries
	&& null === $db->transaction_item
	&& 1 === $GLOBALS['visibility_owned_deletes']
	&& 1 === $GLOBALS['visibility_owned_delete_attempts']
	&& ! is_file( $GLOBALS['visibility_copy_path'] )
	&& 1 === $GLOBALS['visibility_ownership_releases']
	&& ! property_exists( $db->item, 'thumbnail_id' )
	&& ! property_exists( $db->item, 'thumbnail_gdrive_id' )
	&& ! property_exists( $db->item, 'og_thumbnail_id' ),
	'A proved rollback with absent optional marker columns compensates only the owned unreferenced copy.'
);

foreach (
	array(
		'positive' => array( 61, 'retained-drive-marker', 63 ),
		'null'     => array( null, null, null ),
	) as $marker_case => $marker_values
) {
	$item                      = visibility_containment_item( 'standalone', 'private' );
	$item->thumbnail_id        = $marker_values[0];
	$item->thumbnail_gdrive_id = $marker_values[1];
	$item->og_thumbnail_id     = $marker_values[2];
	visibility_reset_primary_write_case( $item );
	$GLOBALS['visibility_recovery_exists'] = false;
	$db->cover_faults['update']            = 'false';
	$preimage                              = wp_json_encode( $db->item );
	$result                                = $writer->update_item(
		501,
		array(
			'title'          => 'Retained marker ' . $marker_case,
			'thumbnail_path' => 'temp/retained-marker-cover.jpg',
		)
	);
	visibility_containment_assert(
		visibility_containment_error_is( $result, 'library_cover_migration_update_failed' )
		&& hash_equals( $preimage, wp_json_encode( $db->item ) )
		&& 1 === $GLOBALS['visibility_owned_deletes']
		&& ! is_file( $GLOBALS['visibility_copy_path'] )
		&& array( $db->item->thumbnail_id, $db->item->thumbnail_gdrive_id, $db->item->og_thumbnail_id ) === $marker_values,
		$marker_case . ' present positive/NULL legacy markers are accepted and remain intact after safe compensation.'
	);
}

foreach ( array( 'wrong-identity', 'missing-id', 'missing-thumbnail-path', 'missing-og-path', 'bad-optional-marker', 'array-row', 'marker-nonce', 'suppression-uncertain' ) as $fresh_row_mode ) {
	visibility_reset_primary_write_case( visibility_containment_item( 'standalone', 'private' ) );
	$GLOBALS['visibility_recovery_exists'] = false;
	$db->cover_faults['update']            = 'false';
	$db->cover_faults['fresh']             = $fresh_row_mode;
	$preimage                              = wp_json_encode( $db->item );
	$result                                = $writer->update_item(
		501,
		array(
			'title'          => 'Retained uncertain current target ' . $fresh_row_mode,
			'thumbnail_path' => 'temp/uncertain-current-target.jpg',
		)
	);
	visibility_containment_assert(
		visibility_containment_error_is( $result, 'library_cover_migration_update_failed' )
		&& hash_equals( $preimage, wp_json_encode( $db->item ) )
		&& null === $db->transaction_item
		&& 0 === $GLOBALS['visibility_owned_deletes']
		&& 0 === $GLOBALS['visibility_owned_delete_attempts']
		&& is_file( $GLOBALS['visibility_copy_path'] )
		&& 1 === $GLOBALS['visibility_ownership_releases'],
		$fresh_row_mode . ' current-row uncertainty retains the staged copy and restores the item preimage.'
	);
}

// Restore the original raw queue dataset through the shared staged failure path.
foreach ( array( 'a:1:{i:0;s:32:"@NONCE@";}', 'broken serialization', 'a:1:{i:0;O:8:"stdClass":0:{}}', 'a:0:{}' ) as $raw_queue ) {
	visibility_reset_primary_write_case( visibility_containment_item( 'standalone', 'private' ) );
	$GLOBALS['visibility_recovery_exists'] = true;
	$db->cover_faults['update']            = 'false';
	$db->copy_queue_raw                    = $raw_queue;
	$preimage                              = wp_json_encode( $db->item );
	$result                                = $writer->update_item(
		501,
		array(
			'title'          => 'Raw staged queue proof',
			'thumbnail_path' => 'temp/lifecycle.jpg',
		)
	);
	$queue_empty                           = 'a:0:{}' === $raw_queue;
	visibility_containment_assert( visibility_containment_error_is( $result, 'library_cover_migration_update_failed' ) && array( 'status' => 500 ) === $result->get_error_data() && null === $db->transaction_item && wp_json_encode( $db->item ) === $preimage, 'Raw queue cases roll back the full item and revision after tuple-write failure' );
	visibility_containment_assert( ( 1 === $GLOBALS['visibility_owned_delete_attempts'] ) === $queue_empty && ( 1 === $GLOBALS['visibility_owned_deletes'] ) === $queue_empty && is_file( $GLOBALS['visibility_copy_path'] ) !== $queue_empty, 'Raw nonce, malformed and object queues retain copies; exact empty queue permits held-copy compensation' );
	visibility_containment_assert( 1 === $GLOBALS['visibility_ownership_releases'] && ! is_resource( $GLOBALS['visibility_copy_handle'] ) && true === $GLOBALS['visibility_recovery_exists'] && 0 === $GLOBALS['visibility_cover_queue_calls'] && 0 === $GLOBALS['visibility_save_versions_calls'], 'Every raw queue case releases the receipt, retains protected retry bytes and stops later queues and media' );
}

// Durable unsafe-private detachment must itself have exact persisted proof.
foreach ( array( '', 'zero', 'zero-mismatch', 'diagnostic', 'diagnostic-nonstring', 'false', 'throw', 'multiple' ) as $clear_mode ) {
	$item                 = visibility_containment_item( 'standalone', 'private' );
	$item->thumbnail_path = 'free-library/items/item_501/unsafe.jpg';
	visibility_reset_primary_write_case( $item );
	$db->cover_faults['update'] = $clear_mode;
	$db->cover_faults['start']  = 'false';
	$result                     = $writer->update_item(
		501,
		array(
			'title'          => 'Durable correction',
			'thumbnail_path' => 'temp/lifecycle.jpg',
		)
	);
	$cleared                    = in_array( $clear_mode, array( '', 'zero' ), true );
	visibility_containment_assert( visibility_containment_error_is( $result, $cleared ? 'library_cover_migration_transaction_failed' : 'library_unsafe_cover_clear_failed' ) && ( $cleared ? '' === $db->item->thumbnail_path : 0 < $GLOBALS['visibility_cache_bumps'] ), $clear_mode . ' proves durable detachment or refuses before staged start' );
	visibility_containment_assert( ( array( 'START TRANSACTION' ) === $db->ownership_controls ) === $cleared && array() === $GLOBALS['visibility_local_calls'], $clear_mode . ' never enters staged writes after unproved unsafe clear' );
}
echo "Full staged lifecycle and held destination controls passed.\n";
// PDF provenance bytes are part of the same required common cover write.
foreach ( array( 'extra-mismatch', '' ) as $common_mode ) {
	visibility_reset_primary_write_case( visibility_containment_item( 'standalone', 'private' ) );
	$GLOBALS['visibility_recovery_exists'] = false;
	$db->versions                          = array( $cover_version );
	$db->cover_faults['common-readback']   = $common_mode;
	$preimage                              = wp_json_encode( $db->item );
	$result                                = $writer->update_item(
		501,
		array(
			'thumbnail_path'    => 'temp/common-cover.jpg',
			'extra_data'        => $cover_extra,
			'expected_revision' => 4,
		),
		array(
			'operation'          => 'item_pdf_cover',
			'source_fingerprint' => $cover_source_fingerprint,
			'version_id'         => 20,
		)
	);
	if ( '' !== $common_mode ) {
		visibility_containment_assert( visibility_containment_error_is( $result, 'library_cover_migration_update_failed' ) && wp_json_encode( $db->item ) === $preimage && 0 === $GLOBALS['visibility_cover_queue_calls'], 'PDF provenance readback mismatch rolls back rather than reporting cover success' );
	} else {
		$common_extra = json_decode( $db->item->extra_data, true );
		visibility_containment_assert( 501 === $result && $cover_source_fingerprint === $common_extra[ Free_Library_Item_PDF_Cover_Service::PROVENANCE_KEY ]['fingerprint'] && 1 === preg_match( '/^[a-f0-9]{64}$/', $common_extra[ Free_Library_Item_PDF_Cover_Service::PROVENANCE_KEY ]['cover_identity'] ), 'PDF common-cover success persists both exact provenance and final cover identity' );
	}
}
echo "Common staged/PDF cover tuple controls passed.\n";

// Retained controls run first when the fixture selects an exact older service.
// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Write one fixed standalone fixture control receipt to STDOUT.
fwrite( STDOUT, "PASS: retained item-write containment controls.\n" );

// Existing managed covers remain editable without a filesystem existence check.
foreach ( array( 'free-library/items/item_501/retained-cover.jpg', 'protected-local://items/item_501/retained-cover.jpg' ) as $retained_cover_path ) {
	foreach ( array( 'omitted', 'null', 'unchanged', 'clear' ) as $cover_field_mode ) {
		$item                 = visibility_containment_item( 'standalone', 'private' );
		$item->thumbnail_path = $retained_cover_path;
		visibility_reset_primary_write_case( $item );
		$db->transaction_item = clone $item;
		$caller_before        = wp_json_encode( $db->transaction_item );
		$payload              = array( 'title' => 'Retained managed cover edit' );
		if ( 'omitted' !== $cover_field_mode ) {
			$payload['thumbnail_path'] = 'null' === $cover_field_mode ? null : ( 'clear' === $cover_field_mode ? '' : $retained_cover_path );
		}
		$result = $writer->update_item( 501, $payload );
		visibility_containment_assert( 501 === $result && ( 'clear' === $cover_field_mode ? '' : $retained_cover_path ) === $db->item->thumbnail_path, 'unchanged managed cover preserves omission/null/explicit/clear precedence' );
		visibility_containment_assert( wp_json_encode( $db->transaction_item ) === $caller_before && array() === $db->ownership_controls && 0 === $db->cover_probe_count, 'retained managed cover edit preserves caller transaction ownership' );
	}
}

$invalid_managed_covers = array(
	'free-library/items/item_777/foreign-cover.jpg',
	'protected-local://items/item_777/foreign-cover.jpg',
	'items/item_777/temp/fake-stage.jpg',
);
foreach ( array( 'create', 'update', 'core-create', 'core-update' ) as $write_operation ) {
	foreach ( $invalid_managed_covers as $invalid_managed_cover ) {
		foreach ( array( false, true ) as $caller_active ) {
			$creating = in_array( $write_operation, array( 'create', 'core-create' ), true );
			$item     = $creating ? null : visibility_containment_item( 'standalone', 'private' );
			if ( $item ) {
				$item->thumbnail_path = 'free-library/items/item_501/unsafe-existing-cover.jpg';
			}
			visibility_reset_primary_write_case( $item );
			if ( $caller_active ) {
				$db->transaction_item = $item ? clone $item : false;
			}
			$before  = wp_json_encode( array( $db->item, $db->transaction_item, $db->versions ) );
			$payload = array(
				'title'          => 'Refused managed cover adoption',
				'visibility'     => 'private',
				'thumbnail_path' => $invalid_managed_cover,
			);
			if ( 'create' === $write_operation ) {
				$result = $writer->create_item( $payload );
			} elseif ( 'update' === $write_operation ) {
				$result = $writer->update_item( 501, $payload );
			} else {
				if ( ! $creating ) {
					$payload['item_id'] = 501;
				}
				$result = visibility_run_primary_save_logic( $writer, $primary_save_logic, $payload );
			}
			visibility_containment_assert( visibility_containment_error_is( $result, 'rest_cover_path_invalid' ) && array( 'status' => 400 ) === $result->get_error_data() && 'The selected cover is not a valid staged image.' === $result->get_error_message(), $write_operation . ' refuses foreign/protected/fake-stage cover with a finite path error' );
			visibility_containment_assert( wp_json_encode( array( $db->item, $db->transaction_item, $db->versions ) ) === $before && 0 === $db->insert_calls && array() === $db->updates && array() === $db->relationship_mutations && array() === $db->delete_calls && array() === $db->ownership_controls, $write_operation . ' path refusal preserves primary, relationship, deletion and caller state' );
			visibility_containment_assert( array() === $GLOBALS['visibility_local_calls'] && array() === $GLOBALS['visibility_attachment_calls'] && array() === $GLOBALS['visibility_media_deletions'] && 0 === $GLOBALS['visibility_save_versions_calls'] && 0 === $GLOBALS['visibility_delete_preflight_calls'] && 0 === $GLOBALS['visibility_cleanup_queue_calls'] && 0 === $GLOBALS['visibility_cleanup_finalize_calls'] && 0 === $GLOBALS['visibility_cover_queue_calls'] && 0 === $GLOBALS['visibility_cache_bumps'], $write_operation . ' path refusal precedes provider/media/cleanup/cache effects' );
		}
	}
}

// The outer path guard also precedes provider preprocessing and deletion preflight.
visibility_reset_primary_write_case( visibility_containment_item( 'standalone', 'public' ) );
$result = $writer->update_item(
	501,
	array(
		'title'           => 'Refusal before preprocessing',
		'thumbnail_path'  => 'free-library/items/item_777/foreign-cover.jpg',
		'delete_versions' => array( 922 ),
		'versions'        => array(
			array(
				'id'          => 921,
				'source_type' => 'google_drive',
			),
		),
	)
);
visibility_containment_assert( visibility_containment_error_is( $result, 'rest_cover_path_invalid' ) && 0 === $GLOBALS['visibility_delete_preflight_calls'] && array() === $db->updates && array() === $GLOBALS['visibility_local_calls'], 'managed path refusal precedes provider preprocessing and deletion preflight' );
visibility_containment_assert(
	! array_filter(
		$db->row_queries,
		static function ( $query ) {
			return str_contains( $query, 'wp_free_library_item_versions' );
		}
	),
	'path refusal never resolves the supplied provider version'
);

// A path admitted against the first target row must be rechecked after its lock.
$item                 = visibility_containment_item( 'standalone', 'public' );
$item->thumbnail_path = 'free-library/items/item_501/initial-cover.jpg';
visibility_reset_primary_write_case( $item );
$db->cover_path_after_storage_lock = 'free-library/items/item_501/new-current-cover.jpg';
$db->transaction_item              = clone $item;
$caller_before                     = wp_json_encode( $db->transaction_item );
$result                            = $writer->update_item(
	501,
	array(
		'title'          => 'Locked path drift',
		'thumbnail_path' => $item->thumbnail_path,
	)
);
visibility_containment_assert( visibility_containment_error_is( $result, 'rest_cover_path_invalid' ) && 'free-library/items/item_501/new-current-cover.jpg' === $db->item->thumbnail_path && 'Visibility test item' === $db->item->title, 'locked target-row cover drift refuses the previously unchanged path before persistence' );
visibility_containment_assert( wp_json_encode( $db->transaction_item ) === $caller_before && array() === $db->updates && array() === $db->ownership_controls && array() === $GLOBALS['visibility_local_calls'] && 0 === $GLOBALS['visibility_save_versions_calls'] && 0 === $GLOBALS['visibility_cleanup_queue_calls'], 'locked target-row reproof leaves caller and storage effects untouched' );


// Retained visibility and shared staged matrices above precede producer controls.
$GLOBALS['editorial_writer_authorized'] = false;
$unsupported_source = FREE_LIBRARY_PLUGIN_DIR . 'unsupported-image.bmp';
// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Native-recognized synthetic BMP proves the finite MIME allowlist.
file_put_contents( $unsupported_source, 'BM' . pack( 'VvvV', 58, 0, 0, 54 ) . pack( 'V3v2V6', 40, 1, 1, 1, 24, 0, 4, 0, 0, 0, 0 ) . str_repeat( "\0", 4 ) );
visibility_containment_assert( 'image/bmp' === wp_getimagesize( $unsupported_source )['mime'], 'The unsupported source is recognized by the native image parser.' );

$producer        = new ReflectionMethod( Free_Library_Item_Write_Service::class, 'stage_attachment_cover_input' );
$attachment_hash = hash_file( 'sha256', $attachment_source );
foreach ( array( 'thumbnail_id', 'item_image_id' ) as $selector ) {
	visibility_reset_primary_write_case( visibility_containment_item( 'standalone', 'public' ) );
	$GLOBALS['visibility_attachment_path'] = $attachment_source;
	$input                                 = array(
		$selector => '61suffix',
		'title'   => 'Producer input',
	);
	$before                                = wp_json_encode( $db->item );
	$result                                = $producer->invoke( $writer, $input, $db->item );
	$expected                              = array_merge(
		$input,
		array(
			'thumbnail_path'      => 'free-library/temp/u7-xxxxxxxxxxxx-cover.png',
			'thumbnail_id'        => 0,
			'thumbnail_gdrive_id' => '',
			'og_thumbnail_id'     => 0,
		)
	);
	visibility_containment_assert( $expected === $result && wp_json_encode( $db->item ) === $before && array() === $db->updates, 'Both selectors produce the exact complete staged input before primary writes.' );
	visibility_containment_assert( 1 === $GLOBALS['visibility_ownership_releases'] && 0 === $GLOBALS['visibility_owned_deletes'] && hash_file( 'sha256', $attachment_source ) === $attachment_hash, 'Producer releases ownership and retains source bytes.' );
}
foreach ( array(
	array(),
	array(
		'thumbnail_id'   => 61,
		'thumbnail_path' => 'temp/precedence.png',
	),
	array(
		'thumbnail_id'  => 0,
		'item_image_id' => 61,
	),
) as $input ) {
	$item               = visibility_containment_item( 'standalone', 'public' );
	$item->thumbnail_id = 61;
	visibility_reset_primary_write_case( $item );
	visibility_containment_assert( $input === $producer->invoke( $writer, $input, $item ) && array() === $GLOBALS['visibility_local_calls'] && array() === $GLOBALS['visibility_attachment_calls'], 'Omitted existing IDs, path precedence and explicit canonical clears do not copy.' );
}
$item                 = visibility_containment_item( 'standalone', 'public' );
$item->thumbnail_path = 'free-library/items/501/current.png';
visibility_reset_primary_write_case( $item );
visibility_containment_assert( array( 'thumbnail_id' => 61 ) === $producer->invoke( $writer, array( 'thumbnail_id' => 61 ), $item ) && array() === $GLOBALS['visibility_local_calls'], 'Stored managed paths keep their existing precedence.' );
foreach ( array( 'missing', 'nonregular', 'unsupported', 'unowned', 'nonattachment', 'anonymous', 'throw', 'empty', 'malformed', 'scalar', 'error' ) as $producer_case ) {
	$item                      = visibility_containment_item( 'standalone', 'public' );
	$item->thumbnail_id        = 51;
	$item->og_thumbnail_id     = 52;
	$item->thumbnail_gdrive_id = 'retained-drive';
	visibility_reset_primary_write_case( $item );
	$GLOBALS['visibility_attachment_path'] = $attachment_source;
	$GLOBALS['visibility_producer_copy_mode'] = $producer_case;
	if ( 'missing' === $producer_case ) {
		$GLOBALS['visibility_attachment_path'] = FREE_LIBRARY_PLUGIN_DIR . 'missing.png';
	}
	if ( 'nonregular' === $producer_case ) {
		$GLOBALS['visibility_attachment_path'] = FREE_LIBRARY_PLUGIN_DIR;
	}
	if ( 'unsupported' === $producer_case ) {
		$GLOBALS['visibility_attachment_path'] = $unsupported_source;
	}
	if ( 'unowned' === $producer_case ) {
		$GLOBALS['visibility_attachment_owner'] = 8;
	}
	if ( 'nonattachment' === $producer_case ) {
		$GLOBALS['visibility_attachment_type'] = 'post';
	}
	if ( 'anonymous' === $producer_case ) {
		$GLOBALS['visibility_attachment_principal'] = 0;
	}
	if ( 'error' === $producer_case ) {
		$GLOBALS['visibility_upload_result'] = new WP_Error( 'synthetic_copy_failure' );
	}
	$before = wp_json_encode( $item );
	$result = $primary_save_logic->invoke(
		$writer,
		array(
			'item_id'      => 501,
			'title'        => 'Must not persist',
			'thumbnail_id' => 61,
		),
		null,
		null
	);
	$code   = in_array( $producer_case, array( 'unowned', 'nonattachment', 'anonymous' ), true ) ? 'rest_cover_attachment_forbidden' : 'library_cover_migration_storage_failed';
	visibility_containment_assert( visibility_containment_error_is( $result, $code ) && array( 'status' => 'rest_cover_attachment_forbidden' === $code ? 403 : 500 ) === $result->get_error_data(), $producer_case . ' returns the finite producer error.' );
	visibility_containment_assert( wp_json_encode( $db->item ) === $before && array() === $db->updates && array() === $db->ownership_controls && 0 === $GLOBALS['visibility_cleanup_queue_calls'] && 0 === $GLOBALS['visibility_cleanup_finalize_calls'] && 0 === $GLOBALS['visibility_cover_queue_calls'], $producer_case . ' retains the original image tuple and performs no primary or deletion effects.' );
	visibility_containment_assert( hash_file( 'sha256', $attachment_source ) === $attachment_hash && 0 === $GLOBALS['visibility_owned_delete_attempts'], $producer_case . ' retains originals and uncertain copies.' );
}
$GLOBALS['visibility_upload_result'] = 'protected-local://items/item_501/cover-unique.jpg';
visibility_reset_primary_write_case( visibility_containment_item( 'standalone', 'public' ) );
$db->item->thumbnail_id                 = 61;
$GLOBALS['visibility_attachment_owner'] = 8;
$GLOBALS['visibility_attachment_path']  = $attachment_source;
visibility_containment_assert( is_array( $producer->invoke( $writer, array( 'thumbnail_id' => 61 ), $db->item ) ), 'The exact existing attachment preserves the established claim semantics.' );
foreach ( array( 'public', 'private' ) as $producer_visibility ) {
	$item                      = visibility_containment_item( 'standalone', $producer_visibility );
	$item->thumbnail_id        = 61;
	$item->thumbnail_gdrive_id = 'retained-drive';
	visibility_reset_primary_write_case( $item );
	$result = $writer->update_item( 501, array( 'title' => 'Metadata without a selector' ) );
	visibility_containment_assert( 501 === $result && 61 === (int) $db->item->thumbnail_id && 'retained-drive' === $db->item->thumbnail_gdrive_id && array() === $GLOBALS['visibility_attachment_calls'] && ! in_array( 'upload', $GLOBALS['visibility_local_calls'], true ), 'Omitted legacy markers retain their tuple without an implicit compatibility copy.' );
}
echo "Retained staged controls and attachment producer controls passed.\n";

// Declare the bounded provider only after all retained no-provider controls run.
if ( ! class_exists( 'Free_Library_Google_Drive_API' ) ) {
	// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound -- Standalone finite provider/database fixtures share one process.
	/** Bounded synthetic Drive provider for the common cover persistence route. */
	final class Free_Library_Google_Drive_API {
		/**
		 * Return the synthetic provider without initializing an external service.
		 *
		 * @return self Bounded fake provider.
		 */
		public static function instance() {
			return new self();
		}

		/**
		 * Admit only the synthetic cover route.
		 *
		 * @return true Synthetic authorization.
		 */
		public function is_authorized() {
			return true;
		}

		/**
		 * Record one cover download without remote I/O.
		 *
		 * @param string $file_id Synthetic provider identity.
		 * @param string $path Synthetic destination.
		 * @return true Synthetic download success.
		 */
		public function download_file_to_path( $file_id, $path ) {
			$GLOBALS['visibility_drive_downloads'][] = array( $file_id, $path );
			return true;
		}
	}
	// phpcs:enable Generic.Files.OneObjectStructurePerFile.MultipleFound
}

/**
 * Return a nonexistent synthetic path; the bounded downloader performs no I/O.
 *
 * @param string $prefix Temporary cover prefix.
 * @return string Fixture-private destination.
 */
function wp_tempnam( $prefix ) {
	return FREE_LIBRARY_PLUGIN_DIR . $prefix . 'synthetic-download';
}

foreach ( array( 'thumbnail_gdrive_id', 'item_image_gdrive_id', 'og_thumbnail_id', 'item_og_image_id' ) as $legacy_cover_field ) {
	visibility_reset_primary_write_case( visibility_containment_item( 'standalone' ) );
	$GLOBALS['visibility_drive_downloads'] = array();
	$result                                = $writer->update_item(
		501,
		array(
			'title'             => 'Refused raw cover',
			$legacy_cover_field => 'private-provider-id',
		)
	);
	visibility_containment_assert( visibility_containment_error_is( $result, 'rest_legacy_cover_input' ) && array() === $GLOBALS['visibility_drive_downloads'] && array() === $db->updates && array() === $GLOBALS['visibility_local_calls'], 'Retired raw cover producers refuse before storage, primary DML and provider downloads.' );
	$result = $primary_save_logic->invoke(
		$writer,
		array(
			'item_id'           => 501,
			$legacy_cover_field => 42,
		),
		null,
		null
	);
	visibility_containment_assert( visibility_containment_error_is( $result, 'rest_legacy_cover_input' ) && array() === $db->updates, 'Private common save entry also refuses retired cover producers.' );
}

// Exercise author-family failures through the existing primary-save boundary.
$GLOBALS['editorial_writer_authorized'] = true;
$author_family_input            = array(
	'authors' => array(
		array(
			'name' => 'Author Family Recovery Fixture',
			'role' => 'author',
		),
	),
);
$author_family_version          = (object) array(
	'id'               => 77,
	'item_id'          => 501,
	'author_id'        => 7,
	'source_type'      => 'google_drive',
	'source_value'     => 'provider-original-reference',
	'is_encrypted'     => 1,
	'readiness_status' => 'ready',
);
$db->versions                   = array( $author_family_version );
$author_versions_before         = wp_json_encode( $db->versions );
$author_photo_error_data        = array(
	'status' => 422,
	'field'  => 'photo',
);
$author_photo_error_data_extra           = visibility_expected_recovery_data( $author_photo_error_data, 501, 'authors' );
$author_relationship_error_data          = visibility_expected_recovery_data( array( 'status' => 500 ), 501, 'authors' );
$failure_activity_query                  = 'SELECT id, status, visibility, access_level, is_unlisted, lms_mode, extra_data FROM wp_free_library_items WHERE id = 501';
$borrowed_author_relationship_error_data = visibility_expected_recovery_data(
	array(
		'status'             => 500,
		'activity_cleanup'   => 'unverified',
		'cache_invalidation' => 'unverified',
	),
	501,
	'authors'
);

visibility_reset_primary_write_case( null );
$GLOBALS['visibility_author_fault'] = 'photo_error';
$result                             = visibility_run_primary_save_logic(
	$writer,
	$primary_save_logic,
	array_merge( $author_family_input, array( 'title' => 'Ordinary create with photo failure' ) )
);
visibility_containment_assert(
	visibility_containment_error_is( $result, 'author_photo_failed' )
	&& 'The selected author photo could not be saved.' === $result->get_error_message()
	&& $author_photo_error_data_extra === $result->get_error_data(),
	'An ordinary create preserves the original photo error, adds root recovery state, and retains its existing author item_id.'
);
visibility_containment_assert(
	501 === $result->get_error_data()['item_id']
	&& 'partial_or_unverified' === $result->get_error_data()['save_state']
	&& 'authors' === $result->get_error_data()['failed_step']
	&& ! array_key_exists( 'save_committed', $result->get_error_data() ),
	'An ordinary create identifies the existing item outcome without claiming a commit.'
);
visibility_containment_assert(
	1 === $db->insert_calls
	&& 1 === $db->prepared_author_insert_calls
	&& 1 === $GLOBALS['visibility_author_service_calls']
	&& 'Author Family Recovery Fixture' === $db->prepared_author_rows[9001]['name']
	&& 'Ordinary create with photo failure' === $db->item->title
	&& 1 === (int) $db->item->content_revision,
	'The ordinary create keeps its primary row and by-name profile after the selected photo tail fails.'
);
visibility_containment_assert(
	array() === $db->ownership_controls
	&& array() === $GLOBALS['visibility_media_deletions']
	&& 0 === count(
		array_filter(
			$db->delete_calls,
			static function ( $call ) {
				return 'wp_free_library_authors' === $call['table']; }
		)
	)
	&& wp_json_encode( $db->versions ) === $author_versions_before
	&& null === $db->item->youtube_id,
	'The ordinary create does not add transaction, author-delete, media-delete, or provider-original effects.'
);

visibility_containment_assert(
	1 === count( array_keys( $GLOBALS['visibility_followup_events'], 'cache', true ) )
	&& array( 'cache' ) === $GLOBALS['visibility_followup_events']
	&& array( $failure_activity_query ) === $db->failed_activity_queries
	&& ! array_key_exists( 'activity_cleanup', $result->get_error_data() ),
	'An ordinary public create failure skips unnecessary activity removal and invalidates its persisted metadata once.'
);

$child_author_item = visibility_containment_item( 'standalone', 'public' );
visibility_reset_primary_write_case( $child_author_item );
$GLOBALS['visibility_author_fault'] = 'photo_error_child';
$result                             = visibility_run_primary_save_logic(
	$writer,
	$primary_save_logic,
	array_merge(
		$author_family_input,
		array(
			'item_id' => 501,
			'title'   => 'Author error with child identity',
		)
	)
);
$child_author_error_data            = visibility_expected_recovery_data(
	array(
		'status'       => 422,
		'field'        => 'photo',
		'item_id'      => 777,
		'family_value' => 'preserved-child-identity',
	),
	501,
	'authors'
);
visibility_containment_assert(
	visibility_containment_error_is( $result, 'author_photo_failed' )
	&& 422 === (int) $result->get_error_data()['status']
	&& $child_author_error_data === $result->get_error_data()
	&& 777 === $result->get_error_data()['item_id']
	&& 501 === $result->get_error_data()['recovery_item_id'],
	'An author-family child item_id and custom field remain intact beside the independent known-root recovery ID.'
);
visibility_containment_assert(
	1 === $GLOBALS['visibility_author_service_calls']
	&& 1 === $db->prepared_author_insert_calls
	&& 'Author error with child identity' === $db->item->title
	&& 5 === (int) $db->item->content_revision
	&& array( 'cache' ) === $GLOBALS['visibility_followup_events']
	&& array() === $db->ownership_controls,
	'The child-identity author failure retains its one prepared profile and acknowledged root without replay or ownership changes.'
);

$ordinary_throw_item = visibility_containment_item( 'standalone', 'public' );
visibility_reset_primary_write_case( $ordinary_throw_item );
$GLOBALS['visibility_author_fault'] = 'throw';
$result                             = visibility_run_primary_save_logic(
	$writer,
	$primary_save_logic,
	array_merge(
		$author_family_input,
		array(
			'item_id' => 501,
			'title'   => 'Ordinary update with private tail throw',
		)
	)
);
visibility_containment_assert(
	visibility_containment_error_is( $result, 'rest_item_relationship_save_failed' )
	&& 'The item relationships could not be saved.' === $result->get_error_message()
	&& $author_relationship_error_data === $result->get_error_data(),
	'An ordinary update redacts a thrown profile-tail detail and adds only finite author recovery data.'
);
visibility_containment_assert(
	1 === $GLOBALS['visibility_author_service_calls']
	&& 1 === $db->prepared_author_insert_calls
	&& 1 === count( $db->prepared_author_rows )
	&& 'Ordinary update with private tail throw' === $db->item->title
	&& 5 === (int) $db->item->content_revision
	&& null === $db->item->youtube_id
	&& wp_json_encode( $db->versions ) === $author_versions_before,
	'The ordinary update retains its metadata and prepared profile while leaving provider originals unchanged.'
);
visibility_containment_assert(
	false === strpos( $result->get_error_message() . wp_json_encode( $result->get_error_data() ), 'private author profile tail detail' )
	&& array() === $db->ownership_controls
	&& array() === $GLOBALS['visibility_media_deletions']
	&& 0 === count(
		array_filter(
			$db->delete_calls,
			static function ( $call ) {
				return 'wp_free_library_authors' === $call['table']; }
		)
	),
	'The ordinary thrown-tail path does not expose, replay, delete, or add transaction controls.'
);

$ordinary_relationship_item = visibility_containment_item( 'standalone', 'public' );
visibility_reset_primary_write_case( $ordinary_relationship_item );
$db->author_relationship_insert_fault = true;
$result                               = visibility_run_primary_save_logic(
	$writer,
	$primary_save_logic,
	array_merge(
		$author_family_input,
		array(
			'item_id' => 501,
			'title'   => 'Ordinary update with relationship insert failure',
		)
	)
);
visibility_containment_assert(
	visibility_containment_error_is( $result, 'rest_item_relationship_save_failed' )
	&& $author_relationship_error_data === $result->get_error_data(),
	'An ordinary relationship INSERT failure retains its existing error and identifies the partial author outcome.'
);
visibility_containment_assert(
	1 === $GLOBALS['visibility_author_service_calls']
	&& 1 === $db->prepared_author_insert_calls
	&& isset( $db->prepared_author_rows[9001] )
	&& 'Ordinary update with relationship insert failure' === $db->item->title
	&& 5 === (int) $db->item->content_revision
	&& null === $db->item->youtube_id
	&& wp_json_encode( $db->versions ) === $author_versions_before,
	'The profile inserted before the relationship-family transaction survives its rollback, with the primary update intact.'
);
$failed_author_relation_inserts = array_filter(
	$db->relationship_mutations,
	static function ( $mutation ) {
		return 'insert' === $mutation[0] && 'wp_free_library_item_author_relationships' === $mutation[1];
	}
);
visibility_containment_assert(
	1 === count( $failed_author_relation_inserts )
	&& array( 'START TRANSACTION', 'ROLLBACK AND NO CHAIN NO RELEASE' ) === $db->ownership_controls
	&& 0 === count(
		array_filter(
			$db->delete_calls,
			static function ( $call ) {
				return 'wp_free_library_authors' === $call['table']; }
		)
	)
	&& array() === $GLOBALS['visibility_media_deletions'],
	'The ordinary relationship failure attempts one author relation, rolls back only its family, and performs no profile cleanup.'
);

$borrowed_item = visibility_containment_item( 'standalone', 'public' );
visibility_reset_primary_write_case( $borrowed_item );
$db->versions = array( clone $author_family_version );
$db->query( 'START TRANSACTION' );
$db->author_relationship_insert_fault = true;
$result                               = visibility_run_primary_save_logic(
	$writer,
	$primary_save_logic,
	array_merge(
		$author_family_input,
		array(
			'item_id' => 501,
			'title'   => 'Borrowed update with relationship failure',
		)
	)
);
visibility_containment_assert(
	visibility_containment_error_is( $result, 'rest_item_relationship_save_failed' )
	&& $borrowed_author_relationship_error_data === $result->get_error_data(),
	'A borrowed update reports its author relationship failure without taking transaction ownership.'
);
visibility_containment_assert(
	1 === $GLOBALS['visibility_author_service_calls']
	&& isset( $db->prepared_author_rows[9001] )
	&& 'Borrowed update with relationship failure' === $db->item->title
	&& 5 === (int) $db->item->content_revision
	&& $db->transaction_item instanceof stdClass
	&& array( 'START TRANSACTION' ) === $db->ownership_controls
	&& 0 === $GLOBALS['visibility_cache_bumps']
	&& array() === $GLOBALS['visibility_followup_events']
	&& array() === $db->failed_activity_queries
	&& wp_json_encode( $db->versions ) === $author_versions_before,
	'The relationship savepoint rollback preserves the caller transaction, prepared profile, primary update, and provider original without finalizer effects.'
);
$db->query( 'ROLLBACK' );
visibility_containment_assert(
	null === $db->transaction_item
	&& 'Visibility test item' === $db->item->title
	&& 4 === (int) $db->item->content_revision
	&& array() === $db->prepared_author_rows
	&& array( 'START TRANSACTION', 'ROLLBACK' ) === $db->ownership_controls
	&& wp_json_encode( $db->versions ) === $author_versions_before
	&& 0 === $GLOBALS['visibility_cache_bumps']
	&& array() === $GLOBALS['visibility_followup_events']
	&& null === $db->item->youtube_id,
	'The fixture owner can later roll back the borrowed transaction and its prepared profile without a writer commit.'
);

visibility_reset_primary_write_case( null );
$GLOBALS['visibility_author_fault']    = 'photo_error';
$GLOBALS['visibility_activity_present'] = true;
$GLOBALS['visibility_recovery_exists'] = false;
$GLOBALS['visibility_upload_result']   = 'protected-local://items/item_501/cover-unique.jpg';
$result                                = visibility_run_primary_save_logic(
	$writer,
	$primary_save_logic,
	array_merge(
		$author_family_input,
		array(
			'title'          => 'Staged create with photo failure',
			'thumbnail_path' => 'temp/retry-cover.jpg',
		)
	)
);
visibility_containment_assert(
	visibility_containment_error_is( $result, 'author_photo_failed' )
	&& 'The selected author photo could not be saved.' === $result->get_error_message()
	&& $author_photo_error_data === $result->get_error_data(),
	'A safely rolled-back staged create preserves the exact original photo error data without author annotation.'
);
visibility_containment_assert(
	null === $db->item
	&& null === $db->transaction_item
	&& array() === $db->prepared_author_rows
	&& 1 === $db->prepared_author_insert_calls
	&& 1 === $GLOBALS['visibility_author_service_calls']
	&& array( 'START TRANSACTION', 'ROLLBACK AND NO CHAIN NO RELEASE' ) === $db->ownership_controls
	&& wp_json_encode( $db->versions ) === $author_versions_before,
	'The staged create proves both item and prepared profile absence after its owned rollback.'
);
visibility_containment_assert(
	0 === count(
		array_filter(
			$db->delete_calls,
			static function ( $call ) {
				return 'wp_free_library_authors' === $call['table']; }
		)
	)
	&& array() === $GLOBALS['visibility_media_deletions']
	&& ! array_key_exists( 'save_committed', $result->get_error_data() ),
	'The staged create relies on transaction rollback without profile deletion, media deletion, or a commit claim.'
);
visibility_containment_assert(
	true === $GLOBALS['visibility_activity_present']
	&& array( 'cache' ) === $GLOBALS['visibility_followup_events']
	&& 1 === count( array_keys( $GLOBALS['visibility_followup_events'], 'cache', true ) )
	&& array( 'SELECT id, status, visibility, access_level, is_unlisted, lms_mode, extra_data FROM wp_free_library_items WHERE id = 501' ) === $db->failed_activity_queries,
	'A proved rolled-back create is expected absence, retains the original activity and photo error, and invalidates once.'
);

$safe_staged_item                   = visibility_containment_item( 'standalone', 'public' );
$safe_staged_item->post_to_activity = 1;
visibility_reset_primary_write_case( $safe_staged_item );
$GLOBALS['visibility_author_fault']    = 'throw';
$GLOBALS['visibility_activity_present'] = true;
$GLOBALS['visibility_recovery_exists'] = false;
$GLOBALS['visibility_upload_result']   = 'protected-local://items/item_501/cover-unique.jpg';
$result                                = visibility_run_primary_save_logic(
	$writer,
	$primary_save_logic,
	array_merge(
		$author_family_input,
		array(
			'item_id'        => 501,
			'title'          => 'Staged safe update with profile tail throw',
			'thumbnail_path' => 'temp/retry-cover.jpg',
		)
	)
);
visibility_containment_assert(
	visibility_containment_error_is( $result, 'rest_item_relationship_save_failed' )
	&& 'The item relationships could not be saved.' === $result->get_error_message()
	&& array( 'status' => 500 ) === $result->get_error_data(),
	'A safely rolled-back staged update keeps the established relationship error data without author annotation.'
);
visibility_containment_assert(
	'Visibility test item' === $db->item->title
	&& 4 === (int) $db->item->content_revision
	&& null === $db->item->youtube_id
	&& array() === $db->prepared_author_rows
	&& 1 === $db->prepared_author_insert_calls
	&& 1 === $GLOBALS['visibility_author_service_calls']
	&& array( 'START TRANSACTION', 'ROLLBACK AND NO CHAIN NO RELEASE' ) === $db->ownership_controls
	&& wp_json_encode( $db->versions ) === $author_versions_before,
	'The staged safe update restores metadata and its prepared profile while preserving provider originals and owned rollback controls.'
);
visibility_containment_assert(
	true === $GLOBALS['visibility_activity_present']
	&& array( 'cache' ) === $GLOBALS['visibility_followup_events']
	&& 1 === count( array_keys( $GLOBALS['visibility_followup_events'], 'cache', true ) )
	&& array( 'SELECT id, status, visibility, access_level, is_unlisted, lms_mode, extra_data FROM wp_free_library_items WHERE id = 501' ) === $db->failed_activity_queries,
	'A safely rolled-back public item remains eligible, keeps its existing activity, and invalidates once after fresh-state proof.'
);
visibility_containment_assert(
	false === strpos( $result->get_error_message() . wp_json_encode( $result->get_error_data() ), 'private author profile tail detail' )
	&& 0 === count(
		array_filter(
			$db->delete_calls,
			static function ( $call ) {
				return 'wp_free_library_authors' === $call['table']; }
		)
	)
	&& array() === $GLOBALS['visibility_media_deletions'],
	'The staged thrown-tail path hides private diagnostics and performs no profile or media deletion.'
);

$protected_private_item                      = visibility_containment_item( 'standalone', 'private' );
$protected_private_item->thumbnail_path      = 'protected-local://items/item_501/current-cover.jpg';
$protected_private_item->og_image_path       = 'protected-local://items/item_501/current-og.jpg';
$protected_private_item->thumbnail_id        = 91;
$protected_private_item->thumbnail_gdrive_id = null;
$protected_private_item->og_thumbnail_id     = null;
visibility_reset_primary_write_case( $protected_private_item );
$GLOBALS['visibility_recovery_exists'] = true;
$GLOBALS['visibility_upload_result']   = 'protected-local://items/item_501/cover-unique.jpg';
$db->cover_faults['update']            = 'false';
$protected_preimage                    = wp_json_encode( $db->item );
$result                                = $writer->update_item(
	501,
	array(
		'title'          => 'Protected private cover with retired markers',
		'visibility'     => 'private',
		'thumbnail_path' => 'temp/retry-cover.jpg',
	)
);
visibility_containment_assert(
	visibility_containment_error_is( $result, 'library_cover_migration_update_failed' )
	&& array( 'status' => 500 ) === $result->get_error_data()
	&& hash_equals( $protected_preimage, wp_json_encode( $db->item ) )
	&& null === $db->transaction_item
	&& array( 'START TRANSACTION', 'ROLLBACK AND NO CHAIN NO RELEASE' ) === $db->ownership_controls,
	'A failed staged replacement preserves the protected canonical preimage and does not treat stored markers as unsafe.'
);
visibility_containment_assert(
	'protected-local://items/item_501/current-cover.jpg' === $db->item->thumbnail_path
	&& 'protected-local://items/item_501/current-og.jpg' === $db->item->og_image_path
	&& 91 === $db->item->thumbnail_id
	&& null === $db->item->thumbnail_gdrive_id
	&& null === $db->item->og_thumbnail_id,
	'Protected path authority and positive/NULL stored markers remain unchanged after staged failure.'
);

$unsafe_private_item                      = visibility_containment_item( 'standalone', 'private' );
$unsafe_private_item->thumbnail_id        = 91;
$unsafe_private_item->thumbnail_gdrive_id = 'legacy-private-provider-marker';
$unsafe_private_item->thumbnail_path      = 'free-library/items/item_501/unsafe-cover.jpg';
$unsafe_private_item->og_thumbnail_id     = 92;
$unsafe_private_item->og_image_path       = 'free-library/items/item_501/unsafe-og.jpg';
visibility_reset_primary_write_case( $unsafe_private_item );
$GLOBALS['visibility_author_fault']    = 'photo_error';
$GLOBALS['visibility_recovery_exists'] = false;
$GLOBALS['visibility_upload_result']   = 'protected-local://items/item_501/cover-unique.jpg';
$result                                = visibility_run_primary_save_logic(
	$writer,
	$primary_save_logic,
	array_merge(
		$author_family_input,
		array(
			'item_id'        => 501,
			'title'          => 'Staged private update with photo failure',
			'visibility'     => 'private',
			'thumbnail_path' => 'temp/retry-cover.jpg',
		)
	)
);
visibility_containment_assert(
	visibility_containment_error_is( $result, 'author_photo_failed' )
	&& 'The selected author photo could not be saved.' === $result->get_error_message()
	&& $author_photo_error_data_extra === $result->get_error_data(),
	'A staged private update reports the photo failure as partial because the earlier unsafe cover clear is durable.'
);
visibility_containment_assert(
	'Visibility test item' === $db->item->title
	&& 4 === (int) $db->item->content_revision
	&& 91 === (int) $db->item->thumbnail_id
	&& 'legacy-private-provider-marker' === $db->item->thumbnail_gdrive_id
	&& '' === $db->item->thumbnail_path
	&& 92 === (int) $db->item->og_thumbnail_id
	&& '' === $db->item->og_image_path
	&& array() === $db->prepared_author_rows
	&& null === $db->item->youtube_id
	&& wp_json_encode( $db->versions ) === $author_versions_before,
	'The staged rollback restores item metadata while retaining only the canonical private cover clear and stored markers.'
);
visibility_containment_assert(
	1 === $db->prepared_author_insert_calls
	&& 1 === $GLOBALS['visibility_author_service_calls']
	&& array( 'START TRANSACTION', 'ROLLBACK AND NO CHAIN NO RELEASE' ) === $db->ownership_controls
	&& 0 === count(
		array_filter(
			$db->delete_calls,
			static function ( $call ) {
				return 'wp_free_library_authors' === $call['table']; }
		)
	)
	&& array() === $GLOBALS['visibility_media_deletions']
	&& ! array_key_exists( 'save_committed', $result->get_error_data() ),
	'The private unsafe-cover case has one profile attempt and no replay, profile cleanup, provider deletion, or commit claim.'
);

visibility_reset_primary_write_case( null );
$GLOBALS['visibility_author_fault']    = 'photo_error';
$GLOBALS['visibility_recovery_exists'] = false;
$GLOBALS['visibility_upload_result']   = 'protected-local://items/item_501/cover-unique.jpg';
$db->throw_rollback                    = true;
$result                                = visibility_run_primary_save_logic(
	$writer,
	$primary_save_logic,
	array_merge(
		$author_family_input,
		array(
			'title'          => 'Staged create with uncertain rollback',
			'thumbnail_path' => 'temp/retry-cover.jpg',
		)
	)
);
$uncertain_author_error_data           = visibility_expected_recovery_data(
	array_merge(
		$author_photo_error_data,
		array(
			'transaction_outcome' => 'unverified',
			'activity_cleanup'    => 'unverified',
			'cache_invalidation'  => 'unverified',
		)
	),
	501,
	'authors'
);
visibility_containment_assert(
	visibility_containment_error_is( $result, 'author_photo_failed' )
	&& 'The selected author photo could not be saved.' === $result->get_error_message()
	&& $uncertain_author_error_data === $result->get_error_data()
	&& ! array_key_exists( 'save_committed', $result->get_error_data() ),
	'A staged create with a throwing rollback preserves the photo error and emits only finite unverified recovery data.'
);
visibility_containment_assert(
	false === $db->transaction_item
	&& 'Staged create with uncertain rollback' === $db->item->title
	&& 1 === (int) $db->item->content_revision
	&& isset( $db->prepared_author_rows[9001] )
	&& 1 === $db->prepared_author_insert_calls
	&& 1 === $GLOBALS['visibility_author_service_calls']
	&& array( 'START TRANSACTION', 'ROLLBACK AND NO CHAIN NO RELEASE' ) === $db->ownership_controls
	&& 0 === $GLOBALS['visibility_cache_bumps']
	&& array() === $GLOBALS['visibility_followup_events']
	&& array() === $db->failed_activity_queries
	&& wp_json_encode( $db->versions ) === $author_versions_before,
	'The failed rollback leaves the item/profile visible in the still-owned transaction without any commit control.'
);
visibility_containment_assert(
	false === strpos( wp_json_encode( $result->get_error_data() ), 'private author profile tail detail' )
	&& 0 === count(
		array_filter(
			$db->delete_calls,
			static function ( $call ) {
				return 'wp_free_library_authors' === $call['table']; }
		)
	)
	&& array() === $GLOBALS['visibility_media_deletions'],
	'The unverified staged result contains no private exception detail or compensating profile/media deletion.'
);

$ordinary_unacknowledged_item = visibility_containment_item( 'standalone', 'public' );
visibility_reset_primary_write_case( $ordinary_unacknowledged_item );
$db->item_update_mode = 'false';
$result               = visibility_run_primary_save_logic(
	$writer,
	$primary_save_logic,
	array_merge(
		$author_family_input,
		array(
			'item_id' => 501,
			'title'   => 'Ordinary unacknowledged primary failure',
		)
	)
);
visibility_containment_assert(
	visibility_item_save_failed( $result )
	&& visibility_expected_recovery_data( array( 'status' => 500 ), 501, 'save' ) === $result->get_error_data()
	&& 0 === $GLOBALS['visibility_author_service_calls']
	&& 0 === $db->prepared_author_insert_calls
	&& array() === $db->prepared_author_rows
	&& 'Visibility test item' === $db->item->title
	&& 4 === (int) $db->item->content_revision
	&& array() === $db->ownership_controls
	&& array( 'cache' ) === $GLOBALS['visibility_followup_events']
	&& array( $failure_activity_query ) === $db->failed_activity_queries
	&& wp_json_encode( $db->versions ) === $author_versions_before
	&& null === $db->item->youtube_id,
	'An ordinary unacknowledged primary failure never prepares an author and preserves the unchanged current row while reporting the known root.'
);

$staged_unacknowledged_item = visibility_containment_item( 'standalone', 'public' );
visibility_reset_primary_write_case( $staged_unacknowledged_item );
$db->item_update_mode                  = 'false';
$GLOBALS['visibility_recovery_exists'] = false;
$GLOBALS['visibility_upload_result']   = 'protected-local://items/item_501/cover-unique.jpg';
$result                                = visibility_run_primary_save_logic(
	$writer,
	$primary_save_logic,
	array_merge(
		$author_family_input,
		array(
			'item_id'        => 501,
			'title'          => 'Staged unacknowledged primary failure',
			'thumbnail_path' => 'temp/retry-cover.jpg',
		)
	)
);
visibility_containment_assert(
	visibility_item_save_failed( $result )
	&& array( 'status' => 500 ) === $result->get_error_data()
	&& 0 === $GLOBALS['visibility_author_service_calls']
	&& 0 === $db->prepared_author_insert_calls
	&& array() === $db->prepared_author_rows
	&& 'Visibility test item' === $db->item->title
	&& 4 === (int) $db->item->content_revision
	&& null === $db->item->youtube_id
	&& array( 'START TRANSACTION', 'ROLLBACK AND NO CHAIN NO RELEASE' ) === $db->ownership_controls
	&& array( 'cache' ) === $GLOBALS['visibility_followup_events']
	&& array( $failure_activity_query ) === $db->failed_activity_queries
	&& wp_json_encode( $db->versions ) === $author_versions_before,
	'A staged unacknowledged primary failure rolls back before author preparation and retains the original retryable save error.'
);

visibility_reset_primary_write_case( null );
$GLOBALS['visibility_author_fault'] = 'healthy';
$result                             = visibility_run_primary_save_logic(
	$writer,
	$primary_save_logic,
	array_merge( $author_family_input, array( 'title' => 'Healthy create with by-name author' ) )
);
$healthy_author_relation_inserts    = array_filter(
	$db->relationship_mutations,
	static function ( $mutation ) {
		return 'insert' === $mutation[0] && 'wp_free_library_item_author_relationships' === $mutation[1];
	}
);
visibility_containment_assert(
	501 === $result
	&& 'Healthy create with by-name author' === $db->item->title
	&& 1 === (int) $db->item->content_revision
	&& isset( $db->prepared_author_rows[9001] )
	&& 1 === $db->prepared_author_insert_calls
	&& 1 === $GLOBALS['visibility_author_service_calls']
	&& 1 === count( $healthy_author_relation_inserts )
	&& array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) === $db->ownership_controls
	&& wp_json_encode( $db->versions ) === $author_versions_before
	&& array() === $GLOBALS['visibility_media_deletions'],
	'A healthy create completes normally with one by-name profile insert, one relationship insert, and unchanged provider originals.'
);

// Required failure finalizers inspect the acknowledged row only after an early tail error.
$private_activity_item                   = visibility_containment_item( 'standalone', 'public' );
$private_activity_item->post_to_activity = 1;
visibility_reset_primary_write_case( $private_activity_item );
$db->versions                           = array( clone $author_family_version );
$GLOBALS['visibility_author_fault']     = 'photo_error';
$GLOBALS['visibility_activity_present'] = true;
$result                                 = visibility_run_primary_save_logic(
	$writer,
	$primary_save_logic,
	array_merge(
		$author_family_input,
		array(
			'item_id'    => 501,
			'title'      => 'Public to private author failure',
			'visibility' => 'private',
		)
	)
);
visibility_containment_assert(
	visibility_containment_error_is( $result, 'author_photo_failed' )
	&& 'The selected author photo could not be saved.' === $result->get_error_message()
	&& $author_photo_error_data_extra === $result->get_error_data(),
	'An ordinary public-to-private author failure preserves its original code, message, status, and author recovery data.'
);
visibility_containment_assert(
	'Public to private author failure' === $db->item->title
	&& 5 === (int) $db->item->content_revision
	&& 'private' === $db->item->visibility
	&& false === $GLOBALS['visibility_activity_present']
	&& array( 'remove', 'cache' ) === $GLOBALS['visibility_followup_events']
	&& 1 === count( array_keys( $GLOBALS['visibility_followup_events'], 'cache', true ) )
	&& array( $failure_activity_query ) === $db->failed_activity_queries,
	'The privacy finalizer reads the persisted row, removes only its stale activity, and invalidates cache once.'
);
visibility_containment_assert(
	1 === $GLOBALS['visibility_author_service_calls']
	&& 1 === $db->prepared_author_insert_calls
	&& isset( $db->prepared_author_rows[9001] )
	&& wp_json_encode( $db->versions ) === $author_versions_before
	&& null === $db->item->youtube_id
	&& array() === $GLOBALS['visibility_media_deletions']
	&& array() === $GLOBALS['visibility_local_calls']
	&& ! in_array( 'publish', $GLOBALS['visibility_followup_events'], true )
	&& ! in_array( 'collage', $GLOBALS['visibility_followup_events'], true ),
	'The early author failure performs no replay, destructive cleanup, provider-original change, publication, or collage dispatch.'
);

$cleanup_failure_expected_data          = visibility_expected_recovery_data(
	array_merge(
		$author_photo_error_data,
		array(
			'activity_cleanup'   => 'unverified',
			'cache_invalidation' => 'unverified',
		)
	),
	501,
	'authors'
);
$cleanup_failure_item                   = visibility_containment_item( 'standalone', 'public' );
$cleanup_failure_item->post_to_activity = 1;
visibility_reset_primary_write_case( $cleanup_failure_item );
$db->versions                                = array( clone $author_family_version );
$GLOBALS['visibility_author_fault']          = 'photo_error';
$GLOBALS['visibility_activity_present']      = true;
$GLOBALS['visibility_activity_remove_throw'] = true;
$GLOBALS['visibility_cache_throw']           = true;
$result                                      = visibility_run_primary_save_logic(
	$writer,
	$primary_save_logic,
	array_merge(
		$author_family_input,
		array(
			'item_id'    => 501,
			'title'      => 'Private author failure with cleanup faults',
			'visibility' => 'private',
		)
	)
);
visibility_containment_assert(
	visibility_containment_error_is( $result, 'author_photo_failed' )
	&& 'The selected author photo could not be saved.' === $result->get_error_message()
	&& $cleanup_failure_expected_data === $result->get_error_data(),
	'Activity and cache faults append finite uncertainty while preserving the original author failure and recovery data.'
);
visibility_containment_assert(
	array( 'remove', 'cache' ) === $GLOBALS['visibility_followup_events']
	&& 1 === count( array_keys( $GLOBALS['visibility_followup_events'], 'cache', true ) )
	&& true === $GLOBALS['visibility_activity_present']
	&& array( $failure_activity_query ) === $db->failed_activity_queries
	&& false === strpos( wp_json_encode( $result->get_error_data() ), 'Fixed activity removal failure.' ),
	'Failed cleanup and cache invalidation each run once and expose no provider exception detail.'
);

foreach ( array( 'false', 'throw', 'last_error', 'malformed', 'incomplete', 'missing' ) as $failed_activity_read_mode ) {
	$failed_read_item                   = visibility_containment_item( 'standalone', 'public' );
	$failed_read_item->post_to_activity = 1;
	visibility_reset_primary_write_case( $failed_read_item );
	$db->versions                           = array( clone $author_family_version );
	$db->failed_activity_read_mode          = $failed_activity_read_mode;
	$GLOBALS['visibility_author_fault']     = 'photo_error';
	$GLOBALS['visibility_activity_present'] = true;
	$result                                 = visibility_run_primary_save_logic(
		$writer,
		$primary_save_logic,
		array_merge(
			$author_family_input,
			array(
				'item_id'    => 501,
				'title'      => 'Failed fresh metadata ' . $failed_activity_read_mode,
				'visibility' => 'private',
			)
		)
	);
	$failed_read_expected_data              = visibility_expected_recovery_data(
		array_merge(
			$author_photo_error_data,
			array( 'activity_cleanup' => 'unverified' )
		),
		501,
		'authors'
	);
	visibility_containment_assert(
		visibility_containment_error_is( $result, 'author_photo_failed' )
		&& 'The selected author photo could not be saved.' === $result->get_error_message()
		&& $failed_read_expected_data === $result->get_error_data(),
		$failed_activity_read_mode . ' fresh-state failure preserves the original photo failure and adds activity uncertainty only.'
	);
	visibility_containment_assert(
		array( $failure_activity_query ) === $db->failed_activity_queries
		&& true === $GLOBALS['visibility_activity_present']
		&& array( 'cache' ) === $GLOBALS['visibility_followup_events']
		&& 1 === count( array_keys( $GLOBALS['visibility_followup_events'], 'cache', true ) )
		&& wp_json_encode( $db->versions ) === $author_versions_before,
		$failed_activity_read_mode . ' fresh-state failure prevents provider removal while invalidating cache once.'
	);
}

visibility_reset_primary_write_case( visibility_containment_item( 'standalone', 'public' ) );
$db->versions                           = array( clone $author_family_version );
$db->cover_probe_mode                   = 'unknown';
$GLOBALS['visibility_author_fault']     = 'photo_error';
$GLOBALS['visibility_activity_present'] = true;
$result                                 = visibility_run_primary_save_logic(
	$writer,
	$primary_save_logic,
	array_merge(
		$author_family_input,
		array(
			'item_id' => 501,
			'title'   => 'Unknown connection state author failure',
		)
	)
);
$unknown_state_expected_data            = visibility_expected_recovery_data(
	array_merge(
		$author_photo_error_data,
		array(
			'activity_cleanup'   => 'unverified',
			'cache_invalidation' => 'unverified',
		)
	),
	501,
	'authors'
);
visibility_containment_assert(
	visibility_containment_error_is( $result, 'author_photo_failed' )
	&& $unknown_state_expected_data === $result->get_error_data()
	&& true === $GLOBALS['visibility_activity_present']
	&& array() === $GLOBALS['visibility_followup_events']
	&& 0 === $GLOBALS['visibility_cache_bumps']
	&& array() === $db->failed_activity_queries
	&& array() === $db->ownership_controls,
	'Unknown connection state blocks metadata, provider, and cache effects while retaining both finite uncertainty markers.'
);

$post_primary_throw_item                   = visibility_containment_item( 'standalone', 'public' );
$post_primary_throw_item->post_to_activity = 1;
visibility_reset_primary_write_case( $post_primary_throw_item );
$db->versions                           = array( clone $author_family_version );
$GLOBALS['visibility_structure_throw']  = true;
$GLOBALS['visibility_activity_present'] = true;
$result                                 = visibility_run_primary_save_logic(
	$writer,
	$primary_save_logic,
	array(
		'item_id'    => 501,
		'title'      => 'Post-primary structure throw',
		'visibility' => 'private',
		'structure'  => array( array( 'title' => 'Synthetic child' ) ),
	)
);
visibility_containment_assert(
	visibility_item_save_failed( $result )
	&& visibility_expected_recovery_data( array( 'status' => 500 ), 501, 'save' ) === $result->get_error_data()
	&& false === strpos( $result->get_error_message() . wp_json_encode( $result->get_error_data() ), 'private structure fixture detail' ),
	'A known post-primary throw becomes the established finite save error without exposing the thrown detail.'
);
visibility_containment_assert(
	1 === $GLOBALS['visibility_structure_calls']
	&& 'Post-primary structure throw' === $db->item->title
	&& 5 === (int) $db->item->content_revision
	&& 'private' === $db->item->visibility
	&& false === $GLOBALS['visibility_activity_present']
	&& array( 'remove', 'cache' ) === $GLOBALS['visibility_followup_events']
	&& 1 === count( array_keys( $GLOBALS['visibility_followup_events'], 'cache', true ) )
	&& array( $failure_activity_query ) === $db->failed_activity_queries,
	'The post-primary throw finalizes the persisted private row once without reaching publication or collage.'
);

$pdf_activity_item                   = visibility_containment_item( 'standalone', 'private' );
$pdf_activity_item->post_to_activity = 1;
visibility_reset_primary_write_case( $pdf_activity_item );
$db->versions                           = array( clone $cover_version );
$GLOBALS['visibility_upload_result']    = new WP_Error( 'forced_cover_copy_failure', 'Forced cover copy failure.' );
$GLOBALS['visibility_activity_present'] = true;
$result                                 = $writer->update_item(
	501,
	array(
		'thumbnail_path'    => 'free-library/temp/new-cover.jpg',
		'extra_data'        => $cover_extra,
		'expected_revision' => 4,
	),
	array(
		'operation'          => 'item_pdf_cover',
		'source_fingerprint' => $cover_source_fingerprint,
		'version_id'         => 20,
	)
);
visibility_containment_assert(
	visibility_containment_error_is( $result, 'library_cover_migration_storage_failed' )
	&& array( 'status' => 500 ) === $result->get_error_data()
	&& true === $GLOBALS['visibility_activity_present']
	&& array( 'cache' ) === $GLOBALS['visibility_followup_events']
	&& 1 === count( array_keys( $GLOBALS['visibility_followup_events'], 'cache', true ) )
	&& array() === $db->failed_activity_queries,
	'The exact internal PDF-cover failure skips activity inspection/removal and preserves the ordinary cache finalizer.'
);

$postcommit_active_item = visibility_containment_item( 'standalone', 'private' );
visibility_reset_primary_write_case( $postcommit_active_item );
$db->versions                                   = array( clone $author_family_version );
$GLOBALS['visibility_upload_result']            = 'protected-local://items/item_501/cover-postcommit.jpg';
$GLOBALS['visibility_media_result']             = new WP_Error( 'media_version_not_found', 'Missing version.', array( 'status' => 404 ) );
$GLOBALS['visibility_media_save_before_result'] = static function ( $item_id, $versions ) use ( $db ) {
	unset( $item_id, $versions );
	$db->query( 'START TRANSACTION' );
};
$GLOBALS['visibility_activity_present']         = true;
$result = visibility_run_primary_save_logic(
	$writer,
	$primary_save_logic,
	array(
		'item_id'        => 501,
		'title'          => 'Committed cover before later media error',
		'visibility'     => 'private',
		'thumbnail_path' => 'temp/postcommit.jpg',
		'versions'       => array( array( 'id' => 7 ) ),
	)
);
visibility_containment_assert(
	visibility_containment_error_is( $result, 'media_version_not_found' )
	&& visibility_expected_recovery_data(
		array(
			'status'             => 404,
			'activity_cleanup'   => 'unverified',
			'cache_invalidation' => 'unverified',
		),
		501,
		'save'
	) === $result->get_error_data(),
	'A postcommit later error retains its family result and reports blocked required finalizers.'
);
visibility_containment_assert(
	$db->transaction_item instanceof stdClass
	&& 'Committed cover before later media error' === $db->item->title
	&& 5 === (int) $db->item->content_revision
	&& array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE', 'START TRANSACTION' ) === $db->ownership_controls
	&& true === $GLOBALS['visibility_activity_present']
	&& array() === $GLOBALS['visibility_followup_events']
	&& 0 === $GLOBALS['visibility_cache_bumps']
	&& array() === $db->failed_activity_queries,
	'A later active transaction after a proved staged commit remains caller-owned with no rollback, metadata read, provider, or cache write.'
);
$db->query( 'ROLLBACK' );
visibility_containment_assert(
	null === $db->transaction_item
	&& 'Committed cover before later media error' === $db->item->title
	&& array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE', 'START TRANSACTION', 'ROLLBACK' ) === $db->ownership_controls,
	'The fixture owner can explicitly roll back its later transaction without undoing the committed item write.'
);

// Proved owned rollback retains the original failure without partial recovery metadata.
$staged_lost_update_item                   = visibility_containment_item( 'standalone', 'public' );
$staged_lost_update_item->post_to_activity = 1;
visibility_reset_primary_write_case( $staged_lost_update_item );
$db->versions                           = array( clone $author_family_version );
$db->item_update_mode                   = 'false_applied';
$db->prepared_author_rows               = array(
	9000 => array(
		'id'   => 9000,
		'name' => 'Preexisting fixture profile',
	),
);
$prepared_author_preimage               = wp_json_encode( $db->prepared_author_rows );
$primary_update_preimage                = wp_json_encode( $db->item );
$author_versions_preimage               = wp_json_encode( $db->versions );
$GLOBALS['visibility_upload_result']    = 'protected-local://items/item_501/staged-response-loss.jpg';
$GLOBALS['visibility_activity_present'] = true;
$result                                 = visibility_run_primary_save_logic(
	$writer,
	$primary_save_logic,
	array_merge(
		$author_family_input,
		array(
			'item_id'        => 501,
			'title'          => 'Staged applied update with lost response',
			'visibility'     => 'private',
			'thumbnail_path' => 'temp/retry-cover.jpg',
		)
	)
);
visibility_containment_assert(
	visibility_item_save_failed( $result )
	&& array( 'status' => 500 ) === $result->get_error_data()
	&& ! array_key_exists( 'recovery_item_id', $result->get_error_data() )
	&& ! array_key_exists( 'save_state', $result->get_error_data() )
	&& ! array_key_exists( 'failed_step', $result->get_error_data() ),
	'A staged applied update with a proved rollback returns the exact retryable original failure without recovery annotation.'
);
visibility_containment_assert(
	wp_json_encode( $db->item ) === $primary_update_preimage
	&& null === $db->transaction_item
	&& 1 === visibility_primary_update_count( $db->updates )
	&& wp_json_encode( $db->prepared_author_rows ) === $prepared_author_preimage
	&& wp_json_encode( $db->versions ) === $author_versions_preimage
	&& 0 === $GLOBALS['visibility_author_service_calls']
	&& 0 === $db->prepared_author_insert_calls
	&& array( 'cache' ) === $GLOBALS['visibility_followup_events']
	&& array( $failure_activity_query ) === $db->failed_activity_queries,
	'The proved rollback restores item/profile/version preimages, skips author preparation, and invalidates once from fresh state.'
);
visibility_containment_assert(
	array( 'START TRANSACTION', 'ROLLBACK AND NO CHAIN NO RELEASE' ) === $db->ownership_controls
	&& true === $GLOBALS['visibility_activity_present']
	&& array() === $GLOBALS['visibility_media_deletions'],
	'The safely rolled-back response-loss case uses only the owned transaction closure and performs no provider-original cleanup.'
);

// If rollback cannot be proved, the applied row is guarded and no finalizer runs.
$staged_unverified_item = visibility_containment_item( 'standalone', 'public' );
visibility_reset_primary_write_case( $staged_unverified_item );
$db->item_update_mode                   = 'throw_applied';
$db->throw_rollback                     = true;
$db->prepared_author_rows               = array(
	9000 => array(
		'id'   => 9000,
		'name' => 'Preexisting fixture profile',
	),
);
$prepared_author_preimage               = wp_json_encode( $db->prepared_author_rows );
$GLOBALS['visibility_upload_result']    = 'protected-local://items/item_501/staged-unverified-response-loss.jpg';
$GLOBALS['visibility_activity_present'] = true;
$result                                 = visibility_run_primary_save_logic(
	$writer,
	$primary_save_logic,
	array(
		'item_id'        => 501,
		'title'          => 'Staged applied update with unverified rollback',
		'visibility'     => 'private',
		'thumbnail_path' => 'temp/retry-cover.jpg',
	)
);
$staged_unverified_data                 = visibility_expected_recovery_data(
	array(
		'status'              => 500,
		'transaction_outcome' => 'unverified',
		'activity_cleanup'    => 'unverified',
		'cache_invalidation'  => 'unverified',
	),
	501,
	'save'
);
visibility_containment_assert(
	visibility_item_save_failed( $result )
	&& $staged_unverified_data === $result->get_error_data()
	&& false === strpos( wp_json_encode( $result->get_error_data() ), 'sensitive update diagnostic' ),
	'An applied staged update with unknown rollback reports finite save recovery and no private exception detail.'
);
visibility_containment_assert(
	$db->transaction_item instanceof stdClass
	&& 'Staged applied update with unverified rollback' === $db->item->title
	&& 5 === (int) $db->item->content_revision
	&& 'private' === $db->item->visibility
	&& 1 === visibility_primary_update_count( $db->updates )
	&& wp_json_encode( $db->prepared_author_rows ) === $prepared_author_preimage
	&& array( 'START TRANSACTION', 'ROLLBACK AND NO CHAIN NO RELEASE' ) === $db->ownership_controls
	&& array() === $db->failed_activity_queries
	&& array() === $GLOBALS['visibility_followup_events']
	&& 0 === $GLOBALS['visibility_cache_bumps']
	&& true === $GLOBALS['visibility_activity_present'],
	'An unproved rollback retains the current transaction without metadata, provider, or cache effects.'
);

// A borrowed primary failure keeps the caller transaction and reports uncertainty.
$borrowed_loss_item                   = visibility_containment_item( 'standalone', 'public' );
$borrowed_loss_item->post_to_activity = 1;
visibility_reset_primary_write_case( $borrowed_loss_item );
$db->versions           = array( clone $author_family_version );
$borrowed_loss_versions = wp_json_encode( $db->versions );
$db->query( 'START TRANSACTION' );
$borrowed_loss_snapshot                 = wp_json_encode( $db->transaction_item );
$db->item_update_mode                   = 'false_applied';
$GLOBALS['visibility_activity_present'] = true;
$result                                 = visibility_run_primary_save_logic(
	$writer,
	$primary_save_logic,
	array(
		'item_id'    => 501,
		'title'      => 'Borrowed applied update with lost response',
		'visibility' => 'private',
	)
);
$borrowed_loss_data                     = visibility_expected_recovery_data(
	array(
		'status'             => 500,
		'activity_cleanup'   => 'unverified',
		'cache_invalidation' => 'unverified',
	),
	501,
	'save'
);
visibility_containment_assert(
	visibility_item_save_failed( $result )
	&& $borrowed_loss_data === $result->get_error_data()
	&& 'Borrowed applied update with lost response' === $db->item->title
	&& 1 === visibility_primary_update_count( $db->updates )
	&& $db->transaction_item instanceof stdClass
	&& wp_json_encode( $db->transaction_item ) === $borrowed_loss_snapshot
	&& array( 'START TRANSACTION' ) === $db->ownership_controls
	&& array() === $db->failed_activity_queries
	&& array() === $GLOBALS['visibility_followup_events']
	&& 0 === $GLOBALS['visibility_cache_bumps']
	&& true === $GLOBALS['visibility_activity_present']
	&& wp_json_encode( $db->versions ) === $borrowed_loss_versions,
	'A borrowed applied update keeps the caller-owned transaction and blocks all failure finalizers.'
);
$db->query( 'ROLLBACK' );
visibility_containment_assert(
	null === $db->transaction_item
	&& 'Visibility test item' === $db->item->title
	&& 4 === (int) $db->item->content_revision
	&& array( 'START TRANSACTION', 'ROLLBACK' ) === $db->ownership_controls
	&& wp_json_encode( $db->versions ) === $borrowed_loss_versions,
	'The fixture owner can explicitly roll back the borrowed response-loss update without a writer control.'
);

// An unavailable connection state blocks every activity and cache side effect.
$unknown_loss_item = visibility_containment_item( 'standalone', 'public' );
visibility_reset_primary_write_case( $unknown_loss_item );
$db->item_update_mode                   = 'false_applied';
$db->cover_probe_mode                   = 'unknown';
$GLOBALS['visibility_activity_present'] = true;
$result                                 = visibility_run_primary_save_logic(
	$writer,
	$primary_save_logic,
	array(
		'item_id'    => 501,
		'title'      => 'Unknown-state applied update',
		'visibility' => 'private',
	)
);
visibility_containment_assert(
	visibility_item_save_failed( $result )
	&& visibility_expected_recovery_data(
		array(
			'status'             => 500,
			'activity_cleanup'   => 'unverified',
			'cache_invalidation' => 'unverified',
		),
		501,
		'save'
	) === $result->get_error_data()
	&& 'Unknown-state applied update' === $db->item->title
	&& 1 === visibility_primary_update_count( $db->updates )
	&& null === $db->transaction_item
	&& array() === $db->failed_activity_queries
	&& array() === $GLOBALS['visibility_followup_events']
	&& 0 === $GLOBALS['visibility_cache_bumps']
	&& true === $GLOBALS['visibility_activity_present']
	&& array() === $db->ownership_controls,
	'An unknown connection state retains finite recovery data while guarding provider, cache, and ownership effects.'
);

// Publication, visibility, listing and access transitions require explicit
// authority at the writer boundary for non-editors, using the resolved
// effective row values on create and update.
$GLOBALS['editorial_writer_authorized'] = false;
$GLOBALS['visibility_curator_authorized'] = false;
$GLOBALS['visibility_lms_allowed_actions'] = array();
Free_Library_LMS_Authoring_Adapter::$calls = array();

visibility_reset_primary_write_case( null );
$public_create = $writer->create_item( array( 'title' => 'Refused public create', 'status' => 'publish', 'visibility' => 'public' ) );
visibility_containment_assert( visibility_containment_error_is( $public_create, 'free_library_publication_forbidden' ) && 403 === ( $public_create->get_error_data()['status'] ?? 0 ), 'A non-editor public create is refused with the finite publication error' );
visibility_containment_assert( 0 === $db->insert_calls && array() === $db->updates && null === $db->item, 'A refused public create writes nothing' );

foreach (
	array(
		'listed public publish'       => array( 'status' => 'publish', 'visibility' => 'public', 'is_unlisted' => 0 ),
		'listed private publish'      => array( 'status' => 'publish', 'visibility' => 'private', 'is_unlisted' => 0 ),
		'unlisted public publish'     => array( 'status' => 'publish', 'visibility' => 'public', 'is_unlisted' => 1 ),
		'non-default access create'   => array( 'status' => 'pending', 'visibility' => 'public', 'is_unlisted' => 1, 'access_level' => 'public' ),
		'members-only access create'  => array( 'status' => 'draft', 'visibility' => 'private', 'is_unlisted' => 1, 'access_level' => 'members_only' ),
	) as $create_case => $create_fields ) {
	visibility_reset_primary_write_case( null );
	$result = $writer->create_item( array_merge( array( 'title' => 'Refused create case' ), $create_fields ) );
	visibility_containment_assert( visibility_containment_error_is( $result, 'free_library_publication_forbidden' ) && 403 === ( $result->get_error_data()['status'] ?? 0 ) && 0 === $db->insert_calls && array() === $db->updates, $create_case . ' is refused before persistence' );
}

visibility_reset_primary_write_case( null );
$private_unlisted_create = $writer->create_item( array( 'title' => 'Allowed private unlisted create', 'status' => 'publish', 'visibility' => 'private', 'is_unlisted' => 1, 'access_level' => 'default' ) );
visibility_containment_assert( 501 === $private_unlisted_create && 'publish' === $db->item->status && 'private' === $db->item->visibility && 1 === (int) $db->item->is_unlisted && 'default' === $db->item->access_level && 1 === $db->insert_calls, 'A publish/private/unlisted/default create is allowed for a non-editor' );

visibility_reset_primary_write_case( null );
$member_recommendation = $writer->create_item( array( 'title' => 'Member recommendation', 'status' => 'pending', 'visibility' => 'public', 'is_unlisted' => 0, 'access_level' => 'default', 'is_recommendation' => 1 ) );
visibility_containment_assert( 501 === $member_recommendation && 'pending' === $db->item->status && 'public' === $db->item->visibility && 1 === (int) $db->item->is_recommendation, 'A member recommendation with the hardener pending/public shape remains allowed' );

$stored_group_draft = visibility_containment_item( 'standalone', 'private' );
$stored_group_draft->status       = 'draft';
$stored_group_draft->visibility   = 'private';
$stored_group_draft->is_unlisted  = 1;
$stored_group_draft->access_level = 'default';
visibility_reset_primary_write_case( $stored_group_draft );
$member_group_draft_publish = $writer->update_item( 501, array( 'title' => 'Member publishes group draft', 'status' => 'publish' ) );
visibility_containment_assert(
	501 === $member_group_draft_publish
	&& 'publish' === $db->item->status
	&& 'private' === $db->item->visibility
	&& 1 === (int) $db->item->is_unlisted
	&& 'default' === $db->item->access_level
	&& 1 === visibility_primary_update_count( $db->updates ),
	'A member publishes their own stored private unlisted group draft'
);

$widening_cases = array(
	'status publish from public draft' => array(
		'stored'  => array( 'status' => 'draft', 'visibility' => 'public', 'is_unlisted' => 0, 'access_level' => 'default' ),
		'payload' => array( 'status' => 'publish' ),
	),
	'visibility public from private' => array(
		'stored'  => array( 'status' => 'publish', 'visibility' => 'private', 'is_unlisted' => 1, 'access_level' => 'default' ),
		'payload' => array( 'visibility' => 'public' ),
	),
	'listed from unlisted' => array(
		'stored'  => array( 'status' => 'publish', 'visibility' => 'private', 'is_unlisted' => 1, 'access_level' => 'default' ),
		'payload' => array( 'is_unlisted' => 0 ),
	),
	'access default from members_only' => array(
		'stored'  => array( 'status' => 'publish', 'visibility' => 'private', 'is_unlisted' => 1, 'access_level' => 'members_only' ),
		'payload' => array( 'access_level' => 'default' ),
	),
	'access public from default' => array(
		'stored'  => array( 'status' => 'publish', 'visibility' => 'private', 'is_unlisted' => 1, 'access_level' => 'default' ),
		'payload' => array( 'access_level' => 'public' ),
	),
);
foreach ( $widening_cases as $widening_label => $widening_case ) {
	$stored = visibility_containment_item( 'standalone', $widening_case['stored']['visibility'] );
	foreach ( $widening_case['stored'] as $field => $value ) {
		$stored->{$field} = $value;
	}
	visibility_reset_primary_write_case( $stored );
	$before = wp_json_encode( $db->item );
	$result = $writer->update_item( 501, array_merge( array( 'title' => 'Refused widening update' ), $widening_case['payload'] ) );
	visibility_containment_assert( visibility_containment_error_is( $result, 'free_library_publication_forbidden' ) && 403 === ( $result->get_error_data()['status'] ?? 0 ), $widening_label . ' is refused with the finite publication error' );
	visibility_containment_assert( array() === $db->updates && wp_json_encode( $db->item ) === $before && array() === $db->ownership_controls, $widening_label . ' writes nothing and keeps the stored row unchanged' );
}

$narrowing_cases = array(
	'status draft'              => array(
		'stored'  => array( 'status' => 'publish', 'visibility' => 'private', 'is_unlisted' => 1, 'access_level' => 'default' ),
		'payload' => array( 'status' => 'draft' ),
		'field'   => 'status',
		'value'   => 'draft',
	),
	'visibility private'        => array(
		'stored'  => array( 'status' => 'publish', 'visibility' => 'public', 'is_unlisted' => 1, 'access_level' => 'default' ),
		'payload' => array( 'visibility' => 'private' ),
		'field'   => 'visibility',
		'value'   => 'private',
	),
	'unlisted'                  => array(
		'stored'  => array( 'status' => 'publish', 'visibility' => 'private', 'is_unlisted' => 0, 'access_level' => 'default' ),
		'payload' => array( 'is_unlisted' => 1 ),
		'field'   => 'is_unlisted',
		'value'   => 1,
	),
	'access members_only'       => array(
		'stored'  => array( 'status' => 'publish', 'visibility' => 'private', 'is_unlisted' => 1, 'access_level' => 'public' ),
		'payload' => array( 'access_level' => 'members_only' ),
		'field'   => 'access_level',
		'value'   => 'members_only',
	),
	'access default from public' => array(
		'stored'  => array( 'status' => 'publish', 'visibility' => 'private', 'is_unlisted' => 1, 'access_level' => 'public' ),
		'payload' => array( 'access_level' => 'default' ),
		'field'   => 'access_level',
		'value'   => 'default',
	),
);
foreach ( $narrowing_cases as $narrowing_label => $narrowing_case ) {
	$stored = visibility_containment_item( 'standalone', $narrowing_case['stored']['visibility'] );
	foreach ( $narrowing_case['stored'] as $field => $value ) {
		$stored->{$field} = $value;
	}
	visibility_reset_primary_write_case( $stored );
	$result = $writer->update_item( 501, array_merge( array( 'title' => 'Allowed narrowing update' ), $narrowing_case['payload'] ) );
	visibility_containment_assert(
		501 === $result
		&& $narrowing_case['value'] == $db->item->{$narrowing_case['field']}
		&& 1 === visibility_primary_update_count( $db->updates ),
		$narrowing_label . ' is allowed for a non-editor and persists'
	);
}

visibility_reset_primary_write_case( null );
$GLOBALS['editorial_writer_authorized'] = true;
$editor_create = $writer->create_item( array( 'title' => 'Editor public create', 'status' => 'publish', 'visibility' => 'public' ) );
$GLOBALS['editorial_writer_authorized'] = false;
visibility_containment_assert( 501 === $editor_create && 'publish' === $db->item->status && 'public' === $db->item->visibility, 'An editor remains unconstrained for public creation' );

visibility_reset_primary_write_case( null );
$GLOBALS['visibility_lms_allowed_actions'] = array( 'lms_item_create' );
Free_Library_LMS_Authoring_Adapter::$calls = array();
$lms_create = $writer->create_item( array( 'title' => 'LMS create', 'status' => 'publish', 'visibility' => 'public', 'lms_mode' => 1 ) );
visibility_containment_assert( 501 === $lms_create && array( array( 'lms_item_create', 7 ) ) === Free_Library_LMS_Authoring_Adapter::$calls, 'An LMS-authorised create is allowed through lms_item_create' );
$stored_lms = visibility_containment_item( 'standalone', 'private' );
$stored_lms->status = 'draft';
visibility_reset_primary_write_case( $stored_lms );
$GLOBALS['visibility_lms_allowed_actions'] = array( 'lms_item_group_hardening_bypass' );
Free_Library_LMS_Authoring_Adapter::$calls = array();
$lms_update = $writer->update_item( 501, array( 'title' => 'LMS update', 'status' => 'publish', 'visibility' => 'public', 'is_unlisted' => 0, 'lms_mode' => 1 ) );
visibility_containment_assert( 501 === $lms_update && array( array( 'lms_item_group_hardening_bypass', 7 ) ) === Free_Library_LMS_Authoring_Adapter::$calls, 'An LMS-authorised update is allowed through lms_item_group_hardening_bypass' );
$GLOBALS['visibility_lms_allowed_actions'] = array();

visibility_reset_primary_write_case( null );
$GLOBALS['visibility_curator_authorized'] = true;
$curator_create = $writer->create_item(
	array(
		'title'                => 'Curator editorial selection',
		'status'               => 'publish',
		'visibility'           => 'public',
		'is_unlisted'          => 0,
		'is_recommendation'    => 1,
		'recommendation_kind'  => 'editorial',
		'recommendation_provider_name' => 'Example Provider',
	)
);
visibility_containment_assert( 501 === $curator_create && 'editorial' === Free_Library_Recommendations::kind( $db->item ), 'A recommendation curator writing an editorial recommendation remains allowed' );
visibility_reset_primary_write_case( null );
$curator_community = $writer->create_item( array( 'title' => 'Curator ordinary item', 'status' => 'publish', 'visibility' => 'public', 'is_recommendation' => 1 ) );
visibility_containment_assert( visibility_containment_error_is( $curator_community, 'free_library_publication_forbidden' ), 'A curator write outside an editorial recommendation remains constrained' );
$GLOBALS['visibility_curator_authorized'] = false;

$child_stored = visibility_containment_item( 'standalone', 'private' );
$child_stored->parent_id = 490;
$child_stored->status = 'draft';
$child_stored->visibility = 'private';
$child_stored->is_unlisted = 1;
visibility_reset_primary_write_case( $child_stored );
$child_context = array(
	'taxonomy_resolution' => array(
		'version'          => 1,
		'path'             => array(),
		'index'            => 0,
		'input_signature'  => 'none',
		'term_id'          => 0,
		'output_signature' => 'none',
		'children'         => array(),
	),
	'hierarchy_parent_id' => 490,
);
$child_widening = $writer->update_item( 501, array( 'title' => 'Child widening', 'status' => 'publish' ), $child_context );
visibility_containment_assert( 501 === $child_widening && 'publish' === $db->item->status && 1 === visibility_primary_update_count( $db->updates ), 'A private unlisted default-access hierarchy child draft publish is admitted for a non-editor' );
visibility_reset_primary_write_case( null );
$child_public_create = $writer->create_item( array( 'title' => 'Child public create', 'status' => 'publish', 'visibility' => 'public', 'parent_id' => 490 ) );
visibility_containment_assert( visibility_containment_error_is( $child_public_create, 'free_library_publication_forbidden' ) && 0 === $db->insert_calls, 'A hierarchy child create for a non-editor follows the same publication rule' );
visibility_reset_primary_write_case( null );
$child_allowed_create = $writer->create_item( array( 'title' => 'Child private create', 'status' => 'publish', 'visibility' => 'private', 'is_unlisted' => 1, 'parent_id' => 490 ) );
visibility_containment_assert( 501 === $child_allowed_create && 'private' === $db->item->visibility, 'A private unlisted hierarchy child create remains allowed for a non-editor' );

/**
 * Seed synthetic taxonomy ownership and item term relationships.
 *
 * @param int                   $item_id Item identity.
 * @param array<int,string>     $terms Term IDs mapped to taxonomy names.
 * @return void
 */
function visibility_containment_seed_terms( $item_id, array $terms ) {
	$db   = $GLOBALS['wpdb'];
	$ids  = array();
	foreach ( $terms as $term_id => $taxonomy ) {
		$db->term_taxonomies[ (int) $term_id ] = $taxonomy;
		$ids[]                                 = (int) $term_id;
	}
	$db->item_term_relationships[ (int) $item_id ] = $ids;
}

/**
 * Read sorted synthetic item term relationships.
 *
 * @param int $item_id Item identity.
 * @return list<int> Sorted term IDs.
 */
function visibility_containment_item_terms( $item_id ) {
	$ids = array_map( 'intval', $GLOBALS['wpdb']->item_term_relationships[ (int) $item_id ] ?? array() );
	sort( $ids, SORT_NUMERIC );
	return $ids;
}

visibility_reset_primary_write_case( visibility_containment_item( 'standalone', 'private' ) );
visibility_containment_seed_terms( 501, array( 31 => 'type', 32 => 'content_category', 33 => 'content_category' ) );
$type_only_update = $writer->update_item( 501, array( 'title' => 'Type-only taxonomy change', 'type_term_id' => 42 ) );
visibility_containment_assert( 501 === $type_only_update && array( 32, 33, 42 ) === visibility_containment_item_terms( 501 ), 'A type-only taxonomy input replaces only the type family and preserves other term relationships' );

visibility_reset_primary_write_case( visibility_containment_item( 'standalone', 'private' ) );
visibility_containment_seed_terms( 501, array( 31 => 'type', 32 => 'content_category', 33 => 'content_category' ) );
$family_replacement = $writer->update_item( 501, array( 'title' => 'Family replacement', 'item_taxonomies' => array( 'free_library_content_category' => array( 34 ) ) ) );
visibility_containment_assert( 501 === $family_replacement && array( 31, 34 ) === visibility_containment_item_terms( 501 ), 'Supplying one taxonomy family replaces that family only and preserves unsupplied families' );

visibility_reset_primary_write_case( visibility_containment_item( 'standalone', 'private' ) );
visibility_containment_seed_terms( 501, array( 31 => 'type', 32 => 'content_category' ) );
$empty_map_clear = $writer->update_item( 501, array( 'title' => 'Clear all taxonomies', 'item_taxonomies' => array() ) );
visibility_containment_assert( 501 === $empty_map_clear && array() === visibility_containment_item_terms( 501 ), 'An explicitly supplied empty taxonomy map clears all item term relationships' );

visibility_reset_primary_write_case( visibility_containment_item( 'standalone', 'private' ) );
visibility_containment_seed_terms( 501, array( 31 => 'type', 32 => 'content_category' ) );
$zero_type_clear = $writer->update_item( 501, array( 'title' => 'Clear only type', 'item_taxonomies' => array( 'free_library_type' => 0 ) ) );
visibility_containment_assert( 501 === $zero_type_clear && array( 32 ) === visibility_containment_item_terms( 501 ), 'A zero type taxonomy value clears only the type family and preserves other families' );

visibility_reset_primary_write_case( visibility_containment_item( 'standalone', 'private' ) );
visibility_containment_seed_terms( 501, array( 31 => 'type', 32 => 'content_category' ) );
$child_type_only = $writer->update_item( 501, array( 'title' => 'Child type replacement', 'item_taxonomies' => array( 'free_library_type' => array( 35 ) ) ) );
visibility_containment_assert( 501 === $child_type_only && array( 32, 35 ) === visibility_containment_item_terms( 501 ), 'A child type-only taxonomy payload replaces type and preserves its other terms' );

echo "Primary-write and author-family recovery controls passed.\n";
echo "Raw Drive and OG producer refusal controls passed.\n";

// A creation inside the caller's transaction ends nothing and, on request, calls no provider.
foreach ( array( 'create_item_without_provider_folder' => 0, 'create_item' => 1 ) as $operation => $folder_calls ) {
	visibility_reset_primary_write_case();
	$GLOBALS['visibility_folder_calls'] = 0;
	$db->query( 'START TRANSACTION' );
	$result = $writer->{$operation}( array( 'title' => 'Inside a transaction', 'status' => 'draft' ) );
	visibility_containment_assert( 501 === $result && $folder_calls === $GLOBALS['visibility_folder_calls'], "{$operation} with an authorised provider makes {$folder_calls} folder calls." );
	visibility_containment_assert( array( 'START TRANSACTION' ) === $db->ownership_controls, "{$operation} neither starts, commits nor rolls back inside the caller's transaction." );
}
echo "Creation inside a caller's transaction passed.\n";

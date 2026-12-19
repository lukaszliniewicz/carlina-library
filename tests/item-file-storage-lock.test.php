<?php

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );

final class WP_Error {
	public function __construct( public $code, public $message = '', public $data = array() ) {}
	public function get_error_code() { return $this->code; }
	public function get_error_data() { return $this->data; }
}
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function __( $text, $domain = '' ) { unset( $domain ); return $text; }
function wp_unslash( $value ) { return is_string( $value ) ? stripslashes( $value ) : $value; }
function wp_json_encode( $value, $flags = 0 ) { unset( $flags ); return json_encode( $value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ); }
function wp_generate_password( $length = 8, $special = false, $extra = false ) { unset( $length, $special, $extra ); return 'pwtest00'; }
function current_time( $type = 'mysql', $gmt = false ) { unset( $type, $gmt ); return '2026-09-22 12:00:00'; }
function get_temp_dir() { return sys_get_temp_dir(); }
function free_library_assert_item_library_writable( $item ) { unset( $item ); return true; }
function free_library_user_can_edit_item( $item, $params = array(), $actor = 0 ) { unset( $item, $params ); return 91 === (int) $actor; }
function free_library_is_editor_or_admin( $actor = 0 ) { return 91 === (int) $actor; }
function free_library_bump_public_cache_version() {}
function wp_cache_delete( $key, $group = '' ) { unset( $key, $group ); return true; }

final class Free_Library_Transaction_State {
	public static function is_active( $db ) { unset( $db ); return false; }
}
final class Free_Library_Database {
	public static function instance() { return new self(); }
	public function get_table_name( $name ) { return 'wp_free_library_' . $name; }
}

final class Lock_Test_DB {
	public $prefix = 'wp_';
	public $last_error = '';
	public $get_lock_result = '1';
	/**
	 * Whether the synthetic native lock query throws.
	 *
	 * @var bool
	 */
	public $throw_get_lock = false;
	/**
	 * SQL probes issued by the real storage-lock owner.
	 *
	 * @var array<int,string>
	 */
	public $get_var_calls = array();
	/**
	 * Transaction controls issued by the file service.
	 *
	 * @var array<int,string>
	 */
	public $queries = array();
	/**
	 * Canonical rows whose exact preimage must survive lock refusal.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	public $items    = array();
	public $versions = array();

	public function prepare( $query, ...$args ) {
		foreach ( $args as $arg ) $query = preg_replace( '/%[ds]/', is_int( $arg ) ? (string) $arg : "'" . addslashes( (string) $arg ) . "'", $query, 1 );
		return $query;
	}
	public function get_var( $query ) {
		$this->last_error = '';
		$this->get_var_calls[] = $query;
		if ( false !== strpos( $query, 'GET_LOCK' ) ) {
			if ( $this->throw_get_lock ) {
				throw new RuntimeException( 'Synthetic native lock query failure.' );
			}
			return $this->get_lock_result;
		}
		return '1';
	}
	public function get_row( $query ) {
		$this->last_error = '';
		if ( false !== strpos( $query, 'free_library_items' ) && preg_match( '/id = (\d+)/', $query, $m ) ) {
			return isset( $this->items[ (int) $m[1] ] ) ? (object) $this->items[ (int) $m[1] ] : null;
		}
		if ( false !== strpos( $query, 'item_versions' ) && preg_match( '/id = (\d+)/', $query, $m ) ) {
			return isset( $this->versions[ (int) $m[1] ] ) ? (object) $this->versions[ (int) $m[1] ] : null;
		}
		return null;
	}
	/**
	 * Record controls to prove that lock refusal precedes transactions.
	 *
	 * @param string $query SQL control issued by the file service.
	 * @return int
	 */
	public function query( $query ) {
		$this->queries[]  = $query;
		$this->last_error = '';
		return 1;
	}
	public function update( $table, $data, $where ) {
		unset( $table );
		$this->last_error = '';
		foreach ( $this->items as &$row ) {
			$match = true;
			foreach ( $where as $field => $want ) {
				if ( (string) ( $row[ $field ] ?? '' ) !== (string) $want ) { $match = false; break; }
			}
			if ( ! $match ) continue;
			foreach ( $data as $field => $value ) $row[ $field ] = $value;
			return 1;
		}
		unset( $row );
		foreach ( $this->versions as &$row ) {
			$match = true;
			foreach ( $where as $field => $want ) {
				if ( (string) ( $row[ $field ] ?? '' ) !== (string) $want ) { $match = false; break; }
			}
			if ( ! $match ) continue;
			foreach ( $data as $field => $value ) $row[ $field ] = $value;
			return 1;
		}
		unset( $row );
		return 0;
	}
}

require __DIR__ . '/../free-library/includes/services/class-free-library-media-storage-migration.php';
require __DIR__ . '/../free-library/includes/services/class-free-library-item-file-service.php';

$pass = 0;
$fail = 0;
function check( $cond, $label ) {
	global $pass, $fail;
	if ( $cond ) { ++$pass; fwrite( STDOUT, "ok - {$label}\n" ); }
	else { ++$fail; fwrite( STDERR, "FAIL - {$label}\n" ); }
}

$GLOBALS['wpdb'] = new Lock_Test_DB();

// Real held-lock lifecycle: acquire, reentrant acquire without a second
// GET_LOCK, balanced releases, then a real RELEASE_LOCK query.
$r1 = Free_Library_Media_Storage_Migration::acquire_item_storage_lock( 71 );
check( true === $r1, 'real lock acquires on GET_LOCK=1' );
$calls_after_first = count( $GLOBALS['wpdb']->get_var_calls );
$r2 = Free_Library_Media_Storage_Migration::acquire_item_storage_lock( 71 );
check( true === $r2 && count( $GLOBALS['wpdb']->get_var_calls ) === $calls_after_first, 'real held lock reenters without new GET_LOCK' );
Free_Library_Media_Storage_Migration::release_item_storage_lock( 71 );
$release_queries = array_filter( $GLOBALS['wpdb']->get_var_calls, static function ( $q ) { return false !== strpos( $q, 'RELEASE_LOCK' ); } );
check( array() === $release_queries, 'real partial release keeps the held lock' );
Free_Library_Media_Storage_Migration::release_item_storage_lock( 71 );
$release_queries = array_filter( $GLOBALS['wpdb']->get_var_calls, static function ( $q ) { return false !== strpos( $q, 'RELEASE_LOCK' ); } );
check( 1 === count( $release_queries ), 'real final release emits RELEASE_LOCK' );

// Reentrancy belongs to the original connection, including detached cleanup.
$lock_original = $GLOBALS['wpdb'];
check( true === Free_Library_Media_Storage_Migration::acquire_item_storage_lock( 74 ) && true === Free_Library_Media_Storage_Migration::acquire_item_storage_lock( 74 ), 'Original connection retains both nested lock counts.' );
$lock_successor             = new Lock_Test_DB();
$lock_successor->last_error = 'Untouched successor diagnostic.';
$lock_successor_before      = get_object_vars( $lock_successor );
// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Select a synthetic successor to prove original-connection cleanup.
$GLOBALS['wpdb'] = $lock_successor;
try {
	$foreign_reentry = Free_Library_Media_Storage_Migration::acquire_item_storage_lock( 74 );
	check( $foreign_reentry instanceof WP_Error && 'free_library_item_storage_busy' === $foreign_reentry->get_error_code(), 'A successor cannot borrow the original connection lock count.' );
	$original_queries = count( $lock_original->get_var_calls );
	Free_Library_Media_Storage_Migration::release_item_storage_lock( 74 );
	check( count( $lock_original->get_var_calls ) === $original_queries && get_object_vars( $lock_successor ) === $lock_successor_before, 'Detached partial release changes no connection or successor state.' );
	Free_Library_Media_Storage_Migration::release_item_storage_lock( 74 );
	check( count( $lock_original->get_var_calls ) === $original_queries + 1 && str_contains( end( $lock_original->get_var_calls ), 'RELEASE_LOCK' ) && get_object_vars( $lock_successor ) === $lock_successor_before, 'Detached final release queries only the original connection.' );
	check( true === Free_Library_Media_Storage_Migration::acquire_item_storage_lock( 74 ) && 1 === count( $lock_successor->get_var_calls ), 'Final release clears both bookkeeping entries before a new connection acquires.' );
	Free_Library_Media_Storage_Migration::release_item_storage_lock( 74 );
} finally {
	// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the original synthetic database.
	$GLOBALS['wpdb'] = $lock_original;
}

// Real busy lock arrives as WP_Error, never truthy success.
$GLOBALS['wpdb']->get_lock_result = '0';
$busy = Free_Library_Media_Storage_Migration::acquire_item_storage_lock( 72 );
check( $busy instanceof WP_Error && 'free_library_item_storage_busy' === $busy->get_error_code() && 409 === (int) ( $busy->get_error_data()['status'] ?? 0 ), 'real busy lock fails closed with 409' );
$GLOBALS['wpdb']->get_lock_result = '1';

// Missing item is a WP_Error, not success.
$missing = Free_Library_Media_Storage_Migration::acquire_item_storage_lock( 0 );
check( $missing instanceof WP_Error, 'real lock rejects missing item' );

// Service propagation: a busy real lock aborts the command pre-transaction.
$GLOBALS['wpdb']->items[73] = array(
	'id' => 73, 'content_revision' => 1, 'status' => 'publish', 'visibility' => 'private',
	'source_type' => 'local_file', 'source_value' => 'local://q', 'original_filename' => 'q.pdf',
	'thumbnail_path' => '', 'thumbnail_id' => 0, 'thumbnail_gdrive_id' => '',
	'og_image_path' => '', 'og_thumbnail_id' => 0, 'extra_data' => '',
);
$GLOBALS['wpdb']->versions[730] = array(
	'id' => 730, 'item_id' => 73, 'author_id' => 91, 'file_type' => 'pdf',
	'source_type' => 'local_file', 'source_value' => 'local://q', 'is_encrypted' => 0,
	'original_filename' => 'q.pdf', 'language_code' => 'en', 'variant_label' => '',
	'version_role' => 'main', 'is_primary' => 1, 'timeline_group' => 'original',
	'source_version_id' => null, 'source_metadata' => '', 'readiness_status' => 'ready',
	'playback_compatible' => 0, 'provider_managed' => 0, 'source_hash' => str_repeat( 'a', 64 ),
);
$GLOBALS['wpdb']->get_lock_result = '0';
$svc = new Free_Library_Item_File_Service();
$blocked = $svc->execute_rename( 73, array( 'version_id' => 730, 'file_name' => 'w.pdf', 'expected_revision' => 1, 'idempotency_key' => 'lock-test-00000001' ), 91 );
$GLOBALS['wpdb']->get_lock_result = '1';
check( $blocked instanceof WP_Error && 'free_library_item_storage_busy' === $blocked->get_error_code(), 'service propagates real busy lock error' );
check( 'q.pdf' === $GLOBALS['wpdb']->versions[730]['original_filename'] && 1 === (int) $GLOBALS['wpdb']->items[73]['content_revision'], 'busy lock leaves bytes and revision intact' );

// The real lock owner admits raw database outcomes before the caller proceeds.
foreach (
	array(
		array( '0', false, 'free_library_item_storage_busy' ),
		array( null, false, 'free_library_item_storage_busy' ),
		array( false, false, 'free_library_item_storage_busy' ),
		array( '2', false, 'free_library_item_storage_busy' ),
		array( '1', true, 'item_file_lock_failed' ),
	) as list( $native_lock_result, $native_lock_throws, $expected_lock_error )
) {
	$GLOBALS['wpdb']->get_lock_result = $native_lock_result;
	$GLOBALS['wpdb']->throw_get_lock  = $native_lock_throws;
	$lock_preimage                    = array( $GLOBALS['wpdb']->items, $GLOBALS['wpdb']->versions, $GLOBALS['wpdb']->queries );
	$lock_refusal                     = $svc->execute_rename(
		73,
		array(
			'version_id'        => 730,
			'file_name'         => 'w.pdf',
			'expected_revision' => 1,
			'idempotency_key'   => 'lock-test-00000002',
		),
		91
	);
	check( $lock_refusal instanceof WP_Error && $expected_lock_error === $lock_refusal->get_error_code(), 'Native lock failure propagates the admitted finite error.' );
	check( array( $GLOBALS['wpdb']->items, $GLOBALS['wpdb']->versions, $GLOBALS['wpdb']->queries ) === $lock_preimage, 'Unacquired locks issue no transaction controls and preserve complete rows.' );
}
$GLOBALS['wpdb']->get_lock_result = '1';
$GLOBALS['wpdb']->throw_get_lock  = false;

fwrite( STDOUT, "\npass={$pass} fail={$fail}\n" );
exit( $fail > 0 ? 1 : 0 );

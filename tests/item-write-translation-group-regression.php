<?php

declare( strict_types=1 );

/**
 * Regression coverage for the item translation-group and source-edge family.
 * The production writer and bibliography service operate against a
 * transaction/snapshot-aware fake wpdb; no production method is copied here.
 */

function item_write_translation_group_assert( bool $condition, string $message ): void {
	if ( $condition ) return;
	fwrite( STDERR, "FAIL: {$message}\n" );
	exit( 1 );
}

function item_write_translation_group_child( string $scenario ): array {
	$process = proc_open(
		array( PHP_BINARY, __FILE__, '--child', $scenario ),
		array( 0 => array( 'pipe', 'r' ), 1 => array( 'pipe', 'w' ), 2 => array( 'pipe', 'w' ) ),
		$pipes,
		null,
		null,
		array( 'bypass_shell' => true )
	);
	item_write_translation_group_assert( is_resource( $process ), "{$scenario}: child process should start" );
	fclose( $pipes[0] );
	$stdout = stream_get_contents( $pipes[1] );
	$stderr = stream_get_contents( $pipes[2] );
	fclose( $pipes[1] );
	fclose( $pipes[2] );
	$exit_code = proc_close( $process );
	item_write_translation_group_assert( 0 === $exit_code, "{$scenario}: child failed: {$stdout}{$stderr}" );
	item_write_translation_group_assert( '' === $stderr, "{$scenario}: child wrote stderr: {$stderr}" );
	$result = json_decode( $stdout, true );
	item_write_translation_group_assert( is_array( $result ), "{$scenario}: child output must be JSON" );
	item_write_translation_group_assert( $scenario === ( $result['scenario'] ?? '' ), "{$scenario}: scenario must round-trip" );
	return $result;
}

if ( '--red' === ( $argv[1] ?? '' ) ) {
	$red = item_write_translation_group_child( 'red_edge_insert_failure' );
	item_write_translation_group_assert( true === $red['error'], 'preimage insert failure must be returned to the caller' );
	item_write_translation_group_assert( 'source-group' === $red['owned_group'], 'preimage demonstrates the unsafe group update surviving a failed edge insert' );
	item_write_translation_group_assert( 0 === $red['edge_count'], 'preimage failed edge insert leaves no edge' );
	echo "Translation-group preimage reproduced: failed edge insert left the owned group changed.\n";
	exit( 0 );
}

if ( '--child' !== ( $argv[1] ?? '' ) ) {

	$cases = array(
		'grouped_source_success' => array( 'error' => false, 'owned_group' => 'source-group', 'edge_count' => 1, 'source_group' => 'source-group', 'writes' => 2 ),
		'zero_author_source_success' => array( 'error' => false, 'owned_group' => 'source-group', 'edge_count' => 1, 'source_group' => 'source-group' ),
		'ungrouped_source_stable_repeat' => array( 'error' => false, 'owned_group' => '00000000-0000-4000-8000-000000000001', 'edge_count' => 1, 'source_group' => null, 'writes' => 3 ),
		'owned_group_preserved' => array( 'error' => false, 'owned_group' => 'owned-hint', 'edge_count' => 1, 'source_group' => null ),
		'group_update_false' => array( 'error' => true, 'owned_group' => 'owned-hint', 'edge_count' => 0 ),
		'group_update_throw' => array( 'error' => true, 'owned_group' => 'owned-hint', 'edge_count' => 0 ),
		'group_update_error' => array( 'error' => true, 'owned_group' => 'owned-hint', 'edge_count' => 0 ),
		'group_update_zero_changed' => array( 'error' => true, 'owned_group' => 'owned-hint', 'edge_count' => 0 ),
		'group_update_zero_unchanged' => array( 'error' => false, 'owned_group' => 'source-group', 'edge_count' => 1 ),
		'source_read_false' => array( 'error' => true, 'owned_group' => 'owned-hint', 'edge_count' => 0, 'status' => 500 ),
		'source_read_throw' => array( 'error' => true, 'owned_group' => 'owned-hint', 'edge_count' => 0, 'status' => 500 ),
		'source_read_error' => array( 'error' => true, 'owned_group' => 'owned-hint', 'edge_count' => 0, 'status' => 500 ),
		'source_missing' => array( 'error' => true, 'owned_group' => 'owned-hint', 'edge_count' => 0, 'status' => 400, 'code' => 'rest_translation_not_found' ),
		'source_malformed' => array( 'error' => true, 'owned_group' => 'owned-hint', 'edge_count' => 0, 'status' => 500 ),
		'source_id_mismatch' => array( 'error' => true, 'owned_group' => 'owned-hint', 'edge_count' => 0, 'status' => 500 ),
		'source_invalid_fields' => array( 'error' => true, 'owned_group' => 'owned-hint', 'edge_count' => 0, 'status' => 500 ),
		'source_bad_group_shape' => array( 'error' => true, 'owned_group' => 'owned-hint', 'edge_count' => 0, 'status' => 500 ),
		'source_bad_extra_data' => array( 'error' => true, 'owned_group' => 'owned-hint', 'edge_count' => 0, 'status' => 500 ),
		'source_nullable_policy_fields' => array( 'error' => false, 'owned_group' => 'source-group', 'edge_count' => 1 ),
		'self_source' => array( 'error' => true, 'owned_group' => 'owned-hint', 'edge_count' => 0, 'status' => 409, 'code' => 'rest_translation_self' ),
		'nonpositive_source' => array( 'error' => true, 'owned_group' => 'owned-hint', 'edge_count' => 0, 'status' => 400 ),
		'policy_denied' => array( 'error' => true, 'owned_group' => 'owned-hint', 'edge_count' => 0, 'status' => 403, 'code' => 'rest_translation_forbidden' ),
		'policy_malformed' => array( 'error' => true, 'owned_group' => 'owned-hint', 'edge_count' => 0, 'status' => 403 ),
		'policy_throw' => array( 'error' => true, 'owned_group' => 'owned-hint', 'edge_count' => 0, 'status' => 500 ),
		'policy_database_error' => array( 'error' => true, 'owned_group' => 'owned-hint', 'edge_count' => 0, 'status' => 500 ),
		'policy_unavailable' => array( 'error' => true, 'owned_group' => 'owned-hint', 'edge_count' => 0, 'status' => 403 ),
		'preflight_policy_malformed' => array( 'error' => true, 'owned_group' => 'owned-hint', 'edge_count' => 0, 'status' => 403 ),
		'preflight_policy_database_error' => array( 'error' => true, 'owned_group' => 'owned-hint', 'edge_count' => 0, 'status' => 500 ),
		'preflight_policy_unavailable' => array( 'error' => true, 'owned_group' => 'owned-hint', 'edge_count' => 0, 'status' => 403 ),
		'owned_read_false' => array( 'error' => true, 'owned_group' => 'owned-hint', 'edge_count' => 0, 'status' => 500 ),
		'owned_read_throw' => array( 'error' => true, 'owned_group' => 'owned-hint', 'edge_count' => 0, 'status' => 500 ),
		'owned_read_malformed' => array( 'error' => true, 'owned_group' => 'owned-hint', 'edge_count' => 0, 'status' => 500 ),
		'relation_read_false' => array( 'error' => true, 'owned_group' => 'owned-hint', 'edge_count' => 0, 'status' => 500 ),
		'relation_read_throw' => array( 'error' => true, 'owned_group' => 'owned-hint', 'edge_count' => 0, 'status' => 500 ),
		'relation_read_error' => array( 'error' => true, 'owned_group' => 'owned-hint', 'edge_count' => 0, 'status' => 500 ),
		'relation_read_malformed' => array( 'error' => true, 'owned_group' => 'owned-hint', 'edge_count' => 0, 'status' => 500 ),
		'relation_read_bad_metadata' => array( 'error' => true, 'owned_group' => 'owned-hint', 'edge_count' => 1, 'status' => 500 ),
		'edge_insert_false' => array( 'error' => true, 'owned_group' => 'owned-hint', 'edge_count' => 0, 'status' => 500 ),
		'edge_insert_throw' => array( 'error' => true, 'owned_group' => 'owned-hint', 'edge_count' => 0, 'status' => 500 ),
		'edge_insert_error' => array( 'error' => true, 'owned_group' => 'owned-hint', 'edge_count' => 0, 'status' => 500 ),
		'edge_insert_zero' => array( 'error' => true, 'owned_group' => 'owned-hint', 'edge_count' => 0, 'status' => 500 ),
		'edge_insert_string_result' => array( 'error' => true, 'owned_group' => 'owned-hint', 'edge_count' => 0, 'status' => 500 ),
		'edge_insert_no_persist' => array( 'error' => true, 'owned_group' => 'owned-hint', 'edge_count' => 0, 'status' => 500 ),
		'edge_readback_failure' => array( 'error' => true, 'owned_group' => 'owned-hint', 'edge_count' => 0, 'status' => 500 ),
		'edge_readback_malformed' => array( 'error' => true, 'owned_group' => 'owned-hint', 'edge_count' => 0, 'status' => 500 ),
		'existing_edge_reused' => array( 'error' => false, 'owned_group' => 'source-group', 'edge_count' => 1, 'edge_metadata_preserved' => true, 'insert_count' => 0 ),
		'existing_edge_nullable_order_reused' => array( 'error' => false, 'owned_group' => 'source-group', 'edge_count' => 1, 'nullable_order_preserved' => true, 'insert_count' => 0 ),
		'previous_edges_preserved' => array( 'error' => false, 'owned_group' => 'source-group', 'edge_count' => 2, 'prior_edge_preserved' => true ),
		'caller_transaction_success' => array( 'error' => false, 'owned_group' => 'source-group', 'edge_count' => 1, 'outer_active' => true, 'no_outer_end' => true, 'caller_marker' => 'caller-work' ),
		'caller_transaction_failure' => array( 'error' => true, 'owned_group' => 'owned-hint', 'edge_count' => 0, 'outer_active' => true, 'no_outer_end' => true, 'caller_marker' => 'caller-work' ),
		'unknown_transaction' => array( 'error' => true, 'owned_group' => 'owned-hint', 'edge_count' => 0, 'writes' => 0, 'status' => 503 ),
		'nontransactional_edge_table' => array( 'error' => true, 'owned_group' => 'owned-hint', 'edge_count' => 0, 'writes' => 0, 'status' => 503 ),
		'missing_bibliography' => array( 'error' => true, 'owned_group' => 'owned-hint', 'edge_count' => 0, 'writes' => 0, 'status' => 503 ),
	);

	foreach ( $cases as $scenario => $expectation ) {
		$actual = item_write_translation_group_child( $scenario );
		foreach ( $expectation as $key => $value ) {
			$actual_key = 'code' === $key ? 'error_code' : $key;
			item_write_translation_group_assert( $value === ( $actual[ $actual_key ] ?? null ), "{$scenario}: {$key} expected " . json_encode( $value ) . ', got ' . json_encode( $actual[ $actual_key ] ?? null ) );
		}
		if ( ! empty( $expectation['error'] ) ) {
			item_write_translation_group_assert( ! empty( $actual['redacted'] ), "{$scenario}: errors must not expose SQL or injected diagnostics" );
		}
		if ( 0 !== strpos( $scenario, 'preflight_' ) && ! in_array( $scenario, array( 'self_source', 'nonpositive_source', 'unknown_transaction', 'nontransactional_edge_table', 'missing_bibliography' ), true ) ) {
			item_write_translation_group_assert( true === $actual['source_lock_seen'], "{$scenario}: source row must be locked before policy and relation work" );
		}
		if ( 'grouped_source_success' === $scenario || 'ungrouped_source_stable_repeat' === $scenario || 'owned_group_preserved' === $scenario ) {
			item_write_translation_group_assert( true === $actual['source_unchanged'], "{$scenario}: source row must remain unchanged" );
		}
	}

	$writer_source = (string) file_get_contents( dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-item-write-service.php' );
	$bibliography_source = (string) file_get_contents( dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-bibliography-service.php' );
	item_write_translation_group_assert( false !== strpos( $writer_source, 'private function handle_translation_group(' ), 'Production translation helper anchor must remain discoverable.' );
	item_write_translation_group_assert( false !== strpos( $bibliography_source, 'public static function ensure_translation_source(' ), 'Production directed-edge helper anchor must remain discoverable.' );
	echo "Item write translation-group regression passed (" . ( count( $cases ) + 1 ) . " cases).\n";
	exit( 0 );
}

if ( ! defined( 'ABSPATH' ) ) define( 'ABSPATH', dirname( __DIR__ ) . DIRECTORY_SEPARATOR );
if ( ! defined( 'ARRAY_A' ) ) define( 'ARRAY_A', 'ARRAY_A' );
if ( ! defined( 'OBJECT' ) ) define( 'OBJECT', 'OBJECT' );
if ( ! defined( 'FREE_LIBRARY_PREFIX' ) ) define( 'FREE_LIBRARY_PREFIX', 'free_library' );

class WP_Error {
	private $code;
	private $message;
	private $data;
	public function __construct( $code = '', $message = '', $data = array() ) { $this->code = (string) $code; $this->message = (string) $message; $this->data = $data; }
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
	public function get_error_data() { return $this->data; }
}

function is_wp_error( $value ) { return $value instanceof WP_Error; }
function __( $message, $domain = null ) { unset( $domain ); return $message; }
function wp_json_encode( $value, $flags = 0, $depth = 512 ) { return json_encode( $value, $flags, $depth ); }
function wp_generate_uuid4() { return '00000000-0000-4000-8000-000000000001'; }

final class Item_Write_Translation_Group_Policy {
	/** Nobody is limited here (ADR-0220). */
	public static function conceals_item( $item, int $user = 0 ): bool {
		return false;
	}
	public static function decide_item_metadata_view( $item ) {
		unset( $item );
		$mode = $GLOBALS['item_write_translation_group']['policy_mode'];
		if ( 'throw' === $mode ) throw new RuntimeException( 'private SQL/provider details' );
		if ( 'database_error' === $mode ) $GLOBALS['wpdb']->last_error = 'private policy query failure';
		if ( 'malformed' === $mode ) return array( 'allowed' => 1 );
		if ( 'unavailable' === $mode ) return array();
		return array( 'allowed' => 'deny' !== $mode );
	}
}
class_alias( 'Item_Write_Translation_Group_Policy', 'Free_Library_Policy_Service' );

final class Item_Write_Translation_Group_DB {
	public $prefix = 'wp_';
	public $last_error = '';
	public $insert_id = 0;
	public $items = array();
	public $relations = array();
	public $engines = array();
	public $events = array();
	public $source_lock_seen = false;
	public $active = false;
	public $owned = false;
	public $fail_mode = '';
	public $probe_unknown = false;
	public $caller_marker = '';
	private $transaction_snapshot = null;
	private $savepoints = array();
	private $relation_reads = 0;
	private $insert_count = 0;
	private $error_code = 1305;

	public function __construct() {
		$this->engines = array(
			'wp_free_library_items' => 'InnoDB',
			'wp_free_library_item_relations' => 'InnoDB',
		);
	}

	public function prepare( $query, ...$args ) {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) $args = $args[0];
		$index = 0;
		return preg_replace_callback(
			'/%([ids])/',
			function ( $matches ) use ( &$index, $args ) {
				$value = $args[ $index++ ] ?? null;
				if ( 'i' === $matches[1] ) return '`' . str_replace( '`', '``', (string) $value ) . '`';
				if ( 'd' === $matches[1] ) return (string) (int) $value;
				return "'" . addslashes( (string) $value ) . "'";
			},
			(string) $query
		);
	}

	public function suppress_errors( $suppress = null ) { return false; }

	public function query( $query ) {
		$sql = $this->flat( $query );
		$this->events[] = $sql;
		$this->last_error = '';
		if ( preg_match( '/^SAVEPOINT `?([A-Za-z0-9_]+)`?$/', $sql, $matches ) ) {
			if ( ! $this->active && $this->probe_unknown ) return $this->fail_with_code( 999, 'private savepoint detail' );
			$this->savepoints[ $matches[1] ] = $this->snapshot();
			return true;
		}
		if ( 'SHOW ERRORS LIMIT 1' === $sql ) return true;
		if ( preg_match( '/^RELEASE SAVEPOINT `?([A-Za-z0-9_]+)`?$/', $sql, $matches ) ) {
			if ( ! $this->active ) return $this->fail_with_code( 1305, 'private savepoint detail' );
			unset( $this->savepoints[ $matches[1] ] );
			return true;
		}
		if ( preg_match( '/^ROLLBACK TO SAVEPOINT `?([A-Za-z0-9_]+)`?$/', $sql, $matches ) ) {
			if ( ! isset( $this->savepoints[ $matches[1] ] ) ) return $this->fail( 'missing savepoint' );
			$this->restore( $this->savepoints[ $matches[1] ] );
			return true;
		}
		if ( 'START TRANSACTION' === $sql ) {
			$this->transaction_snapshot = $this->snapshot();
			$this->active = true;
			$this->owned = true;
			return true;
		}
		if ( 'COMMIT AND NO CHAIN NO RELEASE' === $sql ) {
			$this->active = false;
			$this->owned = false;
			$this->transaction_snapshot = null;
			$this->savepoints = array();
			return true;
		}
		if ( 'ROLLBACK AND NO CHAIN NO RELEASE' === $sql ) {
			if ( null !== $this->transaction_snapshot ) $this->restore( $this->transaction_snapshot );
			$this->active = false;
			$this->owned = false;
			$this->transaction_snapshot = null;
			$this->savepoints = array();
			return true;
		}
		return $this->fail( 'unexpected query' );
	}

	public function get_var( $query ) {
		$sql = $this->flat( $query );
		$this->events[] = 'GETVAR ' . $sql;
		$this->last_error = '';
		if ( false !== strpos( $sql, 'information_schema.TABLES' ) ) {
			if ( 'engine' === $this->fail_mode ) return $this->fail( 'injected engine error' );
			preg_match( "/TABLE_NAME = '([^']+)'/", $sql, $matches );
			return $this->engines[ stripslashes( $matches[1] ?? '' ) ] ?? null;
		}
		if ( false !== strpos( $sql, 'SHOW COLUMNS FROM' ) ) {
			if ( 'schema' === $this->fail_mode ) return $this->fail( 'injected schema failure' );
			return 'relation_metadata';
		}
		if ( preg_match( '/^SELECT id FROM `?wp_free_library_items`? WHERE id = (\d+) FOR UPDATE$/', $sql, $matches ) ) {
			return isset( $this->items[ (int) $matches[1] ] ) ? (int) $matches[1] : null;
		}
		return $this->fail( 'unexpected scalar read' );
	}

	public function get_row( $query, $output = OBJECT ) {
		$sql = $this->flat( $query );
		if ( 'SHOW ERRORS LIMIT 1' === $sql ) return array( 'Code' => $this->error_code );
		$this->last_error = '';
		if ( false !== strpos( $sql, 'FROM `wp_free_library_items`' ) || false !== strpos( $sql, 'FROM wp_free_library_items' ) ) {
			preg_match( '/WHERE id = (\d+)/', $sql, $matches );
			$id = (int) ( $matches[1] ?? 0 );
			$kind = $id === (int) $GLOBALS['item_write_translation_group']['source_id'] && $id !== (int) $GLOBALS['item_write_translation_group']['own_id'] ? 'source' : 'owned';
			if ( 'source' === $kind && false !== strpos( $sql, 'FOR UPDATE' ) ) $this->source_lock_seen = true;
			if ( $kind === 'source' && in_array( $this->fail_mode, array( 'source_read_false', 'source_read_error' ), true ) ) {
				if ( 'source_read_error' === $this->fail_mode ) $this->last_error = 'injected source error';
				return false;
			}
			if ( $kind === 'source' && 'source_read_throw' === $this->fail_mode ) throw new RuntimeException( 'private SQL details' );
			if ( $kind === 'owned' && in_array( $this->fail_mode, array( 'owned_read_false', 'owned_read_error' ), true ) ) {
				if ( 'owned_read_error' === $this->fail_mode ) $this->last_error = 'injected owned read error';
				return false;
			}
			if ( $kind === 'owned' && 'owned_read_throw' === $this->fail_mode ) throw new RuntimeException( 'private owned query detail' );
			if ( $kind === 'owned' && 'owned_read_malformed' === $this->fail_mode ) return (object) array( 'unexpected' => 'shape' );
			if ( ! isset( $this->items[ $id ] ) ) return null;
			$row = $this->items[ $id ];
			if ( $kind === 'source' && 'source_malformed' === $this->fail_mode ) return (object) array( 'id' => $id, 'translation_group_id' => null );
			if ( $kind === 'source' && 'source_id_mismatch' === $this->fail_mode ) $row['id'] = $id + 1;
			if ( $kind === 'source' && 'source_invalid_fields' === $this->fail_mode ) $row['visibility'] = array( 'public' );
			if ( $kind === 'source' && 'source_bad_group_shape' === $this->fail_mode ) $row['translation_group_id'] = array( 'group' );
			if ( $kind === 'source' && 'source_bad_extra_data' === $this->fail_mode ) $row['extra_data'] = array( 'unexpected' );
			if ( false !== strpos( $sql, 'SELECT translation_group_id' ) ) $row = array_intersect_key( $row, array_flip( array( 'translation_group_id', 'id' ) ) );
			return 'ARRAY_A' === $output ? $row : (object) $row;
		}
		return $this->fail( 'unexpected row read' );
	}

	public function get_results( $query, $output = OBJECT ) {
		$this->last_error = '';
		$this->relation_reads++;
		$read_kind = 1 === $this->relation_reads ? 'relation_read_' : 'edge_readback_';
		if ( in_array( $read_kind . 'false', array( 'relation_read_false', 'edge_readback_false' ), true ) && $this->fail_mode === $read_kind . 'false' ) return false;
		if ( $this->fail_mode === $read_kind . 'error' ) { $this->last_error = 'injected relation read failure'; return false; }
		if ( $this->fail_mode === $read_kind . 'throw' ) throw new RuntimeException( 'private SQL relation read details' );
		$sql = $this->flat( $query );
		if ( false === strpos( $sql, 'FROM `wp_free_library_item_relations`' ) && false === strpos( $sql, 'FROM wp_free_library_item_relations' ) ) return $this->fail( 'unexpected relation query' );
		preg_match( '/WHERE parent_item_id = (\d+)/', $sql, $matches );
		$parent = (int) ( $matches[1] ?? 0 );
		$rows = array_values( array_filter( $this->relations, static function ( $row ) use ( $parent ) { return (int) ( $row['parent_item_id'] ?? 0 ) === $parent; } ) );
		usort( $rows, static function ( $left, $right ) { return ( (int) ( $left['menu_order'] ?? 0 ) <=> (int) ( $right['menu_order'] ?? 0 ) ) ?: ( (int) ( $left['id'] ?? 0 ) <=> (int) ( $right['id'] ?? 0 ) ); } );
		if ( 'relation_read_malformed' === $this->fail_mode && 1 === $this->relation_reads ) return array( array( 'id' => 1 ) );
		if ( 'relation_read_bad_metadata' === $this->fail_mode && 1 === $this->relation_reads ) { $rows[0]['relation_metadata'] = array( 'unexpected' ); return $rows; }
		if ( 'edge_readback_malformed' === $this->fail_mode && 2 === $this->relation_reads ) return array( array( 'id' => 1 ) );
		if ( 'edge_readback_false' === $this->fail_mode && 2 === $this->relation_reads ) return false;
		if ( 'edge_readback_error' === $this->fail_mode && 2 === $this->relation_reads ) { $this->last_error = 'injected readback error'; return false; }
		if ( 'edge_readback_throw' === $this->fail_mode && 2 === $this->relation_reads ) throw new RuntimeException( 'private SQL readback details' );
		if ( 'edge_insert_no_persist' === $this->fail_mode && 2 === $this->relation_reads ) return $rows;
		return 'ARRAY_A' === $output ? $rows : array_map( static function ( $row ) { return (object) $row; }, $rows );
	}

	public function update( $table, $data, $where, $formats = array() ) {
		unset( $formats );
		$this->last_error = '';
		$this->events[] = 'UPDATE items';
		if ( false !== strpos( (string) $table, 'items' ) ) {
			if ( 'group_update_false' === $this->fail_mode ) return false;
			if ( 'group_update_error' === $this->fail_mode ) { $this->last_error = 'injected update error'; return 0; }
			if ( 'group_update_throw' === $this->fail_mode ) throw new RuntimeException( 'private update SQL details' );
			if ( 'group_update_zero_changed' === $this->fail_mode || 'group_update_zero_unchanged' === $this->fail_mode ) return 0;
			$id = (int) ( $where['id'] ?? 0 );
			if ( ! isset( $this->items[ $id ] ) ) return 0;
			$this->items[ $id ] = array_merge( $this->items[ $id ], $data );
			return 1;
		}
		return $this->fail( 'unexpected update' );
	}

	public function insert( $table, $data, $formats = array() ) {
		unset( $formats );
		$this->last_error = '';
		$this->events[] = 'INSERT relation';
		if ( false === strpos( (string) $table, 'item_relations' ) ) return $this->fail( 'unexpected insert' );
		if ( 'edge_insert_false' === $this->fail_mode ) return false;
		if ( 'edge_insert_error' === $this->fail_mode ) { $this->last_error = 'injected insert error'; return 0; }
		if ( 'edge_insert_throw' === $this->fail_mode ) throw new RuntimeException( 'private insert SQL details' );
		if ( 'edge_insert_zero' === $this->fail_mode ) return 0;
		$this->insert_count++;
		if ( 'edge_insert_no_persist' !== $this->fail_mode ) {
			$row = $data;
			$row['id'] = count( $this->relations ) ? max( array_map( static function ( $edge ) { return (int) $edge['id']; }, $this->relations ) ) + 1 : 1;
			$this->relations[] = $row;
			$this->insert_id = (int) $row['id'];
		}
		return 'edge_insert_string_result' === $this->fail_mode ? '1' : 1;
	}

	private function fail( string $message ) { $this->last_error = $message; return false; }
	private function fail_with_code( int $code, string $message ) { $this->error_code = $code; $this->last_error = $message; return false; }
	private function flat( $query ): string { return preg_replace( '/\s+/', ' ', trim( (string) $query ) ); }
	private function snapshot(): array { return array( $this->items, $this->relations, $this->caller_marker ); }
	private function restore( array $snapshot ): void { list( $this->items, $this->relations, $this->caller_marker ) = $snapshot; }
	public function begin_caller_transaction(): void { $this->transaction_snapshot = $this->snapshot(); $this->active = true; $this->owned = false; }
	public function insert_calls(): int { return $this->insert_count; }
	public function write_count(): int { return count( array_filter( $this->events, static function ( $event ) { return 'UPDATE items' === $event || 'INSERT relation' === $event; } ) ); }
}

$scenario = (string) ( $argv[2] ?? '' );
$db = new Item_Write_Translation_Group_DB();
$GLOBALS['wpdb'] = $db;
$own_id = 101;
$source_id = 202;
$source_group = 'source-group';
$own_group = 'owned-hint';
$source_row = array(
	'id' => $source_id,
	'author_id' => '7',
	'visibility' => 'public',
	'access_level' => 'default',
	'sharing_token' => null,
	'extra_data' => null,
	'translation_group_id' => $source_group,
);
$owned_row = array( 'id' => $own_id, 'author_id' => 7, 'visibility' => 'private', 'access_level' => 'default', 'sharing_token' => null, 'extra_data' => null, 'translation_group_id' => $own_group );
$db->items = array( $own_id => $owned_row, $source_id => $source_row );
$GLOBALS['item_write_translation_group'] = array( 'policy_mode' => 'allow', 'own_id' => $own_id, 'source_id' => $source_id );
$load_bibliography = 'missing_bibliography' !== $scenario;

switch ( $scenario ) {
	case 'grouped_source_success':
		break;
	case 'red_edge_insert_failure':
		$db->items[ $own_id ]['translation_group_id'] = null;
		$db->fail_mode = 'edge_insert_false';
		break;
	case 'ungrouped_source_stable_repeat':
		$db->items[ $source_id ]['translation_group_id'] = null;
		$db->items[ $own_id ]['translation_group_id'] = null;
		break;
	case 'owned_group_preserved':
		$db->items[ $source_id ]['translation_group_id'] = null;
		break;
	case 'group_update_false':
	case 'group_update_throw':
	case 'group_update_error':
	case 'group_update_zero_changed':
		$db->fail_mode = $scenario;
		break;
	case 'group_update_zero_unchanged':
		$db->items[ $own_id ]['translation_group_id'] = $source_group;
		$db->fail_mode = $scenario;
		break;
	case 'source_read_false':
	case 'source_read_throw':
	case 'source_read_error':
	case 'source_malformed':
	case 'source_id_mismatch':
	case 'source_invalid_fields':
	case 'source_bad_group_shape':
	case 'source_bad_extra_data':
	case 'owned_read_false':
	case 'owned_read_error':
	case 'owned_read_throw':
	case 'owned_read_malformed':
	case 'relation_read_false':
	case 'relation_read_throw':
	case 'relation_read_error':
	case 'relation_read_malformed':
	case 'edge_insert_false':
	case 'edge_insert_throw':
	case 'edge_insert_error':
	case 'edge_insert_zero':
	case 'edge_insert_string_result':
	case 'edge_insert_no_persist':
	case 'edge_readback_failure':
	case 'edge_readback_malformed':
		$db->fail_mode = 'edge_readback_failure' === $scenario ? 'edge_readback_false' : ( 'edge_readback_malformed' === $scenario ? 'edge_readback_malformed' : $scenario );
		break;
	case 'relation_read_bad_metadata':
		$db->relations[] = array( 'id' => 8, 'parent_item_id' => $own_id, 'child_item_id' => 303, 'relation_type' => 'edition_of', 'relation_metadata' => '{"source_scope":"partial"}', 'menu_order' => 0 );
		$db->fail_mode = $scenario;
		break;
	case 'source_missing':
		unset( $db->items[ $source_id ] );
		break;
	case 'source_nullable_policy_fields':
		$db->items[ $source_id ]['visibility'] = null;
		$db->items[ $source_id ]['sharing_token'] = null;
		$db->items[ $source_id ]['extra_data'] = null;
		break;
	case 'zero_author_source_success':
		$db->items[ $source_id ]['author_id'] = '0';
		break;
	case 'self_source':
		$source_id = $own_id;
		break;
	case 'nonpositive_source':
		$source_id = 0;
		break;
	case 'policy_denied':
		$GLOBALS['item_write_translation_group']['policy_mode'] = 'deny';
		break;
	case 'policy_malformed':
		$GLOBALS['item_write_translation_group']['policy_mode'] = 'malformed';
		break;
	case 'policy_throw':
		$GLOBALS['item_write_translation_group']['policy_mode'] = 'throw';
		break;
	case 'policy_database_error':
	case 'preflight_policy_database_error':
		$GLOBALS['item_write_translation_group']['policy_mode'] = 'database_error';
		break;
	case 'policy_unavailable':
	case 'preflight_policy_unavailable':
		$GLOBALS['item_write_translation_group']['policy_mode'] = 'unavailable';
		break;
	case 'preflight_policy_malformed':
		$GLOBALS['item_write_translation_group']['policy_mode'] = 'malformed';
		break;
	case 'existing_edge_reused':
		$db->relations[] = array( 'id' => 6, 'parent_item_id' => $own_id, 'child_item_id' => $source_id, 'relation_type' => 'translation_of', 'relation_metadata' => '{"keep":"exact"}', 'menu_order' => -2 );
		break;
	case 'existing_edge_nullable_order_reused':
		$db->relations[] = array( 'id' => 7, 'parent_item_id' => $own_id, 'child_item_id' => $source_id, 'relation_type' => 'translation_of', 'relation_metadata' => '{"keep":"nullable-order"}', 'menu_order' => null );
		break;
	case 'previous_edges_preserved':
		$db->relations[] = array( 'id' => 5, 'parent_item_id' => $own_id, 'child_item_id' => 303, 'relation_type' => 'edition_of', 'relation_metadata' => '{"source_scope":"partial"}', 'menu_order' => 4 );
		break;
	case 'caller_transaction_success':
	case 'caller_transaction_failure':
		$db->caller_marker = 'caller-work';
		$db->begin_caller_transaction();
		if ( 'caller_transaction_failure' === $scenario ) $db->fail_mode = 'edge_insert_false';
		break;
	case 'unknown_transaction':
		$db->probe_unknown = true;
		break;
	case 'nontransactional_edge_table':
		$db->engines['wp_free_library_item_relations'] = 'MyISAM';
		break;
	case 'missing_bibliography':
		break;
	default:
		fwrite( STDERR, "Unknown scenario.\n" );
		exit( 2 );
}

require_once dirname( __DIR__ ) . '/free-library/includes/class-free-library-database.php';
if ( $load_bibliography ) require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-bibliography-service.php';
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-item-write-service.php';

if ( class_exists( 'Free_Library_Bibliography_Service' ) ) Free_Library_Bibliography_Service::reset_metadata_column_cache();
$source_before = $db->items[ $source_id ] ?? null;
$reflection = new ReflectionClass( 'Free_Library_Item_Write_Service' );
$writer = $reflection->newInstanceWithoutConstructor();
$preflight_scenario = 0 === strpos( $scenario, 'preflight_' );
$method = $reflection->getMethod( $preflight_scenario ? 'validate_cross_item_relationships' : 'handle_translation_group' );
$method_args = $preflight_scenario ? array( $own_id, 0, $source_id ) : array( $own_id, $source_id );
try {
	$result = $method->invokeArgs( $writer, $method_args );
	if ( 'ungrouped_source_stable_repeat' === $scenario && true === $result ) $result = $method->invokeArgs( $writer, $method_args );
} catch ( Throwable $exception ) {
	fwrite( STDERR, "Unexpected exception escaped: " . get_class( $exception ) . ': ' . $exception->getMessage() . "\n" );
	exit( 1 );
}
$is_error = is_wp_error( $result );
$error_data = $is_error ? $result->get_error_data() : array();
$owned_group_after = $db->items[ $own_id ]['translation_group_id'] ?? null;
$edge_count = count( array_filter( $db->relations, static function ( $row ) use ( $own_id ) { return (int) ( $row['parent_item_id'] ?? 0 ) === $own_id; } ) );
$source_after = $db->items[ $source_id ] ?? null;
$outer_active = $db->active && ! $db->owned;
$no_outer_end = ! in_array( 'COMMIT AND NO CHAIN NO RELEASE', $db->events, true ) && ! in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $db->events, true );
$prior_edge_preserved = false;
foreach ( $db->relations as $edge ) if ( 5 === (int) ( $edge['id'] ?? 0 ) ) $prior_edge_preserved = true;
$edge_metadata_preserved = false;
foreach ( $db->relations as $edge ) if ( 6 === (int) ( $edge['id'] ?? 0 ) && '{"keep":"exact"}' === ( $edge['relation_metadata'] ?? null ) && -2 === (int) ( $edge['menu_order'] ?? 0 ) ) $edge_metadata_preserved = true;
$nullable_order_preserved = false;
foreach ( $db->relations as $edge ) if ( 7 === (int) ( $edge['id'] ?? 0 ) && null === ( $edge['menu_order'] ?? null ) ) $nullable_order_preserved = true;

echo json_encode( array(
	'scenario' => $scenario,
	'error' => $is_error,
	'error_code' => $is_error ? $result->get_error_code() : '',
	'status' => is_array( $error_data ) ? ( $error_data['status'] ?? null ) : null,
	'redacted' => $is_error && false === strpos( $result->get_error_message(), 'private' ) && false === strpos( $result->get_error_message(), 'injected' ) && false === strpos( $result->get_error_message(), 'wp_free_library_' ) && false === strpos( $result->get_error_message(), 'SQL' ),
	'owned_group' => $owned_group_after,
	'edge_count' => $edge_count,
	'source_group' => is_array( $source_after ) ? ( $source_after['translation_group_id'] ?? null ) : null,
	'source_unchanged' => $source_before === $source_after,
	'outer_active' => $outer_active,
	'no_outer_end' => $no_outer_end,
	'caller_marker' => $db->caller_marker,
	'writes' => $db->write_count(),
	'insert_count' => $db->insert_calls(),
	'prior_edge_preserved' => $prior_edge_preserved,
	'edge_metadata_preserved' => $edge_metadata_preserved,
	'nullable_order_preserved' => $nullable_order_preserved,
	'source_lock_seen' => $db->source_lock_seen,
	'events' => $db->events,
), JSON_THROW_ON_ERROR );

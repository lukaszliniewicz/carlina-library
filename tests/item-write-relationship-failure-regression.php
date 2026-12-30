<?php

declare( strict_types=1 );

/**
 * Regression coverage for the production item's taxonomy, author and
 * collection relationship writes. The service helpers run by reflection over
 * a transactional fake wpdb that restores full snapshots on rollback.
 */

function get_option( $name, $fallback = false ) { return $fallback; }
function item_write_relationship_assert( $condition, string $message ): void {
	if ( $condition ) return;
	fwrite( STDERR, "FAIL: {$message}\n" );
	exit( 1 );
}

function item_write_relationship_run_child( string $scenario ): array {
	$process = proc_open(
		array( PHP_BINARY, __FILE__, '--child', $scenario ),
		array( 0 => array( 'pipe', 'r' ), 1 => array( 'pipe', 'w' ), 2 => array( 'pipe', 'w' ) ),
		$pipes,
		null,
		null,
		array( 'bypass_shell' => true )
	);
	item_write_relationship_assert( is_resource( $process ), "{$scenario}: child process should start" );
	fclose( $pipes[0] );
	$stdout = stream_get_contents( $pipes[1] );
	$stderr = stream_get_contents( $pipes[2] );
	fclose( $pipes[1] );
	fclose( $pipes[2] );
	$exit_code = proc_close( $process );
	item_write_relationship_assert( 0 === $exit_code, "{$scenario}: child failed: {$stdout}{$stderr}" );
	item_write_relationship_assert( '' === $stderr, "{$scenario}: child wrote stderr: {$stderr}" );
	$result = json_decode( $stdout, true );
	item_write_relationship_assert( is_array( $result ), "{$scenario}: child output must be JSON" );
	item_write_relationship_assert( $scenario === ( $result['scenario'] ?? '' ), "{$scenario}: scenario must round-trip" );
	return $result;
}

if ( '--child' !== ( $argv[1] ?? '' ) ) {
	$cases = array(
		'taxonomy_delete_failure' => array( 'error' => true, 'terms' => array( array( 'item_id' => 501, 'term_id' => 1 ), array( 'item_id' => 501, 'term_id' => 2 ) ) ),
		'taxonomy_partial_insert' => array( 'error' => true, 'terms' => array( array( 'item_id' => 501, 'term_id' => 1 ), array( 'item_id' => 501, 'term_id' => 2 ) ) ),
		'taxonomy_duplicates' => array( 'error' => false, 'terms' => array( array( 'item_id' => 501, 'term_id' => 3 ), array( 'item_id' => 501, 'term_id' => 4 ), array( 'item_id' => 501, 'term_id' => 5 ) ) ),
		'author_delete_failure' => array( 'error' => true, 'authors' => array( array( 'id' => 1, 'item_id' => 501, 'author_id' => 1, 'author_role' => 'author', 'display_name' => 'Old One' ), array( 'id' => 2, 'item_id' => 501, 'author_id' => 2, 'author_role' => 'editor', 'display_name' => 'Old Two' ) ), 'item_author' => 'Old One, Old Two' ),
		'author_partial_insert' => array( 'error' => true, 'authors' => array( array( 'id' => 1, 'item_id' => 501, 'author_id' => 1, 'author_role' => 'author', 'display_name' => null ) ), 'item_author' => 'Old One' ),
		'author_update_failure' => array( 'error' => true, 'authors' => array( array( 'id' => 1, 'item_id' => 501, 'author_id' => 1, 'author_role' => 'author', 'display_name' => 'Old One' ) ), 'item_author' => 'Old One' ),
		'author_relation_read_failure' => array( 'error' => true, 'authors' => array(), 'item_author' => 'Old One' ),
		'author_projection_read_failure' => array( 'error' => true, 'authors' => array(), 'item_author' => 'Old One' ),
		'author_projection_write_failure' => array( 'error' => true, 'authors' => array(), 'item_author' => 'Old One' ),
		'canonical_profile_immutable'     => array(
			'error'          => false,
			'authors'        => array(
				array(
					'item_id'      => 501,
					'author_id'    => 1,
					'author_role'  => 'author',
					'display_name' => 'Alias',
					'sort_order'   => 0,
					'id'           => 1,
				),
			),
			'item_author'    => 'Alias',
			'profile_writes' => 0,
		),
		'by_name_prepared_before_start'   => array(
			'error'                 => false,
			'authors'               => array(
				array(
					'item_id'      => 501,
					'author_id'    => 20,
					'author_role'  => 'editor',
					'display_name' => 'A. Name',
					'sort_order'   => 0,
					'id'           => 1,
				),
			),
			'item_author'           => 'A. Name',
			'prepared_before_start' => true,
		),
		'by_name_bad_result' => array( 'error' => true, 'authors' => array(), 'item_author' => 'Old One' ),
		'by_name_malformed_result' => array( 'error' => true, 'authors' => array(), 'item_author' => 'Old One', 'writes' => 0, 'queries' => array() ),
		'by_name_nonpositive_result' => array( 'error' => true, 'authors' => array(), 'item_author' => 'Old One', 'writes' => 0, 'queries' => array() ),
		'by_name_overflow_result'         => array(
			'error'       => true,
			'authors'     => array(),
			'item_author' => 'Old One',
			'writes'      => 0,
			'queries'     => array(),
		),
		'by_name_preparation_throws' => array( 'error' => true, 'authors' => array(), 'item_author' => 'Old One', 'writes' => 0, 'queries' => array() ),
		'author_disappeared_before_lock' => array( 'error' => true, 'authors' => array(), 'item_author' => 'Old One', 'writes' => 0 ),
		'unknown_transaction_state' => array( 'error' => true, 'terms' => array( array( 'item_id' => 501, 'term_id' => 1 ), array( 'item_id' => 501, 'term_id' => 2 ) ), 'writes' => 0 ),
		'engine_probe_failure' => array( 'error' => true, 'terms' => array( array( 'item_id' => 501, 'term_id' => 1 ), array( 'item_id' => 501, 'term_id' => 2 ) ), 'writes' => 0 ),
		'nontransactional_table' => array( 'error' => true, 'terms' => array( array( 'item_id' => 501, 'term_id' => 1 ), array( 'item_id' => 501, 'term_id' => 2 ) ), 'writes' => 0 ),
		'transaction_begin_failure' => array( 'error' => true, 'terms' => array( array( 'item_id' => 501, 'term_id' => 1 ), array( 'item_id' => 501, 'term_id' => 2 ) ), 'writes' => 0 ),
		'transaction_commit_failure' => array( 'error' => true, 'terms' => array( array( 'item_id' => 501, 'term_id' => 1 ), array( 'item_id' => 501, 'term_id' => 2 ) ), 'rollback_attempted' => true ),
		'transaction_rollback_failure' => array( 'error' => true, 'redacted' => true, 'rollback_attempted' => true ),
		'joined_transaction_success' => array( 'error' => false, 'outer_active' => true, 'no_outer_end' => true ),
		'joined_transaction_error' => array( 'error' => true, 'terms' => array( array( 'item_id' => 501, 'term_id' => 1 ), array( 'item_id' => 501, 'term_id' => 2 ) ), 'outer_active' => true, 'no_outer_end' => true ),
		'joined_rollback_failure' => array( 'error' => true, 'outer_active' => true, 'no_outer_end' => true, 'joined_savepoint_created' => true, 'joined_savepoint_released' => false ),
		'item_lock_missing' => array( 'error' => true, 'writes' => 0 ),
		'zero_affected_delete' => array( 'error' => false, 'terms' => array( array( 'item_id' => 501, 'term_id' => 3 ) ) ),
	);

	$cases['malformed_author_selectors']                       = array(
		'error'                       => true,
		'error_code'                  => 'rest_invalid_author',
		'error_status'                => 400,
		'author_save_calls'           => 0,
		'profile_writes'              => 0,
		'writes'                      => 0,
		'events'                      => array(),
		'projection_census_unchanged' => true,
	);
	$cases['malformed_author_photo_selectors']                 = $cases['malformed_author_selectors'];
	$cases['canonical_malformed_photo_immutable']              = $cases['canonical_profile_immutable'] + array( 'author_save_calls' => 0 );
	$cases['malformed_author_network_selectors']               = $cases['malformed_author_selectors'];
	$cases['malformed_author_network_selectors']['error_code'] = 'rest_invalid_network_author';
	$cases['malformed_author_email_selectors']                 = $cases['malformed_author_selectors'];
	$cases['canonical_malformed_principal_immutable']          = $cases['canonical_profile_immutable'] + array( 'author_save_calls' => 0 );

	$cases['malformed_author_components'] = $cases['malformed_author_selectors'];
	$cases['malformed_author_profiles']   = $cases['malformed_author_selectors'];

	$cases['malformed_author_relation_metadata'] = array(
		'error'                       => true,
		'error_code'                  => 'rest_invalid_author',
		'error_status'                => 400,
		'item_author'                 => 'Old One',
		'author_save_calls'           => 0,
		'profile_writes'              => 0,
		'writes'                      => 0,
		'events'                      => array(),
		'projection_census_unchanged' => true,
	);
	$cases['valid_scalar_relation_metadata']     = array(
		'error'          => false,
		'item_author'    => 'Old One, Old Two, 0, 0, Fifth Person, 1.5, {"credit":["literal"]}',
		'profile_writes' => 0,
	);
	$cases['append_follows_sorted_credits']       = array(
		'error'       => false,
		'authors'     => array(
			array(
				'id'           => 1,
				'item_id'      => 501,
				'author_id'    => 1,
				'author_role'  => 'author',
				'display_name' => null,
				'sort_order'   => 0,
			),
			array(
				'id'           => 2,
				'item_id'      => 501,
				'author_id'    => 2,
				'author_role'  => 'author',
				'display_name' => null,
				'sort_order'   => 5,
			),
			array(
				'item_id'      => 501,
				'author_id'    => 3,
				'author_role'  => 'author',
				'display_name' => null,
				'sort_order'   => 6,
				'id'           => 3,
			),
		),
		'item_author' => 'Old One, Old Two, Third Person',
	);
	$cases['canonical_string_profile_immutable'] = $cases['canonical_profile_immutable'];
	foreach ( array( 'by_name_null_selector', 'by_name_zero_selector', 'by_name_string_zero_selector' ) as $scenario ) {
		$cases[ $scenario ] = $cases['by_name_prepared_before_start'];
	}

	$cases['printed_credit_projection'] = array(
		'error'                       => false,
		'item_author'                 => 'Printed, Old Two, 0, Printed, Old Two, A\\B',
		'profile_writes'              => 0,
		'projection_census_unchanged' => true,
	);
	foreach ( array( 'null', 'false', '{}', '[[]]', '[{}]', 'non_list', '[{"name":1,"display_name":null}]', '[{"name":"Name","display_name":false}]' ) as $index => $shape ) {
		$cases[ 'projection_shape_' . $index ] = array(
			'error'                       => true,
			'error_code'                  => 'rest_item_relationship_save_failed',
			'item_author'                 => 'Old One',
			'projection_census_unchanged' => true,
		);
	}
	$cases['borrowed_author_projection_failure'] = array(
		'error'                       => true,
		'error_code'                  => 'rest_item_relationship_save_failed',
		'outer_active'                => true,
		'no_outer_end'                => true,
		'projection_census_unchanged' => true,
	);
	foreach ( $cases as $scenario => $expectation ) {
		$actual = item_write_relationship_run_child( $scenario );
		foreach ( $expectation as $key => $value ) {
			item_write_relationship_assert( $value === ( $actual[ $key ] ?? null ), "{$scenario}: {$key} expected " . json_encode( $value ) . ', got ' . json_encode( $actual[ $key ] ?? null ) );
		}
		if ( ! empty( $expectation['error'] ) ) {
			item_write_relationship_assert( ! empty( $actual['error_code'] ), "{$scenario}: required database failure must return WP_Error" );
			item_write_relationship_assert( ! empty( $actual['redacted'] ), "{$scenario}: returned error must not expose SQL/database diagnostics" );
		}
	}

	$writer_source = (string) file_get_contents( dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-item-write-service.php' );
	foreach ( array( 'private function save_taxonomies(', 'private function handle_authors(', 'private function handle_collections(', 'private function run_relationship_transaction(' ) as $anchor ) {
		item_write_relationship_assert( false !== strpos( $writer_source, $anchor ), "Production source anchor {$anchor} must remain discoverable." );
	}
	item_write_relationship_assert( false !== strpos( $writer_source, "require_once dirname( __DIR__ ) . '/core/class-free-library-transaction-state.php'" ), 'Direct item-writer loads must provide the transaction-state probe.' );
	echo "Item write relationship failure regression passed.\n";
	exit( 0 );
}

define( 'ABSPATH', dirname( __DIR__ ) . DIRECTORY_SEPARATOR );
define( 'FREE_LIBRARY_PREFIX', 'free_library' );
define( 'ARRAY_A', 'ARRAY_A' );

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
function sanitize_text_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function wp_unslash( $value ) { return $value; }
function get_current_user_id() { return 7; }
function free_library_is_editor_or_admin() { return $GLOBALS['item_write_relationship']['editor'] ?? true; }

final class Item_Write_Relationship_DB {
	public $prefix = 'wp_';
	public $last_error = '';
	public $insert_id = 0;
	public $data = array();
	public $engines = array();
	public $events = array();
	public $timeline = array();
	public $active = false;
	public $owned = false;
	public $transaction_snapshot = null;
	public $savepoints = array();
	public $fail_write = '';
	public $fail_read = '';
	public $fail_query = '';
	public $probe_unknown = false;
	public $fail_rollback = false;
	public $fail_rollback_to = false;
	public $fail_commit = false;
	public $zero_delete = false;
	public $missing_author_lock = false;
	public $last_show_error = 1305;
	public $author_profile_writes = 0;

	public function __construct() {
		$this->data = array(
			'items' => array( 501 => array( 'id' => 501, 'item_author' => 'Old One' ) ),
			'authors' => array(
				1 => array( 'id' => 1, 'name' => 'Old One', 'bio' => 'canonical bio', 'photo_path' => 'canonical-photo' ),
				2 => array( 'id' => 2, 'name' => 'Old Two' ),
				3 => array( 'id' => 3, 'name' => 'Third Person' ),
				4 => array( 'id' => 4, 'name' => 'Fourth Person' ),
			),
			'term_relationships' => array(),
			'item_author_relationships' => array(),
			'collections' => array( 10 => array( 'id' => 10, 'author_id' => 99, 'bp_group_id' => 301 ) ),
			'collection_relationships' => array(),
		);
		foreach ( array( 'items', 'authors', 'terms', 'term_relationships', 'item_author_relationships', 'collections', 'collection_relationships' ) as $key ) {
			$table = 'wp_free_library_' . $key;
			$this->engines[ $table ] = 'InnoDB';
		}
	}

	public function prepare( $query, ...$args ) {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		return preg_replace_callback(
			'/%[dfsi]/',
			static function ( $placeholder_match ) use ( &$args ) {
				$value = array_shift( $args );
				if ( 'd' === substr( $placeholder_match[0], 1 ) ) {
					return (string) (int) $value;
				}
				if ( 'f' === substr( $placeholder_match[0], 1 ) ) {
					return (string) (float) $value;
				}
				if ( 'i' === substr( $placeholder_match[0], 1 ) ) {
					return '`' . str_replace( '`', '``', (string) $value ) . '`';
				}
				return "'" . addslashes( (string) $value ) . "'";
			},
			(string) $query
		);
	}

	public function suppress_errors( $suppress = null ) { static $previous = false; $old = $previous; if ( null !== $suppress ) $previous = (bool) $suppress; return $old; }

	public function query( $query ) {
		$query = trim( (string) $query );
		$this->events[] = $query;
		$this->timeline[] = $query;
		if ( isset( $GLOBALS['item_write_relationship']['timeline'] ) ) $GLOBALS['item_write_relationship']['timeline'][] = $query;
		$this->last_error = '';
		if ( $this->probe_unknown && 0 === strpos( $query, 'SAVEPOINT free_library_command_guard_' ) ) {
			$this->last_error = 'injected transaction probe failure';
			return false;
		}
		if ( preg_match( '/^SAVEPOINT `?([a-z0-9_]+)`?$/i', $query, $match ) ) {
			if ( $this->active ) $this->savepoints[ $match[1] ] = $this->snapshot();
			return 0;
		}
		if ( preg_match( '/^RELEASE SAVEPOINT `?([a-z0-9_]+)`?$/i', $query, $match ) ) {
			if ( ! $this->active || ! isset( $this->savepoints[ $match[1] ] ) ) {
				$this->last_error = 'savepoint does not exist';
				$this->last_show_error = 1305;
				return false;
			}
			unset( $this->savepoints[ $match[1] ] );
			return 0;
		}
		if ( 'START TRANSACTION' === $query ) {
			if ( 'START TRANSACTION' === $this->fail_query ) { $this->last_error = 'injected begin failure'; return false; }
			$this->active = true;
			$this->owned = true;
			$this->transaction_snapshot = $this->snapshot();
			return 0;
		}
		if ( preg_match( '/^ROLLBACK TO SAVEPOINT `?([a-z0-9_]+)`?$/i', $query, $match ) ) {
			if ( ! isset( $this->savepoints[ $match[1] ] ) ) { $this->last_error = 'savepoint missing'; return false; }
			if ( $this->fail_rollback_to ) { $this->last_error = 'injected savepoint rollback failure'; return false; }
			$this->restore( $this->savepoints[ $match[1] ] );
			return 0;
		}
		if ( 'COMMIT AND NO CHAIN NO RELEASE' === $query ) {
			if ( $this->fail_commit ) { $this->last_error = 'injected commit failure'; return false; }
			$this->active = false;
			$this->owned = false;
			$this->transaction_snapshot = null;
			$this->savepoints = array();
			return 0;
		}
		if ( 'ROLLBACK AND NO CHAIN NO RELEASE' === $query ) {
			if ( $this->fail_rollback ) { $this->last_error = 'injected rollback failure'; return false; }
			if ( null !== $this->transaction_snapshot ) $this->restore( $this->transaction_snapshot );
			$this->active = false;
			$this->owned = false;
			$this->transaction_snapshot = null;
			$this->savepoints = array();
			return 0;
		}
		if ( preg_match( '/^DELETE FROM `?wp_free_library_term_relationships`? WHERE item_id = (\d+) AND term_id IN \(SELECT term_id FROM `?wp_free_library_terms`? WHERE taxonomy = \'([^\']*)\'\)$/D', $query, $match ) ) {
			$this->events[] = 'delete:term_relationships';
			if ( 'delete:term_relationships' === $this->fail_write ) {
				$this->last_error = 'injected delete failure';
				return false;
			}
			if ( $this->zero_delete ) {
				return 0;
			}
			$term_taxonomies = array( 1 => 'type', 2 => 'type', 3 => 'type', 4 => 'type', 5 => 'topic' );
			$before          = count( $this->data['term_relationships'] );
			$this->data['term_relationships'] = array_values(
				array_filter(
					$this->data['term_relationships'],
					static function ( $row ) use ( $match, $term_taxonomies ) {
						return (int) $row['item_id'] !== (int) $match[1] || ( $term_taxonomies[ (int) $row['term_id'] ] ?? '' ) !== $match[2];
					}
				)
			);
			return $before - count( $this->data['term_relationships'] );
		}
		return 0;
	}

	public function get_var( $query ) {
		$this->last_error = '';
		if ( false !== strpos( $query, 'information_schema.TABLES' ) ) {
			preg_match( "/TABLE_NAME = '([^']+)'/", $query, $match );
			$table = $match[1] ?? '';
			$this->events[] = 'engine:' . $table;
			if ( 'engine' === $this->fail_read ) { $this->last_error = 'injected engine lookup failure'; return null; }
			return $this->engines[ $table ] ?? null;
		}
		if ( preg_match( '/SELECT id FROM `?([a-z0-9_]+)`? WHERE id = (\d+)( FOR UPDATE)?/i', $query, $match ) ) {
			$table = $this->logical_table( $match[1] );
			$id = (int) $match[2];
			if ( 'items' === $table && ! empty( $match[3] ) ) $this->events[] = 'lock:item:' . $id;
			if ( 'authors' === $table ) {
				$this->events[] = ! empty( $match[3] ) ? 'lock:author:' . $id : 'read:author:' . $id;
				if ( 'canonical_lookup' === $this->fail_read && empty( $match[3] ) ) { $this->last_error = 'injected author lookup failure'; return null; }
				if ( 'author_lock' === $this->fail_read && ! empty( $match[3] ) ) { $this->last_error = 'injected author lock failure'; return null; }
				if ( $this->missing_author_lock && ! empty( $match[3] ) ) return null;
			}
			if ( 'items' === $table && 'item_lock' === $this->fail_read && ! empty( $match[3] ) ) { $this->last_error = 'injected item lock failure'; return null; }
			return isset( $this->data[ $table ][ $id ] ) ? $id : null;
		}
		if ( preg_match( "/SELECT id FROM `?([a-z0-9_]+)`? WHERE item_id = (\d+) AND author_id = (\d+) AND author_role = '([^']*)'/i", $query, $match ) ) {
			$this->events[] = 'read:author_relation';
			if ( 'author_relation' === $this->fail_read ) { $this->last_error = 'injected relation read failure'; return null; }
			foreach ( $this->data['item_author_relationships'] as $row ) {
				if ( (int) $row['item_id'] === (int) $match[2] && (int) $row['author_id'] === (int) $match[3] && $row['author_role'] === stripslashes( $match[4] ) ) return $row['id'];
			}
			return null;
		}
		if ( preg_match( '/SELECT MAX\(sort_order\) FROM `?([a-z0-9_]+)`? WHERE item_id = (\d+)/i', $query, $match ) ) {
			$table = $this->logical_table( $match[1] );
			$max   = null;
			foreach ( $this->data[ $table ] ?? array() as $row ) {
				if ( (int) ( $row['item_id'] ?? 0 ) !== (int) $match[2] || ! isset( $row['sort_order'] ) ) continue;
				$max = null === $max ? (int) $row['sort_order'] : max( $max, (int) $row['sort_order'] );
			}
			return $max;
		}
		return null;
	}

	public function get_col( $query ) {
		$this->last_error = '';
		if ( false !== strpos( $query, 'SELECT collection_id' ) ) {
			$this->events[] = 'read:collections';
			if ( 'collection_relationships' === $this->fail_read ) {
				$this->last_error = 'injected collection relationship lookup failure';
				return array();
			}
			preg_match( '/WHERE item_id = (\d+)/', $query, $match );
			$item_id = (int) ( $match[1] ?? 0 );
			return array_values( array_map( static function ( $row ) { return (string) $row['collection_id']; }, array_filter( $this->data['collection_relationships'], static function ( $row ) use ( $item_id ) { return (int) $row['item_id'] === $item_id; } ) ) );
		}
		if ( false !== strpos( $query, 'SELECT a.name FROM' ) ) {
			$this->events[] = 'read:author_projection';
			if ( 'author_projection' === $this->fail_read ) {
				$this->last_error = 'injected author projection read failure';
				return array();
			}
			preg_match( '/WHERE r.item_id = (\d+)/', $query, $match );
			$item_id = (int) ( $match[1] ?? 0 );
			$relations = array_values( array_filter( $this->data['item_author_relationships'], static function ( $row ) use ( $item_id ) { return (int) $row['item_id'] === $item_id; } ) );
			usort( $relations, static function ( $a, $b ) { return (int) $a['id'] <=> (int) $b['id']; } );
			return array_values( array_map( function ( $row ) { return (string) ( $this->data['authors'][ (int) $row['author_id'] ]['name'] ?? '' ); }, $relations ) );
		}
		return array();
	}

	/**
	 * Finite joined-read shape override.
	 *
	 * @var string
	 */
	public $projection_shape = 'valid';
	/**
	 * Return ordered raw canonical author and printed-credit fields.
	 *
	 * @param string $query Joined projection SQL.
	 * @return mixed Raw joined rows or an injected malformed result.
	 */
	public function get_results( $query ) {
		$this->last_error = '';
		if ( str_contains( $query, 'SELECT id, author_id, bp_group_id FROM' ) ) {
			$this->events[] = 'read:collection-locks';
			if ( 'collection' === $this->fail_read ) {
				$this->last_error = 'injected collection lookup failure';
				return array();
			}
			preg_match( '/WHERE id IN \(([^)]+)\)/', $query, $match );
			$rows = array();
			foreach ( array_map( 'intval', explode( ',', $match[1] ) ) as $id ) {
				if ( isset( $this->data['collections'][ $id ] ) ) {
					$rows[] = (object) $this->data['collections'][ $id ];
				}
			}
			return $rows;
		}
		$this->events[]   = 'read:author_projection';
		if ( 'author_projection' === $this->fail_read ) {
			$this->last_error = 'injected author projection read failure';
			return array();
		}
		if ( 'non_list' === $this->projection_shape ) {
			return array(
				1 => (object) array(
					'name'         => 'Name',
					'display_name' => null,
				),
			);
		}
		if ( 'valid' !== $this->projection_shape ) {
			return json_decode( $this->projection_shape );
		}
		preg_match( '/WHERE r.item_id = (\d+)/', $query, $match );
		$relations = array_values(
			array_filter(
				$this->data['item_author_relationships'],
				static function ( $row ) use ( $match ) {
					return (int) $row['item_id'] === (int) $match[1];
				}
			)
		);
		usort(
			$relations,
			static function ( $a, $b ) use ( $query ) {
				$order = str_contains( $query, 'r.sort_order ASC' ) ? ( (int) ( $a['sort_order'] ?? 0 ) <=> (int) ( $b['sort_order'] ?? 0 ) ) : 0;
				return 0 !== $order ? $order : ( (int) $a['id'] <=> (int) $b['id'] );
			}
		);
		return array_map(
			function ( $row ) {
				return (object) array(
					'name'         => $this->data['authors'][ $row['author_id'] ]['name'],
					'display_name' => $row['display_name'],
				);
			},
			$relations
		);
	}

	public function get_row( $query, $output = null ) {
		$this->last_error = '';
		if ( 'SHOW ERRORS LIMIT 1' === $query ) return array( 'Code' => $this->last_show_error );
		if ( preg_match( '/SELECT author_id, bp_group_id FROM ([a-z0-9_]+) WHERE id = (\d+)/i', $query, $match ) ) {
			$this->events[] = 'read:collection:' . (int) $match[2];
			if ( 'collection' === $this->fail_read ) { $this->last_error = 'injected collection lookup failure'; return null; }
			$row = $this->data['collections'][ (int) $match[2] ] ?? null;
			return is_array( $row ) ? (object) $row : null;
		}
		return null;
	}

	public function delete( $table, $where, $formats = array() ) {
		unset( $formats );
		$this->last_error = '';
		$logical = $this->logical_table( $table );
		$operation = 'delete:' . $logical;
		$this->events[] = $operation;
		if ( $operation === $this->fail_write ) { $this->last_error = 'injected delete failure'; return false; }
		if ( $this->zero_delete ) return 0;
		$before = count( $this->data[ $logical ] );
		$this->data[ $logical ] = array_values( array_filter( $this->data[ $logical ], static function ( $row ) use ( $where ) {
			foreach ( $where as $key => $value ) if ( ! array_key_exists( $key, $row ) || (string) $row[ $key ] !== (string) $value ) return true;
			return false;
		} ) );
		return $before - count( $this->data[ $logical ] );
	}

	public function insert( $table, $data, $formats = array() ) {
		unset( $formats );
		$this->last_error = '';
		$logical = $this->logical_table( $table );
		$identity = isset( $data['term_id'] ) ? (string) $data['term_id'] : ( isset( $data['author_id'] ) ? (string) $data['author_id'] : ( isset( $data['collection_id'] ) ? (string) $data['collection_id'] : 'row' ) );
		$operation = 'insert:' . $logical . ':' . $identity;
		$this->events[] = $operation;
		if ( $operation === $this->fail_write || 'insert:' . $logical === $this->fail_write ) { $this->last_error = 'injected insert failure'; return false; }
		if ( 'item_author_relationships' === $logical ) {
			$data['id'] = $this->next_id( $logical );
			$this->insert_id = $data['id'];
		} elseif ( 'collection_relationships' === $logical ) {
			$data['id'] = $this->next_id( $logical );
		}
		$this->data[ $logical ][] = $data;
		return 1;
	}

	public function update( $table, $data, $where, $formats = array() ) {
		unset( $formats );
		$this->last_error = '';
		$logical = $this->logical_table( $table );
		$operation = 'update:' . $logical;
		$this->events[] = $operation;
		if ( $operation === $this->fail_write ) { $this->last_error = 'injected update failure'; return false; }
		if ( 'authors' === $logical ) $this->author_profile_writes++;
		$updated = 0;
		if ( 'items' === $logical ) {
			$id = (int) ( $where['id'] ?? 0 );
			if ( isset( $this->data['items'][ $id ] ) ) { $this->data['items'][ $id ] = array_merge( $this->data['items'][ $id ], $data ); $updated = 1; }
		} else {
			foreach ( $this->data[ $logical ] as &$row ) {
				$matches = true;
				foreach ( $where as $key => $value ) if ( ! isset( $row[ $key ] ) || (string) $row[ $key ] !== (string) $value ) $matches = false;
				if ( $matches ) { $row = array_merge( $row, $data ); $updated++; }
			}
			unset( $row );
		}
		return $updated;
	}

	public function seed_author( int $author_id, string $name ): void { $this->data['authors'][ $author_id ] = array( 'id' => $author_id, 'name' => $name ); }
	public function seed_author_relation( array $row ): void { $this->data['item_author_relationships'][] = $row; }
	public function snapshot(): array { return unserialize( serialize( $this->data ) ); }
	public function restore( array $snapshot ): void { $this->data = unserialize( serialize( $snapshot ) ); }
	public function begin_outer(): void { $this->active = true; $this->owned = false; $this->transaction_snapshot = $this->snapshot(); }
	private function next_id( string $logical ): int { $ids = array_map( static function ( $row ) { return (int) ( $row['id'] ?? 0 ); }, $this->data[ $logical ] ); return $ids ? max( $ids ) + 1 : 1; }
	private function logical_table( string $table ): string { return preg_replace( '/^wp_free_library_/', '', $table ); }
}

$GLOBALS['wpdb'] = new Item_Write_Relationship_DB();

final class Free_Library_Author_Service {
	/** Nobody in these cases shares a name or is known by another. */
	public function resolve_name( string $name, int $network_user_id = 0, bool $oldest = false ) {
		return array( 'id' => 0, 'alias' => false );
	}

	public function save_author_details( $data ) {
		global $wpdb;
		$GLOBALS['item_write_relationship']['timeline'][] = 'author_prepare';
		$GLOBALS['item_write_relationship']['author_save_calls']++;
		$GLOBALS['item_write_relationship']['author_save_inputs'][] = $data;
		$result = $GLOBALS['item_write_relationship']['author_save_result'];
		if ( false === $result || $result instanceof WP_Error ) return $result;
		if ( 'throw' === $result ) throw new RuntimeException( 'injected database path and query details' );
		if ( null !== $result ) return $result;
		$id = 20;
		$wpdb->seed_author( $id, (string) ( $data['name'] ?? 'Prepared Person' ) );
		return array( 'id' => $id, 'slug' => 'prepared-person' );
	}
}

require_once dirname( __DIR__ ) . '/free-library/includes/class-free-library-database.php';
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-item-write-service.php';

$scenario = (string) ( $argv[2] ?? '' );
$db = $GLOBALS['wpdb'];
$initial_author_relations = array();
$initial_term_relations = array( array( 'item_id' => 501, 'term_id' => 1 ), array( 'item_id' => 501, 'term_id' => 2 ) );
$db->data['term_relationships'] = $initial_term_relations;
$item_id = 501;
$method_name = 'save_taxonomies';
$method_args = array( $item_id, array( 'type' => array( 3 ) ) );
$GLOBALS['item_write_relationship'] = array( 'timeline' => array(), 'author_save_calls' => 0, 'author_save_result' => null );


if ( 'valid_scalar_relation_metadata' === $scenario ) {
	$db->seed_author( 5, 'Fifth Person' );
	$method_name = 'handle_authors';
	$method_args = array(
		501,
		array(
			'authors' => array(
				array( 'author_id' => 1 ),
				array(
					'author_id'    => 2,
					'role'         => null,
					'display_name' => null,
				),
				array(
					'author_id'    => 3,
					'role'         => ' EDITOR ',
					'display_name' => '0',
				),
				array(
					'author_id'    => 4,
					'role'         => 'EDITOR',
					'display_name' => 0,
				),
				array(
					'author_id'    => 5,
					'role'         => false,
					'display_name' => false,
				),
				array(
					'author_id'    => 5,
					'role'         => 'translator',
					'display_name' => 1.5,
				),
				array(
					'author_id'    => 3,
					'role'         => 'translator',
					'display_name' => '{"credit":["literal"]}',
				),
			),
		),
	);
} elseif ( 'malformed_author_relation_metadata' === $scenario ) {
	$method_name = 'handle_authors';
	$method_args = array( 501, array( 'authors' => array() ) );
} elseif ( 'printed_credit_projection' === $scenario ) {
	$db->data['authors'][4]['name'] = '<b></b>';
	foreach ( array( array( 9, 1, 'author', 'Printed', 0 ), array( 2, 2, 'editor', '', 1 ), array( 3, 3, 'author', '0', 1 ), array( 4, 4, 'author', null, 2 ), array( 5, 1, 'editor', 'Printed', 3 ), array( 6, 2, 'translator', '   ', 4 ), array( 7, 3, 'translator', 'A\\B', 5 ) ) as $credit ) {
		$db->data['item_author_relationships'][] = array(
			'id'           => $credit[0],
			'item_id'      => 501,
			'author_id'    => $credit[1],
			'author_role'  => $credit[2],
			'display_name' => $credit[3],
			'sort_order'   => $credit[4],
		);
	}
	$method_name = 'handle_authors';
	$method_args = array( 501, array( 'append_authors' => true ) );
} elseif ( str_starts_with( $scenario, 'projection_shape_' ) ) {
	$shapes               = array( 'null', 'false', '{}', '[[]]', '[{}]', 'non_list', '[{"name":1,"display_name":null}]', '[{"name":"Name","display_name":false}]' );
	$db->projection_shape = $shapes[ (int) substr( $scenario, strlen( 'projection_shape_' ) ) ];
	$method_name          = 'handle_authors';
	$method_args          = array( 501, array( 'authors' => array( array( 'author_id' => 3 ) ) ) );
} elseif ( 'borrowed_author_projection_failure' === $scenario ) {
	$db->begin_outer();
	$db->fail_read = 'author_projection';
	$method_name   = 'handle_authors';
	$method_args   = array( 501, array( 'authors' => array( array( 'author_id' => 3 ) ) ) );
}
switch ( $scenario ) {
	case 'valid_scalar_relation_metadata':
	case 'malformed_author_relation_metadata':
	case 'printed_credit_projection':
	case 'borrowed_author_projection_failure':
	case 'projection_shape_0':
	case 'projection_shape_1':
	case 'projection_shape_2':
	case 'projection_shape_3':
	case 'projection_shape_4':
	case 'projection_shape_5':
	case 'projection_shape_6':
	case 'projection_shape_7':
		break;
	case 'taxonomy_delete_failure':
		$db->fail_write = 'delete:term_relationships';
		break;
	case 'taxonomy_partial_insert':
		$db->fail_write = 'insert:term_relationships:4';
		$method_args = array( 501, array( 'type' => array( 3, 4, 5 ) ) );
		break;
	case 'taxonomy_duplicates':
		$db->data['term_relationships'] = array();
		$method_args = array( 501, array( 'type' => array( 3, 3, '-1', '4' ), 'topic' => array( 4, 5 ) ) );
		break;
	case 'author_delete_failure':
		$db->data['term_relationships'] = array();
		$db->data['items'][501]['item_author'] = 'Old One, Old Two';
		$db->seed_author_relation( array( 'id' => 1, 'item_id' => 501, 'author_id' => 1, 'author_role' => 'author', 'display_name' => 'Old One' ) );
		$db->seed_author_relation( array( 'id' => 2, 'item_id' => 501, 'author_id' => 2, 'author_role' => 'editor', 'display_name' => 'Old Two' ) );
		$db->fail_write = 'delete:item_author_relationships';
		$method_name = 'handle_authors';
		$method_args = array( 501, array( 'authors' => array( array( 'author_id' => 3, 'role' => 'author' ) ) ) );
		break;
	case 'author_partial_insert':
		$db->data['term_relationships'] = array();
		$db->seed_author_relation( array( 'id' => 1, 'item_id' => 501, 'author_id' => 1, 'author_role' => 'author', 'display_name' => null ) );
		$db->fail_write = 'insert:item_author_relationships:4';
		$method_name = 'handle_authors';
		$method_args = array( 501, array( 'authors' => array( array( 'author_id' => 3 ), array( 'author_id' => 4 ) ) ) );
		break;
	case 'append_follows_sorted_credits':
		$db->data['term_relationships'] = array();
		$db->seed_author_relation( array( 'id' => 1, 'item_id' => 501, 'author_id' => 1, 'author_role' => 'author', 'display_name' => null, 'sort_order' => 0 ) );
		$db->seed_author_relation( array( 'id' => 2, 'item_id' => 501, 'author_id' => 2, 'author_role' => 'author', 'display_name' => null, 'sort_order' => 5 ) );
		$method_name = 'handle_authors';
		$method_args = array( 501, array( 'authors' => array( array( 'author_id' => 3 ) ), 'append_authors' => true ) );
		break;
	case 'author_update_failure':
		$db->data['term_relationships'] = array();
		$db->seed_author_relation( array( 'id' => 1, 'item_id' => 501, 'author_id' => 1, 'author_role' => 'author', 'display_name' => 'Old One' ) );
		$db->fail_write = 'update:item_author_relationships';
		$method_name = 'handle_authors';
		$method_args = array( 501, array( 'authors' => array( array( 'author_id' => 1, 'role' => 'author', 'display_name' => 'New One' ) ), 'append_authors' => true ) );
		break;
	case 'author_relation_read_failure':
		$db->data['term_relationships'] = array();
		$db->fail_read = 'author_relation';
		$method_name = 'handle_authors';
		$method_args = array( 501, array( 'authors' => array( array( 'author_id' => 3 ) ), 'append_authors' => true ) );
		break;
	case 'author_projection_read_failure':
		$db->data['term_relationships'] = array();
		$db->fail_read = 'author_projection';
		$method_name = 'handle_authors';
		$method_args = array( 501, array( 'authors' => array( array( 'author_id' => 3 ) ) ) );
		break;
	case 'author_projection_write_failure':
		$db->data['term_relationships'] = array();
		$db->fail_write = 'update:items';
		$method_name = 'handle_authors';
		$method_args = array( 501, array( 'authors' => array( array( 'author_id' => 3 ) ) ) );
		break;
	case 'canonical_profile_immutable':
	case 'canonical_string_profile_immutable':
	case 'canonical_malformed_photo_immutable':
	case 'canonical_malformed_principal_immutable':
		$db->data['term_relationships'] = array();
		$method_name = 'handle_authors';
		$method_args = array( 501, array( 'authors' => array( array( 'author_id' => 1, 'name' => 'Tampered Name', 'bio' => 'Tampered Bio', 'photo_id' => 999, 'role' => 'author', 'display_name' => 'Alias' ) ) ) );
		if ( 'canonical_string_profile_immutable' === $scenario ) {
			$method_args[1]['authors'][0]['author_id'] = '1';
		}
		if ( 'canonical_malformed_photo_immutable' === $scenario ) {
			$method_args[1]['authors'][0]['photo_id'] = new stdClass();
		}
		if ( 'canonical_malformed_principal_immutable' === $scenario ) {
			$method_args[1]['authors'][0]['network_user_id'] = array();
			$method_args[1]['authors'][0]['user_email']      = new stdClass();
			foreach ( array( 'entity_type', 'name', 'slug', 'type', 'date_of_birth', 'date_of_death', 'bio', 'is_structured', 'override_bio', 'override_photo', 'photo_path' ) as $field ) {
				$method_args[1]['authors'][0][ $field ] = new stdClass();
			}
			foreach ( array( 'honorific_prefix', 'first_name', 'middle_name', 'last_name_prefix', 'last_name', 'honorific_suffix' ) as $field ) {
				$method_args[1]['authors'][0][ $field ] = new stdClass();
			}
		}

		break;
	case 'malformed_author_selectors':
	case 'malformed_author_photo_selectors':
	case 'malformed_author_network_selectors':
	case 'malformed_author_email_selectors':
	case 'malformed_author_components':
	case 'malformed_author_profiles':
		$method_name = 'handle_authors';
		$method_args = array( 501, array( 'authors' => array() ) );
		break;
	case 'by_name_null_selector':
	case 'by_name_zero_selector':
	case 'by_name_string_zero_selector':
	case 'by_name_prepared_before_start':
		$db->data['term_relationships'] = array();
		$method_name = 'handle_authors';
		$method_args = array( 501, array( 'authors' => array( array( 'name' => 'Prepared Person', 'role' => ' EDITOR ', 'display_name' => ' A. Name ' ) ) ) );
		if ( 'by_name_prepared_before_start' !== $scenario ) {
			$selectors                                 = array(
				'by_name_null_selector'        => null,
				'by_name_zero_selector'        => 0,
				'by_name_string_zero_selector' => '0',
			);
			$method_args[1]['authors'][0]['author_id'] = $selectors[ $scenario ];
			foreach ( array( 'entity_type', 'slug', 'date_of_birth', 'date_of_death', 'bio', 'is_structured', 'override_bio', 'override_photo', 'photo_path' ) as $field ) {
				$method_args[1]['authors'][0][ $field ] = null;
			}
		}
		break;
	case 'by_name_bad_result':
		$db->data['term_relationships'] = array();
		$GLOBALS['item_write_relationship']['author_save_result'] = false;
		$method_name = 'handle_authors';
		$method_args = array( 501, array( 'authors' => array( array( 'name' => 'Prepared Person' ) ) ) );
		break;
	case 'by_name_malformed_result':
		$db->data['term_relationships'] = array();
		$GLOBALS['item_write_relationship']['author_save_result'] = array( 'missing_id' => 20 );
		$method_name = 'handle_authors';
		$method_args = array( 501, array( 'authors' => array( array( 'name' => 'Prepared Person' ) ) ) );
		break;
	case 'by_name_nonpositive_result':
		$db->data['term_relationships'] = array();
		$GLOBALS['item_write_relationship']['author_save_result'] = array( 'id' => 0 );
		$method_name = 'handle_authors';
		$method_args = array( 501, array( 'authors' => array( array( 'name' => 'Prepared Person' ) ) ) );
		break;
	case 'by_name_overflow_result':
		$db->data['term_relationships']                           = array();
		$GLOBALS['item_write_relationship']['author_save_result'] = array( 'id' => (string) PHP_INT_MAX . '0' );
		$method_name = 'handle_authors';
		$method_args = array( 501, array( 'authors' => array( array( 'name' => 'Prepared Person' ) ) ) );
		break;
	case 'by_name_preparation_throws':
		$db->data['term_relationships'] = array();
		$GLOBALS['item_write_relationship']['author_save_result'] = 'throw';
		$method_name = 'handle_authors';
		$method_args = array( 501, array( 'authors' => array( array( 'name' => 'Prepared Person' ) ) ) );
		break;
	case 'author_disappeared_before_lock':
		$db->data['term_relationships'] = array();
		$db->missing_author_lock = true;
		$method_name = 'handle_authors';
		$method_args = array( 501, array( 'authors' => array( array( 'author_id' => 3 ) ) ) );
		break;
	case 'unknown_transaction_state':
		$db->probe_unknown = true;
		break;
	case 'engine_probe_failure':
		$db->fail_read = 'engine';
		break;
	case 'nontransactional_table':
		$db->engines['wp_free_library_term_relationships'] = 'MyISAM';
		break;
	case 'transaction_begin_failure':
		$db->fail_query = 'START TRANSACTION';
		break;
	case 'transaction_commit_failure':
		$db->fail_commit = true;
		break;
	case 'transaction_rollback_failure':
		$db->fail_write = 'insert:term_relationships:4';
		$db->fail_rollback = true;
		$method_args = array( 501, array( 'type' => array( 3, 4 ) ) );
		break;
	case 'joined_transaction_success':
		$db->data['term_relationships'] = array();
		$db->begin_outer();
		break;
	case 'joined_transaction_error':
		$db->fail_write = 'insert:term_relationships:4';
		$db->begin_outer();
		$method_args = array( 501, array( 'type' => array( 3, 4 ) ) );
		break;
	case 'joined_rollback_failure':
		$db->fail_write = 'insert:term_relationships:4';
		$db->fail_rollback_to = true;
		$db->begin_outer();
		$method_args = array( 501, array( 'type' => array( 3, 4 ) ) );
		break;
	case 'item_lock_missing':
		$item_id = 999;
		$method_args = array( 999, array( 'type' => array( 3 ) ) );
		break;
	case 'zero_affected_delete':
		$db->data['term_relationships'] = array();
		$method_args = array( 501, array( 'type' => array( 3 ) ) );
		break;
	default:
		fwrite( STDERR, "Unknown scenario.\n" );
	exit( 2 );
}

if ( 'zero_affected_delete' === $scenario ) $db->zero_delete = true;
$before          = $db->snapshot();
$reflection      = new ReflectionClass( 'Free_Library_Item_Write_Service' );
$writer          = $reflection->newInstanceWithoutConstructor();
$method          = $reflection->getMethod( $method_name );
$argument_sets   = array( $method_args );
$selector_fields = array(
	'malformed_author_selectors'         => 'author_id',
	'malformed_author_photo_selectors'   => 'photo_id',
	'malformed_author_network_selectors' => 'network_user_id',
	'malformed_author_email_selectors'   => 'user_email',
);
if ( isset( $selector_fields[ $scenario ] ) ) {
	$selector_field          = $selector_fields[ $scenario ];
	$invalid_selector_values = array(
		'author_id'       => array( true, false, 3.0, 0.0, '', ' ', '+3', '03', '00', '3bad', -1, array(), new stdClass(), (string) PHP_INT_MAX . '0' ),
		'photo_id'        => array( true, false, 61.0, 0.0, -2, '', ' ', '+61', '061', '00', '61attachment', array(), new stdClass(), (string) PHP_INT_MAX . '0' ),
		'network_user_id' => array( true, false, 17.0, 0.0, -1, '', ' ', '+17', '017', '00', '17principal', array(), new stdClass(), (string) PHP_INT_MAX . '0' ),
		'user_email'      => array( true, false, 17, 17.0, array(), new stdClass() ),
	);
	$argument_sets           = array();
	foreach ( $invalid_selector_values[ $selector_field ] as $invalid_selector ) {
		$late_author                    = array(
			'name'            => 'Late malformed selector',
			'network_user_id' => 17,
			'user_email'      => '17',
		);
		$late_author[ $selector_field ] = $invalid_selector;
		$argument_sets[]                = array(
			501,
			array(
				'authors' => array(
					array( 'name' => 'Earlier by-name profile' ),
					$late_author,
				),
			),
		);
	}
}

if ( 'malformed_author_selectors' === $scenario ) {
	foreach ( array(
		array(
			'author_id' => 0,
			'name'      => '',
		),
		array(
			'is_structured' => true,
			'entity_type'   => 'person',
			'first_name'    => ' ',
			'last_name'     => '',
		),
	) as $late_identity ) {
		$argument_sets[] = array(
			501,
			array(
				'title'   => 'Late identity admission',
				'authors' => array( array( 'name' => 'Earlier by-name profile' ), $late_identity ),
			),
		);
	}
}
if ( 'by_name_prepared_before_start' === $scenario ) {
	$argument_sets[] = array(
		501,
		array(
			'authors' => array(
				array(
					'name'         => '0',
					'role'         => ' EDITOR ',
					'display_name' => ' A. Name ',
					'bio'          => 'Member profile stripped',
				),
			),
		),
	);
	$argument_sets[] = array(
		501,
		array(
			'authors' => array(
				array(
					'is_structured' => true,
					'entity_type'   => 'person',
					'first_name'    => 'Exact',
					'last_name'     => 'Structured',
					'bio'           => 'Editor profile retained',
					'role'          => ' EDITOR ',
					'display_name'  => ' A. Name ',
				),
			),
		),
	);
}

if ( 'malformed_author_components' === $scenario ) {
	$argument_sets = array();
	foreach ( array( 'honorific_prefix', 'first_name', 'middle_name', 'last_name_prefix', 'last_name', 'honorific_suffix' ) as $field ) {
		foreach ( array( array(), new stdClass() ) as $invalid_component ) {
			$argument_sets[] = array(
				501,
				array(
					'authors' => array(
						array( 'name' => 'Earlier by-name profile' ),
						array(
							'name' => 'Late invalid component',
							$field => $invalid_component,
						),
					),
				),
			);
		}
	}
}

if ( 'malformed_author_profiles' === $scenario ) {
	$argument_sets = array();
	foreach (
		array(
			'photo_path'    => false,
			'is_structured' => array(),
			'override_bio'  => 0.5,
			'entity_type'   => array(),
			'bio'           => array(),
		) as $field => $invalid_value
	) {
		$argument_sets[] = array(
			501,
			array(
				'title'   => 'Profile admission control',
				'authors' => array(
					array( 'name' => 'Earlier by-name profile' ),
					array(
						'name' => 'Late invalid profile',
						$field => $invalid_value,
					),
				),
			),
		);
	}
}

if ( 'malformed_author_relation_metadata' === $scenario ) {
	$argument_sets                    = array();
	$invalid_relation_metadata_values = array(
		array(),
		array( 'unexpected' ),
		new stdClass(),
		(object) array( 'unexpected' => true ),
	);
	foreach ( array( 'role', 'display_name' ) as $metadata_field ) {
		foreach ( $invalid_relation_metadata_values as $invalid_value ) {
			$argument_sets[] = array(
				501,
				array(
					'authors' => array(
						array( 'name' => 'Earlier by-name profile' ),
						array(
							'author_id'     => 1,
							$metadata_field => $invalid_value,
						),
					),
				),
			);
		}
	}
}
try {
	foreach ( $argument_sets as $arguments ) {
		$late_identity     = 'malformed_author_selectors' === $scenario && ( ! array_key_exists( 'author_id', $arguments[1]['authors'][1] ) || in_array( $arguments[1]['authors'][1]['author_id'], array( null, 0, '0' ), true ) );
		$save_calls_before = $GLOBALS['item_write_relationship']['author_save_calls'];
		if ( 'by_name_prepared_before_start' === $scenario ) {
			$GLOBALS['item_write_relationship']['editor'] = '0' !== ( $arguments[1]['authors'][0]['name'] ?? null );
		}
		$entrypoints = ( 'malformed_author_profiles' === $scenario || $late_identity ) ? array( 'validate_item_payload', 'save_item_logic', 'handle_authors' ) : array( $method_name );
		foreach ( $entrypoints as $entrypoint ) {
			$entrypoint_arguments = 'validate_item_payload' === $entrypoint ? array( $arguments[1] ) : ( 'save_item_logic' === $entrypoint ? array( $arguments[1] ) : $arguments );
			$result               = $reflection->getMethod( $entrypoint )->invokeArgs( $writer, $entrypoint_arguments );
			if ( $late_identity ) {
				item_write_relationship_assert( $result instanceof WP_Error && 'rest_invalid_author' === $result->get_error_code() && 'A by-name author requires a nonempty name or structured person identity.' === $result->get_error_message() && 400 === $result->get_error_data()['status'] && 'authors[1].name' === $result->get_error_data()['field_path'], 'Every author entrypoint rejects a late empty identity with the established address.' );
				item_write_relationship_assert( $before === $db->snapshot() && array() === $db->events && array() === $GLOBALS['item_write_relationship']['timeline'] && 0 === $GLOBALS['item_write_relationship']['author_save_calls'], 'Late invalid identity prevents earlier by-name profile preparation and all effects.' );
			}
			if ( 'malformed_author_profiles' === $scenario ) {
				$late_row           = $arguments[1]['authors'][1];
				$field              = array_values( array_diff( array_keys( $late_row ), array( 'name' ) ) )[0];
				$profile_field_path = 'authors[1].' . $field;
				$code               = 'photo_path' === $field ? 'rest_author_photo_path_invalid' : 'rest_invalid_author';
				$message            = 'photo_path' === $field ? 'Select a Media Library attachment to change the author photo.' : 'Provide one value per author field.';
				$expected_data      = array(
					'status'       => 400,
					'field'        => $profile_field_path,
					'field_path'   => $profile_field_path,
					'index'        => 1,
					'author_index' => 1,
				);
				item_write_relationship_assert( $result instanceof WP_Error && $code === $result->get_error_code() && $message === $result->get_error_message() && $expected_data === $result->get_error_data(), 'Every author-input entrypoint returns the exact addressed profile error.' );
				item_write_relationship_assert( $before === $db->snapshot() && array() === $db->events && array() === $GLOBALS['item_write_relationship']['timeline'] && 0 === $GLOBALS['item_write_relationship']['author_save_calls'], 'Profile admission precedes item, taxonomy, author, relationship and provider effects.' );
			}
		}

		if ( 'by_name_prepared_before_start' === $scenario ) {
			$original_row     = $arguments[1]['authors'][0];
			$expected_profile = '0' === ( $original_row['name'] ?? null ) ? array( 'name' => '0' ) : $original_row;
			item_write_relationship_assert( true === $result && $save_calls_before + 1 === $GLOBALS['item_write_relationship']['author_save_calls'] && end( $GLOBALS['item_write_relationship']['author_save_inputs'] ) === $expected_profile, 'Every admitted plain-zero or structured-only row resolves exactly once; member profile payload is reduced and editor payload is preserved.' );
		}
		if ( isset( $selector_fields[ $scenario ] ) ) {
			$selector_messages = array(
				'author_id'       => 'A valid author identity is required.',
				'photo_id'        => 'Select a valid photo attachment.',
				'network_user_id' => 'Select a valid linked user.',
				'user_email'      => 'Provide one email address.',
			);
			$expected_message  = $late_identity ? 'A by-name author requires a nonempty name or structured person identity.' : $selector_messages[ $selector_field ];
			$expected_code     = 'network_user_id' === $selector_field ? 'rest_invalid_network_author' : 'rest_invalid_author';
			$expected_field    = 'authors[1].' . ( $late_identity ? 'name' : $selector_field );
			item_write_relationship_assert( $result instanceof WP_Error && $expected_code === $result->get_error_code() && $expected_message === $result->get_error_message() && 400 === $result->get_error_data()['status'] && $expected_field === $result->get_error_data()['field'] && 1 === $result->get_error_data()['index'], 'A later malformed selector returns its exact addressed admission failure.' );
			item_write_relationship_assert( $before === $db->snapshot() && array() === $db->events && array() === $GLOBALS['item_write_relationship']['timeline'] && 0 === $GLOBALS['item_write_relationship']['author_save_calls'], 'Complete author preflight preserves every row and fences earlier by-name preparation, queries and effects.' );
		}

		if ( 'malformed_author_components' === $scenario ) {
			$late_row = $arguments[1]['authors'][1];
			$field    = array_values( array_diff( array_keys( $late_row ), array( 'name' ) ) )[0];
			item_write_relationship_assert( $result instanceof WP_Error && 'rest_invalid_author' === $result->get_error_code() && 'Provide one value per name component.' === $result->get_error_message() && 400 === $result->get_error_data()['status'] && 'authors[1].' . $field === $result->get_error_data()['field'] && 1 === $result->get_error_data()['index'], 'Late nonscalar name components return their exact addressed error.' );
			item_write_relationship_assert( $before === $db->snapshot() && array() === $db->events && 0 === $GLOBALS['item_write_relationship']['author_save_calls'] && array() === $GLOBALS['item_write_relationship']['timeline'], 'Component shape preflight precedes earlier profile creation and every relationship effect.' );
		}

		if ( 'malformed_author_relation_metadata' === $scenario ) {
			$author_row = $arguments[1]['authors'][1];
			$field      = array_key_exists( 'role', $author_row ) ? 'role' : 'display_name';
			$message    = 'role' === $field ? 'Provide one role per author entry.' : 'Provide one printed credit per author entry.';
			$error_data = $result instanceof WP_Error ? $result->get_error_data() : array();
			$field_path = 'authors[1].' . $field;
			item_write_relationship_assert(
				$result instanceof WP_Error
					&& 'rest_invalid_author' === $result->get_error_code()
					&& $message === $result->get_error_message()
					&& is_array( $error_data )
					&& array(
						'status'       => 400,
						'field'        => $field_path,
						'field_path'   => $field_path,
						'index'        => 1,
						'author_index' => 1,
					) === $error_data,
				'A later nonscalar relation value returns its exact addressed admission failure.'
			);
			item_write_relationship_assert(
				$before === $db->snapshot()
					&& array() === $db->events
					&& array() === $GLOBALS['item_write_relationship']['timeline']
					&& 0 === $GLOBALS['item_write_relationship']['author_save_calls'],
				'Complete relation-metadata preflight fences earlier profile creation, canonical lookup and relationship effects.'
			);
		}
	}
} catch ( Throwable $exception ) {
	fwrite( STDERR, "Unexpected exception escaped the relationship operation.\n" );
	exit( 1 );
}
$is_error = is_wp_error( $result );
$actual_terms = array_values( array_filter( $db->data['term_relationships'], static function ( $row ) { return (int) $row['item_id'] === 501; } ) );
$actual_author_relations = array_values( array_filter( $db->data['item_author_relationships'], static function ( $row ) { return (int) $row['item_id'] === 501; } ) );
$actual_collection_relations = array_values( array_filter( $db->data['collection_relationships'], static function ( $row ) { return (int) $row['item_id'] === 501; } ) );
$transaction_queries = array_values( array_filter( $db->events, static function ( $event ) { return 0 === strpos( $event, 'SAVEPOINT ' ) || 0 === strpos( $event, 'RELEASE SAVEPOINT ' ) || 0 === strpos( $event, 'ROLLBACK TO SAVEPOINT ' ) || 0 === strpos( $event, 'START TRANSACTION' ) || 0 === strpos( $event, 'COMMIT' ) || 0 === strpos( $event, 'ROLLBACK' ); } ) );
$write_count = count( array_filter( $db->events, static function ( $event ) { return 0 === strpos( $event, 'delete:' ) || 0 === strpos( $event, 'insert:' ) || 0 === strpos( $event, 'update:' ); } ) );
$error_message = $is_error ? $result->get_error_message() : '';
$error_data = $is_error ? $result->get_error_data() : array();
$timeline = $GLOBALS['item_write_relationship']['timeline'];

if ( 'valid_scalar_relation_metadata' === $scenario ) {
	$expected_author_relation_metadata = array(
		array(
			'author_id'    => 1,
			'role'         => 'author',
			'display_name' => null,
		),
		array(
			'author_id'    => 2,
			'role'         => 'author',
			'display_name' => null,
		),
		array(
			'author_id'    => 3,
			'role'         => 'editor',
			'display_name' => '0',
		),
		array(
			'author_id'    => 4,
			'role'         => 'editor',
			'display_name' => '0',
		),
		array(
			'author_id'    => 5,
			'role'         => '',
			'display_name' => '',
		),
		array(
			'author_id'    => 5,
			'role'         => 'translator',
			'display_name' => '1.5',
		),
		array(
			'author_id'    => 3,
			'role'         => 'translator',
			'display_name' => '{"credit":["literal"]}',
		),
	);
	$actual_author_relation_metadata   = array_map(
		static function ( $row ) {
			return array(
				'author_id'    => $row['author_id'],
				'role'         => $row['author_role'],
				'display_name' => $row['display_name'],
			);
		},
		$actual_author_relations
	);
	item_write_relationship_assert(
		true === $result
			&& $expected_author_relation_metadata === $actual_author_relation_metadata
			&& 'Old One, Old Two, 0, 0, Fifth Person, 1.5, {"credit":["literal"]}' === $db->data['items'][501]['item_author']
			&& $before['authors'] === $db->data['authors']
			&& 0 === $db->author_profile_writes,
		'Valid scalar metadata retains defaults and normalization, projects literal credits, and does not mutate canonical profiles.'
	);
}

echo json_encode( array(
	'scenario' => $scenario,
	'error' => $is_error,
	'error_code' => $is_error ? $result->get_error_code() : '',
	'error_status' => is_array( $error_data ) ? ( $error_data['status'] ?? null ) : null,
	'redacted' => $is_error && false === strpos( $error_message, 'injected' ) && false === strpos( $error_message, 'wp_free_library_' ) && false === strpos( $error_message, 'SQL' ),
	'terms' => $actual_terms,
	'authors' => $actual_author_relations,
	'item_author' => $db->data['items'][501]['item_author'] ?? null,
	'projection_census_unchanged' => $before['authors'] === $db->data['authors'] && $before['item_author_relationships'] === $db->data['item_author_relationships'],
	'profile_writes' => $db->author_profile_writes,
	'author_save_calls' => $GLOBALS['item_write_relationship']['author_save_calls'],
	'prepared_before_start' => false !== array_search( 'author_prepare', $timeline, true ) && ( false === array_search( 'START TRANSACTION', $timeline, true ) || array_search( 'author_prepare', $timeline, true ) < array_search( 'START TRANSACTION', $timeline, true ) ),
	'writes' => $write_count,
	'queries' => $transaction_queries,
	'events' => $db->events,
	'rollback_attempted' => in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $db->events, true ) || count( array_filter( $db->events, static function ( $event ) { return 0 === strpos( $event, 'ROLLBACK TO SAVEPOINT ' ); } ) ) > 0,
	'joined_savepoint_created' => count( array_filter( $db->events, static function ( $event ) { return 0 === strpos( $event, 'SAVEPOINT `free_library_relationship_' ); } ) ) > 0,
	'joined_savepoint_released' => count( array_filter( $db->events, static function ( $event ) { return 0 === strpos( $event, 'RELEASE SAVEPOINT `free_library_relationship_' ); } ) ) > 0,
	'outer_active' => $db->active && ! $db->owned,
	'no_outer_end' => ! in_array( 'COMMIT AND NO CHAIN NO RELEASE', $db->events, true ) && ! in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $db->events, true ),
), JSON_THROW_ON_ERROR );

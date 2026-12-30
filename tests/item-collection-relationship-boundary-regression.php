<?php

declare( strict_types=1 );

/**
 * Regression boundary for the item writer's collection relationship path.
 *
 * The production writer and its private handle_collections() method are used
 * through reflection. Each scenario runs in a child process so the optional
 * BuddyPress membership function can be genuinely absent when required.
 */

function item_collection_relationship_assert( $condition, string $message ): void {
	if ( $condition ) {
		return;
	}

	fwrite( STDERR, "FAIL: {$message}\n" );
	exit( 1 );
}

function item_collection_relationship_run_child( string $scenario ): array {
	$process = proc_open(
		array( PHP_BINARY, __FILE__, '--child', $scenario ),
		array(
			0 => array( 'pipe', 'r' ),
			1 => array( 'pipe', 'w' ),
			2 => array( 'pipe', 'w' ),
		),
		$pipes,
		null,
		null,
		array( 'bypass_shell' => true )
	);
	item_collection_relationship_assert( is_resource( $process ), "{$scenario}: child process should start" );
	fclose( $pipes[0] );
	$stdout = stream_get_contents( $pipes[1] );
	$stderr = stream_get_contents( $pipes[2] );
	fclose( $pipes[1] );
	fclose( $pipes[2] );
	$exit_code = proc_close( $process );
	item_collection_relationship_assert( 0 === $exit_code, "{$scenario}: child failed: {$stdout}{$stderr}" );
	item_collection_relationship_assert( '' === $stderr, "{$scenario}: child wrote stderr: {$stderr}" );
	$result = json_decode( $stdout, true );
	item_collection_relationship_assert( is_array( $result ), "{$scenario}: child output must be JSON" );
	item_collection_relationship_assert( $scenario === ( $result['scenario'] ?? '' ), "{$scenario}: child scenario must round-trip" );
	return $result;
}

if ( '--child' !== ( $argv[1] ?? '' ) ) {
	$expected = array(
		'others_private_shelf'                => array(
			'relationships'      => array( 2, 3 ),
			'events'             => array( 'principal', 'editor', 'get_col', 'collections:2,3,4,5', 'relations:lock', 'delete:5', 'insert:3' ),
			'member_calls'       => array(),
			'admin_calls'        => 0,
			'mod_calls'          => 0,
			'collection_lookups' => array( 2, 3, 4, 5 ),
			'write_failures'     => array(),
		),
		'editor_bypass'                       => array(
			'relationships'      => array( 3 ),
			'events'             => array( 'principal', 'editor', 'get_col', 'collections:2,3', 'relations:lock', 'delete:item', 'insert:3' ),
			'member_calls'       => array(),
			'admin_calls'        => 0,
			'mod_calls'          => 0,
			'collection_lookups' => array( 2, 3 ),
			'write_failures' => array(),
		),
		'owner_allow'                         => array(
			'relationships'      => array( 10 ),
			'events'             => array( 'principal', 'editor', 'get_col', 'collections:10', 'relations:lock', 'insert:10' ),
			'member_calls'       => array(),
			'admin_calls'        => 0,
			'mod_calls'          => 0,
			'collection_lookups' => array( 10 ),
			'write_failures' => array(),
		),
		'member_allow'                        => array(
			'relationships'      => array( 10 ),
			'events'             => array( 'principal', 'editor', 'get_col', 'collections:10', 'relations:lock', 'member:7:301', 'insert:10' ),
			'member_calls'       => array( array( 7, 301 ) ),
			'admin_calls'        => 0,
			'mod_calls'          => 0,
			'collection_lookups' => array( 10 ),
			'write_failures' => array(),
		),
		'nonmember_deny'                      => array(
			'relationships'      => array(),
			'events'             => array( 'principal', 'editor', 'get_col', 'collections:10', 'relations:lock', 'member:7:301' ),
			'member_calls'       => array( array( 7, 301 ) ),
			'admin_calls'        => 0,
			'mod_calls'          => 0,
			'collection_lookups' => array( 10 ),
			'write_failures' => array(),
		),
		'host_absent_deny'                    => array(
			'relationships'      => array(),
			'events'             => array( 'principal', 'editor', 'get_col', 'collections:10', 'relations:lock' ),
			'member_calls'       => array(),
			'admin_calls'        => 0,
			'mod_calls'          => 0,
			'collection_lookups' => array( 10 ),
			'write_failures' => array(),
		),
		'zero_user_forwarded'                 => array(
			'relationships'      => array( 10 ),
			'events'             => array( 'principal', 'editor', 'get_col', 'collections:10', 'relations:lock', 'member:0:301', 'insert:10' ),
			'member_calls'       => array( array( 0, 301 ) ),
			'admin_calls'        => 0,
			'mod_calls'          => 0,
			'collection_lookups' => array( 10 ),
			'write_failures' => array(),
		),
		'negative_user_forwarded'             => array(
			'relationships'      => array(),
			'events'             => array( 'principal', 'editor', 'get_col', 'collections:10', 'relations:lock', 'member:-7:301' ),
			'member_calls'       => array( array( -7, 301 ) ),
			'admin_calls'        => 0,
			'mod_calls'          => 0,
			'collection_lookups' => array( 10 ),
			'write_failures' => array(),
		),
		'invalid_group_no_host'               => array(
			'relationships'      => array(),
			'events'             => array( 'principal', 'editor', 'get_col', 'collections:10', 'relations:lock' ),
			'member_calls'       => array(),
			'admin_calls'        => 0,
			'mod_calls'          => 0,
			'collection_lookups' => array( 10 ),
			'write_failures' => array(),
		),
		'missing_collection_no_host'          => array(
			'relationships'      => array(),
			'events'             => array( 'principal', 'editor', 'get_col', 'collections:99', 'relations:lock' ),
			'member_calls'       => array(),
			'admin_calls'        => 0,
			'mod_calls'          => 0,
			'collection_lookups' => array( 99 ),
			'write_failures' => array(),
		),
		'replace_order'                       => array(
			'relationships'      => array( 11, 12, 13 ),
			'events'             => array( 'principal', 'editor', 'get_col', 'collections:10,11,12,13', 'relations:lock', 'delete:10', 'member:7:302', 'member:7:303', 'insert:13' ),
			'member_calls'       => array( array( 7, 302 ), array( 7, 303 ) ),
			'admin_calls'        => 0,
			'mod_calls'          => 0,
			'collection_lookups' => array( 10, 11, 12, 13 ),
			'write_failures' => array(),
		),
		'append_delete_duplicate_overlap'     => array(
			'relationships'      => array( 11, 13 ),
			'events'             => array( 'principal', 'editor', 'get_col', 'collections:10,11,12,13', 'relations:lock', 'member:7:301', 'delete:10', 'member:7:302', 'member:7:302', 'member:7:303', 'insert:13' ),
			'member_calls'       => array( array( 7, 301 ), array( 7, 302 ), array( 7, 302 ), array( 7, 303 ) ),
			'admin_calls'        => 0,
			'mod_calls'          => 0,
			'collection_lookups' => array( 10, 11, 12, 13 ),
			'write_failures' => array(),
		),
		'current_relationship_lookup_failure' => array(
			'relationships' => array(),
			'events' => array( 'principal', 'editor', 'get_col' ),
			'error' => true,
			'member_calls' => array(),
			'admin_calls' => 0,
			'mod_calls' => 0,
			'collection_lookups' => array(),
			'write_failures' => array(),
		),
		'collection_lookup_failure'           => array(
			'relationships'      => array(),
			'events'             => array( 'principal', 'editor', 'get_col', 'collections:10' ),
			'error'              => true,
			'member_calls'       => array(),
			'admin_calls'        => 0,
			'mod_calls'          => 0,
			'collection_lookups' => array( 10 ),
			'write_failures' => array(),
		),
		'write_failures_silent'               => array(
			'relationships'      => array( 10 ),
			'events'             => array( 'principal', 'editor', 'get_col', 'collections:10,11', 'relations:lock', 'member:7:301', 'delete:10' ),
			'error'              => true,
			'member_calls'       => array( array( 7, 301 ) ),
			'admin_calls'        => 0,
			'mod_calls'          => 0,
			'collection_lookups' => array( 10, 11 ),
			'write_failures' => array( 'delete:10' ),
		),
		'insert_failure'                      => array(
			'relationships'      => array(),
			'events'             => array( 'principal', 'editor', 'get_col', 'collections:10', 'relations:lock', 'member:7:301', 'insert:10' ),
			'error'              => true,
			'member_calls'       => array( array( 7, 301 ) ),
			'admin_calls'        => 0,
			'mod_calls'          => 0,
			'collection_lookups' => array( 10 ),
			'write_failures' => array( 'insert:10' ),
		),
	);

	foreach ( $expected as $scenario => $expectation ) {
		$actual = item_collection_relationship_run_child( $scenario );
		foreach ( array( 'relationships', 'events', 'member_calls', 'admin_calls', 'mod_calls', 'collection_lookups', 'write_failures' ) as $key ) {
			item_collection_relationship_assert( $expectation[ $key ] === ( $actual[ $key ] ?? null ), "{$scenario}: {$key} changed" );
		}
		if ( array_key_exists( 'error', $expectation ) ) {
			item_collection_relationship_assert( $expectation['error'] === ( $actual['error'] ?? null ), "{$scenario}: error result changed" );
		}
	}

	foreach ( array( 'false', 'diagnostic', 'throw', 'non_list', 'row_array', 'missing_field', 'bad_id', 'duplicate', 'foreign_id', 'bad_author', 'bad_group' ) as $fault ) {
		$actual = item_collection_relationship_run_child( 'lock_fault_' . $fault );
		item_collection_relationship_assert( true === $actual['error'] && array( 10 ) === $actual['relationships'], 'Collection lock fault must preserve the complete relationship preimage: ' . $fault );
		item_collection_relationship_assert(
			array() === array_values(
				array_filter(
					$actual['events'],
					static function ( $event ) {
						return str_starts_with( $event, 'insert:' ) || str_starts_with( $event, 'delete:' ) || 'relations:lock' === $event;
					}
				)
			),
			'Collection lock fault must precede relation locks and DML: ' . $fault
		);
	}
	foreach ( array( 'duplicate', 'non_list', 'zero', 'leading_zero', 'float', 'overflow', 'too_many', 'union_limit', 'drift', 'locked_false', 'locked_diagnostic', 'locked_throw' ) as $fault ) {
		$actual = item_collection_relationship_run_child( 'census_fault_' . $fault );
		item_collection_relationship_assert( true === $actual['error'] && array( 10 ) === $actual['relationships'], 'Unverifiable relation census must preserve the preimage: ' . $fault );
		item_collection_relationship_assert(
			array() === array_values(
				array_filter(
					$actual['events'],
					static function ( $event ) {
						return str_starts_with( $event, 'insert:' ) || str_starts_with( $event, 'delete:' );
					}
				)
			),
			'Unverifiable census must precede DML: ' . $fault
		);
	}
	$actual = item_collection_relationship_run_child( 'admin_missing_target' );
	item_collection_relationship_assert( false === $actual['error'] && array() === $actual['relationships'] && ! in_array( 'insert:99', $actual['events'], true ), 'Admin missing target must not insert an orphan.' );
	$actual = item_collection_relationship_run_child( 'sorted_union' );
	item_collection_relationship_assert( false === $actual['error'] && in_array( 'collections:10,11,12,13', $actual['events'], true ) && array( 12, 11 ) === $actual['relationships'], 'Sorted locks must include current, inverted targets and a delete-only target while preserving append semantics.' );
	$actual = item_collection_relationship_run_child( 'admin_orphan_removal' );
	item_collection_relationship_assert( false === $actual['error'] && array() === $actual['relationships'], 'Admin may still remove existing orphan relations.' );

	$actual = item_collection_relationship_run_child( 'borrowed_snapshot_drift' );
	item_collection_relationship_assert( true === $actual['error'] && true === $actual['active'] && array( 10 ) === $actual['relationships'], 'Borrowed repeatable-read drift retains caller transaction and relation preimage.' );
	item_collection_relationship_assert( ! in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $actual['transaction_queries'], true ) && ! in_array( 'COMMIT AND NO CHAIN NO RELEASE', $actual['transaction_queries'], true ), 'Borrowed drift must neither commit nor roll back the caller transaction.' );

	$actual = item_collection_relationship_run_child( 'replace_insert_failure' );
	item_collection_relationship_assert( true === $actual['error'] && array( 10 ) === $actual['relationships'] && in_array( 'delete:item', $actual['events'], true ) && in_array( 'insert:11', $actual['events'], true ), 'An insertion failure after admin replacement deletion rolls back the full preimage.' );

	$writer_source = (string) file_get_contents( dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-item-write-service.php' );
	$adapter_source = (string) file_get_contents( dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-group-adapter.php' );
	item_collection_relationship_assert( false !== strpos( $writer_source, "require_once dirname( __DIR__ ) . '/core/class-free-library-group-adapter.php'" ), 'Direct item-writer loads must provide the group adapter.' );
	$handle_start = strpos( $writer_source, 'private function handle_collections(' );
	$handle_end = strpos( $writer_source, 'private function _add_buddypress_activity(', $handle_start );
	$handle_source = false !== $handle_start && false !== $handle_end ? substr( $writer_source, $handle_start, $handle_end - $handle_start ) : '';
	item_collection_relationship_assert( '' !== $handle_source, 'handle_collections source must remain discoverable.' );
	item_collection_relationship_assert( false === strpos( $handle_source, 'groups_is_user_member' ), 'handle_collections must not call BuddyPress membership directly.' );
	item_collection_relationship_assert( false !== strpos( $handle_source, 'Free_Library_Group_Adapter::user_can_mutate_item_collection_relationship' ), 'handle_collections must delegate relationship authority to the operation-named adapter.' );
	item_collection_relationship_assert( 0 === preg_match( '/wp_cache_|get_option|update_option|delete_option|provider|storage|Free_Library_(?:Google|Local|S3|WebDAV)/i', $handle_source ), 'handle_collections must not perform cache or provider work.' );
	$relationship_start = strpos( $adapter_source, 'public static function user_can_mutate_item_collection_relationship(' );
	$relationship_end = strpos( $adapter_source, 'public static function user_can_manage_group(', $relationship_start );
	$relationship_source = false !== $relationship_start && false !== $relationship_end ? substr( $adapter_source, $relationship_start, $relationship_end - $relationship_start ) : '';
	item_collection_relationship_assert( false !== strpos( $relationship_source, 'groups_is_user_member( $user_id, $group_id )' ), 'Relationship adapter must call membership with normalized explicit IDs.' );
	item_collection_relationship_assert( 0 === preg_match( '/groups_is_user_(?:admin|mod)|get_current_user_id|current_user_can|wpdb|Free_Library_Database|wp_cache_|(?:get|update|delete)_option|add_(?:action|filter)/i', $relationship_source ), 'Relationship adapter must remain membership-only and passive.' );

	echo "Item collection relationship boundary passed.\n";
	exit( 0 );
}

$scenario = (string) ( $argv[2] ?? '' );

define( 'ABSPATH', dirname( __DIR__ ) . DIRECTORY_SEPARATOR );
define( 'FREE_LIBRARY_PREFIX', 'free_library' );
define( 'ARRAY_A', 'ARRAY_A' );

class WP_Error {
	public function __construct( $code = '' ) { unset( $code ); }
}

function is_wp_error( $value ) { return $value instanceof WP_Error; }
function __( $message, $domain = null ) { unset( $domain ); return $message; }

final class Item_Collection_Relationship_DB {
	public $prefix = 'wp_';
	public $relationships = array();
	public $collections = array();
	public $events = array();
	public $last_error = '';
	public $fail_current_lookup = false;
	public $fail_collection_lookup = false;
	public $fail_delete = false;
	public $fail_insert = false;
	public $write_failures = array();
	public $engines = array();
	public $transaction_queries = array();
	public $active = false;
	public $owned = false;
	public $transaction_snapshot = null;
	public $savepoints = array();
	public $last_show_error = 1305;

	/**
	 * Collection row fault.
	 *
	 * @var string
	 */
	public $lock_fault = '';

	/**
	 * Relation census fault.
	 *
	 * @var string
	 */
	public $census_fault = '';

	/**
	 * Read statements in execution order.
	 *
	 * @var array
	 */
	public $read_queries = array();

	public function prepare( $query, ...$args ) {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		return preg_replace_callback(
			'/%[dfsi]/',
			static function ( $placeholder_match ) use ( &$args ) {
				$arg = array_shift( $args );
				if ( 'i' === substr( $placeholder_match[0], 1 ) ) {
					return '`' . str_replace( '`', '``', (string) $arg ) . '`';
				}
				if ( 's' === substr( $placeholder_match[0], 1 ) ) {
					return "'" . addslashes( (string) $arg ) . "'";
				}
				return (string) (int) $arg;
			},
			$query
		);
	}

	public function suppress_errors( $suppress = null ) { static $previous = false; $old = $previous; if ( null !== $suppress ) $previous = (bool) $suppress; return $old; }

	public function query( $query ) {
		$query = trim( (string) $query );
		$this->transaction_queries[] = $query;
		$this->last_error = '';
		if ( preg_match( '/^SAVEPOINT `?([a-z0-9_]+)`?$/i', $query, $match ) ) {
			if ( $this->active ) $this->savepoints[ $match[1] ] = $this->relationships;
			return 0;
		}
		if ( preg_match( '/^RELEASE SAVEPOINT `?([a-z0-9_]+)`?$/i', $query, $match ) ) {
			if ( ! $this->active || ! isset( $this->savepoints[ $match[1] ] ) ) { $this->last_error = 'savepoint missing'; $this->last_show_error = 1305; return false; }
			unset( $this->savepoints[ $match[1] ] );
			return 0;
		}
		if ( 'START TRANSACTION' === $query ) { $this->active = true; $this->owned = true; $this->transaction_snapshot = $this->relationships; return 0; }
		if ( preg_match( '/^ROLLBACK TO SAVEPOINT `?([a-z0-9_]+)`?$/i', $query, $match ) ) {
			if ( ! isset( $this->savepoints[ $match[1] ] ) ) { $this->last_error = 'savepoint missing'; return false; }
			$this->relationships = $this->savepoints[ $match[1] ];
			return 0;
		}
		if ( 'COMMIT AND NO CHAIN NO RELEASE' === $query ) { $this->active = false; $this->owned = false; $this->transaction_snapshot = null; $this->savepoints = array(); return 0; }
		if ( 'ROLLBACK AND NO CHAIN NO RELEASE' === $query ) { $this->relationships = $this->transaction_snapshot ?? $this->relationships; $this->active = false; $this->owned = false; $this->transaction_snapshot = null; $this->savepoints = array(); return 0; }
		return 0;
	}

	public function get_var( $query ) {
		$this->last_error = '';
		if ( false !== strpos( $query, 'information_schema.TABLES' ) ) {
			preg_match( "/TABLE_NAME = '([^']+)'/", $query, $match );
			return $this->engines[ $match[1] ?? '' ] ?? 'InnoDB';
		}
		if ( preg_match( '/SELECT id FROM `?([a-z0-9_]+)`? WHERE id = (\d+)( FOR UPDATE)?/i', $query, $match ) ) {
			return false !== strpos( $match[1], '_items' ) && 501 === (int) $match[2] ? 501 : null;
		}
		return null;
	}

	public function get_col( $query ) {
		$this->last_error = '';
		$this->read_queries[] = $query;
		$locking              = str_ends_with( $query, 'FOR UPDATE' );
		$event                = $locking ? 'relations:lock' : 'get_col';
		$this->events[]       = $event;
		$GLOBALS['item_collection_relationship']['events'][] = $event;
		if ( $this->fail_current_lookup ) {
			$this->last_error = 'relationship lookup failed';
			return array();
		}
		if ( $locking ) {
			if ( 'drift' === $this->census_fault ) {
				return array( '10', '11' );
			}
			if ( 'locked_false' === $this->census_fault ) {
				return false;
			}
			if ( 'locked_diagnostic' === $this->census_fault ) {
				$this->last_error = 'diagnostic';
				return array( '10' );
			}
			if ( 'locked_throw' === $this->census_fault ) {
				throw new RuntimeException( 'SQL diagnostic' );
			}
		} else {
			switch ( $this->census_fault ) {
				case 'duplicate':
					return array( '10', '10' );
				case 'non_list':
					return array( 1 => '10' );
				case 'zero':
					return array( '0' );
				case 'leading_zero':
					return array( '010' );
				case 'float':
					return array( 10.0 );
				case 'overflow':
					return array( (string) PHP_INT_MAX . '0' );
				case 'too_many':
					return array_map( 'strval', range( 1, 201 ) );
			}
		}
		$ids = array_map( 'strval', $this->relationships );
		sort( $ids, SORT_NUMERIC );
		return array_slice( $ids, 0, 201 );
	}

	/**
	 * Return native-shaped rows from the ordered collection lock.
	 *
	 * @param string $query Prepared SQL.
	 * @return mixed Native rows or injected fault.
	 * @throws RuntimeException Injected collection read exception.
	 */
	public function get_results( $query ) {
		$this->last_error     = '';
		$this->read_queries[] = $query;
		preg_match( '/WHERE id IN \(([^)]+)\) ORDER BY id ASC FOR UPDATE$/', $query, $match );
		item_collection_relationship_assert( isset( $match[1] ), 'Collection lock query must use ordered bounded ID set.' );
		$ids            = array_map( 'intval', explode( ',', $match[1] ) );
		$event          = 'collections:' . implode( ',', $ids );
		$this->events[] = $event;
		$GLOBALS['item_collection_relationship']['events'][] = $event;
		if ( $this->fail_collection_lookup || 'diagnostic' === $this->lock_fault ) {
			$this->last_error = 'collection lookup failed';
			return array();
		}
		$rows = array();
		foreach ( $ids as $id ) {
			if ( isset( $this->collections[ $id ] ) ) {
				$rows[] = clone $this->collections[ $id ];
			}
		}
		switch ( $this->lock_fault ) {
			case 'false':
				return false;
			case 'throw':
				throw new RuntimeException( 'SQL diagnostic' );
			case 'non_list':
				return array( 1 => $rows[0] );
			case 'row_array':
				return array( (array) $rows[0] );
			case 'missing_field':
				unset( $rows[0]->author_id );
				break;
			case 'bad_id':
				$rows[0]->id = '010';
				break;
			case 'duplicate':
				$rows[] = clone $rows[0];
				break;
			case 'foreign_id':
				$rows[0]->id = '99';
				break;
			case 'bad_author':
				$rows[0]->author_id = -1;
				break;
			case 'bad_group':
				$rows[0]->bp_group_id = false;
				break;
		}
		return $rows;
	}

	public function get_row( $query ) {
		$this->last_error = '';
		if ( 'SHOW ERRORS LIMIT 1' === $query ) return array( 'Code' => $this->last_show_error );
		preg_match( '/WHERE id =\s*(\-?\d+)/', $query, $matches );
		$collection_id = isset( $matches[1] ) ? (int) $matches[1] : 0;
		$this->events[] = 'row:' . $collection_id;
		$GLOBALS['item_collection_relationship']['events'][] = 'row:' . $collection_id;
		if ( $this->fail_collection_lookup ) {
			$this->last_error = 'collection lookup failed';
			return null;
		}

		return $this->collections[ $collection_id ] ?? null;
	}

	public function snapshot() { return $this->relationships; }

	public function delete( $table, $where, $formats = array() ) {
		unset( $table, $formats );
		$this->last_error = '';
		$has_collection_id = array_key_exists( 'collection_id', $where );
		$collection_id = (int) ( $where['collection_id'] ?? 0 );
		$event = $has_collection_id ? 'delete:' . $collection_id : 'delete:item';
		$this->events[] = $event;
		$GLOBALS['item_collection_relationship']['events'][] = $event;
		if ( $this->fail_delete ) {
			$this->write_failures[] = $event;
			$this->last_error = 'injected delete failure';
			return false;
		}
		if ( ! $has_collection_id ) {
			$this->relationships = array();
			return 1;
		}
		$this->relationships = array_values( array_filter( $this->relationships, static function ( $value ) use ( $collection_id ) {
			return (int) $value !== $collection_id;
		} ) );
		return 1;
	}

	public function insert( $table, $data, $formats = array() ) {
		unset( $table, $formats );
		$this->last_error = '';
		$collection_id = (int) ( $data['collection_id'] ?? 0 );
		$this->events[] = 'insert:' . $collection_id;
		$GLOBALS['item_collection_relationship']['events'][] = 'insert:' . $collection_id;
		if ( $this->fail_insert ) {
			$this->write_failures[] = 'insert:' . $collection_id;
			$this->last_error = 'injected insert failure';
			return false;
		}
		$this->relationships[] = $collection_id;
		return 1;
	}
}

$GLOBALS['item_collection_relationship'] = array(
	'current_user_id' => 7,
	'is_admin' => false,
	'member_results' => array(),
	'member_calls' => array(),
	'admin_calls' => 0,
	'mod_calls' => 0,
);

function get_current_user_id() {
	$GLOBALS['item_collection_relationship']['events'][] = 'principal';
	return (int) $GLOBALS['item_collection_relationship']['current_user_id'];
}

function get_option( $name, $fallback = false ) {
	return 'free_library_own_works' === $name ? ( $GLOBALS['item_collection_relationship']['own_works'] ?? $fallback ) : $fallback;
}
function free_library_is_editor_or_admin() {
	$GLOBALS['item_collection_relationship']['events'][] = 'editor';
	return (bool) $GLOBALS['item_collection_relationship']['is_admin'];
}

if ( 'host_absent_deny' !== $scenario ) {
	function groups_is_user_member( $user_id, $group_id ) {
		$user_id = (int) $user_id;
		$group_id = (int) $group_id;
		$GLOBALS['item_collection_relationship']['member_calls'][] = array( $user_id, $group_id );
		$GLOBALS['item_collection_relationship']['events'][] = 'member:' . $user_id . ':' . $group_id;
		return ! empty( $GLOBALS['item_collection_relationship']['member_results'][ $group_id ] );
	}
}

function groups_is_user_admin( $user_id, $group_id ) {
	unset( $user_id, $group_id );
	$GLOBALS['item_collection_relationship']['admin_calls']++;
	return true;
}

function groups_is_user_mod( $user_id, $group_id ) {
	unset( $user_id, $group_id );
	$GLOBALS['item_collection_relationship']['mod_calls']++;
	return true;
}

$GLOBALS['wpdb'] = new Item_Collection_Relationship_DB();

require_once dirname( __DIR__ ) . '/free-library/includes/class-free-library-database.php';
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-item-write-service.php';

$db = $GLOBALS['wpdb'];
$db->relationships = array( 10, 11 );
$db->collections = array(
	10 => (object) array( 'author_id' => 99, 'bp_group_id' => 301 ),
	11 => (object) array( 'author_id' => 99, 'bp_group_id' => 301 ),
	12 => (object) array( 'author_id' => 99, 'bp_group_id' => 302 ),
	13 => (object) array( 'author_id' => 99, 'bp_group_id' => 303 ),
);

switch ( $scenario ) {
	case 'others_private_shelf':
		// 2 is somebody else's private shelf with this work on it, 4 one without it, 5 an open shelf that loses it.
		$GLOBALS['item_collection_relationship']['is_admin']   = true;
		$GLOBALS['item_collection_relationship']['own_works'] = 'on';
		$db->relationships                                     = array( 2, 5 );
		$db->collections                                       = array(
			2 => (object) array( 'author_id' => 99, 'bp_group_id' => 0, 'visibility' => 'private' ),
			3 => (object) array( 'author_id' => 99, 'bp_group_id' => 0, 'visibility' => 'public' ),
			4 => (object) array( 'author_id' => 99, 'bp_group_id' => 0, 'visibility' => 'private' ),
			5 => (object) array( 'author_id' => 99, 'bp_group_id' => 0, 'visibility' => 'public' ),
		);
		$collection_ids                                        = array( 3, 4 );
		$data = array();
		break;
	case 'editor_bypass':
		$GLOBALS['item_collection_relationship']['is_admin'] = true;
		$db->relationships                                   = array( 2, 3 );
		$db->collections                                     = array(
			2 => (object) array(
				'author_id'   => 99,
				'bp_group_id' => 999,
			),
			3 => (object) array(
				'author_id'   => 99,
				'bp_group_id' => 999,
			),
		);
		$collection_ids                                      = array( 3 );
		$data = array();
		break;
	case 'owner_allow':
		$db->collections[10]->author_id = 7;
		$db->relationships = array();
		$collection_ids = array( 10 );
		$data = array();
		break;
	case 'member_allow':
		$GLOBALS['item_collection_relationship']['member_results'][301] = true;
		$db->relationships = array();
		$collection_ids = array( 10 );
		$data = array();
		break;
	case 'nonmember_deny':
		$db->relationships = array();
		$collection_ids = array( 10 );
		$data = array();
		break;
	case 'host_absent_deny':
		$db->relationships = array();
		$collection_ids = array( 10 );
		$data = array();
		break;
	case 'zero_user_forwarded':
		$GLOBALS['item_collection_relationship']['current_user_id'] = 0;
		$GLOBALS['item_collection_relationship']['member_results'][301] = true;
		$db->relationships = array();
		$collection_ids = array( 10 );
		$data = array();
		break;
	case 'negative_user_forwarded':
		$GLOBALS['item_collection_relationship']['current_user_id'] = -7;
		$db->relationships = array();
		$collection_ids = array( 10 );
		$data = array();
		break;
	case 'invalid_group_no_host':
		$db->collections[10]->bp_group_id = 0;
		$db->relationships = array();
		$collection_ids = array( 10 );
		$data = array();
		break;
	case 'missing_collection_no_host':
		$db->relationships = array();
		$collection_ids = array( 99 );
		$data = array();
		break;
	case 'replace_order':
		$db->relationships = array( 10, 11, 12 );
		$db->collections[10]->author_id = 7;
		$GLOBALS['item_collection_relationship']['member_results'] = array( 303 => true );
		$collection_ids = array( 11, 13 );
		$data = array();
		break;
	case 'append_delete_duplicate_overlap':
		$GLOBALS['item_collection_relationship']['member_results'] = array( 301 => true, 303 => true );
		$collection_ids = array( 10, 12, 12, 13, 13 );
		$data = array( 'append_collections' => true, 'delete_collections' => array( 10, 10, 12 ) );
		break;
	case 'current_relationship_lookup_failure':
		$db->relationships = array();
		$db->fail_current_lookup = true;
		$collection_ids = array();
		$data = array();
		break;
	case 'collection_lookup_failure':
		$db->relationships = array();
		$db->fail_collection_lookup = true;
		$collection_ids = array( 10 );
		$data = array();
		break;
	case 'write_failures_silent':
		$GLOBALS['item_collection_relationship']['member_results'][301] = true;
		$db->relationships = array( 10 );
		$db->fail_delete = true;
		$db->fail_insert = true;
		$collection_ids = array( 11 );
		$data = array();
		break;
	case 'insert_failure':
		$GLOBALS['item_collection_relationship']['member_results'][301] = true;
		$db->relationships = array();
		$db->fail_insert = true;
		$collection_ids = array( 10 );
		$data = array();
		break;
	case 'admin_missing_target':
		$GLOBALS['item_collection_relationship']['is_admin'] = true;
		$db->relationships                                   = array();
		$collection_ids                                      = array( 99 );
		$data = array( 'append_collections' => true );
		break;
	case 'admin_orphan_removal':
		$GLOBALS['item_collection_relationship']['is_admin'] = true;
		$db->relationships                                   = array( 99 );
		$collection_ids                                      = array();
		$data = array(
			'append_collections' => true,
			'delete_collections' => array( 99 ),
		);
		break;
	case 'replace_insert_failure':
		$GLOBALS['item_collection_relationship']['is_admin'] = true;
		$db->relationships                                   = array( 10 );
		$db->fail_insert                                     = true;
		$collection_ids                                      = array( 11 );
		$data = array();
		break;
	case 'borrowed_snapshot_drift':
		$db->active        = true;
		$db->relationships = array( 10 );
		$db->census_fault  = 'drift';
		$collection_ids    = array( 11 );
		$data              = array();
		break;
	case 'sorted_union':
		$GLOBALS['item_collection_relationship']['is_admin'] = true;
		$db->relationships                                   = array( 10 );
		$collection_ids                                      = array( 12, 11 );
		$data = array(
			'append_collections' => true,
			'delete_collections' => array( 13, 10 ),
		);
		break;
	default:
		if ( str_starts_with( $scenario, 'lock_fault_' ) || str_starts_with( $scenario, 'census_fault_' ) ) {
			$db->relationships = array( 10 );
			$db->lock_fault    = str_starts_with( $scenario, 'lock_fault_' ) ? substr( $scenario, 11 ) : '';
			$db->census_fault  = str_starts_with( $scenario, 'census_fault_' ) ? substr( $scenario, 13 ) : '';
			$collection_ids    = 'union_limit' === $db->census_fault ? range( 11, 210 ) : array( 11 );
			$data              = array();
			break;
		}
		fwrite( STDERR, "Unknown scenario.\n" );
		exit( 2 );
}

foreach ( $db->collections as $collection_id => $row ) {
	$row->id = (string) $collection_id;
}

$reflection = new ReflectionClass( 'Free_Library_Item_Write_Service' );
$writer = $reflection->newInstanceWithoutConstructor();
$method = $reflection->getMethod( 'handle_collections' );
$result = $method->invoke( $writer, 501, $collection_ids, $data );

echo json_encode(
	array(
		'scenario'            => $scenario,
		'error'               => is_wp_error( $result ),
		'active'              => $db->active,
		'transaction_queries' => $db->transaction_queries,
		'relationships'       => array_values( array_map( 'intval', $db->relationships ) ),
		'events'              => $GLOBALS['item_collection_relationship']['events'],
		'member_calls'        => $GLOBALS['item_collection_relationship']['member_calls'],
		'admin_calls'         => $GLOBALS['item_collection_relationship']['admin_calls'],
		'mod_calls'           => $GLOBALS['item_collection_relationship']['mod_calls'],
		'collection_lookups'  => array_values(
			array_merge(
				array(),
				...array_map(
					static function ( $event ) {
						return array_map( 'intval', explode( ',', substr( $event, 12 ) ) );
					},
					array_filter(
						$db->events,
						static function ( $event ) {
							return str_starts_with( $event, 'collections:' ); }
					)
				)
			)
		),
		'write_failures'      => $db->write_failures,
	),
	JSON_THROW_ON_ERROR
);

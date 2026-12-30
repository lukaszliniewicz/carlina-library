<?php

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );
define( 'FREE_LIBRARY_PREFIX', 'free_library' );

final class WP_Error {
	public function __construct( public $code, public $message = '', public $data = array() ) {}
	public function get_error_code() { return $this->code; }
	public function get_error_data() { return $this->data; }
}
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function __( $text, $domain = '' ) { unset( $domain ); return $text; }
function sanitize_text_field( $value ) { return trim( (string) $value ); }
function wp_kses_post( $value ) { return (string) $value; }
function current_time( $type = 'mysql' ) { unset( $type ); return '2026-09-12 12:00:00'; }
function get_option( $name, $fallback = false ) { return $GLOBALS['item_command_options'][ $name ] ?? $fallback; }
function get_current_user_id() { return 91; }
function free_library_parse_date_for_sql( $value ) { return '' === (string) $value ? null : (string) $value . ' 00:00:00'; }
function free_library_assert_item_library_writable( $item ) { unset( $item ); return true; }
function free_library_user_can_edit_item( $item, $params = array(), $actor = 0 ) { unset( $item, $params ); return empty( $GLOBALS['item_command_edit_denied'] ) && (int) $actor === 91; }
function free_library_bump_public_cache_version() { ++$GLOBALS['item_command_cache_bumps']; }
/**
 * Return the configured editor authority for the explicit actor.
 *
 * @param int $actor_id Explicit principal.
 * @return bool
 */
function free_library_is_editor_or_admin( $actor_id ) {
	return 91 === (int) $actor_id && ! empty( $GLOBALS['item_command_editor'] );
}
/**
 * Record ordinary membership separately from manager authority.
 *
 * @param int $actor_id Explicit principal.
 * @param int $group_id Group identifier.
 * @return bool
 */
function groups_is_user_member( $actor_id, $group_id ) {
	$GLOBALS['item_command_group_calls'][] = array( $actor_id, $group_id );
	if ( ! empty( $GLOBALS['item_command_group_members'][ (int) $actor_id . ':' . (int) $group_id ] ) ) {
		return true;
	}
	return 91 === (int) $actor_id && 301 === (int) $group_id && ! empty( $GLOBALS['item_command_member'] );
}
/**
 * Count manager calls so accidental policy substitution is visible.
 *
 * @param int $actor_id Explicit principal.
 * @param int $group_id Group identifier.
 * @return bool
 */
function groups_is_user_admin( $actor_id, $group_id ) {
	++$GLOBALS['item_command_manager_calls'];
	return ! empty( $GLOBALS['item_command_group_managers'][ (int) $actor_id . ':' . (int) $group_id ] );
}
/**
 * Count moderator calls so accidental policy substitution is visible.
 *
 * @param int $actor_id Explicit principal.
 * @param int $group_id Group identifier.
 * @return bool
 */
function groups_is_user_mod( $actor_id, $group_id ) {
	++$GLOBALS['item_command_manager_calls'];
	return ! empty( $GLOBALS['item_command_group_mods'][ (int) $actor_id . ':' . (int) $group_id ] );
}
/**
 * Apply the current collection management predicate for explicit principals.
 *
 * @param mixed $collection_or_id Raw collection row or identity.
 * @param mixed $user_id Explicit principal.
 * @return bool
 */
function free_library_user_can_manage_collection( $collection_or_id, $user_id = 0 ) {
	if ( free_library_is_editor_or_admin( $user_id ) ) {
		return true;
	}
	$user_id    = $user_id ? (int) $user_id : get_current_user_id();
	$collection = is_object( $collection_or_id ) ? $collection_or_id : ( is_array( $collection_or_id ) ? (object) $collection_or_id : null );
	if ( $user_id <= 0 || ! $collection || empty( $collection->id ) ) {
		return false;
	}
	if ( ! empty( $collection->bp_group_id ) ) {
		return Free_Library_Group_Adapter::user_can_manage_group( $user_id, (int) $collection->bp_group_id );
	}
	return (int) ( $collection->author_id ?? 0 ) === $user_id;
}

final class Free_Library_Transaction_State {
	public static function is_active( $wpdb ) { unset( $wpdb ); return false; }
}
final class Free_Library_Media_Storage_Migration {
	public static function acquire_item_storage_lock( $item_id ) { $GLOBALS['item_command_events'][] = 'lock:' . (int) $item_id; return true; }
	public static function release_item_storage_lock( $item_id ) { $GLOBALS['item_command_events'][] = 'unlock:' . (int) $item_id; }
	/**
	 * Emulate the private-storage transition guard and record its locked row.
	 *
	 * @param object $item Locked or preview item row.
	 * @param array  $candidate Candidate write payload.
	 * @return true|WP_Error Configured guard outcome.
	 */
	public static function assert_private_transition_safe( $item, $candidate = array() ) {
		unset( $candidate );
		$GLOBALS['item_command_events'][] = 'private_transition:' . (int) $item->id . ':' . (string) ( $item->visibility ?? '' );
		return $GLOBALS['item_command_private_transition_error'] ?? true;
	}
}
final class Free_Library_Database {
	public static function instance() { return new self(); }
	public function get_table_name( $name ) { return 'wp_free_library_' . $name; }
}
final class Free_Library_Localization_Service {
	public function get_source_hash( $item ) { return sha1( json_encode( array( (int) $item->id, (string) $item->title, (string) $item->description ) ) ); }
	/**
	 * Record a stale-marker request and return the configured fixture result.
	 *
	 * @param int    $item_id  Item identifier.
	 * @param string $old_hash Previous source hash.
	 * @param string $new_hash Current source hash.
	 * @return int|WP_Error Configured stale-marker result.
	 */
	public function mark_item_localizations_stale( $item_id, $old_hash, $new_hash ) {
		$GLOBALS['item_command_localization_calls'][] = array( $item_id, $old_hash, $new_hash );
		return $GLOBALS['item_command_localization_result'];
	}
}

final class Item_Command_Test_DB {
	public $prefix = 'wp_';
	public $last_error = '';
	public $item;
	public $updates = array();
	public $queries = array();
	public $authors = array();
	public $author_relations = array();
	public $terms = array();
	public $term_relations = array();
	public $collections = array();
	/**
	 * Target reads served for the batched relation lookup.
	 *
	 * @var int
	 */
	public $relation_target_reads = 0;
	public $collection_relations = array();
	public $tamper_term_readback_after = null;
	/**
	 * Transaction relationship preimage.
	 *
	 * @var array
	 */
	public $collection_snapshot = array();

	/**
	 * Ordered collection read and write events.
	 *
	 * @var array
	 */
	public $collection_events = array();

	/**
	 * Collection row fault.
	 *
	 * @var string
	 */
	public $collection_fault = '';

	/**
	 * Relation census fault.
	 *
	 * @var string
	 */
	public $collection_census_fault = '';

	/**
	 * Relation census read number.
	 *
	 * @var int
	 */
	public $collection_read_count = 0;

	/**
	 * Snapshot restored by the fixture's rollback.
	 *
	 * @var object|null
	 */
	public $transaction_item_snapshot = null;
	/**
	 * Fail the next item update.
	 *
	 * @var bool
	 */
	public $fail_next_item_update = false;
	/**
	 * Alter the next item readback.
	 *
	 * @var bool
	 */
	public $tamper_item_after_update = false;
	/**
	 * An item readback alteration is pending.
	 *
	 * @var bool
	 */
	public $pending_item_readback_tamper = false;

	public function prepare( $query, ...$args ) {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		$query = preg_replace_callback(
			'/%[dsi]/',
			static function ( $placeholder_match ) use ( &$args ) {
				$arg = array_shift( $args );
				if ( '%i' === $placeholder_match[0] ) {
					return '`' . $arg . '`';
				}
				return '%d' === $placeholder_match[0] ? (string) (int) $arg : "'" . addslashes( (string) $arg ) . "'";
			},
			$query
		);
		return $query;
	}
	public function get_row( $query ) {
		$this->last_error = '';
		if ( false !== strpos( $query, 'free_library_items' ) ) {
			$row = clone $this->item;
			if ( $this->pending_item_readback_tamper ) {
				$row->date_end                      = '1999-01-01 00:00:00';
				$this->pending_item_readback_tamper = false;
			}
			return $row;
		}
		if ( false !== strpos( $query, 'free_library_authors' ) && preg_match( '/WHERE id = (\d+)/', $query, $match ) ) return isset( $this->authors[ (int) $match[1] ] ) ? (object) $this->authors[ (int) $match[1] ] : null;
		if ( false !== strpos( $query, 'free_library_terms' ) && preg_match( '/WHERE term_id = (\d+)/', $query, $match ) ) return isset( $this->terms[ (int) $match[1] ] ) ? (object) $this->terms[ (int) $match[1] ] : null;
		if ( false !== strpos( $query, 'free_library_collections' ) && preg_match( '/WHERE id = (\d+)/', $query, $match ) ) return isset( $this->collections[ (int) $match[1] ] ) ? (object) $this->collections[ (int) $match[1] ] : null;
		return null;
	}
	public function get_results( $query ) {
		$this->last_error = '';
		if ( preg_match( '/FROM `?[a-z_]*free_library_(authors|terms)`? WHERE (id|term_id) IN \(([^)]+)\)/', $query, $match ) ) {
			++$this->relation_target_reads;
			$source = 'authors' === $match[1] ? $this->authors : $this->terms;
			$key    = 'authors' === $match[1] ? 'id' : 'term_id';
			$rows   = array();
			foreach ( array_map( 'intval', explode( ',', $match[3] ) ) as $id ) {
				if ( isset( $source[ $id ] ) ) {
					$rows[] = (object) $source[ $id ];
				}
			}
			return $rows;
		}
		if ( false !== strpos( $query, 'item_author_relationships' ) ) {
			$rows = array();
			foreach ( $this->author_relations as $relation ) {
				$author = $this->authors[ (int) $relation['author_id'] ] ?? array( 'name' => '' );
				$rows[] = (object) array_merge( $relation, array( 'canonical_name' => $author['name'] ) );
			}
			usort( $rows, static function ( $a, $b ) { return ( (int) ( $a->sort_order ?? 0 ) <=> (int) ( $b->sort_order ?? 0 ) ) ?: ( (int) $a->id <=> (int) $b->id ); } );
			return $rows;
		}
		if ( false !== strpos( $query, 'term_relationships' ) ) {
			$rows = array();
			foreach ( $this->term_relations as $term_id ) if ( isset( $this->terms[ (int) $term_id ] ) ) $rows[] = (object) array( 'term_id' => (int) $term_id, 'name' => $this->terms[ (int) $term_id ]['name'] );
			if ( null !== $this->tamper_term_readback_after ) {
				if ( 0 === $this->tamper_term_readback_after ) {
					$rows[] = (object) array( 'term_id' => 32, 'name' => $this->terms[32]['name'] );
					$this->tamper_term_readback_after = null;
				} else {
					--$this->tamper_term_readback_after;
				}
			}
			return $rows;
		}
		if ( str_contains( $query, 'SELECT id, author_id, bp_group_id' ) ) {
			$this->collection_events[] = $query;
			preg_match( '/WHERE id IN \(([^)]+)\) ORDER BY id ASC/', $query, $match );
			item_command_assert( isset( $match[1] ), 'collection lock must use ordered bounded IDs' );
			$rows = array();
			foreach ( array_map( 'intval', explode( ',', $match[1] ) ) as $id ) {
				if ( isset( $this->collections[ $id ] ) ) {
					$rows[] = (object) $this->collections[ $id ];
				}
			}
			switch ( $this->collection_fault ) {
				case 'false':
					return false;
				case 'diagnostic':
					$this->last_error = 'SQL diagnostic';
					return $rows;
				case 'throw':
					throw new RuntimeException( 'SQL diagnostic' );
				case 'non_list':
					return array( 1 => $rows[0] );
				case 'row_array':
					return array( (array) $rows[0] );
				case 'missing_field':
					unset( $rows[0]->bp_group_id );
					break;
				case 'bad_id':
					$rows[0]->id = true;
					break;
				case 'duplicate':
					$rows[] = clone $rows[0];
					break;
				case 'foreign_id':
					$rows[0]->id = 999;
					break;
				case 'bad_author':
					$rows[0]->author_id = '091';
					break;
				case 'bad_group':
					$rows[0]->bp_group_id = -1;
					break;
			}
			return $rows;
		}
		if ( false !== strpos( $query, 'collection_relationships' ) ) {
			$this->collection_events[] = $query;
			++$this->collection_read_count;
			$ids = $this->collection_relations;
			if ( 1 === $this->collection_read_count ) {
				switch ( $this->collection_census_fault ) {
					case 'duplicate':
						$ids = array( 41, 41 );
						break;
					case 'zero':
						$ids = array( 0 );
						break;
					case 'leading_zero':
						$ids = array( '041' );
						break;
					case 'float':
						$ids = array( 41.0 );
						break;
					case 'overflow':
						$ids = array( (string) PHP_INT_MAX . '0' );
						break;
					case 'too_many':
						$ids = range( 1, 201 );
						break;
				}
			}
			if ( 2 === $this->collection_read_count ) {
				if ( 'drift' === $this->collection_census_fault ) {
					$ids[] = 44;
				}
				if ( 'locked_false' === $this->collection_census_fault ) {
					return false;
				}
				if ( 'locked_throw' === $this->collection_census_fault ) {
					throw new RuntimeException( 'SQL diagnostic' );
				}
				if ( 'locked_diagnostic' === $this->collection_census_fault ) {
					$this->last_error = 'SQL diagnostic';
				}
			}
			if ( 3 === $this->collection_read_count && 'postimage_drift' === $this->collection_census_fault ) {
				$ids[] = 43;
			}
			sort( $ids, SORT_NUMERIC );
			$rows = array_map(
				static function ( $id ) {
					return (object) array( 'collection_id' => $id );
				},
				array_slice( $ids, 0, 201 )
			);
			if ( 'non_list' === $this->collection_census_fault ) {
				return array( 1 => $rows[0] );
			}
			return $rows;
		}
		return array();
	}
	public function get_var( $query ) { unset( $query ); $this->last_error = ''; return '1'; }
	/**
	 * Record a synthetic transaction operation and preserve its item snapshot.
	 *
	 * @param string $query Fixture SQL operation.
	 * @return int Simulated successful operation result.
	 */
	public function query( $query ) {
		$this->queries[]  = $query;
		$this->last_error = '';
		if ( 'START TRANSACTION' === $query ) {
			$this->transaction_item_snapshot = clone $this->item;
			$this->collection_snapshot       = $this->collection_relations;
		}
		if ( 'ROLLBACK AND NO CHAIN NO RELEASE' === $query && null !== $this->transaction_item_snapshot ) {
			$this->item                      = clone $this->transaction_item_snapshot;
			$this->collection_relations      = $this->collection_snapshot;
			$this->transaction_item_snapshot = null;
		}
		if ( 'COMMIT AND NO CHAIN NO RELEASE' === $query ) {
			$this->transaction_item_snapshot = null;
		}
		return 1;
	}
	public function update( $table, $data, $where ) {
		$this->updates[] = array( $table, $data, $where );
		if ( false !== strpos( $table, 'item_author_relationships' ) ) {
			foreach ( $this->author_relations as &$relation ) if ( (int) $relation['id'] === (int) ( $where['id'] ?? 0 ) ) $relation = array_merge( $relation, $data );
			unset( $relation );
		} else {
			if ( $this->fail_next_item_update ) {
				$this->fail_next_item_update = false;
				return false;
			}
			foreach ( $data as $key => $value ) {
				$this->item->{$key} = $value;
			}
			if ( $this->tamper_item_after_update ) {
				$this->pending_item_readback_tamper = true;
			}
		}
		return 1;
	}
	public function insert( $table, $data ) {
		if ( str_contains( $table, 'collection_relationships' ) ) {
			$this->collection_events[] = 'insert:' . $data['collection_id'];
		}
		if ( false !== strpos( $table, 'item_author_relationships' ) ) $this->author_relations[] = array_merge( $data, array( 'id' => 20 + count( $this->author_relations ) ) );
		elseif ( false !== strpos( $table, 'term_relationships' ) ) $this->term_relations[] = (int) $data['term_id'];
		elseif ( false !== strpos( $table, 'collection_relationships' ) ) $this->collection_relations[] = (int) $data['collection_id'];
		return 1;
	}
	public function delete( $table, $where ) {
		if ( str_contains( $table, 'collection_relationships' ) ) {
			$this->collection_events[] = 'delete:' . $where['collection_id'];
		}
		if ( false !== strpos( $table, 'item_author_relationships' ) ) $this->author_relations = array_values( array_filter( $this->author_relations, static function ( $row ) use ( $where ) { return (int) $row['id'] !== (int) ( $where['id'] ?? 0 ); } ) );
		elseif ( false !== strpos( $table, 'term_relationships' ) ) $this->term_relations = array_values( array_filter( $this->term_relations, static function ( $id ) use ( $where ) { return (int) $id !== (int) ( $where['term_id'] ?? 0 ); } ) );
		elseif ( false !== strpos( $table, 'collection_relationships' ) ) $this->collection_relations = array_values( array_filter( $this->collection_relations, static function ( $id ) use ( $where ) { return (int) $id !== (int) ( $where['collection_id'] ?? 0 ); } ) );
		return 1;
	}
}

$GLOBALS['item_command_events'] = array();
$GLOBALS['item_command_cache_bumps'] = 0;
$GLOBALS['item_command_localization_calls'] = array();
$GLOBALS['item_command_localization_result'] = 1;
$GLOBALS['wpdb'] = new Item_Command_Test_DB();
$GLOBALS['wpdb']->item = (object) array(
	'id' => 23,
	'content_revision' => 4,
	'author_id' => 8,
	'status' => 'publish',
	'visibility' => 'private',
	'lms_mode' => 0,
	'is_recommendation' => 0,
	'title' => 'Old title',
	'description' => 'Old description',
	'date_display' => '1983',
	'date_start' => '1983-01-01 00:00:00',
	'date_end' => '1983-12-31 00:00:00',
	'publisher' => 'Old publisher',
	'container_title' => '',
	'identifier_1' => null,
	'identifier_2' => '',
	'part_detail_1' => '',
	'part_detail_2' => '',
	'extent' => '',
);
$GLOBALS['wpdb']->authors = array(
	2 => array( 'id' => 2, 'name' => 'Existing Author' ),
	3 => array( 'id' => 3, 'name' => 'New Author' ),
	4 => array( 'id' => 4, 'name' => 'Fourth Author' ),
);
$GLOBALS['wpdb']->author_relations = array( array( 'id' => 10, 'item_id' => 23, 'author_id' => 2, 'author_role' => 'author', 'display_name' => null, 'sort_order' => 0 ) );
$GLOBALS['wpdb']->terms = array( 31 => array( 'term_id' => 31, 'taxonomy' => 'content_category', 'name' => 'Research' ), 32 => array( 'term_id' => 32, 'taxonomy' => 'content_category', 'name' => 'History' ) );
$GLOBALS['wpdb']->term_relations = array( 31 );
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-group-adapter.php';
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-item-command-service.php';

function item_command_assert( $condition, $message ) {
	if ( $condition ) return;
	fwrite( STDERR, "FAIL: {$message}\n" );
	exit( 1 );
}

$normalized = Free_Library_Item_Command_Service::normalize_patch( array( 'expected_revision' => 4, 'title' => '  New title  ', 'description' => '<b>New</b>' ) );
item_command_assert( ! is_wp_error( $normalized ) && 4 === $normalized['expected_revision'] && 'New title' === $normalized['title'], 'patch normalization accepts positive revisions and sanitizes strings' );
item_command_assert( is_wp_error( Free_Library_Item_Command_Service::normalize_patch( array( 'expected_revision' => true, 'title' => 'x' ) ) ), 'boolean revisions are rejected' );
item_command_assert( is_wp_error( Free_Library_Item_Command_Service::normalize_patch( array( 'expected_revision' => 4, 'unknown' => 'x' ) ) ), 'unknown fields are rejected' );
item_command_assert( is_wp_error( Free_Library_Item_Command_Service::normalize_patch( array( 'expected_revision' => 4, 'title' => null ) ) ), 'null fields are rejected' );
foreach ( array( 'identifier_1', 'identifier_2', 'part_detail_1', 'part_detail_2', 'extent', 'date_display' ) as $bounded_field ) {
	$width = 'date_display' === $bounded_field ? 255 : 50;
	item_command_assert( ! is_wp_error( Free_Library_Item_Command_Service::normalize_patch( array( 'expected_revision' => 4, $bounded_field => str_repeat( 'a', $width ) ) ) ), 'a field at its column width is accepted: ' . $bounded_field );
	$over_long = Free_Library_Item_Command_Service::normalize_patch( array( 'expected_revision' => 4, $bounded_field => str_repeat( 'a', $width + 1 ) ) );
	item_command_assert( is_wp_error( $over_long ) && 'item_command_invalid_field' === $over_long->get_error_code() && $bounded_field === $over_long->get_error_data()['field'], 'a field over its column width is a finite 400: ' . $bounded_field );
}
item_command_assert( ! is_wp_error( Free_Library_Item_Command_Service::normalize_patch( array( 'expected_revision' => 4, 'extent' => str_repeat( '名', 50 ) ) ) ), 'column widths count characters, not bytes' );
$date_end_patch_cases = array(
	array(
		'value'    => '2024-02-29',
		'expected' => '2024-02-29 00:00:00',
	),
	array(
		'value'    => '2024-02-29T23:59:59',
		'expected' => '2024-02-29 23:59:59',
	),
	array(
		'value'    => '',
		'expected' => null,
	),
);
foreach ( $date_end_patch_cases as $case ) {
	$date_end_normalized = Free_Library_Item_Command_Service::normalize_patch(
		array(
			'expected_revision' => 1,
			'date_end'          => $case['value'],
		)
	);
	item_command_assert(
		! is_wp_error( $date_end_normalized ) && $case['expected'] === $date_end_normalized['date_end'],
		'Date-end PATCH normalizes accepted endpoint and clear forms.'
	);
}
foreach (
	array( '2023-02-29', '2024-01-01T00:00:00Z', '2024-01-01 00:00:00.1', '2024-02', ' 2024-02-29' )
	as $invalid_date_end
) {
	item_command_assert(
		is_wp_error(
			Free_Library_Item_Command_Service::normalize_patch(
				array(
					'expected_revision' => 1,
					'date_end'          => $invalid_date_end,
				)
			)
		),
		'Date-end PATCH rejects malformed or repaired endpoint input.'
	);
}
item_command_assert(
	is_wp_error(
		Free_Library_Item_Command_Service::normalize_patch(
			array(
				'expected_revision' => 1,
				'date_end'          => null,
			)
		)
	),
	'Date-end PATCH retains its string-only transport contract.'
);
item_command_assert( is_wp_error( Free_Library_Item_Command_Service::normalize_relations( array( 'expected_revision' => 4, 'family' => 'taxonomies', 'mode' => 'add', 'taxonomy' => 'content_category', 'values' => array( 'term' => 31 ) ) ) ), 'associative relation values are rejected' );
$role20 = str_repeat( 'r', 20 );
$credit255 = str_repeat( '名', 255 );
item_command_assert( ! is_wp_error( Free_Library_Item_Command_Service::normalize_relations( array( 'expected_revision' => 4, 'family' => 'authors', 'mode' => 'add', 'values' => array( array( 'author_id' => 2, 'role' => $role20, 'display_name' => $credit255 ) ) ) ) ), 'storage-width role and Unicode print credit boundaries accept 20 and 255 characters' );
item_command_assert( is_wp_error( Free_Library_Item_Command_Service::normalize_relations( array( 'expected_revision' => 4, 'family' => 'authors', 'mode' => 'add', 'values' => array( array( 'author_id' => 2, 'role' => $role20 . 'r' ) ) ) ) ), 'author roles over 20 characters are rejected' );
item_command_assert( is_wp_error( Free_Library_Item_Command_Service::normalize_relations( array( 'expected_revision' => 4, 'family' => 'authors', 'mode' => 'add', 'values' => array( array( 'author_id' => 2, 'role' => 'author', 'display_name' => $credit255 . '名' ) ) ) ) ), 'Unicode print credits over 255 characters are rejected' );

$service = new Free_Library_Item_Command_Service();
$preview = $service->preview_patch( 23, array( 'expected_revision' => 4, 'title' => 'New title' ), 91 );
item_command_assert( ! is_wp_error( $preview ) && true === $preview['preview'] && true === $preview['changed'] && 4 === $preview['content_revision'], 'preview reports normalized changes without mutation' );
item_command_assert( 0 === count( $GLOBALS['wpdb']->updates ) && 0 === $GLOBALS['item_command_cache_bumps'], 'preview performs no write or cache invalidation' );

$result = $service->patch_item( 23, array( 'expected_revision' => 4, 'title' => 'New title', 'date_display' => '' ), 91 );
item_command_assert( ! is_wp_error( $result ) && true === $result['changed'] && 5 === $result['content_revision'], 'patch applies one revisioned item update' );
item_command_assert( null === $GLOBALS['wpdb']->item->date_start && '1983-12-31 00:00:00' === $GLOBALS['wpdb']->item->date_end, 'explicit empty display date clears only the derived date' );
item_command_assert( 1 === count( $GLOBALS['item_command_localization_calls'] ) && 1 === $GLOBALS['item_command_cache_bumps'], 'title change requires localization stale write before commit' );
$stale_call = $GLOBALS['item_command_localization_calls'][0];
item_command_assert(
	'' !== (string) ( $stale_call[2] ?? '' ) && ( $stale_call[1] ?? '' ) !== ( $stale_call[2] ?? '' ),
	'a title patch hands the after-text source hash to the localization record'
);

$noop = $service->patch_item( 23, array( 'expected_revision' => 5, 'title' => 'New title' ), 91 );
item_command_assert( ! is_wp_error( $noop ) && false === $noop['changed'] && 5 === $noop['content_revision'], 'same normalized value is a zero-write no-op' );
item_command_assert( 1 === count( $GLOBALS['wpdb']->updates ) && 1 === $GLOBALS['item_command_cache_bumps'], 'no-op does not bump cache or write again' );

$denied = $service->preview_patch( 23, array( 'expected_revision' => 5, 'title' => 'Denied' ), 0 );
item_command_assert( is_wp_error( $denied ) && 'rest_forbidden' === $denied->get_error_code(), 'actor zero never falls back to the current user' );

$relations = Free_Library_Item_Command_Service::normalize_relations( array( 'expected_revision' => 5, 'family' => 'authors', 'mode' => 'add', 'values' => array( array( 'author_id' => 3, 'role' => 'author' ) ) ) );
item_command_assert( ! is_wp_error( $relations ) && 'author' === $relations['values'][0]['role'], 'author relation normalization supplies the default role' );
item_command_assert( is_wp_error( Free_Library_Item_Command_Service::normalize_relations( array( 'expected_revision' => 5, 'family' => 'authors', 'mode' => 'remove', 'values' => array( array( 'author_id' => 3, 'display_name' => null ) ) ) ) ), 'remove author relations reject print-credit fields' );

$GLOBALS['wpdb']->relation_target_reads = 0;
$relation_targets_method = new ReflectionMethod( Free_Library_Item_Command_Service::class, 'relation_targets' );
$batched_targets = $relation_targets_method->invoke(
	$service,
	array(
		'family' => 'authors',
		'values' => array(
			array( 'author_id' => 2, 'role' => 'author' ),
			array( 'author_id' => 3, 'role' => 'editor' ),
			array( 'author_id' => 4, 'role' => 'translator' ),
			array( 'author_id' => 3, 'role' => 'translator' ),
		),
	),
	false
);
item_command_assert( is_array( $batched_targets ) && 1 === $GLOBALS['wpdb']->relation_target_reads, 'relation targets are read with one prepared query per family, not one per value' );
item_command_assert( isset( $batched_targets['3:editor'], $batched_targets['3:translator'] ) && $batched_targets['3:editor'] === $batched_targets['3:translator'], 'one target row serves every requested author role' );

$replace = $service->update_relations( 23, array( 'expected_revision' => 5, 'family' => 'authors', 'mode' => 'replace', 'values' => array( array( 'author_id' => 3, 'role' => 'author', 'display_name' => 'New Author' ) ) ), 91 );
item_command_assert( ! is_wp_error( $replace ) && true === $replace['changed'] && 6 === $replace['content_revision'], 'author replacement changes one relation revision' );
item_command_assert( 1 === count( $GLOBALS['wpdb']->author_relations ) && 3 === (int) $GLOBALS['wpdb']->author_relations[0]['author_id'] && 'New Author' === $GLOBALS['wpdb']->author_relations[0]['display_name'], 'author replacement preserves the canonical relation shape and print credit' );
item_command_assert( 'New Author' === $GLOBALS['wpdb']->item->item_author, 'author replacement rebuilds the legacy item_author projection' );

$GLOBALS['wpdb']->author_relations[0]['sort_order'] = 7;
$GLOBALS['wpdb']->author_relations[0]['display_name'] = 'Print Credit';
$add = $service->update_relations( 23, array( 'expected_revision' => 6, 'family' => 'authors', 'mode' => 'add', 'values' => array( array( 'author_id' => 4, 'role' => 'editor' ) ) ), 91 );
item_command_assert( ! is_wp_error( $add ) && 7 === $add['content_revision'] && 2 === count( $GLOBALS['wpdb']->author_relations ) && 8 === (int) $GLOBALS['wpdb']->author_relations[1]['sort_order'] && 'Print Credit, Fourth Author' === $GLOBALS['wpdb']->item->item_author, 'author add appends after sparse existing sort order and prefers print credit' );

$category = $service->update_relations( 23, array( 'expected_revision' => 7, 'family' => 'taxonomies', 'mode' => 'replace', 'taxonomy' => 'content_category', 'values' => array( 32 ) ), 91 );
item_command_assert( ! is_wp_error( $category ) && 8 === $category['content_revision'] && array( 32 ) === $GLOBALS['wpdb']->term_relations && 'Print Credit, Fourth Author' === $GLOBALS['wpdb']->item->item_author && 'Print Credit' === $GLOBALS['wpdb']->author_relations[0]['display_name'], 'category replacement preserves print credit projection and author relation' );

$category_remove = $service->update_relations( 23, array( 'expected_revision' => 8, 'family' => 'taxonomies', 'mode' => 'remove', 'taxonomy' => 'content_category', 'values' => array( 32 ) ), 91 );
item_command_assert( ! is_wp_error( $category_remove ) && 9 === $category_remove['content_revision'] && array() === $GLOBALS['wpdb']->term_relations && 'Print Credit, Fourth Author' === $GLOBALS['wpdb']->item->item_author, 'category remove preserves print credit projection' );

$GLOBALS['wpdb']->collections = array( 41 => array( 'id' => 41, 'author_id' => 91, 'bp_group_id' => 0 ) );
$collection = $service->update_relations( 23, array( 'expected_revision' => 9, 'family' => 'collections', 'mode' => 'add', 'values' => array( 41 ) ), 91 );
item_command_assert( ! is_wp_error( $collection ) && 10 === $collection['content_revision'] && array( 41 ) === $GLOBALS['wpdb']->collection_relations && 'Print Credit, Fourth Author' === $GLOBALS['wpdb']->item->item_author && 'Print Credit' === $GLOBALS['wpdb']->author_relations[0]['display_name'], 'collection mutation preserves print credit projection and author relation' );

$GLOBALS['wpdb']->tamper_term_readback_after = 1;
$readback_failure = $service->update_relations( 23, array( 'expected_revision' => 10, 'family' => 'taxonomies', 'mode' => 'add', 'taxonomy' => 'content_category', 'values' => array( 31 ) ), 91 );
item_command_assert( is_wp_error( $readback_failure ) && 'item_command_readback_failed' === $readback_failure->get_error_code(), 'relation readback mismatch fails the command' );
item_command_assert( in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $GLOBALS['wpdb']->queries, true ), 'relation readback failure rolls back the transaction' );

$stale_error                                 = new WP_Error( 'localization_stale_write_failed', 'The localization stale state could not be updated.', array( 'status' => 500 ) );
$GLOBALS['item_command_localization_result'] = $stale_error;
$GLOBALS['wpdb']->queries                    = array();
$cache_before                                = $GLOBALS['item_command_cache_bumps'];
$stale_failure                               = $service->patch_item(
	23,
	array(
		'expected_revision' => (int) $GLOBALS['wpdb']->item->content_revision,
		'title'             => 'Required stale write failure',
	),
	91
);
item_command_assert( $stale_error === $stale_failure, 'command returns the original stale-marker error' );
item_command_assert( in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $GLOBALS['wpdb']->queries, true ) && ! in_array( 'COMMIT', $GLOBALS['wpdb']->queries, true ), 'command stale failure rolls back its owned transaction without committing' );
item_command_assert( $cache_before === $GLOBALS['item_command_cache_bumps'], 'command stale failure does not invalidate cache' );
$GLOBALS['item_command_localization_result'] = 1;

$GLOBALS['wpdb']->item                      = (object) array(
	'id'                => 55,
	'content_revision'  => 1,
	'author_id'         => 8,
	'status'            => 'publish',
	'visibility'        => 'private',
	'lms_mode'          => 0,
	'is_recommendation' => 0,
	'title'             => 'Endpoint fixture',
	'description'       => 'Endpoint description',
	'date_display'      => '1983',
	'date_start'        => '1983-01-01 00:00:00',
	'date_end'          => '1983-12-31 00:00:00',
	'publisher'         => 'Endpoint publisher',
);
$GLOBALS['wpdb']->updates                   = array();
$GLOBALS['wpdb']->queries                   = array();
$GLOBALS['wpdb']->transaction_item_snapshot = null;
$GLOBALS['wpdb']->fail_next_item_update     = true;
$update_failure                             = $service->patch_item(
	55,
	array(
		'expected_revision' => 1,
		'date_end'          => '2024-02-29',
	),
	91
);
item_command_assert( is_wp_error( $update_failure ) && 'item_command_write_failed' === $update_failure->get_error_code(), 'A failed endpoint update returns the existing finite write failure.' );
item_command_assert( '1983-12-31 00:00:00' === $GLOBALS['wpdb']->item->date_end && 1 === $GLOBALS['wpdb']->item->content_revision, 'A failed endpoint update preserves the endpoint preimage and revision.' );
item_command_assert( in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $GLOBALS['wpdb']->queries, true ), 'A failed endpoint update rolls back its owned transaction.' );

$GLOBALS['wpdb']->updates                  = array();
$GLOBALS['wpdb']->queries                  = array();
$GLOBALS['wpdb']->tamper_item_after_update = true;
$readback_failure                          = $service->patch_item(
	55,
	array(
		'expected_revision' => 1,
		'date_end'          => '2024-02-29',
	),
	91
);
item_command_assert( is_wp_error( $readback_failure ) && 'item_command_readback_failed' === $readback_failure->get_error_code(), 'A mismatched endpoint readback returns the existing finite readback failure.' );
item_command_assert( '1983-12-31 00:00:00' === $GLOBALS['wpdb']->item->date_end && 1 === $GLOBALS['wpdb']->item->content_revision, 'Endpoint readback failure rolls back to the exact endpoint preimage and revision.' );
item_command_assert( in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $GLOBALS['wpdb']->queries, true ), 'Endpoint readback failure rolls back its owned transaction.' );

$GLOBALS['wpdb']->item                         = (object) array(
	'id'                => 56,
	'content_revision'  => 1,
	'author_id'         => 8,
	'status'            => 'publish',
	'visibility'        => 'private',
	'lms_mode'          => 0,
	'is_recommendation' => 0,
	'title'             => 'Endpoint fixture',
	'description'       => 'Endpoint description',
	'date_display'      => '1983',
	'date_start'        => '1983-01-01 00:00:00',
	'date_end'          => '1983-12-31 00:00:00',
	'publisher'         => 'Endpoint publisher',
);
$GLOBALS['wpdb']->updates                      = array();
$GLOBALS['wpdb']->queries                      = array();
$GLOBALS['wpdb']->tamper_item_after_update     = false;
$GLOBALS['wpdb']->pending_item_readback_tamper = false;
$GLOBALS['item_command_events']                = array();
$cache_before_date_end                         = $GLOBALS['item_command_cache_bumps'];
$date_end_preview                              = $service->preview_patch(
	56,
	array(
		'expected_revision' => 1,
		'date_end'          => '2024-02-29',
	),
	91
);
item_command_assert( ! is_wp_error( $date_end_preview ) && true === $date_end_preview['changed'] && '2024-02-29 00:00:00' === $date_end_preview['changes']['date_end'], 'Endpoint preview returns normalized changes without writing.' );
item_command_assert( array() === $GLOBALS['wpdb']->updates && $cache_before_date_end === $GLOBALS['item_command_cache_bumps'], 'Endpoint preview leaves the database and cache untouched.' );
$endpoint_effects_before_invalid = count( $GLOBALS['item_command_events'] );
$endpoint_writes_before_invalid  = count( $GLOBALS['wpdb']->updates );
$invalid_endpoint_patch          = $service->patch_item(
	56,
	array(
		'expected_revision' => 1,
		'date_end'          => '2024-02-30',
	),
	91
);
$null_endpoint_patch             = $service->patch_item(
	56,
	array(
		'expected_revision' => 1,
		'date_end'          => null,
	),
	91
);
item_command_assert( is_wp_error( $invalid_endpoint_patch ) && is_wp_error( $null_endpoint_patch ), 'Invalid and null endpoint patches are refused.' );
item_command_assert( count( $GLOBALS['item_command_events'] ) === $endpoint_effects_before_invalid && count( $GLOBALS['wpdb']->updates ) === $endpoint_writes_before_invalid, 'Invalid and null endpoint patches refuse before locks, transactions, or writes.' );
$endpoint_day = $service->patch_item(
	56,
	array(
		'expected_revision' => 1,
		'date_end'          => '2024-02-29',
	),
	91
);
item_command_assert( ! is_wp_error( $endpoint_day ) && 2 === $endpoint_day['content_revision'] && '2024-02-29 00:00:00' === $GLOBALS['wpdb']->item->date_end, 'PATCH persists a canonical day endpoint and advances one revision.' );
item_command_assert( '1983' === $GLOBALS['wpdb']->item->date_display && '1983-01-01 00:00:00' === $GLOBALS['wpdb']->item->date_start && 'Endpoint publisher' === $GLOBALS['wpdb']->item->publisher, 'Endpoint-only PATCH leaves display date, derived sort date, and publisher unchanged.' );
$endpoint_noop_writes = count( $GLOBALS['wpdb']->updates );
$endpoint_noop        = $service->patch_item(
	56,
	array(
		'expected_revision' => 2,
		'date_end'          => '2024-02-29 00:00:00',
	),
	91
);
item_command_assert( ! is_wp_error( $endpoint_noop ) && false === $endpoint_noop['changed'] && 2 === $endpoint_noop['content_revision'] && count( $GLOBALS['wpdb']->updates ) === $endpoint_noop_writes, 'Equivalent day/midnight endpoint is a no-op.' );
$endpoint_datetime = $service->patch_item(
	56,
	array(
		'expected_revision' => 2,
		'date_end'          => '2025-03-04T12:13:14',
	),
	91
);
item_command_assert( ! is_wp_error( $endpoint_datetime ) && 3 === $endpoint_datetime['content_revision'] && '2025-03-04 12:13:14' === $GLOBALS['wpdb']->item->date_end, 'PATCH canonicalizes T-separated full date-times.' );
$endpoint_clear = $service->patch_item(
	56,
	array(
		'expected_revision' => 3,
		'date_end'          => '',
	),
	91
);
item_command_assert( ! is_wp_error( $endpoint_clear ) && 4 === $endpoint_clear['content_revision'] && null === $GLOBALS['wpdb']->item->date_end, 'Empty endpoint PATCH clears the nullable column.' );
$endpoint_clear_noop = $service->patch_item(
	56,
	array(
		'expected_revision' => 4,
		'date_end'          => '',
	),
	91
);
item_command_assert( ! is_wp_error( $endpoint_clear_noop ) && false === $endpoint_clear_noop['changed'] && 4 === $endpoint_clear_noop['content_revision'], 'Clearing an already-null endpoint is a no-op.' );
$endpoint_stale_writes = count( $GLOBALS['wpdb']->updates );
$stale_endpoint        = $service->patch_item(
	56,
	array(
		'expected_revision' => 3,
		'date_end'          => '2026-07-08',
	),
	91
);
item_command_assert( is_wp_error( $stale_endpoint ) && 'item_revision_conflict' === $stale_endpoint->get_error_code(), 'Stale endpoint patches preserve the existing revision conflict.' );
item_command_assert( null === $GLOBALS['wpdb']->item->date_end && 4 === $GLOBALS['wpdb']->item->content_revision && count( $GLOBALS['wpdb']->updates ) === $endpoint_stale_writes, 'Stale endpoint PATCH leaves endpoint, revision, and write count unchanged.' );


// Exercise the actual command's collection protocol with native-like ordered reads.
$collection_base_item = clone $GLOBALS['wpdb']->item;
/**
 * Reset the disposable collection command fixture.
 *
 * @param object $base Canonical item preimage.
 * @return Item_Command_Test_DB
 */
function item_command_collection_reset( $base ) {
	$db                         = new Item_Command_Test_DB();
	$db->item                   = clone $base;
	$db->item->author_id        = '91';
	$db->item->content_revision = 1;
	$db->authors                = array();
	$db->author_relations       = array();
	$db->collections            = array(
		41 => array(
			'id'          => '41',
			'author_id'   => '91',
			'bp_group_id' => '0',
		),
		42 => array(
			'id'          => '42',
			'author_id'   => '99',
			'bp_group_id' => '301',
		),
		43 => array(
			'id'          => '43',
			'author_id'   => '99',
			'bp_group_id' => '302',
		),
		44 => array(
			'id'          => '44',
			'author_id'   => '91',
			'bp_group_id' => '0',
		),
		45 => array(
			'id'          => '45',
			'author_id'   => '99',
			'bp_group_id' => '401',
		),
		46 => array(
			'id'          => '46',
			'author_id'   => '99',
			'bp_group_id' => '402',
		),
		47 => array(
			'id'          => '47',
			'author_id'   => '99',
			'bp_group_id' => '401',
		),
	);
	$db->collection_relations   = array( 41 );
	// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- This isolated fixture must substitute its disposable wpdb mock.
	$GLOBALS['wpdb']                       = $db;
	$GLOBALS['item_command_editor']        = false;
	$GLOBALS['item_command_member']        = false;
	$GLOBALS['item_command_group_calls']   = array();
	$GLOBALS['item_command_manager_calls'] = 0;
	$GLOBALS['item_command_group_members']  = array();
	$GLOBALS['item_command_group_managers'] = array();
	$GLOBALS['item_command_group_mods']     = array();
	$GLOBALS['item_command_edit_denied']    = false;
	return $db;
}
/**
 * Invoke the actual command with the current revision.
 *
 * @param Free_Library_Item_Command_Service $service Production service.
 * @param Item_Command_Test_DB              $db Disposable database.
 * @param string                            $collection_mode Mutation mode.
 * @param int[]                             $values Requested identifiers.
 * @param bool                              $preview Whether to preview.
 * @return array|WP_Error
 */
function item_command_collection_command( $service, $db, $collection_mode, $values, $preview = false ) {
	$data = array(
		'expected_revision' => (int) $db->item->content_revision,
		'family'            => 'collections',
		'mode'              => $collection_mode,
		'values'            => $values,
	);
	return $preview ? $service->preview_relations( (int) $db->item->id, $data, 91 ) : $service->update_relations( (int) $db->item->id, $data, 91 );
}
$db                             = item_command_collection_reset( $collection_base_item );
$GLOBALS['item_command_member'] = true;
$GLOBALS['item_command_group_managers']['91:301'] = true;
$result                         = item_command_collection_command( $service, $db, 'add', array( 44, 42 ) );
item_command_assert( ! is_wp_error( $result ) && array( 41, 42, 44 ) === $db->collection_relations, 'D2 add preserves current and accepts current group management authority' );
item_command_assert( str_contains( $db->collection_events[0], 'LIMIT 201' ) && ! str_contains( $db->collection_events[0], 'FOR UPDATE' ) && str_contains( $db->collection_events[1], 'IN (41, 42, 44) ORDER BY id ASC FOR UPDATE' ) && str_contains( $db->collection_events[2], 'ORDER BY collection_id ASC LIMIT 201 FOR UPDATE' ) && 'insert:42' === $db->collection_events[3], 'D2 inverted input locks sorted union before relations and DML' );
item_command_assert( $GLOBALS['item_command_manager_calls'] > 0 && array() === $GLOBALS['item_command_group_calls'], 'D2 uses current group management authority for a group collection target' );
foreach ( array( 'replace', 'remove' ) as $collection_mode ) {
	$db                             = item_command_collection_reset( $collection_base_item );
	$db->collection_relations       = array( 41, 42 );
	$GLOBALS['item_command_member'] = true;
	$GLOBALS['item_command_group_managers']['91:301'] = true;
	$result                         = item_command_collection_command( $service, $db, $collection_mode, 'replace' === $collection_mode ? array( 44 ) : array( 42 ) );
	item_command_assert( ! is_wp_error( $result ) && ( 'replace' === $collection_mode ? array( 44 ) : array( 41 ) ) === $db->collection_relations, 'D2 current removal preserves ' . $collection_mode . ' behavior' );
}
$db     = item_command_collection_reset( $collection_base_item );
$GLOBALS['item_command_group_managers']['91:301'] = true;
$result = item_command_collection_command( $service, $db, 'add', array( 42 ) );
item_command_assert( ! is_wp_error( $result ) && array( 41, 42 ) === $db->collection_relations, 'A current group manager may manage a group collection target' );
$db     = item_command_collection_reset( $collection_base_item );
$result = item_command_collection_command( $service, $db, 'add', array( 42 ) );
item_command_assert( is_wp_error( $result ) && 'rest_forbidden' === $result->get_error_code() && array( 41 ) === $db->collection_relations, 'An ordinary group member without collection management authority is denied' );
$db                       = item_command_collection_reset( $collection_base_item );
$db->collection_relations = array( 42 );
$result                   = item_command_collection_command( $service, $db, 'replace', array( 41 ) );
item_command_assert( is_wp_error( $result ) && 'rest_forbidden' === $result->get_error_code() && array( 42 ) === $db->collection_relations, 'Removing an unauthorized current collection fails without replacing it' );
foreach ( array( 'add', 'remove', 'replace' ) as $collection_mode ) {
	$db                             = item_command_collection_reset( $collection_base_item );
	$GLOBALS['item_command_editor'] = true;
	$result                         = item_command_collection_command( $service, $db, $collection_mode, array( 99 ) );
	item_command_assert( is_wp_error( $result ) && 'item_command_relation_target_not_found' === $result->get_error_code() && array( 41 ) === $db->collection_relations, 'Every missing explicit D2 target retains the existing error: ' . $collection_mode );
}
$db                       = item_command_collection_reset( $collection_base_item );
$db->collection_relations = array( 99 );
$result                   = item_command_collection_command( $service, $db, 'replace', array( 41 ) );
item_command_assert( is_wp_error( $result ) && 'item_command_read_failed' === $result->get_error_code() && array( 99 ) === $db->collection_relations, 'Orphan current relations fail closed rather than disappearing through a join' );
foreach ( array( 'false', 'diagnostic', 'throw', 'non_list', 'row_array', 'missing_field', 'bad_id', 'duplicate', 'foreign_id', 'bad_author', 'bad_group' ) as $fault ) {
	$db                   = item_command_collection_reset( $collection_base_item );
	$db->collection_fault = $fault;
	$result               = item_command_collection_command( $service, $db, 'replace', array( 44 ) );
	item_command_assert( is_wp_error( $result ) && 'item_command_read_failed' === $result->get_error_code() && array( 41 ) === $db->collection_relations && 1 === $db->item->content_revision && 2 === count( $db->collection_events ), 'Collection lock fault fails before relation locks or DML with original revision: ' . $fault );
}
foreach ( array( 'duplicate', 'non_list', 'zero', 'leading_zero', 'float', 'overflow', 'too_many', 'drift', 'locked_false', 'locked_diagnostic', 'locked_throw' ) as $fault ) {
	$db                          = item_command_collection_reset( $collection_base_item );
	$db->collection_census_fault = $fault;
	$result                      = item_command_collection_command( $service, $db, 'replace', array( 44 ) );
	item_command_assert( is_wp_error( $result ) && 'item_command_read_failed' === $result->get_error_code() && array( 41 ) === $db->collection_relations && 1 === $db->item->content_revision, 'Unverifiable D2 census preserves relation and item preimages: ' . $fault );
	item_command_assert(
		array() === array_values(
			array_filter(
				$db->collection_events,
				static function ( $event ) {
					return str_starts_with( $event, 'insert:' ) || str_starts_with( $event, 'delete:' );
				}
			)
		),
		'Unverifiable D2 census fails before DML: ' . $fault
	);
}
$db                          = item_command_collection_reset( $collection_base_item );
$db->collection_census_fault = 'union_limit';
$result                      = item_command_collection_command( $service, $db, 'replace', range( 42, 241 ) );
item_command_assert( is_wp_error( $result ) && 'item_command_relation_limit' === $result->get_error_code() && 400 === (int) ( $result->get_error_data()['status'] ?? 0 ) && array( 41 ) === $db->collection_relations && 1 === $db->item->content_revision, 'An oversized collection union is a finite 400 instead of a server read failure.' );
$db = item_command_collection_reset( $collection_base_item );
$oversized_union = item_command_collection_command( $service, $db, 'replace', range( 42, 241 ) );
item_command_assert(
	is_wp_error( $oversized_union )
		&& 'item_command_relation_limit' === $oversized_union->get_error_code()
		&& 400 === ( $oversized_union->get_error_data()['status'] ?? 0 )
		&& array( 41 ) === $db->collection_relations
		&& 1 === $db->item->content_revision,
	'An oversized collection union is a finite 400 before the bounded locking read.'
);
$db                          = item_command_collection_reset( $collection_base_item );
$db->collection_census_fault = 'postimage_drift';
$result                      = item_command_collection_command( $service, $db, 'replace', array( 44 ) );
item_command_assert( is_wp_error( $result ) && 'item_command_readback_failed' === $result->get_error_code() && array( 41 ) === $db->collection_relations && 1 === $db->item->content_revision && in_array( 'insert:44', $db->collection_events, true ), 'D2 exact postimage mismatch rolls back relation DML and item revision.' );
$db                 = item_command_collection_reset( $collection_base_item );
$collection_preview = item_command_collection_command( $service, $db, 'add', array( 44 ), true );
item_command_assert( ! is_wp_error( $collection_preview ) && array( 41 ) === $db->collection_relations && array() === $db->queries, 'D2 dry-run retains relation preimage and starts no transaction' );
foreach ( $db->collection_events as $query ) {
	item_command_assert( ! str_contains( $query, 'FOR UPDATE' ), 'Dry-run takes no exclusive row locks' );
}

// Relations collection authority requires item authority for additions and
// current collection management authority for the target collection.
$db = item_command_collection_reset( $collection_base_item );
$db->item->author_id = 8;
$db->collection_relations = array( 45 );
$GLOBALS['item_command_group_managers']['91:401'] = true;
$GLOBALS['item_command_group_members']['91:402'] = true;
$result = item_command_collection_command( $service, $db, 'add', array( 46 ) );
item_command_assert( is_wp_error( $result ) && 'rest_forbidden' === $result->get_error_code() && array( 45 ) === $db->collection_relations, 'A manager of the item group who is only a member of another group cannot add the item to that group collection' );

$db = item_command_collection_reset( $collection_base_item );
$db->item->author_id = 8;
$db->collection_relations = array( 45 );
$GLOBALS['item_command_group_managers']['91:402'] = true;
$GLOBALS['item_command_edit_denied'] = true;
$result = item_command_collection_command( $service, $db, 'add', array( 46 ) );
item_command_assert( is_wp_error( $result ) && 'rest_forbidden' === $result->get_error_code() && array( 45 ) === $db->collection_relations, 'Target collection management alone cannot add an item the actor has no item authority over' );

$db = item_command_collection_reset( $collection_base_item );
$db->item->author_id = 8;
$db->collection_relations = array( 45 );
$GLOBALS['item_command_group_managers']['91:401'] = true;
$result = item_command_collection_command( $service, $db, 'add', array( 47 ) );
item_command_assert( ! is_wp_error( $result ) && array( 45, 47 ) === $db->collection_relations, 'A manager of the group the item already belongs to may add it to another collection of that same group' );

$db = item_command_collection_reset( $collection_base_item );
$db->item->author_id = 91;
$db->collections[45]['author_id'] = '91';
$db->collection_relations = array();
$result = item_command_collection_command( $service, $db, 'add', array( 45 ) );
item_command_assert( is_wp_error( $result ) && 'rest_forbidden' === $result->get_error_code() && array() === $db->collection_relations, 'A collection author who lost group management cannot add an item to the group collection' );

$db = item_command_collection_reset( $collection_base_item );
$db->item->author_id = 91;
$db->collections[45]['author_id'] = '91';
$db->collection_relations = array( 45 );
$result = item_command_collection_command( $service, $db, 'remove', array( 45 ) );
item_command_assert( is_wp_error( $result ) && 'rest_forbidden' === $result->get_error_code() && array( 45 ) === $db->collection_relations, 'A collection author who lost group management cannot remove an item from the group collection' );

// Where people keep shelves of their own (ADR-0226), somebody else's private shelf is not there for a librarian, and stays as it is.
$GLOBALS['item_command_options'] = array( 'free_library_own_works' => 'on' );
foreach ( array( 'replace' => array( 41, 48 ), 'remove' => array( 48 ), 'add' => array( 41, 44, 48 ) ) as $collection_mode => $left ) {
	$db                             = item_command_collection_reset( $collection_base_item );
	$GLOBALS['item_command_editor'] = true;
	$db->item->visibility           = 'public';
	$db->collections[48]            = array( 'id' => '48', 'author_id' => '99', 'bp_group_id' => '0', 'visibility' => 'private' );
	$db->collection_relations       = array( 41, 48 );
	$result                         = item_command_collection_command( $service, $db, $collection_mode, array( 'add' === $collection_mode ? 44 : 41 ) );
	sort( $db->collection_relations );
	item_command_assert( ! is_wp_error( $result ) && $left === $db->collection_relations, 'somebody else\'s private shelf keeps its work: ' . $collection_mode );
	item_command_assert( ! is_wp_error( $result ) && ! str_contains( (string) json_encode( $result ), '48' ), 'and is not named: ' . $collection_mode );
	$result = item_command_collection_command( $service, $db, $collection_mode, array( 48 ) );
	$gone   = item_command_collection_command( $service, $db, 'add', array( 4999 ) );
	item_command_assert( is_wp_error( $result ) && is_wp_error( $gone ) && array( $gone->code, $gone->message, $left ) === array( $result->code, $result->message, $db->collection_relations ), 'naming it is answered as if there were none: ' . $collection_mode );
}
$GLOBALS['item_command_options'] = array();

/**
 * Reset one visibility patch fixture with explicit publication state.
 *
 * @param string $visibility Stored visibility.
 * @param bool   $editor Whether the explicit actor is an editor.
 * @param int    $revision Stored content revision.
 * @return Item_Command_Test_DB Disposable fixture.
 */
function item_command_visibility_reset( $visibility, $editor = false, $revision = 7 ) {
	$db                 = new Item_Command_Test_DB();
	$db->item           = (object) array(
		'id'                => 23,
		'content_revision'  => $revision,
		'author_id'         => 8,
		'status'            => 'publish',
		'visibility'        => $visibility,
		'is_unlisted'       => 0,
		'access_level'      => 'default',
		'lms_mode'          => 0,
		'is_recommendation' => 0,
		'extra_data'        => null,
		'title'             => 'Visibility fixture',
		'description'       => 'Stable description',
		'date_display'      => '1983',
		'date_start'        => '1983-01-01 00:00:00',
		'date_end'          => null,
		'publisher'         => 'Stable publisher',
		'container_title'   => '',
		'identifier_1'      => null,
		'identifier_2'      => '',
		'part_detail_1'     => '',
		'part_detail_2'     => '',
		'extent'            => '',
	);
	// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- This isolated fixture must substitute its disposable wpdb mock.
	$GLOBALS['wpdb']                       = $db;
	$GLOBALS['item_command_editor']        = $editor;
	$GLOBALS['item_command_member']        = false;
	$GLOBALS['item_command_group_calls']   = array();
	$GLOBALS['item_command_manager_calls'] = 0;
	$GLOBALS['item_command_events']        = array();
	$GLOBALS['item_command_cache_bumps']   = 0;
	$GLOBALS['item_command_localization_calls']  = array();
	$GLOBALS['item_command_localization_result'] = 1;
	$GLOBALS['item_command_private_transition_error'] = null;
	return $db;
}

$visibility_normalized = Free_Library_Item_Command_Service::normalize_patch( array( 'expected_revision' => 1, 'visibility' => 'private' ) );
item_command_assert( ! is_wp_error( $visibility_normalized ) && 'private' === $visibility_normalized['visibility'], 'Item patch accepts a sparse visibility value' );
item_command_assert( ! is_wp_error( Free_Library_Item_Command_Service::normalize_patch( array( 'expected_revision' => 1, 'visibility' => 'public' ) ) ), 'Item patch accepts public visibility' );
foreach ( array( '', 'internal', 'PUBLIC', true, 1, null, array() ) as $invalid_visibility ) {
	item_command_assert( is_wp_error( Free_Library_Item_Command_Service::normalize_patch( array( 'expected_revision' => 1, 'visibility' => $invalid_visibility ) ) ), 'Item patch rejects invalid visibility values' );
}

$db                                            = item_command_visibility_reset( 'private', true );
$before_visibility                             = clone $db->item;
$visibility_editor_result                      = $service->patch_item( 23, array( 'expected_revision' => 7, 'visibility' => 'public' ), 91 );
item_command_assert( ! is_wp_error( $visibility_editor_result ) && true === $visibility_editor_result['changed'] && 8 === $visibility_editor_result['content_revision'] && array( 'visibility' => 'public' ) === $visibility_editor_result['changes'], 'Editor visibility patch changes only visibility and advances one revision' );
item_command_assert( 'public' === $db->item->visibility && 'Visibility fixture' === $db->item->title && 'publish' === $db->item->status && 'default' === $db->item->access_level && 0 === (int) $db->item->is_unlisted && 'Stable description' === $db->item->description && '1983-01-01 00:00:00' === $db->item->date_start && 'Stable publisher' === $db->item->publisher, 'Visibility patch leaves every unrelated item field unchanged' );
item_command_assert( 1 === count( $db->updates ) && array( 'content_revision', 'date_modified', 'visibility' ) === ( static function ( $keys ) { sort( $keys ); return $keys; } )( array_keys( $db->updates[0][1] ) ) && 1 === $GLOBALS['item_command_cache_bumps'] && ! in_array( 'private_transition:23:private', $GLOBALS['item_command_events'], true ), 'Visibility patch writes only visibility plus metadata, invalidates cache once, and private-to-public skips the private-transition guard' );

$db                         = item_command_visibility_reset( 'private', false );
$public_widening            = $service->patch_item( 23, array( 'expected_revision' => 7, 'visibility' => 'public' ), 91 );
item_command_assert( is_wp_error( $public_widening ) && 'free_library_publication_forbidden' === $public_widening->get_error_code() && 403 === ( $public_widening->get_error_data()['status'] ?? 0 ), 'Non-editor owner widening through visibility patch is refused with 403' );
item_command_assert( 'private' === $db->item->visibility && 7 === $db->item->content_revision && array() === $db->updates && 0 === $GLOBALS['item_command_cache_bumps'], 'Refused visibility widening writes nothing and keeps the revision and cache' );

$private_storage_guard_error = new WP_Error(
	'free_library_private_storage_transition_required',
	'This item has publicly addressable media.',
	array( 'status' => 409, 'item_id' => 23 )
);
$db = item_command_visibility_reset( 'public', false );
$GLOBALS['item_command_private_transition_error'] = $private_storage_guard_error;
$preview_private_transition = $service->preview_patch( 23, array( 'expected_revision' => 7, 'visibility' => 'private' ), 91 );
item_command_assert(
	$preview_private_transition === $private_storage_guard_error
	&& array() === $db->updates
	&& in_array( 'private_transition:23:public', $GLOBALS['item_command_events'], true ),
	'Preview visibility=private returns the private-storage guard refusal unchanged.'
);

$db = item_command_visibility_reset( 'public', false );
$GLOBALS['item_command_private_transition_error'] = $private_storage_guard_error;
$before_private_transition                        = clone $db->item;
$apply_private_transition                         = $service->patch_item( 23, array( 'expected_revision' => 7, 'visibility' => 'private' ), 91 );
item_command_assert(
	$apply_private_transition === $private_storage_guard_error
	&& $before_private_transition == $db->item
	&& array() === $db->updates
	&& 0 === $GLOBALS['item_command_cache_bumps']
	&& in_array( 'private_transition:23:public', $GLOBALS['item_command_events'], true ),
	'Apply visibility=private returns the private-storage guard refusal unchanged and writes nothing.'
);

$db                     = item_command_visibility_reset( 'public', false );
$visibility_narrowing   = $service->patch_item( 23, array( 'expected_revision' => 7, 'visibility' => 'private' ), 91 );
item_command_assert( ! is_wp_error( $visibility_narrowing ) && 8 === $visibility_narrowing['content_revision'] && 'private' === $db->item->visibility && array( 'visibility' => 'private' ) === $visibility_narrowing['changes'] && in_array( 'private_transition:23:public', $GLOBALS['item_command_events'], true ), 'Non-editor owner may narrow a safe public item to private after the storage guard.' );

$db                     = item_command_visibility_reset( 'private', true, 7 );
$stale_visibility       = $service->patch_item( 23, array( 'expected_revision' => 6, 'visibility' => 'public' ), 91 );
item_command_assert( is_wp_error( $stale_visibility ) && 'item_revision_conflict' === $stale_visibility->get_error_code() && 409 === ( $stale_visibility->get_error_data()['status'] ?? 0 ) && 7 === ( $stale_visibility->get_error_data()['content_revision'] ?? 0 ), 'Stale visibility patch returns the command revision conflict' );
item_command_assert( 'private' === $db->item->visibility && array() === $db->updates, 'Stale visibility patch leaves the stored row untouched' );

if ( ! class_exists( 'WP_REST_Controller' ) ) {
	/** Minimal native-like REST controller base. */
	class WP_REST_Controller {}
}
if ( ! class_exists( 'WP_REST_Response' ) ) {
	/** Minimal native-like REST response. */
	final class WP_REST_Response {
		/**
		 * Capture response data and status.
		 *
		 * @param mixed $data Response body.
		 * @param int   $status HTTP status.
		 */
		public function __construct( private $data, private int $status = 200 ) {}
		/**
		 * Return response data.
		 *
		 * @return mixed Response data.
		 */
		public function get_data() { return $this->data; }
		/**
		 * Return response status.
		 *
		 * @return int HTTP status.
		 */
		public function get_status() { return $this->status; }
	}
}
if ( ! class_exists( 'Item_Visibility_Patch_Request' ) ) {
	/** Minimal native-like REST request for the item PATCH route. */
	final class Item_Visibility_Patch_Request implements ArrayAccess {
		/**
		 * Capture matched item identity and JSON body.
		 *
		 * @param int   $id Matched item identity.
		 * @param mixed $body Decoded JSON body.
		 */
		public function __construct( private int $id, private $body ) {}
		/**
		 * Read matched identity.
		 *
		 * @param mixed $offset Request key.
		 * @return mixed Value.
		 */
		public function offsetExists( mixed $offset ): bool { return 'id' === $offset; }
		/**
		 * Read matched identity.
		 *
		 * @param mixed $offset Request key.
		 * @return mixed Value.
		 */
		public function offsetGet( mixed $offset ): mixed { return 'id' === $offset ? $this->id : null; }
		/**
		 * Reject request mutation.
		 *
		 * @param mixed $offset Unused key.
		 * @param mixed $value Unused value.
		 * @return void
		 */
		public function offsetSet( mixed $offset, mixed $value ): void {}
		/**
		 * Reject request mutation.
		 *
		 * @param mixed $offset Unused key.
		 * @return void
		 */
		public function offsetUnset( mixed $offset ): void {}
		/**
		 * Return JSON body.
		 *
		 * @return mixed Body.
		 */
		public function get_json_params() { return $this->body; }
	}
}
require_once dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-items-controller.php';
$controller_reflection = new ReflectionClass( Free_Library_REST_Items_Controller::class );
$items_controller      = $controller_reflection->newInstanceWithoutConstructor();
$db                    = item_command_visibility_reset( 'private', true );
$rest_patch            = $items_controller->patch_item( new Item_Visibility_Patch_Request( 23, array( 'expected_revision' => 7, 'visibility' => 'public' ) ) );
item_command_assert( $rest_patch instanceof WP_REST_Response && 200 === $rest_patch->get_status() && 'item_patch' === $rest_patch->get_data()['command'] && array( 'visibility' => 'public' ) === $rest_patch->get_data()['changes'] && 8 === $rest_patch->get_data()['content_revision'], 'REST item PATCH dispatches a sparse visibility change through the command service' );
item_command_assert( 'public' === $db->item->visibility && 'Visibility fixture' === $db->item->title && 'Stable description' === $db->item->description && 1 === count( $db->updates ), 'REST visibility change moves only visibility and its revision' );

echo "item-command-service: focused normalization, preview, patch, date, and authority checks passed\n";

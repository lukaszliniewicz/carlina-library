<?php
/**
 * Translation relatives: group members first, then items linked by
 * translation_of edges in either direction or through a shared source.
 *
 * The census is read only and fails closed on any database fault or
 * non-canonical identifier.
 */

define( 'ABSPATH', __DIR__ . '/' );

final class WP_Error {
	public function __construct( public string $code = '', public string $message = '', public array $data = array() ) {}
	public function get_error_code(): string {
		return $this->code;
	}
}

function is_wp_error( $value ): bool {
	return $value instanceof WP_Error;
}

function __( $text, $domain = '' ) {
	unset( $domain );
	return $text;
}

final class Free_Library_Database {
	public static function instance(): self {
		return new self();
	}
	public function get_table_name( string $name ): string {
		return 'wp_free_library_' . $name;
	}
}

final class Translation_Relatives_DB {
	public string $last_error = '';
	public array $queries     = array();
	public $group             = array();
	public $related           = array();
	public string $fault      = '';

	public function prepare( $query, ...$args ): string {
		foreach ( $args as $arg ) {
			$query = preg_replace( '/%[ds]/', is_int( $arg ) ? (string) $arg : "'" . addslashes( (string) $arg ) . "'", $query, 1 );
		}
		return $query;
	}

	public function get_col( $query ) {
		$this->queries[]  = $query;
		$this->last_error = '';
		$is_group         = str_contains( $query, 'WHERE translation_group_id = ' );
		if ( $this->fault === ( $is_group ? 'group_error' : 'related_error' ) ) {
			$this->last_error = 'synthetic failure';
			return array();
		}
		if ( $this->fault === ( $is_group ? 'group_false' : 'related_false' ) ) {
			return false;
		}
		return $is_group ? $this->group : $this->related;
	}
}

require dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-bibliography-service.php';

$failures = 0;
function relatives_assert( bool $condition, string $message ): void {
	global $failures;
	if ( ! $condition ) {
		++$failures;
		fwrite( STDERR, "FAIL: {$message}\n" );
	}
}

function relatives_reset(): Translation_Relatives_DB {
	$GLOBALS['wpdb'] = new Translation_Relatives_DB();
	return $GLOBALS['wpdb'];
}

// An item outside any group reads only its relation edges.
$db          = relatives_reset();
$db->related = array( '956', '957', '958' );
$result      = Free_Library_Bibliography_Service::translation_relative_ids( 955, '' );
relatives_assert( array( 956, 957, 958 ) === $result, 'an ungrouped source finds its translations' );
relatives_assert( 1 === count( $db->queries ), 'no group means no group query' );
relatives_assert(
	str_contains( $db->queries[0], 'r.parent_item_id = 955' )
		&& str_contains( $db->queries[0], 'r.child_item_id = 955' )
		&& str_contains( $db->queries[0], 's.parent_item_id = 955' )
		&& str_starts_with( $db->queries[0], 'SELECT i.id FROM ( SELECT r.child_item_id AS rid FROM ' )
		&& str_contains( $db->queries[0], ") x INNER JOIN wp_free_library_items i ON i.id = x.rid WHERE i.status = 'publish' AND i.id != 955" )
		&& 3 === substr_count( $db->queries[0], 'UNION' ) + 1
		&& 4 === substr_count( $db->queries[0], "relation_type = 'translation_of'" ),
	'the relation query covers sources, translations and co-translations of published items'
);

// Group members come first; relatives already in the group are not repeated.
$db          = relatives_reset();
$db->group   = array( '12', '11' );
$db->related = array( 11, '13' );
$result      = Free_Library_Bibliography_Service::translation_relative_ids( 10, 'group-a' );
relatives_assert( array( 12, 11, 13 ) === $result, 'group order first, then new relatives, without duplicates' );
relatives_assert( 2 === count( $db->queries ) && str_contains( $db->queries[0], "translation_group_id = 'group-a' AND id != 10" ), 'a stored group is read first' );

// Without relations (a list read, or a bibliography the reader may not see) only the group is read.
$db          = relatives_reset();
$db->group   = array( '12' );
$db->related = array( '13' );
relatives_assert( array( 12 ) === Free_Library_Bibliography_Service::translation_relative_ids( 10, 'group-a', false ), 'without relations only group members are listed' );
relatives_assert( 1 === count( $db->queries ) && str_contains( $db->queries[0], 'translation_group_id' ), 'without relations no edge query runs' );
$db = relatives_reset();
relatives_assert( array() === Free_Library_Bibliography_Service::translation_relative_ids( 10, '', false ) && array() === $db->queries, 'without a group or relations nothing is read' );

// The item itself never appears.
$db          = relatives_reset();
$db->related = array( '10', '14' );
relatives_assert( array( 14 ) === Free_Library_Bibliography_Service::translation_relative_ids( 10, '' ), 'the item is never its own relative' );

// The census is capped.
$db          = relatives_reset();
$db->group   = array_map( 'strval', range( 100, 140 ) );
$db->related = array_map( 'strval', range( 200, 240 ) );
$result      = Free_Library_Bibliography_Service::translation_relative_ids( 10, 'big' );
relatives_assert( Free_Library_Bibliography_Service::MAX_RELATIONS === count( $result ) && 100 === $result[0], 'the census stops at the relation limit, group first' );

// Non-positive item identifiers read nothing.
$db = relatives_reset();
relatives_assert( array() === Free_Library_Bibliography_Service::translation_relative_ids( 0, 'group' ) && array() === $db->queries, 'a non-positive item reads nothing' );

// Faults and non-canonical identifiers fail closed.
foreach ( array( 'group_error', 'group_false', 'related_error', 'related_false' ) as $fault ) {
	$db        = relatives_reset();
	$db->fault = $fault;
	$db->group = array( '11' );
	$result    = Free_Library_Bibliography_Service::translation_relative_ids( 10, 'group' );
	relatives_assert( is_wp_error( $result ) && 'bibliography_relations_unavailable' === $result->get_error_code(), "{$fault} fails closed" );
}
foreach ( array( '011', '0', '-3', '9223372036854775808', '1.5', '', null, 2.0 ) as $bad ) {
	$db          = relatives_reset();
	$db->related = array( $bad );
	relatives_assert( is_wp_error( Free_Library_Bibliography_Service::translation_relative_ids( 10, '' ) ), 'a non-canonical identifier fails closed: ' . var_export( $bad, true ) );
}

if ( $failures > 0 ) {
	fwrite( STDERR, "translation-relatives: {$failures} failed\n" );
	exit( 1 );
}
echo "Translation relatives test passed.\n";

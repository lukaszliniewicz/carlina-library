<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Standalone contract beside the item-read fixture it reuses.
/**
 * The order of issues, on the examples the browser also sorts, and where the
 * read service puts children in that order.
 *
 * @package FreeLibraryTests
 */

declare( strict_types=1 );

$GLOBALS['item_read_policy_fixture_only'] = true;
require_once __DIR__ . '/item-read-policy-boundary-regression.php';
unset( $GLOBALS['item_read_policy_fixture_only'] );

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-stored-text.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-version-withdrawal.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-document-files.php';

if ( ! function_exists( 'esc_sql' ) ) {
	/**
	 * As WordPress escapes a fixed word.
	 *
	 * @param string $value Word.
	 * @return string
	 */
	function esc_sql( $value ) {
		return addslashes( (string) $value );
	}
}

if ( ! function_exists( 'absint' ) ) {
	/**
	 * As WordPress does it.
	 *
	 * @param mixed $value Number.
	 * @return int
	 */
	function absint( $value ) {
		return abs( (int) $value );
	}
}

/**
 * Stop at the first broken promise.
 *
 * @param bool   $condition Whether it holds.
 * @param string $message   What should hold.
 */
function issue_order_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "Issue order: {$message}\n" );
		exit( 1 );
	}
}

/**
 * One example as a row of the items table.
 *
 * @param array{id:int,title:string,date:string,volume:string,number:string} $issue Example.
 * @return array<string,mixed>
 */
function issue_order_row( array $issue ): array {
	return array(
		'id'            => $issue['id'],
		'title'         => $issue['title'],
		'date_display'  => $issue['date'],
		'part_detail_1' => $issue['volume'],
		'part_detail_2' => $issue['number'],
	);
}

$examples = json_decode( (string) file_get_contents( __DIR__ . '/fixtures/issue-order.json' ), true );
foreach ( $examples['lists'] as $list ) {
	$rows     = array_map( 'issue_order_row', $list['issues'] );
	$expected = array_column( $rows, 'id' );
	$shuffles = array( array_reverse( $rows ), $rows );
	mt_srand( 7 );
	for ( $round = 0; $round < 20; $round++ ) {
		$shuffled = $rows;
		for ( $index = count( $shuffled ) - 1; $index > 0; $index-- ) {
			$other                                        = mt_rand( 0, $index );
			[ $shuffled[ $index ], $shuffled[ $other ] ] = array( $shuffled[ $other ], $shuffled[ $index ] );
		}
		$shuffles[] = $shuffled;
	}
	foreach ( $shuffles as $shuffled ) {
		issue_order_assert( array_column( Free_Library_Issue_Order::sort( $shuffled ), 'id' ) === $expected, $list['name'] );
	}
}

// Children of one periodical, the later number entered first.
$child = static fn( int $id, string $number, int $menu_order = 0, string $type = 'periodical-issue', int $parent = 1 ): array => array(
	'id'            => $id,
	'parent_id'     => $parent,
	'menu_order'    => $menu_order,
	'type_slug'     => $type,
	'title'         => 'Number ' . $number,
	'date_display'  => '1931',
	'part_detail_1' => '',
	'part_detail_2' => $number,
);
$ids   = static fn( array $rows ): array => array_column( Free_Library_Issue_Order::arrange( $rows ), 'id' );
issue_order_assert( array( 3, 2 ) === $ids( array( $child( 2, '2' ), $child( 3, '1' ) ) ), 'issues without a hand order are put in order' );
issue_order_assert( array( 2, 3 ) === $ids( array( $child( 2, '2', 1 ), $child( 3, '1', 2 ) ) ), 'a hand order stays' );
issue_order_assert( array( 2, 3 ) === $ids( array( $child( 2, '2' ), $child( 3, '1', 1 ) ) ), 'a partly ordered periodical stays' );
issue_order_assert( array( 2, 3 ) === $ids( array( $child( 2, '2', 0, 'book-part' ), $child( 3, '1', 0, 'book-part' ) ) ), 'the parts of a book stay' );
issue_order_assert( array( 2, 3 ) === $ids( array( $child( 2, '2' ), $child( 3, '1', 0, 'handout' ) ) ), 'mixed children stay' );
issue_order_assert( array( 2, 3 ) === $ids( array( $child( 2, '2' ), $child( 3, '1', 0, 'periodical-issue', 9 ) ) ), 'two parents stay' );

// The tree of the item page.
item_read_policy_reset();
$db       = $GLOBALS['wpdb'];
$db->item = item_read_policy_item();
foreach ( array(
	array( 2, '2' ),
	array( 3, '1' ),
) as list( $id, $number ) ) {
	$db->children[] = (array) item_read_policy_item(
		array(
			'id'            => $id,
			'parent_id'     => 1,
			'menu_order'    => 0,
			'date_display'  => '1931',
			'part_detail_2' => $number,
		)
	);
}
$type = static fn( int $id, string $slug ): object => (object) array(
	'item_id'           => $id,
	'term_id'           => 9,
	'name'              => 'Type',
	'slug'              => $slug,
	'logical_archetype' => 'unit',
	'type_config'       => '',
	'media_type'        => 'document',
);
$tree = static function () use ( $db ): array {
	$children = item_read_policy_invoke( new Free_Library_Item_Read_Service(), 'get_related_materials_recursive', array( 1, 0, '', '' ) );
	issue_order_assert( is_array( $children ), 'the children are read' );
	return array_map( static fn( $row ): int => (int) $row->id, $children );
};

$db->child_types = array( $type( 2, 'periodical-issue' ), $type( 3, 'periodical-issue' ) );
issue_order_assert( array( 3, 2 ) === $tree(), 'the item page lists issues by number' );
$db->child_types = array( $type( 2, 'lesson' ), $type( 3, 'lesson' ) );
issue_order_assert( array( 2, 3 ) === $tree(), 'a course stays as entered' );

// Set by hand, and readable by nobody here: the order stays although the answer leaves it out.
$db->child_types = array( $type( 2, 'periodical-issue' ), $type( 3, 'periodical-issue' ) );
$by_hand         = $db->children;
foreach ( $by_hand as $place => $issue ) {
	$db->children[ $place ] = array(
		'menu_order'   => $place + 1,
		'access_level' => 'public_view_private_access',
	) + $issue;
}
issue_order_assert( array( 2, 3 ) === $tree(), 'an order set by hand holds for those who may not read the issues' );
$db->children = $by_hand;

// What the library keeps for itself in an item is in no answer.
$db->children[0]['extra_data'] = '{"issue_request":{"key":"a","request":"b"},"note":"kept"}';
$db->children[1]['extra_data'] = '{"issue_request":{"key":"c","request":"d"}}';
$nested                        = item_read_policy_invoke( new Free_Library_Item_Read_Service(), 'get_related_materials_recursive', array( 1, 0, '', '' ) );
issue_order_assert( ! str_contains( (string) json_encode( $nested ), 'issue_request' ) && str_contains( (string) json_encode( $nested ), 'kept' ), 'the record of the command is left out of nested issues' );
$db->children = $by_hand;

// The parts of a periodical without a file, as reading apps list them.
$choice_db = new class() extends Item_Read_Policy_DB {
	/**
	 * Parts to answer with.
	 *
	 * @var list<object>
	 */
	public array $parts = array();

	/**
	 * Answer the two reads of a choice of documents.
	 *
	 * @param string $query  SQL.
	 * @param mixed  $format Ignored.
	 * @return array<mixed>
	 */
	public function get_results( $query, $format = null ): array {
		if ( str_starts_with( (string) $query, 'SELECT DISTINCT i.id, i.parent_id, i.menu_order, i.title' ) ) {
			return $this->parts;
		}
		return str_starts_with( (string) $query, 'SELECT DISTINCT i.id' ) ? array() : parent::get_results( $query, $format );
	}
};
item_read_policy_reset();
$GLOBALS['wpdb']  = $choice_db;
$choice_db->parts = array(
	(object) $child( 2, '2', 0, 'periodical-issue', 7 ),
	(object) $child( 3, '1', 0, 'periodical-issue', 7 ),
	(object) $child( 4, '2', 0, 'book-part', 8 ),
	(object) $child( 5, '1', 0, 'book-part', 8 ),
);
$chosen           = ( new Free_Library_Item_Read_Service() )->get_document_file_choice( array( 7, 8 ) );
issue_order_assert( array( 7 => array( 3, 2 ), 8 => array( 4, 5 ) ) === $chosen, 'reading apps get issues by number and other parts as entered' );

// The record of the command that made an issue is in no answer.
$extra = item_read_policy_invoke( new Free_Library_Item_Read_Service(), 'item_extra_data_for_response', array( '{"issue_request":{"key":"a"},"note":1}' ) );
issue_order_assert( array( 'note' => 1 ) === $extra, 'the command record stays inside' );

echo "Issue order passed.\n";

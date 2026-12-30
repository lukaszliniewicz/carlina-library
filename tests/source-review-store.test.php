<?php
/**
 * Contract coverage for the review list: listing, decisions, edits and arrangements.
 *
 * The stores run over the database double, and the folders are grouped, matched
 * and saved as the matching job does it.
 *
 * @package FreeLibrary
 */

define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );
define( 'ARRAY_A', 'ARRAY_A' );

$GLOBALS['review_options'] = array();
function get_option( string $name, mixed $fallback = false ): mixed {
	return array_key_exists( $name, $GLOBALS['review_options'] ) ? $GLOBALS['review_options'][ $name ] : $fallback;
}

require_once __DIR__ . '/../free-library/includes/core/class-free-library-source-review-store.php';
require_once __DIR__ . '/../free-library/includes/core/class-free-library-catalogue-work-matcher.php';
require_once __DIR__ . '/fixtures/source-store-fake-wpdb.php';
require_once __DIR__ . '/fixtures/source-proposal-world.php';
require_once __DIR__ . '/fixtures/source-review-world.php';

/**
 * Fail unless the condition holds.
 *
 * @param mixed  $condition Condition.
 * @param string $message   What was checked.
 */
function proposal_store_assert( $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

/**
 * Fail unless two values are the same.
 *
 * @param mixed  $expected Expected.
 * @param mixed  $actual   Actual.
 * @param string $message  What was checked.
 */
function proposal_store_same( $expected, $actual, string $message ): void {
	proposal_store_assert( $expected === $actual, $message . ' (expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ')' );
}

// Every filter counts what paging through it gives, with and without a search.
$review = new Review_World();
$review->world->db->exec( "INSERT INTO wp_free_library_items (id, title) VALUES (50, 'Held Book')" );
for ( $i = 1; $i <= 5; $i++ ) {
	$review->file( $i, "shelf/new{$i}.epub", "Fresh Story {$i}" );
}
$review->file( 6, 'shelf/held.epub', 'Held Book', array(), array() );
$review->file( 7, 'other/held.pdf', 'Held Book' );
$review->world->db->exec( "INSERT INTO wp_free_library_authors VALUES (1, 'Ann Author')" );
$review->world->db->exec( "INSERT INTO wp_free_library_item_author_relationships (item_id, author_id, display_name) VALUES (50, 1, '')" );
$review->file( 8, 'shelf/first.pdf', 'Twice Told', array( 'hash' => 'same' ) );
$review->file( 9, 'shelf/second.pdf', 'Twice Told', array( 'hash' => 'same' ) );
$review->file( 10, 'shelf/bare.pdf' );
$review->file( 11, 'shelf/later.epub', 'Later Story' );
$review->scan();
proposal_store_same( 'ok', $review->decide( 'skip', array( $review->row( 'Later Story' ) ) )['state'], 'one is skipped' );
$counts = $review->list()['counts'];
proposal_store_same( array( 'to_review' => 8, 'other_format' => 0, 'in_library' => 1, 'copies' => 1, 'check' => 2, 'skipped' => 1, 'all_open' => 10, 'added' => 0, 'by_agent' => 0, 'drafts' => 0 ), $counts, 'the counts of the filters' );
foreach ( array( '', 'story', 'shelf', 'ann held' ) as $search ) {
	$counted = $review->list( 'all_open', $search )['counts'];
	foreach ( Free_Library_Source_Review_Store::FILTERS as $filter ) {
		$seen = array();
		for ( $page = 1; ; $page++ ) {
			$result = $review->list( $filter, $search, $page, 2 );
			proposal_store_same( $counted[ $filter ], $result['total'], "total of {$filter} '{$search}'" );
			proposal_store_same( $counted, $result['counts'], "counts are the same under every filter and page" );
			if ( ! $result['rows'] ) {
				break;
			}
			array_push( $seen, ...array_column( $result['rows'], 'proposal_id' ) );
		}
		proposal_store_same( $counted[ $filter ], count( array_unique( $seen ) ), "paging {$filter} '{$search}' gives what it counts" );
	}
}
proposal_store_same( 1, $review->list( 'all_open', 'held ann' )['total'], 'every word must be found' );
$copy = $review->list( 'copies' )['rows'][0];
proposal_store_same( array( 'source_id' => '11111111-1111-4111-8111-111111111111', 'path' => 'shelf/first.pdf' ), $copy['original'], 'a copy names its original' );
proposal_store_same( 0, $review->list( 'all_open', '', 1, 100, '22222222-2222-4222-8222-222222222222' )['total'], 'another source has nothing' );
proposal_store_same( 'not_found', $review->review->list_page( array( 'schema_version' => 1, 'source_id' => '33333333-3333-4333-8333-333333333333', 'filter' => 'check', 'search' => '', 'page' => 1, 'per_page' => 1 ) )['reason_code'], 'an unknown source' );
proposal_store_same( 'invalid_request', $review->review->list_page( array( 'schema_version' => 1, 'source_id' => null, 'filter' => 'check', 'search' => '', 'page' => 1, 'per_page' => 101 ) )['reason_code'], 'a page is bounded' );

// "All" leaves out what was added after the list was read.
$up_to = $review->list( 'to_review' )['up_to_id'];
$review->file( 12, 'shelf/added.epub', 'Added Meanwhile' );
$review->scan();
$result = $review->decide_all( 'skip', 'to_review', $up_to );
proposal_store_same( array( 8, 0, false ), array( $result['done'], $result['changed_count'], $result['more'] ), 'all of the listed ones are skipped' );
proposal_store_same( 'open', $review->row( 'Added Meanwhile' )['state'], 'the newer one is left' );
proposal_store_same( 'open', $review->list( 'copies' )['rows'][0]['state'], 'and what the filter does not show' );
proposal_store_same( 9, $review->list( 'skipped' )['total'], 'the skipped ones are listed' );
$result = $review->decide_all( 'restore', 'skipped', $review->list()['up_to_id'], 'fresh' );
proposal_store_same( 5, $result['done'], 'all that a search finds are taken back' );

// Two people decide the same rows: the second overwrites nothing.
$rows  = $review->list( 'to_review' )['rows'];
$first = $review->decide( 'skip', array( $rows[0], $rows[1] ), 7 );
$other = $review->decide( 'ignore', array( $rows[0], $rows[1], $rows[2] ), 8 );
proposal_store_same( array( 2, 1, 2 ), array( $first['done'], $other['done'], $other['changed_count'] ), 'what moved on is counted' );
proposal_store_same( array( array( 'proposal_id' => $rows[0]['proposal_id'] ), array( 'proposal_id' => $rows[1]['proposal_id'] ) ), $other['changed'], 'and named' );
proposal_store_same( array( '7' ), array_map( 'strval', $review->world->column( "SELECT DISTINCT decided_by FROM wp_free_library_source_proposals WHERE proposal_uuid IN ('{$rows[0]['proposal_id']}', '{$rows[1]['proposal_id']}')" ) ), 'the first decision stands' );
proposal_store_same( 'invalid_request', $review->decide( 'skip', array_fill( 0, 201, $rows[0] ) )['reason_code'], 'ticked rows are bounded' );
proposal_store_same( 'invalid_request', $review->decide( 'delete', array( $rows[0] ) )['reason_code'], 'an unknown action' );

// Edits are cleaned, checked, kept apart and survive the next scan.
$review = new Review_World();
$review->file( 1, 'books/a.epub', 'Draft Title' );
$review->scan();
$row = $review->row( 'Draft Title' );
foreach ( array( array( 'title' => '' ), array( 'title' => str_repeat( 'a', 501 ) ), array( 'authors' => 'Ann' ), array( 'authors' => array( '' ) ), array( 'item_type' => 'report' ), array( 'edition' => 'x' ), array() ) as $refused ) {
	proposal_store_same( 'invalid_request', $review->edit( $row, $refused )['reason_code'], 'refused: ' . json_encode( $refused ) );
}
proposal_store_same( 'invalid_isbn', $review->edit( $row, array( 'isbn' => '9780000000001' ) )['reason_code'], 'a wrong ISBN is named' );
proposal_store_same( 'invalid_doi', $review->edit( $row, array( 'doi' => 'nonsense' ) )['reason_code'], 'a wrong DOI is named' );
proposal_store_same( 'ok', $review->edit( $row, array( 'title' => "  Kept\n Title ", 'isbn' => 'ISBN 978-0-306-40615-7', 'doi' => 'https://doi.org/10.1000/ABC', 'authors' => array( 'Bo Writer' ), 'published' => '1974', 'language' => '', 'item_type' => '' ) )['state'], 'an edit' );
$row = $review->row( 'Kept Title' );
proposal_store_same( array( 'authors' => array( array( 'name' => 'Bo Writer' ) ), 'doi' => '10.1000/abc', 'isbn' => '9780306406157', 'item_type' => '', 'language' => '', 'published' => '1974', 'title' => 'Kept Title' ), $row['payload']['edits'], 'edits as cleaned' );
proposal_store_same( 'Draft Title', $row['payload']['fields']['title'], 'what the file said is kept' );
proposal_store_same( 'state_conflict', $review->edit( array( 'proposal_id' => $row['proposal_id'], 'revision' => 1 ), array( 'title' => 'Other' ) )['reason_code'], 'an old revision writes nothing' );
proposal_store_same( $row['revision'], $review->edit( $row, array( 'published' => '1974' ) )['revision'], 'the same value writes nothing' );
$review->world->db->exec( 'UPDATE wp_free_library_source_object_analyses SET needs_grouping = 1, size_bytes = 200 WHERE source_object_id = 1' );
proposal_store_same( 1, $review->scan()['updated'], 'a changed file updates the proposal' );
proposal_store_same( 'Kept Title', $review->row( 'Kept Title' )['payload']['edits']['title'], 'the edit survives the scan' );
proposal_store_same( 'ok', $review->edit( $review->row( 'Kept Title' ), array( 'title' => null ) )['state'], 'a null takes an edit back' );
proposal_store_assert( ! isset( $review->row( 'Draft Title' )['payload']['edits']['title'] ), 'the file speaks again' );

// Ignore, scan, take back, scan.
$review = new Review_World();
$review->file( 1, 'books/a.epub', 'Unwanted' );
$review->file( 2, 'books/a.pdf', 'Unwanted' );
$review->file( 3, 'books/b.epub', 'Wanted' );
$review->scan();
$result = $review->decide( 'ignore', array( $review->row( 'Unwanted' ) ) );
proposal_store_same( array( 1, 2 ), array( $result['done'], $review->ignores() ), 'both files are ignored' );
proposal_store_same( 0, $review->decide( 'skip', $review->list( 'skipped' )['rows'] )['done'], 'an ignored work is not skipped over' );
proposal_store_same( 0, $review->decide( 'ignore', $review->list( 'skipped' )['rows'] )['done'], 'nor ignored twice' );
$before = $review->world->changes();
proposal_store_same( array(), $review->scan(), 'no folder is stale because of what is ignored' );
proposal_store_same( $before, $review->world->changes(), 'a scan writes nothing' );
$review->file( 4, 'books/c.epub', 'Newcomer' );
$counted = $review->scan();
proposal_store_same( array( 1, 0 ), array( $counted['created'], $counted['superseded'] ), 'the ignored proposal outlives a grouping of its folder' );
$ignored = $review->row( 'Unwanted', 'skipped' );
proposal_store_same( true, $ignored['payload']['ignored'], 'and is listed as ignored' );
proposal_store_same( 1, $review->decide( 'restore', array( $ignored ) )['done'], 'taken back' );
proposal_store_same( 0, $review->ignores(), 'the files are no longer ignored' );
proposal_store_assert( ! isset( $review->row( 'Unwanted' )['payload']['ignored'] ), 'and the proposal is open' );
$counted = $review->scan();
proposal_store_same( array( 0, 0, 3 ), array( $counted['created'], $counted['superseded'], $counted['unchanged'] ), 'the next scan finds it as it was' );

// An editor is searched for as an author is.
$review = new Review_World();
$review->file( 1, 'f/a.epub', 'Essays', array(), array() );
$review->world->file( 2, 'f/b.epub', array( 'metadata' => array( 'title' => 'Gathered', 'contributors' => array( array( 'name' => 'Eda Editor', 'role' => 'editor' ) ), 'origins' => array( 'title' => 'opf', 'contributors' => 'opf' ) ) ) );
$review->scan();
proposal_store_same( array( 'Gathered' ), $review->titles( 'eda editor' ), 'search by an editor' );

// Search: wildcards, quotes, backslashes, case and accents, and only what a person sees.
$review = new Review_World();
foreach ( array( '100% Sure', '100 Sure', 'snake_case', 'snakeXcase', 'The "Best" One', 'back\\slash', 'Łódź Żółta', 'Война и мир', 'Help! Me' ) as $i => $name ) {
	$review->file( $i + 1, "f/{$i}.epub", $name, array(), array( 'Zoë Müller' ) );
}
$review->scan();
foreach ( array( '100%' => array( '100% Sure' ), 'e_c' => array( 'snake_case' ), '"best"' => array( 'The "Best" One' ), 'k\\s' => array( 'back\\slash' ), 'lodz zolta' => array( 'Łódź Żółta' ), 'ŁÓDŹ' => array( 'Łódź Żółta' ), 'ВОЙНА мир' => array( 'Война и мир' ), 'muller 100%' => array( '100% Sure' ), 'help!' => array( 'Help! Me' ), '7.epub' => array( 'Война и мир' ), 'zebra' => array(), 'arrangement' => array(), 'needs_check' => array() ) as $search => $expected ) {
	proposal_store_same( $expected, $review->titles( (string) $search ), "search {$search}" );
}
proposal_store_same( 9, count( $review->titles( 'f' ) ), 'the folder is searched' );
$review->edit( $review->row( '100 Sure' ), array( 'title' => 'Corrected', 'authors' => array( 'New Name' ) ) );
proposal_store_same( array( 'Corrected' ), $review->titles( 'corrected new' ), 'edits are searched' );

// Many rows are decided in chunks, and a slow run says that there is more.
$review = new Review_World();
for ( $i = 1; $i <= 450; $i++ ) {
	$review->file( $i, sprintf( 'many/w%03d.epub', $i ), "Volume {$i}" );
}
$review->scan();
$up_to        = $review->list()['up_to_id'];
$review->tick = 6.0;
$result       = $review->decide_all( 'skip', 'all_open', $up_to );
proposal_store_same( array( 400, true ), array( $result['done'], $result['more'] ), 'it stops after ten seconds' );
$result = $review->decide_all( 'skip', 'all_open', $up_to );
proposal_store_same( array( 50, false ), array( $result['done'], $result['more'] ), 'the same request goes on' );
$review->tick = 0.0;
proposal_store_same( 450, $review->decide_all( 'ignore', 'skipped', $up_to )['done'], 'all of them in one run' );
proposal_store_same( 450, $review->decide_all( 'restore', 'skipped', $up_to )['done'], 'and back' );

// Restoring works over skipped and ignored rows at once.
$rows = $review->list( 'all_open', '', 1, 4 )['rows'];
$review->decide( 'skip', array( $rows[0], $rows[1] ) );
$review->decide( 'ignore', array( $rows[2], $rows[3] ) );
$review->world->db->exec( 'UPDATE wp_free_library_source_object_analyses SET needs_grouping = 0' );
proposal_store_same( 4, $review->decide_all( 'restore', 'skipped', $up_to )['done'], 'both kinds are restored' );
proposal_store_same( array( 0, 450, 0 ), array( $review->list( 'skipped' )['total'], $review->list()['total'], $review->ignores() ), 'all open, nothing ignored' );
proposal_store_same( 2, (int) $review->world->column( 'SELECT COUNT(*) FROM wp_free_library_source_object_analyses WHERE needs_grouping = 1' )[0], 'only the folders of ignored files are grouped again' );
$review->world->db->fail_write = 'IN ( 201, ';
$result                        = $review->decide_all( 'skip', 'all_open', $up_to );
proposal_store_same( array( 'ok', 200, true ), array( $result['state'], $result['done'], $result['more'] ), 'what was done before a failure is told' );
$review->world->db->fail_write = 'IN ( 201, ';
proposal_store_same( 'transient_failure', $review->decide_all( 'skip', 'all_open', $up_to )['reason_code'], 'a failure before anything was done is one' );
proposal_store_same( 250, $review->decide_all( 'skip', 'all_open', $up_to )['done'], 'and the rest is done later' );
$review->decide_all( 'restore', 'skipped', $up_to );
$review->world->db->fail_write = 'VALUES (201, ';
$result                        = $review->decide_all( 'accept', 'all_open', $up_to );
proposal_store_same( array( 200, true, 1 ), array( $result['done'], $result['more'], count( $result['sources'] ) ), 'the job is asked for what was accepted before the failure' );

// A correction that does not fit beside what the files say is refused, and costs nothing of it.
$review = new Review_World();
$long   = static fn( string $sign ): array => array_map( static fn( int $number ): string => $number . str_repeat( $sign, 190 ), range( 10, 59 ) );
$review->file( 1, 'long/a.epub', 'Many Hands', array(), $long( '𝔄' ) );
$review->scan();
$before = $review->row( 'Many Hands' );
proposal_store_same( 'payload_too_large', $review->edit( $before, array( 'authors' => $long( '𝔅' ) ) )['reason_code'], 'a correction as long as the authors' );
proposal_store_same( $before, $review->row( 'Many Hands' ), 'nothing was lost to it' );

// Separating a work asks the catalogue in the portions it takes.
$review = new Review_World();
for ( $i = 1; $i <= 201; $i++ ) {
	$review->file( $i, sprintf( 'parts/p%03d.epub', $i ), "Part {$i}" );
}
$review->scan();
while ( $review->list()['total'] > 1 ) {
	proposal_store_same( 'accepted', $review->arrange( 'merge', $review->list()['rows'] )['reason_code'], 'works are put together' );
}
$split = $review->arrange( 'split', $review->list()['rows'] );
proposal_store_same( array( 'ok', 201 ), array( $split['state'], count( $split['proposal_ids'] ?? array() ) ), 'all of them are separated again' );

// Putting together and separating.
$review = new Review_World();
$review->file( 1, 'm/one.epub', 'First' );
$review->file( 2, 'm/two.pdf', 'Second' );
$review->file( 3, 'n/three.pdf', 'Third' );
$review->scan();
$review->edit( $review->row( 'First' ), array( 'title' => 'Mine' ) );
$review->edit( $review->row( 'Second' ), array( 'title' => 'Second Of Mine', 'published' => '1974' ) );
$one = $review->row( 'Mine' );
$two = $review->row( 'Second Of Mine' );
proposal_store_same( 'not_possible', $review->arrange( 'merge', array( $one, $review->row( 'Third' ) ) )['reason_code'], 'one folder only' );
proposal_store_same( 'invalid_request', $review->arrange( 'merge', array( $one ) )['reason_code'], 'two or more' );
proposal_store_same( 'not_possible', $review->arrange( 'split', array( $one ) )['reason_code'], 'one file cannot be separated' );
proposal_store_same( 'state_conflict', $review->arrange( 'merge', array( $one, array( 'proposal_id' => $two['proposal_id'], 'revision' => 9 ) ) )['reason_code'], 'an old revision' );
$merged = $review->arrange( 'merge', array( $two, $one ) );
proposal_store_same( array( $one['proposal_id'] ), $merged['proposal_ids'], 'the first one goes on' );
$row = $review->row( 'Mine' );
proposal_store_same( array( 'manual', array( 'published' => '1974', 'title' => 'Mine' ), 2 ), array( $row['payload']['arrangement'], $row['payload']['edits'], count( $row['payload']['files'] ) ), 'with its edits, what was edited in the other only, and both files' );
$review->world->db->exec( 'UPDATE wp_free_library_source_object_analyses SET needs_grouping = 1' );
$counted = $review->scan();
proposal_store_same( array( 0, 0, 0 ), array( $counted['created'], $counted['updated'], $counted['superseded'] ), 'a scan makes the same of it' );
$split = $review->arrange( 'split', array( $row ) );
proposal_store_same( 2, count( $split['proposal_ids'] ), 'two again' );
$review->world->db->exec( 'UPDATE wp_free_library_source_object_analyses SET needs_grouping = 1' );
$counted = $review->scan();
proposal_store_same( array( 0, 0, 0 ), array( $counted['created'], $counted['updated'], $counted['superseded'] ), 'and they stay two' );

// An account that may not manage sources reads and writes nothing.
$rows    = $review->list()['rows'];
$changes = $review->world->changes();
$queries = $review->world->db->list_queries;
foreach ( array(
	'decide' => $review->decide( 'skip', array( $rows[0] ), 5 ),
	'edit'   => $review->review->edit( array( 'schema_version' => 1, 'proposal_id' => $rows[0]['proposal_id'], 'revision' => $rows[0]['revision'], 'edits' => array( 'title' => 'Theirs' ), 'actor' => 5 ) ),
	'merge'  => $review->arrange( 'merge', array( $rows[0], $rows[1] ), 5 ),
	'split'  => $review->arrange( 'split', array( $rows[0] ), 5 ),
) as $operation => $refused ) {
	proposal_store_same( 'forbidden', $refused['reason_code'], "a reader may not {$operation}" );
}
proposal_store_same( array( $changes, $queries ), array( $review->world->changes(), $review->world->db->list_queries ), 'and nothing is read or written' );

// A version of an item is left as it is.
$review->file( 20, 'v/book.epub', 'Versioned' );
$review->file( 21, 'v/book.pdf', 'Versioned' );
$review->file( 22, 'v/extra.pdf', 'Extra' );
$review->world->link( 20, 900 );
$review->scan();
proposal_store_same( 'not_possible', $review->arrange( 'merge', array( $review->row( 'Versioned' ), $review->row( 'Extra' ) ) )['reason_code'], 'a new version is not put together' );

// Over random steps every file stays in exactly one proposal.
mt_srand( 20261222 );
$review = new Review_World();
$id     = 0;
$add    = static function () use ( $review, &$id ): void {
	++$id;
	$folder = array( 'p', 'q', 'r' )[ mt_rand( 0, 2 ) ];
	$stem   = mt_rand( 0, 5 );
	$format = array( 'epub', 'pdf', 'djvu' )[ mt_rand( 0, 2 ) ];
	$review->file( $id, "{$folder}/s{$stem}-{$id}.{$format}", "Work {$stem}" );
};
for ( $i = 0; $i < 18; $i++ ) {
	$add();
}
$review->scan();
$held_files = static fn(): array => $review->world->column( "SELECT m.source_object_id FROM wp_free_library_source_proposal_objects m INNER JOIN wp_free_library_source_proposals p ON p.id = m.proposal_id WHERE p.proposal_state <> 'superseded' AND m.object_role = 'file' ORDER BY m.source_object_id" );
$done = array_fill_keys( array( 'merge', 'split', 'skip', 'ignore', 'restore', 'scan', 'add' ), 0 );
for ( $step = 0; $step < 400; $step++ ) {
	$action = array_keys( $done )[ mt_rand( 0, 6 ) ];
	$open   = $review->list()['rows'];
	$later  = $review->list( 'skipped' )['rows'];
	$held   = $held_files();
	$pick   = static fn( array $rows ): ?array => $rows ? $rows[ mt_rand( 0, count( $rows ) - 1 ) ] : null;
	if ( 'merge' === $action && $open ) {
		$first = $pick( $open );
		$same  = array_values( array_filter( $open, static fn( array $row ): bool => $row['payload']['folder'] === $first['payload']['folder'] && $row['proposal_id'] !== $first['proposal_id'] ) );
		if ( $same && 'ok' === $review->arrange( 'merge', array( $first, $pick( $same ) ) )['state'] ) {
			++$done[ $action ];
		}
	} elseif ( 'split' === $action && $open ) {
		$done[ $action ] += 'ok' === $review->arrange( 'split', array( $pick( $open ) ) )['state'] ? 1 : 0;
	} elseif ( in_array( $action, array( 'skip', 'ignore' ), true ) && $open ) {
		$done[ $action ] += $review->decide( $action, array( $pick( $open ) ) )['done'];
	} elseif ( 'restore' === $action && $later ) {
		$done[ $action ] += $review->decide( $action, array( $pick( $later ) ) )['done'];
	} elseif ( 'add' === $action && $id < 45 ) {
		$add();
		++$done[ $action ];
	} elseif ( 'scan' === $action ) {
		$review->world->db->exec( 'UPDATE wp_free_library_source_object_analyses SET needs_grouping = 1 WHERE source_object_id = ' . mt_rand( 1, $id ) );
		$review->scan();
		++$done[ $action ];
	}
	$wrong = $review->world->column(
		"SELECT o.id FROM wp_free_library_source_objects o LEFT JOIN (SELECT m.source_object_id AS object_id FROM wp_free_library_source_proposal_objects m INNER JOIN wp_free_library_source_proposals p ON p.id = m.proposal_id WHERE p.proposal_state <> 'superseded' AND m.object_role = 'file') f ON f.object_id = o.id GROUP BY o.id HAVING COUNT(f.object_id) > 1"
	);
	proposal_store_same( array(), $wrong, "no file is in two proposals after step {$step} ({$action})" );
	if ( 'scan' === $action ) {
		$review->scan();
		$lost = $review->world->column( "SELECT o.id FROM wp_free_library_source_objects o WHERE NOT EXISTS (SELECT 1 FROM wp_free_library_source_proposal_objects m INNER JOIN wp_free_library_source_proposals p ON p.id = m.proposal_id WHERE p.proposal_state <> 'superseded' AND m.object_role = 'file' AND m.source_object_id = o.id)" );
		proposal_store_same( array(), $lost, "no file is in none after step {$step}" );
	} elseif ( 'add' !== $action ) {
		proposal_store_same( $held, $held_files(), "no file is lost at step {$step} ({$action})" );
	}
}
foreach ( $done as $action => $times ) {
	proposal_store_assert( $times >= 5, "the random walk did {$action} often enough ({$times})" );
}

// Accepting, attaching and taking back leave the work to the apply job.
$review = new Review_World();
$db     = $review->world->db;
$db->exec( "INSERT INTO wp_free_library_items (id, title) VALUES (50, 'Held Book')" );
$db->exec( "INSERT INTO wp_free_library_authors VALUES (1, 'Ann Author')" );
$db->exec( "INSERT INTO wp_free_library_item_author_relationships (item_id, author_id, display_name) VALUES (50, 1, '')" );
$review->file( 1, 'shelf/one.epub', 'First Story' );
$review->file( 2, 'shelf/two.epub', 'Second Story' );
$review->file( 3, 'shelf/held.epub', 'Held Book' );
$review->file( 4, 'shelf/copy-a.pdf', 'Twice', array( 'hash' => 'same' ) );
$review->file( 5, 'shelf/copy-b.pdf', 'Twice', array( 'hash' => 'same' ) );
$review->scan();
$reservation  = static fn(): array => $review->world->column( "SELECT reservation_state || ' ' || actor_id || ' ' || progress || ' ' || creation_key FROM wp_free_library_source_apply_reservations ORDER BY id" );
$source       = '11111111-1111-4111-8111-111111111111';
$known        = $review->row( 'Held Book' );
$copy         = $review->row( 'Twice', 'copies' );
$up_to        = $review->list()['up_to_id'];

$review->no_create = array( 7 );
foreach ( array( 'accept', 'take_back' ) as $action ) {
	proposal_store_same( 'cannot_create', $review->decide( $action, array( $review->row( 'First Story' ) ) )['reason_code'], "{$action} asks for the right to create items" );
}
proposal_store_same( array( 'ok', array() ), array( $review->decide( 'skip', array( $review->row( 'Second Story' ) ) )['state'], $reservation() ), 'skipping asks for no more than before' );
proposal_store_same( 'ok', $review->decide( 'restore', array( $review->row( 'Second Story', 'skipped' ) ) )['state'], 'it is restored' );
$review->no_create = array();

$all = $review->decide_all( 'accept', 'all_open', $up_to );
proposal_store_same( array( 'ok', 3, array( $source ) ), array( $all['state'], $all['done'], $all['sources'] ), 'all accepts the works but the one the catalogue has, and the copy' );
proposal_store_same( array( 'accepted', 'open' ), array( $review->row( 'First Story', 'added' )['state'], $review->row( 'Held Book' )['state'] ), 'the known work stays open' );
proposal_store_same( array( 3, 2 ), array( $review->list( 'added' )['counts']['added'], $review->list( 'added' )['counts']['all_open'] ), 'the added filter counts accepted works' );
proposal_store_same( 1, $review->list( 'added', 'first' )['total'], 'a search finds accepted works' );
$row = $review->row( 'First Story', 'added' );
proposal_store_same( array( 'state' => 'reserved', 'item_id' => 0, 'progress' => array() ), $row['reservation'], 'the row says that it is reserved' );
proposal_store_assert( in_array( 'reserved 7 {} ' . hash( 'sha256', $row['proposal_id'] . "\n" . $row['revision'] ), $reservation(), true ), 'the reservation is keyed by the proposal and its accepted revision' );
proposal_store_same( 'state_conflict', $review->edit( $row, array( 'title' => 'Late' ) )['reason_code'], 'an accepted work is not edited' );

proposal_store_same( 1, $review->decide( 'accept', array( $known ) )['done'], 'a known work is accepted when it is named' );
proposal_store_same( 0, $review->decide( 'accept', array( $copy ) )['done'], 'a copy is never accepted' );

// Attach: rows only, to an item that the person may edit.
$second = $review->row( 'Second Story', 'added' );
$db->exec( "UPDATE wp_free_library_source_proposals SET proposal_state = 'open' WHERE proposal_uuid = '{$second['proposal_id']}'" );
$attach = static fn( array $extra ): array => $review->review->decide( $extra + array( 'schema_version' => 1, 'action' => 'attach', 'actor' => 7, 'rows' => array( Review_World::ref( $second ) ) ) );
$of     = static fn( array $row ): string => $review->world->column( "SELECT r.reservation_state || ' ' || r.actor_id || ' ' || r.progress || ' ' || r.creation_key FROM wp_free_library_source_apply_reservations r INNER JOIN wp_free_library_source_proposals p ON p.id = r.proposal_id WHERE p.proposal_uuid = '{$row['proposal_id']}'" )[0];
$key    = $of( $second );
$before = $reservation();
proposal_store_same( 'invalid_request', $attach( array() )['reason_code'], 'attach names its item' );
proposal_store_same( 'cannot_edit', $attach( array( 'item_id' => 50 ) )['reason_code'], 'the item must be editable' );
proposal_store_same( $before, $reservation(), 'a refused decision changes nothing' );
proposal_store_same( 'invalid_request', $review->review->decide( array( 'schema_version' => 1, 'action' => 'attach', 'actor' => 7, 'item_id' => 50, 'all' => array( 'source_id' => null, 'filter' => 'all_open', 'search' => '', 'up_to_id' => $up_to ) ) )['reason_code'], 'attach takes rows only' );
$review->editable = array( 50 );
proposal_store_same( 1, $attach( array( 'item_id' => 50 ) )['done'], 'the work is attached' );
$held = $reservation();
proposal_store_same( 3 + 1, count( $held ), 'a proposal accepted again reuses its row' );
proposal_store_assert( 0 === strpos( $of( $second ), 'reserved 7 {"target_item_id":50} ' ) && substr( $of( $second ), -64 ) !== substr( $key, -64 ), 'the reservation holds the target and a new key' );

// Take back: applied rows only, and only once.
$first = $review->row( 'First Story', 'added' );
proposal_store_same( 0, $review->decide( 'take_back', array( $first ) )['done'], 'a work still waiting is not taken back' );
$db->exec( "UPDATE wp_free_library_source_proposals SET proposal_state = 'applied' WHERE proposal_uuid = '{$first['proposal_id']}'" );
$db->exec( "UPDATE wp_free_library_source_apply_reservations SET reservation_state = 'applied', item_id = 9, progress = '{\"reason\":\"touched\",\"cover\":\"none\"}' WHERE proposal_id = (SELECT id FROM wp_free_library_source_proposals WHERE proposal_uuid = '{$first['proposal_id']}')" );
$taken = $review->decide( 'take_back', array( $first ), 8 );
proposal_store_same( array( 1, array( $source ) ), array( $taken['done'], $taken['sources'] ), 'an applied work is taken back' );
$row = $review->row( 'First Story', 'added' );
proposal_store_same( array( 'applied', array( 'state' => 'withdrawing', 'item_id' => 9, 'progress' => array( 'cover' => 'none' ) ) ), array( $row['state'], $row['reservation'] ), 'it stays applied while it is withdrawn, without the old reason' );
proposal_store_same( 0, strpos( $of( $first ), 'withdrawing 8 ' ), 'it is withdrawn as whoever asked' );
proposal_store_same( 0, $review->decide( 'take_back', array( $row ) )['done'], 'taking back twice does nothing' );

// Each new decision counts failures from the start.
$attempts = static fn( array $row, string $state ): string => "UPDATE wp_free_library_source_apply_reservations SET reservation_state = '{$state}', progress = '{\"attempts\":3}' WHERE proposal_id = (SELECT id FROM wp_free_library_source_proposals WHERE proposal_uuid = '{$row['proposal_id']}')";
$db->exec( $attempts( $first, 'applied' ) );
proposal_store_same( 1, $review->decide( 'take_back', array( $review->row( 'First Story', 'added' ) ) )['done'], 'taken back again' );
proposal_store_assert( false === strpos( $of( $first ), 'attempts' ), 'a take-back starts at zero' );
foreach ( array( 'accept', 'attach' ) as $action ) {
	$db->exec( "UPDATE wp_free_library_source_proposals SET proposal_state = 'open' WHERE proposal_uuid = '{$second['proposal_id']}'" );
	$db->exec( $attempts( $second, 'returned' ) );
	$second = $review->row( 'Second Story' );
	$review->review->decide( ( 'attach' === $action ? array( 'item_id' => 50 ) : array() ) + array( 'schema_version' => 1, 'action' => $action, 'actor' => 7, 'rows' => array( Review_World::ref( $second ) ) ) );
	proposal_store_assert( 0 === strpos( $of( $second ), 'reserved ' ) && false === strpos( $of( $second ), 'attempts' ), "{$action} starts at zero" );
}

// A failed write leaves no decision behind.
$third = $review->row( 'Held Book', 'added' );
$db->exec( "UPDATE wp_free_library_source_proposals SET proposal_state = 'open' WHERE proposal_uuid = '{$third['proposal_id']}'" );
foreach ( array( 0, 1 ) as $after ) {
	$before         = array( $reservation(), $review->world->states() );
	$db->fail_after = $after;
	proposal_store_same( 'unavailable', $review->decide( 'accept', array( $third ) )['state'], 'the decision fails' );
	proposal_store_same( $before, array( $reservation(), $review->world->states() ), "nothing is kept when write {$after} fails" );
}
$db->fail_after = -1;

// Works whose files are all in another format are kept apart from those to review.
$review = new Review_World();
$review->file( 1, 'formats/only.cbz', 'Only comic' );
$review->file( 2, 'formats/mixed.cbz', 'Mixed Book' );
$review->file( 3, 'formats/mixed.pdf', 'Mixed Book' );
$review->file( 4, 'formats/known.cbz', 'Known comic' );
$review->file( 5, 'formats/normal.epub', 'Normal Book' );
$review->world->file(
	6,
	'formats/meta.cbz',
	array(
		'metadata' => array(
			'title'       => 'Meta comic',
			'authors'     => array( array( 'name' => 'Ann Author' ) ),
			'description' => 'The metadata says "format":"pdf" in its text.',
			'origins'     => array( 'title' => 'epub', 'authors' => 'epub', 'description' => 'epub' ),
		),
	)
);
$imported = Free_Library_Source_Work_Payload::build(
	'',
	array(),
	array(
		'kind'           => 'new_work',
		'arrangement'    => 'automatic',
		'item_id'        => null,
		'item_type'      => 'book',
		'fields'         => array(
			'title'       => 'Imported List Work',
			'description' => 'A list record mentions "format":"cbz" in its text.',
		),
		'origins'        => array( 'title' => 'catalogue', 'description' => 'catalogue' ),
		'file_title'     => '',
		'files'          => array(),
		'metadata_files' => array(),
		'cover'          => null,
	),
	array()
);
$imported['record'] = 1;
$encoded            = Free_Library_Source_Work_Payload::encode( $imported, array() );
$review->world->db->exec( "INSERT INTO wp_free_library_source_proposals (proposal_uuid, source_id, proposal_kind, proposal_state, revision, payload, payload_fingerprint, first_scan_id, last_scan_id, created_at, updated_at) VALUES ('44444444-4444-4444-8444-444444444444', 1, 'new_work', 'open', 1, '" . SQLite3::escapeString( $encoded['payload'] ) . "', '{$encoded['fingerprint']}', 0, 0, '2026-02-03 04:05:06', '2026-02-03 04:05:06')" );
$review->scan();
$review->world->db->exec( "UPDATE wp_free_library_source_proposals SET proposal_kind = 'known_work' WHERE proposal_kind = 'new_work' AND payload LIKE '%\"title\":\"Known comic\"%'" );
$review->edit( $review->row( 'Only comic' ), array( 'title' => 'Only comic "format":"pdf"' ) );
$titles = static fn( string $filter ): array => array_map( static fn( array $row ): string => $row['payload']['edits']['title'] ?? $row['payload']['fields']['title'], $review->list( $filter )['rows'] );
proposal_store_same( array( 'Meta comic', 'Only comic "format":"pdf"' ), $titles( 'other_format' ), 'only works whose files are all in another format' );
proposal_store_same( array( 'Imported List Work', 'Mixed Book', 'Normal Book' ), $titles( 'to_review' ), 'to review keeps normal, mixed and imported works' );
proposal_store_same( array( 'Known comic' ), $titles( 'in_library' ), 'a known work in another format stays in the Library' );
$formats = $review->list()['counts'];
proposal_store_same( array( 3, 2, 1, 6 ), array( $formats['to_review'], $formats['other_format'], $formats['in_library'], $formats['all_open'] ), 'the counts separate another format and still add up' );
proposal_store_same( $formats['all_open'], $formats['to_review'] + $formats['other_format'] + $formats['in_library'] + $formats['copies'], 'every open work is counted once' );
$up_to = $review->list( 'to_review' )['up_to_id'];
proposal_store_same( 3, $review->decide_all( 'accept', 'to_review', $up_to )['done'], 'accepting all to review takes only those' );
$left = $titles( 'other_format' );
proposal_store_same( array( 'Meta comic', 'Only comic "format":"pdf"' ), $left, 'the works in another format stay open' );
$comic = $review->row( 'Only comic "format":"pdf"', 'other_format' );
proposal_store_same( 'open', $comic['state'], 'one of them is still open' );
proposal_store_same( 1, $review->decide( 'accept', array( $comic ) )['done'], 'one can still be accepted by hand' );

echo "PASS: source review store\n";

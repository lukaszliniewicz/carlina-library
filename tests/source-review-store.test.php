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

require_once __DIR__ . '/../free-library/includes/core/class-free-library-source-review-store.php';
require_once __DIR__ . '/../free-library/includes/core/class-free-library-catalogue-work-matcher.php';
require_once __DIR__ . '/fixtures/source-store-fake-wpdb.php';
require_once __DIR__ . '/fixtures/source-proposal-world.php';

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

/** The world of one source, with the review store over it. */
final class Review_World {
	public Proposal_Store_World $world;
	public Free_Library_Source_Review_Store $review;
	public Free_Library_Catalogue_Work_Matcher $matcher;
	public float $seconds = 0.0;
	public float $tick    = 0.0;

	public function __construct() {
		$this->world   = new Proposal_Store_World();
		$report        = array(
			'verified'              => true,
			'phase'                 => 'verify',
			'schema_version'        => 13,
			'target_schema_version' => 13,
			'status'                => 'verified',
			'phase_state'           => 'verified',
			'schema_state'          => 'ready',
			'marker_state'          => 'valid',
			'marker_status'         => 'ready',
			'marker_schema_version' => 13,
			'writes'                => array(
				'tables'  => array(),
				'options' => array(),
			),
			'errors'                => array(),
		);
		$this->review  = new Free_Library_Source_Review_Store(
			$this->world->db,
			'wp_',
			static fn(): array => $report,
			static fn(): string => '2026-02-03 04:05:06',
			function (): float {
				return $this->seconds += $this->tick;
			},
			// Account 5 is a reader.
			static fn( int $actor ): bool => 5 !== $actor
		);
		$this->matcher = new Free_Library_Catalogue_Work_Matcher( $this->world->db, 'wp_' );
	}

	public function file( int $id, string $locator, ?string $title = null, array $with = array(), array $authors = array( 'Ann Author' ) ): void {
		if ( null !== $title ) {
			$with['metadata'] = array(
				'title'       => $title,
				'authors'     => array_map( static fn( string $name ): array => array( 'name' => $name ), $authors ),
				'description' => 'Zebra in the description only',
				'origins'     => array(
					'title'       => 'epub',
					'authors'     => 'epub',
					'description' => 'epub',
				),
			);
		}
		$this->world->file( $id, $locator, $with );
	}

	/** Group, match and save one folder as the job does. */
	public function scan_folder( string $folder ): array {
		$loaded = $this->world->load( $folder );
		if ( 'not_found' === $loaded['reason_code'] ) {
			return array();
		}
		$works   = Free_Library_Source_Work_Grouper::group( $loaded['files'], $loaded['fixed_groups'], $loaded['linked_items'] );
		$matches = array_merge( ...array_map( array( $this->matcher, 'match' ), array_chunk( $works, Free_Library_Catalogue_Work_Matcher::MAX_WORKS ) ) );
		$files   = array_column( $loaded['files'], null, 'object_uuid' );
		$saved   = $this->world->save_works(
			$loaded,
			array_map( static fn( array $work, array $found ): array => Free_Library_Source_Work_Payload::build( $loaded['folder'], $files, $work, $found ), $works, $matches ),
			$folder
		);
		proposal_store_same( 'ok', $saved['state'], "folder {$folder} is saved: {$saved['reason_code']}" );
		return $saved['counts'];
	}

	/** A matching run: the stale folders are flagged and every flagged one is grouped. */
	public function scan(): array {
		$this->world->store->flag_stale_folders( array( 'schema_version' => 1, 'scan_ref' => $this->world->scan ) );
		$waiting = $this->world->store->folders_to_group( array( 'schema_version' => 1, 'scan_ref' => $this->world->scan, 'after_id' => 0, 'limit' => 100 ) );
		$totals  = array();
		foreach ( $waiting['folders'] as $folder ) {
			$name = $this->world->column( "SELECT o.locator_ref FROM wp_free_library_source_objects o WHERE o.id = {$folder['first_object_id']}" )[0];
			foreach ( $this->scan_folder( false === strrpos( $name, '/' ) ? '' : substr( $name, 0, strrpos( $name, '/' ) ) ) as $key => $count ) {
				$totals[ $key ] = ( $totals[ $key ] ?? 0 ) + $count;
			}
		}
		return $totals;
	}

	public function list( string $filter = 'all_open', string $search = '', int $page = 1, int $per_page = 100, ?string $source = null ): array {
		$result = $this->review->list_page( array( 'schema_version' => 1, 'source_id' => $source, 'filter' => $filter, 'search' => $search, 'page' => $page, 'per_page' => $per_page ) );
		proposal_store_same( 'ok', $result['state'], "the list is read: {$result['reason_code']}" );
		return $result;
	}

	/** Titles found by a search. */
	public function titles( string $search ): array {
		return array_map( static fn( array $row ): string => $row['payload']['edits']['title'] ?? $row['payload']['fields']['title'], $this->list( 'all_open', $search )['rows'] );
	}

	/** The row whose title or edited title is given. */
	public function row( string $title, string $filter = 'all_open' ): array {
		foreach ( $this->list( $filter )['rows'] as $row ) {
			if ( ( $row['payload']['edits']['title'] ?? $row['payload']['fields']['title'] ) === $title ) {
				return $row;
			}
		}
		proposal_store_assert( false, "a row titled {$title} under {$filter}" );
	}

	public static function ref( array $row ): array {
		return array( 'proposal_id' => $row['proposal_id'], 'revision' => $row['revision'] );
	}

	public function decide( string $action, array $rows, int $actor = 7 ): array {
		return $this->review->decide( array( 'schema_version' => 1, 'action' => $action, 'actor' => $actor, 'rows' => array_map( array( self::class, 'ref' ), $rows ) ) );
	}

	public function decide_all( string $action, string $filter, string $up_to, string $search = '' ): array {
		return $this->review->decide( array( 'schema_version' => 1, 'action' => $action, 'actor' => 7, 'all' => array( 'source_id' => null, 'filter' => $filter, 'search' => $search, 'up_to_id' => $up_to ) ) );
	}

	public function edit( array $row, array $edits ): array {
		return $this->review->edit( array( 'schema_version' => 1, 'proposal_id' => $row['proposal_id'], 'revision' => $row['revision'], 'edits' => $edits, 'actor' => 7 ) );
	}

	public function arrange( string $action, array $rows, int $actor = 7 ): array {
		return $this->world->store->arrange( array( 'schema_version' => 1, 'action' => $action, 'actor' => $actor, 'rows' => array_map( array( self::class, 'ref' ), $rows ) ), $this->matcher );
	}

	public function ignores(): int {
		return (int) $this->world->column( 'SELECT COUNT(*) FROM wp_free_library_source_ignores' )[0];
	}
}

// Every filter counts what paging through it gives, with and without a search.
$review = new Review_World();
$review->world->db->exec( "INSERT INTO wp_free_library_items VALUES (50, 'Held Book', NULL, NULL)" );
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
proposal_store_same( array( 'to_review' => 8, 'in_library' => 1, 'copies' => 1, 'check' => 2, 'skipped' => 1, 'all_open' => 10 ), $counts, 'the counts of the filters' );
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
foreach ( array( array( 'title' => '' ), array( 'title' => str_repeat( 'a', 501 ) ), array( 'authors' => 'Ann' ), array( 'authors' => array( '' ) ), array( 'item_type' => 'report' ), array( 'publisher' => 'x' ), array() ) as $refused ) {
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

echo "PASS: source review store\n";

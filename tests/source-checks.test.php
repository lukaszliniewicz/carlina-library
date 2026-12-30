<?php
/**
 * Contract coverage for check runs: packets, answers, standing corrections and undo.
 *
 * The service runs over the real review and proposal stores on the database double.
 *
 * @package FreeLibraryTests
 */

define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );
define( 'ARRAY_A', 'ARRAY_A' );

require_once __DIR__ . '/../free-library/includes/core/class-free-library-source-review-store.php';
require_once __DIR__ . '/../free-library/includes/core/class-free-library-catalogue-work-matcher.php';
require_once __DIR__ . '/../free-library/includes/services/class-free-library-source-checks.php';
require_once __DIR__ . '/fixtures/source-store-fake-wpdb.php';
require_once __DIR__ . '/fixtures/source-proposal-world.php';
require_once __DIR__ . '/fixtures/source-review-world.php';

function get_option( string $name, mixed $fallback = false ): mixed {
	return $fallback;
}

function proposal_store_assert( $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

function proposal_store_same( $expected, $actual, string $message ): void {
	proposal_store_assert( $expected === $actual, $message . ' (expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ')' );
}

function free_library_normalize_language_code( string $code, string $fallback ): string {
	return preg_match( '/^[A-Za-z]{2,3}(-[A-Za-z0-9]+)*$/', $code ) ? strtolower( $code ) : $fallback;
}

/** A review world with the check service over it. */
final class Checks_World {
	public Review_World $review;
	public Free_Library_Source_Checks $checks;
	public string $now     = '2026-03-01 10:00:00';
	public float $seconds  = 0.0;
	public float $tick     = 0.0;

	public function __construct() {
		$this->review = new Review_World();
		$report       = array(
			'verified'              => true,
			'phase'                 => 'verify',
			'schema_version'        => 14,
			'target_schema_version' => 14,
			'status'                => 'verified',
			'phase_state'           => 'verified',
			'schema_state'          => 'ready',
			'marker_state'          => 'valid',
			'marker_status'         => 'ready',
			'marker_schema_version' => 14,
			'writes'                => array(
				'tables'  => array(),
				'options' => array(),
			),
			'errors'                => array(),
		);
		$this->checks = new Free_Library_Source_Checks(
			$this->review->world->db,
			'wp_',
			static fn(): array => $report,
			$this->review->review,
			static fn( array $ids ): array => array_fill_keys( $ids, array( 'folder' => 'root' ) ),
			static fn( int $user ): string => "Person {$user}",
			static fn( int $actor ): bool => 5 !== $actor,
			fn(): string => $this->now,
			function (): float {
				return $this->seconds += $this->tick;
			}
		);
	}

	/** A person's edit in the review list. */
	public function person( string $title, array $edits ): array {
		$row = $this->review->row( $title );
		return $this->checks->by_person( $row['proposal_id'], array_keys( $edits ), fn(): array => $this->review->edit( $row, $edits ) );
	}

	public function count( string $sql ): int {
		return (int) $this->review->world->column( $sql )[0];
	}

	/** The payload of the only proposal whose files or edits carry a title. */
	public function payload( string $uuid ): array {
		return json_decode( $this->review->world->column( "SELECT payload FROM wp_free_library_source_proposals WHERE proposal_uuid = '{$uuid}'" )[0], true );
	}

	/** Uuid of a proposal by the title the files give. */
	public function id( string $title ): string {
		foreach ( $this->review->world->column( 'SELECT proposal_uuid FROM wp_free_library_source_proposals ORDER BY id' ) as $uuid ) {
			if ( $this->payload( $uuid )['fields']['title'] === $title ) {
				return $uuid;
			}
		}
		proposal_store_assert( false, "a proposal of {$title}" );
	}
}

function ok( array $result, string $message ): array {
	proposal_store_same( 'ok', $result['state'], $message . ': ' . $result['reason_code'] );
	return $result['result'];
}

function refused( string $reason, array $result, string $message ): void {
	proposal_store_same( $reason, $result['reason_code'], $message );
}

/** The answers that say every work of a packet is right. */
function all_right( array $packet ): array {
	return array_map( static fn( array $work ): array => array( 'id' => $work['id'], 'ok' => true ), $packet['works'] );
}

$world = new Checks_World();
$book  = static function ( int $id, string $title, array $more = array(), string $ext = 'epub' ) use ( $world ): void {
	$metadata = $more + array(
		'title'    => $title,
		'authors'  => array( array( 'name' => 'Ann Author' ) ),
		'language' => 'en',
		'isbn'     => array( '9780306406157' ),
		'pages'    => str_repeat( "The first page of {$title} says who wrote it.\n", 8 ),
		'origins'  => array(
			'title'   => 'pdf_info',
			'authors' => 'pdf_info',
			'isbn'    => 'pdf_text',
			'language' => 'pdf_text',
		),
	);
	$world->review->world->file( $id, "root/shelf/book{$id}.{$ext}", array( 'metadata' => $metadata ) );
};
for ( $i = 1; $i <= 5; $i++ ) {
	$book( $i, "Story {$i}" );
}
$book( 6, 'Scanned', array( 'pages' => 'II' ), 'pdf' );
$world->review->scan();

refused( 'forbidden', $world->checks->start( 5 ), 'a reader may not check' );
refused( 'not_found', $world->checks->start( 7, '33333333-3333-4333-8333-333333333333' ), 'an unknown source' );
refused( 'invalid_request', $world->checks->start( 7, null, 'skipped' ), 'another filter' );
refused( 'invalid_request', $world->checks->start( 7, null, 'to_review', false, 21 ), 'too large a packet' );

// A run hands out its first packet at once.
$run = ok( $world->checks->start( 7, null, 'to_review', false, 2 ), 'start' );
proposal_store_same( array( 6, false, 6, 2 ), array( $run['total'], $run['resumed'], $run['remaining'], count( $run['works'] ) ), 'six works, two out' );
proposal_store_same( '2026-03-01T10:30:00Z', $run['until'], 'out for half an hour' );
proposal_store_assert( str_contains( $run['instructions'], 'Answer every work' ), 'instructions come with a start' );
$first = $run['works'][0];
proposal_store_same( 'shelf', $first['folder'], 'the folder within the source' );
proposal_store_same( array( 'book1.epub' ), $first['files'], 'file names' );
proposal_store_same( array( 'Ann Author' ), $first['found']['authors'], 'authors as names' );
proposal_store_same( '9780306406157', $first['found']['isbn'], 'one ISBN' );
proposal_store_same( 'pdf_info', $first['from']['title'], 'where the title is from' );
proposal_store_assert( str_contains( $first['pages'], 'Story 1' ) && ! isset( $first['picture'] ) && ! isset( $first['settled'] ) && ! isset( $first['found']['doi'] ), 'the excerpt, and nothing empty' );
proposal_store_same( array( 'published', 'publisher' ), $first['missing'], 'what it does not have is named' );
proposal_store_assert( ! str_contains( json_encode( $world->review->list() ), 'first page of' ), 'no excerpt in the list' );
proposal_store_assert( ! str_contains( implode( '', $world->review->world->column( 'SELECT payload FROM wp_free_library_source_proposals' ) ), 'first page of' ), 'no excerpt in a proposal' );

$other = ok( $world->checks->claim( 7, $run['run'], 2 ), 'a second claim' );
proposal_store_same( array(), array_intersect( array_column( $run['works'], 'id' ), array_column( $other['works'], 'id' ) ), 'never the same work twice' );
proposal_store_assert( ! isset( $other['instructions'] ), 'no instructions unless asked' );
$again = ok( $world->checks->start( 7, null, 'to_review', false, 20 ), 'start again' );
proposal_store_same( array( true, $run['run'], 2 ), array( $again['resumed'], $again['run'], count( $again['works'] ) ), 'the open run goes on' );
proposal_store_assert( $again['works'][1]['picture'], 'hardly any text asks for a picture' );
ok( $world->checks->release( 7, $run['run'], $again['token'] ), 'release' );
$someone = ok( $world->checks->start( 8, null, 'to_review', false, 20 ), 'another person' );
proposal_store_same( 2, count( $someone['works'] ), 'works out in one run are not handed out by another' );
ok( $world->checks->release( 8, $someone['run'], $someone['token'] ), 'release theirs' );
refused( 'not_owner', $world->checks->claim( 8, $run['run'] ), 'claim is the owner\'s' );

// A refused submit writes nothing.
$ids  = array_column( $run['works'], 'id' );
$good = array(
	array( 'id' => $ids[0], 'set' => array( 'title' => 'Better One', 'authors' => array( 'Zed Writer' ), 'language' => 'PL', 'series' => 'Lakes', 'isbn' => '978-0-306-40615-7' ), 'why' => "title\npage" ),
	array( 'id' => $ids[1], 'unsure' => 'two years are printed' ),
);
foreach (
	array(
		array( array( $good[0] ), 'has no answer' ),
		array( array( $good[0], $good[0] ), 'is answered twice' ),
		array( array( $good[0], array( 'id' => $ids[1] ) ), 'needs ok, set or unsure' ),
		array( array( $good[0], array( 'id' => $ids[1], 'ok' => true, 'why' => 'x' ) ), 'takes ok only as true and alone' ),
		array( array( $good[0], array( 'id' => $ids[1], 'set' => array( 'isbn' => '123' ) ) ), 'set.isbn is not a valid value' ),
		array( array( $good[0], array( 'id' => $ids[1], 'set' => array( 'title' => '' ) ) ), 'set.title is not a valid value' ),
		array( array( $good[0], array( 'id' => $ids[1], 'set' => array( 'title' => null ) ) ), 'set.title is not a valid value' ),
		array( array( $good[0], array( 'id' => $ids[1], 'set' => array( 'tags' => 'x' ) ) ), 'set does not take tags' ),
		array( array( $good[0], array( 'id' => $ids[1], 'unsure' => str_repeat( 'x', 301 ) ) ), 'unsure must be a short line of text' ),
		array( array( $good[0], $good[1], array( 'id' => 'nonsense', 'ok' => true ) ), 'is not a work of this packet' ),
	) as list( $answers, $problem )
) {
	$result = $world->checks->submit( 7, $run['run'], $run['token'], $answers );
	proposal_store_same( array( 'invalid_answers', $problem ), array( $result['reason_code'], $result['detail']['problem'] ?? '' ), "refused: {$problem}" );
}
proposal_store_same( 0, $world->count( 'SELECT COUNT(*) FROM wp_free_library_check_works WHERE answer IS NOT NULL' ), 'nothing recorded' );
proposal_store_same( 1, $world->count( 'SELECT MAX(revision) FROM wp_free_library_source_proposals' ), 'nothing edited' );
refused( 'stale_token', $world->checks->submit( 7, $run['run'], 'nope', $good ), 'an unknown token' );

// A person's correction between claim and submit survives.
$row = $world->review->list()['rows'];
foreach ( $row as $listed ) {
	if ( $listed['proposal_id'] === $ids[0] ) {
		proposal_store_same( 'ok', $world->review->edit( $listed, array( 'title' => 'Typed by hand' ) )['state'], 'a person corrects' );
	}
}
$done = ok( $world->checks->submit( 7, $run['run'], $run['token'], $good, false ), 'submit' );
proposal_store_same( array( 'run' => $run['run'], 'checked' => 2, 'changed' => 1, 'left_as_edited' => 1, 'gone' => 0, 'remaining' => 4 ), $done, 'the counts' );
$edits = $world->payload( $ids[0] )['edits'];
proposal_store_same( array( 'Typed by hand', 'pl', 'Lakes' ), array( $edits['title'], $edits['language'], $edits['series'] ), 'the person wins, the rest is written' );
proposal_store_assert( ! isset( $edits['isbn'] ), 'a value equal to what is there is not an edit' );
$revisions = $world->count( 'SELECT SUM(revision) FROM wp_free_library_source_proposals' );
proposal_store_same( $done, ok( $world->checks->submit( 7, $run['run'], $run['token'], $good, false ), 'the same call again' ), 'answers the same counts' );
proposal_store_same( $revisions, $world->count( 'SELECT SUM(revision) FROM wp_free_library_source_proposals' ), 'and writes nothing' );

// What the review list is told.
$rows = $world->review->list()['rows'];
$made = $world->checks->made_by_agent( $rows );
proposal_store_same( array( 'authors', 'language', 'series' ), $made[ $ids[0] ]['fields'], 'standing corrections, without the person\'s' );
proposal_store_same( array( 'authors' => array( 'Ann Author' ), 'language' => 'en', 'series' => '' ), $made[ $ids[0] ]['was'], 'what taking them back shows' );
proposal_store_same( 'title page', $made[ $ids[0] ]['why'], 'why, on one line' );
proposal_store_same( 'two years are printed', $made[ $ids[1] ]['unsure'], 'the doubt' );
proposal_store_same( 2, $world->review->list( 'by_agent' )['total'], 'the filter of the agent\'s work' );

// The next packet shows the person's and the agent's edits apart.
$next = ok( $world->checks->start( 7, null, 'all_open', true, 1 ), 'check again' );
proposal_store_same( array( 'title' ), $next['works'][0]['settled'], 'only the person\'s field is settled' );
proposal_store_same( 'agent', $next['works'][0]['from']['language'], 'an agent\'s value says so' );
$later = ok( $world->checks->submit( 7, $next['run'], $next['token'], array( array( 'id' => $ids[0], 'set' => array( 'language' => 'de', 'title' => 'Mine' ) ) ), true, 1 ), 'a second correction' );
proposal_store_same( array( 1, 1, 1 ), array( $later['changed'], $later['left_as_edited'], count( $later['next']['works'] ) ), 'the next packet comes with it' );
$made = $world->checks->made_by_agent( $world->review->list()['rows'] );
proposal_store_same( array( 'pl', 'pl', null ), array( $made[ $ids[0] ]['was']['language'], $made[ $ids[0] ]['back']['language'], $made[ $ids[0] ]['back']['series'] ), 'taking it back shows and sends the earlier edit, or none' );
ok( $world->checks->release( 7, $next['run'], $later['next']['token'] ), 'release' );

// A person overrides everything the agent did: the filter lets go.
$world->person( 'Typed by hand', array( 'authors' => array( 'My Own' ), 'language' => 'fr', 'series' => 'Hills' ) );
proposal_store_assert( ! isset( $world->checks->made_by_agent( $world->review->list()['rows'] )[ $ids[0] ] ), 'no correction stands' );
proposal_store_same( 1, $world->review->list( 'by_agent' )['total'], 'only the doubt is left' );

// Late but not handed to anybody else is accepted; handed out again is not.
$held = ok( $world->checks->claim( 7, $run['run'], 1 ), 'claim one' );
proposal_store_assert( $held['works'], 'one of the run is out again' );
$world->now = '2026-03-01 12:00:00';
ok( $world->checks->submit( 7, $run['run'], $other['token'], all_right( $other ), false ), 'late, not handed out' );
$taken = ok( $world->checks->claim( 7, $run['run'], 20 ), 'a late claim takes what expired' );
proposal_store_assert( in_array( $held['works'][0]['id'], array_column( $taken['works'], 'id' ), true ), 'the expired work is handed out again' );
refused( 'stale_token', $world->checks->submit( 7, $run['run'], $held['token'], all_right( $held ) ), 'the old token holds nothing' );

// A work that is no longer open is gone.
$skip = $taken['works'][0]['id'];
foreach ( $world->review->list()['rows'] as $listed ) {
	if ( $listed['proposal_id'] === $skip ) {
		$world->review->decide( 'skip', array( $listed ) );
	}
}
$end = ok( $world->checks->submit( 7, $run['run'], $taken['token'], all_right( $taken ) ), 'submit the rest' );
proposal_store_same( array( 1, 0, false ), array( $end['gone'], $end['remaining'], isset( $end['next'] ) ), 'one gone, none left, no next' );
proposal_store_same( 'done', ok( $world->checks->status( 7, $run['run'] ), 'status' )['state'], 'the run is done' );
refused( 'nothing_to_check', $world->checks->start( 7, null, 'to_review' ), 'answered works are left out' );

$list = ok( $world->checks->runs( 8 ), 'everybody sees the runs' )['runs'];
$mine = array_values( array_filter( $list, static fn( array $row ): bool => $row['run'] === $run['run'] ) )[0];
proposal_store_same( array( 'Person 7', 'done', '2026-03-01T10:00:00Z' ), array( $mine['by'], $mine['state'], $mine['date'] ), 'who, how and when' );
proposal_store_same( array( 'checked' => 5, 'changed' => 1, 'unsure' => 1, 'waiting' => 0, 'to_undo' => 1 ), $mine['counts'], 'its counts' );

// A later answer settles an earlier doubt.
proposal_store_same( 1, $world->review->list( 'by_agent' )['total'], 'the doubt still stands' );
$rest = ok( $world->checks->start( 7, null, 'all_open', true, 20 ), 'the open run goes on' );
proposal_store_same( true, $rest['resumed'], 'it is the same run' );
ok( $world->checks->submit( 7, $rest['run'], $rest['token'], all_right( $rest ), false ), 'all is right' );
proposal_store_same( 0, $world->review->list( 'by_agent' )['total'], 'nothing is left for a person' );

// Undo: a new run, taken back by somebody else.
$undo = new Checks_World();
foreach ( array( 1 => 'One', 2 => 'Two', 3 => 'Three' ) as $i => $title ) {
	$undo->review->file( $i, "root/{$i}.epub", $title );
}
$undo->review->scan();
$undo->review->edit( $undo->review->row( 'Two' ), array( 'publisher' => 'Earlier' ) );
$run     = ok( $undo->checks->start( 7, null, 'all_open', true ), 'start' );
$set     = static fn( string $title, array $set ): array => array( 'id' => $undo->id( $title ), 'set' => $set, 'why' => 'x' );
$answers = array( $set( 'One', array( 'title' => 'One, revised', 'series' => 'S' ) ), $set( 'Two', array( 'authors' => array() ) ), $set( 'Three', array( 'title' => 'Third' ) ) );
ok( $undo->checks->submit( 7, $run['run'], $run['token'], $answers ), 'submit' );
proposal_store_same( array(), $undo->payload( $undo->id( 'Two' ) )['edits']['authors'], 'a wrong value can be removed' );
$undo->review->edit( $undo->review->row( 'One, revised' ), array( 'series' => 'Kept' ) );
$undo->review->decide( 'accept', array( $undo->review->row( 'Third' ) ) );
refused( 'forbidden', $undo->checks->undo( 5, $run['run'] ), 'a reader may not undo' );
$undo->tick = 100;
$part       = ok( $undo->checks->undo( 8, $run['run'] ), 'undo' );
proposal_store_same( array( 1, true ), array( $part['undone'], $part['more'] ), 'bounded in time' );
$undo->tick = 0;
$all        = ok( $undo->checks->undo( 8, $run['run'] ), 'go on' );
proposal_store_same( array( 'run' => $run['run'], 'undone' => 2, 'left_as_edited' => 1, 'left_added' => 1, 'to_undo' => 0, 'more' => false ), $all, 'the counts of undo' );
proposal_store_same( array( 'series' => 'Kept' ), $undo->payload( $undo->id( 'One' ) )['edits'], 'what the person changed stays' );
proposal_store_same( array( 'publisher' => 'Earlier' ), $undo->payload( $undo->id( 'Two' ) )['edits'], 'the edit that stood before' );
proposal_store_same( array( 'title' => 'Third' ), $undo->payload( $undo->id( 'Three' ) )['edits'], 'an added work is left' );
refused( 'run_undone', $undo->checks->claim( 7, $run['run'] ), 'no claim of an undone run' );
refused( 'run_undone', $undo->checks->submit( 7, $run['run'], $run['token'], $answers ), 'no submit either' );
proposal_store_same( 0, $undo->review->list( 'by_agent' )['total'], 'an undone run leaves the filter' );

// A call that stops between the edit and its record still knows the edit for its own.
$stop = new Checks_World();
$stop->review->file( 1, 'root/a.epub', 'Alone' );
$stop->review->scan();
$run    = ok( $stop->checks->start( 7 ), 'start' );
$answer = array( array( 'id' => $stop->id( 'Alone' ), 'set' => array( 'series' => 'Once' ) ) );
$stop->review->world->db->fail_write = "SET state = 'changed'";
refused( 'transient_failure', $stop->checks->submit( 7, $run['run'], $run['token'], $answer ), 'the record fails' );
$sent = ok( $stop->checks->submit( 7, $run['run'], $run['token'], $answer ), 'sent again' );
proposal_store_same( array( 1, 0 ), array( $sent['changed'], $sent['left_as_edited'] ), 'counted as the agent\'s' );
ok( $stop->checks->undo( 7, $run['run'] ), 'and undone' );
proposal_store_assert( empty( $stop->payload( $stop->id( 'Alone' ) )['edits'] ), 'null takes the edit back' );

// The same without sending it again: undo finds what was written.
$stop->review->world->db->fail_write = "SET state = 'changed'";
$run    = ok( $stop->checks->start( 7, null, 'to_review', true ), 'start' );
refused( 'transient_failure', $stop->checks->submit( 7, $run['run'], $run['token'], $answer ), 'the record fails' );
$back = ok( $stop->checks->undo( 7, $run['run'] ), 'undo at once' );
proposal_store_same( array( 1, 0 ), array( $back['undone'], $back['left_as_edited'] ), 'counted' );
proposal_store_assert( empty( $stop->payload( $stop->id( 'Alone' ) )['edits'] ), 'and taken back' );

// Four answers in a row, one of which sets a value again: each goes back to the one it built on.
$chain = static function (): array {
	$world = new Checks_World();
	$world->review->file( 1, 'root/a.epub', 'File' );
	$world->review->scan();
	$uuid = $world->id( 'File' );
	$set  = static function ( string $title, string $stop = '' ) use ( $world, $uuid ): string {
		$world->now                           = gmdate( 'Y-m-d H:i:s', strtotime( $world->now . ' UTC' ) + 60 );
		$run                                  = ok( $world->checks->start( 7, null, 'to_review', true ), 'start' );
		$world->review->world->db->fail_write = $stop;
		$sent                                 = $world->checks->submit( 7, $run['run'], $run['token'], array( array( 'id' => $uuid, 'set' => array( 'title' => $title ) ) ) );
		proposal_store_same( '' === $stop, 'ok' === $sent['state'], "set {$title}: " . $sent['reason_code'] );
		return $run['run'];
	};
	return array( $world, $set, static fn(): ?string => $world->payload( $uuid )['edits']['title'] ?? null, $uuid );
};
list( $world, $set, $title ) = $chain();
$runs                        = array( $set( 'One' ), $set( 'Two' ), $set( 'One' ), $set( 'Three' ) );
ok( $world->checks->undo( 7, $runs[0] ), 'undo the first of four' );
ok( $world->checks->undo( 7, $runs[3] ), 'undo the last' );
proposal_store_same( 'One', $title(), 'the third had set the same as the first, and stands' );
ok( $world->checks->undo( 7, $runs[2] ), 'undo the third' );
ok( $world->checks->undo( 7, $runs[1] ), 'undo the second' );
proposal_store_same( null, $title(), 'nothing is left' );

// What stands cannot be read, or a later answer cannot be put right: nothing is undone, and the next call does it.
foreach ( array( array( 'fail_read', 'n.state AS run_state' ), array( 'fail_read', 'AND id <> 1 AND answer IS NOT NULL' ), array( 'fail_write', 'SET answer = ' ) ) as list( $kind, $place ) ) {
	list( $world, $set, $title )         = $chain();
	$runs                                = array( $set( 'One' ), $set( 'Two' ) );
	$world->review->world->db->{ $kind } = $place;
	refused( 'transient_failure', $world->checks->undo( 7, $runs[0] ), "{$kind}: {$place}" );
	proposal_store_same( 1, $world->count( "SELECT COUNT(*) FROM wp_free_library_check_works WHERE id = 1 AND state = 'changed'" ), 'the work is not called undone' );
	ok( $world->checks->undo( 7, $runs[0] ), 'the next call' );
	ok( $world->checks->undo( 7, $runs[1] ), 'and the later run' );
	proposal_store_same( null, $title(), "nothing comes back: {$place}" );
}

// A packet that cannot be made gives its works back, at the start and after an answer.
$world = new Checks_World();
$world->review->file( 1, 'root/a.epub', 'File' );
$world->review->file( 2, 'root/b.epub', 'Other' );
$world->review->scan();
$world->review->world->db->fail_read = 'o.object_uuid, a.metadata';
refused( 'transient_failure', $world->checks->start( 7, null, 'to_review', false, 1 ), 'the first packet fails' );
$run = ok( $world->checks->start( 7, null, 'to_review', false, 1 ), 'the next call' );
proposal_store_same( 1, count( $run['works'] ), 'has the work' );
$world->review->world->db->fail_read = 'o.object_uuid, a.metadata';
$sent = ok( $world->checks->submit( 7, $run['run'], $run['token'], all_right( $run ), true, 1 ), 'the answer is written' );
proposal_store_same( array( 1, false ), array( $sent['remaining'], isset( $sent['next'] ) ), 'without another packet' );
proposal_store_same( 1, count( ok( $world->checks->claim( 7, $run['run'] ), 'claimed later' )['works'] ), 'which can be claimed at once' );

// An answer whose last record failed counts like any other, for an earlier undo and for a person's edit.
list( $world, $set, $title ) = $chain();
$runs                        = array( $set( 'One' ), $set( 'Two', "SET state = 'changed'" ) );
ok( $world->checks->undo( 7, $runs[0] ), 'undo the first' );
ok( $world->checks->undo( 7, $runs[1] ), 'undo the unfinished one' );
proposal_store_same( null, $title(), 'the first does not come back' );
list( $world, $set, $title, $uuid ) = $chain();
$run                                = $set( 'One', "SET state = 'changed'" );
$world->person( 'One', array( 'title' => 'One' ) );
$undone = ok( $world->checks->undo( 7, $run ), 'undo after a person agreed' );
proposal_store_same( array( 'One', 0 ), array( $title(), $undone['undone'] ), 'what a person took for theirs stays' );

// What cannot be noted is not said to be saved, and saving again notes it.
foreach ( array( 'fail_read' => 'SELECT id, answer FROM', 'fail_write' => 'SET answer = ' ) as $kind => $place ) {
	list( $world, $set, $title )         = $chain();
	$run                                 = $set( 'One' );
	$world->review->world->db->{ $kind } = $place;
	proposal_store_same( 'transient_failure', $world->person( 'One', array( 'title' => 'One' ) )['reason_code'], "{$kind}: a person agrees" );
	proposal_store_same( 'ok', $world->person( 'One', array( 'title' => 'One' ) )['state'], 'and again' );
	ok( $world->checks->undo( 7, $run ), 'undo' );
	proposal_store_same( 'One', $title(), 'theirs stays' );
}

// What a person took away is not set again.
list( $world, $set, $title ) = $chain();
$set( 'One' );
$world->person( 'One', array( 'title' => null ) );
$run = ok( $world->checks->start( 7, null, 'to_review', true ), 'check once more' );
proposal_store_same( array( 'title' ), $run['works'][0]['settled'], 'the packet says whose it is' );
$sent = ok( $world->checks->submit( 7, $run['run'], $run['token'], array( array( 'id' => $run['works'][0]['id'], 'set' => array( 'title' => 'One' ) ) ) ), 'the agent insists' );
proposal_store_same( array( null, 0, 1 ), array( $title(), $sent['changed'], $sent['left_as_edited'] ), 'in vain' );

// Not even when the run it had answered was undone in between.
ok( $world->checks->undo( 7, $run['run'] ), 'undo the last run' );
list( $world, $set, $title, $uuid ) = $chain();
$run                                = $set( 'One' );
$world->person( 'One', array( 'title' => null ) );
ok( $world->checks->undo( 7, $run ), 'undo' );
proposal_store_same( 0, $world->review->list( 'by_agent' )['total'], 'nothing of the agent stands' );
$run = ok( $world->checks->start( 7, null, 'to_review', true ), 'check once more' );
proposal_store_same( array( 'title' ), $run['works'][0]['settled'], 'it is still the person\'s' );
$sent = ok( $world->checks->submit( 7, $run['run'], $run['token'], array( array( 'id' => $uuid, 'set' => array( 'title' => 'One' ) ) ) ), 'the agent insists' );
proposal_store_same( array( null, 0, 1 ), array( $title(), $sent['changed'], $sent['left_as_edited'] ), 'in vain' );

// An earlier doubt that cannot be settled holds the answer up, and sending it again settles it.
foreach ( array( 'fail_read' => 'INSTR(answer', 'fail_write' => 'SET answer = ' ) as $kind => $place ) {
	list( $world, , , $uuid ) = $chain();
	$run                      = ok( $world->checks->start( 7, null, 'to_review', true ), 'start' );
	ok( $world->checks->submit( 7, $run['run'], $run['token'], array( array( 'id' => $uuid, 'unsure' => 'Whose is it?' ) ) ), 'a doubt' );
	$run                                 = ok( $world->checks->start( 7, null, 'to_review', true ), 'start again' );
	$world->review->world->db->{ $kind } = $place;
	refused( 'transient_failure', $world->checks->submit( 7, $run['run'], $run['token'], all_right( $run ) ), "{$kind}: the doubt cannot be settled" );
	ok( $world->checks->submit( 7, $run['run'], $run['token'], all_right( $run ) ), 'and again' );
	ok( $world->checks->undo( 7, $run['run'] ), 'undo' );
	proposal_store_same( 0, $world->review->list( 'by_agent' )['total'], 'the doubt does not come back' );
}

// A call that stopped after its edit is answered anew: the edit stays the agent's, with what stood before it.
foreach ( array( 'right' => array( 'ok' => true ), 'another' => array( 'set' => array( 'title' => 'Two' ) ) ) as $what => $second ) {
	list( $world, $set, $title, $uuid ) = $chain();
	$run                                = $set( 'One', "SET state = 'changed'" );
	$world->now                         = '2026-03-05 10:00:00';
	$packet                             = ok( $world->checks->claim( 7, $run ), 'claimed again' );
	ok( $world->checks->submit( 7, $run, $packet['token'], array( array( 'id' => $uuid ) + $second ) ), "and answered: {$what}" );
	proposal_store_same( 'right' === $what ? 'One' : 'Two', $title(), 'what stands' );
	proposal_store_same( 1, ok( $world->checks->undo( 7, $run ), 'undo' )['undone'], 'it is taken back' );
	proposal_store_same( null, $title(), 'to what the file says' );
}

// Nor does an answer that replaces an unfinished one forget what a person took away.
list( $world, $set, $title, $uuid ) = $chain();
$run                                = $set( 'One', "SET state = 'changed'" );
$world->person( 'One', array( 'title' => null ) );
$world->now = '2026-03-05 10:00:00';
$packet     = ok( $world->checks->claim( 7, $run ), 'claimed again' );
ok( $world->checks->submit( 7, $run, $packet['token'], all_right( $packet ) ), 'and answered: right' );
$run = ok( $world->checks->start( 7, null, 'to_review', true ), 'check once more' );
ok( $world->checks->submit( 7, $run['run'], $run['token'], array( array( 'id' => $uuid, 'set' => array( 'title' => 'One' ) ) ) ), 'the agent insists' );
proposal_store_same( null, $title(), 'in vain' );

// A run that is taken back lets go of what nobody answers any more, and says what is left to do.
$world = new Checks_World();
foreach ( array( 1, 2, 3 ) as $i ) {
	$world->review->file( $i, "root/{$i}.epub", "T{$i}" );
}
$world->review->scan();
$run = ok( $world->checks->start( 7, null, 'to_review', false, 2 ), 'start' );
$run = array( 'given' => $run ) + ok( $world->checks->submit( 7, $run['run'], $run['token'], array_map( static fn( array $work ): array => array( 'id' => $work['id'], 'set' => array( 'series' => 'S' ) ), $run['works'] ), true, 1 ), 'two answers, one more out' );
proposal_store_same( 2, ok( $world->checks->runs( 7 ), 'runs' )['runs'][0]['counts']['to_undo'], 'two can be taken back' );
$world->tick = 100;
$part        = ok( $world->checks->undo( 7, $run['run'] ), 'undo a part' );
proposal_store_same( array( true, 1 ), array( $part['more'], $part['to_undo'] ), 'one is left' );
$listed = ok( $world->checks->runs( 7 ), 'runs' )['runs'][0];
proposal_store_same( array( 'undone', 1 ), array( $listed['state'], $listed['counts']['to_undo'] ), 'and the list says so' );
proposal_store_same( 1, $world->review->list( 'by_agent' )['total'], 'the one whose correction stands is still among the agent\'s' );
proposal_store_same( 3, count( ok( $world->checks->start( 8 ), 'somebody else starts' )['works'] ), 'with the work that was out, too' );
$world->tick = 0;
proposal_store_same( 0, ok( $world->checks->undo( 7, $run['run'] ), 'undo the rest' )['to_undo'], 'nothing is left' );

// Whose a value is.
$own = new Checks_World();
$own->review->file( 1, 'root/a.epub', 'First' );
$own->review->scan();
$uuid    = $own->id( 'First' );
$correct = static function ( string $title, string $time ) use ( $own, $uuid ): string {
	$own->now = $time;
	$run      = ok( $own->checks->start( 7, null, 'to_review', true ), 'start' );
	ok( $own->checks->submit( 7, $run['run'], $run['token'], array( array( 'id' => $uuid, 'set' => array( 'title' => $title ) ) ) ), "correct to {$title}" );
	return $run['run'];
};
$title   = static fn(): string => $own->payload( $uuid )['edits']['title'] ?? 'First';
$one     = $correct( 'Second', '2026-03-02 10:00:00' );
$two     = $correct( 'Third', '2026-03-02 11:00:00' );
$three   = $correct( 'Second', '2026-03-02 12:00:00' );
ok( $own->checks->undo( 7, $one ), 'undo the first' );
proposal_store_same( 'Second', $title(), 'the same value of a later run stays' );
ok( $own->checks->undo( 7, $three ), 'undo the last' );
proposal_store_same( 'Third', $title(), 'what stood before it' );
ok( $own->checks->undo( 7, $two ), 'undo the one between' );
proposal_store_same( 'First', $title(), 'a run that was undone earlier does not come back' );
$correct( 'Second', '2026-03-02 13:00:00' );
$own->person( 'Second', array( 'title' => 'Mine' ) );
$own->person( 'Mine', array( 'title' => 'Second' ) );
$run = ok( $own->checks->start( 7, null, 'to_review', true ), 'start' );
proposal_store_same( array( 'title' ), $run['works'][0]['settled'], 'what a person types again is theirs' );

// The same call again answers with the same next packet.
$twice = new Checks_World();
foreach ( array( 1, 2, 3, 4 ) as $i ) {
	$twice->review->file( $i, "root/{$i}.epub", "T{$i}" );
}
$twice->review->scan();
$run   = ok( $twice->checks->start( 7, null, 'to_review', false, 1 ), 'start' );
$first = ok( $twice->checks->submit( 7, $run['run'], $run['token'], all_right( $run ), true, 1 ), 'submit' );
$again = ok( $twice->checks->submit( 7, $run['run'], $run['token'], all_right( $run ), true, 1 ), 'the answer was lost' );
proposal_store_same( array( $first['next']['token'], $first['next']['works'] ), array( $again['next']['token'], $again['next']['works'] ), 'the same packet' );
proposal_store_same( 1, $twice->count( "SELECT COUNT(*) FROM wp_free_library_check_works WHERE state = 'out'" ), 'and no other is out' );
$twice->review->world->db->fail_read = 'o.object_uuid, a.metadata';
$blind = ok( $twice->checks->submit( 7, $run['run'], $run['token'], all_right( $run ), true, 1 ), 'once more, and the packet cannot be read' );
proposal_store_same( false, isset( $blind['next'] ), 'it does not come' );
$next  = ok( $twice->checks->submit( 7, $run['run'], $first['next']['token'], all_right( $first['next'] ), true, 1 ), 'go on' );
$late  = ok( $twice->checks->submit( 7, $run['run'], $run['token'], all_right( $run ), true, 1 ), 'the first call, very late' );
proposal_store_assert( ! in_array( $late['next']['token'], array( $first['next']['token'], $next['next']['token'] ), true ), 'a token is never given to two packets' );

// A work whose time is over goes to another run, and the late answer no longer counts.
$slow = new Checks_World();
$slow->review->file( 1, 'root/a.epub', 'Slow' );
$slow->review->scan();
$old       = ok( $slow->checks->start( 7 ), 'start' );
$slow->now = '2026-03-01 11:00:00';
$new       = ok( $slow->checks->start( 8 ), 'another person starts' );
ok( $slow->checks->submit( 8, $new['run'], $new['token'], array( array( 'id' => $slow->id( 'Slow' ), 'set' => array( 'title' => 'Newer' ) ) ) ), 'and answers' );
refused( 'stale_token', $slow->checks->submit( 7, $old['run'], $old['token'], array( array( 'id' => $old['works'][0]['id'], 'set' => array( 'title' => 'Older' ) ) ) ), 'too late' );
proposal_store_same( 'Newer', $slow->payload( $new['works'][0]['id'] )['edits']['title'], 'the newer answer stays' );

// Before the upgrade has made the tables nothing breaks.
$bare = new Checks_World();
$bare->review->file( 1, 'root/a.epub', 'Alone' );
$bare->review->scan();
$bare->review->world->db->db->exec( 'DROP TABLE wp_free_library_check_works; DROP TABLE wp_free_library_check_runs' );
refused( 'checks_not_ready', $bare->checks->start( 7 ), 'the tools say the tables are missing' );
proposal_store_same( array(), $bare->checks->made_by_agent( $bare->review->list()['rows'] ), 'rows carry nothing' );
proposal_store_same( 0, $bare->review->list( 'by_agent' )['total'], 'the filter is empty' );
proposal_store_same( 'ok', $bare->person( 'Alone', array( 'title' => 'Mine' ) )['state'], 'a person can edit' );
proposal_store_assert( ! $bare->checks->tables_exist(), 'and the upgrade can tell' );

// A preview counts what a run would take, without the works a catalogue file brought and those answered before.
$look = new Checks_World();
foreach ( array( 1, 2, 3 ) as $i ) {
	$look->review->file( $i, "root/{$i}.epub", "T{$i}" );
}
$look->review->scan();
$look->review->world->db->exec( "UPDATE wp_free_library_source_proposals SET first_scan_id = 0 WHERE proposal_uuid = '" . $look->id( 'T1' ) . "'" );
$would = static fn( bool $again = false ): array => ok( $look->checks->preview( 7, null, 'all_open', $again ), 'preview' );
proposal_store_same( array( 'works' => 2, 'resumed' => false ), $would(), 'what was scanned' );
proposal_store_same( 0, $look->count( 'SELECT COUNT(*) FROM wp_free_library_check_runs' ), 'and nothing is started' );
$run = ok( $look->checks->start( 7, null, 'all_open', false, 1 ), 'start' );
proposal_store_same( $would()['works'], $run['total'] , 'as many as a run has' );
$sent = ok( $look->checks->submit( 7, $run['run'], $run['token'], all_right( $run ), true, 1 ), 'one' );
proposal_store_same( array( 'works' => 1, 'resumed' => true ), $would(), 'an open run goes on' );
$left = $sent['next']['works'][0]['id'];
$look->review->world->db->exec( "UPDATE wp_free_library_source_proposals SET proposal_state = 'accepted' WHERE proposal_uuid = '{$left}'" );
proposal_store_same( 0, $would()['works'], 'without what is no longer open' );
$look->review->world->db->exec( "UPDATE wp_free_library_source_proposals SET proposal_state = 'open' WHERE proposal_uuid = '{$left}'" );
ok( $look->checks->submit( 7, $run['run'], $sent['next']['token'], all_right( $sent['next'] ), false ), 'two' );
proposal_store_same( array( 0, 2 ), array( $would()['works'], $would( true )['works'] ), 'answered works only when asked for again' );
$look->review->file( 4, 'root/4.epub', 'T4' );
$look->review->scan();
proposal_store_same( $look->id( 'T4' ), ok( $look->checks->start( 7, null, 'all_open', true, 1 ), 'all again' )['works'][0]['id'], 'what was in no run yet comes first' );
refused( 'not_found', $look->checks->preview( 7, '99999999-9999-4999-8999-999999999999', 'all_open', false ), 'no such source' );
refused( 'forbidden', $look->checks->preview( 5, null, 'all_open', false ), 'without the right' );

// Two thousand works start in one call and are claimed in packets.
$many = new Checks_World();
for ( $i = 1; $i <= 2000; $i++ ) {
	$many->review->world->db->exec( "INSERT INTO wp_free_library_source_proposals (proposal_uuid, source_id, proposal_kind, proposal_state, revision, payload, first_scan_id) VALUES ('" . sprintf( '10000000-0000-4000-8000-%012d', $i ) . "', 1, 'new_work', 'open', 1, '{\"folder\":\"\",\"files\":[],\"fields\":{\"title\":\"T{$i}\"},\"origins\":{},\"item_type\":null}', 1)" );
}
$writes = $many->review->world->db->write_count;
$run    = ok( $many->checks->start( 7, null, 'to_review', false, 20 ), 'start' );
proposal_store_same( array( 2000, 20 ), array( $run['total'], count( $run['works'] ) ), 'all taken, one packet out' );
proposal_store_assert( $many->review->world->db->write_count - $writes <= 4, 'in one statement, not one a work' );

// The source schema takes every table of these families for its own, and reports one it does not know.
foreach ( array( 'sources', 'objects' ) as $known ) {
	proposal_store_assert( isset( Free_Library_Source_Check_Edits::tables( '' )[ $known ] ), 'the names are read' );
}
foreach ( array( 'runs', 'works' ) as $own ) {
	proposal_store_same( 0, preg_match( '/^(catalogue|source|managed|durable|direct|blob)_/', Free_Library_Source_Check_Edits::tables( '' )[ $own ] ), "the table of {$own} is outside the source schema" );
}

echo "source checks: ok\n";

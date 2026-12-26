<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Standalone contract with its own small doubles.
/**
 * What contents entries are and where else the same work stands (ADR-0208).
 *
 * The test of the contents search supplies the doubles, the SQLite database and
 * the real classes; it runs first and its fixtures stay.
 *
 * @package FreeLibraryTests
 */

declare( strict_types=1 );

require __DIR__ . '/contents-entries.test.php';

$assertions = 0;

function free_library_assert_item_library_writable( $item_id ) { return true; }

/** A request of the two routes. */
final class Test_Body_Request {
	public function __construct( private int $id, private array $body = array() ) {}
	public function get_param( $name ) { return 'id' === $name ? $this->id : null; }
	public function get_json_params() { return $this->body; }
}

function facts(): Free_Library_Contributions { return new Free_Library_Contributions(); }
function id_of( int $version, string $label ): string {
	$tree = json_decode( (string) value( "SELECT published_json FROM wp_free_library_version_tocs WHERE version_id = {$version}" ), true );
	foreach ( $tree as $entry ) {
		if ( $entry['label'] === $label ) {
			return $entry['id'];
		}
	}
	check( false, "no entry {$label} in {$version}" );
	return '';
}
function stored_facts(): array {
	return $GLOBALS['wpdb']->get_results( 'SELECT version_id, toc_entry_id, genre, work_id FROM wp_free_library_version_toc_contributions ORDER BY version_id, toc_entry_id', ARRAY_A );
}
function stored_lists(): array {
	return $GLOBALS['wpdb']->get_results( 'SELECT * FROM wp_free_library_version_tocs ORDER BY version_id', ARRAY_A );
}
/** The work of an entry, or null. */
function work( int $version, string $label ): ?string {
	$id = id_of( $version, $label );
	return value( "SELECT work_id FROM wp_free_library_version_toc_contributions WHERE version_id = {$version} AND toc_entry_id = '{$id}'" );
}
function describe( int $version, array $entries, bool $dry_run = false ) {
	return facts()->describe( $version, $entries, $dry_run );
}
function described( int $version, array $entries, bool $dry_run = false ): array {
	$result = describe( $version, $entries, $dry_run );
	check( ! is_wp_error( $result ), 'the change is taken: ' . ( is_wp_error( $result ) ? $result->get_error_code() : '' ) );
	return $result;
}
/** Say that an entry is printed where another is. */
function link_to( int $version, string $label, int $other, string $other_label ): array {
	return described( $version, array( array( 'id' => id_of( $version, $label ), 'same_as' => array( 'version_id' => $other, 'entry_id' => id_of( $other, $other_label ) ) ) ) );
}
function unlink_entry( int $version, string $label ): array {
	return described( $version, array( array( 'id' => id_of( $version, $label ), 'same_as' => null ) ) );
}
function refused( $result ): string {
	return is_wp_error( $result ) ? $result->get_error_code() . ' ' . $result->get_error_data()['status'] : 'taken';
}
/** The versions named beside the one hit of a search, in order. */
function also( string $words ): array {
	$entries = answer( array( 'search' => $words ) )['entries'];
	check( 1 === count( $entries ), "one hit for {$words}" );
	return array_column( $entries[0]['also_in'], 'version_id' );
}

// One entry in an English and a German volume, and in one volume for each rule of who finds what.
$volumes = array(
	201 => array( 'date_start' => '1910-01-01 00:00:00', 'date_display' => '1910' ),
	202 => array( 'date_start' => '1911-01-01 00:00:00', 'date_display' => '1911', 'language_code' => 'de' ),
	203 => array( 'visibility' => 'private', 'date_start' => '1912-01-01 00:00:00' ),
	204 => array( 'access_level' => 'members_only', 'date_start' => '1913-01-01 00:00:00' ),
	205 => array( 'status' => 'draft' ),
	206 => array( 'lms_mode' => 2, 'extra_data' => '{"lms_course_id":8,"lms_sync_mode":"owned"}' ),
	207 => array(),
	208 => array(),
	209 => array( 'date_start' => '1900-01-01 00:00:00' ),
	210 => array(),
	211 => array( 'date_start' => '1920-01-01 00:00:00' ),
);
foreach ( $volumes as $id => $row ) {
	item( $id, $row );
	volume( $id + 100, $id, array( entry( "Concord {$id}" ), entry( "Appendix {$id}", array(), 5 ) ) );
}
volume( 312, 201, array( entry( 'Concord 201' ) ), array( 'file_type' => 'application/epub+zip', 'original_filename' => 'a.epub', 'is_primary' => 0 ) );
refresh_all();
as_editor();
$lists = stored_lists();

// Refusals write nothing.
$a = id_of( 301, 'Concord 201' );
foreach (
	array(
		'no entries'          => array(),
		'too many'            => array_fill( 0, 501, array( 'id' => $a ) ),
		'an unknown key'      => array( array( 'id' => $a, 'kind' => 'part' ) ),
		'an unknown genre'    => array( array( 'id' => $a, 'genre' => 'hymn' ) ),
		'no ID'               => array( array( 'genre' => 'paper' ) ),
		'an ID twice'         => array( array( 'id' => $a ), array( 'id' => $a ) ),
		'half a target'       => array( array( 'id' => $a, 'same_as' => array( 'version_id' => 302 ) ) ),
	) as $what => $entries
) {
	same( 'toc_contributions_invalid 400', refused( describe( 301, $entries ) ), $what );
}
same( $a, describe( 301, array( array( 'id' => $a, 'genre' => 'x' ) ) )->get_error_data()['entry'], 'the entry is named' );
$gone = describe( 301, array( array( 'id' => 'toc_' . str_repeat( '0', 24 ), 'genre' => 'paper' ) ) );
same( array( 'toc_contribution_entry_not_found 409', 'toc_' . str_repeat( '0', 24 ) ), array( refused( $gone ), $gone->get_error_data()['entry'] ), 'an entry that is not in the list' );
$target = static fn( int $version, string $entry ) => refused( describe( 301, array( array( 'id' => $GLOBALS['a'], 'same_as' => array( 'version_id' => $version, 'entry_id' => $entry ) ) ) ) );
same( 'toc_contribution_target_not_found 404', $target( 301, $a ), 'not itself' );
same( 'toc_contribution_target_not_found 404', $target( 999, $a ), 'no such version' );
same( 'toc_contribution_target_not_found 404', $target( 302, 'toc_' . str_repeat( '0', 24 ) ), 'no such entry' );
$GLOBALS['principal'] = array( 'id' => 3, 'member' => true, 'editor' => false, 'groups' => array(), 'edits' => array( 201 ) );
same( 'toc_contribution_target_not_found 404', $target( 302, id_of( 302, 'Concord 202' ) ), 'a version that may not be edited answers the same' );
// The service asks for itself, whoever calls it.
$elsewhere = array( array( 'id' => id_of( 302, 'Concord 202' ), 'genre' => 'paper' ) );
same( 'toc_contributions_forbidden 403', refused( describe( 302, $elsewhere ) ), 'a list that the user may not edit' );
same( 'toc_contributions_forbidden 403', refused( facts()->of_version( 302 ) ), 'nor read what editors say' );
as_editor();
same( 'toc_contributions_forbidden 403', refused( describe( 999, $elsewhere ) ), 'no such version' );
same( array(), stored_facts(), 'refusals write nothing' );

// A trial answers as the change would and writes nothing.
$change = array(
	array( 'id' => $a, 'genre' => 'address', 'same_as' => array( 'version_id' => 302, 'entry_id' => id_of( 302, 'Concord 202' ) ) ),
	array( 'id' => id_of( 301, 'Appendix 201' ), 'genre' => 'section' ),
);
$trial  = described( 301, $change, true );
same( array(), stored_facts(), 'a trial writes nothing' );
$done = described( 301, $change );
same( array_merge( $trial, array( 'dry_run' => false ) ), $done, 'and answers what the real one does' );
same( array( 301, 2, false ), array( $done['version_id'], $done['changed'], $done['dry_run'] ), 'with what changed' );
same(
	array(
		'id'             => $a,
		'genre'          => 'address',
		'same_as'        => array(
			array(
				'version_id' => 302,
				'entry_id'   => id_of( 302, 'Concord 202' ),
				'label'      => 'Concord 202',
				'item'       => array( 'id' => 202, 'title' => 'Volume 202', 'date_display' => '1911', 'language_code' => 'de' ),
			),
		),
		'same_as_hidden' => 0,
	),
	$done['entries'][0],
	'what is known about an entry'
);
same( 0, described( 301, $change )['changed'], 'saying it again changes nothing' );
same( $lists, stored_lists(), 'the stored lists are not touched' );
same( work( 301, 'Concord 201' ), work( 302, 'Concord 202' ), 'one number for both' );

// Two works with members become one.
link_to( 303, 'Concord 203', 304, 'Concord 204' );
check( work( 303, 'Concord 203' ) !== work( 301, 'Concord 201' ), 'another work' );
link_to( 301, 'Concord 201', 303, 'Concord 203' );
same( 1, count( array_unique( array( work( 301, 'Concord 201' ), work( 302, 'Concord 202' ), work( 303, 'Concord 203' ), work( 304, 'Concord 204' ) ) ) ), 'all are one work' );
// Members that may not be edited are counted, not named.
$GLOBALS['principal'] = array( 'id' => 3, 'member' => true, 'editor' => false, 'groups' => array(), 'edits' => array( 201, 202 ) );
$read = facts()->of_version( 301 )['entries'][0];
same( array( array( 302 ), 2 ), array( array_column( $read['same_as'], 'version_id' ), $read['same_as_hidden'] ), 'hidden members' );
as_editor();

// Readers see only what they could find by searching.
foreach ( array( 205, 206, 207, 208, 209 ) as $id ) {
	link_to( 301, 'Concord 201', $id + 100, "Concord {$id}" );
}
$db->pdo->exec( "UPDATE wp_free_library_item_versions SET source_value = 'b.pdf' WHERE id = 307" );
$db->pdo->exec( "UPDATE wp_free_library_item_versions SET source_metadata = '{\"reader_withdrawal_v1\":{}}' WHERE id = 308" );
refresh_all();
as_visitor();
same( array( 309, 302 ), also( '"Concord 201"' ), 'a visitor: public volumes only, by date' );
as_member();
same( array( 309, 302, 304 ), also( '"Concord 201"' ), 'a member also what is for members' );
as_editor();
same( array( 309, 302, 303, 304 ), also( '"Concord 201"' ), 'an editor also what is private, never drafts, courses, stale or set aside' );
as_visitor();
$hit = answer( array( 'search' => '"Concord 201"' ) )['entries'][0];
same( array( 'address', 'en' ), array( $hit['genre'], $hit['item']['language_code'] ), 'the row says what it is' );
same(
	array(
		'version_id'  => 309,
		'id'          => id_of( 309, 'Concord 209' ),
		'label'       => 'Concord 209',
		'page'        => 1,
		'page_label'  => '',
		'reader_path' => '/reader/309?toc=' . id_of( 309, 'Concord 209' ),
		'item'        => array( 'id' => 209, 'title' => 'Volume 209', 'slug' => 'volume-209', 'url' => 'https://library.example.test/library/item/volume-209/', 'date_display' => '', 'language_code' => 'en', 'parent' => null ),
	),
	$hit['also_in'][0],
	'another printing'
);
as_editor();
foreach ( array( 210, 211 ) as $id ) {
	link_to( 301, 'Concord 201', $id + 100, "Concord {$id}" );
}
refresh_all();
same( array( 309, 302, 303, 304, 311 ), also( '"Concord 201"' ), 'five at most, the undated last' );

// An issue stands under its periodical, as far as the reader may know of it.
item( 220, array( 'title' => 'The Review' ) );
item( 221, array( 'parent_id' => 220, 'title' => 'Number 7' ), 2 );
volume( 321, 221, array( entry( 'Concord in an issue' ) ) );
refresh_all();
as_editor();
link_to( 321, 'Concord in an issue', 302, 'Appendix 202' );
as_visitor();
$parent = static fn() => answer( array( 'search' => '"Appendix 202"' ) )['entries'][0]['also_in'][0]['item']['parent'];
same( array( 'id' => 220, 'title' => 'The Review', 'slug' => 'volume-220', 'url' => 'https://library.example.test/library/item/volume-220/' ), $parent(), 'the periodical of an issue' );
// The search leaves out a part whose larger work is not for this reader, so it is not named either.
$db->pdo->exec( "UPDATE wp_free_library_items SET access_level = 'members_only' WHERE id = 220" );
refresh_all();
same( array(), also( '"Appendix 202"' ), 'no issue of a periodical the reader may not see' );
as_editor();
unlink_entry( 321, 'Concord in an issue' );

// A page costs the same however many works it has.
$rows = static fn( array $ids ): array => array_map( static fn( int $id ) => array( 'version_id' => $id + 100, 'id' => id_of( $id + 100, "Appendix {$id}" ) ), $ids );
link_to( 309, 'Appendix 209', 310, 'Appendix 210' );
link_to( 311, 'Appendix 211', 302, 'Appendix 202' );
$one   = $rows( array( 209 ) );
$three = $rows( array( 209, 211, 201 ) );
link_to( 301, 'Appendix 201', 304, 'Appendix 204' );
$cost = static function ( array $page ) use ( $db ): int {
	$before = $db->reads;
	facts()->beside( $page );
	return $db->reads - $before;
};
same( $cost( $one ), $cost( $three ), 'a fixed number of queries' );

// The search still answers when the facts cannot be read.
foreach ( array( 'SELECT version_id, toc_entry_id, genre, work_id', 'WHERE work_id IN' ) as $fault ) {
	$db->fault = $fault;
	same( array(), also( '"Concord 201"' ), "a failed read: {$fault}" );
	$db->fault = '';
}
$db->pdo->exec( 'ALTER TABLE wp_free_library_version_toc_contributions RENAME TO away' );
$hit = answer( array( 'search' => '"Concord 201"' ) )['entries'][0];
same( array( '', array() ), array( $hit['genre'], $hit['also_in'] ), 'a missing table' );
same( 'toc_contributions_unavailable 503', refused( describe( 301, $change ) ), 'but a change says so' );
same( true, facts()->forget_version( 301 ), 'and a deletion goes on' );
$db->pdo->exec( 'ALTER TABLE away RENAME TO wp_free_library_version_toc_contributions' );

// A database that gives up leaves nothing half done.
$before            = stored_facts();
$new_work          = array( array( 'id' => id_of( 306, 'Appendix 206' ), 'same_as' => array( 'version_id' => 307, 'entry_id' => id_of( 307, 'Appendix 207' ) ) ) );
// The second fault comes after the target's row is already written.
foreach ( array( 'Deadlock found when trying to get lock', "Record has changed since last read in table 'x'; try restarting transaction" ) as $message ) {
	$db->fault_message = $message;
	foreach ( array( 'FOR UPDATE', 'SELECT id FROM' ) as $fault ) {
		$db->fault = $fault;
		same( 'toc_contributions_busy 503', refused( describe( 306, $new_work ) ), "busy: {$fault}" );
		$db->fault = '';
	}
}
$db->fault_message = 'the server has gone away';
same( $before, stored_facts(), 'nothing was written' );

// An entry taken out of a pair dissolves it; a genre stays.
link_to( 305, 'Appendix 205', 306, 'Appendix 206' );
described( 305, array( array( 'id' => id_of( 305, 'Appendix 205' ), 'genre' => 'report' ) ) );
unlink_entry( 306, 'Appendix 206' );
same( array( null, null ), array( work( 305, 'Appendix 205' ), work( 306, 'Appendix 206' ) ), 'no work of one' );
same( array( '0', 'report' ), array( (string) value( 'SELECT COUNT(*) FROM wp_free_library_version_toc_contributions WHERE version_id = 306 AND toc_entry_id = \'' . id_of( 306, 'Appendix 206' ) . '\'' ), value( 'SELECT genre FROM wp_free_library_version_toc_contributions WHERE version_id = 305' ) ), 'a row that says nothing goes' );
// The number of a row whose entry started a work and left it is not given again.
described( 307, array( array( 'id' => id_of( 307, 'Appendix 207' ), 'genre' => 'other' ) ) );
link_to( 308, 'Appendix 208', 307, 'Appendix 207' );
link_to( 305, 'Appendix 205', 307, 'Appendix 207' );
unlink_entry( 307, 'Appendix 207' );
link_to( 306, 'Appendix 206', 307, 'Appendix 207' );
check( work( 306, 'Appendix 206' ) === work( 307, 'Appendix 207' ) && work( 306, 'Appendix 206' ) !== work( 308, 'Appendix 208' ), 'a new work does not join an old one' );
same( work( 305, 'Appendix 205' ), work( 308, 'Appendix 208' ), 'which stays' );

// Publishing a list without an entry drops its facts and dissolves a pair.
$tocs  = new Free_Library_Version_TOC_Service();
$of_307 = id_of( 307, 'Appendix 207' );
$of_306 = id_of( 306, 'Appendix 206' );
$revision = (int) value( 'SELECT content_revision FROM wp_free_library_version_tocs WHERE version_id = 307' );
$draft    = $tocs->replace_draft( 307, $revision, 'manual', array( array_merge( entry( 'Concord 207' ), array( 'id' => id_of( 307, 'Concord 207' ) ) ) ), array(), 1 );
check( ! is_wp_error( $draft ), 'a draft without the appendix' );
same( '1', (string) value( "SELECT COUNT(*) FROM wp_free_library_version_toc_contributions WHERE toc_entry_id = '{$of_307}' AND version_id = 307" ), 'a draft changes nothing' );
$published = $tocs->publish( 307, $draft['content_revision'], 1 );
check( ! is_wp_error( $published ), 'published: ' . ( is_wp_error( $published ) ? $published->get_error_code() : '' ) );
same( '0', (string) value( "SELECT COUNT(*) FROM wp_free_library_version_toc_contributions WHERE version_id = 307 AND toc_entry_id = '{$of_307}'" ), 'its facts are gone' );
same( '0', (string) value( "SELECT COUNT(*) FROM wp_free_library_version_toc_contributions WHERE version_id = 306 AND toc_entry_id = '{$of_306}'" ), 'and the other of the pair says nothing' );

// Deleting a version does the same.
link_to( 309, 'Concord 209', 310, 'Appendix 210' );
check( work( 310, 'Appendix 210' ) === work( 301, 'Concord 201' ), 'joined' );
link_to( 305, 'Concord 205', 306, 'Concord 206' );
unlink_entry( 305, 'Concord 205' );
link_to( 306, 'Appendix 206', 303, 'Appendix 203' );
$alone = id_of( 303, 'Appendix 203' );
same( true, $tocs->delete( 306 ), 'a version is deleted' );
same( array( '0', null ), array( (string) value( 'SELECT COUNT(*) FROM wp_free_library_version_toc_contributions WHERE version_id = 306' ), value( "SELECT work_id FROM wp_free_library_version_toc_contributions WHERE version_id = 303 AND toc_entry_id = '{$alone}'" ) ), 'with its facts and its pairs' );

// A version about which nothing was said is deleted without a transaction for it.
item( 215, array() );
volume( 315, 215, array( entry( 'Said by nobody' ) ) );
$db->fault = 'START TRANSACTION';
same( true, facts()->forget_version( 315 ), 'nothing to forget' );
check( is_wp_error( facts()->forget_version( 303 ) ), 'otherwise in one transaction' );
$db->fault = '';

// Two new works that start from one entry in one change stay two.
item( 213, array() );
volume( 313, 213, array( entry( 'First' ), entry( 'Second' ), entry( 'Third' ), entry( 'Fourth' ) ) );
$to_second = array( 'version_id' => 313, 'entry_id' => id_of( 313, 'Second' ) );
described(
	313,
	array(
		array( 'id' => id_of( 313, 'First' ), 'same_as' => $to_second ),
		array( 'id' => id_of( 313, 'Third' ), 'same_as' => $to_second ),
		array( 'id' => $to_second['entry_id'], 'same_as' => null ),
		array( 'id' => id_of( 313, 'Fourth' ), 'same_as' => $to_second ),
	)
);
$pairs = array_map( static fn( string $label ) => work( 313, $label ), array( 'First', 'Third', 'Second', 'Fourth' ) );
check( null !== $pairs[0] && $pairs[0] === $pairs[1] && null !== $pairs[2] && $pairs[2] === $pairs[3] && $pairs[0] !== $pairs[2], 'two pairs, two works' );

// An entry whose kind changes while others start a work from it keeps the new kind.
item( 214, array() );
volume( 314, 214, array( entry( 'First' ), entry( 'Second' ), entry( 'Third' ) ) );
$middle = array( 'version_id' => 314, 'entry_id' => id_of( 314, 'Second' ) );
described( 314, array( array( 'id' => $middle['entry_id'], 'genre' => 'paper' ) ) );
described(
	314,
	array(
		array( 'id' => id_of( 314, 'First' ), 'same_as' => $middle ),
		array( 'id' => id_of( 314, 'Third' ), 'same_as' => $middle ),
		array( 'id' => $middle['entry_id'], 'genre' => 'report', 'same_as' => null ),
	)
);
same( 'report', value( "SELECT genre FROM wp_free_library_version_toc_contributions WHERE version_id = 314 AND toc_entry_id = '{$middle['entry_id']}'" ), 'the new kind is stored' );

// A connection lost with the commit has saved nothing, and the answer says so.
$before              = stored_facts();
$db->lost_at_commit = true;
same( 'toc_contributions_unavailable 503', refused( describe( 314, array( array( 'id' => $middle['entry_id'], 'genre' => 'poem' ) ) ) ), 'not reported as saved' );
$db->lost_at_commit = false;
same( $before, stored_facts(), 'and nothing is' );

// The routes.
$controller = new Free_Library_REST_TOCs_Controller();
$controller->register_routes();
$routes = $GLOBALS['routes']['free-library/v1/tocs/versions/(?P<id>[\d]+)/contributions'];
same( array( 'GET', 'PUT' ), array_column( $routes, 'methods' ), 'read and write' );
foreach ( $routes as $route ) {
	same( 'mutation_permissions_check', $route['permission_callback'][1], 'for editors of the version' );
}
$response = $controller->get_contributions( new Test_Body_Request( 301 ) );
same( array( 200, 'private, no-store' ), array( $response->status, $response->headers['Cache-Control'] ), 'no cache keeps it' );
$put = static fn( array $body ) => $controller->describe_contributions( new Test_Body_Request( 301, $body ) );
same( 'toc_contributions_invalid 400', refused( $put( array( 'entries' => array(), 'other' => 1 ) ) ), 'an unknown field' );
same( 'toc_contributions_invalid 400', refused( $put( array( 'entries' => array( array( 'id' => $a ) ), 'dry_run' => 'yes' ) ) ), 'a trial is true or false' );
$response = $put( array( 'entries' => array( array( 'id' => $a, 'genre' => '' ) ), 'dry_run' => true ) );
same( array( 'private, no-store', true, 1 ), array( $response->headers['Cache-Control'], $response->data['dry_run'], $response->data['changed'] ), 'a trial through the route' );

echo "Contributions: {$assertions} assertions passed.\n";

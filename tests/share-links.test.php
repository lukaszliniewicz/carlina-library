<?php
/**
 * Contract coverage for share links: who may make, see and end one, what it
 * opens, when it rests, and its last day in the site's time zone.
 *
 * The service runs on a SQLite database double. The routes are covered on
 * WordPress and MariaDB by the share-links rehearsal.
 *
 * @package FreeLibraryTests
 */

define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );

/** Who is who in this world. */
final class Share_World {
	const EDITOR = 1;
	const AUTHOR = 2;
	const OTHER  = 3;
	const GONE   = 9;

	/** @var list<int> */
	public static array $approved = array( self::EDITOR, self::AUTHOR, self::OTHER );
	/** @var array<int,list<int>> */
	public static array $bookmarks = array();
	/** @var array<int,array<string,string>> */
	public static array $meta = array();
	public static string $zone = 'Pacific/Auckland';
}

function get_option( $name, $fallback = false ) { return $fallback; }
function share_assert( $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

function share_same( $expected, $actual, string $message ): void {
	share_assert( $expected === $actual, $message . ' (expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ')' );
}

function share_code( $result, string $code, string $message ): void {
	share_assert( $result instanceof WP_Error && 'share_link_' . $code === $result->code, $message . ' (' . ( $result instanceof WP_Error ? $result->code : var_export( $result, true ) ) . ')' );
}

final class WP_Error {
	public function __construct( public string $code = '', public string $message = '', public array $data = array() ) {}
}
function is_wp_error( $value ): bool {
	return $value instanceof WP_Error;
}
function __( string $text ): string {
	return $text;
}
function sanitize_text_field( string $text ): string {
	return trim( strip_tags( $text ) );
}
function wp_strip_all_tags( string $text ): string {
	return strip_tags( $text );
}
function wp_generate_uuid4(): string {
	return sprintf( '%08x-%04x-4%03x-8%03x-%012x', random_int( 0, 0xffffffff ), random_int( 0, 0xffff ), random_int( 0, 0xfff ), random_int( 0, 0xfff ), random_int( 0, 0xffffffffffff ) );
}
function wp_timezone(): DateTimeZone {
	return new DateTimeZone( Share_World::$zone );
}
function current_time(): string {
	return '2026-03-01 10:00:00';
}
function get_userdata( int $user ) {
	return in_array( $user, array( Share_World::EDITOR, Share_World::AUTHOR, Share_World::OTHER ), true ) ? (object) array( 'display_name' => "Person {$user}" ) : false;
}
function get_user_meta( int $user, string $key ): string {
	return Share_World::$meta[ $user ][ $key ] ?? '';
}
function delete_user_meta( int $user, string $key ): bool {
	unset( Share_World::$meta[ $user ][ $key ] );
	return true;
}
function free_library_is_editor_or_admin( int $user ): bool {
	return Share_World::EDITOR === $user;
}
function free_library_user_can_share_item( object $item, int $user ): bool {
	return free_library_is_editor_or_admin( $user ) || (int) $item->author_id === $user;
}
function free_library_user_can_issue_item_secret_link( object $item, int $user ): bool {
	return 'private' === $item->visibility && free_library_user_can_share_item( $item, $user );
}
function free_library_user_can_manage_collection( object $collection, int $user ): bool {
	return free_library_is_editor_or_admin( $user ) || (int) $collection->user_id === $user;
}

final class Free_Library_Membership_Adapter {
	public static function is_approved_principal( int $user ): bool {
		return in_array( $user, Share_World::$approved, true );
	}
}
final class Free_Library_LMS_Projection_Classifier {
	public static function classify( object $item ): array {
		return array( 'kind' => 'lms' === $item->slug ? 'owned' : 'none' );
	}
}
final class Free_Library_Bookmark_Service {
	public static function read_ids( int $user ) {
		return Share_World::$bookmarks[ $user ] ?? array();
	}
}
final class Free_Library_Database {
	public static function instance(): self {
		return new self();
	}
	public function get_table_name( string $key ): string {
		return 'wp_free_library_' . $key;
	}
}

/** A wpdb double backed by SQLite. */
final class Share_Fake_WPDB {
	public string $last_error = '';
	/** What another request does just before a change of this one. */
	public ?Closure $before_update = null;
	public string $usermeta   = 'wp_usermeta';
	public bool $fail         = false;
	public SQLite3 $db;

	public function __construct() {
		$this->db = new SQLite3( ':memory:' );
		$this->db->enableExceptions( true );
		$this->db->exec(
			'CREATE TABLE wp_free_library_share_links (id INTEGER PRIMARY KEY AUTOINCREMENT, link_uuid TEXT UNIQUE, object_type TEXT, object_id INTEGER, token_hash TEXT UNIQUE, name TEXT, created_by INTEGER, created_at TEXT, ends_at TEXT, ended_at TEXT, ended_by INTEGER, last_used_at TEXT);
			CREATE TABLE wp_free_library_items (id INTEGER PRIMARY KEY, title TEXT, slug TEXT, status TEXT, visibility TEXT, author_id INTEGER, parent_id INTEGER, sharing_token TEXT, date_created TEXT, date_modified TEXT, content_revision INTEGER DEFAULT 1);
			CREATE TABLE wp_free_library_collections (id INTEGER PRIMARY KEY, title TEXT, user_id INTEGER, bp_group_id INTEGER, sharing_token TEXT, date_modified TEXT);
			CREATE TABLE wp_free_library_collection_relationships (collection_id INTEGER, item_id INTEGER);
			CREATE TABLE wp_usermeta (umeta_id INTEGER PRIMARY KEY, user_id INTEGER, meta_key TEXT, meta_value TEXT)'
		);
	}

	public function suppress_errors( $suppress = true ) {
		return false;
	}

	public function prepare( string $query, ...$args ): string {
		$args  = 1 === count( $args ) && is_array( $args[0] ) ? $args[0] : $args;
		$index = 0;
		return preg_replace_callback(
			'/%[dsi]/',
			static function ( array $found ) use ( $args, &$index ): string {
				$value = $args[ $index++ ];
				if ( '%i' === $found[0] ) {
					return (string) $value;
				}
				return '%d' === $found[0] ? (string) (int) $value : "'" . SQLite3::escapeString( (string) $value ) . "'";
			},
			$query
		);
	}

	public function get_results( string $sql ) {
		if ( $this->fail ) {
			$this->last_error = 'gone';
			return null;
		}
		$result = $this->db->query( $sql );
		$rows   = array();
		while ( $row = $result->fetchArray( SQLITE3_ASSOC ) ) {
			$rows[] = (object) $row;
		}
		return $rows;
	}

	public function query( string $sql ) {
		if ( $this->fail ) {
			return false;
		}
		if ( $this->before_update && str_starts_with( $sql, 'UPDATE' ) ) {
			( $this->before_update )();
		}
		$this->db->exec( $sql );
		return $this->db->changes();
	}

	public function insert( string $table, array $row ) {
		$values = array_map( static fn( $value ): string => null === $value ? 'NULL' : "'" . SQLite3::escapeString( (string) $value ) . "'", $row );
		return $this->query( 'INSERT INTO ' . $table . ' (' . implode( ',', array_keys( $row ) ) . ') VALUES (' . implode( ',', $values ) . ')' );
	}
}

require_once __DIR__ . '/../free-library/includes/services/class-free-library-share-links.php';

$wpdb = new Share_Fake_WPDB();
$GLOBALS['wpdb'] = $wpdb;
$wpdb->db->exec(
	"INSERT INTO wp_free_library_items (id, title, slug, status, visibility, author_id, parent_id, sharing_token, date_created) VALUES
		(10, 'Private', 'a', 'publish', 'private', 2, 0, 'earlier-token', '2026-01-01'),
		(11, 'Members', 'b', 'publish', 'public', 2, 0, NULL, '2026-01-02'),
		(12, 'Draft', 'c', 'draft', 'private', 2, 0, NULL, '2026-01-03'),
		(13, 'Part', 'd', 'publish', 'private', 2, 10, NULL, '2026-01-04'),
		(14, 'Somebody else''s', 'e', 'publish', 'private', 3, 0, NULL, '2026-01-05'),
		(15, 'Course', 'lms', 'publish', 'private', 2, 0, NULL, '2026-01-06'),
		(16, 'Part of a part', 'f', 'publish', 'private', 2, 13, NULL, '2026-01-07'),
		(17, 'Part by another', 'g', 'publish', 'private', 3, 10, NULL, '2026-01-08');
	INSERT INTO wp_free_library_collections (id, title, user_id, bp_group_id, sharing_token) VALUES (20, 'Mine', 2, 0, NULL), (21, 'Group', 2, 5, NULL);
	INSERT INTO wp_free_library_collection_relationships VALUES (20, 10), (20, 11), (20, 12), (20, 14), (21, 10)"
);

// 2026-03-01 11:30 UTC is 2 March in Auckland.
$now   = gmmktime( 11, 30, 0, 3, 1, 2026 );
$clock = static function () use ( &$now ): int {
	return $now;
};
$fresh = static function () use ( $clock ): Free_Library_Share_Links {
	Free_Library_Share_Links::reset( new Free_Library_Share_Links( $clock ) );
	return Free_Library_Share_Links::instance();
};
$row   = static fn( int $id ): object => (object) array( 'id' => $id );
$links = $fresh();

// Days are days of the site, from tomorrow to ten years ahead.
share_same( '2026-04-02', $links->default_day(), 'A month from today, today being the site\'s.' );
$now = gmmktime( 0, 0, 0, 1, 31, 2026 );
share_same( '2026-02-28', $links->default_day(), 'After 31 January, the last day of February.' );
$now = gmmktime( 11, 30, 0, 3, 1, 2026 );
foreach ( array( '2026-03-02', '2026-03-01', '2036-03-03', '2026-02-30', 'next week', '2026-3-4' ) as $day ) {
	share_code( $links->create( Share_World::AUTHOR, 'item', 10, '', $day ), 'invalid_day', "{$day} is not a last day." );
}
$made = $links->create( Share_World::AUTHOR, 'item', 10, "  For \n Ada  ", '2026-03-03' );
share_assert( is_array( $made ) && 1 === preg_match( '/^fl_[A-Za-z0-9_-]{43}$/', $made['token'] ), 'The author lends a private book.' );
share_same( '2026-03-03 10:59:59', $made['link']->ends_at, 'The link works to the end of that day in Auckland.' );
share_same( 'For Ada', $made['link']->name, 'The name is one trimmed line.' );
share_same( hash( 'sha256', $made['token'] ), $made['link']->token_hash, 'Only the hash is kept.' );
share_assert( ! in_array( $made['token'], (array) $made['link'], true ), 'The token is not stored.' );
share_code( $links->create( Share_World::AUTHOR, 'item', 10, str_repeat( 'a', 121 ), null ), 'invalid', 'A long name is refused.' );
$token = $made['token'];

// What a link opens: the item, its direct parts, and nothing else.
foreach ( array( 10 => true, 13 => true, 11 => false, 12 => false, 14 => false, 15 => false, 16 => false, 17 => false, 99 => false ) as $id => $open ) {
	share_same( $open, $fresh()->opens_item( $row( $id ), $token ), "Item {$id} through the book's link." );
}
share_same( null, $fresh()->link( 'earlier-token' ), 'An earlier token is no share link.' );
share_same( null, $fresh()->link( 'fl_' . str_repeat( 'a', 43 ) ), 'An unknown token opens nothing.' );

// Who may make which link.
share_code( $links->create( Share_World::AUTHOR, 'item', 11, '', null ), 'forbidden', 'A members-only book is lent by editors only.' );
share_assert( is_array( $links->create( Share_World::EDITOR, 'item', 11, '', null ) ), 'An editor lends a members-only book.' );
share_code( $links->create( Share_World::OTHER, 'item', 10, '', null ), 'not_found', 'Somebody else learns nothing.' );
share_code( $links->create( Share_World::AUTHOR, 'item', 15, '', null ), 'forbidden', 'A course\'s material is never lent.' );
share_code( $links->create( Share_World::EDITOR, 'item', 15, '', null ), 'forbidden', 'Not even by an editor.' );
share_code( $links->create( Share_World::EDITOR, 'item', 12, '', null ), 'forbidden', 'A draft is lent when it is published.' );
share_code( $links->create( Share_World::GONE, 'item', 10, '', null ), 'not_found', 'An account that is gone lends nothing.' );
share_code( $links->create( Share_World::EDITOR, 'list', Share_World::AUTHOR, '', null ), 'forbidden', 'A list is lent by its owner only.' );
share_code( $links->create( Share_World::OTHER, 'list', Share_World::AUTHOR, '', null ), 'not_found', 'A list of another is not there.' );
share_code( $links->create( Share_World::AUTHOR, 'collection', 21, '', null ), 'forbidden', 'A group\'s collection is lent by editors only.' );
share_code( $links->create( Share_World::OTHER, 'collection', 20, '', null ), 'not_found', 'A collection of another is not there.' );
share_code( $links->create( Share_World::AUTHOR, 'shelf', 20, '', null ), 'invalid', 'Unknown kinds are refused.' );

// A collection opens its direct members the maker may lend.
$collection = $links->create( Share_World::AUTHOR, 'collection', 20, '', null )['token'];
foreach ( array( 10 => true, 13 => true, 11 => false, 12 => false, 14 => false, 16 => false ) as $id => $open ) {
	share_same( $open, $fresh()->opens_item( $row( $id ), $collection ), "Item {$id} through the collection's link." );
}
$editors = $links->create( Share_World::EDITOR, 'collection', 20, '', null )['token'];
foreach ( array( 11 => true, 14 => true, 12 => false ) as $id => $open ) {
	share_same( $open, $fresh()->opens_item( $row( $id ), $editors ), "Item {$id} through an editor's link." );
}

// A list opens what its owner has bookmarked at the time of reading.
Share_World::$bookmarks[ Share_World::AUTHOR ] = array( 10, 12, 14 );
$list = $links->create( Share_World::AUTHOR, 'list', Share_World::AUTHOR, '', null )['token'];
share_same( true, $fresh()->opens_item( $row( 10 ), $list ), 'A bookmarked book of the owner.' );
share_same( false, $fresh()->opens_item( $row( 14 ), $list ), 'A bookmarked book the owner cannot lend.' );
share_same( false, $fresh()->opens_item( $row( 12 ), $list ), 'A bookmarked draft.' );
share_same( array( 10 ), $fresh()->opened_members( $fresh()->link( $list ) ), 'What the list shows is what it opens.' );
Share_World::$bookmarks[ Share_World::AUTHOR ] = array();
share_same( false, $fresh()->opens_item( $row( 10 ), $list ), 'A removed bookmark closes at once.' );
share_same( array( 10, 11, 14 ), array_values( array_map( static fn( object $member ): int => (int) $member->id, array_reverse( $fresh()->members( 'collection', 20 ) ) ) ), 'Members are the published ones.' );

// A link rests while its maker may not make it, and comes back.
Share_World::$approved = array( Share_World::EDITOR, Share_World::OTHER );
share_same( false, $fresh()->opens_item( $row( 10 ), $token ), 'A maker who is not approved.' );
share_same( 'resting', $fresh()->state( $made['link'] ), 'It rests.' );
Share_World::$approved = array( Share_World::EDITOR, Share_World::AUTHOR, Share_World::OTHER );
$wpdb->db->exec( 'UPDATE wp_free_library_items SET author_id = 3 WHERE id = 10' );
share_same( false, $fresh()->opens_item( $row( 10 ), $token ), 'A maker who lost the right.' );
share_same( false, $fresh()->opens_item( $row( 13 ), $token ), 'Nor the parts.' );
share_same( 'resting', $fresh()->state( $made['link'] ), 'It rests again.' );
$wpdb->db->exec( 'UPDATE wp_free_library_items SET author_id = 2 WHERE id = 10' );
share_same( true, $fresh()->opens_item( $row( 10 ), $token ), 'The right is back, and so is the link.' );

// Made as the day turns: what was tomorrow a moment ago is still the last day.
$turning = 0;
$at_once = new Free_Library_Share_Links(
	static function () use ( &$turning ): int {
		// The first look is a second before midnight in Auckland, all others a second after.
		return gmmktime( 10, 59, 59, 3, 1, 2026 ) + ( 0 === $turning++ ? 0 : 2 );
	}
);
$late    = $at_once->create( Share_World::AUTHOR, 'item', 10, '', '2026-03-02' );
share_same( '2026-03-02 10:59:59', $late['link']->ends_at, 'It has the end that was chosen.' );
$wpdb->query( $wpdb->prepare( 'DELETE FROM wp_free_library_share_links WHERE id = %d', $late['link']->id ) );

// Its day passes.
$links = $fresh();
$now   = gmmktime( 10, 59, 59, 3, 3, 2026 );
share_same( 'open', $links->state( $made['link'] ), 'Open to the last second.' );
++$now;
share_same( 'over', $fresh()->state( $made['link'] ), 'Over a second later.' );
share_same( false, $fresh()->opens_item( $row( 10 ), $token ), 'A link past its day opens nothing.' );
share_same( null, $fresh()->by_id( (int) $made['link']->id ), 'Nor a media address made from it.' );
$now = gmmktime( 11, 30, 0, 3, 1, 2026 );

// Last use is noted at most once an hour.
$links = $fresh();
$links->used( $links->link( $token ) );
$first = $fresh()->link( $token )->last_used_at;
share_same( '2026-03-01 11:30:00', $first, 'The use is noted.' );
$now += 3599;
$links = $fresh();
$links->used( $links->link( $token ) );
share_same( $first, $fresh()->link( $token )->last_used_at, 'Not again within the hour.' );

// Who sees and ends.
$links = $fresh();
share_same( 1, count( $links->of_object( Share_World::AUTHOR, 'item', 10 )['links'] ), 'The maker sees the link.' );
share_same( true, $links->of_object( Share_World::AUTHOR, 'item', 10 )['earlier'], 'And that there is an earlier one.' );
share_code( $links->of_object( Share_World::OTHER, 'item', 10 ), 'not_found', 'Another member sees nothing.' );
share_same( array( 'shown' => 1, 'of' => 3 ), $links->of_object( Share_World::AUTHOR, 'collection', 20 )['visible'], 'How much of a collection a link would show.' );
share_code( $links->end( Share_World::OTHER, $made['link']->link_uuid ), 'not_found', 'Another member cannot end it.' );
$ended = $links->end( Share_World::EDITOR, $made['link']->link_uuid );
share_assert( is_object( $ended ) && null !== $ended->ended_at && 1 === (int) $ended->ended_by, 'An editor ends it.' );
share_same( $ended->ended_at, $links->end( Share_World::AUTHOR, $made['link']->link_uuid )->ended_at, 'Ending again is not an error.' );
share_same( false, $links->opens_item( $row( 10 ), $token ), 'An ended link opens nothing, in the same request.' );
$mine = $links->all( Share_World::AUTHOR, 1 );
share_same( array( 3, null ), array( $mine['total'], $mine['earlier'] ), 'A member sees their own links.' );
share_same( 2, $links->all( Share_World::AUTHOR, 1, true )['total'], 'Open links only.' );
share_same( 5, $links->all( Share_World::EDITOR, 1 )['total'], 'Editors see every link.' );

// The earlier link.
share_same( false, is_bool( $links->end_earlier( Share_World::OTHER, 'item', 10 ) ), 'Another member cannot remove it.' );
$wpdb->before_update = static fn() => $wpdb->db->exec( "UPDATE wp_free_library_items SET sharing_token = 'made-anew' WHERE id = 10" );
$links->end_earlier( Share_World::AUTHOR, 'item', 10 );
$wpdb->before_update = null;
share_same( true, $links->of_object( Share_World::AUTHOR, 'item', 10 )['earlier'], 'One that was made anew meanwhile stays.' );
share_same( true, $links->end_earlier( Share_World::AUTHOR, 'item', 10 ), 'The author removes it.' );
share_same( false, $links->end_earlier( Share_World::AUTHOR, 'item', 10 ), 'There is none left.' );

// A database that cannot answer is "unavailable", never "no" and never "yes".
$links      = $fresh();
$wpdb->fail = true;
$available  = true;
share_same( null, $links->link( $collection, $available ), 'No link.' );
share_same( false, $available, 'And it says it could not tell.' );
$wpdb->fail = false;
share_assert( is_object( $links->link( $collection ) ), 'A failure is not remembered.' );

// Deletion.
Free_Library_Share_Links::delete_of_objects( 'collection', array( 20 ) );
share_same( null, $fresh()->link( $collection ), 'A deleted collection takes its links.' );
Free_Library_Share_Links::delete_of_user( Share_World::AUTHOR );
share_same( 0, $fresh()->all( Share_World::EDITOR, 1 )['total'] - 1, 'A deleted account takes its links; the editor\'s stays.' );

echo "Share link tests passed.\n";

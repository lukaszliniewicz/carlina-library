<?php
/**
 * What an administrator sees of private works, letting them in, and taking over what has no account (ADR-0226).
 *
 * @package FreeLibraryTests
 */

declare( strict_types=1 );

// phpcs:disable -- A test with doubles for WordPress and its database.
define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );

final class WP_Error {
	public function __construct( private string $code = '', private string $message = '', private mixed $data = '' ) {}
	public function get_error_code() { return $this->code; }
	public function get_error_data() { return $this->data; }
}
function is_wp_error( $thing ) { return $thing instanceof WP_Error; }
function __( $text ) { return $text; }
function sanitize_key( $value ) { return (string) preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $value ) ); }
function sanitize_text_field( $value ) { return trim( (string) $value ); }
function esc_sql( $value ) { return addslashes( (string) $value ); }
function absint( $value ) { return abs( (int) $value ); }
function wp_unslash( $value ) { return $value; }
function apply_filters( $name, $value ) { return $value; }

$GLOBALS['now']     = 0;
$GLOBALS['bumped']  = 0;
$GLOBALS['options'] = array( 'free_library_own_works' => 'on', 'free_library_catalogue_visibility' => 'members_only' );
$roles              = array( 1 => 'administrator', 2 => 'editor', 3 => 'contributor', 4 => 'contributor', 5 => 'contributor', 6 => 'subscriber' );
function get_option( $name, $fallback = false ) { return $GLOBALS['options'][ $name ] ?? $fallback; }
function get_current_user_id() { return $GLOBALS['now']; }
function wp_set_current_user( $user ) { $GLOBALS['now'] = (int) $user; return $user; }
function is_user_logged_in() { return $GLOBALS['now'] > 0; }
function get_userdata( $user ) { return isset( $GLOBALS['roles'][ $user ] ) ? (object) array( 'ID' => $user ) : false; }
function user_can( $user, $power ) {
	return match ( $GLOBALS['roles'][ is_object( $user ) ? $user->ID : $user ] ?? '' ) {
		'administrator' => true,
		'editor'        => in_array( $power, array( 'edit_others_posts', 'edit_posts' ), true ),
		'contributor'   => in_array( $power, array( 'edit_posts' ), true ),
		default         => false,
	};
}
function current_user_can( $power ) { return user_can( $GLOBALS['now'], $power ); }
function get_user_meta( $user, $key, $single = false ) { return $single ? '' : array(); }
function current_time( $type ) { return '2026-12-29 20:00:00'; }
function get_gmt_from_date( $date, $format = 'Y-m-d H:i:s' ) { return gmdate( $format, strtotime( $date . ' UTC' ) ); }
function free_library_bump_public_cache_version() { ++$GLOBALS['bumped']; }

final class Free_Library_Database {
	public static function instance() { return new self(); }
	public function get_table_name( $name ) { return 'wp_free_library_' . $name; }
}

/** SQLite in the clothes of wpdb. */
final class Private_Works_Test_DB {
	public string $last_error = '';
	public string $users      = 'wp_users';
	/** Part of a statement that fails. */
	public string $fault = '';
	private bool $quiet = false;
	private PDO $pdo;
	public function __construct() {
		$options   = array( PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION );
		$modern    = method_exists( PDO::class, 'connect' );
		$this->pdo = $modern ? PDO::connect( 'sqlite::memory:', null, null, $options ) : new PDO( 'sqlite::memory:', null, null, $options );
	}
	public function exec( string $sql ): void { $this->pdo->exec( $sql ); }
	public function suppress_errors( $quiet = true ) { $was = $this->quiet; $this->quiet = $quiet; return $was; }
	public function esc_like( $text ) { return addcslashes( (string) $text, '_%\\' ); }
	public function prepare( $query, ...$args ) {
		$args = 1 === count( $args ) && is_array( $args[0] ) ? $args[0] : $args;
		$made = preg_replace_callback(
			'/%[dsi]/',
			function ( $found ) use ( &$args ) {
				if ( array() === $args ) {
					throw new RuntimeException( 'Too few values for a query.' );
				}
				$value = array_shift( $args );
				return match ( $found[0] ) {
					'%d'    => (string) (int) $value,
					'%i'    => '`' . $value . '`',
					default => $this->pdo->quote( (string) $value ),
				};
			},
			$query
		);
		if ( array() !== $args ) {
			throw new RuntimeException( 'Too many values for a query: ' . $query );
		}
		return $made;
	}
	private function rows( string $sql ): ?array {
		$this->last_error = '';
		if ( '' !== $this->fault && str_contains( $sql, $this->fault ) ) {
			$this->last_error = 'gone away';
			return null;
		}
		$sql = str_replace( array( 'BINARY ', ' FOR UPDATE' ), '', $sql );
		if ( preg_match( '/^DELETE lies FROM (`[^`]+`) lies INNER JOIN (.*)$/s', $sql, $found ) ) {
			$sql = "DELETE FROM {$found[1]} WHERE rowid IN ( SELECT lies.rowid FROM {$found[1]} lies INNER JOIN {$found[2]} )";
		}
		return $this->pdo->query( $sql )->fetchAll( PDO::FETCH_ASSOC );
	}
	public function query( $sql ) {
		$rows = $this->rows( $sql );
		return null === $rows ? false : count( $rows );
	}
	public function get_results( $sql, $how = 'OBJECT' ) {
		$rows = $this->rows( $sql );
		return null === $rows || ARRAY_A === $how ? $rows : array_map( static fn( $row ) => (object) $row, $rows );
	}
	public function get_row( $sql, $how = 'OBJECT' ) { return $this->get_results( $sql, $how )[0] ?? null; }
	public function get_col( $sql ) { return array_map( static fn( $row ) => reset( $row ), (array) $this->rows( $sql ) ); }
	public function get_var( $sql ) { return $this->get_col( $sql )[0] ?? null; }
}

// Only the parts of the accounts family that the separation helper does not call.
final class Free_Library_Invitations {}
final class Free_Library_Invitation_Acceptance {}

/** The shares by name, without notices. */
final class Free_Library_Sharing_Service {
	public static array $calls     = array();
	public static bool $fails      = false;
	public static bool $throws     = false;
	public static function mutate( $type, $id, $intent, $actor, $notify = true ) {
		global $wpdb;
		self::$calls[] = array( $type, $id, $intent, $actor, $notify, get_current_user_id() );
		if ( self::$throws ) {
			throw new RuntimeException( 'sharing threw' );
		}
		if ( self::$fails ) {
			return new WP_Error( 'db_error', 'The sharing could not be updated.', array( 'status' => 500 ) );
		}
		foreach ( $intent['user_ids'] as $user ) {
			$there = $wpdb->get_var( "SELECT 1 FROM wp_free_library_shared_access WHERE entity_type = 'item' AND entity_id = {$id} AND user_id = {$user}" );
			if ( null === $there ) {
				$wpdb->exec( "INSERT INTO wp_free_library_shared_access VALUES ('item', {$id}, {$user})" );
			}
		}
		return array( 'id' => $id, 'token_changed' => false );
	}
}

$wpdb  = new Private_Works_Test_DB();
$rules = dirname( __DIR__ ) . '/free-library/includes/';
require_once $rules . 'core/class-free-library-policy-service.php';
require_once $rules . 'free-library-public-discovery.php';
require_once $rules . 'free-library-permissions.php';
require_once $rules . 'services/class-free-library-accounts.php';
require_once $rules . 'services/class-free-library-work-audience.php';
require_once $rules . 'services/class-free-library-private-works.php';

$count = 0;
$check = static function ( $what, $want, $got ) use ( &$count ) {
	++$count;
	if ( $want !== $got ) {
		fwrite( STDERR, "FAIL: {$what}\n  wanted " . json_encode( $want ) . "\n  got    " . json_encode( $got ) . "\n" );
		exit( 1 );
	}
};
$code = static function ( $thing ): string {
	return $thing instanceof WP_Error ? $thing->get_error_code() . ' ' . ( ( (array) $thing->get_error_data() )['status'] ?? 0 ) : 'not an error';
};

$wpdb->exec(
	"CREATE TABLE wp_users (ID INTEGER PRIMARY KEY, display_name TEXT);
	INSERT INTO wp_users VALUES (1, 'Zoe Admin'), (2, 'Lia Librarian'), (3, 'Ann Owner'), (4, 'Ben Reader'), (5, 'Cam Writer'), (6, 'Sid Subscriber');
	CREATE TABLE wp_free_library_items (id INTEGER PRIMARY KEY, parent_id INT DEFAULT 0, title TEXT, slug TEXT, status TEXT DEFAULT 'publish', visibility TEXT DEFAULT 'private', access_level TEXT DEFAULT 'default', is_unlisted INT DEFAULT 1, author_id INT DEFAULT 0, sharing_token TEXT, lms_mode INT DEFAULT 0, is_recommendation INT DEFAULT 0, date_created TEXT DEFAULT '2026-01-02 03:04:05', date_modified TEXT DEFAULT '2026-01-02 03:04:05', content_revision INT DEFAULT 1, extra_data TEXT);
	CREATE TABLE wp_free_library_collections (id INTEGER PRIMARY KEY, title TEXT, visibility TEXT DEFAULT 'private', author_id INT DEFAULT 0, sharing_token TEXT, bp_group_id INT DEFAULT 0);
	CREATE TABLE wp_free_library_collection_relationships (collection_id INT, item_id INT);
	CREATE TABLE wp_free_library_shared_access (entity_type TEXT, entity_id INT, user_id INT);
	CREATE TABLE wp_free_library_share_links (id INTEGER PRIMARY KEY, object_type TEXT, object_id INT, ends_at TEXT, ended_at TEXT, ended_by INT DEFAULT 0);
	CREATE TABLE wp_free_library_terms (term_id INTEGER PRIMARY KEY, taxonomy TEXT DEFAULT 'type', name TEXT, slug TEXT);
	CREATE TABLE wp_free_library_term_relationships (item_id INT, term_id INT);"
);
$wpdb->exec(
	"INSERT INTO wp_free_library_terms (term_id, taxonomy, name, slug) VALUES (1, 'type', 'Book', 'book'), (2, 'type', 'Article', 'article');
	INSERT INTO wp_free_library_items (id, parent_id, title, slug, author_id, visibility, status, date_created, sharing_token) VALUES
		(1, 0, 'Ann Diary', 'diary-ann', 3, 'private', 'publish', '2026-01-02 03:04:05', NULL),
		(2, 1, 'Ann Part', 'part-1', 3, 'private', 'publish', '2026-01-02 03:04:05', NULL),
		(3, 2, 'Ann Subpart', 'subpart-1', 3, 'private', 'publish', '2026-01-02 03:04:05', NULL),
		(4, 0, 'Group Book', 'group-book', 3, 'private', 'publish', '2026-01-02 03:04:05', NULL),
		(5, 0, 'Ben Notes', 'ben-notes', 4, 'private', 'publish', '2026-02-03 04:05:06', NULL),
		(6, 0, 'Ben Open', 'ben-open', 4, 'public', 'publish', '2026-02-03 04:05:06', NULL),
		(7, 0, 'Gone Book', 'gone-book', 9, 'private', 'publish', '2026-03-04 05:06:07', NULL),
		(8, 7, 'Gone Part', 'gone-part', 9, 'private', 'publish', '2026-03-04 05:06:07', NULL),
		(9, 8, 'Gone Subpart', 'gone-subpart', 9, 'private', 'publish', '2026-03-04 05:06:07', NULL),
		(10, 0, 'Nobody Book', 'nobody-book', 0, 'private', 'publish', '2026-04-05 06:07:08', NULL),
		(11, 0, 'Admin Book', 'admin-book', 1, 'private', 'publish', '2026-05-06 07:08:09', NULL),
		(12, 0, 'Trashed Diary', 'trashed-diary', 3, 'private', 'trash', '2026-05-06 07:08:09', NULL),
		(13, 6, 'Ben Part of Public', 'ben-part-open', 4, 'private', 'publish', '2026-05-06 07:08:09', NULL);
	INSERT INTO wp_free_library_term_relationships VALUES (1,1), (5,2), (7,1), (10,1), (11,1), (13,2);
	INSERT INTO wp_free_library_collections (id, title, visibility, author_id, sharing_token, bp_group_id) VALUES
		(10, 'A group', 'private', 3, NULL, 7),
		(20, 'Ann lent shelf', 'private', 3, NULL, 0),
		(21, 'Gone shelf', 'private', 9, NULL, 0),
		(22, 'Nobody shelf', 'private', 0, NULL, 0),
		(23, 'Gone open shelf', 'public', 9, NULL, 0),
		(24, 'Gone group shelf', 'private', 9, NULL, 5);
	INSERT INTO wp_free_library_collection_relationships VALUES (10,4), (20,1);
	INSERT INTO wp_free_library_shared_access VALUES ('item',1,4), ('item',1,5), ('collection',20,4);
	INSERT INTO wp_free_library_share_links (id, object_type, object_id, ends_at, ended_at) VALUES
		(1, 'item', 1, '2999-01-01 00:00:00', NULL),
		(2, 'item', 5, NULL, '2020-01-01 00:00:00'),
		(3, 'item', 11, '2001-01-01 00:00:00', NULL);"
);

const ADMIN  = 1;
const EDITOR = 2;
const ANN    = 3;
const BEN    = 4;
const CAM    = 5;
const SID    = 6;

$GLOBALS['now'] = ADMIN;
$answer         = Free_Library_Private_Works::page( ADMIN, array() );
$check( 'the list answers', true, is_array( $answer ) );
$check( 'only private works, not parts, not a group\'s, not trashed', array( 11, 1, 5, 13, 7, 10 ), array_column( $answer['works'], 'id' ) );
$check( 'the total counts them', 6, $answer['total'] );
$check( 'owners exist, counted by name', array(
	array( 'id' => 3, 'name' => 'Ann Owner', 'works' => 1 ),
	array( 'id' => 4, 'name' => 'Ben Reader', 'works' => 2 ),
	array( 'id' => 1, 'name' => 'Zoe Admin', 'works' => 1 ),
), $answer['owners'] );
$check( 'what has no account counts works and private collections', array( 'works' => 2, 'collections' => 2 ), $answer['without_owner'] );
$rows = array();
foreach ( $answer['works'] as $row ) {
	$rows[ $row['id'] ] = $row;
}
$check( 'an own work is mine and open, with its slug', array(
	'id'        => 11,
	'title'     => 'Admin Book',
	'item_type' => 'book',
	'owner'     => array( 'id' => 1, 'name' => 'Zoe Admin' ),
	'added'     => '2026-05-06T07:08:09Z',
	'people'    => 0,
	'link'      => false,
	'mine'      => true,
	'open'      => true,
	'draft'     => false,
	'slug'      => 'admin-book',
), $rows[11] );
$check( 'another\'s private work is closed to the administrator, and its slug hidden', array( false, null, 2, true ), array( $rows[1]['open'], $rows[1]['slug'], $rows[1]['people'], $rows[1]['link'] ) );
$check( 'an old link is no link', array( false, 0, false, null ), array( $rows[5]['link'], $rows[5]['people'], $rows[5]['open'], $rows[5]['slug'] ) );
$check( 'the part of a public work is listed', array( 'Ben Part of Public', 'article' ), array( $rows[13]['title'] ?? '', $rows[13]['item_type'] ?? '' ) );
$check( 'a gone owner is null, a work of nobody is the staff\'s', array( null, false, null, true, 'nobody-book' ), array( $rows[7]['owner'], $rows[7]['open'], $rows[7]['slug'], $rows[10]['open'], $rows[10]['slug'] ) );

$check( 'by owner', array( 1 ), array_column( Free_Library_Private_Works::page( ADMIN, array( 'owner' => ANN ) )['works'], 'id' ) );
$check( 'owner 0 is those without an account', array( 7, 10 ), array_column( Free_Library_Private_Works::page( ADMIN, array( 'owner' => 0 ) )['works'], 'id' ) );
$by_owner = Free_Library_Private_Works::page( ADMIN, array( 'owner' => 4 ) );
$check( 'a named owner, with owners and without_owner whatever the filter', array( array( 5, 13 ), 2, array( 'works' => 2, 'collections' => 2 ) ), array( array_column( $by_owner['works'], 'id' ), $by_owner['total'], $by_owner['without_owner'] ) );
$check( 'search looks in the title', array( 5, 13 ), array_column( Free_Library_Private_Works::page( ADMIN, array( 'search' => 'Ben' ) )['works'], 'id' ) );
$check( 'search escapes wildcards', array(), array_column( Free_Library_Private_Works::page( ADMIN, array( 'search' => '%' ) )['works'], 'id' ) );
$paged = Free_Library_Private_Works::page( ADMIN, array( 'page' => 2, 'per_page' => 2 ) );
$check( 'paged', array( array( 5, 13 ), 6, 2 ), array( array_column( $paged['works'], 'id' ), $paged['total'], count( $paged['works'] ) ) );
$check( 'at most a hundred a page', 6, Free_Library_Private_Works::page( ADMIN, array( 'per_page' => 1000 ) )['total'] );
$check( 'a bad owner is invalid', 'private_works_invalid 400', $code( Free_Library_Private_Works::page( ADMIN, array( 'owner' => -1 ) ) ) );

// Who asks.
$check( 'a librarian is refused', 'private_works_forbidden 403', $code( Free_Library_Private_Works::page( EDITOR, array() ) ) );
$check( 'and so is a stranger', 'private_works_forbidden 403', $code( Free_Library_Private_Works::page( 0, array() ) ) );
$check( 'a librarian lets nobody in and takes nothing over', array( 'private_works_forbidden 403', 'private_works_forbidden 403', array() ), array(
	$code( Free_Library_Private_Works::let_in( EDITOR, 1 ) ),
	$code( Free_Library_Private_Works::take_over( EDITOR, ANN ) ),
	Free_Library_Sharing_Service::$calls,
) );
$GLOBALS['options']['free_library_own_works'] = '';
$check( 'own books off refuses every method', array( 'private_works_off 409', 'private_works_off 409', 'private_works_off 409' ), array(
	$code( Free_Library_Private_Works::page( ADMIN, array() ) ),
	$code( Free_Library_Private_Works::let_in( ADMIN, 1 ) ),
	$code( Free_Library_Private_Works::take_over( ADMIN, ANN ) ),
) );
$GLOBALS['options']['free_library_own_works'] = 'on';

// Letting in.
$GLOBALS['now'] = ADMIN;
$opened         = Free_Library_Private_Works::let_in( ADMIN, 1 );
$check( 'the administrator lets themselves in', array( true, 'diary-ann', 3 ), array( $opened['open'], $opened['slug'], $opened['people'] ) );
$check( 'the sharing service is called as the owner, without a notice', array( array( 'item', 1, array( 'scope' => 'share', 'user_ids' => array( 1 ), 'token_action' => 'none' ), 3, false, 3 ) ), Free_Library_Sharing_Service::$calls );
$check( 'the people who were there stay', array( 1, 4, 5 ), array_map( 'intval', $wpdb->get_col( "SELECT user_id FROM wp_free_library_shared_access WHERE entity_type = 'item' AND entity_id = 1 ORDER BY user_id" ) ) );
$check( 'and the current user is the old one', ADMIN, get_current_user_id() );
$check( 'letting in again answers the same', array( true, 'diary-ann' ), array( Free_Library_Private_Works::let_in( ADMIN, 1 )['open'], Free_Library_Private_Works::let_in( ADMIN, 1 )['slug'] ) );
$check( 'without calling the sharing service again', 1, count( Free_Library_Sharing_Service::$calls ) );
$GLOBALS['now'] = ANN;
$look           = Free_Library_Work_Audience::look( 1, ANN );
$check( 'the owner sees the administrator among the people it is shared with', true, in_array( 'Zoe Admin', array_column( $look['people'], 'name' ), true ) );
$GLOBALS['now'] = ADMIN;
$check( 'an own work is already open', array( true, 'admin-book' ), array( Free_Library_Private_Works::let_in( ADMIN, 11 )['open'], Free_Library_Private_Works::let_in( ADMIN, 11 )['slug'] ) );

$before_calls = count( Free_Library_Sharing_Service::$calls );
$check( 'not private any more', 'private_works_not_private 409', $code( Free_Library_Private_Works::let_in( ADMIN, 6 ) ) );
$check( 'a group\'s work', 'private_works_group 409', $code( Free_Library_Private_Works::let_in( ADMIN, 4 ) ) );
$part = Free_Library_Private_Works::let_in( ADMIN, 2 );
$check( 'a part names the whole', array( 'private_works_part 409', 1, 'Ann Diary' ), array( $code( $part ), ( (array) $part->get_error_data() )['whole']['id'] ?? 0, ( (array) $part->get_error_data() )['whole']['title'] ?? '' ) );
$check( 'owner gone', array( 'private_works_without_owner 409', 'private_works_without_owner 409' ), array( $code( Free_Library_Private_Works::let_in( ADMIN, 7 ) ), $code( Free_Library_Private_Works::let_in( ADMIN, 10 ) ) ) );
$check( 'nothing there, also when trashed', array( 'private_works_not_found 404', 'private_works_not_found 404' ), array( $code( Free_Library_Private_Works::let_in( ADMIN, 999 ) ), $code( Free_Library_Private_Works::let_in( ADMIN, 12 ) ) ) );
$check( 'none of the refusals shared anything', $before_calls, count( Free_Library_Sharing_Service::$calls ) );
$check( 'a part of what everybody sees is let in to by itself', 13, ( Free_Library_Private_Works::let_in( ADMIN, 13 ) )['id'] ?? null );

// A draft opens to its owner alone, also when it is shared.
$wpdb->exec( "UPDATE wp_free_library_items SET status = 'draft' WHERE id = 5" );
$check( 'a draft is refused', 'private_works_draft 409', $code( Free_Library_Private_Works::let_in( ADMIN, 5 ) ) );
$check( 'and the list says it is one', array( 5 ), array_column( array_filter( Free_Library_Private_Works::page( ADMIN, array() )['works'], static fn( array $row ): bool => $row['draft'] ), 'id' ) );
$wpdb->exec( "UPDATE wp_free_library_items SET status = 'publish' WHERE id = 5" );

Free_Library_Sharing_Service::$fails = true;
$check( 'when sharing fails it is unavailable', 'private_works_unavailable 503', $code( Free_Library_Private_Works::let_in( ADMIN, 5 ) ) );
Free_Library_Sharing_Service::$fails = false;
$GLOBALS['now']                      = ADMIN;
Free_Library_Sharing_Service::$throws = true;
$check( 'an exception is unavailable', 'private_works_unavailable 503', $code( Free_Library_Private_Works::let_in( ADMIN, 5 ) ) );
$check( 'and the old current user is back afterwards', ADMIN, get_current_user_id() );
Free_Library_Sharing_Service::$throws = false;

// A failed query is an error, never an empty list.
$wpdb->fault = 'shared_access';
$check( 'a failed list', 'private_works_unavailable 503', $code( Free_Library_Private_Works::page( ADMIN, array() ) ) );
$wpdb->fault = 'FROM `wp_free_library_items` WHERE id = 5';
$check( 'a failed item read', 'private_works_unavailable 503', $code( Free_Library_Private_Works::let_in( ADMIN, 5 ) ) );
$wpdb->fault = '';

// More gone owners, shelves and works for taking over. 40 is lent and holds works of its own owner, of the heir and
// of nobody; 20 is the heir's lent shelf with a gone work on it.
$wpdb->exec(
	"INSERT INTO wp_free_library_items (id, parent_id, title, slug, author_id, visibility, status) VALUES
		(30, 0, 'Gone on Ann shelf', 'gone-30', 9, 'private', 'publish'),
		(31, 0, 'Gone own on lent shelf', 'gone-31', 9, 'private', 'publish'),
		(32, 0, 'Gone open part', 'gone-32', 9, 'public', 'publish'),
		(33, 7, 'Gone public part', 'gone-33', 9, 'public', 'publish'),
		(34, 0, 'Gone group work', 'gone-34', 9, 'private', 'publish'),
		(35, 0, 'Gone public work', 'gone-35', 9, 'public', 'publish'),
		(36, 0, 'Ann own on lent gone shelf', 'ann-36', 3, 'private', 'publish'),
		(37, 0, 'Nobody on lent gone shelf', 'nobody-37', 0, 'private', 'publish');
	INSERT INTO wp_free_library_collections (id, title, visibility, author_id, sharing_token, bp_group_id) VALUES
		(40, 'Gone lent shelf', 'private', 9, NULL, 0);
	INSERT INTO wp_free_library_collection_relationships VALUES
		(20,30), (40,31), (40,36), (40,37), (24,34);
	INSERT INTO wp_free_library_shared_access VALUES ('collection',40,4);"
);
$wpdb->fault = 'DELETE lies FROM';
$check( 'a failed separation refuses the takeover', 'private_works_unavailable 503', $code( Free_Library_Private_Works::take_over( ADMIN, ANN ) ) );
$check( 'and moves nothing', 9, (int) $wpdb->get_var( 'SELECT author_id FROM wp_free_library_items WHERE id = 7' ) );
$wpdb->fault = '';
$check( 'the heir must be one who may keep books', array( 'private_works_recipient 400', 'private_works_recipient 400', 'private_works_recipient 400' ), array(
	$code( Free_Library_Private_Works::take_over( ADMIN, SID ) ),
	$code( Free_Library_Private_Works::take_over( ADMIN, 0 ) ),
	$code( Free_Library_Private_Works::take_over( ADMIN, 999 ) ),
) );
$GLOBALS['now'] = ADMIN;
$before_bumped  = $GLOBALS['bumped'];
$moved          = Free_Library_Private_Works::take_over( ADMIN, ANN );
// Works: 7 with its parts 8, 9 and public part 33; 10; 30; 31; 37, all private works of gone accounts or of nobody.
$check( 'taking over counts works and shelves', array( 'works' => 8, 'collections' => 3 ), $moved );
$check( 'and bumps the caches', $before_bumped + 1, $GLOBALS['bumped'] );
$check( 'the current user stays the administrator', ADMIN, get_current_user_id() );
$moved_authors = static fn( array $ids ): array => array_map( 'intval', $wpdb->get_col( 'SELECT author_id FROM wp_free_library_items WHERE id IN (' . implode( ',', $ids ) . ')' ) );
$check( 'their works and parts belong to the heir', array_fill( 0, 8, ANN ), $moved_authors( array( 7, 8, 9, 33, 10, 30, 31, 37 ) ) );
$check( 'a group work, public works and a group shelf stay', array( 9, 9, 9, 9 ), array(
	(int) $wpdb->get_var( 'SELECT author_id FROM wp_free_library_items WHERE id = 34' ),
	(int) $wpdb->get_var( 'SELECT author_id FROM wp_free_library_items WHERE id = 32' ),
	(int) $wpdb->get_var( 'SELECT author_id FROM wp_free_library_items WHERE id = 35' ),
	(int) $wpdb->get_var( 'SELECT author_id FROM wp_free_library_collections WHERE id = 24' ),
) );
$check( 'private shelves go with them', array( ANN, ANN, ANN ), array_map( 'intval', $wpdb->get_col( 'SELECT author_id FROM wp_free_library_collections WHERE id IN (21, 22, 40)' ) ) );
$relations = static fn( int $collection, int $item ): int => (int) $wpdb->get_var( "SELECT COUNT(*) FROM wp_free_library_collection_relationships WHERE collection_id = {$collection} AND item_id = {$item}" );
$check( 'its own work stays on the lent shelf', 1, $relations( 40, 31 ) );
$check( 'the heir\'s works and another gone account\'s works come off lent shelves', array( 0, 0, 0 ), array( $relations( 40, 36 ), $relations( 40, 37 ), $relations( 20, 30 ) ) );
$available = true;
$check( 'so the shelf still lends its owner\'s own work', true, Free_Library_Own_Works::lends( 31, BEN, $available ) && $available );
$check( 'and nobody is lent what nobody lent them', array( false, false, false ), array_map( static function ( int $id ) use ( &$available ): bool {
	$available = true;
	return Free_Library_Own_Works::lends( $id, BEN, $available ) && $available;
}, array( 36, 37, 30 ) ) );
$check( 'nothing is left without an owner', array( 'works' => 0, 'collections' => 0 ), Free_Library_Private_Works::take_over( ADMIN, ANN ) );

fwrite( STDOUT, "private works: {$count} checks passed\n" );

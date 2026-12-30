<?php
/**
 * Changing who sees a work (ADR-0226): what may be chosen, what is stored, and what happens when something is in the way.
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
function current_time( $type ) { return '2026-12-29 20:00:00'; }
function free_library_bump_public_cache_version() { ++$GLOBALS['bumped']; }

$GLOBALS['now']     = 0;
$GLOBALS['bumped']  = 0;
$GLOBALS['options'] = array( 'free_library_own_works' => 'on', 'free_library_catalogue_visibility' => 'members_only' );
$roles              = array( 1 => 'administrator', 2 => 'editor', 3 => 'contributor', 4 => 'contributor', 5 => 'subscriber' );
function get_option( $name, $fallback = false ) { return $GLOBALS['options'][ $name ] ?? $fallback; }
function get_current_user_id() { return $GLOBALS['now']; }
function is_user_logged_in() { return $GLOBALS['now'] > 0; }
function get_userdata( $user ) { return isset( $GLOBALS['roles'][ $user ] ) ? (object) array( 'ID' => $user ) : false; }
function user_can( $user, $power ) {
	return match ( $GLOBALS['roles'][ is_object( $user ) ? $user->ID : $user ] ?? '' ) {
		'administrator' => true,
		'editor'        => in_array( $power, array( 'edit_others_posts', 'edit_posts' ), true ),
		'contributor'   => 'edit_posts' === $power,
		default         => false,
	};
}
function current_user_can( $power ) { return user_can( $GLOBALS['now'], $power ); }
function get_user_meta( $user, $key, $single = false ) { return $single ? '' : array(); }

final class Free_Library_Database {
	public static function instance() { return new self(); }
	public function get_table_name( $name ) { return 'wp_free_library_' . $name; }
}

/** SQLite in the clothes of wpdb. */
final class Work_Audience_Test_DB {
	public string $last_error = '';
	public string $users      = 'wp_users';
	/** Part of a statement that fails. */
	public string $fault = '';
	private PDO $pdo;
	public function __construct() {
		$options   = array( PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION );
		$this->pdo = method_exists( PDO::class, 'connect' ) ? PDO::connect( 'sqlite::memory:', null, null, $options ) : new PDO( 'sqlite::memory:', null, null, $options );
	}
	public function exec( string $sql ): void { $this->pdo->exec( $sql ); }
	public function suppress_errors( $quiet = true ) { return false; }
	public function open(): bool { return $this->pdo->inTransaction(); }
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
		return $this->pdo->query( strtr( $sql, array( 'BINARY ' => '', ' FOR UPDATE' => '', 'START TRANSACTION' => 'BEGIN', ' AND NO CHAIN NO RELEASE' => '' ) ) )->fetchAll( PDO::FETCH_ASSOC );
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

final class Free_Library_Transaction_State {
	public static function is_active( $db ) { return $db->open(); }
}

/** Files and covers that lie in the open folder, by work, and those that cannot be moved. */
final class Free_Library_Media_Storage_Migration {
	public static array $open   = array();
	public static array $stuck  = array();
	public static array $moved  = array();
	public static function assert_private_transition_safe( $id ) {
		$blockers = array_map( static fn( $scope ) => array( 'scope' => $scope ), self::$open[ $id ] ?? array() );
		return array() === $blockers ? true : new WP_Error( 'free_library_private_storage_transition_required', '', array( 'status' => 409, 'blockers' => $blockers ) );
	}
	public static function reconcile_item( $id, $dry_run, $delete, $sync, $as ) {
		self::$moved[] = array( $id, $dry_run, $as );
		if ( ! in_array( $id, self::$stuck, true ) ) {
			unset( self::$open[ $id ] );
		}
		return array( 'failed' => 0 );
	}
}

/** The shares by name, without the letters. */
final class Free_Library_Sharing_Service {
	public static bool $fails = false;
	public static function mutate( $type, $id, $intent, $actor ) {
		global $wpdb;
		if ( self::$fails ) {
			return new WP_Error( 'db_error' );
		}
		if ( 'user' === $intent['scope'] ) {
			$wpdb->exec( "DELETE FROM wp_free_library_shared_access WHERE entity_type = 'item' AND entity_id = $id AND user_id = {$intent['user_id']}" );
		} else {
			foreach ( $intent['user_ids'] as $user ) {
				$wpdb->exec( "DELETE FROM wp_free_library_shared_access WHERE entity_type = 'item' AND entity_id = $id AND user_id = $user; INSERT INTO wp_free_library_shared_access VALUES ('item', $id, $user)" );
			}
		}
		return array( 'id' => $id, 'token_changed' => false );
	}
}

$wpdb  = new Work_Audience_Test_DB();
$rules = dirname( __DIR__ ) . '/free-library/includes/';
require_once $rules . 'core/class-free-library-policy-service.php';
require_once $rules . 'free-library-public-discovery.php';
require_once $rules . 'free-library-permissions.php';
require_once $rules . 'services/class-free-library-work-audience.php';

$count = 0;
$check = static function ( $what, $want, $got ) use ( &$count ) {
	++$count;
	if ( $want !== $got ) {
		fwrite( STDERR, "FAIL: {$what}\n  wanted " . json_encode( $want ) . "\n  got    " . json_encode( $got ) . "\n" );
		exit( 1 );
	}
};

const ADMIN  = 1;
const EDITOR = 2;
const ANN    = 3;
const BEN    = 4;
const CLEO   = 5;

$wpdb->exec(
	"CREATE TABLE wp_users (ID INTEGER PRIMARY KEY, display_name TEXT);
	INSERT INTO wp_users VALUES (1, 'Admin'), (2, 'Librarian'), (3, 'Ann'), (4, 'Ben'), (5, 'Cleo');
	CREATE TABLE wp_free_library_items (id INTEGER PRIMARY KEY, parent_id INT DEFAULT 0, title TEXT, slug TEXT, status TEXT DEFAULT 'publish', visibility TEXT DEFAULT 'private', access_level TEXT DEFAULT 'default', is_unlisted INT DEFAULT 1, author_id INT DEFAULT 3, sharing_token TEXT, lms_mode INT DEFAULT 0, is_recommendation INT DEFAULT 0, extra_data TEXT, date_modified TEXT, content_revision INT DEFAULT 1);
	CREATE TABLE wp_free_library_collections (id INTEGER PRIMARY KEY, title TEXT, visibility TEXT DEFAULT 'private', author_id INT DEFAULT 3, sharing_token TEXT, bp_group_id INT DEFAULT 0);
	CREATE TABLE wp_free_library_collection_relationships (collection_id INT, item_id INT);
	CREATE TABLE wp_free_library_shared_access (entity_type TEXT, entity_id INT, user_id INT);
	CREATE TABLE wp_free_library_share_links (object_type TEXT, object_id INT, ends_at TEXT, ended_at TEXT, ended_by INT DEFAULT 0);
	INSERT INTO wp_free_library_items (id, title, sharing_token) VALUES (1, 'Diary', 'secret');
	INSERT INTO wp_free_library_items (id, title, parent_id) VALUES (2, 'Diary, first part', 1), (3, 'A chapter of it', 2);
	INSERT INTO wp_free_library_items (id, title, parent_id, author_id) VALUES (4, 'Ben''s part of it', 1, 4);
	INSERT INTO wp_free_library_items (id, title, visibility, is_unlisted, author_id) VALUES (5, 'Everybody''s', 'public', 0, 2);
	INSERT INTO wp_free_library_items (id, title, status) VALUES (6, 'A draft', 'draft');
	INSERT INTO wp_free_library_items (id, title, lms_mode) VALUES (7, 'Of a course', 1);
	INSERT INTO wp_free_library_items (id, title, author_id) VALUES (8, 'The reader''s', 5);
	INSERT INTO wp_free_library_collections (id, title, sharing_token) VALUES (1, 'Lent', NULL), (2, 'Kept', NULL), (3, 'With a link', 'x');
	INSERT INTO wp_free_library_collection_relationships VALUES (1, 1), (2, 1), (3, 1);
	INSERT INTO wp_free_library_shared_access VALUES ('collection', 1, 4), ('item', 1, 4), ('item', 2, 5);
	INSERT INTO wp_free_library_share_links (object_type, object_id) VALUES ('item', 1), ('item', 5);"
);

$as     = static function ( int $user, int $id, string $audience, array $people = array() ): string {
	$GLOBALS['now'] = $user;
	$found          = Free_Library_Work_Audience::change( $id, $audience, $people, $user );
	return is_wp_error( $found ) ? $found->get_error_code() . ' ' . $found->get_error_data()['status'] : $found['audience'];
};
$stored = static fn( int $id ): string => implode( ' ', (array) $wpdb->get_row( "SELECT visibility, is_unlisted, access_level, content_revision FROM wp_free_library_items WHERE id = $id", ARRAY_A ) );
$shared = static fn( int $id ): array => array_map( 'intval', $wpdb->get_col( "SELECT user_id FROM wp_free_library_shared_access WHERE entity_type = 'item' AND entity_id = $id ORDER BY user_id" ) );

// What is shown before anything is chosen.
$GLOBALS['now'] = ANN;
$look           = Free_Library_Work_Audience::look( 1, ANN );
$check( 'the owner sees who sees the work', array( 'people', array( 'me', 'people', 'library' ), array( array( 'id' => BEN, 'name' => 'Ben' ) ), 2 ), array( $look['audience'], $look['choices'], $look['people'], $look['parts'] ) );
$check( 'and on which shelves others find it', array( array( 'id' => 1, 'title' => 'Lent', 'people' => 1, 'link' => false ), array( 'id' => 3, 'title' => 'With a link', 'people' => 0, 'link' => true ) ), $look['shelves'] );

// To everybody in the library, and back. Parts of the same owner go along, somebody else's do not.
Free_Library_Media_Storage_Migration::$open = array( 1 => array( 'cover' ), 2 => array( 'version' ) );
$check( 'for everybody in the library', 'library', $as( ANN, 1, 'library' ) );
$check( 'stored so that it stays in the library when that is opened', array( 'public 0 members_only 2', 'public 0 members_only 2', 'public 0 members_only 2', 'private 1 default 1' ), array_map( $stored, array( 1, 2, 3, 4 ) ) );
$check( 'the cover went to the closed folder, files that have rules of their own stayed', array( array( 1, false, 'private' ) ), Free_Library_Media_Storage_Migration::$moved );
$check( 'shares by name stay, since they open beside a limit', array( BEN ), $shared( 1 ) );
$check( 'the owner still looks after it', true, free_library_user_can_edit_item( 1, array(), ANN ) );
$check( 'others who add books do not', false, free_library_user_can_edit_item( 1, array(), BEN ) );
$check( 'and cannot change who sees it', 'audience_not_found 404', $as( BEN, 1, 'library' ) );
$check( 'a librarian cannot make somebody\'s work private', 'audience_not_offered 403', $as( EDITOR, 1, 'me' ) );
$check( 'back to people, others than before', 'people', $as( ANN, 1, 'people', array( CLEO, ANN, CLEO ) ) );
$check( 'the ones named take the place of the ones before, and nobody lends to themselves', array( CLEO ), $shared( 1 ) );
$check( 'whoever once got a part by itself is not among them', array(), $shared( 2 ) );
$check( 'the file of the part is closed now', array( 2, false, 'private' ), end( Free_Library_Media_Storage_Migration::$moved ) );
$check( 'everything is private again', array( 'private 1 default 3', 'private 1 default 3', 'private 1 default 3' ), array_map( $stored, array( 1, 2, 3 ) ) );

// Only me ends what opened it to others.
$check( 'links live on while people are chosen', '0', (string) $wpdb->get_var( "SELECT COUNT(*) FROM wp_free_library_share_links WHERE ended_at IS NOT NULL" ) );
$check( 'only me', 'me', $as( ANN, 1, 'me' ) );
$check( 'shares and links end with it, also those of parts', array( array(), array(), null, 1, ANN ), array( $shared( 1 ), $shared( 2 ), $wpdb->get_var( 'SELECT sharing_token FROM wp_free_library_items WHERE id = 1' ), (int) $wpdb->get_var( 'SELECT COUNT(*) FROM wp_free_library_share_links WHERE ended_at IS NOT NULL' ), (int) $wpdb->get_var( 'SELECT MAX(ended_by) FROM wp_free_library_share_links' ) ) );
$check( 'what its card says goes along', array( 'mine' => true, 'people' => 1, 'link' => true, 'from' => '' ), Free_Library_Work_Audience::look( 1, ANN )['kept'] );
$check( 'the shelves on which others still find it are named', 2, count( Free_Library_Work_Audience::look( 1, ANN )['shelves'] ) );
$check( 'three changes, and the list of works is read anew each time', 3, $GLOBALS['bumped'] );

// Who may not.
$check( 'a librarian does not learn that a private work is there', 'audience_not_found 404', $as( EDITOR, 1, 'library' ) );
$check( 'nor does an administrator', 'audience_not_found 404', $as( ADMIN, 1, 'library' ) );
$check( 'one that is not there answers the same', 'audience_not_found 404', $as( ADMIN, 99, 'library' ) );
$check( 'strangers in a closed library are not offered', 'audience_not_offered 403', $as( ANN, 1, 'internet' ) );
$check( 'nobody chosen', 'audience_choose_people 400', $as( ANN, 1, 'people' ) );
$check( 'only oneself chosen', 'audience_choose_people 400', $as( ANN, 1, 'people', array( ANN ) ) );
$check( 'an account that is not there', 'audience_nobody 400', $as( ANN, 1, 'people', array( BEN, 77 ) ) );
$check( 'a part follows its whole', 'audience_part 409', $as( ANN, 2, 'library' ) );
$check( 'nor does it change by itself, neither for a part nor for a whole', array( 'item_audience_elsewhere', 'item_audience_elsewhere', true ), array_map( static fn( int $id ) => is_wp_error( $said = Free_Library_Own_Works::visibility_change( $wpdb->get_row( "SELECT * FROM wp_free_library_items WHERE id = $id" ), ANN ) ) ? $said->get_error_code() : $said, array( 1, 2, 6 ) ) );
$check( 'nor for a work of somebody else', 'item_audience_elsewhere', Free_Library_Own_Works::visibility_change( $wpdb->get_row( 'SELECT * FROM wp_free_library_items WHERE id = 5' ), ADMIN )->get_error_code() );
$check( 'a draft is published first', 'audience_not_published 409', $as( ANN, 6, 'library' ) );
$check( 'a course decides for itself', true, in_array( $as( ANN, 7, 'library' ), array( 'audience_looked_after_elsewhere 409', 'audience_not_found 404' ), true ) );
$check( 'none of this changed anything', array( 'private 1 default 4', 'draft', array() ), array( $stored( 1 ), $wpdb->get_var( 'SELECT status FROM wp_free_library_items WHERE id = 6' ), $shared( 1 ) ) );

// In a library that strangers can read, what they and all members read is for librarians.
$GLOBALS['options']['free_library_catalogue_visibility'] = 'public';
$GLOBALS['now']                                          = ANN;
$check( 'an owner chooses between themselves and people', array( 'me', 'people' ), Free_Library_Work_Audience::look( 1, ANN )['choices'] );
$GLOBALS['now'] = EDITOR;
$check( 'a librarian has everything for a work of their own', array( 'me', 'people', 'library', 'internet' ), Free_Library_Work_Audience::look( 5, EDITOR )['choices'] );
$check( 'which is for everybody now', 'internet', Free_Library_Work_Audience::look( 5, EDITOR )['audience'] );
$GLOBALS['now'] = ADMIN;
$check( 'an administrator decides about the common ones', array( 'library', 'internet' ), Free_Library_Work_Audience::look( 5, ADMIN )['choices'] );
$check( 'kept for members', 'library', $as( ADMIN, 5, 'library' ) );
$check( 'and given to all again, where files stay as they are', array( 'internet', 'public 0 default 3' ), array( $as( ADMIN, 5, 'internet' ), $stored( 5 ) ) );
$GLOBALS['options']['free_library_catalogue_visibility'] = 'members_only';

// Something in the way: nothing changes, or fewer people see it, never more.
Free_Library_Media_Storage_Migration::$open  = array( 5 => array( 'cover' ) );
Free_Library_Media_Storage_Migration::$stuck = array( 5 );
$check( 'a cover that cannot be moved stops it', 'free_library_private_storage_transition_required 409', $as( EDITOR, 5, 'me' ) );
$check( 'and the work is as it was', 'public 0 default 3', $stored( 5 ) );
Free_Library_Media_Storage_Migration::$open = array();
foreach ( array( 'UPDATE `wp_free_library_items` SET sharing_token', 'DELETE FROM', 'UPDATE `wp_free_library_share_links`', 'COMMIT', 'FOR UPDATE' ) as $fault ) {
	$wpdb->fault = $fault;
	$check( "a database that fails at {$fault}", 'audience_unavailable 503', $as( EDITOR, 5, 'me' ) );
	$wpdb->fault = '';
	$check( "leaves the work as it was after {$fault}, and no transaction open", array( 'public 0 default 3', false ), array( $stored( 5 ), $wpdb->open() ) );
}
Free_Library_Sharing_Service::$fails = true;
$GLOBALS['now']                      = EDITOR;
$check( 'when people cannot be added', 'db_error', Free_Library_Work_Audience::change( 5, 'people', array( BEN ), EDITOR )->get_error_code() );
$check( 'the work is private with nobody', array( 'private 1 default 4', array() ), array( $stored( 5 ), $shared( 5 ) ) );
Free_Library_Sharing_Service::$fails = false;

// Those who only read have no books of their own to give, and a private one that is theirs all the same stays in their hands.
$GLOBALS['now'] = CLEO;
$check( 'a reader may not add', array( false, true, true ), array_map( array( Free_Library_Own_Works::class, 'may_add' ), array( CLEO, ANN, EDITOR ) ) );
$check( 'nor is a reader asked about a new one', array(), Free_Library_Work_Audience::choices_for_new() );
$GLOBALS['now'] = ANN;
$check( 'somebody who adds is, as far as the library is open', array( 'me', 'people', 'library' ), Free_Library_Work_Audience::choices_for_new() );
$check(
	'a new part is stored as its whole is',
	array( array( 'visibility' => 'private', 'is_unlisted' => true, 'access_level' => 'default' ), array( 'visibility' => 'private', 'is_unlisted' => true, 'access_level' => 'default' ), null, null ),
	array( Free_Library_Own_Works::as_whole( 1 ), Free_Library_Own_Works::as_whole( 5 ), Free_Library_Own_Works::as_whole( 0 ), Free_Library_Own_Works::as_whole( 99 ) )
);
$wpdb->fault = 'SELECT visibility, is_unlisted';
$check( 'and is not stored when nobody can say how that is', 'db_error', Free_Library_Own_Works::as_whole( 1 )->get_error_code() );
$wpdb->fault = '';
$GLOBALS['options']['free_library_own_works'] = '';
$check( 'with the switch off there is nothing to choose', array( 'audience_off 409', false ), array( $as( ANN, 1, 'library' ), Free_Library_Own_Works::may_add( ANN ) ) );
$GLOBALS['now'] = ADMIN;
$check( 'nor for a new one, and a new part follows nothing', array( array(), null ), array( Free_Library_Work_Audience::choices_for_new(), Free_Library_Own_Works::as_whole( 1 ) ) );

fwrite( STDOUT, "work audience: {$count} checks passed\n" );

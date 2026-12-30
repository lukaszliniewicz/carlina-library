<?php
/**
 * Who finds the books that people keep for themselves (ADR-0226), asked of real rows in every combination.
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
$GLOBALS['options'] = array();
$GLOBALS['meta']    = array();
$roles              = array( 1 => 'administrator', 2 => 'editor', 3 => 'subscriber', 4 => 'subscriber', 5 => 'subscriber' );
function get_option( $name, $fallback = false ) { return $GLOBALS['options'][ $name ] ?? $fallback; }
function get_current_user_id() { return $GLOBALS['now']; }
function is_user_logged_in() { return $GLOBALS['now'] > 0; }
function get_userdata( $user ) { return isset( $GLOBALS['roles'][ $user ] ) ? (object) array( 'ID' => $user, 'display_name' => "Account $user" ) : false; }
function user_can( $user, $power ) {
	$role = $GLOBALS['roles'][ is_object( $user ) ? $user->ID : $user ] ?? '';
	return 'administrator' === $role || ( 'editor' === $role && 'edit_others_posts' === $power );
}
function current_user_can( $power ) { return user_can( $GLOBALS['now'], $power ); }
function get_user_meta( $user, $key, $single = false ) {
	$kept = $GLOBALS['meta'][ $user ][ $key ] ?? array();
	return $single ? ( $kept[0] ?? '' ) : $kept;
}
function update_user_meta( $user, $key, $value ) { $GLOBALS['meta'][ $user ][ $key ] = array( $value ); return true; }
function delete_user_meta( $user, $key ) { unset( $GLOBALS['meta'][ $user ][ $key ] ); return true; }

final class Free_Library_Database {
	public static function instance() { return new self(); }
	public function get_table_name( $name ) { return 'wp_free_library_' . $name; }
}

/** SQLite in the clothes of wpdb. */
final class Own_Works_Test_DB {
	public string $last_error = '';
	/** Part of a statement that fails. */
	public string $fault = '';
	private bool $quiet = false;
	private PDO $pdo;
	public function __construct() {
		$options   = array( PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION );
		$modern    = method_exists( PDO::class, 'connect' );
		$this->pdo = $modern ? PDO::connect( 'sqlite::memory:', null, null, $options ) : new PDO( 'sqlite::memory:', null, null, $options );
		call_user_func( array( $this->pdo, $modern ? 'createFunction' : 'sqliteCreateFunction' ), 'REGEXP', static fn( $pattern, $value ) => (int) preg_match( '#' . $pattern . '#', (string) $value ), 2 );
	}
	public function exec( string $sql ): void { $this->pdo->exec( $sql ); }
	public function suppress_errors( $quiet = true ) {
		$was         = $this->quiet;
		$this->quiet = $quiet;
		return $was;
	}
	public function esc_like( $text ) { return addcslashes( $text, '_%\\' ); }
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
		return $this->pdo->query( str_replace( 'BINARY ', '', $sql ) )->fetchAll( PDO::FETCH_ASSOC );
	}
	public array $last_result = array();
	public function query( $sql ) {
		$rows              = $this->rows( $sql );
		$this->last_result = array_map( static fn( $row ) => (object) $row, (array) $rows );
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

$wpdb  = new Own_Works_Test_DB();
$rules = dirname( __DIR__ ) . '/free-library/includes/';
require_once $rules . 'core/class-free-library-policy-service.php';
require_once $rules . 'free-library-public-discovery.php';
require_once $rules . 'free-library-permissions.php';
require_once $rules . 'services/class-free-library-taxonomy-service.php';

$count = 0;
$check = static function ( $what, $want, $got ) use ( &$count ) {
	++$count;
	if ( $want !== $got ) {
		fwrite( STDERR, "FAIL: {$what}\n  wanted " . json_encode( $want ) . "\n  got    " . json_encode( $got ) . "\n" );
		exit( 1 );
	}
};

$wpdb->exec(
	"CREATE TABLE wp_free_library_items (id INTEGER PRIMARY KEY, parent_id INT DEFAULT 0, title TEXT, slug TEXT, status TEXT DEFAULT 'publish', visibility TEXT DEFAULT 'public', access_level TEXT DEFAULT 'default', is_unlisted INT DEFAULT 0, author_id INT DEFAULT 2, sharing_token TEXT, lms_mode INT DEFAULT 0, extra_data TEXT);
	CREATE TABLE wp_free_library_collections (id INTEGER PRIMARY KEY, title TEXT, parent_id INT DEFAULT 0, visibility TEXT DEFAULT 'public', author_id INT DEFAULT 2, sharing_token TEXT, bp_group_id INT DEFAULT 0, term_id INT DEFAULT 0);
	CREATE TABLE wp_free_library_collection_relationships (collection_id INT, item_id INT);
	CREATE TABLE wp_free_library_terms (term_id INTEGER PRIMARY KEY, taxonomy TEXT DEFAULT 'content_category', name TEXT, slug TEXT DEFAULT 'term', description TEXT DEFAULT '', parent INT DEFAULT 0, media_type TEXT DEFAULT 'document', allowed_formats TEXT, allowed_roles TEXT, is_subsidiary INT DEFAULT 0, show_in_catalogue INT DEFAULT 1, logical_archetype TEXT DEFAULT 'book', type_config TEXT);
	CREATE TABLE wp_free_library_term_relationships (item_id INT, term_id INT);
	CREATE TABLE wp_free_library_shared_access (entity_type TEXT, entity_id INT, user_id INT);
	CREATE TABLE wp_free_library_authors (id INTEGER PRIMARY KEY, name TEXT);
	CREATE TABLE wp_free_library_item_author_relationships (item_id INT, author_id INT);"
);

const ADMIN  = 1;
const EDITOR = 2;
const ANN    = 3;
const BEN    = 4;
const CLEO   = 5;

// Shelves: 1 is Ann's and lent to Ben and Cleo, 2 hers and lent to nobody, 3 everybody's though lent, 4 is Ben's, 5 a group's.
$wpdb->exec(
	"INSERT INTO wp_free_library_collections (id, title, visibility, author_id, bp_group_id) VALUES (1, 'Lent by Ann', 'private', 3, 0), (2, 'Kept by Ann', 'private', 3, 0), (3, 'Shown by Ann', 'public', 3, 0), (4, 'Kept by Ben', 'private', 4, 0), (5, 'Of a group', 'private', 3, 9), (6, 'Of nobody', 'private', 0, 0);
	INSERT INTO wp_free_library_shared_access VALUES ('collection', 1, 4), ('collection', 1, 5), ('collection', 3, 4), ('item', 4, 4), ('item', 15, 4), ('item', 13, 3);
	CREATE TABLE wp_free_library_share_links (object_type TEXT, object_id INT, ends_at TEXT, ended_at TEXT);
	INSERT INTO wp_free_library_share_links VALUES ('item', 3, NULL, NULL), ('item', 11, '2001-01-01 00:00:00', NULL), ('item', 5, NULL, '2001-01-01 00:00:00'), ('collection', 4, '2999-01-01 00:00:00', NULL);
	INSERT INTO wp_free_library_terms (term_id, name, parent) VALUES (25, 'Secrets', 0), (26, 'Open', 0), (27, 'Above', 0), (28, 'Between', 27), (29, 'Empty', 0);
	INSERT INTO wp_free_library_terms (term_id, taxonomy, name, is_subsidiary) VALUES (1, 'type', 'Book', 0), (2, 'type', 'Chapter', 1);"
);
$everybody = array( 1, 2, 16, 19 );
$works     = array(
	1  => array( 'everybody\'s', '3', 26, 'author_id' => EDITOR ),
	2  => array( 'for members', '', 28, 'author_id' => EDITOR, 'access_level' => 'members_only' ),
	3  => array( 'kept by Ann', '2', 25, 'author_id' => ANN, 'visibility' => 'private' ),
	4  => array( 'lent to Ben by name', '', 25, 'author_id' => ANN, 'visibility' => 'private' ),
	5  => array( 'on the shelf that Ann lent', '1', 0, 'author_id' => ANN, 'visibility' => 'private' ),
	6  => array( 'Ben\'s own on the shelf that Ann lent', '1', 0, 'author_id' => BEN, 'visibility' => 'private' ),
	7  => array( 'part of what was lent', '', 0, 'author_id' => ANN, 'visibility' => 'private', 'parent_id' => 4 ),
	8  => array( 'part of a part', '', 0, 'author_id' => ANN, 'visibility' => 'private', 'parent_id' => 7 ),
	9  => array( 'too deep', '', 0, 'author_id' => ANN, 'visibility' => 'private', 'parent_id' => 8 ),
	10 => array( 'Cleo\'s own, put under Ann\'s', '', 0, 'author_id' => CLEO, 'visibility' => 'private', 'parent_id' => 4 ),
	11 => array( 'kept by Ann, on a shelf that all see and that was lent', '3', 0, 'author_id' => ANN, 'visibility' => 'private' ),
	12 => array( 'a draft of Ann\'s, on the shelf that she lent', '1', 0, 'author_id' => ANN, 'visibility' => 'private', 'status' => 'draft' ),
	13 => array( 'the librarian\'s own, lent to Ann', '', 0, 'author_id' => EDITOR, 'visibility' => 'private' ),
	14 => array( 'private and nobody\'s any more', '', 0, 'author_id' => 0, 'visibility' => 'private' ),
	15 => array( 'lent and not listed', '', 0, 'author_id' => ANN, 'visibility' => 'private', 'is_unlisted' => 1 ),
	16 => array( 'Ann\'s, for everybody', '', 26, 'author_id' => ANN ),
	17 => array( 'the administrator\'s own', '', 0, 'author_id' => ADMIN, 'visibility' => 'private' ),
	18 => array( 'part of a work for everybody', '', 0, 'author_id' => ANN, 'visibility' => 'private', 'parent_id' => 16 ),
	19 => array( 'open part of a private work', '', 0, 'author_id' => ANN, 'parent_id' => 3 ),
);
foreach ( $works as $id => $work ) {
	$fields = array_filter( $work, 'is_string', ARRAY_FILTER_USE_KEY ) + array( 'id' => $id, 'title' => str_replace( "'", "''", $work[0] ), 'slug' => "work-$id" );
	$wpdb->exec( 'INSERT INTO wp_free_library_items (' . implode( ',', array_keys( $fields ) ) . ") VALUES ('" . implode( "','", $fields ) . "')" );
	if ( '' !== $work[1] ) {
		$wpdb->exec( "INSERT INTO wp_free_library_collection_relationships VALUES ({$work[1]}, $id)" );
	}
	$wpdb->exec( "INSERT INTO wp_free_library_term_relationships VALUES ($id, " . ( isset( $fields['parent_id'] ) ? 2 : 1 ) . ')' );
	if ( $work[2] > 0 ) {
		$wpdb->exec( "INSERT INTO wp_free_library_term_relationships VALUES ($id, {$work[2]})" );
	}
	$wpdb->exec( "INSERT INTO wp_free_library_authors VALUES ($id, 'Author of $id'); INSERT INTO wp_free_library_item_author_relationships VALUES ($id, $id)" );
}
$wpdb->exec( "INSERT INTO wp_free_library_authors VALUES (99, 'On no work'); INSERT INTO wp_free_library_collection_relationships VALUES (4, 6)" );

// Written down by hand, so that the rule is not asked about itself.
$private = array(
	0      => array(),
	ADMIN  => array( 17 ),
	EDITOR => array( 13 ),
	ANN    => array( 3, 4, 5, 7, 8, 9, 11, 12, 13, 15, 18 ),
	BEN    => array( 4, 5, 6, 7, 8, 15 ),
	CLEO   => array( 5, 10 ),
);
$owned   = array( 0 => array(), ADMIN => array( 17 ), EDITOR => array( 13 ), ANN => array( 3, 4, 5, 7, 8, 9, 11, 12, 15, 18 ), BEN => array( 6 ), CLEO => array( 10 ) );
$seen    = array( 0 => array( 3 ), ADMIN => array( 3, 5, 6 ), EDITOR => array( 3, 5, 6 ), ANN => array( 1, 2, 3, 5 ), BEN => array( 1, 3, 4 ), CLEO => array( 1, 3 ) );

$rows    = array();
$shelves = array();
foreach ( $wpdb->get_results( 'SELECT * FROM wp_free_library_items ORDER BY id' ) as $row ) {
	$rows[ (int) $row->id ] = $row;
}
foreach ( $wpdb->get_results( 'SELECT * FROM wp_free_library_collections ORDER BY id' ) as $row ) {
	$shelves[ (int) $row->id ] = $row;
}
$listed  = static function ( array $params = array() ) use ( $wpdb ): array {
	$scope = Free_Library_Policy_Service::begin_catalogue_discovery( $params + array( 'include_parts' => true ) );
	$parts = $scope->initial_predicates();
	return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT i.id FROM wp_free_library_items i WHERE ' . implode( ' AND ', $parts['where'] ) . ' ORDER BY i.id', $parts['query_params'] ) ) );
};
$decided = static fn( string $what, ?int $for = null, string $token = '' ): array => array_keys( array_filter( $rows, static fn( $row ) => Free_Library_Policy_Service::$what( $row, $token, $for )['allowed'] ) );
$named   = static function () use ( $wpdb ): array {
	$parts = Free_Library_Policy_Service::begin_collection_discovery()->initial_predicates();
	$where = array() === $parts['where'] ? '1 = 1' : implode( ' AND ', $parts['where'] );
	return array_map( 'intval', $wpdb->get_col( array() === $parts['query_params'] ? "SELECT c.id FROM wp_free_library_collections c WHERE {$where} ORDER BY c.id" : $wpdb->prepare( "SELECT c.id FROM wp_free_library_collections c WHERE {$where} ORDER BY c.id", $parts['query_params'] ) ) );
};
$told    = static fn(): array => array_keys( array_filter( $shelves, static fn( $row ) => Free_Library_Policy_Service::decide_collection_metadata_view( $row )['allowed'] ) );
$ids     = static fn( callable $may, array $of ): array => array_keys( array_filter( $of, $may ) );
$is      = static function ( array $found ): array {
	sort( $found );
	return array_values( array_unique( $found ) );
};
$drafts  = array( 12 );
$staff   = array( ADMIN, EDITOR );

foreach ( array( 'public', 'members_only' ) as $catalogue ) {
	foreach ( array( 'public', 'members_only' ) as $files ) {
		$GLOBALS['options'] = array( 'free_library_catalogue_visibility' => $catalogue, 'free_library_access_visibility' => $files, 'free_library_own_works' => 'on' );
		foreach ( array_keys( $private ) as $account ) {
			$GLOBALS['now'] = $account;
			$case           = "account $account, catalogue $catalogue, files $files";
			$view           = $decided( 'decide_item_metadata_view' );
			$load           = $decided( 'decide_item_content_download' );
			$check( "$case: private works are for their owners and for whom they were lent to", $private[ $account ], array_values( array_filter( $view, static fn( $id ) => 'private' === $rows[ $id ]->visibility && 14 !== $id ) ) );
			$check( "$case: and so are their files", $private[ $account ], array_values( array_filter( $load, static fn( $id ) => 'private' === $rows[ $id ]->visibility && 14 !== $id ) ) );
			$check( "$case: what is nobody's is for the staff", in_array( $account, $staff, true ), in_array( 14, $view, true ) );
			$check( "$case: the list shows what the decision allows, but for drafts", array_values( array_diff( $view, $drafts ) ), $listed() );
			$check( "$case: a file never opens without its work", array(), array_diff( $load, $view ) );
			$check( "$case: shelves", $account < 1 && 'members_only' === $catalogue ? array() : $seen[ $account ], $told() );
			$check( "$case: shelves are listed as they are decided", $told(), $named() );
			$check( "$case: nobody else is told of the rest", array_values( array_diff( array_keys( array_filter( $rows, static fn( $row ) => 'private' === $row->visibility ) ), $private[ $account ], array( 14 ) ) ), array_keys( Free_Library_Own_Works::untold( $account ) ) );
			$check( "$case: a refusal there says that nothing is there", array(), array_diff( array_keys( Free_Library_Own_Works::untold( $account ) ), $ids( static fn( $row ) => Free_Library_Policy_Service::conceals_item( $row ), $rows ) ) );

			if ( $account < 1 ) {
				$check( "$case: a stranger has no heap of their own", $listed(), $listed( array( 'whose' => 'mine' ) ) );
				continue;
			}
			$heaps = array_map( static fn( $whose ) => $listed( array( 'whose' => $whose ) ), Free_Library_Own_Works::WHOSE );
			$check( "$case: the three heaps make up the whole", $listed(), $is( array_merge( ...$heaps ) ) );
			$check( "$case: and nothing is in two of them", count( $listed() ), array_sum( array_map( 'count', $heaps ) ) );
			$check( "$case: one's own", array_values( array_diff( $owned[ $account ], $drafts ) ), array_values( array_diff( $heaps[0], array( 14 ) ) ) );
			$check( "$case: what is everybody's is not private", array(), array_filter( $heaps[2], static fn( $id ) => 'private' === $rows[ $id ]->visibility ) );

			$GLOBALS['now'] = ADMIN === $account ? EDITOR : ADMIN;
			$asked          = $decided( 'decide_item_metadata_view', $account );
			$GLOBALS['now'] = $account;
			$check( "$case: the same when somebody else asks for the account", $view, $asked );
			$staffed = in_array( $account, $staff, true );
			$check( "$case: nobody changes what another keeps", array(), array_values( array_intersect( $ids( static fn( $row ) => free_library_user_can_edit_item( $row ), $rows ), array_diff( array_keys( $rows ), $everybody, $owned[ $account ], array( 14 ) ) ) ) );
			$check( "$case: nor shares it", array(), array_values( array_intersect( $ids( static fn( $row ) => free_library_user_can_share_item( $row ), $rows ), array_diff( array_keys( $rows ), $everybody, $owned[ $account ], array( 14 ) ) ) ) );
			$check( "$case: nor gives out a secret link to it", array(), array_values( array_intersect( $ids( static fn( $row ) => free_library_user_can_issue_item_secret_link( $row ), $rows ), array_diff( array_keys( $rows ), $everybody, $owned[ $account ], array( 14 ) ) ) ) );
			$check( "$case: owners change their own", array(), array_values( array_diff( $owned[ $account ], $ids( static fn( $row ) => free_library_user_can_edit_item( $row ), $rows ) ) ) );
			$check( "$case: librarians change what is everybody's", $staffed, in_array( 16, $ids( static fn( $row ) => free_library_user_can_edit_item( $row ), $rows ), true ) && in_array( 1, $ids( static fn( $row ) => free_library_user_can_edit_item( $row ), $rows ), true ) );
			$check( "$case: a shelf is looked after by its owner, or by the staff where it is nobody's own", $is( array_merge( array_keys( array_filter( $shelves, static fn( $row ) => (int) $row->author_id === $account && (int) $row->bp_group_id < 1 ) ), $staffed ? array( 3, 5, 6 ) : array() ) ), $ids( static fn( $row ) => (bool) free_library_user_can_manage_collection( $row ), $shelves ) );
		}
	}
}

$people     = static fn( array $sql ): array => array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT a.id FROM wp_free_library_authors a WHERE {$sql['sql']} ORDER BY a.id", $sql['query_params'] ) ) );
$categories = static fn(): array => array_column( array_map( static fn( $term ) => (array) $term, ( new Free_Library_Taxonomy_Service() )->get_public_terms_result( 'content_category' )['terms'] ), 'name' );
foreach ( $staff as $account ) {
	$GLOBALS['now'] = $account;
	$check( "account $account: the staff is told of people on what is everybody's, on what it sees, and on nothing at all", $is( array_merge( $everybody, $private[ $account ], array( 14, 99 ) ) ), $people( Free_Library_Policy_Service::told_authors_sql( 'a' ) ) );
	$check( "account $account: one at a time", array( true, false, true ), array( Free_Library_Policy_Service::tells_of_author( 1 ), Free_Library_Policy_Service::tells_of_author( 3 ), Free_Library_Policy_Service::tells_of_author( 99 ) ) );
	$check( "account $account: a person on hidden works only is named by nobody", array( 3, 100 ), Free_Library_Policy_Service::untold_authors( array( 1, 3, 99, 100 ), 0 ) );
	$check( "account $account: nor is a category of hidden works, while an empty one stays", array( 'Above', 'Between', 'Empty', 'Open' ), $is( $categories() ) );
}
$GLOBALS['now'] = BEN;
$check( 'members find the people of their works, and of the parts of these', array( 1, 2, 4, 5, 6, 7, 15, 16 ), $people( Free_Library_Policy_Service::authors_sql( 'a' ) ) );
$check( 'and the categories', true, in_array( 'Secrets', $categories(), true ) );
$check( 'also by number', array( 3 ), Free_Library_Policy_Service::untold_authors( array( 1, 3, 4 ), 0 ) );
$GLOBALS['now'] = CLEO;
$check( 'others do not', array( false, array( 25 ) ), array( in_array( 'Secrets', $categories(), true ), ( new Free_Library_Taxonomy_Service() )->untold_categories( array( 25, 26, 28 ), 0 ) ) );

// A card says who sees a private work.
$who = static function ( int $account ) use ( $rows ): array {
	$GLOBALS['now'] = $account;
	return array_map( static fn( array $of ): string => $of['mine'] ? 'mine, ' . $of['people'] . ( $of['link'] ? ', link' : '' ) : 'from ' . $of['from'], (array) Free_Library_Own_Works::kept( $rows, $account ) );
};
$mine = $who( ANN );
$check( 'the owner reads with how many a work is shared, and whether a link opens it', array( 'mine, 0, link', 'mine, 1', 'mine, 2', 'mine, 1', 'mine, 1', 'mine, 0', 'mine, 0', 'mine, 1' ), array( $mine[3], $mine[4], $mine[5], $mine[7], $mine[8], $mine[9], $mine[11], $mine[15] ) );
$check( 'others read from whom it is', array( 'from Account 3', 'mine, 0, link' ), array( $who( BEN )[4], $who( BEN )[6] ) );
$check( 'what is everybody\'s or nobody\'s says nothing', array(), array_intersect_key( $mine, array_flip( array( 1, 2, 14, 16, 19 ) ) ) );
$check( 'and a stranger is told nothing', array(), $who( 0 ) );
$wpdb->fault = 'share_links';
$check( 'without an answer it is not called private to one', null, Free_Library_Own_Works::kept( $rows, ANN ) );
$wpdb->fault    = '';
$GLOBALS['now'] = CLEO;

// What comes with a shelf that somebody lent.
$check( 'their works on it, and nobody else\'s', array( array( 5, 12 ), array(), array() ), array_map( array( Free_Library_Own_Works::class, 'on_lent_shelves' ), array( BEN, ANN, 0 ) ) );
$wpdb->fault = 'shared_access';
$check( 'nothing is not said when nobody knows', null, Free_Library_Own_Works::on_lent_shelves( BEN ) );
$wpdb->fault = '';

// An account with a limit keeps its own books and what was lent to it.
Free_Library_Account_Reach::set( CLEO, array( 'collections' => array(), 'categories' => array() ) );
$check( 'a limit is for what is everybody\'s', array_values( array_diff( $private[ CLEO ], $drafts ) ), array_values( array_filter( $listed(), static fn( $id ) => 'private' === $rows[ $id ]->visibility ) ) );
$check( 'also in the single decision', $private[ CLEO ], array_values( array_filter( $decided( 'decide_item_metadata_view' ), static fn( $id ) => 'private' === $rows[ $id ]->visibility ) ) );
Free_Library_Account_Reach::set( CLEO, null );

// A secret link still opens what it was made for.
$rows[3]->sharing_token = 'a-secret-that-is-long-enough';
$GLOBALS['now']         = 0;
$check( 'a secret link opens the work to a stranger', array( true, false ), array( Free_Library_Policy_Service::decide_item_metadata_view( $rows[3], 'a-secret-that-is-long-enough' )['allowed'], Free_Library_Policy_Service::decide_item_metadata_view( $rows[3], 'another-secret-that-is-long' )['allowed'] ) );
$rows[3]->sharing_token = null;

// Taking a book back.
$wpdb->exec( "DELETE FROM wp_free_library_shared_access WHERE entity_type = 'collection' AND entity_id = 1 AND user_id = 4" );
$GLOBALS['now'] = BEN;
$check( 'what is not lent any more is gone', array( 4, 6, 7, 8, 15 ), array_values( array_filter( $decided( 'decide_item_metadata_view' ), static fn( $id ) => 'private' === $rows[ $id ]->visibility ) ) );

// Without an answer nothing opens, and nothing passes for empty.
$wpdb->fault = 'shared_access';
$answer      = Free_Library_Policy_Service::decide_item_metadata_view( $rows[4] );
$check( 'without an answer of the database nothing opens', false, $answer['allowed'] );
$thrown = false;
try {
	Free_Library_Own_Works::untold( BEN );
} catch ( RuntimeException $error ) {
	$thrown = true;
}
$check( 'and what is hidden is not taken for told', true, $thrown );
$wpdb->fault = '';

// A second book of a title does not tell of the first.
$check( 'the address of a private work says nothing of its title', array( 1, 'the-title' ), array( preg_match( '/^work-[0-9a-f]{12}$/D', Free_Library_Own_Works::address( 'the-title', 'private', 'work' ) ), Free_Library_Own_Works::address( 'the-title', 'public', 'work' ) ) );

// Whoever was lent a work reads it; nobody but its owner writes to it, and a librarian who tries another number learns nothing.
$says = static function ( int $account, int $id ): string {
	$GLOBALS['now'] = $account;
	$said           = free_library_assert_item_library_writable( $id );
	return is_wp_error( $said ) ? $said->get_error_code() . ' ' . $said->get_error_data()['status'] : 'yes';
};
$check( 'the owner, whom it was lent to, a librarian, an administrator', array( 'yes', 'rest_forbidden 403', 'rest_item_not_found 404', 'rest_item_not_found 404', 'rest_item_not_found 404' ), array( $says( ANN, 4 ), $says( BEN, 4 ), $says( EDITOR, 4 ), $says( ADMIN, 4 ), $says( EDITOR, 999 ) ) );
$short = static function ( int $account, int $id ): string {
	$GLOBALS['now'] = $account;
	$said           = free_library_assert_item_library_writable( (object) array( 'id' => $id, 'title' => 'As a deletion reads it' ) );
	return is_wp_error( $said ) ? $said->get_error_code() . ' ' . $said->get_error_data()['status'] : 'yes';
};
$check( 'the same with a row that does not say whose the work is', array( 'yes', 'rest_forbidden 403', 'rest_item_not_found 404', 'yes', 'yes', 'rest_item_not_found 404' ), array( $short( ANN, 4 ), $short( BEN, 4 ), $short( EDITOR, 4 ), $short( EDITOR, 16 ), $short( ADMIN, 1 ), $short( EDITOR, 999 ) ) );
$check( 'what is everybody\'s stays with the staff', array( 'yes', 'yes' ), array( $says( EDITOR, 16 ), $says( ADMIN, 1 ) ) );
$check( 'a librarian puts on a shelf what everybody sees and what is theirs, and nothing that somebody keeps', array( true, true, false, false ), array_map( static fn( int $id ): bool => free_library_user_can_attach_item_to_collection( $id, 3, EDITOR ), array( 1, 13, 3, 4 ) ) );
$check( 'a row that was read without its owner is kept from everybody', array( true, false ), array( Free_Library_Own_Works::is_anothers( (object) array( 'id' => 1, 'visibility' => 'public' ), ANN ), Free_Library_Own_Works::is_anothers( null, ANN ) ) );

// With the switch off a library is what it was.
unset( $GLOBALS['options']['free_library_own_works'] );
$check( 'addresses too', 'the-title', Free_Library_Own_Works::address( 'the-title', 'private', 'work' ) );
foreach ( $staff as $account ) {
	$GLOBALS['now'] = $account;
	$check( "account $account: without the switch the staff sees everything", array_keys( $rows ), $decided( 'decide_item_metadata_view' ) );
	$check( "account $account: and every shelf", array_keys( $shelves ), $named() );
	$check( "account $account: and is told of everybody", array( null, array(), array() ), array( Free_Library_Policy_Service::told_authors_sql( 'a' ), Free_Library_Policy_Service::untold_authors( array( 3, 100 ), 0 ), Free_Library_Own_Works::untold( $account ) ) );
}

fwrite( STDOUT, "own works: {$count} checks passed\n" );

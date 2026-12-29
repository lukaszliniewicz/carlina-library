<?php
/**
 * What a limited account sees (ADR-0220), asked of real rows in every combination.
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
$roles              = array( 2 => 'editor', 3 => 'subscriber', 4 => 'subscriber', 5 => 'subscriber', 6 => 'subscriber', 7 => 'contributor' );
function get_option( $name, $fallback = false ) { return $GLOBALS['options'][ $name ] ?? $fallback; }
function get_current_user_id() { return $GLOBALS['now']; }
function is_user_logged_in() { return $GLOBALS['now'] > 0; }
function get_userdata( $user ) { return isset( $GLOBALS['roles'][ $user ] ) ? (object) array( 'ID' => $user ) : false; }
function user_can( $user, $power ) { return 'editor' === ( $GLOBALS['roles'][ is_object( $user ) ? $user->ID : $user ] ?? '' ) && 'edit_others_posts' === $power; }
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
final class Reach_Test_DB {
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

$wpdb  = new Reach_Test_DB();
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
	CREATE TABLE wp_free_library_item_author_relationships (item_id INT, author_id INT);
	INSERT INTO wp_free_library_terms (term_id, name) VALUES (25, 'Children'), (26, 'Law'), (28, 'Empty');
	INSERT INTO wp_free_library_terms (term_id, name, parent) VALUES (27, 'Picture books', 25);
	INSERT INTO wp_free_library_terms (term_id, taxonomy, name, is_subsidiary) VALUES (1, 'type', 'Book', 0), (2, 'type', 'Chapter', 1);
	INSERT INTO wp_free_library_collections (id, title, parent_id, visibility) VALUES (1, 'Family', 0, 'public'), (2, 'Office', 0, 'public'), (3, 'Chosen quietly', 0, 'private'), (4, 'Bedtime', 1, 'public'), (5, 'Beneath the office', 2, 'public'), (6, 'Given', 0, 'private'), (7, 'Kept private', 1, 'private'), (8, 'Round', 9, 'public'), (9, 'And round', 8, 'public');
	INSERT INTO wp_free_library_collections (id, title, visibility, author_id) VALUES (10, 'Shelf of a member', 'private', 7), (11, 'Shelf of the account', 'private', 3);"
);
// Each work, and why the limited account sees it or not.
$works = array(
	1  => array( 'on a chosen shelf', '1' ),
	2  => array( 'on a shelf beneath a chosen one', '4' ),
	3  => array( 'in a category beneath a chosen one', '', 27 ),
	4  => array( 'chosen by nobody', '2,5', 26 ),
	5  => array( 'given to the account', '2' ),
	6  => array( 'on a shelf given to the account', '6' ),
	7  => array( 'open to everybody', '2', 26, 'access_level' => 'public' ),
	8  => array( 'open to everybody, its files for members', '2', 26, 'access_level' => 'public_view_private_access' ),
	9  => array( 'for members, whatever the catalogue is', '', 26, 'access_level' => 'members_only' ),
	10 => array( 'private, though on a chosen shelf', '1', 25, 'visibility' => 'private' ),
	11 => array( 'part of a work within reach', '', 0, 'parent_id' => 1 ),
	12 => array( 'chosen part of a work out of reach', '', 25, 'parent_id' => 4 ),
	13 => array( 'own work of another account', '', 0, 'author_id' => 7 ),
	14 => array( 'private, given to the account', '', 0, 'visibility' => 'private' ),
	15 => array( 'on a private shelf that was chosen', '3' ),
	16 => array( 'part of a work out of reach', '', 0, 'parent_id' => 4 ),
	17 => array( 'part of a part of a work within reach', '', 0, 'parent_id' => 11 ),
	18 => array( 'part of a part of a part', '', 0, 'parent_id' => 17 ),
	19 => array( 'on shelves that members shared, one of them the account itself', '10,11', 26 ),
);
foreach ( $works as $id => $work ) {
	$fields = array_filter( $work, 'is_string', ARRAY_FILTER_USE_KEY ) + array( 'id' => $id, 'title' => $work[0], 'slug' => "work-$id" );
	$wpdb->exec( 'INSERT INTO wp_free_library_items (' . implode( ',', array_keys( $fields ) ) . ") VALUES ('" . implode( "','", $fields ) . "')" );
	foreach ( array_filter( explode( ',', $work[1] ) ) as $shelf ) {
		$wpdb->exec( "INSERT INTO wp_free_library_collection_relationships VALUES ($shelf, $id)" );
	}
	$wpdb->exec( 'INSERT INTO wp_free_library_term_relationships VALUES (' . $id . ', ' . ( isset( $fields['parent_id'] ) ? 2 : 1 ) . ')' . ( empty( $work[2] ) ? '' : ", ($id, {$work[2]})" ) );
	$wpdb->exec( "INSERT INTO wp_free_library_authors VALUES ($id, 'Author of $id'); INSERT INTO wp_free_library_item_author_relationships VALUES ($id, $id)" );
}
$wpdb->exec( "INSERT INTO wp_free_library_shared_access VALUES ('item', 5, 3), ('item', 14, 3), ('collection', 6, 3), ('collection', 10, 3), ('collection', 11, 3)" );

$reach = array( 'collections' => array( 1, 3 ), 'categories' => array( 25 ) );
$none  = array( 'collections' => array(), 'categories' => array() );
$check( 'an account sees everything until it is limited', null, Free_Library_Account_Reach::of( 3 ) );
$check( 'a limit is kept', true, Free_Library_Account_Reach::set( 3, $reach ) );
$check( 'a limit to nothing is a limit', true, Free_Library_Account_Reach::set( 5, $none ) && $none === Free_Library_Account_Reach::of( 5 ) );
Free_Library_Account_Reach::set( 7, $none );
Free_Library_Account_Reach::set( 2, $none );
foreach ( array( 'text', array(), array( 'collections' => array( 1 ) ), array( 'collections' => array( '1' ), 'categories' => array() ), array( 'collections' => array( 0 ), 'categories' => array() ), array( 'collections' => array( 1 ), 'categories' => array(), 'more' => 1 ), array( 'collections' => array( 5 => 1 ), 'categories' => array() ), array( 'collections' => range( 1, 501 ), 'categories' => array() ), null ) as $broken ) {
	$GLOBALS['meta'][6][ Free_Library_Account_Reach::KEY ] = array( $broken );
	$check( 'what cannot be understood opens nothing', $none, Free_Library_Account_Reach::of( 6 ) );
}
$GLOBALS['meta'][6][ Free_Library_Account_Reach::KEY ] = array( $reach, $reach );
$check( 'nor do two answers', $none, Free_Library_Account_Reach::of( 6 ) );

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
$decided = static fn( string $what, ?int $for = null ): array => array_keys( array_filter( $rows, static fn( $row ) => Free_Library_Policy_Service::$what( $row, '', $for )['allowed'] ) );
$named   = static function () use ( $wpdb ): array {
	$parts = Free_Library_Policy_Service::begin_collection_discovery()->initial_predicates();
	$where = array() === $parts['where'] ? '1 = 1' : implode( ' AND ', $parts['where'] );
	return array_map( 'intval', $wpdb->get_col( array() === $parts['query_params'] ? "SELECT c.id FROM wp_free_library_collections c WHERE {$where} ORDER BY c.id" : $wpdb->prepare( "SELECT c.id FROM wp_free_library_collections c WHERE {$where} ORDER BY c.id", $parts['query_params'] ) ) );
};
$told    = static fn(): array => array_keys( array_filter( $shelves, static fn( $row ) => Free_Library_Policy_Service::decide_collection_metadata_view( $row )['allowed'] ) );

// Every account with every setting: the lists and the single decisions agree, and a limit opens nothing.
foreach ( array( 'public', 'members_only' ) as $catalogue ) {
	foreach ( array( 'public', 'members_only' ) as $files ) {
		$GLOBALS['options'] = array( 'free_library_catalogue_visibility' => $catalogue, 'free_library_access_visibility' => $files );
		foreach ( array( 0, 2, 3, 4, 5, 6, 7 ) as $account ) {
			$GLOBALS['now'] = $account;
			$case           = "account $account, catalogue $catalogue, files $files";
			$view           = $decided( 'decide_item_metadata_view' );
			$load           = $decided( 'decide_item_content_download' );
			$check( "$case: the list shows what the decision allows", $view, $listed() );
			$check( "$case: the list of files too", $load, array_values( array_intersect( $listed( array( 'downloadable' => true ) ), $load ) ) );
			$check( "$case: and lists no file that is refused", array(), array_diff( $listed( array( 'downloadable' => true ) ), $load ) );
			$check( "$case: a file never opens without its work", array(), array_diff( $load, $view ) );
			$check( "$case: shelves are listed as they are decided", $told(), $named() );
			if ( $account > 0 ) {
				$check( "$case: the same when somebody else asks for the account", $view, $decided( 'decide_item_metadata_view', $account ) );
				$kept = $GLOBALS['meta'][ $account ] ?? array();
				unset( $GLOBALS['meta'][ $account ] );
				$check( "$case: a limit opens no work", array(), array_diff( $view, $listed() ) );
				$check( "$case: nor a file", array(), array_diff( $load, $decided( 'decide_item_content_download' ) ) );
				$check( "$case: nor the name of a shelf", array(), array_diff( $told(), $named() ) );
				$GLOBALS['meta'][ $account ] = $kept;
				$GLOBALS['now']              = 0;
				$check( "$case: what a stranger sees is not taken away", array(), array_diff( $listed(), $view ) );
				$check( "$case: nor what a stranger downloads", array(), array_diff( $decided( 'decide_item_content_download' ), $load ) );
			}
		}
	}
}

$GLOBALS['options'] = array( 'free_library_catalogue_visibility' => 'members_only', 'free_library_access_visibility' => 'members_only' );
$GLOBALS['now']     = 4;
$check( 'without a limit a member sees all that is not private', array( 1, 2, 3, 4, 5, 6, 7, 8, 9, 11, 12, 13, 15, 16, 17, 18, 19 ), $listed() );
$check( 'and all authors of these and of their direct parts, also in a catalogue for members', 15, count( $wpdb->get_col( ( static fn( $sql ) => $wpdb->prepare( "SELECT a.id FROM wp_free_library_authors a WHERE {$sql['sql']}", $sql['query_params'] ) )( Free_Library_Policy_Service::authors_sql( 'a' ) ) ) ) );
$GLOBALS['now'] = 2;
$check( 'an editor has no limit', 19, count( $listed() ) );
$check( 'also with one that was kept from before', false, Free_Library_Account_Reach::is_limited() );
$GLOBALS['now'] = 3;
$check( 'the limited account sees what was chosen, what lies beneath, what was given and what is open', array( 1, 2, 3, 5, 6, 7, 8, 11, 12, 14, 15, 17, 18 ), $listed() );
$check( 'files only of what is within reach, or open', array( 1, 2, 3, 5, 6, 7, 11, 12, 14, 15, 17, 18 ), $decided( 'decide_item_content_download' ) );
$check( 'it reads the names of its shelves, and of no private one that was chosen for it', array( 1, 4, 6, 10, 11 ), array_values( array_diff( $named(), array( 2 ) ) ) );
$check( 'and of a shelf that holds a work open to everybody', true, in_array( 2, $named(), true ) );
$check( 'authors are those of its works', array( 1, 2, 3, 5, 6, 7, 8, 11, 14, 15 ), array_map( 'intval', $wpdb->get_col( ( static fn( $sql ) => $wpdb->prepare( "SELECT a.id FROM wp_free_library_authors a WHERE {$sql['sql']} ORDER BY a.id", $sql['query_params'] ) )( Free_Library_Policy_Service::authors_sql( 'a' ) ) ) ) );
$works_of = static function ( array $only = array() ) use ( $wpdb ): array {
	$sql  = Free_Library_Policy_Service::author_works_sql( $only );
	$rows = $wpdb->get_results( $wpdb->prepare( $sql['sql'], $sql['query_params'] ) );
	$told = array();
	foreach ( $rows as $row ) {
		$told[ (int) $row->author_id ] = (int) $row->works;
	}
	ksort( $told );
	return $told;
};
$check( 'works are counted for just these authors', array( 1, 2, 3, 5, 6, 7, 8, 11, 14, 15 ), array_keys( $works_of() ) );
$check( 'one each, however often they stand on it', array( 1 ), array_values( array_unique( $works_of() ) ) );
$check( 'and only for the people of one page', array( 2 => 1, 3 => 1 ), $works_of( array( 2, 3, 4 ) ) );
$wpdb->exec( 'INSERT INTO wp_free_library_item_author_relationships (item_id, author_id) VALUES (4, 1), (2, 1), (2, 1)' );
$check( 'a work out of reach is not counted, and one with two credits once', array( 1 => 2 ), $works_of( array( 1 ) ) );
$wpdb->exec( 'DELETE FROM wp_free_library_item_author_relationships WHERE author_id = 1 AND item_id IN (2, 4)' );
$check( 'a shelf that is not told of is asked for as if it were not there', array( 1, 6 ), Free_Library_Account_Reach::told( array( 1, 3, 5, 6, 99 ) ) );
$check( 'also when none of them is told of', array( 0 ), Free_Library_Account_Reach::told( array( 5 ) ) );
$check( 'authors out of reach are not there when named by number, unless they stand on the work', array( array( 4, 99 ), array( 99 ) ), array( Free_Library_Policy_Service::untold_authors( array( 1, 4, 99 ), 0 ), Free_Library_Policy_Service::untold_authors( array( 1, 4, 99 ), 4 ) ) );
$wpdb->exec( "INSERT INTO wp_free_library_items (id, title, slug, status, visibility, author_id) VALUES (30, 'Own draft', 'own-draft', 'draft', 'private', 3); INSERT INTO wp_free_library_authors VALUES (30, 'Author of 30'); INSERT INTO wp_free_library_item_author_relationships VALUES (30, 30)" );
$check( 'a part may name whoever stands on the whole, if the account sees that', array( array( 99 ), array( 4, 99 ) ), array( Free_Library_Policy_Service::untold_authors( array( 30, 99 ), 0, 30 ), Free_Library_Policy_Service::untold_authors( array( 4, 99 ), 0, 4 ) ) );
$wpdb->exec( "UPDATE wp_free_library_items SET visibility = 'private' WHERE id = 4" );
$check( 'a work made private while it is asked for does not open by that', false, Free_Library_Policy_Service::decide_item_metadata_view( $rows[4] )['allowed'] );
$wpdb->exec( "UPDATE wp_free_library_items SET visibility = 'public' WHERE id = 4" );
$check( 'nor are categories', array( array( 28 ), array() ), array( ( new Free_Library_Taxonomy_Service() )->untold_categories( array( 1, 25, 26, 28 ), 0 ), ( new Free_Library_Taxonomy_Service() )->untold_categories( array( 1, 25, 26 ), 4 ) ) );
$attaches = static fn( int $item ): bool => free_library_user_can_attach_item_to_collection( $rows[ $item ], 11, 3 );
$check( 'the account puts on a shelf of its own what it sees, and nothing else', array( true, true, false, false ), array( $attaches( 1 ), $attaches( 7 ), $attaches( 4 ), $attaches( 19 ) ) );
$check( 'a refusal is hidden for what it does not see', array( false, true ), array( Free_Library_Policy_Service::conceals_item( $rows[1] ), Free_Library_Policy_Service::conceals_item( $rows[4] ) ) );
$check( 'one author at a time', array( true, false ), array( Free_Library_Policy_Service::finds_author( 1 ), Free_Library_Policy_Service::finds_author( 4 ) ) );
$terms = static fn(): array => array_column( array_map( static fn( $term ) => (array) $term, ( new Free_Library_Taxonomy_Service() )->get_public_terms_result( 'content_category' )['terms'] ), 'item_count', 'name' );
$check( 'categories: its own, also empty ones, and those of its works, with its numbers', array( 'Children', 'Law', 'Picture books' ), array_keys( $terms() ) );
$wpdb->exec( 'DELETE FROM wp_free_library_term_relationships WHERE item_id IN (7, 8) AND term_id = 26' );
$check( 'a category of hidden works only is not named', array( 'Children', 'Picture books' ), array_keys( $terms() ) );
$GLOBALS['now'] = 2;
$check( 'whoever writes for a limited account is not asked in its place', array( null, null ), array( Free_Library_Policy_Service::untold_authors( array( 1 ), 0, 0, 3 ), Free_Library_Policy_Service::untold_categories( array( 25 ), 0, 3 ) ) );
$GLOBALS['now'] = 4;
$check( 'others name, attach and ask for what they like', array( array(), array(), true, false, array( 5, 99 ) ), array( Free_Library_Policy_Service::untold_authors( array( 4, 99 ), 0 ), ( new Free_Library_Taxonomy_Service() )->untold_categories( array( 28 ), 0 ), free_library_user_can_attach_item_to_collection( $rows[4], 11, 4 ), Free_Library_Policy_Service::conceals_item( $rows[10] ), Free_Library_Account_Reach::told( array( 5, 99 ) ) ) );
$check( 'while others read it', array( 'Children', 'Empty', 'Law', 'Picture books' ), array_keys( $terms() ) );

$GLOBALS['now'] = 3;
Free_Library_Account_Reach::set( 3, array( 'collections' => array( 8 ), 'categories' => array() ) );
$check( 'shelves that hold each other are followed once', array( 8, 9 ), Free_Library_Account_Reach::chosen( 3, 'collections' ) );
Free_Library_Account_Reach::set( 3, array( 'collections' => array( 99 ), 'categories' => array( 26, 1 ) ) );
$check( 'a shelf that is gone opens nothing', false, in_array( 1, $listed(), true ) );
$check( 'and is told as gone', 'free_library_reach_gone', Free_Library_Account_Reach::checked( array( 'collections' => array( 99 ), 'categories' => array() ) )->get_error_code() );
$check( 'a type is no category', 'free_library_reach_gone', Free_Library_Account_Reach::checked( array( 'collections' => array(), 'categories' => array( 1 ) ) )->get_error_code() );
$check( 'a wrong form is refused', 'free_library_reach_invalid', Free_Library_Account_Reach::checked( array( 'collections' => 'all' ) )->get_error_code() );
$check( 'a choice comes back in order and once', $reach, Free_Library_Account_Reach::checked( array( 'collections' => array( 3, 1, 3 ), 'categories' => array( 25 ) ) ) );
$check( 'names are for whoever looks after the accounts', array( 'collections' => array( 1 => 'Family', 3 => 'Chosen quietly' ), 'categories' => array( 25 => 'Children' ) ), Free_Library_Account_Reach::names( $reach ) );

Free_Library_Account_Reach::set( 3, $reach );
$wpdb->fault = 'SELECT 1 FROM `wp_free_library_items` i WHERE i.id';
$answer      = Free_Library_Policy_Service::decide_item_metadata_view( $rows[1] );
$check( 'without an answer of the database nothing opens', array( false, 'legacy_item_metadata_unavailable' ), array( $answer['allowed'], $answer['reason']['code'] ) );
foreach ( array( 'what lies beneath a shelf' => 'SELECT id FROM `wp_free_library_collections`', 'what was given' => 'SELECT c.id, c.author_id' ) as $what => $fault ) {
	Free_Library_Account_Reach::set( 3, $reach );
	$wpdb->fault = $fault;
	$answer      = Free_Library_Policy_Service::decide_item_metadata_view( $rows[4] );
	$check( "that {$what} could not be read is said, not taken for a no", 'legacy_item_metadata_unavailable', $answer['reason']['code'] );
	$wpdb->fault = '';
	$check( 'and is asked again', array( 'legacy_item_metadata_denied', true ), array( Free_Library_Policy_Service::decide_item_metadata_view( $rows[4] )['reason']['code'], Free_Library_Policy_Service::decide_item_metadata_view( $rows[1] )['allowed'] ) );
}
// What cannot be read is an error, and never an empty list.
Free_Library_Account_Reach::set( 3, $reach );
$wpdb->fault = 'SELECT id FROM `wp_free_library_collections`';
$check(
	'a list says that it could not be asked for',
	array( false, false, null, null, true ),
	array(
		Free_Library_Policy_Service::begin_catalogue_discovery( array() )->is_valid(),
		Free_Library_Policy_Service::begin_collection_discovery()->is_valid(),
		Free_Library_Account_Reach::told( array( 1 ) ),
		Free_Library_Account_Reach::names_collection( 2, 3 ),
		( new Free_Library_Taxonomy_Service() )->get_public_terms_result( 'content_category' )['query_failed'],
	)
);
$check( 'and finds nothing for whoever does not ask', true, in_array( '0 = 1', Free_Library_Policy_Service::begin_catalogue_discovery( array() )->initial_predicates()['where'], true ) );
$wpdb->fault = '';
$check( 'and is asked for again', array( true, true, array( 1 ) ), array( Free_Library_Policy_Service::begin_catalogue_discovery( array() )->is_valid(), Free_Library_Policy_Service::begin_collection_discovery()->is_valid(), Free_Library_Account_Reach::told( array( 1 ) ) ) );

// Parts of parts, and shelves on shelves, further down than anybody needs.
foreach ( array( 101 => 18, 102 => 101, 103 => 102, 104 => 103, 105 => 104 ) as $id => $whole ) {
	$wpdb->exec( "INSERT INTO wp_free_library_items (id, parent_id, title, slug) VALUES ($id, $whole, 'Level', 'level-$id')" );
}
$check( 'a work is followed over eight levels', array( 101, 102, 103, 104 ), array_values( array_filter( $listed(), static fn( $id ) => $id > 100 ) ) );
for ( $id = 201; $id <= 240; $id++ ) {
	$wpdb->exec( "INSERT INTO wp_free_library_collections (id, title, visibility, parent_id, author_id) VALUES ($id, 'Deep', 'public', " . ( 201 === $id ? 1 : $id - 1 ) . ', 2)' );
}
Free_Library_Account_Reach::set( 3, $reach );
$check( 'and shelves as far as they go', true, in_array( 240, (array) Free_Library_Account_Reach::chosen( 3, 'collections' ), true ) );

// In an open catalogue, what is kept for members counts for its category too.
$GLOBALS['options']['free_library_catalogue_visibility'] = 'public';
$wpdb->exec( "INSERT INTO wp_free_library_terms (term_id, taxonomy, name) VALUES (40, 'content_category', 'Kept for members')" );
$wpdb->exec( 'INSERT INTO wp_free_library_term_relationships VALUES (9, 40)' );
$check( 'a category of what is out of reach is not named', false, array_key_exists( 'Kept for members', $terms() ) );
$wpdb->exec( 'INSERT INTO wp_free_library_collection_relationships VALUES (1, 9)' );
$check( 'one of what is within reach is, with its number', '1', (string) ( $terms()['Kept for members'] ?? '' ) );
$GLOBALS['options']['free_library_catalogue_visibility'] = 'members_only';
$wpdb->fault = 'FROM `wp_free_library_authors` a';
$check( 'without an answer nobody is called unknown, so that nothing is taken off a work', null, Free_Library_Policy_Service::untold_authors( array( 1 ), 0 ) );
$wpdb->fault = 'FROM `wp_free_library_terms` t WHERE';
$check( 'nor a category', null, Free_Library_Policy_Service::untold_categories( array( 25 ), 0 ) );
$wpdb->fault = 'FROM `wp_free_library_collections`';
$check( 'nor is a choice kept unseen', 'free_library_reach_unavailable', Free_Library_Account_Reach::checked( $reach )->get_error_code() );
$wpdb->fault = '';
$check( 'a limit can be taken away', true, Free_Library_Account_Reach::set( 3, null ) && null === Free_Library_Account_Reach::of( 3 ) );

// Author facet over real facts: the read service runs on the same SQLite fixture.
require_once $rules . 'services/class-free-library-item-read-service.php';
$wpdb->exec( 'CREATE TABLE wp_free_library_author_aliases (author_id INT, alias_name TEXT)' );
$facet_authors = array(
	101 => 'Ada Lovelace',
	102 => 'Alan Turing',
	103 => 'Grace Hopper',
	104 => 'Edsger Dijkstra',
	105 => 'Barbara Liskov',
	106 => 'Donald Knuth',
	107 => 'Ken Thompson',
	108 => 'Dennis Ritchie',
	109 => 'Bjarne Stroustrup',
	110 => 'Guido van Rossum',
	111 => 'James Gosling',
	112 => 'Linus Torvalds',
	113 => 'Margaret Hamilton',
	114 => 'Frances Allen',
	115 => 'Sophie Wilson',
	116 => 'Alex Example',
	117 => 'Alex Example',
	118 => 'Hidden Chosen',
	119 => 'Chosen Unrelated',
	120 => 'Secret Author',
	121 => 'Visible Chosen',
);
foreach ( $facet_authors as $author_id => $author_name ) {
	$wpdb->exec( "INSERT INTO wp_free_library_authors VALUES ({$author_id}, '{$author_name}')" );
}
$wpdb->exec( "INSERT INTO wp_free_library_author_aliases VALUES (108, 'Mixed%_Case')" );
$facet_items = array(
	1001 => array( 101 ),
	1002 => array( 101 ),
	1003 => array( 101 ),
	1004 => array( 101 ),
	1005 => array( 102, 102 ),
	1006 => array( 102 ),
	1007 => array( 102 ),
	1008 => array( 103 ),
	1009 => array( 103 ),
	1010 => array( 104 ),
	1011 => array( 104 ),
	1012 => array( 105 ),
	1013 => array( 105 ),
	1014 => array( 106 ),
	1015 => array( 107 ),
	1016 => array( 108 ),
	1017 => array( 109 ),
	1018 => array( 110 ),
	1019 => array( 111 ),
	1020 => array( 112 ),
	1021 => array( 113 ),
	1022 => array( 114 ),
	1023 => array( 115 ),
	1024 => array( 116 ),
	1025 => array( 117 ),
	1100 => array( 119 ),
	1101 => array( 120 ),
	1102 => array( 121 ),
);
foreach ( $facet_items as $item_id => $credits ) {
	$access_level = 1101 === $item_id ? 'default' : 'public';
	$wpdb->exec( "INSERT INTO wp_free_library_items (id, title, slug, status, visibility, access_level, is_unlisted, author_id) VALUES ({$item_id}, 'Facet work {$item_id}', 'facet-work-{$item_id}', 'publish', 'public', '{$access_level}', 0, 2)" );
	$wpdb->exec( "INSERT INTO wp_free_library_term_relationships VALUES ({$item_id}, 1)" );
	foreach ( $credits as $author_id ) {
		$wpdb->exec( "INSERT INTO wp_free_library_item_author_relationships VALUES ({$item_id}, {$author_id})" );
	}
}
$facet_reader    = new Free_Library_Item_Read_Service();
$facet_build     = new ReflectionMethod( Free_Library_Item_Read_Service::class, 'build_catalogue_query' );
$facet_author    = new ReflectionMethod( Free_Library_Item_Read_Service::class, 'run_author_facet' );
$facet_build->setAccessible( true );
$facet_author->setAccessible( true );
$facet_query = static function ( array $params ) use ( $facet_reader, $facet_build, $facet_author ): array|WP_Error {
	$facet_params = $params;
	unset( $facet_params['bibliographic_author_ids'] );
	$query = $facet_build->invoke( $facet_reader, $facet_params, true, false, true );
	if ( ! $query['catalogue_scope']->is_valid() ) {
		return new WP_Error( 'facets_unavailable' );
	}
	return $facet_author->invoke( $facet_reader, $query, (string) ( $params['author_search'] ?? '' ), $params['bibliographic_author_ids'] ?? null );
};
$facet_ids    = range( 1001, 1025 );
$GLOBALS['options'] = array( 'free_library_catalogue_visibility' => 'public', 'free_library_access_visibility' => 'public' );
$GLOBALS['now']     = 2;
$facet_top          = $facet_query( array( 'include' => $facet_ids ) );
$check(
	'author facet counts distinct works, ties by name then ID and keeps twelve',
	array(
		array( 'value' => '101', 'name' => 'Ada Lovelace', 'count' => 4 ),
		array( 'value' => '102', 'name' => 'Alan Turing', 'count' => 3 ),
		array( 'value' => '105', 'name' => 'Barbara Liskov', 'count' => 2 ),
		array( 'value' => '104', 'name' => 'Edsger Dijkstra', 'count' => 2 ),
		array( 'value' => '103', 'name' => 'Grace Hopper', 'count' => 2 ),
		array( 'value' => '116', 'name' => 'Alex Example', 'count' => 1 ),
		array( 'value' => '117', 'name' => 'Alex Example', 'count' => 1 ),
		array( 'value' => '109', 'name' => 'Bjarne Stroustrup', 'count' => 1 ),
		array( 'value' => '108', 'name' => 'Dennis Ritchie', 'count' => 1 ),
		array( 'value' => '106', 'name' => 'Donald Knuth', 'count' => 1 ),
		array( 'value' => '114', 'name' => 'Frances Allen', 'count' => 1 ),
		array( 'value' => '110', 'name' => 'Guido van Rossum', 'count' => 1 ),
	),
	$facet_top
);
$facet_chosen = $facet_query( array( 'include' => $facet_ids, 'bibliographic_author_ids' => array( 101, 112, 118, 119, 115 ) ) );
$check( 'chosen authors follow the twelve, keep present counts and omit the unseeable', array_slice( $facet_chosen, 12 ), array(
	array( 'value' => '112', 'name' => 'Linus Torvalds', 'count' => 1 ),
	array( 'value' => '115', 'name' => 'Sophie Wilson', 'count' => 1 ),
	array( 'value' => '119', 'name' => 'Chosen Unrelated', 'count' => 0 ),
) );
$check( 'chosen authors already in the twelve are not repeated', 15, count( $facet_chosen ) );

$facet_search = $facet_reader->get_facets( array( 'include' => $facet_ids, 'author_search' => '  Mixed%_Case  ' ) );
$check(
	'author search by alias treats percent and underscore literally and leaves the other facets empty',
	array(
		'type'             => array(),
		'content_category' => array(),
		'language'         => array(),
		'author'           => array(
			array( 'value' => '108', 'name' => 'Dennis Ritchie', 'count' => 1 ),
		),
	),
	$facet_search
);
$facet_name_search = $facet_reader->get_facets( array( 'include' => $facet_ids, 'author_search' => 'Hopper' ) );
$check( 'author search also finds by name', array( array( 'value' => '103', 'name' => 'Grace Hopper', 'count' => 2 ) ), $facet_name_search['author'] );
$facet_too_long = $facet_reader->get_facets( array( 'author_search' => str_repeat( 'a', 101 ) ) );
$check( 'author search over 100 characters is refused with 400', array( 400, 'rest_invalid_param' ), array( is_wp_error( $facet_too_long ) ? $facet_too_long->get_error_data()['status'] ?? 0 : 0, is_wp_error( $facet_too_long ) ? $facet_too_long->get_error_code() : '' ) );

// The filter by author finds chapters too, so they count, and an editor sees who has drafts only.
$wpdb->exec( "INSERT INTO wp_free_library_authors (id, name) VALUES (122, 'Chapter Author'), (123, 'Draft Author')" );
$wpdb->exec( "INSERT INTO wp_free_library_items (id, title, slug, status, visibility, access_level, is_unlisted, author_id, parent_id) VALUES (1103, 'A chapter', 'a-chapter', 'publish', 'public', 'public', 0, 2, 1001), (1104, 'A draft', 'a-draft', 'draft', 'public', 'public', 0, 2, 0)" );
$wpdb->exec( 'INSERT INTO wp_free_library_term_relationships VALUES (1103, 1), (1104, 1)' );
$wpdb->exec( 'INSERT INTO wp_free_library_item_author_relationships VALUES (1103, 122), (1104, 123)' );
$facet_of = static fn( array $params, int $author ) => array_values( array_filter( $facet_query( $params ), static fn( $entry ) => (string) $author === $entry['value'] ) );
$check( 'an author of a chapter counts it, as choosing them shows it', array( array( 'value' => '122', 'name' => 'Chapter Author', 'count' => 1 ) ), $facet_of( array( 'bibliographic_author_ids' => array( 122 ) ), 122 ) );
$check( 'an editor who sees drafts keeps a chosen author of drafts', array( array( 'value' => '123', 'name' => 'Draft Author', 'count' => 1 ) ), $facet_of( array( 'status' => 'with_drafts', 'bibliographic_author_ids' => array( 123 ) ), 123 ) );
$GLOBALS['now'] = 3;
$check( 'others are not told of them', array(), $facet_of( array( 'status' => 'with_drafts', 'bibliographic_author_ids' => array( 123 ) ), 123 ) );

$GLOBALS['options'] = array( 'free_library_catalogue_visibility' => 'members_only', 'free_library_access_visibility' => 'members_only' );
$GLOBALS['now']     = 3;
Free_Library_Account_Reach::set( 3, array( 'collections' => array( 1 ), 'categories' => array() ) );
$facet_limited = $facet_query( array( 'include' => array( 1001 ), 'bibliographic_author_ids' => array( 120, 121, 101 ) ) );
$check(
	'a limited account is not told of a chosen author it cannot find, but sees a chosen author its works show',
	array(
		array( 'value' => '101', 'name' => 'Ada Lovelace', 'count' => 1 ),
		array( 'value' => '121', 'name' => 'Visible Chosen', 'count' => 0 ),
	),
	$facet_limited
);
$check( 'and the hidden author is not searchable among its present results', array(), $facet_reader->get_facets( array( 'include' => array( 1101 ), 'author_search' => 'Secret' ) )['author'] );

echo "account reach: {$count} checks passed\n";

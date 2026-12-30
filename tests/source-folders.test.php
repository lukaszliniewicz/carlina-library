<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Standalone contract with its own small doubles.
/**
 * The folders that works lie in (ADR-0223). The service is real and runs over SQLite.
 *
 * @package FreeLibraryTests
 */

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );

final class WP_Error {
	public function __construct( private $code = '', private $message = '', private $data = null ) {}
	public function get_error_code() { return $this->code; }
	public function get_error_data() { return $this->data; }
}
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function __( $text ) { return $text; }
function remove_accents( $text ) { return strtr( $text, array( 'Ż' => 'Z', 'ó' => 'o', 'ł' => 'l', 'ty' => 'ty' ) ); }

$GLOBALS['folders_options'] = array();
$GLOBALS['folders_user']    = 7;
function get_option( $name, $fallback = false ) { return array_key_exists( $name, $GLOBALS['folders_options'] ) ? $GLOBALS['folders_options'][ $name ] : $fallback; }
function update_option( $name, $value, $autoload = null ) { $GLOBALS['folders_options'][ $name ] = $value; return true; }
function delete_option( $name ) { unset( $GLOBALS['folders_options'][ $name ] ); return true; }
function get_current_user_id() { return $GLOBALS['folders_user']; }
function user_can( $user, $capability ) {
	$caps = array(
		7 => array( 'manage_options', 'free_library_manage_sources' ),
		6 => array( 'free_library_manage_sources' ),
		8 => array( 'edit_posts' ),
		5 => array(),
	);
	return in_array( $capability, $caps[ (int) $user ] ?? array(), true );
}

final class Free_Library_Database {
	public static function instance() { return new self(); }
	public function get_table_name( $name ) { return 'wp_' . $name; }
}
final class Free_Library_Source_Boundary_Storage {
	public static function table_names() { return array( 'source_version_links' => 'links', 'source_objects' => 'objects', 'catalogue_sources' => 'sources' ); }
}
final class Folders_WPDB {
	public $last_error = '';
	public PDO $pdo;
	public function __construct() {
		$this->pdo = new PDO( 'sqlite::memory:', null, null, array( PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_STRINGIFY_FETCHES => true ) );
		// Bytes, as MariaDB counts them in a binary column.
		$this->pdo->sqliteCreateFunction( 'LOCATE', static fn( $needle, $text ) => false === strpos( $text, $needle ) ? 0 : strpos( $text, $needle ) + 1 );
		$this->pdo->sqliteCreateFunction( 'SUBSTRING', static fn( $text, $from ) => substr( $text, $from - 1 ) );
		$this->pdo->sqliteCreateFunction( 'SUBSTRING_INDEX', static fn( $text, $by, $count ) => implode( $by, array_slice( explode( $by, $text ), 0, $count ) ) );
		$this->pdo->sqliteCreateFunction( 'CONCAT', static fn( ...$parts ) => implode( '', $parts ) );
		$this->pdo->sqliteCreateFunction( 'CHOOSE', static fn( $true, $one, $other ) => $true ? $one : $other );
		$this->pdo->sqliteCreateFunction( 'FIRST_BYTES', static fn( $text, $count ) => substr( $text, 0, $count ) );
	}
	public function prepare( $query, ...$args ) {
		$args = 1 === count( $args ) && is_array( $args[0] ) ? $args[0] : $args;
		return preg_replace_callback( '/%[sid]/', function ( $found ) use ( &$args ) {
			$value = array_shift( $args );
			return '%i' === $found[0] ? $value : $this->pdo->quote( (string) $value );
		}, $query );
	}
	/** Whether the database answers nothing at all. */
	public bool $gone = false;
	/** The errors that WordPress would write to the log. */
	public array $logged = array();
	private bool $quiet  = false;
	// SQLite has no LEFT(), only newer versions have IF(), and it lists its tables in one of its own.
	private function ask( $sql ) {
		$this->last_error = '';
		try {
			$sql = str_replace( array( 'LEFT(', ' IF(', 'IF(LOCATE', 'SHOW TABLES LIKE' ), array( 'FIRST_BYTES(', ' CHOOSE(', 'CHOOSE(LOCATE', 'SELECT name FROM sqlite_master WHERE name =' ), $sql );
			return $this->pdo->query( $this->gone ? 'SELECT 1 FROM gone_away' : $sql );
		} catch ( PDOException $error ) {
			$this->last_error = $error->getMessage();
			if ( ! $this->quiet ) {
				$this->logged[] = $this->last_error;
			}
			return null;
		}
	}
	public function get_results( $sql ) { return $this->ask( $sql )?->fetchAll( PDO::FETCH_ASSOC ); }
	public function get_col( $sql ) { return $this->ask( $sql )?->fetchAll( PDO::FETCH_COLUMN ) ?? array(); }
	public function get_var( $sql ) {
		$value = $this->ask( $sql )?->fetchColumn();
		return false === $value ? null : $value;
	}
	public function esc_like( $text ) { return $text; }
	public function suppress_errors( $on ) {
		$before      = $this->quiet;
		$this->quiet = $on;
		return $before;
	}
}
$wpdb = new Folders_WPDB();

$core = dirname( __DIR__ ) . '/free-library/includes/';
require $core . 'core/class-free-library-local-mount-allowlist.php';
require $core . 'core/class-free-library-stored-text.php';
require $core . 'services/class-free-library-source-folders.php';

$checks = 0;
function same( $expected, $actual, string $what ): void {
	global $checks;
	++$checks;
	if ( $expected !== $actual ) {
		fwrite( STDERR, "FAIL: {$what}\n" . var_export( $expected, true ) . "\n" . var_export( $actual, true ) . "\n" );
		exit( 1 );
	}
}

// The tables of sources are only made where somebody sets sources up.
$without = new Free_Library_Source_Folders( array( 'may' => static fn() => true ) );
same( false, Free_Library_Source_Folders::are_there(), 'no page in the menu of a library without the tables' );
same( array( 'sources' => array(), 'unread' => 0 ), $without->start(), 'a library without the tables has no folders, and that is an answer' );
same( array(), $wpdb->logged, 'and nothing is logged as an error' );
$wpdb->gone = true;
same( 503, $without->start()->get_error_data()['status'], 'a database that does not answer is not taken for a library without sources' );
$wpdb->gone   = false;
$wpdb->logged = array();

foreach ( array( 'CREATE TABLE sources (id INTEGER, source_uuid TEXT)', 'CREATE TABLE objects (id INTEGER, locator_ref BLOB)', 'CREATE TABLE links (id INTEGER PRIMARY KEY, item_id INTEGER, source_id INTEGER, source_object_id INTEGER)', 'CREATE TABLE wp_items (id INTEGER, title TEXT, parent_id INTEGER)' ) as $table ) {
	$wpdb->pdo->exec( $table );
}
same( false, Free_Library_Source_Folders::are_there(), 'no page in the menu while nothing came from a source' );

const BOOKS  = '11111111-1111-4111-8111-111111111111';
const PAPERS = '22222222-2222-4222-8222-222222222222';
$wpdb->pdo->exec( "INSERT INTO sources VALUES (1, '" . BOOKS . "'), (2, '" . PAPERS . "')" );
$add = static function ( int $item, string $title, string $path, int $parent = 0, int $source = 1 ) use ( $wpdb ): void {
	static $file = 0;
	++$file;
	$wpdb->pdo->prepare( 'INSERT INTO objects VALUES (?, ?)' )->execute( array( $file, $path ) );
	$wpdb->pdo->exec( "INSERT INTO links (item_id, source_id, source_object_id) VALUES ({$item}, {$source}, {$file})" );
	if ( ! $wpdb->pdo->query( "SELECT 1 FROM wp_items WHERE id = {$item}" )->fetchColumn() ) {
		$wpdb->pdo->prepare( 'INSERT INTO wp_items VALUES (?, ?, ?)' )->execute( array( $item, $title, $parent ) );
	}
};
$add( 1, 'Loose', 'Shelf/loose.epub' );
$add( 2, 'Emma', 'Shelf/Fiction/Novels/emma.epub' );
$add( 2, 'Emma', 'Shelf/Fiction/Novels/emma.pdf' );
$add( 3, 'Persuasion', 'Shelf/Fiction/persuasion.epub' );
$add( 4, 'A Short History of Rome', 'Shelf/History/rome.pdf' );
$add( 5, 'Old Maps', 'Shelf/history/maps.pdf' );
$add( 6, 'Wild', 'Shelf/100%_odd/wild.pdf' );
$add( 7, 'Not here', 'Shelf/100x_odd/other.pdf' );
$add( 8, 'Żółty dom: a novel', 'Shelf/Zolty dom (8)/z.epub' );
$add( 9, 'The Strange Case of Dr Jekyll and Mr Hyde', 'Shelf/The Strange Case of Dr Jekyll (9)/j.epub' );
$add( 10, 'A secret', 'Shelf/Fiction/secret.pdf' );
$add( 11, 'Volume 1', 'Shelf/Set/one.pdf', 20 );
$add( 12, 'Volume 2', 'Shelf/Set/two.pdf', 20 );
$add( 13, 'Article', 'Shelf/Set/article.pdf', 12 );
$add( 14, 'Elsewhere', 'Shelfish/else.pdf' );
$add( 15, 'Note to the article', 'Shelf/Set/note.pdf', 13 );
$add( 16, 'In a circle', 'Shelf/Set/circle.pdf', 17 );
$wpdb->pdo->exec( "INSERT INTO wp_items VALUES (17, 'In a circle too', 16)" );
$wpdb->pdo->exec( "INSERT INTO wp_items VALUES (20, 'Collected Works', 0)" );

$places = new class() {
	public array $of = array( BOOKS => array( 'label' => 'Books', 'folder' => 'Shelf', 'missing' => false ) );
	public function places( $ids ) { return array_intersect_key( $this->of, array_flip( $ids ) ) + array_fill_keys( $ids, array( 'label' => null, 'folder' => null, 'missing' => true ) ); }
};
// The catalogue shows works of their own, and hides item 10 from this person.
$works   = new class() {
	public ?array $asked = null;
	public function get_catalogue_work_ids( $among ) {
		$this->asked = $among;
		return array_values( array_diff( $among, array( 10, 11, 12, 13, 15, 16, 17 ) ) );
	}
};
$may     = true;
$folders = new Free_Library_Source_Folders( array( 'sources' => $places, 'works' => $works, 'may' => static function () use ( &$may ) { return $may; } ) );

same( true, Free_Library_Source_Folders::are_there(), 'a page in the menu once something came from a source' );
$root  = $folders->level( BOOKS, '' );
$names = array_column( $root['folders'], 'works', 'name' );
ksort( $names, SORT_STRING );
same( array( '100%_odd' => 1, '100x_odd' => 1, 'Fiction' => 2, 'History' => 1, 'Set' => 1, 'history' => 1 ), $names, 'folders with their works; names that differ in case are two; volumes count as their set' );
same( array( 1, 9, 8 ), $root['works'], 'what lies here, and the works whose folder is named after them, by title' ); // Loose, The Strange Case, Zolty dom.
same( 10, $root['total'], 'each work counts once, hidden ones and those of other folders do not' );
same( array( 'id' => BOOKS, 'name' => 'Books' ), $root['source'], 'the source by its name' );

same( array( 'Fiction' ), array_column( array_filter( $root['folders'], static fn( $each ) => $each['folders'] ), 'name' ), 'and which of them have folders in them' );

$fiction = $folders->level( BOOKS, 'Fiction' );
same( array( array( 'name' => 'Novels', 'path' => 'Fiction/Novels', 'works' => 1, 'folders' => false ) ), $fiction['folders'], 'a shelf with one book stays a shelf, and the path leads on' );
same( array( 3 ), $fiction['works'], 'a work that this person may not see is not told' );
same( array( 2 ), $folders->level( BOOKS, 'Fiction/Novels' )['works'], 'two files of one work are one work' );
same( array( 20 ), $folders->level( BOOKS, 'Set' )['works'], 'a part, and a part of a part of a part, stand for the whole, and a circle ends' );
same( array( 6 ), $folders->level( BOOKS, '100%_odd' )['works'], 'a name with a wildcard in it means itself' );
same( array( 5 ), $folders->level( BOOKS, 'history' )['works'], 'the case of a name counts' );
same( array( 'works' => array( 2, 3 ) ), $folders->works_below( BOOKS, 'Fiction' ), 'all works below a folder' );
same( 0, $folders->level( BOOKS, 'Nowhere' )['total'], 'a folder without works is empty' );

same( $root, $folders->start(), 'with one source its folder comes at once' );
$add( 30, 'A paper', 'a.pdf', 0, 2 );
$places->of[ PAPERS ] = array( 'label' => 'All papers', 'folder' => '', 'missing' => false );
same( array( 'sources' => array( array( 'id' => PAPERS, 'name' => 'All papers', 'works' => 1 ), array( 'id' => BOOKS, 'name' => 'Books', 'works' => 11 ) ), 'unread' => 0 ), $folders->start(), 'several sources by name' );
$places->of[ PAPERS ] = array( 'label' => null, 'folder' => null, 'missing' => false );
same( array( array( BOOKS ), 1 ), array( array_column( $folders->start()['sources'], 'id' ), $folders->start()['unread'] ), 'a source that could not be read is not passed over' );
same( 503, $folders->level( PAPERS, '' )->get_error_data()['status'], 'which is not the same as one that is not there' );
$there              = $places->of[ BOOKS ];
$places->of[ BOOKS ] = $places->of[ PAPERS ];
same( 'source_folders_unavailable', $folders->start()->get_error_code(), 'no source could be read' );
$places->of = array( BOOKS => $there, PAPERS => array( 'label' => 'All papers', 'folder' => '', 'missing' => false ) );
same( array( 30 ), $folders->level( PAPERS, '' )['works'], 'a source that reads a whole disk' );

foreach ( array( '../up', '/abs', 'a//b', "a\0b" ) as $wrong ) {
	same( 'source_folders_invalid', $folders->level( BOOKS, $wrong )->get_error_code(), 'no path but one within the source' );
}
same( 'source_folders_invalid', $folders->level( "x' OR 1", '' )->get_error_code(), 'a source has a proper identity' );
same( 404, $folders->level( '33333333-3333-4333-8333-333333333333', '' )->get_error_data()['status'], 'a source that is not there' );
$add( 40, 'Second book', 'Shelf/An Author/Second book (2)/b.epub' );
$add( 41, 'First book', 'Shelf/An Author/First book (1)/a.epub' );
$add( 42, 'A year', 'Shelf/1984/Winter/a.pdf' );
$inside = array_column( $folders->level( BOOKS, '' )['folders'], 'folders', 'name' );
same( array( false, true ), array( $inside['An Author'], $inside[1984] ), 'folders that are works are no folders, and a name may be a number' );
same( array( 41, 40 ), $folders->works_below( BOOKS, 'An Author' )['works'], 'works below are in the order of their titles' );
$may = false;
foreach ( array( $folders->start(), $folders->level( BOOKS, '' ), $folders->works_below( BOOKS, '' ) ) as $answer ) {
	same( 403, $answer->get_error_data()['status'] ?? null, 'names of folders are for people who manage sources' );
}
// A source that belongs to somebody is seen by its owner only, and never by an administrator or a source manager.
$GLOBALS['folders_options']['free_library_own_works'] = 'on';
$GLOBALS['folders_options']['free_library_source_owners'] = array( BOOKS => 8 );
$owned_folders = new Free_Library_Source_Folders( array( 'sources' => $places, 'works' => $works ) );
$GLOBALS['folders_user'] = 7;
same( 404, $owned_folders->level( BOOKS, '' )->get_error_data()['status'], 'an administrator does not see the folders of somebody else\'s source' );
same( PAPERS, $owned_folders->level( PAPERS, '' )['source']['id'], 'an administrator still sees everybody\'s source' );
same( PAPERS, $owned_folders->start()['source']['id'], 'and start leaves out the other\'s source' );
same( true, Free_Library_Source_Folders::are_there(), 'the menu is there for what the administrator may see' );
same( array( false, true ), array( $owned_folders->may_see_source( BOOKS ), $owned_folders->may_see_source( PAPERS ) ), 'who sees which source' );
$GLOBALS['folders_user'] = 6;
same( 404, $owned_folders->level( BOOKS, '' )->get_error_data()['status'], 'a source manager does not see somebody else\'s source either' );
same( PAPERS, $owned_folders->level( PAPERS, '' )['source']['id'], 'a source manager keeps everybody\'s source' );
same( PAPERS, $owned_folders->start()['source']['id'], 'and start leaves out the other\'s source for them' );
same( true, Free_Library_Source_Folders::are_there(), 'the folders stay there for the source manager' );
$GLOBALS['folders_user'] = 8;
same( BOOKS, $owned_folders->level( BOOKS, '' )['source']['id'], 'an owner sees the folders of their own source' );
same( 404, $owned_folders->level( PAPERS, '' )->get_error_data()['status'], 'an owner does not see everybody\'s source without the capability' );
same( BOOKS, $owned_folders->start()['source']['id'], 'start gives the owner their source' );
same( true, Free_Library_Source_Folders::are_there(), 'the menu is there for the owner' );
same( true, Free_Library_Source_Folders::may_use(), 'an owner may use the folders view' );
$GLOBALS['folders_user'] = 5;
same( 403, $owned_folders->level( BOOKS, '' )->get_error_data()['status'] ?? null, 'a reader may not use the folders view' );
same( false, Free_Library_Source_Folders::are_there(), 'nor has the menu' );
same( false, Free_Library_Source_Folders::may_use(), 'nor the view' );
$GLOBALS['folders_options']['free_library_source_owners'] = array( BOOKS => 8, PAPERS => 8 );
$GLOBALS['folders_user'] = 7;
same( false, Free_Library_Source_Folders::are_there(), 'when every source belongs to somebody the administrator has no folders' );
same( array( 'sources' => array(), 'unread' => 0 ), $owned_folders->start(), 'and start is empty for them' );
same( 404, $owned_folders->level( PAPERS, '' )->get_error_data()['status'], 'and the other source is not there either' );
$GLOBALS['folders_user'] = 8;
same( true, Free_Library_Source_Folders::are_there(), 'the owner still has folders' );
$GLOBALS['folders_options'] = array();
$GLOBALS['folders_user'] = 7;
same( array(), $wpdb->logged, 'no statement failed on the way' );
echo "source folders: {$checks} checks passed\n";

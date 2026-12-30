<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Standalone contract with its own small doubles.
/**
 * Library Doctor (ADR-0205): every finding, what looks like one and is none, who
 * sees what, the route, and how many queries a pass takes.
 *
 * The classes under test and the rules they borrow are real and run their SQL
 * against SQLite in memory; WordPress is a double.
 *
 * @package FreeLibraryTests
 */

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'DAY_IN_SECONDS', 86400 );

$GLOBALS['options'] = array();
$GLOBALS['user']    = 1;
$GLOBALS['editor']  = true;

class WP_Error {
	public function __construct( private $code = '', private $message = '', private $data = array() ) {}
	public function get_error_code() { return $this->code; }
	public function get_error_data() { return $this->data; }
}
class WP_REST_Controller {}
class WP_REST_Server {
	const READABLE = 'GET';
}
class WP_REST_Response {
	public $headers = array();
	public function __construct( public $data = null, public $status = 200 ) {}
	public function header( $name, $value ) { $this->headers[ $name ] = $value; }
}
class Test_Request {
	public function __construct( private array $params = array(), private string $route = '/free-library/v1/doctor' ) {}
	public function get_param( $name ) { return $this->params[ $name ] ?? null; }
	public function get_route() { return $this->route; }
}

/** The part of wpdb these classes use, on SQLite. */
final class Test_WPDB {
	public $prefix     = 'wp_';
	public $last_error = '';
	/** Part of a query that fails. */
	public $fault   = '';
	public $queries = array();
	public PDO $pdo;

	public function __construct() {
		$options   = array( PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_STRINGIFY_FETCHES => true );
		$modern    = method_exists( PDO::class, 'connect' );
		$this->pdo = $modern ? PDO::connect( 'sqlite::memory:', null, null, $options ) : new PDO( 'sqlite::memory:', null, null, $options );
		$define    = array( $this->pdo, $modern ? 'createFunction' : 'sqliteCreateFunction' );
		$define( 'IF', static fn( $when, $then, $otherwise ) => $when ? $then : $otherwise, 3 );
		$define( 'GREATEST', static fn( ...$values ) => max( $values ), -1 );
		$define( 'JSON_UNQUOTE', static fn( $value ) => $value, 1 );
		$define( 'JSON_CONTAINS_PATH', static fn( $json, $mode, $path ) => (int) array_key_exists( substr( $path, 2 ), (array) json_decode( (string) $json, true ) ), 3 );
	}
	public function prepare( $query, ...$args ) {
		return preg_replace_callback(
			'/%[dsi]/',
			function ( $found ) use ( &$args ) {
				$value = array_shift( $args );
				return match ( $found[0] ) {
					'%d' => (string) (int) $value,
					'%i' => '`' . $value . '`',
					default => $this->pdo->quote( (string) $value ),
				};
			},
			$query
		);
	}
	private function run( string $sql ): ?PDOStatement {
		$this->queries[]  = $sql;
		$this->last_error = '' !== $this->fault && str_contains( $sql, $this->fault ) ? 'lost' : '';
		if ( '' !== $this->last_error ) {
			return null;
		}
		$sql = preg_replace( '/^SHOW COLUMNS FROM `(\w+)` LIKE (.+)$/', "SELECT name FROM pragma_table_info('$1') WHERE name LIKE $2", $sql );
		$sql = preg_replace( '/^SHOW TABLES LIKE (.+)$/', "SELECT name FROM sqlite_master WHERE type = 'table' AND name LIKE $1 ESCAPE '\\'", $sql );
		return $this->pdo->query( $sql );
	}
	public function get_results( $sql, $output = 'OBJECT' ) {
		return $this->run( $sql )?->fetchAll( 'ARRAY_A' === $output ? PDO::FETCH_ASSOC : PDO::FETCH_OBJ ) ?? array();
	}
	public function get_var( $sql ) {
		$value = $this->run( $sql )?->fetchColumn();
		return false === $value ? null : $value;
	}
	public function get_row( $sql ) {
		return $this->get_results( $sql )[0] ?? null;
	}
	public function get_col( $sql ) {
		return $this->run( $sql )?->fetchAll( PDO::FETCH_COLUMN ) ?? array();
	}
	public function esc_like( $text ) { return addcslashes( $text, '_%\\' ); }
}

final class Free_Library_REST_API {
	public static function instance() { return new self(); }
	public function get_namespace() { return 'free-library/v1'; }
}

function __( $text ) { return $text; }
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function add_action() {}
function add_filter() {}
function apply_filters( $hook, $value ) { return $value; }
function register_rest_route( $space, $route, $args ) { $GLOBALS['routes'][ $space . $route ] = $args; }
function get_option( $name, $fallback = false ) { return $GLOBALS['options'][ $name ] ?? $fallback; }
function get_permalink() { return 'https://library.example/library'; }
function trailingslashit( $path ) { return rtrim( $path, '/' ) . '/'; }
function user_trailingslashit( $path ) { return trailingslashit( $path ); }
function absint( $value ) { return abs( (int) $value ); }
function wp_basename( $path ) { return basename( $path ); }
function wp_json_encode( $value, $flags = 0 ) { return json_encode( $value, $flags ); }
function wp_strip_all_tags( $text ) { return trim( strip_tags( (string) $text ) ); }
function current_time() { return gmdate( 'Y-m-d H:i:s', time() + 3600 ); }
function get_current_user_id() { return $GLOBALS['user']; }
function current_user_can( $capability ) { return 'edit_others_posts' === $capability && $GLOBALS['editor']; }

// As free-library-helpers.php tells it, which this test does without.
function free_library_contents_format_for_version( $version ): string {
	$version = (array) $version;
	foreach ( array( $version['file_type'] ?? '', pathinfo( (string) ( $version['original_filename'] ?? '' ), PATHINFO_EXTENSION ) ) as $told ) {
		foreach ( array( 'pdf', 'epub' ) as $format ) {
			if ( str_contains( strtolower( (string) $told ), $format ) ) {
				return $format;
			}
		}
	}
	return '';
}

$root = dirname( __DIR__ ) . '/free-library/includes/';
foreach ( array(
	'class-free-library-database.php',
	'core/class-free-library-lms-projection-classifier.php',
	'core/class-free-library-version-withdrawal.php',
	'core/class-free-library-recommendations.php',
	'core/class-free-library-membership-adapter.php',
	'core/class-free-library-document-files.php',
	'core/class-free-library-person-name.php',
	'core/class-free-library-author-identifiers.php',
	'core/class-free-library-same-person.php',
	'core/class-free-library-stored-text.php',
	'core/class-free-library-issue-number.php',
	'mcp/class-free-library-mcp-tool-schemas.php',
	'core/class-free-library-source-boundary-storage.php',
	'core/class-free-library-stored-files-table.php',
	'core/class-free-library-stored-files-look.php',
	'services/class-free-library-version-toc-service.php',
	'free-library-permissions.php',
	'free-library-public-discovery.php',
	'services/class-free-library-doctor.php',
	'rest-api/class-free-library-rest-doctor-controller.php',
) as $file ) {
	require_once $root . $file;
}

$assertions = 0;
function check( $condition, $message ) {
	++$GLOBALS['assertions'];
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}
function same( $expected, $actual, $message ) {
	check( $expected === $actual, $message . "\n expected: " . var_export( $expected, true ) . "\n actual:   " . var_export( $actual, true ) );
}

// ------------------------------------------------------------ A library.

const TABLES = array(
	'items'                     => 'id INTEGER PRIMARY KEY, parent_id INTEGER DEFAULT 0, title TEXT, slug TEXT, description TEXT, date_display TEXT, language_code TEXT, publisher TEXT, part_detail_1 TEXT, part_detail_2 TEXT, thumbnail_path TEXT, og_image_path TEXT, status TEXT, visibility TEXT, author_id INTEGER, is_recommendation INTEGER DEFAULT 0, youtube_id TEXT, lms_mode INTEGER DEFAULT 0, extra_data TEXT',
	'terms'                     => 'term_id INTEGER PRIMARY KEY, taxonomy TEXT, slug TEXT, name TEXT, logical_archetype TEXT',
	'term_relationships'        => 'item_id INTEGER, term_id INTEGER',
	'item_versions'             => 'id INTEGER PRIMARY KEY, item_id INTEGER, source_type TEXT, source_value TEXT, source_hash TEXT, is_encrypted INTEGER DEFAULT 0, file_type TEXT, original_filename TEXT, language_code TEXT, version_role TEXT, is_primary INTEGER DEFAULT 0, readiness_status TEXT, date_created TEXT, source_metadata TEXT',
	'version_tocs'              => 'version_id INTEGER PRIMARY KEY, draft_json TEXT, published_json TEXT, published_source_fingerprint TEXT, published_content_hash TEXT',
	'item_author_relationships' => 'item_id INTEGER, author_id INTEGER',
	'authors'                   => 'id INTEGER PRIMARY KEY, name TEXT, slug TEXT, author_type TEXT, entity_type TEXT, network_user_id INTEGER DEFAULT 0, certainty TEXT DEFAULT \'printed\'',
	'author_identifiers'        => 'author_id INTEGER, scheme TEXT, value TEXT',
	'author_aliases'            => 'id INTEGER PRIMARY KEY, author_id INTEGER, alias_name TEXT',
	'version_toc_authors'       => 'author_id INTEGER, version_id INTEGER, toc_entry_id TEXT, entry_state TEXT',
	'stored_files'              => 'id INTEGER PRIMARY KEY, name TEXT, file_key TEXT, storage TEXT, state TEXT',
	'stored_file_uses'          => 'id INTEGER PRIMARY KEY, file_id INTEGER, owner_type TEXT, owner_id INTEGER, version_id INTEGER, role TEXT',
);
const TYPES = array(
	'book'             => 'singular',
	'article'          => 'singular',
	'video'            => 'singular',
	'periodical'       => 'container',
	'periodical-issue' => 'unit',
	'handout'          => 'auxiliary',
);

function row( string $table, array $data ): void {
	$pdo    = $GLOBALS['wpdb']->pdo;
	$values = array_map( static fn( $value ) => null === $value ? 'NULL' : $pdo->quote( (string) $value ), $data );
	$pdo->exec( "INSERT INTO wp_free_library_{$table} (" . implode( ',', array_keys( $data ) ) . ') VALUES (' . implode( ',', $values ) . ')' );
}
function library(): void {
	$GLOBALS['wpdb']    = new Test_WPDB();
	$GLOBALS['options'] = array(
		'free_library_page_id'           => 7,
		'free_library_stored_files_look' => array( 'look' => 1, 'phase' => 'done', 'finished_at' => '2026-12-25 03:00:00' ),
	);
	$GLOBALS['user']    = 1;
	$GLOBALS['editor']  = true;
	foreach ( TABLES as $name => $columns ) {
		$GLOBALS['wpdb']->pdo->exec( "CREATE TABLE wp_free_library_{$name} ({$columns})" );
	}
	$term = 0;
	foreach ( TYPES as $slug => $archetype ) {
		row( 'terms', array( 'term_id' => ++$term, 'taxonomy' => 'type', 'slug' => $slug, 'name' => ucfirst( $slug ), 'logical_archetype' => $archetype ) );
	}
}
/** An item in order, which no check finds anything about once it has its file. */
function item( int $id, string $type = 'book', array $with = array() ): void {
	row(
		'items',
		$with + array(
			'id'             => $id,
			'title'          => "Item {$id}",
			'slug'           => "item-{$id}",
			'description'    => '<p>About it.</p>',
			'date_display'   => '1910',
			'language_code'  => 'en',
			'publisher'      => 'A Press',
			'thumbnail_path' => 'cover.jpg',
			'status'         => 'publish',
			'visibility'     => 'public',
			'author_id'      => 5,
		)
	);
	if ( '' !== $type ) {
		row( 'term_relationships', array( 'item_id' => $id, 'term_id' => 1 + array_search( $type, array_keys( TYPES ), true ) ) );
	}
	row( 'item_author_relationships', array( 'item_id' => $id, 'author_id' => 1 ) );
}
function version( int $id, int $item, array $with = array() ): array {
	$data = $with + array(
		'id'                => $id,
		'item_id'           => $item,
		'source_type'       => 'local_file',
		'source_value'      => "free-library/items/{$id}.pdf",
		'file_type'         => 'pdf',
		'original_filename' => "file-{$id}.pdf",
		'version_role'      => 'main',
		'readiness_status'  => 'ready',
		'date_created'      => '2020-01-01 00:00:00',
	);
	row( 'item_versions', $data );
	return $data;
}
/** A published list of one entry, made from the file the version has now unless said otherwise. */
function contents( array $version, array $contributors = array(), array $with = array() ): void {
	$tocs    = new Free_Library_Version_TOC_Service();
	$entries = array(
		array( 'id' => 'toc_' . str_repeat( 'a', 24 ), 'label' => 'One', 'contributors' => $contributors, 'target' => array( 'type' => 'pdf', 'page' => 1 ), 'children' => array() ),
	);
	$clean   = ( new ReflectionMethod( $tocs, 'canonicalize_entries' ) )->invoke( $tocs, $entries );
	check( is_array( $clean ), "The list of the test is a list." . ( is_wp_error( $clean ) ? $clean->get_error_code() : "" ) );
	$json = ( new ReflectionMethod( $tocs, 'encode' ) )->invoke( $tocs, $clean );
	row(
		'version_tocs',
		$with + array(
			'version_id'                   => $version['id'],
			'published_json'               => $json,
			'published_source_fingerprint' => $tocs->source_fingerprint( $version ),
			'published_content_hash'       => hash( 'sha256', $json ),
		)
	);
}
/** A book with its file and its list: in order in every respect. */
function sound( int $id, string $type = 'book', array $with = array() ): void {
	item( $id, $type, $with );
	contents( version( 1000 + $id, $id ) );
}
function doctor(): Free_Library_Doctor {
	return new Free_Library_Doctor();
}
function rows_of( string $check, int $item = 0, bool $drafts = false ): array {
	$answer = doctor()->findings( $check, $item, $drafts, 1, 100 );
	check( is_array( $answer ), "{$check} answers." );
	return json_decode( json_encode( $answer['rows'] ), true );
}
/** The items a check finds, with their details. */
function found( string $check, int $item = 0, bool $drafts = false ): array {
	$found = array();
	foreach ( rows_of( $check, $item, $drafts ) as $row ) {
		$found[ $row['item']['id'] ] = $row['detail'];
	}
	ksort( $found );
	return $found;
}
function ids( string $check ): array {
	return array_keys( found( $check ) );
}
function counts( int $item = 0, bool $drafts = false ): array {
	return array_column( doctor()->overview( $item, $drafts )['checks'], 'found', 'check' );
}

// ------------------------------------------------------------ An empty Library, and one in order.

library();
$empty = doctor()->overview( 0, false );
same( array( 'items' => 0, 'people' => 0 ), $empty['looked_at'], 'An empty catalogue is an answer.' );
same( array_keys( Free_Library_Doctor::CHECKS ), array_column( $empty['checks'], 'check' ), 'Every check is listed, in order.' );
same( array( 0 ), array_values( array_unique( array_column( $empty['checks'], 'found' ) ) ), 'Nothing is found.' );
same( true, $empty['complete'], 'All of it was seen.' );
same( '2026-12-25T03:00:00Z', $empty['files_as_of'], 'The last look at the files is dated.' );
same( array( 0, 0, array() ), array( doctor()->findings( 'no_cover', 0, false, 1, 50 )['total'], doctor()->findings( 'no_cover', 0, false, 1, 50 )['pages'], doctor()->findings( 'no_cover', 0, false, 1, 50 )['rows'] ), 'No rows, no pages.' );

// ------------------------------------------------------------ The record of an item.

library();
row( 'authors', array( 'id' => 1, 'name' => 'Ann Author', 'slug' => 'ann', 'author_type' => 'custom', 'entity_type' => 'person' ) );
sound( 1 );
sound( 2, 'book', array( 'thumbnail_path' => '', 'og_image_path' => null ) );
sound( 3, 'book', array( 'thumbnail_path' => '', 'og_image_path' => 'social.jpg' ) );
item( 4, 'handout', array( 'thumbnail_path' => '' ) );
version( 1004, 4 );
sound( 5, 'book', array( 'description' => '<p></p>' ) );
sound( 6, 'book', array( 'description' => "<p>&nbsp;</p>\n<p> </p>" ) );
sound( 7, 'book', array( 'description' => '<p>0</p>' ) );
sound( 8, 'book', array( 'description' => null ) );
sound( 9, 'book', array( 'date_display' => '' ) );
item( 10, 'periodical', array( 'date_display' => '', 'publisher' => 'A Press' ) );
sound( 11, 'book', array( 'language_code' => 'und' ) );
sound( 12, 'book', array( 'language_code' => null ) );
sound( 13, '' );
sound( 14, 'book', array( 'publisher' => ' ' ) );
item( 15, 'article', array( 'publisher' => '' ) );
version( 1015, 15 );
sound( 16, 'periodical-issue', array( 'parent_id' => 10, 'publisher' => '', 'part_detail_1' => '1', 'part_detail_2' => '1' ) );
item( 17, 'periodical', array( 'publisher' => '' ) );
sound( 18, 'periodical-issue', array( 'parent_id' => 17, 'publisher' => '', 'part_detail_1' => '', 'part_detail_2' => '' ) );
sound( 19 );
$GLOBALS['wpdb']->pdo->exec( 'DELETE FROM wp_free_library_item_author_relationships WHERE item_id IN (10, 19)' );
same( array( 2 ), ids( 'no_cover' ), 'No cover, but not for a handout or with a social image.' );
same( array( 5, 6, 8 ), ids( 'no_description' ), 'Empty paragraphs and hard spaces say nothing; a nought does.' );
same( array( 9 ), ids( 'no_date' ), 'A periodical needs no date.' );
same( array( 11, 12 ), ids( 'no_language' ), 'No language, or an undetermined one.' );
same( array( 13 ), ids( 'no_type' ), 'No type.' );
same( array( 19 ), ids( 'nobody_named' ), 'A periodical needs no author.' );
same( array( 14, 17, 18 ), ids( 'no_publisher' ), 'An article needs no publisher, nor an issue whose periodical has one.' );
same( array( 18 ), ids( 'no_number' ), 'An issue without volume and number.' );
same( array( 'check', 'group', 'total', 'page', 'pages', 'complete', 'files_as_of', 'rows' ), array_keys( doctor()->findings( 'no_cover', 0, false, 1, 50 ) ), 'The shape of one check.' );
same(
	array(
		'item'   => array(
			'id'         => 18,
			'title'      => 'Item 18',
			'type'       => 'periodical-issue',
			'type_label' => 'Periodical-issue',
			'status'     => 'publish',
			'parent'     => array( 'id' => 17, 'title' => 'Item 17' ),
			'url'        => free_library_get_item_public_url( 18 ),
			'edit_url'   => 'https://library.example/library/edit-item/18/?step=details',
		),
		'detail' => array(),
	),
	rows_of( 'no_number' )[0],
	'A row about an item.'
);
check( '' !== free_library_get_item_public_url( 18 ), 'The row links to the item.' );
same( '{}', json_encode( doctor()->findings( 'no_number', 0, false, 1, 50 )['rows'][0]['detail'] ), 'No detail is an empty object.' );
$second = doctor()->findings( 'no_publisher', 0, false, 2, 2 );
same( array( 3, 2, 2, 18 ), array( $second['total'], $second['pages'], $second['page'], $second['rows'][0]['item']['id'] ), 'Pages, ordered by title.' );

// ------------------------------------------------------------ Files.

library();
row( 'authors', array( 'id' => 1, 'name' => 'Ann Author', 'slug' => 'ann', 'author_type' => 'custom', 'entity_type' => 'person' ) );
// No file at all; then what looks like that and is none.
item( 1 );
item( 2, 'video' );
version( 1002, 2, array( 'source_type' => 'youtube', 'source_value' => 'abcdefghijk', 'file_type' => 'video', 'original_filename' => 'talk' ) );
item( 3, 'periodical' );
item( 4, 'periodical-issue', array( 'parent_id' => 3 ) );
version( 1004, 4 );
item( 5, 'article', array( 'is_recommendation' => 1 ) );
item( 6, 'video', array( 'youtube_id' => 'abcdefghijk' ) );
// A withdrawn file and an empty one are none.
item( 7 );
version( 1007, 7, array( 'source_metadata' => '{"reader_withdrawal_v1":{}}' ) );
version( 1107, 7, array( 'source_value' => '' ) );
item( 8 );
version( 1008, 8, array( 'readiness_status' => 'draft' ) );
item( 9 );
version( 1009, 9, array( 'readiness_status' => 'failed', 'original_filename' => 'broken.pdf' ) );
version( 1109, 9, array( 'readiness_status' => 'processing', 'source_type' => 'google_drive', 'source_value' => 'x', 'original_filename' => 'slow.pdf' ) );
item( 10 );
version( 1010, 10, array( 'readiness_status' => 'pending', 'date_created' => current_time() ) );
item( 11 );
version( 1011, 11, array( 'readiness_status' => 'pending', 'date_created' => gmdate( 'Y-m-d H:i:s', time() ) ) );
item( 12, 'periodical' );
item( 13, 'periodical-issue', array( 'parent_id' => 12, 'status' => 'trash' ) );
same( array( 1, 7, 8, 9, 10, 11, 12 ), ids( 'no_file' ), 'No file that readers have, and nothing filed under it.' );
same( array( 9 ), ids( 'file_waiting' ), 'A file still coming in for an hour, and a retired course file, are no finding.' );
same(
	array(
		'files' => array(
			array( 'name' => 'broken.pdf', 'where' => 'server', 'state' => 'failed' ),
			array( 'name' => 'slow.pdf', 'where' => 'google_drive', 'state' => 'processing' ),
		),
		'count' => 2,
	),
	found( 'file_waiting' )[9],
	'Which files wait.'
);

// Files that have gone.
library();
row( 'authors', array( 'id' => 1, 'name' => 'Ann Author', 'slug' => 'ann', 'author_type' => 'custom', 'entity_type' => 'person' ) );
foreach ( range( 1, 6 ) as $id ) {
	sound( $id );
}
foreach ( array(
	array( 1, 'server', 'missing', 'file' ),
	array( 2, 'google_drive', 'binned', 'original' ),
	// A cover that is missing, a file that is there and a file in the trash are no finding.
	array( 3, 'server', 'missing', 'cover' ),
	array( 4, 'server', 'present', 'file' ),
	array( 5, 'bucket', 'missing', 'trash' ),
) as $number => list( $item, $storage, $state, $role ) ) {
	row( 'stored_files', array( 'id' => $number + 1, 'name' => "gone-{$item}.pdf", 'file_key' => "k{$item}", 'storage' => $storage, 'state' => $state ) );
	row( 'stored_file_uses', array( 'file_id' => $number + 1, 'owner_type' => 'item', 'owner_id' => $item, 'version_id' => 1000 + $item, 'role' => $role ) );
}
$links = Free_Library_Source_Boundary_Storage::table_names()['source_version_links'];
same( array( 1, 2 ), ids( 'file_gone' ), 'Stored files; no tables of sources yet.' );
$GLOBALS['wpdb']->pdo->exec( "CREATE TABLE {$links} (item_version_id INTEGER, link_state TEXT, link_mode TEXT)" );
$GLOBALS['wpdb']->pdo->exec( "INSERT INTO {$links} VALUES (1006, 'missing', 'in_place'), (1004, 'missing', 'copied'), (1003, 'held', 'in_place')" );
same(
	array(
		1 => array( 'files' => array( array( 'name' => 'gone-1.pdf', 'where' => 'server' ) ), 'count' => 1 ),
		2 => array( 'files' => array( array( 'name' => 'gone-2.pdf', 'where' => 'google_drive' ) ), 'count' => 1 ),
		6 => array( 'files' => array( array( 'name' => 'file-1006.pdf', 'where' => 'source' ) ), 'count' => 1 ),
	),
	found( 'file_gone' ),
	'A copy of a lost source file is still there.'
);
$GLOBALS['options']['free_library_stored_files_look'] = array( 'look' => 1, 'phase' => 'walk' );
same( array( 6 ), ids( 'file_gone' ), 'Before a look has finished, only the sources say what is gone.' );
same( null, doctor()->overview( 0, false )['files_as_of'], 'And there is no date.' );

// ------------------------------------------------------------ Contents lists.

library();
row( 'authors', array( 'id' => 1, 'name' => 'Ann Author', 'slug' => 'ann', 'author_type' => 'custom', 'entity_type' => 'person' ) );
sound( 1 );
item( 2 );
contents( array( 'original_filename' => 'before.pdf' ) + version( 1002, 2 ) );
item( 3 );
contents( version( 1003, 3 ), array(), array( 'published_content_hash' => str_repeat( 'a', 64 ) ) );
// One list that fits is enough, and a replaced file is not asked.
item( 4 );
contents( array( 'original_filename' => 'before.pdf' ) + version( 1004, 4, array( 'language_code' => 'en', 'is_primary' => 1 ) ) );
contents( version( 1104, 4 ) );
item( 5, 'periodical-issue' );
version( 1005, 5 );
item( 6, 'article' );
version( 1006, 6 );
item( 7 );
version( 1007, 7, array( 'file_type' => 'video', 'original_filename' => 'a.mp4' ) );
item( 8 );
version( 1008, 8 );
row( 'version_tocs', array( 'version_id' => 1008, 'draft_json' => '[{}]' ) );
item( 9 );
version( 1009, 9, array( 'version_role' => 'subtitle' ) );
item( 10 );
version( 1010, 10, array( 'source_metadata' => '{"pdf_replacement":{"replaced_by":1110}}' ) );
contents( version( 1110, 10 ) );
item( 11 );
$named = version( 1011, 11 );
contents(
	$named,
	array(
		array( 'name' => 'Bo Writer', 'role' => 'author' ),
		array( 'name' => 'Ann Author', 'role' => 'author', 'author_id' => 1 ),
		array( 'name' => 'Bo Writer', 'role' => 'editor' ),
		array( 'name' => 'Cy Scribe', 'role' => 'translator' ),
	)
);
item( 12, 'book' );
version( 1012, 12, array( 'file_type' => 'application/epub+zip', 'version_role' => 'translated_document' ) );
row( 'version_tocs', array( 'version_id' => 1012, 'published_json' => '[]', 'draft_json' => '' ) );
same( array( 2, 3 ), ids( 'contents_outdated' ), 'A list of another file, or one that does not verify.' );
same( array( 5, 12 ), ids( 'no_contents' ), 'An article needs no list, nor a video or a subtitle file.' );
same( array( 8 ), ids( 'contents_draft' ), 'A draft that was never published.' );
same( array( 11 => array( 'names' => array( 'Bo Writer', 'Cy Scribe' ), 'count' => 2 ) ), found( 'contents_names' ), 'Names that lead nowhere, each once.' );
same( array( 2, 2, 1, 1 ), array_values( array_intersect_key( counts(), array_flip( array( 'contents_outdated', 'no_contents', 'contents_draft', 'contents_names' ) ) ) ), 'The overview counts the same.' );

// ------------------------------------------------------------ Years in file names.

library();
row( 'authors', array( 'id' => 1, 'name' => 'Ann Author', 'slug' => 'ann', 'author_type' => 'custom', 'entity_type' => 'person' ) );
$names = array(
	1  => array( array( 'date_display' => '1910' ), 'Yearbook 1950.pdf' ),
	2  => array( array( 'date_display' => '1910' ), 'Yearbook 1911.pdf' ),
	3  => array( array( 'date_display' => '1983-86' ), 'Papers 1985.pdf' ),
	4  => array( array( 'date_display' => "1983\u{2013}1986" ), 'Papers 1987.pdf' ),
	5  => array( array( 'date_display' => '1910' ), 'scan 19500101 no 21950.pdf' ),
	6  => array( array( 'date_display' => '', 'title' => 'Report of 1921' ), 'report-1921.pdf' ),
	7  => array( array( 'date_display' => '' ), 'report-1921.pdf' ),
	8  => array( array( 'date_display' => '1910' ), 'Both 1910 and 1950.pdf' ),
	9  => array( array( 'date_display' => '1999-01' ), 'Annual 2000.pdf' ),
	10 => array( array( 'date_display' => '1983-04-02' ), 'Annual 2050.pdf' ),
);
foreach ( $names as $id => list( $with, $name ) ) {
	item( $id, 'book', $with );
	version( 1000 + $id, $id, array( 'original_filename' => $name ) );
}
// The year of the periodical counts for its issue.
item( 20, 'periodical', array( 'title' => 'Journal, founded 1890', 'date_display' => '' ) );
item( 21, 'periodical-issue', array( 'parent_id' => 20, 'date_display' => '1950' ) );
version( 1021, 21, array( 'original_filename' => 'journal-1890.pdf' ) );
same( array( 1 => array( 'file' => 'Yearbook 1950.pdf', 'file_years' => array( 1950 ), 'item_years' => array( 1910 ) ) ), found( 'file_year' ), 'A year far from every year of the item.' );
same( array( 1 ), ids( 'file_year' ), 'A year next to it, within a range, beside a digit or later than next year is no finding.' );

// ------------------------------------------------------------ Issues with one number.

library();
row( 'authors', array( 'id' => 1, 'name' => 'Ann Author', 'slug' => 'ann', 'author_type' => 'custom', 'entity_type' => 'person' ) );
item( 1, 'periodical' );
item( 2, 'periodical' );
foreach ( array(
	3 => array( 1, '1', '3', '1910' ),
	4 => array( 1, 'Vol. 1', 'No. 3', '1910' ),
	// Another year, another periodical, no number, no periodical.
	5 => array( 1, '1', '3', '1911' ),
	6 => array( 2, '1', '3', '1910' ),
	7 => array( 1, '', '', '1910' ),
	8 => array( 1, '', '', '1910' ),
	9 => array( 0, '1', '3', '1910' ),
	10 => array( 0, '1', '3', '1910' ),
) as $id => list( $parent, $volume, $number, $date ) ) {
	item( $id, 'periodical-issue', array( 'parent_id' => $parent, 'part_detail_1' => $volume, 'part_detail_2' => $number, 'date_display' => $date ) );
}
same(
	array(
		3 => array( 'number' => '1, 3', 'others' => array( array( 'id' => 4, 'title' => 'Item 4' ) ) ),
		4 => array( 'number' => 'Vol. 1, No. 3', 'others' => array( array( 'id' => 3, 'title' => 'Item 3' ) ) ),
	),
	found( 'same_number' ),
	'The same periodical and the same number.'
);

// ------------------------------------------------------------ People.

library();
foreach ( array(
	array( 1, 'Josiah Carter', 'custom', 'person', 0 ),
	array( 2, 'josiah carter', 'network', 'person', 9 ),
	array( 3, 'Ann Author', 'custom', 'person', 0 ),
	array( 4, 'Nobody Uses', 'custom', 'person', 0 ),
	array( 5, 'Only In Drafts', 'custom', 'person', 0 ),
	array( 6, 'Member Without Works', 'network', 'person', 8 ),
	array( 7, 'A Society', 'custom', 'corporate', 0 ),
) as list( $id, $name, $type, $entity, $user ) ) {
	row( 'authors', array( 'id' => $id, 'name' => $name, 'slug' => "p{$id}", 'author_type' => $type, 'entity_type' => $entity, 'network_user_id' => $user ) );
}
row( 'author_aliases', array( 'author_id' => 3, 'alias_name' => 'A. Pen' ) );
item( 1 );
item( 2 );
row( 'item_author_relationships', array( 'item_id' => 1, 'author_id' => 2 ) );
row( 'item_author_relationships', array( 'item_id' => 1, 'author_id' => 2 ) );
row( 'item_author_relationships', array( 'item_id' => 2, 'author_id' => 7 ) );
row( 'item_author_relationships', array( 'item_id' => 2, 'author_id' => 3 ) );
foreach ( array( array( 1, 'a', 'published' ), array( 1, 'b', 'published' ), array( 1, 'b', 'draft' ) ) as list( $version, $entry, $state ) ) {
	row( 'version_toc_authors', array( 'author_id' => 2, 'version_id' => $version, 'toc_entry_id' => $entry, 'entry_state' => $state ) );
}
row( 'version_toc_authors', array( 'author_id' => 5, 'version_id' => 1, 'toc_entry_id' => 'a', 'entry_state' => 'draft' ) );
same(
	array(
		array(
			'people' => array(
				array( 'id' => 1, 'name' => 'Josiah Carter', 'slug' => 'p1', 'network' => false, 'items' => 2, 'entries' => 0 ),
				array( 'id' => 2, 'name' => 'josiah carter', 'slug' => 'p2', 'network' => true, 'items' => 1, 'entries' => 2 ),
			),
			'detail' => array( 'reason' => 'same_name' ),
		),
	),
	rows_of( 'same_person' ),
	'People who may be one, with what names them.'
);
same( array( array( 'people' => array( array( 'id' => 4, 'name' => 'Nobody Uses', 'slug' => 'p4', 'network' => false, 'items' => 0, 'entries' => 0 ) ), 'detail' => array() ) ), rows_of( 'unused_person' ), 'Neither an item nor a list, and no account.' );
same( 7, doctor()->overview( 0, false )['looked_at']['people'], 'Everybody was looked at.' );
same( array(), rows_of( 'odd_name' ), 'Everybody has a name.' );
foreach ( array( 21 => array( '*', 'custom' ), 22 => array( 'Administrator', 'custom' ), 23 => array( "J\u{FFFD}rgen Author", 'custom' ), 24 => array( 'admin', 'network' ), 25 => array( 'Plato', 'custom' ) ) as $id => list( $name, $type ) ) {
	row( 'authors', array( 'id' => $id, 'name' => $name, 'slug' => "p{$id}", 'author_type' => $type, 'entity_type' => 'person', 'network_user_id' => 'network' === $type ? 5 : 0 ) );
}
same( array( 21, 22, 23 ), array_map( static fn( array $row ): int => $row['people'][0]['id'], rows_of( 'odd_name' ) ), 'A name that is none, but not the name of an account.' );
same( 3, array_column( doctor()->overview( 0, false )['checks'], 'found', 'check' )['odd_name'], 'and how many there are.' );
$GLOBALS['wpdb']->pdo->exec( 'DELETE FROM wp_free_library_authors WHERE id > 20' );
$one = doctor()->overview( 1, false );
same( array( 'items' => 1, 'people' => 0 ), $one['looked_at'], 'One item.' );
check( ! array_intersect( Free_Library_Doctor::PEOPLE, array_column( $one['checks'], 'check' ) ), 'People are not part of an item.' );
same( array(), rows_of( 'same_person', 1 ), 'Asked for there, the list is empty.' );

// What the rule of names has to be told: other names, accounts, and what is no person.
library();
foreach ( array(
	array( 1, 'A. Pen', 'custom', 'person', 0 ),
	array( 2, 'Ann Author', 'custom', 'person', 0 ),
	array( 3, 'B. Miller', 'network', 'person', 5 ),
	array( 4, 'Berta Miller', 'network', 'person', 6 ),
	array( 5, 'W. House', 'custom', 'corporate', 0 ),
	array( 6, 'White House', 'custom', 'corporate', 0 ),
) as list( $id, $name, $type, $entity, $user ) ) {
	row( 'authors', array( 'id' => $id, 'name' => $name, 'slug' => "p{$id}", 'author_type' => $type, 'entity_type' => $entity, 'network_user_id' => $user ) );
}
row( 'author_aliases', array( 'author_id' => 2, 'alias_name' => 'A. Pen' ) );
$groups = array();
foreach ( rows_of( 'same_person' ) as $group ) {
	$groups[] = array( array_column( $group['people'], 'id' ), $group['detail']['reason'] );
}
same( array( array( array( 1, 2 ), 'other_name' ) ), $groups, 'A name that somebody else is also known by. Two accounts and two organisations are not one by an initial.' );

// Whoever was looked at: an identifier in common says more than a name, two confirmed people are two.
library();
foreach ( array( 1 => 'Ann Author', 2 => 'A. Penname', 3 => 'Carl Same', 4 => 'Carl Same', 5 => 'Dora Same', 6 => 'Dora Same' ) as $id => $name ) {
	row( 'authors', array( 'id' => $id, 'name' => $name, 'slug' => "p{$id}", 'author_type' => 'custom', 'entity_type' => 'person', 'certainty' => $id < 3 || $id > 4 ? 'probable' : 'confirmed' ) );
}
foreach ( array( array( 1, 'viaf', '12' ), array( 2, 'viaf', '12' ), array( 5, 'wikidata', 'Q1' ), array( 6, 'wikidata', 'Q2' ) ) as list( $id, $scheme, $value ) ) {
	row( 'author_identifiers', array( 'author_id' => $id, 'scheme' => $scheme, 'value' => $value ) );
}
$groups = array();
foreach ( rows_of( 'same_person' ) as $group ) {
	$ids = array_column( $group['people'], 'id' );
	sort( $ids );
	$groups[] = array( $ids, $group['detail']['reason'] );
}
same( array( array( array( 1, 2 ), 'same_identifier' ) ), $groups, 'What was recorded about people is heeded.' );

// Agents can ask for each check there is, and for no other.
same( array_keys( Free_Library_Doctor::CHECKS ), Free_Library_MCP_Tool_Schemas::DOCTOR_CHECKS, 'The checks that agents are told about.' );

// ------------------------------------------------------------ Who sees what.

library();
row( 'authors', array( 'id' => 1, 'name' => 'Ann Author', 'slug' => 'ann', 'author_type' => 'custom', 'entity_type' => 'person' ) );
$bare = array( 'thumbnail_path' => '' );
item( 1, 'periodical', $bare );
item( 2, 'periodical-issue', $bare + array( 'parent_id' => 1, 'part_detail_2' => '1' ) );
item( 3, 'periodical-issue', $bare + array( 'parent_id' => 2, 'part_detail_2' => '2' ) );
item( 4, 'book', $bare );
item( 5, 'book', $bare + array( 'status' => 'draft' ) );
item( 6, 'book', $bare + array( 'status' => 'pending' ) );
item( 7, 'book', $bare + array( 'status' => 'trash' ) );
item( 8, 'book', $bare + array( 'lms_mode' => 1, 'extra_data' => '{"lms_course_id":3,"lms_sync_mode":"owned"}' ) );
item( 9, 'book', $bare + array( 'is_recommendation' => 1, 'extra_data' => '{"recommendation_v1":{"schema_version":1,"kind":"editorial"}}' ) );
same( 'editorial', Free_Library_Recommendations::kind( array( 'is_recommendation' => 1, 'extra_data' => '{"recommendation_v1":{"schema_version":1,"kind":"editorial"}}' ) ), 'The test has an editorial selection.' );
// A course flag alone is not ownership.
item( 10, 'book', $bare + array( 'lms_mode' => 1 ) );
same( array( 1, 2, 3, 4, 10 ), ids( 'no_cover' ), 'Published items that the person may edit.' );
same( array( 1, 2, 3, 4, 5, 6, 10 ), array_keys( found( 'no_cover', 0, true ) ), 'With drafts, also those waiting.' );
same( array( 1, 2, 3 ), array_keys( found( 'no_cover', 1 ) ), 'An item and everything below it.' );
same( 3, doctor()->overview( 1, false )['looked_at']['items'], 'Only those were looked at.' );
foreach ( array( 7, 8, 9, 99 ) as $id ) {
	foreach ( array( doctor()->overview( $id, false ), doctor()->findings( 'no_cover', $id, false, 1, 50 ), doctor()->findings( 'same_person', $id, false, 1, 50 ) ) as $answer ) {
		same( array( 'doctor_item_not_found', array( 'status' => 404 ) ), array( $answer->get_error_code(), $answer->get_error_data() ), "Item {$id} is not found." );
	}
}

// Private files of members are theirs, also before an administrator.
library();
row( 'authors', array( 'id' => 1, 'name' => 'Ann Author', 'slug' => 'ann', 'author_type' => 'custom', 'entity_type' => 'person' ) );
item( 1, 'periodical', $bare + array( 'visibility' => 'private', 'author_id' => 5, 'title' => 'Secret 1890' ) );
item( 2, 'periodical-issue', $bare + array( 'parent_id' => 1, 'part_detail_2' => '1' ) );
item( 3, 'periodical', $bare );
item( 4, 'periodical-issue', $bare + array( 'parent_id' => 3, 'part_detail_2' => '1' ) );
item( 5, 'periodical-issue', $bare + array( 'parent_id' => 3, 'part_detail_2' => '1', 'visibility' => 'private', 'title' => 'Secret issue' ) );
item( 6, 'periodical-issue', $bare + array( 'parent_id' => 1, 'part_detail_2' => '2', 'date_display' => '1950' ) );
version( 1006, 6, array( 'original_filename' => 'issue-1890.pdf' ) );
same( 1, $GLOBALS['user'], 'The administrator is not the owner.' );
$overview = doctor()->overview( 0, false );
same( 4, $overview['looked_at']['items'], 'Private items of others are not looked at.' );
same( array( 2, 3, 4, 6 ), ids( 'no_cover' ), 'They are no finding.' );
same( 0, counts()['same_number'], 'Nor a twin.' );
same( null, rows_of( 'no_cover' )[0]['item']['parent'], 'Nor named as a parent.' );
same( array( 1950 ), found( 'file_year' )[6]['item_years'], 'Their titles give no years, which would give them away.' );
check( ! str_contains( json_encode( array_map( 'rows_of', array_diff( array_keys( Free_Library_Doctor::CHECKS ), Free_Library_Doctor::PEOPLE ) ) ), 'Secret' ), 'No title of theirs is in any answer.' );
foreach ( array( doctor()->overview( 1, false ), doctor()->findings( 'no_cover', 1, false, 1, 50 ) ) as $answer ) {
	same( 'doctor_item_not_found', $answer->get_error_code(), 'Asked for by number, it is not found.' );
}
$GLOBALS['user'] = 5;
same( array( 1, 2, 3, 4, 5, 6 ), ids( 'no_cover' ), 'The owner sees their own.' );
same( array( 4, 5 ), ids( 'same_number' ), 'With the twin.' );
same( 3, count( found( 'no_cover', 1 ) ), 'And what is below it.' );

// ------------------------------------------------------------ A read that fails.

library();
row( 'authors', array( 'id' => 1, 'name' => 'Ann Author', 'slug' => 'ann', 'author_type' => 'custom', 'entity_type' => 'person' ) );
sound( 1 );
$GLOBALS['wpdb']->pdo->exec( "CREATE TABLE {$links} (item_version_id INTEGER, link_state TEXT, link_mode TEXT)" );
doctor()->overview( 0, false );
$read = $GLOBALS['wpdb']->queries;
check( count( $read ) >= 10, 'The overview reads.' );
foreach ( array( 'SHOW COLUMNS', 'free_library_items`', 'SELECT id, description', 'free_library_terms`', 'item_versions`', 'version_tocs`', 'published_json, published_content_hash', 'item_author_relationships`', 'free_library_authors`', 'author_aliases`', 'version_toc_authors`', 'stored_file_uses`', 'SHOW TABLES', "link_state = 'missing'" ) as $part ) {
	$GLOBALS['wpdb']->fault = $part;
	$answer                 = doctor()->overview( 0, false );
	check( is_wp_error( $answer ), "A failed read of {$part} is no answer." );
	same( array( 'doctor_unavailable', array( 'status' => 503 ) ), array( $answer->get_error_code(), $answer->get_error_data() ), 'It says so.' );
}
$GLOBALS['wpdb']->fault = '';

// ------------------------------------------------------------ Time, and the number of queries.

$late = ( new Free_Library_Doctor( 0.0 ) )->overview( 0, false );
same( array( false, 0, 0 ), array( $late['complete'], $late['looked_at']['items'], $late['looked_at']['people'] ), 'A pass out of time says that it did not see everything.' );
same( false, ( new Free_Library_Doctor( 0.0 ) )->findings( 'no_cover', 0, false, 1, 50 )['complete'], 'So does one check.' );

$queries = array();
foreach ( array( 10, 60 ) as $count ) {
	library();
	row( 'authors', array( 'id' => 1, 'name' => 'Ann Author', 'slug' => 'ann', 'author_type' => 'custom', 'entity_type' => 'person' ) );
	for ( $id = 1; $id <= $count; $id++ ) {
		item( $id, 'periodical-issue', array( 'thumbnail_path' => '', 'parent_id' => 1000, 'part_detail_2' => '1' ) );
		$version = version( 1000 + $id, $id );
		if ( $id <= 8 ) {
			contents( $version );
		}
	}
	$GLOBALS['wpdb']->queries = array();
	same( $count, doctor()->overview( 0, false )['looked_at']['items'], 'All were looked at.' );
	$queries[ $count ] = array( count( $GLOBALS['wpdb']->queries ) );
	$GLOBALS['wpdb']->queries = array();
	same( $count, count( rows_of( 'no_cover' ) ), 'All are listed.' );
	$queries[ $count ][] = count( $GLOBALS['wpdb']->queries );
}
same( $queries[10], $queries[60], 'Sixty items take as many queries as ten.' );
// Lists are large, so they are read fifty at a time.
foreach ( range( 9, 60 ) as $id ) {
	contents( array( 'id' => 1000 + $id, 'source_type' => 'local_file', 'source_value' => 'free-library/items/' . ( 1000 + $id ) . '.pdf', 'file_type' => 'pdf', 'original_filename' => 'file-' . ( 1000 + $id ) . '.pdf' ) );
}
$GLOBALS['wpdb']->queries = array();
doctor()->overview( 0, false );
same( 2, count( preg_grep( '/published_json, published_content_hash/', $GLOBALS['wpdb']->queries ) ), 'Sixty lists take two reads.' );

// Descriptions are long, so they are read with their batch and only when asked for.
library();
row( 'authors', array( 'id' => 1, 'name' => 'Ann Author', 'slug' => 'ann', 'author_type' => 'custom', 'entity_type' => 'person' ) );
for ( $id = 1; $id <= 501; $id++ ) {
	item( $id, 'article', array( 'description' => 501 === $id ? '' : '<p>Words.</p>' ) );
}
$GLOBALS['wpdb']->queries = array();
same( array( 501 ), ids( 'no_description' ), 'Found in the second batch.' );
same( 2, count( preg_grep( '/^SELECT id, description FROM/', $GLOBALS['wpdb']->queries ) ), 'One read for each batch.' );
same( array(), preg_grep( '/^SELECT (\*|.*, description)[ ,].*free_library_items`/', array_diff( $GLOBALS['wpdb']->queries, preg_grep( '/^SELECT id, description FROM/', $GLOBALS['wpdb']->queries ) ) ), 'No other read takes descriptions.' );
$GLOBALS['wpdb']->queries = array();
ids( 'no_cover' );
same( array(), preg_grep( '/description/', preg_grep( '/free_library_items`/', $GLOBALS['wpdb']->queries ) ), 'Another check reads none.' );

// Time ends between batches. An item that was not reached is still there.
$GLOBALS['wpdb']->queries = array();
$late                     = ( new Free_Library_Doctor( 0.0 ) )->overview( 0, false );
same( array( false, 0 ), array( $late['complete'], $late['looked_at']['items'] ), 'Nothing is judged from a part of the items.' );
same( 1, count( preg_grep( '/WHERE id > /', $GLOBALS['wpdb']->queries ) ), 'No further batch is read.' );
$late = ( new Free_Library_Doctor( 0.0 ) )->overview( 501, false );
check( is_array( $late ) && false === $late['complete'], 'An item beyond what was read is not called missing.' );
$late = ( new Free_Library_Doctor( 0.0 ) )->findings( 'no_description', 501, false, 1, 50 );
check( is_array( $late ) && false === $late['complete'], 'Nor for one check.' );
same( 'doctor_item_not_found', ( new Free_Library_Doctor( 0.0 ) )->overview( 999, false )->get_error_code(), 'One that is not there still is.' );

// The column of an old installation may be gone.
library();
row( 'authors', array( 'id' => 1, 'name' => 'Ann Author', 'slug' => 'ann', 'author_type' => 'custom', 'entity_type' => 'person' ) );
$GLOBALS['wpdb']->pdo->exec( 'ALTER TABLE wp_free_library_items DROP COLUMN youtube_id' );
item( 1, 'video' );
same( array( 1 ), ids( 'no_file' ), 'Without it the items are read all the same.' );

// Many files and names are counted, and five are named.
library();
row( 'authors', array( 'id' => 1, 'name' => 'Ann Author', 'slug' => 'ann', 'author_type' => 'custom', 'entity_type' => 'person' ) );
item( 1 );
foreach ( range( 1, 7 ) as $number ) {
	version( $number, 1, array( 'readiness_status' => 'failed' ) );
}
contents( version( 8, 1 ), array_map( static fn( $number ) => array( 'name' => "Writer {$number}", 'role' => 'author' ), range( 1, 7 ) ) );
same( array( 5, 7 ), array( count( found( 'file_waiting' )[1]['files'] ), found( 'file_waiting' )[1]['count'] ), 'Files.' );
same( array( 5, 7 ), array( count( found( 'contents_names' )[1]['names'] ), found( 'contents_names' )[1]['count'] ), 'Names.' );

// ------------------------------------------------------------ The route.

library();
row( 'authors', array( 'id' => 1, 'name' => 'Ann Author', 'slug' => 'ann', 'author_type' => 'custom', 'entity_type' => 'person' ) );
item( 1, 'book', array( 'thumbnail_path' => '' ) );
$controller = new Free_Library_REST_Doctor_Controller();
$controller->register_routes();
$route = $GLOBALS['routes']['free-library/v1/doctor'];
same( 'GET', $route[0]['methods'], 'It only reads.' );
same( true, call_user_func( $route[0]['permission_callback'] ), 'Editors may ask.' );
$GLOBALS['editor'] = false;
same( false, call_user_func( $route[0]['permission_callback'] ), 'Others may not.' );
$service = new Free_Library_Doctor();
foreach ( array( $service->overview( 0, false ), $service->findings( 'unused_person', 0, false, 1, 50 ) ) as $answer ) {
	same( array( 'rest_forbidden', array( 'status' => 403 ) ), is_wp_error( $answer ) ? array( $answer->get_error_code(), $answer->get_error_data() ) : null, 'Nor does the service answer them.' );
}
$GLOBALS['editor'] = true;
foreach ( array(
	array( 'check' => 'nothing' ),
	array( 'check' => array( 'no_cover' ) ),
	array( 'item' => '0' ),
	array( 'item' => 'one' ),
	array( 'drafts' => 'yes' ),
	array( 'drafts' => array() ),
	array( 'page' => '0' ),
	array( 'per_page' => '101' ),
) as $params ) {
	$answer = $controller->get_findings( new Test_Request( $params ) );
	check( is_wp_error( $answer ), 'Refused: ' . json_encode( $params ) );
	same( array( 'doctor_invalid_request', array( 'status' => 400 ) ), array( $answer->get_error_code(), $answer->get_error_data() ), 'As a request that cannot be understood.' );
}
$answer = $controller->get_findings( new Test_Request() );
same( array( 200, 1 ), array( $answer->status, $answer->data['looked_at']['items'] ), 'Without a check, the overview.' );
$answer = $controller->get_findings( new Test_Request( array( 'check' => 'no_cover', 'item' => '1', 'drafts' => 'true', 'page' => '1', 'per_page' => '100' ) ) );
same( array( 200, 1 ), array( $answer->status, $answer->data['total'] ), 'With one, its rows.' );
same( 200, $controller->get_findings( new Test_Request( array( 'drafts' => false ) ) )->status, 'A boolean is one too.' );
same( array( 'Cache-Control' => 'private, no-store' ), $controller->keep_private( new WP_REST_Response(), null, new Test_Request() )->headers, 'Never cached.' );
same( array(), $controller->keep_private( new WP_REST_Response(), null, new Test_Request( array(), '/free-library/v1/items' ) )->headers, 'Other routes are left alone.' );

echo "Library Doctor contract passed: {$assertions} assertions.\n";

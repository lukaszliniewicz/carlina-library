<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Standalone contract with its own small doubles.
/**
 * The index of published contents entries and the search of them (ADR-0203).
 *
 * The classes under test are real, as are the catalogue query and the access
 * policy, and they run their SQL against SQLite in memory. WordPress is a double.
 *
 * @package FreeLibraryTests
 */

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'FREE_LIBRARY_PREFIX', 'free_library' );

$GLOBALS['principal'] = array( 'id' => 0, 'member' => false, 'editor' => false, 'groups' => array() );
$GLOBALS['options']   = array( 'free_library_page_id' => 7 );
$GLOBALS['routes']    = array();
$GLOBALS['cron']      = array();

class WP_Error {
	public function __construct( private $code = '', private $message = '', private $data = array() ) {}
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
	public function get_error_data() { return $this->data; }
}
class WP_REST_Response {
	public $headers = array();
	public function __construct( public $data = null, public $status = 200 ) {}
	public function header( $name, $value ) { $this->headers[ $name ] = $value; }
}
class WP_REST_Server {
	const READABLE  = 'GET';
	const CREATABLE = 'POST';
	const EDITABLE  = 'PUT';
}
class Test_Request {
	public function __construct( private array $params ) {}
	public function get_params() { return $this->params; }
	public function get_param( $name ) { return $this->params[ $name ] ?? null; }
}

/** The part of wpdb these classes use, on SQLite, answering as WordPress does. */
final class Test_WPDB {
	public $prefix      = 'wp_';
	public $last_error  = '';
	public $last_result = array();
	/** Part of a query that fails. */
	public $fault          = '';
	public $fault_message  = 'the server has gone away';
	private $in_transaction = false;
	public PDO $pdo;

	public function __construct() {
		$options   = array( PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_STRINGIFY_FETCHES => true );
		$modern    = method_exists( PDO::class, 'connect' );
		$this->pdo = $modern ? PDO::connect( 'sqlite::memory:', null, null, $options ) : new PDO( 'sqlite::memory:', null, null, $options );
		$define    = array( $this->pdo, $modern ? 'createFunction' : 'sqliteCreateFunction' );
		// MySQL's LIKE: no case, and a backslash before a sign that stands for itself.
		$define(
			'like',
			static function ( $pattern, $value ) {
				if ( null === $value ) {
					return null;
				}
				$expression = '';
				preg_match_all( '/\\\\.|./su', (string) $pattern, $parts );
				foreach ( $parts[0] as $part ) {
					$expression .= '%' === $part ? '.*' : ( '_' === $part ? '.' : preg_quote( substr( $part, strlen( $part ) > 1 && '\\' === $part[0] ? 1 : 0 ), '/' ) );
				}
				return (int) preg_match( '/^' . $expression . '$/isu', (string) $value );
			},
			2
		);
		$define( 'REGEXP', static fn( $pattern, $value ) => (int) preg_match( '#' . $pattern . '#', (string) $value ), 2 );
		$define( 'IF', static fn( $when, $then, $otherwise ) => $when ? $then : $otherwise, 3 );
		$define( 'GREATEST', static fn( ...$values ) => max( $values ), -1 );
		$define( 'JSON_UNQUOTE', static fn( $value ) => $value, 1 );
		$define( 'JSON_CONTAINS_PATH', static fn( $json, $mode, $path ) => (int) array_key_exists( substr( $path, 2 ), (array) json_decode( (string) $json, true ) ), 3 );
	}
	public function prepare( $query, ...$args ) {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		return preg_replace_callback(
			'/%[dsi]/',
			function ( $found ) use ( &$args ) {
				if ( array() === $args ) {
					throw new RuntimeException( 'Too few values for a query.' );
				}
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
	/** What another request does just before the statement which reads the published lists. */
	public ?Closure $meanwhile = null;
	/** Reads made, to see that a page costs a fixed number. */
	public int $reads = 0;
	private function run( string $sql ): ?array {
		++$this->reads;
		$this->last_error = '';
		if ( $this->meanwhile && str_contains( $sql, 'published_json, published_content_hash' ) ) {
			$other           = $this->meanwhile;
			$this->meanwhile = null;
			$other();
		}
		if ( '' !== $this->fault && str_contains( $sql, $this->fault ) ) {
			$this->last_error = $this->fault_message;
			return null;
		}
		if ( preg_match( '/^SHOW TABLES LIKE (.+)$/', $sql, $m ) ) {
			$sql = 'SELECT name FROM sqlite_master WHERE name = ' . str_replace( '\\', '', $m[1] );
		} elseif ( preg_match( '/^SHOW COLUMNS FROM `(\w+)`$/', $sql, $m ) ) {
			$sql = "SELECT name AS Field FROM pragma_table_info('{$m[1]}')";
		} elseif ( preg_match( '/^SHOW INDEX FROM `(\w+)` WHERE Key_name/', $sql, $m ) ) {
			$sql = "SELECT 'PRIMARY' AS Key_name, name AS Column_name, pk AS Seq_in_index, 0 AS Non_unique FROM pragma_table_info('{$m[1]}') WHERE pk > 0 ORDER BY pk";
		}
		$statement = $this->pdo->query( str_replace( ' FOR UPDATE', '', $sql ) );
		return $statement->fetchAll( PDO::FETCH_ASSOC );
	}
	/** The connection as WordPress holds it, and before which insert into the index it is lost. */
	public object $dbh;
	public int $lost_before = 0;
	/** Or whether it is lost with the next COMMIT, which then commits nothing. */
	public bool $lost_at_commit = false;
	public function query( $sql ) {
		$this->last_error = '';
		$lost = str_starts_with( $sql, 'INSERT INTO `wp_free_library_version_toc_entries`' ) && $this->lost_before > 0 && 0 === --$this->lost_before;
		if ( $lost || ( $this->lost_at_commit && 'COMMIT' === $sql ) ) {
			// WordPress connects again and repeats the statement there, outside any transaction.
			$this->pdo->exec( 'ROLLBACK' );
			$this->in_transaction = false;
			$this->dbh            = (object) array( 'thread_id' => $this->dbh->thread_id + 1 );
		}
		if ( '' !== $this->fault && str_contains( $sql, $this->fault ) ) {
			$this->last_error = $this->fault_message;
			return false;
		}
		if ( 'START TRANSACTION' === $sql ) {
			$this->pdo->exec( 'BEGIN' );
			$this->in_transaction = true;
			return 0;
		}
		if ( preg_match( '/^(COMMIT|ROLLBACK)/', $sql, $m ) ) {
			if ( $this->in_transaction ) {
				$this->pdo->exec( $m[1] );
			}
			$this->in_transaction = false;
			return 0;
		}
		// Outside a transaction MySQL forgets a savepoint at once.
		if ( str_starts_with( $sql, 'SAVEPOINT' ) ) {
			return 0;
		}
		if ( str_starts_with( $sql, 'RELEASE SAVEPOINT' ) ) {
			return $this->in_transaction ? 0 : $this->refuse( 'savepoint does not exist' );
		}
		if ( preg_match( '/^\s*(SELECT|SHOW)/', $sql ) ) {
			$this->last_result = array_map( static fn( $row ) => (object) $row, $this->run( $sql ) );
			return count( $this->last_result );
		}
		return $this->pdo->exec( $sql );
	}
	private function refuse( string $why ): bool {
		$this->last_error = $why;
		return false;
	}
	public function get_results( $sql, $output = null ) {
		$rows = $this->run( $sql ) ?? array();
		return ARRAY_A === $output ? $rows : array_map( static fn( $row ) => (object) $row, $rows );
	}
	public function get_row( $sql, $output = null ) {
		if ( str_starts_with( $sql, 'SHOW ERRORS' ) ) {
			return array( 'Code' => '1305' );
		}
		return $this->get_results( $sql, $output )[0] ?? null;
	}
	public function get_var( $sql ) {
		if ( 'SELECT @@SESSION.autocommit' === $sql ) {
			return '1';
		}
		$row = $this->run( $sql )[0] ?? null;
		return null === $row ? null : reset( $row );
	}
	public function get_col( $sql ) { return array_map( static fn( $row ) => reset( $row ), $this->run( $sql ) ?? array() ); }
	public function insert( $table, $row ) {
		$statement = $this->pdo->prepare( "INSERT INTO {$table} (" . implode( ',', array_keys( $row ) ) . ') VALUES (' . implode( ',', array_fill( 0, count( $row ), '?' ) ) . ')' );
		return $statement->execute( array_values( $row ) ) ? 1 : false;
	}
	public function update( $table, $data, $where ) {
		$set       = implode( ',', array_map( static fn( $name ) => "{$name} = ?", array_keys( $data ) ) );
		$match     = implode( ' AND ', array_map( static fn( $name ) => "{$name} = ?", array_keys( $where ) ) );
		$statement = $this->pdo->prepare( "UPDATE {$table} SET {$set} WHERE {$match}" );
		$statement->execute( array_merge( array_values( $data ), array_values( $where ) ) );
		return $statement->rowCount();
	}
	public function delete( $table, $where ) {
		if ( '' !== $this->fault && str_contains( "DELETE FROM {$table}", $this->fault ) ) {
			return false;
		}
		$statement = $this->pdo->prepare( "DELETE FROM {$table} WHERE " . implode( ' AND ', array_map( static fn( $name ) => "{$name} = ?", array_keys( $where ) ) ) );
		$statement->execute( array_values( $where ) );
		return $statement->rowCount();
	}
	public function esc_like( $text ) { return addcslashes( (string) $text, '_%\\' ); }
	public function suppress_errors( $suppress = true ) { return false; }
}

function __( $text ) { return $text; }
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function get_option( $name, $fallback = false ) { return $GLOBALS['options'][ $name ] ?? $fallback; }
function update_option( $name, $value ) { $GLOBALS['options'][ $name ] = $value; return true; }
function sanitize_text_field( $value ) { return trim( preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( (string) $value ) ) ); }
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $value ) ); }
function wp_strip_all_tags( $value ) { return strip_tags( (string) $value ); }
function wp_json_encode( $value, $flags = 0 ) { return json_encode( $value, $flags ); }
function rest_sanitize_boolean( $value ) { return ! in_array( $value, array( false, 'false', '0', 0 ), true ) && (bool) $value; }
function esc_sql( $value ) { return addslashes( (string) $value ); }
function absint( $value ) { return abs( (int) $value ); }
function current_time() { return '2026-01-01 00:00:00'; }
function add_action() {}
function add_filter() {}
function wp_next_scheduled( $hook ) { return $GLOBALS['cron'][ $hook ] ?? false; }
function wp_schedule_single_event( $at, $hook ) { $GLOBALS['cron'][ $hook ] = $at; return true; }
function register_rest_route( $namespace, $route, $definitions ) { $GLOBALS['routes'][ $namespace . $route ] = $definitions; }
function get_current_user_id() { return $GLOBALS['principal']['id']; }
function is_user_logged_in() { return $GLOBALS['principal']['id'] > 0; }
function current_user_can() { return $GLOBALS['principal']['editor']; }
function free_library_current_user_has_member_access() { return $GLOBALS['principal']['member']; }
function free_library_is_editor_or_admin() { return $GLOBALS['principal']['editor']; }
function free_library_can_user_access_item( $item, $type = 'view', $token = '' ) { return Free_Library_Policy_Service::allows_legacy_item_access( $item, $type, $token ); }
function free_library_user_can_edit_item( $item = null ) { return $GLOBALS['principal']['editor'] || in_array( (int) ( $item->id ?? 0 ), $GLOBALS['principal']['edits'] ?? array(), true ); }
function groups_is_user_member( $user, $group ) { return in_array( (int) $group, $GLOBALS['principal']['groups'], true ); }
function groups_get_user_groups() { return array( 'groups' => $GLOBALS['principal']['groups'] ); }
function free_library_normalize_language_code( $value, $fallback = 'und' ) { $value = strtolower( trim( (string) $value ) ); return '' === $value ? $fallback : $value; }
function free_library_variant_player_feature_enabled() { return false; }
function free_library_contents_format_for_version() { return 'pdf'; }
function get_permalink() { return 'https://library.example.test/library/'; }
function trailingslashit( $url ) { return rtrim( $url, '/' ) . '/'; }
function user_trailingslashit( $url ) { return trailingslashit( $url ); }

final class Free_Library_REST_API {
	public static function instance() { return new self(); }
	public function get_namespace() { return 'free-library/v1'; }
}
/** Titles in another language, as the localisation service hands them out. */
final class Free_Library_Localization_Service {
	public function prepare_decoration_batch( array $ids, $language = '' ) {
		return array(
			'decorate' => static function ( array $data ) use ( $language ) {
				if ( 'de' === $language && 1 === $data['id'] ) {
					$data['title'] = 'Berliner Kongress';
				}
				return $data;
			},
		);
	}
}

$root = dirname( __DIR__ ) . '/free-library/includes/';
require_once $root . 'class-free-library-database.php';
require_once $root . 'core/class-free-library-transaction-state.php';
require_once $root . 'core/class-free-library-search-query.php';
require_once $root . 'core/class-free-library-lms-projection-classifier.php';
require_once $root . 'core/class-free-library-lms-adapter.php';
require_once $root . 'core/class-free-library-policy-service.php';
require_once $root . 'core/class-free-library-anonymous-index-query-spec.php';
require_once $root . 'services/class-free-library-item-read-service.php';
require_once $root . 'services/class-free-library-version-toc-service.php';
require_once $root . 'services/class-free-library-contents-index.php';
require_once $root . 'services/class-free-library-contents-search.php';
require_once $root . 'services/class-free-library-contributions.php';
require_once $root . 'free-library-public-discovery.php';
require_once $root . 'free-library-public-fallback.php';
require_once $root . 'rest-api/class-free-library-rest-tocs-controller.php';

$GLOBALS['wpdb'] = new Test_WPDB();
$db              = $GLOBALS['wpdb'];
$db->dbh         = (object) array( 'thread_id' => 1 );
foreach (
	array(
		"items (id INTEGER PRIMARY KEY, parent_id INT DEFAULT 0, title TEXT, slug TEXT, description TEXT DEFAULT '', item_author TEXT DEFAULT '', author_id INT DEFAULT 99, status TEXT DEFAULT 'publish', visibility TEXT DEFAULT 'public', sharing_token TEXT DEFAULT '', access_level TEXT DEFAULT 'public', lms_mode INT DEFAULT 0, extra_data TEXT DEFAULT '', is_recommendation INT DEFAULT 0, is_unlisted INT DEFAULT 0, language_code TEXT DEFAULT 'en', date_display TEXT DEFAULT '', date_start TEXT, tags TEXT DEFAULT '')",
		"item_versions (id INTEGER PRIMARY KEY, item_id INT, source_type TEXT DEFAULT 'local_file', source_value TEXT DEFAULT 'a.pdf', source_hash TEXT DEFAULT '', is_encrypted INT DEFAULT 0, file_type TEXT DEFAULT 'application/pdf', original_filename TEXT DEFAULT 'a.pdf', language_code TEXT DEFAULT 'en', is_primary INT DEFAULT 1, readiness_status TEXT DEFAULT 'ready', version_role TEXT DEFAULT 'main', source_metadata TEXT)",
		'version_tocs (version_id INTEGER PRIMARY KEY, content_revision INT DEFAULT 1, draft_json TEXT, draft_source_kind TEXT, draft_source_fingerprint TEXT, draft_content_hash TEXT, draft_warnings_json TEXT, draft_updated_by INT, draft_updated_at TEXT, published_json TEXT, published_source_kind TEXT, published_source_fingerprint TEXT, published_content_hash TEXT, published_by INT, published_at TEXT, date_created TEXT, date_modified TEXT)',
		'version_toc_authors (id INTEGER PRIMARY KEY, version_id INT, toc_entry_id TEXT, author_id INT, author_role TEXT, entry_state TEXT, display_name TEXT, date_created TEXT, date_modified TEXT)',
		'version_toc_entries (id INTEGER PRIMARY KEY, version_id INT, toc_entry_id TEXT, position INT, label TEXT, names TEXT, page INT, page_label TEXT, content_hash TEXT, UNIQUE (version_id, toc_entry_id))',
		// As MySQL, a deleted row's ID is not given again.
		'version_toc_contributions (id INTEGER PRIMARY KEY AUTOINCREMENT, version_id INT, toc_entry_id TEXT, genre TEXT DEFAULT \'\', work_id INT, date_created TEXT, date_modified TEXT, UNIQUE (version_id, toc_entry_id))',
		'authors (id INTEGER PRIMARY KEY, name TEXT, slug TEXT)',
		'author_aliases (author_id INT, alias_name TEXT)',
		'item_author_relationships (item_id INT, author_id INT, author_role TEXT, display_name TEXT)',
		'terms (term_id INTEGER PRIMARY KEY, name TEXT, slug TEXT, taxonomy TEXT, show_in_catalogue INT, is_subsidiary INT)',
		'term_relationships (item_id INT, term_id INT)',
		'collections (id INTEGER PRIMARY KEY, author_id INT, visibility TEXT, bp_group_id INT, sharing_token TEXT)',
		'collection_relationships (collection_id INT, item_id INT)',
		'shared_access (user_id INT, entity_type TEXT, entity_id INT)',
	) as $table
) {
	$db->pdo->exec( 'CREATE TABLE wp_free_library_' . $table );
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
	check( $expected === $actual, $message . "\n  expected " . json_encode( $expected ) . "\n  got      " . json_encode( $actual ) );
}
function put( string $table, array $row ): void {
	$GLOBALS['wpdb']->insert( 'wp_free_library_' . $table, $row );
}
function value( string $sql ) {
	return $GLOBALS['wpdb']->get_var( $sql );
}
function as_visitor() { $GLOBALS['principal'] = array( 'id' => 0, 'member' => false, 'editor' => false, 'groups' => array() ); }
function as_member( array $groups = array() ) { $GLOBALS['principal'] = array( 'id' => 3, 'member' => true, 'editor' => false, 'groups' => $groups ); }
function as_editor() { $GLOBALS['principal'] = array( 'id' => 1, 'member' => true, 'editor' => true, 'groups' => array() ); }

function item( int $id, array $row = array(), int $type = 1 ): void {
	put( 'items', $row + array( 'id' => $id, 'title' => "Volume {$id}", 'slug' => "volume-{$id}" ) );
	put( 'term_relationships', array( 'item_id' => $id, 'term_id' => $type ) );
}
function entry( string $label, array $contributors = array(), int $page = 1, array $children = array(), string $page_label = '' ): array {
	$target = array( 'type' => 'pdf', 'page' => $page ) + ( '' === $page_label ? array() : array( 'page_label' => $page_label ) );
	return array( 'label' => $label, 'contributors' => $contributors, 'target' => $target, 'children' => $children );
}
function by( string $name, int $author = 0 ): array {
	return array( 'name' => $name, 'role' => 'author' ) + ( $author ? array( 'author_id' => $author ) : array() );
}
/** A version whose list is published, written as publication leaves it. */
function volume( int $version, int $item, array $entries, array $row = array() ): void {
	put( 'item_versions', $row + array( 'id' => $version, 'item_id' => $item ) );
	republish( $version, $entries );
}
function republish( int $version, array $entries ): void {
	global $wpdb;
	$service = new Free_Library_Version_TOC_Service();
	$list    = $service->canonicalize_entries( $entries );
	check( ! is_wp_error( $list ), 'the fixture list is a valid one' );
	$json = json_encode( $list, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	$row  = $wpdb->get_row( "SELECT * FROM wp_free_library_item_versions WHERE id = {$version}" );
	$wpdb->pdo->exec( "DELETE FROM wp_free_library_version_tocs WHERE version_id = {$version}" );
	$wpdb->pdo->exec( "DELETE FROM wp_free_library_version_toc_authors WHERE version_id = {$version}" );
	put(
		'version_tocs',
		array(
			'version_id'                   => $version,
			'published_json'               => $json,
			'published_content_hash'       => hash( 'sha256', $json ),
			'published_source_fingerprint' => $service->source_fingerprint( $row ),
		)
	);
	foreach ( $service->collect_canonical_author_links( $list ) as $link ) {
		put( 'version_toc_authors', array( 'version_id' => $version, 'toc_entry_id' => $link['toc_entry_id'], 'author_id' => $link['author_id'], 'author_role' => $link['role'], 'entry_state' => 'published' ) );
	}
}
function refresh_all(): array {
	$result = ( new Free_Library_Contents_Index() )->refresh( 1000 );
	check( ! is_wp_error( $result ), 'the index is written' );
	return $result;
}
function find( array $params ) {
	return ( new Free_Library_Contents_Search() )->find( $params );
}
function answer( array $params ): array {
	$result = find( $params );
	check( ! is_wp_error( $result ), 'the question is answered: ' . ( is_wp_error( $result ) ? $result->get_error_code() : '' ) );
	return $result;
}
/** The items hit, as sorted IDs, one for each entry. */
function hits( array $params ): array {
	$ids = array_map( static fn( $entry ) => $entry['item']['id'], answer( $params + array( 'per_page' => 50 ) )['entries'] );
	sort( $ids );
	return $ids;
}
function labels( array $params ): array {
	return array_column( answer( $params + array( 'per_page' => 50 ) )['entries'], 'label' );
}

// Types: books and periodicals are catalogued, issues are parts.
put( 'terms', array( 'term_id' => 1, 'name' => 'Book', 'slug' => 'book', 'taxonomy' => 'type', 'show_in_catalogue' => 1, 'is_subsidiary' => 0 ) );
put( 'terms', array( 'term_id' => 2, 'name' => 'Periodical Issue', 'slug' => 'periodical-issue', 'taxonomy' => 'type', 'show_in_catalogue' => 0, 'is_subsidiary' => 1 ) );
put( 'terms', array( 'term_id' => 3, 'name' => 'Peace', 'slug' => 'peace', 'taxonomy' => 'content_category', 'show_in_catalogue' => 1, 'is_subsidiary' => 0 ) );
put( 'authors', array( 'id' => 5, 'name' => 'J. Elm Carter', 'slug' => 'j-elm-carter' ) );
put( 'author_aliases', array( 'author_id' => 5, 'alias_name' => 'Josiah Carter' ) );

// The proceedings: a PDF and an EPUB with the same list.
item( 1, array( 'title' => 'Berlin Congress', 'date_display' => '1910', 'date_start' => '1910-01-01 00:00:00' ) );
put( 'term_relationships', array( 'item_id' => 1, 'term_id' => 3 ) );
$proceedings = array(
	entry(
		'Part one',
		array(),
		1,
		array(
			entry( 'Religion and liberty', array( by( 'J. E. Carter', 5 ) ), 63, array(), '47' ),
			entry( 'Peace and war', array( by( 'Anna Smith' ) ), 70 ),
		)
	),
	entry( 'Liberty, a reply', array( by( 'Peter Jones' ) ), 80 ),
);
volume( 11, 1, $proceedings );
volume( 12, 1, $proceedings, array( 'file_type' => 'application/epub+zip', 'original_filename' => 'a.epub', 'is_primary' => 0 ) );

// One item for each rule of who finds what, each with one entry about liberty.
item( 2, array( 'status' => 'draft' ) );
item( 3, array( 'visibility' => 'private' ) );
item( 4, array( 'is_unlisted' => 1 ) );
item( 5, array( 'access_level' => 'members_only' ) );
item( 6, array( 'lms_mode' => 2, 'extra_data' => '{"lms_course_id":8,"lms_sync_mode":"owned"}' ) );
item( 7, array( 'title' => 'The Inquirer' ) );
item( 8, array( 'parent_id' => 7, 'title' => 'Number 4' ), 2 );
item( 9, array( 'visibility' => 'private', 'title' => 'Private periodical' ) );
item( 10, array( 'parent_id' => 9 ), 2 );
foreach ( array( 2, 3, 4, 5, 6, 8, 10 ) as $id ) {
	volume( 100 + $id, $id, array( entry( "Liberty in volume {$id}" ) ) );
}
put( 'collections', array( 'id' => 1, 'author_id' => 99, 'visibility' => 'private', 'bp_group_id' => 10 ) );
put( 'collection_relationships', array( 'collection_id' => 1, 'item_id' => 3 ) );

// Nothing is found before the index is written.
as_visitor();
same( array(), hits( array( 'search' => 'liberty' ) ), 'an entry is not found before it is indexed' );

// The batch is bounded, and says what is left.
check( empty( $GLOBALS['options'][ Free_Library_Contents_Index::READY ] ), 'nobody joins an index that was never read' );
$first = ( new Free_Library_Contents_Index() )->refresh( 2 );
same( 1, $GLOBALS['options'][ Free_Library_Contents_Index::READY ] ?? 0, 'from the first run on it is there to be joined' );
same( array( 'done' => 2, 'left' => 6 ), $first, 'a batch takes what it is given' );
Free_Library_Contents_Index::run();
same( array(), $GLOBALS['cron'], 'a run that finished asks for no other' );
same( array( 'done' => 0, 'left' => 0 ), refresh_all(), 'every list that is shown is indexed' );
same( '0', (string) value( 'SELECT COUNT(*) FROM wp_free_library_version_toc_entries WHERE version_id = 12' ), 'the EPUB of a volume that shows the list of its PDF has no rows' );
same( '4', (string) value( 'SELECT COUNT(*) FROM wp_free_library_version_toc_entries WHERE version_id = 11' ), 'a row for each entry, children too' );
same( '0 1 2 3', implode( ' ', $db->get_col( 'SELECT position FROM wp_free_library_version_toc_entries WHERE version_id = 11 ORDER BY position' ) ), 'in the order of the list' );
same( '47', value( "SELECT page_label FROM wp_free_library_version_toc_entries WHERE version_id = 11 AND label = 'Religion and liberty'" ), 'the page label is kept' );

// Who finds what: an entry is found where its item is found.
same( array( 1, 1, 8 ), hits( array( 'search' => 'liberty' ) ), 'a visitor: public items and the issue of a public periodical' );
as_member();
same( array( 1, 1, 5, 8 ), hits( array( 'search' => 'liberty' ) ), 'a member also finds what is for members' );
as_member( array( 10 ) );
same( array( 1, 1, 3, 5, 8 ), hits( array( 'search' => 'liberty' ) ), 'a group member also finds the group collection' );
as_editor();
same( array( 1, 1, 3, 4, 5, 8, 10 ), hits( array( 'search' => 'liberty' ) ), 'an editor finds private and unlisted, never drafts or course items' );
as_visitor();

// What an answer holds.
$answer = answer( array( 'search' => 'religion liberty' ) );
same( array( 1, 1, 1, true ), array( $answer['total'], $answer['page'], $answer['pages'], $answer['complete'] ), 'PDF and EPUB of one item give one hit' );
$hit = $answer['entries'][0];
same(
	array( 'id', 'version_id', 'label', 'page', 'page_label', 'contributors', 'reader_path', 'item', 'genre', 'also_in' ),
	array_keys( $hit ),
	'the shape of an entry'
);
same( array( 11, 63, '47' ), array( $hit['version_id'], $hit['page'], $hit['page_label'] ), 'the version the item page shows, and the pages' );
same( "/reader/11?toc={$hit['id']}", $hit['reader_path'], 'the reader opens at the entry' );
same( array( 'J. E. Carter', 5, 'j-elm-carter', 'J. Elm Carter' ), array( $hit['contributors'][0]['name'], $hit['contributors'][0]['author_id'], $hit['contributors'][0]['author_slug'], $hit['contributors'][0]['author_name'] ), 'contributors as published, with the person' );
same( array( 'id' => 1, 'title' => 'Berlin Congress', 'slug' => 'volume-1', 'url' => 'https://library.example.test/library/item/volume-1/', 'date_display' => '1910', 'language_code' => 'en', 'parent' => null ), $hit['item'], 'the item it stands in' );
$issue = answer( array( 'search' => '"volume 8"' ) )['entries'][0];
same( array( 'id' => 7, 'title' => 'The Inquirer', 'slug' => 'volume-7', 'url' => 'https://library.example.test/library/item/volume-7/' ), $issue['item']['parent'], 'an issue stands under its periodical' );
same( 'Berliner Kongress', answer( array( 'search' => 'religion', 'lang' => 'de' ) )['entries'][0]['item']['title'], 'the title of the item in the language asked for' );
$db->pdo->exec( "UPDATE wp_free_library_items SET access_level = 'public_view_private_access' WHERE id = 1" );
check( ! array_key_exists( 'reader_path', answer( array( 'search' => 'religion' ) )['entries'][0] ), 'no link into the reader without the right to read' );
$db->pdo->exec( "UPDATE wp_free_library_items SET access_level = 'public' WHERE id = 1" );

// Where words may match.
same( array( 'Religion and liberty' ), labels( array( 'search' => 'carter berlin' ) ), 'a name and the title of the volume find the paper' );
same( array(), hits( array( 'search' => 'berlin congress' ) ), 'the title of the volume alone finds no entry' );
same( array( 'Religion and liberty' ), labels( array( 'search' => 'carter 1910' ) ), 'a name and the date of the volume find the paper' );
same( array(), hits( array( 'search' => '1910' ) ), 'the date alone finds no entry' );
same( array(), labels( array( 'search' => 'liberty 1910', 'search_in' => 'title' ) ), 'titles only: no dates' );
same( array( 'Religion and liberty' ), labels( array( 'search' => '"josiah carter"' ) ), 'an alias finds the person\'s entry' );
same( array( 'Religion and liberty' ), labels( array( 'search' => 'elm' ) ), 'so does the canonical name' );
same( array( 'Peace and war' ), labels( array( 'search' => 'smith' ) ), 'and a name without a person' );
same( array(), labels( array( 'search' => 'elm', 'search_in' => 'title' ) ), 'titles only: no names' );
same( array(), labels( array( 'search' => 'religion', 'search_in' => 'author' ) ), 'names only: no titles' );
same( array( 'Religion and liberty' ), labels( array( 'search' => 'josiah', 'search_in' => 'author' ) ), 'names only: the alias counts' );
same( array(), labels( array( 'search' => 'liberty', 'search_in' => 'description' ) ), 'entries have no description' );
same( array(), labels( array( 'search' => '"liberty and religion"' ) ), 'a phrase keeps its order' );
same( array( 'Peace and war' ), labels( array( 'search' => '"peace and war"' ) ), 'a phrase is found' );
same( array( 'Liberty in volume 8', 'Religion and liberty' ), labels( array( 'search' => 'liberty -reply' ) ), 'an excluded word leaves entries out' );
same( array( 'Liberty, a reply', 'Liberty in volume 8' ), labels( array( 'search' => 'liberty -carter' ) ), 'by a name too' );
$db->pdo->exec( 'UPDATE wp_free_library_items SET date_display = NULL WHERE id = 8' );
same( array( 'Liberty in volume 8' ), labels( array( 'search' => 'liberty -1910' ) ), 'by the date of the volume too, and an undated one stays' );
same( array(), labels( array( 'search' => '100%' ) ), 'a percent sign stands for itself' );

// The filters of the catalogue.
same( array( 1, 1 ), hits( array( 'search' => 'liberty', 'content_category' => 'peace' ) ), 'by category' );
same( array( 8 ), hits( array( 'search' => 'liberty', 'type' => 'periodical-issue' ) ), 'by type' );
same( array(), hits( array( 'search' => 'liberty', 'is_recommendation' => true ) ), 'recommendations only' );
// The language predicate is MySQL's own, so it is only seen to be asked.
$db->fault = 'bibliography_language_codes';
check( is_wp_error( find( array( 'search' => 'liberty', 'available_in' => 'fr' ) ) ), 'by language of the file' );
$db->fault = '';

// A question that matches too many items says that it was cut short.
$cut = ( new Free_Library_Item_Read_Service() )->get_items_with_entries( array(), '1 = 1', array(), 2 );
same( array( 2, false ), array( count( $cut['rows'] ), $cut['complete'] ), 'the limit is said' );

// Order: the title as asked, then its beginning, then holding it, then the rest.
item( 20, array( 'title' => 'Rank', 'date_start' => '1900-01-01 00:00:00' ) );
item( 21, array( 'title' => 'Rank', 'date_start' => '1920-01-01 00:00:00' ) );
item( 22, array( 'title' => 'Rank' ) );
volume( 120, 20, array( entry( 'Harmony' ), entry( 'Harmony of faiths', array(), 2 ), entry( 'On harmony', array( by( 'J. E. Carter', 5 ) ), 3 ) ) );
volume( 121, 21, array( entry( 'On harmony', array( by( 'J. E. Carter', 5 ) ) ) ) );
volume( 122, 22, array( entry( 'On harmony', array( by( 'J. E. Carter', 5 ) ) ) ) );
refresh_all();
$ordered = array_map( static fn( $e ) => $e['label'] . ' ' . $e['item']['id'], answer( array( 'search' => 'harmony' ) )['entries'] );
same( array( 'Harmony 20', 'Harmony of faiths 20', 'On harmony 21', 'On harmony 20', 'On harmony 22' ), $ordered, 'by title, then the newest, the undated last' );
same( array( 'On harmony 20', 'Religion and liberty 1', 'On harmony 21', 'On harmony 22' ), array_map( static fn( $e ) => $e['label'] . ' ' . $e['item']['id'], answer( array( 'author_id' => 5 ) )['entries'] ), 'a person\'s entries, oldest first, the undated last' );
$second = answer( array( 'search' => 'harmony', 'per_page' => 2, 'page' => 2 ) );
same( array( 5, 2, 3, array( 'On harmony', 'On harmony' ) ), array( $second['total'], $second['page'], $second['pages'], array_column( $second['entries'], 'label' ) ), 'the second page' );
same( array(), answer( array( 'search' => 'harmony', 'page' => 9 ) )['entries'], 'past the end' );
$db->pdo->exec( "UPDATE wp_free_library_items SET date_display = 'Spring 1990' WHERE id = 22" );
same( 'On harmony 22', array_map( static fn( $e ) => $e['label'] . ' ' . $e['item']['id'], answer( array( 'search' => 'harmony' ) )['entries'] )[4], 'a printed date that does not begin with a year has no place in the order' );
$db->pdo->exec( "UPDATE wp_free_library_items SET date_display = '1910, second half' WHERE id = 22" );
same( array( 'On harmony 21', 'On harmony 22', 'On harmony 20' ), array_slice( array_map( static fn( $e ) => $e['label'] . ' ' . $e['item']['id'], answer( array( 'search' => 'harmony' ) )['entries'] ), 2 ), 'one that does is read' );
$db->pdo->exec( 'UPDATE wp_free_library_items SET date_display = NULL WHERE id = 22' );
same( array( 'On harmony', 'On harmony', 'On harmony' ), labels( array( 'author_id' => 5, 'search' => 'harmony', 'search_in' => 'title' ) ), 'words and a person together' );
// Several people, as the catalogue's filter chooses them.
$by    = static fn( array $people, array $more = array() ) => array_column( answer( array( 'bibliographic_author_ids' => $people, 'per_page' => 50 ) + $more )['entries'], 'id' );
$first = array_column( answer( array( 'author_id' => 5, 'per_page' => 50 ) )['entries'], 'id' );
same( $first, $by( array( 5 ) ), 'one person chosen in the filter is the person' );
$other = (string) value( "SELECT toc_entry_id FROM wp_free_library_version_toc_entries WHERE version_id = 11 AND label <> 'Religion and liberty' ORDER BY position LIMIT 1" );
put( 'authors', array( 'id' => 41, 'name' => 'Second Person', 'slug' => 'second-person' ) );
put( 'version_toc_authors', array( 'version_id' => 11, 'toc_entry_id' => $other, 'author_id' => 41, 'author_role' => 'author', 'entry_state' => 'published' ) );
same( array( $other ), $by( array( 41 ) ), 'somebody else has something else' );
$both     = $by( array( 41, 5 ) );
$expected = array( ...$first, $other );
sort( $both );
sort( $expected );
same( $expected, $both, 'any of the people chosen, each entry once' );
same( array(), $by( array( 999 ) ), 'nobody has written nothing' );
same( array(), $by( array( 41 ), array( 'search' => 'liberty', 'search_in' => 'title' ) ), 'and together with words' );
$db->pdo->exec( 'DELETE FROM wp_free_library_version_toc_authors WHERE author_id = 41' );

// Whether a person has an entry for this reader.
$has = static fn( int $id ) => ( new Free_Library_Contents_Search() )->has_entries_by( $id );
same( true, $has( 5 ), 'a person named in public lists' );
same( false, $has( 6 ), 'a person named nowhere' );
put( 'authors', array( 'id' => 6, 'name' => 'Hidden Person', 'slug' => 'hidden-person' ) );
republish( 105, array( entry( 'Liberty in volume 5', array( by( 'Hidden Person', 6 ) ) ) ) );
refresh_all();
same( false, $has( 6 ), 'a person named only in what a visitor does not find' );
as_member();
same( true, $has( 6 ), 'and whom a member finds' );
as_visitor();

// A list published again: the old rows are not shown.
republish( 11, array( entry( 'Religion and freedom', array( by( 'J. E. Carter', 5 ) ), 63 ) ) );
same( 0, answer( array( 'search' => 'religion' ) )['total'], 'rows of the old list do not count' );
republish( 108, array( entry( 'Another title altogether' ) ) );
same( 0, answer( array( 'search' => '"volume 8"' ) )['total'], 'in no other volume either' );
refresh_all();
same( array( 'Religion and freedom' ), labels( array( 'search' => 'religion' ) ), 'the new list after a refresh' );

// A file that changed under its list, and what the other file of the item says then.
$index    = new Free_Library_Contents_Index();
$versions = static fn(): array => array_column( answer( array( 'search' => 'religion' ) )['entries'], 'version_id' );
$set      = static fn( string $values, string $ids = '11' ) => $db->pdo->exec( "UPDATE wp_free_library_item_versions SET {$values} WHERE id IN ({$ids})" );
same( array( 11 ), $versions(), 'the list of the PDF is shown' );
$set( "source_value = 'b.pdf'" );
same( array(), $versions(), 'a list that no longer fits its file is not shown' );
same( array( 'done' => 2, 'left' => 0 ), $index->refresh(), 'its rows go and those of the EPUB come' );
same( array( 12 ), $versions(), 'which is shown instead' );
$set( "source_value = 'b.pdf'", '12' );
same( array(), $versions(), 'with none that fits there is no hit' );
same( array( 'done' => 1, 'left' => 0 ), $index->refresh(), 'the last rows go' );
same( '0', (string) value( 'SELECT COUNT(*) FROM wp_free_library_version_toc_entries WHERE version_id IN (11, 12)' ), 'none are left' );
same( array( 'done' => 0, 'left' => 0 ), $index->refresh(), 'and there is nothing more to do' );
$set( "source_value = 'a.pdf'", '11, 12' );
same( array( 'done' => 1, 'left' => 0 ), $index->refresh(), 'a list that fits again is back' );
same( array( 11 ), $versions(), 'and shown' );

// Withdrawn, replaced and superseded files.
foreach ( array( "source_metadata = '{\"reader_withdrawal_v1\":{}}'" => 'withdrawn', "source_metadata = '{\"pdf_replacement\":{\"replaced_by\":12}}'" => 'replaced', "readiness_status = 'superseded'" => 'superseded' ) as $change => $what ) {
	$set( $change );
	same( array(), $versions(), "the list of a {$what} file is not shown" );
	$index->refresh();
	same( array( 12 ), $versions(), 'the next one is' );
	$set( "source_metadata = NULL, readiness_status = 'ready'" );
	$index->refresh();
	same( array( 11 ), $versions(), 'until the file is back' );
}

// A person named only in the list that is not shown is found nowhere, so nobody links to them.
put( 'authors', array( 'id' => 40, 'name' => 'Only Epub', 'slug' => 'only-epub' ) );
republish( 12, array( entry( 'Religion and freedom', array( by( 'Only Epub', 40 ) ), 63 ) ) );
$index->refresh();
same( array( false, '0' ), array( $has( 40 ), (string) value( 'SELECT COUNT(*) FROM wp_free_library_version_toc_entries WHERE version_id = 12' ) ), 'neither on a page nor in the index' );

// The item page takes the same list.
same( array( 11, 12 ), array_map( static fn( $row ) => $row['id'], free_library_order_toc_versions( array( array( 'id' => 12, 'file_type' => 'application/epub+zip', 'is_primary' => 0, 'language_code' => 'en', 'readiness_status' => 'ready' ), array( 'id' => 11, 'file_type' => 'pdf', 'is_primary' => 1, 'language_code' => 'en', 'readiness_status' => 'ready' ) ), 'en' ) ), 'the primary file of the item\'s language first' );

// A list taken away loses its rows.
$db->pdo->exec( 'DELETE FROM wp_free_library_version_tocs WHERE version_id = 122' );
same( array( 'done' => 1, 'left' => 0 ), ( new Free_Library_Contents_Index() )->refresh(), 'a list that is gone is one to handle' );
same( '0', (string) value( 'SELECT COUNT(*) FROM wp_free_library_version_toc_entries WHERE version_id = 122' ), 'its rows are dropped' );

// A list that does not verify is tried once.
$db->pdo->exec( "UPDATE wp_free_library_version_tocs SET published_json = '[{\"label\":\"broken\"}]', published_content_hash = '" . str_repeat( 'a', 64 ) . "' WHERE version_id = 121" );
same( array( 'done' => 1, 'left' => 0 ), ( new Free_Library_Contents_Index() )->refresh(), 'a broken list is handled' );
same( '0', (string) value( 'SELECT COUNT(*) FROM wp_free_library_version_toc_entries WHERE version_id = 121' ), 'and leaves no rows' );
same( array( 'done' => 0, 'left' => 0 ), ( new Free_Library_Contents_Index() )->refresh(), 'and is not tried again' );
republish( 121, array( entry( 'On harmony again' ) ) );
same( array( 'done' => 1, 'left' => 0 ), ( new Free_Library_Contents_Index() )->refresh(), 'until it is published again' );
same( array(), $GLOBALS['options'][ Free_Library_Contents_Index::UNREADABLE ], 'and is forgotten as broken' );

// A row whose list stopped verifying after it was indexed is dropped.
$db->pdo->exec( "UPDATE wp_free_library_version_tocs SET published_json = published_json || ' ' WHERE version_id = 121" );
same( array(), answer( array( 'search' => '"harmony again"' ) )['entries'], 'what is shown is read from the list' );
republish( 121, array( entry( 'On harmony again' ) ) );

// A list published again in the middle of a search says something else under the same ID.
$db->meanwhile = static fn() => republish( 121, array( array_merge( entry( 'On discord' ), array( 'id' => value( 'SELECT toc_entry_id FROM wp_free_library_version_toc_entries WHERE version_id = 121' ) ) ) ) );
same( array(), labels( array( 'search' => '"harmony again"' ) ), 'an entry which no longer says what was found is left out' );
check( null === $db->meanwhile, 'the list was read after the other publication' );
republish( 121, array( entry( 'On harmony again' ) ) );

// A connection lost between two inserts leaves the later rows behind, which must not pass for the whole list.
republish( 121, array_map( static fn( int $n ): array => entry( "Letter {$n}" ), range( 1, 101 ) ) );
$db->lost_before = 2;
( new Free_Library_Contents_Index() )->refresh();
check( 0 === $db->lost_before, 'the connection was lost in the middle' );
same( '0', (string) value( 'SELECT COUNT(*) FROM wp_free_library_version_toc_entries WHERE version_id = 121' ), 'no part of the list stays' );
( new Free_Library_Contents_Index() )->refresh();
same( '101', (string) value( 'SELECT COUNT(*) FROM wp_free_library_version_toc_entries WHERE version_id = 121' ), 'and the next run writes all of it' );
republish( 121, array( entry( 'On harmony again' ) ) );

// Publication indexes the list itself.
item( 30, array( 'title' => 'New volume' ) );
put( 'item_versions', array( 'id' => 130, 'item_id' => 30 ) );
as_editor();
$tocs  = new Free_Library_Version_TOC_Service();
$draft = $tocs->replace_draft( 130, 0, 'manual', array( entry( 'Fresh from publication' ) ), array(), 1 );
check( ! is_wp_error( $draft ), 'a draft is saved' );
same( array(), labels( array( 'search' => 'fresh' ) ), 'a draft is not found' );
$published = $tocs->publish( 130, $draft['content_revision'], 1 );
check( ! is_wp_error( $published ), 'and published: ' . ( is_wp_error( $published ) ? $published->get_error_code() : '' ) );
as_visitor();
same( array( 'Fresh from publication' ), labels( array( 'search' => 'fresh' ) ), 'and found at once' );
as_editor();
$draft     = $tocs->replace_draft( 130, $published['content_revision'], 'manual', array( entry( 'Fresher still' ) ), array(), 1 );
$db->fault = 'INSERT INTO `wp_free_library_version_toc_entries`';
$published = $tocs->publish( 130, $draft['content_revision'], 1 );
$db->fault = '';
check( ! is_wp_error( $published ), 'a failed index does not fail a publication' );
same( '1', (string) value( "SELECT COUNT(*) FROM wp_free_library_version_toc_entries WHERE version_id = 130 AND label = 'Fresh from publication'" ), 'and leaves the old rows whole' );
refresh_all();
same( array( 'Fresher still' ), labels( array( 'search' => 'fresher' ) ), 'until a later run' );
// The EPUB beside it becomes the list that is shown once it is published for the item's own language.
$db->pdo->exec( "UPDATE wp_free_library_item_versions SET language_code = 'fr' WHERE id = 130" );
put( 'item_versions', array( 'id' => 131, 'item_id' => 30, 'file_type' => 'application/epub+zip', 'original_filename' => 'b.epub', 'is_primary' => 0 ) );
$draft = $tocs->replace_draft( 131, 0, 'manual', array( entry( 'Fresh in the EPUB' ) ), array(), 1 );
$tocs->publish( 131, is_wp_error( $draft ) ? '' : $draft['content_revision'], 1 );
same( array( 'Fresh in the EPUB' ), labels( array( 'search' => 'fresh' ) ), 'a publication changes which list of the item is indexed' );
same( '0', (string) value( 'SELECT COUNT(*) FROM wp_free_library_version_toc_entries WHERE version_id = 130' ), 'and the former one is dropped at once' );
as_visitor();

// With another language of the item its page shows the other list at once, and the index follows later.
$language = static fn( string $code ) => $db->pdo->exec( "UPDATE wp_free_library_items SET language_code = '{$code}' WHERE id = 30" );
$language( 'fr' );
same( array(), labels( array( 'search' => 'fresh' ) ), 'the former list is not found, though it is the one indexed' );
refresh_all();
same( array( 'Fresher still' ), labels( array( 'search' => 'fresh' ) ), 'the one that is shown is found after the next run' );
// A run that is to drop the rows of a list looks again once it holds the list.
$language( 'en' );
$db->meanwhile = static fn() => $language( 'fr' );
( new Free_Library_Contents_Index() )->refresh();
check( null === $db->meanwhile, 'the list became the shown one after the look' );
same( '1', (string) value( 'SELECT COUNT(*) FROM wp_free_library_version_toc_entries WHERE version_id = 130' ), 'and keeps its rows' );
$language( 'en' );
refresh_all();

// Bad questions and failed reads.
$code = static fn( $result ) => is_wp_error( $result ) ? $result->get_error_code() . ' ' . $result->get_error_data()['status'] : 'answered';
same( 'toc_entries_no_question 400', $code( find( array() ) ), 'a question needs words or a person' );
same( 'toc_entries_no_question 400', $code( find( array( 'search' => '  ', 'author_id' => 0 ) ) ), 'spaces are no words' );
same( 'search_invalid_query 400', $code( find( array( 'search' => '-only' ) ) ), 'the codes of the search parser' );
same( 'search_invalid_field 400', $code( find( array( 'search' => 'a', 'search_in' => 'tags' ) ) ), 'an unknown field' );
foreach ( array( 'free_library_items', 'free_library_version_toc_entries', 'SELECT v.id, v.item_id', 'SELECT COUNT(*) AS total', 'SELECT version_id, published_json' ) as $fault ) {
	$db->fault = $fault;
	same( 'toc_entries_unavailable 503', $code( find( array( 'search' => 'harmony' ) ) ), "a failed read is said: {$fault}" );
}
$db->fault = 'free_library_version_toc_entries';
same( 'toc_entries_unavailable 503', $code( $has( 5 ) ), 'also when a person is asked for' );
same( 'toc_entries_unavailable 503', $code( ( new Free_Library_Contents_Index() )->refresh() ), 'and by the index' );
$db->fault = '';
$db->pdo->exec( 'ALTER TABLE wp_free_library_version_toc_entries RENAME TO away' );
$threw = find( array( 'search' => 'harmony' ) );
same( 'toc_entries_unavailable 503', $code( $threw ), 'a missing table is a failed read' );
$db->pdo->exec( 'ALTER TABLE away RENAME TO wp_free_library_version_toc_entries' );

// The route.
$controller = new Free_Library_REST_TOCs_Controller();
$controller->register_routes();
$route = $GLOBALS['routes']['free-library/v1/tocs/entries'][0];
same( array( 'GET', '__return_true' ), array( $route['methods'], $route['permission_callback'] ), 'a public read' );
$response = $controller->find_entries( new Test_Request( array( 'search' => 'harmony', 'per_page' => 2 ) ) );
same( array( 200, '4', '2' ), array( $response->status, $response->headers['X-WP-Total'], $response->headers['X-WP-TotalPages'] ), 'with the totals of a list' );
same( 'toc_entries_no_question 400', $code( $controller->find_entries( new Test_Request( array() ) ) ), 'and its refusals' );

echo "Contents entries: {$assertions} assertions passed.\n";

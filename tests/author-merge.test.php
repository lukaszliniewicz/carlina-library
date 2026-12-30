<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Standalone test with its own small doubles.
/**
 * Merging the records of one person, trying the merge first, and finding a
 * person by the name on an item.
 *
 * The merge, the contents lists, their index and their search are real and run
 * their SQL against SQLite in memory. WordPress is a double.
 *
 * @package FreeLibraryTests
 */

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'FREE_LIBRARY_PREFIX', 'free_library' );

$GLOBALS['options'] = array( 'free_library_page_id' => 7 );
$GLOBALS['cron']    = array();
$GLOBALS['filters'] = array();
$GLOBALS['actions'] = array();
$GLOBALS['editor']  = 1;
$GLOBALS['cannot']  = array();

class WP_Error {
	public function __construct( private $code = '', private $message = '', private $data = array() ) {}
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
	public function get_error_data() { return $this->data; }
}
class WP_REST_Response {
	public function __construct( public $data = null, public $status = 200 ) {}
	public function get_data() { return $this->data; }
}

/** The part of wpdb these classes use, on SQLite, answering as WordPress does. */
final class Test_WPDB {
	public $prefix      = 'wp_';
	public $last_error  = '';
	public $last_result = array();
	/** Part of a statement that fails once, and what the database then says. */
	public $fault          = '';
	/** Part of the statement before which somebody else does something. */
	public string $before = 'published_json, published_content_hash';
	public $fault_message  = 'the server has gone away';
	public $num_rows       = 0;
	/** How many statements were sent. */
	public int $statements = 0;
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
	private function run( string $sql ): ?array {
		$this->last_error = '';
		if ( $this->meanwhile && str_contains( $sql, $this->before ) ) {
			$other           = $this->meanwhile;
			$this->meanwhile = null;
			$other();
		}
		if ( $this->failing( $sql ) ) {
			return null;
		}
		if ( str_contains( $sql, 'information_schema.TABLES' ) ) {
			return array( array( 'ENGINE' => 'InnoDB' ) );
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
	public function query( $sql ) {
		$this->last_error = '';
		if ( str_starts_with( $sql, 'INSERT INTO `wp_free_library_version_toc_entries`' ) && $this->lost_before > 0 && 0 === --$this->lost_before ) {
			// WordPress connects again and repeats the statement there, outside any transaction.
			$this->pdo->exec( 'ROLLBACK' );
			$this->in_transaction = false;
			$this->dbh            = (object) array( 'thread_id' => $this->dbh->thread_id + 1 );
		}
		if ( ! preg_match( '/^\s*(SELECT|SHOW)/', $sql ) && $this->failing( $sql ) ) {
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
			$rows = $this->run( $sql );
			if ( null === $rows ) {
				return false;
			}
			$this->last_result = array_map( static fn( $row ) => (object) $row, $rows );
			$this->num_rows    = count( $rows );
			return $this->num_rows;
		}
		++$this->statements;
		return $this->pdo->exec( str_replace( 'UPDATE IGNORE', 'UPDATE OR IGNORE', str_replace( '`', '', $sql ) ) );
	}
	private function failing( string $sql ): bool {
		if ( '' === $this->fault || ! str_contains( str_replace( '`', '', $sql ), $this->fault ) ) {
			return false;
		}
		$this->fault      = '';
		$this->last_error = $this->fault_message;
		return true;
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
		$this->last_error = '';
		if ( $this->failing( "INSERT {$table}" ) ) {
			return false;
		}
		++$this->statements;
		$statement = $this->pdo->prepare( "INSERT INTO {$table} (" . implode( ',', array_keys( $row ) ) . ') VALUES (' . implode( ',', array_fill( 0, count( $row ), '?' ) ) . ')' );
		return $statement->execute( array_values( $row ) ) ? 1 : false;
	}
	public function replace( $table, $row ) {
		$sql = 'REPLACE INTO ' . $table . ' (' . implode( ',', array_keys( $row ) ) . ') VALUES (' . implode( ',', array_fill( 0, count( $row ), '%s' ) ) . ')';
		return $this->query( $this->prepare( $sql, ...array_values( $row ) ) );
	}
	public function update( $table, $data, $where ) {
		$this->last_error = '';
		if ( $this->failing( "UPDATE {$table}" ) ) {
			return false;
		}
		++$this->statements;
		$set       = implode( ',', array_map( static fn( $name ) => "{$name} = ?", array_keys( $data ) ) );
		$match     = implode( ' AND ', array_map( static fn( $name ) => "{$name} = ?", array_keys( $where ) ) );
		$statement = $this->pdo->prepare( "UPDATE {$table} SET {$set} WHERE {$match}" );
		$statement->execute( array_merge( array_values( $data ), array_values( $where ) ) );
		return $statement->rowCount();
	}
	public function delete( $table, $where ) {
		$this->last_error = '';
		if ( $this->failing( "DELETE {$table}" ) ) {
			return false;
		}
		++$this->statements;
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
function wp_unslash( $value ) { return is_string( $value ) ? stripslashes( $value ) : $value; }
function wp_strip_all_tags( $value ) { return strip_tags( (string) $value ); }
function wp_json_encode( $value, $flags = 0 ) { return json_encode( $value, $flags ); }
function esc_sql( $value ) { return addslashes( (string) $value ); }
function absint( $value ) { return abs( (int) $value ); }
function current_time() { return '2026-02-02 00:00:00'; }
function add_action() {}
function add_filter() {}
function apply_filters( $hook, $value, ...$args ) { return isset( $GLOBALS['filters'][ $hook ] ) ? $GLOBALS['filters'][ $hook ]( $value, ...$args ) : $value; }
function do_action( $hook, ...$args ) { $GLOBALS['actions'][] = $hook; }
function wp_next_scheduled( $hook ) { return $GLOBALS['cron'][ $hook ] ?? false; }
function wp_schedule_single_event( $at, $hook ) { $GLOBALS['cron'][ $hook ] = $at; return true; }
function get_current_user_id() { return $GLOBALS['editor']; }
function get_userdata( $id ) { return (object) array( 'ID' => $id, 'display_name' => "Member {$id}" ); }
function is_user_logged_in() { return $GLOBALS['editor'] > 0; }
function current_user_can() { return $GLOBALS['editor'] > 0; }
function free_library_current_user_has_member_access() { return $GLOBALS['editor'] > 0; }
function free_library_is_editor_or_admin() { return $GLOBALS['editor'] > 0; }
function free_library_can_user_access_item( $item, $type = 'view', $token = '' ) { return Free_Library_Policy_Service::allows_legacy_item_access( $item, $type, $token ); }
function free_library_get_item_for_permissions( $item ) { return is_object( $item ) ? $item : null; }
function free_library_user_can_edit_item( $item = null ) { return ! in_array( (int) ( $item->id ?? 0 ), $GLOBALS['cannot'], true ); }
function free_library_normalize_language_code( $value, $fallback = 'und' ) { $value = strtolower( trim( (string) $value ) ); return '' === $value ? $fallback : $value; }
function free_library_variant_player_feature_enabled() { return false; }
function free_library_contents_format_for_version() { return 'pdf'; }
function get_permalink() { return 'https://library.example.test/library/'; }
function trailingslashit( $url ) { return rtrim( $url, '/' ) . '/'; }
function user_trailingslashit( $url ) { return trailingslashit( $url ); }

/** Public caches are told after a commit. */
final class Free_Library_Public_Cache_Completion {
	public static int $calls = 0;
	public static function complete(): bool { ++self::$calls; return true; }
}
final class Free_Library_Localization_Service {
	public function prepare_decoration_batch() { return array( 'decorate' => static fn( array $data ): array => $data ); }
}

$root = dirname( __DIR__ ) . '/free-library/includes/';
require_once $root . 'class-free-library-database.php';
require_once $root . 'core/class-free-library-transaction-state.php';
require_once $root . 'core/class-free-library-search-query.php';
require_once $root . 'core/class-free-library-lms-projection-classifier.php';
require_once $root . 'core/class-free-library-lms-adapter.php';
require_once $root . 'core/class-free-library-policy-service.php';
require_once $root . 'core/class-free-library-anonymous-index-query-spec.php';
require_once $root . 'core/class-free-library-author-response-projection.php';
require_once $root . 'services/class-free-library-item-read-service.php';
require_once $root . 'services/class-free-library-version-toc-service.php';
require_once $root . 'services/class-free-library-contents-index.php';
require_once $root . 'services/class-free-library-contents-search.php';
require_once $root . 'services/class-free-library-contributions.php';
require_once $root . 'free-library-public-discovery.php';
require_once $root . 'free-library-public-fallback.php';
require_once $root . 'services/class-free-library-author-service.php';
require_once $root . 'services/class-free-library-author-merge.php';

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
function rows( string $sql ): array {
	return $GLOBALS['wpdb']->pdo->query( $sql )->fetchAll( PDO::FETCH_ASSOC );
}
function value( string $sql ) {
	$row = rows( $sql )[0] ?? null;
	return null === $row ? null : reset( $row );
}
function code( $result ): string {
	return is_wp_error( $result ) ? $result->get_error_code() . ' ' . ( $result->get_error_data()['status'] ?? '' ) : 'no error';
}

const TABLES = array( 'authors', 'author_aliases', 'author_identifiers', 'author_addresses', 'items', 'item_author_relationships', 'version_tocs', 'version_toc_authors' );

/** Everything a merge may write. */
function snapshot(): string {
	$all = array();
	foreach ( TABLES as $table ) {
		$all[ $table ] = rows( "SELECT * FROM wp_free_library_{$table} ORDER BY 1, 2" );
	}
	return json_encode( $all );
}

function done_writing( $result ): void {
	check( true === $result, 'the credits are saved: ' . code( $result ) );
}

function library(): void {
	$db         = new Test_WPDB();
	$db->dbh    = (object) array( 'thread_id' => 1 );
	$GLOBALS['wpdb']    = $db;
	$GLOBALS['filters'] = array();
	$GLOBALS['actions'] = array();
	$GLOBALS['cannot']  = array();
	foreach (
		array(
			"items (id INTEGER PRIMARY KEY, parent_id INT DEFAULT 0, title TEXT, slug TEXT, description TEXT DEFAULT '', item_author TEXT DEFAULT '', author_id INT DEFAULT 1, status TEXT DEFAULT 'publish', visibility TEXT DEFAULT 'public', sharing_token TEXT DEFAULT '', access_level TEXT DEFAULT 'public', lms_mode INT DEFAULT 0, extra_data TEXT DEFAULT '', is_recommendation INT DEFAULT 0, is_unlisted INT DEFAULT 0, language_code TEXT DEFAULT 'en', date_display TEXT DEFAULT '', date_start TEXT, tags TEXT DEFAULT '')",
			"item_versions (id INTEGER PRIMARY KEY, item_id INT, source_type TEXT DEFAULT 'local_file', source_value TEXT DEFAULT 'a.pdf', source_hash TEXT DEFAULT '', is_encrypted INT DEFAULT 0, file_type TEXT DEFAULT 'application/pdf', original_filename TEXT DEFAULT 'a.pdf', language_code TEXT DEFAULT 'en', is_primary INT DEFAULT 1, readiness_status TEXT DEFAULT 'ready', version_role TEXT DEFAULT 'main', source_metadata TEXT)",
			'version_tocs (version_id INTEGER PRIMARY KEY, content_revision INT DEFAULT 1, draft_json TEXT, draft_source_kind TEXT, draft_source_fingerprint TEXT, draft_content_hash TEXT, draft_warnings_json TEXT, draft_updated_by INT, draft_updated_at TEXT, published_json TEXT, published_source_kind TEXT, published_source_fingerprint TEXT, published_content_hash TEXT, published_by INT, published_at TEXT, date_created TEXT, date_modified TEXT)',
			'version_toc_authors (id INTEGER PRIMARY KEY, version_id INT, toc_entry_id TEXT, author_id INT, author_role TEXT, entry_state TEXT, display_name TEXT, date_created TEXT, date_modified TEXT, UNIQUE (version_id, entry_state, toc_entry_id, author_id, author_role))',
			'version_toc_entries (id INTEGER PRIMARY KEY, version_id INT, toc_entry_id TEXT, position INT, label TEXT, names TEXT, page INT, page_label TEXT, content_hash TEXT, UNIQUE (version_id, toc_entry_id))',
			"authors (id INTEGER PRIMARY KEY, name TEXT COLLATE NOCASE, slug TEXT, author_type TEXT DEFAULT 'custom', entity_type TEXT DEFAULT 'person', network_user_id INT DEFAULT 0, bio TEXT DEFAULT '', override_bio INT DEFAULT 0, photo_path TEXT DEFAULT '', og_photo_path TEXT DEFAULT '', override_photo INT DEFAULT 0, date_of_birth TEXT DEFAULT '', date_of_death TEXT DEFAULT '', date_modified TEXT DEFAULT '', certainty TEXT DEFAULT 'printed', certainty_note TEXT, borrowed TEXT)",
			"author_aliases (id INTEGER PRIMARY KEY, author_id INT, alias_name TEXT COLLATE NOCASE, type TEXT DEFAULT 'pseudonym')",
			'author_identifiers (author_id INT, scheme TEXT, value TEXT, PRIMARY KEY (author_id, scheme))',
			'author_addresses (slug TEXT PRIMARY KEY, author_id INT, date_created TEXT)',
			'author_lookups (author_id INTEGER PRIMARY KEY, state TEXT, found TEXT, looked_at TEXT, try_again_at TEXT)',
			'item_author_relationships (id INTEGER PRIMARY KEY, item_id INT, author_id INT, author_role TEXT, display_name TEXT COLLATE NOCASE, sort_order INT DEFAULT 0, UNIQUE (item_id, author_id, author_role))',
			'terms (term_id INTEGER PRIMARY KEY, name TEXT, slug TEXT, taxonomy TEXT, show_in_catalogue INT, is_subsidiary INT)',
			'term_relationships (item_id INT, term_id INT)',
			'collections (id INTEGER PRIMARY KEY, author_id INT, visibility TEXT, bp_group_id INT, sharing_token TEXT)',
			'collection_relationships (collection_id INT, item_id INT)',
			'shared_access (user_id INT, entity_type TEXT, entity_id INT)',
		) as $table
	) {
		$db->pdo->exec( 'CREATE TABLE wp_free_library_' . $table );
	}
	put( 'terms', array( 'term_id' => 1, 'name' => 'Book', 'slug' => 'book', 'taxonomy' => 'type', 'show_in_catalogue' => 1, 'is_subsidiary' => 0 ) );
}

function item( int $id, array $row = array() ): void {
	put( 'items', $row + array( 'id' => $id, 'title' => "Volume {$id}", 'slug' => "volume-{$id}" ) );
	put( 'term_relationships', array( 'item_id' => $id, 'term_id' => 1 ) );
}
function credit( int $item, int $author, ?string $printed = null, string $role = 'author' ): void {
	put( 'item_author_relationships', array( 'item_id' => $item, 'author_id' => $author, 'author_role' => $role, 'display_name' => $printed ) );
}
function person( int $id, string $name, array $row = array() ): void {
	put( 'authors', $row + array( 'id' => $id, 'name' => $name, 'slug' => 'person-' . $id ) );
}
function by( string $name, int $author = 0, string $printed = '' ): array {
	return array( 'name' => $name, 'role' => 'author' ) + ( $author ? array( 'author_id' => $author ) : array() ) + ( '' === $printed ? array() : array( 'display_name' => $printed ) );
}
function entry( string $label, array $contributors, int $page = 1 ): array {
	return array(
		'id'           => 'toc_' . substr( hash( 'sha256', $label ), 0, 24 ),
		'label'        => $label,
		'contributors' => $contributors,
		'target'       => array( 'type' => 'pdf', 'page' => $page ),
		'children'     => array(),
	);
}
function canonical( array $entries ): string {
	$list = ( new Free_Library_Version_TOC_Service() )->canonicalize_entries( $entries );
	check( ! is_wp_error( $list ), 'the fixture list is a valid one' );
	return json_encode( $list, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
}

/** A version with a list in both states, or in one of them. */
function volume( int $version, int $item, ?array $published, ?array $draft = null, array $row = array(), bool $stale = false ): void {
	put( 'item_versions', $row + array( 'id' => $version, 'item_id' => $item ) );
	$service     = new Free_Library_Version_TOC_Service();
	$fingerprint = $service->source_fingerprint( (object) rows( "SELECT * FROM wp_free_library_item_versions WHERE id = {$version}" )[0] );
	$list        = array( 'version_id' => $version, 'content_revision' => 3, 'date_modified' => '2026-01-01 00:00:00' );
	foreach ( array( 'published' => $published, 'draft' => $draft ?? $published ) as $state => $entries ) {
		if ( null === $entries ) {
			continue;
		}
		$json = canonical( $entries );

		$list[ $state . '_json' ]               = $json;
		$list[ $state . '_content_hash' ]       = hash( 'sha256', $json );
		$list[ $state . '_source_fingerprint' ] = 'draft' === $state && $stale ? str_repeat( '0', 64 ) : $fingerprint;
		$list[ $state . '_source_kind' ]        = 'manual';
		foreach ( $service->collect_canonical_author_links( json_decode( $json, true ) ) as $link ) {
			$GLOBALS['wpdb']->pdo->exec( "INSERT OR IGNORE INTO wp_free_library_version_toc_authors (version_id, toc_entry_id, author_id, author_role, entry_state, display_name) VALUES ({$version}, '{$link['toc_entry_id']}', {$link['author_id']}, '{$link['role']}', '{$state}', '{$link['display_name']}')" );
		}
	}
	put( 'version_tocs', $list );
}

function merge( array $ids, bool $pseudonyms = false, bool $dry = false, ?string $state = null ) {
	return ( new Free_Library_Author_Merge() )->run( 1, $ids, $pseudonyms, $dry, $state );
}
function trial( array $ids, bool $pseudonyms = false ): array {
	$before = snapshot();
	$hooks  = $GLOBALS['actions'];
	$answer = merge( $ids, $pseudonyms, true );
	check( $answer instanceof WP_REST_Response && 200 === $answer->status, 'a trial answers: ' . code( $answer ) );
	same( $before, snapshot(), 'a trial writes nothing' );
	same( $hooks, $GLOBALS['actions'], 'a trial announces nothing' );
	check( true !== Free_Library_Transaction_State::is_active( $GLOBALS['wpdb'] ), 'a trial keeps no lock' );
	return $answer->data;
}
function done( $result, string $label ): void {
	check( $result instanceof WP_REST_Response && 200 === $result->status, $label . ': ' . code( $result ) );
}

/** Two more records of one person, with everything a merge can meet. */
function family(): void {
	library();
	person( 1, 'Josiah Carter', array( 'date_of_death' => '1910' ) );
	person( 2, 'J. Carter', array( 'bio' => '<p>Wrote on &amp; off.</p>', 'override_bio' => 1, 'date_of_birth' => '1840', 'date_of_death' => '1911', 'certainty_note' => 'Signed so in two volumes.', 'network_user_id' => 40, 'certainty' => 'confirmed' ) );
	person( 3, 'Carter, J. (Rev.)', array( 'bio' => 'Another account of the life.', 'photo_path' => 'free-library/authors/3/photo.jpg', 'date_of_birth' => '1840' ) );
	put( 'author_aliases', array( 'author_id' => 2, 'alias_name' => 'JC' ) );
	put( 'author_identifiers', array( 'author_id' => 1, 'scheme' => 'wikidata', 'value' => 'Q1' ) );
	put( 'author_identifiers', array( 'author_id' => 2, 'scheme' => 'wikidata', 'value' => 'Q2' ) );
	put( 'author_identifiers', array( 'author_id' => 3, 'scheme' => 'viaf', 'value' => '77' ) );
	foreach ( array( 1, 2, 3, 4, 7 ) as $id ) {
		item( $id );
	}
	item( 5, array( 'visibility' => 'private', 'author_id' => 9 ) );
	item( 6, array( 'status' => 'trash' ) );
	credit( 1, 2 );
	credit( 2, 2, 'J. C.' );
	credit( 3, 3, 'j. carter' );
	credit( 4, 1, 'Josiah C.' );
	credit( 4, 2 );
	credit( 7, 2 );
	credit( 7, 3 );
	credit( 5, 2 );
	credit( 6, 3 );
	// A published list whose draft has edits of its own, naming two of them in one entry.
	volume(
		11,
		1,
		array( entry( 'On harmony', array( by( 'J. C.', 2 ), by( 'Josiah Carter', 1 ) ) ), entry( 'A reply', array( by( 'Anna Smith' ) ) ) ),
		array( entry( 'On harmony', array( by( 'J. C.', 2 ), by( 'Josiah Carter', 1 ) ) ), entry( 'Not yet published', array( by( 'Rev. Carter', 3, 'J. Carter (Rev.)' ) ) ) )
	);
	// A draft that no longer fits its file, on a version that was set aside.
	volume( 12, 2, array( entry( 'Peace', array( by( 'J. Carter', 2 ) ) ) ), null, array( 'readiness_status' => 'superseded' ), true );
	// A list of somebody else's private item.
	volume( 15, 5, array( entry( 'Kept to myself', array( by( 'J. Carter', 2 ) ) ) ) );
}

/** Whom to name for a text or a photograph goes with it, and not with what comes in its place. */
library();
$from = static fn( string $by ): array => array( 'by' => $by, 'mark' => str_repeat( 'a', 16 ) );
person( 1, 'Josiah Carter', array( 'borrowed' => json_encode( array( 'wikidata' => 'Q1', 'photo' => $from( 'first' ), 'bio' => $from( 'first' ) ) ) ) );
person( 2, 'J. Carter', array( 'bio' => 'Our own words.', 'photo_path' => 'free-library/authors/2/photo.jpg', 'borrowed' => json_encode( array( 'photo' => $from( 'second' ) ) ) ) );
done( merge( array( 2 ), false, false, trial( array( 2 ) )['state'] ), 'credits of two entries' );
same( array( 'wikidata' => 'Q1', 'photo' => $from( 'second' ) ), json_decode( (string) value( 'SELECT borrowed FROM wp_free_library_authors WHERE id = 1' ), true ), 'the credit of what came, and none for a text of ones own' );

/** The printed name readers see for each credit, as `item|role => names`. */
function printed(): array {
	$out = array();
	foreach ( rows( 'SELECT r.item_id, r.author_role, r.display_name, a.name FROM wp_free_library_item_author_relationships r JOIN wp_free_library_authors a ON a.id = r.author_id ORDER BY r.item_id, r.id' ) as $row ) {
		$out[ $row['item_id'] . '|' . $row['author_role'] ][] = '' !== (string) $row['display_name'] ? $row['display_name'] : $row['name'];
	}
	return $out;
}

foreach ( array( false, true ) as $pseudonyms ) {
	$label = $pseudonyms ? ' (keeping names)' : '';
	family();
	$lists_before = rows( 'SELECT * FROM wp_free_library_version_tocs ORDER BY version_id' );
	$look         = trial( array( 2, 3 ), $pseudonyms );
	check( 64 === strlen( $look['state'] ) && null === $look['refused'], 'the trial refuses nothing' . $label );
	same( array( 1, 2, 3 ), array_column( $look['people'], 'id' ), 'the remaining person first' );
	same( array( 1, 5, 3 ), array_column( $look['people'], 'works' ), 'works of each' );
	same( array( 1, 3, 1 ), array_column( $look['people'], 'entries' ), 'entries of each' );
	same( array( 'wikidata' => 'Q2' ), (array) $look['people'][1]['identifiers'], 'their identifiers' );
	same( array( 8, 2 ), array( $look['works']['total'], $look['works']['hidden'] ), 'a private item of another member and one in the bin are only counted' );
	same( array( 'different_identifier' ), $look['against'], 'what speaks against it' );
	// One row for each place in either list; the published one is read first.
	same( array( 3, 4, 1 ), array( $look['contents']['lists'], $look['contents']['total'], $look['contents']['hidden'] ), 'contents rows' );
	same( array( false, true, false ), array_column( $look['contents']['rows'], 'draft' ), 'which are only in a draft' );
	same( array( array( 4, 'author' ), array( 7, 'author' ) ), array_map( static fn( $row ) => array( $row['item']['id'], $row['role'] ), $look['together'] ), 'credits that become one' );
	$before = printed();

	$result = merge( array( 2, 3 ), $pseudonyms, false, $look['state'] );
	done( $result, 'the merge that was looked at' . $label );
	check( in_array( 'free_library_authors_merged', $GLOBALS['actions'], true ), 'it is announced' );

	// Names: what the trial said is what readers now see.
	$after = printed();
	foreach ( $look['works']['rows'] as $row ) {
		same( array( $row['after'] ), $after[ $row['item']['id'] . '|' . $row['role'] ], 'printed as the trial said' . $label );
		check( in_array( $row['before'], $before[ $row['item']['id'] . '|' . $row['role'] ], true ), 'and was printed as it said' );
	}
	same( array( $pseudonyms ? 'J. Carter' : 'Josiah Carter' ), $after['1|author'], 'a credit that repeated the old name' );
	same( array( 'J. C.' ), $after['2|author'], 'a deliberate printed name stays' );
	same( array( 'Josiah C.' ), $after['4|author'], 'where both stood, the remaining one is left' );
	same( 0, (int) value( 'SELECT COUNT(*) FROM wp_free_library_authors WHERE id <> 1' ), 'the others are gone' );
	same( 0, (int) value( 'SELECT COUNT(*) FROM wp_free_library_item_author_relationships WHERE author_id <> 1' ), 'no credit stays behind' );

	// What was taken over and lost.
	$person = rows( 'SELECT * FROM wp_free_library_authors' )[0];
	same( array( 'bio', 'photo', 'born', 'note', 'identifier', 'account' ), array_column( $look['taken'], 'what' ), 'what is taken over' );
	same( array( '<p>Wrote on &amp; off.</p>', '1840', '1910', 'Signed so in two volumes.', 'free-library/authors/3/photo.jpg', 40, 'network' ), array( $person['bio'], $person['date_of_birth'], $person['date_of_death'], $person['certainty_note'], $person['photo_path'], (int) $person['network_user_id'], $person['author_type'] ), 'the record has it' );
	same( 1, (int) $person['override_bio'], 'with what says how the biography shows' );
	same( 'Wrote on & off.', $look['taken'][0]['value'], 'a biography is shown as plain text' );
	$lost = array_map( static fn( $row ) => $row['what'] . ' ' . $row['from'], $look['lost'] );
	same( array_merge( array( 'bio 3', 'died 2', 'identifier 2' ), $pseudonyms ? array() : array( 'name 2', 'name 3' ) ), $lost, 'what is lost' . $label );
	same( array( array( 'viaf', '77' ), array( 'wikidata', 'Q1' ) ), array_map( 'array_values', rows( 'SELECT scheme, value FROM wp_free_library_author_identifiers WHERE author_id = 1 ORDER BY scheme' ) ), 'identifiers' );
	same( array( 'person-2', 'person-3' ), array_column( rows( 'SELECT slug FROM wp_free_library_author_addresses ORDER BY slug' ), 'slug' ), 'old addresses lead on' );
	same( $pseudonyms ? array( 'Carter, J. (Rev.)', 'J. Carter', 'JC' ) : array( 'JC' ), array_column( rows( 'SELECT alias_name FROM wp_free_library_author_aliases WHERE author_id = 1 ORDER BY alias_name' ), 'alias_name' ), 'other names' . $label );

	// Contents lists.
	$lists = rows( 'SELECT * FROM wp_free_library_version_tocs ORDER BY version_id' );
	foreach ( $lists as $at => $list ) {
		$old = $lists_before[ $at ];
		same( (int) $old['content_revision'] + 1, (int) $list['content_revision'], 'the revision goes up' );
		foreach ( array( 'published', 'draft' ) as $state ) {
			$expected = preg_replace( '/"author_id":[23]\b/', '"author_id":1', $old[ $state . '_json' ] );
			same( $expected, $list[ $state . '_json' ], 'only the number changes' );
			same( hash( 'sha256', $expected ), $list[ $state . '_content_hash' ], 'and the hash' );
			same( $old[ $state . '_source_fingerprint' ], $list[ $state . '_source_fingerprint' ], 'the link to the file stays' );
		}
		same( $old['date_modified'], $list['date_modified'], 'dates stay' );
	}
	check( $lists[0]['draft_json'] !== $lists[0]['published_json'], 'unpublished edits stay unpublished' );
	same( str_repeat( '0', 64 ), $lists[1]['draft_source_fingerprint'], 'a stale draft stays stale' );
	same( 0, (int) value( 'SELECT COUNT(*) FROM wp_free_library_version_toc_authors WHERE author_id <> 1' ), 'the index of people follows' );
	same( 1, (int) value( "SELECT COUNT(*) FROM wp_free_library_version_toc_authors WHERE version_id = 11 AND entry_state = 'published'" ), 'two names of one person in an entry are one row' );
	same( 'J. C.', value( "SELECT display_name FROM wp_free_library_version_toc_authors WHERE version_id = 11 AND entry_state = 'published'" ), 'under the name printed first' );
	// The public page of the remaining person shows the published entries.
	$found = ( new Free_Library_Contents_Search() )->find( array( 'author_id' => 1, 'per_page' => 50 ) );
	check( ! is_wp_error( $found ), 'the contents search answers' );
	check( in_array( 'On harmony', array_column( $found['entries'], 'label' ), true ), 'the entries show on the person who remains' );
}

// An open editor gets its conflict, and a stale draft still cannot be published.
$service = new Free_Library_Version_TOC_Service();
same( 'toc_revision_conflict 409', code( $service->replace_draft( 11, 3, 'manual', array( entry( 'Mine', array() ) ) ) ), 'an open editor is told' );
$GLOBALS['wpdb']->pdo->exec( "UPDATE wp_free_library_item_versions SET readiness_status = 'ready'" );
same( 'toc_draft_stale 409', code( $service->publish( 12, 4 ) ), 'a stale draft is still stale' );

// Something changed since the look.
foreach (
	array(
		'a biography'    => "UPDATE wp_free_library_authors SET bio = 'New' WHERE id = 3",
		'another name'   => "INSERT INTO wp_free_library_author_aliases (author_id, alias_name) VALUES (2, 'Josh')",
		'an identifier'  => "UPDATE wp_free_library_author_identifiers SET value = '78' WHERE author_id = 3",
		'a printed name' => "UPDATE wp_free_library_item_author_relationships SET display_name = 'X' WHERE item_id = 1",
		'a list'         => 'UPDATE wp_free_library_version_tocs SET content_revision = 9 WHERE version_id = 12',
	) as $what => $change
) {
	family();
	$look = trial( array( 2, 3 ) );
	$GLOBALS['wpdb']->pdo->exec( $change );
	$before = snapshot();
	same( 'author_merge_changed 409', code( merge( array( 2, 3 ), false, false, $look['state'] ) ), "after {$what} changed, look again" );
	same( $before, snapshot(), 'and nothing is written' );
}
family();
$look = trial( array( 2, 3 ) );
same( 'author_merge_changed 409', code( merge( array( 2, 3 ), true, false, $look['state'] ) ), 'keeping names is another merge' );
$GLOBALS['filters']['free_library_author_merge_preview'] = static fn( $held ): array => $held + array( 'courses' => 2 );
same( 'author_merge_changed 409', code( merge( array( 2, 3 ), false, false, $look['state'] ) ), 'and so is one that another plugin knows more of' );
unset( $GLOBALS['filters']['free_library_author_merge_preview'] );

// A list that names one of them for the first time, saved between the fingerprint and the rewriting.
family();
$look = trial( array( 2, 3 ) );
$GLOBALS['wpdb']->before    = 'SELECT COUNT(*) FROM `wp_free_library_version_toc_authors`';
$GLOBALS['wpdb']->meanwhile = static function () {
	volume( 13, 3, array( entry( 'Saved meanwhile', array( by( 'J. Carter', 2 ) ) ) ) );
};
same( 'author_merge_changed 409', code( merge( array( 2, 3 ), false, false, $look['state'] ) ), 'nobody has looked at that list' );
same( null, $GLOBALS['wpdb']->meanwhile, 'it was saved in between' );
same( array( '0', '2' ), array( value( 'SELECT COUNT(*) FROM wp_free_library_version_tocs WHERE version_id = 13' ), value( 'SELECT COUNT(*) FROM wp_free_library_authors WHERE id IN (2, 3)' ) ), 'and nothing is merged' );

// A credit that only links, without a printed name, showed the name of the record. It keeps that name,
// written as a list writes it: a list with another kind of space in it could not be read again.
family();
$GLOBALS['wpdb']->pdo->exec( "UPDATE wp_free_library_authors SET name = 'J.\u{00A0}Carter' WHERE id = 2" );
volume( 13, 3, array( entry( 'Only linked', array( by( '', 2 ) ) ) ) );
$look = trial( array( 2, 3 ) );
same( array( 'J. Carter' ), array_values( array_column( array_filter( $look['contents']['rows'], static fn( $row ) => 'Only linked' === $row['label'] ), 'printed' ) ), 'the trial shows the name that readers see' );
done( merge( array( 2, 3 ), false, false, $look['state'] ), 'merged' );
$linked = json_decode( (string) value( 'SELECT published_json FROM wp_free_library_version_tocs WHERE version_id = 13' ), true )[0]['contributors'][0];
same( array( 1, 'J. Carter' ), array( $linked['author_id'], $linked['name'] ), 'another number, the same name' );
$stored = rows( 'SELECT published_json, published_content_hash FROM wp_free_library_version_tocs WHERE version_id = 13' )[0];
check( null !== ( new Free_Library_Version_TOC_Service() )->verify_stored_entries( $stored['published_json'], $stored['published_content_hash'] ), 'and the list can be read' );

// Whoever calls, only an editor merges or looks.
$GLOBALS['editor'] = 0;
$before            = snapshot();
same( 'rest_forbidden 403', code( merge( array( 2, 3 ) ) ), 'nobody else merges' );
same( 'rest_forbidden 403', code( merge( array( 2, 3 ), false, true ) ), 'or sees what a merge would do' );
same( $before, snapshot(), 'and nothing is written' );
$GLOBALS['editor'] = 1;

// Refusals: the trial names them and the merge keeps to them.
$refusals = array(
	'author_merge_network_identity_conflict' => 'UPDATE wp_free_library_authors SET network_user_id = 41 WHERE id = 3',
	// A hash that does not fit.
	'author_merge_toc_unreadable'            => "UPDATE wp_free_library_version_tocs SET draft_content_hash = '" . str_repeat( 'a', 64 ) . "' WHERE version_id = 12",
	// A list the index misses.
	'author_merge_toc_references'            => 'DELETE FROM wp_free_library_version_toc_authors WHERE version_id = 12',
);
foreach ( $refusals as $refusal => $damage ) {
	family();
	$GLOBALS['wpdb']->pdo->exec( $damage );
	$before = snapshot();
	$look   = trial( array( 2, 3 ) );
	same( $refusal, $look['refused']['code'] ?? null, 'the trial says why' );
	$result = merge( array( 2, 3 ) );
	same( $refusal . ' 409', code( $result ), 'and the merge refuses for that' );
	same( $before, snapshot(), 'leaving everything as it was: ' . $refusal );
	if ( 'author_merge_toc_unreadable' === $refusal ) {
		same( array( 2, 12 ), array( $result->get_error_data()['item']['id'], $result->get_error_data()['version_id'] ), 'the list is named with its item' );
	}
}

// An empty draft whose hash stayed is damage as well.
family();
$GLOBALS['wpdb']->pdo->exec( "UPDATE wp_free_library_version_tocs SET draft_json = '' WHERE version_id = 12" );
same( 'author_merge_toc_unreadable', trial( array( 2, 3 ) )['refused']['code'] ?? null, 'the trial says so' );
same( 'author_merge_toc_unreadable 409', code( merge( array( 2, 3 ) ) ), 'and so does the merge' );

// Half way, one write fails: nothing has changed.
$failures = array(
	'a list'          => static function () { $GLOBALS['wpdb']->fault = 'UPDATE wp_free_library_version_tocs'; },
	'the index'       => static function () { $GLOBALS['wpdb']->fault = 'INSERT INTO wp_free_library_version_toc_authors'; },
	'the record'      => static function () { $GLOBALS['wpdb']->fault = 'UPDATE wp_free_library_authors'; },
	'the credits'     => static function () { $GLOBALS['wpdb']->fault = 'UPDATE IGNORE wp_free_library_item_author_relationships'; },
	'an item string'  => static function () { $GLOBALS['wpdb']->fault = 'UPDATE wp_free_library_items'; },
	'the identifiers' => static function () { $GLOBALS['wpdb']->fault = 'UPDATE wp_free_library_author_identifiers'; },
	'the addresses'   => static function () { $GLOBALS['wpdb']->fault = 'REPLACE INTO wp_free_library_author_addresses'; },
	'the Network'     => static function () {
		$GLOBALS['filters']['free_library_author_merge_references'] = static function () {
			$GLOBALS['wpdb']->query( "UPDATE wp_free_library_authors SET bio = 'half' WHERE id = 1" );
			return new WP_Error( 'lms_failed' );
		};
	},
	'the commit'      => static function () { $GLOBALS['wpdb']->fault = 'COMMIT'; },
);
foreach ( $failures as $what => $break ) {
	family();
	$before = snapshot();
	$break();
	$result = merge( array( 2, 3 ) );
	same( 'author_merge_failed 500', code( $result ), "when {$what} cannot be written" );
	same( $before, snapshot(), "nothing has changed after {$what} failed" );
	check( ! in_array( 'free_library_authors_merged', $GLOBALS['actions'], true ), 'and nothing is announced' );
}
foreach ( array( 'Deadlock found when trying to get lock; try restarting transaction', 'Lock wait timeout exceeded; try restarting transaction', "Record has changed since last read in table 'x'; try restarting transaction" ) as $message ) {
	foreach ( array( 'SELECT * FROM `wp_free_library_authors` WHERE id IN', 'UPDATE wp_free_library_version_tocs', 'UPDATE wp_free_library_items' ) as $at ) {
		family();
		$before                           = snapshot();
		$GLOBALS['wpdb']->fault           = str_replace( '`', '', $at );
		$GLOBALS['wpdb']->fault_message   = $message;
		same( 'author_merge_busy 503', code( merge( array( 2, 3 ) ) ), 'somebody else is in the way at ' . $at );
		same( $before, snapshot(), 'and nothing has changed' );
	}
}

// Ten people, 300 entries in 50 lists.
library();
person( 1, 'Person 1' );
$others = range( 2, 10 );
foreach ( $others as $id ) {
	person( $id, "Person {$id}" );
}
for ( $list = 1; $list <= 50; $list++ ) {
	item( $list );
	$entries = array();
	for ( $n = 1; $n <= 6; $n++ ) {
		$entries[] = entry( "Paper {$list}-{$n}", array( by( 'Printed', 2 + ( ( $list + $n ) % 9 ) ) ), $n );
	}
	volume( $list, $list, $entries );
}
$look = trial( $others );
same( array( 50, 300, 50 ), array( $look['contents']['lists'], $look['contents']['total'], count( $look['contents']['rows'] ) ), 'all are counted, fifty are listed' );
$sent   = $GLOBALS['wpdb']->statements;
$timer  = microtime( true );
done( merge( $others, false, false, $look['state'] ), 'ten people' );
$took   = microtime( true ) - $timer;
$writes = $GLOBALS['wpdb']->statements - $sent;
// Writes: a list costs its row, two for the people's index and three for the search's.
check( $writes <= 50 * 6 + 60, 'writes grow with the lists, not with the entries: ' . $writes );
same( 600, (int) value( 'SELECT COUNT(*) FROM wp_free_library_version_toc_authors WHERE author_id = 1' ), 'every entry, in both states' );
same( 300, (int) value( 'SELECT COUNT(*) FROM wp_free_library_version_toc_entries' ), 'and the search has them again' );
printf( "Ten people, 300 entries in 50 lists: %.2f s, %d writes.\n", $took, $writes );

// A name on an item.
library();
person( 1, 'Josiah Carter' );
person( 2, 'Anna Smith' );
person( 3, 'Anna Smith', array( 'network_user_id' => 40 ) );
person( 4, 'Peter Jones' );
put( 'author_aliases', array( 'author_id' => 1, 'alias_name' => 'J. Carter' ) );
put( 'author_aliases', array( 'author_id' => 1, 'alias_name' => 'Shared' ) );
put( 'author_aliases', array( 'author_id' => 4, 'alias_name' => 'Shared' ) );
$authors = new Free_Library_Author_Service();
$none    = array( 'id' => 0, 'alias' => false );
same( $none, $authors->resolve_name( 'Josiah Carter' ), 'one person of the name is saved as before' );
same( $none, $authors->resolve_name( 'Nobody' ), 'a new name makes a new person' );
same( array( 'id' => 1, 'alias' => true ), $authors->resolve_name( 'j. carter (Editor)' ), 'a name somebody is also known by' );
same( $none, $authors->resolve_name( 'Shared' ), 'but not one two people are known by' );
$several = $authors->resolve_name( 'Anna Smith' );
same( 'author_name_ambiguous 409', code( $several ), 'somebody has to choose' );
same( array( 'Anna Smith', array( 2, 3 ) ), array( $several->get_error_data()['name'], array_column( $several->get_error_data()['people'], 'id' ) ), 'among these' );
$GLOBALS['editor'] = 0;
$several           = $authors->resolve_name( 'Anna Smith' );
same( array( 'author_name_ambiguous 409', array() ), array( code( $several ), $several->get_error_data()['people'] ), 'who is not an editor is not told who they are' );
$GLOBALS['editor'] = 1;
same( array( 'id' => 2, 'alias' => false ), $authors->resolve_name( 'Anna Smith', 0, true ), 'a draft takes the oldest' );
same( array( 'id' => 3, 'alias' => false ), $authors->resolve_name( 'Anna Smith', 40 ), 'an account says who' );

// The same, as an item is saved.
require_once $root . 'core/class-free-library-author-profile-input.php';
require_once $root . 'services/class-free-library-item-write-service.php';
item( 1 );
$call = static function ( string $method, array $arguments, bool $oldest = false ) {
	$writer = ( new ReflectionClass( Free_Library_Item_Write_Service::class ) )->newInstanceWithoutConstructor();
	( new ReflectionProperty( $writer, 'oldest_namesake' ) )->setValue( $writer, $oldest );
	return ( new ReflectionMethod( $writer, $method ) )->invokeArgs( $writer, $arguments );
};
$ambiguous = array( 'authors' => array( array( 'name' => 'Anna Smith' ) ) );
same( 'author_name_ambiguous 409', code( $call( 'preflight_author_names', array( $ambiguous ) ) ), 'found before anything is written' );
same( 'author_name_ambiguous 409', code( $call( 'preflight_author_names', array( array( 'structure' => array( $ambiguous ) ) ) ) ), 'also for an item saved along with it' );
foreach ( array( 'auxiliary', 'related_materials', 'children' ) as $group ) {
	same( 'author_name_ambiguous 409', code( $call( 'preflight_author_names', array( array( 'structure' => array( array( $group => array( $ambiguous ) ) ) ) ) ) ), 'wherever it stands' );
}
same( true, $call( 'preflight_author_names', array( array( 'structure' => array( array( 'id' => 9, 'detach' => '1' ) + $ambiguous ) ) ) ), 'an item that is taken away names nobody' );
same( true, $call( 'preflight_author_names', array( $ambiguous, 0 ), true ), 'a draft goes on' );
done_writing( $call( 'handle_authors', array( 1, array( 'authors' => array( array( 'name' => 'J. Carter' ), array( 'name' => 'Anna Smith' ) ) ) ), true ) );
same(
	array( array( 1, 'J. Carter' ), array( 2, null ) ),
	array_map( static fn( $row ) => array( (int) $row['author_id'], $row['display_name'] ), rows( 'SELECT author_id, display_name FROM wp_free_library_item_author_relationships ORDER BY sort_order' ) ),
	'credited to the person, printed as given'
);
same( 'J. Carter, Anna Smith', value( 'SELECT item_author FROM wp_free_library_items WHERE id = 1' ), 'as the item names them' );
same( 4, (int) value( 'SELECT COUNT(*) FROM wp_free_library_authors' ), 'and nobody new is made' );

printf( "Author merge tests passed (%d assertions).\n", $assertions );

<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Doubles shared by the tests of stored files.
/**
 * What the tests of stored files share: doubles for WordPress, Drive and the
 * courses, `wpdb` on SQLite, a small library on a real temporary folder, and the
 * helpers that read its records.
 *
 * @package FreeLibraryTests
 */

declare( strict_types=1 );

$GLOBALS['dir'] = sys_get_temp_dir() . '/stored-files-' . bin2hex( random_bytes( 6 ) );
mkdir( $GLOBALS['dir'] . '/wp', 0700, true );
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', $GLOBALS['dir'] . '/wp/' );
}
define( 'ARRAY_A', 'ARRAY_A' );
define( 'DAY_IN_SECONDS', 86400 );

$GLOBALS['options']   = array();
$GLOBALS['cron']      = array();
$GLOBALS['multisite'] = false;
$GLOBALS['user']      = 1;
$GLOBALS['can']       = true;
// Versions the courses hold, and how often each was asked about.
$GLOBALS['held']     = array();
$GLOBALS['attached'] = array();

if ( ! class_exists( 'WP_Error', false ) ) {
	class WP_Error {
		public function __construct( private $code = '', private $message = '', private $data = array() ) {}
		public function get_error_code() { return $this->code; }
		public function get_error_message() { return $this->message; }
		public function get_error_data() { return $this->data; }
	}
}
class WP_REST_Controller {}
class Google_Service_Drive_DriveFile {
	public function __construct( public array $fields = array() ) {}
}
class WP_REST_Server {
	const READABLE  = 'GET';
	const CREATABLE = 'POST';
	const DELETABLE = 'DELETE';
}
class WP_REST_Response {
	public $headers = array();
	public function __construct( public $data = null, public $status = 200 ) {}
	public function header( $name, $value ) { $this->headers[ $name ] = $value; }
}
class Test_Request {
	public function __construct( private array $params = array(), private string $route = '' ) {}
	public function get_param( $name ) { return $this->params[ $name ] ?? null; }
	public function get_route() { return $this->route; }
}

/** The part of wpdb these classes use, on SQLite. */
final class Test_WPDB {
	public $prefix     = 'wp_';
	public $last_error = '';
	/** Part of a query that fails. */
	public $fault  = '';
	public $locked = false;
	/** Named locks held by somebody else. */
	public $held = array();
	/** Called with each statement and its number, from one; it may throw. */
	public $on_statement = null;
	public $statements   = 0;
	/** Another number is another connection, on which the transaction is gone. */
	public $connection   = 1;
	public $users        = 'wp_users';
	public $usermeta     = 'wp_usermeta';
	public $options      = 'wp_options';
	public PDO $pdo;

	public function __construct() {
		$this->pdo = new PDO( 'sqlite::memory:', null, null, array( PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_STRINGIFY_FETCHES => true ) );
		$this->pdo->sqliteCreateFunction( 'regexp', static fn( $pattern, $text ) => preg_match( '~' . $pattern . '~', (string) $text ), 2 );
	}
	public function suppress_errors( $suppress = true ) { return false; }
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
	private function translate( string $sql ): string {
		$sql = str_replace( 'CONNECTION_ID()', (string) $this->connection, $sql );
		$sql = 'START TRANSACTION' === $sql ? 'BEGIN' : $sql;
		// SQLite has one writer at a time, and its own catalogue.
		$sql = str_replace( array( ' FOR UPDATE', ' LOCK IN SHARE MODE' ), '', $sql );
		$sql = preg_replace( '/^SHOW COLUMNS FROM `(\w+)`$/D', "SELECT name AS Field, type AS Type, CASE WHEN pk > 0 THEN 'PRI' ELSE '' END AS `Key` FROM pragma_table_info('$1')", $sql );
		$sql = preg_replace( '/FROM information_schema\.TABLES WHERE TABLE_SCHEMA = DATABASE\(\) AND TABLE_TYPE <> \'VIEW\' AND TABLE_NAME LIKE (\'(?:[^\']|\'\')*\') ORDER BY TABLE_NAME/', "FROM (SELECT name AS TABLE_NAME FROM sqlite_master WHERE type = 'table') WHERE TABLE_NAME LIKE $1 ORDER BY TABLE_NAME", $sql );
		$sql = preg_replace_callback(
			'/ ON DUPLICATE KEY UPDATE (.+)$/sD',
			static fn( $found ) => ' ON CONFLICT DO UPDATE SET ' . preg_replace( '/VALUES\((\w+)\)/', 'excluded.$1', $found[1] ),
			$sql
		);
		return preg_replace( "/LIKE ('(?:[^']|'')*')/", "LIKE $1 ESCAPE '\\'", $sql );
	}
	private function fails( string $sql ): bool {
		++$this->statements;
		if ( $this->on_statement ) {
			( $this->on_statement )( $sql, $this->statements );
		}
		$this->last_error = '' !== $this->fault && str_contains( $sql, $this->fault ) ? 'lost' : '';
		return '' !== $this->last_error;
	}
	public function query( $sql ) { return $this->fails( $sql ) ? false : $this->pdo->exec( $this->translate( $sql ) ); }
	public function get_results( $sql, $output = 'OBJECT' ) {
		return $this->fails( $sql ) ? array() : $this->pdo->query( $this->translate( $sql ) )->fetchAll( 'ARRAY_A' === $output ? PDO::FETCH_ASSOC : PDO::FETCH_OBJ );
	}
	public function get_var( $sql ) {
		if ( str_starts_with( $sql, 'SELECT GET_LOCK' ) ) {
			preg_match( "/GET_LOCK\('([^']+)'/", $sql, $found );
			return $this->locked || in_array( $found[1], $this->held, true ) ? '0' : '1';
		}
		if ( str_starts_with( $sql, 'SELECT RELEASE_LOCK' ) ) {
			return '1';
		}
		if ( 'SELECT CONNECTION_ID()' === $sql ) {
			return (string) $this->connection;
		}
		$value = $this->pdo->query( $this->translate( $sql ) )->fetchColumn();
		return false === $value ? null : $value;
	}
	public function update( $table, $data, $where ) {
		$pairs = fn( array $values ) => array_map( fn( $column, $value ) => "{$column} = " . $this->pdo->quote( (string) $value ), array_keys( $values ), $values );
		return $this->query( "UPDATE {$table} SET " . implode( ', ', $pairs( $data ) ) . ' WHERE ' . implode( ' AND ', $pairs( $where ) ) );
	}
	public function esc_like( $text ) { return addcslashes( $text, '_%\\' ); }
}

final class Free_Library_REST_API {
	public static function instance() { return new self(); }
	public function get_namespace() { return 'free-library/v1'; }
}
// A test may bring the real one instead.
if ( empty( $GLOBALS['real_cleanup'] ) ) {
	final class Free_Library_External_Media_Cleanup {
		const QUEUE_OPTION = 'free_library_external_media_cleanup_queue';
		public static function scoped_lock_name( string $name ): string { return $name . '_test'; }
	}
}
final class Free_Library_LMS_Authoring_Adapter {
	public static function inspect_library_reference_deletion( array $ids ): array {
		$held = array_values( array_intersect( $ids, $GLOBALS['held'] ) );
		return array( 'decision' => $held ? 'blocked' : 'allow', 'library_version_ids' => $held );
	}
}
final class Free_Library_Policy_Service {
	public static function decide_item_metadata_view( $item ) { return array( 'allowed' => empty( $item->hidden ) ); }
	public static function allows_publication_state( $item, int $principal_id ): bool { return 'publish' === $item->status; }
	public static function decide_item_content_read( $item, $share_token = '', $principal_id = null ) { return array( 'allowed' => 0 !== $principal_id || 'members_only' !== $item->access_level ); }
}
/** Drive as a list of files by id; `parent` is null for a file the folders do not hold. */
class Test_Drive {
	public $connected = true;
	public $files     = array();
	public $fail      = false;
	public $page_size = 2;
	public $listed    = array();
	public $asked     = array();
	/** Folders of the Library that are gone, or in the bin when true. */
	public $away      = array();

	public function is_authorized() { return $this->connected; }
	public function list_folder_contents( array $folders, string $page_token = '' ) {
		if ( $this->fail ) {
			return new WP_Error( 'list_folder_failed' );
		}
		$this->listed = array_merge( $this->listed, $folders );
		$found        = array();
		foreach ( $this->files as $id => $file ) {
			if ( in_array( $file['parent'], $folders, true ) && empty( $file['trashed'] ) ) {
				$found[] = array( 'id' => (string) $id, 'parents' => array( $file['parent'] ) ) + $file;
			}
		}
		$from = (int) $page_token;
		return array(
			'files' => array_slice( $found, $from, $this->page_size ),
			'next'  => $from + $this->page_size < count( $found ) ? (string) ( $from + $this->page_size ) : '',
		);
	}
	public function get_file_details( $id, $fields, &$not_found = null ) {
		if ( 'id,trashed' === $fields ) {
			$not_found = ! $this->fail && false === ( $this->away[ $id ] ?? null );
			return $this->fail || $not_found ? new WP_Error( 'get_details_failed' ) : new class( isset( $this->away[ $id ] ) ) {
				public function __construct( private bool $trashed ) {}
				public function getTrashed() { return $this->trashed; }
			};
		}
		$this->asked[] = $id;
		$not_found     = ! $this->fail && ! isset( $this->files[ $id ] );
		if ( $this->fail || $not_found ) {
			return new WP_Error( 'get_details_failed' );
		}
		$file = $this->files[ $id ];
		return new class( $file ) {
			public function __construct( private array $file ) {}
			public function getName() { return $this->file['name']; }
			public function getSize() { return $this->file['size']; }
			public function getModifiedTime() { return $this->file['modifiedTime']; }
			public function getPermissionIds() { return $this->file['permissionIds']; }
			public function getTrashed() { return ! empty( $this->file['trashed'] ); }
		};
	}
}

function __( $text ) { return $text; }
function get_option( $name, $fallback = false ) { return $GLOBALS['options'][ $name ] ?? $fallback; }
function update_option( $name, $value ) {
	if ( $GLOBALS['stuck'] ?? false ) {
		return false;
	}
	$changed                     = ( $GLOBALS['options'][ $name ] ?? null ) !== $value;
	$GLOBALS['options'][ $name ] = $value;
	return $changed;
}
function wp_cache_delete() { return true; }
function wp_clear_scheduled_hook( $hook ) { unset( $GLOBALS['cron'][ $hook ] ); }
function get_current_user_id() { return $GLOBALS['user']; }
function get_userdata( $id ) { return 1 === $id ? (object) array( 'display_name' => 'Ada Admin' ) : false; }
function current_time() { return gmdate( 'Y-m-d H:i:s' ); }
function register_rest_route( $space, $route ) { $GLOBALS['routes'][] = $space . $route; }
/** What the site's filters say in these tests. */
function filtered( string $hook, $value ) {
	if ( isset( $GLOBALS['filtered'][ $hook ] ) ) {
		return $GLOBALS['filtered'][ $hook ];
	}
	return array(
		'free_library_private_media_root' => $GLOBALS['dir'] . '/private',
		'free_library_document_root'      => $GLOBALS['dir'] . '/wp',
	)[ $hook ] ?? $value;
}
if ( ! function_exists( 'apply_filters' ) ) {
	function is_wp_error( $value ) { return $value instanceof WP_Error; }
	function add_action() {}
	function add_filter() {}
	function apply_filters( $hook, $value ) { return filtered( $hook, $value ); }
}
function wp_upload_dir() {
	return array( 'basedir' => $GLOBALS['dir'] . '/wp/uploads', 'baseurl' => 'https://library.example/wp-content/uploads' );
}
function wp_normalize_path( $path ) { return str_replace( '\\', '/', $path ); }
function trailingslashit( $path ) { return rtrim( $path, '/' ) . '/'; }
function user_trailingslashit( $path ) { return trailingslashit( $path ); }
function wp_basename( $path ) { return basename( $path ); }
function is_multisite() { return $GLOBALS['multisite']; }
function get_current_blog_id() { return $GLOBALS['site'] ?? 1; }
function wp_next_scheduled( $hook ) { return $GLOBALS['cron'][ $hook ] ?? false; }
function wp_schedule_single_event( $at, $hook ) { $GLOBALS['cron'][ $hook ] = $at; return true; }
function wp_unschedule_event( $at, $hook ) { unset( $at, $GLOBALS['cron'][ $hook ] ); return true; }
function get_post( $id ) { return isset( $GLOBALS['attached'][ $id ] ) ? (object) array( 'post_type' => 'attachment' ) : null; }
function get_attached_file( $id ) { return $GLOBALS['attached'][ $id ] ?? false; }
function is_user_logged_in() { return $GLOBALS['user'] > 0; }
function current_user_can( $capability ) { return 'manage_options' === $capability && $GLOBALS['can']; }
function get_permalink() { return 'https://library.example/library'; }
function free_library_get_item_for_permissions( $id ) {
	$found = $GLOBALS['wpdb']->pdo->query( 'SELECT * FROM wp_free_library_items WHERE id = ' . (int) $id )->fetch( PDO::FETCH_OBJ );
	if ( $found ) {
		$found->hidden = 'Hidden' === $found->title;
	}
	return $found ? $found : null;
}
function free_library_get_item_public_url( $item ) { return 'https://library.example/item/' . $item->id; }
function free_library_get_author_permalink( $slug ) { return 'https://library.example/author/' . $slug; }

$root = dirname( __DIR__, 2 ) . '/free-library/includes/';
foreach ( array(
	'class-free-library-database.php',
	'services/class-free-library-local-storage.php',
	'class-free-library-google-authorization.php',
	'class-free-library-google-drive-api.php',
	'core/class-free-library-stored-files-table.php',
	'core/class-free-library-stored-file-references.php',
	'core/class-free-library-stored-file-uses.php',
	'core/class-free-library-stored-files-look.php',
	'core/class-free-library-stored-file-eligibility.php',
	'core/class-free-library-stored-file-search.php',
	'core/class-free-library-stored-files-deletion.php',
	'core/class-free-library-stored-files-moving.php',
	'services/class-free-library-stored-files.php',
	'rest-api/class-free-library-rest-stored-files-controller.php',
) as $file ) {
	require_once $root . $file;
}

// The look logs a pass that fails; the test brings that about.
ini_set( 'error_log', $GLOBALS['dir'] . '/errors.log' );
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
register_shutdown_function(
	static function () {
		$entries = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $GLOBALS['dir'], FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
		foreach ( $entries as $entry ) {
			$entry->isDir() && ! $entry->isLink() ? rmdir( $entry->getPathname() ) : unlink( $entry->getPathname() );
		}
		rmdir( $GLOBALS['dir'] );
	}
);

// ------------------------------------------------------------ A library.

const ROOT_FOLDER     = 'rootfolder000000000001';
const SUB_FOLDER      = 'subfolder0000000000001';
const SUBTITLE_FOLDER = 'subtitlefolder00000001';
const RESOURCE_FOLDER = 'resourcefolder00000001';

/** The Drive id of a name, as long as a real one. */
function drive_id( string $name ): string {
	return str_pad( preg_replace( '/[^a-z]/', '', strtolower( $name ) ), 24, 'x' );
}
function put( string $path, int $size, bool $old = true ): void {
	$full = $GLOBALS['dir'] . '/' . $path;
	if ( ! is_dir( dirname( $full ) ) ) {
		mkdir( dirname( $full ), 0700, true );
	}
	file_put_contents( $full, str_repeat( 'x', $size ) );
	if ( $old ) {
		touch( $full, time() - 30 * DAY_IN_SECONDS );
	}
}
function public_file( string $path, int $size = 10, bool $old = true ): void {
	put( 'wp/uploads/free-library/' . $path, $size, $old );
}
function private_file( string $path, int $size = 10 ): void {
	put( 'private/' . $path, $size );
}
function row( string $table, array $data ): void {
	$pdo    = $GLOBALS['wpdb']->pdo;
	$values = array_map( static fn( $value ) => null === $value ? 'NULL' : $pdo->quote( is_array( $value ) ? json_encode( $value ) : (string) $value ), $data );
	$pdo->exec( "INSERT INTO wp_free_library_{$table} (" . implode( ',', array_keys( $data ) ) . ') VALUES (' . implode( ',', $values ) . ')' );
}
function version( int $id, int $item, string $type, string $value, string $status = 'ready', ?array $metadata = null ): void {
	row(
		'item_versions',
		array(
			'id'               => $id,
			'item_id'          => $item,
			'source_type'      => $type,
			'source_value'     => $value,
			'readiness_status' => $status,
			'source_metadata'  => $metadata,
		)
	);
}

/** The two tables as the plugin declares them, in SQLite's words. */
function create_tables(): void {
	$GLOBALS['ddl'] = array();
	$create         = new ReflectionMethod( Free_Library_Database::class, 'create_stored_file_tables' );
	$create->invoke( Free_Library_Database::instance(), '' );
	foreach ( $GLOBALS['ddl'] as $sql ) {
		$sql = str_replace( 'id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT', 'id INTEGER PRIMARY KEY AUTOINCREMENT', $sql );
		$sql = str_replace( ' UNSIGNED', '', $sql );
		// The last step of a look needs transactions, whatever the server's default is.
		check( str_contains( $sql, ') ENGINE=InnoDB' ), 'A table with transactions.' );
		$sql = str_replace( ' ENGINE=InnoDB', '', $sql );
		$sql = preg_replace( '/,\s*PRIMARY KEY \(id\)/', '', $sql );
		$sql = preg_replace( '/UNIQUE KEY \w+ /', 'UNIQUE ', $sql );
		$sql = preg_replace( '/,\s*KEY \w+ \([^)]*\)/', '', $sql );
		// Names compare without regard to case, as they do in MySQL; keys do not.
		$GLOBALS['wpdb']->pdo->exec( $sql );
	}
}
function dbDelta( $sql ) {
	$GLOBALS['ddl'][] = $sql;
}

function library(): Test_Drive {
	$GLOBALS['wpdb']    = new Test_WPDB();
	$GLOBALS['options'] = array(
		'free_library_page_id'                           => 7,
		'free_library_google_drive_folder_id'            => ROOT_FOLDER,
		'free_library_subtitle_archive_folder_id'        => SUBTITLE_FOLDER,
		'free_library_resource_archive_folder_id'        => RESOURCE_FOLDER,
	);
	$GLOBALS['cron']    = array();
	$pdo                = $GLOBALS['wpdb']->pdo;
	create_tables();
	$pdo->exec( 'CREATE TABLE wp_free_library_items (id INTEGER PRIMARY KEY, title TEXT, description TEXT, thumbnail_path TEXT, og_image_path TEXT, extra_data TEXT, visibility TEXT DEFAULT \'public\')' );
	$pdo->exec( 'CREATE TABLE wp_free_library_authors (id INTEGER PRIMARY KEY, name TEXT, slug TEXT, photo_path TEXT, og_photo_path TEXT, photo_id TEXT)' );
	$pdo->exec( 'CREATE TABLE wp_free_library_item_versions (id INTEGER PRIMARY KEY, item_id INTEGER, source_type TEXT, source_value TEXT, readiness_status TEXT, source_metadata TEXT, version_role TEXT DEFAULT \'main\', file_type TEXT DEFAULT \'pdf\', original_filename TEXT DEFAULT \'\', is_encrypted INTEGER DEFAULT 0, source_hash TEXT DEFAULT \'\', provider_managed INTEGER DEFAULT 0)' );
	$pdo->exec( 'CREATE TABLE wp_free_library_lms_projection_revisions (id INTEGER PRIMARY KEY, lms_course_id INTEGER, lms_revision_id INTEGER, root_item_id INTEGER, projection_state TEXT, payload TEXT)' );
	$pdo->exec( 'CREATE TABLE wp_free_library_lms_subtitle_revisions (id INTEGER PRIMARY KEY, item_id INTEGER, predecessor_version_id INTEGER, successor_version_id INTEGER, revision_key TEXT)' );

	$url = 'https://library.example/wp-content/uploads/free-library/';
	row(
		'items',
		array(
			'id'             => 1,
			'title'          => 'A book about rivers',
			'description'    => '<p><img src="' . $url . 'items/1_book/in%20text.jpg"> and https://elsewhere.example/wp-content/uploads/free-library/items/1_book/not-ours.jpg</p>',
			'thumbnail_path' => 'free-library/items/1_book/cover.jpg',
			'og_image_path'  => 'items/1_book/og.webp',
			'extra_data'     => array(
				'cover_derivatives'                  => array(
					'source_path' => 'free-library/items/1_book/source.png',
					'profiles'    => array( 'thumbnail' => array( 'path' => 'free-library/items/1_book/cover-thumb.webp' ) ),
				),
				'periodical_cover_collage_v1'        => array( 'thumbnail_path' => 'free-library/items/1_book/collage.jpg' ),
				'file_operation_receipts_v1'         => array( array( 'result' => array( 'old_provider_ref' => array( 'google_drive_id' => drive_id( 'forgotten' ) ) ) ) ),
			),
		)
	);
	row( 'items', array( 'id' => 2, 'title' => 'Hidden' ) );
	row( 'authors', array( 'id' => 3, 'name' => 'Ada', 'slug' => 'ada', 'photo_path' => 'free-library/authors/3_ada/photo.jpg', 'photo_id' => '55' ) );

	public_file( 'items/1_book/book.pdf', 100 );
	version( 10, 1, 'local_file', 'free-library/items/1_book/book.pdf' );
	public_file( 'items/1_book/cover.jpg', 20 );
	public_file( 'items/1_book/og.webp', 21 );
	public_file( 'items/1_book/source.png', 22 );
	public_file( 'items/1_book/cover-thumb.webp', 23 );
	public_file( 'items/1_book/collage.jpg', 24 );
	public_file( 'items/1_book/in text.jpg', 25 );
	public_file( 'items/1_book/not-ours.jpg', 26 );
	public_file( 'authors/3_ada/photo.jpg', 27 );
	public_file( 'items/2_x/old-cover.jpg', 28 );
	public_file( 'items/2_x/trashed.pdf', 29 );
	version( 11, 2, 'local_file', 'free-library/items/2_x/trashed.pdf', 'trashed', array( 'pdf_replacement' => array( 'prior_cover' => array( 'thumbnail_path' => 'free-library/items/2_x/old-cover.jpg' ) ) ) );
	public_file( 'items/2_x/leaving.pdf', 30 );
	version( 12, 0, 'local_file', 'free-library/items/2_x/leaving.pdf', 'pending_delete' );
	public_file( 'items/2_x/staged.pdf', 31 );
	public_file( 'temp/preview.jpg', 5 );
	version( 13, 0, 'local_file', 'free-library/items/2_x/staged.pdf', 'pending', array( 'staged_preview_path' => 'free-library/temp/preview.jpg' ) );
	public_file( 'items/2_x/orphan.pdf', 32 );
	public_file( 'items/2_x/fresh.pdf', 33, false );
	public_file( 'reading-app-covers/abc.jpg', 6 );
	public_file( 'reading-app-covers/index.php', 6 );
	public_file( 'index.php', 6 );
	public_file( '.htaccess', 6 );
	put( 'elsewhere/secret.pdf', 7 );
	if ( ! is_link( $GLOBALS['dir'] . '/wp/uploads/free-library/items/link' ) ) {
		symlink( $GLOBALS['dir'] . '/elsewhere', $GLOBALS['dir'] . '/wp/uploads/free-library/items/link' );
	}

	private_file( 'items/2_x/secret.pdf', 40 );
	version( 14, 2, 'local_file', 'protected-local://items/2_x/secret.pdf' );
	private_file( 'items/2_x/old.srt', 41 );
	private_file( 'items/2_x/migrated.doc', 42 );
	private_file( 'items/2_x/new.vtt', 43 );
	version(
		15,
		2,
		'local_file',
		'protected-local://items/2_x/new.vtt',
		'ready',
		array(
			'original_source_type'  => 'local_file',
			'original_source_value' => 'protected-local://items/2_x/old.srt',
			'lms_migration'         => array( 'original_source_value' => 'protected-local://items/2_x/migrated.doc' ),
			'subtitle_archive'      => array( 'original_drive_id' => drive_id( 'raw' ), 'canonical_drive_id' => drive_id( 'canonical' ) ),
			'lms_document_upload'   => array( 'original_drive_id' => drive_id( 'document' ), 'resource_archive_folder_id' => RESOURCE_FOLDER ),
		)
	);
	private_file( 'imports/list.zip', 8 );
	private_file( 'copying/5-abc.part', 9 );
	private_file( 'sent-files/0a1b.part', 9 );
	private_file( 'source-covers/wp_/hash', 9 );

	// Versions without an item: one a course keeps, one replaced subtitle of a course's history.
	private_file( 'items/2_x/lesson.pdf', 44 );
	version( 16, 0, 'local_file', 'protected-local://items/2_x/lesson.pdf', 'ready', array( 'lms_upload_claim' => array( 'course_id' => 9 ) ) );
	private_file( 'items/2_x/earlier.vtt', 45 );
	version( 17, 0, 'local_file', 'protected-local://items/2_x/earlier.vtt' );
	row( 'lms_subtitle_revisions', array( 'id' => 1, 'item_id' => 2, 'predecessor_version_id' => 17, 'successor_version_id' => 15, 'revision_key' => 'r1' ) );
	$GLOBALS['held'] = array( 16 );

	put( 'wp/uploads/2026/01/portrait.jpg', 50 );
	$GLOBALS['attached'] = array( 55 => $GLOBALS['dir'] . '/wp/uploads/2026/01/portrait.jpg' );
	version( 18, 1, 'media_library_id', '56' );

	$drive = new Test_Drive();
	$file  = static function ( string $name, ?string $parent, $size = '1000', array $more = array() ) use ( $drive ): void {
		$drive->files[ drive_id( $name ) ] = $more + array(
			'parent'        => $parent,
			'name'          => $name,
			'mimeType'      => 'application/pdf',
			'size'          => $size,
			'modifiedTime'  => '2025-01-01T00:00:00.000Z',
			'permissionIds' => array( 'owner' ),
		);
	};
	$drive->files[ SUB_FOLDER ]      = array( 'parent' => ROOT_FOLDER, 'name' => '1_A book', 'mimeType' => 'application/vnd.google-apps.folder', 'size' => null, 'modifiedTime' => null, 'permissionIds' => array() );
	$drive->files[ RESOURCE_FOLDER ] = array( 'parent' => ROOT_FOLDER, 'name' => 'Free Library resource archives', 'mimeType' => 'application/vnd.google-apps.folder', 'size' => null, 'modifiedTime' => null, 'permissionIds' => array() );
	$file( 'shared', SUB_FOLDER, '1001', array( 'permissionIds' => array( 'owner', 'anyoneWithLink' ) ) );
	$file( 'attachment', ROOT_FOLDER, '1002' );
	$file( 'linked', ROOT_FOLDER, '1003' );
	$file( 'portrait', ROOT_FOLDER, '1004' );
	$file( 'forgotten', ROOT_FOLDER, '1005' );
	$file( 'native', ROOT_FOLDER, null );
	$file( 'raw', SUBTITLE_FOLDER, '1006' );
	$file( 'canonical', SUBTITLE_FOLDER, '1007' );
	$file( 'document', RESOURCE_FOLDER, '1008' );
	$file( 'adopted', null, '1009' );
	$file( 'binned', ROOT_FOLDER, '1010', array( 'trashed' => true ) );
	version( 20, 1, 'google_drive', drive_id( 'shared' ) );
	version( 21, 1, 'google_drive', drive_id( 'adopted' ) );
	version( 22, 1, 'google_drive', drive_id( 'binned' ) );
	version( 23, 1, 'google_drive', drive_id( 'gone' ) );
	row(
		'lms_projection_revisions',
		array(
			'id'               => 1,
			'lms_course_id'    => 9,
			'lms_revision_id'  => 1,
			'root_item_id'     => 1,
			'projection_state' => 'promoted',
			'payload'          => array(
				'course'                => array( 'image_url' => $url . 'items/1_book/og.webp' ),
				'attachments'           => array( array( 'gdrive_file_id' => drive_id( 'attachment' ) ), array( 'url' => 'https://drive.google.com/file/d/' . drive_id( 'linked' ) . '/view' ) ),
				'course_relationships'  => array( 'organisers' => array( array( 'photo_url' => 'https://drive.google.com/uc?export=view&id=' . drive_id( 'portrait' ) ) ) ),
				'media_tracks'          => array( array( 'sources' => array( array( 'provider' => 'library', 'provider_ref' => 'protected-local://items/2_x/secret.pdf' ) ) ) ),
			),
		)
	);
	return $drive;
}

/** Run a new look to its end. */
function look( Test_Drive $drive, int $seconds = 20 ): void {
	( new Free_Library_Stored_Files_Look( $drive ) )->request();
	for ( $passes = 0; $passes < 500; $passes++ ) {
		$outcome = ( new Free_Library_Stored_Files_Look( $drive ) )->pass( $seconds );
		if ( 'done' === $outcome ) {
			return;
		}
		check( 'more' === $outcome, 'A pass that is not the last says there is more: ' . $outcome );
	}
	check( false, 'The look never ended.' );
}
function select( string $sql ): array {
	return $GLOBALS['wpdb']->pdo->query( $sql )->fetchAll( PDO::FETCH_ASSOC );
}
/** What the records say of each file, without ids and the numbers of looks. */
function records(): array {
	$records = array();
	foreach ( select( 'SELECT * FROM wp_free_library_stored_files WHERE is_folder = 0' ) as $file ) {
		$uses = array();
		foreach ( select( 'SELECT * FROM wp_free_library_stored_file_uses WHERE file_id = ' . (int) $file['id'] ) as $use ) {
			$uses[] = "{$use['role']} of {$use['owner_type']} {$use['owner_id']} version {$use['version_id']}";
		}
		sort( $uses );
		$records[ $file['storage'] . ' ' . $file['file_key'] ] = array(
			'name'       => $file['name'],
			'folder'     => $file['folder'],
			'size'       => $file['size_bytes'],
			'visibility' => $file['visibility'],
			'state'      => $file['state'],
			'standing'   => $file['standing'],
			'uses'       => $uses,
		);
	}
	ksort( $records );
	return $records;
}
/** `standing state` of the file with this name. */
function stands( string $name ): string {
	foreach ( records() as $record ) {
		if ( $name === $record['name'] ) {
			return $record['standing'] . ' ' . $record['state'];
		}
	}
	return 'no record';
}
function problems(): array {
	return array_map( static fn( $problem ) => $problem['storage'] . ' ' . $problem['reason'], Free_Library_Stored_Files_Look::state()['problems'] );
}


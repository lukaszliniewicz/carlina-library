<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Standalone contract with its own small doubles.
/**
 * The list of stored files (ADR-0197): the look, its standings, what it leaves alone, and the routes.
 *
 * The classes under test are real, walk a real temporary folder and run their SQL
 * against SQLite in memory; WordPress, Drive and the courses are doubles.
 *
 * @package FreeLibraryTests
 */

declare( strict_types=1 );

$GLOBALS['dir'] = sys_get_temp_dir() . '/stored-files-' . bin2hex( random_bytes( 6 ) );
mkdir( $GLOBALS['dir'] . '/wp', 0700, true );
define( 'ABSPATH', $GLOBALS['dir'] . '/wp/' );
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

class WP_Error {
	public function __construct( private $code = '', private $message = '', private $data = array() ) {}
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
	public function get_error_data() { return $this->data; }
}
class WP_REST_Controller {}
class Google_Service_Drive_DriveFile {
	public function __construct( public array $fields = array() ) {}
}
class WP_REST_Server {
	const READABLE  = 'GET';
	const CREATABLE = 'POST';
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
	public PDO $pdo;

	public function __construct() {
		$this->pdo = new PDO( 'sqlite::memory:', null, null, array( PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_STRINGIFY_FETCHES => true ) );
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
		$sql = 'START TRANSACTION' === $sql ? 'BEGIN' : $sql;
		$sql = preg_replace_callback(
			'/ ON DUPLICATE KEY UPDATE (.+)$/sD',
			static fn( $found ) => ' ON CONFLICT DO UPDATE SET ' . preg_replace( '/VALUES\((\w+)\)/', 'excluded.$1', $found[1] ),
			$sql
		);
		return preg_replace( "/LIKE ('(?:[^']|'')*')/", "LIKE $1 ESCAPE '\\'", $sql );
	}
	private function fails( string $sql ): bool {
		$this->last_error = '' !== $this->fault && str_contains( $sql, $this->fault ) ? 'lost' : '';
		return '' !== $this->last_error;
	}
	public function query( $sql ) { return $this->fails( $sql ) ? false : $this->pdo->exec( $this->translate( $sql ) ); }
	public function get_results( $sql, $output = 'OBJECT' ) {
		return $this->fails( $sql ) ? array() : $this->pdo->query( $this->translate( $sql ) )->fetchAll( 'ARRAY_A' === $output ? PDO::FETCH_ASSOC : PDO::FETCH_OBJ );
	}
	public function get_var( $sql ) {
		if ( str_starts_with( $sql, 'SELECT GET_LOCK' ) ) {
			return $this->locked ? '0' : '1';
		}
		if ( str_starts_with( $sql, 'SELECT RELEASE_LOCK' ) ) {
			return '1';
		}
		$value = $this->pdo->query( $sql )->fetchColumn();
		return false === $value ? null : $value;
	}
	public function esc_like( $text ) { return addcslashes( $text, '_%\\' ); }
}

final class Free_Library_REST_API {
	public static function instance() { return new self(); }
	public function get_namespace() { return 'free-library/v1'; }
}
final class Free_Library_External_Media_Cleanup {
	const QUEUE_OPTION = 'free_library_external_media_cleanup_queue';
	public static function scoped_lock_name( string $name ): string { return $name . '_test'; }
}
final class Free_Library_LMS_Authoring_Adapter {
	public static function inspect_library_reference_deletion( array $ids ): array {
		$held = array_values( array_intersect( $ids, $GLOBALS['held'] ) );
		return array( 'decision' => $held ? 'blocked' : 'allow', 'library_version_ids' => $held );
	}
}
final class Free_Library_Policy_Service {
	public static function decide_item_metadata_view( $item ) { return array( 'allowed' => empty( $item->hidden ) ); }
}
/** Drive as a list of files by id; `parent` is null for a file the folders do not hold. */
final class Test_Drive {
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
function is_wp_error( $value ) { return $value instanceof WP_Error; }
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
function add_action() {}
function add_filter() {}
function register_rest_route( $space, $route ) { $GLOBALS['routes'][] = $space . $route; }
function apply_filters( $hook, $value ) {
	return array(
		'free_library_private_media_root' => $GLOBALS['dir'] . '/private',
		'free_library_document_root'      => $GLOBALS['dir'] . '/wp',
	)[ $hook ] ?? $value;
}
function wp_upload_dir() {
	return array( 'basedir' => $GLOBALS['dir'] . '/wp/uploads', 'baseurl' => 'https://library.example/wp-content/uploads' );
}
function wp_normalize_path( $path ) { return str_replace( '\\', '/', $path ); }
function trailingslashit( $path ) { return rtrim( $path, '/' ) . '/'; }
function user_trailingslashit( $path ) { return trailingslashit( $path ); }
function wp_basename( $path ) { return basename( $path ); }
function is_multisite() { return $GLOBALS['multisite']; }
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

$root = dirname( __DIR__ ) . '/free-library/includes/';
foreach ( array(
	'class-free-library-database.php',
	'services/class-free-library-local-storage.php',
	'class-free-library-google-authorization.php',
	'class-free-library-google-drive-api.php',
	'core/class-free-library-stored-files-table.php',
	'core/class-free-library-stored-file-references.php',
	'core/class-free-library-stored-file-uses.php',
	'core/class-free-library-stored-files-look.php',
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

// ------------------------------------------------------------ The list of Drive folders.

$service = new class() {
	public $files;
	public $asked = array();
	public function __construct() {
		$this->files = $this;
	}
	public function listFiles( $options ) {
		$this->asked[] = $options;
		return new class() {
			public function getFiles() {
				return array(
					new class() {
						public function getId() { return 'abc'; }
						public function getName() { return 'A book.pdf'; }
						public function getMimeType() { return 'application/pdf'; }
						public function getSize() { return '12'; }
						public function getModifiedTime() { return '2026-01-02T03:04:05.000Z'; }
						public function getParents() { return array( 'one' ); }
						public function getPermissionIds() { return array( 'anyoneWithLink' ); }
					},
				);
			}
			public function getNextPageToken() { return 'next-page'; }
		};
	}
};
final class Test_Drive_API extends Free_Library_Google_Drive_API {
	public $service;
	public $connected = true;
	public function is_authorized() { return $this->connected; }
	public function get_client() { return (object) array(); }
	protected function new_drive_service( $client ) { return $this->service; }
}
$api          = ( new ReflectionClass( Test_Drive_API::class ) )->newInstanceWithoutConstructor();
$api->service = $service;
$answer       = $api->list_folder_contents( array( 'one', 'two' ), 'from-here' );
same( "('one' in parents or 'two' in parents) and trashed = false", $service->asked[0]['q'], 'The folders are listed in one query.' );
same( array( 1000, 'from-here' ), array( $service->asked[0]['pageSize'], $service->asked[0]['pageToken'] ), 'A page of a thousand, from where the last ended.' );
same( 'nextPageToken, files(id,name,mimeType,size,modifiedTime,parents,permissionIds,trashed)', $service->asked[0]['fields'], 'Only the fields the list needs.' );
same( array( 'next-page', 'abc', array( 'anyoneWithLink' ) ), array( $answer['next'], $answer['files'][0]['id'], $answer['files'][0]['permissionIds'] ), 'The answer is plain.' );
check( is_wp_error( $api->list_folder_contents( array( "x' or '1" ) ) ) && is_wp_error( $api->list_folder_contents( array() ) ) && 1 === count( $service->asked ), 'A value that is no identifier, or no folder, never reaches Drive.' );
$api->connected = false;
check( is_wp_error( $api->list_folder_contents( array( 'one' ) ) ), 'Not connected, nothing is listed.' );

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
	$pdo->exec( 'CREATE TABLE wp_free_library_items (id INTEGER PRIMARY KEY, title TEXT, description TEXT, thumbnail_path TEXT, og_image_path TEXT, extra_data TEXT)' );
	$pdo->exec( 'CREATE TABLE wp_free_library_authors (id INTEGER PRIMARY KEY, name TEXT, slug TEXT, photo_path TEXT, og_photo_path TEXT, photo_id TEXT)' );
	$pdo->exec( 'CREATE TABLE wp_free_library_item_versions (id INTEGER PRIMARY KEY, item_id INTEGER, source_type TEXT, source_value TEXT, readiness_status TEXT, source_metadata TEXT)' );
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

// ------------------------------------------------------------ Every place, every standing.

$drive = library();
same( 'never', ( new Free_Library_Stored_Files_Look( $drive ) )->pass(), 'Nothing runs before a look is asked for.' );
same( 'never', ( new Free_Library_Stored_Files() )->summary()['look']['state'], 'And the summary says so.' );
look( $drive );
same( array(), problems(), 'Everything could be read.' );
foreach ( array(
	'used present'    => array( 'book.pdf', 'cover.jpg', 'og.webp', 'source.png', 'cover-thumb.webp', 'collage.jpg', 'in text.jpg', 'photo.jpg', 'secret.pdf', 'new.vtt', 'lesson.pdf', 'earlier.vtt', 'portrait.jpg', 'shared', 'adopted', 'attachment', 'linked', 'portrait', 'raw', 'canonical' ),
	// The earlier cover of a trashed version goes with it.
	'trash present'   => array( 'trashed.pdf', 'old-cover.jpg' ),
	'unused present'  => array( 'leaving.pdf', 'staged.pdf', 'orphan.pdf', 'not-ours.jpg', 'old.srt', 'migrated.doc', 'document', 'forgotten', 'native' ),
	'new present'     => array( 'fresh.pdf' ),
	'working present' => array( 'preview.jpg', 'abc.jpg', 'list.zip', 'hash' ),
) as $expected => $names ) {
	foreach ( $names as $name ) {
		same( $expected, stands( $name ), $name );
	}
}
$records = records();
same( array( 'used', 'binned' ), array( $records[ 'google_drive ' . drive_id( 'binned' ) ]['standing'], $records[ 'google_drive ' . drive_id( 'binned' ) ]['state'] ), 'A file in Drive’s own bin is found there.' );
same( 'missing', $records[ 'google_drive ' . drive_id( 'gone' ) ]['state'], 'A file Drive does not know is missing.' );
same( 'missing', $records['media_library 56']['state'], 'So is an attachment that is gone.' );
same( 40, count( $records ), 'Nothing else was recorded: no guard, hidden file, linked folder or Drive folder.' );
same( 'working', $records['server protected-local://copying/5-abc.part']['standing'], 'A copy being received is the Library\'s own working file.' );
same( array( 'file of item 1 version 10' ), $records['server free-library/items/1_book/book.pdf']['uses'], 'A version names its item.' );
same( array( 'course of course 9 version 16' ), $records['server protected-local://items/2_x/lesson.pdf']['uses'], 'A version without an item that a course keeps is the course’s.' );
same( array( 'course of course 0 version 17' ), $records['server protected-local://items/2_x/earlier.vtt']['uses'], 'So is a replaced subtitle of its history.' );
same( array( 'upload of library 0 version 13' ), $records['server free-library/items/2_x/staged.pdf']['uses'], 'An upload nobody has saved is one.' );
same( array( 'leaving of library 0 version 12' ), $records['server free-library/items/2_x/leaving.pdf']['uses'], 'A file asked to be removed is leaving.' );
same( array( 'original of item 2 version 15' ), $records['server protected-local://items/2_x/old.srt']['uses'], 'The original of a converted file is not a use.' );
same( array( 'original of item 2 version 15' ), $records[ 'google_drive ' . drive_id( 'document' ) ]['uses'], 'Nor the uploaded original of a document.' );
same( array( 'subtitle_archive of item 2 version 15' ), $records[ 'google_drive ' . drive_id( 'raw' ) ]['uses'], 'A subtitle archive is a use.' );
same( array( 'course of course 9 version 0', 'cover of item 1 version 0' ), $records['server free-library/items/1_book/og.webp']['uses'], 'A path without its root in a column, and the address of it in a course.' );
same( array( 'other of item 1 version 0' ), $records['server free-library/items/1_book/in text.jpg']['uses'], 'An address inside a longer text.' );
same( array( 'public', 'items/1_book', 'private' ), array( $records['server free-library/items/1_book/book.pdf']['visibility'], $records['server free-library/items/1_book/book.pdf']['folder'], $records['server protected-local://items/2_x/secret.pdf']['visibility'] ), 'Where a server file lies and who may see it.' );
same( array( 'shared', '1_A book', '1001', 'public' ), array_slice( array_values( $records[ 'google_drive ' . drive_id( 'shared' ) ] ), 0, 4 ), 'A Drive file has its folder’s name, size and visibility.' );
same( null, $records[ 'google_drive ' . drive_id( 'native' ) ]['size'], 'A Google document has no size.' );
check( ! array_diff( $drive->listed, array( ROOT_FOLDER, SUB_FOLDER, SUBTITLE_FOLDER, RESOURCE_FOLDER ) ), 'Nothing outside the Library’s folders is listed.' );
sort( $drive->asked );
$asked = array( drive_id( 'adopted' ), drive_id( 'binned' ), drive_id( 'gone' ) );
sort( $asked );
same( $asked, $drive->asked, 'Only the files that no walk saw are asked for by themselves.' );

// ------------------------------------------------------------ Again, and in pieces.

look( $drive );
same( $records, records(), 'A second look changes nothing.' );

$drive = library();
look( $drive, 0 );
$in_pieces = records();
same( $records, $in_pieces, 'A look taken up again after every single step ends the same.' );
look( $drive, 0 );
same( $records, records(), 'And so does the next one.' );

// ------------------------------------------------------------ A storage that fails, and files that come and go.

$public = $GLOBALS['dir'] . '/wp/uploads/free-library/';
unlink( $public . 'items/2_x/orphan.pdf' );
rename( $public . 'items/1_book/book.pdf', $GLOBALS['dir'] . '/book.pdf' );
$drive->fail = true;
unset( $drive->files[ drive_id( 'forgotten' ) ] );
$before = select( "SELECT * FROM wp_free_library_stored_files WHERE storage = 'google_drive' AND is_folder = 0 ORDER BY id" );
look( $drive );
same( array( 'google_drive drive_failed' ), problems(), 'The failure is said.' );
same( $before, select( "SELECT * FROM wp_free_library_stored_files WHERE storage = 'google_drive' AND is_folder = 0 ORDER BY id" ), 'Every Drive row is as it was.' );
same( 'used missing', stands( 'book.pdf' ), 'A file in use that is gone is missing.' );
same( 'no record', stands( 'orphan.pdf' ), 'A file nothing names that is gone is forgotten.' );

$drive->fail = false;
rename( $GLOBALS['dir'] . '/book.pdf', $public . 'items/1_book/book.pdf' );
look( $drive );
same( 'used present', stands( 'book.pdf' ), 'A file that comes back is there again.' );
same( 'gonexxxxxxxxxxxxxxxxxxxx', ( new Free_Library_Stored_Files() )->page( array( 'list' => 'missing', 'place' => 'google_drive', 'q' => '', 'sort' => 'name', 'order' => 'asc', 'page' => 1, 'per_page' => 1 ) )['rows'][0]['name'] ?? '', 'A file never seen is named by its id.' );
same( 'no record', stands( 'forgotten' ), 'Drive read in full, a file that left it is forgotten.' );

// The superuser reads a locked folder all the same.
if ( ! function_exists( 'posix_geteuid' ) || 0 !== posix_geteuid() ) {
	public_file( 'items/4_locked/kept.pdf' );
	look( $drive );
	unlink( $public . 'items/1_book/book.pdf' );
	chmod( $public . 'items/4_locked', 0 );
	look( $drive );
	chmod( $public . 'items/4_locked', 0700 );
	same( array( 'server unreadable' ), problems(), 'An unreadable folder is a problem.' );
	same( 'unused present', stands( 'kept.pdf' ), 'Its files keep what the last look said.' );
	same( 'used present', stands( 'book.pdf' ), 'And nothing on the server is called missing.' );
	public_file( 'items/1_book/book.pdf', 100 );

	$media = $GLOBALS['dir'] . '/wp/uploads/2026';
	chmod( $media, 0 );
	look( $drive );
	chmod( $media, 0700 );
	same( 'used present', stands( 'portrait.jpg' ), 'An attachment in a folder that may not be opened is not called missing.' );
	rename( $media, $media . '-away' );
	look( $drive );
	rename( $media . '-away', $media );
	same( 'used missing', stands( 'portrait.jpg' ), 'One whose folder is gone is.' );
	look( $drive );
}

foreach ( array( 'gone' => false, 'in the bin' => true ) as $how => $binned ) {
	$left        = $drive->files;
	$drive->away = array( ROOT_FOLDER => $binned );
	$drive->files = array_filter( $drive->files, static fn( array $file ) => ! in_array( $file['parent'], array( ROOT_FOLDER, SUB_FOLDER ), true ) );
	look( $drive );
	same( array( 'google_drive drive_folder' ), problems(), "A Drive folder that is {$how} is a problem." );
	same( 'unused present', stands( 'native' ), 'Not an empty one: its files are kept.' );
	$drive->away  = array();
	$drive->files = $left;
	look( $drive );
}
$GLOBALS['options']['free_library_google_drive_folder_id'] = '';
look( $drive );
same( array( 'google_drive drive_folder' ), problems(), 'So is one that is not set any more.' );
same( 'unused present', stands( 'native' ), 'Its files are kept too.' );
$GLOBALS['options']['free_library_google_drive_folder_id'] = ROOT_FOLDER;

$drive->connected = false;
$before           = select( "SELECT COUNT(*) AS files FROM wp_free_library_stored_files WHERE storage = 'google_drive'" );
look( $drive );
same( array( 'google_drive drive_not_connected' ), problems(), 'Drive files in use cannot be checked without Drive.' );
same( $before, select( "SELECT COUNT(*) AS files FROM wp_free_library_stored_files WHERE storage = 'google_drive'" ), 'And none is dropped.' );

rename( $GLOBALS['dir'] . '/private', $GLOBALS['dir'] . '/private-away' );
look( $drive );
rename( $GLOBALS['dir'] . '/private-away', $GLOBALS['dir'] . '/private' );
check( in_array( 'server root_unavailable', problems(), true ), 'A protected folder that is away is a problem.' );
same( 'used present', stands( 'secret.pdf' ), 'Not a folder of missing files.' );

// ------------------------------------------------------------ Faults, locks and limits.

$drive  = library();
look( $drive );
$before = records();
( new Free_Library_Stored_Files_Look( $drive ) )->request();
$GLOBALS['wpdb']->fault = 'FROM `wp_free_library_item_versions`';
$outcome                = 'more';
while ( 'more' === $outcome ) {
	$outcome = ( new Free_Library_Stored_Files_Look( $drive ) )->pass();
}
same( 'failed', $outcome, 'A read that fails stops the pass.' );
same( 'uses', Free_Library_Stored_Files_Look::state()['phase'], 'At where it was.' );
same( $before, records(), 'And nothing is called unused for it.' );
check( isset( $GLOBALS['cron'][ Free_Library_Stored_Files_Look::HOOK ] ), 'Another try is scheduled.' );
$GLOBALS['wpdb']->fault = '';
$running                = Free_Library_Stored_Files_Look::state();
( new Free_Library_Stored_Files_Look( $drive ) )->request();
same( $running, Free_Library_Stored_Files_Look::state(), 'A request while a look is under way changes nothing.' );
$GLOBALS['wpdb']->locked = true;
same( 'busy', ( new Free_Library_Stored_Files_Look( $drive ) )->pass(), 'Two passes never run together.' );
$GLOBALS['wpdb']->locked = false;
same( 'done', ( new Free_Library_Stored_Files_Look( $drive ) )->pass(), 'The interrupted look is finished.' );

( new Free_Library_Stored_Files_Look( $drive ) )->request();
$GLOBALS['wpdb']->pdo->exec( "UPDATE wp_free_library_item_versions SET readiness_status = 'trashed' WHERE id = 10" );
$GLOBALS['wpdb']->fault = 'SET standing = CASE';
same( 'failed', ( new Free_Library_Stored_Files_Look( $drive ) )->pass(), 'The last step fails.' );
$GLOBALS['wpdb']->fault = '';
same( 2, count( records()['server free-library/items/1_book/book.pdf']['uses'] ), 'The last step is undone as a whole: the earlier use is still there beside the new one.' );
same( 'used present', stands( 'book.pdf' ), 'And the standing with it.' );
same( 'done', ( new Free_Library_Stored_Files_Look( $drive ) )->pass(), 'The next pass ends the look.' );
same( 'trash present', stands( 'book.pdf' ), 'Then both change.' );

$GLOBALS['stuck'] = true;
$refused          = false;
try {
	( new Free_Library_Stored_Files_Look( $drive ) )->request();
} catch ( RuntimeException $error ) {
	$refused = true;
}
check( $refused, 'A look that could not be stored is not said to have started.' );
Free_Library_Stored_Files_Look::daily();
$GLOBALS['stuck'] = false;
same( 'done', Free_Library_Stored_Files_Look::state()['phase'], 'And the daily cleanup goes on without it.' );

for ( $id = 100; $id < 250; $id++ ) {
	version( $id, 1, 'google_drive', 'elsewhere' . str_pad( (string) $id, 15, '0' ) );
}
$drive->asked = array();
( new Free_Library_Stored_Files_Look( $drive ) )->request();
same( 'more', ( new Free_Library_Stored_Files_Look( $drive ) )->pass(), 'Too many to ask in one pass.' );
same( Free_Library_Stored_Files_Look::QUESTIONS, count( $drive->asked ), 'A hundred questions a pass.' );
same( 'done', ( new Free_Library_Stored_Files_Look( $drive ) )->pass(), 'The next one finishes.' );
same( 153, count( $drive->asked ), 'Each is asked once.' );
( new Free_Library_Stored_Files_Look( $drive ) )->request();
while ( 'check' !== Free_Library_Stored_Files_Look::state()['phase'] ) {
	( new Free_Library_Stored_Files_Look( $drive ) )->pass( 0 );
}
$drive->asked = array();
while ( ! $drive->asked ) {
	( new Free_Library_Stored_Files_Look( $drive ) )->pass( 0 );
}
same( 1, count( $drive->asked ), 'A pass whose time is up asks no further question.' );

$drive = library();
$drive->files[ drive_id( 'encoded' ) ] = array( 'name' => 'encoded' ) + $drive->files[ drive_id( 'native' ) ];
$drive->files[ drive_id( 'plainly' ) ] = array( 'name' => 'plainly' ) + $drive->files[ drive_id( 'native' ) ];
row( 'items', array( 'id' => 4, 'title' => 'Links', 'description' => '<a href="https://drive.google.com/uc?export=view&amp;id=' . drive_id( 'encoded' ) . '">one</a> https://drive.google.com/uc?export=view&id=' . drive_id( 'plainly' ) ) );
look( $drive );
same( array( 'used present', 'used present' ), array( stands( 'encoded' ), stands( 'plainly' ) ), 'An address counts with its ampersand as HTML writes it, and without.' );

$GLOBALS['multisite'] = true;
$drive                = library();
private_file( 'items/9_theirs/theirs.pdf' );
row( 'items', array( 'id' => 5, 'title' => 'Curious', 'description' => 'protected-local://items/9_theirs/theirs.pdf' ) );
look( $drive );
same( 'no record', stands( 'theirs.pdf' ), 'Nor does a text on one site say what lies in it.' );
same( 'used present', stands( 'secret.pdf' ), 'On a network a protected file in use is still checked.' );
same( 'no record', stands( 'list.zip' ), 'The protected folder, which other sites share, is not searched.' );
$GLOBALS['multisite'] = false;

// ------------------------------------------------------------ Who made a file.

/** `origin` of the file with this key. */
function origin( string $name ): ?string {
	$rows = select( 'SELECT origin FROM wp_free_library_stored_files WHERE file_key = ' . $GLOBALS['wpdb']->pdo->quote( drive_id( $name ) ) );
	return $rows ? $rows[0]['origin'] : null;
}
$drive = library();
Free_Library_Stored_Files_Table::note_origin( 'google_drive', drive_id( 'native' ), 'library' );
Free_Library_Stored_Files_Table::note_origin( 'google_drive', drive_id( 'native' ), 'adopted' );
Free_Library_Stored_Files_Table::note_origin( 'google_drive', drive_id( 'forgotten' ), 'adopted' );
Free_Library_Stored_Files_Table::note_origin( 'google_drive', drive_id( 'forgotten' ), 'library' );
Free_Library_Stored_Files_Table::note_origin( 'google_drive', drive_id( 'unwalked' ), 'library' );
same( array( 'library', 'adopted' ), array( origin( 'native' ), origin( 'forgotten' ) ), 'The first note stands.' );
$GLOBALS['options']['free_library_external_media_cleanup_queue'] = array(
	drive_id( 'raw' )       => array( 'provider' => 'google_drive', 'source_value' => drive_id( 'raw' ), 'reason' => 'subtitle_archive_original' ),
	drive_id( 'canonical' ) => array( 'provider' => 'google_drive', 'source_value' => drive_id( 'canonical' ), 'reason' => 'subtitle_archive_canonical' ),
	drive_id( 'linked' )    => array( 'provider' => 'google_drive', 'source_value' => drive_id( 'linked' ), 'reason' => 'auxiliary_cover_upload' ),
	drive_id( 'document' )  => array( 'provider' => 'google_drive', 'source_value' => drive_id( 'document' ), 'reason' => 'gdrive_processing_replaced_source' ),
	drive_id( 'forgotten' ) => array( 'provider' => 'google_drive', 'source_value' => drive_id( 'forgotten' ), 'reason' => 'subtitle_archive_original' ),
	drive_id( 'shared' )    => time(),
);
look( $drive );
same( array( 'library', 'library', 'library', '', 'adopted', '' ), array( origin( 'raw' ), origin( 'canonical' ), origin( 'linked' ), origin( 'document' ), origin( 'forgotten' ), origin( 'shared' ) ), 'The queue proves what the Library made, and a replaced original nothing.' );
same( 'library', origin( 'native' ), 'A look keeps who made a file.' );
same( 'library', origin( 'unwalked' ), 'A file made while a look runs keeps its note.' );
$GLOBALS['wpdb']->pdo->exec( "UPDATE wp_free_library_stored_files SET first_seen_at = '2000-01-01 00:00:00'" );
look( $drive );
same( null, origin( 'unwalked' ), 'One that stays nowhere to be found is forgotten.' );
same( 'library', origin( 'native' ), 'A second look keeps the note.' );

$GLOBALS['wpdb']->fault = 'stored_files';
Free_Library_Stored_Files_Table::note_origin( 'google_drive', drive_id( 'lost' ), 'library' );
$GLOBALS['wpdb']->fault = '';
same( array( null, '' ), array( origin( 'lost' ), $GLOBALS['wpdb']->last_error ), 'A note that cannot be written fails nobody and leaves no error behind.' );

// Every way the Library makes a file notes it.
$made = new class() {
	public $files;
	public function __construct() {
		$this->files = $this;
	}
	public function generateIds() {
		return new class() {
			public function getIds() { return array( drive_id( 'reserved' ) ); }
		};
	}
	public function create() {
		return new class() {
			public function getId() { return drive_id( 'reserved' ); }
		};
	}
};
function wp_remote_request() { return new WP_Error( 'offline' ); }
function wp_remote_retrieve_response_code() { return 500; }
$GLOBALS['wpdb']     = new Test_WPDB();
create_tables();
$api                 = ( new ReflectionClass( Test_Drive_API::class ) )->newInstanceWithoutConstructor();
$api->service        = $made;
$placeholder         = new ReflectionMethod( Free_Library_Google_Drive_API::class, 'create_private_archive_placeholder' );
$GLOBALS['options']['free_library_subtitle_archive_folder_id'] = SUBTITLE_FOLDER;
$placeholder->invoke( $api, $made, null, 'x.vtt', 'text/vtt', SUBTITLE_FOLDER, 'subtitle' );
same( 'library', origin( 'reserved' ), 'A private placeholder, even one that then cannot be restricted.' );
$drive_source = file_get_contents( $root . 'class-free-library-google-drive-api.php' );
same( 4, substr_count( $drive_source, 'self::note_made(' ), 'Upload, placeholder and both browser uploads note what they make; folders are not noted.' );

$adoption = file_get_contents( $root . 'services/class-free-library-gdrive-adoption-service.php' );
$noted    = strpos( $adoption, "note_origin( 'google_drive', (string) \$gdrive_id, 'adopted' )" );
check( false !== $noted && $noted < strpos( $adoption, '$staging->insert( $version_data )' ), 'An adopted file is noted before its version row is written.' );

// ------------------------------------------------------------ The routes.

$drive = library();
$rest  = new Free_Library_REST_Stored_Files_Controller( $drive );
$rest->register_routes();
same( array( 'free-library/v1/stored-files', 'free-library/v1/stored-files/summary', 'free-library/v1/stored-files/look' ), $GLOBALS['routes'], 'Three routes.' );
$GLOBALS['user'] = 0;
same( 401, $rest->manage_permissions_check( new Test_Request() )->get_error_data()['status'], 'Nobody signed in.' );
$GLOBALS['user'] = 1;
$GLOBALS['can']  = false;
same( 403, $rest->manage_permissions_check( new Test_Request() )->get_error_data()['status'], 'Not an administrator.' );
$GLOBALS['can'] = true;
same( true, $rest->manage_permissions_check( new Test_Request() ), 'An administrator.' );
$kept = $rest->keep_private( new WP_REST_Response(), null, new Test_Request( array(), '/free-library/v1/stored-files/summary' ) );
same( 'private, no-store', $kept->headers['Cache-Control'], 'Answers are not stored.' );

$started = $rest->look( new Test_Request() );
same( 202, $started->status, 'A look is accepted.' );
same( 'done', $started->data['look']['state'], 'A small library is read in the first pass.' );
$summary = $rest->get_summary( new Test_Request() )->data;
same( array( 'state', 'started_at', 'finished_at', 'files', 'problems' ), array_keys( $summary['look'] ), 'The look.' );
check( 1 === preg_match( '/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/', $summary['look']['finished_at'] ), 'Times are ISO.' );
same( array( 'server_public', 'server_private', 'google_drive', 'media_library' ), array_column( $summary['places'], 'place' ), 'The places.' );
same( 1, $summary['places'][3]['files'], 'A missing file takes no place.' );
same( 1, $summary['places'][2]['unsized'], 'A file of no known size is counted so.' );
same( array( 'used', 'unused', 'trash', 'missing', 'working' ), array_keys( $summary['lists'] ), 'The lists.' );
same( array( 'files' => 2, 'bytes' => 57 ), $summary['lists']['trash'], 'The trash.' );
same( 3, $summary['lists']['missing']['files'], 'Missing and binned.' );
same( 0, $summary['linked'], 'No version read from a source.' );
version( 30, 1, 'source_object', '00000000-0000-4000-8000-000000000001' );
same( 1, $rest->get_summary( new Test_Request() )->data['linked'], 'Versions read from sources are counted apart.' );

$get = static fn( array $params ) => $rest->get_files( new Test_Request( $params ) );
$all = $get( array() )->data;
same( count( records() ) - 5, $all['total'], 'All leaves out the working files.' );
same( array( 'id', 'name', 'place', 'folder', 'drive_url', 'size', 'modified_at', 'visibility', 'state', 'standing', 'uses_total', 'uses' ), array_keys( $all['rows'][0] ), 'A row.' );
$sizes = array_column( $all['rows'], 'size' );
$sorted = $sizes;
rsort( $sorted );
same( $sorted, $sizes, 'Largest first unless asked.' );
foreach ( array( 'used', 'unused', 'trash', 'missing', 'working' ) as $list ) {
	$page = $get( array( 'list' => $list, 'per_page' => '100' ) )->data;
	same( array( $summary['lists'][ $list ]['files'], $summary['lists'][ $list ]['bytes'] ), array( $page['total'], $page['bytes'] ), "The list {$list} has the summary's numbers." );
}
$second = $get( array( 'list' => 'trash', 'sort' => 'name', 'order' => 'asc', 'per_page' => 1, 'page' => 2 ) )->data;
same( array( 2, 'trashed.pdf' ), array( $second['total'], $second['rows'][0]['name'] ), 'Paging and sorting by name.' );
same( array(), array_diff( array_column( $get( array( 'place' => 'server_private' ) )->data['rows'], 'place' ), array( 'server_private' ) ), 'One place.' );
same( 'media_library', $get( array( 'place' => 'media_library', 'sort' => 'date' ) )->data['rows'][0]['place'], 'By date.' );
$found = $get( array( 'q' => 'RIVERS' ) )->data;
check( in_array( 'cover.jpg', array_column( $found['rows'], 'name' ), true ) && ! in_array( 'secret.pdf', array_column( $found['rows'], 'name' ), true ), 'A search finds the files of an item by its title.' );
same( 1, $get( array( 'q' => 'in text' ) )->data['total'], 'By name.' );
same( 0, $get( array( 'q' => '100%' ) )->data['total'], 'A percent sign is only itself.' );
same( 200, $get( array( 'q' => str_repeat( '文', 100 ) ) )->status, 'A search has a hundred characters in any script.' );

$og = $get( array( 'q' => 'og.webp' ) )->data['rows'][0];
same( array( 'items/1_book', null, 'public', 'present', 'used', 2 ), array( $og['folder'], $og['drive_url'], $og['visibility'], $og['state'], $og['standing'], $og['uses_total'] ), 'The row of a file.' );
same(
	array( 'role' => 'cover', 'owner' => 'item', 'title' => 'A book about rivers', 'url' => 'https://library.example/item/1', 'edit_url' => 'https://library.example/library/edit-item/1/' ),
	array_values( array_filter( $og['uses'], static fn( $use ) => 'item' === $use['owner'] ) )[0],
	'An item’s title and addresses.'
);
same( 'A book about rivers', array_values( array_filter( $og['uses'], static fn( $use ) => 'course' === $use['owner'] ) )[0]['title'], 'A course is named by its Library item.' );
$photo = $get( array( 'q' => 'photo.jpg' ) )->data['rows'][0];
same( array( 'author', 'Ada', 'https://library.example/author/ada', null ), array( $photo['uses'][0]['owner'], $photo['uses'][0]['title'], $photo['uses'][0]['url'], $photo['uses'][0]['edit_url'] ), 'An author.' );
$secret = $get( array( 'q' => 'secret' ) )->data['rows'][0];
same( null, $secret['uses'][0]['title'], 'An item that may not be seen is not named.' );
$shared = $get( array( 'q' => 'shared', 'place' => 'google_drive' ) )->data['rows'][0];
same( array( 'https://drive.google.com/file/d/' . drive_id( 'shared' ) . '/view', '1_A book' ), array( $shared['drive_url'], $shared['folder'] ), 'A Drive file has its address.' );
for ( $id = 300; $id < 308; $id++ ) {
	version( $id, $id % 2, 'local_file', 'free-library/items/1_book/book.pdf' );
}
look( $drive );
$book = $get( array( 'q' => 'book.pdf' ) )->data['rows'][0];
same( array( 9, 5 ), array( $book['uses_total'], count( $book['uses'] ) ), 'At most five uses are named.' );
same( array(), array_intersect( array_column( $book['uses'], 'role' ), array( 'upload' ) ), 'The live ones first.' );

foreach ( array(
	array( 'list' => 'everything' ),
	array( 'place' => 'ftp' ),
	array( 'sort' => 'id' ),
	array( 'order' => 'up' ),
	array( 'page' => '0' ),
	array( 'page' => '1.5' ),
	array( 'per_page' => 101 ),
	array( 'q' => array( 'x' ) ),
	array( 'q' => str_repeat( 'x', 101 ) ),
) as $params ) {
	same( 400, $get( $params )->get_error_data()['status'], 'Refused: ' . json_encode( $params ) );
}
$GLOBALS['wpdb']->fault = 'stored_files';
same( 503, $get( array() )->get_error_data()['status'], 'An unreadable database is said.' );

echo "Stored files: {$assertions} assertions passed.\n";

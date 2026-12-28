<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Standalone contract with its own small doubles.
/**
 * Editions made by machine (ADR-0209): taking one in, every refusal, replays,
 * publishing, the list of those that wait, the routes and the MCP mapping, for
 * e-books and for recordings.
 *
 * The services, controllers, materialiser and EPUB validator are real and run
 * their SQL against SQLite in memory; WordPress and Google Drive are doubles.
 *
 * @package FreeLibraryTests
 */

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'MB_IN_BYTES', 1048576 );
define( 'GB_IN_BYTES', 1073741824 );
define( 'FREE_LIBRARY_PLUGIN_DIR', dirname( __DIR__ ) . '/free-library/' );

final class WP_Error {
	public function __construct( public $code = '', public $message = '', public $data = array() ) {}
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
	public function get_error_data() { return $this->data; }
}
class WP_REST_Controller {}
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
	public function __construct( private array $params = array(), private mixed $body = null, private string $route = '' ) {}
	public function get_param( $name ) { return $this->params[ $name ] ?? null; }
	public function get_json_params() { return $this->body; }
	public function get_body_params() { return array(); }
	public function get_route() { return $this->route; }
}

/** The part of wpdb these classes use, on SQLite. */
final class Test_WPDB {
	public $prefix     = 'wp_';
	public $last_error = '';
	/** Part of a query that fails. */
	public $fault = '';
	public PDO $pdo;

	public function __construct() {
		$this->pdo = new PDO( 'sqlite::memory:', null, null, array( PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_STRINGIFY_FETCHES => true ) );
		// The item lock is MySQL's; one connection always gets it.
		foreach ( array( 'GET_LOCK' => 2, 'RELEASE_LOCK' => 1 ) as $name => $arguments ) {
			$this->pdo->sqliteCreateFunction( $name, static fn() => 1, $arguments );
		}
	}
	private function value( $value ): string {
		return null === $value ? 'NULL' : $this->pdo->quote( (string) $value );
	}
	public function prepare( $query, ...$args ) {
		return preg_replace_callback(
			'/%[dsi]/',
			function ( $found ) use ( &$args ) {
				$value = array_shift( $args );
				return match ( $found[0] ) {
					'%d' => (string) (int) $value,
					'%i' => '`' . $value . '`',
					default => $this->value( $value ),
				};
			},
			$query
		);
	}
	private function run( string $sql ): ?PDOStatement {
		$this->last_error = '' !== $this->fault && str_contains( $sql, $this->fault ) ? 'lost' : '';
		if ( '' !== $this->last_error ) {
			return null;
		}
		$sql = str_replace( ' FOR UPDATE', '', $sql );
		$sql = str_replace( array( 'START TRANSACTION', ' AND NO CHAIN NO RELEASE' ), array( 'BEGIN', '' ), $sql );
		try {
			return $this->pdo->query( $sql );
		} catch ( PDOException $error ) {
			$this->last_error = $error->getMessage();
			return null;
		}
	}
	public function query( $sql ) {
		return $this->run( $sql ) ? 1 : false;
	}
	public function get_results( $sql, $output = 'OBJECT' ) {
		return $this->run( $sql )?->fetchAll( 'ARRAY_A' === $output ? PDO::FETCH_ASSOC : PDO::FETCH_OBJ ) ?? array();
	}
	public function get_row( $sql ) {
		return $this->get_results( $sql )[0] ?? null;
	}
	public function get_var( $sql ) {
		$value = $this->run( $sql )?->fetchColumn();
		return false === $value ? null : $value;
	}
	public function insert( $table, $data ) {
		$values = array_map( $this->value( ... ), $data );
		return $this->run( "INSERT INTO {$table} (" . implode( ',', array_keys( $data ) ) . ') VALUES (' . implode( ',', $values ) . ')' )?->rowCount() ?? false;
	}
	public function update( $table, $data, $where ) {
		$pair = fn( $column, $value ) => $column . ' = ' . $this->value( $value );
		return $this->run( "UPDATE {$table} SET " . implode( ', ', array_map( $pair, array_keys( $data ), $data ) ) . ' WHERE ' . implode( ' AND ', array_map( $pair, array_keys( $where ), $where ) ) )?->rowCount() ?? false;
	}
	public function esc_like( $text ) { return addcslashes( $text, '_%\\' ); }
}

/** Contents lists, as far as this step uses them: whose they are goes by the name of the file. */
final class Free_Library_Version_TOC_Service {
	public function source_fingerprint( $version ) { return hash( 'sha256', ( (object) $version )->id . ( (object) $version )->original_filename ); }
	public function readiness() { return array( 'ready' => true ); }
	public function table_name() { return 'wp_free_library_version_tocs'; }
}
final class Free_Library_REST_API {
	public static function instance() { return new self(); }
	public function get_namespace() { return 'free-library/v1'; }
}
final class Free_Library_Transaction_State {
	public static function is_active( $db ) { unset( $db ); return false; }
}
final class IARF_Translation_Review_V1 {
	public static function is_person_request() { return $GLOBALS['person']; }
}
final class Free_Library_Local_Storage {
	public function __construct( $initialize = true ) { unset( $initialize ); }
	public function get_path( $reference ) { return $GLOBALS['paths'][ $reference ] ?? null; }
	public static function is_protected_reference( $reference ) { return str_starts_with( (string) $reference, 'local://' ); }
}
final class Test_Drive_File {
	public function __construct( private string $sha, private int $size = 0, private bool $trashed = false ) {}
	public function getSize() { return $this->size; }
	public function getSha256Checksum() { return $this->sha; }
	public function getTrashed() { return $this->trashed; }
}
/** Answers what a file is from $GLOBALS['drive']; anything else fails. */
final class Test_Drive {
	public $downloads = 0;
	public function is_authorized() { return true; }
	public function get_file_details( $id, $fields, &$gone = false ) {
		$file = $GLOBALS['drive'][ $id ] ?? null;
		if ( null === $file ) {
			return new WP_Error( 'get_details_failed' );
		}
		if ( str_contains( $fields, 'sha256' ) ) {
			return new Test_Drive_File( $file['sha'], strlen( $file['bytes'] ) );
		}
		return array( 'id' => $id, 'size' => strlen( $file['bytes'] ), 'mimeType' => 'application/pdf' );
	}
	/** Bytes asked for in ranges, to show that the whole file is not fetched. */
	public $ranged = 0;
	public function download_file_range_to_path( $id, $path, $start, $end ) {
		$bytes         = (string) substr( $GLOBALS['drive'][ $id ]['bytes'], $start, $end - $start + 1 );
		$this->ranged += strlen( $bytes );
		file_put_contents( $path, $bytes );
		$this->maybe_break();
		return array( 'status' => 206 );
	}
	public function download_file_to_path_bounded( $id, $path ) {
		++$this->downloads;
		$written = file_put_contents( $path, $GLOBALS['drive'][ $id ]['bytes'] );
		$this->maybe_break();
		return $written;
	}
	/** The connection goes after some bytes were written. */
	public $breaks = false;
	private function maybe_break() {
		if ( $this->breaks ) {
			throw new RuntimeException( 'The connection was lost.' );
		}
	}
}

function __( $text ) { return $text; }
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function add_action() {}
function add_filter() {}
function apply_filters( $hook, $value, ...$about ) {
	$GLOBALS['asked'][ $hook ] = $about;
	return $GLOBALS['filters'][ $hook ] ?? $value;
}
function wp_max_upload_size() { return 64 * MB_IN_BYTES; }
function register_rest_route( $space, $route, $args ) { $GLOBALS['routes'][ $space . $route ] = $args; }
function get_option( $name, $fallback = false ) { return 'free_library_page_id' === $name ? 7 : $fallback; }
function get_permalink() { return 'https://library.example/library'; }
function trailingslashit( $path ) { return rtrim( $path, '/' ) . '/'; }
function user_trailingslashit( $path ) { return trailingslashit( $path ); }
function wp_json_encode( $value, $flags = 0 ) { return json_encode( $value, $flags ); }
function sanitize_text_field( $text ) { return trim( preg_replace( '/\s+/', ' ', strip_tags( (string) $text ) ) ); }
function get_temp_dir() { return $GLOBALS['dir'] . '/'; }
function wp_generate_password() { static $next = 0; return 'x' . ++$next; }
function wp_delete_file( $path ) { @unlink( $path ); }
function wp_cache_delete() { return true; }
function get_attached_file( $id ) { return $GLOBALS['paths'][ 'media:' . $id ] ?? false; }
function get_userdata( $id ) { return (object) array( 'ID' => $id, 'display_name' => 'Person ' . $id ); }
function get_current_user_id() { return $GLOBALS['user']; }
function is_user_logged_in() { return $GLOBALS['user'] > 0; }
function free_library_decrypt( $cipher ) { return substr( $cipher, 4 ); }
function free_library_get_item_public_url( $item ) { return 'https://library.example/item/' . $item->id; }
function free_library_assert_item_library_writable() { return true; }
/** User 1 is an editor, user 2 looks after items with their own author_id. */
function free_library_is_editor_or_admin( $user = 0 ) { return 1 === ( (int) $user ?: $GLOBALS['user'] ); }
function free_library_get_item_for_permissions( $item ) { return $GLOBALS['wpdb']->get_row( 'SELECT * FROM wp_free_library_items WHERE id = ' . (int) $item ); }
function free_library_user_can_edit_item( $item, $params = array(), $user = 0 ) {
	unset( $params );
	$user = (int) $user ?: $GLOBALS['user'];
	$id   = is_object( $item ) ? (int) $item->id : (int) $item;
	return 1 === $user || ( $user > 1 && $user === (int) $GLOBALS['wpdb']->get_var( "SELECT author_id FROM wp_free_library_items WHERE id = {$id}" ) );
}
function free_library_bump_public_cache_version() { ++$GLOBALS['bumps']; }

// The helpers file cannot be loaded beside these doubles, so the one function is taken from it as it is.
preg_match( '/^function free_library_audio_format_for_version\(.*?^}/ms', (string) file_get_contents( FREE_LIBRARY_PLUGIN_DIR . 'includes/free-library-helpers.php' ), $helper );
eval( $helper[0] ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- This plugin's own source.

require_once __DIR__ . '/../free-library/includes/services/class-free-library-bibliography-service.php';
$root = FREE_LIBRARY_PLUGIN_DIR . 'includes/';
foreach ( array(
	'class-free-library-database.php',
	'free-library-language-normalization.php',
	'core/class-free-library-derived-editions.php',
	'core/class-free-library-version-withdrawal.php',
	'core/class-free-library-stored-text.php',
	'services/class-free-library-epub-validator.php',
	'services/class-free-library-item-file-service.php',
	'services/class-free-library-doctor.php',
	'services/class-free-library-edition-service.php',
	'mcp/class-free-library-mcp-operation-manifest.php',
	'rest-api/class-free-library-rest-item-files-controller.php',
	'rest-api/class-free-library-rest-editions-controller.php',
	'class-free-library-mcp-server.php',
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
function refused( $answer, string $code, int $status, string $message ) {
	$got = is_wp_error( $answer ) ? $answer->get_error_code() . ' ' . ( $answer->get_error_data()['status'] ?? '' ) : 'no error';
	check( "{$code} {$status}" === $got, "{$message}: expected {$code} {$status}, got {$got}" );
}

// ------------------------------------------------------------ A library.

$GLOBALS['dir'] = sys_get_temp_dir() . '/editions-test-' . getmypid() . '-' . bin2hex( random_bytes( 4 ) );
mkdir( $GLOBALS['dir'] );
register_shutdown_function(
	static function () {
		array_map( 'unlink', glob( $GLOBALS['dir'] . '/*' ) );
		rmdir( $GLOBALS['dir'] );
	}
);

function epub( string $text ): string {
	$path = $GLOBALS['dir'] . '/' . md5( $text ) . '.epub';
	$zip  = new ZipArchive();
	$zip->open( $path, ZipArchive::CREATE | ZipArchive::OVERWRITE );
	$zip->addFromString( 'mimetype', 'application/epub+zip' );
	$zip->setCompressionName( 'mimetype', ZipArchive::CM_STORE );
	$zip->addFromString( 'META-INF/container.xml', '<?xml version="1.0"?><container version="1.0" xmlns="urn:oasis:names:tc:opendocument:xmlns:container"><rootfiles><rootfile full-path="c.opf" media-type="application/oebps-package+xml"/></rootfiles></container>' );
	$zip->addFromString( 'c.opf', '<?xml version="1.0"?><package version="3.0" unique-identifier="uid" xmlns="http://www.idpf.org/2007/opf"><metadata xmlns:dc="http://purl.org/dc/elements/1.1/"><dc:title>F</dc:title><dc:language>en</dc:language><dc:identifier id="uid">urn:uuid:f</dc:identifier></metadata><manifest><item id="ch1" href="ch1.xhtml" media-type="application/xhtml+xml"/></manifest><spine><itemref idref="ch1"/></spine></package>' );
	$zip->addFromString( 'ch1.xhtml', '<html xmlns="http://www.w3.org/1999/xhtml"><head><title>F</title></head><body><p>' . $text . '</p></body></html>' );
	$zip->close();
	return $path;
}

const SCAN = "%PDF-1.7\nan invented scan";

function row( string $table, array $data ): void {
	$GLOBALS['wpdb']->insert( 'wp_free_library_' . $table, $data );
	check( '' === $GLOBALS['wpdb']->last_error, 'fixture row: ' . $GLOBALS['wpdb']->last_error );
}
/** A version row, by default a ready PDF of item 10 on this server. */
function version( int $id, array $fields = array() ): void {
	$fields += array(
		'id'                => $id,
		'item_id'           => 10,
		'author_id'         => 1,
		'file_type'         => 'pdf',
		'source_type'       => 'local_file',
		'source_value'      => 'local://scan',
		'original_filename' => 'scan.pdf',
		'language_code'     => 'de',
		'readiness_status'  => 'ready',
	);
	row( 'item_versions', $fields );
}
/** An uploaded EPUB that nobody has attached. */
function staged( int $id, string $text = 'One.', array $fields = array() ): string {
	$path = epub( $text );
	$GLOBALS['paths'][ 'local://staged' . $id ] = $path;
	version(
		$id,
		$fields + array(
			'item_id'           => 0,
			'file_type'         => 'epub',
			'source_value'      => 'local://staged' . $id,
			'original_filename' => 'book.epub',
			'language_code'     => 'en',
			'version_role'      => 'main',
		)
	);
	return hash_file( 'sha256', $path );
}
function library(): void {
	$GLOBALS['wpdb']   = new Test_WPDB();
	$GLOBALS['user']   = 1;
	$GLOBALS['person'] = false;
	$GLOBALS['bumps']  = 0;
	$GLOBALS['drive']  = array();
	$scan              = $GLOBALS['dir'] . '/scan.pdf';
	file_put_contents( $scan, SCAN );
	$GLOBALS['paths'] = array( 'local://scan' => $scan );
	foreach ( array(
		'items'              => 'id INTEGER PRIMARY KEY, parent_id INTEGER DEFAULT 0, title TEXT, status TEXT, visibility TEXT DEFAULT \'public\', author_id INTEGER, extra_data TEXT, content_revision INTEGER DEFAULT 1',
		'version_tocs'       => 'version_id INTEGER PRIMARY KEY, draft_json TEXT, draft_content_hash TEXT, draft_source_fingerprint TEXT',
		'item_versions'      => 'id INTEGER PRIMARY KEY, item_id INTEGER, author_id INTEGER, file_type TEXT, source_type TEXT, source_value TEXT, is_encrypted INTEGER DEFAULT 0, original_filename TEXT, language_code TEXT, variant_label TEXT, version_role TEXT, is_primary INTEGER DEFAULT 0, source_version_id INTEGER, source_metadata TEXT, readiness_status TEXT, source_hash TEXT',
		'derived_editions'   => 'id INTEGER PRIMARY KEY, version_id INTEGER UNIQUE, item_id INTEGER, request_hash TEXT UNIQUE, kind TEXT, source_version_id INTEGER, source_format TEXT, source_hash TEXT, content_hash TEXT, size_bytes INTEGER, tool TEXT, tool_version TEXT, model TEXT, voice TEXT, settings TEXT, made_at TEXT, brought_at TEXT, brought_by INTEGER, brought_through TEXT, published_at TEXT, published_by INTEGER, published_through TEXT',
		'origins'            => 'id INTEGER PRIMARY KEY, version_id INTEGER, content_hash TEXT, found_later INTEGER DEFAULT 0',
		'terms'              => 'term_id INTEGER PRIMARY KEY, taxonomy TEXT, slug TEXT, name TEXT',
		'term_relationships' => 'item_id INTEGER, term_id INTEGER',
	) as $table => $columns ) {
		$GLOBALS['wpdb']->pdo->exec( "CREATE TABLE wp_free_library_{$table} ({$columns})" );
	}
	row( 'items', array( 'id' => 5, 'title' => 'A shelf', 'status' => 'publish', 'author_id' => 1 ) );
	row( 'items', array( 'id' => 10, 'parent_id' => 5, 'title' => 'An invented book', 'status' => 'publish', 'author_id' => 2 ) );
	row( 'terms', array( 'term_id' => 1, 'taxonomy' => 'type', 'slug' => 'book', 'name' => 'Book' ) );
	row( 'term_relationships', array( 'item_id' => 10, 'term_id' => 1 ) );
	version( 12 );
}
function dump(): string {
	$all = array();
	foreach ( array( 'items', 'item_versions', 'derived_editions' ) as $table ) {
		$all[] = $GLOBALS['wpdb']->get_results( "SELECT * FROM wp_free_library_{$table}", 'ARRAY_A' );
	}
	return serialize( $all );
}
function request( string $sha, array $changes = array() ): array {
	return array_merge(
		array(
			'kind'              => 'text',
			'source_version_id' => 12,
			'source_sha256'     => hash( 'sha256', SCAN ),
			'staged_version_id' => 34,
			'sha256'            => $sha,
			'made_with'         => array(
				'tool'     => 'Some Program',
				'version'  => '1.2',
				'settings' => array( 'pages' => 3, 'columns' => true ),
				'made_at'  => '2026-12-26T11:00:00+01:00',
			),
			'key'               => 'caller-key-0000001',
		),
		$changes
	);
}
function attach( array $data, int $user = 1, bool $dry = false, ?object $drive = null ) {
	return ( new Free_Library_Edition_Service( $drive ) )->attach( 10, $data, $user, $dry );
}
function publish( array $data = array(), int $version = 34, int $user = 1, bool $dry = false ) {
	return ( new Free_Library_Edition_Service() )->publish( 10, $version, $data, $user, $dry );
}
function column( string $table, int $id, string $column ) {
	return $GLOBALS['wpdb']->get_var( "SELECT {$column} FROM wp_free_library_{$table} WHERE id = {$id}" );
}
const PD = array( 'basis' => 'public_domain' );

// ------------------------------------------------------------ Shape and rights.

library();
$sha = staged( 34 );
foreach ( array(
	'kind'              => 'video',
	'source_version_id' => '12',
	'staged_version_id' => 0,
	'sha256'            => strtoupper( $sha ),
	'source_sha256'     => 'x',
	'key'               => 'short',
	'language_code'     => 'not a language!',
	'label'             => str_repeat( 'a', 101 ),
	'file_name'         => 4,
) as $field => $value ) {
	refused( attach( request( $sha, array( $field => $value ) ) ), 'edition_invalid_request', 400, "a wrong {$field}" );
}
foreach ( array(
	array(),
	array( 'tool' => '' ),
	array( 'tool' => 'P', 'extra' => 1 ),
	array( 'tool' => 'P', 'settings' => array( 'a' => array() ) ),
	array( 'tool' => 'P', 'settings' => array( 1, 2 ) ),
	array( 'tool' => 'P', 'settings' => array( 'a' => str_repeat( 'x', 4096 ) ) ),
	array( 'tool' => 'P', 'settings' => array_fill_keys( range( 100, 140 ), 1 ) ),
	array( 'tool' => 'P', 'made_at' => 'yesterday' ),
) as $made_with ) {
	refused( attach( request( $sha, array( 'made_with' => $made_with ) ) ), 'edition_invalid_request', 400, 'a wrong made_with ' . json_encode( $made_with ) );
}
refused( attach( request( $sha, array( 'rights' => PD ) ) ), 'edition_unknown_field', 400, 'an unknown field' );
refused( attach( request( $sha ), 3 ), 'rest_forbidden', 403, 'a caller who may not edit' );
refused( attach( request( $sha, array( 'source_version_id' => 34 ) ) ), 'edition_source_not_found', 404, 'a source of no item' );
version( 13, array( 'item_id' => 5 ) );
refused( attach( request( $sha, array( 'source_version_id' => 13 ) ) ), 'edition_source_not_found', 404, 'a source of another item' );

// ------------------------------------------------------------ Source and staged file.

foreach ( array(
	14 => array( 'readiness_status' => 'trashed' ),
	15 => array( 'readiness_status' => 'waiting' ),
	16 => array( 'file_type' => 'epub' ),
	17 => array( 'source_metadata' => '{"pdf_replacement":{"replaced_by":12}}' ),
) as $id => $fields ) {
	version( $id, $fields );
	refused( attach( request( $sha, array( 'source_version_id' => $id ) ) ), 'edition_source_unusable', 409, "an unusable source {$id}" );
}
refused( attach( request( $sha, array( 'source_sha256' => str_repeat( '0', 64 ) ) ) ), 'edition_source_changed', 409, 'a changed original' );
refused( attach( request( $sha, array( 'staged_version_id' => 999 ) ) ), 'library_staged_version_not_found', 404, 'no staged file' );
staged( 35, 'Two.', array( 'item_id' => 10 ) );
refused( attach( request( $sha, array( 'staged_version_id' => 35 ) ) ), 'item_file_staged_attached', 409, 'an attached staged file' );
// An upload with an address of its own could be read before it is published.
foreach ( array(
	41 => array( 'source_value' => 'uploads/open.epub' ),
	42 => array( 'source_type' => 'media_library_id', 'source_value' => '9' ),
	43 => array( 'source_type' => 'google_drive', 'source_value' => 'open' ),
) as $id => $fields ) {
	staged( $id, 'Open.', $fields );
	refused( attach( request( $sha, array( 'staged_version_id' => $id ) ) ), 'edition_upload_public', 409, "an upload anybody can open {$id}" );
}
staged( 44, 'Kept.', array( 'source_type' => 'google_drive', 'source_value' => 'kept', 'source_metadata' => '{"library_private":true}' ) );
$kept = attach( request( $sha, array( 'staged_version_id' => 44 ) ) );
check( is_wp_error( $kept ) && 'edition_upload_public' !== $kept->get_error_code(), 'a file kept private in Drive is not one of them' );
staged( 36, 'Two.', array( 'source_metadata' => '{"lms_claim":1}' ) );
refused( attach( request( $sha, array( 'staged_version_id' => 36 ) ) ), 'item_file_staged_claimed', 409, 'a claimed staged file' );
staged( 37, 'Two.', array( 'file_type' => 'pdf' ) );
refused( attach( request( $sha, array( 'staged_version_id' => 37 ) ) ), 'library_version_epub_required', 409, 'not an EPUB' );
refused( attach( request( $sha ), 2 ), 'item_file_staged_forbidden', 403, 'somebody else’s upload' );
refused( attach( request( str_repeat( '0', 64 ) ) ), 'edition_hash_mismatch', 409, 'not the file described' );
$GLOBALS['paths']['local://staged34'] = $GLOBALS['dir'] . '/broken.epub';
file_put_contents( $GLOBALS['paths']['local://staged34'], 'not a zip' );
refused( attach( request( $sha ) ), 'item_file_invalid_epub', 415, 'an unsound EPUB' );
check( array() === glob( $GLOBALS['dir'] . '/free-library-*' ), 'refusals leave no temporary file' );

// ------------------------------------------------------------ Taking it in.

library();
$sha    = staged( 34 );
$before = dump();
$dry    = attach( request( $sha ), 1, true );
check( is_array( $dry ) && true === $dry['dry_run'] && $before === dump(), 'a dry run runs and writes nothing' );
refused( attach( request( str_repeat( '0', 64 ) ), 1, true ), 'edition_hash_mismatch', 409, 'a dry run reads the file' );

$GLOBALS['wpdb']->fault = 'INSERT INTO wp_free_library_derived_editions';
refused( attach( request( $sha ) ), 'edition_write_failed', 500, 'a failed record' );
$GLOBALS['wpdb']->fault = '';
check( $before === dump(), 'a failed write is rolled back' );

$made = attach( request( $sha, array( 'label' => 'Text edition', 'file_name' => 'named.epub' ) ) );
check( is_array( $made ) && false === $made['replay'] && 2 === $made['content_revision'], 'the edition is taken in: ' . ( is_wp_error( $made ) ? $made->get_error_code() : '' ) );
$edition = $made['edition'];
check( 34 === $edition['version_id'] && 10 === $edition['item_id'] && 'waiting' === $edition['state'], 'it waits' );
check( array( 'name' => 'named.epub', 'format' => 'epub', 'language_code' => 'de', 'label' => 'Text edition' ) === $edition['file'], 'its file takes the language of the source' );
check( array( 'version_id' => 12, 'name' => 'scan.pdf', 'there' => true ) === $edition['source'], 'its source' );
check( 'text' === $edition['kind'] && 'sha256:' . $sha === $edition['content_hash'] && '2026-12-26T10:00:00Z' === $edition['made_at'] && 'agent' === $edition['brought']['through'] && null === $edition['published'], 'its record' );
check( 0 === (int) column( 'item_versions', 34, 'is_primary' ) && 'waiting' === column( 'item_versions', 34, 'readiness_status' ) && null === column( 'items', 10, 'extra_data' ), 'nothing else of the item changes' );

$again = attach( request( $sha ) );
check( is_array( $again ) && true === $again['replay'] && 34 === $again['edition']['version_id'] && 2 === $again['content_revision'], 'the same key answers with the same edition' );
check( is_array( attach( request( $sha ), 1, true ) ), 'also as a dry run' );
refused( attach( request( $sha, array( 'source_sha256' => str_repeat( '0', 64 ) ) ) ), 'edition_key_used', 409, 'a key with other values' );
refused( attach( request( $sha, array( 'sha256' => str_repeat( '0', 64 ) ) ) ), 'edition_key_used', 409, 'a key with another file' );
staged( 38 );
$twice = attach( request( $sha, array( 'key' => 'caller-key-0000002', 'staged_version_id' => 38 ) ) );
refused( $twice, 'edition_exists', 409, 'the same bytes again' );
check( 34 === $twice->get_error_data()['version_id'] && 'waiting' === $twice->get_error_data()['state'], 'and says which edition has them' );
refused( attach( request( $sha, array( 'key' => 'caller-key-0000003', 'source_version_id' => 34 ) ) ), 'edition_source_unusable', 409, 'an edition as source' );

// Two calls with one key: the second runs while the first still reads.
library();
$sha = staged( 34 );
$GLOBALS['drive']['d2'] = array( 'sha' => '', 'bytes' => SCAN );
version( 20, array( 'source_type' => 'google_drive', 'source_value' => 'd2' ) );
$racing = new class() {
	public ?Closure $meanwhile = null;
	public function is_authorized() { return true; }
	public function download_file_to_path_bounded( $id, $path ) {
		if ( $this->meanwhile ) {
			list( $run, $this->meanwhile ) = array( $this->meanwhile, null );
			$run();
		}
		return ( new Test_Drive() )->download_file_to_path_bounded( $id, $path );
	}
	public function get_file_details( $id, $fields, &$gone = false ) {
		return ( new Test_Drive() )->get_file_details( $id, $fields, $gone );
	}
};
$second = null;
$racing->meanwhile = static function () use ( $sha, &$second ) {
	$second = attach( request( $sha, array( 'source_version_id' => 20 ) ), 1, false, new Test_Drive() );
};
$first = attach( request( $sha, array( 'source_version_id' => 20 ) ), 1, false, $racing );
check( is_array( $second ) && false === $second['replay'] && is_array( $first ) && true === $first['replay'], 'both calls succeed, one as a replay' );
check( '1' === $GLOBALS['wpdb']->get_var( 'SELECT COUNT(*) FROM wp_free_library_derived_editions' ) && '2' === column( 'items', 10, 'content_revision' ), 'and there is one edition' );
refused( attach( request( $sha, array( 'source_version_id' => 12 ) ) ), 'edition_key_used', 409, 'the key with another source' );

library();
$sha = staged( 34 );
attach( request( $sha, array( 'label' => 'Text edition' ) ) );
staged( 38 );

// ------------------------------------------------------------ Publishing.

$before = dump();
refused( publish(), 'edition_rights_missing', 409, 'no statement of rights' );
refused( publish( array( 'rights' => array( 'basis' => '' ) ) ), 'edition_rights_missing', 409, 'an empty statement' );
refused( publish( array( 'rights' => array( 'basis' => 'stolen' ) ) ), 'bibliography_rights_invalid', 400, 'a wrong statement' );
refused( publish( array( 'other' => 1 ) ), 'edition_unknown_field', 400, 'an unknown field' );
refused( publish( array( 'rights' => PD ), 34, 3 ), 'rest_forbidden', 403, 'a caller who may not edit' );
refused( publish( array( 'rights' => PD ), 12 ), 'edition_not_found', 404, 'a file that is no edition' );
$dry = publish( array( 'rights' => PD ), 34, 1, true );
check( is_array( $dry ) && true === $dry['changed'] && true === $dry['dry_run'] && $before === dump() && 0 === $GLOBALS['bumps'], 'a dry run of publishing writes nothing' );

$GLOBALS['person'] = true;
$published         = publish( array( 'rights' => PD ), 34, 2 );
check( is_array( $published ) && true === $published['changed'] && 3 === $published['content_revision'], 'somebody who looks after the item publishes it: ' . ( is_wp_error( $published ) ? $published->get_error_code() : '' ) );
check( 'published' === $published['edition']['state'] && 'person' === $published['edition']['published']['through'] && 2 === $published['edition']['published']['by']['id'], 'who published is kept' );
check( 'public_domain' === json_decode( column( 'items', 10, 'extra_data' ), true )['rights']['basis'] && 1 === $GLOBALS['bumps'], 'the rights are stored and public caches bumped' );
refused( publish( array( 'rights' => array( 'basis' => 'own' ) ) ), 'edition_rights_stated', 409, 'other rights for what is published already' );
$same = publish( array( 'rights' => PD ) );
check( is_array( $same ) && false === $same['changed'] && 3 === $same['content_revision'] && 1 === $GLOBALS['bumps'], 'publishing what is published changes nothing' );
$replay = attach( request( $sha ) );
check( true === $replay['replay'] && 'published' === $replay['edition']['state'], 'a replay after publishing' );

$GLOBALS['wpdb']->pdo->exec( "UPDATE wp_free_library_item_versions SET source_metadata = '{\"reader_withdrawal_v1\":{}}' WHERE id = 34" );
check( 'withdrawn' === attach( request( $sha ) )['edition']['state'], 'a withdrawn edition says so' );
$GLOBALS['wpdb']->pdo->exec( "UPDATE wp_free_library_item_versions SET readiness_status = 'trashed', source_metadata = NULL WHERE id = 34" );
$replay = attach( request( $sha ) );
check( true === $replay['replay'] && 'discarded' === $replay['edition']['state'], 'a replay after discarding' );
refused( publish(), 'edition_discarded', 409, 'publishing from the trash' );
$twice = attach( request( $sha, array( 'key' => 'caller-key-0000004', 'staged_version_id' => 38 ) ) );
check( 'edition_exists' === $twice->get_error_code() && 'discarded' === $twice->get_error_data()['state'], 'the same bytes are still an edition in the trash' );

$GLOBALS['wpdb']->pdo->exec( "UPDATE wp_free_library_item_versions SET readiness_status = 'waiting' WHERE id = 34" );
refused( publish( array( 'rights' => array( 'basis' => 'own' ) ) ), 'edition_rights_stated', 409, 'other rights than the item states' );
$back = publish( array( 'rights' => PD ) );
check( is_array( $back ) && true === $back['changed'], 'the stated rights may be repeated' );
$GLOBALS['wpdb']->pdo->exec( "UPDATE wp_free_library_item_versions SET readiness_status = 'waiting' WHERE id = 34" );
check( true === publish()['changed'], 'rights need not be given again' );

// A purged file: the record stays until the daily sweep, the bytes may come again.
$GLOBALS['wpdb']->pdo->exec( 'UPDATE wp_free_library_item_versions SET item_id = 0 WHERE id = 34' );
check( is_array( attach( request( $sha, array( 'key' => 'caller-key-0000005', 'staged_version_id' => 38 ) ) ) ), 'purged bytes may be brought again' );

// The file is deleted but lives on as a link on another item: the record goes with it.
$kept = array_key_first( Free_Library_Derived_Editions::of_versions( array( 34, 38 ) ) );
$was  = Free_Library_Derived_Editions::of_versions( array( $kept ) )[ $kept ];
check( true === Free_Library_Derived_Editions::pass_on( 999, 77, 6 ) && array() === Free_Library_Derived_Editions::of_versions( array( 77 ) ), 'a file that no program made has nothing to pass on' );
check( true === Free_Library_Derived_Editions::pass_on( $kept, 77, 6 ), 'the record is passed on' );
$now = Free_Library_Derived_Editions::of_versions( array( $kept, 77 ) );
check( array( 77 ) === array_keys( $now ) && '6' === (string) $now[77]['item_id'] && $was['content_hash'] === $now[77]['content_hash'] && $was['tool'] === $now[77]['tool'], 'to the link, with all it says' );
check( $was['request_hash'] !== $now[77]['request_hash'], 'and the old request no longer answers with a file of another item' );

// A corrected file takes the place of a link to an edition: the record comes from the file behind the link.
$link = (object) array( 'id' => 78, 'item_id' => 5, 'source_version_id' => 77 );
check( true === Free_Library_Derived_Editions::inherit( $link, 79, str_repeat( 'c', 64 ), 12 ), 'a link is replaced' );
$now = Free_Library_Derived_Editions::of_versions( array( 77, 78, 79 ) );
check( array( 77, 79 ) === array_keys( $now ) && '5' === (string) $now[79]['item_id'] && $was['tool'] === $now[79]['tool'] && 'sha256:' . str_repeat( 'c', 64 ) === $now[79]['content_hash'], 'what takes its place says what it is, on its own item' );
check( true === Free_Library_Derived_Editions::inherit( (object) array( 'id' => 90, 'item_id' => 5, 'source_version_id' => 0 ), 91, str_repeat( 'd', 64 ), 12 ) && array() === Free_Library_Derived_Editions::of_versions( array( 91 ) ), 'an ordinary e-book gets no record' );

// ------------------------------------------------------------ Where the original is.

function from( array $fields, array $data = array(), ?object $drive = null ) {
	library();
	version( 20, $fields );
	return attach( request( staged( 34 ), $data + array( 'source_version_id' => 20 ) ), 1, false, $drive );
}
$scan_hash = hash( 'sha256', SCAN );
$other     = array( 'source_sha256' => str_repeat( '0', 64 ) );
$on_drive  = array( 'source_type' => 'google_drive', 'source_value' => 'd1' );
function on_drive( string $sha, string $bytes = SCAN ): void { $GLOBALS['drive']['d1'] = array( 'sha' => $sha, 'bytes' => $bytes ); }
function from_drive( array $fields, string $sha, array $data = array(), string $bytes = SCAN ) {
	library();
	on_drive( $sha, $bytes );
	version( 20, $fields );
	$client = new Test_Drive();
	$answer = attach( request( staged( 34 ), $data + array( 'source_version_id' => 20 ) ), 1, false, $client );
	return array( $answer, $client->downloads );
}
list( $answer, $downloads ) = from_drive( $on_drive, $scan_hash );
check( is_array( $answer ) && 0 === $downloads, 'Drive: its checksum is enough' );
refused( from_drive( $on_drive, str_repeat( '1', 64 ) )[0], 'edition_source_changed', 409, 'Drive: changed' );
list( $answer, $downloads ) = from_drive( $on_drive, '' );
check( is_array( $answer ) && 1 === $downloads, 'Drive without a checksum: the file is read' );
refused( from( $on_drive, array(), new Test_Drive() ), 'edition_source_unreadable', 503, 'Drive does not answer' );
refused( from( array( 'source_value' => 'local://gone' ) ), 'edition_source_unusable', 409, 'a file that is gone' );

$media = array( 'source_type' => 'media_library_id', 'source_value' => '9' );
library();
$GLOBALS['paths']['media:9'] = $GLOBALS['paths']['local://scan'];
version( 20, $media );
check( is_array( attach( request( staged( 34 ), array( 'source_version_id' => 20 ) ) ) ), 'media library: hashed where it is' );
library();
$GLOBALS['paths']['media:9'] = $GLOBALS['paths']['local://scan'];
version( 20, $media );
refused( attach( request( staged( 34 ), $other + array( 'source_version_id' => 20 ) ) ), 'edition_source_changed', 409, 'media library: changed' );
refused( from( array(), $other ), 'edition_source_changed', 409, 'this server: changed' );

// Encrypted, and kept in a way that cannot be asked: the record of origin, else the file.
function encrypted( array $origins, array $data = array(), string $type = 'local_file' ) {
	library();
	$path = $GLOBALS['dir'] . '/scan.enc';
	file_put_contents( $path, 'ENC:' . SCAN );
	$GLOBALS['paths']['local://enc'] = $path;
	$GLOBALS['paths']['media:9']     = $path;
	version( 20, array( 'source_type' => $type, 'source_value' => 'local_file' === $type ? 'local://enc' : '9', 'is_encrypted' => 1 ) );
	foreach ( $origins as $origin ) {
		row( 'origins', $origin + array( 'version_id' => 20 ) );
	}
	return attach( request( staged( 34 ), $data + array( 'source_version_id' => 20 ) ) );
}
foreach ( array( 'local_file', 'media_library_id' ) as $type ) {
	check( is_array( encrypted( array(), array(), $type ) ), "encrypted without a record: decrypted and hashed ({$type})" );
	refused( encrypted( array(), $other, $type ), 'edition_source_changed', 409, "encrypted and changed ({$type})" );
	$recorded = str_repeat( '7', 64 );
	check( is_array( encrypted( array( array( 'content_hash' => 'sha256:' . $recorded ) ), array( 'source_sha256' => $recorded ), $type ) ), "the record of origin is believed ({$type})" );
}
check( is_array( encrypted( array( array( 'content_hash' => 'sha256:' . str_repeat( '7', 64 ), 'found_later' => 1 ) ) ) ), 'a record found later for an encrypted file is not' );
check( is_array( encrypted( array( array( 'content_hash' => 'sha256:' . str_repeat( '7', 64 ) ), array( 'content_hash' => null ) ) ) ), 'only the newest record counts' );

// An upload that the server encrypted is stored as `book.epub.enc`. It comes back under its own name.
library();
$sha = staged( 34, 'One.', array( 'is_encrypted' => 1, 'original_filename' => 'book.epub.enc' ) );
$put = $GLOBALS['dir'] . '/book.epub.enc';
file_put_contents( $put, 'ENC:' . file_get_contents( $GLOBALS['paths']['local://staged34'] ) );
$GLOBALS['paths']['local://staged34'] = $put;
$contents = '[{"id":"one","label":"One","children":[]}]';
row( 'version_tocs', array( 'version_id' => 34, 'draft_json' => $contents, 'draft_content_hash' => hash( 'sha256', $contents ), 'draft_source_fingerprint' => hash( 'sha256', '34book.epub.enc' ) ) );
check( is_array( attach( request( $sha ) ) ), 'an encrypted upload comes back' );
check( 'book.epub' === column( 'item_versions', 34, 'original_filename' ), 'under the name it had' );
check( hash( 'sha256', '34book.epub' ) === $GLOBALS['wpdb']->get_var( 'SELECT draft_source_fingerprint FROM wp_free_library_version_tocs WHERE version_id = 34' ), 'and the contents list that was read from it is still of this file' );
library();
$sha = staged( 34, 'One.', array( 'original_filename' => 'book.epub.enc' ) );
refused( attach( request( $sha ) ), 'item_file_extension_mismatch', 400, 'the ending of a file that is not encrypted is its own' );

// A bucket: the record of origin; without it the bucket is asked for the file.
library();
version( 20, array( 'source_value' => 'bucket://scan' ) );
row( 'origins', array( 'version_id' => 20, 'content_hash' => 'sha256:' . $scan_hash, 'found_later' => 1 ) );
check( is_array( attach( request( staged( 34 ), array( 'source_version_id' => 20 ) ) ) ), 'a bucket file is compared by its record' );
final class Free_Library_Bucket_Storage {
	public function download() { return new WP_Error( 'bucket_unreachable' ); }
}
refused( from( array( 'source_value' => 'bucket://scan' ) ), 'edition_source_unreadable', 503, 'the bucket does not answer' );
refused( from( array( 'source_type' => 'url', 'source_value' => 'https://example.org/a.pdf' ) ), 'edition_source_unusable', 409, 'a file kept only as an address' );

// ------------------------------------------------------------ The list.

library();
$one = staged( 34 );
attach( request( $one ) );
row( 'items', array( 'id' => 11, 'title' => 'Another invented book', 'status' => 'draft', 'author_id' => 4 ) );
version( 21, array( 'item_id' => 11 ) );
$two = staged( 39, 'Three.' );
( new Free_Library_Edition_Service() )->attach( 11, request( $two, array( 'source_version_id' => 21, 'staged_version_id' => 39 ) ), 1 );
$GLOBALS['wpdb']->pdo->exec( "UPDATE wp_free_library_derived_editions SET brought_at = '2026-12-01 00:00:00' WHERE version_id = 34" );

$service = new Free_Library_Edition_Service();
$list    = $service->waiting( 1, 50, 1 );
check( is_array( $list ) && 2 === $list['total'] && 1 === $list['pages'] && array( 39, 34 ) === array_column( array_column( $list['rows'], 'edition' ), 'version_id' ), 'newest first' );
$item = $list['rows'][1]['item'];
check( 10 === $item['id'] && 'An invented book' === $item['title'] && 'book' === $item['type'] && 'Book' === $item['type_label'] && array( 'id' => 5, 'title' => 'A shelf' ) === $item['parent'], 'what it says about the item' );
check( 2 === $item['content_revision'] && null === $item['rights'] && 'https://library.example/library/edit-item/10/?step=content' === $item['edit_url'], 'with the revision to discard by, and no rights yet' );
check( array( 34 ) === array_column( array_column( $service->waiting( 1, 50, 2 )['rows'], 'edition' ), 'version_id' ), 'only items the caller may edit' );
$second = $service->waiting( 2, 1, 1 );
check( 2 === $second['pages'] && array( 34 ) === array_column( array_column( $second['rows'], 'edition' ), 'version_id' ), 'pages' );
$GLOBALS['wpdb']->pdo->exec( "UPDATE wp_free_library_items SET status = 'trash' WHERE id = 11" );
check( 1 === $service->waiting( 1, 50, 1 )['total'], 'items in the trash are left out' );
$GLOBALS['wpdb']->fault = 'wp_free_library_derived_editions` e';
refused( $service->waiting( 1, 50, 1 ), 'editions_unavailable', 503, 'a failed read is not an empty list' );
$GLOBALS['wpdb']->fault = '';

// ------------------------------------------------------------ Routes.

$controller = new Free_Library_REST_Editions_Controller();
$controller->register_routes();
check( array( 'free-library/v1/editions', 'free-library/v1/items/(?P<id>[\d]+)/editions', 'free-library/v1/items/(?P<id>[\d]+)/editions/(?P<version_id>[\d]+)/publish' ) === array_keys( $GLOBALS['routes'] ), 'three routes' );
check( true === $controller->editor_permissions_check() && true === $controller->edit_permissions_check( new Test_Request( array( 'id' => 10 ) ) ), 'an editor' );
$GLOBALS['user'] = 3;
check( false === $controller->editor_permissions_check(), 'the list is for editors' );
refused( $controller->edit_permissions_check( new Test_Request( array( 'id' => 10 ) ) ), 'rest_forbidden', 403, 'the commands ask for the right to edit' );
$GLOBALS['user'] = 1;
$private         = $controller->keep_private( new WP_REST_Response(), null, new Test_Request( route: '/free-library/v1/items/10/editions/34/publish' ) );
check( 'private, no-store' === $private->headers['Cache-Control'], 'never cached' );
refused( $controller->get_waiting( new Test_Request( array( 'per_page' => '0' ) ) ), 'edition_invalid_request', 400, 'a wrong page size' );
check( 200 === $controller->get_waiting( new Test_Request() )->status, 'the list by route' );
refused( $controller->attach_edition( new Test_Request( array( 'id' => 10 ), array( 'dry_run' => 'yes' ) ) ), 'edition_invalid_request', 400, 'dry_run is a boolean' );
refused( $controller->attach_edition( new Test_Request( array( 'id' => 10 ), array( 'dry_run' => null ) ) ), 'edition_invalid_request', 400, 'and not nothing' );
refused( $controller->attach_edition( new Test_Request( array( 'id' => 10 ), 5 ) ), 'edition_invalid_request', 400, 'a body that is a number' );

// ------------------------------------------------------------ The same through MCP.

function through_mcp( string $action, array $data ) {
	$method   = new ReflectionMethod( 'Free_Library_MCP_Server', 'resolve_upload_operation' );
	$resolved = $method->invoke( ( new ReflectionClass( 'Free_Library_MCP_Server' ) )->newInstanceWithoutConstructor(), $action, array(), $data );
	if ( is_wp_error( $resolved ) ) {
		return $resolved;
	}
	check( 1 === preg_match( '#/items/(\d+)/editions(?:/(\d+)/publish)?$#', $resolved['path'], $parts ), 'an edition route' );
	$controller = new Free_Library_REST_Editions_Controller();
	$request    = new Test_Request( array( 'id' => (int) $parts[1], 'version_id' => (int) ( $parts[2] ?? 0 ) ), $resolved['data'] );
	return isset( $parts[2] ) ? $controller->publish_edition( $request ) : $controller->attach_edition( $request );
}
function preview_through_mcp( string $action, array $data ) {
	$method = new ReflectionMethod( 'Free_Library_MCP_Server', 'preview_edition_command' );
	return $method->invoke( ( new ReflectionClass( 'Free_Library_MCP_Server' ) )->newInstanceWithoutConstructor(), $action, $data );
}
library();
$sha  = staged( 34 );
$data = array( 'item_id' => 10, 'live_change_authorized' => true ) + request( $sha );
$before = dump();
$tried  = preview_through_mcp( 'attach_edition', $data );
check( is_array( $tried ) && true === $tried['dry_run'] && $before === dump(), 'an MCP preview writes nothing' );
$made = through_mcp( 'attach_edition', $data );
check( $made instanceof WP_REST_Response && 201 === $made->status, 'attach through MCP' );
check( 200 === through_mcp( 'attach_edition', $data )->status, 'and its replay' );
refused( through_mcp( 'attach_edition', array( 'item_id' => 10 ) ), 'edition_invalid_request', 400, 'MCP refuses a wrong body before REST' );
$before = dump();
$tried  = preview_through_mcp( 'publish_edition', array( 'item_id' => 10, 'version_id' => 34, 'rights' => PD ) );
check( is_array( $tried ) && true === $tried['changed'] && $before === dump(), 'nor does one of publishing' );
$done = through_mcp( 'publish_edition', array( 'item_id' => 10, 'version_id' => 34, 'rights' => PD ) );
check( $done instanceof WP_REST_Response && 'published' === $done->data['edition']['state'], 'publish through MCP' );

// ------------------------------------------------------------ Recordings.

function box( string $type, string $content ): string { return pack( 'N', 8 + strlen( $content ) ) . $type . $content; }
/** An MP4 whose index follows the media, as recorders write it. */
function mp4( string $brand, string $handler = 'soun', string $media = 'media' ): string {
	$track = box( 'trak', box( 'tkhd', str_repeat( "\0", 84 ) ) . box( 'mdia', box( 'mdhd', str_repeat( "\0", 24 ) ) . box( 'hdlr', str_repeat( "\0", 8 ) . $handler . str_repeat( "\0", 13 ) ) ) );
	return box( 'ftyp', $brand . "\0\0\0\0" . 'isom' ) . box( 'mdat', $media ) . box( 'moov', box( 'mvhd', str_repeat( "\0", 100 ) ) . $track );
}
function is_audio( string $bytes ): bool {
	return true === Free_Library_Audio_Signature::matches( static fn( int $offset, int $length ): string => (string) substr( $bytes, $offset, $length ), strlen( $bytes ) );
}
/** An uploaded recording that nobody has attached. */
function recording( int $id, string $bytes, string $name = 'book.m4b', array $fields = array() ): string {
	$path = $GLOBALS['dir'] . '/staged-' . $id . '.audio';
	file_put_contents( $path, $bytes );
	$GLOBALS['paths'][ 'local://staged' . $id ] = $path;
	version(
		$id,
		$fields + array(
			'item_id'           => 0,
			'file_type'         => strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ),
			'source_value'      => 'local://staged' . $id,
			'original_filename' => $name,
			'version_role'      => 'main',
		)
	);
	return hash( 'sha256', $bytes );
}
function spoken( string $sha, array $changes = array() ): array {
	return request( $sha, $changes + array( 'kind' => 'audio', 'made_with' => array( 'tool' => 'Some Reader', 'voice' => 'Invented Voice', 'model' => 'm1' ) ) );
}

require_once $root . 'services/class-free-library-audio-signature.php';
foreach ( array(
	'an audiobook brand'             => mp4( 'M4B ', 'vide' ),
	'a music brand'                  => mp4( 'M4A ', 'vide' ),
	'a sound track behind the media' => mp4( 'isom' ),
	'ID3'                            => "ID3\x04\0\0\0\0\0\0",
	'an MPEG frame'                  => "\xFF\xFB\x90\x00more",
	'Ogg'                            => "OggS\0\x02",
	'WAV'                            => 'RIFF' . pack( 'V', 36 ) . 'WAVEfmt ',
	'FLAC'                           => "fLaC\0\0\0\x22",
) as $what => $bytes ) {
	check( is_audio( $bytes ), "{$what} is audio" );
}
foreach ( array(
	'nothing'                    => 'x',
	'a PDF'                      => SCAN,
	'a picture in RIFF'          => 'RIFF' . pack( 'V', 4 ) . 'WEBP',
	'a silent video'             => mp4( 'isom', 'vide' ),
	'a header with no rate'      => "\xFF\xFB\xFC\x00",
	'a box longer than the file' => pack( 'N', 16 ) . 'ftypisom' . "\0\0\0\0" . pack( 'N', 9999 ) . 'moov',
	'endless empty boxes'        => box( 'ftyp', 'isom' . "\0\0\0\0" ) . str_repeat( box( 'free', '' ), 500 ) . box( 'moov', '' ),
) as $what => $bytes ) {
	check( ! is_audio( $bytes ), "{$what} is not" );
}

library();
$book = mp4( 'M4B ' );
$sha  = recording( 50, $book );
$no   = attach( spoken( $sha, array( 'staged_version_id' => 50, 'made_with' => array( 'tool' => 'Some Reader' ) ) ) );
refused( $no, 'edition_invalid_request', 400, 'a recording names its voice' );
check( 'made_with.voice' === $no->get_error_data()['field'], 'and says which field' );
refused( attach( request( staged( 34 ), array( 'staged_version_id' => 50 ) ) ), 'library_version_epub_required', 409, 'a recording is no e-book' );
refused( attach( spoken( $sha ) ), 'library_version_audio_required', 409, 'an e-book is no recording' );
recording( 51, $book, 'book.m4b', array( 'is_encrypted' => 1 ) );
refused( attach( spoken( $sha, array( 'staged_version_id' => 51 ) ) ), 'library_version_audio_required', 409, 'an encrypted file does not play' );
recording( 52, $book, 'book.m4b', array( 'item_id' => 10 ) );
refused( attach( spoken( $sha, array( 'staged_version_id' => 52 ) ) ), 'item_file_staged_attached', 409, 'an attached recording' );
refused( attach( spoken( $sha, array( 'staged_version_id' => 50 ) ), 2 ), 'item_file_staged_forbidden', 403, 'somebody else’s recording' );
refused( attach( spoken( $sha, array( 'staged_version_id' => 50, 'file_name' => 'named.mp3' ) ) ), 'item_file_extension_mismatch', 400, 'the name keeps the format' );
recording( 53, 'This is not a sound.', 'book.mp3' );
refused( attach( spoken( hash( 'sha256', 'This is not a sound.' ), array( 'staged_version_id' => 53 ) ) ), 'item_file_invalid_audio', 415, 'only audio' );
refused( attach( spoken( str_repeat( '0', 64 ), array( 'staged_version_id' => 50 ) ) ), 'edition_hash_mismatch', 409, 'not the recording described' );
$GLOBALS['filters'] = array( 'free_library_max_server_upload_bytes' => 10 );
refused( attach( spoken( $sha, array( 'staged_version_id' => 50 ) ) ), 'item_file_size_limit', 413, 'no larger than an upload may be' );
check( array( 'audio/mp4' ) === $GLOBALS['asked']['free_library_max_server_upload_bytes'], 'the ceiling is asked for by the name an upload has' );
$GLOBALS['filters'] = array();
foreach ( array(
	60 => array( 'readiness_status' => 'waiting', 'file_type' => 'epub' ),
	61 => array( 'file_type' => 'm4b', 'original_filename' => 'old.m4b' ),
	62 => array( 'file_type' => 'epub', 'readiness_status' => 'trashed' ),
	63 => array( 'file_type' => 'epub', 'source_metadata' => '{"epub_replacement":{"replaced_by":12}}' ),
) as $id => $fields ) {
	version( $id, $fields );
	refused( attach( spoken( $sha, array( 'staged_version_id' => 50, 'source_version_id' => $id ) ) ), 'edition_source_unusable', 409, "no source for a recording {$id}" );
}
refused( attach( spoken( $sha, array( 'staged_version_id' => 50, 'source_sha256' => str_repeat( '0', 64 ) ) ) ), 'edition_source_changed', 409, 'a changed original of a recording' );

$before = dump();
check( true === attach( spoken( $sha, array( 'staged_version_id' => 50 ) ), 1, true )['dry_run'] && $before === dump(), 'a dry run of a recording writes nothing' );
$made = attach( spoken( $sha, array( 'staged_version_id' => 50 ) ) );
check( is_array( $made ), 'a recording of the scan is taken in: ' . ( is_wp_error( $made ) ? $made->get_error_code() : '' ) );
$edition = $made['edition'];
check( 'waiting' === $edition['state'] && 'audio' === $edition['kind'] && 'pdf' === $edition['source_format'] && 'Invented Voice' === $edition['made_with']['voice'] && strlen( $book ) === $edition['size'], 'it waits, with its record' );
check( array( 'name' => 'book.m4b', 'format' => 'm4b', 'language_code' => 'de', 'label' => '' ) === $edition['file'], 'its file' );
check( is_file( $GLOBALS['paths']['local://staged50'] ) && array() === glob( $GLOBALS['dir'] . '/free-library-*' ), 'the upload stays and no copy is left' );
check( true === attach( spoken( $sha, array( 'staged_version_id' => 50 ) ) )['replay'], 'a replay' );
refused( attach( request( $sha, array( 'staged_version_id' => 50 ) ) ), 'edition_key_used', 409, 'a key of a recording asked again as an e-book' );
recording( 54, $book );
refused( attach( spoken( $sha, array( 'staged_version_id' => 54, 'key' => 'caller-key-0000009' ) ) ), 'edition_exists', 409, 'the same recording twice' );
$listed = ( new Free_Library_Edition_Service() )->waiting( 1, 50, 1 )['rows'][0]['edition'];
check( 'audio' === $listed['kind'] && 'm4b' === $listed['file']['format'], 'the list of those that wait' );
refused( publish( array(), 50 ), 'edition_rights_missing', 409, 'a recording needs a right' );
check( 'published' === publish( array( 'rights' => PD ), 50 )['edition']['state'], 'and is published' );
check( array( 'kind' => 'audio', 'source_format' => 'pdf', 'source_version_id' => 12 ) === Free_Library_Derived_Editions::for_readers( Free_Library_Derived_Editions::of_versions( array( 50 ) )[50] ), 'what readers are told' );

// An e-book made from the scan, then a recording of the e-book: each file names what it was made from.
library();
$text = staged( 34 );
attach( request( $text ) );
$sha  = recording( 50, $book );
$from = spoken( $sha, array( 'staged_version_id' => 50, 'source_version_id' => 34, 'source_sha256' => $text, 'key' => 'caller-key-0000010' ) );
refused( attach( $from ), 'edition_source_unusable', 409, 'an e-book that still waits' );
publish( array( 'rights' => PD ) );
$made = attach( $from );
check( is_array( $made ) && 'epub' === $made['edition']['source_format'] && 34 === $made['edition']['source']['version_id'], 'from an edition: ' . ( is_wp_error( $made ) ? $made->get_error_code() : '' ) );
$records = Free_Library_Derived_Editions::of_versions( array( 34, 50 ) );
check( 'pdf' === $records[34]['source_format'] && 'epub' === $records[50]['source_format'], 'both notes are there' );
recording( 55, mp4( 'M4B ', 'soun', 'other' ) );
refused( attach( spoken( hash( 'sha256', mp4( 'M4B ', 'soun', 'other' ) ), array( 'staged_version_id' => 55, 'source_version_id' => 50, 'key' => 'caller-key-0000011' ) ) ), 'edition_source_unusable', 409, 'never from a recording' );

// What the file commands make of a recording: restoring never publishes it, and nothing replaces it in place.
function file_rule( string $rule, mixed ...$arguments ) {
	return ( new ReflectionMethod( 'Free_Library_Item_File_Service', $rule ) )->invoke( new Free_Library_Item_File_Service(), ...$arguments );
}
function rows( int $version ): array {
	return array(
		$GLOBALS['wpdb']->get_row( 'SELECT * FROM wp_free_library_items WHERE id = 10' ),
		$GLOBALS['wpdb']->get_row( "SELECT * FROM wp_free_library_item_versions WHERE id = {$version}" ),
	);
}
list( $item, $waiting ) = rows( 50 );
check( true === file_rule( 'validate_trashable_row', $item, $waiting ), 'a waiting recording can be discarded' );
check( array( 'primary' => false, 'state' => 'waiting' ) === file_rule( 'restore_decision', $item, $waiting, array() ), 'and waits again when restored' );
publish( array(), 50 );
list( $item, $offered ) = rows( 50 );
check( true === file_rule( 'validate_withdrawable_row', $item, $offered ), 'a recording can be withdrawn' );
$item->extra_data = null;
$offered->source_metadata = '{"reader_withdrawal_v1":{}}';
refused( file_rule( 'validate_reinstatable_row', $item, $offered ), 'item_file_rights_missing', 409, 'and is offered again only with a right' );
foreach ( array( 'pdf', 'epub' ) as $format ) {
	list( , $offered ) = rows( 50 );
	refused( file_rule( 'validate_replaceable_old_row', $offered, $format ), 'item_file_recording_not_replaceable', 409, "no {$format} takes its place" );
}

// Drive says the hash itself; the file is only fetched where it does not.
foreach ( array( true, false ) as $certain ) {
	library();
	$GLOBALS['drive']['r1'] = array( 'sha' => $certain ? hash( 'sha256', mp4( 'isom', 'soun', str_repeat( 'a', 100000 ) ) ) : '', 'bytes' => mp4( 'isom', 'soun', str_repeat( 'a', 100000 ) ) );
	version( 70, array( 'item_id' => 0, 'file_type' => 'm4b', 'original_filename' => 'book.m4b', 'source_type' => 'google_drive', 'source_value' => 'r1', 'source_metadata' => '{"library_private":true}', 'version_role' => 'main' ) );
	$client = new Test_Drive();
	$made   = attach( spoken( hash( 'sha256', $GLOBALS['drive']['r1']['bytes'] ), array( 'staged_version_id' => 70 ) ), 1, false, $client );
	check( is_array( $made ), 'a recording in Drive: ' . ( is_wp_error( $made ) ? $made->get_error_code() : '' ) );
	check( $certain ? 0 === $client->downloads && $client->ranged < 2000 : 1 === $client->downloads, 'read no more than needed' );
	$broken = mp4( 'isom', 'soun', str_repeat( 'b', 100000 ) );
	$GLOBALS['drive']['r2'] = array( 'sha' => $certain ? hash( 'sha256', $broken ) : '', 'bytes' => $broken );
	version( 71, array( 'item_id' => 0, 'file_type' => 'm4b', 'original_filename' => 'book.m4b', 'source_type' => 'google_drive', 'source_value' => 'r2', 'source_metadata' => '{"library_private":true}', 'version_role' => 'main' ) );
	$client         = new Test_Drive();
	$client->breaks = true;
	refused( attach( spoken( hash( 'sha256', $broken ), array( 'staged_version_id' => 71, 'key' => 'caller-key-0000071' ) ), 1, false, $client ), 'item_file_provider_unavailable', 502, 'a connection lost on the way' );
	check( array() === glob( get_temp_dir() . 'free-library-audio-71*' ), 'and nothing of it is left behind' );
}
library();
$GLOBALS['drive']['r1'] = array( 'sha' => str_repeat( '1', 64 ), 'bytes' => SCAN );
version( 70, array( 'item_id' => 0, 'file_type' => 'mp3', 'original_filename' => 'book.mp3', 'source_type' => 'google_drive', 'source_value' => 'r1', 'source_metadata' => '{"library_private":true}', 'version_role' => 'main' ) );
refused( attach( spoken( str_repeat( '1', 64 ), array( 'staged_version_id' => 70 ) ), 1, false, new Test_Drive() ), 'item_file_invalid_audio', 415, 'Drive: only audio' );
$GLOBALS['filters'] = array( 'free_library_max_resumable_provider_upload_bytes' => 5 );
refused( attach( spoken( str_repeat( '1', 64 ), array( 'staged_version_id' => 70 ) ), 1, false, new Test_Drive() ), 'item_file_size_limit', 413, 'Drive: the ceiling of its own uploads' );
$GLOBALS['filters'] = array();

library();
$sha    = recording( 50, $book );
$data   = array( 'item_id' => 10, 'live_change_authorized' => true ) + spoken( $sha, array( 'staged_version_id' => 50 ) );
$before = dump();
check( true === preview_through_mcp( 'attach_edition', $data )['dry_run'] && $before === dump(), 'an MCP preview of a recording' );
$made = through_mcp( 'attach_edition', $data );
check( $made instanceof WP_REST_Response && 'audio' === $made->data['edition']['kind'], 'a recording through MCP' );

fwrite( STDOUT, "Derived editions: {$assertions} assertions passed.\n" );

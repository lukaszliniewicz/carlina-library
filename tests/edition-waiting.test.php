<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Standalone contract with its own small doubles.
/**
 * An edition that waits to be published (ADR-0209): those who may edit the item
 * can open it, and for everybody else it does not exist.
 *
 * One item has a published PDF and a waiting EPUB with a contents list, or a
 * waiting recording in its place. Each
 * route is asked twice, with and without the waiting file, and somebody who may
 * not edit must get the same answer both times.
 *
 * The controllers, the services, the policy and the signed addresses are real
 * and run their SQL against SQLite; WordPress, membership and the edit helper
 * are doubles. The item read behind the reader payload is a double: it asks for
 * ready files as the real one does, which is all that matters here.
 *
 * @package FreeLibraryTests
 */

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'OBJECT', 'OBJECT' );
define( 'MB_IN_BYTES', 1048576 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'FREE_LIBRARY_PREFIX', 'free_library' );

// The people: nobody (0), a member who may not edit (3) and an editor of the item (7).
const VISITOR = 0;
const MEMBER  = 3;
const EDITOR  = 7;

$GLOBALS['current'] = VISITOR;
$GLOBALS['editors'] = array( EDITOR );
$GLOBALS['users']   = array();
foreach ( array( MEMBER, EDITOR ) as $user_id ) {
	$GLOBALS['users'][ $user_id ] = (object) array(
		'ID'         => $user_id,
		'user_login' => "user{$user_id}",
		'user_email' => "user{$user_id}@example.test",
	);
}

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
	public function get_data() { return $this->data; }
}
class Test_Request implements ArrayAccess {
	public function __construct( private array $params ) {}
	public function get_params() { return $this->params; }
	public function get_param( $name ) { return $this->params[ $name ] ?? null; }
	public function get_header( $name ) { unset( $name ); return ''; }
	public function get_method() { return 'GET'; }
	public function offsetExists( mixed $key ): bool { return isset( $this->params[ $key ] ); }
	public function offsetGet( mixed $key ): mixed { return $this->params[ $key ] ?? null; }
	public function offsetSet( mixed $key, mixed $value ): void { $this->params[ $key ] = $value; }
	public function offsetUnset( mixed $key ): void { unset( $this->params[ $key ] ); }
}

/** The part of wpdb these classes use, on SQLite, answering as WordPress does. */
final class Test_WPDB {
	public $prefix     = 'wp_';
	public $last_error = '';
	public $insert_id  = 0;
	public $last_result = array();
	public PDO $pdo;

	public function __construct() {
		$this->pdo = new PDO( 'sqlite::memory:', null, null, array( PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_STRINGIFY_FETCHES => true ) );
	}
	public function prepare( $query, ...$args ) {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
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
	public function get_results( $sql, $output = 'OBJECT' ) {
		$this->last_error = '';
		$sql              = str_replace( ' FOR UPDATE', '', $sql );
		return $this->pdo->query( $sql )->fetchAll( 'ARRAY_A' === $output ? PDO::FETCH_ASSOC : PDO::FETCH_OBJ );
	}
	public function get_row( $sql, $output = 'OBJECT' ) { return $this->get_results( $sql, $output )[0] ?? null; }
	public function get_var( $sql ) {
		// The download reader looks for the state column; SQLite has no SHOW.
		if ( str_starts_with( $sql, 'SHOW COLUMNS' ) ) {
			return 'readiness_status';
		}
		$row = $this->get_results( $sql, 'ARRAY_A' )[0] ?? null;
		return null === $row ? null : reset( $row );
	}
	public function get_col( $sql ) { return $this->pdo->query( $sql )->fetchAll( PDO::FETCH_COLUMN ); }
	public function query( $sql ) {
		$this->last_result = $this->get_results( $sql );
		return count( $this->last_result );
	}
	public function insert( $table, $data ) {
		$data['id']      = 1 + (int) $this->pdo->query( "SELECT MAX(id) FROM `{$table}`" )->fetchColumn();
		$this->insert_id = $data['id'];
		$statement       = $this->pdo->prepare( "INSERT INTO `{$table}` (" . implode( ',', array_keys( $data ) ) . ') VALUES (' . implode( ',', array_fill( 0, count( $data ), '?' ) ) . ')' );
		foreach ( array_values( $data ) as $at => $value ) {
			$statement->bindValue( $at + 1, $value, is_int( $value ) ? PDO::PARAM_INT : PDO::PARAM_STR );
		}
		return (int) $statement->execute();
	}
	public function update( $table, $data, $where ) {
		$set       = static fn( array $columns, string $glue ) => implode( $glue, array_map( static fn( $column ) => "{$column} = ?", array_keys( $columns ) ) );
		$statement = $this->pdo->prepare( "UPDATE `{$table}` SET " . $set( $data, ', ' ) . ' WHERE ' . $set( $where, ' AND ' ) );
		foreach ( array_merge( array_values( $data ), array_values( $where ) ) as $at => $value ) {
			$statement->bindValue( $at + 1, $value, is_int( $value ) ? PDO::PARAM_INT : PDO::PARAM_STR );
		}
		$statement->execute();
		return $statement->rowCount();
	}
	public function esc_like( $text ) { return addcslashes( $text, '_%\\' ); }
}
final class Free_Library_Database {
	public static function instance() { return new self(); }
	public function get_table_name( $name ) { return 'wp_free_library_' . $name; }
	public function version_toc_schema_status() { return array( 'ready' => true ); }
}
final class Free_Library_Membership_Adapter {
	public static function is_approved_principal( $user_id ) { return isset( $GLOBALS['users'][ $user_id ] ); }
}
/** No bytes are on disk: nothing here gets as far as needing them. */
final class Free_Library_Local_Storage {
	public function __construct( $create = true ) { unset( $create ); }
	public function get_path() { return false; }
	public static function is_protected_reference( $reference = '' ) { $GLOBALS['looked_for'] = $reference; return false; }
	public static function __callStatic( $name, $args ) { return false; }
}
final class Free_Library_Reading_Workspace_Migration {
	public static function schema_status() { return array( 'annotations_table' => true, 'progress_table' => true, 'tags_column' => true ); }
	public static function derive_sort_key() { return ''; }
}
final class Free_Library_REST_API {
	public static function instance() { return new self(); }
	public function get_namespace() { return 'free-library/v1'; }
}
/** The item read asks for ready files only. */
final class Free_Library_Item_Read_Service {
	public function get_item_media_context( $item_id, $share_token = '' ) {
		unset( $share_token );
		global $wpdb;
		$item             = $wpdb->get_row( "SELECT * FROM wp_free_library_items WHERE id = {$item_id}", ARRAY_A );
		$item['versions'] = $wpdb->get_results( "SELECT * FROM wp_free_library_item_versions WHERE item_id = {$item_id} AND readiness_status = 'ready' ORDER BY id", ARRAY_A );
		return $item + array(
			'permalink'       => 'https://library.example/item',
			'thumbnail_image' => array( 'src' => 'https://library.example/cover.jpg' ),
		);
	}
}

function __( $text ) { return $text; }
function _x( $text ) { return $text; }
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function get_option( $name, $fallback = false ) { unset( $name ); return $fallback; }
function get_current_user_id() { return $GLOBALS['current']; }
function is_user_logged_in() { return $GLOBALS['current'] > 0; }
function get_userdata( $id ) { return $GLOBALS['users'][ $id ] ?? false; }
function current_user_can() { return false; }
function user_can() { return false; }
function free_library_user_can_edit_item( $item, $args = array(), $user_id = null ) {
	unset( $item, $args );
	return in_array( $user_id ?? get_current_user_id(), $GLOBALS['editors'], true );
}
function free_library_can_user_access_item() { return true; }
function free_library_assert_item_library_writable() { return true; }
function free_library_is_editor_or_admin() { return false; }
function free_library_get_item_for_permissions( $item ) { return is_numeric( $item ) ? null : $item; }
function free_library_current_user_has_member_access() { return get_current_user_id() > 0; }
function free_library_get_request_share_token() { return ''; }
function free_library_reader_format_for_version( $version ) { return in_array( $version->file_type, array( 'pdf', 'epub' ), true ) ? $version->file_type : ''; }
function free_library_reader_stored_format_for_version( $version ) { return free_library_reader_format_for_version( $version ); }
function free_library_contents_format_for_version( $version ) { return free_library_reader_format_for_version( $version ); }
require_once __DIR__ . '/fixtures/audio-format-helper.php';
function get_transient() { return false; }
function set_transient() { return true; }
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $value ) ); }
function sanitize_text_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function sanitize_textarea_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function sanitize_file_name( $value ) { return (string) $value; }
function sanitize_title( $value ) { return sanitize_key( $value ); }
function absint( $value ) { return abs( (int) $value ); }
function wp_unslash( $value ) { return $value; }
function wp_json_encode( $value, $flags = 0 ) { return json_encode( $value, $flags ); }
function apply_filters( $hook, $value ) { unset( $hook ); return $value; }
function add_action() {}
function add_filter() {}
function wp_salt() { return 'edition-waiting-test-salt'; }
function wp_timezone() { return new DateTimeZone( 'UTC' ); }
function wp_upload_dir() { return array( 'basedir' => '/nowhere', 'baseurl' => 'https://library.example/uploads' ); }
function trailingslashit( $path ) { return rtrim( $path, '/' ) . '/'; }
function wp_normalize_path( $path ) { return $path; }
function get_attached_file() { return false; }
function rest_url( $path = '' ) { return 'https://library.example/wp-json/' . $path; }
function add_query_arg( ...$args ) {
	$query = is_array( $args[0] ) ? $args[0] : array( $args[0] => $args[1] );
	$url   = is_array( $args[0] ) ? $args[1] : $args[2];
	return $url . ( str_contains( $url, '?' ) ? '&' : '?' ) . http_build_query( $query );
}
function wp_create_nonce() { return 'nonce'; }
function home_url( $path = '' ) { return 'https://library.example' . $path; }
function mysql2date( $format, $date ) { unset( $format ); return $date; }
function current_time() { return '2026-02-01 00:00:00'; }
function get_post_type() { return false; }
function esc_url_raw( $url ) { return $url; }

$root = dirname( __DIR__ ) . '/free-library/includes/';
foreach ( array(
	'core/class-free-library-derived-editions.php',
	'core/class-free-library-router.php',
	'core/class-free-library-policy-service.php',
	'core/class-free-library-version-withdrawal.php',
	'services/class-free-library-media-capability.php',
	'services/class-free-library-version-toc-service.php',
	'services/class-free-library-pdf-outline-extractor.php',
	'services/class-free-library-contributions.php',
	'services/class-free-library-version-navigation-service.php',
	'services/class-free-library-document-resource-service.php',
	'rest-api/class-free-library-rest-reader-controller.php',
	'rest-api/class-free-library-rest-downloads-controller.php',
	'rest-api/class-free-library-rest-reading-controller.php',
	'rest-api/class-free-library-rest-tocs-controller.php',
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

const PDF  = 11;
const EPUB = 12;

/** The waiting file's type: 'epub', or 'mp3' for a recording. */
$GLOBALS['waiting_type'] = 'epub';

/** One item with a published PDF and, if asked for, a waiting EPUB made from it. */
function catalogue( bool $with_waiting ): void {
	$db            = new Test_WPDB();
	$GLOBALS['wpdb'] = $db;
	$tables        = array(
		'items'               => 'id, parent_id, title, slug, status, visibility, access_level, lms_mode, extra_data, language_code, is_unlisted, author_id, content_revision',
		'item_versions'       => 'id, item_id, author_id, file_type, source_type, source_value, source_hash, source_metadata, readiness_status, version_role, is_primary, source_version_id, original_filename, language_code, variant_label, timeline_group, is_encrypted, playback_compatible, provider_managed, date_created',
		'derived_editions'    => 'id, item_id, version_id, request_hash, content_hash, size_bytes, kind, source_version_id, source_format, source_hash, tool, tool_version, model, voice, settings, made_at, brought_at, brought_by, brought_through, published_at, published_by, published_through',
		'recording_parts'     => 'id, recording_id, version_id, position, duration, title, chapters',
		'version_tocs'        => 'version_id, content_revision, draft_json, draft_source_kind, draft_source_fingerprint, draft_content_hash, draft_warnings_json, draft_updated_by, draft_updated_at, published_json, published_source_kind, published_source_fingerprint, published_content_hash, published_by, published_at, date_created, date_modified',
		'reading_progress'    => 'id, user_id, item_id, version_id, format, locator_json, progress_percent, last_read_at, created_at, updated_at',
		'reading_annotations' => 'id, user_id, item_id, version_id, format, annotation_type, locator_json, selected_text, note, color, citation_text, tags, visibility, sort_key, created_at, updated_at',
	);
	foreach ( $tables as $table => $columns ) {
		$db->pdo->exec( "CREATE TABLE wp_free_library_{$table} ({$columns})" );
	}
	$add = static function ( string $table, array $row ) use ( $db ): void {
		// Numbers stay numbers: SQLite does not find the text '12' by the number 12.
		$values = array_map( static fn( $value ) => null === $value ? 'NULL' : ( is_int( $value ) ? $value : $db->pdo->quote( $value ) ), $row );
		$db->pdo->exec( "INSERT INTO wp_free_library_{$table} (" . implode( ',', array_keys( $row ) ) . ') VALUES (' . implode( ',', $values ) . ')' );
	};
	$add( 'items', array( 'id' => 5, 'parent_id' => 0, 'title' => 'Example book', 'slug' => 'example-book', 'status' => 'publish', 'visibility' => 'public', 'access_level' => 'public', 'lms_mode' => 0, 'language_code' => 'en', 'is_unlisted' => 0, 'content_revision' => 1 ) );
	$version = array( 'item_id' => 5, 'source_type' => 'local_file', 'readiness_status' => 'ready', 'version_role' => 'main', 'language_code' => 'en', 'is_encrypted' => 0 );
	$add( 'item_versions', $version + array( 'id' => PDF, 'file_type' => 'pdf', 'source_value' => 'books/example.pdf', 'original_filename' => 'example.pdf', 'is_primary' => 1 ) );
	// Both people have a place and a note in the published file.
	foreach ( array( MEMBER, EDITOR ) as $user_id ) {
		saved( $add, $user_id, PDF, $user_id * 10 );
	}
	if ( ! $with_waiting ) {
		return;
	}
	$type = $GLOBALS['waiting_type'];
	$add( 'item_versions', array( 'readiness_status' => 'waiting' ) + $version + array( 'id' => EPUB, 'file_type' => $type, 'source_value' => "books/example.{$type}", 'original_filename' => "example.{$type}", 'is_primary' => 0 ) );
	$add( 'derived_editions', array( 'id' => 1, 'item_id' => 5, 'version_id' => EPUB, 'kind' => 'mp3' === $type ? 'audio' : 'text', 'source_version_id' => PDF, 'source_format' => 'pdf', 'source_hash' => str_repeat( 'a', 64 ), 'content_hash' => str_repeat( 'b', 64 ), 'size_bytes' => 10, 'tool' => 'example-tool', 'tool_version' => '1', 'model' => '', 'voice' => '', 'settings' => '{}', 'brought_at' => '2026-01-02 00:00:00', 'brought_by' => EDITOR, 'brought_through' => 'upload', 'published_through' => '' ) );
	$add( 'version_tocs', array( 'version_id' => EPUB, 'content_revision' => 1, 'published_json' => '[{"id":"one","label":"One","target":{"type":"epub","href":"one.xhtml"},"children":[]}]', 'published_source_kind' => 'manual', 'published_source_fingerprint' => str_repeat( 'c', 64 ) ) );
	// Left from when they could still edit the item.
	foreach ( array( MEMBER, EDITOR ) as $user_id ) {
		saved( $add, $user_id, EPUB, $user_id * 10 + 1 );
	}
}

/** A place and a note of one person in one file. */
function saved( callable $add, int $user_id, int $version_id, int $id ): void {
	$row = array( 'id' => $id, 'user_id' => $user_id, 'item_id' => 5, 'version_id' => $version_id, 'format' => 'pdf', 'locator_json' => '{}', 'created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00' );
	$add( 'reading_progress', $row + array( 'progress_percent' => 10, 'last_read_at' => '2026-01-01 00:00:00' ) );
	$add( 'reading_annotations', $row + array( 'annotation_type' => 'note', 'note' => "note {$id}", 'visibility' => 'private' ) );
}

/** An answer as text, to compare byte for byte. Signed addresses carry the time. */
function answer( $result ): string {
	if ( is_wp_error( $result ) ) {
		$result = array( 'error' => $result->get_error_code(), 'message' => $result->get_error_message(), 'data' => $result->get_error_data() );
	} elseif ( $result instanceof WP_REST_Response ) {
		$result = array( 'status' => $result->status, 'data' => $result->data );
	}
	return preg_replace( '/media_cap=[A-Za-z0-9._-]+/', 'media_cap=X', (string) json_encode( $result ) );
}

/**
 * Every route and gate, asked by the current person about one file.
 *
 * @return array<string,Closure():mixed>
 */
function routes( int $id, string $capability = '' ): array {
	$reader    = new Free_Library_REST_Reader_Controller();
	$downloads = new class() extends Free_Library_REST_Downloads_Controller {};
	$reading   = new Free_Library_REST_Reading_Controller();
	$tocs      = new Free_Library_REST_TOCs_Controller();
	$version   = new Test_Request( array( 'id' => $id, 'type' => 'version', 'media_cap' => $capability ) );
	$resolve   = new ReflectionMethod( $reading, 'resolve_reader_context' );
	return array(
		'reader metadata'           => static fn() => $reader->get_reader_version( new Test_Request( array( 'id' => $id ) ) ),
		'download permission'       => static fn() => $downloads->check_download_permissions( $version ),
		// As the route runs it: the permission check first. A link is asked without one.
		'download link'             => static function () use ( $downloads, $id ) {
			$plain = new Test_Request( array( 'id' => $id, 'type' => 'version' ) );
			return $downloads->check_download_link_permissions( $plain ) ? $downloads->get_download_link( $plain ) : false;
		},
		'contents list'             => static fn() => $tocs->get_toc( new Test_Request( array( 'id' => $id ) ) ),
		'contents list, wrongly'    => static fn() => $tocs->get_toc( new Test_Request( array( 'id' => $id, 'context' => 'bogus' ) ) ),
		'contents list, editing'    => static fn() => $tocs->get_toc( new Test_Request( array( 'id' => $id, 'context' => 'edit' ) ) ),
		'contents list, writing'    => static fn() => $tocs->mutation_permissions_check( new Test_Request( array( 'id' => $id ) ) ),
		'contents list, published'  => static fn() => ( new Free_Library_Version_TOC_Service() )->public_state( $id ),
		'navigation'                => static fn() => ( new Free_Library_Version_Navigation_Service() )->authorize_version( $id ),
		'place or note, by file'    => static fn() => $resolve->invoke( $reading, new Test_Request( array( 'version_id' => $id ) ), true ),
		'place or note, wrong item' => static fn() => $resolve->invoke( $reading, new Test_Request( array( 'version_id' => $id, 'item_id' => 999 ) ), true ),
		'document resource, pinned' => static fn() => Free_Library_Document_Resource_Service::describe( 5, get_current_user_id(), array( $id ) ),
	);
}

/** The routes that list files or saved places without naming one. */
function lists(): array {
	$reading = new Free_Library_REST_Reading_Controller();
	return array(
		'reader metadata of the PDF' => static fn() => ( new Free_Library_REST_Reader_Controller() )->get_reader_version( new Test_Request( array( 'id' => PDF ) ) ),
		'saved places'               => static fn() => $reading->get_progress( new Test_Request( array() ) ),
		'notes'                      => static fn() => $reading->get_annotations( new Test_Request( array() ) ),
		'document resource'          => static fn() => Free_Library_Document_Resource_Service::describe( 5, get_current_user_id() ),
	);
}

/** Ask everything, as one person, of the catalogue with or without the waiting file. */
function ask( bool $with_waiting, int $user_id, string $capability = '' ): array {
	catalogue( $with_waiting );
	$GLOBALS['current'] = $user_id;
	$said               = array();
	foreach ( routes( EPUB, $capability ) + lists() as $name => $route ) {
		$said[ $name ] = answer( $route() );
	}
	return $said;
}

// What an editor is given to hand to a reader that carries no sign-in.
catalogue( true );
$GLOBALS['current'] = EDITOR;
$link               = routes( EPUB )['download link']();
check( ! is_wp_error( $link ), 'An editor gets a download link for a waiting edition: ' . answer( $link ) );
parse_str( (string) parse_url( $link->data['url'], PHP_URL_QUERY ), $query );
$signed = $query['media_cap'];

$metadata = routes( EPUB )['reader metadata']();
check( ! is_wp_error( $metadata ), 'An editor opens a waiting edition in the reader: ' . answer( $metadata ) );
$asset = $metadata->data['asset_url'];
parse_str( (string) parse_url( $asset, PHP_URL_QUERY ), $query );
$reader_signed = $query['media_cap'];

// Somebody who may not edit is told what they would be told if the file were not there.
foreach ( array( 'a visitor' => VISITOR, 'a member who may not edit' => MEMBER ) as $who => $user_id ) {
	$with    = ask( true, $user_id );
	$without = ask( false, $user_id );
	foreach ( $with as $name => $said ) {
		check( $without[ $name ] === $said, "{$name}: {$who} must not learn of the waiting file.\n  without: {$without[ $name ]}\n  with:    {$said}" );
	}
}

// An editor opens what they are asked to look at.
$editor = ask( true, EDITOR );
check( str_contains( $editor['reader metadata'], '"status":200' ) && str_contains( $editor['reader metadata'], '"edition":{"kind":"text","source_format":"pdf","source_version_id":11}' ), 'The reader says what the edition was made of: ' . $editor['reader metadata'] );
check( 'true' === $editor['download permission'], 'An editor may download it.' );
check( str_contains( $editor['download link'], 'media_cap=X' ), 'An editor is given a link.' );
foreach ( array( 'contents list', 'contents list, editing' ) as $name ) {
	check( str_contains( $editor[ $name ], '"version_id":12' ), "An editor reads the {$name}: {$editor[ $name ]}" );
}
check( 'true' === $editor['contents list, writing'], 'The contents list route admits an editor.' );
check( str_contains( $editor['navigation'], '"id":"12"' ), 'Navigation admits an editor: ' . $editor['navigation'] );
check( str_contains( $editor['place or note, by file'], '"version_id":12' ), 'An editor keeps a place in it: ' . $editor['place or note, by file'] );
check( str_contains( $editor['document resource, pinned'], 'document_resource_version_not_ready' ), 'An editor is told that it cannot be pinned yet: ' . $editor['document resource, pinned'] );
check( str_contains( $editor['saved places'], '"version_id":12' ) && str_contains( $editor['notes'], 'note 71' ), 'An editor sees the places and notes made in it.' );
check( ! str_contains( $editor['document resource'], 'example.epub' ), 'It is not offered beside the published files.' );
check( str_contains( $editor['reader metadata of the PDF'], '"status":200' ) && ! str_contains( $editor['reader metadata of the PDF'], 'example.epub' ), 'Nor among the other choices in the reader.' );

// The reader's own address and the signed one, used by whoever carries no sign-in.
$stream = static function ( string $capability ) {
	catalogue( true );
	$GLOBALS['current'] = VISITOR;
	try {
		return answer( ( new Free_Library_REST_Reader_Controller() )->stream_reader_asset( new Test_Request( array( 'id' => EPUB, 'media_cap' => $capability ) ) ) );
	} catch ( Error $error ) {
		// Past the gate: delivery needs a file and storage, which are not here.
		return 'delivery';
	}
};
check( ! str_contains( $stream( $reader_signed ), 'reader_version_not_found' ), 'The editor\'s reader address delivers: ' . $stream( $reader_signed ) );
check( str_contains( $stream( '' ), 'reader_version_not_found' ), 'Without it there is no such file.' );
check( str_contains( $stream( 'forged.address' ), 'reader_version_not_found' ), 'A forged address finds nothing.' );
check( 'true' === ask( true, VISITOR, $signed )['download permission'], 'The editor\'s signed link works without a sign-in.' );

// The person signed in the address is checked again when it is used.
$GLOBALS['editors'] = array();
check( 'false' === ask( true, VISITOR, $signed )['download permission'], 'A link signed for somebody who may no longer edit is refused.' );
check( str_contains( $stream( $reader_signed ), 'reader_version_not_found' ), 'So is their reader address.' );
$former  = ask( true, EDITOR );
$without = ask( false, EDITOR );
foreach ( $former as $name => $said ) {
	check( $without[ $name ] === $said, "{$name}: somebody who may no longer edit must not learn of the waiting file.\n  without: {$without[ $name ]}\n  with:    {$said}" );
}
$GLOBALS['editors'] = array( EDITOR );

// A waiting recording is as invisible as a waiting e-book.
$GLOBALS['waiting_type'] = 'mp3';
foreach ( array( 'a visitor' => VISITOR, 'a member who may not edit' => MEMBER ) as $who => $user_id ) {
	$with    = ask( true, $user_id );
	$without = ask( false, $user_id );
	foreach ( $with as $name => $said ) {
		check( $without[ $name ] === $said, "{$name}: {$who} must not learn of the waiting recording.\n  without: {$without[ $name ]}\n  with:    {$said}" );
	}
}
catalogue( true );
$GLOBALS['current'] = EDITOR;
$heard              = routes( EPUB )['reader metadata']();
check( ! is_wp_error( $heard ), 'An editor listens to a waiting recording: ' . answer( $heard ) );
check( 'audio' === $heard->data['format'] && 'audio' === $heard->data['version']['format'] && null === $heard->data['toc'], 'It is answered as a recording without contents.' );
check( array( 'duration' => null, 'chapters' => array(), 'parts' => array(), 'cover' => array( 'url' => 'https://library.example/cover.jpg', 'srcset' => '' ) ) === $heard->data['audio'], 'A file that cannot be read has no chapters, and the request succeeds: ' . answer( $heard ) );
check( array( PDF ) === array_column( $heard->data['available_versions'], 'id' ), 'The text files stand beside it, and it is not among them.' );
check( array( EPUB ) === array_column( $heard->data['recordings'], 'id' ) && array( 'audio' ) === array_column( $heard->data['recordings'], 'format' ), 'The opened recording is among the recordings.' );
// The place in a recording: seconds, saved by its version and listed; notes stay refused.
$reading = new Free_Library_REST_Reading_Controller();
$place   = static fn( array $locator, array $more = array() ) => $reading->update_progress(
	new Test_Request(
		$more + array(
			'version_id'       => EPUB,
			'locator_json'     => $locator,
			'progress_percent' => 3.43,
		)
	)
);
$GLOBALS['wpdb']->pdo->exec( 'DELETE FROM wp_free_library_reading_progress WHERE user_id = ' . EDITOR . ' AND version_id = ' . EPUB );
$saved = $place( array( 'format' => 'audio', 'seconds' => 123.4, 'duration' => 3600, 'extra' => 'dropped' ) );
check( ! is_wp_error( $saved ), 'A place is kept in a recording: ' . answer( $saved ) );
check( 'audio' === $saved->data['format'] && array( 'format' => 'audio', 'seconds' => 123.4, 'duration' => 3600 ) === (array) $saved->data['locator'], 'In the one shape: ' . answer( $saved ) );
check( ! is_wp_error( $place( array( 'format' => 'audio', 'seconds' => 0, 'duration' => null ), array( 'format' => 'audio' ) ) ), 'A length may be unknown.' );
foreach ( array(
	'another format'    => array( array( 'format' => 'pdf', 'seconds' => 1 ), array() ),
	'no seconds'        => array( array( 'format' => 'audio', 'duration' => 10 ), array() ),
	'a negative second' => array( array( 'format' => 'audio', 'seconds' => -1 ), array() ),
	'seconds as text'   => array( array( 'format' => 'audio', 'seconds' => '12' ), array() ),
	'a text length'     => array( array( 'format' => 'audio', 'seconds' => 1, 'duration' => 'long' ), array() ),
	'a text format'     => array( array( 'format' => 'audio', 'seconds' => 1 ), array( 'format' => 'epub' ) ),
) as $what => list( $locator, $more ) ) {
	$refused = $place( $locator, $more );
	check( is_wp_error( $refused ) && 400 === $refused->get_error_data()['status'], "A place with {$what} is refused." );
}
$note = $reading->create_annotation( new Test_Request( array( 'version_id' => EPUB, 'annotation_type' => 'note', 'note' => 'x' ) ) );
check( is_wp_error( $note ) && 'reader_version_unsupported' === $note->get_error_code(), 'Notes on a recording stay refused: ' . answer( $note ) );
$of_item = $reading->get_progress( new Test_Request( array( 'item_id' => 5 ) ) );
check( PDF === $of_item->data['version_id'], 'Asked by item alone, the place is the one in a text: ' . answer( $of_item ) );
$of_file = $reading->get_progress( new Test_Request( array( 'version_id' => EPUB ) ) );
check( 'audio' === $of_file->data['format'], 'Asked by the recording, it is the place in it.' );
check( ! str_contains( answer( $reading->get_progress( new Test_Request( array() ) ) ), '"format":"audio"' ), 'The list of places leaves it out for a client that knows only text.' );
check( str_contains( answer( $reading->get_progress( new Test_Request( array( 'with_recordings' => '1' ) ) ) ), '"format":"audio"' ), 'A client that asks for recordings has it in the list.' );
$last = static fn() => $reading->get_progress( new Test_Request( array( 'item_id' => 5, 'with_recordings' => '1' ) ) );
$GLOBALS['wpdb']->pdo->exec( "UPDATE wp_free_library_reading_progress SET updated_at = '2099-01-01 00:00:00' WHERE user_id = " . EDITOR . ' AND version_id = ' . EPUB );
check( 'audio' === $last()->data['format'], 'A client that asks for recordings is told of the later place in one: ' . answer( $last() ) );
$GLOBALS['wpdb']->pdo->exec( 'UPDATE wp_free_library_reading_progress SET user_id = ' . MEMBER . ' WHERE user_id = ' . EDITOR );
$GLOBALS['current'] = MEMBER;
check( PDF === $last()->data['version_id'], 'Somebody who may no longer edit is told of the place in the text, not of the edition that waits: ' . answer( $last() ) );
$GLOBALS['wpdb']->pdo->exec( 'UPDATE wp_free_library_reading_progress SET user_id = ' . EDITOR . ' WHERE user_id = ' . MEMBER );
$GLOBALS['current'] = EDITOR;

$beside = ( new Free_Library_REST_Reader_Controller() )->get_reader_version( new Test_Request( array( 'id' => PDF ) ) );
check( array() === $beside->data['recordings'] && ! isset( $beside->data['audio'] ), 'A waiting recording is not offered beside a text.' );
$GLOBALS['wpdb']->pdo->exec( "UPDATE wp_free_library_item_versions SET readiness_status = 'ready', language_code = 'pl' WHERE id = " . EPUB );
$GLOBALS['current'] = MEMBER;
$beside             = ( new Free_Library_REST_Reader_Controller() )->get_reader_version( new Test_Request( array( 'id' => PDF ) ) );
check( array( EPUB ) === array_column( $beside->data['recordings'], 'id' ) && array( PDF ) === array_column( $beside->data['available_versions'], 'id' ), 'A published recording is offered in any language, apart from the text files.' );
// The player's page takes the item's title only for somebody who may listen.
$title = static function ( int $user_id, int $version_id ): string {
	$GLOBALS['current'] = $user_id;
	$router             = ( new ReflectionClass( Free_Library_Router::class ) )->newInstanceWithoutConstructor();
	return ( new ReflectionMethod( $router, 'listen_title' ) )->invoke( $router, $version_id );
};
catalogue( true );
check( 'Example book' === $title( EDITOR, EPUB ), 'An editor sees the title of a waiting recording: ' . $title( EDITOR, EPUB ) );
foreach ( array( VISITOR, MEMBER ) as $user_id ) {
	check( 'Listen' === $title( $user_id, EPUB ) && 'Listen' === $title( $user_id, 999 ), 'Anybody else is on a page called Listen.' );
}
check( 'Listen' === $title( EDITOR, PDF ), 'A text file has no player.' );
$GLOBALS['waiting_type'] = 'epub';

// A recording of several files (ADR-0238): one timeline for whoever may hear it, and no way to a file of it alone.
$GLOBALS['waiting_type'] = 'mp3';
catalogue( true );
$pdo = $GLOBALS['wpdb']->pdo;
$pdo->exec( "INSERT INTO wp_free_library_item_versions SELECT 13, item_id, author_id, file_type, source_type, 'books/second.mp3', source_hash, source_metadata, 'part', version_role, 0, NULL, 'second.mp3', language_code, variant_label, timeline_group, is_encrypted, playback_compatible, provider_managed, date_created FROM wp_free_library_item_versions WHERE id = " . EPUB );
$pdo->exec( 'INSERT INTO wp_free_library_recording_parts VALUES (1, ' . EPUB . ", " . EPUB . ", 1, 60.5, 'Opening', NULL), (2, " . EPUB . ", 13, 2, 30, '', '[{\"start\":0,\"title\":\"Second\"},{\"start\":10,\"title\":\"Third\"}]')" );
$GLOBALS['current'] = EDITOR;
$heard              = routes( EPUB )['reader metadata']();
check( ! is_wp_error( $heard ) && 90.5 === $heard->data['audio']['duration'] && array( 0.0, 60.5, 70.5 ) === array_column( $heard->data['audio']['chapters'], 'start' ), 'Its chapters lie on one timeline: ' . answer( $heard ) );
check( array( array( 'start' => 0.0, 'duration' => 60.5 ), array( 'start' => 60.5, 'duration' => 30.0 ) ) === $heard->data['audio']['parts'], 'And the player learns where each file begins.' );
check( array( EPUB ) === array_column( $heard->data['recordings'], 'id' ), 'It is one recording, whatever its number of files.' );
$send = static fn( int $id, array $more = array() ): string => answer( ( new Free_Library_REST_Reader_Controller() )->stream_reader_asset( new Test_Request( array( 'id' => $id ) + $more ) ) );
$kept = $pdo->query( 'SELECT source_value FROM wp_free_library_item_versions WHERE id = ' . EPUB )->fetchColumn();
foreach ( array( 1 => $kept, 2 => 'books/second.mp3' ) as $part => $reference ) {
	$GLOBALS['looked_for'] = null;
	$answer                = $send( EPUB, array( 'part' => $part ) );
	check( str_contains( $answer, 'file_not_found' ) && $reference === $GLOBALS['looked_for'], "File {$part} is looked for in the storage when somebody may hear the recording: {$answer}, " . json_encode( $GLOBALS['looked_for'] ) );
}
check( str_contains( $send( EPUB, array( 'part' => 3 ) ), 'reader_version_not_found' ), 'There is no third file.' );
$fetch = ( new ReflectionMethod( Free_Library_REST_Downloads_Controller::class, 'deliver_file_download' ) )->invoke( new Free_Library_REST_Downloads_Controller(), new Test_Request( array( 'type' => 'version', 'id' => EPUB ) ) );
check( is_wp_error( $fetch ) && 'recording_of_several_files' === $fetch->get_error_code(), 'A download would give one of its files for the whole.' );
foreach ( array( VISITOR, MEMBER ) as $user_id ) {
	$GLOBALS['current'] = $user_id;
	check( str_contains( $send( EPUB, array( 'part' => 2 ) ), 'reader_version_not_found' ), 'Who may not hear the recording gets none of its files.' );
}
foreach ( array( VISITOR, MEMBER, EDITOR ) as $user_id ) {
	$GLOBALS['current'] = $user_id;
	check( str_contains( $send( 13 ), 'reader_version_not_found' ) && str_contains( answer( routes( 13 )['reader metadata']() ), 'reader_version_not_found' ), 'A file of a recording has no page and no address of its own.' );
	check( false === routes( 13 )['download permission'](), 'Nor a download.' );
}
$GLOBALS['waiting_type'] = 'epub';

// Ready files stay as they were for everybody, and a download by item never picks a waiting file.
catalogue( true );
$GLOBALS['current'] = EDITOR;
$context            = Free_Library_Download_Read_Context::capture();
check( PDF === (int) $context->read_item_version( 5 )->id, 'A download by item offers the published file.' );
check( is_wp_error( $context->read_version( EPUB ) ), 'Readers of published files, OPDS among them, do not see it.' );

// A copy shows the record of its original.
catalogue( true );
$shown = Free_Library_Derived_Editions::of_files( array( array( 'id' => 40, 'source_version_id' => EPUB ), array( 'id' => PDF ) ) );
check( array( 40 ) === array_keys( $shown ) && 'text' === $shown[40]['kind'], 'One record is found for a copy, and none for a file a person added.' );

echo "Edition waiting: {$assertions} checks passed.\n";

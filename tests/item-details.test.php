<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Standalone contract with its own small doubles.
/**
 * The details of an item, where they came from, and others in their place (ADR-0222).
 *
 * The service and the records of origin are real and run over SQLite.
 *
 * @package FreeLibraryTests
 */

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'MINUTE_IN_SECONDS', 60 );

final class WP_Error {
	public function __construct( private $code = '', private $message = '', private $data = null ) {}
	public function get_error_code() { return $this->code; }
	public function get_error_data() { return $this->data; }
}
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function __( $text ) { return $text; }
function get_current_user_id() { return $GLOBALS['user']; }
function get_userdata( $id ) { return (object) array( 'display_name' => 'Ada' ); }
function wp_json_encode( $value, $flags = 0 ) { return json_encode( $value, $flags ); }
function sanitize_key( $value ) { return (string) $value; }
function wp_slash( $value ) { return addslashes( $value ); }
function wp_strip_all_tags( $value ) { return trim( strip_tags( $value ) ); }
function wp_generate_password() { return bin2hex( random_bytes( 10 ) ); }
function set_transient( $name, $value, $seconds ) { $GLOBALS['kept'][ $name ] = $value; return true; }
function get_transient( $name ) { return $GLOBALS['kept'][ $name ] ?? false; }
function delete_transient( $name ) { unset( $GLOBALS['kept'][ $name ] ); return true; }
function free_library_is_editor_or_admin() { return 7 === $GLOBALS['user']; }
function free_library_user_can_edit_item( $item ) { return in_array( $GLOBALS['user'], array( 7, 8 ), true ); }
function free_library_assert_item_library_writable( $item ) { return true; }
function free_library_get_item_cover_url( $item ) { return '' === (string) $item->thumbnail_path ? '' : 'https://library.example/' . $item->thumbnail_path; }
function free_library_normalize_language_code( $value, $fallback = '' ) { return '' === $value ? $fallback : strtolower( $value ); }

final class Free_Library_Database {
	public static function instance() { return new self(); }
	public function get_table_name( $name ) { return 'wp_' . $name; }
}
final class Free_Library_Source_Boundary_Storage {
	public static function table_names() {
		return array( 'source_version_links' => 'links', 'source_proposal_objects' => 'objects', 'source_apply_reservations' => 'reservations', 'source_proposals' => 'proposals' );
	}
}
final class Free_Library_Cover_Derivatives {
	public static function source_of( $item, $extra ) { return (string) $item->thumbnail_path; }
}
final class Free_Library_Item_PDF_Cover_Service {
	const PROVENANCE_KEY = 'item_pdf_cover_v1';
	public static function has_marked_cover( $item, $extra ) { return ( $extra[ self::PROVENANCE_KEY ]['of'] ?? null ) === $item->thumbnail_path; }
}
final class Free_Library_Media_Storage_Migration {
	public static int $held = 0;
	public static function acquire_item_storage_lock( $id ) { ++self::$held; return true; }
	public static function release_item_storage_lock( $id ) { --self::$held; }
}
final class Details_WPDB {
	public $last_error = '';
	public PDO $pdo;
	public function __construct() {
		$this->pdo = new PDO( 'sqlite::memory:', null, null, array( PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_STRINGIFY_FETCHES => true ) );
	}
	public function prepare( $query, ...$args ) {
		$args = 1 === count( $args ) && is_array( $args[0] ) ? $args[0] : $args;
		return preg_replace_callback( '/%[dsi]/', function ( $found ) use ( &$args ) {
			$value = array_shift( $args );
			return match ( $found[0] ) { '%d' => (string) (int) $value, '%i' => '`' . $value . '`', default => $this->pdo->quote( (string) $value ) };
		}, $query );
	}
	public function query( $sql ) { return $this->pdo->exec( $sql ); }
	/** After how many more reads of the credits the database gives none. */
	public ?int $credits_left = null;
	public function get_results( $sql ) {
		$this->last_error = str_contains( $sql, 'r.author_role' ) && null !== $this->credits_left && --$this->credits_left < 0 ? 'gone away' : '';
		return '' === $this->last_error ? $this->pdo->query( $sql )->fetchAll( PDO::FETCH_ASSOC ) : null;
	}
	public function get_row( $sql ) { $this->last_error = ''; return $this->pdo->query( $sql )->fetchObject() ?: null; }
	// SQLite lists its tables in one of its own. A table that is not there stops the test, as the log would show it.
	public function get_var( $sql ) { $value = $this->pdo->query( str_replace( 'SHOW TABLES LIKE', 'SELECT name FROM sqlite_master WHERE name =', $sql ) )->fetchColumn(); return false === $value ? null : $value; }
	public function esc_like( $text ) { return $text; }
}

require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-origins.php';
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-item-details.php';
foreach ( glob( dirname( __DIR__ ) . '/free-library/includes/*/class-free-library-stored-text.php' ) as $file ) {
	require_once $file;
}

/** The book catalogues: Google with a gap that Open Library fills. */
final class Details_Books {
	public $answer;
	public function lookup_by_isbn( $isbn, $provider ) { return $this->answer; }
	public function filled(): array { return array( 'publisher' => 'openlibrary' ); }
}
final class Details_Covers {
	public $fails = false;
	public array $asked = array();
	public function fetch( $url ) { $this->asked[] = $url; return $this->fails ? new WP_Error( 'safe_http_dns_failed' ) : array( 'body' => 'picture', 'content_type' => 'image/png' ); }
}
/** Saves as the item writer does: what is not sent stays, three texts are unslashed, credits are replaced as a whole. */
final class Details_Writer {
	public array $got = array();
	public $refuses = null;
	public function update_item( $id, $data ) {
		$this->got = $data;
		if ( $this->refuses ) {
			return $this->refuses;
		}
		global $wpdb;
		$row = (array) $wpdb->get_row( "SELECT * FROM wp_items WHERE id = $id" );
		foreach ( array( 'title', 'description', 'submission_reason' ) as $text ) {
			$row[ $text ] = stripslashes( (string) ( $data[ $text ] ?? $row[ $text ] ) );
		}
		foreach ( array_intersect_key( $data, $row ) as $column => $value ) {
			$row[ $column ] = in_array( $column, array( 'title', 'description', 'submission_reason' ), true ) ? $row[ $column ] : $value;
		}
		$row['content_revision'] = $row['content_revision'] + 1;
		foreach ( $row as $column => $value ) {
			$wpdb->query( "UPDATE wp_items SET $column = " . $wpdb->pdo->quote( (string) $value ) . " WHERE id = $id" );
		}
		if ( isset( $data['authors'] ) ) {
			$wpdb->query( "DELETE FROM wp_item_author_relationships WHERE item_id = $id" );
			foreach ( $data['authors'] as $order => $author ) {
				$author_id = $author['author_id'] ?? 0;
				if ( ! $author_id ) {
					$wpdb->query( 'INSERT INTO wp_authors (name) VALUES (' . $wpdb->pdo->quote( $author['name'] ) . ')' );
					$author_id = $wpdb->pdo->lastInsertId();
				}
				$wpdb->query( "INSERT INTO wp_item_author_relationships (item_id, author_id, author_role, display_name, sort_order) VALUES ($id, $author_id, " . $wpdb->pdo->quote( $author['role'] ) . ', ' . ( isset( $author['display_name'] ) ? $wpdb->pdo->quote( $author['display_name'] ) : 'NULL' ) . ", $order)" );
			}
		}
		return $id;
	}
}

$checks = 0;
function same( $wanted, $got, string $what ): void {
	++$GLOBALS['checks'];
	if ( $wanted !== $got ) {
		fwrite( STDERR, "FAIL: $what\nwanted " . var_export( $wanted, true ) . "\ngot " . var_export( $got, true ) . "\n" );
		exit( 1 );
	}
}
function fresh(): Free_Library_Item_Details {
	global $wpdb;
	$wpdb               = new Details_WPDB();
	$GLOBALS['user']    = 7;
	$GLOBALS['kept']    = array();
	$GLOBALS['dropped'] = array();
	foreach ( array(
		'CREATE TABLE wp_items (id INTEGER PRIMARY KEY, title TEXT, description TEXT, submission_reason TEXT, date_display TEXT, publisher TEXT, language_code TEXT, identifier_1 TEXT, identifier_2 TEXT, container_title TEXT, part_detail_1 TEXT, part_detail_2 TEXT, extent TEXT, thumbnail_path TEXT, extra_data TEXT, is_recommendation INT, content_revision INT)',
		'CREATE TABLE wp_authors (id INTEGER PRIMARY KEY, name TEXT)',
		'CREATE TABLE wp_item_author_relationships (id INTEGER PRIMARY KEY, item_id INT, author_id INT, author_role TEXT, display_name TEXT, sort_order INT)',
		'CREATE TABLE wp_terms (term_id INT, taxonomy TEXT, type_config TEXT)',
		'CREATE TABLE wp_term_relationships (item_id INT, term_id INT)',
		'CREATE TABLE wp_origins (id INTEGER PRIMARY KEY, version_id INT, item_id INT, route TEXT, place TEXT, name TEXT, user_id INT, arrived_at TEXT, size_bytes INT, content_hash TEXT, facts TEXT, found_later INT)',
		'CREATE TABLE links (item_id INT, source_object_id INT)',
		'CREATE TABLE objects (proposal_id INT, source_object_id INT)',
		'CREATE TABLE reservations (id INTEGER PRIMARY KEY, proposal_id INT, item_id INT, reservation_state TEXT)',
		'CREATE TABLE proposals (id INTEGER PRIMARY KEY, payload TEXT)',
		"INSERT INTO wp_items VALUES (5, 'A \\\\ stroke', 'Old words', NULL, '1990', '', 'und', '', '', '', '', '', '', 'free-library/5/cover-a.png', '{\"item_pdf_cover_v1\":{\"of\":\"free-library/5/cover-a.png\"}}', 0, 3)",
		"INSERT INTO wp_authors VALUES (1, 'Wrong Name'), (2, 'Tess Lator'), (3, 'Edda Tor')",
		"INSERT INTO wp_item_author_relationships (item_id, author_id, author_role, display_name, sort_order) VALUES (5, 3, 'editor', NULL, 0), (5, 1, 'author', NULL, 1), (5, 2, 'translator', 'T. Lator', 2)",
		"INSERT INTO wp_terms VALUES (9, 'type', '{\"capabilities\":[\"google_books_import\"],\"fields\":{\"identifier_1\":{\"label\":\"ISBN\"}}}')",
		'INSERT INTO wp_term_relationships VALUES (5, 9)',
	) as $sql ) {
		$wpdb->query( $sql );
	}
	$GLOBALS['books']         = new Details_Books();
	$GLOBALS['books']->answer = array( 'title' => 'A Right Title', 'author_names' => array( 'Ann Right', 'Bo Second' ), 'publication_date' => '1990', 'publisher' => 'House', 'language' => 'EN', 'isbn' => '9780141439518', 'page_count' => 320, 'description' => '<p>Old  words</p>', 'thumbnail_url' => 'https://covers.example/1.jpg', 'infoLink' => 'https://books.example/1', 'provider' => 'google' );
	$GLOBALS['covers']        = new Details_Covers();
	$GLOBALS['writer']        = new Details_Writer();
	return new Free_Library_Item_Details(
		array(
			'books'   => $GLOBALS['books'],
			'covers'  => $GLOBALS['covers'],
			'writer'  => $GLOBALS['writer'],
			'stage'   => static fn( string $bytes ): string => 'free-library/temp/u7-new-cover.png',
			'discard' => static function ( string $path ): void { $GLOBALS['dropped'][] = $path; },
		)
	);
}
$by_field = static fn( array $answer ): array => array_column( $answer['fields'], null, 'field' );
$code     = static fn( $answer ): string => is_wp_error( $answer ) ? $answer->get_error_code() : 'no error';

// What is there, before anything was noted.
$details = fresh();
$read    = $details->read( 5 );
$fields  = $by_field( $read );
same( array( 'title', 'authors' ), array_slice( array_column( $read['fields'], 'field' ), 0, 2 ), 'title and authors come first' );
same( array( 'Wrong Name' ), $fields['authors']['value'], 'the authors, without the editor and the translator' );
same( '', $fields['language']['value'], 'an unknown language is shown as none' );
same( null, $fields['publisher']['origin'], 'nothing to say about what is empty' );
same( array( true, 'ISBN' ), array( $read['books'], $read['labels']->isbn ), 'the type says that catalogues know such works' );

// The cover of a work from a source: its kind stands in the proposal.
same( null, $read['cover']['origin'], 'no kind without a proposal' );
$uuid = 'aaaaaaaa-0000-4000-8000-000000000001';
$wpdb->query( "INSERT INTO links VALUES (5, 40); " );
$wpdb->query( 'INSERT INTO objects VALUES (60, 40)' );
$wpdb->query( "INSERT INTO reservations VALUES (1, 60, 5, 'applied')" );
$wpdb->query( "INSERT INTO proposals VALUES (60, '" . json_encode( array( 'cover' => array( 'embedded_in' => $uuid ), 'files' => array( array( 'object_uuid' => $uuid, 'format' => 'epub' ) ) ) ) . "')" );
same( 'epub', $details->read( 5 )['cover']['origin']['from'], 'the cover inside the e-book' );
Free_Library_Origins::record_taken( 5, array( 'fields' => array( 'cover' => 'lookup' ), 'providers' => array( 'cover' => 'google' ), 'marks' => array( 'cover' => 'of another cover' ), 'lookups' => array() ) );
same( array( 'epub', true ), array_slice( array_values( array_intersect_key( $details->read( 5 )['cover']['origin'], array( 'from' => 1, 'still' => 1 ) ) ), 0, 2 ), 'the cover there is goes before a note of an earlier one' );
$wpdb->query( 'DELETE FROM wp_origins' );
$wpdb->query( "UPDATE proposals SET payload = '" . json_encode( array( 'cover' => array( 'object_uuid' => $uuid ) ) ) . "'" );
same( 'beside', $details->read( 5 )['cover']['origin']['from'], 'a picture beside the file' );
$wpdb->query( "UPDATE wp_items SET thumbnail_path = 'free-library/5/cover-b.png'" );
same( null, $details->read( 5 )['cover']['origin'], 'somebody chose another cover: nothing is said' );

// A record from before there were marks: what was read from the file tells whether a detail is still that.
$wpdb->query( "UPDATE proposals SET payload = '" . json_encode( array( 'fields' => array( 'title' => 'A \\ stroke', 'published' => '1980', 'authors' => array( array( 'name' => 'Wrong Name' ) ) ), 'edits' => array( 'published' => '1990' ), 'files' => array() ), JSON_HEX_APOS ) . "'" );
Free_Library_Origins::record_details( 5, array( 'route' => 'source', 'facts' => array( 'fields' => array( 'title' => 'epub', 'published' => 'entered', 'authors' => 'epub', 'description' => 'epub' ) ) ) );
$fields = $by_field( $details->read( 5 ) );
same( array( true, true, true, null ), array_map( static fn( string $field ) => $fields[ $field ]['origin']['still'], array( 'title', 'published', 'authors', 'description' ) ), 'the same as read, and one that cannot be told' );

// A lookup shows what it found, who said it, and what is the same.
$details = fresh();
$found   = $details->look_up( 5, '9780141439518', 'google' );
$rows    = array_column( $found['found'], null, 'field' );
same( array( 'google', 'openlibrary' ), array( $rows['title']['provider'], $rows['publisher']['provider'] ), 'each detail with the catalogue that gave it' );
same( array( true, true, false ), array( $rows['published']['same'], $rows['description']['same'], $rows['title']['same'] ), 'what is the same but for markup and spaces is not offered' );
same( 'https://books.example/1', $found['link'], 'the page of the book' );

// Taking some of it.
$seen   = static function ( array $names ) use ( $details, $by_field ): array {
	$read = $details->read( 5 );
	return array_intersect_key( array_column( $read['fields'], 'mark', 'field' ) + array( 'cover' => $read['cover']['mark'] ), array_flip( $names ) );
};
$read   = $details->replace( 5, $found['token'], $seen( array( 'authors', 'publisher', 'cover' ) ) );
$fields = $by_field( $read );
same( array( 'A \\ stroke', 'House', array( 'Ann Right', 'Bo Second' ) ), array( $fields['title']['value'], $fields['publisher']['value'], $fields['authors']['value'] ), 'only what was chosen is replaced, and a stroke in the title stays' );
same( array( 'editor', 'author', 'author', 'translator' ), array_column( $writer->got['authors'], 'role' ), 'the editor and the translator stay, and in their places' );
same( 'T. Lator', $writer->got['authors'][3]['display_name'], 'with the name printed in the book' );
same( false, isset( $writer->got['language_code'] ) || isset( $writer->got['extent'] ), 'nothing else is sent' );
same( array( 'https://covers.example/1.jpg' ), $covers->asked, 'the cover comes from the address the catalogue gave' );
same( array( 'lookup', 'openlibrary', true ), array( $fields['publisher']['origin']['from'], $fields['publisher']['origin']['provider'], $fields['publisher']['origin']['still'] ), 'the publisher came from Open Library' );
same( array( 'google', true ), array( $read['cover']['origin']['provider'], $read['cover']['origin']['still'] ), 'and the cover from Google' );
same( null, $read['added'], 'taking details is not how the item came here' );
same( array( 0, array() ), array( Free_Library_Media_Storage_Migration::$held, $dropped ), 'the lock is given back and the cover kept' );
same( 'details_lookup_expired', $code( $details->replace( 5, $found['token'], $seen( array( 'title' ) ) ) ), 'an answer is used once' );

// Somebody writes something else by hand.
$wpdb->query( "UPDATE wp_items SET publisher = 'Another House'" );
same( array( 'openlibrary', false ), array_values( array_intersect_key( $by_field( $details->read( 5 ) )['publisher']['origin'], array( 'provider' => 1, 'still' => 1 ) ) ), 'then it is no longer what came from there' );

// Records of the day it was added, from before and since there are marks.
$details = fresh();
$marks   = $details->marks_of( 5 );
Free_Library_Origins::record_details( 5, array( 'route' => 'source', 'place' => 'Shelf', 'facts' => array( 'fields' => array( 'title' => 'epub', 'published' => 'pdf_info' ), 'marks' => array( 'title' => $marks['title'] ) ) ) );
$read = $details->read( 5 );
same( array( 'epub', true ), array( $by_field( $read )['title']['origin']['from'], $by_field( $read )['title']['origin']['still'] ), 'the title is still that of the e-book' );
same( null, $by_field( $read )['published']['origin']['still'], 'without a mark it is not claimed to be the same' );
same( array( 'source', 'Shelf' ), array( $read['added']['route'], $read['added']['place'] ), 'how the item came here' );
$found = $details->look_up( 5, '9780141439518', 'google' );
$read  = $details->replace( 5, $found['token'], array( 'title' => $marks['title'] ) );
same( array( 'lookup', 'source' ), array( $by_field( $read )['title']['origin']['from'], $read['added']['route'] ), 'the newest record of the value counts, and how it came here stays' );
same( 'source', Free_Library_Origins::of_item( 5, array() )['details']['route'], 'the note in the form is still about the day it was added' );
$wpdb->query( "UPDATE wp_items SET title = 'A \\\\ stroke'" );
same( 'epub', $by_field( $details->read( 5 ) )['title']['origin']['from'], 'the old title put back is from the e-book again' );

// Refusals change nothing.
$details = fresh();
$found   = $details->look_up( 5, '9780141439518', 'google' );
$marks   = $details->marks_of( 5 );
same( 'details_lookup_expired', $code( $details->replace( 5, 'another', array( 'title' => $marks['title'] ) ) ), 'another token' );
same( 'details_invalid_choice', $code( $details->replace( 5, $found['token'], array() ) ), 'nothing chosen' );
same( 'details_invalid_choice', $code( $details->replace( 5, $found['token'], array( 'doi' => $marks['doi'] ) ) ), 'a detail that was not found' );
same( 'details_changed', $code( $details->replace( 5, $found['token'], array( 'title' => str_repeat( '0', 16 ), 'cover' => $marks['cover'] ) ) ), 'somebody changed the title meanwhile' );
same( array( 'free-library/temp/u7-new-cover.png' ), $dropped, 'then the cover is not left behind' );
$covers->fails = true;
same( 'details_cover_unavailable', $code( $details->replace( 5, $found['token'], array( 'title' => $marks['title'], 'cover' => $marks['cover'] ) ) ), 'a cover that cannot be fetched' );
$covers->fails   = false;
$writer->refuses = new WP_Error( 'author_name_ambiguous' );
same( 'author_name_ambiguous', $code( $details->replace( 5, $found['token'], array( 'authors' => $marks['authors'], 'cover' => $marks['cover'] ) ) ), 'the writer refuses' );
same( 2, count( $dropped ), 'and the cover goes again' );
same( '0', $wpdb->get_var( 'SELECT COUNT(*) FROM wp_origins' ), 'nothing is noted of what did not happen' );
same( '3', $wpdb->get_var( 'SELECT content_revision FROM wp_items' ), 'and nothing was saved' );
$writer->refuses    = null;
$writer->got        = array();
$wpdb->credits_left = 1;
same( 'details_unavailable', $code( $details->replace( 5, $found['token'], array( 'authors' => $marks['authors'], 'cover' => $marks['cover'] ) ) ), 'credits that cannot be read stop the save' );
same( array( array(), 3 ), array( $writer->got, count( $dropped ) ), 'so that no translator is lost, and the cover goes again' );
$wpdb->credits_left = null;
$user = 8;
same( 'details_lookup_expired', $code( $details->replace( 5, $found['token'], array( 'title' => $marks['title'] ) ) ), 'the answer belongs to who asked' );
same( 'no error', $code( $details->read( 5 ) ), 'whoever may edit the item may look' );
// The tables of sources are only made where somebody sets sources up.
foreach ( array( 'links', 'objects', 'reservations', 'proposals' ) as $table ) {
	$wpdb->query( "DROP TABLE {$table}" );
}
same( 'no error', $code( $details->read( 5 ) ), 'a library without the tables of sources is asked nothing about them' );
$wpdb->query( 'UPDATE wp_items SET is_recommendation = 1' );
same( 'rest_forbidden', $code( $details->read( 5 ) ), 'a recommendation of a group goes back for approval, so not here' );
same( 'rest_forbidden', $code( $details->may_edit( 5 ) ), 'and the route says so before anything is read' );
$user = 9;
same( array( 'rest_forbidden', 'rest_forbidden', 'rest_forbidden' ), array( $code( $details->read( 5 ) ), $code( $details->read( 6 ) ), $code( $details->look_up( 5, '9780141439518', 'google' ) ) ), 'others learn nothing, not even whether the item exists' );

echo "item details: $checks checks passed\n";

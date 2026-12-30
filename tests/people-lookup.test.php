<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Standalone contract with its own small doubles.
/**
 * People from Wikimedia: the client, the choice, the credits and the job (ADR-0228).
 *
 * The HTTP port is a double with shortened real service shapes; no test reaches
 * the network. The store runs over SQLite.
 *
 * @package FreeLibraryTests
 */

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'WP_REST_Server', 'WP_REST_Server' );

final class WP_Error {
	public function __construct( private $code = '', private $message = '', private $data = null ) {}
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
	public function get_error_data() { return $this->data; }
}
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function __( $text, $domain = '' ) { return $text; }
function get_option( $name, $default = false ) { return $GLOBALS['options'][ $name ] ?? $default; }
function update_option( $name, $value, $autoload = null ) { $GLOBALS['options'][ $name ] = $value; return true; }
function delete_option( $name ) { unset( $GLOBALS['options'][ $name ] ); return true; }
function get_current_user_id() { return $GLOBALS['user'] ?? 0; }
function current_time( $type, $gmt = false ) { return gmdate( 'Y-m-d H:i:s' ); }
function wp_json_encode( $value, $flags = 0 ) { return json_encode( $value, $flags ); }
function wp_slash( $value ) { return addslashes( (string) $value ); }
function wp_unslash( $value ) { return stripslashes( (string) $value ); }
function wp_kses_post( $value ) { return str_replace( array( '&', '<' ), array( '&amp;', '&lt;' ), html_entity_decode( (string) $value ) ); }
function free_library_get_local_file_url( $path ) { return 'https://books.example.org/files/' . $path; }
function wp_strip_all_tags( $value ) { return trim( strip_tags( (string) $value ) ); }
function wp_parse_url( $url, $component = -1 ) { return parse_url( (string) $url, $component ); }
function sanitize_text_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function get_locale() { return 'en_GB'; }
function free_library_normalize_language_code( $value, $fallback = 'en' ) { return explode( '_', strtolower( (string) $value ) )[0] ?: $fallback; }
function free_library_is_editor_or_admin() { return true; }
function current_user_can( $cap ) { return 'manage_options' === $cap; }
function set_transient( $name, $value, $seconds ) { $GLOBALS['kept'][ $name ] = $value; return true; }
function get_transient( $name ) { return $GLOBALS['kept'][ $name ] ?? false; }
function delete_transient( $name ) { unset( $GLOBALS['kept'][ $name ] ); return true; }
function wp_getimagesize( $path ) { return @getimagesize( $path ); }
function wp_generate_password( $length = 12, $special = true ) { return bin2hex( random_bytes( 10 ) ); }

final class Free_Library_Database {
	public static function instance() { return new self(); }
	public function get_table_name( $name ) { return 'wp_' . $name; }
}
final class Free_Library_Cover_Fetcher {
	public static function is_public_address( $address ) { return false !== filter_var( $address, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE ); }
}
final class Free_Library_Own_Works {
	public static function are_kept(): bool { return false; }
	public static function known_sql( $alias, $user = null ): ?array { return null; }
}
/** Whoever is not told of an author is given by a list of the authors they are told of. */
final class Free_Library_Policy_Service {
	public static ?array $told = null;
	public static function told_authors_sql( string $authors ): ?array {
		return null === self::$told ? null : array( 'sql' => "({$authors}.id IN (" . implode( ',', array_fill( 0, count( self::$told ), '%d' ) ) . '))', 'query_params' => self::$told );
	}
	public static function tells_of_author( int $author ): bool { return null === self::$told || in_array( $author, self::$told, true ); }
}
final class Free_Library_External_Media_Cleanup {
	public static function scoped_lock_name( $name ) { return 'here_' . $name; }
}
final class Free_Library_Transaction_State {
	public static function is_active( $wpdb ): ?bool {
		return ! empty( $GLOBALS['transaction_active'] );
	}
}
final class Free_Library_Local_Storage {
	public static array $saved = array();
	public function get_author_folder_path( int $id, string $slug ): string { return 'authors/' . $id . '_' . $slug; }
	public static array $deleted = array();
	public static $meanwhile = null;
	public function delete_file( $reference ) { self::$deleted[] = $reference; return true; }
	public function upload_file( array $file, string $folder, string $name ) {
		self::$saved[] = array( 'folder' => $folder, 'name' => $name, 'type' => $file['type'] );
		if ( null !== self::$meanwhile ) {
			( self::$meanwhile )();
		}
		return 'free-library/' . $folder . '/' . $name;
	}
}

/** SQLite wpdb double supporting the prepared placeholder subset used here. */
final class People_WPDB {
	public $last_error = '';
	public $prefix     = 'wp_';
	public PDO $pdo;
	public function __construct() {
		$this->pdo = new PDO( 'sqlite::memory:', null, null, array( PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_STRINGIFY_FETCHES => true ) );
		$this->pdo->exec( 'CREATE TABLE wp_authors (id INTEGER PRIMARY KEY, name TEXT, slug TEXT, author_type TEXT DEFAULT "network", entity_type TEXT DEFAULT "person", network_user_id INTEGER DEFAULT 0, bio TEXT, override_bio INTEGER DEFAULT 0, photo_path TEXT, og_photo_path TEXT, override_photo INTEGER DEFAULT 0, date_of_birth TEXT, date_of_death TEXT, certainty TEXT DEFAULT "printed", certainty_note TEXT, borrowed TEXT, date_modified TEXT)' );
		$this->pdo->exec( 'CREATE TABLE wp_author_lookups (author_id INTEGER PRIMARY KEY, state TEXT, found TEXT, looked_at TEXT, try_again_at TEXT)' );
		$this->pdo->exec( 'CREATE TABLE wp_author_identifiers (author_id INTEGER, scheme TEXT, value TEXT, date_created TEXT, PRIMARY KEY (author_id, scheme))' );
		$this->pdo->exec( 'CREATE TABLE wp_items (id INTEGER PRIMARY KEY, identifier_1 TEXT, status TEXT, visibility TEXT, is_unlisted INTEGER, parent_id INTEGER DEFAULT 0)' );
		$this->pdo->exec( 'CREATE TABLE wp_item_author_relationships (item_id INTEGER, author_id INTEGER, author_role TEXT, display_name TEXT, sort_order INTEGER)' );
		$this->pdo->exec( 'CREATE TABLE wp_terms (term_id INTEGER PRIMARY KEY, taxonomy TEXT, logical_archetype TEXT, slug TEXT)' );
		$this->pdo->exec( 'CREATE TABLE wp_term_relationships (item_id INTEGER, term_id INTEGER)' );
	}
	public function prepare( $query, ...$args ) {
		$args = 1 === count( $args ) && is_array( $args[0] ) ? $args[0] : $args;
		return preg_replace_callback( '/%[dis]/', function ( $found ) use ( &$args ) {
			$value = array_shift( $args );
			return match ( $found[0] ) { '%d' => (string) (int) $value, '%i' => '`' . str_replace( '`', '``', (string) $value ) . '`', default => $this->pdo->quote( (string) $value ) };
		}, str_replace( ' FOR UPDATE', '', (string) $query ) );
	}
	public function query( $sql ) {
		if ( 'START TRANSACTION' === (string) $sql ) {
			$GLOBALS['transaction_active'] = true;
		}
		if ( in_array( (string) $sql, array( 'COMMIT', 'ROLLBACK' ), true ) ) {
			$GLOBALS['transaction_active'] = false;
		}
		$sql = str_replace( 'START TRANSACTION', 'BEGIN', (string) $sql );
		if ( str_contains( $sql, 'ON DUPLICATE KEY UPDATE' ) ) {
			list( $insert, $onto ) = explode( ' ON DUPLICATE KEY UPDATE ', $sql, 2 );
			$sql = $insert . ' ON CONFLICT DO UPDATE SET ' . preg_replace( array( '/VALUES\((\w+)\)/', '/\bIF\(/' ), array( 'excluded.$1', 'IIF(' ), $onto );
		}
		$this->last_error = '';
		return $this->pdo->exec( $sql );
	}
	public function get_row( $sql, $format = null ) { $this->last_error = ''; $row = $this->pdo->query( $sql )->fetch( PDO::FETCH_ASSOC ); return false === $row ? null : $row; }
	public function get_results( $sql, $format = null ) { $this->last_error = ''; return $this->pdo->query( $sql )->fetchAll( PDO::FETCH_ASSOC ); }
	public function get_var( $sql ) { $this->last_error = ''; $v = $this->pdo->query( $sql )->fetchColumn(); return false === $v ? null : $v; }
	public function get_col( $sql ) { $this->last_error = ''; return $this->pdo->query( $sql )->fetchAll( PDO::FETCH_COLUMN ); }
	public function insert( $table, $data, $format = null ) {
		$keys = array_keys( $data );
		$sql  = 'INSERT INTO `' . $table . '` (`' . implode( '`,`', $keys ) . '`) VALUES (' . implode( ',', array_fill( 0, count( $keys ), '?' ) ) . ')';
		$this->last_error = '';
		return $this->pdo->prepare( $sql )->execute( array_values( $data ) ) ? 1 : false;
	}
	public function delete( $table, $where, $format = null ) {
		$sql = 'DELETE FROM `' . $table . '` WHERE `' . implode( '` = ? AND `', array_keys( $where ) ) . '` = ?';
		$this->last_error = '';
		return $this->pdo->prepare( $sql )->execute( array_values( $where ) );
	}
	public function update( $table, $data, $where, $df = null, $wf = null ) {
		$sets = implode( ',', array_map( static fn( $k ): string => '`' . $k . '` = ?', array_keys( $data ) ) );
		$cond = implode( ' AND ', array_map( static fn( $k ): string => '`' . $k . '` = ?', array_keys( $where ) ) );
		$this->last_error = '';
		return $this->pdo->prepare( 'UPDATE `' . $table . '` SET ' . $sets . ' WHERE ' . $cond )->execute( array_merge( array_values( $data ), array_values( $where ) ) ) ? 1 : false;
	}
}

$root = dirname( __DIR__ );
require_once $root . '/free-library/includes/core/interface-free-library-source-http-port.php';
require_once $root . '/free-library/includes/core/class-free-library-people-lookup-client.php';
require_once $root . '/free-library/includes/core/class-free-library-people-lookup-store.php';
require_once $root . '/free-library/includes/services/class-free-library-people-lookup.php';
require_once $root . '/free-library/includes/core/class-free-library-people-lookup-job-handler.php';

/** Shortened real service answers, keyed by URL. */
final class People_HTTP implements Free_Library_Source_HTTP_Port {
	public array $urls = array();
	public array $paced = array();
	public $pacer = null;
	public array $answers = array();
	public function request( string $method, string $url, array $options = array() ): array {
		$this->urls[] = $url;
		if ( is_callable( $this->pacer ) ) {
			call_user_func( $this->pacer );
		}
		return $this->answers[ $url ] ?? array( 'state' => 'answered', 'status' => 404, 'headers' => array(), 'body' => '{}' );
	}
	public function respond( string $url, int $status, array $body, array $headers = array() ): void {
		$this->answers[ $url ] = array(
			'state'   => 'answered',
			'status'  => $status,
			'headers' => $headers,
			'body'    => wp_json_encode( $body ),
		);
	}
}

final class People_Photos {
	public array $fetched = array();
	public $meanwhile = null;
	public function fetch( $url ) {
		$this->fetched[] = $url;
		if ( null !== $this->meanwhile ) {
			( $this->meanwhile )();
		}
		return array( 'body' => 'PNGDATA', 'content_type' => 'image/png' );
	}
}

$checks = 0;
function people_check( bool $ok, string $label ): void {
	global $checks;
	++$checks;
	if ( ! $ok ) {
		throw new RuntimeException( 'FAILED: ' . $label );
	}
}

$GLOBALS['wpdb'] = new People_WPDB();
$GLOBALS['options'] = array( 'free_library_people_lookup' => 'on' );
$GLOBALS['kept'] = array();
$GLOBALS['transaction_active'] = false;

// Seed one printed book by a person with no photo or text.
$wpdb = $GLOBALS['wpdb'];
$wpdb->query( "INSERT INTO wp_authors (id, name, slug, bio, photo_path) VALUES (12, 'Ursula K Le Guin', 'ursula-k-le-guin', '', '')" );
$wpdb->query( "INSERT INTO wp_items (id, identifier_1, status, visibility, is_unlisted) VALUES (7, '978-0-15-641540-0', 'publish', 'public', 0)" );
$wpdb->query( "INSERT INTO wp_item_author_relationships (item_id, author_id, author_role, display_name, sort_order) VALUES (7, 12, 'author', NULL, 0)" );
$wpdb->query( "INSERT INTO wp_terms (term_id, taxonomy, logical_archetype, slug) VALUES (3, 'type', 'singular', 'book')" );
$wpdb->query( 'INSERT INTO wp_term_relationships (item_id, term_id) VALUES (7, 3)' );

$http = new People_HTTP();
$client = new Free_Library_People_Lookup_Client( $http, $client_pacer = static function () use ( $http ): void { $http->paced[] = true; } );

// Client: Open Library ISBN redirect and author wikidata, Wikidata entities, Commons batch, Wikipedia summary.
$http->answers['https://openlibrary.org/isbn/9780156415400.json'] = array( 'state' => 'answered', 'status' => 302, 'headers' => array( 'location' => '/books/OL1M.json' ), 'body' => '' );
$http->respond( 'https://openlibrary.org/books/OL1M.json', 200, array( 'authors' => array( array( 'key' => '/authors/OL2A' ) ) ) );
$http->respond( 'https://openlibrary.org/authors/OL2A.json', 200, array( 'name' => 'Ursula K. Le Guin', 'remote_ids' => array( 'wikidata' => 'Q25161' ) ) );
$isbn = $client->by_isbn( '978-0-15-641540-0' );
people_check( 'found' === $isbn['state'] && 'Q25161' === $isbn['authors'][0]['wikidata'], 'ISBN goes through Open Library author wikidata' );
people_check( count( $http->paced ) === count( $http->urls ), 'pacer called before every request' );
// Somebody who was not asked about is not somebody who is not known.
$http->respond( 'https://openlibrary.org/isbn/9780000000019.json', 200, array( 'works' => array( array( 'key' => '/works/OL9W' ) ) ) );
$http->respond( 'https://openlibrary.org/isbn/9780000000026.json', 200, array( 'authors' => array( array( 'key' => '/authors/OL2A' ), array( 'key' => '/authors/OL9A' ) ) ) );
$said = static fn( string $isbn ): string => $client->by_isbn( $isbn )['state'];
people_check( array( 'not_found', 'found' ) === array( $said( '9780000000019' ), $said( '9780000000026' ) ), 'a work or a person whom Open Library does not have is left out' );
foreach ( array( 'https://openlibrary.org/works/OL9W.json', 'https://openlibrary.org/authors/OL9A.json' ) as $inner ) {
	$http->answers[ $inner ] = array( 'state' => 'failed', 'reason' => 'unreachable' );
}
people_check( array( 'failed', 'failed' ) === array( $said( '9780000000019' ), $said( '9780000000026' ) ), 'but one that did not answer is a failure' );
$http->respond( 'https://openlibrary.org/works/OL9W.json', 500, array() );
people_check( 'failed' === $said( '9780000000019' ), 'and so is an error of the service' );
people_check( 1 === preg_match( '#Carlina Library/[0-9.]+ \(https://github\.com/lukaszliniewicz/carlina-library\)#', Free_Library_People_Lookup_Client::user_agent() ), 'user agent names plugin, version and project' );

$http->respond( 'https://www.wikidata.org/w/api.php?' . http_build_query( array( 'action' => 'wbsearchentities', 'search' => 'Ursula K Le Guin', 'language' => 'en', 'type' => 'item', 'limit' => 7, 'format' => 'json' ) ), 200, array( 'search' => array( array( 'id' => 'Q25161', 'label' => 'Ursula K. Le Guin', 'description' => 'American writer' ) ) ) );
$search = $client->by_name( 'Ursula K Le Guin', 'en' );
people_check( 'found' === $search['state'] && 'Q25161' === $search['results'][0]['wikidata'], 'wbsearchentities limit 7 type item' );

$entities_url = 'https://www.wikidata.org/w/api.php?' . http_build_query( array( 'action' => 'wbgetentities', 'ids' => 'Q25161', 'props' => 'labels|descriptions|claims|sitelinks|sitelinks/urls', 'languages' => 'en|en', 'format' => 'json' ) );
$http->respond( $entities_url, 200, array(
	'entities' => array( 'Q25161' => array(
		'labels' => array( 'en' => array( 'value' => 'Ursula K. Le Guin' ) ),
		'descriptions' => array( 'en' => array( 'value' => 'American author' ) ),
		'claims' => array(
			'P31' => array( array( 'mainsnak' => array( 'datavalue' => array( 'value' => array( 'id' => 'Q5' ) ) ) ) ),
			'P569' => array( array( 'mainsnak' => array( 'datavalue' => array( 'value' => array( 'time' => '+1929-10-21T00:00:00Z', 'precision' => 11 ) ) ) ) ),
			'P570' => array( array( 'mainsnak' => array( 'datavalue' => array( 'value' => array( 'time' => '+2018-01-22T00:00:00Z', 'precision' => 9 ) ) ) ) ),
			'P106' => array( array( 'mainsnak' => array( 'datavalue' => array( 'value' => array( 'id' => 'Q36180' ) ) ) ) ),
			'P18' => array( array( 'mainsnak' => array( 'datavalue' => array( 'value' => 'Ursula K. Le Guin (2004).jpg' ) ) ) ),
		),
		'sitelinks' => array( 'enwiki' => array( 'title' => 'Ursula K. Le Guin', 'url' => 'https://en.wikipedia.org/wiki/Ursula_K._Le_Guin' ) ),
	) ),
) );
$occupation_url = 'https://www.wikidata.org/w/api.php?' . http_build_query( array( 'action' => 'wbgetentities', 'ids' => 'Q36180', 'props' => 'labels', 'languages' => 'en|en', 'format' => 'json' ) );
$http->respond( $occupation_url, 200, array( 'entities' => array( 'Q36180' => array( 'labels' => array( 'en' => array( 'value' => 'writer' ) ) ) ) ) );
$entities = $client->entities( array( 'Q25161' ), 'en' );
people_check( 'found' === $entities['state'] && '1929-10-21' === $entities['entities'][0]['born'] && '2018' === $entities['entities'][0]['died'], 'dates read with year-only precision 9' );
people_check( array( 'writer' ) === $entities['entities'][0]['occupations'] && 'Ursula K. Le Guin (2004).jpg' === $entities['entities'][0]['picture'], 'occupation labels and P18 read' );
$labels = $http->answers[ $occupation_url ];
$http->answers[ $occupation_url ] = array( 'state' => 'answered', 'status' => 429, 'headers' => array( 'retry-after' => '120' ), 'body' => '' );
$paused = $client->entities( array( 'Q25161' ), 'en' );
people_check( array( 'busy', 120 ) === array( $paused['state'], $paused['wait'] ), 'a pause that is asked for with the occupations is one for the whole' );
$http->answers[ $occupation_url ] = array( 'state' => 'failed', 'reason' => 'unreachable' );
people_check( array( 'found', array() ) === array( $client->entities( array( 'Q25161' ), 'en' )['state'], $client->entities( array( 'Q25161' ), 'en' )['entities'][0]['occupations'] ), 'without occupations the person is still known' );
$http->answers[ $occupation_url ] = $labels;

$commons_url = 'https://commons.wikimedia.org/w/api.php?' . http_build_query( array( 'action' => 'query', 'titles' => 'File:Ursula K. Le Guin (2004).jpg', 'prop' => 'imageinfo', 'iiprop' => 'url|mime|extmetadata', 'iiurlwidth' => 250, 'format' => 'json', 'formatversion' => 2 ) );
$http->respond( $commons_url, 200, array( 'query' => array( 'pages' => array( array(
	'title' => 'File:Ursula K. Le Guin (2004).jpg',
	'imageinfo' => array( array(
		'url' => 'https://upload.wikimedia.org/wikipedia/commons/original.jpg',
		'thumburl' => 'https://upload.wikimedia.org/wikipedia/commons/thumb/250px-Ursula.jpg',
		'descriptionurl' => 'https://commons.wikimedia.org/wiki/File:Ursula_K._Le_Guin_(2004).jpg',
		'mime' => 'image/jpeg',
		'extmetadata' => array(
			'Artist' => array( 'value' => '<a href="https://example.invalid">Fred</a>' ),
			'Attribution' => array( 'value' => '<b>Marion</b> &amp; Fred' ),
			'LicenseShortName' => array( 'value' => 'CC BY-SA 4.0' ),
			'LicenseUrl' => array( 'value' => 'https://creativecommons.org/licenses/by-sa/4.0/' ),
		),
	) ),
) ) ) ) );
$pictures = $client->pictures( array( 'Ursula K. Le Guin (2004).jpg' ), 250 );
people_check( 'Marion & Fred' === $pictures['pictures']['Ursula K. Le Guin (2004).jpg']['by'], 'Attribution wins over Artist and HTML is stripped' );
$commons_500 = 'https://commons.wikimedia.org/w/api.php?' . http_build_query( array( 'action' => 'query', 'titles' => 'File:Ursula K. Le Guin (2004).jpg', 'prop' => 'imageinfo', 'iiprop' => 'url|mime|extmetadata', 'iiurlwidth' => 500, 'format' => 'json', 'formatversion' => 2 ) );
$http->answers[ $commons_500 ] = str_replace( '250px-Ursula.jpg', '500px-Ursula.jpg', $http->answers[ $commons_url ]['body'] );
$http->answers[ $commons_500 ] = array( 'state' => 'answered', 'status' => 200, 'headers' => array(), 'body' => $http->answers[ $commons_500 ] );
$http->answers['https://en.wikipedia.org/api/rest_v1/page/summary/Ursula_K._Le_Guin'] = array( 'state' => 'answered', 'status' => 200, 'headers' => array(), 'body' => wp_json_encode( array( 'type' => 'standard', 'extract' => 'Ursula Kroeber Le Guin was an American author.', 'revision' => '1234', 'content_urls' => array( 'desktop' => array( 'page' => 'https://en.wikipedia.org/wiki/Ursula_K._Le_Guin' ) ) ) ) );
$summary = $client->first_lines( 'en', 'Ursula K. Le Guin' );
people_check( 'found' === $summary['state'] && 1234 === $summary['bio']['revision'], 'Wikipedia summary type standard with revision' );

// What Wikidata prefers comes first, what it takes back does not count, and a date says no more than is known.
$entity = static function ( array $claims, array $links = array() ) use ( $http, $client ): array {
	$http->respond(
		'https://www.wikidata.org/w/api.php?' . http_build_query( array( 'action' => 'wbgetentities', 'ids' => 'Q9', 'props' => 'labels|descriptions|claims|sitelinks|sitelinks/urls', 'languages' => 'de|en', 'format' => 'json' ) ),
		200,
		array( 'entities' => array( 'Q9' => array( 'claims' => array( 'P31' => array( array( 'mainsnak' => array( 'datavalue' => array( 'value' => array( 'id' => 'Q5' ) ) ) ) ) ) + $claims, 'sitelinks' => $links ) ) )
	);
	return $client->entities( array( 'Q9' ), 'de-de-formal' )['entities'][0];
};
$claim = static fn( $value, string $rank = 'normal' ): array => array( 'rank' => $rank, 'mainsnak' => array( 'datavalue' => array( 'value' => $value ) ) );
$date  = static fn( string $time, int $precision, string $rank = 'normal' ): array => $claim( array( 'time' => $time, 'precision' => $precision ), $rank );
$one   = $entity( array( 'P569' => array( $date( '+1820-01-01T00:00:00Z', 11, 'deprecated' ), $date( '+1828-00-00T00:00:00Z', 9 ), $date( '+1828-09-09T00:00:00Z', 11, 'preferred' ) ), 'P570' => array( $date( '+1910-11-00T00:00:00Z', 10 ) ), 'P18' => array( $claim( 'Old.jpg' ), $claim( 'Best.jpg', 'preferred' ) ) ), array( 'dewiki' => array( 'title' => 'Jemand', 'url' => 'https://de.wikipedia.org/wiki/Jemand' ) ) );
people_check( array( '1828-09-09', '1910-11', 'Best.jpg', 'de' ) === array( $one['born'], $one['died'], $one['picture'], $one['page_lang'] ), 'the preferred claim, a month, and the language without its form' );
$one = $entity( array( 'P569' => array( $date( '-0427-00-00T00:00:00Z', 9 ) ), 'P570' => array( $date( '+1500-00-00T00:00:00Z', 7 ) ), 'P18' => array( $claim( 'Gone.jpg', 'deprecated' ) ) ) );
people_check( array( '', '', '' ) === array( $one['born'], $one['died'], $one['picture'] ), 'a year before Christ, a century and a picture taken back say nothing' );

// An old portrait: in the public domain, by nobody known, under a name that Commons writes its own way.
$http->respond(
	'https://commons.wikimedia.org/w/api.php?' . http_build_query( array( 'action' => 'query', 'titles' => 'File:Old_portrait.jpg|File:Bare.jpg', 'prop' => 'imageinfo', 'iiprop' => 'url|mime|extmetadata', 'iiurlwidth' => 250, 'format' => 'json', 'formatversion' => 2 ) ),
	200,
	array(
		'query' => array(
			'normalized' => array( array( 'fromencoded' => false, 'from' => 'File:Old_portrait.jpg', 'to' => 'File:Old portrait.jpg' ) ),
			'pages'      => array(
				array( 'title' => 'File:Old portrait.jpg', 'imageinfo' => array( array( 'thumburl' => 'https://upload.wikimedia.org/a.jpg', 'extmetadata' => array( 'LicenseShortName' => array( 'value' => 'Public domain' ) ) ) ) ),
				array( 'title' => 'File:Bare.jpg', 'imageinfo' => array( array( 'thumburl' => 'https://upload.wikimedia.org/b.jpg', 'extmetadata' => array() ) ) ),
			),
		),
	)
);
$old = $client->pictures( array( 'Old_portrait.jpg', 'Bare.jpg' ) )['pictures'];
people_check( array( 'Old_portrait.jpg' ) === array_keys( $old ) && array( '', 'Public domain', '' ) === array( $old['Old_portrait.jpg']['by'], $old['Old_portrait.jpg']['licence'], $old['Old_portrait.jpg']['licence_url'] ), 'a licence is needed, its address and a maker are not' );

// The first request does not wait, the next to the same service does.
$slept = array();
$time  = 100.0;
$pace  = Free_Library_People_Lookup_Client::pacer( static function () use ( &$time ): float { return $time; }, static function ( float $seconds ) use ( &$slept, &$time ): void { $slept[] = $seconds; $time += $seconds; } );
$pace( 'one' );
$time += 0.25;
$pace( 'two' );
$pace( 'one' );
people_check( array( 0.75 ) === $slept, 'a second between two requests to one service, and none before the first' );

// Busy with Retry-After and host admission.
$http->answers['https://www.wikidata.org/w/api.php?' . http_build_query( array( 'action' => 'wbsearchentities', 'search' => 'Busy', 'language' => 'en', 'type' => 'item', 'limit' => 7, 'format' => 'json' ) )] = array( 'state' => 'answered', 'status' => 429, 'headers' => array( 'retry-after' => '9' ), 'body' => '' );
$busy = $client->by_name( 'Busy', 'en' );
people_check( 'busy' === $busy['state'] && 9 === $busy['wait'], '429 busy with Retry-After' );

// names_fit: diacritics, initials, one-word, other scripts, namesakes.
people_check( Free_Library_People_Lookup::names_fit( 'Ursula K Le Guin', 'Ursula K. Le Guin' ), 'initials and diacritics fit' );
people_check( Free_Library_People_Lookup::names_fit( 'J. R. R. Tolkien', 'John Ronald Reuel Tolkien' ), 'several initials fit full given names' );
people_check( Free_Library_People_Lookup::names_fit( 'Le Guin', 'Ursula K. Le Guin' ), 'one-word name fits family name' );
people_check( Free_Library_People_Lookup::names_fit( 'Лев Толстой', 'Lev Tolstoy' ), 'other script fits transliteration' );
people_check( ! Free_Library_People_Lookup::names_fit( 'Ursula Le Guin', 'Ursula Le Guin Smith' ), 'different family name rejected' );
people_check( ! Free_Library_People_Lookup::names_fit( 'Jane Smith', 'John Smith' ), 'conflicting given initial rejected' );

// Full look: ISBN and name lead to one candidate, pictures batch once at 250 px.
$http->urls = array();
$photos  = new People_Photos();
$service = new Free_Library_People_Lookup( array(
	'client'  => $client,
	'photos'  => $photos,
	'storage' => new Free_Library_Local_Storage(),
) );
$look = $service->look( 12 );
people_check( ! is_wp_error( $look ) && 1 === count( $look['candidates'] ), 'one candidate reached by ISBN and name' );
$candidate = $look['candidates'][0];
people_check( array( 'isbn', 'name' ) === $candidate['ways'], 'both ways recorded' );
people_check( 'Ursula K Le Guin' === $look['name'] && array( 'photo' => '', 'bio' => '', 'born' => '', 'died' => '', 'number' => '' ) === $look['has'], 'with what the library says now' );
people_check( 'https://upload.wikimedia.org/wikipedia/commons/thumb/250px-Ursula.jpg' === $candidate['picture']['thumb'], '250 px thumb sent for the picker' );
people_check( 'Ursula Kroeber Le Guin was an American author.' === $candidate['bio']['text'], 'first paragraph included' );

// Take only selected fields, using the mark of the present state.
$taken = $service->take( 12, 'Q25161', array( 'photo', 'bio', 'dates', 'number' ), $look['seen'] );
people_check( ! is_wp_error( $taken ) && array( 'photo', 'bio', 'dates', 'number' ) === $taken['taken'], 'take reports chosen fields' );
$row = $wpdb->query( "SELECT * FROM wp_authors WHERE id = 12" );
$row = $wpdb->get_row( 'SELECT * FROM wp_authors WHERE id = 12', ARRAY_A );
people_check( 'free-library/authors/12_ursula-k-le-guin/photo.png' === $row['photo_path'] && 1 === (int) $row['override_photo'] && 1 === (int) $row['override_bio'], 'photo stored by author service way and overrides set' );
people_check( '1929-10-21' === $row['date_of_birth'] && '2018' === $row['date_of_death'], 'dates taken on request' );
$borrowed = json_decode( (string) $row['borrowed'], true );
people_check( 'Q25161' === $borrowed['wikidata'] && 'CC BY-SA 4.0' === $borrowed['bio']['licence'] && 16 === strlen( (string) $borrowed['bio']['mark'] ) && 1234 === $borrowed['bio']['revision'], 'borrowed record stores credits, mark and revision' );
$credits = $service->credits( 12 );
people_check( 'Marion & Fred' === $credits['photo_credit']['by'] && false === $credits['bio_credit']['changed'], 'credits show maker and unchanged text' );
people_check( array( 'Wikipedia, CC BY-SA 4.0', '' ) === array( Free_Library_People_Lookup::short_credit( $credits['bio_credit'] ), Free_Library_People_Lookup::short_credit( null ) ), 'a short credit for where there is little room' );
$fresh = $service->look( 12 );
people_check( 'taken' === ( new Free_Library_People_Lookup_Store() )->state( 12 ) && array( 'number' ) === $fresh['candidates'][0]['ways'] && '1929-10-21' === $fresh['has']['born'] && 'https://books.example.org/files/' . $row['photo_path'] === $fresh['has']['photo'], 'whoever looks again does not make it a suggestion' );
$wpdb->query( "UPDATE wp_authors SET bio = 'Handwritten by the author.' WHERE id = 12" );
$stale = $service->take( 12, 'Q25161', array( 'bio' ), is_array( $fresh ) ? $fresh['seen'] : '' );
people_check( is_wp_error( $stale ) && 'people_changed' === $stale->get_error_code(), '409 on changed state' );
delete_transient( 'free_library_people_look_0_12' );
$expired = $service->take( 12, 'Q25161', array( 'bio' ), $look['seen'] );
people_check( is_wp_error( $expired ) && 'people_lookup_expired' === $expired->get_error_code(), '410 when nothing is kept' );
$own = $service->own_bio( 12 );
people_check( true === $own && null === $service->credits( 12 )['bio_credit'], 'bio_is_own removes the biography credit' );
$wpdb->query( "UPDATE wp_authors SET bio = '', override_bio = 0, borrowed = '" . json_encode( array( 'bio' => $borrowed['bio'], 'photo' => $borrowed['photo'] ) ) . "' WHERE id = 12" );
$wpdb->query( "UPDATE wp_authors SET bio = 'Taken over again.' WHERE id = 12" );
$noted = static fn(): array => array_keys( json_decode( (string) $wpdb->get_var( 'SELECT borrowed FROM wp_authors WHERE id = 12' ), true ) );
people_check( true === $service->own_bio( 12, true ) && array( 'bio', 'photo' ) === $noted(), 'a text that somebody took over meanwhile keeps its credit' );
$wpdb->query( "UPDATE wp_authors SET bio = '' WHERE id = 12" );
$emptied = $service->own_bio( 12, true );
$wpdb->query( "UPDATE wp_authors SET bio = 'Another text.' WHERE id = 12" );
people_check( true === $emptied && array( 'photo' ) === $noted() && 'Marion & Fred' === $service->credits( 12 )['photo_credit']['by'] && 0 === (int) $wpdb->get_var( 'SELECT override_bio FROM wp_authors WHERE id = 12' ), 'an emptied field takes its credit along, and no other' );

// What somebody writes while the photograph is on its way stays, and so does another number that they gave the person.
$again                       = $service->look( 12 );
$photos->meanwhile           = static function () use ( $wpdb ): void { $wpdb->query( "UPDATE wp_authors SET bio = 'Written meanwhile.' WHERE id = 12" ); };
$stored                      = count( Free_Library_Local_Storage::$saved );
$late                        = $service->take( 12, 'Q25161', array( 'photo', 'bio' ), $again['seen'] );
$photos->meanwhile           = null;
people_check( is_wp_error( $late ) && 'people_changed' === $late->get_error_code() && 'Written meanwhile.' === $wpdb->get_var( 'SELECT bio FROM wp_authors WHERE id = 12' ) && count( Free_Library_Local_Storage::$saved ) === $stored, 'a change during the copy of the photograph is not written over' );
$again = $service->look( 12 );
$wpdb->query( "UPDATE wp_author_identifiers SET value = 'Q42' WHERE author_id = 12 AND scheme = 'wikidata'" );
$late = $service->take( 12, 'Q25161', array( 'number' ), $again['seen'] );
people_check( is_wp_error( $late ) && 'people_changed' === $late->get_error_code() && 'Q42' === $wpdb->get_var( "SELECT value FROM wp_author_identifiers WHERE author_id = 12 AND scheme = 'wikidata'" ), 'another number given meanwhile is not written over' );
$wpdb->query( "UPDATE wp_author_identifiers SET value = 'Q25161' WHERE author_id = 12 AND scheme = 'wikidata'" );

// A photograph that was stored for a choice that could not be written goes again.
$again = $service->look( 12 );
Free_Library_Local_Storage::$meanwhile = static function () use ( $wpdb ): void { $wpdb->pdo->exec( 'ALTER TABLE wp_authors RENAME COLUMN borrowed TO lost' ); };
$late  = $service->take( 12, 'Q25161', array( 'photo' ), $again['seen'] );
Free_Library_Local_Storage::$meanwhile = null;
people_check( is_wp_error( $late ) && array( 'free-library/authors/12_ursula-k-le-guin/photo.png' ) === Free_Library_Local_Storage::$deleted, 'a photograph without a record does not stay behind' );
people_check( 'Marion & Fred' === $service->credits( 12 )['photo_credit']['by'], 'and the author is as before' );

// Job: take_alone fills empty places only, and dismiss records a state.
$wpdb->query( "INSERT INTO wp_authors (id, name, slug, bio, photo_path) VALUES (13, 'Ursula K Le Guin', 'u-k-le-guin-2', '', '')" );
$wpdb->query( "INSERT INTO wp_items (id, identifier_1, status, visibility, is_unlisted) VALUES (8, '978-0-15-641540-0', 'publish', 'public', 0)" );
$wpdb->query( 'INSERT INTO wp_item_author_relationships (item_id, author_id, author_role, display_name, sort_order) VALUES (8, 13, "author", NULL, 0)' );
$wpdb->query( 'INSERT INTO wp_term_relationships (item_id, term_id) VALUES (8, 3)' );
$alone = $service->take_alone( 13 );
people_check( ! is_wp_error( $alone ) && in_array( 'bio', $alone['taken'], true ) && in_array( 'photo', $alone['taken'], true ), 'job takes only when both ways agree' );
people_check( 'taken' === ( new Free_Library_People_Lookup_Store() )->state( 13 ), 'taken state stored' );
$wpdb->query( "INSERT INTO wp_authors (id, name, slug, bio, photo_path) VALUES (14, 'Jane Smith', 'jane-smith-3', '', '')" );
$wpdb->query( "INSERT INTO wp_items (id, identifier_1, status, visibility, is_unlisted) VALUES (9, '978-0-15-641540-0', 'publish', 'public', 0)" );
$wpdb->query( 'INSERT INTO wp_item_author_relationships (item_id, author_id, author_role, display_name, sort_order) VALUES (9, 14, "author", NULL, 0)' );
$wpdb->query( 'INSERT INTO wp_term_relationships (item_id, term_id) VALUES (9, 3)' );
$jane_search = 'https://www.wikidata.org/w/api.php?' . http_build_query( array( 'action' => 'wbsearchentities', 'search' => 'Jane Smith', 'language' => 'en', 'type' => 'item', 'limit' => 7, 'format' => 'json' ) );
$http->respond( $jane_search, 200, array( 'search' => array( array( 'id' => 'Q25161', 'label' => 'Ursula K. Le Guin', 'description' => 'American writer' ) ) ) );
$waiting = $service->take_alone( 14 );
people_check( ! is_wp_error( $waiting ) && array() === $waiting['taken'] && 'waiting' === $waiting['state'], 'names that do not fit stay as suggestions' );
delete_transient( 'free_library_people_look_0_14' );
$asked = count( $http->urls );
$known = $service->look( 14, true );
people_check( ! is_wp_error( $known ) && 'Q25161' === $known['candidates'][0]['wikidata'] && '' === $known['has']['bio'] && count( $http->urls ) === $asked, 'a suggestion is shown without asking again' );
$wpdb->query( "UPDATE wp_author_lookups SET looked_at = '2020-01-01 00:00:00' WHERE author_id = 14" );
$service->look( 14, true );
people_check( count( $http->urls ) > $asked, 'an old suggestion is looked up again' );
$store = new Free_Library_People_Lookup_Store();
$page = $store->waiting( 1, 20 );
$jane_row = null;
foreach ( $page as $entry ) {
	if ( 14 === $entry['id'] ) {
		$jane_row = $entry;
	}
}
people_check( is_array( $jane_row ) && 2 >= count( $jane_row['candidates'] ), 'waiting page carries at most two candidates' );
Free_Library_Policy_Service::$told = array( 12, 13 );
people_check( array() === $store->waiting() && 0 === $store->count_waiting(), 'nobody reads the name of somebody whom only private works of others name' );
Free_Library_Policy_Service::$told = array( 14 );
people_check( array( 14 ) === array_column( $store->waiting(), 'id' ) && 1 === $store->count_waiting(), 'whoever is told of them does' );
Free_Library_Policy_Service::$told = null;
$progress = $store->progress();
people_check( is_array( $progress ) && $progress['looked_at'] >= 3 && $progress['taken'] >= 1 && $progress['waiting'] >= 1, 'progress numbers reported' );

// What somebody decides while it is at work holds. The author has no candidates of an earlier look here.
$new = static function ( int $id ) use ( $wpdb ): void {
	$wpdb->query( "INSERT INTO wp_authors (id, name, slug, bio, photo_path) VALUES ({$id}, 'Ursula K Le Guin', 'u-{$id}', '', '')" );
	$wpdb->query( "INSERT INTO wp_item_author_relationships (item_id, author_id, author_role, display_name, sort_order) VALUES (8, {$id}, 'author', NULL, 0)" );
};
$bio_of = static fn( int $id ): string => (string) $wpdb->get_var( "SELECT bio FROM wp_authors WHERE id = {$id}" );
$new( 16 );
$photos->meanwhile = static function () use ( $service ): void { $service->dismiss( 16 ); };
$put_away          = $service->take_alone( 16 );
$photos->meanwhile = null;
people_check( array( array(), 'dismissed', 'dismissed', '' ) === array( $put_away['taken'], $put_away['state'], $store->state( 16 ), $bio_of( 16 ) ), 'a suggestion put away while the photograph is on its way stays away' );
$store->set( 16, 'failed', null, null, true );
$store->set( 16, 'waiting', array( 'candidates' => array() ), null, true );
people_check( 'dismissed' === $store->state( 16 ), 'and no answer of the job brings it back' );
$new( 17 );
$service->look( 17 );
$wpdb->query( "INSERT INTO wp_author_identifiers (author_id, scheme, value) VALUES (17, 'wikidata', 'Q42')" );
$other = $service->take_alone( 17 );
people_check( is_wp_error( $other ) && 'people_changed' === $other->get_error_code() && '' === $bio_of( 17 ), 'who was found under one number is not filled in under another' );
$new( 18 );
$photos->meanwhile = static function () use ( $wpdb ): void { $wpdb->query( 'UPDATE wp_authors SET network_user_id = 5 WHERE id = 18' ); };
$other             = $service->take_alone( 18 );
$photos->meanwhile = null;
people_check( is_wp_error( $other ) && '' === $bio_of( 18 ), 'nor somebody who was linked to an account meanwhile' );
$wpdb->query( 'DELETE FROM wp_item_author_relationships WHERE author_id IN (16, 17, 18)' );
// Nobody found is an answer too, and is not asked for twice.
$http->respond( 'https://www.wikidata.org/w/api.php?' . http_build_query( array( 'action' => 'wbsearchentities', 'search' => 'Nobody Known', 'language' => 'en', 'type' => 'item', 'limit' => 7, 'format' => 'json' ) ), 200, array( 'search' => array() ) );
$wpdb->query( "INSERT INTO wp_authors (id, name, slug, bio, photo_path) VALUES (19, 'Nobody Known', 'nobody-known', '', '')" );
$service->look( 19 );
$asked = count( $http->urls );
people_check( array( array(), 'none' ) === array_values( $service->take_alone( 19 ) ) && count( $http->urls ) === $asked, 'nobody found is kept as an answer' );
// An article that did not answer is not an article without text.
$summary_url    = 'https://en.wikipedia.org/api/rest_v1/page/summary/Ursula_K._Le_Guin';
$summary_answer = $http->answers[ $summary_url ];
$answered = array( 'state' => 'answered', 'status' => 502, 'headers' => array(), 'body' => '' );
foreach ( array( array( 'state' => 'failed', 'reason' => 'unreachable' ), $answered ) as $trouble ) {
	$http->answers[ $summary_url ] = $trouble;
	$unread                        = $service->look( 12 );
	people_check( is_wp_error( $unread ) && 'people_lookup_unavailable' === $unread->get_error_code(), 'without an answer from Wikipedia the look has failed' );
}
$http->answers[ $summary_url ] = array( 'status' => 404 ) + $answered;
$unwritten                     = $service->look( 12 );
people_check( ! is_wp_error( $unwritten ) && null === $unwritten['candidates'][0]['bio'], 'an article that is not there is no failure' );
$http->answers[ $summary_url ] = $summary_answer;
// Whoever wrote only a part of something that is not told of is not asked about.
$wpdb->query( "INSERT INTO wp_items (id, identifier_1, status, visibility, is_unlisted, parent_id) VALUES (30, '', 'draft', 'public', 0, 0), (31, '', 'publish', 'public', 0, 30)" );
$wpdb->query( "INSERT INTO wp_authors (id, name, slug, bio, photo_path) VALUES (30, 'Part Writer', 'part-writer', '', '')" );
$wpdb->query( "INSERT INTO wp_item_author_relationships (item_id, author_id, author_role, display_name, sort_order) VALUES (31, 30, 'author', NULL, 0)" );
$asks_about = static fn(): bool => in_array( '30', array_column( $store->next_authors( 29, 5 ), 'id' ), false );
$hidden     = $asks_about();
$wpdb->query( "UPDATE wp_items SET status = 'publish' WHERE id = 30" );
people_check( array( false, true ) === array( $hidden, $asks_about() ), 'a part counts when its whole is published' );
$wpdb->query( 'DELETE FROM wp_item_author_relationships WHERE author_id = 30' );

// By itself it fills what is empty, and leaves the dates that somebody wrote.
$wpdb->query( "INSERT INTO wp_authors (id, name, slug, bio, photo_path, date_of_birth) VALUES (15, 'Ursula K Le Guin', 'u-k-le-guin-3', 'Mine.', '', '1930')" );
$wpdb->query( 'INSERT INTO wp_item_author_relationships (item_id, author_id, author_role, display_name, sort_order) VALUES (8, 15, "author", NULL, 0)' );
$some = $service->take_alone( 15 );
$kept = $wpdb->get_row( 'SELECT * FROM wp_authors WHERE id = 15', ARRAY_A );
people_check( array( 'photo', 'number' ) === $some['taken'] && array( 'Mine.', '1930', '' ) === array( $kept['bio'], $kept['date_of_birth'], (string) $kept['date_of_death'] ), 'text and dates of somebody stay' );

// One person after the other: names that are none are passed over, and one who fails does not hold up the rest.
final class People_Failing_Lookup {
	public array $asked = array();
	public array $fails = array();
	public array $busy = array();
	public ?int $stopped_at = null;
	public int $wait = 5;
	public function look( int $id ) { $this->asked[] = $id; if ( $id === $this->stopped_at ) { update_option( 'free_library_people_lookup_stop', '1' ); } return in_array( $id, $this->fails, true ) ? new WP_Error( 'people_lookup_unavailable', '' ) : array( 'candidates' => array() ); }
	public function take_alone( int $id ) {
		( new Free_Library_People_Lookup_Store() )->set( $id, in_array( $id, $this->busy, true ) ? 'waiting' : 'none', array( 'candidates' => array() ) );
		return in_array( $id, $this->busy, true ) ? new WP_Error( 'people_lookup_busy', '', array( 'wait' => $this->wait ) ) : array( 'taken' => array() );
	}
}
foreach ( array( 21 => '***', 22 => 'Anna One', 23 => 'Ben Two', 24 => 'Cleo Three' ) as $id => $name ) {
	$wpdb->query( "INSERT INTO wp_authors (id, name, slug, bio, photo_path) VALUES ({$id}, '{$name}', 'person-{$id}', '', '')" );
	$wpdb->query( "INSERT INTO wp_item_author_relationships (item_id, author_id, author_role, display_name, sort_order) VALUES (8, {$id}, 'author', NULL, 0)" );
}
$failing        = new People_Failing_Lookup();
$failing->fails = array( 23 );
$handler        = new Free_Library_People_Lookup_Job_Handler( new class() { public function read_configuration() { return array(); } }, static fn() => array( 'state' => 'ok', 'reason_code' => 'accepted' ), static fn(): int => 1000, static fn(): int => 1, null, null, $failing );
$run            = static fn(): array => $handler->handle( array( 'command' => Free_Library_People_Lookup_Job_Handler::build_command() ) );
$answer         = $run();
$states         = array_map( static fn( int $id ): string => ( new Free_Library_People_Lookup_Store() )->state( $id ), array( 21, 22, 23, 24 ) );
people_check( 'complete' === $answer['outcome'] && array( 22, 23, 24 ) === $failing->asked && array( 'none', 'none', 'failed', 'none' ) === $states, 'the job goes on after one who fails' );
$wpdb->query( 'DELETE FROM wp_author_lookups WHERE author_id > 20' );
$failing->fails = array( 22, 23, 24 );
people_check( 'complete' !== $run()['outcome'], 'three in a row, and it tries again later' );
$wpdb->query( 'DELETE FROM wp_author_lookups WHERE author_id > 20' );
$failing->fails = array();
$failing->busy  = array( 22 );
people_check( 'complete' !== $run()['outcome'] && 'failed' === $store->state( 22 ), 'who was found but not finished with is not left to somebody to pick' );
$failing->wait = 2592000;
people_check( 86400 === $run()['retry_delay_seconds'], 'a pause of a month is asked for a day at a time' );
$failing->busy = array();
people_check( 'complete' === $run()['outcome'] && 'none' === $store->state( 22 ), 'and is looked up again' );
$wpdb->query( 'DELETE FROM wp_author_lookups WHERE author_id > 20' );
$failing->asked      = array();
$failing->stopped_at = 22;
people_check( 'complete' === $run()['outcome'] && array( 22 ) === $failing->asked, 'after Stop nobody else is asked about' );
delete_option( 'free_library_people_lookup_stop' );
$failing->stopped_at = null;
people_check( Free_Library_People_Lookup_Job_Handler::build_command()['idempotency_fingerprint'] !== Free_Library_People_Lookup_Job_Handler::build_command()['idempotency_fingerprint'], 'a second run is another job' );

// Whoever may no longer be told of the author by the time the photograph is there writes nothing.
$again             = $service->look( 12 );
$before            = $wpdb->get_row( 'SELECT * FROM wp_authors WHERE id = 12', ARRAY_A );
$photos->meanwhile = static function (): void { Free_Library_Policy_Service::$told = array( 13 ); };
$late              = $service->take( 12, 'Q25161', array( 'photo', 'dates' ), $again['seen'] );
$photos->meanwhile                  = null;
Free_Library_Policy_Service::$told = null;
people_check( is_wp_error( $late ) && $before === $wpdb->get_row( 'SELECT * FROM wp_authors WHERE id = 12', ARRAY_A ), 'an author whom one may not be told of any more is not written to' );

// A run that is stopping is not one to go on with.
$wpdb->query( 'CREATE TABLE wp_free_library_durable_jobs (id INTEGER PRIMARY KEY, job_uuid TEXT, job_kind TEXT, revision INTEGER, state TEXT, cancel_requested_at TEXT)' );
$wpdb->prefix = 'wp_';
$wpdb->query( "INSERT INTO wp_free_library_durable_jobs (job_uuid, job_kind, revision, state, cancel_requested_at) VALUES ('a', 'people_lookup', 2, 'leased', '2026-12-30 07:00:00')" );
$begin = static fn(): array => ( new ReflectionMethod( Free_Library_People_Lookup_Job_Handler::class, 'start_locked' ) )->invoke( null );
update_option( 'free_library_people_lookup_stop', '1' );
people_check( 'stopping' === $begin()['state'] && '1' === get_option( 'free_library_people_lookup_stop' ), 'Start waits until the last run has stopped, and does not undo Stop' );
$wpdb->query( "UPDATE wp_free_library_durable_jobs SET cancel_requested_at = NULL" );
people_check( 'running' === $begin()['state'] && false === get_option( 'free_library_people_lookup_stop' ), 'a run that goes on is what was asked for' );

// Job envelope and switch off.
$command = Free_Library_People_Lookup_Job_Handler::build_command( 5 );
people_check( is_array( $command ) && 'people_lookup' === $command['kind'] && 'author_5' === $command['payload']['cursor_id'] && null === $command['source_id'], 'people_lookup command has a cursor and no source' );
$GLOBALS['options']['free_library_people_lookup'] = 'off';
$off = $service->look( 12 );
people_check( is_wp_error( $off ) && 'people_lookup_off' === $off->get_error_code(), 'switch off gives 409 people_lookup_off' );

echo "people lookup contracts passed ({$checks} checks)\n";

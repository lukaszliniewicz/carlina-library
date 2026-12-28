<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Standalone contract with its own small doubles.
/**
 * The reading-app feed: addresses, sign-in, lists, entries and files.
 *
 * The access, read and policy services are doubles with their real names; the
 * feed, XML writer, file rules, classifier, download read context, covers and
 * local storage are real. The lists test reuses these doubles.
 *
 * @package FreeLibraryTests
 */

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . DIRECTORY_SEPARATOR );
define( 'FREE_LIBRARY_PREFIX', 'free_library' );
define( 'DAY_IN_SECONDS', 86400 );

$GLOBALS['opds'] = array(
	'enabled' => true,
	'options' => array(
		'free_library_page_id'              => 4,
		'free_library_catalogue_visibility' => 'public',
	),
	'user'    => 0,
	'locale'  => 0,
	'basic'   => null,
	'queries' => array(),
	'pages'   => 1,
	'works'   => array(),
	'files'   => array(),
	'sent'    => array(),
	'rules'   => array(),
	// For the lists test.
	'authors'     => array(),
	'terms'       => array(),
	'collections' => array(),
	'saved'       => array(),
	'uploads'     => sys_get_temp_dir() . '/opds-uploads-' . getmypid(),
);

function __( $text, $domain = null ) { unset( $domain ); return $text; }
function get_option( $name, $default = false ) { return $GLOBALS['opds']['options'][ $name ] ?? $default; }
function get_post_field( $field, $id ) { unset( $field, $id ); return 'library'; }
function get_permalink( $id ) { unset( $id ); return 'https://example.test/library/'; }
function home_url( $path = '' ) { return 'https://example.test' . $path; }
function trailingslashit( $value ) { return rtrim( $value, '/' ) . '/'; }
function get_bloginfo( $key ) { unset( $key ); return 'Reading &amp; &quot;Writing&quot; Room'; }
function wp_specialchars_decode( $value, $flags = ENT_NOQUOTES ) { return htmlspecialchars_decode( $value, $flags ); }
function wp_parse_url( $url, $component = -1 ) { return parse_url( $url, $component ); }
function sanitize_text_field( $value ) { return trim( (string) $value ); }
function sanitize_file_name( $name ) { return trim( (string) preg_replace( array( '/[^\p{L}\p{N}._-]+/u', '/-+/' ), '-', $name ), '-.' ); }
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $value ) ); }
function wp_strip_all_tags( $value ) { return strip_tags( (string) $value ); }
function wp_json_encode( $value ) { return json_encode( $value ); }
function get_gmt_from_date( $date, $format ) { return gmdate( $format, strtotime( $date . ' UTC' ) ); }
function wp_set_current_user( $id ) { $GLOBALS['opds']['user'] = (int) $id; }
function get_current_user_id() { return $GLOBALS['opds']['user']; }
function switch_to_user_locale( $id ) { $GLOBALS['opds']['locale'] = (int) $id; }
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function wp_normalize_path( $path ) { return str_replace( '\\', '/', (string) $path ); }
function wp_upload_dir( $time = null, $create = true ) { unset( $time, $create ); return array( 'basedir' => $GLOBALS['opds']['uploads'] ); }
function apply_filters( $hook, $value ) { unset( $hook ); return $value; }
function wp_mkdir_p( $path ) { return is_dir( $path ) || mkdir( $path, 0700, true ); }
function wp_salt( $scheme ) { return 'secret of this site, ' . $scheme; }
function wp_generate_password( $length, $special = true, $extra = false ) { unset( $special, $extra ); return substr( bin2hex( random_bytes( $length ) ), 0, $length ); }
function add_rewrite_rule( $regex, $query, $position ) { $GLOBALS['opds']['rules'][] = array( $regex, $query, $position ); }

final class WP_Error {
	public function __construct( private string $code = '', private string $message = '', private array $data = array() ) {}
	public function get_error_code() { return $this->code; }
	public function get_error_data() { return $this->data; }
}

final class WP_REST_Request {
	public array $params = array();
	public function __construct( public string $method, public string $route ) {}
	public function set_url_params( array $params ) { $this->params = $params; }
}

/** Stands in for the access class: the fixed names only. */
final class Free_Library_App_Access {
	public static function enabled(): bool { return $GLOBALS['opds']['enabled']; }
	public static function basic_credentials(): ?array { return $GLOBALS['opds']['basic']; }
	public static function fingerprint( string $password ): string { return md5( strtolower( str_replace( array( ' ', '-' ), '', $password ) ) ); }
	public static function authenticate( string $login, string $fingerprint, string $purpose ) {
		if ( 'catalogue' !== $purpose || md5( 'secret' ) !== $fingerprint ) {
			return new WP_Error( 'no', '', array( 'status' => 401 ) );
		}
		$errors = array(
			'former' => array( 'status' => 403 ),
			'eager'  => array(
				'status'      => 429,
				'retry_after' => 120,
			),
		);
		return isset( $errors[ $login ] ) ? new WP_Error( 'no', '', $errors[ $login ] ) : 2;
	}
}

/** Lists what the current user may see, as the real service does. */
final class Free_Library_Item_Read_Service {
	private static function visible( array $params ): array {
		return array_values(
			array_filter(
				$GLOBALS['opds']['works'],
				static function ( $work ) use ( $params ) {
					$row  = $work['row'];
					$data = $work['data'];
					return 'publish' === $row->status
						&& ( 'members_only' !== $row->access_level || get_current_user_id() > 0 )
						&& ( ! isset( $params['include'] ) || in_array( (int) $row->id, $params['include'], true ) )
						&& ( ! isset( $params['bibliographic_author_ids'] ) || array_intersect( $params['bibliographic_author_ids'], $data['author_ids'] ?? array() ) )
						&& ( ! isset( $params['topic_id'] ) || in_array( $params['topic_id'], $data['term_ids'] ?? array(), true ) );
				}
			)
		);
	}
	public function get_document_file_items( array $params ) {
		$GLOBALS['opds']['queries'][] = $params + array( 'user' => get_current_user_id() );
		$works                        = self::visible( $params );
		return array(
			'data'  => array_column( $works, 'data' ),
			'rows'  => array_column( array_column( $works, 'row' ), null, 'id' ),
			'pages' => $GLOBALS['opds']['pages'],
			'total' => count( $works ),
		);
	}
	public function get_document_file_ids( array $params, int $limit = 0 ) {
		$ids = array_map( static fn( $work ) => (int) $work['row']->id, self::visible( $params ) );
		usort( $ids, static fn( $left, $right ) => $right <=> $left ); // Newer works have higher IDs here.
		return $limit ? array_slice( $ids, 0, $limit ) : $ids;
	}
	public function get_document_file_choice( array $chosen ) {
		$listed = $this->get_document_file_ids( array( 'include' => $chosen ) );
		$choice = array();
		foreach ( array_unique( $chosen ) as $id ) {
			$works = in_array( $id, $listed, true ) ? array( $id ) : array();
			foreach ( $works ? array() : self::visible( array() ) as $work ) {
				if ( (int) ( $work['row']->parent_id ?? 0 ) === $id ) {
					$works[] = (int) $work['row']->id;
				}
			}
			$choice[ $id ] = $works;
		}
		return array_filter( $choice );
	}
	public function get_document_file_authors( int $page, int $per_page ) {
		$rows = array();
		foreach ( $GLOBALS['opds']['authors'] as $id => $name ) {
			if ( self::visible( array( 'bibliographic_author_ids' => array( $id ) ) ) ) {
				$rows[] = (object) array(
					'id'   => (string) $id,
					'name' => $name,
				);
			}
		}
		return array(
			'rows'  => array_slice( $rows, ( $page - 1 ) * $per_page, $per_page ),
			'pages' => (int) ceil( count( $rows ) / $per_page ),
		);
	}
	public function get_document_file_term_ids() {
		return array_values( array_unique( array_merge( array(), ...array_map( static fn( $work ) => $work['data']['term_ids'] ?? array(), self::visible( array() ) ) ) ) );
	}
}

final class Free_Library_Taxonomy_Service {
	public function get_public_terms_result( string $taxonomy ): array {
		return array(
			'terms'        => 'content_category' === $taxonomy ? array_map( static fn( $term ) => (object) $term, $GLOBALS['opds']['terms'] ) : array(),
			'query_failed' => false,
		);
	}
}

final class Free_Library_Bookmark_Service {
	public static function read_ids( int $user_id ) {
		return $GLOBALS['opds']['saved'][ $user_id ] ?? array();
	}
}

final class Free_Library_Policy_Service {
	public static function begin_collection_discovery() {
		return new class() {
			public function is_valid(): bool { return true; }
			public function initial_predicates(): array {
				return array(
					'where'        => array( "(c.visibility = 'public' OR c.author_id = %d)" ),
					'query_params' => array( get_current_user_id() ),
				);
			}
		};
	}
	public static function decide_collection_metadata_view( $collection ) {
		return array(
			'allowed' => empty( $collection->closed ),
			'reason'  => array( 'code' => 'unreadable' === ( $collection->closed ?? '' ) ? 'collection_metadata_query_failed' : '' ),
		);
	}
	public static function decide_item_content_download( $item ) {
		return array( 'allowed' => empty( $item->no_download ) && ( 'members_only' !== $item->access_level || get_current_user_id() > 0 ) );
	}
	public static function decide_item_metadata_view( $item ) {
		if ( ! empty( $item->unreadable ) ) {
			return array(
				'allowed' => false,
				'reason'  => array( 'code' => 'legacy_item_metadata_unavailable' ),
			);
		}
		return array( 'allowed' => 'members_only' !== $item->access_level || get_current_user_id() > 0 );
	}
	public static function allows_publication_state( $item, int $principal_id ): bool {
		return 'publish' === $item->status || 1 === $principal_id;
	}
}

/** Records what would be streamed. */
final class Free_Library_REST_Downloads_Controller {
	public function deliver_to_reading_app( $request ) {
		$GLOBALS['opds']['sent'][] = array( $request->method, $request->params['id'], get_current_user_id() );
		return new WP_Error( 'sent', '', array( 'status' => 299 ) );
	}
}

final class Free_Library_Database {
	public static function instance() { return new self(); }
	public function get_table_name( $name ) { return 'wp_' . $name; }
}

/** Serves the version and item rows of the works below. */
final class OPDS_Test_DB {
	public $last_error = '';
	public function prepare( $query, ...$args ) {
		return json_encode( array( $query, $args ) );
	}
	public function get_var( $query ) {
		if ( ! str_contains( $query, 'wp_authors' ) ) {
			return 'readiness_status';
		}
		$args = json_decode( $query, true )[1];
		return $GLOBALS['opds']['authors'][ end( $args ) ] ?? null;
	}
	public function get_results( $query ) {
		$collections = $GLOBALS['opds']['collections'];
		if ( str_contains( $query, 'SELECT c.*' ) ) {
			return array_values( array_filter( $collections, static fn( $row ) => 'public' === $row->visibility || get_current_user_id() === $row->author_id ) );
		}
		if ( str_starts_with( $query, 'SELECT id, parent_id' ) ) {
			return array_values( $collections );
		}
		$held = array();
		foreach ( $collections as $row ) {
			foreach ( $row->holds as $item ) {
				$held[] = (object) array(
					'collection_id' => $row->id,
					'item_id'       => $item,
				);
			}
		}
		opds_assert( str_ends_with( $query, 'ORDER BY i.date_created DESC, i.id DESC' ), 'what collections hold is read newest first' );
		usort( $held, static fn( $left, $right ) => $right->item_id <=> $left->item_id );
		return $held;
	}
	public function get_row( $query ) {
		list( $sql, $args ) = json_decode( $query, true );
		$id                 = (int) end( $args );
		foreach ( $GLOBALS['opds']['works'] as $work ) {
			if ( 'wp_items' === $args[0] && (int) $work['row']->id === $id ) {
				return clone $work['row'];
			}
			foreach ( $work['data']['versions'] as $version ) {
				if ( 'wp_item_versions' === $args[0] && $version['id'] === $id ) {
					return (object) ( $version + array( 'item_id' => (int) $work['row']->id ) );
				}
			}
		}
		unset( $sql );
		return null;
	}
}
$GLOBALS['wpdb'] = new OPDS_Test_DB();

$opds_root = dirname( __DIR__ ) . '/free-library/includes/';
require_once $opds_root . 'core/class-free-library-lms-projection-classifier.php';
require_once $opds_root . 'core/class-free-library-version-withdrawal.php';
require_once $opds_root . 'core/class-free-library-document-files.php';
require_once $opds_root . 'core/class-free-library-bibliographic-identifiers.php';
require_once $opds_root . 'core/class-free-library-router.php';
require_once $opds_root . 'services/class-free-library-download-read-context.php';
require_once $opds_root . 'services/class-free-library-local-storage.php';
require_once $opds_root . 'services/class-free-library-opds-xml.php';
require_once $opds_root . 'services/class-free-library-opds-groups.php';
require_once $opds_root . 'services/class-free-library-opds-cover.php';
require_once $opds_root . 'services/class-free-library-opds-feed.php';
require_once $opds_root . 'services/class-free-library-opds.php';

function opds_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "OPDS feed: {$message}\n" );
		exit( 1 );
	}
}

function opds_version( int $id, array $change = array() ): array {
	return $change + array(
		'id'                => $id,
		'version_role'      => 'main',
		'source_type'       => 'local_file',
		'source_value'      => 'items/' . $id,
		'readiness_status'  => 'ready',
		'file_type'         => 'pdf',
		'original_filename' => 'stored.pdf',
		'language_code'     => 'en',
		'language_label'    => 'English',
		'variant_label'     => '',
	);
}

function opds_work( int $id, string $title, array $data = array(), array $row = array(), ?array $versions = null ): array {
	return array(
		'row'  => (object) ( $row + array(
			'id'            => $id,
			'status'        => 'publish',
			'access_level'  => 'public',
			'lms_mode'      => 0,
			'extra_data'    => '',
			'date_created'  => '2026-03-01 10:00:00',
			'date_modified' => '2026-04-01 10:00:00',
			'date_display'  => '1999',
			'date_start'    => null,
		) ),
		'data' => $data + array(
			'id'            => $id,
			'title'         => $title,
			'language_code' => 'en',
			'permalink'     => 'https://example.test/library/item/w' . $id . '/',
			'versions'      => $versions ?? array( opds_version( $id * 10 ) ),
		),
	);
}

$GLOBALS['opds']['works'] = array(
	opds_work(
		1,
		"Fish & <Chips> \x01\x0B 🐟",
		array(
			'authors_full' => array(
				array(
					'display_name' => 'Ada & Co',
					'role'         => 'author',
				),
				array(
					'display_name' => 'The Society',
					'role'         => 'corporate_author',
				),
				array(
					'display_name' => 'Ed Itor',
					'role'         => 'editor',
				),
			),
			'description'  => '<p>First &amp; second.</p><p>' . str_repeat( 'x', 1200 ) . '</p>',
			'publisher'    => 'Press',
			'identifier_1' => '978-0-306-40615-7',
			'identifier_2' => 'doi:10.1000/ABC.1',
			'tags'         => 'rights,peace',
		),
		array(),
		array(
			opds_version( 10 ),
			opds_version(
				11,
				array(
					'version_role'   => 'translated_document',
					'language_code'  => 'pl',
					'language_label' => 'Polish',
				)
			),
			opds_version( 12, array( 'source_type' => 'url' ) ),
			opds_version( 13, array( 'superseded_by' => 10 ) ),
		)
	),
	opds_work( 2, 'Dropped', array(), array( 'no_download' => true ) ),
	opds_work( 3, 'Chapter one', array( 'parent_title' => 'The Whole &amp; All' ) ),
	opds_work( 4, 'Members', array(), array( 'access_level' => 'members_only' ) ),
	opds_work(
		5,
		'Course reader',
		array(),
		array(
			'lms_mode'   => 1,
			'extra_data' => '{"lms_course_id":8,"lms_sync_mode":"owned"}',
		)
	),
	opds_work( 6, 'Elsewhere', array(), array(), array( opds_version( 60, array( 'source_type' => 'url' ) ) ) ),
	opds_work( 7, 'Draft', array(), array( 'status' => 'draft' ) ),
);
// The read service never lists a draft; only its file is asked for below.
$draft = array_pop( $GLOBALS['opds']['works'] );

function opds_get( string $path, array $request = array(), string $method = 'GET' ): ?array {
	return ( new Free_Library_OPDS() )->respond(
		'https://example.test/library/opds/',
		$path,
		$method,
		$request + array(
			'q'             => '',
			'page'          => '1',
			'if_none_match' => '',
		)
	);
}

function opds_member(): void {
	$GLOBALS['opds']['user']  = 0;
	$GLOBALS['opds']['basic'] = array(
		'login'    => 'member',
		'password' => 'SEC-RET',
	);
}

function opds_xml( ?array $response ): DOMXPath {
	opds_assert( null !== $response && 200 === $response['status'], 'a document is served' );
	$document = new DOMDocument();
	opds_assert( $document->loadXML( $response['body'] ), 'the document parses' );
	$xpath = new DOMXPath( $document );
	$xpath->registerNamespace( 'a', 'http://www.w3.org/2005/Atom' );
	$xpath->registerNamespace( 'dc', 'http://purl.org/dc/terms/' );
	$xpath->registerNamespace( 's', 'http://a9.com/-/spec/opensearch/1.1/' );
	return $xpath;
}

/** @return list<string> */
function opds_values( DOMXPath $xpath, string $query ): array {
	return array_values( array_map( static fn( $node ) => $node->nodeValue, iterator_to_array( $xpath->query( $query ) ) ) );
}

$base = 'https://example.test/library/opds/';

if ( ! empty( $GLOBALS['opds_fixture_only'] ) ) {
	return;
}

// The rewrite rule.
$rule = '#' . Free_Library_Router::opds_rule( 'library' ) . '#';
foreach ( array( 'library/opds', 'library/opds/', 'library/opds/file/12/a.epub', 'library/opds/public/new' ) as $path ) {
	opds_assert( 1 === preg_match( $rule, $path ), "the rule matches {$path}" );
}
opds_assert( 0 === preg_match( $rule, 'library/opdsx' ) && 0 === preg_match( $rule, 'a/library/opds' ), 'the rule leaves other paths alone' );

// Off.
$GLOBALS['opds']['enabled'] = false;
opds_assert( null === opds_get( '' ) && null === opds_get( 'public' ) && null === opds_get( 'auth.json' ), 'switched off, there is nothing here' );
$GLOBALS['opds']['enabled'] = true;

// Sign-in: an administrator's cookie made them current, but sent no password.
$GLOBALS['opds']['user'] = 1;
$response                = opds_get( '' );
opds_assert( 401 === $response['status'], 'a session without a password is refused' );
opds_assert( 'Basic realm="Reading &  Writing  Room", charset="UTF-8"' === $response['headers']['WWW-Authenticate'], 'the challenge names the site' );
opds_assert( str_contains( $response['headers']['Link'], '<' . $base . 'auth.json>; rel="http://opds-spec.org/auth/document"' ), 'the document is linked' );
$document = json_decode( $response['body'], true );
opds_assert( 'http://opds-spec.org/auth/basic' === $document['authentication'][0]['type'] && $document['id'] === $base . 'auth.json', 'the body is the authentication document' );
$response = opds_get( 'auth.json' );
opds_assert( 200 === $response['status'] && str_starts_with( $response['headers']['Content-Type'], 'application/opds-authentication+json' ), 'the document needs no password' );

$GLOBALS['opds']['basic'] = array(
	'login'    => 'member',
	'password' => 'wrong',
);
opds_assert( 401 === opds_get( 'new' )['status'], 'a wrong password is refused' );
foreach ( array(
	'former' => 403,
	'eager'  => 429,
) as $login => $status ) {
	$GLOBALS['opds']['basic'] = array(
		'login'    => $login,
		'password' => 'secret',
	);
	$response                 = opds_get( 'new' );
	opds_assert( $status === $response['status'], "{$login} gets {$status}" );
	opds_assert( 429 !== $status || '120' === $response['headers']['Retry-After'], 'the wait is named' );
}
opds_assert( array() === $GLOBALS['opds']['queries'], 'nothing was read for anyone refused' );
opds_member();
$response = opds_get( '', array(), 'POST' );
opds_assert( 405 === $response['status'] && 'GET, HEAD' === $response['headers']['Allow'], 'only GET and HEAD' );

// Navigation feed.
$response = opds_get( '' );
opds_assert( 2 === $GLOBALS['opds']['user'] && 2 === $GLOBALS['opds']['locale'], 'the request runs as the password owner in their language' );
opds_assert( 'noindex' === $response['headers']['X-Robots-Tag'] && 'Authorization' === $response['headers']['Vary'] && 'private, no-cache' === $response['headers']['Cache-Control'], 'member headers' );
opds_assert( str_contains( $response['headers']['Content-Type'], 'kind=navigation' ), 'navigation type' );
$xpath = opds_xml( $response );
opds_assert( array( 'New', 'All titles' ) === opds_values( $xpath, '/a:feed/a:entry/a:title' ), 'only the lists that hold something' );
opds_assert( array( $base . 'new', $base . 'all' ) === opds_values( $xpath, '/a:feed/a:entry/a:link[contains(@type,"kind=acquisition")]/@href' ), 'lists are linked' );
opds_assert( array( 'The latest additions', 'Everything, from A to Z' ) === opds_values( $xpath, '/a:feed/a:entry/a:content' ), 'each list says what it is' );
opds_assert( array( $base ) === opds_values( $xpath, '/a:feed/a:link[@rel="self"]/@href' ) && array( $base ) === opds_values( $xpath, '/a:feed/a:link[@rel="start"]/@href' ), 'self and start' );
opds_assert( array( $base . 'search.xml' ) === opds_values( $xpath, '/a:feed/a:link[@rel="search"]/@href' ), 'search' );

$xpath = opds_xml( opds_get( 'search.xml' ) );
opds_assert( array( $base . 'search?q={searchTerms}' ) === opds_values( $xpath, '/s:OpenSearchDescription/s:Url[contains(@type,"kind=acquisition")]/@template' ), 'search template' );

// Acquisition feed.
$GLOBALS['opds']['pages']   = 3;
$GLOBALS['opds']['queries'] = array();
$response                   = opds_get( 'new', array( 'page' => '2' ) );
$query                      = $GLOBALS['opds']['queries'][0];
opds_assert( 30 === $query['per_page'] && 2 === $query['page'] && 'date_created' === $query['orderby'] && 'desc' === $query['order'] && 2 === $query['user'], 'newest first, thirty a page, read as the member' );
$xpath = opds_xml( $response );
foreach ( array(
	'self'     => $base . 'new?page=2',
	'start'    => $base,
	'up'       => $base,
	'first'    => $base . 'new',
	'previous' => $base . 'new',
	'next'     => $base . 'new?page=3',
	'search'   => $base . 'search.xml',
) as $rel => $href ) {
	opds_assert( array( $href ) === opds_values( $xpath, '/a:feed/a:link[@rel="' . $rel . '"]/@href' ), "paging link {$rel}" );
}
$titles = opds_values( $xpath, '/a:feed/a:entry/a:title' );
opds_assert( 3 === count( $titles ) && ! in_array( 'Dropped', $titles, true ), 'a work without a file is dropped and the next link stays' );
opds_assert( "Fish & <Chips>  🐟" === $titles[0], 'markup, control characters and emoji survive or go' );
opds_assert( 'The Whole & All: Chapter one' === $titles[1], 'a part is named after the whole' );
opds_assert( 'Members' === $titles[2], 'a member sees a members-only work' );
opds_assert( ! in_array( 'Course reader', $titles, true ) && ! in_array( 'Elsewhere', $titles, true ), 'no course work and no outside link' );

$entry = '/a:feed/a:entry[1]/';
opds_assert( array( 'tag:example.test,2026:item:1' ) === opds_values( $xpath, $entry . 'a:id' ), 'entry id' );
opds_assert( array( 'Ada & Co', 'The Society' ) === opds_values( $xpath, $entry . 'a:author/a:name' ), 'authors' );
opds_assert( array( 'en' ) === opds_values( $xpath, $entry . 'dc:language' ) && array( '1999' ) === opds_values( $xpath, $entry . 'dc:issued' ) && array( 'Press' ) === opds_values( $xpath, $entry . 'dc:publisher' ), 'details' );
opds_assert( array( 'urn:isbn:9780306406157', 'urn:doi:10.1000/abc.1' ) === opds_values( $xpath, $entry . 'dc:identifier' ), 'identifiers' );
opds_assert( array( 'rights', 'peace' ) === opds_values( $xpath, $entry . 'a:category/@term' ), 'categories' );
$summary = opds_values( $xpath, $entry . 'a:summary' )[0];
opds_assert( str_starts_with( $summary, 'First & second. xxx' ) && 1000 === mb_strlen( $summary ), 'plain summary, at most 1,000 characters' );
opds_assert( array( '2026-04-01T10:00:00Z' ) === opds_values( $xpath, $entry . 'a:updated' ) && array( '2026-03-01T10:00:00Z' ) === opds_values( $xpath, $entry . 'a:published' ), 'dates' );
opds_assert( array( 'https://example.test/library/item/w1/' ) === opds_values( $xpath, $entry . 'a:link[@rel="alternate"]/@href' ), 'page on the site' );
$acquisition = $entry . 'a:link[@rel="http://opds-spec.org/acquisition"]';
opds_assert( array( 'PDF, English', 'PDF, Polish' ) === opds_values( $xpath, $acquisition . '/@title' ), 'one link for each language, none for outside or replaced files' );
opds_assert( array( $base . 'file/10/Fish-Chips-Ada-Co.pdf', $base . 'file/11/Fish-Chips-Ada-Co.pdf' ) === opds_values( $xpath, $acquisition . '/@href' ), 'file addresses end in the format' );
opds_assert( array( 'application/pdf', 'application/pdf' ) === opds_values( $xpath, $acquisition . '/@type' ), 'file type' );

// 304 and HEAD.
$again = opds_get(
	'new',
	array(
		'page'          => '2',
		'if_none_match' => 'W/' . $response['headers']['ETag'],
	)
);
opds_assert( 304 === $again['status'] && '' === $again['body'], 'an unchanged feed is not sent again' );
$head = opds_get( 'new', array( 'page' => '2' ), 'HEAD' );
opds_assert( 200 === $head['status'] && '' === $head['body'] && (string) strlen( $response['body'] ) === $head['headers']['Content-Length'], 'HEAD has the headers only' );

$GLOBALS['opds']['queries'] = array();
$xpath                      = opds_xml( opds_get( 'search', array( 'q' => 'fish & chips' ) ) );
opds_assert( 'fish & chips' === $GLOBALS['opds']['queries'][0]['search'], 'search words reach the catalogue' );
opds_assert( array( $base . 'search?q=fish%20%26%20chips&page=2' ) === opds_values( $xpath, '/a:feed/a:link[@rel="next"]/@href' ), 'search pages keep the words' );
$GLOBALS['opds']['queries'] = array();
opds_assert( 0 === opds_xml( opds_get( 'search' ) )->query( '//a:entry' )->length && array() === $GLOBALS['opds']['queries'], 'an empty search lists nothing' );
opds_assert( null === opds_get( 'series' ) && null === opds_get( 'authors/x' ) && null === opds_get( 'file/x/a.pdf' ), 'other addresses do not exist' );

// Public tree: always a visitor, whatever is sent.
opds_member();
$GLOBALS['opds']['user']  = 1;
$GLOBALS['opds']['basic'] = array(
	'login'    => 'member',
	'password' => 'wrong',
);
$response                 = opds_get( 'public/all' );
opds_assert( 0 === $GLOBALS['opds']['user'] && 'public, max-age=300' === $response['headers']['Cache-Control'], 'public feed: nobody, cacheable' );
$xpath = opds_xml( $response );
opds_assert( ! in_array( 'Members', opds_values( $xpath, '/a:feed/a:entry/a:title' ), true ), 'a members-only work is not public' );
opds_assert( array( $base . 'public/' ) === opds_values( $xpath, '/a:feed/a:link[@rel="start"]/@href' ), 'the public tree stays public' );
opds_assert( 200 === opds_get( 'public' )['status'] && null === opds_get( 'public/auth.json' ), 'public root, no sign-in document' );
$GLOBALS['opds']['options']['free_library_catalogue_visibility'] = 'members_only';
opds_assert( null === opds_get( 'public' ) && null === opds_get( 'public/file/10/a.pdf' ), 'no public tree for a members-only catalogue' );
$GLOBALS['opds']['options']['free_library_catalogue_visibility'] = 'public';

// Files.
$GLOBALS['opds']['works'][] = $draft;
opds_member();
$response = opds_get( 'file/10/anything.epub' );
opds_assert( array( array( 'GET', 10, 2 ) ) === $GLOBALS['opds']['sent'] && 299 === $response['status'], 'a file goes to the download controller as the member; only the id counts' );
opds_member();
opds_get( 'file/10/a.pdf', array(), 'HEAD' );
opds_assert( array( 'HEAD', 10, 2 ) === end( $GLOBALS['opds']['sent'] ), 'HEAD is passed on' );
$GLOBALS['opds']['sent'] = array();
foreach ( array(
	50  => 404, // A course's work.
	60  => 404, // An outside address.
	12  => 404,
	13  => 404, // Replaced.
	70  => 404, // A draft.
	999 => 404,
	20  => 403, // Seen, not downloadable.
) as $id => $status ) {
	opds_member();
	opds_assert( opds_get( "file/{$id}/a.pdf" )['status'] === $status, "file {$id} is refused with {$status}" );
}
opds_assert( 404 === opds_get( 'public/file/40/a.pdf' )['status'], 'a members-only file does not exist for a visitor' );
$GLOBALS['opds']['basic'] = null;
$GLOBALS['opds']['user']  = 1;
opds_assert( 401 === opds_get( 'file/10/a.pdf' )['status'], 'a session cookie does not open a file' );
opds_assert( array() === $GLOBALS['opds']['sent'], 'nothing refused was sent' );

// A grant that cannot be looked up is an error, not a shorter list.
opds_member();
opds_assert( 200 === opds_get( 'all' )['status'], 'the list is served' );
$GLOBALS['opds']['works'][0]['row']->unreadable = true;
opds_member();
opds_assert( 500 === opds_get( 'all' )['status'], 'a failed rights lookup is reported' );
unset( $GLOBALS['opds']['works'][0]['row']->unreadable );

echo "OPDS feed passed.\n";

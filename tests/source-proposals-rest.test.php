<?php
/**
 * Contract coverage for the REST routes of the review list.
 *
 * The routes run over the real stores, matcher and policy service, on the
 * database double.
 *
 * @package FreeLibrary
 */

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );
define( 'ARRAY_A', 'ARRAY_A' );

final class WP_Error {
	public function __construct( public string $code, public string $message = '', public array $data = array() ) {}
}
final class WP_REST_Server {
	const READABLE  = 'GET';
	const CREATABLE = 'POST';
}
class WP_REST_Controller {}
final class WP_REST_Response {
	public array $headers = array();
	public function __construct( public mixed $data = null, public int $status = 200 ) {}
	public function header( string $name, string $value ): void {
		$this->headers[ $name ] = $value;
	}
	public function get_status(): int {
		return $this->status;
	}
	public function get_data(): mixed {
		return $this->data;
	}
}
final class WP_REST_Request implements ArrayAccess {
	public function __construct( private string $route, private array $params ) {}
	public function get_route(): string {
		return $this->route;
	}
	public function get_param( string $key ): mixed {
		return $this->params[ $key ] ?? null;
	}
	public function offsetExists( mixed $offset ): bool {
		return isset( $this->params[ $offset ] );
	}
	public function offsetGet( mixed $offset ): mixed {
		return $this->params[ $offset ] ?? null;
	}
	public function offsetSet( mixed $offset, mixed $value ): void {}
	public function offsetUnset( mixed $offset ): void {}
}
final class Free_Library_REST_API {
	public static function instance(): self {
		return new self();
	}
	public function get_namespace(): string {
		return 'free-library/v1';
	}
}
final class Free_Library_Database {
	public static function instance(): self {
		return new self();
	}
	public function get_table_name( string $name ): string {
		return 'wp_free_library_' . $name;
	}
}

$GLOBALS['routes']  = array();
$GLOBALS['filters'] = array();
$GLOBALS['actor']   = 'signed_out';
const PROPOSALS_REST_ACTORS = array(
	'signed_out'     => array( 0, array() ),
	'reader'         => array( 5, array( 'read' ) ),
	'source_manager' => array( 6, array( 'free_library_manage_sources' ) ),
	'administrator'  => array( 7, array( 'manage_options' ) ),
);

function __( string $text, string $domain = '' ): string {
	return $text;
}
function register_rest_route( string $namespace, string $route, array $definitions ): void {
	$GLOBALS['routes'][ '/' . $namespace . $route ] = $definitions;
}
function add_filter( string $hook, callable $callback, int $priority = 10, int $args = 1 ): void {
	$GLOBALS['filters'][ $hook ] = $callback;
}
function apply_filters( string $hook, mixed $value ): mixed {
	return $value;
}
function get_current_user_id(): int {
	return PROPOSALS_REST_ACTORS[ $GLOBALS['actor'] ][0];
}
function is_user_logged_in(): bool {
	return get_current_user_id() > 0;
}
function current_user_can( string $capability ): bool {
	return in_array( $capability, PROPOSALS_REST_ACTORS[ $GLOBALS['actor'] ][1], true );
}
function user_can( int $user_id, string $capability ): bool {
	foreach ( PROPOSALS_REST_ACTORS as list( $id, $capabilities ) ) {
		if ( $id === $user_id ) {
			if ( PROPOSALS_REST_ACTORS['administrator'][0] === $user_id && in_array( $capability, array( 'edit_posts', 'edit_others_posts' ), true ) ) {
				return true;
			}
			return in_array( $capability, $capabilities, true );
		}
	}
	return false;
}
$GLOBALS['proposals_rest_options'] = array();
function get_option( string $name, mixed $fallback = false ): mixed {
	if ( 'free_library_page_id' === $name ) {
		return 12;
	}
	return array_key_exists( $name, $GLOBALS['proposals_rest_options'] ) ? $GLOBALS['proposals_rest_options'][ $name ] : $fallback;
}
function update_option( string $name, mixed $value, mixed $autoload = null ): bool {
	$GLOBALS['proposals_rest_options'][ $name ] = $value;
	return true;
}
function delete_option( string $name ): bool {
	unset( $GLOBALS['proposals_rest_options'][ $name ] );
	return true;
}
function get_permalink( int $page ): string {
	return 'https://example.test/library/';
}
function trailingslashit( string $url ): string {
	return rtrim( $url, '/' ) . '/';
}
function user_trailingslashit( string $url ): string {
	return $url;
}
function free_library_get_item_public_url( object $item ): string {
	return 'https://example.test/item/' . $item->slug;
}

require_once __DIR__ . '/fixtures/source-service-fakes.php';
require_once __DIR__ . '/fixtures/source-store-fake-wpdb.php';
require_once __DIR__ . '/fixtures/source-proposal-world.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-membership-adapter.php';
require_once dirname( __DIR__ ) . '/free-library/includes/free-library-permissions.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-policy-service.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-source-review-store.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-catalogue-work-matcher.php';
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-source-checks.php';
require_once dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-source-checks-controller.php';
require_once dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-source-proposals-controller.php';
require_once dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-source-links-controller.php';

function proposal_store_same( mixed $expected, mixed $actual, string $message ): void {
	if ( $expected !== $actual ) {
		fwrite( STDERR, "FAIL: {$message} (expected " . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ")\n" );
		exit( 1 );
	}
}

$world = new Proposal_Store_World();
$db    = $world->db;
foreach ( array( 'slug TEXT', 'visibility TEXT', 'author_id INTEGER', 'access_level TEXT', 'sharing_token TEXT' ) as $column ) {
	$db->exec( "ALTER TABLE wp_free_library_items ADD COLUMN {$column}" );
}
$db->exec( "INSERT INTO wp_free_library_items (id, title, identifier_1, identifier_2, slug, visibility, author_id, access_level, sharing_token) VALUES (8801, 'Secret Diary', '9780306406157', NULL, 'secret-diary-slug', 'private', 99, 'default', '')" );
$db->exec( "INSERT INTO wp_free_library_items (id, title, identifier_1, identifier_2, slug, visibility, author_id, access_level, sharing_token) VALUES (8802, 'Open Book', NULL, NULL, 'open-book', 'public', 99, 'default', '')" );
$db->exec( "UPDATE wp_free_library_items SET status = 'publish'" );
$db->exec( "INSERT INTO wp_free_library_authors VALUES (1, 'Vera Hidden')" );
$db->exec( "INSERT INTO wp_free_library_item_author_relationships (item_id, author_id, display_name) VALUES (8801, 1, '')" );
$GLOBALS['wpdb'] = new class( $db ) {
	public string $prefix     = 'wp_';
	public string $last_error = '';
	public function __construct( private Source_Store_Fake_WPDB $db ) {}
	public function prepare( string $query, mixed ...$args ): mixed {
		return $this->db->prepare( $query, ...$args );
	}
	public function get_row( string $query ): ?object {
		$row = $this->db->get_row( $query );
		return $row ? (object) $row : null;
	}
	public function get_results( string $query ): array {
		return array();
	}
};

$metadata = static fn( string $title, array $more = array() ): array => array(
	'metadata' => $more + array(
		'title'   => $title,
		'authors' => array( array( 'name' => 'Vera Hidden' ) ),
		'origins' => array(
			'title'   => 'epub',
			'authors' => 'epub',
		),
	),
);
$world->file( 1, 'books/one.epub', $metadata( 'Scanned Notes', array( 'authors' => array( array( 'name' => 'Ann Scanner' ) ), 'isbn' => array( '9780306406157' ), 'origins' => array( 'title' => 'epub', 'authors' => 'epub', 'isbn' => 'epub' ) ) ) );
$world->file( 2, 'books/two.epub', $metadata( 'Open Book', array( 'contributors' => array( array( 'name' => 'Tom Turner', 'role' => 'translator' ) ), 'tags' => array( 'Peace' ), 'origins' => array( 'title' => 'epub', 'authors' => 'epub', 'contributors' => 'epub', 'tags' => 'opf' ) ) ) );
$world->file( 3, 'books/three.pdf', array( 'hash' => 'twin' ) );
$world->file( 4, 'other/four.pdf', array( 'hash' => 'twin' ) );
$world->file( 5, 'other/five.epub', $metadata( 'Pair' ) );
$world->file( 6, 'other/six.pdf', $metadata( 'Couple' ) );
$matcher = new Free_Library_Catalogue_Work_Matcher( $db, 'wp_' );
foreach ( array( 'books', 'other' ) as $folder ) {
	$loaded  = $world->load( $folder );
	$works   = Free_Library_Source_Work_Grouper::group( $loaded['files'], $loaded['fixed_groups'], $loaded['linked_items'] );
	$files   = array_column( $loaded['files'], null, 'object_uuid' );
	$found   = $matcher->match( $works );
	$payload = array_map( static fn( array $work, array $matches ): array => Free_Library_Source_Work_Payload::build( $loaded['folder'], $files, $work, $matches ), $works, $found );
	proposal_store_same( 'ok', $world->save_works( $loaded, $payload, $folder )['state'], "{$folder} is saved" );
}

$report   = array( 'verified' => true, 'phase' => 'verify', 'schema_version' => 14, 'target_schema_version' => 14, 'status' => 'verified', 'phase_state' => 'verified', 'schema_state' => 'ready', 'marker_state' => 'valid', 'marker_status' => 'ready', 'marker_schema_version' => 14, 'writes' => array( 'tables' => array(), 'options' => array() ), 'errors' => array() );
$verify   = static fn(): array => $report;
$registry = new Source_Fake_Registry();
foreach ( array( '11111111-1111-4111-8111-111111111111' => 'Books', '22222222-2222-4222-8222-222222222222' => 'Music' ) as $source_id => $label ) {
	$registry->sources[ $source_id ] = array(
		'source'        => array( 'source_id' => $source_id, 'source_type' => 'other', 'label' => $label, 'enabled' => true, 'configuration_generation' => 1, 'readiness' => array() ),
		'configuration' => array( 'mount_alias' => 'library' ),
		'revision'      => 1,
	);
}
$ready   = true;
$jobs    = new Source_Fake_Job_Store();
$service = new Free_Library_Source_Service(
	array(
		'job_store'       => $jobs,
		'wake'            => static function (): void {},
		'roots_reader'    => new Free_Library_Source_Roots_Reader( array(), array( 'abspath' => ABSPATH ) ),
		'source_registry' => $registry,
		'schema_verify'   => static function () use ( &$ready ): array {
			return array( 'verified' => $ready );
		},
		'schema_preflight' => static fn(): array => array( 'status' => 'not_applied' ),
	)
);
// Stands in for the lookups when rows are put together: it gives every work a publisher.
$enricher = new class() {
	public array $asked = array();
	public function enrich( int $source_id, array $works ): array {
		$this->asked[] = array( $source_id, count( $works ) );
		foreach ( $works as $index => $work ) {
			$works[ $index ]['fields']['publisher']  = 'Looked Up Press';
			$works[ $index ]['origins']['publisher'] = 'lookup';
			$works[ $index ]['fields']['language']   = 'fr';
			$works[ $index ]['origins']['language']  = 'lookup';
		}
		return $works;
	}
};
$review_store = null;
$checks       = null;
( new Free_Library_REST_Source_Proposals_Controller(
	array(
		'lookup_store'   => $enricher,
		'service'        => $service,
		'review_store'   => $review_store = new Free_Library_Source_Review_Store(
			$db,
			'wp_',
			$verify,
			null,
			null,
			null,
			null,
			null,
			static function ( int $actor, int $item_id ) use ( $db ): bool {
				$db->exec( "UPDATE wp_free_library_items SET status = 'publish' WHERE id = {$item_id}" );
				return true;
			}
		),
		'proposal_store' => new Free_Library_Source_Proposal_Store( $db, 'wp_', $verify ),
		'matcher'        => $matcher,
		'checks'         => $checks = new Free_Library_Source_Checks( $db, 'wp_', $verify, $review_store, static fn( array $ids ): array => $service->places( $ids ), static fn(): string => 'Ann', static fn(): bool => true ),
	)
) )->register_routes();
$proposals_private = $GLOBALS['filters']['rest_post_dispatch'];

/** Dispatch one request as WordPress does, refusals included. */
$answers = array();
$call    = static function ( string $actor, string $method, string $path, array $params = array() ) use ( &$answers ): WP_REST_Response {
	$GLOBALS['actor'] = $actor;
	$route            = '/free-library/v1' . $path;
	foreach ( $GLOBALS['routes'] as $pattern => $definitions ) {
		$definitions = array_values( array_filter( $definitions, static fn( array $definition ): bool => $definition['methods'] === $method ) );
		if ( 1 !== preg_match( '~^' . $pattern . '$~', $route, $matches ) || ! $definitions ) {
			continue;
		}
		$request = new WP_REST_Request( $route, $params + array_filter( $matches, 'is_string', ARRAY_FILTER_USE_KEY ) );
		$result  = $definitions[0]['permission_callback']( $request );
		if ( true === $result ) {
			$result = $definitions[0]['callback']( $request );
		}
		if ( $result instanceof WP_Error ) {
			$result = new WP_REST_Response( array( 'code' => $result->code, 'message' => $result->message ), $result->data['status'] );
		}
		$response = $GLOBALS['filters']['rest_post_dispatch']( $result, null, $request );
		proposal_store_same( 'private, no-store', $response->headers['Cache-Control'] ?? null, "private: {$method} {$path}" );
		$answers[ $actor ][] = $response->data;
		return $response;
	}
	proposal_store_same( true, false, "no route: {$method} {$path}" );
};

$unknown = '123e4567-e89b-42d3-a456-999999999999';
foreach ( array( array( 'GET', '/source-proposals' ), array( 'POST', '/source-proposals/decide' ), array( 'POST', '/source-proposals/merge' ), array( 'POST', "/source-proposals/{$unknown}" ), array( 'POST', "/source-proposals/{$unknown}/split" ), array( 'GET', "/source-proposals/{$unknown}/cover" ), array( 'GET', "/source-proposals/{$unknown}/pages/1" ) ) as list( $method, $path ) ) {
	proposal_store_same( 401, $call( 'signed_out', $method, $path )->status, "signed out: {$method} {$path}" );
	proposal_store_same( 403, $call( 'reader', $method, $path )->status, "a reader: {$method} {$path}" );
}
proposal_store_same( 7, count( $GLOBALS['routes'] ), 'seven route templates' );

// Below the controller, the plugin's own rule decides who may change a proposal.
$direct = static function ( int $actor ) use ( $db, $verify, $unknown, $matcher ): array {
	$review = new Free_Library_Source_Review_Store( $db, 'wp_', $verify );
	$rows   = array( array( 'proposal_id' => $unknown, 'revision' => 1 ) );
	return array(
		$review->decide( array( 'schema_version' => 1, 'action' => 'skip', 'actor' => $actor, 'rows' => $rows ) )['reason_code'],
		$review->edit( array( 'schema_version' => 1, 'proposal_id' => $unknown, 'revision' => 1, 'edits' => array( 'title' => 'x' ), 'actor' => $actor ) )['reason_code'],
		( new Free_Library_Source_Proposal_Store( $db, 'wp_', $verify ) )->arrange( array( 'schema_version' => 1, 'action' => 'split', 'actor' => $actor, 'rows' => $rows ), $matcher )['reason_code'],
	);
};
$report  = array( 'verified' => true, 'phase' => 'verify', 'schema_version' => 14, 'target_schema_version' => 14, 'status' => 'verified', 'phase_state' => 'verified', 'schema_state' => 'ready', 'marker_state' => 'valid', 'marker_status' => 'ready', 'marker_schema_version' => 14, 'writes' => array( 'tables' => array(), 'options' => array() ), 'errors' => array() );
proposal_store_same( array( 'forbidden', 'forbidden', 'forbidden' ), $direct( 5 ), 'a reader is refused below the controller' );
proposal_store_same( array( 'accepted', 'not_found', 'not_found' ), $direct( 6 ), 'a source manager is not' );

$ready = false;
proposal_store_same( 'source_not_ready', $call( 'source_manager', 'GET', '/source-proposals' )->data['code'], 'nothing without tables' );
$ready = true;

$by_title = static function ( array $rows ): array {
	return array_column( $rows, null, 'title' );
};
$answers  = array();
$page     = $call( 'source_manager', 'GET', '/source-proposals', array( 'filter' => 'all_open', 'source' => '' ) );
proposal_store_same( 200, $page->status, 'the list is read' );
proposal_store_same( array( 'total', 'rows', 'counts', 'adding', 'up_to_id' ), array_keys( $page->data ), 'its shape' );
proposal_store_same( 0, $page->data['counts']['other_format'], 'the counts name works in another format' );
proposal_store_same( 0, $call( 'source_manager', 'GET', '/source-proposals', array( 'filter' => 'other_format' ) )->data['total'], 'the filter for works in another format is accepted' );
$rows = $by_title( $page->data['rows'] );
proposal_store_same( array( 'id', 'revision', 'state', 'kind', 'source', 'folder', 'title', 'title_from_file_name', 'file_title', 'authors', 'contributors', 'tags', 'published', 'language', 'isbn', 'doi', 'item_type', 'publisher', 'series', 'series_index', 'container', 'volume', 'issue', 'pages', 'edition', 'place', 'imported', 'edited', 'checked', 'looked_up', 'files', 'cover', 'matches', 'version_of', 'copy_of', 'needs_check', 'ignored', 'draft', 'returned' ), array_keys( $rows['Scanned Notes'] ), 'the shape of a row' );
proposal_store_same( array( array( 'hidden' => true, 'reason' => 'isbn' ) ), $rows['Scanned Notes']['matches'], 'an item the person may not see is only hidden' );
proposal_store_same( array( array( 'item_id' => 8802, 'title' => 'Open Book', 'url' => 'https://example.test/item/open-book', 'reason' => 'title' ) ), $rows['Open Book']['matches'], 'an item the person may see is named' );
proposal_store_same( array( 'id' => '11111111-1111-4111-8111-111111111111', 'label' => 'Books' ), $rows['Open Book']['source'], 'the source' );
proposal_store_same( array( array( 'name' => 'two.epub', 'format' => 'epub', 'size_bytes' => 100, 'problem' => null, 'seconds' => null ) ), $rows['Open Book']['files'], 'the files' );
proposal_store_same( array( array( array( 'name' => 'Tom Turner', 'role' => 'translator' ) ), array( 'Peace' ) ), array( $rows['Open Book']['contributors'], $rows['Open Book']['tags'] ), 'contributors and tags reach the screen' );
proposal_store_same( array( array(), array() ), array( $rows['Scanned Notes']['contributors'], $rows['Scanned Notes']['tags'] ), 'and are empty lists without any' );
$copies = array_values( array_filter( $page->data['rows'], static fn( array $row ): bool => 'duplicate_file' === $row['kind'] ) );
proposal_store_same( array( 'name' => 'three.pdf', 'folder' => 'books' ), $copies[0]['copy_of'], 'a copy names its original' );
$books = '11111111-1111-4111-8111-111111111111';
$registry->sources[ $books ]['configuration'] = array( 'folder' => 'books', 'mount_alias' => 'library' );
$within = $call( 'source_manager', 'GET', '/source-proposals', array( 'filter' => 'all_open', 'source' => $books ) )->data['rows'];
proposal_store_same( array( '', 'other' ), array( $by_title( $within )['Open Book']['folder'], ( array_values( array_filter( $within, static fn( array $row ): bool => 'other' === $row['folder'] ) )[0] ?? array() )['folder'] ?? null ), 'a folder is named within the one the source reads' );
proposal_store_same( array( 'name' => 'three.pdf', 'folder' => '' ), array_values( array_filter( $within, static fn( array $row ): bool => 'duplicate_file' === $row['kind'] ) )[0]['copy_of'], 'and so is that of an original' );
$registry->sources[ $books ]['configuration'] = array();
$unread = $call( 'source_manager', 'GET', '/source-proposals', array( 'filter' => 'all_open', 'source' => $books ) )->data['rows'];
proposal_store_same( array( null ), array_values( array_unique( array_column( $unread, 'folder' ) ) ), 'a folder is not named while the settings of its source cannot be read' );
$registry->sources[ $books ]['configuration'] = array( 'mount_alias' => 'library' );
$json = (string) json_encode( $answers );
foreach ( array( 'Secret Diary', '8801', 'secret-diary-slug', 'object_uuid', '00000000-0000-4000-8000', 'full_hash', 'twin', 'payload' ) as $never ) {
	// A number may stand within a random name.
	proposal_store_same( 0, preg_match( '/(?<![0-9a-f])' . preg_quote( $never, '/' ) . '(?![0-9a-f])/', $json ), "no answer carries {$never}" );
}

// An edit answers with the row, matched again as it now reads.
$secret = $rows['Scanned Notes'];
$edited = $call( 'source_manager', 'POST', "/source-proposals/{$secret['id']}", array( 'revision' => $secret['revision'], 'edits' => array( 'title' => 'Open Book', 'authors' => array() ) ) );
proposal_store_same( array( 'rows' ), array_keys( $edited->data ), 'an edit answers with rows' );
$row = $edited->data['rows'][0];
proposal_store_same( array( 200, 'Open Book', array(), array( 'authors', 'title' ), 8802 ), array( $edited->status, $row['title'], $row['authors'], $row['edited'], $row['matches'][1]['item_id'] ?? null ), 'an edited row' );
proposal_store_same( array( 'known_work', 'known_work' ), array( $secret['kind'], $row['kind'] ), 'the match found at the scan makes it known' );
$db->exec( "UPDATE wp_free_library_items SET identifier_1 = NULL WHERE id = 8801" );
proposal_store_same( 'known_work', $by_title( $call( 'source_manager', 'GET', '/source-proposals', array( 'filter' => 'in_library' ) )->data['rows'] )['Open Book']['kind'], 'a read does not change the kind' );
$db->exec( "UPDATE wp_free_library_items SET identifier_1 = '9780306406157' WHERE id = 8801" );
proposal_store_same( 409, $call( 'source_manager', 'POST', "/source-proposals/{$secret['id']}", array( 'revision' => $secret['revision'], 'edits' => array( 'title' => 'Late' ) ) )->status, 'an old revision' );
proposal_store_same( 400, $call( 'source_manager', 'POST', "/source-proposals/{$secret['id']}", array( 'revision' => $row['revision'], 'edits' => array( 'isbn' => '123' ) ) )->status, 'a wrong ISBN' );
$none = $call( 'source_manager', 'POST', "/source-proposals/{$secret['id']}", array( 'revision' => $row['revision'], 'edits' => array( 'isbn' => '', 'item_type' => '' ) ) )->data['rows'][0];
proposal_store_same( array( null, null, array( 8802 ) ), array( $none['isbn'], $none['item_type'], array_column( $none['matches'], 'item_id' ) ), 'saying there is no ISBN ends the match by it' );
proposal_store_same( 404, $call( 'source_manager', 'POST', "/source-proposals/{$unknown}", array( 'revision' => 1, 'edits' => array( 'title' => 'x' ) ) )->status, 'an unknown row' );
$db->exec( 'ALTER TABLE wp_free_library_items RENAME TO out_of_reach' );
$saved = $call( 'source_manager', 'POST', "/source-proposals/{$secret['id']}", array( 'revision' => $none['revision'], 'edits' => array( 'published' => '1999' ) ) );
$db->exec( 'ALTER TABLE out_of_reach RENAME TO wp_free_library_items' );
proposal_store_same( array( 503, 'source_saved_not_read' ), array( $saved->status, $saved->data['code'] ?? null ), 'an edit that was saved and could not be read again says so' );
++$none['revision'];

// Who may see the item sees it.
$call( 'source_manager', 'POST', "/source-proposals/{$secret['id']}", array( 'revision' => $none['revision'], 'edits' => array( 'title' => null, 'authors' => null, 'isbn' => null, 'item_type' => null ) ) );
$seen = $by_title( $call( 'administrator', 'GET', '/source-proposals', array( 'filter' => 'all_open' ) )->data['rows'] );
proposal_store_same( 8801, $seen['Scanned Notes']['matches'][0]['item_id'], 'an editor sees the private item' );

// Deciding, by rows and by filter.
$open    = $rows['Open Book'];
$decided = $call( 'source_manager', 'POST', '/source-proposals/decide', array( 'action' => 'ignore', 'rows' => array( array( 'id' => $open['id'], 'revision' => $open['revision'] ), array( 'id' => $unknown, 'revision' => 1 ) ) ) );
proposal_store_same( array( 'done' => 1, 'changed' => array( array( 'id' => $unknown ) ), 'changed_count' => 1, 'more' => false, 'waiting' => 0 ), $decided->data, 'decide by rows' );
$skipped = $call( 'source_manager', 'GET', '/source-proposals', array( 'filter' => 'skipped' ) );
proposal_store_same( array( 'deferred', true ), array( $skipped->data['rows'][0]['state'], $skipped->data['rows'][0]['ignored'] ), 'an ignored row says so' );
$all = $call( 'source_manager', 'POST', '/source-proposals/decide', array( 'action' => 'restore', 'all' => array( 'source' => '', 'filter' => 'skipped', 'search' => 'open', 'up_to_id' => $skipped->data['up_to_id'] ) ) );
proposal_store_same( 1, $all->data['done'], 'decide by filter' );
foreach ( array( array( 'action' => 'skip' ), array( 'action' => 'skip', 'all' => 'x' ), array( 'action' => 'skip', 'rows' => 'x' ), array( 'action' => 'skip', 'rows' => array( 1 ) ), array( 'action' => 'skip', 'all' => array( 'source_id' => $unknown, 'filter' => 'to_review', 'search' => '', 'up_to_id' => $skipped->data['up_to_id'] ) ) ) as $bad ) {
	proposal_store_same( 400, $call( 'source_manager', 'POST', '/source-proposals/decide', $bad )->status, 'refused: ' . json_encode( $bad ) );
}
foreach ( array( array( 'page' => '0' ), array( 'per_page' => '101' ), array( 'filter' => 'none' ), array( 'search' => array( 'x' ) ) ) as $bad ) {
	proposal_store_same( 400, $call( 'source_manager', 'GET', '/source-proposals', $bad )->status, 'refused: ' . json_encode( $bad ) );
}

// Putting together and separating.
$rows   = $by_title( $call( 'source_manager', 'GET', '/source-proposals', array( 'filter' => 'all_open', 'per_page' => '100' ) )->data['rows'] );
$ref    = static fn( array $row ): array => array( 'id' => $row['id'], 'revision' => $row['revision'] );
$merged = $call( 'source_manager', 'POST', '/source-proposals/merge', array( 'rows' => array( $ref( $rows['Pair'] ), $ref( $rows['Couple'] ) ) ) );
proposal_store_same( array( 200, 1 ), array( $merged->status, count( $merged->data['rows'] ) ), 'merge answers with the row that remains' );
$whole = $merged->data['rows'][0];
proposal_store_same( 2, count( $whole['files'] ), 'with both files' );
proposal_store_same( array( array( array( 1, 1 ) ), 'Looked Up Press', array( 'language', 'publisher' ) ), array( $enricher->asked, $whole['publisher'], array_values( array_intersect( array( 'language', 'publisher' ), $whole['looked_up'] ) ) ), 'what is put together takes the lookups, and the row says which values came from them' );
$own = $call( 'source_manager', 'POST', "/source-proposals/{$whole['id']}", array( 'revision' => $whole['revision'], 'edits' => array( 'language' => 'de' ) ) )->data['rows'][0];
proposal_store_same( array( 'de', array( 'publisher' ) ), array( $own['language'], $own['looked_up'] ), 'an edited value is no longer a looked-up one' );
$whole = $own;
$split = $call( 'source_manager', 'POST', "/source-proposals/{$whole['id']}/split", array( 'revision' => $whole['revision'] ) );
proposal_store_same( array( 200, 2 ), array( $split->status, count( $split->data['rows'] ) ), 'split answers with the rows' );
proposal_store_same( 409, $call( 'source_manager', 'POST', "/source-proposals/{$whole['id']}/split", array( 'revision' => $whole['revision'] ) )->status, 'an old split' );

// A version names its item, and a copy its original, by no more than the person may see.
$world->file( 20, 'v/book.epub', $metadata( 'Versioned' ) );
$world->file( 21, 'v/book.pdf', $metadata( 'Versioned' ) );
$world->file( 22, 'v/copy.pdf', array( 'hash' => 'held' ) );
$world->file( 23, 'v/more.pdf', array( 'hash' => 'far' ) );
$world->file( 24, 'w/held.pdf', array( 'hash' => 'held' ) );
$world->file( 9, 'elsewhere/far.pdf', array( 'hash' => 'far', 'source' => 2 ) );
$world->link( 20, 8801 );
$world->link( 24, 8802 );
$loaded = $world->load( 'v' );
$works  = Free_Library_Source_Work_Grouper::group( $loaded['files'], $loaded['fixed_groups'], $loaded['linked_items'] );
$files  = array_column( $loaded['files'], null, 'object_uuid' );
$world->save_works( $loaded, array_map( static fn( array $work ): array => Free_Library_Source_Work_Payload::build( $loaded['folder'], $files, $work, array() ), $works ), 'v' );
$of = static function ( string $actor ) use ( $call ): array {
	$found = array();
	foreach ( $call( $actor, 'GET', '/source-proposals', array( 'filter' => 'all_open', 'search' => 'v' ) )->data['rows'] as $row ) {
		$found[ $row['files'][0]['name'] ] = array( $row['kind'], $row['version_of'], $row['copy_of'] );
	}
	return $found;
};
$found = $of( 'source_manager' );
proposal_store_same( array( 'new_version', array( 'hidden' => true ), null ), $found['book.pdf'], 'a version of an item that may not be seen' );
proposal_store_same( array( 'duplicate_file', null, array( 'item' => array( 'item_id' => 8802, 'title' => 'Open Book', 'url' => 'https://example.test/item/open-book' ) ) ), $found['copy.pdf'], 'a copy of what an item holds' );
proposal_store_same( array( 'duplicate_file', null, array( 'name' => 'far.pdf', 'folder' => 'elsewhere', 'source' => 'Music' ) ), $found['more.pdf'], 'a copy of another source\'s file' );
proposal_store_same( 8801, $of( 'administrator' )['book.pdf'][1]['item_id'], 'an editor sees the item of the version' );

// Accepting asks for the right to create items as well as to manage sources.
$listed = static function ( string $actor, string $filter = 'all_open' ) use ( $call, $by_title ): array {
	return $by_title( $call( $actor, 'GET', '/source-proposals', array( 'filter' => $filter, 'per_page' => '100' ) )->data['rows'] );
};
$open   = $listed( 'administrator' )['Open Book'];
$decide = static function ( string $actor, string $action, array $row, array $more = array() ) use ( $call, $ref ): WP_REST_Response {
	return $call( $actor, 'POST', '/source-proposals/decide', $more + array( 'action' => $action, 'rows' => array( $ref( $row ) ) ) );
};
$states = static fn(): array => array( $world->states(), $world->column( 'SELECT COUNT(*) FROM wp_free_library_source_apply_reservations' ), count( $jobs->enqueued ) );
$before = $states();
foreach ( array( 'accept', 'attach' ) as $action ) {
	$refused = $decide( 'source_manager', $action, $open, array( 'item_id' => 8802 ) );
	proposal_store_same( array( 403, 'source_cannot_create' ), array( $refused->status, $refused->data['code'] ), "{$action} without the right to create items" );
}
proposal_store_same( array( 403, 'source_cannot_edit' ), array( $decide( 'administrator', 'attach', $open, array( 'item_id' => 4040 ) )->status, $call( 'administrator', 'POST', '/source-proposals/decide', array( 'action' => 'attach', 'item_id' => '4040', 'rows' => array( $ref( $open ) ) ) )->data['code'] ), 'attaching to an item that may not be edited' );
proposal_store_same( 400, $decide( 'administrator', 'attach', $open )->status, 'attach without an item' );
proposal_store_same( $before, $states(), 'refusals change and queue nothing' );
proposal_store_same( array( null, null ), array( $open['draft'], $open['returned'] ), 'an open row has no draft' );

$accepted = $decide( 'administrator', 'accept', $open );
proposal_store_same( array( 200, 1 ), array( $accepted->status, $accepted->data['done'] ), 'accepted' );
proposal_store_same( array( 'done', 'changed', 'changed_count', 'more', 'waiting' ), array_keys( $accepted->data ), 'the answer is as for the other actions' );
proposal_store_same( array( 'source_apply', $books ), array( $jobs->enqueued[0]['kind'] ?? null, $jobs->enqueued[0]['source_id'] ?? null ), 'one job is queued for the source' );
$row = $listed( 'source_manager', 'added' )['Open Book'];
proposal_store_same( array( 'accepted', array( 'state' => 'creating', 'item' => null, 'attached' => false ), 1 ), array( $row['state'], $row['draft'], $call( 'source_manager', 'GET', '/source-proposals' )->data['counts']['added'] ), 'its draft is being made' );

// As the job leaves it.
$made = static function ( int $item_id, string $state = 'applied', string $progress = '{}' ) use ( $db ): void {
	$db->exec( "UPDATE wp_free_library_source_proposals SET proposal_state = 'applied' WHERE proposal_state = 'accepted'" );
	$db->exec( "UPDATE wp_free_library_source_apply_reservations SET reservation_state = '{$state}', item_id = {$item_id}, progress = '{$progress}'" );
};
$made( 8802 );
$item = array( 'item_id' => 8802, 'title' => 'Open Book', 'url' => 'https://example.test/item/open-book', 'status' => 'publish', 'edit_url' => 'https://example.test/library/edit-item/8802' );
proposal_store_same( array( 'state' => 'made', 'item' => $item, 'attached' => false ), $listed( 'source_manager', 'added' )['Open Book']['draft'], 'the draft and where to edit it' );
$made( 8802, 'applied', '{"reason":"touched"}' );
proposal_store_same( 'touched', $listed( 'source_manager', 'added' )['Open Book']['returned'], 'why it was not taken back' );
$made( 8802, 'withdrawing' );
proposal_store_same( 'taking_back', $listed( 'source_manager', 'added' )['Open Book']['draft']['state'], 'being taken back' );
$made( 8801 );
proposal_store_same( array( 'state' => 'made', 'item' => array( 'hidden' => true ), 'attached' => false ), $listed( 'source_manager', 'added' )['Open Book']['draft'], 'an item the person may not see is only hidden' );
$made( 4040 );
proposal_store_same( array( 'state' => 'gone', 'item' => null, 'attached' => false ), $listed( 'administrator', 'added' )['Open Book']['draft'], 'a draft that was deleted' );
$made( 8802 );
$db->exec( "UPDATE wp_free_library_items SET status = 'draft' WHERE id = 8802" );
$row       = $listed( 'administrator', 'added' )['Open Book'];
$queued    = count( $jobs->enqueued );
$published = $call( 'source_manager', 'POST', '/source-proposals/decide', array( 'action' => 'publish', 'all' => array( 'source' => '', 'filter' => 'added', 'search' => '', 'up_to_id' => $call( 'source_manager', 'GET', '/source-proposals' )->data['up_to_id'] ) ) );
proposal_store_same( array( 200, array( 'done' => 1, 'changed' => array(), 'changed_count' => 0, 'more' => false, 'waiting' => 0 ) ), array( $published->status, $published->data ), 'publishing needs no right to create items, and answers as the other actions do' );
proposal_store_same( array( $queued, 'publish' ), array( count( $jobs->enqueued ), $listed( 'administrator', 'added' )['Open Book']['draft']['item']['status'] ), 'it is done at once, with no job' );
proposal_store_same( array( array( 'id' => $row['id'] ) ), $decide( 'administrator', 'publish', $row )->data['changed'], 'a published work is named as changed' );
proposal_store_same( array( 200, 1 ), array( $decide( 'administrator', 'take_back', $row )->status, count( $jobs->enqueued ) - 1 ), 'taking back queues the job' );
$json = (string) json_encode( $answers );
foreach ( array( 'object_uuid', '00000000-0000-4000-8000', 'creation_key', 'version_ids' ) as $never ) {
	// A number may stand within a random name.
	proposal_store_same( 0, preg_match( '/(?<![0-9a-f])' . preg_quote( $never, '/' ) . '(?![0-9a-f])/', $json ), "no answer carries {$never}" );
}

// The links of items whose file is gone or changed (ADR-0183), over scripted stores.
$id     = static fn( int $n ): string => sprintf( '00000000-0000-4000-9000-%012d', $n );
$link   = static fn( int $n, array $more = array() ): array => $more + array(
	'link_uuid'   => $id( $n ),
	'revision'    => 3,
	'state'       => 'held',
	'source_uuid' => $books,
	'version_id'  => 40 + $n,
	'item_id'     => 8802,
	'locator'     => 'shelf/file.pdf',
	'updated_at'  => '2026-12-22 10:00:00',
	'file_there'  => true,
	'analysed'    => true,
	'evidence'    => array( 'full_hash' => "hash{$n}" ),
	'doubt' => 'format',
);
$lost   = new class() {
	public array $rows   = array();
	public array $asked  = array();
	public string $state = 'ok';
	public array $unlinked_asked = array();
	public function unlinked_page( int $page, int $per_page ): array {
		$this->unlinked_asked = array( $page, $per_page );
		return array(
			'state'       => $this->state,
			'reason_code' => 'ok' === $this->state ? 'accepted' : 'invalid_request',
			'total'       => 3,
			'rows'        => array(
				array(
					'link_uuid'  => '00000000-0000-4000-9000-000000000009',
					'version_id' => 49,
					'item_id'    => 8802,
					'file'       => 'old.pdf',
				),
			),
		);
	}
	public function list_page( array $request ): array {
		$this->asked[] = $request;
		return array(
			'state'       => $this->state,
			'reason_code' => 'ok' === $this->state ? 'accepted' : 'invalid_request',
			'total'       => count( $this->rows ),
			'rows'        => $this->rows,
			'counts'      => array(
				'gone'    => 1,
				'changed' => 1,
			),
		);
	}
	public function read( array $uuids ): array {
		return array(
			'state'       => 'ok',
			'reason_code' => 'accepted',
			'rows'        => array_values( array_filter( $this->rows, static fn( array $row ): bool => in_array( $row['link_uuid'], $uuids, true ) ) ),
		);
	}
};
$linker = new class() {
	public array $accepted = array();
	public string $state   = 'ok';
	/** How many are accepted before the store is away. */
	public int $before     = 0;
	public function accept_change( array $command ): array {
		$this->accepted[] = $command;
		if ( $this->before > 0 ) {
			--$this->before;
			return array(
				'state'       => 'ok',
				'reason_code' => 'accepted',
			);
		}
		return array(
			'state'       => $this->state,
			'reason_code' => 'ok' === $this->state ? 'accepted' : 'observation_revision_conflict',
		);
	}
};
( new Free_Library_REST_Source_Links_Controller(
	array(
		'service'    => $service,
		'store'      => $lost,
		'link_store' => $linker,
		'may_edit'   => static fn( int $actor, int $item ): bool => 7 === $actor || 8802 === $item,
	)
) )->register_routes();

foreach ( array( array( 'GET', '/source-links' ), array( 'POST', '/source-links/accept' ) ) as list( $method, $path ) ) {
	proposal_store_same( 401, $call( 'signed_out', $method, $path )->status, "signed out: {$method} {$path}" );
	proposal_store_same( 403, $call( 'reader', $method, $path )->status, "a reader: {$method} {$path}" );
}

$lost->rows = array(
	$link( 1 ),
	$link(
		2,
		array(
			'state'      => 'missing',
			'item_id'    => 8801,
			'locator'    => 'file.pdf',
			'file_there' => false,
			'analysed'   => false,
		)
	),
);
$shown      = $call( 'source_manager', 'GET', '/source-links', array( 'source' => '', 'state' => '' ) );
proposal_store_same(
	array(
		'source_uuid' => null,
		'state'       => null,
		'page'        => 1,
		'per_page'    => 50,
	),
	$lost->asked[0],
	'every source, fifty a page, unless asked otherwise'
);
proposal_store_same( array( 'total', 'rows', 'counts' ), array_keys( $shown->data ), 'the shape of the list' );
list( $held, $gone ) = $shown->data['rows'];
proposal_store_same(
	array( 'id', 'revision', 'state', 'source', 'folder', 'file', 'item', 'version_id', 'since', 'doubt', 'may_accept' ),
	array_keys( $held ),
	'the shape of a row'
);
proposal_store_same(
	array( 'changed', array( 'id' => $books, 'label' => 'Books' ), 'shelf', 'file.pdf', $item, '2026-12-22T10:00:00Z', 'format', true ),
	array( $held['state'], $held['source'], $held['folder'], $held['file'], $held['item'], $held['since'], $held['doubt'], $held['may_accept'] ),
	'a changed file'
);
proposal_store_same( array( 'gone', '', array( 'hidden' => true ), null, false ), array( $gone['state'], $gone['folder'], $gone['item'], $gone['doubt'], $gone['may_accept'] ), 'a gone file of an item the person may not see' );
// The files whose source was removed are a list of their own, all of them gone.
$asked       = count( $lost->asked );
$removed     = $call( 'source_manager', 'GET', '/source-links', array( 'source' => 'removed', 'state' => '', 'per_page' => '10' ) );
proposal_store_same(
	array(
		'total'  => 3,
		'rows'   => array(
			array(
				'id'         => $id( 9 ),
				'revision'   => 0,
				'state'      => 'gone',
				'source'     => array(
					'id'    => 'removed',
					'label' => '',
				),
				'folder'     => '',
				'file'       => 'old.pdf',
				'item'       => $item,
				'version_id' => 49,
				'since'      => '',
				'doubt'      => null,
				'may_accept' => false,
			),
		),
		'counts' => array(
			'gone'    => 3,
			'changed' => 0,
		),
	),
	$removed->data,
	'a file whose source was removed'
);
proposal_store_same( array( array( 1, 10 ), $asked ), array( $lost->unlinked_asked, count( $lost->asked ) ), 'asked of the versions, not of the links' );
$changed = $call( 'source_manager', 'GET', '/source-links', array( 'source' => 'removed', 'state' => 'changed' ) )->data;
proposal_store_same( array( 0, array(), 3 ), array( $changed['total'], $changed['rows'], $changed['counts']['gone'] ), 'none of them is changed' );
proposal_store_same( 400, $call( 'source_manager', 'GET', '/source-links', array( 'source' => 'removed', 'state' => 'lost' ) )->status, 'a state that is none' );
$lost->state = 'failed';
proposal_store_same( 400, $call( 'source_manager', 'GET', '/source-links', array( 'source' => 'removed' ) )->status, 'what the store refuses is refused here too' );
proposal_store_same( 400, $call( 'source_manager', 'GET', '/source-links', array( 'per_page' => '9999' ) )->status, 'what the store refuses is refused' );
$lost->state = 'ok';

$accept     = static fn( string $actor, mixed $rows ): WP_REST_Response => $call( $actor, 'POST', '/source-links/accept', array( 'rows' => $rows ) );
$want       = static fn( int $n, int $revision = 3 ): array => array(
	'id'       => $id( $n ),
	'revision' => $revision,
);
foreach ( array( null, array(), array( 'x' ), array( $want( 1, 0 ) ), array( $want( 1 ), $want( 1 ) ), array_map( $want, range( 1, 201 ) ) ) as $bad ) {
	proposal_store_same( 400, $accept( 'source_manager', $bad )->status, 'rows that are not a request' );
}
$lost->rows = array(
	$link( 1 ),
	$link( 2, array( 'file_there' => false ) ),
	$link( 3 ),
	$link( 4, array( 'item_id' => 8801 ) ),
	$link( 5, array( 'analysed' => false ) ),
	$link( 6, array( 'state' => 'current' ) ),
);
$answer     = $accept( 'source_manager', array( $want( 1 ), $want( 2 ), $want( 3, 2 ), $want( 4 ), $want( 5 ), $want( 6 ), $want( 7 ) ) );
proposal_store_same( 1, $answer->data['done'], 'one is accepted' );
proposal_store_same(
	array(
		$id( 2 ) => 'gone',
		$id( 3 ) => 'changed_since',
		$id( 4 ) => 'not_yours',
		$id( 5 ) => 'not_read_yet',
		$id( 6 ) => 'changed_since',
		$id( 7 ) => 'gone',
	),
	array_column( $answer->data['failed'], 'reason', 'id' ),
	'and the others say why not'
);
proposal_store_same(
	array(
		array(
			'link_uuid'         => $id( 1 ),
			'expected_revision' => 3,
			'evidence'          => array( 'full_hash' => 'hash1' ),
			'actor'             => 6,
		),
	),
	$linker->accepted,
	'with the evidence of the current analysis, in the name of who asked'
);
$linker->state = 'conflict';
proposal_store_same( 'changed_since', $accept( 'source_manager', array( $want( 1 ) ) )->data['failed'][0]['reason'], 'a conflict in the store' );
$linker->state = 'unavailable';
proposal_store_same( 503, $accept( 'source_manager', array( $want( 1 ) ) )->status, 'a store that is away' );
$linker->before = 1;
$lost->rows     = array( $link( 1 ), $link( 3 ) );
proposal_store_same(
	array(
		'done'   => 1,
		'failed' => array(
			array(
				'id'     => $id( 3 ),
				'reason' => 'unavailable',
			),
		),
	),
	$accept( 'source_manager', array( $want( 1 ), $want( 3 ) ) )->data,
	'one that goes away after the first'
);
$ready = false;
proposal_store_same( 'source_not_ready', $call( 'source_manager', 'GET', '/source-links' )->data['code'], 'no links without tables' );

// The routes of check runs, and what a row of the list says of them.
$ready = true;
// The fake keeps one callback to a hook, and each controller marks only its own routes.
( new Free_Library_REST_Source_Checks_Controller(
	array(
		'service' => $service,
		'checks'  => $checks,
	)
) )->register_routes();
$checks_private                          = $GLOBALS['filters']['rest_post_dispatch'];
$GLOBALS['filters']['rest_post_dispatch'] = static fn( $response, $server, $request ) => $checks_private( $proposals_private( $response, $server, $request ), $server, $request );
$started = $call( 'source_manager', 'POST', '/source-checks', array( 'filter' => 'all_open', 'size' => 1 ) );
proposal_store_same( 200, $started->status, 'a run is started' );
$work = $started->data['works'][0]['id'];
$sent = $call( 'source_manager', 'POST', "/source-checks/{$started->data['run']}/submit", array( 'token' => $started->data['token'], 'answers' => array( array( 'id' => $work, 'set' => array( 'series' => 'Checked' ), 'why' => 'title page' ) ), 'next' => false ) );
proposal_store_same( array( 200, 1 ), array( $sent->status, $sent->data['changed'] ), 'and answered' );
$rows = array_column( $call( 'source_manager', 'GET', '/source-proposals', array( 'filter' => 'by_agent' ) )->data['rows'], null, 'id' );
proposal_store_same( array( 'was' => array( 'series' => '' ), 'back' => array( 'series' => null ), 'why' => 'title page', 'unsure' => '' ), $rows[ $work ]['checked'] ?? null, 'the row says what was before and why' );
proposal_store_same( 'Checked', $rows[ $work ]['series'], 'with the corrected value' );
$refusal = $call( 'source_manager', 'POST', "/source-checks/{$started->data['run']}/submit", array( 'token' => 'x', 'answers' => array( array( 'id' => $work, 'ok' => true ) ) ) );
proposal_store_same( array( 409, 'source_stale_token' ), array( $refusal->status, $refusal->data['code'] ), 'a token that holds nothing' );
proposal_store_same( 400, $call( 'source_manager', 'POST', '/source-checks', array( 'size' => '5' ) )->status, 'a size is a number' );
proposal_store_same( 1, count( $call( 'source_manager', 'GET', '/source-checks' )->data['runs'] ), 'the runs are listed' );
$with = $call( 'source_manager', 'GET', '/source-checks/preview', array( 'filter' => 'all_open', 'again' => 'true' ) );
proposal_store_same( array( 200, true ), array( $with->status, $with->data['resumed'] ), 'what a run would take' );
proposal_store_same( 400, $call( 'source_manager', 'GET', '/source-checks/preview', array( 'filter' => 'added' ) )->status, 'of the filters a run has' );
proposal_store_same( 403, $call( 'reader', 'GET', '/source-checks' )->status, 'not to a reader' );
proposal_store_same( 1, $call( 'source_manager', 'POST', "/source-checks/{$started->data['run']}/undo" )->data['undone'], 'and taken back' );

// A source that belongs to somebody: another person's private work is not a match,
// the owner's own private work counts but is hidden from a reviewer, and public works still count.
$db->exec( "INSERT INTO wp_free_library_items (id, title, identifier_1, identifier_2, slug, visibility, author_id, access_level, sharing_token, status) VALUES (8803, 'Anna Notes', '9780306406195', NULL, 'anna-notes', 'private', 8, 'default', '', 'publish'), (8804, 'Public Notes', NULL, NULL, 'public-notes', 'public', 8, 'default', '', 'publish')" );
$world->file( 30, 'owned/anna.epub', $metadata( 'Anna Notes', array( 'isbn' => array( '9780306406195' ), 'origins' => array( 'title' => 'epub', 'authors' => 'epub', 'isbn' => 'epub' ) ) ) );
$world->file( 31, 'owned/public.epub', $metadata( 'Public Notes' ) );
$loaded = $world->load( 'owned' );
$works  = Free_Library_Source_Work_Grouper::group( $loaded['files'], $loaded['fixed_groups'], $loaded['linked_items'] );
$files  = array_column( $loaded['files'], null, 'object_uuid' );
$GLOBALS['proposals_rest_options']['free_library_own_works'] = 'on';
$GLOBALS['proposals_rest_options']['free_library_source_owners'] = array( $books => 8 );
proposal_store_same( 403, $call( 'source_manager', 'GET', '/source-proposals' )->status, 'a source manager loses the review while a source belongs to somebody' );
$owned_matches = $matcher->match( $works, 8 );
$world->save_works( $loaded, array_map( static fn( array $work, array $found ): array => Free_Library_Source_Work_Payload::build( $loaded['folder'], $files, $work, $found ), $works, $owned_matches ), 'owned' );
$admin_rows = $by_title( $call( 'administrator', 'GET', '/source-proposals', array( 'filter' => 'all_open', 'per_page' => '100' ) )->data['rows'] );
proposal_store_same( array(), $admin_rows['Scanned Notes']['matches'], 'another person\'s private work is left out of an owned source\'s matches' );
proposal_store_same( array( array( 'hidden' => true, 'reason' => 'isbn' ) ), $admin_rows['Anna Notes']['matches'], 'the owner\'s own private work counts and is only hidden from the reviewer' );
proposal_store_same( array( array( 'item_id' => 8804, 'title' => 'Public Notes', 'url' => 'https://example.test/item/public-notes', 'reason' => 'title' ) ), $admin_rows['Public Notes']['matches'], 'everybody\'s public work still counts' );
$GLOBALS['proposals_rest_options']['free_library_source_owners'] = array();
$admin_rows = $by_title( $call( 'administrator', 'GET', '/source-proposals', array( 'filter' => 'all_open', 'per_page' => '100' ) )->data['rows'] );
proposal_store_same( array(), $admin_rows['Anna Notes']['matches'], 'without an owner the matcher counts no private work of anybody' );
proposal_store_same( 200, $call( 'source_manager', 'GET', '/source-proposals' )->status, 'without any owned source a source manager reads the review again' );

fwrite( STDOUT, "PASS: source proposals REST routes\n" );

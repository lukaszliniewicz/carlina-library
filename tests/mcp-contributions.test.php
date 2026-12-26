<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Standalone contract with its own small doubles.
/**
 * The MCP actions on entry facts and the search of entries, against the real
 * routes and services. The test of the contributions supplies the database and
 * its fixtures; it runs first.
 *
 * @package FreeLibraryTests
 */

declare( strict_types=1 );

require __DIR__ . '/contributions.test.php';

$assertions = 0;

/** A response as the MCP server reads it. */
final class Test_Native_Response extends WP_REST_Response {
	public function get_data() { return $this->data; }
	public function get_status() { return $this->status; }
	public function get_headers() { return $this->headers; }
}
final class WP_REST_Request {
	private array $query = array();
	private array $url   = array();
	private string $body = '';
	public function __construct( private string $method = 'GET', private string $route = '' ) {}
	public function set_query_params( $params ) { $this->query = $params; }
	public function set_url_params( $params ) { $this->url = $params; }
	public function set_header( $name, $value ) {}
	public function set_body( $body ) { $this->body = $body; }
	public function get_json_params() { return json_decode( $this->body, true ); }
	public function get_params() { return $this->url + $this->query; }
	public function get_param( $name ) { return $this->get_params()[ $name ] ?? null; }
	public function get_method() { return $this->method; }
	public function get_route() { return $this->route; }
}
function rest_convert_error_to_response( $error ) {
	return new Test_Native_Response(
		array(
			'code'    => $error->get_error_code(),
			'message' => $error->get_error_message(),
			'data'    => $error->get_error_data(),
		),
		$error->get_error_data()['status'] ?? 500
	);
}
/** Match a registered route and run its own permission check and callback. */
function rest_do_request( $request ) {
	foreach ( $GLOBALS['routes'] as $pattern => $handlers ) {
		if ( ! preg_match( '#^/' . $pattern . '$#', $request->get_route(), $found ) ) {
			continue;
		}
		foreach ( $handlers as $handler ) {
			if ( $handler['methods'] !== $request->get_method() ) {
				continue;
			}
			$request->set_url_params( array_filter( $found, 'is_string', ARRAY_FILTER_USE_KEY ) );
			$allowed = call_user_func( $handler['permission_callback'], $request );
			if ( true !== $allowed ) {
				return rest_convert_error_to_response( $allowed );
			}
			$answer = call_user_func( $handler['callback'], $request );
			return is_wp_error( $answer ) ? rest_convert_error_to_response( $answer ) : new Test_Native_Response( $answer->data, $answer->status );
		}
	}
	check( false, 'no route for ' . $request->get_method() . ' ' . $request->get_route() );
}
function apply_filters( $name, $value ) { return 'free_library_mcp_rate_limit' === $name ? 0 : $value; }
function __return_true() { return true; }

require_once dirname( __DIR__ ) . '/free-library/includes/class-free-library-mcp-server.php';

/** One tool call as the server runs it, past the transport and its sign-in. */
function call( string $tool, array $arguments ): array {
	static $server = null, $method = null;
	$server ??= new Free_Library_MCP_Server();
	$method ??= new ReflectionMethod( $server, 'handle_tool_call' );
	$result = $method->invoke( $server, 1, array( 'name' => $tool, 'arguments' => $arguments ) )->data['result'];
	return array( $result['isError'], $result['structuredContent']['data'] );
}

// The earlier test reuses the name of the route table, so register again.
$GLOBALS['routes'] = array();
( new Free_Library_REST_TOCs_Controller() )->register_routes();

as_editor();
$a      = id_of( 301, 'Concord 201' );
$b      = id_of( 302, 'Concord 202' );
$before = stored_facts();
$lists  = stored_lists();
$change = array(
	'version_id' => 301,
	'action'     => 'describe',
	'entries'    => array(
		array(
			'id'      => $a,
			'genre'   => 'paper',
			'same_as' => array(
				'version_id' => 302,
				'entry_id'   => $b,
			),
		),
	),
);

list( $failed, $data ) = call( 'library_toc', $change + array( 'dry_run' => true ) );
same( array( false, false, true, 301 ), array( $failed, $data['executed'], $data['dry_run'], $data['version_id'] ), 'a trial runs in the route' );
same( array( $a ), array_column( $data['entries'], 'id' ), 'and names the entry sent' );
same( $before, stored_facts(), 'and writes nothing' );
list( $failed, $data ) = call( 'library_preview', array( 'tool' => 'library_toc', 'arguments' => $change ) );
same( array( false, false, true ), array( $failed, $data['executed'], $data['dry_run'] ), 'as does library_preview' );
same( $before, stored_facts(), 'which writes nothing either' );

list( $failed, $data ) = call( 'library_toc', $change );
same( array( false, false, 1, array( $a ) ), array( $failed, $data['dry_run'], $data['changed'], array_column( $data['entries'], 'id' ) ), 'the change is made' );
same( array( 'paper', 302, $b ), array( $data['entries'][0]['genre'], $data['entries'][0]['same_as'][0]['version_id'], $data['entries'][0]['same_as'][0]['entry_id'] ), 'with what is now known' );
same( $lists, stored_lists(), 'and the list is left alone' );

list( $failed, $data ) = call( 'library_toc', array( 'version_id' => 301, 'action' => 'contributions' ) );
check( ! $failed && in_array( $a, array_column( $data['entries'], 'id' ), true ), 'the facts are read back' );

list( $failed, $data ) = call( 'library_search', array( 'resource' => 'contents_entries', 'params' => array( 'term' => 'Concord 201' ) ) );
same( array( false, 1, 1, 1 ), array( $failed, $data['total'], $data['page'], $data['pages'] ), 'the entry is found' );
$row = $data['entries'][0];
same( array( 'version_id', 'id', 'label', 'page', 'contributors', 'genre', 'also_in', 'item' ), array_keys( $row ), 'in a compact row' );
same( array( 301, $a, 'paper' ), array( $row['version_id'], $row['id'], $row['genre'] ), 'which names it' );
same( array( 'version_id', 'id', 'title' ), array_keys( $row['also_in'][0] ), 'and its other printing' );
same( array( 'id', 'title', 'date_display', 'language_code' ), array_keys( $row['item'] ), 'and its item' );
list( $failed, $data ) = call( 'library_search', array( 'resource' => 'contents_entries', 'params' => array( 'term' => 'Concord 201' ), 'response' => array( 'mode' => 'full' ) ) );
check( ! $failed && isset( $data['entries'][0]['item']['url'] ), 'the whole row on request' );
list( $failed ) = call( 'library_search', array( 'resource' => 'contents_entries', 'params' => array( 'author_id' => 'x' ) ) );
check( $failed, 'a person is named by number' );

list( $failed, $data ) = call( 'library_toc', array( 'version_id' => 301, 'action' => 'describe', 'entries' => array( array( 'id' => $a, 'genre' => '', 'same_as' => null ) ) ) );
same( array( false, array( 'id' => $a, 'genre' => '', 'same_as' => array(), 'same_as_more' => 0, 'same_as_hidden' => 0 ) ), array( $failed, $data['entries'][0] ), 'an entry left with nothing is still answered' );

list( $failed, $data ) = call( 'library_toc', array( 'version_id' => 301, 'action' => 'describe', 'entries' => array( array( 'id' => $a, 'genre' => 'paper' ), array( 'id' => 'toc_ffffffffffffffffffffffff', 'genre' => 'paper' ) ) ) );
same( array( true, 'toc_contribution_entry_not_found', 'toc_ffffffffffffffffffffffff' ), array( $failed, $data['code'], $data['data']['entry'] ), 'a refusal names the entry' );
list( $failed, $data ) = call( 'library_toc', array( 'version_id' => 301, 'action' => 'describe', 'dry_run' => true, 'entries' => array( array( 'id' => $a, 'genre' => 'novel' ) ) ) );
same( array( true, $a ), array( $failed, $data['data']['entry'] ), 'also in a trial' );
list( $failed ) = call( 'library_toc', array( 'version_id' => 301, 'action' => 'contributions', 'dry_run' => true ) );
check( $failed, 'a read has no trial' );

// Many printings of one entry: five are named, the rest are counted.
for ( $id = 401; $id <= 407; $id++ ) {
	item( $id, array() );
	volume( $id + 100, $id, array( entry( "Hymn {$id}" ) ) );
}
for ( $id = 502; $id <= 507; $id++ ) {
	link_to( 501, 'Hymn 401', $id, 'Hymn ' . ( $id - 100 ) );
}
$hymn = array( 'id' => id_of( 501, 'Hymn 401' ), 'genre' => 'poem' );
foreach (
	array(
		'described' => array( 'action' => 'describe', 'entries' => array( $hymn ) ),
		'tried'     => array( 'action' => 'describe', 'entries' => array( $hymn ), 'dry_run' => true ),
		'read'      => array( 'action' => 'contributions' ),
	) as $what => $arguments
) {
	list( $failed, $data ) = call( 'library_toc', array( 'version_id' => 501 ) + $arguments );
	$entry                 = $data['entries'][0];
	same( array( false, 5, 1 ), array( $failed, count( $entry['same_as'] ), $entry['same_as_more'] ), "bounded when {$what}" );
	same( array( 'version_id', 'entry_id', 'label', 'title' ), array_keys( $entry['same_as'][0] ), 'each with what names it' );
}

// A credit that only links to a person has that person's name.
$compact = new ReflectionMethod( Free_Library_MCP_Server::class, 'compact_contents_entries' );
$row     = array( 'version_id' => 1, 'id' => 'toc_1', 'label' => 'A', 'page' => 1, 'contributors' => array( array( 'name' => '', 'author_name' => 'Ada Quill', 'role' => 'author', 'author_id' => 3 ) ) );
same( 'Ada Quill', $compact->invoke( new Free_Library_MCP_Server(), array( $row ) )[0]['contributors'][0]['name'], 'an empty printed name does not hide it' );

as_member();
list( $failed, $data ) = call( 'library_toc', array( 'version_id' => 301, 'action' => 'contributions' ) );
same( array( true, 'toc_edit_forbidden' ), array( $failed, $data['code'] ), 'the route decides who may' );

echo "MCP contributions: {$assertions} assertions passed.\n";

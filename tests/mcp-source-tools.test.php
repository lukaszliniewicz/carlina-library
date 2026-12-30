<?php
/**
 * The MCP tools for sources and the review list: routing, refusals, short answers and authority.
 *
 * @package FreeLibraryTests
 */

require __DIR__ . '/mcp-server.test.php';

const MCP_SOURCE = '11111111-2222-3333-4444-555555555555';
const MCP_WORK   = 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee';
const MCP_LINK   = '0123456789abcdef0123456789abcdef';

/** One tools/call, with the requests it dispatched. */
$source_call = static function ( string $tool, array $arguments ) use ( $server ): array {
	$GLOBALS['mcp_test_internal_requests'] = array();
	$result                                = $server->handle_post(
		mcp_request(
			array(
				'jsonrpc' => '2.0',
				'id'      => 'source',
				'method'  => 'tools/call',
				'params'  => array(
					'name'      => $tool,
					'arguments' => $arguments,
				),
			)
		)
	)->get_data()['result'];
	return array(
		'result'   => $result,
		'text'     => (string) $result['content'][0]['text'],
		'reply'    => json_decode( (string) $result['content'][0]['text'], true ),
		'requests' => $GLOBALS['mcp_test_internal_requests'],
	);
};

$rows = array(
	array(
		'id'       => MCP_WORK,
		'revision' => 3,
	),
);
$pair = array_merge( $rows, $rows );
$all  = array(
	'filter'   => 'to_review',
	'up_to_id' => '90',
);

$GLOBALS['mcp_test_rest_fixtures'] = array();
$GLOBALS['mcp_test_rest_status']   = 200;
$GLOBALS['mcp_test_rest_fixture']  = array( 'ok' => true );

// Tool, arguments, method, path, query, body.
$routes = array(
	array( 'library_sources', array( 'action' => 'overview' ), 'GET', '/sources', array(), null ),
	array( 'library_sources', array( 'action' => 'setup', 'confirm' => true ), 'POST', '/sources/setup', array(), array( 'confirm' => true ) ),
	array( 'library_sources', array( 'action' => 'connect', 'url' => 'https://cloud.example' ), 'POST', '/sources/connections', array(), array( 'url' => 'https://cloud.example' ) ),
	array( 'library_sources', array( 'action' => 'connection', 'connection' => MCP_LINK ), 'GET', '/sources/connections/' . MCP_LINK, array(), null ),
	array( 'library_sources', array( 'action' => 'disconnect', 'connection' => MCP_LINK ), 'DELETE', '/sources/connections/' . MCP_LINK, array(), null ),
	array( 'library_sources', array( 'action' => 'folders', 'alias' => 'books', 'folder' => 'a/b' ), 'GET', '/sources/folders', array( 'alias' => 'books', 'folder' => 'a/b' ), null ),
	array( 'library_sources', array( 'action' => 'folders', 'connection' => MCP_LINK ), 'GET', '/sources/connections/' . MCP_LINK . '/folders', array(), null ),
	array( 'library_sources', array( 'action' => 'add', 'alias' => 'books', 'label' => 'Books' ), 'POST', '/sources', array(), array( 'alias' => 'books', 'label' => 'Books' ) ),
	array( 'library_sources', array( 'action' => 'add', 'connection' => MCP_LINK, 'folder' => 'x', 'label' => 'Books' ), 'POST', '/sources', array(), array( 'connection' => MCP_LINK, 'folder' => 'x', 'label' => 'Books' ) ),
	array( 'library_sources', array( 'action' => 'add', 'alias' => 'books', 'label' => 'Mine', 'owner' => 8 ), 'POST', '/sources', array(), array( 'alias' => 'books', 'label' => 'Mine', 'owner' => 8 ) ),
	array( 'library_sources', array( 'action' => 'reconnect', 'source' => MCP_SOURCE, 'connection' => MCP_LINK ), 'POST', '/sources/' . MCP_SOURCE . '/reconnect', array(), array( 'connection' => MCP_LINK ) ),
	array( 'library_sources', array( 'action' => 'schedule', 'source' => MCP_SOURCE, 'every' => 'daily' ), 'POST', '/sources/' . MCP_SOURCE . '/schedule', array(), array( 'every' => 'daily' ) ),
	array( 'library_sources', array( 'action' => 'lookups', 'source' => MCP_SOURCE, 'enabled' => false ), 'POST', '/sources/' . MCP_SOURCE . '/lookups', array(), array( 'enabled' => false ) ),
	array( 'library_sources', array( 'action' => 'confirm_absent', 'source' => MCP_SOURCE, 'scan_ref' => 'ref' ), 'POST', '/sources/' . MCP_SOURCE . '/confirm-absent', array(), array( 'scan_ref' => 'ref' ) ),
	array( 'library_sources', array( 'action' => 'copying', 'source' => MCP_SOURCE ), 'GET', '/sources/' . MCP_SOURCE . '/copying', array(), null ),
	array( 'library_sources', array( 'action' => 'copy', 'source' => MCP_SOURCE ), 'POST', '/sources/' . MCP_SOURCE . '/copying', array(), null ),
	array( 'library_sources', array( 'action' => 'stop_copying', 'source' => MCP_SOURCE ), 'DELETE', '/sources/' . MCP_SOURCE . '/copying', array(), null ),
	array( 'library_sources', array( 'action' => 'removal', 'source' => MCP_SOURCE ), 'GET', '/sources/' . MCP_SOURCE . '/removal', array(), null ),
	array( 'library_sources', array( 'action' => 'remove', 'source' => MCP_SOURCE, 'stay' => 0 ), 'DELETE', '/sources/' . MCP_SOURCE, array(), array( 'stay' => 0 ) ),
	array( 'library_source_review', array( 'action' => 'list' ), 'GET', '/source-proposals', array( 'per_page' => 25 ), null ),
	array( 'library_source_review', array( 'action' => 'list', 'source' => MCP_SOURCE, 'filter' => 'added', 'search' => 'x', 'page' => 2, 'per_page' => 100 ), 'GET', '/source-proposals', array( 'source' => MCP_SOURCE, 'filter' => 'added', 'search' => 'x', 'page' => 2, 'per_page' => 100 ), null ),
	array( 'library_source_review', array( 'action' => 'list', 'source' => MCP_SOURCE, 'filter' => 'other_format', 'search' => 'x', 'page' => 2, 'per_page' => 100 ), 'GET', '/source-proposals', array( 'source' => MCP_SOURCE, 'filter' => 'other_format', 'search' => 'x', 'page' => 2, 'per_page' => 100 ), null ),
	array( 'library_source_review', array( 'action' => 'correct', 'id' => MCP_WORK, 'revision' => 3, 'edits' => array( 'title' => 'T', 'authors' => array( 'A' ), 'published' => null ) ), 'POST', '/source-proposals/' . MCP_WORK, array(), array( 'revision' => 3, 'edits' => array( 'title' => 'T', 'authors' => array( 'A' ), 'published' => null ) ) ),
	array( 'library_source_review', array( 'action' => 'merge', 'rows' => $pair ), 'POST', '/source-proposals/merge', array(), array( 'rows' => $pair ) ),
	array( 'library_source_review', array( 'action' => 'split', 'id' => MCP_WORK, 'revision' => 3 ), 'POST', '/source-proposals/' . MCP_WORK . '/split', array(), array( 'revision' => 3 ) ),
	array( 'library_source_review', array( 'action' => 'attach', 'rows' => $rows, 'item_id' => 7 ), 'POST', '/source-proposals/decide', array(), array( 'action' => 'attach', 'rows' => $rows, 'item_id' => 7 ) ),
	array( 'library_source_review', array( 'action' => 'publish', 'all' => array( 'filter' => 'added', 'up_to_id' => 90 ) ), 'POST', '/source-proposals/decide', array(), array( 'action' => 'publish', 'all' => array( 'filter' => 'added', 'up_to_id' => '90' ) ) ),
);
foreach ( array( 'scan', 'pause', 'resume', 'cancel' ) as $plain ) {
	$routes[] = array( 'library_sources', array( 'action' => $plain, 'source' => MCP_SOURCE ), 'POST', '/sources/' . MCP_SOURCE . '/' . $plain, array(), null );
}
foreach ( array( 'skip', 'ignore', 'restore', 'add', 'take_back', 'publish' ) as $decision ) {
	$sent     = 'add' === $decision ? 'accept' : $decision;
	$routes[] = array( 'library_source_review', array( 'action' => $decision, 'rows' => $rows ), 'POST', '/source-proposals/decide', array(), array( 'action' => $sent, 'rows' => $rows ) );
}

$covered = array();
foreach ( $routes as list( $tool, $arguments, $method, $path, $query, $body ) ) {
	$name    = $tool . ' ' . $arguments['action'];
	$call    = $source_call( $tool, $arguments );
	$request = $call['requests'][0] ?? null;
	mcp_assert( false === $call['result']['isError'] && 1 === count( $call['requests'] ), $name . ' dispatches once: ' . $call['text'] );
	mcp_assert( ! isset( $call['result']['structuredContent'] ) && 1 === count( $call['result']['content'] ), $name . ' answers with one data-only text part.' );
	mcp_assert( $method === $request->get_method() && '/free-library/v1' . $path === $request->get_route(), $name . ' uses ' . $method . ' ' . $path . ', not ' . $request->get_method() . ' ' . $request->get_route() );
	mcp_assert( $query === $request->query_params && $body === $request->get_json_params(), $name . ' sends the query and body of the contract.' );
	$covered[ $tool ][ $arguments['action'] ] = true;
}
foreach ( array( 'library_sources', 'library_source_review' ) as $tool ) {
	$listed = $tools_by_name[ $tool ]['inputSchema']['properties']['action']['enum'];
	mcp_assert( array() === array_diff( $listed, array_keys( $covered[ $tool ] ) ), 'Every action of ' . $tool . ' is routed above.' );
	mcp_assert( strlen( $tools_by_name[ $tool ]['description'] ) <= 1100, $tool . ' has a short description: ' . strlen( $tools_by_name[ $tool ]['description'] ) );
	foreach ( $listed as $action ) {
		$definition = Free_Library_MCP_Operation_Manifest::definitions()[ $tool . '.' . $action ] ?? null;
		$read       = in_array( $action, Free_Library_MCP_Operation_Manifest::SOURCE_READS[ $tool ], true );
		mcp_assert( null !== $definition && ( $read ? array( 'library.read' ) : array( 'library.content.write', 'library.read' ) ) === $definition['base_scopes'], $tool . ' ' . $action . ' has the scopes of a ' . ( $read ? 'read.' : 'change.' ) );
	}
}

// The check tool: each action uses its route.
$run_answers = array( array( 'id' => MCP_WORK, 'ok' => true ) );
foreach (
	array(
		array( array( 'action' => 'start', 'filter' => 'check', 'size' => 5 ), 'POST', '/source-checks', array(), array( 'filter' => 'check', 'size' => 5 ) ),
		array( array( 'action' => 'claim', 'run' => MCP_WORK ), 'POST', '/source-checks/' . MCP_WORK . '/claim', array(), null ),
		array( array( 'action' => 'submit', 'run' => MCP_WORK, 'token' => 't', 'answers' => $run_answers ), 'POST', '/source-checks/' . MCP_WORK . '/submit', array(), array( 'token' => 't', 'answers' => $run_answers ) ),
		array( array( 'action' => 'release', 'run' => MCP_WORK, 'token' => 't' ), 'POST', '/source-checks/' . MCP_WORK . '/release', array(), array( 'token' => 't' ) ),
		array( array( 'action' => 'status', 'run' => MCP_WORK ), 'GET', '/source-checks/' . MCP_WORK, array(), null ),
		array( array( 'action' => 'runs' ), 'GET', '/source-checks', array(), null ),
		array( array( 'action' => 'undo', 'run' => MCP_WORK ), 'POST', '/source-checks/' . MCP_WORK . '/undo', array(), null ),
		array( array( 'action' => 'picture', 'id' => MCP_WORK, 'page' => 3 ), 'GET', '/source-proposals/' . MCP_WORK . '/pages/3', array(), null ),
	) as list( $arguments, $method, $path, $query, $body )
) {
	$call    = $source_call( 'library_source_checks', $arguments );
	$request = $call['requests'][0] ?? null;
	mcp_assert( false === $call['result']['isError'] && 1 === count( $call['requests'] ), 'checks ' . $arguments['action'] . ' dispatches once: ' . $call['text'] );
	mcp_assert( $method === $request->get_method() && '/free-library/v1' . $path === $request->get_route() && $query === $request->query_params && $body === $request->get_json_params(), 'checks ' . $arguments['action'] . ' sends what its route takes: ' . $request->get_method() . ' ' . $request->get_route() . ' ' . json_encode( $request->get_json_params() ) );
}
$image = Free_Library_MCP_Source_Tools::image( "\x89PNG\r\n" );
mcp_assert( array( 'image', 'image/png' ) === array( $image['content'][0]['type'], $image['content'][0]['mimeType'] ) && "\x89PNG\r\n" === base64_decode( $image['content'][0]['data'] ), 'A page is answered as an image.' );
$call = $source_call( 'library_source_checks', array( 'action' => 'claim', 'run' => MCP_WORK, 'source' => MCP_SOURCE ) );
mcp_assert( true === $call['result']['isError'] && array() === $call['requests'] && str_contains( (string) $call['reply']['message'], 'does not take: source' ), 'An unknown argument of checks is refused: ' . $call['text'] );
foreach ( array( array( 'action' => 'start' ), array( 'action' => 'undo', 'run' => MCP_WORK ) ) as $arguments ) {
	$call = $source_call( 'library_source_checks', $arguments + array( 'dry_run' => true ) );
	mcp_assert( false === $call['result']['isError'] && 1 === count( $call['requests'] ) && 'GET' === $call['requests'][0]->get_method(), 'A preview of ' . $arguments['action'] . ' only reads: ' . $call['text'] );
}

mcp_assert( in_array( 'other_format', $tools_by_name['library_source_review']['inputSchema']['properties']['filter']['enum'], true ) && in_array( 'other_format', $tools_by_name['library_source_review']['inputSchema']['properties']['all']['properties']['filter']['enum'], true ), 'The source review schema offers the filter for works in another format.' );
// Unknown, missing and wrong arguments are refused by name, before anything is dispatched.
$refusals = array(
	array( 'library_sources', array( 'action' => 'scan' ), 'needs source' ),
	array( 'library_sources', array( 'action' => 'add', 'label' => 'x' ), 'needs alias or connection' ),
	array( 'library_sources', array( 'action' => 'folders', 'alias' => 'a', 'connection' => MCP_LINK ), 'not both' ),
	array( 'library_sources', array( 'action' => 'scan', 'source' => MCP_SOURCE, 'label' => 'x' ), 'library_sources scan does not take: label' ),
	array( 'library_sources', array( 'action' => 'add', 'alias' => 'books', 'label' => 'x', 'owner' => 'x' ), 'owner must be of type integer' ),
	array( 'library_sources', array( 'action' => 'add', 'alias' => 'books', 'label' => 'x', 'owner' => -1 ), 'owner is not an accepted value' ),
	array( 'library_sources', array( 'action' => 'scan', 'source' => '../../users' ), 'source is not an accepted value' ),
	array( 'library_sources', array( 'action' => 'lookups', 'source' => MCP_SOURCE, 'enabled' => 'yes' ), 'enabled must be of type boolean' ),
	array( 'library_sources', array( 'action' => 'nonsense' ), 'Unknown MCP tool selector' ),
	array( 'library_sources', array(), 'This tool needs `action`' ),
	array( 'library_sources', array( 'action' => 'overview', 'dry_run' => true ), 'cannot be previewed' ),
	array( 'library_source_review', array( 'action' => 'list', 'per_page' => 101 ), 'per_page is not an accepted value' ),
	array( 'library_source_review', array( 'action' => 'skip' ), 'needs rows or all' ),
	array( 'library_source_review', array( 'action' => 'skip', 'rows' => $rows, 'all' => $all ), 'not both' ),
	array( 'library_source_review', array( 'action' => 'skip', 'all' => $all + array( 'source_id' => MCP_SOURCE ) ), 'all does not take: source_id' ),
	array( 'library_source_review', array( 'action' => 'skip', 'all' => array( 'filter' => 'to_review' ) ), 'all needs up_to_id' ),
	array( 'library_source_review', array( 'action' => 'skip', 'rows' => array( array( 'id' => MCP_WORK ) ) ), 'needs revision' ),
	array( 'library_source_review', array( 'action' => 'skip', 'rows' => array() ), 'rows is not an accepted value' ),
	array( 'library_source_review', array( 'action' => 'attach', 'all' => $all, 'item_id' => 1 ), 'needs rows' ),
	array( 'library_source_review', array( 'action' => 'correct', 'id' => MCP_WORK, 'revision' => 1, 'edits' => array( 'edition' => 'x' ) ), 'edits does not take: edition' ),
);
foreach ( $refusals as list( $tool, $arguments, $expected ) ) {
	$call = $source_call( $tool, $arguments );
	mcp_assert( true === $call['result']['isError'] && array() === $call['requests'] && str_contains( (string) ( $call['reply']['message'] ?? '' ), $expected ), 'Refused with "' . $expected . '": ' . $call['text'] );
}

// Credentials are refused and never repeated.
$typed = 'Passwords and keys are typed in the Library (Manage > Sources), never given to an agent.';
foreach ( array( 'login', 'password', 'bucket', 'access_key', 'secret', 'region' ) as $credential ) {
	foreach ( array( false, true ) as $dry_run ) {
		$call = $source_call( 'library_sources', array( 'action' => 'connect', 'url' => 'https://cloud.example', $credential => 'hunter2-value', 'dry_run' => $dry_run ) );
		mcp_assert( true === $call['result']['isError'] && array() === $call['requests'] && $typed === $call['reply']['message'] && ! str_contains( $call['text'], 'hunter2' ), $credential . ' is refused before dispatch and not repeated.' );
	}
}
$call = $source_call( 'library_sources', array( 'action' => 'connect', 'url' => 'https://ada:hunter2@cloud.example' ) );
mcp_assert( array() === $call['requests'] && $typed === $call['reply']['message'] && ! str_contains( $call['text'], 'hunter2' ), 'A password inside the address is refused too.' );

// Empty values are left out, the counts stay, and nothing secret passes.
$GLOBALS['mcp_test_rest_fixture'] = array(
	'setup'         => 'ready',
	'sources'       => array(
		array(
			'source_id'     => MCP_SOURCE,
			'enabled'       => false,
			'last_scan'     => null,
			'label'         => '',
			'owner'         => array( 'id' => 8, 'name' => 'Contributor' ),
			'roots'         => array(),
			'password'      => 'leak-1',
			'poll_token'    => 'leak-2',
			'poll_endpoint' => 'leak-3',
			'access_key'    => 'leak-4',
			'secret'        => 'leak-5',
			'secrets_key'   => 'leak-6',
			'path'          => '/srv/leak-7',
			'app_password'  => 'leak-8',
			'counts'        => array(),
			'reachable'     => false,
		),
	),
	'roots'         => array(
		array(
			'alias' => 'books',
			'ready' => false,
		),
	),
	'app_password'  => 'withdrawn',
	'done'          => 0,
	'more'          => false,
	'total'         => 0,
);
$call                             = $source_call( 'library_sources', array( 'action' => 'overview' ) );
mcp_assert( ! str_contains( $call['text'], 'leak-' ), 'No answer carries a password, token, key or server path: ' . $call['text'] );
mcp_assert(
	array(
		'setup'         => 'ready',
		'sources'       => array(
			array(
				'source_id' => MCP_SOURCE,
				'enabled'   => false,
				'owner'     => array( 'id' => 8, 'name' => 'Contributor' ),
				'counts'    => array(),
				'reachable' => false,
			),
		),
		'roots'         => array(
			array(
				'alias' => 'books',
				'ready' => false,
			),
		),
		'app_password'  => 'withdrawn',
		'done'          => 0,
		'more'          => false,
		'total'         => 0,
	) === $call['reply'],
	'Empty values are left out, but no false about a source: ' . $call['text']
);
mcp_assert(
	array(
		'done'           => 2,
		'more'           => false,
		'moved_on'       => array( 'a' ),
		'moved_on_count' => 1,
	) === Free_Library_MCP_Source_Tools::compact_rows(
		array(
			'done'          => 2,
			'changed'       => array( array( 'id' => 'a' ) ),
			'changed_count' => 1,
			'more'          => false,
		)
	),
	'A decision names the works that somebody changed meanwhile.'
);

// Errors of a route keep its code and message only.
$GLOBALS['mcp_test_rest_fixtures'] = array(
	array(
		'status' => 403,
		'body'   => array(
			'code'    => 'rest_forbidden',
			'message' => 'Only an administrator may add or connect sources.',
			'data'    => array(
				'status' => 403,
				'path'   => '/srv/leak',
			),
		),
	),
);
foreach ( array(
	array( 'action' => 'connect', 'url' => 'https://cloud.example' ),
	array( 'action' => 'add', 'alias' => 'books', 'label' => 'Books' ),
	array( 'action' => 'folders', 'alias' => 'books' ),
	array( 'action' => 'setup', 'confirm' => true ),
	array( 'action' => 'remove', 'source' => MCP_SOURCE, 'stay' => 0 ),
) as $admin_only ) {
	$fixtures                          = array(
		'status' => 403,
		'body'   => array(
			'code'    => 'rest_forbidden',
			'message' => 'Only an administrator may add or connect sources.',
			'data'    => array( 'path' => '/srv/leak' ),
		),
	);
	$GLOBALS['mcp_test_rest_fixtures'] = array( $fixtures );
	$call                              = $source_call( 'library_sources', $admin_only );
	mcp_assert(
		true === $call['result']['isError'] && array(
			'error'   => 'rest_forbidden',
			'message' => 'Only an administrator may add or connect sources.',
			'status'  => 403,
		) === $call['reply'],
		'An editor gets the refusal of the route for ' . $admin_only['action'] . ': ' . $call['text']
	);
}
$GLOBALS['mcp_test_rest_fixtures'] = array();

// Rows of the review list carry what a decision needs.
$GLOBALS['mcp_test_rest_fixture'] = array(
	'total'    => 1,
	'up_to_id' => '90',
	'counts'   => array( 'to_review' => 1, 'added' => 0 ),
	'rows'     => array(
		array(
			'id'           => MCP_WORK,
			'revision'     => 3,
			'source'       => array( 'id' => MCP_SOURCE, 'label' => 'Books' ),
			'title'        => 'Walden',
			'file_title'   => 'walden',
			'contributors' => array( 'x' ),
			'cover'        => true,
			'ignored'      => false,
			'files'        => array(
				array( 'name' => 'walden.epub', 'format' => 'epub', 'size_bytes' => 9, 'problem' => null ),
				array( 'name' => 'walden.pdf', 'format' => 'pdf', 'size_bytes' => 9, 'problem' => 'unreadable' ),
			),
		),
	),
);
$call                             = $source_call( 'library_source_review', array( 'action' => 'list' ) );
mcp_assert(
	array(
		'total'    => 1,
		'up_to_id' => '90',
		'counts'   => array( 'to_review' => 1, 'added' => 0 ),
		'rows'     => array(
			array(
				'id'       => MCP_WORK,
				'revision' => 3,
				'source'   => 'Books',
				'title'    => 'Walden',
				'files'    => array( 'walden.epub (epub)', 'walden.pdf (pdf): unreadable' ),
			),
		),
	) === $call['reply'],
	'A row is shortened: ' . $call['text']
);

// dry_run: the resolved request, or the read that answers the question.
$call = $source_call( 'library_sources', array( 'action' => 'scan', 'source' => MCP_SOURCE, 'dry_run' => true ) );
mcp_assert( array() === $call['requests'] && true === $call['reply']['dry_run'] && '/free-library/v1/sources/' . MCP_SOURCE . '/scan' === $call['reply']['request']['path'], 'A dry run resolves without executing: ' . $call['text'] );
$call = $source_call( 'library_preview', array( 'tool' => 'library_source_review', 'arguments' => array( 'action' => 'skip', 'rows' => $rows ) ) );
mcp_assert( array() === $call['requests'] && str_contains( $call['text'], 'source-proposals' ), 'library_preview resolves a decision too.' );
$GLOBALS['mcp_test_rest_fixture'] = array( 'waiting' => 2, 'drafts' => 0, 'published' => 1, 'others' => 0 );
$call                             = $source_call( 'library_sources', array( 'action' => 'remove', 'source' => MCP_SOURCE, 'stay' => 0, 'dry_run' => true ) );
mcp_assert( 1 === count( $call['requests'] ) && 'GET' === $call['requests'][0]->get_method() && '/free-library/v1/sources/' . MCP_SOURCE . '/removal' === $call['requests'][0]->get_route() && 1 === $call['reply']['published'], 'A dry run of remove answers with removal: ' . $call['text'] );
$GLOBALS['mcp_test_rest_fixture'] = array( 'total' => 14, 'rows' => array() );
$call                             = $source_call( 'library_source_review', array( 'action' => 'publish', 'all' => array( 'source' => MCP_SOURCE, 'filter' => 'added', 'search' => 'x', 'up_to_id' => '90' ), 'dry_run' => true ) );
mcp_assert( array( 'would_consider' => 14 ) === $call['reply'] && 'GET' === $call['requests'][0]->get_method() && array( 'source' => MCP_SOURCE, 'filter' => 'added', 'search' => 'x', 'up_to_id' => '90', 'per_page' => 1 ) === $call['requests'][0]->query_params, 'A dry run of a decision on all counts what the decision would take: ' . $call['text'] );
$GLOBALS['mcp_test_rest_fixture'] = array( 'works' => 3, 'resumed' => false );
$call                             = $source_call( 'library_source_checks', array( 'action' => 'start', 'source' => MCP_SOURCE, 'again' => true, 'size' => 5, 'dry_run' => true ) );
mcp_assert( array( 'would_consider' => 3, 'resumed' => false ) === $call['reply'] && 'GET' === $call['requests'][0]->get_method() && '/free-library/v1/source-checks/preview' === $call['requests'][0]->get_route() && array( 'source' => MCP_SOURCE, 'again' => true ) === $call['requests'][0]->query_params, 'A dry run of start counts what a run would take: ' . $call['text'] );

// Without the authority to manage sources the tools are neither listed nor callable.
$GLOBALS['mcp_test_manage_sources'] = false;
mcp_assert( array() === array_intersect( array( 'library_sources', 'library_source_review' ), array_column( $server->get_tools(), 'name' ) ), 'The tools are not listed without the authority.' );
foreach ( array(
	array( 'library_sources', array( 'action' => 'overview' ) ),
	array( 'library_source_review', array( 'action' => 'list' ) ),
	array( 'library_preview', array( 'tool' => 'library_sources', 'arguments' => array( 'action' => 'scan', 'source' => MCP_SOURCE ) ) ),
) as list( $tool, $arguments ) ) {
	$call = $source_call( $tool, $arguments );
	mcp_assert( true === $call['result']['isError'] && array() === $call['requests'] && str_contains( $call['text'], 'sources_forbidden' ), $tool . ' is refused without the authority: ' . $call['text'] );
}
$GLOBALS['mcp_test_manage_sources'] = true;
$GLOBALS['mcp_test_rest_fixture']   = null;

// The share tool: each action uses its route, a preview only reads, and the address is answered once.
$GLOBALS['mcp_test_rest_fixtures'] = array();
$GLOBALS['mcp_test_rest_fixture']  = array(
	'link'       => array( 'id' => MCP_WORK ),
	'token'      => 'fl_secret-token',
	'url'        => 'https://library.invalid/shared#fl_secret-token',
	'may_create' => true,
	'earlier'    => true,
);
foreach (
	array(
		array( array( 'action' => 'list' ), 'GET', '/share-links', array(), null ),
		array( array( 'action' => 'list', 'type' => 'item', 'id' => 7 ), 'GET', '/share-links', array( 'type' => 'item', 'id' => 7 ), null ),
		array( array( 'action' => 'create', 'type' => 'item', 'id' => 7, 'ends_on' => null ), 'POST', '/share-links', array(), array( 'type' => 'item', 'id' => 7, 'ends_on' => null ) ),
		array( array( 'action' => 'end', 'link' => '01234567-89ab-cdef-0123-456789abcdef' ), 'DELETE', '/share-links/01234567-89ab-cdef-0123-456789abcdef', array(), null ),
		array( array( 'action' => 'end_earlier', 'type' => 'list', 'id' => 7 ), 'DELETE', '/share-links/earlier', array( 'type' => 'list', 'id' => 7 ), null ),
	) as list( $arguments, $method, $path, $query, $body )
) {
	$call    = $source_call( 'library_share_links', $arguments );
	$request = $call['requests'][0] ?? null;
	mcp_assert( false === $call['result']['isError'] && 1 === count( $call['requests'] ), 'share ' . $arguments['action'] . ' dispatches once: ' . $call['text'] );
	mcp_assert( $method === $request->get_method() && '/free-library/v1' . $path === $request->get_route() && $query === $request->query_params && $body === $request->get_json_params(), 'share ' . $arguments['action'] . ' sends what its route takes: ' . $request->get_method() . ' ' . $request->get_route() );
	mcp_assert( ( 'create' === $arguments['action'] ) === str_contains( $call['text'], 'fl_secret-token' ), 'Only create answers the address: ' . $call['text'] );
}
/** Stands in for the page of the links. */
final class Free_Library_Shared_Page {
	public static ?string $url = 'https://library.invalid/shared/';
	public static function url(): ?string {
		return self::$url;
	}
}
/** Stands in for the store of the links. */
final class Free_Library_Share_Links {
	public static string $seen = 'open';
	public static function instance(): self {
		return new self();
	}
	public static function error( string $code ): WP_Error {
		return new WP_Error( 'share_link_' . $code, 'Refused.', array( 'status' => 'unavailable' === $code ? 503 : 409 ) );
	}
	public function wrong_entry( string $name, ?string $ends_on ): ?WP_Error {
		return 'never' === $ends_on ? self::error( 'invalid_day' ) : null;
	}
	public function seen( int $actor, string $uuid ) {
		return 'open' === self::$seen ? (object) array( 'ended_at' => null ) : self::error( self::$seen );
	}
}
foreach ( array( array( 'action' => 'create', 'type' => 'item', 'id' => 7 ), array( 'action' => 'end_earlier', 'type' => 'item', 'id' => 7 ) ) as $arguments ) {
	$call = $source_call( 'library_share_links', $arguments + array( 'dry_run' => true ) );
	mcp_assert( false === $call['result']['isError'] && 1 === count( $call['requests'] ) && 'GET' === $call['requests'][0]->get_method() && ! str_contains( $call['text'], 'fl_secret' ), 'A preview of ' . $arguments['action'] . ' only reads: ' . $call['text'] );
}
// A preview says no where the change would, and does not take a failed read for an absent link.
$preview = array( 'action' => 'create', 'type' => 'item', 'id' => 7, 'dry_run' => true );
$call    = $source_call( 'library_share_links', $preview + array( 'ends_on' => 'never' ) );
mcp_assert( true === $call['result']['isError'] && str_contains( $call['text'], 'share_link_invalid_day' ), 'A last day that is refused: ' . $call['text'] );
Free_Library_Shared_Page::$url = null;
$call                          = $source_call( 'library_share_links', $preview );
mcp_assert( true === $call['result']['isError'] && str_contains( $call['text'], 'share_link_no_page' ), 'A library without a page for links: ' . $call['text'] );
Free_Library_Shared_Page::$url = 'https://library.invalid/shared/';
foreach ( array( 'open' => '"would_end":true', 'not_found' => '"found":false', 'unavailable' => 'share_link_unavailable' ) as $seen => $expected ) {
	Free_Library_Share_Links::$seen = $seen;
	$call                           = $source_call( 'library_share_links', array( 'action' => 'end', 'link' => '01234567-89ab-cdef-0123-456789abcdef', 'dry_run' => true ) );
	mcp_assert( ( 'unavailable' === $seen ) === $call['result']['isError'] && str_contains( $call['text'], $expected ), "Previewing the end of a link that is {$seen}: " . $call['text'] );
}
foreach (
	array(
		array( array( 'action' => 'create', 'type' => 'item' ), 'needs id' ),
		array( array( 'action' => 'create', 'type' => 'shelf', 'id' => 1 ), 'type is not an accepted value' ),
		array( array( 'action' => 'list', 'type' => 'item' ), 'needs type and id together' ),
		array( array( 'action' => 'end', 'link' => '../users' ), 'link is not an accepted value' ),
		array( array( 'action' => 'list', 'token' => 'x' ), 'does not take: token' ),
	) as list( $arguments, $expected )
) {
	$call = $source_call( 'library_share_links', $arguments );
	mcp_assert( true === $call['result']['isError'] && array() === $call['requests'] && str_contains( (string) ( $call['reply']['message'] ?? '' ), $expected ), 'Refused with "' . $expected . '": ' . $call['text'] );
}
mcp_assert( array( 'library.read', 'library.sharing' ) === Free_Library_MCP_Operation_Manifest::definitions()['library_share_links.create']['base_scopes'], 'Lending needs the sharing grant.' );

// The invitation tool: listed only where invitations are on, and the address is answered once.
$listed_tools = static function () use ( $server ): array {
	$response = $server->handle_post(
		mcp_request(
			array(
				'jsonrpc' => '2.0',
				'id'      => 'tools',
				'method'  => 'tools/list',
			)
		)
	);
	return array_column( $response->get_data()['result']['tools'], 'name' );
};
mcp_assert( ! in_array( 'library_invitations', $listed_tools(), true ), 'Without invitations there is no tool for them.' );
$call = $source_call( 'library_invitations', array( 'action' => 'list' ) );
mcp_assert( true === $call['result']['isError'] && array() === $call['requests'] && str_contains( $call['text'], 'invitations_forbidden' ), 'And a call of it is refused: ' . $call['text'] );
// Declared late on purpose: the list above is read without it.
if ( ! class_exists( 'Free_Library_Invitations', false ) ) {
	/** Invitations that are on; the real rules have their own test. */
	class Free_Library_Invitations {
		public static function on(): bool {
			return $GLOBALS['mcp_test_invitations'];
		}
		public static function may_invite(): bool {
			return true;
		}
		/** @return array<string,string>|WP_Error */
		public static function checked( int $actor, string $name ) {
			return '' === trim( $name ) ? new WP_Error( 'invitation_name', 'Say who it is for.', array( 'status' => 400 ) ) : array( 'name' => $name );
		}
		/** @return object|WP_Error|null */
		public static function row( int $id ) {
			if ( 7 !== $id ) {
				return 8 === $id ? new WP_Error( 'invitation_unavailable', 'Not just now.', array( 'status' => 503 ) ) : null;
			}
			return (object) array(
				'used_at'  => null,
				'ended_at' => null,
			);
		}
	}
}
$GLOBALS['mcp_test_invitations'] = false;
mcp_assert( ! in_array( 'library_invitations', $listed_tools(), true ), 'Switched off, the tool is not listed.' );
$GLOBALS['mcp_test_invitations'] = true;
mcp_assert( in_array( 'library_invitations', $listed_tools(), true ), 'Switched on, an administrator sees it.' );

$GLOBALS['mcp_test_rest_fixtures'] = array();
$GLOBALS['mcp_test_rest_fixture']  = array(
	'id'         => 7,
	'token'      => 'fi_secret-token',
	'url'        => 'https://library.invalid/invited/#fi_secret-token',
	'mail_works' => true,
);
foreach (
	array(
		array( array( 'action' => 'list', 'page' => 2 ), 'GET', '/invitations', array( 'page' => 2 ), null ),
		array( array( 'action' => 'create', 'name' => 'Ada', 'role' => 'editor' ), 'POST', '/invitations', array(), array( 'name' => 'Ada', 'role' => 'editor' ) ),
		array( array( 'action' => 'end', 'invitation' => 7 ), 'DELETE', '/invitations/7', array(), null ),
	) as list( $arguments, $method, $path, $query, $body )
) {
	$call    = $source_call( 'library_invitations', $arguments );
	$request = $call['requests'][0] ?? null;
	mcp_assert( false === $call['result']['isError'] && 1 === count( $call['requests'] ), 'invitations ' . $arguments['action'] . ' dispatches once: ' . $call['text'] );
	mcp_assert( $method === $request->get_method() && '/free-library/v1' . $path === $request->get_route() && $query === $request->query_params && $body === $request->get_json_params(), 'invitations ' . $arguments['action'] . ' sends what its route takes: ' . $request->get_method() . ' ' . $request->get_route() );
	mcp_assert( ( 'create' === $arguments['action'] ) === str_contains( $call['text'], 'fi_secret-token' ), 'Only create answers the address: ' . $call['text'] );
}
foreach ( array( array( 'action' => 'create', 'name' => 'Ada', 'role' => 'editor' ), array( 'action' => 'end', 'invitation' => 7 ) ) as $arguments ) {
	$call = $source_call( 'library_invitations', $arguments + array( 'dry_run' => true ) );
	mcp_assert( false === $call['result']['isError'] && 1 === count( $call['requests'] ) && 'GET' === $call['requests'][0]->get_method() && ! str_contains( $call['text'], 'fi_secret' ), 'A preview of ' . $arguments['action'] . ' only reads: ' . $call['text'] );
}
foreach (
	array(
		array( array( 'action' => 'create', 'name' => ' ', 'role' => 'editor' ), 'Say who it is for' ),
		array( array( 'action' => 'end', 'invitation' => 8 ), 'Not just now' ),
	) as list( $arguments, $expected )
) {
	$call = $source_call( 'library_invitations', $arguments + array( 'dry_run' => true ) );
	mcp_assert( true === $call['result']['isError'] && str_contains( $call['text'], $expected ), 'A preview says what the change would meet: ' . $call['text'] );
}
$call = $source_call( 'library_invitations', array( 'action' => 'end', 'invitation' => 9, 'dry_run' => true ) );
mcp_assert( false === $call['result']['isError'] && str_contains( $call['text'], '"found":false' ), 'Only a read that found nothing says so: ' . $call['text'] );
foreach (
	array(
		array( array( 'action' => 'create', 'name' => 'Ada' ), 'needs role' ),
		array( array( 'action' => 'create', 'name' => 'Ada', 'role' => 'administrator' ), 'role is not an accepted value' ),
		array( array( 'action' => 'end', 'invitation' => '7' ), 'invitation is not an accepted value' ),
		array( array( 'action' => 'list', 'token' => 'x' ), 'does not take: token' ),
	) as list( $arguments, $expected )
) {
	$call = $source_call( 'library_invitations', $arguments );
	mcp_assert( true === $call['result']['isError'] && array() === $call['requests'] && str_contains( (string) ( $call['reply']['message'] ?? '' ), $expected ), 'Refused with "' . $expected . '": ' . $call['text'] );
}
mcp_assert( array( 'library.read', 'library.sharing' ) === Free_Library_MCP_Operation_Manifest::definitions()['library_invitations.create']['base_scopes'], 'Inviting needs the sharing grant.' );

// The setup tool: listed to administrators while the setup is open or begun.
mcp_assert( ! in_array( 'library_setup', $listed_tools(), true ), 'Without the setup routine there is no tool for it.' );
// Declared late on purpose, as above; the routine has its own test.
if ( ! class_exists( 'Free_Library_Setup_Run', false ) ) {
	/** Stands in for the routine. */
	class Free_Library_Setup_Run {
		const FIELDS    = array( 'type', 'name', 'summary', 'audience', 'page', 'roles' );
		const TYPES     = array( 'personal_vault' );
		const AUDIENCES = array( 'members' => array() );
		public static function refusal(): ?WP_Error {
			$status = $GLOBALS['mcp_test_setup'];
			return 'open' === $status || 'begun' === $status ? null : new WP_Error( 'free_library_setup_' . $status, 'Refused.', array( 'status' => 409 ) );
		}
		/** @return array<string,mixed>|WP_Error */
		public static function check( array $answers, int $actor ) {
			return 'x' === ( $answers['name'] ?? '' ) ? new WP_Error( 'free_library_setup_invalid_answer', 'No such name.', array( 'status' => 400, 'field' => 'name' ) ) : array( 'completed' => $answers['name'] );
		}
	}
}
foreach ( array( 'open', 'begun' ) as $status ) {
	$GLOBALS['mcp_test_setup'] = $status;
	mcp_assert( in_array( 'library_setup', $listed_tools(), true ), "While the setup is {$status}, an administrator sees the tool." );
}
$GLOBALS['mcp_test_rest_fixtures'] = array();
$GLOBALS['mcp_test_rest_fixture']  = array( 'status' => 'finished' );
$call    = $source_call( 'library_setup', array( 'action' => 'status' ) );
$request = $call['requests'][0] ?? null;
mcp_assert( false === $call['result']['isError'] && 'GET' === $request->get_method() && '/free-library/v1/setup/run' === $request->get_route(), 'setup status reads the route: ' . $call['text'] );
$answers = array(
	'type'  => 'personal_vault',
	'name'  => 'Books',
	'page'  => 'new',
	'roles' => array( 'owner' => 'administrator' ),
);
$call    = $source_call( 'library_setup', array( 'action' => 'run' ) + $answers );
$request = $call['requests'][0] ?? null;
mcp_assert( false === $call['result']['isError'] && 1 === count( $call['requests'] ) && 'POST' === $request->get_method() && '/free-library/v1/setup/run' === $request->get_route() && $answers === $request->get_json_params(), 'setup run posts the answers: ' . $call['text'] );
mcp_assert( 'Connect the books with library_sources.' === ( $call['reply']['next'] ?? null ), 'A finished setup says what comes next: ' . $call['text'] );
$call = $source_call( 'library_setup', array( 'action' => 'run', 'dry_run' => true ) + $answers );
mcp_assert( false === $call['result']['isError'] && 1 === count( $call['requests'] ) && 'GET' === $call['requests'][0]->get_method() && 'Books' === ( $call['reply']['completed'] ?? null ), 'A preview only reads and shows the completed answers: ' . $call['text'] );
$call = $source_call( 'library_setup', array( 'action' => 'run', 'name' => 'x', 'dry_run' => true ) );
mcp_assert( true === $call['result']['isError'] && str_contains( $call['text'], 'No such name' ) && 'name' === ( $call['reply']['field'] ?? null ), 'A preview says what the run would refuse, and which answer: ' . $call['text'] );
$family_answers = array( 'type' => 'family_library', 'name' => 'Home' );
$call           = $source_call( 'library_setup', array( 'action' => 'run', 'dry_run' => true ) + $family_answers );
mcp_assert( false === $call['result']['isError'] && 'GET' === $call['requests'][0]->get_method() && 'Home' === ( $call['reply']['completed'] ?? null ), 'The setup tool takes the family kind: ' . $call['text'] );
foreach (
	array(
		array( array( 'action' => 'status', 'name' => 'x' ), 'does not take: name' ),
		array( array( 'action' => 'run', 'sources' => 'x' ), 'does not take: sources' ),
		array( array( 'action' => 'status', 'dry_run' => true ), 'cannot be previewed' ),
	) as list( $arguments, $expected )
) {
	$call = $source_call( 'library_setup', $arguments );
	mcp_assert( true === $call['result']['isError'] && array() === $call['requests'] && str_contains( (string) ( $call['reply']['message'] ?? '' ), $expected ), 'Refused with "' . $expected . '": ' . $call['text'] );
}
foreach ( array( 'finished', 'unavailable', 'stuck' ) as $status ) {
	$GLOBALS['mcp_test_setup'] = $status;
	mcp_assert( ! in_array( 'library_setup', $listed_tools(), true ), "A setup that is {$status} has no tool." );
	$call = $source_call( 'library_setup', array( 'action' => 'run' ) + $answers );
	mcp_assert( true === $call['result']['isError'] && array() === $call['requests'] && str_contains( $call['text'], 'free_library_setup_' . $status ), "and a call says why: {$call['text']}" );
}
mcp_assert( array( 'library.read' ) === Free_Library_MCP_Operation_Manifest::definitions()['library_setup.status']['base_scopes'], 'The standing is a read.' );
mcp_assert( array( 'library.content.write', 'library.read', 'library.sharing' ) === Free_Library_MCP_Operation_Manifest::definitions()['library_setup.run']['base_scopes'], 'A run changes content and who sees it.' );

fwrite( STDOUT, "MCP source tools tests passed.\n" );

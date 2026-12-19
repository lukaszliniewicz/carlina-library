<?php
/**
 * Capability-manifest caching and attachment regressions.
 *
 * @package FreeLibraryTests
 */

require __DIR__ . '/mcp-server.test.php';

class MCP_Counting_Tool_Server extends Free_Library_MCP_Server {
	public static int $tool_builds = 0;

	public function get_tools() {
		++self::$tool_builds;
		return parent::get_tools();
	}
}

$counting_server         = new MCP_Counting_Tool_Server();
MCP_Counting_Tool_Server::$tool_builds = 0;
$tools_response = $counting_server->handle_post(
	mcp_modern_request(
		array( 'jsonrpc' => '2.0', 'id' => 'count-tools', 'method' => 'tools/list' ),
		'tools/list'
	)
);
$tools_result = $tools_response->get_data()['result'];
mcp_assert( 2 >= MCP_Counting_Tool_Server::$tool_builds, 'One modern tools/list request should build the static tool definitions at most once for the response and once for the memoised capability manifest.' );
mcp_assert( isset( $tools_result['_meta']['net.iarf.free-library/contract'] ), 'tools/list should continue to carry the contract manifest.' );
mcp_assert( ( $tools_result['_meta']['free-library/contract'] ?? null ) === $tools_result['_meta']['net.iarf.free-library/contract'], 'The neutral contract key should carry the same manifest as its retained legacy alias.' );

$discover = $counting_server->handle_post(
	mcp_modern_request(
		array( 'jsonrpc' => '2.0', 'id' => 'manifest-discover', 'method' => 'server/discover' ),
		'server/discover'
	)
);
mcp_assert( isset( $discover->get_data()['result']['_meta']['net.iarf.free-library/contract'] ), 'server/discover should keep the contract manifest.' );

$GLOBALS['mcp_test_rest_fixture'] = array( 'id' => 42, 'title' => 'Item' );
$tool_call = $counting_server->handle_post(
	mcp_modern_request(
		array(
			'jsonrpc' => '2.0',
			'id'      => 'manifest-tool-call',
			'method'  => 'tools/call',
			'params'  => array( 'name' => 'library_get', 'arguments' => array( 'resource' => 'item', 'id' => 42 ) ),
		),
		'tools/call',
		'library_get'
	)
);
$tool_call_meta = $tool_call->get_data()['result']['_meta'] ?? array();
mcp_assert( ! isset( $tool_call_meta['net.iarf.free-library/contract'] ), 'Ordinary modern tool results should not carry the capability manifest.' );

$resources = $counting_server->handle_post(
	mcp_modern_request(
		array( 'jsonrpc' => '2.0', 'id' => 'manifest-resources', 'method' => 'resources/list' ),
		'resources/list'
	)
);
$resource_meta = $resources->get_data()['result']['_meta'] ?? array();
mcp_assert( ! isset( $resource_meta['net.iarf.free-library/contract'] ), 'Modern resource listings should not carry the capability manifest.' );

fwrite( STDOUT, "MCP capability manifest tests passed.\n" );

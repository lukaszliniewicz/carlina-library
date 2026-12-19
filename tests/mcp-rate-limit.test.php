<?php
/**
 * Per-actor MCP tool invocation rate-limit regressions.
 *
 * @package FreeLibraryTests
 */

require __DIR__ . '/mcp-server.test.php';

$rate_call = static function ( $id ) use ( $server ) {
	return $server->handle_post(
		mcp_request(
			array(
				'jsonrpc' => '2.0',
				'id'      => $id,
				'method'  => 'tools/call',
				'params'  => array(
					'name'      => 'library_get',
					'arguments' => array( 'resource' => 'capabilities' ),
				),
			)
		)
	);
};

$GLOBALS['mcp_test_transients'] = array();
$GLOBALS['mcp_test_current_user_id'] = 7;
$GLOBALS['mcp_test_filters']['free_library_mcp_rate_limit'] = static function ( $limit, $actor_id ) {
	return 7 === (int) $actor_id ? 2 : 0;
};

$first  = $rate_call( 'rate-1' );
$second = $rate_call( 'rate-2' );
$third  = $rate_call( 'rate-3' );
mcp_assert( 200 === $first->get_status() && 200 === $second->get_status(), 'Calls within the per-actor MCP rate limit should succeed.' );
mcp_assert( 429 === $third->get_status(), 'Exceeding the per-actor MCP rate limit should return HTTP 429.' );
mcp_assert( isset( $third->get_headers()['Retry-After'] ) && (int) $third->get_headers()['Retry-After'] >= 1 && (int) $third->get_headers()['Retry-After'] <= 60, 'A rate-limited response should include a bounded Retry-After header.' );
$limited_data = $third->get_data();
mcp_assert( isset( $limited_data['error']['message'] ) && false !== stripos( $limited_data['error']['message'], 'rate limit' ), 'A rate-limited MCP response should identify the rate limit.' );

$GLOBALS['mcp_test_current_user_id'] = 9;
$other_actor = $rate_call( 'rate-other-actor' );
mcp_assert( 200 === $other_actor->get_status(), 'The MCP rate limit should be independent per actor.' );
$GLOBALS['mcp_test_current_user_id'] = 7;

unset( $GLOBALS['mcp_test_filters']['free_library_mcp_rate_limit'] );
$GLOBALS['mcp_test_transients'] = array();
$GLOBALS['mcp_test_current_user_id'] = 11;
for ( $index = 1; $index <= 120; $index++ ) {
	$allowed = $rate_call( 'rate-default-' . $index );
	mcp_assert( 200 === $allowed->get_status(), 'The default MCP rate limit should allow 120 calls per minute for actor 11 at call ' . $index . '.' );
}
$over_default = $rate_call( 'rate-default-over' );
mcp_assert( 429 === $over_default->get_status(), 'The default MCP rate limit should refuse call 121 within one minute.' );

$GLOBALS['mcp_test_current_user_id'] = 7;
$GLOBALS['mcp_test_filters']['free_library_mcp_rate_limit'] = static function () {
	return 0;
};
$GLOBALS['mcp_test_transients'] = array();

fwrite( STDOUT, "MCP rate limit tests passed.\n" );

<?php
/**
 * Translation-run MCP forwarding regressions.
 *
 * @package FreeLibraryTests
 */

require __DIR__ . '/mcp-server.test.php';

$GLOBALS['mcp_test_rest_status']  = 200;
$GLOBALS['mcp_test_rest_fixture'] = array( 'run' => 'run-123', 'status' => 'pending' );
$response                         = $server->handle_post(
	mcp_request(
		array(
			'jsonrpc' => '2.0',
			'id'      => 'translation-run-item-ids-check',
			'method'  => 'tools/call',
			'params'  => array(
				'name'      => 'library_translation_runs',
				'arguments' => array(
					'action'          => 'start',
					'item_ids'        => array( 1, 2 ),
					'target_language' => 'pl',
					'idempotency_key' => 'check-item-ids-01',
					'pass'            => 'check',
				),
			),
		)
	)
);
$result = $response->get_data()['result'];
mcp_assert( false === $result['isError'], 'A translation-run start over item_ids with pass=check should dispatch.' );
$forwarded = $GLOBALS['mcp_test_last_internal_request']->get_json_params();
mcp_assert( is_array( $forwarded ) && 'check' === ( $forwarded['pass'] ?? null ), 'item_ids translation-run starts should forward pass=check instead of defaulting the service to translate.' );
mcp_assert( array( 1, 2 ) === $forwarded['item_ids'], 'item_ids translation-run starts should retain the explicit item list.' );

// A translation-run delete is a service command with a dry-run authority
// preview; it never dispatches a REST route.
class Free_Library_Translation_Run_Service {
	public static $calls           = array();
	public static $result          = array( 'deleted' => true, 'run_key' => 'run-123' );
	public static $preflight_result = true;

	public function preflight( $action, $args, $actor ) {
		self::$calls[] = array( 'preflight:' . $action, $args, $actor );
		return self::$preflight_result;
	}

	public function execute( $action, $args, $actor ) {
		self::$calls[] = array( $action, $args, $actor );
		return self::$result;
	}
}

$translation_call = static function ( $arguments ) use ( $server ) {
	return $server->handle_post(
		mcp_request(
			array(
				'jsonrpc' => '2.0',
				'id'      => 'translation-' . md5( (string) wp_json_encode( $arguments ) ),
				'method'  => 'tools/call',
				'params'  => array(
					'name'      => 'library_translation_runs',
					'arguments' => $arguments,
				),
			)
		)
	)->get_data()['result'];
};

$GLOBALS['mcp_test_last_internal_request'] = null;
Free_Library_Translation_Run_Service::$calls = array();
$deleted                                    = $translation_call( array( 'action' => 'delete', 'run' => 'run-123' ) );
mcp_assert( false === $deleted['isError'], 'A translation-run delete should succeed.' );
mcp_assert( array( array( 'delete', array( 'run' => 'run-123' ), 7 ) ) === Free_Library_Translation_Run_Service::$calls, 'Delete should call the run service once with the run key and the resolved actor.' );
mcp_assert( null === $GLOBALS['mcp_test_last_internal_request'], 'Delete should not dispatch a REST request.' );
mcp_assert( array( 'deleted' => true, 'run_key' => 'run-123' ) === json_decode( $deleted['content'][0]['text'], true ), 'Delete should return the service reply as the data-only payload.' );

Free_Library_Translation_Run_Service::$calls = array();
$delete_preview                             = $translation_call( array( 'action' => 'delete', 'run' => 'run-123', 'dry_run' => true ) );
mcp_assert( false === $delete_preview['isError'], 'A translation-run delete preview should succeed.' );
mcp_assert( array( array( 'preflight:delete', array( 'run' => 'run-123' ), 7 ) ) === Free_Library_Translation_Run_Service::$calls, 'A delete preview should run the read-only service preflight and never execute.' );
$delete_preview_payload = json_decode( $delete_preview['content'][0]['text'], true );
mcp_assert( true === $delete_preview_payload['dry_run'] && false === $delete_preview_payload['executed'] && 'delete' === $delete_preview_payload['action'], 'A delete preview should report a dry run that executed nothing.' );

Free_Library_Translation_Run_Service::$calls = array();
$wrapped_preview                            = $server->handle_post(
	mcp_request(
		array(
			'jsonrpc' => '2.0',
			'id'      => 'translation-delete-wrapped-preview',
			'method'  => 'tools/call',
			'params'  => array(
				'name'      => 'library_preview',
				'arguments' => array(
					'tool'      => 'library_translation_runs',
					'arguments' => array( 'action' => 'delete', 'run' => 'run-123' ),
				),
			),
		)
	)
)->get_data()['result'];
mcp_assert( false === $wrapped_preview['isError'], 'library_preview should accept a translation-run delete.' );
mcp_assert( array( array( 'preflight:delete', array( 'run' => 'run-123' ), 7 ) ) === Free_Library_Translation_Run_Service::$calls, 'The wrapped delete preview should preflight without executing.' );

Free_Library_Translation_Run_Service::$calls = array();
Free_Library_Translation_Run_Service::$result = new WP_Error( 'translation_run_open', 'Cancel the run before deleting it.', array( 'status' => 409 ) );
$refused                                     = $translation_call( array( 'action' => 'delete', 'run' => 'run-123' ) );
Free_Library_Translation_Run_Service::$result = array( 'deleted' => true, 'run_key' => 'run-123' );
mcp_assert( true === $refused['isError'], 'A refused delete should be an error result.' );
$refused_payload = json_decode( $refused['content'][0]['text'], true );
mcp_assert( 'translation_run_open' === $refused_payload['error'] && 409 === $refused_payload['status'], 'The service refusal and its status should reach the caller unchanged.' );

$unsupported = $translation_call( array( 'action' => 'delete', 'run' => 'run-123', 'batch' => 1 ) );
mcp_assert( true === $unsupported['isError'], 'Delete should reject arguments it does not own.' );
$unsupported_preview = $translation_call( array( 'action' => 'delete', 'run' => 'run-123', 'dry_run' => true, 'batch' => 1 ) );
mcp_assert( true === $unsupported_preview['isError'], 'A delete preview should reject arguments it does not own.' );

fwrite( STDOUT, "MCP translation forwarding tests passed.\n" );

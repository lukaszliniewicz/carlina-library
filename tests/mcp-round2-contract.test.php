<?php
/**
 * Round 2 MCP contract, boundary and documentation regressions.
 *
 * @package FreeLibraryTests
 */

require __DIR__ . '/mcp-server.test.php';

if ( ! class_exists( 'WpMcpConnect\\Contracts\\VerifiedRequestContextV1' ) ) {
	eval( 'namespace WpMcpConnect\\Contracts; class VerifiedRequestContextV1 { public function __construct( private int $actor ) {} public function actorId(): int { return $this->actor; } }' );
}
if ( ! class_exists( 'WpMcpConnect\\WordPress\\Runtime' ) ) {
	eval( 'namespace WpMcpConnect\\WordPress; class Runtime { public $registry; }' );
}
if ( ! class_exists( 'WP_User' ) ) {
	class WP_User {
		public int $ID;
		public function __construct( int $id ) { $this->ID = $id; }
	}
}
if ( ! function_exists( 'get_userdata' ) ) {
	function get_userdata( $user_id ) {
		return in_array( (int) $user_id, array( 7, 9 ), true ) ? new WP_User( (int) $user_id ) : false;
	}
}
if ( ! class_exists( 'Free_Library_Membership_Adapter' ) ) {
	class Free_Library_Membership_Adapter {
		public static function is_approved_principal( $user_id ) {
			return in_array( (int) $user_id, array( 7, 9 ), true );
		}
	}
}

$r2_call = static function ( $tool, $arguments ) use ( $server ) {
	return $server->handle_post(
		mcp_request(
			array(
				'jsonrpc' => '2.0',
				'id'      => 'r2-' . $tool . '-' . md5( (string) wp_json_encode( $arguments ) ),
				'method'  => 'tools/call',
				'params'  => array( 'name' => $tool, 'arguments' => $arguments ),
			)
		)
	)->get_data()['result'];
};

$GLOBALS['mcp_test_rest_status']  = 200;
$GLOBALS['mcp_test_rest_fixture'] = array( 'id' => 42, 'title' => 'Item', 'description' => 'D' );

// LIB-R-187 / LIB-R-505: mixed read/write tools declare destructive branches.
foreach ( array( 'library_update', 'library_upload', 'library_toc', 'library_translation_runs', 'library_translation_review', 'library_sources', 'library_source_review', 'library_source_checks', 'library_share_links' ) as $destructive_tool ) {
	mcp_assert( true === $tools_by_name[ $destructive_tool ]['annotations']['destructiveHint'], $destructive_tool . ' should declare destructiveHint=true for its overwrite/cancel branches.' );
}
mcp_assert( false === $tools_by_name['library_get']['annotations']['destructiveHint'], 'Read-only tools stay non-destructive.' );

// LIB-R-182 / LIB-R-183 / LIB-R-372 / LIB-R-500: preview targets come from one manifest list.
mcp_assert( 14 === count( Free_Library_MCP_Operation_Manifest::preview_targets() ), 'The preview target constant should include translation review writes.' );
mcp_assert( in_array( 'library_translation_review', $tools_by_name['library_preview']['inputSchema']['properties']['tool']['enum'], true ), 'library_preview should advertise translation-review write previews.' );
$review_preview = $r2_call( 'library_preview', array(
	'tool'      => 'library_translation_review',
	'arguments' => array(
		'action'      => 'save',
		'ref'         => 'item.1',
		'language'    => 'pl',
		'source_hash' => str_repeat( 'a', 64 ),
		'revision'    => 1,
		'passages'    => array(),
	),
) );
mcp_assert( false === $review_preview['isError'] && false === $review_preview['structuredContent']['data']['executed'], 'library_preview should resolve translation-review write actions without dispatching.' );
$review_read_preview = $r2_call( 'library_preview', array(
	'tool'      => 'library_translation_review',
	'arguments' => array( 'action' => 'summary' ),
) );
mcp_assert( true === $review_read_preview['isError'] && 'free_library_mcp_invalid_arguments' === $review_read_preview['structuredContent']['data']['code'], 'library_preview should refuse already side-effect-free review reads.' );

// LIB-R-191 / LIB-R-371: root resource enum accepts every advertised branch.
$get_root_enum = $tools_by_name['library_get']['inputSchema']['properties']['resource']['enum'];
mcp_assert( in_array( 'item_file_trash', $get_root_enum, true ) && in_array( 'highlights', $get_root_enum, true ) && in_array( 'bibliography', $get_root_enum, true ), 'library_get root resource enum should include every advertised branch including item_file_trash.' );
foreach ( $tools_by_name['library_get']['inputSchema']['oneOf'] as $get_branch ) {
	$resource_schema = $get_branch['properties']['resource'];
	$branch_values   = isset( $resource_schema['const'] ) ? array( $resource_schema['const'] ) : $resource_schema['enum'];
	foreach ( $branch_values as $branch_value ) {
		mcp_assert( in_array( $branch_value, $get_root_enum, true ), 'Every library_get branch resource should validate against the root enum: ' . $branch_value );
	}
}

// LIB-R-378: neutral live-change acknowledgment alias with legacy compatibility.
$raw_upload = array_column( $server->get_tools(), null, 'name' )['library_upload']['inputSchema'];
mcp_assert( false !== strpos( (string) wp_json_encode( $raw_upload ), 'live_change_authorized' ) && false !== strpos( (string) wp_json_encode( $raw_upload ), 'iarf_mcp_live_change_authorized' ), 'File-command schemas should publish the neutral acknowledgment and legacy alias.' );
$rename_data = array( 'item_id' => 42, 'version_id' => 73, 'file_name' => 'neutral.pdf', 'expected_revision' => 5, 'idempotency_key' => 'neutral-key-00001', 'live_change_authorized' => true );
$neutral_preview = $r2_call( 'library_upload', array( 'action' => 'rename_item_file', 'data' => $rename_data, 'dry_run' => true ) );
$neutral_preview_error = $neutral_preview['isError'] ? ( $neutral_preview['structuredContent']['data']['code'] ?? '' ) : '';
mcp_assert( ! in_array( $neutral_preview_error, array( 'free_library_mcp_invalid_arguments', 'free_library_mcp_live_change_authorization_required' ), true ), 'The neutral live_change_authorized marker should pass the preview boundary and reach downstream validation.' );
$conflict_preview = $r2_call( 'library_upload', array( 'action' => 'rename_item_file', 'dry_run' => true, 'data' => array_merge( $rename_data, array( 'iarf_mcp_live_change_authorized' => false ) ) ) );
mcp_assert( true === $conflict_preview['isError'] && 'free_library_mcp_invalid_arguments' === $conflict_preview['structuredContent']['data']['code'], 'Conflicting neutral and legacy acknowledgment values should be rejected.' );
$nonbool_neutral = $r2_call( 'library_upload', array( 'action' => 'rename_item_file', 'dry_run' => true, 'data' => array_merge( $rename_data, array( 'live_change_authorized' => 'yes' ) ) ) );
mcp_assert( true === $nonbool_neutral['isError'] && 'free_library_mcp_invalid_arguments' === $nonbool_neutral['structuredContent']['data']['code'], 'A non-boolean neutral acknowledgment should be rejected at preview resolution.' );
$neutral_execute = $r2_call( 'library_upload', array( 'action' => 'rename_item_file', 'data' => $rename_data ) );
mcp_assert( false === $neutral_execute['isError'], 'A neutral-acknowledged file command should execute when the shared normalizer is available.' );
$neutral_forwarded = $GLOBALS['mcp_test_last_internal_request']->get_json_params();
mcp_assert( is_array( $neutral_forwarded ) && ! array_key_exists( 'live_change_authorized', $neutral_forwarded ) && ! array_key_exists( 'iarf_mcp_live_change_authorized', $neutral_forwarded ), 'Both acknowledgment aliases should be stripped before REST dispatch.' );

// LIB-R-184 / LIB-R-502: malformed IDs and non-object containers fail closed.
$invalid_identity_calls = array(
	array( 'library_get', array( 'resource' => 'item', 'id' => -12 ) ),
	array( 'library_get', array( 'resource' => 'item', 'id' => '12abc' ) ),
	array( 'library_get', array( 'resource' => 'item', 'id' => '12' ) ),
	array( 'library_delete', array( 'resource' => 'item', 'id' => '12' ) ),
	array( 'library_get', array( 'resource' => 'item', 'id' => array( 12 ) ) ),
	array( 'library_delete', array( 'resource' => 'item', 'id' => 4.9 ) ),
	array( 'library_update', array( 'resource' => 'media_variant', 'id' => 42, 'version_id' => -3, 'data' => array() ) ),
	array( 'library_upload', array( 'action' => 'gdrive_upload_url', 'data' => array( 'file_name' => 'a.pdf', 'file_type' => 'application/pdf', 'file_size' => -5 ) ) ),
	array( 'library_upload', array( 'action' => 'gdrive_upload_url', 'data' => array( 'file_name' => 'a.pdf', 'file_type' => 'application/pdf', 'file_size' => '10' ) ) ),
	array( 'library_upload', array( 'action' => 'process_gdrive_file', 'data' => array( 'gdrive_id' => 'abc', 'staged_file_id' => '73' ) ) ),
	array( 'library_upload', array( 'action' => 'cancel_staged_file', 'data' => array( 'staged_file_id' => -5 ) ) ),
	array( 'library_get', array( 'resource' => 'item', 'id' => 42, 'params' => 'limit=10' ) ),
	array( 'library_create', array( 'resource' => 'item', 'data' => 'not-an-object' ) ),
);
foreach ( $invalid_identity_calls as $index => $invalid_identity_call ) {
	$invalid_identity_result = $r2_call( $invalid_identity_call[0], $invalid_identity_call[1] );
	mcp_assert( true === $invalid_identity_result['isError'] && 'free_library_mcp_invalid_arguments' === $invalid_identity_result['structuredContent']['data']['code'], 'Malformed IDs or containers should fail with invalid_arguments at ' . $index . '.' );
}

// Correction 4 / dry_run handling across every mutation tool after the schema rewrite.
$dry_run_preview_cases = array(
	array( 'library_create', array( 'resource' => 'item', 'data' => array( 'title' => 'Dry' ) ), '/free-library/v1/items' ),
	array( 'library_update', array( 'resource' => 'item_patch', 'id' => 42, 'data' => array( 'expected_revision' => 5, 'title' => 'Dry' ) ), '/free-library/v1/items/42' ),
	array( 'library_delete', array( 'resource' => 'item', 'id' => 42 ), '/free-library/v1/items/42' ),
	array( 'library_ensure', array( 'resource' => 'network_author', 'id' => 42 ), '/free-library/v1/authors/ensure-network-user/42' ),
	array( 'library_upload', array( 'action' => 'cancel_staged_file', 'data' => array( 'staged_file_id' => 73 ) ), '/free-library/v1/uploads/staged-file/73' ),
	array( 'library_toc', array( 'version_id' => 73, 'action' => 'replace_draft', 'expected_revision' => 0, 'data' => array( 'source_kind' => 'manual', 'entries' => array() ) ), '/free-library/v1/tocs/versions/73/draft' ),
	array( 'library_translation_runs', array( 'action' => 'start', 'item_ids' => array( 1 ), 'target_language' => 'pl', 'idempotency_key' => 'dry-run-key-01' ), '/free-library/v1/translation-runs' ),
	array( 'library_translation_review', array( 'action' => 'save', 'ref' => 'item.1', 'language' => 'pl', 'source_hash' => str_repeat( 'a', 64 ), 'revision' => 1, 'passages' => array() ), '/free-library/v1/translation-review/items/item.1' ),
);
$before_dry_run_requests = count( $GLOBALS['mcp_test_internal_requests'] );
foreach ( $dry_run_preview_cases as $dry_run_case ) {
	$preview_result = $r2_call( $dry_run_case[0], $dry_run_case[1] + array( 'dry_run' => true ) );
	mcp_assert( false === $preview_result['isError'], $dry_run_case[0] . ' should accept top-level boolean dry_run=true as a preview.' );
	if ( isset( $preview_result['structuredContent']['data']['request'] ) ) {
		$preview_data = $preview_result['structuredContent']['data'];
	} else {
		$preview_data = json_decode( (string) $preview_result['content'][0]['text'], true );
	}
	mcp_assert( is_array( $preview_data ) && false === $preview_data['executed'] && $dry_run_case[2] === $preview_data['request']['path'], $dry_run_case[0] . ' dry_run=true should resolve the exact non-executed preview path.' );

	$nested_data_result = $r2_call( $dry_run_case[0], array_merge( $dry_run_case[1], array( 'data' => array_merge( is_array( $dry_run_case[1]['data'] ?? null ) ? $dry_run_case[1]['data'] : array(), array( 'dry_run' => true ) ) ) ) );
	$nested_summary     = $nested_data_result['structuredContent']['data'] ?? json_decode( (string) $nested_data_result['content'][0]['text'], true );
	mcp_assert( true === $nested_data_result['isError'] && 'dry_run must be a top-level boolean.' === ( $nested_summary['message'] ?? '' ), $dry_run_case[0] . ' should refuse a nested data.dry_run.' );

	$nested_params_result = $r2_call( $dry_run_case[0], array_merge( $dry_run_case[1], array( 'params' => array( 'dry_run' => true ) ) ) );
	$nested_params_summary = $nested_params_result['structuredContent']['data'] ?? json_decode( (string) $nested_params_result['content'][0]['text'], true );
	mcp_assert( true === $nested_params_result['isError'] && 'dry_run must be a top-level boolean.' === ( $nested_params_summary['message'] ?? '' ), $dry_run_case[0] . ' should refuse a nested params.dry_run.' );

	$nonboolean_result  = $r2_call( $dry_run_case[0], array_merge( $dry_run_case[1], array( 'dry_run' => 1 ) ) );
	$nonboolean_summary = $nonboolean_result['structuredContent']['data'] ?? json_decode( (string) $nonboolean_result['content'][0]['text'], true );
	mcp_assert( true === $nonboolean_result['isError'] && 'dry_run must be a boolean.' === ( $nonboolean_summary['message'] ?? '' ), $dry_run_case[0] . ' should refuse a non-boolean dry_run.' );
}
$private_dry_run_base = array(
	'action'          => 'preflight',
	'idempotency_key' => 'private-dry-run-001',
	'item'            => array( 'title' => 'Private', 'language_code' => 'en', 'authors' => array( array( 'name' => 'Ada' ) ) ),
	'file'            => array( 'file_name' => 'private.pdf', 'mime_type' => 'application/pdf', 'file_size' => 1024 ),
);
$private_nonboolean = $r2_call( 'library_private_pdf_import', array_merge( $private_dry_run_base, array( 'dry_run' => 'yes' ) ) );
mcp_assert( true === $private_nonboolean['isError'] && 'dry_run must be a boolean.' === ( $private_nonboolean['structuredContent']['data']['message'] ?? '' ), 'library_private_pdf_import should keep the shared non-boolean dry_run refusal.' );
$private_nested = $r2_call( 'library_private_pdf_import', array_merge( $private_dry_run_base, array( 'data' => array( 'dry_run' => true ) ) ) );
mcp_assert( true === $private_nested['isError'] && 'dry_run must be a top-level boolean.' === ( $private_nested['structuredContent']['data']['message'] ?? '' ), 'library_private_pdf_import should keep the shared nested dry_run refusal before its service validation.' );
$private_boolean = $r2_call( 'library_private_pdf_import', array_merge( $private_dry_run_base, array( 'dry_run' => true ) ) );
mcp_assert( true === $private_boolean['isError'] && 'mcp_private_import_unknown_field' === ( $private_boolean['structuredContent']['data']['code'] ?? '' ), 'A boolean dry_run should pass the shared check and let the private import service own its field contract.' );
mcp_assert( $before_dry_run_requests === count( $GLOBALS['mcp_test_internal_requests'] ), 'Dry-run previews and nested refusals should never dispatch REST.' );
$preview_nested = $r2_call( 'library_preview', array(
	'tool'      => 'library_translation_runs',
	'arguments' => array( 'action' => 'start', 'item_ids' => array( 1 ), 'target_language' => 'pl', 'idempotency_key' => 'dry-run-key-02', 'params' => array( 'dry_run' => true ) ),
) );
mcp_assert( true === $preview_nested['isError'] && 'dry_run must be a top-level boolean.' === $preview_nested['structuredContent']['data']['message'], 'library_preview should refuse nested target dry_run across tools.' );

// LIB-R-193 debug filter and redacted summary.
$GLOBALS['mcp_test_actions']    = array();
$GLOBALS['mcp_test_rest_throw'] = new RuntimeException( 'r2 fixture failure' );
$GLOBALS['mcp_test_filters']['free_library_mcp_execution_exception_debug_arguments'] = static function () {
	return true;
};
$debug_exception = $r2_call( 'library_get', array( 'resource' => 'item', 'id' => 42, 'params' => array( 'term' => 'secret-user-content' ) ) );
$GLOBALS['mcp_test_rest_throw'] = null;
unset( $GLOBALS['mcp_test_filters']['free_library_mcp_execution_exception_debug_arguments'] );
$debug_action_args = null;
foreach ( $GLOBALS['mcp_test_actions'] as $recorded_action ) {
	if ( 'free_library_mcp_execution_exception' === $recorded_action[0] ) {
		$debug_action_args = $recorded_action[1][2] ?? null;
	}
}
mcp_assert( true === $debug_exception['isError'] && is_array( $debug_action_args ) && isset( $debug_action_args['arguments'] ) && 'secret-user-content' === ( $debug_action_args['arguments']['params']['term'] ?? null ), 'The explicit debug filter should expose raw arguments to the execution-exception listener only when enabled.' );

// LIB-R-511: malformed per-request _meta fields use -32602, header mismatch stays -32020.
$missing_caps = mcp_modern_request( array( 'jsonrpc' => '2.0', 'id' => 'missing-caps', 'method' => 'ping' ), 'ping' );
$missing_caps_message = $missing_caps->get_json_params();
unset( $missing_caps_message['params']['_meta']['io.modelcontextprotocol/clientCapabilities'] );
$missing_caps->set_body( json_encode( $missing_caps_message ) );
$missing_caps_result = $server->handle_post( $missing_caps );
mcp_assert( 400 === $missing_caps_result->get_status() && -32602 === $missing_caps_result->get_data()['error']['code'], 'Missing per-request clientCapabilities should fail with -32602.' );
$bad_client_info = mcp_modern_request( array( 'jsonrpc' => '2.0', 'id' => 'bad-client-info', 'method' => 'ping' ), 'ping' );
$bad_client_info_message = $bad_client_info->get_json_params();
$bad_client_info_message['params']['_meta']['io.modelcontextprotocol/clientInfo'] = array( 'name' => '', 'version' => '1' );
$bad_client_info->set_body( json_encode( $bad_client_info_message ) );
$bad_client_info_result = $server->handle_post( $bad_client_info );
mcp_assert( 400 === $bad_client_info_result->get_status() && -32602 === $bad_client_info_result->get_data()['error']['code'], 'Malformed per-request clientInfo should fail with -32602.' );

// LIB-R-512: 2025-03-26 JSON-RPC batches.
$batch_request = mcp_request(
	array(
		array( 'jsonrpc' => '2.0', 'id' => 'batch-1', 'method' => 'ping' ),
		array( 'jsonrpc' => '2.0', 'method' => 'ping' ),
		array( 'jsonrpc' => '2.0', 'id' => 'batch-2', 'method' => 'ping' ),
	),
	'2025-03-26'
);
$batch_result = $server->handle_post( $batch_request );
$batch_data   = $batch_result->get_data();
mcp_assert( 200 === $batch_result->get_status() && is_array( $batch_data ) && 2 === count( $batch_data ) && 'batch-1' === $batch_data[0]['id'] && 'batch-2' === $batch_data[1]['id'] && isset( $batch_data[0]['result'], $batch_data[1]['result'] ), '2025-03-26 batches should return one response per request and omit notifications.' );
$modern_batch = mcp_modern_request(
	array( array( 'jsonrpc' => '2.0', 'id' => 'modern-batch', 'method' => 'ping' ) ),
	'ping'
);
$modern_batch_result = $server->handle_post( $modern_batch );
mcp_assert( 200 === $modern_batch_result->get_status() && -32600 === $modern_batch_result->get_data()['error']['code'], 'Modern revisions should still reject JSON-RPC batch arrays.' );

// LIB-R-512: batch boundary, notification semantics and per-item invalid requests.
$batch_notification_only = mcp_request(
	array(
		array( 'jsonrpc' => '2.0', 'method' => 'notifications/initialized' ),
		array( 'jsonrpc' => '2.0', 'method' => 'ping' ),
	),
	'2025-03-26'
);
$batch_notification_result = $server->handle_post( $batch_notification_only );
mcp_assert( 202 === $batch_notification_result->get_status() && null === $batch_notification_result->get_data() && array() === $batch_notification_result->get_headers(), 'A batch containing only notifications should return HTTP 202 with an empty body.' );
$empty_batch = mcp_request( array(), '2025-03-26' );
$empty_batch_result = $server->handle_post( $empty_batch );
mcp_assert( 200 === $empty_batch_result->get_status() && -32600 === $empty_batch_result->get_data()['error']['code'], 'An empty batch should be rejected as invalid JSON-RPC.' );
$oversized_batch_items = array();
for ( $batch_index = 0; $batch_index < 101; $batch_index++ ) {
	$oversized_batch_items[] = array( 'jsonrpc' => '2.0', 'id' => 'large-' . $batch_index, 'method' => 'ping' );
}
$oversized_batch = $server->handle_post( mcp_request( $oversized_batch_items, '2025-03-26' ) );
mcp_assert( 400 === $oversized_batch->get_status() && -32600 === $oversized_batch->get_data()['error']['code'] && 100 === ( $oversized_batch->get_data()['error']['data']['maximum'] ?? null ), 'Batches larger than bounded admission should fail closed.' );
$invalid_batch_member = $server->handle_post( mcp_request( array( 'not-an-object', array( 'jsonrpc' => '2.0', 'id' => 'still-valid', 'method' => 'ping' ) ), '2025-03-26' ) );
$invalid_batch_data = $invalid_batch_member->get_data();
mcp_assert( 200 === $invalid_batch_member->get_status() && is_array( $invalid_batch_data ) && 2 === count( $invalid_batch_data ) && -32600 === $invalid_batch_data[0]['error']['code'] && 'still-valid' === $invalid_batch_data[1]['id'] && isset( $invalid_batch_data[1]['result'] ), 'Malformed batch members should return an invalid-request item while valid members still answer.' );

// A per-item error (a step-up refusal, an unknown tool) never changes the batch
// transport status: a client retrying the batch must not repeat committed siblings.
$mixed_batch = $server->handle_post(
	mcp_request(
		array(
			array( 'jsonrpc' => '2.0', 'id' => 'mixed-error', 'method' => 'tools/call', 'params' => array( 'name' => 'unknown_tool', 'arguments' => array() ) ),
			array( 'jsonrpc' => '2.0', 'id' => 'mixed-ok', 'method' => 'ping' ),
		),
		'2025-03-26'
	)
);
$mixed_batch_data = $mixed_batch->get_data();
mcp_assert( 200 === $mixed_batch->get_status() && is_array( $mixed_batch_data ) && 2 === count( $mixed_batch_data ) && isset( $mixed_batch_data[0]['error'] ) && isset( $mixed_batch_data[1]['result'] ), 'A batch keeps per-item errors inside an HTTP 200 transport so a retry cannot repeat a committed sibling.' );

// LIB-R-513: denial code outside the grandfathered range with status data.
$bearer_request = mcp_request( array( 'jsonrpc' => '2.0', 'id' => 'denial-code', 'method' => 'ping' ) );
$bearer_request->set_header( 'Authorization', 'Bearer synthetic-token' );
$bearer_denial = $server->handle_post( $bearer_request );
mcp_assert( 401 === $bearer_denial->get_status() && -32603 === $bearer_denial->get_data()['error']['code'] && 401 === ( $bearer_denial->get_data()['error']['data']['status'] ?? null ), 'Authorization denial should use -32603 with HTTP status data.' );

// LIB-R-194: a collection record with both id and items projects as a record, not a list wrapper.
$GLOBALS['mcp_test_rest_fixture'] = array(
	'id'             => 42,
	'slug'           => 'c',
	'title'          => 'Collection',
	'description'    => '',
	'visibility'     => 'public',
	'bp_group_id'    => 0,
	'owner_id'       => 7,
	'subcollections' => array( array( 'id' => 3 ) ),
	'items'          => array( array( 'id' => 1, 'title' => 'One', 'secret' => 'nested-drop' ) ),
	'secret'         => 'drop',
);
$collection_compact = $r2_call( 'library_get', array( 'resource' => 'collection', 'id' => 42 ) );
$collection_data    = $collection_compact['structuredContent']['data'] ?? null;
mcp_assert( false === $collection_compact['isError'] && is_array( $collection_data ) && 42 === ( $collection_data['id'] ?? null ) && 1 === ( $collection_data['items'][0]['id'] ?? null ) && 'One' === ( $collection_data['items'][0]['title'] ?? null ) && ! isset( $collection_data['owner_id'] ) && ! isset( $collection_data['subcollections'] ) && ! isset( $collection_data['secret'] ) && ! isset( $collection_data['items'][0]['secret'] ), 'A collection body with id and items should be projected as a record, with its nested items projected too.' );

$GLOBALS['mcp_test_rest_fixture'] = array(
	'settings' => array( 'enabled' => true ),
	'items'    => array( array( 'id' => 5, 'title' => 'Highlight', 'is_highlighted' => true, 'capabilities' => array( 'highlight' => true ), 'secret' => 'nested-drop' ) ),
);
$highlights_compact = $r2_call( 'library_get', array( 'resource' => 'highlights' ) );
$highlights_data    = $highlights_compact['structuredContent']['data'] ?? null;
mcp_assert( false === $highlights_compact['isError'] && is_array( $highlights_data ) && true === ( $highlights_data['settings']['enabled'] ?? null ) && 5 === ( $highlights_data['items'][0]['id'] ?? null ) && 'Highlight' === ( $highlights_data['items'][0]['title'] ?? null ) && true === ( $highlights_data['items'][0]['is_highlighted'] ?? null ) && true === ( $highlights_data['items'][0]['capabilities']['highlight'] ?? null ) && ! isset( $highlights_data['items'][0]['secret'] ), 'Highlight wrapper items should keep their own projected fields instead of being projected with the wrapper allowlist.' );

// A library_get container other than items is left exactly as the wrapper projection leaves it.
$GLOBALS['mcp_test_rest_fixture'] = array( 'id' => 42, 'title' => 'Item', 'data' => array( 'kept' => 'value', 'secret' => 'nested-drop' ) );
$other_container = $r2_call( 'library_get', array( 'resource' => 'item', 'id' => 42, 'response' => array( 'mode' => 'compact', 'fields' => array( 'id', 'data' ) ) ) );
$other_data      = $other_container['structuredContent']['data'] ?? null;
mcp_assert( false === $other_container['isError'] && is_array( $other_data ) && 'value' === ( $other_data['data']['kept'] ?? null ) && 'nested-drop' === ( $other_data['data']['secret'] ?? null ), 'A non-items library_get container should not be re-projected after the wrapper projection.' );

// library_list containers keep the resource's own field list. The thirteen list
// resources were inspected: none currently answers with an {items: [...]}
// wrapper (content_languages wraps {languages: [...]}, the rest are plain
// lists), so the wrapped-author fixture covers the non-item items-container rule.
$GLOBALS['mcp_test_rest_fixture'] = array( 'items' => array( array( 'id' => 2, 'slug' => 'ada', 'name' => 'Ada', 'author_type' => 'custom', 'entity_type' => 'person', 'secret' => 'nested-drop' ) ) );
$wrapped_authors = $r2_call( 'library_list', array( 'resource' => 'authors' ) );
$wrapped_data    = $wrapped_authors['structuredContent']['data'] ?? null;
mcp_assert( false === $wrapped_authors['isError'] && is_array( $wrapped_data ) && 'Ada' === ( $wrapped_data['items'][0]['name'] ?? null ) && 'custom' === ( $wrapped_data['items'][0]['author_type'] ?? null ) && 'person' === ( $wrapped_data['items'][0]['entity_type'] ?? null ) && ! isset( $wrapped_data['items'][0]['secret'] ), 'A wrapped library_list answer should project its records with the resource field list, not the item field list.' );
$GLOBALS['mcp_test_rest_fixture'] = array( 'languages' => array( array( 'code' => 'en', 'name' => 'English', 'enabled' => true, 'secret' => 'nested-drop' ) ) );
$content_languages = $r2_call( 'library_list', array( 'resource' => 'content_languages' ) );
$content_data      = $content_languages['structuredContent']['data'] ?? null;
mcp_assert( false === $content_languages['isError'] && 'en' === ( $content_data['languages'][0]['code'] ?? null ) && 'English' === ( $content_data['languages'][0]['name'] ?? null ) && true === ( $content_data['languages'][0]['enabled'] ?? null ) && ! isset( $content_data['languages'][0]['secret'] ), 'A wrapped non-item library_list answer should keep its own nested fields.' );

// LIB-R-496/507: the bookmark branch advertises an empty params object and the resolver enforces it.
$bookmark_preview = $r2_call( 'library_update', array( 'resource' => 'bookmark', 'id' => 42, 'params' => array(), 'data' => array( 'is_bookmarked' => true ), 'dry_run' => true ) );
mcp_assert( false === $bookmark_preview['isError'] && '/free-library/v1/users/me/bookmarks/42' === ( $bookmark_preview['structuredContent']['data']['request']['path'] ?? '' ), 'The bookmark branch should accept its advertised empty params object.' );
$bookmark_query = $r2_call( 'library_update', array( 'resource' => 'bookmark', 'id' => 42, 'params' => array( 'force' => true ), 'data' => array( 'is_bookmarked' => true ), 'dry_run' => true ) );
mcp_assert( true === $bookmark_query['isError'] && 'free_library_mcp_invalid_arguments' === $bookmark_query['structuredContent']['data']['code'], 'The bookmark resolver should still refuse nonempty query parameters.' );

// LIB-R-192: delegated provider upload validation precedes reservation creation.
$GLOBALS['mcp_test_approved']           = true;
$GLOBALS['mcp_test_approved_actor_ids'] = array( 9 );
$oauth_adapter  = Free_Library_MCP_Connect_Adapter::instance();
$runtime_prop   = new ReflectionProperty( $oauth_adapter, 'runtime' );
$request_prop   = new ReflectionProperty( $oauth_adapter, 'request' );
$oauth_runtime  = new \WpMcpConnect\WordPress\Runtime();
$oauth_runtime->registry = new class() {
	public function admitOperation( $context, $name, $arguments, $mode ) {
		return true;
	}
};
$runtime_prop->setValue( $oauth_adapter, $oauth_runtime );
$oauth_context = new \WpMcpConnect\Contracts\VerifiedRequestContextV1( 9 );
$invalid_oauth_upload = Free_Library_OAuth_Context::run(
	$oauth_context,
	static function () use ( $server, $oauth_adapter, $request_prop ) {
		$request = mcp_request( array( 'jsonrpc' => '2.0', 'id' => 'oauth-invalid-gdrive', 'method' => 'tools/call', 'params' => array( 'name' => 'library_upload', 'arguments' => array( 'action' => 'gdrive_upload_url', 'data' => array( 'file_name' => '', 'file_type' => 'application/pdf', 'file_size' => 10 ) ) ) ) );
		$request_prop->setValue( $oauth_adapter, $request );
		return $server->handle_post( $request )->get_data()['result'];
	}
);
mcp_assert( true === $invalid_oauth_upload['isError'] && 'free_library_mcp_invalid_arguments' === $invalid_oauth_upload['structuredContent']['data']['code'], 'Invalid OAuth provider upload arguments should reject before reserving a delegated upload.' );
$invalid_oauth_private = Free_Library_OAuth_Context::run(
	$oauth_context,
	static function () use ( $server, $oauth_adapter, $request_prop ) {
		$request = mcp_request( array( 'jsonrpc' => '2.0', 'id' => 'oauth-invalid-private', 'method' => 'tools/call', 'params' => array( 'name' => 'library_private_pdf_import', 'arguments' => array( 'action' => 'stage', 'idempotency_key' => '0123456789abcdef', 'preflight_receipt' => str_repeat( 'a', 64 ), 'item' => array( 'title' => '', 'language_code' => 'en', 'authors' => array( array( 'name' => 'Ada' ) ) ), 'file' => array( 'file_name' => 'sample.pdf', 'mime_type' => 'application/pdf', 'file_size' => 10 ) ) ) ) );
		$request_prop->setValue( $oauth_adapter, $request );
		return $server->handle_post( $request )->get_data()['result'];
	}
);
mcp_assert( true === $invalid_oauth_private['isError'] && 'mcp_private_import_title_required' === $invalid_oauth_private['structuredContent']['data']['code'], 'Invalid OAuth private PDF staging should validate before reserving a delegated upload.' );
$request_prop->setValue( $oauth_adapter, null );
$runtime_prop->setValue( $oauth_adapter, null );
$GLOBALS['mcp_test_approved_actor_ids'] = array();

// LIB-R-181 / LIB-R-501 / LIB-R-186: OAuth tool scopes union and discover TTL.
$GLOBALS['mcp_test_approved']           = true;
$GLOBALS['mcp_test_approved_actor_ids'] = array( 9 );
$GLOBALS['mcp_test_translation_runs']   = true;
$GLOBALS['mcp_test_review_enabled']     = true;
$oauth_observed = Free_Library_OAuth_Context::run(
	$oauth_context,
	static function () use ( $server ) {
		$tools = array_column( $server->get_tools(), null, 'name' );
		$discover = new ReflectionMethod( $server, 'get_discover_result' );
		return array(
			'tools'    => $tools,
			'discover' => $discover->invoke( $server ),
		);
	}
);
$expected_scopes = array(
	'library_create'             => array( 'library.content.write', 'library.import', 'library.personal.write', 'library.read', 'library.sharing' ),
	'library_delete'             => array( 'library.content.write', 'library.personal.write', 'library.read', 'library.sharing' ),
	'library_ensure'             => array( 'library.content.write', 'library.read' ),
	'library_get'                => array( 'library.read', 'library.sharing' ),
	'library_list'               => array( 'library.read' ),
	'library_preview'            => array( 'library.content.write', 'library.import', 'library.personal.write', 'library.read', 'library.sharing' ),
	'library_private_pdf_import' => array( 'library.content.write', 'library.import', 'library.read' ),
	'library_search'             => array( 'library.read' ),
	'library_shortcode'          => array( 'library.read' ),
	'library_source_review'      => array( 'library.content.write', 'library.read' ),
	'library_sources'            => array( 'library.content.write', 'library.read' ),
	'library_toc'                => array( 'library.content.write', 'library.read' ),
	'library_translation_review' => array( 'library.content.write', 'library.read' ),
	'library_translation_runs'   => array( 'library.content.write', 'library.read' ),
	'library_update'             => array( 'library.content.write', 'library.personal.write', 'library.read', 'library.sharing' ),
	'library_upload'             => array( 'library.content.write', 'library.import', 'library.read' ),
);
foreach ( $expected_scopes as $scoped_tool => $expected_tool_scopes ) {
	mcp_assert( isset( $oauth_observed['tools'][ $scoped_tool ]['securitySchemes'][0]['scopes'] ) && $expected_tool_scopes === $oauth_observed['tools'][ $scoped_tool ]['securitySchemes'][0]['scopes'], 'OAuth securitySchemes should advertise the union of scopes for ' . $scoped_tool . '.' );
}
// The per-tool union is deliberately broader than most calls (securitySchemes
// is per tool), but it must never be narrower than any operation it covers.
foreach ( Free_Library_MCP_Operation_Manifest::definitions() as $scoped_operation => $scoped_definition ) {
	if ( ! isset( $expected_scopes[ $scoped_definition['tool'] ] ) ) {
		continue;
	}
	foreach ( array_merge( $scoped_definition['base_scopes'], $scoped_definition['conditional_scopes'] ) as $possible_scope ) {
		mcp_assert( in_array( $possible_scope, $expected_scopes[ $scoped_definition['tool'] ], true ), 'The advertised scope union for ' . $scoped_definition['tool'] . ' should cover every scope ' . $scoped_operation . ' can require: ' . $possible_scope );
	}
}
mcp_assert( 0 === $oauth_observed['discover']['ttlMs'], 'OAuth server/discover should advertise ttlMs 0 like other modern OAuth results.' );
$GLOBALS['mcp_test_approved_actor_ids'] = array();

// LIB-R-504: documentation matrix mirrors published patch support.
$patch_meta = $tools_by_name['library_update']['_meta']['net.iarf.free-library/patch-support'];
$catalogue_text = (string) file_get_contents( FREE_LIBRARY_PLUGIN_DIR . 'docs/mcp/catalogue.md' );
$table_lines = array_values( array_filter( explode( "\n", $catalogue_text ), static fn( $line ) => 0 === strpos( $line, '| `' ) ) );
foreach ( array_keys( $patch_meta ) as $patch_resource ) {
	$found = false;
	foreach ( $table_lines as $table_line ) {
		if ( preg_match( '/`([^`]+)`/', $table_line, $matches ) && $matches[1] === $patch_resource ) {
			$found = true;
			break;
		}
		if ( false !== strpos( $table_line, '`moderation_approve` / `moderation_reject`' ) && in_array( $patch_resource, array( 'moderation_approve', 'moderation_reject' ), true ) ) {
			$found = true;
			break;
		}
	}
	mcp_assert( $found, 'The documented patch matrix should contain a row for ' . $patch_resource . '.' );
}
foreach ( array( 'localization', 'localization_transition', 'localization_unpublish', 'media_variant' ) as $documented_row ) {
	mcp_assert( false !== strpos( $catalogue_text, '| `' . $documented_row . '`' ), 'The patch matrix should document ' . $documented_row . '.' );
}

// Round 2 documentation contracts.
$help_guide      = (string) file_get_contents( FREE_LIBRARY_PLUGIN_DIR . 'MCP.md' );
$setup_doc       = (string) file_get_contents( FREE_LIBRARY_PLUGIN_DIR . 'docs/mcp/setup.md' );
$files_doc       = (string) file_get_contents( FREE_LIBRARY_PLUGIN_DIR . 'docs/mcp/files.md' );
$translations_doc= (string) file_get_contents( FREE_LIBRARY_PLUGIN_DIR . 'docs/mcp/translations.md' );
foreach ( array( 'free_library_mcp_max_request_bytes', 'free_library_mcp_max_response_bytes', 'free_library_mcp_allowed_origins', 'free_library_mcp_execution_exception', 'free_library_mcp_execution_exception_debug_arguments', 'elicitation', 'progress notifications' ) as $documented_term ) {
	mcp_assert( false !== strpos( $help_guide, $documented_term ), 'MCP.md should document ' . $documented_term . '.' );
}
$api_reference = (string) file_get_contents( FREE_LIBRARY_PLUGIN_DIR . 'API_REFERENCE.md' );
foreach ( array( 'free_library_mcp_max_request_bytes', 'free_library_mcp_max_response_bytes', 'free_library_mcp_allowed_origins', 'free_library_mcp_execution_exception', 'free_library_mcp_execution_exception_debug_arguments', 'free_library_mcp_rate_limit' ) as $documented_hook ) {
	mcp_assert( false !== strpos( $api_reference, $documented_hook ), 'API_REFERENCE should document the public MCP hook ' . $documented_hook . ' like MCP.md does.' );
}
foreach ( array( 'search_library', 'share_resource', 'create_resource' ) as $never_exposed_tool ) {
	mcp_assert( false === strpos( $api_reference, $never_exposed_tool ), 'API_REFERENCE should not describe a non-existent MCP tool: ' . $never_exposed_tool );
}
mcp_assert( false !== strpos( $api_reference, 'Item autocomplete is open to every logged-in member' ), 'API_REFERENCE should describe member item autocomplete, not an editor-only lookup.' );
mcp_assert( false !== strpos( $help_guide, 'free_library_translation_glossary' ), 'MCP.md should name the neutral translation glossary filter.' );
mcp_assert( false !== strpos( $help_guide, 'scan page' ) && false !== strpos( $help_guide, 'printed page' ), 'MCP.md should explain scan pages separately from printed page labels.' );
mcp_assert( false === strpos( $help_guide, 'Carlina' ), 'The shipped MCP guide should stay product-neutral.' );
mcp_assert( false !== strpos( $help_guide, 'withdraw and reinstate' ) && false !== strpos( $help_guide, 'features.reader_file_withdrawal' ), 'The guide should name reader withdrawal in the attached-file acknowledgment and feature contract.' );
mcp_assert( false === strpos( $files_doc, 'Carlina' ), 'The shipped MCP file guide should stay product-neutral.' );
mcp_assert( false !== strpos( $files_doc, 'rename, replace, rollback, trash, restore, purge, EPUB attach, withdraw and reinstate are mutations' ), 'The file guide should list every attached-file mutation, including reader withdrawal.' );
mcp_assert( false !== strpos( $files_doc, 'EPUB-attach/withdraw/reinstate execution' ), 'The file guide acknowledgment should include reader withdrawal.' );
mcp_assert( false !== strpos( $files_doc, 'Every action in this table except `cancel_staged_file` requires' ), 'The file command table should state the acknowledgment rule.' );
mcp_assert( false !== strpos( $files_doc, 'features.reader_file_withdrawal=true' ), 'The file guide should name the reader withdrawal feature flag.' );
foreach ( array( '-32602', 'batch arrays', '`ping`', 'securitySchemes', '-32603' ) as $setup_term ) {
	mcp_assert( false !== strpos( $setup_doc, $setup_term ), 'The setup topic should document ' . $setup_term . '.' );
}
mcp_assert( false !== strpos( $files_doc, 'data.live_change_authorized' ) && false !== strpos( $files_doc, 'iarf_mcp_live_change_authorized' ), 'The file topic should document the neutral acknowledgment and legacy alias.' );
mcp_assert( false !== strpos( $translations_doc, 'lazy recovery' ) && false !== strpos( $translations_doc, 'Do not cache `status`' ), 'The translation topic should document status lazy recovery.' );
mcp_assert( false === strpos( $catalogue_text, 'requires a WordPress administrator authenticated with an Application Password' ) && false !== strpos( $catalogue_text, 'editor or administrator' ), 'The catalogue topic should state the editor-or-administrator authentication model.' );
mcp_assert( false !== strpos( $help_guide, 'translation-review write actions' ) && false !== strpos( $help_guide, 'destructiveHint=true' ), 'The short guide should document translation-review previews and destructive hints.' );
mcp_assert( false !== strpos( $catalogue_text, 'Tool contract version 4' ) && false === strpos( $help_guide, 'contract version 2' ), 'The guide should describe contract version 4 rather than a stale version.' );
mcp_assert( false !== strpos( $files_doc, 'paginated MCP list resources' ) && false === strpos( $files_doc, 'MCP list operations default to 10 records and cap `per_page` at 100.' ), 'The file topic should scope the 10-record default and per_page cap to paginated list resources.' );
mcp_assert( false !== strpos( $setup_doc, 'HTTP 202' ) && false !== strpos( $setup_doc, 'batch arrays' ), 'The setup topic should document the 202 notification-only batch response.' );

// LIB-R-185: the OAuth resource URI follows rest_url() and the REST namespace
// rather than a hand-built siteUrl + '/wp-json' prefix, so plain permalinks and
// a filtered REST prefix still match the endpoint clients call.
if ( ! class_exists( 'WpMcpConnect\\Contracts\\OperationDefinitionV1' ) ) {
	eval( 'namespace WpMcpConnect\\Contracts; class OperationDefinitionV1 { public function __construct( public string $name, public array $baseScopes, public array $conditionalScopes, public array $audiences, public $actorEligible = null, public $conditionalScopesResolver = null ) {} }' );
}
if ( ! class_exists( 'WpMcpConnect\\Contracts\\ResourceDefinitionV1' ) ) {
	eval( 'namespace WpMcpConnect\\Contracts; class ResourceDefinitionV1 { public function __construct( public string $sourceId, public string $uri, public string $path, public string $audience, public array $scopes, public array $initialScopes, public array $operations, public $actorEligible = null, public $scopeEligible = null ) {} }' );
}
if ( ! class_exists( 'WpMcpConnect\\WordPress\\ResourceCatalog' ) ) {
	eval( 'namespace WpMcpConnect\\WordPress; class ResourceCatalog { public $resource = null; public function register( $resource ) { $this->resource = $resource; } }' );
}
if ( ! class_exists( 'WpMcpConnect\\WordPress\\Plugin' ) ) {
	eval( 'namespace WpMcpConnect\\WordPress; class Plugin { private static ?self $active = null; public static function setInstance( ?self $plugin ): void { self::$active = $plugin; } public static function instance(): ?self { return self::$active; } public function settings() { return (object) array( "configuration" => (object) array( "siteUrl" => "https://stale.invalid" ) ); } }' );
}
WpMcpConnect\WordPress\Plugin::setInstance( new WpMcpConnect\WordPress\Plugin() );
$connect_catalog = new WpMcpConnect\WordPress\ResourceCatalog();
Free_Library_MCP_Connect_Adapter::register_resource( $connect_catalog );
mcp_assert( is_object( $connect_catalog->resource ), 'The Connect registration should produce one resource definition.' );
mcp_assert( rest_url( 'free-library/v1/mcp' ) === $connect_catalog->resource->uri, 'The OAuth resource URI should follow rest_url() and the REST namespace, not the raw site URL.' );
mcp_assert( '/free-library/v1/mcp' === $connect_catalog->resource->path, 'The OAuth resource path should derive from the same REST namespace.' );

fwrite( STDOUT, "MCP round 2 contract tests passed.\n" );

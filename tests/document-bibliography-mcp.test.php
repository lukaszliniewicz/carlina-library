<?php
/** Bibliography and document selection reuse the normal MCP/REST boundary. */
require __DIR__ . '/mcp-server.test.php';

$GLOBALS['mcp_test_logged_in'] = true;
$GLOBALS['mcp_test_manage_options'] = true;
$GLOBALS['mcp_test_application_password'] = 'test-application-password-uuid';
$GLOBALS['mcp_test_item_edit_allowed'] = true;
$GLOBALS['mcp_test_lms_owned_items'] = array( 99 );
$GLOBALS['mcp_test_rest_status'] = 200;
$GLOBALS['wpdb']->item['content_revision'] = 5;
$server = new Free_Library_MCP_Server();
$resolve = new ReflectionMethod( $server, 'resolve_tool_operation' );

foreach ( array( 'bibliography' => 'bibliography', 'document_resource' => 'document-resource' ) as $resource => $route ) {
    $operation = $resolve->invoke( $server, 'library_get', array( 'resource' => $resource, 'id' => 42 ) );
    mcp_assert( ! is_wp_error( $operation ), 'Document read resource resolves.' );
    mcp_assert( 'GET' === $operation['method'] && '/free-library/v1/items/42/' . $route === $operation['path'], 'Document reads use the canonical item-scoped REST route.' );
}

$payload = array(
    'expected_revision' => 5,
    'language_codes' => array( 'de', 'en' ),
    'relations' => array( array( 'relation_type' => 'translation_of', 'source_item_id' => 11, 'source_scope' => 'partial', 'scope_note' => 'Sections 2-4' ) ),
    'provenance' => array( 'supplied_by' => 'Instructor', 'prepared_by' => 'Translation team', 'authorisation' => array( 'basis' => '', 'issuer' => '', 'evidence' => '' ), 'review_scope' => 'Selected sections reviewed' ),
);
$operation = $resolve->invoke( $server, 'library_update', array( 'resource' => 'bibliography', 'id' => 42, 'data' => $payload ) );
mcp_assert( ! is_wp_error( $operation ) && 'PATCH' === $operation['method'], 'Bibliography routes through PATCH, not full item PUT.' );
mcp_assert( '/free-library/v1/items/42/bibliography' === $operation['path'] && $payload === $operation['data'] && array() === $operation['params'], 'Bibliography preserves the explicit revision-bound payload without provider work.' );
foreach ( array( array(), array( 'expected_revision' => '5' ), array( 'expected_revision' => 0 ), array( 'expected_revision' => 5, 'publish' => true ) ) as $invalid ) {
    mcp_assert( is_wp_error( $resolve->invoke( $server, 'library_update', array( 'resource' => 'bibliography', 'id' => 42, 'data' => $invalid ) ) ), 'Missing/coerced revision and implicit publication are rejected.' );
}
mcp_assert( is_wp_error( $resolve->invoke( $server, 'library_update', array( 'resource' => 'bibliography', 'id' => 42, 'params' => array( 'status' => 'publish' ), 'data' => $payload ) ) ), 'Bibliography cannot smuggle query mutations.' );
mcp_assert( is_wp_error( $resolve->invoke( $server, 'library_update', array( 'resource' => 'bibliography', 'id' => 99, 'data' => $payload ) ) ), 'Bibliography cannot bypass LMS-managed item ownership. Actor authorization is tested at the real REST/service boundary.' );

$GLOBALS['mcp_test_rest_fixture'] = array( 'item_id' => 42, 'expected_revision' => 5, 'language_codes' => array( 'de', 'en' ), 'relations' => $payload['relations'], 'provenance' => $payload['provenance'], 'translation_group_id' => '', 'secret' => 'never project' );
$response = $server->handle_post( mcp_request( array( 'jsonrpc' => '2.0', 'id' => 'bibliography-compact', 'method' => 'tools/call', 'params' => array( 'name' => 'library_get', 'arguments' => array( 'resource' => 'bibliography', 'id' => 42, 'response' => array( 'mode' => 'compact' ) ) ) ) ) );
$data = $response->get_data()['result']['structuredContent']['data'];
mcp_assert( 5 === $data['expected_revision'] && $payload['relations'] === $data['relations'], 'Compact bibliography preserves the revision and typed sources needed for the next write.' );
mcp_assert( ! isset( $data['secret'] ), 'Compact bibliography keeps its finite field projection.' );

$GLOBALS['mcp_test_rest_fixture'] = array( 'item_id' => 42, 'title' => 'Translated source', 'language_codes' => array( 'en' ), 'versions' => array( array( 'id' => 91, 'file_type' => 'pdf' ) ), 'related_items' => array(), 'secret' => 'not part of descriptor' );
$response = $server->handle_post( mcp_request( array( 'jsonrpc' => '2.0', 'id' => 'document-compact', 'method' => 'tools/call', 'params' => array( 'name' => 'library_get', 'arguments' => array( 'resource' => 'document_resource', 'id' => 42, 'response' => array( 'mode' => 'compact' ) ) ) ) ) );
$data = $response->get_data()['result']['structuredContent']['data'];
mcp_assert( 91 === $data['versions'][0]['id'] && ! isset( $data['secret'] ), 'Compact descriptor preserves approved file choices, not arbitrary fields.' );

// Every documented relation field survives MCP untouched: the source version
// pin is a Library version ID (never a provider hash) and citations/notes
// pass through without provider work.
$full_relation = array(
    'relation_type' => 'translation_of',
    'source_item_id' => 11,
    'source_version_id' => 5,
    'source_citation' => '',
    'source_scope' => 'full',
    'scope_note' => '',
    'toc_citation' => 'Chapters 1-4',
);
$full_payload = array(
    'expected_revision' => 5,
    'language_codes' => array( 'en', 'fr' ),
    'relations' => array( $full_relation ),
    'provenance' => $payload['provenance'],
);
$operation = $resolve->invoke( $server, 'library_update', array( 'resource' => 'bibliography', 'id' => 42, 'data' => $full_payload ) );
mcp_assert( ! is_wp_error( $operation ) && $full_payload === $operation['data'], 'Bibliography preserves source_version_id, citations, scope notes, and language codes verbatim.' );

// server-derived read-only fields are never writable through MCP.
foreach ( array( array( 'expected_revision' => 5, 'translation_group_id' => 'uuid' ), array( 'expected_revision' => 5, 'item_id' => 42 ), array( 'expected_revision' => 5, 'unknown_section' => array() ) ) as $unsupported ) {
    mcp_assert( is_wp_error( $resolve->invoke( $server, 'library_update', array( 'resource' => 'bibliography', 'id' => 42, 'data' => $unsupported ) ) ), 'Bibliography rejects server-derived and unknown top-level fields.' );
}

// document_resource reads forward the REST descriptor pins; bibliography reads take no query params.
$operation = $resolve->invoke( $server, 'library_get', array( 'resource' => 'document_resource', 'id' => 42, 'params' => array( 'version_ids' => array( 91 ), 'context' => 'view' ) ) );
mcp_assert( ! is_wp_error( $operation ) && 'GET' === $operation['method'] && '/free-library/v1/items/42/document-resource' === $operation['path'], 'Document descriptor resolves its canonical REST route.' );
mcp_assert( array( 91 ) === $operation['params']['version_ids'] && 'view' === $operation['params']['context'], 'Explicit version pins and context reach the descriptor unchanged.' );
$operation = $resolve->invoke( $server, 'library_get', array( 'resource' => 'bibliography', 'id' => 42 ) );
mcp_assert( ! is_wp_error( $operation ) && array() === $operation['params'], 'Bibliography reads carry no query params.' );

// library_preview plans the bibliography PATCH honestly and dispatches nothing.
$dispatches_before = count( $GLOBALS['mcp_test_internal_requests'] );
$response = $server->handle_post( mcp_request( array( 'jsonrpc' => '2.0', 'id' => 'bibliography-preview', 'method' => 'tools/call', 'params' => array( 'name' => 'library_preview', 'arguments' => array( 'tool' => 'library_update', 'arguments' => array( 'resource' => 'bibliography', 'id' => 42, 'data' => $payload ) ) ) ) ) );
$preview = $response->get_data()['result']['structuredContent']['data'];
mcp_assert( true === $preview['dry_run'] && false === $preview['executed'], 'Bibliography preview is explicitly side-effect free.' );
mcp_assert( 'PATCH' === $preview['request']['method'] && '/free-library/v1/items/42/bibliography' === $preview['request']['path'], 'Bibliography preview resolves the exact revision-bound request.' );
mcp_assert( 'supported' === $preview['patch']['status'] && true === $preview['patch']['partialDataSafe'], 'Bibliography preview reports honest section-replacement patch semantics.' );
mcp_assert( $dispatches_before === count( $GLOBALS['mcp_test_internal_requests'] ), 'Bibliography preview performs no REST dispatch.' );

// Compact bibliography keeps every section the next write needs.
$GLOBALS['mcp_test_rest_fixture'] = array( 'item_id' => 42, 'expected_revision' => 5, 'language_codes' => array( 'de', 'en' ), 'relations' => $payload['relations'], 'provenance' => $payload['provenance'], 'translation_group_id' => '', 'secret' => 'never project' );
$response = $server->handle_post( mcp_request( array( 'jsonrpc' => '2.0', 'id' => 'bibliography-compact-full', 'method' => 'tools/call', 'params' => array( 'name' => 'library_get', 'arguments' => array( 'resource' => 'bibliography', 'id' => 42, 'response' => array( 'mode' => 'compact' ) ) ) ) ) );
$data = $response->get_data()['result']['structuredContent']['data'];
mcp_assert( array( 'de', 'en' ) === $data['language_codes'] && $payload['provenance'] === $data['provenance'] && '' === $data['translation_group_id'], 'Compact bibliography preserves languages, provenance, and discovery grouping.' );

$manifest = $server->get_capability_manifest();
mcp_assert( $manifest['features']['bibliographic_relations'] && $manifest['features']['document_resource_selection'] && ! $manifest['features']['derived_document_operations'], 'MCP advertises management, not generation or derived-byte operations.' );
$get_resources = $tools_by_name['library_get']['inputSchema']['properties']['resource']['enum'];
mcp_assert( in_array( 'bibliography', $get_resources, true ) && in_array( 'document_resource', $get_resources, true ), 'Both document resources are published on the read-only library_get tool.' );
// The statement of rights is a section like the others, and its record is the server's.
$rights = array( 'expected_revision' => 5, 'rights' => array( 'basis' => 'permission', 'from' => 'Example Press' ) );
$operation = $resolve->invoke( $server, 'library_update', array( 'resource' => 'bibliography', 'id' => 42, 'data' => $rights ) );
mcp_assert( ! is_wp_error( $operation ) && $rights === $operation['data'], 'A statement of rights reaches the bibliography PATCH unchanged.' );
$schema = json_encode( $tools_by_name['library_update']['inputSchema'] );
mcp_assert( str_contains( $schema, '"enum":["","public_domain","own","permission"]' ) && ! str_contains( $schema, '"recorded"' ), 'The tool schema offers the statement and not its record.' );
$GLOBALS['mcp_test_rest_fixture'] = array( 'item_id' => 42, 'expected_revision' => 5, 'rights' => null );
$response = $server->handle_post( mcp_request( array( 'jsonrpc' => '2.0', 'id' => 'rights-compact', 'method' => 'tools/call', 'params' => array( 'name' => 'library_get', 'arguments' => array( 'resource' => 'bibliography', 'id' => 42, 'response' => array( 'mode' => 'compact' ) ) ) ) ) );
mcp_assert( array_key_exists( 'rights', $response->get_data()['result']['structuredContent']['data'] ), 'Compact bibliography says whether rights are stated.' );

echo "Document bibliography MCP tests passed.\n";

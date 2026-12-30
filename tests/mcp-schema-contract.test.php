<?php
/**
 * MCP tool schema tightening, local reference reuse and input-boundary regressions.
 *
 * @package FreeLibraryTests
 */

require __DIR__ . '/mcp-server.test.php';

$raw_tools = $server->get_tools();
$raw_input_total = 0;
foreach ( $raw_tools as $raw_tool ) {
	$raw_input_total += strlen( (string) wp_json_encode( $raw_tool['inputSchema'] ) );
}
// The reader_link branch adds about 1 KB of documented locator contract; keep
// a bounded discovery budget rather than an exact historical count.
// Raised for the closed Library Doctor branch and its list of checks.
// Raised for the closed data of a new periodical issue.
// Raised for what is known about a person: certainty and identifiers.
// Raised to describe what a merge of people takes.
// Raised for what a contents entry is and where else the same work stands.
// Raised for the statement of an item's rights, and for taking in and publishing an edition made by machine.
// Raised for the two tools for sources and the review list.
// Raised for the tool for share links.
mcp_assert( $raw_input_total < 79000, 'The published input schemas should stay below 79 KB after envelope tailoring and local definition reuse: ' . $raw_input_total );

$setup_tool = Free_Library_MCP_Setup_Tools::definition( array() );
mcp_assert( array( 'personal_vault', 'private_circle', 'family_library', 'personal_publisher', 'organization_library' ) === $setup_tool['inputSchema']['properties']['type']['enum'], 'The setup tool schema lists the family kind after the private circle.' );

$raw_upload = array_column( $raw_tools, null, 'name' )['library_upload']['inputSchema'];
$raw_update = array_column( $raw_tools, null, 'name' )['library_update']['inputSchema'];
$raw_toc    = array_column( $raw_tools, null, 'name' )['library_toc']['inputSchema'];
mcp_assert( isset( $raw_upload['$defs'], $raw_update['$defs'] ), 'Upload and update schemas should reuse repeated branch properties through local $defs.' );
mcp_assert( false === strpos( (string) wp_json_encode( $raw_toc ), '"$ref"' ), 'TOC schemas should retain their provider-compatible self-contained shape without $ref.' );
foreach ( $raw_tools as $raw_tool ) {
	if ( isset( $raw_tool['inputSchema']['$defs'] ) ) {
		$encoded = (string) wp_json_encode( $raw_tool['inputSchema']['$defs'] );
		preg_match_all( '/"\$ref":"([^"]+)"/', $encoded, $refs );
		foreach ( $refs[1] as $ref ) {
			mcp_assert( 0 === strpos( str_replace( '\\/', '/', $ref ), '#/$defs/' ), 'Only local $defs references are allowed in a tool schema.' );
		}
	}
}

$get_schema    = $tools_by_name['library_get']['inputSchema'];
$list_schema   = $tools_by_name['library_list']['inputSchema'];
$search_schema = $tools_by_name['library_search']['inputSchema'];
$create_schema = $tools_by_name['library_create']['inputSchema'];
$delete_schema = $tools_by_name['library_delete']['inputSchema'];
$update_schema = $tools_by_name['library_update']['inputSchema'];

foreach ( array( $get_schema, $list_schema, $search_schema ) as $read_schema ) {
	$encoded = (string) wp_json_encode( $read_schema );
	mcp_assert( false === strpos( $encoded, '"term_name"' ) && false === strpos( $encoded, '"data"' ), 'Read schemas should not publish term aliases or a data payload.' );
}
mcp_assert( isset( mcp_schema_variant_for_resource( $get_schema, 'item' )['properties']['id'] ) && array( 'resource', 'id' ) === mcp_schema_variant_for_resource( $get_schema, 'item' )['required'], 'library_get item should require a positive id in its closed branch.' );
mcp_assert( isset( mcp_schema_variant_for_resource( $get_schema, 'author' )['properties']['slug'] ) && array( 'resource', 'slug' ) === mcp_schema_variant_for_resource( $get_schema, 'author' )['required'], 'library_get slug resources should require slug.' );
mcp_assert( ! isset( mcp_schema_variant_for_resource( $get_schema, 'item' )['properties']['data'] ), 'library_get item should not advertise ignored write payloads.' );
mcp_assert( ! isset( mcp_schema_variant_for_resource( $get_schema, 'capabilities' )['properties']['params'] ), 'library_get capabilities should not advertise ignored query parameters.' );
mcp_assert( array( 'resource', 'id' ) === mcp_schema_variant_for_resource( $list_schema, 'user_bookmarks' )['required'], 'library_list user_bookmarks should require its user id.' );
mcp_assert( array( 'resource', 'taxonomy' ) === mcp_schema_variant_for_resource( $list_schema, 'terms' )['required'], 'library_list terms should require taxonomy.' );
mcp_assert( ! isset( mcp_schema_variant_for_resource( $list_schema, 'authors' )['properties']['filters'] ), 'library_list filters should live only on the items branch.' );
mcp_assert( in_array( 'language', mcp_schema_variant_for_resource( $create_schema, 'localization' )['required'], true ) && in_array( 'source_language', mcp_schema_variant_for_resource( $create_schema, 'localization' )['required'], true ) && array( 'resource', 'data' ) === mcp_schema_variant_for_resource( $create_schema, 'item' )['required'], 'library_create should publish per-resource required fields while keeping legacy item creates compact.' );
mcp_assert( ! isset( mcp_schema_variant_for_resource( $create_schema, 'item' )['properties']['data']['properties']['term_name'] ), 'Term aliases should appear only in a term branch.' );
mcp_assert( isset( mcp_schema_variant_for_resource( $create_schema, 'term' )['properties']['data']['properties']['term_name'] ), 'The term create branch should retain legacy term aliases.' );
mcp_assert( array( 'resource', 'taxonomy', 'id' ) === mcp_schema_variant_for_resource( $delete_schema, 'term' )['required'] && ! isset( mcp_schema_variant_for_resource( $delete_schema, 'item' )['properties']['data'] ), 'library_delete should express per-resource identity and drop unused data on non-share deletes.' );
mcp_assert( array( 'resource', 'id', 'data' ) === mcp_schema_variant_for_resource( $update_schema, 'item' )['required'] && ! in_array( 'language', array_keys( mcp_schema_variant_for_resource( $update_schema, 'item' )['properties'] ), true ), 'library_update item should require id and data without foreign localization fields.' );
mcp_assert( array_key_exists( 'taxonomy', mcp_schema_variant_for_resource( $update_schema, 'term' )['properties'] ) && array( 'resource', 'taxonomy', 'id', 'data' ) === mcp_schema_variant_for_resource( $update_schema, 'term' )['required'], 'library_update term should require taxonomy and id.' );
mcp_assert( ! isset( mcp_schema_variant_for_resource( $update_schema, 'item_patch' )['properties']['data']['properties']['term_name'] ), 'Non-term update branches should not advertise term aliases.' );

$translation_selector = $tools_by_name['library_translation_runs']['inputSchema']['properties']['selector'];
mcp_assert( false === $translation_selector['additionalProperties'] && false !== strpos( $translation_selector['description'], 'MCP.md' ), 'The translation-run selector should be a closed typed object that names MCP.md.' );
mcp_assert( array( 'missing', 'source_changed', 'unchecked' ) === $translation_selector['properties']['states']['items']['enum'] && 'integer' === $translation_selector['properties']['limit']['type'] && 200 === $translation_selector['properties']['limit']['maximum'], 'The translation-run selector should publish finite states and bounded limit.' );
mcp_assert( isset( $translation_selector['properties']['within']['pattern'], $translation_selector['properties']['since']['pattern'], $translation_selector['properties']['made_by_run']['pattern'] ), 'The translation-run selector should type within, since and made_by_run.' );

$issue_branch = mcp_schema_variant_for_resource( $create_schema, 'periodical_issue' );
mcp_assert( array( 'resource', 'data', 'dry_run', 'response' ) === array_keys( $issue_branch['properties'] ) && array( 'resource', 'data' ) === $issue_branch['required'], 'A new periodical issue takes only its data, dry_run and response.' );
mcp_assert( false === $issue_branch['properties']['data']['additionalProperties'] && array( 'periodical_id', 'key', 'date' ) === $issue_branch['properties']['data']['required'], 'The data of a new periodical issue should be closed.' );
mcp_assert( array( 'periodical_id', 'key', 'date', 'volume', 'number', 'title', 'description', 'publisher', 'issn', 'language_code', 'status', 'version_id', 'allow_same_number' ) === array_keys( $issue_branch['properties']['data']['properties'] ), 'A new periodical issue publishes exactly its keys.' );

$preview_schema = $tools_by_name['library_preview']['inputSchema'];
mcp_assert( in_array( 'library_translation_runs', $preview_schema['properties']['tool']['enum'], true ) && in_array( 'library_create', $preview_schema['properties']['tool']['enum'], true ), 'library_preview should derive its tool enum from the single preview-target list.' );

mcp_assert( false !== strpos( $tools_by_name['library_translation_runs']['description'], 'data-only shape' ) && false !== strpos( $tools_by_name['library_translation_review']['description'], 'data-only shape' ), 'The two data-only translation tools should state their result shape in their descriptions.' );

$invalid_extra_calls = array(
	array( 'library_get', array( 'resource' => 'item', 'id' => 42, 'language' => 'pl' ) ),
	array( 'library_get', array( 'resource' => 'item', 'id' => 42, 'data' => array( 'title' => 'ignored' ) ) ),
	array( 'library_list', array( 'resource' => 'items', 'data' => array() ) ),
	array( 'library_list', array( 'resource' => 'items', 'taxonomy' => 'type' ) ),
	array( 'library_search', array( 'resource' => 'items', 'params' => array( 'term' => 'x' ), 'taxonomy' => 'type' ) ),
	array( 'library_create', array( 'resource' => 'item', 'taxonomy' => 'type', 'data' => array( 'title' => 'T' ) ) ),
	array( 'library_update', array( 'resource' => 'item', 'id' => 42, 'version_id' => 5, 'data' => array( 'title' => 'T' ) ) ),
	array( 'library_delete', array( 'resource' => 'term', 'taxonomy' => 'type', 'id' => 4, 'language' => 'en' ) ),
	array( 'library_delete', array( 'resource' => 'author', 'slug' => 'ada', 'data' => array() ) ),
);
foreach ( $invalid_extra_calls as $index => $invalid_call ) {
	$invalid_response = $server->handle_post(
		mcp_request(
			array(
				'jsonrpc' => '2.0',
				'id'      => 'unsupported-argument-' . $index,
				'method'  => 'tools/call',
				'params'  => array(
					'name'      => $invalid_call[0],
					'arguments' => $invalid_call[1],
				),
			)
		)
	);
	$invalid_result = $invalid_response->get_data()['result'];
	mcp_assert( true === $invalid_result['isError'] && 'free_library_mcp_invalid_arguments' === $invalid_result['structuredContent']['data']['code'], 'Unused top-level arguments should be rejected with invalid_arguments for ' . $invalid_call[0] . '.' );
}

mcp_assert( 13 === count( Free_Library_MCP_Operation_Manifest::file_commands() ) && 14 === count( Free_Library_MCP_Operation_Manifest::file_actions() ) && 14 === count( Free_Library_MCP_Operation_Manifest::preview_targets() ), 'File-command and preview-target lists should come from the single manifest constants.' );

fwrite( STDOUT, "MCP schema contract tests passed.\n" );

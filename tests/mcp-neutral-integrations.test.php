<?php
/**
 * Neutral-install MCP listing: provider-dependent tools and branches are hidden.
 *
 * @package FreeLibraryTests
 */

require __DIR__ . '/mcp-server.test.php';

class MCP_Neutral_Integration_Server extends Free_Library_MCP_Server {
	protected function google_drive_tools_available(): bool {
		return false;
	}
	protected function youtube_tools_available(): bool {
		return false;
	}
	protected function activity_tools_available(): bool {
		return false;
	}
}

$neutral_server = new MCP_Neutral_Integration_Server();
$neutral_tools  = array_column( $neutral_server->get_tools(), null, 'name' );

mcp_assert( ! isset( $neutral_tools['library_private_pdf_import'] ), 'The private PDF import tool requires Google Drive staging and should be hidden without it.' );
mcp_assert( isset( $neutral_tools['library_upload'], $neutral_tools['library_update'], $neutral_tools['library_get'] ), 'Local MCP tools should remain listed on a neutral installation.' );

$neutral_upload_actions = mcp_branch_selector_values( $neutral_tools['library_upload'], 'action' );
foreach ( array( 'gdrive_upload_url', 'process_gdrive_file', 'youtube_upload_url' ) as $provider_action ) {
	mcp_assert( ! in_array( $provider_action, $neutral_upload_actions, true ), 'The upload action ' . $provider_action . ' should not be advertised without its provider.' );
}
foreach ( array( 'generate_previews', 'cleanup_previews', 'generate_item_pdf_cover', 'cancel_staged_file', 'rename_item_file', 'attach_staged_epub', 'trash_item_file', 'restore_item_file', 'purge_item_file', 'replace_item_epub', 'rollback_item_epub', 'withdraw_item_file', 'reinstate_item_file' ) as $local_action ) {
	mcp_assert( in_array( $local_action, $neutral_upload_actions, true ), 'The local upload action ' . $local_action . ' should remain advertised.' );
}

$neutral_update_resources = mcp_branch_selector_values( $neutral_tools['library_update'], 'resource' );
$neutral_update_root      = $neutral_tools['library_update']['inputSchema']['properties']['resource']['enum'];
sort( $neutral_update_resources );
sort( $neutral_update_root );
mcp_assert( $neutral_update_root === $neutral_update_resources, 'The root update resource enum should equal the branches kept in a neutral listing.' );
mcp_assert( ! in_array( 'item_activity', $neutral_update_resources, true ), 'Item activity publication requires BuddyPress and should be hidden without it.' );
foreach ( array( 'item_patch', 'item_relations', 'bibliography', 'localization', 'bookmark' ) as $local_update ) {
	mcp_assert( in_array( $local_update, $neutral_update_resources, true ), 'The local update resource ' . $local_update . ' should remain advertised.' );
}

$manifest = $neutral_server->get_capability_manifest();
mcp_assert( false === $manifest['features']['isolated_item_activity'], 'The capability manifest should not claim isolated item activity when the host cannot publish it.' );
mcp_assert( '4' === $manifest['contract_version'], 'Provider filtering is a listing view; the contract identity stays the complete static set.' );

$integrated_server = $server->get_tools();
$integrated_upload = array_column( $integrated_server, null, 'name' )['library_upload'];
mcp_assert( in_array( 'gdrive_upload_url', mcp_branch_selector_values( $integrated_upload, 'action' ), true ), 'The default fixture world should still advertise the Drive upload branch.' );
mcp_assert( true === $server->get_capability_manifest()['features']['isolated_item_activity'], 'The default fixture world should still advertise isolated item activity.' );

fwrite( STDOUT, "MCP neutral integration tests passed.\n" );

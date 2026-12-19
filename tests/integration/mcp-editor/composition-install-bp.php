<?php
/**
 * Install the real BuddyPress schema in the isolated composition lane.
 *
 * @package FreeLibrary
 */

define( 'MCP_EDITOR_OAUTH_HELPERS_ONLY', true );
require __DIR__ . '/oauth-acceptance.php';

try {
	if ( '1' !== getenv( 'MCP_EDITOR_COMPOSITION' ) || ! defined( 'BP_VERSION' ) || '14.5.2' !== BP_VERSION ) {
		throw new RuntimeException( 'The pinned composition runtime is required.' );
	}
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	require_once WP_PLUGIN_DIR . '/buddypress/bp-core/bp-core-update.php';
	require_once WP_PLUGIN_DIR . '/buddypress/bp-core/admin/bp-core-admin-schema.php';
	$components = array(
		'members'  => 1,
		'groups'   => 1,
		'activity' => 1,
		'settings' => 1,
	);
	update_option( 'bp-active-components', $components );
	bp_core_install( $components );
	bp_version_bump();
	mcp_editor_oauth_assert( function_exists( 'bp_pre_schema_upgrade' ), 'composition_real_group_schema_installer' );
	printf( "PASS mcp_editor.composition_buddypress assertions=%d\n", (int) $GLOBALS['mcp_editor_oauth_assertions'] );
} catch ( Throwable $error ) {
	// Fixed diagnostics exclude provider values, user data and credentials.
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Isolated CLI result only.
	fwrite( STDERR, "BLOCKED mcp_editor.composition_buddypress installation_failed\n" );
	exit( 2 );
}

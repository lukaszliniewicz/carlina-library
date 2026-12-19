<?php
/**
 * Real Google Drive/YouTube availability predicates, exercised both ways.
 *
 * The default MCP fixture overrides the predicates. This test installs small
 * provider doubles and uses the unmodified server, so the class, instance and
 * authorization checks themselves are covered.
 *
 * @package FreeLibraryTests
 */

require __DIR__ . '/mcp-server.test.php';

if ( ! class_exists( 'Free_Library_Google_Drive_API' ) ) {
	class Free_Library_Google_Drive_API {
		public static function instance() {
			return new self();
		}
		public function is_authorized() {
			return (bool) $GLOBALS['mcp_test_drive_authorized'];
		}
	}
}
if ( ! class_exists( 'Free_Library_YouTube_API' ) ) {
	class Free_Library_YouTube_API {
		public static function instance() {
			return new self();
		}
		public function is_authorized() {
			return (bool) $GLOBALS['mcp_test_youtube_authorized'];
		}
	}
}

$read_tools = static fn() => array_column( ( new Free_Library_MCP_Server() )->get_tools(), null, 'name' );

$GLOBALS['mcp_test_drive_authorized']   = true;
$GLOBALS['mcp_test_youtube_authorized'] = true;
$authorized_tools                      = $read_tools();
mcp_assert( isset( $authorized_tools['library_private_pdf_import'] ), 'An authorized Drive double should keep the private PDF tool.' );
$authorized_actions = mcp_branch_selector_values( $authorized_tools['library_upload'], 'action' );
mcp_assert( in_array( 'gdrive_upload_url', $authorized_actions, true ) && in_array( 'youtube_upload_url', $authorized_actions, true ), 'Authorized provider doubles should keep both upload branches.' );

$GLOBALS['mcp_test_drive_authorized']   = false;
$GLOBALS['mcp_test_youtube_authorized'] = true;
$drive_off_tools                       = $read_tools();
$drive_off_actions                     = mcp_branch_selector_values( $drive_off_tools['library_upload'], 'action' );
mcp_assert( ! isset( $drive_off_tools['library_private_pdf_import'] ), 'The real Drive predicate should hide private PDF import when Drive is unauthorized.' );
mcp_assert( ! in_array( 'gdrive_upload_url', $drive_off_actions, true ) && ! in_array( 'process_gdrive_file', $drive_off_actions, true ), 'The real Drive predicate should hide both Drive upload actions.' );
mcp_assert( in_array( 'youtube_upload_url', $drive_off_actions, true ), 'YouTube should stay when only Drive is unauthorized.' );

$GLOBALS['mcp_test_drive_authorized']   = true;
$GLOBALS['mcp_test_youtube_authorized'] = false;
$youtube_off_tools                     = $read_tools();
$youtube_off_actions                   = mcp_branch_selector_values( $youtube_off_tools['library_upload'], 'action' );
mcp_assert( ! in_array( 'youtube_upload_url', $youtube_off_actions, true ) && in_array( 'generate_previews', $youtube_off_actions, true ), 'The real YouTube predicate should remove only the YouTube action from its shared branch.' );
mcp_assert( in_array( 'gdrive_upload_url', $youtube_off_actions, true ), 'Drive should stay when only YouTube is unauthorized.' );

fwrite( STDOUT, "MCP provider availability tests passed.\n" );

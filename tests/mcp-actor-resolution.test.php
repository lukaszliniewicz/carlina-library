<?php
/**
 * OAuth actor resolution with no signed-in WordPress global user.
 *
 * @package FreeLibraryTests
 */

require __DIR__ . '/mcp-server.test.php';

if ( ! class_exists( 'WpMcpConnect\\Contracts\\VerifiedRequestContextV1' ) ) {
	eval( 'namespace WpMcpConnect\\Contracts; class VerifiedRequestContextV1 { public function __construct( private int $actor ) {} public function actorId(): int { return $this->actor; } }' );
}
if ( ! class_exists( 'WP_User' ) ) {
	class WP_User {
		public int $ID;
		public string $user_login;

		public function __construct( int $id ) {
			$this->ID         = $id;
			$this->user_login = 'actor-' . $id;
		}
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

class MCP_Actor_Test_Server extends Free_Library_MCP_Server {
	public function expose_actor_id(): int {
		return $this->resolve_actor_id();
	}
}

$GLOBALS['mcp_test_current_user_id']     = 0;
$GLOBALS['mcp_test_manage_options']      = false;
$GLOBALS['mcp_test_edit_others_posts']   = false;
$GLOBALS['mcp_test_approved']            = true;
$GLOBALS['mcp_test_approved_actor_ids']  = array( 9 );
$GLOBALS['mcp_test_translation_runs']    = true;
$GLOBALS['mcp_test_review_enabled']      = true;

$actor_server = new MCP_Actor_Test_Server();
$context      = new \WpMcpConnect\Contracts\VerifiedRequestContextV1( 9 );
$observed     = Free_Library_OAuth_Context::run(
	$context,
	static function () use ( $actor_server ) {
		return array(
			'actor' => $actor_server->expose_actor_id(),
			'tools' => array_column( $actor_server->get_tools(), 'name' ),
		);
	}
);
mcp_assert( 9 === $observed['actor'], 'OAuth calls should resolve the verified actor rather than the zero global WordPress user.' );
mcp_assert( in_array( 'library_translation_runs', $observed['tools'], true ), 'library_translation_runs should be listed for an OAuth approved editor when the global user is 0.' );
mcp_assert( in_array( 'library_translation_review', $observed['tools'], true ), 'library_translation_review should be listed for an OAuth approved editor when the global user is 0.' );

$GLOBALS['mcp_test_current_user_id']    = 7;
$GLOBALS['mcp_test_manage_options']     = true;
$GLOBALS['mcp_test_approved_actor_ids'] = array();

fwrite( STDOUT, "MCP actor resolution tests passed.\n" );

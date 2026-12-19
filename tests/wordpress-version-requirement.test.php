<?php
/**
 * WordPress minimum-version declaration and graceful old-version notice.
 *
 * @package FreeLibraryTests
 */

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );

$GLOBALS['wp_version']                  = '6.8';
$GLOBALS['wordpress_version_actions']   = array();
$GLOBALS['wordpress_version_can_admin'] = true;

function add_action( $hook, $callback, $priority = 10, $accepted_args = 1 ) {
	$GLOBALS['wordpress_version_actions'][] = array( $hook, $callback, $priority, $accepted_args );
	return true;
}

function current_user_can( $capability ) {
	return 'activate_plugins' === $capability && $GLOBALS['wordpress_version_can_admin'];
}

function esc_html( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}

function __( $text, $domain = null ) {
	return $text;
}

function wordpress_version_assert( $condition, $message ) {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

$plugin_source = file_get_contents( __DIR__ . '/../free-library/free-library.php' );
wordpress_version_assert( is_string( $plugin_source ), 'The plugin bootstrap must be readable.' );
wordpress_version_assert( 1 === preg_match( '/^ \* Requires at least: 6\.9$/m', $plugin_source ), 'The plugin header must declare WordPress 6.9.' );
wordpress_version_assert( 1 === preg_match( '/^ \* Requires PHP: 8\.2$/m', $plugin_source ), 'The plugin header must keep its PHP requirement.' );
wordpress_version_assert( 1 === preg_match( "/version_compare\( \(string\) \( \\\$GLOBALS\['wp_version'\] \?\? '0' \), '6\.9', '<' \)/", $plugin_source ), 'The bootstrap must compare the runtime WordPress version against 6.9.' );

require __DIR__ . '/../free-library/free-library.php';

wordpress_version_assert( ! defined( 'FREE_LIBRARY_VERSION' ), 'An older WordPress must stop before plugin constants.' );
wordpress_version_assert( ! defined( 'FREE_LIBRARY_PLUGIN_DIR' ) && ! defined( 'FREE_LIBRARY_PREFIX' ), 'An older WordPress must not initialize the plugin runtime.' );
$registered = array_column( $GLOBALS['wordpress_version_actions'], 0 );
wordpress_version_assert( array( 'admin_notices', 'network_admin_notices' ) === $registered, 'An older WordPress must register only the administrator notices.' );
$notice = $GLOBALS['wordpress_version_actions'][0][1];
wordpress_version_assert( is_callable( $notice ), 'The registered notice must be callable.' );

ob_start();
$notice();
$rendered = (string) ob_get_clean();
wordpress_version_assert( false !== strpos( $rendered, '6.8' ) && false !== strpos( $rendered, '6.9' ) && false !== strpos( $rendered, 'notice notice-error' ), 'The notice must state the installed and required versions as an error.' );

$GLOBALS['wordpress_version_can_admin'] = false;
ob_start();
$notice();
$hidden = (string) ob_get_clean();
wordpress_version_assert( '' === $hidden, 'The notice must stay hidden from users who cannot administer plugins.' );

echo "WordPress version requirement contract passed.\n";

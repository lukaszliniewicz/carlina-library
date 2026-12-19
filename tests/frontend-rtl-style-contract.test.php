<?php // phpcs:ignore WordPress.Files.FileName.NotHyphenatedLowercase -- Keep the fixed dotted contract-test filename.
// phpcs:disable Universal.Files.SeparateFunctionsFromOO.Mixed -- This fixture must declare its WordPress stubs and driver in one file.

/**
 * Verify that the app stylesheet declares WordPress's RTL replacement.
 *
 * The build emits build/index-rtl.css; without wp_style_add_data( 'rtl',
 * 'replace' ) WordPress keeps serving the LTR sheet in an RTL locale, and the
 * shadow root clones whichever one was served.
 *
 * @package Free_Library
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', dirname( __DIR__ ) . DIRECTORY_SEPARATOR );
}
if ( ! defined( 'FREE_LIBRARY_PLUGIN_URL' ) ) {
	define( 'FREE_LIBRARY_PLUGIN_URL', 'https://library.example/wp-content/plugins/free-library/' );
}

$GLOBALS['rtl_registered_styles'] = array();
$GLOBALS['rtl_style_data']        = array();

/* phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- The actual assets class requires these exact WordPress functions in this standalone fixture. */
/**
 * Record a registered stylesheet.
 *
 * @param string $handle Stylesheet handle.
 * @param string $src    Stylesheet URL.
 * @return void
 */
function wp_register_style( $handle, $src = '', $deps = array(), $version = false ) {
	$GLOBALS['rtl_registered_styles'][] = array( $handle, $src );
}

/**
 * Record style metadata such as the RTL replacement.
 *
 * @param string $handle Stylesheet handle.
 * @param string $key    Metadata key.
 * @param string $value  Metadata value.
 * @return void
 */
function wp_style_add_data( $handle, $key, $value ) {
	$GLOBALS['rtl_style_data'][] = array( $handle, $key, $value );
}
/* phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound */

require_once dirname( __DIR__ ) . '/free-library/includes/class-free-library-frontend-assets.php';

/**
 * Assert one expected value without a test framework.
 *
 * @param mixed  $expected Expected value.
 * @param mixed  $actual   Actual value.
 * @param string $label    Failure context.
 * @return void
 */
function frontend_rtl_assert_same( $expected, $actual, string $label ): void {
	if ( $expected === $actual ) {
		return;
	}

	fwrite( STDERR, 'FAIL: ' . $label . ' (expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ")\n" ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- Standalone fixture diagnostics only.
	exit( 1 );
}

( new ReflectionMethod( 'Free_Library_Frontend_Assets', 'register_app_style' ) )->invoke( null, '9.9.9' );

frontend_rtl_assert_same(
	array( array( 'free-library-react', FREE_LIBRARY_PLUGIN_URL . 'build/index.css' ) ),
	$GLOBALS['rtl_registered_styles'],
	'The app stylesheet is registered once by its handle and built URL.'
);
frontend_rtl_assert_same(
	array( array( 'free-library-react', 'rtl', 'replace' ) ),
	$GLOBALS['rtl_style_data'],
	'The app stylesheet declares the RTL replacement WordPress swaps in.'
);
frontend_rtl_assert_same(
	true,
	is_file( dirname( __DIR__ ) . '/free-library/build/index-rtl.css' ),
	'The built RTL stylesheet the declaration points at exists.'
);

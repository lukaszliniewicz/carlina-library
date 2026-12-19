<?php
/**
 * Native display registration: explicit authority and public installation identity.
 *
 * @package FreeLibrary
 */

define( 'ABSPATH', __DIR__ );
define( 'FREE_LIBRARY_VERSION', 'test' );
define( 'FREE_LIBRARY_PLUGIN_URL', 'https://library.example.test/wp-content/plugins/free-library/' );
$registered = array();
$localized  = array();
$appearance = array( 'owner' => null );
/**
 * Stub hook registration.
 *
 * @param mixed ...$args Hook arguments.
 */
function add_action( ...$args ) {
	unset( $args );
}
/**
 * Check the registered script.
 *
 * @param string $handle Handle.
 * @param string $status Status.
 * @return bool
 */
function wp_script_is( $handle, $status ) {
	global $registered;
	return 'registered' === $status && isset( $registered[ $handle ] );
}
/**
 * Capture registration.
 *
 * @param string $handle Handle.
 * @param string $url URL.
 * @param array  $dependencies Dependencies.
 * @param string $version Version.
 * @param bool   $footer Footer flag.
 */
function wp_register_script( $handle, $url, $dependencies, $version, $footer ) {
	global $registered;
	$registered[ $handle ] = array(
		'url'          => $url,
		'dependencies' => $dependencies,
		'version'      => $version,
		'footer'       => $footer,
	);
}
/**
 * Capture public configuration.
 *
 * @param string $handle Handle.
 * @param string $name Object.
 * @param array  $value Configuration.
 */
function wp_localize_script( $handle, $name, $value ) {
	global $localized;
	$localized[ $handle ] = array(
		'name'  => $name,
		'value' => $value,
	);
}
/**
 * Return the installation URL.
 *
 * @param string $path Relative path.
 * @return string
 */
function home_url( $path ) {
	return 'https://library.example.test/cms/' . ltrim( $path, '/' );
}
/**
 * Resolve the plugin directory.
 *
 * @param string $path Plugin file.
 * @return string
 * @throws RuntimeException Unexpected plugin path.
 */
function plugin_dir_url( $path ) {
	if ( 'free-library.php' !== basename( $path ) ) {
		throw new RuntimeException( 'Unexpected plugin path.' );
	}
	return FREE_LIBRARY_PLUGIN_URL;
}
/** Stub delivery: the fixture supplies its owner state explicitly. */
function iarf_appearance_v1_deliver() {}
/**
 * Return the authoritative owner state.
 *
 * @return array
 */
function &iarf_appearance_v1_state() {
	global $appearance;
	return $appearance;
}
require __DIR__ . '/../free-library/includes/class-free-library-appearance.php';
foreach ( array( 'allowed', 'functional-consent', 'denied', 'unknown', null ) as $policy ) {
	$registered = array();
	$appearance = array( 'owner' => null === $policy ? null : array( 'policy' => $policy ) );
	free_library_register_display_assets();
	$expected = in_array( $policy, array( 'allowed', 'functional-consent', 'denied' ), true ) ? $policy : 'denied';
	if ( array(
		'installationUrl' => home_url( '/' ),
		'storagePolicy'   => $expected,
	) !== $localized['free-library-display']['value']
		|| 'freeLibraryDisplaySettings' !== $localized['free-library-display']['name']
		|| array() !== $registered['free-library-display']['dependencies']
		|| false !== $registered['free-library-display']['footer'] ) {
		throw new RuntimeException( 'Display asset contract failed.' );
	}
}
echo "Display asset policy/installation/head registration checks passed.\n";

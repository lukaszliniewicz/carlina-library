<?php
/**
 * Register Library's packaged appearance v1 provider.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Register the verified shared appearance provider. */
function free_library_register_appearance_v1(): void {
	$directory = __DIR__ . '/appearance-v1/';
	$manifest  = $directory . 'manifest.json';
	$script    = $directory . 'bootstrap.js';
	$provider  = $directory . 'provider.php';
	if ( ! is_file( $manifest ) || ! is_file( $script ) || ! is_file( $provider ) ) {
		return;
	}
	$manifest_json = file_get_contents( $manifest );
	$data          = is_string( $manifest_json ) ? json_decode( $manifest_json, true ) : null;
	$hash          = is_array( $data ) ? ( $data['files']['bootstrap.js'] ?? null ) : null;
	$actual_hash   = hash_file( 'sha256', $script );
	if ( '1.0.0' !== ( $data['contract'] ?? null ) || ! is_string( $hash )
		|| ! preg_match( '/^[a-f0-9]{64}$/D', $hash ) || ! is_string( $actual_hash ) || ! hash_equals( $hash, $actual_hash ) ) {
		return;
	}
	require_once $provider;
	if ( ! function_exists( 'iarf_appearance_v1_register' ) ) {
		return;
	}
	iarf_appearance_v1_register(
		array(
			'id'            => 'free-library',
			'role'          => 'product',
			'contract'      => '1.0.0',
			'assetUrl'      => plugin_dir_url( dirname( __DIR__ ) . '/free-library.php' ) . 'includes/appearance-v1/bootstrap.js',
			'assetHash'     => $hash,
			'storagePolicy' => 'allowed',
		)
	);
}
add_action( 'plugins_loaded', 'free_library_register_appearance_v1', 0 );

/** Register a dependency-free Library display bootstrap with explicit storage authority. */
function free_library_register_display_assets(): void {
	if ( wp_script_is( 'free-library-display', 'registered' ) ) {
		return;
	}
	$policy = 'denied';
	if ( function_exists( 'iarf_appearance_v1_deliver' ) && function_exists( 'iarf_appearance_v1_state' ) ) {
		iarf_appearance_v1_deliver();
		$state     = &iarf_appearance_v1_state();
		$candidate = $state['owner']['policy'] ?? null;
		if ( in_array( $candidate, array( 'allowed', 'functional-consent', 'denied' ), true ) ) {
			$policy = $candidate;
		}
	}
	$asset_path = dirname( __DIR__ ) . '/build/display.asset.php';
	$asset      = is_file( $asset_path ) ? include $asset_path : array();
	$version    = is_array( $asset ) && is_string( $asset['version'] ?? null ) ? $asset['version'] : FREE_LIBRARY_VERSION;
	wp_register_script( 'free-library-display', plugin_dir_url( dirname( __DIR__ ) . '/free-library.php' ) . 'build/display.js', array(), $version, false );
	wp_localize_script(
		'free-library-display',
		'freeLibraryDisplaySettings',
		array(
			'installationUrl' => home_url( '/' ),
			'storagePolicy'   => $policy,
		)
	);
}

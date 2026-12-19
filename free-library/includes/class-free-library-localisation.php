<?php
/**
 * Library-owned locale metadata and Jed catalogue delivery.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$free_library_locale_helper = __DIR__ . '/appearance-v1/locale.php';
if ( is_file( $free_library_locale_helper ) ) {
	require_once $free_library_locale_helper;
}

/**
 * Register locale delivery for the active Library scripts.
 *
 * @param array<int,string> $handles Active script handles.
 * @return void
 */
function free_library_register_locale_scripts_v1( array $handles ): void {
	if ( function_exists( 'iarf_locale_register_scripts_v1' ) ) {
		iarf_locale_register_scripts_v1( $handles, 'free-library', dirname( __DIR__ ) . '/languages' );
	}
}

/**
 * Name the script handles whose translations are served as a file.
 *
 * @param string|null $handle Handle to record, or null to only read.
 * @return array<string,true> Handles served as a file.
 */
function free_library_script_translation_files_v1( ?string $handle = null ): array {
	static $served = array();
	if ( null !== $handle ) {
		$served[ $handle ] = true;
	}
	return $served;
}

/**
 * Keep core from inlining the catalogue of a script that has its own file.
 *
 * @param mixed  $translations Translations already supplied, or null.
 * @param mixed  $file         Catalogue file core would read.
 * @param mixed  $handle       Script handle.
 * @param mixed  $domain       Text domain.
 * @return mixed False for a served handle, otherwise the translations unchanged.
 */
function free_library_skip_inline_translations_v1( $translations, $file, $handle, $domain ) {
	unset( $file );
	if ( 'free-library' === $domain && is_string( $handle ) && isset( free_library_script_translation_files_v1()[ $handle ] ) ) {
		return false;
	}
	return $translations;
}

/**
 * Serve a script's JavaScript catalogue as a versioned file instead of inline.
 *
 * Core prints the whole catalogue into every page that prints the script, so a
 * translated page carried 143 KB or more of it each time. The build writes the
 * same call as a file beside the JSON; the page links to it, the browser keeps
 * it until the file changes, and the address carries the plugin version and a
 * hash of the file. Without the file (a locale with no catalogue, or a build
 * that has not made it) core's inline delivery stands.
 *
 * @param string $handle Registered script handle.
 * @return void
 */
function free_library_serve_script_translations_as_file_v1( string $handle ): void {
	if ( ! function_exists( 'iarf_locale_selected_v1' ) || ! wp_script_is( $handle, 'registered' ) ) {
		return;
	}
	$relative = 'languages/free-library-' . iarf_locale_selected_v1() . '-' . $handle . '.js';
	$path     = FREE_LIBRARY_PLUGIN_DIR . $relative;
	$hash     = is_file( $path ) ? md5_file( $path ) : false;
	$script   = wp_scripts()->query( $handle, 'registered' );
	if ( false === $hash || ! $script instanceof _WP_Dependency ) {
		return;
	}
	$file_handle = $handle . '-i18n';
	wp_register_script( $file_handle, FREE_LIBRARY_PLUGIN_URL . $relative, array( 'wp-i18n' ), FREE_LIBRARY_VERSION . '.' . substr( $hash, 0, 8 ), true );
	if ( ! in_array( $file_handle, $script->deps, true ) ) {
		$script->deps[] = $file_handle;
	}
	free_library_script_translation_files_v1( $handle );
	add_filter( 'pre_load_script_translations', 'free_library_skip_inline_translations_v1', 10, 4 );
}

/**
 * Register the Library domain without requiring another plugin.
 *
 * @return void
 */
function free_library_register_locale_domain_v1(): void {
	if ( function_exists( 'iarf_locale_register_domain_v1' ) ) {
		iarf_locale_register_domain_v1( 'free-library', dirname( __DIR__ ) . '/languages' );
	}
}
add_action( 'init', 'free_library_register_locale_domain_v1', 0 );

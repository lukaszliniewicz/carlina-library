<?php
// phpcs:ignoreFile WordPress.Files.FileName.NotHyphenatedLowercase -- Standalone contract fixture path is fixed by the PHP contract runner.
/**
 * Older shared-helper revisions must switch every equivalent feature off.
 *
 * @package FreeLibrary
 */

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );

$GLOBALS['revision_options'] = array(
	'free_library_public_content_languages' => array( 'pl' ),
);

final class IARF_Public_Equivalents_V1 {
	public const REVISION = 0;
}

function free_library_localization_feature_enabled() {
	return true;
}
function free_library_get_languages() {
	return array( 'pl' => 'Polski' );
}
function get_option( $name, $default = false ) {
	return $GLOBALS['revision_options'][ $name ] ?? $default;
}
function apply_filters( $hook, $value ) {
	unset( $hook );
	return $value;
}

require_once dirname( __DIR__ ) . '/free-library/includes/class-free-library-public-equivalents.php';

$fail = static function ( string $message ): void {
	fwrite( STDERR, "FAIL: {$message}\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Standalone contract fixture writes failures to STDERR.
	exit( 1 );
};

if ( true === Free_Library_Public_Equivalents::helper_ready() ) {
	$fail( 'A revision-0 helper is not ready.' );
}
if ( array() !== free_library_public_content_languages() ) {
	$fail( 'The launch set is empty with a revision-0 helper.' );
}
if ( array() !== Free_Library_Public_Equivalents::for_item( array( 'id' => 1, 'slug' => 'alpha' ) ) ) {
	$fail( 'An older revision produces no equivalents.' );
}

fwrite( STDOUT, "Public equivalents revision gate: 3 assertions.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Standalone contract fixture prints its summary.

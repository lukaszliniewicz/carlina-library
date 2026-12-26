<?php
/**
 * The real free_library_audio_format_for_version() for suites that stand in for
 * the other helpers and so cannot load the helper file.
 *
 * @package FreeLibraryTests
 */

declare( strict_types=1 );

$audio_helper_source = (string) file_get_contents( dirname( __DIR__, 2 ) . '/free-library/includes/free-library-helpers.php' );
if ( 1 !== preg_match( '/^function free_library_audio_format_for_version\(.*?^}$/ms', $audio_helper_source, $audio_helper ) ) {
	throw new RuntimeException( 'The audio format helper was not found.' );
}
eval( $audio_helper[0] ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- The function's own source, from this repository.
unset( $audio_helper_source, $audio_helper );

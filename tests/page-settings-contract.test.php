<?php
/**
 * What the application expects among the settings of its page is written by the page.
 *
 * A setting that is only typed is always undefined, and whatever depends on it stays hidden. The tests of components
 * give the setting themselves, so they cannot notice.
 *
 * @package Free_Library
 */

declare( strict_types=1 );

$root = dirname( __DIR__ );
$read = static fn( string $path ): string => (string) file_get_contents( $root . '/' . $path );
if ( 1 !== preg_match( '/^export interface FreeLibrarySettings \{\n(.*?)^\}/ms', $read( 'src/types.ts' ), $found ) ) {
	fwrite( STDERR, "FAIL: The settings of the page are not described.\n" );
	exit( 1 );
}
preg_match_all( '/^ {4}(\w+)\??:/m', $found[1], $names );
$written = $read( 'free-library/includes/class-free-library-frontend-assets.php' );
// Pages that are not the library's own write these in addition.
$elsewhere = array(
	'shared'        => $read( 'free-library/includes/core/class-free-library-shared-page.php' ),
	'invited'       => $read( 'free-library/includes/core/class-free-library-invited-page.php' ),
	'catalogue_url' => $read( 'free-library/includes/class-free-library-shortcode.php' ),
);
$missing   = array_values( array_filter( $names[1], static fn( string $name ): bool => ! str_contains( $elsewhere[ $name ] ?? $written, "'" . $name . "'" ) ) );
if ( array() !== $missing || count( $names[1] ) < 40 ) {
	fwrite( STDERR, 'FAIL: Expected by the application and not written by the page: ' . implode( ', ', $missing ) . "\n" );
	exit( 1 );
}
echo 'Page settings contract passed (' . count( $names[1] ) . " settings).\n";

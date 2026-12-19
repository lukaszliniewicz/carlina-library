<?php
// phpcs:ignoreFile WordPress.Files.FileName.NotHyphenatedLowercase -- Standalone contract fixture path is fixed by the PHP contract runner.
/**
 * A coverless item keeps a null thumbnail through the read service.
 *
 * The real helper returns null when an item has no resolvable cover, so the
 * service seam must admit null instead of failing the whole read.
 *
 * @package FreeLibrary
 */

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'FREE_LIBRARY_PREFIX', 'free_library' );

function add_action( ...$args ) {}
function add_filter( ...$args ) {}
function __( $text, $domain = null ) { return (string) $text; }
function esc_html( $text ) { return (string) $text; }
function esc_attr( $text ) { return (string) $text; }
function apply_filters( $hook, $value ) { return $value; }
function get_option( $name, $default = false ) { return $default; }

require_once dirname( __DIR__ ) . '/free-library/includes/free-library-helpers.php';
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-item-read-service.php';

function coverless_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "Coverless thumbnail regression failed: {$message}\n" );
		exit( 1 );
	}
}

$coverless = (object) array( 'id' => 1, 'title' => 'No cover' );

// The real helper's contract: no item cover source means null, not an empty array.
coverless_assert( null === free_library_get_thumbnail_image_data( $coverless ), 'The real helper returns null for a coverless item.' );

$service = new Free_Library_Item_Read_Service();
$method  = new ReflectionMethod( $service, 'thumbnail_image_data' );
coverless_assert( $method->getReturnType()->allowsNull(), 'The read service admits the helper null instead of declaring an array.' );
coverless_assert( null === $method->invoke( $service, $coverless ), 'A coverless item resolves to null through the read service.' );
coverless_assert( null === $method->invoke( $service, (object) array( 'id' => 2, 'thumbnail_path' => '' ) ), 'An empty stored cover path resolves to null through the read service.' );

echo "Coverless thumbnail regression passed.\n";

<?php
/**
 * The item's statement of rights (ADR-0209) is kept in extra_data, which other
 * saves of an item write too. None of them may lose it, or write one.
 */

define( 'ABSPATH', __DIR__ );

final class WP_Error {
	public function __construct( public string $code = '', public string $message = '', public $data = null ) {}
}
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function __( $text ) { return $text; }
function wp_json_encode( $data ) { return json_encode( $data ); }
function sanitize_key( $key ) { return strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', (string) $key ) ); }
class WP_REST_Controller {}

$includes = __DIR__ . '/../free-library/includes/';
require_once $includes . 'core/class-free-library-recommendations.php';
require_once $includes . 'services/class-free-library-bibliography-service.php';
require_once $includes . 'services/class-free-library-item-write-service.php';
require_once $includes . 'services/class-free-library-item-file-service.php';
require_once $includes . 'services/class-free-library-periodical-cover-collage.php';
require_once $includes . 'services/class-free-library-item-read-service.php';

$count = 0;
function check( $condition, $message ) {
	global $count;
	++$count;
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}
function call( string $class, string $method, mixed ...$args ) {
	$object = ( new ReflectionClass( $class ) )->newInstanceWithoutConstructor();
	return ( new ReflectionMethod( $class, $method ) )->invoke( $object, ...$args );
}

$record = array( 'at' => '2026-01-01T00:00:00Z', 'by' => 7, 'through' => 'person' );
$rights = array( 'basis' => 'own', 'from' => '', 'date' => '', 'note' => '', 'recorded' => $record );
$forged = array( 'basis' => 'public_domain', 'recorded' => $record );
$stored = json_encode( array( 'rights' => $rights, 'edition' => '2' ) );
$kept   = static fn( $raw ): bool => $rights === Free_Library_Bibliography_Service::rights_from_extra( $raw );

// The main item form, also for children of a structure and internal writers.
$save = static fn( $previous, $prepared ) => call( 'Free_Library_Item_Write_Service', 'preserve_protected_bibliography_extra', $previous, $prepared );
foreach ( array( '{"edition":"3"}', '[]', '', null, '"text"', '7', '{broken', json_encode( array( 'rights' => $forged ) ) ) as $prepared ) {
	check( $kept( $save( $stored, $prepared ) ), 'form save keeps the statement: ' . var_export( $prepared, true ) );
}
foreach ( array( null, '', '{"edition":"2"}', '{broken' ) as $previous ) {
	$saved = $save( $previous, json_encode( array( 'rights' => $forged, 'edition' => '3' ) ) );
	check( array( 'edition' => '3' ) === json_decode( $saved, true ), 'form save cannot state rights: ' . var_export( $previous, true ) );
}
check( null === $save( null, null ) && null === $save( '', null ), 'a save without extra_data writes none' );

// A member's update of another's item is compared as the writer would save it.
$changed = static fn( $requested ) => call( 'Free_Library_REST_Items_Controller', 'detached_extra_changed', $requested, $stored );
require_once $includes . 'rest-api/class-free-library-rest-items-controller.php';
check( false === $changed( array( 'edition' => '2' ) ) && false === $changed( array( 'edition' => '2', 'rights' => $forged ) ), 'rights never count as a change' );
check( true === $changed( array( 'edition' => '3' ) ), 'other metadata still does' );

// File commands write the whole of extra_data with their receipt.
$extra = Free_Library_Item_File_Receipt_Journal::decode_extra_data( $stored );
$extra = Free_Library_Item_File_Receipt_Journal::store_receipt( $extra, 'key', str_repeat( 'a', 64 ), array() );
check( $kept( json_encode( $extra ) ), 'a file command keeps the statement' );

// A cover change in the same save.
$payload  = array( 'extra_data' => array( 'edition' => '3' ) );
$prepared = Free_Library_Periodical_Cover_Collage::prepare_extra_data_json( $payload, (object) array( 'extra_data' => $stored ), true );
check( $kept( $save( $stored, $prepared ) ), 'a cover change keeps the statement' );
$prepared = Free_Library_Periodical_Cover_Collage::prepare_extra_data_json( array(), (object) array( 'extra_data' => $stored ), true );
check( $kept( $save( $stored, $prepared ) ), 'a cover change without metadata keeps the statement' );

// Reads give it as `rights`, never inside extra_data.
$public = call( 'Free_Library_Item_Read_Service', 'item_extra_data_for_response', $stored );
check( array( 'edition' => '2' ) === $public, 'extra_data does not carry the statement' );
$public = call( 'Free_Library_Item_Read_Service', 'item_rights_for_response', $stored, false );
check( 'own' === $public['basis'] && ! isset( $public['recorded'] ), 'readers are not told who recorded it' );
check( $rights === call( 'Free_Library_Item_Read_Service', 'item_rights_for_response', $stored, true ), 'editors are' );
check( null === call( 'Free_Library_Item_Read_Service', 'item_rights_for_response', '{}', false ), 'no statement reads as null' );
$config = array( 'custom_fields' => array( array( 'key' => 'rights', 'show_in_parent' => 'primary' ) ) );
check( array() === call( 'Free_Library_Item_Read_Service', 'project_nested_public_extra_data', $config, $stored ), 'nor through a custom field of that name' );

// A translation run writes localisations only, never the item's extra_data.
foreach ( glob( $includes . 'services/class-free-library-{translation,localization}*.php', GLOB_BRACE ) as $file ) {
	check( ! preg_match( '/(->(update|insert|replace)\(\s*\$items|UPDATE\s+\{?\$items)/', (string) file_get_contents( $file ) ), 'no item write in ' . basename( $file ) );
}

echo "Item rights writers passed ({$count} checks).\n";

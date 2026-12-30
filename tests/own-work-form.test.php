<?php
/**
 * What somebody's form for a book of their own may say, and what is left out of it (ADR-0226).
 *
 * @package FreeLibraryTests
 */

declare( strict_types=1 );

// phpcs:disable -- A test with doubles for WordPress.
define( 'ABSPATH', __DIR__ . '/' );

class WP_REST_Controller {}
final class WP_Error {
	public function __construct( private string $code = '', private string $message = '', private mixed $data = '' ) {}
	public function get_error_code() { return $this->code; }
}
function is_wp_error( $thing ) { return $thing instanceof WP_Error; }
function __( $text ) { return $text; }
function absint( $value ) { return abs( (int) $value ); }
function sanitize_key( $value ) { return (string) preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $value ) ); }
function get_current_user_id() { return 4; }
function free_library_is_editor_or_admin() { return false; }
function free_library_get_item_for_permissions( $id ) { return $GLOBALS['item']; }
function free_library_get_collection_for_permissions( $id ) { return $GLOBALS['shelves'][ $id ] ?? null; }
$GLOBALS['switch'] = 'on';
function get_option( $name, $fallback = false ) { return 'free_library_own_works' === $name ? $GLOBALS['switch'] : $fallback; }
function apply_filters( $name, $value ) { return $value; }
function user_can( $user, $power ) { return 'edit_posts' === $power; }
function current_user_can( $power ) { return user_can( 4, $power ); }
final class Free_Library_Database {
	public static function instance() { return new self(); }
	public function get_table_name( $name ) { return $name; }
}
final class Own_Work_Form_DB {
	public string $last_error = '';
	public function prepare( $query, ...$args ) { return $query; }
	public function get_col( $query ) { return array(); }
	public function get_results( $query ) { return array(); }
}
$GLOBALS['wpdb'] = new Own_Work_Form_DB();
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-recommendations.php';
require_once dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-items-controller.php';

$checks = 0;
function check( bool $right, string $claim, $said = null ): void {
	if ( ! $right ) {
		fwrite( STDERR, "FAIL: {$claim}" . ( null === $said ? '' : ' ' . json_encode( $said ) ) . "\n" );
		exit( 1 );
	}
	++$GLOBALS['checks'];
}
$class      = new ReflectionClass( Free_Library_REST_Items_Controller::class );
$controller = $class->newInstanceWithoutConstructor();
$harden     = static function ( array $form, int $item, bool &$links ) use ( $class, $controller ) {
	$given = array( $form, $item, &$links );
	return $class->getMethod( 'harden_group_member_item' )->invokeArgs( $controller, $given );
};
$privileged = array(
	'visibility' => 'public', 'is_unlisted' => '0', 'access_level' => 'default', 'item_buddypress_activity' => '1', 'post_to_activity' => 1,
	'sharing_token' => 'abc', 'parent_id' => 7, 'item_parent_id' => 7, 'translation_of' => 7, 'append_collections' => array( 9 ),
	'delete_collections' => array( 9 ), 'append_related_materials' => array( 7 ), 'delete_related_materials' => array( 7 ), 'references' => array( 7 ),
	'reference_additions' => array( 7 ), 'structure' => array( array( 'id' => 7 ) ), 'auxiliary' => array( array( 'id' => 7 ) ),
	'related_materials' => array( array( 'id' => 7 ) ), 'children' => array( array( 'id' => 7 ) ),
);
$form       = $privileged + array(
	'item_title' => 'A diary',
	'versions'   => array( array( 'id' => 31 ) ),
	'extra_data' => array( 'shelf_mark' => 'B 4', 'managed_by' => 'source', '_kept' => 'x', 'lms_course' => '3', 'rights' => 'x', 'recommendation_v1' => 'x', 'list' => array( 1 ), 'long' => str_repeat( 'x', 5001 ) ),
);
$GLOBALS['item']    = null;
$GLOBALS['shelves'] = array(
	11 => (object) array( 'id' => 11, 'author_id' => 4, 'bp_group_id' => 0 ),
	12 => (object) array( 'id' => 12, 'author_id' => 5, 'bp_group_id' => 0 ),
);

// A new one: private and unlisted, whatever was sent, and on shelves of one's own only.
$links = true;
$made  = $harden( $form + array( 'item_collections' => array( 11 ) ), 0, $links );
check( is_array( $made ) && 'private' === $made['visibility'] && '1' === $made['is_unlisted'] && 'publish' === $made['item_status'], 'A new book is private, unlisted and there at once.', $made );
check( false === $links, 'No secret link is made with it.' );
foreach ( array_diff( array_keys( $privileged ), array( 'visibility', 'is_unlisted', 'item_buddypress_activity' ) ) as $key ) {
	check( ! array_key_exists( $key, $made ), "The form cannot bring {$key}.", $made );
}
check( '0' === $made['item_buddypress_activity'], 'Nothing is announced.' );
check( array( 'shelf_mark' => 'B 4' ) === $made['extra_data'], 'Fields of its type stay, and none by which the Library remembers something.', $made['extra_data'] );
check( array( 11 ) === $made['item_collections'] && array( array( 'id' => 31 ) ) === $made['versions'], 'Its shelf and its files go on to where they are checked.', $made );
$draft = $harden( array( 'item_title' => 'A diary', 'item_status' => 'draft' ), 0, $links );
check( 'draft' === $draft['item_status'], 'It can start as a draft.' );
$odd = $harden( array( 'item_title' => 'A diary', 'status' => 'pending' ), 0, $links );
check( 'publish' === $odd['item_status'] && ! array_key_exists( 'status', $odd ), 'No other state can be asked for.', $odd );
check( is_wp_error( $harden( array( 'item_title' => 'A diary', 'item_collections' => array( 12 ) ), 0, $links ) ), 'It does not go on the shelf of somebody else.' );
$GLOBALS['switch'] = '';
check( is_wp_error( $harden( array( 'item_title' => 'A diary' ), 0, $links ) ), 'Without the switch, a book needs a collection of a group, as before.' );
$GLOBALS['switch'] = 'on';

// One that is there: who sees it, its shelves and its place are left alone.
$GLOBALS['item'] = (object) array( 'id' => 50, 'author_id' => 4, 'status' => 'publish', 'visibility' => 'private', 'access_level' => 'default', 'is_unlisted' => 1, 'is_recommendation' => 0, 'lms_mode' => 0, 'extra_data' => '{"managed_by":"source","shelf_mark":"A 1"}' );
$saved           = $harden( $form + array( 'item_collections' => array( 11 ), 'item_status' => 'draft' ), 50, $links );
check( is_array( $saved ), 'The owner can save it.', $saved );
foreach ( array( 'visibility', 'is_unlisted', 'access_level', 'item_collections', 'item_status', 'structure', 'item_parent_id', 'sharing_token' ) as $key ) {
	check( ! array_key_exists( $key, $saved ), "Saving again changes no {$key}.", $saved );
}
check( array( 'managed_by' => 'source', 'shelf_mark' => 'B 4' ) === $saved['extra_data'], 'What the Library remembers beside the fields stays.', $saved['extra_data'] );
$GLOBALS['item']->status = 'draft';
check( 'publish' === $harden( array( 'item_status' => 'publish' ), 50, $links )['item_status'], 'A draft can be finished.' );
$GLOBALS['item']->visibility = 'public';
check( ! array_key_exists( 'item_status', $harden( array( 'item_status' => 'publish' ), 50, $links ) ), 'A draft that is for everybody waits for a librarian.' );

echo "own work form: {$checks} checks passed\n";

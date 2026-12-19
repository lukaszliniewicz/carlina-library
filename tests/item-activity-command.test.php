<?php
declare(strict_types=1);
define( 'ABSPATH', __DIR__ . '/' );
define( 'FREE_LIBRARY_PREFIX', 'free_library' );
if ( ! isset( $argv[1] ) ) {
    foreach ( array( 'success', 'false', 'zero', 'null', 'error', 'throw', 'absent', 'ineligible', 'denied', 'stale', 'drift', 'db', 'preview', 'invalid' ) as $scenario ) {
        passthru( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' ' . escapeshellarg( $scenario ), $exit );
        if ( 0 !== $exit ) exit( $exit );
    }
    echo "item-activity-command: 14 scenarios passed\n";
    exit;
}
$scenario = $argv[1];
class WP_Error {
    public function __construct( public $code, public $message = '', public $data = array() ) {}
    public function get_error_code() { return $this->code; }
}
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function __( $text, $domain = '' ) { return $text; }
function check( $condition, $message ) {
    if ( ! $condition ) { fwrite( STDERR, $GLOBALS['scenario'] . ': ' . $message . "\n" ); exit( 1 ); }
}
$item = (object) array( 'id' => 23, 'content_revision' => 4, 'author_id' => 8, 'title' => 'Stored title', 'date_display' => '1983', 'date_start' => '1983-01-01 00:00:00', 'is_recommendation' => false, 'post_to_activity' => 0 );
$original = serialize( $item );
$calls = 0;
$profiles = 0;
$authorizations = 0;
$locked = false;
final class Free_Library_Item_Command_Service {
    public function authorize_item( $id, $actor ) {
        check( 91 === $actor && 23 === $id, 'Explicit principal and item must be forwarded.' );
        ++$GLOBALS['authorizations'];
        if ( 'denied' === $GLOBALS['scenario'] ) return new WP_Error( 'rest_forbidden' );
        $item = clone $GLOBALS['item'];
        if ( 'drift' === $GLOBALS['scenario'] && $GLOBALS['authorizations'] > 1 ) ++$item->content_revision;
        return $item;
    }
}
final class Free_Library_Media_Storage_Migration {
    public static function acquire_item_storage_lock( $id ) { $GLOBALS['locked'] = true; return true; }
    public static function release_item_storage_lock( $id ) { $GLOBALS['locked'] = false; }
}
final class Free_Library_Database {
    public static function instance() { return new self(); }
    public function get_table_name( $name ) { return 'wp_free_library_' . $name; }
}
$wpdb = new class {
    public $last_error = '';
    public function prepare( $sql, ...$args ) { return $sql; }
    public function get_var( $sql ) { $this->last_error = 'db' === $GLOBALS['scenario'] ? 'private SQL details' : ''; return 'Book'; }
    public function __call( $method, $args ) { throw new RuntimeException( 'No metadata writes or transaction calls allowed: ' . $method ); }
};
function free_library_item_allows_public_activity( $item ) { return 'ineligible' !== $GLOBALS['scenario']; }
function free_library_get_item_permalink( $id ) { return 'https://example.test/library/item/' . $id; }
function bp_core_get_userlink( $id ) { ++$GLOBALS['profiles']; return '<a href="https://example.test/creator">Creator</a>'; }
if ( 'absent' !== $scenario ) {
    function bp_activity_add( $payload ) {
        check( $GLOBALS['locked'], 'Publication must retain the shared item lock.' );
        check( 8 === $payload['user_id'] && 23 === $payload['item_id'], 'Keep canonical owner attribution.' );
        ++$GLOBALS['calls'];
        return match ( $GLOBALS['scenario'] ) {
            'false' => false, 'zero' => 0, 'null' => null,
            'error' => new WP_Error( 'provider_private_detail' ),
            'throw' => throw new RuntimeException( 'provider private detail' ),
            default => 105,
        };
    }
}
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-item-activity-adapter.php';
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-item-activity-command.php';
$command = new Free_Library_Item_Activity_Command();
$data = array( 'expected_revision' => 'stale' === $scenario ? 3 : 4 );
if ( 'invalid' === $scenario ) $data['title'] = 'Must not write';
$result = 'preview' === $scenario ? $command->preview( 23, $data, 91 ) : $command->publish( 23, $data, 91 );
check( serialize( $item ) === $original, 'Every bibliographic field and revision must remain unchanged.' );
check( ! $locked, 'Every path must release its item lock.' );
if ( in_array( $scenario, array( 'denied', 'stale', 'drift', 'db', 'invalid' ), true ) ) {
    check( is_wp_error( $result ) && 0 === $calls, 'Failed proof must prevent publication.' );
} else {
    $expected = match ( $scenario ) { 'success' => 'published', 'absent' => 'unavailable', 'ineligible' => 'ineligible', 'preview' => 'eligible', default => 'uncertain' };
    check( $expected === $result['outcome'] && false === $result['metadata_changed'] && false === $result['automatic_retry_allowed'], 'Return the finite honest outcome without automatic retry.' );
    check( false === strpos( json_encode( $result ), 'private detail' ), 'Do not expose provider errors.' );
}
if ( 'preview' === $scenario ) check( 0 === $calls && 0 === $profiles && true === $result['preview'], 'Preview must perform no provider/profile call.' );
if ( 'success' === $scenario ) {
    $again = $command->publish( 23, $data, 91 );
    check( 2 === $calls && 'published' === $again['outcome'], 'A repeated explicit request can publish again without touching metadata.' );
}

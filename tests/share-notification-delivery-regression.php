<?php
/** Isolated optional-host acceptance; all transports are synthetic captures. */
declare(strict_types=1);

if ( ! isset( $argv[1] ) ) {
    foreach ( array( 'wordpress', 'buddypress', 'network', 'network-unavailable' ) as $mode ) {
        passthru( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' ' . escapeshellarg( $mode ), $status );
        if ( 0 !== $status ) exit( $status );
    }
    echo "Share notification optional-host delivery passed.\n";
    exit;
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'FREE_LIBRARY_PREFIX', 'free_library' );
$GLOBALS['share_delivery'] = array( 'mail' => array(), 'bp_mail' => array(), 'bp' => array(), 'preferences' => '', 'template' => false, 'inserts' => 0, 'user' => 3, 'meta_writes' => array(), 'die' => array() );
class wpdb { public string $last_error = ''; }
$GLOBALS['wpdb'] = new wpdb();
class WP_Error { public function __construct(private string $code = 'missing_email') {} public function get_error_code(): string { return $this->code; } }
function is_wp_error( mixed $value ): bool { return $value instanceof WP_Error; }
function __( string $value, string $domain = '' ): string { return $value; }
function esc_html__( string $value, string $domain = '' ): string { return esc_html( $value ); }
function esc_html( string $value ): string { return htmlspecialchars( $value, ENT_QUOTES ); }
function esc_url( string $value ): string { return htmlspecialchars( $value, ENT_QUOTES ); }
function sanitize_text_field( string $value ): string { return trim( strip_tags( $value ) ); }
function get_userdata( int $id ): object { return (object) array( 'ID' => $id, 'display_name' => '<b>Sender</b>', 'user_email' => 'fixture@example.invalid' ); }
function get_user_meta( int $id, string $key, bool $single ): string { return $GLOBALS['share_delivery']['preferences']; }
function get_current_user_id(): int { return $GLOBALS['share_delivery']['user']; }
function free_library_get_catalogue_url(): string { return 'https://library.example/library/'; }
function trailingslashit( string $value ): string { return rtrim( $value, '/' ) . '/'; }
function home_url( string $path ): string { return 'https://library.example' . $path; }
function wp_mail( string $to, string $subject, string $text, array $headers = array() ): bool {
    $GLOBALS['share_delivery']['mail'][] = compact( 'to', 'subject', 'text', 'headers' );
    return true;
}
function add_query_arg( array $args, string $url ): string {
    return rtrim( $url, '?' ) . '?' . http_build_query( $args );
}
function wp_salt( string $scheme ): string {
    unset( $scheme );
    return 'fixture-auth-salt';
}
function update_user_meta( int $id, string $key, string $value ): bool {
    $GLOBALS['share_delivery']['meta_writes'][] = compact( 'id', 'key', 'value' );
    return true;
}
function wp_die( $message, $title = '', $args = array() ) {
    unset( $title );
    $GLOBALS['share_delivery']['die'][] = array( 'message' => $message, 'args' => $args );
    throw new RuntimeException( 'wp_die' );
}
final class Free_Library_Share_Notification_Access {
    public static bool $revoked = false;
    public static function resolve( int $id ): ?array {
        return self::$revoked ? null : array( 'grant_id' => $id, 'entity_type' => 'item', 'entity_id' => 10, 'recipient_id' => 3, 'sender_id' => 2, 'title' => '<script>Private title</script>', 'url' => 'https://library.example/library/item/private-title' );
    }
}

if ( 'buddypress' === $argv[1] ) {
    function bp_is_active( string $component ): bool { return true; }
    function bp_core_current_time(): string { return '2026-10-20 10:00:00'; }
    function bp_notifications_add_notification( array $record ): int { $GLOBALS['share_delivery']['bp'][] = $record; return 17; }
    class BP_Notifications_Notification {
        public static function get( array $args ): array {
            delivery_assert( array_key_exists( 'is_new', $args ) && null === $args['is_new'], 'Deduplication includes read and unread records.' );
            return $GLOBALS['share_delivery']['bp'];
        }
    }
    function bp_send_email( string $type, int $recipient, array $args ): bool { $GLOBALS['share_delivery']['bp_mail'][] = compact( 'type', 'recipient', 'args' ); return true; }
    function bp_get_email( string $type ): object { if ($GLOBALS['share_delivery']['query_failure'] ?? false) $GLOBALS['wpdb']->last_error = 'Synthetic query failure'; return $GLOBALS['share_delivery']['template'] ? (object) array( 'id' => 12 ) : new WP_Error($GLOBALS['share_delivery']['template_error'] ?? 'missing_email'); }
    function bp_get_email_post_type(): string { return 'bp-email'; }
    function bp_get_email_tax_type(): string { return 'bp-email-type'; }
    function taxonomy_exists( string $type ): bool { return true; }
    function wp_insert_post( array $post, bool $error ): int { ++$GLOBALS['share_delivery']['inserts']; return 12; }
    function wp_set_object_terms( int $id, string $term, string $taxonomy ): array|WP_Error { if ($GLOBALS['share_delivery']['terms_failure'] ?? false) return new WP_Error('terms_failed'); $GLOBALS['share_delivery']['template'] = true; return array( 1 ); }
    function wp_delete_post(int $id, bool $force): object { $GLOBALS['share_delivery']['deleted'][] = $id; return (object)['ID'=>$id]; }
}
if ( in_array( $argv[1], array( 'network', 'network-unavailable' ), true ) ) {
    class IARF_Plugin_Loader {}
}
if ( 'network' === $argv[1] ) {
    class IARF_Library_Share_Notification_Gateway {
        public static function contract_version(): int { return 1; }
        public static function deliver( int $id, string $channel ): string { return 'sent'; }
    }
}

require_once __DIR__ . '/../free-library/includes/core/class-free-library-share-notification-presentation.php';
require_once __DIR__ . '/../free-library/includes/core/class-free-library-share-notification-bp-adapter.php';
require_once __DIR__ . '/../free-library/includes/core/class-free-library-share-notification-delivery.php';
function delivery_assert( bool $condition, string $message ): void {
    if ( ! $condition ) { fwrite( STDERR, "FAIL: $message\n" ); exit( 1 ); }
}

if ( 'network-unavailable' === $argv[1] ) {
    foreach ( array( 'email', 'push', 'in_app' ) as $channel ) delivery_assert( 'retry' === Free_Library_Share_Notification_Delivery::deliver( 5, $channel ), 'An unhealthy active Network cannot fall back to another delivery owner.' );
} elseif ( 'network' === $argv[1] ) {
    foreach ( array( 'email', 'push', 'in_app' ) as $channel ) delivery_assert( 'sent' === Free_Library_Share_Notification_Delivery::deliver( 5, $channel ), 'The active Network gateway owns every channel.' );
} else {
    delivery_assert( 'skipped' === Free_Library_Share_Notification_Delivery::deliver( 5, 'push' ), 'Standalone never sends push.' );
    delivery_assert( 'sent' === Free_Library_Share_Notification_Delivery::deliver( 5, 'email' ), 'The selected standalone mail owner accepts delivery.' );
    $GLOBALS['share_delivery']['preferences'] = 'no';
    delivery_assert( 'skipped' === Free_Library_Share_Notification_Delivery::deliver( 5, 'email' ), 'The BuddyPress unsubscribe preference also gates WordPress fallback mail.' );
    if ( 'buddypress' === $argv[1] ) {
        delivery_assert( 'sent' === Free_Library_Share_Notification_Delivery::deliver( 5, 'in_app' ), 'Standalone uses a BuddyPress record.' );
        delivery_assert( 'sent' === Free_Library_Share_Notification_Delivery::deliver( 5, 'in_app' ) && 1 === count( $GLOBALS['share_delivery']['bp'] ), 'An existing read or unread record prevents duplicates.' );
        $GLOBALS['share_delivery']['template_error'] = 'other_error';
        Free_Library_Share_Notification_BP_Adapter::install_email();
        delivery_assert(0 === $GLOBALS['share_delivery']['inserts'], 'A provider error cannot be treated as a missing template.');
        $GLOBALS['share_delivery']['template_error'] = 'missing_email';
        $GLOBALS['share_delivery']['query_failure'] = true;
        Free_Library_Share_Notification_BP_Adapter::install_email();
        delivery_assert(0 === $GLOBALS['share_delivery']['inserts'], 'A failed native lookup cannot create a duplicate template.');
        $GLOBALS['share_delivery']['query_failure'] = false;
        Free_Library_Share_Notification_BP_Adapter::install_email();
        Free_Library_Share_Notification_BP_Adapter::install_email();
        delivery_assert( 1 === $GLOBALS['share_delivery']['inserts'], 'Only the missing Library template is installed, once.' );
        $schema = Free_Library_Share_Notification_BP_Adapter::unsubscribe_schema( array() );
        delivery_assert( 'notification_free_library_sharing' === $schema['free-library-share']['unsubscribe']['meta_key'], 'BuddyPress receives its native unsubscribe schema shape.' );
        delivery_assert( 1 === count( $GLOBALS['share_delivery']['bp_mail'] ) && array() === $GLOBALS['share_delivery']['mail'], 'BuddyPress owns mail with no duplicate WordPress fallback.' );
    } else {
        delivery_assert( 'skipped' === Free_Library_Share_Notification_Delivery::deliver( 5, 'in_app' ), 'A neutral installation does not invent a notification inbox.' );
        delivery_assert( 1 === count( $GLOBALS['share_delivery']['mail'] ), 'WordPress fallback sends one captured mail.' );
        $neutral_mail = $GLOBALS['share_delivery']['mail'][0];
        delivery_assert( str_contains( $neutral_mail['text'], 'free_library_unsubscribe=sharing' ) && str_contains( $neutral_mail['text'], 'user=3' ) && 1 === preg_match( '/signature=[a-f0-9]{64}/', $neutral_mail['text'] ), 'Neutral share mail carries a signed unsubscribe link.' );
        delivery_assert( in_array( 'List-Unsubscribe-Post: List-Unsubscribe=One-Click', $neutral_mail['headers'], true ) && 1 === count( preg_grep( '/^List-Unsubscribe: <https?:/', $neutral_mail['headers'] ) ), 'Neutral share mail advertises one-click unsubscribe.' );
        preg_match( '#https?://[^\s]+\?[^\s]+#', $neutral_mail['text'], $unsubscribe_matches );
        parse_str( (string) parse_url( $unsubscribe_matches[0] ?? '', PHP_URL_QUERY ), $unsubscribe_query );
        $_GET = $unsubscribe_query;
        $_SERVER['REQUEST_METHOD'] = 'GET';
        try {
            Free_Library_Share_Notification_BP_Adapter::handle_unsubscribe_request();
        } catch ( RuntimeException $expected_die ) {
            unset( $expected_die );
        }
        delivery_assert( array() === $GLOBALS['share_delivery']['meta_writes'] && 200 === ( $GLOBALS['share_delivery']['die'][ count( $GLOBALS['share_delivery']['die'] ) - 1 ]['args']['response'] ?? 0 ), 'Opening the unsubscribe link changes no preference.' );
        $_SERVER['REQUEST_METHOD'] = 'POST';
        try {
            Free_Library_Share_Notification_BP_Adapter::handle_unsubscribe_request();
        } catch ( RuntimeException $expected_die ) {
            unset( $expected_die );
        }
        delivery_assert( array( array( 'id' => 3, 'key' => 'notification_free_library_sharing', 'value' => 'no' ) ) === $GLOBALS['share_delivery']['meta_writes'], 'A valid unsubscribe link writes the existing preference on POST.' );
        $_GET['signature'] = str_repeat( 'a', 64 );
        $GLOBALS['share_delivery']['meta_writes'] = array();
        try {
            Free_Library_Share_Notification_BP_Adapter::handle_unsubscribe_request();
        } catch ( RuntimeException $expected_die ) {
            unset( $expected_die );
        }
        delivery_assert( array() === $GLOBALS['share_delivery']['meta_writes'] && 400 === ( $GLOBALS['share_delivery']['die'][ count( $GLOBALS['share_delivery']['die'] ) - 1 ]['args']['response'] ?? 0 ), 'A forged unsubscribe signature changes nothing.' );
        $_GET = array();
    }
    $message = Free_Library_Share_Notification_Presentation::message( Free_Library_Share_Notification_Access::resolve( 5 ) );
    delivery_assert( ! str_contains( $message['html'], '<script>' ) && ! str_contains( $message['html'], '<b>' ), 'Notification copy escapes untrusted names and titles.' );
    $GLOBALS['share_delivery']['user'] = 99;
    $formatted = Free_Library_Share_Notification_Presentation::format( 5, 'array' );
    delivery_assert( ! str_contains( $formatted['text'], 'Private title' ), 'A different account cannot format another recipient’s private metadata.' );
    Free_Library_Share_Notification_Access::$revoked = true;
    delivery_assert( 'cancelled' === Free_Library_Share_Notification_Delivery::deliver( 5, 'email' ), 'Revocation stops standalone delivery.' );
}
delivery_assert( ! str_contains( json_encode( $GLOBALS['share_delivery'] ), 'share_token' ), 'No captured notification carries a bearer token.' );
echo "Optional host $argv[1] passed.\n";

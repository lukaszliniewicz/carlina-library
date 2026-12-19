<?php
/** Synthetic cards rendered by the production helper, without a WordPress database. */
define( 'ABSPATH', __DIR__ . '/' );
function add_action( ...$args ) {}
function add_filter( ...$args ) {}
function __( $text, $domain = '' ) { return $text; }
function esc_html( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES ); }
function esc_attr( $text ) { return esc_html( $text ); }
function esc_url( $text ) { return esc_attr( $text ); }
function sanitize_key( $text ) { return preg_replace( '/[^a-z0-9_-]/', '', strtolower( $text ) ); }
function get_option( $name, $default = false ) { return 'free_library_page_id' === $name ? 1 : $default; }
function get_permalink( $id ) { return '/library/'; }
function trailingslashit( $text ) { return rtrim( $text, '/' ) . '/'; }
function user_trailingslashit( $text ) { return trailingslashit( $text ); }
function wp_trim_words( $text, $count, $more = '...' ) {
    $words = preg_split( '/\s+/', trim( $text ) );
    return implode( ' ', array_slice( $words, 0, $count ) ) . ( count( $words ) > $count ? $more : '' );
}
function wp_get_attachment_image_src( $id, $size ) {
    return array( 'data:image/svg+xml,' . rawurlencode( '<svg xmlns="http://www.w3.org/2000/svg" width="280" height="360"><rect width="280" height="360" fill="#294f76"/><text x="24" y="90" fill="white" font-size="24">Shared futures</text></svg>' ) );
}
require dirname( __DIR__, 2 ) . '/free-library/includes/free-library-helpers.php';
$item = array(
    'id' => 1, 'slug' => 'shared-futures', 'title' => 'Shared futures: dialogue across communities',
    'item_author' => 'Alex Morgan', 'book_publication_date' => '2026-01-01',
    'description' => 'An introduction to practical dialogue, shared learning, and cooperation between communities.',
);
$cards = array(
    'resource' => free_library_get_activity_card_html( $item ),
    'recommendation' => free_library_get_activity_card_html( array_merge( $item, array(
        'is_recommendation' => true, 'thumbnail_id' => 7,
        'submission_reason' => 'A useful starting point for our autumn reading group.',
    ) ) ),
);
echo json_encode( $cards, JSON_THROW_ON_ERROR );

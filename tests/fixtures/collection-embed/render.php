<?php
/** Real shortcode/reader fixture; synthetic REST responses, no live WordPress. */
define( 'ABSPATH', __DIR__ . '/' );
define( 'FREE_LIBRARY_PREFIX', 'free_library' );
parse_str( $argv[1] ?? '', $query );
$origin      = $argv[2] ?? 'https://library.example.test';
$requests    = array();
$cache_calls = 0;
$style_state = array(
	'enqueued' => false,
	'done'     => false,
);
class Free_Library {
	public static function instance() {
		return new self(); }
	public function enqueue_app_assets() {
		$GLOBALS['style_state']['enqueued'] = true; }
}
class WP_Post {
	public $post_content = '[free_library_collection id="1"]';
}
class WP_REST_Request {
	public $route;
	public $params = array();
	public function __construct( $method, $route ) {
		$this->route = $route; }
	public function set_query_params( $params ) {
		$this->params = $params; }
}
class WP_REST_Response {
	private $data;
	private $status;
	public function __construct( $data, $status = 200 ) {
		$this->data   = $data;
		$this->status = $status; }
	public function get_data() {
		return $this->data; }
	public function get_status() {
		return $this->status; }
}
function is_wp_error( $value ) {
	return false; }
function get_current_user_id() {
	global $query;
	return isset( $query['member'] ) ? 7 : 0; }
function get_option( $name, $default = false ) {
	global $query;
	return 'free_library_page_id' === $name ? 7 : ( 'free_library_catalogue_visibility' === $name && isset( $query['private_catalogue'] ) ? 'members_only' : $default ); }
function nocache_headers() {
	++$GLOBALS['cache_calls']; }
function get_queried_object() {
	return new WP_Post(); }
function is_singular() {
	return true; }
function has_shortcode( $content, $tag ) {
	return false !== strpos( $content, '[' . $tag ); }
function shortcode_atts( $defaults, $atts, $tag = '' ) {
	return array_merge( $defaults, array_intersect_key( $atts, $defaults ) ); }
/**
 * Preserve the synthetic label.
 *
 * @param string $value Label.
 * @param string $domain Unused domain.
 * @return string Label.
 */
function __( $value, $domain = '' ) {
	unset( $domain );
	return $value; }
/** Return the fixture catalogue URL.
 *
 * @return string Catalogue URL.
 */
function free_library_get_catalogue_url() {
	return get_permalink( 7 ); }
function esc_attr( $value ) {
	return htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8' ); }
function esc_html( $value ) {
	return esc_attr( $value ); }
function esc_html__( $value, $domain = '' ) {
	return esc_attr( $value ); }
/**
 * Strip markup from the controlled fixture description.
 *
 * @param string $value Fixture value.
 * @param bool   $breaks Fixture breaks.
 * @return string Plain fixture text.
 */
function wp_strip_all_tags( $value, $breaks = false ) {
	unset( $breaks );
	// phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Implement the isolated WordPress fake itself.
	return strip_tags( $value );
}
/**
 * Bound the controlled plain description.
 *
 * @param string $value Fixture value.
 * @param int    $words Fixture words.
 * @param string $more Fixture more.
 * @return string Plain fixture text.
 */
function wp_trim_words( $value, $words, $more ) {
	$parts = preg_split( '/\s+/', trim( $value ) );
	return count( $parts ) > $words ? implode( ' ', array_slice( $parts, 0, $words ) ) . $more : $value;
}
function esc_url( $value ) {
	return preg_match( '~^(?:https?://|/)~', $value ) ? esc_attr( $value ) : ''; }
// Only the fixture's plain description is admitted; WordPress owns real HTML sanitization.
function wp_kses_post( $value ) {
	return esc_html( strip_tags( $value ) ); }
function get_permalink( $id ) {
	global $origin;
	return $origin . '/library/'; }
function sanitize_text_field( $value ) {
	return strip_tags( (string) $value ); }
function rest_sanitize_boolean( $value ) {
	return ! in_array( $value, array( false, 'false', '0', 0 ), true ); }
/**
 * Expose the isolated fixture's stylesheet queue.
 *
 * @param string $handle Requested stylesheet.
 * @param string $status Queue state.
 * @return bool Whether the stylesheet has that state.
 */
function wp_style_is( $handle, $status ) {
	return 'free-library-react' === $handle && ( $GLOBALS['style_state'][ $status ] ?? false );
}
/**
 * Supply the same CSS URL as the browser fixture's normal head link.
 *
 * @param string $handle Requested stylesheet.
 * @throws RuntimeException When a non-Library stylesheet is requested.
 */
function wp_print_styles( $handle ) {
	if ( 'free-library-react' !== $handle ) {
		throw new RuntimeException( 'Unexpected fixture stylesheet.' );
	}
	$GLOBALS['style_state']['done'] = true;
    // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet -- This isolated core fake supplies its loopback stylesheet without loading WordPress.
	echo '<link id="free-library-react-css" rel="stylesheet" href="/index.css">';
}
function rest_do_request( $request ) {
	global $query, $origin, $requests;
	$requests[] = array(
		'route'  => $request->route,
		'params' => $request->params,
	);
	if ( isset( $query['denied'] ) ) {
		return new WP_REST_Response( array(), 403 ); }
	$ids = isset( $query['empty'] ) ? array() : range( 1, isset( $query['large'] ) ? 102 : 5 );
	if ( false !== strpos( $request->route, '/collections/' ) ) {
		return new WP_REST_Response(
			array(
				'id'           => 1,
				'title'        => 'Ideas worth sharing',
				'description'  => 'Books and conversations selected for this collection.',
				'visibility'   => isset( $query['protected'] ) ? 'private' : 'public',
				'display_mode' => isset( $query['children'] ) ? 'subcollections' : 'items',
				'permalink'    => $origin . '/library/collection/ideas/',
				'items'        => $ids,
			)
		);
	}
	if ( isset( $query['fail'] ) ) {
		return new WP_REST_Response( array(), 503 ); }
	$titles = array( 'Freedom of Belief', 'A Conversation Across Communities', 'A longer title about the people and ideas that connect our communities', 'Collected essays', 'Listening together' );
	$items  = array();
	foreach ( array_reverse( explode( ',', $request->params['include'] ) ) as $id ) {
		$id = (int) $id;
		if ( 50 === $id ) {
			continue; }
		$items[] = array(
			'id'        => $id,
			'title'     => isset( $query['hostile'] ) ? '<script>alert("test")</script>' : $titles[ ( $id - 1 ) % 5 ],
			'permalink' => isset( $query['hostile'] ) ? 'javascript:alert(1)' : $origin . '/library/item/resource-' . $id . '/',
		);
	}
	return new WP_REST_Response( $items );
}
require_once dirname( __DIR__, 3 ) . '/free-library/includes/class-free-library-shortcode.php';
$shortcode = ( new ReflectionClass( Free_Library_Shortcode::class ) )->newInstanceWithoutConstructor();
if ( isset( $query['early'] ) ) {
	$shortcode->protect_collection_embed_page(); }
if ( isset( $query['late'] ) ) {
	echo '<!--theme-->'; }
$atts = array_merge( $query, array( 'id' => 1 ) );
if ( isset( $query['token'] ) ) {
	$atts['share_token'] = 'synthetic-collection-only'; }
$html = isset( $query['item'] ) ? $shortcode->render_item_shortcode( $atts ) : $shortcode->render_collection_shortcode( $atts );
$html = preg_replace( '/<div /', '<div id="embed" ', $html, 1 );
ob_start();
$shortcode->print_embed_assets_in_footer();
$footer = ob_get_clean();
echo json_encode(
	array(
		'html'           => $html,
		'footer'         => $footer,
		'cacheProtected' => $cache_calls > 0,
		'requests'       => $requests,
	),
	JSON_THROW_ON_ERROR
);

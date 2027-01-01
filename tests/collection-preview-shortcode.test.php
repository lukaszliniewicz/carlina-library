<?php
/** Shortcode admission and escaped bootstrap attributes; no live WordPress access. */
define( 'ABSPATH', __DIR__ . '/' );
define( 'FREE_LIBRARY_PREFIX', 'free_library' );
define( 'FREE_LIBRARY_PLUGIN_URL', 'https://example.test/wp-content/plugins/free-library/' );
class Free_Library {
	public static function instance() {
		return new self(); }
	public function enqueue_app_assets() {}
}
class Free_Library_Router {
	public static function is_reader_document() {
		return ! empty( $GLOBALS['preview_reader_document'] ); }
	public static function instance() {
		return new self(); }
	public function content_language() {
		return 'de'; }
	public function item_text_language() {
		return 'en'; }
}
function get_current_user_id() {
	return 7; }
function nocache_headers() {}
function wp_print_inline_script_tag( $data, $attributes = array() ) {
	$html = '';
	foreach ( $attributes as $name => $value ) {
		$html .= ' ' . $name . '="' . esc_attr( $value ) . '"';
	}
	echo '<script' . $html . '>' . $data . '</script>';
}
function shortcode_atts( $defaults, $atts, $tag = '' ) {
	return array_merge( $defaults, array_intersect_key( $atts, $defaults ) ); }
function esc_attr( $value ) {
	return htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8' ); }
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
	return esc_attr( $value ); }
function get_option( $name, $default = false ) {
	return 'free_library_page_id' === $name ? 7 : $default; }
function get_permalink( $id ) {
	return 'https://library.example.test/library/'; }

/**
 * Supply the canonical catalogue URL for the routed app's shared shell.
 *
 * @return string Synthetic catalogue URL.
 */
function free_library_get_catalogue_url(): string {
	return get_permalink( 7 );
}

/**
 * Preserve source labels in this isolated WordPress fixture.
 *
 * @param string $value Source message.
 * @param string $domain Unused text domain.
 * @return string Untranslated message.
 */
function __( $value, $domain = '' ): string {
	unset( $domain );
	return $value;
}

/**
 * Escape a section label using the fixture's text boundary.
 *
 * @param string $value Section label.
 * @return string Escaped label.
 */
function esc_html( $value ): string {
	return esc_attr( $value );
}

function sanitize_text_field( $value ) {
	return strip_tags( (string) $value ); }
function rest_sanitize_boolean( $value ) {
	return ! in_array( $value, array( false, 'false', '0', 0 ), true ); }
/**
 * Read the synthetic shortcode route variables.
 *
 * @param string $name Query variable name.
 * @return string
 */
function get_query_var( $name ) {
	return $GLOBALS['preview_query_vars'][ $name ] ?? '';
}

/** Whether this synthetic route requests media assets. */
function free_library_should_enqueue_mediaelement_assets(): bool {
	return false;
}

/**
 * Capture the bootstrap payload emitted by the actual app shortcode.
 *
 * @param string              $handle Script handle.
 * @param string              $object_name Localized object name.
 * @param array<string,mixed> $data Bootstrap data.
 * @return bool
 */
function wp_localize_script( $handle, $object_name, $data ) {
	$GLOBALS['preview_bootstrap'] = array( $handle, $object_name, $data );
	return true;
}

require_once dirname( __DIR__ ) . '/free-library/includes/class-free-library-shortcode.php';
$shortcode  = ( new ReflectionClass( Free_Library_Shortcode::class ) )->newInstanceWithoutConstructor();
$assertions = 0;
function preview_assert( $condition, $message ) {
	global $assertions;
	if ( ! $condition ) {
		throw new RuntimeException( $message ); }
	++$assertions;
}
$legacy = $shortcode->render_collection_shortcode( array( 'id' => 123 ) );
foreach ( array( 'data-collection-id="123"', 'data-limit=""', 'data-item-ids=""', 'data-display="list"', 'data-width="content"', '<noscript>', 'Browse all public items' ) as $expected ) {
	preview_assert( false !== strpos( $legacy, $expected ), 'Legacy shortcode: ' . $expected );
}
$html = $shortcode->render_collection_shortcode(
	array(
		'id'          => 123,
		'limit'       => ' 3 ',
		'item_ids'    => '5, 1, 5, 3',
		'display'     => 'carousel',
		'share_token' => 'synthetic"token',
	)
);
foreach ( array( 'data-limit="3"', 'data-item-ids="5,1,3"', 'data-display="carousel"', 'data-share-token="synthetic&quot;token"' ) as $expected ) {
	preview_assert( false !== strpos( $html, $expected ), 'Canonical escaped attribute: ' . $expected );
}
foreach ( array( array( 'limit' => '0' ), array( 'limit' => '101' ), array( 'limit' => array( 3 ) ), array( 'item_ids' => '1,,2' ), array( 'item_ids' => '1" onload="bad' ) ) as $bad ) {
	$html = $shortcode->render_collection_shortcode( array_merge( array( 'id' => 123 ), $bad ) );
	preview_assert( false !== strpos( $html, 'role="alert"' ), 'Invalid selection has an error.' );
	preview_assert( false === strpos( $html, 'data-collection-id' ), 'Invalid selection cannot hydrate a broader collection.' );
}
// WordPress attribute filters and direct callers can supply values outside the markup enums.
foreach ( array( true, array( 'carousel' ), 'CAROUSEL' ) as $invalid_display ) {
	$html = $shortcode->render_collection_shortcode(
		array(
			'id'      => 123,
			'display' => $invalid_display,
		)
	);
	preview_assert( false !== strpos( $html, 'data-display="list"' ), 'Malformed display options use the canonical list fallback.' );
}
foreach ( array( true, array( 'compact' ), 'COMPACT' ) as $invalid_view ) {
	$html = $shortcode->render_collection_shortcode(
		array(
			'id'   => 123,
			'view' => $invalid_view,
		)
	);
	preview_assert( false !== strpos( $html, 'data-view="default"' ), 'Malformed view options use the canonical default fallback.' );
}
$html = $shortcode->render_collection_shortcode(
	array(
		'id'   => 123,
		'view' => 'compact',
	)
);
preview_assert( false !== strpos( $html, 'data-view="compact"' ), 'The exact compact option retains its bootstrap value.' );
$GLOBALS['preview_query_vars']         = array( 'free_library_item_slug' => 'synthetic-item' );
$GLOBALS['free_library_initial_state'] = array( 'id' => 123 );
$html                                  = $shortcode->render_shortcode( array() );
preview_assert( 1 === preg_match( '/<div\s+class="/', $html ), 'The app root separates its tag and escaped attributes after template normalization.' );
preview_assert( false !== strpos( $html, 'id="free-library-app-root"' ) && false !== strpos( $html, '<noscript>' ), 'The routed mount preserves its identity and confines basic browsing to noscript.' );
preview_assert( 0 === substr_count( $html, '<nav ' ) && false !== strpos( $html, '<span class="free-library-boot__label" role="status">Loading Library...</span>' ), 'The routed app renders no duplicate PHP navigation.' );
preview_assert( false !== strpos( $html, 'free-library-boot--item' ), 'The item route draws the item-page skeleton.' );
preview_assert( false === strpos( $html, '<h1 class="free-library-boot__item-title"' ), 'Without the server\'s own read the item page prints no title.' );
preview_assert(
	array(
		'route'  => 'item',
		'params' => array( 'slug' => 'synthetic-item' ),
		'data'   => null,
	) === $GLOBALS['preview_bootstrap'][2],
	'The item route omits read data the browser would discard without an item_read offer.'
);
$GLOBALS['free_library_initial_state'] = array(
	'id'    => 123,
	'title' => 'Synthetic <i>title</i>',
);
$GLOBALS['free_library_item_read']     = array( 'requested_language' => 'de' );
$html                                  = $shortcode->render_shortcode( array() );
preview_assert( false !== strpos( $html, '<h1 class="free-library-boot__item-title" lang="en">Synthetic &lt;i&gt;title&lt;/i&gt;</h1>' ), 'With the server\'s own read the item page prints its title as text.' );
$GLOBALS['free_library_item_read']     = null;
$GLOBALS['preview_query_vars']         = array( 'free_library_view' => 'recommendations' );
$GLOBALS['free_library_initial_state'] = null;
$html                                  = $shortcode->render_shortcode( array() );
preview_assert( false !== strpos( $html, 'free-library-boot--catalogue' ) && 1 === preg_match( '#<h1 class="free-library-boot__title"[^>]*>[^<]+</h1>#', $html ), 'A catalogue listing prints its heading as text.' );
$GLOBALS['preview_query_vars']         = array( 'free_library_view' => 'manage' );
$GLOBALS['free_library_initial_state'] = null;
$html                                  = $shortcode->render_shortcode( '' );
preview_assert( false !== strpos( $html, 'Loading Library...' ) && false !== strpos( $html, 'free-library-boot--compact' ) && false === strpos( $html, 'free-library-ssr' ), 'A route without server data keeps its compact loading shell.' );
preview_assert( 'manage' === $GLOBALS['preview_bootstrap'][2]['route'], 'A non-catalogue view retains its route.' );
preview_assert( false === strpos( $html, 'free-library-reader-host' ), 'Another route leaves the root unmarked.' );
preview_assert( array( 'page' ) === $shortcode->filter_reader_body_class( array( 'page' ) ), 'Another route leaves the body unmarked.' );
ob_start();
$shortcode->print_reader_shell_style();
preview_assert( '' === ob_get_clean(), 'Another route prints no reader layout.' );

// A reader address is laid out for the reader before the application runs.
$GLOBALS['preview_reader_document'] = true;
$GLOBALS['preview_query_vars']      = array(
	'free_library_view'              => 'reader',
	'free_library_reader_version_id' => '1301',
);
$html                               = $shortcode->render_shortcode( '' );
preview_assert( 1 === preg_match( '/<div\s+class="free-library-reader-host free-library-app-scope[^"]*"[^>]*\sid="free-library-app-root"/', $html ), 'The reader root carries the reader host mark.' );
preview_assert( false !== strpos( $html, 'free-library-boot--reader' ) && false !== strpos( $html, 'Loading reader...' ), 'The reader route shows the reader\'s own status.' );
preview_assert( array( 'page', 'free-library-reader-active' ) === $shortcode->filter_reader_body_class( array( 'page' ) ), 'The reader body carries the mark the reader uses.' );
preview_assert( 'not-a-list' === $shortcode->filter_reader_body_class( 'not-a-list' ), 'A malformed class list passes through.' );
ob_start();
$shortcode->print_reader_shell_style();
$reader_style = (string) ob_get_clean();
preview_assert( 0 === strpos( $reader_style, '<style id="free-library-reader-shell-first-paint">@media (scripting:enabled)' ) && false !== strpos( $reader_style, 'body.free-library-reader-active #free-library-app-root.free-library-reader-host' ), 'The reader layout is printed for scripting clients only.' );
preview_assert( 1 === substr_count( $reader_style, '</style>' ), 'The reader layout cannot close its own style element early.' );
preview_assert( 1 === preg_match( '#</style>\s*<script id="free-library-reader-shell-guard" data-build="https://example\.test/wp-content/plugins/free-library/build/">#', $reader_style ) && 1 === substr_count( $reader_style, '</script>' ), 'The reader layout comes with the script that withdraws it, told where the application is served from.' );
$GLOBALS['preview_reader_document'] = false;
echo "Collection preview shortcode passed ({$assertions} assertions).\n";

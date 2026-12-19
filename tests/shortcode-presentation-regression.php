<?php
/**
 * Current shortcode roots, React-first bootstrap ownership and late stylesheet delivery.
 *
 * @package Free_Library_Tests
 */

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/' );
define( 'FREE_LIBRARY_PREFIX', 'free_library' );

$GLOBALS['shortcode_style']        = array(
	'enqueued' => false,
	'done'     => false,
);
$GLOBALS['shortcode_style_prints'] = 0;

$GLOBALS['shortcode_presentation_assertions'] = 0;

/**
 * Stop this isolated fixture on a failed invariant.
 *
 * @param bool   $condition Observed result.
 * @param string $message Failure explanation.
 */
function shortcode_presentation_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
	++$GLOBALS['shortcode_presentation_assertions'];
}

/**
 * Escape fixture attributes without WordPress bootstrap.
 *
 * @param mixed $value Attribute value.
 * @return string Escaped value.
 */
function esc_attr( $value ) {
	return htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8' );
}

/**
 * Record the actual shortcode registration.
 *
 * @param string               $tag Shortcode name.
 * @param array{object,string} $callback Actual instance callback.
 */
function add_shortcode( $tag, $callback ) {
	$GLOBALS['shortcode_callbacks'][ $tag ] = $callback;
}

/**
 * Record the actual action registration.
 *
 * @param string               $hook Action name.
 * @param array{object,string} $callback Actual instance callback.
 */
function add_action( $hook, $callback ) {
	$GLOBALS['shortcode_hooks'][ $hook ] = $callback;
}

/**
 * Record the actual filter registration.
 *
 * @param string               $hook Filter name.
 * @param array{object,string} $callback Actual instance callback.
 */
function add_filter( $hook, $callback ) {
	$GLOBALS['shortcode_hooks'][ $hook ] = $callback;
}

/**
 * Return controlled WordPress stylesheet state.
 *
 * @param string $handle Requested stylesheet.
 * @param string $status Requested state.
 * @return bool Whether that state is present.
 */
function wp_style_is( $handle, $status ) {
	shortcode_presentation_assert( 'free-library-react' === $handle, 'Only the Library stylesheet is inspected.' );
	return $GLOBALS['shortcode_style'][ $status ] ?? false;
}
/**
 * Record stylesheet delivery and its native completion state.
 *
 * @param string $handle Requested stylesheet.
 */
function wp_print_styles( $handle ) {
	shortcode_presentation_assert( 'free-library-react' === $handle, 'Only the Library stylesheet is printed.' );
	++$GLOBALS['shortcode_style_prints'];
	$GLOBALS['shortcode_style']['done'] = true;
	echo 'style:free-library-react';
}

require_once dirname( __DIR__ ) . '/free-library/includes/class-free-library-shortcode.php';

$reflection      = new ReflectionClass( Free_Library_Shortcode::class );
$shortcode       = Free_Library_Shortcode::instance();
$root_attributes = $reflection->getMethod( 'root_attributes' );
shortcode_presentation_assert( array( $shortcode, 'render_shortcode' ) === $GLOBALS['shortcode_callbacks']['free_library'], 'The canonical shortcode remains registered.' );
shortcode_presentation_assert( array( $shortcode, 'protect_collection_embed_page' ) === $GLOBALS['shortcode_hooks']['template_redirect'], 'The early collection privacy guard remains registered.' );
shortcode_presentation_assert( array( $shortcode, 'print_embed_assets_in_footer' ) === $GLOBALS['shortcode_hooks']['wp_print_footer_scripts'], 'The footer hook delivers current embed assets.' );
shortcode_presentation_assert( array( $shortcode, 'filter_reader_body_class' ) === $GLOBALS['shortcode_hooks']['body_class'] && array( $shortcode, 'print_reader_shell_style' ) === $GLOBALS['shortcode_hooks']['wp_head'], 'A reader address is marked in the body classes and the head.' );

$mount_attributes = $root_attributes->invoke( $shortcode, '', array( 'id' => 'free-library-app-root' ) );
shortcode_presentation_assert( false !== strpos( $mount_attributes, 'id="free-library-app-root"' ), 'The catalogue mount keeps its exact root id.' );
foreach ( array(
	'data-iarf-product="free-library"',
	'data-iarf-app="free-library"',
	'data-iarf-product-kind="react-shadow"',
	'data-free-library-product="free-library"',
	'data-free-library-app="free-library"',
	'data-free-library-product-kind="react-shadow"',
) as $expected_attribute ) {
	shortcode_presentation_assert( false !== strpos( $mount_attributes, $expected_attribute ), 'The catalogue mount keeps its ' . $expected_attribute . ' marker.' );
}

$embed_attributes = $root_attributes->invoke(
	$shortcode,
	'free-library-embedded-item free-library-app-scope',
	array(
		'data-item-id'     => 42,
		'data-share-token' => 'share-token',
	),
	'embedded-item'
);
foreach ( array(
	'data-item-id="42"',
	'data-share-token="share-token"',
	'data-iarf-product-kind="embedded-item"',
	'data-free-library-product="free-library"',
	'data-free-library-app="free-library"',
	'data-free-library-product-kind="embedded-item"',
) as $expected_attribute ) {
	shortcode_presentation_assert( false !== strpos( $embed_attributes, $expected_attribute ), 'Embedded roots keep their exact ' . $expected_attribute . ' marker.' );
}
shortcode_presentation_assert( false !== strpos( $embed_attributes, 'class="free-library-embedded-item free-library-app-scope iarf-app iarf-app--free-library' ), 'Embedded roots retain the existing class composition.' );
shortcode_presentation_assert( false !== strpos( $embed_attributes, 'free-library-app free-library-app--free-library' ), 'Embedded roots include the neutral class aliases.' );

$hostile_attributes = $root_attributes->invoke(
	$shortcode,
	'safe-class"><script>alert(1)</script> onmouseover="alert(2)',
	array(
		'data-safe-value'         => '<script>alert(3)</script>" onerror="alert(4)',
		'onload'                  => 'alert(5)',
		'data-bad" onfocus="evil' => 'alert(6)',
		'DATA-UPPERCASE'          => 'alert(7)',
	)
);
shortcode_presentation_assert( false !== strpos( $hostile_attributes, 'data-safe-value="&lt;script&gt;alert(3)&lt;/script&gt;&quot; onerror=&quot;alert(4)' ), 'Attribute values remain escaped inside the owned fragment.' );
shortcode_presentation_assert( false !== strpos( $hostile_attributes, '&lt;script&gt;alert(1)&lt;/script&gt; onmouseover=&quot;alert(2)' ), 'The complete class value remains escaped inside its class attribute.' );
shortcode_presentation_assert( false === strpos( $hostile_attributes, '<script' ) && false === strpos( $hostile_attributes, ' onload="' ) && false === strpos( $hostile_attributes, ' onfocus="' ) && false === strpos( $hostile_attributes, ' onmouseover="' ), 'Hostile names and class content cannot create script or event attributes.' );
shortcode_presentation_assert( false === strpos( $hostile_attributes, 'DATA-UPPERCASE' ) && false === strpos( $hostile_attributes, 'data-bad"' ), 'Invalid attribute names are dropped rather than escaped into markup.' );

// The HTML preview pipeline is retired; initial JSON still has one owner.
$router_source    = (string) file_get_contents( dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-router.php' );
$shortcode_source = (string) file_get_contents( dirname( __DIR__ ) . '/free-library/includes/class-free-library-shortcode.php' );
shortcode_presentation_assert( false === strpos( $router_source . $shortcode_source, '$free_library_pre_rendered_content' ), 'No runtime preview global remains.' );
shortcode_presentation_assert( false === strpos( $router_source, 'const initialFreeLibraryState' ), 'The unused competing JavaScript constant is retired.' );
shortcode_presentation_assert( false !== strpos( $shortcode_source, "wp_localize_script( 'free-library-react', 'freeLibraryInitialState', $" . 'initial_state )' ), 'Authorized initial JSON retains its existing owner.' );
shortcode_presentation_assert( false !== strpos( $shortcode_source, 'free_library_render_boot_placeholder' ), 'Shortcode mounts use the shared loading and noscript boundary.' );
shortcode_presentation_assert( ! is_file( dirname( __DIR__ ) . '/free-library/includes/free-library-ssr-presentation.php' ), 'The duplicate visual renderer module is retired.' );

$render_footer = static function () use ( $shortcode ): string {
	ob_start();
	$shortcode->print_embed_assets_in_footer();
	return (string) ob_get_clean();
};
shortcode_presentation_assert( '' === $render_footer() && 0 === $GLOBALS['shortcode_style_prints'], 'A page without embeds emits no Library footer markup.' );
$embed_assets_needed = $reflection->getProperty( 'embed_assets_needed' );
$embed_assets_needed->setValue( null, true );
$GLOBALS['shortcode_style']['enqueued'] = false;
shortcode_presentation_assert( '' === $render_footer() && 0 === $GLOBALS['shortcode_style_prints'], 'An absent stylesheet is not printed or replaced with legacy markup.' );
$GLOBALS['shortcode_style']['enqueued'] = true;
$footer                                 = $render_footer();
shortcode_presentation_assert( 'style:free-library-react' === $footer, 'A late-enqueued embed stylesheet reaches the document before the shadow bootstrap, without templates or hidden modals.' );
shortcode_presentation_assert( 1 === $GLOBALS['shortcode_style_prints'], 'A late stylesheet is printed once.' );
shortcode_presentation_assert( '' === $render_footer() && 1 === $GLOBALS['shortcode_style_prints'], 'WordPress stylesheet completion prevents duplicate footer delivery.' );

fwrite( STDOUT, 'Shortcode presentation regression passed (' . (int) $GLOBALS['shortcode_presentation_assertions'] . " assertions).\n" );

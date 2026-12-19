<?php // phpcs:ignore WordPress.Files.FileName.NotHyphenatedLowercase -- Keep the fixed dotted contract-test filename.
// phpcs:disable Universal.Files.SeparateFunctionsFromOO.Mixed -- This fixture must declare its WordPress stubs and driver in one file.

/**
 * Verify that host chrome loads only for the host adapter.
 *
 * The adapter is the option `free_library_host_adapter` read through the
 * filter of the same name: absent means `iarf` (existing installs keep their
 * look), `none` loads no adapter stylesheet, and any other answer is `iarf`.
 *
 * @package Free_Library
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', dirname( __DIR__ ) . DIRECTORY_SEPARATOR );
}

$GLOBALS['host_adapter_option']   = null;
$GLOBALS['host_adapter_filter']   = null;
$GLOBALS['host_adapter_enqueued'] = array();

/* phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- The actual assets class requires these exact WordPress functions in this standalone fixture. */
/**
 * Read the queued host adapter option.
 *
 * @param string $name    Option name.
 * @param mixed  $default Value when the option is absent.
 * @return mixed Option value.
 */
function get_option( $name, $default = false ) {
	if ( 'free_library_host_adapter' === $name && null !== $GLOBALS['host_adapter_option'] ) {
		return $GLOBALS['host_adapter_option'];
	}

	return $default;
}

/**
 * Replace the host adapter when the fixture queued one.
 *
 * @param string $hook  Hook name.
 * @param mixed  $value Earlier value.
 * @return mixed Filtered value.
 */
function apply_filters( $hook, $value ) {
	if ( 'free_library_host_adapter' === $hook && null !== $GLOBALS['host_adapter_filter'] ) {
		return $GLOBALS['host_adapter_filter'];
	}

	return $value;
}

/**
 * Record an enqueued stylesheet handle.
 *
 * @param string $handle Stylesheet handle.
 * @return void
 */
function wp_enqueue_style( $handle ) {
	$GLOBALS['host_adapter_enqueued'][] = $handle;
}
/* phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound */

require_once dirname( __DIR__ ) . '/free-library/includes/class-free-library-frontend-assets.php';

/**
 * Assert one expected value without a test framework.
 *
 * @param mixed  $expected Expected value.
 * @param mixed  $actual   Actual value.
 * @param string $label    Failure context.
 * @return void
 */
function host_adapter_assert_same( $expected, $actual, string $label ): void {
	if ( $expected === $actual ) {
		return;
	}

	fwrite( STDERR, 'FAIL: ' . $label . ' (expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ")\n" ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- Standalone fixture diagnostics only.
	exit( 1 );
}

$resolver  = new ReflectionMethod( 'Free_Library_Frontend_Assets', 'host_adapter' );
$enqueue   = new ReflectionMethod( 'Free_Library_Frontend_Assets', 'enqueue_host_adapter' );
$read      = static function () use ( $resolver ): string {
	$value = $resolver->invoke( null );
	return is_string( $value ) ? $value : '';
};
$enqueued  = static function () use ( $enqueue ): array {
	$GLOBALS['host_adapter_enqueued'] = array();
	$enqueue->invoke( null );
	return $GLOBALS['host_adapter_enqueued'];
};

$GLOBALS['host_adapter_option'] = null;
$GLOBALS['host_adapter_filter'] = null;
host_adapter_assert_same( 'iarf', $read(), 'An absent option keeps the host adapter.' );

foreach ( array( 'iarf' => 'iarf', 'none' => 'none', 'other' => 'iarf', '' => 'iarf' ) as $option => $expected ) {
	$GLOBALS['host_adapter_option'] = $option;
	host_adapter_assert_same( $expected, $read(), 'Option ' . var_export( $option, true ) . ' resolves.' );
}

$GLOBALS['host_adapter_option'] = 'iarf';
$GLOBALS['host_adapter_filter'] = 'none';
host_adapter_assert_same( 'none', $read(), 'The filter can turn the adapter off.' );
$GLOBALS['host_adapter_option'] = 'none';
$GLOBALS['host_adapter_filter'] = 'iarf';
host_adapter_assert_same( 'iarf', $read(), 'The filter can turn the adapter on.' );

$GLOBALS['host_adapter_option'] = null;
$GLOBALS['host_adapter_filter'] = null;
host_adapter_assert_same( array( 'free-library-host-adapter' ), $enqueued(), 'The host adapter stylesheet is enqueued by default.' );
$GLOBALS['host_adapter_option'] = 'none';
host_adapter_assert_same( array(), $enqueued(), 'A neutral host enqueues no adapter stylesheet.' );

host_adapter_assert_same(
	true,
	is_file( dirname( __DIR__ ) . '/free-library/assets/css/free-library-host-adapter-iarf.css' ),
	'The adapter stylesheet exists.'
);

<?php // phpcs:ignore WordPress.Files.FileName.NotHyphenatedLowercase -- Preserve the repository standalone *.test.php naming convention.
/**
 * The product name helper: one safe default and a filtered installation name.
 *
 * The fixture defines no translation function, as the helper is called before
 * WordPress loads translations; if it asked for a translation this file would
 * stop on an undefined function.
 *
 * @package FreeLibrary
 */

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/' );

if ( ! function_exists( 'add_action' ) ) {
	/**
	 * Keep helper hook registration inert in this isolated CLI fixture.
	 *
	 * @return void
	 */
	function add_action() {}
}

$GLOBALS['product_name_assertions']   = 0;
$GLOBALS['product_name_filter']       = null;
$GLOBALS['product_name_has_filter']   = false;
$GLOBALS['product_name_filter_calls'] = 0;
$GLOBALS['product_name_filter_hook']  = '';
$GLOBALS['product_name_filter_value'] = null;

/**
 * Stop the fixture on an unmet invariant.
 *
 * @param bool   $condition Fixture condition.
 * @param string $message Fixture message.
 * @return void
 */
function product_name_assert( bool $condition, string $message ): void {
	if ( $condition ) {
		++$GLOBALS['product_name_assertions'];
		return;
	}
	fwrite( STDERR, "Product name helper regression failed: {$message}\n" );
	exit( 1 );
}

require_once __DIR__ . '/../free-library/includes/free-library-helpers.php';

/**
 * Answer the product name filter with the fixture's current value.
 *
 * @param string $hook Filter name.
 * @param mixed  $value Default value.
 * @return mixed Filtered value.
 */
function apply_filters( $hook, $value ) {
	if ( 'free_library_product_name' === $hook ) {
		++$GLOBALS['product_name_filter_calls'];
		$GLOBALS['product_name_filter_hook']  = $hook;
		$GLOBALS['product_name_filter_value'] = $value;
		return $GLOBALS['product_name_has_filter'] ? $GLOBALS['product_name_filter'] : $value;
	}
	return $value;
}

product_name_assert( 'Carlina Library' === free_library_product_name(), 'The unfiltered name is the default.' );
product_name_assert( 1 === $GLOBALS['product_name_filter_calls'] && 'free_library_product_name' === $GLOBALS['product_name_filter_hook'], 'The helper asks its documented filter exactly once.' );
product_name_assert( 'Carlina Library' === $GLOBALS['product_name_filter_value'], 'The filter receives the default as its value.' );

$GLOBALS['product_name_has_filter'] = true;
$GLOBALS['product_name_filter']     = 'IARF Library';
product_name_assert( 'IARF Library' === free_library_product_name(), 'A non-empty string overrides the default.' );

$GLOBALS['product_name_filter'] = '  Spaced Library  ';
product_name_assert( 'Spaced Library' === free_library_product_name(), 'The override is trimmed.' );

foreach ( array( '', '   ', array( 'Library' ), 42, false, null ) as $invalid ) {
	$GLOBALS['product_name_filter'] = $invalid;
	product_name_assert( 'Carlina Library' === free_library_product_name(), 'An empty or non-string filter result keeps the default: ' . gettype( $invalid ) );
}

fwrite( STDOUT, 'Product name helper passed (' . $GLOBALS['product_name_assertions'] . " assertions).\n" );

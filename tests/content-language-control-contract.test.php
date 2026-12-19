<?php // phpcs:ignore WordPress.Files.FileName.NotHyphenatedLowercase -- Keep the fixed dotted contract-test filename.
// phpcs:disable Universal.Files.SeparateFunctionsFromOO.Mixed -- This fixture must declare its WordPress stubs and driver in one file.

/**
 * Verify that the bootstrap settings report whether the theme owns the
 * content-language choice.
 *
 * The theme answers `iarf_content_language_control` only while its global
 * control renders: an array whose owner is `iarf-theme`. Everything else keeps
 * Library's own selectors, so the flag must stay '' without that exact answer.
 *
 * @package Free_Library
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', dirname( __DIR__ ) . DIRECTORY_SEPARATOR );
}

$GLOBALS['content_language_control_answer'] = null;
$GLOBALS['content_language_control_calls']  = array();

/* phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- The actual assets class requires this exact WordPress function in this standalone fixture. */
/**
 * Answer the language-control hook from the queued fixture value.
 *
 * @param string $hook  Hook name.
 * @param mixed  $value Earlier value.
 * @return mixed Queued control answer for the language-control hook.
 */
function apply_filters( $hook, $value ) {
	$GLOBALS['content_language_control_calls'][] = array( $hook, $value );
	if ( 'iarf_content_language_control' === $hook ) {
		return $GLOBALS['content_language_control_answer'];
	}

	return $value;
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
function content_language_control_assert_same( $expected, $actual, string $label ): void {
	if ( $expected === $actual ) {
		return;
	}

	fwrite( STDERR, 'FAIL: ' . $label . ' (expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ")\n" ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- Standalone fixture diagnostics only.
	exit( 1 );
}

$method = new ReflectionMethod( 'Free_Library_Frontend_Assets', 'content_language_control' );

/**
 * Read the computed flag once.
 *
 * @param mixed $answer Queued filter answer.
 * @param ReflectionMethod $method Private static helper.
 * @return string Computed flag.
 */
function content_language_control_read( $answer, ReflectionMethod $method ): string {
	$GLOBALS['content_language_control_answer'] = $answer;
	$GLOBALS['content_language_control_calls']  = array();

	$value = $method->invoke( null );

	content_language_control_assert_same(
		array(
			array( 'iarf_content_language_control', null ),
		),
		$GLOBALS['content_language_control_calls'],
		'The flag must ask the theme filter exactly once with a null default.'
	);

	return is_string( $value ) ? $value : '';
}

content_language_control_assert_same(
	'theme',
	content_language_control_read(
		array(
			'owner'     => 'iarf-theme',
			'version'   => 1,
			'languages' => array( 'en', 'de' ),
		),
		$method
	),
	'The theme owner must mark the choice as owned.'
);

foreach (
	array(
		'no answer'             => null,
		'other owner'           => array(
			'owner'     => 'another-theme',
			'version'   => 1,
			'languages' => array( 'en' ),
		),
		'missing owner'         => array(
			'version'   => 1,
			'languages' => array( 'en' ),
		),
		'non-string owner'      => array( 'owner' => array( 'iarf-theme' ) ),
		'boolean owner'         => array( 'owner' => true ),
		'empty array'           => array(),
		'string answer'         => 'theme',
		'numeric answer'        => 1,
		'boolean answer'        => true,
		'object answer'         => (object) array( 'owner' => 'iarf-theme' ),
	) as $label => $answer
) {
	content_language_control_assert_same(
		'',
		content_language_control_read( $answer, $method ),
		'Only the exact theme answer owns the choice: ' . $label . '.'
	);
}

$assets = (string) file_get_contents( dirname( __DIR__ ) . '/free-library/includes/class-free-library-frontend-assets.php' );
if ( ! preg_match( "/'content_language_control'\s*=>\s*self::content_language_control\(\),/", $assets ) ) {
	fwrite( STDERR, "FAIL: the localized settings must carry content_language_control.\n" );
	exit( 1 );
}

fwrite( STDOUT, "content-language-control contract: ok\n" );

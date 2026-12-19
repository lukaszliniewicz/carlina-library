<?php
// phpcs:ignoreFile WordPress.Files.FileName.NotHyphenatedLowercase, WordPress.Files.FileName.InvalidClassFileName -- Standalone contract fixture path is fixed by the PHP contract runner.
/**
 * Revision 4 cases run against the vendored translation contract.
 *
 * The case file is the contract's own fixtures/r4-cases.json, copied beside
 * the test so the Library proves the exact behaviour it vendors.
 *
 * @package FreeLibrary
 */

declare( strict_types=1 );

$root     = dirname( __DIR__ );
$copy     = $root . '/free-library/includes/translation-v1/class-translation-contract-v1.php';
$fixtures = __DIR__ . '/fixtures/translation-v1/r4-cases.json';
$failures = 0;

/**
 * @param bool   $condition Condition.
 * @param string $message   Message.
 */
function r4_library_check( bool $condition, string $message ): void {
	global $failures;
	if ( ! $condition ) {
		++$failures;
		fwrite( STDERR, "FAIL: {$message}\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Standalone contract fixture writes failures to STDERR.
	}
}

if ( ! is_file( $copy ) ) {
	r4_library_check( false, 'The vendored translation contract is absent.' );
} else {
	require_once $copy;
}

r4_library_check( defined( 'IARF_Translation_Contract_V1::REVISION' ) && IARF_Translation_Contract_V1::REVISION >= 4, 'The vendored contract is not revision 4 or later.' );
foreach ( array( 'manifest_check', 'check_unit', 'unit_bytes', 'fit_packet', 'unit_problem', 'markup_problem', 'result_problem', 'selector', 'cursor_encode', 'cursor_decode', 'reply_problems' ) as $method ) {
	r4_library_check( method_exists( 'IARF_Translation_Contract_V1', $method ), 'The vendored contract lacks ' . $method . '().' );
}

if ( ! is_file( $fixtures ) ) {
	r4_library_check( false, 'The revision 4 case file is absent.' );
	exit( 1 );
}
$cases = json_decode( (string) file_get_contents( $fixtures ), true, 512, JSON_THROW_ON_ERROR );
r4_library_check( is_array( $cases ) && count( $cases ) >= 300, 'The revision 4 case file holds at least 300 cases.' );

foreach ( $cases as $index => $case ) {
	$name   = is_string( $case['name'] ?? null ) ? $case['name'] : '';
	$fn     = $case['fn'] ?? null;
	$args   = $case['args'] ?? null;
	$expect = $case['expect'] ?? null;
	$label  = 'case ' . $index . ' (' . $name . ')';
	r4_library_check( '' !== $name, 'case ' . $index . ' has a name' );
	if ( ! is_string( $fn ) || ! is_array( $args ) || ! method_exists( 'IARF_Translation_Contract_V1', $fn ) ) {
		r4_library_check( false, $label . ' names a public method' );
		continue;
	}
	try {
		$actual = IARF_Translation_Contract_V1::{$fn}( ...$args );
	} catch ( InvalidArgumentException $error ) {
		r4_library_check( is_array( $expect ) && true === ( $expect['throws'] ?? false ), $label . ' threw but should not have' );
		continue;
	}
	if ( is_array( $expect ) && true === ( $expect['throws'] ?? false ) ) {
		r4_library_check( false, $label . ' should have thrown' );
		continue;
	}
	if ( 'reply_problems' === $fn && is_array( $expect ) && array_key_exists( 'problems', $expect ) ) {
		r4_library_check( is_array( $actual ) && count( $actual ) === $expect['problems'], $label . ' should report ' . $expect['problems'] . ' problems; got ' . json_encode( $actual ) );
		continue;
	}
	if ( is_array( $expect ) && array_keys( $expect ) === array( 'sha256' ) ) {
		r4_library_check( is_array( $actual ) && hash( 'sha256', IARF_Translation_Contract_V1::canonical_json( $actual ) ) === $expect['sha256'], $label . ' differs from its pinned hash' );
		continue;
	}
	r4_library_check( $actual === $expect, $label . ' differs from its pinned value: ' . json_encode( $actual, JSON_UNESCAPED_UNICODE ) );
}

fwrite( STDOUT, "Translation contract revision 4: " . count( $cases ) . " cases, {$failures} failures.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Standalone contract fixture prints its summary.
exit( $failures > 0 ? 1 : 0 );

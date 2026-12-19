<?php
// phpcs:ignoreFile WordPress.Files.FileName.NotHyphenatedLowercase, WordPress.Files.FileName.InvalidClassFileName -- Standalone contract fixture path is fixed by the PHP contract runner.
/**
 * Revision 5 cases run against the vendored translation contract.
 *
 * The case file is the contract's own fixtures/r5-cases.json, copied beside
 * the test so the Library proves the exact behaviour it vendors. Revision 4's
 * own suite runs beside it, unchanged.
 *
 * @package FreeLibrary
 */

declare( strict_types=1 );

$root     = dirname( __DIR__ );
$copy     = $root . '/free-library/includes/translation-v1/class-translation-contract-v1.php';
$fixtures = __DIR__ . '/fixtures/translation-v1/r5-cases.json';
$failures = 0;

/**
 * @param bool   $condition Condition.
 * @param string $message   Message.
 */
function r5_library_check( bool $condition, string $message ): void {
	global $failures;
	if ( ! $condition ) {
		++$failures;
		fwrite( STDERR, "FAIL: {$message}\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Standalone contract fixture writes failures to STDERR.
	}
}

if ( ! is_file( $copy ) ) {
	r5_library_check( false, 'The vendored translation contract is absent.' );
} else {
	require_once $copy;
}

r5_library_check( defined( 'IARF_Translation_Contract_V1::REVISION' ) && IARF_Translation_Contract_V1::REVISION >= 5, 'The vendored contract is not revision 5 or later.' );
r5_library_check( in_array( 'probe_right', IARF_Translation_Contract_V1::REASONS, true ), 'probe_right is a reason.' );
r5_library_check( 'skipped' === ( IARF_Translation_Contract_V1::REASON_ENDINGS['probe_right'] ?? null ), 'probe_right ends a unit as skipped.' );
foreach ( array( 'check_probes', 'manifest_check', 'check_unit' ) as $method ) {
	r5_library_check( method_exists( 'IARF_Translation_Contract_V1', $method ), 'The vendored contract lacks ' . $method . '().' );
}

if ( ! is_file( $fixtures ) ) {
	r5_library_check( false, 'The revision 5 case file is absent.' );
	exit( 1 );
}
$cases = json_decode( (string) file_get_contents( $fixtures ), true, 512, JSON_THROW_ON_ERROR );
r5_library_check( is_array( $cases ) && count( $cases ) >= 20, 'The revision 5 case file holds at least 20 cases.' );

foreach ( $cases as $index => $case ) {
	$name   = is_string( $case['name'] ?? null ) ? $case['name'] : '';
	$fn     = $case['fn'] ?? null;
	$args   = $case['args'] ?? null;
	$expect = $case['expect'] ?? null;
	$label  = 'case ' . $index . ' (' . $name . ')';
	r5_library_check( '' !== $name, 'case ' . $index . ' has a name' );
	if ( ! is_string( $fn ) || ! is_array( $args ) || ! method_exists( 'IARF_Translation_Contract_V1', $fn ) ) {
		r5_library_check( false, $label . ' names a public method' );
		continue;
	}
	try {
		$actual = IARF_Translation_Contract_V1::{$fn}( ...$args );
	} catch ( InvalidArgumentException $error ) {
		r5_library_check( is_array( $expect ) && true === ( $expect['throws'] ?? false ), $label . ' threw but should not have' );
		continue;
	}
	if ( is_array( $expect ) && true === ( $expect['throws'] ?? false ) ) {
		r5_library_check( false, $label . ' should have thrown' );
		continue;
	}
	if ( 'reply_problems' === $fn && is_array( $expect ) && array_key_exists( 'problems', $expect ) ) {
		r5_library_check( is_array( $actual ) && count( $actual ) === $expect['problems'], $label . ' should report ' . $expect['problems'] . ' problems; got ' . json_encode( $actual ) );
		continue;
	}
	r5_library_check( $actual === $expect, $label . ' differs from its pinned value: ' . json_encode( $actual, JSON_UNESCAPED_UNICODE ) );
}

// The same run and units always give the same probes, whatever the map order.
$units = array();
for ( $i = 0; $i < 12; $i++ ) {
	$units[ 'library-item:' . ( $i + 1 ) . ':title' ] = array( 'format' => 'plain', 'english' => 'A long enough English passage ' . $i, 'current' => 'A long enough translated passage ' . $i );
}
$first = IARF_Translation_Contract_V1::check_probes( 'run-key-determinism', $units );
$again = IARF_Translation_Contract_V1::check_probes( 'run-key-determinism', array_reverse( $units, true ) );
r5_library_check( $first === $again, 'The same run and units always give the same probes.' );
r5_library_check( 1 === count( $first ) && isset( $first[0]['english_of'], $first[0]['current_of'] ) && $first[0]['english_of'] !== $first[0]['current_of'], 'A probe names a target and a different donor.' );

// The count is max(1, round(n/50)) from ten units up, and none below ten.
$sizes = array( 9 => 0, 10 => 1, 49 => 1, 50 => 1, 51 => 1, 74 => 1, 75 => 2, 124 => 2, 125 => 3, 200 => 4 );
foreach ( $sizes as $n => $want ) {
	$set = array();
	for ( $i = 0; $i < $n; $i++ ) {
		$set[ 'library-item:' . ( $i + 1 ) . ':description' ] = array( 'format' => 'html', 'english' => '<p>English paragraph number ' . $i . ' here</p>', 'current' => '<p>Translated paragraph number ' . $i . ' here</p>' );
	}
	r5_library_check( count( IARF_Translation_Contract_V1::check_probes( 'run-key-count', $set ) ) === $want, $n . ' units get ' . $want . ' probes' );
}

// The pins the README records.
r5_library_check( '3f24cc652f20ebbfcaaf4997b9b00bcf969ee74cf9383539bf1aaf94ef81d49d' === hash_file( 'sha256', $fixtures ), 'The revision 5 fixture file matches its pin.' );
$ten_units = array();
for ( $i = 0; $i < 10; $i++ ) {
	$ten_units[ 'site:1:block:' . $i ] = array( 'format' => 'html', 'english' => str_pad( 'English passage number ' . $i . ' ', 30, 'x' ), 'current' => str_pad( 'Translated passage number ' . $i . ' ', 30, 'y' ) );
}
r5_library_check( '12eda2f88af8254d2016586227ba2c547ad3ec850cf2821286dbd4757dbec8e9' === hash( 'sha256', IARF_Translation_Contract_V1::canonical_json( IARF_Translation_Contract_V1::check_probes( 'run-key-10', $ten_units ) ) ), 'The ten-unit probe list matches its pin.' );
$pinned = IARF_Translation_Contract_V1::manifest_check(
	'library_item_metadata_translation',
	'^library-item:[1-9][0-9]*:(?:title|description)$',
	array( 'text' ),
	array(),
	array(
		'formats'         => array( 'text' => 'plain' ),
		'max_units'       => 32,
		'source_language' => 'en',
		'target_language' => 'pl',
		'glossary'        => array(
			array( 'source' => 'Council', 'target' => 'Rada', 'note' => 'IARF governing body' ),
			array( 'source' => 'religious freedom', 'target' => 'wolność religijna' ),
		),
	)
);
r5_library_check( 'f48ba8e246add9a7b7c617832a71799e9feb86eb3d017f9f486eb198e1641242' === $pinned['protocol_hash'], 'The Library check manifest hash is unchanged.' );
r5_library_check( 'check' === ( $pinned['pass'] ?? null ), 'The Library check manifest declares the check pass.' );

// Revision 4's own suite still passes, unchanged.
$command = escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/translation-contract-r4.test.php' );
$output  = array();
$status  = 0;
exec( $command, $output, $status );
r5_library_check( 0 === $status && array() !== $output && str_starts_with( (string) end( $output ), 'Translation contract revision 4:' ), 'translation-contract-r4.test.php still passes unchanged.' );

fwrite( STDOUT, 'Translation contract revision 5: ' . count( $cases ) . " cases, {$failures} failures.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Standalone contract fixture prints its summary.
exit( $failures > 0 ? 1 : 0 );

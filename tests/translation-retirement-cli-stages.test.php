<?php
// phpcs:ignoreFile WordPress.Files.FileName.NotHyphenatedLowercase, WordPress.Files.FileName.InvalidClassFileName -- Parent integration requires this exact standalone test path.
/**
 * Pin the retirement CLI's closed stage vocabulary to the service's stages.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}

require_once dirname( __DIR__ ) . '/free-library/includes/class-free-library-translation-retirement-cli.php';

$closed_stage = new ReflectionMethod( 'Free_Library_Translation_Retirement_CLI', 'closed_stage' );
$closed_stage->setAccessible( true );

$checks   = 0;
$failures = 0;

/**
 * Record one assertion.
 *
 * @param bool   $condition Whether the assertion passed.
 * @param string $message   Diagnostic label for a failure.
 * @return void
 */
function retirement_cli_stage_assert( bool $condition, string $message ): void {
	global $checks, $failures;
	++$checks;
	if ( $condition ) {
		return;
	}
	++$failures;
	fwrite( STDERR, "FAIL: {$message}\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- The standalone CLI fixture writes failures to STDERR.
}

// Every stage the service can assign must survive the CLI's closed list.
$service = (string) file_get_contents( dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-translation-retirement.php' );
preg_match_all( "/\\\$stage\\s*=\\s*'([a-z0-9_]+)'/", $service, $matches );
$stages = array_values( array_unique( $matches[1] ) );
retirement_cli_stage_assert( in_array( 'restore_replay_postimage', $stages, true ), 'the service still reports restore_replay_postimage' );
foreach ( $stages as $stage ) {
	retirement_cli_stage_assert( $stage === $closed_stage->invoke( null, $stage ), "stage {$stage} is reported unchanged" );
}

// Anything outside the service vocabulary stays finite.
retirement_cli_stage_assert( 'service' === $closed_stage->invoke( null, 'unexpected_stage' ), 'an unknown stage collapses to service' );

fwrite( STDOUT, "Translation retirement CLI stages: {$checks} checks, {$failures} failures.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- The standalone CLI fixture prints its summary to STDOUT.
exit( $failures ? 1 : 0 );

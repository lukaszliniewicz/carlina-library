<?php // phpcs:ignore WordPress.Files.FileName.NotHyphenatedLowercase -- Preserve the repository standalone *.test.php naming convention.
/**
 * Isolated compatibility fixture for the SQL date helper.
 *
 * @package FreeLibrary
 */

error_reporting( E_ALL ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.prevent_path_disclosure_error_reporting, WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_error_reporting -- The isolated CLI fixture enables complete diagnostics.

define( 'ABSPATH', __DIR__ . '/../' );

if ( ! function_exists( 'add_action' ) ) {
	/**
	 * Keep helper hook registration inert in this isolated CLI fixture.
	 *
	 * @param mixed ...$date_helper_compatibility_hook_args Hook registration arguments.
	 * @return void
	 */
	function add_action( ...$date_helper_compatibility_hook_args ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- This is the required WordPress registration stub for the isolated fixture.
		unset( $date_helper_compatibility_hook_args );
	}
}

$date_helper_compatibility_original_timezone = date_default_timezone_get();
$date_helper_compatibility_source            = __DIR__ . '/../free-library/includes/free-library-helpers.php';
$date_helper_compatibility_base_cases        = array(
	array( null, null ),
	array( '', null ),
	array( '2024', '2024-01-01 00:00:00' ),
	array( '2024-03-02', '2024-03-02 00:00:00' ),
	array( 'May 1 2024 14:15:16', '2024-05-01 14:15:16' ),
	array( 'spring 2024', '2024-03-20 00:00:00' ),
	array( 'winter 2024', '2024-12-21 00:00:00' ),
);
$date_helper_compatibility_iso_expected      = array(
	'UTC'              => '2023-12-31 23:30:00',
	'Europe/Warsaw'    => '2024-01-01 00:30:00',
	'America/New_York' => '2023-12-31 18:30:00',
);
$date_helper_compatibility_failures          = array();
$date_helper_compatibility_check_count       = 0;

try {
	require_once $date_helper_compatibility_source;

	foreach ( $date_helper_compatibility_iso_expected as $date_helper_compatibility_timezone => $date_helper_compatibility_iso_expected_value ) {
		// phpcs:ignore WordPress.DateTime.RestrictedFunctions.timezone_change_date_default_timezone_set -- Exercise parsing in an isolated CLI process under each required timezone.
		date_default_timezone_set( $date_helper_compatibility_timezone );

		foreach ( $date_helper_compatibility_base_cases as $date_helper_compatibility_case_index => $date_helper_compatibility_case ) {
			$date_helper_compatibility_input    = $date_helper_compatibility_case[0];
			$date_helper_compatibility_expected = $date_helper_compatibility_case[1];
			$date_helper_compatibility_actual   = free_library_parse_date_for_sql( $date_helper_compatibility_input );
			++$date_helper_compatibility_check_count;

			if ( $date_helper_compatibility_expected !== $date_helper_compatibility_actual ) {
				$date_helper_compatibility_failures[] = sprintf(
					'[%s] base case %d did not match',
					$date_helper_compatibility_timezone,
					$date_helper_compatibility_case_index + 1
				);
			}
		}

		$date_helper_compatibility_iso_input  = '2024-01-01T01:30:00+02:00';
		$date_helper_compatibility_iso_actual = free_library_parse_date_for_sql( $date_helper_compatibility_iso_input );
		++$date_helper_compatibility_check_count;

		if ( $date_helper_compatibility_iso_expected_value !== $date_helper_compatibility_iso_actual ) {
			$date_helper_compatibility_failures[] = sprintf( '[%s] ISO offset case did not match', $date_helper_compatibility_timezone );
		}
	}
} finally {
	// phpcs:ignore WordPress.DateTime.RestrictedFunctions.timezone_change_date_default_timezone_set -- Restore the caller's timezone after the isolated CLI checks.
	date_default_timezone_set( $date_helper_compatibility_original_timezone );
}

if ( ! empty( $date_helper_compatibility_failures ) ) {
	foreach ( $date_helper_compatibility_failures as $date_helper_compatibility_failure ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Emit a CLI-only failure diagnostic.
		fwrite( STDERR, 'FAIL ' . $date_helper_compatibility_failure . PHP_EOL );
	}
	exit( 1 );
}

// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Emit the fixture's CLI-only success diagnostic.
fwrite( STDOUT, 'PASS: ' . $date_helper_compatibility_check_count . " date helper compatibility checks.\n" );

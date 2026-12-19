<?php
// phpcs:ignoreFile WordPress.Files.FileName.NotHyphenatedLowercase, WordPress.Files.FileName.InvalidClassFileName -- Parent integration requires this exact standalone test path.
/**
 * The run-schema readiness probe escapes the LIKE pattern of a table name.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
if ( ! defined( 'ARRAY_A' ) ) {
	define( 'ARRAY_A', 'ARRAY_A' );
}

require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-translation-runs-schema.php';

/**
 * Records the prepared readiness probe and answers each table from a fixed list.
 */
final class Translation_Runs_Schema_Test_DB {
	/** @var string */
	public string $prefix = 'wp_';

	/** @var string */
	public string $last_error = '';

	/** @var array<int,array{0:string,1:array<int,mixed>}> */
	public array $prepared = array();

	/** @var array<int,string> Tables the database reports. */
	public array $tables = array();

	/**
	 * Escape LIKE wildcards as wpdb does.
	 *
	 * @param string $value Value.
	 * @return string Escaped value.
	 */
	public function esc_like( $value ) {
		return addcslashes( (string) $value, '_%\\' );
	}

	/**
	 * Record one prepared statement.
	 *
	 * @param string $format Format.
	 * @param mixed  ...$args Arguments.
	 * @return array{0:string,1:array<int,mixed>} Recorded statement as a value.
	 */
	public function prepare( $format, ...$args ) {
		$this->prepared[] = array( (string) $format, $args );
		return array( (string) $format, $args );
	}

	/**
	 * Answer a readiness probe.
	 *
	 * @param array{0:string,1:array<int,mixed>} $statement Prepared statement.
	 * @return mixed The matching table name, or rows for a column probe.
	 */
	public function get_var( $statement ) {
		$this->last_error = '';
		list( $format, $args ) = $statement;
		if ( str_contains( $format, 'SHOW TABLES LIKE' ) ) {
			$pattern = (string) ( $args[0] ?? '' );
			foreach ( $this->tables as $table ) {
				if ( addcslashes( $table, '_%\\' ) === $pattern ) {
					return $table;
				}
			}
		}
		return null;
	}

	/**
	 * Answer a column probe with every expected column.
	 *
	 * @param array{0:string,1:array<int,mixed>} $statement Prepared statement.
	 * @param mixed                             $mode Output mode.
	 * @return array<int,array<string,string>>
	 */
	public function get_results( $statement, $mode = null ) {
		unset( $mode );
		$this->last_error = '';
		list( $format, $args ) = $statement;
		if ( ! str_contains( $format, 'SHOW COLUMNS FROM' ) ) {
			return array();
		}
		$table = (string) ( $args[0] ?? '' );
		$key   = str_ends_with( $table, 'translation_run_units' )
			? 'translation_run_units'
			: ( str_ends_with( $table, 'translation_batches' ) ? 'translation_batches' : 'translation_runs' );
		return array_map(
			static fn( string $field ): array => array( 'Field' => $field ),
			Free_Library_Translation_Runs_Schema::COLUMNS[ $key ]
		);
	}
}

$checks   = 0;
$failures = 0;

/**
 * Record one assertion.
 *
 * @param bool   $condition Whether the assertion passed.
 * @param string $message   Diagnostic label for a failure.
 * @return void
 */
function translation_runs_schema_assert( bool $condition, string $message ): void {
	global $checks, $failures;
	++$checks;
	if ( $condition ) {
		return;
	}
	++$failures;
	fwrite( STDERR, "FAIL: {$message}\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- The standalone fixture writes failures to STDERR.
}

$db     = new Translation_Runs_Schema_Test_DB();
$tables = array_values( Free_Library_Translation_Runs_Schema::tables( $db ) );
$db->tables = $tables;
translation_runs_schema_assert( Free_Library_Translation_Runs_Schema::ready( $db ), 'every existing run table is ready' );
$like_patterns = array();
foreach ( $db->prepared as $statement ) {
	if ( str_contains( $statement[0], 'SHOW TABLES LIKE' ) ) {
		$like_patterns[] = (string) ( $statement[1][0] ?? '' );
	}
}
translation_runs_schema_assert( 3 === count( $like_patterns ), 'one readiness probe per run table' );
foreach ( $tables as $index => $table ) {
	translation_runs_schema_assert(
		addcslashes( $table, '_%\\' ) === ( $like_patterns[ $index ] ?? null ),
		'the LIKE pattern escapes the table name\'s underscores: ' . $table
	);
}

fwrite( STDOUT, "Translation runs schema readiness: {$checks} checks, {$failures} failures.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- The standalone fixture prints its summary to STDOUT.
exit( $failures ? 1 : 0 );

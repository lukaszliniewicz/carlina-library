<?php // phpcs:ignore WordPress.Files.FileName.NotHyphenatedLowercase, WordPress.Files.FileName.InvalidClassFileName -- Existing dotted test filename contains required WordPress test doubles.
/**
 * Exercise the real localization stale-marker boundary without WordPress or database I/O.
 *
 * The optional method selector records canonical and strict failures before repair.
 */
// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound -- The isolated fixture groups its WordPress dependency doubles in one file.
declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );

/**
 * Minimal WordPress error double for the standalone localization-service fixture.
 */
final class WP_Error {
	/**
	 * Error code returned by the fixture's error helpers.
	 *
	 * @var string
	 */
	public $code;

	/**
	 * Human-readable error message returned by the fixture's error helpers.
	 *
	 * @var string
	 */
	public $message;

	/**
	 * Structured error details returned by the fixture's error helpers.
	 *
	 * @var array
	 */
	public $data;

	/**
	 * Store a finite error result for the standalone fixture.
	 *
	 * @param string $code    Error identifier.
	 * @param string $message Safe error message.
	 * @param array  $data    Structured error details.
	 */
	public function __construct( $code, $message, $data ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
	}

	/**
	 * Return the fixture error identifier.
	 *
	 * @return string Error identifier.
	 */
	public function get_error_code() {
		return $this->code;
	}

	/**
	 * Return the fixture error message.
	 *
	 * @return string Error message.
	 */
	public function get_error_message() {
		return $this->message;
	}

	/**
	 * Return the fixture error details.
	 *
	 * @return array Error details.
	 */
	public function get_error_data() {
		return $this->data;
	}
}

/**
 * Provide the translation function needed by the localization service.
 *
 * @param string $text   Text to translate.
 * @param string $domain Translation domain.
 * @return string Untranslated fixture text.
 */
function __( $text, $domain = '' ) { // phpcs:ignore Universal.Files.SeparateFunctionsFromOO.Mixed -- WordPress function doubles and database classes share this isolated fixture.
	unset( $domain );
	return $text;
}

/**
 * Provide a deterministic WordPress clock and record its use.
 *
 * @param string $type Requested time format.
 * @return string Fixed fixture timestamp.
 */
function current_time( $type ) {
	unset( $type );
	++$GLOBALS['stale_clock_calls'];
	return '2026-10-05 12:00:00';
}

/**
 * Identify the fixture's error value.
 *
 * @param mixed $value Candidate.
 * @return bool Whether the value is the fixture's error.
 */
function is_wp_error( $value ) {
	return $value instanceof WP_Error;
}

/**
 * Simulate the localization migration readiness preflight.
 *
 * @return bool Whether the migration is ready.
 * @throws RuntimeException When the fixture requests an exception.
 */
function free_library_localization_migration_ready() {
	++$GLOBALS['stale_readiness_calls'];
	if ( 'throw' === $GLOBALS['stale_readiness_mode'] ) {
		throw new RuntimeException( 'Private readiness diagnostic.' );
	}
	if ( 'diagnostic' === $GLOBALS['stale_readiness_mode'] ) {
		$GLOBALS['wpdb']->last_error = 'Private readiness diagnostic.';
	}
	return 'false' !== $GLOBALS['stale_readiness_mode'];
}

/**
 * Minimal database singleton used by the production localization service.
 */
final class Free_Library_Database {
	/**
	 * Return a fresh database dependency double.
	 *
	 * @return self Database dependency double.
	 */
	public static function instance() {
		++$GLOBALS['stale_database_calls'];
		return new self();
	}

	/**
	 * Return the table name expected by the production service.
	 *
	 * @param string $name Database table suffix.
	 * @return string Prefixed table name.
	 */
	public function get_table_name( $name ) {
		return 'wp_free_library_' . $name;
	}
}

/**
 * In-memory wpdb double that records readiness probes and writes.
 */
final class Localization_Stale_Test_DB {
	/**
	 * Most recent database diagnostic.
	 *
	 * @var string
	 */
	public $last_error = '';

	/**
	 * Result returned by the simulated update.
	 *
	 * @var mixed
	 */
	public $update_result = 1;

	/**
	 * Requested simulated update behavior.
	 *
	 * @var string
	 */
	public $update_mode = '';

	/**
	 * Whether the localization table exists.
	 *
	 * @var bool
	 */
	public $table_present = true;

	/**
	 * Requested simulated table-probe behavior.
	 *
	 * @var string
	 */
	public $table_mode = '';

	/**
	 * SQL statements used to check table readiness.
	 *
	 * @var array
	 */
	public $probes = array();

	/**
	 * SQL write statements issued by the service.
	 *
	 * @var array
	 */
	public $queries = array();

	/**
	 * Prepared SQL statements and their arguments.
	 *
	 * @var array
	 */
	public $prepared = array();

	/**
	 * Record and interpolate the SQL placeholders used by this fixture.
	 *
	 * @param string $sql  SQL template.
	 * @param mixed  ...$args Values interpolated into the SQL template.
	 * @return string Interpolated fixture SQL.
	 */
	public function prepare( $sql, ...$args ) {
		$this->prepared[] = array( $sql, $args );
		foreach ( $args as $arg ) {
			$sql = preg_replace_callback(
				'/%[ids]/',
				static function ( $placeholder_match ) use ( $arg ) {
					if ( '%i' === $placeholder_match[0] ) {
						return '`' . $arg . '`';
					}
					return '%d' === $placeholder_match[0] ? (string) (int) $arg : "'" . $arg . "'";
				},
				$sql,
				1
			);
		}
		return $sql;
	}

	/**
	 * Escape LIKE values as wpdb does.
	 *
	 * @param string $value Literal value.
	 * @return string
	 */
	public function esc_like( $value ) {
		return addcslashes( (string) $value, '_%\\' );
	}

	/**
	 * Record a table-existence probe and return the configured table result.
	 *
	 * @param string $sql Probe SQL statement.
	 * @return string|null Existing table name or null when absent.
	 * @throws RuntimeException When the fixture requests a database exception.
	 */
	public function get_var( $sql ) {
		$this->last_error = '';
		$this->probes[]   = $sql;
		if ( 'throw' === $this->table_mode ) {
			throw new RuntimeException( 'Private table diagnostic.' );
		}
		if ( 'diagnostic' === $this->table_mode ) {
			$this->last_error = 'Private table diagnostic.';
		}
		return $this->table_present ? 'wp_free_library_item_localizations' : null;
	}

	/**
	 * Record the service's update and return the configured database result.
	 *
	 * @param string $sql Update SQL statement.
	 * @return mixed Configured update result.
	 * @throws RuntimeException When the fixture requests a database exception.
	 */
	public function query( $sql ) {
		// Like wpdb, every statement starts with a clean diagnostic, so a later
		// query can hide an earlier statement's error from a late check.
		$this->last_error = '';
		$this->queries[]  = $sql;
		$stale_update     = false !== strpos( (string) $sql, 'item_localizations' );
		if ( $stale_update && 'throw' === $this->update_mode ) {
			throw new RuntimeException( 'Private update diagnostic.' );
		}
		if ( $stale_update && 'diagnostic' === $this->update_mode ) {
			$this->last_error = 'Private update diagnostic.';
		}
		return $stale_update ? $this->update_result : 1;
	}
}

require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-localization-service.php';

$options  = getopt( '', array( 'method:', 'healthy' ) );
$method   = $options['method'] ?? 'mark_item_localizations_stale';
$service  = new Free_Library_Localization_Service();
$failures = 0;
$checks   = 0;

/**
 * Record a fixture assertion and report failures to the command-line caller.
 *
 * @param bool   $condition Whether the assertion passed.
 * @param string $message  Diagnostic label for a failed assertion.
 * @return void
 */
function stale_assert( $condition, $message ) {
	++$GLOBALS['checks'];
	if ( $condition ) {
		return;
	}
	++$GLOBALS['failures'];
	fwrite( STDERR, "FAIL: {$message}\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- The standalone CLI fixture writes assertion failures to STDERR.
}

/**
 * Reset all state between isolated stale-marker cases.
 *
 * @return void
 */
function stale_reset() {
	// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Replaces the fixture's wpdb double between isolated cases.
	$GLOBALS['wpdb']                  = new Localization_Stale_Test_DB();
	$GLOBALS['stale_readiness_mode']  = '';
	$GLOBALS['stale_readiness_calls'] = 0;
	$GLOBALS['stale_database_calls']  = 0;
	$GLOBALS['stale_clock_calls']     = 0;
}

/**
 * Call the selected service method and capture thrown failures for assertions.
 *
 * @param string $old_hash Previous source hash.
 * @param string $new_hash Current source hash.
 * @return int|WP_Error|Throwable Service result or captured exception.
 */
function stale_call( $old_hash = 'old-hash', $new_hash = 'new-hash' ) {
	try {
		return $GLOBALS['service']->{$GLOBALS['method']}( 23, $old_hash, $new_hash );
	} catch ( Throwable $error ) {
		return $error;
	}
}

/**
 * Check that a result matches the expected finite service error.
 *
 * @param mixed $result    Service result to inspect.
 * @param bool  $migration Whether the expected result is a migration error.
 * @return bool Whether code, status, and safe message match.
 */
function stale_error_is( $result, $migration = false ) {
	return $result instanceof WP_Error
		&& ( $migration ? 'free_library_migration_required' : 'localization_stale_write_failed' ) === $result->get_error_code()
		&& array( 'status' => $migration ? 503 : 500 ) === $result->get_error_data()
		&& ( $migration ? 'The Library localization migration has not been applied.' : 'The localization stale state could not be updated.' ) === $result->get_error_message();
}

stale_reset();
$GLOBALS['wpdb']->last_error = 'Prior private diagnostic.';
stale_assert( 0 === stale_call( 'same', 'same' ), 'equal hashes return native zero' );
stale_assert( 0 === $GLOBALS['stale_readiness_calls'] && 0 === $GLOBALS['stale_database_calls'] && 0 === $GLOBALS['stale_clock_calls'] && array() === $GLOBALS['wpdb']->prepared && array() === $GLOBALS['wpdb']->queries, 'equal hashes perform no probe, prepare, clock or write' );
stale_assert( 'Prior private diagnostic.' === $GLOBALS['wpdb']->last_error, 'equal hashes preserve the previous diagnostic' );
foreach ( array( 2, 0 ) as $healthy_result ) {
	stale_reset();
	$GLOBALS['wpdb']->update_result = $healthy_result;
	stale_assert( stale_call() === $healthy_result, 'healthy update returns exact native ' . $healthy_result );
	stale_assert( 2 === count( $GLOBALS['wpdb']->queries ) && 1 === $GLOBALS['stale_clock_calls'] && str_contains( $GLOBALS['wpdb']->queries[0], 'SET is_stale = 1, date_modified = \'2026-10-05 12:00:00\' WHERE item_id = 23 AND source_hash != \'new-hash\'' ), 'healthy update retains the stale predicate and timestamp without transaction controls' );
	stale_assert( str_contains( $GLOBALS['wpdb']->queries[1], 'UPDATE `wp_free_library_items` SET localization_source_hash = \'new-hash\' WHERE id = 23' ), 'the healthy update stores the item\'s new source hash in the same call' );
}
if ( ! array_key_exists( 'healthy', $options ) ) {
	stale_reset();
	$GLOBALS['wpdb']->last_error = 'Prior private diagnostic.';
	stale_assert( 1 === stale_call() && '' === $GLOBALS['wpdb']->last_error, 'changed hashes clear a stale prior diagnostic' );
	foreach ( array( 'false', 'throw', 'diagnostic' ) as $failure_mode ) {
		stale_reset();
		$GLOBALS['stale_readiness_mode'] = $failure_mode;
		stale_assert( stale_error_is( stale_call(), 'false' === $failure_mode ), 'readiness ' . $failure_mode . ' returns the finite expected error' );
		stale_assert( array() === $GLOBALS['wpdb']->queries, 'readiness ' . $failure_mode . ' prevents update' );
	}
	foreach ( array( 'missing', 'throw', 'diagnostic' ) as $failure_mode ) {
		stale_reset();
		$GLOBALS['wpdb']->table_present = 'missing' !== $failure_mode;
		$GLOBALS['wpdb']->table_mode    = $failure_mode;
		stale_assert( stale_error_is( stale_call(), 'missing' === $failure_mode ), 'table readiness ' . $failure_mode . ' returns the finite expected error' );
		stale_assert( array() === $GLOBALS['wpdb']->queries, 'table readiness ' . $failure_mode . ' prevents update' );
	}
	foreach ( array( 'throw', 'diagnostic' ) as $failure_mode ) {
		stale_reset();
		$GLOBALS['wpdb']->update_mode = $failure_mode;
		stale_assert( stale_error_is( stale_call() ), 'update ' . $failure_mode . ' returns redacted500' );
	}
	foreach ( array( false, true, '1', '0', -1, null, array(), new stdClass(), 1.0 ) as $bad_result ) {
		stale_reset();
		$GLOBALS['wpdb']->update_result = $bad_result;
		stale_assert( stale_error_is( stale_call() ), 'update rejects ' . get_debug_type( $bad_result ) . ' result without coercion' );
	}
}
fwrite( STDOUT, "Localization stale marker: {$checks} checks, {$failures} failures.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- The standalone CLI fixture prints its check summary to STDOUT.
exit( $failures ? 1 : 0 );

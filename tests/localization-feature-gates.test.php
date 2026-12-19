<?php // phpcs:ignore WordPress.Files.FileName.NotHyphenatedLowercase, WordPress.Files.FileName.InvalidClassFileName -- Keep the required contract-test filename and synthetic database double together.
// phpcs:disable Universal.Files.SeparateFunctionsFromOO.Mixed -- This exact test fixture must declare WordPress stubs and one finite wpdb double in the same file.

/**
 * Verify the localization and variant-player feature-gate contracts.
 *
 * @package Free_Library
 */

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . DIRECTORY_SEPARATOR );

/* phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- The actual helper module requires these exact WordPress functions in this standalone fixture. */
/**
 * Provide the hook needed to load the actual helper module without WordPress.
 *
 * @param mixed ...$arguments Hook arguments ignored by the standalone fixture.
 * @return void
 */
function add_action( ...$arguments ) {
	unset( $arguments );
}

/**
 * Read fixture options and record every accessed option name.
 *
 * @param string $option Option name.
 * @param mixed  $default_value Value to return when the option is absent.
 * @return mixed Stored option or the supplied default.
 */
function get_option( $option, $default_value = false ) {
	global $flfg_options, $flfg_option_reads;
	$flfg_option_reads[] = $option;

	return array_key_exists( $option, $flfg_options ) ? $flfg_options[ $option ] : $default_value;
}
/* phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound */

/**
 * Finite wpdb double for the localization feature-gate contract.
 */
final class Free_Library_Feature_Gate_Test_Database {
	/**
	 * Synthetic table prefix used by this driver.
	 *
	 * @var string
	 */
	public $prefix;

	/**
	 * Queued schema probe responses; Throwable instances are thrown as supplied.
	 *
	 * @var array<int,mixed>
	 */
	public $responses;

	/**
	 * Opaque prepared keys passed to get_var().
	 *
	 * @var array<int,string>
	 */
	public $queries = array();

	/**
	 * Prepared templates and their original arguments.
	 *
	 * @var array<int,array{template:string,args:array<int,mixed>,key:string}>
	 */
	public $prepared = array();

	/**
	 * Create a finite recording driver.
	 *
	 * @param string           $prefix Synthetic table prefix.
	 * @param array<int,mixed> $responses Queued get_var() results or Throwable instances.
	 */
	public function __construct( $prefix, $responses = array() ) {
		$this->prefix    = $prefix;
		$this->responses = $responses;
	}

	/**
	 * Record the template and arguments without constructing SQL.
	 *
	 * @param string $query SQL template supplied by the actual helper.
	 * @param mixed  ...$arguments Values supplied to prepare().
	 * @return string Opaque prepared-query key.
	 */
	public function prepare( $query, ...$arguments ) {
		$key              = '__flfg_prepared_' . count( $this->prepared ) . '__';
		$this->prepared[] = array(
			'template' => $query,
			'args'     => array_values( $arguments ),
			'key'      => $key,
		);

		return $key;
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
	 * Return the next queued schema result or throw its exact Throwable.
	 *
	 * @param string $query Opaque key returned by prepare().
	 * @return mixed Queued result, or null when no result remains.
	 * @throws Throwable The exact queued Throwable when configured.
	 */
	public function get_var( $query ) {
		$this->queries[] = $query;
		if ( empty( $this->responses ) ) {
			return null;
		}

		$response = array_shift( $this->responses );
		if ( $response instanceof Throwable ) {
			throw $response;
		}

		return $response;
	}
}
// phpcs:enable Universal.Files.SeparateFunctionsFromOO.Mixed

/**
 * Bind the selected disposable driver to the actual helpers' wpdb dependency.
 *
 * @param Free_Library_Feature_Gate_Test_Database $database Synthetic driver.
 * @return void
 */
function flfg_bind_database( $database ) {
	$GLOBALS['wpdb'] = $database; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The actual readiness helper reads the required global; this fixture swaps only its disposable driver.
}

/**
 * Configure one isolated feature-gate call.
 *
 * @param string           $feature_option Feature option name.
 * @param mixed            $feature_value Feature option value.
 * @param array<int,mixed> $responses Queued schema probe results.
 * @param string           $pending Migration-pending option value.
 * @param string           $version Installed plugin version option value.
 * @param string           $prefix Synthetic database prefix.
 * @return Free_Library_Feature_Gate_Test_Database Configured database double.
 */
function flfg_configure_case( $feature_option, $feature_value, $responses, $pending = 'no', $version = '1.7.0', $prefix = 'wp_fixture_' ) {
	$GLOBALS['flfg_options']      = array(
		$feature_option                               => $feature_value,
		'free_library_localization_migration_pending' => $pending,
		'free_library_version'                        => $version,
	);
	$GLOBALS['flfg_option_reads'] = array();

	$database = new Free_Library_Feature_Gate_Test_Database( $prefix, $responses );
	flfg_bind_database( $database );

	return $database;
}

/**
 * Build the exact ordered prepare records expected from the current readiness helper.
 *
 * @param string $prefix Synthetic database prefix.
 * @return array<int,array{template:string,args:array<int,string>}> Expected prepare records.
 */
function flfg_expected_prepares( $prefix ) {
	return array(
		array(
			'template' => 'SHOW TABLES LIKE %s',
			'args'     => array( addcslashes( $prefix . 'free_library_item_localizations', '_%\\' ) ),
		),
		array(
			'template' => 'SHOW TABLES LIKE %s',
			'args'     => array( addcslashes( $prefix . 'free_library_lms_projection_revisions', '_%\\' ) ),
		),
		array(
			'template' => 'SHOW COLUMNS FROM %i LIKE %s',
			'args'     => array( $prefix . 'free_library_item_versions', 'readiness_status' ),
		),
		array(
			'template' => 'SHOW TABLES LIKE %s',
			'args'     => array( addcslashes( $prefix . 'free_library_item_localization_versions', '_%\\' ) ),
		),
		array(
			'template' => 'SHOW COLUMNS FROM %i LIKE %s',
			'args'     => array( $prefix . 'free_library_item_localizations', 'working_written_as' ),
		),
		array(
			'template' => 'SHOW COLUMNS FROM %i LIKE %s',
			'args'     => array( $prefix . 'free_library_item_localizations', 'working_unit_hashes' ),
		),
		array(
			'template' => 'SHOW COLUMNS FROM %i LIKE %s',
			'args'     => array( $prefix . 'free_library_item_localizations', 'published_mode' ),
		),
		array(
			'template' => 'SHOW COLUMNS FROM %i LIKE %s',
			'args'     => array( $prefix . 'free_library_item_localizations', 'published_unit_hashes' ),
		),
		array(
			'template' => 'SHOW COLUMNS FROM %i LIKE %s',
			'args'     => array( $prefix . 'free_library_item_localizations', 'published_version_id' ),
		),
		array(
			'template' => 'SHOW COLUMNS FROM %i LIKE %s',
			'args'     => array( $prefix . 'free_library_items', 'localization_source_hash' ),
		),
		array(
			'template' => 'SHOW COLUMNS FROM %i LIKE %s',
			'args'     => array( $prefix . 'free_library_item_localizations', 'handed_in' ),
		),
		array(
			'template' => 'SHOW COLUMNS FROM %i LIKE %s',
			'args'     => array( $prefix . 'free_library_item_localizations', 'returned' ),
		),
		array(
			'template' => 'SHOW INDEX FROM %i WHERE Key_name = %s',
			'args'     => array( $prefix . 'free_library_item_localizations', 'language_state' ),
		),
		array(
			'template' => 'SHOW TABLES LIKE %s',
			'args'     => array( addcslashes( $prefix . 'free_library_item_localization_suggestions', '_%\\' ) ),
		),
	);
}

/**
 * Build the healthy schema probe answers for one prefix.
 *
 * @param string $prefix Synthetic database prefix.
 * @return array<int,mixed> Healthy answers in probe order.
 */
function flfg_healthy_responses( $prefix ) {
	return array(
		$prefix . 'free_library_item_localizations',
		$prefix . 'free_library_lms_projection_revisions',
		'readiness_status',
		$prefix . 'free_library_item_localization_versions',
		'working_written_as',
		'working_unit_hashes',
		'published_mode',
		'published_unit_hashes',
		'published_version_id',
		'localization_source_hash',
		'handed_in',
		'returned',
		'language_state',
		$prefix . 'free_library_item_localization_suggestions',
	);
}

/**
 * Compare recorded schema probes without parsing or reconstructing SQL.
 *
 * @param Free_Library_Feature_Gate_Test_Database $database Synthetic driver.
 * @param string                                  $prefix Expected database prefix.
 * @param int                                     $expected_count Probe count in this call.
 * @param string                                  $label Assertion context.
 * @param int                                     $offset Index of this call's first probe.
 * @return void
 */
function flfg_assert_probe_records( $database, $prefix, $expected_count, $label, $offset = 0 ) {
	$actual = array();
	foreach ( array_slice( $database->prepared, $offset, $expected_count ) as $record ) {
		$actual[] = array(
			'template' => $record['template'],
			'args'     => $record['args'],
		);
	}
	$expected = array_slice( flfg_expected_prepares( $prefix ), 0, $expected_count );
	flfg_assert_same( $expected, $actual, $label . ': prepared probe templates and arguments' );
	flfg_assert_same( $offset + $expected_count, count( $database->queries ), $label . ': get_var probe count' );
}

/**
 * Fail with a concise expected-versus-actual description.
 *
 * @param string $message Failure explanation.
 * @return never
 */
function flfg_fail( $message ) {
	fwrite( STDERR, 'FAIL: ' . $message . PHP_EOL ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- The standalone CLI fixture writes assertion failures to STDERR without bootstrapping WordPress.
	exit( 1 );
}

/**
 * Assert strict equality for fixture values.
 *
 * @param mixed  $expected Expected value.
 * @param mixed  $actual Actual value.
 * @param string $message Assertion context.
 * @return void
 */
function flfg_assert_same( $expected, $actual, $message ) {
	if ( $expected !== $actual ) {
		flfg_fail( $message . '; expected ' . json_encode( $expected ) . ', got ' . json_encode( $actual ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Standalone assertion diagnostics run without WordPress core.
	}
}

/**
 * Assert that a disabled gate avoids all migration-readiness work.
 *
 * @param string                                  $feature_option Feature option name.
 * @param Free_Library_Feature_Gate_Test_Database $database Synthetic driver.
 * @param string                                  $label Assertion context.
 * @param int                                     $expected_probe_count Total probes already recorded.
 * @return void
 */
function flfg_assert_disabled_gate( $feature_option, $database, $label, $expected_probe_count = 0 ) {
	$expected_reads = array( $feature_option );
	$actual_reads   = $GLOBALS['flfg_option_reads'];
	$probe_count    = count( $database->queries );
	if ( $expected_reads !== $actual_reads || $expected_probe_count !== $probe_count ) {
		flfg_fail(
			sprintf(
				'%s: disabled feature must skip migration readiness; expected option reads %s and %d total SQL probes, got option reads %s and %d total SQL probes',
				$label,
				json_encode( $expected_reads ), // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Standalone assertion diagnostics run without WordPress core.
				$expected_probe_count,
				json_encode( $actual_reads ), // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Standalone assertion diagnostics run without WordPress core.
				$probe_count
			)
		);
	}
}

/**
 * Assert the exact option-read sequence.
 *
 * @param array<int,string> $expected Expected option names.
 * @param string            $label Assertion context.
 * @return void
 */
function flfg_assert_option_reads( $expected, $label ) {
	flfg_assert_same( $expected, $GLOBALS['flfg_option_reads'], $label . ': option read order' );
}

require_once __DIR__ . '/../free-library/includes/free-library-helpers.php';

$feature_cases = array(
	array(
		'label'    => 'localization',
		'option'   => 'free_library_localization_enabled',
		'function' => 'free_library_localization_feature_enabled',
	),
	array(
		'label'    => 'variant player',
		'option'   => 'free_library_variant_player_enabled',
		'function' => 'free_library_variant_player_feature_enabled',
	),
);

$falsy_values = array(
	'false'        => false,
	'integer zero' => 0,
	'string zero'  => '0',
	'empty string' => '',
	'null'         => null,
	'empty array'  => array(),
);

foreach ( $feature_cases as $feature ) {
	foreach ( $falsy_values as $value_label => $value ) {
		$prefix   = 'wp_fixture_';
		$database = flfg_configure_case(
			$feature['option'],
			$value,
			flfg_healthy_responses( $prefix )
		);
		$result   = call_user_func( $feature['function'] );
		flfg_assert_same( false, $result, $feature['label'] . ' disabled ' . $value_label . ' result' );
		flfg_assert_disabled_gate( $feature['option'], $database, $feature['label'] . ' disabled ' . $value_label );
	}

	$prefix   = 'wp_fixture_';
	$database = flfg_configure_case(
		$feature['option'],
		'yes',
		flfg_healthy_responses( $prefix )
	);
	flfg_assert_same( true, call_user_func( $feature['function'] ), $feature['label'] . ' enabled truthy option' );
	flfg_assert_option_reads(
		array( $feature['option'], 'free_library_localization_migration_pending', 'free_library_version' ),
		$feature['label'] . ' enabled healthy schema'
	);
	flfg_assert_probe_records( $database, $prefix, 14, $feature['label'] . ' enabled healthy schema' );
	$GLOBALS['flfg_option_reads'] = array();
	flfg_assert_same( true, call_user_func( $feature['function'] ), $feature['label'] . ' repeated same-request call' );
	flfg_assert_option_reads(
		array( $feature['option'], 'free_library_localization_migration_pending', 'free_library_version' ),
		$feature['label'] . ' repeated same-request call'
	);
	flfg_assert_probe_records( $database, $prefix, 14, $feature['label'] . ' repeated same-request call' );

	$database = flfg_configure_case( $feature['option'], 'yes', array( 'unused' ), 'yes' );
	flfg_assert_same( false, call_user_func( $feature['function'] ), $feature['label'] . ' pending migration result' );
	flfg_assert_option_reads(
		array( $feature['option'], 'free_library_localization_migration_pending' ),
		$feature['label'] . ' pending migration'
	);
	flfg_assert_probe_records( $database, 'wp_fixture_', 0, $feature['label'] . ' pending migration' );

	$database = flfg_configure_case( $feature['option'], 'yes', array( 'unused' ), 'no', '1.6.99' );
	flfg_assert_same( false, call_user_func( $feature['function'] ), $feature['label'] . ' old version result' );
	flfg_assert_option_reads(
		array( $feature['option'], 'free_library_localization_migration_pending', 'free_library_version' ),
		$feature['label'] . ' old version'
	);
	flfg_assert_probe_records( $database, 'wp_fixture_', 0, $feature['label'] . ' old version' );

	$prefix               = 'wp_fixture_';
	$healthy             = flfg_healthy_responses( $prefix );
	$missing_schema_cases = array(
		'missing first table'             => array_merge( array_slice( $healthy, 0, 0 ), array( null ) ),
		'missing second table'            => array_merge( array_slice( $healthy, 0, 1 ), array( null ) ),
		'missing readiness column'        => array_merge( array_slice( $healthy, 0, 2 ), array( null ) ),
		'missing versions table'          => array_merge( array_slice( $healthy, 0, 3 ), array( null ) ),
		'missing written-as column'       => array_merge( array_slice( $healthy, 0, 4 ), array( null ) ),
		'missing unit-hashes column'      => array_merge( array_slice( $healthy, 0, 5 ), array( null ) ),
		'missing published-mode column'   => array_merge( array_slice( $healthy, 0, 6 ), array( null ) ),
		'missing published-hashes column' => array_merge( array_slice( $healthy, 0, 7 ), array( null ) ),
		'missing published-version column' => array_merge( array_slice( $healthy, 0, 8 ), array( null ) ),
		'missing source-hash column'       => array_merge( array_slice( $healthy, 0, 9 ), array( null ) ),
		'missing hand-in column'           => array_merge( array_slice( $healthy, 0, 10 ), array( null ) ),
		'missing returned column'          => array_merge( array_slice( $healthy, 0, 11 ), array( null ) ),
		'missing language-state index'     => array_merge( array_slice( $healthy, 0, 12 ), array( null ) ),
		'missing suggestions table'        => array_merge( array_slice( $healthy, 0, 13 ), array( null ) ),
	);
	foreach ( $missing_schema_cases as $case_label => $responses ) {
		$database = flfg_configure_case( $feature['option'], 'yes', $responses );
		flfg_assert_same( false, call_user_func( $feature['function'] ), $feature['label'] . ' ' . $case_label . ' result' );
		flfg_assert_option_reads(
			array( $feature['option'], 'free_library_localization_migration_pending', 'free_library_version' ),
			$feature['label'] . ' ' . $case_label
		);
		flfg_assert_probe_records( $database, $prefix, count( $responses ), $feature['label'] . ' ' . $case_label );
	}

	$database = flfg_configure_case(
		$feature['option'],
		'yes',
		flfg_healthy_responses( $prefix )
	);
	flfg_assert_same( true, call_user_func( $feature['function'] ), $feature['label'] . ' first same-driver call' );
	flfg_assert_probe_records( $database, $prefix, 14, $feature['label'] . ' first same-driver call' );
	$database->responses          = array( null );
	$GLOBALS['flfg_option_reads'] = array();
	free_library_schema_readiness_memo_reset();
	flfg_assert_same( false, call_user_func( $feature['function'] ), $feature['label'] . ' changed same-driver schema' );
	flfg_assert_option_reads(
		array( $feature['option'], 'free_library_localization_migration_pending', 'free_library_version' ),
		$feature['label'] . ' changed same-driver schema'
	);
	flfg_assert_probe_records( $database, $prefix, 1, $feature['label'] . ' changed same-driver schema', 14 );

	$GLOBALS['flfg_options'][ $feature['option'] ] = false;
	$GLOBALS['flfg_option_reads']                  = array();
	flfg_assert_same( false, call_user_func( $feature['function'] ), $feature['label'] . ' changed same-driver option' );
	flfg_assert_disabled_gate( $feature['option'], $database, $feature['label'] . ' changed same-driver option', 15 );

	$replacement_prefix = 'wp_replacement_';
	$original_database  = $database;
	$replacement        = flfg_configure_case(
		$feature['option'],
		'yes',
		flfg_healthy_responses( $replacement_prefix ),
		'no',
		'1.7.0',
		$replacement_prefix
	);
	flfg_assert_same( true, call_user_func( $feature['function'] ), $feature['label'] . ' replacement driver' );
	flfg_assert_probe_records( $replacement, $replacement_prefix, 14, $feature['label'] . ' replacement driver' );
	flfg_assert_same( 15, count( $original_database->queries ), $feature['label'] . ' replacement leaves prior driver untouched' );

	$exception = new RuntimeException( 'synthetic schema probe failure' );
	$database  = flfg_configure_case( $feature['option'], 'yes', array( $exception ) );
	$caught    = null;
	try {
		call_user_func( $feature['function'] );
	} catch ( Throwable $throwable ) {
		$caught = $throwable;
	}
	flfg_assert_same( $exception, $caught, $feature['label'] . ' enabled schema exception propagation' );
	flfg_assert_option_reads(
		array( $feature['option'], 'free_library_localization_migration_pending', 'free_library_version' ),
		$feature['label'] . ' enabled schema exception'
	);
	flfg_assert_probe_records( $database, 'wp_fixture_', 1, $feature['label'] . ' enabled schema exception' );
}

echo "PASS: localization and variant-player feature gates honor disabled, readiness, freshness, driver-replacement and exception contracts.\n";

free_library_schema_readiness_memo_reset();
$column_database = new Free_Library_Feature_Gate_Test_Database( 'wp_columns_', array( 'present', null ) );
flfg_bind_database( $column_database );
flfg_assert_same( true, free_library_schema_column_exists( 'wp_columns_items', 'published_at' ), 'column probe observes its first result' );
flfg_assert_same( true, free_library_schema_column_exists( 'wp_columns_items', 'published_at' ), 'column probe memoises the same request answer' );
flfg_assert_same( 1, count( $column_database->queries ), 'repeated column probe issues one schema query per request' );
free_library_schema_readiness_memo_reset();
flfg_assert_same( false, free_library_schema_column_exists( 'wp_columns_items', 'published_at' ), 'column reset re-probes the changed schema' );
flfg_assert_same( 2, count( $column_database->queries ), 'reset column probe issues a fresh schema query' );

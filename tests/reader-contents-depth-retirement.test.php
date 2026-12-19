<?php
declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );

$GLOBALS['retirement_rows']              = 0;
$GLOBALS['retirement_rows_after_delete'] = 0;
$GLOBALS['retirement_prepare_calls']     = array();
$GLOBALS['retirement_get_var_calls']     = array();
$GLOBALS['retirement_delete_calls']      = array();
$GLOBALS['retirement_assertions']        = 0;
$GLOBALS['retirement_log_file']          = tempnam( sys_get_temp_dir(), 'free-library-contents-depth-' );
$GLOBALS['retirement_previous_log']      = ini_get( 'error_log' );
ini_set( 'error_log', $GLOBALS['retirement_log_file'] ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- Capture the one retirement diagnostic in an isolated test process.

function wp_json_encode( $value ) {
	return json_encode( $value );
}

function delete_metadata( $meta_type, $object_id, $meta_key, $meta_value = '', $delete_all = false ) {
	$GLOBALS['retirement_delete_calls'][] = array( $meta_type, $object_id, $meta_key, $meta_value, $delete_all );
	$GLOBALS['retirement_rows']            = $GLOBALS['retirement_rows_after_delete'];
	return true;
}

final class Reader_Contents_Depth_Retirement_Test_WPDB {
	/**
	 * WordPress user-meta table name.
	 *
	 * @var string
	 */
	public $usermeta = 'wp_usermeta';

	/**
	 * Record the prepared query and return a structured test fixture.
	 *
	 * @param string $query SQL template.
	 * @param mixed  ...$args Bindings.
	 * @return array{query:string,args:array<int,mixed>}
	 */
	public function prepare( $query, ...$args ) {
		$GLOBALS['retirement_prepare_calls'][] = array( $query, $args );
		return array(
			'query' => $query,
			'args'  => $args,
		);
	}

	/**
	 * Return the configured synthetic row count.
	 *
	 * @param array{query:string,args:array<int,mixed>} $prepared Prepared query.
	 * @return string Synthetic count.
	 */
	public function get_var( $prepared ) {
		$GLOBALS['retirement_get_var_calls'][] = $prepared;
		return (string) $GLOBALS['retirement_rows'];
	}
}

$GLOBALS['wpdb'] = new Reader_Contents_Depth_Retirement_Test_WPDB();

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-privacy-service.php';

function retirement_reset( $before, $after ) {
	$GLOBALS['retirement_rows']              = $before;
	$GLOBALS['retirement_rows_after_delete'] = $after;
	$GLOBALS['retirement_prepare_calls']     = array();
	$GLOBALS['retirement_get_var_calls']     = array();
	$GLOBALS['retirement_delete_calls']      = array();
	file_put_contents( $GLOBALS['retirement_log_file'], '' );
}

function retirement_logs() {
	$lines = file( $GLOBALS['retirement_log_file'], FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES );
	return array_map(
		static function ( $line ) {
			return preg_replace( '/^\[[^\]]+\] /', '', (string) $line );
		},
		false === $lines ? array() : $lines
	);
}

function retirement_assert( $condition, $label ) {
	if ( ! $condition ) {
		fwrite( STDERR, 'FAIL: ' . $label . "\n" );
		exit( 1 );
	}
	$GLOBALS['retirement_assertions']++;
}

retirement_reset( 3, 0 );
retirement_assert( true === Free_Library_Privacy_Service::retire_reader_depth_meta(), 'retirement returns true when no rows remain' );
$expected_preparation = array(
	'SELECT COUNT(*) FROM %i WHERE meta_key = %s',
	array( 'wp_usermeta', '_free_library_reader_contents_depth' ),
);
retirement_assert(
	array( $expected_preparation, $expected_preparation ) === $GLOBALS['retirement_prepare_calls'],
	'retirement prepares both exact count queries against usermeta with the retired key'
);
retirement_assert( 2 === count( $GLOBALS['retirement_get_var_calls'] ), 'retirement counts before and after deletion' );
retirement_assert(
	array( array( 'user', 0, '_free_library_reader_contents_depth', '', true ) ) === $GLOBALS['retirement_delete_calls'],
	'retirement deletes every user row through the exact all-user metadata call'
);
retirement_assert(
	array( 'Free Library contents-depth retirement: {"before":3,"after":0}' ) === retirement_logs(),
	'retirement logs the before and after counts once'
);

retirement_reset( 2, 2 );
retirement_assert( false === Free_Library_Privacy_Service::retire_reader_depth_meta(), 'retirement returns false when rows remain' );
retirement_assert(
	array( array( 'user', 0, '_free_library_reader_contents_depth', '', true ) ) === $GLOBALS['retirement_delete_calls'],
	'failed retirement still issues the exact all-user metadata deletion'
);
retirement_assert(
	array( 'Free Library contents-depth retirement: {"before":2,"after":2}' ) === retirement_logs(),
	'failed retirement logs the remaining after count'
);

retirement_reset( 0, 0 );
retirement_assert( true === Free_Library_Privacy_Service::retire_reader_depth_meta(), 'empty retirement still succeeds' );
retirement_assert(
	array( 'Free Library contents-depth retirement: {"before":0,"after":0}' ) === retirement_logs(),
	'empty retirement logs zero counts'
);

$plugin_source = file_get_contents( dirname( __DIR__ ) . '/free-library/free-library.php' );
$upgrade_start = false === $plugin_source ? false : strpos( $plugin_source, 'public function upgrade_check()' );
$upgrade_end   = false === $upgrade_start ? false : strpos( $plugin_source, '// Instantiate the plugin.', $upgrade_start );
$upgrade       = false === $upgrade_start || false === $upgrade_end ? '' : substr( $plugin_source, $upgrade_start, $upgrade_end - $upgrade_start );
$gate_pattern  = '/if\s*\(\s*version_compare\(\s*\$stored_version,\s*\'1\.7\.178\',\s*\'<\'\s*\)\s*\)\s*\{\s*if\s*\(\s*!\s*Free_Library_Privacy_Service::retire_reader_depth_meta\(\)\s*\)\s*\{[^{}]*?return;\s*\}\s*\}/';
retirement_assert( 1 === preg_match( $gate_pattern, $upgrade ), 'upgrade_check runs retirement only below 1.7.178 and returns on failure (after recording its retry backoff)' );
retirement_assert( 1 === substr_count( $upgrade, 'retire_reader_depth_meta()' ), 'upgrade_check invokes the retirement step once' );
$migration_failure = strpos( $upgrade, 'if ( ! Free_Library_Migration::run() )' );
$retirement_gate   = strpos( $upgrade, "version_compare( \$stored_version, '1.7.178', '<' )" );
$version_write     = strpos( $upgrade, "update_option( 'free_library_version', FREE_LIBRARY_VERSION )" );
retirement_assert(
	false !== $migration_failure && false !== $retirement_gate && false !== $version_write && $migration_failure < $retirement_gate && $retirement_gate < $version_write,
	'retirement runs after a successful migration and before the stored version advances'
);

ini_set( 'error_log', $GLOBALS['retirement_previous_log'] );
unlink( $GLOBALS['retirement_log_file'] );
echo 'Reader contents-depth retirement contract passed (' . (int) $GLOBALS['retirement_assertions'] . " assertions).\n";

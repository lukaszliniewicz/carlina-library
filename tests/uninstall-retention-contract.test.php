<?php
/**
 * Uninstall retention contract: nothing but caches without an explicit opt-in.
 *
 * Each path runs in a child process with a synthetic database and filesystem.
 *
 * @package FreeLibraryTests
 */

declare( strict_types=1 );

function uninstall_assert( $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

/**
 * Render the SQL string literal for one LIKE pattern.
 *
 * The driver escapes backslashes once more when it prepares the statement, so
 * an escaped underscore appears as two backslashes in the recorded SQL text.
 *
 * @param string $pattern Logical LIKE pattern.
 * @return string Escaped literal content.
 */
function uninstall_sql_like( string $pattern ): string {
	return str_replace( '\\', '\\\\', $pattern );
}

function uninstall_run_child( string $mode ): array {
	// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_open -- Isolate fixed CLI fixture modes without a shell.
	$process = proc_open(
		array( PHP_BINARY, __FILE__, '--child', $mode ),
		array(
			0 => array( 'pipe', 'r' ),
			1 => array( 'pipe', 'w' ),
			2 => array( 'pipe', 'w' ),
		),
		$pipes,
		null,
		null,
		array( 'bypass_shell' => true )
	);
	uninstall_assert( is_resource( $process ), "{$mode}: child process must start" );
	fclose( $pipes[0] );
	$stdout = stream_get_contents( $pipes[1] );
	$stderr = stream_get_contents( $pipes[2] );
	fclose( $pipes[1] );
	fclose( $pipes[2] );
	$exit_code = proc_close( $process );
	uninstall_assert( 0 === $exit_code, "{$mode}: child failed: {$stdout}{$stderr}" );
	uninstall_assert( '' === $stderr, "{$mode}: child wrote stderr: {$stderr}" );
	$result = json_decode( $stdout, true );
	uninstall_assert( is_array( $result ), "{$mode}: child must return JSON" );
	return $result;
}

if ( '--child' === ( $argv[1] ?? '' ) ) {
	$mode = (string) ( $argv[2] ?? '' );
	if ( ! in_array( $mode, array( 'retained', 'opted_in', 'multisite_site_optin', 'multisite_network_optin', 'without_get_option' ), true ) ) {
		exit( 2 );
	}
	$is_multisite_mode = in_array( $mode, array( 'multisite_site_optin', 'multisite_network_optin' ), true );

	$base = rtrim( sys_get_temp_dir(), '/' ) . '/fl-uninstall-' . getmypid() . '-' . $mode;
	$site = $base . '/site';
	$uploads = $site . '/uploads';
	$private = $base . '/private-media';
	mkdir( $uploads . '/free-library/2026/01', 0777, true );
	mkdir( $private . '/nested', 0777, true );
	file_put_contents( $uploads . '/free-library/2026/01/owned.pdf', 'owned' );
	file_put_contents( $private . '/nested/secret.pdf', 'secret' );

	define( 'ABSPATH', $site . '/' );
	define( 'WP_UNINSTALL_PLUGIN', 'free-library/free-library.php' );
	define( 'FREE_LIBRARY_PRIVATE_MEDIA_DIR', $private );

	$GLOBALS['uninstall_multisite_mode'] = $is_multisite_mode;
	$GLOBALS['uninstall_uploads'] = $uploads;
	$GLOBALS['uninstall_options'] = in_array( $mode, array( 'opted_in', 'multisite_site_optin', 'without_get_option' ), true ) ? array( 'free_library_remove_data_on_uninstall' => '1' ) : array();
	$GLOBALS['uninstall_site_options'] = 'multisite_network_optin' === $mode ? array( 'free_library_remove_data_on_uninstall' => '1' ) : array();
	$GLOBALS['uninstall_cron_cleared'] = array();

	final class Uninstall_Test_WPDB {
		public string $prefix = 'wp_';
		public string $options = 'wp_options';
		public string $usermeta = 'wp_usermeta';
		public string $sitemeta = 'wp_sitemeta';
		/** @var array<int,string> */
		public array $queries = array();
		/** @var array<int,string> */
		public array $tables = array( 'wp_free_library_items', 'wp_free_library_comments', 'wp_other_plugin' );
		/** @var array<string,string> */
		public array $options_rows = array(
			'free_library_navigation_fp1' => 'navigation',
			'free_library_navigation_fp2' => 'navigation',
			'free_library_version'        => '1.7.182',
			'other_plugin_option'         => 'keep',
		);

		public function esc_like( string $text ): string {
			return addcslashes( $text, '_%\\' );
		}

		public function prepare( string $query, ...$args ): string {
			foreach ( $args as $argument ) {
				$replacement = is_int( $argument ) ? (string) $argument : "'" . addslashes( (string) $argument ) . "'";
				$query       = (string) preg_replace_callback(
					'/%[ids]/',
					static function ( $match ) use ( $argument, $replacement ) {
						return '%i' === $match[0] ? "'" . addslashes( (string) $argument ) . "'" : $replacement;
					},
					$query,
					1
				);
			}
			return $query;
		}

		public function query( string $query ): int {
			$this->queries[] = $query;
			if ( preg_match( "/^DELETE FROM 'wp_options' WHERE option_name LIKE '((?:[^'\\\\]|\\\\.)+)'(?: LIMIT (\\d+))?$/", $query, $match ) ) {
				$pattern = str_replace( array( '\\\\', '\\_', '\\%' ), array( '\\', '_', '%' ), $match[1] );
				$limit   = isset( $match[2] ) ? (int) $match[2] : PHP_INT_MAX;
				$deleted = 0;
				foreach ( array_keys( $this->options_rows ) as $name ) {
					if ( $deleted >= $limit ) {
						break;
					}
					if ( preg_match( '/^' . str_replace( '%', '.*', preg_quote( $pattern, '/' ) ) . '$/', $name ) ) {
						unset( $this->options_rows[ $name ] );
						++$deleted;
					}
				}
				return $deleted;
			}
			return 1;
		}

		public function get_col( string $query ): array {
			$this->queries[] = $query;
			return $this->tables;
		}
	}

	global $wpdb;
	$wpdb = new Uninstall_Test_WPDB();

	if ( 'without_get_option' !== $mode ) {
		function get_option( string $name, $default = false ) {
			return $GLOBALS['uninstall_options'][ $name ] ?? $default;
		}
	}

	function is_multisite(): bool {
		return (bool) $GLOBALS['uninstall_multisite_mode'];
	}

	function get_site_option( string $name, $default = false ) {
		return $GLOBALS['uninstall_site_options'][ $name ] ?? $default;
	}

	function get_sites( $args = array() ) {
		unset( $args );
		return array( 1, 2 );
	}

	function switch_to_blog( $site_id ) {
		$GLOBALS['uninstall_site'] = $site_id;
		return true;
	}

	function restore_current_blog() {
		$GLOBALS['uninstall_site'] = 1;
		return true;
	}

	function wp_upload_dir( $time = null, bool $create = true ): array {
		return array( 'basedir' => $GLOBALS['uninstall_uploads'] );
	}

	function wp_normalize_path( string $path ): string {
		return (string) preg_replace( '#/+#', '/', str_replace( '\\', '/', $path ) );
	}

	function trailingslashit( string $value ): string {
		return rtrim( $value, '/\\' ) . '/';
	}

	function apply_filters( string $hook, $value ) {
		return $value;
	}

	function _get_cron_array(): array {
		return array(
			1000 => array(
				'free_library_daily_gc' => array( '40cd750bba9870f18aada2478b24840a' => array( 'interval' => 86400, 'args' => array() ) ),
				'free_library_scan_source' => array( '70cd750bba9870f18aada2478b24840a' => array( 'interval' => 86400, 'args' => array( '123e4567-e89b-42d3-a456-000000000001' ) ) ),
				'other_plugin_event'    => array( '50cd750bba9870f18aada2478b24840a' => array( 'interval' => 3600, 'args' => array() ) ),
			),
			2000 => array(
				'free_library_process_share_notifications' => array( '60cd750bba9870f18aada2478b24840a' => array( 'interval' => 300, 'args' => array() ) ),
			),
		);
	}

	// Unlike wp_clear_scheduled_hook() without arguments, this removes events that have them.
	function wp_unschedule_hook( string $hook ) {
		$GLOBALS['uninstall_cron_cleared'][]                 = $hook;
		$GLOBALS['uninstall_cron_sites'][ $GLOBALS['uninstall_site'] ?? 1 ] = true;
		return 1;
	}

	require __DIR__ . '/../free-library/uninstall.php';

	$evidence = array(
		'mode'         => $mode,
		'queries'      => $wpdb->queries,
		'options'      => array_keys( $wpdb->options_rows ),
		'cron_cleared' => $GLOBALS['uninstall_cron_cleared'],
		'cron_sites' => array_keys( $GLOBALS['uninstall_cron_sites'] ?? array() ),
		'uploads_kept' => file_exists( $uploads . '/free-library/2026/01/owned.pdf' ),
		'private_kept' => file_exists( $private . '/nested/secret.pdf' ),
		'drops'        => count( preg_grep( '/^DROP TABLE/', $wpdb->queries ) ),
	);
	$remove_tree = static function ( string $path ) use ( &$remove_tree ): void {
		if ( ! is_dir( $path ) ) {
			return;
		}
		foreach ( scandir( $path ) ?: array() as $entry ) {
			if ( '.' === $entry || '..' === $entry ) {
				continue;
			}
			$child = $path . '/' . $entry;
			if ( is_dir( $child ) && ! is_link( $child ) ) {
				$remove_tree( $child );
			} else {
				unlink( $child );
			}
		}
		rmdir( $path );
	};
	$remove_tree( $base );

	echo json_encode( $evidence );
	exit( 0 );
}

$retained = uninstall_run_child( 'retained' );
$retained_queries = implode( "\n", $retained['queries'] );
uninstall_assert( array() === $retained['cron_cleared'], 'retained: cron events must survive' );
uninstall_assert( true === $retained['uploads_kept'] && true === $retained['private_kept'], 'retained: stored media must survive' );
uninstall_assert( 4 === count( $retained['queries'] ), 'retained: only the four transient-cache deletes may run' );
uninstall_assert( false !== strpos( $retained_queries, uninstall_sql_like( '\_transient\_free\_library\_' ) ) && false !== strpos( $retained_queries, uninstall_sql_like( '\_transient\_fl\_gdrive\_' ) ), 'retained: plugin transient caches must be removed' );
uninstall_assert( false === strpos( $retained_queries, 'wp_usermeta' ) && false === strpos( $retained_queries, 'wp_free_library_' ) && false === strpos( $retained_queries, 'DROP TABLE' ), 'retained: no durable data may be touched' );
uninstall_assert( in_array( 'free_library_navigation_fp1', $retained['options'], true ) && in_array( 'free_library_navigation_fp2', $retained['options'], true ), 'retained: navigation cache options must survive' );

// The option API is unavailable, so an opt-in cannot be read or proven: the
// uninstall must still retain every durable value instead of falling through.
$unproven = uninstall_run_child( 'without_get_option' );
$unproven_queries = implode( "\n", $unproven['queries'] );
uninstall_assert( array() === $unproven['cron_cleared'], 'without_get_option: cron events must survive' );
uninstall_assert( true === $unproven['uploads_kept'] && true === $unproven['private_kept'], 'without_get_option: stored media must survive' );
uninstall_assert( 0 === $unproven['drops'], 'without_get_option: no table may be dropped' );
uninstall_assert( 4 === count( $unproven['queries'] ), 'without_get_option: only the four transient-cache deletes may run' );
uninstall_assert( false === strpos( $unproven_queries, 'wp_usermeta' ) && false === strpos( $unproven_queries, 'wp_free_library_' ), 'without_get_option: no durable data may be touched' );
uninstall_assert( in_array( 'free_library_navigation_fp1', $unproven['options'], true ), 'without_get_option: navigation cache options must survive' );

$opted = uninstall_run_child( 'opted_in' );
$opted_queries = implode( "\n", $opted['queries'] );
uninstall_assert( array( 'free_library_daily_gc', 'free_library_scan_source', 'free_library_process_share_notifications' ) === $opted['cron_cleared'], 'opted_in: all and only the plugin cron events may be cleared' );
uninstall_assert( false === $opted['uploads_kept'] && false === $opted['private_kept'], 'opted_in: stored public and protected media must be removed' );
uninstall_assert( false !== strpos( $opted_queries, "DELETE FROM 'wp_options' WHERE option_name LIKE '" . uninstall_sql_like( 'free\_library\_%' ) . "'" ), 'opted_in: plugin options must be removed' );
uninstall_assert( false !== strpos( $opted_queries, "DELETE FROM 'wp_options' WHERE option_name LIKE '" . uninstall_sql_like( 'fl\_gdrive\_%' ) . "'" ), 'opted_in: temporary Drive options must be removed' );
uninstall_assert( false !== strpos( $opted_queries, "DROP TABLE IF EXISTS 'wp_free_library_items'" ) && false !== strpos( $opted_queries, "DROP TABLE IF EXISTS 'wp_free_library_comments'" ), 'opted_in: every plugin table must be dropped' );
uninstall_assert( false === strpos( $opted_queries, 'wp_other_plugin' ), 'opted_in: another plugin table with a different prefix must survive' );
uninstall_assert( false !== strpos( $opted_queries, "meta_key LIKE '" . uninstall_sql_like( '\_free\_library\_%' ) . "'" ) && false !== strpos( $opted_queries, "'notification_free_library_sharing'" ), 'opted_in: plugin user metadata must be removed' );
uninstall_assert( false === strpos( $opted_queries, 'iarf_content_languages' ), 'opted_in: the shared content-language table must be retained' );
uninstall_assert( ! in_array( 'free_library_navigation_fp1', $opted['options'], true ) && ! in_array( 'free_library_navigation_fp2', $opted['options'], true ) && in_array( 'other_plugin_option', $opted['options'], true ), 'opted_in: navigation cache options must be removed and foreign options kept' );
uninstall_assert( 1 === preg_match( '/DELETE FROM \'wp_options\' WHERE option_name LIKE \'[^\']*navigation[^\']*\' LIMIT 500/', $opted_queries ), 'opted_in: the navigation family is deleted by prefix with a bounded query' );

$multisite_site = uninstall_run_child( 'multisite_site_optin' );
uninstall_assert( 0 === $multisite_site['drops'], 'multisite: one site opt-in must not wipe the network' );
$multisite_network = uninstall_run_child( 'multisite_network_optin' );
uninstall_assert( $multisite_network['drops'] > 0, 'multisite: the network-level opt-in authorises removal' );
uninstall_assert( array( 1, 2 ) === $multisite_network['cron_sites'], 'multisite: the cron events of every site must be cleared' );

echo "Uninstall retention contract passed.\n";

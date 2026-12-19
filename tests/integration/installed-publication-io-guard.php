<?php
/**
 * Provider isolation for the opt-in installed publication control.
 *
 * Loaded as a real MU plugin before all normal plugins. Attempts fail, never
 * become successful provider results. The runner checks the retained journal
 * again after process shutdown, including bootstrap/activation processes.
 *
 * @package FreeLibraryTests
 */

if ( ! defined( 'ABSPATH' ) || '1' !== getenv( 'FL_PUBLICATION_CONTROL' ) ) {
	exit( 1 );
}

/**
 * Record only finite event kinds; never persist URLs, messages or credentials.
 *
 * @param string $kind HTTP or mail attempt.
 * @return void
 * @throws RuntimeException When the private journal cannot be written.
 */
function fl_publication_record_io( string $kind ): void {
	$path = ABSPATH . 'fl-control-evidence/io-events.log';
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Exact disposable, container-owned journal; no host write mount.
	if ( false === file_put_contents( $path, $kind . "\n", FILE_APPEND | LOCK_EX ) ) {
		throw new RuntimeException( 'publication_io_journal_failed' );
	}
}

/**
 * Inspect the bounded journal across all activation and fixture processes.
 *
 * @return array<string,int> Recorded attempts.
 * @throws RuntimeException When the journal is invalid or unreadable.
 */
function fl_publication_io_counts(): array {
	$path = ABSPATH . 'fl-control-evidence/io-events.log';
	if ( ! is_file( $path ) ) {
		return array(
			'http'                  => 0,
			'mail'                  => 0,
			'installation_loopback' => 0,
		);
	}
	if ( filesize( $path ) > 65536 ) {
		throw new RuntimeException( 'publication_io_journal_limit' );
	}
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Read only the exact synthetic container journal.
	$contents = file_get_contents( $path );
	if ( false === $contents ) {
		throw new RuntimeException( 'publication_io_journal_unreadable' );
	}
	$counts = array(
		'http'                  => 0,
		'mail'                  => 0,
		'installation_loopback' => 0,
	);
	foreach ( array_filter( explode( "\n", $contents ), 'strlen' ) as $kind ) {
		if ( ! isset( $counts[ $kind ] ) ) {
			throw new RuntimeException( 'publication_io_journal_invalid' );
		}
		++$counts[ $kind ];
	}
	return $counts;
}

add_filter(
	'pre_http_request',
	static function ( $preempt, $arguments, $request_url ) {
		fl_publication_record_io( 'http' );
		$host   = wp_parse_url( $request_url, PHP_URL_HOST );
		$origin = 'api.wordpress.org' === $host ? 'wordpress_directory' : 'other';
		$stack  = array();
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace -- Test-only bounded caller classification; no arguments, paths or provider locators are recorded.
		$frames = debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 24 );
		foreach ( $frames as $frame ) {
			$caller = ( $frame['class'] ?? '' ) . ( $frame['type'] ?? '' ) . ( $frame['function'] ?? '' );
			if ( 1 === preg_match( '/^[A-Za-z0-9_\\\\:>-]{1,180}$/D', $caller ) ) {
				$stack[] = $caller;
			}
		}
		$site_url  = (string) get_option( 'siteurl' );
		$callers   = array_column( $frames, 'function' );
		$same_site = true;
		foreach ( array( PHP_URL_SCHEME, PHP_URL_HOST, PHP_URL_PORT ) as $part ) {
			$same_site = $same_site && wp_parse_url( $request_url, $part ) === wp_parse_url( $site_url, $part );
		}
		if ( defined( 'WP_INSTALLING' ) && WP_INSTALLING && $same_site && in_array( 'wp_install_maybe_enable_pretty_permalinks', $callers, true ) && in_array( 'wp_install', $callers, true ) ) {
			// Still denied below: this is an observed core installation attempt,
			// never a successful response or a provider-operation exception.
			fl_publication_record_io( 'installation_loopback' );
			$origin = 'core_install_loopback';
		}
		$diagnostic = wp_json_encode(
			array(
				'origin' => $origin,
				'stack'  => $stack,
			)
		);
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Exact synthetic diagnostic contains only a fixed enum, never URLs or arguments.
		if ( false === file_put_contents( ABSPATH . 'fl-control-evidence/io-origins.log', $diagnostic . "\n", FILE_APPEND | LOCK_EX ) ) {
			throw new RuntimeException( 'publication_io_origin_journal_failed' );
		}
		return new WP_Error( 'publication_control_http_denied', 'Disposable publication control denies HTTP.' );
	},
	PHP_INT_MAX,
	3
);
add_filter(
	'pre_wp_mail',
	static function () {
		fl_publication_record_io( 'mail' );
		return false;
	},
	PHP_INT_MAX
);

// Only automatic transport is disabled. Real scheduler persistence, normal
// registered callbacks and public process_job/lease authority remain intact.
add_filter( 'action_scheduler_allow_async_request_runner', '__return_false', PHP_INT_MAX );

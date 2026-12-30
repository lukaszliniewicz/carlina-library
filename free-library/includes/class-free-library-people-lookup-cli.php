<?php
/**
 * WP-CLI transport for looking people up and the people lookup job.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_People_Lookup', false ) ) {
	require_once __DIR__ . '/services/class-free-library-people-lookup.php';
}
if ( ! class_exists( 'Free_Library_People_Lookup_Job_Handler', false ) ) {
	require_once __DIR__ . '/core/class-free-library-people-lookup-job-handler.php';
}

/**
 * Handles `wp free-library people ...`.
 */
final class Free_Library_People_Lookup_CLI {
	/**
	 * Look one author up and print the candidates kept for an hour.
	 *
	 * ## OPTIONS
	 *
	 * <author>
	 * : Canonical Library author ID.
	 *
	 * ## EXAMPLES
	 *
	 *     wp free-library people look 42
	 *
	 * @param array<int,string> $args       Positional arguments.
	 * @param array<string,string> $assoc_args Named arguments.
	 * @return void
	 */
	public function look( array $args, array $assoc_args = array() ): void {
		unset( $assoc_args );
		$id = isset( $args[0] ) && 1 === preg_match( '/^[1-9][0-9]{0,15}$/D', $args[0] ) ? (int) $args[0] : 0;
		if ( $id < 1 ) {
			WP_CLI::error( 'Give one positive Library author ID.' );
			return;
		}
		$result = ( new Free_Library_People_Lookup() )->look( $id );
		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result->get_error_message() );
			return;
		}
		WP_CLI::line( wp_json_encode( $result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
	}

	/**
	 * Start the people lookup job.
	 *
	 * ## EXAMPLES
	 *
	 *     wp free-library people start
	 *
	 * @param array<int,string>    $args       Positional arguments.
	 * @param array<string,string> $assoc_args Named arguments.
	 * @return void
	 */
	public function start( array $args = array(), array $assoc_args = array() ): void {
		unset( $args, $assoc_args );
		$result = Free_Library_People_Lookup_Job_Handler::start();
		if ( 'started' === ( $result['state'] ?? null ) || 'running' === ( $result['state'] ?? null ) ) {
			WP_CLI::success( 'People lookup job is ' . $result['state'] . '.' );
			return;
		}
		WP_CLI::error( 'People lookup job could not start (' . (string) ( $result['reason'] ?? $result['state'] ?? 'unknown' ) . ').' );
	}

	/**
	 * Stop the people lookup job.
	 *
	 * ## EXAMPLES
	 *
	 *     wp free-library people stop
	 *
	 * @param array<int,string>    $args       Positional arguments.
	 * @param array<string,string> $assoc_args Named arguments.
	 * @return void
	 */
	public function stop( array $args = array(), array $assoc_args = array() ): void {
		unset( $args, $assoc_args );
		$result = Free_Library_People_Lookup_Job_Handler::stop();
		if ( 'stopped' === ( $result['state'] ?? null ) || 'off' === ( $result['state'] ?? null ) ) {
			WP_CLI::success( 'People lookup job is ' . $result['state'] . '.' );
			return;
		}
		WP_CLI::error( 'People lookup job could not stop.' );
	}

	/**
	 * Report the state and numbers of the people lookup job.
	 *
	 * ## EXAMPLES
	 *
	 *     wp free-library people status
	 *
	 * @param array<int,string>    $args       Positional arguments.
	 * @param array<string,string> $assoc_args Named arguments.
	 * @return void
	 */
	public function status( array $args = array(), array $assoc_args = array() ): void {
		unset( $args, $assoc_args );
		$status = Free_Library_People_Lookup_Job_Handler::status();
		if ( null === $status ) {
			WP_CLI::error( 'The state of the people lookup job could not be read.' );
		}
		WP_CLI::line( wp_json_encode( $status, JSON_PRETTY_PRINT ) );
	}
}

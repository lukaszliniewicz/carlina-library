<?php
/**
 * WP-CLI worker and status commands for the durable job runner.
 *
 * `wp free-library jobs work [--seconds=<n>]` runs the bounded worker loop;
 * `wp free-library jobs status` prints bounded counts by kind and state.
 *
 * @package Free_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WP-CLI transport for the bounded durable-job worker.
 */
final class Free_Library_Jobs_CLI {
	/**
	 * Run the durable-job worker for a bounded number of seconds.
	 *
	 * ## OPTIONS
	 *
	 * [--seconds=<n>]
	 * : Time budget in seconds (default 300, maximum 86400).
	 *
	 * ## EXAMPLES
	 *
	 *     wp free-library jobs work
	 *     wp free-library jobs work --seconds=120
	 *
	 * @param array<int,string>   $args       Positional arguments, which must be empty.
	 * @param array<string,mixed> $assoc_args Named arguments.
	 * @return void
	 */
	public function work( $args, $assoc_args ): void {
		if ( array() !== $args || array() !== array_diff( array_keys( $assoc_args ), array( 'seconds' ) ) ) {
			WP_CLI::error( 'Usage: wp free-library jobs work [--seconds=<n>].' );
			return;
		}
		$seconds = Free_Library_Durable_Job_Runner::WORKER_DEFAULT_SECONDS;
		if ( array_key_exists( 'seconds', $assoc_args ) ) {
			$raw = $assoc_args['seconds'];
			if ( ! is_string( $raw ) || 1 !== preg_match( '/^[1-9][0-9]*$/D', $raw ) || strlen( $raw ) > 5 || (int) $raw > Free_Library_Durable_Job_Runner::MAX_BUDGET_SECONDS ) {
				WP_CLI::error( 'The --seconds option must be an integer between 1 and ' . Free_Library_Durable_Job_Runner::MAX_BUDGET_SECONDS . '.' );
				return;
			}
			$seconds = (int) $raw;
		}
		if ( ! Free_Library_Durable_Job_Runner_Trigger::source_schema_ready() ) {
			WP_CLI::error( 'The source schema is not ready at version 12. Apply it with wp free-library source-schema apply --yes before running durable jobs.' );
			return;
		}
		if ( ! Free_Library_Durable_Job_Runner_Trigger::acquire_worker_lock() ) {
			WP_CLI::error( 'Another durable job worker holds the runner lock. Try again later.' );
			return;
		}
		try {
			$runner = Free_Library_Durable_Job_Runner_Trigger::compose_runner( $seconds );
			if ( null === $runner ) {
				WP_CLI::error( 'The durable job worker could not compose the database store.' );
				return;
			}
			$scheduler = Free_Library_Durable_Job_Runner_Trigger::production();
			$armed     = $scheduler->arm_fallback();
			$result    = $runner->run( array( 'schema_version' => Free_Library_Durable_Job_Runner::SCHEMA_VERSION ) );
			$settled   = $scheduler->settle_after_run( $result, $runner );
			$scheduler->finish_scheduling( $armed && $settled );
			if ( Free_Library_Durable_Job_Runner::SCHEMA_VERSION !== ( $result['schema_version'] ?? null ) || 'ok' !== ( $result['state'] ?? null ) ) {
				WP_CLI::error( 'The durable job worker did not complete a run.' );
				return;
			}
			WP_CLI::line( (string) wp_json_encode( $result, JSON_UNESCAPED_SLASHES ) );
		} finally {
			Free_Library_Durable_Job_Runner_Trigger::release_worker_lock();
		}
	}

	/**
	 * Print durable-job counts by kind and state from a bounded read.
	 *
	 * ## EXAMPLES
	 *
	 *     wp free-library jobs status
	 *
	 * @param array<int,string>   $args       Positional arguments, which must be empty.
	 * @param array<string,mixed> $assoc_args Named arguments, which must be empty.
	 * @return void
	 */
	public function status( $args, $assoc_args ): void {
		if ( array() !== $args || array() !== $assoc_args ) {
			WP_CLI::error( 'Usage: wp free-library jobs status' );
			return;
		}
		if ( ! Free_Library_Durable_Job_Runner_Trigger::source_schema_ready() ) {
			WP_CLI::error( 'The source schema is not ready at version 12. Apply it with wp free-library source-schema apply --yes before reading durable job status.' );
			return;
		}
		$store = Free_Library_Durable_Job_Runner_Trigger::compose_store();
		if ( null === $store ) {
			WP_CLI::error( 'The durable job status read could not compose the database store.' );
			return;
		}
		$result = $store->counts_by_kind_and_state( array( 'schema_version' => Free_Library_Durable_Job_Runner::SCHEMA_VERSION ) );
		if ( Free_Library_Durable_Job_Runner::SCHEMA_VERSION !== ( $result['schema_version'] ?? null ) || 'ok' !== ( $result['state'] ?? null ) || ! is_array( $result['counts'] ?? null ) ) {
			WP_CLI::error( 'The durable job status read did not complete.' );
			return;
		}
		WP_CLI::line( (string) wp_json_encode( $result['counts'], JSON_UNESCAPED_SLASHES ) );
	}
}

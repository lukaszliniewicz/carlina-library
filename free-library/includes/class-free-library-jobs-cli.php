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
	 * Optional precomposed runner; production composes it lazily inside work().
	 *
	 * @var Free_Library_Durable_Job_Runner|null
	 */
	private $runner;

	/**
	 * Optional precomposed scheduler trigger; production builds it inside work().
	 *
	 * @var Free_Library_Durable_Job_Runner_Trigger|null
	 */
	private $scheduler;

	/**
	 * Capture optional precomposed worker ports.
	 *
	 * @param Free_Library_Durable_Job_Runner|null         $runner    Runner override.
	 * @param Free_Library_Durable_Job_Runner_Trigger|null $scheduler Trigger override.
	 */
	public function __construct( ?Free_Library_Durable_Job_Runner $runner = null, ?Free_Library_Durable_Job_Runner_Trigger $scheduler = null ) {
		$this->runner    = $runner;
		$this->scheduler = $scheduler;
	}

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
			WP_CLI::error( 'The source schema is not ready at version 13. Apply it with wp free-library source-schema apply --yes before running durable jobs.' );
			return;
		}
		if ( ! Free_Library_Durable_Job_Runner_Trigger::acquire_worker_lock() ) {
			WP_CLI::error( 'Another durable job worker holds the runner lock. Try again later.' );
			return;
		}
		try {
			$scheduler = null === $this->scheduler ? Free_Library_Durable_Job_Runner_Trigger::production() : $this->scheduler;
			$runner    = null === $this->runner ? Free_Library_Durable_Job_Runner_Trigger::compose_runner( $seconds, array( $scheduler, 'arm_fallback' ) ) : $this->runner;
			if ( null === $runner ) {
				WP_CLI::error( 'The durable job worker could not compose the database store.' );
				return;
			}
			try {
				$result = $runner->run( array( 'schema_version' => Free_Library_Durable_Job_Runner::SCHEMA_VERSION ) );
			} catch ( Throwable $exception ) {
				$scheduler->finish_scheduling( $scheduler->schedule_retry( 'exception' ) );
				throw $exception;
			}
			$settled       = $scheduler->settle_after_run( $result );
			$scheduler->finish_scheduling( $settled );
			$reason        = $result['reason_code'] ?? null;
			$reason_code   = is_string( $reason ) && 1 === preg_match( '/^[a-z_]{1,64}$/D', $reason ) ? $reason : 'unknown';
			if ( Free_Library_Durable_Job_Runner::SCHEMA_VERSION !== ( $result['schema_version'] ?? null ) || 'ok' !== ( $result['state'] ?? null ) ) {
				$message = 'scheduling_failed' === $reason ? 'The durable job worker could not schedule the fallback runner event (' . $reason_code . ').' : 'The durable job worker did not complete a run (' . $reason_code . ').';
				WP_CLI::error( $message );
				return;
			}
			if ( ! $settled ) {
				WP_CLI::error( 'The durable job worker could not schedule a continuation event.' );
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
			WP_CLI::error( 'The source schema is not ready at version 13. Apply it with wp free-library source-schema apply --yes before reading durable job status.' );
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

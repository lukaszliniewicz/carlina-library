<?php
/**
 * Durable job that looks up authors at a gentle pace (ADR-0228).
 *
 * Only published authors with works, no lookup row, and no photograph or text.
 * A person whose name says nobody, an organisation, or a linked account is
 * left out. One person is taken over by itself only when an ISBN and the name
 * lead to the same person; everybody else waits as a suggestion.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! interface_exists( 'Free_Library_Durable_Job_Handler', false ) ) {
	require_once __DIR__ . '/interface-free-library-durable-job-handler.php';
}
if ( ! trait_exists( 'Free_Library_Source_Job', false ) ) {
	require_once __DIR__ . '/trait-free-library-source-job.php';
}
if ( ! class_exists( 'Free_Library_People_Lookup_Store', false ) ) {
	require_once __DIR__ . '/class-free-library-people-lookup-store.php';
}
if ( ! class_exists( 'Free_Library_People_Lookup', false ) ) {
	require_once dirname( __DIR__ ) . '/services/class-free-library-people-lookup.php';
}
if ( ! class_exists( 'Free_Library_Durable_Job_Runner_Trigger', false ) ) {
	require_once __DIR__ . '/class-free-library-durable-job-runner-trigger.php';
}
if ( ! class_exists( 'Free_Library_External_Media_Cleanup', false ) ) {
	require_once dirname( __DIR__ ) . '/services/class-free-library-external-media-cleanup.php';
}
if ( ! class_exists( 'Free_Library_Durable_Job_Runner', false ) ) {
	require_once __DIR__ . '/class-free-library-durable-job-runner.php';
}

/**
 * Execute one bounded people_lookup durable-job slice.
 */
final class Free_Library_People_Lookup_Job_Handler implements Free_Library_Durable_Job_Handler {
	use Free_Library_Source_Job;

	const SCHEMA_VERSION             = 1;
	const JOB_KIND                   = 'people_lookup';
	const MAX_ATTEMPTS               = 5;
	const BATCH_LIMIT                = 25;
	const SLICE_BUDGET_SECONDS       = 15.0;
	const RETRY_DELAY_SECONDS        = 5;
	/** A day, more than which a job may not ask for. Whoever wants a longer pause says so again. */
	const LONGEST_WAIT               = 86400;
	const DEFAULT_MEMORY_BYTES       = 134217728;
	const FAILURE_FINGERPRINT_DOMAIN = 'free-library/people-lookup-failure/v1';

	/**
	 * Lookup store.
	 *
	 * @var Free_Library_People_Lookup_Store
	 */
	private $store;

	/**
	 * People lookup service.
	 *
	 * @var Free_Library_People_Lookup
	 */
	private $lookup;

	/**
	 * Capture the ports.
	 *
	 * @param object       $source_registry Source registry exposing read_configuration().
	 * @param callable     $enqueue         Callable enqueueing the next durable job command.
	 * @param callable|null $clock          Clock returning Unix seconds.
	 * @param callable|null $memory_usage   Memory-usage port returning bytes.
	 * @param int|null     $memory_budget_bytes Memory budget in bytes.
	 * @param object|null  $store           Lookup store replacement for tests.
	 * @param object|null  $lookup          Lookup service replacement for tests.
	 * @throws InvalidArgumentException When a dependency or budget is invalid.
	 */
	public function __construct( object $source_registry, callable $enqueue, ?callable $clock = null, ?callable $memory_usage = null, ?int $memory_budget_bytes = null, ?object $store = null, ?object $lookup = null ) {
		$this->set_job_ports( null, $source_registry, $enqueue, $clock, $memory_usage, $memory_budget_bytes );
		$this->store  = $store ?? new Free_Library_People_Lookup_Store();
		$this->lookup = $lookup ?? new Free_Library_People_Lookup( array( 'store' => $this->store ) );
	}

	/** Return the durable job kind handled by this implementation. */
	public function job_kind(): string {
		return self::JOB_KIND;
	}

	/** Return the payload schema version handled by this implementation. */
	public function schema_version(): int {
		return self::SCHEMA_VERSION;
	}

	/**
	 * Build one people_lookup command.
	 *
	 * @param int|null    $after_id Last author ID passed, or null for the first slice.
	 * @param string|null $run_id   Name of the run that goes on, or null for a new one.
	 * @return array<string,mixed>|null Command envelope or null when invalid.
	 */
	public static function build_command( ?int $after_id = null, ?string $run_id = null ): ?array {
		if ( null !== $after_id && $after_id < 1 ) {
			return null;
		}
		$payload = array(
			'schema_version' => self::SCHEMA_VERSION,
			// The store answers a command that it has had with the job of that time. So each run has a name.
			'run_id'         => $run_id ?? 'run_' . bin2hex( random_bytes( 16 ) ),
			'cursor_id'      => null === $after_id ? null : 'author_' . $after_id,
			'batch_limit'    => self::BATCH_LIMIT,
		);
		$encoded = Free_Library_Source_Canonical_JSON::encode(
			array(
				'kind'                            => self::JOB_KIND,
				'payload_schema_version'          => self::SCHEMA_VERSION,
				'max_attempts'                    => self::MAX_ATTEMPTS,
				'source_id'                       => null,
				'source_configuration_generation' => null,
				'payload'                         => $payload,
			)
		);
		if ( 'accepted' !== ( $encoded['state'] ?? null ) || ! is_string( $encoded['fingerprint'] ?? null ) ) {
			return null;
		}
		return array(
			'schema_version'                  => 1,
			'kind'                            => self::JOB_KIND,
			'payload_schema_version'          => self::SCHEMA_VERSION,
			'max_attempts'                    => self::MAX_ATTEMPTS,
			'idempotency_fingerprint'         => $encoded['fingerprint'],
			'source_id'                       => null,
			'source_configuration_generation' => null,
			'payload'                         => $payload,
		);
	}

	/**
	 * Execute one bounded slice.
	 *
	 * @param array<string,mixed> $job_envelope Claimed durable job envelope.
	 * @return array<string,mixed>
	 */
	public function handle( array $job_envelope ): array {
		$command = $job_envelope['command'] ?? null;
		if ( ! is_array( $command ) || array( 'schema_version', 'kind', 'payload_schema_version', 'max_attempts', 'idempotency_fingerprint', 'source_id', 'source_configuration_generation', 'payload' ) !== array_keys( $command ) || 1 !== $command['schema_version'] || self::JOB_KIND !== $command['kind'] || self::SCHEMA_VERSION !== $command['payload_schema_version'] || null !== $command['source_id'] || null !== $command['source_configuration_generation'] || ! is_array( $command['payload'] ) || array( 'schema_version', 'run_id', 'cursor_id', 'batch_limit' ) !== array_keys( $command['payload'] ) || ! is_string( $command['payload']['run_id'] ) || 1 !== preg_match( '/^run_[0-9a-f]{32}$/D', $command['payload']['run_id'] ) || self::SCHEMA_VERSION !== $command['payload']['schema_version'] || ! is_int( $command['payload']['batch_limit'] ) || $command['payload']['batch_limit'] < 1 || $command['payload']['batch_limit'] > 100 ) {
			return $this->fail_result( 'invalid_envelope' );
		}
		$cursor = $command['payload']['cursor_id'];
		if ( null !== $cursor && ( ! is_string( $cursor ) || 1 !== preg_match( '/^author_[1-9][0-9]{0,15}$/D', $cursor ) ) ) {
			return $this->fail_result( 'invalid_envelope' );
		}
		if ( ! Free_Library_People_Lookup::enabled() || '1' === (string) get_option( 'free_library_people_lookup_stop', '' ) ) {
			return $this->result( 'complete', 'accepted', $this->counts() );
		}
		$started_at = $this->now_seconds();
		if ( null === $started_at ) {
			return $this->retry_result( 'clock_unavailable' );
		}
		$after = null === $cursor ? 0 : (int) substr( $cursor, strlen( 'author_' ) );
		$limit  = $command['payload']['batch_limit'];
		$failed = 0;
		while ( true ) {
			if ( 'on' !== (string) get_option( 'free_library_people_lookup', '' ) || '1' === (string) get_option( 'free_library_people_lookup_stop', '' ) ) {
				return $this->result( 'complete', 'accepted', $this->counts() );
			}
			$page = $this->store->next_authors( $after, $limit );
			if ( null === $page ) {
				return $this->retry_result( 'people_read_failed' );
			}
			if ( array() === $page ) {
				return $this->result( 'complete', 'accepted', $this->counts() );
			}
			foreach ( $page as $author ) {
				if ( self::is_to_stop() ) {
					return $this->result( 'complete', 'accepted', $this->counts() );
				}
				$id   = (int) ( $author['id'] ?? 0 );
				$done = Free_Library_Person_Name::is_nobody( (string) ( $author['name'] ?? '' ) ) ? $this->store->set( $id, 'none', null, null, true ) : $this->lookup->look( $id );
				if ( ! is_wp_error( $done ) && is_array( $done ) ) {
					$done = $this->lookup->take_alone( $id );
				}
				if ( is_wp_error( $done ) ) {
					// Whoever was found but not finished with is looked up again, and does not wait for somebody to pick.
					$noted = $this->store->set( $id, 'failed', null, null, true );
					if ( 'people_lookup_busy' === $done->get_error_code() ) {
						return $this->retry_result( 'people_lookup_busy', max( 1, min( self::LONGEST_WAIT, (int) ( $done->get_error_data()['wait'] ?? 60 ) ) ) );
					}
					// One person who cannot be looked up does not hold up the others. Three in a row, and it is the connection.
					++$failed;
					if ( $failed > 2 || ! $noted ) {
						return $this->retry_result( 'people_lookup_failed' );
					}
				} else {
					$failed = 0;
				}
				$after = max( $after, $id );
				if ( $this->budget_spent( $started_at ) ) {
					return $this->enqueue_next( $after, $command['payload']['run_id'] );
				}
			}
		}
	}

	/** Whether somebody has pressed Stop meanwhile. Within one request WordPress would answer from memory. */
	private static function is_to_stop(): bool {
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( 'free_library_people_lookup_stop', 'options' );
			wp_cache_delete( 'notoptions', 'options' );
		}
		return '1' === (string) get_option( 'free_library_people_lookup_stop', '' );
	}

	/**
	 * Start the one job, or report that it already runs.
	 *
	 * @return array<string,mixed>
	 */
	public static function start(): array {
		if ( ! Free_Library_People_Lookup::enabled() ) {
			return array(
				'state'  => 'off',
				'reason' => 'people_lookup_off',
			);
		}
		// Two people who press at the same moment start it once.
		if ( ! self::lock() ) {
			return array(
				'state' => 'running',
			);
		}
		try {
			return self::start_locked();
		} finally {
			self::unlock();
		}
	}

	/** Take the lock that keeps two starts apart. */
	private static function lock(): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A lock is never cached.
		return '1' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', Free_Library_External_Media_Cleanup::scoped_lock_name( 'free_library_people_lookup' ), 0 ) );
	}

	/** Give the lock back. */
	private static function unlock(): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A lock is never cached.
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', Free_Library_External_Media_Cleanup::scoped_lock_name( 'free_library_people_lookup' ) ) );
	}

	/**
	 * Start the job, unless it runs.
	 *
	 * @return array<string,mixed>
	 */
	private static function start_locked(): array {
		$active = self::active_job();
		if ( null === $active ) {
			return array(
				'state'  => 'unavailable',
				'reason' => 'job_store_unavailable',
			);
		}
		if ( $active['stopping'] ) {
			// Its present author is the last one, so there is nothing yet to go on with.
			return array(
				'state'  => 'stopping',
				'reason' => 'people_lookup_stopping',
			);
		}
		delete_option( 'free_library_people_lookup_stop' );
		if ( 'running' === $active['state'] ) {
			return array(
				'state' => 'running',
			);
		}
		$store = Free_Library_Durable_Job_Runner_Trigger::compose_store();
		if ( null === $store ) {
			return array(
				'state'  => 'unavailable',
				'reason' => 'job_store_unavailable',
			);
		}
		$command = self::build_command();
		if ( null === $command ) {
			return array(
				'state'  => 'unavailable',
				'reason' => 'invalid_command',
			);
		}
		$enqueued = $store->enqueue( $command );
		if ( 'ok' !== ( $enqueued['state'] ?? null ) ) {
			return array(
				'state'  => 'unavailable',
				'reason' => 'enqueue_failed',
			);
		}
		try {
			Free_Library_Durable_Job_Runner::wake();
		} catch ( Throwable $error ) {
			// The queued slice remains available to the CLI worker.
		}
		return array(
			'state' => 'started',
		);
	}

	/**
	 * Stop the one job, cooperatively cancelling a queued or leased slice.
	 *
	 * @return array<string,mixed>
	 */
	public static function stop(): array {
		if ( ! Free_Library_People_Lookup::enabled() ) {
			return array(
				'state'  => 'off',
				'reason' => 'people_lookup_off',
			);
		}
		update_option( 'free_library_people_lookup_stop', '1', false );
		$active = self::active_job();
		if ( null === $active || 'running' !== $active['state'] ) {
			return array(
				'state' => 'stopped',
			);
		}
		$store = Free_Library_Durable_Job_Runner_Trigger::compose_store();
		if ( null !== $store ) {
			try {
				$store->request_cancel(
					array(
						'schema_version'    => 1,
						'job_id'            => $active['job_id'],
						'expected_revision' => $active['revision'],
					),
					array(
						'schema_version' => 1,
						'reason_code'    => 'cancelled',
					)
				);
			} catch ( Throwable $error ) {
				// The stop option still ends the job at the next check.
			}
		}
		return array(
			'state' => 'stopped',
		);
	}

	/**
	 * How far it is, as the settings show it.
	 *
	 * @return array{state:string,looked_at:int,taken:int,waiting:int,none:int,left:int,total:int}|null Null when it cannot be read.
	 */
	public static function status(): ?array {
		$job      = self::active_job();
		$progress = ( new Free_Library_People_Lookup_Store() )->progress();
		if ( null === $job || null === $progress ) {
			return null;
		}
		if ( 'running' === $job['state'] ) {
			$state = $job['waits'] ? 'paused' : 'running';
		} elseif ( '1' === (string) get_option( 'free_library_people_lookup_stop', '' ) ) {
			$state = 'stopped';
		} elseif ( $job['failed'] ) {
			$state = 'failed';
		} else {
			$state = 0 === $progress['left'] && $progress['looked_at'] > 0 ? 'done' : 'idle';
		}
		return array(
			'state'     => $state,
			'looked_at' => $progress['looked_at'],
			'taken'     => $progress['taken'],
			'waiting'   => $progress['waiting'],
			'none'      => $progress['none'],
			'left'      => $progress['left'],
			'total'     => $progress['waiting'],
		);
	}

	/**
	 * Enqueue the next slice and end this one.
	 *
	 * @param int    $after_id Last author ID passed.
	 * @param string $run_id   Name of this run.
	 * @return array<string,mixed> Handler result.
	 */
	private function enqueue_next( int $after_id, string $run_id ): array {
		$command = self::build_command( $after_id, $run_id );
		if ( null === $command ) {
			return $this->fail_result( 'invalid_command' );
		}
		try {
			$result = call_user_func( $this->enqueue, $command );
		} catch ( Throwable $error ) {
			return $this->retry_result( 'enqueue_failed' );
		}
		if ( is_array( $result ) && 'ok' === ( $result['state'] ?? null ) && 'accepted' === ( $result['reason_code'] ?? null ) ) {
			return $this->result( 'complete', 'accepted', $this->counts() );
		}
		return $this->retry_result( 'enqueue_failed' );
	}

	/**
	 * Progress numbers for a result envelope.
	 *
	 * @return array<string,int>
	 */
	private function counts(): array {
		$progress = $this->store->progress();
		return is_array( $progress ) ? $progress : array();
	}

	/**
	 * The newest slice, which says how the run stands: each one queues the next.
	 *
	 * @return array{state:string,stopping:bool,failed:bool,waits:bool,job_id:string,revision:int}|null
	 */
	private static function active_job(): ?array {
		global $wpdb;
		$sql = $wpdb->prepare( 'SELECT job_uuid, revision, state, cancel_requested_at FROM %i WHERE job_kind = %s ORDER BY id DESC LIMIT 1', $wpdb->prefix . 'free_library_durable_jobs', self::JOB_KIND );
		if ( ! is_string( $sql ) ) {
			return null;
		}
		$wpdb->last_error = '';
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared and admitted immediately above.
		$rows = $wpdb->get_results( $sql, ARRAY_A );
		if ( ! is_array( $rows ) || ! empty( $wpdb->last_error ) ) {
			return null;
		}
		$state = (string) ( $rows[0]['state'] ?? '' );
		return array(
			'state'    => in_array( $state, array( 'queued', 'retry_wait', 'leased' ), true ) ? 'running' : 'idle',
			'stopping' => 'leased' === $state && ! empty( $rows[0]['cancel_requested_at'] ),
			'failed'   => 'failed' === $state,
			'waits'    => 'retry_wait' === $state,
			'job_id'   => (string) ( $rows[0]['job_uuid'] ?? '' ),
			'revision' => (int) ( $rows[0]['revision'] ?? 0 ),
		);
	}
}

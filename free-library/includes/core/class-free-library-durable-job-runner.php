<?php
/**
 * Bounded shared durable-job worker loop for the runner triggers.
 *
 * One run recovers expired leases once, claims bounded batches of jobs whose
 * kinds have a registered handler, executes each claimed job through the
 * existing one-step executor in claim order, and reports the outcome counts
 * and whether work remains.  It never renews a lease; a job that outlives its
 * lease is refused by the executor and store and recovered on a later run.
 *
 * @package Free_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! interface_exists( 'Free_Library_Durable_Job_Store' ) ) {
	require_once __DIR__ . '/interface-free-library-durable-job-store.php';
}
if ( ! class_exists( 'Free_Library_Durable_Job_Executor' ) ) {
	require_once __DIR__ . '/class-free-library-durable-job-executor.php';
}
if ( ! class_exists( 'Free_Library_Durable_Job_Database_Store' ) ) {
	require_once __DIR__ . '/class-free-library-durable-job-database-store.php';
}

/**
 * Bounded durable-job claim-and-execute loop shared by WP-Cron and WP-CLI.
 */
final class Free_Library_Durable_Job_Runner {
	const SCHEMA_VERSION         = 1;
	const CRON_HOOK              = 'free_library_run_durable_jobs';
	const RECOVERY_LIMIT         = 25;
	const CLAIM_LIMIT            = 1;
	const CLAIM_LEASE_SECONDS    = 300;
	const FALLBACK_WAKE_SECONDS  = self::CLAIM_LEASE_SECONDS + 30;
	const TICK_BUDGET_SECONDS    = 20;
	const WORKER_DEFAULT_SECONDS = 300;
	const DEFAULT_MEMORY_BYTES   = 134217728;
	const MIN_BUDGET_SECONDS     = 1;
	const MAX_BUDGET_SECONDS     = 86400;
	const PENDING_READ_RETRY_SECONDS    = 300;
	const CHECKPOINT_YIELD_DELAY_SECONDS = 1;

	/**
	 * Durable job store used for recovery, claims and the pending read.
	 *
	 * @var Free_Library_Durable_Job_Store
	 */
	private $store;

	/**
	 * One-step executor applied to each claimed job in claim order.
	 *
	 * @var Free_Library_Durable_Job_Executor|callable
	 */
	private $executor;

	/**
	 * Distinct job kinds that have a registered handler, in registration order.
	 *
	 * @var array<int,string>
	 */
	private $claimable_kinds;

	/**
	 * Monotonic-compatible clock returning Unix seconds as an int or float.
	 *
	 * @var callable
	 */
	private $clock;

	/**
	 * Run budget in seconds and memory bytes.
	 *
	 * @var array{seconds:int,memory_bytes:int}
	 */
	private $budget;

	/**
	 * Memory usage port returning current usage in bytes.
	 *
	 * @var callable
	 */
	private $memory_usage;

	/**
	 * Callable ensuring the fallback runner event before the first due claim.
	 *
	 * @var callable
	 */
	private $ensure_fallback;

	/**
	 * Capture the store, executor, claimable kinds, clock and run budget.
	 *
	 * @param Free_Library_Durable_Job_Store           $store           Durable job store.
	 * @param Free_Library_Durable_Job_Executor|callable $executor      One-step executor, or an equivalent callable.
	 * @param array<int,string>                        $claimable_kinds Kinds with a registered handler.
	 * @param callable                                 $clock           Clock returning Unix seconds.
	 * @param array<string,mixed>                      $budget          Budget with seconds and memory_bytes.
	 * @param callable                                 $ensure_fallback Callable ensuring the fallback event, returning whether it succeeded.
	 * @param callable|null                            $memory_usage    Optional memory-usage port.
	 * @throws InvalidArgumentException Invalid kinds, budget or memory port.
	 */
	public function __construct( Free_Library_Durable_Job_Store $store, Free_Library_Durable_Job_Executor|callable $executor, array $claimable_kinds, callable $clock, array $budget, callable $ensure_fallback, ?callable $memory_usage = null ) {
		if ( array_values( $claimable_kinds ) !== $claimable_kinds ) {
			throw new InvalidArgumentException( 'Invalid claimable job kinds.' );
		}
		$seen = array();
		foreach ( $claimable_kinds as $kind ) {
			if ( '' === $kind || isset( $seen[ $kind ] ) ) {
				throw new InvalidArgumentException( 'Invalid claimable job kinds.' );
			}
			$seen[ $kind ] = true;
		}
		if ( array( 'seconds', 'memory_bytes' ) !== array_keys( $budget ) || ! is_int( $budget['seconds'] ) || $budget['seconds'] < self::MIN_BUDGET_SECONDS || $budget['seconds'] > self::MAX_BUDGET_SECONDS || ! is_int( $budget['memory_bytes'] ) || $budget['memory_bytes'] < 1 ) {
			throw new InvalidArgumentException( 'Invalid durable job runner budget.' );
		}
		$this->store           = $store;
		$this->executor        = $executor;
		$this->claimable_kinds = $claimable_kinds;
		$this->clock           = $clock;
		$this->budget          = array(
			'seconds'      => $budget['seconds'],
			'memory_bytes' => $budget['memory_bytes'],
		);
		$this->ensure_fallback = $ensure_fallback;
		$this->memory_usage    = null === $memory_usage ? static function (): int {
			return memory_get_usage( true );
		} : $memory_usage;
	}

	/**
	 * Run one bounded worker pass and return its finite counts and pending
	 * work observation.
	 *
	 * @param array<string,mixed> $request Exact schema-versioned run request.
	 * @return array<string,mixed> Finite run result.
	 */
	public function run( array $request ): array {
		$counts = self::zero_counts();
		if ( array( 'schema_version' => self::SCHEMA_VERSION ) !== $request ) {
			return self::failure_result( $counts, 'failed', 'invalid_request' );
		}
		$started_at = $this->now();
		$worker     = self::worker_fingerprint();
		if ( null === $started_at || null === $worker ) {
			return self::failure_result( $counts, 'unavailable', 'transient_failure' );
		}

		$recovered     = 0;
		$recovery_full = false;
		if ( array() !== $this->claimable_kinds ) {
			$recovery = $this->store->recover_expired_leases(
				array(
					'schema_version' => self::SCHEMA_VERSION,
					'kinds'          => $this->claimable_kinds,
					'limit'          => self::RECOVERY_LIMIT,
				)
			);
			$recovered = self::recovered_count( $recovery );
			if ( null === $recovered ) {
				return self::failure_result( $counts, 'unavailable', 'transient_failure' );
			}
			$counts['recovered'] = $recovered;
			$recovery_full       = $recovered >= self::RECOVERY_LIMIT;
		}
		$yielded_earliest = null;
		$fallback_ensured = false;

		if ( array() !== $this->claimable_kinds ) {
			while ( ! $this->budget_spent( $started_at ) ) {
				$due = $this->pending_observation();
				if ( 'unavailable' === $due['state'] ) {
					return self::failure_result( $counts, 'unavailable', $due['reason_code'] );
				}
				$available_at = $due['available_at'];
				if ( null === $available_at ) {
					break;
				}
				$available_ts = self::timestamp_seconds( $available_at );
				$now          = $this->now();
				if ( null === $available_ts || null === $now ) {
					return self::failure_result( $counts, 'unavailable', 'transient_failure' );
				}
				if ( $available_ts > $now ) {
					break;
				}
				if ( ! $fallback_ensured ) {
					try {
						$armed = call_user_func( $this->ensure_fallback );
					} catch ( Throwable $exception ) {
						$armed = false;
					}
					if ( true !== $armed ) {
						return self::failure_result( $counts, 'unavailable', 'scheduling_failed' );
					}
					$fallback_ensured = true;
				}
				if ( $this->budget_spent( $started_at ) ) {
					break;
				}
				$claim = $this->store->claim(
					array(
						'schema_version'     => self::SCHEMA_VERSION,
						'worker_fingerprint' => $worker,
						'kinds'              => $this->claimable_kinds,
						'limit'              => self::CLAIM_LIMIT,
						'lease_seconds'      => self::CLAIM_LEASE_SECONDS,
					)
				);
				$jobs  = self::claim_jobs( $claim );
				if ( null === $jobs ) {
					return self::failure_result( $counts, 'unavailable', 'transient_failure' );
				}
				if ( array() === $jobs ) {
					break;
				}
				$counts['claimed'] += count( $jobs );
				foreach ( $jobs as $job ) {
					$this->execute_claimed_job( $job, $counts, $started_at, $yielded_earliest );
				}
			}
		}

		$observation = $this->pending_observation();
		if ( 'unavailable' === $observation['state'] ) {
			return self::failure_result( $counts, 'unavailable', $observation['reason_code'] );
		}
		$earliest = $observation['available_at'];
		if ( null !== $yielded_earliest && ( null === $earliest || $yielded_earliest < $earliest ) ) {
			$earliest = $yielded_earliest;
		}
		if ( null === $earliest && $recovery_full ) {
			$earliest = gmdate( 'Y-m-d H:i:s', (int) $started_at );
		}
		$work_remaining = null !== $earliest;
		return array(
			'schema_version'         => self::SCHEMA_VERSION,
			'state'                  => 'ok',
			'reason_code'            => 'accepted',
			'recovered'              => $counts['recovered'],
			'claimed'                => $counts['claimed'],
			'completed'              => $counts['completed'],
			'checkpointed'           => $counts['checkpointed'],
			'yielded'                => $counts['yielded'],
			'retried'                => $counts['retried'],
			'failed'                 => $counts['failed'],
			'quarantined'            => $counts['quarantined'],
			'cancelled'              => $counts['cancelled'],
			'errors'                 => $counts['errors'],
			'work_remaining'         => $work_remaining,
			'earliest_available_at'  => $earliest,
		);
	}

	/**
	 * Decide what to do with one pending runner event when a wanted time is
	 * known.
	 *
	 * @param mixed $pending Pending event timestamp from `wp_next_scheduled`, or false for none.
	 * @param int   $wanted  Wanted UTC Unix timestamp.
	 * @return string One of `schedule`, `reschedule` or `leave`.
	 */
	public static function schedule_action( $pending, int $wanted ): string {
		if ( false === $pending || null === $pending ) {
			return 'schedule';
		}
		if ( is_int( $pending ) && $pending > $wanted ) {
			return 'reschedule';
		}
		return 'leave';
	}

	/**
	 * Wake the WP-Cron runner when the source schema is ready.
	 *
	 * An existing later event is moved forward to now when needed, an event at
	 * or before now is left, and `spawn_cron()` runs only when the host has not
	 * disabled WP-Cron.
	 *
	 * @return bool Whether the wake path ran.
	 */
	public static function wake(): bool {
		try {
			if ( ! self::source_schema_ready() ) {
				return false;
			}
			if ( ! function_exists( 'wp_next_scheduled' ) || ! function_exists( 'wp_schedule_single_event' ) || ! function_exists( 'spawn_cron' ) ) {
				return false;
			}
			$wanted  = time();
			$pending = wp_next_scheduled( self::CRON_HOOK );
			$action  = self::schedule_action( $pending, $wanted );
			if ( 'schedule' === $action ) {
				if ( true !== wp_schedule_single_event( $wanted, self::CRON_HOOK ) ) {
					return false;
				}
			} elseif ( 'reschedule' === $action && is_int( $pending ) ) {
				if ( ! function_exists( 'wp_unschedule_event' ) ) {
					return false;
				}
				if ( true !== wp_unschedule_event( $pending, self::CRON_HOOK ) ) {
					return false;
				}
				if ( true !== wp_schedule_single_event( $wanted, self::CRON_HOOK ) ) {
					wp_schedule_single_event( $pending, self::CRON_HOOK );
					return false;
				}
			}
			if ( ! defined( 'DISABLE_WP_CRON' ) || ! constant( 'DISABLE_WP_CRON' ) ) {
				spawn_cron();
			}
			return true;
		} catch ( Throwable $exception ) {
			return false;
		}
	}

	/**
	 * Verify that the current source schema is installed and verified at the
	 * exact version required by the durable job store.
	 *
	 * @return bool Whether the source schema is ready.
	 */
	public static function source_schema_ready(): bool {
		try {
			$report = Free_Library_Source_Boundary_Migration::verify();
		} catch ( Throwable $exception ) {
			return false;
		}
		return self::schema_report_ready( $report );
	}

	/**
	 * Validate one read-only source-schema maintenance report at version 13.
	 *
	 * @param mixed $report Verification report candidate.
	 * @return bool Whether the report proves the exact verified schema.
	 */
	public static function schema_report_ready( $report ): bool {
		return is_array( $report )
			&& true === ( $report['verified'] ?? null )
			&& 'verify' === ( $report['phase'] ?? null )
			&& Free_Library_Durable_Job_Database_Store::SOURCE_SCHEMA_VERSION === ( $report['schema_version'] ?? null )
			&& Free_Library_Durable_Job_Database_Store::SOURCE_SCHEMA_VERSION === ( $report['target_schema_version'] ?? null )
			&& 'verified' === ( $report['status'] ?? null )
			&& 'verified' === ( $report['phase_state'] ?? null )
			&& 'ready' === ( $report['schema_state'] ?? null )
			&& 'valid' === ( $report['marker_state'] ?? null )
			&& 'ready' === ( $report['marker_status'] ?? null )
			&& Free_Library_Durable_Job_Database_Store::SOURCE_SCHEMA_VERSION === ( $report['marker_schema_version'] ?? null )
			&& isset( $report['writes']['tables'], $report['writes']['options'], $report['errors'] )
			&& is_array( $report['writes']['tables'] )
			&& is_array( $report['writes']['options'] )
			&& array() === $report['writes']['tables']
			&& array() === $report['writes']['options']
			&& is_array( $report['errors'] )
			&& array() === $report['errors'];
	}

	/**
	 * Return the zeroed finite outcome counters.
	 *
	 * @return array<string,int>
	 */
	private static function zero_counts(): array {
		return array(
			'recovered'    => 0,
			'claimed'      => 0,
			'completed'    => 0,
			'checkpointed' => 0,
			'yielded'      => 0,
			'retried'      => 0,
			'failed'       => 0,
			'quarantined'  => 0,
			'cancelled'    => 0,
			'errors'       => 0,
		);
	}

	/**
	 * Build a finite failed run result with zero counts.
	 *
	 * @param array<string,int> $counts Outcome counters.
	 * @param string            $state  Finite failure state.
	 * @param string            $reason Finite failure reason.
	 * @return array<string,mixed>
	 */
	private static function failure_result( array $counts, string $state, string $reason ): array {
		return array(
			'schema_version'        => self::SCHEMA_VERSION,
			'state'                 => $state,
			'reason_code'           => $reason,
			'recovered'             => $counts['recovered'],
			'claimed'               => $counts['claimed'],
			'completed'             => $counts['completed'],
			'checkpointed'          => $counts['checkpointed'],
			'yielded'               => $counts['yielded'],
			'retried'               => $counts['retried'],
			'failed'                => $counts['failed'],
			'quarantined'           => $counts['quarantined'],
			'cancelled'             => $counts['cancelled'],
			'errors'                => $counts['errors'],
			'work_remaining'        => false,
			'earliest_available_at' => null,
		);
	}

	/**
	 * Count recovered leases from one finite recovery result.
	 *
	 * @param mixed $result Recovery result candidate.
	 * @return int|null Total recovered jobs, or null when the result is not valid.
	 */
	private static function recovered_count( $result ): ?int {
		$keys = array( 'schema_version', 'state', 'retried', 'cancelled', 'failed', 'reason_code' );
		if ( ! is_array( $result ) || array_keys( $result ) !== $keys || self::SCHEMA_VERSION !== $result['schema_version'] || 'ok' !== $result['state'] || ! in_array( $result['reason_code'], array( 'accepted', 'not_found' ), true ) ) {
			return null;
		}
		foreach ( array( 'retried', 'cancelled', 'failed' ) as $field ) {
			if ( ! is_int( $result[ $field ] ) || $result[ $field ] < 0 ) {
				return null;
			}
		}
		return $result['retried'] + $result['cancelled'] + $result['failed'];
	}

	/**
	 * Validate a claimed-job list from one claim result.
	 *
	 * @param mixed $result Claim result candidate.
	 * @return array<int,array<string,mixed>>|null Claimed jobs, or null when
	 *                                             the result is not a usable claim.
	 */
	private static function claim_jobs( $result ): ?array {
		$keys = array( 'schema_version', 'state', 'jobs', 'reason_code' );
		if ( ! is_array( $result ) || array_keys( $result ) !== $keys || self::SCHEMA_VERSION !== $result['schema_version'] || 'ok' !== $result['state'] || ! in_array( $result['reason_code'], array( 'accepted', 'not_found' ), true ) || ! is_array( $result['jobs'] ) || count( $result['jobs'] ) > self::CLAIM_LIMIT ) {
			return null;
		}
		$jobs = array();
		foreach ( $result['jobs'] as $job ) {
			if ( ! is_array( $job ) ) {
				return null;
			}
			$jobs[] = $job;
		}
		return $jobs;
	}

	/**
	 * Map one executor result to its counter field.
	 *
	 * @param array<string,mixed> $outcome Executor result.
	 * @return string Counter field name.
	 */
	private static function outcome_counter( array $outcome ): string {
		if ( 'ok' === ( $outcome['state'] ?? null ) && is_array( $outcome['job_envelope'] ?? null ) ) {
			$state = $outcome['job_envelope']['state'] ?? null;
			$map   = array(
				'succeeded'  => 'completed',
				'leased'     => 'checkpointed',
				'retry_wait' => 'retried',
				'failed'     => 'failed',
				'quarantined' => 'quarantined',
				'cancelled'  => 'cancelled',
			);
			if ( is_string( $state ) && isset( $map[ $state ] ) ) {
				return $map[ $state ];
			}
		}
		return 'errors';
	}

	/**
	 * Execute one claimed job and continue its own checkpoint steps while the
	 * lease and run budget allow.
	 *
	 * @param mixed             $job              Claimed-job wrapper.
	 * @param array<string,int> $counts           Mutable outcome counters.
	 * @param float             $started_at       Run start in Unix seconds.
	 * @param string|null       $yielded_earliest Earliest successful yield time, updated in place.
	 * @return void
	 */
	private function execute_claimed_job( $job, array &$counts, float $started_at, ?string &$yielded_earliest ): void {
		if ( ! is_array( $job ) ) {
			++$counts['errors'];
			return;
		}
		$current = $job;
		while ( true ) {
			$outcome = $this->executor instanceof Free_Library_Durable_Job_Executor ? $this->executor->execute( $current ) : call_user_func( $this->executor, $current );
			if ( ! is_array( $outcome ) ) {
				++$counts['errors'];
				return;
			}
			$counter = self::outcome_counter( $outcome );
			++$counts[ $counter ];
			if ( 'checkpointed' !== $counter ) {
				return;
			}
			$envelope    = $outcome['job_envelope'];
			$lease_token = $current['lease_token'] ?? null;
			if ( ! is_string( $lease_token ) || '' === $lease_token ) {
				++$counts['errors'];
				return;
			}
			if ( ! $this->lease_still_active( $envelope ) ) {
				return;
			}
			if ( $this->budget_spent( $started_at ) && self::checkpoint_may_yield( $envelope ) ) {
				$released = $this->yield_checkpoint( $envelope, $lease_token );
				if ( null === $released ) {
					++$counts['errors'];
					return;
				}
				++$counts['yielded'];
				$available_at = $released['available_at'] ?? null;
				if ( ! is_string( $available_at ) || ! self::valid_timestamp( $available_at ) ) {
					$available_at = gmdate( 'Y-m-d H:i:s', (int) ( $this->now() ?? $started_at ) );
				}
				if ( null === $yielded_earliest || $available_at < $yielded_earliest ) {
					$yielded_earliest = $available_at;
				}
				return;
			}
			$current = array(
				'schema_version' => self::SCHEMA_VERSION,
				'job_envelope'   => $envelope,
				'lease_token'    => $lease_token,
			);
		}
	}

	/**
	 * Whether another claim would remain after releasing this checkpoint.
	 *
	 * The store's retry guard requires attempt < max_attempts. A checkpoint on
	 * the final permitted attempt must therefore continue past the run budget
	 * while the lease is active rather than being released into a failed job.
	 *
	 * @param array<string,mixed> $envelope Updated leased checkpoint envelope.
	 * @return bool Whether the checkpoint may be yielded through retry.
	 */
	private static function checkpoint_may_yield( array $envelope ): bool {
		$attempt      = $envelope['attempt'] ?? null;
		$max_attempts = $envelope['max_attempts'] ?? null;
		return is_int( $attempt ) && is_int( $max_attempts ) && $attempt > 0 && $attempt < $max_attempts;
	}

	/**
	 * Release a checkpointed but budget-exhausted job through the store's
	 * bounded retry transition with a one-second delay.
	 *
	 * @param array<string,mixed> $envelope    Updated leased checkpoint envelope.
	 * @param string              $lease_token Still-held raw lease token.
	 * @return array<string,mixed>|null Released retry_wait envelope, or null on failure.
	 */
	private function yield_checkpoint( array $envelope, string $lease_token ): ?array {
		$job_id              = $envelope['job_id'] ?? null;
		$revision            = $envelope['revision'] ?? null;
		$checkpoint_revision = $envelope['checkpoint_revision'] ?? null;
		$attempt             = $envelope['attempt'] ?? null;
		if ( ! is_string( $job_id ) || ! is_int( $revision ) || ! is_int( $checkpoint_revision ) || ! is_int( $attempt ) ) {
			return null;
		}
		$job_ref   = array(
			'schema_version'      => self::SCHEMA_VERSION,
			'job_id'              => $job_id,
			'lease_token'         => $lease_token,
			'expected_revision'   => $revision,
			'checkpoint_revision' => $checkpoint_revision,
		);
		$job_retry = array(
			'schema_version'    => self::SCHEMA_VERSION,
			'reason_code'       => 'transient_failure',
			'delay_seconds'     => self::CHECKPOINT_YIELD_DELAY_SECONDS,
			'expected_attempt'  => $attempt,
			'error_fingerprint' => hash( 'sha256', 'free_library_durable_job_runner:checkpoint_yield:v1' ),
		);
		try {
			$result = $this->store->retry( $job_ref, $job_retry );
		} catch ( Throwable $exception ) {
			return null;
		}
		if ( array( 'schema_version', 'state', 'job_envelope', 'reason_code' ) !== array_keys( $result ) || self::SCHEMA_VERSION !== $result['schema_version'] || 'ok' !== $result['state'] || 'accepted' !== $result['reason_code'] || ! is_array( $result['job_envelope'] ) || 'retry_wait' !== ( $result['job_envelope']['state'] ?? null ) ) {
			return null;
		}
		return $result['job_envelope'];
	}

	/**
	 * Whether the runner clock is still strictly before the envelope lease
	 * expiry.
	 *
	 * @param array<string,mixed> $envelope Leased job envelope.
	 * @return bool Whether the lease remains active for another checkpoint step.
	 */
	private function lease_still_active( array $envelope ): bool {
		$expires = $envelope['lease_expires_at'] ?? null;
		if ( ! is_string( $expires ) ) {
			return false;
		}
		$expires_at = self::timestamp_seconds( $expires );
		$now        = $this->now();
		return null !== $expires_at && null !== $now && $expires_at > $now;
	}

	/**
	 * Observe whether work remains for the claimable kinds, distinguishing an
	 * empty queue from a failed or malformed observation.
	 *
	 * @return array{state:string,reason_code:string,available_at:?string} Pending observation.
	 */
	private function pending_observation(): array {
		if ( array() === $this->claimable_kinds ) {
			return array(
				'state'         => 'ok',
				'reason_code'   => 'not_found',
				'available_at'  => null,
			);
		}
		try {
			$result = $this->store->earliest_pending(
				array(
					'schema_version' => self::SCHEMA_VERSION,
					'kinds'          => $this->claimable_kinds,
				)
			);
		} catch ( Throwable $exception ) {
			return array(
				'state'        => 'unavailable',
				'reason_code'  => 'transient_failure',
				'available_at' => null,
			);
		}
		return self::pending_result_observation( $result );
	}

	/**
	 * Validate one pending-read result into the runner's observation shape.
	 *
	 * @param mixed $result Pending-read result candidate.
	 * @return array{state:string,reason_code:string,available_at:?string} Pending observation.
	 */
	private static function pending_result_observation( $result ): array {
		if ( ! is_array( $result ) || array( 'schema_version', 'state', 'available_at', 'reason_code' ) !== array_keys( $result ) || self::SCHEMA_VERSION !== $result['schema_version'] ) {
			return array(
				'state'        => 'unavailable',
				'reason_code'  => 'transient_failure',
				'available_at' => null,
			);
		}
		if ( 'ok' === $result['state'] ) {
			$available_at = $result['available_at'];
			if ( 'not_found' === $result['reason_code'] && null === $available_at ) {
				return array(
					'state'        => 'ok',
					'reason_code'  => 'not_found',
					'available_at' => null,
				);
			}
			if ( 'accepted' === $result['reason_code'] && is_string( $available_at ) && self::valid_timestamp( $available_at ) ) {
				return array(
					'state'        => 'ok',
					'reason_code'  => 'accepted',
					'available_at' => $available_at,
				);
			}
		}
		$reason = is_string( $result['reason_code'] ) && in_array( $result['reason_code'], array( 'not_ready', 'transient_failure', 'conflict', 'invalid_request' ), true ) ? $result['reason_code'] : 'transient_failure';
		return array(
			'state'        => 'unavailable',
			'reason_code'  => $reason,
			'available_at' => null,
		);
	}

	/**
	 * Whether the time or memory budget is spent for claiming another batch.
	 *
	 * The injected clock and memory ports can change between calls.
	 *
	 * @param float $started_at Run start in Unix seconds.
	 * @return bool Whether no further claim may start.
	 *
	 * @phpstan-impure
	 */
	private function budget_spent( float $started_at ): bool {
		$now = $this->now();
		if ( null === $now || ( $now - $started_at ) >= $this->budget['seconds'] ) {
			return true;
		}
		$memory = $this->memory_usage_bytes();
		return null === $memory || $memory >= $this->budget['memory_bytes'];
	}

	/**
	 * Read the injected clock in Unix seconds.
	 *
	 * @return float|null Unix seconds, or null when the clock is invalid.
	 */
	private function now(): ?float {
		try {
			$now = call_user_func( $this->clock );
		} catch ( Throwable $exception ) {
			return null;
		}
		return is_int( $now ) || is_float( $now ) ? (float) $now : null;
	}

	/**
	 * Read current memory usage through the injected port.
	 *
	 * @return float|null Memory usage in bytes, or null when invalid.
	 */
	private function memory_usage_bytes(): ?float {
		try {
			$usage = call_user_func( $this->memory_usage );
		} catch ( Throwable $exception ) {
			return null;
		}
		return is_int( $usage ) || is_float( $usage ) ? (float) $usage : null;
	}

	/**
	 * Build the run worker fingerprint from the site URL, process id and 16
	 * random bytes.
	 *
	 * @return string|null 64-character lowercase SHA-256 fingerprint, or null
	 *                     when randomness is unavailable.
	 */
	private static function worker_fingerprint(): ?string {
		try {
			$site = function_exists( 'get_site_url' ) ? get_site_url() : ( function_exists( 'site_url' ) ? site_url() : '' );
			$pid  = function_exists( 'getmypid' ) ? getmypid() : 0;
			$blob = random_bytes( 16 );
		} catch ( Throwable $exception ) {
			return null;
		}
		return hash( 'sha256', $site . '|' . ( false === $pid ? 0 : (int) $pid ) . '|' . $blob );
	}

	/**
	 * Convert an exact UTC timestamp into Unix seconds.
	 *
	 * @param string $value Candidate timestamp.
	 * @return int|null Unix timestamp, or null when the value is malformed.
	 */
	private static function timestamp_seconds( string $value ): ?int {
		if ( 1 !== preg_match( '/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D', $value ) ) {
			return null;
		}
		try {
			$date   = DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $value, new DateTimeZone( 'UTC' ) );
			$errors = DateTimeImmutable::getLastErrors();
		} catch ( Throwable $exception ) {
			return null;
		}
		if ( false === $date || ( false !== $errors && ( 0 !== $errors['warning_count'] || 0 !== $errors['error_count'] ) ) || $date->format( 'Y-m-d H:i:s' ) !== $value || substr( $value, 0, 4 ) < '1000' || substr( $value, 0, 4 ) > '9999' ) {
			return null;
		}
		return $date->getTimestamp();
	}

	/**
	 * Check the accepted UTC timestamp text form.
	 *
	 * @param string $value Candidate timestamp.
	 * @return bool Whether the value is an exact valid UTC timestamp.
	 */
	private static function valid_timestamp( string $value ): bool {
		return null !== self::timestamp_seconds( $value );
	}
}

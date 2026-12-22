<?php
/** Focused contract coverage for the bounded durable-job runner and its wake. */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );
}

$GLOBALS['durable_job_runner_wake_schedules'] = array();
$GLOBALS['durable_job_runner_wake_unschedules'] = array();
$GLOBALS['durable_job_runner_wake_spawns']    = 0;
$GLOBALS['durable_job_runner_wake_events']    = array();

/**
 * Test double for the read-only source-schema maintenance verification.
 */
final class Free_Library_Source_Boundary_Migration {
	/** @var array<string,mixed>|null */
	public static $report = null;

	/**
	 * Return the configured report.
	 *
	 * @return array<string,mixed>|null
	 */
	public static function verify() {
		return self::$report;
	}
}

/**
 * Test double recording scheduled single events.
 *
 * @param int    $timestamp Event timestamp.
 * @param string $hook      Hook name.
 * @return bool
 */
function wp_schedule_single_event( $timestamp, $hook ) {
	$GLOBALS['durable_job_runner_wake_schedules'][] = array( $timestamp, $hook );
	if ( ( $GLOBALS['durable_job_runner_wake_fail_schedules'] ?? 0 ) > 0 ) {
		--$GLOBALS['durable_job_runner_wake_fail_schedules'];
		return false;
	}
	$GLOBALS['durable_job_runner_wake_events'][ $hook ] = $timestamp;
	return true;
}

/**
 * Test double reporting pending scheduled hook events.
 *
 * @param string $hook Hook name.
 * @return int|false
 */
function wp_next_scheduled( $hook ) {
	return $GLOBALS['durable_job_runner_wake_events'][ $hook ] ?? false;
}

/**
 * Test double unscheduling one exact hook event.
 *
 * @param int    $timestamp Event timestamp.
 * @param string $hook      Hook name.
 * @return bool
 */
function wp_unschedule_event( $timestamp, $hook ) {
	$GLOBALS['durable_job_runner_wake_unschedules'][] = array( $timestamp, $hook );
	if ( ( $GLOBALS['durable_job_runner_wake_events'][ $hook ] ?? false ) === $timestamp ) {
		unset( $GLOBALS['durable_job_runner_wake_events'][ $hook ] );
	}
	return true;
}

/**
 * Test double counting loopback cron requests.
 *
 * @return bool
 */
function spawn_cron() {
	++$GLOBALS['durable_job_runner_wake_spawns'];
	return true;
}

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-durable-job-runner.php';

/**
 * Assert one runner expectation.
 *
 * @param mixed  $condition Candidate condition.
 * @param string $message   Failure description.
 * @return void
 */
function durable_job_runner_assert( $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

/**
 * Build a pending read result due at the fixed 1000-second test clock.
 *
 * @return array<string,mixed>
 */
function durable_job_runner_due_pending(): array {
	return array( 'schema_version' => 1, 'state' => 'ok', 'available_at' => '1970-01-01 00:16:40', 'reason_code' => 'accepted' );
}

/**
 * Build a fallback arming callable that always succeeds.
 *
 * @return callable
 */
function durable_job_runner_arm_ok(): callable {
	return static function (): bool {
		return true;
	};
}

/**
 * Scripted fake durable-job store for runner tests.
 */
final class Durable_Job_Runner_Test_Store implements Free_Library_Durable_Job_Store {
	/** @var array<int,array<int,mixed>> */
	public $calls = array();

	/** @var array<string,mixed> */
	public $recovery = array( 'schema_version' => 1, 'state' => 'ok', 'retried' => 0, 'cancelled' => 0, 'failed' => 0, 'reason_code' => 'not_found' );

	/** @var array<int,array<string,mixed>> */
	public $claim_batches = array();

	/** @var array<int,array<string,mixed>>|null */
	public $queue = null;

	/** @var array<string,mixed> */
	public $pending = array( 'schema_version' => 1, 'state' => 'ok', 'available_at' => null, 'reason_code' => 'not_found' );

	/** @var array<int,array<string,mixed>> */
	public $pending_sequence = array();

	/** @var callable|null */
	public $after_pending = null;

	/** @var bool */
	public $claim_unavailable = false;

	/** @var bool */
	public $throw_on_recovery = false;

	/** @var bool */
	public $throw_on_pending = false;

	/** @var array<string,mixed>|null */
	public $retry_result = null;

	public function enqueue( array $job_command ): array {
		$this->calls[] = array( 'enqueue', $job_command );
		return array( 'schema_version' => 1, 'state' => 'failed', 'job_envelope' => null, 'reason_code' => 'permanent_failure' );
	}

	public function claim( array $job_claim_request ): array {
		$this->calls[] = array( 'claim', $job_claim_request );
		if ( $this->claim_unavailable ) {
			return array( 'schema_version' => 1, 'state' => 'unavailable', 'jobs' => array(), 'reason_code' => 'transient_failure' );
		}
		if ( null !== $this->queue ) {
			$limit = is_int( $job_claim_request['limit'] ?? null ) && $job_claim_request['limit'] > 0 ? $job_claim_request['limit'] : 1;
			$batch = array_splice( $this->queue, 0, $limit );
			return array( 'schema_version' => 1, 'state' => 'ok', 'jobs' => $batch, 'reason_code' => array() === $batch ? 'not_found' : 'accepted' );
		}
		if ( array() === $this->claim_batches ) {
			return array( 'schema_version' => 1, 'state' => 'ok', 'jobs' => array(), 'reason_code' => 'not_found' );
		}
		$batch = array_shift( $this->claim_batches );
		return array( 'schema_version' => 1, 'state' => 'ok', 'jobs' => $batch, 'reason_code' => array() === $batch ? 'not_found' : 'accepted' );
	}

	public function recover_expired_leases( array $job_recovery_request ): array {
		$this->calls[] = array( 'recover_expired_leases', $job_recovery_request );
		if ( $this->throw_on_recovery ) {
			throw new RuntimeException( 'private store failure' );
		}
		return $this->recovery;
	}

	public function inspect( array $job_locator ): array {
		$this->calls[] = array( 'inspect', $job_locator );
		return array( 'schema_version' => 1, 'state' => 'failed', 'job_envelope' => null, 'reason_code' => 'permanent_failure' );
	}

	public function checkpoint( array $job_ref, array $job_checkpoint ): array {
		$this->calls[] = array( 'checkpoint', $job_ref, $job_checkpoint );
		return array( 'schema_version' => 1, 'state' => 'failed', 'job_envelope' => null, 'reason_code' => 'permanent_failure' );
	}

	public function complete( array $job_ref, array $job_completion ): array {
		$this->calls[] = array( 'complete', $job_ref, $job_completion );
		return array( 'schema_version' => 1, 'state' => 'failed', 'job_envelope' => null, 'reason_code' => 'permanent_failure' );
	}

	public function retry( array $job_ref, array $job_retry ): array {
		$this->calls[] = array( 'retry', $job_ref, $job_retry );
		if ( null !== $this->retry_result ) {
			return $this->retry_result;
		}
		return array( 'schema_version' => 1, 'state' => 'failed', 'job_envelope' => null, 'reason_code' => 'permanent_failure' );
	}

	public function fail( array $job_ref, array $job_failure ): array {
		$this->calls[] = array( 'fail', $job_ref, $job_failure );
		return array( 'schema_version' => 1, 'state' => 'failed', 'job_envelope' => null, 'reason_code' => 'permanent_failure' );
	}

	public function quarantine( array $job_locator, array $job_quarantine ): array {
		$this->calls[] = array( 'quarantine', $job_locator, $job_quarantine );
		return array( 'schema_version' => 1, 'state' => 'failed', 'job_envelope' => null, 'reason_code' => 'permanent_failure' );
	}

	public function quarantine_leased( array $job_ref, array $job_quarantine ): array {
		$this->calls[] = array( 'quarantine_leased', $job_ref, $job_quarantine );
		return array( 'schema_version' => 1, 'state' => 'failed', 'job_envelope' => null, 'reason_code' => 'permanent_failure' );
	}

	public function request_cancel( array $job_locator, array $job_cancellation ): array {
		$this->calls[] = array( 'request_cancel', $job_locator, $job_cancellation );
		return array( 'schema_version' => 1, 'state' => 'failed', 'job_envelope' => null, 'reason_code' => 'permanent_failure' );
	}

	public function acknowledge_cancel( array $job_ref, array $job_cancellation ): array {
		$this->calls[] = array( 'acknowledge_cancel', $job_ref, $job_cancellation );
		return array( 'schema_version' => 1, 'state' => 'failed', 'job_envelope' => null, 'reason_code' => 'permanent_failure' );
	}

	public function earliest_pending( array $job_pending_request ): array {
		$this->calls[] = array( 'earliest_pending', $job_pending_request );
		if ( $this->throw_on_pending ) {
			throw new RuntimeException( 'private pending read failure' );
		}
		if ( array() !== $this->pending_sequence ) {
			$result = array_shift( $this->pending_sequence );
		} else {
			$result = $this->pending;
		}
		if ( is_callable( $this->after_pending ) ) {
			$hook = $this->after_pending;
			$hook();
		}
		return $result;
	}

	public function counts_by_kind_and_state( array $job_status_request ): array {
		$this->calls[] = array( 'counts_by_kind_and_state', $job_status_request );
		return array( 'schema_version' => 1, 'state' => 'ok', 'counts' => array(), 'reason_code' => 'accepted' );
	}
}

/**
 * Build one claimed-job fixture with a job id suffix.
 *
 * @param int $index Position in the batch.
 * @return array<string,mixed>
 */
function durable_job_runner_claimed_job( int $index ): array {
	return array(
		'schema_version' => 1,
		'job_envelope'   => array( 'job_id' => 'job-' . $index ),
		'lease_token'    => str_repeat( 'a', 64 ),
	);
}

/**
 * Build an executor result for the supplied envelope state.
 *
 * @param string $state Envelope state or failure state.
 * @return array<string,mixed>
 */
function durable_job_runner_outcome( string $state ): array {
	if ( in_array( $state, array( 'succeeded', 'leased', 'retry_wait', 'failed', 'quarantined', 'cancelled' ), true ) ) {
		return array(
			'schema_version' => 1,
			'state'          => 'ok',
			'job_envelope'   => array( 'state' => $state ),
			'reason_code'    => 'accepted',
		);
	}
	return array(
		'schema_version' => 1,
		'state'          => $state,
		'job_envelope'   => null,
		'reason_code'    => 'unavailable' === $state ? 'transient_failure' : 'conflict',
	);
}

/**
 * Build one handler fixture for a claimable kind.
 *
 * @param string $kind Job kind.
 * @return Free_Library_Durable_Job_Handler
 */
function durable_job_runner_handler( string $kind ): Free_Library_Durable_Job_Handler {
	return new class( $kind ) implements Free_Library_Durable_Job_Handler {
		/** @var string */
		private $kind;

		public function __construct( string $kind ) {
			$this->kind = $kind;
		}

		public function job_kind(): string {
			return $this->kind;
		}

		public function schema_version(): int {
			return 1;
		}

		public function handle( array $job_envelope ): array {
			return array();
		}
	};
}

/**
 * Build a verified schema-12 report fixture.
 *
 * @return array<string,mixed>
 */
function durable_job_runner_ready_report(): array {
	return array(
		'phase'                 => 'verify',
		'schema_version'        => 14,
		'target_schema_version' => 14,
		'status'                => 'verified',
		'phase_state'           => 'verified',
		'schema_state'          => 'ready',
		'marker_state'          => 'valid',
		'marker_status'         => 'ready',
		'marker_schema_version' => 14,
		'verified'              => true,
		'writes'                => array( 'tables' => array(), 'options' => array() ),
		'errors'                => array(),
	);
}

// One run recovers expired leases once, claims only the registry's kinds in
// claim order, counts every executor outcome and reads pending work last.
$store = new Durable_Job_Runner_Test_Store();
$store->recovery = array( 'schema_version' => 1, 'state' => 'ok', 'retried' => 2, 'cancelled' => 1, 'failed' => 1, 'reason_code' => 'accepted' );
$single_batches = array();
for ( $batch_index = 1; $batch_index <= 7; $batch_index++ ) {
	$single_batches[] = array( durable_job_runner_claimed_job( $batch_index ) );
}
$store->claim_batches = $single_batches;
$store->pending       = array( 'schema_version' => 1, 'state' => 'ok', 'available_at' => '2026-08-25 13:00:00', 'reason_code' => 'accepted' );
$store->pending_sequence = array_merge( array_fill( 0, 8, durable_job_runner_due_pending() ), array( $store->pending ) );
$executed = array();
$outcomes = array( 1 => 'succeeded', 2 => 'leased', 3 => 'retry_wait', 4 => 'failed', 5 => 'quarantined', 6 => 'cancelled', 7 => 'unavailable' );
$executor = static function ( array $job ) use ( &$executed, $outcomes ): array {
	$executed[] = $job['job_envelope']['job_id'];
	return durable_job_runner_outcome( $outcomes[ (int) substr( $job['job_envelope']['job_id'], 4 ) ] );
};
$registry = new Free_Library_Durable_Job_Handler_Registry( array( durable_job_runner_handler( 'source_observation' ), durable_job_runner_handler( 'blob_cleanup' ) ) );
$fallback_arm_calls = 0;
$fallback_arms_before_claim = -1;
$ensure_fallback = static function () use ( &$fallback_arm_calls, &$fallback_arms_before_claim, $store ): bool {
	++$fallback_arm_calls;
	$fallback_arms_before_claim = count( array_filter( $store->calls, static function ( array $call ): bool { return 'claim' === $call[0]; } ) );
	return true;
};
$runner   = new Free_Library_Durable_Job_Runner( $store, $executor, $registry->claimable_kinds(), static function (): float { return 1000.0; }, array( 'seconds' => 20, 'memory_bytes' => 1000000 ), $ensure_fallback, static function (): int { return 10; } );
$result   = $runner->run( array( 'schema_version' => 1 ) );
durable_job_runner_assert( 'recover_expired_leases' === $store->calls[0][0] && array( 'schema_version' => 1, 'kinds' => array( 'source_observation', 'blob_cleanup' ), 'limit' => 25 ) === $store->calls[0][1], 'A run must recover only claimable kinds first with the fixed 25-row limit.' );
durable_job_runner_assert( 1 === count( array_filter( $store->calls, static function ( array $call ): bool { return 'recover_expired_leases' === $call[0]; } ) ), 'Expired leases must be recovered once per run.' );
durable_job_runner_assert( 'earliest_pending' === $store->calls[1][0] && 'claim' === $store->calls[2][0] && 'earliest_pending' === $store->calls[15][0] && 'claim' === $store->calls[16][0] && 'earliest_pending' === $store->calls[17][0], 'Each claim must be preceded by a pending read and the run result must end with one pending read.' );
durable_job_runner_assert( array( 'source_observation', 'blob_cleanup' ) === $store->calls[2][1]['kinds'], 'A claim must list only the registry claimable kinds.' );
durable_job_runner_assert( 1 === $store->calls[2][1]['limit'] && 300 === $store->calls[2][1]['lease_seconds'] && 1 === $store->calls[2][1]['schema_version'] && 1 === preg_match( '/^[a-f0-9]{64}$/D', $store->calls[2][1]['worker_fingerprint'] ), 'Claims must use the one-job limit, 300-second lease and a SHA-256 worker fingerprint.' );
durable_job_runner_assert( $store->calls[2][1]['worker_fingerprint'] === $store->calls[4][1]['worker_fingerprint'], 'The worker fingerprint must be fixed for the run.' );
durable_job_runner_assert( 1 === $fallback_arm_calls && 0 === $fallback_arms_before_claim, 'Due work must ensure the fallback once per run before the first claim.' );
durable_job_runner_assert( array( 'job-1', 'job-2', 'job-3', 'job-4', 'job-5', 'job-6', 'job-7' ) === $executed, 'Jobs must be executed in claim order.' );
durable_job_runner_assert( array( 'schema_version' => 1, 'kinds' => array( 'source_observation', 'blob_cleanup' ) ) === $store->calls[17][1], 'The pending read must inspect exactly the claimable kinds.' );
durable_job_runner_assert( 'ok' === $result['state'] && 4 === $result['recovered'] && 7 === $result['claimed'] && 1 === $result['completed'] && 1 === $result['checkpointed'] && 1 === $result['retried'] && 1 === $result['failed'] && 1 === $result['quarantined'] && 1 === $result['cancelled'] && 1 === $result['errors'], 'Run counts must match every recovery and executor outcome.' );
durable_job_runner_assert( true === $result['work_remaining'] && '2026-08-25 13:00:00' === $result['earliest_available_at'], 'Pending work and its earliest available_at must come from the bounded read.' );

// A claim batch that returns no jobs stops the loop without a pending read
// result being invented, and an empty claimable-kinds list claims nothing.
$empty_store = new Durable_Job_Runner_Test_Store();
$empty_runner = new Free_Library_Durable_Job_Runner( $empty_store, $executor, array(), static function (): float { return 1000.0; }, array( 'seconds' => 20, 'memory_bytes' => 1000000 ), durable_job_runner_arm_ok(), static function (): int { return 10; } );
$empty_result = $empty_runner->run( array( 'schema_version' => 1 ) );
durable_job_runner_assert( array() === $empty_store->calls && 0 === $empty_result['claimed'] && false === $empty_result['work_remaining'] && null === $empty_result['earliest_available_at'], 'An empty registry must skip recovery, claim nothing and inspect no pending work.' );
durable_job_runner_assert( 'failed' === $empty_runner->run( array() )['state'] && 'invalid_request' === $empty_runner->run( array() )['reason_code'], 'Malformed run requests must fail closed.' );

// The time budget is checked before every claim, so a spent budget after the
// first job prevents claiming the second.
$time_store = new Durable_Job_Runner_Test_Store();
$time_store->queue = array( durable_job_runner_claimed_job( 6 ), durable_job_runner_claimed_job( 7 ) );
$time_store->pending_sequence = array( durable_job_runner_due_pending() );
$now = 1000.0;
$timed_executed = array();
$timed_executor = static function ( array $job ) use ( &$timed_executed, &$now ): array {
	$timed_executed[] = $job['job_envelope']['job_id'];
	$now = 1025.0;
	return durable_job_runner_outcome( 'succeeded' );
};
$time_runner = new Free_Library_Durable_Job_Runner( $time_store, $timed_executor, array( 'blob_cleanup' ), static function () use ( &$now ): float { return $now; }, array( 'seconds' => 20, 'memory_bytes' => 1000000 ), durable_job_runner_arm_ok(), static function (): int { return 10; } );
$time_result = $time_runner->run( array( 'schema_version' => 1 ) );
$time_claims = array_values( array_filter( $time_store->calls, static function ( array $call ): bool { return 'claim' === $call[0]; } ) );
durable_job_runner_assert( 1 === count( $time_claims ) && array( 'job-6' ) === $timed_executed && 1 === $time_result['claimed'] && 1 === $time_result['completed'], 'With the budget spent after the first job, the second job must not be claimed.' );

// The memory budget likewise stops the next claim between single-job claims.
$memory_store = new Durable_Job_Runner_Test_Store();
$memory_store->queue = array( durable_job_runner_claimed_job( 6 ), durable_job_runner_claimed_job( 7 ) );
$memory_store->pending_sequence = array( durable_job_runner_due_pending() );
$memory_usage = 10;
$memory_executed = array();
$memory_executor = static function ( array $job ) use ( &$memory_executed, &$memory_usage ): array {
	$memory_executed[] = $job['job_envelope']['job_id'];
	$memory_usage = 2000;
	return durable_job_runner_outcome( 'succeeded' );
};
$memory_runner = new Free_Library_Durable_Job_Runner( $memory_store, $memory_executor, array( 'blob_cleanup' ), static function (): float { return 1000.0; }, array( 'seconds' => 20, 'memory_bytes' => 1000 ), durable_job_runner_arm_ok(), static function () use ( &$memory_usage ): int { return $memory_usage; } );
$memory_result = $memory_runner->run( array( 'schema_version' => 1 ) );
$memory_claims = array_values( array_filter( $memory_store->calls, static function ( array $call ): bool { return 'claim' === $call[0]; } ) );
durable_job_runner_assert( 1 === count( $memory_claims ) && array( 'job-6' ) === $memory_executed && 1 === $memory_result['claimed'] && 1 === $memory_result['completed'], 'With the memory budget spent after the first job, the second job must not be claimed.' );
$memory_spent_store = new Durable_Job_Runner_Test_Store();
$memory_spent_runner = new Free_Library_Durable_Job_Runner( $memory_spent_store, $memory_executor, array( 'blob_cleanup' ), static function (): float { return 1000.0; }, array( 'seconds' => 20, 'memory_bytes' => 1000 ), durable_job_runner_arm_ok(), static function (): int { return 5000; } );
$memory_spent_result = $memory_spent_runner->run( array( 'schema_version' => 1 ) );
durable_job_runner_assert( 0 === $memory_spent_result['claimed'] && array() === array_filter( $memory_spent_store->calls, static function ( array $call ): bool { return 'claim' === $call[0]; } ), 'A spent memory budget must prevent the first claim.' );

// A pending read that consumes the remaining budget prevents the claim.
$pending_budget_store = new Durable_Job_Runner_Test_Store();
$pending_budget_store->pending = durable_job_runner_due_pending();
$pending_budget_store->claim_batches = array( array( durable_job_runner_claimed_job( 41 ) ) );
$pending_budget_now = 1000.0;
$pending_budget_store->after_pending = static function () use ( &$pending_budget_now ): void {
	$pending_budget_now = 1025.0;
};
$pending_budget_arm_calls = 0;
$pending_budget_executed = array();
$pending_budget_executor = static function ( array $job ) use ( &$pending_budget_executed ): array {
	$pending_budget_executed[] = $job['job_envelope']['job_id'];
	return durable_job_runner_outcome( 'succeeded' );
};
$pending_budget_runner = new Free_Library_Durable_Job_Runner( $pending_budget_store, $pending_budget_executor, array( 'blob_cleanup' ), static function () use ( &$pending_budget_now ): float { return $pending_budget_now; }, array( 'seconds' => 20, 'memory_bytes' => 1000000 ), static function () use ( &$pending_budget_arm_calls ): bool { ++$pending_budget_arm_calls; return true; }, static function (): int { return 10; } );
$pending_budget_result = $pending_budget_runner->run( array( 'schema_version' => 1 ) );
$pending_budget_claims = array_values( array_filter( $pending_budget_store->calls, static function ( array $call ): bool { return 'claim' === $call[0]; } ) );
durable_job_runner_assert( 0 === $pending_budget_result['claimed'] && array() === $pending_budget_executed && array() === $pending_budget_claims && 1 === $pending_budget_arm_calls && true === $pending_budget_result['work_remaining'], 'A pending read that spends the remaining budget must prevent the claim after the fallback arm.' );

// A store read that reports no pending work leaves nothing to claim or arm.
$idle_store = new Durable_Job_Runner_Test_Store();
$idle_arm_calls = 0;
$idle_runner = new Free_Library_Durable_Job_Runner( $idle_store, $executor, array( 'blob_cleanup' ), static function (): float { return 1000.0; }, array( 'seconds' => 20, 'memory_bytes' => 1000000 ), static function () use ( &$idle_arm_calls ): bool { ++$idle_arm_calls; return true; }, static function (): int { return 10; } );
$idle_result = $idle_runner->run( array( 'schema_version' => 1 ) );
durable_job_runner_assert( false === $idle_result['work_remaining'] && null === $idle_result['earliest_available_at'] && 0 === $idle_arm_calls && array() === array_filter( $idle_store->calls, static function ( array $call ): bool { return 'claim' === $call[0]; } ), 'An idle run must claim nothing and arm no fallback when no work is due.' );

// Pending work that is only due later stops the claim loop at that point.
$future_store = new Durable_Job_Runner_Test_Store();
$future_store->claim_batches = array( array( durable_job_runner_claimed_job( 31 ) ), array( durable_job_runner_claimed_job( 32 ) ) );
$future_store->pending_sequence = array( durable_job_runner_due_pending() );
$future_store->pending = array( 'schema_version' => 1, 'state' => 'ok', 'available_at' => '1970-01-01 00:18:20', 'reason_code' => 'accepted' );
$future_executed = array();
$future_executor = static function ( array $job ) use ( &$future_executed ): array {
	$future_executed[] = $job['job_envelope']['job_id'];
	return durable_job_runner_outcome( 'succeeded' );
};
$future_arm_calls = 0;
$future_runner = new Free_Library_Durable_Job_Runner( $future_store, $future_executor, array( 'blob_cleanup' ), static function (): float { return 1000.0; }, array( 'seconds' => 20, 'memory_bytes' => 1000000 ), static function () use ( &$future_arm_calls ): bool { ++$future_arm_calls; return true; }, static function (): int { return 10; } );
$future_result = $future_runner->run( array( 'schema_version' => 1 ) );
durable_job_runner_assert( array( 'job-31' ) === $future_executed && 1 === $future_result['claimed'] && 1 === $future_result['completed'] && 1 === $future_arm_calls && true === $future_result['work_remaining'] && '1970-01-01 00:18:20' === $future_result['earliest_available_at'], 'The loop must stop claiming when the earliest pending work is not yet due and report that earliest time.' );

// A checkpoint step continues the same job with the returned envelope and
// lease token, so a two-step job with max_attempts 1 completes in one run.
$checkpoint_store = new Durable_Job_Runner_Test_Store();
$checkpoint_store->claim_batches = array( array( durable_job_runner_claimed_job( 11 ) ) );
$checkpoint_store->pending_sequence = array( durable_job_runner_due_pending() );
$step_one_envelope = array(
	'job_id'              => 'job-11',
	'state'               => 'leased',
	'revision'            => 2,
	'attempt'             => 1,
	'max_attempts'        => 1,
	'checkpoint_revision' => 1,
	'lease_expires_at'    => '9999-12-31 23:59:59',
	'available_at'        => '2026-08-25 12:00:00',
);
$checkpoint_calls = array();
$checkpoint_executor = static function ( array $job ) use ( &$checkpoint_calls, $step_one_envelope ): array {
	$checkpoint_calls[] = $job;
	if ( 1 === count( $checkpoint_calls ) ) {
		return array(
			'schema_version' => 1,
			'state'          => 'ok',
			'job_envelope'   => $step_one_envelope,
			'reason_code'    => 'accepted',
		);
	}
	return array(
		'schema_version' => 1,
		'state'          => 'ok',
		'job_envelope'   => array(
			'job_id' => 'job-11',
			'state'  => 'succeeded',
		),
		'reason_code'    => 'accepted',
	);
};
$checkpoint_runner = new Free_Library_Durable_Job_Runner( $checkpoint_store, $checkpoint_executor, array( 'blob_cleanup' ), static function (): float { return 1000.0; }, array( 'seconds' => 20, 'memory_bytes' => 1000000 ), durable_job_runner_arm_ok(), static function (): int { return 10; } );
$checkpoint_result = $checkpoint_runner->run( array( 'schema_version' => 1 ) );
durable_job_runner_assert( 2 === count( $checkpoint_calls ) && $step_one_envelope === $checkpoint_calls[1]['job_envelope'] && $checkpoint_calls[0]['lease_token'] === $checkpoint_calls[1]['lease_token'] && 1 === $checkpoint_calls[1]['schema_version'], 'A checkpointed job must continue with the returned envelope and the same lease token.' );
durable_job_runner_assert( 'ok' === $checkpoint_result['state'] && 1 === $checkpoint_result['claimed'] && 1 === $checkpoint_result['checkpointed'] && 1 === $checkpoint_result['completed'] && 0 === $checkpoint_result['yielded'] && false === $checkpoint_result['work_remaining'] && array() === array_filter( $checkpoint_store->calls, static function ( array $call ): bool { return 'retry' === $call[0]; } ), 'A two-step job with max_attempts 1 must complete in one run without a retry release.' );

// A job still checkpointed when the run budget ends is released to retry_wait
// with a one-second delay, counted as yielded and reported as work remaining.
$yield_store = new Durable_Job_Runner_Test_Store();
$yield_store->claim_batches = array( array( durable_job_runner_claimed_job( 12 ) ) );
$yield_store->pending_sequence = array( durable_job_runner_due_pending() );
$yield_store->retry_result = array(
	'schema_version' => 1,
	'state'          => 'ok',
	'job_envelope'   => array(
		'state'        => 'retry_wait',
		'available_at' => '2026-08-25 12:00:02',
	),
	'reason_code'    => 'accepted',
);
$yield_envelope = array(
	'job_id'              => 'job-12',
	'state'               => 'leased',
	'revision'            => 2,
	'attempt'             => 1,
	'max_attempts'        => 2,
	'checkpoint_revision' => 1,
	'lease_expires_at'    => '9999-12-31 23:59:59',
	'available_at'        => '2026-08-25 12:00:00',
);
$yield_now = 1000.0;
$yield_executor_calls = 0;
$yield_executor = static function ( array $job ) use ( &$yield_now, &$yield_executor_calls, $yield_envelope ): array {
	++$yield_executor_calls;
	$yield_now = 1025.0;
	return array(
		'schema_version' => 1,
		'state'          => 'ok',
		'job_envelope'   => $yield_envelope,
		'reason_code'    => 'accepted',
	);
};
$yield_runner = new Free_Library_Durable_Job_Runner( $yield_store, $yield_executor, array( 'blob_cleanup' ), static function () use ( &$yield_now ): float { return $yield_now; }, array( 'seconds' => 20, 'memory_bytes' => 1000000 ), durable_job_runner_arm_ok(), static function (): int { return 10; } );
$yield_result = $yield_runner->run( array( 'schema_version' => 1 ) );
$yield_retries = array_values( array_filter( $yield_store->calls, static function ( array $call ): bool { return 'retry' === $call[0]; } ) );
durable_job_runner_assert( 1 === $yield_executor_calls && 1 === count( $yield_retries ), 'A budget-exhausted checkpoint must release once without another executor step.' );
durable_job_runner_assert( array(
	'schema_version'      => 1,
	'job_id'              => 'job-12',
	'lease_token'         => str_repeat( 'a', 64 ),
	'expected_revision'   => 2,
	'checkpoint_revision' => 1,
) === $yield_retries[0][1] && array(
	'schema_version'    => 1,
	'reason_code'       => 'transient_failure',
	'delay_seconds'     => 1,
	'expected_attempt'  => 1,
	'error_fingerprint' => hash( 'sha256', 'free_library_durable_job_runner:checkpoint_yield:v1' ),
) === $yield_retries[0][2], 'The checkpoint yield must use the exact job reference and one-second retry instruction.' );
durable_job_runner_assert( 'ok' === $yield_result['state'] && 1 === $yield_result['claimed'] && 1 === $yield_result['checkpointed'] && 1 === $yield_result['yielded'] && 0 === $yield_result['errors'] && true === $yield_result['work_remaining'] && '2026-08-25 12:00:02' === $yield_result['earliest_available_at'], 'A yielded checkpoint must be counted and reported as remaining work.' );

// A checkpoint on the final permitted attempt continues past the budget while
// the lease is active rather than yielding into an unreclaimable failure.
$final_store = new Durable_Job_Runner_Test_Store();
$final_store->claim_batches = array( array( durable_job_runner_claimed_job( 14 ) ) );
$final_store->pending_sequence = array( durable_job_runner_due_pending() );
$final_envelope = array(
	'job_id'              => 'job-14',
	'state'               => 'leased',
	'revision'            => 2,
	'attempt'             => 1,
	'max_attempts'        => 1,
	'checkpoint_revision' => 1,
	'lease_expires_at'    => '9999-12-31 23:59:59',
	'available_at'        => '2026-08-25 12:00:00',
);
$final_now = 1000.0;
$final_calls = array();
$final_executor = static function ( array $job ) use ( &$final_now, &$final_calls, $final_envelope ): array {
	$final_calls[] = $job;
	if ( 1 === count( $final_calls ) ) {
		$final_now = 1025.0;
		return array( 'schema_version' => 1, 'state' => 'ok', 'job_envelope' => $final_envelope, 'reason_code' => 'accepted' );
	}
	return array( 'schema_version' => 1, 'state' => 'ok', 'job_envelope' => array( 'job_id' => 'job-14', 'state' => 'succeeded' ), 'reason_code' => 'accepted' );
};
$final_runner = new Free_Library_Durable_Job_Runner( $final_store, $final_executor, array( 'blob_cleanup' ), static function () use ( &$final_now ): float { return $final_now; }, array( 'seconds' => 20, 'memory_bytes' => 1000000 ), durable_job_runner_arm_ok(), static function (): int { return 10; } );
$final_result = $final_runner->run( array( 'schema_version' => 1 ) );
durable_job_runner_assert( 2 === count( $final_calls ) && $final_envelope === $final_calls[1]['job_envelope'] && 'ok' === $final_result['state'] && 1 === $final_result['claimed'] && 1 === $final_result['checkpointed'] && 1 === $final_result['completed'] && 0 === $final_result['yielded'] && 0 === $final_result['errors'] && array() === array_filter( $final_store->calls, static function ( array $call ): bool { return 'retry' === $call[0]; } ), 'A budget-exhausted checkpoint on the final attempt must continue and complete without calling retry.' );

// A full recovery batch and a still-leased job both count as remaining work.
$recovery_full_store = new Durable_Job_Runner_Test_Store();
$recovery_full_store->recovery = array( 'schema_version' => 1, 'state' => 'ok', 'retried' => 20, 'cancelled' => 3, 'failed' => 2, 'reason_code' => 'accepted' );
$recovery_full_runner = new Free_Library_Durable_Job_Runner( $recovery_full_store, $executor, array( 'blob_cleanup' ), static function (): float { return 1000.0; }, array( 'seconds' => 20, 'memory_bytes' => 1000000 ), durable_job_runner_arm_ok(), static function (): int { return 10; } );
$recovery_full_result = $recovery_full_runner->run( array( 'schema_version' => 1 ) );
durable_job_runner_assert( 25 === $recovery_full_result['recovered'] && true === $recovery_full_result['work_remaining'] && gmdate( 'Y-m-d H:i:s', 1000 ) === $recovery_full_result['earliest_available_at'], 'A full 25-row recovery batch must report remaining work even when the pending read is empty.' );
$leased_pending_store = new Durable_Job_Runner_Test_Store();
$leased_pending_store->pending = array( 'schema_version' => 1, 'state' => 'ok', 'available_at' => '2026-08-25 12:10:00', 'reason_code' => 'accepted' );
$leased_pending_runner = new Free_Library_Durable_Job_Runner( $leased_pending_store, $executor, array( 'blob_cleanup' ), static function (): float { return 1000.0; }, array( 'seconds' => 20, 'memory_bytes' => 1000000 ), durable_job_runner_arm_ok(), static function (): int { return 10; } );
$leased_pending_result = $leased_pending_runner->run( array( 'schema_version' => 1 ) );
durable_job_runner_assert( true === $leased_pending_result['work_remaining'] && '2026-08-25 12:10:00' === $leased_pending_result['earliest_available_at'], 'A still-leased job returned by the pending read must report remaining work at its lease expiry.' );

// An unavailable or malformed pending read is a failed run with its counts,
// not an empty queue.
$failed_pending_store = new Durable_Job_Runner_Test_Store();
$failed_pending_store->claim_batches = array( array( durable_job_runner_claimed_job( 13 ) ) );
$failed_pending_store->recovery = array( 'schema_version' => 1, 'state' => 'ok', 'retried' => 2, 'cancelled' => 0, 'failed' => 0, 'reason_code' => 'accepted' );
$failed_pending_store->pending = array( 'schema_version' => 1, 'state' => 'unavailable', 'available_at' => null, 'reason_code' => 'transient_failure' );
$failed_pending_store->pending_sequence = array( durable_job_runner_due_pending(), $failed_pending_store->pending );
$failed_pending_executor = static function ( array $job ) use ( $outcomes ): array {
	return durable_job_runner_outcome( 'succeeded' );
};
$failed_pending_arm_calls = 0;
$failed_pending_runner = new Free_Library_Durable_Job_Runner( $failed_pending_store, $failed_pending_executor, array( 'blob_cleanup' ), static function (): float { return 1000.0; }, array( 'seconds' => 20, 'memory_bytes' => 1000000 ), static function () use ( &$failed_pending_arm_calls ): bool { ++$failed_pending_arm_calls; return true; }, static function (): int { return 10; } );
$failed_pending_result = $failed_pending_runner->run( array( 'schema_version' => 1 ) );
durable_job_runner_assert( 'unavailable' === $failed_pending_result['state'] && 'transient_failure' === $failed_pending_result['reason_code'] && 2 === $failed_pending_result['recovered'] && 1 === $failed_pending_result['claimed'] && 1 === $failed_pending_result['completed'] && false === $failed_pending_result['work_remaining'] && 1 === $failed_pending_arm_calls, 'An unavailable pending read must return state unavailable with the accumulated run counts.' );
$malformed_pending_store = new Durable_Job_Runner_Test_Store();
$malformed_pending_store->pending = array( 'schema_version' => 1, 'state' => 'ok', 'available_at' => null, 'reason_code' => 'accepted' );
$malformed_pending_runner = new Free_Library_Durable_Job_Runner( $malformed_pending_store, $executor, array( 'blob_cleanup' ), static function (): float { return 1000.0; }, array( 'seconds' => 20, 'memory_bytes' => 1000000 ), durable_job_runner_arm_ok(), static function (): int { return 10; } );
$malformed_pending_result = $malformed_pending_runner->run( array( 'schema_version' => 1 ) );
durable_job_runner_assert( 'unavailable' === $malformed_pending_result['state'] && 'transient_failure' === $malformed_pending_result['reason_code'], 'A malformed pending answer must return state unavailable rather than an empty queue.' );
$throwing_pending_store = new Durable_Job_Runner_Test_Store();
$throwing_pending_store->throw_on_pending = true;
$throwing_pending_runner = new Free_Library_Durable_Job_Runner( $throwing_pending_store, $executor, array( 'blob_cleanup' ), static function (): float { return 1000.0; }, array( 'seconds' => 20, 'memory_bytes' => 1000000 ), durable_job_runner_arm_ok(), static function (): int { return 10; } );
$throwing_pending_result = $throwing_pending_runner->run( array( 'schema_version' => 1 ) );
durable_job_runner_assert( 'unavailable' === $throwing_pending_result['state'] && 'transient_failure' === $throwing_pending_result['reason_code'], 'A throwing pending read must return state unavailable.' );

// A failed fallback arming claims nothing and reports scheduling_failed with the counts so far.
$arming_store = new Durable_Job_Runner_Test_Store();
$arming_store->recovery = array( 'schema_version' => 1, 'state' => 'ok', 'retried' => 2, 'cancelled' => 1, 'failed' => 1, 'reason_code' => 'accepted' );
$arming_store->pending = durable_job_runner_due_pending();
$arming_calls = 0;
$arming_runner = new Free_Library_Durable_Job_Runner( $arming_store, $executor, array( 'blob_cleanup' ), static function (): float { return 1000.0; }, array( 'seconds' => 20, 'memory_bytes' => 1000000 ), static function () use ( &$arming_calls ): bool { ++$arming_calls; return false; }, static function (): int { return 10; } );
$arming_result = $arming_runner->run( array( 'schema_version' => 1 ) );
durable_job_runner_assert( 'unavailable' === $arming_result['state'] && 'scheduling_failed' === $arming_result['reason_code'] && 4 === $arming_result['recovered'] && 0 === $arming_result['claimed'] && 0 === $arming_result['completed'] && false === $arming_result['work_remaining'] && 1 === $arming_calls && array() === array_filter( $arming_store->calls, static function ( array $call ): bool { return 'claim' === $call[0]; } ), 'A failed fallback arming must claim nothing and report scheduling_failed with the counts so far.' );

// A failed claim fails the run with its accumulated counts instead of looking empty.
$failed_claim_store = new Durable_Job_Runner_Test_Store();
$failed_claim_store->recovery = array( 'schema_version' => 1, 'state' => 'ok', 'retried' => 1, 'cancelled' => 0, 'failed' => 0, 'reason_code' => 'accepted' );
$failed_claim_store->pending = durable_job_runner_due_pending();
$failed_claim_store->claim_batches = array( array( durable_job_runner_claimed_job( 21 ) ) );
$failed_claim_executor = static function ( array $job ) use ( $failed_claim_store ): array {
	$failed_claim_store->claim_unavailable = true;
	return durable_job_runner_outcome( 'succeeded' );
};
$failed_claim_runner = new Free_Library_Durable_Job_Runner( $failed_claim_store, $failed_claim_executor, array( 'blob_cleanup' ), static function (): float { return 1000.0; }, array( 'seconds' => 20, 'memory_bytes' => 1000000 ), durable_job_runner_arm_ok(), static function (): int { return 10; } );
$failed_claim_result = $failed_claim_runner->run( array( 'schema_version' => 1 ) );
$failed_claim_calls = array_values( array_filter( $failed_claim_store->calls, static function ( array $call ): bool { return 'claim' === $call[0]; } ) );
durable_job_runner_assert( 'unavailable' === $failed_claim_result['state'] && 'transient_failure' === $failed_claim_result['reason_code'] && 1 === $failed_claim_result['recovered'] && 1 === $failed_claim_result['claimed'] && 1 === $failed_claim_result['completed'] && 0 === $failed_claim_result['errors'] && false === $failed_claim_result['work_remaining'] && 2 === count( $failed_claim_calls ), 'A failed claim must fail the run with the accumulated counts rather than look like an empty queue.' );

// Wake schedules once while no event is pending, calls spawn_cron and refuses
// to do either when the source schema is not ready.
$GLOBALS['durable_job_runner_wake_schedules'] = array();
$GLOBALS['durable_job_runner_wake_unschedules'] = array();
$GLOBALS['durable_job_runner_wake_spawns']    = 0;
$GLOBALS['durable_job_runner_wake_events']    = array();
Free_Library_Source_Boundary_Migration::$report = durable_job_runner_ready_report();
durable_job_runner_assert( true === Free_Library_Durable_Job_Runner::wake(), 'A ready-schema wake must run.' );
durable_job_runner_assert( 1 === count( $GLOBALS['durable_job_runner_wake_schedules'] ) && Free_Library_Durable_Job_Runner::CRON_HOOK === $GLOBALS['durable_job_runner_wake_schedules'][0][1] && $GLOBALS['durable_job_runner_wake_schedules'][0][0] <= time(), 'Wake must schedule one immediate single event on the runner hook.' );
durable_job_runner_assert( 1 === $GLOBALS['durable_job_runner_wake_spawns'], 'Wake must call spawn_cron once when WP-Cron is not disabled.' );
durable_job_runner_assert( true === Free_Library_Durable_Job_Runner::wake() && 1 === count( $GLOBALS['durable_job_runner_wake_schedules'] ) && 2 === $GLOBALS['durable_job_runner_wake_spawns'], 'Wake must not schedule a second event while one is pending at or before now.' );
$GLOBALS['durable_job_runner_wake_schedules'] = array();
$GLOBALS['durable_job_runner_wake_unschedules'] = array();
$GLOBALS['durable_job_runner_wake_spawns']    = 0;
$GLOBALS['durable_job_runner_wake_events']    = array();
$future_pending = time() + 3600;
$GLOBALS['durable_job_runner_wake_events'][ Free_Library_Durable_Job_Runner::CRON_HOOK ] = $future_pending;
durable_job_runner_assert( true === Free_Library_Durable_Job_Runner::wake() && 1 === count( $GLOBALS['durable_job_runner_wake_schedules'] ) && 1 === count( $GLOBALS['durable_job_runner_wake_unschedules'] ) && array( $future_pending, Free_Library_Durable_Job_Runner::CRON_HOOK ) === $GLOBALS['durable_job_runner_wake_unschedules'][0] && $GLOBALS['durable_job_runner_wake_schedules'][0][0] <= time() && 1 === count( $GLOBALS['durable_job_runner_wake_events'] ) && $GLOBALS['durable_job_runner_wake_events'][ Free_Library_Durable_Job_Runner::CRON_HOOK ] <= time(), 'A wake must move a later pending event forward to now and leave one immediate event.' );
$GLOBALS['durable_job_runner_wake_schedules'] = array();
$GLOBALS['durable_job_runner_wake_unschedules'] = array();
$GLOBALS['durable_job_runner_wake_spawns']    = 0;
$GLOBALS['durable_job_runner_wake_events']    = array();
$GLOBALS['durable_job_runner_wake_fail_schedules'] = 1;
$failed_pending = time() + 3600;
$GLOBALS['durable_job_runner_wake_events'][ Free_Library_Durable_Job_Runner::CRON_HOOK ] = $failed_pending;
durable_job_runner_assert( false === Free_Library_Durable_Job_Runner::wake() && 2 === count( $GLOBALS['durable_job_runner_wake_schedules'] ) && $failed_pending === $GLOBALS['durable_job_runner_wake_schedules'][1][0] && $failed_pending === $GLOBALS['durable_job_runner_wake_events'][ Free_Library_Durable_Job_Runner::CRON_HOOK ] && 1 === count( $GLOBALS['durable_job_runner_wake_unschedules'] ) && 0 === $GLOBALS['durable_job_runner_wake_spawns'], 'A failed wake replacement must restore the old event timestamp and return false.' );
$GLOBALS['durable_job_runner_wake_schedules'] = array();
$GLOBALS['durable_job_runner_wake_unschedules'] = array();
$GLOBALS['durable_job_runner_wake_spawns']    = 0;
$GLOBALS['durable_job_runner_wake_events']    = array();
$GLOBALS['durable_job_runner_wake_fail_schedules'] = 2;
$GLOBALS['durable_job_runner_wake_events'][ Free_Library_Durable_Job_Runner::CRON_HOOK ] = $failed_pending;
durable_job_runner_assert( false === Free_Library_Durable_Job_Runner::wake() && 2 === count( $GLOBALS['durable_job_runner_wake_schedules'] ) && array() === $GLOBALS['durable_job_runner_wake_events'] && 0 === $GLOBALS['durable_job_runner_wake_spawns'], 'A failed wake replacement and failed restore must return false with no event pending.' );
$GLOBALS['durable_job_runner_wake_fail_schedules'] = 0;
$GLOBALS['durable_job_runner_wake_schedules'] = array();
$GLOBALS['durable_job_runner_wake_unschedules'] = array();
$GLOBALS['durable_job_runner_wake_spawns']    = 0;
$GLOBALS['durable_job_runner_wake_events']    = array();
$GLOBALS['durable_job_runner_wake_events'][ Free_Library_Durable_Job_Runner::CRON_HOOK ] = time() - 60;
durable_job_runner_assert( true === Free_Library_Durable_Job_Runner::wake() && array() === $GLOBALS['durable_job_runner_wake_schedules'] && array() === $GLOBALS['durable_job_runner_wake_unschedules'] && 1 === $GLOBALS['durable_job_runner_wake_spawns'], 'A pending event at or before the wanted time must be left in place.' );
$GLOBALS['durable_job_runner_wake_schedules'] = array();
$GLOBALS['durable_job_runner_wake_unschedules'] = array();
$GLOBALS['durable_job_runner_wake_spawns']    = 0;
$GLOBALS['durable_job_runner_wake_events']    = array();
$not_ready_report = durable_job_runner_ready_report();
$not_ready_report['status'] = 'not_ready';
$not_ready_report['verified'] = false;
Free_Library_Source_Boundary_Migration::$report = $not_ready_report;
durable_job_runner_assert( false === Free_Library_Durable_Job_Runner::wake() && array() === $GLOBALS['durable_job_runner_wake_schedules'] && 0 === $GLOBALS['durable_job_runner_wake_spawns'], 'Wake must do nothing when the source schema is not verified at version 12.' );
durable_job_runner_assert( ! Free_Library_Durable_Job_Runner::schema_report_ready( array( 'verified' => true ) ), 'A partial schema report must not count as ready.' );

Free_Library_Source_Boundary_Migration::$report = durable_job_runner_ready_report();
define( 'DISABLE_WP_CRON', true );
$GLOBALS['durable_job_runner_wake_schedules'] = array();
$GLOBALS['durable_job_runner_wake_unschedules'] = array();
$GLOBALS['durable_job_runner_wake_spawns']    = 0;
$GLOBALS['durable_job_runner_wake_events']    = array();
durable_job_runner_assert( true === Free_Library_Durable_Job_Runner::wake() && 1 === count( $GLOBALS['durable_job_runner_wake_schedules'] ) && 0 === $GLOBALS['durable_job_runner_wake_spawns'], 'With DISABLE_WP_CRON true, wake must still schedule the event but skip spawn_cron.' );

fwrite( STDOUT, "durable job runner tests passed\n" );

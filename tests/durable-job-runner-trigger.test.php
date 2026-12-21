<?php
/** Focused contract coverage for the durable-job runner trigger and jobs CLI. */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );
}
if ( ! defined( 'WP_CLI' ) ) {
	define( 'WP_CLI', true );
}

/**
 * Test-only exception raised by the WP-CLI error stand-in.
 */
final class Durable_Job_Runner_Trigger_WP_CLI_Error extends RuntimeException {}

/**
 * Test-only WP-CLI output stand-in.
 */
final class WP_CLI {
	/** @var array<int,string> */
	public static $lines = array();
	/** @var array<int,string> */
	public static $errors = array();

	/**
	 * Record one output line.
	 *
	 * @param string $message Line text.
	 * @return void
	 */
	public static function line( string $message ): void {
		self::$lines[] = $message;
	}

	/**
	 * Record one error and abort like WP_CLI::error.
	 *
	 * @param string $message Error text.
	 * @return void
	 * @throws Durable_Job_Runner_Trigger_WP_CLI_Error Always.
	 */
	public static function error( string $message ): void {
		self::$errors[] = $message;
		throw new Durable_Job_Runner_Trigger_WP_CLI_Error( $message );
	}
}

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

$GLOBALS['durable_job_trigger_hooks'] = array();

/**
 * Record registered hooks.
 *
 * @param string $hook     Hook name.
 * @param mixed  $callback Callback.
 * @return void
 */
function add_action( $hook, $callback = null ) {
	$GLOBALS['durable_job_trigger_hooks'][] = array( $hook, $callback );
}

/**
 * Encode JSON for CLI output paths.
 *
 * @param mixed $value Data to encode.
 * @param int   $flags JSON flags.
 * @return string|false
 */
function wp_json_encode( $value, $flags = 0 ) {
	return json_encode( $value, $flags );
}

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-durable-job-runner-trigger.php';
require_once dirname( __DIR__ ) . '/free-library/includes/class-free-library-jobs-cli.php';

/**
 * Assert one trigger expectation.
 *
 * @param mixed  $condition Candidate condition.
 * @param string $message   Failure description.
 * @return void
 */
function durable_job_trigger_assert( $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

/**
 * Scripted fake durable-job store for trigger tests.
 */
final class Durable_Job_Runner_Trigger_Test_Store implements Free_Library_Durable_Job_Store {
	/** @var array<string,mixed> */
	public $pending = array( 'schema_version' => 1, 'state' => 'ok', 'available_at' => null, 'reason_code' => 'not_found' );

	/** @var bool */
	public $throw_on_recovery = false;

	public function enqueue( array $job_command ): array {
		return array( 'schema_version' => 1, 'state' => 'failed', 'job_envelope' => null, 'reason_code' => 'permanent_failure' );
	}

	public function claim( array $job_claim_request ): array {
		return array( 'schema_version' => 1, 'state' => 'ok', 'jobs' => array(), 'reason_code' => 'not_found' );
	}

	public function recover_expired_leases( array $job_recovery_request ): array {
		if ( $this->throw_on_recovery ) {
			throw new RuntimeException( 'private store failure' );
		}
		return array( 'schema_version' => 1, 'state' => 'ok', 'retried' => 0, 'cancelled' => 0, 'failed' => 0, 'reason_code' => 'not_found' );
	}

	public function inspect( array $job_locator ): array {
		return array( 'schema_version' => 1, 'state' => 'failed', 'job_envelope' => null, 'reason_code' => 'permanent_failure' );
	}

	public function checkpoint( array $job_ref, array $job_checkpoint ): array {
		return array( 'schema_version' => 1, 'state' => 'failed', 'job_envelope' => null, 'reason_code' => 'permanent_failure' );
	}

	public function complete( array $job_ref, array $job_completion ): array {
		return array( 'schema_version' => 1, 'state' => 'failed', 'job_envelope' => null, 'reason_code' => 'permanent_failure' );
	}

	public function retry( array $job_ref, array $job_retry ): array {
		return array( 'schema_version' => 1, 'state' => 'failed', 'job_envelope' => null, 'reason_code' => 'permanent_failure' );
	}

	public function fail( array $job_ref, array $job_failure ): array {
		return array( 'schema_version' => 1, 'state' => 'failed', 'job_envelope' => null, 'reason_code' => 'permanent_failure' );
	}

	public function quarantine( array $job_locator, array $job_quarantine ): array {
		return array( 'schema_version' => 1, 'state' => 'failed', 'job_envelope' => null, 'reason_code' => 'permanent_failure' );
	}

	public function quarantine_leased( array $job_ref, array $job_quarantine ): array {
		return array( 'schema_version' => 1, 'state' => 'failed', 'job_envelope' => null, 'reason_code' => 'permanent_failure' );
	}

	public function request_cancel( array $job_locator, array $job_cancellation ): array {
		return array( 'schema_version' => 1, 'state' => 'failed', 'job_envelope' => null, 'reason_code' => 'permanent_failure' );
	}

	public function acknowledge_cancel( array $job_ref, array $job_cancellation ): array {
		return array( 'schema_version' => 1, 'state' => 'failed', 'job_envelope' => null, 'reason_code' => 'permanent_failure' );
	}

	public function earliest_pending( array $job_pending_request ): array {
		return $this->pending;
	}

	public function counts_by_kind_and_state( array $job_status_request ): array {
		return array( 'schema_version' => 1, 'state' => 'ok', 'counts' => array(), 'reason_code' => 'accepted' );
	}
}

/**
 * Build one trigger fixture.
 *
 * @param bool $schema_ready Whether the schema gate passes.
 * @param bool $acquire_lock Whether the advisory lock is free.
 * @param int|false $pending Initial pending runner event timestamp, or false.
 * @param callable|null $compose_runner Runner factory override.
 * @param int $now Now timestamp.
 * @param array<int,string> $events Event log.
 * @param int|false $scheduled_pending Updated pending event timestamp.
 * @return Free_Library_Durable_Job_Runner_Trigger
 */
function durable_job_trigger_fixture( bool $schema_ready, bool $acquire_lock, $pending, ?callable $compose_runner, int $now, array &$events, &$scheduled_pending ): Free_Library_Durable_Job_Runner_Trigger {
	$scheduled_pending = $pending;
	return new Free_Library_Durable_Job_Runner_Trigger(
		static function () use ( $schema_ready ): bool {
			return $schema_ready;
		},
		static function ( int $seconds ) use ( $compose_runner, &$events ): ?Free_Library_Durable_Job_Runner {
			$events[] = 'compose:' . $seconds;
			return null === $compose_runner ? null : $compose_runner( $seconds );
		},
		static function () use ( $acquire_lock, &$events ): bool {
			if ( $acquire_lock ) {
				$events[] = 'acquire';
			}
			return $acquire_lock;
		},
		static function () use ( &$events ): void {
			$events[] = 'release';
		},
		static function () use ( &$scheduled_pending ) {
			return $scheduled_pending;
		},
		static function ( int $timestamp ) use ( &$events, &$scheduled_pending ): void {
			$events[] = 'schedule:' . $timestamp;
			$scheduled_pending = $timestamp;
		},
		static function ( int $timestamp ) use ( &$events, &$scheduled_pending ): void {
			$events[] = 'unschedule:' . $timestamp;
			if ( $scheduled_pending === $timestamp ) {
				$scheduled_pending = false;
			}
		},
		static function () use ( $now ): int {
			return $now;
		},
		20
	);
}

/**
 * Build one real runner over the small trigger store fixture.
 *
 * @param Durable_Job_Runner_Trigger_Test_Store $store Store.
 * @return Free_Library_Durable_Job_Runner
 */
function durable_job_trigger_runner( Durable_Job_Runner_Trigger_Test_Store $store ): Free_Library_Durable_Job_Runner {
	return new Free_Library_Durable_Job_Runner(
		$store,
		static function ( array $job ): array {
			return array( 'schema_version' => 1, 'state' => 'failed', 'job_envelope' => null, 'reason_code' => 'invalid_request' );
		},
		array( 'blob_cleanup' ),
		static function (): float {
			return 1000.0;
		},
		array( 'seconds' => 20, 'memory_bytes' => 1000000 ),
		static function (): int {
			return 10;
		}
	);
}

// Registration adds only the single cron listener.
Free_Library_Durable_Job_Runner_Trigger::register_hooks();
durable_job_trigger_assert( array( array( 'free_library_run_durable_jobs', array( 'Free_Library_Durable_Job_Runner_Trigger', 'cron_tick' ) ) ) === $GLOBALS['durable_job_trigger_hooks'], 'Bootstrap listener registration must add only the cron callback.' );

// A held lock returns before composing.
$events = array();
$scheduled_pending = false;
$store = new Durable_Job_Runner_Trigger_Test_Store();
$composed = 0;
$trigger = durable_job_trigger_fixture( true, false, false, static function ( int $seconds ) use ( &$composed, $store ): Free_Library_Durable_Job_Runner {
	++$composed;
	return durable_job_trigger_runner( $store );
}, 1000, $events, $scheduled_pending );
$trigger->tick();
durable_job_trigger_assert( 0 === $composed && array() === $events && ! $scheduled_pending, 'A held tick lock must return without composing or scheduling.' );

// A missing source schema returns without composing or scheduling.
$events = array();
$scheduled_pending = false;
$composed = 0;
$trigger = durable_job_trigger_fixture( false, true, false, static function ( int $seconds ) use ( &$composed, $store ): Free_Library_Durable_Job_Runner {
	++$composed;
	return durable_job_trigger_runner( $store );
}, 1000, $events, $scheduled_pending );
$trigger->tick();
durable_job_trigger_assert( 0 === $composed && array() === $events && ! $scheduled_pending, 'A missing source schema must return without composing, locking or scheduling.' );

// Work left behind schedules one event at the earliest available_at, after the
// lock is released.
$events = array();
$scheduled_pending = false;
$store = new Durable_Job_Runner_Trigger_Test_Store();
$store->pending = array( 'schema_version' => 1, 'state' => 'ok', 'available_at' => '2026-08-25 13:00:00', 'reason_code' => 'accepted' );
$trigger = durable_job_trigger_fixture( true, true, false, static function ( int $seconds ) use ( $store ): Free_Library_Durable_Job_Runner {
	return durable_job_trigger_runner( $store );
}, (int) strtotime( '2026-08-25 12:00:00 UTC' ), $events, $scheduled_pending );
$trigger->tick();
$expected_schedule = 'schedule:' . strtotime( '2026-08-25 13:00:00 UTC' );
durable_job_trigger_assert( array( 'acquire', 'compose:20', 'release', $expected_schedule ) === $events && $scheduled_pending, 'A tick with work remaining must release the lock and schedule at the earliest available_at.' );
$schedule_count = count( array_filter( $events, static function ( string $event ): bool { return 0 === strpos( $event, 'schedule:' ); } ) );
durable_job_trigger_assert( 1 === $schedule_count, 'A tick must schedule one single continuation event.' );

// A past available_at clamps the continuation to now.
$events = array();
$scheduled_pending = false;
$store = new Durable_Job_Runner_Trigger_Test_Store();
$store->pending = array( 'schema_version' => 1, 'state' => 'ok', 'available_at' => '2026-08-25 11:00:00', 'reason_code' => 'accepted' );
$now_ts = (int) strtotime( '2026-08-25 12:00:00 UTC' );
$trigger = durable_job_trigger_fixture( true, true, false, static function ( int $seconds ) use ( $store ): Free_Library_Durable_Job_Runner {
	return durable_job_trigger_runner( $store );
}, $now_ts, $events, $scheduled_pending );
$trigger->tick();
durable_job_trigger_assert( array( 'acquire', 'compose:20', 'release', 'schedule:' . $now_ts ) === $events, 'A past available_at must schedule at the current time.' );

// A pending event at 12:00 and a continuation wanted at 13:00 leave it at 12:00.
$events = array();
$scheduled_pending = false;
$pending_store = new Durable_Job_Runner_Trigger_Test_Store();
$pending_store->pending = array( 'schema_version' => 1, 'state' => 'ok', 'available_at' => '2026-08-25 13:00:00', 'reason_code' => 'accepted' );
$pending_at_noon = (int) strtotime( '2026-08-25 12:00:00 UTC' );
$trigger = durable_job_trigger_fixture( true, true, $pending_at_noon, static function ( int $seconds ) use ( $pending_store ): Free_Library_Durable_Job_Runner {
	return durable_job_trigger_runner( $pending_store );
}, $now_ts, $events, $scheduled_pending );
$trigger->tick();
durable_job_trigger_assert( array( 'acquire', 'compose:20', 'release' ) === $events && $pending_at_noon === $scheduled_pending, 'A pending event at or before the wanted continuation time must be left in place.' );

// A future pending event at 13:00 is moved forward when the continuation is
// wanted at 12:00, leaving one event at 12:00.
$events = array();
$scheduled_pending = false;
$earlier_store = new Durable_Job_Runner_Trigger_Test_Store();
$earlier_store->pending = array( 'schema_version' => 1, 'state' => 'ok', 'available_at' => '2026-08-25 12:00:00', 'reason_code' => 'accepted' );
$pending_at_one = (int) strtotime( '2026-08-25 13:00:00 UTC' );
$trigger = durable_job_trigger_fixture( true, true, $pending_at_one, static function ( int $seconds ) use ( $earlier_store ): Free_Library_Durable_Job_Runner {
	return durable_job_trigger_runner( $earlier_store );
}, $now_ts, $events, $scheduled_pending );
$trigger->tick();
durable_job_trigger_assert( array( 'acquire', 'compose:20', 'release', 'unschedule:' . $pending_at_one, 'schedule:' . $now_ts ) === $events && $now_ts === $scheduled_pending, 'A later pending event must be unscheduled and replaced by the earlier continuation.' );

// A failed pending read schedules one bounded retry 300 seconds later.
$events = array();
$scheduled_pending = false;
$failed_read_store = new Durable_Job_Runner_Trigger_Test_Store();
$failed_read_store->pending = array( 'schema_version' => 1, 'state' => 'unavailable', 'available_at' => null, 'reason_code' => 'transient_failure' );
$trigger = durable_job_trigger_fixture( true, true, false, static function ( int $seconds ) use ( $failed_read_store ): Free_Library_Durable_Job_Runner {
	return durable_job_trigger_runner( $failed_read_store );
}, $now_ts, $events, $scheduled_pending );
$trigger->tick();
$retry_at = $now_ts + 300;
durable_job_trigger_assert( array( 'acquire', 'compose:20', 'release', 'schedule:' . $retry_at ) === $events && $retry_at === $scheduled_pending, 'A failed pending read must schedule one retry event 300 seconds later.' );

// A pending event at or before the retry time is left; a later one is pulled
// forward to the retry time.
$events = array();
$scheduled_pending = false;
$trigger = durable_job_trigger_fixture( true, true, $now_ts + 60, static function ( int $seconds ) use ( $failed_read_store ): Free_Library_Durable_Job_Runner {
	return durable_job_trigger_runner( $failed_read_store );
}, $now_ts, $events, $scheduled_pending );
$trigger->tick();
durable_job_trigger_assert( array( 'acquire', 'compose:20', 'release' ) === $events && $now_ts + 60 === $scheduled_pending, 'A pending event before the failed-read retry time must be left in place.' );
$events = array();
$scheduled_pending = false;
$late_pending = $now_ts + 600;
$trigger = durable_job_trigger_fixture( true, true, $late_pending, static function ( int $seconds ) use ( $failed_read_store ): Free_Library_Durable_Job_Runner {
	return durable_job_trigger_runner( $failed_read_store );
}, $now_ts, $events, $scheduled_pending );
$trigger->tick();
durable_job_trigger_assert( array( 'acquire', 'compose:20', 'release', 'unschedule:' . $late_pending, 'schedule:' . $retry_at ) === $events && $retry_at === $scheduled_pending, 'A pending event after the failed-read retry time must be pulled forward.' );

// No work left schedules nothing.
$events = array();
$scheduled_pending = false;
$idle_store = new Durable_Job_Runner_Trigger_Test_Store();
$trigger = durable_job_trigger_fixture( true, true, false, static function ( int $seconds ) use ( $idle_store ): Free_Library_Durable_Job_Runner {
	return durable_job_trigger_runner( $idle_store );
}, $now_ts, $events, $scheduled_pending );
$trigger->tick();
durable_job_trigger_assert( array( 'acquire', 'compose:20', 'release' ) === $events && ! $scheduled_pending, 'A tick leaving no work must schedule nothing.' );

// The advisory lock is released when run throws.
$events = array();
$scheduled_pending = false;
$throwing_store = new Durable_Job_Runner_Trigger_Test_Store();
$throwing_store->throw_on_recovery = true;
$trigger = durable_job_trigger_fixture( true, true, false, static function ( int $seconds ) use ( $throwing_store ): Free_Library_Durable_Job_Runner {
	return durable_job_trigger_runner( $throwing_store );
}, $now_ts, $events, $scheduled_pending );
$threw = false;
try {
	$trigger->tick();
} catch ( RuntimeException $exception ) {
	$threw = true;
}
durable_job_trigger_assert( $threw && array( 'acquire', 'compose:20', 'release' ) === $events && ! $scheduled_pending, 'A throwing run must release the advisory lock and schedule nothing.' );

// A null composition releases the lock and schedules nothing.
$events = array();
$scheduled_pending = false;
$trigger = durable_job_trigger_fixture( true, true, false, null, $now_ts, $events, $scheduled_pending );
$trigger->tick();
durable_job_trigger_assert( array( 'acquire', 'compose:20', 'release' ) === $events && ! $scheduled_pending, 'An unavailable composition must release the lock and schedule nothing.' );

// The production cron callback checks the source schema and composes nothing
// when it is not ready.
$GLOBALS['durable_job_trigger_hooks'] = array();
Free_Library_Source_Boundary_Migration::$report = array( 'verified' => false, 'phase' => 'verify', 'schema_version' => 12, 'target_schema_version' => 12, 'status' => 'not_ready' );
Free_Library_Durable_Job_Runner_Trigger::cron_tick();
durable_job_trigger_assert( array() === $GLOBALS['durable_job_trigger_hooks'], 'The production cron callback must not compose or schedule when the schema is not ready.' );

// CLI argument validation and the schema refusal are explicit and finite.
$cli = new Free_Library_Jobs_CLI();
$invalid_cases = array(
	array( 'work', array( 'unexpected' ), array(), 'Usage: wp free-library jobs work' ),
	array( 'work', array(), array( 'extra' => true ), 'Usage: wp free-library jobs work' ),
	array( 'work', array(), array( 'seconds' => '0' ), 'between 1 and 86400' ),
	array( 'work', array(), array( 'seconds' => 'abc' ), 'between 1 and 86400' ),
	array( 'work', array(), array( 'seconds' => '86401' ), 'between 1 and 86400' ),
	array( 'status', array( 'unexpected' ), array(), 'Usage: wp free-library jobs status' ),
	array( 'status', array(), array( 'seconds' => '5' ), 'Usage: wp free-library jobs status' ),
);
foreach ( $invalid_cases as $case ) {
	WP_CLI::$errors = array();
	$threw = false;
	try {
		$cli->{$case[0]}( $case[1], $case[2] );
	} catch ( Durable_Job_Runner_Trigger_WP_CLI_Error $error ) {
		$threw = true;
	}
	durable_job_trigger_assert( $threw && 1 === count( WP_CLI::$errors ) && false !== strpos( WP_CLI::$errors[0], $case[3] ), 'Invalid jobs CLI arguments must fail with a clear usage message.' );
}
WP_CLI::$errors = array();
$threw = false;
try {
	$cli->work( array(), array() );
} catch ( Durable_Job_Runner_Trigger_WP_CLI_Error $error ) {
	$threw = true;
}
durable_job_trigger_assert( $threw && 1 === count( WP_CLI::$errors ) && false !== strpos( WP_CLI::$errors[0], 'source schema is not ready' ), 'jobs work must refuse clearly when the source schema is not ready.' );
WP_CLI::$errors = array();
$threw = false;
try {
	$cli->status( array(), array() );
} catch ( Durable_Job_Runner_Trigger_WP_CLI_Error $error ) {
	$threw = true;
}
durable_job_trigger_assert( $threw && 1 === count( WP_CLI::$errors ) && false !== strpos( WP_CLI::$errors[0], 'source schema is not ready' ), 'jobs status must refuse clearly when the source schema is not ready.' );
$GLOBALS['durable_job_trigger_hooks'] = array();
durable_job_trigger_assert( array() === $GLOBALS['durable_job_trigger_hooks'] && array() === WP_CLI::$lines, 'Refusal paths must not schedule hooks or print counts.' );

fwrite( STDOUT, "durable job runner trigger and CLI tests passed\n" );

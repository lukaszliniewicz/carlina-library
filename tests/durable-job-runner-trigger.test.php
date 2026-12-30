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

	/**
	 * Return the configured report to a worker's stores.
	 *
	 * @return array<string,mixed>|null
	 */
	public static function verify_for_worker() {
		return self::$report;
	}
}

$GLOBALS['durable_job_trigger_hooks'] = array();
$GLOBALS['durable_job_trigger_schedule_fail'] = 0;
$GLOBALS['durable_job_trigger_unschedule_fail'] = 0;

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

$GLOBALS['durable_job_trigger_wp_events']      = array();
$GLOBALS['durable_job_trigger_wp_schedules']   = array();
$GLOBALS['durable_job_trigger_wp_unschedules'] = array();
$GLOBALS['durable_job_trigger_wp_spawns']      = 0;
$GLOBALS['durable_job_trigger_cli_events']     = array();
$GLOBALS['durable_job_trigger_ops']            = array();

/**
 * Report one pending WordPress cron event.
 *
 * @param string $hook Hook name.
 * @return int|false
 */
function wp_next_scheduled( $hook ) {
	return $GLOBALS['durable_job_trigger_wp_events'][ $hook ] ?? false;
}

/**
 * Schedule one WordPress cron event.
 *
 * @param int    $timestamp Event timestamp.
 * @param string $hook      Hook name.
 * @return bool
 */
function wp_schedule_single_event( $timestamp, $hook ) {
	$GLOBALS['durable_job_trigger_wp_schedules'][] = array( $timestamp, $hook );
	$GLOBALS['durable_job_trigger_cli_events'][]   = 'schedule:' . $timestamp;
	$GLOBALS['durable_job_trigger_wp_events'][ $hook ] = $timestamp;
	return true;
}

/**
 * Unschedule one WordPress cron event.
 *
 * @param int    $timestamp Event timestamp.
 * @param string $hook      Hook name.
 * @return bool
 */
function wp_unschedule_event( $timestamp, $hook ) {
	$GLOBALS['durable_job_trigger_wp_unschedules'][] = array( $timestamp, $hook );
	$GLOBALS['durable_job_trigger_cli_events'][]     = 'unschedule:' . $timestamp;
	if ( ( $GLOBALS['durable_job_trigger_wp_events'][ $hook ] ?? false ) === $timestamp ) {
		unset( $GLOBALS['durable_job_trigger_wp_events'][ $hook ] );
		return true;
	}
	return false;
}

/**
 * Count loopback cron spawns.
 *
 * @return bool
 */
function spawn_cron() {
	++$GLOBALS['durable_job_trigger_wp_spawns'];
	return true;
}

/**
 * Minimal database port for the empty-registry jobs work composition.
 */
final class Durable_Job_Runner_Trigger_Test_WPDB {
	/** @var string */
	public $prefix = 'wp_';

	/** @var string */
	public $lock_result = '1';

	/**
	 * @param string $query Query.
	 * @param mixed  ...$args Bound values.
	 * @return string
	 */
	public function prepare( $query, ...$args ) {
		if ( is_string( $query ) && ( false !== strpos( $query, 'GET_LOCK' ) || false !== strpos( $query, 'RELEASE_LOCK' ) ) ) {
			return $query . '|' . (string) wp_json_encode( $args );
		}
		if ( is_string( $query ) && 0 === strpos( $query, 'SELECT ' ) ) {
			return $query . '|' . (string) wp_json_encode( $args );
		}
		return '';
	}

	/**
	 * @param string $query Query.
	 * @return false
	 */
	public function query( $query ) {
		unset( $query );
		return false;
	}

	/**
	 * @param string      $query  Query.
	 * @param string|null $format Format.
	 * @return null
	 */
	public function get_row( $query, $format = null ) {
		unset( $query, $format );
		return null;
	}

	/**
	 * @param string      $query  Query.
	 * @param string|null $format Format.
	 * @return array<int,mixed>
	 */
	public function get_results( $query, $format = null ) {
		unset( $query, $format );
		return array();
	}

	/**
	 * @param string $query Query.
	 * @return null
	 */
	public function get_var( $query ) {
		if ( is_string( $query ) && 0 === strpos( $query, 'SELECT GET_LOCK' ) ) {
			$parts = explode( '|', $query, 2 );
			$args  = isset( $parts[1] ) ? json_decode( $parts[1], true ) : array();
			$GLOBALS['durable_job_trigger_cli_events'][] = 'get_lock:' . ( is_array( $args ) ? implode( ',', array_map( 'strval', $args ) ) : '' );
			return $this->lock_result;
		}
		if ( is_string( $query ) && 0 === strpos( $query, 'SELECT RELEASE_LOCK' ) ) {
			$GLOBALS['durable_job_trigger_cli_events'][] = 'release_lock';
			return true;
		}
		return null;
	}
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

	/** @var array<int,array<string,mixed>> */
	public $pending_sequence = array();

	/** @var callable|null */
	public $after_pending = null;

	/** @var bool */
	public $throw_on_recovery = false;

	public function enqueue( array $job_command ): array {
		return array( 'schema_version' => 1, 'state' => 'failed', 'job_envelope' => null, 'reason_code' => 'permanent_failure' );
	}

	public function claim( array $job_claim_request ): array {
		$GLOBALS['durable_job_trigger_ops'][] = 'claim';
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
		$GLOBALS['durable_job_trigger_ops'][] = 'pending';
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
		static function ( int $seconds, callable $ensure_fallback ) use ( $compose_runner, &$events ): ?Free_Library_Durable_Job_Runner {
			$events[] = 'compose:' . $seconds;
			return null === $compose_runner ? null : $compose_runner( $seconds, $ensure_fallback );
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
		static function ( int $timestamp ) use ( &$events, &$scheduled_pending ): bool {
			$events[] = 'schedule:' . $timestamp;
			$GLOBALS['durable_job_trigger_ops'][] = 'schedule:' . $timestamp;
			if ( isset( $GLOBALS['durable_job_trigger_during_schedule'] ) && is_callable( $GLOBALS['durable_job_trigger_during_schedule'] ) ) {
				$during = $GLOBALS['durable_job_trigger_during_schedule'];
				unset( $GLOBALS['durable_job_trigger_during_schedule'] );
				$during( $timestamp );
			}
			if ( ( $GLOBALS['durable_job_trigger_schedule_fail'] ?? 0 ) > 0 ) {
				--$GLOBALS['durable_job_trigger_schedule_fail'];
				$events[] = 'schedule_failed:' . $timestamp;
				return false;
			}
			$scheduled_pending = $timestamp;
			return true;
		},
		static function ( int $timestamp ) use ( &$events, &$scheduled_pending ): bool {
			$events[] = 'unschedule:' . $timestamp;
			if ( ( $GLOBALS['durable_job_trigger_unschedule_fail'] ?? 0 ) > 0 ) {
				--$GLOBALS['durable_job_trigger_unschedule_fail'];
				$events[] = 'unschedule_failed:' . $timestamp;
				return false;
			}
			if ( isset( $GLOBALS['durable_job_trigger_before_unschedule'] ) && is_callable( $GLOBALS['durable_job_trigger_before_unschedule'] ) ) {
				$before = $GLOBALS['durable_job_trigger_before_unschedule'];
				unset( $GLOBALS['durable_job_trigger_before_unschedule'] );
				$before( $timestamp );
			}
			if ( $scheduled_pending !== $timestamp ) {
				return false;
			}
			$scheduled_pending = false;
			return true;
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
function durable_job_trigger_runner( Durable_Job_Runner_Trigger_Test_Store $store, ?callable $ensure_fallback = null ): Free_Library_Durable_Job_Runner {
	return new Free_Library_Durable_Job_Runner(
		$store,
		static function ( array $job ): array {
			return array( 'schema_version' => 1, 'state' => 'failed', 'job_envelope' => null, 'reason_code' => 'invalid_request' );
		},
		array( 'blob_cleanup' ),
		static function (): float {
			return (float) strtotime( '2026-08-25 12:00:00 UTC' );
		},
		array( 'seconds' => 20, 'memory_bytes' => 1000000 ),
		$ensure_fallback ?? static function (): bool {
			return true;
		},
		static function (): int {
			return 10;
		}
	);
}

// Registration adds only the two cron listeners.
Free_Library_Durable_Job_Runner_Trigger::register_hooks();
durable_job_trigger_assert( array( array( 'free_library_run_durable_jobs', array( 'Free_Library_Durable_Job_Runner_Trigger', 'cron_tick' ) ), array( 'free_library_scan_source', array( 'Free_Library_Durable_Job_Runner_Trigger', 'scan_tick' ) ) ) === $GLOBALS['durable_job_trigger_hooks'], 'Bootstrap listener registration must add only the cron callbacks.' );
// An event somebody else scheduled without a source composes nothing.
Free_Library_Durable_Job_Runner_Trigger::scan_tick();
Free_Library_Durable_Job_Runner_Trigger::scan_tick( 7 );

$now_ts = (int) strtotime( '2026-08-25 12:00:00 UTC' );
$fallback_ts = $now_ts + Free_Library_Durable_Job_Runner::FALLBACK_WAKE_SECONDS;

// A held lock re-arms the fallback before returning without composing.
$events = array();
$scheduled_pending = false;
$store = new Durable_Job_Runner_Trigger_Test_Store();
$composed = 0;
$trigger = durable_job_trigger_fixture( true, false, false, static function ( int $seconds, callable $ensure_fallback ) use ( &$composed, $store ): Free_Library_Durable_Job_Runner {
	++$composed;
	return durable_job_trigger_runner( $store, $ensure_fallback );
}, $now_ts, $events, $scheduled_pending );
$trigger->tick();
durable_job_trigger_assert( 0 === $composed && array( 'schedule:' . $fallback_ts ) === $events && $fallback_ts === $scheduled_pending, 'A tick with the lock held must re-arm the fallback at or before now plus 330 seconds without composing.' );

// A contender event written between reading and a refused schedule serves.
$events = array();
$scheduled_pending = false;
$contender_ts = $now_ts + 60;
$trigger = durable_job_trigger_fixture( true, true, false, null, $now_ts, $events, $scheduled_pending );
$GLOBALS['durable_job_trigger_schedule_fail'] = 1;
$GLOBALS['durable_job_trigger_during_schedule'] = static function ( int $timestamp ) use ( &$scheduled_pending, $contender_ts ): void {
	unset( $timestamp );
	$scheduled_pending = $contender_ts;
};
$arm_result = $trigger->arm_fallback();
durable_job_trigger_assert( true === $arm_result && $contender_ts === $scheduled_pending && array( 'schedule:' . $fallback_ts, 'schedule_failed:' . $fallback_ts ) === $events, 'A refused schedule must succeed when a contender event is pending at or before the wanted time.' );
$GLOBALS['durable_job_trigger_schedule_fail'] = 0;

// A missing source schema returns without composing or scheduling.
$events = array();
$scheduled_pending = false;
$composed = 0;
$trigger = durable_job_trigger_fixture( false, true, false, static function ( int $seconds, callable $ensure_fallback ) use ( &$composed, $store ): Free_Library_Durable_Job_Runner {
	++$composed;
	return durable_job_trigger_runner( $store, $ensure_fallback );
}, 1000, $events, $scheduled_pending );
$trigger->tick();
durable_job_trigger_assert( 0 === $composed && array() === $events && ! $scheduled_pending, 'A missing source schema must return without composing, locking or scheduling.' );

// Future work schedules one event at its earliest available_at without
// arming a fallback because nothing is due yet.
$events = array();
$scheduled_pending = false;
$store = new Durable_Job_Runner_Trigger_Test_Store();
$store->pending = array( 'schema_version' => 1, 'state' => 'ok', 'available_at' => '2026-08-25 12:02:00', 'reason_code' => 'accepted' );
$trigger = durable_job_trigger_fixture( true, true, false, static function ( int $seconds, callable $ensure_fallback ) use ( $store ): Free_Library_Durable_Job_Runner {
	return durable_job_trigger_runner( $store, $ensure_fallback );
}, $now_ts, $events, $scheduled_pending );
$trigger->tick();
$earliest_ts = (int) strtotime( '2026-08-25 12:02:00 UTC' );
durable_job_trigger_assert( array( 'acquire', 'compose:20', 'schedule:' . $earliest_ts, 'release' ) === $events && $earliest_ts === $scheduled_pending, 'Future work must schedule one event at its earliest available_at without arming a fallback.' );
$schedule_count = count( array_filter( $events, static function ( string $event ): bool { return 0 === strpos( $event, 'schedule:' ); } ) );
durable_job_trigger_assert( 1 === $schedule_count, 'A run with only future work must schedule only the continuation event.' );

// Due work arms the fallback once before the first claim, and a run that
// finds no more work leaves it pending.
$events = array();
$scheduled_pending = false;
$GLOBALS['durable_job_trigger_ops'] = array();
$due_store = new Durable_Job_Runner_Trigger_Test_Store();
$due_store->pending_sequence = array(
	array( 'schema_version' => 1, 'state' => 'ok', 'available_at' => '2026-08-25 12:00:00', 'reason_code' => 'accepted' ),
);
$trigger = durable_job_trigger_fixture( true, true, false, static function ( int $seconds, callable $ensure_fallback ) use ( $due_store ): Free_Library_Durable_Job_Runner {
	return durable_job_trigger_runner( $due_store, $ensure_fallback );
}, $now_ts, $events, $scheduled_pending );
$trigger->tick();
durable_job_trigger_assert( array( 'pending', 'schedule:' . $fallback_ts, 'claim', 'pending' ) === $GLOBALS['durable_job_trigger_ops'], 'A tick with due work must arm the fallback once before its first claim.' );
durable_job_trigger_assert( array( 'acquire', 'compose:20', 'schedule:' . $fallback_ts, 'release' ) === $events && $fallback_ts === $scheduled_pending, 'A tick with due work must arm the fallback and leave it pending when no more work is due.' );

// A failed fallback arm claims nothing, reports scheduling_failed and
// schedules the 300-second retry from settlement.
$events = array();
$scheduled_pending = false;
$GLOBALS['durable_job_trigger_ops'] = array();
$arm_fail_store = new Durable_Job_Runner_Trigger_Test_Store();
$arm_fail_store->pending = array( 'schema_version' => 1, 'state' => 'ok', 'available_at' => '2026-08-25 12:00:00', 'reason_code' => 'accepted' );
$GLOBALS['durable_job_trigger_schedule_fail'] = 1;
$trigger = durable_job_trigger_fixture( true, true, false, static function ( int $seconds, callable $ensure_fallback ) use ( $arm_fail_store ): Free_Library_Durable_Job_Runner {
	return durable_job_trigger_runner( $arm_fail_store, $ensure_fallback );
}, $now_ts, $events, $scheduled_pending );
$tick_result = $trigger->tick();
durable_job_trigger_assert( false === $tick_result && array( 'acquire', 'compose:20', 'schedule:' . $fallback_ts, 'schedule_failed:' . $fallback_ts, 'schedule:' . ( $now_ts + 300 ), 'release' ) === $events && $now_ts + 300 === $scheduled_pending && ! in_array( 'claim', $GLOBALS['durable_job_trigger_ops'], true ), 'A failed fallback arm must claim nothing, report scheduling_failed and schedule the 300-second retry.' );

// A past available_at clamps the continuation to now.
$events = array();
$scheduled_pending = false;
$store = new Durable_Job_Runner_Trigger_Test_Store();
$store->pending = array( 'schema_version' => 1, 'state' => 'ok', 'available_at' => '2026-08-25 11:00:00', 'reason_code' => 'accepted' );
$trigger = durable_job_trigger_fixture( true, true, false, static function ( int $seconds, callable $ensure_fallback ) use ( $store ): Free_Library_Durable_Job_Runner {
	return durable_job_trigger_runner( $store, $ensure_fallback );
}, $now_ts, $events, $scheduled_pending );
$trigger->tick();
durable_job_trigger_assert( array( 'acquire', 'compose:20', 'schedule:' . $fallback_ts, 'unschedule:' . $fallback_ts, 'schedule:' . $now_ts, 'release' ) === $events && $now_ts === $scheduled_pending, 'A past available_at must schedule at the current time.' );

// A pending event at 12:00 and a continuation wanted at 13:00 leave it at 12:00.
$events = array();
$scheduled_pending = false;
$pending_store = new Durable_Job_Runner_Trigger_Test_Store();
$pending_store->pending = array( 'schema_version' => 1, 'state' => 'ok', 'available_at' => '2026-08-25 13:00:00', 'reason_code' => 'accepted' );
$pending_at_noon = (int) strtotime( '2026-08-25 12:00:00 UTC' );
$trigger = durable_job_trigger_fixture( true, true, $pending_at_noon, static function ( int $seconds, callable $ensure_fallback ) use ( $pending_store ): Free_Library_Durable_Job_Runner {
	return durable_job_trigger_runner( $pending_store, $ensure_fallback );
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
$trigger = durable_job_trigger_fixture( true, true, $pending_at_one, static function ( int $seconds, callable $ensure_fallback ) use ( $earlier_store ): Free_Library_Durable_Job_Runner {
	return durable_job_trigger_runner( $earlier_store, $ensure_fallback );
}, $now_ts, $events, $scheduled_pending );
$trigger->tick();
durable_job_trigger_assert( array( 'acquire', 'compose:20', 'unschedule:' . $pending_at_one, 'schedule:' . $fallback_ts, 'unschedule:' . $fallback_ts, 'schedule:' . $now_ts, 'release' ) === $events && $now_ts === $scheduled_pending, 'A later pending event must be unscheduled and replaced by the earlier continuation.' );

// A failed pending read schedules one bounded retry 300 seconds later without
// arming a fallback.
$events = array();
$scheduled_pending = false;
$failed_read_store = new Durable_Job_Runner_Trigger_Test_Store();
$failed_read_store->pending = array( 'schema_version' => 1, 'state' => 'unavailable', 'available_at' => null, 'reason_code' => 'transient_failure' );
$trigger = durable_job_trigger_fixture( true, true, false, static function ( int $seconds, callable $ensure_fallback ) use ( $failed_read_store ): Free_Library_Durable_Job_Runner {
	return durable_job_trigger_runner( $failed_read_store, $ensure_fallback );
}, $now_ts, $events, $scheduled_pending );
$trigger->tick();
$retry_at = $now_ts + 300;
durable_job_trigger_assert( array( 'acquire', 'compose:20', 'schedule:' . $retry_at, 'release' ) === $events && $retry_at === $scheduled_pending, 'A failed pending read must schedule one retry event 300 seconds later without arming a fallback.' );

// A pending event at or before the retry time is left; a later one is pulled
// forward to the retry time.
$events = array();
$scheduled_pending = false;
$trigger = durable_job_trigger_fixture( true, true, $now_ts + 60, static function ( int $seconds, callable $ensure_fallback ) use ( $failed_read_store ): Free_Library_Durable_Job_Runner {
	return durable_job_trigger_runner( $failed_read_store, $ensure_fallback );
}, $now_ts, $events, $scheduled_pending );
$trigger->tick();
durable_job_trigger_assert( array( 'acquire', 'compose:20', 'release' ) === $events && $now_ts + 60 === $scheduled_pending, 'A pending event before the failed-read retry time must be left in place.' );
$events = array();
$scheduled_pending = false;
$late_pending = $now_ts + 600;
$trigger = durable_job_trigger_fixture( true, true, $late_pending, static function ( int $seconds, callable $ensure_fallback ) use ( $failed_read_store ): Free_Library_Durable_Job_Runner {
	return durable_job_trigger_runner( $failed_read_store, $ensure_fallback );
}, $now_ts, $events, $scheduled_pending );
$trigger->tick();
durable_job_trigger_assert( array( 'acquire', 'compose:20', 'unschedule:' . $late_pending, 'schedule:' . $retry_at, 'release' ) === $events && $retry_at === $scheduled_pending, 'A pending event after the failed-read retry time must be pulled forward.' );

// A failed replacement restores the old later event; when restoration also
// fails the trigger reports the unattended scheduling failure.
$events = array();
$scheduled_pending = false;
$failed_work_store = new Durable_Job_Runner_Trigger_Test_Store();
$failed_work_store->pending = array( 'schema_version' => 1, 'state' => 'ok', 'available_at' => '2026-08-25 12:01:00', 'reason_code' => 'accepted' );
$wanted_continuation = (int) strtotime( '2026-08-25 12:01:00 UTC' );
$GLOBALS['durable_job_trigger_schedule_fail'] = 1;
$failed_late = $now_ts + 600;
$trigger = durable_job_trigger_fixture( true, true, $failed_late, static function ( int $seconds, callable $ensure_fallback ) use ( $failed_work_store ): Free_Library_Durable_Job_Runner {
	return durable_job_trigger_runner( $failed_work_store, $ensure_fallback );
}, $now_ts, $events, $scheduled_pending );
$tick_result = $trigger->tick();
durable_job_trigger_assert( false === $tick_result && array( 'acquire', 'compose:20', 'unschedule:' . $failed_late, 'schedule:' . $wanted_continuation, 'schedule_failed:' . $wanted_continuation, 'schedule:' . $failed_late, 'release' ) === $events && $failed_late === $scheduled_pending, 'A failed replacement must restore the old later event and report the failure.' );
$events = array();
$scheduled_pending = false;
$GLOBALS['durable_job_trigger_schedule_fail'] = 2;
$failed_late_two = $now_ts + 900;
$log_path = tempnam( sys_get_temp_dir(), 'fl-durable-runner-' );
$previous_log = ini_get( 'error_log' );
ini_set( 'error_log', $log_path );
$trigger = durable_job_trigger_fixture( true, true, $failed_late_two, static function ( int $seconds, callable $ensure_fallback ) use ( $failed_work_store ): Free_Library_Durable_Job_Runner {
	return durable_job_trigger_runner( $failed_work_store, $ensure_fallback );
}, $now_ts, $events, $scheduled_pending );
$tick_result = $trigger->tick();
ini_set( 'error_log', (string) $previous_log );
$log_text = is_string( $log_path ) ? (string) file_get_contents( $log_path ) : '';
if ( is_string( $log_path ) ) {
	unlink( $log_path );
}
durable_job_trigger_assert( false === $tick_result && false === $scheduled_pending && false !== strpos( $log_text, 'Free Library durable job runner could not schedule a continuation event.' ), 'A failed replacement and failed restore with no event pending must report the scheduling failure.' );
$GLOBALS['durable_job_trigger_schedule_fail'] = 0;

// An idle tick arms nothing and schedules nothing.
$events = array();
$scheduled_pending = false;
$GLOBALS['durable_job_trigger_ops'] = array();
$idle_store = new Durable_Job_Runner_Trigger_Test_Store();
$trigger = durable_job_trigger_fixture( true, true, false, static function ( int $seconds, callable $ensure_fallback ) use ( $idle_store ): Free_Library_Durable_Job_Runner {
	return durable_job_trigger_runner( $idle_store, $ensure_fallback );
}, $now_ts, $events, $scheduled_pending );
$trigger->tick();
durable_job_trigger_assert( array( 'acquire', 'compose:20', 'release' ) === $events && false === $scheduled_pending && array( 'pending', 'pending' ) === $GLOBALS['durable_job_trigger_ops'], 'An idle tick must arm nothing and schedule nothing.' );

// A clean run with no work left leaves a pending event untouched.
$events = array();
$untouched_pending = $now_ts + 120;
$scheduled_pending = $untouched_pending;
$trigger = durable_job_trigger_fixture( true, true, $untouched_pending, static function ( int $seconds, callable $ensure_fallback ) use ( $idle_store ): Free_Library_Durable_Job_Runner {
	return durable_job_trigger_runner( $idle_store, $ensure_fallback );
}, $now_ts, $events, $scheduled_pending );
$trigger->tick();
durable_job_trigger_assert( array( 'acquire', 'compose:20', 'release' ) === $events && $untouched_pending === $scheduled_pending, 'A clean run with no work left must leave the pending event untouched.' );

// A wake during the final pending read before settlement survives because
// settlement never unschedules.
$events = array();
$scheduled_pending = false;
$wake_ts = $now_ts + 180;
$pending_reads = 0;
$wake_store = new Durable_Job_Runner_Trigger_Test_Store();
$wake_store->after_pending = static function () use ( &$scheduled_pending, &$pending_reads, $wake_ts ): void {
	++$pending_reads;
	if ( 2 === $pending_reads ) {
		$scheduled_pending = $wake_ts;
	}
};
$trigger = durable_job_trigger_fixture( true, true, false, static function ( int $seconds, callable $ensure_fallback ) use ( $wake_store ): Free_Library_Durable_Job_Runner {
	return durable_job_trigger_runner( $wake_store, $ensure_fallback );
}, $now_ts, $events, $scheduled_pending );
$trigger->tick();
durable_job_trigger_assert( 2 === $pending_reads && array( 'acquire', 'compose:20', 'release' ) === $events && $wake_ts === $scheduled_pending, 'A wake during the final pending read before settlement must survive because settlement never unschedules.' );

// The advisory lock is released when run throws.
$events = array();
$scheduled_pending = false;
$throwing_store = new Durable_Job_Runner_Trigger_Test_Store();
$throwing_store->throw_on_recovery = true;
$trigger = durable_job_trigger_fixture( true, true, false, static function ( int $seconds, callable $ensure_fallback ) use ( $throwing_store ): Free_Library_Durable_Job_Runner {
	return durable_job_trigger_runner( $throwing_store, $ensure_fallback );
}, $now_ts, $events, $scheduled_pending );
$threw = false;
try {
	$trigger->tick();
} catch ( RuntimeException $exception ) {
	$threw = true;
}
durable_job_trigger_assert( $threw && array( 'acquire', 'compose:20', 'schedule:' . ( $now_ts + Free_Library_Durable_Job_Runner::PENDING_READ_RETRY_SECONDS ), 'release' ) === $events && $now_ts + Free_Library_Durable_Job_Runner::PENDING_READ_RETRY_SECONDS === $scheduled_pending, 'A throwing run before due work must schedule the 300-second retry, release the advisory lock and propagate.' );

// A throwing run whose retry scheduling fails logs the failure and preserves
// the original exception.
$events = array();
$scheduled_pending = false;
$throwing_fail_store = new Durable_Job_Runner_Trigger_Test_Store();
$throwing_fail_store->throw_on_recovery = true;
$trigger = durable_job_trigger_fixture( true, true, false, static function ( int $seconds, callable $ensure_fallback ) use ( $throwing_fail_store ): Free_Library_Durable_Job_Runner {
	return durable_job_trigger_runner( $throwing_fail_store, $ensure_fallback );
}, $now_ts, $events, $scheduled_pending );
$GLOBALS['durable_job_trigger_schedule_fail'] = 1;
$log_path = tempnam( sys_get_temp_dir(), 'fl-durable-runner-' );
$previous_log = ini_get( 'error_log' );
ini_set( 'error_log', $log_path );
$threw = false;
$caught = null;
try {
	$trigger->tick();
} catch ( RuntimeException $exception ) {
	$threw = true;
	$caught = $exception;
}
ini_set( 'error_log', (string) $previous_log );
$log_text = is_string( $log_path ) ? (string) file_get_contents( $log_path ) : '';
if ( is_string( $log_path ) ) {
	unlink( $log_path );
}
$retry_fail_ts = $now_ts + Free_Library_Durable_Job_Runner::PENDING_READ_RETRY_SECONDS;
durable_job_trigger_assert( $threw && $caught instanceof RuntimeException && 'private store failure' === $caught->getMessage() && array( 'acquire', 'compose:20', 'schedule:' . $retry_fail_ts, 'schedule_failed:' . $retry_fail_ts, 'release' ) === $events && false === $scheduled_pending && false !== strpos( $log_text, 'pass was unavailable (exception)' ) && false !== strpos( $log_text, 'could not schedule a continuation event.' ), 'A throwing run whose retry scheduling fails must log the scheduling failure and preserve the original exception.' );
$GLOBALS['durable_job_trigger_schedule_fail'] = 0;

// A null composition releases the lock and schedules nothing.
$events = array();
$scheduled_pending = false;
$trigger = durable_job_trigger_fixture( true, true, false, null, $now_ts, $events, $scheduled_pending );
$trigger->tick();
durable_job_trigger_assert( array( 'acquire', 'compose:20', 'release' ) === $events && ! $scheduled_pending, 'An unavailable composition must release the lock and schedule nothing.' );

// The production cron callback checks the source schema and composes nothing
// when it is not ready.
$GLOBALS['durable_job_trigger_hooks'] = array();
Free_Library_Source_Boundary_Migration::$report = array( 'verified' => false, 'phase' => 'verify', 'schema_version' => 14, 'target_schema_version' => 14, 'status' => 'not_ready' );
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
durable_job_trigger_assert( array() === $GLOBALS['durable_job_trigger_hooks'] && array() === WP_CLI::$lines, 'Refusal paths must not schedule hooks or print counts.' );
$GLOBALS['durable_job_trigger_hooks'] = array();

// jobs work holds the shared runner lock for a clean empty run and schedules
// nothing when no work is due.
$GLOBALS['wpdb'] = new Durable_Job_Runner_Trigger_Test_WPDB();
Free_Library_Source_Boundary_Migration::$report = array(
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
$GLOBALS['durable_job_trigger_wp_events']      = array();
$GLOBALS['durable_job_trigger_wp_schedules']   = array();
$GLOBALS['durable_job_trigger_wp_unschedules'] = array();
$GLOBALS['durable_job_trigger_wp_spawns']      = 0;
$GLOBALS['durable_job_trigger_cli_events']     = array();
// Production handler factories register discovery, analysis, matching, apply, reconciliation, import, removal and copy even with no roots configured.
$handler_factories = Free_Library_Durable_Job_Runner_Trigger::handler_factories( static fn( array $command ): array => array( 'command' => $command ) );
durable_job_trigger_assert( 10 === count( $handler_factories ) && array_filter( $handler_factories, 'is_callable' ) === $handler_factories, 'Production handler factories must include the discovery, analysis, matching, apply, reconciliation, enrichment, import, removal, copy and people lookup handlers.' );
$discovery_handler = $handler_factories[0]();
durable_job_trigger_assert( $discovery_handler instanceof Free_Library_Durable_Job_Handler && 'source_discovery' === $discovery_handler->job_kind() && 1 === $discovery_handler->schema_version(), 'The discovery factory must produce the source_discovery v1 handler with no roots defined.' );
$discovery_registry = new Free_Library_Durable_Job_Handler_Registry( array( $discovery_handler ) );
durable_job_trigger_assert( array( 'source_discovery' ) === $discovery_registry->claimable_kinds(), 'The registry must claim source_discovery when the discovery handler is registered.' );
$discovery_payload = array( 'schema_version' => 1, 'scan_id' => 'scan_v1_abcdefgh', 'cursor_id' => null, 'cursor_fingerprint' => null, 'batch_limit' => 100 );
durable_job_trigger_assert( 'accepted' === $discovery_registry->validate_payload( 'source_discovery', 1, $discovery_payload )['state'], 'The registry must validate the source_discovery payload schema.' );
$analysis_handler = $handler_factories[1]();
durable_job_trigger_assert( 'source_analysis' === $analysis_handler->job_kind() && 1 === $analysis_handler->schema_version(), 'The analysis factory must produce the source_analysis v1 handler with no roots defined.' );
$analysis_registry = new Free_Library_Durable_Job_Handler_Registry( array( $analysis_handler ) );
$analysis_payload  = array( 'schema_version' => 1, 'scan_id' => 'scan_v1_abcdefgh', 'cursor_id' => 'object_7', 'batch_limit' => 100 );
durable_job_trigger_assert( array( 'source_analysis' ) === $analysis_registry->claimable_kinds() && 'accepted' === $analysis_registry->validate_payload( 'source_analysis', 1, $analysis_payload )['state'], 'The registry must claim source_analysis and accept its payload.' );
$matching_handler = $handler_factories[2]();
durable_job_trigger_assert( 'source_matching' === $matching_handler->job_kind() && 1 === $matching_handler->schema_version(), 'The matching factory must produce the source_matching v1 handler with no roots defined.' );
$matching_registry = new Free_Library_Durable_Job_Handler_Registry( array( $matching_handler ) );
$matching_payload  = array( 'schema_version' => 1, 'scan_id' => 'scan_v1_abcdefgh', 'cursor_id' => 'object_7', 'run_id' => null, 'batch_limit' => 100 );
durable_job_trigger_assert( array( 'source_matching' ) === $matching_registry->claimable_kinds() && 'accepted' === $matching_registry->validate_payload( 'source_matching', 1, $matching_payload )['state'], 'The registry must claim source_matching and accept its payload.' );
$apply_handler  = $handler_factories[3]();
$apply_registry = new Free_Library_Durable_Job_Handler_Registry( array( $apply_handler ) );
$apply_payload  = array( 'schema_version' => 1, 'run_id' => 'run_abcdefgh', 'batch_limit' => 20 );
durable_job_trigger_assert( array( 'source_apply' ) === $apply_registry->claimable_kinds() && 'accepted' === $apply_registry->validate_payload( 'source_apply', 1, $apply_payload )['state'], 'The registry must claim source_apply and accept its payload.' );
$reconciliation_handler  = $handler_factories[4]();
$reconciliation_registry = new Free_Library_Durable_Job_Handler_Registry( array( $reconciliation_handler ) );
$reconciliation_payload  = Free_Library_Source_Reconciliation_Job_Handler::build_command( '11111111-1111-4111-8111-111111111111', 1, 'scan_v1_abcdefgh', 7 )['payload'];
durable_job_trigger_assert( array( 'source_reconciliation' ) === $reconciliation_registry->claimable_kinds() && 'accepted' === $reconciliation_registry->validate_payload( 'source_reconciliation', 1, $reconciliation_payload )['state'], 'The registry must claim source_reconciliation and accept its payload.' );
$enrichment_handler  = $handler_factories[5]();
$enrichment_registry = new Free_Library_Durable_Job_Handler_Registry( array( $enrichment_handler ) );
foreach ( array( null, 7 ) as $after ) {
	$enrichment_payload = Free_Library_Source_Enrichment_Job_Handler::build_command( '11111111-1111-4111-8111-111111111111', 1, 'scan_v1_abcdefgh', 'run_' . str_repeat( 'a', 32 ), $after )['payload'];
	durable_job_trigger_assert( array( 'source_enrichment' ) === $enrichment_registry->claimable_kinds() && 'accepted' === $enrichment_registry->validate_payload( 'source_enrichment', 1, $enrichment_payload )['state'], 'The registry must claim source_enrichment and accept its payload.' );
}
$removal_handler  = $handler_factories[7]();
$removal_registry = new Free_Library_Durable_Job_Handler_Registry( array( $removal_handler ) );
$removal_payload  = Free_Library_Source_Removal_Job_Handler::build_command()['payload'];
durable_job_trigger_assert( array( 'source_removal' ) === $removal_registry->claimable_kinds() && 'accepted' === $removal_registry->validate_payload( 'source_removal', 1, $removal_payload )['state'], 'The registry must claim source_removal and accept its payload.' );
$copy_handler  = $handler_factories[8]();
$copy_registry = new Free_Library_Durable_Job_Handler_Registry( array( $copy_handler ) );
$copy_payload  = Free_Library_Source_Copy_Job_Handler::build_command()['payload'];
durable_job_trigger_assert( array( 'source_copy' ) === $copy_registry->claimable_kinds() && 'accepted' === $copy_registry->validate_payload( 'source_copy', 1, $copy_payload )['state'], 'The registry must claim source_copy and accept its payload.' );
$people_handler  = $handler_factories[9]();
$people_registry = new Free_Library_Durable_Job_Handler_Registry( array( $people_handler ) );
$people_payload  = Free_Library_People_Lookup_Job_Handler::build_command()['payload'];
durable_job_trigger_assert( array( 'people_lookup' ) === $people_registry->claimable_kinds() && 'accepted' === $people_registry->validate_payload( 'people_lookup', 1, $people_payload )['state'], 'The registry must claim people_lookup and accept its payload.' );
WP_CLI::$lines  = array();
WP_CLI::$errors = array();
$cli->work( array(), array() );
$cli_events = $GLOBALS['durable_job_trigger_cli_events'];
$cli_order_ok = 2 === count( $cli_events ) && 0 === strpos( $cli_events[0], 'get_lock:' ) && ',60' === substr( $cli_events[0], -3 ) && 'release_lock' === $cli_events[1];
durable_job_trigger_assert( $cli_order_ok && array() === $GLOBALS['durable_job_trigger_wp_schedules'] && array() === $GLOBALS['durable_job_trigger_wp_unschedules'] && array() === $GLOBALS['durable_job_trigger_wp_events'] && 1 === count( WP_CLI::$lines ) && false !== strpos( WP_CLI::$lines[0], '"work_remaining":false' ), 'jobs work must hold the 60-second runner lock and schedule nothing when no work is due.' );
$GLOBALS['wpdb']->lock_result = '0';
$GLOBALS['durable_job_trigger_wp_events']      = array();
$GLOBALS['durable_job_trigger_wp_schedules']   = array();
$GLOBALS['durable_job_trigger_wp_unschedules'] = array();
$GLOBALS['durable_job_trigger_cli_events']     = array();
WP_CLI::$errors = array();
$threw = false;
try {
	$cli->work( array(), array() );
} catch ( Durable_Job_Runner_Trigger_WP_CLI_Error $error ) {
	$threw = true;
}
durable_job_trigger_assert( $threw && 1 === count( WP_CLI::$errors ) && false !== strpos( WP_CLI::$errors[0], 'Another durable job worker holds the runner lock' ) && 1 === count( $GLOBALS['durable_job_trigger_cli_events'] ) && 0 === strpos( $GLOBALS['durable_job_trigger_cli_events'][0], 'get_lock:' ) && array() === $GLOBALS['durable_job_trigger_wp_schedules'] && array() === $GLOBALS['durable_job_trigger_wp_unschedules'], 'jobs work must refuse clearly when the shared runner lock is held.' );
$GLOBALS['wpdb']->lock_result = '1';

// jobs work exits with an error when the run reports scheduling_failed.
$events = array();
$cli_pending = false;
$cli_scheduler = durable_job_trigger_fixture( true, true, false, null, $now_ts, $events, $cli_pending );
$cli_arm_store = new Durable_Job_Runner_Trigger_Test_Store();
$cli_arm_store->pending = array( 'schema_version' => 1, 'state' => 'ok', 'available_at' => '2026-08-25 12:00:00', 'reason_code' => 'accepted' );
$cli_arm_runner = new Free_Library_Durable_Job_Runner(
	$cli_arm_store,
	static function ( array $job ): array {
		return array( 'schema_version' => 1, 'state' => 'failed', 'job_envelope' => null, 'reason_code' => 'invalid_request' );
	},
	array( 'blob_cleanup' ),
	static function () use ( $now_ts ): float {
		return (float) $now_ts;
	},
	array( 'seconds' => 20, 'memory_bytes' => 1000000 ),
	array( $cli_scheduler, 'arm_fallback' ),
	static function (): int {
		return 10;
	}
);
$GLOBALS['durable_job_trigger_schedule_fail'] = 1;
$GLOBALS['durable_job_trigger_cli_events']     = array();
$GLOBALS['durable_job_trigger_ops']            = array();
$cli = new Free_Library_Jobs_CLI( $cli_arm_runner, $cli_scheduler );
WP_CLI::$lines  = array();
WP_CLI::$errors = array();
$threw = false;
try {
	$cli->work( array(), array() );
} catch ( Durable_Job_Runner_Trigger_WP_CLI_Error $error ) {
	$threw = true;
}
$cli_lock_events = $GLOBALS['durable_job_trigger_cli_events'];
durable_job_trigger_assert( $threw && 1 === count( WP_CLI::$errors ) && false !== strpos( WP_CLI::$errors[0], 'could not schedule the fallback runner event' ) && false !== strpos( WP_CLI::$errors[0], '(scheduling_failed)' ) && array() === WP_CLI::$lines && array( 'schedule:' . $fallback_ts, 'schedule_failed:' . $fallback_ts, 'schedule:' . ( $now_ts + 300 ) ) === $events && $now_ts + 300 === $cli_pending && 2 === count( $cli_lock_events ) && 'release_lock' === $cli_lock_events[1] && ! in_array( 'claim', $GLOBALS['durable_job_trigger_ops'], true ), 'jobs work must exit with an error when the run reports scheduling_failed and release its lock.' );
$GLOBALS['durable_job_trigger_schedule_fail'] = 0;

// jobs work exits with an error when its continuation cannot be scheduled.
$events = array();
$cli_pending = false;
$cli_scheduler = durable_job_trigger_fixture( true, true, false, null, $now_ts, $events, $cli_pending );
$cli_future_store = new Durable_Job_Runner_Trigger_Test_Store();
$cli_future_store->pending = array( 'schema_version' => 1, 'state' => 'ok', 'available_at' => '2026-08-25 12:01:00', 'reason_code' => 'accepted' );
$cli_future_runner = new Free_Library_Durable_Job_Runner(
	$cli_future_store,
	static function ( array $job ): array {
		return array( 'schema_version' => 1, 'state' => 'failed', 'job_envelope' => null, 'reason_code' => 'invalid_request' );
	},
	array( 'blob_cleanup' ),
	static function () use ( $now_ts ): float {
		return (float) $now_ts;
	},
	array( 'seconds' => 20, 'memory_bytes' => 1000000 ),
	array( $cli_scheduler, 'arm_fallback' ),
	static function (): int {
		return 10;
	}
);
$GLOBALS['durable_job_trigger_schedule_fail'] = 1;
$GLOBALS['durable_job_trigger_cli_events']     = array();
$cli = new Free_Library_Jobs_CLI( $cli_future_runner, $cli_scheduler );
WP_CLI::$lines  = array();
WP_CLI::$errors = array();
$log_path = tempnam( sys_get_temp_dir(), 'fl-durable-runner-' );
$previous_log = ini_get( 'error_log' );
ini_set( 'error_log', $log_path );
$threw = false;
try {
	$cli->work( array(), array() );
} catch ( Durable_Job_Runner_Trigger_WP_CLI_Error $error ) {
	$threw = true;
}
ini_set( 'error_log', (string) $previous_log );
$log_text = is_string( $log_path ) ? (string) file_get_contents( $log_path ) : '';
if ( is_string( $log_path ) ) {
	unlink( $log_path );
}
$cli_lock_events = $GLOBALS['durable_job_trigger_cli_events'];
$wanted_ts = (int) strtotime( '2026-08-25 12:01:00 UTC' );
durable_job_trigger_assert( $threw && 1 === count( WP_CLI::$errors ) && false !== strpos( WP_CLI::$errors[0], 'could not schedule a continuation event' ) && false !== strpos( $log_text, 'could not schedule a continuation event' ) && array() === WP_CLI::$lines && array( 'schedule:' . $wanted_ts, 'schedule_failed:' . $wanted_ts ) === $events && false === $cli_pending && 2 === count( $cli_lock_events ) && 'release_lock' === $cli_lock_events[1], 'jobs work must exit with an error when its continuation cannot be scheduled and release its lock.' );
$GLOBALS['durable_job_trigger_schedule_fail'] = 0;

// jobs work prints the reason code of an unavailable run.
$events = array();
$cli_pending = false;
$cli_scheduler = durable_job_trigger_fixture( true, true, false, null, $now_ts, $events, $cli_pending );
$cli_unavailable_store = new Durable_Job_Runner_Trigger_Test_Store();
$cli_unavailable_store->pending = array( 'schema_version' => 1, 'state' => 'unavailable', 'available_at' => null, 'reason_code' => 'transient_failure' );
$cli_unavailable_runner = new Free_Library_Durable_Job_Runner(
	$cli_unavailable_store,
	static function ( array $job ): array {
		return array( 'schema_version' => 1, 'state' => 'failed', 'job_envelope' => null, 'reason_code' => 'invalid_request' );
	},
	array( 'blob_cleanup' ),
	static function () use ( $now_ts ): float {
		return (float) $now_ts;
	},
	array( 'seconds' => 20, 'memory_bytes' => 1000000 ),
	array( $cli_scheduler, 'arm_fallback' ),
	static function (): int {
		return 10;
	}
);
$GLOBALS['durable_job_trigger_cli_events'] = array();
$cli = new Free_Library_Jobs_CLI( $cli_unavailable_runner, $cli_scheduler );
WP_CLI::$lines  = array();
WP_CLI::$errors = array();
$threw = false;
try {
	$cli->work( array(), array() );
} catch ( Durable_Job_Runner_Trigger_WP_CLI_Error $error ) {
	$threw = true;
}
$cli_lock_events = $GLOBALS['durable_job_trigger_cli_events'];
durable_job_trigger_assert( $threw && 1 === count( WP_CLI::$errors ) && 'The durable job worker did not complete a run (transient_failure).' === WP_CLI::$errors[0] && array() === WP_CLI::$lines && array( 'schedule:' . ( $now_ts + 300 ) ) === $events && $now_ts + 300 === $cli_pending && 2 === count( $cli_lock_events ) && 'release_lock' === $cli_lock_events[1], 'jobs work must print the reason code of an unavailable run.' );

// jobs work logs a failed retry schedule after a thrown run and preserves the
// original exception.
$events = array();
$cli_pending = false;
$cli_scheduler = durable_job_trigger_fixture( true, true, false, null, $now_ts, $events, $cli_pending );
$cli_throw_store = new Durable_Job_Runner_Trigger_Test_Store();
$cli_throw_store->throw_on_recovery = true;
$cli_throw_runner = new Free_Library_Durable_Job_Runner(
	$cli_throw_store,
	static function ( array $job ): array {
		return array( 'schema_version' => 1, 'state' => 'failed', 'job_envelope' => null, 'reason_code' => 'invalid_request' );
	},
	array( 'blob_cleanup' ),
	static function () use ( $now_ts ): float {
		return (float) $now_ts;
	},
	array( 'seconds' => 20, 'memory_bytes' => 1000000 ),
	array( $cli_scheduler, 'arm_fallback' ),
	static function (): int {
		return 10;
	}
);
$GLOBALS['durable_job_trigger_schedule_fail'] = 1;
$GLOBALS['durable_job_trigger_cli_events']     = array();
$cli = new Free_Library_Jobs_CLI( $cli_throw_runner, $cli_scheduler );
WP_CLI::$lines  = array();
WP_CLI::$errors = array();
$log_path = tempnam( sys_get_temp_dir(), 'fl-durable-runner-' );
$previous_log = ini_get( 'error_log' );
ini_set( 'error_log', $log_path );
$threw = false;
$caught = null;
try {
	$cli->work( array(), array() );
} catch ( RuntimeException $exception ) {
	$threw = true;
	$caught = $exception;
}
ini_set( 'error_log', (string) $previous_log );
$log_text = is_string( $log_path ) ? (string) file_get_contents( $log_path ) : '';
if ( is_string( $log_path ) ) {
	unlink( $log_path );
}
$cli_lock_events = $GLOBALS['durable_job_trigger_cli_events'];
durable_job_trigger_assert( $threw && $caught instanceof RuntimeException && 'private store failure' === $caught->getMessage() && array( 'schedule:' . $retry_fail_ts, 'schedule_failed:' . $retry_fail_ts ) === $events && false === $cli_pending && false !== strpos( $log_text, 'pass was unavailable (exception)' ) && false !== strpos( $log_text, 'could not schedule a continuation event.' ) && 2 === count( $cli_lock_events ) && 'release_lock' === $cli_lock_events[1], 'jobs work must log a failed retry schedule after a thrown run and preserve the original exception.' );
$GLOBALS['durable_job_trigger_schedule_fail'] = 0;

// The memory budget counts from what WordPress uses before the first job, so a large site can still claim one.
$mib = 1048576;
foreach (
	array(
		array( '-1', 215 * $mib, 343 * $mib ),
		array( '', 215 * $mib, 343 * $mib ),
		array( 'unreadable', 40 * $mib, 168 * $mib ),
		array( '256M', 56 * $mib, 156 * $mib ),
		array( '1G', 24 * $mib, 524 * $mib ),
		array( '131072K', 100 * $mib, 114 * $mib ),
	) as list( $memory_limit, $memory_used, $memory_budget )
) {
	durable_job_trigger_assert( $memory_budget === Free_Library_Durable_Job_Runner_Trigger::memory_budget_bytes( $memory_limit, $memory_used ), 'The memory budget must be what is used at the start plus the allowance (' . $memory_limit . ').' );
}
durable_job_trigger_assert( Free_Library_Durable_Job_Runner_Trigger::memory_budget_bytes() > memory_get_usage( true ), 'A run that has just started must have memory left for a job.' );

fwrite( STDOUT, "durable job runner trigger and CLI tests passed\n" );

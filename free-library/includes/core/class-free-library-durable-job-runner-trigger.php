<?php
/**
 * Lazy runtime trigger for the durable-job runner.
 *
 * Bootstrap registers only the WP-Cron listener; the store, registry, executor
 * and runner are composed inside the callback and only when the source schema
 * is installed and verified at version 14.  The WP-CLI jobs commands compose
 * the same objects through this class.
 *
 * @package Free_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Durable_Job_Runner' ) ) {
	require_once __DIR__ . '/class-free-library-durable-job-runner.php';
}
if ( ! interface_exists( 'Free_Library_Durable_Job_Handler' ) ) {
	require_once __DIR__ . '/interface-free-library-durable-job-handler.php';
}
if ( ! class_exists( 'Free_Library_Durable_Job_Handler_Registry' ) ) {
	require_once __DIR__ . '/class-free-library-durable-job-handler-registry.php';
}
if ( ! class_exists( 'Free_Library_Durable_Job_Database_Store' ) ) {
	require_once __DIR__ . '/class-free-library-durable-job-database-store.php';
}
if ( ! class_exists( 'Free_Library_Durable_Job_Executor' ) ) {
	require_once __DIR__ . '/class-free-library-durable-job-executor.php';
}
if ( ! class_exists( 'Free_Library_Source_Composition' ) ) {
	require_once __DIR__ . '/class-free-library-source-composition.php';
}

/**
 * Compose and run the bounded durable-job worker on demand.
 */
final class Free_Library_Durable_Job_Runner_Trigger {
	/**
	 * Read-only schema proof.
	 *
	 * @var callable
	 */
	private $schema_ready;

	/**
	 * Runner factory receiving the budget in seconds and the fallback armer.
	 *
	 * @var callable
	 */
	private $compose_runner;

	/**
	 * Non-blocking advisory lock acquisition.
	 *
	 * @var callable
	 */
	private $acquire_lock;

	/**
	 * Advisory lock release.
	 *
	 * @var callable
	 */
	private $release_lock;

	/**
	 * Pending runner event timestamp, or false when none is pending.
	 *
	 * @var callable
	 */
	private $next_scheduled;

	/**
	 * Single-event scheduler receiving a UTC Unix timestamp.
	 *
	 * @var callable
	 */
	private $schedule;

	/**
	 * Single-event unscheduler receiving the pending UTC Unix timestamp.
	 *
	 * @var callable
	 */
	private $unschedule;

	/**
	 * Current UTC Unix timestamp.
	 *
	 * @var callable
	 */
	private $now;

	/**
	 * Tick budget in seconds.
	 *
	 * @var int
	 */
	private $budget_seconds;

	/**
	 * Capture the explicit trigger ports and budget.
	 *
	 * @param callable $schema_ready   Callable returning whether the source schema is ready.
	 * @param callable $compose_runner Callable receiving the budget and fallback armer, returning a runner or null.
	 * @param callable $acquire_lock   Callable returning whether the tick lock was acquired.
	 * @param callable $release_lock   Callable releasing the tick lock.
	 * @param callable $next_scheduled Pending cron event timestamp, or false when none.
	 * @param callable $schedule       Callable scheduling one event at a timestamp.
	 * @param callable $unschedule     Callable unscheduling the pending event at its timestamp.
	 * @param callable $now            Callable returning the current UTC Unix timestamp.
	 * @param int      $budget_seconds Tick time budget in seconds.
	 * @throws InvalidArgumentException Invalid budget.
	 */
	public function __construct( callable $schema_ready, callable $compose_runner, callable $acquire_lock, callable $release_lock, callable $next_scheduled, callable $schedule, callable $unschedule, callable $now, int $budget_seconds ) {
		if ( $budget_seconds < Free_Library_Durable_Job_Runner::MIN_BUDGET_SECONDS || $budget_seconds > Free_Library_Durable_Job_Runner::MAX_BUDGET_SECONDS ) {
			throw new InvalidArgumentException( 'Invalid durable job trigger budget.' );
		}
		$this->schema_ready   = $schema_ready;
		$this->compose_runner = $compose_runner;
		$this->acquire_lock   = $acquire_lock;
		$this->release_lock   = $release_lock;
		$this->next_scheduled = $next_scheduled;
		$this->schedule       = $schedule;
		$this->unschedule     = $unschedule;
		$this->now            = $now;
		$this->budget_seconds = $budget_seconds;
	}

	/**
	 * Register only the WP-Cron listeners.  They compose nothing until they run
	 * and the source schema is verified.
	 *
	 * @return void
	 */
	public static function register_hooks(): void {
		add_action( 'free_library_run_durable_jobs', array( __CLASS__, 'cron_tick' ) );
		add_action( 'free_library_scan_source', array( __CLASS__, 'scan_tick' ) );
	}

	/**
	 * WP-Cron callback for the timed scan of one source.
	 *
	 * @param mixed $source_id Source UUID, the event's only argument.
	 * @return void
	 */
	public static function scan_tick( $source_id = null ): void {
		if ( ! is_string( $source_id ) ) {
			return;
		}
		try {
			require_once dirname( __DIR__ ) . '/services/class-free-library-source-service.php';
			( new Free_Library_Source_Service() )->scan_on_schedule( $source_id );
		} catch ( Throwable $exception ) {
			// A timed scan must not abort the rest of WP-Cron or emit details.
			return;
		}
	}

	/**
	 * WP-Cron callback for the durable job runner.
	 *
	 * @return void
	 */
	public static function cron_tick(): void {
		try {
			self::production()->tick();
		} catch ( Throwable $exception ) {
			// A cron tick must not abort the rest of WP-Cron or emit details.
			return;
		}
	}

	/**
	 * Run one bounded tick when the schema is ready and the tick lock is free.
	 * The lock stays held through execution and settlement. The runner arms
	 * the fallback through the supplied callable only when work is due before
	 * its first claim. A tick that cannot take the lock still re-arms the
	 * fallback before returning.
	 *
	 * @return bool Whether scheduling completed without a failed operation.
	 */
	public function tick(): bool {
		if ( ! call_user_func( $this->schema_ready ) ) {
			return true;
		}
		if ( ! call_user_func( $this->acquire_lock ) ) {
			return $this->finish_scheduling( $this->arm_fallback() );
		}
		try {
			$schedule_ok = true;
			$runner      = call_user_func( $this->compose_runner, $this->budget_seconds, array( $this, 'arm_fallback' ) );
			if ( $runner instanceof Free_Library_Durable_Job_Runner ) {
				try {
					$result = $runner->run( array( 'schema_version' => Free_Library_Durable_Job_Runner::SCHEMA_VERSION ) );
				} catch ( Throwable $exception ) {
					// WordPress removed this event before calling the tick, so a
					// run that throws before arming its fallback would leave no
					// later run: schedule the bounded retry first and report a
					// failed schedule before propagating the original exception.
					$this->finish_scheduling( $this->schedule_retry( 'exception' ) );
					throw $exception;
				}
				if ( Free_Library_Durable_Job_Runner::SCHEMA_VERSION === ( $result['schema_version'] ?? null ) ) {
					if ( 'unavailable' === ( $result['state'] ?? null ) ) {
						self::log_unavailable( $result['reason_code'] ?? null );
					}
					$schedule_ok = 'scheduling_failed' !== ( $result['reason_code'] ?? null );
					$schedule_ok = $this->settle_after_run( $result ) && $schedule_ok;
				}
			}
			return $this->finish_scheduling( $schedule_ok );
		} finally {
			call_user_func( $this->release_lock );
		}
	}

	/**
	 * Schedule the bounded retry after a run that threw, and log it.
	 *
	 * @param string $reason Fixed reason token for the log line.
	 * @return bool Whether the retry scheduling operation succeeded.
	 */
	public function schedule_retry( string $reason ): bool {
		self::log_unavailable( $reason );
		$now = call_user_func( $this->now );
		return $this->schedule_at( ( is_int( $now ) ? $now : time() ) + Free_Library_Durable_Job_Runner::PENDING_READ_RETRY_SECONDS );
	}

	/**
	 * Log one unavailable runner pass with its reason token, which is all an
	 * operator needs to find a pass that keeps failing (ADR-0176, decision 10).
	 *
	 * @param mixed $reason Reason code from the run result.
	 * @return void
	 */
	private static function log_unavailable( $reason ): void {
		$token = is_string( $reason ) && 1 === preg_match( '/^[a-z_]{1,64}$/D', $reason ) ? $reason : 'unknown';
		error_log( sprintf( 'Free Library durable job runner pass was unavailable (%s); it retries in %d seconds.', $token, Free_Library_Durable_Job_Runner::PENDING_READ_RETRY_SECONDS ) );
	}

	/**
	 * Ensure a fallback runner event is pending at or before now + lease + 30
	 * seconds when work is due before the first claim.
	 *
	 * @return bool Whether the fallback scheduling operation succeeded.
	 */
	public function arm_fallback(): bool {
		$now = call_user_func( $this->now );
		return $this->schedule_at( ( is_int( $now ) ? $now : time() ) + Free_Library_Durable_Job_Runner::FALLBACK_WAKE_SECONDS );
	}

	/**
	 * Settle the runner event after a returned run result while the lock is
	 * still held.
	 *
	 * An unavailable run schedules one 300-second retry; work remaining moves
	 * the event to its earliest time, clamped to now and pulled forward from
	 * any later pending event. When no work remains settlement does nothing
	 * and leaves the pending event alone. Moving a later event forward
	 * unschedules it first and restores its old timestamp if the replacement
	 * fails, though that restore can fail too.
	 *
	 * @param array<string,mixed> $result Returned run result.
	 * @return bool Whether every scheduling operation succeeded.
	 */
	public function settle_after_run( array $result ): bool {
		$now    = call_user_func( $this->now );
		$now_ts = is_int( $now ) ? $now : time();
		$state  = $result['state'] ?? null;
		if ( 'unavailable' === $state ) {
			return $this->schedule_at( $now_ts + Free_Library_Durable_Job_Runner::PENDING_READ_RETRY_SECONDS );
		}
		if ( 'ok' === $state && true === ( $result['work_remaining'] ?? null ) && is_string( $result['earliest_available_at'] ?? null ) ) {
			$timestamp = self::wake_timestamp( $result['earliest_available_at'], $now_ts );
			return null === $timestamp ? true : $this->schedule_at( $timestamp );
		}
		return true;
	}

	/**
	 * Report a scheduling failure when no runner event is pending at the end.
	 *
	 * @param bool $ok Whether all scheduling operations succeeded.
	 * @return bool The supplied success flag.
	 */
	public function finish_scheduling( bool $ok ): bool {
		if ( ! $ok && false === call_user_func( $this->next_scheduled ) ) {
			error_log( 'Free Library durable job runner could not schedule a continuation event.' );
		}
		return $ok;
	}

	/**
	 * Schedule the runner event at the wanted time, moving a later pending
	 * event forward, restoring a later event when the replacement fails,
	 * leaving any pending event at or before the wanted time, and treating a
	 * refused schedule as success when a pending event now sits at or before
	 * the wanted time.
	 *
	 * @param int $wanted Wanted UTC Unix timestamp.
	 * @return bool Whether scheduling succeeded.
	 */
	private function schedule_at( int $wanted ): bool {
		$pending = call_user_func( $this->next_scheduled );
		$action  = Free_Library_Durable_Job_Runner::schedule_action( $pending, $wanted );
		if ( 'schedule' === $action ) {
			if ( true === call_user_func( $this->schedule, $wanted ) ) {
				return true;
			}
			$current = call_user_func( $this->next_scheduled );
			return is_int( $current ) && $current <= $wanted;
		}
		if ( 'reschedule' === $action && is_int( $pending ) ) {
			if ( true !== call_user_func( $this->unschedule, $pending ) ) {
				return false;
			}
			if ( true === call_user_func( $this->schedule, $wanted ) ) {
				return true;
			}
			$current = call_user_func( $this->next_scheduled );
			if ( is_int( $current ) && $current <= $wanted ) {
				return true;
			}
			call_user_func( $this->schedule, $pending );
			return false;
		}
		return true;
	}

	/**
	 * Check the production source-schema readiness report.
	 *
	 * @return bool Whether the source schema is verified at version 14.
	 */
	public static function source_schema_ready(): bool {
		try {
			$report = Free_Library_Source_Boundary_Migration::verify();
		} catch ( Throwable $exception ) {
			return false;
		}
		return Free_Library_Durable_Job_Runner::schema_report_ready( $report );
	}

	/**
	 * Compose the production runner for one worker invocation.
	 *
	 * @param int      $seconds         Budget in seconds.
	 * @param callable $ensure_fallback Callable ensuring the fallback event.
	 * @return Free_Library_Durable_Job_Runner|null Runner, or null when the database port is unavailable.
	 */
	public static function compose_runner( int $seconds, callable $ensure_fallback ): ?Free_Library_Durable_Job_Runner {
		$composed = self::compose_store_and_registry();
		if ( null === $composed ) {
			return null;
		}
		$executor = new Free_Library_Durable_Job_Executor( $composed['store'], $composed['registry'] );
		return new Free_Library_Durable_Job_Runner(
			$composed['store'],
			$executor,
			$composed['registry']->claimable_kinds(),
			static function (): float {
				return microtime( true );
			},
			array(
				'seconds'      => $seconds,
				'memory_bytes' => self::memory_budget_bytes(),
			),
			$ensure_fallback
		);
	}

	/**
	 * Compose the production store for a bounded status read.
	 *
	 * @return Free_Library_Durable_Job_Database_Store|null Store, or null when the database port is unavailable.
	 */
	public static function compose_store(): ?Free_Library_Durable_Job_Database_Store {
		$composed = self::compose_store_and_registry();
		return null === $composed ? null : $composed['store'];
	}

	/**
	 * The explicit list of handler factories for the runner's registry.
	 *
	 * Each entry is a callable returning one Free_Library_Durable_Job_Handler.
	 * The discovery handler is registered even when no source roots are
	 * defined, so queued jobs fail their sessions with a plain reason rather
	 * than being stranded without a handler.
	 *
	 * @param callable $enqueue Enqueue port for chained discovery slices.
	 * @return array<int,callable>
	 */
	public static function handler_factories( callable $enqueue ): array {
		return array(
			static function () use ( $enqueue ): Free_Library_Durable_Job_Handler {
				if ( ! class_exists( 'Free_Library_Source_Composition', false ) ) {
					require_once __DIR__ . '/class-free-library-source-composition.php';
				}
				return Free_Library_Source_Composition::discovery_handler( $enqueue, self::memory_budget_bytes() );
			},
			static function () use ( $enqueue ): Free_Library_Durable_Job_Handler {
				if ( ! class_exists( 'Free_Library_Source_Composition', false ) ) {
					require_once __DIR__ . '/class-free-library-source-composition.php';
				}
				return Free_Library_Source_Composition::analysis_handler( $enqueue, self::memory_budget_bytes() );
			},
			static function () use ( $enqueue ): Free_Library_Durable_Job_Handler {
				if ( ! class_exists( 'Free_Library_Source_Composition', false ) ) {
					require_once __DIR__ . '/class-free-library-source-composition.php';
				}
				return Free_Library_Source_Composition::matching_handler( $enqueue, self::memory_budget_bytes() );
			},
			static function () use ( $enqueue ): Free_Library_Durable_Job_Handler {
				if ( ! class_exists( 'Free_Library_Source_Composition', false ) ) {
					require_once __DIR__ . '/class-free-library-source-composition.php';
				}
				return Free_Library_Source_Composition::apply_handler( $enqueue, self::memory_budget_bytes() );
			},
			static function () use ( $enqueue ): Free_Library_Durable_Job_Handler {
				if ( ! class_exists( 'Free_Library_Source_Composition', false ) ) {
					require_once __DIR__ . '/class-free-library-source-composition.php';
				}
				return Free_Library_Source_Composition::reconciliation_handler( $enqueue, self::memory_budget_bytes() );
			},
			static function () use ( $enqueue ): Free_Library_Durable_Job_Handler {
				if ( ! class_exists( 'Free_Library_Source_Composition', false ) ) {
					require_once __DIR__ . '/class-free-library-source-composition.php';
				}
				return Free_Library_Source_Composition::enrichment_handler( $enqueue, self::memory_budget_bytes() );
			},
			static function () use ( $enqueue ): Free_Library_Durable_Job_Handler {
				if ( ! class_exists( 'Free_Library_Source_Composition', false ) ) {
					require_once __DIR__ . '/class-free-library-source-composition.php';
				}
				return Free_Library_Source_Composition::import_handler( $enqueue, self::memory_budget_bytes() );
			},
			static function () use ( $enqueue ): Free_Library_Durable_Job_Handler {
				if ( ! class_exists( 'Free_Library_Source_Composition', false ) ) {
					require_once __DIR__ . '/class-free-library-source-composition.php';
				}
				return Free_Library_Source_Composition::removal_handler( $enqueue, self::memory_budget_bytes() );
			},
			static function () use ( $enqueue ): Free_Library_Durable_Job_Handler {
				if ( ! class_exists( 'Free_Library_Source_Composition', false ) ) {
					require_once __DIR__ . '/class-free-library-source-composition.php';
				}
				return Free_Library_Source_Composition::copy_handler( $enqueue, self::memory_budget_bytes() );
			},
			static function () use ( $enqueue ): Free_Library_Durable_Job_Handler {
				if ( ! class_exists( 'Free_Library_Source_Composition', false ) ) {
					require_once __DIR__ . '/class-free-library-source-composition.php';
				}
				return Free_Library_Source_Composition::people_lookup_handler( $enqueue, self::memory_budget_bytes() );
			},
		);
	}

	/**
	 * Compose the database store and its explicit registry when the database
	 * port is present.
	 *
	 * The store is constructed first with an empty registry; the registry is
	 * then populated with handler factories that receive the store's enqueue
	 * method, breaking the store-to-registry-to-handler cycle without global
	 * state.
	 *
	 * @return array{store:Free_Library_Durable_Job_Database_Store,registry:Free_Library_Durable_Job_Handler_Registry}|null
	 */
	private static function compose_store_and_registry(): ?array {
		global $wpdb;
		if ( ! is_object( $wpdb ) || ! isset( $wpdb->prefix ) || ! is_string( $wpdb->prefix ) || '' === $wpdb->prefix ) {
			return null;
		}
		$registry = new Free_Library_Durable_Job_Handler_Registry();
		$store    = new Free_Library_Durable_Job_Database_Store(
			$wpdb,
			$wpdb->prefix,
			$registry,
			static function (): array {
				return Free_Library_Source_Boundary_Migration::verify_for_worker();
			}
		);
		$enqueue  = static function ( array $command ) use ( $store ): array {
			return $store->enqueue( $command );
		};
		foreach ( self::handler_factories( $enqueue ) as $factory ) {
			$registry->add( $factory() );
		}
		return array(
			'store'    => $store,
			'registry' => $registry,
		);
	}

	/**
	 * Compute the memory a run may reach, from the PHP memory limit and what is in use already.
	 *
	 * A site with many plugins can use well over 128 MiB before the first job, so
	 * the budget counts from there: half of what the limit leaves, or 128 MiB more
	 * where PHP has no limit, as under WP-CLI. A budget counted from zero was spent
	 * at once on such a site, and no job was ever taken.
	 *
	 * @param string|null $memory_limit PHP memory limit; the current one when null.
	 * @param int|null    $used         Bytes in use; the current ones when null.
	 * @return int Memory budget in bytes, as total use of the process.
	 */
	public static function memory_budget_bytes( ?string $memory_limit = null, ?int $used = null ): int {
		$raw       = trim( $memory_limit ?? (string) ini_get( 'memory_limit' ) );
		$used      = $used ?? memory_get_usage( true );
		$unlimited = $used + Free_Library_Durable_Job_Runner::DEFAULT_MEMORY_BYTES;
		if ( '' === $raw || '-1' === $raw || 1 !== preg_match( '/^([0-9]+)\s*([kKmMgG])?$/', $raw, $matches ) ) {
			return $unlimited;
		}
		$bytes = (int) $matches[1];
		$unit  = strtolower( $matches[2] ?? '' );
		if ( 'g' === $unit ) {
			$bytes *= 1073741824;
		} elseif ( 'm' === $unit ) {
			$bytes *= 1048576;
		} elseif ( 'k' === $unit ) {
			$bytes *= 1024;
		}
		if ( $bytes < 2 ) {
			return $unlimited;
		}
		return $used + intdiv( max( 0, $bytes - $used ), 2 );
	}

	/**
	 * Build the production trigger wiring.
	 *
	 * @return self Production trigger.
	 */
	public static function production(): self {
		return new self(
			static function (): bool {
				return self::source_schema_ready();
			},
			static function ( int $seconds, callable $ensure_fallback ): ?Free_Library_Durable_Job_Runner {
				return self::compose_runner( $seconds, $ensure_fallback );
			},
			static function (): bool {
				return self::acquire_run_lock();
			},
			static function (): void {
				self::release_run_lock();
			},
			static function () {
				return self::cron_event_timestamp();
			},
			static function ( int $timestamp ): bool {
				return self::schedule_cron_event( $timestamp );
			},
			static function ( int $timestamp ): bool {
				return self::unschedule_cron_event( $timestamp );
			},
			static function (): int {
				return time();
			},
			Free_Library_Durable_Job_Runner::TICK_BUDGET_SECONDS
		);
	}

	/**
	 * Convert the earliest pending UTC timestamp into the cron schedule time,
	 * clamped to now when it is already past.
	 *
	 * @param string $available_at Earliest pending `Y-m-d H:i:s` UTC timestamp.
	 * @param int    $now          Current UTC Unix timestamp.
	 * @return int|null Schedule timestamp, or null when the timestamp is malformed.
	 */
	private static function wake_timestamp( string $available_at, int $now ): ?int {
		try {
			$date   = DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $available_at, new DateTimeZone( 'UTC' ) );
			$errors = DateTimeImmutable::getLastErrors();
		} catch ( Throwable $exception ) {
			return null;
		}
		if ( false === $date || ( false !== $errors && ( 0 !== $errors['warning_count'] || 0 !== $errors['error_count'] ) ) || $date->format( 'Y-m-d H:i:s' ) !== $available_at ) {
			return null;
		}
		$timestamp = $date->getTimestamp();
		return $timestamp > $now ? $timestamp : $now;
	}

	/**
	 * Return the pending runner cron event timestamp, or false when none.
	 *
	 * @return int|false
	 */
	private static function cron_event_timestamp() {
		return function_exists( 'wp_next_scheduled' ) ? wp_next_scheduled( Free_Library_Durable_Job_Runner::CRON_HOOK ) : false;
	}

	/**
	 * Schedule one runner cron event at the supplied UTC Unix timestamp.
	 *
	 * @param int $timestamp UTC Unix timestamp.
	 * @return bool Whether WordPress accepted the schedule call.
	 */
	private static function schedule_cron_event( int $timestamp ): bool {
		if ( ! function_exists( 'wp_schedule_single_event' ) ) {
			return false;
		}
		return true === wp_schedule_single_event( $timestamp, Free_Library_Durable_Job_Runner::CRON_HOOK );
	}

	/**
	 * Unschedule the pending runner cron event at its exact timestamp.
	 *
	 * @param int $timestamp Pending event UTC Unix timestamp.
	 * @return bool Whether WordPress accepted the unschedule call.
	 */
	private static function unschedule_cron_event( int $timestamp ): bool {
		if ( ! function_exists( 'wp_unschedule_event' ) ) {
			return false;
		}
		return true === wp_unschedule_event( $timestamp, Free_Library_Durable_Job_Runner::CRON_HOOK );
	}

	/**
	 * Return the site-scoped advisory lock name for the tick lock.
	 *
	 * GET_LOCK names are server-wide, so the site table prefix, database name
	 * and current blog scope the name, following the existing plugin helpers.
	 *
	 * @param object $database Database port.
	 * @return string|null Bounded lock name, or null when the prefix is invalid.
	 */
	private static function lock_name( object $database ): ?string {
		$properties = get_object_vars( $database );
		$prefix     = $properties['prefix'] ?? null;
		if ( ! is_string( $prefix ) || '' === $prefix || 1 !== preg_match( '/^[A-Za-z0-9_]+$/D', $prefix ) ) {
			return null;
		}
		$database_name = defined( 'DB_NAME' ) ? (string) DB_NAME : '';
		$blog          = function_exists( 'get_current_blog_id' ) ? (string) get_current_blog_id() : '0';
		return 'free_library_durable_jobs_' . substr( hash( 'sha256', $database_name . '|' . $prefix . '|' . $blog ), 0, 24 );
	}

	/**
	 * Acquire the non-blocking tick advisory lock.
	 *
	 * @param int $timeout Wait timeout in seconds.
	 * @return bool Whether this connection holds the lock.
	 */
	private static function acquire_run_lock( int $timeout = 0 ): bool {
		global $wpdb;
		if ( ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_var' ) || ! method_exists( $wpdb, 'prepare' ) ) {
			return false;
		}
		$name = self::lock_name( $wpdb );
		if ( null === $name ) {
			return false;
		}
		try {
			$locked = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $name, max( 0, $timeout ) ) );
		} catch ( Throwable $exception ) {
			return false;
		}
		return '1' === (string) $locked;
	}

	/**
	 * Acquire the shared runner lock for a CLI worker, waiting up to 60 seconds.
	 *
	 * @return bool Whether this connection holds the lock.
	 */
	public static function acquire_worker_lock(): bool {
		return self::acquire_run_lock( 60 );
	}

	/**
	 * Release the shared runner lock for a CLI worker.
	 *
	 * @return void
	 */
	public static function release_worker_lock(): void {
		self::release_run_lock();
	}

	/**
	 * Release the tick advisory lock on the current connection.
	 *
	 * @return void
	 */
	private static function release_run_lock(): void {
		global $wpdb;
		if ( ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_var' ) || ! method_exists( $wpdb, 'prepare' ) ) {
			return;
		}
		$name = self::lock_name( $wpdb );
		if ( null === $name ) {
			return;
		}
		try {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) );
		} catch ( Throwable $exception ) {
			// MySQL releases named locks with the connection.
			return;
		}
	}
}

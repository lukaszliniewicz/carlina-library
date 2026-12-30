<?php
/**
 * Durable job that makes drafts of accepted proposals and takes them back.
 *
 * One slice goes through the works of a source that wait, one at a time. The
 * reservations say what waits, so the job carries no cursor, and it looks again
 * before it ends so that a decision taken meanwhile is carried out. A paused
 * source or a newer configuration does not stop it: every file is checked for
 * itself.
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

/**
 * Execute one bounded source_apply durable-job slice.
 */
final class Free_Library_Source_Apply_Job_Handler implements Free_Library_Durable_Job_Handler {
	use Free_Library_Source_Job;

	const SCHEMA_VERSION             = 1;
	const JOB_KIND                   = 'source_apply';
	const MAX_ATTEMPTS               = 5;
	const BATCH_LIMIT                = 20;
	const SLICE_BUDGET_SECONDS       = 15.0;
	const RETRY_DELAY_SECONDS        = 5;
	const DEFAULT_MEMORY_BYTES       = 134217728;
	const FAILURE_FINGERPRINT_DOMAIN = 'free-library/source-apply-failure/v1';

	/**
	 * Protected store of the reservations.
	 *
	 * @var object
	 */
	private $apply_store;

	/**
	 * Returns the draft service for one slice.
	 *
	 * @var callable
	 */
	private $drafts;

	/**
	 * Called with a source of which nothing is left to add.
	 *
	 * @var callable|null
	 */
	private $added;

	/**
	 * Capture the ports and the slice budget.
	 *
	 * @param object        $source_registry     Source registry exposing read_configuration().
	 * @param object        $apply_store         Protected apply store.
	 * @param callable      $drafts              Returns the draft service. Called when a work waits.
	 * @param callable      $enqueue             Callable enqueueing one durable job command.
	 * @param callable|null $clock               Clock returning Unix seconds.
	 * @param callable|null $memory_usage        Memory-usage port returning bytes.
	 * @param int|null      $memory_budget_bytes Memory budget in bytes.
	 * @param callable|null $added               Called with the uuid of a source of which nothing is left to add.
	 * @throws InvalidArgumentException When a dependency or budget is invalid.
	 */
	public function __construct( object $source_registry, object $apply_store, callable $drafts, callable $enqueue, ?callable $clock = null, ?callable $memory_usage = null, ?int $memory_budget_bytes = null, ?callable $added = null ) {
		if ( ! method_exists( $apply_store, 'pending' ) ) {
			throw new InvalidArgumentException( 'Invalid source apply handler dependency.' );
		}
		// The draft service checks each file through its own ports.
		$this->set_job_ports( null, $source_registry, $enqueue, $clock, $memory_usage, $memory_budget_bytes );
		$this->apply_store = $apply_store;
		$this->drafts      = $drafts;
		$this->added       = $added;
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
	 * Build one source_apply command. Each has a run of its own, so that one
	 * enqueued after another has ended is a new job.
	 *
	 * @param string $source_id  Source UUID.
	 * @param int    $generation Current source generation.
	 * @return array<string,mixed>|null Command envelope or null when invalid.
	 */
	public static function build_command( string $source_id, int $generation ): ?array {
		$payload = array(
			'schema_version' => self::SCHEMA_VERSION,
			'run_id'         => 'run_' . bin2hex( random_bytes( 16 ) ),
			'batch_limit'    => self::BATCH_LIMIT,
		);
		return self::command_envelope( self::JOB_KIND, $source_id, $generation, $payload, self::MAX_ATTEMPTS );
	}

	/**
	 * Execute one bounded slice.
	 *
	 * A work that fails does not hold up the others: a slice in which anything
	 * moved is followed by the next, and only one in which nothing did is
	 * tried again later.
	 *
	 * @param array<string,mixed> $job_envelope Claimed durable job envelope.
	 * @return array<string,mixed>
	 */
	public function handle( array $job_envelope ): array {
		$envelope = self::open_envelope( $job_envelope, self::JOB_KIND, array( 'schema_version', 'run_id', 'batch_limit' ) );
		if ( null === $envelope ) {
			return $this->fail_result( 'invalid_envelope' );
		}
		$source_uuid = $envelope['source_id'];
		$started_at  = $this->now_seconds();
		if ( null === $started_at ) {
			return $this->retry_result( 'clock_unavailable' );
		}
		$drafts = null;
		$seen   = array();
		$failed = null;
		$moved  = false;
		while ( true ) {
			$works = $this->apply_store->pending( $source_uuid, $seen, $envelope['payload']['batch_limit'] );
			if ( null === $works ) {
				return $this->retry_result( 'read_failed' );
			}
			if ( array() === $works ) {
				if ( null === $failed ) {
					if ( null !== $this->added ) {
						call_user_func( $this->added, $source_uuid );
					}
					return $this->complete_result();
				}
				return $moved ? $this->enqueue_next_slice( $source_uuid ) : $this->retry_result( $failed );
			}
			foreach ( $works as $work ) {
				$seen[]   = $work['id'];
				$drafts ??= call_user_func( $this->drafts );
				$outcome = $drafts->run( $work['id'] );
				if ( 'retry' === $outcome['state'] || 'unfinished' === $outcome['state'] ) {
					$failed = $outcome['reason'];
				}
				$moved = $moved || 'done' === $outcome['state'] || 'unfinished' === $outcome['state'];
				if ( $this->budget_spent( $started_at ) ) {
					return null === $failed || $moved ? $this->enqueue_next_slice( $source_uuid ) : $this->retry_result( $failed );
				}
			}
		}
	}

	/**
	 * Enqueue the slice that goes on, on the source's current generation.
	 *
	 * @param string $source_uuid Source UUID.
	 * @return array<string,mixed> Handler result.
	 */
	private function enqueue_next_slice( string $source_uuid ): array {
		try {
			$read       = $this->source_registry->read_configuration(
				array(
					'schema_version' => 1,
					'source_id'      => $source_uuid,
				)
			);
			$generation = 'ok' === ( $read['state'] ?? null ) ? $read['source']['configuration_generation'] : 0;
			$command    = self::build_command( $source_uuid, (int) $generation );
			$result     = null === $command ? null : call_user_func( $this->enqueue, $command );
		} catch ( Throwable $exception ) {
			$result = null;
		}
		if ( is_array( $result ) && 'ok' === ( $result['state'] ?? null ) && 'accepted' === ( $result['reason_code'] ?? null ) ) {
			return $this->complete_result();
		}
		return $this->retry_result( 'enqueue_failed' );
	}
}

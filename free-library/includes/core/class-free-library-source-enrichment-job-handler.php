<?php
/**
 * Durable job that looks up the DOIs and ISBNs of a source's proposals.
 *
 * Only for a source whose switch is on. It asks for one identifier at a time
 * and keeps every answer, so that nothing is asked twice and a slice that is
 * repeated goes on where the last one stopped. A folder with a work that an
 * answer changes is flagged, and at the end a matching run groups it again.
 * Matching starts this job only while identifiers are left without an answer,
 * and every request leaves one, so the two end.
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
if ( ! class_exists( 'Free_Library_Source_Lookup_Rules', false ) ) {
	require_once __DIR__ . '/class-free-library-source-lookup-rules.php';
}
// The two jobs start each other; require_once ends the circle.
if ( ! class_exists( 'Free_Library_Source_Matching_Job_Handler', false ) ) {
	require_once __DIR__ . '/class-free-library-source-matching-job-handler.php';
}

/**
 * Execute one bounded source_enrichment durable-job slice.
 */
final class Free_Library_Source_Enrichment_Job_Handler implements Free_Library_Durable_Job_Handler {
	use Free_Library_Source_Job;

	const SCHEMA_VERSION             = 1;
	const JOB_KIND                   = 'source_enrichment';
	const MAX_ATTEMPTS               = 5;
	const BATCH_LIMIT                = 100;
	const SLICE_BUDGET_SECONDS       = 15.0;
	const RETRY_DELAY_SECONDS        = 5;
	const DEFAULT_MEMORY_BYTES       = 134217728;
	const FAILURE_FINGERPRINT_DOMAIN = 'free-library/source-enrichment-failure/v1';
	/** Longest a job sleeps; a service that wants longer is found busy again. */
	const LONGEST_DELAY = 86400;
	/** Seconds before a failed lookup is tried again; doubled each time. */
	const AGAIN_SECONDS = 86400;
	/** Name of the transient that holds until when a service is left alone, before its name. */
	const WAIT_KEY = 'free_library_lookup_wait_';

	/**
	 * Lookup store.
	 *
	 * @var object
	 */
	private $store;

	/**
	 * Lookup client.
	 *
	 * @var object
	 */
	private $client;

	/**
	 * Reads until when a service is left alone, in Unix seconds.
	 *
	 * @var callable(string):int
	 */
	private $waiting;

	/**
	 * Notes until when a service is left alone.
	 *
	 * @var callable(string,int):void
	 */
	private $leave;

	/**
	 * Capture the ports and the slice budget.
	 *
	 * @param object                         $source_registry     Source registry exposing read_configuration().
	 * @param object                         $store               Lookup store.
	 * @param object                         $client              Lookup client.
	 * @param callable                       $enqueue             Callable enqueueing one durable job command.
	 * @param callable|null                  $clock               Clock returning Unix seconds.
	 * @param callable|null                  $memory_usage        Memory-usage port returning bytes.
	 * @param int|null                       $memory_budget_bytes Memory budget in bytes.
	 * @param callable(string):int|null      $waiting             Until when a service is left alone.
	 * @param callable(string,int):void|null $leave               Leaves a service alone until then.
	 * @throws InvalidArgumentException When a dependency or budget is invalid.
	 */
	public function __construct( object $source_registry, object $store, object $client, callable $enqueue, ?callable $clock = null, ?callable $memory_usage = null, ?int $memory_budget_bytes = null, ?callable $waiting = null, ?callable $leave = null ) {
		if ( ! method_exists( $store, 'proposals' ) || ! method_exists( $store, 'keep' ) || ! method_exists( $client, 'lookup' ) ) {
			throw new InvalidArgumentException( 'Invalid source enrichment handler dependency.' );
		}
		// The job reads no file, so it needs no source roots.
		$this->set_job_ports( null, $source_registry, $enqueue, $clock, $memory_usage, $memory_budget_bytes );
		$this->store   = $store;
		$this->client  = $client;
		$this->waiting = $waiting ?? static function ( string $service ): int {
			return (int) get_transient( self::WAIT_KEY . $service );
		};
		$this->leave   = $leave ?? static function ( string $service, int $until ): void {
			set_transient( self::WAIT_KEY . $service, $until, max( 1, $until - time() ) );
		};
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
	 * Build one source_enrichment command.
	 *
	 * @param string   $source_id  Source UUID.
	 * @param int      $generation Current source generation.
	 * @param string   $scan_id    Completed scan reference.
	 * @param string   $run_id     Name of this run; its matching run takes it too.
	 * @param int|null $after_id   Last proposal passed, or null for the first slice.
	 * @return array<string,mixed>|null Command envelope or null when invalid.
	 */
	public static function build_command( string $source_id, int $generation, string $scan_id, string $run_id, ?int $after_id = null ): ?array {
		if ( ! self::valid_scan_ref( $scan_id ) || 1 !== preg_match( '/^run_[0-9a-f]{32}$/D', $run_id ) || ( null !== $after_id && $after_id < 1 ) ) {
			return null;
		}
		$payload = array(
			'schema_version' => self::SCHEMA_VERSION,
			'scan_id'        => $scan_id,
			'cursor_id'      => null === $after_id ? null : 'proposal_' . $after_id,
			'run_id'         => $run_id,
			'batch_limit'    => self::BATCH_LIMIT,
		);
		return self::command_envelope( self::JOB_KIND, $source_id, $generation, $payload, self::MAX_ATTEMPTS );
	}

	/**
	 * Execute one bounded slice.
	 *
	 * @param array<string,mixed> $job_envelope Claimed durable job envelope.
	 * @return array<string,mixed>
	 */
	public function handle( array $job_envelope ): array {
		$envelope = self::open_envelope( $job_envelope, self::JOB_KIND, array( 'schema_version', 'scan_id', 'cursor_id', 'run_id', 'batch_limit' ) );
		if ( null === $envelope ) {
			return $this->fail_result( 'invalid_envelope' );
		}
		$cursor = $envelope['payload']['cursor_id'];
		$run_id = $envelope['payload']['run_id'];
		if ( ( null !== $cursor && ( ! is_string( $cursor ) || 1 !== preg_match( '/^proposal_[1-9][0-9]{0,15}$/D', $cursor ) ) ) || ! is_string( $run_id ) || 1 !== preg_match( '/^run_[0-9a-f]{32}$/D', $run_id ) ) {
			return $this->fail_result( 'invalid_envelope' );
		}
		$source_uuid = $envelope['source_id'];
		$generation  = $envelope['source_configuration_generation'];
		$scan_ref    = $envelope['payload']['scan_id'];

		$read = $this->read_source( $source_uuid, $generation );
		if ( isset( $read['retry'] ) ) {
			return $this->retry_result( $read['retry'] );
		}
		if ( isset( $read['refusal'] ) ) {
			return $this->fail_result( $read['refusal'] );
		}
		$source = $this->store->source( $source_uuid );
		if ( null === $source ) {
			return $this->retry_result( 'lookup_read_failed' );
		}
		$started_at = $this->now_seconds();
		if ( null === $started_at ) {
			return $this->retry_result( 'clock_unavailable' );
		}
		if ( ! $source['lookups'] ) {
			return $this->complete_result();
		}

		$from  = null === $cursor ? 0 : (int) substr( $cursor, strlen( 'proposal_' ) );
		$after = $from;
		$asked = array();
		while ( true ) {
			$page = $this->store->proposals( $source['id'], $after );
			if ( null === $page ) {
				return $this->retry_result( 'lookup_read_failed' );
			}
			if ( array() === $page ) {
				return $this->finish( $source['id'], $source_uuid, $generation, $scan_ref, $run_id );
			}
			foreach ( $page as $proposal ) {
				$work    = $proposal['work'];
				$answers = $this->store->answers_for( array( $work ) );
				if ( null === $answers ) {
					return $this->retry_result( 'lookup_read_failed' );
				}
				while ( true ) {
					$now        = (int) $this->now_seconds();
					$identifier = Free_Library_Source_Lookup_Rules::next( $work, $answers, $now );
					// One request each in a slice, whatever the answers look like.
					if ( null === $identifier || isset( $asked[ Free_Library_Source_Lookup_Rules::key( $identifier ) ] ) ) {
						break;
					}
					// Somebody may have turned the switch off meanwhile.
					$current = $this->store->source( $source_uuid );
					if ( null === $current ) {
						return $this->retry_result( 'lookup_read_failed' );
					}
					if ( ! $current['lookups'] ) {
						return $this->finish( $source['id'], $source_uuid, $generation, $scan_ref, $run_id );
					}
					$stopped = $this->ask( $identifier, $answers, $now );
					if ( null !== $stopped ) {
						return $stopped;
					}
					$asked[ Free_Library_Source_Lookup_Rules::key( $identifier ) ] = true;
					// This work has more to ask: the next slice takes it again. Only once this one has passed
					// another, or the next would have the same command, which the queue already holds.
					if ( $after > $from && $this->budget_spent( $started_at ) && null !== Free_Library_Source_Lookup_Rules::next( $work, $answers, $now ) ) {
						return $this->enqueue_command( self::build_command( $source_uuid, $generation, $scan_ref, $run_id, $after ) );
					}
				}
				if ( Free_Library_Source_Lookup_Rules::apply( $work, $answers ) !== $work && ! $this->store->flag( $proposal['id'] ) ) {
					return $this->retry_result( 'lookup_write_failed' );
				}
				$after = $proposal['id'];
				if ( $this->budget_spent( $started_at ) ) {
					return $this->enqueue_command( self::build_command( $source_uuid, $generation, $scan_ref, $run_id, $after ) );
				}
			}
		}
	}

	/**
	 * Ask for one identifier and keep what comes back.
	 *
	 * A service that asks to be left alone puts the whole job off.
	 *
	 * @param array{0:string,1:string}          $identifier Kind and identifier.
	 * @param array<string,array<string,mixed>> $answers    Answers by key; the new one is added.
	 * @param int                               $now        Unix seconds.
	 * @return array<string,mixed>|null A handler result that ends the slice, or null to go on.
	 */
	private function ask( array $identifier, array &$answers, int $now ): ?array {
		list( $kind, $value ) = $identifier;
		$until                = (int) call_user_func( $this->waiting, $kind );
		if ( $until > $now ) {
			return $this->retry_result( 'lookup_service_busy', min( self::LONGEST_DELAY, $until - $now ) );
		}
		$key      = Free_Library_Source_Lookup_Rules::key( $identifier );
		$answer   = $this->client->lookup( $kind, $value );
		$now      = max( $now, (int) $this->now_seconds() );
		$attempts = ( $answers[ $key ]['attempts'] ?? 0 ) + 1;
		$state    = 'busy' === $answer['state'] ? 'failed' : $answer['state'];
		$again    = null;
		if ( 'failed' === $state && $attempts < Free_Library_Source_Lookup_Rules::MAX_ATTEMPTS ) {
			$again = $now + ( 'busy' === $answer['state'] ? $answer['wait'] : self::AGAIN_SECONDS * ( 2 ** ( $attempts - 1 ) ) );
		}
		if ( $answer['wait'] > 0 ) {
			call_user_func( $this->leave, $kind, $now + $answer['wait'] );
		}
		if ( ! $this->store->keep( $identifier, $state, $answer['record'], $answer['provider'], $attempts, $now, $again ) ) {
			return $this->retry_result( 'lookup_write_failed' );
		}
		$answers[ $key ] = array(
			'state'        => $state,
			'record'       => $answer['record'] ?? array(),
			'attempts'     => $attempts,
			'try_again_at' => $again,
		);
		return 'busy' === $answer['state'] ? $this->retry_result( 'lookup_service_busy', min( self::LONGEST_DELAY, $answer['wait'] ) ) : null;
	}

	/**
	 * Start a matching run when a folder waits for it, and end.
	 *
	 * @param int    $source_id   Source id.
	 * @param string $source_uuid Source UUID.
	 * @param int    $generation  Source generation.
	 * @param string $scan_ref    Scan reference.
	 * @param string $run_id      Name of this run.
	 * @return array<string,mixed> Handler result.
	 */
	private function finish( int $source_id, string $source_uuid, int $generation, string $scan_ref, string $run_id ): array {
		$flagged = $this->store->has_flagged( $source_id );
		if ( null === $flagged ) {
			return $this->retry_result( 'lookup_read_failed' );
		}
		if ( ! $flagged ) {
			return $this->complete_result();
		}
		return $this->enqueue_command( Free_Library_Source_Matching_Job_Handler::build_command( $source_uuid, $generation, $scan_ref, null, Free_Library_Source_Matching_Job_Handler::FOLDERS_PER_PAGE, $run_id ) );
	}

	/**
	 * Enqueue a command and end the slice.
	 *
	 * @param array<string,mixed>|null $command Command.
	 * @return array<string,mixed> Handler result.
	 */
	private function enqueue_command( ?array $command ): array {
		if ( null === $command ) {
			return $this->fail_result( 'invalid_command' );
		}
		try {
			$result = call_user_func( $this->enqueue, $command );
		} catch ( Throwable $exception ) {
			return $this->retry_result( 'enqueue_failed' );
		}
		if ( is_array( $result ) && 'ok' === ( $result['state'] ?? null ) && 'accepted' === ( $result['reason_code'] ?? null ) ) {
			return $this->complete_result();
		}
		return $this->retry_result( 'enqueue_failed' );
	}
}

<?php
/**
 * Durable job that takes a marked source away.
 *
 * It takes back the drafts nobody has edited, deletes what the Library knows of
 * the source, and last the source itself. The job names no source, as its source
 * is gone when it ends: each slice takes the source that was marked first. A
 * source that is being removed has nothing else running for it, as one runner
 * works at a time.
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
if ( ! class_exists( 'Free_Library_Source_Owners', false ) ) {
	require_once dirname( __DIR__ ) . '/services/class-free-library-source-owners.php';
}

/**
 * Execute one bounded source_removal durable-job slice.
 */
final class Free_Library_Source_Removal_Job_Handler implements Free_Library_Durable_Job_Handler {
	use Free_Library_Source_Job;

	const SCHEMA_VERSION             = 1;
	const JOB_KIND                   = 'source_removal';
	const MAX_ATTEMPTS               = 5;
	const BATCH_LIMIT                = 100;
	const SLICE_BUDGET_SECONDS       = 15.0;
	const RETRY_DELAY_SECONDS        = 5;
	const DEFAULT_MEMORY_BYTES       = 134217728;
	const FAILURE_FINGERPRINT_DOMAIN = 'free-library/source-removal-failure/v1';

	/**
	 * Store of the removal.
	 *
	 * @var object
	 */
	private $store;

	/**
	 * Returns the draft service for one slice.
	 *
	 * @var callable
	 */
	private $drafts;

	/**
	 * Kept covers, with forget().
	 *
	 * @var object
	 */
	private $covers;

	/**
	 * Called with the uuid of a source that is gone.
	 *
	 * @var callable
	 */
	private $removed;

	/**
	 * Uploaded folders exposing remove(), or null where there are none.
	 *
	 * @var object|null
	 */
	private $uploads;

	/**
	 * Capture the ports and the slice budget.
	 *
	 * @param object        $source_registry     Source registry, which the job trait asks for.
	 * @param object        $store               Removal store.
	 * @param callable      $drafts              Returns the draft service. Called when a draft waits.
	 * @param object        $covers              Kept covers exposing forget().
	 * @param callable      $removed             Called with the uuid of a source that is gone.
	 * @param callable      $enqueue             Callable enqueueing one durable job command.
	 * @param callable|null $clock               Clock returning Unix seconds.
	 * @param callable|null $memory_usage        Memory-usage port returning bytes.
	 * @param int|null      $memory_budget_bytes Memory budget in bytes.
	 * @param object|null   $uploads             Uploaded folders exposing remove().
	 * @throws InvalidArgumentException When a dependency or budget is invalid.
	 */
	public function __construct( object $source_registry, object $store, callable $drafts, object $covers, callable $removed, callable $enqueue, ?callable $clock = null, ?callable $memory_usage = null, ?int $memory_budget_bytes = null, ?object $uploads = null ) {
		if ( ! method_exists( $store, 'next_source' ) || ! method_exists( $covers, 'forget' ) ) {
			throw new InvalidArgumentException( 'Invalid source removal handler dependency.' );
		}
		$this->set_job_ports( null, $source_registry, $enqueue, $clock, $memory_usage, $memory_budget_bytes );
		$this->store   = $store;
		$this->drafts  = $drafts;
		$this->covers  = $covers;
		$this->removed = $removed;
		$this->uploads = $uploads;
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
	 * Build one source_removal command. Each has a run of its own, so that one
	 * enqueued after another has ended is a new job.
	 *
	 * @return array<string,mixed>|null Command envelope or null when invalid.
	 */
	public static function build_command(): ?array {
		$command = array(
			'kind'                            => self::JOB_KIND,
			'payload_schema_version'          => self::SCHEMA_VERSION,
			'max_attempts'                    => self::MAX_ATTEMPTS,
			'source_id'                       => null,
			'source_configuration_generation' => null,
			'payload'                         => array(
				'schema_version' => self::SCHEMA_VERSION,
				'run_id'         => 'run_' . bin2hex( random_bytes( 16 ) ),
				'batch_limit'    => self::BATCH_LIMIT,
			),
		);
		$encoded = Free_Library_Source_Canonical_JSON::encode( $command );
		if ( 'accepted' !== ( $encoded['state'] ?? null ) || ! is_string( $encoded['fingerprint'] ?? null ) ) {
			return null;
		}
		return array(
			'schema_version'                  => 1,
			'kind'                            => $command['kind'],
			'payload_schema_version'          => $command['payload_schema_version'],
			'max_attempts'                    => $command['max_attempts'],
			'idempotency_fingerprint'         => $encoded['fingerprint'],
			'source_id'                       => null,
			'source_configuration_generation' => null,
			'payload'                         => $command['payload'],
		);
	}

	/**
	 * Execute one bounded slice.
	 *
	 * A draft that fails does not hold up the others, and after a few tries the
	 * draft service gives it up, so that it stays.
	 *
	 * @param array<string,mixed> $job_envelope Claimed durable job envelope.
	 * @return array<string,mixed>
	 */
	public function handle( array $job_envelope ): array {
		$limit = self::batch_limit( $job_envelope['command'] ?? null );
		if ( null === $limit ) {
			return $this->fail_result( 'invalid_envelope' );
		}
		$started_at = $this->now_seconds();
		if ( null === $started_at ) {
			return $this->retry_result( 'clock_unavailable' );
		}
		$drafts = null;
		$seen   = array();
		$failed = null;
		$moved  = false;
		while ( true ) {
			$source = $this->store->next_source();
			if ( null === $source ) {
				return $this->retry_result( 'read_failed' );
			}
			if ( array() === $source ) {
				return $this->complete_result();
			}
			$works = $this->store->next_drafts( $source['id'], 'catalogue_file' === $source['type'], $seen, $limit );
			if ( null === $works ) {
				return $this->retry_result( 'read_failed' );
			}
			foreach ( $works as $work ) {
				$seen[] = $work;
				if ( ! $this->store->take_back( $work, $source['actor'] ) ) {
					return $this->retry_result( 'write_failed' );
				}
				$drafts ??= call_user_func( $this->drafts );
				$outcome = $drafts->run( $work );
				if ( 'retry' === $outcome['state'] || 'unfinished' === $outcome['state'] ) {
					$failed = $outcome['reason'];
				} elseif ( $this->store->forget_work( $work ) ) {
					$moved = true;
				} else {
					return $this->retry_result( 'write_failed' );
				}
				if ( $this->budget_spent( $started_at ) ) {
					return null === $failed || $moved ? $this->enqueue_next_slice() : $this->retry_result( $failed );
				}
			}
			if ( $works ) {
				continue;
			}
			// What is known of the source goes only when its drafts are done with.
			if ( null !== $failed ) {
				return $moved ? $this->enqueue_next_slice() : $this->retry_result( $failed );
			}
			$settings = $this->store->settings( $source['id'] );
			$folder   = null === $settings ? null : $this->uploaded_folder( $source, $settings );
			$reads    = null === $folder ? 0 : $this->store->reading_items( $source['id'] );
			if ( null === $settings || false === $folder || null === $reads ) {
				return $this->retry_result( 'read_failed' );
			}
			// Somebody began to work on a draft after the source was marked, or a work was added at that moment. The files of
			// an uploaded folder may be the only ones there are, so it stays, and is copied like any other.
			if ( $reads > 0 ? ! $this->store->unmark( $source['id'], $source['uuid'] ) : ! $this->delete_next( $source, $limit, $folder ) ) {
				return $this->retry_result( 'write_failed' );
			}
			$moved = true;
			if ( $this->budget_spent( $started_at ) ) {
				return array() === $this->store->next_source() ? $this->complete_result() : $this->enqueue_next_slice();
			}
		}
	}

	/**
	 * Delete the next rows of a source, or the source when none are left.
	 *
	 * @param array{id:int,uuid:string,type:string,actor:int} $source Source.
	 * @param int                                            $limit  Most rows.
	 * @param string|null                                    $folder Its uploaded folder, which goes last.
	 */
	private function delete_next( array $source, int $limit, ?string $folder ): bool {
		$deleted = $this->store->delete_some( $source['id'], $limit );
		if ( null === $deleted ) {
			return false;
		}
		// A cover that stays for want of an answer is taken by the daily sweep.
		foreach ( $deleted['hashes'] as $hash ) {
			if ( false === $this->store->hash_used( $hash ) ) {
				$this->covers->forget( $hash );
			}
		}
		if ( $deleted['rows'] > 0 ) {
			return true;
		}
		$owner = Free_Library_Source_Owners::of( $source['uuid'] );
		if ( $owner > 0 && ! Free_Library_Source_Owners::set( $source['uuid'], 0 ) ) {
			return false;
		}
		if ( ! $this->store->delete_source( $source['id'], $source['uuid'] ) ) {
			if ( $owner > 0 ) {
				Free_Library_Source_Owners::set( $source['uuid'], $owner );
			}
			return false;
		}
		if ( null !== $folder && null !== $this->uploads ) {
			$this->uploads->remove( $folder );
		}
		call_user_func( $this->removed, $source['uuid'] );
		return true;
	}

	/**
	 * The uploaded folder that a source reads.
	 *
	 * With damaged settings it is known by the files that items read. When none does, the daily sweep deletes the folder
	 * once the source is gone.
	 *
	 * @param array{id:int,uuid:string,type:string,actor:int} $source   Source.
	 * @param array<mixed>                                    $settings Its settings.
	 * @return string|false|null False when it cannot be told now.
	 */
	private function uploaded_folder( array $source, array $settings ): string|false|null {
		if ( 'local_mount' !== $source['type'] ) {
			return null;
		}
		if ( ! class_exists( 'Free_Library_Uploaded_Folders', false ) ) {
			require_once dirname( __DIR__ ) . '/services/class-free-library-uploaded-folders.php';
		}
		if ( array() !== $settings || null === $this->uploads ) {
			return Free_Library_Uploaded_Folders::of( $settings );
		}
		$read = $this->store->folder_that_is_read( $source['uuid'] );
		if ( null === $read ) {
			return false;
		}
		return $this->uploads->may_be_one( $read ) ? $read : null;
	}

	/**
	 * The batch limit of a command of this kind, which names no source.
	 *
	 * @param mixed $command Claimed command.
	 * @return int|null Null when it is not such a command.
	 */
	private static function batch_limit( $command ): ?int {
		$keys = array( 'schema_version', 'kind', 'payload_schema_version', 'max_attempts', 'idempotency_fingerprint', 'source_id', 'source_configuration_generation', 'payload' );
		if ( ! is_array( $command ) || array_keys( $command ) !== $keys || 1 !== $command['schema_version'] || self::JOB_KIND !== $command['kind'] || self::SCHEMA_VERSION !== $command['payload_schema_version'] || null !== $command['source_id'] || null !== $command['source_configuration_generation'] ) {
			return null;
		}
		$payload = $command['payload'];
		if ( ! is_array( $payload ) || array_keys( $payload ) !== array( 'schema_version', 'run_id', 'batch_limit' ) || self::SCHEMA_VERSION !== $payload['schema_version'] || ! is_int( $payload['batch_limit'] ) || $payload['batch_limit'] < 1 || $payload['batch_limit'] > self::BATCH_LIMIT ) {
			return null;
		}
		return $payload['batch_limit'];
	}

	/**
	 * Enqueue the slice that goes on.
	 *
	 * @return array<string,mixed> Handler result.
	 */
	private function enqueue_next_slice(): array {
		try {
			$command = self::build_command();
			$result  = null === $command ? null : call_user_func( $this->enqueue, $command );
		} catch ( Throwable $exception ) {
			$result = null;
		}
		if ( is_array( $result ) && 'ok' === ( $result['state'] ?? null ) && 'accepted' === ( $result['reason_code'] ?? null ) ) {
			return $this->complete_result();
		}
		return $this->retry_result( 'enqueue_failed' );
	}
}

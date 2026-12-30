<?php
/**
 * Durable job that reads a catalogue file into proposals.
 *
 * A slice reads the file, passes over the works that are there, and matches and
 * appends batches until its time is up. The proposals are the only record of how
 * far it is, so a run that dies anywhere is taken up by the next one.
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
if ( ! class_exists( 'Free_Library_Catalogue_Configuration_Handler', false ) ) {
	require_once __DIR__ . '/class-free-library-catalogue-configuration-handler.php';
}
if ( ! class_exists( 'Free_Library_Source_Work_Payload', false ) ) {
	require_once __DIR__ . '/class-free-library-source-work-payload.php';
}
if ( ! class_exists( 'Free_Library_Own_Works', false ) ) {
	require_once __DIR__ . '/class-free-library-own-works.php';
}
if ( ! class_exists( 'Free_Library_Source_Owners', false ) ) {
	require_once dirname( __DIR__ ) . '/services/class-free-library-source-owners.php';
}

/**
 * Execute one bounded source_import durable-job slice.
 */
final class Free_Library_Catalogue_Import_Job_Handler implements Free_Library_Durable_Job_Handler {
	use Free_Library_Source_Job;

	const SCHEMA_VERSION             = 1;
	const JOB_KIND                   = 'source_import';
	const MAX_ATTEMPTS               = 5;
	const BATCH_LIMIT                = 100;
	const SLICE_BUDGET_SECONDS       = 15.0;
	const RETRY_DELAY_SECONDS        = 5;
	const DEFAULT_MEMORY_BYTES       = 134217728;
	const FAILURE_FINGERPRINT_DOMAIN = 'free-library/source-import-failure/v1';

	/**
	 * Store of the proposals.
	 *
	 * @var object
	 */
	private $store;

	/**
	 * Where the file waits.
	 *
	 * @var object
	 */
	private $uploads;

	/**
	 * Catalogue work matcher.
	 *
	 * @var object
	 */
	private $matcher;

	/**
	 * Capture the ports and the slice budget.
	 *
	 * @param object        $source_registry     Source registry exposing read_configuration().
	 * @param object        $store               Catalogue import store.
	 * @param object        $uploads             Catalogue uploads.
	 * @param object        $matcher             Catalogue work matcher.
	 * @param callable      $enqueue             Callable enqueueing one durable job command.
	 * @param callable|null $clock               Clock returning Unix seconds.
	 * @param callable|null $memory_usage        Memory-usage port returning bytes.
	 * @param int|null      $memory_budget_bytes Memory budget in bytes.
	 * @throws InvalidArgumentException When a dependency or budget is invalid.
	 */
	public function __construct( object $source_registry, object $store, object $uploads, object $matcher, callable $enqueue, ?callable $clock = null, ?callable $memory_usage = null, ?int $memory_budget_bytes = null ) {
		$this->set_job_ports( null, $source_registry, $enqueue, $clock, $memory_usage, $memory_budget_bytes );
		$this->store   = $store;
		$this->uploads = $uploads;
		$this->matcher = $matcher;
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
	 * Build one source_import command. Each has a run of its own, so that one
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
		$read = $this->read_source( $source_uuid, $envelope['source_configuration_generation'] );
		if ( isset( $read['retry'] ) ) {
			return $this->retry_result( $read['retry'] );
		}
		// A discarded import is nothing to do.
		if ( isset( $read['refusal'] ) ) {
			return 'source_not_found' === $read['refusal'] ? $this->complete_result() : $this->fail_result( $read['refusal'] );
		}
		$configuration = $read['configuration'];
		if ( ! Free_Library_Catalogue_Configuration_Handler::valid( $configuration ) ) {
			return $this->fail_result( 'invalid_configuration' );
		}
		$held = $this->store->read_count( $source_uuid );
		if ( null === $held ) {
			return $this->retry_result( 'read_failed' );
		}
		if ( $held >= $configuration['records'] ) {
			$this->uploads->delete( $configuration['file'] );
			return $this->complete_result();
		}
		$bytes = $this->uploads->bytes( $configuration['file'] );
		if ( null === $bytes ) {
			return $this->fail_result( 'file_missing' );
		}
		$after = $this->store->last_record( $source_uuid );
		if ( null === $after ) {
			return $this->retry_result( 'read_failed' );
		}
		try {
			return $this->take( Free_Library_Catalogue_File::records( $bytes, $configuration, $after ), $envelope, $configuration, $held, $started_at );
		} catch ( RuntimeException $exception ) {
			return $this->fail_result( 'file_unreadable' );
		}
	}

	/**
	 * Match and append batches until the file or the time of the slice is up.
	 *
	 * @param Generator<int,array<string,mixed>> $works         Works of the file that are not there yet.
	 * @param array<string,mixed>                $envelope      Opened envelope of the job.
	 * @param array<string,mixed>                $configuration Configuration of the source.
	 * @param int                                $held          Works already there.
	 * @param float                              $started_at    When the slice began, before the file was read.
	 * @return array<string,mixed> Handler result.
	 */
	private function take( Generator $works, array $envelope, array $configuration, int $held, float $started_at ): array {
		$source_uuid = $envelope['source_id'];
		$batch       = array();
		foreach ( $works as $work ) {
			$batch[] = $work;
			if ( count( $batch ) < $envelope['payload']['batch_limit'] && $held + count( $batch ) < $configuration['records'] ) {
				continue;
			}
			$written = $this->write_batch( $source_uuid, $held, $batch );
			if ( 'gone' === $written ) {
				return $this->complete_result();
			}
			if ( 'ok' !== $written ) {
				return $this->retry_result( 'conflict' === $written ? 'conflict' : 'write_failed' );
			}
			$held += count( $batch );
			$batch = array();
			if ( $held >= $configuration['records'] ) {
				$this->uploads->delete( $configuration['file'] );
				return $this->complete_result();
			}
			if ( $this->budget_spent( $started_at ) ) {
				return $this->enqueue_next_slice( $source_uuid, $envelope['source_configuration_generation'] );
			}
		}
		// The file holds fewer works than it was found to.
		return $this->fail_result( 'file_changed' );
	}

	/**
	 * Match one batch, outside the transaction, and append it.
	 *
	 * @param string                    $source_uuid Source uuid.
	 * @param int                       $held        Works already there.
	 * @param list<array<string,mixed>> $works       Works of the file.
	 * @return string `ok`, `conflict`, `gone` or `failed`.
	 */
	private function write_batch( string $source_uuid, int $held, array $works ): string {
		$owner   = Free_Library_Own_Works::are_kept() ? Free_Library_Source_Owners::of( $source_uuid ) : null;
		$matches = $this->matcher->match(
			array_map(
				static fn( array $work ): array => array(
					'fields'     => $work['fields'],
					'file_title' => '',
				),
				$works
			),
			$owner
		);
		if ( null === $matches ) {
			return 'failed';
		}
		$payloads = array();
		foreach ( $works as $index => $work ) {
			$payload = Free_Library_Source_Work_Payload::build(
				'',
				array(),
				array(
					'kind'           => 'new_work',
					'arrangement'    => 'automatic',
					'item_id'        => null,
					'item_type'      => $work['item_type'],
					'fields'         => $work['fields'],
					'origins'        => array_fill_keys( array_keys( $work['fields'] ), 'catalogue' ),
					'file_title'     => '',
					'files'          => array(),
					'metadata_files' => array(),
					'cover'          => null,
				),
				$matches[ $index ]
			);
			// The record also says what a file's work cannot: that its kind is unknown.
			$payload['needs_check'] = $payload['needs_check'] || $work['needs_check'];
			$payload['record']      = $work['number'];
			$payloads[]             = $payload;
		}
		return $this->store->append( $source_uuid, $held, $payloads )['state'];
	}

	/**
	 * Enqueue the slice that goes on.
	 *
	 * @param string $source_uuid Source uuid.
	 * @param int    $generation  Source generation.
	 * @return array<string,mixed> Handler result.
	 */
	private function enqueue_next_slice( string $source_uuid, int $generation ): array {
		try {
			$command = self::build_command( $source_uuid, $generation );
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

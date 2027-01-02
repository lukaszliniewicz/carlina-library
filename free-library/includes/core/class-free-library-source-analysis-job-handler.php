<?php
/**
 * Durable job that analyses the files a completed scan found.
 *
 * One slice takes the waiting objects of the scan's source in id order, reads
 * one file at a time and records what it is. The store decides what waits, so
 * the chain keeps no queue: its cursor only says where the next slice goes on.
 * When nothing is left, reconciliation starts, which starts matching when it ends.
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
foreach (
	array(
		'Free_Library_Source_File_Format'                => 'class-free-library-source-file-format.php',
		'Free_Library_Source_File_Metadata'              => 'class-free-library-source-file-metadata.php',
		'Free_Library_Source_Recording_Metadata'         => 'class-free-library-source-recording-metadata.php',
		'Free_Library_Source_Object_Analysis_Store'      => 'class-free-library-source-object-analysis-store.php',
		'Free_Library_Source_Reconciliation_Job_Handler' => 'class-free-library-source-reconciliation-job-handler.php',
	) as $free_library_class => $free_library_file
) {
	if ( ! class_exists( $free_library_class, false ) ) {
		require_once __DIR__ . '/' . $free_library_file;
	}
}
unset( $free_library_class, $free_library_file );

if ( ! class_exists( 'Free_Library_Source_Cover_Store', false ) ) {
	require_once dirname( __DIR__ ) . '/services/class-free-library-source-cover-store.php';
}

/**
 * Execute one bounded source_analysis durable-job slice.
 */
final class Free_Library_Source_Analysis_Job_Handler implements Free_Library_Durable_Job_Handler {
	use Free_Library_Source_Job;

	const SCHEMA_VERSION             = 1;
	const JOB_KIND                   = 'source_analysis';
	const MAX_ATTEMPTS               = 5;
	const SLICE_BUDGET_SECONDS       = 15.0;
	const RETRY_DELAY_SECONDS        = 5;
	const DEFAULT_MEMORY_BYTES       = 134217728;
	const FAILURE_FINGERPRINT_DOMAIN = 'free-library/source-analysis-failure/v1';

	/**
	 * Protected store of each object's analysis.
	 *
	 * @var object
	 */
	private $analysis_store;

	/**
	 * Keeps the covers made of files while they are here, or null for none.
	 *
	 * @var Free_Library_Source_Cover_Store|null
	 */
	private $covers;

	/**
	 * Capture the explicit analysis ports and slice budget.
	 *
	 * @param Free_Library_Source_Opener           $opener Opens a source's files.
	 * @param object                               $source_registry     Source registry exposing read_configuration().
	 * @param object                               $analysis_store      Protected object analysis store.
	 * @param callable                             $enqueue             Callable enqueueing one durable job command.
	 * @param callable|null                        $clock               Clock returning Unix seconds.
	 * @param callable|null                        $memory_usage        Memory-usage port returning bytes.
	 * @param int|null                             $memory_budget_bytes Memory budget in bytes.
	 * @param Free_Library_Source_Cover_Store|null $covers    Kept covers, or null to make none.
	 * @throws InvalidArgumentException When a dependency or budget is invalid.
	 */
	public function __construct( Free_Library_Source_Opener $opener, object $source_registry, object $analysis_store, callable $enqueue, ?callable $clock = null, ?callable $memory_usage = null, ?int $memory_budget_bytes = null, ?Free_Library_Source_Cover_Store $covers = null ) {
		if ( ! method_exists( $analysis_store, 'pending' ) || ! method_exists( $analysis_store, 'start' ) || ! method_exists( $analysis_store, 'finish' ) || ! method_exists( $analysis_store, 'defer' ) ) {
			throw new InvalidArgumentException( 'Invalid source analysis handler dependency.' );
		}
		$this->set_job_ports( $opener, $source_registry, $enqueue, $clock, $memory_usage, $memory_budget_bytes );
		$this->analysis_store = $analysis_store;
		$this->covers         = $covers;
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
	 * Build one canonical source_analysis durable command with its fingerprint.
	 *
	 * @param string   $source_id      Source UUID.
	 * @param int      $generation     Current source generation.
	 * @param string   $scan_id        Completed scan reference.
	 * @param int|null $last_object_id Last object already passed, or null for the first slice.
	 * @param int      $batch_limit    Objects read from the store at a time.
	 * @param int      $max_attempts   Durable attempt ceiling.
	 * @return array<string,mixed>|null Command envelope or null when invalid.
	 */
	public static function build_command( string $source_id, int $generation, string $scan_id, ?int $last_object_id, int $batch_limit, int $max_attempts = self::MAX_ATTEMPTS ): ?array {
		if ( ! self::valid_scan_ref( $scan_id ) || ( null !== $last_object_id && $last_object_id < 1 ) || $batch_limit < 1 || $batch_limit > 100 ) {
			return null;
		}
		$payload = array(
			'schema_version' => self::SCHEMA_VERSION,
			'scan_id'        => $scan_id,
			'cursor_id'      => null === $last_object_id ? null : 'object_' . $last_object_id,
			'batch_limit'    => $batch_limit,
		);
		return self::command_envelope( self::JOB_KIND, $source_id, $generation, $payload, $max_attempts );
	}

	/**
	 * Execute one bounded analysis slice.
	 *
	 * @param array<string,mixed> $job_envelope Claimed durable job envelope.
	 * @return array<string,mixed>
	 */
	public function handle( array $job_envelope ): array {
		$envelope = self::open_envelope( $job_envelope, self::JOB_KIND, array( 'schema_version', 'scan_id', 'cursor_id', 'batch_limit' ) );
		if ( null === $envelope ) {
			return $this->fail_result( 'invalid_envelope' );
		}
		$cursor = $envelope['payload']['cursor_id'];
		if ( null !== $cursor && ( ! is_string( $cursor ) || 1 !== preg_match( '/^object_[1-9][0-9]{0,15}$/D', $cursor ) ) ) {
			return $this->fail_result( 'invalid_envelope' );
		}
		$source_uuid = $envelope['source_id'];
		$generation  = $envelope['source_configuration_generation'];
		$scan_ref    = $envelope['payload']['scan_id'];
		$batch_limit = $envelope['payload']['batch_limit'];

		$context = $this->resolve_source( $source_uuid, $generation );
		if ( isset( $context['retry'] ) ) {
			return $this->retry_result( $context['retry'] );
		}
		if ( isset( $context['refusal'] ) ) {
			// A mount that is away for now must not end the chain.
			return in_array( $context['refusal'], array( 'source_roots_unavailable', 'root_refused', 'root_not_configured' ), true )
				? $this->retry_result( $context['refusal'] )
				: $this->fail_result( $context['refusal'] );
		}
		// Without this, every file of an absent folder would be recorded as unreadable.
		$answer = $context['files']->answers();
		if ( 'ready' !== $answer ) {
			if ( ! $context['remote'] ) {
				return $this->retry_result( 'root_not_ready' );
			}
			return 'unreachable' === $answer ? $this->retry_later( 'source_unreachable' ) : $this->fail_result( 'source_' . $answer );
		}
		$last_attempt = $envelope['attempt'] >= $envelope['max_attempts'];
		$started_at   = $this->now_seconds();
		if ( null === $started_at ) {
			return $this->retry_result( 'clock_unavailable' );
		}

		$after_id  = null === $cursor ? 0 : (int) substr( $cursor, strlen( 'object_' ) );
		$pdf_tools = Free_Library_Source_File_Metadata::has_pdf_tools();
		while ( true ) {
			$page = $this->call_store(
				'pending',
				array(
					'schema_version' => 1,
					'scan_ref'       => $scan_ref,
					'after_id'       => $after_id,
					'limit'          => $batch_limit,
					'pdf_tools'      => $pdf_tools,
				)
			);
			if ( 'unavailable' === $page['state'] ) {
				return $this->retry_result( $page['reason_code'] );
			}
			if ( 'ok' !== $page['state'] || ! is_array( $page['objects'] ?? null ) ) {
				return $this->fail_result( $page['reason_code'] );
			}
			if ( array() === $page['objects'] ) {
				return $this->enqueue_reconciliation( $source_uuid, $generation, $scan_ref );
			}
			foreach ( $page['objects'] as $object ) {
				$previous = $object['previous'];
				// An earlier run started this very observation and never finished it.
				// One put off because the source was away has no reason against it.
				$interrupted = null !== $previous && 'started' === $previous['state'] && null === $previous['reason_code'] && $object['observation_revision'] === $previous['observation_revision'] && Free_Library_Source_Object_Analysis_Store::ANALYSER_VERSION === $previous['analyser_version'];
				$done        = $this->analyse_object( $scan_ref, $context, $object, $interrupted && $previous['attempts'] >= 2, $last_attempt );
				if ( 'ok' !== $done ) {
					if ( 'store_unavailable' === $done ) {
						return $this->retry_result( 'analysis_store_unavailable' );
					}
					return 'unreachable' === $done ? $this->retry_later( 'source_unreachable' ) : $this->fail_result( $done );
				}
				$after_id = $object['object_id'];
				// Ending here keeps several bad files from using up one job's attempts.
				if ( $interrupted || $this->budget_spent( $started_at ) ) {
					return $this->enqueue_next_slice( $source_uuid, $generation, $scan_ref, $after_id, $batch_limit );
				}
			}
		}
	}

	/**
	 * Analyse one waiting object and record the outcome.
	 *
	 * A refusal other than an unavailable store means that the object moved on
	 * since it was listed: it is left to the next scan.
	 *
	 * A source that stops answering leaves the object waiting, without using up
	 * one of its attempts. Should the last attempt of a job still get nothing
	 * from a folder that answers, the fault is with this file: it is recorded,
	 * so that it cannot hold up every file after it for good.
	 *
	 * @param string                                                                $scan_ref     Scan reference.
	 * @param array{files:Free_Library_Source_Files,remote:bool,folder:string|null} $context      Source context.
	 * @param array<string,mixed>                                                   $item         Waiting object, as the store lists it.
	 * @param bool                                                                  $crashed      Whether reading it ended two runs.
	 * @param bool                                                                  $last_attempt Whether the job has no further attempt.
	 * @return string `ok`, `store_unavailable`, `unreachable`, or the reason against the source.
	 */
	private function analyse_object( string $scan_ref, array $context, array $item, bool $crashed, bool $last_attempt ): string {
		$request = array(
			'schema_version'       => 1,
			'scan_ref'             => $scan_ref,
			'object_id'            => $item['object_id'],
			'observation_revision' => $item['observation_revision'],
		);
		if ( $crashed ) {
			$outcome = self::failed_outcome( 'crashed' );
		} else {
			// Committed before the file is opened, so that a run it kills leaves a trace.
			$started = $this->call_store( 'start', $request );
			if ( 'ok' !== $started['state'] ) {
				return 'unavailable' === $started['state'] ? 'store_unavailable' : 'ok';
			}
			try {
				$outcome = $this->read_outcome( $context, $item );
			} finally {
				$context['files']->release();
			}
		}
		if ( null === $outcome ) {
			$answer = $context['files']->answers();
			if ( 'ready' !== $answer || ! $last_attempt ) {
				$this->call_store( 'defer', $request );
				return in_array( $answer, array( 'missing', 'refused' ), true ) ? 'source_' . $answer : 'unreachable';
			}
			$outcome = self::failed_outcome( 'read_failed' );
		}
		$finished = $this->call_store( 'finish', $request + array( 'outcome' => $outcome ) );
		return 'unavailable' === $finished['state'] ? 'store_unavailable' : 'ok';
	}

	/**
	 * Read one observed file and say what it is.
	 *
	 * @param array{files:Free_Library_Source_Files,remote:bool,folder:string|null} $context Source context.
	 * @param array<string,mixed>                                                   $item    Waiting object.
	 * @return array<string,mixed>|null Outcome as the store's finish() takes it, or null when the source did not answer.
	 */
	private function read_outcome( array $context, array $item ): ?array {
		$locator = $item['locator_ref'];
		// An object seen under an earlier configuration may lie outside the folder.
		$outside = null !== $context['folder'] && 0 !== strpos( $locator, $context['folder'] . '/' );
		if ( $outside || null === $item['size_bytes'] || null === $item['stat_fingerprint'] ) {
			return self::failed_outcome( 'read_failed' );
		}
		$recording = Free_Library_Source_Recording_Metadata::format( $locator );
		if ( null !== $recording ) {
			return $this->recording_outcome( $context['files'], $item, $recording );
		}
		$read = $context['files']->read( $locator, $item['size_bytes'], $item['stat_fingerprint'] );
		if ( 'unreachable' === $read['state'] ) {
			return null;
		}
		if ( 'ok' !== $read['state'] ) {
			return self::failed_outcome( 'read_failed' );
		}
		$identity = array(
			'size_bytes'         => $read['size'],
			'sample_fingerprint' => $read['sample_fingerprint'],
			'full_hash'          => $read['full_hash'],
		);
		$previous = $item['previous'];
		// A touched file: the same bytes keep what was found in them. A MOBI or AZW3 is quickly read again, and has to be when nothing was.
		if ( null !== $previous && ! in_array( $previous['format'], Free_Library_Source_File_Metadata::KINDLE_FORMATS, true ) && 'analysed' === $previous['state'] && null === $previous['reason_code'] && Free_Library_Source_Object_Analysis_Store::ANALYSER_VERSION === $previous['analyser_version'] && $read['size'] === $previous['size_bytes'] && $read['sample_fingerprint'] === $previous['sample_fingerprint'] && null !== $read['full_hash'] && $read['full_hash'] === $previous['full_hash'] ) {
			return array(
				'state'       => 'analysed',
				'reason_code' => null,
				'format'      => $previous['format'],
				'metadata'    => 'keep',
			) + $identity;
		}
		$details = Free_Library_Source_Recording_Metadata::is_details( $locator );
		$format  = $details ? Free_Library_Source_Recording_Metadata::DETAILS_FORMAT : Free_Library_Source_File_Format::detect( $read['head'], pathinfo( $locator, PATHINFO_EXTENSION ) );
		// Too large to fetch from another server: its format and its name are all there is.
		if ( null === $read['path'] ) {
			return array(
				'state'       => null === $format ? 'unsupported' : 'analysed',
				'reason_code' => null === $format ? 'unsupported_format' : 'too_large_to_fetch',
				'format'      => $format,
				'metadata'    => null,
			) + $identity;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A bounded local read of a proven file.
		$extracted = $details ? Free_Library_Source_Recording_Metadata::of_details( (string) file_get_contents( $read['path'], false, null, 0, Free_Library_Source_Recording_Metadata::MAX_DETAILS_BYTES + 1 ) ) : Free_Library_Source_File_Metadata::extract( $format, $read['path'] );
		// The file is here and proven, so its cover is made now.
		$hash  = 'analysed' === $extracted['state'] ? $read['full_hash'] : null;
		$cover = null === $this->covers || null === $hash ? null : $this->covers->make( $format, $read['path'], $context['remote'], $hash );
		// The extractor and the renderer open the file by name, after the proven read.
		if ( ! $context['files']->unchanged( $item['size_bytes'], $item['stat_fingerprint'] ) ) {
			return self::failed_outcome( 'read_failed' );
		}
		if ( null !== $cover ) {
			$kept = $this->covers->keep( $hash, $cover );
			// Where nothing can be kept, a PDF of a server folder is drawn when it is asked for.
			if ( 'pdf' === $format && ( $kept || ! $context['remote'] ) ) {
				$extracted['metadata'] = self::with_cover( $extracted['metadata'] ?? array() );
			}
		}
		return array(
			'state'       => $extracted['state'],
			'reason_code' => $extracted['reason_code'],
			'format'      => $format,
			'metadata'    => $extracted['metadata'],
		) + $identity;
	}

	/**
	 * Look into a recording and say what it is.
	 *
	 * An audiobook may have hundreds of files and gigabytes, so none is read as a
	 * whole. What tells it from others is its size and the samples of its beginning,
	 * middle and end: they stand in for the hash of the whole file (ADR-0238).
	 *
	 * @param Free_Library_Source_Files $files  Files of the source.
	 * @param array<string,mixed>       $item   Waiting object.
	 * @param string                    $format Format by its name.
	 * @return array<string,mixed>|null Outcome, or null when the source did not answer.
	 */
	private function recording_outcome( Free_Library_Source_Files $files, array $item, string $format ): ?array {
		$size = $item['size_bytes'];
		$read = $files->glance(
			$item['locator_ref'],
			$size,
			$item['stat_fingerprint'],
			static fn( array $pieces, callable $read_at ): array => Free_Library_Source_Recording_Metadata::read( $format, $size, $pieces, $read_at )
		);
		if ( 'ok' !== $read['state'] ) {
			return 'unreachable' === $read['state'] ? null : self::failed_outcome( 'read_failed' );
		}
		$identity = array(
			'size_bytes'         => $read['size'],
			'sample_fingerprint' => $read['sample_fingerprint'],
			'full_hash'          => $read['sample_fingerprint'],
		);
		$previous = $item['previous'];
		$same     = null !== $previous && 'analysed' === $previous['state'] && $format === $previous['format'] && Free_Library_Source_Object_Analysis_Store::ANALYSER_VERSION === $previous['analyser_version'] && $read['size'] === $previous['size_bytes'] && $read['sample_fingerprint'] === $previous['sample_fingerprint'] && $read['sample_fingerprint'] === $previous['full_hash'];
		return array(
			'state'       => $read['found']['state'],
			'reason_code' => $read['found']['reason_code'],
			'format'      => $format,
			// The same file, touched: what was found in it stands.
			'metadata'    => $same && 'analysed' === $read['found']['state'] ? 'keep' : $read['found']['metadata'],
		) + $identity;
	}

	/**
	 * Say in a PDF's metadata that it has a cover, unless that no longer fits.
	 *
	 * @param array<string,mixed> $metadata Metadata.
	 * @return array<string,mixed>
	 */
	private static function with_cover( array $metadata ): array {
		$with                         = $metadata;
		$with['has_cover']            = true;
		$with['origins']['has_cover'] = 'pdf';
		return 'accepted' === Free_Library_Source_Canonical_JSON::encode( $with )['state'] ? $with : $metadata;
	}

	/**
	 * Outcome of a file of which nothing was read.
	 *
	 * @param string $reason Finite reason code.
	 * @return array<string,mixed>
	 */
	private static function failed_outcome( string $reason ): array {
		return array(
			'state'              => 'failed',
			'reason_code'        => $reason,
			'format'             => null,
			'size_bytes'         => null,
			'sample_fingerprint' => null,
			'full_hash'          => null,
			'metadata'           => null,
		);
	}

	/**
	 * Enqueue the slice that goes on after the last object passed.
	 *
	 * @param string $source_uuid Source UUID.
	 * @param int    $generation  Source generation.
	 * @param string $scan_ref    Scan reference.
	 * @param int    $after_id    Last object passed.
	 * @param int    $batch_limit Objects read at a time.
	 * @return array<string,mixed> Handler result.
	 */
	private function enqueue_next_slice( string $source_uuid, int $generation, string $scan_ref, int $after_id, int $batch_limit ): array {
		$command = self::build_command( $source_uuid, $generation, $scan_ref, $after_id, $batch_limit );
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

	/**
	 * Enqueue reconciliation. The command is the same every time, so a repeat
	 * finds the job already there.
	 *
	 * @param string $source_uuid Source UUID.
	 * @param int    $generation  Source generation.
	 * @param string $scan_ref    Scan reference.
	 * @return array<string,mixed> Handler result.
	 */
	private function enqueue_reconciliation( string $source_uuid, int $generation, string $scan_ref ): array {
		$command = Free_Library_Source_Reconciliation_Job_Handler::build_command( $source_uuid, $generation, $scan_ref, null, true );
		if ( null === $command ) {
			return $this->fail_result( 'invalid_command' );
		}
		try {
			$result = call_user_func( $this->enqueue, $command );
		} catch ( Throwable $exception ) {
			return $this->retry_result( 'reconciliation_enqueue_failed' );
		}
		if ( is_array( $result ) && 'ok' === ( $result['state'] ?? null ) && 'accepted' === ( $result['reason_code'] ?? null ) ) {
			return $this->complete_result();
		}
		return $this->retry_result( 'reconciliation_enqueue_failed' );
	}

	/**
	 * Call one operation of the analysis store.
	 *
	 * @param string              $operation pending, start or finish.
	 * @param array<string,mixed> $request   Request of that operation.
	 * @return array<string,mixed> The store's result, or an unavailable one.
	 */
	private function call_store( string $operation, array $request ): array {
		try {
			$result = $this->analysis_store->{$operation}( $request );
		} catch ( Throwable $exception ) {
			$result = null;
		}
		return is_array( $result ) && is_string( $result['state'] ?? null ) && is_string( $result['reason_code'] ?? null ) ? $result : array(
			'state'       => 'unavailable',
			'reason_code' => 'transient_failure',
		);
	}
}

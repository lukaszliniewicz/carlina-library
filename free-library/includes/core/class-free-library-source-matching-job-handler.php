<?php
/**
 * Durable job that turns the analysed files of a scan into proposals.
 *
 * One slice takes the folders that wait for grouping, a page at a time: it
 * groups each folder's files into works, matches them with the catalogue and
 * saves each folder's proposals. The store decides which folders wait, so the
 * cursor only says where the next slice goes on. The first slice has the store
 * flag the folders whose proposals went stale. No file is opened. Where the
 * source looks up missing details, works take what the answers say, and the
 * run that finds identifiers without an answer starts the lookups.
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
		'Free_Library_Source_Work_Grouper'    => 'class-free-library-source-work-grouper.php',
		'Free_Library_Catalogue_Work_Matcher' => 'class-free-library-catalogue-work-matcher.php',
		'Free_Library_Source_Work_Payload'    => 'class-free-library-source-work-payload.php',
	) as $free_library_class => $free_library_file
) {
	if ( ! class_exists( $free_library_class, false ) ) {
		require_once __DIR__ . '/' . $free_library_file;
	}
}
unset( $free_library_class, $free_library_file );
// The two jobs start each other, so each names the other only here and in methods.
if ( ! class_exists( 'Free_Library_Source_Enrichment_Job_Handler', false ) ) {
	require_once __DIR__ . '/class-free-library-source-enrichment-job-handler.php';
}
if ( ! class_exists( 'Free_Library_Source_Owners', false ) ) {
	require_once dirname( __DIR__ ) . '/services/class-free-library-source-owners.php';
}

/**
 * Execute one bounded source_matching durable-job slice.
 */
final class Free_Library_Source_Matching_Job_Handler implements Free_Library_Durable_Job_Handler {
	use Free_Library_Source_Job;

	const SCHEMA_VERSION             = 1;
	const JOB_KIND                   = 'source_matching';
	const MAX_ATTEMPTS               = 5;
	const FOLDERS_PER_PAGE           = 20;
	const SLICE_BUDGET_SECONDS       = 15.0;
	const RETRY_DELAY_SECONDS        = 5;
	const DEFAULT_MEMORY_BYTES       = 134217728;
	const FAILURE_FINGERPRINT_DOMAIN = 'free-library/source-matching-failure/v1';

	/**
	 * Protected store of the proposals.
	 *
	 * @var object
	 */
	private $proposal_store;

	/**
	 * Read-only matcher against the catalogue.
	 *
	 * @var object
	 */
	private $matcher;

	/**
	 * Lookup store, or null where nothing is looked up.
	 *
	 * @var object|null
	 */
	private $lookups;

	/**
	 * The source's row id while its switch is on, else 0; set for each slice.
	 *
	 * @var int
	 */
	private $lookup_source = 0;

	/**
	 * Capture the explicit matching ports and slice budget.
	 *
	 * @param object        $source_registry     Source registry exposing read_configuration().
	 * @param object        $proposal_store      Protected proposal store.
	 * @param object        $matcher             Catalogue work matcher.
	 * @param callable      $enqueue             Callable enqueueing one durable job command.
	 * @param callable|null $clock               Clock returning Unix seconds.
	 * @param callable|null $memory_usage        Memory-usage port returning bytes.
	 * @param int|null      $memory_budget_bytes Memory budget in bytes.
	 * @param object|null   $lookups             Lookup store.
	 * @throws InvalidArgumentException When a dependency or budget is invalid.
	 */
	public function __construct( object $source_registry, object $proposal_store, object $matcher, callable $enqueue, ?callable $clock = null, ?callable $memory_usage = null, ?int $memory_budget_bytes = null, ?object $lookups = null ) {
		if ( ! method_exists( $proposal_store, 'flag_stale_folders' ) || ! method_exists( $proposal_store, 'folders_to_group' ) || ! method_exists( $proposal_store, 'load_folder' ) || ! method_exists( $proposal_store, 'save_folder' ) || ! method_exists( $matcher, 'match' ) ) {
			throw new InvalidArgumentException( 'Invalid source matching handler dependency.' );
		}
		// The job reads no file, so it needs no source roots.
		$this->set_job_ports( null, $source_registry, $enqueue, $clock, $memory_usage, $memory_budget_bytes );
		$this->proposal_store = $proposal_store;
		$this->matcher        = $matcher;
		$this->lookups        = $lookups;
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
	 * Build one canonical source_matching durable command with its fingerprint.
	 *
	 * @param string      $source_id      Source UUID.
	 * @param int         $generation     Current source generation.
	 * @param string      $scan_id        Completed scan reference.
	 * @param int|null    $last_object_id First object of the last folder passed, or null for the first slice.
	 * @param int         $batch_limit    Folders taken at a time.
	 * @param string|null $run_id         Name of a run other than the one after the scan, whose repeat finds the job already there.
	 * @param int         $max_attempts   Durable attempt ceiling.
	 * @return array<string,mixed>|null Command envelope or null when invalid.
	 */
	public static function build_command( string $source_id, int $generation, string $scan_id, ?int $last_object_id, int $batch_limit, ?string $run_id = null, int $max_attempts = self::MAX_ATTEMPTS ): ?array {
		if ( ! self::valid_scan_ref( $scan_id ) || ( null !== $run_id && ! self::valid_run_id( $run_id ) ) || ( null !== $last_object_id && $last_object_id < 1 ) || $batch_limit < 1 || $batch_limit > 100 ) {
			return null;
		}
		$payload = array(
			'schema_version' => self::SCHEMA_VERSION,
			'scan_id'        => $scan_id,
			'cursor_id'      => null === $last_object_id ? null : 'object_' . $last_object_id,
			'run_id'         => $run_id,
			'batch_limit'    => $batch_limit,
		);
		return self::command_envelope( self::JOB_KIND, $source_id, $generation, $payload, $max_attempts );
	}

	/**
	 * Whether a name of a run has the form reconciliation gives it.
	 *
	 * @param string $run_id Name.
	 */
	private static function valid_run_id( string $run_id ): bool {
		return 1 === preg_match( '/^run_[0-9a-f]{32}$/D', $run_id );
	}

	/**
	 * Execute one bounded matching slice.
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
		if ( null !== $cursor && ( ! is_string( $cursor ) || 1 !== preg_match( '/^object_[1-9][0-9]{0,15}$/D', $cursor ) ) ) {
			return $this->fail_result( 'invalid_envelope' );
		}
		$run_id = $envelope['payload']['run_id'];
		if ( null !== $run_id && ( ! is_string( $run_id ) || ! self::valid_run_id( $run_id ) ) ) {
			return $this->fail_result( 'invalid_envelope' );
		}
		$source_uuid = $envelope['source_id'];
		$generation  = $envelope['source_configuration_generation'];
		$scan_ref    = $envelope['payload']['scan_id'];
		$batch_limit = $envelope['payload']['batch_limit'];

		$source = $this->read_source( $source_uuid, $generation );
		if ( isset( $source['retry'] ) ) {
			return $this->retry_result( $source['retry'] );
		}
		if ( isset( $source['refusal'] ) ) {
			return $this->fail_result( $source['refusal'] );
		}
		$started_at = $this->now_seconds();
		if ( null === $started_at ) {
			return $this->retry_result( 'clock_unavailable' );
		}

		$this->lookup_source = 0;
		if ( null !== $this->lookups ) {
			$looks = $this->lookups->source( $source_uuid );
			if ( null === $looks ) {
				return $this->retry_result( 'lookup_read_failed' );
			}
			$this->lookup_source = $looks['lookups'] ? $looks['id'] : 0;
		}

		if ( null === $cursor && $this->lookup_source && ! $this->lookups->flag_answered( $this->lookup_source ) ) {
			return $this->retry_result( 'lookup_write_failed' );
		}
		if ( null === $cursor ) {
			$flagged = $this->call_store(
				'flag_stale_folders',
				array(
					'schema_version' => 1,
					'scan_ref'       => $scan_ref,
				)
			);
			if ( 'unavailable' === $flagged['state'] ) {
				return $this->retry_result( $flagged['reason_code'] );
			}
			if ( 'ok' !== $flagged['state'] ) {
				return $this->fail_result( $flagged['reason_code'] );
			}
		}
		$after_id = null === $cursor ? 0 : (int) substr( $cursor, strlen( 'object_' ) );
		while ( true ) {
			$page = $this->call_store(
				'folders_to_group',
				array(
					'schema_version' => 1,
					'scan_ref'       => $scan_ref,
					'after_id'       => $after_id,
					'limit'          => $batch_limit,
				)
			);
			if ( 'unavailable' === $page['state'] ) {
				return $this->retry_result( $page['reason_code'] );
			}
			if ( 'ok' !== $page['state'] || ! is_array( $page['folders'] ?? null ) ) {
				return $this->fail_result( $page['reason_code'] );
			}
			if ( array() === $page['folders'] ) {
				return $this->lookup_source ? $this->start_lookups( $source_uuid, $generation, $scan_ref, $run_id ) : $this->complete_result();
			}
			$stopped = $this->process_folders( $source_uuid, $scan_ref, array_column( $page['folders'], 'folder_fingerprint' ), true );
			if ( null !== $stopped ) {
				return $stopped;
			}
			$last     = end( $page['folders'] );
			$after_id = $last['first_object_id'];
			if ( $this->budget_spent( $started_at ) ) {
				return $this->enqueue_next_slice( $source_uuid, $generation, $scan_ref, $after_id, $batch_limit, $run_id );
			}
		}
	}

	/**
	 * Group, match and save some folders.
	 *
	 * A folder that cannot be grouped or saved, or that has files still to be
	 * analysed, keeps its flag for a later run.
	 *
	 * @param string   $source_uuid  Source UUID.
	 * @param string   $scan_ref     Scan reference.
	 * @param string[] $fingerprints Folders.
	 * @param bool     $again        Whether to take a folder that changed meanwhile once more.
	 * @return array<string,mixed>|null A handler result that ends the slice, or null to go on.
	 */
	private function process_folders( string $source_uuid, string $scan_ref, array $fingerprints, bool $again ): ?array {
		$folders = array();
		$works   = array();
		foreach ( $fingerprints as $fingerprint ) {
			$request = array(
				'schema_version'     => 1,
				'scan_ref'           => $scan_ref,
				'folder_fingerprint' => $fingerprint,
			);
			$loaded  = $this->call_store( 'load_folder', $request );
			if ( 'unavailable' === $loaded['state'] ) {
				return $this->retry_result( $loaded['reason_code'] );
			}
			// Any other conflict is about the scan, not this folder.
			if ( 'conflict' === $loaded['state'] && 'folder_waiting' !== $loaded['reason_code'] ) {
				return $this->fail_result( $loaded['reason_code'] );
			}
			if ( 'ok' !== $loaded['state'] ) {
				continue;
			}
			try {
				$grouped = Free_Library_Source_Work_Grouper::group( $loaded['files'], $loaded['fixed_groups'], $loaded['linked_items'], $loaded['folder'] );
			} catch ( Throwable $exception ) {
				continue;
			}
			$folders[] = array(
				'request' => $request + array( 'token' => $loaded['token'] ),
				'path'    => $loaded['folder'],
				'files'   => array_column( $loaded['files'], null, 'object_uuid' ),
				'works'   => $grouped,
			);
			foreach ( $grouped as $work ) {
				$works[] = $work;
			}
		}

		// Before matching, so that a looked-up title can find its item.
		if ( $this->lookup_source && $works ) {
			$enriched = $this->lookups->enrich( $this->lookup_source, $works );
			if ( null === $enriched ) {
				return $this->retry_result( 'lookup_read_failed' );
			}
			$works = $enriched;
			$next  = 0;
			foreach ( $folders as $index => $folder ) {
				$folders[ $index ]['works'] = array_slice( $works, $next, count( $folder['works'] ) );
				$next                      += count( $folder['works'] );
			}
		}

		$matches = array();
		$owner   = Free_Library_Own_Works::are_kept() ? Free_Library_Source_Owners::of( $source_uuid ) : null;
		// A page of large folders may hold more works than one call takes.
		foreach ( array_chunk( $works, Free_Library_Catalogue_Work_Matcher::MAX_WORKS ) as $chunk ) {
			try {
				$found = $this->matcher->match( $chunk, $owner );
			} catch ( Throwable $exception ) {
				$found = null;
			}
			if ( ! is_array( $found ) ) {
				return $this->retry_result( 'catalogue_match_failed' );
			}
			$matches = array_merge( $matches, $found );
		}

		$changed = array();
		$next    = 0;
		foreach ( $folders as $folder ) {
			$payloads = array();
			foreach ( $folder['works'] as $work ) {
				$payloads[] = Free_Library_Source_Work_Payload::build( $folder['path'], $folder['files'], $work, $matches[ $next++ ] );
			}
			$saved = $this->call_store( 'save_folder', $folder['request'] + array( 'works' => $payloads ) );
			if ( 'unavailable' === $saved['state'] ) {
				return $this->retry_result( $saved['reason_code'] );
			}
			if ( 'conflict' === $saved['state'] && 'folder_waiting' !== $saved['reason_code'] ) {
				if ( 'folder_changed' !== $saved['reason_code'] ) {
					return $this->fail_result( $saved['reason_code'] );
				}
				$changed[] = $folder['request']['folder_fingerprint'];
			}
		}
		return $again && $changed ? $this->process_folders( $source_uuid, $scan_ref, $changed, false ) : null;
	}

	/**
	 * End the run, and start the lookups when an identifier is left without an answer.
	 *
	 * @param string      $source_uuid Source UUID.
	 * @param int         $generation  Source generation.
	 * @param string      $scan_ref    Scan reference.
	 * @param string|null $run_id      Name of this run.
	 * @return array<string,mixed> Handler result.
	 */
	private function start_lookups( string $source_uuid, int $generation, string $scan_ref, ?string $run_id ): array {
		$pending = $this->lookups->pending( $this->lookup_source, (int) $this->now_seconds() );
		if ( null === $pending ) {
			return $this->retry_result( 'lookup_read_failed' );
		}
		if ( ! $pending ) {
			return $this->complete_result();
		}
		// The same name for the same run, so that a repeated slice finds the job already there.
		$lookup_run = 'run_' . substr( hash( 'sha256', 'lookups|' . $scan_ref . '|' . $run_id ), 0, 32 );
		$command    = Free_Library_Source_Enrichment_Job_Handler::build_command( $source_uuid, $generation, $scan_ref, $lookup_run );
		return $this->enqueue_command( $command );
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

	/**
	 * Enqueue the slice that goes on after the last folder passed.
	 *
	 * @param string      $source_uuid Source UUID.
	 * @param int         $generation  Source generation.
	 * @param string      $scan_ref    Scan reference.
	 * @param int         $after_id    First object of the last folder passed.
	 * @param int         $batch_limit Folders taken at a time.
	 * @param string|null $run_id      Name of this run.
	 * @return array<string,mixed> Handler result.
	 */
	private function enqueue_next_slice( string $source_uuid, int $generation, string $scan_ref, int $after_id, int $batch_limit, ?string $run_id ): array {
		return $this->enqueue_command( self::build_command( $source_uuid, $generation, $scan_ref, $after_id, $batch_limit, $run_id ) );
	}

	/**
	 * Call one operation of the proposal store.
	 *
	 * @param string              $operation One of the four operations the job uses.
	 * @param array<string,mixed> $request   Request of that operation.
	 * @return array<string,mixed> The store's result, or an unavailable one.
	 */
	private function call_store( string $operation, array $request ): array {
		try {
			$result = $this->proposal_store->{$operation}( $request );
		} catch ( Throwable $exception ) {
			$result = null;
		}
		return is_array( $result ) && is_string( $result['state'] ?? null ) && is_string( $result['reason_code'] ?? null ) ? $result : array(
			'state'       => 'unavailable',
			'reason_code' => 'transient_failure',
		);
	}
}

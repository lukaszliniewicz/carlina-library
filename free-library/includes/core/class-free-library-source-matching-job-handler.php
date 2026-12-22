<?php
/**
 * Durable job that turns the analysed files of a scan into proposals.
 *
 * One slice takes the folders that wait for grouping, a page at a time: it
 * groups each folder's files into works, matches them with the catalogue and
 * saves each folder's proposals. The store decides which folders wait, so the
 * cursor only says where the next slice goes on. No file is opened.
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
	) as $free_library_class => $free_library_file
) {
	if ( ! class_exists( $free_library_class, false ) ) {
		require_once __DIR__ . '/' . $free_library_file;
	}
}
unset( $free_library_class, $free_library_file );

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
	 * Capture the explicit matching ports and slice budget.
	 *
	 * @param object        $source_registry     Source registry exposing read_configuration().
	 * @param object        $proposal_store      Protected proposal store.
	 * @param object        $matcher             Catalogue work matcher.
	 * @param callable      $enqueue             Callable enqueueing one durable job command.
	 * @param callable|null $clock               Clock returning Unix seconds.
	 * @param callable|null $memory_usage        Memory-usage port returning bytes.
	 * @param int|null      $memory_budget_bytes Memory budget in bytes.
	 * @throws InvalidArgumentException When a dependency or budget is invalid.
	 */
	public function __construct( object $source_registry, object $proposal_store, object $matcher, callable $enqueue, ?callable $clock = null, ?callable $memory_usage = null, ?int $memory_budget_bytes = null ) {
		if ( ! method_exists( $proposal_store, 'folders_to_group' ) || ! method_exists( $proposal_store, 'load_folder' ) || ! method_exists( $proposal_store, 'save_folder' ) || ! method_exists( $matcher, 'match' ) ) {
			throw new InvalidArgumentException( 'Invalid source matching handler dependency.' );
		}
		// The job reads no file, so it needs no source roots.
		$this->set_job_ports( null, $source_registry, $enqueue, $clock, $memory_usage, $memory_budget_bytes );
		$this->proposal_store = $proposal_store;
		$this->matcher        = $matcher;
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
	 * @param string   $source_id      Source UUID.
	 * @param int      $generation     Current source generation.
	 * @param string   $scan_id        Completed scan reference.
	 * @param int|null $last_object_id First object of the last folder passed, or null for the first slice.
	 * @param int      $batch_limit    Folders taken at a time.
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
	 * Execute one bounded matching slice.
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
				return $this->complete_result();
			}
			$stopped = $this->process_folders( $scan_ref, array_column( $page['folders'], 'folder_fingerprint' ), true );
			if ( null !== $stopped ) {
				return $stopped;
			}
			$last     = end( $page['folders'] );
			$after_id = $last['first_object_id'];
			if ( $this->budget_spent( $started_at ) ) {
				return $this->enqueue_next_slice( $source_uuid, $generation, $scan_ref, $after_id, $batch_limit );
			}
		}
	}

	/**
	 * Group, match and save some folders.
	 *
	 * A folder that cannot be grouped or saved keeps its flag for a later run.
	 *
	 * @param string   $scan_ref     Scan reference.
	 * @param string[] $fingerprints Folders.
	 * @param bool     $again        Whether to take a folder that changed meanwhile once more.
	 * @return array<string,mixed>|null A handler result that ends the slice, or null to go on.
	 */
	private function process_folders( string $scan_ref, array $fingerprints, bool $again ): ?array {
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
			// A conflict here is about the scan, not this folder.
			if ( 'conflict' === $loaded['state'] ) {
				return $this->fail_result( $loaded['reason_code'] );
			}
			if ( 'ok' !== $loaded['state'] ) {
				continue;
			}
			try {
				$grouped = Free_Library_Source_Work_Grouper::group( $loaded['files'], $loaded['fixed_groups'], $loaded['linked_items'] );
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

		$matches = array();
		// A page of large folders may hold more works than one call takes.
		foreach ( array_chunk( $works, Free_Library_Catalogue_Work_Matcher::MAX_WORKS ) as $chunk ) {
			try {
				$found = $this->matcher->match( $chunk );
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
				$payloads[] = self::payload( $folder['path'], $folder['files'], $work, $matches[ $next++ ] );
			}
			$saved = $this->call_store( 'save_folder', $folder['request'] + array( 'works' => $payloads ) );
			if ( 'unavailable' === $saved['state'] ) {
				return $this->retry_result( $saved['reason_code'] );
			}
			if ( 'conflict' === $saved['state'] ) {
				if ( 'folder_changed' !== $saved['reason_code'] ) {
					return $this->fail_result( $saved['reason_code'] );
				}
				$changed[] = $folder['request']['folder_fingerprint'];
			}
		}
		return $again && $changed ? $this->process_folders( $scan_ref, $changed, false ) : null;
	}

	/**
	 * Make the proposal of one work, as the store saves it.
	 *
	 * @param string                                 $folder  Path of the folder within the source.
	 * @param array<string,array<string,mixed>>      $files   Loaded files by object uuid.
	 * @param array<string,mixed>                    $work    Work, as the grouper gives it.
	 * @param list<array{item_id:int,reason:string}> $matches Catalogue matches.
	 * @return array<string,mixed> Payload without edits, with its kind.
	 */
	private static function payload( string $folder, array $files, array $work, array $matches ): array {
		$needs_check = 'file_name' === $work['origins']['title'] || empty( $work['fields']['authors'] );
		$listed      = array();
		$duplicates  = array();
		foreach ( $work['files'] as $file ) {
			$uuid     = $file['object_uuid'];
			$listed[] = array(
				'object_uuid' => $uuid,
				'name'        => $files[ $uuid ]['name'],
				'format'      => $file['format'],
				'size_bytes'  => $file['size_bytes'],
				'reason_code' => $file['reason_code'],
			);
			if ( null !== $file['reason_code'] ) {
				$needs_check = true;
			}
			if ( null !== $files[ $uuid ]['duplicate_of'] ) {
				$duplicates[] = $files[ $uuid ]['duplicate_of'];
			}
		}

		// Only a work of nothing but copies is a duplicate; a copy that is in the catalogue says the most.
		$duplicate_of = null;
		if ( count( $duplicates ) === count( $listed ) ) {
			$duplicate_of = $duplicates[0];
			foreach ( $duplicates as $duplicate ) {
				if ( null !== $duplicate['item_id'] ) {
					$duplicate_of = $duplicate;
					break;
				}
			}
		}
		$kind = $work['kind'];
		if ( null !== $duplicate_of ) {
			$kind = 'duplicate_file';
		} elseif ( 'new_version' !== $kind && $matches ) {
			// A title alone may be another book's: that work stays new, for a person to look at.
			if ( 'title' === $matches[0]['reason'] ) {
				$needs_check = true;
			} else {
				$kind = 'known_work';
			}
		}

		$payload = array(
			'schema'         => 1,
			'folder'         => $folder,
			'arrangement'    => $work['arrangement'],
			'item_id'        => $work['item_id'],
			'item_type'      => $work['item_type'],
			'fields'         => $work['fields'],
			'origins'        => $work['origins'],
			'file_title'     => $work['file_title'],
			'files'          => $listed,
			'metadata_files' => $work['metadata_files'],
			'cover'          => $work['cover'],
			'matches'        => $matches,
			'duplicate_of'   => $duplicate_of,
			'needs_check'    => $needs_check,
		);
		if ( ! self::fits( $payload ) ) {
			unset( $payload['fields']['description'], $payload['origins']['description'] );
		}
		if ( ! self::fits( $payload ) ) {
			// The item a version belongs to, the matches and the copied file are kept: without them the kind says nothing.
			$payload = array_replace(
				$payload,
				array(
					'item_type'      => null,
					'fields'         => array( 'title' => $payload['fields']['title'] ),
					'origins'        => array( 'title' => $payload['origins']['title'] ),
					'metadata_files' => array(),
					'cover'          => null,
				)
			);
		}
		return $payload + array( 'kind' => $kind );
	}

	/**
	 * Check that a payload can be stored once the store has added its edits.
	 *
	 * @param array<string,mixed> $payload Payload without edits.
	 * @return bool
	 */
	private static function fits( array $payload ): bool {
		return 'accepted' === Free_Library_Source_Canonical_JSON::encode( $payload + array( 'edits' => array() ) )['state'];
	}

	/**
	 * Enqueue the slice that goes on after the last folder passed.
	 *
	 * @param string $source_uuid Source UUID.
	 * @param int    $generation  Source generation.
	 * @param string $scan_ref    Scan reference.
	 * @param int    $after_id    First object of the last folder passed.
	 * @param int    $batch_limit Folders taken at a time.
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
	 * Call one operation of the proposal store.
	 *
	 * @param string              $operation folders_to_group, load_folder or save_folder.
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

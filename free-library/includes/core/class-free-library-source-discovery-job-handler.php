<?php
/**
 * Bounded server-folder discovery slice handler for the durable job runner.
 *
 * One invocation continues from the scan session's current cursor, applies
 * bounded enumerator pages until the cursor completes or the slice budget is
 * spent, and chains the next slice through the durable job store.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! interface_exists( 'Free_Library_Durable_Job_Handler', false ) ) {
	require_once __DIR__ . '/interface-free-library-durable-job-handler.php';
}
if ( ! class_exists( 'Free_Library_Source_Canonical_JSON', false ) ) {
	require_once __DIR__ . '/class-free-library-source-canonical-json.php';
}
if ( ! class_exists( 'Free_Library_Source_Roots_Reader', false ) ) {
	require_once __DIR__ . '/class-free-library-source-roots-reader.php';
}
if ( ! class_exists( 'Free_Library_Local_Mount_Allowlist', false ) ) {
	require_once __DIR__ . '/class-free-library-local-mount-allowlist.php';
}
if ( ! class_exists( 'Free_Library_Local_Mount_Source', false ) ) {
	require_once __DIR__ . '/class-free-library-local-mount-source.php';
}
if ( ! class_exists( 'Free_Library_Local_Mount_Scan_Enumerator', false ) ) {
	require_once __DIR__ . '/class-free-library-local-mount-scan-enumerator.php';
}

/**
 * Execute one bounded source_discovery durable-job slice.
 */
final class Free_Library_Source_Discovery_Job_Handler implements Free_Library_Durable_Job_Handler {
	const SCHEMA_VERSION             = 1;
	const JOB_KIND                   = 'source_discovery';
	const MAX_ATTEMPTS               = 5;
	const SLICE_BUDGET_SECONDS       = 15.0;
	const DEFAULT_BATCH_LIMIT        = 100;
	const RETRY_DELAY_SECONDS        = 5;
	const DEFAULT_MEMORY_BYTES       = 134217728;
	const FAILURE_FINGERPRINT_DOMAIN = 'free-library/source-discovery-failure/v1';

	/**
	 * Composition-time roots reader.
	 *
	 * @var Free_Library_Source_Roots_Reader
	 */
	private $roots_reader;

	/**
	 * Allowlist composed from the accepted roots.
	 *
	 * @var Free_Library_Local_Mount_Allowlist
	 */
	private $allowlist;

	/**
	 * Protected source registry for source and configuration reads.
	 *
	 * @var object
	 */
	private $source_registry;

	/**
	 * Protected scan store used by this slice and its enumerator.
	 *
	 * @var object
	 */
	private $scan_store;

	/**
	 * Callable enqueueing the next durable slice job.
	 *
	 * @var callable
	 */
	private $enqueue;

	/**
	 * Monotonic-compatible clock returning Unix seconds as int or float.
	 *
	 * @var callable
	 */
	private $clock;

	/**
	 * Memory-usage port returning bytes.
	 *
	 * @var callable
	 */
	private $memory_usage;

	/**
	 * Memory budget in bytes.
	 *
	 * @var int
	 */
	private $memory_budget_bytes;

	/**
	 * Capture the explicit discovery ports and slice budget.
	 *
	 * @param Free_Library_Source_Roots_Reader   $roots_reader       Composition-time roots reader.
	 * @param Free_Library_Local_Mount_Allowlist $allowlist        Allowlist composed from accepted roots.
	 * @param object                             $source_registry    Source registry exposing read_configuration().
	 * @param object                             $scan_store         Protected scan store.
	 * @param callable                           $enqueue            Callable enqueueing one durable job command.
	 * @param callable|null                      $clock              Clock returning Unix seconds.
	 * @param callable|null                      $memory_usage       Memory-usage port returning bytes.
	 * @param int|null                           $memory_budget_bytes Memory budget in bytes.
	 * @throws InvalidArgumentException When a dependency or budget is invalid.
	 */
	public function __construct( Free_Library_Source_Roots_Reader $roots_reader, Free_Library_Local_Mount_Allowlist $allowlist, object $source_registry, object $scan_store, callable $enqueue, ?callable $clock = null, ?callable $memory_usage = null, ?int $memory_budget_bytes = null ) {
		if ( ! method_exists( $source_registry, 'read_configuration' ) || ! method_exists( $scan_store, 'inspect_session' ) || ! method_exists( $scan_store, 'load_cursor' ) || ! method_exists( $scan_store, 'complete_session' ) || ! method_exists( $scan_store, 'fail_session' ) ) {
			throw new InvalidArgumentException( 'Invalid source discovery handler dependency.' );
		}
		$memory_budget_bytes = null === $memory_budget_bytes ? self::DEFAULT_MEMORY_BYTES : $memory_budget_bytes;
		if ( $memory_budget_bytes < 1 ) {
			throw new InvalidArgumentException( 'Invalid source discovery memory budget.' );
		}
		$this->roots_reader        = $roots_reader;
		$this->allowlist           = $allowlist;
		$this->source_registry     = $source_registry;
		$this->scan_store          = $scan_store;
		$this->enqueue             = $enqueue;
		$this->clock               = null === $clock ? static function (): float {
			return microtime( true );
		} : $clock;
		$this->memory_usage        = null === $memory_usage ? static function (): int {
			return memory_get_usage( true );
		} : $memory_usage;
		$this->memory_budget_bytes = $memory_budget_bytes;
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
	 * Build one canonical source_discovery durable command with its fingerprint.
	 *
	 * @param string      $source_id                   Source UUID.
	 * @param int         $source_configuration_generation Current source generation.
	 * @param string      $scan_id                     Scan reference.
	 * @param string|null $cursor_id                   Session cursor identifier, or null for the first slice.
	 * @param string|null $cursor_fingerprint          Session cursor fingerprint, or null for the first slice.
	 * @param int         $batch_limit                 Enumerator page limit.
	 * @param int         $max_attempts                Durable attempt ceiling.
	 * @return array<string,mixed>|null Command envelope or null when invalid.
	 */
	public static function build_command( string $source_id, int $source_configuration_generation, string $scan_id, ?string $cursor_id, ?string $cursor_fingerprint, int $batch_limit, int $max_attempts = self::MAX_ATTEMPTS ): ?array {
		if ( ! self::valid_uuid( $source_id ) || $source_configuration_generation < 1 || ! self::valid_scan_ref( $scan_id ) || $batch_limit < 1 || $batch_limit > 100 || $max_attempts < 1 || $max_attempts > 10 || ! self::valid_cursor_pair_fields( $cursor_id, $cursor_fingerprint ) ) {
			return null;
		}
		$payload = array(
			'schema_version'     => self::SCHEMA_VERSION,
			'scan_id'            => $scan_id,
			'cursor_id'          => $cursor_id,
			'cursor_fingerprint' => $cursor_fingerprint,
			'batch_limit'        => $batch_limit,
		);
		$encoded = Free_Library_Source_Canonical_JSON::encode(
			array(
				'kind'                            => self::JOB_KIND,
				'payload_schema_version'          => self::SCHEMA_VERSION,
				'max_attempts'                    => $max_attempts,
				'source_id'                       => $source_id,
				'source_configuration_generation' => $source_configuration_generation,
				'payload'                         => $payload,
			)
		);
		if ( 'accepted' !== ( $encoded['state'] ?? null ) || ! is_string( $encoded['fingerprint'] ?? null ) ) {
			return null;
		}
		return array(
			'schema_version'                  => 1,
			'kind'                            => self::JOB_KIND,
			'payload_schema_version'          => self::SCHEMA_VERSION,
			'max_attempts'                    => $max_attempts,
			'idempotency_fingerprint'         => $encoded['fingerprint'],
			'source_id'                       => $source_id,
			'source_configuration_generation' => $source_configuration_generation,
			'payload'                         => $payload,
		);
	}

	/**
	 * Execute one bounded discovery slice.
	 *
	 * @param array<string,mixed> $job_envelope Claimed durable job envelope.
	 * @return array<string,mixed>
	 */
	public function handle( array $job_envelope ): array {
		$validated = self::validate_job_envelope( $job_envelope );
		if ( null === $validated ) {
			return $this->fail_result( 'invalid_envelope' );
		}
		$open_session = null;
		$result       = $this->execute_slice( $validated, $open_session );
		$outcome      = $result['outcome'] ?? null;
		$final_retry  = 'retry' === $outcome && $validated['attempt'] >= $validated['max_attempts'];
		if ( 'fail' === $outcome || $final_retry ) {
			if ( is_array( $open_session ) && in_array( $open_session['lifecycle_state'], array( 'prepared', 'active' ), true ) && $open_session['source_uuid'] === $validated['source_id'] ) {
				$this->settle_open_session( $open_session );
			}
			if ( $final_retry ) {
				return $this->result(
					'fail',
					'permanent_failure',
					$result['counts'] ?? array(),
					null,
					null,
					null,
					is_string( $result['error_fingerprint'] ?? null ) ? $result['error_fingerprint'] : self::failure_fingerprint( 'final_attempt_retry' )
				);
			}
		}
		return $result;
	}

	/**
	 * Execute the slice body while tracking the open scan session for settlement.
	 *
	 * @param array<string,mixed>      $validated    Validated slice request.
	 * @param array<string,mixed>|null $open_session Current open session descriptor by reference.
	 * @return array<string,mixed>
	 */
	private function execute_slice( array $validated, ?array &$open_session ): array {
		$scan_ref    = $validated['scan_id'];
		$source_uuid = $validated['source_id'];
		$generation  = $validated['source_configuration_generation'];
		$batch_limit = $validated['batch_limit'];

		$inspection = $this->inspect_session( $scan_ref );
		if ( 'ok' !== $inspection['state'] ) {
			if ( in_array( $inspection['reason_code'], array( 'not_found', 'invalid_request' ), true ) ) {
				return $this->fail_result( $inspection['reason_code'] );
			}
			return $this->retry_result( $inspection['reason_code'] );
		}
		$session      = $inspection['session'];
		$open_session = $session;
		if ( in_array( $session['lifecycle_state'], array( 'completed', 'failed' ), true ) ) {
			return $this->complete_result();
		}
		if ( $session['source_uuid'] !== $source_uuid ) {
			return $this->fail_result( 'source_mismatch' );
		}
		if ( $session['source_configuration_generation'] !== $generation ) {
			return $this->fail_session_and_result( $session, 'stale_generation' );
		}

		$context = $this->resolve_source_context( $session, $source_uuid, $generation );
		if ( isset( $context['result'] ) ) {
			return $context['result'];
		}
		$source = new Free_Library_Local_Mount_Source( $source_uuid, $context['label'], true, $generation, $context['mount_alias'], $this->allowlist, null, array(), $context['folder'] );
		$ready  = $source->readiness();
		if ( 'ready' !== ( $ready['state'] ?? null ) ) {
			return $this->fail_session_and_result( $session, 'root_not_ready' );
		}
		$enumerator = new Free_Library_Local_Mount_Scan_Enumerator( $source_uuid, $generation, $context['mount_alias'], $this->allowlist, $this->scan_store, array(), $context['folder'] );

		$started_at = $this->now_seconds();
		if ( null === $started_at ) {
			return $this->retry_result( 'clock_unavailable' );
		}
		$conflicts     = 0;
		$pages_applied = 0;

		while ( true ) {
			$loaded = $this->load_cursor( $session, $scan_ref );
			if ( 'ok' !== $loaded['state'] ) {
				if ( 'conflict' === $loaded['state'] && 'conflict' === $loaded['reason_code'] ) {
					$recovered = $this->recover_conflict( $conflicts, $scan_ref, $session, $open_session, $source_uuid, $generation, $enumerator );
					if ( null !== $recovered ) {
						return $recovered;
					}
					continue;
				}
				if ( 'unavailable' === $loaded['state'] || in_array( $loaded['reason_code'], array( 'transient_failure', 'not_ready' ), true ) ) {
					return $this->retry_result( $loaded['reason_code'] );
				}
				return $this->fail_result( $loaded['reason_code'] );
			}
			if ( self::cursor_complete( $loaded['cursor'] ) ) {
				$completed = $this->complete_session( $session, $scan_ref );
				if ( 'ok' === $completed['state'] ) {
					return $this->complete_result();
				}
				if ( 'conflict' === $completed['state'] && 'conflict' === $completed['reason_code'] ) {
					$recovered = $this->recover_conflict( $conflicts, $scan_ref, $session, $open_session, $source_uuid, $generation, $enumerator );
					if ( null !== $recovered ) {
						return $recovered;
					}
					continue;
				}
				if ( 'unavailable' === $completed['state'] || in_array( $completed['reason_code'], array( 'transient_failure', 'not_ready' ), true ) ) {
					return $this->retry_result( $completed['reason_code'] );
				}
				return $this->fail_result( $completed['reason_code'] );
			}
			if ( $pages_applied > 0 && $this->budget_spent( $started_at ) ) {
				return $this->enqueue_next_slice( $session, $scan_ref, $source_uuid, $generation, $batch_limit );
			}

			$page = $enumerator->enumerate_page(
				array(
					'schema_version'              => 1,
					'scan_ref'                    => $scan_ref,
					'expected_revision'           => $session['revision'],
					'expected_cursor_fingerprint' => $session['cursor_fingerprint'],
					'actor'                       => $session['created_by'],
					'limit'                       => $batch_limit,
				)
			);
			if ( is_array( $page ) && 'ok' === ( $page['state'] ?? null ) && 'accepted' === ( $page['reason_code'] ?? null ) && isset( $page['session'] ) && self::valid_session_descriptor( $page['session'] ) ) {
				$session      = $page['session'];
				$open_session = $session;
				++$pages_applied;
				continue;
			}
			$state  = is_array( $page ) && is_string( $page['state'] ?? null ) ? $page['state'] : 'unavailable';
			$reason = is_array( $page ) && is_string( $page['reason_code'] ?? null ) ? $page['reason_code'] : 'transient_failure';
			if ( 'conflict' === $state && 'conflict' === $reason ) {
				$recovered = $this->recover_conflict( $conflicts, $scan_ref, $session, $open_session, $source_uuid, $generation, $enumerator );
				if ( null !== $recovered ) {
					return $recovered;
				}
				continue;
			}
			if ( 'conflict' === $state && 'stale_session' === $reason ) {
				return $this->fail_result( 'stale_session' );
			}
			if ( 'conflict' === $state && 'scan_in_progress' === $reason ) {
				return $this->fail_session_and_result( $session, 'scan_in_progress' );
			}
			if ( 'failed' === $state && in_array( $reason, array( 'directory_limit', 'traversal_depth_limit', 'entry_name_limit', 'invalid_request' ), true ) ) {
				return $this->fail_session_and_result( $session, $reason );
			}
			if ( 'unavailable' === $state || in_array( $reason, array( 'transient_failure', 'not_ready' ), true ) ) {
				return $this->retry_result( $reason );
			}
			return $this->retry_result( $reason );
		}
	}

	/**
	 * Fail the tracked open session before returning a terminal failure.
	 *
	 * @param array<string,mixed> $session Open session descriptor.
	 * @return void
	 */
	private function settle_open_session( array $session ): void {
		$failed = $this->call_fail_session( $session );
		if ( 'conflict' !== ( $failed['state'] ?? null ) ) {
			return;
		}
		$inspected = $this->inspect_session( $session['scan_ref'] );
		if ( 'ok' === $inspected['state'] && in_array( $inspected['session']['lifecycle_state'], array( 'prepared', 'active' ), true ) && $inspected['session']['source_uuid'] === $session['source_uuid'] ) {
			$this->call_fail_session( $inspected['session'] );
		}
	}

	/**
	 * Validate and decode the job envelope and payload.
	 *
	 * @param array<string,mixed> $job_envelope Claimed envelope.
	 * @return array<string,mixed>|null
	 */
	private static function validate_job_envelope( array $job_envelope ): ?array {
		if ( ! isset( $job_envelope['command'] ) || ! is_array( $job_envelope['command'] ) ) {
			return null;
		}
		$command = $job_envelope['command'];
		$keys    = array( 'schema_version', 'kind', 'payload_schema_version', 'max_attempts', 'idempotency_fingerprint', 'source_id', 'source_configuration_generation', 'payload' );
		if ( array_keys( $command ) !== $keys || 1 !== $command['schema_version'] || self::JOB_KIND !== $command['kind'] || self::SCHEMA_VERSION !== $command['payload_schema_version'] || ! self::valid_uuid( $command['source_id'] ) || ! is_int( $command['source_configuration_generation'] ) || $command['source_configuration_generation'] < 1 || ! is_array( $command['payload'] ) ) {
			return null;
		}
		$payload = $command['payload'];
		if ( array_keys( $payload ) !== array( 'schema_version', 'scan_id', 'cursor_id', 'cursor_fingerprint', 'batch_limit' ) || self::SCHEMA_VERSION !== $payload['schema_version'] || ! self::valid_scan_ref( $payload['scan_id'] ) || ! self::valid_nullable_opaque_id( $payload['cursor_id'] ) || ! self::valid_nullable_fingerprint( $payload['cursor_fingerprint'] ) || ! is_int( $payload['batch_limit'] ) || $payload['batch_limit'] < 1 || $payload['batch_limit'] > 100 ) {
			return null;
		}
		$attempt      = $job_envelope['attempt'] ?? 1;
		$max_attempts = $job_envelope['max_attempts'] ?? ( is_int( $command['max_attempts'] ) ? $command['max_attempts'] : 5 );
		if ( ! is_int( $attempt ) || $attempt < 1 || ! is_int( $max_attempts ) || $max_attempts < 1 || $max_attempts > 10 ) {
			return null;
		}
		return array(
			'source_id'                       => $command['source_id'],
			'source_configuration_generation' => $command['source_configuration_generation'],
			'scan_id'                         => $payload['scan_id'],
			'batch_limit'                     => $payload['batch_limit'],
			'attempt'                         => $attempt,
			'max_attempts'                    => $max_attempts,
		);
	}

	/**
	 * Resolve the source, configuration and root alias for this slice.
	 *
	 * @param array<string,mixed> $session     Current session descriptor.
	 * @param string              $source_uuid Expected source UUID.
	 * @param int                 $generation  Expected source generation.
	 * @return array<string,mixed> Context fields or a handler result under key result.
	 */
	private function resolve_source_context( array $session, string $source_uuid, int $generation ): array {
		try {
			$result = $this->source_registry->read_configuration(
				array(
					'schema_version' => 1,
					'source_id'      => $source_uuid,
				)
			);
		} catch ( Throwable $exception ) {
			return array( 'result' => $this->retry_result( 'source_read_failed' ) );
		}
		if ( ! is_array( $result ) ) {
			return array( 'result' => $this->retry_result( 'source_read_failed' ) );
		}
		if ( 'ok' !== ( $result['state'] ?? null ) || 'accepted' !== ( $result['reason_code'] ?? null ) || ! isset( $result['source'], $result['configuration'] ) || ! is_array( $result['source'] ) || ! is_array( $result['configuration'] ) ) {
			$reason = is_string( $result['reason_code'] ?? null ) ? $result['reason_code'] : 'transient_failure';
			if ( in_array( $reason, array( 'source_not_found', 'invalid_command', 'malformed_state' ), true ) ) {
				return array( 'result' => $this->fail_session_and_result( $session, $reason ) );
			}
			return array( 'result' => $this->retry_result( 'source_read_failed' ) );
		}
		$source = $result['source'];
		if ( 'local_mount' !== ( $source['source_type'] ?? null ) ) {
			return array( 'result' => $this->fail_session_and_result( $session, 'unsupported_source_type' ) );
		}
		if ( true !== ( $source['enabled'] ?? null ) ) {
			return array( 'result' => $this->fail_session_and_result( $session, 'source_disabled' ) );
		}
		if ( $generation !== ( $source['configuration_generation'] ?? null ) || $generation !== $session['source_configuration_generation'] ) {
			return array( 'result' => $this->fail_session_and_result( $session, 'stale_generation' ) );
		}
		$configuration = $result['configuration'];
		$config_keys   = array_keys( $configuration );
		sort( $config_keys, SORT_STRING );
		$whole_root = array( 'mount_alias' );
		$folder     = array( 'folder', 'mount_alias' );
		if ( ( $whole_root !== $config_keys && $folder !== $config_keys ) || ! Free_Library_Source_Roots_Reader::valid_alias( $configuration['mount_alias'] ?? null ) ) {
			return array( 'result' => $this->fail_session_and_result( $session, 'invalid_configuration' ) );
		}
		$mount_alias = $configuration['mount_alias'];
		$folder_path = null;
		if ( $folder === $config_keys ) {
			if ( ! Free_Library_Local_Mount_Allowlist::valid_locator( $configuration['folder'] ?? null ) ) {
				return array( 'result' => $this->fail_session_and_result( $session, 'invalid_configuration' ) );
			}
			$folder_path = $configuration['folder'];
		}
		$accepted = $this->roots_reader->accepted_roots();
		if ( ! isset( $accepted[ $mount_alias ] ) ) {
			if ( array() === $accepted ) {
				return array( 'result' => $this->fail_session_and_result( $session, 'source_roots_unavailable' ) );
			}
			foreach ( $this->roots_reader->refused_roots() as $refused ) {
				if ( $mount_alias === $refused['alias'] ) {
					return array( 'result' => $this->fail_session_and_result( $session, 'root_refused' ) );
				}
			}
			return array( 'result' => $this->fail_session_and_result( $session, 'root_not_configured' ) );
		}
		return array(
			'label'       => (string) ( $source['label'] ?? '' ),
			'mount_alias' => $mount_alias,
			'folder'      => $folder_path,
		);
	}

	/**
	 * Recover once from a store CAS conflict by reloading the session.
	 *
	 * @param int                      $conflicts     Conflict counter.
	 * @param string                   $scan_ref      Scan reference.
	 * @param array<string,mixed>      $session       Current session descriptor by reference.
	 * @param array<string,mixed>|null $open_session Open session descriptor by reference.
	 * @param string                   $source_uuid   Expected source UUID.
	 * @param int                      $generation    Expected source generation.
	 * @param object                   $enumerator    Enumerator to rebuild when the context changed.
	 * @return array<string,mixed>|null Handler result to return, or null to continue.
	 */
	private function recover_conflict( int &$conflicts, string $scan_ref, array &$session, ?array &$open_session, string $source_uuid, int $generation, object &$enumerator ): ?array {
		if ( $conflicts >= 1 ) {
			return $this->retry_result( 'conflict' );
		}
		++$conflicts;
		$reloaded = $this->inspect_session( $scan_ref );
		if ( 'ok' !== $reloaded['state'] ) {
			if ( in_array( $reloaded['reason_code'], array( 'not_found', 'invalid_request' ), true ) ) {
				return $this->fail_result( $reloaded['reason_code'] );
			}
			return $this->retry_result( $reloaded['reason_code'] );
		}
		$session      = $reloaded['session'];
		$open_session = $session;
		if ( in_array( $session['lifecycle_state'], array( 'completed', 'failed' ), true ) ) {
			return $this->complete_result();
		}
		if ( $session['source_uuid'] !== $source_uuid ) {
			return $this->fail_result( 'source_mismatch' );
		}
		if ( $session['source_configuration_generation'] !== $generation ) {
			return $this->fail_session_and_result( $session, 'stale_generation' );
		}
		$context = $this->resolve_source_context( $session, $source_uuid, $generation );
		if ( isset( $context['result'] ) ) {
			return $context['result'];
		}
		$enumerator = new Free_Library_Local_Mount_Scan_Enumerator( $source_uuid, $generation, $context['mount_alias'], $this->allowlist, $this->scan_store, array(), $context['folder'] );
		return null;
	}

	/**
	 * Enqueue the next slice at the current session cursor.
	 *
	 * @param array<string,mixed> $session     Current session descriptor.
	 * @param string              $scan_ref    Scan reference.
	 * @param string              $source_uuid Source UUID.
	 * @param int                 $generation  Source generation.
	 * @param int                 $batch_limit Page limit.
	 * @return array<string,mixed> Handler result.
	 */
	private function enqueue_next_slice( array $session, string $scan_ref, string $source_uuid, int $generation, int $batch_limit ): array {
		$cursor_id = 'session_revision_' . $session['revision'];
		$command   = self::build_command( $source_uuid, $generation, $scan_ref, $cursor_id, $session['cursor_fingerprint'], $batch_limit );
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
		$reason = is_array( $result ) && is_string( $result['reason_code'] ?? null ) ? $result['reason_code'] : 'transient_failure';
		if ( 'stale_generation' === $reason ) {
			return $this->fail_session_and_result( $session, 'stale_generation' );
		}
		if ( 'not_found' === $reason ) {
			return $this->fail_session_and_result( $session, 'source_not_found' );
		}
		if ( ! is_array( $result ) || 'unavailable' === ( $result['state'] ?? null ) || in_array( $reason, array( 'transient_failure', 'not_ready' ), true ) ) {
			return $this->retry_result( 'enqueue_transient_failure' );
		}
		return $this->fail_result( 'enqueue_' . ( 1 === preg_match( '/^[a-z_]{1,32}$/D', $reason ) ? $reason : 'failed' ) );
	}

	/**
	 * Fail the session when possible and return the finite failure result.
	 *
	 * @param array<string,mixed> $session Current session descriptor.
	 * @param string              $reason  Finite failure reason.
	 * @return array<string,mixed> Handler result.
	 */
	private function fail_session_and_result( array $session, string $reason ): array {
		$failed = $this->call_fail_session( $session );
		if ( 'ok' === $failed['state'] ) {
			return $this->fail_result( $reason );
		}
		if ( 'conflict' === $failed['state'] ) {
			$inspected = $this->inspect_session( $session['scan_ref'] );
			if ( 'ok' === $inspected['state'] && in_array( $inspected['session']['lifecycle_state'], array( 'completed', 'failed' ), true ) ) {
				return $this->complete_result();
			}
		}
		return $this->retry_result( 'fail_session_failed' );
	}

	/**
	 * Call the scan store's fail_session operation.
	 *
	 * @param array<string,mixed> $session Current session descriptor.
	 * @return array<string,mixed>
	 */
	private function call_fail_session( array $session ): array {
		try {
			$result = $this->scan_store->fail_session(
				array(
					'schema_version'              => 1,
					'scan_ref'                    => $session['scan_ref'],
					'expected_revision'           => $session['revision'],
					'expected_cursor_fingerprint' => $session['cursor_fingerprint'],
					'actor'                       => $session['created_by'],
				)
			);
		} catch ( Throwable $exception ) {
			return self::unavailable_result();
		}
		return is_array( $result ) && is_string( $result['state'] ?? null ) && is_string( $result['reason_code'] ?? null ) ? $result : self::unavailable_result();
	}

	/**
	 * Call the scan store's complete_session operation.
	 *
	 * @param array<string,mixed> $session  Current session descriptor.
	 * @param string              $scan_ref Scan reference.
	 * @return array<string,mixed>
	 */
	private function complete_session( array $session, string $scan_ref ): array {
		try {
			$result = $this->scan_store->complete_session(
				array(
					'schema_version'              => 1,
					'scan_ref'                    => $scan_ref,
					'expected_revision'           => $session['revision'],
					'expected_cursor_fingerprint' => $session['cursor_fingerprint'],
					'actor'                       => $session['created_by'],
				)
			);
		} catch ( Throwable $exception ) {
			return self::unavailable_result();
		}
		return is_array( $result ) && is_string( $result['state'] ?? null ) && is_string( $result['reason_code'] ?? null ) ? $result : self::unavailable_result();
	}

	/**
	 * Inspect one scan session through the protected store.
	 *
	 * @param string $scan_ref Scan reference.
	 * @return array<string,mixed>
	 */
	private function inspect_session( string $scan_ref ): array {
		try {
			$result = $this->scan_store->inspect_session(
				array(
					'schema_version' => 1,
					'scan_ref'       => $scan_ref,
				)
			);
		} catch ( Throwable $exception ) {
			return self::unavailable_result();
		}
		if ( ! is_array( $result ) || 1 !== ( $result['schema_version'] ?? null ) ) {
			return self::unavailable_result();
		}
		if ( 'ok' === ( $result['state'] ?? null ) ) {
			if ( 'accepted' !== ( $result['reason_code'] ?? null ) || ! isset( $result['session'] ) || ! self::valid_session_descriptor( $result['session'] ) ) {
				return self::unavailable_result();
			}
			return $result;
		}
		if ( in_array( $result['state'] ?? null, array( 'failed', 'unavailable', 'conflict' ), true ) && is_string( $result['reason_code'] ?? null ) ) {
			return $result;
		}
		return self::unavailable_result();
	}

	/**
	 * Load the current session cursor through the protected store.
	 *
	 * @param array<string,mixed> $session  Session descriptor.
	 * @param string              $scan_ref Scan reference.
	 * @return array<string,mixed>
	 */
	private function load_cursor( array $session, string $scan_ref ): array {
		try {
			$result = $this->scan_store->load_cursor(
				array(
					'schema_version'     => 1,
					'scan_ref'           => $scan_ref,
					'revision'           => $session['revision'],
					'cursor_fingerprint' => $session['cursor_fingerprint'],
				)
			);
		} catch ( Throwable $exception ) {
			return self::unavailable_result();
		}
		if ( ! is_array( $result ) || 1 !== ( $result['schema_version'] ?? null ) || ! is_string( $result['state'] ?? null ) || ! is_string( $result['reason_code'] ?? null ) ) {
			return self::unavailable_result();
		}
		if ( 'ok' === $result['state'] ) {
			if ( 'accepted' !== $result['reason_code'] || ! isset( $result['cursor'] ) || ! is_array( $result['cursor'] ) || ! is_string( $result['cursor_fingerprint'] ?? null ) || ! hash_equals( $session['cursor_fingerprint'], $result['cursor_fingerprint'] ) ) {
				return self::unavailable_result();
			}
		}
		return $result;
	}

	/**
	 * Check whether a loaded cursor is complete.
	 *
	 * @param array<string,mixed> $cursor Cursor document.
	 * @return bool
	 */
	private static function cursor_complete( array $cursor ): bool {
		if ( 3 === ( $cursor['schema_version'] ?? null ) ) {
			return true === ( $cursor['complete'] ?? null );
		}
		return isset( $cursor['frames'] ) && is_array( $cursor['frames'] ) && array() === $cursor['frames'];
	}

	/**
	 * Check whether the slice time or memory budget is spent.
	 *
	 * @param float $started_at Start timestamp in seconds.
	 * @return bool
	 */
	private function budget_spent( float $started_at ): bool {
		$now = $this->now_seconds();
		if ( null !== $now && $now - $started_at >= self::SLICE_BUDGET_SECONDS ) {
			return true;
		}
		try {
			$memory = call_user_func( $this->memory_usage );
		} catch ( Throwable $exception ) {
			return true;
		}
		return is_int( $memory ) && $memory >= $this->memory_budget_bytes;
	}

	/**
	 * Read the injected Unix-seconds clock.
	 *
	 * @return float|null
	 */
	private function now_seconds(): ?float {
		try {
			$value = call_user_func( $this->clock );
		} catch ( Throwable $exception ) {
			return null;
		}
		return is_int( $value ) || is_float( $value ) ? (float) $value : null;
	}

	/**
	 * Validate one scan-session descriptor from the protected store.
	 *
	 * @param mixed $session Candidate descriptor.
	 * @return bool
	 */
	private static function valid_session_descriptor( $session ): bool {
		$keys = array( 'scan_ref', 'source_uuid', 'source_configuration_generation', 'traversal_contract_version', 'traversal_policy_fingerprint', 'lifecycle_state', 'revision', 'cursor_fingerprint', 'counts', 'created_by', 'updated_by', 'created_at', 'updated_at', 'completed_at' );
		if ( ! is_array( $session ) || array_keys( $session ) !== $keys || ! self::valid_scan_ref( $session['scan_ref'] ) || ! self::valid_uuid( $session['source_uuid'] ) || ! is_int( $session['source_configuration_generation'] ) || $session['source_configuration_generation'] < 1 || ! in_array( $session['traversal_contract_version'], array( 1, 2, 3 ), true ) || ! self::valid_fingerprint( $session['traversal_policy_fingerprint'] ) || ! in_array( $session['lifecycle_state'], array( 'prepared', 'active', 'completed', 'failed' ), true ) || ! is_int( $session['revision'] ) || $session['revision'] < 1 || ! self::valid_fingerprint( $session['cursor_fingerprint'] ) || ! is_int( $session['created_by'] ) || $session['created_by'] < 1 || ! is_int( $session['updated_by'] ) || $session['updated_by'] < 1 || ! self::valid_timestamp( $session['created_at'] ) || ! self::valid_timestamp( $session['updated_at'] ) || ( null !== $session['completed_at'] && ! self::valid_timestamp( $session['completed_at'] ) ) ) {
			return false;
		}
		$counts = $session['counts'];
		if ( ! is_array( $counts ) || array_keys( $counts ) !== array( 'examined_count', 'observed_count', 'finding_count' ) || ! is_int( $counts['examined_count'] ) || ! is_int( $counts['observed_count'] ) || ! is_int( $counts['finding_count'] ) || $counts['examined_count'] < 0 || $counts['observed_count'] < 0 || $counts['finding_count'] < 0 || $counts['examined_count'] !== $counts['observed_count'] + $counts['finding_count'] ) {
			return false;
		}
		return ( in_array( $session['lifecycle_state'], array( 'completed', 'failed' ), true ) ) === ( null !== $session['completed_at'] );
	}

	/**
	 * Build one complete handler result.
	 *
	 * @return array<string,mixed>
	 */
	private function complete_result(): array {
		return $this->result( 'complete', 'accepted' );
	}

	/**
	 * Build one retry handler result with a bounded delay.
	 *
	 * @param string $reason Finite retry reason token.
	 * @return array<string,mixed>
	 */
	private function retry_result( string $reason ): array {
		return $this->result( 'retry', 'transient_failure', array(), null, null, self::RETRY_DELAY_SECONDS, self::failure_fingerprint( $reason ) );
	}

	/**
	 * Build one terminal failure handler result.
	 *
	 * @param string $reason Finite failure reason token.
	 * @return array<string,mixed>
	 */
	private function fail_result( string $reason ): array {
		return $this->result( 'fail', 'permanent_failure', array(), null, null, null, self::failure_fingerprint( $reason ) );
	}

	/**
	 * Build one exact handler result envelope.
	 *
	 * @param string            $outcome Outcome.
	 * @param string            $reason_code Finite outcome reason.
	 * @param array<string,int> $counts Progress counters.
	 * @param string|null       $cursor_id Cursor identifier.
	 * @param string|null       $cursor_fingerprint Cursor fingerprint.
	 * @param int|null          $retry_delay_seconds Retry delay.
	 * @param string|null       $error_fingerprint Error fingerprint.
	 * @return array<string,mixed>
	 */
	private function result( string $outcome, string $reason_code, array $counts = array(), ?string $cursor_id = null, ?string $cursor_fingerprint = null, ?int $retry_delay_seconds = null, ?string $error_fingerprint = null ): array {
		return array(
			'schema_version'      => 1,
			'outcome'             => $outcome,
			'reason_code'         => $reason_code,
			'counts'              => $counts,
			'cursor_id'           => $cursor_id,
			'cursor_fingerprint'  => $cursor_fingerprint,
			'retry_delay_seconds' => $retry_delay_seconds,
			'error_fingerprint'   => $error_fingerprint,
		);
	}

	/**
	 * Build one finite failure fingerprint.
	 *
	 * @param string $reason Reason token.
	 * @return string
	 */
	private static function failure_fingerprint( string $reason ): string {
		$token = 1 === preg_match( '/^[a-z0-9_]{1,64}$/D', $reason ) ? $reason : 'unknown';
		return hash( 'sha256', self::FAILURE_FINGERPRINT_DOMAIN . '|' . $token );
	}

	/**
	 * Build one finite unavailable store result.
	 *
	 * @return array<string,mixed>
	 */
	private static function unavailable_result(): array {
		return array(
			'schema_version'  => 1,
			'state'           => 'unavailable',
			'session'         => null,
			'active_scan_ref' => null,
			'reason_code'     => 'transient_failure',
		);
	}

	/**
	 * Validate a lowercase RFC-4122 UUID.
	 *
	 * @param mixed $value Candidate UUID.
	 * @return bool
	 */
	private static function valid_uuid( $value ): bool {
		return is_string( $value ) && strtolower( $value ) === $value && 1 === preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $value );
	}

	/**
	 * Validate a bounded scan reference.
	 *
	 * @param mixed $value Candidate scan reference.
	 * @return bool
	 */
	private static function valid_scan_ref( $value ): bool {
		return is_string( $value ) && strlen( $value ) <= 191 && 1 === preg_match( '/^scan_v1_[A-Za-z0-9_-]{8,183}$/D', $value );
	}

	/**
	 * Validate a lowercase SHA-256 fingerprint.
	 *
	 * @param mixed $value Candidate fingerprint.
	 * @return bool
	 */
	private static function valid_fingerprint( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $value );
	}

	/**
	 * Validate a nullable fingerprint.
	 *
	 * @param mixed $value Candidate fingerprint.
	 * @return bool
	 */
	private static function valid_nullable_fingerprint( $value ): bool {
		return null === $value || self::valid_fingerprint( $value );
	}

	/**
	 * Validate a bounded opaque identifier.
	 *
	 * @param mixed $value Candidate opaque identifier.
	 * @return bool
	 */
	private static function valid_opaque_id( $value ): bool {
		return is_string( $value ) && strlen( $value ) >= 1 && strlen( $value ) <= 191 && trim( $value ) === $value && 1 === preg_match( '//u', $value ) && 0 === preg_match( '/[\x00-\x1F\x7F]/', $value );
	}

	/**
	 * Validate a nullable opaque identifier.
	 *
	 * @param mixed $value Candidate identifier.
	 * @return bool
	 */
	private static function valid_nullable_opaque_id( $value ): bool {
		return null === $value || self::valid_opaque_id( $value );
	}

	/**
	 * Validate one nullable cursor field pair.
	 *
	 * @param string|null $cursor_id          Cursor identifier.
	 * @param string|null $cursor_fingerprint Cursor fingerprint.
	 * @return bool
	 */
	private static function valid_cursor_pair_fields( ?string $cursor_id, ?string $cursor_fingerprint ): bool {
		if ( null === $cursor_id && null === $cursor_fingerprint ) {
			return true;
		}
		return self::valid_opaque_id( $cursor_id ) && self::valid_fingerprint( $cursor_fingerprint );
	}

	/**
	 * Validate a UTC timestamp in the accepted format.
	 *
	 * @param mixed $value Candidate timestamp.
	 * @return bool
	 */
	private static function valid_timestamp( $value ): bool {
		if ( ! is_string( $value ) || 1 !== preg_match( '/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D', $value ) ) {
			return false;
		}
		$date   = DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $value, new DateTimeZone( 'UTC' ) );
		$errors = DateTimeImmutable::getLastErrors();
		return false !== $date && ( false === $errors || ( 0 === $errors['warning_count'] && 0 === $errors['error_count'] ) ) && $date->format( 'Y-m-d H:i:s' ) === $value;
	}
}

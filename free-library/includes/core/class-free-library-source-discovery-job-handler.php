<?php
/**
 * Bounded server-folder discovery slice handler for the durable job runner.
 *
 * One invocation continues from the scan session's current cursor, applies
 * bounded enumerator pages until the cursor completes or the slice budget is
 * spent, and chains the next slice through the durable job store. A completed
 * scan starts the analysis of its files.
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
if ( ! class_exists( 'Free_Library_Local_Mount_Source', false ) ) {
	require_once __DIR__ . '/class-free-library-local-mount-source.php';
}
if ( ! class_exists( 'Free_Library_Local_Mount_Scan_Enumerator', false ) ) {
	require_once __DIR__ . '/class-free-library-local-mount-scan-enumerator.php';
}
if ( ! class_exists( 'Free_Library_Source_Analysis_Job_Handler', false ) ) {
	require_once __DIR__ . '/class-free-library-source-analysis-job-handler.php';
}

/**
 * Execute one bounded source_discovery durable-job slice.
 */
final class Free_Library_Source_Discovery_Job_Handler implements Free_Library_Durable_Job_Handler {
	use Free_Library_Source_Job;

	const SCHEMA_VERSION             = 1;
	const JOB_KIND                   = 'source_discovery';
	const MAX_ATTEMPTS               = 5;
	const SLICE_BUDGET_SECONDS       = 15.0;
	const DEFAULT_BATCH_LIMIT        = 100;
	const RETRY_DELAY_SECONDS        = 5;
	const DEFAULT_MEMORY_BYTES       = 134217728;
	const FAILURE_FINGERPRINT_DOMAIN = 'free-library/source-discovery-failure/v1';

	/**
	 * Protected scan store used by this slice and its enumerator.
	 *
	 * @var object
	 */
	private $scan_store;

	/**
	 * Capture the explicit discovery ports and slice budget.
	 *
	 * @param callable      $roots_reader        Returns the roots reader. Called when a slice runs, since reading the roots touches the file system.
	 * @param object        $source_registry    Source registry exposing read_configuration().
	 * @param object        $scan_store         Protected scan store.
	 * @param callable      $enqueue            Callable enqueueing one durable job command.
	 * @param callable|null $clock              Clock returning Unix seconds.
	 * @param callable|null $memory_usage       Memory-usage port returning bytes.
	 * @param int|null      $memory_budget_bytes Memory budget in bytes.
	 * @throws InvalidArgumentException When a dependency or budget is invalid.
	 */
	public function __construct( callable $roots_reader, object $source_registry, object $scan_store, callable $enqueue, ?callable $clock = null, ?callable $memory_usage = null, ?int $memory_budget_bytes = null ) {
		if ( ! method_exists( $scan_store, 'inspect_session' ) || ! method_exists( $scan_store, 'load_cursor' ) || ! method_exists( $scan_store, 'complete_session' ) || ! method_exists( $scan_store, 'fail_session' ) ) {
			throw new InvalidArgumentException( 'Invalid source discovery handler dependency.' );
		}
		$this->set_job_ports( $roots_reader, $source_registry, $enqueue, $clock, $memory_usage, $memory_budget_bytes );
		$this->scan_store = $scan_store;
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
		if ( ! self::valid_scan_ref( $scan_id ) || $batch_limit < 1 || $batch_limit > 100 || ! self::valid_cursor_pair_fields( $cursor_id, $cursor_fingerprint ) ) {
			return null;
		}
		$payload = array(
			'schema_version'     => self::SCHEMA_VERSION,
			'scan_id'            => $scan_id,
			'cursor_id'          => $cursor_id,
			'cursor_fingerprint' => $cursor_fingerprint,
			'batch_limit'        => $batch_limit,
		);
		return self::command_envelope( self::JOB_KIND, $source_id, $source_configuration_generation, $payload, $max_attempts );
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
			// The run that completed it may have stopped before starting the analysis.
			return $this->closed_session_result( $session, $batch_limit );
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
		$source = new Free_Library_Local_Mount_Source( $source_uuid, $context['label'], true, $generation, $context['mount_alias'], $context['allowlist'], null, array(), $context['folder'] );
		$ready  = $source->readiness();
		if ( 'ready' !== ( $ready['state'] ?? null ) ) {
			return $this->fail_session_and_result( $session, 'root_not_ready' );
		}
		$enumerator = new Free_Library_Local_Mount_Scan_Enumerator( $source_uuid, $generation, $context['mount_alias'], $context['allowlist'], $this->scan_store, array(), $context['folder'] );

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
					$recovered = $this->recover_conflict( $conflicts, $scan_ref, $session, $open_session, $source_uuid, $generation, $batch_limit, $enumerator );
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
					$open_session = null;
					return $this->enqueue_analysis( $scan_ref, $source_uuid, $generation, $batch_limit );
				}
				if ( 'conflict' === $completed['state'] && 'conflict' === $completed['reason_code'] ) {
					$recovered = $this->recover_conflict( $conflicts, $scan_ref, $session, $open_session, $source_uuid, $generation, $batch_limit, $enumerator );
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
				$recovered = $this->recover_conflict( $conflicts, $scan_ref, $session, $open_session, $source_uuid, $generation, $batch_limit, $enumerator );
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
		$envelope = self::open_envelope( $job_envelope, self::JOB_KIND, array( 'schema_version', 'scan_id', 'cursor_id', 'cursor_fingerprint', 'batch_limit' ) );
		if ( null === $envelope || ! self::valid_nullable_opaque_id( $envelope['payload']['cursor_id'] ) || ! self::valid_nullable_fingerprint( $envelope['payload']['cursor_fingerprint'] ) ) {
			return null;
		}
		return array(
			'source_id'                       => $envelope['source_id'],
			'source_configuration_generation' => $envelope['source_configuration_generation'],
			'scan_id'                         => $envelope['payload']['scan_id'],
			'batch_limit'                     => $envelope['payload']['batch_limit'],
			'attempt'                         => $envelope['attempt'],
			'max_attempts'                    => $envelope['max_attempts'],
		);
	}

	/**
	 * Resolve the source for this slice, ending the scan when it cannot go on.
	 *
	 * @param array<string,mixed> $session     Current session descriptor.
	 * @param string              $source_uuid Expected source UUID.
	 * @param int                 $generation  Expected source generation.
	 * @return array<string,mixed> Context fields or a handler result under key result.
	 */
	private function resolve_source_context( array $session, string $source_uuid, int $generation ): array {
		$context = $this->resolve_source( $source_uuid, $generation );
		if ( isset( $context['retry'] ) ) {
			return array( 'result' => $this->retry_result( $context['retry'] ) );
		}
		if ( isset( $context['refusal'] ) ) {
			return array( 'result' => $this->fail_session_and_result( $session, $context['refusal'] ) );
		}
		return $context;
	}

	/**
	 * Answer for a session that is already closed: a completed one still needs
	 * its analysis.
	 *
	 * @param array<string,mixed> $session     Closed session descriptor.
	 * @param int                 $batch_limit Page limit.
	 * @return array<string,mixed> Handler result.
	 */
	private function closed_session_result( array $session, int $batch_limit ): array {
		return 'completed' === $session['lifecycle_state']
			? $this->enqueue_analysis( $session['scan_ref'], $session['source_uuid'], $session['source_configuration_generation'], $batch_limit )
			: $this->complete_result();
	}

	/**
	 * Enqueue the first analysis slice of a completed scan. The command is the
	 * same every time, so a repeat finds the job already there.
	 *
	 * @param string $scan_ref    Completed scan reference.
	 * @param string $source_uuid Source UUID.
	 * @param int    $generation  Source generation of the scan.
	 * @param int    $batch_limit Page limit.
	 * @return array<string,mixed> Handler result.
	 */
	private function enqueue_analysis( string $scan_ref, string $source_uuid, int $generation, int $batch_limit ): array {
		$command = Free_Library_Source_Analysis_Job_Handler::build_command( $source_uuid, $generation, $scan_ref, null, $batch_limit );
		if ( null === $command ) {
			return $this->fail_result( 'invalid_command' );
		}
		try {
			$result = call_user_func( $this->enqueue, $command );
		} catch ( Throwable $exception ) {
			$result = null;
		}
		if ( is_array( $result ) && 'ok' === ( $result['state'] ?? null ) && 'accepted' === ( $result['reason_code'] ?? null ) ) {
			return $this->complete_result();
		}
		return $this->retry_result( 'analysis_enqueue_failed' );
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
	 * @param int                      $batch_limit   Page limit.
	 * @param object                   $enumerator    Enumerator to rebuild when the context changed.
	 * @return array<string,mixed>|null Handler result to return, or null to continue.
	 */
	private function recover_conflict( int &$conflicts, string $scan_ref, array &$session, ?array &$open_session, string $source_uuid, int $generation, int $batch_limit, object &$enumerator ): ?array {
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
			return $this->closed_session_result( $session, $batch_limit );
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
		$enumerator = new Free_Library_Local_Mount_Scan_Enumerator( $source_uuid, $generation, $context['mount_alias'], $context['allowlist'], $this->scan_store, array(), $context['folder'] );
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

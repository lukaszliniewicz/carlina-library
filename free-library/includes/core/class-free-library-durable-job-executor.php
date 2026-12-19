<?php
/**
 * One transport-free, lease-guarded durable-job handler step.
 *
 * This class deliberately has no runtime composition.  A worker supplies an
 * already claimed envelope, a raw transient lease token, the durable store,
 * the explicitly composed handler registry, and exact server UTC.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! interface_exists( 'Free_Library_Durable_Job_Store' ) ) {
	require_once __DIR__ . '/interface-free-library-durable-job-store.php';
}
if ( ! interface_exists( 'Free_Library_Durable_Job_Handler' ) ) {
	require_once __DIR__ . '/interface-free-library-durable-job-handler.php';
}
if ( ! class_exists( 'Free_Library_Durable_Job_Handler_Registry' ) ) {
	require_once __DIR__ . '/class-free-library-durable-job-handler-registry.php';
}
if ( ! class_exists( 'Free_Library_Source_Boundary_Contract' ) ) {
	require_once __DIR__ . '/class-free-library-source-boundary-contract.php';
}
if ( ! class_exists( 'Free_Library_Durable_Job_Execution_Contract' ) ) {
	require_once __DIR__ . '/class-free-library-durable-job-execution-contract.php';
}

/** Apply one guarded step through an explicitly supplied handler registry. */
final class Free_Library_Durable_Job_Executor {
	const SCHEMA_VERSION = 1;
	const MAX_ATTEMPTS   = 10;
	const MAX_COUNT      = 9007199254740991;

	/**
	 * Durable job store used to inspect and transition the claimed job.
	 *
	 * @var Free_Library_Durable_Job_Store
	 */
	private $store;

	/**
	 * Registry of explicitly supplied durable-job handlers.
	 *
	 * @var Free_Library_Durable_Job_Handler_Registry
	 */
	private $handler_registry;

	/**
	 * Callback used to obtain the current UTC timestamp text.
	 *
	 * @var callable():string
	 */
	private $utc_now;

	/**
	 * Set the store, registry, and optional UTC clock callback for one step.
	 *
	 * @param Free_Library_Durable_Job_Store            $store           Store used for this step.
	 * @param Free_Library_Durable_Job_Handler_Registry $handler_registry Explicit handler registry.
	 * @param callable|null                             $utc_now         Optional callback returning UTC timestamp text.
	 */
	public function __construct( Free_Library_Durable_Job_Store $store, Free_Library_Durable_Job_Handler_Registry $handler_registry, ?callable $utc_now = null ) {
		$this->store            = $store;
		$this->handler_registry = $handler_registry;
		$this->utc_now          = null === $utc_now ? static function (): string {
			return gmdate( 'Y-m-d H:i:s' );
		} : $utc_now;
	}

	/**
	 * Authenticate one claimed job, run at most one handler step, and apply at
	 * most one ordinary leased transition.
	 *
	 * @param array<string,mixed> $claimed_job Claimed-job data supplied to this step.
	 * @return array<string,mixed> Finite executor result.
	 */
	public function execute( array $claimed_job ): array {
		$validated = Free_Library_Durable_Job_Execution_Contract::normalize_claim( $claimed_job );
		if ( null === $validated ) {
			return self::invalid_request();
		}

		$envelope = $validated['job_envelope'];
		$ref      = $validated['job_ref'];
		$token    = $validated['lease_token'];

		// A claimed envelope is execution authority only after the store proves
		// that this exact row/revision still exists.  Never let an unauthenticated
		// envelope reach a handler or a mutation.
		$inspection = $this->inspect_claim( $envelope, $ref, $token );
		if ( 'execute' !== $inspection['action'] ) {
			return $inspection['result'];
		}

		// Cancellation is cooperative but wins before any handler work.  The
		// store owns the durable request and checks the exact lease reference.
		if ( null !== $envelope['cancel_requested_at'] ) {
			return $this->transition( 'acknowledge_cancel', $ref, self::cancellation(), $envelope, $token, false );
		}

		try {
			$handler = $this->handler_registry->get( $envelope['command']['kind'], $envelope['command']['payload_schema_version'] );
		} catch ( Throwable $exception ) {
			return self::failure();
		}

		if ( ! $handler instanceof Free_Library_Durable_Job_Handler ) {
			return $this->protocol_fault( $ref, $envelope, $token );
		}

		try {
			$handler_result = $handler->handle( $envelope );
		} catch ( Throwable $exception ) {
			$error_fingerprint = self::exception_fingerprint( $envelope['command']['kind'], $envelope['command']['payload_schema_version'], $exception );
			if ( $envelope['attempt'] < $envelope['max_attempts'] ) {
				$retry = array(
					'schema_version'    => self::SCHEMA_VERSION,
					'reason_code'       => 'transient_failure',
					'delay_seconds'     => 1,
					'expected_attempt'  => $envelope['attempt'],
					'error_fingerprint' => $error_fingerprint,
				);
				return $this->transition( 'retry', $ref, $retry, $envelope, $token );
			}
			$failure = array(
				'schema_version'    => self::SCHEMA_VERSION,
				'reason_code'       => 'permanent_failure',
				'error_fingerprint' => $error_fingerprint,
			);
			return $this->transition( 'fail', $ref, $failure, $envelope, $token );
		}

		$normalized = Free_Library_Durable_Job_Execution_Contract::normalize_handler_result( $handler_result, $token );
		if ( null === $normalized ) {
			return $this->protocol_fault( $ref, $envelope, $token );
		}

		switch ( $normalized['outcome'] ) {
			case 'complete':
				return $this->transition(
					'complete',
					$ref,
					array(
						'schema_version' => self::SCHEMA_VERSION,
						'reason_code'    => 'accepted',
						'counts'         => $normalized['counts'],
					),
					$envelope,
					$token
				);
			case 'checkpoint':
				return $this->transition(
					'checkpoint',
					$ref,
					array(
						'schema_version'               => self::SCHEMA_VERSION,
						'expected_checkpoint_revision' => $envelope['checkpoint_revision'],
						'next_checkpoint_revision'     => $envelope['checkpoint_revision'] + 1,
						'cursor_id'                    => $normalized['cursor_id'],
						'cursor_fingerprint'           => $normalized['cursor_fingerprint'],
						'counts'                       => $normalized['counts'],
					),
					$envelope,
					$token
				);
			case 'retry':
				if ( $envelope['attempt'] < $envelope['max_attempts'] ) {
					return $this->transition(
						'retry',
						$ref,
						array(
							'schema_version'    => self::SCHEMA_VERSION,
							'reason_code'       => 'transient_failure',
							'delay_seconds'     => $normalized['retry_delay_seconds'],
							'expected_attempt'  => $envelope['attempt'],
							'error_fingerprint' => $normalized['error_fingerprint'],
						),
						$envelope,
						$token
					);
				}
				return $this->transition(
					'fail',
					$ref,
					array(
						'schema_version'    => self::SCHEMA_VERSION,
						'reason_code'       => 'permanent_failure',
						'error_fingerprint' => $normalized['error_fingerprint'],
					),
					$envelope,
					$token
				);
			case 'fail':
				return $this->transition(
					'fail',
					$ref,
					array(
						'schema_version'    => self::SCHEMA_VERSION,
						'reason_code'       => 'permanent_failure',
						'error_fingerprint' => $normalized['error_fingerprint'],
					),
					$envelope,
					$token
				);
			case 'quarantine':
				return $this->transition(
					'quarantine_leased',
					$ref,
					array(
						'schema_version'    => self::SCHEMA_VERSION,
						'reason_code'       => 'quarantined',
						'error_fingerprint' => $normalized['error_fingerprint'],
					),
					$envelope,
					$token
				);
			case 'cancelled':
				return $this->transition( 'acknowledge_cancel', $ref, self::cancellation(), $envelope, $token, false );
		}

		// The execution contract closes the outcome set; keep a finite guard
		// in case a future edit adds a branch without adding a transition.
		return self::failure();
	}

	/**
	 * Verify the exact row and active lease before the handler receives an envelope.
	 *
	 * @param array<string,mixed> $envelope Validated claimed-job envelope.
	 * @param array<string,mixed> $ref      Exact job and lease reference.
	 * @param string              $token Raw lease token to compare with store state.
	 * @return array{action:string,result:array<string,mixed>}
	 */
	private function inspect_claim( array $envelope, array $ref, string $token ): array {
		try {
			$raw = $this->store->inspect(
				array(
					'schema_version'    => self::SCHEMA_VERSION,
					'job_id'            => $envelope['job_id'],
					'expected_revision' => $envelope['revision'],
				)
			);
		} catch ( Throwable $exception ) {
			return array(
				'action' => 'return',
				'result' => self::failure(),
			);
		}

		$sanitized = Free_Library_Durable_Job_Execution_Contract::normalize_store_result( $raw, $token );
		if ( null === $sanitized ) {
			return array(
				'action' => 'return',
				'result' => self::failure(),
			);
		}
		if ( 'conflict' === $sanitized['state'] && 'conflict' === $sanitized['reason_code'] ) {
			return array(
				'action' => 'return',
				'result' => $this->resolve_conflict( $sanitized, $ref, $envelope, $token ),
			);
		}
		if ( 'ok' !== $sanitized['state'] || 'accepted' !== $sanitized['reason_code'] || $raw['job_envelope'] !== $envelope ) {
			return array(
				'action' => 'return',
				'result' => 'ok' === $sanitized['state'] && 'accepted' === $sanitized['reason_code'] ? self::failure() : $sanitized,
			);
		}
		$lease_is_active = $this->lease_is_active( $envelope );
		if ( null === $lease_is_active ) {
			return array(
				'action' => 'return',
				'result' => self::failure(),
			);
		}
		if ( ! $lease_is_active ) {
			return array(
				'action' => 'return',
				'result' => self::conflict(),
			);
		}

		return array(
			'action' => 'execute',
			'result' => $sanitized,
		);
	}

	/**
	 * Check whether the envelope lease is active at the supplied clock value.
	 *
	 * @param array<string,mixed> $envelope Validated leased job envelope.
	 * @return bool|null Whether the lease is active, or null when the clock is invalid.
	 */
	private function lease_is_active( array $envelope ): ?bool {
		try {
			$now = call_user_func( $this->utc_now );
		} catch ( Throwable $exception ) {
			return null;
		}
		if ( ! Free_Library_Durable_Job_Execution_Contract::valid_timestamp( $now ) ) {
			return null;
		}
		return $envelope['lease_expires_at'] > $now;
	}

	/**
	 * Apply one explicit store transition and sanitize its result.  A conflict
	 * receives the one-revision cancellation probe; the acknowledgement itself
	 * is never recursively probed.
	 *
	 * @param string              $method          Store transition to apply.
	 * @param array<string,mixed> $ref             Exact job and lease reference.
	 * @param array<string,mixed> $payload         Transition payload.
	 * @param array<string,mixed> $envelope        Current validated job envelope.
	 * @param string              $token           Raw lease token used to sanitize results.
	 * @param bool                $resolve_conflict Whether to inspect the next revision on conflict.
	 * @return array<string,mixed> Sanitized store result or a finite failure result.
	 */
	private function transition( string $method, array $ref, array $payload, array $envelope, string $token, bool $resolve_conflict = true ): array {
		try {
			switch ( $method ) {
				case 'checkpoint':
					$raw = $this->store->checkpoint( $ref, $payload );
					break;
				case 'complete':
					$raw = $this->store->complete( $ref, $payload );
					break;
				case 'retry':
					$raw = $this->store->retry( $ref, $payload );
					break;
				case 'fail':
					$raw = $this->store->fail( $ref, $payload );
					break;
				case 'quarantine_leased':
					$raw = $this->store->quarantine_leased( $ref, $payload );
					break;
				case 'acknowledge_cancel':
					$raw = $this->store->acknowledge_cancel( $ref, $payload );
					break;
				default:
					return self::failure();
			}
		} catch ( Throwable $exception ) {
			return self::failure();
		}

		$sanitized = Free_Library_Durable_Job_Execution_Contract::normalize_store_result( $raw, $token );
		if ( null === $sanitized ) {
			return self::failure();
		}
		if ( $resolve_conflict && 'conflict' === $sanitized['state'] && 'conflict' === $sanitized['reason_code'] ) {
			return $this->resolve_conflict( $sanitized, $ref, $envelope, $token );
		}
		return $sanitized;
	}

	/**
	 * Inspect exactly expected_revision + 1 after a finite CAS conflict.  A
	 * cancellation acknowledgement is permitted only for the same leased row,
	 * token fingerprint, and checkpoint revision.
	 *
	 * @param array<string,mixed> $conflict Current sanitized conflict result.
	 * @param array<string,mixed> $ref      Original job and lease reference.
	 * @param array<string,mixed> $envelope Current validated job envelope.
	 * @param string              $token    Raw lease token used to sanitize inspected state.
	 * @return array<string,mixed> Cancellation result or the original conflict.
	 */
	private function resolve_conflict( array $conflict, array $ref, array $envelope, string $token ): array {
		$next_revision = $ref['expected_revision'] + 1;
		try {
			$raw = $this->store->inspect(
				array(
					'schema_version'    => self::SCHEMA_VERSION,
					'job_id'            => $envelope['job_id'],
					'expected_revision' => $next_revision,
				)
			);
		} catch ( Throwable $exception ) {
			return self::failure();
		}
		$inspected = Free_Library_Durable_Job_Execution_Contract::normalize_store_result( $raw, $token );
		if ( null === $inspected ) {
			return self::failure();
		}
		$next = $inspected['job_envelope'];
		if (
			'ok' === $inspected['state']
			&& 'accepted' === $inspected['reason_code']
			&& is_array( $next )
			&& $next['job_id'] === $envelope['job_id']
			&& $next['revision'] === $next_revision
			&& 'leased' === $next['state']
			&& $next['lease_token_fingerprint'] === $envelope['lease_token_fingerprint']
			&& $next['checkpoint_revision'] === $envelope['checkpoint_revision']
			&& null !== $next['cancel_requested_at']
			&& null === $next['terminal_at']
		) {
			$next_ref                      = $ref;
			$next_ref['expected_revision'] = $next_revision;
			return $this->transition( 'acknowledge_cancel', $next_ref, self::cancellation(), $next, $token, false );
		}
		return $conflict;
	}

	/**
	 * Quarantine a handler protocol fault using the current lease reference.
	 *
	 * @param array<string,mixed> $ref      Job and lease reference.
	 * @param array<string,mixed> $envelope Current validated job envelope.
	 * @param string              $token    Raw lease token used for the transition.
	 * @return array<string,mixed> Sanitized store result.
	 */
	private function protocol_fault( array $ref, array $envelope, string $token ): array {
		$fingerprint = hash( 'sha256', 'free_library_durable_job_executor:handler_protocol_fault:v1|' . $envelope['command']['kind'] . '|' . $envelope['command']['payload_schema_version'] );
		return $this->transition(
			'quarantine_leased',
			$ref,
			array(
				'schema_version'    => self::SCHEMA_VERSION,
				'reason_code'       => 'quarantined',
				'error_fingerprint' => $fingerprint,
			),
			$envelope,
			$token
		);
	}

	/**
	 * Build the finite cancellation transition payload.
	 *
	 * @return array<string,mixed> Cancellation payload.
	 */
	private static function cancellation(): array {
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'reason_code'    => 'cancelled',
		);
	}

	/**
	 * Fingerprint a handler exception without returning its message or trace.
	 *
	 * @param string    $kind           Job kind associated with the handler.
	 * @param int       $schema_version Payload schema version.
	 * @param Throwable $exception      Caught handler exception.
	 * @return string SHA-256 fingerprint derived from the command and exception class.
	 */
	private static function exception_fingerprint( string $kind, int $schema_version, Throwable $exception ): string {
		return hash( 'sha256', 'free_library_durable_job_executor:handler_exception:v1|' . $kind . '|' . $schema_version . '|' . get_class( $exception ) );
	}

	/**
	 * Build the finite unavailable result used after a step failure.
	 *
	 * @return array<string,mixed> Unavailable result.
	 */
	private static function failure(): array {
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'state'          => 'unavailable',
			'job_envelope'   => null,
			'reason_code'    => 'transient_failure',
		);
	}

	/**
	 * Build the finite result for an invalid execution request.
	 *
	 * @return array<string,mixed> Invalid-request result.
	 */
	private static function invalid_request(): array {
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'state'          => 'failed',
			'job_envelope'   => null,
			'reason_code'    => 'invalid_request',
		);
	}

	/**
	 * Build the finite result for a stale transition conflict.
	 *
	 * @return array<string,mixed> Conflict result.
	 */
	private static function conflict(): array {
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'state'          => 'conflict',
			'job_envelope'   => null,
			'reason_code'    => 'conflict',
		);
	}
}

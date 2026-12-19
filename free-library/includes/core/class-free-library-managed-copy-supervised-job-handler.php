<?php
/**
 * Require-only parent adapter for one supervised managed-copy job.
 *
 * The adapter owns only the blob_import v2 handler boundary. It passes one
 * already validated leased envelope to an injected supervisor and maps the
 * supervisor's finite result; it does not select paths, access providers,
 * mutate jobs, or construct runtime services.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! interface_exists( 'Free_Library_Durable_Job_Handler', false ) ) {
	require_once __DIR__ . '/interface-free-library-durable-job-handler.php';
}
if ( ! class_exists( 'Free_Library_Managed_Copy_Job_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-managed-copy-job-contract.php';
}

/** Map a validated managed-copy envelope through an injected supervisor. */
final class Free_Library_Managed_Copy_Supervised_Job_Handler implements Free_Library_Durable_Job_Handler {
	const SCHEMA_VERSION = 2;

	/**
	 * Already-composed supervisor used by this adapter.
	 *
	 * @var object
	 */
	private $runner;

	/**
	 * Bind one already-composed supervisor without performing any work.
	 *
	 * @param object $runner Object exposing run(array $job_envelope): array.
	 * @throws InvalidArgumentException When the supplied object has no run method.
	 */
	public function __construct( object $runner ) {
		if ( ! method_exists( $runner, 'run' ) ) {
			throw new InvalidArgumentException( 'Invalid managed-copy supervisor.' );
		}
		$this->runner = $runner;
	}

	/** Return the managed-copy job kind handled by this adapter. */
	public function job_kind(): string {
		return 'blob_import';
	}

	/** Return the leased-envelope schema version handled by this adapter. */
	public function schema_version(): int {
		return self::SCHEMA_VERSION;
	}

	/**
	 * Validate before invoking the supervisor; one valid call is the maximum.
	 *
	 * @param array<string,mixed> $job_envelope Leased envelope to validate before supervision.
	 * @return array<string,mixed>
	 */
	public function handle( array $job_envelope ): array {
		$validated = Free_Library_Managed_Copy_Job_Contract::validate_job_envelope( $job_envelope );
		if ( null === $validated ) {
			return Free_Library_Managed_Copy_Job_Contract::from_supervision_result( null );
		}

		try {
			$result = $this->runner->run( $validated );
		} catch ( Throwable $exception ) {
			$result = array(
				'schema_version'    => Free_Library_Managed_Copy_Job_Contract::SCHEMA_VERSION,
				'state'             => 'failed',
				'reason_code'       => 'process_failed',
				'handler_result'    => null,
				'error_fingerprint' => hash( 'sha256', Free_Library_Managed_Copy_Job_Contract::ERROR_FINGERPRINT_DOMAIN . '|supervision_process_failed' ),
			);
		}
		return Free_Library_Managed_Copy_Job_Contract::from_supervision_result( $result );
	}
}

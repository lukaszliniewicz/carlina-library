<?php
/**
 * Require-only child composition for one leased managed-copy job.
 *
 * The child authenticates the operation-owned job envelope, re-proves the
 * application authority through the database journal, and invokes the
 * existing managed-copy handler only after the application and enclosing job
 * source identity agree. It owns no application transition or cursor state.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Managed_Copy_Job_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-managed-copy-job-contract.php';
}
if ( ! class_exists( 'Free_Library_Supervised_Php_Child_Protocol', false ) ) {
	require_once __DIR__ . '/class-free-library-supervised-php-child-protocol.php';
}

/**
 * Handle one leased managed-copy job request through the journal and existing handler.
 */
final class Free_Library_Managed_Copy_Job_Child {
	/**
	 * Journal used to load authority for a managed-copy job.
	 *
	 * @var object Journal used to load authority for a managed-copy job.
	 */
	private $journal;
	/**
	 * Existing handler used to execute an authorized operation.
	 *
	 * @var object Existing handler used to execute an authorized operation.
	 */
	private $managed_copy_handler;

	/**
	 * Construction performs dependency checks only; no authority or I/O work is
	 * performed until one exact job request is handled.
	 *
	 * @param object $journal Journal dependency used to load job authority.
	 * @param object $managed_copy_handler Existing managed-copy handler used for operation execution.
	 * @throws InvalidArgumentException When a dependency lacks the required method.
	 */
	public function __construct( object $journal, object $managed_copy_handler ) {
		if ( ! method_exists( $journal, 'load_managed_copy_job_authority' ) || ! method_exists( $managed_copy_handler, 'execute' ) ) {
			throw new InvalidArgumentException( 'Invalid managed-copy child dependency.' );
		}
		$this->journal              = $journal;
		$this->managed_copy_handler = $managed_copy_handler;
	}

	/**
	 * Authenticate and execute at most one leased managed-copy operation.
	 *
	 * @param array<string,mixed> $job_envelope Leased managed-copy job envelope to authenticate and handle.
	 * @return array<string,mixed> Finite handler result for the leased operation.
	 */
	public function handle( array $job_envelope ): array {
		$validated_envelope = self::validate_job_envelope( $job_envelope );
		if ( null === $validated_envelope ) {
			return self::from_authority_result( self::authority_failure( 'invalid_request' ) );
		}

		$command = $validated_envelope['command'] ?? null;
		$payload = is_array( $command ) ? ( $command['payload'] ?? null ) : null;
		if ( ! is_array( $command ) || ! is_array( $payload ) || ! isset( $payload['application_ref'], $payload['expected_application_revision'], $payload['application_actor_id'] ) ) {
			return self::from_authority_result( self::authority_failure( 'invalid_request' ) );
		}

		try {
			$authority = $this->journal->load_managed_copy_job_authority(
				array(
					'schema_version'                => 1,
					'application_ref'               => $payload['application_ref'],
					'expected_application_revision' => $payload['expected_application_revision'],
				),
				$payload['application_actor_id']
			);
		} catch ( Throwable $exception ) {
			return self::from_authority_result( self::authority_failure( 'transient_failure' ) );
		}

		$validated_authority = is_array( $authority ) ? self::validate_authority_result( $authority ) : null;
		if ( null === $validated_authority ) {
			return self::from_authority_result( $authority );
		}
		if ( 'ok' !== ( $validated_authority['state'] ?? null ) ) {
			return self::from_authority_result( $validated_authority );
		}

		$application = $validated_authority['application'] ?? null;
		if ( ! is_array( $application )
			|| ( $application['application_ref'] ?? null ) !== $payload['application_ref']
			|| ( $command['source_id'] ?? null ) !== ( $validated_authority['source_id'] ?? null )
			|| ( $command['source_configuration_generation'] ?? null ) !== ( $validated_authority['source_configuration_generation'] ?? null )
		) {
			/*
			 * A locally observed enclosing-job disagreement is not an authority
			 * refusal. It is an authenticated protocol contradiction and must be
			 * quarantined through the contract mapper.
			 */
			return self::from_authority_result( self::authority_failure( 'invalid_request' ) );
		}

		$managed_request = array(
			'schema_version'    => 1,
			'application_ref'   => $application['application_ref'],
			'expected_revision' => $application['revision'],
		);
		try {
			$managed_result = $this->managed_copy_handler->execute( $managed_request, $payload['application_actor_id'] );
		} catch ( Throwable $exception ) {
			$managed_result = self::managed_copy_failure();
		}
		return self::from_managed_copy_result( $managed_result );
	}

	/**
	 * Process exactly one request-bound supervised protocol exchange.
	 *
	 * @param string $request_payload Serialized protocol request payload to accept.
	 * @return string|null Serialized response payload, or null when the request or result is not accepted.
	 */
	public function respond( string $request_payload ): ?string {
		try {
			$accepted_request = Free_Library_Supervised_Php_Child_Protocol::accept_request( $request_payload );
		} catch ( Throwable $exception ) {
			return null;
		}
		if ( 'accepted' !== ( $accepted_request['state'] ?? null ) || 'accepted' !== ( $accepted_request['reason_code'] ?? null ) || ! is_array( $accepted_request['job_envelope'] ?? null ) || ! is_string( $accepted_request['request_fingerprint'] ?? null ) ) {
			return null;
		}

		try {
			$handler_result = $this->handle( $accepted_request['job_envelope'] );
			$response       = Free_Library_Supervised_Php_Child_Protocol::prepare_response( $accepted_request['request_fingerprint'], $handler_result );
		} catch ( Throwable $exception ) {
			return null;
		}
		return 'accepted' === ( $response['state'] ?? null ) && 'accepted' === ( $response['reason_code'] ?? null ) && is_string( $response['payload'] ?? null ) ? $response['payload'] : null;
	}

	/**
	 * Validate the managed-copy job envelope.
	 *
	 * @param array<string,mixed> $envelope Job envelope to validate against the shared contract.
	 * @return array<string,mixed>|null Normalized leased envelope, or null when it is not accepted.
	 */
	private static function validate_job_envelope( array $envelope ): ?array {
		try {
			$validated = Free_Library_Managed_Copy_Job_Contract::validate_job_envelope( $envelope );
		} catch ( Throwable $exception ) {
			return null;
		}
		if ( null === $validated ) {
			return null;
		}
		return $validated;
	}

	/**
	 * Validate the journal authority result.
	 *
	 * @param array<string,mixed> $result Journal authority result to validate.
	 * @return array<string,mixed>|null Normalized authority result, or null when invalid.
	 */
	private static function validate_authority_result( array $result ): ?array {
		try {
			$validated = Free_Library_Managed_Copy_Job_Contract::validate_authority_result( $result );
		} catch ( Throwable $exception ) {
			return null;
		}
		if ( null === $validated ) {
			return null;
		}
		return $validated;
	}

	/**
	 * Map an authority result through the shared job contract.
	 *
	 * @param mixed $result Journal authority result to map.
	 * @return array<string,mixed> Cursor-free handler result derived from the authority result.
	 */
	private static function from_authority_result( $result ): array {
		return Free_Library_Managed_Copy_Job_Contract::from_authority_result( $result );
	}

	/**
	 * Map a managed-copy result through the shared job contract.
	 *
	 * @param mixed $result Managed-copy operation result to map.
	 * @return array<string,mixed> Cursor-free handler result derived from the operation result.
	 */
	private static function from_managed_copy_result( $result ): array {
		return Free_Library_Managed_Copy_Job_Contract::from_managed_copy_result( $result );
	}

	/**
	 * Build a finite authority failure result.
	 *
	 * @param string $reason Finite authority failure reason code.
	 * @return array<string,mixed> Finite authority failure result.
	 */
	private static function authority_failure( string $reason ): array {
		$reason = in_array( $reason, array( 'invalid_request', 'not_ready', 'not_found', 'forbidden', 'conflict', 'transient_failure', 'rollback_unconfirmed' ), true ) ? $reason : 'transient_failure';
		return array(
			'schema_version'                  => 1,
			'state'                           => 'conflict' === $reason ? 'conflict' : ( in_array( $reason, array( 'invalid_request', 'not_found', 'forbidden' ), true ) ? 'failed' : 'unavailable' ),
			'application'                     => null,
			'source_id'                       => null,
			'source_configuration_generation' => null,
			'reason_code'                     => $reason,
		);
	}

	/**
	 * Build the transient managed-copy failure result.
	 *
	 * @return array<string,mixed> Transient managed-copy failure result.
	 */
	private static function managed_copy_failure(): array {
		return array(
			'schema_version' => 1,
			'state'          => 'unavailable',
			'application'    => null,
			'managed_blob'   => null,
			'reason_code'    => 'transient_failure',
		);
	}
}

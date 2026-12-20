<?php
/**
 * Pure contract for the application-keyed managed-copy durable job.
 *
 * This declaration validates only bounded, path-free arrays. It never loads
 * an application, resolves a source or store, opens bytes, supervises a
 * process, or performs a durable-job transition.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Durable_Job_Execution_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-durable-job-execution-contract.php';
}
if ( ! class_exists( 'Free_Library_Source_Import_Application_Journal_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-source-import-application-journal-contract.php';
}

/**
 * Validate managed-copy job values and build finite job result arrays.
 */
final class Free_Library_Managed_Copy_Job_Contract {
	const SCHEMA_VERSION           = 1;
	const PAYLOAD_SCHEMA_VERSION   = 2;
	const RETRY_DELAY_SECONDS      = 60;
	const ERROR_FINGERPRINT_DOMAIN = 'free-library/managed-copy-job-error/v1';

	/**
	 * Finite states accepted for journal authority results.
	 *
	 * @var array<int,string> Finite states accepted for journal authority results.
	 */
	const AUTHORITY_STATES = array( 'ok', 'failed', 'conflict', 'unavailable' );
	/**
	 * Finite reason codes accepted for journal authority results.
	 *
	 * @var array<int,string> Finite reason codes accepted for journal authority results.
	 */
	const AUTHORITY_REASONS = array( 'accepted', 'invalid_request', 'forbidden', 'unsupported', 'not_ready', 'not_found', 'conflict', 'transient_failure', 'rollback_unconfirmed' );
	/**
	 * Finite states accepted for managed-copy operation results.
	 *
	 * @var array<int,string> Finite states accepted for managed-copy operation results.
	 */
	const MANAGED_COPY_STATES = array( 'ok', 'failed', 'conflict', 'unavailable', 'recovery_required' );
	/**
	 * Finite states accepted for supervised-child results.
	 *
	 * @var array<int,string> Finite states accepted for supervised-child results.
	 */
	const SUPERVISION_STATES = array( 'ok', 'failed', 'unavailable' );
	/**
	 * Finite reason codes accepted for supervised-child results.
	 *
	 * @var array<int,string> Finite reason codes accepted for supervised-child results.
	 */
	const SUPERVISION_REASONS = array( 'accepted', 'invalid_request', 'unsupported_environment', 'process_failed', 'timeout', 'quota_exceeded', 'malformed_output', 'transient_failure' );

	/**
	 * Return the versioned managed-copy job schema descriptor.
	 *
	 * @return array<string,mixed> Versioned schema and runtime-posture descriptor.
	 */
	public static function schema(): array {
		return array(
			'schema_version'         => self::SCHEMA_VERSION,
			'payload_schema_version' => self::PAYLOAD_SCHEMA_VERSION,
			'retry_delay_seconds'    => self::RETRY_DELAY_SECONDS,
			'payload'                => array(
				'exact_keys' => array( 'schema_version', 'application_ref', 'expected_application_revision', 'application_actor_id' ),
				'values'     => array(
					'schema_version'                => 'literal:2',
					'application_ref'               => 'import_application_v1_<uuid>',
					'expected_application_revision' => 'literal:1',
					'application_actor_id'          => 'positive_int',
				),
			),
			'authority_request'      => array(
				'exact_keys' => array( 'schema_version', 'application_ref', 'expected_application_revision' ),
				'values'     => array(
					'schema_version'                => 'literal:1',
					'application_ref'               => 'import_application_v1_<uuid>',
					'expected_application_revision' => 'literal:1',
				),
			),
			'authority_result'       => array(
				'exact_keys' => array( 'schema_version', 'state', 'application', 'source_id', 'source_configuration_generation', 'reason_code' ),
				'states'     => self::AUTHORITY_STATES,
				'reasons'    => self::AUTHORITY_REASONS,
				'redacted'   => true,
			),
			'results'                => array(
				'handler'             => array( 'schema_version', 'outcome', 'reason_code', 'counts', 'cursor_id', 'cursor_fingerprint', 'retry_delay_seconds', 'error_fingerprint' ),
				'cursors'             => 'null_only',
				'complete_counts'     => array(
					'completed_units' => 1,
					'total_units'     => 1,
				),
				'retry_delay_seconds' => self::RETRY_DELAY_SECONDS,
			),
			'runtime'                => array(
				'posture'                 => 'require_only',
				'transport_free'          => true,
				'normal_construction'     => false,
				'source_blob_provider_io' => false,
			),
			'error_fingerprint'      => array(
				'domain'       => self::ERROR_FINGERPRINT_DOMAIN,
				'algorithm'    => 'sha256_finite_category_and_reason',
				'private_text' => 'forbidden',
			),
		);
	}

	/**
	 * Validate the exact blob_import payload schema v2.
	 *
	 * @param array<string,mixed> $payload Exact blob_import payload array.
	 * @return array<string,mixed>|null Normalized payload array, or null when validation fails.
	 */
	public static function validate_payload( array $payload ): ?array {
		$keys = array( 'schema_version', 'application_ref', 'expected_application_revision', 'application_actor_id' );
		if ( array_keys( $payload ) !== $keys
			|| self::PAYLOAD_SCHEMA_VERSION !== ( $payload['schema_version'] ?? null )
			|| ! Free_Library_Source_Import_Application_Journal_Contract::valid_application_ref( $payload['application_ref'] ?? null )
			|| 1 !== ( $payload['expected_application_revision'] ?? null )
			|| ! Free_Library_Source_Import_Application_Journal_Contract::valid_positive_int( $payload['application_actor_id'] ?? null ) ) {
			return null;
		}
		return array(
			'schema_version'                => self::PAYLOAD_SCHEMA_VERSION,
			'application_ref'               => $payload['application_ref'],
			'expected_application_revision' => 1,
			'application_actor_id'          => $payload['application_actor_id'],
		);
	}

	/**
	 * Validate one leased v2 blob_import envelope through the shared contract.
	 *
	 * @param array<string,mixed> $job_envelope Leased job envelope containing the blob_import command.
	 * @return array<string,mixed>|null Normalized leased envelope, or null when it is not accepted.
	 */
	public static function validate_job_envelope( array $job_envelope ): ?array {
		$normalized = Free_Library_Durable_Job_Execution_Contract::normalize_job_envelope( $job_envelope, true );
		if ( null === $normalized || 'leased' !== $normalized['state'] || 0 !== $normalized['checkpoint_revision'] || null !== $normalized['checkpoint_fingerprint'] || null !== $normalized['checkpoint'] || 0 !== $normalized['completed_units'] || null !== $normalized['total_units'] ) {
			return null;
		}
		$command = $normalized['command'];
		if ( 'blob_import' !== ( $command['kind'] ?? null ) || self::PAYLOAD_SCHEMA_VERSION !== ( $command['payload_schema_version'] ?? null ) ) {
			return null;
		}
		$payload = self::validate_payload( $command['payload'] ?? array() );
		return null !== $payload && $payload === $command['payload'] ? $normalized : null;
	}

	/**
	 * Validate the exact application authority request passed to the journal.
	 *
	 * @param array<string,mixed> $request Request fields passed to the application journal.
	 * @return array<string,mixed>|null Normalized authority request, or null when invalid.
	 */
	public static function validate_authority_request( array $request ): ?array {
		$keys = array( 'schema_version', 'application_ref', 'expected_application_revision' );
		if ( array_keys( $request ) !== $keys
			|| self::SCHEMA_VERSION !== ( $request['schema_version'] ?? null )
			|| ! Free_Library_Source_Import_Application_Journal_Contract::valid_application_ref( $request['application_ref'] ?? null )
			|| 1 !== ( $request['expected_application_revision'] ?? null ) ) {
			return null;
		}
		return array(
			'schema_version'                => self::SCHEMA_VERSION,
			'application_ref'               => $request['application_ref'],
			'expected_application_revision' => 1,
		);
	}

	/**
	 * Validate one redacted authority result from the application journal.
	 *
	 * @param array<string,mixed> $result Redacted authority result returned by the application journal.
	 * @return array<string,mixed>|null Normalized authority result, or null when invalid.
	 */
	public static function validate_authority_result( array $result ): ?array {
		$keys = array( 'schema_version', 'state', 'application', 'source_id', 'source_configuration_generation', 'reason_code' );
		if ( array_keys( $result ) !== $keys
			|| self::SCHEMA_VERSION !== ( $result['schema_version'] ?? null )
			|| ! in_array( $result['state'] ?? null, self::AUTHORITY_STATES, true )
			|| ! in_array( $result['reason_code'] ?? null, self::AUTHORITY_REASONS, true ) ) {
			return null;
		}

		if ( 'ok' === $result['state'] ) {
			if ( 'accepted' !== $result['reason_code']
				|| ! Free_Library_Source_Import_Application_Journal_Contract::valid_descriptor( $result['application'] ?? null )
				|| ! Free_Library_Source_Import_Application_Journal_Contract::valid_uuid( $result['source_id'] ?? null )
				|| ! Free_Library_Source_Import_Application_Journal_Contract::valid_positive_int( $result['source_configuration_generation'] ?? null ) ) {
				return null;
			}
		} elseif ( null !== $result['application'] || null !== $result['source_id'] || null !== $result['source_configuration_generation'] || 'accepted' === $result['reason_code'] ) {
			return null;
		}

		return array(
			'schema_version'                  => self::SCHEMA_VERSION,
			'state'                           => $result['state'],
			'application'                     => $result['application'],
			'source_id'                       => $result['source_id'],
			'source_configuration_generation' => $result['source_configuration_generation'],
			'reason_code'                     => $result['reason_code'],
		);
	}

	/**
	 * Map one authority result to the shared cursor-free handler result.
	 *
	 * @param mixed $result Authority result to map to a cursor-free handler outcome.
	 * @return array<string,mixed> Cursor-free handler result derived from the authority result.
	 */
	public static function from_authority_result( $result ): array {
		$validated = is_array( $result ) ? self::validate_authority_result( $result ) : null;
		if ( null === $validated ) {
			return self::quarantine( 'malformed_authority_result' );
		}
		if ( 'ok' === $validated['state'] ) {
			/*
			 * Authority is only the precondition for invoking managed copy. It must
			 * never become terminal success without the operation result.
			 */
			return self::quarantine( 'authority_requires_execution' );
		}
		$reason = $validated['reason_code'];
		if ( 'invalid_request' === $reason ) {
			return self::quarantine( 'authority_invalid_request' );
		}
		if ( 'unavailable' === $validated['state'] || in_array( $reason, array( 'not_ready', 'transient_failure', 'rollback_unconfirmed', 'conflict' ), true ) ) {
			return self::retry( 'authority_' . $reason );
		}
		if ( in_array( $reason, array( 'not_found', 'forbidden', 'unsupported' ), true ) ) {
			return self::fail( 'authority_' . $reason );
		}
		return self::quarantine( 'authority_invalid_request' );
	}

	/**
	 * Map one validated, redacted managed-copy operation result.
	 *
	 * @param mixed $result Managed-copy operation result to map.
	 * @return array<string,mixed> Cursor-free handler result derived from the operation result.
	 */
	public static function from_managed_copy_result( $result ): array {
		$validated = self::validate_managed_copy_result( $result );
		if ( null === $validated ) {
			return self::quarantine( 'malformed_managed_copy_result' );
		}
		if ( 'ok' === $validated['state'] && 'accepted' === $validated['reason_code'] ) {
			return self::complete();
		}
		if ( in_array( $validated['state'], array( 'unavailable', 'recovery_required', 'conflict' ), true ) || in_array( $validated['reason_code'], array( 'conflict', 'not_ready', 'transient_failure', 'rollback_unconfirmed' ), true ) ) {
			return self::retry( 'managed_copy_' . ( in_array( $validated['state'], array( 'unavailable', 'recovery_required', 'conflict' ), true ) ? $validated['state'] : $validated['reason_code'] ) );
		}
		return self::fail( 'managed_copy_' . $validated['reason_code'] );
	}

	/**
	 * Map one finite supervised-child result to the shared handler result.
	 *
	 * @param mixed $result Finite supervised-child result to map.
	 * @return array<string,mixed> Cursor-free handler result derived from the supervision result.
	 */
	public static function from_supervision_result( $result ): array {
		$validated = self::validate_supervision_result( $result );
		if ( null === $validated ) {
			return self::quarantine( 'malformed_supervision_result' );
		}
		if ( 'ok' === $validated['state'] ) {
			$handler = Free_Library_Durable_Job_Execution_Contract::normalize_handler_result( $validated['handler_result'] );
			if ( null !== $handler && null === $handler['cursor_id'] && null === $handler['cursor_fingerprint'] ) {
				return $handler;
			}
			return self::quarantine( 'malformed_supervision_handler_result' );
		}
		if ( in_array( $validated['reason_code'], array( 'invalid_request', 'quota_exceeded', 'malformed_output' ), true ) ) {
			return self::quarantine( 'supervision_' . $validated['reason_code'] );
		}
		return self::retry( 'supervision_' . $validated['reason_code'] );
	}

	/**
	 * Build the finite completion result for one managed-copy operation.
	 *
	 * @return array<string,mixed> Finite completion result for one managed-copy operation.
	 */
	private static function complete(): array {
		return array(
			'schema_version'      => Free_Library_Durable_Job_Execution_Contract::SCHEMA_VERSION,
			'outcome'             => 'complete',
			'reason_code'         => 'accepted',
			'counts'              => array(
				'completed_units' => 1,
				'total_units'     => 1,
			),
			'cursor_id'           => null,
			'cursor_fingerprint'  => null,
			'retry_delay_seconds' => null,
			'error_fingerprint'   => null,
		);
	}

	/**
	 * Build a retry result for one finite category.
	 *
	 * @param string $category Finite retry category used in the error fingerprint.
	 * @return array<string,mixed> Finite retry result for the supplied category.
	 */
	private static function retry( string $category ): array {
		return array(
			'schema_version'      => Free_Library_Durable_Job_Execution_Contract::SCHEMA_VERSION,
			'outcome'             => 'retry',
			'reason_code'         => 'transient_failure',
			'counts'              => array(),
			'cursor_id'           => null,
			'cursor_fingerprint'  => null,
			'retry_delay_seconds' => self::RETRY_DELAY_SECONDS,
			'error_fingerprint'   => self::error_fingerprint( $category ),
		);
	}

	/**
	 * Build a failure result for one finite category.
	 *
	 * @param string $category Finite failure category used in the error fingerprint.
	 * @return array<string,mixed> Finite failure result for the supplied category.
	 */
	private static function fail( string $category ): array {
		return array(
			'schema_version'      => Free_Library_Durable_Job_Execution_Contract::SCHEMA_VERSION,
			'outcome'             => 'fail',
			'reason_code'         => 'permanent_failure',
			'counts'              => array(),
			'cursor_id'           => null,
			'cursor_fingerprint'  => null,
			'retry_delay_seconds' => null,
			'error_fingerprint'   => self::error_fingerprint( $category ),
		);
	}

	/**
	 * Build a quarantine result for one finite category.
	 *
	 * @param string $category Finite quarantine category used in the error fingerprint.
	 * @return array<string,mixed> Finite quarantine result for the supplied category.
	 */
	private static function quarantine( string $category ): array {
		return array(
			'schema_version'      => Free_Library_Durable_Job_Execution_Contract::SCHEMA_VERSION,
			'outcome'             => 'quarantine',
			'reason_code'         => 'quarantined',
			'counts'              => array(),
			'cursor_id'           => null,
			'cursor_fingerprint'  => null,
			'retry_delay_seconds' => null,
			'error_fingerprint'   => self::error_fingerprint( $category ),
		);
	}

	/**
	 * Fingerprint one finite error category.
	 *
	 * @param string $category Finite error category to fingerprint.
	 * @return string Fingerprint for the finite error category.
	 */
	private static function error_fingerprint( string $category ): string {
		return hash( 'sha256', self::ERROR_FINGERPRINT_DOMAIN . '|' . $category );
	}

	/**
	 * Validate one redacted managed-copy result.
	 *
	 * @param mixed $result Redacted managed-copy result to validate.
	 * @return array<string,mixed>|null Validated result array, or null when invalid.
	 */
	private static function validate_managed_copy_result( $result ): ?array {
		$keys = array( 'schema_version', 'state', 'application', 'managed_blob', 'reason_code' );
		if ( ! is_array( $result ) || array_keys( $result ) !== $keys || self::SCHEMA_VERSION !== ( $result['schema_version'] ?? null ) || ! in_array( $result['state'] ?? null, self::MANAGED_COPY_STATES, true ) || ! in_array( $result['reason_code'] ?? null, self::AUTHORITY_REASONS, true ) ) {
			return null;
		}
		if ( null !== $result['application'] && ! Free_Library_Source_Import_Application_Journal_Contract::valid_descriptor( $result['application'] ) ) {
			return null;
		}
		if ( null !== $result['managed_blob'] && ! self::valid_redacted_blob( $result['managed_blob'] ) ) {
			return null;
		}
		if ( 'ok' === $result['state'] ) {
			return 'accepted' === $result['reason_code'] && null !== $result['application'] && null !== $result['managed_blob'] ? $result : null;
		}
		if ( 'accepted' === $result['reason_code'] ) {
			return null;
		}
		return $result;
	}

	/**
	 * Check the fields of one redacted local blob reference.
	 *
	 * @param mixed $blob Redacted local blob reference to check.
	 * @return bool Whether the value matches the redacted local blob contract.
	 */
	private static function valid_redacted_blob( $blob ): bool {
		return is_array( $blob )
			&& array_keys( $blob ) === array( 'schema_version', 'blob_id', 'store_kind', 'lifecycle_state' )
			&& self::SCHEMA_VERSION === ( $blob['schema_version'] ?? null )
			&& self::valid_uuid( $blob['blob_id'] ?? null )
			&& 'local_private' === ( $blob['store_kind'] ?? null )
			&& 'available' === ( $blob['lifecycle_state'] ?? null );
	}

	/**
	 * Validate one finite supervision result.
	 *
	 * @param mixed $result Finite supervision result to validate.
	 * @return array<string,mixed>|null Validated result array, or null when invalid.
	 */
	private static function validate_supervision_result( $result ): ?array {
		$keys = array( 'schema_version', 'state', 'reason_code', 'handler_result', 'error_fingerprint' );
		if ( ! is_array( $result ) || array_keys( $result ) !== $keys || self::SCHEMA_VERSION !== ( $result['schema_version'] ?? null ) || ! in_array( $result['state'] ?? null, self::SUPERVISION_STATES, true ) || ! in_array( $result['reason_code'] ?? null, self::SUPERVISION_REASONS, true ) ) {
			return null;
		}
		if ( 'ok' === $result['state'] ) {
			return 'accepted' === $result['reason_code'] && is_array( $result['handler_result'] ) && null === $result['error_fingerprint'] ? $result : null;
		}
		if ( null !== $result['handler_result'] || 'accepted' === $result['reason_code'] || ! self::valid_fingerprint( $result['error_fingerprint'] ) ) {
			return null;
		}
		return $result;
	}

	/**
	 * Check whether a value is a canonical version-four UUID.
	 *
	 * @param mixed $value Value to check as a canonical version-four UUID.
	 * @return bool Whether the value is a canonical version-four UUID.
	 */
	private static function valid_uuid( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $value );
	}

	/**
	 * Check whether a value is a lowercase hexadecimal fingerprint.
	 *
	 * @param mixed $value Value to check as a lowercase hexadecimal fingerprint.
	 * @return bool Whether the value is a lowercase hexadecimal fingerprint.
	 */
	private static function valid_fingerprint( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $value );
	}
}

<?php
/**
 * Require-only stat composition for one known managed-copy application.
 *
 * The journal remains the authority for application and recovery state.  This
 * class only bridges its opaque recovery probe across provider I/O and returns
 * the journal's redacted reconciliation result.  It is deliberately detached
 * from runtime construction, routes, jobs, source reads, and provider mutations.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! interface_exists( 'Free_Library_Blob_Store', false ) ) {
	require_once __DIR__ . '/interface-free-library-blob-store.php';
}
if ( ! class_exists( 'Free_Library_Managed_Blob_Stat_Probe', false ) ) {
	require_once __DIR__ . '/class-free-library-managed-blob-stat-probe.php';
}
if ( ! class_exists( 'Free_Library_Source_Import_Application_Reconciliation_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-source-import-application-reconciliation-contract.php';
}
if ( ! class_exists( 'Free_Library_Source_Import_Application_Journal_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-source-import-application-journal-contract.php';
}

/**
 * Reconcile one exact application-keyed managed blob after authority drift.
 */
final class Free_Library_Source_Import_Managed_Copy_Reconciler {
	const SCHEMA_VERSION = 1;

	/**
	 * Journal used to load authority and record a known blob.
	 *
	 * @var object
	 */
	private $journal;

	/**
	 * Construction validates only the narrow journal port.  It never resolves
	 * an application, probes a blob, or invokes any other dependency.
	 *
	 * @param object $journal A journal exposing load_copy_authority() and record_known_blob().
	 * @throws InvalidArgumentException When a required dependency lacks the supported methods.
	 */
	public function __construct( object $journal ) {
		if ( ! is_callable( array( $journal, 'load_copy_authority' ) ) || ! is_callable( array( $journal, 'record_known_blob' ) ) ) {
			throw new InvalidArgumentException( 'Invalid managed-copy reconciliation journal.' );
		}
		$this->journal = $journal;
	}

	/**
	 * Describe the reconciler schema and its stat-only posture.
	 *
	 * @return array<string,mixed> The finite schema and posture descriptor.
	 */
	public static function schema(): array {
		return array(
			'schema_version'       => self::SCHEMA_VERSION,
			'posture'              => 'require_only_trusted_managed_copy_reconciliation',
			'transport_safe'       => false,
			'transport_free'       => true,
			'byte_work'            => false,
			'stat_only'            => true,
			'provider_mutation'    => false,
			'source_io'            => false,
			'policy'               => false,
			'binding'              => false,
			'cleanup'              => false,
			'runtime_registration' => false,
			'flow'                 => array( 'load_copy_authority', 'managed_blob_stat', 'record_known_blob' ),
			'forbidden'            => array( 'source_stat', 'source_open', 'source_read', 'provider_put', 'provider_open', 'provider_read', 'provider_delete', 'binding_finalization', 'cleanup', 'route', 'job', 'handler' ),
		);
	}

	/**
	 * Reconcile one exact application/revision request.
	 *
	 * The actor is authenticated out of band.  The request is an identifier and
	 * expected-revision claim only; neither is treated as permission.
	 *
	 * @param array<string,mixed> $request Exact P3-05d.1 request.
	 * @param mixed               $actor Original authenticated application actor.
	 * @return array<string,mixed> Finite result descriptor for the reconciliation request.
	 */
	public function reconcile( array $request, $actor ): array {
		$validated = Free_Library_Source_Import_Application_Reconciliation_Contract::validate_reconciliation_request( $request );
		if ( null === $validated || ! Free_Library_Source_Import_Application_Journal_Contract::valid_positive_int( $actor ) ) {
			return self::failure( 'invalid_request' );
		}

		try {
			$loaded = $this->journal->load_copy_authority( $validated, $actor );
		} catch ( Throwable $exception ) {
			return self::failure( 'transient_failure' );
		}

		$parsed = self::parse_authority_result( $loaded, $validated );
		if ( 'failure' === $parsed['state'] ) {
			return $parsed['result'];
		}
		if ( 'current' === $parsed['state'] ) {
			return self::current( $parsed['application'] );
		}

		$authority = $parsed['authority'];
		$blob      = $authority['managed_blob_ref'];
		$probe     = $authority['stat_probe'];
		try {
			$stat = $probe->stat( $blob );
		} catch ( Throwable $exception ) {
			return self::failure( 'transient_failure' );
		}

		$stat_result = self::parse_stat_result( $stat, $blob );
		if ( 'accepted' !== $stat_result['state'] ) {
			return $stat_result['result'];
		}

		$receipt = array(
			'schema_version'    => $validated['schema_version'],
			'application_ref'   => $validated['application_ref'],
			'expected_revision' => $validated['expected_revision'],
			'managed_blob_ref'  => $blob,
		);
		if ( null === Free_Library_Source_Import_Application_Reconciliation_Contract::validate_marker_receipt( $receipt ) ) {
			return self::failure( 'transient_failure' );
		}

		try {
			$recorded = $this->journal->record_known_blob( $receipt, $actor );
		} catch ( Throwable $exception ) {
			return self::failure( 'transient_failure' );
		}
		if ( ! self::valid_recorded_result( $recorded, $validated ) ) {
			return self::failure( 'transient_failure' );
		}
		return $recorded;
	}

	/**
	 * Normalize and validate the journal's complete authority result without
	 * calling any provider or source operation.
	 *
	 * @param mixed               $result Dependency result to validate or normalize.
	 * @param array<string,mixed> $request Request data supplied to this operation.
	 * @return array<string,mixed> Normalized journal state, authority, or failure result.
	 */
	private static function parse_authority_result( $result, array $request ): array {
		$keys = array( 'schema_version', 'state', 'authority', 'reason_code' );
		if ( ! is_array( $result ) || array_keys( $result ) !== $keys || self::SCHEMA_VERSION !== ( $result['schema_version'] ?? null ) ) {
			return array(
				'state'  => 'failure',
				'result' => self::failure( 'transient_failure' ),
			);
		}

		$state  = $result['state'] ?? null;
		$reason = $result['reason_code'] ?? null;
		if ( 'ok' === $state ) {
			if ( 'accepted' !== $reason || ! self::valid_current_authority( $result['authority'] ?? null, $request ) ) {
				return array(
					'state'  => 'failure',
					'result' => self::failure( 'transient_failure' ),
				);
			}
			$authority = $result['authority'];
			return array(
				'state'       => 'current',
				'application' => $authority['application'],
			);
		}

		if ( 'recovery_required' === $state ) {
			if ( ! in_array( $reason, Free_Library_Source_Import_Application_Reconciliation_Contract::RECOVERY_REASONS, true ) || ! self::valid_recovery_authority( $result['authority'] ?? null, $request ) ) {
				return array(
					'state'  => 'failure',
					'result' => self::failure( 'transient_failure' ),
				);
			}
			return array(
				'state'     => 'recovery',
				'authority' => $result['authority'],
			);
		}

		if ( ! in_array( $state, array( 'failed', 'conflict', 'unavailable' ), true ) || null !== ( $result['authority'] ?? null ) || ! self::valid_failure_reason( $state, $reason ) ) {
			return array(
				'state'  => 'failure',
				'result' => self::failure( 'transient_failure' ),
			);
		}
		return array(
			'state'  => 'failure',
			'result' => self::failure( $reason ),
		);
	}

	/**
	 * Validate current authority and the known blob reference.
	 *
	 * @param mixed               $authority Journal authority value to validate.
	 * @param array<string,mixed> $request Request data supplied to this operation.
	 * @return bool Whether current authority has the required shape and values.
	 */
	private static function valid_current_authority( $authority, array $request ): bool {
		$keys = array( 'application', 'application_fingerprint', 'scan_ref', 'entry_fingerprint', 'source_uuid', 'source_configuration_generation', 'store', 'managed_blob_ref' );
		if ( ! is_array( $authority ) || array_keys( $authority ) !== $keys || ! self::valid_application( $authority['application'] ?? null, $request ) || ! self::valid_fingerprint( $authority['application_fingerprint'] ?? null ) || ! self::valid_scan_ref( $authority['scan_ref'] ?? null ) || ! self::valid_fingerprint( $authority['entry_fingerprint'] ?? null ) || ! self::valid_uuid( $authority['source_uuid'] ?? null ) || ! Free_Library_Source_Import_Application_Journal_Contract::valid_positive_int( $authority['source_configuration_generation'] ?? null ) || ! ( $authority['store'] ?? null ) instanceof Free_Library_Blob_Store ) {
			return false;
		}

		$blob = $authority['managed_blob_ref'] ?? null;
		if ( 3 === $authority['application']['revision'] ) {
			return Free_Library_Source_Import_Application_Execution_Contract::valid_available_local_private_blob_ref( $blob );
		}
		return null === $blob || Free_Library_Source_Import_Application_Execution_Contract::valid_available_local_private_blob_ref( $blob );
	}

	/**
	 * Validate recovery authority and its stat probe.
	 *
	 * @param mixed               $authority Journal authority value to validate.
	 * @param array<string,mixed> $request Request data supplied to this operation.
	 * @return bool Whether recovery authority has the required shape and values.
	 */
	private static function valid_recovery_authority( $authority, array $request ): bool {
		$keys = array( 'application', 'stat_probe', 'managed_blob_ref' );
		return is_array( $authority )
			&& array_keys( $authority ) === $keys
			&& self::valid_application( $authority['application'] ?? null, $request )
			&& ( $authority['stat_probe'] ?? null ) instanceof Free_Library_Managed_Blob_Stat_Probe
			&& Free_Library_Source_Import_Application_Execution_Contract::valid_available_local_private_blob_ref( $authority['managed_blob_ref'] ?? null );
	}

	/**
	 * Match an application descriptor to the request identifiers.
	 *
	 * @param mixed               $application Application descriptor being checked or returned.
	 * @param array<string,mixed> $request Request data supplied to this operation.
	 * @return bool Whether the descriptor matches the request identifiers.
	 */
	private static function valid_application( $application, array $request ): bool {
		return Free_Library_Source_Import_Application_Reconciliation_Contract::valid_descriptor( $application )
			&& $application['application_ref'] === $request['application_ref']
			&& $application['revision'] === $request['expected_revision'];
	}

	/**
	 * Parse the existing exact blob-store stat result.  The protected reference
	 * is the only accepted source of identity; no provider metadata is inferred.
	 *
	 * @param mixed               $stat Blob-store stat result to validate.
	 * @param array<string,mixed> $blob Managed blob reference to check.
	 * @return array<string,mixed> Normalized reconciliation state and result data.
	 */
	private static function parse_stat_result( $stat, array $blob ): array {
		$keys = array( 'schema_version', 'state', 'managed_blob_ref', 'reason_code' );
		if ( ! is_array( $stat ) || array_keys( $stat ) !== $keys || self::SCHEMA_VERSION !== ( $stat['schema_version'] ?? null ) ) {
			return array(
				'state'  => 'failure',
				'result' => self::failure( 'transient_failure' ),
			);
		}

		$state  = $stat['state'] ?? null;
		$reason = $stat['reason_code'] ?? null;
		if ( 'ok' === $state ) {
			if ( 'accepted' !== $reason || ! Free_Library_Source_Import_Application_Execution_Contract::valid_available_local_private_blob_ref( $stat['managed_blob_ref'] ?? null ) ) {
				return array(
					'state'  => 'failure',
					'result' => self::failure( 'transient_failure' ),
				);
			}
			if ( $stat['managed_blob_ref'] !== $blob ) {
				return array(
					'state'  => 'failure',
					'result' => self::failure( 'conflict' ),
				);
			}
			return array( 'state' => 'accepted' );
		}

		if ( 'conflict' === $state && 'conflict' === $reason ) {
			return array(
				'state'  => 'failure',
				'result' => self::failure( 'conflict' ),
			);
		}
		if ( 'unavailable' === $state && in_array( $reason, array( 'not_ready', 'not_found', 'transient_failure', 'rollback_unconfirmed' ), true ) ) {
			return array(
				'state'  => 'failure',
				'result' => self::failure( $reason ),
			);
		}
		return array(
			'state'  => 'failure',
			'result' => self::failure( 'transient_failure' ),
		);
	}

	/**
	 * Check the journal result against this request.
	 *
	 * @param mixed               $result Dependency result to validate or normalize.
	 * @param array<string,mixed> $request Request data supplied to this operation.
	 * @return bool Whether the journal result belongs to this request.
	 */
	private static function valid_recorded_result( $result, array $request ): bool {
		if ( ! is_array( $result ) || ! Free_Library_Source_Import_Application_Reconciliation_Contract::valid_result( $result ) ) {
			return false;
		}
		if ( ! in_array(
			$result['state'],
			array(
				Free_Library_Source_Import_Application_Reconciliation_Contract::STATE_RESUME_REQUIRED,
				Free_Library_Source_Import_Application_Reconciliation_Contract::STATE_RECOVERY_REQUIRED,
				Free_Library_Source_Import_Application_Reconciliation_Contract::STATE_CONFLICT,
				Free_Library_Source_Import_Application_Reconciliation_Contract::STATE_UNAVAILABLE,
			),
			true
		) ) {
			return false;
		}
		$application = $result['application'] ?? null;
		return null === $application || ( is_array( $application ) && $application['application_ref'] === $request['application_ref'] && $application['revision'] === $request['expected_revision'] );
	}

	/**
	 * Check that a state and reason pair is recognized.
	 *
	 * @param mixed $state Expected or returned lifecycle state.
	 * @param mixed $reason Reason code to validate or return.
	 * @return bool Whether the state and reason form a recognized failure pair.
	 */
	private static function valid_failure_reason( $state, $reason ): bool {
		return isset( Free_Library_Source_Import_Application_Reconciliation_Contract::FAILURE_REASONS[ $state ] )
			&& in_array( $reason, Free_Library_Source_Import_Application_Reconciliation_Contract::FAILURE_REASONS[ $state ], true );
	}

	/**
	 * Validate a canonical version-four UUID string.
	 *
	 * @param mixed $value Value to validate.
	 * @return bool Whether the value is a canonical version-four UUID string.
	 */
	private static function valid_uuid( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $value );
	}

	/**
	 * Validate a versioned scan reference.
	 *
	 * @param mixed $value Value to validate.
	 * @return bool Whether the value is a versioned scan reference.
	 */
	private static function valid_scan_ref( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^scan_v1_[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $value );
	}

	/**
	 * Validate a lowercase hexadecimal fingerprint.
	 *
	 * @param mixed $value Value to validate.
	 * @return bool Whether the value is a lowercase hexadecimal fingerprint.
	 */
	private static function valid_fingerprint( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $value );
	}

	/**
	 * Build the reconciler result for a current application.
	 *
	 * @param array<string,mixed> $application Application descriptor being checked or returned.
	 * @return array<string,mixed> Current-state result descriptor.
	 */
	private static function current( array $application ): array {
		$result = array(
			'schema_version' => self::SCHEMA_VERSION,
			'state'          => Free_Library_Source_Import_Application_Reconciliation_Contract::STATE_CURRENT,
			'application'    => $application,
			'reason_code'    => 'accepted',
		);
		return Free_Library_Source_Import_Application_Reconciliation_Contract::valid_result( $result ) ? $result : self::failure( 'transient_failure' );
	}

	/**
	 * Build a finite failure result from a reason code.
	 *
	 * @param string $reason Reason code to validate or return.
	 * @return array<string,mixed> Finite failure result descriptor.
	 */
	private static function failure( string $reason ): array {
		if ( in_array( $reason, array( 'invalid_request', 'forbidden', 'unsupported' ), true ) ) {
			$state = 'failed';
		} elseif ( 'conflict' === $reason ) {
			$state = 'conflict';
		} else {
			$state = 'unavailable';
		}
		$reason = self::valid_failure_reason( $state, $reason ) ? $reason : 'transient_failure';
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'state'          => $state,
			'application'    => null,
			'reason_code'    => $reason,
		);
	}
}

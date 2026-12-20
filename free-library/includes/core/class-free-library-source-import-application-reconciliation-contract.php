<?php
/**
 * Pure schema-v1 contract for reconciling one known managed-copy application.
 *
 * This declaration validates only exact, redacted, path-free envelopes.  It
 * does not inspect a blob, read a source, query WordPress, evaluate policy, or
 * persist a recovery marker.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Source_Import_Application_Journal_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-source-import-application-journal-contract.php';
}
if ( ! class_exists( 'Free_Library_Source_Import_Application_Execution_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-source-import-application-execution-contract.php';
}

/** Defines request, receipt, descriptor, and result shapes for known reconciliation. */
final class Free_Library_Source_Import_Application_Reconciliation_Contract {
	/** Schema version accepted by this reconciliation contract. */
	const SCHEMA_VERSION = 1;
	/** Source schema version declared by this reconciliation contract. */
	const SOURCE_SCHEMA_VERSION = 9;
	/** Application revision associated with the copying state. */
	const REVISION_COPYING = 2;
	/** Application revision associated with the blob-ready state. */
	const REVISION_BLOB_READY = 3;
	/** Recovery marker value for an application with no known blob. */
	const RECOVERY_NONE = 'none';
	/** Recovery marker value for an application with a known blob. */
	const RECOVERY_KNOWN_BLOB = 'known_blob';
	/** Result state indicating that the descriptor is current. */
	const STATE_CURRENT = 'current';
	/** Result state indicating that application work must be resumed. */
	const STATE_RESUME_REQUIRED = 'resume_required';
	/** Result state indicating that recovery work is required. */
	const STATE_RECOVERY_REQUIRED = 'recovery_required';
	/** Result state for a failed application. */
	const STATE_FAILED = 'failed';
	/** Result state for an application conflict. */
	const STATE_CONFLICT = 'conflict';
	/** Result state for an unavailable application. */
	const STATE_UNAVAILABLE = 'unavailable';

	/**
	 * Possible states in a reconciliation result.
	 *
	 * @var array<int,string>
	 */
	const STATES = array( 'current', 'resume_required', 'recovery_required', 'failed', 'conflict', 'unavailable' );
	/**
	 * Reasons allowed for recovery-required results.
	 *
	 * @var array<int,string>
	 */
	const RECOVERY_REASONS = array( 'forbidden', 'conflict', 'transient_failure' );
	/**
	 * Failure reasons allowed for each failure state.
	 *
	 * @var array<string,array<int,string>>
	 */
	const FAILURE_REASONS = array(
		'failed'      => array( 'invalid_request', 'forbidden', 'unsupported' ),
		'conflict'    => array( 'conflict' ),
		'unavailable' => array( 'not_ready', 'not_found', 'transient_failure', 'rollback_unconfirmed' ),
	);

	/**
	 * Return the exact caller request keys in canonical order.
	 *
	 * @return array<int,string>
	 */
	public static function reconciliation_request_keys(): array {
		return array( 'schema_version', 'application_ref', 'expected_revision' );
	}

	/**
	 * Return the exact trusted marker-receipt keys in canonical order.
	 *
	 * @return array<int,string>
	 */
	public static function marker_receipt_keys(): array {
		return array( 'schema_version', 'application_ref', 'expected_revision', 'managed_blob_ref' );
	}

	/**
	 * Return the exact redacted result keys in canonical order.
	 *
	 * @return array<int,string>
	 */
	public static function result_keys(): array {
		return array( 'schema_version', 'state', 'application', 'reason_code' );
	}

	/**
	 * Return the fields which are forbidden in caller request and trusted
	 * receipt envelopes.  The managed_blob_ref is deliberately omitted because
	 * it is permitted only in the trusted receipt shape above.
	 *
	 * @return array<int,string>
	 */
	public static function forbidden_fields(): array {
		return array(
			'path',
			'locator',
			'source',
			'source_ref',
			'source_uuid',
			'policy',
			'policy_decision',
			'actor',
			'user_id',
			'target',
			'target_id',
			'item_id',
			'version_id',
			'item_version_id',
			'target_item_id',
			'target_item_version_id',
			'application_fingerprint',
			'blob_ref',
			'blob_fingerprint',
			'store_ref',
			'store_fingerprint',
			'managed_blob_fingerprint',
			'recovery_state',
			'reason',
			'reason_code',
			'credential',
			'credential_ref',
			'secret',
			'secret_ref',
			'handle',
			'deletion',
			'deletion_authority',
			'cleanup',
			'cleanup_authority',
			'binding',
			'binding_id',
			'binding_authority',
			'client_fingerprint',
		);
	}

	/**
	 * Return the complete inert vocabulary and redaction boundary.
	 *
	 * @return array<string,mixed>
	 */
	public static function schema(): array {
		return array(
			'schema_version'         => self::SCHEMA_VERSION,
			'source_schema_version'  => self::SOURCE_SCHEMA_VERSION,
			'reconciliation_request' => array(
				'exact_keys'          => self::reconciliation_request_keys(),
				'expected_revisions'  => array( self::REVISION_COPYING, self::REVISION_BLOB_READY ),
				'authenticated_actor' => 'out_of_band',
				'permission'          => false,
				'unknown_fields'      => 'forbidden',
			),
			'marker_receipt'         => array(
				'exact_keys'       => self::marker_receipt_keys(),
				'managed_blob_ref' => 'trusted_available_local_private_only',
				'recovery_state'   => 'forbidden',
				'reason'           => 'forbidden',
				'unknown_fields'   => 'forbidden',
			),
			'descriptor'             => array(
				'exact_keys'         => Free_Library_Source_Import_Application_Journal_Contract::descriptor_keys(),
				'redacted'           => true,
				'strategy'           => Free_Library_Source_Import_Application_Contract::COPY_TO_MANAGED_BLOB,
				'revision_lifecycle' => array(
					self::REVISION_COPYING    => 'copying',
					self::REVISION_BLOB_READY => 'blob_ready',
				),
				'recovery_states'    => array( self::RECOVERY_NONE, self::RECOVERY_KNOWN_BLOB ),
				'recovery_reason'    => 'not_projected',
			),
			'result'                 => array(
				'exact_keys'       => self::result_keys(),
				'states'           => self::STATES,
				'accepted_states'  => array( self::STATE_CURRENT, self::STATE_RESUME_REQUIRED ),
				'failure_states'   => array( self::STATE_FAILED, self::STATE_CONFLICT, self::STATE_UNAVAILABLE ),
				'failure_reasons'  => self::FAILURE_REASONS,
				'recovery_state'   => self::STATE_RECOVERY_REQUIRED,
				'recovery_reasons' => self::RECOVERY_REASONS,
			),
			'forbidden_fields'       => self::forbidden_fields(),
			'authority'              => array(
				'authenticated_actor' => 'explicit_out_of_band_original_actor',
				'request_permission'  => false,
				'source_read'         => false,
				'provider_stat'       => false,
				'provider_write'      => false,
				'policy'              => false,
				'binding'             => false,
				'deletion'            => false,
			),
			'runtime'                => array(
				'posture'            => 'require_only',
				'constructor'        => 'none',
				'transport_free'     => true,
				'path_free'          => true,
				'io'                 => false,
				'persistence'        => false,
				'policy_authority'   => false,
				'normal_runtime_use' => 'not_constructed',
			),
		);
	}

	/**
	 * Validate an exact reconciliation request.
	 *
	 * The original authenticated actor is intentionally not part of this
	 * request.  A later trusted service supplies it out of band.
	 *
	 * @param array<string,mixed> $request Candidate reconciliation request.
	 * @return array<string,mixed>|null
	 */
	public static function validate_reconciliation_request( array $request ): ?array {
		return array_keys( $request ) === self::reconciliation_request_keys()
			&& self::SCHEMA_VERSION === ( $request['schema_version'] ?? null )
			&& Free_Library_Source_Import_Application_Journal_Contract::valid_application_ref( $request['application_ref'] ?? null )
			&& self::valid_reconciliation_revision( $request['expected_revision'] ?? null )
			? $request
			: null;
	}

	/**
	 * Validate a trusted receipt carrying only an opaque available managed blob.
	 *
	 * @param array<string,mixed> $receipt Candidate trusted marker receipt.
	 * @return array<string,mixed>|null
	 */
	public static function validate_marker_receipt( array $receipt ): ?array {
		if ( array_keys( $receipt ) !== self::marker_receipt_keys() ) {
			return null;
		}

		$request = array(
			'schema_version'    => $receipt['schema_version'] ?? null,
			'application_ref'   => $receipt['application_ref'] ?? null,
			'expected_revision' => $receipt['expected_revision'] ?? null,
		);
		return null !== self::validate_reconciliation_request( $request )
			&& Free_Library_Source_Import_Application_Execution_Contract::valid_available_local_private_blob_ref( $receipt['managed_blob_ref'] ?? null )
			? $receipt
			: null;
	}

	/**
	 * Check whether a descriptor matches the reconciliation shape and state relations.
	 *
	 * @param mixed $descriptor Candidate application descriptor.
	 * @return bool Whether the descriptor satisfies the reconciliation checks.
	 */
	public static function valid_descriptor( $descriptor ): bool {
		if ( ! is_array( $descriptor )
			|| array_keys( $descriptor ) !== Free_Library_Source_Import_Application_Journal_Contract::descriptor_keys()
			|| ! Free_Library_Source_Import_Application_Journal_Contract::valid_application_ref( $descriptor['application_ref'] ?? null )
			|| ! self::valid_reconciliation_revision( $descriptor['revision'] ?? null )
			|| ! in_array( $descriptor['lifecycle_state'] ?? null, array( 'copying', 'blob_ready' ), true )
			|| ! in_array( $descriptor['recovery_state'] ?? null, array( self::RECOVERY_NONE, self::RECOVERY_KNOWN_BLOB ), true )
			|| Free_Library_Source_Import_Application_Contract::COPY_TO_MANAGED_BLOB !== ( $descriptor['strategy'] ?? null )
		) {
			return false;
		}

		if ( self::REVISION_COPYING === $descriptor['revision'] && 'copying' !== $descriptor['lifecycle_state'] ) {
			return false;
		}
		if ( self::REVISION_BLOB_READY === $descriptor['revision'] && 'blob_ready' !== $descriptor['lifecycle_state'] ) {
			return false;
		}

		// The established journal validator owns exact timestamp/null relations,
		// including the later marker timestamp on a blob-ready checkpoint.
		return Free_Library_Source_Import_Application_Journal_Contract::valid_descriptor( $descriptor );
	}

	/**
	 * Check whether a result matches the finite reconciliation state mapping.
	 *
	 * @param array<string,mixed> $result Candidate redacted reconciliation result.
	 * @return bool Whether the result satisfies the declared state and reason mapping.
	 */
	public static function valid_result( array $result ): bool {
		if ( array_keys( $result ) !== self::result_keys()
			|| self::SCHEMA_VERSION !== ( $result['schema_version'] ?? null )
			|| ! in_array( $result['state'] ?? null, self::STATES, true )
		) {
			return false;
		}

		$state  = $result['state'];
		$reason = $result['reason_code'] ?? null;
		if ( self::STATE_CURRENT === $state || self::STATE_RESUME_REQUIRED === $state ) {
			return 'accepted' === $reason && self::valid_descriptor( $result['application'] ?? null );
		}
		if ( self::STATE_RECOVERY_REQUIRED === $state ) {
			return in_array( $reason, self::RECOVERY_REASONS, true )
				&& is_array( $result['application'] ?? null )
				&& self::RECOVERY_KNOWN_BLOB === ( $result['application']['recovery_state'] ?? null )
				&& self::valid_descriptor( $result['application'] );
		}

		return null === ( $result['application'] ?? null )
			&& in_array( $reason, self::FAILURE_REASONS[ $state ], true );
	}

	/**
	 * Check whether a value is one of the supported reconciliation revisions.
	 *
	 * @param mixed $value Candidate application revision.
	 * @return bool Whether the revision is supported by this contract.
	 */
	public static function valid_reconciliation_revision( $value ): bool {
		return is_int( $value ) && in_array( $value, array( self::REVISION_COPYING, self::REVISION_BLOB_READY ), true );
	}
}

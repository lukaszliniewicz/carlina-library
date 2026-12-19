<?php
/**
 * Pure schema-v1 contract for trusted direct-source application execution.
 *
 * This declaration validates only server-derived, path-free command material.
 * It does not authorize bytes, perform source or database I/O, evaluate policy,
 * persist a checkpoint, or register a runtime transport.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Source_Import_Application_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-source-import-application-contract.php';
}
if ( ! class_exists( 'Free_Library_Source_Import_Application_Journal_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-source-import-application-journal-contract.php';
}
if ( ! class_exists( 'Free_Library_Direct_Source_Admission_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-direct-source-admission-contract.php';
}

/** Defines validation rules for direct-source application command material. */
final class Free_Library_Direct_Source_Import_Application_Execution_Contract {
	/** Schema version accepted by these commands. */
	const SCHEMA_VERSION = 1;
	/** Application revision expected by direct-source commands. */
	const APPLICATION_REVISION = 1;
	/** Domain identifier declared for this execution contract. */
	const CONTRACT_DOMAIN = 'free-library/direct-source-import-application-execution/v1';
	/** Maximum expected size value accepted by this contract. */
	const MAX_IDENTIFIER = 9007199254740991;

	/**
	 * Return the exact command vocabulary and constraints.
	 *
	 * None of these command shapes is a transport envelope or byte authority.
	 *
	 * @return array<string,mixed>
	 */
	public static function schema(): array {
		return array(
			'schema_version'   => self::SCHEMA_VERSION,
			'contract_domain'  => self::CONTRACT_DOMAIN,
			'posture'          => 'require_only_internal_trusted_execution',
			'transport_safe'   => false,
			'byte_work'        => false,
			'commands'         => array(
				'prepare'              => array(
					'exact_keys' => array( 'schema_version', 'intent', 'admission' ),
					'intent'     => array(
						'strategy'         => Free_Library_Source_Import_Application_Contract::BIND_SOURCE_OBJECT,
						'blob_store_alias' => null,
						'actor'            => 'inside_intent_authenticated_out_of_band',
					),
					'admission'  => array(
						'contract'                        => 'Free_Library_Direct_Source_Admission_Contract',
						'complete'                        => true,
						'source_type'                     => Free_Library_Direct_Source_Admission_Contract::SOURCE_TYPE,
						'source_configuration_generation' => 'exact_positive_int',
					),
				),
				'probe_authority'      => array(
					'exact_keys'        => array( 'schema_version', 'application_ref', 'expected_revision', 'admission' ),
					'expected_revision' => self::APPLICATION_REVISION,
					'admission'         => array(
						'contract'    => 'Free_Library_Direct_Source_Admission_Contract',
						'complete'    => true,
						'source_type' => Free_Library_Direct_Source_Admission_Contract::SOURCE_TYPE,
					),
				),
				'finalization_receipt' => array(
					'exact_keys'        => array( 'schema_version', 'application_ref', 'expected_revision', 'source_uuid', 'source_object_id', 'source_configuration_generation', 'source_object_observation_revision', 'expected_size_bytes', 'expected_etag_fingerprint', 'admission' ),
					'expected_revision' => self::APPLICATION_REVISION,
					'admission'         => array(
						'contract'    => 'Free_Library_Direct_Source_Admission_Contract',
						'complete'    => true,
						'source_type' => Free_Library_Direct_Source_Admission_Contract::SOURCE_TYPE,
						'matches'     => array( 'source_uuid', 'source_configuration_generation' ),
					),
				),
			),
			'forbidden_fields' => array( 'path', 'locator', 'source_ref', 'policy', 'policy_decision', 'binding', 'binding_id', 'binding_revision', 'binding_fingerprint', 'proof', 'proof_fingerprint', 'client_fingerprint' ),
			'authority'        => array(
				'bytes'    => false,
				'delivery' => false,
				'policy'   => false,
				'persist'  => false,
			),
			'runtime'          => array(
				'posture'            => 'require_only',
				'constructor'        => 'none',
				'io'                 => false,
				'persistence'        => false,
				'policy_authority'   => false,
				'delivery_authority' => false,
				'normal_runtime_use' => 'not_constructed',
			),
		);
	}

	/**
	 * Validate the direct strategy and complete c6a admission for preparation.
	 *
	 * The actor is part of the already validated intent.  Authentication of
	 * that actor remains an out-of-band journal concern.
	 *
	 * @param array<string,mixed> $command Candidate prepare command.
	 * @return array<string,mixed>|null
	 */
	public static function validate_prepare( array $command ): ?array {
		$keys = array( 'schema_version', 'intent', 'admission' );
		if ( array_keys( $command ) !== $keys || self::SCHEMA_VERSION !== ( $command['schema_version'] ?? null ) || ! is_array( $command['intent'] ?? null ) || ! is_array( $command['admission'] ?? null ) ) {
			return null;
		}

		$intent    = Free_Library_Source_Import_Application_Contract::validate_intent( $command['intent'] );
		$admission = Free_Library_Direct_Source_Admission_Contract::validate_complete_admission( $command['admission'] );
		if ( ! is_array( $intent ) || Free_Library_Source_Import_Application_Contract::BIND_SOURCE_OBJECT !== $intent['strategy'] || null !== $intent['blob_store_alias'] || ! is_array( $admission ) ) {
			return null;
		}

		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'intent'         => $intent,
			'admission'      => $admission,
		);
	}

	/**
	 * Validate a read-only authority probe for a prepared direct application.
	 *
	 * @param array<string,mixed> $request Candidate authority-probe request.
	 * @return array<string,mixed>|null
	 */
	public static function validate_probe_authority( array $request ): ?array {
		$keys = array( 'schema_version', 'application_ref', 'expected_revision', 'admission' );
		if ( array_keys( $request ) !== $keys || self::SCHEMA_VERSION !== ( $request['schema_version'] ?? null ) || ! Free_Library_Source_Import_Application_Journal_Contract::valid_application_ref( $request['application_ref'] ?? null ) || self::APPLICATION_REVISION !== ( $request['expected_revision'] ?? null ) || ! is_array( $request['admission'] ?? null ) ) {
			return null;
		}
		$admission = Free_Library_Direct_Source_Admission_Contract::validate_complete_admission( $request['admission'] );
		if ( ! is_array( $admission ) || Free_Library_Direct_Source_Admission_Contract::SOURCE_TYPE !== $admission['source_type'] ) {
			return null;
		}

		return array(
			'schema_version'    => self::SCHEMA_VERSION,
			'application_ref'   => $request['application_ref'],
			'expected_revision' => self::APPLICATION_REVISION,
			'admission'         => $admission,
		);
	}

	/**
	 * Validate the server-derived evidence receipt for direct finalization.
	 *
	 * This is observation evidence only.  It carries no path, source locator,
	 * binding, proof, policy, or client fingerprint authority.
	 *
	 * @param array<string,mixed> $receipt Candidate server-derived finalization receipt.
	 * @return array<string,mixed>|null
	 */
	public static function validate_finalization_receipt( array $receipt ): ?array {
		$keys = array( 'schema_version', 'application_ref', 'expected_revision', 'source_uuid', 'source_object_id', 'source_configuration_generation', 'source_object_observation_revision', 'expected_size_bytes', 'expected_etag_fingerprint', 'admission' );
		if ( array_keys( $receipt ) !== $keys
			|| self::SCHEMA_VERSION !== ( $receipt['schema_version'] ?? null )
			|| ! Free_Library_Source_Import_Application_Journal_Contract::valid_application_ref( $receipt['application_ref'] ?? null )
			|| self::APPLICATION_REVISION !== ( $receipt['expected_revision'] ?? null )
			|| ! Free_Library_Direct_Source_Admission_Contract::valid_uuid( $receipt['source_uuid'] ?? null )
			|| ! Free_Library_Direct_Source_Admission_Contract::valid_uuid( $receipt['source_object_id'] ?? null )
			|| ! Free_Library_Direct_Source_Admission_Contract::valid_positive_int( $receipt['source_configuration_generation'] ?? null )
			|| ! Free_Library_Direct_Source_Admission_Contract::valid_positive_int( $receipt['source_object_observation_revision'] ?? null )
			|| ! self::valid_size_bytes( $receipt['expected_size_bytes'] ?? null )
			|| ! self::valid_fingerprint( $receipt['expected_etag_fingerprint'] ?? null )
			|| ! is_array( $receipt['admission'] ?? null )
		) {
			return null;
		}

		$admission = Free_Library_Direct_Source_Admission_Contract::validate_complete_admission( $receipt['admission'] );
		if ( ! is_array( $admission )
			|| $admission['source_uuid'] !== $receipt['source_uuid']
			|| Free_Library_Direct_Source_Admission_Contract::SOURCE_TYPE !== $admission['source_type']
			|| $admission['source_configuration_generation'] !== $receipt['source_configuration_generation']
		) {
			return null;
		}

		return array(
			'schema_version'                     => self::SCHEMA_VERSION,
			'application_ref'                    => $receipt['application_ref'],
			'expected_revision'                  => self::APPLICATION_REVISION,
			'source_uuid'                        => $receipt['source_uuid'],
			'source_object_id'                   => $receipt['source_object_id'],
			'source_configuration_generation'    => $receipt['source_configuration_generation'],
			'source_object_observation_revision' => $receipt['source_object_observation_revision'],
			'expected_size_bytes'                => $receipt['expected_size_bytes'],
			'expected_etag_fingerprint'          => $receipt['expected_etag_fingerprint'],
			'admission'                          => $admission,
		);
	}

	/**
	 * Check whether a value is a non-negative integer within the declared bound.
	 *
	 * @param mixed $value Candidate expected size in bytes.
	 * @return bool Whether the size is an accepted integer value.
	 */
	private static function valid_size_bytes( $value ): bool {
		return is_int( $value ) && 0 <= $value && $value <= self::MAX_IDENTIFIER;
	}

	/**
	 * Check whether a value uses the expected lowercase 64-hex fingerprint format.
	 *
	 * @param mixed $value Candidate ETag fingerprint.
	 * @return bool Whether the value matches the fingerprint format.
	 */
	private static function valid_fingerprint( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $value );
	}
}

<?php
/**
 * Pure schema-v1 contract for separately confirmed source-binding quarantine.
 *
 * This declaration validates the narrow trusted in-process command, authority
 * decisions, and detached local-stat hand-off.  It does not inspect the host,
 * evaluate policy, query a provider, or mutate a binding/case.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Source_Canonical_JSON', false ) ) {
	require_once __DIR__ . '/class-free-library-source-canonical-json.php';
}
if ( ! class_exists( 'Free_Library_Catalogue_Asset_Binding_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-catalogue-asset-binding-contract.php';
}
if ( ! class_exists( 'Free_Library_Catalogue_Import_Policy_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-catalogue-import-policy-contract.php';
}
if ( ! class_exists( 'Free_Library_Source_Retention_Review_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-source-retention-review-contract.php';
}
if ( ! class_exists( 'Free_Library_Source_Retention_Journal_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-source-retention-journal-contract.php';
}
if ( ! class_exists( 'Free_Library_Direct_Source_Admission_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-direct-source-admission-contract.php';
}
if ( ! class_exists( 'Free_Library_Local_Mount_Allowlist', false ) ) {
	require_once __DIR__ . '/class-free-library-local-mount-allowlist.php';
}

/**
 * Define exact schemas for a confirmed source-binding quarantine.
 */
final class Free_Library_Source_Retention_Quarantine_Contract {
	const SCHEMA_VERSION          = 1;
	const SOURCE_SCHEMA_VERSION   = 10;
	const OPERATION               = 'catalogue.source-binding.quarantine';
	const ACTION                  = 'quarantine_binding';
	const CONFIRMATION_REF_PREFIX = 'source_retention_confirmation_v1_';
	const POLICY_AUTHORITY        = 'canonical_policy_service.source_binding_quarantine';
	const CONFIRMATION_AUTHORITY  = 'source_retention_confirmation_authority.source_binding_quarantine';
	const POLICY_DOMAIN           = 'free-library/source-retention-quarantine-policy/v1';
	const CONFIRMATION_DOMAIN     = 'free-library/source-retention-quarantine-confirmation/v1';
	const ACTION_AUDIT_DOMAIN     = 'free-library/source-retention-quarantine-action-audit/v1';
	const AUTHORITY_DOMAIN        = 'free-library/source-retention-quarantine-local-stat-authority/v1';
	const RECEIPT_DOMAIN          = 'free-library/source-retention-quarantine-local-stat-receipt/v1';
	const MAX_IDENTIFIER          = 9007199254740991;

	/**
	 * Quarantine result state values.
	 *
	 * @var array<int,string>
	 */
	const STATES = array( 'ok', 'failed', 'conflict', 'unavailable' );
	/**
	 * Quarantine result reason values.
	 *
	 * @var array<int,string>
	 */
	const REASONS = array( 'accepted', 'invalid_request', 'not_found', 'forbidden', 'conflict', 'not_ready', 'transient_failure', 'rollback_unconfirmed' );
	/**
	 * Provider fact kind values used by the contract.
	 *
	 * @var array<int,string>
	 */
	const PROVIDER_FACTS = array( 'object_not_found', 'connector_unavailable', 'observation_conflict' );

	/**
	 * Return the ordered keys for the contract shape.
	 *
	 * @return array<int,string>
	 */
	public static function command_keys(): array {
		return array( 'schema_version', 'binding_ref', 'review_intent_fingerprint', 'actor', 'confirmation_ref' );
	}

	/**
	 * Return the ordered keys for the contract shape.
	 *
	 * @return array<int,string>
	 */
	public static function subject_keys(): array {
		return array( 'kind', 'item_id', 'item_version_id', 'binding_ref' );
	}

	/**
	 * Return the ordered keys for the contract shape.
	 *
	 * @return array<int,string>
	 */
	public static function principal_keys(): array {
		return array( 'kind', 'user_id' );
	}

	/**
	 * Return the ordered keys for the contract shape.
	 *
	 * @return array<int,string>
	 */
	public static function policy_factor_keys(): array {
		return array( 'case_ref', 'evidence_fingerprint', 'fact_kind', 'review_intent_fingerprint', 'review_actor', 'action_audit_fingerprint', 'policy_fingerprint' );
	}

	/**
	 * Return the ordered keys for the contract shape.
	 *
	 * @return array<int,string>
	 */
	public static function confirmation_factor_keys(): array {
		return array( 'case_ref', 'evidence_fingerprint', 'fact_kind', 'review_intent_fingerprint', 'review_actor', 'action_audit_fingerprint', 'policy_fingerprint', 'confirmation_fingerprint' );
	}

	/**
	 * Return the ordered keys for the contract shape.
	 *
	 * @return array<int,string>
	 */
	public static function action_audit_material_keys(): array {
		return array( 'schema_version', 'opening_binding_ref', 'resulting_binding_ref', 'created_by', 'created_at', 'updated_by', 'updated_at' );
	}

	/**
	 * Return the ordered keys for the contract shape.
	 *
	 * @return array<int,string>
	 */
	public static function policy_decision_keys(): array {
		return array( 'schema_version', 'allowed', 'operation', 'subject', 'principal', 'factors', 'reason', 'credential', 'cache', 'authority' );
	}

	/**
	 * Return the ordered keys for the contract shape.
	 *
	 * @return array<int,string>
	 */
	public static function confirmation_decision_keys(): array {
		return array( 'schema_version', 'confirmed', 'operation', 'action', 'confirmation_ref', 'subject', 'principal', 'factors', 'reason', 'authority' );
	}

	/**
	 * Return the ordered keys for the contract shape.
	 *
	 * @return array<int,string>
	 */
	public static function authority_material_keys(): array {
		return array( 'schema_version', 'binding_ref', 'case_ref', 'evidence_fingerprint', 'review_intent_fingerprint', 'fact_kind', 'actor', 'confirmation_ref', 'source_uuid', 'source_type', 'source_configuration_generation', 'source_object_id', 'source_object_observation_revision', 'locator_ref', 'locator_fingerprint', 'expected_size_bytes', 'expected_etag_fingerprint', 'admission_fingerprint' );
	}

	/**
	 * Return the ordered keys for the contract shape.
	 *
	 * @return array<int,string>
	 */
	public static function authority_keys(): array {
		$keys   = self::authority_material_keys();
		$keys[] = 'authority_fingerprint';
		return $keys;
	}

	/**
	 * Return the ordered keys for the contract shape.
	 *
	 * @return array<int,string>
	 */
	public static function receipt_material_keys(): array {
		return array( 'schema_version', 'binding_ref', 'case_ref', 'evidence_fingerprint', 'review_intent_fingerprint', 'fact_kind', 'actor', 'confirmation_ref', 'authority_fingerprint', 'source_uuid', 'source_type', 'source_configuration_generation', 'source_object_id', 'source_object_observation_revision', 'admission_fingerprint', 'stat_outcome', 'observed_size_bytes', 'observed_etag_fingerprint' );
	}

	/**
	 * Return the ordered keys for the contract shape.
	 *
	 * @return array<int,string>
	 */
	public static function receipt_keys(): array {
		$keys   = self::receipt_material_keys();
		$keys[] = 'receipt_fingerprint';
		return $keys;
	}

	/**
	 * Return the ordered keys for the contract shape.
	 *
	 * @return array<int,string>
	 */
	public static function authority_result_keys(): array {
		return array( 'schema_version', 'state', 'mode', 'authority', 'reason_code' );
	}

	/**
	 * Return the ordered keys for the contract shape.
	 *
	 * @return array<int,string>
	 */
	public static function result_keys(): array {
		return array( 'schema_version', 'state', 'quarantine', 'reason_code' );
	}

	/**
	 * Return the ordered keys for the contract shape.
	 *
	 * @return array<int,string>
	 */
	public static function descriptor_keys(): array {
		return array( 'case_ref', 'revision', 'lifecycle_state', 'binding_ref', 'review_intent_fingerprint', 'policy_fingerprint', 'confirmation_fingerprint' );
	}

	/**
	 * Describe the command, authority, receipt, result, and runtime shapes.
	 *
	 * @return array<string,mixed>
	 */
	public static function schema(): array {
		return array(
			'schema_version'        => self::SCHEMA_VERSION,
			'source_schema_version' => self::SOURCE_SCHEMA_VERSION,
			'operation'             => self::OPERATION,
			'action'                => self::ACTION,
			'command'               => array(
				'exact_keys'              => self::command_keys(),
				'unknown_fields'          => 'forbidden',
				'confirmation_ref_prefix' => self::CONFIRMATION_REF_PREFIX,
			),
			'action_audit'          => array(
				'material_keys'      => self::action_audit_material_keys(),
				'fingerprint_domain' => self::ACTION_AUDIT_DOMAIN,
			),
			'policy'                => array(
				'exact_keys'         => self::policy_decision_keys(),
				'subject_keys'       => self::subject_keys(),
				'principal_keys'     => self::principal_keys(),
				'factor_keys'        => self::policy_factor_keys(),
				'authority'          => self::POLICY_AUTHORITY,
				'fingerprint_domain' => self::POLICY_DOMAIN,
			),
			'confirmation'          => array(
				'exact_keys'         => self::confirmation_decision_keys(),
				'subject_keys'       => self::subject_keys(),
				'principal_keys'     => self::principal_keys(),
				'factor_keys'        => self::confirmation_factor_keys(),
				'authority'          => self::CONFIRMATION_AUTHORITY,
				'fingerprint_domain' => self::CONFIRMATION_DOMAIN,
			),
			'authority'             => array(
				'exact_keys'     => self::authority_keys(),
				'material_keys'  => self::authority_material_keys(),
				'source_type'    => 'local_mount',
				'transport_safe' => false,
			),
			'receipt'               => array(
				'exact_keys'    => self::receipt_keys(),
				'material_keys' => self::receipt_material_keys(),
				'outcomes'      => array( 'not_found', 'unavailable', 'observed' ),
				'path_free'     => true,
			),
			'authority_result'      => array(
				'exact_keys'   => self::authority_result_keys(),
				'modes'        => array( 'database', 'local_stat' ),
				'policy'       => false,
				'confirmation' => false,
			),
			'result'                => array(
				'exact_keys'      => self::result_keys(),
				'descriptor_keys' => self::descriptor_keys(),
				'failure_states'  => array( 'failed', 'conflict', 'unavailable' ),
				'redacted'        => true,
			),
			'runtime'               => array(
				'posture'           => 'require_only',
				'transport_free'    => true,
				'provider_io'       => false,
				'policy_evaluation' => false,
				'confirmation'      => false,
				'binding_mutation'  => false,
			),
		);
	}

	/**
	 * Validate the exact quarantine command envelope.
	 *
	 * Untrusted command fields to validate.
	 *
	 * @param array<string,mixed> $command Untrusted command fields to validate.
	 * @return array<string,mixed>|null
	 */
	public static function validate_command( array $command ): ?array {
		$binding = is_array( $command['binding_ref'] ?? null ) ? Free_Library_Catalogue_Asset_Binding_Contract::validate_binding_ref( $command['binding_ref'] ) : null;
		if ( array_keys( $command ) !== self::command_keys() || self::SCHEMA_VERSION !== ( $command['schema_version'] ?? null ) || null === $binding || ! self::valid_fingerprint( $command['review_intent_fingerprint'] ?? null ) || ! self::valid_identifier( $command['actor'] ?? null ) || ! self::valid_confirmation_ref( $command['confirmation_ref'] ?? null ) ) {
			return null;
		}
		return array(
			'schema_version'            => self::SCHEMA_VERSION,
			'binding_ref'               => $binding,
			'review_intent_fingerprint' => $command['review_intent_fingerprint'],
			'actor'                     => $command['actor'],
			'confirmation_ref'          => $command['confirmation_ref'],
		);
	}

	/**
	 * Check the exact confirmation-reference format.
	 *
	 * @param mixed $value Candidate confirmation-reference value.
	 */
	public static function valid_confirmation_ref( $value ): bool {
		if ( ! is_string( $value ) || strlen( $value ) !== strlen( self::CONFIRMATION_REF_PREFIX ) + 36 || 0 !== strpos( $value, self::CONFIRMATION_REF_PREFIX ) ) {
			return false;
		}
		$uuid = substr( $value, strlen( self::CONFIRMATION_REF_PREFIX ) );
		return strtolower( $uuid ) === $uuid && 1 === preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $uuid );
	}

	/**
	 * Check for a positive identifier within the contract limit.
	 *
	 * @param mixed $value Candidate identifier value.
	 */
	public static function valid_identifier( $value ): bool {
		return is_int( $value ) && 0 < $value && $value <= self::MAX_IDENTIFIER;
	}

	/**
	 * Validate a UUID using the binding contract.
	 *
	 * @param mixed $value Candidate UUID value.
	 */
	public static function valid_uuid( $value ): bool {
		return Free_Library_Catalogue_Asset_Binding_Contract::valid_uuid( $value );
	}
	/**
	 * Check for a lowercase hexadecimal SHA-256 fingerprint.
	 *
	 * @param mixed $value Candidate fingerprint value.
	 */
	public static function valid_fingerprint( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $value );
	}
	/**
	 * Check for a bounded non-negative byte count.
	 *
	 * @param mixed $value Candidate byte-count value.
	 */
	public static function valid_size_bytes( $value ): bool {
		return is_int( $value ) && 0 <= $value && $value <= self::MAX_IDENTIFIER;
	}
	/**
	 * Check a locator with the local-mount allowlist.
	 *
	 * @param mixed $value Candidate locator value.
	 */
	public static function valid_locator( $value ): bool {
		return Free_Library_Local_Mount_Allowlist::valid_locator( $value );
	}

	/**
	 * Derive the durable proof of the resulting binding audit tuple. The
	 * fingerprint is nested into both accepted authority fingerprints so a
	 * completed replay can authenticate audit fields without another column.
	 *
	 * @param array<string,mixed> $material Action-audit fields to fingerprint.
	 * @return string|null
	 */
	public static function action_audit_fingerprint( array $material ): ?string {
		$opening_ref   = $material['opening_binding_ref'] ?? null;
		$resulting_ref = $material['resulting_binding_ref'] ?? null;
		$opening       = is_array( $opening_ref ) ? Free_Library_Catalogue_Asset_Binding_Contract::validate_binding_ref( $opening_ref ) : null;
		$resulting     = is_array( $resulting_ref ) ? Free_Library_Catalogue_Asset_Binding_Contract::validate_binding_ref( $resulting_ref ) : null;
		if ( array_keys( $material ) !== self::action_audit_material_keys()
			|| self::SCHEMA_VERSION !== ( $material['schema_version'] ?? null )
			|| null === $opening
			|| null === $resulting
			|| $opening['binding_id'] !== $resulting['binding_id']
			|| $opening['binding_revision'] + 1 !== $resulting['binding_revision']
			|| ! self::valid_identifier( $material['created_by'] ?? null )
			|| ! self::valid_timestamp( $material['created_at'] ?? null )
			|| ! self::valid_identifier( $material['updated_by'] ?? null )
			|| ! self::valid_timestamp( $material['updated_at'] ?? null )
			|| $material['created_at'] > $material['updated_at'] ) {
			return null;
		}
		$material['opening_binding_ref']   = $opening;
		$material['resulting_binding_ref'] = $resulting;
		return self::canonical_hash( self::ACTION_AUDIT_DOMAIN, $material, self::action_audit_material_keys() );
	}

	/**
	 * Validate a canonical policy decision envelope.
	 *
	 * Decision fields returned by the policy authority.
	 *
	 * @param array<string,mixed> $decision Policy decision fields to validate.
	 * @return array<string,mixed>|null
	 */
	public static function validate_policy_decision( array $decision ): ?array {
		$shape = self::policy_shape( $decision );
		if ( null === $shape ) {
			return null;
		}
		$expected = self::policy_fingerprint( $shape );
		return null !== $expected && hash_equals( $expected, $shape['factors']['policy_fingerprint'] ) ? $shape : null;
	}

	/**
	 * Return the fingerprint of valid policy decision fields.
	 *
	 * @param array<string,mixed> $decision Policy decision fields to fingerprint.
	 * @return string|null
	 */
	public static function policy_fingerprint( array $decision ): ?string {
		$shape = self::policy_shape( $decision );
		if ( null === $shape ) {
			return null;
		}
		$material                                  = $shape;
		$material['factors']['policy_fingerprint'] = null;
		return self::canonical_hash( self::POLICY_DOMAIN, $material, self::policy_decision_keys() );
	}

	/**
	 * Return the policy decision fingerprint.
	 *
	 * @param array<string,mixed> $decision Policy decision fields to fingerprint.
	 * @return string|null
	 */
	public static function decision_fingerprint( array $decision ): ?string {
		return self::policy_fingerprint( $decision );
	}

	/**
	 * Validate a canonical confirmation decision envelope.
	 *
	 * Decision fields returned by the confirmation authority.
	 *
	 * @param array<string,mixed> $decision Confirmation decision fields to validate.
	 * @return array<string,mixed>|null
	 */
	public static function validate_confirmation_decision( array $decision ): ?array {
		$shape = self::confirmation_shape( $decision );
		if ( null === $shape ) {
			return null;
		}
		$expected = self::confirmation_fingerprint( $shape );
		return null !== $expected && hash_equals( $expected, $shape['factors']['confirmation_fingerprint'] ) ? $shape : null;
	}

	/**
	 * Return the fingerprint of valid confirmation decision fields.
	 *
	 * @param array<string,mixed> $decision Confirmation decision fields to fingerprint.
	 * @return string|null
	 */
	public static function confirmation_fingerprint( array $decision ): ?string {
		$shape = self::confirmation_shape( $decision );
		if ( null === $shape ) {
			return null;
		}
		$material                                        = $shape;
		$material['factors']['confirmation_fingerprint'] = null;
		return self::canonical_hash( self::CONFIRMATION_DOMAIN, $material, self::confirmation_decision_keys() );
	}

	/**
	 * Return the confirmation decision fingerprint.
	 *
	 * @param array<string,mixed> $decision Confirmation decision fields to fingerprint.
	 * @return string|null
	 */
	public static function confirmation_decision_fingerprint( array $decision ): ?string {
		return self::confirmation_fingerprint( $decision );
	}

	/**
	 * Validate the supplied contract envelope.
	 *
	 * @param array<string,mixed> $authority Authority fields to validate.
	 * @return array<string,mixed>|null
	 */
	public static function validate_authority( array $authority ): ?array {
		$binding_ref = $authority['binding_ref'] ?? null;
		$binding     = is_array( $binding_ref ) ? Free_Library_Catalogue_Asset_Binding_Contract::validate_binding_ref( $binding_ref ) : null;
		if ( array_keys( $authority ) !== self::authority_material_keys() || self::SCHEMA_VERSION !== ( $authority['schema_version'] ?? null ) || null === $binding || ! Free_Library_Source_Retention_Journal_Contract::valid_case_ref( $authority['case_ref'] ?? null ) || ! self::valid_fingerprint( $authority['evidence_fingerprint'] ?? null ) || ! self::valid_fingerprint( $authority['review_intent_fingerprint'] ?? null ) || ! in_array( $authority['fact_kind'] ?? null, self::PROVIDER_FACTS, true ) || ! self::valid_identifier( $authority['actor'] ?? null ) || ! self::valid_confirmation_ref( $authority['confirmation_ref'] ?? null ) || ! self::valid_uuid( $authority['source_uuid'] ?? null ) || 'local_mount' !== ( $authority['source_type'] ?? null ) || ! self::valid_identifier( $authority['source_configuration_generation'] ?? null ) || ! self::valid_uuid( $authority['source_object_id'] ?? null ) || ! self::valid_identifier( $authority['source_object_observation_revision'] ?? null ) || ! self::valid_locator( $authority['locator_ref'] ?? null ) || ! self::valid_fingerprint( $authority['locator_fingerprint'] ?? null ) || ! hash_equals( hash( 'sha256', $authority['locator_ref'] ), $authority['locator_fingerprint'] ) || ! self::valid_size_bytes( $authority['expected_size_bytes'] ?? null ) || ! self::valid_fingerprint( $authority['expected_etag_fingerprint'] ?? null ) || ! self::valid_fingerprint( $authority['admission_fingerprint'] ?? null ) ) {
			return null;
		}
		$authority['binding_ref'] = $binding;
		return $authority;
	}

	/**
	 * Add the derived fingerprint to valid contract material.
	 *
	 * @param array<string,mixed> $authority Authority fields to validate and fingerprint.
	 * @return array<string,mixed>|null
	 */
	public static function materialize_authority( array $authority ): ?array {
		$validated = self::validate_authority( $authority );
		if ( null === $validated ) {
			return null;
		}
		$validated['authority_fingerprint'] = self::authority_fingerprint( $validated );
		return self::valid_fingerprint( $validated['authority_fingerprint'] ) ? $validated : null;
	}

	/**
	 * Validate the supplied contract envelope.
	 *
	 * @param array<string,mixed> $authority Complete authority fields to validate.
	 * @return array<string,mixed>|null
	 */
	public static function validate_complete_authority( array $authority ): ?array {
		if ( array_keys( $authority ) !== self::authority_keys() || ! self::valid_fingerprint( $authority['authority_fingerprint'] ?? null ) ) {
			return null;
		}
		$material = array();
		foreach ( self::authority_material_keys() as $key ) {
			$material[ $key ] = $authority[ $key ];
		}
		$validated = self::validate_authority( $material );
		$expected  = null === $validated ? null : self::authority_fingerprint( $validated );
		return null === $validated || null === $expected || ! hash_equals( $expected, $authority['authority_fingerprint'] ) ? null : $authority;
	}

	/**
	 * Return the fingerprint for valid contract material.
	 *
	 * @param array<string,mixed> $authority Authority fields to fingerprint.
	 * @return string|null
	 */
	public static function authority_fingerprint( array $authority ): ?string {
		$validated = self::validate_authority( $authority );
		return null === $validated ? null : self::canonical_hash( self::AUTHORITY_DOMAIN, $validated, self::authority_material_keys() );
	}

	/**
	 * Validate the supplied contract envelope.
	 *
	 * @param array<string,mixed> $receipt Receipt fields to validate.
	 * @return array<string,mixed>|null
	 */
	public static function validate_receipt( array $receipt ): ?array {
		$binding_ref = $receipt['binding_ref'] ?? null;
		$binding     = is_array( $binding_ref ) ? Free_Library_Catalogue_Asset_Binding_Contract::validate_binding_ref( $binding_ref ) : null;
		if ( array_keys( $receipt ) !== self::receipt_material_keys() || self::SCHEMA_VERSION !== ( $receipt['schema_version'] ?? null ) || null === $binding || ! Free_Library_Source_Retention_Journal_Contract::valid_case_ref( $receipt['case_ref'] ?? null ) || ! self::valid_fingerprint( $receipt['evidence_fingerprint'] ?? null ) || ! self::valid_fingerprint( $receipt['review_intent_fingerprint'] ?? null ) || ! in_array( $receipt['fact_kind'] ?? null, self::PROVIDER_FACTS, true ) || ! self::valid_identifier( $receipt['actor'] ?? null ) || ! self::valid_confirmation_ref( $receipt['confirmation_ref'] ?? null ) || ! self::valid_fingerprint( $receipt['authority_fingerprint'] ?? null ) || ! self::valid_uuid( $receipt['source_uuid'] ?? null ) || 'local_mount' !== ( $receipt['source_type'] ?? null ) || ! self::valid_identifier( $receipt['source_configuration_generation'] ?? null ) || ! self::valid_uuid( $receipt['source_object_id'] ?? null ) || ! self::valid_identifier( $receipt['source_object_observation_revision'] ?? null ) || ! self::valid_fingerprint( $receipt['admission_fingerprint'] ?? null ) || ! in_array( $receipt['stat_outcome'] ?? null, array( 'not_found', 'unavailable', 'observed' ), true ) ) {
			return null;
		}
		if ( 'observed' === $receipt['stat_outcome'] && ( ! self::valid_size_bytes( $receipt['observed_size_bytes'] ?? null ) || ! self::valid_fingerprint( $receipt['observed_etag_fingerprint'] ?? null ) ) ) {
			return null;
		}
		if ( 'observed' !== $receipt['stat_outcome'] && ( null !== ( $receipt['observed_size_bytes'] ?? null ) || null !== ( $receipt['observed_etag_fingerprint'] ?? null ) ) ) {
			return null;
		}
		$receipt['binding_ref'] = $binding;
		return $receipt;
	}

	/**
	 * Add the derived fingerprint to valid contract material.
	 *
	 * @param array<string,mixed> $receipt Receipt fields to validate and fingerprint.
	 * @return array<string,mixed>|null
	 */
	public static function materialize_receipt( array $receipt ): ?array {
		$validated = self::validate_receipt( $receipt );
		if ( null === $validated ) {
			return null;
		}
		$validated['receipt_fingerprint'] = self::receipt_fingerprint( $validated );
		return self::valid_fingerprint( $validated['receipt_fingerprint'] ) ? $validated : null;
	}

	/**
	 * Validate the supplied contract envelope.
	 *
	 * @param array<string,mixed> $receipt Complete receipt fields to validate.
	 * @return array<string,mixed>|null
	 */
	public static function validate_complete_receipt( array $receipt ): ?array {
		if ( array_keys( $receipt ) !== self::receipt_keys() || ! self::valid_fingerprint( $receipt['receipt_fingerprint'] ?? null ) ) {
			return null;
		}
		$material = array();
		foreach ( self::receipt_material_keys() as $key ) {
			$material[ $key ] = $receipt[ $key ];
		}
		$validated = self::validate_receipt( $material );
		$expected  = null === $validated ? null : self::receipt_fingerprint( $validated );
		return null === $validated || null === $expected || ! hash_equals( $expected, $receipt['receipt_fingerprint'] ) ? null : $receipt;
	}

	/**
	 * Return the fingerprint for valid contract material.
	 *
	 * @param array<string,mixed> $receipt Receipt fields to fingerprint.
	 * @return string|null
	 */
	public static function receipt_fingerprint( array $receipt ): ?string {
		$validated = self::validate_receipt( $receipt );
		return null === $validated ? null : self::canonical_hash( self::RECEIPT_DOMAIN, $validated, self::receipt_material_keys() );
	}

	/**
	 * Recreate the exact private source-object reference for one complete local
	 * stat authority. The protected locator never enters the receipt or result.
	 *
	 * @param array<string,mixed> $authority Complete local-stat authority.
	 * @return array<string,mixed>|null
	 */
	public static function source_object_ref_from_authority( array $authority ): ?array {
		$validated = self::validate_complete_authority( $authority );
		if ( null === $validated ) {
			return null;
		}
		$identity = Free_Library_Source_Canonical_JSON::encode(
			array(
				'identity_kind'  => 'source_locator',
				'locator_ref'    => $validated['locator_ref'],
				'schema_version' => self::SCHEMA_VERSION,
				'source_id'      => $validated['source_uuid'],
			)
		);
		if ( 'accepted' !== ( $identity['state'] ?? null ) || ! self::valid_fingerprint( $identity['fingerprint'] ?? null ) ) {
			return null;
		}
		return array(
			'schema_version'                  => self::SCHEMA_VERSION,
			'source_id'                       => $validated['source_uuid'],
			'source_configuration_generation' => $validated['source_configuration_generation'],
			'identity_kind'                   => 'source_locator',
			'identity_fingerprint'            => $identity['fingerprint'],
			'locator_ref'                     => $validated['locator_ref'],
			'locator_fingerprint'             => $validated['locator_fingerprint'],
			'observation_revision'            => $validated['source_object_observation_revision'],
		);
	}

	/**
	 * Validate the supplied value against the contract rule.
	 *
	 * @param array<string,mixed> $result Authority result fields to check.
	 */
	public static function valid_authority_result( array $result ): bool {
		if ( array_keys( $result ) !== self::authority_result_keys() || self::SCHEMA_VERSION !== ( $result['schema_version'] ?? null ) || ! in_array( $result['state'] ?? null, self::STATES, true ) ) {
			return false;
		}
		if ( 'ok' !== $result['state'] ) {
			return null === $result['mode'] && null === $result['authority'] && self::failure_compatible( $result['state'], $result['reason_code'] ?? null );
		}
		if ( 'accepted' !== ( $result['reason_code'] ?? null ) || ! in_array( $result['mode'] ?? null, array( 'database', 'local_stat' ), true ) ) {
			return false;
		}
		return 'database' === $result['mode'] ? null === $result['authority'] : is_array( $result['authority'] ) && null !== self::validate_complete_authority( $result['authority'] );
	}

	/**
	 * Validate the supplied value against the contract rule.
	 *
	 * @param array<string,mixed> $result Quarantine result fields to check.
	 */
	public static function valid_result( array $result ): bool {
		if ( array_keys( $result ) !== self::result_keys() || self::SCHEMA_VERSION !== ( $result['schema_version'] ?? null ) || ! in_array( $result['state'] ?? null, self::STATES, true ) ) {
			return false;
		}
		if ( 'ok' !== $result['state'] ) {
			return null === $result['quarantine'] && self::failure_compatible( $result['state'], $result['reason_code'] ?? null );
		}
		return 'accepted' === ( $result['reason_code'] ?? null ) && self::valid_descriptor( $result['quarantine'] ?? null );
	}

	/**
	 * Validate the supplied value against the contract rule.
	 *
	 * @param mixed $descriptor Candidate descriptor value.
	 */
	public static function valid_descriptor( $descriptor ): bool {
		$binding_ref = is_array( $descriptor ) ? ( $descriptor['binding_ref'] ?? null ) : null;
		return is_array( $descriptor ) && array_keys( $descriptor ) === self::descriptor_keys() && Free_Library_Source_Retention_Journal_Contract::valid_case_ref( $descriptor['case_ref'] ?? null ) && 2 === ( $descriptor['revision'] ?? null ) && 'quarantined' === ( $descriptor['lifecycle_state'] ?? null ) && is_array( $binding_ref ) && null !== Free_Library_Catalogue_Asset_Binding_Contract::validate_binding_ref( $binding_ref ) && self::valid_fingerprint( $descriptor['review_intent_fingerprint'] ?? null ) && self::valid_fingerprint( $descriptor['policy_fingerprint'] ?? null ) && self::valid_fingerprint( $descriptor['confirmation_fingerprint'] ?? null );
	}

	/**
	 * Build the expected policy decision from the supplied context.
	 *
	 * @param array<string,mixed> $context Context fields used to derive the decision.
	 * @param int                 $actor Explicit actor identifier.
	 * @param bool                $allowed Whether the expected policy decision allows the operation.
	 * @return array<string,mixed>|null
	 */
	public static function expected_policy( array $context, int $actor, bool $allowed = true ): ?array {
		$subject = self::subject_from_context( $context );
		$review  = self::review_from_context( $context );
		if ( null === $subject || null === $review || ! self::valid_identifier( $actor ) ) {
			return null;
		}
		if ( ! self::valid_fingerprint( $context['action_audit_fingerprint'] ?? null ) ) {
			return null;
		}
		$decision                                  = array(
			'schema_version' => 1,
			'allowed'        => $allowed,
			'operation'      => self::OPERATION,
			'subject'        => $subject,
			'principal'      => array(
				'kind'    => 'wp_user',
				'user_id' => $actor,
			),
			'factors'        => array(
				'case_ref'                  => $context['case_ref'],
				'evidence_fingerprint'      => $context['evidence_fingerprint'],
				'fact_kind'                 => $context['fact_kind'],
				'review_intent_fingerprint' => $context['review_intent_fingerprint'],
				'review_actor'              => $review['actor_id'],
				'action_audit_fingerprint'  => $context['action_audit_fingerprint'],
				'policy_fingerprint'        => str_repeat( '0', 64 ),
			),
			'reason'         => array( 'code' => $allowed ? 'allowed' : 'denied' ),
			'credential'     => array( 'kind' => 'none' ),
			'cache'          => array( 'cacheable' => false ),
			'authority'      => self::POLICY_AUTHORITY,
		);
		$decision['factors']['policy_fingerprint'] = self::policy_fingerprint( $decision );
		return self::validate_policy_decision( $decision );
	}

	/**
	 * Build the expected confirmation decision from the supplied context.
	 *
	 * @param array<string,mixed> $context Context fields used to derive the decision.
	 * @param int                 $actor Explicit actor identifier.
	 * @param string              $confirmation_ref Opaque confirmation reference.
	 * @param string              $policy_fingerprint Policy decision fingerprint.
	 * @param string              $reason Expected confirmation reason.
	 * @return array<string,mixed>|null
	 */
	public static function expected_confirmation( array $context, int $actor, string $confirmation_ref, string $policy_fingerprint, string $reason = 'confirmed' ): ?array {
		$subject = self::subject_from_context( $context );
		$review  = self::review_from_context( $context );
		if ( null === $subject || null === $review || ! self::valid_identifier( $actor ) || ! self::valid_confirmation_ref( $confirmation_ref ) || ! self::valid_fingerprint( $policy_fingerprint ) || ! in_array( $reason, array( 'confirmed', 'denied', 'expired' ), true ) ) {
			return null;
		}
		$confirmed = 'confirmed' === $reason;
		if ( ! self::valid_fingerprint( $context['action_audit_fingerprint'] ?? null ) ) {
			return null;
		}
		$decision                                        = array(
			'schema_version'   => 1,
			'confirmed'        => $confirmed,
			'operation'        => self::OPERATION,
			'action'           => self::ACTION,
			'confirmation_ref' => $confirmation_ref,
			'subject'          => $subject,
			'principal'        => array(
				'kind'    => 'wp_user',
				'user_id' => $actor,
			),
			'factors'          => array(
				'case_ref'                  => $context['case_ref'],
				'evidence_fingerprint'      => $context['evidence_fingerprint'],
				'fact_kind'                 => $context['fact_kind'],
				'review_intent_fingerprint' => $context['review_intent_fingerprint'],
				'review_actor'              => $review['actor_id'],
				'action_audit_fingerprint'  => $context['action_audit_fingerprint'],
				'policy_fingerprint'        => $policy_fingerprint,
				'confirmation_fingerprint'  => str_repeat( '0', 64 ),
			),
			'reason'           => array( 'code' => $reason ),
			'authority'        => self::CONFIRMATION_AUTHORITY,
		);
		$decision['factors']['confirmation_fingerprint'] = self::confirmation_fingerprint( $decision );
		return self::validate_confirmation_decision( $decision );
	}

	/**
	 * Build a policy subject from the supplied context.
	 *
	 * @param array<string,mixed> $context Context containing the binding reference and item identifiers.
	 * @return array<string,mixed>|null
	 */
	private static function subject_from_context( array $context ): ?array {
		$binding_ref = $context['binding_ref'] ?? null;
		$binding     = is_array( $binding_ref ) ? Free_Library_Catalogue_Asset_Binding_Contract::validate_binding_ref( $binding_ref ) : null;
		return null === $binding || ! self::valid_identifier( $context['item_id'] ?? null ) || ! self::valid_identifier( $context['item_version_id'] ?? null ) ? null : array(
			'kind'            => 'item_version_source_binding',
			'item_id'         => $context['item_id'],
			'item_version_id' => $context['item_version_id'],
			'binding_ref'     => $binding,
		);
	}

	/**
	 * Read a review entry with a valid actor identifier from context.
	 *
	 * @param array<string,mixed> $context Context containing the review entry.
	 * @return array<string,mixed>|null
	 */
	private static function review_from_context( array $context ): ?array {
		return is_array( $context['review'] ?? null ) && self::valid_identifier( $context['review']['actor_id'] ?? null ) ? $context['review'] : null;
	}

	/**
	 * Validate the exact fields in a candidate policy decision.
	 *
	 * @param array<string,mixed> $decision Policy decision fields to validate.
	 * @return array<string,mixed>|null
	 */
	private static function policy_shape( array $decision ): ?array {
		if ( array_keys( $decision ) !== self::policy_decision_keys() || self::SCHEMA_VERSION !== ( $decision['schema_version'] ?? null ) || ! is_bool( $decision['allowed'] ?? null ) || self::OPERATION !== ( $decision['operation'] ?? null ) || ! self::valid_subject( $decision['subject'] ?? null ) || ! self::valid_principal( $decision['principal'] ?? null ) || ! self::valid_policy_factors( $decision['factors'] ?? null ) || ! self::valid_reason( $decision['reason'] ?? null, array( 'allowed', 'denied' ) ) || ! is_array( $decision['credential'] ?? null ) || array_keys( $decision['credential'] ) !== array( 'kind' ) || 'none' !== $decision['credential']['kind'] || ! is_array( $decision['cache'] ?? null ) || array_keys( $decision['cache'] ) !== array( 'cacheable' ) || false !== $decision['cache']['cacheable'] || self::POLICY_AUTHORITY !== ( $decision['authority'] ?? null ) || ( $decision['allowed'] && 'allowed' !== $decision['reason']['code'] ) || ( ! $decision['allowed'] && 'denied' !== $decision['reason']['code'] ) ) {
			return null;
		}
		return $decision;
	}

	/**
	 * Validate the exact fields in a candidate confirmation decision.
	 *
	 * @param array<string,mixed> $decision Confirmation decision fields to validate.
	 * @return array<string,mixed>|null
	 */
	private static function confirmation_shape( array $decision ): ?array {
		if ( array_keys( $decision ) !== self::confirmation_decision_keys() || self::SCHEMA_VERSION !== ( $decision['schema_version'] ?? null ) || ! is_bool( $decision['confirmed'] ?? null ) || self::OPERATION !== ( $decision['operation'] ?? null ) || self::ACTION !== ( $decision['action'] ?? null ) || ! self::valid_confirmation_ref( $decision['confirmation_ref'] ?? null ) || ! self::valid_subject( $decision['subject'] ?? null ) || ! self::valid_principal( $decision['principal'] ?? null ) || ! self::valid_confirmation_factors( $decision['factors'] ?? null ) || ! self::valid_reason( $decision['reason'] ?? null, array( 'confirmed', 'denied', 'expired' ) ) || self::CONFIRMATION_AUTHORITY !== ( $decision['authority'] ?? null ) || ( $decision['confirmed'] && 'confirmed' !== $decision['reason']['code'] ) || ( ! $decision['confirmed'] && ! in_array( $decision['reason']['code'], array( 'denied', 'expired' ), true ) ) ) {
			return null;
		}
		return $decision;
	}

	/**
	 * Validate the supplied value against the contract rule.
	 *
	 * @param mixed $subject Candidate subject value.
	 */
	private static function valid_subject( $subject ): bool {
		$binding_ref = is_array( $subject ) ? ( $subject['binding_ref'] ?? null ) : null;
		return is_array( $subject ) && array_keys( $subject ) === self::subject_keys() && 'item_version_source_binding' === ( $subject['kind'] ?? null ) && self::valid_identifier( $subject['item_id'] ?? null ) && self::valid_identifier( $subject['item_version_id'] ?? null ) && is_array( $binding_ref ) && null !== Free_Library_Catalogue_Asset_Binding_Contract::validate_binding_ref( $binding_ref );
	}
	/**
	 * Validate the supplied value against the contract rule.
	 *
	 * @param mixed $principal Candidate principal value.
	 */
	private static function valid_principal( $principal ): bool {
		return is_array( $principal ) && array_keys( $principal ) === self::principal_keys() && 'wp_user' === ( $principal['kind'] ?? null ) && self::valid_identifier( $principal['user_id'] ?? null );
	}
	/**
	 * Validate the supplied value against the contract rule.
	 *
	 * @param mixed $factors Candidate policy-factor values.
	 */
	private static function valid_policy_factors( $factors ): bool {
		return is_array( $factors ) && array_keys( $factors ) === self::policy_factor_keys() && Free_Library_Source_Retention_Journal_Contract::valid_case_ref( $factors['case_ref'] ?? null ) && self::valid_fingerprint( $factors['evidence_fingerprint'] ?? null ) && in_array( $factors['fact_kind'] ?? null, Free_Library_Source_Retention_Journal_Contract::all_fact_kinds(), true ) && self::valid_fingerprint( $factors['review_intent_fingerprint'] ?? null ) && self::valid_identifier( $factors['review_actor'] ?? null ) && self::valid_fingerprint( $factors['action_audit_fingerprint'] ?? null ) && self::valid_fingerprint( $factors['policy_fingerprint'] ?? null );
	}
	/**
	 * Validate the supplied value against the contract rule.
	 *
	 * @param mixed $factors Candidate confirmation-factor values.
	 */
	private static function valid_confirmation_factors( $factors ): bool {
		return is_array( $factors ) && array_keys( $factors ) === self::confirmation_factor_keys() && self::valid_case_ref( $factors['case_ref'] ?? null ) && self::valid_fingerprint( $factors['evidence_fingerprint'] ?? null ) && in_array( $factors['fact_kind'] ?? null, Free_Library_Source_Retention_Journal_Contract::all_fact_kinds(), true ) && self::valid_fingerprint( $factors['review_intent_fingerprint'] ?? null ) && self::valid_identifier( $factors['review_actor'] ?? null ) && self::valid_fingerprint( $factors['action_audit_fingerprint'] ?? null ) && self::valid_fingerprint( $factors['policy_fingerprint'] ?? null ) && self::valid_fingerprint( $factors['confirmation_fingerprint'] ?? null );
	}
	/**
	 * Validate the supplied value against the contract rule.
	 *
	 * @param mixed $value Candidate case-reference value.
	 */
	private static function valid_case_ref( $value ): bool {
		return Free_Library_Source_Retention_Journal_Contract::valid_case_ref( $value );
	}
	/**
	 * Validate the supplied value against the contract rule.
	 *
	 * @param mixed $value Candidate timestamp value.
	 */
	private static function valid_timestamp( $value ): bool {
		if ( ! is_string( $value ) || 1 !== preg_match( '/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D', $value ) ) {
			return false;
		}
		try {
			$date = DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $value, new DateTimeZone( 'UTC' ) );
		} catch ( Throwable $exception ) {
			return false;
		}
		$errors = DateTimeImmutable::getLastErrors();
		return false !== $date && ( false === $errors || ( 0 === $errors['warning_count'] && 0 === $errors['error_count'] ) ) && $date->format( 'Y-m-d H:i:s' ) === $value;
	}
	/**
	 * Validate the supplied value against the contract rule.
	 *
	 * @param mixed             $reason Reason envelope to check.
	 * @param array<int,string> $codes Allowed reason codes.
	 */
	private static function valid_reason( $reason, array $codes ): bool {
		return is_array( $reason ) && array_keys( $reason ) === array( 'code' ) && in_array( $reason['code'] ?? null, $codes, true );
	}

	/**
	 * Hash selected ordered fields within a domain.
	 *
	 * @param string              $domain Hash domain separator.
	 * @param array<string,mixed> $value Values from which fields are selected.
	 * @param array<int,string>   $keys Ordered field names included in the hash.
	 */
	private static function canonical_hash( string $domain, array $value, array $keys ): ?string {
		$material = array( 'domain' => $domain );
		foreach ( $keys as $key ) {
			if ( 'factors' === $key ) {
				$factors = $value['factors'];
				if ( self::POLICY_DOMAIN === $domain ) {
					$factors['policy_fingerprint'] = null;
				} elseif ( self::CONFIRMATION_DOMAIN === $domain ) {
					$factors['confirmation_fingerprint'] = null;
				}
				$material[ $key ] = $factors;
			} elseif ( array_key_exists( $key, $value ) ) {
				$material[ $key ] = $value[ $key ];
			}
		}
		$encoded = Free_Library_Source_Canonical_JSON::encode( $material );
		return 'accepted' === ( $encoded['state'] ?? null ) && self::valid_fingerprint( $encoded['fingerprint'] ?? null ) ? $encoded['fingerprint'] : null;
	}

	/**
	 * Check whether a failure state and reason form an allowed pair.
	 *
	 * @param mixed $state Result state to check.
	 * @param mixed $reason Failure reason to check.
	 */
	private static function failure_compatible( $state, $reason ): bool {
		return ( 'failed' === $state && in_array( $reason, array( 'invalid_request', 'not_found', 'forbidden' ), true ) ) || ( 'conflict' === $state && 'conflict' === $reason ) || ( 'unavailable' === $state && in_array( $reason, array( 'not_ready', 'transient_failure', 'rollback_unconfirmed' ), true ) );
	}
}

<?php
/**
 * Pure schema-v1 contract for detached local source-retention stat authority.
 *
 * This declaration is a trusted in-process hand-off only.  It does not query
 * the database, resolve a registry entry, inspect a source, or persist a fact.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Source_Retention_Journal_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-source-retention-journal-contract.php';
}
if ( ! class_exists( 'Free_Library_Direct_Source_Admission_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-direct-source-admission-contract.php';
}
if ( ! class_exists( 'Free_Library_Direct_Source_Delivery_Proof_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-direct-source-delivery-proof-contract.php';
}
if ( ! class_exists( 'Free_Library_Local_Mount_Allowlist', false ) ) {
	require_once __DIR__ . '/class-free-library-local-mount-allowlist.php';
}
if ( ! class_exists( 'Free_Library_Source_Canonical_JSON', false ) ) {
	require_once __DIR__ . '/class-free-library-source-canonical-json.php';
}

/**
 * Define the local-stat authority and receipt schemas.
 */
final class Free_Library_Source_Retention_Local_Stat_Contract {
	const SCHEMA_VERSION   = 1;
	const AUTHORITY_DOMAIN = 'free-library/source-retention-local-stat-authority/v1';
	const RECEIPT_DOMAIN   = 'free-library/source-retention-local-stat-receipt/v1';
	const SOURCE_TYPE      = 'local_mount';
	const MAX_IDENTIFIER   = 9007199254740991;

	/**
	 * Return the ordered keys for the contract shape.
	 *
	 * @return array<int,string>
	 */
	public static function authority_keys(): array {
		return array(
			'schema_version',
			'binding_ref',
			'source_uuid',
			'source_type',
			'source_configuration_generation',
			'source_object_id',
			'source_object_observation_revision',
			'locator_ref',
			'locator_fingerprint',
			'expected_size_bytes',
			'expected_etag_fingerprint',
			'admission_fingerprint',
			'authority_fingerprint',
		);
	}

	/**
	 * Return the ordered keys for the contract shape.
	 *
	 * @return array<int,string>
	 */
	public static function authority_material_keys(): array {
		$keys = self::authority_keys();
		array_pop( $keys );
		return $keys;
	}

	/**
	 * Return the ordered keys for the contract shape.
	 *
	 * @return array<int,string>
	 */
	public static function receipt_material_keys(): array {
		return array(
			'schema_version',
			'binding_ref',
			'authority_fingerprint',
			'source_uuid',
			'source_type',
			'source_configuration_generation',
			'source_object_id',
			'source_object_observation_revision',
			'admission_fingerprint',
			'stat_outcome',
			'observed_size_bytes',
			'observed_etag_fingerprint',
		);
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
		return array( 'schema_version', 'state', 'authority', 'fact', 'reason_code' );
	}

	/**
	 * Describe the exact local-stat authority, receipt, and result shapes.
	 *
	 * @return array<string,mixed>
	 */
	public static function schema(): array {
		return array(
			'schema_version'     => self::SCHEMA_VERSION,
			'contract_domains'   => array(
				'authority' => self::AUTHORITY_DOMAIN,
				'receipt'   => self::RECEIPT_DOMAIN,
			),
			'request'            => array(
				'exact_keys'     => Free_Library_Source_Retention_Journal_Contract::request_keys(),
				'contract'       => 'source_retention_journal_request_v1',
				'unknown_fields' => 'forbidden',
			),
			'authority'          => array(
				'exact_keys'        => self::authority_keys(),
				'material_keys'     => self::authority_material_keys(),
				'source_type'       => self::SOURCE_TYPE,
				'locator_allowed'   => true,
				'provider_response' => false,
				'unknown_fields'    => 'forbidden',
			),
			'result'             => array(
				'exact_keys'        => self::authority_result_keys(),
				'success_states'    => array( 'ok' ),
				'failure_states'    => array( 'failed', 'conflict', 'unavailable' ),
				'database_fact_arm' => 'fact_is_accepted_standard_journal_result',
			),
			'receipt'            => array(
				'exact_keys'     => self::receipt_keys(),
				'material_keys'  => self::receipt_material_keys(),
				'outcomes'       => array( 'not_found', 'unavailable', 'observed' ),
				'path_free'      => true,
				'locator'        => 'forbidden',
				'unknown_fields' => 'forbidden',
			),
			'fingerprints'       => array(
				'authority_domain' => self::AUTHORITY_DOMAIN,
				'receipt_domain'   => self::RECEIPT_DOMAIN,
				'algorithm'        => 'sha256_canonical_json',
				'caller_output'    => 'trusted_in_process_only',
			),
			'composition'        => array(
				'one_stat'  => true,
				'zero_open' => true,
				'zero_read' => true,
			),
			'runtime'            => array(
				'posture'              => 'require_only',
				'transport_free'       => true,
				'provider_io'          => false,
				'filesystem_io'        => false,
				'persistence'          => false,
				'policy_authority'     => false,
				'execution'            => false,
				'runtime_construction' => false,
			),
			'authority_boundary' => array(
				'open'         => false,
				'read'         => false,
				'review_write' => false,
				'quarantine'   => false,
				'delete'       => false,
				'detach'       => false,
			),
		);
	}

	/**
	 * Validate the supplied contract envelope.
	 *
	 * @param array<string,mixed> $request Source-retention journal request fields to validate.
	 * @return array<string,mixed>|null
	 */
	public static function validate_request( array $request ): ?array {
		return Free_Library_Source_Retention_Journal_Contract::validate_request( $request );
	}

	/**
	 * Validate the supplied contract envelope.
	 *
	 * @param array<string,mixed> $authority Local-stat authority fields to validate.
	 * @return array<string,mixed>|null
	 */
	public static function validate_authority( array $authority ): ?array {
		if ( array_keys( $authority ) !== self::authority_material_keys()
			|| self::SCHEMA_VERSION !== ( $authority['schema_version'] ?? null )
			|| ! is_array( $authority['binding_ref'] ?? null )
		) {
			return null;
		}

		$binding_ref = Free_Library_Catalogue_Asset_Binding_Contract::validate_binding_ref( $authority['binding_ref'] );
		if ( null === $binding_ref
			|| ! self::valid_uuid( $authority['source_uuid'] ?? null )
			|| self::SOURCE_TYPE !== ( $authority['source_type'] ?? null )
			|| ! self::valid_positive_int( $authority['source_configuration_generation'] ?? null )
			|| ! self::valid_uuid( $authority['source_object_id'] ?? null )
			|| ! self::valid_positive_int( $authority['source_object_observation_revision'] ?? null )
			|| ! self::valid_locator( $authority['locator_ref'] ?? null )
			|| ! self::valid_fingerprint( $authority['locator_fingerprint'] ?? null )
			|| ! hash_equals( hash( 'sha256', $authority['locator_ref'] ), $authority['locator_fingerprint'] )
			|| ! self::valid_size_bytes( $authority['expected_size_bytes'] ?? null )
			|| ! self::valid_fingerprint( $authority['expected_etag_fingerprint'] ?? null )
			|| ! self::valid_fingerprint( $authority['admission_fingerprint'] ?? null )
		) {
			return null;
		}
		return array(
			'schema_version'                     => self::SCHEMA_VERSION,
			'binding_ref'                        => $binding_ref,
			'source_uuid'                        => $authority['source_uuid'],
			'source_type'                        => self::SOURCE_TYPE,
			'source_configuration_generation'    => $authority['source_configuration_generation'],
			'source_object_id'                   => $authority['source_object_id'],
			'source_object_observation_revision' => $authority['source_object_observation_revision'],
			'locator_ref'                        => $authority['locator_ref'],
			'locator_fingerprint'                => $authority['locator_fingerprint'],
			'expected_size_bytes'                => $authority['expected_size_bytes'],
			'expected_etag_fingerprint'          => $authority['expected_etag_fingerprint'],
			'admission_fingerprint'              => $authority['admission_fingerprint'],
		);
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
		$fingerprint = self::authority_fingerprint( $validated );
		if ( null === $fingerprint ) {
			return null;
		}
		$validated['authority_fingerprint'] = $fingerprint;
		return $validated;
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
		if ( null === $validated || null === $expected || ! hash_equals( $expected, $authority['authority_fingerprint'] ) ) {
			return null;
		}
		$validated['authority_fingerprint'] = $authority['authority_fingerprint'];
		return $validated;
	}

	/**
	 * Return the fingerprint for valid contract material.
	 *
	 * @param array<string,mixed> $authority Authority fields to fingerprint.
	 * @return string|null
	 */
	public static function authority_fingerprint( array $authority ): ?string {
		$validated = self::validate_authority( $authority );
		if ( null === $validated ) {
			return null;
		}
		return self::canonical_hash( self::AUTHORITY_DOMAIN, $validated, self::authority_material_keys() );
	}

	/**
	 * Validate the supplied value against the contract rule.
	 *
	 * @param array<string,mixed> $result Authority result fields to check.
	 */
	public static function valid_result( array $result ): bool {
		if ( array_keys( $result ) !== self::authority_result_keys()
			|| self::SCHEMA_VERSION !== ( $result['schema_version'] ?? null )
			|| ! in_array( $result['state'] ?? null, array( 'ok', 'failed', 'conflict', 'unavailable' ), true ) ) {
			return false;
		}
		if ( 'ok' !== $result['state'] ) {
			return null === ( $result['authority'] ?? null )
				&& null === ( $result['fact'] ?? null )
				&& self::failure_compatible( $result['state'], $result['reason_code'] ?? null );
		}
		if ( 'accepted' !== ( $result['reason_code'] ?? null ) ) {
			return false;
		}
		if ( null !== ( $result['authority'] ?? null ) ) {
			return is_array( $result['authority'] )
				&& null !== self::validate_complete_authority( $result['authority'] )
				&& null === ( $result['fact'] ?? null );
		}
		$fact = $result['fact'] ?? null;
		return is_array( $fact )
			&& Free_Library_Source_Retention_Journal_Contract::valid_result( $fact )
			&& 'ok' === $fact['state']
			&& 'accepted' === $fact['reason_code']
			&& is_array( $fact['case'] ?? null )
			&& in_array( $fact['case']['fact_kind'] ?? null, Free_Library_Source_Retention_Journal_Contract::DATABASE_FACT_KINDS, true );
	}

	/**
	 * Validate the supplied contract envelope.
	 *
	 * @param array<string,mixed> $receipt Local-stat receipt fields to validate.
	 * @return array<string,mixed>|null
	 */
	public static function validate_receipt( array $receipt ): ?array {
		if ( array_keys( $receipt ) !== self::receipt_material_keys()
			|| self::SCHEMA_VERSION !== ( $receipt['schema_version'] ?? null )
			|| ! is_array( $receipt['binding_ref'] ?? null )
		) {
			return null;
		}

		$binding_ref = Free_Library_Catalogue_Asset_Binding_Contract::validate_binding_ref( $receipt['binding_ref'] );
		if ( null === $binding_ref
			|| ! self::valid_fingerprint( $receipt['authority_fingerprint'] ?? null )
			|| ! self::valid_uuid( $receipt['source_uuid'] ?? null )
			|| self::SOURCE_TYPE !== ( $receipt['source_type'] ?? null )
			|| ! self::valid_positive_int( $receipt['source_configuration_generation'] ?? null )
			|| ! self::valid_uuid( $receipt['source_object_id'] ?? null )
			|| ! self::valid_positive_int( $receipt['source_object_observation_revision'] ?? null )
			|| ! self::valid_fingerprint( $receipt['admission_fingerprint'] ?? null )
			|| ! in_array( $receipt['stat_outcome'] ?? null, array( 'not_found', 'unavailable', 'observed' ), true )
		) {
			return null;
		}
		$outcome = $receipt['stat_outcome'];
		if ( 'observed' === $outcome ) {
			if ( ! self::valid_size_bytes( $receipt['observed_size_bytes'] ?? null ) || ! self::valid_fingerprint( $receipt['observed_etag_fingerprint'] ?? null ) ) {
				return null;
			}
		} elseif ( null !== ( $receipt['observed_size_bytes'] ?? null ) || null !== ( $receipt['observed_etag_fingerprint'] ?? null ) ) {
			return null;
		}
		return array(
			'schema_version'                     => self::SCHEMA_VERSION,
			'binding_ref'                        => $binding_ref,
			'authority_fingerprint'              => $receipt['authority_fingerprint'],
			'source_uuid'                        => $receipt['source_uuid'],
			'source_type'                        => self::SOURCE_TYPE,
			'source_configuration_generation'    => $receipt['source_configuration_generation'],
			'source_object_id'                   => $receipt['source_object_id'],
			'source_object_observation_revision' => $receipt['source_object_observation_revision'],
			'admission_fingerprint'              => $receipt['admission_fingerprint'],
			'stat_outcome'                       => $outcome,
			'observed_size_bytes'                => $receipt['observed_size_bytes'],
			'observed_etag_fingerprint'          => $receipt['observed_etag_fingerprint'],
		);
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
		$fingerprint = self::receipt_fingerprint( $validated );
		if ( null === $fingerprint ) {
			return null;
		}
		$validated['receipt_fingerprint'] = $fingerprint;
		return $validated;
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
		if ( null === $validated || null === $expected || ! hash_equals( $expected, $receipt['receipt_fingerprint'] ) ) {
			return null;
		}
		$validated['receipt_fingerprint'] = $receipt['receipt_fingerprint'];
		return $validated;
	}

	/**
	 * Return the fingerprint for valid contract material.
	 *
	 * @param array<string,mixed> $receipt Receipt fields to fingerprint.
	 * @return string|null
	 */
	public static function receipt_fingerprint( array $receipt ): ?string {
		$validated = self::validate_receipt( $receipt );
		if ( null === $validated ) {
			return null;
		}
		return self::canonical_hash( self::RECEIPT_DOMAIN, $validated, self::receipt_material_keys() );
	}

	/**
	 * Recreate the private source-object reference from a complete authority.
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
	 * @param mixed $value Candidate value to validate.
	 */
	public static function valid_uuid( $value ): bool {
		return Free_Library_Direct_Source_Admission_Contract::valid_uuid( $value );
	}

	/**
	 * Validate the supplied value against the contract rule.
	 *
	 * @param mixed $value Candidate value to validate.
	 */
	public static function valid_positive_int( $value ): bool {
		return Free_Library_Direct_Source_Admission_Contract::valid_positive_int( $value );
	}

	/**
	 * Validate the supplied value against the contract rule.
	 *
	 * @param mixed $value Candidate value to validate.
	 */
	public static function valid_size_bytes( $value ): bool {
		return is_int( $value ) && 0 <= $value && $value <= self::MAX_IDENTIFIER;
	}

	/**
	 * Validate the supplied value against the contract rule.
	 *
	 * @param mixed $value Candidate value to validate.
	 */
	public static function valid_locator( $value ): bool {
		return Free_Library_Local_Mount_Allowlist::valid_locator( $value );
	}

	/**
	 * Validate the supplied value against the contract rule.
	 *
	 * @param mixed $value Candidate value to validate.
	 */
	public static function valid_fingerprint( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $value );
	}

	/**
	 * Check whether a failure state and reason form an allowed pair.
	 *
	 * @param mixed $state Result state to check.
	 * @param mixed $reason Failure reason to check.
	 */
	private static function failure_compatible( $state, $reason ): bool {
		return ( 'failed' === $state && in_array( $reason, array( 'invalid_request', 'not_found' ), true ) )
			|| ( 'conflict' === $state && 'conflict' === $reason )
			|| ( 'unavailable' === $state && in_array( $reason, array( 'not_ready', 'transient_failure', 'rollback_unconfirmed' ), true ) );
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
			$material[ $key ] = $value[ $key ];
		}
		$encoded = Free_Library_Source_Canonical_JSON::encode( $material );
		return 'accepted' === ( $encoded['state'] ?? null ) && self::valid_fingerprint( $encoded['fingerprint'] ?? null ) ? $encoded['fingerprint'] : null;
	}
}

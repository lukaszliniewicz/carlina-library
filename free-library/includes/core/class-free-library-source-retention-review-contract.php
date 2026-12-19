<?php
/**
 * Pure schema-v1 contract for source-loss evidence and retention review intent.
 *
 * This declaration deliberately separates trusted source-loss facts from a
 * human-reviewed, non-destructive retention disposition.  It performs no
 * source/provider probing, persistence, policy evaluation, or execution.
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

/**
 * Defines the source-retention evidence and reviewed-intent contracts.
 */
final class Free_Library_Source_Retention_Review_Contract {
	const SCHEMA_VERSION        = 1;
	const SOURCE_SCHEMA_VERSION = 9;
	const EVIDENCE_DOMAIN       = 'free-library/source-retention-evidence/v1';
	const REVIEW_INTENT_DOMAIN  = 'free-library/source-retention-review-intent/v1';

	/**
	 * Supported source-loss evidence fact kinds.
	 *
	 * @var array<int,string>
	 */
	const FACT_KINDS = array(
		'source_disabled',
		'source_registration_absent',
		'stale_generation',
		'connector_unavailable',
		'object_not_found',
		'observation_conflict',
		'scan_omission_review_only',
	);

	/**
	 * Supported reviewed retention dispositions.
	 *
	 * @var array<int,string>
	 */
	const DISPOSITIONS = array( 'retain', 'acknowledge_unavailable', 'quarantine_binding' );

	/**
	 * Return the exact keys for source-loss evidence documents.
	 *
	 * @return array<int,string>
	 */
	public static function evidence_keys(): array {
		return array(
			'schema_version',
			'binding_ref',
			'source_configuration_generation',
			'source_object_observation_revision',
			'fact_kind',
		);
	}

	/**
	 * Return the exact keys for reviewed retention-intent documents.
	 *
	 * @return array<int,string>
	 */
	public static function review_intent_keys(): array {
		return array(
			'schema_version',
			'binding_ref',
			'evidence_fingerprint',
			'disposition',
			'actor',
		);
	}

	/**
	 * Return the declared source-retention contract schema.
	 *
	 * @return array<string,mixed>
	 */
	public static function schema(): array {
		return array(
			'schema_version'        => self::SCHEMA_VERSION,
			'source_schema_version' => self::SOURCE_SCHEMA_VERSION,
			'evidence'              => array(
				'exact_keys'         => self::evidence_keys(),
				'fact_kinds'         => self::FACT_KINDS,
				'unknown_fields'     => 'forbidden',
				'caller_fingerprint' => 'forbidden',
			),
			'review_intent'         => array(
				'exact_keys'         => self::review_intent_keys(),
				'dispositions'       => self::DISPOSITIONS,
				'unknown_fields'     => 'forbidden',
				'caller_fingerprint' => 'forbidden',
			),
			'retention'             => array(
				'default'          => 'retain',
				'object_not_found' => 'authoritative_absence_evidence_only_never_deletion_permission',
				'other_fact_kinds' => 'non_authoritative_for_object_absence',
				'scan_omission'    => 'review_only',
				'dispositions'     => 'reviewed_intent_only',
			),
			'fingerprint'           => array(
				'evidence_domain'      => self::EVIDENCE_DOMAIN,
				'review_intent_domain' => self::REVIEW_INTENT_DOMAIN,
				'algorithm'            => 'sha256_canonical_json',
				'caller_output'        => 'forbidden',
			),
			'runtime'               => array(
				'posture'              => 'require_only',
				'transport_free'       => true,
				'path_free'            => true,
				'io'                   => false,
				'state'                => false,
				'persistence'          => false,
				'policy_permission'    => false,
				'confirmation'         => false,
				'execution'            => false,
				'runtime_construction' => false,
			),
			'authority'             => array(
				'delete'           => false,
				'detach'           => false,
				'trash'            => false,
				'blob_cleanup'     => false,
				'provider'         => false,
				'source'           => false,
				'catalogue'        => false,
				'binding'          => false,
				'item'             => false,
				'version'          => false,
				'job'              => false,
				'route'            => false,
				'browser'          => false,
				'mcp'              => false,
				'runtime_mutation' => false,
			),
		);
	}

	/**
	 * Validate one exact trusted source-loss evidence document.
	 *
	 * @param array<string,mixed> $evidence Source-loss evidence input to validate.
	 * @return array<string,mixed>|null
	 */
	public static function validate_evidence( array $evidence ): ?array {
		$keys        = self::evidence_keys();
		$binding_ref = $evidence['binding_ref'] ?? null;
		if ( array_keys( $evidence ) !== $keys
			|| self::SCHEMA_VERSION !== ( $evidence['schema_version'] ?? null )
			|| ! is_array( $binding_ref )
		) {
			return null;
		}

		$binding_ref = Free_Library_Catalogue_Asset_Binding_Contract::validate_binding_ref( $binding_ref );
		if ( null === $binding_ref
			|| ! self::valid_positive_int( $evidence['source_configuration_generation'] ?? null )
			|| ! self::valid_positive_int( $evidence['source_object_observation_revision'] ?? null )
			|| ! is_string( $evidence['fact_kind'] ?? null )
			|| ! in_array( $evidence['fact_kind'], self::FACT_KINDS, true )
		) {
			return null;
		}

		return array(
			'schema_version'                     => self::SCHEMA_VERSION,
			'binding_ref'                        => $binding_ref,
			'source_configuration_generation'    => $evidence['source_configuration_generation'],
			'source_object_observation_revision' => $evidence['source_object_observation_revision'],
			'fact_kind'                          => $evidence['fact_kind'],
		);
	}

	/**
	 * Compute the server-derived fingerprint for trusted evidence.
	 *
	 * The domain is added only to the internal canonical material.  A caller
	 * cannot provide or replace the resulting fingerprint.
	 *
	 * @param array<string,mixed> $evidence Source-loss evidence input to fingerprint.
	 */
	public static function evidence_fingerprint( array $evidence ): ?string {
		$validated = self::validate_evidence( $evidence );
		if ( null === $validated ) {
			return null;
		}

		$material = array( 'domain' => self::EVIDENCE_DOMAIN );
		foreach ( self::evidence_keys() as $key ) {
			$material[ $key ] = $validated[ $key ];
		}

		return self::canonical_hash( $material );
	}

	/**
	 * Validate one exact reviewed retention-intent document.
	 *
	 * @param array<string,mixed> $intent Reviewed retention-intent input to validate.
	 * @return array<string,mixed>|null
	 */
	public static function validate_review_intent( array $intent ): ?array {
		$keys        = self::review_intent_keys();
		$binding_ref = $intent['binding_ref'] ?? null;
		if ( array_keys( $intent ) !== $keys
			|| self::SCHEMA_VERSION !== ( $intent['schema_version'] ?? null )
			|| ! is_array( $binding_ref )
		) {
			return null;
		}

		$binding_ref = Free_Library_Catalogue_Asset_Binding_Contract::validate_binding_ref( $binding_ref );
		if ( null === $binding_ref
			|| ! Free_Library_Catalogue_Asset_Binding_Contract::valid_fingerprint( $intent['evidence_fingerprint'] ?? null )
			|| ! is_string( $intent['disposition'] ?? null )
			|| ! in_array( $intent['disposition'], self::DISPOSITIONS, true )
			|| ! self::valid_positive_int( $intent['actor'] ?? null )
		) {
			return null;
		}

		return array(
			'schema_version'       => self::SCHEMA_VERSION,
			'binding_ref'          => $binding_ref,
			'evidence_fingerprint' => $intent['evidence_fingerprint'],
			'disposition'          => $intent['disposition'],
			'actor'                => $intent['actor'],
		);
	}

	/**
	 * Compute the server-derived fingerprint for reviewed retention intent.
	 *
	 * @param array<string,mixed> $intent Reviewed retention-intent input to fingerprint.
	 */
	public static function review_intent_fingerprint( array $intent ): ?string {
		$validated = self::validate_review_intent( $intent );
		if ( null === $validated ) {
			return null;
		}

		$material = array( 'domain' => self::REVIEW_INTENT_DOMAIN );
		foreach ( self::review_intent_keys() as $key ) {
			$material[ $key ] = $validated[ $key ];
		}

		return self::canonical_hash( $material );
	}

	/**
	 * Check whether a value is a positive integer.
	 *
	 * @param mixed $value Value to check.
	 */
	private static function valid_positive_int( $value ): bool {
		return Free_Library_Catalogue_Asset_Binding_Contract::valid_positive_int( $value );
	}

	/**
	 * Fingerprint material with the canonical JSON contract.
	 *
	 * @param array<string,mixed> $material Material to encode and fingerprint.
	 */
	private static function canonical_hash( array $material ): ?string {
		$encoded = Free_Library_Source_Canonical_JSON::encode( $material );
		return 'accepted' === ( $encoded['state'] ?? null ) && Free_Library_Catalogue_Asset_Binding_Contract::valid_fingerprint( $encoded['fingerprint'] ?? null )
			? $encoded['fingerprint']
			: null;
	}
}

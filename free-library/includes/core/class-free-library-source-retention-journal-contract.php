<?php
/**
 * Pure schema-v1 contract for the trusted source-retention fact/review journal.
 *
 * The contract owns only the narrow database-journal request and its redacted
 * result.  It does not resolve a source, inspect a provider, query WordPress,
 * or persist anything.  The stateful journal is responsible for deriving the
 * fact or persisting a reviewed intent after its complete database proof.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Source_Retention_Review_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-source-retention-review-contract.php';
}

/**
 * Defines the source-retention journal request, result, and descriptor contracts.
 */
final class Free_Library_Source_Retention_Journal_Contract {
	const SCHEMA_VERSION        = 1;
	const SOURCE_SCHEMA_VERSION = 10;
	const CASE_REF_PREFIX       = 'source_retention_case_v1_';
	const CASE_DOMAIN           = 'free-library/source-retention-case/v1';
	const REVISION              = 1;

	/**
	 * Allowed journal result states.
	 *
	 * @var array<int,string>
	 */
	const STATES = array( 'ok', 'failed', 'conflict', 'unavailable' );

	/**
	 * Allowed source-retention journal reason codes.
	 *
	 * @var array<int,string>
	 */
	const REASONS = array( 'accepted', 'no_fact', 'invalid_request', 'not_ready', 'not_found', 'conflict', 'transient_failure', 'rollback_unconfirmed' );

	/**
	 * Allowed review-journal reason codes.
	 *
	 * @var array<int,string>
	 */
	const REVIEW_REASONS = array( 'accepted', 'invalid_request', 'not_ready', 'not_found', 'conflict', 'transient_failure', 'rollback_unconfirmed' );

	/**
	 * Fact kinds derived from database evidence.
	 *
	 * @var array<int,string>
	 */
	const DATABASE_FACT_KINDS = array(
		'source_disabled',
		'source_registration_absent',
		'stale_generation',
		'connector_unavailable',
		'observation_conflict',
	);

	/**
	 * Fact kinds derived from provider observations.
	 *
	 * @var array<int,string>
	 */
	const PROVIDER_FACT_KINDS = array( 'object_not_found' );

	/**
	 * Return all database and provider fact kinds.
	 *
	 * @return array<int,string>
	 */
	public static function all_fact_kinds(): array {
		return array_merge( self::DATABASE_FACT_KINDS, self::PROVIDER_FACT_KINDS );
	}

	/**
	 * Return the declared source-retention journal schema.
	 *
	 * @return array<string,mixed>
	 */
	public static function schema(): array {
		return array(
			'schema_version'        => self::SCHEMA_VERSION,
			'source_schema_version' => self::SOURCE_SCHEMA_VERSION,
			'request'               => array(
				'exact_keys'  => self::request_keys(),
				'binding_ref' => 'catalogue_asset_binding_ref',
			),
			'case_reference'        => array(
				'prefix' => self::CASE_REF_PREFIX,
				'uuid'   => 'lowercase_rfc4122_v4',
			),
			'lifecycle'             => array(
				'states'                     => array( 'open' ),
				'revision'                   => self::REVISION,
				'reserved_quarantine_fields' => 'exact_null_for_open_revision_1',
			),
			'database_fact_kinds'   => self::DATABASE_FACT_KINDS,
			'provider_fact_kinds'   => self::PROVIDER_FACT_KINDS,
			'fact_kinds'            => self::all_fact_kinds(),
			'result'                => array(
				'exact_keys'     => self::result_keys(),
				'success_states' => array( 'ok' ),
				'failure_states' => array( 'failed', 'conflict', 'unavailable' ),
				'no_fact'        => 'ok_with_null_case_and_reason_no_fact',
				'redacted'       => true,
			),
			'descriptor'            => array(
				'exact_keys' => self::descriptor_keys(),
				'redacted'   => true,
			),
			'review_result'         => array(
				'exact_keys'      => self::review_result_keys(),
				'success_states'  => array( 'ok' ),
				'failure_states'  => array( 'failed', 'conflict', 'unavailable' ),
				'failure_reasons' => array(
					'failed'      => array( 'invalid_request', 'not_found' ),
					'conflict'    => array( 'conflict' ),
					'unavailable' => array( 'not_ready', 'transient_failure', 'rollback_unconfirmed' ),
				),
				'redacted'        => true,
			),
			'review_descriptor'     => array(
				'exact_keys' => self::review_descriptor_keys(),
				'redacted'   => true,
			),
			'fingerprints'          => array(
				'case_domain'     => self::CASE_DOMAIN,
				'evidence_domain' => Free_Library_Source_Retention_Review_Contract::EVIDENCE_DOMAIN,
				'algorithm'       => 'sha256_canonical_json',
				'caller_output'   => 'evidence_fingerprint_only',
			),
			'runtime'               => array(
				'posture'          => 'require_only',
				'transport_free'   => true,
				'provider_io'      => false,
				'filesystem_io'    => false,
				'policy_authority' => false,
				'execution'        => false,
			),
			'authority'             => array(
				'case_write'       => true,
				'evidence_write'   => true,
				'binding_mutation' => false,
				'source_mutation'  => false,
				'object_mutation'  => false,
				'blob_mutation'    => false,
				'review_write'     => true,
				'quarantine'       => false,
				'delete'           => false,
				'detach'           => false,
			),
		);
	}

	/**
	 * Return the exact journal request keys.
	 *
	 * @return array<int,string>
	 */
	public static function request_keys(): array {
		return array( 'schema_version', 'binding_ref' );
	}

	/**
	 * Return the exact case descriptor keys.
	 *
	 * @return array<int,string>
	 */
	public static function descriptor_keys(): array {
		return array( 'case_ref', 'revision', 'lifecycle_state', 'fact_kind', 'evidence_fingerprint' );
	}

	/**
	 * Return the exact review descriptor keys.
	 *
	 * @return array<int,string>
	 */
	public static function review_descriptor_keys(): array {
		return array( 'case_ref', 'revision', 'lifecycle_state', 'evidence_fingerprint', 'disposition', 'review_intent_fingerprint' );
	}

	/**
	 * Return the exact journal result keys.
	 *
	 * @return array<int,string>
	 */
	public static function result_keys(): array {
		return array( 'schema_version', 'state', 'case', 'reason_code' );
	}

	/**
	 * Return the exact review result keys.
	 *
	 * @return array<int,string>
	 */
	public static function review_result_keys(): array {
		return array( 'schema_version', 'state', 'review', 'reason_code' );
	}

	/**
	 * Validate the only public database-journal request.
	 *
	 * @param array<string,mixed> $request Journal request data to validate.
	 * @return array<string,mixed>|null
	 */
	public static function validate_request( array $request ): ?array {
		$binding_ref = $request['binding_ref'] ?? null;
		$validated   = is_array( $binding_ref ) ? Free_Library_Catalogue_Asset_Binding_Contract::validate_binding_ref( $binding_ref ) : null;
		return array_keys( $request ) === self::request_keys()
			&& self::SCHEMA_VERSION === ( $request['schema_version'] ?? null )
			&& null !== $validated
			? array(
				'schema_version' => self::SCHEMA_VERSION,
				'binding_ref'    => $validated,
			)
			: null;
	}

	/**
	 * Build a case reference from a valid UUID.
	 *
	 * @param mixed $uuid UUID value to validate and prefix.
	 */
	public static function case_ref_from_uuid( $uuid ): ?string {
		return self::valid_uuid( $uuid ) ? self::CASE_REF_PREFIX . $uuid : null;
	}

	/**
	 * Extract a UUID from a valid case reference.
	 *
	 * @param mixed $ref Case-reference value to parse.
	 */
	public static function uuid_from_case_ref( $ref ): ?string {
		if ( ! is_string( $ref ) || strlen( $ref ) !== strlen( self::CASE_REF_PREFIX ) + 36 || 0 !== strpos( $ref, self::CASE_REF_PREFIX ) ) {
			return null;
		}
		$uuid = substr( $ref, strlen( self::CASE_REF_PREFIX ) );
		return self::case_ref_from_uuid( $uuid ) === $ref ? $uuid : null;
	}

	/**
	 * Check whether a value is a valid case reference.
	 *
	 * @param mixed $value Value to check.
	 */
	public static function valid_case_ref( $value ): bool {
		return null !== self::uuid_from_case_ref( $value );
	}

	/**
	 * Check whether a value is a valid UUID.
	 *
	 * @param mixed $uuid Value to check.
	 */
	public static function valid_uuid( $uuid ): bool {
		return is_string( $uuid )
			&& strtolower( $uuid ) === $uuid
			&& 1 === preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $uuid );
	}

	/**
	 * Check an entity UUID through the catalogue binding contract.
	 *
	 * @param mixed $uuid UUID value to check.
	 */
	public static function valid_entity_uuid( $uuid ): bool {
		return Free_Library_Catalogue_Asset_Binding_Contract::valid_uuid( $uuid );
	}

	/**
	 * Check a fingerprint through the catalogue binding contract.
	 *
	 * @param mixed $value Fingerprint value to check.
	 */
	public static function valid_fingerprint( $value ): bool {
		return Free_Library_Catalogue_Asset_Binding_Contract::valid_fingerprint( $value );
	}

	/**
	 * Validate a journal result against its declared contract.
	 *
	 * @param array<string,mixed> $result Journal result data to validate.
	 */
	public static function valid_result( array $result ): bool {
		if ( array_keys( $result ) !== self::result_keys()
			|| self::SCHEMA_VERSION !== ( $result['schema_version'] ?? null )
			|| ! in_array( $result['state'] ?? null, self::STATES, true )
			|| ! in_array( $result['reason_code'] ?? null, self::REASONS, true ) ) {
			return false;
		}

		if ( 'failed' === $result['state'] ) {
			return null === ( $result['case'] ?? null ) && in_array( $result['reason_code'], array( 'invalid_request', 'not_found' ), true );
		}
		if ( 'conflict' === $result['state'] ) {
			return null === ( $result['case'] ?? null ) && 'conflict' === $result['reason_code'];
		}
		if ( 'unavailable' === $result['state'] ) {
			return null === ( $result['case'] ?? null ) && in_array( $result['reason_code'], array( 'not_ready', 'transient_failure', 'rollback_unconfirmed' ), true );
		}
		if ( 'no_fact' === $result['reason_code'] ) {
			return null === ( $result['case'] ?? null );
		}
		return 'accepted' === $result['reason_code'] && self::valid_descriptor( $result['case'] ?? null );
	}

	/**
	 * Check a case descriptor against its declared contract.
	 *
	 * @param mixed $descriptor Descriptor value to check.
	 */
	public static function valid_descriptor( $descriptor ): bool {
		return is_array( $descriptor )
			&& array_keys( $descriptor ) === self::descriptor_keys()
			&& self::valid_case_ref( $descriptor['case_ref'] ?? null )
			&& self::REVISION === ( $descriptor['revision'] ?? null )
			&& 'open' === ( $descriptor['lifecycle_state'] ?? null )
			&& in_array( $descriptor['fact_kind'] ?? null, self::all_fact_kinds(), true )
			&& self::valid_fingerprint( $descriptor['evidence_fingerprint'] ?? null );
	}

	/**
	 * Validate a review result against its declared contract.
	 *
	 * @param array<string,mixed> $result Review result data to validate.
	 */
	public static function valid_review_result( array $result ): bool {
		if ( array_keys( $result ) !== self::review_result_keys()
			|| self::SCHEMA_VERSION !== ( $result['schema_version'] ?? null )
			|| ! in_array( $result['state'] ?? null, self::STATES, true )
			|| ! in_array( $result['reason_code'] ?? null, self::REVIEW_REASONS, true ) ) {
			return false;
		}

		if ( 'failed' === $result['state'] ) {
			return null === ( $result['review'] ?? null ) && in_array( $result['reason_code'], array( 'invalid_request', 'not_found' ), true );
		}
		if ( 'conflict' === $result['state'] ) {
			return null === ( $result['review'] ?? null ) && 'conflict' === $result['reason_code'];
		}
		if ( 'unavailable' === $result['state'] ) {
			return null === ( $result['review'] ?? null ) && in_array( $result['reason_code'], array( 'not_ready', 'transient_failure', 'rollback_unconfirmed' ), true );
		}
		return 'accepted' === $result['reason_code'] && self::valid_review_descriptor( $result['review'] ?? null );
	}

	/**
	 * Check a review descriptor against its declared contract.
	 *
	 * @param mixed $descriptor Descriptor value to check.
	 */
	public static function valid_review_descriptor( $descriptor ): bool {
		return is_array( $descriptor )
			&& array_keys( $descriptor ) === self::review_descriptor_keys()
			&& self::valid_case_ref( $descriptor['case_ref'] ?? null )
			&& self::REVISION === ( $descriptor['revision'] ?? null )
			&& 'open' === ( $descriptor['lifecycle_state'] ?? null )
			&& is_string( $descriptor['disposition'] ?? null )
			&& in_array( $descriptor['disposition'], Free_Library_Source_Retention_Review_Contract::DISPOSITIONS, true )
			&& self::valid_fingerprint( $descriptor['evidence_fingerprint'] ?? null )
			&& self::valid_fingerprint( $descriptor['review_intent_fingerprint'] ?? null );
	}

	/**
	 * Compute the canonical case identity from its complete opening snapshot.
	 * This is server-side replay material and is not a caller result.
	 *
	 * @param array<string,mixed> $material Opening case snapshot material to fingerprint.
	 */
	public static function case_fingerprint( array $material ): ?string {
		$keys = array( 'domain', 'binding_uuid', 'binding_revision', 'binding_fingerprint', 'source_object_uuid', 'source_configuration_generation' );
		if ( array_keys( $material ) !== $keys
			|| self::CASE_DOMAIN !== ( $material['domain'] ?? null )
			|| ! self::valid_entity_uuid( $material['binding_uuid'] ?? null )
			|| ! self::valid_positive_int( $material['binding_revision'] ?? null )
			|| ! self::valid_fingerprint( $material['binding_fingerprint'] ?? null )
			|| ! self::valid_entity_uuid( $material['source_object_uuid'] ?? null )
			|| ! self::valid_positive_int( $material['source_configuration_generation'] ?? null ) ) {
			return null;
		}
		$encoded = Free_Library_Source_Canonical_JSON::encode( $material );
		return 'accepted' === ( $encoded['state'] ?? null ) && self::valid_fingerprint( $encoded['fingerprint'] ?? null ) ? $encoded['fingerprint'] : null;
	}

	/**
	 * Check whether a value is a positive integer.
	 *
	 * @param mixed $value Value to check.
	 */
	public static function valid_positive_int( $value ): bool {
		return Free_Library_Catalogue_Asset_Binding_Contract::valid_positive_int( $value );
	}
}

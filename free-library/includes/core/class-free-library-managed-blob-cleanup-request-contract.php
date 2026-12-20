<?php
/**
 * Pure schema-v1 contract for recording managed-blob cleanup intent.
 *
 * This declaration is deliberately require-only and transport-free.  It
 * validates caller intent and the private, server-derived fingerprints used by
 * the database journal; it never queries WordPress, resolves a store, calls a
 * provider, evaluates policy, or authorizes physical cleanup.
 *
 * @package Free_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Source_Canonical_JSON', false ) ) {
	require_once __DIR__ . '/class-free-library-source-canonical-json.php';
}

/**
 * Declares and validates the cleanup-intent contract without runtime registration.
 */
final class Free_Library_Managed_Blob_Cleanup_Request_Contract {
	const SCHEMA_VERSION         = 1;
	// Stamped into every reference audit: schema 12 left the cleanup-request table unchanged, so stored audits keep
	// replaying under 11. The journal's readiness gate checks the installed schema separately.
	const SOURCE_SCHEMA_VERSION  = 11;
	const AUDIT_CONTRACT_VERSION = 1;
	const REQUEST_INTENT_DOMAIN  = 'free-library/managed-blob-cleanup-request-intent/v1';
	const BLOB_SNAPSHOT_DOMAIN   = 'free-library/managed-blob-cleanup-blob-snapshot/v1';
	const REFERENCE_AUDIT_DOMAIN = 'free-library/managed-blob-cleanup-reference-audit/v1';
	const REQUEST_DOMAIN         = 'free-library/managed-blob-cleanup-request/v1';
	/* Descriptive aliases keep the four namespaces explicit to trusted callers. */
	const CLEANUP_REQUEST_INTENT_DOMAIN  = self::REQUEST_INTENT_DOMAIN;
	const CLEANUP_BLOB_SNAPSHOT_DOMAIN   = self::BLOB_SNAPSHOT_DOMAIN;
	const CLEANUP_REFERENCE_AUDIT_DOMAIN = self::REFERENCE_AUDIT_DOMAIN;
	const DURABLE_REQUEST_DOMAIN         = self::REQUEST_DOMAIN;
	const MAX_IDENTIFIER                 = 9007199254740991;
	const STORE_KIND                     = 'local_private';

	/**
	 * Reference families included in the cleanup audit.
	 *
	 * @var array<int,string>
	 */
	const BLOB_REFERENCE_FAMILIES = array( 'catalogue_asset_bindings', 'source_import_applications', 'durable_jobs:blob_cleanup' );
	/**
	 * Accepted private blob lifecycle states.
	 *
	 * @var array<int,string>
	 */
	const BLOB_LIFECYCLE_STATES = array( 'pending', 'available', 'quarantined' );
	/**
	 * Finite cleanup-request result states.
	 *
	 * @var array<int,string>
	 */
	const RESULT_STATES = array( 'ok', 'retained', 'failed', 'conflict', 'unavailable' );
	/**
	 * Finite cleanup-request result reasons.
	 *
	 * @var array<int,string>
	 */
	const RESULT_REASONS = array( 'accepted', 'invalid_request', 'not_ready', 'not_found', 'referenced', 'in_flight', 'conflict', 'transient_failure' );

	/**
	 * Return the ordered blob-reference keys.
	 *
	 * @return array<int,string>
	 */
	public static function blob_ref_keys(): array {
		return array( 'schema_version', 'blob_id', 'blob_revision' );
	}

	/**
	 * Return the ordered cleanup-request input keys.
	 *
	 * @return array<int,string>
	 */
	public static function request_keys(): array {
		return array( 'schema_version', 'blob_ref', 'actor' );
	}

	/**
	 * Return the ordered private blob-snapshot keys.
	 *
	 * @return array<int,string>
	 */
	public static function blob_snapshot_keys(): array {
		return array( 'schema_version', 'blob_id', 'blob_revision', 'store_kind', 'store_ref', 'store_ref_fingerprint', 'object_ref', 'object_ref_fingerprint', 'integrity_algorithm', 'integrity_fingerprint', 'size_bytes', 'media_type', 'blob_lifecycle_state', 'created_by', 'updated_by', 'created_at', 'updated_at' );
	}

	/**
	 * Return the ordered reference-audit keys.
	 *
	 * @return array<int,string>
	 */
	public static function reference_audit_keys(): array {
		return array( 'schema_version', 'source_schema_version', 'audit_contract_version', 'blob_snapshot_fingerprint', 'reference_families', 'binding_reference_count', 'application_reference_count', 'cleanup_job_reference_count', 'audited_at' );
	}

	/**
	 * Return the ordered durable-request fingerprint keys.
	 *
	 * @return array<int,string>
	 */
	public static function request_fingerprint_keys(): array {
		return array( 'schema_version', 'request_id', 'request_intent_fingerprint', 'blob_snapshot_fingerprint', 'reference_audit_fingerprint', 'blob_id', 'blob_revision', 'store_kind', 'store_ref_fingerprint', 'object_ref_fingerprint', 'integrity_algorithm', 'integrity_fingerprint', 'size_bytes', 'media_type', 'blob_lifecycle_state', 'actor', 'lifecycle_state', 'revision', 'created_at', 'updated_at' );
	}

	/**
	 * Return the ordered cleanup-request descriptor keys.
	 *
	 * @return array<int,string>
	 */
	public static function cleanup_request_keys(): array {
		return array( 'schema_version', 'request_id', 'request_fingerprint', 'request_intent_fingerprint', 'blob_snapshot_fingerprint', 'reference_audit_fingerprint', 'lifecycle_state', 'revision' );
	}

	/**
	 * Return the ordered result keys.
	 *
	 * @return array<int,string>
	 */
	public static function result_keys(): array {
		return array( 'schema_version', 'state', 'cleanup_request', 'reason_code' );
	}

	/**
	 * Describe the cleanup-request contract and its boundaries.
	 *
	 * @return array<string,mixed>
	 */
	public static function schema(): array {
		return array(
			'schema_version'        => self::SCHEMA_VERSION,
			'source_schema_version' => self::SOURCE_SCHEMA_VERSION,
			'request'               => array(
				'exact_keys'          => self::request_keys(),
				'blob_ref_keys'       => self::blob_ref_keys(),
				'unknown_fields'      => 'forbidden',
				'caller_fingerprints' => 'forbidden',
			),
			'blob_snapshot'         => array(
				'exact_keys'       => self::blob_snapshot_keys(),
				'raw_references'   => 'authenticated_only_not_persisted_or_returned',
				'lifecycle_states' => self::BLOB_LIFECYCLE_STATES,
				'unknown_fields'   => 'forbidden',
			),
			'reference_audit'       => array(
				'exact_keys'         => self::reference_audit_keys(),
				'families'           => self::BLOB_REFERENCE_FAMILIES,
				'clear_counts'       => array(
					'binding_reference_count'     => 0,
					'application_reference_count' => 0,
					'cleanup_job_reference_count' => 0,
				),
				'fingerprint_domain' => self::REFERENCE_AUDIT_DOMAIN,
			),
			'durable_request'       => array(
				'exact_keys'            => self::cleanup_request_keys(),
				'fingerprint_keys'      => self::request_fingerprint_keys(),
				'lifecycle_state'       => 'requested',
				'revision'              => 1,
				'fingerprint_domain'    => self::REQUEST_DOMAIN,
				'one_per_blob_revision' => true,
			),
			'result'                => array(
				'exact_keys'  => self::result_keys(),
				'states'      => self::RESULT_STATES,
				'reasons'     => self::RESULT_REASONS,
				'redacted'    => true,
				'no_material' => array( 'blob_id', 'actor', 'counts', 'timestamps', 'store_ref', 'object_ref', 'integrity', 'path', 'locator', 'provider', 'policy', 'confirmation' ),
			),
			'fingerprints'          => array(
				'request_intent_domain'  => self::REQUEST_INTENT_DOMAIN,
				'blob_snapshot_domain'   => self::BLOB_SNAPSHOT_DOMAIN,
				'reference_audit_domain' => self::REFERENCE_AUDIT_DOMAIN,
				'request_domain'         => self::REQUEST_DOMAIN,
				'algorithm'              => 'sha256_canonical_json',
				'caller_output'          => 'forbidden',
			),
			'authority'             => array(
				'reference_audit'      => true,
				'request_persistence'  => true,
				'policy'               => false,
				'confirmation'         => false,
				'provider_io'          => false,
				'stat'                 => false,
				'open'                 => false,
				'read'                 => false,
				'put'                  => false,
				'request_delete'       => false,
				'blob_transition'      => false,
				'binding_mutation'     => false,
				'application_mutation' => false,
				'job_mutation'         => false,
				'job_enqueue'          => false,
				'job_handler'          => false,
				'route'                => false,
				'browser'              => false,
				'mcp'                  => false,
				'runtime_construction' => false,
				'detach'               => false,
				'delete'               => false,
				'trash'                => false,
				'physical_cleanup'     => false,
			),
			'runtime'               => array(
				'posture'            => 'require_only',
				'transport_free'     => true,
				'constructor'        => 'none',
				'provider_io'        => false,
				'store_io'           => false,
				'job'                => false,
				'normal_runtime_use' => 'not_constructed',
			),
		);
	}

	/**
	 * Validate the raw cleanup request.
	 *
	 * @param array<array-key,mixed> $request Raw cleanup request.
	 * @return array<string,mixed>|null
	 */
	public static function validate_request( array $request ): ?array {
		$blob_ref       = $request['blob_ref'] ?? null;
		$validated_blob = is_array( $blob_ref ) ? self::validate_blob_ref( $blob_ref ) : null;
		if ( array_keys( $request ) !== self::request_keys() || self::SCHEMA_VERSION !== ( $request['schema_version'] ?? null ) || null === $validated_blob || ! self::valid_positive_int( $request['actor'] ?? null ) ) {
			return null;
		}
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'blob_ref'       => $validated_blob,
			'actor'          => $request['actor'],
		);
	}

	/**
	 * Validate the raw managed-blob reference.
	 *
	 * @param array<array-key,mixed> $blob_ref Raw managed-blob reference.
	 * @return array<string,mixed>|null
	 */
	public static function validate_blob_ref( array $blob_ref ): ?array {
		if ( array_keys( $blob_ref ) !== self::blob_ref_keys() || self::SCHEMA_VERSION !== ( $blob_ref['schema_version'] ?? null ) || ! self::valid_uuid( $blob_ref['blob_id'] ?? null ) || ! self::valid_positive_int( $blob_ref['blob_revision'] ?? null ) ) {
			return null;
		}
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'blob_id'        => $blob_ref['blob_id'],
			'blob_revision'  => $blob_ref['blob_revision'],
		);
	}

	/**
	 * Check a raw candidate for the accepted lowercase UUID format.
	 *
	 * @param mixed $uuid Raw UUID candidate.
	 * @return bool
	 */
	public static function valid_uuid( $uuid ): bool {
		return is_string( $uuid ) && strtolower( $uuid ) === $uuid && 1 === preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $uuid );
	}

	/**
	 * Check a raw candidate for a bounded positive integer.
	 *
	 * @param mixed $value Raw candidate value.
	 * @return bool
	 */
	public static function valid_positive_int( $value ): bool {
		return is_int( $value ) && 0 < $value && $value <= self::MAX_IDENTIFIER;
	}

	/**
	 * Check a raw candidate for a bounded nonnegative integer.
	 *
	 * @param mixed $value Raw candidate value.
	 * @return bool
	 */
	public static function valid_nonnegative_int( $value ): bool {
		return is_int( $value ) && 0 <= $value && $value <= self::MAX_IDENTIFIER;
	}

	/**
	 * Check a raw candidate for the SHA-256 fingerprint format.
	 *
	 * @param mixed $value Raw candidate value.
	 * @return bool
	 */
	public static function valid_fingerprint( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $value );
	}

	/**
	 * Check a raw candidate for an exact supported UTC SQL timestamp.
	 *
	 * @param mixed $value Raw candidate value.
	 * @return bool
	 */
	public static function valid_timestamp( $value ): bool {
		if ( ! is_string( $value ) || 1 !== preg_match( '/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D', $value ) ) {
			return false;
		}
		try {
			$date = DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $value, new DateTimeZone( 'UTC' ) );
		} catch ( Throwable $exception ) {
			return false;
		}
		$errors = DateTimeImmutable::getLastErrors();
		return false !== $date && ( false === $errors || ( 0 === $errors['warning_count'] && 0 === $errors['error_count'] ) ) && $date->format( 'Y-m-d H:i:s' ) === $value && substr( $value, 0, 4 ) >= '1000' && substr( $value, 0, 4 ) <= '9999';
	}

	/**
	 * Check a raw candidate for a nullable media type.
	 *
	 * @param mixed $value Raw candidate value.
	 * @return bool
	 */
	public static function valid_media_type( $value ): bool {
		return null === $value || ( is_string( $value ) && strlen( $value ) <= 191 && 1 === preg_match( '/^[a-z0-9!#$&^_.+~-]+\/[a-z0-9!#$&^_.+~-]+$/D', $value ) );
	}

	/**
	 * Validate a complete private blob snapshot.
	 *
	 * @param array<array-key,mixed> $snapshot Raw private blob snapshot.
	 * @return array<string,mixed>|null
	 */
	public static function validate_blob_snapshot( array $snapshot ): ?array {
		$keys = self::blob_snapshot_keys();
		if ( array_keys( $snapshot ) !== $keys || self::SCHEMA_VERSION !== ( $snapshot['schema_version'] ?? null ) || ! self::valid_uuid( $snapshot['blob_id'] ?? null ) || ! self::valid_positive_int( $snapshot['blob_revision'] ?? null ) || self::STORE_KIND !== ( $snapshot['store_kind'] ?? null ) || ! self::valid_text( $snapshot['store_ref'] ?? null ) || ! self::valid_fingerprint( $snapshot['store_ref_fingerprint'] ?? null ) || ! hash_equals( hash( 'sha256', $snapshot['store_ref'] ), $snapshot['store_ref_fingerprint'] ) || ! self::valid_text( $snapshot['object_ref'] ?? null ) || ! self::valid_fingerprint( $snapshot['object_ref_fingerprint'] ?? null ) || 'put-v1-' . $snapshot['object_ref_fingerprint'] !== $snapshot['object_ref'] || 'sha256' !== ( $snapshot['integrity_algorithm'] ?? null ) || ! self::valid_fingerprint( $snapshot['integrity_fingerprint'] ?? null ) || ! self::valid_positive_int( $snapshot['size_bytes'] ?? null ) || ! self::valid_media_type( $snapshot['media_type'] ?? null ) || ! in_array( $snapshot['blob_lifecycle_state'] ?? null, self::BLOB_LIFECYCLE_STATES, true ) || ! self::valid_nullable_positive_int( $snapshot['created_by'] ?? null ) || ! self::valid_nullable_positive_int( $snapshot['updated_by'] ?? null ) || ! self::valid_timestamp( $snapshot['created_at'] ?? null ) || ! self::valid_timestamp( $snapshot['updated_at'] ?? null ) || $snapshot['updated_at'] < $snapshot['created_at'] ) {
			return null;
		}
		if ( ( 'pending' === $snapshot['blob_lifecycle_state'] && 1 !== $snapshot['blob_revision'] ) || ( in_array( $snapshot['blob_lifecycle_state'], array( 'available', 'quarantined' ), true ) && 2 !== $snapshot['blob_revision'] ) ) {
			return null;
		}
		return $snapshot;
	}

	/**
	 * Compute the domain-separated fingerprint of a validated blob snapshot.
	 *
	 * @param array<array-key,mixed> $snapshot Raw private blob snapshot.
	 * @return string|null
	 */
	public static function blob_snapshot_fingerprint( array $snapshot ): ?string {
		$validated = self::validate_blob_snapshot( $snapshot );
		return null === $validated ? null : self::hash_material( self::BLOB_SNAPSHOT_DOMAIN, self::blob_snapshot_keys(), $validated );
	}

	/**
	 * Validate the raw reference audit.
	 *
	 * @param array<array-key,mixed> $audit Raw reference audit.
	 * @return array<string,mixed>|null
	 */
	public static function validate_reference_audit( array $audit ): ?array {
		$keys = self::reference_audit_keys();
		if ( array_keys( $audit ) !== $keys || self::SCHEMA_VERSION !== ( $audit['schema_version'] ?? null ) || self::SOURCE_SCHEMA_VERSION !== ( $audit['source_schema_version'] ?? null ) || self::AUDIT_CONTRACT_VERSION !== ( $audit['audit_contract_version'] ?? null ) || ! self::valid_fingerprint( $audit['blob_snapshot_fingerprint'] ?? null ) || self::BLOB_REFERENCE_FAMILIES !== ( $audit['reference_families'] ?? null ) || ! self::valid_nonnegative_int( $audit['binding_reference_count'] ?? null ) || ! self::valid_nonnegative_int( $audit['application_reference_count'] ?? null ) || ! self::valid_nonnegative_int( $audit['cleanup_job_reference_count'] ?? null ) || ! self::valid_timestamp( $audit['audited_at'] ?? null ) ) {
			return null;
		}
		return $audit;
	}

	/**
	 * Compute the domain-separated fingerprint of a validated reference audit.
	 *
	 * @param array<array-key,mixed> $audit Raw reference audit.
	 * @return string|null
	 */
	public static function reference_audit_fingerprint( array $audit ): ?string {
		$validated = self::validate_reference_audit( $audit );
		return null === $validated ? null : self::hash_material( self::REFERENCE_AUDIT_DOMAIN, self::reference_audit_keys(), $validated );
	}

	/**
	 * Delegate to the reference-audit fingerprint calculation.
	 *
	 * @param array<array-key,mixed> $audit Raw reference audit.
	 * @return string|null
	 */
	public static function audit_fingerprint( array $audit ): ?string {
		return self::reference_audit_fingerprint( $audit );
	}

	/**
	 * Validate the raw durable-request fingerprint material.
	 *
	 * @param array<array-key,mixed> $material Raw request-fingerprint material.
	 * @return array<string,mixed>|null
	 */
	public static function validate_request_fingerprint_material( array $material ): ?array {
		$keys = self::request_fingerprint_keys();
		if ( array_keys( $material ) !== $keys || self::SCHEMA_VERSION !== ( $material['schema_version'] ?? null ) || ! self::valid_uuid( $material['request_id'] ?? null ) || ! self::valid_fingerprint( $material['request_intent_fingerprint'] ?? null ) || ! self::valid_fingerprint( $material['blob_snapshot_fingerprint'] ?? null ) || ! self::valid_fingerprint( $material['reference_audit_fingerprint'] ?? null ) || ! self::valid_uuid( $material['blob_id'] ?? null ) || ! self::valid_positive_int( $material['blob_revision'] ?? null ) || self::STORE_KIND !== ( $material['store_kind'] ?? null ) || ! self::valid_fingerprint( $material['store_ref_fingerprint'] ?? null ) || ! self::valid_fingerprint( $material['object_ref_fingerprint'] ?? null ) || 'sha256' !== ( $material['integrity_algorithm'] ?? null ) || ! self::valid_fingerprint( $material['integrity_fingerprint'] ?? null ) || ! self::valid_positive_int( $material['size_bytes'] ?? null ) || ! self::valid_media_type( $material['media_type'] ?? null ) || ! in_array( $material['blob_lifecycle_state'] ?? null, array( 'available', 'quarantined' ), true ) || ! self::valid_positive_int( $material['actor'] ?? null ) || 'requested' !== ( $material['lifecycle_state'] ?? null ) || 1 !== ( $material['revision'] ?? null ) || ! self::valid_timestamp( $material['created_at'] ?? null ) || ! self::valid_timestamp( $material['updated_at'] ?? null ) || $material['updated_at'] !== $material['created_at'] ) {
			return null;
		}
		return $material;
	}

	/**
	 * Compute the domain-separated fingerprint of validated request material.
	 *
	 * @param array<array-key,mixed> $material Raw request-fingerprint material.
	 * @return string|null
	 */
	public static function request_fingerprint( array $material ): ?string {
		$validated = self::validate_request_fingerprint_material( $material );
		return null === $validated ? null : self::hash_material( self::REQUEST_DOMAIN, self::request_fingerprint_keys(), $validated );
	}

	/**
	 * Delegate to the durable-request fingerprint calculation.
	 *
	 * @param array<array-key,mixed> $material Raw request-fingerprint material.
	 * @return string|null
	 */
	public static function durable_request_fingerprint( array $material ): ?string {
		return self::request_fingerprint( $material );
	}

	/**
	 * Compute the domain-separated fingerprint of validated request intent.
	 *
	 * @param array<array-key,mixed> $request Raw cleanup request.
	 * @return string|null
	 */
	public static function request_intent_fingerprint( array $request ): ?string {
		$validated = self::validate_request( $request );
		if ( null === $validated ) {
			return null;
		}
		return self::hash_material( self::REQUEST_INTENT_DOMAIN, self::request_keys(), $validated );
	}

	/**
	 * Delegate to the request-intent fingerprint calculation.
	 *
	 * @param array<array-key,mixed> $request Raw cleanup request.
	 * @return string|null
	 */
	public static function intent_fingerprint( array $request ): ?string {
		return self::request_intent_fingerprint( $request );
	}

	/**
	 * Check the raw result envelope and its state-specific fields.
	 *
	 * @param array<array-key,mixed> $result Raw result envelope.
	 * @return bool
	 */
	public static function valid_result( array $result ): bool {
		if ( array_keys( $result ) !== self::result_keys() || self::SCHEMA_VERSION !== ( $result['schema_version'] ?? null ) || ! in_array( $result['state'] ?? null, self::RESULT_STATES, true ) || ! in_array( $result['reason_code'] ?? null, self::RESULT_REASONS, true ) ) {
			return false;
		}
		$state  = $result['state'];
		$reason = $result['reason_code'];
		if ( 'ok' === $state ) {
			return 'accepted' === $reason && self::valid_cleanup_request( $result['cleanup_request'] ?? null );
		}
		if ( 'retained' === $state ) {
			return in_array( $reason, array( 'referenced', 'in_flight' ), true ) && null === ( $result['cleanup_request'] ?? null );
		}
		if ( 'failed' === $state ) {
			return in_array( $reason, array( 'invalid_request', 'not_found' ), true ) && null === ( $result['cleanup_request'] ?? null );
		}
		if ( 'conflict' === $state ) {
			return 'conflict' === $reason && null === ( $result['cleanup_request'] ?? null );
		}
		return in_array( $reason, array( 'not_ready', 'transient_failure' ), true ) && null === ( $result['cleanup_request'] ?? null );
	}

	/**
	 * Check the raw cleanup-request descriptor.
	 *
	 * @param mixed $descriptor Raw cleanup-request descriptor.
	 * @return bool
	 */
	public static function valid_cleanup_request( $descriptor ): bool {
		return is_array( $descriptor ) && array_keys( $descriptor ) === self::cleanup_request_keys() && self::SCHEMA_VERSION === ( $descriptor['schema_version'] ?? null ) && self::valid_uuid( $descriptor['request_id'] ?? null ) && self::valid_fingerprint( $descriptor['request_fingerprint'] ?? null ) && self::valid_fingerprint( $descriptor['request_intent_fingerprint'] ?? null ) && self::valid_fingerprint( $descriptor['blob_snapshot_fingerprint'] ?? null ) && self::valid_fingerprint( $descriptor['reference_audit_fingerprint'] ?? null ) && 'requested' === ( $descriptor['lifecycle_state'] ?? null ) && 1 === ( $descriptor['revision'] ?? null );
	}

	/**
	 * Check a raw candidate for null or a bounded positive integer.
	 *
	 * @param mixed $value Raw candidate value.
	 * @return bool
	 */
	private static function valid_nullable_positive_int( $value ): bool {
		return null === $value || self::valid_positive_int( $value );
	}

	/**
	 * Check a raw candidate for bounded nonempty UTF-8 reference text.
	 *
	 * @param mixed $value Raw candidate value.
	 * @return bool
	 */
	private static function valid_text( $value ): bool {
		return is_string( $value ) && '' !== $value && strlen( $value ) <= 191 && false === strpos( $value, "\0" ) && 1 === preg_match( '//u', $value ) && 1 !== preg_match( '/[\x00-\x1F\x7F]/', $value );
	}

	/**
	 * Hash a validated exact-key map after adding a private domain marker.
	 *
	 * @param string              $domain Private fingerprint domain marker.
	 * @param array<int,string>   $keys Ordered keys of the validated map.
	 * @param array<string,mixed> $value Validated exact-key map.
	 * @return string|null
	 */
	private static function hash_material( string $domain, array $keys, array $value ): ?string {
		$document = array( 'domain' => $domain );
		foreach ( $keys as $key ) {
			$document[ $key ] = $value[ $key ];
		}
		$encoded = Free_Library_Source_Canonical_JSON::encode( $document );
		return 'accepted' === ( $encoded['state'] ?? null ) && self::valid_fingerprint( $encoded['fingerprint'] ?? null ) ? $encoded['fingerprint'] : null;
	}
}

<?php
/**
 * Pure schema-v1 contract for protected source-analysis evidence.
 *
 * This class intentionally has no host, database, filesystem, network, or
 * provider dependency.  It validates the finite document which a later
 * analyzer may submit to the immutable analysis store and owns the
 * domain-separated fingerprints used by that store.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Source_Canonical_JSON' ) ) {
	require_once __DIR__ . '/class-free-library-source-canonical-json.php';
}


/** Validate and fingerprint finite source-analysis evidence documents. */
final class Free_Library_Source_Analysis_Evidence_Contract {
	/** Evidence contract schema version. */
	const SCHEMA_VERSION = 1;
	/** Source-boundary schema version associated with the evidence. */
	const SOURCE_SCHEMA_VERSION = 7;
	/** Domain separator for evidence fingerprints. */
	const EVIDENCE_DOMAIN = 'free-library/source-analysis-evidence/v1';
	/** Domain separator for duplicate-basis fingerprints. */
	const DUPLICATE_BASIS_DOMAIN = 'free-library/source-analysis-duplicate-basis/v1';
	/** Domain separator for duplicate-evidence fingerprints. */
	const DUPLICATE_EVIDENCE_DOMAIN = 'free-library/source-analysis-duplicate-evidence/v1';
	/** Maximum nonnegative count accepted by this contract. */
	const MAX_COUNT = 9007199254740991;
	/** Maximum scan-reference length in bytes. */
	const MAX_SCAN_REF_BYTES = 191;
	/** Maximum media-type length in bytes. */
	const MAX_MEDIA_TYPE_BYTES = 191;
	/** Maximum classifier-kind length in bytes. */
	const MAX_CLASSIFIER_KIND_BYTES = 32;
	/** Maximum reason-code length in bytes. */
	const MAX_REASON_BYTES = 64;
	/** Maximum metadata-status length in bytes. */
	const MAX_METADATA_STATUS_BYTES = 24;
	/** Declared byte-length limit for content-kind values. */
	const MAX_CONTENT_KIND_BYTES = 32;
	/** Maximum number of bytes recorded as sniffed. */
	const MAX_SNIFFED_BYTES = 1048576;

	/** Return the evidence contract schema declaration.
	 *
	 * @return array<string,mixed> Schema fields and accepted analysis vocabulary.
	 */
	public static function schema(): array {
		return array(
			'schema_version'        => self::SCHEMA_VERSION,
			'source_schema_version' => self::SOURCE_SCHEMA_VERSION,
			'analysis_request_keys' => array( 'schema_version', 'scan_ref', 'entry_fingerprint', 'analysis_contract_version', 'analysis_policy_fingerprint', 'analysis', 'actor' ),
			'analysis_keys'         => array( 'analysis_state', 'reason_code', 'detected_media_type', 'classifier_kind', 'classifier_version', 'sniffed_bytes', 'hashed_bytes', 'metadata_status', 'content_fingerprint_kind', 'content_fingerprint_key_version', 'content_fingerprint' ),
			'analysis_states'       => array(
				'complete'    => array( 'accepted' ),
				'partial'     => array( 'hash_deferred', 'metadata_deferred' ),
				'unsupported' => array( 'unsupported_media_type', 'archive_inspection_deferred' ),
			),
			'metadata_statuses'     => array( 'not_attempted', 'deferred', 'unsupported' ),
			'metadata_relationship' => array(
				'complete:accepted'                       => array( 'not_attempted', 'deferred', 'unsupported' ),
				'partial:hash_deferred'                   => array( 'not_attempted', 'deferred' ),
				'partial:metadata_deferred'               => array( 'deferred' ),
				'unsupported:unsupported_media_type'      => array( 'unsupported' ),
				'unsupported:archive_inspection_deferred' => array( 'deferred' ),
			),
			'content_fingerprint'   => array(
				'kind'        => 'hmac_sha256_installation_v1',
				'key_version' => 'positive bounded integer',
				'value'       => 'lowercase sha256',
				'raw_sha256'  => false,
			),
			'limits'                => array( 'sniffed_bytes_maximum' => self::MAX_SNIFFED_BYTES ),
			'duplicate_scope'       => 'same completed scan only',
			'writer'                => 'later analyzer/store composition',
		);
	}

	/**
	 * Validate the exact external record request and return a normalized
	 * internal copy.  No source/object relation is accepted from the caller.
	 *
	 * @param array<string,mixed> $request Exact record request envelope.
	 * @return array<string,mixed>|null Validated request copy, or null when invalid.
	 */
	public static function validate_record_request( array $request ): ?array {
		$keys = array( 'schema_version', 'scan_ref', 'entry_fingerprint', 'analysis_contract_version', 'analysis_policy_fingerprint', 'analysis', 'actor' );
		if ( array_keys( $request ) !== $keys || self::SCHEMA_VERSION !== ( $request['schema_version'] ?? null ) || ! self::valid_scan_ref( $request['scan_ref'] ?? null ) || ! self::valid_fingerprint( $request['entry_fingerprint'] ?? null ) || 1 !== ( $request['analysis_contract_version'] ?? null ) || ! self::valid_fingerprint( $request['analysis_policy_fingerprint'] ?? null ) || ! is_array( $request['analysis'] ?? null ) || ! self::valid_positive_int( $request['actor'] ?? null ) ) {
			return null;
		}
		$analysis = self::validate_analysis( $request['analysis'] );
		if ( null === $analysis ) {
			return null;
		}
		$request['analysis'] = $analysis;
		return $request;
	}

	/**
	 * Alias retained for callers that name the operation without its envelope.
	 *
	 * @param array<string,mixed> $request Record request envelope.
	 * @return array<string,mixed>|null Validated request copy, or null when invalid.
	 */
	public static function validate_record( array $request ): ?array {
		return self::validate_record_request( $request );
	}

	/** Validate an exact request to inspect one analysis record.
	 *
	 * @param array<string,mixed> $request Analysis inspection request envelope.
	 * @return array<string,mixed>|null The unchanged request, or null when invalid.
	 */
	public static function validate_inspect_request( array $request ): ?array {
		$keys = array( 'schema_version', 'scan_ref', 'entry_fingerprint', 'analysis_contract_version', 'analysis_policy_fingerprint' );
		return array_keys( $request ) === $keys && self::SCHEMA_VERSION === ( $request['schema_version'] ?? null ) && self::valid_scan_ref( $request['scan_ref'] ?? null ) && self::valid_fingerprint( $request['entry_fingerprint'] ?? null ) && 1 === ( $request['analysis_contract_version'] ?? null ) && self::valid_fingerprint( $request['analysis_policy_fingerprint'] ?? null ) ? $request : null;
	}

	/** Validate an exact request to inspect analysis review status.
	 *
	 * @param array<string,mixed> $request Review-status request envelope.
	 * @return array<string,mixed>|null The unchanged request, or null when invalid.
	 */
	public static function validate_review_request( array $request ): ?array {
		$keys = array( 'schema_version', 'scan_ref', 'analysis_contract_version', 'analysis_policy_fingerprint' );
		return array_keys( $request ) === $keys && self::SCHEMA_VERSION === ( $request['schema_version'] ?? null ) && self::valid_scan_ref( $request['scan_ref'] ?? null ) && 1 === ( $request['analysis_contract_version'] ?? null ) && self::valid_fingerprint( $request['analysis_policy_fingerprint'] ?? null ) ? $request : null;
	}

	/**
	 * Validate the exact analysis document.  Object-size-dependent checks are
	 * intentionally optional here and are repeated by the store after it has
	 * proved the authoritative source-object row.
	 *
	 * @param array<string,mixed> $analysis Analysis document to validate.
	 * @param int|null            $known_size Known object size in bytes, when available.
	 * @return array<string,mixed>|null Validated analysis document, or null when invalid.
	 */
	public static function validate_analysis( array $analysis, ?int $known_size = null ): ?array {
		$keys = array( 'analysis_state', 'reason_code', 'detected_media_type', 'classifier_kind', 'classifier_version', 'sniffed_bytes', 'hashed_bytes', 'metadata_status', 'content_fingerprint_kind', 'content_fingerprint_key_version', 'content_fingerprint' );
		if ( array_keys( $analysis ) !== $keys || ! is_string( $analysis['analysis_state'] ?? null ) || ! is_string( $analysis['reason_code'] ?? null ) || ! is_string( $analysis['detected_media_type'] ?? null ) || ! is_string( $analysis['classifier_kind'] ?? null ) || 1 !== ( $analysis['classifier_version'] ?? null ) || ! self::valid_count( $analysis['sniffed_bytes'] ?? null ) || $analysis['sniffed_bytes'] > self::MAX_SNIFFED_BYTES || ! self::valid_count( $analysis['hashed_bytes'] ?? null ) || ! is_string( $analysis['metadata_status'] ?? null ) ) {
			return null;
		}
		$state_reasons = array(
			'complete'    => array( 'accepted' ),
			'partial'     => array( 'hash_deferred', 'metadata_deferred' ),
			'unsupported' => array( 'unsupported_media_type', 'archive_inspection_deferred' ),
		);
		if ( ! isset( $state_reasons[ $analysis['analysis_state'] ] ) || ! in_array( $analysis['reason_code'], $state_reasons[ $analysis['analysis_state'] ], true ) || ! in_array( $analysis['metadata_status'], array( 'not_attempted', 'deferred', 'unsupported' ), true ) ) {
			return null;
		}
		$relationship = array(
			'complete:accepted'                       => array( 'not_attempted', 'deferred', 'unsupported' ),
			'partial:hash_deferred'                   => array( 'not_attempted', 'deferred' ),
			'partial:metadata_deferred'               => array( 'deferred' ),
			'unsupported:unsupported_media_type'      => array( 'unsupported' ),
			'unsupported:archive_inspection_deferred' => array( 'deferred' ),
		);
		if ( ! in_array( $analysis['metadata_status'], $relationship[ $analysis['analysis_state'] . ':' . $analysis['reason_code'] ], true ) ) {
			return null;
		}
		// hash_deferred is deliberately a classification without a hash.  A
		// producer that has a content tuple has contradicted its own deferred
		// status, so reject it before any database or evidence work occurs.
		if ( 'partial' === $analysis['analysis_state'] && 'hash_deferred' === $analysis['reason_code'] && ( null !== $analysis['content_fingerprint_kind'] || null !== $analysis['content_fingerprint_key_version'] || null !== $analysis['content_fingerprint'] || 0 !== $analysis['hashed_bytes'] ) ) {
			return null;
		}
		if ( ! self::valid_media_type( $analysis['detected_media_type'] ) || ! self::valid_bounded_token( $analysis['classifier_kind'], self::MAX_CLASSIFIER_KIND_BYTES ) || 'signature' !== $analysis['classifier_kind'] || ! self::valid_bounded_token( $analysis['reason_code'], self::MAX_REASON_BYTES ) || ! self::valid_bounded_token( $analysis['metadata_status'], self::MAX_METADATA_STATUS_BYTES ) ) {
			return null;
		}
		if ( $analysis['sniffed_bytes'] > $analysis['hashed_bytes'] && null !== $analysis['content_fingerprint'] ) {
			return null;
		}
		if ( null !== $known_size && ( ! self::valid_count( $known_size ) || $analysis['sniffed_bytes'] > $known_size ) ) {
			return null;
		}
		$tuple       = array( $analysis['content_fingerprint_kind'], $analysis['content_fingerprint_key_version'], $analysis['content_fingerprint'] );
		$all_null    = null === $tuple[0] && null === $tuple[1] && null === $tuple[2];
		$all_present = null !== $tuple[0] && null !== $tuple[1] && null !== $tuple[2];
		if ( ! $all_null && ! $all_present ) {
			return null;
		}
		if ( $all_null ) {
			if ( 0 !== $analysis['hashed_bytes'] ) {
				return null;
			}
		} elseif ( 'hmac_sha256_installation_v1' !== $tuple[0] || ! self::valid_positive_int( $tuple[1] ) || ! self::valid_fingerprint( $tuple[2] ) || ( null !== $known_size && $analysis['hashed_bytes'] !== $known_size ) || $analysis['sniffed_bytes'] > $analysis['hashed_bytes'] ) {
			return null;
		}
		return $analysis;
	}

	/**
	 * Compute one immutable evidence fingerprint from only path-free facts.
	 *
	 * @param array<string,mixed> $document Exact canonical evidence material.
	 * @return ?string Evidence fingerprint, or null when the material is invalid.
	 */
	public static function evidence_fingerprint( array $document ): ?string {
		$keys = array( 'domain', 'scan_ref', 'source_uuid', 'source_configuration_generation', 'entry_fingerprint', 'entry_evidence_fingerprint', 'source_object_uuid', 'source_object_observation_revision', 'analysis_contract_version', 'analysis_policy_fingerprint', 'analysis' );
		if ( array_keys( $document ) !== $keys || self::EVIDENCE_DOMAIN !== $document['domain'] || ! self::valid_scan_ref( $document['scan_ref'] ) || ! self::valid_uuid( $document['source_uuid'] ) || ! self::valid_positive_int( $document['source_configuration_generation'] ) || ! self::valid_fingerprint( $document['entry_fingerprint'] ) || ! self::valid_fingerprint( $document['entry_evidence_fingerprint'] ) || ! self::valid_uuid( $document['source_object_uuid'] ) || ! self::valid_positive_int( $document['source_object_observation_revision'] ) || 1 !== $document['analysis_contract_version'] || ! self::valid_fingerprint( $document['analysis_policy_fingerprint'] ) || ! is_array( $document['analysis'] ) || null === self::validate_analysis( $document['analysis'] ) ) {
			return null;
		}
		return self::canonical_hash( $document );
	}

	/** Compute a duplicate-basis fingerprint for one scan.
	 *
	 * @param array<string,mixed> $document Canonical duplicate-basis material.
	 * @return string|null Duplicate-basis fingerprint, or null when invalid.
	 */
	public static function duplicate_basis_fingerprint( array $document ): ?string {
		$keys = array( 'domain', 'scan_ref', 'content_fingerprint_kind', 'content_fingerprint_key_version', 'content_fingerprint' );
		if ( array_keys( $document ) !== $keys || self::DUPLICATE_BASIS_DOMAIN !== $document['domain'] || ! self::valid_scan_ref( $document['scan_ref'] ) || 'hmac_sha256_installation_v1' !== $document['content_fingerprint_kind'] || ! self::valid_positive_int( $document['content_fingerprint_key_version'] ) || ! self::valid_fingerprint( $document['content_fingerprint'] ) ) {
			return null;
		}
		return self::canonical_hash( $document );
	}

	/** Compute duplicate evidence for two distinct analyses in one scan.
	 *
	 * @param array<string,mixed> $document Canonical duplicate-evidence material.
	 * @return string|null Duplicate-evidence fingerprint, or null when invalid.
	 */
	public static function duplicate_evidence_fingerprint( array $document ): ?string {
		$keys = array( 'domain', 'scan_ref', 'basis_fingerprint', 'left_analysis_uuid', 'right_analysis_uuid', 'left_evidence_fingerprint', 'right_evidence_fingerprint' );
		if ( array_keys( $document ) !== $keys || self::DUPLICATE_EVIDENCE_DOMAIN !== $document['domain'] || ! self::valid_scan_ref( $document['scan_ref'] ) || ! self::valid_fingerprint( $document['basis_fingerprint'] ) || ! self::valid_uuid( $document['left_analysis_uuid'] ) || ! self::valid_uuid( $document['right_analysis_uuid'] ) || ! self::valid_fingerprint( $document['left_evidence_fingerprint'] ) || ! self::valid_fingerprint( $document['right_evidence_fingerprint'] ) || $document['left_analysis_uuid'] === $document['right_analysis_uuid'] ) {
			return null;
		}
		return self::canonical_hash( $document );
	}

	/** Check the bounded `scan_v1_` reference form.
	 *
	 * @param mixed $value Candidate scan reference.
	 * @return bool Whether the value passes the scan-reference checks.
	 */
	public static function valid_scan_ref( $value ): bool {
		return is_string( $value ) && strlen( $value ) <= self::MAX_SCAN_REF_BYTES && 1 === preg_match( '/^scan_v1_[A-Za-z0-9_-]{8,183}$/D', $value );
	}

	/** Check for a lowercase SHA-256 fingerprint string.
	 *
	 * @param mixed $value Candidate fingerprint.
	 * @return bool Whether the value has the required fingerprint form.
	 */
	public static function valid_fingerprint( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $value );
	}

	/** Check for a lowercase RFC 4122 version 4 UUID.
	 *
	 * @param mixed $value Candidate UUID.
	 * @return bool Whether the value has the required UUID form.
	 */
	public static function valid_uuid( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $value );
	}

	/** Check for a bounded nonnegative integer count.
	 *
	 * @param mixed $value Candidate count.
	 * @return bool Whether the value is within the count range.
	 */
	public static function valid_count( $value ): bool {
		return is_int( $value ) && $value >= 0 && $value <= self::MAX_COUNT;
	}

	/** Check for a bounded positive integer.
	 *
	 * @param mixed $value Candidate integer.
	 * @return bool Whether the value is within the positive range.
	 */
	public static function valid_positive_int( $value ): bool {
		return is_int( $value ) && $value > 0 && $value <= self::MAX_COUNT;
	}

	/** Check the media-type form accepted by this contract.
	 *
	 * @param string $value Candidate detected media type.
	 * @return bool Whether the value has the accepted bounded form.
	 */
	private static function valid_media_type( string $value ): bool {
		return strlen( $value ) <= self::MAX_MEDIA_TYPE_BYTES && ( 'application/octet-stream' === $value || 1 === preg_match( '/^[a-z0-9!#$%&\'*+.^_`|~-]+\/[a-z0-9!#$%&\'*+.^_`|~-]+$/D', $value ) );
	}

	/** Check the lower-case token form against a byte-length limit.
	 *
	 * @param string $value Candidate token.
	 * @param int    $max_bytes Maximum token length in bytes.
	 * @return bool Whether the token meets these checks.
	 */
	private static function valid_bounded_token( string $value, int $max_bytes ): bool {
		return strlen( $value ) >= 1 && strlen( $value ) <= $max_bytes && 1 === preg_match( '/^[a-z][a-z0-9_.:-]*$/D', $value );
	}

	/** Encode canonical document material and return its fingerprint.
	 *
	 * @param array<string,mixed> $document Canonical document material.
	 * @return ?string Fingerprint produced by the canonical encoder, or null.
	 */
	private static function canonical_hash( array $document ): ?string {
		$encoded = Free_Library_Source_Canonical_JSON::encode( $document );
		return 'accepted' === ( $encoded['state'] ?? null ) && self::valid_fingerprint( $encoded['fingerprint'] ?? null ) ? $encoded['fingerprint'] : null;
	}
}

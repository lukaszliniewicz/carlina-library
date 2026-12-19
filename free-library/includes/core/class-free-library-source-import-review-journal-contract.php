<?php
/**
 * Pure schema-v1 contract for the protected reviewed-import journal.
 *
 * This declaration owns only the path-free, server-derived values which a
 * journal may persist.  It intentionally has no constructor and performs no
 * database, filesystem, process, network, provider, policy, or catalogue
 * work.  The stateful journal is responsible for deriving these values after
 * it has re-proved the authoritative scan and analysis rows.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Source_Canonical_JSON', false ) ) {
	require_once __DIR__ . '/class-free-library-source-canonical-json.php';
}

if ( ! class_exists( 'Free_Library_Source_Analysis_Evidence_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-source-analysis-evidence-contract.php';
}

if ( ! class_exists( 'Free_Library_Source_Import_Review_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-source-import-review-contract.php';
}

/** Validate and fingerprint path-free reviewed-import journal values. */
final class Free_Library_Source_Import_Review_Journal_Contract {
	/** Review journal contract schema version. */
	const SCHEMA_VERSION = 1;
	/** Source-boundary schema version associated with the review journal. */
	const SOURCE_SCHEMA_VERSION = 7;
	/** Prefix for opaque review references. */
	const REVIEW_REF_PREFIX = 'import_review_v1_';
	/** Domain separator for entry snapshot fingerprints. */
	const ENTRY_SNAPSHOT_DOMAIN = 'free-library/source-import-review-entry-snapshot/v1';
	/** Domain separator for review snapshot fingerprints. */
	const REVIEW_SNAPSHOT_DOMAIN = 'free-library/source-import-review-snapshot/v1';
	/** Single persisted review lifecycle state. */
	const LIFECYCLE_STATE = 'reviewed';
	/** Initial lifecycle revision for a review record. */
	const REVISION = 1;
	/** Maximum number of entries in one review snapshot. */
	const MAX_ENTRIES = 100;
	/** Maximum bounded integer accepted by this contract. */
	const MAX_COUNT = 9007199254740991;

	/**
	 * Vocabulary of dynamically derived review statuses.
	 *
	 * @var array<int,string>
	 */
	const DYNAMIC_STATUSES = array( 'current', 'incomplete', 'stale', 'duplicate_review_required', 'unsupported_analysis' );

	/**
	 * Return the finite journal vocabulary and its redaction boundary.
	 *
	 * Dynamic statuses are derived by a future stateful journal and are not
	 * persisted as lifecycle transitions.  Fingerprints are internal replay
	 * material and must never be returned by a transport or user-facing
	 * descriptor.
	 *
	 * @return array<string,mixed> Finite journal vocabulary and redaction boundary.
	 */
	public static function schema(): array {
		return array(
			'schema_version'        => self::SCHEMA_VERSION,
			'source_schema_version' => self::SOURCE_SCHEMA_VERSION,
			'review_reference'      => array(
				'prefix' => self::REVIEW_REF_PREFIX,
				'uuid'   => 'lowercase_rfc4122_v4',
			),
			'lifecycle'             => array(
				'states'                => array( self::LIFECYCLE_STATE ),
				'revision'              => self::REVISION,
				'persisted_transitions' => false,
			),
			'dynamic_statuses'      => self::DYNAMIC_STATUSES,
			'result'                => array(
				'exact_keys'          => array( 'schema_version', 'state', 'review_status', 'review', 'reason_code' ),
				'success_states'      => array( 'ok' ),
				'failure_states'      => array( 'failed', 'conflict', 'unavailable' ),
				'no_persist_outcomes' => array( 'incomplete', 'unsupported_analysis' ),
				'no_persist_review'   => null,
			),
			'limits'                => array(
				'entries_minimum' => 1,
				'entries_maximum' => self::MAX_ENTRIES,
			),
			'fingerprints'          => array(
				'algorithm'        => 'sha256_canonical_json',
				'entry_domain'     => self::ENTRY_SNAPSHOT_DOMAIN,
				'review_domain'    => self::REVIEW_SNAPSHOT_DOMAIN,
				'caller_output'    => 'forbidden',
				'persisted_output' => 'internal_only',
			),
			'redaction'             => array(
				'output'           => 'redacted',
				'forbidden_fields' => array(
					'snapshot_fingerprint',
					'entry_snapshot_fingerprint',
					'evidence_fingerprint',
					'source_uuid',
					'source_configuration_generation',
					'source_object_uuid',
					'analysis_uuid',
					'analysis_id',
					'entry_evidence_fingerprint',
					'analysis_evidence_fingerprint',
					'path',
					'locator',
					'display_name',
					'media_type',
					'content_digest',
					'duplicate_counterpart',
				),
			),
			'forbidden_authority'   => array(
				'policy_decision',
				'import_permission',
				'catalogue_target',
				'item',
				'version',
				'binding',
				'blob',
				'job',
				'source_bytes',
				'source_paths',
				'filesystem',
				'network',
				'provider',
			),
			'forbidden_output'      => array(
				'paths',
				'locators',
				'labels',
				'content_digests',
				'candidate_counterparts',
				'database_ids',
				'analysis_identity',
				'source_identity',
			),
			'runtime'               => array(
				'posture'            => 'require_only',
				'constructor'        => 'none',
				'io'                 => false,
				'policy_authority'   => 'none',
				'import_execution'   => false,
				'normal_runtime_use' => 'not_constructed',
			),
		);
	}

	/**
	 * Validate a review inspection request without normalizing it.
	 *
	 * @param array<string,mixed> $request Exact review inspection request.
	 * @return array<string,mixed>|null The unchanged request, or null when invalid.
	 */
	public static function validate_inspect_request( array $request ): ?array {
		$keys = array( 'schema_version', 'review_ref' );
		return array_keys( $request ) === $keys
			&& self::SCHEMA_VERSION === ( $request['schema_version'] ?? null )
			&& self::valid_review_ref( $request['review_ref'] ?? null )
			? $request
			: null;
	}

	/**
	 * Convert a validated lowercase RFC-4122 v4 UUID into its opaque ref.
	 *
	 * @param mixed $uuid Candidate UUID for a review reference.
	 * @return ?string Opaque review reference, or null for an invalid UUID.
	 */
	public static function review_ref_from_uuid( $uuid ): ?string {
		return self::valid_uuid( $uuid ) ? self::REVIEW_REF_PREFIX . $uuid : null;
	}

	/**
	 * Extract a UUID only from an exact review reference.
	 *
	 * @param mixed $review_ref Candidate opaque review reference.
	 * @return ?string UUID from the exact reference, or null when invalid.
	 */
	public static function uuid_from_review_ref( $review_ref ): ?string {
		if ( ! is_string( $review_ref ) || strlen( $review_ref ) !== strlen( self::REVIEW_REF_PREFIX ) + 36 || 0 !== strpos( $review_ref, self::REVIEW_REF_PREFIX ) ) {
			return null;
		}
		$uuid = substr( $review_ref, strlen( self::REVIEW_REF_PREFIX ) );
		return self::review_ref_from_uuid( $uuid ) === $review_ref ? $uuid : null;
	}

	/** Check whether a value is an exact opaque review reference.
	 *
	 * @param mixed $value Candidate review reference.
	 * @return bool Whether the reference has the required form.
	 */
	public static function valid_review_ref( $value ): bool {
		return null !== self::uuid_from_review_ref( $value );
	}

	/** Check a UUID using the source-analysis evidence contract.
	 *
	 * @param mixed $value Candidate UUID.
	 * @return bool Whether the value has the required UUID form.
	 */
	public static function valid_uuid( $value ): bool {
		return Free_Library_Source_Analysis_Evidence_Contract::valid_uuid( $value );
	}

	/**
	 * Compute one entry snapshot fingerprint from exact server-derived facts.
	 *
	 * The caller cannot provide an output fingerprint, path, label, digest, or
	 * policy decision.  The journal supplies the values only after authority
	 * reproof; this method performs shape and domain validation plus canonical
	 * hashing and no persistence.
	 *
	 * @param array<string,mixed> $material Exact server-derived entry snapshot material.
	 * @return ?string Entry snapshot fingerprint, or null when the material is invalid.
	 */
	public static function entry_snapshot_fingerprint( array $material ): ?string {
		$keys = array( 'domain', 'ordinal', 'scan_ref', 'source_uuid', 'source_configuration_generation', 'scan_entry_id', 'entry_fingerprint', 'source_object_id', 'source_object_uuid', 'source_object_observation_revision', 'entry_evidence_fingerprint', 'analysis_id', 'analysis_uuid', 'analysis_evidence_fingerprint', 'analysis_contract_version', 'analysis_policy_fingerprint', 'disposition', 'import_strategy' );
		if ( array_keys( $material ) !== $keys
			|| self::ENTRY_SNAPSHOT_DOMAIN !== ( $material['domain'] ?? null )
			|| ! self::valid_ordinal( $material['ordinal'] ?? null )
			|| ! self::valid_scan_ref( $material['scan_ref'] ?? null )
			|| ! self::valid_uuid( $material['source_uuid'] ?? null )
			|| ! self::valid_positive_int( $material['source_configuration_generation'] ?? null )
			|| ! self::valid_positive_int( $material['scan_entry_id'] ?? null )
			|| ! self::valid_fingerprint( $material['entry_fingerprint'] ?? null )
			|| ! self::valid_positive_int( $material['source_object_id'] ?? null )
			|| ! self::valid_uuid( $material['source_object_uuid'] ?? null )
			|| ! self::valid_positive_int( $material['source_object_observation_revision'] ?? null )
			|| ! self::valid_fingerprint( $material['entry_evidence_fingerprint'] ?? null )
			|| ! self::valid_positive_int( $material['analysis_id'] ?? null )
			|| ! self::valid_uuid( $material['analysis_uuid'] ?? null )
			|| ! self::valid_fingerprint( $material['analysis_evidence_fingerprint'] ?? null )
			|| Free_Library_Source_Import_Review_Contract::ANALYSIS_CONTRACT_VERSION !== ( $material['analysis_contract_version'] ?? null )
			|| ! self::valid_fingerprint( $material['analysis_policy_fingerprint'] ?? null )
			|| ! self::valid_disposition_and_strategy( $material['entry_fingerprint'] ?? null, $material['disposition'] ?? null, $material['import_strategy'] ?? null )
		) {
			return null;
		}

		return self::canonical_hash( $material );
	}

	/**
	 * Compute the review snapshot fingerprint from exact ordered entry facts.
	 *
	 * @param array<string,mixed> $material Exact review snapshot material with ordered entries.
	 * @return ?string Review snapshot fingerprint, or null when the material is invalid.
	 */
	public static function snapshot_fingerprint( array $material ): ?string {
		$keys = array( 'domain', 'intent_fingerprint', 'scan_id', 'scan_ref', 'scan_fingerprint', 'source_id', 'source_uuid', 'source_configuration_generation', 'analysis_contract_version', 'analysis_policy_fingerprint', 'entry_snapshot_fingerprints' );
		if ( array_keys( $material ) !== $keys
			|| self::REVIEW_SNAPSHOT_DOMAIN !== ( $material['domain'] ?? null )
			|| ! self::valid_fingerprint( $material['intent_fingerprint'] ?? null )
			|| ! self::valid_positive_int( $material['scan_id'] ?? null )
			|| ! self::valid_scan_ref( $material['scan_ref'] ?? null )
			|| ! self::valid_fingerprint( $material['scan_fingerprint'] ?? null )
			|| ! self::valid_positive_int( $material['source_id'] ?? null )
			|| ! self::valid_uuid( $material['source_uuid'] ?? null )
			|| ! self::valid_positive_int( $material['source_configuration_generation'] ?? null )
			|| Free_Library_Source_Import_Review_Contract::ANALYSIS_CONTRACT_VERSION !== ( $material['analysis_contract_version'] ?? null )
			|| ! self::valid_fingerprint( $material['analysis_policy_fingerprint'] ?? null )
			|| ! self::valid_snapshot_list( $material['entry_snapshot_fingerprints'] ?? null )
		) {
			return null;
		}

		return self::canonical_hash( $material );
	}

	/** Check a scan reference using the evidence contract.
	 *
	 * @param mixed $value Candidate scan reference.
	 * @return bool Whether the reference has the required form.
	 */
	private static function valid_scan_ref( $value ): bool {
		return Free_Library_Source_Analysis_Evidence_Contract::valid_scan_ref( $value );
	}

	/** Check a fingerprint using the evidence contract.
	 *
	 * @param mixed $value Candidate fingerprint.
	 * @return bool Whether the value has the required form.
	 */
	private static function valid_fingerprint( $value ): bool {
		return Free_Library_Source_Analysis_Evidence_Contract::valid_fingerprint( $value );
	}

	/** Check a positive integer using the evidence contract.
	 *
	 * @param mixed $value Candidate integer.
	 * @return bool Whether the value is within the positive range.
	 */
	private static function valid_positive_int( $value ): bool {
		return Free_Library_Source_Analysis_Evidence_Contract::valid_positive_int( $value );
	}

	/** Check an entry ordinal against the review-entry limit.
	 *
	 * @param mixed $value Candidate ordinal.
	 * @return bool Whether the ordinal is within the allowed range.
	 */
	private static function valid_ordinal( $value ): bool {
		return self::valid_positive_int( $value ) && $value <= self::MAX_ENTRIES;
	}

	/**
	 * Reuse the import-intent vocabulary without copying policy into this
	 * journal contract.  Disposition/strategy is still a reviewed declaration,
	 * never an import permission.
	 *
	 * @param mixed $entry_fingerprint Candidate entry fingerprint.
	 * @param mixed $disposition Reviewed disposition name.
	 * @param mixed $strategy Strategy value associated with the disposition.
	 * @return bool Whether the disposition and strategy match the review schema.
	 */
	private static function valid_disposition_and_strategy( $entry_fingerprint, $disposition, $strategy ): bool {
		if ( ! self::valid_fingerprint( $entry_fingerprint ) || ! is_string( $disposition ) ) {
			return false;
		}
		$schema       = Free_Library_Source_Import_Review_Contract::schema();
		$dispositions = $schema['dispositions'] ?? null;
		if ( ! is_array( $dispositions ) || ! isset( $dispositions[ $disposition ] ) || ! is_array( $dispositions[ $disposition ] ) ) {
			return false;
		}
		if ( 'defer' === $disposition ) {
			return null === $strategy && null === ( $dispositions[ $disposition ]['import_strategy'] ?? null );
		}
		$allowed = $dispositions[ $disposition ]['import_strategies'] ?? null;
		return is_array( $allowed ) && in_array( $strategy, $allowed, true );
	}

	/** Check an ordered list of unique entry snapshot fingerprints.
	 *
	 * @param mixed $value Candidate fingerprint list.
	 * @return bool Whether the list meets the review limits and shape.
	 */
	private static function valid_snapshot_list( $value ): bool {
		if ( ! is_array( $value ) || count( $value ) < 1 || count( $value ) > self::MAX_ENTRIES ) {
			return false;
		}
		$keys = array_keys( $value );
		if ( range( 0, count( $keys ) - 1 ) !== $keys ) {
			return false;
		}
		$seen = array();
		foreach ( $value as $fingerprint ) {
			if ( ! self::valid_fingerprint( $fingerprint ) || isset( $seen[ $fingerprint ] ) ) {
				return false;
			}
			$seen[ $fingerprint ] = true;
		}
		return true;
	}

	/** Encode canonical review material and return its fingerprint.
	 *
	 * @param array<string,mixed> $material Canonical review material.
	 * @return ?string Fingerprint produced by the canonical encoder, or null.
	 */
	private static function canonical_hash( array $material ): ?string {
		$encoded = Free_Library_Source_Canonical_JSON::encode( $material );
		return 'accepted' === ( $encoded['state'] ?? null ) && self::valid_fingerprint( $encoded['fingerprint'] ?? null ) ? $encoded['fingerprint'] : null;
	}
}

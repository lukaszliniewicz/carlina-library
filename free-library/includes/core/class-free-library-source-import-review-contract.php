<?php
/**
 * Pure schema-v1 contract for reviewed source-import intent.
 *
 * This declaration is deliberately inert. It validates the bounded,
 * path-free review document which a later import service may consume; it
 * never decides policy, resolves source objects, or writes catalogue state.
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

/** Validate the finite reviewed source-import intent and its fingerprint. */
final class Free_Library_Source_Import_Review_Contract {
	const SCHEMA_VERSION            = 1;
	const SOURCE_SCHEMA_VERSION     = 7;
	const ANALYSIS_CONTRACT_VERSION = 1;
	const MAX_ENTRIES               = 100;
	const REVIEW_INTENT_DOMAIN      = 'free-library/source-import-review-intent/v1';

	/**
	 * Return the finite, metadata-only reviewed-import vocabulary.
	 *
	 * @return array<string,mixed> Schema metadata for the reviewed-import intent vocabulary.
	 */
	public static function schema(): array {
		return array(
			'schema_version'            => self::SCHEMA_VERSION,
			'source_schema_version'     => self::SOURCE_SCHEMA_VERSION,
			'analysis_contract_version' => self::ANALYSIS_CONTRACT_VERSION,
			'metadata_only'             => true,
			'runtime'                   => array(
				'posture'            => 'require_only',
				'constructor'        => 'none',
				'io'                 => false,
				'policy_authority'   => 'none',
				'import_execution'   => false,
				'normal_runtime_use' => 'not_constructed',
			),
			'intent'                    => array(
				'exact_keys'                 => array( 'schema_version', 'scan_ref', 'analysis_contract_version', 'analysis_policy_fingerprint', 'entries', 'actor' ),
				'entry_exact_keys'           => array( 'entry_fingerprint', 'disposition', 'import_strategy' ),
				'entry_limit'                => self::MAX_ENTRIES,
				'entry_ordering'             => 'strict_ascending_lowercase_sha256_bytes',
				'empty_batch'                => 'forbidden',
				'unknown_fields'             => 'forbidden',
				'path_locator_object_fields' => 'forbidden',
			),
			'dispositions'              => array(
				'defer'               => array(
					'import_strategy' => null,
					'posture'         => 'review_deferred',
				),
				'eligible_for_import' => array(
					'import_strategies' => array( 'bind_source_object', 'copy_to_managed_blob' ),
					'posture'           => 'declaration_only',
				),
			),
			'duplicate_evidence'        => array(
				'scope'           => 'same_scan_private_evidence',
				'posture'         => 'informational_review_only',
				'equivalence'     => false,
				'automatic_merge' => false,
				'blocking'        => false,
				'selection'       => false,
			),
			'analysis_eligibility'      => array(
				'partial_pdf_hash_deferred' => 'manually_eligible_no_duplicate_automation',
				'complete_pdf_accepted'     => 'manually_eligible',
				'epub_zip_unknown'          => 'unsupported_until_later_analyzer_version',
			),
			'fingerprint'               => array(
				'domain'        => self::REVIEW_INTENT_DOMAIN,
				'algorithm'     => 'sha256_canonical_json',
				'caller_output' => 'forbidden',
			),
			'later_store_outcomes'      => array( 'current', 'incomplete', 'stale', 'duplicate_review_required', 'unsupported_analysis', 'conflict', 'unavailable' ),
			'writes'                    => array(
				'item'      => false,
				'version'   => false,
				'binding'   => false,
				'blob'      => false,
				'job'       => false,
				'route'     => false,
				'browser'   => false,
				'mcp'       => false,
				'catalogue' => false,
			),
		);
	}

	/**
	 * Validate and return one exact review-intent document.
	 *
	 * The returned value is a bounded copy of the caller's canonical shape;
	 * there is no normalization which could hide a reordered or unknown field.
	 *
	 * @param array<string,mixed> $intent Exact review-intent document to validate.
	 * @return array<string,mixed>|null The unchanged intent when valid, or null when its contract does not match.
	 */
	public static function validate_intent( array $intent ): ?array {
		$keys = array( 'schema_version', 'scan_ref', 'analysis_contract_version', 'analysis_policy_fingerprint', 'entries', 'actor' );
		if ( array_keys( $intent ) !== $keys
			|| self::SCHEMA_VERSION !== ( $intent['schema_version'] ?? null )
			|| ! Free_Library_Source_Analysis_Evidence_Contract::valid_scan_ref( $intent['scan_ref'] ?? null )
			|| self::ANALYSIS_CONTRACT_VERSION !== ( $intent['analysis_contract_version'] ?? null )
			|| ! Free_Library_Source_Analysis_Evidence_Contract::valid_fingerprint( $intent['analysis_policy_fingerprint'] ?? null )
			|| ! self::valid_positive_int( $intent['actor'] ?? null )
			|| ! self::valid_entries( $intent['entries'] ?? null )
		) {
			return null;
		}

		return $intent;
	}

	/**
	 * Compute the domain-separated fingerprint of one valid review intent.
	 *
	 * The domain is fixed by this contract and is never accepted from the
	 * caller. The output fingerprint is consequently not part of its own
	 * material.
	 *
	 * @param array<string,mixed> $intent Validated review-intent document to fingerprint.
	 * @return string|null Fingerprint for a valid intent, or null when validation or encoding fails.
	 */
	public static function intent_fingerprint( array $intent ): ?string {
		$validated = self::validate_intent( $intent );
		if ( null === $validated ) {
			return null;
		}

		$material = array(
			'domain'                      => self::REVIEW_INTENT_DOMAIN,
			'schema_version'              => $validated['schema_version'],
			'scan_ref'                    => $validated['scan_ref'],
			'analysis_contract_version'   => $validated['analysis_contract_version'],
			'analysis_policy_fingerprint' => $validated['analysis_policy_fingerprint'],
			'entries'                     => $validated['entries'],
			'actor'                       => $validated['actor'],
		);
		$encoded  = Free_Library_Source_Canonical_JSON::encode( $material );
		return 'accepted' === ( $encoded['state'] ?? null ) && Free_Library_Source_Analysis_Evidence_Contract::valid_fingerprint( $encoded['fingerprint'] ?? null )
			? $encoded['fingerprint']
			: null;
	}

	/**
	 * Check whether the submitted entry list has the required order and values.
	 *
	 * @param mixed $entries Candidate entry list from a review intent.
	 * @return bool True when each entry and the list ordering pass validation.
	 */
	private static function valid_entries( $entries ): bool {
		if ( ! is_array( $entries ) || count( $entries ) < 1 || count( $entries ) > self::MAX_ENTRIES ) {
			return false;
		}

		$keys = array_keys( $entries );
		if ( range( 0, count( $keys ) - 1 ) !== $keys ) {
			return false;
		}

		$previous = null;
		foreach ( $entries as $entry ) {
			if ( ! is_array( $entry ) || array_keys( $entry ) !== array( 'entry_fingerprint', 'disposition', 'import_strategy' )
				|| ! Free_Library_Source_Analysis_Evidence_Contract::valid_fingerprint( $entry['entry_fingerprint'] ?? null )
				|| ! is_string( $entry['disposition'] ?? null )
				|| ! in_array( $entry['disposition'], array( 'defer', 'eligible_for_import' ), true )
			) {
				return false;
			}
			if ( null !== $previous && strcmp( $previous, $entry['entry_fingerprint'] ) >= 0 ) {
				return false;
			}
			if ( 'defer' === $entry['disposition'] && null !== ( $entry['import_strategy'] ?? null ) ) {
				return false;
			}
			if ( 'eligible_for_import' === $entry['disposition'] && ! in_array( $entry['import_strategy'] ?? null, array( 'bind_source_object', 'copy_to_managed_blob' ), true ) ) {
				return false;
			}
			$previous = $entry['entry_fingerprint'];
		}

		return true;
	}

	/**
	 * Check whether a supplied value passes the shared positive-integer validator.
	 *
	 * @param mixed $value Value to forward to positive-integer validation.
	 * @return bool True when the shared validator accepts the value.
	 */
	private static function valid_positive_int( $value ): bool {
		return Free_Library_Source_Analysis_Evidence_Contract::valid_positive_int( $value );
	}
}

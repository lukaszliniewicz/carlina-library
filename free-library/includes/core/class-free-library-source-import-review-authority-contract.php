<?php
/**
 * Pure schema-v1 contract for the trusted reviewed-entry authority seam.
 *
 * This contract is intentionally internal-only.  Its accepted authority is
 * for a caller already holding the shared database transaction; it is not a
 * REST, browser, MCP, job, checkpoint, log, or diagnostic document.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Source_Import_Review_Journal_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-source-import-review-journal-contract.php';
}
if ( ! class_exists( 'Free_Library_Source_Analysis_Evidence_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-source-analysis-evidence-contract.php';
}

/** Validate request and result envelopes for trusted reviewed-entry loading. */
final class Free_Library_Source_Import_Review_Authority_Contract {
	const SCHEMA_VERSION  = 1;
	const REVIEW_REVISION = 1;

	/**
	 * Import strategies represented by a reviewed-entry request.
	 *
	 * @var array<int,string>
	 */
	const STRATEGIES = array( 'bind_source_object', 'copy_to_managed_blob' );
	/**
	 * Terminal states accepted for unsuccessful authority results.
	 *
	 * @var array<int,string>
	 */
	const FAILURE_STATES = array( 'failed', 'conflict', 'unavailable' );
	/**
	 * Failure reasons accepted by the internal result envelope.
	 *
	 * @var array<int,string>
	 */
	const FAILURE_REASONS = array( 'invalid_request', 'not_ready', 'not_found', 'conflict', 'transient_failure' );

	/**
	 * Return the exact schema for the request and result envelopes.
	 *
	 * @return array<string,mixed> Request, result, transaction, and projection metadata.
	 */
	public static function schema(): array {
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'request'        => array(
				'exact_keys'      => array( 'schema_version', 'review_ref', 'review_revision', 'entry_fingerprint', 'import_strategy' ),
				'review_revision' => self::REVIEW_REVISION,
				'unknown_fields'  => 'forbidden',
			),
			'result'         => array(
				'exact_keys'     => array( 'schema_version', 'state', 'authority', 'reason_code' ),
				'success_state'  => 'ok',
				'failure_states' => self::FAILURE_STATES,
			),
			'transaction'    => array(
				'caller_owned'                          => true,
				'required'                              => true,
				'loader_starts_or_finishes_transaction' => false,
			),
			'projection'     => array(
				'internal_only' => true,
				'forbidden'     => array( 'transport', 'browser', 'mcp', 'job', 'checkpoint', 'log', 'diagnostic', 'path', 'locator', 'display_name', 'content_fingerprint', 'duplicate_counterpart' ),
			),
			'runtime'        => array(
				'posture'     => 'require_only',
				'constructor' => 'none',
				'io'          => false,
			),
		);
	}

	/**
	 * Validate request fields for trusted reviewed-entry lookup.
	 *
	 * @param array<string,mixed> $request Candidate request fields in canonical order.
	 * @return array<string,mixed>|null The unchanged request when valid, or null otherwise.
	 */
	public static function validate_request( array $request ): ?array {
		$keys = array( 'schema_version', 'review_ref', 'review_revision', 'entry_fingerprint', 'import_strategy' );
		if ( array_keys( $request ) !== $keys
			|| self::SCHEMA_VERSION !== ( $request['schema_version'] ?? null )
			|| ! Free_Library_Source_Import_Review_Journal_Contract::valid_review_ref( $request['review_ref'] ?? null )
			|| self::REVIEW_REVISION !== ( $request['review_revision'] ?? null )
			|| ! Free_Library_Source_Analysis_Evidence_Contract::valid_fingerprint( $request['entry_fingerprint'] ?? null )
			|| ! is_string( $request['import_strategy'] ?? null )
			|| ! in_array( $request['import_strategy'], self::STRATEGIES, true )
		) {
			return null;
		}
		return $request;
	}

	/**
	 * Validate an exact private hand-off envelope before a caller consumes it.
	 *
	 * @param array<string,mixed> $result Candidate result envelope to validate.
	 * @return bool True when its state, reason, and authority fields pass validation.
	 */
	public static function valid_result( array $result ): bool {
		$keys = array( 'schema_version', 'state', 'authority', 'reason_code' );
		if ( array_keys( $result ) !== $keys || self::SCHEMA_VERSION !== ( $result['schema_version'] ?? null ) ) {
			return false;
		}
		if ( 'ok' === ( $result['state'] ?? null ) ) {
			return 'accepted' === ( $result['reason_code'] ?? null ) && is_array( $result['authority'] ?? null ) && self::valid_authority( $result['authority'] );
		}
		return in_array( $result['state'] ?? null, self::FAILURE_STATES, true )
			&& null === ( $result['authority'] ?? null )
			&& in_array( $result['reason_code'] ?? null, self::FAILURE_REASONS, true );
	}

	/**
	 * Check the exact fields and values in a reviewed-entry authority array.
	 *
	 * @param array<string,mixed> $authority Candidate internal authority fields.
	 * @return bool True when the field sequence and values pass validation.
	 */
	private static function valid_authority( array $authority ): bool {
		$keys = array( 'review_id', 'review_entry_id', 'review_ref', 'review_revision', 'review_snapshot_fingerprint', 'review_created_by', 'scan_id', 'source_id', 'source_uuid', 'source_configuration_generation', 'scan_entry_id', 'entry_fingerprint', 'source_object_id', 'source_object_uuid', 'source_object_observation_revision', 'entry_evidence_fingerprint', 'analysis_id', 'analysis_uuid', 'analysis_evidence_fingerprint', 'analysis_contract_version', 'analysis_policy_fingerprint', 'analysis_state', 'analysis_reason_code', 'detected_media_type', 'disposition', 'import_strategy', 'entry_snapshot_fingerprint' );
		return array_keys( $authority ) === $keys
			&& self::positive( $authority['review_id'] ?? null )
			&& self::positive( $authority['review_entry_id'] ?? null )
			&& Free_Library_Source_Import_Review_Journal_Contract::valid_review_ref( $authority['review_ref'] ?? null )
			&& self::REVIEW_REVISION === ( $authority['review_revision'] ?? null )
			&& self::fingerprint( $authority['review_snapshot_fingerprint'] ?? null )
			&& self::positive( $authority['review_created_by'] ?? null )
			&& self::positive( $authority['scan_id'] ?? null )
			&& self::positive( $authority['source_id'] ?? null )
			&& Free_Library_Source_Analysis_Evidence_Contract::valid_uuid( $authority['source_uuid'] ?? null )
			&& self::positive( $authority['source_configuration_generation'] ?? null )
			&& self::positive( $authority['scan_entry_id'] ?? null )
			&& self::fingerprint( $authority['entry_fingerprint'] ?? null )
			&& self::positive( $authority['source_object_id'] ?? null )
			&& Free_Library_Source_Analysis_Evidence_Contract::valid_uuid( $authority['source_object_uuid'] ?? null )
			&& self::positive( $authority['source_object_observation_revision'] ?? null )
			&& self::fingerprint( $authority['entry_evidence_fingerprint'] ?? null )
			&& self::positive( $authority['analysis_id'] ?? null )
			&& Free_Library_Source_Analysis_Evidence_Contract::valid_uuid( $authority['analysis_uuid'] ?? null )
			&& self::fingerprint( $authority['analysis_evidence_fingerprint'] ?? null )
			&& 1 === ( $authority['analysis_contract_version'] ?? null )
			&& self::fingerprint( $authority['analysis_policy_fingerprint'] ?? null )
			&& is_string( $authority['analysis_state'] ?? null ) && strlen( $authority['analysis_state'] ) <= 64
			&& is_string( $authority['analysis_reason_code'] ?? null ) && strlen( $authority['analysis_reason_code'] ) <= 64
			&& is_string( $authority['detected_media_type'] ?? null ) && strlen( $authority['detected_media_type'] ) <= 191
			&& 'eligible_for_import' === ( $authority['disposition'] ?? null )
			&& is_string( $authority['import_strategy'] ?? null ) && in_array( $authority['import_strategy'], self::STRATEGIES, true )
			&& self::fingerprint( $authority['entry_snapshot_fingerprint'] ?? null );
	}

	/**
	 * Check whether a value passes the shared positive-integer validator.
	 *
	 * @param mixed $value Candidate value for positive-integer validation.
	 * @return bool True when the shared validator accepts the value.
	 */
	private static function positive( $value ): bool {
		return Free_Library_Source_Analysis_Evidence_Contract::valid_positive_int( $value );
	}

	/**
	 * Check whether a value passes the shared fingerprint validator.
	 *
	 * @param mixed $value Candidate fingerprint value.
	 * @return bool True when the shared validator accepts the value.
	 */
	private static function fingerprint( $value ): bool {
		return Free_Library_Source_Analysis_Evidence_Contract::valid_fingerprint( $value );
	}
}

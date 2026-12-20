<?php
/**
 * Pure schema-v1 contract for the trusted direct-source probe authority.
 *
 * This is an internal hand-off only.  It extends the existing reviewed-entry
 * application authority with the exact, server-proved local-mount observation
 * needed by direct-source execution.  The locator is intentionally present in
 * this contract because the caller is already inside the trusted process; it
 * must never cross a route, browser, MCP, job, checkpoint, log, or diagnostic
 * boundary.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Source_Import_Review_Authority_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-source-import-review-authority-contract.php';
}
if ( ! class_exists( 'Free_Library_Source_Analysis_Evidence_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-source-analysis-evidence-contract.php';
}
if ( ! class_exists( 'Free_Library_Local_Mount_Allowlist', false ) ) {
	require_once __DIR__ . '/class-free-library-local-mount-allowlist.php';
}

/** Validate the trusted in-process direct-source probe envelope. */
final class Free_Library_Source_Import_Direct_Probe_Authority_Contract {
	const SCHEMA_VERSION  = 1;
	const REVIEW_REVISION = 1;
	const IMPORT_STRATEGY = 'bind_source_object';
	const CONTRACT_DOMAIN = 'free-library/source-import-direct-probe-authority/v1';
	const MAX_IDENTIFIER  = 9007199254740991;

	/**
	 * The base reviewed-entry authority keys are intentionally repeated as a stable boundary;
	 * the direct result must remain a complete, cross-checkable base authority.
	 *
	 * @return array<int,string> Base reviewed-entry authority keys in contract order.
	 */
	public static function legacy_authority_keys(): array {
		return array(
			'review_id',
			'review_entry_id',
			'review_ref',
			'review_revision',
			'review_snapshot_fingerprint',
			'review_created_by',
			'scan_id',
			'source_id',
			'source_uuid',
			'source_configuration_generation',
			'scan_entry_id',
			'entry_fingerprint',
			'source_object_id',
			'source_object_uuid',
			'source_object_observation_revision',
			'entry_evidence_fingerprint',
			'analysis_id',
			'analysis_uuid',
			'analysis_evidence_fingerprint',
			'analysis_contract_version',
			'analysis_policy_fingerprint',
			'analysis_state',
			'analysis_reason_code',
			'detected_media_type',
			'disposition',
			'import_strategy',
			'entry_snapshot_fingerprint',
		);
	}

	/**
	 * Return the local-observation fields added to a direct probe result.
	 *
	 * @return array<int,string> Probe fields in contract order.
	 */
	public static function probe_keys(): array {
		return array(
			'locator_ref',
			'locator_fingerprint',
			'expected_size_bytes',
			'expected_etag_fingerprint',
		);
	}

	/**
	 * Return the complete base and probe authority fields in contract order.
	 *
	 * @return array<int,string> Combined authority keys in contract order.
	 */
	public static function authority_keys(): array {
		return array_merge( self::legacy_authority_keys(), self::probe_keys() );
	}

	/**
	 * Return the exact internal-only vocabulary.
	 *
	 * @return array<string,mixed> Request, result, authority, and runtime metadata.
	 */
	public static function schema(): array {
		return array(
			'schema_version'  => self::SCHEMA_VERSION,
			'contract_domain' => self::CONTRACT_DOMAIN,
			'request'         => array(
				'exact_keys'      => array( 'schema_version', 'review_ref', 'review_revision', 'entry_fingerprint', 'import_strategy' ),
				'review_revision' => self::REVIEW_REVISION,
				'import_strategy' => self::IMPORT_STRATEGY,
				'unknown_fields'  => 'forbidden',
			),
			'result'          => array(
				'exact_keys'     => array( 'schema_version', 'state', 'authority', 'reason_code' ),
				'success_state'  => 'ok',
				'failure_states' => array( 'failed', 'conflict', 'unavailable' ),
			),
			'authority'       => array(
				'exact_keys'                => self::authority_keys(),
				'legacy_authority'          => self::legacy_authority_keys(),
				'probe_fields'              => self::probe_keys(),
				'source_type'               => 'local_mount',
				'observation_state'         => 'available',
				'expected_size_bytes'       => 'bounded_nonnegative_int',
				'expected_etag_fingerprint' => 'required_sha256_hex',
			),
			'projection'      => array(
				'internal_only'           => true,
				'trusted_in_process_only' => array( 'locator_ref' ),
				'forbidden'               => array( 'route', 'browser', 'mcp', 'job', 'checkpoint', 'log', 'diagnostic', 'path', 'source_bytes', 'policy', 'binding', 'blob', 'deletion' ),
			),
			'runtime'         => array(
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
	 * Validate the exact reviewed-entry request while narrowing it to direct source.
	 *
	 * @param array<string,mixed> $request Exact reviewed-entry request fields.
	 * @return array<string,mixed>|null Validated request for the direct-source strategy, or null otherwise.
	 */
	public static function validate_request( array $request ): ?array {
		$validated = Free_Library_Source_Import_Review_Authority_Contract::validate_request( $request );
		if ( null === $validated || self::IMPORT_STRATEGY !== $validated['import_strategy'] ) {
			return null;
		}
		return $validated;
	}

	/**
	 * Validate a complete direct probe result.  The base authority is checked
	 * by its existing contract; this class adds only the local observation proof.
	 *
	 * @param array<string,mixed> $result Candidate complete direct probe result.
	 * @return bool True when the base result and local observation fields pass validation.
	 */
	public static function valid_result( array $result ): bool {
		$keys = array( 'schema_version', 'state', 'authority', 'reason_code' );
		if ( array_keys( $result ) !== $keys || self::SCHEMA_VERSION !== ( $result['schema_version'] ?? null ) ) {
			return false;
		}
		if ( 'ok' !== ( $result['state'] ?? null ) ) {
			return in_array( $result['state'] ?? null, array( 'failed', 'conflict', 'unavailable' ), true )
				&& null === ( $result['authority'] ?? null )
				&& in_array( $result['reason_code'] ?? null, array( 'invalid_request', 'not_ready', 'not_found', 'conflict', 'transient_failure', 'rollback_unconfirmed' ), true );
		}

		$authority = $result['authority'] ?? null;
		if ( 'accepted' !== ( $result['reason_code'] ?? null ) || ! is_array( $authority ) || ! self::valid_authority( $authority ) ) {
			return false;
		}

		$legacy = array();
		foreach ( self::legacy_authority_keys() as $key ) {
			$legacy[ $key ] = $authority[ $key ];
		}
		return Free_Library_Source_Import_Review_Authority_Contract::valid_result(
			array(
				'schema_version' => Free_Library_Source_Import_Review_Authority_Contract::SCHEMA_VERSION,
				'state'          => 'ok',
				'authority'      => $legacy,
				'reason_code'    => 'accepted',
			)
		);
	}

	/**
	 * Check the base result and exact local observation fields in the authority.
	 *
	 * @param array<string,mixed> $authority Candidate direct probe authority fields.
	 * @return bool True when the base contract and local observation checks pass.
	 */
	private static function valid_authority( array $authority ): bool {
		if ( array_keys( $authority ) !== self::authority_keys() ) {
			return false;
		}

		$legacy = array();
		foreach ( self::legacy_authority_keys() as $key ) {
			$legacy[ $key ] = $authority[ $key ];
		}
		$legacy_result = array(
			'schema_version' => Free_Library_Source_Import_Review_Authority_Contract::SCHEMA_VERSION,
			'state'          => 'ok',
			'authority'      => $legacy,
			'reason_code'    => 'accepted',
		);
		if ( ! Free_Library_Source_Import_Review_Authority_Contract::valid_result( $legacy_result ) ) {
			return false;
		}

		return Free_Library_Local_Mount_Allowlist::valid_locator( $authority['locator_ref'] )
			&& self::valid_fingerprint( $authority['locator_fingerprint'] )
			&& hash_equals( hash( 'sha256', $authority['locator_ref'] ), $authority['locator_fingerprint'] )
			&& self::valid_size_bytes( $authority['expected_size_bytes'] )
			&& self::valid_fingerprint( $authority['expected_etag_fingerprint'] )
			&& self::IMPORT_STRATEGY === $authority['import_strategy'];
	}

	/**
	 * Check whether a value is a bounded non-negative byte count.
	 *
	 * @param mixed $value Candidate expected-size value.
	 * @return bool True when the value is within the accepted size range.
	 */
	public static function valid_size_bytes( $value ): bool {
		return is_int( $value ) && 0 <= $value && $value <= self::MAX_IDENTIFIER;
	}

	/**
	 * Check whether a value is a valid root-relative local-mount locator.
	 *
	 * @param mixed $value Candidate locator value.
	 * @return bool True when the local-mount allowlist accepts the locator.
	 */
	public static function valid_locator( $value ): bool {
		return Free_Library_Local_Mount_Allowlist::valid_locator( $value );
	}

	/**
	 * Check whether a value is a lowercase SHA-256 fingerprint.
	 *
	 * @param mixed $value Candidate fingerprint value.
	 * @return bool True when the value matches the fingerprint format.
	 */
	public static function valid_fingerprint( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $value );
	}
}

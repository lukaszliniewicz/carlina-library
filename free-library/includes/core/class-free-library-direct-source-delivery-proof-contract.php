<?php
/**
 * Pure schema-v1 contract for direct source delivery proof.
 *
 * This declaration owns only the path-free, server-derived evidence which
 * pins one catalogue binding to one reviewed source-object observation.  It
 * performs no I/O, persistence, policy evaluation, or delivery work.  The
 * proof's creation timestamp is store metadata and is intentionally absent
 * from the caller material and its fingerprint.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Source_Canonical_JSON', false ) ) {
	require_once __DIR__ . '/class-free-library-source-canonical-json.php';
}

/** Validate path-free proof material for an externally retained source binding. */
final class Free_Library_Direct_Source_Delivery_Proof_Contract {
	const SCHEMA_VERSION         = 1;
	const PROOF_CONTRACT_VERSION = 1;
	const CONTRACT_DOMAIN        = 'free-library/direct-source-delivery-proof/v1';
	const MAX_IDENTIFIER         = 9007199254740991;

	/**
	 * Return the exact proof material keys in canonical order.
	 *
	 * @return array<int,string> Proof material field names in canonical order.
	 */
	public static function proof_keys(): array {
		return array(
			'proof_contract_version',
			'binding_id',
			'binding_revision',
			'binding_fingerprint',
			'source_object_id',
			'source_configuration_generation',
			'source_object_observation_revision',
			'expected_size_bytes',
			'expected_etag_fingerprint',
			'admission_fingerprint',
			'created_by',
		);
	}

	/**
	 * Return the exact complete-proof keys, with only the derived fingerprint
	 * appended to caller material.
	 *
	 * @return array<int,string> Complete proof field names with the fingerprint last.
	 */
	public static function complete_proof_keys(): array {
		$keys   = self::proof_keys();
		$keys[] = 'proof_fingerprint';
		return $keys;
	}

	/**
	 * Return the inert proof vocabulary and runtime boundary.
	 *
	 * `created_at` belongs to store metadata rather than caller material.
	 *
	 * @return array<string,mixed> Proof and runtime boundary metadata.
	 */
	public static function schema(): array {
		return array(
			'schema_version'         => self::SCHEMA_VERSION,
			'proof_contract_version' => self::PROOF_CONTRACT_VERSION,
			'contract_domain'        => self::CONTRACT_DOMAIN,
			'proof'                  => array(
				'exact_keys'         => self::proof_keys(),
				'complete_keys'      => self::complete_proof_keys(),
				'unknown_fields'     => 'forbidden',
				'caller_fingerprint' => 'forbidden',
				'created_at'         => 'store_metadata_only',
			),
			'fingerprint'            => array(
				'domain'        => self::CONTRACT_DOMAIN,
				'algorithm'     => 'sha256_canonical_json',
				'caller_output' => 'forbidden',
			),
			'store_metadata'         => array(
				'exact_keys' => array( 'created_at' ),
				'created_at' => 'store_owned',
			),
			'runtime'                => array(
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
	 * Validate exact proof material before its server-derived fingerprint is
	 * added.
	 *
	 * @param array<string,mixed> $proof Candidate proof material with exact field order.
	 * @return array<string,mixed>|null Validated proof material, or null when it is invalid.
	 */
	public static function validate_proof( array $proof ): ?array {
		$keys = self::proof_keys();
		if ( array_keys( $proof ) !== $keys
			|| self::PROOF_CONTRACT_VERSION !== ( $proof['proof_contract_version'] ?? null )
			|| ! self::valid_uuid( $proof['binding_id'] ?? null )
			|| ! self::valid_positive_int( $proof['binding_revision'] ?? null )
			|| ! self::valid_fingerprint( $proof['binding_fingerprint'] ?? null )
			|| ! self::valid_uuid( $proof['source_object_id'] ?? null )
			|| ! self::valid_positive_int( $proof['source_configuration_generation'] ?? null )
			|| ! self::valid_positive_int( $proof['source_object_observation_revision'] ?? null )
			|| ! self::valid_size_bytes( $proof['expected_size_bytes'] ?? null )
			|| ! self::valid_fingerprint( $proof['expected_etag_fingerprint'] ?? null )
			|| ! self::valid_fingerprint( $proof['admission_fingerprint'] ?? null )
			|| ! self::valid_positive_int( $proof['created_by'] ?? null )
		) {
			return null;
		}

		return array(
			'proof_contract_version'             => self::PROOF_CONTRACT_VERSION,
			'binding_id'                         => $proof['binding_id'],
			'binding_revision'                   => $proof['binding_revision'],
			'binding_fingerprint'                => $proof['binding_fingerprint'],
			'source_object_id'                   => $proof['source_object_id'],
			'source_configuration_generation'    => $proof['source_configuration_generation'],
			'source_object_observation_revision' => $proof['source_object_observation_revision'],
			'expected_size_bytes'                => $proof['expected_size_bytes'],
			'expected_etag_fingerprint'          => $proof['expected_etag_fingerprint'],
			'admission_fingerprint'              => $proof['admission_fingerprint'],
			'created_by'                         => $proof['created_by'],
		);
	}

	/**
	 * Add the server-derived fingerprint to exact proof material.
	 *
	 * A caller-supplied proof fingerprint is not accepted as material and can
	 * therefore never be mistaken for server-derived evidence.
	 *
	 * @param array<string,mixed> $proof Validated proof material without a caller fingerprint.
	 * @return array<string,mixed>|null Proof material with its derived fingerprint, or null on validation failure.
	 */
	public static function materialize_proof( array $proof ): ?array {
		$validated   = self::validate_proof( $proof );
		$fingerprint = null === $validated ? null : self::proof_fingerprint( $validated );
		if ( null === $validated || null === $fingerprint ) {
			return null;
		}
		$validated['proof_fingerprint'] = $fingerprint;
		return $validated;
	}

	/**
	 * Validate a complete proof read back from storage.
	 *
	 * Database integer columns may be returned as canonical decimal strings.
	 * Only this complete-readback method accepts those strings; the caller
	 * material and fingerprint method require native bounded integers.
	 *
	 * @param array<string,mixed> $proof Complete proof read from storage.
	 * @return array<string,mixed>|null Validated complete proof, or null when readback does not match.
	 */
	public static function validate_complete_proof( array $proof ): ?array {
		$keys = self::complete_proof_keys();
		if ( array_keys( $proof ) !== $keys || ! self::valid_fingerprint( $proof['proof_fingerprint'] ?? null ) ) {
			return null;
		}

		$material = array();
		foreach ( self::proof_keys() as $key ) {
			$material[ $key ] = $proof[ $key ];
		}
		$contract_version = self::database_positive_int( $material['proof_contract_version'] ?? null );
		$size             = self::database_size_bytes( $material['expected_size_bytes'] ?? null );
		if ( null === $contract_version || null === $size ) {
			return null;
		}
		$material['proof_contract_version'] = $contract_version;
		$material['expected_size_bytes']    = $size;
		foreach ( array( 'binding_revision', 'source_configuration_generation', 'source_object_observation_revision', 'created_by' ) as $key ) {
			$normalized = self::database_positive_int( $material[ $key ] ?? null );
			if ( null === $normalized ) {
				return null;
			}
			$material[ $key ] = $normalized;
		}

		$validated = self::validate_proof( $material );
		$expected  = null === $validated ? null : self::proof_fingerprint( $validated );
		if ( null === $validated || null === $expected || ! hash_equals( $expected, $proof['proof_fingerprint'] ) ) {
			return null;
		}
		$validated['proof_fingerprint'] = $proof['proof_fingerprint'];
		return $validated;
	}

	/**
	 * Compute the domain-separated fingerprint for exact proof material.
	 *
	 * @param array<string,mixed> $proof Candidate proof material to fingerprint.
	 * @return string|null Fingerprint for valid proof material, or null when validation or encoding fails.
	 */
	public static function proof_fingerprint( array $proof ): ?string {
		$validated = self::validate_proof( $proof );
		if ( null === $validated ) {
			return null;
		}
		$document = array( 'domain' => self::CONTRACT_DOMAIN );
		foreach ( self::proof_keys() as $key ) {
			$document[ $key ] = $validated[ $key ];
		}
		$encoded = Free_Library_Source_Canonical_JSON::encode( $document );
		return 'accepted' === ( $encoded['state'] ?? null ) && self::valid_fingerprint( $encoded['fingerprint'] ?? null )
			? $encoded['fingerprint']
			: null;
	}

	/**
	 * Check whether a value matches the accepted lowercase UUID format.
	 *
	 * @param mixed $value Candidate binding or source-object identifier.
	 * @return bool True when the value matches the UUID format.
	 */
	public static function valid_uuid( $value ): bool {
		return is_string( $value )
			&& strtolower( $value ) === $value
			&& 1 === preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $value );
	}

	/**
	 * Check whether a value is a bounded positive integer.
	 *
	 * @param mixed $value Candidate identifier value.
	 * @return bool True when the value is within the accepted positive range.
	 */
	public static function valid_positive_int( $value ): bool {
		return is_int( $value ) && 0 < $value && $value <= self::MAX_IDENTIFIER;
	}

	/**
	 * Check whether a value is a bounded non-negative byte count.
	 *
	 * @param mixed $value Candidate byte-count value.
	 * @return bool True when the value is within the accepted size range.
	 */
	public static function valid_size_bytes( $value ): bool {
		return is_int( $value ) && 0 <= $value && $value <= self::MAX_IDENTIFIER;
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

	/**
	 * Normalize a positive integer or canonical database decimal string.
	 *
	 * @param mixed $value Candidate database identifier value.
	 * @return int|null Bounded integer value, or null when the value is not accepted.
	 */
	private static function database_positive_int( $value ): ?int {
		if ( self::valid_positive_int( $value ) ) {
			return $value;
		}
		if ( ! is_string( $value ) || 1 !== preg_match( '/^[1-9][0-9]*$/D', $value ) ) {
			return null;
		}
		$integer = (int) $value;
		return self::valid_positive_int( $integer ) && (string) $integer === $value ? $integer : null;
	}

	/**
	 * Normalize a non-negative integer or canonical database decimal string.
	 *
	 * @param mixed $value Candidate database size value.
	 * @return int|null Bounded byte count, or null when the value is not accepted.
	 */
	private static function database_size_bytes( $value ): ?int {
		if ( self::valid_size_bytes( $value ) ) {
			return $value;
		}
		if ( ! is_string( $value ) || 1 !== preg_match( '/^(0|[1-9][0-9]*)$/D', $value ) ) {
			return null;
		}
		$integer = (int) $value;
		return self::valid_size_bytes( $integer ) && (string) $integer === $value ? $integer : null;
	}
}

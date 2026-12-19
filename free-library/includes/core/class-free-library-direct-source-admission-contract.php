<?php
/**
 * Pure schema-v1 admission contract for externally retained direct sources.
 *
 * This declaration describes only server-derived deployment authority.  It
 * does not inspect a source, persist an admission, evaluate policy, or grant
 * delivery authority.  The registry and later proof relation consume its
 * exact canonical representation inside a trusted server boundary.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Source_Canonical_JSON', false ) ) {
	require_once __DIR__ . '/class-free-library-source-canonical-json.php';
}

/** Validate the exact material for an externally retained direct-source admission. */
final class Free_Library_Direct_Source_Admission_Contract {
	const SCHEMA_VERSION           = 1;
	const CONTRACT_DOMAIN          = 'free-library/direct-source-admission/v1';
	const SOURCE_TYPE              = 'local_mount';
	const OWNERSHIP_MODEL          = 'externally_owned';
	const RETENTION_RESPONSIBILITY = 'operator_retained';
	const MAX_IDENTIFIER           = 9007199254740991;

	/**
	 * Return the exact server-derived material keys in canonical order.
	 *
	 * @return array<int,string> Required admission keys in their canonical order.
	 */
	public static function admission_keys(): array {
		return array(
			'schema_version',
			'source_uuid',
			'source_type',
			'source_configuration_generation',
			'ownership_model',
			'retention_responsibility',
			'read_only',
			'direct_delivery',
			'library_delete_authority',
		);
	}

	/**
	 * Return the exact complete-admission keys in canonical order.
	 *
	 * @return array<int,string> Required complete-admission keys in canonical order.
	 */
	public static function complete_admission_keys(): array {
		$keys   = self::admission_keys();
		$keys[] = 'admission_fingerprint';
		return $keys;
	}

	/**
	 * Return the inert admission vocabulary and redaction boundary.
	 *
	 * @return array<string,mixed> Schema metadata for admission and its redaction boundary.
	 */
	public static function schema(): array {
		return array(
			'schema_version'  => self::SCHEMA_VERSION,
			'contract_domain' => self::CONTRACT_DOMAIN,
			'admission'       => array(
				'exact_keys'               => self::admission_keys(),
				'complete_keys'            => self::complete_admission_keys(),
				'source_type'              => self::SOURCE_TYPE,
				'ownership_model'          => self::OWNERSHIP_MODEL,
				'retention_responsibility' => self::RETENTION_RESPONSIBILITY,
				'fixed_values'             => array(
					'read_only'                => true,
					'direct_delivery'          => true,
					'library_delete_authority' => false,
				),
				'unknown_fields'           => 'forbidden',
				'caller_fingerprint'       => 'forbidden',
			),
			'fingerprint'     => array(
				'domain'        => self::CONTRACT_DOMAIN,
				'algorithm'     => 'sha256_canonical_json',
				'caller_output' => 'forbidden',
			),
			'runtime'         => array(
				'posture'            => 'require_only',
				'io'                 => false,
				'persistence'        => false,
				'policy_authority'   => false,
				'delivery_authority' => false,
			),
		);
	}

	/**
	 * Validate exact admission material before its server-derived fingerprint
	 * is added.
	 *
	 * @param array<string,mixed> $admission Candidate exact admission fields.
	 * @return array<string,mixed>|null Validated admission fields, or null when they do not match.
	 */
	public static function validate_admission( array $admission ): ?array {
		$keys = self::admission_keys();
		if ( array_keys( $admission ) !== $keys
			|| self::SCHEMA_VERSION !== ( $admission['schema_version'] ?? null )
			|| ! self::valid_uuid( $admission['source_uuid'] ?? null )
			|| self::SOURCE_TYPE !== ( $admission['source_type'] ?? null )
			|| ! self::valid_positive_int( $admission['source_configuration_generation'] ?? null )
			|| self::OWNERSHIP_MODEL !== ( $admission['ownership_model'] ?? null )
			|| self::RETENTION_RESPONSIBILITY !== ( $admission['retention_responsibility'] ?? null )
			|| true !== ( $admission['read_only'] ?? null )
			|| true !== ( $admission['direct_delivery'] ?? null )
			|| false !== ( $admission['library_delete_authority'] ?? null )
		) {
			return null;
		}

		return array(
			'schema_version'                  => self::SCHEMA_VERSION,
			'source_uuid'                     => $admission['source_uuid'],
			'source_type'                     => self::SOURCE_TYPE,
			'source_configuration_generation' => $admission['source_configuration_generation'],
			'ownership_model'                 => self::OWNERSHIP_MODEL,
			'retention_responsibility'        => self::RETENTION_RESPONSIBILITY,
			'read_only'                       => true,
			'direct_delivery'                 => true,
			'library_delete_authority'        => false,
		);
	}

	/**
	 * Add the server-derived fingerprint to exact admission material.
	 *
	 * @param array<string,mixed> $admission Candidate exact admission fields without a caller fingerprint.
	 * @return array<string,mixed>|null Admission with the server-derived fingerprint, or null on validation failure.
	 */
	public static function materialize_admission( array $admission ): ?array {
		$validated   = self::validate_admission( $admission );
		$fingerprint = null === $validated ? null : self::admission_fingerprint( $validated );
		if ( null === $validated || null === $fingerprint ) {
			return null;
		}
		$validated['admission_fingerprint'] = $fingerprint;
		return $validated;
	}

	/**
	 * Validate a complete admission, accepting only a decimal database string
	 * for the generation field where a driver cannot return an integer.  The
	 * returned value always uses the bounded integer representation.
	 *
	 * @param array<string,mixed> $admission Candidate complete admission fields.
	 * @return array<string,mixed>|null Validated admission with its fingerprint, or null when it is invalid.
	 */
	public static function validate_complete_admission( array $admission ): ?array {
		$keys = self::complete_admission_keys();
		if ( array_keys( $admission ) !== $keys || ! self::valid_fingerprint( $admission['admission_fingerprint'] ?? null ) ) {
			return null;
		}

		$material = array();
		foreach ( self::admission_keys() as $key ) {
			$material[ $key ] = $admission[ $key ];
		}
		$generation = self::database_positive_int( $material['source_configuration_generation'] ?? null );
		if ( null === $generation ) {
			return null;
		}
		$material['source_configuration_generation'] = $generation;
		$validated                                   = self::validate_admission( $material );
		if ( null === $validated ) {
			return null;
		}
		$expected = self::admission_fingerprint( $validated );
		if ( null === $expected || ! hash_equals( $expected, $admission['admission_fingerprint'] ) ) {
			return null;
		}
		$validated['admission_fingerprint'] = $admission['admission_fingerprint'];
		return $validated;
	}

	/**
	 * Compute the domain-separated fingerprint for exact material.
	 *
	 * @param array<string,mixed> $admission Candidate exact admission fields to fingerprint.
	 * @return string|null Fingerprint for valid admission material, or null when it fails validation.
	 */
	public static function admission_fingerprint( array $admission ): ?string {
		$validated = self::validate_admission( $admission );
		if ( null === $validated ) {
			return null;
		}
		$document = array( 'domain' => self::CONTRACT_DOMAIN );
		foreach ( self::admission_keys() as $key ) {
			$document[ $key ] = $validated[ $key ];
		}
		$encoded = Free_Library_Source_Canonical_JSON::encode( $document );
		return 'accepted' === ( $encoded['state'] ?? null ) && self::valid_fingerprint( $encoded['fingerprint'] ?? null )
			? $encoded['fingerprint']
			: null;
	}

	/**
	 * Check whether a value is a lowercase UUID in the accepted format.
	 *
	 * @param mixed $value Candidate UUID value.
	 * @return bool True when the value matches the contract's UUID check.
	 */
	public static function valid_uuid( $value ): bool {
		return is_string( $value )
			&& strtolower( $value ) === $value
			&& 1 === preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $value );
	}

	/**
	 * Check whether a value is a positive integer within the identifier limit.
	 *
	 * @param mixed $value Candidate identifier value.
	 * @return bool True when the value is within the accepted integer range.
	 */
	public static function valid_positive_int( $value ): bool {
		return is_int( $value ) && $value > 0 && $value <= self::MAX_IDENTIFIER;
	}

	/**
	 * Check whether a value is a lowercase hexadecimal SHA-256 fingerprint.
	 *
	 * @param mixed $value Candidate fingerprint value.
	 * @return bool True when the value has the required fingerprint format.
	 */
	private static function valid_fingerprint( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $value );
	}

	/**
	 * Convert an accepted integer or decimal database string to its integer form.
	 *
	 * @param mixed $value Candidate database value for the generation field.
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
}

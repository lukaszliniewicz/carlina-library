<?php
/**
 * Inert registry for explicitly supplied durable-job handlers.
 *
 * This registry never discovers or constructs a handler and never executes a
 * handler. It only records already-created implementations and validates
 * their exact contract-owned payloads before a future store persists them.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! interface_exists( 'Free_Library_Durable_Job_Handler' ) ) {
	require_once __DIR__ . '/interface-free-library-durable-job-handler.php';
}
if ( ! class_exists( 'Free_Library_Source_Boundary_Contract' ) ) {
	require_once __DIR__ . '/class-free-library-source-boundary-contract.php';
}
if ( ! class_exists( 'Free_Library_Source_Canonical_JSON' ) ) {
	require_once __DIR__ . '/class-free-library-source-canonical-json.php';
}

/** Hold explicitly supplied handlers and validate their payloads. */
final class Free_Library_Durable_Job_Handler_Registry {
	/**
	 * Registered handlers indexed by job kind and schema version.
	 *
	 * @var array<string,array<int,Free_Library_Durable_Job_Handler>>
	 */
	private $handlers = array();

	/**
	 * Results returned while handlers were added, in insertion order.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	private $registration_results = array();

	/**
	 * Register only handlers that have already been created by an explicit
	 * composition boundary.
	 *
	 * @param array<int,mixed> $handlers Already-created handlers to add in order.
	 */
	public function __construct( array $handlers = array() ) {
		foreach ( $handlers as $handler ) {
			$this->registration_results[] = $this->add( $handler );
		}
	}

	/**
	 * Add one handler after validating its finite contract pair.
	 *
	 * @param mixed $handler Handler candidate to validate and add.
	 * @return array<string,mixed> Finite registration result.
	 */
	public function add( $handler ): array {
		if ( ! $handler instanceof Free_Library_Durable_Job_Handler ) {
			return self::failure( 'invalid_handler' );
		}

		try {
			$kind           = $handler->job_kind();
			$schema_version = $handler->schema_version();
		} catch ( Throwable $exception ) {
			return self::failure( 'handler_descriptor_failed' );
		}
		if ( '' === $kind ) {
			return self::failure( 'handler_descriptor_failed' );
		}

		$contract = self::contract_for_pair( $kind, $schema_version );
		if ( 'accepted' !== $contract['state'] ) {
			return self::failure( $contract['reason'] );
		}
		if ( isset( $this->handlers[ $kind ][ $schema_version ] ) ) {
			return self::failure( 'duplicate_job_handler' );
		}

		if ( ! isset( $this->handlers[ $kind ] ) ) {
			$this->handlers[ $kind ] = array();
		}
		$this->handlers[ $kind ][ $schema_version ] = $handler;
		return array(
			'state'          => 'accepted',
			'reason'         => 'accepted',
			'job_kind'       => $kind,
			'schema_version' => $schema_version,
		);
	}

	/**
	 * Return one exactly registered handler.
	 *
	 * @param string $kind           Registered job kind.
	 * @param int    $schema_version Payload schema version.
	 * @return Free_Library_Durable_Job_Handler|null Matching handler, or null when absent.
	 */
	public function get( string $kind, int $schema_version ) {
		if ( ! isset( $this->handlers[ $kind ][ $schema_version ] ) ) {
			return null;
		}
		return $this->handlers[ $kind ][ $schema_version ];
	}

	/**
	 * Return the job kinds that currently have at least one registered handler,
	 * in first-registration order.
	 *
	 * @return array<int,string> Claimable job kinds.
	 */
	public function claimable_kinds(): array {
		$kinds = array();
		foreach ( $this->handlers as $kind => $versions ) {
			if ( '' !== $kind && array() !== $versions ) {
				$kinds[] = $kind;
			}
		}
		return $kinds;
	}

	/**
	 * Return the constructor/add result history in insertion order.
	 *
	 * @return array<int,array<string,mixed>> Registration results in insertion order.
	 */
	public function get_registration_results(): array {
		return $this->registration_results;
	}

	/**
	 * Validate one exact handler payload and return its canonical persistence
	 * representation. No rejected candidate data or exception detail escapes.
	 *
	 * @param string              $kind           Registered job kind.
	 * @param int                 $schema_version Payload schema version.
	 * @param array<string,mixed> $payload        Candidate payload to validate.
	 * @return array<string,mixed> Finite validation result, including canonical payload when accepted.
	 */
	public function validate_payload( string $kind, int $schema_version, array $payload ): array {
		if ( null === $this->get( $kind, $schema_version ) ) {
			return self::failure( 'handler_not_registered' );
		}

		$contract = self::contract_for_pair( $kind, $schema_version );
		if ( 'accepted' !== $contract['state'] ) {
			return self::failure( $contract['reason'] );
		}
		$field_types = $contract['field_types'];
		if ( array_keys( $field_types ) !== array_keys( $payload ) ) {
			return self::failure( 'payload_invalid_shape' );
		}
		if ( self::contains_forbidden_field( $payload, $contract['forbidden_fields'], 0 ) ) {
			return self::failure( 'payload_forbidden_field' );
		}
		foreach ( $field_types as $field => $type ) {
			if ( ! self::field_value_is_valid( $payload[ $field ], $type, $contract['opaque_id_bounds'] ) ) {
				return self::failure( 'payload_invalid_type' );
			}
		}

		$encoded = Free_Library_Source_Canonical_JSON::encode( $payload );
		if ( 'accepted' !== ( $encoded['state'] ?? null ) || ! isset( $encoded['payload'], $encoded['fingerprint'] ) ) {
			$canonical_reason = $encoded['reason'] ?? '';
			$reason           = '' !== $canonical_reason && 0 === strpos( $canonical_reason, 'payload_' ) ? $canonical_reason : 'payload_' . $canonical_reason;
			return self::failure( $reason );
		}

		return array(
			'state'          => 'accepted',
			'reason'         => 'accepted',
			'job_kind'       => $kind,
			'schema_version' => $schema_version,
			'payload'        => $encoded['payload'],
			'fingerprint'    => $encoded['fingerprint'],
		);
	}

	/**
	 * Load and defensively validate the contract evidence for one pair.
	 *
	 * @param string $kind           Job kind from the caller.
	 * @param int    $schema_version Payload schema version from the caller.
	 * @return array<string,mixed> Validated contract evidence or a finite rejection.
	 */
	private static function contract_for_pair( string $kind, int $schema_version ): array {
		try {
			$schema = Free_Library_Source_Boundary_Contract::get_schema();
		} catch ( Throwable $exception ) {
			return array(
				'state'  => 'rejected',
				'reason' => 'malformed_contract',
			);
		}
		if ( 1 !== ( $schema['schema_version'] ?? null ) || ! isset( $schema['job_contract']['payload_schemas'], $schema['job_contract']['payload_field_types'], $schema['job_contract']['scalar_bounds']['opaque_id'], $schema['job_contract']['documents'], $schema['redaction']['forbidden_durable_job_fields'] ) || ! is_array( $schema['job_contract'] ) || ! is_array( $schema['job_contract']['payload_schemas'] ) || ! is_array( $schema['job_contract']['payload_field_types'] ) || ! is_array( $schema['job_contract']['scalar_bounds'] ) || ! is_array( $schema['job_contract']['scalar_bounds']['opaque_id'] ) || ! is_array( $schema['job_contract']['documents'] ) || ! is_array( $schema['redaction'] ) || ! is_array( $schema['redaction']['forbidden_durable_job_fields'] ) ) {
			return array(
				'state'  => 'rejected',
				'reason' => 'malformed_contract',
			);
		}

		$declared_types = $schema['job_contract']['payload_field_types'];
		$forbidden      = $schema['redaction']['forbidden_durable_job_fields'];
		$opaque_bounds  = $schema['job_contract']['scalar_bounds']['opaque_id'];
		if ( ! self::valid_string_list( $declared_types, true ) || ! self::valid_string_list( $forbidden, true ) ) {
			return array(
				'state'  => 'rejected',
				'reason' => 'malformed_contract',
			);
		}
		if (
			array( 'minimum_utf8_bytes', 'maximum_utf8_bytes', 'ascii_controls', 'leading_or_trailing_php_trim' ) !== array_keys( $opaque_bounds )
			|| 1 !== $opaque_bounds['minimum_utf8_bytes']
			|| 191 !== $opaque_bounds['maximum_utf8_bytes']
			|| 'forbidden' !== $opaque_bounds['ascii_controls']
			|| 'forbidden' !== $opaque_bounds['leading_or_trailing_php_trim']
			|| Free_Library_Source_Canonical_JSON::MAX_ENCODED_BYTES !== ( $schema['job_contract']['documents']['maximum_bytes'] ?? null )
			|| Free_Library_Source_Canonical_JSON::MAX_DEPTH !== ( $schema['job_contract']['documents']['maximum_depth'] ?? null )
		) {
			return array(
				'state'  => 'rejected',
				'reason' => 'malformed_contract',
			);
		}
		foreach ( $declared_types as $type ) {
			if ( ! self::valid_field_type( $type ) ) {
				return array(
					'state'  => 'rejected',
					'reason' => 'malformed_contract',
				);
			}
		}

		$payload_schemas = $schema['job_contract']['payload_schemas'];
		$declared_kinds  = $schema['finite_values']['job_kinds'] ?? null;
		if ( ! is_array( $schema['finite_values'] ?? null ) || ! self::valid_string_list( $declared_kinds, true ) || array_keys( $payload_schemas ) !== $declared_kinds ) {
			return array(
				'state'  => 'rejected',
				'reason' => 'malformed_contract',
			);
		}
		foreach ( $payload_schemas as $candidate_kind => $versions ) {
			if ( ! is_string( $candidate_kind ) || ! in_array( $candidate_kind, $declared_kinds, true ) || ! is_array( $versions ) || array() === $versions ) {
				return array(
					'state'  => 'rejected',
					'reason' => 'malformed_contract',
				);
			}
			foreach ( $versions as $candidate_version => $field_types ) {
				$schema_version_type = is_array( $field_types ) ? ( $field_types['schema_version'] ?? null ) : null;
				if ( ! is_int( $candidate_version ) || 0 >= $candidate_version || ! is_array( $field_types ) || array() === $field_types || 'schema_version' !== (string) array_key_first( $field_types ) || ! self::literal_type_matches_version( $schema_version_type, $candidate_version ) ) {
					return array(
						'state'  => 'rejected',
						'reason' => 'malformed_contract',
					);
				}
				foreach ( $field_types as $field => $type ) {
					if ( ! is_string( $field ) || '' === $field || ! is_string( $type ) || ! in_array( $type, $declared_types, true ) || in_array( $field, $forbidden, true ) ) {
						return array(
							'state'  => 'rejected',
							'reason' => 'malformed_contract',
						);
					}
				}
			}
		}

		if ( ! array_key_exists( $kind, $payload_schemas ) ) {
			return array(
				'state'  => 'rejected',
				'reason' => 'unknown_job_kind',
			);
		}
		if ( ! array_key_exists( $schema_version, $payload_schemas[ $kind ] ) ) {
			return array(
				'state'  => 'rejected',
				'reason' => 'unsupported_schema_version',
			);
		}
		return array(
			'state'            => 'accepted',
			'reason'           => 'accepted',
			'field_types'      => $payload_schemas[ $kind ][ $schema_version ],
			'forbidden_fields' => $forbidden,
			'opaque_id_bounds' => $opaque_bounds,
		);
	}

	/**
	 * Validate a non-empty list of strings, optionally requiring uniqueness.
	 *
	 * @param mixed $values Candidate list to validate.
	 * @param bool  $unique Whether duplicate values are rejected.
	 * @return bool Whether the list satisfies the requested constraints.
	 */
	private static function valid_string_list( $values, bool $unique ): bool {
		if ( ! is_array( $values ) || array_values( $values ) !== $values || array() === $values ) {
			return false;
		}
		$seen = array();
		foreach ( $values as $value ) {
			if ( ! is_string( $value ) || '' === $value || ( $unique && isset( $seen[ $value ] ) ) ) {
				return false;
			}
			$seen[ $value ] = true;
		}
		return true;
	}

	/**
	 * Check whether a field type uses the supported type vocabulary.
	 *
	 * @param string $type Field type to validate.
	 * @return bool Whether the field type is supported.
	 */
	private static function valid_field_type( string $type ): bool {
		if ( in_array( $type, array( 'opaque_id', 'nullable_opaque_id', 'sha256_lower_hex', 'nullable_sha256_lower_hex', 'positive_int' ), true ) ) {
			return true;
		}
		if ( 1 === preg_match( '/^literal:([1-9][0-9]*)$/D', $type, $matches ) ) {
			return self::positive_decimal_fits_integer( $matches[1] );
		}
		return 1 === preg_match( '/^bounded_positive_int:([1-9][0-9]*)$/D', $type, $matches ) && self::positive_decimal_fits_integer( $matches[1] );
	}

	/**
	 * Require an exact, bounded literal type for the declared payload version.
	 *
	 * @param mixed $type    Declared field type.
	 * @param int   $version Payload schema version.
	 * @return bool Whether the literal type exactly matches the version.
	 */
	private static function literal_type_matches_version( $type, int $version ): bool {
		return is_string( $type )
			&& 1 === preg_match( '/^literal:([1-9][0-9]*)$/D', $type, $matches )
			&& self::positive_decimal_fits_integer( $matches[1] )
			&& (int) $matches[1] === $version;
	}

	/**
	 * Compare a supplied decimal string with the platform integer maximum.
	 *
	 * @param string $value Decimal text to compare.
	 * @return bool Whether its normalized length and lexical value fit the maximum.
	 */
	private static function positive_decimal_fits_integer( string $value ): bool {
		$maximum = (string) PHP_INT_MAX;
		$value   = ltrim( $value, '0' );
		if ( '' === $value ) {
			return false;
		}
		return strlen( $value ) < strlen( $maximum ) || ( strlen( $value ) === strlen( $maximum ) && strcmp( $value, $maximum ) <= 0 );
	}

	/**
	 * Search nested array keys for forbidden field names within the schema depth.
	 *
	 * @param mixed             $value     Value tree to inspect.
	 * @param array<int,string> $forbidden Forbidden field names.
	 * @param int               $depth     Current traversal depth.
	 * @return bool Whether a forbidden field is present.
	 */
	private static function contains_forbidden_field( $value, array $forbidden, int $depth ): bool {
		if ( ! is_array( $value ) || $depth > Free_Library_Source_Canonical_JSON::MAX_DEPTH ) {
			return false;
		}
		foreach ( $value as $key => $child ) {
			if ( is_string( $key ) && in_array( $key, $forbidden, true ) ) {
				return true;
			}
			if ( self::contains_forbidden_field( $child, $forbidden, $depth + 1 ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Validate one field value against its declared type and opaque-ID bounds.
	 *
	 * @param mixed               $value            Field value to validate.
	 * @param string              $type             Declared field type.
	 * @param array<string,mixed> $opaque_id_bounds Opaque-ID bounds from the contract.
	 * @return bool Whether the value satisfies the declared type.
	 */
	private static function field_value_is_valid( $value, string $type, array $opaque_id_bounds ): bool {
		if ( 1 === preg_match( '/^literal:([1-9][0-9]*)$/D', $type, $matches ) ) {
			return self::positive_decimal_fits_integer( $matches[1] ) && is_int( $value ) && (int) $matches[1] === $value;
		}
		switch ( $type ) {
			case 'opaque_id':
				return is_string( $value ) && self::opaque_id_is_valid( $value, $opaque_id_bounds );
			case 'nullable_opaque_id':
				return null === $value || ( is_string( $value ) && self::opaque_id_is_valid( $value, $opaque_id_bounds ) );
			case 'sha256_lower_hex':
				return is_string( $value ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $value );
			case 'nullable_sha256_lower_hex':
				return null === $value || ( is_string( $value ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $value ) );
			case 'positive_int':
				return is_int( $value ) && 0 < $value;
		}
		if ( 1 !== preg_match( '/^bounded_positive_int:([1-9][0-9]*)$/D', $type, $matches ) || ! self::positive_decimal_fits_integer( $matches[1] ) ) {
			return false;
		}
		return is_int( $value ) && 0 < $value && $value <= (int) $matches[1];
	}

	/**
	 * Check an opaque identifier against the supplied byte and text bounds.
	 *
	 * @param string              $value  Identifier text to validate.
	 * @param array<string,mixed> $bounds Contract bounds for this identifier.
	 * @return bool Whether the identifier satisfies the supplied constraints.
	 */
	private static function opaque_id_is_valid( string $value, array $bounds ): bool {
		$length = strlen( $value );
		if ( $length < $bounds['minimum_utf8_bytes'] || $length > $bounds['maximum_utf8_bytes'] ) {
			return false;
		}
		if ( function_exists( 'mb_check_encoding' ) ? ! mb_check_encoding( $value, 'UTF-8' ) : 1 !== preg_match( '//u', $value ) ) {
			return false;
		}
		if ( 1 === preg_match( '/[\x00-\x1F\x7F]/', $value ) ) {
			return false;
		}
		return trim( $value ) === $value;
	}

	/**
	 * Build a finite rejected registration or payload result.
	 *
	 * @param string $reason Candidate rejection reason.
	 * @return array<string,string> Rejection state and allowed reason.
	 */
	private static function failure( string $reason ): array {
		$allowed = array(
			'invalid_handler',
			'handler_descriptor_failed',
			'unknown_job_kind',
			'unsupported_schema_version',
			'duplicate_job_handler',
			'malformed_contract',
			'handler_not_registered',
			'payload_invalid_shape',
			'payload_forbidden_field',
			'payload_invalid_type',
			'payload_invalid',
			'payload_depth_exceeded',
			'payload_invalid_utf8',
			'payload_nonfinite_float',
			'payload_invalid_domain',
			'payload_numeric_key_map',
			'payload_json_encode_failed',
			'payload_too_large',
			'payload_fingerprint_failed',
		);
		return array(
			'state'  => 'rejected',
			'reason' => in_array( $reason, $allowed, true ) ? $reason : 'payload_invalid',
		);
	}
}

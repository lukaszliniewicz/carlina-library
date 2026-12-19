<?php
/**
 * Pure request/response framing for one supervised PHP child invocation.
 *
 * Outer documents use the shared canonical JSON representation.  Inner job
 * and handler maps retain their execution-contract key order and are carried
 * as strings whose exact bytes are separately fingerprinted.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Durable_Job_Execution_Contract' ) ) {
	require_once __DIR__ . '/class-free-library-durable-job-execution-contract.php';
}
if ( ! class_exists( 'Free_Library_Source_Canonical_JSON' ) ) {
	require_once __DIR__ . '/class-free-library-source-canonical-json.php';
}

/**
 * Frame and validate bounded request and response payloads for the supervised PHP child.
 */
final class Free_Library_Supervised_Php_Child_Protocol {
	const SCHEMA_VERSION    = 1;
	const MAX_PAYLOAD_BYTES = 65536;
	const JSON_FLAGS        = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR;

	/**
	 * Prepare one exact leased job request.
	 *
	 * @param array<string,mixed> $job_envelope Leased job envelope to encode as a request.
	 * @return array<string,mixed> Finite request result containing a serialized payload when accepted.
	 */
	public static function prepare_request( array $job_envelope ): array {
		$normalized = Free_Library_Durable_Job_Execution_Contract::normalize_job_envelope( $job_envelope, true );
		if ( null === $normalized ) {
			return self::prepare_failure();
		}
		$inner = self::encode_inner( $normalized );
		if ( null === $inner ) {
			return self::prepare_failure();
		}
		$outer = self::encode_outer(
			array(
				'schema_version'           => self::SCHEMA_VERSION,
				'job_envelope_payload'     => $inner['payload'],
				'job_envelope_fingerprint' => $inner['fingerprint'],
			)
		);
		if ( null === $outer ) {
			return self::prepare_failure();
		}
		return array(
			'schema_version'      => self::SCHEMA_VERSION,
			'state'               => 'accepted',
			'reason_code'         => 'accepted',
			'payload'             => $outer['payload'],
			'request_fingerprint' => $outer['fingerprint'],
		);
	}

	/**
	 * Accept and authenticate one exact request document.
	 *
	 * @param string $payload Serialized outer request document to validate.
	 * @return array<string,mixed> Validated request envelope and request fingerprint, or a rejection result.
	 */
	public static function accept_request( string $payload ): array {
		$outer = self::decode_outer( $payload, array( 'schema_version', 'job_envelope_payload', 'job_envelope_fingerprint' ) );
		if ( null === $outer ) {
			return self::accept_request_failure();
		}
		$inner = self::decode_inner_envelope( $outer['job_envelope_payload'], $outer['job_envelope_fingerprint'] );
		if ( null === $inner ) {
			return self::accept_request_failure();
		}
		return array(
			'schema_version'      => self::SCHEMA_VERSION,
			'state'               => 'accepted',
			'reason_code'         => 'accepted',
			'job_envelope'        => $inner,
			'request_fingerprint' => $outer['_fingerprint'],
		);
	}

	/**
	 * Prepare one response bound to the exact request fingerprint.
	 *
	 * @param string              $request_fingerprint Fingerprint of the accepted request.
	 * @param array<string,mixed> $handler_result Handler result to encode in the response.
	 * @return array<string,mixed> Finite response result containing a serialized payload when accepted.
	 */
	public static function prepare_response( string $request_fingerprint, array $handler_result ): array {
		if ( ! self::valid_fingerprint( $request_fingerprint ) ) {
			return self::prepare_response_failure();
		}
		$normalized = self::normalize_child_handler_result( $handler_result );
		if ( null === $normalized ) {
			return self::prepare_response_failure();
		}
		$inner = self::encode_inner( $normalized );
		if ( null === $inner ) {
			return self::prepare_response_failure();
		}
		$outer = self::encode_outer(
			array(
				'schema_version'             => self::SCHEMA_VERSION,
				'request_fingerprint'        => $request_fingerprint,
				'handler_result_payload'     => $inner['payload'],
				'handler_result_fingerprint' => $inner['fingerprint'],
			)
		);
		if ( null === $outer ) {
			return self::prepare_response_failure();
		}
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'state'          => 'accepted',
			'reason_code'    => 'accepted',
			'payload'        => $outer['payload'],
		);
	}

	/**
	 * Accept one exact response and bind it to the request being supervised.
	 *
	 * @param string $payload Serialized outer response document to validate.
	 * @param string $expected_request_fingerprint Fingerprint of the request being supervised.
	 * @return array<string,mixed> Validated handler result, or a rejection result.
	 */
	public static function accept_response( string $payload, string $expected_request_fingerprint ): array {
		if ( ! self::valid_fingerprint( $expected_request_fingerprint ) ) {
			return self::accept_response_failure();
		}
		$outer = self::decode_outer( $payload, array( 'schema_version', 'request_fingerprint', 'handler_result_payload', 'handler_result_fingerprint' ) );
		if ( null === $outer || ! hash_equals( $expected_request_fingerprint, $outer['request_fingerprint'] ) ) {
			return self::accept_response_failure();
		}
		$inner = self::decode_inner_handler_result( $outer['handler_result_payload'], $outer['handler_result_fingerprint'] );
		if ( null === $inner ) {
			return self::accept_response_failure();
		}
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'state'          => 'accepted',
			'reason_code'    => 'accepted',
			'handler_result' => $inner,
		);
	}

	/**
	 * Build the rejected request-preparation result.
	 *
	 * @return array<string,mixed> Rejected request-preparation result.
	 */
	private static function prepare_failure(): array {
		return array(
			'schema_version'      => self::SCHEMA_VERSION,
			'state'               => 'rejected',
			'reason_code'         => 'invalid_request',
			'payload'             => null,
			'request_fingerprint' => null,
		);
	}

	/**
	 * Build the rejected response-preparation result.
	 *
	 * @return array<string,mixed> Rejected response-preparation result.
	 */
	private static function prepare_response_failure(): array {
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'state'          => 'rejected',
			'reason_code'    => 'invalid_request',
			'payload'        => null,
		);
	}

	/**
	 * Build the malformed-request result.
	 *
	 * @return array<string,mixed> Rejected malformed-request result.
	 */
	private static function accept_request_failure(): array {
		return array(
			'schema_version'      => self::SCHEMA_VERSION,
			'state'               => 'rejected',
			'reason_code'         => 'malformed_payload',
			'job_envelope'        => null,
			'request_fingerprint' => null,
		);
	}

	/**
	 * Build the malformed-response result.
	 *
	 * @return array<string,mixed> Rejected malformed-response result.
	 */
	private static function accept_response_failure(): array {
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'state'          => 'rejected',
			'reason_code'    => 'malformed_payload',
			'handler_result' => null,
		);
	}

	/**
	 * Encode and fingerprint one bounded inner value.
	 *
	 * @param array<string,mixed> $value Inner value to encode and fingerprint.
	 * @return array{payload:string,fingerprint:string}|null Payload and fingerprint, or null when encoding fails or exceeds the bound.
	 */
	private static function encode_inner( array $value ): ?array {
		try {
			$payload = json_encode( $value, self::JSON_FLAGS, Free_Library_Source_Canonical_JSON::MAX_DEPTH );
		} catch ( Throwable $exception ) {
			return null;
		}
		if ( strlen( $payload ) > self::MAX_PAYLOAD_BYTES ) {
			return null;
		}
		return array(
			'payload'     => $payload,
			'fingerprint' => hash( 'sha256', $payload ),
		);
	}

	/**
	 * Encode one outer document using the canonical JSON helper.
	 *
	 * @param array<string,mixed> $outer Outer protocol fields to encode.
	 * @return array{payload:string,fingerprint:string}|null Payload and fingerprint, or null when canonical encoding fails.
	 */
	private static function encode_outer( array $outer ): ?array {
		$encoded = Free_Library_Source_Canonical_JSON::encode( $outer );
		if ( 'accepted' !== ( $encoded['state'] ?? null ) || ! isset( $encoded['payload'], $encoded['fingerprint'] ) || strlen( $encoded['payload'] ) > self::MAX_PAYLOAD_BYTES ) {
			return null;
		}
		return array(
			'payload'     => $encoded['payload'],
			'fingerprint' => $encoded['fingerprint'],
		);
	}

	/**
	 * Decode canonical outer JSON, requiring its exact field order after
	 * canonical re-encoding and exact scalar types.
	 *
	 * @param string            $payload Serialized outer document to decode.
	 * @param array<int,string> $keys Ordered keys required in the decoded document.
	 * @return array<string,mixed>|null Validated outer document with its fingerprint, or null when invalid.
	 */
	private static function decode_outer( string $payload, array $keys ): ?array {
		if ( '' === $payload || strlen( $payload ) > self::MAX_PAYLOAD_BYTES ) {
			return null;
		}
		$expected = hash( 'sha256', $payload );
		$verified = Free_Library_Source_Canonical_JSON::verify_payload( $payload, $expected );
		if ( 'accepted' !== ( $verified['state'] ?? null ) ) {
			return null;
		}
		try {
			$value = json_decode( $payload, true, Free_Library_Source_Canonical_JSON::MAX_DEPTH, JSON_BIGINT_AS_STRING | JSON_THROW_ON_ERROR );
		} catch ( Throwable $exception ) {
			return null;
		}
		$canonical_keys = $keys;
		sort( $canonical_keys, SORT_STRING );
		if ( ! is_array( $value ) || array_keys( $value ) !== $canonical_keys || self::SCHEMA_VERSION !== ( $value['schema_version'] ?? null ) ) {
			return null;
		}
		foreach ( $keys as $key ) {
			if ( ! array_key_exists( $key, $value ) || ( ! is_string( $value[ $key ] ) && 'schema_version' !== $key ) ) {
				return null;
			}
		}
		if ( 'job_envelope_payload' === $keys[1] && ( ! self::valid_fingerprint( $value['job_envelope_fingerprint'] ) || strlen( $value['job_envelope_payload'] ) > self::MAX_PAYLOAD_BYTES ) ) {
			return null;
		}
		if ( 'request_fingerprint' === $keys[1] && ( ! self::valid_fingerprint( $value['request_fingerprint'] ) || ! self::valid_fingerprint( $value['handler_result_fingerprint'] ) || strlen( $value['handler_result_payload'] ) > self::MAX_PAYLOAD_BYTES ) ) {
			return null;
		}
		$value['_fingerprint'] = $verified['fingerprint'];
		return $value;
	}

	/**
	 * Decode and validate the fingerprinted job-envelope payload.
	 *
	 * @param mixed $payload Inner job-envelope payload bytes to validate.
	 * @param mixed $fingerprint Expected fingerprint for the inner payload bytes.
	 * @return array<string,mixed>|null Validated job envelope, or null when the bytes or fingerprint fail validation.
	 */
	private static function decode_inner_envelope( $payload, $fingerprint ): ?array {
		if ( ! is_string( $payload ) || ! is_string( $fingerprint ) || ! self::valid_fingerprint( $fingerprint ) || '' === $payload || strlen( $payload ) > self::MAX_PAYLOAD_BYTES || ! hash_equals( $fingerprint, hash( 'sha256', $payload ) ) ) {
			return null;
		}
		try {
			$value = json_decode( $payload, true, Free_Library_Source_Canonical_JSON::MAX_DEPTH, JSON_BIGINT_AS_STRING | JSON_THROW_ON_ERROR );
		} catch ( Throwable $exception ) {
			return null;
		}
		if ( ! is_array( $value ) ) {
			return null;
		}
		$normalized = Free_Library_Durable_Job_Execution_Contract::normalize_job_envelope( $value, true );
		if ( null === $normalized ) {
			return null;
		}
		$encoded = self::encode_inner( $normalized );
		return null !== $encoded && hash_equals( $fingerprint, $encoded['fingerprint'] ) && $payload === $encoded['payload'] ? $normalized : null;
	}

	/**
	 * Decode and validate the fingerprinted handler-result payload.
	 *
	 * @param mixed $payload Inner handler-result payload bytes to validate.
	 * @param mixed $fingerprint Expected fingerprint for the inner payload bytes.
	 * @return array<string,mixed>|null Normalized handler result, or null when the bytes or fingerprint fail validation.
	 */
	private static function decode_inner_handler_result( $payload, $fingerprint ): ?array {
		if ( ! is_string( $payload ) || ! is_string( $fingerprint ) || ! self::valid_fingerprint( $fingerprint ) || '' === $payload || strlen( $payload ) > self::MAX_PAYLOAD_BYTES || ! hash_equals( $fingerprint, hash( 'sha256', $payload ) ) ) {
			return null;
		}
		try {
			$value = json_decode( $payload, true, Free_Library_Source_Canonical_JSON::MAX_DEPTH, JSON_BIGINT_AS_STRING | JSON_THROW_ON_ERROR );
		} catch ( Throwable $exception ) {
			return null;
		}
		if ( ! is_array( $value ) ) {
			return null;
		}
		$normalized = self::normalize_child_handler_result( $value );
		if ( null === $normalized ) {
			return null;
		}
		$encoded = self::encode_inner( $normalized );
		return null !== $encoded && hash_equals( $fingerprint, $encoded['fingerprint'] ) && $payload === $encoded['payload'] ? $normalized : null;
	}

	/**
	 * Protocol v1 cannot authenticate an operation-specific opaque cursor, so a
	 * child may advance only counts. P3-07c must add a closed operation-owned
	 * cursor contract before any child-supplied cursor string can cross this
	 * boundary.
	 *
	 * @param mixed $value Handler result data to normalize.
	 * @return array<string,mixed>|null Normalized handler result without cursor data, or null when rejected.
	 */
	private static function normalize_child_handler_result( $value ): ?array {
		$normalized = Free_Library_Durable_Job_Execution_Contract::normalize_handler_result( $value );
		if ( null === $normalized || null !== $normalized['cursor_id'] || null !== $normalized['cursor_fingerprint'] ) {
			return null;
		}
		return $normalized;
	}

	/**
	 * Check whether a value is a lowercase hexadecimal fingerprint.
	 *
	 * @param mixed $value Value to check as a lowercase hexadecimal fingerprint.
	 * @return bool Whether the value is a lowercase hexadecimal fingerprint.
	 */
	private static function valid_fingerprint( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $value );
	}
}

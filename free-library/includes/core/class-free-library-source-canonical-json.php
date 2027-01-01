<?php
/**
 * Bounded canonical JSON for private source-boundary envelopes.
 *
 * This helper is deliberately independent of WordPress, the database, and
 * every source implementation.  It accepts the small JSON domain used by the
 * protected registry and never returns the value supplied to it on failure.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Encodes and verifies bounded canonical JSON for source-boundary values.
 */
final class Free_Library_Source_Canonical_JSON {
	/** Maximum encoded JSON payload size accepted by this helper. */
	const MAX_ENCODED_BYTES = 65536;
	/** Maximum nesting depth accepted during normalization and decoding. */
	const MAX_DEPTH = 16;

	/**
	 * Encode one JSON-domain value into the sole canonical representation.
	 *
	 * @param mixed $value Candidate JSON-domain value.
	 * @param mixed $expected_fingerprint Optional lowercase SHA-256.
	 * @param int   $most Bytes that the result may take.
	 * @return array<string,string> Accepted payload/fingerprint data or a finite rejection result.
	 */
	public static function encode( $value, $expected_fingerprint = null, int $most = self::MAX_ENCODED_BYTES ) {
		$normalized = self::normalize( $value, 0 );
		if ( ! $normalized['ok'] ) {
			return self::failure( $normalized['reason'] );
		}

		try {
			$encoded = json_encode(
				$normalized['value'],
				JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR,
				self::MAX_DEPTH
			);
		} catch ( Throwable $exception ) {
			return self::failure( 'json_encode_failed' );
		}

		if ( strlen( $encoded ) > $most ) {
			return self::failure( 'payload_too_large' );
		}

		$fingerprint = hash( 'sha256', $encoded );
		if ( ! preg_match( '/^[a-f0-9]{64}$/D', $fingerprint ) ) {
			return self::failure( 'fingerprint_failed' );
		}
		if ( null !== $expected_fingerprint ) {
			if ( ! preg_match( '/^[a-f0-9]{64}$/D', $expected_fingerprint ) ) {
				return self::failure( 'invalid_fingerprint' );
			}
			if ( ! hash_equals( $expected_fingerprint, $fingerprint ) ) {
				return self::failure( 'fingerprint_mismatch' );
			}
		}

		return array(
			'state'       => 'accepted',
			'reason'      => 'accepted',
			'payload'     => $encoded,
			'fingerprint' => $fingerprint,
		);
	}

	/**
	 * Verify a canonical JSON string without returning it on failure.
	 *
	 * @param mixed $payload JSON text.
	 * @param mixed $expected_fingerprint Lowercase SHA-256.
	 * @return array<string,string> Acceptance/fingerprint data or a finite rejection result.
	 */
	public static function verify_payload( $payload, $expected_fingerprint ) {
		if ( ! is_string( $payload ) || '' === $payload || strlen( $payload ) > self::MAX_ENCODED_BYTES ) {
			return self::failure( 'invalid_payload' );
		}
		if ( ! preg_match( '/^[a-f0-9]{64}$/D', $expected_fingerprint ) ) {
			return self::failure( 'invalid_fingerprint' );
		}

		try {
			$value = json_decode( $payload, true, self::MAX_DEPTH, JSON_BIGINT_AS_STRING | JSON_THROW_ON_ERROR );
		} catch ( Throwable $exception ) {
			return self::failure( 'invalid_payload' );
		}

		$encoded = self::encode( $value, $expected_fingerprint );
		if ( 'accepted' !== $encoded['state'] || $payload !== $encoded['payload'] ) {
			return self::failure( 'noncanonical_payload' );
		}

		return array(
			'state'       => 'accepted',
			'reason'      => 'accepted',
			'fingerprint' => $encoded['fingerprint'],
		);
	}

	/**
	 * Normalize a value within the supported JSON domain and depth limit.
	 *
	 * @param mixed $value Candidate value to normalize.
	 * @param int   $depth Current nesting depth.
	 * @return array{ok:bool,reason?:string,value?:mixed} Normalized value or a finite rejection reason.
	 */
	private static function normalize( $value, $depth ) {
		if ( $depth > self::MAX_DEPTH ) {
			return array(
				'ok'     => false,
				'reason' => 'depth_exceeded',
			);
		}
		if ( null === $value || is_bool( $value ) || is_int( $value ) || is_string( $value ) ) {
			if ( is_string( $value ) && ! self::valid_utf8( $value ) ) {
				return array(
					'ok'     => false,
					'reason' => 'invalid_utf8',
				);
			}
			return array(
				'ok'    => true,
				'value' => $value,
			);
		}
		if ( is_float( $value ) ) {
			return is_finite( $value )
				? array(
					'ok'    => true,
					'value' => $value,
				)
				: array(
					'ok'     => false,
					'reason' => 'nonfinite_float',
				);
		}
		if ( ! is_array( $value ) ) {
			return array(
				'ok'     => false,
				'reason' => 'invalid_domain',
			);
		}

		$keys    = array_keys( $value );
		$is_list = array() === $keys || range( 0, count( $keys ) - 1 ) === $keys;
		if ( $is_list ) {
			$list = array();
			foreach ( $value as $entry ) {
				$child = self::normalize( $entry, $depth + 1 );
				if ( ! $child['ok'] ) {
					return $child;
				}
				$list[] = $child['value'];
			}
			return array(
				'ok'    => true,
				'value' => $list,
			);
		}

		foreach ( $keys as $key ) {
			if ( ! is_string( $key ) ) {
				return array(
					'ok'     => false,
					'reason' => 'numeric_key_map',
				);
			}
		}
		$sorted_keys = $keys;
		sort( $sorted_keys, SORT_STRING );
		$map = array();
		foreach ( $sorted_keys as $key ) {
			if ( ! self::valid_utf8( $key ) ) {
				return array(
					'ok'     => false,
					'reason' => 'invalid_utf8',
				);
			}
			$child = self::normalize( $value[ $key ], $depth + 1 );
			if ( ! $child['ok'] ) {
				return $child;
			}
			$map[ $key ] = $child['value'];
		}
		return array(
			'ok'    => true,
			'value' => $map,
		);
	}

	/**
	 * Checks whether a string is valid UTF-8.
	 *
	 * @param string $value String to check.
	 * @return bool True when the string is valid UTF-8.
	 */
	private static function valid_utf8( string $value ): bool {
		return function_exists( 'mb_check_encoding' )
			? mb_check_encoding( $value, 'UTF-8' )
			: 1 === preg_match( '//u', $value );
	}

	/**
	 * Build the finite rejected result for a reason code.
	 *
	 * @param string $reason Candidate rejection reason.
	 * @return array<string,string> Rejected state and a supported reason code.
	 */
	private static function failure( string $reason ): array {
		$allowed = array( 'depth_exceeded', 'invalid_utf8', 'nonfinite_float', 'invalid_domain', 'numeric_key_map', 'json_encode_failed', 'payload_too_large', 'fingerprint_failed', 'invalid_fingerprint', 'fingerprint_mismatch', 'invalid_payload', 'noncanonical_payload' );
		return array(
			'state'  => 'rejected',
			'reason' => in_array( $reason, $allowed, true ) ? $reason : 'invalid_domain',
		);
	}
}

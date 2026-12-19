<?php
/**
 * Shared scalar admission for durable source and job contracts.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One owner for the scalar shapes every durable source contract repeats.
 */
final class Free_Library_Source_Scalar_Contract {

	/**
	 * Check whether a timestamp uses the accepted UTC text format and date range.
	 *
	 * @param mixed $value Timestamp value to validate.
	 * @return bool Whether the timestamp is valid.
	 */
	public static function valid_timestamp( $value ): bool {
		if ( ! is_string( $value ) || 1 !== preg_match( '/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D', $value ) ) {
			return false;
		}
		try {
			$date = DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $value, new DateTimeZone( 'UTC' ) );
		} catch ( Throwable $exception ) {
			return false;
		}
		$errors = DateTimeImmutable::getLastErrors();
		return false !== $date && ( false === $errors || ( 0 === $errors['warning_count'] && 0 === $errors['error_count'] ) ) && $date->format( 'Y-m-d H:i:s' ) === $value && substr( $value, 0, 4 ) >= '1000' && substr( $value, 0, 4 ) <= '9999';
	}

	/**
	 * Check a canonical lowercase UUID version 1-5 with an RFC 4122 variant.
	 *
	 * @param mixed $value Candidate UUID.
	 * @return bool Whether the value is a canonical UUID.
	 */
	public static function valid_uuid( $value ): bool {
		return is_string( $value ) && strtolower( $value ) === $value && 1 === preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $value );
	}

	/**
	 * Check whether a value is a lowercase 64-character hexadecimal fingerprint.
	 *
	 * @param mixed $value Fingerprint value to validate.
	 * @return bool Whether the value matches the fingerprint format.
	 */
	public static function valid_fingerprint( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $value );
	}
}

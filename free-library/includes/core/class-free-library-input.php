<?php
/**
 * Strict, non-coercing input normalisation for REST, MCP and CLI boundaries.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Normalises untrusted boundary values without guessing or repairing them.
 *
 * REST and JSON input is already unslashed; these helpers never unslash,
 * trim or otherwise rewrite a value. A value that does not match the exact
 * accepted shape returns null and the caller decides the response.
 */
final class Free_Library_Input {
	/**
	 * Admit a positive integer or a canonical positive decimal string.
	 *
	 * Strings must be ASCII digits only, without a sign, leading zero,
	 * whitespace or a value above PHP_INT_MAX.
	 *
	 * @param mixed $value Candidate identifier.
	 * @return int|null Positive identifier, or null when not admitted.
	 */
	public static function strict_id( mixed $value ): ?int {
		if ( is_int( $value ) ) {
			return $value > 0 ? $value : null;
		}
		if ( ! is_string( $value ) || '' === $value || ! ctype_digit( $value ) || '0' === $value[0] ) {
			return null;
		}
		$maximum = (string) PHP_INT_MAX;
		if ( strlen( $value ) > strlen( $maximum ) || ( strlen( $value ) === strlen( $maximum ) && strcmp( $value, $maximum ) > 0 ) ) {
			return null;
		}
		return (int) $value;
	}

	/**
	 * Admit a native boolean, optionally including exact query-string forms.
	 *
	 * @param mixed $value         Candidate boolean.
	 * @param bool  $query_strings Whether to also admit '1', '0', 'true' and 'false'.
	 * @return bool|null Admitted boolean, or null when not admitted.
	 */
	public static function strict_bool( mixed $value, bool $query_strings = false ): ?bool {
		if ( is_bool( $value ) ) {
			return $value;
		}
		if ( ! $query_strings || ! is_string( $value ) ) {
			return null;
		}
		if ( '1' === $value || 'true' === $value ) {
			return true;
		}
		if ( '0' === $value || 'false' === $value ) {
			return false;
		}
		return null;
	}

	/**
	 * Admit a UTF-8 string of at most a character budget.
	 *
	 * The length is counted in characters, not bytes. The value is returned
	 * exactly as supplied: no trimming, unslashing or other rewriting.
	 *
	 * @param mixed $value       Candidate string.
	 * @param int   $max_chars   Maximum number of UTF-8 characters.
	 * @param bool  $allow_empty Whether an empty string is admitted.
	 * @return string|null Admitted string, or null when not admitted.
	 */
	public static function bounded_string( mixed $value, int $max_chars, bool $allow_empty = true ): ?string {
		if ( ! is_string( $value ) || $max_chars < 0 ) {
			return null;
		}
		$valid = function_exists( 'mb_check_encoding' ) ? mb_check_encoding( $value, 'UTF-8' ) : 1 === preg_match( '//u', $value );
		if ( ! $valid ) {
			return null;
		}
		$length = function_exists( 'mb_strlen' ) ? mb_strlen( $value, 'UTF-8' ) : (int) preg_match_all( '/./us', $value );
		if ( $length > $max_chars || ( ! $allow_empty && 0 === $length ) ) {
			return null;
		}
		return $value;
	}

	/**
	 * Admit a UTC timestamp or a zoned ISO 8601 date-time and normalise it to UTC.
	 *
	 * Accepted shapes are `Y-m-d H:i:s` (read as UTC) and ISO 8601 with `Z` or
	 * a numeric offset, with optional fractional seconds. No lenient parsing
	 * is applied to any other text.
	 *
	 * @param mixed $value Candidate date-time.
	 * @return string|null `Y-m-d H:i:s` in UTC, or null when not admitted.
	 */
	public static function utc_datetime( mixed $value ): ?string {
		if ( ! is_string( $value ) ) {
			return null;
		}
		if ( 1 === preg_match( '/^(\d{4})-(\d{2})-(\d{2}) (\d{2}):(\d{2}):(\d{2})$/', $value, $parts ) ) {
			return self::utc_from_components( (int) $parts[1], (int) $parts[2], (int) $parts[3], (int) $parts[4], (int) $parts[5], (int) $parts[6], '+00:00' );
		}
		if ( 1 !== preg_match( '/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2}):(\d{2})(?:\.\d{1,6})?(Z|[+-]\d{2}:\d{2})$/', $value, $parts ) ) {
			return null;
		}
		$offset = 'Z' === $parts[7] ? '+00:00' : $parts[7];
		if ( (int) substr( $offset, 1, 2 ) > 23 || (int) substr( $offset, 4, 2 ) > 59 ) {
			return null;
		}
		return self::utc_from_components( (int) $parts[1], (int) $parts[2], (int) $parts[3], (int) $parts[4], (int) $parts[5], (int) $parts[6], $offset );
	}

	/**
	 * Current UTC time in the database timestamp format.
	 *
	 * @return string `Y-m-d H:i:s` in UTC.
	 */
	public static function utc_now(): string {
		return gmdate( 'Y-m-d H:i:s' );
	}

	/**
	 * Validate calendar components and convert one zoned value to UTC.
	 *
	 * @param int    $year   Four-digit year.
	 * @param int    $month  Month number.
	 * @param int    $day    Day number.
	 * @param int    $hour   Hour.
	 * @param int    $minute Minute.
	 * @param int    $second Second.
	 * @param string $offset Validated numeric offset such as `+02:00`.
	 * @return string|null `Y-m-d H:i:s` in UTC, or null when not admitted.
	 */
	private static function utc_from_components( int $year, int $month, int $day, int $hour, int $minute, int $second, string $offset ): ?string {
		if ( ! checkdate( $month, $day, $year ) || $hour > 23 || $minute > 59 || $second > 59 ) {
			return null;
		}
		$local  = sprintf( '%04d-%02d-%02d %02d:%02d:%02d', $year, $month, $day, $hour, $minute, $second );
		$date   = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:sP', $local . $offset, new DateTimeZone( 'UTC' ) );
		$errors = DateTimeImmutable::getLastErrors();
		if ( false === $date || ( is_array( $errors ) && ( 0 < $errors['warning_count'] || 0 < $errors['error_count'] ) ) ) {
			return null;
		}
		return $date->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
	}
}

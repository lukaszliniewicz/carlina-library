<?php
/**
 * Pure canonical cursor contract shared by the source scan stores and journal.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Source_Analysis_Evidence_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-source-analysis-evidence-contract.php';
}

if ( ! class_exists( 'Free_Library_Local_Mount_Allowlist', false ) ) {
	require_once __DIR__ . '/class-free-library-local-mount-allowlist.php';
}

if ( ! class_exists( 'Free_Library_Source_Canonical_JSON', false ) ) {
	require_once __DIR__ . '/class-free-library-source-canonical-json.php';
}

/**
 * Validates and canonically encodes source traversal cursors.
 */
final class Free_Library_Source_Cursor_Contract {

	/**
	 * Maximum canonical count admitted from native database values.
	 */
	const MAX_COUNT = 9007199254740991;

	/**
	 * Reprove one stored canonical cursor payload.
	 *
	 * @param mixed    $payload Stored canonical cursor bytes.
	 * @param mixed    $fingerprint Expected canonical fingerprint.
	 * @param int|null $expected_version Expected traversal version.
	 * @param bool     $initial_only Whether only the initial cursor is admitted.
	 * @param bool     $any_version Whether a null expected version admits any supported version.
	 * @return array<string,mixed>|null
	 */
	public static function cursor_from_payload( $payload, $fingerprint, ?int $expected_version, bool $initial_only = false, bool $any_version = false ): ?array {
		$verified = Free_Library_Source_Canonical_JSON::verify_payload( $payload, $fingerprint );
		if ( 'accepted' !== ( $verified['state'] ?? null ) ) {
			return null;
		}
		try {
			$cursor = json_decode( (string) $payload, true, 16, JSON_BIGINT_AS_STRING | JSON_THROW_ON_ERROR );
		} catch ( Throwable $exception ) {
			return null;
		}
		$canonical = is_array( $cursor ) ? self::canonical_cursor( $cursor, $expected_version, $initial_only, $any_version ) : null;
		return null !== $canonical && $canonical['payload'] === $payload && hash_equals( $canonical['fingerprint'], (string) $fingerprint ) ? $cursor : null;
	}

	/**
	 * Validate and canonically encode one decoded cursor document.
	 *
	 * @param array<string,mixed> $cursor Decoded cursor document.
	 * @param int|null            $expected_version Expected traversal version.
	 * @param bool                $initial_only Whether only the initial cursor is admitted.
	 * @param bool                $any_version Whether a null expected version admits any supported version.
	 * @return array{payload:string,fingerprint:string,version:int}|null
	 */
	public static function canonical_cursor( array $cursor, ?int $expected_version, bool $initial_only = false, bool $any_version = false ): ?array {
		$version = $cursor['schema_version'] ?? null;
		if ( ! self::valid_traversal_contract( $version ) ) {
			return null;
		}
		$version = (int) $version;
		if ( $any_version ? ( null !== $expected_version && $version !== $expected_version ) : $version !== $expected_version ) {
			return null;
		}
		if ( 3 === $version ) {
			return self::canonical_ready_spool_cursor( $cursor, $initial_only );
		}
		if ( ! self::exact_keys( $cursor, array( 'schema_version', 'ordering', 'frames' ) ) || 'bytewise-v1' !== ( $cursor['ordering'] ?? null ) || ! is_array( $cursor['frames'] ?? null ) || count( $cursor['frames'] ) > 64 || ( $initial_only && 1 !== count( $cursor['frames'] ) ) ) {
			return null;
		}
		foreach ( $cursor['frames'] as $index => $frame ) {
			if ( ! is_array( $frame ) || ! self::exact_keys( $frame, array( 'directory', 'after_name_b64url' ) ) ) {
				return null;
			}
			$directory_is_valid = 0 === $index ? null === $frame['directory'] : Free_Library_Local_Mount_Allowlist::valid_locator( $frame['directory'] );
			if ( ! $directory_is_valid || ! self::valid_after_name( $frame['after_name_b64url'], 2 === $version ? 4096 : 255 ) ) {
				return null;
			}
		}
		if ( $initial_only && ( null !== $cursor['frames'][0]['directory'] || null !== $cursor['frames'][0]['after_name_b64url'] ) ) {
			return null;
		}
		return self::canonical_encode_cursor( $cursor, $version );
	}

	/**
	 * Validate one ready-spool traversal cursor and return its canonical binding.
	 *
	 * @param array<string,mixed> $cursor Decoded cursor document.
	 * @param bool                $initial_only Whether only the initial cursor is admitted.
	 * @return array{payload:string,fingerprint:string,version:int}|null
	 */
	public static function canonical_ready_spool_cursor( array $cursor, bool $initial_only = false ): ?array {
		$keys = array( 'schema_version', 'ordering', 'directory_locator', 'spool_ref', 'spool_revision', 'manifest_fingerprint', 'expected_entry_count', 'expected_byte_count', 'after_ordinal', 'complete' );
		if ( ! self::exact_keys( $cursor, $keys ) || 3 !== ( $cursor['schema_version'] ?? null ) || 'bytewise-v1' !== ( $cursor['ordering'] ?? null ) || ( null !== $cursor['directory_locator'] && ! Free_Library_Local_Mount_Allowlist::valid_locator( $cursor['directory_locator'] ) ) || ! is_bool( $cursor['complete'] ?? null ) ) {
			return null;
		}
		$unbound = null === $cursor['spool_ref'] && null === $cursor['spool_revision'] && null === $cursor['manifest_fingerprint'] && null === $cursor['expected_entry_count'] && null === $cursor['expected_byte_count'];
		if ( $unbound ) {
			if ( 0 !== $cursor['after_ordinal'] || false !== $cursor['complete'] ) {
				return null;
			}
			if ( $initial_only ) {
				// The unbound cursor is the initial ready-spool position.
				return self::canonical_encode_cursor( $cursor, 3 );
			}
		} else {
			$entry_count   = self::count_db( $cursor['expected_entry_count'] );
			$byte_count    = self::count_db( $cursor['expected_byte_count'] );
			$after_ordinal = self::count_db( $cursor['after_ordinal'] );
			if ( ! self::valid_spool_ref( $cursor['spool_ref'] ) || null === self::positive_db( $cursor['spool_revision'] ) || ! Free_Library_Source_Analysis_Evidence_Contract::valid_fingerprint( $cursor['manifest_fingerprint'] ) || null === $entry_count || null === $byte_count || ( 0 === $entry_count ? 0 !== $byte_count : $byte_count < $entry_count ) || null === $after_ordinal || $after_ordinal > $entry_count || ( $after_ordinal === $entry_count ) !== $cursor['complete'] ) {
				return null;
			}
			if ( $initial_only ) {
				return null;
			}
		}
		return self::canonical_encode_cursor( $cursor, 3 );
	}

	/**
	 * Confirm canonical cursor state represents completed traversal.
	 *
	 * @param mixed    $payload Stored canonical cursor bytes.
	 * @param mixed    $fingerprint Expected canonical fingerprint.
	 * @param int|null $expected_version Expected traversal version.
	 * @param bool     $initial_only Whether only the initial cursor is admitted.
	 * @param bool     $any_version Whether a null expected version admits any supported version.
	 * @return bool
	 */
	public static function cursor_completed( $payload, $fingerprint, ?int $expected_version, bool $initial_only = false, bool $any_version = false ): bool {
		$cursor = self::cursor_from_payload( $payload, $fingerprint, $expected_version, $initial_only, $any_version );
		return is_array( $cursor ) && ( 3 === ( $cursor['schema_version'] ?? null ) ? true === ( $cursor['complete'] ?? null ) : array() === ( $cursor['frames'] ?? null ) );
	}

	/**
	 * Validate an absent or canonical bytewise after-name position.
	 *
	 * @param mixed $value Raw after-name.
	 * @param int   $max_bytes Maximum decoded byte length.
	 * @return bool
	 */
	public static function valid_after_name( $value, int $max_bytes ): bool {
		if ( null === $value ) {
			return true;
		}
		if ( ! is_string( $value ) || '' === $value || 1 !== preg_match( '/^[A-Za-z0-9_-]+$/D', $value ) || false !== strpos( $value, '=' ) ) {
			return false;
		}
		$padded  = $value . str_repeat( '=', ( 4 - strlen( $value ) % 4 ) % 4 );
		$decoded = base64_decode( strtr( $padded, '-_', '+/' ), true );
		return is_string( $decoded ) && strlen( $decoded ) >= 1 && strlen( $decoded ) <= $max_bytes && rtrim( strtr( base64_encode( $decoded ), '+/', '-_' ), '=' ) === $value;
	}

	/**
	 * Require the fixed spool reference syntax.
	 *
	 * @param mixed $value Raw spool reference.
	 * @return bool
	 */
	public static function valid_spool_ref( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^spool_v1_[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $value );
	}

	/**
	 * Validate a supported traversal contract version.
	 *
	 * @param mixed $value Raw version.
	 * @return bool
	 */
	public static function valid_traversal_contract( $value ): bool {
		return is_int( $value ) && in_array( $value, array( 1, 2, 3 ), true );
	}

	/**
	 * Compare the complete key set independently of key order.
	 *
	 * @param array<mixed>      $value Raw value.
	 * @param array<int,string> $expected Expected keys.
	 * @return bool
	 */
	public static function exact_keys( array $value, array $expected ): bool {
		$keys = array_keys( $value );
		sort( $keys, SORT_STRING );
		sort( $expected, SORT_STRING );
		return $keys === $expected;
	}

	/**
	 * Encode one cursor document canonically.
	 *
	 * @param array<string,mixed> $cursor Decoded cursor document.
	 * @param int                 $version Validated version.
	 * @return array{payload:string,fingerprint:string,version:int}|null
	 */
	public static function canonical_encode_cursor( array $cursor, ?int $version = null ): ?array {
		$encoded = Free_Library_Source_Canonical_JSON::encode( $cursor );
		return 'accepted' === ( $encoded['state'] ?? null ) ? array(
			'payload'     => $encoded['payload'],
			'fingerprint' => $encoded['fingerprint'],
			'version'     => $version,
		) : null;
	}

	/**
	 * Admit a bounded canonical nonnegative native count.
	 *
	 * @param mixed $value Raw value.
	 * @return int|null
	 */
	private static function count_db( $value ): ?int {
		return is_int( $value ) && $value >= 0 && $value <= self::MAX_COUNT ? $value : ( is_string( $value ) && 1 === preg_match( '/^(0|[1-9][0-9]*)$/D', $value ) && strlen( $value ) < 17 && (int) $value <= self::MAX_COUNT ? (int) $value : null );
	}

	/**
	 * Admit a bounded canonical positive native identity.
	 *
	 * @param mixed $value Raw value.
	 * @return int|null
	 */
	private static function positive_db( $value ): ?int {
		$value = self::count_db( $value );
		return null !== $value && $value > 0 ? $value : null;
	}
}

<?php
/**
 * Classifies LMS-marked Library items.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Classifies the authority of a Library item carrying LMS metadata.
 *
 * This class deliberately has no WordPress, database, or network dependencies:
 * callers may use it at every policy boundary without causing I/O.  Its output
 * is intentionally small and stable so a malformed marker cannot be mistaken
 * for an ordinary Library record by a downstream caller.
 */
final class Free_Library_LMS_Projection_Classifier {

	/**
	 * Classify a raw Library item from its LMS markers.
	 *
	 * @param mixed $item Raw Library item row or response-shaped value; unsupported values become an empty record.
	 * @return array{kind:string,course_id:int,sync_mode:string,entity_type:string,reason:string}
	 */
	public static function classify( $item ) {
		$item = is_object( $item ) ? (array) $item : ( is_array( $item ) ? $item : array() );
		if ( empty( $item ) ) {
			return self::result( 'standalone', 0, '', '', 'no_item_marker' );
		}

		$mode              = self::normalize_lms_mode( $item, $mode_valid );
		$raw_extra         = $item['extra_data'] ?? null;
		$has_marker_hint   = self::has_marker_hint( $raw_extra );
		$extra             = self::decode_extra_data( $raw_extra, $extra_valid );
		$has_marker_fields = array_key_exists( 'lms_course_id', $extra )
			|| array_key_exists( 'lms_sync_mode', $extra )
			|| array_key_exists( 'lms_entity_type', $extra );

		if ( ! $mode_valid ) {
			return self::result( 'ambiguous', 0, '', '', 'invalid_lms_mode' );
		}
		if ( ! $extra_valid && $has_marker_hint ) {
			return self::result( 'ambiguous', 0, '', '', 'invalid_lms_extra_data' );
		}
		if ( ! $extra_valid || ! $has_marker_fields ) {
			// `lms_mode` predates projection ownership and is still emitted by
			// the ordinary container editor for structural behavior. Without
			// an actual LMS marker it cannot transfer authority.
			return self::result( 'standalone', 0, '', '', $mode ? 'legacy_structural_lms_mode' : 'no_lms_marker' );
		}
		$course_id   = self::positive_id( $extra['lms_course_id'] ?? null, $course_valid );
		$sync_mode   = self::marker_key( $extra['lms_sync_mode'] ?? '', $sync_valid );
		$entity_type = self::marker_key( $extra['lms_entity_type'] ?? '', $entity_valid );

		if ( ! $sync_valid || ! $entity_valid || ! $course_valid ) {
			return self::result( 'ambiguous', $course_id, $sync_mode, $entity_type, 'malformed_lms_marker' );
		}
		if ( $course_id < 1 ) {
			return self::result( 'ambiguous', 0, $sync_mode, $entity_type, 'missing_lms_course_id' );
		}

		// An explicit link is a Library-owned relationship, even when older
		// rows retained lms_mode=1 from a previous projection lifecycle.
		if ( 'linked' === $sync_mode ) {
			return self::result( 'linked', $course_id, $sync_mode, $entity_type, 'explicit_linked' );
		}
		if ( '' !== $sync_mode && 'owned' !== $sync_mode ) {
			return self::result( 'ambiguous', $course_id, $sync_mode, $entity_type, 'unknown_lms_sync_mode' );
		}
		if ( ! $mode ) {
			return self::result( 'ambiguous', $course_id, $sync_mode, $entity_type, 'lms_mode_missing' );
		}
		if ( 'owned' === $sync_mode ) {
			return self::result( 'owned', $course_id, $sync_mode, $entity_type, 'explicit_owned' );
		}

		return self::result( 'ambiguous', $course_id, '', $entity_type, 'missing_lms_sync_mode' );
	}

	/**
	 * Build one stable projection classification result.
	 *
	 * @param string $kind Classification state included in the result.
	 * @param int    $course_id Course identifier included in the result.
	 * @param string $sync_mode Normalized synchronization mode included in the result.
	 * @param string $entity_type Normalized entity type included in the result.
	 * @param string $reason Classification reason included in the result.
	 * @return array{kind:string,course_id:int,sync_mode:string,entity_type:string,reason:string}
	 */
	private static function result( $kind, $course_id, $sync_mode, $entity_type, $reason ) {
		return array(
			'kind'        => $kind,
			'course_id'   => max( 0, (int) $course_id ),
			'sync_mode'   => (string) $sync_mode,
			'entity_type' => (string) $entity_type,
			'reason'      => (string) $reason,
		);
	}

	/**
	 * Normalize the legacy LMS mode marker and report its validity.
	 *
	 * @param array<array-key,mixed> $item Raw item fields containing the optional mode marker.
	 * @param mixed                  $valid Output flag set to false for an unsupported marker value.
	 * @param-out bool $valid
	 * @return bool Normalized enabled state; absent or false markers return false.
	 */
	private static function normalize_lms_mode( array $item, &$valid ) {
		$valid = true;
		if ( ! array_key_exists( 'lms_mode', $item ) || null === $item['lms_mode'] || '' === $item['lms_mode'] ) {
			return false;
		}
		$value = $item['lms_mode'];
		if ( true === $value || 1 === $value || '1' === $value ) {
			return true;
		}
		if ( false === $value || 0 === $value || '0' === $value ) {
			return false;
		}
		$valid = false;
		return false;
	}

	/**
	 * Decode extra_data into an associative record and report validity.
	 *
	 * @param mixed $value Raw extra_data value inspected for JSON or array markers.
	 * @param mixed $valid Output flag set to false when a supplied value is malformed.
	 * @param-out bool $valid
	 * @return array<array-key,mixed> Decoded associative fields, or an empty array.
	 */
	private static function decode_extra_data( $value, &$valid ): array {
		$valid = true;
		if ( null === $value || '' === $value ) {
			return array();
		}
		if ( is_object( $value ) ) {
			$value = (array) $value;
		}
		if ( is_array( $value ) ) {
			return self::is_associative_array( $value ) ? $value : array();
		}
		if ( ! is_string( $value ) ) {
			$valid = false;
			return array();
		}
		$value = trim( $value );
		if ( '' === $value ) {
			return array();
		}
		$decoded = json_decode( $value, true );
		if ( ! is_array( $decoded ) || ! self::is_associative_array( $decoded ) ) {
			$valid = false;
			return array();
		}
		return $decoded;
	}

	/**
	 * Check raw extra_data for evidence of LMS projection markers.
	 *
	 * @param mixed $value Raw extra_data value inspected for marker names.
	 * @return bool Whether a projection marker name is present.
	 */
	private static function has_marker_hint( $value ) {
		if ( is_object( $value ) ) {
			$value = (array) $value;
		}
		if ( is_array( $value ) ) {
			return array_key_exists( 'lms_course_id', $value )
				|| array_key_exists( 'lms_sync_mode', $value )
				|| array_key_exists( 'lms_entity_type', $value );
		}
		if ( ! is_string( $value ) || '' === trim( $value ) ) {
			return false;
		}
		return false !== strpos( $value, 'lms_course_id' )
			|| false !== strpos( $value, 'lms_sync_mode' )
			|| false !== strpos( $value, 'lms_entity_type' );
	}

	/**
	 * Determine whether an array has associative rather than sequential keys.
	 *
	 * @param array<array-key,mixed> $value Array checked for sequential keys.
	 * @return bool Whether the array is associative; an empty array is accepted.
	 */
	private static function is_associative_array( array $value ) {
		if ( array() === $value ) {
			return true;
		}
		return array_keys( $value ) !== range( 0, count( $value ) - 1 );
	}

	/**
	 * Parse a positive LMS course identifier without coercing unsupported values.
	 *
	 * @param mixed $value Raw course identifier inspected for a positive integer form.
	 * @param mixed $valid Output flag set to false for unsupported identifier forms.
	 * @param-out bool $valid
	 * @return int Parsed positive identifier, or zero when absent or invalid.
	 */
	private static function positive_id( $value, &$valid ) {
		$valid = true;
		if ( null === $value || '' === $value ) {
			return 0;
		}
		if ( is_int( $value ) ) {
			return $value > 0 ? $value : 0;
		}
		if ( is_string( $value ) && preg_match( '/^[1-9][0-9]*$/', $value ) ) {
			return (int) $value;
		}
		$valid = false;
		return 0;
	}

	/**
	 * Normalize an LMS marker key and report its validity.
	 *
	 * @param mixed $value Raw marker value checked for a string or integer key.
	 * @param mixed $valid Output flag set to false for unsupported marker forms.
	 * @param-out bool $valid
	 * @return string Normalized lowercase marker key, or an empty string.
	 */
	private static function marker_key( $value, &$valid ) {
		$valid = true;
		if ( null === $value || '' === $value ) {
			return '';
		}
		if ( ! is_string( $value ) && ! is_int( $value ) ) {
			$valid = false;
			return '';
		}
		$key = strtolower( trim( (string) $value ) );
		if ( ! preg_match( '/^[a-z0-9_-]+$/', $key ) ) {
			$valid = false;
			return '';
		}
		return $key;
	}
}

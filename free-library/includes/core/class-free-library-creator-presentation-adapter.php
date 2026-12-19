<?php
/**
 * Narrow compatibility adapter for optional bibliographic creator
 * presentation supplied by BuddyPress.
 *
 * Loading this class is intentionally passive. It does not read options,
 * sanitize profile data, apply authorization, or write WordPress state. The
 * item-read service owns the configured field name and the legacy fallback
 * and formatting rules; this adapter only forwards the optional host calls.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep optional host operations passive and scoped to their existing callers.
 */
final class Free_Library_Creator_Presentation_Adapter {
	/**
	 * Return whether the optional BuddyPress xProfile provider is usable.
	 *
	 * This check intentionally owns the legacy presence order. Callers use
	 * it before reading the configured field so absent, inactive, or partial
	 * hosts do not cause an option read. The profile method below is then a
	 * single raw getter forward and does not repeat the active check.
	 *
	 * @return bool
	 */
	public static function profile_field_provider_available() {
		if ( ! function_exists( 'bp_is_active' ) || ! bp_is_active( 'xprofile' ) ) {
			return false;
		}

		return function_exists( 'bp_get_profile_field_data' );
	}

	/**
	 * Return the configured BuddyPress xProfile field value for a creator.
	 *
	 * The caller must first establish provider availability with
	 * profile_field_provider_available(). Results from a present provider
	 * are deliberately returned unchanged so the caller preserves its
	 * existing fallback and formatting behavior.
	 *
	 * @param mixed $user_id WordPress user ID.
	 * @param mixed $field_name Configured xProfile field name.
	 * @return mixed Raw host result, or an empty string when unavailable.
	 */
	public static function profile_field_value( $user_id, $field_name ) {
		if ( ! function_exists( 'bp_get_profile_field_data' ) ) {
			return '';
		}

		return bp_get_profile_field_data(
			array(
				'field'   => $field_name,
				'user_id' => $user_id,
			)
		);
	}

	/**
	 * Return the full BuddyPress avatar URL for a creator.
	 *
	 * The empty-string absence result preserves format_author()'s initialized
	 * photo value when the optional host is unavailable. A present host's
	 * result—including false, null, malformed values, or exceptions—remains
	 * untouched.
	 *
	 * @param mixed $user_id WordPress user ID.
	 * @return mixed Raw host result, or an empty string when unavailable.
	 */
	public static function full_avatar_url( $user_id ) {
		if ( ! function_exists( 'bp_core_fetch_avatar' ) ) {
			return '';
		}

		return bp_core_fetch_avatar(
			array(
				'item_id' => $user_id,
				'type'    => 'full',
				'html'    => false,
			)
		);
	}

	/**
	 * Return the thumbnail BuddyPress avatar URL for a creator.
	 *
	 * This is the thumbnail counterpart to full_avatar_url(). It deliberately
	 * has no BuddyPress active-component check: legacy callers already own
	 * that route/identity gate where one exists, while the adapter makes a
	 * partial optional host safely resolve to the established empty value.
	 * A present provider's result, including false, null, malformed values,
	 * and exceptions, is returned unchanged.
	 *
	 * @param mixed $user_id WordPress user ID.
	 * @return mixed Raw host result, or an empty string when unavailable.
	 */
	public static function thumbnail_avatar_url( $user_id ) {
		if ( ! function_exists( 'bp_core_fetch_avatar' ) ) {
			return '';
		}

		return bp_core_fetch_avatar(
			array(
				'item_id' => $user_id,
				'type'    => 'thumb',
				'html'    => false,
			)
		);
	}
}

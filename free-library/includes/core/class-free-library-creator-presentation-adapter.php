<?php
/**
 * Narrow compatibility adapter for optional bibliographic creator
 * presentation supplied by BuddyPress.
 *
 * Loading this class is intentionally passive. It reads no options, sanitises
 * no profile data, and writes no WordPress state. It forwards the optional
 * host calls and decides whether the configured profile field may be shown to
 * the current reader. The item-read service owns the configured field name
 * and the legacy fallback and formatting rules.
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
	 * ID of BuddyPress's own biography field once looked up, or 0 when there is none.
	 *
	 * @var int|null
	 */
	private static $wordpress_biography_field_id = null;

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
	 * Return whether a creator's configured profile field may be shown to the current reader.
	 *
	 * @param mixed $user_id WordPress user ID of the profile owner.
	 * @param mixed $field_name Configured xProfile field name or ID.
	 * @return bool Whether the field may be shown.
	 */
	public static function profile_field_is_visible( $user_id, $field_name ) {
		$owner_id   = (int) $user_id;
		$field_name = is_scalar( $field_name ) ? (string) $field_name : '';
		$viewer_id  = (int) get_current_user_id();
		try {
			$visible = self::host_shows_profile_field( $owner_id, $field_name, $viewer_id );
		} catch ( Throwable $error ) {
			$visible = false;
		}

		/**
		 * Filters whether a creator's BuddyPress profile field may be shown to the current reader.
		 *
		 * @param bool   $visible    BuddyPress's decision; false when it cannot be read.
		 * @param int    $owner_id   WordPress user ID of the profile owner.
		 * @param string $field_name Configured xProfile field name or ID, or the ID of BuddyPress's biography field.
		 * @param int    $viewer_id  Current reader's user ID, or 0 for the public.
		 */
		return (bool) apply_filters( 'free_library_creator_profile_field_visible', $visible, $owner_id, $field_name, $viewer_id );
	}

	/**
	 * Return whether a creator's WordPress biography may be shown to the current reader.
	 *
	 * Callers ask this before they use it in place of an empty or missing
	 * profile field. BuddyPress's own biography field edits the same text, so
	 * its visibility decides on a site that has one.
	 *
	 * @param mixed $user_id WordPress user ID of the biography's owner.
	 * @return bool Whether the biography may be shown.
	 */
	public static function wordpress_biography_is_visible( $user_id ) {
		if ( ! self::profile_field_provider_available() ) {
			return true;
		}

		try {
			$field_id = self::wordpress_biography_field_id();
		} catch ( Throwable $error ) {
			return false;
		}

		return $field_id < 1 || self::profile_field_is_visible( $user_id, (string) $field_id );
	}

	/**
	 * Ask BuddyPress whether one profile field is visible to a reader.
	 *
	 * BuddyPress's list of hidden fields leaves out a field whose owner never
	 * chose a level, so the field's effective level is checked as well. The
	 * public sees public fields only, whatever BuddyPress says: it reads viewer 0
	 * as "whoever is signed in".
	 *
	 * A field the site does not have hides nothing.
	 *
	 * @param int    $owner_id   WordPress user ID of the profile owner.
	 * @param string $field_name Configured xProfile field name or ID.
	 * @param int    $viewer_id  Current reader's user ID, or 0 for the public.
	 * @return bool Whether the field may be shown.
	 */
	private static function host_shows_profile_field( $owner_id, $field_name, $viewer_id ) {
		if ( $owner_id < 1 || '' === $field_name ) {
			return false;
		}

		$field_id = self::existing_field_id( $field_name );
		if ( $field_id < 1 ) {
			return true;
		}

		$level = (string) xprofile_get_field_visibility_level( $field_id, $owner_id );
		if ( '' === $level || ( $viewer_id < 1 && 'public' !== $level ) ) {
			return false;
		}

		$hidden_levels = bp_xprofile_get_hidden_field_types_for_user( $owner_id, $viewer_id );
		$hidden_fields = array_map( 'intval', bp_xprofile_get_hidden_fields_for_user( $owner_id, $viewer_id ) );

		return ! in_array( $level, $hidden_levels, true ) && ! in_array( $field_id, $hidden_fields, true );
	}

	/**
	 * Return the ID of a profile field given by name or number.
	 *
	 * @param string $field_name xProfile field name or ID.
	 * @return int Field ID, or 0 when the site has no such field.
	 */
	private static function existing_field_id( $field_name ) {
		if ( ! is_numeric( $field_name ) ) {
			return (int) xprofile_get_field_id_from_name( $field_name );
		}

		// BuddyPress answers a number it does not know with an empty field.
		$field = xprofile_get_field( (int) $field_name, null, false );

		return (int) ( $field->id ?? 0 );
	}

	/**
	 * Return the ID of the profile field that edits the WordPress biography.
	 *
	 * On a member's profile page BuddyPress leaves out the fields hidden from
	 * the reader, so nothing counts as hidden while this looks for the field.
	 *
	 * @return int Field ID, or 0 when the site has no such field.
	 * @throws RuntimeException When BuddyPress could not read its fields.
	 */
	private static function wordpress_biography_field_id() {
		if ( null === self::$wordpress_biography_field_id ) {
			add_filter( 'bp_xprofile_get_hidden_fields_for_user', '__return_empty_array', 99999 );
			try {
				$groups = bp_xprofile_get_groups(
					array(
						'user_id'      => 0,
						'fetch_fields' => true,
					)
				);
			} finally {
				remove_filter( 'bp_xprofile_get_hidden_fields_for_user', '__return_empty_array', 99999 );
			}

			$types = array();
			foreach ( $groups as $group ) {
				foreach ( $group->fields ?? array() as $field ) {
					$types[ (int) $field->id ] = $field->type;
				}
			}
			// Every profile has the member's name, so an empty list is a failed read.
			if ( array() === $types ) {
				throw new RuntimeException( 'BuddyPress returned no profile fields.' );
			}
			self::$wordpress_biography_field_id = (int) array_search( 'wp-biography', $types, true );
		}

		return self::$wordpress_biography_field_id;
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
	 * @param mixed $field_name Configured xProfile field name or ID.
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

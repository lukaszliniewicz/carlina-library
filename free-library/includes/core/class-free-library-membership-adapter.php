<?php
/**
 * Narrow compatibility adapter for the optional host membership authority.
 *
 * This class is intentionally passive: loading it does not inspect or change
 * WordPress state. The optional approval function remains authoritative when it
 * is available, while standalone installations retain WordPress's existing
 * authenticated-member fallback.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Forward optional membership authority without changing standalone admission.
 */
final class Free_Library_Membership_Adapter {
	/**
	 * Return whether the current authenticated principal may use member data.
	 *
	 * @return bool
	 */
	public static function current_user_has_member_access() {
		if ( ! is_user_logged_in() ) {
			return false;
		}

		$user_id = get_current_user_id();
		if ( $user_id <= 0 ) {
			return false;
		}

		return self::is_approved_principal( $user_id );
	}

	/**
	 * Return whether a positive principal ID is approved by the optional
	 * The host authority, or accepted by the standalone fallback.
	 *
	 * @param mixed $user_id WordPress principal ID.
	 * @return bool
	 */
	public static function is_approved_principal( $user_id ) {
		$user_id = (int) $user_id;
		if ( $user_id <= 0 ) {
			return false;
		}

		if ( function_exists( 'iarf_user_is_approved' ) ) {
			return (bool) iarf_user_is_approved( $user_id );
		}

		return true;
	}
}

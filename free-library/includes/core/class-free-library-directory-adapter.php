<?php
/**
 * Narrow compatibility adapter for optional directory presentation.
 *
 * Loading this class is intentionally passive. It does not inspect the
 * current principal, register hooks, read or write options, or infer an
 * installation identity. BuddyPress remains an optional presentation
 * provider for profile URLs and the legacy WordPress avatar fallback.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep optional host operations passive and scoped to their existing callers.
 */
final class Free_Library_Directory_Adapter {
	/**
	 * Resolve the optional directory profile URL for public attribution.
	 *
	 * @param mixed $user_id WordPress principal ID.
	 * @return mixed The first available host profile URL, unchanged.
	 */
	public static function preferred_profile_url( $user_id ) {
		if ( function_exists( 'bp_members_get_user_url' ) ) {
			return bp_members_get_user_url( $user_id );
		}

		if ( function_exists( 'bp_core_get_user_domain' ) ) {
			return bp_core_get_user_domain( $user_id );
		}

		return get_author_posts_url( $user_id );
	}

	/**
	 * Resolve the validated public profile URL for a bibliographic author.
	 *
	 * This is deliberately distinct from preferred_profile_url(). The older
	 * method preserves the raw optional-provider value for reader attribution;
	 * this public REST projection must expose a usable URL or the WordPress
	 * author fallback. Provider exceptions intentionally propagate unchanged.
	 *
	 * @param mixed $user_id WordPress principal ID.
	 * @return string Public profile URL.
	 */
	public static function public_author_profile_url( $user_id ) {
		$provider_url = null;

		if ( function_exists( 'bp_members_get_user_url' ) ) {
			$provider_url = bp_members_get_user_url( $user_id );
		} elseif ( function_exists( 'bp_core_get_user_domain' ) ) {
			$provider_url = bp_core_get_user_domain( $user_id );
		}

		if ( is_string( $provider_url ) && '' !== $provider_url && 0 === strpos( $provider_url, 'http' ) ) {
			return $provider_url;
		}

		return get_author_posts_url( $user_id );
	}

	/**
	 * Prefer the optional directory avatar when the host provides it.
	 *
	 * @param mixed $user_id WordPress principal ID.
	 * @param mixed $wordpress_fallback Existing WordPress avatar value.
	 * @return mixed The optional avatar or the supplied fallback.
	 */
	public static function preferred_avatar_url( $user_id, $wordpress_fallback ) {
		if ( ! function_exists( 'bp_core_fetch_avatar' ) ) {
			return $wordpress_fallback;
		}

		$directory_avatar = bp_core_fetch_avatar(
			array(
				'item_id' => (int) $user_id,
				'type'    => 'thumb',
				'html'    => false,
			)
		);

		return $directory_avatar ? $directory_avatar : $wordpress_fallback;
	}
}

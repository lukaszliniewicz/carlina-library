<?php
/**
 * Passive optional host application navigation for authorized collections.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-free-library-group-adapter.php';

/** Read host navigation without granting any group or collection authority. */
final class Free_Library_Network_Group_Navigation_Adapter {
	/**
	 * Read the current host destination without retaining provider state.
	 *
	 * @param int $group_id Canonical group identity from the authorized collection.
	 * @param int $user_id Explicit current WordPress principal.
	 * @return string|null Nonblank host URL or unavailable.
	 */
	public static function group_library_url( int $group_id, int $user_id ): ?string {
		if ( $group_id <= 0 || $user_id <= 0 || ! function_exists( 'iarf_get_group_library_url' ) ) {
			return null;
		}
		try {
			if ( ! Free_Library_Group_Adapter::user_can_view_group_collection_metadata( $user_id, $group_id ) ) {
				return null;
			}
			$url = iarf_get_group_library_url( $group_id );
			return is_string( $url ) && '' !== trim( $url ) && strlen( $url ) <= 2048 ? $url : null;
		} catch ( Throwable $error ) {
			return null;
		}
	}
}

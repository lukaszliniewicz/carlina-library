<?php
/**
 * Optional membership-adapter seam for this disposable native fixture only.
 *
 * @package FreeLibrary
 */

if ( ! function_exists( 'iarf_user_is_approved' ) ) {
	/**
	 * Return the explicitly selected fixture approval state for a user.
	 *
	 * @param int $user_id WordPress user ID.
	 * @return bool Whether the synthetic actor is approved.
	 */
	function iarf_user_is_approved( $user_id ) {
		return 'denied' !== get_user_meta( (int) $user_id, '_mcp_editor_fixture_approval', true );
	}
}

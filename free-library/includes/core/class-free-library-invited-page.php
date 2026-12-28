<?php
/**
 * The page that an invitation opens.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One page for every invitation, at `<library>/invited/`, sent like the page of
 * the share links: the token stands after the `#`, so no server sees it in a
 * request for the page.
 */
final class Free_Library_Invited_Page {

	/** Add the hook. */
	public static function register_hooks(): void {
		// Before a theme, a closed door or another plugin decides about the page.
		add_action( 'parse_request', array( self::class, 'parse_request' ) );
		// Names and addresses go after ninety days, also where nobody looks at the list.
		add_action( 'free_library_daily_gc', array( 'Free_Library_Invitations', 'purge' ) );
	}

	/**
	 * Send the page and stop, or leave the request alone. Where invitations are
	 * off, there is nothing at this address.
	 *
	 * @param mixed $wp Current WordPress environment.
	 */
	public static function parse_request( $wp ): void {
		$page_id = (int) get_option( 'free_library_page_id', 0 );
		$slug    = $page_id ? (string) get_post_field( 'post_name', $page_id ) : '';
		if ( '' === $slug || ! is_object( $wp ) || Free_Library_Router::invited_rule( $slug ) !== ( $wp->matched_rule ?? '' ) ) {
			return;
		}
		$url = Free_Library_Invitations::page_url();
		if ( null === $url || ! Free_Library_Invitations::on() ) {
			$wp->query_vars = array( 'error' => '404' );
			return;
		}
		Free_Library_Shared_Page::send( $url, 'invited', __( 'Your invitation', 'free-library' ), __( 'Enable JavaScript to open this invitation.', 'free-library' ) );
		exit;
	}
}

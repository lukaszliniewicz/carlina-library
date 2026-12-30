<?php
/**
 * The person's own links, for a theme without a header to put them in.
 *
 * A site's header usually offers the profile and "Log out". A theme that gives
 * the Library the whole window has none, and asks for them here by name
 * (ADR-0211). Without such a theme nothing is added.
 *
 * @package Free_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What the application's account menu links to.
 */
final class Free_Library_Account_Menu {
	/**
	 * The theme feature that asks for the menu.
	 */
	public const THEME_FEATURE = 'carlina-library-account-menu';

	/**
	 * The theme feature that asks for the library's name in the same bar (ADR-0211).
	 */
	public const NAME_FEATURE = 'carlina-library-name';

	/**
	 * Whether the application's bar carries the library's name, because the theme has no header.
	 *
	 * @return bool
	 */
	public static function carries_name(): bool {
		return (bool) current_theme_supports( self::NAME_FEATURE );
	}

	/**
	 * The menu for the current visitor, or null when the theme did not ask for one.
	 *
	 * An address is empty when the person may not go there. All are empty for
	 * a visitor, whom the application offers to log in.
	 *
	 * @param string $after_logout Where "Log out" leads to.
	 * @return array{name:string,profile_url:string,people_url:string,wordpress_url:string,logout_url:string}|null
	 */
	public static function settings( string $after_logout ): ?array {
		if ( ! current_theme_supports( self::THEME_FEATURE ) ) {
			return null;
		}
		$user = wp_get_current_user();
		if ( ! $user->exists() ) {
			return array(
				'name'          => '',
				'profile_url'   => '',
				'people_url'    => '',
				'wordpress_url' => '',
				'logout_url'    => '',
			);
		}
		// Where the Library looks after accounts, both lead to its own pages (ADR-0225).
		$library = class_exists( 'Free_Library_Accounts', false ) && Free_Library_Accounts::are_looked_after() ? (string) get_permalink( (int) get_option( 'free_library_page_id', 0 ) ) : '';
		$people  = current_user_can( 'list_users' ) ? admin_url( 'users.php' ) : '';
		return array(
			'name'          => $user->display_name,
			'profile_url'   => '' === $library ? get_edit_profile_url( $user->ID ) : trailingslashit( $library ) . 'my-library?view=account',
			'people_url'    => '' === $library || ! Free_Library_Invitations::may_invite( $user->ID ) ? $people : trailingslashit( $library ) . 'manage?tab=people',
			'wordpress_url' => current_user_can( 'manage_options' ) ? admin_url() : '',
			// WordPress returns this address ready for HTML; the application needs it plain.
			'logout_url'    => wp_specialchars_decode( wp_logout_url( $after_logout ), ENT_QUOTES ),
		);
	}
}

<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Descriptive contract fixture follows the repository test filename convention.
/**
 * The account menu exists only where the theme asks for it, and links only
 * to what the person may open.
 *
 * @package FreeLibraryTests
 */

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/' );

/** The logged-in person of the fixture; id 0 is a visitor. */
final class WP_User {
	/**
	 * Describe one person.
	 *
	 * @param int    $ID           User id.
	 * @param string $display_name Name shown to others.
	 */
	public function __construct( public int $ID, public string $display_name ) {} // phpcs:ignore WordPress.NamingConventions.ValidVariableName.PropertyNotSnakeCase -- WordPress's own property name.

	/** Whether somebody is logged in. */
	public function exists(): bool {
		return $this->ID > 0;
	}
}

$features     = array();
$user         = new WP_User( 0, '' );
$capabilities = array();

// phpcs:disable Squiz.Commenting.FunctionComment.Missing -- Plain stand-ins for WordPress functions.
function current_theme_supports( string $feature ): bool {
	return in_array( $feature, $GLOBALS['features'], true );
}
function wp_get_current_user(): WP_User {
	return $GLOBALS['user'];
}
function current_user_can( string $capability ): bool {
	return in_array( $capability, $GLOBALS['capabilities'], true );
}
function get_edit_profile_url( int $user_id ): string {
	return "https://library.test/wp-admin/profile.php?user={$user_id}";
}
function admin_url( string $path = '' ): string {
	return "https://library.test/wp-admin/{$path}";
}
function wp_logout_url( string $redirect ): string {
	return htmlspecialchars( 'https://library.test/wp-login.php?action=logout&redirect_to=' . rawurlencode( $redirect ) . '&_wpnonce=abc', ENT_QUOTES );
}
function wp_specialchars_decode( string $text, int $flags = ENT_NOQUOTES ): string {
	return htmlspecialchars_decode( $text, $flags );
}
// phpcs:enable Squiz.Commenting.FunctionComment.Missing

require dirname( __DIR__ ) . '/free-library/includes/class-free-library-account-menu.php';

/**
 * Stop at the first broken promise.
 *
 * @param mixed  $expected Expected value.
 * @param mixed  $actual   Actual value.
 * @param string $message  What was promised.
 */
function account_menu_same( $expected, $actual, string $message ): void {
	if ( $expected !== $actual ) {
		fwrite( STDERR, "FAIL: {$message}\n" . var_export( $actual, true ) . "\n" );
		exit( 1 );
	}
}

$catalogue = 'https://library.test/library/';

$user         = new WP_User( 7, 'Ada Example' );
$capabilities = array( 'list_users', 'manage_options' );
account_menu_same( null, Free_Library_Account_Menu::settings( $catalogue ), 'An ordinary theme gets no menu, whoever is logged in.' );

$features = array( 'carlina-library-account-menu' );
account_menu_same(
	array(
		'name'          => 'Ada Example',
		'profile_url'   => 'https://library.test/wp-admin/profile.php?user=7',
		'people_url'    => 'https://library.test/wp-admin/users.php',
		'wordpress_url' => 'https://library.test/wp-admin/',
		'logout_url'    => 'https://library.test/wp-login.php?action=logout&redirect_to=https%3A%2F%2Flibrary.test%2Flibrary%2F&_wpnonce=abc',
	),
	Free_Library_Account_Menu::settings( $catalogue ),
	'An administrator gets every link, and "Log out" as a plain address that leads back to the catalogue.'
);

$capabilities = array();
$reader       = Free_Library_Account_Menu::settings( $catalogue );
account_menu_same( array( '', '' ), array( $reader['people_url'], $reader['wordpress_url'] ), 'A reader is not sent where they may not go.' );
account_menu_same( true, '' !== $reader['profile_url'] && '' !== $reader['logout_url'], 'A reader can change their password and log out.' );

account_menu_same( false, Free_Library_Account_Menu::carries_name(), 'The menu alone does not bring the name of the library into the bar.' );
$features[] = 'carlina-library-name';
account_menu_same( true, Free_Library_Account_Menu::carries_name(), 'A theme without a header asks for the name.' );

$looked_after = false;
$may_invite   = true;
// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound, Squiz.Commenting -- Plain stand-ins, which come in only here.
if ( ! class_exists( 'Free_Library_Accounts', false ) ) {
	final class Free_Library_Accounts {
		public static function are_looked_after(): bool {
			return $GLOBALS['looked_after'];
		}
	}
	final class Free_Library_Invitations {
		public static function may_invite( int $user ): bool {
			return 7 === $user && $GLOBALS['may_invite'];
		}
	}
	function get_option(): int {
		return 12;
	}
	function get_permalink( int $page ): string {
		return 12 === $page ? 'https://library.test/library' : '';
	}
	function trailingslashit( string $url ): string {
		return rtrim( $url, '/' ) . '/';
	}
}
// phpcs:enable Generic.Files.OneObjectStructurePerFile.MultipleFound, Squiz.Commenting
account_menu_same( $reader, Free_Library_Account_Menu::settings( $catalogue ), 'While accounts are looked after in WordPress, both links lead there.' );
$looked_after = true;
$inside       = Free_Library_Account_Menu::settings( $catalogue );
account_menu_same( array( 'https://library.test/library/my-library?view=account', 'https://library.test/library/manage?tab=people' ), array( $inside['profile_url'], $inside['people_url'] ), 'Where the Library looks after them, both lead to its own pages.' );
$may_invite = false;
account_menu_same( '', Free_Library_Account_Menu::settings( $catalogue )['people_url'], 'The page of the people is for those who may add some.' );

$user = new WP_User( 0, '' );
account_menu_same( '', implode( '', Free_Library_Account_Menu::settings( $catalogue ) ), 'A visitor gets a menu without links; the application offers to log in.' );

echo "Account menu contract passed.\n";

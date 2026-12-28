<?php
/**
 * The notice that leads to the setup: where it stands, for whom, and until when.
 *
 * @package FreeLibraryTests
 */

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/' );

$GLOBALS['now'] = array();

final class Notice_Left extends RuntimeException {}

function add_action( $hook, $callback ) {
	$GLOBALS['hooks'][ $hook ] = $callback;
}
function get_current_screen() {
	return null === $GLOBALS['now']['screen'] ? null : (object) array( 'id' => $GLOBALS['now']['screen'] );
}
function current_user_can( $capability ) {
	return 'manage_options' === $capability && $GLOBALS['now']['administrator'];
}
function get_current_user_id() {
	return 3;
}
function get_user_meta( $user, $key ) {
	return $GLOBALS['meta'][ $user ][ $key ] ?? '';
}
function update_user_meta( $user, $key, $value ) {
	$GLOBALS['meta'][ $user ][ $key ] = $value;
}
function free_library_product_name() {
	return 'Books & Co';
}
function __( $text ) {
	return $text;
}
function esc_html( $text ) {
	return htmlspecialchars( $text, ENT_QUOTES );
}
function esc_html__( $text ) {
	return esc_html( $text );
}
function esc_url( $url ) {
	return htmlspecialchars( $url, ENT_QUOTES );
}
function add_query_arg( $key, $value, $url ) {
	return "{$url}&{$key}={$value}";
}
function admin_url( $path = '' ) {
	return "https://example.org/wp-admin/{$path}";
}
function wp_nonce_url( $url, $action ) {
	return "{$url}&_wpnonce={$action}";
}
function check_admin_referer( $action ) {
	$GLOBALS['checked'] = $action;
}
function wp_get_referer() {
	return $GLOBALS['now']['referer'] ?? false;
}
function wp_safe_redirect( $url ) {
	$GLOBALS['left'] = $url;
	throw new Notice_Left();
}
final class Free_Library_Settings {
	public static function frontend_url(): string {
		return 'https://example.org/?free_library_manage=1';
	}
}
final class Free_Library_Installation_Context {
	public static function is_setup_offered(): bool {
		return 'open' === $GLOBALS['now']['setup'];
	}
	public static function is_guided_setup_available(): bool {
		return 'elsewhere' !== $GLOBALS['now']['setup'];
	}
}
final class Free_Library_Setup_Adoption_Journal {
	public static function read() {
		return 'unreadable' === $GLOBALS['now']['setup'] ? new stdClass() : array( 'active' => in_array( $GLOBALS['now']['setup'], array( 'begun', 'elsewhere' ), true ) ? array( 'x' ) : null );
	}
}

final class Free_Library_Setup_Run {
	public static function is_begun(): bool {
		return 'named' === $GLOBALS['now']['setup'];
	}
}

require_once dirname( __DIR__ ) . '/free-library/includes/class-free-library-setup-notice.php';

function notice_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

/**
 * What stands on the screen.
 *
 * @param array<string,mixed> $changes Differences from a new site.
 */
function notice_shown( array $changes = array() ): string {
	$GLOBALS['now'] = $changes + array(
		'screen'        => 'plugins',
		'administrator' => true,
		'setup'         => 'open',
	);
	ob_start();
	$GLOBALS['hooks']['admin_notices']();
	return (string) ob_get_clean();
}

Free_Library_Setup_Notice::register_hooks();
$new = notice_shown();
notice_assert( str_contains( $new, 'Books &amp; Co is installed.' ) && str_contains( $new, 'href="https://example.org/?free_library_manage=1&amp;section=setup">Set up<' ), 'a new site is led to the setup' );
notice_assert( $new === notice_shown( array( 'screen' => 'dashboard' ) ), 'also from the Dashboard' );
notice_assert( str_contains( notice_shown( array( 'setup' => 'begun' ) ), 'The setup of Books &amp; Co is not finished.' ), 'a setup that broke off is named' );
notice_assert( str_contains( notice_shown( array( 'setup' => 'named' ) ), 'is not finished.' ), 'also one that broke off right after the name' );
foreach (
	array(
		'another screen'                         => array( 'screen' => 'edit-post' ),
		'no screen'                              => array( 'screen' => null ),
		'somebody who may not set it up'         => array( 'administrator' => false ),
		'a finished setup'                       => array( 'setup' => 'finished' ),
		'a site where the guide is not for'      => array( 'setup' => 'elsewhere' ),
		'a record that cannot be read'           => array( 'setup' => 'unreadable' ),
	) as $label => $changes
) {
	notice_assert( '' === notice_shown( $changes ), "nothing for {$label}" );
}

/** Put it away and tell where that led. */
function notice_put_away(): string {
	try {
		$GLOBALS['hooks']['admin_post_free_library_setup_later']();
	} catch ( Notice_Left $left ) {
		unset( $left );
	}
	return $GLOBALS['left'];
}
notice_shown( array( 'administrator' => false ) );
notice_put_away();
notice_assert( '' !== notice_shown(), 'only an administrator puts it away' );
notice_assert( 'https://example.org/wp-admin/' === notice_put_away() && 'free_library_setup_later' === $GLOBALS['checked'], 'the request is checked, and leads back' );
notice_assert( '' === notice_shown() && '' === notice_shown( array( 'setup' => 'begun' ) ), 'and stays away' );
notice_assert( str_starts_with( (string) array_key_first( $GLOBALS['meta'][3] ), '_free_library_' ), 'the uninstaller finds what is kept' );
$GLOBALS['now']['referer'] = 'https://example.org/wp-admin/plugins.php';
notice_assert( 'https://example.org/wp-admin/plugins.php' === notice_put_away(), 'to where it was pressed' );

echo "Setup notice passed.\n";

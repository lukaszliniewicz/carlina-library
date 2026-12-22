<?php
/**
 * Active management-entry notices, hook ownership and legacy-form retirement.
 *
 * @package FreeLibrary
 */

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );
define( 'FREE_LIBRARY_PLUGIN_DIR', '/plugins/free-library/' );

$GLOBALS['settings_admin_assertions']     = 0;
$GLOBALS['settings_admin_manage_options'] = true;
$GLOBALS['settings_admin_user_id']        = 17;
$GLOBALS['settings_admin_hooks']          = array();
$GLOBALS['settings_admin_transients']     = array();
$GLOBALS['settings_admin_expiry']         = array();
$GLOBALS['settings_admin_option_updates'] = array();
$GLOBALS['settings_admin_setup_offered']  = true;

/**
 * Assert a bounded entry contract without WordPress or provider I/O.
 *
 * @param bool   $condition Observed result.
 * @param string $label Failure context.
 * @return void
 */
function settings_admin_assert( bool $condition, string $label ): void {
	if ( ! $condition ) {
		fwrite( STDERR, 'FAIL: ' . $label . "\n" );
		exit( 1 );
	}
	++$GLOBALS['settings_admin_assertions'];
}

/**
 * Record an action registration without invoking its callback.
 *
 * @param string $hook Hook name.
 * @param mixed  $callback Callback observation.
 * @param int    $priority Hook priority.
 * @param int    $accepted_args Accepted argument count.
 * @return void
 */
function add_action( string $hook, mixed $callback, int $priority = 10, int $accepted_args = 1 ): void {
	$GLOBALS['settings_admin_hooks'][] = array(
		'hook'          => $hook,
		'callback'      => $callback,
		'priority'      => $priority,
		'accepted_args' => $accepted_args,
	);
}

/**
 * Record a filter through the same passive hook census.
 *
 * @param string $hook Hook name.
 * @param mixed  $callback Callback observation.
 * @param int    $priority Hook priority.
 * @param int    $accepted_args Accepted argument count.
 * @return void
 */
function add_filter( string $hook, mixed $callback, int $priority = 10, int $accepted_args = 1 ): void {
	add_action( $hook, $callback, $priority, $accepted_args );
}

/**
 * Supply the selected synthetic capability observation.
 *
 * @param string $capability Requested capability.
 * @return bool
 */
function current_user_can( string $capability ): bool {
	return 'manage_options' === $capability && $GLOBALS['settings_admin_manage_options'];
}

/**
 * Supply the selected synthetic principal.
 *
 * @return int
 */
function get_current_user_id(): int {
	return $GLOBALS['settings_admin_user_id'];
}

/**
 * Normalize the fixed synthetic notice selectors.
 *
 * @param string $value Notice selector.
 * @return string
 */
function sanitize_key( string $value ): string {
	return (string) preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $value ) );
}

/**
 * Store a notice only in the owned in-memory fixture.
 *
 * @param string $key Transient selector.
 * @param mixed  $value Notice envelope.
 * @param int    $expiration Expiration seconds.
 * @return bool
 */
function set_transient( string $key, mixed $value, int $expiration ): bool {
	$GLOBALS['settings_admin_transients'][ $key ] = $value;
	$GLOBALS['settings_admin_expiry'][ $key ]     = $expiration;
	return true;
}

/**
 * Read a synthetic current-user notice.
 *
 * @param string $key Transient selector.
 * @return mixed
 */
function get_transient( string $key ): mixed {
	return $GLOBALS['settings_admin_transients'][ $key ] ?? false;
}

/**
 * Remove only the selected synthetic notice.
 *
 * @param string $key Transient selector.
 * @return bool
 */
function delete_transient( string $key ): bool {
	$present = array_key_exists( $key, $GLOBALS['settings_admin_transients'] );
	unset( $GLOBALS['settings_admin_transients'][ $key ] );
	return $present;
}

/**
 * Record the existing rewrite intent without touching persisted options.
 *
 * @param string $name Option selector.
 * @param mixed  $value Intended value.
 * @return bool
 */
function update_option( string $name, mixed $value ): bool {
	$GLOBALS['settings_admin_option_updates'][] = array( $name, $value );
	return true;
}

/**
 * Keep the last two parts of a plugin file.
 *
 * @param string $file Plugin file.
 * @return string
 */
function plugin_basename( string $file ): string {
	return basename( dirname( $file ) ) . '/' . basename( $file );
}

/**
 * Give the address of the site.
 *
 * @param string $path Path on the site.
 * @return string
 */
function home_url( string $path = '' ): string {
	return 'https://library.example' . $path;
}

/**
 * Set parameters of an address.
 *
 * @param array<string,string>|string $key Parameters, or the name of one.
 * @param string                      $value Address, or the value of the one.
 * @param string                      $url Address for the one.
 * @return string
 */
function add_query_arg( array|string $key, string $value, string $url = '' ): string {
	list( $base, $query ) = explode( '?', is_array( $key ) ? $value : $url, 2 ) + array( 1 => '' );
	parse_str( $query, $given );
	return $base . '?' . http_build_query( array_replace( $given, is_array( $key ) ? $key : array( $key => $value ) ) );
}

/**
 * Nobody is signed in.
 *
 * @return bool
 */
function is_user_logged_in(): bool {
	return false;
}

/**
 * Mark the address that a sign-in leads on to.
 *
 * @param string $redirect Address.
 * @return string
 */
function wp_login_url( string $redirect ): string {
	return 'login:' . $redirect;
}

/**
 * End the request with its redirect.
 *
 * @param string $location Address.
 * @throws RuntimeException Always, with the address.
 */
function wp_safe_redirect( string $location ): void {
	throw new RuntimeException( $location ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Test only.
}

/**
 * Pass an address on.
 *
 * @param string $url Address.
 * @return string
 */
function esc_url( string $url ): string {
	return $url;
}

/**
 * Pass a text on.
 *
 * @param string $text Text.
 * @return string
 */
function esc_html__( string $text ): string {
	return $text;
}

/**
 * Whether the setup is on offer.
 */
final class Free_Library_Installation_Context { // phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound -- Test stand-in.
	/**
	 * Report the chosen state.
	 *
	 * @return bool
	 */
	public static function is_setup_offered(): bool {
		return $GLOBALS['settings_admin_setup_offered'];
	}
}

require_once dirname( __DIR__ ) . '/free-library/includes/class-free-library-settings.php';

$settings   = Free_Library_Settings::instance();
$hook_count = count( $GLOBALS['settings_admin_hooks'] );
settings_admin_assert( Free_Library_Settings::instance() === $settings && count( $GLOBALS['settings_admin_hooks'] ) === $hook_count, 'entry singleton registers hooks once' );
$hook_names = array_column( $GLOBALS['settings_admin_hooks'], 'hook' );
foreach ( array( 'admin_menu', 'admin_init', 'admin_enqueue_scripts' ) as $retired_hook ) {
	settings_admin_assert( ! in_array( $retired_hook, $hook_names, true ), 'no retired settings-form hook: ' . $retired_hook );
}
$hook_methods = array_map(
	static fn ( $hook ) => is_array( $hook['callback'] ) ? $hook['callback'][1] : $hook['callback'],
	$GLOBALS['settings_admin_hooks']
);
foreach ( array( 'render_frontend_management', 'redirect_legacy_settings', 'handle_google_oauth_migration', 'plugin_settings_link', 'schedule_rewrite_flush' ) as $current_callback ) {
	settings_admin_assert( in_array( $current_callback, $hook_methods, true ), 'current entry/callback remains registered: ' . $current_callback );
}
settings_admin_assert( in_array( 'update_option_free_library_page_id', $hook_names, true ), 'page-change intent remains registered on frontend requests' );
settings_admin_assert( in_array( 'Free_Library_Recommendations::invalidate_cache', $hook_methods, true ), 'recommendation cache invalidation remains registered' );

// A new library is led to its setup from the list of plugins, and one that is set up or older is not.
$own           = 'free-library/free-library.php';
$settings_link = '<a href="https://library.example/?free_library_manage=1&tab=settings">Settings</a>';
$setup_link    = '<a href="https://library.example/?free_library_manage=1&tab=settings&section=setup">Set up</a>';
settings_admin_assert( array( 'Deactivate', $setup_link, $settings_link ) === $settings->plugin_settings_link( array( 'Deactivate' ), $own ), 'a library that is not set up offers its setup' );
$GLOBALS['settings_admin_setup_offered'] = false;
settings_admin_assert( array( $settings_link ) === $settings->plugin_settings_link( array(), $own ), 'only the settings are offered' );
$GLOBALS['settings_admin_setup_offered'] = true;
settings_admin_assert( array() === $settings->plugin_settings_link( array(), 'other/other.php' ), 'another plugin gets no link' );
$GLOBALS['settings_admin_manage_options'] = false;
settings_admin_assert( array() === $settings->plugin_settings_link( array(), $own ), 'only an administrator gets a link' );
$GLOBALS['settings_admin_manage_options'] = true;

// Whoever has to sign in first arrives at the screen that was asked for.
foreach ( array(
	array( array(), 'tab=settings' ),
	array( array( 'section' => 'setup' ), 'tab=settings&section=setup' ),
	array( array( 'tab' => 'sources' ), 'tab=sources' ),
	array( array( 'section' => array( 'setup' ) ), 'tab=settings' ),
	array( array( 'section' => 'set"up&x=1' ), 'tab=settings&section=setupx1' ),
) as list( $asked, $query ) ) {
	$_GET = array( 'free_library_manage' => '1' ) + $asked;
	try {
		$settings->render_frontend_management();
		$target = '';
	} catch ( RuntimeException $redirect ) {
		$target = $redirect->getMessage();
	}
	settings_admin_assert( 'login:https://library.example/?free_library_manage=1&' . $query === $target, 'the sign-in leads on to ' . $query );
}
$_GET = array();

// The class is an entry/transport owner; it no longer contains a second form/writer.
$expected_methods = array( '__construct', 'consume_frontend_notice', 'consume_settings_notice', 'frontend_url', 'handle_google_oauth_migration', 'instance', 'normalize_admin_notice', 'plugin_settings_link', 'queue_admin_notice', 'redirect_legacy_settings', 'render_frontend_management', 'schedule_rewrite_flush' );
$actual_methods   = array_map( static fn ( ReflectionMethod $method ) => $method->getName(), ( new ReflectionClass( $settings ) )->getMethods() );
sort( $expected_methods );
sort( $actual_methods );
settings_admin_assert( $expected_methods === $actual_methods, 'only the active management entry and callback boundary remains' );
settings_admin_assert( ! method_exists( 'Free_Library_Recommendations', 'render_settings_field' ) && method_exists( 'Free_Library_Recommendations', 'sanitize_settings' ), 'retired recommendation form leaves the canonical sanitizer intact' );
foreach ( array( 'css/free-library-admin.css', 'js/free-library-settings.js' ) as $retired_asset ) {
	settings_admin_assert( ! is_file( dirname( __DIR__ ) . '/free-library/assets/' . $retired_asset ), 'unused legacy asset is removed: ' . $retired_asset );
}

foreach ( array( 'auth_success', 'auth_error', 'yt_auth_success', 'yt_auth_error', 'deauth_success', 'deauth_yt_success' ) as $notice_code ) {
	settings_admin_assert( Free_Library_Settings::queue_admin_notice( $notice_code ), 'server-issued notice queues: ' . $notice_code );
	$notice_key = Free_Library_Settings::ADMIN_NOTICE_TRANSIENT_PREFIX . 17;
	settings_admin_assert( 300 === $GLOBALS['settings_admin_expiry'][ $notice_key ], 'notice retains its finite expiry' );
	$notice = $settings->consume_frontend_notice();
	settings_admin_assert( true === $notice[ $notice_code ], 'current frontend consumes the notice: ' . $notice_code );
	settings_admin_assert( array() === $GLOBALS['settings_admin_transients'], 'notice is consumed once' );
	settings_admin_assert( false === $settings->consume_frontend_notice()[ $notice_code ], 'a consumed notice cannot be replayed' );
}

Free_Library_Settings::queue_admin_notice(
	'google_oauth_migrated',
	array(
		'source'      => 'YOUTUBE',
		'reauthorize' => array( 'drive', 'youtube', 'drive', 'unrelated', 71 ),
	)
);
$notice = $settings->consume_frontend_notice();
settings_admin_assert( 'youtube' === $notice['google_oauth_migrated'] && array( 'drive', 'youtube' ) === $notice['google_oauth_reauth'], 'migration notice retains only unique supported services' );
Free_Library_Settings::queue_admin_notice( 'google_oauth_migration_error', array( 'error' => 'google_oauth_token_cleanup_failed' ) );
settings_admin_assert( 'google_oauth_token_cleanup_failed' === $settings->consume_frontend_notice()['google_oauth_migration_error'], 'retryable token cleanup failure remains available to the frontend mapper' );
foreach ( array( 'forged_success', array( 'auth_success' ), null, false ) as $invalid_notice ) {
	settings_admin_assert( ! Free_Library_Settings::queue_admin_notice( $invalid_notice ), 'malformed or unknown notice selectors refuse storage' );
}

Free_Library_Settings::queue_admin_notice( 'auth_success' );
$GLOBALS['settings_admin_user_id'] = 23;
settings_admin_assert( false === $settings->consume_frontend_notice()['auth_success'] && 1 === count( $GLOBALS['settings_admin_transients'] ), 'another principal cannot consume the saved notice' );
$GLOBALS['settings_admin_user_id']        = 17;
$GLOBALS['settings_admin_manage_options'] = false;
settings_admin_assert( array() === $settings->consume_frontend_notice() && 1 === count( $GLOBALS['settings_admin_transients'] ), 'capability refusal precedes notice consumption' );
settings_admin_assert( ! Free_Library_Settings::queue_admin_notice( 'auth_success' ), 'non-administrator cannot issue a notice' );
$GLOBALS['settings_admin_manage_options'] = true;
settings_admin_assert( true === $settings->consume_frontend_notice()['auth_success'], 'the original administrator retains the notice' );
$GLOBALS['settings_admin_user_id'] = 0;
settings_admin_assert( ! Free_Library_Settings::queue_admin_notice( 'auth_success' ), 'absent principal cannot issue a notice' );
$GLOBALS['settings_admin_user_id'] = 17;

$_GET = array(
	'auth_success'          => '1',
	'google_oauth_migrated' => 'youtube',
);
settings_admin_assert( false === $settings->consume_frontend_notice()['auth_success'] && '' === $settings->consume_frontend_notice()['google_oauth_migrated'], 'query flags cannot forge server-issued outcomes' );
$_GET = array();

$settings->schedule_rewrite_flush( '23', 23 );
settings_admin_assert( array() === $GLOBALS['settings_admin_option_updates'], 'semantic no-op page changes retain the existing comparison' );
$settings->schedule_rewrite_flush( 23, 24 );
settings_admin_assert( array( array( 'free_library_needs_flush', 'true' ) ) === $GLOBALS['settings_admin_option_updates'], 'an effective page change records only its rewrite intent' );

echo 'Settings entry boundary regression tests passed (' . (int) $GLOBALS['settings_admin_assertions'] . " assertions).\n";

<?php

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . DIRECTORY_SEPARATOR );
// A supported WordPress, so the plugin's version guard lets the bootstrap run.
$wp_version = '6.9';

$search_bootstrap_hooks = array();

function plugin_dir_path( $file ) {
    return dirname( $file ) . DIRECTORY_SEPARATOR;
}

function plugin_dir_url( $file ) {
    return 'https://library.invalid/' . basename( dirname( $file ) ) . '/';
}

function add_action( $hook, $callback, ...$args ) {
    unset( $args );
    $GLOBALS['search_bootstrap_hooks'][ $hook ][] = $callback;
}

function add_filter( $hook, $callback, ...$args ) {
    unset( $args );
    $GLOBALS['search_bootstrap_hooks'][ $hook ][] = $callback;
}

function register_activation_hook( $file, $callback ) {
    unset( $file, $callback );
}

function register_deactivation_hook( $file, $callback ) {
    unset( $file, $callback );
}

function add_shortcode( $tag, $callback ) {
    unset( $tag, $callback );
}

class WP_REST_Controller {}
class WP_Sitemaps_Provider {}

require_once dirname( __DIR__ ) . '/free-library/free-library.php';

foreach ( $GLOBALS['search_bootstrap_hooks']['plugins_loaded'] ?? array() as $callback ) {
    $callback();
}

if ( ! class_exists( 'Free_Library_Search_Query', false ) ) {
    fwrite( STDERR, "Search-query bootstrap regression failed: neutral parser was not loaded.\n" );
    exit( 1 );
}
if ( interface_exists( 'IARF_Search_Provider', false ) || class_exists( 'Free_Library_Network_Search_Provider', false ) ) {
    fwrite( STDERR, "Search-query bootstrap regression failed: Network provider loaded without its contract.\n" );
    exit( 1 );
}

/**
 * Refuse a broken bootstrap action contract.
 *
 * @param bool   $condition Observed contract result.
 * @param string $message Failure description.
 * @return void
 */
function search_bootstrap_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, 'Bootstrap action regression failed: ' . $message . "\n" );
		exit( 1 );
	}
}

// Exercise the actual bridge methods with isolated service observations. The
// namespace keeps the loaded runtime services and their state untouched.
$bootstrap_lines = file( dirname( __DIR__ ) . '/free-library/free-library.php' );
search_bootstrap_assert( is_array( $bootstrap_lines ), 'The actual plugin source must be readable.' );
$action_methods = '';
foreach ( array( 'ensure_share_notification_schedule', 'retry_external_media_cleanup', 'register_scripts', 'enqueue_app_assets' ) as $method_name ) {
	$method          = new ReflectionMethod( Free_Library::class, $method_name );
	$action_methods .= implode( '', array_slice( $bootstrap_lines, $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1 ) );
}
$isolated_services = <<<'PHP'
namespace FreeLibraryBootstrapActionTest;
class Free_Library_Share_Notification_Queue {
	public static int $calls = 0;
	public static bool $result = false;
	public static function ensure_schedule(): bool {
		++self::$calls;
		return self::$result;
	}
}
class Free_Library_External_Media_Cleanup {
	public static array $calls = array();
	public static function process_pending( mixed $limit = 'service-default' ): array {
		self::$calls[] = $limit;
		return array( 'scanned' => 0 );
	}
}
class Free_Library_Frontend_Assets {
	public static int $instances = 0;
	public static array $calls = array();
	public function __construct() {
		++self::$instances;
	}
	public function register_scripts(): void {
		self::$calls[] = array( spl_object_id( $this ), 'register' );
	}
	public function enqueue_app_assets(): void {
		self::$calls[] = array( spl_object_id( $this ), 'enqueue' );
	}
}
PHP;
// phpcs:ignore Squiz.PHP.Eval.Discouraged -- Compile only reflection-whitelisted local callbacks into isolated doubles; no external input.
eval( $isolated_services . 'class ActionHarness { private ?Free_Library_Frontend_Assets $frontend_assets = null; ' . $action_methods . '}' );
$actions = new FreeLibraryBootstrapActionTest\ActionHarness();
search_bootstrap_assert( null === $actions->ensure_share_notification_schedule(), 'A refused schedule must not become an action return value.' );
FreeLibraryBootstrapActionTest\Free_Library_Share_Notification_Queue::$result = true;
search_bootstrap_assert( null === $actions->ensure_share_notification_schedule(), 'An accepted schedule must not become an action return value.' );
search_bootstrap_assert( 2 === FreeLibraryBootstrapActionTest\Free_Library_Share_Notification_Queue::$calls, 'Each action must invoke its service exactly once.' );
search_bootstrap_assert( null === $actions->retry_external_media_cleanup(), 'The no-argument action must preserve the service default and discard its report.' );
foreach ( array( '101', 0, array() ) as $raw_limit ) {
	search_bootstrap_assert( null === $actions->retry_external_media_cleanup( $raw_limit ), 'A supplied raw limit must retain the valueless action contract.' );
}
search_bootstrap_assert(
	array( 'service-default', '101', 0, array() ) === FreeLibraryBootstrapActionTest\Free_Library_External_Media_Cleanup::$calls,
	'No-argument defaults and supplied raw limits must reach the existing service unchanged.'
);

search_bootstrap_assert( 0 === FreeLibraryBootstrapActionTest\Free_Library_Frontend_Assets::$instances, 'Loading callbacks must not construct frontend assets.' );
foreach ( array( 'register_scripts', 'enqueue_app_assets', 'register_scripts', 'enqueue_app_assets' ) as $method_name ) {
	search_bootstrap_assert( null === $actions->$method_name(), 'Asset callbacks must preserve their void result.' );
}
$asset_calls = FreeLibraryBootstrapActionTest\Free_Library_Frontend_Assets::$calls;
search_bootstrap_assert( 1 === FreeLibraryBootstrapActionTest\Free_Library_Frontend_Assets::$instances && 1 === count( array_unique( array_column( $asset_calls, 0 ) ) ), 'Both callbacks must reuse one request-local asset owner.' );
search_bootstrap_assert( array( 'register', 'enqueue', 'register', 'enqueue' ) === array_column( $asset_calls, 1 ), 'Asset callbacks must retain call order and repeated invocation.' );

echo "Search-query Network-absent and action-adapter bootstrap regressions passed.\n";

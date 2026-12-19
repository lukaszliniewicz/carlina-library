<?php

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . DIRECTORY_SEPARATOR );
define( 'MINUTE_IN_SECONDS', 60 );

$GLOBALS['lms_cache_options'] = [];
$GLOBALS['lms_cache_store'] = [];
$GLOBALS['lms_cache_gateway_ready'] = true;
$GLOBALS['lms_cache_service_calls'] = 0;
$GLOBALS['lms_cache_service_error'] = null;

$GLOBALS['lms_cache_write_controls'] = array();

function lms_cache_assert( bool $condition, string $message ): void {
    if ( $condition ) return;
    fwrite( STDERR, "LMS public-cache authority regression failed: {$message}\n" );
    exit( 1 );
}

function __( $text, $domain = null ) { unset( $domain ); return $text; }
function add_action( $hook, $callback, $priority = 10, $accepted_args = 1 ) { unset( $hook, $callback, $priority, $accepted_args ); }
function apply_filters( $hook, $value ) { unset( $hook ); return $value; }
function is_admin() { return false; }
function is_user_logged_in() { return false; }
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $value ) ); }
function sanitize_text_field( $value ) { return trim( (string) $value ); }
function wp_unslash( $value ) { return $value; }
function determine_locale() { return 'en_US'; }
function get_locale() { return 'en_US'; }
function home_url( $path = '' ) { return 'https://library.invalid' . $path; }
function wp_json_encode( $value ) { return json_encode( $value ); }
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function get_option( $name, $default = false ) { return $GLOBALS['lms_cache_options'][ $name ] ?? $default; }
function add_option( $name, $value, $deprecated = '', $autoload = null ) {
    unset( $deprecated, $autoload );
    if ( array_key_exists( $name, $GLOBALS['lms_cache_options'] ) ) return false;
    $GLOBALS['lms_cache_options'][ $name ] = $value;
    return true;
}
/**
 * Simulate option update acknowledgements for the fixed cache-version option.
 *
 * @param string $name Option name.
 * @param mixed  $value Option value.
 * @param mixed  $autoload Autoload setting.
 * @return mixed Controlled native acknowledgement.
 */
function update_option( $name, $value, $autoload = null ) {
	unset( $autoload );
	$control                               = 'free_library_public_cache_version' === $name ? ( $GLOBALS['lms_cache_write_controls']['update_option'] ?? array() ) : array();
	$GLOBALS['lms_cache_options'][ $name ] = array_key_exists( 'stored_value', $control ) ? $control['stored_value'] : $value;
	return array_key_exists( 'result', $control ) ? $control['result'] : true;
}
function wp_cache_get( $key, $group = '', $force = false, &$found = null ) {
    unset( $force );
    $cache_key = $group . ':' . $key;
    $found = array_key_exists( $cache_key, $GLOBALS['lms_cache_store'] );
    return $found ? $GLOBALS['lms_cache_store'][ $cache_key ] : false;
}
/**
 * Simulate object-cache acknowledgements for the fixed last-changed key.
 *
 * @param string $key Cache key.
 * @param mixed  $value Cache value.
 * @param string $group Cache group.
 * @param int    $expiration Cache expiration.
 * @return mixed Controlled native acknowledgement.
 */
function wp_cache_set( $key, $value, $group = '', $expiration = 0 ) {
	unset( $expiration );
	$control = 'last_changed' === $key && 'free_library_public' === $group ? ( $GLOBALS['lms_cache_write_controls']['wp_cache_set'] ?? array() ) : array();
	$GLOBALS['lms_cache_store'][ $group . ':' . $key ] = array_key_exists( 'stored_value', $control ) ? $control['stored_value'] : $value;
	return array_key_exists( 'result', $control ) ? $control['result'] : true;
}

class WP_REST_Controller {}
class WP_Error {}
class WP_REST_Request {
    private $params;
    public function __construct( array $params = [] ) { $this->params = $params; }
    public function get_params() { return $this->params; }
    public function get_header( $name ) { unset( $name ); return ''; }
    public function get_param( $name ) { return $this->params[ $name ] ?? null; }
}
class WP_REST_Response {
    public $data;
    public $status;
    public $headers = [];
    public function __construct( $data = null, $status = 200 ) { $this->data = $data; $this->status = $status; }
    public function header( $name, $value ) { $this->headers[ $name ] = $value; }
}

final class IARF_LMS_Library_Gateway {
    public const CONTRACT_VERSION = 1;
    public static function contract_version() { return 1; }
    public static function readiness() {
        $ready = (bool) $GLOBALS['lms_cache_gateway_ready'];
        return [
            'contract_version' => 1,
            'ready' => $ready,
            'status' => $ready ? 'ready' : 'migration_pending',
            'reason' => $ready ? 'ready' : 'migration_pending',
            'installed_db_version' => '1',
            'required_db_version' => '1',
        ];
    }
    public static function authorize_projection( $course_id, $action, $user_id = null ) {
        unset( $action, $user_id );
        return [
            'decision' => $GLOBALS['lms_cache_gateway_ready'] ? 'allow' : 'unavailable',
            'reason' => $GLOBALS['lms_cache_gateway_ready'] ? 'policy_allowed' : 'migration_pending',
            'course_id' => (int) $course_id,
            'published_revision_id' => $GLOBALS['lms_cache_gateway_ready'] ? 7 : 0,
        ];
    }
    public static function canonical_url( $course_id, $user_id = 0 ) {
        unset( $user_id );
        $decision = self::authorize_projection( $course_id, 'overview', 0 );
        $decision['url'] = 'allow' === $decision['decision'] ? 'https://network.invalid/course/' : '';
        return $decision;
    }
}

final class Free_Library_REST_API {
    private static $instance;
    public static function instance() { return self::$instance ??= new self(); }
    public function get_namespace() { return 'free-library/v1'; }
}
final class Free_Library_Item_Write_Service {}
final class Free_Library_Item_Read_Service {
    public function get_items( $params ) {
        unset( $params );
        $GLOBALS['lms_cache_service_calls']++;
		if ( is_wp_error( $GLOBALS['lms_cache_service_error'] ) ) {
			return $GLOBALS['lms_cache_service_error'];
		}
        $ready = (bool) $GLOBALS['lms_cache_gateway_ready'];
        return [
            'data' => $ready ? [ [ 'id' => 91, 'title' => 'Owned projection' ] ] : [],
            'total' => $ready ? 1 : 0,
            'pages' => $ready ? 1 : 0,
            '_lms_authority' => [
                'schema_version' => 1,
                'cacheable' => true,
                'has_owned_candidates' => true,
                'cache_signature' => Free_Library_LMS_Adapter::cache_signature(),
                'item_kinds' => $ready ? [ 91 => 'owned' ] : [],
            ],
        ];
    }
}

require_once dirname( __DIR__ ) . '/free-library/includes/free-library-helpers.php';
require_once dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-items-controller.php';

function lms_cache_reset_adapter_request_state(): void {
    $property = ( new ReflectionClass( Free_Library_LMS_Adapter::class ) )->getProperty( 'gateway_readiness_cache' );
    $property->setValue( null, null );
}

$controller = new Free_Library_REST_Items_Controller();
$request = new WP_REST_Request( [ 'page' => 1, 'per_page' => 10 ] );

$healthy = $controller->get_items( $request );
lms_cache_assert( 1 === $GLOBALS['lms_cache_service_calls'] && 1 === $healthy->headers['X-WP-Total'], 'healthy owned projection seeds an authority-tagged cache entry' );

$GLOBALS['lms_cache_gateway_ready'] = false;
lms_cache_reset_adapter_request_state();
$degraded = $controller->get_items( $request );
lms_cache_assert( 2 === $GLOBALS['lms_cache_service_calls'], 'readiness transition rejects the healthy cache entry before returning it' );
lms_cache_assert( [] === $degraded->data && 0 === $degraded->headers['X-WP-Total'], 'unready authority hides cached owned rows and totals' );

lms_cache_reset_adapter_request_state();
$degraded_cached = $controller->get_items( $request );
lms_cache_assert( 2 === $GLOBALS['lms_cache_service_calls'] && [] === $degraded_cached->data, 'a cache entry remains reusable only while its unready signature is current' );

$GLOBALS['lms_cache_gateway_ready'] = true;
lms_cache_reset_adapter_request_state();
$recovered = $controller->get_items( $request );
lms_cache_assert( 3 === $GLOBALS['lms_cache_service_calls'] && 1 === $recovered->headers['X-WP-Total'], 'authority recovery rejects the stale degraded cache and recomputes visibility' );

$service_error                      = new WP_Error();
$GLOBALS['lms_cache_service_error'] = $service_error;
$cache_before_error                 = $GLOBALS['lms_cache_store'];
$options_before_error               = $GLOBALS['lms_cache_options'];
$error_response                     = $controller->get_items(
	new WP_REST_Request(
		array(
			'page'     => 2,
			'per_page' => 10,
		)
	)
);
lms_cache_assert( $service_error === $error_response, 'the catalogue controller passes the exact service error object through' );
lms_cache_assert( 4 === $GLOBALS['lms_cache_service_calls'], 'a cache miss invokes the item service before forwarding its error' );
lms_cache_assert( $cache_before_error === $GLOBALS['lms_cache_store'], 'a service error does not write a public catalogue cache entry' );
lms_cache_assert( $options_before_error === $GLOBALS['lms_cache_options'], 'a service error does not write catalogue cache options' );

$GLOBALS['lms_cache_write_controls'] = array();

$first_token = free_library_bump_public_cache_version();
lms_cache_assert( is_string( $first_token ) && 1 === preg_match( '/\A[0-9a-f]{32}\z/', $first_token ), 'a successful helper bump returns an opaque 128-bit token' );
lms_cache_assert( $first_token === $GLOBALS['lms_cache_options']['free_library_public_cache_version'] && $first_token === $GLOBALS['lms_cache_store']['free_library_public:last_changed'], 'successful helper bump persists the same token to option and object cache' );

$second_token = free_library_bump_public_cache_version();
lms_cache_assert( is_string( $second_token ) && 1 === preg_match( '/\A[0-9a-f]{32}\z/', $second_token ) && $first_token !== $second_token, 'successful helper bumps issue distinct opaque tokens' );
lms_cache_assert( $second_token === $GLOBALS['lms_cache_options']['free_library_public_cache_version'] && $second_token === $GLOBALS['lms_cache_store']['free_library_public:last_changed'], 'the latest successful helper token is persisted to both cache stores' );

foreach ( array( 'update_option', 'wp_cache_set' ) as $effect ) {
	foreach ( array( false, 1 ) as $acknowledgement ) {
		$GLOBALS['lms_cache_options']['free_library_public_cache_version'] = 'before-token';
		$GLOBALS['lms_cache_store']['free_library_public:last_changed']    = 'before-token';
		$GLOBALS['lms_cache_write_controls']                               = array( $effect => array( 'result' => $acknowledgement ) );

		$result = free_library_bump_public_cache_version();
		lms_cache_assert( false === $result, $effect . ' acknowledgement must be exactly true' );

		$option_value = $GLOBALS['lms_cache_options']['free_library_public_cache_version'];
		$object_value = $GLOBALS['lms_cache_store']['free_library_public:last_changed'];
		lms_cache_assert( is_string( $option_value ) && 1 === preg_match( '/\A[0-9a-f]{32}\z/', $option_value ) && 'before-token' !== $option_value && $object_value === $option_value, 'both cache write attempts retain the issued token after ' . $effect . ' acknowledgement failure' );
	}
}

$GLOBALS['lms_cache_options']['free_library_public_cache_version'] = 'before-token';
$GLOBALS['lms_cache_store']['free_library_public:last_changed']    = 'before-token';
$GLOBALS['lms_cache_write_controls']                               = array(
	'update_option' => array(
		'result'       => false,
		'stored_value' => 'competitor-token',
	),
);

$vetoed = free_library_bump_public_cache_version();
lms_cache_assert( false === $vetoed, 'a false option acknowledgement stays failed when a competitor changed the native option' );
lms_cache_assert( 'competitor-token' === $GLOBALS['lms_cache_options']['free_library_public_cache_version'] && is_string( $GLOBALS['lms_cache_store']['free_library_public:last_changed'] ) && 1 === preg_match( '/\A[0-9a-f]{32}\z/', $GLOBALS['lms_cache_store']['free_library_public:last_changed'] ) && 'competitor-token' !== $GLOBALS['lms_cache_store']['free_library_public:last_changed'], 'a competitor option value cannot acknowledge this bump token' );
$GLOBALS['lms_cache_write_controls'] = array();

$saved_write_controls                = $GLOBALS['lms_cache_write_controls'];
$GLOBALS['lms_cache_write_controls'] = array();
$event_result                        = free_library_invalidate_public_cache();
$event_version                       = $GLOBALS['lms_cache_options']['free_library_public_cache_version'];
lms_cache_assert( null === $event_result, 'the public option event callback discards its bump acknowledgement' );
lms_cache_assert( is_string( $event_version ) && 1 === preg_match( '/\A[0-9a-f]{32}\z/', $event_version ) && $event_version === $GLOBALS['lms_cache_store']['free_library_public:last_changed'], 'the public option event still performs both fixed cache writes' );

$lms_result  = free_library_invalidate_lms_projection_cache( 91, 7, 42 );
$lms_version = $GLOBALS['lms_cache_options']['free_library_public_cache_version'];
lms_cache_assert( null === $lms_result, 'the LMS wrapper discards its bump acknowledgement' );
lms_cache_assert( is_string( $lms_version ) && 1 === preg_match( '/\A[0-9a-f]{32}\z/', $lms_version ) && $lms_version !== $event_version && $lms_version === $GLOBALS['lms_cache_store']['free_library_public:last_changed'], 'the LMS wrapper performs a fresh fixed cache invalidation' );
$GLOBALS['lms_cache_write_controls'] = $saved_write_controls;

echo "LMS public-cache authority regression passed.\n";

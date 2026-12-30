<?php
declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );

class WP_Error {
    private $code;
    private $message;
    private $data;

    public function __construct( $code, $message = '', $data = array() ) {
        $this->code = $code;
        $this->message = $message;
        $this->data = $data;
    }

    public function get_error_code() { return $this->code; }
    public function get_error_data() { return $this->data; }
    public function get_error_message() { return $this->message; }
}

function is_wp_error( $value ) { return $value instanceof WP_Error; }
function __( $message, $domain = null ) { return $message; }

$GLOBALS['setup_preview_logged_in'] = false;
$GLOBALS['setup_preview_user_can'] = false;
$GLOBALS['setup_preview_permission_calls'] = 0;
$GLOBALS['setup_preview_option_reads'] = 0;
$GLOBALS['setup_preview_option_writes'] = 0;
$GLOBALS['setup_preview_routes'] = array();

function is_user_logged_in() {
    $GLOBALS['setup_preview_permission_calls']++;
    return (bool) $GLOBALS['setup_preview_logged_in'];
}

function current_user_can( $capability ) {
    $GLOBALS['setup_preview_permission_calls']++;
    return (bool) $GLOBALS['setup_preview_user_can'];
}

function get_option( ...$args ) {
    $GLOBALS['setup_preview_option_reads']++;
    return false;
}

function update_option( ...$args ) {
    $GLOBALS['setup_preview_option_writes']++;
    return true;
}

class WP_REST_Controller {}

class WP_REST_Server {
    const READABLE = 'GET';
    const CREATABLE = 'POST';
    const EDITABLE = 'PUT,PATCH,POST';
}

class WP_REST_Response {
    public $data;
    public $status;

    public function __construct( $data, $status = 200 ) {
        $this->data = $data;
        $this->status = $status;
    }
}

class Free_Library_REST_API {
    private static $instance;

    public static function instance() {
        return self::$instance ?: ( self::$instance = new self() );
    }

    public function get_namespace() {
        return 'free-library/v1';
    }
}

class Setup_Preview_Test_Request {
    private $payload;
    public $reads = 0;

    public function __construct( $payload ) {
        $this->payload = $payload;
    }

    public function get_json_params() {
        $this->reads++;
        return $this->payload;
    }
}

function register_rest_route( $namespace, $route, $definitions ) {
    $GLOBALS['setup_preview_routes'][] = array( $namespace, $route, $definitions );
}

function setup_preview_assert( $condition, $message ) {
    if ( ! $condition ) {
        fwrite( STDERR, "FAIL: {$message}\n" );
        exit( 1 );
    }
}

function setup_preview_source( $relative_path ) {
    $path = dirname( __DIR__ ) . '/' . $relative_path;
    setup_preview_assert( is_file( $path ), "Expected source path to exist: {$relative_path}" );
    $source = file_get_contents( $path );
    setup_preview_assert( false !== $source, "Expected source path to be readable: {$relative_path}" );
    return $source;
}

$source = setup_preview_source( 'free-library/includes/rest-api/class-free-library-rest-setup-controller.php' );
$bootstrap = setup_preview_source( 'free-library/free-library.php' );

setup_preview_assert( false === strpos( $source, 'get_option(' ), 'The setup transport must not read options directly.' );
setup_preview_assert( false === strpos( $source, 'update_option(' ), 'The setup transport must not write options directly.' );
setup_preview_assert( false === strpos( $source, '$wpdb' ), 'The setup transport must not access the database directly.' );
setup_preview_assert( false === strpos( $source, 'add_action(' ), 'The setup transport must not register hooks.' );
setup_preview_assert( false === strpos( $source, 'register_cap' ), 'The setup transport must not assign capabilities.' );
setup_preview_assert( false === strpos( $source, 'add_role' ), 'The setup transport must not assign roles.' );
setup_preview_assert( false === strpos( $bootstrap, '/setup/presets' ), 'Preset routes must not be registered from bootstrap.' );
setup_preview_assert( false === strpos( $bootstrap, '/setup/exposure-preview' ), 'Preview routes must not be registered from bootstrap.' );

require_once dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-setup-controller.php';

$controller = new Free_Library_REST_Setup_Controller();
$controller->register_routes();
setup_preview_assert( 24 === count( $GLOBALS['setup_preview_routes'] ), 'Setup controller must register all twenty-four setup route families.' );
$route_record = $GLOBALS['setup_preview_routes'][0];
setup_preview_assert( array( 'free-library/v1', '/setup/state' ) === array( $route_record[0], $route_record[1] ), 'Existing setup state route must remain first.' );
setup_preview_assert( 2 === count( $route_record[2] ), 'Existing setup state route must retain its two protected handlers.' );

$handlers = array();
foreach ( $GLOBALS['setup_preview_routes'] as $registration ) {
    foreach ( $registration[2] as $definition ) {
        $handlers[] = array(
            'route' => $registration[1],
            'method' => $definition['methods'],
            'callback' => $definition['callback'][1],
            'permission' => $definition['permission_callback'][1],
        );
    }
}
setup_preview_assert(
	array(
		array( 'route' => '/setup/state', 'method' => 'GET', 'callback' => 'get_state', 'permission' => 'permissions_check' ),
		array( 'route' => '/setup/state', 'method' => 'PUT', 'callback' => 'replace_state', 'permission' => 'permissions_check' ),
		array( 'route' => '/setup/presentation', 'method' => 'GET', 'callback' => 'get_presentation', 'permission' => 'permissions_check' ),
		array( 'route' => '/setup/presentation', 'method' => 'PUT', 'callback' => 'replace_presentation', 'permission' => 'permissions_check' ),
		array( 'route' => '/setup/presets', 'method' => 'GET', 'callback' => 'get_presets', 'permission' => 'permissions_check' ),
        array( 'route' => '/setup/exposure-preview', 'method' => 'POST', 'callback' => 'preview_exposure', 'permission' => 'permissions_check' ),
        array( 'route' => '/setup/catalogue-page-candidates', 'method' => 'GET', 'callback' => 'get_catalogue_page_candidates', 'permission' => 'permissions_check' ),
        array( 'route' => '/setup/role-capability-candidates', 'method' => 'GET', 'callback' => 'get_role_capability_candidates', 'permission' => 'permissions_check' ),
        array( 'route' => '/setup/adoption', 'method' => 'GET', 'callback' => 'get_adoption_status', 'permission' => 'permissions_check' ),
        array( 'route' => '/setup/adoption/preview', 'method' => 'POST', 'callback' => 'preview_adoption', 'permission' => 'permissions_check' ),
        array( 'route' => '/setup/adoption/confirm', 'method' => 'POST', 'callback' => 'confirm_adoption', 'permission' => 'permissions_check' ),
        array( 'route' => '/setup/adoption/apply-visibility', 'method' => 'POST', 'callback' => 'apply_adoption_visibility', 'permission' => 'permissions_check' ),
        array( 'route' => '/setup/adoption/rollback-visibility', 'method' => 'POST', 'callback' => 'rollback_adoption_visibility', 'permission' => 'permissions_check' ),
        array( 'route' => '/setup/adoption/prepare-catalogue-page', 'method' => 'POST', 'callback' => 'prepare_adoption_catalogue_page', 'permission' => 'permissions_check' ),
        array( 'route' => '/setup/adoption/prepare-role-capabilities', 'method' => 'POST', 'callback' => 'prepare_adoption_role_capabilities', 'permission' => 'permissions_check' ),
        array( 'route' => '/setup/adoption/apply-role-capabilities', 'method' => 'POST', 'callback' => 'apply_adoption_role_capabilities', 'permission' => 'permissions_check' ),
        array( 'route' => '/setup/adoption/rollback-role-capabilities', 'method' => 'POST', 'callback' => 'rollback_adoption_role_capabilities', 'permission' => 'permissions_check' ),
        array( 'route' => '/setup/adoption/apply-catalogue-page', 'method' => 'POST', 'callback' => 'apply_adoption_catalogue_page', 'permission' => 'permissions_check' ),
        array( 'route' => '/setup/adoption/rollback-catalogue-page', 'method' => 'POST', 'callback' => 'rollback_adoption_catalogue_page', 'permission' => 'permissions_check' ),
        array( 'route' => '/setup/adoption/archive-drifted', 'method' => 'POST', 'callback' => 'archive_drifted_adoption', 'permission' => 'permissions_check' ),
        array( 'route' => '/setup/adoption/finalize', 'method' => 'POST', 'callback' => 'finalize_adoption', 'permission' => 'permissions_check' ),
        array( 'route' => '/setup/adoption/abandon', 'method' => 'POST', 'callback' => 'abandon_adoption', 'permission' => 'permissions_check' ),
        array( 'route' => '/setup/adoption/resume-visibility', 'method' => 'POST', 'callback' => 'resume_adoption_visibility', 'permission' => 'permissions_check' ),
        array( 'route' => '/setup/adoption/resume-catalogue-page', 'method' => 'POST', 'callback' => 'resume_adoption_catalogue_page', 'permission' => 'permissions_check' ),
        array( 'route' => '/setup/adoption/resume-role-capabilities', 'method' => 'POST', 'callback' => 'resume_adoption_role_capabilities', 'permission' => 'permissions_check' ),
        array( 'route' => '/setup/run', 'method' => 'GET', 'callback' => 'get_run', 'permission' => 'permissions_check' ),
        array( 'route' => '/setup/run', 'method' => 'POST', 'callback' => 'run_setup', 'permission' => 'permissions_check' ),
    ) === $handlers,
    'Setup route order, methods, callbacks, and permission callbacks must remain exact.'
);

$permission_method = substr( $source, strpos( $source, 'public function permissions_check' ) );
setup_preview_assert( false !== strpos( $permission_method, "current_user_can( 'manage_options' )" ), 'Setup permission must retain manage_options.' );
$preview_method = substr( $source, strpos( $source, 'public function preview_exposure' ) );
setup_preview_assert( strpos( $preview_method, '$permission = $this->permissions_check();' ) < strpos( $preview_method, 'get_json_params()' ), 'Preview permission must precede request-body access.' );
$presets_method = substr( $source, strpos( $source, 'public function get_presets' ) );
setup_preview_assert( strpos( $presets_method, '$permission = $this->permissions_check();' ) < strpos( $presets_method, 'Free_Library_Preset_Contract::get_schema' ), 'Preset permission must precede contract access.' );

$GLOBALS['setup_preview_logged_in'] = false;
$GLOBALS['setup_preview_user_can'] = true;
$unauthenticated_presets = $controller->get_presets();
setup_preview_assert( is_wp_error( $unauthenticated_presets ) && 401 === $unauthenticated_presets->get_error_data()['status'], 'Unauthenticated preset access must fail with 401 before contract access.' );

$unauthenticated_request = new Setup_Preview_Test_Request( array( 'preset_id' => 'personal_vault', 'exposure_choices' => array() ) );
$unauthenticated_preview = $controller->preview_exposure( $unauthenticated_request );
setup_preview_assert( is_wp_error( $unauthenticated_preview ) && 401 === $unauthenticated_preview->get_error_data()['status'], 'Unauthenticated preview access must fail with 401.' );
setup_preview_assert( 0 === $unauthenticated_request->reads, 'Unauthenticated preview must not read the request body.' );

$GLOBALS['setup_preview_logged_in'] = true;
$GLOBALS['setup_preview_user_can'] = false;
$forbidden_presets = $controller->get_presets();
setup_preview_assert( is_wp_error( $forbidden_presets ) && 403 === $forbidden_presets->get_error_data()['status'], 'Unauthorized preset access must fail with 403 before contract access.' );

$forbidden_request = new Setup_Preview_Test_Request( array( 'preset_id' => 'personal_vault', 'exposure_choices' => array(), 'secret' => 'redact-me' ) );
$forbidden_preview = $controller->preview_exposure( $forbidden_request );
setup_preview_assert( is_wp_error( $forbidden_preview ) && 403 === $forbidden_preview->get_error_data()['status'], 'Unauthorized preview access must fail with 403.' );
setup_preview_assert( 0 === $forbidden_request->reads, 'Unauthorized preview must not read the request body.' );
setup_preview_assert( 0 === $GLOBALS['setup_preview_option_reads'] && 0 === $GLOBALS['setup_preview_option_writes'], 'Permission failures must not touch options.' );

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-capability-contract.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-preset-contract.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-exposure-preview.php';

$GLOBALS['setup_preview_user_can'] = true;
$authorized_presets = $controller->get_presets();
setup_preview_assert( $authorized_presets instanceof WP_REST_Response && 200 === $authorized_presets->status, 'Authorized preset GET must return HTTP 200.' );
setup_preview_assert( Free_Library_Preset_Contract::get_schema() === $authorized_presets->data, 'Authorized preset GET must return the exact pure contract schema.' );

$fixed_request = new Setup_Preview_Test_Request( array( 'preset_id' => 'personal_vault', 'exposure_choices' => array() ) );
$fixed_preview = $controller->preview_exposure( $fixed_request );
setup_preview_assert( $fixed_preview instanceof WP_REST_Response && 200 === $fixed_preview->status && true === $fixed_preview->data['preview_ready'], 'Fixed preset preview must return a ready HTTP 200 envelope.' );
setup_preview_assert( 1 === $fixed_request->reads, 'POST preview must read JSON params exactly once.' );

$family_request = new Setup_Preview_Test_Request( array( 'preset_id' => 'family_library', 'exposure_choices' => array() ) );
$family_preview = $controller->preview_exposure( $family_request );
setup_preview_assert( $family_preview instanceof WP_REST_Response && 200 === $family_preview->status && array( 'kind' => 'explicit_default', 'catalogue_visibility' => 'members_only', 'access_visibility' => 'members_only' ) === $family_preview->data['exposure_target'], 'Family Library preview fixes members-only exposure without choices.' );

$choice_request = new Setup_Preview_Test_Request( array(
    'preset_id' => 'private_circle',
    'exposure_choices' => array( 'catalogue_visibility' => 'public', 'access_visibility' => 'members_only' ),
) );
$choice_preview = $controller->preview_exposure( $choice_request );
setup_preview_assert( $choice_preview instanceof WP_REST_Response && 200 === $choice_preview->status, 'Choice-required preview must return HTTP 200 for explicit choices.' );
setup_preview_assert( 1 === $choice_request->reads, 'Choice preview must read JSON params exactly once.' );

$iarf_request = new Setup_Preview_Test_Request( array( 'preset_id' => 'iarf_organization', 'exposure_choices' => array() ) );
$iarf_preview = $controller->preview_exposure( $iarf_request );
setup_preview_assert( 200 === $iarf_preview->status && array( 'kind' => 'preserve_current', 'catalogue_visibility' => null, 'access_visibility' => null ) === $iarf_preview->data['exposure_target'], 'Organisational preview must preserve current exposure.' );

$reordered_request = new Setup_Preview_Test_Request( array( 'exposure_choices' => array(), 'preset_id' => 'personal_vault' ) );
$reordered_preview = $controller->preview_exposure( $reordered_request );
setup_preview_assert( 200 === $reordered_preview->status && true === $reordered_preview->data['preview_ready'], 'Reordered JSON properties must remain valid associative input.' );
setup_preview_assert( 'personal_vault' === $reordered_preview->data['preset_id'], 'Reordered JSON properties must still return only the known preset identifier.' );
setup_preview_assert( 1 === $reordered_request->reads, 'Reordered preview must read JSON params exactly once after permission.' );

$secret_request = new Setup_Preview_Test_Request( array( 'preset_id' => 'personal_vault', 'exposure_choices' => array(), 'secret' => 'redact-me' ) );
$secret_preview = $controller->preview_exposure( $secret_request );
setup_preview_assert( 400 === $secret_preview->status && false === $secret_preview->data['preview_ready'], 'Secret-shaped preview must fail closed with HTTP 400.' );
setup_preview_assert( null === $secret_preview->data['preset_id'] && array() === $secret_preview->data['cards'], 'Secret-shaped preview must not echo input or fabricate cards.' );

setup_preview_assert( 0 === $GLOBALS['setup_preview_option_reads'] && 0 === $GLOBALS['setup_preview_option_writes'], 'Authorized preset and preview requests must not read or write options.' );

fwrite( STDOUT, "PASS: setup preview REST contract\n" );

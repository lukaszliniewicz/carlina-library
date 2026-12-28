<?php
declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );
define( 'FREE_LIBRARY_VERSION', 'setup-state-contract-test' );
define( 'ARRAY_A', 'ARRAY_A' );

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
    public function get_error_message() { return $this->message; }
    public function get_error_data() { return $this->data; }
}

function is_wp_error( $value ) { return $value instanceof WP_Error; }
function __( $message, $domain = null ) { return $message; }
function sanitize_text_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function sanitize_title( $value ) { return trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( (string) $value ) ), '-' ); }
function maybe_serialize( $value ) { return is_array( $value ) ? serialize( $value ) : $value; }
function maybe_unserialize( $value ) {
    $result = @unserialize( (string) $value );
    return false === $result && 'b:0;' !== $value ? $value : $result;
}
function wp_json_encode( $value ) { return json_encode( $value ); }
function get_option( $name, $default = false ) {
    $GLOBALS['setup_state_option_reads']++;
    if ( 'free_library_installation_context' !== $name ) {
        return $default;
    }
    global $wpdb;
    return null === $wpdb->row ? $default : maybe_unserialize( $wpdb->row );
}

function wp_cache_delete( $key, $group = '' ) {
    $GLOBALS['setup_state_cache_deletes'][] = array( $key, $group );
    return true;
}

function current_user_can( $capability ) {
    return (bool) ( $GLOBALS['setup_state_user_can'] ?? false );
}

function is_user_logged_in() {
    return (bool) ( $GLOBALS['setup_state_logged_in'] ?? false );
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
    public function __construct( $data, $status = 200 ) { $this->data = $data; $this->status = $status; }
}
class Free_Library_REST_API {
    private static $instance;
    public static function instance() { return self::$instance ?: ( self::$instance = new self() ); }
    public function get_namespace() { return 'free-library/v1'; }
}
class Setup_State_Test_Request {
    public $reads = 0;
    private $payload;
    public function __construct( $payload ) { $this->payload = $payload; }
    public function get_json_params() { $this->reads++; return $this->payload; }
}
function register_rest_route( $namespace, $route, $definitions ) {
    $GLOBALS['setup_state_routes'][] = array( $namespace, $route, $definitions );
}

class Setup_State_Test_WPDB {
    public $options = 'wp_options';
    public $prefix = 'wp_';
    public $last_error = '';
    public $row = null;
    public $reads = 0;
    public $writes = 0;
    public $query_mode = 'normal';
    public $last_mutation_query = '';

    public function prepare( $query, ...$args ) { return array( 'query' => $query, 'args' => $args ); }

    public function get_row( $prepared, $output = null ) {
        $this->reads++;
        if ( ARRAY_A !== $output || ! is_array( $prepared ) || false === strpos( $prepared['query'], 'SELECT option_value' ) ) {
            $this->last_error = 'unexpected select';
            return null;
        }
        if ( 'read_error' === $this->query_mode || ( 'false_apply_then_read_error' === $this->query_mode && $this->writes > 0 ) ) {
            $this->last_error = 'database read failed';
            return null;
        }
        return null === $this->row ? null : array( 'option_value' => $this->row );
    }

    public function query( $prepared ) {
        $this->writes++;
        $this->last_error = '';
        if ( ! is_array( $prepared ) ) {
            $this->last_error = 'unexpected query';
            return false;
        }
        $this->last_mutation_query = $prepared['query'];
        if ( false !== strpos( $prepared['query'], 'UPDATE' ) ) {
            if ( 'db_error' === $this->query_mode ) {
                $this->last_error = 'database failed';
                return false;
            }
            $replacement = $prepared['args'][0];
            $expected = $prepared['args'][2];
            if ( 'race' === $this->query_mode ) {
                $this->row = serialize( array(
                    'schema_version' => 1,
                    'revision' => 99,
                    'setup_status' => 'unconfigured',
                    'compatibility_profile' => 'neutral',
                    'identity' => array( 'kind' => null, 'name' => '', 'slug' => '' ),
                ) );
                return 0;
            }
            if ( null === $this->row || $this->row !== $expected ) {
                return 0;
            }
            $this->row = $replacement;
            if ( 'zero_nonexact' === $this->query_mode ) {
                $nonexact = unserialize( $replacement );
                $nonexact['revision'] = (string) $nonexact['revision'];
                $this->row = serialize( $nonexact );
                return 0;
            }
            if ( in_array( $this->query_mode, array( 'zero_and_apply', 'false_and_apply', 'false_apply_then_read_error' ), true ) ) {
                if ( in_array( $this->query_mode, array( 'false_and_apply', 'false_apply_then_read_error' ), true ) ) {
                    $this->last_error = 'ambiguous database result';
                    return false;
                }
                return 0;
            }
            return 1;
        }
        if ( false !== strpos( $prepared['query'], 'INSERT' ) ) {
            $replacement = $prepared['args'][1];
            if ( 'db_error' === $this->query_mode ) {
                $this->last_error = 'database failed';
                return false;
            }
            if ( null !== $this->row ) {
                return false;
            }
            if ( 'insert_conflict' === $this->query_mode ) {
                $this->row = serialize( array(
                    'schema_version' => 1,
                    'revision' => 1,
                    'setup_status' => 'unconfigured',
                    'compatibility_profile' => 'neutral',
                    'identity' => array( 'kind' => null, 'name' => '', 'slug' => '' ),
                ) );
                return false;
            }
            $this->row = $replacement;
            if ( 'insert_race' === $this->query_mode ) {
                return false;
            }
            return 1;
        }
        $this->last_error = 'unexpected mutation';
        return false;
    }
}

global $wpdb;
$wpdb = new Setup_State_Test_WPDB();
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-setup-state.php';
require_once dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-setup-controller.php';

function setup_state_assert( $condition, $message ) {
    if ( ! $condition ) {
        fwrite( STDERR, "FAIL: {$message}\n" );
        exit( 1 );
    }
}

function setup_state_reset( $row = null ) {
    global $wpdb;
    $wpdb->row = $row;
    $wpdb->reads = 0;
    $wpdb->writes = 0;
    $wpdb->last_error = '';
    $wpdb->query_mode = 'normal';
    $wpdb->last_mutation_query = '';
    $GLOBALS['setup_state_cache_deletes'] = array();
    $GLOBALS['setup_state_option_reads'] = 0;
}

function setup_state_command( $expected_revision, $installation ) {
    return array(
        'command' => 'installation_context.replace',
        'command_version' => 1,
        'expected_revision' => $expected_revision,
        'installation' => $installation,
    );
}

function setup_state_installation( $status = 'configured', $profile = 'neutral', $kind = 'personal', $name = 'Private Library', $slug = 'private-library' ) {
    return array(
        'setup_status' => $status,
        'compatibility_profile' => $profile,
        'identity' => 'unconfigured' === $status
            ? array( 'kind' => null, 'name' => '', 'slug' => '' )
            : array( 'kind' => $kind, 'name' => $name, 'slug' => $slug ),
    );
}

$missing = Free_Library_Setup_State::read();
setup_state_assert( ! is_wp_error( $missing ), 'Missing state must be readable.' );
setup_state_assert( 'legacy' === $missing['configuration_source'] && 0 === $missing['revision'], 'Missing state must be legacy revision zero.' );
setup_state_assert( 'legacy' === $missing['installation']['setup_status'], 'Missing state must not infer setup status.' );
setup_state_assert( 1 === $wpdb->reads, 'A state read must use one direct option read.' );

setup_state_reset( '' );
$empty = Free_Library_Setup_State::read();
setup_state_assert( 'legacy' === $empty['configuration_source'] && 0 === $empty['revision'], 'An existing empty option row must remain malformed legacy state.' );
$empty_replaced = Free_Library_Setup_State::replace( setup_state_command( 0, setup_state_installation() ) );
setup_state_assert( ! is_wp_error( $empty_replaced ) && 1 === $empty_replaced['revision'] && false !== strpos( $wpdb->last_mutation_query, 'UPDATE' ), 'An explicit command must replace an existing empty option row through CAS rather than a duplicate insert.' );

setup_state_reset( serialize( array( 'schema_version' => 2 ) ) );
$malformed = Free_Library_Setup_State::read();
setup_state_assert( 'legacy' === $malformed['configuration_source'], 'Wrong-schema state must remain legacy.' );

setup_state_reset( serialize( array(
    'schema_version' => 1,
    'setup_status' => 'configured',
    'compatibility_profile' => 'neutral',
    'identity' => array( 'kind' => 'personal', 'name' => 'Old Library', 'slug' => 'old-library' ),
) ) );
$old = Free_Library_Setup_State::read();
setup_state_assert( 'explicit' === $old['configuration_source'] && 0 === $old['revision'], 'Old explicit state without a revision must read at revision zero.' );

$overflow_revision = (string) PHP_INT_MAX . '0';
setup_state_reset( serialize( array(
    'schema_version' => 1,
    'revision' => $overflow_revision,
    'setup_status' => 'configured',
    'compatibility_profile' => 'neutral',
    'identity' => array( 'kind' => 'personal', 'name' => 'Overflow', 'slug' => 'overflow' ),
) ) );
$overflow = Free_Library_Setup_State::read();
setup_state_assert( 'legacy' === $overflow['configuration_source'] && 0 === $overflow['revision'], 'An overflowing persisted revision must remain malformed legacy state.' );
$overflow_replaced = Free_Library_Setup_State::replace( setup_state_command( 0, setup_state_installation() ) );
setup_state_assert( ! is_wp_error( $overflow_replaced ) && 1 === $overflow_replaced['revision'], 'An administrator must be able to replace an overflowing legacy revision through exact CAS.' );

setup_state_reset();
$invalid = Free_Library_Setup_State::replace( array( 'command' => 'installation_context.replace', 'command_version' => 1, 'expected_revision' => 0, 'installation' => setup_state_installation(), 'extra' => true ) );
setup_state_assert( is_wp_error( $invalid ) && 0 === $wpdb->writes, 'Extra command fields must fail before SQL.' );
$invalid_installations = array(
    setup_state_installation( 'legacy' ),
    setup_state_installation( 'configured', 'legacy' ),
    setup_state_installation( 'configured', 'neutral', 'reader' ),
    setup_state_installation( 'configured', 'neutral', 'personal', '<b></b>' ),
    array(
        'setup_status' => 'unconfigured',
        'compatibility_profile' => 'neutral',
        'identity' => array( 'kind' => 'personal', 'name' => '', 'slug' => '' ),
    ),
);
foreach ( $invalid_installations as $invalid_installation ) {
    $invalid = Free_Library_Setup_State::replace( setup_state_command( 0, $invalid_installation ) );
    setup_state_assert( is_wp_error( $invalid ) && 0 === $wpdb->writes, 'Invalid installation states must fail before SQL.' );
}

$configured = setup_state_installation();
$created = Free_Library_Setup_State::replace( setup_state_command( 0, $configured ) );
setup_state_assert( ! is_wp_error( $created ) && 1 === $created['revision'] && 'explicit' === $created['configuration_source'], 'An explicit replacement must create revision one.' );
setup_state_assert( 3 === count( $GLOBALS['setup_state_cache_deletes'] ), 'A successful mutation must invalidate all three option caches.' );
setup_state_assert( false !== strpos( $wpdb->last_mutation_query, 'autoload' ), 'A new setup option must persist an explicit non-autoload value.' );

$writes_before_noop = $wpdb->writes;
$cache_before_noop = count( $GLOBALS['setup_state_cache_deletes'] );
$noop = Free_Library_Setup_State::replace( setup_state_command( 1, $configured ) );
setup_state_assert( ! is_wp_error( $noop ) && 1 === $noop['revision'], 'An identical current replacement must succeed idempotently.' );
setup_state_assert( $writes_before_noop === $wpdb->writes && $cache_before_noop === count( $GLOBALS['setup_state_cache_deletes'] ), 'An identical replacement must not write or invalidate caches.' );

$changed = Free_Library_Setup_State::replace( setup_state_command( 1, setup_state_installation( 'configured', 'iarf', 'organization', 'IARF', 'iarf' ) ) );
setup_state_assert( ! is_wp_error( $changed ) && 2 === $changed['revision'] && 'iarf' === $changed['installation']['compatibility_profile'], 'A changed replacement must increment revision.' );
setup_state_assert( false !== strpos( $wpdb->last_mutation_query, "autoload = 'no'" ) && false !== strpos( $wpdb->last_mutation_query, 'BINARY option_value = BINARY %s' ), 'Existing-row CAS must be byte-exact and keep the owned option non-autoloaded.' );
$stale = Free_Library_Setup_State::replace( setup_state_command( 1, $configured ) );
setup_state_assert( is_wp_error( $stale ) && 409 === $stale->get_error_data()['status'] && 2 === $wpdb->writes, 'A stale replacement must conflict without another write.' );

setup_state_reset( $wpdb->row );
$wpdb->query_mode = 'race';
$race = Free_Library_Setup_State::replace( setup_state_command( 2, $configured ) );
setup_state_assert( is_wp_error( $race ) && 409 === $race->get_error_data()['status'], 'A CAS race must fail as a conflict.' );

setup_state_reset( serialize( array(
    'schema_version' => 1,
    'revision' => 1,
    'setup_status' => 'configured',
    'compatibility_profile' => 'neutral',
    'identity' => array( 'kind' => 'personal', 'name' => 'Private Library', 'slug' => 'private-library' ),
) ) );
$wpdb->query_mode = 'zero_and_apply';
$zero_readback = Free_Library_Setup_State::replace( setup_state_command( 1, setup_state_installation( 'configured', 'iarf', 'organization', 'IARF', 'iarf' ) ) );
setup_state_assert( ! is_wp_error( $zero_readback ) && 2 === $zero_readback['revision'], 'An ambiguous zero-row update with exact readback must succeed.' );

setup_state_reset( $wpdb->row );
$wpdb->query_mode = 'false_and_apply';
$false_readback = Free_Library_Setup_State::replace( setup_state_command( 2, $configured ) );
setup_state_assert( ! is_wp_error( $false_readback ) && 3 === $false_readback['revision'], 'An ambiguous false update with exact readback must succeed.' );

setup_state_reset( serialize( array(
    'schema_version' => 1,
    'revision' => 1,
    'setup_status' => 'configured',
    'compatibility_profile' => 'neutral',
    'identity' => array( 'kind' => 'personal', 'name' => 'Private Library', 'slug' => 'private-library' ),
) ) );
$wpdb->query_mode = 'false_apply_then_read_error';
$ambiguous_failure = Free_Library_Setup_State::replace( setup_state_command( 1, setup_state_installation( 'configured', 'iarf', 'organization', 'IARF', 'iarf' ) ) );
setup_state_assert( is_wp_error( $ambiguous_failure ) && 'free_library_setup_unavailable' === $ambiguous_failure->get_error_code(), 'An applied mutation with unverifiable readback must fail closed.' );
setup_state_assert( 3 === count( $GLOBALS['setup_state_cache_deletes'] ), 'An ambiguous mutation must still invalidate all option caches.' );

setup_state_reset( serialize( array(
    'schema_version' => 1,
    'revision' => 1,
    'setup_status' => 'configured',
    'compatibility_profile' => 'neutral',
    'identity' => array( 'kind' => 'personal', 'name' => 'Private Library', 'slug' => 'private-library' ),
) ) );
$wpdb->query_mode = 'zero_nonexact';
$nonexact_readback = Free_Library_Setup_State::replace( setup_state_command( 1, setup_state_installation( 'configured', 'iarf', 'organization', 'IARF', 'iarf' ) ) );
setup_state_assert( is_wp_error( $nonexact_readback ) && 'free_library_setup_revision_conflict' === $nonexact_readback->get_error_code(), 'A type-coerced readback must not be accepted as the exact requested state.' );

setup_state_reset();
$wpdb->query_mode = 'insert_race';
$insert_race = Free_Library_Setup_State::replace( setup_state_command( 0, $configured ) );
setup_state_assert( ! is_wp_error( $insert_race ) && 1 === $insert_race['revision'], 'An insert race proving the exact requested state must succeed.' );

setup_state_reset();
$wpdb->query_mode = 'insert_conflict';
$insert_conflict = Free_Library_Setup_State::replace( setup_state_command( 0, $configured ) );
setup_state_assert( is_wp_error( $insert_conflict ) && 'free_library_setup_revision_conflict' === $insert_conflict->get_error_code(), 'An insert race with different state must conflict.' );

setup_state_reset();
$wpdb->query_mode = 'db_error';
$db_error = Free_Library_Setup_State::replace( setup_state_command( 0, $configured ) );
setup_state_assert( is_wp_error( $db_error ) && 'free_library_setup_unavailable' === $db_error->get_error_code(), 'Database errors must fail closed with a generic code.' );
setup_state_assert( false === strpos( $db_error->get_error_message(), 'database' ) && false === strpos( wp_json_encode( $db_error->get_error_data() ), 'Private' ), 'Database errors must not leak raw errors or identity.' );

setup_state_reset();
$wpdb->query_mode = 'read_error';
$read_error = Free_Library_Setup_State::read();
setup_state_assert( is_wp_error( $read_error ) && 'free_library_setup_unavailable' === $read_error->get_error_code(), 'Database read errors must fail closed.' );

$GLOBALS['setup_state_logged_in'] = false;
$GLOBALS['setup_state_user_can'] = false;
setup_state_reset();
$controller = new Free_Library_REST_Setup_Controller();
$unauthenticated = $controller->get_state();
setup_state_assert( is_wp_error( $unauthenticated ) && 401 === $unauthenticated->get_error_data()['status'] && 0 === $wpdb->reads, 'Unauthenticated requests must be rejected before state reads.' );
$GLOBALS['setup_state_logged_in'] = true;
$forbidden = $controller->get_state();
setup_state_assert( is_wp_error( $forbidden ) && 403 === $forbidden->get_error_data()['status'] && 0 === $wpdb->reads, 'Authenticated incapable requests must be rejected before state reads.' );
$denied_request = new Setup_State_Test_Request( setup_state_command( 0, $configured ) );
$forbidden_write = $controller->replace_state( $denied_request );
setup_state_assert( is_wp_error( $forbidden_write ) && 403 === $forbidden_write->get_error_data()['status'] && 0 === $denied_request->reads && 0 === $wpdb->reads && 0 === $wpdb->writes, 'Incapable PUT requests must be rejected before payload, state, or database access.' );
$GLOBALS['setup_state_user_can'] = true;
setup_state_reset();
$allowed_request = new Setup_State_Test_Request( setup_state_command( 0, $configured ) );
$allowed_write = $controller->replace_state( $allowed_request );
setup_state_assert( $allowed_write instanceof WP_REST_Response && 200 === $allowed_write->status && 1 === $allowed_write->data['revision'], 'An authorized PUT must return the protected revisioned envelope.' );
setup_state_assert( 1 === $allowed_request->reads && 1 === $wpdb->writes, 'An authorized PUT must consume only its JSON body and one mutation.' );
$GLOBALS['setup_state_routes'] = array();
$controller->register_routes();
$registered_setup_route_contract = array();
foreach ( $GLOBALS['setup_state_routes'] as $registered_setup_route ) {
    $registered_setup_route_contract[ $registered_setup_route[1] ] = array_map(
        static function ( $definition ) {
            return $definition['methods'];
        },
        $registered_setup_route[2]
    );
}
$expected_setup_route_contract = array(
    '/setup/state' => array( 'GET', 'PUT' ),
    '/setup/presentation' => array( 'GET', 'PUT' ),
    '/setup/presets' => array( 'GET' ),
    '/setup/exposure-preview' => array( 'POST' ),
    '/setup/catalogue-page-candidates' => array( 'GET' ),
    '/setup/role-capability-candidates' => array( 'GET' ),
    '/setup/adoption' => array( 'GET' ),
    '/setup/adoption/preview' => array( 'POST' ),
    '/setup/adoption/confirm' => array( 'POST' ),
    '/setup/adoption/apply-visibility' => array( 'POST' ),
    '/setup/adoption/rollback-visibility' => array( 'POST' ),
    '/setup/adoption/prepare-catalogue-page' => array( 'POST' ),
    '/setup/adoption/prepare-role-capabilities' => array( 'POST' ),
    '/setup/adoption/apply-role-capabilities' => array( 'POST' ),
    '/setup/adoption/rollback-role-capabilities' => array( 'POST' ),
    '/setup/adoption/apply-catalogue-page' => array( 'POST' ),
    '/setup/adoption/rollback-catalogue-page' => array( 'POST' ),
    '/setup/adoption/archive-drifted' => array( 'POST' ),
    '/setup/adoption/finalize' => array( 'POST' ),
    '/setup/adoption/abandon' => array( 'POST' ),
    '/setup/adoption/resume-visibility' => array( 'POST' ),
    '/setup/adoption/resume-catalogue-page' => array( 'POST' ),
    '/setup/adoption/resume-role-capabilities' => array( 'POST' ),
    '/setup/run' => array( 'GET', 'POST' ),
);
setup_state_assert( $expected_setup_route_contract === $registered_setup_route_contract, 'Setup must register the exact protected state, presentation, preset, preview, candidate, adoption, staged-action, finalization, drift-recovery, and resume route contract.' );

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-installation-context.php';
$legacy_parity_fixtures = array(
    array(
        'schema_version' => 1,
        'setup_status' => 'unconfigured',
        'compatibility_profile' => 'neutral',
        'identity' => array( 'kind' => 'organization', 'name' => 'Ignored', 'slug' => 'ignored' ),
        'old_reader_field' => 'ignored',
    ),
    array(
        'schema_version' => 1,
        'setup_status' => 'configured',
        'compatibility_profile' => 'iarf',
        'identity' => array( 'kind' => 'organization', 'name' => ' <b>IARF</b> ', 'slug' => 'IARF Network' ),
        'old_reader_field' => 'ignored',
    ),
    array(
        'schema_version' => 1,
        'setup_status' => 'configured',
        'compatibility_profile' => 'neutral',
        'identity' => array( 'kind' => 'unknown', 'name' => 'Incomplete', 'slug' => 'incomplete' ),
    ),
    array(
        'schema_version' => 1,
        'setup_status' => 'configured',
        'compatibility_profile' => 'neutral',
        'identity' => array( 'kind' => 'personal', 'name' => array(), 'slug' => array() ),
    ),
    array(
        'schema_version' => 1,
        'setup_status' => 'unconfigured',
        'compatibility_profile' => 'unknown',
        'identity' => 'ignored',
    ),
);
foreach ( $legacy_parity_fixtures as $fixture ) {
    setup_state_reset( serialize( $fixture ) );
    $protected = Free_Library_Setup_State::read();
    $legacy_context = Free_Library_Installation_Context::get_current();
    setup_state_assert(
        $protected['installation'] === array(
            'setup_status' => $legacy_context['setup_status'],
            'compatibility_profile' => $legacy_context['compatibility_profile'],
            'identity' => $legacy_context['identity'],
        ),
        'Protected reads must preserve the established installation-context normalization for schema-v1 rows.'
    );
}

setup_state_reset( serialize( array(
    'schema_version' => 1,
    'revision' => 7,
    'setup_status' => 'configured',
    'compatibility_profile' => 'neutral',
    'identity' => array( 'kind' => 'personal', 'name' => 'Private Library', 'slug' => 'private-library' ),
) ) );
$public_runtime = Free_Library_Installation_Context::get_public_runtime();
setup_state_assert( 1 === $GLOBALS['setup_state_option_reads'] && 0 === $wpdb->reads && 0 === $wpdb->writes, 'Public runtime must retain its one-option-read and zero-write contract.' );
setup_state_assert( ! array_key_exists( 'identity', $public_runtime ) && ! array_key_exists( 'revision', $public_runtime ), 'Public runtime must exclude protected identity and revision state.' );
setup_state_assert( 'configured' === $public_runtime['setup_status'] && 'neutral' === $public_runtime['compatibility_profile'], 'Public runtime must preserve the established non-sensitive context projection.' );

fwrite( STDOUT, "Setup state contract test passed.\n" );

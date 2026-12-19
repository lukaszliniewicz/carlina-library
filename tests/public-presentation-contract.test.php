<?php
declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );
define( 'FREE_LIBRARY_VERSION', 'public-presentation-contract-test' );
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
function maybe_serialize( $value ) { return is_array( $value ) ? serialize( $value ) : $value; }
function maybe_unserialize( $value ) {
    $result = @unserialize( (string) $value );
    return false === $result && 'b:0;' !== $value ? $value : $result;
}
function get_option( $name, $default = false ) {
    $GLOBALS['public_presentation_get_option_reads']++;
    return $default;
}
function current_user_can( $capability ) { return (bool) ( $GLOBALS['public_presentation_user_can'] ?? false ); }
function is_user_logged_in() { return (bool) ( $GLOBALS['public_presentation_logged_in'] ?? false ); }
function wp_cache_delete( $key, $group = '' ) {
    $GLOBALS['public_presentation_cache_deletes'][] = array( $key, $group );
    return true;
}
function free_library_bump_public_cache_version() {
    $GLOBALS['public_presentation_cache_bumps']++;
    return 'cache-' . $GLOBALS['public_presentation_cache_bumps'];
}
function do_action( $hook, ...$args ) {
    $GLOBALS['public_presentation_actions'][] = array( $hook, $args );
}

class WP_REST_Controller {}
class WP_REST_Server {
    const READABLE = 'GET';
    const CREATABLE = 'POST';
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
class Public_Presentation_Test_Request {
    private $payload;
    public function __construct( $payload ) { $this->payload = $payload; }
    public function get_json_params() { return $this->payload; }
}
class Public_Presentation_Wakeup_Probe {
    public function __wakeup() {
        $GLOBALS['public_presentation_wakeup_triggered'] = true;
    }
}
function register_rest_route( $namespace, $route, $definitions ) {
    $GLOBALS['public_presentation_routes'][] = array( $namespace, $route, $definitions );
}

class Public_Presentation_Test_WPDB {
    public $options = 'wp_options';
    public $prefix = 'wp_';
    public $last_error = '';
    public $row = null;
    public $reads = 0;
    public $writes = 0;
    public $query_mode = 'normal';
    public $last_mutation_query = '';
    public $last_mutation_args = array();

    public function prepare( $query, ...$args ) { return array( 'query' => $query, 'args' => $args ); }

    public function get_row( $prepared, $output = null ) {
        $this->reads++;
        if ( ARRAY_A !== $output || ! is_array( $prepared ) || false === strpos( $prepared['query'], 'SELECT option_value' ) ) {
            $this->last_error = 'unexpected select';
            return null;
        }
        if ( 'read_error' === $this->query_mode ) {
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
        $this->last_mutation_args = $prepared['args'];
        if ( false !== strpos( $prepared['query'], 'UPDATE' ) ) {
            $replacement = $prepared['args'][0];
            $expected = $prepared['args'][2];
            if ( 'db_error' === $this->query_mode ) {
                $this->last_error = 'database failed';
                return false;
            }
            if ( 'race' === $this->query_mode ) {
                $this->row = serialize( array(
                    'schema_version' => 1,
                    'revision' => 99,
                    'catalogue_name' => 'Other',
                    'catalogue_summary' => 'Other summary',
                ) );
                return 0;
            }
            if ( null === $this->row || $this->row !== $expected ) {
                return 0;
            }
            if ( in_array( $this->query_mode, array( 'false_and_apply', 'zero_and_apply' ), true ) ) {
                $this->row = $replacement;
                return 'false_and_apply' === $this->query_mode ? false : 0;
            }
            if ( 'false_no_apply' === $this->query_mode ) {
                return false;
            }
            $this->row = $replacement;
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
            $this->row = $replacement;
            return 'insert_false_and_apply' === $this->query_mode ? false : 1;
        }
        $this->last_error = 'unexpected mutation';
        return false;
    }
}

global $wpdb;
$wpdb = new Public_Presentation_Test_WPDB();
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-public-presentation.php';
require_once dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-setup-controller.php';

function public_presentation_assert( $condition, $message ) {
    if ( ! $condition ) {
        fwrite( STDERR, "FAIL: {$message}\n" );
        exit( 1 );
    }
}

function public_presentation_reset( $row = null ) {
    global $wpdb;
    $wpdb->row = $row;
    $wpdb->reads = 0;
    $wpdb->writes = 0;
    $wpdb->last_error = '';
    $wpdb->query_mode = 'normal';
    $wpdb->last_mutation_query = '';
    $wpdb->last_mutation_args = array();
    $GLOBALS['public_presentation_cache_deletes'] = array();
    $GLOBALS['public_presentation_cache_bumps'] = 0;
    $GLOBALS['public_presentation_actions'] = array();
    $GLOBALS['public_presentation_get_option_reads'] = 0;
    $GLOBALS['public_presentation_wakeup_triggered'] = false;
}

function public_presentation_command( $expected_revision, $name = 'My Catalogue', $summary = 'A plain-text catalogue summary.' ) {
    return array(
        'command' => 'public_presentation.replace',
        'command_version' => 1,
        'expected_revision' => $expected_revision,
        'presentation' => array(
            'catalogue_name' => $name,
            'catalogue_summary' => $summary,
        ),
    );
}

function public_presentation_row( $revision = 1, $name = 'My Catalogue', $summary = 'A plain-text catalogue summary.' ) {
    return serialize( array(
        'schema_version' => 1,
        'revision' => $revision,
        'catalogue_name' => $name,
        'catalogue_summary' => $summary,
    ) );
}

public_presentation_reset();
$missing = Free_Library_Public_Presentation::read();
public_presentation_assert( ! is_wp_error( $missing ), 'Missing presentation must be readable.' );
public_presentation_assert( array( 'schema_version', 'command_version', 'configured', 'revision', 'presentation' ) === array_keys( $missing ), 'Protected response must use the exact finite envelope.' );
public_presentation_assert( false === $missing['configured'] && 0 === $missing['revision'] && null === $missing['presentation'], 'Missing presentation must be absent at revision zero.' );
public_presentation_assert( 0 === $wpdb->writes && null === Free_Library_Public_Presentation::public_projection(), 'Missing reads and projections must not write.' );
public_presentation_assert( 0 === $GLOBALS['public_presentation_get_option_reads'], 'The service must not use the cached get_option reader.' );

public_presentation_reset( serialize( array( 'schema_version' => 2, 'revision' => 4 ) ) );
$malformed = Free_Library_Public_Presentation::read();
public_presentation_assert( is_wp_error( $malformed ) && 'free_library_public_presentation_malformed' === $malformed->get_error_code(), 'Malformed protected state must fail closed and remain observable.' );
public_presentation_assert( null === Free_Library_Public_Presentation::public_projection() && 0 === $wpdb->writes, 'Malformed public projection must safely use absence without repair.' );

public_presentation_reset( serialize( new Public_Presentation_Wakeup_Probe() ) );
public_presentation_assert( null === Free_Library_Public_Presentation::public_projection(), 'A serialized object must be rejected as malformed public state.' );
public_presentation_assert( false === $GLOBALS['public_presentation_wakeup_triggered'], 'Malformed presentation state must never instantiate a serialized class or invoke its wakeup hook.' );

public_presentation_reset();
$wpdb->query_mode = 'read_error';
public_presentation_assert( null === Free_Library_Public_Presentation::public_projection(), 'An unavailable public read must safely project absence.' );
public_presentation_assert( 0 === $wpdb->writes, 'An unavailable public read must not attempt repair.' );

public_presentation_reset();
$invalid_payloads = array(
    array( 'extra' => true ),
    public_presentation_command( '0' ),
    public_presentation_command( 0, ' Leading space' ),
    public_presentation_command( 0, 'Markup <b>bad</b>' ),
    public_presentation_command( 0, 'https://example.test' ),
    public_presentation_command( 0, 'mailto:library@example.test' ),
    public_presentation_command( 0, 'javascript:foo' ),
    public_presentation_command( 0, "Line\u{2028}break" ),
    array_replace_recursive( public_presentation_command( 0 ), array( 'presentation' => array( 'unexpected' => true ) ) ),
    array_merge( public_presentation_command( 0 ), array( 'unexpected' => true ) ),
);
foreach ( $invalid_payloads as $invalid_payload ) {
    $result = Free_Library_Public_Presentation::replace( $invalid_payload );
    public_presentation_assert( is_wp_error( $result ) && 'free_library_public_presentation_invalid_command' === $result->get_error_code(), 'Invalid or extended commands must be rejected without normalization.' );
}
public_presentation_assert( 0 === $wpdb->writes, 'Invalid commands must not touch persistence.' );

public_presentation_reset();
$php_trim_edges = Free_Library_Public_Presentation::replace(
    public_presentation_command( 0, "\u{00A0}My Catalogue", "A plain-text catalogue summary.\u{FEFF}" )
);
public_presentation_assert( ! is_wp_error( $php_trim_edges ), 'PHP-valid NBSP and BOM text edges must remain accepted.' );
public_presentation_assert( "\u{00A0}My Catalogue" === $php_trim_edges['presentation']['catalogue_name'] && "A plain-text catalogue summary.\u{FEFF}" === $php_trim_edges['presentation']['catalogue_summary'], 'Valid Unicode text edges must survive byte-exact storage and projection.' );

public_presentation_reset();
$multibyte_name = str_repeat( "\u{0915}", 100 );
$multibyte      = Free_Library_Public_Presentation::replace( public_presentation_command( 0, $multibyte_name ) );
public_presentation_assert( ! is_wp_error( $multibyte ) && $multibyte_name === $multibyte['presentation']['catalogue_name'], 'The name limit must count characters, not bytes.' );

public_presentation_reset();
$overlong_name = Free_Library_Public_Presentation::replace( public_presentation_command( 0, str_repeat( "\u{0915}", 191 ) ) );
public_presentation_assert( is_wp_error( $overlong_name ) && 'free_library_public_presentation_invalid_command' === $overlong_name->get_error_code(), 'A name past the character limit is still refused.' );

public_presentation_reset();
$created = Free_Library_Public_Presentation::replace( public_presentation_command( 0 ) );
public_presentation_assert( ! is_wp_error( $created ) && true === $created['configured'] && 1 === $created['revision'], 'The first replacement must create revision one.' );
public_presentation_assert( 'My Catalogue' === $created['presentation']['catalogue_name'], 'The protected response must expose configured catalogue name.' );
public_presentation_assert( 'no' === $wpdb->last_mutation_args[2], 'Public presentation must be non-autoloaded.' );
public_presentation_assert( 1 === $GLOBALS['public_presentation_cache_bumps'] && 3 === count( $GLOBALS['public_presentation_cache_deletes'] ), 'A state-changing write must bump public cache once and invalidate option caches.' );

$projection = Free_Library_Public_Presentation::public_projection();
public_presentation_assert( array( 'catalogue_name', 'catalogue_summary' ) === array_keys( $projection ), 'Public projection must expose only public name and summary.' );
public_presentation_assert( ! array_key_exists( 'revision', $projection ) && ! array_key_exists( 'schema_version', $projection ), 'Public projection must not expose protected revision or schema fields.' );

$writes_before_noop = $wpdb->writes;
$noop = Free_Library_Public_Presentation::replace( public_presentation_command( 1 ) );
public_presentation_assert( ! is_wp_error( $noop ) && 1 === $noop['revision'] && $writes_before_noop === $wpdb->writes, 'An identical replacement must be an idempotent no-op.' );
public_presentation_assert( 1 === $GLOBALS['public_presentation_cache_bumps'], 'An idempotent no-op must not bump the public cache.' );

$conflict = Free_Library_Public_Presentation::replace( public_presentation_command( 0 ) );
public_presentation_assert( is_wp_error( $conflict ) && 'free_library_public_presentation_revision_conflict' === $conflict->get_error_code() && 409 === $conflict->get_error_data()['status'], 'A stale expected revision must return finite conflict.' );

$changed = Free_Library_Public_Presentation::replace( public_presentation_command( 1, 'Updated Catalogue', 'Updated summary.' ) );
public_presentation_assert( ! is_wp_error( $changed ) && 2 === $changed['revision'] && 2 === $GLOBALS['public_presentation_cache_bumps'], 'A changed replacement must increment revision and bump cache once.' );
public_presentation_assert( false !== strpos( $wpdb->last_mutation_query, "autoload = 'no'" ), 'An update must retain the non-autoloaded storage contract.' );

public_presentation_reset( public_presentation_row() );
$wpdb->query_mode = 'race';
$race = Free_Library_Public_Presentation::replace( public_presentation_command( 1, 'Updated Catalogue', 'Updated summary.' ) );
public_presentation_assert( is_wp_error( $race ) && 'free_library_public_presentation_revision_conflict' === $race->get_error_code() && 99 === $race->get_error_data()['current_revision'], 'A competing valid update must return a bounded conflict with the winning revision.' );
public_presentation_assert( 0 === $GLOBALS['public_presentation_cache_bumps'], 'A lost update race must not claim a cache-changing write.' );

public_presentation_reset( public_presentation_row() );
$wpdb->query_mode = 'zero_and_apply';
$zero_applied = Free_Library_Public_Presentation::replace( public_presentation_command( 1, 'Updated Catalogue', 'Updated summary.' ) );
public_presentation_assert( ! is_wp_error( $zero_applied ) && 2 === $zero_applied['revision'], 'A zero-row update with exact desired readback must succeed.' );
public_presentation_assert( 1 === $GLOBALS['public_presentation_cache_bumps'], 'A verified zero-row update must bump the public cache exactly once.' );

public_presentation_reset();
$wpdb->query_mode = 'insert_false_and_apply';
$ambiguous_insert = Free_Library_Public_Presentation::replace( public_presentation_command( 0 ) );
public_presentation_assert( ! is_wp_error( $ambiguous_insert ) && 1 === $ambiguous_insert['revision'], 'An ambiguously reported first insert with exact desired readback must succeed.' );
public_presentation_assert( 1 === $GLOBALS['public_presentation_cache_bumps'], 'A verified ambiguous insert must bump the public cache exactly once.' );

public_presentation_reset( public_presentation_row() );
$wpdb->query_mode = 'false_and_apply';
$ambiguous_applied = Free_Library_Public_Presentation::replace( public_presentation_command( 1, 'Updated Catalogue', 'Updated summary.' ) );
public_presentation_assert( ! is_wp_error( $ambiguous_applied ) && 2 === $ambiguous_applied['revision'], 'An ambiguous mutation with exact readback must succeed safely.' );
public_presentation_assert( 1 === $GLOBALS['public_presentation_cache_bumps'], 'An ambiguously reported but verified mutation must bump cache once.' );

public_presentation_reset( public_presentation_row() );
$wpdb->query_mode = 'false_no_apply';
$ambiguous_failed = Free_Library_Public_Presentation::replace( public_presentation_command( 1, 'Updated Catalogue', 'Updated summary.' ) );
public_presentation_assert( is_wp_error( $ambiguous_failed ) && 'free_library_public_presentation_unavailable' === $ambiguous_failed->get_error_code() && 0 === $GLOBALS['public_presentation_cache_bumps'], 'An ambiguous mutation without exact readback must fail without a cache bump.' );

public_presentation_reset();
$GLOBALS['public_presentation_logged_in'] = false;
$GLOBALS['public_presentation_user_can'] = false;
$controller = new Free_Library_REST_Setup_Controller();
$denied = $controller->get_presentation();
public_presentation_assert( is_wp_error( $denied ) && 'rest_not_logged_in' === $denied->get_error_code(), 'Protected presentation routes must retain the login boundary.' );
$denied_write = $controller->replace_presentation( new Public_Presentation_Test_Request( public_presentation_command( 0 ) ) );
public_presentation_assert( is_wp_error( $denied_write ) && 'rest_not_logged_in' === $denied_write->get_error_code() && 0 === $wpdb->writes, 'A denied presentation write must not reach persistence.' );
public_presentation_assert( array() === $GLOBALS['public_presentation_actions'], 'A denied presentation write must not announce a site text change.' );
$GLOBALS['public_presentation_logged_in'] = true;
$GLOBALS['public_presentation_user_can'] = true;
$GLOBALS['public_presentation_routes'] = array();
$controller->register_routes();
$presentation_routes = array_values( array_filter( $GLOBALS['public_presentation_routes'], static function ( $route ) { return '/setup/presentation' === $route[1]; } ) );
public_presentation_assert( 1 === count( $presentation_routes ) && 2 === count( $presentation_routes[0][2] ), 'Setup controller must register one protected GET/PUT presentation route pair.' );
$route_read = $controller->get_presentation();
public_presentation_assert( $route_read instanceof WP_REST_Response && 200 === $route_read->status, 'Authorized GET must return the protected envelope.' );
$route_write = $controller->replace_presentation( new Public_Presentation_Test_Request( public_presentation_command( 0 ) ) );
public_presentation_assert( $route_write instanceof WP_REST_Response && 1 === $route_write->data['revision'], 'Authorized PUT must use the public-presentation service.' );
public_presentation_assert( array( array( 'iarf_site_text_changed', array( 'library.catalogue' ) ) ) === $GLOBALS['public_presentation_actions'], 'A successful presentation save must announce the declared site text group exactly once.' );

$GLOBALS['public_presentation_actions'] = array();
$invalid_write = $controller->replace_presentation( new Public_Presentation_Test_Request( array( 'unexpected' => true ) ) );
public_presentation_assert( is_wp_error( $invalid_write ) && array() === $GLOBALS['public_presentation_actions'], 'A rejected presentation write must not announce a site text change.' );

fwrite( STDOUT, "Public presentation contract tests passed.\n" );

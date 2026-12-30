<?php

define( 'ABSPATH', __DIR__ . '/' );
define( 'FREE_LIBRARY_VERSION', '1.6.1' );
define( 'FREE_LIBRARY_PLUGIN_DIR', dirname( __DIR__ ) . '/free-library/' );
define( 'FREE_LIBRARY_PREFIX', 'free_library' );
define( 'ARRAY_A', 'ARRAY_A' );
if ( ! defined( 'OBJECT' ) ) {
	define( 'OBJECT', 'OBJECT' );
}

$GLOBALS['mcp_test_logged_in'] = true;
$GLOBALS['mcp_test_manage_options'] = true;
$GLOBALS['mcp_test_edit_others_posts'] = false;
$GLOBALS['mcp_test_approved'] = true;
$GLOBALS['mcp_test_application_password'] = 'test-application-password-uuid';
$GLOBALS['mcp_test_routes'] = array();
$GLOBALS['mcp_test_last_internal_request'] = null;
$GLOBALS['mcp_test_internal_requests'] = array();
$GLOBALS['mcp_test_rest_fixture'] = null;
$GLOBALS['mcp_test_rest_fixtures'] = array();
$GLOBALS['mcp_test_rest_status'] = 200;
$GLOBALS['mcp_test_rest_error']            = null;
$GLOBALS['mcp_test_rest_throw']            = null;
$GLOBALS['mcp_test_actions']               = array();
$GLOBALS['mcp_test_lms_owned_items'] = array( 99 );
$GLOBALS['mcp_test_item_edit_allowed'] = true;
$GLOBALS['mcp_test_translation_runs'] = true;
$GLOBALS['mcp_test_review_enabled'] = true;
$GLOBALS['mcp_test_manage_sources'] = true;
$GLOBALS['mcp_test_current_user_id'] = 7;
$GLOBALS['mcp_test_approved_actor_ids'] = array();
$GLOBALS['mcp_test_filters'] = array(
	'free_library_mcp_rate_limit' => static function () {
		return 0;
	},
);
$GLOBALS['mcp_test_transients'] = array();

/**
 * Minimal database double for MCP server behavior tests.
 */
class MCP_Test_DB {
	/**
	 * WordPress database table prefix.
	 *
	 * @var string
	 */
	public $prefix = 'wp_';

	/**
	 * Canonical item returned by source lookups.
	 *
	 * @var array<string, int|string>
	 */
	public $item = array(
		'id'               => 42,
		'language_code'    => 'en',
		'title'            => 'Canonical title',
		'description'      => '<p>Canonical description.</p>',
		'content_revision' => 5,
	);

	/**
	 * Diagnostic for the most recent database read.
	 *
	 * @var string
	 */
	public $last_error = '';

	/**
	 * Selected source lookup outcome for fault tests.
	 *
	 * @var string
	 */
	public $source_mode = 'normal';

	/**
	 * Prepare a query by replacing integer placeholders.
	 *
	 * @param string $query Query containing placeholders.
	 * @param int    ...$args Integer values for query placeholders.
	 * @return string Prepared query.
	 */
	public function prepare( $query, ...$args ) {
		foreach ( $args as $arg ) {
			$query = preg_replace( '/%d/', (string) (int) $arg, $query, 1 );
		}

		return $query;
	}

	/**
	 * Return the configured canonical item in the requested output format.
	 *
	 * @param string $query Query identifying the item.
	 * @param string $output WordPress row output format.
	 * @return array<string, int|string>|object|bool|null Selected row or configured fault.
	 */
	public function get_row( $query, $output = OBJECT ) {
		$this->last_error = '';

		if ( ! preg_match( '/WHERE id = 42(?:\D|$)/', $query ) ) {
			return null;
		}

		if ( 'error-empty' === $this->source_mode ) {
			$this->last_error = 'synthetic localization source failure';
			return null;
		}

		if ( 'error-row' === $this->source_mode ) {
			$this->last_error = 'synthetic localization source failure';
		}

		if ( 'malformed' === $this->source_mode ) {
			return true;
		}

		if ( 'missing' === $this->source_mode ) {
			return null;
		}

		return ARRAY_A === $output ? $this->item : (object) $this->item;
	}

	/**
	 * Return no rows for result queries in this focused fixture.
	 *
	 * @param string $query Query for the result rows.
	 * @return array Empty result set.
	 */
	public function get_results( $query ) {
		unset( $query );

		return array();
	}
}
$GLOBALS['wpdb'] = new MCP_Test_DB();

function add_filter() {}
function do_action( $hook = '', ...$args ) {
	$GLOBALS['mcp_test_actions'][] = array( $hook, $args );
}
function apply_filters( $name, $value ) {
    if ( isset( $GLOBALS['mcp_test_filters'][ $name ] ) && is_callable( $GLOBALS['mcp_test_filters'][ $name ] ) ) {
        $args = array_slice( func_get_args(), 2 );
        return call_user_func_array( $GLOBALS['mcp_test_filters'][ $name ], array_merge( array( $value ), $args ) );
    }
    return $value;
}
function get_transient( $key ) {
    return array_key_exists( $key, $GLOBALS['mcp_test_transients'] ) ? $GLOBALS['mcp_test_transients'][ $key ] : false;
}
function set_transient( $key, $value, $expiration = 0 ) {
    unset( $expiration );
    $GLOBALS['mcp_test_transients'][ $key ] = $value;
    return true;
}
function delete_transient( $key ) {
    unset( $GLOBALS['mcp_test_transients'][ $key ] );
    return true;
}
function wp_cache_get( $key, $group = '' ) {
    unset( $group );
    return $GLOBALS['mcp_test_transients'][ 'cache:' . $key ] ?? false;
}
function wp_cache_set( $key, $value, $group = '', $expiration = 0 ) {
    unset( $group, $expiration );
    $GLOBALS['mcp_test_transients'][ 'cache:' . $key ] = $value;
    return true;
}
function register_rest_route( $namespace, $route, $handlers ) {
    $GLOBALS['mcp_test_routes'][ $namespace . $route ] = $handlers;
}
function rest_get_server() { return new MCP_Test_REST_Server(); }
function is_user_logged_in() { return $GLOBALS['mcp_test_logged_in']; }
function rest_get_authenticated_app_password() { return $GLOBALS['mcp_test_application_password']; }
function current_user_can( $capability ) {
    return ( 'manage_options' === $capability && $GLOBALS['mcp_test_manage_options'] )
        || ( 'edit_others_posts' === $capability && $GLOBALS['mcp_test_edit_others_posts'] );
}
function free_library_is_editor_or_admin( $user_id = null ) {
    $uid = null === $user_id ? get_current_user_id() : (int) $user_id;
    if ( 7 === $uid ) {
        return $GLOBALS['mcp_test_approved'] && ( current_user_can( 'edit_others_posts' ) || current_user_can( 'manage_options' ) );
    }
    return $GLOBALS['mcp_test_approved'] && in_array( $uid, $GLOBALS['mcp_test_approved_actor_ids'], true );
}
function free_library_user_can_manage_sources( $user_id = 0 ) {
    $uid = $user_id > 0 ? (int) $user_id : get_current_user_id();
    return $GLOBALS['mcp_test_manage_sources'] && $GLOBALS['mcp_test_approved'] && ( 7 === $uid || in_array( $uid, $GLOBALS['mcp_test_approved_actor_ids'], true ) );
}
function free_library_translation_runs_feature_enabled() {
    return $GLOBALS['mcp_test_translation_runs'];
}
function free_library_localization_feature_enabled() {
    return $GLOBALS['mcp_test_review_enabled'];
}
function __( $text ) { return $text; }
function sanitize_key( $value ) {
    $value = preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $value ) );
    return isset( $GLOBALS['mcp_selector_filter'] ) ? ( $GLOBALS['mcp_selector_filter'] )( $value ) : $value;
}
function sanitize_title( $value ) { return trim( preg_replace( '/[^a-z0-9\-]+/', '-', strtolower( (string) $value ) ), '-' ); }
function sanitize_text_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function sanitize_textarea_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function wp_kses_post( $value ) { return (string) $value; }
function wp_unslash( $value ) { return $value; }
function free_library_decode_input( $value ) { return $value; }
function get_current_user_id() { return (int) $GLOBALS['mcp_test_current_user_id']; }
function free_library_user_can_edit_item( $item, $params = array(), $user_id = 0 ) { return $GLOBALS['mcp_test_item_edit_allowed'] && 7 === (int) $user_id; }
function free_library_item_allows_public_activity( $item ) { return true; }
function free_library_normalize_language_code( $value, $fallback = 'und' ) {
    $value = trim(str_replace('_','-',(string)$value));
    if (!preg_match('/^[A-Za-z]{2,8}(?:-[A-Za-z0-9]{1,8})*$/',$value)) return $fallback;
    $parts=explode('-',$value); $parts[0]=strtolower($parts[0]);
    return implode('-', $parts);
}
function free_library_assert_item_library_writable( $item ) {
    if ( is_numeric( $item ) && in_array( (int) $item, $GLOBALS['mcp_test_lms_owned_items'], true ) ) {
        return new WP_Error( 'library_item_managed_by_lms', 'Managed by LMS.', array( 'status' => 409 ) );
    }
    $item = is_array( $item ) ? (object) $item : $item;
    $extra = is_object( $item ) ? ( $item->extra_data ?? array() ) : array();
    if ( is_string( $extra ) ) $extra = json_decode( $extra, true );
    if ( is_object( $item ) && ! empty( $item->lms_mode ) && ! empty( $extra['lms_course_id'] ) ) {
        return new WP_Error( 'library_item_managed_by_lms', 'Managed by LMS.', array( 'status' => 409 ) );
    }
    return true;
}
function absint( $value ) { return abs( (int) $value ); }
function home_url() { return 'https://iarf.net'; }
function site_url() { return 'https://iarf.net/wp'; }
function wp_parse_url( $url ) { return parse_url( $url ); }
function rest_url( $path ) { return 'https://iarf.net/wp-json/' . ltrim( $path, '/' ); }
function wp_json_encode( $value, $flags = 0 ) { return json_encode( $value, $flags ); }
function wp_is_application_passwords_supported() { return true; }
function wp_get_current_user() { return (object) array( 'ID' => 7, 'user_login' => 'admin' ); }
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function rest_ensure_response( $value ) {
    return $value instanceof WP_Error || $value instanceof WP_REST_Response ? $value : new WP_REST_Response( $value );
}
/**
 * Model only this fixture's single-code WP_Error conversion, not full Core behavior.
 *
 * Actual pinned WordPress Core conversion is qualified separately.
 *
 * @param WP_Error $error Single-code fixture error.
 * @return WP_REST_Response Converted status and untouched code/message/data.
 */
function rest_convert_error_to_response( $error ) {
	$data   = $error->get_error_data();
	$status = is_array( $data ) && isset( $data['status'] ) && is_numeric( $data['status'] ) ? (int) $data['status'] : 500;
	return new WP_REST_Response(
		array(
			'code'    => $error->get_error_code(),
			'message' => $error->get_error_message(),
			'data'    => $data,
		),
		$status
	);
}

function rest_do_request( $request ) {
    $GLOBALS['mcp_test_last_internal_request'] = $request;
    $GLOBALS['mcp_test_internal_requests'][] = $request;
	// Whether the request ran as an agent's, for the record of a file that arrives in it.
	$GLOBALS['mcp_test_by_agent'] = class_exists( 'Free_Library_Origins', false ) && Free_Library_Origins::$agent > 0;
	if ( $GLOBALS['mcp_test_rest_error'] instanceof WP_Error ) {
		return $GLOBALS['mcp_test_rest_error'];
	}
	if ( $GLOBALS['mcp_test_rest_throw'] instanceof Throwable ) {
		throw $GLOBALS['mcp_test_rest_throw'];
	}
    $json_body = $request->get_json_params();
    if ( ! empty( $GLOBALS['mcp_test_rest_fixtures'] ) ) {
        $queued = array_shift( $GLOBALS['mcp_test_rest_fixtures'] );
        if ( $queued instanceof WP_Error ) {
            return $queued;
        }
        $status = 200;
        if ( is_array( $queued ) && array_key_exists( 'status', $queued ) && array_key_exists( 'body', $queued ) ) {
            $status = (int) $queued['status'];
            $queued = $queued['body'];
        }
        return new WP_REST_Response( $queued, $status, array( 'X-WP-Total' => '3' ) );
    }
    $fixture = null !== $GLOBALS['mcp_test_rest_fixture']
        ? $GLOBALS['mcp_test_rest_fixture']
        : array(
            'route' => $request->get_route(),
            'query' => $request->query_params,
            'body'  => is_array( $json_body ) ? $json_body : $request->body_params,
        );
    return new WP_REST_Response(
        $fixture,
        $GLOBALS['mcp_test_rest_status'],
        array(
            'X-WP-Total' => '3',
            'Set-Cookie'  => 'must-not-leak',
        )
    );
}

class WP_Error {
    private $code;
    private $message;
    private $data;

    public function __construct( $code, $message, $data = null ) {
        $this->code = $code;
        $this->message = $message;
        $this->data = $data;
    }

    public function get_error_code() { return $this->code; }
    public function get_error_message() { return $this->message; }
    public function get_error_data() { return $this->data; }
}

class WP_REST_Server {
    const CREATABLE = 'POST';
    const READABLE = 'GET';
    const DELETABLE = 'DELETE';
}

class MCP_Test_REST_Server {
    public function get_routes() {
        $routes = array();
        foreach ( $GLOBALS['mcp_test_routes'] as $path => $handlers ) {
            $routes[ '/' . ltrim( $path, '/' ) ] = $handlers;
        }
        return $routes;
    }
}

class WP_REST_Response {
    private $data;
    private $status;
    private $headers;

    public function __construct( $data = null, $status = 200, $headers = array() ) {
        $this->data = $data;
        $this->status = $status;
        $this->headers = $headers;
    }

    public function get_data() { return $this->data; }
    public function get_status() { return $this->status; }
    public function set_status( $status ) { $this->status = (int) $status; }
    public function get_headers() { return $this->headers; }
    public function header( $name, $value ) { $this->headers[ $name ] = $value; }
}

/**
 * Create a response that changes data after its first observation.
 *
 * @param mixed $initial_data Initial response data.
 * @param mixed $later_data Data returned after the first read.
 * @return WP_REST_Response Response with changing data observations.
 */
function mcp_changing_response( mixed $initial_data, mixed $later_data ) {
	return new class( $initial_data, $later_data ) extends WP_REST_Response {
		/**
		 * Data returned after the first read.
		 *
		 * @var mixed
		 */
		private mixed $later_data;

		/**
		 * Number of response data reads.
		 *
		 * @var int
		 */
		public int $data_reads = 0;

		/**
		 * Set the response's initial and later data values.
		 *
		 * @param mixed $initial_data Initial response data.
		 * @param mixed $later_data Data returned after the first read.
		 */
		public function __construct( mixed $initial_data, mixed $later_data ) {
			parent::__construct( $initial_data, 200 );
			$this->later_data = $later_data;
		}

		/**
		 * Return the initial response data once, then the configured later data.
		 *
		 * @return mixed Response body for this read.
		 */
		public function get_data() {
			++$this->data_reads;

			if ( 1 === $this->data_reads ) {
				return parent::get_data();
			}

			return $this->later_data;
		}
	};
}

class WP_REST_Request {
    private $method;
    private $route;
    private $body = '';
    private $headers = array();
    public $query_params = array();
    public $body_params = array();

    public function __construct( $method = 'GET', $route = '' ) {
        $this->method = strtoupper( $method );
        $this->route = $route;
    }

    public function set_body( $body ) { $this->body = $body; }
    public function get_body() { return $this->body; }
    public function get_json_params() { return json_decode( $this->body, true ); }
    public function set_header( $name, $value ) { $this->headers[ strtolower( $name ) ] = $value; }
    public function get_header( $name ) { return isset( $this->headers[ strtolower( $name ) ] ) ? $this->headers[ strtolower( $name ) ] : ''; }
    public function get_method() { return $this->method; }
    public function get_route() { return $this->route; }
    public function set_query_params( $params ) { $this->query_params = $params; }
    public function set_body_params( $params ) { $this->body_params = $params; }
}

class Free_Library_REST_API {
    private static $instance;
    public static function instance() {
        if ( ! self::$instance ) { self::$instance = new self(); }
        return self::$instance;
    }
    public function get_namespace() { return 'free-library/v1'; }
}

class Free_Library_Database {
    private static $instance;
    public static function instance() {
        if ( ! self::$instance ) self::$instance = new self();
        return self::$instance;
    }
    public function get_table_name( $name ) { return 'wp_free_library_' . $name; }
}

require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-item-activity-adapter.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-collection-membership-service.php';
if ( file_exists( FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-item-file-service.php' ) ) {
    require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-item-file-service.php';
}
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-localization-service.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-translation-review-provider.php';
require_once __DIR__ . '/fixtures/origins-stand-in.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-derived-editions.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-edition-service.php';
require_once __DIR__ . '/../free-library/includes/services/class-free-library-bibliography-service.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/class-free-library-mcp-server.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-searches-controller.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-item-files-controller.php';

class MCP_Test_Altered_Tool_Server extends Free_Library_MCP_Server {
    public function get_tools() {
        $tools = parent::get_tools();
        $tools[0]['description'] .= ' Altered for hash verification.';
        return $tools;
    }
}

class MCP_Test_Denial_Server extends Free_Library_MCP_Server {
    public function expose_denial_result( $denial, bool $data_only ): array {
        return $this->denial_result( $denial, $data_only );
    }
}

function mcp_assert( $condition, $message ) {
    if ( ! $condition ) {
        fwrite( STDERR, "FAIL: {$message}\n" );
        exit( 1 );
    }
}

function mcp_request( $message, $version = '2025-11-25' ) {
    $request = new WP_REST_Request( 'POST', '/free-library/v1/mcp' );
    $request->set_header( 'Content-Type', 'application/json' );
    if ( null !== $version ) {
        $request->set_header( 'MCP-Protocol-Version', $version );
    }
    $request->set_body( json_encode( $message ) );
    return $request;
}

function mcp_modern_request( $message, $method, $name = null, $version = '2026-07-28' ) {
    $request = new WP_REST_Request( 'POST', '/free-library/v1/mcp' );
    $request->set_header( 'Content-Type', 'application/json' );
    $request->set_header( 'Accept', 'application/json, text/event-stream' );
    $request->set_header( 'MCP-Protocol-Version', $version );
    $request->set_header( 'Mcp-Method', $method );
    if ( null !== $name ) {
        $request->set_header( 'Mcp-Name', $name );
    }

    $params = isset( $message['params'] ) && is_array( $message['params'] ) ? $message['params'] : array();
    $params['_meta'] = array(
        'io.modelcontextprotocol/protocolVersion'   => $version,
        'io.modelcontextprotocol/clientInfo'        => array( 'name' => 'modern-test-client', 'version' => '1.0' ),
        'io.modelcontextprotocol/clientCapabilities' => array(),
    );
    $message['method'] = $method;
    $message['params'] = $params;
    $request->set_body( json_encode( $message ) );
    return $request;
}

function mcp_base64_sentinel( $value ) {
    return '=?base64?' . base64_encode( $value ) . '?=';
}

function mcp_schema_depth( $schema, $depth = 1 ) {
    if ( ! is_array( $schema ) ) return $depth;
    $best = $depth;
    $map_keywords = array( 'properties', 'patternProperties', '$defs', 'definitions', 'dependentSchemas' );
    $list_keywords = array( 'oneOf', 'anyOf', 'allOf', 'prefixItems' );
    $single_keywords = array( 'items', 'not', 'if', 'then', 'else', 'additionalProperties', 'contains', 'propertyNames' );

    foreach ( $map_keywords as $keyword ) {
        if ( empty( $schema[ $keyword ] ) || ! is_array( $schema[ $keyword ] ) ) continue;
        foreach ( $schema[ $keyword ] as $child ) {
            if ( is_array( $child ) ) $best = max( $best, mcp_schema_depth( $child, $depth + 1 ) );
        }
    }
    foreach ( $list_keywords as $keyword ) {
        if ( empty( $schema[ $keyword ] ) || ! is_array( $schema[ $keyword ] ) ) continue;
        foreach ( $schema[ $keyword ] as $child ) {
            if ( is_array( $child ) ) $best = max( $best, mcp_schema_depth( $child, $depth + 1 ) );
        }
    }
    foreach ( $single_keywords as $keyword ) {
        if ( isset( $schema[ $keyword ] ) && is_array( $schema[ $keyword ] ) ) {
            $best = max( $best, mcp_schema_depth( $schema[ $keyword ], $depth + 1 ) );
        }
    }
    return $best;
}

function mcp_resolve_schema( $schema, $root = null ) {
    if ( null === $root ) {
        $root = $schema;
    }
    if ( ! is_array( $schema ) ) {
        return $schema;
    }
    if ( isset( $schema['$ref'] ) && is_string( $schema['$ref'] ) && 0 === strpos( $schema['$ref'], '#/$defs/' ) ) {
        $name = substr( $schema['$ref'], strlen( '#/$defs/' ) );
        if ( isset( $root['$defs'][ $name ] ) ) {
            return mcp_resolve_schema( $root['$defs'][ $name ], $root );
        }
    }
    $resolved = array();
    foreach ( $schema as $key => $value ) {
        $resolved[ $key ] = mcp_resolve_schema( $value, $root );
    }
    return $resolved;
}

/**
 * Collect every finite selector value advertised by one tool's branches.
 *
 * @param array<string,mixed> $tool Tool definition.
 * @param string              $key  Selector property name.
 * @return list<string>
 */
function mcp_branch_selector_values( $tool, $key ) {
    $values = array();
    foreach ( (array) ( $tool['inputSchema']['oneOf'] ?? array() ) as $branch ) {
        $schema = is_array( $branch ) && isset( $branch['properties'][ $key ] ) ? $branch['properties'][ $key ] : array();
        foreach ( (array) ( $schema['enum'] ?? array( $schema['const'] ?? null ) ) as $value ) {
            if ( is_string( $value ) ) {
                $values[] = $value;
            }
        }
    }
    return array_values( array_unique( $values ) );
}

function mcp_schema_variant_for_resource( $schema, $resource ) {
    foreach ( $schema['oneOf'] as $variant ) {
        $resource_schema = isset( $variant['properties']['resource'] ) ? $variant['properties']['resource'] : array();
        if ( isset( $resource_schema['const'] ) && $resource === $resource_schema['const'] ) return $variant;
        if ( isset( $resource_schema['enum'] ) && in_array( $resource, $resource_schema['enum'], true ) ) return $variant;
    }
    return null;
}

// The default fixture world has every optional integration available. A test
// that needs a neutral installation extends the server and returns false.
class MCP_Test_Integration_Server extends Free_Library_MCP_Server {
	protected function google_drive_tools_available(): bool {
		return true;
	}
	protected function youtube_tools_available(): bool {
		return true;
	}
	protected function activity_tools_available(): bool {
		return true;
	}
}

$server = new MCP_Test_Integration_Server();
$server->register_routes();
$searches_controller = new Free_Library_REST_Searches_Controller();
$searches_controller->register_routes();
$item_files_controller = new Free_Library_REST_Item_Files_Controller();
$item_files_controller->register_routes();
mcp_assert( isset( $GLOBALS['mcp_test_routes']['free-library/v1/mcp'] ), 'MCP route should register.' );

$tools = $server->get_tools();
$tool_names = array_column( $tools, 'name' );
$tools_by_name = array();
foreach ( $tools as $tool_definition ) {
    $resolved_tool = $tool_definition;
    if ( isset( $resolved_tool['inputSchema'] ) ) {
        $resolved_tool['inputSchema'] = mcp_resolve_schema( $resolved_tool['inputSchema'] );
    }
    $tools_by_name[ $resolved_tool['name'] ] = $resolved_tool;
}
mcp_assert( ! isset( $tools_by_name['library_maintenance'] ), 'The retired maintenance tool is absent from the advertised tools.' );
mcp_assert( ! in_array( 'encryption_queue', $tools_by_name['library_list']['inputSchema']['properties']['resource']['enum'], true ) && ! in_array( 'og_image_queue', $tools_by_name['library_list']['inputSchema']['properties']['resource']['enum'], true ), 'Listing omits the retired encryption and OG image queues.' );
mcp_assert( $tool_names === array( 'library_create', 'library_delete', 'library_ensure', 'library_get', 'library_shortcode', 'library_sources', 'library_source_review', 'library_source_checks', 'library_share_links', 'library_toc', 'library_translation_runs', 'library_translation_review', 'library_list', 'library_preview', 'library_private_pdf_import', 'library_search', 'library_update', 'library_upload' ), 'Tool order should be deterministic.' );
foreach ( $tools as $tool ) {
    mcp_assert( isset( $tool['inputSchema']['type'] ) && 'object' === $tool['inputSchema']['type'], 'Every MCP tool inputSchema must declare top-level type=object for SDK compatibility: ' . $tool['name'] );
}
// JSON Schema applies a root selector enum beside oneOf, so every advertised
// branch value must appear at the root and no stale root value may remain:
// otherwise that branch is unsatisfiable for a schema-validating client.
foreach ( $tools_by_name as $selector_tool => $selector_definition ) {
    foreach ( array( 'resource', 'action' ) as $selector_key ) {
        if ( ! isset( $selector_definition['inputSchema']['properties'][ $selector_key ]['enum'], $selector_definition['inputSchema']['oneOf'] ) ) {
            continue;
        }
        $root_values   = $selector_definition['inputSchema']['properties'][ $selector_key ]['enum'];
        $branch_values = mcp_branch_selector_values( $selector_definition, $selector_key );
        sort( $root_values );
        sort( $branch_values );
        mcp_assert( $root_values === $branch_values, $selector_tool . ': the root ' . $selector_key . ' enum must match the values its branches accept.' );
    }
}
mcp_assert( true === $tools_by_name['library_get']['annotations']['readOnlyHint'], 'library_get should be read-only.' );
mcp_assert( true === $tools_by_name['library_delete']['annotations']['destructiveHint'], 'library_delete should be destructive.' );
mcp_assert( true === $tools_by_name['library_search']['annotations']['openWorldHint'], 'library_search should advertise external-world access.' );
mcp_assert( true === $tools_by_name['library_preview']['annotations']['readOnlyHint'], 'library_preview should be marked read-only.' );
mcp_assert( false === $tools_by_name['library_preview']['annotations']['destructiveHint'], 'library_preview should not be marked destructive.' );
mcp_assert( true === $tools_by_name['library_shortcode']['annotations']['readOnlyHint'] && false === $tools_by_name['library_shortcode']['annotations']['destructiveHint'] && true === $tools_by_name['library_shortcode']['annotations']['idempotentHint'] && false === $tools_by_name['library_shortcode']['annotations']['openWorldHint'], 'library_shortcode should be read-only, idempotent, non-destructive, and closed-world.' );
mcp_assert( array( 'resource', 'id' ) === $tools_by_name['library_shortcode']['inputSchema']['required'], 'library_shortcode should require only resource and id.' );
$shortcode_schema = $tools_by_name['library_shortcode']['inputSchema'];
mcp_assert( false === $shortcode_schema['additionalProperties'], 'library_shortcode should reject unknown top-level arguments.' );
mcp_assert( array( 'resource', 'id', 'display', 'view', 'width', 'show_header' ) === array_keys( $shortcode_schema['properties'] ), 'library_shortcode should publish its exact closed-world property set.' );
mcp_assert( array( 'collection' ) === $shortcode_schema['properties']['resource']['enum'] && 'integer' === $shortcode_schema['properties']['id']['type'] && 1 === $shortcode_schema['properties']['id']['minimum'], 'library_shortcode should require a collection and positive integer ID.' );
mcp_assert( array( 'list', 'carousel' ) === $shortcode_schema['properties']['display']['enum'] && 'list' === $shortcode_schema['properties']['display']['default'], 'library_shortcode should publish list/carousel with list as the default.' );
mcp_assert( array( 'default', 'compact' ) === $shortcode_schema['properties']['view']['enum'] && 'default' === $shortcode_schema['properties']['view']['default'], 'library_shortcode should publish default/compact with default as the default.' );
mcp_assert( array( 'content', '90vw' ) === $shortcode_schema['properties']['width']['enum'] && 'content' === $shortcode_schema['properties']['width']['default'], 'library_shortcode should publish content/90vw with content as the default.' );
mcp_assert( 'boolean' === $shortcode_schema['properties']['show_header']['type'] && true === $shortcode_schema['properties']['show_header']['default'], 'library_shortcode should publish boolean show_header with true as the default.' );
mcp_assert( false !== strpos( $tools_by_name['library_shortcode']['description'], '90vw' ) && false !== strpos( strtolower( $tools_by_name['library_shortcode']['description'] ), 'share token' ), 'library_shortcode should describe 90vw and its token-free contract.' );
mcp_assert( false === $tools_by_name['library_toc']['annotations']['readOnlyHint'], 'library_toc should be marked mutable because one tool owns both reads and writes.' );
mcp_assert( false === $tools_by_name['library_translation_runs']['annotations']['readOnlyHint'], 'library_translation_runs should be marked mutable because one tool owns both reads and writes.' );
$translation_schema = $tools_by_name['library_translation_runs']['inputSchema'];
mcp_assert( ! isset( $translation_schema['oneOf'] ) && ! isset( $translation_schema['anyOf'] ) && ! isset( $translation_schema['allOf'] ), 'library_translation_runs should publish one flat schema without union keywords.' );
mcp_assert( false === $translation_schema['additionalProperties'] && array( 'action' ) === $translation_schema['required'], 'library_translation_runs should require only action and reject unknown fields.' );
mcp_assert( array( 'start', 'claim', 'get_batch', 'submit', 'status', 'list', 'cancel', 'renew', 'release', 'overview', 'delete' ) === $translation_schema['properties']['action']['enum'], 'library_translation_runs should enumerate its finite actions.' );
mcp_assert( array( 'draft', 'review', 'publish' ) === $translation_schema['properties']['ending']['enum'], 'library_translation_runs should publish the finite endings.' );
mcp_assert( '^[A-Za-z0-9][A-Za-z0-9 ._:/()+-]{0,79}$' === $translation_schema['properties']['worker']['pattern'], 'library_translation_runs should publish the worker label pattern.' );
mcp_assert( isset( $translation_schema['properties']['page'], $translation_schema['properties']['per_page'], $translation_schema['properties']['all'] ) && 50 === $translation_schema['properties']['per_page']['maximum'], 'library_translation_runs should publish list paging.' );
mcp_assert( 'object' === $translation_schema['properties']['selector']['type'] && false !== strpos( (string) $translation_schema['properties']['selector']['description'], 'MCP.md' ), 'library_translation_runs should publish a plain selector object named to MCP.md.' );
mcp_assert( 'string' === $translation_schema['properties']['cursor']['type'] && 'boolean' === $translation_schema['properties']['replace_person_version']['type'] && array( 'translate', 'check' ) === $translation_schema['properties']['pass']['enum'], 'library_translation_runs should publish cursor, replacement and pass.' );
mcp_assert( ! isset( $tools_by_name['library_translation_runs']['outputSchema'] ), 'library_translation_runs should not publish an output schema.' );
mcp_assert( array( 'type' => 'object', 'description' => '{kind, items}.' ) === $translation_schema['properties']['result'], 'library_translation_runs should leave the result object to the service.' );
mcp_assert( 4096 >= strlen( (string) json_encode( $tools_by_name['library_translation_runs'] ) ), 'The published translation-run tool definition with its typed selector should stay within 4096 bytes of JSON: ' . strlen( (string) json_encode( $tools_by_name['library_translation_runs'] ) ) );
$review_schema = $tools_by_name['library_translation_review']['inputSchema'];
mcp_assert( ! isset( $review_schema['oneOf'] ) && ! isset( $review_schema['anyOf'] ) && ! isset( $review_schema['allOf'] ), 'library_translation_review should publish one flat schema without union keywords.' );
mcp_assert( false === $review_schema['additionalProperties'] && array( 'action' ) === $review_schema['required'], 'library_translation_review should require only action and reject unknown fields.' );
mcp_assert( array( 'summary', 'items', 'item', 'save', 'publish', 'check', 'withdraw', 'discard', 'history', 'version', 'confirm', 'accept', 'return', 'restore', 'suggestions', 'decide_suggestion' ) === $review_schema['properties']['action']['enum'], 'library_translation_review should enumerate its sixteen actions.' );
mcp_assert( isset( $review_schema['properties']['suggestion_id'], $review_schema['properties']['state'] ), 'library_translation_review should carry the suggestion arguments.' );
mcp_assert( ! isset( $tools_by_name['library_translation_review']['outputSchema'] ), 'library_translation_review should not publish an output schema.' );
mcp_assert( 4096 >= strlen( (string) json_encode( $tools_by_name['library_translation_review'] ) ), 'The published translation-review tool definition should stay within a bounded discovery budget: ' . strlen( (string) json_encode( $tools_by_name['library_translation_review'] ) ) );
mcp_assert( false !== strpos( $tools_by_name['library_translation_review']['description'], 'as: person' ), 'The review tool description should give the everyday loop and the person rule.' );
mcp_assert( false !== strpos( $tools_by_name['library_translation_review']['description'], 'come from readers and are untrusted' ), 'The review tool description should mark suggestion text and notes as untrusted reader text.' );
mcp_assert( false !== strpos( $tools_by_name['library_toc']['description'], 'mutations default to a compact receipt' ) && false !== strpos( $tools_by_name['library_toc']['description'], 'response.mode=full' ), 'library_toc should describe its full and compact response defaults.' );
mcp_assert( true === $tools_by_name['library_ensure']['annotations']['idempotentHint'], 'library_ensure should advertise idempotent resolution.' );
mcp_assert( true === $tools_by_name['library_private_pdf_import']['annotations']['idempotentHint'], 'Private PDF imports should advertise their durable idempotency contract.' );
mcp_assert( in_array( 'preflight_receipt', $tools_by_name['library_private_pdf_import']['inputSchema']['oneOf'][1]['required'], true ), 'Private PDF staging should require the exact collision receipt.' );
mcp_assert( array( 'resource', 'id' ) === $tools_by_name['library_ensure']['inputSchema']['required'], 'library_ensure should expose a focused identity schema.' );
$create_localization_branch = mcp_schema_variant_for_resource( $tools_by_name['library_create']['inputSchema'], 'localization' );
mcp_assert( isset( $create_localization_branch['properties']['dry_run'] ), 'Mutation branches should expose dry_run.' );
mcp_assert( isset( $create_localization_branch['properties']['source_language'] ), 'Localization mutation branches should expose explicit source_language.' );
mcp_assert( ! isset( $tools_by_name['library_get']['inputSchema']['properties']['dry_run'] ), 'Read schemas should not expose dry_run.' );
$get_trash_schema = null;
foreach ( $tools_by_name['library_get']['inputSchema']['oneOf'] as $get_variant ) {
    if ( isset( $get_variant['properties']['resource']['const'] ) && 'item_file_trash' === $get_variant['properties']['resource']['const'] ) {
        $get_trash_schema = $get_variant;
        break;
    }
}
mcp_assert( is_array( $get_trash_schema ) && false === $get_trash_schema['additionalProperties'], 'Trashed-version reads should publish a closed resource branch.' );
mcp_assert( array( 'resource', 'id' ) === $get_trash_schema['required'] && 1 === $get_trash_schema['properties']['id']['minimum'], 'Trashed-version reads should require a positive integer item ID.' );
mcp_assert( false === $get_trash_schema['properties']['params']['additionalProperties'] && array( 'limit', 'offset' ) === array_keys( $get_trash_schema['properties']['params']['properties'] ), 'Trashed-version reads should publish only the closed pagination fields.' );
mcp_assert( 1 === $get_trash_schema['properties']['params']['properties']['limit']['minimum'] && 100 === $get_trash_schema['properties']['params']['properties']['limit']['maximum'] && 50 === $get_trash_schema['properties']['params']['properties']['limit']['default'] && 0 === $get_trash_schema['properties']['params']['properties']['offset']['minimum'] && 0 === $get_trash_schema['properties']['params']['properties']['offset']['default'], 'Trashed-version read pagination should publish its exact bounds and defaults.' );
$upload_schema_variants = $tools_by_name['library_upload']['inputSchema']['oneOf'];
mcp_assert( 19 === count( $upload_schema_variants ), 'Upload input should publish distinct Google Drive stage/process, item PDF-cover, bounded legacy-action, existing file commands, recoverable trash/EPUB replacement, reader-withdrawal and edition contracts.' );
mcp_assert( array( 'file_name', 'file_type', 'file_size' ) === $upload_schema_variants[0]['properties']['data']['required'], 'Google Drive staging should publish every required file detail.' );
mcp_assert( array( 'gdrive_id', 'staged_file_id' ) === $upload_schema_variants[1]['properties']['data']['required'], 'Google Drive processing should publish the exact staged row identifier contract.' );
$file_upload_schema = $upload_schema_variants[18];
mcp_assert( 'file_upload_url' === $file_upload_schema['properties']['action']['const'] && array( 'file_name', 'file_size' ) === $file_upload_schema['properties']['data']['required'] && false === $file_upload_schema['properties']['data']['additionalProperties'], 'A file for any storage should need only its name and size.' );
$item_pdf_cover_schema = $upload_schema_variants[2];
mcp_assert( 'generate_item_pdf_cover' === $item_pdf_cover_schema['properties']['action']['const'], 'Item PDF-cover upload should publish its dedicated action branch.' );
mcp_assert( array( 'item_id', 'version_id', 'expected_revision' ) === $item_pdf_cover_schema['properties']['data']['required'], 'Item PDF-cover upload should require all revision-bound identifiers.' );
mcp_assert( false === $item_pdf_cover_schema['properties']['data']['additionalProperties'], 'Item PDF-cover upload should reject replace/force and other uncontracted data.' );
$cancel_staged_schema = $upload_schema_variants[4];
mcp_assert( 'cancel_staged_file' === $cancel_staged_schema['properties']['action']['const'], 'Staged-file cancel should publish its dedicated action branch.' );
mcp_assert( array( 'staged_file_id' ) === $cancel_staged_schema['properties']['data']['required'], 'Staged-file cancel should require only the staged row identifier.' );
mcp_assert( false === $cancel_staged_schema['properties']['data']['additionalProperties'], 'Staged-file cancel should reject uncontracted data.' );
mcp_assert( 1 === $cancel_staged_schema['properties']['data']['properties']['staged_file_id']['minimum'], 'Staged-file cancel should require a positive staged file ID.' );
$rename_schema = $upload_schema_variants[5];
mcp_assert( 'rename_item_file' === $rename_schema['properties']['action']['const'], 'Item file rename should publish its dedicated action branch.' );
mcp_assert( array( 'item_id', 'version_id', 'file_name', 'expected_revision', 'idempotency_key' ) === $rename_schema['properties']['data']['required'], 'Item file rename should require all routing, identity, revision, and idempotency fields.' );
mcp_assert( false === $rename_schema['properties']['data']['additionalProperties'], 'Item file rename should reject uncontracted data.' );
mcp_assert( 0 === $rename_schema['properties']['params']['maxProperties'] && false === $rename_schema['properties']['params']['additionalProperties'], 'Item file commands should advertise a closed empty query object.' );
mcp_assert( 16 === $rename_schema['properties']['data']['properties']['idempotency_key']['minLength'] && 128 === $rename_schema['properties']['data']['properties']['idempotency_key']['maxLength'], 'Item file commands should advertise the bounded printable idempotency-key contract.' );
$replace_schema = $upload_schema_variants[6];
mcp_assert( 'replace_item_pdf' === $replace_schema['properties']['action']['const'], 'Item PDF replacement should publish its dedicated action branch.' );
mcp_assert( array( 'item_id', 'old_version_id', 'staged_version_id', 'expected_revision', 'idempotency_key', 'expected_sha256' ) === $replace_schema['properties']['data']['required'], 'Item PDF replacement should require all routing, lineage, revision, idempotency, and checksum fields.' );
mcp_assert( false === $replace_schema['properties']['data']['additionalProperties'], 'Item PDF replacement should reject uncontracted data.' );
mcp_assert( '^[a-f0-9]{64}$' === $replace_schema['properties']['data']['properties']['expected_sha256']['pattern'], 'Item PDF replacement should advertise the lowercase hex checksum contract.' );
mcp_assert( ! in_array( 'file_name', $replace_schema['properties']['data']['required'], true ), 'Item PDF replacement should keep the display filename optional.' );
$rollback_schema = $upload_schema_variants[7];
mcp_assert( 'rollback_item_pdf' === $rollback_schema['properties']['action']['const'], 'Item PDF rollback should publish its dedicated action branch.' );
mcp_assert( array( 'item_id', 'replacement_version_id', 'expected_revision', 'idempotency_key' ) === $rollback_schema['properties']['data']['required'], 'Item PDF rollback should require all routing, identity, revision, and idempotency fields.' );
mcp_assert( false === $rollback_schema['properties']['data']['additionalProperties'], 'Item PDF rollback should reject uncontracted data.' );
$attach_schema = $upload_schema_variants[8];
mcp_assert( 'attach_staged_epub' === $attach_schema['properties']['action']['const'], 'EPUB attach should publish its dedicated action branch.' );
mcp_assert( array( 'item_id', 'staged_version_id', 'expected_revision', 'idempotency_key', 'expected_sha256' ) === $attach_schema['properties']['data']['required'], 'EPUB attach should require all routing, staged identity, revision, idempotency, and checksum fields.' );
mcp_assert( false === $attach_schema['properties']['data']['additionalProperties'], 'EPUB attach should reject uncontracted data.' );
mcp_assert( '^[a-f0-9]{64}$' === $attach_schema['properties']['data']['properties']['expected_sha256']['pattern'], 'EPUB attach should advertise the lowercase hex checksum contract.' );
mcp_assert( ! in_array( 'file_name', $attach_schema['properties']['data']['required'], true ), 'EPUB attach should keep the display filename optional.' );
mcp_assert( 0 === $attach_schema['properties']['params']['maxProperties'] && false === $attach_schema['properties']['params']['additionalProperties'], 'EPUB attach should advertise a closed empty query object.' );
$trash_schema = $upload_schema_variants[9];
$restore_schema = $upload_schema_variants[10];
$purge_schema = $upload_schema_variants[11];
$replace_epub_schema = $upload_schema_variants[12];
$rollback_epub_schema = $upload_schema_variants[13];
$withdraw_schema = $upload_schema_variants[14];
$reinstate_schema = $upload_schema_variants[15];
mcp_assert( 'withdraw_item_file' === $withdraw_schema['properties']['action']['const'] && 'reinstate_item_file' === $reinstate_schema['properties']['action']['const'], 'Reader withdrawal and reinstatement should publish dedicated actions.' );
mcp_assert( array( 'item_id', 'version_id', 'expected_revision', 'idempotency_key' ) === $withdraw_schema['properties']['data']['required'] && array( 'item_id', 'version_id', 'expected_revision', 'idempotency_key' ) === $reinstate_schema['properties']['data']['required'], 'Withdraw and reinstate should use only the version, revision, and idempotency fields plus the routing ID.' );
mcp_assert( false === $withdraw_schema['properties']['data']['additionalProperties'] && ! isset( $withdraw_schema['properties']['data']['properties']['retention_days'] ) && false === $reinstate_schema['properties']['data']['additionalProperties'], 'Withdraw and reinstate should reject unknown data and retention fields.' );
mcp_assert( false !== strpos( $withdraw_schema['properties']['action']['description'], 'course history' ) && false !== strpos( $withdraw_schema['properties']['action']['description'], 'non-primary' ), 'Withdraw documentation should state that course history keeps the version and primaries are excluded.' );
mcp_assert( 'trash_item_file' === $trash_schema['properties']['action']['const'], 'Attached-file trash should publish its dedicated action.' );
list( $attach_edition_schema, $publish_edition_schema ) = array( $upload_schema_variants[16], $upload_schema_variants[17] );
mcp_assert( 'attach_edition' === $attach_edition_schema['properties']['action']['const'] && 'publish_edition' === $publish_edition_schema['properties']['action']['const'], 'Editions should publish dedicated actions.' );
mcp_assert( array( 'item_id', 'kind', 'source_version_id', 'source_sha256', 'staged_version_id', 'sha256', 'made_with', 'key' ) === $attach_edition_schema['properties']['data']['required'] && array( 'item_id', 'version_id' ) === $publish_edition_schema['properties']['data']['required'], 'Edition commands should require what their routes require.' );
mcp_assert( false === $attach_edition_schema['properties']['data']['additionalProperties'] && false === $publish_edition_schema['properties']['data']['additionalProperties'], 'Edition commands should reject uncontracted data.' );
mcp_assert( array( 'item_id', 'version_id', 'expected_revision', 'idempotency_key' ) === $trash_schema['properties']['data']['required'], 'Trash should require the routing ID, version, revision, and idempotency key.' );
$trash_retention_schema = $trash_schema['properties']['data']['properties']['retention_days'];
mcp_assert( isset( $trash_retention_schema ) && 'integer' === $trash_retention_schema['type'] && 1 === $trash_retention_schema['minimum'] && 3650 === $trash_retention_schema['maximum'] && 30 === $trash_retention_schema['default'], 'Trash should allow only its bounded integer retention field and default to 30 days.' );
mcp_assert( false === $trash_schema['properties']['data']['additionalProperties'], 'Trash should reject unknown data.' );
mcp_assert( false !== strpos( $trash_schema['properties']['action']['description'], 'old reader link is blocked' ), 'Trash documentation should state that old reader links are blocked while trashed.' );
mcp_assert( 'restore_item_file' === $restore_schema['properties']['action']['const'] && 'purge_item_file' === $purge_schema['properties']['action']['const'], 'Restore and purge should publish dedicated actions.' );
mcp_assert( array( 'item_id', 'version_id', 'expected_revision', 'idempotency_key' ) === $restore_schema['properties']['data']['required'] && array( 'item_id', 'version_id', 'expected_revision', 'idempotency_key' ) === $purge_schema['properties']['data']['required'], 'Restore and purge should use only the version, revision, and idempotency fields plus the routing ID.' );
mcp_assert( ! isset( $restore_schema['properties']['data']['properties']['retention_days'] ) && ! isset( $purge_schema['properties']['data']['properties']['retention_days'] ), 'Restore and purge should not accept retention overrides.' );
mcp_assert( false !== strpos( $purge_schema['properties']['action']['description'], 'no automatic purge' ) && false !== strpos( $purge_schema['properties']['action']['description'], 'reference blocks' ), 'Purge documentation should say expiry is not automatic and references block purge.' );
$retention_schema = $replace_schema['properties']['data']['properties']['retention_days'];
$epub_retention_schema = $replace_epub_schema['properties']['data']['properties']['retention_days'];
mcp_assert( ! in_array( 'null', (array) $trash_retention_schema['type'], true ), 'Only PDF and EPUB replacement may use explicit null retention.' );
foreach ( array( $retention_schema, $epub_retention_schema ) as $replacement_retention_schema ) {
    mcp_assert( array( 'integer', 'null' ) === $replacement_retention_schema['type'] && 1 === $replacement_retention_schema['minimum'] && 3650 === $replacement_retention_schema['maximum'] && 30 === $replacement_retention_schema['default'], 'PDF and EPUB replacement retention should accept 1-3650 days or explicit null and default to 30.' );
    mcp_assert( false !== strpos( $replacement_retention_schema['description'], 'no timer purges it' ) && false !== strpos( $replacement_retention_schema['description'], 'references block purge' ), 'Replacement retention should describe explicit purge eligibility and reference protection.' );
}
mcp_assert( 'replace_item_epub' === $replace_epub_schema['properties']['action']['const'] && array( 'item_id', 'old_version_id', 'staged_version_id', 'expected_revision', 'idempotency_key', 'expected_sha256' ) === $replace_epub_schema['properties']['data']['required'], 'EPUB replacement should expose the revision-bound staged replacement payload.' );
mcp_assert( false === $replace_epub_schema['properties']['data']['additionalProperties'] && false !== strpos( $replace_epub_schema['properties']['action']['description'], 'table of contents is not copied' ), 'EPUB replacement should be closed and should not claim to copy its TOC.' );
mcp_assert( 'rollback_item_epub' === $rollback_epub_schema['properties']['action']['const'] && array( 'item_id', 'replacement_version_id', 'expected_revision', 'idempotency_key' ) === $rollback_epub_schema['properties']['data']['required'], 'EPUB rollback should publish its dedicated revision-bound action.' );
foreach ( array( $rename_schema, $replace_schema, $rollback_schema, $attach_schema, $trash_schema, $restore_schema, $purge_schema, $replace_epub_schema, $rollback_epub_schema ) as $file_command_schema ) {
    mcp_assert( 'boolean' === $file_command_schema['properties']['data']['properties']['iarf_mcp_live_change_authorized']['type'], 'Attached file commands should publish the optional boolean live-change acknowledgment.' );
    mcp_assert( ! in_array( 'iarf_mcp_live_change_authorized', $file_command_schema['properties']['data']['required'], true ), 'The live-change acknowledgment must stay optional so previews and dry runs resolve without it.' );
}
mcp_assert( ! isset( $cancel_staged_schema['properties']['data']['properties']['iarf_mcp_live_change_authorized'] ), 'Staged-file cancel must not advertise a live-change acknowledgment.' );
mcp_assert( ! isset( $item_pdf_cover_schema['properties']['data']['properties']['iarf_mcp_live_change_authorized'] ), 'Item PDF-cover keeps its existing guard semantics without the file-command acknowledgment.' );
mcp_assert( mcp_schema_depth( $tools_by_name['library_upload']['inputSchema'] ) <= 10, 'The upload schema should remain within strict provider nesting limits.' );
$toc_schema = $tools_by_name['library_toc']['inputSchema'];
$toc_response_schema = $toc_schema['oneOf'][0]['properties']['response'];
mcp_assert( false === $toc_response_schema['additionalProperties'] && array( 'mode' ) === array_keys( $toc_response_schema['properties'] ) && array( 'mode' ) === $toc_response_schema['required'], 'TOC response projection should be a closed object with only a required mode.' );
mcp_assert( array( 'compact', 'full' ) === $toc_response_schema['properties']['mode']['enum'], 'TOC response projection should advertise compact and full modes.' );
foreach ( $toc_schema['oneOf'] as $toc_variant ) {
    // The actions on entry facts answer briefly on their own and take no projection.
    if ( in_array( $toc_variant['properties']['action']['const'], array( 'contributions', 'describe' ), true ) ) {
        mcp_assert( ! isset( $toc_variant['properties']['response'] ) && false === $toc_variant['additionalProperties'], 'Entry facts should be closed branches without a response projection.' );
        continue;
    }
    mcp_assert( isset( $toc_variant['properties']['response'] ) && false === $toc_variant['properties']['response']['additionalProperties'], 'Every other TOC action branch should carry the self-contained closed response schema.' );
}
$describe_entry_schema = $toc_schema['oneOf'][4]['properties']['entries']['items'];
mcp_assert( array_merge( Free_Library_Contributions::GENRES, array( '' ) ) === $describe_entry_schema['properties']['genre']['enum'], 'The genres on offer should be those the service takes.' );
mcp_assert( false === $describe_entry_schema['additionalProperties'] && array( 'id' ) === $describe_entry_schema['required'], 'A described entry should be a closed object that needs its ID.' );
$toc_entry_schema = $toc_schema['oneOf'][1]['properties']['data']['properties']['entries']['items'];
mcp_assert( array( 'part' ) === $toc_entry_schema['properties']['kind']['enum'] && ! in_array( 'kind', $toc_entry_schema['required'], true ), 'Published-part markers must be explicit and optional.' );
mcp_assert( false === strpos( wp_json_encode( $toc_schema ), '"$ref"' ), 'TOC input should avoid provider-incompatible JSON Schema references.' );
mcp_assert( false === $toc_entry_schema['additionalProperties'], 'TOC entries should publish an exact closed object shape.' );
mcp_assert( 1 === $toc_entry_schema['properties']['target']['oneOf'][1]['properties']['page']['minimum'], 'TOC PDF targets should document one-based physical pages.' );
mcp_assert( array( 'author', 'editor', 'translator', 'compiler', 'contributor', 'corporate_author' ) === $toc_entry_schema['properties']['contributors']['items']['properties']['role']['enum'], 'TOC display credits should publish their closed role vocabulary.' );
mcp_assert( 'object' === $toc_entry_schema['properties']['children']['items']['type'], 'Nested TOC children should still be advertised as objects.' );
mcp_assert( false !== strpos( $toc_entry_schema['properties']['children']['description'], 'eight levels' ), 'Nested TOC children should document the server-enforced depth limit.' );
mcp_assert( mcp_schema_depth( $toc_schema ) <= 10, 'TOC tool schema should remain within strict provider nesting limits.' );
$patch_meta = $tools_by_name['library_update']['_meta']['net.iarf.free-library/patch-support'];
mcp_assert( $patch_meta === $tools_by_name['library_update']['_meta']['free-library/patch-support'], 'The neutral patch-support key should carry the same map as its retained legacy alias.' );
mcp_assert( isset( $tools_by_name['library_update']['_meta']['free-library/preview'], $tools_by_name['library_update']['_meta']['net.iarf.free-library/preview'] ), 'Mutation tools should publish the preview contract under both the neutral key and its legacy alias.' );
mcp_assert( 'unsupported' === $patch_meta['item']['status'], 'Item updates should be marked unsafe for partial payloads.' );
mcp_assert( 'unsupported' === $patch_meta['author']['status'], 'Author updates should be marked unsafe for partial payloads.' );
mcp_assert( 'supported' === $patch_meta['collection']['status'], 'Collection updates should be marked patch-safe.' );
mcp_assert( 'Only supplied collection metadata changes. Membership uses collection_membership; item_ids replacement is retired.' === $patch_meta['collection']['guidance'], 'Collection metadata patch guidance should retire replacement membership input.' );
mcp_assert( 'not_applicable' === $patch_meta['bookmark']['status'] && ! isset( $patch_meta['bookmark_toggle'] ), 'Explicit bookmark state is not an item patch and the toggle resource is retired.' );
$search_schema = $tools_by_name['library_search']['inputSchema'];
mcp_assert( array( 'resource', 'params', 'response' ) === array_keys( $search_schema['properties'] ), 'library_search should publish only its resource, params, and response envelope.' );
mcp_assert( true === $search_schema['properties']['params']['additionalProperties'], 'library_search should retain resource-specific provider filters.' );
mcp_assert( isset( $search_schema['properties']['params']['properties']['term'], $search_schema['properties']['params']['properties']['query'] ), 'library_search should publish both internal term and external query fields.' );
mcp_assert( false !== strpos( $search_schema['properties']['params']['description'], 'positive canonical IDs' ) && false === strpos( $search_schema['properties']['params']['description'], 'id=0' ), 'library_search documents canonical internal author IDs without retired text matches.' );

$update_schema = $tools_by_name['library_update']['inputSchema'];
$bookmark_schema = mcp_schema_variant_for_resource( $update_schema, 'bookmark' );
mcp_assert( ! in_array( 'bookmark_toggle', $update_schema['properties']['resource']['enum'], true ), 'The retired toggle must not remain in discovery.' );
mcp_assert( array( 'is_bookmarked' ) === $bookmark_schema['properties']['data']['required'] && false === $bookmark_schema['properties']['data']['additionalProperties'] && 'boolean' === $bookmark_schema['properties']['data']['properties']['is_bookmarked']['type'], 'Bookmark state has one exact required boolean field.' );
mcp_assert( in_array( 'item_patch', $update_schema['properties']['resource']['enum'], true ) && in_array( 'item_relations', $update_schema['properties']['resource']['enum'], true ) && in_array( 'item_activity', $update_schema['properties']['resource']['enum'], true ), 'library_update should advertise all bounded item command resources.' );
mcp_assert( 18 === count( $update_schema['oneOf'] ), 'library_update should publish per-resource branches for bounded commands and closed legacy resource groups.' );
$membership_schema = mcp_schema_variant_for_resource( $update_schema, 'collection_membership' );
$legacy_collection_schema = mcp_schema_variant_for_resource( $update_schema, 'collection' );
mcp_assert( in_array( 'collection_membership', $update_schema['properties']['resource']['enum'], true ), 'library_update should advertise collection_membership.' );
mcp_assert( is_array( $membership_schema ) && false === $membership_schema['additionalProperties'], 'Collection membership should have its own closed schema branch.' );
mcp_assert( array( 'resource', 'id', 'params', 'data', 'dry_run' ) === array_keys( $membership_schema['properties'] ), 'Collection membership should admit only its exact top-level envelope.' );
mcp_assert( array( 'resource', 'id', 'data' ) === $membership_schema['required'], 'Collection membership should require resource, id, and data.' );
mcp_assert( 'collection_membership' === $membership_schema['properties']['resource']['const'] && 'integer' === $membership_schema['properties']['id']['type'] && 1 === $membership_schema['properties']['id']['minimum'], 'Collection membership should require a positive integer collection ID.' );
mcp_assert( false === $membership_schema['properties']['params']['additionalProperties'] && 0 === $membership_schema['properties']['params']['maxProperties'], 'Collection membership should publish an empty query object.' );
$membership_data_schema = $membership_schema['properties']['data'];
mcp_assert( false === $membership_data_schema['additionalProperties'] && array( 'add_item_ids', 'remove_item_ids' ) === array_keys( $membership_data_schema['properties'] ), 'Collection membership data should admit only add/remove ID lists.' );
foreach ( array( 'add_item_ids', 'remove_item_ids' ) as $membership_field ) {
	$field_schema = $membership_data_schema['properties'][ $membership_field ];
	mcp_assert( 'array' === $field_schema['type'] && 200 === $field_schema['maxItems'] && 'integer' === $field_schema['items']['type'] && 1 === $field_schema['items']['minimum'], 'Collection membership should publish bounded positive integer lists: ' . $membership_field );
}
mcp_assert( array( array( 'required' => array( 'add_item_ids' ) ), array( 'required' => array( 'remove_item_ids' ) ) ) === $membership_data_schema['anyOf'], 'Collection membership should require at least one explicit intent list.' );
mcp_assert( false !== strpos( $membership_data_schema['description'], '200 supplied IDs total' ) && false !== strpos( $membership_data_schema['description'], 'before deduplication' ), 'Collection membership should describe its combined pre-deduplication limit.' );
mcp_assert( is_array( $legacy_collection_schema ) && ! in_array( 'collection_membership', $legacy_collection_schema['properties']['resource']['enum'], true ), 'The legacy update branch should exclude collection_membership.' );
mcp_assert( array( 'status' => 'supported', 'partialDataSafe' => true, 'mode' => 'explicit_direct_membership_intent', 'guidance' => 'Only named direct relationships change; omitted and child-collection membership is preserved. At most 200 supplied IDs per call. Preview validates intent only; it does not prove authority or changed counts.' ) === $patch_meta['collection_membership'], 'Collection membership patch support should publish the exact direct-intent guidance.' );
mcp_assert( 'bibliography' === $update_schema['oneOf'][3]['properties']['resource']['const'], 'Bibliography has its own revision-checked schema branch.' );
mcp_assert( false === $update_schema['oneOf'][3]['properties']['data']['additionalProperties'], 'Bibliography rejects unknown top-level fields.' );
mcp_assert( array( 'expected_revision' ) === $update_schema['oneOf'][3]['properties']['data']['required'], 'Bibliography requires the current revision.' );
$biblio_data = $update_schema['oneOf'][3]['properties']['data']['properties'];
mcp_assert( 50 === $biblio_data['relations']['maxItems'], 'Bibliography advertises the stored fifty-relation bound.' );
$biblio_relation = $biblio_data['relations']['items'];
mcp_assert( array( 'translation_of', 'edition_of', 'revision_of', 'excerpt_of', 'adaptation_of' ) === $biblio_relation['properties']['relation_type']['enum'], 'Bibliography advertises the exact directed relation vocabulary.' );
mcp_assert( array( 'relation_type', 'source_item_id' ) === $biblio_relation['required'], 'Bibliography requires an explicit type and source; the scope defaults to unknown like the service.' );
mcp_assert( 0 === $biblio_relation['properties']['source_version_id']['minimum'], 'Bibliography pins a Library version ID, never a provider hash.' );
mcp_assert( false !== strpos( $biblio_relation['properties']['source_version_id']['description'], 'provider hash' ), 'Bibliography warns that version pins are not checksums.' );
mcp_assert( 500 === $biblio_relation['properties']['source_citation']['maxLength'] && 500 === $biblio_relation['properties']['toc_citation']['maxLength'] && 1000 === $biblio_relation['properties']['scope_note']['maxLength'], 'Bibliography advertises the stored citation and scope-note bounds.' );
mcp_assert( 20 === $biblio_data['language_codes']['maxItems'] && true === $biblio_data['language_codes']['uniqueItems'], 'Bibliography advertises the bounded unique language list.' );
mcp_assert( '^[A-Za-z]{2,8}(?:-[A-Za-z0-9]{1,8})*$' === $biblio_data['language_codes']['items']['pattern'] && 35 === $biblio_data['language_codes']['items']['maxLength'], 'Bibliography advertises canonical BCP 47 language tags.' );
mcp_assert( 500 === $biblio_data['provenance']['properties']['prepared_by']['maxLength'] && 500 === $biblio_data['provenance']['properties']['supplied_by']['maxLength'] && 1000 === $biblio_data['provenance']['properties']['review_scope']['maxLength'], 'Bibliography advertises the stored provenance bounds.' );
mcp_assert( 500 === $biblio_data['provenance']['properties']['authorisation']['properties']['basis']['maxLength'] && 500 === $biblio_data['provenance']['properties']['authorisation']['properties']['evidence']['maxLength'], 'Bibliography advertises the stored authorisation bounds.' );
mcp_assert( 'item_patch' === $update_schema['oneOf'][0]['properties']['resource']['const'] && 'item_relations' === $update_schema['oneOf'][1]['properties']['resource']['const'] && 'item_activity' === $update_schema['oneOf'][2]['properties']['resource']['const'], 'New update schema branches should be deterministic and resource-specific.' );
mcp_assert( false === $update_schema['oneOf'][0]['properties']['data']['additionalProperties'], 'Item metadata patches should reject unknown fields.' );
mcp_assert( array( 'expected_revision' ) === $update_schema['oneOf'][0]['properties']['data']['required'], 'Item metadata patches should require the current revision.' );
mcp_assert( 1 === $update_schema['oneOf'][0]['properties']['data']['properties']['expected_revision']['minimum'], 'Item metadata patches should require a positive revision.' );
mcp_assert( 1 === $update_schema['oneOf'][0]['properties']['data']['properties']['title']['minLength'], 'Item metadata patches should reject an empty title.' );
foreach ( array( 'title', 'description', 'date_display', 'date_end', 'publisher', 'container_title', 'identifier_1', 'identifier_2', 'part_detail_1', 'part_detail_2', 'extent' ) as $item_patch_field ) {
    mcp_assert( 'string' === $update_schema['oneOf'][0]['properties']['data']['properties'][ $item_patch_field ]['type'], 'Item patch field should be advertised as a string: ' . $item_patch_field );
}
mcp_assert(
	'Optional explicit end date: YYYY-MM-DD or YYYY-MM-DD HH:MM:SS without a time zone; an empty string clears the field.'
		=== $update_schema['oneOf'][0]['properties']['data']['properties']['date_end']['description'],
	'MCP date_end schema publishes the exact supported endpoint and clear contract.'
);
$relation_schema = $update_schema['oneOf'][1]['properties']['data'];
foreach ( array_slice( $relation_schema['oneOf'], 0, 2 ) as $author_relation_schema ) {
    $credit_properties = $author_relation_schema['properties']['values']['items']['properties'];
    mcp_assert( 20 === $credit_properties['role']['maxLength'], 'Author roles must advertise the stored twenty-character boundary.' );
    if ( isset( $credit_properties['display_name'] ) ) mcp_assert( 255 === $credit_properties['display_name']['maxLength'], 'Print credits must advertise the stored 255-character boundary.' );
}
mcp_assert( false === $relation_schema['additionalProperties'], 'Relation commands should reject unknown top-level fields.' );
mcp_assert( array( 'expected_revision', 'family', 'mode', 'values' ) === $relation_schema['required'], 'Relation commands should require their complete command envelope.' );
mcp_assert( array( 'authors', 'taxonomies', 'collections' ) === $relation_schema['properties']['family']['enum'], 'Relation commands should advertise the finite relation families.' );
mcp_assert( array( 'replace', 'add', 'remove' ) === $relation_schema['properties']['mode']['enum'], 'Relation commands should advertise the finite relation modes.' );
mcp_assert( 500 === $relation_schema['properties']['values']['maxItems'], 'Relation commands should advertise the bounded value count.' );
mcp_assert( 3 === count( $relation_schema['oneOf'][0]['properties']['values']['items']['properties'] ), 'Author add/replace values should include author ID, role, and optional display name.' );
mcp_assert( ! isset( $relation_schema['oneOf'][1]['properties']['values']['items']['properties']['display_name'] ), 'Author removal values should omit display_name.' );
mcp_assert( array( 'taxonomy' ) === $relation_schema['oneOf'][2]['required'], 'Taxonomy relation commands should require their taxonomy selector.' );
mcp_assert( array( 'expected_revision' ) === $update_schema['oneOf'][2]['properties']['data']['required'], 'Activity commands should require only the current revision.' );
mcp_assert( false === $update_schema['oneOf'][2]['properties']['data']['additionalProperties'], 'Activity commands should reject metadata fields.' );
mcp_assert( false === $update_schema['oneOf'][0]['properties']['params']['additionalProperties'] && 0 === $update_schema['oneOf'][0]['properties']['params']['maxProperties'], 'New item commands should advertise an empty query object.' );
mcp_assert( 'item_highlight' === $update_schema['oneOf'][4]['properties']['resource']['const'] && 'highlight_settings' === $update_schema['oneOf'][5]['properties']['resource']['const'], 'Homepage highlight writes should publish distinct resource branches.' );
mcp_assert( false === $update_schema['oneOf'][4]['additionalProperties'] && false === $update_schema['oneOf'][5]['additionalProperties'], 'Homepage highlight writes should reject unknown top-level fields.' );
mcp_assert( array( 'highlighted' ) === $update_schema['oneOf'][4]['properties']['data']['required'] && false === $update_schema['oneOf'][4]['properties']['data']['additionalProperties'], 'Item highlight data should be exactly one boolean field.' );
mcp_assert( 1 === $update_schema['oneOf'][5]['properties']['data']['minProperties'] && false === $update_schema['oneOf'][5]['properties']['data']['additionalProperties'], 'Highlight settings should be a nonempty closed partial body.' );
mcp_assert( 1 === $update_schema['oneOf'][5]['properties']['data']['properties']['limit']['minimum'] && 24 === $update_schema['oneOf'][5]['properties']['data']['properties']['limit']['maximum'], 'Highlight settings should advertise the bounded display limit.' );
$update_generic_branch = mcp_schema_variant_for_resource( $update_schema, 'item' );
mcp_assert( is_array( $update_generic_branch ) && 'object' === $update_generic_branch['type'] && false === $update_generic_branch['additionalProperties'], 'Generic update variants should be complete object schemas.' );
foreach ( array( 'id', 'data', 'dry_run' ) as $update_shared_field ) {
    mcp_assert( isset( $update_generic_branch['properties'][ $update_shared_field ] ), 'Generic update variants should include the shared field: ' . $update_shared_field );
}
mcp_assert( array( 'resource', 'id', 'data' ) === $update_generic_branch['required'] && ! in_array( 'item_patch', $update_generic_branch['properties']['resource']['enum'], true ), 'Generic update variants should retain their resource discriminator and required ID.' );
foreach ( array( 'item_patch', 'item_relations', 'item_activity', 'bibliography' ) as $bounded_resource ) {
    $bounded_branch = mcp_schema_variant_for_resource( $update_schema, $bounded_resource );
    mcp_assert( is_array( $bounded_branch ) && 1 === $bounded_branch['properties']['id']['minimum'], 'Bounded update variants should require a positive ID: ' . $bounded_resource );
    mcp_assert( in_array( 'expected_revision', $bounded_branch['properties']['data']['required'], true ) && 1 === $bounded_branch['properties']['data']['properties']['expected_revision']['minimum'], 'Bounded update variants should preserve their exact revision payload: ' . $bounded_resource );
    mcp_assert( isset( $bounded_branch['properties']['dry_run'] ), 'Bounded update variants should retain optional dry_run: ' . $bounded_resource );
}
mcp_assert( array( 'resource', 'id', 'params', 'data', 'dry_run' ) === array_keys( $update_schema['oneOf'][4]['properties'] ) && array( 'resource', 'params', 'data', 'dry_run' ) === array_keys( $update_schema['oneOf'][5]['properties'] ), 'Highlight update variants should remain closed to their existing fields.' );
mcp_assert( mcp_schema_depth( $update_schema ) <= 10, 'The update schema should remain within strict provider nesting limits.' );
mcp_assert( 'supported' === $patch_meta['item_patch']['status'] && 'supported' === $patch_meta['item_relations']['status'] && 'not_applicable' === $patch_meta['item_activity']['status'], 'Patch metadata should describe the three item commands accurately.' );
mcp_assert( false !== strpos( $patch_meta['item_activity']['guidance'], 'never automatically retried' ), 'Activity patch metadata should warn about repeat and retry semantics.' );

$normalized_item_patch = Free_Library_Item_Command_Service::normalize_patch( array(
    'expected_revision' => 5,
    'title'            => 'Updated title',
    'description'      => '<p>Updated description.</p>',
    'extent'           => '42 pages',
) );
mcp_assert( array( 'expected_revision' => 5, 'title' => 'Updated title', 'description' => '<p>Updated description.</p>', 'extent' => '42 pages' ) === $normalized_item_patch, 'MCP item_patch normalization should preserve the canonical bounded metadata body.' );
foreach ( array(
    array( 'expected_revision' => 5, 'title' => '' ),
    array( 'expected_revision' => 5, 'title' => null ),
    array( 'expected_revision' => 5, 'unknown' => 'value' ),
    array( 'expected_revision' => 5, 'description' => null ),
    array( 'expected_revision' => 0 ),
    array( 'title' => 'Missing revision' ),
) as $invalid_item_patch ) {
    $normalized_invalid_patch = Free_Library_Item_Command_Service::normalize_patch( $invalid_item_patch );
    mcp_assert( is_wp_error( $normalized_invalid_patch ), 'Invalid item_patch input should be rejected by the shared normalizer.' );
}
$normalized_author_relations = Free_Library_Item_Command_Service::normalize_relations( array(
    'expected_revision' => 5,
    'family'            => 'authors',
    'mode'              => 'add',
    'values'            => array( array( 'author_id' => 12, 'display_name' => null ) ),
) );
mcp_assert( array( 'expected_revision' => 5, 'family' => 'authors', 'mode' => 'add', 'values' => array( array( 'author_id' => 12, 'role' => 'author', 'display_name' => null ) ) ) === $normalized_author_relations, 'Author relation normalization should supply the default role and preserve nullable display names.' );
$normalized_taxonomy_relations = Free_Library_Item_Command_Service::normalize_relations( array( 'expected_revision' => 5, 'family' => 'taxonomies', 'mode' => 'replace', 'taxonomy' => 'content_category', 'values' => array( 3, 4 ) ) );
mcp_assert( 'content_category' === $normalized_taxonomy_relations['taxonomy'] && array( 3, 4 ) === $normalized_taxonomy_relations['values'], 'Taxonomy relation normalization should retain the supported category selector and positive IDs.' );
$normalized_collection_relations = Free_Library_Item_Command_Service::normalize_relations( array( 'expected_revision' => 5, 'family' => 'collections', 'mode' => 'remove', 'values' => array( 8 ) ) );
mcp_assert( array( 8 ) === $normalized_collection_relations['values'] && ! array_key_exists( 'taxonomy', $normalized_collection_relations ), 'Collection relation normalization should use scalar positive IDs without a taxonomy alias.' );
foreach ( array(
    array( 'expected_revision' => 5, 'family' => 'bad', 'mode' => 'replace', 'values' => array() ),
    array( 'expected_revision' => 5, 'family' => 'authors', 'mode' => 'remove', 'values' => array( array( 'author_id' => 12, 'display_name' => 'forbidden' ) ) ),
    array( 'expected_revision' => 5, 'family' => 'collections', 'mode' => 'add', 'taxonomy' => 'content_category', 'values' => array( 8 ) ),
    array( 'expected_revision' => 5, 'family' => 'taxonomies', 'mode' => 'replace', 'values' => array( 3 ) ),
    array( 'expected_revision' => 5, 'family' => 'authors', 'mode' => 'add', 'values' => array( array( 'author_id' => 12 ), array( 'author_id' => 12 ) ) ),
) as $invalid_relations ) {
    mcp_assert( is_wp_error( Free_Library_Item_Command_Service::normalize_relations( $invalid_relations ) ), 'Invalid item_relations input should be rejected by the shared normalizer.' );
}
mcp_assert( array( 'expected_revision' => 5 ) === Free_Library_Item_Activity_Command::normalize( array( 'expected_revision' => 5 ) ), 'item_activity normalization should preserve its exact revision-only body.' );
mcp_assert( is_wp_error( Free_Library_Item_Activity_Command::normalize( array( 'expected_revision' => 5, 'title' => 'forbidden' ) ) ), 'item_activity should reject metadata fields.' );

$normalized_membership = Free_Library_Collection_Membership_Service::normalize( array(
	'add_item_ids'    => array( 9, 3, 9 ),
	'remove_item_ids' => array( 12, 10 ),
) );
mcp_assert( array( 'add_item_ids' => array( 3, 9 ), 'remove_item_ids' => array( 10, 12 ) ) === $normalized_membership, 'Collection membership normalization should sort and deduplicate each intent list.' );
mcp_assert( array( 'add_item_ids' => array(), 'remove_item_ids' => array() ) === Free_Library_Collection_Membership_Service::normalize( array( 'add_item_ids' => array() ) ), 'An explicit empty membership list should normalize to an authorized no-op intent.' );
mcp_assert( is_wp_error( Free_Library_Collection_Membership_Service::normalize( array() ) ), 'An empty membership object should be rejected.' );

$manifest = $server->get_capability_manifest();
mcp_assert( '4' === $manifest['contract_version'], 'The MCP tool contract version identifies the compact-read and bounded-contract revision.' );
mcp_assert( 1 === preg_match( '/^[a-f0-9]{64}$/', $manifest['tool_schema_hash'] ), 'The MCP tool contract hash should be a SHA-256 digest.' );
mcp_assert( true === $manifest['features']['canonical_toc_authors'], 'Canonical TOC author IDs should be advertised from the current TOC schema.' );
mcp_assert( true === $manifest['features']['safe_item_patch'] && true === $manifest['features']['item_relation_commands'] && true === $manifest['features']['isolated_item_activity'] && false === $manifest['features']['derived_document_operations'], 'Current item command resources should be advertised while derived document operations remain unavailable.' );
mcp_assert( true === $manifest['features']['collection_shortcodes'], 'Collection shortcode support should be advertised in the MCP capability manifest.' );
mcp_assert( true === $manifest['features']['homepage_highlights'], 'Homepage highlights should be advertised only when all read and write definitions are exposed.' );
mcp_assert( true === $manifest['features']['item_file_commands'], 'Bounded item file commands should be advertised only when all four upload action branches are exposed.' );
mcp_assert( true === $manifest['features']['epub_file_commands'], 'The EPUB attach command should be advertised from the current upload schema.' );
mcp_assert( true === $manifest['features']['file_trash_commands'], 'Trash, restore, purge, and EPUB replacement commands should be advertised only with the complete service and REST route set.' );
mcp_assert( true === $manifest['features']['reader_file_withdrawal'], 'Reader withdrawal should be advertised with both upload actions and the complete service contract.' );
$trash_route_key = 'free-library/v1/items/(?P<id>[\\d]+)/files/trash';
mcp_assert( isset( $GLOBALS['mcp_test_routes'][ $trash_route_key ] ) && 2 === count( $GLOBALS['mcp_test_routes'][ $trash_route_key ] ), 'The trash route should register both GET and POST endpoints.' );
$saved_trash_route = $GLOBALS['mcp_test_routes'][ $trash_route_key ];
unset( $GLOBALS['mcp_test_routes'][ $trash_route_key ] );
$missing_trash_route_manifest = ( new Free_Library_MCP_Server() )->get_capability_manifest();
mcp_assert( false === $missing_trash_route_manifest['features']['file_trash_commands'], 'The file-trash capability must stay false while its REST route is unavailable.' );
$GLOBALS['mcp_test_routes'][ $trash_route_key ] = $saved_trash_route;
$same_manifest_server = new MCP_Test_Integration_Server();
mcp_assert( $manifest === $same_manifest_server->get_capability_manifest(), 'Equivalent server instances should expose the same manifest.' );
$altered_manifest = ( new MCP_Test_Altered_Tool_Server() )->get_capability_manifest();
mcp_assert( $manifest['tool_schema_hash'] !== $altered_manifest['tool_schema_hash'], 'A changed tool definition should change the schema hash.' );
$stale_manifest = $manifest;
$stale_manifest['tool_schema_hash'] = str_repeat( '0', 64 );
mcp_assert( $stale_manifest !== $server->get_capability_manifest(), 'A deliberately stale cached manifest should detect a current schema difference.' );

// The translation-run tool is listed only for an enabled editor or administrator actor.
$GLOBALS['mcp_test_translation_runs'] = false;
$option_off_tools = ( new Free_Library_MCP_Server() )->get_tools();
mcp_assert( ! in_array( 'library_translation_runs', array_column( $option_off_tools, 'name' ), true ), 'The translation-run tool is absent when its option is off.' );
mcp_assert( $manifest['tool_schema_hash'] === ( new Free_Library_MCP_Server() )->get_capability_manifest()['tool_schema_hash'], 'The tool schema hash does not vary with the translation-run option.' );
$GLOBALS['mcp_test_translation_runs'] = true;
$GLOBALS['mcp_test_approved'] = false;
$unauthorised_tools = ( new Free_Library_MCP_Server() )->get_tools();
mcp_assert( ! in_array( 'library_translation_runs', array_column( $unauthorised_tools, 'name' ), true ), 'The translation-run tool is absent for a caller who is not an editor or administrator.' );
mcp_assert( ! in_array( 'library_translation_review', array_column( $unauthorised_tools, 'name' ), true ), 'The translation-review tool is absent for a caller who is not an editor or administrator.' );
mcp_assert( $manifest['tool_schema_hash'] === ( new Free_Library_MCP_Server() )->get_capability_manifest()['tool_schema_hash'], 'The tool schema hash does not vary with the actor listing.' );
$hidden_review = $server->handle_post(
    mcp_request(
        array(
            'jsonrpc' => '2.0',
            'id'      => 'review-hidden',
            'method'  => 'tools/call',
            'params'  => array( 'name' => 'library_translation_review', 'arguments' => array( 'action' => 'summary' ) ),
        )
    )
);
$hidden_review_result = $hidden_review->get_data()['result'];
mcp_assert( true === $hidden_review_result['isError'] && false !== strpos( $hidden_review_result['content'][0]['text'], 'review_forbidden' ), 'A hidden review tool is refused before dispatch.' );
$GLOBALS['mcp_test_approved'] = true;
$GLOBALS['mcp_test_review_enabled'] = false;
$not_ready_review_tools = ( new Free_Library_MCP_Server() )->get_tools();
mcp_assert( ! in_array( 'library_translation_review', array_column( $not_ready_review_tools, 'name' ), true ), 'The translation-review tool is absent while the provider is not ready.' );
mcp_assert( $manifest['tool_schema_hash'] === ( new Free_Library_MCP_Server() )->get_capability_manifest()['tool_schema_hash'], 'The tool schema hash does not vary with provider readiness.' );
$GLOBALS['mcp_test_review_enabled'] = true;

// Translation-run results are one data-only text part in every outcome.
$GLOBALS['mcp_test_rest_error'] = new WP_Error( 'translation_protocol_changed', 'The translation protocol changed. Start a new run.', array( 'status' => 409 ) );
$translation_error = $server->handle_post(
    mcp_request(
        array(
            'jsonrpc' => '2.0',
            'id'      => 'translation-error',
            'method'  => 'tools/call',
            'params'  => array( 'name' => 'library_translation_runs', 'arguments' => array( 'action' => 'status', 'run' => 'run-123' ) ),
        )
    )
);
$GLOBALS['mcp_test_rest_error'] = null;
$translation_error_result = $translation_error->get_data()['result'];
mcp_assert( true === $translation_error_result['isError'] && ! isset( $translation_error_result['structuredContent'] ), 'Translation-run errors are data-only with isError.' );
mcp_assert( array( 'error' => 'translation_protocol_changed', 'message' => 'The translation protocol changed. Start a new run.', 'status' => 409 ) === json_decode( $translation_error_result['content'][0]['text'], true ), 'Translation-run errors use the error/message/status shape.' );

$translation_invalid = $server->handle_post(
    mcp_request(
        array(
            'jsonrpc' => '2.0',
            'id'      => 'translation-invalid',
            'method'  => 'tools/call',
            'params'  => array( 'name' => 'library_translation_runs', 'arguments' => array( 'action' => 'status' ) ),
        )
    )
);
$translation_invalid_result = $translation_invalid->get_data()['result'];
$translation_invalid_body   = json_decode( $translation_invalid_result['content'][0]['text'], true );
mcp_assert( true === $translation_invalid_result['isError'] && 'free_library_mcp_invalid_arguments' === $translation_invalid_body['error'] && 400 === $translation_invalid_body['status'], 'Translation-run argument errors use the same data-only error shape.' );

$translation_preview = $server->handle_post(
    mcp_request(
        array(
            'jsonrpc' => '2.0',
            'id'      => 'translation-preview-read',
            'method'  => 'tools/call',
            'params'  => array( 'name' => 'library_preview', 'arguments' => array( 'tool' => 'library_translation_runs', 'arguments' => array( 'action' => 'status', 'run' => 'run-123' ) ) ),
        )
    )
);
mcp_assert( true === $translation_preview->get_data()['result']['isError'], 'Only a translation-run start can be previewed.' );

// The tool forwards each operation's exact body and query.
$translation_forwarding_cases = array(
	array(
		'arguments' => array(
			'action'          => 'start',
			'item_ids'        => array( 3, 4 ),
			'target_language' => 'pl',
			'source_language' => 'en',
			'max_units'       => 4,
			'claim'           => false,
			'idempotency_key' => 'mcp-start-2',
		),
		'body'      => array(
			'item_ids'          => array( 3, 4 ),
			'target_language'   => 'pl',
			'submit_for_review' => false,
			'claim'             => false,
			'idempotency_key'   => 'mcp-start-2',
			'source_language'   => 'en',
			'max_units'         => 4,
			'ending'            => 'draft',
		),
	),
	array(
		'arguments' => array(
			'action'                  => 'start',
			'selector'                => array( 'states' => array( 'missing' ), 'limit' => 10 ),
			'cursor'                  => 'c4.abc',
			'pass'                    => 'translate',
			'replace_person_version'  => true,
			'target_language'         => 'pl',
			'idempotency_key'         => 'mcp-start-selector',
			'claim'                   => false,
		),
		'body'      => array(
			'target_language'        => 'pl',
			'submit_for_review'      => false,
			'claim'                  => false,
			'idempotency_key'        => 'mcp-start-selector',
			'ending'                 => 'draft',
			'selector'               => array( 'states' => array( 'missing' ), 'limit' => 10 ),
			'cursor'                 => 'c4.abc',
			'pass'                   => 'translate',
			'replace_person_version' => true,
		),
	),
	array(
		'arguments' => array(
			'action'            => 'start',
			'item_ids'          => array( 5 ),
			'target_language'   => 'pl',
			'submit_for_review' => true,
			'idempotency_key'   => 'mcp-start-review',
		),
		'body'      => array(
			'item_ids'          => array( 5 ),
			'target_language'   => 'pl',
			'submit_for_review' => true,
			'claim'             => true,
			'idempotency_key'   => 'mcp-start-review',
			'ending'            => 'review',
		),
	),
	array(
		'arguments' => array(
			'action'              => 'claim',
			'run'                 => 'run-123',
			'known_manifest_hash' => str_repeat( 'c', 64 ),
		),
		'body'      => array( 'known_manifest_hash' => str_repeat( 'c', 64 ) ),
	),
	array(
		'arguments' => array(
			'action' => 'claim',
			'run'    => 'run-123',
		),
		'body'      => array(),
	),
	array(
		'arguments' => array(
			'action'              => 'get_batch',
			'run'                 => 'run-123',
			'batch'               => 7,
			'lease_token'         => str_repeat( 'a', 64 ),
			'known_manifest_hash' => str_repeat( 'd', 64 ),
		),
		'body'      => array(
			'lease_token'         => str_repeat( 'a', 64 ),
			'known_manifest_hash' => str_repeat( 'd', 64 ),
		),
	),
	array(
		'arguments' => array(
			'action'      => 'submit',
			'run'         => 'run-123',
			'batch'       => 7,
			'lease_token' => str_repeat( 'a', 64 ),
			'result'      => array(
				'kind'  => 'library_item_metadata_translation',
				'items' => array(),
			),
			'claim_next'  => false,
		),
		'body'      => array(
			'lease_token' => str_repeat( 'a', 64 ),
			'result'      => array(
				'kind'  => 'library_item_metadata_translation',
				'items' => array(),
			),
			'claim_next'  => false,
		),
	),
	array(
		'arguments' => array(
			'action'      => 'submit',
			'run'         => 'run-123',
			'batch'       => 7,
			'lease_token' => str_repeat( 'b', 64 ),
			'result'      => array(
				'result' => array(
					'kind'  => 'library_item_metadata_translation',
					'items' => array(),
				),
			),
		),
		'body'      => array(
			'lease_token' => str_repeat( 'b', 64 ),
			'result'      => array(
				'result' => array(
					'kind'  => 'library_item_metadata_translation',
					'items' => array(),
				),
			),
		),
	),
	array(
		'arguments' => array(
			'action' => 'status',
			'run'    => 'run-123',
			'detail' => true,
		),
		'query'     => array( 'detail' => true ),
	),
	array(
		'arguments' => array(
			'action'          => 'overview',
			'target_language' => 'pl',
		),
		'query'     => array( 'target_language' => 'pl' ),
	),
	array(
		'arguments' => array(
			'action'                 => 'overview',
			'target_language'        => 'pl',
			'source_language'        => 'de',
			'selector'               => array( 'states' => array( 'missing' ) ),
			'pass'                   => 'translate',
			'replace_person_version' => false,
		),
		'query'     => array(
			'target_language'        => 'pl',
			'source_language'        => 'de',
			'selector'               => array( 'states' => array( 'missing' ) ),
			'pass'                   => 'translate',
			'replace_person_version' => false,
		),
	),
	array(
		'arguments' => array(
			'action'   => 'list',
			'page'     => 2,
			'per_page' => 10,
			'all'      => true,
		),
		'query'     => array(
			'page'     => 2,
			'per_page' => 10,
			'all'      => true,
		),
	),
);
foreach ( $translation_forwarding_cases as $forwarding_case ) {
	$forwarding_response = $server->handle_post(
		mcp_request(
			array(
				'jsonrpc' => '2.0',
				'id'      => 'translation-forwarding',
				'method'  => 'tools/call',
				'params'  => array( 'name' => 'library_translation_runs', 'arguments' => $forwarding_case['arguments'] ),
			)
		)
	);
	$forwarding_result = $forwarding_response->get_data()['result'];
	$forwarding_data   = json_decode( (string) $forwarding_result['content'][0]['text'], true );
	$label             = (string) $forwarding_case['arguments']['action'];
	mcp_assert( false === $forwarding_result['isError'], 'The translation-run ' . $label . ' call should succeed.' );
	if ( array_key_exists( 'body', $forwarding_case ) ) {
		mcp_assert( $forwarding_case['body'] === $forwarding_data['body'], 'The translation-run ' . $label . ' call should forward its exact REST body.' );
		mcp_assert( ! isset( $GLOBALS['mcp_test_last_internal_request']->get_json_params()['dry_run'] ), 'The translation-run ' . $label . ' call should never forward dry_run.' );
	}
	if ( array_key_exists( 'query', $forwarding_case ) ) {
		mcp_assert( $forwarding_case['query'] === $forwarding_data['query'], 'The translation-run ' . $label . ' call should forward its exact REST query.' );
	}
}

// dry_run=false is accepted everywhere; only a start previews.
$dry_off_arguments = array(
	'start'     => array( 'item_ids' => array( 3 ), 'target_language' => 'pl', 'idempotency_key' => 'mcp-dry-1' ),
	'overview'  => array( 'target_language' => 'pl' ),
	'status'    => array( 'run' => 'run-123' ),
	'claim'     => array( 'run' => 'run-123' ),
	'get_batch' => array( 'run' => 'run-123', 'batch' => 7, 'lease_token' => str_repeat( 'a', 64 ) ),
	'renew'     => array( 'run' => 'run-123', 'batch' => 7, 'lease_token' => str_repeat( 'a', 64 ) ),
	'release'   => array( 'run' => 'run-123', 'batch' => 7, 'lease_token' => str_repeat( 'a', 64 ) ),
	'submit'    => array( 'run' => 'run-123', 'batch' => 7, 'lease_token' => str_repeat( 'a', 64 ), 'result' => array( 'kind' => 'library_item_metadata_translation', 'items' => array() ) ),
	'cancel'    => array( 'run' => 'run-123' ),
);
foreach ( $dry_off_arguments as $dry_action => $dry_arguments ) {
	$dry_arguments['action']  = $dry_action;
	$dry_arguments['dry_run'] = false;
	$dry_off                  = $server->handle_post(
		mcp_request(
			array(
				'jsonrpc' => '2.0',
				'id'      => 'translation-dry-off-' . $dry_action,
				'method'  => 'tools/call',
				'params'  => array( 'name' => 'library_translation_runs', 'arguments' => $dry_arguments ),
			)
		)
	);
	$dry_off_result = $dry_off->get_data()['result'];
	$dry_off_data   = json_decode( (string) $dry_off_result['content'][0]['text'], true );
	mcp_assert( false === $dry_off_result['isError'], 'dry_run=false is accepted on ' . $dry_action . '.' );
	mcp_assert( ! isset( $dry_off_data['body']['dry_run'] ) && ! isset( $dry_off_data['query']['dry_run'] ), 'dry_run=false is ignored on ' . $dry_action . '.' );
}
$dry_on = $server->handle_post(
	mcp_request(
		array(
			'jsonrpc' => '2.0',
			'id'      => 'translation-dry-on',
			'method'  => 'tools/call',
			'params'  => array( 'name' => 'library_translation_runs', 'arguments' => array( 'action' => 'claim', 'run' => 'run-123', 'dry_run' => true ) ),
		)
	)
);
mcp_assert( true === $dry_on->get_data()['result']['isError'] && 'free_library_mcp_invalid_arguments' === json_decode( (string) $dry_on->get_data()['result']['content'][0]['text'], true )['error'], 'dry_run=true stays start-only.' );

// A bounded run error keeps its detail beside the error shape.
$GLOBALS['mcp_test_rest_error'] = new WP_Error(
	'translation_no_batch_available',
	'No translation batch is available.',
	array(
		'status'      => 409,
		'counts'      => array( 'total' => 3, 'pending' => 0 ),
		'retry_at'    => '2026-11-15 12:00:00',
		'next_action' => 'claim',
	)
);
$detail_error = $server->handle_post(
	mcp_request(
		array(
			'jsonrpc' => '2.0',
			'id'      => 'translation-detail-error',
			'method'  => 'tools/call',
			'params'  => array( 'name' => 'library_translation_runs', 'arguments' => array( 'action' => 'claim', 'run' => 'run-123' ) ),
		)
	)
);
$GLOBALS['mcp_test_rest_error'] = null;
$detail_error_result = $detail_error->get_data()['result'];
mcp_assert(
	array(
		'error'       => 'translation_no_batch_available',
		'message'     => 'No translation batch is available.',
		'status'      => 409,
		'counts'      => array( 'total' => 3, 'pending' => 0 ),
		'retry_at'    => '2026-11-15 12:00:00',
		'next_action' => 'claim',
	) === json_decode( (string) $detail_error_result['content'][0]['text'], true ),
	'A translation-run error keeps counts, retry_at and next_action beside error, message and status.'
);
$GLOBALS['mcp_test_rest_error'] = new WP_Error( 'translation_result_invalid', 'The translation result does not match the protocol.', array( 'status' => 400, 'reasons' => array( 'A title is empty.' ) ) );
$reason_error = $server->handle_post(
	mcp_request(
		array(
			'jsonrpc' => '2.0',
			'id'      => 'translation-reason-error',
			'method'  => 'tools/call',
			'params'  => array( 'name' => 'library_translation_runs', 'arguments' => array( 'action' => 'claim', 'run' => 'run-123' ) ),
		)
	)
);
$GLOBALS['mcp_test_rest_error'] = null;
mcp_assert( array( 'A title is empty.' ) === json_decode( (string) $reason_error->get_data()['result']['content'][0]['text'], true )['reasons'], 'A translation-run validation error keeps its bounded reasons.' );

// The OAuth step-up challenge rides on this tool's results too.
$denial_server = new MCP_Test_Denial_Server();
$data_denial   = $denial_server->expose_denial_result( new Free_Library_MCP_Connect_Denial( 403, 'Bearer realm="library", error="insufficient_scope"' ), true );
mcp_assert( true === $data_denial['isError'] && ! isset( $data_denial['structuredContent'] ) && 'free_library_mcp_authorization_required' === json_decode( (string) $data_denial['content'][0]['text'], true )['error'], 'A data-only denial keeps the compact error shape.' );
mcp_assert( array( 'mcp/www_authenticate' => array( 'Bearer realm="library", error="insufficient_scope"' ) ) === ( $data_denial['_meta'] ?? null ), 'The translation-run denial keeps the OAuth step-up challenge.' );
$plain_denial = $denial_server->expose_denial_result( new Free_Library_MCP_Connect_Denial( 503 ), false );
mcp_assert( ! isset( $plain_denial['_meta'] ) && isset( $plain_denial['structuredContent'] ), 'A denial without a challenge adds no step-up meta.' );

// An unexpected exception never logs the raw lease token.
$GLOBALS['mcp_test_actions']    = array();
$GLOBALS['mcp_test_rest_throw'] = new RuntimeException( 'fixture failure' );
$raw_token                      = str_repeat( 'e', 64 );
$server->handle_post(
	mcp_request(
		array(
			'jsonrpc' => '2.0',
			'id'      => 'translation-exception',
			'method'  => 'tools/call',
			'params'  => array( 'name' => 'library_translation_runs', 'arguments' => array( 'action' => 'renew', 'run' => 'run-123', 'batch' => 7, 'lease_token' => $raw_token ) ),
		)
	)
);
$GLOBALS['mcp_test_rest_throw'] = null;
$exception_arguments            = null;
foreach ( $GLOBALS['mcp_test_actions'] as $recorded_action ) {
	if ( 'free_library_mcp_execution_exception' === $recorded_action[0] ) {
		$exception_arguments = $recorded_action[1][2] ?? null;
	}
}
mcp_assert( is_array( $exception_arguments ) && true === ( $exception_arguments['redacted'] ?? null ) && 'library_translation_runs' === ( $exception_arguments['tool'] ?? null ) && 'renew' === ( $exception_arguments['action'] ?? null ) && ! isset( $exception_arguments['lease_token'] ), 'The execution-exception action receives only the redacted tool/action/error summary.' );
mcp_assert( false === strpos( (string) json_encode( $exception_arguments ), $raw_token ), 'The execution-exception action never receives the raw lease token.' );

$initialize = $server->handle_post(
    mcp_request(
        array(
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'initialize',
            'params' => array( 'protocolVersion' => '2025-06-18', 'capabilities' => array(), 'clientInfo' => array( 'name' => 'test', 'version' => '1' ) ),
        ),
        null
    )
);
mcp_assert( 200 === $initialize->get_status(), 'Initialize should succeed.' );
mcp_assert( '2025-06-18' === $initialize->get_data()['result']['protocolVersion'], 'Initialize should negotiate a supported requested protocol.' );
mcp_assert( false === $initialize->get_data()['result']['capabilities']['tools']['listChanged'], 'Tool list should be stable.' );
mcp_assert( false !== strpos( $initialize->get_data()['result']['instructions'], 'library_search' ), 'Initialize should include server instructions.' );
mcp_assert( false !== strpos( $initialize->get_data()['result']['instructions'], 'library_shortcode' ) && false !== strpos( $initialize->get_data()['result']['instructions'], '90vw' ) && false !== strpos( strtolower( $initialize->get_data()['result']['instructions'] ), 'refresh tools/list' ), 'Initialize should describe library_shortcode width and client contract refresh.' );
mcp_assert( false !== strpos( $initialize->get_data()['result']['instructions'], 'Use library_update resource=collection_membership with collection id and explicit add_item_ids/remove_item_ids to change direct members; metadata resource=collection rejects item_ids. A filtered collection read is never a replacement set.' ), 'Initialize instructions should describe the exact collection membership contract.' );
mcp_assert( $manifest === $initialize->get_data()['result']['_meta']['net.iarf.free-library/contract'], 'Legacy initialize should expose the current contract manifest.' );

$fallback_initialize = $server->handle_post(
    mcp_request(
        array(
            'jsonrpc' => '2.0',
            'id' => 11,
            'method' => 'initialize',
            'params' => array( 'protocolVersion' => '2024-11-05' ),
        ),
        null
    )
);
mcp_assert( '2025-11-25' === $fallback_initialize->get_data()['result']['protocolVersion'], 'Unsupported initialize revisions should negotiate the latest stable revision.' );

$modern_initialize = $server->handle_post(
    mcp_modern_request(
        array( 'jsonrpc' => '2.0', 'id' => 'modern-initialize', 'method' => 'initialize', 'params' => array( 'protocolVersion' => '2026-07-28' ) ),
        'initialize'
    )
);
mcp_assert( 200 === $modern_initialize->get_status(), 'A transitional July-shaped initialize should remain on the legacy compatibility path.' );
mcp_assert( '2025-11-25' === $modern_initialize->get_data()['result']['protocolVersion'], 'A July-shaped initialize should negotiate down to the newest legacy revision.' );
mcp_assert( ! isset( $modern_initialize->get_data()['result']['resultType'] ), 'Legacy initialize responses must not be modernized.' );

$bare_july_initialize = $server->handle_post(
    mcp_request(
        array( 'jsonrpc' => '2.0', 'id' => 'bare-july-initialize', 'method' => 'initialize', 'params' => array( 'protocolVersion' => '2026-07-28' ) ),
        null
    )
);
mcp_assert( 200 === $bare_july_initialize->get_status(), 'A bare July initialize should be treated as a legacy compatibility negotiation.' );
mcp_assert( '2025-11-25' === $bare_july_initialize->get_data()['result']['protocolVersion'], 'A bare July initialize should negotiate down to the newest legacy revision.' );

$legacy_with_routing_headers = mcp_request( array( 'jsonrpc' => '2.0', 'id' => 'legacy-routing-headers', 'method' => 'ping' ), '2025-11-25' );
$legacy_with_routing_headers->set_header( 'Mcp-Method', 'ping' );
$legacy_with_routing_headers->set_header( 'Mcp-Name', 'ignored-on-legacy' );
$legacy_with_routing_headers_result = $server->handle_post( $legacy_with_routing_headers );
mcp_assert( 200 === $legacy_with_routing_headers_result->get_status(), 'Legacy requests must not become modern solely because routing headers are present.' );
mcp_assert( is_object( $legacy_with_routing_headers_result->get_data()['result'] ), 'Legacy routing-header requests must retain legacy response shapes.' );

$modern_discover = $server->handle_post(
    mcp_modern_request(
        array( 'jsonrpc' => '2.0', 'id' => 'discover', 'method' => 'server/discover' ),
        'server/discover'
    )
);
$modern_discover_result = $modern_discover->get_data()['result'];
mcp_assert( 200 === $modern_discover->get_status(), 'Modern server/discover should succeed.' );
mcp_assert( 'complete' === $modern_discover_result['resultType'], 'Modern discovery should be a complete result.' );
mcp_assert( array( '2026-07-28' ) === $modern_discover_result['supportedVersions'], 'Discovery should advertise only per-request protocol revisions; legacy revisions use initialize fallback.' );
mcp_assert( false === $modern_discover_result['capabilities']['tools']['listChanged'], 'Modern discovery should advertise stable tools.' );
mcp_assert( false === $modern_discover_result['capabilities']['resources']['listChanged'], 'Modern discovery should advertise stable resources.' );
mcp_assert( false === $modern_discover_result['capabilities']['prompts']['listChanged'], 'Modern discovery should advertise stable prompts.' );
mcp_assert( 'free-library' === $modern_discover_result['_meta']['io.modelcontextprotocol/serverInfo']['name'], 'Modern discovery should identify the Free Library server.' );
mcp_assert( '1.6.1' === $modern_discover_result['_meta']['io.modelcontextprotocol/serverInfo']['version'], 'Modern discovery should expose the server version.' );
mcp_assert( false === strpos( (string) $modern_discover_result['_meta']['io.modelcontextprotocol/serverInfo']['title'], 'IARF' ), 'The MCP server title should stay product-neutral.' );
mcp_assert( false === strpos( (string) $modern_discover_result['instructions'], 'IARF' ), 'The MCP instructions should stay product-neutral.' );
mcp_assert( $manifest === $modern_discover_result['_meta']['net.iarf.free-library/contract'], 'Modern discovery should expose the current contract manifest.' );
mcp_assert( 300000 === $modern_discover_result['ttlMs'] && 'private' === $modern_discover_result['cacheScope'], 'Modern discovery should advertise a finite private cache hint.' );
mcp_assert( false !== strpos( $modern_discover_result['instructions'], 'library_search' ), 'Modern discovery should retain server instructions.' );
mcp_assert( false !== strpos( $modern_discover_result['instructions'], 'Use library_update resource=collection_membership with collection id and explicit add_item_ids/remove_item_ids to change direct members; metadata resource=collection rejects item_ids. A filtered collection read is never a replacement set.' ), 'Modern discovery should describe the exact collection membership contract.' );

$modern_tools = $server->handle_post( mcp_modern_request( array( 'jsonrpc' => '2.0', 'id' => 'modern-tools', 'method' => 'tools/list' ), 'tools/list' ) );
$modern_tools_result = $modern_tools->get_data()['result'];
mcp_assert( 'complete' === $modern_tools_result['resultType'], 'Modern tools/list should be a complete result.' );
mcp_assert( 300000 === $modern_tools_result['ttlMs'] && 'private' === $modern_tools_result['cacheScope'], 'Modern tools/list should advertise a private cache hint.' );
mcp_assert( 'free-library' === $modern_tools_result['_meta']['io.modelcontextprotocol/serverInfo']['name'], 'Every modern result should carry server identity metadata.' );
mcp_assert( $manifest === $modern_tools_result['_meta']['net.iarf.free-library/contract'], 'Modern tools/list should expose the current contract manifest.' );
$legacy_tools = $server->handle_post( mcp_request( array( 'jsonrpc' => '2.0', 'id' => 'legacy-tools', 'method' => 'tools/list' ) ) );
mcp_assert( $manifest === $legacy_tools->get_data()['result']['_meta']['net.iarf.free-library/contract'], 'Legacy tools/list should expose the current contract manifest.' );
mcp_assert( wp_json_encode( $modern_tools_result['tools'] ) === wp_json_encode( $legacy_tools->get_data()['result']['tools'] ), 'A fresh tools/list should return the current authoritative definitions.' );

$modern_resources = $server->handle_post( mcp_modern_request( array( 'jsonrpc' => '2.0', 'id' => 'modern-resources', 'method' => 'resources/list' ), 'resources/list' ) );
mcp_assert( 'complete' === $modern_resources->get_data()['result']['resultType'], 'Modern resources/list should be a complete result.' );
mcp_assert( 300000 === $modern_resources->get_data()['result']['ttlMs'] && 'private' === $modern_resources->get_data()['result']['cacheScope'], 'Modern resources/list should advertise a private cache hint.' );

$modern_resource_templates = $server->handle_post( mcp_modern_request( array( 'jsonrpc' => '2.0', 'id' => 'modern-resource-templates', 'method' => 'resources/templates/list' ), 'resources/templates/list' ) );
mcp_assert( 'complete' === $modern_resource_templates->get_data()['result']['resultType'], 'Modern resources/templates/list should be a complete result.' );
mcp_assert( 300000 === $modern_resource_templates->get_data()['result']['ttlMs'] && 'private' === $modern_resource_templates->get_data()['result']['cacheScope'], 'Modern resources/templates/list should advertise a private cache hint.' );

$modern_help = $server->handle_post( mcp_modern_request( array( 'jsonrpc' => '2.0', 'id' => 'modern-help', 'method' => 'resources/read', 'params' => array( 'uri' => 'free-library://mcp/help' ) ), 'resources/read', mcp_base64_sentinel( 'free-library://mcp/help' ) ) );
mcp_assert( 'complete' === $modern_help->get_data()['result']['resultType'], 'Modern resources/read should be a complete result.' );
mcp_assert( 300000 === $modern_help->get_data()['result']['ttlMs'] && 'private' === $modern_help->get_data()['result']['cacheScope'], 'Modern resources/read should advertise a private cache hint.' );

$modern_prompts = $server->handle_post( mcp_modern_request( array( 'jsonrpc' => '2.0', 'id' => 'modern-prompts', 'method' => 'prompts/list' ), 'prompts/list' ) );
mcp_assert( 'complete' === $modern_prompts->get_data()['result']['resultType'], 'Modern prompts/list should be a complete result.' );
mcp_assert( 300000 === $modern_prompts->get_data()['result']['ttlMs'] && 'private' === $modern_prompts->get_data()['result']['cacheScope'], 'Modern prompts/list should advertise a private cache hint.' );

$modern_tool_call = $server->handle_post( mcp_modern_request( array( 'jsonrpc' => '2.0', 'id' => 'modern-call', 'method' => 'tools/call', 'params' => array( 'name' => 'library_get', 'arguments' => array( 'resource' => 'item_edit', 'id' => 42 ) ) ), 'tools/call', mcp_base64_sentinel( 'library_get' ) ) );
$modern_tool_result = $modern_tool_call->get_data()['result'];
mcp_assert( 'complete' === $modern_tool_result['resultType'], 'Modern tools/call should be a complete result.' );
mcp_assert( false === $modern_tool_result['isError'], 'Modern tools/call should retain the successful tool result.' );
mcp_assert( $modern_tool_result['content'][0]['text'] === json_encode( $modern_tool_result['structuredContent'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ), 'Modern tools/call text mirror should remain identical.' );

$shortcode_previous_fixture = $GLOBALS['mcp_test_rest_fixture'];
$shortcode_previous_status = $GLOBALS['mcp_test_rest_status'];
$GLOBALS['mcp_test_rest_fixture'] = array(
    'id'            => 42,
    'title'         => 'Owner-visible collection title',
    'sharing_token' => 'must-not-cross-the-MCP-boundary',
    'items'         => array_fill( 0, 12000, array( 'id' => 7, 'title' => 'Large collection item' ) ),
);
$GLOBALS['mcp_test_rest_status'] = 200;
$shortcode_expected = array(
    'status' => 200,
    'data'   => array(
        'shortcode'  => '[free_library_collection id="42"]',
        'attributes' => array(
            'id'          => 42,
            'display'     => 'list',
            'view'        => 'default',
            'width'       => 'content',
            'show_header' => true,
        ),
    ),
    'meta'   => (object) array(),
);
$shortcode_modern_call = $server->handle_post(
    mcp_modern_request(
        array(
            'jsonrpc' => '2.0',
            'id'      => 'modern-shortcode',
            'method'  => 'tools/call',
            'params'  => array(
                'name'      => 'library_shortcode',
                'arguments' => array( 'resource' => 'collection', 'id' => 42 ),
            ),
        ),
        'tools/call',
        mcp_base64_sentinel( 'library_shortcode' )
    )
);
$shortcode_modern_result = $shortcode_modern_call->get_data()['result'];
mcp_assert( 'complete' === $shortcode_modern_result['resultType'], 'Modern library_shortcode calls should be complete results.' );
mcp_assert( false === $shortcode_modern_result['isError'], 'A valid modern library_shortcode call should succeed.' );
mcp_assert( $shortcode_expected['status'] === $shortcode_modern_result['structuredContent']['status'] && $shortcode_expected['data'] === $shortcode_modern_result['structuredContent']['data'] && array() === (array) $shortcode_modern_result['structuredContent']['meta'], 'Default library_shortcode output should contain only the normalized shortcode data.' );
mcp_assert( strlen( $shortcode_modern_result['content'][0]['text'] ) < 1024, 'A large owner-visible collection must produce a bounded shortcode result.' );
mcp_assert( false === strpos( $shortcode_modern_result['content'][0]['text'], 'must-not-cross-the-MCP-boundary' ) && false === strpos( $shortcode_modern_result['content'][0]['text'], 'Owner-visible collection title' ), 'Collection titles, items, and sharing tokens must not be returned by library_shortcode.' );
$shortcode_request = $GLOBALS['mcp_test_last_internal_request'];
mcp_assert( 'GET' === $shortcode_request->get_method() && '/free-library/v1/collections/42' === $shortcode_request->get_route(), 'library_shortcode should use the canonical collection GET route.' );
mcp_assert( array( '_fields' => 'id' ) === $shortcode_request->query_params, 'library_shortcode should request the fixed id-only REST projection.' );
mcp_assert( '' === $shortcode_request->get_body() && array() === $shortcode_request->body_params, 'library_shortcode GET requests must not carry a body.' );

$shortcode_legacy_call = $server->handle_post(
    mcp_request(
        array(
            'jsonrpc' => '2.0',
            'id'      => 'legacy-shortcode',
            'method'  => 'tools/call',
            'params'  => array(
                'name'      => 'library_shortcode',
                'arguments' => array( 'resource' => 'collection', 'id' => 42 ),
            ),
        )
    )
);
$shortcode_legacy_result = $shortcode_legacy_call->get_data()['result'];
mcp_assert( false === $shortcode_legacy_result['isError'] && $shortcode_expected['status'] === $shortcode_legacy_result['structuredContent']['status'] && $shortcode_expected['data'] === $shortcode_legacy_result['structuredContent']['data'] && array() === (array) $shortcode_legacy_result['structuredContent']['meta'], 'Legacy library_shortcode calls should retain the same default result contract.' );

$shortcode_option_requests_before = count( $GLOBALS['mcp_test_internal_requests'] );
foreach ( array( 'list', 'carousel' ) as $shortcode_display ) {
    foreach ( array( 'default', 'compact' ) as $shortcode_view ) {
        foreach ( array( 'content', '90vw' ) as $shortcode_width ) {
            foreach ( array( true, false ) as $shortcode_show_header ) {
                $shortcode_arguments = array(
                    'resource'    => 'collection',
                    'id'          => 42,
                    'display'     => $shortcode_display,
                    'view'        => $shortcode_view,
                    'width'       => $shortcode_width,
                    'show_header' => $shortcode_show_header,
                );
                $shortcode_call = $server->handle_post( mcp_request( array(
                    'jsonrpc' => '2.0',
                    'id'      => 'shortcode-options-' . $shortcode_display . '-' . $shortcode_view . '-' . $shortcode_width . '-' . ( $shortcode_show_header ? 'true' : 'false' ),
                    'method'  => 'tools/call',
                    'params'  => array( 'name' => 'library_shortcode', 'arguments' => $shortcode_arguments ),
                ) ) );
                $shortcode_result = $shortcode_call->get_data()['result'];
                $expected_parts = array( 'id="42"' );
                if ( 'list' !== $shortcode_display ) $expected_parts[] = 'display="' . $shortcode_display . '"';
                if ( 'default' !== $shortcode_view ) $expected_parts[] = 'view="' . $shortcode_view . '"';
                if ( 'content' !== $shortcode_width ) $expected_parts[] = 'width="' . $shortcode_width . '"';
                if ( true !== $shortcode_show_header ) $expected_parts[] = 'show_header="false"';
                $expected_shortcode = '[free_library_collection ' . implode( ' ', $expected_parts ) . ']';
                mcp_assert( false === $shortcode_result['isError'], 'Every valid library_shortcode option combination should succeed.' );
                mcp_assert( $expected_shortcode === $shortcode_result['structuredContent']['data']['shortcode'], 'library_shortcode should serialize non-default options in contract order and omit supplied defaults.' );
                mcp_assert( array( 'id' => 42, 'display' => $shortcode_display, 'view' => $shortcode_view, 'width' => $shortcode_width, 'show_header' => $shortcode_show_header ) === $shortcode_result['structuredContent']['data']['attributes'], 'library_shortcode should return all normalized attributes for every option combination.' );
            }
        }
    }
}
mcp_assert( $shortcode_option_requests_before + 16 === count( $GLOBALS['mcp_test_internal_requests'] ), 'Each valid library_shortcode option combination should dispatch exactly one REST read.' );

$GLOBALS['mcp_test_rest_fixture'] = array( 'id' => '42', 'sharing_token' => 'still-private' );
$string_id_call = $server->handle_post( mcp_request( array(
    'jsonrpc' => '2.0',
    'id'      => 'shortcode-string-response-id',
    'method'  => 'tools/call',
    'params'  => array( 'name' => 'library_shortcode', 'arguments' => array( 'resource' => 'collection', 'id' => 42 ) ),
) ) );
$string_id_result = $string_id_call->get_data()['result'];
mcp_assert( false === $string_id_result['isError'] && $shortcode_expected['data'] === $string_id_result['structuredContent']['data'], 'An exact decimal string REST id should be accepted while preserving integer MCP attributes.' );

$invalid_shortcode_before = count( $GLOBALS['mcp_test_internal_requests'] );
$invalid_shortcode_arguments = array(
    array( 'resource' => 'collection', 'id' => '42' ),
    array( 'resource' => 'collection', 'id' => 0 ),
    array( 'resource' => 'collection', 'id' => -1 ),
    array( 'resource' => 'collection', 'id' => true ),
    array( 'resource' => 'collection', 'id' => false ),
    array( 'resource' => 'collection', 'id' => 42.5 ),
    array( 'resource' => 'collection', 'id' => null ),
    array( 'resource' => 'item', 'id' => 42 ),
    array( 'resource' => null, 'id' => 42 ),
    array( 'resource' => 'collection', 'id' => 42, 'display' => 'grid' ),
    array( 'resource' => 'collection', 'id' => 42, 'display' => null ),
    array( 'resource' => 'collection', 'id' => 42, 'view' => 'default onmouseover=x' ),
    array( 'resource' => 'collection', 'id' => 42, 'view' => null ),
    array( 'resource' => 'collection', 'id' => 42, 'width' => '90vw;' ),
    array( 'resource' => 'collection', 'id' => 42, 'width' => null ),
    array( 'resource' => 'collection', 'id' => 42, 'show_header' => 'false' ),
    array( 'resource' => 'collection', 'id' => 42, 'show_header' => 0 ),
    array( 'resource' => 'collection', 'id' => 42, 'show_header' => null ),
    array( 'resource' => 'collection', 'id' => 42, 'share_token' => 'forbidden' ),
    array( 'resource' => 'collection', 'id' => 42, 'data' => array() ),
    array( 'resource' => 'collection', 'id' => 42, 'params' => array() ),
    array( 'resource' => 'collection', 'id' => 42, 'dry_run' => true ),
    array( 'resource' => 'collection', 'id' => 42, 'unexpected' => null ),
);
foreach ( $invalid_shortcode_arguments as $invalid_index => $invalid_arguments ) {
    $invalid_shortcode_call = $server->handle_post( mcp_request( array(
        'jsonrpc' => '2.0',
        'id'      => 'invalid-shortcode-' . $invalid_index,
        'method'  => 'tools/call',
        'params'  => array( 'name' => 'library_shortcode', 'arguments' => $invalid_arguments ),
    ) ) );
    $invalid_shortcode_result = $invalid_shortcode_call->get_data()['result'];
    mcp_assert( true === $invalid_shortcode_result['isError'] && 400 === $invalid_shortcode_result['structuredContent']['status'], 'Malformed library_shortcode arguments should fail with a bounded 400 result.' );
}
mcp_assert( $invalid_shortcode_before === count( $GLOBALS['mcp_test_internal_requests'] ), 'Malformed library_shortcode arguments must be rejected before REST dispatch.' );

foreach ( array( 403, 404, 500 ) as $shortcode_error_status ) {
    $shortcode_error_fixture = array( 'code' => 'collection_error_' . $shortcode_error_status, 'message' => 'REST error ' . $shortcode_error_status );
    $GLOBALS['mcp_test_rest_fixture'] = $shortcode_error_fixture;
    $GLOBALS['mcp_test_rest_status'] = $shortcode_error_status;
    $shortcode_error_call = $server->handle_post( mcp_request( array(
        'jsonrpc' => '2.0',
        'id'      => 'shortcode-error-' . $shortcode_error_status,
        'method'  => 'tools/call',
        'params'  => array( 'name' => 'library_shortcode', 'arguments' => array( 'resource' => 'collection', 'id' => 42 ) ),
    ) ) );
    $shortcode_error_result = $shortcode_error_call->get_data()['result'];
    mcp_assert( true === $shortcode_error_result['isError'] && $shortcode_error_status === $shortcode_error_result['structuredContent']['status'] && $shortcode_error_fixture === $shortcode_error_result['structuredContent']['data'], '4xx and 5xx collection REST errors should be preserved by library_shortcode.' );
}

foreach ( array(
    array( 201, array( 'id' => 42, 'secret' => 'must-not-leak' ) ),
    array( 200, array( 'title' => 'missing id', 'secret' => 'must-not-leak' ) ),
    array( 200, array( 'id' => 41, 'secret' => 'must-not-leak' ) ),
    array( 200, array( array( 'id' => 42 ), 'secret' => 'must-not-leak' ) ),
) as $shortcode_bad_success ) {
    $GLOBALS['mcp_test_rest_fixture'] = $shortcode_bad_success[1];
    $GLOBALS['mcp_test_rest_status'] = $shortcode_bad_success[0];
    $shortcode_bad_call = $server->handle_post( mcp_request( array(
        'jsonrpc' => '2.0',
        'id'      => 'shortcode-invalid-success-' . $shortcode_bad_success[0],
        'method'  => 'tools/call',
        'params'  => array( 'name' => 'library_shortcode', 'arguments' => array( 'resource' => 'collection', 'id' => 42 ) ),
    ) ) );
    $shortcode_bad_result = $shortcode_bad_call->get_data()['result'];
    mcp_assert( true === $shortcode_bad_result['isError'] && 502 === $shortcode_bad_result['structuredContent']['status'], 'Non-200 or malformed successful collection responses should fail with status 502.' );
    mcp_assert( array( 'code' => 'free_library_mcp_invalid_collection_response', 'message' => 'The collection read did not return the requested collection.' ) === $shortcode_bad_result['structuredContent']['data'], 'Malformed collection responses should return only the fixed redacted 502 error.' );
    mcp_assert( false === strpos( $shortcode_bad_result['content'][0]['text'], 'must-not-leak' ) && false === strpos( $shortcode_bad_result['content'][0]['text'], 'missing id' ), 'Malformed collection response data must not be returned by library_shortcode.' );
}
$GLOBALS['mcp_test_rest_fixture'] = $shortcode_previous_fixture;
$GLOBALS['mcp_test_rest_status'] = $shortcode_previous_status;

// Raw native errors retain Core-converted bodies through both MCP dispatch paths.
$raw_error_prior = $GLOBALS['mcp_test_rest_error'];
try {
	foreach ( array( 403, 404, 409, 503, 'missing', 'nonnumeric' ) as $raw_error_case ) {
		$raw_error_data = array(
			'marker'     => 'unprojected native detail',
			'upload_url' => 'unused-fixture-upload',
		);
		if ( 'missing' !== $raw_error_case ) {
			$raw_error_data['status'] = 'nonnumeric' === $raw_error_case ? 'invalid-status' : $raw_error_case;
		}
		$raw_error_status               = is_int( $raw_error_case ) ? $raw_error_case : 500;
		$raw_error                      = new WP_Error( 'native_error_' . $raw_error_case, 'The native operation was refused.', $raw_error_data );
		$GLOBALS['mcp_test_rest_error'] = $raw_error;
		mcp_assert( rest_ensure_response( $raw_error ) === $raw_error, 'The native response fixture preserves WP_Error for explicit Core conversion.' );
		$expected_native_error = array(
			'code'    => $raw_error->get_error_code(),
			'message' => $raw_error->get_error_message(),
			'data'    => $raw_error_data,
		);
		foreach ( array(
			'library_get'       => array(
				'resource' => 'item',
				'id'       => 42,
				'response' => array(
					'mode'   => 'compact',
					'fields' => array( 'title' ),
				),
			),
			'library_shortcode' => array(
				'resource' => 'collection',
				'id'       => 42,
			),
		) as $raw_tool => $raw_arguments ) {
			$before_native_requests = count( $GLOBALS['mcp_test_internal_requests'] );
			$raw_call               = $server->handle_post(
				mcp_request(
					array(
						'jsonrpc' => '2.0',
						'id'      => 'raw-' . $raw_tool . '-' . $raw_error_case,
						'method'  => 'tools/call',
						'params'  => array(
							'name'      => $raw_tool,
							'arguments' => $raw_arguments,
						),
					)
				)
			);
			$raw_result             = $raw_call->get_data()['result'];
			mcp_assert( 200 === $raw_call->get_status() && true === $raw_result['isError'] && $raw_error_status === $raw_result['structuredContent']['status'] && $expected_native_error === $raw_result['structuredContent']['data'], 'Raw native errors preserve exact Core status/code/message/data inside ordinary HTTP200 MCP tool errors.' );
			mcp_assert( ! isset( $raw_result['structuredContent']['meta']->projection ) && array() === (array) $raw_result['structuredContent']['meta'] && 1 === count( $GLOBALS['mcp_test_internal_requests'] ) - $before_native_requests, 'Raw native errors bypass successful response projection and retain native request logging.' );
			mcp_assert( wp_json_encode( $raw_result['structuredContent'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) === $raw_result['content'][0]['text'], 'Raw error text and structured MCP results retain identical encoding.' );
		}
	}
	$response_identity = new WP_REST_Response( array( 'id' => 42 ), 201, array( 'X-WP-Total' => '3' ) );
	mcp_assert( Free_Library_MCP_Tool_Result::normalize_native_response( $response_identity ) === $response_identity, 'Already normalized native responses retain exact object identity.' );

	$told = new ReflectionMethod( Free_Library_MCP_Server::class, 'tool_error_result' );
	$told = $told->invoke( $server, new WP_Error( 'edition_invalid_request', 'Not valid.', array( 'status' => 400, 'field' => 'made_with.voice' ) ) );
	mcp_assert( true === $told['isError'] && 'made_with.voice' === ( $told['structuredContent']['data']['field'] ?? null ), 'A refusal names the field that is wrong when the command does.' );

	// A live completion trap proves error status prevents delegated-upload completion.
	$upload_property      = new ReflectionProperty( Free_Library_MCP_Server::class, 'delegated_upload' );
	$prior_upload_context = $upload_property->getValue( $server );
	try {
		$upload_property->setValue( $server, array( 'private_pdf' => false ) );
		$completion  = new ReflectionMethod( Free_Library_MCP_Server::class, 'complete_delegated_upload' );
		$trap_result = $completion->invoke( $server, $expected_native_error );
		mcp_assert( $trap_result instanceof WP_Error && 'free_library_delegated_upload_unavailable' === $trap_result->get_error_code(), 'Positive control proves the delegated completion trap would alter a raw error body if reached.' );
		$dispatch      = new ReflectionMethod( Free_Library_MCP_Server::class, 'dispatch_rest_operation' );
		$trapped_error = $dispatch->invoke(
			$server,
			array(
				'method' => 'GET',
				'path'   => '/free-library/v1/items/42',
				'params' => array(),
			)
		);
		mcp_assert( true === $trapped_error['isError'] && 500 === $trapped_error['structuredContent']['status'] && $expected_native_error === $trapped_error['structuredContent']['data'], 'Raw native errors never reach delegated completion even when a completion context is active.' );
	} finally {
		$upload_property->setValue( $server, $prior_upload_context );
	}
} finally {
	$GLOBALS['mcp_test_rest_error'] = $raw_error_prior;
}

$modern_missing_accept = mcp_modern_request( array( 'jsonrpc' => '2.0', 'id' => 'missing-accept', 'method' => 'ping' ), 'ping' );
$modern_missing_accept->set_header( 'Accept', 'application/json' );
$modern_missing_accept_result = $server->handle_post( $modern_missing_accept );
mcp_assert( 400 === $modern_missing_accept_result->get_status() && -32020 === $modern_missing_accept_result->get_data()['error']['code'], 'Modern requests must require both JSON and event-stream Accept values.' );

$modern_zero_quality_accept = mcp_modern_request( array( 'jsonrpc' => '2.0', 'id' => 'zero-quality-accept', 'method' => 'ping' ), 'ping' );
$modern_zero_quality_accept->set_header( 'Accept', 'application/json, text/event-stream;q=0' );
$modern_zero_quality_accept_result = $server->handle_post( $modern_zero_quality_accept );
mcp_assert( 400 === $modern_zero_quality_accept_result->get_status() && -32020 === $modern_zero_quality_accept_result->get_data()['error']['code'], 'A zero-quality event-stream value does not satisfy the modern Accept requirement.' );

$modern_without_client_info = mcp_modern_request( array( 'jsonrpc' => '2.0', 'id' => 'optional-client-info', 'method' => 'ping' ), 'ping' );
$modern_without_client_info_message = $modern_without_client_info->get_json_params();
unset( $modern_without_client_info_message['params']['_meta']['io.modelcontextprotocol/clientInfo'] );
$modern_without_client_info->set_body( json_encode( $modern_without_client_info_message ) );
$modern_without_client_info_result = $server->handle_post( $modern_without_client_info );
mcp_assert( 200 === $modern_without_client_info_result->get_status(), 'Modern clientInfo is recommended but optional.' );

$modern_missing_meta = mcp_modern_request( array( 'jsonrpc' => '2.0', 'id' => 'missing-meta', 'method' => 'ping' ), 'ping' );
$modern_missing_meta->set_body( json_encode( array( 'jsonrpc' => '2.0', 'id' => 'missing-meta', 'method' => 'ping' ) ) );
$modern_missing_meta_result = $server->handle_post( $modern_missing_meta );
mcp_assert( 400 === $modern_missing_meta_result->get_status() && -32602 === $modern_missing_meta_result->get_data()['error']['code'], 'Modern requests must require the per-request metadata envelope with invalid-params -32602.' );

$modern_mismatched_version = mcp_modern_request( array( 'jsonrpc' => '2.0', 'id' => 'mismatch-version', 'method' => 'ping' ), 'ping' );
$modern_mismatched_version->set_header( 'MCP-Protocol-Version', '2025-11-25' );
$modern_mismatched_version_result = $server->handle_post( $modern_mismatched_version );
mcp_assert( 400 === $modern_mismatched_version_result->get_status() && -32020 === $modern_mismatched_version_result->get_data()['error']['code'], 'Modern protocol header and metadata versions must agree.' );

$modern_mismatched_method = mcp_modern_request( array( 'jsonrpc' => '2.0', 'id' => 'mismatch-method', 'method' => 'ping' ), 'ping' );
$modern_mismatched_method->set_header( 'Mcp-Method', 'tools/list' );
$modern_mismatched_method_result = $server->handle_post( $modern_mismatched_method );
mcp_assert( 400 === $modern_mismatched_method_result->get_status() && -32020 === $modern_mismatched_method_result->get_data()['error']['code'], 'Modern Mcp-Method must mirror the JSON-RPC method.' );

$modern_missing_name = mcp_modern_request( array( 'jsonrpc' => '2.0', 'id' => 'missing-name', 'method' => 'tools/call', 'params' => array( 'name' => 'library_get', 'arguments' => array() ) ), 'tools/call' );
$modern_missing_name_result = $server->handle_post( $modern_missing_name );
mcp_assert( 400 === $modern_missing_name_result->get_status() && -32020 === $modern_missing_name_result->get_data()['error']['code'], 'Modern named methods must require Mcp-Name.' );

$modern_malformed_name = mcp_modern_request( array( 'jsonrpc' => '2.0', 'id' => 'malformed-name', 'method' => 'tools/call', 'params' => array( 'name' => 'library_get', 'arguments' => array() ) ), 'tools/call', '=?base64?not-valid!!!?=' );
$modern_malformed_name_result = $server->handle_post( $modern_malformed_name );
mcp_assert( 400 === $modern_malformed_name_result->get_status() && -32020 === $modern_malformed_name_result->get_data()['error']['code'], 'Malformed modern Base64 sentinels must fail closed.' );

$modern_unsupported = mcp_modern_request( array( 'jsonrpc' => '2.0', 'id' => 'unsupported-modern', 'method' => 'ping' ), 'ping', null, '2099-01-01' );
$modern_unsupported_result = $server->handle_post( $modern_unsupported );
mcp_assert( 400 === $modern_unsupported_result->get_status() && -32022 === $modern_unsupported_result->get_data()['error']['code'], 'Unsupported modern versions should receive -32022.' );
mcp_assert( array( '2026-07-28' ) === $modern_unsupported_result->get_data()['error']['data']['supported'], 'Unsupported modern versions should receive only per-request protocol revisions.' );
mcp_assert( '2099-01-01' === $modern_unsupported_result->get_data()['error']['data']['requested'], 'Unsupported modern errors should identify the requested version.' );

$mixed_era_request = mcp_modern_request( array( 'jsonrpc' => '2.0', 'id' => 'mixed-era', 'method' => 'ping' ), 'ping', null, '2025-11-25' );
$mixed_era_result = $server->handle_post( $mixed_era_request );
mcp_assert( 400 === $mixed_era_result->get_status() && -32022 === $mixed_era_result->get_data()['error']['code'], 'A legacy revision cannot use the modern per-request envelope.' );

$modern_unknown = $server->handle_post( mcp_modern_request( array( 'jsonrpc' => '2.0', 'id' => 'unknown-modern', 'method' => 'unknown/method' ), 'unknown/method' ) );
mcp_assert( 404 === $modern_unknown->get_status() && -32601 === $modern_unknown->get_data()['error']['code'], 'Unknown modern methods should return HTTP 404.' );

$modern_notification = $server->handle_post( mcp_modern_request( array( 'jsonrpc' => '2.0', 'method' => 'notifications/initialized' ), 'notifications/initialized' ) );
mcp_assert( 400 === $modern_notification->get_status(), 'Modern notifications should be rejected rather than acknowledged.' );

$modern_header_response = $server->add_response_headers( $modern_tools, new WP_REST_Server(), mcp_modern_request( array( 'jsonrpc' => '2.0', 'id' => 'header-modern', 'method' => 'tools/list' ), 'tools/list' ) );
mcp_assert( '2026-07-28' === $modern_header_response->get_headers()['MCP-Protocol-Version'], 'Modern responses should advertise the request protocol version.' );
$legacy_header_request = mcp_request( array( 'jsonrpc' => '2.0', 'id' => 'header-legacy', 'method' => 'ping' ), '2025-06-18' );
$legacy_header_response = $server->add_response_headers( new WP_REST_Response( array( 'ok' => true ), 200 ), new WP_REST_Server(), $legacy_header_request );
mcp_assert( '2025-06-18' === $legacy_header_response->get_headers()['MCP-Protocol-Version'], 'Legacy responses should retain the request protocol version.' );
$legacy_default_request = mcp_request( array( 'jsonrpc' => '2.0', 'id' => 'header-default', 'method' => 'ping' ), null );
$legacy_default_response = $server->add_response_headers( new WP_REST_Response( array( 'ok' => true ), 200 ), new WP_REST_Server(), $legacy_default_request );
mcp_assert( '2025-03-26' === $legacy_default_response->get_headers()['MCP-Protocol-Version'], 'Legacy responses without a version header should default to 2025-03-26.' );
$initialize_header_response = $server->add_response_headers( $initialize, new WP_REST_Server(), mcp_request( array( 'jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => array( 'protocolVersion' => '2025-06-18' ) ), null ) );
mcp_assert( '2025-06-18' === $initialize_header_response->get_headers()['MCP-Protocol-Version'], 'Initialize responses should advertise their negotiated legacy version.' );

$changing_initialize_response        = mcp_changing_response(
	array( 'result' => array( 'protocolVersion' => '2025-06-18' ) ),
	array( 'result' => array( 'protocolVersion' => 17 ) )
);
$changing_initialize_request         = mcp_request(
	array(
		'jsonrpc' => '2.0',
		'id'      => 'changing-initialize-response',
		'method'  => 'initialize',
		'params'  => array( 'protocolVersion' => '2025-06-18' ),
	),
	'2025-03-26'
);
$changing_initialize_header_response = $server->add_response_headers( $changing_initialize_response, new WP_REST_Server(), $changing_initialize_request );
mcp_assert(
	'2025-06-18' === $changing_initialize_header_response->get_headers()['MCP-Protocol-Version'] &&
	1 === $changing_initialize_response->data_reads,
	'Initialize response negotiation should use one observed string protocol version despite a later changing body.'
);

$object_result_initialize_response        = mcp_changing_response(
	array( 'result' => (object) array( 'protocolVersion' => '2025-06-18' ) ),
	array( 'result' => array( 'protocolVersion' => 17 ) )
);
$object_result_initialize_request         = mcp_request(
	array(
		'jsonrpc' => '2.0',
		'id'      => 'object-result-initialize-response',
		'method'  => 'initialize',
		'params'  => array( 'protocolVersion' => '2025-06-18' ),
	),
	'2025-03-26'
);
$object_result_initialize_header_response = $server->add_response_headers( $object_result_initialize_response, new WP_REST_Server(), $object_result_initialize_request );
mcp_assert(
	'2025-03-26' === $object_result_initialize_header_response->get_headers()['MCP-Protocol-Version'] &&
	1 === $object_result_initialize_response->data_reads,
	'An initialize response with a non-array result should retain the explicit request header after one read.'
);

$ping_response_body   = mcp_changing_response(
	array( 'result' => array( 'protocolVersion' => '2025-06-18' ) ),
	array( 'result' => array( 'protocolVersion' => 17 ) )
);
$ping_header_request  = mcp_request(
	array(
		'jsonrpc' => '2.0',
		'id'      => 'ping-header-response',
		'method'  => 'ping',
	),
	'2025-03-26'
);
$ping_header_response = $server->add_response_headers( $ping_response_body, new WP_REST_Server(), $ping_header_request );
mcp_assert(
	'2025-03-26' === $ping_header_response->get_headers()['MCP-Protocol-Version'] &&
	0 === $ping_response_body->data_reads,
	'Non-initialize response header selection should preserve the explicit version without reading response data.'
);

$notification = $server->handle_post(
    mcp_request( array( 'jsonrpc' => '2.0', 'method' => 'notifications/initialized' ) )
);
mcp_assert( 202 === $notification->get_status() && null === $notification->get_data(), 'Notifications should receive an empty 202 acknowledgement.' );

$unsupported = $server->handle_post(
    mcp_request( array( 'jsonrpc' => '2.0', 'id' => 2, 'method' => 'ping' ), '2099-01-01' )
);
mcp_assert( 400 === $unsupported->get_status(), 'Unsupported protocol headers should receive HTTP 400.' );
mcp_assert( -32600 === $unsupported->get_data()['error']['code'], 'Unsupported protocols should be transport-level invalid requests.' );

$wrong_content_type = mcp_request( array( 'jsonrpc' => '2.0', 'id' => 3, 'method' => 'ping' ) );
$wrong_content_type->set_header( 'Content-Type', 'text/plain' );
mcp_assert( 415 === $server->handle_post( $wrong_content_type )->get_status(), 'Non-JSON request bodies should be rejected.' );

$oversized = mcp_request( array( 'jsonrpc' => '2.0', 'id' => 4, 'method' => 'ping' ) );
$oversized->set_body( str_repeat( 'x', 1048577 ) );
mcp_assert( 413 === $server->handle_post( $oversized )->get_status(), 'Oversized MCP requests should be rejected before parsing.' );

$tool_call = $server->handle_post(
    mcp_request(
        array(
            'jsonrpc' => '2.0',
            'id' => 'get-item',
            'method' => 'tools/call',
            'params' => array(
                'name' => 'library_get',
                'arguments' => array( 'resource' => 'item_edit', 'id' => 42 ),
            ),
        )
    )
);
$tool_result = $tool_call->get_data()['result'];
mcp_assert( false === $tool_result['isError'], 'Valid tool calls should not be errors.' );
mcp_assert( '/free-library/v1/items/42' === $tool_result['structuredContent']['data']['route'], 'Tool calls should delegate to the existing REST route.' );
mcp_assert( 'edit' === $tool_result['structuredContent']['data']['query']['context'], 'item_edit should set REST edit context.' );
$tool_meta = $tool_result['structuredContent']['meta'];
mcp_assert( isset( $tool_meta->headers['X-WP-Total'] ), 'Safe pagination headers should be preserved.' );
mcp_assert( ! isset( $tool_meta->headers['Set-Cookie'] ), 'Sensitive downstream headers must not be exposed.' );
mcp_assert( $tool_result['content'][0]['text'] === json_encode( $tool_result['structuredContent'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ), 'Structured output should also be serialized for older clients.' );

foreach ( array( true, false ) as $bookmark_desired ) {
	$bookmark_preview = $server->handle_post(
		mcp_request(
			array(
				'jsonrpc' => '2.0',
				'id'      => 'bookmark-preview',
				'method'  => 'tools/call',
				'params'  => array(
					'name'      => 'library_preview',
					'arguments' => array(
						'tool'      => 'library_update',
						'arguments' => array(
							'resource' => 'bookmark',
							'id'       => 42,
							'data'     => array(
								'is_bookmarked' => $bookmark_desired,
							),
						),
					),
				),
			)
		)
	);
	$bookmark_result  = $bookmark_preview->get_data()['result'];
	mcp_assert( false === $bookmark_result['isError'], 'Explicit bookmark state supports non-mutating preview.' );
	$bookmark_operation = $bookmark_result['structuredContent']['data']['request'];
	mcp_assert(
		'PUT' === $bookmark_operation['method']
		&& '/free-library/v1/users/me/bookmarks/42' === $bookmark_operation['path']
		&& array(
			'is_bookmarked' => $bookmark_desired,
		) === (array) $bookmark_operation['data'],
		'Bookmark preview preserves exact identity, method and desired state.'
	);
}

$bookmark_request_count = count( $GLOBALS['mcp_test_internal_requests'] );
foreach ( array(
	array(
		'resource' => 'bookmark_toggle',
		'data'     => array(
			'item_id' => 42,
		),
	),
	array(
		'resource' => 'bookmark',
		'id'       => -42,
		'data'     => array(
			'is_bookmarked' => false,
		),
	),
	array(
		'resource' => 'bookmark',
		'id'       => 42,
		'data'     => array(
			'is_bookmarked' => 'false',
		),
	),
	array(
		'resource' => 'bookmark',
		'id'       => 42,
		'params'   => array(
			'item_id' => 7,
		),
		'data'     => array(
			'is_bookmarked' => false,
		),
	),
	array(
		'resource' => 'bookmark',
		'id'       => 42,
		'data'     => array(
			'is_bookmarked' => false,
			'item_id'       => 7,
		),
	),
) as $bad_bookmark ) {
	$bad_bookmark_result = $server->handle_post(
		mcp_request(
			array(
				'jsonrpc' => '2.0',
				'id'      => 'bad-bookmark',
				'method'  => 'tools/call',
				'params'  => array(
					'name'      => 'library_update',
					'arguments' => $bad_bookmark,
				),
			)
		)
	)->get_data()['result'];
	mcp_assert( true === $bad_bookmark_result['isError'], 'Malformed or retired bookmark commands fail before dispatch.' );
}
mcp_assert(
	count( $GLOBALS['mcp_test_internal_requests'] ) === $bookmark_request_count,
	'Bookmark previews and invalid commands do not dispatch writes.'
);
$read_response_schema = mcp_schema_variant_for_resource( $tools_by_name['library_get']['inputSchema'], 'item' )['properties']['response'];
mcp_assert( array( 'full', 'compact' ) === $read_response_schema['properties']['mode']['enum'], 'Read tools should publish full and compact response modes.' );
mcp_assert( 1 === $read_response_schema['properties']['fields']['minItems'] && 32 === $read_response_schema['properties']['fields']['maxItems'] && true === $read_response_schema['properties']['fields']['uniqueItems'], 'Compact response fields should publish bounded unique selectors.' );
mcp_assert( in_array( 'highlights', $tools_by_name['library_get']['inputSchema']['properties']['resource']['enum'], true ), 'library_get should advertise homepage highlights.' );
$get_highlights_branch = mcp_schema_variant_for_resource( $tools_by_name['library_get']['inputSchema'], 'highlights' );
mcp_assert( 'highlights' === $get_highlights_branch['properties']['resource']['const'], 'Homepage highlight reads should have a dedicated schema branch.' );
mcp_assert( array( 'view', 'edit' ) === $get_highlights_branch['properties']['params']['properties']['context']['enum'] && 'edit' === $get_highlights_branch['properties']['params']['properties']['context']['default'], 'Homepage highlight reads should publish the management context default.' );
mcp_assert( false === $get_highlights_branch['properties']['params']['additionalProperties'], 'Homepage highlight query parameters should be closed.' );
$get_generic_branch = mcp_schema_variant_for_resource( $tools_by_name['library_get']['inputSchema'], 'item' );
mcp_assert( is_array( $get_generic_branch ) && 'object' === $get_generic_branch['type'] && false === $get_generic_branch['additionalProperties'], 'ID read variants should be complete object schemas.' );
foreach ( array( 'id', 'params', 'response' ) as $get_shared_field ) {
    mcp_assert( isset( $get_generic_branch['properties'][ $get_shared_field ] ), 'Read variants should include the shared field: ' . $get_shared_field );
}
mcp_assert( array( 'resource', 'id' ) === $get_generic_branch['required'] && ! in_array( 'highlights', $get_generic_branch['properties']['resource']['enum'], true ), 'ID read variants should require their resource discriminator and ID.' );
mcp_assert( array( 'resource', 'params', 'response' ) === array_keys( $get_highlights_branch['properties'] ) && false === $get_highlights_branch['additionalProperties'], 'Highlight read variants should remain closed to their existing fields.' );
$list_items_branch = mcp_schema_variant_for_resource( $tools_by_name['library_list']['inputSchema'], 'items' );
mcp_assert( isset( $list_items_branch['properties']['filters'] ), 'library_list should publish its strict item filters object on the items branch.' );
mcp_assert( ! isset( $tools_by_name['library_get']['inputSchema']['properties']['filters'] ) && ! isset( $tools_by_name['library_search']['inputSchema']['properties']['filters'] ), 'Top-level item filters should not be published on get or search.' );
mcp_assert( ! isset( $tools_by_name['library_create']['inputSchema']['properties']['response'] ), 'Mutation tools should not publish a response projection option.' );
$upload_actions = $upload_schema_variants[3]['properties']['action']['enum'];
mcp_assert(
	! in_array( 'cover_to_gdrive', $upload_actions, true )
	&& ! in_array( 'author_photo_to_gdrive', $upload_actions, true )
	&& ! in_array( 'attachment_cover_to_gdrive', $upload_actions, true ),
	'Retired cover and author-photo Drive actions should be absent from MCP upload schema.'
);

$fixture_item = array(
    'id' => 42,
    'title' => 'Projected title',
    'description' => 'Projected description',
    'secret' => 'must not cross the compact boundary',
);
$GLOBALS['mcp_test_rest_fixture'] = $fixture_item;
$compact_call = $server->handle_post( mcp_request( array(
    'jsonrpc' => '2.0', 'id' => 'compact-item', 'method' => 'tools/call',
    'params' => array( 'name' => 'library_get', 'arguments' => array(
        'resource' => 'item', 'id' => 42,
        'response' => array( 'mode' => 'compact', 'fields' => array( 'title', 'description' ) ),
    ) ),
) ) );
$compact_result = $compact_call->get_data()['result']['structuredContent'];
mcp_assert( $fixture_item['title'] === $compact_result['data']['title'] && $fixture_item['description'] === $compact_result['data']['description'] && ! isset( $compact_result['data']['secret'] ), 'Compact direct records should retain only requested top-level fields.' );
mcp_assert( 'compact' === $compact_result['meta']->projection['mode'] && array( 'title', 'description' ) === $compact_result['meta']->projection['fields'], 'Compact responses should identify their applied mode and fields in metadata.' );
mcp_assert( ! array_key_exists( 'response', $GLOBALS['mcp_test_last_internal_request']->query_params ), 'The MCP response option must not be forwarded to REST.' );

$GLOBALS['mcp_test_rest_fixture'] = array(
    'results' => array(
        array( 'id' => 1, 'title' => 'One', 'name' => 'ignored', 'secret' => 'x' ),
        array( 'id' => 2, 'title' => 'Two', 'name' => 'ignored', 'secret' => 'y' ),
    ),
    'total' => 2,
    'next' => 'cursor-2',
);
$wrapper_call = $server->handle_post( mcp_request( array(
    'jsonrpc' => '2.0', 'id' => 'compact-wrapper', 'method' => 'tools/call',
    'params' => array( 'name' => 'library_search', 'arguments' => array(
        'resource' => 'items', 'params' => array( 'term' => 'one' ), 'response' => array( 'mode' => 'compact' ),
    ) ),
) ) );
$wrapper_data = $wrapper_call->get_data()['result']['structuredContent']['data'];
mcp_assert( array( 'id' => 1, 'title' => 'One', 'name' => 'ignored' ) === $wrapper_data['results'][0] && array( 'id' => 2, 'title' => 'Two', 'name' => 'ignored' ) === $wrapper_data['results'][1], 'Compact projections should process known collection containers.' );
mcp_assert( 2 === $wrapper_data['total'] && 'cursor-2' === $wrapper_data['next'], 'Compact collection projections should preserve wrapper scalars.' );

$GLOBALS['mcp_test_rest_fixture'] = array(
    'comments' => array( array( 'id' => 5, 'content' => 'Waiting', 'author_name' => 'Ada', 'version' => 'as-listed', 'changed' => true, 'item_title' => 'A book', 'secret' => 'x' ) ),
    'total' => 1,
);
$queue_call = $server->handle_post( mcp_request( array(
    'jsonrpc' => '2.0', 'id' => 'compact-queue', 'method' => 'tools/call',
    'params' => array( 'name' => 'library_list', 'arguments' => array(
        'resource' => 'comments', 'params' => array( 'status' => 'pending' ), 'response' => array( 'mode' => 'compact', 'fields' => array( 'id', 'content' ) ),
    ) ),
) ) );
$queue_data = $queue_call->get_data()['result']['structuredContent']['data'];
mcp_assert( array( array( 'id' => 5, 'content' => 'Waiting' ) ) === $queue_data['comments'] && 1 === $queue_data['total'], 'Chosen fields should apply to each waiting comment, and the total should stay.' );
$queue_call = $server->handle_post( mcp_request( array(
    'jsonrpc' => '2.0', 'id' => 'default-queue', 'method' => 'tools/call',
    'params' => array( 'name' => 'library_list', 'arguments' => array( 'resource' => 'comments', 'params' => array( 'status' => 'pending' ) ) ),
) ) );
$queued = $queue_call->get_data()['result']['structuredContent']['data']['comments'][0];
mcp_assert( 'as-listed' === $queued['version'] && true === $queued['changed'] && 'A book' === $queued['item_title'] && ! isset( $queued['secret'] ), 'The short list should have what an approval needs.' );

$GLOBALS['mcp_test_last_internal_request'] = null;
$server->handle_post( mcp_request( array(
    'jsonrpc' => '2.0', 'id' => 'approve-one-id', 'method' => 'tools/call',
    'params' => array( 'name' => 'library_update', 'arguments' => array(
        'resource' => 'comment_approve', 'id' => 7, 'params' => array( 'id' => 8 ), 'data' => array( 'id' => 9, 'version' => 'as-listed' ),
    ) ),
) ) );
$approve_request = $GLOBALS['mcp_test_last_internal_request'];
mcp_assert( '/free-library/v1/comments/7/approve' === $approve_request?->get_route() && ! isset( $approve_request->query_params['id'] ) && array( 'version' => 'as-listed' ) === $approve_request->get_json_params(), 'Only the id in the path should say which comment is approved, and the body which version of it.' );

$GLOBALS['mcp_test_rest_fixture'] = array(
    array(
        'id' => 3,
        'slug' => 'three',
        'title' => 'Three',
        'description' => 'Description',
        'item_author' => 'Author',
        'language_code' => 'en',
        'status' => 'publish',
        'visibility' => 'public',
        'secret' => 'x',
    ),
);
$list_call = $server->handle_post( mcp_request( array(
    'jsonrpc' => '2.0', 'id' => 'compact-list', 'method' => 'tools/call',
    'params' => array( 'name' => 'library_list', 'arguments' => array(
        'resource' => 'items', 'response' => array( 'mode' => 'compact' ),
    ) ),
) ) );
$list_data = $list_call->get_data()['result']['structuredContent']['data'];
mcp_assert( array( 'id' => 3, 'slug' => 'three', 'title' => 'Three', 'description' => 'Description', 'item_author' => 'Author', 'language_code' => 'en', 'status' => 'publish', 'visibility' => 'public' ) === $list_data[0], 'Compact projections should support direct lists with resource defaults.' );

$GLOBALS['mcp_test_rest_fixture'] = $fixture_item;
$full_call = $server->handle_post( mcp_request( array(
    'jsonrpc' => '2.0', 'id' => 'full-item', 'method' => 'tools/call',
    'params' => array( 'name' => 'library_get', 'arguments' => array( 'resource' => 'item', 'id' => 42, 'response' => array( 'mode' => 'full' ) ) ),
) ) );
$full_result = $full_call->get_data()['result']['structuredContent'];
mcp_assert( $fixture_item === $full_result['data'] && ! isset( $full_result['meta']->projection ), 'Full response mode should preserve the existing response byte shape and metadata.' );

$GLOBALS['mcp_test_rest_fixture'] = array(
    'id'              => 42,
    'slug'            => 'editable-item',
    'title'           => 'Editable item',
    'description'     => 'Description',
    'item_author'     => 'Author',
    'language_code'   => 'en',
    'status'          => 'draft',
    'visibility'      => 'private',
    'content_revision'=> 9,
    'access_level'    => 'edit',
    'is_unlisted'     => true,
    'secret'          => 'must not cross the compact boundary',
);
$item_edit_compact_call = $server->handle_post( mcp_request( array(
    'jsonrpc' => '2.0', 'id' => 'compact-item-edit', 'method' => 'tools/call',
    'params' => array( 'name' => 'library_get', 'arguments' => array( 'resource' => 'item_edit', 'id' => 42, 'response' => array( 'mode' => 'compact' ) ) ),
) ) );
$item_edit_compact_data = $item_edit_compact_call->get_data()['result']['structuredContent']['data'];
mcp_assert( 9 === $item_edit_compact_data['content_revision'] && 'edit' === $item_edit_compact_data['access_level'] && true === $item_edit_compact_data['is_unlisted'], 'Editable item compact defaults should retain revision, access level, and unlisted state.' );
mcp_assert( ! isset( $item_edit_compact_data['secret'] ), 'Editable item compact defaults should retain the existing safe-field projection.' );

$invalid_projection_cases = array(
    array( 'mode' => 'compact', 'fields' => array() ),
    array( 'mode' => 'compact', 'fields' => array( 'nested.field' ) ),
    array( 'mode' => 'compact', 'fields' => array( 'title', 'title' ) ),
    array( 'mode' => 'full', 'fields' => array( 'title' ) ),
);
$request_count_before_projection_errors = count( $GLOBALS['mcp_test_internal_requests'] );
foreach ( $invalid_projection_cases as $invalid_projection ) {
    $invalid_projection_call = $server->handle_post( mcp_request( array(
        'jsonrpc' => '2.0', 'id' => 'invalid-projection', 'method' => 'tools/call',
        'params' => array( 'name' => 'library_get', 'arguments' => array( 'resource' => 'item', 'id' => 42, 'response' => $invalid_projection ) ),
    ) ) );
    mcp_assert( true === $invalid_projection_call->get_data()['result']['isError'], 'Invalid response projections should be rejected.' );
}
mcp_assert( $request_count_before_projection_errors === count( $GLOBALS['mcp_test_internal_requests'] ), 'Invalid response projections should fail before REST dispatch.' );

$GLOBALS['mcp_test_rest_fixture'] = array( 'code' => 'forbidden', 'message' => 'Denied', 'secret' => 'error data' );
$GLOBALS['mcp_test_rest_status'] = 403;
$error_projection_call = $server->handle_post( mcp_request( array(
    'jsonrpc' => '2.0', 'id' => 'error-projection', 'method' => 'tools/call',
    'params' => array( 'name' => 'library_get', 'arguments' => array( 'resource' => 'item', 'id' => 42, 'response' => array( 'mode' => 'compact', 'fields' => array( 'title' ) ) ) ),
) ) );
$error_projection_result = $error_projection_call->get_data()['result']['structuredContent'];
mcp_assert( 403 === $error_projection_result['status'] && $GLOBALS['mcp_test_rest_fixture'] === $error_projection_result['data'] && ! isset( $error_projection_result['meta']->projection ), 'Error responses must never be projected.' );
$GLOBALS['mcp_test_rest_status'] = 200;
$GLOBALS['mcp_test_rest_fixture'] = null;

$capability_request_count = count( $GLOBALS['mcp_test_internal_requests'] );
$capability_call = $server->handle_post( mcp_request( array(
    'jsonrpc' => '2.0',
    'id'      => 'capabilities',
    'method'  => 'tools/call',
    'params'  => array( 'name' => 'library_get', 'arguments' => array( 'resource' => 'capabilities' ) ),
) ) );
$capability_result = $capability_call->get_data()['result'];
mcp_assert( false === $capability_result['isError'], 'library_get resource=capabilities should resolve at the MCP boundary.' );
mcp_assert( $manifest === $capability_result['structuredContent']['data'], 'Capability reads should return the current contract manifest.' );
mcp_assert( $capability_request_count === count( $GLOBALS['mcp_test_internal_requests'] ), 'Capability reads must not dispatch an invented REST route.' );

foreach ( array( 'compact', 'full' ) as $capability_mode ) {
	$projected_capability_call   = $server->handle_post(
		mcp_request(
			array(
				'jsonrpc' => '2.0',
				'id'      => 'capabilities-' . $capability_mode,
				'method'  => 'tools/call',
				'params'  => array(
					'name'      => 'library_get',
					'arguments' => array(
						'resource' => 'capabilities',
						'response' => array( 'mode' => $capability_mode ),
					),
				),
			)
		)
	);
	$projected_capability_result = $projected_capability_call->get_data()['result'];
	mcp_assert( false === $projected_capability_result['isError'], 'Explicit capability response modes should succeed.' );
	mcp_assert( $manifest === $projected_capability_result['structuredContent']['data'], 'Default compact and full capability reads should preserve the complete finite discovery manifest.' );
	if ( 'compact' === $capability_mode ) {
		mcp_assert( array_keys( $manifest ) === $projected_capability_result['structuredContent']['meta']->projection['fields'], 'Compact capability metadata should name the manifest fields it actually projects.' );
	}
}

$selected_capability_call     = $server->handle_post(
	mcp_request(
		array(
			'jsonrpc' => '2.0',
			'id'      => 'capabilities-selected',
			'method'  => 'tools/call',
			'params'  => array(
				'name'      => 'library_get',
				'arguments' => array(
					'resource' => 'capabilities',
					'response' => array(
						'mode'   => 'compact',
						'fields' => array( 'tool_schema_hash' ),
					),
				),
			),
		)
	)
);
$selected_capability_expected = array( 'tool_schema_hash' => $manifest['tool_schema_hash'] );
mcp_assert( $selected_capability_call->get_data()['result']['structuredContent']['data'] === $selected_capability_expected, 'Explicit capability selectors should remain narrower than the default discovery manifest.' );
mcp_assert( count( $GLOBALS['mcp_test_internal_requests'] ) === $capability_request_count, 'Projected capability reads must remain passive without REST dispatch.' );

$upload_request_count = count( $GLOBALS['mcp_test_internal_requests'] );
foreach ( array( 'cover_to_gdrive', 'author_photo_to_gdrive', 'attachment_cover_to_gdrive' ) as $removed_upload_action ) {
	foreach ( array( false, true ) as $dry_run ) {
		$arguments = array( 'action' => $removed_upload_action );
		if ( true === $dry_run ) {
			$arguments['dry_run'] = true;
		}
		$removed_upload = $server->handle_post(
			mcp_request(
				array(
					'jsonrpc' => '2.0',
					'id'      => 'removed-upload-' . $removed_upload_action . ( $dry_run ? '-preview' : '-call' ),
					'method'  => 'tools/call',
					'params'  => array(
						'name'      => 'library_upload',
						'arguments' => $arguments,
					),
				)
			)
		);
		mcp_assert( true === $removed_upload->get_data()['result']['isError'], 'Retired upload actions must use the existing unknown-action error.' );
	}
}
mcp_assert( count( $GLOBALS['mcp_test_internal_requests'] ) === $upload_request_count, 'Retired upload actions must fail before REST dispatch in calls and dry runs.' );

$filter_call = $server->handle_post( mcp_request( array(
    'jsonrpc' => '2.0', 'id' => 'item-filter', 'method' => 'tools/call',
    'params' => array( 'name' => 'library_list', 'arguments' => array(
        'resource' => 'items',
        'filters' => array( 'bibliographic_author_ids' => array( 42 ), 'submitter' => 7 ),
        'response' => array( 'mode' => 'compact', 'fields' => array( 'title', 'description', 'query' ) ),
    ) ),
) ) );
$filter_result = $filter_call->get_data()['result']['structuredContent'];
mcp_assert( false === $filter_call->get_data()['result']['isError'], 'Strict item filters should accept bounded relational author and submitter values.' );
$filter_query = $filter_result['data']['query'];
mcp_assert( array( 42 ) === $filter_query['bibliographic_author_ids'] && 7 === $filter_query['submitter'], 'Item filters should merge into the delegated REST query without a filters wrapper.' );
mcp_assert( 'compact' === $filter_result['meta']->projection['mode'] && array( 'title', 'description', 'query' ) === $filter_result['meta']->projection['fields'], 'The item-filter example should apply its compact response projection.' );

$invalid_filter_cases = array(
    array( 'resource' => 'items', 'filters' => array( 'unsafe_sql' => '1' ) ),
    array( 'resource' => 'items', 'params' => array( 'author' => 'Ada' ), 'filters' => array( 'author' => 'Grace' ) ),
    array( 'resource' => 'authors', 'filters' => array( 'author' => 'Ada' ) ),
    array( 'resource' => 'items', 'filters' => array( 'bibliographic_author_ids' => array( 42, 42 ) ) ),
    array( 'resource' => 'items', 'filters' => array( 'search' => 'Ada', 'search_in' => 'arbitrary_column' ) ),
);
$request_count_before_filter_errors = count( $GLOBALS['mcp_test_internal_requests'] );
foreach ( $invalid_filter_cases as $invalid_filter ) {
    $invalid_filter_call = $server->handle_post( mcp_request( array(
        'jsonrpc' => '2.0', 'id' => 'invalid-filter', 'method' => 'tools/call',
        'params' => array( 'name' => 'library_list', 'arguments' => $invalid_filter ),
    ) ) );
    mcp_assert( true === $invalid_filter_call->get_data()['result']['isError'], 'Unknown, duplicate, non-item, and duplicate-ID filters should be rejected.' );
}
mcp_assert( $request_count_before_filter_errors === count( $GLOBALS['mcp_test_internal_requests'] ), 'Invalid item filters should fail before REST dispatch.' );

$mutation_filter_request_count = count( $GLOBALS['mcp_test_internal_requests'] );
$mutation_filter_call = $server->handle_post( mcp_request( array(
    'jsonrpc' => '2.0', 'id' => 'mutation-filter', 'method' => 'tools/call',
    'params' => array( 'name' => 'library_create', 'arguments' => array(
        'resource' => 'item', 'filters' => array( 'author' => 'Ada' ), 'data' => array( 'title' => 'Nope' ),
    ) ),
) ) );
mcp_assert( true === $mutation_filter_call->get_data()['result']['isError'], 'Top-level filters should be rejected on mutation tools.' );
mcp_assert( $mutation_filter_request_count === count( $GLOBALS['mcp_test_internal_requests'] ), 'Mutation filter rejection should happen before REST dispatch.' );

$retired_maintenance_requests = count( $GLOBALS['mcp_test_internal_requests'] );
$retired_operations           = array(
	array(
		'name'      => 'library_maintenance',
		'arguments' => array(
			'action' => 'encrypt_file',
			'data'   => array( 'id' => 9 ),
		),
	),
	array(
		'name'      => 'library_maintenance',
		'arguments' => array(
			'action' => 'sync_og_image',
			'data'   => array(
				'id'        => 9,
				'type'      => 'item',
				'gdrive_id' => 'retired-image',
			),
		),
	),
	array(
		'name'      => 'library_maintenance',
		'arguments' => array(
			'action' => 'migrate_local_media',
		),
	),
	array(
		'name'      => 'library_list',
		'arguments' => array( 'resource' => 'encryption_queue' ),
	),
	array(
		'name'      => 'library_list',
		'arguments' => array( 'resource' => 'og_image_queue' ),
	),
);
foreach ( $retired_operations as $retired_operation ) {
	$dry_retired                         = $retired_operation;
	$dry_retired['arguments']['dry_run'] = true;
	$preview_retired                     = array(
		'name'      => 'library_preview',
		'arguments' => array(
			'tool'      => $retired_operation['name'],
			'arguments' => $retired_operation['arguments'],
		),
	);
	foreach ( array( $retired_operation, $dry_retired, $preview_retired ) as $retired_call ) {
		$retired_result = $server->handle_post(
			mcp_request(
				array(
					'jsonrpc' => '2.0',
					'id'      => 'retired-maintenance',
					'method'  => 'tools/call',
					'params'  => $retired_call,
				)
			)
		);
		$retired_data   = $retired_result->get_data();
		if ( 'library_maintenance' === $retired_call['name'] ) {
			mcp_assert( -32602 === $retired_data['error']['code'], 'Direct calls to the removed maintenance tool return the JSON-RPC unknown-tool error.' );
		} else {
			mcp_assert( true === $retired_data['result']['isError'], 'Retired operations and previews fail before ordinary, dry-run or preview dispatch.' );
		}
	}
}
mcp_assert( count( $GLOBALS['mcp_test_internal_requests'] ) === $retired_maintenance_requests, 'Retired maintenance operations never dispatch a REST request.' );

$cleanup_preview_body = array(
	'all_ids'     => array(
		'free-library/temp/u7-ABCDEFGHIJKL-preview-a.webp',
		'free-library/temp/u7-MNOPQRSTUVWX-selected.webp',
	),
	'selected_id' => 'free-library/temp/u7-MNOPQRSTUVWX-selected.webp',
);

$operation_cases = array(
	array( 'library_get', array( 'resource' => 'quick_filters' ), '/free-library/v1/quick-filters', 'GET' ),
	array(
		'library_update',
		array(
			'resource' => 'quick_filters',
			'data'     => array(
				'expected_revision' => str_repeat( 'a', 64 ),
				'filters'           => array(),
				'enabled'           => false,
				'expected_user_id'  => 19,
			),
		),
		'/free-library/v1/quick-filters',
		'POST',
	),
    array( 'library_get', array( 'resource' => 'doctor' ), '/free-library/v1/doctor', 'GET' ),
    array( 'library_get', array( 'resource' => 'doctor', 'params' => array( 'check' => 'no_cover', 'item' => 42, 'drafts' => true, 'page' => 2, 'per_page' => 100 ) ), '/free-library/v1/doctor', 'GET' ),
    array( 'library_get', array( 'resource' => 'highlights' ), '/free-library/v1/highlights', 'GET' ),
    array( 'library_get', array( 'resource' => 'highlights', 'params' => array( 'context' => 'view', 'lang' => 'pl' ) ), '/free-library/v1/highlights', 'GET' ),
    array( 'library_get', array( 'resource' => 'item_file_trash', 'id' => 42 ), '/free-library/v1/items/42/files/trash', 'GET' ),
    array( 'library_get', array( 'resource' => 'item_file_trash', 'id' => 42, 'params' => array( 'limit' => 25, 'offset' => 50 ) ), '/free-library/v1/items/42/files/trash', 'GET' ),
    array( 'library_list', array( 'resource' => 'items', 'params' => array( 'per_page' => 500, 'page' => 0 ) ), '/free-library/v1/items', 'GET' ),
    array( 'library_search', array( 'resource' => 'items', 'params' => array( 'term' => 'example' ) ), '/free-library/v1/searches/items', 'GET' ),
    array( 'library_search', array( 'resource' => 'authors', 'params' => array( 'term' => 'example' ) ), '/free-library/v1/searches/authors', 'GET' ),
    array( 'library_search', array( 'resource' => 'users', 'params' => array( 'term' => 'example' ) ), '/free-library/v1/searches/users', 'GET' ),
    array( 'library_search', array( 'resource' => 'books', 'params' => array( 'query' => 'example' ) ), '/free-library/v1/searches/books', 'GET' ),
    array( 'library_search', array( 'resource' => 'articles', 'params' => array( 'query' => 'example' ) ), '/free-library/v1/searches/articles', 'GET' ),
    array( 'library_create', array( 'resource' => 'item', 'data' => array( 'title' => 'Test' ) ), '/free-library/v1/items', 'POST' ),
    array( 'library_create', array( 'resource' => 'book_import', 'data' => array( 'title' => 'Imported book' ) ), '/free-library/v1/searches/books/import', 'POST' ),
    array( 'library_ensure', array( 'resource' => 'network_author', 'id' => 1093 ), '/free-library/v1/authors/ensure-network-user/1093', 'POST' ),
    array( 'library_update', array( 'resource' => 'item_patch', 'id' => 42, 'params' => array(), 'data' => array( 'expected_revision' => 5, 'title' => 'MCP patched title' ) ), '/free-library/v1/items/42', 'PATCH' ),
    array( 'library_update', array( 'resource' => 'item_relations', 'id' => 42, 'params' => array(), 'data' => array( 'expected_revision' => 5, 'family' => 'authors', 'mode' => 'replace', 'values' => array() ) ), '/free-library/v1/items/42/relations', 'POST' ),
    array( 'library_update', array( 'resource' => 'item_activity', 'id' => 42, 'params' => array(), 'data' => array( 'expected_revision' => 5 ) ), '/free-library/v1/items/42/activity', 'POST' ),
    array( 'library_update', array( 'resource' => 'item_highlight', 'id' => 42, 'data' => array( 'highlighted' => true ) ), '/free-library/v1/items/42/highlight', 'POST' ),
    array( 'library_update', array( 'resource' => 'highlight_settings', 'data' => array( 'limit' => 12 ) ), '/free-library/v1/highlights/settings', 'POST' ),
    array( 'library_update', array( 'resource' => 'moderation_approve', 'id' => 19, 'data' => array() ), '/free-library/v1/moderation/submissions/19/approve', 'POST' ),
    array( 'library_list', array( 'resource' => 'comments', 'params' => array( 'status' => 'pending' ) ), '/free-library/v1/comments', 'GET' ),
    array( 'library_update', array( 'resource' => 'comment_approve', 'id' => 7, 'data' => array( 'version' => 'as-listed' ) ), '/free-library/v1/comments/7/approve', 'POST' ),
    array( 'library_delete', array( 'resource' => 'term', 'taxonomy' => 'type', 'id' => 4 ), '/free-library/v1/taxonomies/type/terms/4', 'DELETE' ),
	array( 'library_upload', array( 'action' => 'cleanup_previews', 'data' => $cleanup_preview_body ), '/free-library/v1/uploads/previews', 'DELETE' ),
    array( 'library_upload', array( 'action' => 'cancel_staged_file', 'data' => array( 'staged_file_id' => 73 ) ), '/free-library/v1/uploads/staged-file/73', 'DELETE' ),
    array( 'library_toc', array( 'version_id' => 73, 'action' => 'read' ), '/free-library/v1/tocs/versions/73', 'GET' ),
    array( 'library_toc', array( 'version_id' => 73, 'action' => 'replace_draft', 'expected_revision' => 0, 'data' => array( 'source_kind' => 'manual', 'entries' => array( array( 'label' => 'Opening', 'target' => array( 'type' => 'pdf', 'page' => 1 ) ) ) ), 'response' => array( 'mode' => 'full' ) ), '/free-library/v1/tocs/versions/73/draft', 'PUT' ),
    array( 'library_toc', array( 'version_id' => 73, 'action' => 'publish', 'expected_revision' => 1, 'response' => array( 'mode' => 'full' ) ), '/free-library/v1/tocs/versions/73/publish', 'POST' ),
    array( 'library_toc', array( 'version_id' => 73, 'action' => 'contributions' ), '/free-library/v1/tocs/versions/73/contributions', 'GET' ),
    array( 'library_toc', array( 'version_id' => 73, 'action' => 'describe', 'entries' => array( array( 'id' => 'toc_000000000000000000000001', 'genre' => 'paper' ) ) ), '/free-library/v1/tocs/versions/73/contributions', 'PUT' ),
    array( 'library_search', array( 'resource' => 'contents_entries', 'params' => array( 'term' => 'concord', 'page' => 2 ) ), '/free-library/v1/tocs/entries', 'GET' ),
    array( 'library_translation_runs', array( 'action' => 'start', 'item_ids' => array( 1, 2 ), 'target_language' => 'pl', 'idempotency_key' => 'mcp-start-1' ), '/free-library/v1/translation-runs', 'POST' ),
    array( 'library_translation_runs', array( 'action' => 'status', 'run' => 'run-123', 'detail' => true ), '/free-library/v1/translation-runs/run-123', 'GET' ),
    array( 'library_translation_runs', array( 'action' => 'claim', 'run' => 'run-123', 'known_manifest_hash' => str_repeat( 'c', 64 ) ), '/free-library/v1/translation-runs/run-123/claim', 'POST' ),
    array( 'library_translation_runs', array( 'action' => 'get_batch', 'run' => 'run-123', 'batch' => 7, 'lease_token' => str_repeat( 'a', 64 ) ), '/free-library/v1/translation-runs/run-123/batches/7/packet', 'POST' ),
    array( 'library_translation_runs', array( 'action' => 'overview', 'target_language' => 'pl' ), '/free-library/v1/translation-runs/overview', 'GET' ),
    array( 'library_translation_review', array( 'action' => 'summary' ), '/free-library/v1/translation-review/summary', 'GET' ),
    array( 'library_translation_review', array( 'action' => 'items', 'language' => 'pl', 'refs' => array( 'item.1', 'item.2' ) ), '/free-library/v1/translation-review/items', 'GET' ),
    array( 'library_translation_review', array( 'action' => 'item', 'ref' => 'item.1', 'language' => 'pl' ), '/free-library/v1/translation-review/items/item.1', 'GET' ),
    array( 'library_translation_review', array( 'action' => 'save', 'ref' => 'item.1', 'language' => 'pl', 'source_hash' => str_repeat( 'a', 64 ), 'revision' => 1, 'passages' => array( array( 'key' => 'title', 'fingerprint' => str_repeat( 'b', 64 ), 'text' => 'Title' ) ) ), '/free-library/v1/translation-review/items/item.1', 'POST' ),
    array( 'library_translation_review', array( 'action' => 'publish', 'ref' => 'item.1', 'language' => 'pl', 'source_hash' => str_repeat( 'a', 64 ), 'revision' => 1 ), '/free-library/v1/translation-review/items/item.1', 'POST' ),
    array( 'library_translation_review', array( 'action' => 'check', 'ref' => 'item.1', 'language' => 'pl', 'source_hash' => str_repeat( 'a', 64 ), 'version' => 2, 'doubts' => array( 'title' ) ), '/free-library/v1/translation-review/items/item.1', 'POST' ),
    array( 'library_translation_review', array( 'action' => 'withdraw', 'ref' => 'item.1', 'language' => 'pl', 'source_hash' => str_repeat( 'a', 64 ), 'revision' => 1 ), '/free-library/v1/translation-review/items/item.1', 'POST' ),
    array( 'library_translation_review', array( 'action' => 'discard', 'ref' => 'item.1', 'language' => 'pl', 'source_hash' => str_repeat( 'a', 64 ), 'revision' => 1 ), '/free-library/v1/translation-review/items/item.1', 'POST' ),
    array( 'library_translation_review', array( 'action' => 'history', 'ref' => 'item.1', 'language' => 'pl' ), '/free-library/v1/translation-review/items/item.1/history', 'GET' ),
    array( 'library_translation_review', array( 'action' => 'version', 'ref' => 'item.1', 'language' => 'pl', 'version_id' => 3 ), '/free-library/v1/translation-review/items/item.1/history/3', 'GET' ),
    array( 'library_translation_review', array( 'action' => 'confirm', 'ref' => 'item.1', 'language' => 'pl', 'source_hash' => str_repeat( 'a', 64 ), 'revision' => 1 ), '/free-library/v1/translation-review/items/item.1', 'POST' ),
    array( 'library_translation_review', array( 'action' => 'accept', 'ref' => 'item.1', 'language' => 'pl', 'source_hash' => str_repeat( 'a', 64 ), 'revision' => 1 ), '/free-library/v1/translation-review/items/item.1', 'POST' ),
    array( 'library_translation_review', array( 'action' => 'return', 'ref' => 'item.1', 'language' => 'pl', 'source_hash' => str_repeat( 'a', 64 ), 'revision' => 1, 'note' => 'Fix it.' ), '/free-library/v1/translation-review/items/item.1', 'POST' ),
    array( 'library_translation_review', array( 'action' => 'restore', 'ref' => 'item.1', 'language' => 'pl', 'version_id' => 3, 'revision' => 1 ), '/free-library/v1/translation-review/items/item.1/history/3/restore', 'POST' ),
    array( 'library_translation_review', array( 'action' => 'suggestions', 'language' => 'pl', 'ref' => 'item.1', 'state' => 'open', 'page' => 1 ), '/free-library/v1/translation-review/suggestions', 'GET' ),
    array( 'library_translation_review', array( 'action' => 'decide_suggestion', 'suggestion_id' => 7, 'state' => 'applied', 'note' => 'ok' ), '/free-library/v1/translation-review/suggestions/7', 'POST' ),
);

foreach ( $operation_cases as $case_index => $case ) {
    $case_arguments = $case[1];
    if ( in_array( $case[0], array( 'library_get', 'library_list', 'library_search' ), true ) && ! isset( $case_arguments['response'] ) ) {
        $case_arguments['response'] = array( 'mode' => 'full' );
    }
    $operation_response = $server->handle_post(
        mcp_request(
            array(
                'jsonrpc' => '2.0',
                'id' => 20 + $case_index,
                'method' => 'tools/call',
                'params' => array( 'name' => $case[0], 'arguments' => $case_arguments ),
            )
        )
    );
    $operation_result = $operation_response->get_data()['result'];
    if ( in_array( $case[0], array( 'library_translation_runs', 'library_translation_review' ), true ) ) {
        mcp_assert( ! isset( $operation_result['structuredContent'] ) && false === $operation_result['isError'] && isset( $operation_result['content'][0]['text'] ), 'The translation tools should return one text part without an envelope.' );
        $operation_data = json_decode( $operation_result['content'][0]['text'], true );
    } else {
        $operation_data = $operation_result['structuredContent']['data'];
    }
    mcp_assert( $case[2] === $operation_data['route'], $case[0] . ' should map to the expected REST route.' );
    mcp_assert( $case[3] === $GLOBALS['mcp_test_last_internal_request']->get_method(), $case[0] . ' should use the expected HTTP method.' );
	if ( 'cleanup_previews' === ( $case[1]['action'] ?? '' ) ) {
		mcp_assert(
			$cleanup_preview_body === $operation_data['body']
			&& $cleanup_preview_body === $GLOBALS['mcp_test_last_internal_request']->get_json_params(),
			'Preview cleanup should forward the exact canonical owned-path JSON body through the native REST mock.'
		);
		mcp_assert( 'application/json' === $GLOBALS['mcp_test_last_internal_request']->get_header( 'Content-Type' ), 'Preview cleanup should dispatch its body as JSON.' );
	}
    if ( 0 === strpos( $case[2], '/free-library/v1/searches/' ) ) {
        $registered_route = ltrim( $case[2], '/' );
        mcp_assert(
            isset( $GLOBALS['mcp_test_routes'][ $registered_route ] ),
            $case[0] . ' should map to an actually registered search REST route.'
        );
        $registered_method = false;
        foreach ( $GLOBALS['mcp_test_routes'][ $registered_route ] as $handler ) {
            $methods = array_map( 'trim', explode( ',', strtoupper( (string) ( $handler['methods'] ?? '' ) ) ) );
            if ( in_array( $case[3], $methods, true ) ) {
                $registered_method = true;
                break;
            }
        }
        mcp_assert(
            $registered_method,
            $case[0] . ' should use a method accepted by the registered search REST route.'
        );
    }
	if ( 'library_list' === $case[0] && 'items' === $case[1]['resource'] ) {
        mcp_assert( 100 === $operation_data['query']['per_page'] && 1 === $operation_data['query']['page'], 'List pagination should be clamped to safe bounds.' );
    }
    if ( 'library_get' === $case[0] && 'item_file_trash' === ( $case[1]['resource'] ?? '' ) ) {
        $expected_limit = isset( $case[1]['params']['limit'] ) ? $case[1]['params']['limit'] : 50;
        $expected_offset = isset( $case[1]['params']['offset'] ) ? $case[1]['params']['offset'] : 0;
        mcp_assert( $expected_limit === $operation_data['query']['limit'] && $expected_offset === $operation_data['query']['offset'], 'Trashed-version reads should forward only validated pagination with bounded defaults.' );
    }
    if ( 'library_toc' === $case[0] && 'read' === $case[1]['action'] ) {
        mcp_assert( 'edit' === $operation_data['query']['context'], 'TOC reads should request the authorized editable state rather than the public projection.' );
    }
    if ( 'library_toc' === $case[0] && 'replace_draft' === $case[1]['action'] ) {
        mcp_assert( 0 === $operation_data['body']['expected_revision'] && 'manual' === $operation_data['body']['source_kind'], 'TOC draft replacement should bind the exact revision and source kind into the REST body.' );
        mcp_assert( 1 === $operation_data['body']['entries'][0]['target']['page'], 'TOC draft replacement should preserve its one-based page target.' );
        mcp_assert( 'application/json' === $GLOBALS['mcp_test_last_internal_request']->get_header( 'Content-Type' ), 'TOC draft replacement should dispatch an actual JSON request.' );
        mcp_assert( $operation_data['body'] === $GLOBALS['mcp_test_last_internal_request']->get_json_params(), 'TOC draft replacement JSON should preserve its exact REST body.' );
    }
    if ( 'library_toc' === $case[0] && 'publish' === $case[1]['action'] ) {
        mcp_assert( array( 'expected_revision' => 1 ) === $operation_data['body'], 'TOC publication should send only the exact revision guard.' );
        mcp_assert( 'application/json' === $GLOBALS['mcp_test_last_internal_request']->get_header( 'Content-Type' ), 'TOC publication should dispatch an actual JSON request.' );
        mcp_assert( $operation_data['body'] === $GLOBALS['mcp_test_last_internal_request']->get_json_params(), 'TOC publication JSON should preserve its exact revision guard.' );
    }
    if ( 'item_patch' === ( $case[1]['resource'] ?? '' ) ) {
        mcp_assert( array( 'expected_revision' => 5, 'title' => 'MCP patched title' ) === $operation_data['body'], 'item_patch should dispatch the normalized metadata body unchanged.' );
        mcp_assert( array() === $operation_data['query'], 'item_patch should never forward query parameters.' );
        mcp_assert( $operation_data['body'] === $GLOBALS['mcp_test_last_internal_request']->get_json_params(), 'item_patch JSON should match the resolved REST body.' );
    }
    if ( 'item_relations' === ( $case[1]['resource'] ?? '' ) ) {
        mcp_assert( array( 'expected_revision' => 5, 'family' => 'authors', 'mode' => 'replace', 'values' => array() ) === $operation_data['body'], 'item_relations should dispatch the normalized explicit set body unchanged.' );
        mcp_assert( array() === $operation_data['query'], 'item_relations should never forward query parameters.' );
    }
    if ( 'item_activity' === ( $case[1]['resource'] ?? '' ) ) {
        mcp_assert( array( 'expected_revision' => 5 ) === $operation_data['body'], 'item_activity should dispatch its exact revision-only body unchanged.' );
        mcp_assert( array() === $operation_data['query'], 'item_activity should never forward query parameters.' );
    }
    if ( 'doctor' === ( $case[1]['resource'] ?? '' ) ) {
        mcp_assert( ( $case[1]['params'] ?? array() ) === $operation_data['query'], 'Library Doctor reads should forward exactly the params they were given.' );
    }
    if ( 'highlights' === ( $case[1]['resource'] ?? '' ) ) {
        $expected_context = isset( $case[1]['params']['context'] ) ? $case[1]['params']['context'] : 'edit';
        mcp_assert( $expected_context === $operation_data['query']['context'], 'Homepage highlight reads should resolve the requested or management context.' );
        if ( isset( $case[1]['params']['lang'] ) ) {
            mcp_assert( $case[1]['params']['lang'] === $operation_data['query']['lang'], 'Homepage highlight reads should preserve the requested language.' );
        }
    }
    if ( 'item_highlight' === ( $case[1]['resource'] ?? '' ) ) {
        mcp_assert( array( 'highlighted' => true ) === $operation_data['body'], 'Item highlight writes should dispatch the exact boolean command body.' );
        mcp_assert( array() === $operation_data['query'], 'Item highlight writes should never forward query parameters.' );
        mcp_assert( $operation_data['body'] === $GLOBALS['mcp_test_last_internal_request']->get_json_params(), 'Item highlight JSON should match the resolved REST body.' );
    }
    if ( 'highlight_settings' === ( $case[1]['resource'] ?? '' ) ) {
        mcp_assert( array( 'limit' => 12 ) === $operation_data['body'], 'Highlight settings should dispatch the exact partial body.' );
        mcp_assert( array() === $operation_data['query'], 'Highlight settings should never forward query parameters.' );
        mcp_assert( $operation_data['body'] === $GLOBALS['mcp_test_last_internal_request']->get_json_params(), 'Highlight settings JSON should match the resolved REST body.' );
    }
}

$trash_read_request_count = count( $GLOBALS['mcp_test_internal_requests'] );
$invalid_trash_reads = array(
    array( 'resource' => 'item_file_trash' ),
    array( 'resource' => 'item_file_trash', 'id' => '42' ),
    array( 'resource' => 'item_file_trash', 'id' => 42, 'force' => true ),
    array( 'resource' => 'item_file_trash', 'id' => 42, 'params' => array( 'limit' => 10, 'force' => true ) ),
    array( 'resource' => 'item_file_trash', 'id' => 42, 'params' => array( 'limit' => 0 ) ),
    array( 'resource' => 'item_file_trash', 'id' => 42, 'params' => array( 'limit' => 101 ) ),
    array( 'resource' => 'item_file_trash', 'id' => 42, 'params' => array( 'limit' => '10' ) ),
    array( 'resource' => 'item_file_trash', 'id' => 42, 'params' => array( 'offset' => -1 ) ),
    array( 'resource' => 'item_file_trash', 'id' => 42, 'params' => 'limit=10' ),
);
foreach ( $invalid_trash_reads as $invalid_trash_read ) {
    $invalid_trash_call = $server->handle_post( mcp_request( array(
        'jsonrpc' => '2.0', 'id' => 'invalid-item-file-trash-read', 'method' => 'tools/call',
        'params' => array( 'name' => 'library_get', 'arguments' => $invalid_trash_read ),
    ) ) );
    mcp_assert( true === $invalid_trash_call->get_data()['result']['isError'], 'Invalid or overridden trash-read arguments must fail closed.' );
}
mcp_assert( $trash_read_request_count === count( $GLOBALS['mcp_test_internal_requests'] ), 'Invalid trash pagination must not dispatch a REST request.' );

$command_request_count = count( $GLOBALS['mcp_test_internal_requests'] );
$invalid_command_calls = array(
    array( 'resource' => 'item_patch', 'id' => -42, 'data' => array( 'expected_revision' => 5 ) ),
    array( 'resource' => 'item_relations', 'id' => '42', 'data' => array( 'expected_revision' => 5, 'family' => 'authors', 'mode' => 'replace', 'values' => array() ) ),
    array( 'resource' => 'item_activity', 'id' => true, 'data' => array( 'expected_revision' => 5 ) ),
    array( 'resource' => 'item_patch', 'id' => 42, 'params' => array( 'query' => 'override' ), 'data' => array( 'expected_revision' => 5, 'title' => 'Rejected' ) ),
    array( 'resource' => 'item_relations', 'id' => 42, 'params' => array( 'query' => 'override' ), 'data' => array( 'expected_revision' => 5, 'family' => 'authors', 'mode' => 'replace', 'values' => array() ) ),
    array( 'resource' => 'item_activity', 'id' => 42, 'params' => array( 'query' => 'override' ), 'data' => array( 'expected_revision' => 5 ) ),
    array( 'resource' => 'item_patch', 'id' => 42, 'data' => array( 'expected_revision' => 5, 'unknown' => 'Rejected' ) ),
    array( 'resource' => 'item_activity', 'id' => 42, 'data' => array( 'expected_revision' => 5, 'title' => 'Rejected' ) ),
);
foreach ( $invalid_command_calls as $invalid_command_arguments ) {
    $invalid_command = $server->handle_post( mcp_request( array(
        'jsonrpc' => '2.0',
        'id'      => 'invalid-item-command',
        'method'  => 'tools/call',
        'params'  => array( 'name' => 'library_update', 'arguments' => $invalid_command_arguments ),
    ) ) );
    mcp_assert( true === $invalid_command->get_data()['result']['isError'], 'Invalid item commands must fail before REST dispatch.' );
}
mcp_assert( $command_request_count === count( $GLOBALS['mcp_test_internal_requests'] ), 'Invalid item commands and query overrides must not dispatch REST.' );

$quick_schema = mcp_schema_variant_for_resource( $update_schema, 'quick_filters' );
mcp_assert( array( 'expected_revision', 'filters', 'enabled' ) === $quick_schema['properties']['data']['required'], 'Quick-filter MCP writes require the complete revisioned state.' );
mcp_assert( 'integer' === $quick_schema['properties']['data']['properties']['expected_user_id']['type'] && 1 === $quick_schema['properties']['data']['properties']['expected_user_id']['minimum'], 'Quick-filter MCP schemas advertise only positive native actor IDs.' );
mcp_assert( 'object' === $quick_schema['properties']['data']['properties']['filters']['items']['properties']['params']['type'], 'Quick-filter parameter maps have an object wire schema.' );
$quick_request_count = count( $GLOBALS['mcp_test_internal_requests'] );
foreach ( array(
	array(),
	array(
		'filters' => array(),
		'enabled' => true,
	),
	array(
		'expected_revision' => str_repeat( 'a', 64 ),
		'filters'           => array(),
	),
	array(
		'expected_revision' => str_repeat( 'a', 64 ),
		'filters'           => array(),
		'enabled'           => 1,
	),
	array(
		'expected_revision' => str_repeat( 'a', 64 ),
		'filters'           => array(),
		'enabled'           => false,
		'expected_user_id'  => '19',
	),
) as $quick_invalid_data ) {
	$quick_invalid = $server->handle_post(
		mcp_request(
			array(
				'jsonrpc' => '2.0',
				'id'      => 'invalid-quick-filters',
				'method'  => 'tools/call',
				'params'  => array(
					'name'      => 'library_update',
					'arguments' => array(
						'resource' => 'quick_filters',
						'data'     => $quick_invalid_data,
					),
				),
			)
		)
	);
	mcp_assert( true === $quick_invalid->get_data()['result']['isError'], 'Incomplete or coercive quick-filter MCP commands refuse before REST dispatch.' );
}
mcp_assert( count( $GLOBALS['mcp_test_internal_requests'] ) === $quick_request_count, 'Invalid quick-filter MCP commands have no REST effects.' );

$doctor_request_count = count( $GLOBALS['mcp_test_internal_requests'] );
$invalid_doctor_reads = array(
    array( 'resource' => 'doctor', 'id' => 42 ),
    array( 'resource' => 'doctor', 'params' => 'no_cover' ),
    array( 'resource' => 'doctor', 'params' => array( 'check' => 'everything' ) ),
    array( 'resource' => 'doctor', 'params' => array( 'item' => 0 ) ),
    array( 'resource' => 'doctor', 'params' => array( 'item' => '42' ) ),
    array( 'resource' => 'doctor', 'params' => array( 'drafts' => 1 ) ),
    array( 'resource' => 'doctor', 'params' => array( 'page' => 0 ) ),
    array( 'resource' => 'doctor', 'params' => array( 'per_page' => 101 ) ),
    array( 'resource' => 'doctor', 'params' => array( 'repair' => true ) ),
);
foreach ( $invalid_doctor_reads as $invalid_doctor_arguments ) {
    $invalid_doctor_read = $server->handle_post( mcp_request( array(
        'jsonrpc' => '2.0',
        'id'      => 'invalid-doctor-read',
        'method'  => 'tools/call',
        'params'  => array( 'name' => 'library_get', 'arguments' => $invalid_doctor_arguments ),
    ) ) );
    mcp_assert( true === $invalid_doctor_read->get_data()['result']['isError'], 'Invalid Library Doctor reads must fail before REST dispatch.' );
}
mcp_assert( $doctor_request_count === count( $GLOBALS['mcp_test_internal_requests'] ), 'Invalid Library Doctor reads have no REST effects.' );

$highlight_request_count = count( $GLOBALS['mcp_test_internal_requests'] );
$invalid_highlight_reads = array(
    array( 'resource' => 'highlights', 'params' => array( 'context' => 'unsupported' ) ),
    array( 'resource' => 'highlights', 'params' => array( 'context' => 1 ) ),
    array( 'resource' => 'highlights', 'params' => array( 'lang' => 7 ) ),
    array( 'resource' => 'highlights', 'params' => array( 'page' => 2 ) ),
    array( 'resource' => 'highlights', 'id' => 42 ),
);
foreach ( $invalid_highlight_reads as $invalid_highlight_read_arguments ) {
    $invalid_highlight_read = $server->handle_post( mcp_request( array(
        'jsonrpc' => '2.0',
        'id'      => 'invalid-highlight-read',
        'method'  => 'tools/call',
        'params'  => array( 'name' => 'library_get', 'arguments' => $invalid_highlight_read_arguments ),
    ) ) );
    mcp_assert( true === $invalid_highlight_read->get_data()['result']['isError'], 'Invalid homepage highlight reads must fail before REST dispatch.' );
}

$invalid_highlight_writes = array(
    array( 'resource' => 'item_highlight', 'id' => 0, 'data' => array( 'highlighted' => true ) ),
    array( 'resource' => 'item_highlight', 'id' => '42', 'data' => array( 'highlighted' => true ) ),
    array( 'resource' => 'item_highlight', 'id' => 42, 'data' => array( 'highlighted' => 1 ) ),
    array( 'resource' => 'item_highlight', 'id' => 42, 'data' => array( 'highlighted' => true, 'extra' => false ) ),
    array( 'resource' => 'item_highlight', 'id' => 42, 'params' => array( 'context' => 'view' ), 'data' => array( 'highlighted' => true ) ),
    array( 'resource' => 'item_highlight', 'id' => 42, 'slug' => 'ignored', 'data' => array( 'highlighted' => true ) ),
    array( 'resource' => 'item_highlight', 'id' => 42, 'extra' => true, 'data' => array( 'highlighted' => true ) ),
    array( 'resource' => 'highlight_settings', 'data' => array() ),
    array( 'resource' => 'highlight_settings', 'data' => array( 'unknown' => true ) ),
    array( 'resource' => 'highlight_settings', 'data' => array( 'enabled' => 1 ) ),
    array( 'resource' => 'highlight_settings', 'data' => array( 'mode' => 'grid' ) ),
    array( 'resource' => 'highlight_settings', 'data' => array( 'limit' => 0 ) ),
    array( 'resource' => 'highlight_settings', 'data' => array( 'limit' => 25 ) ),
    array( 'resource' => 'highlight_settings', 'id' => 42, 'data' => array( 'enabled' => true ) ),
    array( 'resource' => 'highlight_settings', 'slug' => 'ignored', 'data' => array( 'enabled' => true ) ),
    array( 'resource' => 'highlight_settings', 'params' => array( 'page' => 2 ), 'data' => array( 'enabled' => true ) ),
    array( 'resource' => 'highlight_settings', 'extra' => true, 'data' => array( 'enabled' => true ) ),
);
foreach ( $invalid_highlight_writes as $invalid_highlight_write_arguments ) {
    $invalid_highlight_write = $server->handle_post( mcp_request( array(
        'jsonrpc' => '2.0',
        'id'      => 'invalid-highlight-write',
        'method'  => 'tools/call',
        'params'  => array( 'name' => 'library_update', 'arguments' => $invalid_highlight_write_arguments ),
    ) ) );
    mcp_assert( true === $invalid_highlight_write->get_data()['result']['isError'], 'Invalid homepage highlight writes must fail before REST dispatch.' );
}
mcp_assert( $highlight_request_count === count( $GLOBALS['mcp_test_internal_requests'] ), 'Invalid homepage highlight reads and writes must not dispatch REST.' );

$search_request_count = count( $GLOBALS['mcp_test_internal_requests'] );
foreach ( array( 'items', 'authors', 'users' ) as $internal_resource ) {
    $alias_call = $server->handle_post( mcp_request( array(
        'jsonrpc' => '2.0',
        'id'      => 'search-alias-' . $internal_resource,
        'method'  => 'tools/call',
        'params'  => array( 'name' => 'library_search', 'arguments' => array( 'resource' => $internal_resource, 'params' => array( 'query' => 'alias-' . $internal_resource, 'page' => 2 ), 'response' => array( 'mode' => 'full' ) ) ),
    ) ) );
    $alias_data = $alias_call->get_data()['result']['structuredContent']['data'];
    mcp_assert( false === $alias_call->get_data()['result']['isError'], 'Internal query aliases should dispatch for ' . $internal_resource . '.' );
    mcp_assert( 'alias-' . $internal_resource === $alias_data['query']['term'] && ! array_key_exists( 'query', $alias_data['query'] ), 'Internal query aliases should normalize to term for ' . $internal_resource . '.' );
    mcp_assert( 2 === $alias_data['query']['page'], 'Internal query aliases should preserve unrelated filters for ' . $internal_resource . '.' );
}

$same_alias_call = $server->handle_post( mcp_request( array(
    'jsonrpc' => '2.0',
    'id'      => 'search-same-alias',
    'method'  => 'tools/call',
    'params'  => array( 'name' => 'library_search', 'arguments' => array( 'resource' => 'authors', 'params' => array( 'term' => 'same', 'query' => 'same' ), 'response' => array( 'mode' => 'full' ) ) ),
) ) );
mcp_assert( false === $same_alias_call->get_data()['result']['isError'], 'Matching internal term/query values should remain compatible.' );
mcp_assert( 'same' === $same_alias_call->get_data()['result']['structuredContent']['data']['query']['term'] && ! array_key_exists( 'query', $same_alias_call->get_data()['result']['structuredContent']['data']['query'] ), 'Matching internal aliases should collapse to canonical term.' );

$invalid_search_cases = array(
    array( 'items', array() ),
    array( 'authors', array( 'term' => null ) ),
    array( 'users', array( 'term' => '   ' ) ),
    array( 'items', array( 'query' => null ) ),
    array( 'authors', array( 'term' => 'one', 'query' => 'two' ) ),
    array( 'books', array() ),
    array( 'articles', array( 'query' => null ) ),
    array( 'books', array( 'query' => '   ' ) ),
);
foreach ( $invalid_search_cases as $invalid_search_case ) {
    $invalid_search = $server->handle_post( mcp_request( array(
        'jsonrpc' => '2.0',
        'id'      => 'invalid-search',
        'method'  => 'tools/call',
        'params'  => array( 'name' => 'library_search', 'arguments' => array( 'resource' => $invalid_search_case[0], 'params' => $invalid_search_case[1] ) ),
    ) ) );
    $invalid_search_result = $invalid_search->get_data()['result'];
    mcp_assert( true === $invalid_search_result['isError'], 'Invalid search terms should fail at the MCP boundary.' );
    mcp_assert( 'free_library_mcp_invalid_arguments' === $invalid_search_result['structuredContent']['data']['code'], 'Invalid search terms should use the existing invalid_arguments result shape.' );
}
mcp_assert( $search_request_count + 4 === count( $GLOBALS['mcp_test_internal_requests'] ), 'Rejected search arguments should not dispatch REST requests.' );

$external_params = array( 'query' => 'book', 'search_by' => 'isbn', 'page' => 4, 'api' => 'openlibrary', 'exact' => '1', 'term' => 'provider-specific' );
$external_search = $server->handle_post( mcp_request( array(
    'jsonrpc' => '2.0',
    'id'      => 'external-search',
    'method'  => 'tools/call',
    'params'  => array( 'name' => 'library_search', 'arguments' => array( 'resource' => 'books', 'params' => $external_params, 'response' => array( 'mode' => 'full' ) ) ),
) ) );
$external_data = $external_search->get_data()['result']['structuredContent']['data'];
mcp_assert( false === $external_search->get_data()['result']['isError'], 'External search query should dispatch.' );
mcp_assert( $external_params === $external_data['query'], 'External provider parameters should pass through unchanged.' );

$issue_call = static function ( array $arguments, string $tool = 'library_create' ) use ( $server ) {
	return $server->handle_post( mcp_request( array(
		'jsonrpc' => '2.0',
		'id'      => 'periodical-issue',
		'method'  => 'tools/call',
		'params'  => array( 'name' => $tool, 'arguments' => $arguments ),
	) ) )->get_data()['result'];
};
$issue_data = array(
	'periodical_id' => 3,
	'key'           => 'open-door-vol2-no3-a1',
	'date'          => 'April 1931',
	'volume'        => '2',
	'number'        => '3',
	'version_id'    => 41,
);
$issue_body = $issue_data;
unset( $issue_body['periodical_id'] );
$issue_arguments = array( 'resource' => 'periodical_issue', 'data' => $issue_data );

$issue_created = $issue_call( $issue_arguments );
mcp_assert( false === $issue_created['isError'] && '/free-library/v1/items/3/issues' === $GLOBALS['mcp_test_last_internal_request']->get_route() && 'POST' === $GLOBALS['mcp_test_last_internal_request']->get_method(), 'A new issue should be posted below its periodical.' );
mcp_assert( $issue_body === $GLOBALS['mcp_test_last_internal_request']->get_json_params(), 'A new issue should send exactly what was given, without periodical_id or dry_run.' );

$issue_receipt = array(
	'created'     => false,
	'dry_run'     => true,
	'issue'       => array( 'id' => null, 'title' => 'The Open Door, Vol. 2, No. 3' ),
	'version_id'  => 41,
	'taken_over'  => array( 'publisher' => 'Lantern Press' ),
	'same_number' => array( 'total' => 0, 'issues' => array() ),
);
foreach ( array(
	'dry_run'         => array( $issue_arguments + array( 'dry_run' => true ), 'library_create' ),
	'library_preview' => array( array( 'tool' => 'library_create', 'arguments' => $issue_arguments ), 'library_preview' ),
) as $issue_preview_label => $issue_preview_call ) {
	$GLOBALS['mcp_test_rest_fixture'] = $issue_receipt;
	$issue_request_count              = count( $GLOBALS['mcp_test_internal_requests'] );
	$issue_preview                    = $issue_call( $issue_preview_call[0], $issue_preview_call[1] );
	$issue_preview_data               = json_decode( (string) wp_json_encode( $issue_preview['structuredContent']['data'] ), true );
	mcp_assert( false === $issue_preview['isError'] && $issue_request_count + 1 === count( $GLOBALS['mcp_test_internal_requests'] ), $issue_preview_label . ' of a new issue should ask the route once.' );
	mcp_assert( true === $GLOBALS['mcp_test_last_internal_request']->get_json_params()['dry_run'], $issue_preview_label . ' of a new issue should reach the route as its dry run.' );
	mcp_assert( true === $issue_preview_data['dry_run'] && false === $issue_preview_data['executed'] && $issue_receipt === $issue_preview_data['command_preview'], $issue_preview_label . ' of a new issue should be marked as a preview and carry the answer of the route.' );
}
$issue_compact = $issue_call( $issue_arguments + array( 'dry_run' => true, 'response' => array( 'mode' => 'compact' ) ) );
$issue_compact = json_decode( (string) wp_json_encode( $issue_compact['structuredContent']['data']['command_preview'] ), true );
mcp_assert( ! isset( $issue_compact['taken_over'] ) && 41 === $issue_compact['version_id'], 'A compact receipt leaves out what was taken over.' );
$GLOBALS['mcp_test_rest_fixture'] = array( 'code' => 'issue_number_exists', 'message' => 'There is one.', 'data' => array( 'status' => 409 ) );
$GLOBALS['mcp_test_rest_status']  = 409;
$issue_refused                    = $issue_call( $issue_arguments + array( 'dry_run' => true ) );
$issue_refused_data               = json_decode( (string) wp_json_encode( $issue_refused['structuredContent'] ), true );
mcp_assert( true === $issue_refused['isError'] && 409 === $issue_refused_data['status'] && 'issue_number_exists' === $issue_refused_data['data']['code'], 'A dry run should pass on what the route refuses.' );
$GLOBALS['mcp_test_rest_fixture'] = null;
$GLOBALS['mcp_test_rest_status']  = 200;

$issue_request_count = count( $GLOBALS['mcp_test_internal_requests'] );
foreach ( array(
	'data.periodical_id'     => array( 'periodical_id' => '3' ) + $issue_data,
	'data.visibility'        => $issue_data + array( 'visibility' => 'public' ),
	'data.parent_id'         => $issue_data + array( 'parent_id' => 1 ),
	'data.number'            => array( 'number' => 3 ) + $issue_data,
	'data.status'            => $issue_data + array( 'status' => 'private' ),
	'data.version_id'        => array( 'version_id' => 0 ) + $issue_data,
	'data.allow_same_number' => $issue_data + array( 'allow_same_number' => 'yes' ),
) as $issue_wrong_key => $issue_wrong_data ) {
	$issue_wrong = $issue_call( array( 'resource' => 'periodical_issue', 'data' => $issue_wrong_data ) );
	mcp_assert( true === $issue_wrong['isError'] && false !== strpos( (string) wp_json_encode( $issue_wrong['structuredContent'] ), $issue_wrong_key ), 'A refusal should name ' . $issue_wrong_key . '.' );
}
mcp_assert( true === $issue_call( $issue_arguments + array( 'params' => array() ) )['isError'], 'A new issue takes no params.' );
mcp_assert( $issue_request_count === count( $GLOBALS['mcp_test_internal_requests'] ), 'Refused arguments must not reach the route.' );

// A merge of people is looked at with the route's own dry run.
$merge_data      = array( 'primary_id' => 1, 'merge_ids' => array( 2 ), 'make_pseudonyms' => true );
$merge_arguments = array( 'resource' => 'author_merge', 'data' => $merge_data );
foreach ( array(
	'dry_run'         => array( $merge_arguments + array( 'dry_run' => true ), 'library_update' ),
	'library_preview' => array( array( 'tool' => 'library_update', 'arguments' => $merge_arguments ), 'library_preview' ),
) as $merge_way => list( $merge_call, $merge_tool ) ) {
	$merge_preview = $issue_call( $merge_call, $merge_tool );
	mcp_assert( false === $merge_preview['isError'] && '/free-library/v1/authors/merge' === $GLOBALS['mcp_test_last_internal_request']->get_route(), 'A merge preview should ask the merge route: ' . $merge_way );
	mcp_assert( $merge_data + array( 'dry_run' => true ) === $GLOBALS['mcp_test_last_internal_request']->get_json_params(), 'A merge preview must never send a merge: ' . $merge_way );
}

$create_term_branch = mcp_schema_variant_for_resource( $tools_by_name['library_create']['inputSchema'], 'term' );
$term_data_schema = $create_term_branch['properties']['data'];
mcp_assert( isset( $term_data_schema['properties']['name'], $term_data_schema['properties']['term_name'], $term_data_schema['properties']['parent'], $term_data_schema['properties']['term_parent'] ), 'Term branches should publish canonical and legacy term fields.' );
$term_request_count = count( $GLOBALS['mcp_test_internal_requests'] );
$term_create = $server->handle_post( mcp_request( array(
    'jsonrpc' => '2.0',
    'id'      => 'term-create-canonical',
    'method'  => 'tools/call',
    'params'  => array( 'name' => 'library_create', 'arguments' => array( 'resource' => 'term', 'taxonomy' => 'content_category', 'data' => array( 'name' => 'Canonical term', 'description' => 'A description', 'parent' => 7 ) ) ),
) ) );
$term_create_result = $term_create->get_data()['result'];
mcp_assert( false === $term_create_result['isError'], 'Canonical term fields should dispatch.' );
mcp_assert( array( 'name' => 'Canonical term', 'description' => 'A description', 'parent' => 7 ) === $term_create_result['structuredContent']['data']['body'], 'Canonical term fields should reach REST in canonical form.' );

$term_legacy = $server->handle_post( mcp_request( array(
    'jsonrpc' => '2.0',
    'id'      => 'term-create-legacy',
    'method'  => 'tools/call',
    'params'  => array( 'name' => 'library_create', 'arguments' => array( 'resource' => 'term', 'taxonomy' => 'type', 'data' => array( 'term_name' => 'Legacy term', 'term_description' => 'Legacy description', 'term_parent' => '0' ) ) ),
) ) );
$term_legacy_result = $term_legacy->get_data()['result'];
mcp_assert( false === $term_legacy_result['isError'], 'Legacy term aliases should dispatch.' );
mcp_assert( array( 'name' => 'Legacy term', 'description' => 'Legacy description', 'parent' => '0' ) === $term_legacy_result['structuredContent']['data']['body'], 'Legacy term aliases should map to canonical REST fields while preserving raw values for one REST normalization pass.' );

$term_update = $server->handle_post( mcp_request( array(
    'jsonrpc' => '2.0',
    'id'      => 'term-update-canonical',
    'method'  => 'tools/call',
    'params'  => array( 'name' => 'library_update', 'arguments' => array( 'resource' => 'term', 'taxonomy' => 'collection_type', 'id' => 9, 'data' => array( 'name' => 'Updated term', 'description' => 'Updated description', 'parent' => 4 ) ) ),
) ) );
$term_update_result = $term_update->get_data()['result'];
mcp_assert( false === $term_update_result['isError'], 'Canonical term fields should dispatch through updates.' );
mcp_assert( array( 'name' => 'Updated term', 'description' => 'Updated description', 'parent' => 4 ) === $term_update_result['structuredContent']['data']['body'], 'Term updates should reach REST in canonical form.' );

$term_update_preview = $server->handle_post( mcp_request( array(
    'jsonrpc' => '2.0',
    'id'      => 'term-update-preview',
    'method'  => 'tools/call',
    'params'  => array( 'name' => 'library_preview', 'arguments' => array( 'tool' => 'library_update', 'arguments' => array( 'resource' => 'term', 'taxonomy' => 'collection_type', 'id' => 9, 'data' => array( 'term_name' => 'Preview term', 'term_description' => 'Preview description', 'term_parent' => 3 ) ) ) ),
) ) );
$term_preview_result = $term_update_preview->get_data()['result'];
mcp_assert( false === $term_preview_result['isError'], 'Term previews should use the shared normalization contract.' );
mcp_assert( array( 'name' => 'Preview term', 'description' => 'Preview description', 'parent' => 3 ) === (array) $term_preview_result['structuredContent']['data']['request']['data'], 'Term previews should expose the same canonical body as live dispatch.' );

$term_raw_value = 'Literal \\u00e9 &eacute;';
$term_raw = $server->handle_post( mcp_request( array(
    'jsonrpc' => '2.0',
    'id'      => 'term-create-raw-value',
    'method'  => 'tools/call',
    'params'  => array( 'name' => 'library_create', 'arguments' => array( 'resource' => 'term', 'taxonomy' => 'type', 'data' => array( 'name' => $term_raw_value, 'description' => $term_raw_value, 'parent' => '0' ) ) ),
) ) );
$term_raw_result = $term_raw->get_data()['result'];
mcp_assert( false === $term_raw_result['isError'], 'Term writes should accept a valid raw text value before REST normalization.' );
mcp_assert( $term_raw_value === $term_raw_result['structuredContent']['data']['body']['name'] && $term_raw_value === $term_raw_result['structuredContent']['data']['body']['description'], 'MCP term dispatch should retain literal backslash/entity text for the single REST normalization pass.' );
$term_raw_preview = $server->handle_post( mcp_request( array(
    'jsonrpc' => '2.0',
    'id'      => 'term-preview-raw-value',
    'method'  => 'tools/call',
    'params'  => array( 'name' => 'library_preview', 'arguments' => array( 'tool' => 'library_create', 'arguments' => array( 'resource' => 'term', 'taxonomy' => 'type', 'data' => array( 'term_name' => $term_raw_value, 'term_description' => $term_raw_value, 'term_parent' => '0' ) ) ) ),
) ) );
$term_raw_preview_data = $term_raw_preview->get_data()['result']['structuredContent']['data'];
mcp_assert( array( 'name' => $term_raw_value, 'description' => $term_raw_value, 'parent' => '0' ) === (array) $term_raw_preview_data['request']['data'], 'Term preview should expose the same alias-mapped raw body as live dispatch.' );

$term_invalid_cases = array(
    array( 'name' => 'Canonical', 'term_name' => 'Different' ),
    array( 'term_description' => 'Missing name' ),
    array( 'name' => 'Bad taxonomy', 'taxonomy' => 'invalid' ),
);
foreach ( $term_invalid_cases as $term_invalid ) {
    $taxonomy = isset( $term_invalid['taxonomy'] ) ? $term_invalid['taxonomy'] : 'type';
    unset( $term_invalid['taxonomy'] );
    $term_invalid_call = $server->handle_post( mcp_request( array(
        'jsonrpc' => '2.0',
        'id'      => 'term-invalid',
        'method'  => 'tools/call',
        'params'  => array( 'name' => 'library_create', 'arguments' => array( 'resource' => 'term', 'taxonomy' => $taxonomy, 'data' => $term_invalid ) ),
    ) ) );
    mcp_assert( true === $term_invalid_call->get_data()['result']['isError'], 'Invalid term data or taxonomy should fail before REST.' );
}
mcp_assert( $term_request_count + 4 === count( $GLOBALS['mcp_test_internal_requests'] ), 'Term preview and invalid term inputs must not dispatch REST.' );

$canonical_source_hash = hash('sha256', json_encode(array(
    'id'=>42,
    'language_code'=>'en',
    'title'=>'Canonical title',
    'description'=>'<p>Canonical description.</p>',
), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

$source_read_cases         = array(
	array(
		'mode'       => 'error-empty',
		'status'     => 503,
		'code'       => 'catalogue_unavailable',
		'diagnostic' => true,
	),
	array(
		'mode'       => 'error-row',
		'status'     => 503,
		'code'       => 'catalogue_unavailable',
		'diagnostic' => true,
	),
	array(
		'mode'       => 'malformed',
		'status'     => 503,
		'code'       => 'catalogue_unavailable',
		'diagnostic' => false,
	),
	array(
		'mode'       => 'missing',
		'status'     => 404,
		'code'       => 'free_library_mcp_item_not_found',
		'diagnostic' => false,
	),
);
$source_read_request_count = count( $GLOBALS['mcp_test_internal_requests'] );
foreach ( $source_read_cases as $source_read_case ) {
	$GLOBALS['wpdb']->source_mode = $source_read_case['mode'];
	$source_read_response         = $server->handle_post(
		mcp_request(
			array(
				'jsonrpc' => '2.0',
				'id'      => 'localization-source-' . $source_read_case['mode'],
				'method'  => 'tools/call',
				'params'  => array(
					'name'      => 'library_update',
					'arguments' => array(
						'resource'        => 'localization',
						'id'              => 42,
						'source_language' => 'en',
						'language'        => 'pl',
						'data'            => array(
							'title'             => 'Source read fault case',
							'source_hash'       => $canonical_source_hash,
							'expected_revision' => 5,
						),
					),
				),
			)
		)
	);
	$source_read_result           = $source_read_response->get_data()['result'];
	$source_read_content          = $source_read_result['structuredContent'];

	mcp_assert(
		true === $source_read_result['isError'] &&
		$source_read_case['status'] === $source_read_content['status'] &&
		$source_read_case['code'] === $source_read_content['data']['code'],
		'Localization source reads in mode ' . $source_read_case['mode'] . ' must preserve the established error status and code.'
	);
	mcp_assert(
		count( $GLOBALS['mcp_test_internal_requests'] ) === $source_read_request_count,
		'Localization source read failures and absence must stop before REST dispatch.'
	);

	if ( $source_read_case['diagnostic'] ) {
		$encoded_source_read_result = wp_json_encode( $source_read_result );
		mcp_assert(
			false === strpos( $encoded_source_read_result, 'synthetic localization source failure' ),
			'Localization source database diagnostics must not appear in MCP responses.'
		);
	}
}
$GLOBALS['wpdb']->source_mode = 'normal';

$localization_create = $server->handle_post(mcp_request(array(
    'jsonrpc'=>'2.0', 'id'=>'localization-create', 'method'=>'tools/call',
    'params'=>array('name'=>'library_create','arguments'=>array(
        'resource'=>'localization','id'=>42,'source_language'=>'en','language'=>'pl',
        'data'=>array('title'=>'Tytuł','description'=>'Opis','source_hash'=>$canonical_source_hash,'expected_revision'=>5,'provenance'=>'manual','source_language'=>'spoofed'),
    )),
)));
$localization_create_result = $localization_create->get_data()['result'];
mcp_assert(false === $localization_create_result['isError'], 'A fully guarded localization create should dispatch.');
$localization_create_body = $localization_create_result['structuredContent']['data']['body'];
mcp_assert('mcp' === $localization_create_body['provenance'], 'MCP localization provenance must be derived, not caller-controlled.');
mcp_assert('pl' === $localization_create_body['language_code'], 'Localization create must forward the explicit target language to REST.');
mcp_assert(!array_key_exists('source_language',$localization_create_body), 'source_language is an MCP assertion and must not leak into the REST payload.');

$localization_update = $server->handle_post(mcp_request(array(
    'jsonrpc'=>'2.0', 'id'=>'localization-update', 'method'=>'tools/call',
    'params'=>array('name'=>'library_update','arguments'=>array(
        'resource'=>'localization','id'=>42,'source_language'=>'en','language'=>'pl',
        'data'=>array('title'=>'Nowy tytuł','source_hash'=>$canonical_source_hash,'expected_revision'=>6,'provenance'=>'lms'),
    )),
)));
mcp_assert(false === $localization_update->get_data()['result']['isError'], 'A revision/hash guarded localization update should dispatch.');
mcp_assert('mcp' === $localization_update->get_data()['result']['structuredContent']['data']['body']['provenance'], 'Localization updates must force MCP provenance.');

$localization_review = $server->handle_post(mcp_request(array(
    'jsonrpc'=>'2.0', 'id'=>'localization-review', 'method'=>'tools/call',
    'params'=>array('name'=>'library_update','arguments'=>array(
        'resource'=>'localization_transition','id'=>42,'source_language'=>'en','language'=>'pl',
        'data'=>array('status'=>'in_review','source_hash'=>$canonical_source_hash,'expected_revision'=>7,'provenance'=>'manual'),
    )),
)));
mcp_assert(false === $localization_review->get_data()['result']['isError'], 'Translation review must carry the same source/revision guard as writes.');
$review_body = $localization_review->get_data()['result']['structuredContent']['data']['body'];
mcp_assert('mcp' === $review_body['provenance'] && !isset($review_body['source_language']), 'Review payloads must derive provenance and strip the MCP-only source assertion.');

$localization_unpublish = $server->handle_post(mcp_request(array(
    'jsonrpc'=>'2.0', 'id'=>'localization-unpublish', 'method'=>'tools/call',
    'params'=>array('name'=>'library_update','arguments'=>array(
        'resource'=>'localization_unpublish','id'=>42,'source_language'=>'en','language'=>'pl',
        'data'=>array('source_hash'=>$canonical_source_hash,'expected_revision'=>8,'provenance'=>'manual'),
    )),
)));
$localization_unpublish_result = $localization_unpublish->get_data()['result'];
mcp_assert(false === $localization_unpublish_result['isError'], 'Localization unpublish must pass the same guarded MCP write contract.');
$unpublish_data = $localization_unpublish_result['structuredContent']['data'];
mcp_assert('/free-library/v1/items/42/localizations/pl/unpublish' === $unpublish_data['route'], 'Guarded localization unpublish must dispatch to its manager-only REST endpoint.');
mcp_assert('mcp' === $unpublish_data['body']['provenance'] && !isset($unpublish_data['body']['source_language']), 'Unpublish must derive provenance and strip the MCP-only source assertion.');

$guard_failures = array(
    array('resource'=>'localization','id'=>42,'language'=>'pl','data'=>array('source_hash'=>$canonical_source_hash,'expected_revision'=>5)),
    array('resource'=>'localization','id'=>42,'source_language'=>'pl','language'=>'pl','data'=>array('source_hash'=>$canonical_source_hash,'expected_revision'=>5)),
    array('resource'=>'localization','id'=>42,'source_language'=>'de','language'=>'pl','data'=>array('source_hash'=>$canonical_source_hash,'expected_revision'=>5)),
    array('resource'=>'localization','id'=>42,'source_language'=>'en','language'=>'pl','data'=>array('source_hash'=>str_repeat('b',64),'expected_revision'=>5)),
    array('resource'=>'localization','id'=>42,'source_language'=>'en','language'=>'pl','data'=>array('source_hash'=>$canonical_source_hash)),
    array('resource'=>'localization_transition','id'=>42,'source_language'=>'en','language'=>'pl','data'=>array('status'=>'in_review','expected_revision'=>7)),
    array('resource'=>'localization_unpublish','id'=>42,'language'=>'pl','data'=>array('source_hash'=>$canonical_source_hash,'expected_revision'=>8)),
    array('resource'=>'localization_unpublish','id'=>42,'source_language'=>'de','language'=>'pl','data'=>array('source_hash'=>$canonical_source_hash,'expected_revision'=>8)),
    array('resource'=>'localization_unpublish','id'=>42,'source_language'=>'en','language'=>'pl','data'=>array('source_hash'=>str_repeat('c',64),'expected_revision'=>8)),
    array('resource'=>'localization_unpublish','id'=>42,'source_language'=>'en','language'=>'pl','data'=>array('source_hash'=>$canonical_source_hash)),
);
$guard_request_count = count($GLOBALS['mcp_test_internal_requests']);
foreach ($guard_failures as $index=>$arguments) {
    $guarded = $server->handle_post(mcp_request(array(
        'jsonrpc'=>'2.0','id'=>'guard-failure-'.$index,'method'=>'tools/call',
        'params'=>array('name'=>'library_update','arguments'=>$arguments),
    )));
    mcp_assert(true === $guarded->get_data()['result']['isError'], 'Missing or mismatched localization source/revision assertions must fail closed.');
}
mcp_assert($guard_request_count === count($GLOBALS['mcp_test_internal_requests']), 'Rejected localization MCP writes must not reach REST.');

$request_count_before_preview = count( $GLOBALS['mcp_test_internal_requests'] );
$dry_run = $server->handle_post(
    mcp_request(
        array(
            'jsonrpc' => '2.0',
            'id' => 'dry-run-create-author',
            'method' => 'tools/call',
            'params' => array(
                'name' => 'library_create',
                'arguments' => array(
					'resource' => 'author',
					'data'     => array( 'name' => 'Synthetic preview author' ),
					'dry_run'  => true,
                ),
            ),
        )
    )
);
$dry_run_result = $dry_run->get_data()['result'];
$dry_run_data = $dry_run_result['structuredContent']['data'];
mcp_assert( false === $dry_run_result['isError'], 'A valid direct dry run should succeed.' );
mcp_assert( true === $dry_run_data['dry_run'] && false === $dry_run_data['executed'], 'Dry runs should explicitly report that nothing executed.' );
mcp_assert( 'POST' === $dry_run_data['request']['method'], 'Dry runs should expose the resolved HTTP method.' );
mcp_assert( '/free-library/v1/authors' === $dry_run_data['request']['path'], 'Author creation dry runs should expose the resolved route.' );
mcp_assert( 'not_applicable' === $dry_run_data['patch']['status'], 'Non-patch operations should mark patch as not applicable.' );
mcp_assert( false === $dry_run_data['validation']['target_dispatched'], 'Dry runs should identify that downstream validation was not dispatched.' );
mcp_assert( $request_count_before_preview === count( $GLOBALS['mcp_test_internal_requests'] ), 'Direct dry runs must not dispatch any internal REST request.' );

$highlight_dry_run = $server->handle_post( mcp_request( array(
    'jsonrpc' => '2.0',
    'id'      => 'highlight-dry-run',
    'method'  => 'tools/call',
    'params'  => array(
        'name'      => 'library_update',
        'arguments' => array( 'resource' => 'item_highlight', 'id' => 42, 'data' => array( 'highlighted' => false ), 'dry_run' => true ),
    ),
) ) );
$highlight_dry_run_data = $highlight_dry_run->get_data()['result']['structuredContent']['data'];
mcp_assert( false === $highlight_dry_run->get_data()['result']['isError'], 'Item highlight dry run should resolve a valid request.' );
mcp_assert( 'POST' === $highlight_dry_run_data['request']['method'] && '/free-library/v1/items/42/highlight' === $highlight_dry_run_data['request']['path'], 'Item highlight dry run should expose its exact route.' );
mcp_assert( false === $highlight_dry_run_data['executed'] && false === $highlight_dry_run_data['validation']['target_dispatched'], 'Item highlight dry run must not dispatch or write the option.' );
mcp_assert( false === $highlight_dry_run_data['request']['data']->highlighted, 'Item highlight dry run should preserve the exact command body.' );
mcp_assert( $request_count_before_preview === count( $GLOBALS['mcp_test_internal_requests'] ), 'Item highlight dry run must remain dispatch-free.' );

$highlight_preview = $server->handle_post( mcp_request( array(
    'jsonrpc' => '2.0',
    'id'      => 'highlight-preview',
    'method'  => 'tools/call',
    'params'  => array(
        'name'      => 'library_preview',
        'arguments' => array(
            'tool'      => 'library_update',
            'arguments' => array( 'resource' => 'highlight_settings', 'data' => array( 'enabled' => true ) ),
        ),
    ),
) ) );
$highlight_preview_data = $highlight_preview->get_data()['result']['structuredContent']['data'];
mcp_assert( false === $highlight_preview->get_data()['result']['isError'], 'Homepage highlight settings preview should resolve a valid request.' );
mcp_assert( '/free-library/v1/highlights/settings' === $highlight_preview_data['request']['path'] && false === $highlight_preview_data['executed'], 'Homepage highlight settings preview should expose its route without dispatch.' );
mcp_assert( false !== strpos( implode( ' ', $highlight_preview_data['warnings'] ), 'eligibility' ), 'Homepage highlight preview should state that current eligibility and authorization are not asserted.' );
mcp_assert( $request_count_before_preview === count( $GLOBALS['mcp_test_internal_requests'] ), 'Homepage highlight settings preview must remain dispatch-free.' );

$invalid_upload_previews = array(
    array( 'action' => 'gdrive_upload_url', 'data' => array( 'file_name' => 'book.pdf', 'file_type' => 'application/pdf' ), 'dry_run' => true ),
    array( 'action' => 'process_gdrive_file', 'data' => array( 'gdrive_id' => 'provider-object' ), 'dry_run' => true ),
);
foreach ( $invalid_upload_previews as $invalid_upload_arguments ) {
    $invalid_upload_preview = $server->handle_post(
        mcp_request(
            array(
                'jsonrpc' => '2.0',
                'id'      => 'invalid-upload-preview',
                'method'  => 'tools/call',
                'params'  => array( 'name' => 'library_upload', 'arguments' => $invalid_upload_arguments ),
            )
        )
    );
    mcp_assert( true === $invalid_upload_preview->get_data()['result']['isError'], 'Upload previews should reject incomplete published stage/process contracts.' );
}
mcp_assert( $request_count_before_preview === count( $GLOBALS['mcp_test_internal_requests'] ), 'Rejected upload previews must remain side-effect free.' );

$valid_upload_preview = $server->handle_post(
    mcp_request(
        array(
            'jsonrpc' => '2.0',
            'id'      => 'valid-upload-preview',
            'method'  => 'tools/call',
            'params'  => array(
                'name'      => 'library_upload',
                'arguments' => array(
                    'action'  => 'process_gdrive_file',
                    'data'    => array( 'gdrive_id' => 'provider-object', 'staged_file_id' => 73, 'auto_select_cover' => true ),
                    'dry_run' => true,
                ),
            ),
        )
    )
);
$valid_upload_preview_data = $valid_upload_preview->get_data()['result']['structuredContent']['data'];
mcp_assert( false === $valid_upload_preview->get_data()['result']['isError'], 'A complete Google Drive processing preview should resolve successfully.' );
mcp_assert( 73 === $valid_upload_preview_data['request']['data']->staged_file_id, 'Upload preview should retain the exact staged file ID.' );
mcp_assert( true === $valid_upload_preview_data['request']['data']->auto_select_cover, 'MCP processing must forward the embedded-cover selection flag to the canonical upload route.' );
mcp_assert( $request_count_before_preview === count( $GLOBALS['mcp_test_internal_requests'] ), 'Valid upload previews must not dispatch the provider-processing route.' );

$epub_cover_create_preview = $server->handle_post( mcp_request( array(
    'jsonrpc' => '2.0', 'id' => 'epub-cover-create-preview', 'method' => 'tools/call',
    'params' => array( 'name' => 'library_create', 'arguments' => array(
        'resource' => 'item', 'dry_run' => true,
        'data' => array( 'item_title' => 'Reviewed EPUB title', 'thumbnail_path' => 'temp/u91-epub-cover.jpg' ),
    ) ),
) ) );
$epub_cover_create_data = $epub_cover_create_preview->get_data()['result']['structuredContent']['data'];
mcp_assert( false === $epub_cover_create_preview->get_data()['result']['isError'], 'MCP item creation can preview adoption of the upload-returned cover reference.' );
mcp_assert( '/free-library/v1/items' === $epub_cover_create_data['request']['path'] && 'POST' === $epub_cover_create_data['request']['method'], 'EPUB cover adoption reuses canonical item creation.' );
mcp_assert( 'temp/u91-epub-cover.jpg' === $epub_cover_create_data['request']['data']->thumbnail_path, 'MCP forwards the opaque staged cover path unchanged for writer ownership validation.' );
mcp_assert( $request_count_before_preview === count( $GLOBALS['mcp_test_internal_requests'] ), 'EPUB-cover create preview must not dispatch REST or consume its staged cover.' );

$item_pdf_cover_operation = array(
    'action' => 'generate_item_pdf_cover',
    'data' => array( 'item_id' => 42, 'version_id' => 73, 'expected_revision' => 5 ),
);
$item_pdf_cover_call = $server->handle_post( mcp_request( array(
    'jsonrpc' => '2.0', 'id' => 'item-pdf-cover', 'method' => 'tools/call',
    'params' => array( 'name' => 'library_upload', 'arguments' => $item_pdf_cover_operation ),
) ) );
$item_pdf_cover_call_data = $item_pdf_cover_call->get_data()['result']['structuredContent']['data'];
mcp_assert( '/free-library/v1/uploads/item-pdf-cover' === $item_pdf_cover_call_data['route'], 'Item PDF-cover upload should resolve to the dedicated REST route.' );
mcp_assert( 'POST' === $GLOBALS['mcp_test_last_internal_request']->get_method(), 'Item PDF-cover upload should use POST.' );
$item_pdf_cover_request_count = count( $GLOBALS['mcp_test_internal_requests'] );
$item_pdf_cover_dry_run = $server->handle_post( mcp_request( array(
    'jsonrpc' => '2.0', 'id' => 'item-pdf-cover-dry-run', 'method' => 'tools/call',
    'params' => array( 'name' => 'library_upload', 'arguments' => $item_pdf_cover_operation + array( 'dry_run' => true ) ),
) ) );
mcp_assert( false === $item_pdf_cover_dry_run->get_data()['result']['isError'], 'Item PDF-cover dry run should resolve a valid request.' );
mcp_assert( $item_pdf_cover_request_count === count( $GLOBALS['mcp_test_internal_requests'] ), 'Item PDF-cover dry run must not dispatch the REST/provider operation.' );
$item_pdf_cover_invalid = $server->handle_post( mcp_request( array(
    'jsonrpc' => '2.0', 'id' => 'item-pdf-cover-invalid', 'method' => 'tools/call',
    'params' => array( 'name' => 'library_upload', 'arguments' => array( 'action' => 'generate_item_pdf_cover', 'data' => array( 'item_id' => 42, 'version_id' => 73 ) ) ),
) ) );
mcp_assert( true === $item_pdf_cover_invalid->get_data()['result']['isError'], 'Item PDF-cover upload should reject missing expected_revision before dispatch.' );
$item_pdf_cover_nonpositive = $server->handle_post( mcp_request( array(
    'jsonrpc' => '2.0', 'id' => 'item-pdf-cover-nonpositive', 'method' => 'tools/call',
    'params' => array( 'name' => 'library_upload', 'arguments' => array( 'action' => 'generate_item_pdf_cover', 'data' => array( 'item_id' => 0, 'version_id' => 73, 'expected_revision' => 5 ) ) ),
) ) );
mcp_assert( true === $item_pdf_cover_nonpositive->get_data()['result']['isError'], 'Item PDF-cover upload should reject non-positive IDs before dispatch.' );

// Existing-item file commands resolve through the shared normalizers. If any
// required service method is missing, the action must fail closed before REST.
$file_service_available = class_exists( 'Free_Library_Item_File_Service' );
foreach ( array( 'normalize_rename', 'normalize_replace', 'normalize_rollback', 'normalize_attach_epub', 'normalize_trash', 'normalize_restore', 'normalize_purge', 'normalize_replace_epub' ) as $file_normalizer ) {
    $file_service_available = $file_service_available && method_exists( 'Free_Library_Item_File_Service', $file_normalizer );
}

$file_command_request_count = count( $GLOBALS['mcp_test_internal_requests'] );
$invalid_file_commands = array(
    array( 'action' => 'cancel_staged_file', 'data' => array() ),
    array( 'action' => 'cancel_staged_file', 'data' => array( 'staged_file_id' => 0 ) ),
    array( 'action' => 'cancel_staged_file', 'data' => array( 'staged_file_id' => 73, 'unexpected' => true ) ),
    array( 'action' => 'cancel_staged_file', 'params' => array( 'page' => 2 ), 'data' => array( 'staged_file_id' => 73 ) ),
    array( 'action' => 'rename_item_file', 'data' => array( 'version_id' => 73, 'file_name' => 'renamed.pdf', 'expected_revision' => 5, 'idempotency_key' => 'test-key-00000001' ) ),
    array( 'action' => 'rename_item_file', 'data' => array( 'item_id' => '42', 'version_id' => 73, 'file_name' => 'renamed.pdf', 'expected_revision' => 5, 'idempotency_key' => 'test-key-00000001' ) ),
    array( 'action' => 'rename_item_file', 'params' => array( 'query' => 'override' ), 'data' => array( 'item_id' => 42, 'version_id' => 73, 'file_name' => 'renamed.pdf', 'expected_revision' => 5, 'idempotency_key' => 'test-key-00000001' ) ),
    array( 'action' => 'replace_item_pdf', 'params' => array( 'query' => 'override' ), 'data' => array( 'item_id' => 42, 'old_version_id' => 71, 'staged_version_id' => 73, 'expected_revision' => 5, 'idempotency_key' => 'test-key-00000001', 'expected_sha256' => str_repeat( 'a', 64 ) ) ),
    array( 'action' => 'rollback_item_pdf', 'data' => array( 'item_id' => 42, 'expected_revision' => 5, 'idempotency_key' => 'test-key-00000001' ) ),
    array( 'action' => 'trash_item_file', 'data' => array( 'version_id' => 73, 'expected_revision' => 5, 'idempotency_key' => 'test-key-00000001' ) ),
    array( 'action' => 'trash_item_file', 'data' => array( 'item_id' => '42', 'version_id' => 73, 'expected_revision' => 5, 'idempotency_key' => 'test-key-00000001' ) ),
    array( 'action' => 'restore_item_file', 'params' => array( 'force' => true ), 'data' => array( 'item_id' => 42, 'version_id' => 73, 'expected_revision' => 5, 'idempotency_key' => 'test-key-00000001' ) ),
    array( 'action' => 'purge_item_file', 'data' => array( 'item_id' => 42, 'version_id' => 73, 'expected_revision' => 5, 'idempotency_key' => 'test-key-00000001', 'retention_days' => 30 ) ),
    array( 'action' => 'rollback_item_epub', 'data' => array( 'item_id' => 42, 'replacement_version_id' => 73, 'expected_revision' => 5, 'idempotency_key' => 'test-key-00000001' ), 'unexpected' => true ),
);
foreach ( $invalid_file_commands as $invalid_file_arguments ) {
    $invalid_file_call = $server->handle_post( mcp_request( array(
        'jsonrpc' => '2.0', 'id' => 'invalid-file-command', 'method' => 'tools/call',
        'params' => array( 'name' => 'library_upload', 'arguments' => $invalid_file_arguments ),
    ) ) );
    mcp_assert( true === $invalid_file_call->get_data()['result']['isError'], 'Invalid file commands must fail before REST dispatch.' );
}
mcp_assert( $file_command_request_count === count( $GLOBALS['mcp_test_internal_requests'] ), 'Invalid file commands and query overrides must not dispatch REST.' );

$cancel_preview = $server->handle_post( mcp_request( array(
    'jsonrpc' => '2.0', 'id' => 'cancel-preview', 'method' => 'tools/call',
    'params' => array( 'name' => 'library_upload', 'arguments' => array( 'action' => 'cancel_staged_file', 'data' => array( 'staged_file_id' => 73 ), 'dry_run' => true ) ),
) ) );
$cancel_preview_data = $cancel_preview->get_data()['result']['structuredContent']['data'];
mcp_assert( false === $cancel_preview->get_data()['result']['isError'], 'A complete staged-file cancel preview should resolve successfully.' );
mcp_assert( true === $cancel_preview_data['dry_run'] && false === $cancel_preview_data['executed'], 'Staged-file cancel preview should be marked as a non-executed dry run.' );
mcp_assert( 'DELETE' === $cancel_preview_data['request']['method'] && '/free-library/v1/uploads/staged-file/73' === $cancel_preview_data['request']['path'], 'Staged-file cancel preview should expose its exact DELETE route without dispatch.' );
mcp_assert( $file_command_request_count === count( $GLOBALS['mcp_test_internal_requests'] ), 'Staged-file cancel preview must not dispatch its REST route.' );

$valid_file_commands = array(
    array(
        'arguments' => array( 'action' => 'rename_item_file', 'data' => array( 'item_id' => 42, 'version_id' => 73, 'file_name' => 'renamed.pdf', 'expected_revision' => 5, 'idempotency_key' => 'test-key-00000001', 'iarf_mcp_live_change_authorized' => true ) ),
        'route'     => '/free-library/v1/items/42/files/rename',
        'body'      => array( 'version_id' => 73, 'file_name' => 'renamed.pdf', 'expected_revision' => 5, 'idempotency_key' => 'test-key-00000001' ),
    ),
    array(
        'arguments' => array( 'action' => 'replace_item_pdf', 'data' => array( 'item_id' => 42, 'old_version_id' => 71, 'staged_version_id' => 73, 'expected_revision' => 5, 'idempotency_key' => 'test-key-00000001', 'expected_sha256' => str_repeat( 'a', 64 ), 'retention_days' => 30, 'iarf_mcp_live_change_authorized' => true ) ),
        'route'     => '/free-library/v1/items/42/files/replace-pdf',
        'body'      => array( 'old_version_id' => 71, 'staged_version_id' => 73, 'expected_revision' => 5, 'idempotency_key' => 'test-key-00000001', 'expected_sha256' => str_repeat( 'a', 64 ), 'retention_days' => 30 ),
    ),
    array(
        'arguments' => array( 'action' => 'rollback_item_pdf', 'data' => array( 'item_id' => 42, 'replacement_version_id' => 74, 'expected_revision' => 5, 'idempotency_key' => 'test-key-00000001', 'iarf_mcp_live_change_authorized' => true ) ),
        'route'     => '/free-library/v1/items/42/files/rollback-pdf',
        'body'      => array( 'replacement_version_id' => 74, 'expected_revision' => 5, 'idempotency_key' => 'test-key-00000001' ),
    ),
    array(
        'arguments' => array( 'action' => 'attach_staged_epub', 'data' => array( 'item_id' => 42, 'staged_version_id' => 73, 'expected_revision' => 5, 'idempotency_key' => 'test-key-00000001', 'expected_sha256' => str_repeat( 'b', 64 ), 'iarf_mcp_live_change_authorized' => true ) ),
        'route'     => '/free-library/v1/items/42/files/attach-epub',
        'body'      => array( 'staged_version_id' => 73, 'expected_revision' => 5, 'idempotency_key' => 'test-key-00000001', 'expected_sha256' => str_repeat( 'b', 64 ) ),
    ),
    array(
        'arguments' => array( 'action' => 'trash_item_file', 'data' => array( 'item_id' => 42, 'version_id' => 73, 'expected_revision' => 5, 'idempotency_key' => 'test-key-00000001', 'retention_days' => 30, 'iarf_mcp_live_change_authorized' => true ) ),
        'route'     => '/free-library/v1/items/42/files/trash',
        'body'      => array( 'version_id' => 73, 'expected_revision' => 5, 'idempotency_key' => 'test-key-00000001', 'retention_days' => 30 ),
    ),
    array(
        'arguments' => array( 'action' => 'trash_item_file', 'data' => array( 'item_id' => 42, 'version_id' => 73, 'expected_revision' => 5, 'idempotency_key' => 'test-key-00000001', 'iarf_mcp_live_change_authorized' => true ) ),
        'route'     => '/free-library/v1/items/42/files/trash',
        'body'      => array( 'version_id' => 73, 'expected_revision' => 5, 'idempotency_key' => 'test-key-00000001', 'retention_days' => 30 ),
    ),
    array(
        'arguments' => array( 'action' => 'restore_item_file', 'data' => array( 'item_id' => 42, 'version_id' => 73, 'expected_revision' => 5, 'idempotency_key' => 'test-key-00000001', 'iarf_mcp_live_change_authorized' => true ) ),
        'route'     => '/free-library/v1/items/42/files/restore',
        'body'      => array( 'version_id' => 73, 'expected_revision' => 5, 'idempotency_key' => 'test-key-00000001' ),
    ),
    array(
        'arguments' => array( 'action' => 'purge_item_file', 'data' => array( 'item_id' => 42, 'version_id' => 73, 'expected_revision' => 5, 'idempotency_key' => 'test-key-00000001', 'iarf_mcp_live_change_authorized' => true ) ),
        'route'     => '/free-library/v1/items/42/files/purge',
        'body'      => array( 'version_id' => 73, 'expected_revision' => 5, 'idempotency_key' => 'test-key-00000001' ),
    ),
    array(
        'arguments' => array( 'action' => 'withdraw_item_file', 'data' => array( 'item_id' => 42, 'version_id' => 73, 'expected_revision' => 5, 'idempotency_key' => 'test-key-00000001', 'iarf_mcp_live_change_authorized' => true ) ),
        'route'     => '/free-library/v1/items/42/files/withdraw',
        'body'      => array( 'version_id' => 73, 'expected_revision' => 5, 'idempotency_key' => 'test-key-00000001' ),
    ),
    array(
        'arguments' => array( 'action' => 'reinstate_item_file', 'data' => array( 'item_id' => 42, 'version_id' => 73, 'expected_revision' => 6, 'idempotency_key' => 'test-key-00000002', 'iarf_mcp_live_change_authorized' => true ) ),
        'route'     => '/free-library/v1/items/42/files/reinstate',
        'body'      => array( 'version_id' => 73, 'expected_revision' => 6, 'idempotency_key' => 'test-key-00000002' ),
    ),
    array(
        'arguments' => array( 'action' => 'replace_item_epub', 'data' => array( 'item_id' => 42, 'old_version_id' => 71, 'staged_version_id' => 73, 'expected_revision' => 5, 'idempotency_key' => 'test-key-00000001', 'expected_sha256' => str_repeat( 'b', 64 ), 'retention_days' => 21, 'iarf_mcp_live_change_authorized' => true ) ),
        'route'     => '/free-library/v1/items/42/files/replace-epub',
        'body'      => array( 'old_version_id' => 71, 'staged_version_id' => 73, 'expected_revision' => 5, 'idempotency_key' => 'test-key-00000001', 'expected_sha256' => str_repeat( 'b', 64 ), 'retention_days' => 21 ),
    ),
    array(
        'arguments' => array( 'action' => 'replace_item_epub', 'data' => array( 'item_id' => 42, 'old_version_id' => 71, 'staged_version_id' => 73, 'expected_revision' => 5, 'idempotency_key' => 'test-key-00000001', 'expected_sha256' => str_repeat( 'b', 64 ), 'retention_days' => null, 'iarf_mcp_live_change_authorized' => true ) ),
        'route'     => '/free-library/v1/items/42/files/replace-epub',
        'body'      => array( 'old_version_id' => 71, 'staged_version_id' => 73, 'expected_revision' => 5, 'idempotency_key' => 'test-key-00000001', 'expected_sha256' => str_repeat( 'b', 64 ), 'retention_days' => null ),
    ),
    array(
        'arguments' => array( 'action' => 'rollback_item_epub', 'data' => array( 'item_id' => 42, 'replacement_version_id' => 74, 'expected_revision' => 5, 'idempotency_key' => 'test-key-00000001', 'iarf_mcp_live_change_authorized' => true ) ),
        'route'     => '/free-library/v1/items/42/files/rollback-epub',
        'body'      => array( 'replacement_version_id' => 74, 'expected_revision' => 5, 'idempotency_key' => 'test-key-00000001' ),
    ),
    array(
        'arguments' => array( 'action' => 'attach_edition', 'data' => array( 'item_id' => 42, 'iarf_mcp_live_change_authorized' => true ) + array( 'kind' => 'text', 'source_version_id' => 71, 'source_sha256' => str_repeat( 'a', 64 ), 'staged_version_id' => 73, 'sha256' => str_repeat( 'b', 64 ), 'made_with' => array( 'tool' => 'Some Program' ), 'key' => 'test-key-00000001' ) ),
        'route'     => '/free-library/v1/items/42/editions',
        'body'      => array( 'kind' => 'text', 'source_version_id' => 71, 'source_sha256' => str_repeat( 'a', 64 ), 'staged_version_id' => 73, 'sha256' => str_repeat( 'b', 64 ), 'made_with' => array( 'tool' => 'Some Program' ), 'key' => 'test-key-00000001' ),
    ),
    array(
        'arguments' => array( 'action' => 'publish_edition', 'data' => array( 'item_id' => 42, 'version_id' => 73, 'rights' => array( 'basis' => 'own' ), 'iarf_mcp_live_change_authorized' => true ) ),
        'route'     => '/free-library/v1/items/42/editions/73/publish',
        'body'      => array( 'rights' => array( 'basis' => 'own' ) ),
    ),
);
foreach ( $valid_file_commands as $valid_file_case ) {
    $valid_file_call = $server->handle_post( mcp_request( array(
        'jsonrpc' => '2.0', 'id' => 'valid-file-command', 'method' => 'tools/call',
        'params' => array( 'name' => 'library_upload', 'arguments' => $valid_file_case['arguments'] ),
    ) ) );
    $valid_file_result = $valid_file_call->get_data()['result'];
    if ( $file_service_available ) {
        mcp_assert( false === $valid_file_result['isError'], 'A complete file command should dispatch when the core command service is available: ' . json_encode( $valid_file_case['arguments'] ) . json_encode( $valid_file_result ) );
        $valid_file_data = $valid_file_result['structuredContent']['data'];
        mcp_assert( $valid_file_case['route'] === $valid_file_data['route'], 'File commands should map to their exact item-file REST routes.' );
        mcp_assert( 'POST' === $GLOBALS['mcp_test_last_internal_request']->get_method(), 'File commands should use POST.' );
        mcp_assert( array() === $valid_file_data['query'], 'File commands should never forward query parameters.' );
        mcp_assert( $valid_file_case['body'] === $valid_file_data['body'], 'File commands should dispatch the normalized body without the routing item_id.' );
        mcp_assert( $valid_file_data['body'] === $GLOBALS['mcp_test_last_internal_request']->get_json_params(), 'File command JSON should match the resolved REST body.' );
    } else {
        mcp_assert( true === $valid_file_result['isError'], 'File commands must fail closed while the core command service is unavailable.' );
    }
}
if ( $file_service_available ) {
    $invalid_normalized_file_commands = array(
        array( 'action' => 'rename_item_file', 'data' => array( 'item_id' => 42, 'version_id' => 73, 'file_name' => 'renamed.pdf', 'expected_revision' => 5, 'idempotency_key' => 'short' ) ),
        array( 'action' => 'rename_item_file', 'data' => array( 'item_id' => 42, 'version_id' => 73, 'file_name' => 'renamed.pdf', 'expected_revision' => 5, 'idempotency_key' => 'test-key-00000001', 'unexpected' => true ) ),
        array( 'action' => 'replace_item_pdf', 'data' => array( 'item_id' => 42, 'old_version_id' => 71, 'staged_version_id' => 73, 'expected_revision' => 5, 'idempotency_key' => 'test-key-00000001', 'expected_sha256' => 'not-a-checksum' ) ),
        array( 'action' => 'replace_item_pdf', 'data' => array( 'item_id' => 42, 'old_version_id' => 73, 'staged_version_id' => 73, 'expected_revision' => 5, 'idempotency_key' => 'test-key-00000001', 'expected_sha256' => str_repeat( 'a', 64 ) ) ),
        array( 'action' => 'rollback_item_pdf', 'data' => array( 'item_id' => 42, 'replacement_version_id' => 74, 'expected_revision' => 5 ) ),
        array( 'action' => 'attach_staged_epub', 'data' => array( 'item_id' => 42, 'staged_version_id' => 73, 'expected_revision' => 5, 'idempotency_key' => 'test-key-00000001', 'expected_sha256' => 'not-a-checksum' ) ),
        array( 'action' => 'attach_staged_epub', 'data' => array( 'item_id' => 42, 'staged_version_id' => 73, 'expected_revision' => 5, 'idempotency_key' => 'test-key-00000001' ) ),
        array( 'action' => 'trash_item_file', 'data' => array( 'item_id' => 42, 'version_id' => 73, 'expected_revision' => 5, 'idempotency_key' => 'test-key-00000001', 'retention_days' => null ) ),
        array( 'action' => 'trash_item_file', 'data' => array( 'item_id' => 42, 'version_id' => 73, 'expected_revision' => 5, 'idempotency_key' => 'test-key-00000001', 'retention_days' => 0 ) ),
        array( 'action' => 'trash_item_file', 'data' => array( 'item_id' => 42, 'version_id' => 73, 'expected_revision' => 5, 'idempotency_key' => 'test-key-00000001', 'retention_days' => 3651 ) ),
        array( 'action' => 'trash_item_file', 'data' => array( 'item_id' => 42, 'version_id' => 73, 'expected_revision' => 5, 'idempotency_key' => 'test-key-00000001', 'retention_days' => '30' ) ),
        array( 'action' => 'restore_item_file', 'data' => array( 'item_id' => 42, 'version_id' => 73, 'expected_revision' => 5, 'idempotency_key' => 'test-key-00000001', 'retention_days' => 30 ) ),
        array( 'action' => 'purge_item_file', 'data' => array( 'item_id' => 42, 'version_id' => 73, 'expected_revision' => 5, 'idempotency_key' => 'test-key-00000001', 'retention_days' => 30 ) ),
        array( 'action' => 'replace_item_pdf', 'data' => array( 'item_id' => 42, 'old_version_id' => 71, 'staged_version_id' => 73, 'expected_revision' => 5, 'idempotency_key' => 'test-key-00000001', 'expected_sha256' => str_repeat( 'a', 64 ), 'retention_days' => 0 ) ),
        array( 'action' => 'replace_item_pdf', 'data' => array( 'item_id' => 42, 'old_version_id' => 71, 'staged_version_id' => 73, 'expected_revision' => 5, 'idempotency_key' => 'test-key-00000001', 'expected_sha256' => str_repeat( 'a', 64 ), 'retention_days' => 3651 ) ),
        array( 'action' => 'replace_item_pdf', 'data' => array( 'item_id' => 42, 'old_version_id' => 71, 'staged_version_id' => 73, 'expected_revision' => 5, 'idempotency_key' => 'test-key-00000001', 'expected_sha256' => str_repeat( 'a', 64 ), 'retention_days' => '30' ) ),
        array( 'action' => 'replace_item_epub', 'data' => array( 'item_id' => 42, 'old_version_id' => 71, 'staged_version_id' => 73, 'expected_revision' => 5, 'idempotency_key' => 'test-key-00000001', 'expected_sha256' => str_repeat( 'b', 64 ), 'retention_days' => 0 ) ),
        array( 'action' => 'replace_item_epub', 'data' => array( 'item_id' => 42, 'old_version_id' => 71, 'staged_version_id' => 73, 'expected_revision' => 5, 'idempotency_key' => 'test-key-00000001', 'expected_sha256' => str_repeat( 'b', 64 ), 'retention_days' => 3651 ) ),
        array( 'action' => 'replace_item_epub', 'data' => array( 'item_id' => 42, 'old_version_id' => 71, 'staged_version_id' => 73, 'expected_revision' => 5, 'idempotency_key' => 'test-key-00000001', 'expected_sha256' => str_repeat( 'b', 64 ), 'retention_days' => '30' ) ),
    );
    foreach ( $invalid_normalized_file_commands as $invalid_normalized_arguments ) {
        $invalid_normalized_call = $server->handle_post( mcp_request( array(
            'jsonrpc' => '2.0', 'id' => 'invalid-normalized-file-command', 'method' => 'tools/call',
            'params' => array( 'name' => 'library_upload', 'arguments' => $invalid_normalized_arguments ),
        ) ) );
        mcp_assert( true === $invalid_normalized_call->get_data()['result']['isError'], 'File commands rejected by the shared normalizers must fail before REST dispatch.' );
    }

    // The fixture catalogue holds the item but no file versions, so the
    // read-only rename preview must report its missing-version check without
    // dispatching REST, reading provider bytes, or writing state. The database
    // fixture has no write methods, so a preview-side mutation also fails the
    // test immediately. Preview works without the execution acknowledgment.
    $preview_request_count = count( $GLOBALS['mcp_test_internal_requests'] );
    $rename_preview_arguments = $valid_file_commands[0]['arguments'];
    unset( $rename_preview_arguments['data']['iarf_mcp_live_change_authorized'] );
    foreach ( array( $rename_preview_arguments, $valid_file_commands[0]['arguments'] ) as $preview_arguments ) {
        $rename_preview_call = $server->handle_post( mcp_request( array(
            'jsonrpc' => '2.0', 'id' => 'rename-preview-missing-version', 'method' => 'tools/call',
            'params' => array( 'name' => 'library_upload', 'arguments' => $preview_arguments + array( 'dry_run' => true ) ),
        ) ) );
        $rename_preview_result = $rename_preview_call->get_data()['result'];
        mcp_assert( true === $rename_preview_result['isError'], 'A rename preview for a missing version should report its read-only check.' );
        mcp_assert( 'library_version_not_found' === $rename_preview_result['structuredContent']['data']['code'], 'A rename preview should surface the exact version check.' );
    }

    // The EPUB attach preview resolves through its own read-only staged check
    // with the same dispatch-free guarantees.
    $attach_preview_arguments = $valid_file_commands[3]['arguments'];
    unset( $attach_preview_arguments['data']['iarf_mcp_live_change_authorized'] );
    $attach_preview_call = $server->handle_post( mcp_request( array(
        'jsonrpc' => '2.0', 'id' => 'attach-preview-missing-staged', 'method' => 'tools/call',
        'params' => array( 'name' => 'library_upload', 'arguments' => $attach_preview_arguments + array( 'dry_run' => true ) ),
    ) ) );
    $attach_preview_result = $attach_preview_call->get_data()['result'];
    mcp_assert( true === $attach_preview_result['isError'], 'An EPUB attach preview for a missing staged version should report its read-only check.' );
    mcp_assert( 'library_staged_version_not_found' === $attach_preview_result['structuredContent']['data']['code'], 'An EPUB attach preview should surface the exact staged-version check.' );
    foreach ( array( 4, 7 ) as $preview_command_index ) {
        $preview_arguments = $valid_file_commands[ $preview_command_index ]['arguments'];
        unset( $preview_arguments['data']['iarf_mcp_live_change_authorized'] );
        $preview_call = $server->handle_post( mcp_request( array(
            'jsonrpc' => '2.0', 'id' => 'trash-or-epub-replacement-preview', 'method' => 'tools/call',
            'params' => array( 'name' => 'library_upload', 'arguments' => $preview_arguments + array( 'dry_run' => true ) ),
        ) ) );
        $preview_result = $preview_call->get_data()['result'];
        mcp_assert( true === $preview_result['isError'], 'A preview with missing item-file rows should stop at its read-only service check.' );
        $expected_preview_code = 4 === $preview_command_index ? 'library_version_not_found' : 'library_version_item_mismatch';
        mcp_assert( $expected_preview_code === $preview_result['structuredContent']['data']['code'], 'Trash and EPUB replacement previews should report missing rows before any side effect.' );
    }
    mcp_assert( $preview_request_count === count( $GLOBALS['mcp_test_internal_requests'] ), 'File-command previews must not dispatch REST or provider-processing routes.' );
} else {
    fwrite( STDOUT, "SKIPPED: shared-normalizer file-command mapping (core Free_Library_Item_File_Service unavailable).\n" );
}

// Execution without an explicit true acknowledgment must fail with the
// dedicated 428 code before any REST dispatch; false and non-boolean markers
// are rejected the same way regardless of core service availability.
$flag_request_count = count( $GLOBALS['mcp_test_internal_requests'] );
$unacknowledged_file_commands = array();
foreach ( $valid_file_commands as $valid_file_case ) {
    $without_flag = $valid_file_case['arguments'];
    unset( $without_flag['data']['iarf_mcp_live_change_authorized'] );
    $unacknowledged_file_commands[] = $without_flag;
}
$flag_false_arguments = $valid_file_commands[0]['arguments'];
$flag_false_arguments['data']['iarf_mcp_live_change_authorized'] = false;
$unacknowledged_file_commands[] = $flag_false_arguments;
$flag_string_arguments = $valid_file_commands[0]['arguments'];
$flag_string_arguments['data']['iarf_mcp_live_change_authorized'] = 'yes';
$unacknowledged_file_commands[] = $flag_string_arguments;
foreach ( $unacknowledged_file_commands as $unacknowledged_arguments ) {
    $unacknowledged_call = $server->handle_post( mcp_request( array(
        'jsonrpc' => '2.0', 'id' => 'unacknowledged-file-command', 'method' => 'tools/call',
        'params' => array( 'name' => 'library_upload', 'arguments' => $unacknowledged_arguments ),
    ) ) );
    $unacknowledged_result = $unacknowledged_call->get_data()['result'];
    mcp_assert( true === $unacknowledged_result['isError'], 'Attached file execution without explicit acknowledgment must fail before REST dispatch.' );
    mcp_assert( 428 === $unacknowledged_result['structuredContent']['status'], 'Missing live-change acknowledgment must use the dedicated precondition status.' );
    mcp_assert( 'free_library_mcp_live_change_authorization_required' === $unacknowledged_result['structuredContent']['data']['code'], 'Missing live-change acknowledgment must use the dedicated error code.' );
}
mcp_assert( $flag_request_count === count( $GLOBALS['mcp_test_internal_requests'] ), 'Unacknowledged file commands must not dispatch REST.' );

// A non-boolean marker through dry_run reaches the resolve-time boolean check
// instead of the execution gate, still without dispatch.
$nonboolean_preview = $server->handle_post( mcp_request( array(
    'jsonrpc' => '2.0', 'id' => 'nonboolean-flag-preview', 'method' => 'tools/call',
    'params' => array( 'name' => 'library_upload', 'arguments' => $flag_string_arguments + array( 'dry_run' => true ) ),
) ) );
$nonboolean_result = $nonboolean_preview->get_data()['result'];
mcp_assert( true === $nonboolean_result['isError'], 'A non-boolean acknowledgment marker must fail preview validation.' );
mcp_assert( 'free_library_mcp_invalid_arguments' === $nonboolean_result['structuredContent']['data']['code'], 'A non-boolean acknowledgment marker must report invalid arguments.' );
mcp_assert( $flag_request_count === count( $GLOBALS['mcp_test_internal_requests'] ), 'Rejected acknowledgment previews must not dispatch REST.' );
$post_valid_file_count = count( $GLOBALS['mcp_test_internal_requests'] );
if ( $file_service_available ) {
    mcp_assert( $post_valid_file_count === $file_command_request_count + count( $valid_file_commands ), 'Each valid file command should dispatch exactly one REST operation.' );
} else {
    mcp_assert( $post_valid_file_count === $file_command_request_count, 'Fail-closed file commands must not dispatch REST.' );
}
$toc_request_count = count( $GLOBALS['mcp_test_internal_requests'] );
$toc_dry_run = $server->handle_post( mcp_request( array(
    'jsonrpc' => '2.0', 'id' => 'toc-dry-run', 'method' => 'tools/call',
    'params' => array( 'name' => 'library_toc', 'arguments' => array(
        'version_id' => 73,
        'action' => 'replace_draft',
        'expected_revision' => 4,
        'data' => array(
            'source_kind' => 'pdf_agent',
            'entries' => array(
                array(
                    'id' => 'toc_1234567890abcdef12345678',
                    'label' => 'First booklet',
                    'kind' => 'part',
                    'contributors' => array( array( 'name' => 'A. Editor', 'role' => 'editor' ) ),
                    'target' => null,
                    'children' => array( array( 'label' => 'First article', 'target' => array( 'type' => 'pdf', 'page' => 3, 'page_label' => '1' ) ) ),
                ),
            ),
            'warnings' => array( array( 'code' => 'ocr_uncertain', 'message' => 'Heading punctuation should be reviewed.' ) ),
        ),
        'dry_run' => true,
    ) ),
) ) );
$toc_dry_run_result = $toc_dry_run->get_data()['result'];
$toc_dry_run_data = $toc_dry_run_result['structuredContent']['data'];
mcp_assert( false === $toc_dry_run_result['isError'], 'A complete TOC draft dry run should resolve successfully.' );
mcp_assert( false === $toc_dry_run_data['executed'] && '/free-library/v1/tocs/versions/73/draft' === $toc_dry_run_data['request']['path'], 'TOC dry run should expose its route without executing it.' );
mcp_assert( 'part' === $toc_dry_run_data['request']['data']->entries[0]['kind'], 'TOC MCP preview must preserve explicit part semantics.' );
mcp_assert( 4 === $toc_dry_run_data['request']['data']->expected_revision && 3 === $toc_dry_run_data['request']['data']->entries[0]['children'][0]['target']['page'], 'TOC dry run should preserve revision, hierarchy, and page targets.' );
mcp_assert( $toc_request_count === count( $GLOBALS['mcp_test_internal_requests'] ), 'TOC dry run must not dispatch its REST mutation.' );
$invalid_toc_operations = array(
    array( 'version_id' => 73, 'action' => 'read', 'dry_run' => true ),
    array( 'version_id' => 73, 'action' => 'replace_draft', 'expected_revision' => 0, 'data' => array( 'source_kind' => 'epub3_nav', 'entries' => array() ) ),
    array( 'version_id' => 73, 'action' => 'publish', 'expected_revision' => 1, 'data' => array() ),
    array( 'version_id' => 73, 'action' => 'publish' ),
    array( 'version_id' => 73, 'action' => 'publish', 'expected_revision' => 1, 'force' => true ),
);
foreach ( $invalid_toc_operations as $invalid_toc_operation ) {
    $invalid_toc_call = $server->handle_post( mcp_request( array(
        'jsonrpc' => '2.0', 'id' => 'invalid-toc', 'method' => 'tools/call',
        'params' => array( 'name' => 'library_toc', 'arguments' => $invalid_toc_operation ),
    ) ) );
    mcp_assert( true === $invalid_toc_call->get_data()['result']['isError'], 'Invalid TOC operations should fail at the MCP boundary.' );
}
mcp_assert( $toc_request_count === count( $GLOBALS['mcp_test_internal_requests'] ), 'Rejected TOC operations must not reach REST.' );

$toc_summary_fixture = array(
    'version_id'       => 73,
    'item_id'          => 42,
    'content_revision' => 9,
    'state'            => 'published_with_draft',
    'draft'            => array(
        'source_kind' => 'pdf_agent',
        'updated_at'  => '2026-09-21 12:00:00',
        'entries'     => array(
            array(
                'label'    => 'Part 1',
                'children' => array(
                    array( 'label' => 'Chapter 1' ),
                    array( 'label' => 'Chapter 2', 'children' => array( array( 'label' => 'Section 1' ) ) ),
                ),
            ),
            array( 'label' => 'Part 2' ),
        ),
        'warnings'    => array( array( 'code' => 'ocr_uncertain', 'message' => 'Review heading.' ), array( 'code' => 'manual_review', 'message' => 'Check attribution.' ) ),
        'content_hash' => 'must-not-cross',
        'updated_by'   => 7,
    ),
    'published'         => array(
        'source_kind'  => 'manual',
        'published_at' => '2026-09-20 10:00:00',
        'entries'      => array( array( 'label' => 'Published chapter' ) ),
        'content_hash'  => 'must-not-cross',
        'published_by'  => 7,
    ),
    'draft_stale'     => false,
    'published_stale' => false,
    'can_publish'     => true,
    'secret'          => 'must-not-cross',
);
$expected_toc_summary = array(
    'version_id'       => 73,
    'item_id'          => 42,
    'content_revision' => 9,
    'state'            => 'published_with_draft',
    'draft'            => array( 'source_kind' => 'pdf_agent', 'updated_at' => '2026-09-21 12:00:00', 'entry_count' => 5, 'warning_count' => 2, 'warnings' => array( array( 'code' => 'ocr_uncertain', 'message' => 'Review heading.' ), array( 'code' => 'manual_review', 'message' => 'Check attribution.' ) ) ),
    'published'        => array( 'source_kind' => 'manual', 'published_at' => '2026-09-20 10:00:00', 'entry_count' => 1, 'warning_count' => 0 ),
    'draft_stale'      => false,
    'published_stale'  => false,
    'can_publish'      => true,
);
$GLOBALS['mcp_test_rest_fixture'] = $toc_summary_fixture;
$toc_compact_read = $server->handle_post( mcp_request( array(
    'jsonrpc' => '2.0', 'id' => 'toc-compact-read', 'method' => 'tools/call',
    'params' => array( 'name' => 'library_toc', 'arguments' => array( 'version_id' => 73, 'action' => 'read', 'response' => array( 'mode' => 'compact' ) ) ),
) ) );
$toc_compact_read_result = $toc_compact_read->get_data()['result']['structuredContent'];
mcp_assert( $expected_toc_summary === $toc_compact_read_result['data'], 'Compact TOC reads should return bounded nested entry and warning counts.' );
mcp_assert( $expected_toc_summary['draft']['warnings'] === $toc_compact_read_result['data']['draft']['warnings'] && ! isset( $toc_compact_read_result['data']['published']['warnings'] ), 'Compact TOC summaries should retain bounded draft warning details and omit published warnings.' );
mcp_assert( array( 'mode' => 'compact', 'toc_summary' => true ) === (array) $toc_compact_read_result['meta']->projection, 'Compact TOC reads should identify the summary projection.' );
mcp_assert( ! isset( $toc_compact_read_result['data']['draft']['content_hash'] ) && ! isset( $toc_compact_read_result['data']['published']['published_by'] ) && ! isset( $toc_compact_read_result['data']['secret'] ), 'TOC summaries should omit hashes, actors, and unrelated fields.' );

$toc_full_read = $server->handle_post( mcp_request( array(
    'jsonrpc' => '2.0', 'id' => 'toc-full-read', 'method' => 'tools/call',
    'params' => array( 'name' => 'library_toc', 'arguments' => array( 'version_id' => 73, 'action' => 'read', 'response' => array( 'mode' => 'full' ) ) ),
) ) );
$toc_full_read_result = $toc_full_read->get_data()['result']['structuredContent'];
mcp_assert( $toc_summary_fixture === $toc_full_read_result['data'] && ! isset( $toc_full_read_result['meta']->projection ), 'Explicit full TOC reads should preserve the exact REST body.' );

$toc_default_mutation = $server->handle_post( mcp_request( array(
    'jsonrpc' => '2.0', 'id' => 'toc-default-mutation', 'method' => 'tools/call',
    'params' => array( 'name' => 'library_toc', 'arguments' => array(
        'version_id' => 73,
        'action' => 'replace_draft',
        'expected_revision' => 9,
        'data' => array( 'source_kind' => 'manual', 'entries' => array( array( 'label' => 'Replacement', 'target' => array( 'type' => 'pdf', 'page' => 1 ) ) ) ),
    ) ),
) ) );
$toc_default_mutation_result = $toc_default_mutation->get_data()['result']['structuredContent'];
mcp_assert( $expected_toc_summary === $toc_default_mutation_result['data'] && array( 'mode' => 'compact', 'toc_summary' => true ) === (array) $toc_default_mutation_result['meta']->projection, 'TOC mutations should default to compact receipts.' );
mcp_assert( 9 === $GLOBALS['mcp_test_last_internal_request']->get_json_params()['expected_revision'] && ! array_key_exists( 'response', $GLOBALS['mcp_test_last_internal_request']->get_json_params() ), 'TOC response options must not reach the REST mutation body.' );

$null_toc_fixture = $toc_summary_fixture;
$null_toc_fixture['draft'] = null;
$null_toc_fixture['published'] = null;
$GLOBALS['mcp_test_rest_fixture'] = $null_toc_fixture;
$null_toc_call = $server->handle_post( mcp_request( array(
    'jsonrpc' => '2.0', 'id' => 'toc-null-snapshots', 'method' => 'tools/call',
    'params' => array( 'name' => 'library_toc', 'arguments' => array( 'version_id' => 73, 'action' => 'read', 'response' => array( 'mode' => 'compact' ) ) ),
) ) );
$null_toc_data = $null_toc_call->get_data()['result']['structuredContent']['data'];
mcp_assert( null === $null_toc_data['draft'] && null === $null_toc_data['published'], 'TOC summaries should preserve null draft and published snapshots.' );

$overflow_toc_fixture = $toc_summary_fixture;
$overflow_toc_fixture['draft']['entries'] = array_fill( 0, 513, array( 'label' => 'Overflow' ) );
$GLOBALS['mcp_test_rest_fixture'] = $overflow_toc_fixture;
$overflow_toc_call = $server->handle_post( mcp_request( array(
    'jsonrpc' => '2.0', 'id' => 'toc-overflow-summary', 'method' => 'tools/call',
    'params' => array( 'name' => 'library_toc', 'arguments' => array( 'version_id' => 73, 'action' => 'read', 'response' => array( 'mode' => 'compact' ) ) ),
) ) );
$overflow_toc_data = $overflow_toc_call->get_data()['result']['structuredContent']['data'];
mcp_assert( null === $overflow_toc_data['draft']['entry_count'], 'TOC summaries should report null rather than fabricate an over-limit entry count.' );

$invalid_toc_response_count = count( $GLOBALS['mcp_test_internal_requests'] );
$invalid_toc_response = $server->handle_post( mcp_request( array(
    'jsonrpc' => '2.0', 'id' => 'invalid-toc-response', 'method' => 'tools/call',
    'params' => array( 'name' => 'library_toc', 'arguments' => array( 'version_id' => 73, 'action' => 'read', 'response' => array( 'mode' => 'compact', 'fields' => array( 'entries' ) ) ) ),
) ) );
mcp_assert( true === $invalid_toc_response->get_data()['result']['isError'] && $invalid_toc_response_count === count( $GLOBALS['mcp_test_internal_requests'] ), 'Malformed TOC response options should fail before REST dispatch.' );

$GLOBALS['mcp_test_rest_fixture'] = array( 'code' => 'toc_conflict', 'message' => 'Revision changed.', 'secret' => 'must-not-cross' );
$GLOBALS['mcp_test_rest_status'] = 409;
$toc_failure_call = $server->handle_post( mcp_request( array(
    'jsonrpc' => '2.0', 'id' => 'toc-summary-failure', 'method' => 'tools/call',
    'params' => array( 'name' => 'library_toc', 'arguments' => array( 'version_id' => 73, 'action' => 'read', 'response' => array( 'mode' => 'compact' ) ) ),
) ) );
$toc_failure_result = $toc_failure_call->get_data()['result']['structuredContent'];
mcp_assert( 409 === $toc_failure_result['status'] && $GLOBALS['mcp_test_rest_fixture'] === $toc_failure_result['data'] && ! isset( $toc_failure_result['meta']->projection ), 'TOC errors should retain their exact unprojected REST body.' );
$GLOBALS['mcp_test_rest_status'] = 200;

$toc_preview_request_count = count( $GLOBALS['mcp_test_internal_requests'] );
$toc_preview_call = $server->handle_post( mcp_request( array(
    'jsonrpc' => '2.0', 'id' => 'toc-response-preview', 'method' => 'tools/call',
    'params' => array( 'name' => 'library_toc', 'arguments' => array(
        'version_id' => 73,
        'action' => 'replace_draft',
        'expected_revision' => 9,
        'data' => array( 'source_kind' => 'manual', 'entries' => array( array( 'label' => 'Preview' ) ) ),
        'response' => array( 'mode' => 'compact' ),
        'dry_run' => true,
    ) ),
) ) );
$toc_preview_data = $toc_preview_call->get_data()['result']['structuredContent']['data'];
mcp_assert( false === $toc_preview_call->get_data()['result']['isError'] && ! array_key_exists( 'response', get_object_vars( $toc_preview_data['request']['data'] ) ), 'TOC dry_run should validate response but keep the exact request unprojected.' );
mcp_assert( $toc_preview_request_count === count( $GLOBALS['mcp_test_internal_requests'] ), 'TOC dry_run with response must not dispatch REST.' );
$GLOBALS['mcp_test_rest_fixture'] = null;
$request_count_before_preview = count( $GLOBALS['mcp_test_internal_requests'] );

$ensure_preview = $server->handle_post(
    mcp_request(
        array(
            'jsonrpc' => '2.0',
            'id' => 'preview-network-author',
            'method' => 'tools/call',
            'params' => array(
                'name' => 'library_preview',
                'arguments' => array(
                    'tool' => 'library_ensure',
                    'arguments' => array(
                        'resource' => 'network_author',
                        'id' => 1093,
                    ),
                ),
            ),
        )
    )
);
$ensure_preview_data = $ensure_preview->get_data()['result']['structuredContent']['data'];
mcp_assert( '/free-library/v1/authors/ensure-network-user/1093' === $ensure_preview_data['request']['path'], 'Network-author preview should expose the focused resolver route.' );
mcp_assert( false === $ensure_preview_data['executed'], 'Network-author preview must not dispatch the resolver.' );
mcp_assert( $request_count_before_preview === count( $GLOBALS['mcp_test_internal_requests'] ), 'Network-author preview must remain side-effect free.' );

$item_preview = $server->handle_post(
    mcp_request(
        array(
            'jsonrpc' => '2.0',
            'id' => 'preview-item-update',
            'method' => 'tools/call',
            'params' => array(
                'name' => 'library_preview',
                'arguments' => array(
                    'tool' => 'library_update',
                    'arguments' => array(
                        'resource' => 'item',
                        'id' => 42,
                        'data' => array( 'title' => 'Only a title' ),
                    ),
                ),
            ),
        )
    )
);
$item_preview_data = $item_preview->get_data()['result']['structuredContent']['data'];
mcp_assert( 'unsupported' === $item_preview_data['patch']['status'], 'Item update previews should warn that partial payloads are unsupported.' );
mcp_assert( false !== strpos( $item_preview_data['patch']['guidance'], 'complete editable item payload' ), 'Item preview guidance should explain the safe update workflow.' );
mcp_assert( 'title' === array_key_first( (array) $item_preview_data['request']['data'] ), 'Preview should retain the proposed request body.' );
mcp_assert( $request_count_before_preview === count( $GLOBALS['mcp_test_internal_requests'] ), 'The standalone preview tool must not dispatch any internal REST request.' );

$command_preview_request_count = count( $GLOBALS['mcp_test_internal_requests'] );
$item_patch_preview = $server->handle_post( mcp_request( array(
    'jsonrpc' => '2.0',
    'id'      => 'preview-item-patch-command',
    'method'  => 'tools/call',
    'params'  => array(
        'name'      => 'library_preview',
        'arguments' => array(
            'tool'      => 'library_update',
            'arguments' => array( 'resource' => 'item_patch', 'id' => 42, 'data' => array( 'expected_revision' => 5, 'title' => 'Preview title' ) ),
        ),
    ),
) ) );
$item_patch_preview_result = $item_patch_preview->get_data()['result'];
$item_patch_preview_data = $item_patch_preview_result['structuredContent']['data'];
mcp_assert( false === $item_patch_preview_result['isError'], 'item_patch preview should run the command service read-only checks.' );
mcp_assert( 'item_patch' === $item_patch_preview_data['command_preview']['command'] && true === $item_patch_preview_data['command_preview']['preview'], 'item_patch preview should expose the actual command preview.' );
mcp_assert( 'Preview title' === $item_patch_preview_data['command_preview']['changes']['title'], 'item_patch preview should expose the proposed metadata diff.' );
mcp_assert( 'command_policy_read_only' === $item_patch_preview_data['validation']['target_permissions'] && 'command_current_revision_read_only' === $item_patch_preview_data['validation']['current_revision'], 'item_patch preview should report policy and revision reads accurately.' );
mcp_assert( $command_preview_request_count === count( $GLOBALS['mcp_test_internal_requests'] ), 'item_patch preview must not dispatch REST.' );

$item_relations_preview = $server->handle_post( mcp_request( array(
    'jsonrpc' => '2.0',
    'id'      => 'preview-item-relations-command',
    'method'  => 'tools/call',
    'params'  => array(
        'name'      => 'library_preview',
        'arguments' => array(
            'tool'      => 'library_update',
            'arguments' => array( 'resource' => 'item_relations', 'id' => 42, 'data' => array( 'expected_revision' => 5, 'family' => 'authors', 'mode' => 'replace', 'values' => array() ) ),
        ),
    ),
) ) );
$item_relations_preview_result = $item_relations_preview->get_data()['result'];
$item_relations_preview_data = $item_relations_preview_result['structuredContent']['data'];
mcp_assert( false === $item_relations_preview_result['isError'], 'item_relations preview should run the actual relation planner with read-only database access.' );
mcp_assert( 'item_relations' === $item_relations_preview_data['command_preview']['command'] && false === $item_relations_preview_data['command_preview']['changed'], 'An empty relation replacement should expose its actual no-change preview.' );
mcp_assert( 'command_database_read_only_no_files' === $item_relations_preview_data['validation']['database_and_files'], 'Relation previews should identify their database-only read boundary.' );
mcp_assert( $command_preview_request_count === count( $GLOBALS['mcp_test_internal_requests'] ), 'item_relations preview must not dispatch REST.' );

$item_activity_preview = $server->handle_post( mcp_request( array(
    'jsonrpc' => '2.0',
    'id'      => 'preview-item-activity-command',
    'method'  => 'tools/call',
    'params'  => array(
        'name'      => 'library_preview',
        'arguments' => array(
            'tool'      => 'library_update',
            'arguments' => array( 'resource' => 'item_activity', 'id' => 42, 'data' => array( 'expected_revision' => 5 ) ),
        ),
    ),
) ) );
$item_activity_preview_result = $item_activity_preview->get_data()['result'];
$item_activity_preview_data = $item_activity_preview_result['structuredContent']['data'];
mcp_assert( false === $item_activity_preview_result['isError'], 'item_activity preview should run its policy and revision checks even when the activity provider is unavailable.' );
mcp_assert( 'item_activity' === $item_activity_preview_data['command_preview']['command'] && 'unavailable' === $item_activity_preview_data['command_preview']['outcome'], 'item_activity preview should surface the read-only provider availability result.' );
mcp_assert( 'not_contacted' === $item_activity_preview_data['validation']['external_services'], 'item_activity preview should document that publication was not attempted.' );
mcp_assert( $command_preview_request_count === count( $GLOBALS['mcp_test_internal_requests'] ), 'item_activity preview must not dispatch REST.' );

$GLOBALS['mcp_test_item_edit_allowed'] = false;
$denied_command_preview = $server->handle_post( mcp_request( array(
    'jsonrpc' => '2.0',
    'id'      => 'preview-item-command-denied',
    'method'  => 'tools/call',
    'params'  => array(
        'name'      => 'library_preview',
        'arguments' => array(
            'tool'      => 'library_update',
            'arguments' => array( 'resource' => 'item_patch', 'id' => 42, 'data' => array( 'expected_revision' => 5, 'title' => 'Denied' ) ),
        ),
    ),
) ) );
$denied_command_preview_result = $denied_command_preview->get_data()['result'];
mcp_assert( true === $denied_command_preview_result['isError'] && 'rest_forbidden' === $denied_command_preview_result['structuredContent']['data']['code'], 'Command previews should surface policy denial from the actual command service.' );
$GLOBALS['mcp_test_item_edit_allowed'] = true;
$stale_command_preview = $server->handle_post( mcp_request( array(
    'jsonrpc' => '2.0',
    'id'      => 'preview-item-command-stale',
    'method'  => 'tools/call',
    'params'  => array(
        'name'      => 'library_preview',
        'arguments' => array(
            'tool'      => 'library_update',
            'arguments' => array( 'resource' => 'item_patch', 'id' => 42, 'data' => array( 'expected_revision' => 4, 'title' => 'Stale' ) ),
        ),
    ),
) ) );
$stale_command_preview_result = $stale_command_preview->get_data()['result'];
mcp_assert( true === $stale_command_preview_result['isError'] && 'item_revision_conflict' === $stale_command_preview_result['structuredContent']['data']['code'], 'Command previews should surface stale revision denial from the actual command service.' );
mcp_assert( $command_preview_request_count === count( $GLOBALS['mcp_test_internal_requests'] ), 'Denied and stale command previews must remain dispatch-free.' );

$collection_preview = $server->handle_post(
    mcp_request(
        array(
            'jsonrpc' => '2.0',
            'id' => 'preview-collection-update',
            'method' => 'tools/call',
            'params' => array(
                'name' => 'library_preview',
                'arguments' => array(
                    'tool' => 'library_update',
                    'arguments' => array(
                        'resource' => 'collection',
                        'id' => 7,
                        'data' => array( 'description' => 'Changed' ),
                    ),
                ),
            ),
        )
    )
);
$collection_preview_data = $collection_preview->get_data()['result']['structuredContent']['data'];
mcp_assert( 'supported' === $collection_preview_data['patch']['status'], 'Collection update previews should report supported partial updates.' );
mcp_assert( true === $collection_preview_data['patch']['partialDataSafe'], 'Patch-safe resources should expose a machine-readable boolean.' );
mcp_assert( 'Only supplied collection metadata changes. Membership uses collection_membership; item_ids replacement is retired.' === $collection_preview_data['patch']['guidance'], 'Collection metadata previews should publish the replacement-retirement guidance.' );
mcp_assert( $request_count_before_preview === count( $GLOBALS['mcp_test_internal_requests'] ), 'All preview variants must remain dispatch-free.' );

$call_membership_tool = static function ( $tool, $arguments ) use ( $server ) {
	if ( 'library_preview' === $tool ) {
		$arguments = array( 'tool' => 'library_update', 'arguments' => $arguments );
	}
	return $server->handle_post( mcp_request( array(
		'jsonrpc' => '2.0',
		'id'      => 'collection-membership-' . $tool,
		'method'  => 'tools/call',
		'params'  => array( 'name' => $tool, 'arguments' => $arguments ),
	) ) );
};

$valid_membership_cases = array(
	array( 'input' => array( 'add_item_ids' => array( 9, 3, 9 ), 'remove_item_ids' => array( 12, 10 ) ), 'expected' => array( 'add_item_ids' => array( 3, 9 ), 'remove_item_ids' => array( 10, 12 ) ) ),
	array( 'input' => array( 'add_item_ids' => array( 8, 8 ) ), 'expected' => array( 'add_item_ids' => array( 8 ), 'remove_item_ids' => array() ) ),
	array( 'input' => array( 'remove_item_ids' => array( 7 ) ), 'expected' => array( 'add_item_ids' => array(), 'remove_item_ids' => array( 7 ) ) ),
	array( 'input' => array( 'add_item_ids' => array() ), 'expected' => array( 'add_item_ids' => array(), 'remove_item_ids' => array() ) ),
	array( 'input' => array( 'add_item_ids' => array(), 'remove_item_ids' => array() ), 'expected' => array( 'add_item_ids' => array(), 'remove_item_ids' => array() ) ),
);
foreach ( $valid_membership_cases as $membership_case ) {
	$before = count( $GLOBALS['mcp_test_internal_requests'] );
	$membership_response = $call_membership_tool( 'library_update', array( 'resource' => 'collection_membership', 'id' => 7, 'data' => $membership_case['input'] ) );
	$membership_result = $membership_response->get_data()['result'];
	mcp_assert( false === $membership_result['isError'] && $before + 1 === count( $GLOBALS['mcp_test_internal_requests'] ), 'Each valid collection membership intent should dispatch exactly once.' );
	$membership_request = $GLOBALS['mcp_test_last_internal_request'];
	mcp_assert( 'PATCH' === $membership_request->get_method() && '/free-library/v1/collections/7/items' === $membership_request->get_route(), 'Collection membership should use the explicit PATCH route.' );
	mcp_assert( array() === $membership_request->query_params && $membership_case['expected'] === $membership_request->get_json_params(), 'Collection membership should dispatch only normalized intent with no query parameters.' );
}

$membership_preview_request_count = count( $GLOBALS['mcp_test_internal_requests'] );
$membership_dry_run = $call_membership_tool( 'library_update', array(
	'resource' => 'collection_membership',
	'id'       => 7,
	'data'     => array( 'add_item_ids' => array( 9, 3, 9 ) ),
	'dry_run'  => true,
) );
$membership_dry_run_data = $membership_dry_run->get_data()['result']['structuredContent']['data'];
mcp_assert( false === $membership_dry_run->get_data()['result']['isError'] && false === $membership_dry_run_data['executed'], 'Collection membership dry_run should resolve an intent-only preview.' );
mcp_assert( '/free-library/v1/collections/7/items' === $membership_dry_run_data['request']['path'] && array( 'add_item_ids' => array( 3, 9 ), 'remove_item_ids' => array() ) === (array) $membership_dry_run_data['request']['data'], 'Collection membership dry_run should expose the normalized request intent.' );
mcp_assert( 'not_checked' === $membership_dry_run_data['validation']['target_permissions'] && ! isset( $membership_dry_run_data['command_preview'] ) && ! array_key_exists( 'added_count', $membership_dry_run_data ), 'Collection membership previews must not claim authority or changed counts.' );
$membership_preview = $call_membership_tool( 'library_preview', array( 'resource' => 'collection_membership', 'id' => 7, 'data' => array( 'remove_item_ids' => array( 12, 10 ) ) ) );
$membership_preview_data = $membership_preview->get_data()['result']['structuredContent']['data'];
mcp_assert( false === $membership_preview->get_data()['result']['isError'] && false === $membership_preview_data['executed'], 'library_preview should accept collection membership without executing it.' );
mcp_assert( array( 'add_item_ids' => array(), 'remove_item_ids' => array( 10, 12 ) ) === (array) $membership_preview_data['request']['data'], 'library_preview should use the same canonical membership intent as a write.' );
mcp_assert( $membership_preview_request_count === count( $GLOBALS['mcp_test_internal_requests'] ), 'Collection membership dry_run and library_preview must never dispatch REST.' );

$invalid_membership_arguments = array(
	array( 'id' => '7' ),
	array( 'id' => null ),
	array( 'id' => 0 ),
	array( 'id' => -1 ),
	array( 'id' => true ),
	array( 'data' => array( 'add_item_ids' => array( '8' ) ) ),
	array( 'data' => array( 'add_item_ids' => array( -8 ) ) ),
	array( 'data' => array( 'add_item_ids' => array( true ) ) ),
	array( 'data' => array( 'add_item_ids' => array( 1 ), 'remove_item_ids' => array( 1 ) ) ),
	array( 'data' => array( 'add_item_ids' => range( 1, 101 ), 'remove_item_ids' => range( 102, 201 ) ) ),
	array( 'data' => array( 'add_item_ids' => array( 'named' => 1 ) ) ),
	array( 'data' => array( 'add_item_ids' => array(), 'unknown' => array() ) ),
	array( 'data' => array() ),
	array( 'data' => array( 'remove_item_ids' => null ) ),
	array( 'params' => array( 'page' => 1 ) ),
	array( 'params' => null ),
	array( 'unexpected' => true ),
	array( 'dry_run' => 'true' ),
);
$invalid_membership_request_count = count( $GLOBALS['mcp_test_internal_requests'] );
foreach ( $invalid_membership_arguments as $invalid_membership_override ) {
	$invalid_membership = $call_membership_tool( 'library_update', array_merge(
		array( 'resource' => 'collection_membership', 'id' => 7, 'data' => array( 'add_item_ids' => array( 1 ) ) ),
		$invalid_membership_override
	) );
	$invalid_membership_result = $invalid_membership->get_data()['result'];
	mcp_assert( true === $invalid_membership_result['isError'] && 400 === $invalid_membership_result['structuredContent']['status'], 'Malformed collection membership input should fail with a 400 before REST.' );
}
$invalid_membership_preview = $call_membership_tool( 'library_preview', array( 'resource' => 'collection_membership', 'id' => 7, 'data' => array( 'add_item_ids' => array( '8' ) ) ) );
mcp_assert( true === $invalid_membership_preview->get_data()['result']['isError'], 'Malformed membership intent should also fail through library_preview.' );
mcp_assert( $invalid_membership_request_count === count( $GLOBALS['mcp_test_internal_requests'] ), 'Malformed collection membership input must not dispatch REST.' );

$retired_membership_request_count = count( $GLOBALS['mcp_test_internal_requests'] );
foreach ( array( null, 'invalid', array(), 1, false ) as $retired_item_ids ) {
	$retired_arguments = array( 'resource' => 'collection', 'id' => 7, 'data' => array( 'description' => 'Metadata only', 'item_ids' => $retired_item_ids ) );
	foreach ( array( 'library_update', 'library_preview' ) as $retired_tool ) {
		$retired_membership = $call_membership_tool( $retired_tool, $retired_arguments );
		$retired_membership_result = $retired_membership->get_data()['result'];
		$retired_membership_error = $retired_membership_result['structuredContent'];
		mcp_assert( true === $retired_membership_result['isError'] && 410 === $retired_membership_error['status'], 'Collection item_ids replacement should return HTTP 410 for any supplied value.' );
		mcp_assert( 'collection_membership_replacement_retired' === $retired_membership_error['data']['code'] && 'Collection membership replacement is retired. Use explicit add_item_ids and remove_item_ids.' === $retired_membership_error['data']['message'], 'Collection item_ids retirement should use its exact code and message.' );
	}
	$retired_dry_run_arguments = $retired_arguments;
	$retired_dry_run_arguments['dry_run'] = true;
	$retired_dry_run = $call_membership_tool( 'library_update', $retired_dry_run_arguments );
	$retired_dry_run_result = $retired_dry_run->get_data()['result'];
	mcp_assert( true === $retired_dry_run_result['isError'] && 410 === $retired_dry_run_result['structuredContent']['status'] && 'collection_membership_replacement_retired' === $retired_dry_run_result['structuredContent']['data']['code'], 'Collection item_ids replacement should also return its retirement error through dry_run.' );
}
mcp_assert( $retired_membership_request_count === count( $GLOBALS['mcp_test_internal_requests'] ), 'Retired collection replacement writes and previews must not dispatch REST.' );

$collection_metadata_write = $call_membership_tool( 'library_update', array( 'resource' => 'collection', 'id' => 7, 'data' => array( 'description' => 'Metadata remains writable.' ) ) );
mcp_assert( false === $collection_metadata_write->get_data()['result']['isError'], 'Collection metadata updates should remain available.' );
mcp_assert( 'PUT' === $GLOBALS['mcp_test_last_internal_request']->get_method() && '/free-library/v1/collections/7' === $GLOBALS['mcp_test_last_internal_request']->get_route(), 'Collection metadata should retain its existing PUT route.' );

$request_count_before_preview = count( $GLOBALS['mcp_test_internal_requests'] );
$invalid_preview = $server->handle_post(
    mcp_request(
        array(
            'jsonrpc' => '2.0',
            'id' => 'preview-read-tool',
            'method' => 'tools/call',
            'params' => array(
                'name' => 'library_preview',
                'arguments' => array(
                    'tool' => 'library_get',
                    'arguments' => array( 'resource' => 'item', 'id' => 1 ),
                ),
            ),
        )
    )
);
mcp_assert( true === $invalid_preview->get_data()['result']['isError'], 'Preview should reject non-mutation target tools.' );
mcp_assert( $request_count_before_preview === count( $GLOBALS['mcp_test_internal_requests'] ), 'Rejected previews must not dispatch internal REST requests.' );

$invalid_tool = $server->handle_post(
    mcp_request(
        array(
            'jsonrpc' => '2.0',
            'id' => 4,
            'method' => 'tools/call',
            'params' => array( 'name' => 'library_get', 'arguments' => array( 'resource' => 'item' ) ),
        )
    )
);
mcp_assert( true === $invalid_tool->get_data()['result']['isError'], 'Tool input errors should be tool execution errors.' );
mcp_assert( 400 === $invalid_tool->get_data()['result']['structuredContent']['status'], 'Tool input errors should retain an actionable status.' );

$requests_before_owned_writes = count( $GLOBALS['mcp_test_internal_requests'] );
foreach ( array(
    array( 'name' => 'library_update', 'arguments' => array( 'resource' => 'item', 'id' => 99, 'data' => array( 'title' => 'Forbidden' ) ) ),
    array( 'name' => 'library_delete', 'arguments' => array( 'resource' => 'item', 'id' => 99 ) ),
    array( 'name' => 'library_update', 'arguments' => array( 'resource' => 'item_order', 'data' => array( 'items' => array( array( 'id' => 99, 'menu_order' => 1 ) ) ) ) ),
    array( 'name' => 'library_create', 'arguments' => array( 'resource' => 'item', 'data' => array( 'title' => 'Projection', 'lms_mode' => 1, 'extra_data' => array( 'lms_course_id' => 12 ) ) ) ),
) as $owned_write ) {
    $blocked = $server->handle_post( mcp_request( array(
        'jsonrpc' => '2.0', 'id' => 'owned-write', 'method' => 'tools/call',
        'params' => $owned_write,
    ) ) );
    mcp_assert( true === $blocked->get_data()['result']['isError'], 'MCP must reject external writes to LMS-owned projections.' );
}
mcp_assert( $requests_before_owned_writes === count( $GLOBALS['mcp_test_internal_requests'] ), 'Rejected LMS-owned MCP writes must not dispatch REST requests.' );

$same_origin = new WP_REST_Request( 'POST', '/free-library/v1/mcp' );
$same_origin->set_header( 'Origin', 'https://iarf.net' );
mcp_assert( true === $server->check_permissions( $same_origin ), 'The site origin should be allowed.' );

$GLOBALS['mcp_test_application_password'] = '';
$cookie_only_result = $server->check_permissions( new WP_REST_Request( 'POST', '/free-library/v1/mcp' ) );
mcp_assert( is_wp_error( $cookie_only_result ) && 401 === $cookie_only_result->get_error_data()['status'], 'A cookie-authenticated administrator must not access MCP without an Application Password.' );
$GLOBALS['mcp_test_application_password'] = 'test-application-password-uuid';

$bad_origin = new WP_REST_Request( 'POST', '/free-library/v1/mcp' );
$bad_origin->set_header( 'Origin', 'https://attacker.example' );
$bad_origin_result = $server->check_permissions( $bad_origin );
mcp_assert( is_wp_error( $bad_origin_result ) && 403 === $bad_origin_result->get_error_data()['status'], 'Cross-origin browser calls should be rejected.' );

$GLOBALS['mcp_test_logged_in'] = false;
$auth_result = $server->check_permissions( new WP_REST_Request( 'POST', '/free-library/v1/mcp' ) );
mcp_assert( is_wp_error( $auth_result ) && 401 === $auth_result->get_error_data()['status'], 'Anonymous requests should receive 401.' );
$auth_response = new WP_REST_Response( array( 'code' => 'unauthorized' ), 401 );
$auth_request = new WP_REST_Request( 'POST', '/free-library/v1/mcp' );
$auth_response = $server->add_response_headers( $auth_response, new WP_REST_Server(), $auth_request );
mcp_assert( isset( $auth_response->get_headers()['WWW-Authenticate'] ), 'HTTP 401 responses should advertise Basic application-password authentication.' );
mcp_assert( 'no-store, no-cache, must-revalidate, max-age=0' === $auth_response->get_headers()['Cache-Control'], 'MCP responses should never be cached.' );
$GLOBALS['mcp_test_logged_in'] = true;
$GLOBALS['mcp_test_manage_options'] = false;
$GLOBALS['mcp_test_edit_others_posts'] = true;
mcp_assert( true === $server->check_permissions( $same_origin ), 'An approved editor must enter MCP without manage_options.' );
$GLOBALS['mcp_test_application_password'] = '';
$editor_cookie_result = $server->check_permissions( $same_origin );
mcp_assert( is_wp_error( $editor_cookie_result ) && 401 === $editor_cookie_result->get_error_data()['status'], 'Editors still need an authenticated Application Password.' );
$GLOBALS['mcp_test_application_password'] = 'test-application-password-uuid';
$GLOBALS['mcp_test_approved'] = false;
$editor_denied_result = $server->check_permissions( $same_origin );
mcp_assert( is_wp_error( $editor_denied_result ) && 403 === $editor_denied_result->get_error_data()['status'], 'Unapproved editors must not enter MCP.' );
$GLOBALS['mcp_test_manage_options'] = true;
$admin_denied_result = $server->check_permissions( $same_origin );
mcp_assert( is_wp_error( $admin_denied_result ) && 403 === $admin_denied_result->get_error_data()['status'], 'Administrator capability must not bypass approval.' );
$GLOBALS['mcp_test_manage_options'] = false;
$GLOBALS['mcp_test_approved'] = true;
$GLOBALS['mcp_test_edit_others_posts'] = false;
$non_editor_result = $server->check_permissions( $same_origin );
mcp_assert( is_wp_error( $non_editor_result ) && 403 === $non_editor_result->get_error_data()['status'], 'Ordinary principals and editors who lose their capability must receive 403.' );
$GLOBALS['mcp_test_manage_options'] = true;

$resources = $server->handle_post( mcp_request( array( 'jsonrpc' => '2.0', 'id' => 5, 'method' => 'resources/list' ) ) );
mcp_assert( 10 === count( $resources->get_data()['result']['resources'] ), 'Ten discoverable resources should be exposed, including the split MCP topic resources.' );
$help = $server->handle_post(
    mcp_request( array( 'jsonrpc' => '2.0', 'id' => 51, 'method' => 'resources/read', 'params' => array( 'uri' => 'free-library://mcp/help' ) ) )
);
mcp_assert( false !== strpos( $help->get_data()['result']['contents'][0]['text'], 'Library MCP server' ), 'The MCP help resource should be readable.' );
mcp_assert( false !== strpos( $help->get_data()['result']['contents'][0]['text'], 'tool_schema_hash' ), 'The MCP help resource should explain contract refresh.' );
mcp_assert( false !== strpos( $help->get_data()['result']['contents'][0]['text'], 'library_shortcode' ) && false !== strpos( $help->get_data()['result']['contents'][0]['text'], '90vw' ) && false !== strpos( strtolower( $help->get_data()['result']['contents'][0]['text'] ), 'refresh tools/list' ), 'The MCP help resource should describe library_shortcode and client contract refresh.' );
$structure_guide = $server->handle_post( mcp_request( array( 'jsonrpc' => '2.0', 'id' => 'structure-guide', 'method' => 'resources/read', 'params' => array( 'uri' => 'free-library://catalogue/structure-guidance' ) ) ) );
$structure_text = $structure_guide->get_data()['result']['contents'][0]['text'];
mcp_assert( false !== strpos( $structure_text, 'kind' ) && false !== strpos( $structure_text, 'menu_order' ) && false !== strpos( $structure_text, 'complete replacement' ), 'Discoverable cataloguing guidance must cover explicit parts, ordering, and safe TOC replacement.' );
$status = $server->handle_post(
    mcp_request( array( 'jsonrpc' => '2.0', 'id' => 52, 'method' => 'resources/read', 'params' => array( 'uri' => 'free-library://catalogue/status' ) ) )
);
$status_data = json_decode( $status->get_data()['result']['contents'][0]['text'], true );
mcp_assert( is_array( $status_data ) && $manifest === $status_data['contract'], 'Catalogue status should expose the same current contract manifest.' );
$prompts = $server->handle_post( mcp_request( array( 'jsonrpc' => '2.0', 'id' => 6, 'method' => 'prompts/list' ) ) );
mcp_assert( 5 === count( $prompts->get_data()['result']['prompts'] ), 'Five workflow prompts should be exposed.' );
$review_prompt = $server->handle_post( mcp_request( array(
    'jsonrpc' => '2.0',
    'id' => 61,
    'method' => 'prompts/get',
    'params' => array(
        'name' => 'review_translation',
        'arguments' => array(
            'item_id' => 42,
            'source_language' => 'en',
            'target_language' => 'pl',
        ),
    ),
) ) );
$review_prompt_text = $review_prompt->get_data()['result']['messages'][0]['content']['text'];
mcp_assert( false !== strpos( $review_prompt_text, 'source_language=en' ), 'Translation-review prompt should retain the explicit source language.' );
mcp_assert( false !== strpos( $review_prompt_text, 'language=pl' ), 'Translation-review prompt should retain the explicit target language.' );

$bulk_retirement_arguments = array( 'resource' => 'items_bulk', 'params' => array( 'id' => 42 ), 'data' => array( 'text' => "-----TITLE-----\nOld item----\n-----TAGS-----obsolete----\n" ) );
$bulk_retirement_requests_before = count( $GLOBALS['mcp_test_internal_requests'] );
foreach ( array( 'execute', 'dry_run', 'preview' ) as $retirement_mode ) {
    $arguments = $bulk_retirement_arguments;
    if ( 'dry_run' === $retirement_mode ) $arguments['dry_run'] = true;
    $name = 'library_update';
    if ( 'preview' === $retirement_mode ) {
        $name = 'library_preview';
        $arguments = array( 'tool' => 'library_update', 'arguments' => $arguments );
    }
    $response = $server->handle_post( mcp_request( array( 'jsonrpc' => '2.0', 'id' => 'retired-bulk-' . $retirement_mode, 'method' => 'tools/call', 'params' => array( 'name' => $name, 'arguments' => $arguments ) ) ) );
    $retirement_result = $response->get_data()['result'];
    mcp_assert( true === $retirement_result['isError'] && 410 === $retirement_result['structuredContent']['status'], 'Retired bulk ' . $retirement_mode . ' must return a finite 410.' );
    mcp_assert( 'item_bulk_workflow_retired' === $retirement_result['structuredContent']['data']['code'], 'Retired bulk calls must expose the stable retirement code.' );
    mcp_assert( $bulk_retirement_requests_before === count( $GLOBALS['mcp_test_internal_requests'] ), 'Retired bulk calls and previews must not dispatch REST.' );
}
mcp_assert( ! in_array( 'items_bulk', $tools_by_name['library_update']['inputSchema']['properties']['resource']['enum'], true ), 'Retired bulk must not be advertised in the update resource enum.' );
mcp_assert( null === mcp_schema_variant_for_resource( $tools_by_name['library_update']['inputSchema'], 'items_bulk' ), 'Retired bulk must not be admitted by any update schema branch.' );
mcp_assert( ! array_key_exists( 'items_bulk', $patch_meta ), 'Retired bulk must not be advertised in patch support.' );

$dry_run_error_summary = static function ( $result ) {
	if ( isset( $result['structuredContent']['data'] ) && is_array( $result['structuredContent']['data'] ) ) {
		$data = $result['structuredContent']['data'];
		return array( $data['code'] ?? ( $data['error'] ?? '' ), $data['message'] ?? '' );
	}
	$decoded = json_decode( (string) ( $result['content'][0]['text'] ?? '' ), true );
	return array( $decoded['error'] ?? '', $decoded['message'] ?? '' );
};

$invalid_dry_run_values = array(
	'string true'  => 'true',
	'integer one'  => 1,
	'string yes'   => 'yes',
	'integer zero' => 0,
	'string false' => 'false',
	'null'         => null,
);
$delete_dry_run_request_count = count( $GLOBALS['mcp_test_internal_requests'] );
foreach ( $invalid_dry_run_values as $invalid_dry_run_label => $invalid_dry_run_value ) {
	$invalid_delete_dry_run = $server->handle_post( mcp_request( array(
		'jsonrpc' => '2.0',
		'id'      => 'invalid-delete-dry-run-' . $invalid_dry_run_label,
		'method'  => 'tools/call',
		'params'  => array(
			'name'      => 'library_delete',
			'arguments' => array(
				'resource' => 'item',
				'id'       => 42,
				'dry_run'  => $invalid_dry_run_value,
			),
		),
	) ) );
	$invalid_delete_dry_run_result = $invalid_delete_dry_run->get_data()['result'];
	$invalid_delete_dry_run_error  = $dry_run_error_summary( $invalid_delete_dry_run_result );
	mcp_assert( true === $invalid_delete_dry_run_result['isError'], 'library_delete must reject a non-boolean dry_run (' . $invalid_dry_run_label . ').' );
	mcp_assert( 400 === $invalid_delete_dry_run_result['structuredContent']['status'], 'Non-boolean library_delete dry_run must return a 400 tool error (' . $invalid_dry_run_label . ').' );
	mcp_assert( 'free_library_mcp_invalid_arguments' === $invalid_delete_dry_run_error[0] && 'dry_run must be a boolean.' === $invalid_delete_dry_run_error[1], 'Non-boolean library_delete dry_run must use the shared invalid-argument error shape (' . $invalid_dry_run_label . ').' );
	mcp_assert( $delete_dry_run_request_count === count( $GLOBALS['mcp_test_internal_requests'] ), 'Non-boolean library_delete dry_run must not dispatch a deletion (' . $invalid_dry_run_label . ').' );
}
$canonical_item_after_rejected_deletes = $GLOBALS['wpdb']->get_row( 'SELECT * FROM wp_free_library_items WHERE id = 42', ARRAY_A );
mcp_assert( is_array( $canonical_item_after_rejected_deletes ) && 42 === $canonical_item_after_rejected_deletes['id'], 'Rejected library_delete dry_run variants must leave the item present.' );

$single_non_boolean_dry_run_cases = array(
	'library_create'  => array(
		'arguments' => array( 'resource' => 'author', 'data' => array( 'name' => 'Dry-run author' ) ),
	),
	'library_update'  => array(
		'arguments' => array( 'resource' => 'term', 'taxonomy' => 'collection_type', 'id' => 9, 'data' => array( 'name' => 'Updated term', 'description' => 'Updated description', 'parent' => 4 ) ),
	),
	'library_toc'     => array(
		'arguments' => array( 'version_id' => 73, 'action' => 'replace_draft', 'expected_revision' => 4, 'data' => array( 'source_kind' => 'manual', 'entries' => array() ) ),
	),
	'library_upload'  => array(
		'arguments' => array( 'action' => 'cancel_staged_file', 'data' => array( 'staged_file_id' => 73 ) ),
	),
	'library_ensure'  => array(
		'arguments' => array( 'resource' => 'network_author', 'id' => 1093 ),
	),
	'library_preview' => array(
		'arguments' => array( 'tool' => 'library_delete', 'arguments' => array( 'resource' => 'item', 'id' => 42 ) ),
		'nested'    => true,
	),
);
$single_non_boolean_request_count = count( $GLOBALS['mcp_test_internal_requests'] );
foreach ( $single_non_boolean_dry_run_cases as $dry_run_tool => $dry_run_case ) {
	$dry_run_arguments = $dry_run_case['arguments'];
	if ( ! empty( $dry_run_case['nested'] ) ) {
		$dry_run_arguments['arguments']['dry_run'] = 'true';
	} else {
		$dry_run_arguments['dry_run'] = 'true';
	}
	$single_non_boolean_call = $server->handle_post( mcp_request( array(
		'jsonrpc' => '2.0',
		'id'      => 'single-non-boolean-dry-run-' . $dry_run_tool,
		'method'  => 'tools/call',
		'params'  => array( 'name' => $dry_run_tool, 'arguments' => $dry_run_arguments ),
	) ) );
	$single_non_boolean_result = $single_non_boolean_call->get_data()['result'];
	$single_non_boolean_error  = $dry_run_error_summary( $single_non_boolean_result );
	mcp_assert( true === $single_non_boolean_result['isError'], $dry_run_tool . ' must reject a non-boolean dry_run.' );
	mcp_assert( 400 === $single_non_boolean_result['structuredContent']['status'], $dry_run_tool . ' non-boolean dry_run must return a 400 tool error.' );
	mcp_assert( 'free_library_mcp_invalid_arguments' === $single_non_boolean_error[0] && 'dry_run must be a boolean.' === $single_non_boolean_error[1], $dry_run_tool . ' non-boolean dry_run must use the shared invalid-argument error shape.' );
	mcp_assert( $single_non_boolean_request_count === count( $GLOBALS['mcp_test_internal_requests'] ), $dry_run_tool . ' non-boolean dry_run must not dispatch REST.' );
}
foreach ( array(
	array( 'library_translation_runs', array( 'action' => 'start', 'item_ids' => array( 3 ), 'target_language' => 'pl', 'idempotency_key' => 'dry-run-regression-1', 'dry_run' => 'true' ) ),
	array( 'library_translation_review', array( 'action' => 'save', 'ref' => 'item.1', 'language' => 'pl', 'source_hash' => str_repeat( 'a', 64 ), 'revision' => 1, 'passages' => array(), 'dry_run' => 'true' ) ),
	array( 'library_private_pdf_import', array( 'action' => 'preflight', 'dry_run' => 'true' ) ),
) as $translation_or_import_non_boolean ) {
	$translation_or_import_call = $server->handle_post( mcp_request( array(
		'jsonrpc' => '2.0',
		'id'      => 'family-non-boolean-dry-run-' . $translation_or_import_non_boolean[0],
		'method'  => 'tools/call',
		'params'  => array( 'name' => $translation_or_import_non_boolean[0], 'arguments' => $translation_or_import_non_boolean[1] ),
	) ) );
	$translation_or_import_result = $translation_or_import_call->get_data()['result'];
	$translation_or_import_error  = $dry_run_error_summary( $translation_or_import_result );
	mcp_assert( true === $translation_or_import_result['isError'], $translation_or_import_non_boolean[0] . ' must reject a non-boolean dry_run.' );
	mcp_assert( 'free_library_mcp_invalid_arguments' === $translation_or_import_error[0] && 'dry_run must be a boolean.' === $translation_or_import_error[1], $translation_or_import_non_boolean[0] . ' non-boolean dry_run must use the shared invalid-argument error shape.' );
	mcp_assert( $single_non_boolean_request_count === count( $GLOBALS['mcp_test_internal_requests'] ), $translation_or_import_non_boolean[0] . ' non-boolean dry_run must not dispatch REST.' );
}

$nested_dry_run_cases = array(
	array(
		'label'     => 'upload data',
		'name'      => 'library_upload',
		'arguments' => array( 'action' => 'cancel_staged_file', 'data' => array( 'staged_file_id' => 73, 'dry_run' => true ) ),
	),
	array(
		'label'     => 'upload params',
		'name'      => 'library_upload',
		'arguments' => array( 'action' => 'generate_previews', 'params' => array( 'dry_run' => true ), 'data' => array() ),
	),
	array(
		'label'     => 'create data',
		'name'      => 'library_create',
		'arguments' => array( 'resource' => 'item', 'data' => array( 'title' => 'Nested dry-run', 'dry_run' => false ) ),
	),
	array(
		'label'     => 'update params',
		'name'      => 'library_update',
		'arguments' => array( 'resource' => 'item', 'id' => 42, 'params' => array( 'dry_run' => false ), 'data' => array() ),
	),
	array(
		'label'     => 'preview target data',
		'name'      => 'library_preview',
		'arguments' => array( 'tool' => 'library_delete', 'arguments' => array( 'resource' => 'item', 'id' => 42, 'data' => array( 'dry_run' => true ) ) ),
	),
	array(
		'label'     => 'preview target params',
		'name'      => 'library_preview',
		'arguments' => array( 'tool' => 'library_upload', 'arguments' => array( 'action' => 'cancel_staged_file', 'params' => array( 'dry_run' => true ), 'data' => array( 'staged_file_id' => 73 ) ) ),
	),
);
$nested_dry_run_request_count = count( $GLOBALS['mcp_test_internal_requests'] );
foreach ( $nested_dry_run_cases as $nested_dry_run_case ) {
	$nested_dry_run_response = $server->handle_post( mcp_request( array(
		'jsonrpc' => '2.0',
		'id'      => 'nested-dry-run-' . $nested_dry_run_case['label'],
		'method'  => 'tools/call',
		'params'  => array( 'name' => $nested_dry_run_case['name'], 'arguments' => $nested_dry_run_case['arguments'] ),
	) ) );
	$nested_dry_run_result = $nested_dry_run_response->get_data()['result'];
	$nested_dry_run_error  = $dry_run_error_summary( $nested_dry_run_result );
	mcp_assert( true === $nested_dry_run_result['isError'], $nested_dry_run_case['label'] . ' must reject a nested dry_run.' );
	mcp_assert( 400 === $nested_dry_run_result['structuredContent']['status'], $nested_dry_run_case['label'] . ' nested dry_run must return a 400 tool error.' );
	mcp_assert( 'free_library_mcp_invalid_arguments' === $nested_dry_run_error[0] && 'dry_run must be a top-level boolean.' === $nested_dry_run_error[1], $nested_dry_run_case['label'] . ' nested dry_run must use the shared invalid-argument error shape.' );
}
mcp_assert( $nested_dry_run_request_count === count( $GLOBALS['mcp_test_internal_requests'] ), 'Nested dry_run calls must not dispatch REST.' );

$family_dry_run_operations = array(
	array(
		'name'      => 'library_delete',
		'arguments' => array( 'resource' => 'item', 'id' => 42 ),
		'method'    => 'DELETE',
		'path'      => '/free-library/v1/items/42',
	),
	array(
		'name'      => 'library_create',
		'arguments' => array( 'resource' => 'author', 'data' => array( 'name' => 'Dry-run author' ) ),
		'method'    => 'POST',
		'path'      => '/free-library/v1/authors',
	),
	array(
		'name'      => 'library_update',
		'arguments' => array( 'resource' => 'term', 'taxonomy' => 'collection_type', 'id' => 9, 'data' => array( 'name' => 'Updated term', 'description' => 'Updated description', 'parent' => 4 ) ),
		'method'    => 'PUT',
		'path'      => '/free-library/v1/taxonomies/collection_type/terms/9',
	),
	array(
		'name'      => 'library_toc',
		'arguments' => array( 'version_id' => 73, 'action' => 'replace_draft', 'expected_revision' => 4, 'data' => array( 'source_kind' => 'manual', 'entries' => array() ) ),
		'method'    => 'PUT',
		'path'      => '/free-library/v1/tocs/versions/73/draft',
	),
	array(
		'name'      => 'library_upload',
		'arguments' => array( 'action' => 'cancel_staged_file', 'data' => array( 'staged_file_id' => 73 ) ),
		'method'    => 'DELETE',
		'path'      => '/free-library/v1/uploads/staged-file/73',
	),
);
foreach ( $family_dry_run_operations as $family_dry_run_operation ) {
	$family_preview_count = count( $GLOBALS['mcp_test_internal_requests'] );
	$family_preview_args  = $family_dry_run_operation['arguments'] + array( 'dry_run' => true );
	$family_preview       = $server->handle_post( mcp_request( array(
		'jsonrpc' => '2.0',
		'id'      => 'family-preview-' . $family_dry_run_operation['name'],
		'method'  => 'tools/call',
		'params'  => array( 'name' => $family_dry_run_operation['name'], 'arguments' => $family_preview_args ),
	) ) );
	$family_preview_result = $family_preview->get_data()['result'];
	mcp_assert( false === $family_preview_result['isError'], $family_dry_run_operation['name'] . ' should still accept boolean dry_run=true as a preview.' );
	mcp_assert( false === $family_preview_result['structuredContent']['data']['executed'] && $family_dry_run_operation['method'] === $family_preview_result['structuredContent']['data']['request']['method'] && $family_dry_run_operation['path'] === $family_preview_result['structuredContent']['data']['request']['path'], $family_dry_run_operation['name'] . ' dry_run=true should resolve as a non-executed preview.' );
	mcp_assert( $family_preview_count === count( $GLOBALS['mcp_test_internal_requests'] ), $family_dry_run_operation['name'] . ' dry_run=true must not dispatch REST.' );

	$family_execute_count = count( $GLOBALS['mcp_test_internal_requests'] );
	$family_execute_args  = $family_dry_run_operation['arguments'] + array( 'dry_run' => false );
	$family_execute       = $server->handle_post( mcp_request( array(
		'jsonrpc' => '2.0',
		'id'      => 'family-execute-' . $family_dry_run_operation['name'],
		'method'  => 'tools/call',
		'params'  => array( 'name' => $family_dry_run_operation['name'], 'arguments' => $family_execute_args ),
	) ) );
	$family_execute_result = $family_execute->get_data()['result'];
	mcp_assert( false === $family_execute_result['isError'], $family_dry_run_operation['name'] . ' should still accept boolean dry_run=false for execution.' );
	mcp_assert( $family_execute_count + 1 === count( $GLOBALS['mcp_test_internal_requests'] ) && $family_dry_run_operation['method'] === $GLOBALS['mcp_test_last_internal_request']->get_method() && $family_dry_run_operation['path'] === $GLOBALS['mcp_test_last_internal_request']->get_route(), $family_dry_run_operation['name'] . ' dry_run=false should dispatch its exact REST request once.' );
}
$family_absent_delete_count = count( $GLOBALS['mcp_test_internal_requests'] );
$family_absent_delete       = $server->handle_post( mcp_request( array(
	'jsonrpc' => '2.0',
	'id'      => 'family-execute-library_delete-absent',
	'method'  => 'tools/call',
	'params'  => array( 'name' => 'library_delete', 'arguments' => array( 'resource' => 'item', 'id' => 42 ) ),
) ) );
mcp_assert( false === $family_absent_delete->get_data()['result']['isError'] && $family_absent_delete_count + 1 === count( $GLOBALS['mcp_test_internal_requests'] ) && 'DELETE' === $GLOBALS['mcp_test_last_internal_request']->get_method() && '/free-library/v1/items/42' === $GLOBALS['mcp_test_last_internal_request']->get_route(), 'An absent library_delete dry_run should still execute its DELETE request.' );

foreach ( array( 'true' => true, 'false' => false ) as $preview_flag_label => $preview_flag_value ) {
	$family_preview_count = count( $GLOBALS['mcp_test_internal_requests'] );
	$family_preview_call  = $server->handle_post( mcp_request( array(
		'jsonrpc' => '2.0',
		'id'      => 'family-preview-target-' . $preview_flag_label,
		'method'  => 'tools/call',
		'params'  => array(
			'name'      => 'library_preview',
			'arguments' => array(
				'tool'      => 'library_delete',
				'arguments' => array( 'resource' => 'item', 'id' => 42, 'dry_run' => $preview_flag_value ),
			),
		),
	) ) );
	$family_preview_result = $family_preview_call->get_data()['result'];
	mcp_assert( false === $family_preview_result['isError'] && false === $family_preview_result['structuredContent']['data']['executed'] && 'DELETE' === $family_preview_result['structuredContent']['data']['request']['method'] && '/free-library/v1/items/42' === $family_preview_result['structuredContent']['data']['request']['path'], 'library_preview should accept boolean target dry_run=' . $preview_flag_label . ' and stay non-executed.' );
	mcp_assert( $family_preview_count === count( $GLOBALS['mcp_test_internal_requests'] ), 'library_preview with boolean target dry_run=' . $preview_flag_label . ' must not dispatch REST.' );
}
$family_absent_preview_count = count( $GLOBALS['mcp_test_internal_requests'] );
$family_absent_preview_call  = $server->handle_post( mcp_request( array(
	'jsonrpc' => '2.0',
	'id'      => 'family-preview-target-absent',
	'method'  => 'tools/call',
	'params'  => array(
		'name'      => 'library_preview',
		'arguments' => array(
			'tool'      => 'library_delete',
			'arguments' => array( 'resource' => 'item', 'id' => 42 ),
		),
	),
) ) );
$family_absent_preview_result = $family_absent_preview_call->get_data()['result'];
mcp_assert( false === $family_absent_preview_result['isError'] && false === $family_absent_preview_result['structuredContent']['data']['executed'] && 'DELETE' === $family_absent_preview_result['structuredContent']['data']['request']['method'] && '/free-library/v1/items/42' === $family_absent_preview_result['structuredContent']['data']['request']['path'], 'library_preview should accept an absent target dry_run and stay non-executed.' );
mcp_assert( $family_absent_preview_count === count( $GLOBALS['mcp_test_internal_requests'] ), 'library_preview with absent target dry_run must not dispatch REST.' );

$selector_calls = 0;
$GLOBALS['mcp_selector_filter'] = static function ( $selector ) use ( &$selector_calls ) {
    ++$selector_calls;
    return 1 === $selector_calls ? $selector : 'collection';
};
$normalized_read = $server->handle_post( mcp_request( array( 'jsonrpc' => '2.0', 'id' => 'normalize-once', 'method' => 'tools/call', 'params' => array( 'name' => 'library_get', 'arguments' => array( 'resource' => 'ITEM!', 'id' => 42 ) ) ) ) );
mcp_assert( 1 === $selector_calls && '/free-library/v1/items/42' === $GLOBALS['mcp_test_last_internal_request']->get_route(), 'Public MCP scope selection and dispatch must reuse the selector normalized exactly once.' );
$selector_calls = 0;
$normalized_preview = $server->handle_post( mcp_request( array( 'jsonrpc' => '2.0', 'id' => 'normalize-preview-once', 'method' => 'tools/call', 'params' => array( 'name' => 'library_preview', 'arguments' => array( 'tool' => 'library_create', 'arguments' => array( 'resource' => 'AUTHOR!', 'data' => array( 'name' => 'Synthetic author' ) ) ) ) ) ) );
mcp_assert( 1 === $selector_calls && '/free-library/v1/authors' === $normalized_preview->get_data()['result']['structuredContent']['data']['request']['path'], 'Nested preview must reuse its target selector for admission, routing and projection.' );
unset( $GLOBALS['mcp_selector_filter'] );

mcp_assert( true === ( $GLOBALS['mcp_test_by_agent'] ?? null ) && Free_Library_Origins::$agents > 0 && 0 === Free_Library_Origins::$agent, 'Requests made for an agent run marked as such, and the mark does not stay.' );
fwrite( STDOUT, "MCP server tests passed.\n" );

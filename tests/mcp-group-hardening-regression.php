<?php

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/' );
define( 'FREE_LIBRARY_VERSION', '1.6.1' );
define( 'FREE_LIBRARY_PLUGIN_DIR', dirname( __DIR__ ) . '/free-library/' );
define( 'FREE_LIBRARY_PREFIX', 'free_library' );
define( 'ARRAY_A', 'ARRAY_A' );
if ( ! defined( 'OBJECT' ) ) {
	define( 'OBJECT', 'OBJECT' );
}

$GLOBALS['mcp_group_test_editor']           = false;
$GLOBALS['mcp_group_test_logged_in']        = true;
$GLOBALS['mcp_group_test_group_membership'] = array( 201 => true );
$GLOBALS['mcp_group_test_requests']         = array();
$GLOBALS['mcp_group_test_writes']           = array();

final class WP_Error {
	public function __construct( private string $code, private string $message = '', private array $data = array() ) {}
	public function get_error_code(): string { return $this->code; }
	public function get_error_message(): string { return $this->message; }
	public function get_error_data(): array { return $this->data; }
}

final class WP_REST_Response {
	private array $headers = array();
	public function __construct( private mixed $data = null, private int $status = 200, array $headers = array() ) {
		foreach ( $headers as $name => $value ) {
			$this->headers[ $name ] = $value;
		}
	}
	public function get_data(): mixed { return $this->data; }
	public function get_status(): int { return $this->status; }
	public function get_headers(): array { return $this->headers; }
	public function header( string $name, $value ): void { $this->headers[ $name ] = $value; }
}

class WP_REST_Controller {
	protected $namespace = '';
}

final class WP_REST_Server {
	public const CREATABLE = 'POST';
	public const READABLE  = 'GET';
	public const DELETABLE = 'DELETE';
}

final class WP_REST_Request {
	private string $method;
	private string $route;
	private string $body = '';
	private array $headers = array();
	public array $query_params = array();
	public array $body_params = array();

	public function __construct( string $method = 'GET', string $route = '' ) {
		$this->method = strtoupper( $method );
		$this->route  = $route;
	}

	public function set_body( $body ): void { $this->body = (string) $body; }
	public function get_body(): string { return $this->body; }
	public function get_json_params() {
		$decoded = json_decode( $this->body, true );
		return is_array( $decoded ) ? $decoded : null;
	}
	public function set_header( $name, $value ): void { $this->headers[ strtolower( (string) $name ) ] = $value; }
	public function get_header( $name ) {
		$name = strtolower( (string) $name );
		return $this->headers[ $name ] ?? null;
	}
	public function get_method(): string { return $this->method; }
	public function get_route(): string { return $this->route; }
	public function set_query_params( $params ): void { $this->query_params = (array) $params; }
	public function get_query_params(): array { return $this->query_params; }
	public function set_body_params( $params ): void { $this->body_params = (array) $params; }
	public function get_params(): array {
		$json = $this->get_json_params();
		return array_merge( $this->query_params, $this->body_params, is_array( $json ) ? $json : array() );
	}
	public function get_param( $key ) {
		$params = $this->get_params();
		return $params[ $key ] ?? null;
	}
	public function set_param( $key, $value ): void {
		$params         = $this->get_params();
		$params[ $key ] = $value;
		$this->set_body_params( array_merge( $this->body_params, array( $key => $value ) ) );
	}
	public function offsetExists( $offset ): bool {
		return array_key_exists( (string) $offset, $this->get_params() );
	}
}

final class Free_Library_REST_API {
	private static $instance;
	public static function instance() {
		if ( ! self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}
	public function get_namespace(): string { return 'free-library/v1'; }
}

final class Free_Library_Database {
	private static $instance;
	public static function instance() {
		if ( ! self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}
	public function get_table_name( $name ): string { return 'wp_free_library_' . $name; }
}

final class MCP_Group_Test_DB {
	public string $last_error = '';
	public array $queries = array();
	public array $inserts = array();

	public function prepare( string $query, ...$args ): string {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		foreach ( $args as $arg ) {
			if ( str_contains( $query, '%i' ) ) {
				$query = preg_replace( '/%i/', '`' . (string) $arg . '`', $query, 1 );
				continue;
			}
			$query = preg_replace( '/%d/', (string) (int) $arg, $query, 1 );
			$query = preg_replace( '/%s/', "'" . addslashes( (string) $arg ) . "'", $query, 1 );
		}
		return $query;
	}

	public function get_results( string $query ): array {
		$this->queries[] = $query;
		if ( str_contains( $query, 'SELECT id, bp_group_id FROM' ) && preg_match( '/id IN \(([^)]+)\)/', $query, $matches ) ) {
			$ids  = array_values( array_filter( array_map( 'intval', explode( ',', $matches[1] ) ) ) );
			$rows = array();
			foreach ( $ids as $id ) {
				if ( 17 === $id ) {
					$rows[] = (object) array( 'id' => 17, 'bp_group_id' => 201 );
				}
			}
			return $rows;
		}
		return array();
	}

	public function get_col( string $query ): array {
		$this->queries[] = $query;
		return array();
	}

	public function insert( string $table, array $data ): int {
		$this->inserts[] = array( $table, $data );
		return 1;
	}
}

function get_option( $name, $fallback = false ) { return $fallback; }
function add_filter() {}
function apply_filters( $name, $value ) { unset( $name ); return $value; }
function do_action() {}
function is_user_logged_in(): bool { return (bool) $GLOBALS['mcp_group_test_logged_in']; }
function rest_get_authenticated_app_password(): string { return 'test-application-password-uuid'; }
function current_user_can( $capability ): bool {
	unset( $capability );
	return false;
}
function free_library_is_editor_or_admin(): bool { return (bool) $GLOBALS['mcp_group_test_editor']; }
function __( $text ) { return $text; }
function sanitize_key( $value ) {
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $value ) );
}
function sanitize_title( $value ) { return trim( preg_replace( '/[^a-z0-9\-]+/', '-', strtolower( (string) $value ) ), '-' ); }
function sanitize_text_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function sanitize_textarea_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function wp_kses_post( $value ) { return (string) $value; }
function wp_unslash( $value ) { return $value; }
function free_library_decode_input( $value ) { return $value; }
function get_current_user_id(): int { return 101; }
function free_library_normalize_language_code( $value, $fallback = 'und' ) { return (string) ( $value ?: $fallback ); }
function free_library_assert_item_library_writable( $item ) {
	unset( $item );
	return true;
}
function absint( $value ) { return abs( (int) $value ); }
function home_url() { return 'https://example.org'; }
function site_url() { return 'https://example.org/wp'; }
function wp_parse_url( $url ) { return parse_url( $url ); }
function rest_url( $path ) { return 'https://example.org/wp-json/' . ltrim( (string) $path, '/' ); }
function wp_json_encode( $value, $flags = 0 ) { return json_encode( $value, $flags ); }
function wp_get_current_user() { return (object) array( 'ID' => 101, 'user_login' => 'member' ); }
function is_wp_error( $value ): bool { return $value instanceof WP_Error; }
function rest_ensure_response( $value ) {
	return $value instanceof WP_Error || $value instanceof WP_REST_Response ? $value : new WP_REST_Response( $value );
}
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
function groups_is_user_member( int $user_id, int $group_id ): bool {
	unset( $user_id );
	return (bool) ( $GLOBALS['mcp_group_test_group_membership'][ $group_id ] ?? false );
}
function get_post_field( $field, $id ) { unset( $field, $id ); return 0; }
function get_post_type( $id ) { unset( $id ); return ''; }

final class MCP_Group_Test_Write_Service {
	public function validate_item_payload( array $data, int $item_id = 0 ) {
		unset( $data, $item_id );
		return true;
	}
	public function create_item( array $data, $internal_context = null, bool $allow_secret_links = true ) {
		unset( $internal_context, $allow_secret_links );
		$GLOBALS['mcp_group_test_writes'][] = $data;
		return 701;
	}
}

final class MCP_Group_Test_Read_Service {
	public function get_item( int $item_id ) {
		return array( 'id' => $item_id );
	}
}

function rest_do_request( $request ) {
	$GLOBALS['mcp_group_test_requests'][] = $request;
	if ( 'POST' !== $request->get_method() || '/free-library/v1/items' !== $request->get_route() ) {
		return new WP_REST_Response( array( 'unexpected_route' => $request->get_route() ), 500 );
	}
	$reflection = new ReflectionClass( Free_Library_REST_Items_Controller::class );
	$controller = $reflection->newInstanceWithoutConstructor();
	foreach ( array(
		'write_service' => new MCP_Group_Test_Write_Service(),
		'read_service'  => new MCP_Group_Test_Read_Service(),
	) as $property => $value ) {
		$reflection->getProperty( $property )->setValue( $controller, $value );
	}
	$permission = $controller->create_item_permissions_check( $request );
	if ( is_wp_error( $permission ) ) {
		return $permission;
	}
	return $controller->create_item( $request );
}

require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/class-free-library-mcp-server.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-items-controller.php';

function mcp_group_test_request( array $message ) {
	$request = new WP_REST_Request( 'POST', '/free-library/v1/mcp' );
	$request->set_header( 'Content-Type', 'application/json' );
	$request->set_header( 'MCP-Protocol-Version', '2025-11-25' );
	$request->set_body( json_encode( $message, JSON_THROW_ON_ERROR ) );
	return $request;
}

function mcp_group_test_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

$GLOBALS['wpdb'] = new MCP_Group_Test_DB();
$server          = new Free_Library_MCP_Server();
$response        = $server->handle_post(
	mcp_group_test_request(
		array(
			'jsonrpc' => '2.0',
			'id'      => 'group-hardening',
			'method'  => 'tools/call',
			'params'  => array(
				'name'      => 'library_create',
				'arguments' => array(
					'resource' => 'item',
					'data'     => array(
						'item_collections' => array( 17 ),
						'collections'      => array(),
					),
				),
			),
		)
	)
);
$result          = $response->get_data()['result'] ?? null;

mcp_group_test_assert(
	is_array( $result )
	&& true === ( $result['isError'] ?? null )
	&& 403 === ( $result['structuredContent']['status'] ?? 0 )
	&& 'rest_forbidden' === ( $result['structuredContent']['data']['code'] ?? '' )
	&& array( 'status' => 403 ) === ( $result['structuredContent']['data']['data'] ?? null ),
	'library_create with conflicting empty collections returns a tool error carrying the 403.'
);
mcp_group_test_assert(
	array() === $GLOBALS['mcp_group_test_writes']
	&& array() === $GLOBALS['wpdb']->inserts,
	'library_create with conflicting empty collections writes nothing.'
);

fwrite( STDOUT, "PASS: MCP group item hardening regressions.\n" );

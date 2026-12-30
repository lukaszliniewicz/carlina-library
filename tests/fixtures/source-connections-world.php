<?php
/**
 * The WordPress the connection tests of sources run in, with the classes of the routes and the command.
 *
 * A test defines CARLINA_LIBRARY_ALLOWED_HOSTS before it asks any server.
 *
 * @package FreeLibrary
 */

define( 'MONTH_IN_SECONDS', 2592000 );

$GLOBALS['transients'] = array();
$GLOBALS['actor']      = 7;
$GLOBALS['routes']     = array();
$GLOBALS['options']    = array();
function get_option( string $name, mixed $fallback = false ): mixed {
	return array_key_exists( $name, $GLOBALS['options'] ) ? $GLOBALS['options'][ $name ] : $fallback;
}
function update_option( string $name, mixed $value, mixed $autoload = null ): bool {
	$GLOBALS['options'][ $name ] = $value;
	return true;
}
function delete_option( string $name ): bool {
	unset( $GLOBALS['options'][ $name ] );
	return true;
}

function __( string $text, string $domain = '' ): string {
	return $text;
}
function set_transient( string $key, $value, int $ttl = 0 ): bool {
	$GLOBALS['transients'][ $key ] = $value;
	$then                          = $GLOBALS['on_keep'] ?? null;
	$GLOBALS['on_keep']            = null;
	if ( null !== $then ) {
		$then( $key );
	}
	return true;
}
function get_transient( string $key ) {
	return $GLOBALS['transients'][ $key ] ?? false;
}
function delete_transient( string $key ): bool {
	$held = isset( $GLOBALS['transients'][ $key ] );
	unset( $GLOBALS['transients'][ $key ] );
	return $held;
}
function get_temp_dir(): string {
	return sys_get_temp_dir();
}
function wp_json_encode( $value, int $flags = 0 ) {
	return json_encode( $value, $flags );
}
function get_current_user_id(): int {
	return $GLOBALS['actor'];
}
function get_userdata( int $user ): object|false {
	$names = array( 6 => 'Contributor', 7 => 'Administrator', 8 => 'Writer' );
	return isset( $names[ $user ] ) ? (object) array( 'ID' => $user, 'display_name' => $names[ $user ] ) : false;
}
function get_user_by( string $field, mixed $value ): object|false {
	$by = array(
		'id'    => array( 6 => 6, 7 => 7, 8 => 8 ),
		'login' => array( 'user6' => 6, 'user7' => 7, 'user8' => 8 ),
		'email' => array( 'user8@example.test' => 8 ),
	);
	$id = $by[ $field ][ $value ] ?? 0;
	return $id > 0 ? get_userdata( $id ) : false;
}
function is_user_logged_in(): bool {
	return true;
}
function user_can( int $user_id, string $capability ): bool {
	return 7 === $user_id || 8 === $user_id;
}
function current_user_can( string $capability ): bool {
	return user_can( get_current_user_id(), $capability );
}
function free_library_user_can_manage_sources( int $user_id = 0 ): bool {
	return true;
}
function register_rest_route( string $namespace, string $route, array $definitions ): void {
	$GLOBALS['routes'][ '/' . $namespace . $route ] = $definitions;
}

final class WP_REST_Server {
	const READABLE  = 'GET';
	const CREATABLE = 'POST';
	const DELETABLE = 'DELETE';
}
class WP_REST_Controller {}
final class WP_REST_Response {
	public function __construct( public mixed $data = null, public int $status = 200 ) {}
	public function header( string $name, string $value ): void {}
}
final class WP_REST_Request implements ArrayAccess {
	public function __construct( private array $params ) {}
	public function get_param( string $key ): mixed {
		return $this->params[ $key ] ?? null;
	}
	public function offsetExists( mixed $offset ): bool {
		return isset( $this->params[ $offset ] );
	}
	public function offsetGet( mixed $offset ): mixed {
		return $this->params[ $offset ] ?? null;
	}
	public function offsetSet( mixed $offset, mixed $value ): void {}
	public function offsetUnset( mixed $offset ): void {}
}
final class Free_Library_REST_API {
	public static function instance(): self {
		return new self();
	}
	public function get_namespace(): string {
		return 'free-library/v1';
	}
}
final class WP_CLI {
	public static array $lines  = array();
	public static array $errors = array();
	public static function line( string $message ): void {
		self::$lines[] = $message;
	}
	public static function error( string $message ): void {
		self::$errors[] = $message;
	}
}
final class Free_Library_Durable_Job_Runner_Trigger {
	public static function source_schema_ready(): bool {
		return true;
	}
}

require_once __DIR__ . '/source-service-fakes.php';
$includes = dirname( __DIR__, 2 ) . '/free-library/includes/';
require_once $includes . 'core/class-free-library-source-egress.php';
require_once $includes . 'core/class-free-library-source-secret-key.php';
require_once $includes . 'rest-api/class-free-library-rest-sources-controller.php';
require_once $includes . 'class-free-library-sources-cli.php';

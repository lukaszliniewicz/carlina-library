<?php
/**
 * The routes of private works: who may call them, what a login session means, and what they answer.
 *
 * @package FreeLibraryTests
 */

declare( strict_types=1 );

// phpcs:disable -- A test with doubles for WordPress and the service.
define( 'ABSPATH', __DIR__ . '/' );

final class WP_Error {
	public function __construct( public string $code = '', public string $message = '', public array $data = array() ) {}
}
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function __( $text ) { return $text; }

$GLOBALS['current']        = 0;
$GLOBALS['logged_in']      = false;
$GLOBALS['may_manage']     = false;
$GLOBALS['valid_cookie']   = 0;
$GLOBALS['app_password']   = null;
$GLOBALS['routes']         = array();
$GLOBALS['filters']        = array();
$GLOBALS['private_calls']  = array();
$GLOBALS['private_result'] = null;
function get_current_user_id() { return $GLOBALS['current']; }
function is_user_logged_in() { return $GLOBALS['logged_in']; }
function current_user_can( $capability ) { return 'manage_options' === $capability && $GLOBALS['may_manage']; }
function wp_validate_auth_cookie( $cookie, $scheme ) { return $GLOBALS['valid_cookie']; }
function rest_get_authenticated_app_password() { return $GLOBALS['app_password']; }
function register_rest_route( $namespace, $route, $handlers = array() ) {
	$GLOBALS['routes'][ $route ] = array(
		'namespace' => $namespace,
		'handlers'  => $handlers,
	);
}
function add_filter( $hook, $callback, $priority = 10, $accepted = 1 ) {
	$GLOBALS['filters'][] = array( $hook, $callback, $priority, $accepted );
	return true;
}

class WP_REST_Controller {}
final class WP_REST_Server {
	const READABLE  = 'GET';
	const CREATABLE = 'POST';
}
final class WP_REST_Response {
	private array $headers = array();
	public function __construct( private mixed $data = null, private int $status = 200 ) {}
	public function get_data() { return $this->data; }
	public function get_status(): int { return $this->status; }
	public function header( string $key, string $value ): void { $this->headers[ $key ] = $value; }
	public function get_headers(): array { return $this->headers; }
}
final class WP_REST_Request {
	public function __construct(
		private string $route = '',
		private array $params = array(),
		private mixed $json = null,
		private bool $has_json = false,
		private array $url_params = array()
	) {}
	public function get_route(): string { return $this->route; }
	public function get_param( string $key ) { return $this->params[ $key ] ?? null; }
	public function get_json_params() { return $this->has_json ? $this->json : null; }
	public function get_url_params(): array { return $this->url_params; }
}

final class Free_Library_REST_API {
	public static function instance() { return new self(); }
	public function get_namespace() { return 'free-library/v1'; }
}
final class Free_Library_Own_Works {
	public static function are_kept(): bool { return 'on' === $GLOBALS['kept']; }
}
final class Free_Library_Private_Works {
	public static function page( int $actor, array $query ) {
		$GLOBALS['private_calls'][] = array( 'page', $actor, $query );
		return $GLOBALS['private_result'];
	}
	public static function let_in( int $actor, int $work ) {
		$GLOBALS['private_calls'][] = array( 'let_in', $actor, $work );
		return $GLOBALS['private_result'];
	}
	public static function take_over( int $actor, int $to ) {
		$GLOBALS['private_calls'][] = array( 'take_over', $actor, $to );
		return $GLOBALS['private_result'];
	}
	public static function error( string $code ): WP_Error {
		$status = array(
			'off'       => 409,
			'forbidden' => 403,
			'invalid'   => 400,
			'unavailable' => 503,
		);
		return new WP_Error( 'private_works_' . $code, $code, array( 'status' => $status[ $code ] ?? 503 ) );
	}
}
// The words that the accounts class needs when its file is loaded.
final class Free_Library_Invitations {}
final class Free_Library_Invitation_Acceptance {}
final class Free_Library_Account_Reach {}

require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-accounts.php';
require_once dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-private-works-controller.php';

$count = 0;
$check = static function ( $what, $want, $got ) use ( &$count ) {
	++$count;
	if ( $want !== $got ) {
		fwrite( STDERR, "FAIL: {$what}\n  wanted " . json_encode( $want ) . "\n  got    " . json_encode( $got ) . "\n" );
		exit( 1 );
	}
};
$refusal = static function ( $answer ): string {
	return $answer instanceof WP_Error ? $answer->code . ' ' . ( $answer->data['status'] ?? 0 ) : 'allowed';
};

$GLOBALS['kept'] = 'off';
$controller      = new Free_Library_REST_Private_Works_Controller();
$controller->register_routes();
$check( 'the routes are there also where own books are off', array(
	'/private-works',
	'/private-works/(?P<id>[1-9][0-9]*)/access',
	'/private-works/owner',
), array_keys( $GLOBALS['routes'] ) );
$check( 'all three use the same permission', array(
	'manage_permissions_check',
	'manage_permissions_check',
	'manage_permissions_check',
), array_values( array_map( static fn( array $route ): string => $route['handlers'][0]['permission_callback'][1], $GLOBALS['routes'] ) ) );
$filter = $GLOBALS['filters'][0] ?? array();
$check( 'and ask for private, no-store answers', array( 'rest_post_dispatch', 'keep_private', 10, 3 ), array( $filter[0] ?? null, $filter[1][1] ?? null, $filter[2] ?? null, $filter[3] ?? null ) );

$permission = $GLOBALS['routes']['/private-works']['handlers'][0]['permission_callback'];
$GLOBALS['logged_in']      = false;
$GLOBALS['may_manage']     = false;
$GLOBALS['kept']           = 'on';
$GLOBALS['valid_cookie']   = 0;
$GLOBALS['app_password']   = null;
$check( 'nobody is not logged in', 'rest_not_logged_in 401', $refusal( call_user_func( $permission ) ) );
$GLOBALS['logged_in']  = true;
$GLOBALS['current']    = 2;
$GLOBALS['may_manage'] = false;
$check( 'a librarian is refused', 'private_works_forbidden 403', $refusal( call_user_func( $permission ) ) );
$GLOBALS['current']    = 1;
$GLOBALS['may_manage'] = true;
$GLOBALS['kept']       = 'off';
$GLOBALS['valid_cookie'] = 1;
$check( 'own books off is said', 'private_works_off 409', $refusal( call_user_func( $permission ) ) );
$GLOBALS['kept'] = 'on';
$GLOBALS['valid_cookie'] = 1;
$check( 'an administrator in a browser login may call', true, call_user_func( $permission ) );
$GLOBALS['app_password'] = 'app-password';
$check( 'an application password is refused', 'account_session 403', $refusal( call_user_func( $permission ) ) );
$GLOBALS['app_password'] = null;
$GLOBALS['valid_cookie'] = 0;
$check( 'also a forged cookie', 'account_session 403', $refusal( call_user_func( $permission ) ) );
$GLOBALS['valid_cookie'] = 1;

$GLOBALS['current']        = 1;
$GLOBALS['logged_in']      = true;
$GLOBALS['may_manage']     = true;
$GLOBALS['private_calls']  = array();
$GLOBALS['private_result'] = array( 'works' => array(), 'total' => 0, 'owners' => array(), 'without_owner' => array( 'works' => 0, 'collections' => 0 ) );
$list = $GLOBALS['routes']['/private-works']['handlers'][0]['callback'];
$answer = call_user_func( $list, new WP_REST_Request( '/free-library/v1/private-works', array( 'owner' => '3', 'search' => '  Ben  ', 'page' => '2', 'per_page' => '500' ) ) );
$check( 'the list answers the service result', array( 200, array( 'works' => array(), 'total' => 0, 'owners' => array(), 'without_owner' => array( 'works' => 0, 'collections' => 0 ) ) ), array( $answer->get_status(), $answer->get_data() ) );
$check( 'and hands the query over, bounded', array( array( 'page', 1, array( 'owner' => 3, 'search' => 'Ben', 'page' => 2, 'per_page' => 100 ) ) ), $GLOBALS['private_calls'] );
$GLOBALS['private_calls'] = array();
call_user_func( $list, new WP_REST_Request( '/free-library/v1/private-works', array( 'owner' => '0' ) ) );
call_user_func( $list, new WP_REST_Request( '/free-library/v1/private-works', array() ) );
$check( 'owner 0 is nobody, absent is all, defaults are fifty', array(
	array( 'owner' => 0, 'search' => '', 'page' => 1, 'per_page' => 50 ),
	array( 'owner' => null, 'search' => '', 'page' => 1, 'per_page' => 50 ),
), array( $GLOBALS['private_calls'][0][2], $GLOBALS['private_calls'][1][2] ) );
$check( 'a bad owner is refused before the service', array( 'private_works_invalid 400', array() ), array( $refusal( call_user_func( $list, new WP_REST_Request( '/free-library/v1/private-works', array( 'owner' => 'two' ) ) ) ), $GLOBALS['private_calls'][2] ?? array() ) );

$access = $GLOBALS['routes']['/private-works/(?P<id>[1-9][0-9]*)/access']['handlers'][0]['callback'];
$GLOBALS['private_calls']  = array();
$GLOBALS['private_result'] = array( 'id' => 5, 'open' => true );
$answer = call_user_func( $access, new WP_REST_Request( '/free-library/v1/private-works/5/access', array(), null, false, array( 'id' => '5' ) ) );
$check( 'letting in uses the address id', array( 200, true, array( array( 'let_in', 1, 5 ) ) ), array( $answer->get_status(), $answer->get_data()['open'], $GLOBALS['private_calls'] ) );

$take  = $GLOBALS['routes']['/private-works/owner']['handlers'][0]['callback'];
$GLOBALS['private_calls']  = array();
$GLOBALS['private_result'] = array( 'works' => 2, 'collections' => 1 );
$answer = call_user_func( $take, new WP_REST_Request( '/free-library/v1/private-works/owner', array(), array( 'to' => 3 ), true ) );
$check( 'taking over takes an integer account', array( 200, array( 'works' => 2, 'collections' => 1 ), array( array( 'take_over', 1, 3 ) ) ), array( $answer->get_status(), $answer->get_data(), $GLOBALS['private_calls'] ) );
$GLOBALS['private_calls'] = array();
foreach ( array( array(), array( 'to' => '3' ), array( 'to' => 3, 'more' => 1 ), array( 'to' => null ), 'three', null ) as $wrong ) {
	$check( 'a malformed takeover body is refused', 'private_works_invalid 400', $refusal( call_user_func( $take, new WP_REST_Request( '/free-library/v1/private-works/owner', array(), $wrong, true ) ) ) );
}
$check( 'and reaches no service', array(), $GLOBALS['private_calls'] );

$response = new WP_REST_Response( array( 'ok' => true ), 200 );
$controller->keep_private( $response, null, new WP_REST_Request( '/free-library/v1/private-works' ) );
$check( 'the answer stays out of caches', array( 'private, no-store', 'no-referrer' ), array( $response->get_headers()['Cache-Control'] ?? '', $response->get_headers()['Referrer-Policy'] ?? '' ) );
$other = new WP_REST_Response( array( 'ok' => true ), 200 );
$controller->keep_private( $other, null, new WP_REST_Request( '/free-library/v1/items' ) );
$check( 'other routes are untouched', array(), $other->get_headers() );

fwrite( STDOUT, "private works rest: {$count} checks passed\n" );

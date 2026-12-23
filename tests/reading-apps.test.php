<?php
/**
 * Passwords for reading apps (ADR-0192): store, sign-in, limits and the REST routes.
 *
 * @package FreeLibraryTests
 */

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );

$GLOBALS['options']    = array(
	'free_library_reading_apps_enabled' => true,
	'free_library_page_id'              => 7,
	'permalink_structure'               => '/%postname%/',
);
$GLOBALS['transients'] = array();
$GLOBALS['approved']   = array( 3 => true, 4 => true, 5 => false );
$GLOBALS['current']    = 3;
$GLOBALS['routes']     = array();
$GLOBALS['users']      = array(
	3 => (object) array( 'ID' => 3, 'user_login' => 'Reader', 'user_email' => 'reader@example.test' ),
	4 => (object) array( 'ID' => 4, 'user_login' => 'other', 'user_email' => 'other@example.test' ),
	5 => (object) array( 'ID' => 5, 'user_login' => 'former', 'user_email' => 'former@example.test' ),
);

class WP_Error {
	public function __construct( private $code, private $message = '', private $data = array() ) {}
	public function get_error_code() {
		return $this->code;
	}
	public function get_error_message() {
		return $this->message;
	}
	public function get_error_data() {
		return $this->data;
	}
}
class WP_REST_Controller {}
class WP_REST_Server {
	const READABLE  = 'GET';
	const CREATABLE = 'POST';
	const DELETABLE = 'DELETE';
}
class WP_REST_Response {
	public $headers = array();
	public function __construct( public $data = null, public $status = 200 ) {}
	public function header( $name, $value ) {
		$this->headers[ $name ] = $value;
	}
}
class Test_Request {
	public function __construct( private array $params ) {}
	public function get_param( $name ) {
		return $this->params[ $name ] ?? null;
	}
}

/** The connections table, in memory. */
final class Test_WPDB {
	public $insert_id  = 0;
	public $last_error = '';
	public $broken     = false;
	public $rows       = array();
	public $lookups    = 0;
	public $updates    = 0;

	public function prepare( $query, ...$args ) {
		return array( 'query' => $query, 'args' => $args );
	}
	public function insert( $table, $row ) {
		unset( $table );
		$this->insert_id                = 1 + ( $this->rows ? max( array_keys( $this->rows ) ) : 0 );
		$this->rows[ $this->insert_id ] = array( 'id' => (string) $this->insert_id ) + $row + array( 'last_used_at' => null, 'last_used_for' => null );
		return 1;
	}
	public function get_results( $prepared ) {
		$owner = $prepared['args'][1];
		return array_values( array_map( array( $this, 'visible' ), array_filter( $this->rows, static fn( $row ) => $row['user_id'] === $owner ) ) );
	}
	public function get_row( $prepared ) {
		if ( $this->broken ) {
			$this->last_error = 'the server has gone away';
			return null;
		}
		++$this->lookups;
		foreach ( $this->rows as $row ) {
			if ( $row['secret_hash'] === $prepared['args'][1] ) {
				return $this->visible( $row );
			}
		}
		return null;
	}
	public function delete( $table, $where ) {
		unset( $table );
		if ( ( $this->rows[ $where['id'] ]['user_id'] ?? null ) !== $where['user_id'] ) {
			return 0;
		}
		unset( $this->rows[ $where['id'] ] );
		return 1;
	}
	public function update( $table, $data, $where ) {
		unset( $table );
		if ( $this->broken ) {
			return false;
		}
		++$this->updates;
		$this->rows[ $where['id'] ] = array_merge( $this->rows[ $where['id'] ], $data );
		return 1;
	}
	private function visible( array $row ): array {
		unset( $row['secret_hash'] );
		return $row;
	}
}
final class Free_Library_Database {
	public static function instance() {
		return new self();
	}
	public function get_table_name( $name ) {
		return 'wp_free_library_' . $name;
	}
}
final class Free_Library_Membership_Adapter {
	public static function is_approved_principal( $user_id ) {
		return $GLOBALS['approved'][ $user_id ] ?? false;
	}
}

function __( $text ) {
	return $text;
}
function is_wp_error( $value ) {
	return $value instanceof WP_Error;
}
function get_option( $name, $fallback = false ) {
	return $GLOBALS['options'][ $name ] ?? $fallback;
}
function get_transient( $key ) {
	return $GLOBALS['transients'][ $key ] ?? false;
}
function set_transient( $key, $value ) {
	$GLOBALS['transients'][ $key ] = $value;
	return true;
}
function sanitize_text_field( $value ) {
	return trim( preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( $value ) ) );
}
function wp_unslash( $value ) {
	return stripslashes( $value );
}
function get_userdata( $id ) {
	return $GLOBALS['users'][ $id ] ?? false;
}
function get_current_user_id() {
	return $GLOBALS['current'];
}
function wp_get_current_user() {
	return $GLOBALS['users'][ $GLOBALS['current'] ];
}
function is_user_logged_in() {
	return $GLOBALS['current'] > 0;
}
function register_rest_route( $namespace, $route, $definitions ) {
	$GLOBALS['routes'][ $namespace . $route ] = $definitions;
}
function get_post( $id ) {
	return 7 === $id ? (object) array(
		'ID'          => 7,
		'post_name'   => 'catalogue',
		'post_parent' => 3,
		'post_status' => $GLOBALS['page_status'] ?? 'publish',
	) : null;
}
function home_url( $path ) {
	return 'https://library.example.test' . $path;
}
function wp_is_using_https() {
	return true;
}

$root = dirname( __DIR__ ) . '/free-library/includes/';
require_once $root . 'core/class-free-library-app-connection-store.php';
require_once $root . 'core/class-free-library-app-access.php';
require_once $root . 'core/class-free-library-router.php';
require_once $root . 'rest-api/class-free-library-rest-reading-apps-controller.php';

$assertions = 0;
function check( $condition, $message ) {
	++$GLOBALS['assertions'];
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}
function status_of( $value ) {
	return is_wp_error( $value ) ? $value->get_error_data()['status'] : 200;
}
/** Sign in as an app would, from a given address. */
function sign_in( $login, $password, $address = '192.0.2.1', $purpose = 'catalogue' ) {
	$_SERVER['REMOTE_ADDR'] = $address;
	return Free_Library_App_Access::authenticate( $login, Free_Library_App_Access::fingerprint( $password ), $purpose );
}

$wpdb = new Test_WPDB();

// The password and what is kept of it.
$alphabet = Free_Library_App_Connection_Store::ALPHABET;
check( 32 === strlen( $alphabet ) && 32 === count( array_unique( str_split( $alphabet ) ) ), 'the password alphabet has 32 distinct characters' );
check( 0 === preg_match( '/[^a-z2-9]|[lo]/', $alphabet ), 'the alphabet leaves out l, o, 0 and 1' );
$made     = Free_Library_App_Connection_Store::create( 3, "  <b>Kitchen</b> e-reader \n" );
$password = $made['password'];
check( 16 === strlen( $password ) && 16 === strspn( $password, $alphabet ), 'a password has 16 characters of the alphabet' );
check( 'Kitchen e-reader' === $made['app']['name'], 'a name is trimmed plain text' );
check( hash( 'sha256', md5( $password ) ) === $wpdb->rows[1]['secret_hash'], 'the SHA-256 of the MD5 of the password is stored' );
check( ! str_contains( json_encode( $wpdb->rows ), $password ) && ! isset( $made['app']['secret_hash'] ), 'neither the password nor the hash leaves the store with the row' );
check( 400 === status_of( Free_Library_App_Connection_Store::create( 3, '   ' ) ), 'an empty name is refused' );
check( 400 === status_of( Free_Library_App_Connection_Store::create( 3, str_repeat( 'é', 81 ) ) ), 'a name over 80 characters is refused' );
check( md5( 'abcdefgh' ) === Free_Library_App_Access::fingerprint( 'ABCD-efgh ' ), 'spaces, hyphens and case do not change a fingerprint' );

// Signing in.
$wpdb->broken = true;
Free_Library_App_Connection_Store::touch( $wpdb->rows[1], 'catalogue' );
$wpdb->broken = false;
check( array() === $GLOBALS['transients'], 'a last use that could not be written is tried again next time' );
check( 3 === sign_in( 'reader', $password ), 'the login name works without regard to case' );
check( 3 === sign_in( 'READER@example.test', strtoupper( chunk_split( $password, 4, ' ' ) ) ), 'the e-mail address works too' );
check( 1 === $wpdb->updates && 'catalogue' === $wpdb->rows[1]['last_used_for'] && null !== $wpdb->rows[1]['last_used_at'], 'last use is written once in ten minutes' );
sign_in( 'reader', $password, '192.0.2.1', 'position' );
sign_in( 'reader', $password, '192.0.2.1', 'position' );
sign_in( 'reader', $password );
check( 2 === $wpdb->updates && 'position' === $wpdb->rows[1]['last_used_for'], 'each purpose is written once in ten minutes' );

$wrong_password = sign_in( 'reader', 'not-the-password' );
$wrong_name     = sign_in( 'other', $password );
$unknown        = sign_in( 'nobody', 'not-the-password' );
check( 401 === status_of( $wrong_password ), 'a wrong password is refused' );
check( $wrong_password == $wrong_name && $wrong_password == $unknown, 'a wrong password, user name and account give the same answer' );

$former = Free_Library_App_Connection_Store::create( 5, 'Old phone' );
check( 403 === status_of( sign_in( 'former', $former['password'] ) ), 'somebody no longer approved is refused' );

$GLOBALS['options']['free_library_reading_apps_enabled'] = false;
check( 401 === status_of( sign_in( 'reader', $password ) ), 'no password works while reading apps are off' );
$GLOBALS['options']['free_library_reading_apps_enabled'] = true;

// Limits.
$GLOBALS['transients'] = array();
for ( $i = 0; $i < 9; $i++ ) {
	sign_in( 'reader', 'wrong' );
}
check( 3 === sign_in( 'reader', $password ), 'a right password still works after nine wrong ones' );
check( 401 === status_of( sign_in( 'Reader', 'wrong' ) ), 'the tenth wrong password is still answered as wrong' );
$lookups = $wpdb->lookups;
$limited = sign_in( 'reader', $password );
check( 429 === status_of( $limited ) && $limited->get_error_data()['retry_after'] > 0 && $limited->get_error_data()['retry_after'] <= 600, 'the name is then limited, right password or not' );
check( $lookups === $wpdb->lookups, 'a limited request is refused before any lookup' );
check( 3 === sign_in( 'reader', $password, '192.0.2.2' ), 'the name is not locked for another address' );
check( 3 === sign_in( 'reader@example.test', $password ), 'another name from the same address has its own count' );
check( 429 === status_of( sign_in( 'reader', 'wrong' ) ), 'a right password did not reset the other count' );
for ( $i = 0; $i < 50; $i++ ) {
	sign_in( 'guess' . $i, 'wrong' );
}
check( 429 === status_of( sign_in( 'reader@example.test', $password ) ), 'sixty wrong passwords limit the whole address' );
check( 3 === sign_in( 'reader', $password, '192.0.2.3' ), 'another address is not limited' );
$_SERVER['HTTP_X_FORWARDED_FOR'] = '192.0.2.99';
check( 429 === status_of( sign_in( 'reader', $password ) ), 'a forwarded address changes nothing' );
foreach ( array_keys( $GLOBALS['transients'] ) as $key ) {
	check( 1 === preg_match( '/\Afree_library_app_(fail_[0-9a-f]{64}|used_\d+_[a-z]+)\z/', $key ), 'transient names hold no address or user name' );
}
$GLOBALS['transients'] = array();
$wpdb->broken          = true;
for ( $try = 0; $try < 12; $try++ ) {
	check( 500 === status_of( sign_in( 'reader@example.test', $password ) ), 'a failed database read is not a wrong password' );
}
$wpdb->broken = false;
check( 200 === status_of( sign_in( 'reader@example.test', $password ) ), 'and it counts towards no limit' );
$GLOBALS['transients'] = array();

// The Basic header, wherever the server puts it.
$_SERVER = array();
check( null === Free_Library_App_Access::basic_credentials(), 'no header, no credentials' );
$expected                                = array( 'login' => 'a@b.test', 'password' => 'pa:ss' );
$_SERVER['REDIRECT_HTTP_AUTHORIZATION'] = 'Basic ' . base64_encode( 'a@b.test:pa:ss' );
check( $expected === Free_Library_App_Access::basic_credentials(), 'the redirected header is read' );
$_SERVER = array( 'HTTP_AUTHORIZATION' => 'basic ' . base64_encode( 'a@b.test:pa:ss' ) );
check( $expected === Free_Library_App_Access::basic_credentials(), 'the Authorization header is read' );
$_SERVER = array( 'PHP_AUTH_USER' => 'a@b.test', 'PHP_AUTH_PW' => 'pa:ss' );
check( $expected === Free_Library_App_Access::basic_credentials(), 'what PHP parsed is read' );
$_SERVER = array( 'HTTP_AUTHORIZATION' => 'Bearer abc' );
check( null === Free_Library_App_Access::basic_credentials(), 'other schemes are ignored' );

// REST.
$controller = new Free_Library_REST_Reading_Apps_Controller();
$controller->register_routes();
check( array( 'free-library/v1/reading-apps', 'free-library/v1/reading-apps/(?P<id>[\d]+)' ) === array_keys( $GLOBALS['routes'] ), 'the two routes are registered' );
check( true === $controller->permissions_check(), 'an approved member may use the routes' );
$GLOBALS['current'] = 0;
check( 401 === status_of( $controller->permissions_check() ), 'a visitor may not' );
$GLOBALS['current'] = 5;
check( 403 === status_of( $controller->permissions_check() ), 'nor somebody not approved' );
$GLOBALS['current']                                      = 3;
$GLOBALS['options']['free_library_reading_apps_enabled'] = false;
$off = $controller->permissions_check();
check( 404 === status_of( $off ) && 'reading_apps_off' === $off->get_error_code(), 'the routes are absent while reading apps are off' );
$GLOBALS['options']['free_library_reading_apps_enabled'] = true;

$list = $controller->get_apps();
check( array( 'apps', 'user_name', 'limit', 'addresses', 'encrypted', 'available' ) === array_keys( $list->data ), 'the list has its fixed shape' );
check( array( 'id', 'name', 'created_at', 'last_used_at', 'last_used_for' ) === array_keys( $list->data['apps'][0] ) && 1 === count( $list->data['apps'] ), 'a person sees their own apps, without any secret' );
check( 1 === preg_match( '/\A\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ\z/', $list->data['apps'][0]['created_at'] ), 'times are ISO 8601 in UTC' );
check( 'Reader' === $list->data['user_name'] && 20 === $list->data['limit'] && $list->data['available'] && $list->data['encrypted'], 'the list says what to type' );
check( array( 'catalogue' => 'https://library.example.test/catalogue/opds/', 'public' => 'https://library.example.test/catalogue/opds/public/', 'position' => 'https://library.example.test/catalogue/sync/' ) === $list->data['addresses'], 'the addresses use the catalogue page\'s slug, as the rewrite rules do' );
$GLOBALS['wp_rewrite'] = (object) array( 'root' => 'index.php/' );
check( 'https://library.example.test/index.php/catalogue/opds/' === Free_Library_Router::opds_url(), 'a site without URL rewriting keeps index.php in the address' );
unset( $GLOBALS['wp_rewrite'] );
$GLOBALS['page_status'] = 'draft';
check( null === Free_Library_Router::opds_url(), 'an unpublished catalogue page has no feed' );
unset( $GLOBALS['page_status'] );
$GLOBALS['options']['free_library_catalogue_visibility'] = 'members_only';
check( null === $controller->get_apps()->data['addresses']['public'], 'a members-only catalogue has no public address' );
foreach ( array( 'permalink_structure' => '', 'free_library_page_id' => 0 ) as $name => $value ) {
	$kept                        = $GLOBALS['options'][ $name ];
	$GLOBALS['options'][ $name ] = $value;
	$unavailable                 = $controller->get_apps()->data;
	check( false === $unavailable['available'] && array( 'catalogue' => null, 'public' => null, 'position' => null ) === $unavailable['addresses'], "no addresses without {$name}" );
	$GLOBALS['options'][ $name ] = $kept;
}

$created = $controller->create_app( new Test_Request( array( 'name' => 'Tablet' ) ) );
check( 201 === $created->status && 16 === strlen( $created->data['password'] ) && 'Tablet' === $created->data['app']['name'], 'adding an app gives the password once' );
check( str_contains( $created->headers['Cache-Control'], 'no-store' ), 'the answer with the password is never cached' );
check( ! str_contains( json_encode( $controller->get_apps()->data ), $created->data['password'] ), 'the password is in no later answer' );
for ( $i = 0; $i < 18; $i++ ) {
	Free_Library_App_Connection_Store::create( 3, 'App ' . $i );
}
check( 409 === status_of( $controller->create_app( new Test_Request( array( 'name' => 'One more' ) ) ) ), 'twenty apps are the limit' );

$GLOBALS['current'] = 4;
check( 404 === status_of( $controller->delete_app( new Test_Request( array( 'id' => '1' ) ) ) ) && isset( $wpdb->rows[1] ), "nobody else's password can be withdrawn" );
$GLOBALS['current'] = 3;
check( array( 'deleted' => true ) === $controller->delete_app( new Test_Request( array( 'id' => '1' ) ) )->data, 'the owner can withdraw it' );
check( 401 === status_of( sign_in( 'reader', $password ) ), 'and it stops working at once' );

// The screens learn whether to offer the feature.
check( 1 === preg_match( "/'reading_apps'\\s*=> Free_Library_App_Access::enabled\\(\\),/", file_get_contents( $root . 'class-free-library-frontend-assets.php' ) ), 'the front end is told whether reading apps are on' );

echo "Reading apps tests passed ({$assertions} assertions).\n";

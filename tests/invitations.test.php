<?php
/**
 * Contract coverage for invitations: who may do what with which one, the roles
 * they can give, and that nothing exists where a host takes members in.
 *
 * The service runs on a SQLite database double. Accepting one, the routes, the
 * page and the mail are covered on WordPress and MariaDB by the invitations
 * rehearsal.
 *
 * @package FreeLibraryTests
 */

$invite_abspath = sys_get_temp_dir() . '/free-library-invitations-test-' . getmypid() . '/';
if ( ! is_dir( $invite_abspath . 'wp-admin/includes' ) ) {
	mkdir( $invite_abspath . 'wp-admin/includes', 0700, true );
}
if ( ! is_file( $invite_abspath . 'wp-admin/includes/user.php' ) ) {
	file_put_contents( $invite_abspath . 'wp-admin/includes/user.php', "<?php\n" );
}
define( 'ABSPATH', $invite_abspath );
define( 'DAY_IN_SECONDS', 86400 );

/** Who is who in this world. */
final class Invite_World {
	const ADMIN  = 1;
	const EDITOR = 2;
	const FORMER = 3;

	/** @var array<string,list<string>> Capabilities by role. */
	public static array $roles = array(
		'administrator' => array( 'manage_options', 'create_users', 'promote_users', 'edit_users' ),
		'editor'        => array( 'edit_others_posts' ),
		'contributor'   => array( 'edit_posts' ),
		'subscriber'    => array( 'read' ),
		'author'        => array( 'publish_posts' ),
	);
	/** @var list<int> */
	public static array $administrators = array( self::ADMIN );
	/** @var array<int,array<string,mixed>> */
	public static array $users = array();
	public static int $current = 0;
	public static int $cannot_edit_user = 0;
	public static bool $named = false;
	/** @var array<string,mixed> */
	public static array $options = array(
		'free_library_invitations_enabled' => true,
		// Changing accounts has a rehearsal of its own, on WordPress.
		'free_library_accounts_here'       => 'off',
		'blogname'                         => 'Site',
	);
	public static bool $multisite  = false;
	public static string $adapter  = 'none';
	public static bool $mail_works = true;
	/** @var list<array<int,string>> */
	public static array $mails = array();
	/** @var list<string> */
	public static array $routes = array();
	/** @var list<array<string,mixed>> */
	public static array $route_definitions = array();
	/** @var list<array<int,mixed>> */
	public static array $filters = array();
	/** @var list<array<string,mixed>> */
	public static array $queries = array();
	/** @var array<int,array<string,list<string>>> */
	public static array $meta_cache = array();
	public static bool $meta_fail = false;
	/** @var list<array{0:int,1:string}> */
	public static array $cache_deletes = array();
	/** @var list<int> */
	public static array $cleaned = array();
	/** @var list<int> */
	public static array $deleted_users = array();
	public static int $last_inserted_user = 0;
}

Invite_World::$users[ Invite_World::ADMIN ] = array(
	'ID'           => Invite_World::ADMIN,
	'display_name' => 'Ada Admin',
	'user_login'   => 'admin',
	'user_email'   => 'admin@example.invalid',
	'roles'        => array( 'administrator' ),
);

function invite_assert( $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

function invite_same( $expected, $actual, string $message ): void {
	invite_assert( $expected === $actual, $message . ' (expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ')' );
}

function invite_code( $result, string $code, string $message ): void {
	invite_assert( $result instanceof WP_Error && 'invitation_' . $code === $result->code, $message . ' (' . ( $result instanceof WP_Error ? $result->code : var_export( $result, true ) ) . ')' );
}

final class WP_Error {
	public function __construct( public string $code = '', public string $message = '', public array $data = array() ) {}
}
class WP_REST_Controller {}
final class WP_REST_Server {
	const READABLE  = 'GET';
	const CREATABLE = 'POST';
	const EDITABLE  = 'POST, PUT, PATCH';
	const DELETABLE = 'DELETE';
}
final class WP_REST_Response {
	private array $headers = array();
	public function __construct( private mixed $data = null, private int $status = 200 ) {}
	public function get_data() {
		return $this->data;
	}
	public function get_status(): int {
		return $this->status;
	}
	public function header( string $key, string $value ): void {
		$this->headers[ $key ] = $value;
	}
	public function get_headers(): array {
		return $this->headers;
	}
}
final class WP_REST_Request implements ArrayAccess {
	/**
	 * Describe one request.
	 *
	 * @param string $route       Route.
	 * @param array  $params      Query parameters.
	 * @param mixed  $json        JSON body.
	 * @param bool   $has_json    Whether a JSON body was sent.
	 * @param array  $body        Form body.
	 * @param array  $headers     Headers.
	 * @param array  $url_params  URL parameters.
	 */
	public function __construct(
		private string $route = '',
		private array $params = array(),
		private mixed $json = null,
		private bool $has_json = false,
		private array $body = array(),
		private array $headers = array(),
		private array $url_params = array()
	) {}
	public function get_route(): string {
		return $this->route;
	}
	public function get_param( string $key ) {
		return $this->params[ $key ] ?? null;
	}
	public function get_json_params() {
		return $this->has_json ? $this->json : null;
	}
	public function get_body_params(): array {
		return $this->body;
	}
	public function get_header( string $key ): ?string {
		return $this->headers[ $key ] ?? null;
	}
	public function offsetExists( mixed $offset ): bool {
		return isset( $this->url_params[ $offset ] );
	}
	/** As WordPress does it: what a query says goes before the address. */
	public function offsetGet( mixed $offset ): mixed {
		return $this->params[ $offset ] ?? $this->url_params[ $offset ] ?? null;
	}
	public function get_url_params(): array {
		return $this->url_params;
	}
	public function offsetSet( mixed $offset, mixed $value ): void {
		$this->url_params[ $offset ] = $value;
	}
	public function offsetUnset( mixed $offset ): void {
		unset( $this->url_params[ $offset ] );
	}
}
function is_wp_error( $value ): bool {
	return $value instanceof WP_Error;
}
function __( string $text ): string {
	return $text;
}
function _x( string $text, string $context ): string {
	unset( $context );
	return $text;
}
function sanitize_text_field( string $text ): string {
	return trim( strip_tags( $text ) );
}
function is_email( string $email ) {
	return false !== filter_var( $email, FILTER_VALIDATE_EMAIL );
}
function is_multisite(): bool {
	return Invite_World::$multisite;
}
function get_option( string $name, $fallback = false ) {
	return Invite_World::$options[ $name ] ?? $fallback;
}
function get_current_user_id(): int {
	return Invite_World::$current;
}
function is_user_logged_in(): bool {
	return Invite_World::$current > 0;
}
function user_can( int $user, string $capability, ...$arguments ): bool {
	if ( 'edit_user' === $capability ) {
		$id = (int) ( $arguments[0] ?? 0 );
		return Invite_World::$cannot_edit_user !== $id && user_can( $user, 'edit_users' ) && $id > 0;
	}
	$data = Invite_World::$users[ $user ] ?? null;
	if ( null === $data ) {
		return in_array( $user, Invite_World::$administrators, true ) && in_array( $capability, Invite_World::$roles['administrator'], true );
	}
	foreach ( (array) ( $data['roles'] ?? array() ) as $role ) {
		if ( in_array( $capability, Invite_World::$roles[ $role ] ?? array(), true ) ) {
			return true;
		}
	}
	return false;
}
function current_user_can( string $capability, ...$arguments ): bool {
	return user_can( Invite_World::$current, $capability, ...$arguments );
}
function get_userdata( int $user ) {
	$data = Invite_World::$users[ $user ] ?? null;
	return null === $data ? false : (object) $data;
}
function wp_roles(): object {
	return (object) array(
		'role_names' => array(
			'administrator' => 'Administrator',
			'editor'        => 'WordPress Editor',
			'contributor'   => 'WordPress Contributor',
			'subscriber'    => 'WordPress Subscriber',
			'author'        => 'Author',
		),
	);
}
function translate_user_role( string $name ): string {
	return 'Translated ' . $name;
}
function wp_json_encode( $value ): string {
	return (string) json_encode( $value );
}
function get_role( string $role ) {
	if ( ! isset( Invite_World::$roles[ $role ] ) ) {
		return null;
	}
	return new class( Invite_World::$roles[ $role ] ) {
		public function __construct( private array $capabilities ) {}
		public function has_cap( string $capability ): bool {
			return in_array( $capability, $this->capabilities, true );
		}
	};
}
function add_filter( string $hook, $callback, int $priority = 10, int $accepted = 1 ): bool {
	Invite_World::$filters[] = array( $hook, $callback, $priority, $accepted );
	return true;
}
function add_action( string $hook, $callback = null, int $priority = 10, int $accepted = 1 ): bool {
	unset( $hook, $callback, $priority, $accepted );
	return true;
}
function remove_action( string $hook, $callback = null, int $priority = 10 ): bool {
	unset( $hook, $callback, $priority );
	return true;
}
function register_rest_route( string $namespace, string $route, array $handlers = array() ): void {
	Invite_World::$routes[]             = $route;
	Invite_World::$route_definitions[] = array(
		'namespace' => $namespace,
		'route'     => $route,
		'handlers'  => $handlers,
	);
}
function switch_to_locale(): bool {
	return false;
}
function get_locale(): string {
	return 'en_GB';
}
function wp_specialchars_decode( string $text ): string {
	return $text;
}
function wp_date( string $format, int $time ): string {
	return gmdate( 'j F Y', $time );
}
function wp_mail( string $to, string $subject, string $body ): bool {
	Invite_World::$mails[] = array( $to, $subject, $body );
	return Invite_World::$mail_works;
}
function wp_validate_auth_cookie(): bool {
	return false;
}
function wp_set_auth_cookie( int $user ): void {
	unset( $user );
}
function home_url( string $path = '' ): string {
	return 'https://example.invalid' . $path;
}
function maybe_unserialize( $value ) {
	if ( is_string( $value ) ) {
		$unserialized = @unserialize( $value ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- A test double for WordPress metadata.
		if ( false !== $unserialized || 'b:0;' === $value ) {
			return $unserialized;
		}
	}
	return $value;
}
function clean_user_cache( int $user ): void {
	Invite_World::$cleaned[] = $user;
	unset( Invite_World::$users[ $user ] );
}
function wp_cache_delete( int $key, string $group ): bool {
	Invite_World::$cache_deletes[] = array( $key, $group );
	if ( 'user_meta' === $group ) {
		unset( Invite_World::$meta_cache[ $key ] );
	}
	return true;
}
function invite_load_meta( int $user ): void {
	if ( isset( Invite_World::$meta_cache[ $user ] ) ) {
		return;
	}
	global $wpdb;
	$loaded                 = array();
	$raw                    = $wpdb->db->query( "SELECT meta_key, meta_value FROM wp_usermeta WHERE user_id = {$user} ORDER BY umeta_id" );
	for ( $row = $raw->fetchArray( SQLITE3_ASSOC ); false !== $row; $row = $raw->fetchArray( SQLITE3_ASSOC ) ) {
		$loaded[ $row['meta_key'] ][] = (string) $row['meta_value'];
	}
	Invite_World::$meta_cache[ $user ] = $loaded;
}
function get_user_meta( int $user, string $key, bool $single = false ) {
	invite_load_meta( $user );
	$values = array_map( 'maybe_unserialize', Invite_World::$meta_cache[ $user ][ $key ] ?? array() );
	return $single ? ( $values[0] ?? '' ) : $values;
}
function update_user_meta( int $user, string $key, $value ) {
	global $wpdb;
	if ( Invite_World::$meta_fail ) {
		return false;
	}
	invite_load_meta( $user );
	$raw = is_array( $value ) || is_object( $value ) ? serialize( $value ) : (string) $value; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- A test double for WordPress metadata.
	$db  = $wpdb->db;
	$db->exec( "DELETE FROM wp_usermeta WHERE user_id = {$user} AND meta_key = '" . SQLite3::escapeString( $key ) . "'" );
	$db->exec( "INSERT INTO wp_usermeta (user_id, meta_key, meta_value) VALUES ({$user}, '" . SQLite3::escapeString( $key ) . "', '" . SQLite3::escapeString( $raw ) . "')" );
	Invite_World::$meta_cache[ $user ][ $key ] = array( $raw );
	return true;
}
function delete_user_meta( int $user, string $key ): bool {
	global $wpdb;
	invite_load_meta( $user );
	$wpdb->db->exec( "DELETE FROM wp_usermeta WHERE user_id = {$user} AND meta_key = '" . SQLite3::escapeString( $key ) . "'" );
	unset( Invite_World::$meta_cache[ $user ][ $key ] );
	return true;
}
function wp_slash( $value ) {
	return $value;
}
function username_exists( string $login ) {
	global $wpdb;
	return $wpdb->get_var( $wpdb->prepare( 'SELECT ID FROM %i WHERE user_login = %s', $wpdb->users, $login ) );
}
function email_exists( string $email ) {
	global $wpdb;
	return $wpdb->get_var( $wpdb->prepare( 'SELECT ID FROM %i WHERE user_email = %s', $wpdb->users, $email ) );
}
function wp_insert_user( array $data ) {
	global $wpdb;
	if ( username_exists( (string) $data['user_login'] ) ) {
		return new WP_Error( 'existing_user_login', 'taken' );
	}
	if ( email_exists( (string) $data['user_email'] ) ) {
		return new WP_Error( 'existing_user_email', 'taken' );
	}
	$db = $wpdb->db;
	$db->exec(
		"INSERT INTO wp_users (user_login, user_email, display_name, user_pass) VALUES ('" . SQLite3::escapeString( (string) $data['user_login'] ) . "', '" . SQLite3::escapeString( (string) $data['user_email'] ) . "', '" . SQLite3::escapeString( (string) ( $data['display_name'] ?? $data['user_login'] ) ) . "', 'x')"
	);
	$id = (int) $db->lastInsertRowID();
	$db->exec( "INSERT INTO wp_usermeta (user_id, meta_key, meta_value) VALUES ({$id}, '" . SQLite3::escapeString( $wpdb->get_blog_prefix() . 'capabilities' ) . "', '" . SQLite3::escapeString( serialize( array( (string) $data['role'] => true ) ) ) . "')" ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- A test double for WordPress capabilities.
	Invite_World::$users[ $id ] = array(
		'ID'           => $id,
		'display_name' => (string) ( $data['display_name'] ?? $data['user_login'] ),
		'user_login'   => (string) $data['user_login'],
		'user_email'   => (string) $data['user_email'],
		'roles'        => array( (string) $data['role'] ),
	);
	Invite_World::$last_inserted_user = $id;
	$wpdb->insert_id                  = $id;
	return $id;
}
function wp_delete_user( int $user ): bool {
	global $wpdb;
	Invite_World::$deleted_users[] = $user;
	$wpdb->db->exec( "DELETE FROM wp_usermeta WHERE user_id = {$user}" );
	$wpdb->db->exec( "DELETE FROM wp_users WHERE ID = {$user}" );
	unset( Invite_World::$users[ $user ], Invite_World::$meta_cache[ $user ] );
	return true;
}

final class Free_Library_Frontend_Assets {
	public static function host_adapter(): string {
		return Invite_World::$adapter;
	}
}
final class Free_Library_Public_Presentation {
	/** @return array{catalogue_name:string,catalogue_summary:string}|null */
	public static function public_projection(): ?array {
		return Invite_World::$named ? array( 'catalogue_name' => 'Ada & Co', 'catalogue_summary' => 'Books' ) : null;
	}
}
final class Free_Library_Router {
	public static function invited_url(): ?string {
		return 'https://example.invalid/library/invited';
	}
}
function trailingslashit( string $url ): string {
	return rtrim( $url, '/' ) . '/';
}
final class Free_Library_REST_API {
	public static function instance(): self {
		return new self();
	}
	public function get_namespace(): string {
		return 'free-library/v1';
	}
}
final class Free_Library_Database {
	public static function instance(): self {
		return new self();
	}
	public function get_table_name( string $key ): string {
		return 'wp_free_library_' . $key;
	}
}

/** A wpdb double backed by SQLite. */
final class Invite_Fake_WPDB {
	public string $last_error = '';
	public int $insert_id     = 0;
	public string $prefix     = 'wp_';
	public string $users      = 'wp_users';
	public string $usermeta   = 'wp_usermeta';
	public SQLite3 $db;
	/** Part of the statements that fail now. */
	public string $down = '';

	private function fails( string $sql ): bool {
		$fails            = '' !== $this->down && str_contains( $sql, $this->down );
		$this->last_error = $fails ? 'down' : '';
		return $fails;
	}

	public function __construct() {
		$this->db = new SQLite3( ':memory:' );
		$this->db->enableExceptions( true );
		$this->db->exec(
			"CREATE TABLE wp_free_library_invitations (id INTEGER PRIMARY KEY AUTOINCREMENT, token_hash TEXT UNIQUE, name TEXT, email TEXT, role TEXT, reach TEXT DEFAULT NULL, created_by INTEGER, created_at TEXT, expires_at TEXT, used_at TEXT, used_by INTEGER, ended_at TEXT, ended_by INTEGER, mail TEXT DEFAULT 'none', tries INTEGER DEFAULT 0);
			CREATE TABLE wp_users (ID INTEGER PRIMARY KEY AUTOINCREMENT, user_login TEXT UNIQUE, user_email TEXT UNIQUE, display_name TEXT, user_pass TEXT);
			CREATE TABLE wp_usermeta (umeta_id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, meta_key TEXT, meta_value TEXT);
			CREATE TABLE wp_free_library_collections (id INTEGER PRIMARY KEY, title TEXT, parent_id INTEGER DEFAULT 0);
			CREATE TABLE wp_free_library_terms (term_id INTEGER PRIMARY KEY, name TEXT, taxonomy TEXT DEFAULT 'content_category', parent INTEGER DEFAULT 0);
			INSERT INTO wp_users (ID, user_login, user_email, display_name, user_pass) VALUES (1, 'admin', 'admin@example.invalid', 'Ada Admin', 'x');"
		);
	}
	public function get_blog_prefix( ?int $blog_id = null ): string {
		unset( $blog_id );
		return $this->prefix;
	}
	public function prepare( string $sql, ...$values ): string {
		if ( 1 === count( $values ) && is_array( $values[0] ) ) {
			$values = $values[0];
		}
		return preg_replace_callback(
			'/%[ids]/',
			static function ( array $place ) use ( &$values ): string {
				$value = array_shift( $values );
				if ( '%d' === $place[0] ) {
					return (string) (int) $value;
				}
				if ( '%i' === $place[0] ) {
					return (string) $value;
				}
				if ( null === $value ) {
					return 'NULL';
				}
				return "'" . SQLite3::escapeString( (string) $value ) . "'";
			},
			$sql
		);
	}
	public function get_results( string $sql ): array {
		if ( str_contains( $sql, 'GET_LOCK(' ) ) {
			$this->last_error = '';
			return array( (object) array( 'locked' => '1' ) );
		}
		if ( str_contains( $sql, 'RELEASE_LOCK(' ) ) {
			$this->last_error = '';
			return array( (object) array( 'released' => '1' ) );
		}
		if ( $this->fails( $sql ) ) {
			return array();
		}
		$result = $this->db->query( $sql );
		$rows   = array();
		for ( $row = $result->fetchArray( SQLITE3_ASSOC ); false !== $row; $row = $result->fetchArray( SQLITE3_ASSOC ) ) {
			$rows[] = (object) $row;
		}
		return $rows;
	}
	public function get_row( string $sql ): ?object {
		return $this->get_results( str_replace( ' FOR UPDATE', '', $sql ) )[0] ?? null;
	}
	public function get_var( string $sql ) {
		$row = $this->get_row( $sql );
		return null === $row ? null : array_values( (array) $row )[0];
	}
	public function query( string $sql ): int|false {
		if ( $this->fails( $sql ) ) {
			return false;
		}
		$this->db->exec( str_replace( 'START TRANSACTION', 'BEGIN TRANSACTION', $sql ) );
		return $this->db->changes();
	}
	public function insert( string $table, array $row ): int {
		$places = implode( ', ', array_fill( 0, count( $row ), '%s' ) );
		$this->query( $this->prepare( "INSERT INTO {$table} (" . implode( ', ', array_keys( $row ) ) . ") VALUES ({$places})", ...array_values( $row ) ) );
		$this->insert_id = $this->db->lastInsertRowID();
		return 1;
	}
	public function update( string $table, array $row, array $where ): int|false {
		return $this->query( $this->prepare( 'UPDATE ' . $table . ' SET ' . array_key_first( $row ) . ' = %s WHERE id = %d', reset( $row ), $where['id'] ) );
	}
	public function suppress_errors( bool $quiet = true ): bool {
		return ! $quiet;
	}
}

/** A WP_User_Query double over the accounts of the fixture. */
final class WP_User_Query {
	private array $rows = array();
	private int $total   = 0;

	public function __construct( array $args ) {
		Invite_World::$queries[] = $args;
		$users                   = array_values( Invite_World::$users );
		$search                  = (string) ( $args['search'] ?? '' );
		if ( '' !== $search ) {
			$needle  = trim( $search, '*' );
			$columns = (array) ( $args['search_columns'] ?? array( 'user_login', 'display_name', 'user_email' ) );
			$users   = array_values(
				array_filter(
					$users,
					static function ( array $user ) use ( $needle, $columns ): bool {
						foreach ( $columns as $column ) {
							if ( false !== stripos( (string) ( $user[ $column ] ?? '' ), $needle ) ) {
								return true;
							}
						}
						return false;
					}
				)
			);
		}
		usort(
			$users,
			static function ( array $left, array $right ): int {
				return strcasecmp( (string) $left['display_name'], (string) $right['display_name'] ) ?: $left['ID'] <=> $right['ID'];
			}
		);
		$this->total = count( $users );
		$number      = (int) ( $args['number'] ?? 50 );
		$offset      = (int) ( $args['offset'] ?? 0 );
		$users       = array_slice( $users, $offset, $number );
		$this->rows  = array_map(
			static function ( array $user ): object {
				return (object) array(
					'ID'           => (int) $user['ID'],
					'display_name' => (string) $user['display_name'],
					'user_login'   => (string) $user['user_login'],
					'user_email'   => (string) $user['user_email'],
					'roles'        => array_values( (array) $user['roles'] ),
				);
			},
			$users
		);
	}
	public function get_results(): array {
		return $this->rows;
	}
	public function get_total(): int {
		return $this->total;
	}
}

$wpdb = new Invite_Fake_WPDB();
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-invitations.php';
require_once dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-invitations-controller.php';
require_once dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-accounts-controller.php';

/** An invitation in one of the five states. */
function invite_in_state( string $state ): array {
	global $wpdb;
	$made = Free_Library_Invitations::create( Invite_World::ADMIN, 'Ada', 'subscriber', '' );
	invite_assert( is_array( $made ), 'an invitation is made' );
	$id  = (int) $made['row']->id;
	$set = array(
		'used'    => "used_at = '" . gmdate( 'Y-m-d H:i:s' ) . "', used_by = 9",
		'ended'   => "ended_at = '" . gmdate( 'Y-m-d H:i:s' ) . "'",
		'over'    => "expires_at = '" . gmdate( 'Y-m-d H:i:s', time() - 60 ) . "'",
		'resting' => 'created_by = ' . Invite_World::FORMER,
	);
	if ( isset( $set[ $state ] ) ) {
		$wpdb->db->exec( "UPDATE wp_free_library_invitations SET {$set[ $state ]} WHERE id = {$id}" );
	}
	return array( $made['token'], $id );
}

// Who may make, and with which role.
foreach ( array( Invite_World::EDITOR, Invite_World::FORMER, 0 ) as $who ) {
	invite_code( Free_Library_Invitations::create( $who, 'Ada', 'subscriber', '' ), 'forbidden', 'only an administrator invites' );
	invite_code( Free_Library_Invitations::end( $who, 1 ), 'forbidden', 'only an administrator ends' );
}
foreach ( array( 'administrator', 'author', 'Editor', '', 'shop_manager' ) as $role ) {
	invite_code( Free_Library_Invitations::create( Invite_World::ADMIN, 'Ada', $role, '' ), 'role', "the role {$role} is refused" );
}
$kept = Invite_World::$roles;
foreach ( array( 'manage_options', 'edit_users', 'activate_plugins' ) as $power ) {
	Invite_World::$roles['editor'] = array( 'edit_others_posts', $power );
	invite_code( Free_Library_Invitations::create( Invite_World::ADMIN, 'Ada', 'editor', '' ), 'role', "a role that was given {$power} is refused" );
}
unset( Invite_World::$roles['contributor'] );
invite_code( Free_Library_Invitations::create( Invite_World::ADMIN, 'Ada', 'contributor', '' ), 'role', 'a role the site does not have is refused' );
Invite_World::$roles = $kept;
invite_code( Free_Library_Invitations::create( Invite_World::ADMIN, ' ', 'subscriber', '' ), 'name', 'a name is needed' );
invite_code( Free_Library_Invitations::create( Invite_World::ADMIN, str_repeat( 'é', 101 ), 'subscriber', '' ), 'name', 'a name has at most 100 characters' );
invite_code( Free_Library_Invitations::create( Invite_World::ADMIN, 'Ada', 'subscriber', 'ada' ), 'email', 'an address must be one' );

// The token is answered once; only its hash is kept.
$made = Free_Library_Invitations::create( Invite_World::ADMIN, 'Ada', 'editor', '' );
invite_assert( 1 === preg_match( '/^fi_[A-Za-z0-9_-]{43}$/D', $made['token'] ), 'the token has its shape' );
invite_same( 'https://example.invalid/library/invited/#' . $made['token'], $made['url'], 'it stands after the # only' );
invite_assert( ! str_contains( (string) json_encode( (array) $made['row'] ), $made['token'] ), 'the row does not hold the token' );
invite_same( hash( 'sha256', $made['token'] ), $made['row']->token_hash, 'it holds the hash' );
invite_same( 'none', $made['row']->mail, 'nothing is mailed without an address' );

// Mail, and what is known of it.
invite_same( null, Free_Library_Invitations::all( 1 )['mail_works'], 'nothing is known before a mail' );
$sent = Free_Library_Invitations::create( Invite_World::ADMIN, 'Ada', 'subscriber', 'ada@example.invalid' );
invite_same( 'sent', $sent['row']->mail, 'a mail that left is noted' );
invite_assert( str_contains( Invite_World::$mails[0][2], $sent['url'] ), 'the mail holds the address' );
invite_same( 'An invitation to Site', Invite_World::$mails[0][1], 'a library without a name goes by the name of the site' );
Invite_World::$named = true;
invite_same( 'Ada & Co', Free_Library_Invitations::library_name(), 'otherwise by its own' );
Invite_World::$named = false;
invite_same( true, Free_Library_Invitations::all( 1 )['mail_works'], 'mail works' );
Invite_World::$mail_works = false;
$failed                   = Free_Library_Invitations::create( Invite_World::ADMIN, 'Ben', 'subscriber', 'ben@example.invalid' );
invite_assert( is_array( $failed ) && 'failed' === $failed['row']->mail && 'open' === Free_Library_Invitations::state( $failed['row'] ), 'the invitation stands when the mail fails' );
invite_same( false, Free_Library_Invitations::all( 1 )['mail_works'], 'mail does not work' );

// What is known is said, also when the database fails afterwards.
Invite_World::$mail_works = true;
foreach ( array( 'UPDATE', 'WHERE id' ) as $down ) {
	$wpdb->down = $down;
	$told       = Free_Library_Invitations::create( Invite_World::ADMIN, 'Cleo', 'subscriber', 'cleo@example.invalid' );
	invite_assert( is_array( $told ) && 'sent' === $told['row']->mail && 'Cleo' === $told['row']->name && $told['row']->id > 0, "the invitation is answered, its mail too, although {$down} fails" );
}
foreach ( array( 'COUNT(*)', 'ORDER BY id DESC LIMIT 5', 'SELECT mail' ) as $down ) {
	$wpdb->down = $down;
	invite_code( Free_Library_Invitations::all( 1, 5 ), 'unavailable', "a list without {$down} is no list" );
}
$wpdb->down = '';
invite_code( Free_Library_Invitations::checked( Invite_World::ADMIN, 'Ada', 'subscriber', 'ada' ), 'email', 'what cannot be made is said before' );

// The table: state, what the token opens, what ending does.
foreach (
	array(
		//        state       opens  ending answers
		array( 'open', true, 'ended' ),
		array( 'used', false, 'invitation_used' ),
		array( 'ended', false, 'ended' ),
		array( 'over', false, 'ended' ),
		array( 'resting', false, 'ended' ),
	) as list( $state, $opens, $ending )
) {
	list( $token, $id ) = invite_in_state( $state );
	invite_same( $state, Free_Library_Invitations::state( Free_Library_Invitations::row( $id ) ), "the state {$state}" );
	$found = Free_Library_Invitations::open_by_token( $token );
	if ( $opens ) {
		invite_assert( ! is_wp_error( $found ) && (int) $found->id === $id, "{$state} opens" );
	} else {
		invite_code( $found, 'closed', "{$state} opens nothing" );
	}
	$ended = Free_Library_Invitations::end( Invite_World::ADMIN, $id );
	invite_same( $ending, is_wp_error( $ended ) ? $ended->code : Free_Library_Invitations::state( $ended ), "ending {$state}" );
}
invite_code( Free_Library_Invitations::end( Invite_World::ADMIN, 9999 ), 'not_found', 'there is no such invitation' );

// Every token that opens nothing is answered alike.
$closed = Free_Library_Invitations::error( 'closed' );
foreach ( array( '', 'fi_short', 'fi_' . str_repeat( 'A', 43 ), 'fl_' . str_repeat( 'A', 43 ), null, array() ) as $token ) {
	invite_assert( Free_Library_Invitations::open_by_token( $token ) == $closed, 'an unknown token answers like a closed one' );
}

// Old ones go after ninety days, open ones stay.
list( , $old )  = invite_in_state( 'used' );
list( , $live ) = invite_in_state( 'open' );
$wpdb->db->exec( "UPDATE wp_free_library_invitations SET used_at = '2020-01-01 00:00:00' WHERE id = {$old}" );
Free_Library_Invitations::purge();
invite_assert( null === Free_Library_Invitations::row( $old ) && null !== Free_Library_Invitations::row( $live ), 'what was used long ago is deleted' );

// Switched off, nothing opens; where a host takes members in, nothing exists.
list( $token ) = invite_in_state( 'open' );
Invite_World::$options['free_library_invitations_enabled'] = false;
invite_code( Free_Library_Invitations::open_by_token( $token ), 'closed', 'switched off, nothing opens' );
Invite_World::$options['free_library_invitations_enabled'] = true;

function invite_nothing_exists( string $where, string $token ): void {
	invite_assert( ! Free_Library_Invitations::available() && ! Free_Library_Invitations::on(), "{$where}: not available" );
	Invite_World::$routes = array();
	( new Free_Library_REST_Invitations_Controller() )->register_routes();
	invite_same( array(), Invite_World::$routes, "{$where}: no route" );
	invite_code( Free_Library_Invitations::open_by_token( $token ), 'closed', "{$where}: nothing opens" );
}

( new Free_Library_REST_Invitations_Controller() )->register_routes();
invite_same( 3, count( Invite_World::$routes ), 'the routes are there otherwise' );
Invite_World::$multisite = true;
invite_nothing_exists( 'multisite', $token );
Invite_World::$multisite = false;
Invite_World::$adapter   = 'iarf';
invite_nothing_exists( 'host adapter', $token );
Invite_World::$adapter = 'none';
invite_assert( Free_Library_Invitations::on(), 'back again' );

/** Find one registered route handler of the fixture. */
function invite_route_handler( string $route, string $method ): array {
	foreach ( Invite_World::$route_definitions as $definition ) {
		if ( $definition['route'] !== $route ) {
			continue;
		}
		foreach ( $definition['handlers'] as $handler ) {
			if ( is_array( $handler ) && ( $handler['methods'] ?? '' ) === $method ) {
				return $handler;
			}
		}
	}
	throw new RuntimeException( 'No route for that method.' ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Test fixture error.
}

// Accounts and their reach: who may see them, and what a limit shows.
$wpdb->db->exec(
	"DELETE FROM wp_free_library_collections;
	DELETE FROM wp_free_library_terms;
	INSERT INTO wp_free_library_collections (id, title, parent_id) VALUES (1, 'Zeta', 0), (2, 'Alpha', 0), (3, 'Middle', 0);
	INSERT INTO wp_free_library_terms (term_id, name, taxonomy, parent) VALUES (10, 'Law', 'content_category', 0), (11, 'Children', 'content_category', 0), (99, 'Type', 'type', 0);"
);
Invite_World::$users = array(
	Invite_World::ADMIN => array(
		'ID'           => Invite_World::ADMIN,
		'display_name' => 'Zoe Admin',
		'user_login'   => 'admin',
		'user_email'   => 'admin@example.invalid',
		'roles'        => array( 'administrator' ),
	),
	20                  => array(
		'ID'           => 20,
		'display_name' => 'Bea Reader',
		'user_login'   => 'bea',
		'user_email'   => 'bea@example.invalid',
		'roles'        => array( 'subscriber' ),
	),
	21                  => array(
		'ID'           => 21,
		'display_name' => 'Adam Contributor',
		'user_login'   => 'adam',
		'user_email'   => 'adam@example.invalid',
		'roles'        => array( 'contributor' ),
	),
	22                  => array(
		'ID'           => 22,
		'display_name' => 'Cleo Librarian',
		'user_login'   => 'cleo',
		'user_email'   => 'cleo@example.invalid',
		'roles'        => array( 'editor' ),
	),
	23                  => array(
		'ID'           => 23,
		'display_name' => 'Dora Author',
		'user_login'   => 'dora',
		'user_email'   => 'dora@example.invalid',
		'roles'        => array( 'author' ),
	),
	24                  => array(
		'ID'           => 24,
		'display_name' => 'No Role',
		'user_login'   => 'norole',
		'user_email'   => 'norole@example.invalid',
		'roles'        => array(),
	),
);
invite_same( true, Free_Library_Account_Reach::set( 20, array( 'collections' => array( 1, 3 ), 'categories' => array( 10, 11 ) ) ), 'the reader has a limit' );

Invite_World::$routes             = array();
Invite_World::$route_definitions = array();
Invite_World::$filters            = array();
$accounts_controller              = new Free_Library_REST_Accounts_Controller();
$accounts_controller->register_routes();
invite_same( 5, count( Invite_World::$routes ), 'the accounts routes are there' );
Invite_World::$multisite          = true;
Invite_World::$routes             = array();
Invite_World::$route_definitions = array();
$accounts_controller->register_routes();
invite_same( array(), Invite_World::$routes, 'no accounts route on multisite' );
Invite_World::$multisite = false;

Invite_World::$routes             = array();
Invite_World::$route_definitions = array();
Invite_World::$filters            = array();
( new Free_Library_REST_Invitations_Controller() )->register_routes();
$accounts_controller->register_routes();

$get_accounts = invite_route_handler( '/accounts', WP_REST_Server::READABLE );
$put_reach    = invite_route_handler( '/accounts/(?P<id>[1-9][0-9]*)/reach', WP_REST_Server::EDITABLE );

// Permissions: nobody, a subscriber, a librarian (no edit_users) and an administrator.
Invite_World::$current = 0;
$refusal               = call_user_func( $get_accounts['permission_callback'] );
invite_assert( $refusal instanceof WP_Error && 'rest_not_logged_in' === $refusal->code && 401 === $refusal->data['status'], 'nobody is not logged in for accounts' );
Invite_World::$current = 20;
$refusal               = call_user_func( $get_accounts['permission_callback'] );
invite_assert( $refusal instanceof WP_Error && 'invitation_forbidden' === $refusal->code && 403 === $refusal->data['status'], 'a subscriber cannot list accounts' );
Invite_World::$current = 22;
$refusal               = call_user_func( $get_accounts['permission_callback'] );
invite_assert( $refusal instanceof WP_Error && 'invitation_forbidden' === $refusal->code, 'a librarian cannot list accounts' );
Invite_World::$current = Invite_World::ADMIN;
invite_same( true, call_user_func( $get_accounts['permission_callback'] ), 'an administrator may list accounts' );

Invite_World::$current   = 0;
$reach_request           = new WP_REST_Request( '/free-library/v1/accounts/20/reach', array(), null, false, array(), array(), array( 'id' => 20 ) );
$refusal                 = call_user_func( $put_reach['permission_callback'], $reach_request );
invite_assert( $refusal instanceof WP_Error && 'rest_not_logged_in' === $refusal->code && 401 === $refusal->data['status'], 'nobody cannot change a reach' );
Invite_World::$current   = 20;
$refusal                 = call_user_func( $put_reach['permission_callback'], $reach_request );
invite_assert( $refusal instanceof WP_Error && 'invitation_forbidden' === $refusal->code && 403 === $refusal->data['status'], 'a subscriber cannot change a reach' );
Invite_World::$current   = Invite_World::ADMIN;
invite_same( true, call_user_func( $put_reach['permission_callback'], $reach_request ), 'an administrator may change a reach' );
Invite_World::$cannot_edit_user = 20;
$refusal                        = call_user_func( $put_reach['permission_callback'], $reach_request );
invite_assert( $refusal instanceof WP_Error && 'invitation_forbidden' === $refusal->code, 'without edit_user the reach is refused' );
Invite_World::$cannot_edit_user = 0;

// List: order by display name, search in all three columns, and paging.
$list = static function ( array $params = array() ) use ( $get_accounts ) {
	return call_user_func( $get_accounts['callback'], new WP_REST_Request( '/free-library/v1/accounts', $params ) );
};
Invite_World::$queries = array();
Invite_World::$options['free_library_invitations_enabled'] = false;
$response = $list();
Invite_World::$options['free_library_invitations_enabled'] = true;
invite_assert( $response instanceof WP_REST_Response && 200 === $response->get_status(), 'the list answers although invitations are switched off' );
$data = $response->get_data();
invite_same( 6, $data['total'], 'all accounts are counted' );
invite_same( 1, $data['page'], 'the default page is one' );
invite_same( 50, $data['per_page'], 'the default page size is fifty' );
invite_same( array( 21, 20, 22, 23, 24, 1 ), array_column( $data['accounts'], 'id' ), 'accounts are ordered by display name' );
invite_same(
	array(
		'number'         => 50,
		'offset'         => 0,
		'orderby'        => 'display_name',
		'order'          => 'ASC',
		'search_columns' => array( 'user_login', 'display_name', 'user_email' ),
	),
	Invite_World::$queries[0],
	'the account query asks for the right columns and order'
);
$bea = $data['accounts'][1];
invite_same(
	array(
		'id'               => 20,
		'name'             => 'Bea Reader',
		'login'            => 'bea',
		'role'             => 'subscriber',
		'role_label'       => 'Reader',
		'sees_all_by_role' => false,
		'reach'            => array(
			'collections' => array(
				array( 'id' => 3, 'name' => 'Middle' ),
				array( 'id' => 1, 'name' => 'Zeta' ),
			),
			'categories'  => array(
				array( 'id' => 11, 'name' => 'Children' ),
				array( 'id' => 10, 'name' => 'Law' ),
			),
		),
		'photo'            => null,
		'chooses_password' => false,
		'can_be_changed'   => false,
	),
	$bea,
	'a limited account shows its chosen names in order'
);
$admin = $data['accounts'][5];
invite_same( array( 'Administrator', true, null ), array( $admin['role_label'], $admin['sees_all_by_role'], $admin['reach'] ), 'an administrator is labelled and unlimited' );
$cleo = $data['accounts'][2];
invite_same( array( 'Librarian', true, null ), array( $cleo['role_label'], $cleo['sees_all_by_role'], $cleo['reach'] ), 'a librarian is labelled and unlimited' );
$dora = $data['accounts'][3];
invite_same( 'Translated Author', $dora['role_label'], 'another role uses the translated WordPress name' );
$nobody = $data['accounts'][4];
invite_same( '', $nobody['role'], 'no role is empty' );
invite_same( '', $nobody['role_label'], 'no role has no label' );

foreach ( array( 'bea' => 20, 'Cleo' => 22, 'dora@' => 23 ) as $term => $expected_id ) {
	Invite_World::$queries = array();
	$found                 = $list( array( 'search' => $term ) )->get_data();
	invite_same( array( $expected_id ), array_column( $found['accounts'], 'id' ), "searching {$term} finds its account" );
	invite_same( '*' . $term . '*', Invite_World::$queries[0]['search'], 'the search is wrapped in stars' );
	invite_same( array( 'user_login', 'display_name', 'user_email' ), Invite_World::$queries[0]['search_columns'], 'search looks in login, name and email' );
}
$paged = $list( array( 'page' => 2, 'per_page' => 2 ) )->get_data();
invite_same( array( 22, 23 ), array_column( $paged['accounts'], 'id' ), 'the second page is in display name order' );
invite_same( array( 6, 2, 2 ), array( $paged['total'], $paged['page'], $paged['per_page'] ), 'paging keeps the total' );
invite_same( 100, $list( array( 'per_page' => 1000 ) )->get_data()['per_page'], 'per_page stops at one hundred' );
invite_same( 1, $list( array( 'per_page' => 0 ) )->get_data()['per_page'], 'per_page is at least one' );
invite_same( 1, $list( array( 'page' => -3 ) )->get_data()['page'], 'page is at least one' );

// A gone collection is left out, while the account stays limited.
$wpdb->db->exec( 'DELETE FROM wp_free_library_collections WHERE id = 3' );
$gone = $list( array( 'search' => 'bea' ) )->get_data()['accounts'][0];
invite_same( array( array( 'id' => 1, 'name' => 'Zeta' ) ), $gone['reach']['collections'], 'a gone collection is left out' );
invite_assert( is_array( $gone['reach'] ), 'the account stays limited without all its collections' );
$wpdb->db->exec( 'DELETE FROM wp_free_library_collections WHERE id = 1' );
$empty = $list( array( 'search' => 'bea' ) )->get_data()['accounts'][0];
invite_same( array( 'collections' => array(), 'categories' => array( array( 'id' => 11, 'name' => 'Children' ), array( 'id' => 10, 'name' => 'Law' ) ) ), $empty['reach'], 'an empty collection list is still a limit' );
$wpdb->db->exec( "INSERT OR REPLACE INTO wp_free_library_collections (id, title, parent_id) VALUES (1, 'Zeta', 0), (2, 'Alpha', 0), (3, 'Middle', 0)" );

// Without names the whole request fails, never showing a limited account as unlimited.
$wpdb->down = 'wp_free_library_collections';
$failed     = $list( array( 'search' => 'bea' ) );
invite_assert( $failed instanceof WP_Error && 'free_library_reach_unavailable' === $failed->code && 503 === $failed->data['status'], 'names that cannot be read fail the whole list' );
$wpdb->down = '';

// Setting a reach: every refusal, then the answers.
$put = static function ( int $id, $json = null, bool $has_json = true, array $body = array() ) use ( $put_reach ) {
	$request = new WP_REST_Request( '/free-library/v1/accounts/' . $id . '/reach', array(), $json, $has_json, $body, array(), array( 'id' => $id ) );
	return call_user_func( $put_reach['callback'], $request );
};
Invite_World::$current = Invite_World::ADMIN;
foreach (
	array(
		array( 'form reach', null, false, array( 'reach' => null ) ),
		array( 'missing key', array(), true, array() ),
		array( 'other key', array( 'reach' => null, 'more' => 1 ), true, array() ),
		array( 'scalar body', 'reach', true, array() ),
		array( 'list body', array( null ), true, array() ),
	) as list( $label, $json, $has_json, $body )
) {
	$refusal = $put( 20, $json, $has_json, $body );
	invite_assert( $refusal instanceof WP_Error && 'invitation_invalid' === $refusal->code && 400 === $refusal->data['status'], "PUT refuses {$label}" );
}
$refusal = $put( 20, array( 'reach' => 'bad' ) );
invite_assert( $refusal instanceof WP_Error && 'free_library_reach_invalid' === $refusal->code && 400 === $refusal->data['status'], 'PUT refuses a reach of the wrong shape' );
$refusal = $put( 20, array( 'reach' => array( 'collections' => array() ) ) );
invite_assert( $refusal instanceof WP_Error && 'free_library_reach_invalid' === $refusal->code, 'PUT refuses a reach without both lists' );
$refusal = $put( 20, array( 'reach' => array( 'collections' => array( 999 ), 'categories' => array() ) ) );
invite_assert( $refusal instanceof WP_Error && 'free_library_reach_gone' === $refusal->code && 400 === $refusal->data['status'], 'PUT refuses a gone collection' );
$refusal = $put( 999, array( 'reach' => null ) );
invite_assert( $refusal instanceof WP_Error && 'free_library_account_not_found' === $refusal->code && 404 === $refusal->data['status'] && 'This account is no longer there.' === $refusal->message, 'PUT refuses an unknown account' );
foreach ( array( 1, 22 ) as $sees_all ) {
	$refusal = $put( $sees_all, array( 'reach' => array( 'collections' => array( 1 ), 'categories' => array() ) ) );
	invite_assert( $refusal instanceof WP_Error && 'free_library_reach_role' === $refusal->code && 409 === $refusal->data['status'] && 'Librarians and administrators always see everything.' === $refusal->message, 'PUT refuses a limit for a role that sees everything' );
	$allowed = $put( $sees_all, array( 'reach' => null ) );
	invite_assert( $allowed instanceof WP_REST_Response && 200 === $allowed->get_status() && null === $allowed->get_data()['reach'], 'PUT allows null for a role that sees everything' );
}
$wpdb->down = 'wp_free_library_collections';
$refusal    = $put( 20, array( 'reach' => array( 'collections' => array( 1 ), 'categories' => array() ) ) );
invite_assert( $refusal instanceof WP_Error && 'free_library_reach_unavailable' === $refusal->code && 503 === $refusal->data['status'], 'PUT fails when names cannot be read' );
$wpdb->down = '';
Invite_World::$meta_fail = true;
$refusal                 = $put( 20, array( 'reach' => array( 'collections' => array( 2 ), 'categories' => array() ) ) );
invite_assert( $refusal instanceof WP_Error && 'free_library_reach_unavailable' === $refusal->code && 503 === $refusal->data['status'], 'PUT fails when the choice cannot be stored' );
Invite_World::$meta_fail = false;
$set = $put( 20, array( 'reach' => array( 'collections' => array( 2, 1 ), 'categories' => array( 10 ) ) ) );
invite_assert( $set instanceof WP_REST_Response && 200 === $set->get_status(), 'PUT answers the account' );
invite_same(
	array(
		'collections' => array(
			array( 'id' => 2, 'name' => 'Alpha' ),
			array( 'id' => 1, 'name' => 'Zeta' ),
		),
		'categories'  => array( array( 'id' => 10, 'name' => 'Law' ) ),
	),
	$set->get_data()['reach'],
	'PUT answers the new reach with names sorted'
);
invite_same( array( 'collections' => array( 1, 2 ), 'categories' => array( 10 ) ), Free_Library_Account_Reach::of( 20 ), 'PUT stores the sorted reach' );
$cleared = $put( 20, array( 'reach' => null ) );
invite_assert( $cleared instanceof WP_REST_Response && null === $cleared->get_data()['reach'] && null === Free_Library_Account_Reach::of( 20 ), 'PUT with null lets the account see everything' );
$aside = new WP_REST_Request( '/free-library/v1/accounts/20/reach', array( 'id' => 21 ), array( 'reach' => array( 'collections' => array( 1 ), 'categories' => array() ) ), true, array(), array(), array( 'id' => 20 ) );
invite_same( 20, call_user_func( $put_reach['callback'], $aside )->get_data()['id'], 'the account is the one in the address, whatever the query says' );
invite_same( array( array( 'collections' => array( 1 ), 'categories' => array() ), null ), array( Free_Library_Account_Reach::of( 20 ), Free_Library_Account_Reach::of( 21 ) ), 'and no other one is limited' );
foreach ( array( 0, 20, Invite_World::EDITOR ) as $actor ) {
	$refusal = Free_Library_Invitations::limit_account( $actor, 20, null );
	invite_assert( $refusal instanceof WP_Error && 'invitation_forbidden' === $refusal->code && null !== Free_Library_Account_Reach::of( 20 ), 'a limit is lifted by administrators only, whoever calls' );
}
Free_Library_Account_Reach::set( 20, null );
$nothing = $put( 21, array( 'reach' => array( 'collections' => array(), 'categories' => array() ) ) );
invite_same( array( 'collections' => array(), 'categories' => array() ), $nothing->get_data()['reach'], 'a limit to nothing is shown as empty lists' );
invite_same( array( 'collections' => array(), 'categories' => array() ), Free_Library_Account_Reach::of( 21 ), 'a limit to nothing is kept' );

$private_filter = null;
foreach ( Invite_World::$filters as $filter ) {
	if ( is_array( $filter[1] ) && $filter[1][0] instanceof Free_Library_REST_Accounts_Controller && 'keep_private' === $filter[1][1] ) {
		$private_filter = $filter[1];
	}
}
invite_assert( null !== $private_filter, 'the accounts routes keep their answers private' );
$private_response = new WP_REST_Response( array( 'ok' => true ), 200 );
call_user_func( $private_filter, $private_response, null, new WP_REST_Request( '/free-library/v1/accounts' ) );
invite_same( 'private, no-store', $private_response->get_headers()['Cache-Control'] ?? '', 'accounts answers carry Cache-Control: private, no-store' );

// Invitations with a reach: made, presented, refused for an editor, and accepted.
$invite_create = invite_route_handler( '/invitations', WP_REST_Server::CREATABLE );
$invite_list   = invite_route_handler( '/invitations', WP_REST_Server::READABLE );
$invite_read   = invite_route_handler( '/invitation', WP_REST_Server::READABLE );
$invite_delete = invite_route_handler( '/invitations/(?P<id>[1-9][0-9]*)', WP_REST_Server::DELETABLE );
$invite_accept = invite_route_handler( '/invitation', WP_REST_Server::CREATABLE );
$make          = static function ( $json = null, bool $has_json = true, array $body = array() ) use ( $invite_create ) {
	return call_user_func( $invite_create['callback'], new WP_REST_Request( '/free-library/v1/invitations', array(), $json, $has_json, $body ) );
};
Invite_World::$current = Invite_World::ADMIN;

$reach = array( 'collections' => array( 2, 1 ), 'categories' => array( 10 ) );
$made  = $make( array( 'name' => 'Reach Reader', 'role' => 'subscriber', 'email' => '', 'reach' => $reach ) );
invite_assert( $made instanceof WP_REST_Response && 201 === $made->get_status(), 'an invitation with a reach is made' );
$made_data = $made->get_data();
invite_same(
	array(
		'collections' => array(
			array( 'id' => 2, 'name' => 'Alpha' ),
			array( 'id' => 1, 'name' => 'Zeta' ),
		),
		'categories'  => array( array( 'id' => 10, 'name' => 'Law' ) ),
	),
	$made_data['reach'],
	'the invitation answers its reach with names'
);
$made_id = (int) $made_data['id'];
invite_same( '{"collections":[1,2],"categories":[10]}', $wpdb->get_var( $wpdb->prepare( 'SELECT reach FROM %i WHERE id = %d', Free_Library_Invitations::table(), $made_id ) ), 'the invitation stores its sorted reach as JSON' );

$editor = $make( array( 'name' => 'Librarian', 'role' => 'editor', 'reach' => $reach ) );
invite_assert( $editor instanceof WP_Error && 'invitation_reach_role' === $editor->code && 400 === $editor->data['status'] && 'Librarians always see everything.' === $editor->message, 'an invitation for an editor with a reach is refused' );
invite_code( Free_Library_Invitations::checked( Invite_World::ADMIN, 'Ada', 'editor', '', $reach ), 'reach_role', 'the service refuses an editor with a reach' );
invite_code( Free_Library_Invitations::create( Invite_World::ADMIN, 'Ada', 'editor', '', $reach ), 'reach_role', 'making an editor invitation with a reach is refused' );
$form = $make( null, false, array( 'name' => 'Ada', 'role' => 'subscriber', 'reach' => null ) );
invite_assert( $form instanceof WP_Error && 'invitation_invalid' === $form->code, 'a reach in a form body is refused' );
$plain = $make( array( 'name' => 'Plain Reader', 'role' => 'subscriber' ) );
invite_assert( $plain instanceof WP_REST_Response && 201 === $plain->get_status() && null === $plain->get_data()['reach'], 'an invitation without a reach answers null' );
$explicit = $make( array( 'name' => 'Null Reach', 'role' => 'subscriber', 'reach' => null ) );
invite_assert( $explicit instanceof WP_REST_Response && 201 === $explicit->get_status() && null === $explicit->get_data()['reach'], 'an invitation with an explicit null reach answers null' );
$bad_reach = $make( array( 'name' => 'Bad Reach', 'role' => 'subscriber', 'reach' => array( 'collections' => 'all' ) ) );
invite_assert( $bad_reach instanceof WP_Error && 'free_library_reach_invalid' === $bad_reach->code, 'an invalid reach is refused' );

$presented = call_user_func( $invite_list['callback'], new WP_REST_Request( '/free-library/v1/invitations', array( 'page' => 1, 'per_page' => 100 ) ) );
$rows      = $presented instanceof WP_REST_Response ? $presented->get_data()['invitations'] : array();
$shown     = null;
foreach ( $rows as $row ) {
	if ( (int) $row['id'] === $made_id ) {
		$shown = $row;
	}
}
invite_assert( null !== $shown && $shown['reach'] === $made_data['reach'], 'the list presents the invitation reach with names' );
$unreadable = $make( array( 'name' => 'Unreadable', 'role' => 'subscriber', 'reach' => array( 'collections' => array( 1 ), 'categories' => array() ) ) );
$unreadable_id = (int) $unreadable->get_data()['id'];
$wpdb->db->exec( "UPDATE wp_free_library_invitations SET reach = 'not json' WHERE id = {$unreadable_id}" );
$listed = call_user_func( $invite_list['callback'], new WP_REST_Request( '/free-library/v1/invitations', array( 'page' => 1, 'per_page' => 100 ) ) )->get_data()['invitations'];
$shown_unreadable = null;
foreach ( $listed as $row ) {
	if ( (int) $row['id'] === $unreadable_id ) {
		$shown_unreadable = $row;
	}
}
invite_same( array( 'collections' => array(), 'categories' => array() ), $shown_unreadable['reach'] ?? null, 'an unreadable stored reach is shown as empty lists, never unlimited' );

Invite_World::$current = 0;
$read = call_user_func(
	$invite_read['callback'],
	new WP_REST_Request( '/free-library/v1/invitation', array(), null, false, array(), array( 'X-Free-Library-Invitation-Token' => $made_data['token'] ) )
);
$read_data = $read instanceof WP_REST_Response ? $read->get_data() : array();
invite_assert( 200 === $read->get_status() && ! array_key_exists( 'reach', $read_data ), 'what an invited person reads does not mention reach' );
Invite_World::$current = Invite_World::ADMIN;

$ended_inv = $make( array( 'name' => 'To End', 'role' => 'subscriber', 'reach' => array( 'collections' => array( 2 ), 'categories' => array() ) ) )->get_data();
$ended     = call_user_func( $invite_delete['callback'], new WP_REST_Request( '/free-library/v1/invitations/' . $ended_inv['id'], array(), null, false, array(), array(), array( 'id' => $ended_inv['id'] ) ) );
invite_assert( $ended instanceof WP_REST_Response && 200 === $ended->get_status() && array( array( 'id' => 2, 'name' => 'Alpha' ) ) === $ended->get_data()['reach']['collections'], 'ending an invitation presents its reach too' );

// Acceptance applies the stored reach.
Invite_World::$current = Invite_World::ADMIN;
$accepted_inv = $make( array( 'name' => 'Accepted Person', 'role' => 'contributor', 'reach' => array( 'collections' => array( 2, 1 ), 'categories' => array( 10 ) ) ) )->get_data();
$new_id       = Free_Library_Invitation_Acceptance::accept( $accepted_inv['token'], 'accepted-user', 'accepted@example.invalid', 'twelve letters or more', 'Accepted User' );
invite_assert( is_int( $new_id ) && $new_id > 1, 'acceptance makes the account' );
invite_same( array( 'collections' => array( 1, 2 ), 'categories' => array( 10 ) ), Free_Library_Account_Reach::of( $new_id ), 'acceptance puts the invitation reach on the account' );
$accepted_row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Free_Library_Invitations::table(), $accepted_inv['id'] ) );
invite_assert( (int) $accepted_row->used_by === $new_id && null !== $accepted_row->used_at, 'acceptance marks the invitation used' );

$route_inv = $make( array( 'name' => 'Route Person', 'role' => 'subscriber', 'reach' => array( 'collections' => array( 2, 1 ), 'categories' => array( 10 ) ) ) )->get_data();
Invite_World::$current = 0;
$route_accept = call_user_func(
	$invite_accept['callback'],
	new WP_REST_Request(
		'/free-library/v1/invitation',
		array(),
		array( 'login' => 'route-user', 'email' => 'route@example.invalid', 'password' => 'twelve letters or more', 'display_name' => 'Route User' ),
		true,
		array(),
		array( 'X-Free-Library-Invitation-Token' => $route_inv['token'] )
	)
);
invite_assert( $route_accept instanceof WP_REST_Response && 200 === $route_accept->get_status() && 'https://example.invalid/' === $route_accept->get_data()['url'], 'the invitation route accepts and answers the library address' );
invite_same( array( 'collections' => array( 1, 2 ), 'categories' => array( 10 ) ), Free_Library_Account_Reach::of( Invite_World::$last_inserted_user ), 'the invitation route applies the reach to the new account' );
Invite_World::$current = Invite_World::ADMIN;

// An unreadable stored reach leaves no account and clears what was cached.
$broken_inv = $make( array( 'name' => 'Broken Reach', 'role' => 'subscriber', 'reach' => array( 'collections' => array( 1 ), 'categories' => array() ) ) )->get_data();
$wpdb->db->exec( 'UPDATE wp_free_library_invitations SET reach = \'not json\' WHERE id = ' . (int) $broken_inv['id'] );
$users_before = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM wp_users' );
$meta_before  = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM wp_usermeta' );
$failed       = Free_Library_Invitation_Acceptance::accept( $broken_inv['token'], 'broken-user', 'broken@example.invalid', 'twelve letters or more', 'Broken User' );
invite_assert( $failed instanceof WP_Error && 'invitation_unavailable' === $failed->code && 503 === $failed->data['status'], 'an unreadable stored reach fails acceptance' );
invite_same( $users_before, (int) $wpdb->get_var( 'SELECT COUNT(*) FROM wp_users' ), 'no account row stays after a failed acceptance' );
invite_same( $meta_before, (int) $wpdb->get_var( 'SELECT COUNT(*) FROM wp_usermeta' ), 'no account metadata stays after a failed acceptance' );
$broken_row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Free_Library_Invitations::table(), $broken_inv['id'] ) );
invite_assert( null === $broken_row->used_at && null === $broken_row->used_by, 'the invitation is still open after a failed acceptance' );
invite_assert( ! isset( Invite_World::$users[ Invite_World::$last_inserted_user ] ), 'the failed acceptance leaves no account in the cache either' );
invite_assert( in_array( array( Invite_World::$last_inserted_user, 'user_meta' ), Invite_World::$cache_deletes, true ), 'the rolled back account metadata cache is cleared' );

// A rollback after the reach was written clears its metadata cache too.
$rollback_inv = $make( array( 'name' => 'Rollback Person', 'role' => 'subscriber', 'reach' => array( 'collections' => array( 1 ), 'categories' => array() ) ) )->get_data();
$wpdb->down   = 'SET used_at = ';
$failed       = Free_Library_Invitation_Acceptance::accept( $rollback_inv['token'], 'rollback-user', 'rollback@example.invalid', 'twelve letters or more', 'Rollback User' );
$wpdb->down   = '';
invite_assert( $failed instanceof WP_Error && 'invitation_unavailable' === $failed->code, 'a failed mark rolls acceptance back' );
$rolled_id = Invite_World::$last_inserted_user;
invite_assert( ! isset( Invite_World::$users[ $rolled_id ] ) && ! isset( Invite_World::$meta_cache[ $rolled_id ] ), 'the rolled back account and its metadata cache are gone' );
invite_assert( in_array( array( $rolled_id, 'user_meta' ), Invite_World::$cache_deletes, true ) && in_array( $rolled_id, Invite_World::$cleaned, true ), 'take_back cleans the user and its metadata cache' );
invite_same( $users_before, (int) $wpdb->get_var( 'SELECT COUNT(*) FROM wp_users' ), 'the rolled back account row is gone' );

// Before the upgrade has added the column nobody knows whether there is a limit.
$early_inv = $make( array( 'name' => 'Early Person', 'role' => 'subscriber' ) )->get_data();
$wpdb->db->exec( 'ALTER TABLE wp_free_library_invitations RENAME COLUMN reach TO reach_unread' );
$failed = Free_Library_Invitation_Acceptance::accept( $early_inv['token'], 'early-user', 'early@example.invalid', 'twelve letters or more', 'Early User' );
invite_assert( $failed instanceof WP_Error && 'invitation_unavailable' === $failed->code, 'without the column acceptance waits for the upgrade' );
invite_same( $users_before, (int) $wpdb->get_var( 'SELECT COUNT(*) FROM wp_users' ), 'and makes no account' );
$wpdb->db->exec( 'ALTER TABLE wp_free_library_invitations RENAME COLUMN reach_unread TO reach' );

// A function cannot be taken back, so these two come last.
eval( 'function iarf_user_is_approved() { return true; }' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- A host stubbed in the middle of the test.
invite_nothing_exists( 'membership host', $token );
eval( 'function bp_is_active() { return true; }' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- As above.
invite_nothing_exists( 'BuddyPress', $token );

@unlink( $invite_abspath . 'wp-admin/includes/user.php' );
@rmdir( $invite_abspath . 'wp-admin/includes' );
@rmdir( $invite_abspath . 'wp-admin' );
@rmdir( $invite_abspath );
fwrite( STDOUT, "Invitations tests passed.\n" );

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

define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );
define( 'DAY_IN_SECONDS', 86400 );

/** Who is who in this world. */
final class Invite_World {
	const ADMIN  = 1;
	const EDITOR = 2;
	const FORMER = 3;

	/** @var array<string,list<string>> Capabilities by role. */
	public static array $roles = array(
		'administrator' => array( 'manage_options', 'create_users', 'promote_users' ),
		'editor'        => array( 'edit_others_posts' ),
		'contributor'   => array( 'edit_posts' ),
		'subscriber'    => array( 'read' ),
		'author'        => array( 'publish_posts' ),
	);
	/** @var list<int> */
	public static array $administrators = array( self::ADMIN );
	public static bool $named = false;
	/** @var array<string,mixed> */
	public static array $options = array(
		'free_library_invitations_enabled' => true,
		'blogname'                         => 'Site',
	);
	public static bool $multisite  = false;
	public static string $adapter  = 'none';
	public static bool $mail_works = true;
	/** @var list<array<int,string>> */
	public static array $mails = array();
	/** @var list<string> */
	public static array $routes = array();
}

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
	const DELETABLE = 'DELETE';
}
function is_wp_error( $value ): bool {
	return $value instanceof WP_Error;
}
function __( string $text ): string {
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
function user_can( int $user, string $capability ): bool {
	return in_array( $user, Invite_World::$administrators, true ) && in_array( $capability, Invite_World::$roles['administrator'], true );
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
function add_filter(): void {}
function register_rest_route( string $namespace, string $route ): void {
	Invite_World::$routes[] = $route;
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
		$this->db->exec( "CREATE TABLE wp_free_library_invitations (id INTEGER PRIMARY KEY AUTOINCREMENT, token_hash TEXT UNIQUE, name TEXT, email TEXT, role TEXT, created_by INTEGER, created_at TEXT, expires_at TEXT, used_at TEXT, used_by INTEGER, ended_at TEXT, ended_by INTEGER, mail TEXT DEFAULT 'none')" );
	}
	public function prepare( string $sql, ...$values ): string {
		return preg_replace_callback(
			'/%[ids]/',
			static function ( array $place ) use ( &$values ): string {
				$value = array_shift( $values );
				if ( '%d' === $place[0] ) {
					return (string) (int) $value;
				}
				return '%i' === $place[0] ? (string) $value : "'" . SQLite3::escapeString( (string) $value ) . "'";
			},
			$sql
		);
	}
	public function get_results( string $sql ): array {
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
		$this->db->exec( $sql );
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

$wpdb = new Invite_Fake_WPDB();
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-invitations.php';
require_once dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-invitations-controller.php';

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
// A function cannot be taken back, so these two come last.
eval( 'function iarf_user_is_approved() { return true; }' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- A host stubbed in the middle of the test.
invite_nothing_exists( 'membership host', $token );
eval( 'function bp_is_active() { return true; }' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- As above.
invite_nothing_exists( 'BuddyPress', $token );

fwrite( STDOUT, "Invitations tests passed.\n" );

<?php
/**
 * Invitations on a real WordPress and MariaDB. Run by run-invitations-rehearsal.sh.
 *
 * Without arguments it is the rehearsal; with `install` it sets the site up, in a
 * process of its own because WordPress loads no plugins while it installs. What a
 * visitor gets is asked of the web server over HTTP, headers and cookies included.
 *
 * @package FreeLibrary
 */

$_SERVER['HTTP_HOST']       = 'wordpress';
$_SERVER['REQUEST_URI']     = '/';
$_SERVER['SERVER_PROTOCOL'] = 'HTTP/1.1';
$installing = 'install' === ( $argv[1] ?? '' );
if ( $installing ) {
	define( 'WP_INSTALLING', true );
} else {
	passthru( PHP_BINARY . ' ' . escapeshellarg( __FILE__ ) . ' install', $installed );
	if ( 0 !== $installed ) {
		exit( 1 );
	}
}
require '/var/www/html/wp-load.php';

/** Stop with one message when a condition does not hold. */
function invite_assert( $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

if ( $installing ) {
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
	// Mail is kept in an option; hooks stand in for plugins that misbehave.
	wp_mkdir_p( WP_CONTENT_DIR . '/mu-plugins' );
	file_put_contents(
		WP_CONTENT_DIR . '/mu-plugins/rehearsal.php',
		<<<'MU'
<?php
add_filter( 'pre_wp_mail', function ( $handled, $mail ) {
	$kept   = (array) get_option( 'rehearsal_mail', array() );
	$kept[] = $mail;
	update_option( 'rehearsal_mail', $kept, false );
	return ! get_option( 'rehearsal_mail_fails' );
}, 10, 2 );
add_action( 'user_register', function ( $user ) {
	switch ( get_option( 'rehearsal_hook' ) ) {
		case 'slow':
			usleep( 800000 );
			break;
		case 'promote':
			( new WP_User( $user ) )->add_role( 'administrator' );
			break;
		case 'commit':
			$GLOBALS['wpdb']->query( 'COMMIT' );
			break;
		case 'commit and throw':
		case 'rename and throw':
		case 'blind and throw':
			$GLOBALS['wpdb']->query( 'COMMIT' );
			// Then it fails as well.
		case 'throw':
			throw new RuntimeException( 'a hook that fails' );
	}
} );
add_action( 'set_user_role', function () {
	if ( 'throw early' === get_option( 'rehearsal_hook' ) ) {
		throw new RuntimeException( 'a hook that fails before the account is named' );
	}
} );
// Another name than the one that was asked for, and a hand on somebody else's account before the new one is made.
add_filter( 'pre_user_login', function ( $login ) {
	if ( ! in_array( get_option( 'rehearsal_hook' ), array( 'rename and throw', 'blind and throw' ), true ) ) {
		return $login;
	}
	$else = get_user_by( 'login', 'other' );
	$else->add_role( 'contributor' );
	$else->remove_role( 'contributor' );
	return 'renamed-' . $login;
} );
// The read that tells the new account from the others fails.
add_filter( 'query', fn( $sql ) => str_starts_with( $sql, 'SELECT MAX(ID)' ) && 'blind and throw' === get_option( 'rehearsal_hook' ) ? 'SELECT nothing FROM nowhere' : $sql );
// A filter that offers the administrator changes nothing.
add_filter( 'editable_roles', function ( $roles ) { return $roles; } );
// Stands in for BuddyPress.
if ( file_exists( WP_CONTENT_DIR . '/rehearsal-buddypress' ) && ! function_exists( 'buddypress' ) ) {
	function buddypress() { return null; }
}
MU
	);
	wp_install( 'Invitations rehearsal', 'rehearsal_admin', 'admin@example.invalid', false, '', wp_generate_password( 32 ) );
	invite_assert( null === activate_plugin( 'free-library/free-library.php' ), 'the plugin is activated' );
	exit;
}

const INVITE_SITE = 'http://wordpress/';
const INVITE_PAGE = 'http://wordpress/index.php/library/invited/';

/** Dispatch somebody's request inside WordPress. */
function invite_call( int $user, string $method, string $route, array $params = array() ): array {
	wp_set_current_user( $user );
	$request = new WP_REST_Request( $method, '/free-library/v1' . $route );
	if ( 'POST' === $method ) {
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( (string) wp_json_encode( (object) $params ) );
	} else {
		$request->set_query_params( $params );
	}
	$response = rest_do_request( $request );
	$response = apply_filters( 'rest_post_dispatch', $response, rest_get_server(), $request );
	wp_set_current_user( 0 );
	return array( $response->get_status(), rest_get_server()->response_to_data( $response, false ) );
}

function invite_ok( int $user, string $method, string $route, array $params = array(), int $expected = 200 ): array {
	list( $status, $data ) = invite_call( $user, $method, $route, $params );
	invite_assert( $expected === $status, "{$method} {$route}: {$status} " . wp_json_encode( $data ) );
	return (array) $data;
}

/** The context of one request over HTTP, or the same as a cURL handle. */
function invite_handle( string $method, string $url, array $headers, ?array $body ): CurlHandle {
	$handle = curl_init( $url );
	if ( null !== $body ) {
		$headers[] = 'Content-Type: application/json';
		curl_setopt( $handle, CURLOPT_POSTFIELDS, (string) wp_json_encode( (object) $body ) );
	}
	curl_setopt_array(
		$handle,
		array(
			CURLOPT_CUSTOMREQUEST  => $method,
			CURLOPT_HTTPHEADER     => $headers,
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_HEADER         => true,
			CURLOPT_TIMEOUT        => 60,
		)
	);
	return $handle;
}

function invite_answer( CurlHandle $handle, string $raw ): array {
	$size    = curl_getinfo( $handle, CURLINFO_HEADER_SIZE );
	$head    = substr( $raw, 0, $size );
	$body    = substr( $raw, $size );
	$headers = array();
	$cookies = array();
	foreach ( explode( "\r\n", $head ) as $line ) {
		$pair = explode( ':', $line, 2 );
		if ( 2 !== count( $pair ) ) {
			continue;
		}
		$headers[ strtolower( $pair[0] ) ] = trim( $pair[1] );
		if ( 'set-cookie' === strtolower( $pair[0] ) && str_starts_with( trim( $pair[1] ), 'wordpress_logged_in_' ) ) {
			$cookies[] = strtok( trim( $pair[1] ), ';' );
		}
	}
	return array(
		'status'  => (int) curl_getinfo( $handle, CURLINFO_RESPONSE_CODE ),
		'headers' => $headers,
		'cookies' => $cookies,
		'body'    => $body,
		'data'    => json_decode( $body, true ),
	);
}

/** A visitor's request over HTTP. */
function invite_http( string $method, string $url, string $token = '', ?array $body = null, string $cookie = '' ): array {
	$headers = array_values( array_filter( array( '' === $token ? '' : "X-Free-Library-Invitation-Token: {$token}", '' === $cookie ? '' : "Cookie: {$cookie}" ) ) );
	$handle  = invite_handle( $method, $url, $headers, $body );
	$raw     = curl_exec( $handle );
	invite_assert( is_string( $raw ), "no answer from {$url}" );
	return invite_answer( $handle, $raw );
}

function invite_url( string $route ): string {
	return INVITE_SITE . '?rest_route=/free-library/v1' . $route;
}

wp_set_current_user( 0 );
do_action( 'rest_api_init' );
global $wpdb;
$table = "{$wpdb->prefix}free_library_invitations";
invite_assert( $table === $wpdb->get_var( "SHOW TABLES LIKE '{$table}'" ), 'activation makes the table' );
$admin = 1;
invite_assert( 'none' === get_option( 'free_library_host_adapter' ) && Free_Library_Invitations::available(), 'a new library can have invitations' );

update_option( 'permalink_structure', '/index.php/%postname%/' );
$GLOBALS['wp_rewrite']->init();
update_option( 'free_library_page_id', wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_name' => 'library', 'post_title' => 'Library', 'post_content' => '[free_library]' ) ) );
Free_Library_Router::instance()->init_rewrite();
flush_rewrite_rules( false );

// Off by default: no page, no list, nothing made.
invite_assert( 404 === invite_http( 'GET', INVITE_PAGE )['status'], 'switched off, there is no page' );
list( $status, $data ) = invite_call( $admin, 'POST', '/invitations', array( 'name' => 'Ada', 'role' => 'subscriber' ) );
invite_assert( 404 === $status && 'invitation_off' === $data['code'], 'switched off, nothing is made' );
$settings = invite_ok( $admin, 'GET', '/settings' );
invite_assert( false === ( $settings['values']['invitations_enabled'] ?? null ), 'the settings offer the switch' );
invite_ok( $admin, 'POST', '/settings', array( 'expected_revision' => $settings['revision'], 'changes' => array( 'invitations_enabled' => true ) ) );
wp_cache_flush();
invite_assert( Free_Library_Invitations::on(), 'the settings switch them on' );

$page = invite_http( 'GET', INVITE_PAGE );
invite_assert( str_contains( $page['body'], '"catalogue_url":' . wp_json_encode( substr( INVITE_PAGE, 0, -strlen( 'invited/' ) ) ) ), 'the page knows the way to the library' );
invite_assert( 200 === $page['status'] && str_contains( $page['body'], 'data-free-library-route="invited"' ) && str_contains( $page['body'], '"invited":true' ) && ! str_contains( $page['body'], '"shared":true' ), 'the page of the invitations is there: ' . $page['status'] );
invite_assert( 'no-referrer' === ( $page['headers']['referrer-policy'] ?? '' ) && str_contains( $page['headers']['x-robots-tag'] ?? '', 'noindex' ) && str_contains( $page['headers']['cache-control'] ?? '', 'no-cache' ), 'it tells nobody where it was opened' );

/** Make an invitation as the administrator. */
function invite_make( string $name = 'Ada', string $role = 'subscriber', string $email = '' ): array {
	return invite_ok( 1, 'POST', '/invitations', array( 'name' => $name, 'role' => $role, 'email' => $email ), 201 );
}

function invite_fields( string $login, array $more = array() ): array {
	return $more + array( 'login' => $login, 'email' => "{$login}@example.invalid", 'password' => 'twelve letters or more' );
}

function invite_accounts(): int {
	global $wpdb;
	return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->users}" );
}

function invite_row( int $id ): object {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}free_library_invitations WHERE id = %d", $id ) );
}

$other = wp_insert_user( array( 'user_login' => 'other', 'user_pass' => wp_generate_password( 32 ), 'user_email' => 'other@example.invalid', 'role' => 'editor' ) );
invite_assert( 403 === invite_call( $other, 'GET', '/invitations' )[0] && 401 === invite_call( 0, 'GET', '/invitations' )[0], 'only administrators see the list' );
foreach ( array( 'administrator', 'author' ) as $role ) {
	list( $status, $data ) = invite_call( $admin, 'POST', '/invitations', array( 'name' => 'Ada', 'role' => $role ) );
	invite_assert( 400 === $status && 'invitation_role' === $data['code'], "{$role} is refused" );
}

// The mail.
$mailed = invite_make( 'Ada', 'contributor', 'ada@example.invalid' );
wp_cache_delete( 'rehearsal_mail', 'options' );
$mail = get_option( 'rehearsal_mail' )[0] ?? array();
invite_assert( 'sent' === $mailed['mail'] && 'ada@example.invalid' === $mail['to'] && str_contains( $mail['message'], $mailed['url'] ) && INVITE_PAGE . '#' . $mailed['token'] === $mailed['url'], 'the invitation is mailed: ' . wp_json_encode( $mail ) );
echo 'EXAMPLE mail: ' . $mail['subject'] . ' / ' . str_replace( array( $mailed['token'], "\n" ), array( 'fi_…', '\n' ), $mail['message'] ) . "\n";
update_option( 'rehearsal_mail_fails', 1 );
$unmailed = invite_make( 'Ben', 'editor', 'ben@example.invalid' );
update_option( 'rehearsal_mail_fails', 0 );
invite_assert( 'failed' === $unmailed['mail'] && 'open' === $unmailed['state'] && false === invite_ok( $admin, 'GET', '/invitations' )['mail_works'], 'it stands when the mail fails' );

// Reading uses nothing up.
$read = invite_http( 'GET', invite_url( '/invitation' ), $mailed['token'] );
invite_assert( 200 === $read['status'] && 'Ada' === $read['data']['name'] && str_contains( $read['headers']['cache-control'] ?? '', 'no-store' ) && 'no-referrer' === ( $read['headers']['referrer-policy'] ?? '' ), 'the invitation is read: ' . $read['body'] );
invite_assert( 200 === invite_http( 'GET', invite_url( '/invitation' ), $mailed['token'] )['status'], 'and again' );
echo 'EXAMPLE GET /invitation: ' . $read['body'] . "\n";

// Every broken rule is named at once, and a token in the address counts for nothing.
$wrong = invite_http( 'POST', invite_url( '/invitation' ), $mailed['token'], array( 'login' => 'a b', 'email' => 'nobody', 'password' => 'short      ' ) );
invite_assert( 400 === $wrong['status'] && array( 'login', 'email', 'password' ) === array_keys( $wrong['data']['data']['fields'] ?? array() ), 'all rules are named: ' . $wrong['body'] );
echo 'EXAMPLE fields: ' . $wrong['body'] . "\n";
$taken = invite_http( 'POST', invite_url( '/invitation' ), $mailed['token'], invite_fields( 'other' ) );
invite_assert( 400 === $taken['status'] && array( 'login', 'email' ) === array_keys( $taken['data']['data']['fields'] ?? array() ), 'taken ones say so' );
// Asked inside WordPress, so that the server's log of addresses never holds it.
invite_assert( 410 === invite_call( 0, 'GET', '/invitation', array( 'token' => $mailed['token'] ) )[0], 'a token in the address is not read' );

// Accepting makes the account with its role and logs it in; a password keeps every character.
$password = ' it\'s "twelve" \\ and more ';
$accepted = invite_http( 'POST', invite_url( '/invitation' ), $mailed['token'], invite_fields( 'ada.l', array( 'password' => $password, 'display_name' => 'Ada L.' ) ) );
invite_assert( 200 === $accepted['status'] && $accepted['cookies'] && str_contains( (string) ( $accepted['data']['url'] ?? '' ), '/library/' ), 'it is accepted: ' . $accepted['body'] );
echo 'EXAMPLE POST /invitation: ' . $accepted['body'] . "\n";
wp_cache_flush();
$ada = get_user_by( 'login', 'ada.l' );
invite_assert( $ada && array( 'contributor' ) === $ada->roles && 'Ada L.' === $ada->display_name, 'the account has the role of the invitation' );
invite_assert( (int) invite_row( $mailed['id'] )->used_by === $ada->ID, 'the invitation is marked' );
$login = invite_handle( 'POST', INVITE_SITE . 'wp-login.php', array( 'Cookie: wordpress_test_cookie=WP%20Cookie%20check' ), null );
curl_setopt( $login, CURLOPT_POSTFIELDS, http_build_query( array( 'log' => 'ada.l', 'pwd' => $password ) ) );
invite_assert( array() !== invite_answer( $login, (string) curl_exec( $login ) )['cookies'], 'the login page takes the password as it was typed' );

// Somebody who is logged in already.
foreach ( array( 'GET', 'POST' ) as $method ) {
	$in = invite_http( $method, invite_url( '/invitation' ), $unmailed['token'], 'POST' === $method ? invite_fields( 'again' ) : null, $accepted['cookies'][0] );
	invite_assert( 409 === $in['status'] && 'invitation_logged_in' === $in['data']['code'], "{$method} with a login: {$in['status']} {$in['body']}" );
}

// Unknown, used, ended, over and resting answer exactly alike.
$ended = invite_make();
$gone  = invite_ok( $admin, 'DELETE', "/invitations/{$ended['id']}" );
invite_assert( 'ended' === $gone['state'], 'an open one ends' );
echo 'EXAMPLE DELETE /invitations/{id}: ' . wp_json_encode( $gone, JSON_UNESCAPED_SLASHES ) . "\n";
list( $status, $data ) = invite_call( $admin, 'DELETE', "/invitations/{$mailed['id']}" );
invite_assert( 409 === $status && 'invitation_used' === $data['code'], 'a used one cannot be ended' );
$past = invite_make();
$wpdb->update( $table, array( 'expires_at' => '2030-01-01 00:00:00' ), array( 'id' => $past['id'] ) );
$wpdb->update( $table, array( 'expires_at' => gmdate( 'Y-m-d H:i:s', time() - 60 ) ), array( 'id' => $past['id'] ) );
$second = wp_insert_user( array( 'user_login' => 'second', 'user_pass' => wp_generate_password( 32 ), 'user_email' => 'second@example.invalid', 'role' => 'administrator' ) );
$rest   = invite_ok( $second, 'POST', '/invitations', array( 'name' => 'Cleo', 'role' => 'subscriber' ), 201 );
( new WP_User( $second ) )->set_role( 'editor' );
$answers = array();
foreach ( array( 'unknown' => 'fi_' . str_repeat( 'A', 43 ), 'used' => $mailed['token'], 'ended' => $ended['token'], 'over' => $past['token'], 'resting' => $rest['token'] ) as $state => $token ) {
	foreach ( array( 'GET', 'POST' ) as $method ) {
		$answer = invite_http( $method, invite_url( '/invitation' ), $token, 'POST' === $method ? invite_fields( 'nobody' ) : null );
		$answers[ $method . ' ' . $answer['status'] . ' ' . $answer['body'] . ' ' . ( $answer['headers']['cache-control'] ?? '' ) ][] = $state;
	}
}
invite_assert( 2 === count( $answers ), 'all closed ones answer alike: ' . wp_json_encode( $answers ) );
echo 'EXAMPLE closed: ' . substr( (string) array_key_first( $answers ), 4 ) . "\n";
invite_assert( false === get_user_by( 'login', 'nobody' ), 'and none makes an account' );

/**
 * Send several acceptances at once.
 *
 * @param list<array{string,array<string,string>}> $asked Token and fields of each.
 * @return list<int> Their statuses in order of size.
 */
function invite_at_once( array $asked ): array {
	$multi   = curl_multi_init();
	$handles = array();
	foreach ( $asked as list( $token, $fields ) ) {
		$handle    = invite_handle( 'POST', invite_url( '/invitation' ), array( "X-Free-Library-Invitation-Token: {$token}" ), $fields );
		$handles[] = $handle;
		curl_multi_add_handle( $multi, $handle );
	}
	do {
		curl_multi_exec( $multi, $running );
		curl_multi_select( $multi, 1.0 );
	} while ( $running );
	$statuses = array_map( static fn( CurlHandle $handle ): int => invite_answer( $handle, (string) curl_multi_getcontent( $handle ) )['status'], $handles );
	sort( $statuses );
	wp_cache_flush();
	return $statuses;
}

// Two at once, with a hook that keeps the first one busy: one account.
update_option( 'rehearsal_hook', 'slow' );
for ( $round = 1; $round <= 5; $round++ ) {
	$one      = invite_make();
	$before   = invite_accounts();
	$statuses = invite_at_once( array( array( $one['token'], invite_fields( "twin{$round}a" ) ), array( $one['token'], invite_fields( "twin{$round}b" ) ) ) );
	invite_assert( array( 200, 410 ) === $statuses && invite_accounts() === $before + 1, "round {$round}: two at once make one account: " . wp_json_encode( $statuses ) );
	// Two invitations and one name: the second is told that it is taken.
	$before   = invite_accounts();
	$statuses = invite_at_once( array( array( invite_make()['token'], invite_fields( "same{$round}" ) ), array( invite_make()['token'], invite_fields( "same{$round}" ) ) ) );
	invite_assert( array( 200, 400 ) === $statuses && invite_accounts() === $before + 1, "round {$round}: one name at once is given once: " . wp_json_encode( $statuses ) );
}
update_option( 'rehearsal_hook', '' );
// Thirty guesses at once count as thirty.
$one      = invite_make();
$statuses = invite_at_once( array_fill( 0, 30, array( $one['token'], invite_fields( 'other', array( 'password' => '' ) ) ) ) );
invite_assert( 19 === count( array_keys( $statuses, 400, true ) ) && 11 === count( array_keys( $statuses, 410, true ) ), 'guesses at once are counted: ' . wp_json_encode( $statuses ) );

// A hook that misbehaves leaves neither the account nor the mark.
foreach ( array( 'promote', 'commit', 'throw', 'commit and throw', 'throw early', 'rename and throw', 'blind and throw' ) as $hook ) {
	update_option( 'rehearsal_hook', $hook );
	$one    = invite_make();
	$before = invite_accounts();
	$login  = 'bad-' . str_replace( ' ', '-', $hook );
	$answer = invite_http( 'POST', invite_url( '/invitation' ), $one['token'], invite_fields( $login ) );
	wp_cache_flush();
	invite_assert( 503 === $answer['status'] && ! $answer['cookies'], "{$hook}: refused: {$answer['status']} {$answer['body']}" );
	invite_assert( invite_accounts() === $before && false === get_user_by( 'login', $login ) && false === get_user_by( 'login', "renamed-{$login}" ), "{$hook}: no account stays" );
	invite_assert( false !== get_user_by( 'login', 'other' ), "{$hook}: nobody else's account goes" );
	invite_assert( null === invite_row( $one['id'] )->used_at, "{$hook}: the invitation is still open" );
	invite_assert( 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->usermeta} m LEFT JOIN {$wpdb->users} u ON u.ID = m.user_id WHERE u.ID IS NULL" ), "{$hook}: nothing of it stays" );
}
update_option( 'rehearsal_hook', '' );

// JSON that is no object is refused like any other wrong body.
foreach ( array( '"hello"', '7', 'true', '"' ) as $raw ) {
	$handle = invite_handle( 'POST', invite_url( '/invitation' ), array( "X-Free-Library-Invitation-Token: {$one['token']}" ), array() );
	curl_setopt( $handle, CURLOPT_POSTFIELDS, $raw );
	$answer = invite_answer( $handle, (string) curl_exec( $handle ) );
	invite_assert( 400 === $answer['status'], "body {$raw}: {$answer['status']} {$answer['body']}" );
}
invite_assert( false !== has_action( 'free_library_daily_gc', array( 'Free_Library_Invitations', 'purge' ) ), 'old ones go every day' );

// Whoever tries names and addresses to learn who has an account ends the invitation.
$one = invite_make();
for ( $try = 1; $try <= 20; $try++ ) {
	$answer = invite_http( 'POST', invite_url( '/invitation' ), $one['token'], invite_fields( "nobody{$try}", array( 'email' => 'other@example.invalid', 'password' => '' ) ) );
	invite_assert( ( $try < 20 ? 400 : 410 ) === $answer['status'], "try {$try}: {$answer['status']}" );
}
invite_assert( null !== invite_row( $one['id'] )->ended_at && 410 === invite_http( 'POST', invite_url( '/invitation' ), $one['token'], invite_fields( 'honest' ) )['status'], 'guessing ends it' );
$one = invite_make();
for ( $try = 1; $try <= 25; $try++ ) {
	invite_http( 'POST', invite_url( '/invitation' ), $one['token'], invite_fields( 'short', array( 'password' => 'short' ) ) );
}
invite_assert( null === invite_row( $one['id'] )->ended_at, 'other mistakes do not' );

$made = array_map( 'intval', $wpdb->get_col( "SELECT used_by FROM {$table} WHERE used_by IS NOT NULL" ) );
foreach ( $made as $user ) {
	invite_assert( 1 === count( get_userdata( $user )->roles ) && ! user_can( $user, 'manage_options' ), 'no invitation made an administrator' );
}

// The agent tool, over HTTP with a password of its own.
list( $app ) = WP_Application_Passwords::create_new_application_password( $admin, array( 'name' => 'rehearsal' ) );
function invite_mcp( string $app, string $method, array $params ): array {
	$handle = invite_handle( 'POST', invite_url( '/mcp' ), array( 'Authorization: Basic ' . base64_encode( "rehearsal_admin:{$app}" ), 'Accept: application/json, text/event-stream' ), array( 'jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => (object) $params ) );
	$answer = invite_answer( $handle, (string) curl_exec( $handle ) );
	invite_assert( 200 === $answer['status'], "{$method}: {$answer['status']} {$answer['body']}" );
	return (array) $answer['data']['result'];
}
function invite_tool( string $app, array $arguments ): array {
	$result = invite_mcp( $app, 'tools/call', array( 'name' => 'library_invitations', 'arguments' => (object) $arguments ) );
	invite_assert( empty( $result['isError'] ), 'tool: ' . wp_json_encode( $result ) );
	return (array) json_decode( $result['content'][0]['text'], true );
}
$names = array_column( invite_mcp( $app, 'tools/list', array() )['tools'], 'name' );
invite_assert( in_array( 'library_invitations', $names, true ), 'the tool is listed' );
$created = invite_tool( $app, array( 'action' => 'create', 'name' => 'Dina', 'role' => 'editor' ) );
invite_assert( str_starts_with( (string) $created['url'], INVITE_PAGE . '#fi_' ) && ! isset( $created['invitation']['token'] ) && ! isset( $created['invitation']['url'] ), 'the tool answers the address once' );
$created['url'] = INVITE_PAGE . '#fi_…';
echo 'EXAMPLE tool create: ' . wp_json_encode( $created, JSON_UNESCAPED_SLASHES ) . "\n";
$preview = invite_tool( $app, array( 'action' => 'end', 'invitation' => $created['invitation']['id'], 'dry_run' => true ) );
echo 'EXAMPLE tool preview: ' . wp_json_encode( $preview ) . "\n";
foreach ( array( array( 'name' => ' ', 'role' => 'editor' ), array( 'name' => 'Dina', 'role' => 'editor', 'email' => 'dina' ) ) as $wrong ) {
	$refused = invite_mcp( $app, 'tools/call', array( 'name' => 'library_invitations', 'arguments' => (object) ( $wrong + array( 'action' => 'create', 'dry_run' => true ) ) ) );
	invite_assert( ! empty( $refused['isError'] ), 'a preview refuses what would be refused: ' . wp_json_encode( $refused ) );
}
$listed = invite_tool( $app, array( 'action' => 'list', 'per_page' => 2 ) );
invite_assert( ! str_contains( (string) wp_json_encode( $listed ), 'fi_' ), 'the list holds no token' );
echo 'EXAMPLE tool list: ' . wp_json_encode( $listed, JSON_UNESCAPED_SLASHES ) . "\n";
echo 'EXAMPLE tool end: ' . wp_json_encode( invite_tool( $app, array( 'action' => 'end', 'invitation' => $created['invitation']['id'] ) ), JSON_UNESCAPED_SLASHES ) . "\n";

// The examples of the routes.
$example          = invite_make( 'Eve', 'subscriber' );
$example['token'] = 'fi_…';
$example['url']   = INVITE_PAGE . '#fi_…';
echo 'EXAMPLE POST /invitations: ' . wp_json_encode( $example, JSON_UNESCAPED_SLASHES ) . "\n";
$list = invite_ok( $admin, 'GET', '/invitations', array( 'per_page' => 2, 'page' => 2 ) );
invite_assert( 2 === count( $list['invitations'] ) && 2 === $list['page'], 'the list has pages' );
echo 'EXAMPLE GET /invitations: ' . wp_json_encode( $list, JSON_UNESCAPED_SLASHES ) . "\n";

// What became of a share notice.
update_option( 'rehearsal_unapproved', array() );
list( $status, $item ) = invite_call( $admin, 'POST', '/items', array( 'title' => 'Zephyr', 'status' => 'publish', 'visibility' => 'private', 'item_type' => 'book' ) );
invite_assert( $status < 300, 'an item is made' );
$friend = wp_insert_user( array( 'user_login' => 'friend', 'user_pass' => wp_generate_password( 32 ), 'user_email' => 'friend@example.invalid', 'role' => 'subscriber' ) );
invite_ok( $admin, 'POST', "/items/{$item['id']}/share", array( 'user_ids' => array( $friend ) ) );
$notice = static fn(): ?string => invite_ok( 1, 'GET', "/items/{$item['id']}/share" )['shared_users'][0]['notice'];
invite_assert( 'waiting' === $notice(), 'a notice waits' );
$outbox = "{$wpdb->prefix}free_library_share_notifications";
$run    = static function () use ( $wpdb, $outbox ): void {
	$wpdb->query( "UPDATE {$outbox} SET next_attempt_at = '2020-01-01 00:00:00'" );
	do_action( 'free_library_process_share_notifications' );
};
update_option( 'rehearsal_mail_fails', 1 );
for ( $attempt = 1; $attempt <= 5; $attempt++ ) {
	$run();
}
invite_assert( 'failed' === $notice(), 'a notice that did not arrive is shown: ' . wp_json_encode( $wpdb->get_results( "SELECT * FROM {$outbox}" ) ) );
update_option( 'rehearsal_mail_fails', 0 );
$wpdb->query( "UPDATE {$outbox} SET state = 'pending', attempts = 0" );
$run();
invite_assert( 'sent' === $notice(), 'a notice that left is shown' );
echo 'EXAMPLE share: ' . wp_json_encode( invite_ok( 1, 'GET', "/items/{$item['id']}/share" ), JSON_UNESCAPED_SLASHES ) . "\n";
list( $status, $collection ) = invite_call( $admin, 'POST', '/collections', array( 'title' => 'Shelf', 'visibility' => 'private' ) );
invite_ok( $admin, 'POST', "/collections/{$collection['id']}/share", array( 'user_ids' => array( $friend ) ) );
invite_assert( 'waiting' === invite_ok( 1, 'GET', "/collections/{$collection['id']}/share" )['shared_users'][0]['notice'], 'collections say it too' );

// Names and addresses are exported and erased, also without an account.
invite_make( 'Fay', 'subscriber', 'fay@example.invalid' );
$export = Free_Library_Privacy_Service::export_invitations( 'fay@example.invalid', 1 );
invite_assert( 1 === count( $export['data'] ) && ! str_contains( (string) wp_json_encode( $export ), 'token' ), 'an address is exported' );
invite_assert( true === Free_Library_Privacy_Service::erase_invitations( 'fay@example.invalid' )['items_removed'], 'and erased' );
invite_assert( array() === Free_Library_Privacy_Service::export_invitations( 'fay@example.invalid', 1 )['data'], 'it is gone' );
$own = Free_Library_Privacy_Service::export_invitations( 'admin@example.invalid', 1 );
invite_assert( count( $own['data'] ) > 5, 'the maker has their own' );

// No token is in any table but those of this rehearsal's mail, nor in the debug log.
foreach ( $wpdb->get_col( 'SHOW TABLES' ) as $name ) {
	foreach ( $wpdb->get_results( "SELECT * FROM `{$name}`", ARRAY_A ) as $row ) {
		if ( 'rehearsal_mail' === ( $row['option_name'] ?? '' ) ) {
			continue;
		}
		invite_assert( 1 !== preg_match( '/fi_[A-Za-z0-9_-]{43}/', implode( ' ', array_map( 'strval', $row ) ) ), "a token is in {$name}: " . wp_json_encode( $row ) );
	}
}
$debug = (string) @file_get_contents( WP_CONTENT_DIR . '/debug.log' );
invite_assert( 1 !== preg_match( '/fi_[A-Za-z0-9_-]{43}/', $debug ), 'no token is in the debug log' );

// Old ones go.
$old = invite_make();
$wpdb->update( $table, array( 'ended_at' => '2020-01-01 00:00:00' ), array( 'id' => $old['id'] ) );
do_action( 'free_library_process_share_notifications' );
invite_assert( 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE id = {$old['id']}" ), 'ninety days after, they are deleted' );

// Where BuddyPress is active there is nothing, whatever the setting says.
$open = invite_make();
touch( WP_CONTENT_DIR . '/rehearsal-buddypress' );
invite_assert( 404 === invite_http( 'GET', invite_url( '/invitation' ), $open['token'] )['status'], 'BuddyPress: no public route' );
invite_assert( 404 === invite_http( 'POST', invite_url( '/invitation' ), $open['token'], invite_fields( 'bp' ) )['status'], 'BuddyPress: no acceptance' );
$handle = invite_handle( 'GET', invite_url( '/invitations' ), array( 'Authorization: Basic ' . base64_encode( "rehearsal_admin:{$app}" ) ), null );
invite_assert( 404 === invite_answer( $handle, (string) curl_exec( $handle ) )['status'], 'BuddyPress: no list' );
invite_assert( 404 === invite_http( 'GET', INVITE_PAGE )['status'], 'BuddyPress: no page' );
invite_assert( ! in_array( 'library_invitations', array_column( invite_mcp( $app, 'tools/list', array() )['tools'], 'name' ), true ), 'BuddyPress: no tool' );
$handle   = invite_handle( 'GET', invite_url( '/settings' ), array( 'Authorization: Basic ' . base64_encode( "rehearsal_admin:{$app}" ) ), null );
$settings = invite_answer( $handle, (string) curl_exec( $handle ) );
invite_assert( 200 === $settings['status'] && ! array_key_exists( 'invitations_enabled', $settings['data']['values'] ), 'BuddyPress: no setting' );
$handle = invite_handle( 'POST', invite_url( '/settings' ), array( 'Authorization: Basic ' . base64_encode( "rehearsal_admin:{$app}" ) ), array( 'expected_revision' => $settings['data']['revision'], 'changes' => array( 'invitations_enabled' => true ) ) );
$write  = invite_answer( $handle, (string) curl_exec( $handle ) );
invite_assert( 400 === $write['status'] && 'invalid_settings_field' === $write['data']['code'], 'BuddyPress: the setting is unknown: ' . $write['body'] );
unlink( WP_CONTENT_DIR . '/rehearsal-buddypress' );

// A site that upgrades gets the table.
$wpdb->query( "DROP TABLE {$table}" );
update_option( 'free_library_version', '1.7.193' );
$outcome = Free_Library::instance()->upgrade_now();
invite_assert( 'upgraded' === $outcome, 'the upgrade ends well: ' . $outcome );
invite_assert( $table === $wpdb->get_var( "SHOW TABLES LIKE '{$table}'" ), 'an upgrade makes the table' );

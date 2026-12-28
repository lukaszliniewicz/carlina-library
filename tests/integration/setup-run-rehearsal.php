<?php
/**
 * The setup in one go on a real WordPress and MariaDB. Run by
 * run-setup-run-rehearsal.sh.
 *
 * Without arguments it is the rehearsal. Each scenario gets a new site and a
 * process of its own (`install`, then `scenario`), and a run that is broken off
 * is a process that ends in the middle (`break`).
 *
 * @package FreeLibrary
 */

$_SERVER['HTTP_HOST']       = 'wordpress';
$_SERVER['REQUEST_URI']     = '/';
$_SERVER['SERVER_PROTOCOL'] = 'HTTP/1.1';

/** Stop with one message when a condition does not hold. */
function setup_assert( $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

/** Run this file again with other arguments and return how it ended. */
function setup_child( string ...$arguments ): int {
	passthru( implode( ' ', array_map( 'escapeshellarg', array_merge( array( PHP_BINARY, __FILE__ ), $arguments ) ) ), $status );
	return $status;
}

const SETUP_SITE  = 'http://wordpress/';
const SETUP_ORG   = array(
	'type'     => 'organization_library',
	'name'     => 'The Library',
	'summary'  => 'What we have.',
	'audience' => 'everyone',
);
/**
 * Where a run is broken off: before the next write once the journal has reached
 * a status for the given time. `details`: before the journal holds anything.
 */
const SETUP_BREAKS = array(
	'details'               => 'begun',
	'previewed:1'           => 'begun',
	'confirmation_issued:1' => 'begun',
	'awaiting_next_step:1'  => 'begun',
	'confirmation_issued:2' => 'begun',
	'awaiting_next_step:2'  => 'begun',
	'confirmation_issued:3' => 'begun',
	'awaiting_next_step:3'  => 'begun',
	// In the middle of a stage: only the advanced screen can settle it.
	'applying:2'            => 'stuck',
);

$mode = $argv[1] ?? '';
if ( '' === $mode ) {
	foreach ( array( 'vault', 'organisation' ) as $scenario ) {
		setup_assert( 0 === setup_child( 'install' ) && 0 === setup_child( 'scenario', $scenario ), "scenario {$scenario}" );
	}
	foreach ( SETUP_BREAKS as $break => $expected ) {
		setup_assert( 0 === setup_child( 'install' ), 'a new site' );
		$status = setup_child( 'break', $break );
		setup_assert( 42 === $status, "the run is broken off at {$break} (ended with {$status})" );
		setup_assert( 0 === setup_child( 'resume', $expected, $break ), "after the break at {$break}" );
	}
	exit;
}

if ( 'install' === $mode ) {
	define( 'WP_INSTALLING', true );
}
require '/var/www/html/wp-load.php';

if ( 'install' === $mode ) {
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
	foreach ( $wpdb->get_col( 'SHOW TABLES' ) as $table ) {
		$wpdb->query( "DROP TABLE `{$table}`" );
	}
	wp_cache_flush();
	wp_install( 'Setup rehearsal', 'rehearsal_admin', 'admin@example.invalid', false, '', wp_generate_password( 32 ) );
	setup_assert( null === activate_plugin( 'free-library/free-library.php' ), 'the plugin is activated' );
	exit;
}

/** Everything the setup may write, to prove that a refusal wrote none of it. */
function setup_snapshot(): string {
	global $wpdb;
	return (string) wp_json_encode(
		array(
			$wpdb->get_results( "SELECT option_name, option_value FROM {$wpdb->options} WHERE (option_name LIKE 'free\_library\_%' AND option_name NOT LIKE '%rate%' AND option_name <> 'free_library_needs_flush') OR option_name = '{$wpdb->prefix}user_roles' ORDER BY option_name", ARRAY_A ),
			$wpdb->get_results( "SELECT ID, post_title, post_status, post_content FROM {$wpdb->posts} WHERE post_type = 'page' ORDER BY ID", ARRAY_A ),
		)
	);
}

function setup_standing(): array {
	wp_cache_flush();
	wp_set_current_user( 1 );
	$status = Free_Library_Setup_Run::status();
	setup_assert( ! is_wp_error( $status ), 'the standing is readable' );
	return $status;
}

function setup_page( string $title, string $content = '[free_library]' ): int {
	return (int) wp_insert_post(
		array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => $title,
			'post_content' => $content,
		)
	);
}

if ( 'assert-open' === $mode ) {
	setup_assert( 'open' === setup_standing()['status'] && false === get_option( 'free_library_setup_adoption_journal' ), 'a refusal and a dry run leave the setup open' );
	exit;
}
if ( 'assert-circle' === $mode ) {
	$standing = setup_standing();
	setup_assert( 'finished' === $standing['status'] && 'private_circle' === $standing['type'] && 'Our shelf' === $standing['name'] && 'readers_sign_in' === $standing['audience'] && ! empty( $standing['page']['url'] ), 'the circle is set up: ' . wp_json_encode( $standing ) );
	exit;
}

if ( 'break' === $mode ) {
	list( $wanted, $time ) = array_pad( explode( ':', $argv[2] ), 2, '1' );
	add_filter(
		'query',
		static function ( $sql ) use ( $wanted, $time ) {
			static $busy = false, $last = '', $reached = 0;
			if ( $busy || ! preg_match( '/^\s*(INSERT|UPDATE|DELETE|REPLACE)\b/i', $sql ) ) {
				return $sql;
			}
			if ( 'details' === $wanted ) {
				if ( str_contains( $sql, 'free_library_setup_adoption_journal' ) ) {
					exit( 42 );
				}
				return $sql;
			}
			$busy    = true;
			$journal = Free_Library_Setup_Adoption_Service::status();
			$busy    = false;
			$status  = is_wp_error( $journal ) ? '' : (string) ( $journal['active_operation']['status'] ?? '' );
			if ( $status !== $last && $status === $wanted ) {
				++$reached;
			}
			$last = $status;
			if ( $status === $wanted && $reached === (int) $time ) {
				exit( 42 );
			}
			return $sql;
		}
	);
	wp_set_current_user( 1 );
	$result = Free_Library_Setup_Run::run( SETUP_ORG, 1 );
	setup_assert( false, 'the run was not broken off: ' . wp_json_encode( is_wp_error( $result ) ? $result->get_error_code() : $result ) );
}

if ( 'resume' === $mode ) {
	list( , , $expected, $break ) = $argv;
	$standing = setup_standing();
	setup_assert( $expected === $standing['status'], "{$break}: the setup is {$standing['status']}, not {$expected}" );
	$before = setup_snapshot();
	$result = Free_Library_Setup_Run::run( SETUP_ORG, 1 );
	if ( 'stuck' === $expected ) {
		setup_assert( is_wp_error( $result ) && 'free_library_setup_stuck' === $result->get_error_code(), "{$break}: a stuck setup is refused" );
		setup_assert( setup_snapshot() === $before, "{$break}: and nothing is written" );
	} else {
		setup_assert( ! is_wp_error( $result ), "{$break}: the second run completes: " . ( is_wp_error( $result ) ? $result->get_error_code() . ' ' . $result->get_error_message() : '' ) );
		setup_assert( 'finished' === $result['status'] && 'finished' === setup_standing()['status'], "{$break}: finished" );
		setup_assert( 1 === count( get_posts( array( 'post_type' => 'page', 'post_status' => 'publish', 's' => '[free_library]' ) ) ), "{$break}: there is one catalogue page" );
	}
	echo "Broken off at {$break}: {$expected}, as expected.\n";
	exit;
}

setup_assert( 'scenario' === $mode, 'a known mode' );
$scenario = $argv[2];
update_option( 'permalink_structure', '/index.php/%postname%/' );
$GLOBALS['wp_rewrite']->init();

/** One request over HTTP. */
function setup_http( string $method, string $route, string $auth = '', ?array $body = null ): array {
	$headers = array( 'Accept: application/json, text/event-stream' );
	if ( '' !== $auth ) {
		$headers[] = 'Authorization: Basic ' . base64_encode( $auth );
	}
	$handle = curl_init( SETUP_SITE . '?rest_route=/free-library/v1' . $route );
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
			CURLOPT_TIMEOUT        => 120,
		)
	);
	$raw = curl_exec( $handle );
	setup_assert( is_string( $raw ), "no answer from {$route}" );
	wp_cache_flush();
	return array( (int) curl_getinfo( $handle, CURLINFO_RESPONSE_CODE ), json_decode( $raw, true ), $raw );
}

/** An application password of somebody, as `login:password`. */
function setup_login( int $user ): string {
	list( $password ) = WP_Application_Passwords::create_new_application_password( $user, array( 'name' => 'rehearsal' ) );
	return get_userdata( $user )->user_login . ':' . $password;
}

function setup_mcp( string $auth, string $method, array $params ): array {
	list( $status, $data, $raw ) = setup_http( 'POST', '/mcp', $auth, array( 'jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => (object) $params ) );
	setup_assert( 200 === $status, "{$method}: {$status} {$raw}" );
	return (array) ( $data['result'] ?? $data );
}

function setup_tool( string $auth, array $arguments ): array {
	$result = setup_mcp( $auth, 'tools/call', array( 'name' => 'library_setup', 'arguments' => (object) $arguments ) );
	return array( ! empty( $result['isError'] ), (string) ( $result['content'][0]['text'] ?? wp_json_encode( $result ) ) );
}

function setup_listed( string $auth ): bool {
	return in_array( 'library_setup', array_column( setup_mcp( $auth, 'tools/list', array() )['tools'] ?? array(), 'name' ), true );
}

$admin      = setup_login( 1 );
$subscriber = setup_login( (int) wp_create_user( 'rehearsal_reader', wp_generate_password( 24 ), 'reader@example.invalid' ) );

if ( 'vault' === $scenario ) {
	list( $status, $open, $raw ) = setup_http( 'GET', '/setup/run', $admin );
	setup_assert( 200 === $status && 'open' === $open['status'] && null === $open['type'] && null === $open['page'] && ! empty( $open['choices']['roles']['personal_vault'] ), "a new site is open: {$raw}" );
	echo 'EXAMPLE GET open: ' . wp_json_encode( $open ) . "\n";
	$plain  = setup_page( 'Plain', 'No catalogue here.' );
	$before = setup_snapshot();
	$org    = SETUP_ORG;
	unset( $org['audience'] );
	$vault    = array(
		'type' => 'personal_vault',
		'name' => 'My books',
	);
	$refusals = array(
		'invalid name'              => array( array( 'name' => 'see https://example.org' ) + $vault, 'name' ),
		'unknown role'              => array( $vault + array( 'roles' => array( 'owner' => 'nobody' ) ), 'roles' ),
		'the same role twice'       => array( SETUP_ORG + array( 'roles' => array( 'managers' => 'editor', 'members' => 'editor' ) ), 'roles' ),
		'missing audience'          => array( $org, 'audience' ),
		'page that is no candidate' => array( $vault + array( 'page' => $plain ), 'page' ),
		'unknown field'             => array( $vault + array( 'sources' => 'x' ), 'sources' ),
	);
	foreach ( $refusals as $label => list( $answers, $field ) ) {
		list( $status, $data, $raw ) = setup_http( 'POST', '/setup/run', $admin, $answers );
		setup_assert( 400 === $status && 'free_library_setup_invalid_answer' === ( $data['code'] ?? '' ) && $field === ( $data['data']['field'] ?? '' ), "{$label}: {$status} {$raw}" );
		echo "EXAMPLE refusal ({$label}): {$raw}\n";
	}
	foreach ( array( '' => 401, $subscriber => 403 ) as $auth => $expected ) {
		foreach ( array( 'GET', 'POST' ) as $method ) {
			list( $status, , $raw ) = setup_http( $method, '/setup/run', (string) $auth, 'POST' === $method ? $vault : null );
			setup_assert( $expected === $status, "{$method} without the right: {$status} {$raw}" );
		}
	}
	list( $status, , $raw ) = setup_http( 'POST', '/mcp', $subscriber, array( 'jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => array( 'name' => 'library_setup', 'arguments' => array( 'action' => 'run' ) + $vault ) ) );
	setup_assert( 403 === $status, "a subscriber has no agent tools: {$status} {$raw}" );
	setup_assert( setup_snapshot() === $before, 'no refusal wrote anything' );

	list( $status, $done, $raw ) = setup_http( 'POST', '/setup/run', $admin, $vault );
	setup_assert( 200 === $status && 'finished' === $done['status'] && 'members' === $done['audience'] && 'My books' === $done['name'] && ! empty( $done['page']['id'] ), "a name is enough for a vault: {$status} {$raw}" );
	echo "EXAMPLE POST: {$raw}\n";
	setup_assert( 'off' === get_option( 'free_library_comments' ) && (int) get_option( 'free_library_page_id' ) === $done['page']['id'], 'comments are off and the page is the catalogue' );
	$before                      = setup_snapshot();
	list( $status, $data, $raw ) = setup_http( 'POST', '/setup/run', $admin, $vault );
	setup_assert( 409 === $status && 'free_library_setup_finished' === $data['code'] && setup_snapshot() === $before, "a second run is refused and changes nothing: {$status} {$raw}" );
	echo "EXAMPLE refusal (finished): {$raw}\n";
	list( , , $raw ) = setup_http( 'GET', '/setup/run', $admin );
	echo "EXAMPLE GET finished: {$raw}\n";
	setup_assert( ! setup_listed( $admin ), 'the tool is gone' );
}

if ( 'organisation' === $scenario ) {
	setup_page( 'First shelf' );
	$chosen = setup_page( 'Second shelf' );
	setup_assert( setup_listed( $admin ), 'the tool is listed while the setup is open' );
	list( $error, $text ) = setup_tool( $admin, array( 'action' => 'status' ) );
	setup_assert( ! $error && str_contains( $text, 'open' ), "status: {$text}" );
	$answers = SETUP_ORG + array( 'page' => $chosen );
	$before  = setup_snapshot();
	list( $error, $text ) = setup_tool( $admin, array( 'action' => 'run', 'dry_run' => true ) + $answers );
	setup_assert( ! $error && str_contains( $text, 'administrators' ), "dry run: {$text}" );
	echo "EXAMPLE tool dry run: {$text}\n";
	list( $error, $text ) = setup_tool( $admin, array( 'action' => 'run', 'dry_run' => true, 'page' => 99999 ) + $answers );
	setup_assert( $error, "a dry run says what would be refused: {$text}" );
	echo "EXAMPLE tool refusal: {$text}\n";
	setup_assert( setup_snapshot() === $before, 'a dry run writes nothing' );
	list( $error, $text ) = setup_tool( $admin, array( 'action' => 'run' ) + $answers );
	setup_assert( ! $error && str_contains( $text, 'library_sources' ), "run: {$text}" );
	echo "EXAMPLE tool run: {$text}\n";
	$standing = setup_standing();
	setup_assert( 'finished' === $standing['status'] && $chosen === $standing['page']['id'] && 'everyone' === $standing['audience'], 'the chosen page is the catalogue: ' . wp_json_encode( $standing ) );
	setup_assert( ! setup_listed( $admin ), 'the tool is gone' );
}

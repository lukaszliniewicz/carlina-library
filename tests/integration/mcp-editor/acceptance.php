<?php
/**
 * Native HTTPS acceptance checks for the disposable MCP editor fixture.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	fwrite( STDERR, "BLOCKED mcp_editor.preflight wordpress_bootstrap_required\n" );
	exit( 2 );
}

$fixture_origin = file_get_contents( '/run/mcp-editor-runtime/origin' );
$fixture_origin = is_string( $fixture_origin ) ? trim( $fixture_origin ) : '';
$origin_parts   = wp_parse_url( $fixture_origin );
$isolated_cli   = defined( 'WP_CLI' ) && true === WP_CLI && function_exists( 'posix_geteuid' )
	&& 33 === posix_geteuid() && defined( 'DB_NAME' ) && 'mcp_editor' === DB_NAME
	&& is_array( $origin_parts ) && 'https' === ( $origin_parts['scheme'] ?? '' )
	&& 'localhost' === ( $origin_parts['host'] ?? '' ) && isset( $origin_parts['port'] )
	&& (int) $origin_parts['port'] > 1024 && (int) $origin_parts['port'] <= 65535
	&& 0 === count( array_intersect( array( 'path', 'query', 'fragment', 'user', 'pass' ), array_keys( $origin_parts ) ) )
	&& (string) getenv( 'MCP_EDITOR_PORT' ) === (string) $origin_parts['port']
	&& '/var/www/html/wp-content/plugins/free-library' === realpath( WP_PLUGIN_DIR . '/free-library' )
	&& is_file( WP_PLUGIN_DIR . '/free-library/free-library.php' )
	&& ! is_writable( WP_PLUGIN_DIR . '/free-library' )
	&& realpath( '/qualification/acceptance.php' ) === '/qualification/acceptance.php'
	&& is_readable( '/run/mcp-editor-runtime/ca.pem' );
if ( ! $isolated_cli ) {
	fwrite( STDERR, "BLOCKED mcp_editor.preflight isolated_cli_required\n" );
	exit( 2 );
}
$GLOBALS['mcp_editor_origin'] = $fixture_origin;

$_SERVER['HTTPS']                 = 'on';
$_SERVER['SERVER_PORT']           = '443';
$GLOBALS['mcp_editor_assertions'] = 0;
$GLOBALS['mcp_editor_request_id'] = 10;
$GLOBALS['mcp_editor_effects']    = array(
	'database_writes' => 0,
	'locks'           => 0,
	'provider_http'   => 0,
);

/**
 * Record one fixed-label fixture assertion.
 *
 * @param bool   $condition Assertion result.
 * @param string $label Safe assertion label.
 * @return void
 */
function mcp_editor_assert( $condition, $label ) {
	if ( ! $condition ) {
		fwrite( STDERR, 'FAIL mcp_editor.assert ' . esc_html( sanitize_key( $label ) ) . "=0\n" );
		exit( 1 );
	}
	++$GLOBALS['mcp_editor_assertions'];
	printf( "PASS mcp_editor.assert %s=1\n", esc_html( sanitize_key( $label ) ) );
}

/**
 * Make one verified HTTPS request to the isolated WordPress fixture.
 *
 * @param string       $method HTTP method.
 * @param string       $path Request path.
 * @param array|null   $credentials Optional Basic credentials.
 * @param mixed        $payload Optional JSON payload.
 * @param array<mixed> $extra_headers Additional request headers.
 * @return array<string,mixed> Status, headers, raw body, and decoded JSON.
 */
function mcp_editor_http( $method, $path, $credentials = null, $payload = null, array $extra_headers = array() ) {
	$port = (int) getenv( 'MCP_EDITOR_PORT' );
	if ( $port < 1 || ! function_exists( 'curl_init' ) ) {
		return array(
			'status'  => 0,
			'headers' => array(),
			'body'    => '',
			'json'    => null,
		);
	}
	$headers         = array();
	$http_header     = static function ( $handle, $line ) use ( &$headers ) {
		unset( $handle );
		$separator = strpos( $line, ':' );
		if ( false !== $separator ) {
			$name             = strtolower( trim( substr( $line, 0, $separator ) ) );
			$headers[ $name ] = trim( substr( $line, $separator + 1 ) );
		}
		return strlen( $line );
	};
	$request_headers = array_merge( array( 'Accept: application/json' ), $extra_headers );
	if ( null !== $payload ) {
		$request_headers[] = 'Content-Type: application/json';
	}
	$curl = curl_init( 'https://localhost:' . $port . $path );
	curl_setopt_array(
		$curl,
		array(
			CURLOPT_CUSTOMREQUEST  => strtoupper( $method ),
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_HEADERFUNCTION => $http_header,
			CURLOPT_CONNECT_TO     => array( 'localhost:' . $port . ':wordpress:443' ),
			CURLOPT_CAINFO         => '/run/mcp-editor-runtime/ca.pem',
			CURLOPT_SSL_VERIFYPEER => true,
			CURLOPT_SSL_VERIFYHOST => 2,
			CURLOPT_FOLLOWLOCATION => false,
			CURLOPT_PROXY          => '',
			CURLOPT_NOPROXY        => '*',
			CURLOPT_CONNECTTIMEOUT => 10,
			CURLOPT_TIMEOUT        => 30,
			CURLOPT_NOSIGNAL       => true,
			CURLOPT_HTTPHEADER     => $request_headers,
		)
	);
	if ( null !== $payload ) {
		$body = wp_json_encode( $payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		if ( is_string( $body ) ) {
			curl_setopt( $curl, CURLOPT_POSTFIELDS, $body );
		}
	}
	if ( is_array( $credentials ) ) {
		curl_setopt( $curl, CURLOPT_HTTPAUTH, CURLAUTH_BASIC );
		curl_setopt( $curl, CURLOPT_USERPWD, $credentials['login'] . ':' . $credentials['password'] );
	}
	$response_body = curl_exec( $curl );
	$status        = (int) curl_getinfo( $curl, CURLINFO_RESPONSE_CODE );
	$response_body = is_string( $response_body ) ? $response_body : '';
	$response_json = json_decode( $response_body, true );
	return array(
		'status'  => $status,
		'headers' => $headers,
		'body'    => $response_body,
		'json'    => JSON_ERROR_NONE === json_last_error() ? $response_json : null,
	);
}

/**
 * Send one legacy MCP JSON-RPC request with the fixture's canonical Origin.
 *
 * @param string|null  $login Optional application-password user login.
 * @param string|null  $password Optional application password.
 * @param string       $method JSON-RPC method.
 * @param array<mixed> $params JSON-RPC parameters.
 * @param array<mixed> $extra_headers Additional headers.
 * @return array<string,mixed> HTTP response.
 */
function mcp_editor_mcp_request( $login, $password, $method, array $params = array(), array $extra_headers = array() ) {
	$request       = array(
		'jsonrpc' => '2.0',
		'id'      => ++$GLOBALS['mcp_editor_request_id'],
		'method'  => $method,
		'params'  => (object) $params,
	);
	$origin_header = 'Origin: ' . $GLOBALS['mcp_editor_origin'];
	$other_headers = array();
	foreach ( $extra_headers as $header ) {
		if ( 0 === stripos( $header, 'Origin:' ) ) {
			$origin_header = $header;
		} else {
			$other_headers[] = $header;
		}
	}
	$headers     = array_merge(
		array( 'MCP-Protocol-Version: 2025-11-25', $origin_header ),
		$other_headers
	);
	$credentials = null;
	if ( is_string( $login ) && is_string( $password ) ) {
		$credentials = array(
			'login'    => $login,
			'password' => $password,
		);
	}
	return mcp_editor_http( 'POST', '/wp-json/free-library/v1/mcp', $credentials, $request, $headers );
}

/**
 * Call one named MCP tool.
 *
 * @param array<string,mixed> $credentials Application-password credentials.
 * @param string              $tool Tool name.
 * @param array<mixed>        $arguments Tool arguments.
 * @return array<string,mixed> HTTP response.
 */
function mcp_editor_tool_call( array $credentials, $tool, array $arguments ) {
	return mcp_editor_mcp_request(
		$credentials['login'],
		$credentials['password'],
		'tools/call',
		array(
			'name'      => $tool,
			'arguments' => (object) $arguments,
		)
	);
}

/**
 * Read the MCP structured result body without printing its content.
 *
 * @param array<string,mixed> $response HTTP response.
 * @return array<string,mixed>|null Structured result, when present.
 */
function mcp_editor_structured_result( array $response ) {
	$result = $response['json']['result'] ?? null;
	return is_array( $result ) && is_array( $result['structuredContent'] ?? null )
		? $result['structuredContent']
		: null;
}

/**
 * Create or reset one synthetic fixture user.
 *
 * @param string $login Login name.
 * @param string $role Role slug.
 * @return WP_User|false Fixture user or failure.
 */
function mcp_editor_ensure_user( $login, $role ) {
	$user = get_user_by( 'login', $login );
	if ( $user instanceof WP_User ) {
		$user->set_role( $role );
		return $user;
	}
	$user_id = wp_insert_user(
		array(
			'user_login' => $login,
			'user_pass'  => wp_generate_password( 40, true, true ),
			'user_email' => $login . '@example.invalid',
			'role'       => $role,
		)
	);
	return is_wp_error( $user_id ) ? false : get_user_by( 'id', $user_id );
}

/**
 * Create one private application password without emitting its value.
 *
 * @param WP_User $user Password owner.
 * @return array<string,mixed>|false Credentials and UUID, or failure.
 */
function mcp_editor_create_app_password( WP_User $user ) {
	if ( ! class_exists( 'WP_Application_Passwords' ) ) {
		return false;
	}
	$created = WP_Application_Passwords::create_new_application_password(
		$user->ID,
		array( 'name' => 'mcp-editor-native-fixture' )
	);
	if ( is_wp_error( $created ) || ! is_array( $created ) || ! is_string( $created[0] ?? null )
		|| '' === $created[0] || ! is_array( $created[1] ?? null )
		|| ! is_string( $created[1]['uuid'] ?? null ) || '' === $created[1]['uuid'] ) {
		return false;
	}
	return array(
		'id'       => (int) $user->ID,
		'login'    => (string) $user->user_login,
		'password' => str_replace( ' ', '', $created[0] ),
		'uuid'     => $created[1]['uuid'],
	);
}

/**
 * Read a WordPress error's HTTP status.
 *
 * @param mixed $result Possible WP_Error.
 * @return int HTTP status or zero.
 */
function mcp_editor_error_status( $result ) {
	if ( ! is_wp_error( $result ) ) {
		return 0;
	}
	$data = $result->get_error_data();
	return is_array( $data ) ? (int) ( $data['status'] ?? 0 ) : 0;
}

/**
 * Count write and advisory-lock queries while measuring denied service calls.
 *
 * @param string $query SQL statement.
 * @return string Unchanged SQL statement.
 */
function mcp_editor_track_query( $query ) {
	if ( preg_match( '/\b(?:INSERT|UPDATE|DELETE|REPLACE|ALTER|CREATE|DROP|TRUNCATE)\b/i', $query ) ) {
		++$GLOBALS['mcp_editor_effects']['database_writes'];
	}
	if ( preg_match( '/\b(?:GET_LOCK|RELEASE_LOCK)\s*\(/i', $query ) ) {
		++$GLOBALS['mcp_editor_effects']['locks'];
	}
	return $query;
}

if ( ! class_exists( 'WP_Application_Passwords' ) ) {
	require_once ABSPATH . WPINC . '/class-wp-application-passwords.php';
}
require_once ABSPATH . 'wp-admin/includes/plugin.php';

$admin       = get_user_by( 'login', 'fixture-admin' );
$custom_role = get_role( 'mcp_editor_fixture' );
if ( ! $custom_role ) {
	$subscriber_role                   = get_role( 'subscriber' );
	$capabilities                      = $subscriber_role instanceof WP_Role ? $subscriber_role->capabilities : array();
	$capabilities['edit_others_posts'] = true;
	unset( $capabilities['manage_options'] );
	add_role( 'mcp_editor_fixture', 'MCP Fixture Editor', $capabilities );
	$custom_role = get_role( 'mcp_editor_fixture' );
}
$editor     = mcp_editor_ensure_user( 'fixture-editor', 'editor' );
$author     = mcp_editor_ensure_user( 'fixture-author', 'author' );
$subscriber = mcp_editor_ensure_user( 'fixture-subscriber', 'subscriber' );
$custom     = mcp_editor_ensure_user( 'fixture-cap-editor', 'mcp_editor_fixture' );
mcp_editor_assert(
	$admin instanceof WP_User && $editor instanceof WP_User && $author instanceof WP_User
	&& $subscriber instanceof WP_User && $custom instanceof WP_User && $custom_role instanceof WP_Role,
	'fixture_users_created'
);
mcp_editor_assert( user_can( $admin, 'edit_others_posts' ), 'admin_capability_confirmed' );
mcp_editor_assert( user_can( $editor, 'edit_others_posts' ), 'editor_capability_confirmed' );
mcp_editor_assert( user_can( $custom, 'edit_others_posts' ), 'custom_edit_others_posts_confirmed' );
mcp_editor_assert( ! user_can( $custom, 'manage_options' ), 'custom_role_lacks_manage_options' );
mcp_editor_assert( ! user_can( $author, 'edit_others_posts' ), 'author_capability_absent' );
mcp_editor_assert( ! user_can( $subscriber, 'edit_others_posts' ), 'subscriber_capability_absent' );

$actors = array();
foreach (
	array(
		'admin'      => $admin,
		'editor'     => $editor,
		'author'     => $author,
		'subscriber' => $subscriber,
		'custom'     => $custom,
	) as $actor_name => $actor_user
) {
	$actor_password = mcp_editor_create_app_password( $actor_user );
	mcp_editor_assert( is_array( $actor_password ), 'application_password_created_' . $actor_name );
	$actors[ $actor_name ] = $actor_password;
}

$active_plugins = (array) get_option( 'active_plugins', array() );
$plugin_files   = array_keys( get_plugins() );
$plugin_paths   = glob( WP_PLUGIN_DIR . '/*', GLOB_ONLYDIR );
$plugin_names   = strtolower( implode( ' ', array_merge( $active_plugins, $plugin_files, is_array( $plugin_paths ) ? $plugin_paths : array() ) ) );
mcp_editor_assert( is_plugin_active( 'free-library/free-library.php' ), 'plugin_active' );
mcp_editor_assert( ! preg_match( '/buddypress|iarf.?network|wp.?mcp.?connect|mcp.?connect/', $plugin_names ), 'optional_network_plugins_absent' );

$lifecycle = get_option( 'free_library_installation_lifecycle', array() );
$table     = Free_Library_Database::instance()->get_table_name( 'items' );
global $wpdb;
$found_table = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
$columns     = $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $table ), 0 );
mcp_editor_assert( is_array( $lifecycle ) && 'ready' === ( $lifecycle['bootstrap_status'] ?? '' ), 'schema_bootstrap_ready' );
mcp_editor_assert( defined( 'FREE_LIBRARY_VERSION' ) && FREE_LIBRARY_VERSION === get_option( 'free_library_version' ), 'schema_version_ready' );
mcp_editor_assert( 'no' === get_option( 'free_library_localization_migration_pending' ), 'localization_migration_ready' );
mcp_editor_assert( $found_table === $table && in_array( 'content_revision', $columns, true ), 'items_table_ready' );
mcp_editor_assert( ! function_exists( 'iarf_user_is_approved' ) && ! class_exists( 'IARF_LMS_Library_Gateway' ), 'standalone_adapter_seam' );

foreach ( array( 'admin', 'editor', 'custom' ) as $actor_name ) {
	$actor             = $actors[ $actor_name ];
	$initialize        = mcp_editor_mcp_request(
		$actor['login'],
		$actor['password'],
		'initialize',
		array(
			'protocolVersion' => '2025-11-25',
			'capabilities'    => (object) array(),
			'clientInfo'      => array(
				'name'    => 'mcp-editor-native-fixture',
				'version' => '1.0.0',
			),
		)
	);
	$initialize_result = $initialize['json']['result'] ?? null;
	mcp_editor_assert(
		200 === $initialize['status'] && is_array( $initialize_result )
		&& '2025-11-25' === ( $initialize_result['protocolVersion'] ?? '' ),
		'mcp_initialize_allowed_' . $actor_name
	);
	$listing    = mcp_editor_mcp_request( $actor['login'], $actor['password'], 'tools/list', array() );
	$tools      = $listing['json']['result']['tools'] ?? array();
	$tool_names = array_column( is_array( $tools ) ? $tools : array(), 'name' );
	mcp_editor_assert(
		200 === $listing['status'] && in_array( 'library_create', $tool_names, true )
		&& in_array( 'library_update', $tool_names, true ),
		'mcp_tools_list_allowed_' . $actor_name
	);
}

foreach ( array( 'author', 'subscriber' ) as $actor_name ) {
	$actor      = $actors[ $actor_name ];
	$initialize = mcp_editor_mcp_request(
		$actor['login'],
		$actor['password'],
		'initialize',
		array(
			'protocolVersion' => '2025-11-25',
			'capabilities'    => (object) array(),
			'clientInfo'      => array(
				'name'    => 'mcp-editor-native-fixture',
				'version' => '1.0.0',
			),
		)
	);
	mcp_editor_assert( 403 === $initialize['status'], 'mcp_initialize_denied_' . $actor_name );
	$listing = mcp_editor_mcp_request( $actor['login'], $actor['password'], 'tools/list', array() );
	mcp_editor_assert( 403 === $listing['status'], 'mcp_tools_list_denied_' . $actor_name );
}

$missing_auth = mcp_editor_mcp_request(
	null,
	null,
	'initialize',
	array(
		'protocolVersion' => '2025-11-25',
		'capabilities'    => (object) array(),
		'clientInfo'      => array(
			'name'    => 'mcp-editor-native-fixture',
			'version' => '1.0.0',
		),
	)
);
mcp_editor_assert(
	401 === $missing_auth['status'] && isset( $missing_auth['headers']['www-authenticate'] ),
	'mcp_missing_auth_challenge'
);
$invalid_bearer = mcp_editor_http(
	'POST',
	'/wp-json/free-library/v1/mcp',
	null,
	array(
		'jsonrpc' => '2.0',
		'id'      => 71,
		'method'  => 'initialize',
		'params'  => array( 'protocolVersion' => '2025-11-25' ),
	),
	array(
		'MCP-Protocol-Version: 2025-11-25',
		'Origin: ' . $GLOBALS['mcp_editor_origin'],
		'Authorization: Bearer invalid-fixture-token',
	)
);
mcp_editor_assert(
	401 === $invalid_bearer['status'] && isset( $invalid_bearer['headers']['www-authenticate'] ),
	'mcp_invalid_bearer_challenge'
);
$bad_origin = mcp_editor_mcp_request(
	$actors['editor']['login'],
	$actors['editor']['password'],
	'initialize',
	array(
		'protocolVersion' => '2025-11-25',
		'capabilities'    => (object) array(),
		'clientInfo'      => array(
			'name'    => 'mcp-editor-native-fixture',
			'version' => '1.0.0',
		),
	),
	array( 'Origin: https://untrusted.invalid' )
);
mcp_editor_assert( 403 === $bad_origin['status'], 'mcp_bad_origin_denied' );

$editor_id                     = (int) $editor->ID;
$cookie_expiration             = time() + HOUR_IN_SECONDS;
$session_token                 = WP_Session_Tokens::get_instance( $editor_id )->create( $cookie_expiration );
$logged_cookie                 = wp_generate_auth_cookie( $editor_id, $cookie_expiration, 'logged_in', $session_token );
$secure_cookie                 = wp_generate_auth_cookie( $editor_id, $cookie_expiration, 'secure_auth', $session_token );
$_COOKIE[ LOGGED_IN_COOKIE ]   = $logged_cookie;
$_COOKIE[ SECURE_AUTH_COOKIE ] = $secure_cookie;
wp_set_current_user( $editor_id );
$rest_nonce = wp_create_nonce( 'wp_rest' );
unset( $_COOKIE[ LOGGED_IN_COOKIE ], $_COOKIE[ SECURE_AUTH_COOKIE ] );
wp_set_current_user( 0 );
$cookie_only = mcp_editor_http(
	'POST',
	'/wp-json/free-library/v1/mcp',
	null,
	array(
		'jsonrpc' => '2.0',
		'id'      => 72,
		'method'  => 'initialize',
		'params'  => array( 'protocolVersion' => '2025-11-25' ),
	),
	array(
		'MCP-Protocol-Version: 2025-11-25',
		'Origin: ' . $GLOBALS['mcp_editor_origin'],
		'Cookie: ' . LOGGED_IN_COOKIE . '=' . $logged_cookie . '; ' . SECURE_AUTH_COOKIE . '=' . $secure_cookie,
		'X-WP-Nonce: ' . $rest_nonce,
	)
);
$cookie_code = is_array( $cookie_only['json'] ) ? (string) ( $cookie_only['json']['code'] ?? '' ) : '';
mcp_editor_assert(
	401 === $cookie_only['status'] && 'free_library_mcp_application_password_required' === $cookie_code,
	'cookie_nonce_without_application_password_denied'
);

foreach ( array( 'settings', 'setup/state' ) as $private_route ) {
	$editor_response = mcp_editor_http( 'GET', '/wp-json/free-library/v1/' . $private_route, $actors['editor'] );
	$admin_response  = mcp_editor_http( 'GET', '/wp-json/free-library/v1/' . $private_route, $actors['admin'] );
	$route_key       = str_replace( '/', '_', $private_route );
	mcp_editor_assert( 403 === $editor_response['status'], 'private_route_editor_denied_' . $route_key );
	mcp_editor_assert( 200 === $admin_response['status'], 'private_route_admin_allowed_' . $route_key );
}

wp_set_current_user( $editor_id );
$private_pdf     = new Free_Library_MCP_Private_PDF_Import_Service();
$disclosure      = new ReflectionMethod( Free_Library_MCP_Private_PDF_Import_Service::class, 'can_disclose_candidate' );
$independent_row = array(
	'id'               => 990001,
	'parent_id'        => 0,
	'author_id'        => $editor_id,
	'content_revision' => 1,
	'status'           => 'draft',
	'visibility'       => 'private',
	'access_level'     => 'default',
	'sharing_token'    => '',
	'lms_mode'         => 0,
	'extra_data'       => '',
);
$owned_lms_row   = array(
	'id'               => 990002,
	'parent_id'        => 0,
	'author_id'        => $editor_id,
	'content_revision' => 1,
	'status'           => 'draft',
	'visibility'       => 'private',
	'access_level'     => 'default',
	'sharing_token'    => '',
	'lms_mode'         => 1,
	'extra_data'       => wp_json_encode(
		array(
			'lms_course_id'   => 990003,
			'lms_sync_mode'   => 'owned',
			'lms_entity_type' => 'course',
		)
	),
);
mcp_editor_assert(
	true === $disclosure->invoke( $private_pdf, $independent_row ),
	'collision_disclosure_canonical_independent_allowed'
);
mcp_editor_assert(
	false === $disclosure->invoke( $private_pdf, $owned_lms_row ),
	'collision_disclosure_lms_projection_redacted_for_editor'
);

$mcp_item_data = array(
	'title'      => 'Synthetic editor item',
	'type_slug'  => 'book',
	'visibility' => 'private',
	'status'     => 'draft',
	'language'   => 'en',
);
$mcp_create    = mcp_editor_tool_call(
	$actors['editor'],
	'library_create',
	array(
		'resource' => 'item',
		'data'     => $mcp_item_data,
	)
);
$mcp_created   = mcp_editor_structured_result( $mcp_create );
$mcp_item_id   = (int) ( $mcp_created['data']['id'] ?? 0 );
mcp_editor_assert(
	200 === $mcp_create['status'] && 201 === (int) ( $mcp_created['status'] ?? 0 ) && $mcp_item_id > 0,
	'mcp_editor_crud_create_201'
);
$mcp_stored_author = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT author_id FROM %i WHERE id = %d', $table, $mcp_item_id ) );
mcp_editor_assert( $mcp_stored_author === $editor_id, 'mcp_editor_crud_author_id' );

$mcp_read      = mcp_editor_tool_call(
	$actors['editor'],
	'library_get',
	array(
		'resource' => 'item',
		'id'       => $mcp_item_id,
	)
);
$mcp_read_data = mcp_editor_structured_result( $mcp_read );
$mcp_revision  = (int) ( $mcp_read_data['data']['content_revision'] ?? 0 );
mcp_editor_assert(
	200 === $mcp_read['status'] && 200 === (int) ( $mcp_read_data['status'] ?? 0 ) && $mcp_revision > 0,
	'mcp_editor_crud_read_200'
);

$mcp_update  = mcp_editor_tool_call(
	$actors['editor'],
	'library_update',
	array(
		'resource' => 'item_patch',
		'id'       => $mcp_item_id,
		'data'     => array(
			'expected_revision' => $mcp_revision,
			'title'             => 'Synthetic editor item updated',
		),
	)
);
$mcp_updated = mcp_editor_structured_result( $mcp_update );
mcp_editor_assert(
	200 === $mcp_update['status'] && 200 === (int) ( $mcp_updated['status'] ?? 0 ),
	'mcp_editor_crud_update_200'
);
$mcp_readback      = mcp_editor_tool_call(
	$actors['editor'],
	'library_get',
	array(
		'resource' => 'item',
		'id'       => $mcp_item_id,
	)
);
$mcp_readback_data = mcp_editor_structured_result( $mcp_readback );
$mcp_new_revision  = (int) ( $mcp_readback_data['data']['content_revision'] ?? 0 );
mcp_editor_assert(
	200 === $mcp_readback['status']
	&& 'Synthetic editor item updated' === ( $mcp_readback_data['data']['title'] ?? '' )
	&& $mcp_new_revision > $mcp_revision,
	'mcp_editor_crud_readback_revision'
);

$mcp_delete  = mcp_editor_tool_call(
	$actors['editor'],
	'library_delete',
	array(
		'resource' => 'item',
		'id'       => $mcp_item_id,
	)
);
$mcp_deleted = mcp_editor_structured_result( $mcp_delete );
$mcp_absent  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE id = %d', $table, $mcp_item_id ) );
mcp_editor_assert(
	200 === $mcp_delete['status'] && 200 === (int) ( $mcp_deleted['status'] ?? 0 ) && 0 === $mcp_absent,
	'mcp_editor_crud_delete_200_and_absent'
);

$rest_create  = mcp_editor_http( 'POST', '/wp-json/free-library/v1/items', $actors['editor'], $mcp_item_data );
$rest_created = is_array( $rest_create['json'] ) ? $rest_create['json'] : array();
$rest_item_id = (int) ( $rest_created['id'] ?? 0 );
mcp_editor_assert( 201 === $rest_create['status'] && $rest_item_id > 0, 'rest_editor_crud_create_201' );
$rest_stored_author = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT author_id FROM %i WHERE id = %d', $table, $rest_item_id ) );
mcp_editor_assert( $rest_stored_author === $editor_id, 'rest_editor_crud_author_id' );

$rest_read     = mcp_editor_http( 'GET', '/wp-json/free-library/v1/items/' . $rest_item_id, $actors['editor'] );
$rest_revision = (int) ( $rest_read['json']['content_revision'] ?? 0 );
mcp_editor_assert( 200 === $rest_read['status'] && $rest_revision > 0, 'rest_editor_crud_read_200' );
$rest_update = mcp_editor_http(
	'PATCH',
	'/wp-json/free-library/v1/items/' . $rest_item_id,
	$actors['editor'],
	array(
		'expected_revision' => $rest_revision,
		'title'             => 'Synthetic editor item updated',
	)
);
mcp_editor_assert( 200 === $rest_update['status'], 'rest_editor_crud_update_200' );
$rest_readback     = mcp_editor_http( 'GET', '/wp-json/free-library/v1/items/' . $rest_item_id, $actors['editor'] );
$rest_new_revision = (int) ( $rest_readback['json']['content_revision'] ?? 0 );
mcp_editor_assert(
	200 === $rest_readback['status']
	&& 'Synthetic editor item updated' === ( $rest_readback['json']['title'] ?? '' )
	&& $rest_new_revision > $rest_revision,
	'rest_editor_crud_readback_revision'
);
$rest_delete = mcp_editor_http(
	'DELETE',
	'/wp-json/free-library/v1/items/' . $rest_item_id . '?force=true',
	$actors['editor']
);
$rest_absent = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE id = %d', $table, $rest_item_id ) );
mcp_editor_assert( 200 === $rest_delete['status'] && 0 === $rest_absent, 'rest_editor_crud_delete_200_and_absent' );
mcp_editor_assert(
	201 === (int) ( $mcp_created['status'] ?? 0 ) && 201 === $rest_create['status']
	&& 200 === (int) ( $mcp_read_data['status'] ?? 0 ) && 200 === $rest_read['status']
	&& 200 === (int) ( $mcp_updated['status'] ?? 0 ) && 200 === $rest_update['status']
	&& 200 === (int) ( $mcp_deleted['status'] ?? 0 ) && 200 === $rest_delete['status'],
	'rest_mcp_crud_status_parity'
);

foreach ( array( 'author', 'subscriber' ) as $actor_name ) {
	$denied_create = mcp_editor_http( 'POST', '/wp-json/free-library/v1/items', $actors[ $actor_name ], $mcp_item_data );
	mcp_editor_assert( 403 === $denied_create['status'], 'rest_create_denied_' . $actor_name );
}

$mu_plugin_directory = WP_CONTENT_DIR . '/mu-plugins';
if ( ! is_dir( $mu_plugin_directory ) && ! wp_mkdir_p( $mu_plugin_directory ) ) {
	mcp_editor_assert( false, 'approval_adapter_seam_installed' );
}
$guard_source = file_get_contents( '/qualification/guard.php' );
$guard_target = $mu_plugin_directory . '/mcp-editor-fixture-approval.php';
if ( ! is_string( $guard_source ) || false === file_put_contents( $guard_target, $guard_source, LOCK_EX ) ) {
	mcp_editor_assert( false, 'approval_adapter_seam_installed' );
}
chmod( $guard_target, 0444 );
require_once $guard_target;
mcp_editor_assert( function_exists( 'iarf_user_is_approved' ), 'approval_adapter_seam_installed' );
update_user_meta( (int) $editor->ID, '_mcp_editor_fixture_approval', 'denied' );
update_user_meta( (int) $admin->ID, '_mcp_editor_fixture_approval', 'denied' );

foreach ( array( 'editor', 'admin' ) as $actor_name ) {
	$actor  = $actors[ $actor_name ];
	$denied = mcp_editor_mcp_request(
		$actor['login'],
		$actor['password'],
		'initialize',
		array(
			'protocolVersion' => '2025-11-25',
			'capabilities'    => (object) array(),
			'clientInfo'      => array(
				'name'    => 'mcp-editor-native-fixture',
				'version' => '1.0.0',
			),
		)
	);
	mcp_editor_assert( 403 === $denied['status'], 'approval_denies_mcp_' . $actor_name );
	$denied_preview = mcp_editor_tool_call(
		$actor,
		'library_private_pdf_import',
		array(
			'action'          => 'preflight',
			'idempotency_key' => 'fixture-preview-' . $actor_name . '-001',
			'item'            => array(
				'title'         => 'Synthetic private PDF',
				'language_code' => 'en',
				'authors'       => array( array( 'name' => 'Synthetic author' ) ),
			),
			'file'            => array(
				'file_name' => 'synthetic.pdf',
				'mime_type' => 'application/pdf',
				'file_size' => 1024,
			),
		)
	);
	mcp_editor_assert( 403 === $denied_preview['status'], 'approval_denies_private_pdf_preview_http_' . $actor_name );
	$denied_execute = mcp_editor_tool_call(
		$actor,
		'library_private_pdf_import',
		array(
			'action'            => 'finalize',
			'idempotency_key'   => 'fixture-execute-' . $actor_name . '-001',
			'preflight_receipt' => str_repeat( 'a', 64 ),
			'item'              => array(
				'title'         => 'Synthetic private PDF',
				'language_code' => 'en',
				'authors'       => array( array( 'name' => 'Synthetic author' ) ),
			),
			'file'              => array(
				'file_name' => 'synthetic.pdf',
				'mime_type' => 'application/pdf',
				'file_size' => 1024,
			),
			'accept_collisions' => false,
		)
	);
	mcp_editor_assert( 403 === $denied_execute['status'], 'approval_denies_private_pdf_execute_http_' . $actor_name );
}

$database_count_before = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) );
add_filter( 'query', 'mcp_editor_track_query', 10, 1 );
$provider_blocker = static function ( $preempt, $args, $url ) {
	unset( $preempt, $args, $url );
	++$GLOBALS['mcp_editor_effects']['provider_http'];
	return new WP_Error( 'mcp_editor_external_http_blocked', 'The fixture blocks external HTTP.' );
};
add_filter( 'pre_http_request', $provider_blocker, 1, 3 );

foreach ( array( 'editor', 'admin' ) as $actor_name ) {
	wp_set_current_user( (int) $actors[ $actor_name ]['id'] );
	$direct_preview = $private_pdf->preview(
		array(
			'action'          => 'preflight',
			'idempotency_key' => 'fixture-direct-preview-' . $actor_name,
			'item'            => array(
				'title'         => 'Synthetic private PDF',
				'language_code' => 'en',
				'authors'       => array( array( 'name' => 'Synthetic author' ) ),
			),
			'file'            => array(
				'file_name' => 'synthetic.pdf',
				'mime_type' => 'application/pdf',
				'file_size' => 1024,
			),
		)
	);
	mcp_editor_assert( 403 === mcp_editor_error_status( $direct_preview ), 'approval_denies_private_pdf_preview_service_' . $actor_name );
	$direct_execute = $private_pdf->execute(
		array(
			'action'            => 'finalize',
			'idempotency_key'   => 'fixture-direct-execute-' . $actor_name,
			'preflight_receipt' => str_repeat( 'b', 64 ),
			'item'              => array(
				'title'         => 'Synthetic private PDF',
				'language_code' => 'en',
				'authors'       => array( array( 'name' => 'Synthetic author' ) ),
			),
			'file'              => array(
				'file_name' => 'synthetic.pdf',
				'mime_type' => 'application/pdf',
				'file_size' => 1024,
			),
			'accept_collisions' => false,
		)
	);
	mcp_editor_assert( 403 === mcp_editor_error_status( $direct_execute ), 'approval_denies_private_pdf_execute_service_' . $actor_name );
}
remove_filter( 'pre_http_request', $provider_blocker, 1 );
remove_filter( 'query', 'mcp_editor_track_query', 10 );
$database_count_after = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) );
mcp_editor_assert( $database_count_before === $database_count_after, 'denied_private_pdf_database_rows_unchanged' );
mcp_editor_assert( 0 === $GLOBALS['mcp_editor_effects']['database_writes'], 'denied_private_pdf_database_writes_zero' );
mcp_editor_assert( 0 === $GLOBALS['mcp_editor_effects']['locks'], 'denied_private_pdf_locks_zero' );
mcp_editor_assert( 0 === $GLOBALS['mcp_editor_effects']['provider_http'], 'denied_private_pdf_provider_http_zero' );

delete_user_meta( (int) $editor->ID, '_mcp_editor_fixture_approval' );
$approval_restored = mcp_editor_mcp_request(
	$actors['editor']['login'],
	$actors['editor']['password'],
	'initialize',
	array(
		'protocolVersion' => '2025-11-25',
		'capabilities'    => (object) array(),
		'clientInfo'      => array(
			'name'    => 'mcp-editor-native-fixture',
			'version' => '1.0.0',
		),
	)
);
mcp_editor_assert( 200 === $approval_restored['status'], 'approval_restored_on_next_http_request' );

wp_set_current_user( 0 );
$revoked = WP_Application_Passwords::delete_application_password( $editor_id, $actors['editor']['uuid'] );
mcp_editor_assert( true === $revoked, 'editor_application_password_revoked_by_uuid' );
$revoked_auth = mcp_editor_mcp_request(
	$actors['editor']['login'],
	$actors['editor']['password'],
	'initialize',
	array(
		'protocolVersion' => '2025-11-25',
		'capabilities'    => (object) array(),
		'clientInfo'      => array(
			'name'    => 'mcp-editor-native-fixture',
			'version' => '1.0.0',
		),
	)
);
mcp_editor_assert(
	401 === $revoked_auth['status'] && isset( $revoked_auth['headers']['www-authenticate'] ),
	'editor_revoked_application_password_denied'
);

$custom_role->remove_cap( 'edit_others_posts' );
$custom_denied = mcp_editor_mcp_request(
	$actors['custom']['login'],
	$actors['custom']['password'],
	'initialize',
	array(
		'protocolVersion' => '2025-11-25',
		'capabilities'    => (object) array(),
		'clientInfo'      => array(
			'name'    => 'mcp-editor-native-fixture',
			'version' => '1.0.0',
		),
	)
);
mcp_editor_assert( 403 === $custom_denied['status'], 'custom_capability_revocation_denied' );
$custom_role->add_cap( 'edit_others_posts' );

$expected_php = (string) getenv( 'MCP_EDITOR_EXPECTED_PHP_VERSION' );
$actual_wp    = (string) get_bloginfo( 'version' );
$actual_mysql = (string) $wpdb->get_var( 'SELECT VERSION()' );
mcp_editor_assert( PHP_VERSION === $expected_php, 'runtime_php_version_matches_pin' );
mcp_editor_assert( '7.1.3' === $actual_wp, 'runtime_wordpress_version_matches_pin' );
mcp_editor_assert( '8.0.45' === $actual_mysql, 'runtime_mysql_version_matches_pin' );
printf( "PASS mcp_editor.runtime php=%s\n", esc_html( PHP_VERSION ) );
printf( "PASS mcp_editor.runtime wp=%s\n", esc_html( $actual_wp ) );
printf( "PASS mcp_editor.runtime mysql=%s\n", esc_html( $actual_mysql ) );
printf( "PASS mcp_editor.acceptance assertions=%d\n", absint( $GLOBALS['mcp_editor_assertions'] ) );

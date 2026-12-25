<?php
/**
 * Optional actual-plugin OAuth and bounded-transfer HTTPS acceptance.
 *
 * @package FreeLibrary
 */

use Nyholm\Psr7\ServerRequest;
use WpMcpConnect\Contracts\PublicClientV1;
use WpMcpConnect\WordPress\Plugin as ConnectPlugin;

if ( ! defined( 'ABSPATH' ) ) {
	// The standalone CLI fixture reports a fixed diagnostic directly to STDERR.
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- CLI bootstrap diagnostics are outside WordPress filesystem APIs.
	fwrite( STDERR, "BLOCKED mcp_editor.oauth wordpress_bootstrap_required\n" );
	exit( 2 );
}

$origin_path = '/run/mcp-editor-runtime/origin';
// The origin is supplied by the isolated fixture volume, never fetched remotely.
// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads the fixed isolated runtime origin file.
$fixture_origin       = is_file( $origin_path ) ? trim( (string) file_get_contents( $origin_path ) ) : '';
$origin_parts         = wp_parse_url( $fixture_origin );
$site_url             = rtrim( home_url( '/' ), '/' );
$site_parts           = wp_parse_url( $site_url );
$connect_dir          = (string) getenv( 'QUAL_CONNECT_DIRECTORY' );
$expected_connect_dir = realpath( WP_PLUGIN_DIR . '/wp-mcp-connect' );
$runtime_ready        = defined( 'WP_CLI' ) && true === WP_CLI && function_exists( 'posix_geteuid' )
	&& 33 === posix_geteuid() && defined( 'DB_NAME' ) && 'mcp_editor' === DB_NAME
	&& is_array( $origin_parts ) && 'https' === ( $origin_parts['scheme'] ?? '' )
	&& 'localhost' === ( $origin_parts['host'] ?? '' ) && isset( $origin_parts['port'] )
	&& (string) getenv( 'MCP_EDITOR_PORT' ) === (string) $origin_parts['port']
	&& 0 === count( array_intersect( array( 'path', 'query', 'fragment', 'user', 'pass' ), array_keys( $origin_parts ) ) )
	&& is_array( $site_parts ) && 'https' === ( $site_parts['scheme'] ?? '' ) && 'localhost' === ( $site_parts['host'] ?? '' )
	// phpcs:ignore WordPress.PHP.YodaConditions.NotYoda -- Compares the independently configured local site and fixture ports.
	&& (string) $origin_parts['port'] === (string) ( $site_parts['port'] ?? '' )
	&& 0 === count( array_intersect( array( 'query', 'fragment', 'user', 'pass' ), array_keys( $site_parts ) ) )
	&& 1 === preg_match( '#^(?:/[A-Za-z0-9._~-]+)*$#D', (string) ( $site_parts['path'] ?? '' ) )
	&& '' !== $connect_dir
	// phpcs:ignore WordPress.PHP.YodaConditions.NotYoda -- Compares the explicitly configured plugin path with its resolved filesystem path.
	&& $expected_connect_dir === realpath( $connect_dir )
	&& is_file( $expected_connect_dir . '/wp-mcp-connect.php' )
	&& is_file( $expected_connect_dir . '/vendor/autoload.php' )
	// This permission probe verifies that the actual plugin checkout is mounted read-only.
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- The isolated fixture must verify the mounted plugin is not writable by its test user.
	&& ! is_writable( $expected_connect_dir ) && is_readable( '/run/mcp-editor-runtime/ca.pem' );
if ( ! $runtime_ready ) {
	// The standalone CLI fixture reports a fixed diagnostic directly to STDERR.
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- CLI bootstrap diagnostics are outside WordPress filesystem APIs.
	fwrite( STDERR, "BLOCKED mcp_editor.oauth isolated_actual_plugin_required\n" );
	exit( 2 );
}

$GLOBALS['mcp_editor_oauth_origin']     = $fixture_origin;
$GLOBALS['mcp_editor_oauth_site_url']   = $site_url;
$GLOBALS['mcp_editor_oauth_site_path']  = (string) ( $site_parts['path'] ?? '' );
$GLOBALS['mcp_editor_oauth_assertions'] = 0;
$GLOBALS['mcp_editor_oauth_request_id'] = 1000;

$_SERVER['HTTPS']       = 'on';
$_SERVER['SERVER_PORT'] = '443';

/**
 * Emit a fixed-label acceptance result without exposing fixture values.
 *
 * @param bool   $condition Assertion condition.
 * @param string $label Safe fixed assertion label.
 * @return void
 */
function mcp_editor_oauth_assert( $condition, $label ) {
	$label = sanitize_key( $label );
	if ( ! $condition ) {
		// Assertion output is a fixed CLI record, not a WordPress-managed file.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- The isolated runner consumes fixed STDERR assertion labels.
		fwrite( STDERR, 'FAIL mcp_editor.oauth.assert ' . esc_html( $label ) . "=0\n" );
		exit( 1 );
	}
	++$GLOBALS['mcp_editor_oauth_assertions'];
	printf( "PASS mcp_editor.oauth.assert %s=1\n", esc_html( $label ) );
}

// The HTTPS probe must pin the fixture CA, force the isolated host route, and
// preserve arbitrary methods/headers without cookies or redirects.
// phpcs:disable WordPress.WP.AlternativeFunctions.curl_curl_init, WordPress.WP.AlternativeFunctions.curl_curl_setopt_array, WordPress.WP.AlternativeFunctions.curl_curl_setopt, WordPress.WP.AlternativeFunctions.curl_curl_exec, WordPress.WP.AlternativeFunctions.curl_curl_getinfo
/**
 * Make one verified cookieless HTTPS request to this fixture's canonical site.
 *
 * @param string $method HTTP method.
 * @param string $path Exact same-origin path and query.
 * @param mixed  $body Optional JSON or raw request body.
 * @param array  $headers Additional fixed request headers.
 * @return array{status:int,headers:array<string,string>,body:string,json:mixed}
 */
function mcp_editor_oauth_http( $method, $path, $body = null, array $headers = array() ) {
	$port = (int) getenv( 'MCP_EDITOR_PORT' );
	if ( $port < 1 || ! function_exists( 'curl_init' ) || ! is_string( $path ) || '' === $path || '/' !== $path[0]
		|| false !== strpos( $path, "\r" ) || false !== strpos( $path, "\n" ) ) {
		return array(
			'status'  => 0,
			'headers' => array(),
			'body'    => '',
			'json'    => null,
		);
	}
	$site_path = (string) ( $GLOBALS['mcp_editor_oauth_site_path'] ?? '' );
	if ( '' !== $site_path && 0 !== strpos( $path, '/.well-known/' ) && $path !== $site_path && 0 !== strpos( $path, rtrim( $site_path, '/' ) . '/' ) ) {
		$path = rtrim( $site_path, '/' ) . $path;
	}
	$received_headers = array();
	$header_callback  = static function ( $handle, $line ) use ( &$received_headers ) {
		unset( $handle );
		$separator = strpos( $line, ':' );
		if ( false !== $separator ) {
			$name                      = strtolower( trim( substr( $line, 0, $separator ) ) );
			$received_headers[ $name ] = trim( substr( $line, $separator + 1 ) );
		}
		return strlen( $line );
	};
	$request_headers  = array_merge( array( 'Accept: application/json' ), $headers );
	$curl             = curl_init( 'https://localhost:' . $port . $path );
	curl_setopt_array(
		$curl,
		array(
			CURLOPT_CUSTOMREQUEST  => strtoupper( (string) $method ),
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_HEADERFUNCTION => $header_callback,
			CURLOPT_CONNECT_TO     => array( 'localhost:' . $port . ':wordpress:443' ),
			CURLOPT_CAINFO         => '/run/mcp-editor-runtime/ca.pem',
			CURLOPT_SSL_VERIFYPEER => true,
			CURLOPT_SSL_VERIFYHOST => 2,
			CURLOPT_FOLLOWLOCATION => false,
			CURLOPT_PROXY          => '',
			CURLOPT_NOPROXY        => '*',
			CURLOPT_CONNECTTIMEOUT => 10,
			CURLOPT_TIMEOUT        => 60,
			CURLOPT_NOSIGNAL       => true,
			CURLOPT_HTTPHEADER     => $request_headers,
			CURLOPT_NOBODY         => 'HEAD' === strtoupper( (string) $method ),
		)
	);
	if ( null !== $body ) {
		if ( is_array( $body ) || is_object( $body ) ) {
			$encoded = wp_json_encode( $body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
			if ( ! is_string( $encoded ) ) {
				return array(
					'status'  => 0,
					'headers' => array(),
					'body'    => '',
					'json'    => null,
				);
			}
			$request_headers[] = 'Content-Type: application/json';
			curl_setopt( $curl, CURLOPT_HTTPHEADER, $request_headers );
			$body = $encoded;
		}
		curl_setopt( $curl, CURLOPT_POSTFIELDS, $body );
	}
	$response_body = curl_exec( $curl );
	$status        = (int) curl_getinfo( $curl, CURLINFO_RESPONSE_CODE );
	$response_body = is_string( $response_body ) ? $response_body : '';
	$response_json = json_decode( $response_body, true );
	return array(
		'status'  => $status,
		'headers' => $received_headers,
		'body'    => $response_body,
		'json'    => JSON_ERROR_NONE === json_last_error() ? $response_json : null,
	);
}
// phpcs:enable WordPress.WP.AlternativeFunctions.curl_curl_init, WordPress.WP.AlternativeFunctions.curl_curl_setopt_array, WordPress.WP.AlternativeFunctions.curl_curl_setopt, WordPress.WP.AlternativeFunctions.curl_curl_exec, WordPress.WP.AlternativeFunctions.curl_curl_getinfo

/**
 * Send one actual Bearer-authenticated MCP HTTP request.
 *
 * @param string       $token Actual issued access token.
 * @param string       $method JSON-RPC method.
 * @param array<mixed> $params JSON-RPC parameters.
 * @return array<string,mixed> HTTPS response.
 */
function mcp_editor_oauth_mcp( $token, $method, array $params = array() ) {
	$request = array(
		'jsonrpc' => '2.0',
		'id'      => ++$GLOBALS['mcp_editor_oauth_request_id'],
		'method'  => $method,
		'params'  => (object) $params,
	);
	return mcp_editor_oauth_http(
		'POST',
		'/wp-json/free-library/v1/mcp',
		$request,
		array(
			'MCP-Protocol-Version: 2025-11-25',
			'Origin: ' . $GLOBALS['mcp_editor_oauth_origin'],
			'Authorization: Bearer ' . $token,
		)
	);
}

/**
 * Call one named MCP tool with the actual issued Bearer token.
 *
 * @param string              $token Actual issued access token.
 * @param string              $tool Registered tool name.
 * @param array<string,mixed> $arguments Tool arguments.
 * @return array<string,mixed> HTTPS response.
 */
function mcp_editor_oauth_tool( $token, $tool, array $arguments ) {
	return mcp_editor_oauth_mcp(
		$token,
		'tools/call',
		array(
			'name'      => $tool,
			'arguments' => (object) $arguments,
		)
	);
}

/**
 * Read the tool result's structured body, if it was a valid MCP result.
 *
 * @param array<string,mixed> $response HTTP response.
 * @return array<string,mixed>|null Structured result.
 */
function mcp_editor_oauth_structured( array $response ) {
	$result = $response['json']['result'] ?? null;
	return is_array( $result ) && is_array( $result['structuredContent'] ?? null )
		? $result['structuredContent']
		: null;
}

/**
 * Flatten response strings only in process memory for credential-redaction checks.
 *
 * @param mixed $value Arbitrary decoded MCP value.
 * @return string Concatenated scalar text.
 */
function mcp_editor_oauth_text( $value ) {
	if ( is_string( $value ) ) {
		return $value;
	}
	if ( is_scalar( $value ) || null === $value ) {
		return '';
	}
	$text = '';
	foreach ( (array) $value as $child ) {
		$text .= mcp_editor_oauth_text( $child );
	}
	return $text;
}

/**
 * Read a fixture-owned Google transport option after discarding the CLI cache.
 *
 * @param string $option Exact fixture option name.
 * @param mixed  $fallback Fallback value when the option is missing.
 * @return mixed Current value from the disposable WordPress database.
 */
function mcp_editor_oauth_google_option( $option, $fallback = false ) {
	wp_cache_delete( $option, 'options' );
	wp_cache_delete( 'notoptions', 'options' );
	return get_option( $option, $fallback );
}

/**
 * Count committed Library versions without relying on a persistent object cache.
 *
 * @param string $versions_table Canonical version table name.
 * @return int Current version count.
 */
function mcp_editor_oauth_version_count( $versions_table ) {
	global $wpdb;
	// The assertion reads committed native rows with no persistent object cache.
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$count = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $versions_table ) );
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	return (int) $count;
}

/**
 * Issue a real authorization-code/PKCE token through the provisioned provider.
 *
 * @param object         $runtime Real companion runtime.
 * @param object         $resource_definition Registered real Library resource.
 * @param PublicClientV1 $client Registered fixture client.
 * @param int            $actor WordPress user ID.
 * @param array          $scopes Exact requested delegated scopes.
 * @return array<string,mixed> In-memory credential and grant binding.
 * @throws RuntimeException When consent, token exchange, or verified binding fails.
 */
function mcp_editor_oauth_issue( $runtime, $resource_definition, PublicClientV1 $client, $actor, array $scopes ) {
	// PKCE requires URL-safe Base64 encoding for verifier and challenge bytes.
	// phpcs:disable WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	$verifier  = rtrim( strtr( base64_encode( random_bytes( 32 ) ), '+/', '-_' ), '=' );
	$challenge = rtrim( strtr( base64_encode( hash( 'sha256', $verifier, true ) ), '+/', '-_' ), '=' );
	// phpcs:enable WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	// Property names are defined by the companion MCP Connect contract.
	// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Uses the companion PublicClientV1 property name.
	$redirect          = $client->redirectUris[0];
	$query             = array(
		'response_type'         => 'code',
		'client_id'             => $client->id,
		'redirect_uri'          => $redirect,
		'resource'              => $resource_definition->uri,
		'scope'                 => implode( ' ', $scopes ),
		'code_challenge'        => $challenge,
		'code_challenge_method' => 'S256',
		'state'                 => bin2hex( random_bytes( 16 ) ),
	);
	$session_hash      = hash( 'sha256', random_bytes( 32 ) );
	$pending           = $runtime->provider->prepareAuthorization(
		new ServerRequest(
			'GET',
			$runtime->settings->configuration->endpoint( 'authorize' ) . '?' . http_build_query( $query, '', '&', PHP_QUERY_RFC3986 )
		),
		(int) $actor,
		$session_hash
	);
	$redirect_response = $runtime->provider->completeAuthorization(
		$pending->id,
		(int) $actor,
		$session_hash,
		$pending->csrfToken(),
		true
	);
	$callback_query    = array();
	parse_str( (string) wp_parse_url( $redirect_response->getHeaderLine( 'Location' ), PHP_URL_QUERY ), $callback_query );
	if ( ! in_array( $redirect_response->getStatusCode(), array( 302, 303 ), true ) || ! is_string( $callback_query['code'] ?? null ) ) {
		throw new RuntimeException( 'OAuth consent did not issue the expected callback code.' );
	}
	$exchange = $runtime->provider->token(
		new ServerRequest(
			'POST',
			$runtime->settings->configuration->endpoint( 'token' ),
			array( 'Content-Type' => 'application/x-www-form-urlencoded' ),
			http_build_query(
				array(
					'grant_type'    => 'authorization_code',
					'client_id'     => $client->id,
					'redirect_uri'  => $redirect,
					'code'          => $callback_query['code'],
					'code_verifier' => $verifier,
					'resource'      => $resource_definition->uri,
				),
				'',
				'&',
				PHP_QUERY_RFC3986
			)
		)
	);
	$token    = json_decode( (string) $exchange->getBody(), true );
	if ( 200 !== $exchange->getStatusCode() || ! is_array( $token ) || ! is_string( $token['access_token'] ?? null ) ) {
		// Report only the HTTP status and bounded type predicates.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Emits fixed diagnostic values only; no body or credential content.
		fwrite(
			STDERR,
			sprintf(
				"BLOCKED mcp_editor.oauth exchange_status=%d,exchange_array=%d,exchange_token=%d\n",
				$exchange->getStatusCode(),
				(int) is_array( $token ),
				(int) is_string( $token['access_token'] ?? null )
			)
		);
		throw new RuntimeException( 'OAuth token exchange did not issue an access credential.' );
	}
	$context = $runtime->provider->verifyAccessToken( $token['access_token'], $resource_definition );
	// Context properties are part of the companion provider's camelCase API.
	// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
	if ( (int) $actor !== $context->actorId() || $resource_definition->uri !== $context->resourceUri || $scopes !== $context->scopes
		|| ! is_string( $context->grantId ) || ! is_int( $context->accessCredentialExpiresAt ) ) {
		$binding_actor    = (int) $actor === $context->actorId();
		$binding_resource = $resource_definition->uri === $context->resourceUri;
		$binding_scopes   = $scopes === $context->scopes;
		$binding_grant    = is_string( $context->grantId );
		$binding_expiry   = is_int( $context->accessCredentialExpiresAt );
		// This fixed CLI record reveals only whether each binding predicate passed.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Emits five sanitized booleans for the isolated runner, never identifiers or token data.
		fwrite(
			STDERR,
			sprintf(
				"BLOCKED mcp_editor.oauth binding_actor=%d,binding_resource=%d,binding_scopes=%d,binding_grant=%d,binding_expiry=%d\n",
				(int) $binding_actor,
				(int) $binding_resource,
				(int) $binding_scopes,
				(int) $binding_grant,
				(int) $binding_expiry
			)
		);
		throw new RuntimeException( 'OAuth token context did not match its requested binding.' );
	}
	// phpcs:enable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
	return array(
		'access_token' => $token['access_token'],
		// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Uses the companion VerifiedRequestContextV1 property name.
		'grant_id'     => $context->grantId,
		// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Uses the companion VerifiedRequestContextV1 property name.
		'credential'   => $context->delegationReference(),
		'actor_id'     => (int) $actor,
		'scopes'       => $context->scopes,
	);
}

/**
 * Create a real Library item through MCP, then set a bounded fixture state.
 *
 * @param string      $token Actual full-scope fixture token.
 * @param string      $title Synthetic item title.
 * @param int         $owner WordPress owner ID.
 * @param string      $status Native item status.
 * @param string      $visibility Native item visibility.
 * @param string|null $sharing_token Synthetic stored credential.
 * @return int Created item ID.
 * @throws RuntimeException When the actual Library handler or fixture update fails.
 */
function mcp_editor_oauth_seed_item( $token, $title, $owner, $status, $visibility, $sharing_token = null ) {
	// Read-after-write checks must observe the committed fixture row directly.
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	global $wpdb;
	$created = mcp_editor_oauth_tool(
		$token,
		'library_create',
		array(
			'resource' => 'item',
			'data'     => array(
				'title'      => $title,
				'type_slug'  => 'book',
				'visibility' => 'private',
				'status'     => 'draft',
				'language'   => 'en',
			),
		)
	);
	$result  = mcp_editor_oauth_structured( $created );
	$item_id = absint( $result['data']['id'] ?? 0 );
	if ( 200 !== (int) $created['status'] || 201 !== (int) ( $result['status'] ?? 0 ) || $item_id < 1 ) {
		$code = $result['data']['code'] ?? $created['json']['code'] ?? $created['json']['error']['code'] ?? '';
		printf( "BLOCKED mcp_editor.oauth_seed_item http=%d,status=%d,code=%s\n", (int) $created['status'], (int) ( $result['status'] ?? 0 ), sanitize_key( (string) $code ) );
		$detail = $result['data']['data'] ?? array();
		$detail = is_array( $detail ) ? $detail : array();
		$table  = Free_Library_Database::instance()->get_table_name( 'items' );
		$rows   = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE title = %s', $table, $title ) );
		printf(
			"BLOCKED mcp_editor.oauth_seed_item_state rows=%d,recovery=%d,partial=%d,authors=%d,activity_unverified=%d,transaction_unverified=%d\n",
			(int) $rows,
			(int) ( absint( $detail['recovery_item_id'] ?? 0 ) > 0 ),
			(int) ( 'partial_or_unverified' === ( $detail['save_state'] ?? '' ) ),
			(int) ( 'authors' === ( $detail['failed_step'] ?? '' ) ),
			(int) ( 'unverified' === ( $detail['activity_cleanup'] ?? '' ) ),
			(int) ( 'unverified' === ( $detail['transaction_outcome'] ?? '' ) )
		);
		throw new RuntimeException( 'The fixture item could not be created through the actual Library MCP handler.' );
	}
	$table  = Free_Library_Database::instance()->get_table_name( 'items' );
	$values = array(
		'author_id'        => (int) $owner,
		'status'           => $status,
		'visibility'       => $visibility,
		'access_level'     => 'default',
		'sharing_token'    => $sharing_token,
		'content_revision' => 1,
	);
	if ( 1 !== $wpdb->update( $table, $values, array( 'id' => $item_id ) ) ) {
		throw new RuntimeException( 'The fixture item could not be placed in its exact native state.' );
	}
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	return $item_id;
}

/**
 * Read only the response status carried inside a structured tool result.
 *
 * @param array<string,mixed> $response HTTP response.
 * @return int Structured tool status.
 */
function mcp_editor_oauth_tool_status( array $response ) {
	$structured = mcp_editor_oauth_structured( $response );
	return is_array( $structured ) ? (int) ( $structured['status'] ?? 0 ) : 0;
}

/**
 * Send a fixed JSON-RPC message with caller-selected authentication headers.
 *
 * @param string       $method JSON-RPC method.
 * @param array<mixed> $params JSON-RPC parameters.
 * @param array        $headers Authentication and protocol headers.
 * @return array<string,mixed> HTTPS response.
 */
function mcp_editor_oauth_mcp_with_headers( $method, array $params, array $headers ) {
	return mcp_editor_oauth_http(
		'POST',
		'/wp-json/free-library/v1/mcp',
		array(
			'jsonrpc' => '2.0',
			'id'      => ++$GLOBALS['mcp_editor_oauth_request_id'],
			'method'  => $method,
			'params'  => (object) $params,
		),
		array_merge(
			array(
				'MCP-Protocol-Version: 2025-11-25',
				'Origin: ' . $GLOBALS['mcp_editor_oauth_origin'],
			),
			$headers
		)
	);
}

/**
 * Extract a URL only when it remains on this fixture's canonical HTTPS origin.
 *
 * @param mixed $url Candidate URL.
 * @return string|null Path and query for the fixture HTTP helper.
 */
function mcp_editor_oauth_local_url_path( $url ) {
	if ( ! is_string( $url ) ) {
		return null;
	}
	$parts  = wp_parse_url( $url );
	$origin = wp_parse_url( $GLOBALS['mcp_editor_oauth_origin'] );
	if ( ! is_array( $parts ) || ! is_array( $origin ) || 'https' !== ( $parts['scheme'] ?? '' )
		|| 'localhost' !== ( $parts['host'] ?? '' ) || (int) ( $parts['port'] ?? 0 ) !== (int) ( $origin['port'] ?? 0 )
		|| isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['fragment'] ) ) {
		return null;
	}
	return (string) ( $parts['path'] ?? '/' ) . ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' );
}

/**
 * Decode only the public media-capability payload for bounded assertions.
 *
 * @param mixed $url Candidate URL.
 * @return array<string,mixed>|null Claims or null.
 */
function mcp_editor_oauth_media_claims( $url ) {
	$path = mcp_editor_oauth_local_url_path( $url );
	if ( null === $path ) {
		return null;
	}
	$query = array();
	parse_str( (string) wp_parse_url( $path, PHP_URL_QUERY ), $query );
	$token = $query['media_cap'] ?? null;
	if ( ! is_string( $token ) ) {
		return null;
	}
	$parts = explode( '.', $token );
	if ( 2 !== count( $parts ) ) {
		return null;
	}
	// This helper decodes a signed capability payload for assertions only.
	// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decodes the public claim segment to check exact signed fields.
	$decoded = base64_decode( strtr( $parts[0], '-_', '+/' ) . str_repeat( '=', ( 4 - strlen( $parts[0] ) % 4 ) % 4 ), true );
	$claims  = is_string( $decoded ) ? json_decode( $decoded, true ) : null;
	return is_array( $claims ) ? $claims : null;
}

/**
 * Find one projected URL value without serializing fixture secrets.
 *
 * @param mixed  $value Arbitrary decoded value.
 * @param string $key Required URL field name.
 * @return string|null URL or null.
 */
function mcp_editor_oauth_find_url( $value, $key ) {
	if ( ! is_array( $value ) ) {
		return null;
	}
	if ( isset( $value[ $key ] ) && is_string( $value[ $key ] ) && '' !== $value[ $key ] ) {
		return $value[ $key ];
	}
	foreach ( $value as $child ) {
		$found = mcp_editor_oauth_find_url( $child, $key );
		if ( null !== $found ) {
			return $found;
		}
	}
	return null;
}

/**
 * Find one field in a decoded response without logging its value.
 *
 * @param mixed  $value Arbitrary decoded response.
 * @param string $key   Exact field name.
 * @return mixed|null First matching field value.
 */
function mcp_editor_oauth_find_value( $value, $key ) {
	if ( ! is_array( $value ) ) {
		return null;
	}
	if ( array_key_exists( $key, $value ) ) {
		return $value[ $key ];
	}
	foreach ( $value as $child ) {
		$found = mcp_editor_oauth_find_value( $child, $key );
		if ( null !== $found ) {
			return $found;
		}
	}
	return null;
}

/**
 * Seed a tiny PDF and PNG through the native protected Library storage driver.
 *
 * @param int $item_id Public item which will expose the mediated URLs.
 * @param int $owner WordPress owner of the item and version.
 * @return array{version_id:int,pdf:string,png:string} Synthetic fixture identity and bytes.
 * @throws RuntimeException When the fixture bytes or native storage writes fail.
 */
function mcp_editor_oauth_seed_protected_media( $item_id, $owner ) {
	// The fixture asserts committed rows directly without a persistent object cache.
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	global $wpdb;
	$storage = new Free_Library_Local_Storage( true );
	$pdf     = "%PDF-1.4\n1 0 obj << /Type /Catalog /Pages 2 0 R >> endobj\n2 0 obj << /Type /Pages /Kids [3 0 R] /Count 1 >> endobj\n3 0 obj << /Type /Page /Parent 2 0 R /MediaBox [0 0 1 1] /Contents 4 0 R /Resources << >> >> endobj\n4 0 obj << /Length 0 >> stream\nendstream endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n";
	// The checked-in one-pixel PNG is decoded as fixed fixture bytes.
	// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decodes a synthetic image for native protected storage.
	$png = base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR4nGNgYAAAAAMAASsJTYQAAAAASUVORK5CYII=', true );
	if ( ! is_string( $png ) || 0 !== strpos( $pdf, '%PDF-' ) ) {
		throw new RuntimeException( 'The bounded media fixture bytes are invalid.' );
	}
	$pdf_temp = tempnam( '/run/mcp-editor-runtime', 'oauth-pdf-' );
	$png_temp = tempnam( '/run/mcp-editor-runtime', 'oauth-png-' );
	// These local writes stage fixed bytes for the actual protected-storage API.
	// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
	if ( ! is_string( $pdf_temp ) || ! is_string( $png_temp )
		|| strlen( $pdf ) !== file_put_contents( $pdf_temp, $pdf ) || strlen( $png ) !== file_put_contents( $png_temp, $png ) ) {
		throw new RuntimeException( 'The bounded media fixture files could not be staged.' );
	}
	// phpcs:enable WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
	$pdf_reference = $storage->upload_file(
		array(
			'name'     => 'oauth-fixture.pdf',
			'tmp_name' => $pdf_temp,
			'type'     => 'application/pdf',
		),
		'oauth-fixture',
		'oauth-fixture.pdf',
		'private'
	);
	$png_reference = $storage->upload_file(
		array(
			'name'     => 'oauth-cover.png',
			'tmp_name' => $png_temp,
			'type'     => 'image/png',
		),
		'oauth-fixture',
		'oauth-cover.png',
		'private'
	);
	// Best-effort cleanup preserves the fixture's original local-temp semantics.
	// phpcs:disable WordPress.WP.AlternativeFunctions.unlink_unlink, WordPress.PHP.NoSilencedErrors.Discouraged
	@unlink( $pdf_temp );
	@unlink( $png_temp );
	// phpcs:enable WordPress.WP.AlternativeFunctions.unlink_unlink, WordPress.PHP.NoSilencedErrors.Discouraged
	if ( is_wp_error( $pdf_reference ) || is_wp_error( $png_reference )
		|| ! Free_Library_Local_Storage::is_protected_reference( $pdf_reference )
		|| ! Free_Library_Local_Storage::is_protected_reference( $png_reference ) ) {
		throw new RuntimeException( 'The native private storage driver refused the fixture media.' );
	}
	$item_table = Free_Library_Database::instance()->get_table_name( 'items' );
	if ( 1 !== $wpdb->update( $item_table, array( 'thumbnail_path' => $png_reference ), array( 'id' => (int) $item_id ) ) ) {
		throw new RuntimeException( 'The fixture item cover could not be bound.' );
	}
	$now           = current_time( 'mysql', true );
	$version_table = Free_Library_Database::instance()->get_table_name( 'item_versions' );
	$inserted      = $wpdb->insert(
		$version_table,
		array(
			'item_id'             => (int) $item_id,
			'author_id'           => (int) $owner,
			'file_type'           => 'pdf',
			'source_type'         => 'local_file',
			'source_value'        => $pdf_reference,
			'is_encrypted'        => 0,
			'original_filename'   => 'oauth-fixture.pdf',
			'language_code'       => 'en',
			'variant_label'       => 'OAuth fixture PDF',
			'version_role'        => 'main',
			'is_primary'          => 1,
			'timeline_group'      => 'original',
			'source_metadata'     => '{}',
			'readiness_status'    => 'ready',
			'playback_compatible' => 0,
			'provider_managed'    => 0,
			'source_hash'         => hash( 'sha256', $pdf ),
			'date_created'        => $now,
		),
		array( '%d', '%d', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%d', '%d', '%s', '%s' )
	);
	if ( 1 !== $inserted ) {
		throw new RuntimeException( 'The ready PDF version row could not be created.' );
	}
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	return array(
		'version_id' => (int) $wpdb->insert_id,
		'pdf'        => $pdf,
		'png'        => $png,
	);
}

/**
 * Return normalized user bookmark IDs for exact before/after checks.
 *
 * @param int $user_id WordPress user ID.
 * @return list<int>
 */
function mcp_editor_oauth_bookmark_ids( $user_id ) {
	wp_cache_delete( (int) $user_id, 'user_meta' );
	$value = get_user_meta( (int) $user_id, '_free_library_bookmarks', true );
	$ids   = is_array( $value ) ? array_map( 'absint', $value ) : array();
	$ids   = array_values( array_unique( array_filter( $ids ) ) );
	sort( $ids, SORT_NUMERIC );
	return $ids;
}

/**
 * Extract a local upload capability's reservation and opaque capability.
 *
 * @param mixed $url Candidate local upload URL.
 * @return array{id:string,cap:string,path:string}|null
 */
function mcp_editor_oauth_upload_parts( $url ) {
	$path = mcp_editor_oauth_local_url_path( $url );
	if ( null === $path ) {
		return null;
	}
	$site_path  = rtrim( (string) ( $GLOBALS['mcp_editor_oauth_site_path'] ?? '' ), '/' );
	$match_path = '' !== $site_path && 0 === strpos( $path, $site_path . '/' ) ? substr( $path, strlen( $site_path ) ) : $path;
	if ( 1 !== preg_match( '~^/wp-json/free-library/v1/uploads/delegated/([a-f0-9]{64})\?(.+)$~D', $match_path, $matches ) ) {
		return null;
	}
	$query = array();
	parse_str( $matches[2], $query );
	return isset( $query['upload_cap'] ) && is_string( $query['upload_cap'] )
		? array(
			'id'   => $matches[1],
			'cap'  => $query['upload_cap'],
			'path' => $path,
		)
		: null;
}

/**
 * Build a private collection fixture owned by the ordinary principal.
 *
 * @param int    $owner WordPress owner ID.
 * @param string $token Synthetic stored collection share credential.
 * @return int Collection ID.
 * @throws RuntimeException When the fixture collection cannot be inserted.
 */
function mcp_editor_oauth_seed_collection( $owner, $token ) {
	// Immediate read-after-write assertions require the committed fixture row.
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	global $wpdb;
	$table    = Free_Library_Database::instance()->get_table_name( 'collections' );
	$now      = current_time( 'mysql', true );
	$inserted = $wpdb->insert(
		$table,
		array(
			'bp_group_id'   => 0,
			'parent_id'     => 0,
			'term_id'       => 0,
			'title'         => 'Synthetic OAuth private collection',
			'slug'          => 'oauth-fixture-' . wp_generate_password( 12, false, false ),
			'description'   => 'Synthetic acceptance record.',
			'display_mode'  => 'items',
			'author_id'     => (int) $owner,
			'visibility'    => 'private',
			'sharing_token' => $token,
			'date_created'  => $now,
			'date_modified' => $now,
		),
		array( '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s' )
	);
	if ( 1 !== $inserted ) {
		throw new RuntimeException( 'The ordinary-owner collection fixture could not be inserted.' );
	}
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	return (int) $wpdb->insert_id;
}

if ( defined( 'MCP_EDITOR_OAUTH_HELPERS_ONLY' ) && true === MCP_EDITOR_OAUTH_HELPERS_ONLY ) {
	return;
}

try {
	global $wpdb;
	$connect_plugin_file = 'wp-mcp-connect/wp-mcp-connect.php';
	$active_plugins      = (array) get_option( 'active_plugins', array() );
	$connect_instance    = ConnectPlugin::instance();
	if ( ! in_array( $connect_plugin_file, $active_plugins, true ) || ! $connect_instance instanceof ConnectPlugin ) {
		throw new RuntimeException( 'The actual MCP Connect plugin is not active.' );
	}
	$runtime  = $connect_instance->runtime();
	$resource = $runtime->registry->byId( 'free-library' );
	$scopes   = array(
		'library.content.write',
		'library.import',
		'library.personal.write',
		'library.read',
		'library.sharing',
	);
	mcp_editor_oauth_assert( true, 'actual_connect_plugin_active' );
	mcp_editor_oauth_assert(
		is_object( $resource ) && 'free-library' === $resource->id
		&& $resource->uri === $GLOBALS['mcp_editor_oauth_site_url'] . '/wp-json/free-library/v1/mcp'
		&& $resource->scopes === $scopes
		// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Reads the companion ResourceDefinitionV1 property name.
		&& array( 'library.read' ) === $resource->initialScopes
		&& $GLOBALS['mcp_editor_oauth_site_url'] . '/mcp-connect' === $runtime->settings->configuration->binding->issuer,
		'resource_identity_and_exact_scopes'
	);

	$issuer_metadata   = $runtime->settings->configuration->issuerMetadataUrl();
	$resource_metadata = $runtime->settings->configuration->resourceMetadataUrl( $resource );
	$issuer_path       = (string) wp_parse_url( $issuer_metadata, PHP_URL_PATH );
	$resource_path     = (string) wp_parse_url( $resource_metadata, PHP_URL_PATH );
	$issuer_response   = mcp_editor_oauth_http( 'GET', $issuer_path );
	$resource_response = mcp_editor_oauth_http( 'GET', $resource_path );
	mcp_editor_oauth_assert(
		200 === $issuer_response['status'] && is_array( $issuer_response['json'] )
		&& ( $issuer_response['json']['issuer'] ?? '' ) === $GLOBALS['mcp_editor_oauth_site_url'] . '/mcp-connect'
		&& 200 === $resource_response['status'] && is_array( $resource_response['json'] )
		&& ( $resource_response['json']['resource'] ?? '' ) === $resource->uri,
		'trusted_issuer_and_resource_metadata'
	);

	$admin      = get_user_by( 'login', 'fixture-admin' );
	$editor     = get_user_by( 'login', 'fixture-editor' );
	$subscriber = get_user_by( 'login', 'fixture-subscriber' );
	if ( ! $admin instanceof WP_User || ! $editor instanceof WP_User || ! $subscriber instanceof WP_User ) {
		throw new RuntimeException( 'The native fixture principals are missing.' );
	}
	$client = new PublicClientV1(
		'mcp-editor-oauth-fixture',
		'Disposable Free Library OAuth acceptance client',
		array( 'https://client.example.invalid/callback' )
	);
	$runtime->provider->registerClient( $client, (int) $admin->ID );
	$read_token             = mcp_editor_oauth_issue( $runtime, $resource, $client, (int) $subscriber->ID, array( 'library.read' ) );
	$personal_token         = mcp_editor_oauth_issue(
		$runtime,
		$resource,
		$client,
		(int) $subscriber->ID,
		array( 'library.personal.write', 'library.read' )
	);
	$content_token          = mcp_editor_oauth_issue(
		$runtime,
		$resource,
		$client,
		(int) $editor->ID,
		array( 'library.content.write', 'library.read' )
	);
	$editor_full_token      = mcp_editor_oauth_issue( $runtime, $resource, $client, (int) $editor->ID, $scopes );
	$admin_full_token       = mcp_editor_oauth_issue( $runtime, $resource, $client, (int) $admin->ID, $scopes );
	$subscriber_share_token = mcp_editor_oauth_issue(
		$runtime,
		$resource,
		$client,
		(int) $subscriber->ID,
		array( 'library.read', 'library.sharing' )
	);
	mcp_editor_oauth_assert(
		'library.read' === $read_token['scopes'][0] && (int) $subscriber->ID === $read_token['actor_id']
		&& $read_token['credential']->expiresAt > time(),
		'actual_pkce_token_actor_scope_and_expiry'
	);

	$initialize    = mcp_editor_oauth_mcp(
		$read_token['access_token'],
		'initialize',
		array(
			'protocolVersion' => '2025-11-25',
			'capabilities'    => (object) array(),
			'clientInfo'      => array(
				'name'    => 'mcp-editor-oauth-fixture',
				'version' => '1.0.0',
			),
		)
	);
	// The private-PDF tool is listed only where Drive is connected.
	update_option( 'free_library_google_oauth_client_id', 'fixture-client-id', false );
	update_option( 'free_library_google_oauth_client_secret', 'fixture-client-secret', false );
	update_option( 'free_library_google_drive_token_client_id', 'fixture-client-id', false );
	update_option( 'free_library_google_drive_refresh_token', 'fixture-refresh-token', false );
	update_option( 'free_library_google_drive_folder_id', 'fixture-drive-folder', false );
	$tool_list     = mcp_editor_oauth_mcp( $read_token['access_token'], 'tools/list' );
	$resource_list = mcp_editor_oauth_mcp( $read_token['access_token'], 'resources/list' );
	$prompt_list   = mcp_editor_oauth_mcp( $read_token['access_token'], 'prompts/list' );
	$static_read   = mcp_editor_oauth_mcp(
		$read_token['access_token'],
		'resources/read',
		array( 'uri' => 'free-library://catalogue/status' )
	);
	$tools         = $tool_list['json']['result']['tools'] ?? array();
	$tool_names    = array_values( array_filter( array_map( static fn( $tool ) => is_array( $tool ) ? ( $tool['name'] ?? null ) : null, $tools ) ) );
	mcp_editor_oauth_assert(
		200 === $initialize['status'] && 200 === $tool_list['status'] && 200 === $resource_list['status']
		&& 200 === $prompt_list['status'] && 200 === $static_read['status']
		&& in_array( 'library_get', $tool_names, true ) && ! in_array( 'library_private_pdf_import', $tool_names, true ),
		'read_token_discovery_and_static_reads'
	);
	$capabilities = mcp_editor_oauth_tool(
		$read_token['access_token'],
		'library_get',
		array( 'resource' => 'capabilities' )
	);
	mcp_editor_oauth_assert(
		200 === $capabilities['status'] && 200 === mcp_editor_oauth_tool_status( $capabilities ),
		'direct_capabilities_admitted'
	);

	$item_share_secret       = hash( 'sha256', 'mcp-editor-oauth-item-secret' );
	$collection_share_secret = hash( 'sha256', 'mcp-editor-oauth-collection-secret' );
	$profile_share_secret    = hash( 'sha256', 'mcp-editor-oauth-profile-secret' );
	$private_item_id         = mcp_editor_oauth_seed_item(
		$admin_full_token['access_token'],
		'Synthetic OAuth editor-owned private item',
		(int) $editor->ID,
		'publish',
		'private',
		$item_share_secret
	);
	$public_item_id          = mcp_editor_oauth_seed_item(
		$admin_full_token['access_token'],
		'Synthetic OAuth published public item',
		(int) $editor->ID,
		'publish',
		'public',
		hash( 'sha256', 'mcp-editor-oauth-public-item-secret' )
	);
	$ordinary_collection_id  = mcp_editor_oauth_seed_collection( (int) $subscriber->ID, $collection_share_secret );
	update_user_meta( (int) $admin->ID, '_free_library_profile_visibility', 'public' );
	update_user_meta( (int) $admin->ID, '_free_library_profile_sharing_token', $profile_share_secret );

	$public_read          = mcp_editor_oauth_tool(
		$read_token['access_token'],
		'library_get',
		array(
			'resource' => 'item',
			'id'       => $public_item_id,
		)
	);
	$other_private_read   = mcp_editor_oauth_tool(
		$read_token['access_token'],
		'library_get',
		array(
			'resource' => 'item',
			'id'       => $private_item_id,
		)
	);
	$other_private_status = mcp_editor_oauth_tool_status( $other_private_read );
	mcp_editor_oauth_assert(
		200 === $public_read['status'] && 200 === mcp_editor_oauth_tool_status( $public_read )
		&& ( 403 === $other_private_read['status'] || 404 === $other_private_read['status'] || 403 === $other_private_status || 404 === $other_private_status ),
		'public_read_and_other_private_denial'
	);

	$full_private_read  = mcp_editor_oauth_tool(
		$editor_full_token['access_token'],
		'library_get',
		array(
			'resource' => 'item',
			'id'       => $private_item_id,
		)
	);
	$private_structured = mcp_editor_oauth_structured( $full_private_read );
	$private_all_text   = mcp_editor_oauth_text( $full_private_read['json'] ?? null );
	mcp_editor_oauth_assert(
		200 === $full_private_read['status'] && 200 === mcp_editor_oauth_tool_status( $full_private_read )
		&& false === strpos( $private_all_text, $item_share_secret )
		&& false === strpos( wp_json_encode( $private_structured ), $item_share_secret ),
		'full_scope_incidental_item_share_redaction'
	);
	$profile_read = mcp_editor_oauth_tool(
		$admin_full_token['access_token'],
		'library_get',
		array( 'resource' => 'user_settings' )
	);
	mcp_editor_oauth_assert(
		200 === $profile_read['status'] && false === strpos( mcp_editor_oauth_text( $profile_read['json'] ?? null ), $profile_share_secret ),
		'full_scope_profile_share_redaction'
	);
	$share_scope_missing = mcp_editor_oauth_tool(
		$content_token['access_token'],
		'library_get',
		array(
			'resource' => 'item_sharing',
			'id'       => $private_item_id,
		)
	);
	$share_meta          = $share_scope_missing['json']['result']['_meta']['mcp/www_authenticate'] ?? array();
	mcp_editor_oauth_assert(
		403 === $share_scope_missing['status'] && isset( $share_scope_missing['headers']['www-authenticate'] )
		&& ! empty( $share_scope_missing['json']['result']['isError'] ) && is_array( $share_meta ) && ! empty( $share_meta ),
		'explicit_share_without_scope_challenge_mirrored'
	);
	$owner_share_read = mcp_editor_oauth_tool(
		$editor_full_token['access_token'],
		'library_get',
		array(
			'resource' => 'item_sharing',
			'id'       => $private_item_id,
		)
	);
	$owner_share_data = mcp_editor_oauth_structured( $owner_share_read );
	mcp_editor_oauth_assert(
		200 === $owner_share_read['status'] && ( $owner_share_data['data']['sharing_token'] ?? '' ) === $item_share_secret,
		'explicit_item_share_with_scope_and_owner'
	);
	$ordinary_collection_read = mcp_editor_oauth_tool(
		$read_token['access_token'],
		'library_get',
		array(
			'resource' => 'collection',
			'id'       => $ordinary_collection_id,
		)
	);
	$collection_share_read    = mcp_editor_oauth_tool(
		$subscriber_share_token['access_token'],
		'library_get',
		array(
			'resource' => 'collection_sharing',
			'id'       => $ordinary_collection_id,
		)
	);
	$collection_share_data    = mcp_editor_oauth_structured( $collection_share_read );
	mcp_editor_oauth_assert(
		200 === $ordinary_collection_read['status']
		&& false === strpos( mcp_editor_oauth_text( $ordinary_collection_read['json'] ?? null ), $collection_share_secret )
		&& 200 === $collection_share_read['status']
		&& ( $collection_share_data['data']['sharing_token'] ?? '' ) === $collection_share_secret,
		'ordinary_collection_redaction_and_explicit_share_scope'
	);

	$expected_editor_tools = array(
		'library_create',
		'library_delete',
		'library_ensure',
		'library_get',
		'library_shortcode',
		'library_toc',
		'library_list',
		'library_preview',
		'library_private_pdf_import',
		'library_search',
		'library_update',
		'library_upload',
	);
	$expected_tools        = array_values( array_diff( $expected_editor_tools, array( 'library_private_pdf_import' ) ) );
	$editor_tools          = mcp_editor_oauth_mcp( $editor_full_token['access_token'], 'tools/list' );
	mcp_editor_oauth_assert(
		$expected_tools === $tool_names && ! in_array( 'library_impersonate', $tool_names, true ),
		'exact_tool_families_no_unknown_registration'
	);
	mcp_editor_oauth_assert( array_column( $editor_tools['json']['result']['tools'] ?? array(), 'name' ) === $expected_editor_tools, 'editor_private_pdf_tool_eligible' );

	$unauthenticated = mcp_editor_oauth_mcp_with_headers( 'initialize', array(), array() );
	$invalid_basic   = mcp_editor_oauth_mcp_with_headers(
		'initialize',
		array(),
		// The request fixture verifies that invalid Basic credentials are rejected.
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Encodes a deliberately invalid fixture Basic credential.
		array( 'Authorization: Basic ' . base64_encode( 'fixture-admin:invalid-fixture-password' ) )
	);
	$malformed_bearer   = mcp_editor_oauth_mcp_with_headers(
		'initialize',
		array(),
		array( 'Authorization: Bearer malformed-fixture-bearer' )
	);
	$cookie_admin_id    = (int) $admin->ID;
	$cookie_expiration  = time() + HOUR_IN_SECONDS;
	$cookie_session     = WP_Session_Tokens::get_instance( $cookie_admin_id )->create( $cookie_expiration );
	$logged_in_cookie   = wp_generate_auth_cookie( $cookie_admin_id, $cookie_expiration, 'logged_in', $cookie_session );
	$secure_auth_cookie = wp_generate_auth_cookie( $cookie_admin_id, $cookie_expiration, 'secure_auth', $cookie_session );
	// Preserve only the exact in-process cookie preimage for restoration; do not use it as request authority.
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Saves the exact preimage for restoration only.
	$prior_logged_cookie = $_COOKIE[ LOGGED_IN_COOKIE ] ?? null;
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Saves the exact preimage for restoration only.
	$prior_secure_cookie = $_COOKIE[ SECURE_AUTH_COOKIE ] ?? null;
	$prior_current_user  = get_current_user_id();
	try {
		$_COOKIE[ LOGGED_IN_COOKIE ]   = $logged_in_cookie;
		$_COOKIE[ SECURE_AUTH_COOKIE ] = $secure_auth_cookie;
		wp_set_current_user( $cookie_admin_id );
		$cookie_nonce = wp_create_nonce( 'wp_rest' );
	} finally {
		if ( null === $prior_logged_cookie ) {
			unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
		} else {
			$_COOKIE[ LOGGED_IN_COOKIE ] = $prior_logged_cookie;
		}
		if ( null === $prior_secure_cookie ) {
			unset( $_COOKIE[ SECURE_AUTH_COOKIE ] );
		} else {
			$_COOKIE[ SECURE_AUTH_COOKIE ] = $prior_secure_cookie;
		}
		wp_set_current_user( (int) $prior_current_user );
	}
	$malformed_bearer_cookie = mcp_editor_oauth_mcp_with_headers(
		'initialize',
		array(),
		array(
			'Authorization: Bearer malformed-fixture-bearer',
			'Cookie: ' . LOGGED_IN_COOKIE . '=' . $logged_in_cookie . '; ' . SECURE_AUTH_COOKIE . '=' . $secure_auth_cookie,
			'X-WP-Nonce: ' . $cookie_nonce,
		)
	);
	require_once ABSPATH . WPINC . '/class-wp-application-passwords.php';
	$native_password = WP_Application_Passwords::create_new_application_password(
		(int) $admin->ID,
		array( 'name' => 'mcp-editor-oauth-native-compatibility-fixture' )
	);
	$native_headers  = is_array( $native_password ) && is_string( $native_password[0] ?? null )
		// WordPress HTTP Basic authentication uses this Base64 wire format.
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Encodes the native application-password fixture for its HTTP Authorization header.
		? array( 'Authorization: Basic ' . base64_encode( $admin->user_login . ':' . str_replace( ' ', '', $native_password[0] ) ) )
		: array();
	$native_app_password = mcp_editor_oauth_mcp_with_headers( 'initialize', array(), $native_headers );
	mcp_editor_oauth_assert( 401 === $unauthenticated['status'], 'unauthenticated_request_rejected' );
	mcp_editor_oauth_assert( 401 === $invalid_basic['status'], 'invalid_basic_credentials_rejected' );
	mcp_editor_oauth_assert( 401 === $malformed_bearer['status'], 'malformed_bearer_rejected' );
	mcp_editor_oauth_assert( 401 === $malformed_bearer_cookie['status'], 'malformed_bearer_does_not_fall_back_to_valid_cookies' );
	mcp_editor_oauth_assert( 200 === $native_app_password['status'], 'native_application_password_remains_supported' );

	$bookmark_before         = mcp_editor_oauth_bookmark_ids( (int) $subscriber->ID );
	$editor_bookmarks_before = mcp_editor_oauth_bookmark_ids( (int) $editor->ID );
	$personal_write          = mcp_editor_oauth_tool(
		$personal_token['access_token'],
		'library_update',
		array(
			'resource' => 'bookmark',
			'id'       => $public_item_id,
			'data'     => array( 'is_bookmarked' => true ),
		)
	);
	$bookmark_after          = mcp_editor_oauth_bookmark_ids( (int) $subscriber->ID );
	$editor_bookmarks_after  = mcp_editor_oauth_bookmark_ids( (int) $editor->ID );
	mcp_editor_oauth_assert(
		200 === $personal_write['status'] && 200 === mcp_editor_oauth_tool_status( $personal_write )
		&& in_array( $public_item_id, $bookmark_after, true )
		&& $editor_bookmarks_before === $editor_bookmarks_after && $bookmark_before !== $bookmark_after,
		'personal_bookmark_write_uses_authenticated_actor'
	);
	$actor_override = mcp_editor_oauth_tool(
		$personal_token['access_token'],
		'library_update',
		array(
			'resource' => 'bookmark',
			'id'       => $public_item_id,
			'data'     => array(
				'is_bookmarked' => true,
				'user_id'       => (int) $editor->ID,
			),
		)
	);
	mcp_editor_oauth_assert(
		! empty( $actor_override['json']['result']['isError'] )
		&& mcp_editor_oauth_bookmark_ids( (int) $subscriber->ID ) === $bookmark_after
		&& mcp_editor_oauth_bookmark_ids( (int) $editor->ID ) === $editor_bookmarks_before,
		'personal_target_actor_cannot_be_overridden'
	);
	$read_only_bookmark = mcp_editor_oauth_tool(
		$read_token['access_token'],
		'library_update',
		array(
			'resource' => 'bookmark',
			'id'       => $public_item_id,
			'data'     => array( 'is_bookmarked' => false ),
		)
	);
	mcp_editor_oauth_assert(
		403 === $read_only_bookmark['status'] && ! empty( $read_only_bookmark['json']['result']['isError'] )
		&& mcp_editor_oauth_bookmark_ids( (int) $subscriber->ID ) === $bookmark_after,
		'read_scope_personal_write_denied_before_effect'
	);

	$items_table             = Free_Library_Database::instance()->get_table_name( 'items' );
	$read_only_content_write = mcp_editor_oauth_tool(
		$read_token['access_token'],
		'library_update',
		array(
			'resource' => 'item_patch',
			'id'       => $private_item_id,
			'data'     => array(
				'expected_revision' => 1,
				'title'             => 'Read scope must not change title',
			),
		)
	);
	// Confirm the denied operation left the committed row unchanged.
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$private_revision_before = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT content_revision FROM %i WHERE id = %d', $items_table, $private_item_id ) );
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	mcp_editor_oauth_assert(
		403 === $read_only_content_write['status'] && ! empty( $read_only_content_write['json']['result']['isError'] )
		&& 1 === $private_revision_before,
		'read_scope_content_write_denied_without_revision_change'
	);
	$content_write         = mcp_editor_oauth_tool(
		$content_token['access_token'],
		'library_update',
		array(
			'resource' => 'item_patch',
			'id'       => $private_item_id,
			'data'     => array(
				'expected_revision' => 1,
				'title'             => 'Synthetic OAuth item edited by owner',
			),
		)
	);
	$content_readback      = mcp_editor_oauth_tool(
		$content_token['access_token'],
		'library_get',
		array(
			'resource' => 'item',
			'id'       => $private_item_id,
		)
	);
	$content_readback_data = mcp_editor_oauth_structured( $content_readback );
	mcp_editor_oauth_assert(
		200 === $content_write['status'] && 200 === mcp_editor_oauth_tool_status( $content_write )
		&& 'Synthetic OAuth item edited by owner' === ( $content_readback_data['data']['title'] ?? '' )
		&& (int) ( $content_readback_data['data']['content_revision'] ?? 0 ) > $private_revision_before,
		'editor_content_scope_normal_edit_and_readback'
	);
	$audience_without_sharing = mcp_editor_oauth_tool(
		$content_token['access_token'],
		'library_update',
		array(
			'resource' => 'item_patch',
			'id'       => $private_item_id,
			'data'     => array(
				'expected_revision' => (int) $content_readback_data['data']['content_revision'],
				'visibility'        => 'public',
			),
			'dry_run'  => true,
		)
	);
	$audience_challenge       = $audience_without_sharing['json']['result']['_meta']['mcp/www_authenticate'] ?? array();
	// Confirm preview authorization did not change the committed row.
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$private_revision_after = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT content_revision FROM %i WHERE id = %d', $items_table, $private_item_id ) );
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	mcp_editor_oauth_assert(
		403 === $audience_without_sharing['status'] && ! empty( $audience_without_sharing['json']['result']['isError'] )
		&& isset( $audience_without_sharing['headers']['www-authenticate'] ) && ! empty( $audience_challenge )
		&& $private_revision_after === (int) $content_readback_data['data']['content_revision'],
		'audience_preview_requires_sharing_before_effect'
	);

	$membership_table = Free_Library_Database::instance()->get_table_name( 'collection_relationships' );
	// Read the committed membership count before the preview request.
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$membership_before = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE collection_id = %d AND item_id = %d', $membership_table, $ordinary_collection_id, $public_item_id ) );
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$foreign_membership_preview = mcp_editor_oauth_tool(
		$editor_full_token['access_token'],
		'library_update',
		array(
			'resource' => 'collection_membership',
			'id'       => $ordinary_collection_id,
			'data'     => array( 'add_item_ids' => array( $public_item_id ) ),
			'dry_run'  => true,
		)
	);
	// Read the committed membership count to prove the preview remained inert.
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$membership_after = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE collection_id = %d AND item_id = %d', $membership_table, $ordinary_collection_id, $public_item_id ) );
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	mcp_editor_oauth_assert(
		200 === $foreign_membership_preview['status'] && 501 === mcp_editor_oauth_tool_status( $foreign_membership_preview )
		&& 'free_library_mcp_preview_unavailable' === ( $foreign_membership_preview['json']['result']['structuredContent']['data']['code'] ?? '' )
		&& ! empty( $foreign_membership_preview['json']['result']['isError'] ) && $membership_before === $membership_after,
		'foreign_membership_preview_fails_closed_without_mutation'
	);
	$unknown_operation = mcp_editor_oauth_tool(
		$editor_full_token['access_token'],
		'library_get',
		array( 'resource' => 'unregistered_fixture_operation' )
	);
	mcp_editor_oauth_assert(
		! empty( $unknown_operation['json']['result']['isError'] ) && 400 === mcp_editor_oauth_tool_status( $unknown_operation ),
		'unknown_operation_rejected'
	);

	// Issue all media URLs through the actual MCP handlers and fetch them with
	// cookieless HTTPS requests. The files are seeded into the native protected
	// storage root, outside the WordPress document tree.
	$protected_media = mcp_editor_oauth_seed_protected_media( $public_item_id, (int) $editor->ID );
	$versions_table  = Free_Library_Database::instance()->get_table_name( 'item_versions' );
	$items_table     = Free_Library_Database::instance()->get_table_name( 'items' );
	// The native storage assertions need committed item/version metadata.
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$version_record = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $versions_table, $protected_media['version_id'] ) );
	$item_record    = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $items_table, $public_item_id ) );
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$pdf_path = ( new Free_Library_Local_Storage( false ) )->get_path( (string) ( $version_record->source_value ?? '' ) );
	$png_path = ( new Free_Library_Local_Storage( false ) )->get_path( (string) ( $item_record->thumbnail_path ?? '' ) );
	mcp_editor_oauth_assert(
		is_object( $version_record ) && 'ready' === (string) $version_record->readiness_status
		&& 'local_file' === (string) $version_record->source_type && $public_item_id === (int) $version_record->item_id
		&& (int) $editor->ID === (int) $version_record->author_id && 'oauth-fixture.pdf' === (string) $version_record->original_filename
		&& is_string( $pdf_path ) && is_file( $pdf_path ) && hash_equals( hash( 'sha256', $protected_media['pdf'] ), hash_file( 'sha256', $pdf_path ) )
		&& is_string( $png_path ) && is_file( $png_path ) && hash_equals( hash( 'sha256', $protected_media['png'] ), hash_file( 'sha256', $png_path ) )
		&& false === strpos( realpath( $pdf_path ), ABSPATH ) && false === strpos( realpath( $png_path ), ABSPATH ),
		'protected_local_media_ready_version_and_storage'
	);
	// The short answer that a client gets by default leaves out the cover.
	$item_media      = mcp_editor_oauth_tool(
		$read_token['access_token'],
		'library_get',
		array(
			'resource' => 'item',
			'id'       => $public_item_id,
			'response' => array( 'mode' => 'full' ),
		)
	);
	$item_media_data = mcp_editor_oauth_structured( $item_media );
	$cover_url       = mcp_editor_oauth_find_url( $item_media_data, 'thumbnail_url' );
	if ( null === $cover_url ) {
		$cover_url = mcp_editor_oauth_find_url( $item_media_data, 'cover_url' );
	}
	$document_media      = mcp_editor_oauth_tool(
		$read_token['access_token'],
		'library_get',
		array(
			'resource' => 'document_resource',
			'id'       => $public_item_id,
		)
	);
	$document_media_data = mcp_editor_oauth_structured( $document_media );
	$download_url        = mcp_editor_oauth_find_url( $document_media_data, 'download_url' );
	$reader_media        = mcp_editor_oauth_tool(
		$read_token['access_token'],
		'library_get',
		array(
			'resource' => 'reader_version',
			'id'       => $protected_media['version_id'],
		)
	);
	$reader_media_data   = mcp_editor_oauth_structured( $reader_media );
	$reader_url          = mcp_editor_oauth_find_url( $reader_media_data, 'asset_url' );
	$cover_path          = mcp_editor_oauth_local_url_path( $cover_url );
	$download_path       = mcp_editor_oauth_local_url_path( $download_url );
	$reader_path         = mcp_editor_oauth_local_url_path( $reader_url );
	$cover_claims        = mcp_editor_oauth_media_claims( $cover_url );
	$download_claims     = mcp_editor_oauth_media_claims( $download_url );
	$reader_claims       = mcp_editor_oauth_media_claims( $reader_url );
	$valid_media_claims  = static function ( $claims, $token, $action, $resource_type, $resource_id ) {
		$reference = $token['credential'];
		return is_array( $claims ) && 3 === ( $claims['v'] ?? 0 ) && ( $claims['a'] ?? '' ) === $action
			&& ( $claims['r'] ?? '' ) === $resource_type && (string) ( $claims['n'] ?? '' ) === (string) $resource_id
			&& (int) ( $claims['u'] ?? 0 ) === (int) $token['actor_id']
			&& is_array( $claims['d'] ?? null )
			// These reference fields use the companion DelegationReferenceV1 API names.
			// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			&& ( $claims['d']['id'] ?? null ) === $reference->credentialId
			&& ( $claims['d']['exp'] ?? null ) === $reference->expiresAt && ( $claims['d']['binding'] ?? null ) === $reference->binding
			&& is_int( $claims['exp'] ?? null ) && $claims['exp'] <= $reference->expiresAt;
		// phpcs:enable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
	};
	mcp_editor_oauth_assert(
		200 === $item_media['status'] && 200 === $document_media['status'] && 200 === $reader_media['status']
		&& null !== $cover_path && null !== $download_path && null !== $reader_path
		&& $valid_media_claims( $cover_claims, $read_token, 'cover', 'cover', 'thumbnail' )
		&& $valid_media_claims( $download_claims, $read_token, 'download', 'version', $protected_media['version_id'] )
		&& $valid_media_claims( $reader_claims, $read_token, 'reader', 'version', $protected_media['version_id'] ),
		'mcp_media_projection_v3_exact_reference_and_expiry'
	);
	$cover_fetch    = mcp_editor_oauth_http( 'GET', $cover_path );
	$download_fetch = mcp_editor_oauth_http( 'GET', $download_path );
	$download_range = mcp_editor_oauth_http( 'GET', $download_path, null, array( 'Range: bytes=0-7' ) );
	$download_head  = mcp_editor_oauth_http( 'HEAD', $download_path );
	$reader_fetch   = mcp_editor_oauth_http( 'GET', $reader_path );
	$actor_probe    = get_option( 'mcp_editor_oauth_media_actor_probe', array() );
	mcp_editor_oauth_assert(
		200 === $cover_fetch['status'] && $protected_media['png'] === $cover_fetch['body']
		&& 200 === $download_fetch['status'] && $protected_media['pdf'] === $download_fetch['body']
		&& 206 === $download_range['status'] && substr( $protected_media['pdf'], 0, 8 ) === $download_range['body']
		&& 'bytes 0-7/' . strlen( $protected_media['pdf'] ) === ( $download_range['headers']['content-range'] ?? '' )
		&& 200 === $download_head['status'] && '' === $download_head['body']
		&& 200 === $reader_fetch['status'] && $protected_media['pdf'] === $reader_fetch['body']
		&& is_array( $actor_probe ) && (int) ( $actor_probe['count'] ?? 0 ) >= 4 && 0 === (int) ( $actor_probe['actor'] ?? -1 ),
		'cookieless_cover_download_range_head_and_reader_bytes'
	);

	// Native item ownership and current account approval remain live policy
	// inputs. Changing the row revokes the old media link without revoking OAuth.
	$prior_grant = $runtime->provider->verifyAccessToken( $read_token['access_token'], $resource );
	// The fixture mutates the row to test current policy after initial issuance.
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$updated = $wpdb->update(
		$items_table,
		array(
			'visibility'       => 'private',
			'content_revision' => 2,
		),
		array( 'id' => $public_item_id ),
		array( '%s', '%d' ),
		array( '%d' )
	);
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$policy_revoked_download  = mcp_editor_oauth_http( 'GET', $download_path );
	$still_valid_after_policy = $runtime->provider->verifyAccessToken( $read_token['access_token'], $resource );
	// The companion provider context intentionally exposes camelCase grantId.
	// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
	mcp_editor_oauth_assert(
		1 === $updated && in_array( $policy_revoked_download['status'], array( 401, 403, 404 ), true )
		&& $still_valid_after_policy->grantId === $prior_grant->grantId
		&& 200 === mcp_editor_oauth_tool_status( mcp_editor_oauth_tool( $read_token['access_token'], 'library_get', array( 'resource' => 'capabilities' ) ) ),
		'item_policy_change_revokes_link_without_grant_change'
	);
	// phpcs:enable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
	// Restore the native row before testing a fresh capability.
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$updated = $wpdb->update(
		$items_table,
		array(
			'visibility'       => 'public',
			'content_revision' => 3,
		),
		array( 'id' => $public_item_id ),
		array( '%s', '%d' ),
		array( '%d' )
	);
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$fresh_media         = mcp_editor_oauth_tool(
		$read_token['access_token'],
		'library_get',
		array(
			'resource' => 'item',
			'id'       => $public_item_id,
			'response' => array( 'mode' => 'full' ),
		)
	);
	$fresh_cover         = mcp_editor_oauth_find_url( mcp_editor_oauth_structured( $fresh_media ), 'thumbnail_url' );
	$fresh_download_data = mcp_editor_oauth_tool(
		$read_token['access_token'],
		'library_get',
		array(
			'resource' => 'document_resource',
			'id'       => $public_item_id,
		)
	);
	$fresh_download      = mcp_editor_oauth_find_url( mcp_editor_oauth_structured( $fresh_download_data ), 'download_url' );
	$fresh_cover_path    = mcp_editor_oauth_local_url_path( $fresh_cover );
	$fresh_download_path = mcp_editor_oauth_local_url_path( $fresh_download );
	update_user_meta( (int) $subscriber->ID, 'fixture_oauth_blocked', 'yes' );
	$account_disabled_link = mcp_editor_oauth_http( 'GET', $fresh_download_path );
	$account_disabled_mcp  = mcp_editor_oauth_tool( $read_token['access_token'], 'library_get', array( 'resource' => 'capabilities' ) );
	update_user_meta( (int) $subscriber->ID, 'fixture_oauth_blocked', 'no' );
	// The companion provider context intentionally exposes camelCase grantId.
	// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
	mcp_editor_oauth_assert(
		1 === $updated && null !== $fresh_cover_path && null !== $fresh_download_path
		&& in_array( $account_disabled_link['status'], array( 401, 403, 404 ), true )
		&& in_array( $account_disabled_mcp['status'], array( 401, 403 ), true )
		&& $runtime->provider->verifyAccessToken( $read_token['access_token'], $resource )->grantId === $prior_grant->grantId,
		'account_disable_blocks_mcp_and_prior_link_without_revoke'
	);
	// phpcs:enable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
	$editor_role          = $editor->roles[0] ?? 'editor';
	$editor_private_media = mcp_editor_oauth_tool(
		$editor_full_token['access_token'],
		'library_get',
		array(
			'resource' => 'item',
			'id'       => $public_item_id,
			'response' => array( 'mode' => 'full' ),
		)
	);
	$editor_private_cover = mcp_editor_oauth_local_url_path(
		mcp_editor_oauth_find_url( mcp_editor_oauth_structured( $editor_private_media ), 'thumbnail_url' )
	);
	// Change native ownership to exercise the actual role check.
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$updated = $wpdb->update(
		$items_table,
		array(
			'visibility'       => 'private',
			'content_revision' => 4,
			'author_id'        => (int) $admin->ID,
		),
		array( 'id' => $public_item_id ),
		array( '%s', '%d', '%d' ),
		array( '%d' )
	);
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$editor_private_media = mcp_editor_oauth_tool(
		$editor_full_token['access_token'],
		'library_get',
		array(
			'resource' => 'item',
			'id'       => $public_item_id,
			'response' => array( 'mode' => 'full' ),
		)
	);
	$editor_private_cover = mcp_editor_oauth_local_url_path(
		mcp_editor_oauth_find_url( mcp_editor_oauth_structured( $editor_private_media ), 'thumbnail_url' )
	);
	$editor->set_role( 'subscriber' );
	$role_policy_link = mcp_editor_oauth_http( 'GET', $editor_private_cover );
	$editor->set_role( $editor_role );
	mcp_editor_oauth_assert(
		1 === $updated && null !== $editor_private_cover && in_array( $role_policy_link['status'], array( 401, 403, 404 ), true )
		&& $runtime->provider->verifyAccessToken( $editor_full_token['access_token'], $resource )->grantId === $editor_full_token['grant_id'],
		'native_role_policy_change_revokes_link_without_grant_change'
	);

	// Use the actual Library Drive API for the closed folder, ID allocation and
	// session creation.
	// Only its finite transport responses are synthetic; MCP, provider identity,
	// source row, encrypted state, local capability route and byte forwarding run.
	update_option( 'mcp_editor_fixture_google_transport', 'enabled', false );
	$upload_token    = $editor_full_token;
	$upload_result_a = mcp_editor_oauth_tool(
		$upload_token['access_token'],
		'library_upload',
		array(
			'action' => 'gdrive_upload_url',
			'data'   => array(
				'file_name' => 'oauth-staged-a.pdf',
				'file_type' => 'application/pdf',
				'file_size' => 512000,
			),
		)
	);
	$upload_data_a   = mcp_editor_oauth_structured( $upload_result_a );
	$upload_url_a    = mcp_editor_oauth_find_url( $upload_data_a, 'upload_url' );
	$upload_parts_a  = mcp_editor_oauth_upload_parts( $upload_url_a );
	$stage_id_a      = absint( mcp_editor_oauth_find_value( $upload_data_a, 'staged_file_id' ) );
	$provider_id_a   = mcp_editor_oauth_find_value( $upload_data_a, 'gdrive_id' );
	$upload_expiry_a = mcp_editor_oauth_find_value( $upload_data_a, 'expires_at' );
	$versions_table  = Free_Library_Database::instance()->get_table_name( 'item_versions' );
	// Verify the exact pending row committed by the real upload handler.
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$stage_row_a = $stage_id_a > 0 ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $versions_table, $stage_id_a ) ) : null;
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$transient_a   = is_array( $upload_parts_a ) ? get_transient( 'free_library_du_' . $upload_parts_a['id'] ) : false;
	$service       = new Free_Library_Delegated_Upload_Service();
	$decrypt_state = new ReflectionMethod( Free_Library_Delegated_Upload_Service::class, 'decrypt_state' );
	$state_a       = is_string( $transient_a ) && is_array( $upload_parts_a )
		? $decrypt_state->invoke( $service, $transient_a, $upload_parts_a['id'] )
		: null;
	$upload_json_a = wp_json_encode( $upload_data_a );

	$upload_binding_valid = 200 === $upload_result_a['status'] && 200 === mcp_editor_oauth_tool_status( $upload_result_a )
		&& is_array( $upload_parts_a ) && 1 === preg_match( '/^[A-Za-z0-9_-]+\\.[A-Za-z0-9_-]+$/D', $upload_parts_a['cap'] )
		&& is_object( $stage_row_a ) && 0 === (int) $stage_row_a->item_id && (int) $editor->ID === (int) $stage_row_a->author_id
		&& 'google_drive' === (string) $stage_row_a->source_type && 'pending' === (string) $stage_row_a->readiness_status
		&& 1 === (int) $stage_row_a->provider_managed && is_string( $provider_id_a ) && $provider_id_a === (string) $stage_row_a->source_value
		&& is_numeric( $upload_expiry_a ) && (int) $upload_expiry_a <= $upload_token['credential']->expiresAt
		&& is_string( $transient_a ) && is_array( $state_a ) && $state_a['actor'] === (int) $editor->ID
		&& 'drive' === $state_a['provider'] && $stage_id_a === $state_a['identity']['stage_id']
		&& $provider_id_a === $state_a['identity']['provider_id'] && 'https://www.googleapis.com/upload/drive/v3/files/mcp-editor-drive-stage-0001?upload_id=mcp-editor-session-0001' === $state_a['url']
		// Reference fields use the companion DelegationReferenceV1 API names.
		// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		&& $state_a['ref']['id'] === $upload_token['credential']->credentialId
		&& $state_a['ref']['exp'] === $upload_token['credential']->expiresAt
		// phpcs:enable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		&& hash_equals( $state_a['ref']['binding'], $upload_token['credential']->binding )
		&& false === strpos( $transient_a, 'www.googleapis.com' ) && false === strpos( $transient_a, (string) $provider_id_a )
		&& is_string( $upload_json_a ) && false === strpos( $upload_json_a, 'www.googleapis.com' );
	if ( ! $upload_binding_valid ) {
		WP_CLI::log(
			sprintf(
				'BLOCKED mcp_editor.oauth_upload http=%d,rpc=%d,local_url=%d,stage=%d,state=%d,expiry=%d,ids=%d,http_calls=%d,sdk_error=%d',
				(int) $upload_result_a['status'],
				mcp_editor_oauth_tool_status( $upload_result_a ),
				(int) is_array( $upload_parts_a ),
				(int) is_object( $stage_row_a ),
				(int) is_array( $state_a ),
				(int) is_numeric( $upload_expiry_a ),
				(int) mcp_editor_oauth_google_option( 'mcp_editor_fixture_google_id_count', 0 ),
				(int) mcp_editor_oauth_google_option( 'mcp_editor_fixture_google_http_count', 0 ),
				(int) ( 'unavailable' === mcp_editor_oauth_google_option( 'mcp_editor_fixture_google_transport_error', '' ) )
			)
		);
	}
	mcp_editor_oauth_assert(
		$upload_binding_valid,
		'drive_upload_uses_actual_mcp_and_encrypted_exact_pending_binding'
	);
	$upload_status_a       = mcp_editor_oauth_http(
		'PUT',
		$upload_parts_a['path'],
		null,
		array( 'Content-Range: bytes */512000' )
	);
	$upload_status_data    = $upload_status_a['json'] ?? array();
	$upload_after_status_a = (int) mcp_editor_oauth_google_option( 'mcp_editor_fixture_google_http_count', 0 );
	$swapped_path          = '/wp-json/free-library/v1/uploads/delegated/' . str_repeat( '0', 64 ) . '?upload_cap=' . rawurlencode( $upload_parts_a['cap'] );
	$invalid_swapped       = mcp_editor_oauth_http( 'PUT', $swapped_path, null, array( 'Content-Range: bytes */512000' ) );
	$invalid_forward_count = (int) mcp_editor_oauth_google_option( 'mcp_editor_fixture_google_http_count', 0 );
	$chunk_one             = mcp_editor_oauth_http(
		'PUT',
		$upload_parts_a['path'],
		str_repeat( 'a', 262144 ),
		array( 'Content-Range: bytes 0-262143/512000', 'Content-Type: application/pdf' )
	);
	$chunk_two             = mcp_editor_oauth_http(
		'PUT',
		$upload_parts_a['path'],
		str_repeat( 'b', 249856 ),
		array( 'Content-Range: bytes 262144-511999/512000', 'Content-Type: application/pdf' )
	);
	$forward_headers_safe  = 0 === (int) mcp_editor_oauth_google_option( 'mcp_editor_fixture_google_forward_auth_header_count', -1 )
		&& 0 === (int) mcp_editor_oauth_google_option( 'mcp_editor_fixture_google_forward_redirect_count', -1 )
		&& 'PUT' === (string) mcp_editor_oauth_google_option( 'mcp_editor_fixture_google_forward_method', '' );
	mcp_editor_oauth_assert(
		308 === $upload_status_a['status'] && 0 === (int) ( $upload_status_data['received_bytes'] ?? -1 )
		&& ! isset( $upload_status_a['headers']['location'] ) && false === strpos( $upload_status_a['body'], 'www.googleapis.com' )
		&& 403 === $invalid_swapped['status'] && $invalid_forward_count === $upload_after_status_a
		&& 308 === $chunk_one['status'] && 262144 === (int) ( $chunk_one['json']['received_bytes'] ?? -1 )
		&& 200 === $chunk_two['status'] && true === ( $chunk_two['json']['complete'] ?? false )
		&& array( 'complete', 'id' ) === array_keys( $chunk_two['json'] ?? array() )
		&& (string) ( $chunk_two['json']['id'] ?? '' ) === (string) $provider_id_a
		&& ! isset( $chunk_two['headers']['location'] ) && false === strpos( $chunk_two['body'], 'www.googleapis.com' )
		&& $forward_headers_safe,
		'drive_status_chunk_forwarding_and_sanitized_responses'
	);

	// A second actor has an unrelated actual provider grant and its own exact
	// staged session. A query parameter cannot replace the route-bound ID.
	$upload_result_b = mcp_editor_oauth_tool(
		$admin_full_token['access_token'],
		'library_upload',
		array(
			'action' => 'gdrive_upload_url',
			'data'   => array(
				'file_name' => 'oauth-staged-b.pdf',
				'file_type' => 'application/pdf',
				'file_size' => 512000,
			),
		)
	);
	$upload_data_b   = mcp_editor_oauth_structured( $upload_result_b );
	$upload_url_b    = mcp_editor_oauth_find_url( $upload_data_b, 'upload_url' );
	$upload_parts_b  = mcp_editor_oauth_upload_parts( $upload_url_b );
	$stage_id_b      = absint( mcp_editor_oauth_find_value( $upload_data_b, 'staged_file_id' ) );
	$provider_id_b   = mcp_editor_oauth_find_value( $upload_data_b, 'gdrive_id' );
	// Verify the exact pending row committed by the second real upload handler.
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$stage_row_b = $stage_id_b > 0 ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $versions_table, $stage_id_b ) ) : null;
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$upload_expiry_b  = mcp_editor_oauth_find_value( $upload_data_b, 'expires_at' );
	$swapped_b_path   = is_array( $upload_parts_b )
		? '/wp-json/free-library/v1/uploads/delegated/' . $upload_parts_b['id'] . '?upload_cap=' . rawurlencode( $upload_parts_a['cap'] )
		: '/wp-json/free-library/v1/uploads/delegated/' . str_repeat( '0', 64 ) . '?upload_cap=' . rawurlencode( $upload_parts_a['cap'] );
	$swapped_b_before = (int) mcp_editor_oauth_google_option( 'mcp_editor_fixture_google_http_count', 0 );
	$swapped_b_result = mcp_editor_oauth_http( 'PUT', $swapped_b_path, null, array( 'Content-Range: bytes */512000' ) );
	$swapped_b_after  = (int) mcp_editor_oauth_google_option( 'mcp_editor_fixture_google_http_count', 0 );

	$upload_folder     = (string) mcp_editor_oauth_google_option( 'free_library_upload_folder_id', '' );
	$drive_objects     = mcp_editor_oauth_google_option( 'mcp_editor_fixture_google_objects', array() );
	$placeholders_shut = 'mcp-editor-drive-upload-folder' === $upload_folder
		&& array() === ( $drive_objects[ $upload_folder ]['parents'] ?? null );
	foreach ( array( $provider_id_a, $provider_id_b ) as $placeholder_id ) {
		$placeholder       = $drive_objects[ (string) $placeholder_id ] ?? array();
		$placeholders_shut = $placeholders_shut && array( $upload_folder ) === ( $placeholder['parents'] ?? null )
			&& array() !== ( $placeholder['grants'] ?? array() )
			&& array() === array_intersect( $placeholder['grants'], array( 'anyone', 'domain' ) );
	}
	mcp_editor_oauth_assert(
		$placeholders_shut,
		'drive_upload_placeholders_lie_in_the_closed_folder_without_broad_grants'
	);

	// Exercise the actual private-PDF service and delegated upload projection.
	// These values are fixture-only, non-autoloaded and never emitted.
	update_option( 'free_library_encryption_enable', 1, false );
	update_option( 'free_library_encryption_key', wp_generate_password( 32, true, true ), false );
	update_option( 'free_library_encryption_mimetypes', 'application/pdf', false );
	mcp_editor_oauth_assert(
		true === free_library_should_encrypt( 'application/pdf', 512000, 'oauth-private-fixture' ),
		'private_pdf_storage_preflight_configured'
	);
	$private_pdf_arguments                = array(
		'idempotency_key' => 'oauth-private-pdf-fixture-0001',
		'item'            => array(
			'title'         => 'Unique OAuth fixture private PDF',
			'language_code' => 'en',
			'authors'       => array( array( 'name' => 'Fixture Author' ) ),
		),
		'file'            => array(
			'file_name' => 'oauth-private-fixture',
			'mime_type' => 'application/pdf',
			'file_size' => 512000,
		),
	);
	$private_pdf_versions_before          = mcp_editor_oauth_version_count( $versions_table );
	$private_pdf_ids_before               = (int) mcp_editor_oauth_google_option( 'mcp_editor_fixture_google_id_count', 0 );
	$private_pdf_http_before              = (int) mcp_editor_oauth_google_option( 'mcp_editor_fixture_google_http_count', 0 );
	$private_pdf_acl_before               = (int) mcp_editor_oauth_google_option( 'mcp_editor_fixture_google_private_owner_acl_reads', 0 );
	$private_pdf_preflight                = mcp_editor_oauth_tool(
		$editor_full_token['access_token'],
		'library_private_pdf_import',
		array_merge( $private_pdf_arguments, array( 'action' => 'preflight' ) )
	);
	$private_pdf_preflight_data           = mcp_editor_oauth_structured( $private_pdf_preflight );
	$private_pdf_collision_receipt        = mcp_editor_oauth_find_value( $private_pdf_preflight_data, 'collision_receipt' );
	$private_pdf_preflight_versions_after = mcp_editor_oauth_version_count( $versions_table );
	$private_pdf_preflight_ids_after      = (int) mcp_editor_oauth_google_option( 'mcp_editor_fixture_google_id_count', 0 );
	$private_pdf_preflight_http_after     = (int) mcp_editor_oauth_google_option( 'mcp_editor_fixture_google_http_count', 0 );
	$private_pdf_preflight_acl_after      = (int) mcp_editor_oauth_google_option( 'mcp_editor_fixture_google_private_owner_acl_reads', 0 );
	if ( 200 !== mcp_editor_oauth_tool_status( $private_pdf_preflight ) ) {
		WP_CLI::log(
			sprintf(
				'BLOCKED mcp_editor.oauth_private_preflight http=%d,rpc=%d,storage=%d,database=%d',
				(int) $private_pdf_preflight['status'],
				mcp_editor_oauth_tool_status( $private_pdf_preflight ),
				(int) ( 'mcp_private_import_private_storage_unavailable' === ( $private_pdf_preflight_data['data']['code'] ?? null ) ),
				(int) ( 'mcp_private_import_database_unavailable' === ( $private_pdf_preflight_data['data']['code'] ?? null ) )
			)
		);
	}
	mcp_editor_oauth_assert(
		200 === $private_pdf_preflight['status'] && 200 === mcp_editor_oauth_tool_status( $private_pdf_preflight )
		&& 'preflight' === mcp_editor_oauth_find_value( $private_pdf_preflight_data, 'operation_state' )
		&& is_string( $private_pdf_collision_receipt ) && '' !== $private_pdf_collision_receipt
		&& $private_pdf_versions_before === $private_pdf_preflight_versions_after
		&& $private_pdf_ids_before === $private_pdf_preflight_ids_after
		&& $private_pdf_http_before === $private_pdf_preflight_http_after
		&& $private_pdf_acl_before === $private_pdf_preflight_acl_after,
		'private_pdf_preflight_is_read_only_and_returns_collision_receipt'
	);
	$private_pdf_stage_arguments        = array_merge(
		$private_pdf_arguments,
		array(
			'action'            => 'stage',
			'preflight_receipt' => $private_pdf_collision_receipt,
		)
	);
	$private_pdf_denied_before_versions = mcp_editor_oauth_version_count( $versions_table );
	$private_pdf_denied_before_ids      = (int) mcp_editor_oauth_google_option( 'mcp_editor_fixture_google_id_count', 0 );
	$private_pdf_denied_before_http     = (int) mcp_editor_oauth_google_option( 'mcp_editor_fixture_google_http_count', 0 );
	$private_pdf_denied_before_acl      = (int) mcp_editor_oauth_google_option( 'mcp_editor_fixture_google_private_owner_acl_reads', 0 );
	$private_pdf_scope_denied           = mcp_editor_oauth_tool(
		$content_token['access_token'],
		'library_private_pdf_import',
		$private_pdf_stage_arguments
	);
	mcp_editor_oauth_assert(
		403 === $private_pdf_scope_denied['status'] && 403 === mcp_editor_oauth_tool_status( $private_pdf_scope_denied )
		&& ! empty( $private_pdf_scope_denied['json']['result']['isError'] )
		&& mcp_editor_oauth_version_count( $versions_table ) === $private_pdf_denied_before_versions
		&& (int) mcp_editor_oauth_google_option( 'mcp_editor_fixture_google_id_count', 0 ) === $private_pdf_denied_before_ids
		&& (int) mcp_editor_oauth_google_option( 'mcp_editor_fixture_google_http_count', 0 ) === $private_pdf_denied_before_http
		&& (int) mcp_editor_oauth_google_option( 'mcp_editor_fixture_google_private_owner_acl_reads', 0 ) === $private_pdf_denied_before_acl,
		'private_pdf_stage_requires_import_before_any_side_effect'
	);
	$private_pdf_stage_before_versions = mcp_editor_oauth_version_count( $versions_table );
	$private_pdf_stage_before_ids      = (int) mcp_editor_oauth_google_option( 'mcp_editor_fixture_google_id_count', 0 );
	$private_pdf_stage_before_http     = (int) mcp_editor_oauth_google_option( 'mcp_editor_fixture_google_http_count', 0 );
	$private_pdf_stage_before_acl      = (int) mcp_editor_oauth_google_option( 'mcp_editor_fixture_google_private_owner_acl_reads', 0 );
	$private_pdf_stage                 = mcp_editor_oauth_tool(
		$editor_full_token['access_token'],
		'library_private_pdf_import',
		$private_pdf_stage_arguments
	);
	$private_pdf_stage_data            = mcp_editor_oauth_structured( $private_pdf_stage );
	$private_pdf_stage_id              = absint( mcp_editor_oauth_find_value( $private_pdf_stage_data, 'staged_version_id' ) );
	$private_pdf_upload_url            = mcp_editor_oauth_find_url( $private_pdf_stage_data, 'upload_url' );
	$private_pdf_upload                = mcp_editor_oauth_upload_parts( $private_pdf_upload_url );
	// Read the exact pending row written by the native private-PDF path.
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$private_pdf_stage_row = 0 < $private_pdf_stage_id
		? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $versions_table, $private_pdf_stage_id ), ARRAY_A )
		: null;
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$private_pdf_response_json        = wp_json_encode( $private_pdf_stage['json'] ?? array() );
	$private_pdf_stage_expiry         = mcp_editor_oauth_find_value( $private_pdf_stage_data, 'expires_at' );
	$private_pdf_stage_ids_after      = (int) mcp_editor_oauth_google_option( 'mcp_editor_fixture_google_id_count', 0 );
	$private_pdf_stage_http_after     = (int) mcp_editor_oauth_google_option( 'mcp_editor_fixture_google_http_count', 0 );
	$private_pdf_stage_acl_after      = (int) mcp_editor_oauth_google_option( 'mcp_editor_fixture_google_private_owner_acl_reads', 0 );
	$private_pdf_stage_versions_after = mcp_editor_oauth_version_count( $versions_table );
	mcp_editor_oauth_assert(
		200 === $private_pdf_stage['status'] && 200 === mcp_editor_oauth_tool_status( $private_pdf_stage )
		&& 'staged' === mcp_editor_oauth_find_value( $private_pdf_stage_data, 'operation_state' )
		&& 0 < $private_pdf_stage_id && (int) mcp_editor_oauth_find_value( $private_pdf_stage_data, 'owner_user_id' ) === (int) $editor->ID
		&& is_array( $private_pdf_stage_row ) && 0 === (int) $private_pdf_stage_row['item_id']
		&& (int) $editor->ID === (int) $private_pdf_stage_row['author_id']
		&& 'google_drive' === (string) $private_pdf_stage_row['source_type']
		&& 'pending' === (string) $private_pdf_stage_row['readiness_status']
		&& 1 === (int) $private_pdf_stage_row['provider_managed']
		&& 'mcp-editor-drive-stage-0003' === (string) $private_pdf_stage_row['source_value']
		&& 'oauth-private-fixture' === (string) $private_pdf_stage_row['original_filename']
		&& $private_pdf_stage_versions_after === $private_pdf_stage_before_versions + 1
		&& $private_pdf_stage_ids_after === $private_pdf_stage_before_ids + 1 && 4 === $private_pdf_stage_ids_after
		&& $private_pdf_stage_http_after === $private_pdf_stage_before_http + 1
		&& $private_pdf_stage_acl_after === $private_pdf_stage_before_acl + 1 && 1 === $private_pdf_stage_acl_after
		&& 'mcp-editor-drive-stage-0003' === (string) mcp_editor_oauth_google_option( 'mcp_editor_fixture_google_private_create_id', '' )
		&& 1 === (int) mcp_editor_oauth_google_option( 'mcp_editor_fixture_google_private_create_no_parents', 0 )
		&& 1 === (int) mcp_editor_oauth_google_option( 'mcp_editor_fixture_google_private_create_ignore_default_visibility', 0 )
		&& is_array( $private_pdf_upload ) && 1 === preg_match( '/^[A-Za-z0-9_-]+\\.[A-Za-z0-9_-]+$/D', $private_pdf_upload['cap'] )
		&& is_numeric( $private_pdf_stage_expiry ) && (int) $private_pdf_stage_expiry <= $editor_full_token['credential']->expiresAt
		&& is_string( $private_pdf_response_json ) && false === strpos( $private_pdf_response_json, 'www.googleapis.com' )
		&& false === strpos( $private_pdf_response_json, 'mcp-editor-session-0003' )
		&& is_string( $private_pdf_stage_row['source_metadata'] ?? null )
		&& false === strpos( $private_pdf_stage_row['source_metadata'], 'www.googleapis.com' )
		&& false === strpos( $private_pdf_stage_row['source_metadata'], 'mcp-editor-session-0003' ),
		'private_pdf_stage_persists_one_owned_pending_row_and_projects_only_local_capability'
	);
	$private_pdf_row_before_replay      = $private_pdf_stage_row;
	$private_pdf_versions_before_replay = $private_pdf_stage_versions_after;
	$private_pdf_ids_before_replay      = $private_pdf_stage_ids_after;
	$private_pdf_http_before_replay     = $private_pdf_stage_http_after;
	$private_pdf_acl_before_replay      = $private_pdf_stage_acl_after;
	$private_pdf_replay                 = mcp_editor_oauth_tool(
		$editor_full_token['access_token'],
		'library_private_pdf_import',
		$private_pdf_stage_arguments
	);
	$private_pdf_replay_data            = mcp_editor_oauth_structured( $private_pdf_replay );
	$private_pdf_replay_id              = absint( mcp_editor_oauth_find_value( $private_pdf_replay_data, 'staged_version_id' ) );
	$private_pdf_replay_url             = mcp_editor_oauth_find_url( $private_pdf_replay_data, 'upload_url' );
	$private_pdf_replay_part            = mcp_editor_oauth_upload_parts( $private_pdf_replay_url );
	$private_pdf_replay_expiry          = mcp_editor_oauth_find_value( $private_pdf_replay_data, 'expires_at' );
	$private_pdf_acl_after_replay       = (int) mcp_editor_oauth_google_option( 'mcp_editor_fixture_google_private_owner_acl_reads', 0 );
	// Replay rechecks the current owner-only ACL before returning another capability.
	// Read the row again to prove that it does not allocate another version or Drive file.
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$private_pdf_row_after_replay = 0 < $private_pdf_stage_id
		? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $versions_table, $private_pdf_stage_id ), ARRAY_A )
		: null;
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	mcp_editor_oauth_assert(
		200 === $private_pdf_replay['status'] && 200 === mcp_editor_oauth_tool_status( $private_pdf_replay )
		&& $private_pdf_stage_id === $private_pdf_replay_id
		&& 'staged' === mcp_editor_oauth_find_value( $private_pdf_replay_data, 'operation_state' )
		&& (int) mcp_editor_oauth_find_value( $private_pdf_replay_data, 'owner_user_id' ) === (int) $editor->ID
		&& is_array( $private_pdf_replay_part ) && $private_pdf_replay_url !== $private_pdf_upload_url
		&& $private_pdf_replay_part['cap'] !== $private_pdf_upload['cap']
		&& 1 === preg_match( '/^[A-Za-z0-9_-]+\\.[A-Za-z0-9_-]+$/D', $private_pdf_replay_part['cap'] )
		&& is_numeric( $private_pdf_replay_expiry ) && (int) $private_pdf_replay_expiry <= $editor_full_token['credential']->expiresAt
		&& $private_pdf_row_before_replay === $private_pdf_row_after_replay
		&& $private_pdf_acl_after_replay === $private_pdf_acl_before_replay + 1 && 2 === $private_pdf_acl_after_replay
		&& mcp_editor_oauth_version_count( $versions_table ) === $private_pdf_versions_before_replay
		&& (int) mcp_editor_oauth_google_option( 'mcp_editor_fixture_google_id_count', 0 ) === $private_pdf_ids_before_replay
		&& (int) mcp_editor_oauth_google_option( 'mcp_editor_fixture_google_http_count', 0 ) === $private_pdf_http_before_replay,
		'private_pdf_stage_replay_rechecks_owner_acl_without_second_allocation'
	);
	$private_pdf_status_first  = mcp_editor_oauth_http( 'PUT', $private_pdf_upload['path'], null, array( 'Content-Range: bytes */512000' ) );
	$private_pdf_status_replay = mcp_editor_oauth_http( 'PUT', $private_pdf_replay_part['path'], null, array( 'Content-Range: bytes */512000' ) );
	mcp_editor_oauth_assert(
		308 === $private_pdf_status_first['status'] && 308 === $private_pdf_status_replay['status']
		&& 0 === (int) ( $private_pdf_status_first['json']['received_bytes'] ?? -1 )
		&& 0 === (int) ( $private_pdf_status_replay['json']['received_bytes'] ?? -1 )
		&& ! isset( $private_pdf_status_first['headers']['location'] ) && ! isset( $private_pdf_status_replay['headers']['location'] )
		&& false === strpos( $private_pdf_status_first['body'], 'www.googleapis.com' )
		&& false === strpos( $private_pdf_status_replay['body'], 'www.googleapis.com' ),
		'private_pdf_original_and_replay_capabilities_accept_cookieless_status_checks'
	);
	$bad_query_override         = $upload_parts_a['path'] . '&upload_id=mcp-editor-session-0002';
	$query_override_result      = mcp_editor_oauth_http(
		'PUT',
		$bad_query_override,
		null,
		array( 'Content-Range: bytes */512000' )
	);
	$query_override_session     = (string) mcp_editor_oauth_google_option( 'mcp_editor_fixture_google_last_session', '' );
	$forward_before_revoked     = (int) mcp_editor_oauth_google_option( 'mcp_editor_fixture_google_http_count', 0 );
	$revoke_a                   = $runtime->provider->revokeGrant( $upload_token['grant_id'], (int) $editor->ID );
	$revoked_cap_a              = mcp_editor_oauth_http(
		'PUT',
		$upload_parts_a['path'],
		null,
		array( 'Content-Range: bytes */512000' )
	);
	$revoked_private_pdf_first  = mcp_editor_oauth_http(
		'PUT',
		$private_pdf_upload['path'],
		null,
		array( 'Content-Range: bytes */512000' )
	);
	$revoked_private_pdf_replay = mcp_editor_oauth_http(
		'PUT',
		$private_pdf_replay_part['path'],
		null,
		array( 'Content-Range: bytes */512000' )
	);
	$revoked_forward_count      = (int) mcp_editor_oauth_google_option( 'mcp_editor_fixture_google_http_count', 0 );
	$token_b_still_works        = mcp_editor_oauth_tool( $admin_full_token['access_token'], 'library_get', array( 'resource' => 'capabilities' ) );
	$status_b                   = mcp_editor_oauth_http(
		'PUT',
		$upload_parts_b['path'],
		null,
		array( 'Content-Range: bytes */512000' )
	);
	$upload_probe_count         = (int) mcp_editor_oauth_google_option( 'mcp_editor_fixture_google_http_count', 0 );
	mcp_editor_oauth_assert(
		200 === $upload_result_b['status'] && is_array( $upload_parts_b )
		&& is_object( $stage_row_b ) && 0 === (int) $stage_row_b->item_id && (int) $admin->ID === (int) $stage_row_b->author_id
		&& 'google_drive' === (string) $stage_row_b->source_type && 'pending' === (string) $stage_row_b->readiness_status
		&& (string) $provider_id_b === (string) $stage_row_b->source_value
		&& is_numeric( $upload_expiry_b ) && (int) $upload_expiry_b <= $admin_full_token['credential']->expiresAt
		&& 403 === $swapped_b_result['status'] && $swapped_b_before === $swapped_b_after
		&& 308 === $query_override_result['status'] && 'mcp-editor-session-0001' === $query_override_session
		&& null === $revoke_a && in_array( $revoked_cap_a['status'], array( 403, 410 ), true )
		&& in_array( $revoked_private_pdf_first['status'], array( 403, 410 ), true )
		&& in_array( $revoked_private_pdf_replay['status'], array( 403, 410 ), true )
		&& $revoked_forward_count === $forward_before_revoked
		&& 200 === mcp_editor_oauth_tool_status( $token_b_still_works ) && 308 === $status_b['status']
		&& 10 === $upload_probe_count
		&& 4 === (int) mcp_editor_oauth_google_option( 'mcp_editor_fixture_google_id_count', 0 )
		&& 2 === (int) mcp_editor_oauth_google_option( 'mcp_editor_fixture_google_private_owner_acl_reads', 0 )
		&& 'mcp-editor-session-0002' === (string) mcp_editor_oauth_google_option( 'mcp_editor_fixture_google_last_session', '' ),
		'grant_revoke_invalidates_bound_cap_without_cross_grant_replacement'
	);
	$admin_media_item     = mcp_editor_oauth_tool(
		$admin_full_token['access_token'],
		'library_get',
		array(
			'resource' => 'item',
			'id'       => $public_item_id,
			'response' => array( 'mode' => 'full' ),
		)
	);
	$admin_media_document = mcp_editor_oauth_tool(
		$admin_full_token['access_token'],
		'library_get',
		array(
			'resource' => 'document_resource',
			'id'       => $public_item_id,
		)
	);
	$admin_media_reader   = mcp_editor_oauth_tool(
		$admin_full_token['access_token'],
		'library_get',
		array(
			'resource' => 'reader_version',
			'id'       => $protected_media['version_id'],
		)
	);
	$admin_media_paths    = array(
		mcp_editor_oauth_local_url_path( mcp_editor_oauth_find_url( mcp_editor_oauth_structured( $admin_media_item ), 'thumbnail_url' ) ),
		mcp_editor_oauth_local_url_path( mcp_editor_oauth_find_url( mcp_editor_oauth_structured( $admin_media_document ), 'download_url' ) ),
		mcp_editor_oauth_local_url_path( mcp_editor_oauth_find_url( mcp_editor_oauth_structured( $admin_media_reader ), 'asset_url' ) ),
	);
	foreach ( $admin_media_paths as $index => $media_path ) {
		mcp_editor_oauth_assert( is_string( $media_path ) && 200 === mcp_editor_oauth_http( 'GET', $media_path )['status'], 'pre_revoke_media_' . $index );
	}
	$runtime->provider->revokeGrant( $admin_full_token['grant_id'], (int) $admin->ID );
	foreach ( $admin_media_paths as $index => $media_path ) {
		mcp_editor_oauth_assert( in_array( mcp_editor_oauth_http( 'GET', $media_path )['status'], array( 401, 403, 404 ), true ), 'grant_revoke_media_' . $index );
	}
	$native_after_oauth = mcp_editor_oauth_mcp_with_headers( 'initialize', array(), $native_headers );
	mcp_editor_oauth_assert(
		200 === $native_after_oauth['status'],
		'native_application_password_survives_oauth_policy_and_revoke_checks'
	);
	printf( "PASS mcp_editor.oauth assertions=%d\n", (int) $GLOBALS['mcp_editor_oauth_assertions'] );
} catch ( Throwable $error ) {
	$error_class = sanitize_key( get_class( $error ) );
	$error_file  = sanitize_key( basename( $error->getFile() ) );
	$error_line  = (int) $error->getLine();
	// The standalone CLI fixture emits only a sanitized fixed-format diagnostic.
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Error details are sanitized before writing to the runner's STDERR stream.
	fwrite( STDERR, sprintf( "BLOCKED mcp_editor.oauth type=%s,file=%s,line=%d\n", $error_class, $error_file, $error_line ) );
	exit( 2 );
}

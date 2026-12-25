<?php
/**
 * Disposable-only trusted settings for the actual MCP Connect plugin.
 *
 * @package FreeLibrary
 */

use WpMcpConnect\Infrastructure\MySql\Binding;
use WpMcpConnect\Infrastructure\MySql\Tables;
use WpMcpConnect\WordPress\Configuration;
use WpMcpConnect\WordPress\OperatorSettings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( '1' === getenv( 'MCP_EDITOR_COMPOSITION' ) && defined( 'WP_CLI' ) && true === WP_CLI ) {
	register_shutdown_function(
		static function (): void {
			$failure = error_get_last();
			if ( is_array( $failure ) && in_array( $failure['type'], array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR ), true ) ) {
				// Only bounded type/file/line diagnostics leave the disposable CLI.
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Never serializes the potentially sensitive error message.
				fwrite( STDERR, sprintf( "BLOCKED mcp_editor.composition_bootstrap type=%d,file=%s,line=%d\n", $failure['type'], sanitize_key( basename( $failure['file'] ) ), $failure['line'] ) );
			}
		}
	);
}

/**
 * Supply immutable, fixture-owned MCP Connect settings before the plugin boots.
 *
 * @return OperatorSettings
 * @throws RuntimeException When the isolated fixture origin does not match WordPress.
 */
function wp_mcp_connect_settings(): OperatorSettings {
	// The runtime origin is a fixture-owned local file, not a remote URL.
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads the fixed isolated runtime origin file.
	$origin_contents = file_get_contents( '/run/mcp-editor-runtime/origin' );
	$origin          = is_string( $origin_contents ) ? rtrim( trim( $origin_contents ), '/' ) : '';
	$site_url        = rtrim( home_url( '/' ), '/' );
	$origin_parts    = wp_parse_url( $origin );
	$site_parts      = wp_parse_url( $site_url );
	if ( ! is_array( $origin_parts ) || ! is_array( $site_parts )
		|| 'https' !== ( $origin_parts['scheme'] ?? '' ) || 'https' !== ( $site_parts['scheme'] ?? '' )
		|| 'localhost' !== ( $origin_parts['host'] ?? '' ) || 'localhost' !== ( $site_parts['host'] ?? '' )
		|| (int) ( $origin_parts['port'] ?? 0 ) !== (int) ( $site_parts['port'] ?? 0 )
		|| array_intersect( array( 'path', 'query', 'fragment', 'user', 'pass' ), array_keys( $origin_parts ) )
		|| array_intersect( array( 'query', 'fragment', 'user', 'pass' ), array_keys( $site_parts ) )
		|| ! preg_match( '#^(?:/[A-Za-z0-9._~-]+)*$#D', (string) ( $site_parts['path'] ?? '' ) ) ) {
		throw new RuntimeException( 'Fixture origin does not match WordPress home.' );
	}

	$binding       = new Binding(
		'0123456789abcdef0123456789abcdef0123456789abcdef',
		1,
		$site_url . '/mcp-connect'
	);
	$configuration = new Configuration(
		$binding,
		$site_url,
		'/run/mcp-editor-runtime/keys',
		array( '/var/www/html' )
	);
	// MCP Connect requires its PDO factory for the disposable MySQL integration fixture.
	// phpcs:disable WordPress.DB.RestrictedClasses.mysql__PDO
	$connection = static function (): PDO {
		$host = DB_HOST;
		$port = 3306;
		if ( false !== strpos( $host, ':' ) ) {
			$parts = explode( ':', $host, 2 );
			$host  = $parts[0];
			$port  = (int) $parts[1];
		}
		$dsn = sprintf(
			'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
			$host,
			$port,
			DB_NAME
		);
		return new PDO(
			$dsn,
			DB_USER,
			DB_PASSWORD,
			array(
				PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
				PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
				PDO::ATTR_EMULATE_PREPARES   => false,
			)
		);
	};
	// phpcs:enable WordPress.DB.RestrictedClasses.mysql__PDO
	$account_enabled = static fn( int $actor ): bool => 'yes' !== get_user_meta( $actor, 'fixture_oauth_blocked', true )
		&& ( '1' !== getenv( 'MCP_EDITOR_COMPOSITION' )
			|| ( function_exists( 'iarf_user_is_approved' ) && iarf_user_is_approved( $actor ) ) );

	return new OperatorSettings( $configuration, new Tables( 'wp_' ), $connection, $account_enabled );
}

// Keep OAuth acceptance media outside the WordPress document root and inside
// the existing UID-33 private runtime volume. The directory is created lazily
// by Local_Storage when the acceptance seeds its synthetic files.
add_filter(
	'free_library_private_media_root',
	static fn(): string => '/run/mcp-editor-runtime/protected'
);

// Native acceptance has already completed before this optional fixture is
// mounted. Add an approval seam only for the OAuth overlay, using disposable
// user metadata so account containment can be toggled between HTTP requests.
if ( '' !== getenv( 'QUAL_CONNECT_DIRECTORY' ) && '1' !== getenv( 'MCP_EDITOR_COMPOSITION' ) && ! function_exists( 'iarf_user_is_approved' ) ) {
	/**
	 * Return the isolated OAuth fixture's current account approval state.
	 *
	 * @param int $user_id WordPress principal.
	 * @return bool Current fixture approval.
	 */
	function iarf_user_is_approved( $user_id ) {
		return 'no' !== get_user_meta( (int) $user_id, 'fixture_oauth_approved', true );
	}
}

/**
 * Install the fixture-only Google SDK transport for actual Drive initiation.
 *
 * The real MCP handler, Drive API, staged row, delegated upload service and
 * REST transfer route remain in use. The SDK's ID, folder, file and permission
 * calls are answered by bounded in-memory Guzzle responses, each request in one
 * exact order; the resumable PATCH/PUT is handled by the runner's exact-host
 * WordPress HTTP fixture.
 *
 * @param mixed           $result Existing short-circuit result.
 * @param WP_REST_Server  $server REST server.
 * @param WP_REST_Request $request Current request.
 * @return mixed Unchanged pre-dispatch result.
 */
add_filter(
	'rest_pre_dispatch',
	static function ( $result, $server, $request ) {
		unset( $server );
		if ( ( null !== $result && false !== $result ) || ! $request instanceof WP_REST_Request
			|| '/free-library/v1/mcp' !== $request->get_route()
			|| 'enabled' !== get_option( 'mcp_editor_fixture_google_transport', '' ) ) {
			return $result;
		}
		$message = $request->get_json_params();
		if ( ! is_array( $message ) || 'tools/call' !== ( $message['method'] ?? '' ) ) {
			return $result;
		}
		$tool              = $message['params']['name'] ?? '';
		$arguments         = $message['params']['arguments'] ?? array();
		$drive_upload      = 'library_upload' === $tool && is_array( $arguments ) && 'gdrive_upload_url' === ( $arguments['action'] ?? '' );
		$private_pdf_stage = 'library_private_pdf_import' === $tool && is_array( $arguments ) && 'stage' === ( $arguments['action'] ?? '' );
		if ( ! $drive_upload && ! $private_pdf_stage ) {
			return $result;
		}

		try {
			require_once WP_PLUGIN_DIR . '/free-library/vendor/autoload.php';
			$credentials = Free_Library_Google_OAuth_Credentials::get_client_credentials( 'drive' );
			$client      = new Google_Client();
			$client->setClientId( $credentials['client_id'] );
			$client->setClientSecret( $credentials['client_secret'] );
			$client->setAccessToken(
				array(
					'access_token' => 'fixture-drive-access-token',
					'token_type'   => 'Bearer',
					'created'      => time(),
					'expires_in'   => 3600,
				)
			);
			$private_file_created = 'mcp-editor-drive-stage-0003' === get_option( 'mcp_editor_fixture_google_private_create_id', '' );
			$folder_id            = 'mcp-editor-drive-upload-folder';
			// Every provider call this request may make, in order. A first upload
			// creates and closes the folder; a later one only proves it.
			if ( $private_pdf_stage ) {
				$steps = $private_file_created ? array( 'private_acl' ) : array( 'generate_id', 'private_create', 'private_acl' );
			} else {
				$folder_steps = 0 === (int) get_option( 'mcp_editor_fixture_google_id_count', 0 )
					? array( 'generate_id', 'folder_create', 'acl_list', 'acl_proof', 'acl_proof' )
					: array( 'folder_details', 'acl_proof' );
				$steps        = array_merge( $folder_steps, array( 'generate_id', 'file_create', 'acl_list', 'acl_delete', 'acl_proof' ) );
			}
			$step_count = count( $steps );
			$object_id  = '';
			$id_handler = static function ( $provider_request, array $options ) use ( $folder_id, &$private_file_created, &$steps, &$object_id ) {
				unset( $options );
				$step        = array_shift( $steps );
				$request_uri = is_object( $provider_request ) && method_exists( $provider_request, 'getUri' )
					? wp_parse_url( (string) $provider_request->getUri() )
					: false;
				$query       = array();
				if ( is_array( $request_uri ) && isset( $request_uri['query'] ) ) {
					parse_str( (string) $request_uri['query'], $query );
				}
				if ( ! is_object( $provider_request ) || ! method_exists( $provider_request, 'getMethod' ) || ! is_array( $request_uri )
					|| 'https' !== ( $request_uri['scheme'] ?? '' ) || 'www.googleapis.com' !== ( $request_uri['host'] ?? '' )
					|| ( isset( $request_uri['port'] ) && 443 !== (int) $request_uri['port'] )
					|| isset( $request_uri['user'] ) || isset( $request_uri['pass'] ) || isset( $request_uri['fragment'] ) ) {
					return new RuntimeException( 'Unexpected fixture provider request.' );
				}

				$request_method = $provider_request->getMethod();
				$request_path   = (string) ( $request_uri['path'] ?? '' );
				$query_parts    = '' === (string) ( $request_uri['query'] ?? '' ) ? array() : explode( '&', (string) $request_uri['query'] );
				$body           = method_exists( $provider_request, 'getBody' ) ? (string) $provider_request->getBody() : '';
				$respond        = static function ( array $data ) {
					$payload = wp_json_encode( $data );
					if ( ! is_string( $payload ) ) {
						return new RuntimeException( 'Fixture Drive response is unavailable.' );
					}
					return new GuzzleHttp\Psr7\Response( 200, array( 'Content-Type' => 'application/json' ), $payload );
				};

				if ( 'generate_id' === $step && 'GET' === $request_method && '/drive/v3/files/generateIds' === $request_path
					&& 1 === count( $query_parts ) && array( 'count' ) === array_keys( $query ) && '1' === (string) $query['count']
					&& '' === $body ) {
					$drive_id_count = (int) get_option( 'mcp_editor_fixture_google_id_count', 0 );
					if ( $drive_id_count >= 4 ) {
						return new RuntimeException( 'Fixture Drive ID limit exceeded.' );
					}
					++$drive_id_count;
					update_option( 'mcp_editor_fixture_google_id_count', $drive_id_count, false );
					// The first ID is the upload folder's, the other three are files'.
					$object_id = 1 === $drive_id_count ? $folder_id : sprintf( 'mcp-editor-drive-stage-%04d', $drive_id_count - 1 );

					return $respond(
						array(
							'kind' => 'drive#generatedIds',
							'ids'  => array( $object_id ),
						)
					);
				}

				// The objects of the ordinary uploads, as the provider would hold them.
				$objects = get_option( 'mcp_editor_fixture_google_objects', array() );
				$objects = is_array( $objects ) ? $objects : array();

				if ( ( 'folder_create' === $step || 'file_create' === $step ) && 'POST' === $request_method && '/drive/v3/files' === $request_path
					&& array( 'fields=id' ) === $query_parts && ! isset( $objects[ $object_id ] ) ) {
					$metadata   = json_decode( $body, true );
					$file_names = array(
						'mcp-editor-drive-stage-0001' => 'oauth-staged-a.pdf',
						'mcp-editor-drive-stage-0002' => 'oauth-staged-b.pdf',
					);
					$expected   = 'folder_create' === $step
						? array(
							'id'       => $folder_id,
							'mimeType' => 'application/vnd.google-apps.folder',
							'name'     => 'Free Library private uploads',
						)
						: array(
							'id'       => $object_id,
							'mimeType' => 'application/pdf',
							'name'     => $file_names[ $object_id ] ?? '',
							'parents'  => array( $folder_id ),
						);
					if ( is_array( $metadata ) ) {
						ksort( $metadata );
					}
					if ( $metadata !== $expected ) {
						return new RuntimeException( 'Unexpected fixture Drive file metadata.' );
					}
					// A new file arrives with a domain-wide default grant, which
					// the Library has to remove before it opens a session.
					$objects[ $object_id ] = array(
						'parents' => $expected['parents'] ?? array(),
						'grants'  => 'file_create' === $step
							? array(
								'fixture-owner'  => 'user',
								'fixture-domain' => 'domain',
							)
							: array( 'fixture-owner' => 'user' ),
					);
					update_option( 'mcp_editor_fixture_google_objects', $objects, false );

					return $respond( array( 'id' => $object_id ) );
				}

				if ( 'folder_details' === $step && 'GET' === $request_method && '/drive/v3/files/' . $folder_id === $request_path
					&& array( 'fields' ) === array_keys( $query ) && 1 === count( $query_parts )
					&& 'id,mimeType,trashed' === $query['fields'] && '' === $body && isset( $objects[ $folder_id ] ) ) {
					$object_id = $folder_id;

					return $respond(
						array(
							'id'       => $folder_id,
							'mimeType' => 'application/vnd.google-apps.folder',
							'trashed'  => false,
						)
					);
				}

				if ( ( 'acl_list' === $step || 'acl_proof' === $step ) && 'GET' === $request_method
					&& '/drive/v3/files/' . $object_id . '/permissions' === $request_path && isset( $objects[ $object_id ] )
					&& 2 === count( $query_parts ) && 2 === count( $query )
					&& '100' === (string) ( $query['pageSize'] ?? '' )
					&& ( 'acl_list' === $step ? 'nextPageToken,permissions(id,type)' : 'nextPageToken,permissions(id,type,role)' ) === (string) ( $query['fields'] ?? '' )
					&& '' === $body ) {
					$permissions = array();
					foreach ( $objects[ $object_id ]['grants'] as $grant_id => $grant_type ) {
						$permissions[] = array(
							'id'   => $grant_id,
							'type' => $grant_type,
							'role' => 'user' === $grant_type ? 'owner' : 'reader',
						);
					}

					if ( array() === $steps ) {
						// Every step is done, so a session may open for this file.
						update_option( 'mcp_editor_fixture_google_proved', $object_id, false );
					}

					return $respond( array( 'permissions' => $permissions ) );
				}

				if ( 'acl_delete' === $step && 'DELETE' === $request_method
					&& '/drive/v3/files/' . $object_id . '/permissions/fixture-domain' === $request_path
					&& array() === $query_parts && '' === $body && isset( $objects[ $object_id ]['grants']['fixture-domain'] ) ) {
					unset( $objects[ $object_id ]['grants']['fixture-domain'] );
					update_option( 'mcp_editor_fixture_google_objects', $objects, false );

					return new GuzzleHttp\Psr7\Response( 204 );
				}

				if ( 'private_create' === $step && 'POST' === $request_method && '/drive/v3/files' === $request_path
					&& 2 === count( $query_parts ) && 2 === count( $query )
					&& 'id' === (string) ( $query['fields'] ?? '' )
					&& in_array( (string) ( $query['ignoreDefaultVisibility'] ?? '' ), array( '1', 'true' ), true )
					&& ! $private_file_created && 4 === (int) get_option( 'mcp_editor_fixture_google_id_count', 0 )
					&& method_exists( $provider_request, 'getBody' ) ) {
					$body = $provider_request->getBody();
					if ( ! is_object( $body ) || ! method_exists( $body, '__toString' ) ) {
						return new RuntimeException( 'Unexpected fixture Drive file metadata.' );
					}
					$metadata = json_decode( (string) $body, true );
					if ( ! is_array( $metadata ) || 3 !== count( $metadata )
						|| array_diff( array_keys( $metadata ), array( 'id', 'name', 'mimeType' ) )
						|| 'mcp-editor-drive-stage-0003' !== ( $metadata['id'] ?? null )
						|| 'free-library-private-upload-mcp-editor-drive-stage-0003.pdf' !== ( $metadata['name'] ?? null )
						|| 'application/pdf' !== ( $metadata['mimeType'] ?? null ) ) {
						return new RuntimeException( 'Unexpected fixture Drive file metadata.' );
					}
					$payload = wp_json_encode( array( 'id' => 'mcp-editor-drive-stage-0003' ) );
					if ( ! is_string( $payload ) ) {
						return new RuntimeException( 'Fixture Drive file response is unavailable.' );
					}
					update_option( 'mcp_editor_fixture_google_private_create_id', 'mcp-editor-drive-stage-0003', false );
					update_option( 'mcp_editor_fixture_google_private_create_no_parents', 1, false );
					update_option( 'mcp_editor_fixture_google_private_create_ignore_default_visibility', 1, false );
					$private_file_created = true;

					return new GuzzleHttp\Psr7\Response( 200, array( 'Content-Type' => 'application/json' ), $payload );
				}

				$permissions_path = '/drive/v3/files/mcp-editor-drive-stage-0003/permissions';
				if ( 'private_acl' === $step && 'GET' === $request_method && $permissions_path === $request_path
					&& $private_file_created
					&& 'mcp-editor-drive-stage-0003' === get_option( 'mcp_editor_fixture_google_private_create_id', '' )
					&& 2 === count( $query_parts ) && 2 === count( $query )
					&& '100' === (string) ( $query['pageSize'] ?? '' )
					&& 'nextPageToken,permissions(id,type,role)' === (string) ( $query['fields'] ?? '' ) ) {
					$acl_reads = (int) get_option( 'mcp_editor_fixture_google_private_owner_acl_reads', 0 ) + 1;
					update_option( 'mcp_editor_fixture_google_private_owner_acl_reads', $acl_reads, false );
					$payload = wp_json_encode(
						array(
							'permissions' => array(
								array(
									'id'   => 'fixture-owner',
									'type' => 'user',
									'role' => 'owner',
								),
							),
						)
					);
					if ( ! is_string( $payload ) ) {
						return new RuntimeException( 'Fixture Drive permissions response is unavailable.' );
					}
					if ( array() === $steps ) {
						update_option( 'mcp_editor_fixture_google_proved', 'mcp-editor-drive-stage-0003', false );
					}

					return new GuzzleHttp\Psr7\Response( 200, array( 'Content-Type' => 'application/json' ), $payload );
				}

				return new RuntimeException( 'Unexpected fixture provider request.' );
			};
			$mock       = new GuzzleHttp\Handler\MockHandler( array_fill( 0, $step_count, $id_handler ) );
			$client->setHttpClient(
				new GuzzleHttp\Client(
					array( 'handler' => GuzzleHttp\HandlerStack::create( $mock ) )
				)
			);

			$api = Free_Library_Google_Drive_API::instance();
			foreach ( array( 'client', 'client_credentials' ) as $property_name ) {
				$property = new ReflectionProperty( $api, $property_name );
				$property->setValue( $api, 'client' === $property_name ? $client : $credentials );
			}
		} catch ( Throwable $error ) {
			// Fail closed. The acceptance assertion will see the ordinary finite
			// MCP failure; no exception text or credential enters the response.
			update_option( 'mcp_editor_fixture_google_transport_error', 'unavailable', false );
			return new WP_Error( 'mcp_editor_fixture_transport_unavailable', 'Fixture provider transport is unavailable.', array( 'status' => 503 ) );
		}

		return $result;
	},
	10,
	3
);

/**
 * Capture the WordPress principal after native permissions and dispatch policy.
 * Cookieless capability requests must remain anonymous at the WP layer.
 *
 * @param mixed           $response Existing dispatch result.
 * @param WP_REST_Request $request Current request.
 * @param string          $route Matched route.
 * @param array           $handler Registered handler.
 * @return mixed Unchanged dispatch result.
 */
add_filter(
	'rest_dispatch_request',
	static function ( $response, $request, $route, $handler ) {
		unset( $route, $handler );
		if ( ( null === $response || false === $response ) && $request instanceof WP_REST_Request
			&& is_string( $request->get_param( 'media_cap' ) ) && '' !== $request->get_param( 'media_cap' )
			&& 1 === preg_match( '~^/free-library/v1/(?:media/items/[0-9]+/cover/(?:thumbnail|og)|downloads/version/[0-9]+|reader/(?:versions|assets)/[0-9]+)$~D', $request->get_route() ) ) {
			$probe = get_option( 'mcp_editor_oauth_media_actor_probe', array() );
			$probe = is_array( $probe ) ? $probe : array();
			update_option(
				'mcp_editor_oauth_media_actor_probe',
				array(
					'count' => (int) ( $probe['count'] ?? 0 ) + 1,
					'actor' => (int) get_current_user_id(),
					'route' => sanitize_key( str_replace( '/', '_', trim( $request->get_route(), '/' ) ) ),
					'phase' => 'after_permissions',
				),
				false
			);
		}
		return $response;
	},
	PHP_INT_MAX,
	4
);

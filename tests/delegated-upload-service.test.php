<?php
/**
 * OAuth-bound encrypted provider upload reservation and forwarding tests.
 *
 * @package FreeLibrary
 */

// phpcs:disable WordPress.Files.FileName -- Standalone contract tests use the exact .test.php suffix.
// phpcs:disable Universal.Files.SeparateFunctionsFromOO.Mixed, Generic.Files.OneObjectStructurePerFile.MultipleFound -- Global WordPress stubs and synthetic collaborators must share one isolated test process.
define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );

$GLOBALS['delegated_upload_transients']           = array();
$GLOBALS['delegated_upload_transient_expiry']     = array();
$GLOBALS['delegated_upload_transient_reads']      = 0;
$GLOBALS['delegated_upload_fail_set']             = false;
$GLOBALS['delegated_upload_corrupt_readback']     = false;
$GLOBALS['delegated_upload_current_actor']        = 77;
$GLOBALS['delegated_upload_reference_actor']      = 77;
$GLOBALS['delegated_upload_current_user']         = 0;
$GLOBALS['delegated_upload_context_active']       = true;
$GLOBALS['delegated_upload_context_allowed']      = true;
$GLOBALS['delegated_upload_context_reference']    = array(
	'id'      => 'delegation-secret-opaque',
	'exp'     => time() + 1200,
	'binding' => str_repeat( 'a', 64 ),
);
$GLOBALS['delegated_upload_context_verify_calls'] = array();
$GLOBALS['delegated_upload_capture_scopes']       = array();
$GLOBALS['delegated_upload_authority_allowed']    = true;
$GLOBALS['delegated_upload_authority_result']     = null;
$GLOBALS['delegated_upload_authority_calls']      = array();
$GLOBALS['delegated_upload_http_calls']           = array();
$GLOBALS['delegated_upload_http_response']        = array(
	'response' => array( 'code' => 200 ),
	'headers'  => array(),
	'body'     => '',
);
$GLOBALS['delegated_upload_http_callback']        = null;
$GLOBALS['delegated_upload_maximum']              = null;
$GLOBALS['delegated_upload_youtube_token']        = 'youtube-server-token-secret';
$GLOBALS['delegated_upload_youtube_callback']     = null;
$GLOBALS['delegated_upload_rest_url_config']      = array(
	'site_path' => '',
	'mode'      => 'pretty',
);

/**
 * Fixed encrypted-state salt for this isolated contract test.
 *
 * @param string $scheme Salt scheme.
 * @return string
 */
function wp_salt( $scheme = 'auth' ) {
	return 'delegated-upload-synthetic-salt-' . $scheme;
}

/**
 * Preserve WordPress JSON helper behavior in this standalone fixture.
 *
 * @param mixed $value Value to encode.
 * @param int   $flags JSON flags.
 * @param int   $depth Maximum JSON depth.
 * @return string|false
 */
function wp_json_encode( $value, $flags = 0, $depth = 512 ) {
	return json_encode( $value, $flags, $depth ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- The stub implements the WordPress helper using PHP's native encoder.
}

/**
 * Preserve WordPress URL parsing behavior in this standalone fixture.
 *
 * @param string $url       URL to parse.
 * @param int    $component Optional component selector.
 * @return mixed
 */
function wp_parse_url( $url, $component = -1 ) {
	return parse_url( $url, $component ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- The stub implements the WordPress helper using PHP's native parser.
}

/**
 * Simulate one bounded configured provider upload-size filter.
 *
 * @param string $hook Filter name.
 * @param mixed  $value Current filtered value.
 * @param mixed  ...$args Additional filter arguments.
 * @return mixed
 */
function apply_filters( $hook, $value, ...$args ) {
	unset( $hook, $args );
	return null === $GLOBALS['delegated_upload_maximum'] ? $value : $GLOBALS['delegated_upload_maximum'];
}

/** Return the current WordPress principal without rebinding it. */
function get_current_user_id(): int {
	return (int) $GLOBALS['delegated_upload_current_user'];
}

/**
 * Read one synthetic transient and count the read boundary.
 *
 * @param string $key Transient key.
 * @return mixed
 */
function get_transient( $key ) {
	++$GLOBALS['delegated_upload_transient_reads'];
	if ( ! array_key_exists( $key, $GLOBALS['delegated_upload_transients'] ) ) {
		return false;
	}
	if ( $GLOBALS['delegated_upload_transient_expiry'][ $key ] <= time() ) {
		return false;
	}
	$value = $GLOBALS['delegated_upload_transients'][ $key ];
	if ( $GLOBALS['delegated_upload_corrupt_readback'] ) {
		$GLOBALS['delegated_upload_corrupt_readback'] = false;
		return 'altered-readback';
	}
	return $value;
}

/**
 * Persist one synthetic transient unless the fixture injects a storage failure.
 *
 * @param string $key        Transient key.
 * @param mixed  $value      Transient value.
 * @param int    $expiration Relative expiration in seconds.
 * @return bool
 */
function set_transient( $key, $value, $expiration ) {
	if ( $GLOBALS['delegated_upload_fail_set'] ) {
		return false;
	}
	$GLOBALS['delegated_upload_transients'][ $key ]       = $value;
	$GLOBALS['delegated_upload_transient_expiry'][ $key ] = time() + (int) $expiration;
	return true;
}

/**
 * Build the canonical REST origin/path used by this fixture.
 *
 * @param string $path Route path.
 * @return string
 */
function rest_url( $path = '' ) {
	$config    = $GLOBALS['delegated_upload_rest_url_config'];
	$site_path = '' === $config['site_path'] ? '' : '/' . trim( $config['site_path'], '/' );
	$route     = '/' . ltrim( (string) $path, '/' );
	if ( in_array( $config['mode'], array( 'plain', 'plain-query' ), true ) ) {
		$plain_path = 'plain' === $config['mode'] ? '/index.php' : '/';
		return 'https://library.test' . $site_path . $plain_path . '?rest_route=' . rawurlencode( $route );
	}
	$prefix = 'index.php' === $config['mode'] ? '/index.php/wp-json/' : '/wp-json/';
	return 'https://library.test' . $site_path . $prefix . ltrim( (string) $path, '/' );
}

/**
 * Add the one returned upload capability query parameter.
 *
 * @param string $key   Query key.
 * @param string $value Query value.
 * @param string $url   Base URL.
 * @return string
 */
function add_query_arg( $key, $value, $url ) {
	return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . rawurlencode( $key ) . '=' . rawurlencode( $value );
}

/**
 * Collect a fixed provider request and return the synthetic response.
 *
 * @param string               $url  Provider URL.
 * @param array<string, mixed> $args Fixed request arguments.
 * @return mixed
 */
function wp_safe_remote_request( $url, $args ) {
	$GLOBALS['delegated_upload_http_calls'][] = array(
		'url'  => $url,
		'args' => $args,
	);
	if ( is_callable( $GLOBALS['delegated_upload_http_callback'] ) ) {
		return call_user_func( $GLOBALS['delegated_upload_http_callback'], $url, $args );
	}
	return $GLOBALS['delegated_upload_http_response'];
}

/**
 * Return one synthetic HTTP status.
 *
 * @param array<string, mixed> $response HTTP response.
 * @return int
 */
function wp_remote_retrieve_response_code( $response ) {
	return $response['response']['code'] ?? 0;
}

/**
 * Return one synthetic bounded provider body.
 *
 * @param array<string, mixed> $response HTTP response.
 * @return string
 */
function wp_remote_retrieve_body( $response ) {
	return $response['body'] ?? '';
}

/**
 * Return a case-insensitive synthetic response header.
 *
 * @param array<string, mixed> $response HTTP response.
 * @param string               $header   Header name.
 * @return mixed
 */
function wp_remote_retrieve_header( $response, $header ) {
	foreach ( (array) ( $response['headers'] ?? array() ) as $name => $value ) {
		if ( strtolower( (string) $name ) === strtolower( (string) $header ) ) {
			return $value;
		}
	}
	return '';
}

/**
 * Identify synthetic WordPress errors.
 *
 * @param mixed $value Candidate error.
 * @return bool
 */
function is_wp_error( $value ) {
	return $value instanceof WP_Error;
}

/** Minimal safe error representation used only by this contract test. */
final class WP_Error {
	/**
	 * Safe error code.
	 *
	 * @var string
	 */
	public string $code;
	/**
	 * Safe error message.
	 *
	 * @var string
	 */
	public string $message;
	/**
	 * Safe error data.
	 *
	 * @var array<string, mixed>
	 */
	public array $data;

	/**
	 * Initialize a synthetic error.
	 *
	 * @param string               $code    Error code.
	 * @param string               $message Error message.
	 * @param array<string, mixed> $data    Error data.
	 */
	public function __construct( string $code, string $message, array $data = array() ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
	}

	/** Return the synthetic error code. */
	public function get_error_code(): string {
		return $this->code;
	}

	/** Return the synthetic error message. */
	public function get_error_message(): string {
		return $this->message;
	}

	/**
	 * Return the synthetic error data.
	 *
	 * @return mixed
	 */
	public function get_error_data(): mixed {
		return $this->data;
	}
}

/** Minimal REST result with only public body, status and explicitly set headers. */
final class WP_REST_Response {
	/**
	 * Response data.
	 *
	 * @var mixed
	 */
	public mixed $data;
	/**
	 * HTTP status.
	 *
	 * @var int
	 */
	public int $status;
	/**
	 * Explicit response headers.
	 *
	 * @var array<string, string>
	 */
	public array $headers = array();

	/**
	 * Initialize one synthetic REST response.
	 *
	 * @param mixed $data   Public result data.
	 * @param int   $status HTTP status.
	 */
	public function __construct( mixed $data = null, int $status = 200 ) {
		$this->data   = $data;
		$this->status = $status;
	}

	/**
	 * Add one explicitly permitted synthetic response header.
	 *
	 * @param string $name  Header name.
	 * @param string $value Header value.
	 */
	public function header( string $name, string $value ): void {
		$this->headers[ $name ] = $value;
	}
}

/** Current authenticated actor shape used by the synthetic Context collaborator. */
final class Free_Library_Delegated_Upload_Test_Context {
	/**
	 * Return the actor through the exact camel-case companion API.
	 *
	 * @return int
	 */
	public function actorId(): int { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- Mirrors the companion Context API.
		return (int) $GLOBALS['delegated_upload_current_actor'];
	}
}

/** Synthetic companion collaborator; it does not prove installed provider behavior. */
final class Free_Library_OAuth_Context {
	/** Return a synthetic current authenticated context. */
	public static function current(): ?Free_Library_Delegated_Upload_Test_Context {
		return $GLOBALS['delegated_upload_context_active'] ? new Free_Library_Delegated_Upload_Test_Context() : null;
	}

	/**
	 * Capture the current reference and record its requested scopes.
	 *
	 * @param string[] $scopes Requested delegation scopes.
	 * @return array<string, mixed>|null
	 */
	public static function capture( array $scopes ): ?array {
		$GLOBALS['delegated_upload_capture_scopes'][] = $scopes;
		return $GLOBALS['delegated_upload_context_reference'];
	}

	/**
	 * Verify the synthetic delegated reference for one actor and scope set.
	 *
	 * @param mixed    $value  Delegation reference.
	 * @param int      $actor  Expected actor id.
	 * @param string[] $scopes Required scopes.
	 * @return bool
	 */
	public static function verify( $value, int $actor, array $scopes ): bool {
		$GLOBALS['delegated_upload_context_verify_calls'][] = array(
			'value'  => $value,
			'actor'  => $actor,
			'scopes' => $scopes,
		);
		return true === $GLOBALS['delegated_upload_context_allowed']
			&& $actor === (int) $GLOBALS['delegated_upload_reference_actor']
			&& $actor === (int) $GLOBALS['delegated_upload_current_actor']
			&& $value === $GLOBALS['delegated_upload_context_reference']
			&& array( 'library.read', 'library.content.write', 'library.import' ) === $scopes;
	}
}

/** Synthetic native staging authority collaborator. */
final class Free_Library_Delegated_Upload_Authority {
	/**
	 * Return the current synthetic native staging decision.
	 *
	 * @param array<string, mixed> $state Authenticated reservation state.
	 * @return bool|WP_Error
	 */
	public static function check( array $state ): bool|WP_Error {
		$GLOBALS['delegated_upload_authority_calls'][] = $state;
		if ( $GLOBALS['delegated_upload_authority_result'] instanceof WP_Error ) {
			return $GLOBALS['delegated_upload_authority_result'];
		}
		return $GLOBALS['delegated_upload_authority_allowed'];
	}
}

/** Synthetic server-side YouTube credential source. */
final class Free_Library_YouTube_API {
	/** Return the synthetic YouTube API client. */
	public static function instance(): self {
		return new self();
	}

	/** Return the synthetic server-owned YouTube bearer. */
	public function get_access_token(): string|false {
		if ( is_callable( $GLOBALS['delegated_upload_youtube_callback'] ) ) {
			call_user_func( $GLOBALS['delegated_upload_youtube_callback'] );
		}
		return $GLOBALS['delegated_upload_youtube_token'];
	}
}

require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-delegated-upload-service.php';

/**
 * Fail one contract assertion without printing sensitive fixture values.
 *
 * @param bool   $condition Assertion result.
 * @param string $message   Fixed safe diagnostic.
 * @return void
 */
function delegated_upload_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, 'FAIL: ' . $message . "\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Contract assertion output is local test diagnostics only.
		exit( 1 );
	}
}

/**
 * Assert strict equality without rendering provider URL, token or state.
 *
 * @param mixed  $expected Expected value.
 * @param mixed  $actual   Actual value.
 * @param string $message  Fixed safe diagnostic.
 * @return void
 */
function delegated_upload_same( mixed $expected, mixed $actual, string $message ): void {
	delegated_upload_assert( $expected === $actual, $message );
}

/**
 * Extract the scalar upload capability from one returned local route.
 *
 * @param string $url Local route.
 * @return string
 */
function delegated_upload_capability( string $url ): string {
	parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
	return is_string( $query['upload_cap'] ?? null ) ? $query['upload_cap'] : '';
}

/**
 * Decode a signed capability for assertions without logging its content.
 *
 * @param string $capability Signed local capability.
 * @return array<string, mixed>
 */
function delegated_upload_claims( string $capability ): array {
	$parts     = explode( '.', $capability );
	$payload   = strtr( $parts[0], '-_', '+/' );
	$remainder = strlen( $payload ) % 4;
	if ( $remainder ) {
		$payload .= str_repeat( '=', 4 - $remainder );
	}
	$json   = base64_decode( $payload, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decode only the synthetic capability for local assertions.
	$claims = is_string( $json ) ? json_decode( $json, true ) : null;
	delegated_upload_assert( is_array( $claims ), 'Capability contains an encoded claims object.' );
	return $claims;
}

/**
 * Sign one synthetic claim set to exercise authenticated malformed storage.
 *
 * @param array<string, mixed> $claims Exact capability claim object.
 * @return string
 * @throws RuntimeException When the synthetic claim object cannot be encoded.
 */
function delegated_upload_sign_claims( array $claims ): string {
	$json = wp_json_encode( $claims, JSON_UNESCAPED_SLASHES );
	if ( ! is_string( $json ) ) {
		throw new RuntimeException( 'Synthetic capability claims could not be encoded.' );
	}
	$payload   = rtrim( strtr( base64_encode( $json ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Encode a local test capability only.
	$key       = hash_hmac( 'sha256', 'free-library-delegated-upload|capability', wp_salt( 'secure_auth' ), true );
	$signature = rtrim( strtr( base64_encode( hash_hmac( 'sha256', $payload, $key, true ) ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Encode a local test signature only.
	return $payload . '.' . $signature;
}

/**
 * Create one valid fixture URL for the selected Google upload provider.
 *
 * @param string $provider Provider discriminator.
 * @return string
 */
function delegated_upload_provider_url( string $provider ): string {
	if ( 'youtube' === $provider ) {
		return 'https://www.googleapis.com/upload/youtube/v3/videos?upload_id=opaque-youtube-session';
	}
	return 'https://www.googleapis.com/upload/drive/v3/files/file_opaque?uploadType=resumable&upload_id=opaque-drive-session';
}

/**
 * Build a valid reference with unique test identity and expiry.
 *
 * @param int|null $expiry Delegation expiry override.
 * @return array{id:string,exp:int,binding:string}
 */
function delegated_upload_set_reference( ?int $expiry = null ): array {
	$reference                                     = array(
		'id'      => 'delegation-secret-opaque',
		'exp'     => $expiry ?? time() + 600,
		'binding' => str_repeat( 'a', 64 ),
	);
	$GLOBALS['delegated_upload_context_reference'] = $reference;
	$GLOBALS['delegated_upload_reference_actor']   = (int) $GLOBALS['delegated_upload_current_actor'];
	return $reference;
}

/**
 * Create and finalize one encrypted reservation for chunk-forwarding tests.
 *
 * @param Free_Library_Delegated_Upload_Service $service Upload service.
 * @param string                                $provider Provider discriminator.
 * @param int                                   $total    Total reservation bytes.
 * @param array<string, mixed>|null             $identity Native identity override.
 * @return array<string, mixed>
 */
function delegated_upload_reservation( Free_Library_Delegated_Upload_Service $service, string $provider, int $total = 524289, ?array $identity = null ): array {
	delegated_upload_set_reference();
	$identity = $identity ?? ( 'youtube' === $provider
		? array(
			'stage_id'    => 0,
			'provider_id' => '',
		)
		: array(
			'stage_id'    => 19,
			'provider_id' => 'ABCDEFGHIJK',
		) );
	$target   = array( 'target_marker' => 'private-target-marker' );
	if ( isset( $identity['stage_id'] ) && is_int( $identity['stage_id'] ) && $identity['stage_id'] > 0 ) {
		$target['stage_id'] = $identity['stage_id'];
	}
	$id = $service->begin(
		$provider,
		$total,
		'application/octet-stream',
		$target
	);
	delegated_upload_assert( is_string( $id ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $id ), 'A valid provider reservation is created.' );
	$finished = $service->finish( $id, delegated_upload_provider_url( $provider ), $identity );
	delegated_upload_assert( is_array( $finished ), 'The provider session is bound to its exact native identity.' );
	return array(
		'id'       => $id,
		'result'   => $finished,
		'cap'      => delegated_upload_capability( $finished['upload_url'] ),
		'identity' => $identity,
	);
}

/**
 * Return one synthetic provider response with optional headers/body.
 *
 * @param int                  $status  Provider status.
 * @param array<string, mixed> $headers Provider response headers.
 * @param string               $body    Provider response body.
 * @return array<string, mixed>
 */
function delegated_upload_response( int $status, array $headers = array(), string $body = '' ): array {
	return array(
		'response' => array( 'code' => $status ),
		'headers'  => $headers,
		'body'     => $body,
	);
}

$service = new Free_Library_Delegated_Upload_Service();
delegated_upload_same( 4194304, Free_Library_Delegated_Upload_Service::MAX_CHUNK_BYTES, 'The bounded chunk limit is fixed at four MiB.' );
delegated_upload_same( 262144, Free_Library_Delegated_Upload_Service::CHUNK_UNIT, 'The provider chunk alignment is fixed at 256 KiB.' );
delegated_upload_same( 900, Free_Library_Delegated_Upload_Service::MAX_TTL, 'The reservation maximum lifetime is fixed at 900 seconds.' );

// Begin persists only an authenticated encrypted pending reservation.
$reference_expiry = time() + 180;
delegated_upload_set_reference( $reference_expiry );
$begin_id = $service->begin(
	'drive',
	524289,
	'application/octet-stream',
	array(
		'stage_id'      => 19,
		'target_marker' => 'private-target-marker',
	)
);
delegated_upload_assert( is_string( $begin_id ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $begin_id ), 'Begin returns an opaque 256-bit reservation id.' );
delegated_upload_same( array( 'library.read', 'library.content.write', 'library.import' ), $GLOBALS['delegated_upload_capture_scopes'][0] ?? null, 'Begin captures only the required upload scopes.' );
$begin_key  = 'free_library_du_' . $begin_id;
$begin_blob = $GLOBALS['delegated_upload_transients'][ $begin_key ] ?? '';
delegated_upload_assert( is_string( $begin_blob ) && strlen( $begin_blob ) <= 24576, 'Begin stores one bounded encrypted envelope.' );
delegated_upload_assert( false === strpos( $begin_blob, 'https://www.googleapis.com' ) && false === strpos( $begin_blob, 'delegation-secret-opaque' ) && false === strpos( $begin_blob, 'private-target-marker' ), 'Persisted state does not expose provider URL, delegation id or target text.' );
delegated_upload_same( array( 'library.read', 'library.content.write', 'library.import' ), $GLOBALS['delegated_upload_context_verify_calls'][0]['scopes'] ?? null, 'Begin explicitly verifies the exact three delegated scopes.' );

$pending = $service->authorize( $begin_id, 'invalid' );
delegated_upload_assert( is_wp_error( $pending ), 'A pending reservation is not yet forwardable.' );
$finish_result = $service->finish(
	$begin_id,
	delegated_upload_provider_url( 'drive' ),
	array(
		'stage_id'    => 19,
		'provider_id' => 'ABCDEFGHIJK',
	)
);
delegated_upload_assert( is_array( $finish_result ), 'Finish persists the provider URL only after native authority allows it.' );
delegated_upload_same( array( 'upload_url', 'upload_method', 'maximum_chunk_bytes', 'expires_at' ), array_keys( $finish_result ), 'Finish returns only the four public projection fields.' );
delegated_upload_same( 'PUT', $finish_result['upload_method'], 'The local forwarding method is fixed to PUT.' );
delegated_upload_same( 4194304, $finish_result['maximum_chunk_bytes'], 'The local projection advertises the enforced chunk limit.' );
delegated_upload_same( $reference_expiry, $finish_result['expires_at'], 'Reservation lifetime is capped by the active delegated credential.' );
delegated_upload_assert( Free_Library_Delegated_Upload_Service::is_local_url( $finish_result['upload_url'] ), 'The returned route is canonical and local.' );
delegated_upload_assert( ! Free_Library_Delegated_Upload_Service::is_local_url( delegated_upload_provider_url( 'drive' ) ), 'Provider URLs are never accepted as a local projection.' );

// Plain-permalink REST routes carry the reservation identity in rest_route.
$GLOBALS['delegated_upload_rest_url_config'] = array(
	'site_path' => '',
	'mode'      => 'plain',
);
$plain_root_id                               = $service->begin(
	'drive',
	524289,
	'application/octet-stream',
	array( 'target_marker' => 'private-target-marker' )
);
delegated_upload_assert( is_string( $plain_root_id ), 'A root Plain-permalink reservation is created.' );
$plain_root_finish = $service->finish(
	$plain_root_id,
	delegated_upload_provider_url( 'drive' ),
	array(
		'stage_id'    => 19,
		'provider_id' => 'ABCDEFGHIJK',
	)
);
delegated_upload_assert( is_array( $plain_root_finish ), 'A root Plain-permalink reservation finishes with a local upload URL.' );
delegated_upload_assert( Free_Library_Delegated_Upload_Service::is_local_url( $plain_root_finish['upload_url'] ), 'The root Plain-permalink URL is accepted as canonical.' );

$url_forms              = array(
	array(
		'config' => array(
			'site_path' => '/cms',
			'mode'      => 'pretty',
		),
		'label'  => 'Subpath pretty',
	),
	array(
		'config' => array(
			'site_path' => '/cms',
			'mode'      => 'plain',
		),
		'label'  => 'Subpath Plain',
	),
	array(
		'config' => array(
			'site_path' => '/cms',
			'mode'      => 'plain-query',
		),
		'label'  => 'Filtered subpath query REST',
	),
	array(
		'config' => array(
			'site_path' => '',
			'mode'      => 'index.php',
		),
		'label'  => 'Root index.php pretty',
	),
	array(
		'config' => array(
			'site_path' => '/cms',
			'mode'      => 'index.php',
		),
		'label'  => 'Subpath index.php pretty',
	),
);
$subpath_plain_fixture  = null;
$subpath_pretty_fixture = null;
foreach ( $url_forms as $url_form ) {
	$GLOBALS['delegated_upload_rest_url_config'] = $url_form['config'];
	$url_fixture                                 = delegated_upload_reservation( $service, 'drive' );
	delegated_upload_assert(
		Free_Library_Delegated_Upload_Service::is_local_url( $url_fixture['result']['upload_url'] ),
		$url_form['label'] . ' rest_url output is accepted for its exact reservation.'
	);
	if ( 'Subpath Plain' === $url_form['label'] ) {
		$subpath_plain_fixture = $url_fixture;
	}
	if ( 'Subpath pretty' === $url_form['label'] ) {
		$subpath_pretty_fixture = $url_fixture;
	}
}

$GLOBALS['delegated_upload_rest_url_config'] = array(
	'site_path' => '/cms',
	'mode'      => 'plain',
);
$plain_url                                   = $subpath_plain_fixture['result']['upload_url'];
$plain_id                                    = $subpath_plain_fixture['id'];
$plain_cap                                   = $subpath_plain_fixture['cap'];
$plain_route                                 = '/free-library/v1/uploads/delegated/' . $plain_id;
delegated_upload_assert(
	Free_Library_Delegated_Upload_Service::is_local_url(
		preg_replace( '/\?rest_route=([^&]+)&upload_cap=([^&]+)$/', '?upload_cap=$2&rest_route=$1', $plain_url )
	),
	'Plain canonical query parameter order does not affect local URL acceptance.'
);
delegated_upload_assert( ! Free_Library_Delegated_Upload_Service::is_local_url( str_replace( rawurlencode( $plain_route ), rawurlencode( '/free-library/v1/uploads/other/' . $plain_id ), $plain_url ) ), 'A Plain rest_route drift is rejected.' );
delegated_upload_assert( ! Free_Library_Delegated_Upload_Service::is_local_url( str_replace( 'https://library.test/cms/index.php?', 'https://library.test/other/index.php?', $plain_url ) ), 'A Plain path drift is rejected even when rest_route matches.' );
delegated_upload_assert( ! Free_Library_Delegated_Upload_Service::is_local_url( $plain_url . '&rest_route=' . rawurlencode( $plain_route ) ), 'A duplicated rest_route is rejected.' );
delegated_upload_assert( ! Free_Library_Delegated_Upload_Service::is_local_url( $plain_url . '&upload_cap=' . rawurlencode( $plain_cap ) ), 'A duplicated upload_cap is rejected.' );
delegated_upload_assert( ! Free_Library_Delegated_Upload_Service::is_local_url( $plain_url . '&upload_cap%5B%5D=x' ), 'An array-shaped upload_cap is rejected.' );
delegated_upload_assert( ! Free_Library_Delegated_Upload_Service::is_local_url( $plain_url . '&rest_route%5B%5D=x' ), 'An array-shaped rest_route is rejected.' );
delegated_upload_assert( ! Free_Library_Delegated_Upload_Service::is_local_url( str_replace( $plain_cap, 'a==.b', $plain_url ) ), 'A syntactically invalid upload_cap is rejected.' );
delegated_upload_assert( Free_Library_Delegated_Upload_Service::is_local_url( str_replace( 'https://library.test', 'HTTPS://LIBRARY.TEST', $plain_url ) ), 'Scheme and host comparisons remain case-insensitive.' );
delegated_upload_assert( ! Free_Library_Delegated_Upload_Service::is_local_url( $plain_url . '&extra=x' ), 'An unexpected query key is rejected.' );
delegated_upload_assert( ! Free_Library_Delegated_Upload_Service::is_local_url( $plain_url . '&extra=%ZZ' ), 'A malformed query escape is rejected.' );
delegated_upload_assert( ! Free_Library_Delegated_Upload_Service::is_local_url( str_replace( 'https://library.test/cms/', 'https://foreign.test/cms/', $plain_url ) ), 'A foreign origin is rejected.' );
delegated_upload_assert( ! Free_Library_Delegated_Upload_Service::is_local_url( str_replace( 'https://library.test/cms/', 'https://library.test:444/cms/', $plain_url ) ), 'A foreign port is rejected.' );
delegated_upload_assert( ! Free_Library_Delegated_Upload_Service::is_local_url( str_replace( rawurlencode( $plain_route ), rawurlencode( '/free-library/v1/uploads/delegated/../' . $plain_id ), $plain_url ) ), 'Encoded traversal in rest_route is rejected.' );
delegated_upload_assert( ! Free_Library_Delegated_Upload_Service::is_local_url( str_replace( $plain_id, strtoupper( $plain_id ), $plain_url ) ), 'An uppercase Plain reservation id is rejected.' );
delegated_upload_assert( ! Free_Library_Delegated_Upload_Service::is_local_url( str_replace( $plain_id, '', $plain_url ) ), 'A missing Plain reservation id is rejected.' );
delegated_upload_assert( ! Free_Library_Delegated_Upload_Service::is_local_url( $plain_url . '#fragment' ), 'A URL fragment is rejected.' );
delegated_upload_assert( ! Free_Library_Delegated_Upload_Service::is_local_url( str_replace( 'https://library.test/', 'https://user@library.test/', $plain_url ) ), 'URL user information is rejected.' );
delegated_upload_assert( ! Free_Library_Delegated_Upload_Service::is_local_url( $plain_url . "\n" ), 'A URL containing a control byte is rejected.' );
delegated_upload_assert( ! Free_Library_Delegated_Upload_Service::is_local_url( $plain_url . 'é' ), 'A URL containing a non-ASCII byte is rejected.' );
delegated_upload_assert( ! Free_Library_Delegated_Upload_Service::is_local_url( $plain_url . '\\suffix' ), 'A URL containing a backslash is rejected.' );
delegated_upload_assert(
	! Free_Library_Delegated_Upload_Service::is_local_url(
		str_replace( '/cms/index.php?rest_route=', '/cms/index.php/wp-json/free-library/v1/uploads/delegated/' . $plain_id . '?rest_route=', $plain_url )
	),
	'Mixed path and Plain routing is rejected.'
);

$GLOBALS['delegated_upload_rest_url_config'] = array(
	'site_path' => '/cms',
	'mode'      => 'pretty',
);
$pretty_url                                  = $subpath_pretty_fixture['result']['upload_url'];
$pretty_route                                = '/free-library/v1/uploads/delegated/' . $subpath_pretty_fixture['id'];
delegated_upload_assert( ! Free_Library_Delegated_Upload_Service::is_local_url( str_replace( '/uploads/delegated/', '/uploads/other/', $pretty_url ) ), 'A pretty route/path drift is rejected.' );
delegated_upload_assert( ! Free_Library_Delegated_Upload_Service::is_local_url( $pretty_url . '&rest_route=' . rawurlencode( $pretty_route ) ), 'Unexpected Plain routing on a pretty URL is rejected.' );

$GLOBALS['delegated_upload_rest_url_config'] = array(
	'site_path' => '',
	'mode'      => 'pretty',
);
$finished_blob                               = $GLOBALS['delegated_upload_transients'][ $begin_key ];
delegated_upload_assert( false === strpos( $finished_blob, 'https://www.googleapis.com' ) && false === strpos( $finished_blob, 'delegation-secret-opaque' ), 'Final provider URL and delegation reference remain encrypted at rest.' );
$capability = delegated_upload_capability( $finish_result['upload_url'] );
$claims     = delegated_upload_claims( $capability );
delegated_upload_same( array( 'v', 's', 'u', 'exp', 'b' ), array_keys( $claims ), 'The compact capability has the exact five signed fields.' );
delegated_upload_same( hash( 'sha256', $finished_blob ), $claims['b'], 'The capability binds the exact persisted encrypted state bytes.' );
delegated_upload_same( $begin_id, $claims['s'], 'The capability binds the opaque reservation id.' );
delegated_upload_assert( strlen( $capability ) <= 2048, 'The local capability stays under the unchanged input limit.' );

// A short-lived delegation remains usable, while an already-expired one is denied.
$short_reference_expiry = time() + 20;
delegated_upload_set_reference( $short_reference_expiry );
$short_reservation = $service->begin( 'drive', 10, 'application/pdf', array( 'stage_id' => 19 ) );
delegated_upload_assert( is_string( $short_reservation ), 'A valid delegation with less than 30 seconds remaining can begin.' );
$short_finish = $service->finish(
	$short_reservation,
	delegated_upload_provider_url( 'drive' ),
	array(
		'stage_id'    => 19,
		'provider_id' => 'ABCDEFGHIJK',
	)
);
delegated_upload_assert( is_array( $short_finish ), 'A short-lived reservation can still be finalized.' );
delegated_upload_same( $short_reference_expiry, $short_finish['expires_at'], 'A short-lived reservation is capped to its exact delegation expiry.' );
delegated_upload_set_reference( time() );
delegated_upload_assert( is_wp_error( $service->begin( 'drive', 10, 'application/pdf', array( 'stage_id' => 19 ) ) ), 'A delegation expiring at the current second cannot create a reservation.' );
delegated_upload_set_reference( $reference_expiry );

$authorized = $service->authorize( $begin_id, $capability );
delegated_upload_assert( is_array( $authorized ) && 'https://www.googleapis.com/upload/drive/v3/files/file_opaque?uploadType=resumable&upload_id=opaque-drive-session' === $authorized['url'], 'Authorize returns the internal state only after signature, current delegation and native authority pass.' );
delegated_upload_same( 0, get_current_user_id(), 'Authorization does not rebind the global WordPress user.' );

// Bad signatures and id mismatches stop before persistent reads or lifecycle checks.
$reads_before_bad_signature  = $GLOBALS['delegated_upload_transient_reads'];
$checks_before_bad_signature = count( $GLOBALS['delegated_upload_context_verify_calls'] );
$bad_parts                   = explode( '.', $capability );
$bad_parts[1][0]             = 'A' === $bad_parts[1][0] ? 'B' : 'A';
$bad_capability              = $bad_parts[0] . '.' . $bad_parts[1];
delegated_upload_assert( is_wp_error( $service->authorize( $begin_id, $bad_capability ) ), 'A changed HMAC signature is rejected.' );
delegated_upload_same( $reads_before_bad_signature, $GLOBALS['delegated_upload_transient_reads'], 'Invalid signature rejection precedes state lookup.' );
delegated_upload_same( $checks_before_bad_signature, count( $GLOBALS['delegated_upload_context_verify_calls'] ), 'Invalid signature rejection precedes lifecycle verification.' );
delegated_upload_assert( is_wp_error( $service->authorize( str_repeat( 'f', 64 ), $capability ) ), 'The signed reservation id must match the route id.' );
delegated_upload_same( $reads_before_bad_signature, $GLOBALS['delegated_upload_transient_reads'], 'Capability id mismatch precedes state lookup.' );

// Capture, scope, policy, persistence and finalization failures fail closed.
$GLOBALS['delegated_upload_context_active'] = false;
delegated_upload_assert( is_wp_error( $service->begin( 'drive', 10, 'application/pdf', array() ) ), 'A missing OAuth Context cannot create a native fallback reservation.' );
$GLOBALS['delegated_upload_context_active']  = true;
$GLOBALS['delegated_upload_context_allowed'] = false;
delegated_upload_assert( is_wp_error( $service->begin( 'drive', 10, 'application/pdf', array() ) ), 'A revoked delegation cannot create a reservation.' );
$GLOBALS['delegated_upload_context_allowed'] = true;
$GLOBALS['delegated_upload_current_actor']   = 78;
delegated_upload_assert( is_wp_error( $service->begin( 'drive', 10, 'application/pdf', array() ) ), 'A non-positive or stale current actor cannot create a reservation.' );
$GLOBALS['delegated_upload_current_actor']     = 77;
$GLOBALS['delegated_upload_authority_allowed'] = false;
$pending_blob_before_denial                    = $GLOBALS['delegated_upload_transients'][ $begin_key ];
$denied_finish                                 = $service->finish(
	$begin_id,
	delegated_upload_provider_url( 'drive' ),
	array(
		'stage_id'    => 19,
		'provider_id' => 'ABCDEFGHIJK',
	)
);
delegated_upload_assert( is_wp_error( $denied_finish ), 'Native authority denial prevents finalization.' );
delegated_upload_same( $pending_blob_before_denial, $GLOBALS['delegated_upload_transients'][ $begin_key ], 'Denied finish does not persist provider URL or identity.' );
$GLOBALS['delegated_upload_authority_allowed']       = true;
$GLOBALS['delegated_upload_context_reference']['id'] = 'different-delegation';
delegated_upload_assert(
	is_wp_error(
		$service->finish(
			$begin_id,
			delegated_upload_provider_url( 'drive' ),
			array(
				'stage_id'    => 19,
				'provider_id' => 'ABCDEFGHIJK',
			)
		)
	),
	'Finish requires the same active captured reference.'
);
delegated_upload_set_reference( $reference_expiry );

$invalid_begin_cases = array(
	array( 'other', 1, 'application/pdf', array() ),
	array( 'drive', 0, 'application/pdf', array() ),
	array( 'drive', 1, "application/pdf\r\nX: y", array() ),
	array( 'drive', 1, 'application/pdf; charset=utf-8', array() ),
	array( 'drive', 1, 'application/pdf', array( 'object' => new stdClass() ) ),
	array( 'drive', 1, 'application/pdf', array( 'large' => str_repeat( 'x', 5000 ) ) ),
);
foreach ( $invalid_begin_cases as $case ) {
	delegated_upload_assert( is_wp_error( $service->begin( $case[0], $case[1], $case[2], $case[3] ) ), 'Invalid provider, total, MIME or non-finite/oversized target is rejected.' );
}
$GLOBALS['delegated_upload_maximum'] = 100;
delegated_upload_assert( is_wp_error( $service->begin( 'drive', 101, 'application/pdf', array() ) ), 'The filtered provider object size limit is enforced.' );
$GLOBALS['delegated_upload_maximum']  = null;
$GLOBALS['delegated_upload_fail_set'] = true;
$http_calls_before_storage_failure    = count( $GLOBALS['delegated_upload_http_calls'] );
delegated_upload_assert( is_wp_error( $service->begin( 'drive', 10, 'application/pdf', array() ) ), 'A failed reservation write returns a generic unavailable error.' );
delegated_upload_same( $http_calls_before_storage_failure, count( $GLOBALS['delegated_upload_http_calls'] ), 'Reservation storage fails before any provider request.' );
$GLOBALS['delegated_upload_fail_set']         = false;
$GLOBALS['delegated_upload_corrupt_readback'] = true;
delegated_upload_assert( is_wp_error( $service->begin( 'drive', 10, 'application/pdf', array() ) ), 'Encrypted reservation write requires exact byte readback.' );

// Finish rejects arbitrary hosts, credentials, fragments, ports, paths and duplicate session ids.
$url_reservation = $service->begin( 'drive', 10, 'application/pdf', array( 'stage_id' => 20 ) );
delegated_upload_assert( is_string( $url_reservation ), 'A separate pending reservation supports provider URL rejection checks.' );
$invalid_urls = array(
	'https://attacker.example/upload/drive/v3/files?upload_id=opaque',
	'https://user@www.googleapis.com/upload/drive/v3/files?upload_id=opaque',
	'https://www.googleapis.com:444/upload/drive/v3/files?upload_id=opaque',
	'https://www.googleapis.com/upload/youtube/v3/videos?upload_id=opaque',
	'https://www.googleapis.com/upload/drive/v3/files?upload_id=one&upload_id=two',
	'https://www.googleapis.com/upload/drive/v3/files?upload_id=',
	'https://www.googleapis.com/upload/drive/v3/files?upload_id=opaque#fragment',
);
foreach ( $invalid_urls as $invalid_url ) {
	delegated_upload_assert(
		is_wp_error(
			$service->finish(
				$url_reservation,
				$invalid_url,
				array(
					'stage_id'    => 20,
					'provider_id' => 'file_opaque',
				)
			)
		),
		'An unsafe or mismatched provider session URL is rejected.'
	);
}

// Native Drive identities require a staged id; YouTube uses an empty source id.
$invalid_drive_identity_id = $service->begin( 'drive', 10, 'application/pdf', array( 'stage_id' => 19 ) );
delegated_upload_assert( is_string( $invalid_drive_identity_id ), 'A Drive pending reservation is available for identity rejection.' );
$authority_calls_before_invalid_drive = count( $GLOBALS['delegated_upload_authority_calls'] );
$http_calls_before_invalid_drive      = count( $GLOBALS['delegated_upload_http_calls'] );
$invalid_drive_identity               = $service->finish(
	$invalid_drive_identity_id,
	delegated_upload_provider_url( 'drive' ),
	array(
		'stage_id'    => 0,
		'provider_id' => '',
	)
);
delegated_upload_assert( is_wp_error( $invalid_drive_identity ), 'Drive rejects an ordinary YouTube-shaped identity.' );
delegated_upload_same( $authority_calls_before_invalid_drive, count( $GLOBALS['delegated_upload_authority_calls'] ), 'Invalid Drive identity is rejected before native authority or provider I/O.' );
delegated_upload_same( $http_calls_before_invalid_drive, count( $GLOBALS['delegated_upload_http_calls'] ), 'Invalid Drive identity cannot initiate provider I/O.' );

$invalid_youtube_identity_id = $service->begin( 'youtube', 10, 'application/pdf', array() );
delegated_upload_assert( is_string( $invalid_youtube_identity_id ), 'A YouTube pending reservation is available for identity rejection.' );
$authority_calls_before_invalid_youtube = count( $GLOBALS['delegated_upload_authority_calls'] );
$invalid_youtube_identity               = $service->finish(
	$invalid_youtube_identity_id,
	delegated_upload_provider_url( 'youtube' ),
	array(
		'stage_id'    => 19,
		'provider_id' => 'ABCDEFGHIJK',
	)
);
delegated_upload_assert( is_wp_error( $invalid_youtube_identity ), 'YouTube rejects a Drive-style source id.' );
delegated_upload_same( $authority_calls_before_invalid_youtube, count( $GLOBALS['delegated_upload_authority_calls'] ), 'Invalid YouTube identity is rejected before native authority.' );

// A capability bound to missing, corrupt or swapped ciphertext cannot authorize state.
$missing_fixture = delegated_upload_reservation( $service, 'drive' );
unset( $GLOBALS['delegated_upload_transients'][ 'free_library_du_' . $missing_fixture['id'] ] );
delegated_upload_assert( is_wp_error( $service->authorize( $missing_fixture['id'], $missing_fixture['cap'] ) ), 'Missing encrypted state fails closed.' );
$corrupt_fixture = delegated_upload_reservation( $service, 'drive' );
$corrupt_key     = 'free_library_du_' . $corrupt_fixture['id'];
$corrupt_blob    = 'not-an-envelope';
$GLOBALS['delegated_upload_transients'][ $corrupt_key ] = $corrupt_blob;
$corrupt_claims      = delegated_upload_claims( $corrupt_fixture['cap'] );
$corrupt_claims['b'] = hash( 'sha256', $corrupt_blob );
$corrupt_result      = $service->authorize( $corrupt_fixture['id'], delegated_upload_sign_claims( $corrupt_claims ) );
delegated_upload_assert( is_wp_error( $corrupt_result ) && 503 === $corrupt_result->data['status'], 'Authenticated corrupt ciphertext fails closed during decryption.' );
$swapped_left  = delegated_upload_reservation( $service, 'drive' );
$swapped_right = delegated_upload_reservation( $service, 'drive' );
$left_key      = 'free_library_du_' . $swapped_left['id'];
$right_key     = 'free_library_du_' . $swapped_right['id'];
$left_blob     = $GLOBALS['delegated_upload_transients'][ $left_key ];
$right_blob    = $GLOBALS['delegated_upload_transients'][ $right_key ];
$GLOBALS['delegated_upload_transients'][ $left_key ]  = $GLOBALS['delegated_upload_transients'][ $right_key ];
$GLOBALS['delegated_upload_transients'][ $right_key ] = $left_blob;
$hash_mismatch                                        = $service->authorize( $swapped_left['id'], $swapped_left['cap'] );
delegated_upload_assert( is_wp_error( $hash_mismatch ) && 403 === $hash_mismatch->data['status'], 'A stored envelope changed after capability signing is rejected by its hash.' );
$swapped_claims      = delegated_upload_claims( $swapped_left['cap'] );
$swapped_claims['b'] = hash( 'sha256', $right_blob );
$swapped_result      = $service->authorize( $swapped_left['id'], delegated_upload_sign_claims( $swapped_claims ) );
delegated_upload_assert( is_wp_error( $swapped_result ) && 503 === $swapped_result->data['status'], 'Ciphertext swapped between reservation ids fails AAD authentication even with a matching signed hash.' );

// Caller identity mismatch and authority revocation prevent an otherwise valid forward.
$revoked_fixture                          = delegated_upload_reservation( $service, 'drive' );
$GLOBALS['delegated_upload_current_user'] = 88;
delegated_upload_assert( is_wp_error( $service->authorize( $revoked_fixture['id'], $revoked_fixture['cap'] ) ), 'A different logged-in principal cannot use the capability.' );
$GLOBALS['delegated_upload_current_user']      = 0;
$GLOBALS['delegated_upload_authority_allowed'] = false;
delegated_upload_assert( is_wp_error( $service->authorize( $revoked_fixture['id'], $revoked_fixture['cap'] ) ), 'Current native authority revocation denies previously issued capability.' );
$GLOBALS['delegated_upload_authority_allowed'] = true;
$authorized_before_revoke                      = $service->authorize( $revoked_fixture['id'], $revoked_fixture['cap'] );
delegated_upload_assert( is_array( $authorized_before_revoke ), 'The same current authority can authorize before revocation.' );
$authority_error_cases = array(
	array( 403, 403 ),
	array( 409, 403 ),
	array( 503, 503 ),
	array( '503', 503 ),
);
foreach ( $authority_error_cases as $case ) {
	$GLOBALS['delegated_upload_authority_result'] = new WP_Error(
		'native_authority_fixture',
		'private native authority detail',
		array( 'status' => $case[0] )
	);
	$http_before_authority_error                  = count( $GLOBALS['delegated_upload_http_calls'] );
	$result                                       = $service->forward( $revoked_fixture['id'], $revoked_fixture['cap'], 'bytes */524289', '' );
	delegated_upload_assert( is_wp_error( $result ) && $case[1] === $result->data['status'], 'Native WP_Error status maps to the expected fixed local denial or unavailable status.' );
	delegated_upload_same( $http_before_authority_error, count( $GLOBALS['delegated_upload_http_calls'] ), 'Native authority WP_Error stops forwarding before provider I/O.' );
	delegated_upload_assert( false === strpos( $result->get_error_message(), 'private native authority detail' ), 'Native authority error details are not exposed.' );
}
$GLOBALS['delegated_upload_authority_result'] = null;
$GLOBALS['delegated_upload_context_allowed']  = false;
$http_before_revoke                           = count( $GLOBALS['delegated_upload_http_calls'] );
delegated_upload_assert( is_wp_error( $service->forward( $revoked_fixture['id'], $revoked_fixture['cap'], 'bytes */524289', '' ) ), 'A delegation revoked after authorize is rechecked by forward.' );
delegated_upload_same( $http_before_revoke, count( $GLOBALS['delegated_upload_http_calls'] ), 'Revocation prevents provider I/O on the next forward.' );
$GLOBALS['delegated_upload_context_allowed'] = true;

// The forwarded request contains only server-owned headers and never follows redirects.
$drive_fixture                             = delegated_upload_reservation( $service, 'drive', 524289 );
$GLOBALS['delegated_upload_http_response'] = delegated_upload_response(
	308,
	array(
		'Range'       => 'bytes=0-262143',
		'Retry-After' => '7',
	),
	'private-provider-body'
);
$chunk                                     = str_repeat( 'c', 262144 );
$partial                                   = $service->forward( $drive_fixture['id'], $drive_fixture['cap'], 'bytes 0-262143/524289', $chunk );
delegated_upload_assert( $partial instanceof WP_REST_Response, 'A valid non-final aligned chunk returns a local 308 response.' );
delegated_upload_same(
	array(
		'complete'       => false,
		'received_bytes' => 262144,
	),
	$partial->data,
	'Only bounded provider progress is projected.'
);
delegated_upload_same( 308, $partial->status, 'Provider resumable progress retains HTTP 308.' );
delegated_upload_same( '7', $partial->headers['Retry-After'] ?? null, 'A bounded numeric provider retry delay may be projected.' );
$drive_request = $GLOBALS['delegated_upload_http_calls'][ count( $GLOBALS['delegated_upload_http_calls'] ) - 1 ];
delegated_upload_same( 'PUT', $drive_request['args']['method'], 'Forwarding always uses PUT.' );
delegated_upload_same( 0, $drive_request['args']['redirection'], 'Provider redirects are disabled.' );
delegated_upload_same( true, $drive_request['args']['sslverify'], 'Provider TLS verification remains enabled.' );
delegated_upload_same( 20, $drive_request['args']['timeout'], 'Provider request timeout is fixed.' );
delegated_upload_same( 65536, $drive_request['args']['limit_response_size'], 'Provider response size is bounded.' );
delegated_upload_same( false, $drive_request['args']['decompress'], 'Provider response decompression is disabled.' );
delegated_upload_same( array(), $drive_request['args']['cookies'], 'Caller cookies are never forwarded.' );
delegated_upload_same( array( 'Content-Type', 'Content-Length', 'Content-Range' ), array_keys( $drive_request['args']['headers'] ), 'Drive forwarding sends only server-constructed upload headers.' );
delegated_upload_same( $chunk, $drive_request['args']['body'], 'The exact validated chunk bytes are forwarded.' );
delegated_upload_assert( false === strpos( $drive_request['url'], 'upload_cap' ) && false === strpos( $drive_request['url'], 'library.test' ), 'The provider request uses only its encrypted stored provider URL.' );

$GLOBALS['delegated_upload_http_response'] = delegated_upload_response( 308, array( 'Retry-After' => '3601' ) );
$upload_status                             = $service->forward( $drive_fixture['id'], $drive_fixture['cap'], 'bytes */524289', '' );
delegated_upload_assert( $upload_status instanceof WP_REST_Response, 'An empty status query can ask the provider for upload progress.' );
delegated_upload_same(
	array(
		'complete'       => false,
		'received_bytes' => 0,
	),
	$upload_status->data,
	'A 308 without Range reports zero received bytes.'
);
delegated_upload_same( array(), $upload_status->headers, 'Out-of-range retry metadata is not reflected.' );

// Invalid ranges and oversized chunks are rejected before HTTP forwarding.
$invalid_ranges = array(
	array( 'bytes 0-0/524289', 'x', 400 ),
	array( 'bytes 1-262144/524289', str_repeat( 'x', 262144 ), 400 ),
	array( 'bytes 0-262143/524290', str_repeat( 'x', 262144 ), 400 ),
	array( 'bytes 262144-262143/524289', '', 400 ),
	array( 'bytes 0-524289/524289', str_repeat( 'x', 262144 ), 400 ),
	array( 'bytes */524289', 'x', 400 ),
	array( 'not-a-range', '', 400 ),
);
foreach ( $invalid_ranges as $case ) {
	$before = count( $GLOBALS['delegated_upload_http_calls'] );
	$result = $service->forward( $drive_fixture['id'], $drive_fixture['cap'], $case[0], $case[1] );
	delegated_upload_assert( is_wp_error( $result ) && $result->data['status'] === $case[2], 'Malformed, unaligned, mismatched or out-of-bounds range is rejected.' );
	delegated_upload_same( $before, count( $GLOBALS['delegated_upload_http_calls'] ), 'Invalid range is rejected before provider I/O.' );
}
$before_large_chunk = count( $GLOBALS['delegated_upload_http_calls'] );
$large_chunk        = str_repeat( 'z', Free_Library_Delegated_Upload_Service::MAX_CHUNK_BYTES + 1 );
$too_large          = $service->forward( $drive_fixture['id'], $drive_fixture['cap'], 'bytes 0-4194304/524289', $large_chunk );
delegated_upload_assert( is_wp_error( $too_large ) && 413 === $too_large->data['status'], 'A chunk larger than four MiB returns 413.' );
delegated_upload_same( $before_large_chunk, count( $GLOBALS['delegated_upload_http_calls'] ), 'Oversized chunk is rejected before provider I/O.' );

// Provider progress and errors are sanitized; raw provider response data is never relayed.
$GLOBALS['delegated_upload_http_response'] = delegated_upload_response( 308, array( 'Range' => 'bytes=0-not-a-number' ), 'provider-secret-body' );
$invalid_provider_range                    = $service->forward( $drive_fixture['id'], $drive_fixture['cap'], 'bytes */524289', '' );
delegated_upload_assert( is_wp_error( $invalid_provider_range ) && 502 === $invalid_provider_range->data['status'], 'Malformed provider Range becomes a redacted 502.' );
$status_mappings = array(
	404 => 410,
	410 => 410,
	401 => 503,
	403 => 503,
	429 => 503,
	500 => 503,
	599 => 503,
	301 => 502,
	400 => 502,
);
foreach ( $status_mappings as $provider_status => $expected_status ) {
	$GLOBALS['delegated_upload_http_response'] = delegated_upload_response( $provider_status, array(), 'provider-secret-body' );
	$result                                    = $service->forward( $drive_fixture['id'], $drive_fixture['cap'], 'bytes */524289', '' );
	delegated_upload_assert( is_wp_error( $result ) && $expected_status === $result->data['status'], 'Provider statuses map to fixed safe local error classes.' );
	delegated_upload_assert( false === strpos( $result->get_error_message(), 'provider-secret-body' ), 'Provider response body is never returned in an error.' );
}
$GLOBALS['delegated_upload_http_callback'] = static function () {
	return new WP_Error( 'remote_internal', 'remote-secret-detail' );
};
$remote_error                              = $service->forward( $drive_fixture['id'], $drive_fixture['cap'], 'bytes */524289', '' );
delegated_upload_assert( is_wp_error( $remote_error ) && 503 === $remote_error->data['status'], 'Transport errors return one redacted unavailable result.' );
delegated_upload_assert( false === strpos( $remote_error->get_error_message(), 'remote-secret-detail' ), 'Transport exception text is never returned.' );
$GLOBALS['delegated_upload_http_callback'] = null;

// Completion bodies expose only the expected native/provider identity.
$GLOBALS['delegated_upload_http_response'] = delegated_upload_response( 200, array(), '' );
$drive_complete                            = $service->forward( $drive_fixture['id'], $drive_fixture['cap'], 'bytes 524288-524288/524289', 'x' );
delegated_upload_assert( $drive_complete instanceof WP_REST_Response, 'Drive may complete with an empty body when native identity is known.' );
delegated_upload_same(
	array(
		'complete' => true,
		'id'       => 'ABCDEFGHIJK',
	),
	$drive_complete->data,
	'Drive completion projects only the exact staged provider id.'
);
$GLOBALS['delegated_upload_http_response'] = delegated_upload_response( 201, array(), '{"name":"safe metadata"}' );
$drive_without_returned_id                 = $service->forward( $drive_fixture['id'], $drive_fixture['cap'], 'bytes 524288-524288/524289', 'x' );
delegated_upload_assert( $drive_without_returned_id instanceof WP_REST_Response, 'Drive may omit its id when the bound native identity is already known.' );
delegated_upload_same( 'ABCDEFGHIJK', $drive_without_returned_id->data['id'], 'Drive response metadata cannot replace the known staged identity.' );
$GLOBALS['delegated_upload_http_response'] = delegated_upload_response( 200, array(), '{"id":"another-file"}' );
delegated_upload_assert( is_wp_error( $service->forward( $drive_fixture['id'], $drive_fixture['cap'], 'bytes 524288-524288/524289', 'x' ) ), 'A Drive completion id that differs from the staged identity is rejected.' );
$GLOBALS['delegated_upload_http_response'] = delegated_upload_response( 200, array(), str_repeat( 'x', 65537 ) );
delegated_upload_assert( is_wp_error( $service->forward( $drive_fixture['id'], $drive_fixture['cap'], 'bytes 524288-524288/524289', 'x' ) ), 'Provider response bodies above 64 KiB are rejected.' );

// YouTube obtains only the server-owned bearer and rechecks after token retrieval.
$youtube_fixture = delegated_upload_reservation( $service, 'youtube', 262145 );
delegated_upload_same(
	array(
		'stage_id'    => 0,
		'provider_id' => '',
	),
	$youtube_fixture['identity'],
	'Generic YouTube upload uses its real empty staged identity.'
);
$generic_youtube_authority = $GLOBALS['delegated_upload_authority_calls'][ count( $GLOBALS['delegated_upload_authority_calls'] ) - 1 ] ?? null;
delegated_upload_assert( is_array( $generic_youtube_authority ), 'Generic YouTube finalization reaches the synthetic native authority.' );
delegated_upload_same( $youtube_fixture['identity'], $generic_youtube_authority['identity'] ?? null, 'The synthetic authority receives the exact generic YouTube identity.' );
$lms_youtube_fixture = delegated_upload_reservation(
	$service,
	'youtube',
	262145,
	array(
		'stage_id'    => 19,
		'provider_id' => '',
	)
);
delegated_upload_same(
	array(
		'stage_id'    => 19,
		'provider_id' => '',
	),
	$lms_youtube_fixture['identity'],
	'LMS YouTube upload keeps its positive stage id and empty source id.'
);
$lms_youtube_authority = $GLOBALS['delegated_upload_authority_calls'][ count( $GLOBALS['delegated_upload_authority_calls'] ) - 1 ] ?? null;
delegated_upload_assert( is_array( $lms_youtube_authority ), 'LMS YouTube finalization reaches the synthetic native authority.' );
delegated_upload_same( $lms_youtube_fixture['identity'], $lms_youtube_authority['identity'] ?? null, 'The synthetic authority receives the exact LMS YouTube identity.' );
$http_before_youtube_revoke                   = count( $GLOBALS['delegated_upload_http_calls'] );
$GLOBALS['delegated_upload_youtube_callback'] = static function () {
	$GLOBALS['delegated_upload_context_allowed'] = false;
};
$youtube_revoked                              = $service->forward( $youtube_fixture['id'], $youtube_fixture['cap'], 'bytes 262144-262144/262145', 'x' );
delegated_upload_assert( is_wp_error( $youtube_revoked ), 'YouTube forwarding reproves current delegation after obtaining its access token.' );
delegated_upload_same( $http_before_youtube_revoke, count( $GLOBALS['delegated_upload_http_calls'] ), 'Revocation during token retrieval prevents the provider request.' );
$GLOBALS['delegated_upload_context_allowed']  = true;
$GLOBALS['delegated_upload_youtube_callback'] = null;
$GLOBALS['delegated_upload_http_response']    = delegated_upload_response( 201, array(), '{"id":"ABCDEFGHIJK"}' );
$youtube_complete                             = $service->forward( $youtube_fixture['id'], $youtube_fixture['cap'], 'bytes 262144-262144/262145', 'x' );
delegated_upload_assert( $youtube_complete instanceof WP_REST_Response, 'A valid YouTube provider completion is accepted.' );
delegated_upload_same(
	array(
		'complete' => true,
		'id'       => 'ABCDEFGHIJK',
	),
	$youtube_complete->data,
	'YouTube completion returns only its validated 11-character id.'
);
$youtube_request = $GLOBALS['delegated_upload_http_calls'][ count( $GLOBALS['delegated_upload_http_calls'] ) - 1 ];
delegated_upload_same( array( 'Content-Type', 'Content-Length', 'Content-Range', 'Authorization' ), array_keys( $youtube_request['args']['headers'] ), 'YouTube forwarding adds only its server-owned bearer header.' );
delegated_upload_same( 'Bearer youtube-server-token-secret', $youtube_request['args']['headers']['Authorization'], 'The server-owned YouTube bearer is used for the provider request.' );
delegated_upload_assert( false === strpos( $youtube_request['url'], 'youtube-server-token-secret' ), 'The server bearer is never embedded in the provider URL.' );
$GLOBALS['delegated_upload_http_response'] = delegated_upload_response( 200, array(), '{"id":"too-short"}' );
delegated_upload_assert( is_wp_error( $service->forward( $youtube_fixture['id'], $youtube_fixture['cap'], 'bytes 262144-262144/262145', 'x' ) ), 'A malformed YouTube completion identity is rejected.' );
$GLOBALS['delegated_upload_youtube_token'] = "bad\r\nInjected: yes";
delegated_upload_assert( is_wp_error( $service->forward( $youtube_fixture['id'], $youtube_fixture['cap'], 'bytes 262144-262144/262145', 'x' ) ), 'A server token containing CR/LF cannot reach an HTTP header.' );
$GLOBALS['delegated_upload_youtube_token'] = 'youtube-server-token-secret';

// Exact expiry and local route guards fail without exposing reservation material.
$expired_fixture = delegated_upload_reservation( $service, 'drive' );
$expired_key     = 'free_library_du_' . $expired_fixture['id'];
$GLOBALS['delegated_upload_transient_expiry'][ $expired_key ] = time() - 1;
delegated_upload_assert( is_wp_error( $service->authorize( $expired_fixture['id'], $expired_fixture['cap'] ) ), 'Expired transient state cannot authorize a capability.' );
delegated_upload_assert( ! Free_Library_Delegated_Upload_Service::is_local_url( $finish_result['upload_url'] . '&other=value' ), 'The final URL guard permits only the one scalar upload_cap query value.' );
delegated_upload_assert( ! Free_Library_Delegated_Upload_Service::is_local_url( str_replace( $begin_id, str_repeat( 'A', 64 ), $finish_result['upload_url'] ) ), 'The final URL guard requires lowercase hex reservation identity.' );

echo "delegated-upload-service: ok\n";

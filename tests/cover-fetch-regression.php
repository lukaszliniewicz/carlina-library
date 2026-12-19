<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Isolated fixture supplies WordPress runtime doubles.
/**
 * Synthetic cover-fetch admission and optional-owner fault regression.
 *
 * @package FreeLibraryTests
 */

declare( strict_types=1 );

// phpcs:disable Universal.Files.SeparateFunctionsFromOO.Mixed -- The isolated CLI fixture declares its WordPress error double and finite host functions together.

/**
 * Require one finite fact without printing requested resources or bodies.
 *
 * @param bool   $condition Expected fact.
 * @param string $message Fixed diagnostic label.
 * @return void
 * @throws RuntimeException For an unmet assertion.
 */
function flcf_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Controlled standalone CLI assertion, not an HTML response.
		throw new RuntimeException( $message );
	}
}

if ( '--child' !== ( $argv[1] ?? '' ) ) {
	foreach ( array( 'neutral', 'network', 'marker', 'marker_false', 'marker_empty', 'wp_proxy', 'wp_proxy_false', 'wp_proxy_empty', 'wp_block', 'late' ) as $scenario ) {
		$process = proc_open(
			array( PHP_BINARY, __FILE__, '--child', $scenario ),
			array(
				0 => array( 'pipe', 'r' ),
				1 => array( 'pipe', 'w' ),
				2 => array( 'pipe', 'w' ),
			),
			$pipes
		);
		flcf_assert( is_resource( $process ), 'Synthetic provider child could not start.' );
		fclose( $pipes[0] );
		$stdout = stream_get_contents( $pipes[1] );
		$stderr = stream_get_contents( $pipes[2] );
		fclose( $pipes[1] );
		fclose( $pipes[2] );
		flcf_assert( 0 === proc_close( $process ) && '' === $stderr && str_contains( $stdout, 'cover child passed' ), 'Synthetic provider child failed.' );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Captured finite synthetic CLI child output is not a web response.
		echo $stdout;
	}
	echo "Cover-fetch regression passed; synthetic admission only, no native HTTP/TLS proof.\n";
	exit( 0 );
}

define( 'ABSPATH', __DIR__ . '/' );

/** Finite native error value for this isolated process. */
final class WP_Error {
	/**
	 * Finite error code.
	 *
	 * @var string
	 */
	private string $code;
	/**
	 * Finite error message.
	 *
	 * @var string
	 */
	private string $message;
	/**
	 * Original error data.
	 *
	 * @var mixed
	 */
	private $data;

	/**
	 * Store the exact response without WordPress bootstrap.
	 *
	 * @param string $code Error code.
	 * @param string $message Error message.
	 * @param mixed  $data Error data.
	 */
	public function __construct( string $code, string $message, $data = null ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
	}
	/**
	 * Return the stored error code.
	 *
	 * @return string
	 */
	public function get_error_code(): string {
		return $this->code;
	}
	/**
	 * Return the stored error message.
	 *
	 * @return string
	 */
	public function get_error_message(): string {
		return $this->message;
	}
	/**
	 * Return the stored error data.
	 *
	 * @return mixed
	 */
	public function get_error_data() {
		return $this->data;
	}
}

/**
 * Recognize the isolated native error shape.
 *
 * @param mixed $value Candidate response.
 * @return bool
 */
function is_wp_error( $value ): bool {
	return $value instanceof WP_Error;
}

/**
 * Preserve WordPress parser behavior without bootstrapping other owners.
 *
 * @param string $url Candidate URL.
 * @return array<string,mixed>|false
 */
function wp_parse_url( string $url ) {
	return parse_url( $url );
}

/**
 * Check generated failures for finite public diagnostics only.
 *
 * @param mixed    $result Candidate failure.
 * @param int|null $status Optional exact status.
 * @return void
 */
function flcf_error( $result, ?int $status = null ): void {
	flcf_assert( $result instanceof WP_Error, 'Expected a finite fetch error.' );
	flcf_assert( in_array( $result->get_error_code(), array( 'safe_http_unavailable', 'safe_http_invalid_url', 'safe_http_unsafe_url', 'safe_http_dns_failed', 'safe_http_invalid_response', 'safe_http_response_too_large', 'safe_http_headers_too_large', 'safe_http_redirect_rejected', 'safe_http_bad_status', 'safe_http_content_type_rejected', 'safe_http_empty_response', 'safe_http_fetch_failed' ), true ) && 'Safe cover download is unavailable.' === $result->get_error_message(), 'Generated error changed its finite code/message boundary.' );
	$data = $result->get_error_data();
	flcf_assert( is_array( $data ) && array( 'status' ) === array_keys( $data ) && in_array( $data['status'], array( 400, 413, 415, 502, 503 ), true ) && ( null === $status || $status === $data['status'] ), 'Generated error exposed unexpected data or status.' );
}

$scenario = (string) ( $argv[2] ?? '' );
flcf_assert( in_array( $scenario, array( 'neutral', 'network', 'marker', 'marker_false', 'marker_empty', 'wp_proxy', 'wp_proxy_false', 'wp_proxy_empty', 'wp_block', 'late' ), true ), 'Unknown provider child.' );
foreach ( array( 'http_proxy', 'https_proxy', 'all_proxy', 'HTTP_PROXY', 'HTTPS_PROXY', 'ALL_PROXY' ) as $proxy_name ) {
	putenv( $proxy_name );
}
if ( in_array( $scenario, array( 'marker', 'marker_false', 'marker_empty', 'network' ), true ) ) {
	define( 'IARF_SAFE_HTTP_EGRESS_PROXY', 'marker_false' === $scenario ? false : ( 'marker_empty' === $scenario ? '' : 'http://egress.invalid:3128' ) );
}
if ( in_array( $scenario, array( 'wp_proxy', 'wp_proxy_false', 'wp_proxy_empty' ), true ) ) {
	define( 'WP_PROXY_HOST', 'wp_proxy_false' === $scenario ? false : ( 'wp_proxy_empty' === $scenario ? '' : 'proxy.invalid' ) );
}
if ( 'wp_block' === $scenario ) {
	define( 'WP_HTTP_BLOCK_EXTERNAL', true );
}
$GLOBALS['flcf_provider'] = array(
	'calls'    => array(),
	'response' => array(
		'body'         => 'synthetic-body',
		'content_type' => ' IMAGE/PNG ; charset=binary',
		'bytes'        => 0,
		'url'          => 'private-diagnostic',
	),
	'throw'    => false,
);
if ( 'network' === $scenario ) {
	/**
	 * Supply only the isolated optional provider.
	 *
	 * @param string              $url Admitted URL.
	 * @param array<string,mixed> $options Fixed integrated limits.
	 * @return mixed
	 * @throws RuntimeException For the selected provider fault.
	 */
	function iarf_fetch_safe_public_resource( string $url, array $options ): mixed {
		$GLOBALS['flcf_provider']['calls'][] = array( $url, $options );
		if ( $GLOBALS['flcf_provider']['throw'] ) {
			throw new RuntimeException( 'PRIVATE https://cover.invalid/secret synthetic-body' );
		}
		return $GLOBALS['flcf_provider']['response'];
	}
}
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-cover-fetcher.php';
$dns_calls       = array();
$transport_calls = array();
$answers         = array( '8.8.8.8', '2606:4700:4700::1111', '8.8.8.8' );
$responses       = array();
$dns_fault       = false;
$transport_fault = false;
$resolver        = static function ( string $host ) use ( &$dns_calls, &$answers, &$dns_fault ): mixed {
	$dns_calls[] = $host;
	if ( $dns_fault ) {
		throw new RuntimeException( 'PRIVATE https://cover.invalid/secret synthetic-body' );
	}
	return is_callable( $answers ) ? $answers() : $answers;
};
$transport       = static function ( string $url, array $addresses, array $options ) use ( &$transport_calls, &$responses, &$transport_fault ): mixed {
	$transport_calls[] = array( $url, $addresses, $options );
	if ( $transport_fault ) {
		throw new RuntimeException( 'PRIVATE https://cover.invalid/secret synthetic-body' );
	}
	return array() === $responses ? array(
		'status'  => 200,
		'headers' => array( 'Content-Type' => ' IMAGE/PNG ; charset=binary' ),
		'body'    => 'synthetic-body',
	) : array_shift( $responses );
};
$fetcher         = new Free_Library_Cover_Fetcher( $resolver, $transport );
flcf_assert( array() === $dns_calls && array() === $transport_calls && array() === $GLOBALS['flcf_provider']['calls'], 'Loading/construction performed I/O.' );
$url     = 'https://cover.invalid/a/image.png?source=fixture#ignored';
$success = array(
	'body'         => 'synthetic-body',
	'content_type' => 'image/png',
);

if ( in_array( $scenario, array( 'marker', 'marker_false', 'wp_proxy', 'wp_proxy_false', 'wp_block' ), true ) ) {
	flcf_error( $fetcher->fetch( $url ), 503 );
	flcf_assert( array() === $dns_calls && array() === $transport_calls, 'Unsupported egress reached neutral I/O.' );
} elseif ( 'network' === $scenario ) {
	flcf_error( $fetcher->fetch( array() ), 400 );
	flcf_assert( array() === $GLOBALS['flcf_provider']['calls'], 'Invalid URL reached the integrated owner.' );
	flcf_assert( $success === $fetcher->fetch( $url ), 'Healthy Network output was not independently admitted.' );
	flcf_assert(
		array(
			array(
				'https://cover.invalid/a/image.png?source=fixture',
				array(
					'timeout_ms'    => 15000,
					'maximum_bytes' => 8388608,
					'content_types' => array( 'image/jpeg', 'image/png', 'image/webp', 'image/gif' ),
				),
			),
		) === $GLOBALS['flcf_provider']['calls'],
		'Integrated owner arguments changed.'
	);
	$network_error                        = new WP_Error( 'safe_http_unavailable', 'Current Network owner unavailable.', array( 'status' => 503 ) );
	$GLOBALS['flcf_provider']['response'] = $network_error;
	flcf_assert( $network_error === $fetcher->fetch( $url ), 'Provider WP_Error was not passed through.' );
	foreach ( array(
		null,
		false,
		'bad',
		array(),
		array(
			'body'         => array(),
			'content_type' => 'image/png',
		),
		array(
			'body'         => '',
			'content_type' => 'image/png',
		),
		array(
			'body'         => 'synthetic-body',
			'content_type' => 'text/html',
		),
		array(
			'body'         => str_repeat( 'x', 8388609 ),
			'content_type' => 'image/png',
			'bytes'        => 0,
		),
	) as $bad ) {
		$GLOBALS['flcf_provider']['response'] = $bad;
		$before                               = count( $GLOBALS['flcf_provider']['calls'] );
		flcf_error( $fetcher->fetch( $url ) );
		flcf_assert( count( $GLOBALS['flcf_provider']['calls'] ) === $before + 1, 'Present unhealthy provider was not called exactly once.' );
	}
	$GLOBALS['flcf_provider']['throw'] = true;
	flcf_error( $fetcher->fetch( $url ), 503 );
	flcf_assert( array() === $dns_calls && array() === $transport_calls, 'Present integrated owner fell back to neutral I/O.' );
} else {
	flcf_assert( $success === $fetcher->fetch( $url ), 'Neutral/empty-marker fetch failed.' );
	flcf_assert( array( '8.8.8.8', '2606:4700:4700::1111' ) === $transport_calls[0][1], 'Neutral transport lost exact deduplicated public answers.' );
	flcf_assert(
		array(
			'connect_timeout_ms' => 2000,
			'timeout_ms'         => 15000,
			'redirection'        => 0,
			'maximum_bytes'      => 8388608,
			'maximum_headers'    => 32768,
			'content_types'      => array( 'image/jpeg', 'image/png', 'image/webp', 'image/gif' ),
		) === $transport_calls[0][2],
		'Neutral limits changed.'
	);
	if ( 'late' === $scenario ) {
		/**
		 * Declare the optional owner after an earlier neutral call on this instance.
		 *
		 * @param string              $requested Admitted URL.
		 * @param array<string,mixed> $options Fixed integrated options.
		 * @return mixed
		 */
		function iarf_fetch_safe_public_resource( string $requested, array $options ): mixed {
			$GLOBALS['flcf_provider']['calls'][] = array( $requested, $options );
			return $GLOBALS['flcf_provider']['response'];
		}
		flcf_assert( $success === $fetcher->fetch( $url ) && 1 === count( $transport_calls ) && 1 === count( $GLOBALS['flcf_provider']['calls'] ), 'Same-instance owner state was cached.' );
	}
}

if ( 'neutral' === $scenario ) {
	flcf_assert( $success === $fetcher->fetch( 'HTTPS://Cover.Invalid./a/./b/../image.png?x=1#omitted' ) && 'https://cover.invalid/a/image.png?x=1' === $transport_calls[ count( $transport_calls ) - 1 ][0], 'Canonical URL case/dot/query/fragment handling changed.' );
	foreach ( array(
		'/a//image.png'    => '/a//image.png',
		'/a//../image.png' => '/a/image.png',
		'/a//'             => '/a//',
		'/a/.'             => '/a/',
		'/a/..'            => '/',
	) as $path_input => $expected_path ) {
		flcf_assert( $success === $fetcher->fetch( 'https://cover.invalid' . $path_input ) && 'https://cover.invalid' . $expected_path === $transport_calls[ count( $transport_calls ) - 1 ][0], 'Dot normalization changed a distinct empty path segment.' );
	}
	foreach ( array( null, false, 7, array(), new stdClass(), '', str_repeat( 'a', 2049 ), ' https://cover.invalid/', 'https://cover.invalid/with space', 'https://cover.invalid/%01', 'https://cover.invalid/%2f', 'https://cover.invalid/%2e', 'https://cover.invalid/%5c', 'https://user:secret@cover.invalid/', 'https://127.0.0.1/', 'https://[2606:4700::1]/', 'https://2130706433/', 'https://0x7f000001/', 'https://127.1/', 'https://localhost/', 'https://a.localhost/', 'file:///cover.png', '//cover.invalid/', 'https://cover.invalid:80/', 'http://cover.invalid:443/', 'https://bad_label.invalid/' ) as $invalid ) {
		$before     = count( $transport_calls );
		$dns_before = count( $dns_calls );
		flcf_error( $fetcher->fetch( $invalid ), 400 );
		flcf_assert( count( $transport_calls ) === $before && count( $dns_calls ) === $dns_before, 'Invalid URL reached DNS/transport.' );
	}
	foreach ( array( false, null, '8.8.8.8', array(), array( false ), array( null ), array( 7 ), array( array() ), array( '' ), array( '8.8.8.8', '127.0.0.1' ) ) as $bad_answers ) {
		$answers = $bad_answers;
		$before  = count( $transport_calls );
		flcf_error( $fetcher->fetch( $url ) );
		flcf_assert( count( $transport_calls ) === $before, 'Malformed/mixed DNS reached transport.' );
	}
	foreach ( array( '0.1.2.3', '10.0.0.1', '100.64.0.1', '127.0.0.1', '169.254.0.1', '172.16.0.1', '192.0.0.9', '192.0.2.1', '192.31.196.1', '192.52.193.1', '192.88.99.1', '192.168.0.1', '192.175.48.1', '198.18.0.1', '198.51.100.1', '203.0.113.1', '224.0.0.1', '240.0.0.1', '::1', '::ffff:8.8.8.8', '64:ff9b::808:808', '64:ff9b:1::1', '100::1', '2001::1', '2001:db8::1', '2002::1', '3fff::1', '3ffe::1', 'fc00::1', 'fe80::1', 'ff00::1' ) as $address ) {
		$answers = array( $address );
		$before  = count( $transport_calls );
		flcf_error( $fetcher->fetch( $url ), 400 );
		flcf_assert( count( $transport_calls ) === $before, 'Denied address family reached transport.' );
	}
	$answers = array( '8.8.8.8' );
	foreach (
		array(
			'../next.png'                    => 'https://cover.invalid/next.png',
			'/next.png'                      => 'https://cover.invalid/next.png',
			'?next=1'                        => 'https://cover.invalid/a/image.png?next=1',
			'//other.invalid/next.png'       => 'https://other.invalid/next.png',
			'https://other.invalid/next.png' => 'https://other.invalid/next.png',
			'http://other.invalid/next.png'  => 'http://other.invalid/next.png',
		) as $location => $expected_target
	) {
		$responses  = array(
			array(
				'status'  => 302,
				'headers' => array( 'location' => $location ),
				'body'    => '',
			),
		);
		$dns_before = count( $dns_calls );
		flcf_assert( $success === $fetcher->fetch( $url ) && count( $dns_calls ) === $dns_before + 2 && $transport_calls[ count( $transport_calls ) - 1 ][0] === $expected_target, 'Allowed redirect did not resolve/re-resolve its exact target.' );
	}
	foreach ( array( 'file:///tmp/cover', 'javascript:bad', 'https:relative', 'https://127.0.0.1/', '/%2e/next', '/bad\\path', '', 'https://other.invalid/bad path' ) as $location ) {
		$responses = array(
			array(
				'status'  => 302,
				'headers' => array( 'location' => $location ),
				'body'    => '',
			),
		);
		$before    = count( $transport_calls );
		flcf_error( $fetcher->fetch( $url ) );
		flcf_assert( count( $transport_calls ) === $before + 1, 'Forbidden redirect reached another transport.' );
	}
	$answers   = static function () use ( &$dns_calls ): array {
		return 0 === count( $dns_calls ) % 2 ? array( '127.0.0.1' ) : array( '8.8.8.8' );
	};
	$dns_calls = array();
	$responses = array(
		array(
			'status'  => 302,
			'headers' => array( 'location' => '/same-host.png' ),
			'body'    => '',
		),
	);
	$before    = count( $transport_calls );
	flcf_error( $fetcher->fetch( $url ), 400 );
	flcf_assert( 2 === count( $dns_calls ) && count( $transport_calls ) === $before + 1, 'Same-host rebind was not freshly refused.' );
	$answers   = array( '8.8.8.8' );
	$responses = array_fill(
		0,
		4,
		array(
			'status'  => 307,
			'headers' => array( 'location' => '/again.png' ),
			'body'    => '',
		)
	);
	$before    = count( $transport_calls );
	flcf_error( $fetcher->fetch( $url ), 502 );
	flcf_assert( count( $transport_calls ) === $before + 4, 'Redirect ceiling changed.' );
	$responses = array_fill(
		0,
		3,
		array(
			'status'  => 308,
			'headers' => array( 'location' => '/again.png' ),
			'body'    => '',
		)
	);
	flcf_assert( $success === $fetcher->fetch( $url ), 'Exactly three redirects no longer succeed.' );
	foreach ( array(
		null,
		false,
		array(),
		array(
			'status'  => '200',
			'headers' => array(),
			'body'    => 'synthetic-body',
		),
		array(
			'status'  => 404,
			'headers' => array(),
			'body'    => 'synthetic-body',
		),
		array(
			'status'  => 200,
			'headers' => array( 'content-type' => 'text/html' ),
			'body'    => 'synthetic-body',
		),
		array(
			'status'  => 200,
			'headers' => array( 'content-type' => 'image/png' ),
			'body'    => '',
		),
		array(
			'status'  => 200,
			'headers' => array( 'content-type' => array() ),
			'body'    => 'synthetic-body',
		),
		array(
			'status'  => 200,
			'headers' => array( 'content-type' => 'image/png' ),
			'body'    => str_repeat( 'x', 8388609 ),
		),
		array(
			'status'    => 200,
			'headers'   => array( 'content-type' => 'image/png' ),
			'body'      => 'prefix',
			'truncated' => true,
		),
		array(
			'status'  => 200,
			'headers' => array(
				'content-type' => 'image/png',
				'x-padding'    => str_repeat( 'x', 32768 ),
			),
			'body'    => 'synthetic-body',
		),
	) as $response ) {
		$responses = array( $response );
		flcf_error( $fetcher->fetch( $url ) );
	}
	foreach ( array( '-1', '+1', '1e2', '1.0', 'no', '8388609', str_repeat( '9', 100 ) ) as $declared_length ) {
		$responses = array(
			array(
				'status'  => 200,
				'headers' => array(
					'content-type'   => 'image/png',
					'content-length' => $declared_length,
				),
				'body'    => 'synthetic-body',
			),
		);
		flcf_error( $fetcher->fetch( $url ), 413 );
	}
	$responses    = array(
		array(
			'status'  => 200,
			'headers' => array(
				'content-type'   => 'image/png',
				'content-length' => '0008388608',
			),
			'body'    => str_repeat( 'x', 8388608 ),
		),
	);
	$limit_result = $fetcher->fetch( $url );
	flcf_assert( is_array( $limit_result ) && 8388608 === strlen( $limit_result['body'] ), 'Exact bounded body/declared length was not admitted.' );
	unset( $limit_result );
	$dns_fault = true;
	$before    = count( $transport_calls );
	flcf_error( $fetcher->fetch( $url ), 503 );
	flcf_assert( count( $transport_calls ) === $before, 'Resolver exception reached transport.' );
	$dns_fault       = false;
	$transport_fault = true;
	flcf_error( $fetcher->fetch( $url ), 503 );
	$transport_fault = false;
	foreach ( array( 'http_proxy', 'https_proxy', 'all_proxy', 'HTTP_PROXY', 'HTTPS_PROXY', 'ALL_PROXY' ) as $proxy_name ) {
		putenv( $proxy_name . '=http://proxy.invalid:3128' );
		$before     = count( $transport_calls );
		$dns_before = count( $dns_calls );
		flcf_error( $fetcher->fetch( $url ), 503 );
		flcf_assert( count( $transport_calls ) === $before && count( $dns_calls ) === $dns_before, 'Configured process proxy was bypassed.' );
		putenv( $proxy_name );
	}
	flcf_assert( $success === $fetcher->fetch( $url ), 'Same-instance process proxy state remained cached.' );
	$options_state = 'unavailable';
	if ( defined( 'CURLOPT_RESOLVE' ) ) {
		$builder = new ReflectionMethod( Free_Library_Cover_Fetcher::class, 'create_curl_options' );
		$state   = array();
		$options = $builder->invokeArgs( $fetcher, array( 'https://cover.invalid/a.png', array( '8.8.8.8', '2606:4700:4700::1111' ), &$state ) );
		flcf_assert( array( 'cover.invalid:443:8.8.8.8,[2606:4700:4700::1111]' ) === $options[ CURLOPT_RESOLVE ], 'One comma-separated IPv4/IPv6 pin entry was not built.' );
		flcf_assert( true === $options[ CURLOPT_SSL_VERIFYPEER ] && 2 === $options[ CURLOPT_SSL_VERIFYHOST ] && 0 === $options[ CURLOPT_FOLLOWLOCATION ] && 0 === $options[ CURLOPT_MAXREDIRS ], 'TLS or redirect native options weakened.' );
		flcf_assert( '' === $options[ CURLOPT_PROXY ] && '*' === $options[ CURLOPT_NOPROXY ] && '' === $options[ CURLOPT_ENCODING ] && 2000 === $options[ CURLOPT_CONNECTTIMEOUT_MS ] && 15000 === $options[ CURLOPT_TIMEOUT_MS ] && 'Free-Library-Cover/1.0' === $options[ CURLOPT_USERAGENT ], 'Native proxy/decoding/time/identity option contract changed.' );
		flcf_assert( array( 'Accept: image/jpeg, image/png, image/webp, image/gif', 'Connection: close' ) === $options[ CURLOPT_HTTPHEADER ], 'Native accepted media headers changed.' );
		if ( defined( 'CURLOPT_PROTOCOLS_STR' ) ) {
			flcf_assert( 'http,https' === $options[ CURLOPT_PROTOCOLS_STR ], 'Native protocol string is not exact.' );
		} else {
			flcf_assert( ( CURLPROTO_HTTP | CURLPROTO_HTTPS ) === $options[ CURLOPT_PROTOCOLS ] && 0 === $options[ CURLOPT_REDIR_PROTOCOLS ], 'Native protocol fallback weakened.' );
		}
		$header = $options[ CURLOPT_HEADERFUNCTION ];
		$write  = $options[ CURLOPT_WRITEFUNCTION ];
		$header( null, "HTTP/1.1 100 Continue\r\n" );
		$header( null, "X-Interim: old\r\n" );
		$header_bytes = $state['header_bytes'];
		$header( null, "HTTP/2 200\r\n" );
		flcf_assert( array() === $state['headers'] && $state['header_bytes'] > $header_bytes, 'Interim headers were not reset while cumulative byte accounting remained.' );
		$header( null, "Content-Type: image/png\r\n" );
		flcf_assert( 0 === $header( null, 'X-Padding: ' . str_repeat( 'x', 32768 ) ) && true === $state['headers_too_large'] && $state['header_bytes'] <= 32768, 'Header callback did not abort at its cumulative bound.' );
		$chunk = str_repeat( 'x', 8388608 );
		flcf_assert( 8388608 === $write( null, $chunk ) && 0 === $write( null, '!' ) && true === $state['body_too_large'] && 8388608 === strlen( $state['body'] ), 'Body callback accepted a truncated or oversized prefix.' );
		flcf_assert( 0 === $write( null, array() ) && 0 === $header( null, array() ), 'Malformed callback values were not safely aborted.' );
		$options_state = 'exercised';
		unset( $state, $options, $chunk );
	}
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The option-state label is one of two fixed CLI-only diagnostics.
	echo 'cover child passed: neutral; actual option/callback contract ' . $options_state . "; no native transfer\n";
} else {
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Scenario names are the fixed isolated CLI matrix.
	echo 'cover child passed: ' . $scenario . "; synthetic only\n";
}

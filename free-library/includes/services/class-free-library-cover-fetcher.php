<?php
/**
 * Bounded cover-only public HTTP owner for neutral installations.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/core/class-free-library-network-public-resource-adapter.php';

/** Fetch public raster cover bytes without retaining DNS or policy authority. */
final class Free_Library_Cover_Fetcher {
	const MAXIMUM_BYTES     = 8388608;
	const MAXIMUM_HEADERS   = 32768;
	const MAXIMUM_REDIRECTS = 3;
	const CONTENT_TYPES     = array( 'image/jpeg', 'image/png', 'image/webp', 'image/gif' );
	/**
	 * Current per-hop resolver.
	 *
	 * @var callable(string):mixed
	 */
	private $resolver;
	/**
	 * Current transport.
	 *
	 * @var callable(string,list<string>,array<string,mixed>):mixed
	 */
	private $transport;

	/**
	 * Store dependencies without observing configuration or performing I/O.
	 *
	 * @param callable(string):mixed|null                                  $resolver Optional synthetic resolver.
	 * @param callable(string,list<string>,array<string,mixed>):mixed|null $transport Optional synthetic transport.
	 */
	public function __construct( ?callable $resolver = null, ?callable $transport = null ) {
		$this->resolver  = $resolver ?? array( $this, 'resolve_dns' );
		$this->transport = $transport ?? array( $this, 'curl_transport' );
	}

	/**
	 * Fetch only admitted bounded raster bytes through the current owner.
	 *
	 * @param mixed $url Untrusted cover URL.
	 * @return array{body:non-empty-string,content_type:string}|WP_Error Admitted bytes or a finite failure.
	 */
	public function fetch( mixed $url ): array|WP_Error {
		try {
			$current = $this->admit_url( $url );
			if ( is_wp_error( $current ) ) {
				return $current;
			}
			$owner = Free_Library_Network_Public_Resource_Adapter::state();
			if ( 'available' === $owner ) {
				$response = Free_Library_Network_Public_Resource_Adapter::fetch( $current['url'] );
				return is_wp_error( $response ) ? $response : $this->admit_body( $response );
			}
			if ( 'absent' !== $owner ) {
				return $this->error( 'safe_http_unavailable', 503 );
			}
			for ( $redirects = 0; ; ++$redirects ) {
				if ( ! $this->direct_egress_available() ) {
					return $this->error( 'safe_http_unavailable', 503 );
				}
				$answers = ( $this->resolver )( $current['host'] );
				if ( ! is_array( $answers ) || array() === $answers ) {
					return $this->error( 'safe_http_dns_failed', 502 );
				}
				$addresses = array();
				foreach ( $answers as $address ) {
					if ( ! is_string( $address ) || ! self::is_public_address( $address ) ) {
						return $this->error( 'safe_http_unsafe_url', 400 );
					}
					$addresses[ $address ] = $address;
				}
				$response = ( $this->transport )(
					$current['url'],
					array_values( $addresses ),
					array(
						'connect_timeout_ms' => 2000,
						'timeout_ms'         => 15000,
						'redirection'        => 0,
						'maximum_bytes'      => self::MAXIMUM_BYTES,
						'maximum_headers'    => self::MAXIMUM_HEADERS,
						'content_types'      => self::CONTENT_TYPES,
					)
				);
				if ( is_wp_error( $response ) ) {
					return $response;
				}
				if ( ! is_array( $response ) || ! is_int( $response['status'] ?? null ) || ! is_array( $response['headers'] ?? null ) || ! is_string( $response['body'] ?? null ) ) {
					return $this->error( 'safe_http_invalid_response', 502 );
				}
				$headers = $this->admit_headers( $response['headers'] );
				if ( is_wp_error( $headers ) ) {
					return $headers;
				}
				if ( strlen( $response['body'] ) > self::MAXIMUM_BYTES || ! empty( $response['truncated'] ) ) {
					return $this->error( 'safe_http_response_too_large', 413 );
				}
				if ( isset( $headers['content-length'] ) ) {
					$length = $headers['content-length'];
					if ( 1 !== preg_match( '/\A[0-9]+\z/', $length ) ) {
						return $this->error( 'safe_http_response_too_large', 413 );
					}
					$length = ltrim( $length, '0' );
					$limit  = (string) self::MAXIMUM_BYTES;
					if ( strlen( $length ) > strlen( $limit ) || ( strlen( $length ) === strlen( $limit ) && strcmp( $length, $limit ) > 0 ) ) {
						return $this->error( 'safe_http_response_too_large', 413 );
					}
				}
				if ( in_array( $response['status'], array( 301, 302, 303, 307, 308 ), true ) ) {
					if ( $redirects >= self::MAXIMUM_REDIRECTS || ! isset( $headers['location'] ) ) {
						return $this->error( 'safe_http_redirect_rejected', 502 );
					}
					$target  = $this->resolve_redirect( $current['url'], $headers['location'] );
					$current = is_wp_error( $target ) ? $target : $this->admit_url( $target );
					if ( is_wp_error( $current ) ) {
						return $current;
					}
					continue;
				}
				if ( $response['status'] < 200 || $response['status'] >= 300 ) {
					return $this->error( 'safe_http_bad_status', 502 );
				}
				return $this->admit_body(
					array(
						'body'         => $response['body'],
						'content_type' => $headers['content-type'] ?? '',
					)
				);
			}
		} catch ( Throwable $error ) {
			return $this->error( 'safe_http_unavailable', 503 );
		}
	}

	/**
	 * Admit a provider's consumed body/MIME fields independently of claimed bytes.
	 *
	 * @param mixed $response Untrusted transport/provider output.
	 * @return array{body:non-empty-string,content_type:string}|WP_Error
	 */
	private function admit_body( mixed $response ): array|WP_Error {
		if ( ! is_array( $response ) || ! is_string( $response['body'] ?? null ) || ! is_string( $response['content_type'] ?? null ) ) {
			return $this->error( 'safe_http_invalid_response', 502 );
		}
		$bytes = strlen( $response['body'] );
		if ( 0 === $bytes ) {
			return $this->error( 'safe_http_empty_response', 502 );
		}
		if ( $bytes > self::MAXIMUM_BYTES ) {
			return $this->error( 'safe_http_response_too_large', 413 );
		}
		$content_type = strtolower( trim( explode( ';', $response['content_type'], 2 )[0] ) );
		if ( ! in_array( $content_type, self::CONTENT_TYPES, true ) ) {
			return $this->error( 'safe_http_content_type_rejected', 415 );
		}
		return array(
			'body'         => $response['body'],
			'content_type' => $content_type,
		);
	}

	/**
	 * Preserve configured egress rather than silently bypassing an unsupported proxy.
	 *
	 * @return bool Whether neutral direct I/O is permitted.
	 */
	private function direct_egress_available(): bool {
		if ( defined( 'WP_HTTP_BLOCK_EXTERNAL' ) && WP_HTTP_BLOCK_EXTERNAL ) {
			return false;
		}
		if ( defined( 'WP_PROXY_HOST' ) && '' !== WP_PROXY_HOST ) {
			return false;
		}
		foreach ( array( 'http_proxy', 'https_proxy', 'all_proxy', 'HTTP_PROXY', 'HTTPS_PROXY', 'ALL_PROXY' ) as $name ) {
			$value = getenv( $name, true );
			if ( false !== $value && '' !== $value ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Normalize a URL without resolving or performing transport I/O.
	 *
	 * @param mixed $url Untrusted initial/redirect URL.
	 * @return array{url:string,host:string,port:int}|WP_Error
	 */
	private function admit_url( mixed $url ): array|WP_Error {
		if ( ! is_string( $url ) || '' === $url || strlen( $url ) > 2048 || 1 === preg_match( '/[\x00-\x20\x7f\\\\]/', $url ) || 1 === preg_match( '/%(?:0[0-9a-f]|1[0-9a-f]|7f|2e|2f|5c)/i', $url ) ) {
			return $this->error( 'safe_http_invalid_url', 400 );
		}
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || ! isset( $parts['scheme'], $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return $this->error( 'safe_http_invalid_url', 400 );
		}
		$scheme = strtolower( $parts['scheme'] );
		$host   = strtolower( rtrim( $parts['host'], '.' ) );
		$port   = $parts['port'] ?? ( 'https' === $scheme ? 443 : 80 );
		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) || ( 'https' === $scheme ? 443 : 80 ) !== $port || '' === $host || 'localhost' === $host || str_ends_with( $host, '.localhost' ) || false !== filter_var( trim( $host, '[]' ), FILTER_VALIDATE_IP ) || 1 === preg_match( '/\A(?:0x[0-9a-f]+|[0-9]+)(?:\.(?:0x[0-9a-f]+|[0-9]+)){0,3}\z/i', $host ) || 1 !== preg_match( '/\A(?=.{1,253}\z)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)*[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\z/', $host ) ) {
			return $this->error( 'safe_http_unsafe_url', 400 );
		}
		$path = $parts['path'] ?? '/';
		if ( '' !== $path && ! str_starts_with( $path, '/' ) ) {
			return $this->error( 'safe_http_invalid_url', 400 );
		}
		$segments      = array();
		$path_segments = explode( '/', $path );
		foreach ( $path_segments as $index => $segment ) {
			if ( 0 === $index ) {
				continue;
			}
			if ( '.' === $segment ) {
				if ( array_key_last( $path_segments ) === $index ) {
					$segments[] = '';
				}
				continue;
			}
			if ( '..' === $segment ) {
				array_pop( $segments );
				if ( array_key_last( $path_segments ) === $index ) {
					$segments[] = '';
				}
			} else {
				$segments[] = $segment;
			}
		}
		$normalized_path = '/' . implode( '/', $segments );
		$query           = isset( $parts['query'] ) ? '?' . $parts['query'] : '';
		return array(
			'url'  => $scheme . '://' . $host . $normalized_path . $query,
			'host' => $host,
			'port' => $port,
		);
	}

	/**
	 * Resolve only valid relative or HTTP(S) redirect references.
	 *
	 * @param string $base Canonical base URL.
	 * @param string $location Native Location field.
	 * @return string|WP_Error Target for fresh admission and DNS resolution.
	 */
	private function resolve_redirect( string $base, string $location ): string|WP_Error {
		if ( '' === $location || strlen( $location ) > 2048 || 1 === preg_match( '/[\x00-\x20\x7f\\\\]/', $location ) ) {
			return $this->error( 'safe_http_invalid_url', 400 );
		}
		if ( 1 === preg_match( '/\Ahttps?:\/\//i', $location ) ) {
			return $location;
		}
		if ( 1 === preg_match( '/\A[a-z][a-z0-9+.-]*:/i', $location ) ) {
			return $this->error( 'safe_http_invalid_url', 400 );
		}
		$parts  = wp_parse_url( $base );
		$origin = $parts['scheme'] . '://' . $parts['host'];
		if ( str_starts_with( $location, '//' ) ) {
			return $parts['scheme'] . ':' . $location;
		}
		if ( str_starts_with( $location, '/' ) ) {
			return $origin . $location;
		}
		if ( str_starts_with( $location, '?' ) ) {
			return $origin . $parts['path'] . $location;
		}
		if ( str_starts_with( $location, '#' ) ) {
			return $base . $location;
		}
		return $origin . substr( $parts['path'], 0, (int) strrpos( $parts['path'], '/' ) + 1 ) . $location;
	}

	/**
	 * Check global scope plus the integrated owner's conservative deny family.
	 *
	 * Also the address rule of the source connectors (Free_Library_Source_Egress).
	 *
	 * @param string $address Untrusted DNS answer.
	 * @return bool Whether every bit belongs to admitted public unicast space.
	 */
	public static function is_public_address( string $address ): bool {
		if ( false === filter_var( $address, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE ) ) {
			return false;
		}
		$packed = inet_pton( $address );
		if ( false === $packed ) {
			return false;
		}
		foreach ( array( '0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16', '172.16.0.0/12', '192.0.0.0/24', '192.0.2.0/24', '192.31.196.0/24', '192.52.193.0/24', '192.88.99.0/24', '192.168.0.0/16', '192.175.48.0/24', '198.18.0.0/15', '198.51.100.0/24', '203.0.113.0/24', '224.0.0.0/4', '240.0.0.0/4', '::/96', '::ffff:0:0/96', '64:ff9b::/96', '64:ff9b:1::/48', '100::/64', '2001::/23', '2001:db8::/32', '2002::/16', '3fff::/20', '3ffe::/16', 'fc00::/7', 'fe80::/10', 'fec0::/10', 'ff00::/8' ) as $range ) {
			list( $network, $bits ) = explode( '/', $range, 2 );
			$network                = inet_pton( $network );
			if ( false === $network ) {
				return false;
			}
			if ( strlen( $packed ) !== strlen( $network ) ) {
				continue;
			}
			$bytes     = intdiv( (int) $bits, 8 );
			$remainder = (int) $bits % 8;
			if ( substr( $packed, 0, $bytes ) === substr( $network, 0, $bytes ) && ( 0 === $remainder || ( ord( $packed[ $bytes ] ) & ( 0xff << ( 8 - $remainder ) ) ) === ( ord( $network[ $bytes ] ) & ( 0xff << ( 8 - $remainder ) ) ) ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Admit actual header fields without accepting compound/malformed values.
	 *
	 * @param array<array-key,mixed> $headers Transport header map.
	 * @return array<string,string>|WP_Error Normalized bounded fields.
	 */
	private function admit_headers( array $headers ): array|WP_Error {
		$normalized = array();
		$bytes      = 0;
		foreach ( $headers as $name => $value ) {
			if ( ! is_string( $name ) || ! is_string( $value ) || 1 !== preg_match( '/\A[!#$%&\'*+.^_`|~0-9a-z-]+\z/i', $name ) ) {
				return $this->error( 'safe_http_invalid_response', 502 );
			}
			$bytes += strlen( $name ) + strlen( $value ) + 4;
			if ( $bytes > self::MAXIMUM_HEADERS ) {
				return $this->error( 'safe_http_headers_too_large', 413 );
			}
			$name                = strtolower( $name );
			$value               = trim( $value );
			$normalized[ $name ] = isset( $normalized[ $name ] ) ? $normalized[ $name ] . ', ' . $value : $value;
		}
		return $normalized;
	}

	/**
	 * Resolve A/AAAA records without exposing native warning diagnostics.
	 *
	 * @param string $host Admitted DNS host.
	 * @return list<mixed> Actual DNS address fields for subsequent strict admission.
	 */
	private function resolve_dns( string $host ): array {
		if ( ! function_exists( 'dns_get_record' ) ) {
			return array();
		}
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- Contain native URL/host diagnostics; callers receive finite errors and the prior handler is restored in finally.
		set_error_handler( static fn(): bool => true );
		try {
			$records = dns_get_record( $host, DNS_A | DNS_AAAA );
		} finally {
			restore_error_handler();
		}
		if ( ! is_array( $records ) ) {
			return array();
		}
		$addresses = array();
		foreach ( $records as $record ) {
			if ( array_key_exists( 'ip', $record ) ) {
				$addresses[] = $record['ip'];
			} elseif ( array_key_exists( 'ipv6', $record ) ) {
				$addresses[] = $record['ipv6'];
			}
		}
		return $addresses;
	}

	/**
	 * Build the one actual cURL options/callback tuple without performing I/O.
	 *
	 * @param string              $url Canonical admitted URL.
	 * @param array<int,string>   $addresses Exact admitted DNS answers.
	 * @param array<string,mixed> $state Per-hop bounded callback state, initialized here.
	 * @return array<int,mixed> Fixed native options.
	 */
	private function create_curl_options( string $url, array $addresses, array &$state ): array {
		$parts  = wp_parse_url( $url );
		$port   = 'https' === $parts['scheme'] ? 443 : 80;
		$pinned = array();
		foreach ( $addresses as $address ) {
			$pinned[] = str_contains( $address, ':' ) ? '[' . $address . ']' : $address;
		}
		$state   = array(
			'body'              => '',
			'headers'           => array(),
			'header_bytes'      => 0,
			'body_too_large'    => false,
			'headers_too_large' => false,
		);
		$options = array(
			CURLOPT_RETURNTRANSFER    => false,
			CURLOPT_FOLLOWLOCATION    => 0,
			CURLOPT_MAXREDIRS         => 0,
			CURLOPT_CONNECTTIMEOUT_MS => 2000,
			CURLOPT_TIMEOUT_MS        => 15000,
			CURLOPT_SSL_VERIFYPEER    => true,
			CURLOPT_SSL_VERIFYHOST    => 2,
			CURLOPT_RESOLVE           => array( $parts['host'] . ':' . $port . ':' . implode( ',', $pinned ) ),
			CURLOPT_ENCODING          => '',
			CURLOPT_USERAGENT         => 'Free-Library-Cover/1.0',
			CURLOPT_HTTPHEADER        => array( 'Accept: ' . implode( ', ', self::CONTENT_TYPES ), 'Connection: close' ),
			CURLOPT_PROXY             => '',
			CURLOPT_NOPROXY           => '*',
			CURLOPT_HEADERFUNCTION    => static function ( $handle, $line ) use ( &$state ): int {
				unset( $handle );
				if ( ! is_string( $line ) || $state['headers_too_large'] ) {
					return 0;
				}
				$length = strlen( $line );
				if ( $length > self::MAXIMUM_HEADERS - $state['header_bytes'] ) {
					$state['headers_too_large'] = true;
					return 0;
				}
				$state['header_bytes'] += $length;
				if ( 1 === preg_match( '/\AHTTP\/\d(?:\.\d)?[ \t]+[0-9]{3}(?:[ \t]|\r?\n|\z)/i', $line ) ) {
					$state['headers'] = array();
				} elseif ( str_contains( $line, ':' ) ) {
					list( $name, $value ) = explode( ':', $line, 2 );
					$name  = strtolower( trim( $name ) );
					$value = trim( $value );
					$state['headers'][ $name ] = isset( $state['headers'][ $name ] ) ? $state['headers'][ $name ] . ', ' . $value : $value;
				}
				return $length;
			},
			CURLOPT_WRITEFUNCTION     => static function ( $handle, $chunk ) use ( &$state ): int {
				unset( $handle );
				if ( ! is_string( $chunk ) || $state['body_too_large'] ) {
					return 0;
				}
				$length = strlen( $chunk );
				if ( $length > self::MAXIMUM_BYTES - strlen( $state['body'] ) ) {
					$state['body_too_large'] = true;
					return 0;
				}
				$state['body'] .= $chunk;
				return $length;
			},
		);
		if ( defined( 'CURLOPT_PROTOCOLS_STR' ) ) {
			$options[ CURLOPT_PROTOCOLS_STR ] = 'http,https';
		} else {
			$options[ CURLOPT_PROTOCOLS ]       = CURLPROTO_HTTP | CURLPROTO_HTTPS;
			$options[ CURLOPT_REDIR_PROTOCOLS ] = 0;
		}
		return $options;
	}

	/**
	 * Execute one pinned hop with checked setup and no retained handle.
	 *
	 * @param string              $url Canonical admitted URL.
	 * @param array<int,string>   $addresses All admitted DNS answers.
	 * @param array<string,mixed> $options Fixed fetch ABI, never caller-configurable.
	 * @return array{status:int,headers:array<string,string>,body:string}|WP_Error
	 */
	private function curl_transport( string $url, array $addresses, array $options ): array|WP_Error {
		unset( $options );
		if ( ! function_exists( 'curl_init' ) || ! function_exists( 'curl_version' ) ) {
			return $this->error( 'safe_http_unavailable', 503 );
		}
		$handle = null;
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- Contain native URL/host diagnostics; callers receive finite errors and the prior handler is restored in finally.
		set_error_handler( static fn(): bool => true );
		try {
			$version = curl_version();
			if ( ! is_array( $version ) || ! is_int( $version['version_number'] ?? null ) || $version['version_number'] < 0x073b00 || ! is_array( $version['protocols'] ?? null ) || ! in_array( 'http', $version['protocols'], true ) || ! in_array( 'https', $version['protocols'], true ) ) {
				return $this->error( 'safe_http_unavailable', 503 );
			}
			// phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_init -- DNS-pinned bounded transport; ordinary WordPress HTTP cannot preserve this contract.
			$handle = curl_init( $url );
			if ( ! $handle instanceof CurlHandle ) {
				return $this->error( 'safe_http_unavailable', 503 );
			}
			$state = array();
			// phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt_array -- DNS-pinned bounded transport; ordinary WordPress HTTP cannot preserve this contract.
			if ( true !== curl_setopt_array( $handle, $this->create_curl_options( $url, $addresses, $state ) ) ) {
				return $this->error( 'safe_http_unavailable', 503 );
			}
			// phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_exec -- DNS-pinned bounded transport; ordinary WordPress HTTP cannot preserve this contract.
			$ok = curl_exec( $handle );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_getinfo -- DNS-pinned bounded transport; ordinary WordPress HTTP cannot preserve this contract.
			$status = (int) curl_getinfo( $handle, CURLINFO_RESPONSE_CODE );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_errno -- DNS-pinned bounded transport; ordinary WordPress HTTP cannot preserve this contract.
			$errno = curl_errno( $handle );
			if ( $state['body_too_large'] ) {
				return $this->error( 'safe_http_response_too_large', 413 );
			}
			if ( $state['headers_too_large'] ) {
				return $this->error( 'safe_http_headers_too_large', 413 );
			}
			if ( false === $ok || 0 !== $errno ) {
				return $this->error( 'safe_http_fetch_failed', 502 );
			}
			return array(
				'status'  => $status,
				'headers' => $state['headers'],
				'body'    => $state['body'],
			);
		} catch ( Throwable $error ) {
			return $this->error( 'safe_http_unavailable', 503 );
		} finally {
			unset( $handle );
			restore_error_handler();
		}
	}

	/**
	 * Return only the fixed internal message and finite status.
	 *
	 * @param string $code Internal literal failure code.
	 * @param int    $status Fixed HTTP status.
	 * @return WP_Error
	 */
	private function error( string $code, int $status ): WP_Error {
		return new WP_Error( $code, 'Safe cover download is unavailable.', array( 'status' => $status ) );
	}
}

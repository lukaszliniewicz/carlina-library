<?php
/**
 * Bounded, address-pinned HTTP for source connectors.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! interface_exists( 'Free_Library_Source_HTTP_Port' ) ) {
	require_once __DIR__ . '/interface-free-library-source-http-port.php';
}
if ( ! class_exists( 'Free_Library_Source_Egress' ) ) {
	require_once __DIR__ . '/class-free-library-source-egress.php';
}

/**
 * Goes through `wp_remote_request`, so that a site's proxy and filters hold,
 * and adds to this one request what WordPress cannot ask for: the admitted
 * addresses, a byte limit that stops the transfer, and no body for statuses the
 * caller does not want.
 */
final class Free_Library_Source_HTTP implements Free_Library_Source_HTTP_Port {
	/** Largest answer body unless the caller says otherwise. */
	const MAXIMUM_BYTES = 8388608;
	/** Bytes a second below which an upload counts as standing still. */
	const IDLE_BYTES = 1024;
	/** Argument that marks our own request inside WordPress hooks. */
	const MARKER = 'carlina_source_request';

	/**
	 * Decides where a request may go.
	 *
	 * @var Free_Library_Source_Egress
	 */
	private $egress;

	/**
	 * Store the address rules.
	 *
	 * @param Free_Library_Source_Egress $egress Address rules.
	 */
	public function __construct( Free_Library_Source_Egress $egress ) {
		$this->egress = $egress;
	}

	/**
	 * Send one request and follow nothing.
	 *
	 * @param string              $method HTTP method.
	 * @param string              $url Absolute URL.
	 * @param array<string,mixed> $options See the port.
	 * @return array<string,mixed> Finite answer.
	 */
	public function request( string $method, string $url, #[\SensitiveParameter] array $options = array() ): array {
		$admitted = $this->egress->admit( $url );
		if ( 'ok' !== $admitted['state'] ) {
			return $this->failed( 'unresolved' === $admitted['reason'] ? 'unreachable' : 'refused_address' );
		}
		// An address can only be pinned in cURL, which WordPress prefers when it can speak TLS.
		if ( ! function_exists( 'curl_init' ) || ! function_exists( 'curl_exec' ) || ! function_exists( 'curl_setopt_array' ) || ! function_exists( 'curl_version' ) || ! ( CURL_VERSION_SSL & curl_version()['features'] ) ) {
			return $this->failed( 'no_pinning' );
		}

		$max_bytes = (int) ( $options['max_bytes'] ?? self::MAXIMUM_BYTES );
		$to_file   = isset( $options['to_file'] ) ? (string) $options['to_file'] : null;
		$upload    = null;
		if ( isset( $options['body_file'] ) ) {
			$upload = $this->open_body( $method, $options );
			if ( null === $upload ) {
				return $this->failed( 'unreachable' );
			}
		}
		$state = (object) array(
			'pinned'   => false,
			'answered' => false,
			'stop'     => null,
			'status'   => 0,
			'bytes'    => 0,
			'body'     => '',
			'file'     => null,
			'upload'   => $upload['stream'] ?? null,
			'length'   => $upload['length'] ?? 0,
			'left'     => $upload['length'] ?? 0,
			'idle'     => $upload['idle'] ?? 0,
		);
		$file  = null;
		if ( null !== $to_file ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Streams into the caller's temporary file.
			$file = fopen( $to_file, 'wb' );
			if ( false === $file ) {
				if ( null !== $upload ) {
					// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closes the body opened by open_body().
					fclose( $upload['stream'] );
				}
				return $this->failed( 'unreachable' );
			}
			$state->file = $file;
		}

		$parts  = wp_parse_url( $url );
		$target = $admitted['origin'] . ( $parts['path'] ?? '/' ) . ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' );
		$token  = bin2hex( random_bytes( 8 ) );
		$hooks  = $this->hooks( $token, $target, $admitted, (array) ( $options['stop_on'] ?? array() ), $max_bytes, $state );
		// Late enough to have the last word.
		add_filter( 'http_request_args', $hooks['args'], 999999, 1 );
		add_filter( 'https_ssl_verify', $hooks['verify'], 999999, 2 );
		add_filter( 'pre_http_request', $hooks['answered'], 999999, 2 );
		add_action( 'http_api_curl', $hooks['curl'], 999999, 3 );
		try {
			$response = wp_remote_request(
				$target,
				array(
					'method'              => $method,
					// An empty value takes `Expect: 100-continue` away from an upload.
					'headers'             => (array) ( $options['headers'] ?? array() ) + ( null === $state->upload ? array() : array( 'Expect' => '' ) ),
					'body'                => null === $state->upload ? ( $options['body'] ?? null ) : null,
					'timeout'             => $options['timeout'] ?? 30,
					'redirection'         => 0,
					'httpversion'         => '1.1',
					'sslverify'           => true,
					'decompress'          => false,
					'cookies'             => array(),
					'limit_response_size' => $max_bytes + 1,
					'user-agent'          => self::user_agent( $options['user_agent'] ?? null ),
					self::MARKER          => $token,
				)
			);
			return $this->answer( $response, $state, (array) ( $options['stop_on'] ?? array() ), $max_bytes, $to_file );
		} catch ( Throwable $error ) {
			// The message of a transport error can quote the request, so it goes nowhere.
			return $this->failed( 'unreachable' );
		} finally {
			remove_filter( 'http_request_args', $hooks['args'], 999999 );
			remove_filter( 'https_ssl_verify', $hooks['verify'], 999999 );
			remove_filter( 'pre_http_request', $hooks['answered'], 999999 );
			remove_action( 'http_api_curl', $hooks['curl'], 999999 );
			if ( is_resource( $file ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closes the stream opened above.
				fclose( $file );
			}
			if ( is_resource( $state->upload ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closes the body opened by open_body().
				fclose( $state->upload );
			}
		}
	}

	/**
	 * Open the part of a file that is sent as the body.
	 *
	 * @param string              $method HTTP method.
	 * @param array<string,mixed> $options Options of the request.
	 * @return array{stream:resource,length:int,idle:int}|null Null when the bytes asked for are not there to be sent.
	 */
	private function open_body( string $method, #[\SensitiveParameter] array $options ): ?array {
		$path   = (string) $options['body_file'];
		$offset = (int) ( $options['body_offset'] ?? 0 );
		clearstatcache( true, $path );
		$size = is_file( $path ) && is_readable( $path ) ? filesize( $path ) : false;
		if ( 'PUT' !== $method || false === $size || $offset < 0 || $offset > $size ) {
			return null;
		}
		$length = (int) ( $options['body_length'] ?? $size - $offset );
		if ( $length < 0 || $length > $size - $offset ) {
			return null;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Reads the caller's file piece by piece.
		$stream = fopen( $path, 'rb' );
		if ( false === $stream ) {
			return null;
		}
		if ( 0 !== fseek( $stream, $offset ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closes the stream opened above.
			fclose( $stream );
			return null;
		}
		return array(
			'stream' => $stream,
			'length' => $length,
			'idle'   => max( 1, (int) ( $options['timeout'] ?? 60 ) ),
		);
	}

	/**
	 * The callbacks that bind one request.
	 *
	 * @param string              $token Marker of this request.
	 * @param string              $target URL of this request.
	 * @param array<string,mixed> $admitted Admission of the URL.
	 * @param array<mixed>        $stop_on Statuses whose body is not wanted.
	 * @param int                 $max_bytes Body limit.
	 * @param object              $state What the transfer reports.
	 * @return array{args:Closure,verify:Closure,answered:Closure,curl:Closure}
	 */
	private function hooks( string $token, string $target, array $admitted, array $stop_on, int $max_bytes, object $state ): array {
		return array(
			// No other filter may switch off verification or switch on redirects.
			'args'     => static function ( $args ) use ( $token ) {
				if ( is_array( $args ) && ( $args[ self::MARKER ] ?? null ) === $token ) {
					$args['sslverify']   = true;
					$args['redirection'] = 0;
					$args['cookies']     = array();
				}
					return $args;
			},
			'verify'   => static fn( $verify, $url = '' ) => $url === $target && ! $verify ? true : $verify,
			// A filter that answers instead of the network needs no pinning.
			'answered' => static function ( $pre, $args = array() ) use ( $token, $state ) {
				if ( false !== $pre && ( $args[ self::MARKER ] ?? null ) === $token ) {
					$state->answered = true;
				}
					return $pre;
			},
			'curl'     => function ( $handle, $args = array() ) use ( $token, $admitted, $stop_on, $max_bytes, $state ) {
				if ( ( $args[ self::MARKER ] ?? null ) === $token ) {
					$this->bind( $handle, $admitted, $stop_on, $max_bytes, $state );
				}
			},
		);
	}

	/**
	 * Pin the addresses and take over the body of one cURL handle.
	 *
	 * Writes never report a short count, which would make the WordPress
	 * transport send the request again; the progress callback ends the transfer.
	 *
	 * @param mixed               $handle cURL handle.
	 * @param array<string,mixed> $admitted Admission of the URL.
	 * @param array<mixed>        $stop_on Statuses whose body is not wanted.
	 * @param int                 $max_bytes Body limit.
	 * @param object              $state What the transfer reports.
	 * @return void
	 */
	private function bind( $handle, array $admitted, array $stop_on, int $max_bytes, object $state ): void {
		$inspect = static function ( $handle ) use ( $stop_on, $state ): void {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_getinfo -- Status of the transfer in progress.
			$status = (int) curl_getinfo( $handle, CURLINFO_RESPONSE_CODE );
			if ( in_array( $status, $stop_on, true ) ) {
				$state->status = $status;
				$state->stop   = $state->stop ?? 'status';
			}
		};
		$pinned  = array();
		foreach ( $admitted['addresses'] as $address ) {
			$pinned[] = str_contains( $address, ':' ) ? '[' . $address . ']' : $address;
		}
		$options = array(
			CURLOPT_FOLLOWLOCATION        => false,
			CURLOPT_SSL_VERIFYPEER        => true,
			CURLOPT_SSL_VERIFYHOST        => 2,
			CURLOPT_ENCODING              => 'identity',
			// After a decoding error WordPress would send the request again.
			CURLOPT_HTTP_CONTENT_DECODING => false,
			CURLOPT_NOPROGRESS            => false,
			CURLOPT_XFERINFOFUNCTION      => static function ( $handle ) use ( $inspect, $state ): int {
				$inspect( $handle );
				return null === $state->stop ? 0 : 1;
			},
			CURLOPT_WRITEFUNCTION         => static function ( $handle, string $chunk ) use ( $inspect, $max_bytes, $state ): int {
				$length = strlen( $chunk );
				$inspect( $handle );
				if ( null !== $state->stop ) {
					return $length;
				}
				if ( $length > $max_bytes - $state->bytes ) {
					$state->stop = 'too_large';
					return $length;
				}
				$state->bytes += $length;
				if ( null === $state->file ) {
					$state->body .= $chunk;
					// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Streams into the caller's temporary file.
				} elseif ( fwrite( $state->file, $chunk ) !== $length ) {
					$state->stop = 'write_failed';
				}
				return $length;
			},
		);
		if ( null !== $state->upload ) {
			$options += array(
				CURLOPT_UPLOAD          => true,
				CURLOPT_CUSTOMREQUEST   => 'PUT',
				CURLOPT_INFILESIZE      => $state->length,
				CURLOPT_READFUNCTION    => static function ( $handle, $stream, int $most ) use ( $state ): string {
					if ( $state->left < 1 || null === $state->upload ) {
						return '';
					}
					// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- The body opened by open_body().
					$piece = fread( $state->upload, min( $most, $state->left ) );
					if ( false === $piece || '' === $piece ) {
						// The file became shorter: the progress callback ends the transfer.
						$state->stop = $state->stop ?? 'read_failed';
						return '';
					}
					$state->left -= strlen( $piece );
					return $piece;
				},
				// A large body over a slow line may take any time, as long as it moves.
				CURLOPT_TIMEOUT         => 0,
				CURLOPT_LOW_SPEED_LIMIT => self::IDLE_BYTES,
				CURLOPT_LOW_SPEED_TIME  => $state->idle,
			);
		}
		// An address written in the URL needs no lookup and no pin.
		if ( false === filter_var( $admitted['host'], FILTER_VALIDATE_IP ) ) {
			$options[ CURLOPT_RESOLVE ] = array( $admitted['host'] . ':' . $admitted['port'] . ':' . implode( ',', $pinned ) );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt_array -- WordPress offers no argument for any of these.
		$state->pinned = curl_setopt_array( $handle, $options );
	}

	/**
	 * Turn what WordPress returned into the finite answer.
	 *
	 * @param mixed       $response Result of wp_remote_request().
	 * @param object      $state What the transfer reported.
	 * @param list<int>   $stop_on Statuses whose body is not wanted.
	 * @param int         $max_bytes Body limit.
	 * @param string|null $to_file Target file.
	 * @return array<string,mixed>
	 */
	private function answer( mixed $response, object $state, array $stop_on, int $max_bytes, ?string $to_file ): array {
		if ( 'too_large' === $state->stop ) {
			return $this->failed( 'too_large' );
		}
		if ( 'write_failed' === $state->stop || 'read_failed' === $state->stop ) {
			return $this->failed( 'unreachable' );
		}
		$stopped = 'status' === $state->stop;
		if ( is_wp_error( $response ) && ! $stopped ) {
			return $this->failed( str_contains( $response->get_error_message(), 'cURL error 28' ) ? 'timed_out' : 'unreachable' );
		}
		// Another transport would have connected to whatever the name resolved to by then.
		if ( ! $state->pinned && ! $state->answered ) {
			return $this->failed( 'no_pinning' );
		}

		$headers = array();
		$status  = $state->status;
		$body    = $state->body;
		if ( ! is_wp_error( $response ) ) {
			$status = (int) wp_remote_retrieve_response_code( $response );
			$raw    = wp_remote_retrieve_headers( $response );
			$raw    = is_object( $raw ) ? $raw->getAll() : (array) $raw;
			foreach ( $raw as $name => $value ) {
				$headers[ strtolower( (string) $name ) ] = implode( ', ', array_map( 'strval', (array) $value ) );
			}
			if ( $state->answered ) {
				$body = in_array( $status, $stop_on, true ) ? '' : (string) wp_remote_retrieve_body( $response );
				if ( strlen( $body ) > $max_bytes ) {
					return $this->failed( 'too_large' );
				}
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Streams into the caller's temporary file.
				if ( null !== $state->file && fwrite( $state->file, $body ) !== strlen( $body ) ) {
					return $this->failed( 'unreachable' );
				}
			}
		}

		$answer = array(
			'state'   => 'answered',
			'status'  => $status,
			'headers' => $headers,
		);
		return $answer + ( null === $to_file ? array( 'body' => $stopped ? '' : $body ) : array( 'file' => $to_file ) );
	}

	/**
	 * Admit one explicit user agent, keeping the default for ordinary callers.
	 *
	 * @param mixed $value Caller-supplied user agent, if any.
	 * @return string Bounded ASCII user agent.
	 */
	private static function user_agent( $value ): string {
		if ( ! is_string( $value ) || '' === $value || strlen( $value ) > 200 || 1 === preg_match( '/[\x00-\x1f\x7f]/', $value ) ) {
			return 'Carlina-Library/' . ( defined( 'FREE_LIBRARY_VERSION' ) ? FREE_LIBRARY_VERSION : '0' );
		}
		return $value;
	}

	/**
	 * Build a failure that names nothing of the request.
	 *
	 * @param string $reason Finite reason.
	 * @return array{state:string,reason:string}
	 */
	private function failed( string $reason ): array {
		return array(
			'state'  => 'failed',
			'reason' => $reason,
		);
	}
}

<?php
/**
 * Short-lived, OAuth-bound forwarding for resumable provider uploads.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Store provider upload reservations encrypted and forward bounded chunks.
 *
 * Provider URLs, delegation references and identities remain in authenticated
 * encrypted transient state. Public results contain only the Library route and
 * an app-signed capability.
 */
final class Free_Library_Delegated_Upload_Service {
	/** Maximum bytes forwarded in one request. */
	public const MAX_CHUNK_BYTES = 4194304;

	/** Required alignment for resumable non-final chunks and chunk starts. */
	public const CHUNK_UNIT = 262144;

	/** Maximum lifetime for an upload reservation and its capability. */
	public const MAX_TTL = 900;

	/** Maximum accepted encrypted transient envelope length. */
	private const MAX_ENVELOPE_BYTES = 24576;

	/** Maximum accepted provider URL length. */
	private const MAX_PROVIDER_URL_BYTES = 8192;

	/** Maximum response body read from a provider. */
	private const MAX_RESPONSE_BYTES = 65536;

	/** Required current delegated scopes. */
	private const REQUIRED_SCOPES = array( 'library.read', 'library.content.write', 'library.import' );

	/**
	 * Reserve encrypted state before the caller initiates provider I/O.
	 *
	 * @param string               $provider Provider discriminator.
	 * @param int                  $total    Exact provider object size.
	 * @param string               $mime     Exact content type for the upload.
	 * @param array<string, mixed> $target   Allowlisted native target context.
	 * @return string|WP_Error Reservation id or a fixed safe failure.
	 */
	public function begin( string $provider, int $total, string $mime, array $target ): string|WP_Error {
		if ( ! $this->valid_provider( $provider ) || $total < 1 || ! $this->valid_mime( $mime ) ) {
			return $this->error( 'invalid', 400 );
		}

		$target_json = $this->target_json( $target );
		if ( null === $target_json ) {
			return $this->error( 'invalid', 400 );
		}

		try {
			$maximum = function_exists( 'apply_filters' )
				? apply_filters( 'free_library_max_resumable_provider_upload_bytes', 4 * 1024 * 1024 * 1024, $mime )
				: 4 * 1024 * 1024 * 1024;
			$maximum = is_numeric( $maximum ) ? max( 1, (int) $maximum ) : 1;
			if ( $total > $maximum ) {
				return $this->error( 'too_large', 413 );
			}

			$authority = $this->capture_current_authority();
			if ( null === $authority ) {
				return $this->error( 'denied', 403 );
			}

			$now = time();
			if ( $now > PHP_INT_MAX - self::MAX_TTL ) {
				return $this->error( 'unavailable', 503 );
			}
			$expires_at = min( $now + self::MAX_TTL, $authority['reference']['exp'] );
			if ( $expires_at <= $now ) {
				return $this->error( 'denied', 403 );
			}

			$id    = bin2hex( random_bytes( 32 ) );
			$state = array(
				'v'        => 1,
				'id'       => $id,
				'actor'    => $authority['actor'],
				'ref'      => $authority['reference'],
				'exp'      => $expires_at,
				'provider' => $provider,
				'total'    => $total,
				'mime'     => $mime,
				'target'   => $target,
				'identity' => null,
				'url'      => '',
			);

			$stored = $this->persist_state( $id, $state, true );
			if ( is_wp_error( $stored ) ) {
				return $stored;
			}

			return $id;
		} catch ( Throwable $error ) {
			return $this->error( 'unavailable', 503 );
		}
	}

	/**
	 * Bind a provider-created resumable session to the current delegated actor.
	 *
	 * @param string               $reservation Reservation id returned by begin().
	 * @param string               $provider_url Provider resumable URL.
	 * @param array<string, mixed> $identity     Native staged identity.
	 * @return array<string, mixed>|WP_Error Public upload projection or a fixed safe failure.
	 */
	public function finish( string $reservation, string $provider_url, array $identity ): array|WP_Error {
		if ( ! $this->valid_id( $reservation ) ) {
			return $this->error( 'invalid', 400 );
		}

		try {
			$loaded = $this->load_state( $reservation );
			if ( is_wp_error( $loaded ) ) {
				return $loaded;
			}
			$state = $loaded['state'];
			if ( null !== $state['identity'] || '' !== $state['url'] ) {
				return $this->error( 'conflict', 409 );
			}

			$current = $this->capture_current_authority();
			if ( null === $current || $current['actor'] !== $state['actor'] || ! $this->same_reference( $current['reference'], $state['ref'] ) ) {
				return $this->error( 'denied', 403 );
			}
			if ( ! $this->valid_provider_url( $provider_url, $state['provider'] ) || ! $this->valid_identity( $identity, $state['provider'] ) ) {
				return $this->error( 'invalid', 400 );
			}

			$state['identity'] = $identity;
			$state['url']      = $provider_url;
			$authority         = $this->check_authority( $state );
			if ( null === $authority ) {
				return $this->error( 'unavailable', 503 );
			}
			if ( ! $authority ) {
				return $this->error( 'denied', 403 );
			}

			$stored = $this->persist_state( $reservation, $state, false );
			if ( is_wp_error( $stored ) ) {
				return $stored;
			}

			$capability = $this->make_capability( $reservation, $state['actor'], $state['exp'], $stored );
			if ( null === $capability ) {
				return $this->error( 'unavailable', 503 );
			}
			$route      = rest_url( 'free-library/v1/uploads/delegated/' . $reservation );
			$upload_url = add_query_arg( 'upload_cap', $capability, $route );
			if ( ! self::is_local_url( $upload_url ) ) {
				return $this->error( 'unavailable', 503 );
			}

			return array(
				'upload_url'          => $upload_url,
				'upload_method'       => 'PUT',
				'maximum_chunk_bytes' => self::MAX_CHUNK_BYTES,
				'expires_at'          => $state['exp'],
			);
		} catch ( Throwable $error ) {
			return $this->error( 'unavailable', 503 );
		}
	}

	/**
	 * Reprove capability and current authority without serializing internal state.
	 *
	 * @param string $id         Reservation id.
	 * @param string $capability App-signed capability.
	 * @return array<string, mixed>|WP_Error Internal authenticated state or a fixed safe failure.
	 */
	public function authorize( string $id, string $capability ): array|WP_Error {
		if ( ! $this->valid_id( $id ) ) {
			return $this->error( 'denied', 403 );
		}

		try {
			$claims = $this->verify_capability( $id, $capability );
			if ( null === $claims ) {
				return $this->error( 'denied', 403 );
			}

			$current_user = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
			if ( $current_user > 0 && $current_user !== $claims['u'] ) {
				return $this->error( 'denied', 403 );
			}

			$loaded = $this->load_state( $id, $claims['b'] );
			if ( is_wp_error( $loaded ) ) {
				return $loaded;
			}
			$state = $loaded['state'];
			if ( $claims['s'] !== $state['id'] || $claims['u'] !== $state['actor'] || $claims['exp'] !== $state['exp']
				|| null === $state['identity'] || ! $this->valid_provider_url( $state['url'], $state['provider'] ) ) {
				return $this->error( 'denied', 403 );
			}

			$authorization = $this->reprove_state( $state );
			if ( null === $authorization ) {
				return $this->error( 'unavailable', 503 );
			}
			if ( ! $authorization ) {
				return $this->error( 'denied', 403 );
			}

			return $state;
		} catch ( Throwable $error ) {
			return $this->error( 'unavailable', 503 );
		}
	}

	/**
	 * Reauthorize, validate one chunk and send only a server-constructed request.
	 *
	 * @param string $id            Reservation id.
	 * @param string $capability    App-signed capability.
	 * @param string $content_range Exact Content-Range value.
	 * @param string $body          Raw bytes supplied by the caller.
	 * @return WP_REST_Response|WP_Error Sanitized provider result or a fixed safe failure.
	 */
	public function forward( string $id, string $capability, string $content_range, string $body ): WP_REST_Response|WP_Error {
		$state = $this->authorize( $id, $capability );
		if ( is_wp_error( $state ) ) {
			return $state;
		}

		$range = $this->parse_content_range( $content_range, $body, $state['total'] );
		if ( is_wp_error( $range ) ) {
			return $range;
		}

		$headers = array(
			'Content-Type'   => $state['mime'],
			'Content-Length' => (string) strlen( $body ),
			'Content-Range'  => $content_range,
		);
		if ( 'youtube' === $state['provider'] ) {
			if ( ! class_exists( 'Free_Library_YouTube_API' ) ) {
				return $this->error( 'unavailable', 503 );
			}
			try {
				$youtube = Free_Library_YouTube_API::instance();
				$token   = $youtube->get_access_token();
			} catch ( Throwable $error ) {
				return $this->error( 'unavailable', 503 );
			}
			if ( ! is_string( $token ) || '' === $token || 1 === preg_match( '/[\r\n]/', $token ) ) {
				return $this->error( 'unavailable', 503 );
			}
			$headers['Authorization'] = 'Bearer ' . $token;
		}

		$authorization = $this->reprove_state( $state );
		if ( null === $authorization ) {
			return $this->error( 'unavailable', 503 );
		}
		if ( ! $authorization ) {
			return $this->error( 'denied', 403 );
		}

		try {
			$response = wp_safe_remote_request(
				$state['url'],
				array(
					'method'              => 'PUT',
					'redirection'         => 0,
					'sslverify'           => true,
					'timeout'             => 20,
					'limit_response_size' => self::MAX_RESPONSE_BYTES,
					'decompress'          => false,
					'cookies'             => array(),
					'body'                => $body,
					'headers'             => $headers,
				)
			);
		} catch ( Throwable $error ) {
			return $this->error( 'unavailable', 503 );
		}
		if ( is_wp_error( $response ) ) {
			return $this->error( 'unavailable', 503 );
		}

		$status = wp_remote_retrieve_response_code( $response );
		$body   = wp_remote_retrieve_body( $response );
		if ( strlen( $body ) > self::MAX_RESPONSE_BYTES ) {
			return $this->error( 'provider_invalid', 502 );
		}

		if ( 308 === $status ) {
			return $this->incomplete_response( $response, $state['total'] );
		}
		if ( 404 === $status || 410 === $status ) {
			return $this->error( 'expired', 410 );
		}
		if ( in_array( $status, array( 401, 403, 429 ), true ) || ( $status >= 500 && $status <= 599 ) ) {
			return $this->error( 'unavailable', 503 );
		}
		if ( 200 !== $status && 201 !== $status ) {
			return $this->error( 'provider_invalid', 502 );
		}

		return $this->complete_response( $state, $body, $status );
	}

	/**
	 * Accept only the canonical local upload route and a scalar signed capability.
	 *
	 * @param mixed $url Candidate final projection URL.
	 * @return bool
	 */
	public static function is_local_url( mixed $url ): bool {
		if ( ! is_string( $url ) || '' === $url || strlen( $url ) > 12288
			|| 1 !== preg_match( '/^[\x21-\x7E]+$/D', $url ) || false !== strpos( $url, '\\' )
			|| ! function_exists( 'rest_url' ) ) {
			return false;
		}

		try {
			$test = wp_parse_url( $url );
			if ( ! is_array( $test )
				|| ! isset( $test['scheme'], $test['host'], $test['path'], $test['query'] )
				|| isset( $test['user'] ) || isset( $test['pass'] ) || isset( $test['fragment'] )
			) {
				return false;
			}

			$query = self::parse_query_pairs( $test['query'] );
			if ( null === $query || ! array_key_exists( 'upload_cap', $query ) ) {
				return false;
			}
			$capability = $query['upload_cap'];
			if ( 40 > strlen( $capability ) || 2048 < strlen( $capability )
				|| 1 !== preg_match( '/^[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+$/D', $capability ) ) {
				return false;
			}

			$route = $query['rest_route'] ?? $test['path'];
			if ( 1 !== preg_match( '~(?:^|/)free-library/v1/uploads/delegated/([a-f0-9]{64})$~D', $route, $matches ) ) {
				return false;
			}
			$reservation = $matches[1];

			$expected = wp_parse_url( rest_url( 'free-library/v1/uploads/delegated/' . $reservation ) );
			if ( ! is_array( $expected )
				|| ! isset( $expected['scheme'], $expected['host'], $expected['path'] )
				|| strtolower( $expected['scheme'] ) !== strtolower( $test['scheme'] )
				|| strtolower( $expected['host'] ) !== strtolower( $test['host'] )
				|| ( $expected['port'] ?? null ) !== ( $test['port'] ?? null )
				|| $expected['path'] !== $test['path'] ) {
				return false;
			}

			unset( $query['upload_cap'] );
			$expected_query = array();
			if ( isset( $expected['query'] ) ) {
				$expected_query = self::parse_query_pairs( $expected['query'] );
				if ( null === $expected_query ) {
					return false;
				}
			}
			ksort( $query, SORT_STRING );
			ksort( $expected_query, SORT_STRING );
			return $query === $expected_query;
		} catch ( Throwable $error ) {
			return false;
		}
	}

	/**
	 * Capture and verify the active OAuth callback's delegated reference.
	 *
	 * @return array{actor:int,reference:array{id:string,exp:int,binding:string}}|null
	 */
	private function capture_current_authority(): ?array {
		if ( ! class_exists( 'Free_Library_OAuth_Context' ) ) {
			return null;
		}
		$current = Free_Library_OAuth_Context::current();
		if ( ! is_object( $current ) ) {
			return null;
		}
		$actor = $current->actorId();
		if ( $actor < 1 ) {
			return null;
		}
		$reference = Free_Library_OAuth_Context::capture( self::REQUIRED_SCOPES );
		if ( ! $this->valid_reference( $reference ) || ! Free_Library_OAuth_Context::verify( $reference, $actor, self::REQUIRED_SCOPES ) ) {
			return null;
		}
		return array(
			'actor'     => $actor,
			'reference' => $reference,
		);
	}

	/**
	 * Reprove one immutable state against the current delegation and native policy.
	 *
	 * @param array<string, mixed> $state Authenticated reservation state.
	 * @return bool|null True when current, false on denial, null when authority is unavailable.
	 */
	private function reprove_state( array $state ): ?bool {
		if ( $state['exp'] <= time() ) {
			return false;
		}
		$current_user = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
		if ( $current_user > 0 && $current_user !== $state['actor'] ) {
			return false;
		}
		if ( ! class_exists( 'Free_Library_OAuth_Context' ) ) {
			return null;
		}
		if ( ! Free_Library_OAuth_Context::verify( $state['ref'], $state['actor'], self::REQUIRED_SCOPES ) ) {
			return false;
		}
		return $this->check_authority( $state );
	}

	/**
	 * Ask the parent-owned authority boundary for the exact state decision.
	 *
	 * @param array<string, mixed> $state Authenticated reservation state.
	 * @return bool|null True when allowed, false on denial, null when unavailable.
	 */
	private function check_authority( array $state ): ?bool {
		if ( ! class_exists( 'Free_Library_Delegated_Upload_Authority' ) ) {
			return null;
		}
		try {
			$result = Free_Library_Delegated_Upload_Authority::check( $state );
			if ( is_wp_error( $result ) ) {
				$error_data = $result->get_error_data();
				$status     = is_array( $error_data ) ? ( $error_data['status'] ?? null ) : null;
				if ( ! is_int( $status ) ) {
					return null;
				}
				return in_array( $status, array( 401, 403, 404, 409, 410, 428 ), true ) ? false : null;
			}
		} catch ( Throwable $error ) {
			return null;
		}
		return $result;
	}

	/**
	 * Load, authenticate and validate one stored encrypted state value.
	 *
	 * @param string      $id                 Reservation id.
	 * @param string|null $expected_blob_hash Expected exact encrypted-envelope hash.
	 * @return array{state:array<string, mixed>,blob:string}|WP_Error
	 */
	private function load_state( string $id, ?string $expected_blob_hash = null ): array|WP_Error {
		if ( ! function_exists( 'get_transient' ) ) {
			return $this->error( 'unavailable', 503 );
		}
		$blob = get_transient( $this->transient_key( $id ) );
		if ( false === $blob ) {
			return $this->error( 'expired', 410 );
		}
		if ( ! is_string( $blob ) || '' === $blob || strlen( $blob ) > self::MAX_ENVELOPE_BYTES ) {
			return $this->error( 'unavailable', 503 );
		}
		if ( null !== $expected_blob_hash && ! hash_equals( hash( 'sha256', $blob ), $expected_blob_hash ) ) {
			return $this->error( 'denied', 403 );
		}
		$state = $this->decrypt_state( $blob, $id );
		if ( null === $state || ! $this->valid_state( $state, $id ) ) {
			return $this->error( 'unavailable', 503 );
		}
		if ( $state['exp'] <= time() ) {
			return $this->error( 'expired', 410 );
		}
		return array(
			'state' => $state,
			'blob'  => $blob,
		);
	}

	/**
	 * Persist encrypted state and prove exact byte readback.
	 *
	 * @param string               $id         Reservation id.
	 * @param array<string, mixed> $state      State to persist.
	 * @param bool                 $must_absent Whether a new id must not overwrite existing state.
	 * @return string|WP_Error Exact stored envelope or a fixed safe failure.
	 */
	private function persist_state( string $id, array $state, bool $must_absent ): string|WP_Error {
		if ( ! function_exists( 'set_transient' ) || ! function_exists( 'get_transient' ) ) {
			return $this->error( 'unavailable', 503 );
		}
		$expires_in = $state['exp'] - time();
		if ( $expires_in < 1 ) {
			return $this->error( 'expired', 410 );
		}
		if ( $must_absent && false !== get_transient( $this->transient_key( $id ) ) ) {
			return $this->error( 'unavailable', 503 );
		}
		$blob = $this->encrypt_state( $state, $id );
		if ( null === $blob || strlen( $blob ) > self::MAX_ENVELOPE_BYTES ) {
			return $this->error( 'unavailable', 503 );
		}
		try {
			$written = set_transient( $this->transient_key( $id ), $blob, $expires_in );
			$stored  = get_transient( $this->transient_key( $id ) );
		} catch ( Throwable $error ) {
			return $this->error( 'unavailable', 503 );
		}
		if ( false === $written || ! is_string( $stored ) || $stored !== $blob ) {
			return $this->error( 'unavailable', 503 );
		}
		return $stored;
	}

	/**
	 * Encrypt state with AES-256-GCM and bind its exact reservation id as AAD.
	 *
	 * @param array<string, mixed> $state Authenticated state.
	 * @param string               $id    Reservation id used as AAD.
	 * @return string|null Base64 envelope or null on any encoding/crypto failure.
	 */
	private function encrypt_state( array $state, string $id ): ?string {
		if ( ! function_exists( 'openssl_encrypt' ) ) {
			return null;
		}
		$json = wp_json_encode( $state, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR, 32 );
		if ( ! is_string( $json ) ) {
			return null;
		}
		$nonce = random_bytes( 12 );
		$tag   = '';
		$plain = openssl_encrypt( $json, 'aes-256-gcm', $this->encryption_key(), OPENSSL_RAW_DATA, $nonce, $tag, $id, 16 );
		if ( ! is_string( $plain ) || 16 !== strlen( $tag ) ) {
			return null;
		}
		return base64_encode( $nonce . $tag . $plain ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Encode the authenticated AES-GCM envelope for transient transport.
	}

	/**
	 * Decrypt and parse state, using the requested id as authenticated AAD.
	 *
	 * @param string $blob Stored encrypted envelope.
	 * @param string $id   Reservation id used as AAD.
	 * @return array<string, mixed>|null
	 */
	private function decrypt_state( string $blob, string $id ): ?array {
		if ( ! function_exists( 'openssl_decrypt' ) || strlen( $blob ) > self::MAX_ENVELOPE_BYTES ) {
			return null;
		}
		$binary = base64_decode( $blob, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decode the documented AES-GCM envelope stored in the transient.
		if ( ! is_string( $binary ) || strlen( $binary ) < 28 ) {
			return null;
		}
		$nonce      = substr( $binary, 0, 12 );
		$tag        = substr( $binary, 12, 16 );
		$ciphertext = substr( $binary, 28 );
		$json       = openssl_decrypt( $ciphertext, 'aes-256-gcm', $this->encryption_key(), OPENSSL_RAW_DATA, $nonce, $tag, $id );
		if ( ! is_string( $json ) ) {
			return null;
		}
		$state = json_decode( $json, true, 32, JSON_THROW_ON_ERROR );
		return is_array( $state ) ? $state : null;
	}

	/**
	 * Sign a compact capability bound to the exact encrypted state bytes.
	 *
	 * @param string $id     Reservation id.
	 * @param int    $actor  Signed principal.
	 * @param int    $expiry Capability expiry.
	 * @param string $blob   Exact persisted encrypted envelope.
	 * @return string|null
	 */
	private function make_capability( string $id, int $actor, int $expiry, string $blob ): ?string {
		$json = wp_json_encode(
			array(
				'v'   => 1,
				's'   => $id,
				'u'   => $actor,
				'exp' => $expiry,
				'b'   => hash( 'sha256', $blob ),
			),
			JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
		);
		if ( ! is_string( $json ) ) {
			return null;
		}
		$payload   = $this->base64url_encode( $json );
		$signature = hash_hmac( 'sha256', $payload, $this->capability_key(), true );
		$token     = $payload . '.' . $this->base64url_encode( $signature );
		return strlen( $token ) <= 2048 ? $token : null;
	}

	/**
	 * Authenticate capability signature and exact claim shape before state reads.
	 *
	 * @param string $id         Reservation id.
	 * @param string $capability App-signed capability.
	 * @return array{v:int,s:string,u:int,exp:int,b:string}|null
	 */
	private function verify_capability( string $id, string $capability ): ?array {
		if ( strlen( $capability ) < 40 || strlen( $capability ) > 2048 ) {
			return null;
		}
		$parts = explode( '.', $capability );
		if ( 2 !== count( $parts ) || 1 !== preg_match( '/^[A-Za-z0-9_-]+$/D', $parts[0] ) || 1 !== preg_match( '/^[A-Za-z0-9_-]+$/D', $parts[1] ) ) {
			return null;
		}
		$signature = $this->base64url_decode( $parts[1] );
		if ( null === $signature || 32 !== strlen( $signature )
			|| ! hash_equals( hash_hmac( 'sha256', $parts[0], $this->capability_key(), true ), $signature ) ) {
			return null;
		}
		$json = $this->base64url_decode( $parts[0] );
		if ( null === $json ) {
			return null;
		}
		$claims = json_decode( $json, true, 8, JSON_THROW_ON_ERROR );
		if ( ! is_array( $claims ) ) {
			return null;
		}
		$keys = array_keys( $claims );
		sort( $keys );
		if ( array( 'b', 'exp', 's', 'u', 'v' ) !== $keys
			|| 1 !== ( $claims['v'] ?? null )
			|| ! is_string( $claims['s'] ?? null ) || $claims['s'] !== $id
			|| ! is_int( $claims['u'] ?? null ) || $claims['u'] < 1
			|| ! is_int( $claims['exp'] ?? null ) || $claims['exp'] < 1 || $claims['exp'] <= time()
			|| ! is_string( $claims['b'] ?? null ) || 1 !== preg_match( '/^[a-f0-9]{64}$/D', $claims['b'] ) ) {
			return null;
		}
		return $claims;
	}

	/**
	 * Validate authenticated stored state before returning it to internal callers.
	 *
	 * @param array<string, mixed> $state Candidate decrypted state.
	 * @param string               $id    Reservation id authenticated by AAD.
	 * @return bool
	 */
	private function valid_state( array $state, string $id ): bool {
		$keys = array_keys( $state );
		sort( $keys );
		if ( array( 'actor', 'exp', 'id', 'identity', 'mime', 'provider', 'ref', 'target', 'total', 'url', 'v' ) !== $keys
			|| 1 !== ( $state['v'] ?? null ) || ( $state['id'] ?? null ) !== $id
			|| ! is_int( $state['actor'] ?? null ) || $state['actor'] < 1
			|| ! is_int( $state['exp'] ?? null ) || $state['exp'] < 1
			|| ! $this->valid_reference( $state['ref'] ?? null )
			|| $state['exp'] > $state['ref']['exp']
			|| ! is_string( $state['provider'] ?? null ) || ! $this->valid_provider( $state['provider'] )
			|| ! is_int( $state['total'] ?? null ) || $state['total'] < 1
			|| ! is_string( $state['mime'] ?? null ) || ! $this->valid_mime( $state['mime'] )
			|| ! is_array( $state['target'] ?? null ) || null === $this->target_json( $state['target'] )
			|| ! is_string( $state['url'] ?? null ) ) {
			return false;
		}
		if ( null === $state['identity'] ) {
			return '' === $state['url'];
		}
		return is_array( $state['identity'] ) && $this->valid_identity( $state['identity'], $state['provider'] )
			&& $this->valid_provider_url( $state['url'], $state['provider'] );
	}

	/**
	 * Validate caller-supplied byte range against the reservation and body.
	 *
	 * @param string $content_range Raw Content-Range input.
	 * @param string $body          Chunk bytes.
	 * @param int    $total         Exact reserved object size.
	 * @return array{query:bool,start:int,length:int}|WP_Error
	 */
	private function parse_content_range( string $content_range, string $body, int $total ): array|WP_Error {
		if ( 1 === preg_match( '/^bytes \*\/(\d+)$/D', $content_range, $match ) ) {
			$query_total = $this->decimal_to_int( $match[1] );
			if ( null === $query_total || $query_total !== $total || '' !== $body ) {
				return $this->error( 'invalid', 400 );
			}
			return array(
				'query'  => true,
				'start'  => 0,
				'length' => 0,
			);
		}
		if ( strlen( $body ) > self::MAX_CHUNK_BYTES ) {
			return $this->error( 'too_large', 413 );
		}
		if ( 1 !== preg_match( '/^bytes (\d+)-(\d+)\/(\d+)$/D', $content_range, $match ) ) {
			return $this->error( 'invalid', 400 );
		}
		$start       = $this->decimal_to_int( $match[1] );
		$end         = $this->decimal_to_int( $match[2] );
		$range_total = $this->decimal_to_int( $match[3] );
		if ( null === $start || null === $end || null === $range_total || $range_total !== $total
			|| $end < $start || $end >= $total ) {
			return $this->error( 'invalid', 400 );
		}
		$length = $end - $start + 1;
		if ( 1 > $length || strlen( $body ) !== $length ) {
			return $this->error( 'invalid', 400 );
		}
		if ( 0 !== $start % self::CHUNK_UNIT || ( $end + 1 < $total && 0 !== $length % self::CHUNK_UNIT ) ) {
			return $this->error( 'invalid', 400 );
		}
		return array(
			'query'  => false,
			'start'  => $start,
			'length' => $length,
		);
	}

	/**
	 * Convert bounded decimal text without accepting integer overflow.
	 *
	 * @param string $value Decimal digits.
	 * @return int|null
	 */
	private function decimal_to_int( string $value ): ?int {
		$value = ltrim( $value, '0' );
		if ( '' === $value ) {
			return 0;
		}
		$maximum = (string) PHP_INT_MAX;
		if ( strlen( $value ) > strlen( $maximum ) || ( strlen( $value ) === strlen( $maximum ) && strcmp( $value, $maximum ) > 0 ) ) {
			return null;
		}
		return (int) $value;
	}

	/**
	 * Convert provider 308 state into a bounded local response.
	 *
	 * @param mixed $response Provider HTTP response.
	 * @param int   $total    Exact reserved total.
	 * @return WP_REST_Response|WP_Error
	 */
	private function incomplete_response( mixed $response, int $total ): WP_REST_Response|WP_Error {
		$received = 0;
		$range    = wp_remote_retrieve_header( $response, 'range' );
		if ( '' !== $range ) {
			if ( ! is_string( $range ) || 1 !== preg_match( '/^bytes=0-(\d+)$/D', $range, $match ) ) {
				return $this->error( 'provider_invalid', 502 );
			}
			$last = $this->decimal_to_int( $match[1] );
			if ( null === $last || $last >= $total ) {
				return $this->error( 'provider_invalid', 502 );
			}
			$received = $last + 1;
		}

		$result      = new WP_REST_Response(
			array(
				'complete'       => false,
				'received_bytes' => $received,
			),
			308
		);
		$retry_after = wp_remote_retrieve_header( $response, 'retry-after' );
		if ( is_string( $retry_after ) && 1 === preg_match( '/^\d{1,4}$/D', $retry_after ) && (int) $retry_after <= 3600 ) {
			$result->header( 'Retry-After', (string) (int) $retry_after );
		}
		return $result;
	}

	/**
	 * Parse only the public completion identity from bounded provider JSON.
	 *
	 * @param array<string, mixed> $state    Authenticated state.
	 * @param string               $body     Bounded provider response body.
	 * @param int                  $status   Provider status code.
	 * @return WP_REST_Response|WP_Error
	 */
	private function complete_response( array $state, string $body, int $status ): WP_REST_Response|WP_Error {
		$object = null;
		if ( '' !== $body ) {
			try {
				$object = json_decode( $body, false, 32, JSON_THROW_ON_ERROR );
			} catch ( Throwable $error ) {
				return $this->error( 'provider_invalid', 502 );
			}
			if ( ! is_object( $object ) ) {
				return $this->error( 'provider_invalid', 502 );
			}
		}

		if ( 'drive' === $state['provider'] ) {
			$id = $state['identity']['provider_id'];
			if ( is_object( $object ) && property_exists( $object, 'id' )
				&& ( ! is_string( $object->id ) || $object->id !== $id ) ) {
				return $this->error( 'provider_invalid', 502 );
			}
		} else {
			if ( ! is_object( $object ) || ! isset( $object->id ) || ! is_string( $object->id )
				|| 1 !== preg_match( '/^[A-Za-z0-9_-]{11}$/D', $object->id ) ) {
				return $this->error( 'provider_invalid', 502 );
			}
			$id = $object->id;
		}

		return new WP_REST_Response(
			array(
				'complete' => true,
				'id'       => $id,
			),
			$status
		);
	}

	/**
	 * Validate the exact provider URL accepted from a resumable-session response.
	 *
	 * @param string $url      Candidate provider URL.
	 * @param string $provider Provider discriminator.
	 * @return bool
	 */
	private function valid_provider_url( string $url, string $provider ): bool {
		if ( strlen( $url ) < 1 || strlen( $url ) > self::MAX_PROVIDER_URL_BYTES
			|| 1 !== preg_match( '/^[\x21-\x7E]+$/D', $url ) || false !== strpos( $url, '\\' )
			|| 1 === preg_match( '/%(?![A-Fa-f0-9]{2})/', $url ) || ! $this->valid_provider( $provider ) ) {
			return false;
		}
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || 'https' !== strtolower( $parts['scheme'] ?? '' )
			|| 'www.googleapis.com' !== strtolower( $parts['host'] ?? '' )
			|| ( isset( $parts['port'] ) && 443 !== $parts['port'] )
			|| array_key_exists( 'user', $parts ) || array_key_exists( 'pass', $parts ) || array_key_exists( 'fragment', $parts ) ) {
			return false;
		}
		$path = $parts['path'] ?? '';
		if ( 'drive' === $provider ) {
			$valid_path = 1 === preg_match( '~^/upload/drive/v3/files(?:/[A-Za-z0-9_-]+)?$~D', $path );
		} else {
			$valid_path = '/upload/youtube/v3/videos' === $path;
		}
		if ( ! $valid_path || ! isset( $parts['query'] ) ) {
			return false;
		}
		$query = self::parse_query_pairs( $parts['query'] );
		return null !== $query && isset( $query['upload_id'] ) && '' !== $query['upload_id'];
	}

	/**
	 * Parse scalar query pairs, rejecting duplicates and malformed percent escapes.
	 *
	 * @param string $query Raw URL query.
	 * @return array<string, string>|null
	 */
	private static function parse_query_pairs( string $query ): ?array {
		if ( '' === $query || 1 === preg_match( '/%(?![A-Fa-f0-9]{2})/', $query ) ) {
			return null;
		}
		$result = array();
		foreach ( explode( '&', $query ) as $pair ) {
			if ( '' === $pair ) {
				return null;
			}
			$pieces = explode( '=', $pair, 2 );
			$key    = rawurldecode( $pieces[0] );
			$value  = rawurldecode( $pieces[1] ?? '' );
			if ( '' === $key || array_key_exists( $key, $result ) ) {
				return null;
			}
			$result[ $key ] = $value;
		}
		return $result;
	}

	/**
	 * Validate the provider-specific native identity's exact shape and scalar fields.
	 *
	 * @param array<string, mixed> $identity Candidate identity.
	 * @param string               $provider Provider discriminator.
	 * @return bool
	 */
	private function valid_identity( array $identity, string $provider ): bool {
		$keys = array_keys( $identity );
		sort( $keys );
		if ( array( 'provider_id', 'stage_id' ) !== $keys
			|| ! is_int( $identity['stage_id'] ) || $identity['stage_id'] < 0
			|| ! is_string( $identity['provider_id'] ) || strlen( $identity['provider_id'] ) > 2048
			|| ( '' !== $identity['provider_id'] && 1 !== preg_match( '/^[\x21-\x7E]+$/D', $identity['provider_id'] ) ) ) {
			return false;
		}

		if ( 'drive' === $provider ) {
			return $identity['stage_id'] > 0 && '' !== $identity['provider_id'];
		}

		return 'youtube' === $provider && '' === $identity['provider_id'];
	}

	/**
	 * Validate compact delegation-reference fields returned by the app context.
	 *
	 * @param mixed $reference Candidate compact reference.
	 * @return bool
	 */
	private function valid_reference( mixed $reference ): bool {
		if ( ! is_array( $reference ) ) {
			return false;
		}
		$keys = array_keys( $reference );
		sort( $keys );
		return array( 'binding', 'exp', 'id' ) === $keys
			&& is_string( $reference['id'] ) && '' !== $reference['id']
			&& strlen( $reference['id'] ) <= 2048
			&& 1 === preg_match( '/^[\x20-\x7E]+$/D', $reference['id'] )
			&& is_int( $reference['exp'] ) && $reference['exp'] > 0
			&& is_string( $reference['binding'] )
			&& 1 === preg_match( '/^[a-f0-9]{64}$/D', $reference['binding'] );
	}

	/**
	 * Compare two exact references without exposing the binding to callers.
	 *
	 * @param array{id:string,exp:int,binding:string} $left  First reference.
	 * @param array{id:string,exp:int,binding:string} $right Second reference.
	 * @return bool
	 */
	private function same_reference( array $left, array $right ): bool {
		return $left['id'] === $right['id'] && $left['exp'] === $right['exp']
			&& hash_equals( $left['binding'], $right['binding'] );
	}

	/**
	 * Validate a conservative unparameterized ASCII MIME type.
	 *
	 * @param string $mime Candidate MIME value.
	 * @return bool
	 */
	private function valid_mime( string $mime ): bool {
		return strlen( $mime ) <= 255
			&& 1 === preg_match( '~^[A-Za-z0-9!#$&^_.+-]+/[A-Za-z0-9!#$&^_.+-]+$~D', $mime );
	}

	/**
	 * Validate and bound a finite JSON array before state encryption.
	 *
	 * @param array<string, mixed> $target Candidate target.
	 * @return string|null Encoded target or null when malformed/oversized.
	 */
	private function target_json( array $target ): ?string {
		$nodes = 0;
		if ( ! $this->finite_json_value( $target, 0, $nodes ) ) {
			return null;
		}
		try {
			$json = wp_json_encode( $target, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR, 32 );
		} catch ( Throwable $error ) {
			return null;
		}
		return is_string( $json ) && strlen( $json ) <= 4096 ? $json : null;
	}

	/**
	 * Bound recursive JSON values and reject objects/resources/non-finite floats.
	 *
	 * @param mixed $value Candidate value.
	 * @param int   $depth Current recursion depth.
	 * @param int   $nodes Visited value count.
	 * @return bool
	 */
	private function finite_json_value( mixed $value, int $depth, int &$nodes ): bool {
		++$nodes;
		if ( $nodes > 8192 || $depth > 32 ) {
			return false;
		}
		if ( is_array( $value ) ) {
			foreach ( $value as $child ) {
				if ( ! $this->finite_json_value( $child, $depth + 1, $nodes ) ) {
					return false;
				}
			}
			return true;
		}
		if ( is_float( $value ) ) {
			return is_finite( $value );
		}
		return is_null( $value ) || is_bool( $value ) || is_int( $value ) || is_string( $value );
	}

	/**
	 * Check the provider discriminator allowlist.
	 *
	 * @param string $provider Provider discriminator.
	 * @return bool
	 */
	private function valid_provider( string $provider ): bool {
		return in_array( $provider, array( 'drive', 'youtube' ), true );
	}

	/**
	 * Validate a lowercase 64-character reservation id.
	 *
	 * @param string $id Candidate reservation id.
	 * @return bool
	 */
	private function valid_id( string $id ): bool {
		return 1 === preg_match( '/^[a-f0-9]{64}$/D', $id );
	}

	/**
	 * Return the exact transient key used for one reservation id.
	 *
	 * @param string $id Reservation id.
	 * @return string
	 */
	private function transient_key( string $id ): string {
		return 'free_library_du_' . $id;
	}

	/** Derive the AES key with a domain-separated site secret. */
	private function encryption_key(): string {
		return hash_hmac( 'sha256', 'free-library-delegated-upload', wp_salt( 'secure_auth' ), true );
	}

	/** Derive a distinct HMAC key for app-issued capabilities. */
	private function capability_key(): string {
		return hash_hmac( 'sha256', 'free-library-delegated-upload|capability', wp_salt( 'secure_auth' ), true );
	}

	/**
	 * Encode unpadded base64url for the encrypted envelope and app capability.
	 *
	 * @param string $value Raw bytes to encode.
	 * @return string
	 */
	private function base64url_encode( string $value ): string {
		return rtrim( strtr( base64_encode( $value ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Encode opaque encrypted bytes and signed capability payloads.
	}

	/**
	 * Decode strict unpadded base64url from an app capability.
	 *
	 * @param string $value Encoded bytes.
	 * @return string|null
	 */
	private function base64url_decode( string $value ): ?string {
		$padding = strlen( $value ) % 4;
		if ( 1 === $padding ) {
			return null;
		}
		if ( $padding > 0 ) {
			$value .= str_repeat( '=', 4 - $padding );
		}
		$decoded = base64_decode( strtr( $value, '-_', '+/' ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decode an opaque signed capability segment.
		return is_string( $decoded ) ? $decoded : null;
	}

	/**
	 * Return one fixed, non-sensitive WordPress error.
	 *
	 * @param string $kind   Fixed failure classification.
	 * @param int    $status HTTP status for the local response.
	 * @return WP_Error
	 */
	private function error( string $kind, int $status ): WP_Error {
		$codes      = array(
			'invalid'          => array( 'free_library_delegated_upload_invalid', 'The delegated upload request is invalid.' ),
			'too_large'        => array( 'free_library_delegated_upload_too_large', 'The delegated upload exceeds an allowed size.' ),
			'denied'           => array( 'free_library_delegated_upload_denied', 'The delegated upload is not authorized.' ),
			'expired'          => array( 'free_library_delegated_upload_expired', 'The delegated upload has expired.' ),
			'conflict'         => array( 'free_library_delegated_upload_conflict', 'The delegated upload reservation is already finalized.' ),
			'provider_invalid' => array( 'free_library_delegated_upload_provider_invalid', 'The provider upload response was invalid.' ),
			'unavailable'      => array( 'free_library_delegated_upload_unavailable', 'The delegated upload is unavailable.' ),
		);
		$definition = $codes[ $kind ] ?? $codes['unavailable'];
		return new WP_Error( $definition[0], $definition[1], array( 'status' => $status ) );
	}
}

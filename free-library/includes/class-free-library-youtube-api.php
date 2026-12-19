<?php
/**
 * YouTube upload, caption and quota integration.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

if ( ! class_exists( 'Free_Library_Google_Authorization' ) ) {
	require_once __DIR__ . '/class-free-library-google-authorization.php';
}

require_once __DIR__ . '/class-free-library-google-oauth-credentials.php';

/**
 * Coordinate YouTube authorization, uploads and captions.
 */
class Free_Library_YouTube_API extends Free_Library_Google_Authorization {

	const CAPTION_QUOTA_OPTION               = 'free_library_youtube_caption_quota';
	const CAPTION_QUOTA_TRANSIENT            = 'free_library_youtube_caption_quota';
	const CAPTION_QUOTA_CUSHION_SECONDS      = 300;
	const CAPTION_RATE_DEFAULT_DELAY_SECONDS = 60;
	const CAPTION_RETRY_AFTER_MAX_SECONDS    = 1209600;

	/**
	 * Lazy API singleton.
	 *
	 * @var self|null
	 */
	private static $_instance = null;

	/**
	 * Return the lazy API singleton.
	 *
	 * @return self
	 */
	public static function instance() {
		if ( is_null( self::$_instance ) ) {
			self::$_instance = new self();
		}
		return self::$_instance;
	}

	/**
	 * Keep SDK initialization and refresh lazy.
	 */
	private function __construct() {
		// Client creation and token refresh are deliberately lazy. Constructing
		// the singleton must never perform remote I/O during page bootstrap.
	}

	/**
	 * Return the OAuth service selector for YouTube.
	 *
	 * @return string 'youtube'.
	 */
	protected function authorization_service(): string {
		return 'youtube';
	}

	/**
	 * Return the YouTube SDK scopes.
	 *
	 * @return array<int,string> YouTube upload and force-SSL scopes.
	 */
	protected function authorization_scopes() {
		return array(
			Google_Service_YouTube::YOUTUBE_UPLOAD,
			Google_Service_YouTube::YOUTUBE_FORCE_SSL,
		);
	}

	/**
	 * Return YouTube-specific OAuth option and message labels.
	 *
	 * @return array<string,string> YouTube labels.
	 */
	protected function authorization_messages(): array {
		return array(
			'refresh_option'         => 'free_library_youtube_refresh_token',
			'library_unavailable'    => 'Google API client library is unavailable.',
			'credentials_missing'    => 'YouTube OAuth credentials are missing.',
			'different_client'       => 'YouTube authorization belongs to a different OAuth client. Please reconnect YouTube.',
			'expired'                => 'YouTube authorization expired. Please reconnect YouTube.',
			'unavailable'            => 'YouTube authorization is not available. Please reconnect YouTube in Free Library settings.',
			'client_unavailable'     => 'YouTube client is not available.',
			'client_required'        => 'YouTube authorization is temporarily unavailable. Please retry shortly.',
			'refresh_not_authorized' => 'YouTube is not authorized.',
			'refresh_in_progress'    => 'YouTube authorization is being refreshed. Please retry shortly.',
			'state_changed'          => __( 'YouTube authorization changed during refresh. Please retry.', 'free-library' ),
			'token_error_fallback'   => 'Unknown YouTube token refresh error.',
		);
	}

	/**
	 * Read the YouTube refresh token with its literal option owner.
	 *
	 * @return mixed Stored option value.
	 */
	protected function get_stored_refresh_token() {
		return get_option( 'free_library_youtube_refresh_token' );
	}

	/**
	 * Persist the YouTube refresh token with its literal option owner.
	 *
	 * @param string $token Refresh token.
	 * @return void
	 */
	protected function update_stored_refresh_token( string $token ): void {
		update_option( 'free_library_youtube_refresh_token', $token, false );
	}


	/**
	 * Next YouTube daily quota reset: actual midnight America/Los_Angeles.
	 * Pure and DST-correct via the IANA timezone database. The retry cushion
	 * is applied to retry_at by the classifier, never folded into reset_at,
	 * so reset_at always reports the true Pacific midnight.
	 *
	 * @param mixed $now Unix timestamp (UTC). Defaults to time().
	 * @return int Unix timestamp (UTC) of the actual Pacific midnight.
	 */
	public static function next_youtube_daily_reset_at( $now = null ) {
		$now = is_int( $now ) ? $now : (int) ( is_numeric( $now ) ? $now : time() );
		try {
			$zone  = new DateTimeZone( 'America/Los_Angeles' );
			$local = ( new DateTimeImmutable( '@' . $now ) )->setTimezone( $zone );
			$reset = $local->setTime( 0, 0, 0 )->modify( '+1 day' );
			return (int) $reset->getTimestamp();
		} catch ( Exception $e ) {
			return (int) $now + 86400;
		}
	}

	/**
	 * Parse a Retry-After header value (delay seconds or HTTP date).
	 * Returns null when absent or malformed. Pure.
	 *
	 * @param mixed $value Header value.
	 * @param mixed $now Unix timestamp (UTC).
	 * @return int|null Bounded delay in seconds.
	 */
	public static function parse_retry_after_value( $value, $now = null ) {
		if ( null === $value ) {
			return null;
		}
		$now = is_int( $now ) ? $now : (int) ( is_numeric( $now ) ? $now : time() );
		if ( is_int( $value ) || ( is_string( $value ) && preg_match( '/^\s*\d+\s*$/', $value ) ) ) {
			$seconds = (int) $value;
			if ( $seconds < 1 || $seconds > 1209600 ) {
				return null;
			}
			return $seconds;
		}
		if ( ! is_string( $value ) || '' === trim( $value ) ) {
			return null;
		}
		$timestamp = strtotime( trim( $value ) );
		if ( false === $timestamp ) {
			return null;
		}
		$delta = (int) $timestamp - (int) $now;
		if ( $delta < 1 || $delta > 1209600 ) {
			return null;
		}
		return $delta;
	}

	/**
	 * Pure classifier mapping HTTP status + exact provider reason to a
	 * bounded structured contract. Never includes raw JSON/HTML.
	 *
	 * @param int   $http_status HTTP status code (0 when unknown).
	 * @param mixed $reason Exact provider reason (e.g. quotaExceeded).
	 * @param mixed $retry_after_seconds Real provider Retry-After delay, if exposed.
	 * @param mixed $now Unix timestamp (UTC).
	 * @return array{code:string,message:string,data:array{provider:string,reason:string,http_status:int,quota_kind?:string,retryable:bool,retry_at?:int,retry_at_source?:string,reset_at?:int}}
	 */
	public static function classify_youtube_provider_failure( $http_status, $reason, $retry_after_seconds = null, $now = null ) {
		$status      = (int) $http_status;
		$now         = is_int( $now ) ? $now : (int) ( is_numeric( $now ) ? $now : time() );
		$safe_reason = 'unknown';
		if ( is_string( $reason ) && '' !== trim( $reason ) && strlen( $reason ) <= 64 && preg_match( '/^[A-Za-z]+$/', trim( $reason ) ) ) {
			$safe_reason = trim( $reason );
		}
		$retry_after = null;
		if ( null !== $retry_after_seconds && is_numeric( $retry_after_seconds ) ) {
			// A real provider Retry-After is honored in full. Only
			// implausibly excessive values (beyond 14 days) are rejected so
			// we never retry before the provider allows.
			$candidate = (int) $retry_after_seconds;
			if ( $candidate >= 1 && $candidate <= self::CAPTION_RETRY_AFTER_MAX_SECONDS ) {
				$retry_after = $candidate;
			}
		}
		$base = array(
			'provider'    => 'youtube',
			'reason'      => $safe_reason,
			'http_status' => $status,
		);

		// Daily quota exhaustion is HTTP 403 with an exact daily reason. The
		// shared allowance covers all YouTube API operations; captions are
		// just one of them. reset_at reports the true Pacific midnight while
		// retry_at adds the cushion on top.
		if ( 403 === $status && ( 'quotaExceeded' === $safe_reason || 'dailyLimitExceeded' === $safe_reason ) ) {
			$reset_at = self::next_youtube_daily_reset_at( $now );
			if ( null !== $retry_after ) {
				$retry_at = $now + $retry_after;
				$source   = 'provider';
			} else {
				$retry_at = $reset_at + self::CAPTION_QUOTA_CUSHION_SECONDS;
				$source   = 'daily_reset_policy';
			}
			return array(
				'code'    => 'youtube_quota_exceeded',
				'message' => 'The daily YouTube API quota is exhausted. Caption sync will resume after the daily reset.',
				'data'    => $base + array(
					'quota_kind'      => 'daily',
					'retryable'       => true,
					'retry_at'        => (int) $retry_at,
					'reset_at'        => (int) $reset_at,
					'retry_at_source' => $source,
				),
			);
		}

		if ( 'rateLimitExceeded' === $safe_reason || 'userRateLimitExceeded' === $safe_reason || 429 === $status ) {
			if ( null !== $retry_after ) {
				$delay  = $retry_after;
				$source = 'provider';
			} else {
				$delay  = self::CAPTION_RATE_DEFAULT_DELAY_SECONDS;
				$source = 'backoff';
			}
			return array(
				'code'    => 'youtube_rate_limited',
				'message' => 'YouTube is rate-limiting caption requests. Please retry shortly.',
				'data'    => $base + array(
					'quota_kind'      => 'rate',
					'retryable'       => true,
					'retry_at'        => (int) $now + (int) $delay,
					'retry_at_source' => $source,
				),
			);
		}

		$auth_reasons = array( 'autherror', 'forbidden', 'insufficientpermissions', 'accessnotconfigured', 'accountdeleted', 'accountdisabled', 'unauthorized', 'loginrequired' );
		if ( 401 === $status || ( 403 === $status && in_array( strtolower( $safe_reason ), $auth_reasons, true ) ) ) {
			return array(
				'code'    => 'not_authorized',
				'message' => 'YouTube is not authorized.',
				'data'    => $base + array( 'retryable' => false ),
			);
		}

		if ( 404 === $status ) {
			return array(
				'code'    => 'not_found',
				'message' => 'The requested YouTube caption was not found.',
				'data'    => $base + array( 'retryable' => false ),
			);
		}

		if ( 409 === $status ) {
			return array(
				'code'    => 'conflict',
				'message' => 'The YouTube caption request conflicted with an existing track.',
				'data'    => $base + array( 'retryable' => false ),
			);
		}

		if ( $status >= 500 && $status <= 599 ) {
			if ( null !== $retry_after ) {
				$delay  = $retry_after;
				$source = 'provider';
			} else {
				$delay  = self::CAPTION_RATE_DEFAULT_DELAY_SECONDS;
				$source = 'backoff';
			}
			return array(
				'code'    => 'youtube_transient',
				'message' => 'YouTube is temporarily unavailable. Please retry shortly.',
				'data'    => $base + array(
					'retryable'       => true,
					'retry_at'        => (int) $now + (int) $delay,
					'retry_at_source' => $source,
				),
			);
		}

		return array(
			'code'    => 'youtube_unknown',
			'message' => 'The YouTube caption request failed.',
			'data'    => $base + array( 'retryable' => false ),
		);
	}

	/**
	 * Extract HTTP status + exact reason from a provider exception.
	 * Prefers getErrors(), falls back to decoding a JSON body carried in
	 * the exception message. Never throws. Pure aside from reading $e.
	 *
	 * @param mixed $e Raw optional provider exception.
	 * @return array{0:int,1:string}
	 */
	public static function extract_youtube_provider_failure( $e ) {
		$status = 0;
		if ( is_object( $e ) && method_exists( $e, 'getCode' ) ) {
			$status = (int) $e->getCode();
		}
		$reason = '';
		if ( is_object( $e ) && method_exists( $e, 'getErrors' ) ) {
			try {
				$errors = $e->getErrors();
			} catch ( Exception $ignored ) {
				$errors = null;
			}
			if ( is_array( $errors ) && isset( $errors[0] ) && is_array( $errors[0] ) && ! empty( $errors[0]['reason'] ) && is_string( $errors[0]['reason'] ) ) {
				$reason = (string) $errors[0]['reason'];
			}
		}
		if ( '' === $reason && is_object( $e ) && method_exists( $e, 'getMessage' ) ) {
			try {
				$message = (string) $e->getMessage();
			} catch ( Exception $ignored ) {
				$message = '';
			}
			if ( '' !== $message && false !== strpos( $message, '{' ) ) {
				$start   = strpos( $message, '{' );
				$decoded = json_decode( substr( $message, (int) $start ), true );
				if ( is_array( $decoded ) ) {
					$error_node = isset( $decoded['error'] ) && is_array( $decoded['error'] ) ? $decoded['error'] : $decoded;
					if ( 0 === $status && isset( $error_node['code'] ) && is_numeric( $error_node['code'] ) ) {
						$status = (int) $error_node['code'];
					}
					if ( isset( $error_node['errors'][0]['reason'] ) && is_string( $error_node['errors'][0]['reason'] ) ) {
						$reason = (string) $error_node['errors'][0]['reason'];
					} elseif ( isset( $error_node['reason'] ) && is_string( $error_node['reason'] ) ) {
						$reason = (string) $error_node['reason'];
					}
				}
			}
		}
		return array( $status, $reason );
	}

	/**
	 * Read a real provider Retry-After only where the SDK exposes response
	 * headers. The bundled Google client does not preserve headers on
	 * service exceptions, so this honestly returns null there instead of
	 * fabricating a value. Never throws.
	 *
	 * @param mixed $e Raw optional provider exception.
	 * @param mixed $now Optional timestamp input.
	 * @return int|null
	 */
	public static function extract_youtube_retry_after( $e, $now = null ) {
		if ( ! is_object( $e ) ) {
			return null;
		}
		$candidates = array();
		if ( method_exists( $e, 'getResponseHeaders' ) ) {
			try {
				$headers = $e->getResponseHeaders();
			} catch ( Exception $ignored ) {
				$headers = null;
			}
			if ( is_array( $headers ) ) {
				foreach ( $headers as $name => $header_value ) {
					if ( is_string( $name ) && 'retry-after' === strtolower( $name ) ) {
						$candidates[] = is_array( $header_value ) ? reset( $header_value ) : $header_value;
					}
				}
			}
		}
		if ( method_exists( $e, 'getResponse' ) ) {
			try {
				$response = $e->getResponse();
			} catch ( Exception $ignored ) {
				$response = null;
			}
			if ( is_array( $response ) && isset( $response['headers'] ) && is_array( $response['headers'] ) ) {
				foreach ( $response['headers'] as $name => $header_value ) {
					if ( is_string( $name ) && 'retry-after' === strtolower( $name ) ) {
						$candidates[] = is_array( $header_value ) ? reset( $header_value ) : $header_value;
					}
				}
			} elseif ( is_object( $response ) && method_exists( $response, 'getHeader' ) ) {
				try {
					$header_lines = $response->getHeader( 'Retry-After' );
				} catch ( Exception $ignored ) {
					$header_lines = null;
				}
				if ( is_array( $header_lines ) && isset( $header_lines[0] ) ) {
					$candidates[] = $header_lines[0];
				} elseif ( is_string( $header_lines ) ) {
					$candidates[] = $header_lines;
				}
			}
		}
		if ( method_exists( $e, 'getRetryAfter' ) ) {
			try {
				$candidates[] = $e->getRetryAfter();
			} catch ( Exception $ignored ) {
				unset( $ignored );
			}
		}
		foreach ( $candidates as $candidate ) {
			$parsed = self::parse_retry_after_value( $candidate, $now );
			if ( null !== $parsed ) {
				return $parsed;
			}
		}
		return null;
	}

	/**
	 * Non-secret project identity for scoping the shared caption cooldown.
	 * The OAuth client ID identifies the project without revealing a secret;
	 * only its hash is persisted and it never appears in error output.
	 *
	 * @return string
	 */
	private function get_caption_scope_hash() {
		$client_id = '';
		if ( class_exists( 'Free_Library_Google_OAuth_Credentials' ) ) {
			try {
				$credentials = Free_Library_Google_OAuth_Credentials::get_client_credentials( 'youtube' );
				$client_id   = (string) $credentials['client_id'];
			} catch ( Exception $ignored ) {
				$client_id = '';
			}
		}
		if ( '' === $client_id ) {
			return 'unconfigured';
		}
		return substr( hash( 'sha256', 'youtube-caption:' . $client_id ), 0, 16 );
	}

	/**
	 * Read the shared caption cooldown. Returns a bounded array or null.
	 * Expired or foreign-scope entries are treated as absent (best-effort
	 * cleanup). Never throws.
	 *
	 * @return array{quota_kind:string,reason:string,retry_at:int,retry_at_source:string,reset_at?:int}|null
	 */
	private function read_caption_cooldown() {
		if ( ! function_exists( 'get_option' ) ) {
			return null;
		}
		try {
			$stored = get_option( self::CAPTION_QUOTA_OPTION, false );
		} catch ( Exception $ignored ) {
			return null;
		}
		if ( ! is_array( $stored ) ) {
			return null;
		}
		$quota_kind = isset( $stored['quota_kind'] ) ? (string) $stored['quota_kind'] : '';
		$retry_at   = isset( $stored['retry_at'] ) ? (int) $stored['retry_at'] : 0;
		if ( ( 'daily' !== $quota_kind && 'rate' !== $quota_kind ) || $retry_at <= 0 ) {
			return null;
		}
		$now = time();
		if ( $now >= $retry_at ) {
			$this->clear_caption_cooldown();
			return null;
		}
		$scope_hash = isset( $stored['scope_hash'] ) ? (string) $stored['scope_hash'] : '';
		if ( '' !== $scope_hash && $scope_hash !== $this->get_caption_scope_hash() ) {
			return null;
		}
		$cooldown = array(
			'quota_kind'      => $quota_kind,
			'reason'          => isset( $stored['reason'] ) ? (string) $stored['reason'] : 'unknown',
			'retry_at'        => $retry_at,
			'retry_at_source' => isset( $stored['retry_at_source'] ) ? (string) $stored['retry_at_source'] : 'unknown',
		);
		if ( isset( $stored['reset_at'] ) ) {
			$cooldown['reset_at'] = (int) $stored['reset_at'];
		}
		return $cooldown;
	}

	/**
	 * Persist the shared caption cooldown (option primary, transient mirror
	 * best-effort). Bounded fixed-shape write; no DDL. Never throws.
	 *
	 * Parallel jobs share one project-scoped pause: a longer live cooldown
	 * for the same scope is never shortened by a later smaller one (e.g. a
	 * short rate pause must not overwrite a daily pause).
	 *
	 * @param mixed $data Classified data with retry_at.
	 * @return void
	 */
	private function record_caption_cooldown( $data ) {
		if ( ! is_array( $data ) || ! isset( $data['retry_at'] ) ) {
			return;
		}
		$quota_kind = isset( $data['quota_kind'] ) ? (string) $data['quota_kind'] : '';
		if ( 'daily' !== $quota_kind && 'rate' !== $quota_kind ) {
			return;
		}
		$retry_at = (int) $data['retry_at'];
		if ( $retry_at <= time() ) {
			return;
		}
		$scope_hash = $this->get_caption_scope_hash();
		if ( function_exists( 'get_option' ) ) {
			try {
				$existing = get_option( self::CAPTION_QUOTA_OPTION, false );
			} catch ( Exception $ignored ) {
				$existing = false;
			}
			if ( is_array( $existing )
				&& isset( $existing['quota_kind'], $existing['retry_at'], $existing['scope_hash'] )
				&& in_array( (string) $existing['quota_kind'], array( 'daily', 'rate' ), true )
				&& (string) $existing['scope_hash'] === $scope_hash
				&& (int) $existing['retry_at'] > time()
				&& (int) $existing['retry_at'] >= $retry_at ) {
				return;
			}
		}
		$stored = array(
			'quota_kind'      => $quota_kind,
			'reason'          => substr( (string) ( $data['reason'] ?? 'unknown' ), 0, 64 ),
			'retry_at'        => $retry_at,
			'retry_at_source' => substr( (string) ( $data['retry_at_source'] ?? 'unknown' ), 0, 32 ),
			'scope_hash'      => $scope_hash,
			'updated_at'      => time(),
		);
		if ( isset( $data['reset_at'] ) ) {
			$stored['reset_at'] = (int) $data['reset_at'];
		}
		if ( function_exists( 'update_option' ) ) {
			try {
				update_option( self::CAPTION_QUOTA_OPTION, $stored, false );
				// A parallel job may have written between our read and this
				// write. If a shorter same-scope pause won that race, restore
				// the longer one once; a longer concurrent pause is kept.
				$after = get_option( self::CAPTION_QUOTA_OPTION, false );
				if ( is_array( $after )
					&& isset( $after['quota_kind'], $after['retry_at'], $after['scope_hash'] )
					&& in_array( (string) $after['quota_kind'], array( 'daily', 'rate' ), true )
					&& (string) $after['scope_hash'] === $scope_hash
					&& (int) $after['retry_at'] < $retry_at ) {
					update_option( self::CAPTION_QUOTA_OPTION, $stored, false );
				}
			} catch ( Exception $ignored ) {
				unset( $ignored );
			}
		}
		if ( function_exists( 'set_transient' ) ) {
			try {
				$ttl = max( 1, min( $retry_at - time(), 90000 ) );
				set_transient( self::CAPTION_QUOTA_TRANSIENT, $stored, (int) $ttl );
			} catch ( Exception $ignored ) {
				unset( $ignored );
			}
		}
	}

	/**
	 * Clear the shared caption cooldown (best-effort). Never throws.
	 *
	 * The entry is re-read at delete time: a live same-scope pause (possibly
	 * extended by a parallel job after this request started) is preserved,
	 * as are pauses owned by a foreign scope. Only expired, malformed, or
	 * absent state is removed.
	 *
	 * @return void
	 */
	private function clear_caption_cooldown() {
		if ( function_exists( 'get_option' ) ) {
			try {
				$current = get_option( self::CAPTION_QUOTA_OPTION, false );
			} catch ( Exception $ignored ) {
				$current = false;
			}
			if ( is_array( $current )
				&& isset( $current['quota_kind'], $current['retry_at'] )
				&& in_array( (string) $current['quota_kind'], array( 'daily', 'rate' ), true ) ) {
				$scope = isset( $current['scope_hash'] ) ? (string) $current['scope_hash'] : '';
				if ( '' !== $scope && $scope !== $this->get_caption_scope_hash() ) {
					return;
				}
				if ( (int) $current['retry_at'] > time() ) {
					return;
				}
			}
		}
		if ( function_exists( 'delete_option' ) ) {
			try {
				delete_option( self::CAPTION_QUOTA_OPTION );
			} catch ( Exception $ignored ) {
				unset( $ignored );
			}
		}
		if ( function_exists( 'delete_transient' ) ) {
			try {
				delete_transient( self::CAPTION_QUOTA_TRANSIENT );
			} catch ( Exception $ignored ) {
				unset( $ignored );
			}
		}
	}

	/**
	 * Short-circuit helper for caption-scoped requests. Returns a WP_Error
	 * during a known cooldown so callers avoid provider requests (and token
	 * refreshes) that would stampede once per language. Null when clear.
	 *
	 * @return WP_Error|null
	 */
	private function maybe_short_circuit_caption() {
		$cooldown = $this->read_caption_cooldown();
		if ( null === $cooldown ) {
			return null;
		}
		if ( 'daily' === $cooldown['quota_kind'] ) {
			$data = array(
				'provider'        => 'youtube',
				'reason'          => $cooldown['reason'],
				'quota_kind'      => 'daily',
				'retryable'       => true,
				'retry_at'        => (int) $cooldown['retry_at'],
				'retry_at_source' => $cooldown['retry_at_source'],
				'cached'          => true,
			);
			if ( isset( $cooldown['reset_at'] ) ) {
				$data['reset_at'] = (int) $cooldown['reset_at'];
			}
			return new WP_Error( 'youtube_quota_exceeded', 'The daily YouTube API quota is exhausted. Caption sync will resume after the daily reset.', $data );
		}
		return new WP_Error(
			'youtube_rate_limited',
			'YouTube is rate-limiting caption requests. Please retry shortly.',
			array(
				'provider'        => 'youtube',
				'reason'          => $cooldown['reason'],
				'quota_kind'      => 'rate',
				'retryable'       => true,
				'retry_at'        => (int) $cooldown['retry_at'],
				'retry_at_source' => $cooldown['retry_at_source'],
				'cached'          => true,
			)
		);
	}

	/**
	 * Optional public accessor for the shared caption cooldown. Returns a
	 * bounded status array or false when no cooldown applies. Never exposes
	 * tokens, secrets, or client IDs.
	 *
	 * @return array{quota_kind:string,reason:string,retryable:bool,retry_at:int,retry_at_source:string,reset_at?:int}|false
	 */
	public function get_caption_quota_status() {
		$cooldown = $this->read_caption_cooldown();
		if ( null === $cooldown ) {
			return false;
		}
		$status = array(
			'quota_kind'      => $cooldown['quota_kind'],
			'reason'          => $cooldown['reason'],
			'retryable'       => true,
			'retry_at'        => (int) $cooldown['retry_at'],
			'retry_at_source' => $cooldown['retry_at_source'],
		);
		if ( isset( $cooldown['reset_at'] ) ) {
			$status['reset_at'] = (int) $cooldown['reset_at'];
		}
		return $status;
	}

	/**
	 * Map a caption provider exception to a bounded safe WP_Error, recording
	 * daily/rate cooldowns. Only the classified code, HTTP status, and exact
	 * reason reach the server log and the caller; the raw provider body is
	 * never logged nor returned outward.
	 *
	 * @param mixed  $e Raw optional provider exception.
	 * @param string $fallback_code Operation-specific code for unknown failures.
	 * @param string $fallback_message Safe operation-specific message.
	 * @return WP_Error
	 */
	private function caption_error_from_exception( $e, $fallback_code, $fallback_message ) {
		list( $status, $reason ) = self::extract_youtube_provider_failure( $e );
		$retry_after             = self::extract_youtube_retry_after( $e );
		$classified              = self::classify_youtube_provider_failure( $status, $reason, $retry_after );
		$code                    = (string) $classified['code'];
		$data                    = $classified['data'];
		error_log(
			sprintf(
				'Free Library YouTube caption provider error: code=%s status=%d reason=%s',
				$code,
				(int) $data['http_status'],
				(string) $data['reason']
			)
		);

		if ( 'youtube_quota_exceeded' === $code || 'youtube_rate_limited' === $code ) {
			$this->record_caption_cooldown( $data );
			return new WP_Error( $code, $classified['message'], $data );
		}
		if ( 'not_authorized' === $code ) {
			return new WP_Error( 'not_authorized', 'YouTube is not authorized.', $data );
		}
		if ( 'youtube_transient' === $code ) {
			return new WP_Error( $fallback_code, $fallback_message, $data );
		}
		return new WP_Error( $fallback_code, $fallback_message, $data );
	}


	/**
	 * Read the single channel selected by the current server authorization.
	 *
	 * @return string|WP_Error Unambiguous authenticated channel ID.
	 */
	public function get_authenticated_channel_id() {
		$body = $this->read_upload_metadata(
			'channels',
			array(
				'part'       => 'id',
				'mine'       => 'true',
				'maxResults' => 2,
				'fields'     => 'items(id),nextPageToken',
			)
		);
		if ( is_wp_error( $body ) ) {
			return $body;
		}
		$items = $body['items'] ?? null;
		if ( ! is_array( $items ) || 1 !== count( $items ) || ! empty( $body['nextPageToken'] ) || ! is_string( $items[0]['id'] ?? null ) || ! preg_match( '/^UC[A-Za-z0-9_-]{22}$/', $items[0]['id'] ) ) {
			return new WP_Error( 'youtube_channel_intent_unavailable', 'The authenticated YouTube channel could not be determined unambiguously.', array( 'status' => 503 ) );
		}
		return $items[0]['id'];
	}

	/**
	 * Read allowlisted owner metadata for one exact uploaded video.
	 *
	 * @param string $video_id Exact YouTube video ID.
	 * @return array<string,mixed>|WP_Error Bounded descriptor, never raw provider data.
	 */
	public function get_uploaded_video_descriptor( string $video_id ) {
		if ( ! preg_match( '/^[A-Za-z0-9_-]{11}$/', $video_id ) ) {
			return new WP_Error( 'invalid_youtube_video_id', 'A valid YouTube video ID is required.', array( 'status' => 400 ) );
		}
		$body = $this->read_upload_metadata(
			'videos',
			array(
				'part'   => 'snippet,status,processingDetails,contentDetails',
				'id'     => $video_id,
				'fields' => 'items(id,snippet/channelId,status(privacyStatus,uploadStatus,embeddable),processingDetails/processingStatus,contentDetails/duration)',
			)
		);
		if ( is_wp_error( $body ) ) {
			return $body;
		}
		$items = $body['items'] ?? null;
		if ( ! is_array( $items ) || 1 !== count( $items ) || ( $items[0]['id'] ?? null ) !== $video_id ) {
			return new WP_Error( 'youtube_video_evidence_unavailable', 'YouTube did not return the exact uploaded video.', array( 'status' => 409 ) );
		}
		$video = $items[0];
		return array(
			'video_id'                   => $video_id,
			'channel_id'                 => is_string( $video['snippet']['channelId'] ?? null ) ? $video['snippet']['channelId'] : '',
			'privacy_status'             => is_string( $video['status']['privacyStatus'] ?? null ) ? $video['status']['privacyStatus'] : '',
			'upload_status'              => is_string( $video['status']['uploadStatus'] ?? null ) ? $video['status']['uploadStatus'] : '',
			'embeddable'                 => is_bool( $video['status']['embeddable'] ?? null ) ? $video['status']['embeddable'] : null,
			'processing_details_present' => array_key_exists( 'processingDetails', $video ),
			'processing_status'          => is_string( $video['processingDetails']['processingStatus'] ?? null ) ? $video['processingDetails']['processingStatus'] : '',
			'duration_ms'                => self::upload_duration_ms( $video['contentDetails']['duration'] ?? null ),
		);
	}

	/**
	 * Normalize a positive provider ISO 8601 video duration without calendar units.
	 *
	 * @param mixed $duration Provider value.
	 * @return int|null Positive milliseconds, or unavailable evidence.
	 */
	public static function upload_duration_ms( $duration ): ?int {
		if ( ! is_string( $duration ) || ! preg_match( '/^P(?:(\d{1,8})D)?T(?:(\d{1,8})H)?(?:(\d{1,8})M)?(?:(\d{1,8}(?:\.\d{1,3})?)S)?$/', $duration, $parts ) ) {
			return null;
		}
		$seconds = (float) ( $parts[1] ?? 0 ) * 86400 + (float) ( $parts[2] ?? 0 ) * 3600 + (float) ( $parts[3] ?? 0 ) * 60 + (float) ( $parts[4] ?? 0 );
		return $seconds > 0 && $seconds < PHP_INT_MAX / 1000 ? (int) round( $seconds * 1000 ) : null;
	}

	/**
	 * Fixed-host, bounded authenticated metadata request; no raw response logging.
	 *
	 * @param string              $collection Internal allowlisted resource.
	 * @param array<string,mixed> $query Internal allowlisted query.
	 * @return array<string,mixed>|WP_Error Private parsed response or bounded failure.
	 */
	private function read_upload_metadata( string $collection, array $query ) {
		$cooldown = $this->maybe_short_circuit_caption();
		if ( null !== $cooldown ) {
			return $cooldown;
		}
		$token = $this->get_access_token();
		if ( ! is_string( $token ) || '' === $token ) {
			return new WP_Error( 'not_authorized', 'YouTube is not authorized.', array( 'status' => 503 ) );
		}
		$response = wp_remote_get(
			'https://www.googleapis.com/youtube/v3/' . $collection . '?' . http_build_query( $query, '', '&', PHP_QUERY_RFC3986 ),
			array(
				'headers'             => array( 'Authorization' => 'Bearer ' . $token ),
				'timeout'             => 15,
				'redirection'         => 0,
				'limit_response_size' => 32768,
			)
		);
		if ( is_wp_error( $response ) ) {
			return new WP_Error(
				'youtube_metadata_unavailable',
				'The YouTube metadata request failed; retry the pending operation.',
				array(
					'status'    => 503,
					'retryable' => true,
				)
			);
		}
		$status = wp_remote_retrieve_response_code( $response );
		$body   = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( 200 !== $status ) {
			$reason  = is_array( $body ) ? ( $body['error']['errors'][0]['reason'] ?? '' ) : '';
			$failure = self::classify_youtube_provider_failure( $status, is_string( $reason ) ? $reason : '', self::parse_retry_after_value( wp_remote_retrieve_header( $response, 'retry-after' ) ) );
			if ( in_array( $failure['code'], array( 'youtube_quota_exceeded', 'youtube_rate_limited' ), true ) ) {
				$this->record_caption_cooldown( $failure['data'] );
			}
			return new WP_Error( $failure['code'], 'The YouTube metadata request was refused; retry after resolving provider readiness.', array_merge( $failure['data'], array( 'status' => 503 ) ) );
		}
		return is_array( $body ) ? $body : new WP_Error( 'youtube_metadata_invalid', 'YouTube returned invalid metadata.', array( 'status' => 503 ) );
	}

	/**
	 * Initialize a YouTube resumable upload.
	 *
	 * @param mixed $title Video title.
	 * @param mixed $description Video description.
	 * @param mixed $privacy_status Requested privacy.
	 * @param mixed $origin_url Optional request origin.
	 * @param mixed $lang_code Optional video language.
	 * @return mixed
	 */
	public function get_resumable_upload_url( $title, $description, $privacy_status, $origin_url, $lang_code = null ) {
		if ( ! $this->is_authorized() ) {
			return new WP_Error( 'not_authorized', $this->get_authorization_error_message() );
		}

		$access_token = $this->get_access_token();
		if ( ! $access_token ) {
			return new WP_Error( 'no_token', $this->get_authorization_error_message() );
		}

		$url = 'https://www.googleapis.com/upload/youtube/v3/videos?uploadType=resumable&part=snippet,status';

		$headers = array(
			'Authorization' => 'Bearer ' . $access_token,
			'Content-Type'  => 'application/json; charset=UTF-8',
		);

		if ( $origin_url ) {
			$headers['Origin'] = $origin_url;
		}

		$snippet = array(
			'title'       => $title,
			'description' => $description,
		);
		if ( $lang_code ) {
			$snippet['defaultLanguage']      = $lang_code;
			$snippet['defaultAudioLanguage'] = $lang_code;
		}

		$body = array(
			'snippet' => $snippet,
			'status'  => array(
				'privacyStatus'           => $privacy_status,
				'selfDeclaredMadeForKids' => false,
			),
		);

		$response = wp_remote_post(
			$url,
			array(
				'headers' => $headers,
				'body'    => json_encode( $body ),
				'timeout' => 15,
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$response_code = wp_remote_retrieve_response_code( $response );
		if ( 200 === $response_code ) {
			$location = wp_remote_retrieve_header( $response, 'location' );
			if ( $location ) {
				return $location;
			}
		}

		return new WP_Error(
			'upload_init_failed',
			'YouTube could not initialize the resumable upload.',
			array(
				'status'      => 502,
				'http_status' => $response_code,
			)
		);
	}

	/**
	 * Delete the requested YouTube video.
	 *
	 * @param mixed $video_id Video identifier.
	 * @return true|WP_Error
	 */
	public function delete_video( $video_id ) {
		if ( ! $this->is_authorized() ) {
			return new WP_Error( 'not_authorized', 'YouTube is not authorized.' );
		}

		try {
			$client = $this->require_client();
			if ( is_wp_error( $client ) ) {
				return $client;
			}
			$service = new Google_Service_YouTube( $client );
			$service->videos->delete( $video_id );
			return true;
		} catch ( Throwable $e ) {
			error_log( 'Free Library YouTube Delete Error: ' . $e->getMessage() );
			return new WP_Error( 'delete_failed', $e->getMessage() );
		}
	}


	/**
	 * Return provider identity and processing state for every caption on a
	 * video. Callers must match the complete deterministic name before
	 * adopting a track; language-only matching could take over a manual track.
	 *
	 * @return list<array{id:string,video_id:string,language:string,name:string,is_draft:bool,status:string,failure_reason:string}>|WP_Error
	 * @param mixed $video_id Video identifier.
	 */
	public function list_caption_tracks( $video_id ) {
		$short_circuit = $this->maybe_short_circuit_caption();
		if ( null !== $short_circuit ) {
			return $short_circuit;
		}
		if ( ! $this->is_authorized() ) {
			return new WP_Error( 'not_authorized', 'YouTube is not authorized.' );
		}
		try {
			$client = $this->require_client();
			if ( is_wp_error( $client ) ) {
				return $client;
			}
			$service           = new Google_Service_YouTube( $client );
			$existing_captions = $service->captions->listCaptions( 'snippet', $video_id );
			$tracks            = array();
			foreach ( $existing_captions as $caption ) {
				$snippet  = $caption->getSnippet();
				$tracks[] = array(
					'id'             => (string) $caption->getId(),
					'video_id'       => method_exists( $snippet, 'getVideoId' ) ? (string) $snippet->getVideoId() : (string) $video_id,
					'language'       => method_exists( $snippet, 'getLanguage' ) ? (string) $snippet->getLanguage() : '',
					'name'           => method_exists( $snippet, 'getName' ) ? (string) $snippet->getName() : '',
					'is_draft'       => method_exists( $snippet, 'getIsDraft' ) ? (bool) $snippet->getIsDraft() : false,
					'status'         => method_exists( $snippet, 'getStatus' ) ? (string) $snippet->getStatus() : '',
					'failure_reason' => method_exists( $snippet, 'getFailureReason' ) ? (string) $snippet->getFailureReason() : '',
				);
			}
			$this->clear_caption_cooldown();
			return $tracks;
		} catch ( Throwable $e ) {
			return $this->caption_error_from_exception( $e, 'subtitle_list_failed', 'The YouTube caption list request failed.' );
		}
	}

	/**
	 * Upload a new caption without replacing or deleting any prior track.
	 * The caller persists the returned ID before it is allowed to clean up a
	 * predecessor. YouTube's resumable caption endpoint expects an opaque
	 * binary stream even though the canonical bytes are WebVTT.
	 *
	 * @return string|WP_Error
	 * @param mixed $video_id Video identifier.
	 * @param mixed $subtitle_file_path Local caption source path.
	 * @param mixed $language_code Caption language.
	 * @param mixed $caption_name Deterministic caption name.
	 * @param mixed $is_draft Requested draft flag.
	 */
	public function upload_subtitle_track( $video_id, $subtitle_file_path, $language_code, $caption_name, $is_draft = true ): string|WP_Error {
		$short_circuit = $this->maybe_short_circuit_caption();
		if ( null !== $short_circuit ) {
			return $short_circuit;
		}
		if ( ! $this->is_authorized() ) {
			return new WP_Error( 'not_authorized', 'YouTube is not authorized.' );
		}

		$client = null;
		$handle = null;
		try {
			$required_client = $this->require_client();
			if ( is_wp_error( $required_client ) ) {
				return $required_client;
			}
			$client  = $required_client;
			$service = new Google_Service_YouTube( $client );

			// Create a new caption snippet.
			$caption_snippet = new Google_Service_YouTube_CaptionSnippet();
			$caption_snippet->setLanguage( $language_code );
			$caption_snippet->setName( (string) $caption_name );
			$caption_snippet->setVideoId( $video_id );
			$caption_snippet->setIsDraft( (bool) $is_draft );

			$caption = new Google_Service_YouTube_Caption();
			$caption->setSnippet( $caption_snippet );

			// Upload the VTT file content.
			$client->setDefer( true );
			$insert_request = $service->captions->insert( 'snippet', $caption, array() );

			$media = new Google_Http_MediaFileUpload(
				$client,
				$insert_request,
				'application/octet-stream',
				'',
				true, // resumable.
				256 * 1024 // chunk size.
			);
			$media->setFileSize( filesize( $subtitle_file_path ) );

			$status = false;
			$handle = fopen( $subtitle_file_path, 'rb' );
			if ( ! is_resource( $handle ) ) {
				return new WP_Error( 'subtitle_source_unreadable', 'The subtitle file could not be opened.' );
			}
			while ( ! $status && ! feof( $handle ) ) {
				$chunk  = fread( $handle, 256 * 1024 );
				$status = $media->nextChunk( $chunk );
			}

			/**
			 * The SDK model's untyped getter is an external observation.
			 *
			 * @var mixed $caption_id
			 */
			$caption_id = is_object( $status ) && method_exists( $status, 'getId' ) ? $status->getId() : null;
			// Publication must preserve the exact provider identity through
			// the caller's existing text storage normalization.
			if ( ! is_string( $caption_id ) || empty( $caption_id ) || sanitize_text_field( $caption_id ) !== $caption_id ) {
				return new WP_Error( 'subtitle_upload_incomplete', 'YouTube did not return a caption ID.' );
			}

			$this->clear_caption_cooldown();
			return $caption_id;

		} catch ( Throwable $e ) {
			if ( 409 === (int) $e->getCode() ) {
				error_log( 'Free Library YouTube Subtitle Error: 409 caption conflict.' );
				return new WP_Error(
					'subtitle_upload_conflict',
					'The YouTube caption request conflicted with an existing track.',
					array(
						'provider'    => 'youtube',
						'reason'      => 'conflict',
						'http_status' => 409,
						'retryable'   => false,
					)
				);
			}
			return $this->caption_error_from_exception( $e, 'subtitle_upload_failed', 'The YouTube caption upload request failed.' );
		} finally {
			if ( is_resource( $handle ) ) {
				fclose( $handle );
			}
			// Google_Client is shared by this singleton. Never leak deferred
			// mode into later requests, including exceptions and early errors.
			if ( $client ) {
				try {
					$client->setDefer( false ); } catch ( Throwable $ignored ) {
					unset( $ignored );
					}
			}
		}
	}


	/** Update only the candidate ID and draft visibility flag.
	 *
	 * @param mixed $caption_id Caption identifier.
	 * @param mixed $is_draft Requested draft flag.
	 * @return string|WP_Error
	 */
	public function set_subtitle_track_draft( $caption_id, $is_draft ) {
		$short_circuit = $this->maybe_short_circuit_caption();
		if ( null !== $short_circuit ) {
			return $short_circuit;
		}
		if ( ! $this->is_authorized() ) {
			return new WP_Error( 'not_authorized', 'YouTube is not authorized.' );
		}
		if ( empty( $caption_id ) ) {
			return new WP_Error( 'caption_id_required', 'A YouTube caption ID is required.' );
		}
		try {
			$client = $this->require_client();
			if ( is_wp_error( $client ) ) {
				return $client;
			}
			$service = new Google_Service_YouTube( $client );
			$snippet = new Google_Service_YouTube_CaptionSnippet();
			$snippet->setIsDraft( (bool) $is_draft );
			$caption = new Google_Service_YouTube_Caption();
			$caption->setId( (string) $caption_id );
			$caption->setSnippet( $snippet );
			$updated    = $service->captions->update( 'snippet', $caption );
			$updated_id = is_object( $updated ) && method_exists( $updated, 'getId' ) ? (string) $updated->getId() : '';
			$this->clear_caption_cooldown();
			return $updated_id ? $updated_id : (string) $caption_id;
		} catch ( Throwable $e ) {
			return $this->caption_error_from_exception( $e, 'subtitle_visibility_update_failed', 'The YouTube caption visibility update failed.' );
		}
	}

	/**
	 * Delete only the requested caption identifier.
	 *
	 * @param mixed $caption_id Caption identifier.
	 * @return bool|WP_Error
	 */
	public function delete_subtitle_track_by_id( $caption_id ) {
		$short_circuit = $this->maybe_short_circuit_caption();
		if ( null !== $short_circuit ) {
			return $short_circuit;
		}
		if ( ! $this->is_authorized() ) {
			return new WP_Error( 'not_authorized', 'YouTube is not authorized.' );
		}
		if ( empty( $caption_id ) ) {
			return false;
		}
		try {
			$client = $this->require_client();
			if ( is_wp_error( $client ) ) {
				return $client;
			}
			$service = new Google_Service_YouTube( $client );
			$service->captions->delete( $caption_id );
			$this->clear_caption_cooldown();
			return true;
		} catch ( Throwable $e ) {
			if ( 404 === (int) $e->getCode() ) {
				return true;
			}
			return $this->caption_error_from_exception( $e, 'subtitle_delete_failed', 'The YouTube caption delete request failed.' );
		}
	}
}

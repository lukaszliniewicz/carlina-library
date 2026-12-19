<?php
/**
 * Stateless YouTube caption provider failure classification.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Normalize YouTube caption provider failure classification without instance state.
 */
final class Free_Library_LMS_Caption_Provider {

	/**
	 * Prevent construction: every helper is stateless.
	 */
	private function __construct() {}

	/**
	 * Recognize the provider status or error-code marker.
	 *
	 * @param WP_Error $error Error.
	 * @return bool
	 */
	public static function conflict( WP_Error $error ) {
		$data   = $error->get_error_data();
		$status = is_array( $data ) ? (int) ( $data['status'] ?? 0 ) : (int) $data;
		return 409 === $status || false !== strpos( (string) $error->get_error_code(), 'conflict' );
	}

	/**
	 * Recognize the provider status or error-code marker.
	 *
	 * @param WP_Error $error Error.
	 * @return bool
	 */
	public static function not_found( WP_Error $error ) {
		$data   = $error->get_error_data();
		$status = is_array( $data ) ? (int) ( $data['status'] ?? 0 ) : (int) $data;
		return 404 === $status || false !== strpos( (string) $error->get_error_code(), 'not_found' );
	}

	/**
	 * Preserve structured provider error data end to end.
	 *
	 * The YouTube adapter already classifies quota/rate/auth/transient
	 * failures (codes youtube_quota_exceeded / youtube_rate_limited /
	 * not_authorized with provider/reason/quota_kind/retryable/retry_at
	 * data). Pass that contract through untouched so the host can schedule
	 * retries. Legacy error shapes without data are sniffed for known
	 * provider reasons and classified the same way when the adapter
	 * classifier is available. Auth failures additionally carry
	 * auth_kind=permanent (deleted/disabled account: operator action) or
	 * auth_kind=stale (expired/revoked token: reconnect then retry).
	 *
	 * @param WP_Error $error Observed provider failure.
	 * @return WP_Error The same or a classified error, never a success.
	 */
	public static function normalize_error( WP_Error $error ) {
		$data = $error->get_error_data();
		$data = is_array( $data ) ? $data : array();
		if ( isset( $data['provider'] ) && isset( $data['reason'] ) ) {
			if ( 'not_authorized' === $error->get_error_code() && ! isset( $data['auth_kind'] ) ) {
				$data['auth_kind'] = self::classify_auth_kind( (string) $data['reason'] . ' ' . $error->get_error_message() );
			}
			return new WP_Error( $error->get_error_code(), $error->get_error_message(), $data );
		}
		$haystack = strtolower( $error->get_error_code() . ' ' . $error->get_error_message() );
		$reason   = '';
		if ( false !== strpos( $haystack, 'quotaexceeded' ) || false !== strpos( $haystack, 'dailylimitexceeded' ) ) {
			$reason = 'quotaExceeded';
		} elseif ( false !== strpos( $haystack, 'ratelimitexceeded' ) || false !== strpos( $haystack, 'userratelimitexceeded' ) ) {
			$reason = 'rateLimitExceeded';
		}
		if ( '' !== $reason && class_exists( 'Free_Library_YouTube_API' ) ) {
			$classified = self::observe_classification( 'Free_Library_YouTube_API', $data, $reason );
			if ( is_array( $classified ) && isset( $classified['code'], $classified['message'], $classified['data'] ) ) {
				return new WP_Error( (string) $classified['code'], (string) $classified['message'], $classified['data'] );
			}
		}
		if ( false !== strpos( $haystack, 'not_authorized' ) || false !== strpos( $haystack, 'not authorized' ) || false !== strpos( $haystack, 'auth' ) ) {
			$data['provider']  = 'youtube';
			$data['reason']    = 'auth';
			$data['retryable'] = false;
			$data['auth_kind'] = self::classify_auth_kind( $haystack );
			return new WP_Error( $error->get_error_code(), $error->get_error_message(), $data );
		}
		return $error;
	}

	/**
	 * Observe an optional loaded classifier before admitting its raw result.
	 *
	 * @param class-string           $provider_class Loaded class admitted by the caller.
	 * @param array<array-key,mixed> $data Raw error metadata admitted as an array.
	 * @param string                 $reason Known provider reason.
	 * @return mixed Raw result from the optional loaded host.
	 */
	public static function observe_classification( string $provider_class, array $data, string $reason ): mixed {
		if ( ! method_exists( $provider_class, 'classify_youtube_provider_failure' ) ) {
			return null;
		}
		$status = isset( $data['status'] ) ? (int) $data['status'] : 403;
		try {
			return $provider_class::classify_youtube_provider_failure( $status, $reason );
		} catch ( Throwable $ignored ) {
			return null;
		}
	}

	/**
	 * Classify the normalized authorization error text.
	 *
	 * @param string $haystack Haystack.
	 * @return 'permanent'|'stale'
	 */
	public static function classify_auth_kind( $haystack ) {
		$haystack = strtolower( (string) $haystack );
		if ( false !== strpos( $haystack, 'accountdeleted' ) || false !== strpos( $haystack, 'accountdisabled' ) || false !== strpos( $haystack, 'account deleted' ) || false !== strpos( $haystack, 'account disabled' ) ) {
			return 'permanent';
		}
		return 'stale';
	}

	/**
	 * Structured YouTube authorization failure without a provider call.
	 *
	 * @param mixed $youtube Raw optional provider dependency.
	 * @return WP_Error
	 */
	public static function auth_error( $youtube ) {
		$message = 'YouTube must be authorized before published captions can be synchronized.';
		$detail  = '';
		if ( $youtube && method_exists( $youtube, 'get_authorization_error_message' ) ) {
			try {
				$detail = (string) $youtube->get_authorization_error_message(); } catch ( Throwable $ignored ) {
				$detail = ''; }
		}
		if ( '' !== $detail ) {
			$message = $detail;
		}
		$auth_kind = self::classify_auth_kind( $message );
		if ( $youtube && ! method_exists( $youtube, 'is_authorized' ) ) {
			return new WP_Error(
				'library_projection_youtube_api_incompatible',
				'The YouTube adapter cannot synchronize published captions.',
				array(
					'status'    => 503,
					'provider'  => 'youtube',
					'reason'    => 'auth',
					'auth_kind' => $auth_kind,
					'retryable' => false,
				)
			);
		}
		return new WP_Error(
			'library_projection_youtube_unavailable',
			$message,
			array(
				'status'    => 503,
				'provider'  => 'youtube',
				'reason'    => 'auth',
				'auth_kind' => $auth_kind,
				'retryable' => false,
			)
		);
	}
}

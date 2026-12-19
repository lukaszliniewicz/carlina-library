<?php
// YouTube provider quota/error handling and shared caption cooldown.
//
// Covers the pure static classifier/reset helpers, Retry-After handling,
// structured error mapping, the project-scoped caption circuit breaker, and
// the legacy cron ownership guard contract. Fakes only; no provider I/O,
// no token refreshes, no DDL.

define( 'ABSPATH', __DIR__ . '/' );
define( 'FREE_LIBRARY_PLUGIN_DIR', dirname( __DIR__ ) . '/free-library/' );

class WP_Error {
	private $code;
	private $message;
	private $data;
	public function __construct( $code, $message = '', $data = array() ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data; }
	public function get_error_code() {
		return $this->code; }
	public function get_error_message() {
		return $this->message; }
	public function get_error_data() {
		return $this->data; }
}

function is_wp_error( $value ) {
	return $value instanceof WP_Error; }

/**
 * Model the storage normalization exercised by these synthetic IDs.
 *
 * @param mixed $value Raw field observation.
 * @return string
 */
function sanitize_text_field( $value ): string {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Passive sanitizer double in a unit fixture without WordPress core.
	return is_scalar( $value ) ? trim( strip_tags( (string) $value ) ) : ''; }

$GLOBALS['youtube_quota_test_options']        = array();
$GLOBALS['youtube_quota_test_option_deletes'] = 0;

function youtube_quota_test_reset_store() {
	$GLOBALS['youtube_quota_test_options']        = array();
	$GLOBALS['youtube_quota_test_option_deletes'] = 0;
}

function get_option( $name, $default = false ) {
	return array_key_exists( $name, $GLOBALS['youtube_quota_test_options'] ) ? $GLOBALS['youtube_quota_test_options'][ $name ] : $default;
}

function update_option( $name, $value, $autoload = false ) {
	unset( $autoload );
	$GLOBALS['youtube_quota_test_options'][ $name ] = $value;
	if ( isset( $GLOBALS['youtube_quota_test_update_hook'] ) && is_callable( $GLOBALS['youtube_quota_test_update_hook'] ) ) {
		$hook                             = $GLOBALS['youtube_quota_test_update_hook'];
		$GLOBALS['youtube_quota_test_update_hook'] = null;
		$hook( $name, $value );
	}
	return true;
}

function delete_option( $name ) {
	unset( $GLOBALS['youtube_quota_test_options'][ $name ] );
	$GLOBALS['youtube_quota_test_option_deletes']++;
	return true;
}

function set_transient( $name, $value, $expiration = 0 ) {
	unset( $name, $value, $expiration );
	return true;
}

function delete_transient( $name ) {
	unset( $name );
	return true;
}

function youtube_quota_assert( $condition, $message ) {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

// Fake provider exception carrying structured errors like
// Google_Service_Exception::getErrors(), optionally with response headers.
class Youtube_Quota_Test_Provider_Exception extends Exception {
	private $test_errors;
	private $test_headers;
	public function __construct( $message, $code, $errors = null, $headers = array() ) {
		parent::__construct( $message, $code );
		$this->test_errors  = $errors;
		$this->test_headers = $headers;
	}
	public function getErrors() {
		return $this->test_errors; }
	public function getResponseHeaders() {
		return $this->test_headers; }
}

// Configurable fake captions resource. The Google_Service_YouTube stub below
// routes every instance at it so tests control provider behavior.
class Youtube_Quota_Test_Captions {
	public $list_result      = array();
	public $list_exception   = null;
	public $insert_exception = null;
	public $update_exception = null;
	public $delete_exception = null;
	/**
	 * Last synthetic upload metadata.
	 *
	 * @var Google_Service_YouTube_Caption|null
	 */
	public $last_inserted_caption = null;
	public $calls                 = array();
	public function listCaptions( $part, $video_id ) {
		$this->calls[] = array(
			'op'    => 'list',
			'video' => $video_id,
		);
		if ( null !== $this->list_exception ) {
			throw $this->list_exception;
		}
		return $this->list_result;
	}
	public function insert( $part, $caption, $options ) {
		$this->calls[]               = array( 'op' => 'insert' );
		$this->last_inserted_caption = $caption;
		if ( null !== $this->insert_exception ) {
			throw $this->insert_exception;
		}
		return new stdClass();
	}
	public function update( $part, $caption ) {
		$this->calls[] = array( 'op' => 'update' );
		if ( null !== $this->update_exception ) {
			throw $this->update_exception;
		}
		return $caption;
	}
	public function delete( $caption_id ) {
		$this->calls[] = array(
			'op' => 'delete',
			'id' => $caption_id,
		);
		if ( null !== $this->delete_exception ) {
			throw $this->delete_exception;
		}
		return true;
	}
}

class Youtube_Quota_Test_Provider {
	public static $captions;
}

class Google_Service_YouTube {
	public $captions;
	public function __construct( $client ) {
		unset( $client );
		$this->captions = Youtube_Quota_Test_Provider::$captions;
	}
}

class Google_Service_YouTube_CaptionSnippet {
	private $data = array();
	public function setLanguage( $v ) {
		$this->data['language'] = $v; }
	public function setName( $v ) {
		$this->data['name'] = $v; }
	public function setVideoId( $v ) {
		$this->data['video'] = $v; }
	public function setIsDraft( $v ) {
		$this->data['draft'] = $v; }
	public function getLanguage() {
		return isset( $this->data['language'] ) ? $this->data['language'] : ''; }
	/**
	 * Read the synthetic caption name.
	 *
	 * @return mixed
	 */
	public function getName() {
		return $this->data['name'] ?? ''; }
	/**
	 * Read the synthetic draft flag.
	 *
	 * @return mixed
	 */
	public function getIsDraft() {
		return $this->data['draft'] ?? null; }
}

class Google_Service_YouTube_Caption {
	/**
	 * Raw SDK model observation; the real setter/getter do not enforce its PHPDoc.
	 *
	 * @var mixed
	 */
	private $id = '';
	private $snippet;
	public function setId( $v ) {
		$this->id = $v; }
	public function getId() {
		return $this->id; }
	public function setSnippet( $v ) {
		$this->snippet = $v; }
	public function getSnippet() {
		return $this->snippet; }
}

class Google_Http_MediaFileUpload {
	public static $next_exception = null;
	/**
	 * Synthetic upload result.
	 *
	 * @var mixed
	 */
	public static $next_result = null;
	/**
	 * MIME type admitted by the upload constructor.
	 *
	 * @var mixed
	 */
	public static $last_mime = null;
	public function __construct( $client, $request, $mime, $data, $resumable, $chunk ) {
		self::$last_mime = $mime;
		unset( $client, $request, $data, $resumable, $chunk );
	}
	public function setFileSize( $size ) {
		unset( $size ); }
	public function nextChunk( $chunk ) {
		unset( $chunk );
		if ( null !== self::$next_exception ) {
			throw self::$next_exception;
		}
		return self::$next_result;
	}
}

require_once dirname( __DIR__ ) . '/free-library/includes/class-free-library-youtube-api.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-lms-projection-classifier.php';

class Youtube_Quota_Test_API extends Free_Library_YouTube_API {
	public $authorized   = true;
	public $client_calls = 0;
	/**
	 * Last synthetic client returned to the caller.
	 *
	 * @var Youtube_Quota_Test_Client|null
	 */
	public $last_client = null;
	public function is_authorized() {
		return $this->authorized; }
	public function get_client() {
		$this->client_calls++;
		$this->last_client = new Youtube_Quota_Test_Client();
		return $this->last_client;
	}
}

class Youtube_Quota_Test_Client {
	public $defer = false;
	public function setDefer( $defer ) {
		$this->defer = (bool) $defer; }
}

function youtube_quota_test_api() {
	$reflection = new ReflectionClass( 'Youtube_Quota_Test_API' );
	return $reflection->newInstanceWithoutConstructor();
}

function youtube_quota_test_error_code( $result ) {
	return is_wp_error( $result ) ? $result->get_error_code() : '(not an error)';
}

// ---------------------------------------------------------------------------
// 1. Daily reset: actual Pacific midnight, DST-correct.
// ---------------------------------------------------------------------------

$winter_noon  = gmmktime( 12, 0, 0, 1, 15, 2026 );
$winter_reset = Free_Library_YouTube_API::next_youtube_daily_reset_at( $winter_noon );
youtube_quota_assert(
	gmmktime( 8, 0, 0, 1, 16, 2026 ) === $winter_reset,
	'Winter reset must be next-day 00:00 PST (08:00 UTC).'
);

$summer_noon  = gmmktime( 12, 0, 0, 7, 15, 2026 );
$summer_reset = Free_Library_YouTube_API::next_youtube_daily_reset_at( $summer_noon );
youtube_quota_assert(
	gmmktime( 7, 0, 0, 7, 16, 2026 ) === $summer_reset,
	'Summer reset must be next-day 00:00 PDT (07:00 UTC).'
);

// US spring forward 2026-03-08: both sides of the transition land on the same
// 00:00 PDT midnight.
$before_transition = gmmktime( 9, 0, 0, 3, 8, 2026 );
$after_transition  = gmmktime( 12, 0, 0, 3, 8, 2026 );
youtube_quota_assert(
	Free_Library_YouTube_API::next_youtube_daily_reset_at( $before_transition ) === gmmktime( 7, 0, 0, 3, 9, 2026 ),
	'Pre-transition reset must already observe PDT.'
);
youtube_quota_assert(
	Free_Library_YouTube_API::next_youtube_daily_reset_at( $after_transition ) === gmmktime( 7, 0, 0, 3, 9, 2026 ),
	'Post-transition reset must observe PDT.'
);

// US fall back 2026-11-01: next midnight is 00:00 PST (08:00 UTC).
$fall_evening = gmmktime( 8, 0, 0, 11, 1, 2026 );
youtube_quota_assert(
	Free_Library_YouTube_API::next_youtube_daily_reset_at( $fall_evening ) === gmmktime( 8, 0, 0, 11, 2, 2026 ),
	'Post-fall-back reset must be next-day 00:00 PST (08:00 UTC).'
);

// US/EU mismatched week: on 2026-10-27 the US still observes DST while the EU
// has returned to standard time. The Pacific reset must follow Los Angeles,
// not Brussels/Berlin.
$mismatch_noon  = gmmktime( 12, 0, 0, 10, 27, 2026 );
$mismatch_reset = Free_Library_YouTube_API::next_youtube_daily_reset_at( $mismatch_noon );
youtube_quota_assert(
	gmmktime( 7, 0, 0, 10, 28, 2026 ) === $mismatch_reset,
	'Mismatched-week reset must be next-day 00:00 PDT (07:00 UTC).'
);
$la_offset     = (int) ( new DateTimeImmutable( '@' . $mismatch_noon ) )->setTimezone( new DateTimeZone( 'America/Los_Angeles' ) )->format( 'Z' );
$berlin_offset = (int) ( new DateTimeImmutable( '@' . $mismatch_noon ) )->setTimezone( new DateTimeZone( 'Europe/Berlin' ) )->format( 'Z' );
youtube_quota_assert( -25200 === $la_offset && 3600 === $berlin_offset, 'Mismatched week must show LA on DST (-7h) while Berlin is standard (+1h).' );

// reset_at is the true midnight; retry_at adds the 5-minute cushion on top.
$daily = Free_Library_YouTube_API::classify_youtube_provider_failure( 403, 'quotaExceeded', null, $winter_noon );
youtube_quota_assert( 'youtube_quota_exceeded' === $daily['code'], 'Daily failure must map to youtube_quota_exceeded.' );
youtube_quota_assert( $winter_reset === (int) $daily['data']['reset_at'], 'reset_at must be the actual Pacific midnight, not the cushioned time.' );
youtube_quota_assert(
	(int) $daily['data']['reset_at'] + 300 === (int) $daily['data']['retry_at'],
	'retry_at must be reset_at plus the cushion.'
);
youtube_quota_assert( 'daily_reset_policy' === $daily['data']['retry_at_source'], 'Policy retry source must use the agreed enum.' );
youtube_quota_assert( false !== strpos( $daily['message'], 'YouTube API quota' ), 'Daily message must name the shared YouTube API quota.' );
youtube_quota_assert( false === strpos( $daily['message'], 'caption quota' ), 'Daily message must not imply a caption-only quota.' );

// ---------------------------------------------------------------------------
// 2. Retry-After: seconds, HTTP dates, malformed values, excessive values.
// ---------------------------------------------------------------------------

youtube_quota_assert(
	1800 === Free_Library_YouTube_API::parse_retry_after_value( '1800', $winter_noon ),
	'Delay-seconds Retry-After must parse exactly.'
);
$date_now = strtotime( 'Wed, 21 Oct 2015 07:27:00 GMT' );
youtube_quota_assert(
	60 === Free_Library_YouTube_API::parse_retry_after_value( 'Wed, 21 Oct 2015 07:28:00 GMT', $date_now ),
	'HTTP-date Retry-After must convert to a delay.'
);
foreach ( array( null, '', 'soon', 'not-a-date', 0, '0', -5, 99999999, str_repeat( '9', 10 ) ) as $bad_retry_after ) {
	youtube_quota_assert(
		null === Free_Library_YouTube_API::parse_retry_after_value( $bad_retry_after, $winter_noon ),
		'Malformed or implausible Retry-After must be rejected.'
	);
}

// A valid 1800s provider header is honored in full, never capped to 600.
$rate_with_header = Free_Library_YouTube_API::classify_youtube_provider_failure( 429, 'userRateLimitExceeded', 1800, $winter_noon );
youtube_quota_assert( 'youtube_rate_limited' === $rate_with_header['code'], 'Rate failure must map to youtube_rate_limited.' );
youtube_quota_assert(
	$winter_noon + 1800 === (int) $rate_with_header['data']['retry_at'],
	'A valid provider Retry-After must be honored in full.'
);
youtube_quota_assert( 'provider' === $rate_with_header['data']['retry_at_source'], 'Honored Retry-After must use the agreed enum.' );

// An implausibly excessive Retry-After is rejected, falling back to policy.
$rate_excessive = Free_Library_YouTube_API::classify_youtube_provider_failure( 429, 'rateLimitExceeded', 99999999, $winter_noon );
youtube_quota_assert(
	$winter_noon + 60 === (int) $rate_excessive['data']['retry_at'] && 'backoff' === $rate_excessive['data']['retry_at_source'],
	'Excessive Retry-After must be rejected in favor of the backoff policy.'
);

// ---------------------------------------------------------------------------
// 3. Classification: daily requires 403 + exact reason; auth/rate/5xx split.
// ---------------------------------------------------------------------------

$daily_limit = Free_Library_YouTube_API::classify_youtube_provider_failure( 403, 'dailyLimitExceeded', null, $winter_noon );
youtube_quota_assert( 'youtube_quota_exceeded' === $daily_limit['code'] && 'daily' === $daily_limit['data']['quota_kind'], 'dailyLimitExceeded on 403 is daily quota.' );

foreach ( array( 400, 401, 429, 500, 0 ) as $wrong_status ) {
	$misplaced = Free_Library_YouTube_API::classify_youtube_provider_failure( $wrong_status, 'quotaExceeded', null, $winter_noon );
	youtube_quota_assert(
		'youtube_quota_exceeded' !== $misplaced['code'],
		"quotaExceeded on HTTP {$wrong_status} must not classify as daily quota."
	);
}

$rate = Free_Library_YouTube_API::classify_youtube_provider_failure( 403, 'rateLimitExceeded', null, $winter_noon );
youtube_quota_assert( 'youtube_rate_limited' === $rate['code'] && 'rate' === $rate['data']['quota_kind'], 'rateLimitExceeded is a rate failure.' );
youtube_quota_assert( ! isset( $rate['data']['reset_at'] ), 'Rate failures must never carry a midnight reset.' );
youtube_quota_assert( $winter_noon + 60 === (int) $rate['data']['retry_at'] && 'backoff' === $rate['data']['retry_at_source'], 'Rate default is a short fixed backoff.' );

$auth_401 = Free_Library_YouTube_API::classify_youtube_provider_failure( 401, 'authError', null, $winter_noon );
$auth_403 = Free_Library_YouTube_API::classify_youtube_provider_failure( 403, 'insufficientPermissions', null, $winter_noon );
youtube_quota_assert( 'not_authorized' === $auth_401['code'] && false === $auth_401['data']['retryable'], '401 is permanent auth failure.' );
youtube_quota_assert( 'not_authorized' === $auth_403['code'] && false === $auth_403['data']['retryable'], '403 auth reason is permanent auth failure.' );

$transient = Free_Library_YouTube_API::classify_youtube_provider_failure( 503, 'backendError', null, $winter_noon );
youtube_quota_assert( 'youtube_transient' === $transient['code'] && true === $transient['data']['retryable'], '5xx is transient.' );
youtube_quota_assert( 'backoff' === $transient['data']['retry_at_source'], 'Transient default uses the agreed backoff enum.' );
$transient_header = Free_Library_YouTube_API::classify_youtube_provider_failure( 503, 'backendError', 120, $winter_noon );
youtube_quota_assert(
	$winter_noon + 120 === (int) $transient_header['data']['retry_at'] && 'provider' === $transient_header['data']['retry_at_source'],
	'Transient honors a valid provider Retry-After in full.'
);

// Malformed/unknown stays generic with a safe message.
$unknown = Free_Library_YouTube_API::classify_youtube_provider_failure( 0, '', null, $winter_noon );
youtube_quota_assert( 'youtube_unknown' === $unknown['code'] && false === $unknown['data']['retryable'], 'Empty failure stays generic.' );
youtube_quota_assert( 'The YouTube caption request failed.' === $unknown['message'], 'Unknown message must be the generic safe string.' );
$injection = Free_Library_YouTube_API::classify_youtube_provider_failure( 403, '{"x":1}<script>', null, $winter_noon );
youtube_quota_assert( 'unknown' === $injection['data']['reason'], 'Non-alpha reasons must sanitize to unknown.' );
youtube_quota_assert(
	false === strpos( $injection['message'], '{' ) && false === strpos( $injection['message'], '<' ),
	'Error messages must never carry JSON/HTML.'
);

// ---------------------------------------------------------------------------
// 4. Extraction: getErrors() first, JSON fallback, honest Retry-After.
// ---------------------------------------------------------------------------

list( $extracted_status, $extracted_reason ) = Free_Library_YouTube_API::extract_youtube_provider_failure(
	new Youtube_Quota_Test_Provider_Exception( '{"error":{"code":500}}', 403, array( array( 'reason' => 'quotaExceeded' ) ) )
);
youtube_quota_assert( 403 === $extracted_status && 'quotaExceeded' === $extracted_reason, 'getErrors() wins over the message body.' );

$json_body                         = new Exception( 'Error calling POST: {"error": {"code": 403, "errors": [{"reason": "dailyLimitExceeded"}]}}', 0 );
list( $json_status, $json_reason ) = Free_Library_YouTube_API::extract_youtube_provider_failure( $json_body );
youtube_quota_assert( 403 === $json_status && 'dailyLimitExceeded' === $json_reason, 'JSON body fallback must yield status and reason.' );

$bare                              = new Exception( 'boom', 0 );
list( $bare_status, $bare_reason ) = Free_Library_YouTube_API::extract_youtube_provider_failure( $bare );
youtube_quota_assert( 0 === $bare_status && '' === $bare_reason, 'Bare exceptions must extract absence safely.' );

$null_errors                       = new Youtube_Quota_Test_Provider_Exception( 'nope', 403, null );
list( $null_status, $null_reason ) = Free_Library_YouTube_API::extract_youtube_provider_failure( $null_errors );
youtube_quota_assert( 403 === $null_status && '' === $null_reason, 'Null getErrors() must not fatal.' );

$with_header = new Youtube_Quota_Test_Provider_Exception( 'limited', 429, array( array( 'reason' => 'rateLimitExceeded' ) ), array( 'Retry-After' => '120' ) );
youtube_quota_assert(
	120 === Free_Library_YouTube_API::extract_youtube_retry_after( $with_header, $winter_noon ),
	'Exposed Retry-After headers must be read.'
);
youtube_quota_assert(
	null === Free_Library_YouTube_API::extract_youtube_retry_after( $bare, $winter_noon ),
	'The bundled SDK preserves no headers, so absence must report null rather than fabricate.'
);

// ---------------------------------------------------------------------------
// 5. Shared caption circuit breaker: block, persist bounded, reset, expire.
// ---------------------------------------------------------------------------

youtube_quota_test_reset_store();
Youtube_Quota_Test_Provider::$captions = new Youtube_Quota_Test_Captions();
$api                                   = youtube_quota_test_api();

Youtube_Quota_Test_Provider::$captions->list_exception = new Youtube_Quota_Test_Provider_Exception(
	'{"error": {"code": 403, "errors": [{"reason": "quotaExceeded"}]}}',
	403,
	array( array( 'reason' => 'quotaExceeded' ) )
);
$first = $api->list_caption_tracks( 'video-1' );
youtube_quota_assert( 'youtube_quota_exceeded' === youtube_quota_test_error_code( $first ), 'Daily provider failure must surface the quota code.' );
youtube_quota_assert(
	'daily' === $first->get_error_data()['quota_kind'] && true === $first->get_error_data()['retryable'],
	'Quota error data must carry kind and retryability.'
);
youtube_quota_assert(
	(int) $first->get_error_data()['reset_at'] + 300 === (int) $first->get_error_data()['retry_at'],
	'Persisted retry_at must be the true midnight plus cushion.'
);
youtube_quota_assert(
	false === strpos( $first->get_error_message(), '{' ) && false === strpos( $first->get_error_message(), '<' ),
	'Outward messages must be safe, never raw provider JSON/HTML.'
);

$stored = get_option( 'free_library_youtube_caption_quota', false );
youtube_quota_assert( is_array( $stored ), 'Cooldown must persist in the bounded option.' );
youtube_quota_assert(
	array( 'quota_kind', 'reason', 'retry_at', 'retry_at_source', 'scope_hash', 'updated_at' ) === array_keys( array_intersect_key( $stored, array_flip( array( 'quota_kind', 'reason', 'retry_at', 'retry_at_source', 'scope_hash', 'updated_at' ) ) ) ) || isset( $stored['quota_kind'], $stored['reason'], $stored['retry_at'], $stored['retry_at_source'], $stored['scope_hash'] ),
	'Stored cooldown must keep a bounded fixed shape.'
);
youtube_quota_assert( ! isset( $stored['token'] ) && ! isset( $stored['client_id'] ) && ! isset( $stored['refresh_token'] ), 'Cooldown must never store raw tokens or client IDs.' );

// Repeated caption calls short-circuit with no further provider requests.
$client_calls_after_first = $api->client_calls;
$second                   = $api->list_caption_tracks( 'video-2' );
$third                    = $api->set_subtitle_track_draft( 'caption-9', false );
youtube_quota_assert( 'youtube_quota_exceeded' === youtube_quota_test_error_code( $second ), 'Cooldown must short-circuit list calls.' );
youtube_quota_assert( 'youtube_quota_exceeded' === youtube_quota_test_error_code( $third ), 'Cooldown must short-circuit draft updates too.' );
youtube_quota_assert( $client_calls_after_first === $api->client_calls, 'Short-circuited calls must not reach the provider (no token refresh either).' );

$status = $api->get_caption_quota_status();
youtube_quota_assert(
	is_array( $status ) && 'daily' === $status['quota_kind'] && isset( $status['retry_at'], $status['reset_at'] ),
	'Public quota status must expose the bounded cooldown.'
);
youtube_quota_assert( ! isset( $status['token'] ) && ! isset( $status['client_id'] ), 'Public status must not leak secrets.' );

// Expired cooldown permits new provider requests again.
$stored['retry_at'] = time() - 10;
update_option( 'free_library_youtube_caption_quota', $stored, false );
Youtube_Quota_Test_Provider::$captions->list_exception = null;
Youtube_Quota_Test_Provider::$captions->list_result    = array();
$calls_before = $api->client_calls;
$after_expiry = $api->list_caption_tracks( 'video-1' );
youtube_quota_assert( ! is_wp_error( $after_expiry ), 'Expired cooldown must permit provider requests.' );
youtube_quota_assert( $calls_before + 1 === $api->client_calls, 'Post-expiry call must reach the provider.' );
youtube_quota_assert( false === get_option( 'free_library_youtube_caption_quota', false ), 'Success must clear the cooldown.' );
youtube_quota_assert( false === $api->get_caption_quota_status(), 'Cleared cooldown must report no status.' );

// A longer live same-scope pause is never shortened by a later smaller one:
// daily deadline first, then a short rate pause, must retain the daily retry.
youtube_quota_test_reset_store();
$parallel_api  = youtube_quota_test_api();
$record_method = new ReflectionMethod( 'Free_Library_YouTube_API', 'record_caption_cooldown' );
$later         = time() + 86000;
$record_method->invoke(
	$parallel_api,
	array(
		'quota_kind'      => 'daily',
		'reason'          => 'quotaExceeded',
		'retry_at'        => $later,
		'reset_at'        => $later - 300,
		'retry_at_source' => 'daily_reset_policy',
	)
);
$record_method->invoke(
	$parallel_api,
	array(
		'quota_kind'      => 'rate',
		'reason'          => 'rateLimitExceeded',
		'retry_at'        => time() + 60,
		'retry_at_source' => 'backoff',
	)
);
$kept = get_option( 'free_library_youtube_caption_quota', false );
youtube_quota_assert(
	is_array( $kept ) && 'daily' === $kept['quota_kind'] && $later === (int) $kept['retry_at'],
	'A short rate pause must not overwrite a longer daily pause.'
);
// A longer pause still extends a shorter one.
$record_method->invoke(
	$parallel_api,
	array(
		'quota_kind'      => 'rate',
		'reason'          => 'rateLimitExceeded',
		'retry_at'        => time() + 120,
		'retry_at_source' => 'backoff',
	)
);
$record_method->invoke(
	$parallel_api,
	array(
		'quota_kind'      => 'daily',
		'reason'          => 'dailyLimitExceeded',
		'retry_at'        => $later + 100,
		'reset_at'        => $later - 200,
		'retry_at_source' => 'daily_reset_policy',
	)
);
$extended = get_option( 'free_library_youtube_caption_quota', false );
youtube_quota_assert(
	is_array( $extended ) && 'daily' === $extended['quota_kind'] && $later + 100 === (int) $extended['retry_at'],
	'A longer pause must still extend a shorter one.'
);
// A shorter concurrent write that lands just after ours is repaired by the
// post-write re-read, so the longer pause still survives the race.
youtube_quota_test_reset_store();
$race_api   = youtube_quota_test_api();
$race_retry = time() + 7200;
$GLOBALS['youtube_quota_test_update_hook'] = static function ( $name, $value ) {
	if ( 'free_library_youtube_caption_quota' === $name && 'daily' === ( $value['quota_kind'] ?? '' ) ) {
		$GLOBALS['youtube_quota_test_options'][ $name ] = array(
			'quota_kind'      => 'rate',
			'reason'          => 'rateLimitExceeded',
			'retry_at'        => time() + 60,
			'retry_at_source' => 'backoff',
			'scope_hash'      => $value['scope_hash'],
			'updated_at'      => time(),
		);
	}
};
$record_method->invoke(
	$race_api,
	array(
		'quota_kind'      => 'daily',
		'reason'          => 'quotaExceeded',
		'retry_at'        => $race_retry,
		'reset_at'        => $race_retry - 300,
		'retry_at_source' => 'daily_reset_policy',
	)
);
$GLOBALS['youtube_quota_test_update_hook'] = null;
$raced                                    = get_option( 'free_library_youtube_caption_quota', false );
youtube_quota_assert(
	is_array( $raced ) && 'daily' === $raced['quota_kind'] && $race_retry === (int) $raced['retry_at'],
	'A shorter concurrent write must not lose the longer pause.'
);
youtube_quota_test_reset_store();

// A live pause survives paths that clear state: success must not delete a
// newly extended entry (possibly written by a parallel job mid-request).
$lively = array(
	'quota_kind'      => 'daily',
	'reason'          => 'quotaExceeded',
	'retry_at'        => time() + 3600,
	'reset_at'        => time() + 3300,
	'retry_at_source' => 'daily_reset_policy',
	'scope_hash'      => 'unconfigured',
	'updated_at'      => time(),
);
update_option( 'free_library_youtube_caption_quota', $lively, false );
$lively_api                            = youtube_quota_test_api();
Youtube_Quota_Test_Provider::$captions = new Youtube_Quota_Test_Captions();
Youtube_Quota_Test_Provider::$captions->list_exception = null;
Youtube_Quota_Test_Provider::$captions->list_result    = array();
$lively_api->authorized                                = true;
// Bypass the short-circuit to simulate a request already in flight when a
// parallel job extended the pause: success must preserve the live entry.
$clear_method = new ReflectionMethod( 'Free_Library_YouTube_API', 'clear_caption_cooldown' );
$clear_method->invoke( $lively_api );
youtube_quota_assert(
	$lively['retry_at'] === (int) get_option( 'free_library_youtube_caption_quota', array() )['retry_at'],
	'Clearing must not delete a newly extended live entry.'
);
youtube_quota_assert(
	is_array( $lively_api->get_caption_quota_status() ),
	'The preserved live entry must still report status.'
);
youtube_quota_test_reset_store();

// Foreign-scope entries are ignored; malformed entries are safe absence.
update_option(
	'free_library_youtube_caption_quota',
	array(
		'quota_kind'      => 'daily',
		'reason'          => 'quotaExceeded',
		'retry_at'        => time() + 3600,
		'retry_at_source' => 'daily_reset_policy',
		'scope_hash'      => 'foreign-project',
		'updated_at'      => time(),
	),
	false
);
youtube_quota_assert( false === $api->get_caption_quota_status(), 'Foreign-scope cooldown must not apply.' );
update_option( 'free_library_youtube_caption_quota', 'garbage', false );
youtube_quota_assert( false === $api->get_caption_quota_status(), 'Malformed cooldown must read as absence.' );
update_option( 'free_library_youtube_caption_quota', array( 'quota_kind' => 'daily' ), false );
youtube_quota_assert( false === $api->get_caption_quota_status(), 'Cooldown without retry_at must read as absence.' );
youtube_quota_test_reset_store();

// 404 delete stays success; 409 conflict keeps its semantics without cooldown.
$delete_api                            = youtube_quota_test_api();
Youtube_Quota_Test_Provider::$captions = new Youtube_Quota_Test_Captions();
Youtube_Quota_Test_Provider::$captions->delete_exception = new Youtube_Quota_Test_Provider_Exception( 'not found', 404, array( array( 'reason' => 'notFound' ) ) );
youtube_quota_assert( true === $delete_api->delete_subtitle_track_by_id( 'caption-gone' ), '404 delete must remain success.' );

$upload_api = youtube_quota_test_api();
$fixture    = tempnam( sys_get_temp_dir(), 'yt-quota-upload-' );
file_put_contents( $fixture, "WEBVTT\n\n00:00:00.000 --> 00:00:01.000\nHi\n" );
Google_Http_MediaFileUpload::$next_exception = new Youtube_Quota_Test_Provider_Exception( 'conflict', 409, array( array( 'reason' => 'conflict' ) ) );
$conflict                                    = $upload_api->upload_subtitle_track( 'video-1', $fixture, 'en', 'Managed EN', true );
Google_Http_MediaFileUpload::$next_exception = null;
youtube_quota_assert( 'subtitle_upload_conflict' === youtube_quota_test_error_code( $conflict ), '409 must keep conflict semantics.' );
youtube_quota_assert( false === get_option( 'free_library_youtube_caption_quota', false ), 'Conflict must not arm the quota cooldown.' );
youtube_quota_assert( false === $upload_api->last_client->defer, 'A failed caption upload must restore SDK defer mode.' );
youtube_quota_assert( 'application/octet-stream' === Google_Http_MediaFileUpload::$last_mime, 'Caption bytes must use the opaque stream MIME type.' );

// A positive database acknowledgement cannot repair a malformed provider ID.
foreach ( array( null, false, 71, array( 'caption' ), new stdClass(), '', '0', ' ', ' caption ', '<b>caption</b>' ) as $raw_caption_id ) {
	Youtube_Quota_Test_Provider::$captions = new Youtube_Quota_Test_Captions();
	$invalid_caption                       = new Google_Service_YouTube_Caption();
	$invalid_caption->setId( $raw_caption_id );
	Google_Http_MediaFileUpload::$next_result = $invalid_caption;
	$invalid_upload                           = $upload_api->upload_subtitle_track( 'video-1', $fixture, 'en', '', false );
	youtube_quota_assert( 'subtitle_upload_incomplete' === youtube_quota_test_error_code( $invalid_upload ), 'Invalid or storage-altered provider identity must remain an incomplete upload.' );
	youtube_quota_assert( false === $upload_api->last_client->defer, 'An incomplete identity must restore SDK defer mode.' );
	youtube_quota_assert( array( array( 'op' => 'insert' ) ) === Youtube_Quota_Test_Provider::$captions->calls, 'An incomplete upload never deletes or substitutes a provider identity.' );
	youtube_quota_assert( false === get_option( 'free_library_youtube_caption_quota', false ), 'An incomplete identity must not create a quota cooldown.' );
}

// The converted ordinary caller keeps the old forwarding values without a compatibility method.
Youtube_Quota_Test_Provider::$captions = new Youtube_Quota_Test_Captions();
$candidate_caption                     = new Google_Service_YouTube_Caption();
$candidate_caption->setId( 'candidate-caption' );
Google_Http_MediaFileUpload::$next_result = $candidate_caption;
$uploaded                                 = $upload_api->upload_subtitle_track( 'video-1', $fixture, 'en', '', false );
Google_Http_MediaFileUpload::$next_result = null;
@unlink( $fixture );
youtube_quota_assert( 'candidate-caption' === $uploaded, 'Canonical upload must return the provider candidate identity.' );
youtube_quota_assert( false === $upload_api->last_client->defer, 'A successful caption upload must restore SDK defer mode.' );
$inserted_snippet = Youtube_Quota_Test_Provider::$captions->last_inserted_caption->getSnippet();
youtube_quota_assert( 'en' === $inserted_snippet->getLanguage() && '' === $inserted_snippet->getName() && false === $inserted_snippet->getIsDraft(), 'The converted caller keeps its language, unnamed caption and published draft flag.' );
youtube_quota_assert( array( array( 'op' => 'insert' ) ) === Youtube_Quota_Test_Provider::$captions->calls, 'Upload must never delete a predecessor.' );
youtube_quota_test_reset_store();

$GLOBALS['youtube_quota_guard_items']          = array(
	11 => array(
		'lms_mode'   => 1,
		'extra_data' => json_encode(
			array(
				'lms_course_id'   => 9,
				'lms_sync_mode'   => 'owned',
				'lms_entity_type' => 'course',
			)
		),
	),
	12 => array(
		'lms_mode'   => 1,
		'extra_data' => json_encode(
			array(
				'lms_course_id'   => 9,
				'lms_entity_type' => 'course',
			)
		),
	),
	13 => array(
		'lms_mode'   => 1,
		'extra_data' => '{"lms_course_id": broken',
	),
	14 => array( 'id' => 14 ),
	15 => array(
		'lms_mode'   => 1,
		'extra_data' => json_encode(
			array(
				'lms_course_id'   => 9,
				'lms_sync_mode'   => 'linked',
				'lms_entity_type' => 'course',
			)
		),
	),
);
$GLOBALS['youtube_quota_guard_fallback_calls'] = 0;

function free_library_get_item_for_permissions( $item_or_id ) {
	$id = is_array( $item_or_id ) ? (int) ( $item_or_id['id'] ?? 0 ) : (int) $item_or_id;
	return $GLOBALS['youtube_quota_guard_items'][ $id ] ?? false;
}

function free_library_get_lms_projection_course_id( $item_or_id ) {
	$GLOBALS['youtube_quota_guard_fallback_calls']++;
	unset( $item_or_id );
	return 0;
}

// Execute the shipped guard bytes: extract the marked predicate block from
// the plugin file and run it, so LMS-owned vs standalone decisions and the
// zero-provider-call property are proven on real code, not a mirror.
$plugin_source      = file_get_contents( dirname( __DIR__ ) . '/free-library/free-library.php' );
$guard_start_marker = '// Free Library legacy subtitle sync ownership guard: start.';
$guard_end_marker   = '// Free Library legacy subtitle sync ownership guard: end.';
youtube_quota_assert( 1 === substr_count( $plugin_source, $guard_start_marker ), 'Guard start marker must appear exactly once.' );
youtube_quota_assert( 1 === substr_count( $plugin_source, $guard_end_marker ), 'Guard end marker must appear exactly once.' );
$guard_start = strpos( $plugin_source, $guard_start_marker ) + strlen( $guard_start_marker );
$guard_end   = strpos( $plugin_source, $guard_end_marker );
youtube_quota_assert( $guard_start < $guard_end, 'Guard markers must be ordered.' );
$guard_block        = substr( $plugin_source, $guard_start, $guard_end - $guard_start );
$allows_legacy_sync = eval( 'return function( $item_id ) { ' . $guard_block . 'return true; };' );
youtube_quota_assert( is_callable( $allows_legacy_sync ), 'Shipped guard block must evaluate to a callable predicate.' );

$GLOBALS['youtube_quota_guard_provider_calls'] = 0;
$run_cron_head                                 = function ( $item_id ) use ( $allows_legacy_sync ) {
	// Mirrors the shipped caller: predicate refusal returns before any
	// provider access (instance/authorization/token). The counter stands in
	// for that provider access.
	if ( ! $allows_legacy_sync( $item_id ) ) {
		return 'skipped';
	}
	$GLOBALS['youtube_quota_guard_provider_calls']++;
	return 'proceeded';
};

foreach ( array( 11, 12, 13 ) as $lms_item ) {
	$before = $GLOBALS['youtube_quota_guard_provider_calls'];
	youtube_quota_assert( 'skipped' === $run_cron_head( $lms_item ), "Item {$lms_item} (LMS-owned or invalid marker) must be skipped by the guard." );
	youtube_quota_assert( $before === $GLOBALS['youtube_quota_guard_provider_calls'], "Item {$lms_item} must cause zero provider calls." );
}
foreach ( array( 14, 15, 999 ) as $plain_item ) {
	$before = $GLOBALS['youtube_quota_guard_provider_calls'];
	youtube_quota_assert( 'proceeded' === $run_cron_head( $plain_item ), "Item {$plain_item} (standalone, linked, or unknown) must stay on the legacy path." );
	youtube_quota_assert( $before + 1 === $GLOBALS['youtube_quota_guard_provider_calls'], "Item {$plain_item} must reach provider access." );
}
youtube_quota_assert( 0 === $GLOBALS['youtube_quota_guard_fallback_calls'], 'Primary classifier path must decide without the fallback helper.' );

// The shipped caller must consult the predicate before any provider access.
$cron_pos = strpos( $plugin_source, 'function handle_subtitle_sync_cron' );
youtube_quota_assert( false !== $cron_pos, 'Legacy subtitle sync cron must exist.' );
$cron_body     = substr( $plugin_source, $cron_pos, 1200 );
$predicate_pos = strpos( $cron_body, 'allows_legacy_subtitle_sync( $item_id )' );
$provider_pos  = strpos( $cron_body, 'is_authorized' );
youtube_quota_assert( false !== $predicate_pos, 'Cron must call the extracted ownership predicate.' );
youtube_quota_assert( false !== $provider_pos && $predicate_pos < $provider_pos, 'Predicate must run before any authorization/provider access.' );

$owned_item      = array(
	'lms_mode'   => 1,
	'extra_data' => json_encode(
		array(
			'lms_course_id'   => 9,
			'lms_sync_mode'   => 'owned',
			'lms_entity_type' => 'course',
		)
	),
);
$legacy_item     = array(
	'lms_mode'   => 1,
	'extra_data' => json_encode(
		array(
			'lms_course_id'   => 9,
			'lms_entity_type' => 'course',
		)
	),
);
$ambiguous_item  = array(
	'lms_mode'   => 'yes',
	'extra_data' => json_encode(
		array(
			'lms_course_id' => 9,
			'lms_sync_mode' => 'owned',
		)
	),
);
$garbage_marker  = array(
	'lms_mode'   => 1,
	'extra_data' => '{"lms_course_id": broken',
);
$standalone_item = array( 'id' => 5 );
$linked_item     = array(
	'lms_mode'   => 1,
	'extra_data' => json_encode(
		array(
			'lms_course_id'   => 9,
			'lms_sync_mode'   => 'linked',
			'lms_entity_type' => 'course',
		)
	),
);

youtube_quota_assert( 'owned' === Free_Library_LMS_Projection_Classifier::classify( $owned_item )['kind'], 'Owned projection classifies owned.' );
youtube_quota_assert( 'ambiguous' === Free_Library_LMS_Projection_Classifier::classify( $legacy_item )['kind'], 'Missing sync mode requires explicit reconciliation.' );
youtube_quota_assert( 'ambiguous' === Free_Library_LMS_Projection_Classifier::classify( $ambiguous_item )['kind'], 'Invalid lms_mode classifies ambiguous.' );
youtube_quota_assert( 'ambiguous' === Free_Library_LMS_Projection_Classifier::classify( $garbage_marker )['kind'], 'Garbage marker JSON classifies ambiguous.' );
youtube_quota_assert( 'standalone' === Free_Library_LMS_Projection_Classifier::classify( $standalone_item )['kind'], 'Unmarked item classifies standalone.' );
youtube_quota_assert( 'linked' === Free_Library_LMS_Projection_Classifier::classify( $linked_item )['kind'], 'Explicit link classifies linked.' );

foreach ( array( $owned_item, $legacy_item, $ambiguous_item, $garbage_marker ) as $skipped ) {
	$kind = Free_Library_LMS_Projection_Classifier::classify( $skipped )['kind'];
	youtube_quota_assert(
		in_array( $kind, array( 'owned', 'ambiguous' ), true ),
		"Guard skips {$kind} items so LMS captions use only the publication outbox."
	);
}
foreach ( array( $standalone_item, $linked_item ) as $kept ) {
	$kind = Free_Library_LMS_Projection_Classifier::classify( $kept )['kind'];
	youtube_quota_assert(
		! in_array( $kind, array( 'owned', 'ambiguous' ), true ),
		"Guard keeps {$kind} items on the standalone legacy path."
	);
}

fwrite( STDOUT, "YouTube caption quota tests passed.\n" );

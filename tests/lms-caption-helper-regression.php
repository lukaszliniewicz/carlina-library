<?php
/**
 * Stateless LMS caption format and provider helpers keep their contracts.
 *
 * @package FreeLibraryTests
 */

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );

final class WP_Error {
	/**
	 * Error code.
	 *
	 * @var string
	 */
	private string $code;
	/**
	 * Error message.
	 *
	 * @var string
	 */
	private string $message;
	/**
	 * Error data.
	 *
	 * @var mixed
	 */
	private mixed $data;
	public function __construct( string $code = '', string $message = '', mixed $data = array() ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
	}
	public function get_error_code(): string {
		return $this->code;
	}
	public function get_error_message(): string {
		return $this->message;
	}
	public function get_error_data() {
		return $this->data;
	}
}

final class Free_Library_YouTube_API {
	/**
	 * Last classifier observation.
	 *
	 * @var array{0:int,1:string}|null
	 */
	public static ?array $classified = null;
	public static function classify_youtube_provider_failure( int $status, string $reason ): array {
		self::$classified = array( $status, $reason );
		return array(
			'code'    => 'youtube_quota_observed',
			'message' => 'Observed provider classification.',
			'data'    => array(
				'provider' => 'youtube',
				'reason'   => $reason,
				'status'   => $status,
			),
		);
	}
}

require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-lms-projection-service.php';

function lms_caption_helper_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "LMS caption helper regression failed: {$message}\n" );
		exit( 1 );
	}
}

$max = Free_Library_LMS_Caption_WebVTT::max_cue_end_ms( "WEBVTT\n\n00:00:01.000 --> 00:00:02.500\nHello\n\n00:03.000 --> 00:03.500\nSecond" );
lms_caption_helper_assert( 3500 === $max, 'The WebVTT helper returns the maximum cue end in milliseconds.' );
$bom_max = Free_Library_LMS_Caption_WebVTT::max_cue_end_ms( "\xEF\xBB\xBFWEBVTT\n\n00:00:01.000 --> 00:00:02.000\nHello" );
lms_caption_helper_assert( 2000 === $bom_max, 'A UTF-8 BOM does not hide valid WebVTT timing from the primary duration parser.' );
$bad_vtt = Free_Library_LMS_Caption_WebVTT::max_cue_end_ms( "WEBVTT\n\nnot a cue\n" );
lms_caption_helper_assert( $bad_vtt instanceof WP_Error && 'caption_timeline_evidence_invalid' === $bad_vtt->get_error_code() && array( 'status' => 409 ) === $bad_vtt->get_error_data(), 'Malformed WebVTT fails closed with the existing timing error.' );

$valid_hash = str_repeat( 'a', 64 );
$stored     = str_repeat( 'b', 64 );
lms_caption_helper_assert( $valid_hash === Free_Library_LMS_Caption_WebVTT::content_hash( array( 'source_hash' => $valid_hash ), array( 'source_hash' => $valid_hash ) ), 'A matching canonical subtitle digest resolves unchanged.' );
$changed = Free_Library_LMS_Caption_WebVTT::content_hash( array( 'source_hash' => $valid_hash ), array( 'source_hash' => $stored ) );
lms_caption_helper_assert( $changed instanceof WP_Error && 'library_projection_caption_source_changed' === $changed->get_error_code(), 'A changed canonical subtitle digest remains a source-changed refusal.' );
$legacy = Free_Library_LMS_Caption_WebVTT::content_hash( array(), array( 'source_hash' => '' ) );
lms_caption_helper_assert( $legacy instanceof WP_Error && 'library_projection_caption_version_legacy' === $legacy->get_error_code(), 'A subtitle without a canonical digest remains a legacy refusal.' );
$choice = Free_Library_LMS_Caption_WebVTT::choice_digest( array(), array( 'source_hash' => $stored ) );
lms_caption_helper_assert( $stored === $choice, 'An optional deferred choice retains its stored digest.' );
$missing_choice = Free_Library_LMS_Caption_WebVTT::choice_digest( array(), null );
lms_caption_helper_assert( $missing_choice instanceof WP_Error && 'library_projection_deferred_delivery_unavailable' === $missing_choice->get_error_code(), 'A deferred choice without verifiable digest stays unavailable.' );

$quota = Free_Library_LMS_Caption_Provider::normalize_error( new WP_Error( 'quotaExceeded', 'Daily limit exceeded', array( 'status' => 403 ) ) );
lms_caption_helper_assert( 'youtube_quota_observed' === $quota->get_error_code() && array( 403, 'quotaExceeded' ) === Free_Library_YouTube_API::$classified, 'Known quota failures still pass through the optional adapter classifier.' );
$auth = Free_Library_LMS_Caption_Provider::normalize_error( new WP_Error( 'not_authorized', 'Account disabled by provider' ) );
lms_caption_helper_assert( 'youtube' === ( $auth->get_error_data()['provider'] ?? null ) && 'auth' === ( $auth->get_error_data()['reason'] ?? null ) && 'permanent' === ( $auth->get_error_data()['auth_kind'] ?? null ), 'Legacy authorization failures retain the permanent/stale auth classification.' );
lms_caption_helper_assert( Free_Library_LMS_Caption_Provider::conflict( new WP_Error( 'provider_conflict', 'Conflict', array( 'status' => 409 ) ) ), 'A provider conflict status remains recognized.' );
lms_caption_helper_assert( Free_Library_LMS_Caption_Provider::not_found( new WP_Error( 'not_found', 'Missing', array( 'status' => 404 ) ) ), 'A provider not-found status remains recognized.' );
$youtube_stub = new class() {
	public function get_authorization_error_message(): string {
		return 'Account deleted';
	}
	public function is_authorized(): bool {
		return false;
	}
};
$youtube_error = Free_Library_LMS_Caption_Provider::auth_error( $youtube_stub );
lms_caption_helper_assert( 'library_projection_youtube_unavailable' === $youtube_error->get_error_code() && 'permanent' === ( $youtube_error->get_error_data()['auth_kind'] ?? null ), 'Structured authorization failures retain their existing provider envelope.' );

fwrite( STDOUT, "LMS caption helper regression passed.\n" );

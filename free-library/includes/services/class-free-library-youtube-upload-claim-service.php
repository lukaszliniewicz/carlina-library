<?php
/**
 * Frozen-intent verification and guarded YouTube staged-upload claims.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Claim one staged YouTube upload through its existing native authority checks.
 *
 * The controller retains request parsing, current LMS context and canonical REST
 * mapping. Provider attestation never grants deletion ownership or byte proof.
 */
class Free_Library_YouTube_Upload_Claim_Service {
	/**
	 * Existing controller-owned staged-claim authority helper.
	 *
	 * @var callable
	 */
	private $assert_staged_lms_claim;

	/**
	 * Retain the fixed staged-claim authority callback without invoking it.
	 *
	 * @param callable $assert_staged_lms_claim Existing controller-owned claim helper.
	 */
	public function __construct( callable $assert_staged_lms_claim ) {
		$this->assert_staged_lms_claim = $assert_staged_lms_claim;
	}

	/**
	 * Verify frozen intent and claim the exact staged canonical row.
	 *
	 * @param int                      $version_id Parsed canonical version identifier.
	 * @param string                   $provider_ref Sanitized YouTube video identifier.
	 * @param array<string,mixed>|null $lms_context Original admitted LMS preflight result.
	 * @param int                      $admitted_actor Original admitted WordPress actor.
	 * @param callable():mixed         $revalidate Native current-context revalidation callback.
	 * @return array<string,mixed>|WP_Error Raw canonical row or original finite refusal.
	 */
	public function claim( $version_id, $provider_ref, $lms_context, $admitted_actor, callable $revalidate ) {
		global $wpdb;
		$versions_table = Free_Library_Database::instance()->get_table_name( 'item_versions' );
		$version        = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE id = %d',
				$versions_table,
				$version_id
			)
		);
		if ( ! empty( $wpdb->last_error ) ) {
			return new WP_Error( 'provider_claim_failed', __( 'The staged upload could not be read reliably.', 'free-library' ), array( 'status' => 503 ) );
		}
		if ( ! $version ) {
			return new WP_Error( 'library_version_not_found', __( 'The staged Library version does not exist.', 'free-library' ), array( 'status' => 404 ) );
		}
		$claim = call_user_func( $this->assert_staged_lms_claim, $version, $lms_context, 'youtube' );
		if ( is_wp_error( $claim ) ) {
			return $claim;
		}

		$actor       = (int) get_current_user_id();
		$driver      = $wpdb;
		$preimage    = (array) $version;
		$metadata    = json_decode( (string) ( $version->source_metadata ?? '' ), true );
		$claim_actor = (int) ( $metadata['lms_upload_claim']['claimed_by_user_id'] ?? 0 );
		if ( $actor < 1 || $actor !== $admitted_actor || (int) $version->author_id !== $actor || $claim_actor !== $actor ) {
			return new WP_Error( 'lms_upload_claim_mismatch', __( 'The upload claim belongs to a different principal.', 'free-library' ), array( 'status' => 409 ) );
		}
		if ( 'ready' === $version->readiness_status ) {
			if ( $provider_ref !== $version->source_value ) {
				return new WP_Error( 'youtube_upload_rebind_forbidden', __( 'A ready upload cannot be rebound to another video.', 'free-library' ), array( 'status' => 409 ) );
			}
			return $preimage;
		}
		$intent = $metadata['youtube_upload_intent'] ?? null;
		if ( 'pending' !== $version->readiness_status || '' !== $version->source_value || ! is_array( $intent ) || ! is_string( $intent['channel_id'] ?? null ) || ! preg_match( '/^UC[A-Za-z0-9_-]{22}$/', $intent['channel_id'] ) || ! in_array( $intent['privacy_status'] ?? null, array( 'public', 'private', 'unlisted' ), true ) ) {
			return new WP_Error( 'youtube_upload_intent_unavailable', __( 'This pending upload has no usable frozen channel and privacy intent; start a new upload.', 'free-library' ), array( 'status' => 409 ) );
		}
		$youtube    = Free_Library_YouTube_API::instance();
		$channel_id = $youtube->get_authenticated_channel_id();
		if ( is_wp_error( $channel_id ) ) {
			return $channel_id;
		}
		if ( $channel_id !== $intent['channel_id'] ) {
			return new WP_Error( 'youtube_upload_channel_mismatch', __( 'YouTube authorization no longer matches the frozen upload channel.', 'free-library' ), array( 'status' => 409 ) );
		}
		$descriptor = $youtube->get_uploaded_video_descriptor( $provider_ref );
		if ( is_wp_error( $descriptor ) ) {
			return $descriptor;
		}
		$attestation = $this->verify_youtube_upload_descriptor( $descriptor, $intent, $provider_ref );
		if ( is_wp_error( $attestation ) ) {
			return $attestation;
		}
		// Remote reads can outlive the actor, revision, gateway or staged row.
		$fresh_context = $revalidate();
		if ( is_wp_error( $fresh_context ) ) {
			return $fresh_context;
		}
		if ( $driver !== $wpdb || (int) get_current_user_id() !== $actor || $fresh_context !== $lms_context ) {
			return new WP_Error( 'youtube_upload_claim_stale', __( 'Upload authority changed during provider verification; retry.', 'free-library' ), array( 'status' => 409 ) );
		}
		$fresh = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $versions_table, $version_id ) );
		if ( ! empty( $wpdb->last_error ) || ! $fresh || (array) $fresh !== $preimage || $driver !== $wpdb || (int) get_current_user_id() !== $actor ) {
			return new WP_Error( 'youtube_upload_claim_stale', __( 'The staged upload changed during provider verification; retry.', 'free-library' ), array( 'status' => 409 ) );
		}
		$metadata['upload_state']               = 'ready';
		$metadata['provider_ownership']         = 'verified_channel_non_managed';
		$metadata['youtube_upload_attestation'] = $attestation;
		$changes                                = array(
			'source_value'        => $provider_ref,
			'readiness_status'    => 'ready',
			'playback_compatible' => 1,
			'provider_managed'    => 0,
			'source_hash'         => hash( 'sha256', 'youtube:' . $provider_ref ),
			'source_metadata'     => wp_json_encode( $metadata, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
		);
		// All persisted preimage cells fence concurrent staging changes. No
		// provider verification grants deletion ownership or source-byte proof.
		if ( ! is_string( $changes['source_metadata'] ) ) {
			return new WP_Error( 'provider_claim_failed', __( 'The provider attestation could not be encoded.', 'free-library' ), array( 'status' => 500 ) );
		}
		$set       = array();
		$where     = array();
		$arguments = array( $versions_table );
		foreach ( $changes as $column => $value ) {
			$set[]       = '%i = %s';
			$arguments[] = $column;
			$arguments[] = (string) $value;
		}
		foreach ( $preimage as $column => $value ) {
			$arguments[] = $column;
			if ( null === $value ) {
				$where[] = '%i IS NULL';
			} else {
				// Byte equality matters for case-sensitive provider IDs and JSON.
				$where[]     = 'BINARY %i = BINARY %s';
				$arguments[] = (string) $value;
			}
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Both fragments contain only fixed placeholders; every identifier and value is in the prepared arguments.
		$updated = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET ' . implode( ', ', $set ) . ' WHERE ' . implode( ' AND ', $where ), $arguments ) );
		if ( 1 !== $updated || ! empty( $wpdb->last_error ) || $driver !== $wpdb || (int) get_current_user_id() !== $actor ) {
			return new WP_Error( 'provider_claim_failed', __( 'The guarded provider claim was not acknowledged; retain the upload and retry.', 'free-library' ), array( 'status' => 409 ) );
		}
		$persisted = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $versions_table, $version_id ) );
		if ( ! empty( $wpdb->last_error ) || ! $persisted || $driver !== $wpdb || (int) get_current_user_id() !== $actor ) {
			return new WP_Error( 'provider_claim_failed', __( 'The saved provider identity could not be verified; retain the upload and retry.', 'free-library' ), array( 'status' => 503 ) );
		}
		foreach ( array_merge( $preimage, $changes ) as $field => $expected ) {
			$actual = $persisted->$field ?? null;
			if ( null === $expected ? null !== $actual : (string) $actual !== (string) $expected ) {
				return new WP_Error( 'provider_claim_failed', __( 'The saved provider identity changed; retain the upload and retry.', 'free-library' ), array( 'status' => 409 ) );
			}
		}
		return (array) $persisted;
	}

	/**
	 * Admit only explicit matching owner evidence for frozen upload intent.
	 *
	 * @param array<string,mixed> $video Allowlisted provider descriptor.
	 * @param array<string,mixed> $intent Frozen channel and privacy intent.
	 * @param string              $video_id Requested exact video ID.
	 * @return array<string,mixed>|WP_Error Allowlisted non-managed attestation.
	 */
	private function verify_youtube_upload_descriptor( array $video, array $intent, string $video_id ) {
		if ( ( $video['video_id'] ?? null ) !== $video_id || ( $video['channel_id'] ?? null ) !== $intent['channel_id'] || ( $video['privacy_status'] ?? null ) !== $intent['privacy_status'] || true !== ( $video['embeddable'] ?? null ) ) {
			return new WP_Error( 'youtube_upload_evidence_mismatch', __( 'The uploaded video does not prove the frozen channel, privacy and embedding intent.', 'free-library' ), array( 'status' => 409 ) );
		}
		$upload     = $video['upload_status'] ?? '';
		$processing = $video['processing_status'] ?? '';
		if ( in_array( $upload, array( 'uploaded', 'processing' ), true ) || ( ! empty( $video['processing_details_present'] ) && 'processing' === $processing ) ) {
			return new WP_Error(
				'youtube_upload_processing',
				__( 'YouTube is still processing this upload; retry the pending claim.', 'free-library' ),
				array(
					'status'    => 409,
					'retryable' => true,
				)
			);
		}
		if ( 'processed' !== $upload || ( ! empty( $video['processing_details_present'] ) && 'succeeded' !== $processing ) || ! is_int( $video['duration_ms'] ?? null ) || $video['duration_ms'] <= 0 ) {
			return new WP_Error( 'youtube_upload_evidence_unavailable', __( 'YouTube has not supplied successful processing and positive duration evidence.', 'free-library' ), array( 'status' => 409 ) );
		}
		return array(
			'video_id'           => $video_id,
			'channel_id'         => $intent['channel_id'],
			'privacy_status'     => $intent['privacy_status'],
			'embeddable'         => true,
			'upload_status'      => $upload,
			'processing_status'  => ! empty( $video['processing_details_present'] ) ? $processing : null,
			'duration_ms'        => $video['duration_ms'],
			'checked_at'         => current_time( 'mysql', true ),
			'upload_binding'     => 'caller_reported',
			'verification_basis' => 'authenticated_owner_metadata',
		);
	}
}

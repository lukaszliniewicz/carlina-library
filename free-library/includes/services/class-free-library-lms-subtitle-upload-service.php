<?php
/**
 * Protected LMS Drive subtitle upload lifecycle.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Input' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-input.php';
}

if ( ! class_exists( 'Free_Library_Files' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-files.php';
}

if ( ! class_exists( 'Free_Library_Origins', false ) ) {
	require_once __DIR__ . '/class-free-library-origins.php';
}

/**
 * Preserve the staged subtitle identity while preparing its protected copies.
 *
 * REST authorization and the shared LMS claim/payload helpers remain owned by
 * the controller. Staging carries the original upload persistence context.
 */
class Free_Library_LMS_Subtitle_Upload_Service {
	/**
	 * Controller-owned callbacks validated at construction.
	 *
	 * @var array<string, callable>
	 */
	private $callbacks;

	/**
	 * Construct the lifecycle with the controller's fixed internal helpers.
	 *
	 * @param array<string, mixed> $callbacks Named controller callbacks required by this lifecycle.
	 * @throws InvalidArgumentException When a required callback is missing or unexpected.
	 */
	public function __construct( array $callbacks ) {
		$required = array(
			'lms_version_fields',
			'lms_claim_metadata',
			'assert_staged_lms_claim',
			'canonical_version_payload',
		);
		if ( array_diff( $required, array_keys( $callbacks ) ) || array_diff( array_keys( $callbacks ), $required ) ) {
			throw new InvalidArgumentException( 'The LMS subtitle service requires its exact internal callback set.' );
		}
		$validated_callbacks = array();
		foreach ( $required as $name ) {
			$callback = $callbacks[ $name ];
			if ( ! is_callable( $callback ) ) {
				throw new InvalidArgumentException( 'An LMS subtitle service callback is unavailable.' );
			}
			$validated_callbacks[ $name ] = $callback;
		}
		$this->callbacks = $validated_callbacks;
	}

	/**
	 * Allowed MIME declarations per subtitle extension. The declared type must
	 * match the filename so a mislabeled object cannot enter the pipeline.
	 *
	 * @return array<string,string[]>
	 */
	private function lms_subtitle_preflight_mimes() {
		return array(
			'srt' => array( 'application/x-subrip', 'text/plain', 'text/srt' ),
			'vtt' => array( 'text/vtt', 'text/plain' ),
		);
	}

	/**
	 * Return the upper bound for one Drive-backed LMS subtitle object.
	 *
	 * @return int Maximum subtitle bytes.
	 */
	private function lms_subtitle_drive_byte_limit() {
		return max( 1, (int) apply_filters( 'free_library_max_lms_drive_subtitle_bytes', 2 * 1024 * 1024 ) );
	}

	/**
	 * Start a Drive-backed LMS subtitle upload with subtitle preflight.
	 *
	 * Unlike generic provider uploads, subtitles declare their exact size (and
	 * optionally their SHA-256) up front. The declaration is persisted in the
	 * server-side staging claim so completion cannot widen it, and it is also
	 * bound to the provider resumable session via X-Upload-Content-Length.
	 * Folder privacy is proven before any session is allocated so raw bytes
	 * never briefly land under public/domain inheritance.
	 *
	 * @param array<string,mixed>                     $declaration Client declaration selected by the controller.
	 * @param array<string,mixed>                     $lms_context Checked LMS upload context.
	 * @param Free_Library_Upload_Version_Persistence $staging Original upload persistence context.
	 * @return array<string,mixed>|WP_Error Upload stage or refusal.
	 */
	public function start( array $declaration, $lms_context, Free_Library_Upload_Version_Persistence $staging ) {
		$raw_name = $declaration['file_name'];
		$raw_type = $declaration['file_type'];
		$raw_size = $declaration['file_size'];
		$raw_sha  = $declaration['expected_sha256'];

		if ( ! is_scalar( $raw_name ) || ! is_scalar( $raw_type ) ) {
			return new WP_Error( 'bad_request', 'Missing subtitle file details.', array( 'status' => 400 ) );
		}
		$raw_name = (string) $raw_name;
		if ( '' === trim( $raw_name ) || false !== strpos( $raw_name, '/' ) || false !== strpos( $raw_name, '\\' ) ) {
			return new WP_Error( 'subtitle_filename_invalid', 'Subtitle uploads require a plain SRT or WebVTT basename.', array( 'status' => 400 ) );
		}
		$file_name = sanitize_file_name( basename( $raw_name ) );
		if ( '' === $file_name ) {
			return new WP_Error( 'subtitle_filename_invalid', 'Subtitle uploads require a plain SRT or WebVTT basename.', array( 'status' => 400 ) );
		}
		$extension     = strtolower( (string) pathinfo( $file_name, PATHINFO_EXTENSION ) );
		$allowed_mimes = $this->lms_subtitle_preflight_mimes();
		if ( ! isset( $allowed_mimes[ $extension ] ) ) {
			return new WP_Error( 'subtitle_format_unsupported', 'Only SRT or WebVTT subtitle uploads are accepted.', array( 'status' => 415 ) );
		}
		$file_type = strtolower( trim( (string) $raw_type ) );
		if ( ! in_array( $file_type, $allowed_mimes[ $extension ], true ) ) {
			return new WP_Error( 'subtitle_mime_mismatch', 'The declared subtitle MIME type does not match its SRT or WebVTT filename.', array( 'status' => 415 ) );
		}
		$file_size = Free_Library_Input::strict_id( $raw_size );
		if ( null === $file_size ) {
			return new WP_Error( 'subtitle_size_invalid', 'The declared subtitle size must be a positive integer.', array( 'status' => 400 ) );
		}
		$maximum_size = $this->lms_subtitle_drive_byte_limit();
		if ( $file_size < 1 || $file_size > $maximum_size ) {
			return new WP_Error(
				'upload_size_limit',
				'The requested subtitle upload exceeds the configured size limit.',
				array(
					'status'        => 413,
					'maximum_bytes' => $maximum_size,
				)
			);
		}
		$declared_sha256 = null;
		if ( null !== $raw_sha && '' !== $raw_sha ) {
			if ( ! is_string( $raw_sha ) || 1 !== preg_match( '/^[a-f0-9]{64}$/i', $raw_sha ) ) {
				return new WP_Error( 'subtitle_sha_invalid', 'The declared subtitle digest must be 64 lowercase hex characters.', array( 'status' => 400 ) );
			}
			$declared_sha256 = strtolower( $raw_sha );
		}

		if ( ! class_exists( 'Free_Library_Media_Service' ) ) {
			require_once __DIR__ . '/class-free-library-media-service.php';
		}
		$archive_state = Free_Library_Media_Service::subtitle_drive_archive_state();
		if ( is_wp_error( $archive_state ) ) {
			return $archive_state;
		}
		if ( 'absent' === $archive_state ) {
			return new WP_Error( 'subtitle_drive_unavailable', 'Drive-backed subtitle upload is not configured; use the validated file upload endpoint.', array( 'status' => 503 ) );
		}

		$gdrive_api = Free_Library_Google_Drive_API::instance();

		$home_url_parsed = parse_url( home_url() );
		$origin_url      = $home_url_parsed['scheme'] . '://' . $home_url_parsed['host'];
		if ( ! empty( $home_url_parsed['port'] ) ) {
			$origin_url .= ':' . $home_url_parsed['port'];
		}

		// The resumable object holds raw subtitle bytes before completion, so
		// it is allocated inside the dedicated private archive folder proven
		// at ensure time, never under the publicly shared media root.
		$subtitle_folder = $gdrive_api->ensure_subtitle_archive_folder();
		if ( is_wp_error( $subtitle_folder ) ) {
			return $subtitle_folder;
		}

		$result = $gdrive_api->get_resumable_upload_url( $file_name, $file_type, $file_size, $origin_url, $subtitle_folder );

		if ( is_wp_error( $result ) ) {
			return new WP_Error( 'gdrive_error', 'Failed to get upload URL: ' . $result->get_error_message(), array( 'status' => 500 ) );
		}
		if ( ! is_array( $result ) || ! isset( $result['file_id'], $result['upload_url'] )
			|| ! is_string( $result['file_id'] ) || '' === trim( $result['file_id'] )
			|| ! is_string( $result['upload_url'] ) || '' === trim( $result['upload_url'] ) ) {
			return new WP_Error( 'gdrive_error', 'Failed to get upload URL: The provider returned an invalid upload session.', array( 'status' => 500 ) );
		}

		$version_data          = array(
			'item_id'           => 0, // Staged.
			'author_id'         => get_current_user_id(),
			'file_type'         => $extension,
			'source_type'       => 'google_drive',
			'source_value'      => $result['file_id'],
			'is_encrypted'      => 0, // Subtitles are validated timed text, never encrypted.
			'original_filename' => $file_name,
			'provider_managed'  => 1,
			'readiness_status'  => 'pending',
			'source_hash'       => hash( 'sha256', 'google_drive:' . $result['file_id'] ),
			'date_created'      => current_time( 'mysql' ),
		);
		$subtitle_upload_claim = array(
			'declared_size' => $file_size,
			'arrival_name'  => $raw_name,
		);
		if ( null !== $declared_sha256 ) {
			$subtitle_upload_claim['declared_sha256'] = $declared_sha256;
		}
		$version_data                    = array_merge( $version_data, call_user_func( $this->callbacks['lms_version_fields'], $lms_context ) );
		$version_data['source_metadata'] = call_user_func(
			$this->callbacks['lms_claim_metadata'],
			$lms_context,
			array(
				'upload_state'    => 'pending',
				'provider'        => 'google_drive',
				'subtitle_upload' => $subtitle_upload_claim,
			)
		);
		$staged_row                      = $staging->insert( $version_data );
		if ( null === $staged_row ) {
			return new WP_Error(
				'library_version_save_failed',
				'The subtitle upload could not be staged as a canonical Library version.',
				array(
					'status'  => 500,
					'cleanup' => array(
						'status' => 'deferred',
						'reason' => 'reference_write_coordination_required',
					),
				)
			);
		}

		$staged_id = (int) $staged_row['id'];

		$payload = array(
			'upload_url'     => $result['upload_url'],
			'gdrive_id'      => $result['file_id'],
			'staged_file_id' => $staged_id,
			'declared_size'  => $file_size,
			'maximum_bytes'  => $maximum_size,
		);
		$payload = array_merge( $payload, call_user_func( $this->callbacks['canonical_version_payload'], $staged_row ) );
		return $payload;
	}

	/**
	 * Complete a Drive-backed LMS subtitle upload into the same staged version.
	 *
	 * The staged row keeps its identity while its bytes move from the Drive
	 * original to a protected local canonical WebVTT: source_type becomes
	 * local_file, while source_metadata gains the server-derived
	 * subtitle_archive envelope (original + canonical private Drive IDs).
	 * Guarded replays of the exact completed identity return the committed
	 * receipt without duplicating archive objects.
	 *
	 * @param mixed                                   $existing_staged Raw staged version row.
	 * @param array<string,mixed>                     $lms_context Checked LMS upload context.
	 * @param mixed                                   $gdrive_id Raw staged provider identity.
	 * @param Free_Library_Upload_Version_Persistence $staging Original upload persistence context.
	 * @return array<string,mixed>|WP_Error Completion payload or refusal.
	 */
	public function complete( $existing_staged, $lms_context, $gdrive_id, Free_Library_Upload_Version_Persistence $staging ) {
		$staged_id       = (int) ( $existing_staged->id ?? 0 );
		$current_user_id = (int) get_current_user_id();
		if ( $staged_id < 1 || '' === (string) $gdrive_id ) {
			return new WP_Error( 'staged_version_required', 'The exact staged Library version is required.', array( 'status' => 404 ) );
		}
		if ( ! class_exists( 'Free_Library_Media_Service' ) ) {
			require_once __DIR__ . '/class-free-library-media-service.php';
		}
		$media_service = new Free_Library_Media_Service();

		$staged_metadata = json_decode( (string) ( $existing_staged->source_metadata ?? '' ), true );
		if ( ! is_array( $staged_metadata ) ) {
			$staged_metadata = array();
		}
		$staged_claim = isset( $staged_metadata['lms_upload_claim'] ) && is_array( $staged_metadata['lms_upload_claim'] )
			? $staged_metadata['lms_upload_claim']
			: array();

		// A guarded replay of the exact completed identity returns the stored
		// receipt. Anything else against an already-ready row conflicts. The
		// staged revision is intentionally NOT compared: the course advances
		// between start and completion, and the fresh gateway preflight above
		// already authorized the current revision.
		if ( 'ready' === (string) ( $existing_staged->readiness_status ?? '' ) ) {
			$completed_archive = Free_Library_Media_Service::extract_subtitle_archive( $staged_metadata );
			$claim_matches     = call_user_func( $this->callbacks['assert_staged_lms_claim'], $existing_staged, $lms_context, 'local_file' );
			if ( ! is_wp_error( $claim_matches )
				&& null !== $completed_archive
				&& hash_equals( $completed_archive['original_drive_id'], (string) $gdrive_id )
				&& (int) ( $staged_claim['claimed_by_user_id'] ?? 0 ) === $current_user_id ) {
				$expected   = Free_Library_Upload_Version_Persistence::postimage( $existing_staged );
				$staged_row = null === $expected ? null : $staging->read( $staged_id, $expected );
				if ( null === $staged_row ) {
					return new WP_Error( 'library_version_save_failed', 'The subtitle could not be committed to its canonical Library version.', array( 'status' => 500 ) );
				}
				return array_merge(
					array(
						'file_id'           => $staged_id,
						'staged_file_id'    => $staged_id,
						'original_sha256'   => $completed_archive['original_sha256'],
						'canonical_sha256'  => $completed_archive['canonical_sha256'],
						'cue_count'         => $completed_archive['cue_count'],
						'subtitle_archive'  => $completed_archive,
						'drive_archived'    => true,
						'idempotent_replay' => true,
					),
					call_user_func( $this->callbacks['canonical_version_payload'], $staged_row )
				);
			}
			return new WP_Error( 'lms_upload_claim_mismatch', 'The staged Library version belongs to a different LMS entity or track.', array( 'status' => 409 ) );
		}

		if (
			0 !== (int) $existing_staged->item_id ||
			'google_drive' !== (string) $existing_staged->source_type ||
			(int) $existing_staged->author_id !== $current_user_id
		) {
			return new WP_Error( 'staged_version_forbidden', 'The staged Library version is not owned by this upload.', array( 'status' => 403 ) );
		}
		if ( ! hash_equals( (string) $existing_staged->source_value, (string) $gdrive_id ) ) {
			return new WP_Error( 'provider_reference_mismatch', 'The provider object does not match the staged Library version.', array( 'status' => 409 ) );
		}
		$claim = call_user_func( $this->callbacks['assert_staged_lms_claim'], $existing_staged, $lms_context, 'google_drive' );
		if ( is_wp_error( $claim ) ) {
			return $claim;
		}
		// The claiming actor must still match exactly, but the staged course
		// revision is intentionally NOT equated with the completion context:
		// The host persists the pending track and advances the course between
		// start (R40) and completion (R41), so the stored revision is stale by
		// design. The fresh gateway preflight that produced $lms_context is
		// the authority over the current revision.
		if ( (int) ( $staged_claim['claimed_by_user_id'] ?? 0 ) !== $current_user_id ) {
			return new WP_Error( 'lms_upload_claim_mismatch', 'The staged Library version belongs to a different LMS entity or track.', array( 'status' => 409 ) );
		}
		$subtitle_upload = isset( $staged_metadata['subtitle_upload'] ) && is_array( $staged_metadata['subtitle_upload'] )
			? $staged_metadata['subtitle_upload']
			: array();
		$declared_size   = (int) ( $subtitle_upload['declared_size'] ?? 0 );
		$declared_sha256 = isset( $subtitle_upload['declared_sha256'] ) ? strtolower( (string) $subtitle_upload['declared_sha256'] ) : null;
		if ( $declared_size < 1 ) {
			return new WP_Error( 'subtitle_claim_incomplete', 'The staged subtitle declaration is incomplete; restart the upload.', array( 'status' => 500 ) );
		}
		if ( null !== $declared_sha256 && 1 !== preg_match( '/^[a-f0-9]{64}$/', $declared_sha256 ) ) {
			return new WP_Error( 'subtitle_claim_incomplete', 'The staged subtitle declaration is incomplete; restart the upload.', array( 'status' => 500 ) );
		}

		$maximum_bytes = $this->lms_subtitle_drive_byte_limit();
		$gdrive_api    = Free_Library_Google_Drive_API::instance();
		if ( ! $gdrive_api->is_authorized() ) {
			return new WP_Error( 'gdrive_error', 'Google Drive is not configured for subtitle completion.', array( 'status' => 503 ) );
		}
		$archive_state = Free_Library_Media_Service::subtitle_drive_archive_state();
		if ( is_wp_error( $archive_state ) || 'ready' !== $archive_state ) {
			return is_wp_error( $archive_state ) ? $archive_state : new WP_Error( 'subtitle_drive_unavailable', 'Drive-backed subtitle completion is not configured.', array( 'status' => 503 ) );
		}

		$details = $gdrive_api->get_file_details( $gdrive_id, 'id,name,mimeType,size,trashed' );
		if ( is_wp_error( $details )
			|| ! is_object( $details )
			|| ! method_exists( $details, 'getId' ) || ! method_exists( $details, 'getMimeType' )
			|| ! method_exists( $details, 'getSize' ) || ! method_exists( $details, 'getTrashed' ) ) {
			return new WP_Error( 'gdrive_details_failed', 'The Drive subtitle details could not be verified.', array( 'status' => 502 ) );
		}
		if ( (string) $gdrive_id !== (string) $details->getId() ) {
			return new WP_Error( 'provider_reference_mismatch', 'The provider object does not match the staged Library version.', array( 'status' => 409 ) );
		}
		if ( $details->getTrashed() ) {
			return new WP_Error( 'gdrive_file_trashed', 'The selected Google Drive file is in the trash.', array( 'status' => 409 ) );
		}
		$drive_mime = strtolower( trim( (string) $details->getMimeType() ) );
		if ( 0 === strpos( $drive_mime, 'application/vnd.google-apps.' ) ) {
			return new WP_Error( 'gdrive_native_file_unsupported', 'Google-native Drive objects require an explicit export workflow.', array( 'status' => 422 ) );
		}
		$allowed_drive_mimes = array( 'text/vtt', 'text/plain', 'application/x-subrip', 'text/srt' );
		if ( ! in_array( $drive_mime, $allowed_drive_mimes, true ) ) {
			return new WP_Error( 'subtitle_mime_mismatch', 'The Drive subtitle MIME type is not timed text.', array( 'status' => 415 ) );
		}
		$raw_size = $details->getSize();
		if ( ( ! is_int( $raw_size ) && ! is_string( $raw_size ) ) || ! preg_match( '/^[0-9]+$/', trim( (string) $raw_size ) ) ) {
			return new WP_Error( 'gdrive_file_size_invalid', 'The Drive subtitle has no valid positive binary size.', array( 'status' => 502 ) );
		}
		$drive_size = (int) $raw_size;
		if ( $drive_size < 1 || $drive_size > $maximum_bytes ) {
			return new WP_Error(
				'upload_size_limit',
				'The Drive subtitle exceeds the configured size limit.',
				array(
					'status'        => 413,
					'maximum_bytes' => $maximum_bytes,
				)
			);
		}
		if ( $drive_size !== $declared_size ) {
			return new WP_Error( 'subtitle_size_mismatch', 'The Drive subtitle size does not match its declared upload size.', array( 'status' => 409 ) );
		}

		if ( ! function_exists( 'wp_tempnam' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$download_tmp = wp_tempnam( 'lms-subtitle-drive.vtt' );
		if ( ! $download_tmp ) {
			return new WP_Error( 'subtitle_write_failed', 'Could not create canonical WebVTT.', array( 'status' => 500 ) );
		}
		$downloaded = $gdrive_api->download_file_to_path_bounded( $gdrive_id, $download_tmp, $maximum_bytes );
		if ( is_wp_error( $downloaded ) ) {
			@unlink( $download_tmp );
			return $downloaded;
		}
		$original_bytes = file_get_contents( $download_tmp );
		@unlink( $download_tmp );
		if ( ! is_string( $original_bytes ) || strlen( $original_bytes ) !== $drive_size ) {
			return new WP_Error( 'subtitle_size_mismatch', 'The Drive subtitle size does not match its declared upload size.', array( 'status' => 409 ) );
		}
		$original_sha256 = hash( 'sha256', $original_bytes );
		if ( null !== $declared_sha256 && ! hash_equals( $declared_sha256, $original_sha256 ) ) {
			return new WP_Error( 'subtitle_hash_mismatch', 'The Drive subtitle digest does not match its declared upload digest.', array( 'status' => 409 ) );
		}
		if ( false !== strpos( $original_bytes, "\0" ) || ! preg_match( '//u', $original_bytes ) ) {
			return new WP_Error( 'invalid_subtitle_encoding', 'Subtitle text is not valid UTF-8.', array( 'status' => 422 ) );
		}
		$canonical_vtt = $media_service->convert_timed_text_to_vtt( $original_bytes );
		if ( is_wp_error( $canonical_vtt ) ) {
			return $canonical_vtt;
		}
		$cue_count = $media_service->count_canonical_subtitle_cues( $canonical_vtt );
		if ( is_wp_error( $cue_count ) ) {
			return $cue_count;
		}
		$canonical_sha256 = hash( 'sha256', $canonical_vtt );

		if ( ! class_exists( 'Free_Library_Local_Storage' ) ) {
			require_once __DIR__ . '/class-free-library-local-storage.php';
		}
		$local_storage = new Free_Library_Local_Storage();
		$storage_name  = sanitize_file_name(
			sprintf(
				'lms-%d-%s-%d-%s-%s-%s.vtt',
				(int) $lms_context['course_id'],
				(string) $lms_context['entity_type'],
				(int) $lms_context['entity_id'],
				(string) $lms_context['language_code'],
				(string) $lms_context['timeline_group'],
				substr( $canonical_sha256, 0, 12 )
			)
		);
		$canonical_tmp = wp_tempnam( 'lms-subtitle-canonical.vtt' );
		if ( ! $canonical_tmp ) {
			return new WP_Error( 'subtitle_write_failed', 'Could not create canonical WebVTT.', array( 'status' => 500 ) );
		}
		$canonical_written = Free_Library_Files::write_exact( $canonical_tmp, $canonical_vtt );
		if ( is_wp_error( $canonical_written ) ) {
			@unlink( $canonical_tmp );
			return new WP_Error( 'subtitle_write_failed', 'Could not create canonical WebVTT.', array( 'status' => 500 ) );
		}
		$stored_reference = $local_storage->upload_file(
			array(
				'name'     => $storage_name,
				'tmp_name' => $canonical_tmp,
				'type'     => 'text/vtt',
			),
			null,
			$storage_name,
			'private'
		);
		@unlink( $canonical_tmp );
		if ( is_wp_error( $stored_reference ) ) {
			return $stored_reference;
		}

		// The resumable original stays the durable original archive; only the
		// canonical WebVTT is uploaded as a new private object, never by
		// overwriting a published or archived provider object. The original's
		// direct grants are removed so only folder inheritance (already proven
		// restricted at start) can apply.
		$canonical_tmp_upload = wp_tempnam( 'lms-subtitle-canonical-upload.vtt' );
		if ( ! $canonical_tmp_upload ) {
			$local_storage->delete_file( $stored_reference );
			return new WP_Error( 'subtitle_write_failed', 'Could not create canonical WebVTT.', array( 'status' => 500 ) );
		}
		$canonical_upload_written = Free_Library_Files::write_exact( $canonical_tmp_upload, $canonical_vtt );
		if ( is_wp_error( $canonical_upload_written ) ) {
			@unlink( $canonical_tmp_upload );
			$local_storage->delete_file( $stored_reference );
			return new WP_Error( 'subtitle_write_failed', 'Could not create canonical WebVTT.', array( 'status' => 500 ) );
		}
		// The canonical archive lives in the dedicated private folder beside
		// the resumable original, never under the shared media root.
		$subtitle_folder = $gdrive_api->ensure_subtitle_archive_folder();
		if ( is_wp_error( $subtitle_folder ) ) {
			@unlink( $canonical_tmp_upload );
			$local_storage->delete_file( $stored_reference );
			return $subtitle_folder;
		}
		$canonical_upload = $gdrive_api->upload_file( $canonical_tmp_upload, $storage_name, 'text/vtt', 1 * 1024 * 1024, true, $subtitle_folder );
		@unlink( $canonical_tmp_upload );
		if ( is_wp_error( $canonical_upload ) || ! is_array( $canonical_upload ) || empty( $canonical_upload['id'] ) ) {
			$local_storage->delete_file( $stored_reference );
			return new WP_Error( 'subtitle_archive_failed', 'The canonical subtitle could not be archived. Please retry completion.', array( 'status' => 502 ) );
		}
		$canonical_drive_id = (string) $canonical_upload['id'];
		$journalled         = Free_Library_External_Media_Cleanup::enqueue_google_drive_staging( $canonical_drive_id, 'subtitle_archive_canonical' );
		if ( is_wp_error( $journalled ) ) {
			$media_service->delete_drive_archive_if_unreferenced( $canonical_drive_id );
			$local_storage->delete_file( $stored_reference );
			return new WP_Error( 'subtitle_archive_failed', 'The canonical subtitle archive could not be journalled. Please retry completion.', array( 'status' => 503 ) );
		}
		$journalled_original = Free_Library_External_Media_Cleanup::enqueue_google_drive_staging( $gdrive_id, 'subtitle_archive_original' );
		if ( is_wp_error( $journalled_original ) ) {
			$media_service->delete_drive_archive_if_unreferenced( $canonical_drive_id );
			$local_storage->delete_file( $stored_reference );
			return new WP_Error( 'subtitle_archive_failed', 'The original subtitle archive could not be journalled. Please retry completion.', array( 'status' => 503 ) );
		}
		$visibility = $gdrive_api->set_file_visibility( $gdrive_id, 'private' );
		if ( is_wp_error( $visibility ) ) {
			$media_service->delete_drive_archive_if_unreferenced( $canonical_drive_id );
			$local_storage->delete_file( $stored_reference );
			return new WP_Error( 'subtitle_archive_failed', 'The original subtitle could not be restricted to private. Please retry completion.', array( 'status' => 502 ) );
		}

		$subtitle_archive = Free_Library_Media_Service::build_subtitle_archive_envelope(
			$gdrive_id,
			$canonical_drive_id,
			$original_sha256,
			$canonical_sha256,
			$drive_size,
			strlen( $canonical_vtt ),
			$cue_count
		);
		if ( is_wp_error( $subtitle_archive ) ) {
			$media_service->delete_drive_archive_if_unreferenced( $canonical_drive_id );
			$local_storage->delete_file( $stored_reference );
			return $subtitle_archive;
		}

		$version_data                    = array(
			'file_type'           => 'text/vtt',
			'source_type'         => 'local_file',
			'source_value'        => (string) $stored_reference,
			'is_encrypted'        => 0,
			'original_filename'   => $storage_name,
			'readiness_status'    => 'ready',
			'provider_managed'    => 1,
			'playback_compatible' => 1,
			'source_hash'         => $canonical_sha256,
		);
		$version_data                    = array_merge( $version_data, call_user_func( $this->callbacks['lms_version_fields'], $lms_context ) );
		$original_filename               = (string) ( $existing_staged->original_filename ?? '' );
		$original_format                 = strtolower( (string) pathinfo( (string) ( $existing_staged->original_filename ?? '' ), PATHINFO_EXTENSION ) );
		$version_data['source_metadata'] = call_user_func(
			$this->callbacks['lms_claim_metadata'],
			$lms_context,
			array(
				'upload_state'      => 'ready',
				'provider'          => 'google_drive',
				'subtitle_upload'   => array(
					'declared_size'   => $declared_size,
					'declared_sha256' => $declared_sha256,
				),
				'original_filename' => $original_filename,
				'original_format'   => $original_format ? $original_format : 'timed-text',
				'original_sha256'   => $original_sha256,
				'canonical_sha256'  => $canonical_sha256,
				'cue_count'         => $cue_count,
				'subtitle_archive'  => $subtitle_archive,
			)
		);
		$expected                        = Free_Library_Upload_Version_Persistence::postimage( $existing_staged, $version_data );
		$staged_row                      = null === $expected ? null : $staging->update(
			$staged_id,
			$version_data,
			array(
				'id'               => $staged_id,
				'item_id'          => 0,
				'author_id'        => (int) $existing_staged->author_id,
				'source_type'      => 'google_drive',
				'source_value'     => (string) $existing_staged->source_value,
				'readiness_status' => (string) $existing_staged->readiness_status,
				'source_metadata'  => $existing_staged->source_metadata,
			),
			$expected
		);
		if ( null === $staged_row ) {
			// A failed acknowledgment/readback cannot prove that this update did
			// not persist. Either prepared copy may already be referenced; retain
			// both until their canonical linkage can be established.
			return new WP_Error( 'library_version_save_failed', 'The subtitle could not be committed to its canonical Library version.', array( 'status' => 500 ) );
		}

		Free_Library_Origins::record_file(
			(int) $staged_id,
			array(
				'route'        => 'upload',
				'name'         => (string) ( $subtitle_upload['arrival_name'] ?? $original_filename ),
				'size_bytes'   => $drive_size,
				'content_hash' => 'sha256:' . $original_sha256,
			)
		);

		return array_merge(
			array(
				'file_id'           => $staged_id,
				'staged_file_id'    => $staged_id,
				'original_sha256'   => $original_sha256,
				'canonical_sha256'  => $canonical_sha256,
				'cue_count'         => $cue_count,
				'subtitle_archive'  => $subtitle_archive,
				'drive_archived'    => true,
				'idempotent_replay' => false,
			),
			call_user_func( $this->callbacks['canonical_version_payload'], $staged_row )
		);
	}
}

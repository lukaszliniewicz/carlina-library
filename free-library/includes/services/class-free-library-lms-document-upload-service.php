<?php
/**
 * Protected LMS PDF and EPUB upload lifecycle.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Origins', false ) ) {
	require_once __DIR__ . '/class-free-library-origins.php';
}

/**
 * Protected lifecycle for LMS main PDF and EPUB uploads stored in Google Drive.
 *
 * REST authorization and the LMS claim/payload helpers remain owned by the
 * controller and are injected only through this fixed internal callback set.
 * Staging persistence carries the original upload context independently.
 */
class Free_Library_LMS_Document_Upload_Service {
	/**
	 * Controller-owned callbacks validated at construction.
	 *
	 * @var array<string, callable>
	 */
	private $callbacks;

	/**
	 * Construct the document lifecycle with the controller's fixed internal helpers.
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
			'gdrive_adoption_size',
			'persist_extracted_toc_advisory',
		);
		if ( array_diff( $required, array_keys( $callbacks ) ) || array_diff( array_keys( $callbacks ), $required ) ) {
			throw new InvalidArgumentException( 'The LMS document service requires its exact internal callback set.' );
		}
		$validated_callbacks = array();
		foreach ( $required as $name ) {
			$callback = $callbacks[ $name ];
			if ( ! is_callable( $callback ) ) {
				throw new InvalidArgumentException( 'An LMS document service callback is unavailable.' );
			}
			$validated_callbacks[ $name ] = $callback;
		}
		$this->callbacks = $validated_callbacks;
	}

	/**
	 * Return true only for attachment/main PDF or EPUB candidate declarations.
	 *
	 * @param mixed $lms_context Context returned by the LMS upload preflight.
	 * @param mixed $raw_name Candidate filename.
	 * @param mixed $raw_mime Candidate MIME declaration.
	 * @return bool Whether this declaration belongs to the protected document route.
	 */
	public static function is_candidate( $lms_context, $raw_name, $raw_mime ) {
		if ( ! is_array( $lms_context )
			|| 'attachment' !== ( $lms_context['entity_type'] ?? '' )
			|| 'main' !== ( $lms_context['role'] ?? '' ) ) {
			return false;
		}
		$mimes     = self::lms_document_preflight_mimes();
		$extension = is_scalar( $raw_name ) ? strtolower( (string) pathinfo( (string) $raw_name, PATHINFO_EXTENSION ) ) : '';
		$mime      = is_scalar( $raw_mime ) ? strtolower( trim( (string) $raw_mime ) ) : '';
		return isset( $mimes[ $extension ] ) || in_array( $mime, array_merge( ...array_values( $mimes ) ), true );
	}

	/**
	 * MIME declarations accepted for protected LMS main document uploads.
	 *
	 * @return array<string, list<string>> MIME types keyed by extension.
	 */
	private static function lms_document_preflight_mimes() {
		return array(
			'pdf'  => array( 'application/pdf' ),
			'epub' => array( 'application/epub+zip', 'application/x-epub+zip' ),
		);
	}

	/**
	 * Bound LMS document transfer to the existing server-side processing ceiling.
	 *
	 * @param string $mime_type Declared document MIME type.
	 * @param string $file_name Sanitized document filename.
	 * @return int Maximum accepted byte count.
	 */
	private static function lms_document_drive_byte_limit( $mime_type, $file_name ) {
		return max( 1, (int) apply_filters( 'free_library_max_gdrive_processing_bytes', 128 * MB_IN_BYTES, $mime_type, $file_name ) );
	}

	/**
	 * Start a protected PDF/EPUB upload only after its declaration is fully validated.
	 *
	 * @param array<string, mixed>                    $declaration Client declaration fields selected by the controller.
	 * @param array<string, mixed>                    $lms_context Authorized LMS context returned by preflight.
	 * @param Free_Library_Upload_Version_Persistence $staging Original upload persistence context.
	 * @return array<string, mixed>|WP_Error Staged upload payload or validation/storage error.
	 */
	public function start( array $declaration, array $lms_context, Free_Library_Upload_Version_Persistence $staging ) {
		$raw_name               = $declaration['file_name'] ?? null;
		$raw_type               = $declaration['file_type'] ?? null;
		$raw_size               = $declaration['file_size'] ?? null;
		$raw_sha                = $declaration['expected_sha256'] ?? null;
		$raw_resource_upload_id = $declaration['resource_upload_id'] ?? null;

		if ( ! is_string( $raw_name ) || '' === trim( $raw_name ) || basename( $raw_name ) !== $raw_name
			|| false !== strpos( $raw_name, '/' ) || false !== strpos( $raw_name, '\\' )
			|| false !== strpos( $raw_name, "\0" ) || '.' === $raw_name || '..' === $raw_name ) {
			return new WP_Error( 'lms_document_filename_invalid', 'LMS document uploads require a plain PDF or EPUB basename.', array( 'status' => 400 ) );
		}
		if ( ! is_string( $raw_type ) ) {
			return new WP_Error( 'lms_document_mime_invalid', 'The LMS document MIME type must match its PDF or EPUB filename.', array( 'status' => 415 ) );
		}
		$file_name     = sanitize_file_name( $raw_name );
		$extension     = strtolower( (string) pathinfo( $file_name, PATHINFO_EXTENSION ) );
		$file_type     = strtolower( trim( $raw_type ) );
		$allowed_mimes = self::lms_document_preflight_mimes();
		if ( '' === $file_name || ! isset( $allowed_mimes[ $extension ] ) ) {
			return new WP_Error( 'lms_document_format_unsupported', 'Only PDF or EPUB LMS documents are accepted.', array( 'status' => 415 ) );
		}
		if ( ! in_array( $file_type, $allowed_mimes[ $extension ], true ) ) {
			return new WP_Error( 'lms_document_mime_mismatch', 'The declared LMS document MIME type does not match its PDF or EPUB filename.', array( 'status' => 415 ) );
		}
		if ( ! is_int( $raw_size ) && ( ! is_string( $raw_size ) || 1 !== preg_match( '/^(?:0|[1-9][0-9]*)$/D', $raw_size ) ) ) {
			return new WP_Error( 'lms_document_size_invalid', 'The declared LMS document size must be a positive integer.', array( 'status' => 400 ) );
		}
		$file_size = filter_var( $raw_size, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
		if ( false === $file_size ) {
			return new WP_Error( 'lms_document_size_invalid', 'The declared LMS document size must be a positive integer.', array( 'status' => 400 ) );
		}
		$file_size    = (int) $file_size;
		$maximum_size = self::lms_document_drive_byte_limit( $file_type, $file_name );
		if ( $file_size > $maximum_size ) {
			return new WP_Error(
				'upload_size_limit',
				'The requested LMS document upload exceeds the configured processing limit.',
				array(
					'status'        => 413,
					'maximum_bytes' => $maximum_size,
				)
			);
		}
		if ( null !== $raw_resource_upload_id && ( ! is_string( $raw_resource_upload_id ) || 1 !== preg_match( '/^[a-f0-9]{64}$/i', $raw_resource_upload_id ) ) ) {
			return new WP_Error( 'resource_upload_id_invalid', 'The resource upload ID must contain exactly 64 hexadecimal characters.', array( 'status' => 400 ) );
		}
		$expected_sha256 = null;
		if ( null !== $raw_sha && '' !== $raw_sha ) {
			if ( ! is_string( $raw_sha ) || 1 !== preg_match( '/^[a-f0-9]{64}$/D', $raw_sha ) ) {
				return new WP_Error( 'lms_document_sha256_invalid', 'The declared LMS document digest must be 64 lowercase hexadecimal characters.', array( 'status' => 400 ) );
			}
			$expected_sha256 = $raw_sha;
		}

		$gdrive_api      = Free_Library_Google_Drive_API::instance();
		$home_url_parsed = parse_url( home_url() );
		$origin_url      = ( $home_url_parsed['scheme'] ?? 'https' ) . '://' . ( $home_url_parsed['host'] ?? '' );
		if ( ! empty( $home_url_parsed['port'] ) ) {
			$origin_url .= ':' . $home_url_parsed['port'];
		}

		// The only document destination is the server-resolved, privacy-proven
		// resource archive. The client cannot select a folder or visibility.
		$resource_folder = $gdrive_api->ensure_resource_archive_folder();
		if ( is_wp_error( $resource_folder ) ) {
			return $resource_folder;
		}
		$result = $gdrive_api->get_resumable_upload_url( $file_name, $file_type, $file_size, $origin_url, $resource_folder, 'resource' );
		if ( is_wp_error( $result ) ) {
			return new WP_Error( 'gdrive_error', 'Failed to get upload URL: ' . $result->get_error_message(), array( 'status' => 500 ) );
		}
		if ( ! is_array( $result ) || ! isset( $result['file_id'], $result['upload_url'] )
			|| ! is_string( $result['file_id'] ) || '' === trim( $result['file_id'] )
			|| ! is_string( $result['upload_url'] ) || '' === trim( $result['upload_url'] ) ) {
			return new WP_Error( 'gdrive_error', 'Failed to get upload URL: The provider returned an invalid upload session.', array( 'status' => 500 ) );
		}

		$document_upload = array(
			'schema_version'             => 1,
			'upload_state'               => 'pending',
			'original_drive_id'          => (string) $result['file_id'],
			'resource_archive_folder_id' => (string) $resource_folder,
			'original_filename'          => $file_name,
			'arrival_name'               => $raw_name,
			'declared_mime'              => $file_type,
			'declared_size'              => $file_size,
		);
		if ( null !== $raw_resource_upload_id ) {
			$document_upload['resource_upload_id'] = $raw_resource_upload_id;
		}
		if ( null !== $expected_sha256 ) {
			$document_upload['expected_sha256'] = $expected_sha256;
		}
		$version_data                    = array_merge(
			array(
				'item_id'           => 0,
				'author_id'         => get_current_user_id(),
				'file_type'         => $extension,
				'source_type'       => 'google_drive',
				'source_value'      => $result['file_id'],
				'is_encrypted'      => 0,
				'original_filename' => $file_name,
				'provider_managed'  => 1,
				'readiness_status'  => 'pending',
				'source_hash'       => hash( 'sha256', 'google_drive:' . $result['file_id'] ),
				'date_created'      => current_time( 'mysql' ),
			),
			call_user_func( $this->callbacks['lms_version_fields'], $lms_context )
		);
		$version_data['source_metadata'] = call_user_func(
			$this->callbacks['lms_claim_metadata'],
			$lms_context,
			array(
				'upload_state'        => 'pending',
				'provider'            => 'google_drive',
				'lms_document_upload' => $document_upload,
			)
		);
		$staged_row                      = $staging->insert( $version_data );
		if ( null === $staged_row ) {
			return new WP_Error(
				'library_version_save_failed',
				'The LMS document upload could not be staged as a canonical Library version.',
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
		$payload   = array(
			'upload_url'     => $result['upload_url'],
			'gdrive_id'      => $result['file_id'],
			'staged_file_id' => $staged_id,
			'declared_size'  => $file_size,
			'maximum_bytes'  => $maximum_size,
		);
		$payload   = array_merge( $payload, call_user_func( $this->callbacks['canonical_version_payload'], $staged_row ) );
		return $payload;
	}

	/**
	 * Compare any declaration repeated on completion with the frozen staged declaration.
	 *
	 * @param array<string, mixed> $declaration Client declaration fields selected by the controller.
	 * @param array<string, mixed> $document_upload Frozen server-side document declaration.
	 * @return true|WP_Error Whether the repeated declaration matches.
	 */
	private function lms_document_completion_declaration_matches( array $declaration, $document_upload ) {
		$resource_upload_id = $declaration['resource_upload_id'] ?? null;
		if ( null !== $resource_upload_id ) {
			if ( ! is_string( $resource_upload_id ) || 1 !== preg_match( '/^[a-f0-9]{64}$/i', $resource_upload_id ) ) {
				return new WP_Error( 'resource_upload_id_invalid', 'The resource upload ID must contain exactly 64 hexadecimal characters.', array( 'status' => 400 ) );
			}
			if ( ! isset( $document_upload['resource_upload_id'] ) || ! hash_equals( (string) $document_upload['resource_upload_id'], $resource_upload_id ) ) {
				return new WP_Error( 'lms_document_declaration_mismatch', 'The LMS document declaration does not match the staged upload.', array( 'status' => 409 ) );
			}
		}
		$raw_sha256 = $declaration['expected_sha256'] ?? null;
		if ( null !== $raw_sha256 && '' !== $raw_sha256 ) {
			if ( ! is_string( $raw_sha256 ) || 1 !== preg_match( '/^[a-f0-9]{64}$/D', $raw_sha256 ) ) {
				return new WP_Error( 'lms_document_sha256_invalid', 'The declared LMS document digest must be 64 lowercase hexadecimal characters.', array( 'status' => 400 ) );
			}
			if ( ! isset( $document_upload['expected_sha256'] ) || ! hash_equals( (string) $document_upload['expected_sha256'], $raw_sha256 ) ) {
				return new WP_Error( 'lms_document_declaration_mismatch', 'The LMS document declaration does not match the staged upload.', array( 'status' => 409 ) );
			}
		}
		$raw_size = $declaration['file_size'] ?? null;
		if ( null !== $raw_size ) {
			if ( ! is_int( $raw_size ) && ( ! is_string( $raw_size ) || 1 !== preg_match( '/^(?:0|[1-9][0-9]*)$/D', $raw_size ) ) ) {
				return new WP_Error( 'lms_document_size_invalid', 'The declared LMS document size must be a positive integer.', array( 'status' => 400 ) );
			}
			$size = filter_var( $raw_size, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
			if ( false === $size || (int) $size !== (int) $document_upload['declared_size'] ) {
				return new WP_Error( 'lms_document_declaration_mismatch', 'The LMS document declaration does not match the staged upload.', array( 'status' => 409 ) );
			}
		}
		$raw_mime = $declaration['file_type'] ?? null;
		if ( null !== $raw_mime ) {
			if ( ! is_string( $raw_mime ) || strtolower( trim( $raw_mime ) ) !== (string) $document_upload['declared_mime'] ) {
				return new WP_Error( 'lms_document_declaration_mismatch', 'The LMS document declaration does not match the staged upload.', array( 'status' => 409 ) );
			}
		}
		$raw_name = $declaration['file_name'] ?? null;
		if ( null !== $raw_name ) {
			if ( ! is_string( $raw_name ) || basename( $raw_name ) !== $raw_name || false !== strpos( $raw_name, '/' ) || false !== strpos( $raw_name, '\\' )
				|| sanitize_file_name( $raw_name ) !== (string) $document_upload['original_filename'] ) {
				return new WP_Error( 'lms_document_declaration_mismatch', 'The LMS document declaration does not match the staged upload.', array( 'status' => 409 ) );
			}
		}
		return true;
	}

	/**
	 * Persist a compare-and-swap processing marker before the first canonical provider write.
	 *
	 * @param object                                  $existing_staged The staged Library version row.
	 * @param array<string, mixed>                    &$staged_metadata Staged source metadata updated by reference.
	 * @param array<string, mixed>                    &$document_upload Frozen document declaration updated by reference.
	 * @param Free_Library_Upload_Version_Persistence $staging Original upload persistence context.
	 * @return true|WP_Error Whether the processing marker was persisted.
	 */
	private function mark_lms_document_upload_processing( $existing_staged, &$staged_metadata, &$document_upload, Free_Library_Upload_Version_Persistence $staging ) {
		$prior_metadata                                    = (string) ( $existing_staged->source_metadata ?? '' );
		$next_document_upload                              = $document_upload;
		$next_document_upload['upload_state']              = 'processing';
		$next_document_upload['processing_started_at_gmt'] = current_time( 'mysql', true );
		$next_metadata                                     = $staged_metadata;
		$next_metadata['upload_state']                     = 'processing';
		$next_metadata['lms_document_upload']              = $next_document_upload;
		$encoded = wp_json_encode( $next_metadata, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		if ( ! is_string( $encoded ) ) {
			return new WP_Error( 'lms_document_processing_state_failed', 'The document processing state could not be saved.', array( 'status' => 500 ) );
		}
		$changes    = array( 'source_metadata' => $encoded );
		$expected   = Free_Library_Upload_Version_Persistence::postimage( $existing_staged, $changes );
		$staged_row = null === $expected ? null : $staging->update(
			(int) $existing_staged->id,
			$changes,
			array(
				'id'               => (int) $existing_staged->id,
				'item_id'          => 0,
				'author_id'        => (int) get_current_user_id(),
				'source_type'      => 'google_drive',
				'source_value'     => (string) $document_upload['original_drive_id'],
				'readiness_status' => 'pending',
				'source_metadata'  => $prior_metadata,
			),
			$expected,
			true
		);
		if ( null === $staged_row ) {
			return new WP_Error( 'lms_document_processing_state_conflict', 'The staged document changed before processing could begin.', array( 'status' => 409 ) );
		}
		$staged_metadata                  = $next_metadata;
		$document_upload                  = $next_document_upload;
		$existing_staged->source_metadata = $encoded;
		return true;
	}

	/**
	 * Complete one protected LMS main PDF/EPUB upload in the original staged version.
	 *
	 * @param object                                  $existing_staged The exact staged Library version row.
	 * @param array<string, mixed>                    $lms_context Authorized LMS context returned by preflight.
	 * @param array<string, mixed>                    $declaration Client declaration fields selected by the controller.
	 * @param mixed                                   $gdrive_id Provider ID supplied for completion.
	 * @param array<string, mixed>                    $staged_metadata Frozen staged source metadata.
	 * @param array<string, mixed>                    $document_upload Frozen server-side document declaration.
	 * @param Free_Library_Upload_Version_Persistence $staging Original upload persistence context.
	 * @param bool                                    $auto_select_cover Whether existing cover-selection behavior is requested.
	 * @return array<string, mixed>|WP_Error Completed payload or validation/processing error.
	 */
	public function complete( $existing_staged, array $lms_context, array $declaration, $gdrive_id, array $staged_metadata, array $document_upload, Free_Library_Upload_Version_Persistence $staging, $auto_select_cover = false ) {
		$staged_id       = (int) ( $existing_staged->id ?? 0 );
		$current_user_id = (int) get_current_user_id();
		if ( $staged_id < 1 || '' === (string) $gdrive_id ) {
			return new WP_Error( 'staged_version_required', 'The exact staged Library version is required.', array( 'status' => 404 ) );
		}
		if ( 1 !== (int) ( $document_upload['schema_version'] ?? 0 )
			|| ! is_string( $document_upload['original_drive_id'] ?? null )
			|| '' === $document_upload['original_drive_id']
			|| ! Free_Library_Google_Drive_API::is_valid_archive_folder_option( $document_upload['resource_archive_folder_id'] ?? null )
			|| ! is_string( $document_upload['original_filename'] ?? null )
			|| ! is_string( $document_upload['declared_mime'] ?? null )
			|| ! is_int( $document_upload['declared_size'] ?? null )
			|| (int) $document_upload['declared_size'] < 1 ) {
			return new WP_Error( 'lms_document_claim_incomplete', 'The staged LMS document declaration is incomplete; restart the upload.', array( 'status' => 500 ) );
		}
		$extension     = strtolower( (string) pathinfo( $document_upload['original_filename'], PATHINFO_EXTENSION ) );
		$allowed_mimes = self::lms_document_preflight_mimes();
		if ( ! isset( $allowed_mimes[ $extension ] ) || ! in_array( $document_upload['declared_mime'], $allowed_mimes[ $extension ], true ) ) {
			return new WP_Error( 'lms_document_claim_incomplete', 'The staged LMS document declaration is incomplete; restart the upload.', array( 'status' => 500 ) );
		}
		if ( isset( $document_upload['expected_sha256'] ) && ( ! is_string( $document_upload['expected_sha256'] ) || 1 !== preg_match( '/^[a-f0-9]{64}$/D', $document_upload['expected_sha256'] ) ) ) {
			return new WP_Error( 'lms_document_claim_incomplete', 'The staged LMS document declaration is incomplete; restart the upload.', array( 'status' => 500 ) );
		}
		if ( isset( $document_upload['resource_upload_id'] ) && ( ! is_string( $document_upload['resource_upload_id'] ) || 1 !== preg_match( '/^[a-f0-9]{64}$/i', $document_upload['resource_upload_id'] ) ) ) {
			return new WP_Error( 'lms_document_claim_incomplete', 'The staged LMS document declaration is incomplete; restart the upload.', array( 'status' => 500 ) );
		}
		if ( ! hash_equals( (string) $document_upload['original_drive_id'], (string) $gdrive_id ) ) {
			return new WP_Error( 'provider_reference_mismatch', 'The provider object does not match the staged Library version.', array( 'status' => 409 ) );
		}
		if ( 0 !== (int) $existing_staged->item_id
			|| 'google_drive' !== (string) $existing_staged->source_type
			|| $current_user_id !== (int) $existing_staged->author_id ) {
			return new WP_Error( 'staged_version_forbidden', 'The staged Library version is not owned by this upload.', array( 'status' => 403 ) );
		}
		$claim = call_user_func( $this->callbacks['assert_staged_lms_claim'], $existing_staged, $lms_context, 'google_drive' );
		if ( is_wp_error( $claim ) ) {
			return $claim;
		}
		$lms_claim = is_array( $staged_metadata['lms_upload_claim'] ?? null ) ? $staged_metadata['lms_upload_claim'] : array();
		if ( $current_user_id < 1 || ( $current_user_id ) !== (int) ( $lms_claim['claimed_by_user_id'] ?? 0 ) ) {
			return new WP_Error( 'lms_upload_claim_mismatch', 'The staged Library version belongs to a different LMS entity or track.', array( 'status' => 409 ) );
		}
		$declaration_match = $this->lms_document_completion_declaration_matches( $declaration, $document_upload );
		if ( is_wp_error( $declaration_match ) ) {
			return $declaration_match;
		}

		$readiness    = (string) ( $existing_staged->readiness_status ?? '' );
		$upload_state = (string) ( $document_upload['upload_state'] ?? '' );
		if ( 'ready' === $readiness ) {
			$original_sha256  = (string) ( $document_upload['original_sha256'] ?? '' );
			$canonical_sha256 = (string) ( $document_upload['canonical_sha256'] ?? '' );
			if ( 'ready' !== $upload_state || '' === $original_sha256 || '' === $canonical_sha256
				|| 1 !== preg_match( '/^[a-f0-9]{64}$/D', $original_sha256 ) || 1 !== preg_match( '/^[a-f0-9]{64}$/D', $canonical_sha256 ) ) {
				return new WP_Error( 'lms_document_processing_reconciliation_required', 'The ready document receipt is incomplete and requires reconciliation.', array( 'status' => 503 ) );
			}
			$receipt    = array(
				'original_sha256'  => $original_sha256,
				'canonical_sha256' => $canonical_sha256,
				'original_bytes'   => (int) $document_upload['declared_size'],
				'canonical_bytes'  => (int) ( $document_upload['canonical_size'] ?? 0 ),
			);
			$expected   = Free_Library_Upload_Version_Persistence::postimage( $existing_staged );
			$staged_row = null === $expected ? null : $staging->read( $staged_id, $expected );
			if ( null === $staged_row ) {
				return new WP_Error( 'lms_document_processing_reconciliation_required', 'The ready document receipt is incomplete and requires reconciliation.', array( 'status' => 503 ) );
			}
			return array_merge(
				array(
					'file_id'           => $staged_id,
					'staged_file_id'    => $staged_id,
					'gdrive_file_id'    => (string) $existing_staged->source_value,
					'original_filename' => (string) $existing_staged->original_filename,
					'is_encrypted'      => ! empty( $existing_staged->is_encrypted ),
					'document_checksum' => $receipt,
					'idempotent_replay' => true,
				),
				call_user_func( $this->callbacks['canonical_version_payload'], $staged_row )
			);
		}
		if ( 'processing' === $upload_state || 'ready' === $upload_state ) {
			return new WP_Error( 'lms_document_processing_reconciliation_required', 'Document processing already started and must be reconciled before retry.', array( 'status' => 503 ) );
		}
		if ( 'pending' !== $readiness || 'pending' !== $upload_state ) {
			return new WP_Error( 'lms_document_staged_state_invalid', 'The staged LMS document is not ready for completion.', array( 'status' => 409 ) );
		}
		if ( ! hash_equals( (string) $document_upload['original_drive_id'], (string) $existing_staged->source_value ) ) {
			return new WP_Error( 'lms_document_processing_reconciliation_required', 'The staged document provider identity changed and requires reconciliation.', array( 'status' => 503 ) );
		}
		$maximum_size = self::lms_document_drive_byte_limit( $document_upload['declared_mime'], $document_upload['original_filename'] );
		if ( (int) $document_upload['declared_size'] > $maximum_size ) {
			return new WP_Error(
				'upload_size_limit',
				'The staged LMS document exceeds the configured processing limit.',
				array(
					'status'        => 413,
					'maximum_bytes' => $maximum_size,
				)
			);
		}

		try {
			$gdrive_api = Free_Library_Google_Drive_API::instance();
			if ( ! $gdrive_api->is_authorized() ) {
				return new WP_Error( 'gdrive_error', 'Google Drive is not configured for LMS document completion.', array( 'status' => 503 ) );
			}
			$details = $gdrive_api->get_file_details( $gdrive_id, 'id,name,mimeType,size,trashed,parents' );
		} catch ( Throwable $error ) {
			return new WP_Error( 'gdrive_details_failed', 'The LMS document provider details could not be verified.', array( 'status' => 502 ) );
		}
		if ( is_wp_error( $details ) || ! is_object( $details )
			|| ! method_exists( $details, 'getId' ) || ! method_exists( $details, 'getName' )
			|| ! method_exists( $details, 'getMimeType' ) || ! method_exists( $details, 'getSize' )
			|| ! method_exists( $details, 'getTrashed' ) || ! method_exists( $details, 'getParents' ) ) {
			return new WP_Error( 'gdrive_details_failed', 'The LMS document provider details could not be verified.', array( 'status' => 502 ) );
		}
		try {
			$provider_id      = (string) $details->getId();
			$provider_name    = (string) $details->getName();
			$provider_mime    = strtolower( trim( (string) $details->getMimeType() ) );
			$provider_trashed = $details->getTrashed();
			$provider_parents = $details->getParents();
		} catch ( Throwable $error ) {
			return new WP_Error( 'gdrive_details_failed', 'The LMS document provider details could not be verified.', array( 'status' => 502 ) );
		}
		if ( ! hash_equals( (string) $document_upload['original_drive_id'], $provider_id ) ) {
			return new WP_Error( 'provider_reference_mismatch', 'The provider object does not match the staged Library version.', array( 'status' => 409 ) );
		}
		if ( $provider_trashed ) {
			return new WP_Error( 'gdrive_file_trashed', 'The selected Google Drive file is in the trash.', array( 'status' => 409 ) );
		}
		if ( $provider_name !== (string) $document_upload['original_filename'] || $provider_mime !== (string) $document_upload['declared_mime'] ) {
			return new WP_Error( 'lms_document_provider_mismatch', 'The Drive document does not match its staged filename and MIME declaration.', array( 'status' => 415 ) );
		}
		$provider_size = call_user_func( $this->callbacks['gdrive_adoption_size'], $details );
		if ( is_wp_error( $provider_size ) ) {
			return $provider_size;
		}
		if ( $provider_size > $maximum_size ) {
			return new WP_Error(
				'upload_size_limit',
				'The Drive LMS document exceeds the configured processing limit.',
				array(
					'status'        => 413,
					'maximum_bytes' => $maximum_size,
				)
			);
		}
		if ( $provider_size !== (int) $document_upload['declared_size'] ) {
			return new WP_Error( 'lms_document_size_mismatch', 'The Drive document size does not match its staged declaration.', array( 'status' => 409 ) );
		}
		$original_folder = (string) $document_upload['resource_archive_folder_id'];
		if ( ! is_array( $provider_parents ) || ! in_array( $original_folder, $provider_parents, true ) ) {
			return new WP_Error( 'lms_document_archive_scope_mismatch', 'The raw LMS document is outside its private resource archive.', array( 'status' => 409 ) );
		}
		$folder_private = $gdrive_api->is_folder_private( $original_folder );
		if ( is_wp_error( $folder_private ) || true !== $folder_private ) {
			return new WP_Error( 'lms_document_archive_unavailable', 'The raw LMS document archive privacy could not be verified.', array( 'status' => 503 ) );
		}
		$object_private = $gdrive_api->is_folder_private( $gdrive_id );
		if ( is_wp_error( $object_private ) || true !== $object_private ) {
			return new WP_Error( 'lms_document_object_not_private', 'The raw LMS document is publicly or domain-shared.', array( 'status' => 503 ) );
		}

		if ( ! class_exists( 'Free_Library_Media_Service' ) ) {
			require_once __DIR__ . '/../services/class-free-library-media-service.php';
		}
		$processing_started     = false;
		$prepare_provider_write = function () use ( $gdrive_api, $existing_staged, &$staged_metadata, &$document_upload, &$processing_started, $staging ) {
			$destination = $gdrive_api->ensure_resource_archive_folder();
			if ( is_wp_error( $destination ) ) {
				return $destination;
			}
			$marked = $this->mark_lms_document_upload_processing( $existing_staged, $staged_metadata, $document_upload, $staging );
			if ( is_wp_error( $marked ) ) {
				return $marked;
			}
			$processing_started = true;
			return (string) $destination;
		};
		$media_service          = new Free_Library_Media_Service();
		try {
			$result = $media_service->process_gdrive_file(
				$gdrive_id,
				$auto_select_cover,
				true,
				false,
				array(
					'lms_document_upload'     => true,
					'expected_size'           => (int) $document_upload['declared_size'],
					'expected_sha256'         => $document_upload['expected_sha256'] ?? null,
					'expected_filename'       => (string) $document_upload['original_filename'],
					'expected_mime'           => (string) $document_upload['declared_mime'],
					'private_archive_purpose' => 'resource',
					'prepare_provider_write'  => $prepare_provider_write,
				)
			);
		} catch ( Throwable $error ) {
			if ( $processing_started ) {
				return new WP_Error( 'lms_document_processing_reconciliation_required', 'Document processing started and its provider outcome must be reconciled before retry.', array( 'status' => 503 ) );
			}
			return new WP_Error( 'lms_document_processing_failed', 'The LMS document could not be processed.', array( 'status' => 502 ) );
		}
		if ( is_wp_error( $result ) ) {
			if ( $processing_started ) {
				return new WP_Error(
					'lms_document_processing_reconciliation_required',
					'Document processing started and its provider outcome must be reconciled before retry.',
					array(
						'status' => 503,
						'cause'  => $result->get_error_code(),
					)
				);
			}
			return $result;
		}
		if ( ! $processing_started || ! is_array( $result ) || empty( $result['gdrive_file_id'] )
			|| 1 !== preg_match( '/^[a-f0-9]{64}$/D', (string) ( $result['original_sha256'] ?? '' ) )
			|| 1 !== preg_match( '/^[a-f0-9]{64}$/D', (string) ( $result['canonical_sha256'] ?? '' ) ) ) {
			return new WP_Error( 'lms_document_processing_reconciliation_required', 'Document processing did not produce a complete provider receipt.', array( 'status' => 503 ) );
		}

		$original_filename                      = ! empty( $result['original_filename'] ) ? (string) $result['original_filename'] : (string) $document_upload['original_filename'];
		$extension                              = strtolower( (string) pathinfo( $original_filename, PATHINFO_EXTENSION ) );
		$document_upload['upload_state']        = 'ready';
		$document_upload['original_sha256']     = (string) $result['original_sha256'];
		$document_upload['canonical_sha256']    = (string) $result['canonical_sha256'];
		$document_upload['canonical_size']      = (int) ( $result['canonical_size'] ?? 0 );
		$staged_metadata['upload_state']        = 'ready';
		$staged_metadata['provider']            = 'google_drive';
		$staged_metadata['lms_document_upload'] = $document_upload;
		// The item read asks for this mark and hands the file out itself.
		$staged_metadata['library_private'] = true;
		if ( ! empty( $result['thumbnail_path'] ) ) {
			$staged_metadata['staged_preview_path'] = (string) $result['thumbnail_path'];
		}
		if ( isset( $result['detected_pdf_features'] ) && is_array( $result['detected_pdf_features'] ) ) {
			$allowed_pdf_features  = array( 'ccitt_fax', 'flate', 'jbig2', 'jpeg2000_jpx', 'jpeg_dct' );
			$detected_pdf_features = array_values( array_unique( array_intersect( $allowed_pdf_features, $result['detected_pdf_features'] ) ) );
			sort( $detected_pdf_features, SORT_STRING );
			if ( $detected_pdf_features ) {
				$staged_metadata['detected_pdf_features'] = $detected_pdf_features;
			}
		}
		$version_data                    = array_merge(
			array(
				'item_id'           => 0,
				'author_id'         => $current_user_id,
				'file_type'         => $extension ? $extension : 'file',
				'source_type'       => 'google_drive',
				'source_value'      => (string) $result['gdrive_file_id'],
				'is_encrypted'      => ! empty( $result['is_encrypted'] ) ? 1 : 0,
				'original_filename' => $original_filename,
				'readiness_status'  => 'ready',
				'provider_managed'  => 1,
				'source_hash'       => hash( 'sha256', 'google_drive:' . (string) $result['gdrive_file_id'] ),
			),
			call_user_func( $this->callbacks['lms_version_fields'], $lms_context )
		);
		$version_data['source_metadata'] = wp_json_encode( $staged_metadata, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		$expected                        = Free_Library_Upload_Version_Persistence::postimage( $existing_staged, $version_data );
		$staged_row                      = null === $expected ? null : $staging->update(
			$staged_id,
			$version_data,
			array(
				'id'               => $staged_id,
				'item_id'          => 0,
				'author_id'        => $current_user_id,
				'source_type'      => 'google_drive',
				'source_value'     => (string) $document_upload['original_drive_id'],
				'readiness_status' => 'pending',
				'source_metadata'  => (string) ( $existing_staged->source_metadata ?? '' ),
			),
			$expected
		);
		if ( null === $staged_row ) {
			return new WP_Error( 'lms_document_processing_reconciliation_required', 'The processed document could not be committed to its staged version; reconcile the provider result before retry.', array( 'status' => 503 ) );
		}

		Free_Library_Origins::record_file(
			(int) $staged_id,
			array(
				'route'        => 'upload',
				'name'         => (string) ( $document_upload['arrival_name'] ?? $document_upload['original_filename'] ),
				'size_bytes'   => (int) $document_upload['declared_size'],
				'content_hash' => 'sha256:' . $result['original_sha256'],
			)
		);
		// What Drive said of the file is no part of the answer.
		unset( $result['arrival'] );
		$result['file_id']           = $staged_id;
		$result['staged_file_id']    = $staged_id;
		$result['document_checksum'] = array(
			'original_sha256'  => (string) $result['original_sha256'],
			'canonical_sha256' => (string) $result['canonical_sha256'],
			'original_bytes'   => (int) $document_upload['declared_size'],
			'canonical_bytes'  => (int) ( $result['canonical_size'] ?? 0 ),
		);
		unset( $result['cleanup_replacement_guard'], $result['cleanup_replaced_source'] );
		if ( array_key_exists( 'extracted_metadata', $result ) ) {
			$result['extracted_metadata'] = call_user_func( $this->callbacks['persist_extracted_toc_advisory'], $result['extracted_metadata'], $staged_id );
		}
		if ( ! $staging->is_current() ) {
			return new WP_Error( 'lms_document_processing_reconciliation_required', 'The processed document could not be committed to its staged version; reconcile the provider result before retry.', array( 'status' => 503 ) );
		}
		$result = array_merge( $result, call_user_func( $this->callbacks['canonical_version_payload'], $staged_row ) );
		return $result;
	}
}

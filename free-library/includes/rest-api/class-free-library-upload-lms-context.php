<?php
/**
 * Shared LMS upload context and claim admission for upload services.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Membership_Adapter' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-membership-adapter.php';
}

if ( ! class_exists( 'Free_Library_Group_Adapter' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-group-adapter.php';
}

if ( ! class_exists( 'Free_Library_Item_File_Service' ) ) {
	require_once dirname( __DIR__ ) . '/services/class-free-library-item-file-service.php';
}

if ( ! class_exists( 'Free_Library_Upload_Version_Persistence' ) ) {
	require_once dirname( __DIR__ ) . '/services/class-free-library-upload-version-persistence.php';
}

if ( ! class_exists( 'Free_Library_Download_Read_Context' ) ) {
	require_once dirname( __DIR__ ) . '/services/class-free-library-download-read-context.php';
}

if ( ! class_exists( 'Free_Library_LMS_Document_Upload_Service' ) ) {
	require_once dirname( __DIR__ ) . '/services/class-free-library-lms-document-upload-service.php';
}

if ( ! class_exists( 'Free_Library_LMS_Subtitle_Upload_Service' ) ) {
	require_once dirname( __DIR__ ) . '/services/class-free-library-lms-subtitle-upload-service.php';
}

if ( ! class_exists( 'Free_Library_GDrive_Adoption_Service' ) ) {
	require_once dirname( __DIR__ ) . '/services/class-free-library-gdrive-adoption-service.php';
}

if ( ! class_exists( 'Free_Library_YouTube_Upload_Claim_Service' ) ) {
	require_once dirname( __DIR__ ) . '/services/class-free-library-youtube-upload-claim-service.php';
}

/**
 * Shared LMS upload context and claim admission for upload services.
 */
final class Free_Library_Upload_LMS_Context {

	/**
	 * Resolve and authorize an LMS-owned upload identity. Generic Library
	 * uploads remain available, but the presence of lms_course_id switches the
	 * request to this fail-closed contract.
	 * A supplied expected_user_id must match the effective principal before any
	 * LMS fields are read; omission retains the existing lazy principal lookup.
	 *
	 * @param WP_REST_Request $request Upload request.
	 * @param bool            $required Whether owned course context is required.
	 * @param int|null        $principal_id Explicit verified principal.
	 * @param bool            $continuing_upload Whether this is an existing staged transfer.
	 * @return array<string,mixed>|null|WP_Error Checked LMS context, omission or finite refusal.
	 */
	public static function get_lms_upload_context( $request, $required = false, $principal_id = null, $continuing_upload = false ) {
		$params = $request->get_params();
		if ( array_key_exists( 'expected_user_id', $params ) ) {
			$expected_user_id = $params['expected_user_id'];
			if ( is_string( $expected_user_id ) && 1 === preg_match( '/^[1-9][0-9]*$/D', $expected_user_id )
				&& (string) (int) $expected_user_id === $expected_user_id ) {
				$expected_user_id = (int) $expected_user_id;
			}
			$valid_expected_user = is_int( $expected_user_id ) && $expected_user_id > 0;
			if ( $valid_expected_user && null === $principal_id ) {
				$principal_id = get_current_user_id();
			}
			if ( ! $valid_expected_user || $principal_id !== $expected_user_id ) {
				return new WP_Error(
					'rest_upload_principal_changed',
					__( 'The session changed. Reload before uploading.', 'free-library' ),
					array( 'status' => 403 )
				);
			}
		}

		$course_param = $request->get_param( 'lms_course_id' );
		$course_id    = is_scalar( $course_param ) ? (int) $course_param : 0;
		if ( $course_id < 1 ) {
			return $required
				? new WP_Error( 'lms_upload_context_required', 'An exact LMS course/entity upload context is required.', array( 'status' => 400 ) )
				: null;
		}
		if ( ! class_exists( 'Free_Library_LMS_Authoring_Adapter' ) ) {
			return new WP_Error( 'lms_upload_contract_unavailable', 'The LMS upload ownership service is unavailable.', array( 'status' => 503 ) );
		}

		$entity_type_param   = $request->get_param( 'lms_entity_type' );
		$entity_id_param     = $request->get_param( 'lms_entity_id' );
		$role_param          = $request->get_param( 'version_role' );
		$language_param      = $request->get_param( 'language_code' );
		$timeline_param      = $request->get_param( 'timeline_group' );
		$revision_param      = $request->get_param( 'expected_revision' );
		$authority_arguments = array(
			$course_id,
			sanitize_key( is_scalar( $entity_type_param ) ? (string) $entity_type_param : '' ),
			is_scalar( $entity_id_param ) ? (int) $entity_id_param : 0,
			sanitize_key( is_scalar( $role_param ) ? (string) $role_param : '' ),
			sanitize_text_field( is_scalar( $language_param ) ? (string) $language_param : '' ),
			sanitize_key( is_scalar( $timeline_param ) ? (string) $timeline_param : '' ),
			is_scalar( $revision_param ) ? (int) $revision_param : 0,
			null === $principal_id ? (int) get_current_user_id() : $principal_id,
		);
		$context             = $continuing_upload
			? Free_Library_LMS_Authoring_Adapter::revalidate_media_upload( ...$authority_arguments )
			: Free_Library_LMS_Authoring_Adapter::preflight_media_upload( ...$authority_arguments );
		if ( 'allow' !== ( $context['decision'] ?? '' ) ) {
			return self::lms_upload_context_error( $context );
		}

		return array(
			'course_id'         => (int) $context['course_id'],
			'entity_type'       => (string) $context['entity_type'],
			'entity_id'         => (int) $context['entity_id'],
			'role'              => (string) $context['role'],
			'language_code'     => (string) $context['language_code'],
			'timeline_group'    => (string) $context['timeline_group'],
			'expected_revision' => (int) $context['expected_revision'],
			'source_version_id' => ! empty( $context['source_version_id'] ) ? (int) $context['source_version_id'] : null,
		);
	}

	/**
	 * Normalize the fixed internal preflight or continuation decision.
	 *
	 * @param array<string,mixed> $input Upload fields.
	 * @param int                 $actor Verified delegated actor.
	 * @param bool                $continuing_upload Whether bytes were already staged.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function delegated_upload_context( array $input, int $actor, bool $continuing_upload ): array|WP_Error {
		$request = new WP_REST_Request( 'POST' );
		foreach ( $input as $key => $value ) {
			$request->set_param( $key, $value );
		}
		$context = self::get_lms_upload_context( $request, true, $actor, $continuing_upload );
		if ( is_array( $context ) ) {
			$context['source_version_id'] = (int) ( $context['source_version_id'] ?? 0 );
			return $context;
		}
		return is_wp_error( $context ) ? $context : new WP_Error( 'lms_upload_context_required', 'An exact LMS upload context is required.', array( 'status' => 400 ) );
	}

	/**
	 * Map the adapter's finite decision to the established REST error contract.
	 *
	 * @param mixed $result Raw adapter decision.
	 * @return WP_Error Existing finite REST refusal.
	 */
	public static function lms_upload_context_error( $result ) {
		if ( ! is_array( $result ) || 'deny' !== ( $result['decision'] ?? '' ) ) {
			return new WP_Error( 'lms_upload_contract_unavailable', 'The LMS upload ownership service is unavailable.', array( 'status' => 503 ) );
		}

		$reason = (string) ( $result['reason'] ?? '' );
		switch ( $reason ) {
			case 'course_not_found':
				return new WP_Error( 'course_not_found', 'Course not found.', array( 'status' => 404 ) );
			case 'policy_denied':
				return new WP_Error( 'forbidden_lms_upload', 'You cannot upload media for this course.', array( 'status' => 403 ) );
			case 'invalid_localization_entity':
				return new WP_Error( 'invalid_localization_entity', 'Invalid entity_type.', array( 'status' => 400 ) );
			case 'localization_entity_not_found':
				return new WP_Error( 'localization_entity_not_found', 'Entity does not belong to this course.', array( 'status' => 404 ) );
			case 'invalid_media_role':
				return new WP_Error( 'invalid_media_role', 'Invalid media track role.', array( 'status' => 400 ) );
			case 'course_media_language_required':
				return new WP_Error(
					'course_media_language_required',
					'Media must use the course source language or an enabled target language.',
					array(
						'status'   => 409,
						'language' => (string) ( $result['language_code'] ?? '' ),
					)
				);
			case 'expected_revision_required':
				return new WP_Error(
					'expected_revision_required',
					'expected_revision is required for this write.',
					array(
						'status'           => 428,
						'content_revision' => (int) ( $result['current_revision'] ?? 0 ),
					)
				);
			case 'course_revision_conflict':
				return new WP_Error(
					'course_revision_conflict',
					'The course changed after it was read.',
					array(
						'status'            => 409,
						'expected_revision' => (int) ( $result['expected_revision'] ?? 0 ),
						'content_revision'  => (int) ( $result['current_revision'] ?? 0 ),
					)
				);
			case 'source_version_required':
				return new WP_Error( 'translated_document_source_required', 'A translated document requires the current canonical source material version.', array( 'status' => 409 ) );
			case 'media_upload_context_required':
			case 'invalid_request':
				return new WP_Error( 'media_upload_context_required', 'Uploads require a positive course/entity identity, exact timeline, and expected_revision.', array( 'status' => 400 ) );
			case 'context_invalid':
				return new WP_Error( 'lms_upload_context_invalid', 'The LMS rejected the upload context.', array( 'status' => 409 ) );
			default:
				return new WP_Error( 'lms_upload_contract_unavailable', 'The LMS upload ownership service is unavailable.', array( 'status' => 503 ) );
		}
	}

	/**
	 * Select the version columns owned by the checked LMS upload context.
	 *
	 * @param mixed $context Checked LMS context values.
	 * @return array<string,mixed> LMS version fields with retained raw context values.
	 */
	public static function lms_version_fields( $context ) {
		return array(
			'version_role'      => $context['role'],
			'language_code'     => $context['language_code'],
			'timeline_group'    => $context['timeline_group'],
			'source_version_id' => ! empty( $context['source_version_id'] ) ? (int) $context['source_version_id'] : null,
		);
	}

	/**
	 * Bound orphaned provider sessions and unattached uploads per account.
	 *
	 * @param wpdb|null                                    $database Original database port when the caller owns a context.
	 * @param Free_Library_Upload_Version_Persistence|null $staging Original upload identity context.
	 * @return true|WP_Error Capacity acknowledgement or a finite refusal.
	 */
	public static function assert_staging_capacity( $database = null, ?Free_Library_Upload_Version_Persistence $staging = null ) {
		$capacity_unavailable = new WP_Error(
			'staged_upload_capacity_unavailable',
			__( 'Staged-upload capacity is temporarily unavailable. Please try again.', 'free-library' ),
			array( 'status' => 503 )
		);
		if ( null !== $staging && ! $staging->is_current() ) {
			return $capacity_unavailable;
		}
		$editor = free_library_is_editor_or_admin();
		if ( null !== $staging && ! $staging->is_current() ) {
			return $capacity_unavailable;
		}
		if ( $editor ) {
			return true;
		}

		$database       = null === $database ? $GLOBALS['wpdb'] : $database;
		$versions_table = Free_Library_Database::instance()->get_table_name( 'item_versions' );
		$threshold      = wp_date( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS );
		$actor_id       = get_current_user_id();
		if ( null !== $staging && ! $staging->is_current() ) {
			return $capacity_unavailable;
		}

		try {
			$sql = $database->prepare(
				'SELECT COUNT(*) FROM %i WHERE item_id = 0 AND author_id = %d AND date_created >= %s',
				$versions_table,
				$actor_id,
				$threshold
			);
			if ( null !== $staging && ! $staging->is_current() ) {
				return $capacity_unavailable;
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Fixed capacity lookup prepared immediately above.
			$raw_count = $database->get_var( $sql );
		} catch ( Throwable $error ) {
			return $capacity_unavailable;
		}
		if ( ! self::upload_database_diagnostic_is_clean( $database ) || ( null !== $staging && ! $staging->is_current() ) || ! self::upload_database_diagnostic_is_clean( $database ) ) {
			return $capacity_unavailable;
		}

		$valid_count = ( is_int( $raw_count ) && 0 <= $raw_count )
			|| ( is_string( $raw_count ) && '' !== $raw_count && 1 === preg_match( '/\A[0-9]+\z/', $raw_count ) );
		if ( ! $valid_count ) {
			return $capacity_unavailable;
		}

		$count = (int) $raw_count;
		$limit = max( 1, (int) apply_filters( 'free_library_daily_staged_upload_limit', 10, $actor_id ) );
		if ( null !== $staging && ! $staging->is_current() ) {
			return $capacity_unavailable;
		}
		if ( $count >= $limit ) {
			return new WP_Error(
				'staged_upload_limit',
				'The daily staged-upload limit has been reached. Attach or remove existing uploads before continuing.',
				array(
					'status' => 429,
					'limit'  => $limit,
				)
			);
		}

		return true;
	}

	/**
	 * Encode the current LMS upload claim alongside caller-owned metadata.
	 *
	 * @param mixed $context Checked LMS context values.
	 * @param mixed $extra Caller-owned metadata array.
	 * @return string|false Encoded metadata or the native JSON encoding failure.
	 */
	public static function lms_claim_metadata( $context, $extra = array() ) {
		return wp_json_encode(
			array_merge(
				$extra,
				array(
					'lms_upload_claim' => array(
						'course_id'          => (int) $context['course_id'],
						'entity_type'        => $context['entity_type'],
						'entity_id'          => (int) $context['entity_id'],
						'role'               => $context['role'],
						'language_code'      => $context['language_code'],
						'timeline_group'     => $context['timeline_group'],
						'source_version_id'  => ! empty( $context['source_version_id'] ) ? (int) $context['source_version_id'] : 0,
						'expected_revision'  => (int) $context['expected_revision'],
						'claimed_by_user_id' => get_current_user_id(),
						'claimed_at_gmt'     => current_time( 'mysql', true ),
					),
				)
			),
			JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
		);
	}

	/**
	 * Return a generic adoption error without exposing provider or database details.
	 *
	 * @param string $code Existing finite adoption code.
	 * @param int    $status Existing HTTP status.
	 * @return WP_Error Generic provider-adoption refusal.
	 */
	public static function gdrive_adoption_error( $code, $status ) {
		return new WP_Error( (string) $code, 'The existing Drive file could not be adopted at this time. Please retry.', array( 'status' => (int) $status ) );
	}

	/**
	 * Normalize a provider size only after proving its decimal representation.
	 *
	 * @param mixed $details Raw provider file result.
	 * @return int|WP_Error Positive byte count or finite refusal.
	 */
	public static function gdrive_adoption_size( $details ) {
		$raw_size = $details->getSize();
		if ( ( ! is_int( $raw_size ) && ! is_string( $raw_size ) ) || ! preg_match( '/^[0-9]+$/', trim( (string) $raw_size ) ) || (int) $raw_size < 1 ) {
			return new WP_Error( 'gdrive_file_size_invalid', 'The selected Drive file has no valid positive binary size.', array( 'status' => 422 ) );
		}

		return (int) $raw_size;
	}

	/**
	 * Prevent a completion request from swapping provider objects or entities.
	 *
	 * @param mixed               $version Raw staged database row.
	 * @param array<string,mixed> $context Checked LMS upload context.
	 * @param string              $source_type Expected canonical source type.
	 * @return true|WP_Error Claim proof or finite refusal.
	 */
	public static function assert_staged_lms_claim( $version, $context, $source_type ) {
		if ( ! $version || 0 !== (int) $version->item_id || (string) $source_type !== (string) $version->source_type ) {
			return new WP_Error( 'lms_staged_version_mismatch', 'The staged Library version does not match this provider upload.', array( 'status' => 409 ) );
		}
		$metadata = json_decode( (string) ( $version->source_metadata ?? '' ), true );
		$claim    = is_array( $metadata ) ? (array) ( $metadata['lms_upload_claim'] ?? array() ) : array();
		$exact    = (int) ( $claim['course_id'] ?? 0 ) === (int) $context['course_id']
			&& (string) ( $claim['entity_type'] ?? '' ) === (string) $context['entity_type']
			&& (int) ( $claim['entity_id'] ?? 0 ) === (int) $context['entity_id']
			&& (string) ( $claim['role'] ?? '' ) === (string) $context['role']
			&& (string) ( $claim['language_code'] ?? '' ) === (string) $context['language_code']
			&& (string) ( $claim['timeline_group'] ?? '' ) === (string) $context['timeline_group']
			&& (string) ( $version->version_role ?? '' ) === (string) $context['role']
			&& (string) ( $version->language_code ?? '' ) === (string) $context['language_code']
			&& (string) ( $version->timeline_group ?? '' ) === (string) $context['timeline_group'];
		if ( ! $exact ) {
			return new WP_Error( 'lms_upload_claim_mismatch', 'The staged Library version belongs to a different LMS entity or track.', array( 'status' => 409 ) );
		}
		if ( 'translated_document' === $context['role'] && (int) $version->source_version_id !== (int) $context['source_version_id'] ) {
			return new WP_Error( 'translated_document_lineage_mismatch', 'The staged translated document no longer targets the current source material version.', array( 'status' => 409 ) );
		}
		return true;
	}

	/**
	 * Observe a fresh typed diagnostic on the explicitly captured database port.
	 *
	 * @param wpdb $database Original database port.
	 * @return bool Whether this observed diagnostic is an exactly empty string.
	 * @phpstan-impure
	 */
	public static function upload_database_diagnostic_is_clean( $database ): bool {
		$state = get_object_vars( $database );
		return array_key_exists( 'last_error', $state ) && '' === $state['last_error'];
	}

}

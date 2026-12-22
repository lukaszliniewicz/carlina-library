<?php
/**
 * A synthetic reader context for an exact authorized LMS working version.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** No Library item is created or passed to the ordinary item read service. */
final class Free_Library_LMS_Reader_Preview_Service {
	/**
	 * Reads files that stay in a server folder.
	 *
	 * @var Free_Library_Linked_File_Service|null
	 */
	private $linked_files;

	/**
	 * Capture an optional reader of linked files.
	 *
	 * @param Free_Library_Linked_File_Service|null $linked_files Reader, or null to make one when it is needed.
	 */
	public function __construct( $linked_files = null ) {
		$this->linked_files = $linked_files;
	}

	/**
	 * Build the existing reader DTO with an explicit private working context.
	 *
	 * @param int $version_id Exact canonical version identity.
	 * @param int $course_id Exact explicit working course context.
	 * @return array<string,mixed>|WP_Error
	 */
	public function get_payload( int $version_id, int $course_id ) {
		$navigation = new Free_Library_Version_Navigation_Service();
		$version    = $navigation->authorize_working_version( $version_id, $course_id );
		if ( is_wp_error( $version ) ) {
			return $version;
		}
		$toc = $navigation->read( $version_id, $course_id );
		if ( is_wp_error( $toc ) ) {
			return $toc;
		}
		if ( ! in_array( $toc['format'], array( 'pdf', 'epub' ), true ) || ! in_array( (string) $version->source_type, array( 'local_file', 'media_library_id', 'google_drive', 'source_object' ), true ) ) {
			return new WP_Error( 'reader_preview_format_unsupported', __( 'The working reader format is unavailable.', 'free-library' ), array( 'status' => 415 ) );
		}
		$fresh = $navigation->authorize_working_version( $version_id, $course_id );
		if ( is_wp_error( $fresh ) ) {
			return $fresh;
		}
		$identity = new Free_Library_Version_TOC_Service();
		if ( ! hash_equals( $identity->source_fingerprint( $version ), $identity->source_fingerprint( $fresh ) ) || (int) $version->item_id !== (int) $fresh->item_id ) {
			return new WP_Error( 'navigation_source_changed', __( 'The working reader source changed.', 'free-library' ), array( 'status' => 409 ) );
		}
		// As in the reader: a file that cannot be loaded would only fail with a general sentence.
		if ( 'source_object' === $fresh->source_type ) {
			$linked = ( $this->linked_files ?? new Free_Library_Linked_File_Service() )->inspect( $fresh );
			if ( 'ok' !== $linked['state'] ) {
				return Free_Library_Linked_File_Service::refusal( $linked['state'], $linked['retry_after'] );
			}
		}
		$query = array(
			'lms_course_id' => $course_id,
		);
		if ( class_exists( 'Free_Library_OAuth_Context' ) && null !== Free_Library_OAuth_Context::current() ) {
			$capability = class_exists( 'Free_Library_Media_Capability' )
				? Free_Library_Media_Capability::issue_working( $version_id, $course_id, (string) ( $fresh->_lms_reader_authority ?? '' ) )
				: '';
			if ( '' === $capability ) {
				return new WP_Error( 'reader_capability_failed', __( 'The protected reader URL could not be created.', 'free-library' ), array( 'status' => 500 ) );
			}
			$query['media_cap'] = $capability;
		} else {
			$query['_wpnonce'] = wp_create_nonce( 'wp_rest' );
		}
		if ( 'preview' === ( $fresh->_lms_reader_authority ?? '' ) ) {
			$query['view'] = 'working_draft';
		}
		$filename = sanitize_text_field( wp_basename( str_replace( '\\', '/', (string) ( $fresh->original_filename ?? '' ) ) ) );
		if ( '' === $filename ) {
			$filename = 'document.' . $toc['format'];
		}
		$dto = array(
			'id'                => $version_id,
			'item_id'           => 0,
			'file_type'         => (string) $fresh->file_type,
			'source_type'       => (string) $fresh->source_type,
			'is_encrypted'      => (bool) ( $fresh->is_encrypted ?? false ),
			'original_filename' => $filename,
			'language_code'     => (string) ( $fresh->language_code ?? '' ),
			'variant_label'     => sanitize_text_field( (string) ( $fresh->variant_label ?? '' ) ),
			'version_role'      => (string) ( $fresh->version_role ?? 'main' ),
			'is_primary'        => (bool) ( $fresh->is_primary ?? false ),
			'readiness_status'  => 'ready',
			'format'            => $toc['format'],
		);
		return array(
			'asset_url'          => add_query_arg( $query, rest_url( 'free-library/v1/downloads/version/' . $version_id ) ),
			'format'             => $toc['format'],
			'item'               => array(
				'id'           => 0,
				'title'        => $filename,
				'slug'         => '',
				'visibility'   => 'private',
				'can_share'    => false,
				'can_edit'     => false,
				'permalink'    => '',
				'authors_full' => array(),
				'date_display' => '',
				'publisher'    => '',
				'identifier_1' => '',
				'identifier_2' => '',
			),
			'version'            => $dto,
			'available_versions' => array( $dto ),
			'toc'                => empty( $toc['entries'] ) ? null : $toc['entries'],
			'reading_context'    => array(
				'type'      => 'lms_working',
				'course_id' => $course_id,
			),
		);
	}
}

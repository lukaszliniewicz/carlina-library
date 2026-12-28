<?php
/**
 * Builds document-resource descriptors from canonical Library item and version records.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/core/class-free-library-derived-editions.php';

if ( ! class_exists( 'Free_Library_Version_Withdrawal' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-version-withdrawal.php';
}

/**
 * Document resource descriptor boundary.
 *
 * Describes one independently selectable Library document (an item of
 * ordinary content type) for translation-aware consumers such as the LMS
 * resolver. Entry points are static so host adapters can call them
 * without constructing a service. Item metadata and file content policies
 * are enforced independently through the canonical policy service, and the
 * supplied actor must equal the current policy principal. Explicit version
 * pins are validated exactly (integer identity, membership, main document
 * role, readiness, access) with no fallback to other files. Discovery lists
 * only ready main document formats and exposes nothing (not even IDs or
 * counts) when content access is denied. Delivery reuses the canonical
 * reader route and capability-bearing download URLs; raw storage references
 * and credentials never enter the descriptor. Related items are
 * metadata-filtered summaries with no recursive graph. No DDL.
 */
class Free_Library_Document_Resource_Service {

	/**
	 * Maximum related item summaries loaded for one descriptor.
	 *
	 * @var int
	 */
	const MAX_RELATED = 50;

	/**
	 * Maximum contributor rows loaded for one item.
	 *
	 * @var int
	 */
	const MAX_CONTRIBUTORS = 200;

	/**
	 * Maximum explicit version pins accepted for one request.
	 *
	 * @var int
	 */
	const MAX_VERSION_PINS = 20;

	/**
	 * Main-role file types that are never document formats.
	 *
	 * @return string[]
	 */
	public static function non_document_file_types() {
		return array( 'video', 'mp4', 'video/mp4', 'youtube' );
	}

	/**
	 * Describe one item.
	 *
	 * @param mixed $item_id     Raw catalogue item identifier, validated and cast before lookup.
	 * @param mixed $user_id     Explicit principal (0 = current user), checked against the current policy principal.
	 * @param mixed $version_ids Raw requested IDs must be exact integers; an empty array discovers eligible versions.
	 * @param mixed $context     Requested context passed to the existing policy checks, which distinguish view and edit.
	 * @param mixed $share_token Optional raw bearer for the target item only; never grants edit context or enters returned descriptors.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function describe( $item_id, $user_id = 0, $version_ids = array(), $context = 'view', $share_token = '' ) {
		try {
			return self::describe_item( $item_id, $user_id, $version_ids, $context, $share_token, true );
		} catch ( Throwable $error ) {
			return self::item_unavailable_error();
		}
	}

	/**
	 * Perform one descriptor read, optionally omitting related summaries.
	 *
	 * @param mixed $item_id Raw catalogue item identifier.
	 * @param mixed $user_id Explicit principal.
	 * @param mixed $version_ids Requested exact version pins.
	 * @param mixed $context Requested policy context.
	 * @param mixed $share_token Target-item bearer.
	 * @param bool  $include_related Whether related item summaries are consumed.
	 * @param bool  $refuse_withdrawn_pins Whether a pin withdrawn from readers is refused (new course links).
	 * @return array<string,mixed>|WP_Error
	 */
	private static function describe_item( $item_id, $user_id, $version_ids, $context, $share_token, $include_related, $refuse_withdrawn_pins = false ) {
		global $wpdb;
		$db          = Free_Library_Database::instance();
		$items_table = $db->get_table_name( 'items' );

		$item_id = (int) $item_id;
		if ( $item_id <= 0 ) {
			return new WP_Error( 'document_resource_item_invalid', __( 'A valid item ID is required.', 'free-library' ), array( 'status' => 400 ) );
		}
		// Policy decisions are evaluated for the current user internally, so
		// a supplied actor must equal that principal rather than silently
		// evaluating as someone else.
		$current_user = (int) get_current_user_id();
		if ( (int) $user_id > 0 && (int) $user_id !== $current_user ) {
			return new WP_Error( 'document_resource_principal_mismatch', __( 'The supplied actor does not match the current user.', 'free-library' ), array( 'status' => 403 ) );
		}
		$effective_user = $current_user;
		if ( ! in_array( $context, array( 'view', 'edit' ), true ) ) {
			$context = 'view';
		}
		$share_token = ( is_string( $share_token ) || is_numeric( $share_token ) ) ? (string) $share_token : '';

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table identifier is fixed by Free_Library_Database; the ID remains a prepared value.
		$item = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$items_table} WHERE id = %d", $item_id ) );
		if ( ! empty( $wpdb->last_error ) ) {
			return new WP_Error( 'document_resource_unavailable', __( 'The item could not be loaded.', 'free-library' ), array( 'status' => 500 ) );
		}
		if ( null === $item ) {
			return new WP_Error( 'document_resource_not_found', __( 'The Library item does not exist.', 'free-library' ), array( 'status' => 404 ) );
		}
		if ( ! is_object( $item ) || self::admit_database_id( $item->id ?? null ) !== $item_id ) {
			return self::item_unavailable_error();
		}
		if ( 'publish' !== (string) ( $item->status ?? '' ) && ! Free_Library_Policy_Service::allows_publication_state( $item, $effective_user ) ) {
			return new WP_Error( 'document_resource_not_found', __( 'The Library item does not exist.', 'free-library' ), array( 'status' => 404 ) );
		}

		$metadata_decision = Free_Library_Policy_Service::decide_item_metadata_view( $item, $share_token );
		if ( self::metadata_read_is_unavailable( $metadata_decision ) ) {
			return self::item_unavailable_error();
		}
		if ( ! self::decision_allows( $metadata_decision ) ) {
			if ( Free_Library_Policy_Service::conceals_item( $item ) ) {
				return new WP_Error( 'document_resource_not_found', __( 'The Library item does not exist.', 'free-library' ), array( 'status' => 404 ) );
			}
			return new WP_Error( 'document_resource_forbidden', __( 'You do not have permission to view this item.', 'free-library' ), array( 'status' => 403 ) );
		}

		// A view bearer never grants edit context: edit authority stays with
		// the ordinary principal boundary.
		if ( 'edit' === $context && ! free_library_user_can_edit_item( $item, array(), $effective_user ) ) {
			return new WP_Error( 'document_resource_edit_forbidden', __( 'You do not have permission to edit this item.', 'free-library' ), array( 'status' => 403 ) );
		}

		// Content access is independent from metadata access. Reader and
		// download URLs are only minted when the matching decision allows.
		$read_decision     = Free_Library_Policy_Service::decide_item_content_read( $item, $share_token );
		$can_read          = self::decision_allows( $read_decision );
		$download_decision = Free_Library_Policy_Service::decide_item_content_download( $item, $share_token );
		$can_download      = self::decision_allows( $download_decision );

		$requested = self::normalize_version_ids( $version_ids );
		if ( is_wp_error( $requested ) ) {
			return $requested;
		}

		$versions = self::load_versions( $item_id, $requested );
		if ( is_wp_error( $versions ) ) {
			return $versions;
		}
		// A pin on a waiting edition answers as a pin on no file, except to those
		// who may edit the item, who are told that it is not ready (ADR-0209).
		$versions = array_values(
			array_filter(
				$versions,
				static fn( array $version ): bool => Free_Library_Derived_Editions::WAITING !== ( $version['readiness_status'] ?? '' )
					|| Free_Library_Policy_Service::allows_version_state( $version, $item, $effective_user )
			)
		);

		if ( ! empty( $requested ) ) {
			$selected = self::select_pinned_versions( $versions, $requested, $can_read, $can_download, $refuse_withdrawn_pins );
			if ( is_wp_error( $selected ) ) {
				return $selected;
			}
		} elseif ( ! $can_read && ! $can_download ) {
			// Metadata-only callers learn nothing about the file graph: no
			// IDs, counts, names, or formats.
			$selected = array();
		} else {
			$selected = self::discover_main_versions( $versions );
		}

		$version_entries    = array();
		$has_content_access = false;
		foreach ( $selected as $version ) {
			$entry = self::format_version( $item, $version, $can_read, $can_download, $share_token );
			if ( ! empty( $entry['reader_url'] ) || ! empty( $entry['download_url'] ) ) {
				$has_content_access = true;
			}
			$version_entries[] = $entry;
		}

		$contributors = self::load_contributors( $item_id );
		if ( is_wp_error( $contributors ) ) {
			return $contributors;
		}

		$descriptor = array(
			'item_id'        => $item_id,
			'title'          => stripslashes( (string) ( $item->title ?? '' ) ),
			'language_codes' => self::item_language_codes( $item ),
			'edition_label'  => stripslashes( (string) ( $item->date_display ?? '' ) ),
			'contributors'   => $contributors,
			'provenance'     => self::read_provenance( $item ),
			'rights'         => self::read_rights( $item ),
			'permalink'      => free_library_get_item_permalink( isset( $item->slug ) ? $item->slug : $item_id ),
			'metadata_only'  => ! $has_content_access,
			'versions'       => $version_entries,
		);
		if ( $include_related ) {
			$related_items = self::load_related( $item, $share_token, $effective_user );
			if ( is_wp_error( $related_items ) ) {
				return $related_items;
			}
			$descriptor['related_items'] = $related_items;
		}
		return $descriptor;
	}

	/**
	 * Describe one independently public document resource without inheriting
	 * editor, bearer, membership, or request-local metadata visibility.
	 *
	 * @param mixed            $item_id     Raw catalogue item identifier checked against the canonical item row.
	 * @param array<int,mixed> $version_ids Explicit pins delegated to the canonical descriptor validator.
	 * @return array<string,mixed>|WP_Error Public descriptor or one fixed unavailable refusal.
	 */
	public static function describe_public_resource( $item_id, array $version_ids = array() ) {
		return self::describe_admitted_resource( $item_id, $version_ids, false );
	}

	/**
	 * Describe an independently owned public or member-accessible LMS resource.
	 *
	 * @param mixed            $item_id     Raw catalogue item identifier checked against the canonical item row.
	 * @param array<int,mixed> $version_ids Explicit pins delegated to the canonical descriptor validator.
	 * @return array<string,mixed>|WP_Error Redacted descriptor or one fixed unavailable refusal.
	 */
	public static function describe_linkable_resource( $item_id, array $version_ids = array() ) {
		return self::describe_admitted_resource( $item_id, $version_ids, true );
	}

	/**
	 * Apply one admission policy, then share the canonical descriptor validation.
	 *
	 * @param mixed            $item_id Raw item identifier.
	 * @param array<int,mixed> $version_ids Exact requested version pins.
	 * @param bool             $linkable Whether to apply member-capable LMS link admission.
	 * @return array<string,mixed>|WP_Error Redacted descriptor or a fixed refusal.
	 */
	private static function describe_admitted_resource( $item_id, array $version_ids, $linkable ) {
		global $wpdb;

		$error_code = $linkable ? 'linkable_document_resource_unavailable' : 'public_document_resource_unavailable';
		$message    = $linkable
			? __( 'The linkable document resource is unavailable.', 'free-library' )
			: __( 'The public document resource is unavailable.', 'free-library' );
		$make_error = static function ( $status ) use ( $error_code, $message ) {
			return new WP_Error( $error_code, $message, array( 'status' => (int) $status ) );
		};
		if ( $linkable && ( ! is_int( $item_id ) && ( ! is_string( $item_id ) || ! preg_match( '/^[1-9][0-9]*$/', $item_id ) ) ) ) {
			return $make_error( 403 );
		}
		$item_id = (int) $item_id;
		if ( $item_id <= 0 ) {
			return $make_error( 403 );
		}

		try {
			$db          = Free_Library_Database::instance();
			$items_table = $db->get_table_name( 'items' );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table identifier is fixed by Free_Library_Database; the ID remains a prepared value.
			$item = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$items_table} WHERE id = %d", $item_id ) );
		} catch ( Throwable $error ) {
			return $make_error( 503 );
		}
		if ( ! empty( $wpdb->last_error ) ) {
			return $make_error( 503 );
		}
		if ( ! is_object( $item ) ) {
			return $make_error( 403 );
		}
		if ( $linkable ) {
			$item_record_id = $item->id ?? null;
			if ( ( ! is_int( $item_record_id ) && ( ! is_string( $item_record_id ) || ! preg_match( '/^[1-9][0-9]*$/', $item_record_id ) ) )
				|| (int) $item_record_id !== $item_id ) {
				return $make_error( 403 );
			}
		}

		$content_access = null;
		if ( $linkable ) {
			try {
				$link_decision = Free_Library_Policy_Service::decide_item_resource_link( $item );
			} catch ( Throwable $error ) {
				return $make_error( 503 );
			}
			if ( ! self::is_valid_link_policy_decision( $link_decision ) ) {
				return $make_error( 503 );
			}
			$reason_code = $link_decision['reason']['code'];
			if ( true !== $link_decision['allowed'] ) {
				$unavailable_reasons = array(
					'item_resource_link_policy_unknown',
					'item_resource_link_query_failed',
					'item_resource_link_unavailable',
				);
				return $make_error( in_array( $reason_code, $unavailable_reasons, true ) || ! empty( $wpdb->last_error ) ? 503 : 403 );
			}
			if ( 'item_resource_link_allowed' !== $reason_code ) {
				return $make_error( 503 );
			}
			$content_access = $link_decision['factors']['content_access'] ?? null;
			if ( ! in_array( $content_access, array( 'public', 'members_only' ), true ) || ! empty( $wpdb->last_error ) ) {
				return $make_error( 503 );
			}
		} else {
			try {
				$index_decision = Free_Library_Policy_Service::decide_item_index( $item );
			} catch ( Throwable $error ) {
				return $make_error( 503 );
			}
			if ( ! empty( $wpdb->last_error ) || 'item_index_query_failed' === ( $index_decision['reason']['code'] ?? '' ) ) {
				return $make_error( 503 );
			}
			if ( true !== ( $index_decision['allowed'] ?? null ) ) {
				return $make_error( 403 );
			}

			try {
				$catalogue_visibility = get_option( 'free_library_catalogue_visibility', 'public' );
				$access_visibility    = get_option( 'free_library_access_visibility', 'public' );
			} catch ( Throwable $error ) {
				return $make_error( 503 );
			}
			$access_level   = $item->access_level ?? 'default';
			$public_content = 'public' === $access_level
				|| (
					'default' === $access_level
					&& 'public' === $catalogue_visibility
					&& 'public' === $access_visibility
				);
			if ( ! $public_content ) {
				return $make_error( 403 );
			}
		}

		try {
			// Admission describes a new or republished course link, so a pin
			// withdrawn from readers is refused here; ordinary describe() keeps
			// resolving existing pins for course history.
			$descriptor = self::describe_item( $item_id, (int) get_current_user_id(), $version_ids, 'view', '', false, true );
		} catch ( Throwable $error ) {
			return $make_error( 503 );
		}
		if ( is_wp_error( $descriptor ) ) {
			$error_code            = $descriptor->get_error_code();
			$error_data            = $descriptor->get_error_data();
			$error_status          = is_array( $error_data ) && isset( $error_data['status'] ) ? (int) $error_data['status'] : 0;
			$pin_validation_errors = array(
				'document_resource_versions_invalid',
				'document_resource_versions_too_many',
				'document_resource_version_invalid',
				'document_resource_version_role',
				'document_resource_version_format',
				'document_resource_version_not_ready',
				'document_resource_version_withdrawn',
			);
			if ( in_array( $error_code, $pin_validation_errors, true ) && in_array( $error_status, array( 400, 409 ), true ) ) {
				return $linkable ? $make_error( $error_status ) : $descriptor;
			}
			if ( 403 === $error_status || 404 === $error_status ) {
				return $make_error( 403 );
			}
			return $make_error( 503 );
		}
		if ( ! isset( $descriptor['versions'] ) || ! is_array( $descriptor['versions'] ) ) {
			return $make_error( 503 );
		}
		if ( ! empty( $wpdb->last_error ) ) {
			return $make_error( 503 );
		}
		if ( empty( $descriptor['versions'] ) ) {
			return $make_error( 403 );
		}

		$version_fields  = array_fill_keys(
			array( 'id', 'language_codes', 'file_type', 'label', 'reader_url', 'download_url', 'external_url' ),
			true
		);
		$public_versions = array();
		foreach ( $descriptor['versions'] as $version ) {
			if ( ! is_array( $version ) ) {
				return $make_error( 503 );
			}

			$has_hosted_access = ( isset( $version['reader_url'] ) && is_string( $version['reader_url'] ) && '' !== $version['reader_url'] )
				|| ( isset( $version['download_url'] ) && is_string( $version['download_url'] ) && '' !== $version['download_url'] );
			$has_external_link = isset( $version['external_url'] ) && is_string( $version['external_url'] ) && '' !== $version['external_url'];
			if ( ! $has_hosted_access && ! $has_external_link ) {
				return $make_error( 403 );
			}
			$public_versions[] = array_intersect_key( $version, $version_fields );
		}

		$public_fields     = array_fill_keys(
			array( 'item_id', 'title', 'language_codes', 'edition_label', 'contributors', 'provenance', 'rights', 'permalink', 'metadata_only', 'versions' ),
			true
		);
		$public_descriptor = array_intersect_key( $descriptor, $public_fields );
		if ( count( $public_descriptor ) !== count( $public_fields ) ) {
			return $make_error( 503 );
		}
		$public_descriptor['versions'] = $public_versions;
		if ( $linkable ) {
			$public_descriptor['content_access'] = $content_access;
		}
		return $public_descriptor;
	}

	/**
	 * Reject malformed envelopes before trusting a link admission decision.
	 *
	 * @param mixed $decision Candidate canonical policy result.
	 * @return bool
	 */
	private static function is_valid_link_policy_decision( $decision ): bool {
		if ( ! is_array( $decision ) ) {
			return false;
		}

		$reason = $decision['reason'] ?? null;
		return 1 === ( $decision['schema_version'] ?? null )
			&& 'resource.link' === ( $decision['operation'] ?? null )
			&& is_bool( $decision['allowed'] ?? null )
			&& is_array( $decision['factors'] ?? null )
			&& is_array( $reason )
			&& is_string( $reason['code'] ?? null )
			&& 'canonical_policy_service.item_resource_link' === ( $decision['authority'] ?? null );
	}

	/**
	 * Resolve a host source-version reference to one exact canonical Library version.
	 *
	 * The lookup is bounded to one item and refuses when an exact ID and a
	 * derived row both match. A derived row must retain the predecessor's exact
	 * provider identity, and every returned candidate is freshly authorized by
	 * the canonical Library navigation boundary.
	 *
	 * @param mixed $item_id Library item identifier; must be a native positive integer.
	 * @param mixed $source_version_id host source-version identifier; must be a native positive integer.
	 * @param mixed $course_id Optional explicit working course context; must be a native nonnegative integer.
	 * @return int|WP_Error Exact authorized Library version ID or a finite refusal.
	 */
	public static function resolve_projected_version( $item_id, $source_version_id, $course_id = 0 ) {
		global $wpdb;

		if ( ! is_int( $item_id ) || $item_id < 1 || ! is_int( $source_version_id ) || $source_version_id < 1 || ! is_int( $course_id ) || $course_id < 0 ) {
			return self::projected_version_error( 'projected_version_invalid', 400 );
		}
		if ( ! is_object( $wpdb ) || ! method_exists( $wpdb, 'prepare' ) || ! method_exists( $wpdb, 'get_row' ) || ! method_exists( $wpdb, 'get_results' ) ) {
			return self::projected_version_error( 'projected_version_unavailable', 503 );
		}

		try {
			$db            = Free_Library_Database::instance();
			$items_table   = $db->get_table_name( 'items' );
			$version_table = $db->get_table_name( 'item_versions' );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table identifier is fixed by Free_Library_Database; the item ID remains a prepared value.
			$item = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$items_table} WHERE id = %d", $item_id ) );
		} catch ( Throwable $error ) {
			return self::projected_version_error( 'projected_version_unavailable', 503 );
		}
		if ( ! empty( $wpdb->last_error ) ) {
			return self::projected_version_error( 'projected_version_unavailable', 503 );
		}
		if ( ! is_object( $item ) || self::projected_database_id( $item->id ?? null ) !== $item_id ) {
			return self::projected_version_error( 'projected_version_forbidden', 403 );
		}

		$status = (string) ( $item->status ?? '' );
		if ( 0 === $course_id && 'publish' !== $status ) {
			return self::projected_version_error( 'projected_version_forbidden', 403 );
		}
		if ( 0 < $course_id ) {
			if ( ! in_array( $status, array( 'publish', 'draft' ), true ) ) {
				return self::projected_version_error( 'projected_version_forbidden', 403 );
			}
			if ( 'draft' === $status ) {
				if ( ! class_exists( 'Free_Library_LMS_Projection_Classifier' ) ) {
					return self::projected_version_error( 'projected_version_unavailable', 503 );
				}
				$projection = Free_Library_LMS_Projection_Classifier::classify( $item );
				if ( 'owned' !== $projection['kind'] || $course_id !== $projection['course_id'] ) {
					return self::projected_version_error( 'projected_version_forbidden', 403 );
				}
			}
		}

		try {
			$candidates = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT id, item_id, source_version_id, source_type, source_value, source_hash, is_encrypted, file_type, readiness_status, version_role
				FROM %i
				WHERE item_id = %d AND (id = %d OR source_version_id = %d)
				AND readiness_status = 'ready'
				AND version_role IN ('main', 'translated_document')
				AND source_type IN ('google_drive', 'local_file', 'media_library_id')
				ORDER BY id ASC LIMIT 2",
					$version_table,
					$item_id,
					$source_version_id,
					$source_version_id
				),
				ARRAY_A
			);
		} catch ( Throwable $error ) {
			return self::projected_version_error( 'projected_version_unavailable', 503 );
		}
		if ( ! empty( $wpdb->last_error ) || ! is_array( $candidates ) ) {
			return self::projected_version_error( 'projected_version_unavailable', 503 );
		}
		if ( 0 === count( $candidates ) ) {
			return self::projected_version_error( 'projected_version_missing', 409 );
		}
		if ( 1 !== count( $candidates ) ) {
			return self::projected_version_error( 'projected_version_ambiguous', 409 );
		}

		$candidate = $candidates[0];
		if ( ! is_array( $candidate ) ) {
			return self::projected_version_error( 'projected_version_unavailable', 503 );
		}
		$candidate_id        = self::projected_database_id( $candidate['id'] ?? null );
		$candidate_item_id   = self::projected_database_id( $candidate['item_id'] ?? null );
		$candidate_source_id = self::projected_database_nonnegative_id( $candidate['source_version_id'] ?? null );
		if ( ! array_key_exists( 'source_version_id', $candidate ) || $candidate_id < 1 || $candidate_item_id !== $item_id || null === $candidate_source_id
			|| 'ready' !== ( $candidate['readiness_status'] ?? null )
			|| ! in_array( $candidate['version_role'] ?? null, array( 'main', 'translated_document' ), true )
			|| ! in_array( $candidate['source_type'] ?? null, array( 'google_drive', 'local_file', 'media_library_id' ), true )
		) {
			return self::projected_version_error( 'projected_version_unavailable', 503 );
		}

		if ( $candidate_id !== $source_version_id ) {
			if ( $candidate_source_id !== $source_version_id ) {
				return self::projected_version_error( 'projected_version_unavailable', 503 );
			}
			try {
				$source_rows = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT id, item_id, source_type, source_value, source_hash, is_encrypted, file_type, readiness_status
					FROM %i WHERE id = %d AND readiness_status = 'ready' LIMIT 2",
						$version_table,
						$source_version_id
					),
					ARRAY_A
				);
			} catch ( Throwable $error ) {
				return self::projected_version_error( 'projected_version_unavailable', 503 );
			}
			if ( ! empty( $wpdb->last_error ) || ! is_array( $source_rows ) ) {
				return self::projected_version_error( 'projected_version_unavailable', 503 );
			}
			if ( 1 !== count( $source_rows ) || ! is_array( $source_rows[0] ) ) {
				return self::projected_version_error( 'projected_version_lineage_invalid', 409 );
			}
			if ( ! self::projected_identity_matches( $candidate, $source_rows[0] ) ) {
				return self::projected_version_error( 'projected_version_lineage_invalid', 409 );
			}
		}

		if ( ! class_exists( 'Free_Library_Version_Navigation_Service' ) ) {
			return self::projected_version_error( 'projected_version_unavailable', 503 );
		}
		try {
			$navigation = new Free_Library_Version_Navigation_Service();
			$authorized = $navigation->authorize_version( $candidate_id, $course_id );
		} catch ( Throwable $error ) {
			return self::projected_version_error( 'projected_version_unavailable', 503 );
		}
		if ( is_wp_error( $authorized ) ) {
			$error_data   = $authorized->get_error_data();
			$error_status = is_array( $error_data ) && isset( $error_data['status'] ) ? (int) $error_data['status'] : 0;
			if ( 403 === $error_status ) {
				return self::projected_version_error( 'projected_version_forbidden', 403 );
			}
			if ( 409 === $error_status ) {
				return self::projected_version_error( 'projected_version_lineage_invalid', 409 );
			}
			return self::projected_version_error( 'projected_version_unavailable', 503 );
		}
		if ( self::projected_database_id( $authorized->id ?? null ) !== $candidate_id
			|| self::projected_database_id( $authorized->item_id ?? null ) !== $item_id
			|| ! property_exists( $authorized, 'source_version_id' )
			|| 'ready' !== ( $authorized->readiness_status ?? null )
			|| ! self::projected_identity_matches( $candidate, (array) $authorized )
			|| (string) ( $authorized->version_role ?? '' ) !== (string) $candidate['version_role']
			|| self::projected_database_nonnegative_id( $authorized->source_version_id ?? null ) !== $candidate_source_id
		) {
			return self::projected_version_error( 'projected_version_lineage_invalid', 409 );
		}

		return $candidate_id;
	}

	/**
	 * Build a fixed projected-version error without exposing lookup or provider details.
	 *
	 * @param string $code Stable public error code.
	 * @param int    $status Finite HTTP status.
	 * @return WP_Error
	 */
	private static function projected_version_error( $code, $status ) {
		return new WP_Error( $code, __( 'The projected Library version is unavailable.', 'free-library' ), array( 'status' => (int) $status ) );
	}

	/**
	 * Parse a canonical positive ID returned by the Library database.
	 *
	 * @param mixed $value Raw database identifier.
	 * @return int Positive ID or zero for malformed values.
	 */
	private static function projected_database_id( $value ) {
		if ( is_int( $value ) ) {
			return $value > 0 ? $value : 0;
		}
		if ( ! is_string( $value ) || ! preg_match( '/^[1-9][0-9]*$/D', $value ) ) {
			return 0;
		}
		$id = (int) $value;
		return $id > 0 && (string) $id === $value ? $id : 0;
	}

	/**
	 * Parse a canonical nonnegative lineage ID; null represents no predecessor.
	 *
	 * @param mixed $value Raw database lineage identifier.
	 * @return int|null Parsed ID or null for malformed values.
	 */
	private static function projected_database_nonnegative_id( $value ) {
		if ( null === $value || 0 === $value || '0' === $value ) {
			return 0;
		}
		$id = self::projected_database_id( $value );
		return $id ? $id : null;
	}

	/**
	 * Compare the exact provider identity fields shared by a derived version and its predecessor.
	 *
	 * @param array<string,mixed> $candidate Derived candidate row.
	 * @param array<string,mixed> $source Exact source row.
	 * @return bool
	 */
	private static function projected_identity_matches( array $candidate, array $source ) {
		foreach ( array( 'source_type', 'source_value', 'source_hash', 'is_encrypted', 'file_type' ) as $field ) {
			if ( ! array_key_exists( $field, $candidate ) || ! array_key_exists( $field, $source ) ) {
				return false;
			}
			if ( 'is_encrypted' === $field ) {
				$candidate_encrypted = self::projected_encryption_flag( $candidate[ $field ] );
				$source_encrypted    = self::projected_encryption_flag( $source[ $field ] );
				if ( null === $candidate_encrypted || $candidate_encrypted !== $source_encrypted ) {
					return false;
				}
				continue;
			}
			if ( (string) ( $candidate[ $field ] ?? '' ) !== (string) ( $source[ $field ] ?? '' ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Normalize the storage encryption flag without accepting arbitrary casts.
	 *
	 * @param mixed $value Raw database bit value.
	 * @return int|null
	 */
	private static function projected_encryption_flag( $value ) {
		if ( 0 === $value || '0' === $value ) {
			return 0;
		}
		if ( 1 === $value || '1' === $value ) {
			return 1;
		}
		return null;
	}

	/**
	 * Describe several items. Results keyed by requested item ID; each value
	 * is a descriptor array or WP_Error. Repeated requests for the same item
	 * union their version pins into one describe call (host contract), so
	 * different pinned revisions never overwrite each other. No cross-item
	 * graph expansion.
	 *
	 * @param mixed $requests Raw batch value with per-item records using item_id and optional version_ids; validated downstream.
	 * @param mixed $user_id  Candidate principal (0 uses the current user), checked against the current policy principal.
	 * @param mixed $context  Requested descriptor context passed to the existing policy checks.
	 * @param bool  $include_related Whether each descriptor also carries related summaries; batch consumers default to versions only.
	 * @return array<int,array<string,mixed>|WP_Error>
	 */
	public static function describe_many( $requests, $user_id = 0, $context = 'view', $include_related = false ) {
		$results = array();
		if ( ! is_array( $requests ) ) {
			return $results;
		}
		$grouped = array();
		foreach ( $requests as $request ) {
			if ( ! is_array( $request ) || ! isset( $request['item_id'] ) ) {
				continue;
			}
			$id = (int) $request['item_id'];
			if ( $id <= 0 ) {
				continue;
			}
			if ( ! isset( $grouped[ $id ] ) ) {
				$grouped[ $id ] = array();
			}
			if ( isset( $request['version_ids'] ) && is_array( $request['version_ids'] ) ) {
				foreach ( $request['version_ids'] as $pin ) {
					if ( ! in_array( $pin, $grouped[ $id ], true ) ) {
						$grouped[ $id ][] = $pin;
					}
				}
			}
		}
		foreach ( $grouped as $id => $pins ) {
			try {
				// Batch consumers read versions only; related summaries are opt-in.
				$results[ $id ] = self::describe_item( $id, $user_id, $pins, $context, '', (bool) $include_related );
			} catch ( Throwable $error ) {
				$results[ $id ] = self::item_unavailable_error();
			}
		}
		return $results;
	}

	/**
	 * Admit a raw policy envelope using the existing allowed-field semantics.
	 *
	 * @param mixed $decision Raw result from the policy boundary.
	 * @return bool Whether the decision allows the operation.
	 */
	private static function decision_allows( $decision ) {
		return is_array( $decision ) && ! empty( $decision['allowed'] );
	}

	/**
	 * Recognize the canonical metadata-read failure without widening other decisions.
	 *
	 * @param mixed $decision Raw metadata-policy envelope.
	 * @return bool Whether the canonical metadata read is unavailable.
	 */
	private static function metadata_read_is_unavailable( $decision ): bool {
		return is_array( $decision )
			&& is_array( $decision['reason'] ?? null )
			&& 'legacy_item_metadata_unavailable' === ( $decision['reason']['code'] ?? null );
	}

	/**
	 * Admit a nonempty string without coercing provider or bearer values.
	 *
	 * @param mixed $value Raw credential value.
	 * @return bool Whether the value is a nonempty string.
	 */
	private static function is_nonempty_string( $value ) {
		return is_string( $value ) && '' !== $value;
	}

	/**
	 * Load the stored version rows one descriptor read consumes.
	 *
	 * Discovery reads only current main document candidates, filtered in SQL
	 * so a long version history is not materialised. An explicit pin list is
	 * bounded by MAX_VERSION_PINS and keeps the complete row because the exact
	 * pin-validation errors distinguish membership, role, format, readiness and
	 * withdrawal.
	 *
	 * @param int        $item_id Catalogue item identifier used to select version rows.
	 * @param list<int>  $requested Validated exact pins, empty for discovery.
	 * @return array<int,array<string,mixed>>|WP_Error
	 */
	private static function load_versions( $item_id, $requested = array() ) {
		global $wpdb;
		$db             = Free_Library_Database::instance();
		$versions_table = $db->get_table_name( 'item_versions' );

		if ( array() !== $requested ) {
			$placeholders = implode( ', ', array_fill( 0, count( $requested ), '%d' ) );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Table identifier is fixed by Free_Library_Database; generated placeholders match the bounded pin list and every value is prepared.
			$query = $wpdb->prepare( "SELECT * FROM {$versions_table} WHERE item_id = %d AND id IN ({$placeholders}) ORDER BY id ASC", array_merge( array( $item_id ), $requested ) );
		} else {
			// Legacy NULL role/readiness mean the discoverable defaults, as in
			// discover_main_versions(); withdrawal is the stored metadata marker.
			$offered = Free_Library_Version_Withdrawal::sql_offered_predicate( 'v' );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table identifier is fixed by Free_Library_Database and the offered predicate is a fixed internal marker test; the ID remains prepared.
			$query = $wpdb->prepare( "SELECT v.id, v.item_id, v.version_role, v.readiness_status, v.file_type, v.original_filename, v.source_type, v.source_value, v.variant_label, v.language_code, v.source_metadata FROM {$versions_table} v WHERE v.item_id = %d AND ( v.version_role = 'main' OR v.version_role IS NULL ) AND ( v.readiness_status = 'ready' OR v.readiness_status IS NULL ) AND {$offered} ORDER BY v.id ASC", $item_id );
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The statement was prepared and admitted above; this call only executes it.
		$rows = $wpdb->get_results( $query, ARRAY_A );
		if ( ! empty( $wpdb->last_error ) ) {
			return new WP_Error( 'document_resource_versions_unavailable', __( 'The file versions could not be loaded.', 'free-library' ), array( 'status' => 500 ) );
		}		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Pins must be exact integers (never numeric strings or floats) and are
	 * bounded so one request cannot enumerate the version table.
	 *
	 * @param mixed $version_ids Raw pin input checked for exact integer identity and the request bound.
	 * @return list<int>|WP_Error
	 */
	private static function normalize_version_ids( $version_ids ) {
		if ( ! is_array( $version_ids ) ) {
			return new WP_Error( 'document_resource_versions_invalid', __( 'Version IDs must be an array.', 'free-library' ), array( 'status' => 400 ) );
		}
		if ( count( $version_ids ) > self::MAX_VERSION_PINS ) {
			return new WP_Error( 'document_resource_versions_too_many', __( 'Too many version pins.', 'free-library' ), array( 'status' => 400 ) );
		}
		$clean = array();
		foreach ( $version_ids as $id ) {
			if ( ! is_int( $id ) || $id <= 0 ) {
				return new WP_Error( 'document_resource_version_invalid', __( 'Each version ID must be a positive integer.', 'free-library' ), array( 'status' => 400 ) );
			}
			if ( ! isset( $clean[ $id ] ) ) {
				$clean[ $id ] = true;
			}
		}
		return array_keys( $clean );
	}

	/**
	 * Validate explicit pins exactly: membership, main role, document format,
	 * readiness. Content URLs stay policy-gated but a pin never falls back
	 * to another file. Existing pins to a version withdrawn from readers keep
	 * resolving unless the caller is admitting a new course link.
	 *
	 * @param array<int,array<string,mixed>> $versions All version rows for the item.
	 * @param list<int>                      $requested Validated version IDs requested as pins.
	 * @param bool                           $can_read  Current content-read decision for the item.
	 * @param bool                           $can_download Current download decision for the item.
	 * @param bool                           $refuse_withdrawn Whether a withdrawn pin is refused.
	 * @return list<array<string,mixed>>|WP_Error
	 */
	private static function select_pinned_versions( $versions, $requested, $can_read, $can_download, $refuse_withdrawn = false ) {
		// Without content access every non-empty pin gets the same refusal,
		// before per-pin validation can disclose version facts.
		if ( array() !== $requested && ! $can_read && ! $can_download ) {
			return new WP_Error( 'document_resource_version_forbidden', __( 'You do not have permission to access a requested version.', 'free-library' ), array( 'status' => 403 ) );
		}
		$by_id = array();
		foreach ( $versions as $version ) {
			$by_id[ (int) $version['id'] ] = $version;
		}
		$selected = array();
		foreach ( $requested as $id ) {
			if ( ! isset( $by_id[ $id ] ) ) {
				return new WP_Error( 'document_resource_version_not_found', __( 'A requested version does not belong to this item.', 'free-library' ), array( 'status' => 404 ) );
			}
			$version = $by_id[ $id ];
			if ( 'main' !== (string) ( $version['version_role'] ?? 'main' ) ) {
				return new WP_Error( 'document_resource_version_role', __( 'Only main document versions can be pinned.', 'free-library' ), array( 'status' => 400 ) );
			}
			if ( self::is_non_document_format( $version ) ) {
				return new WP_Error( 'document_resource_version_format', __( 'Only document formats can be pinned.', 'free-library' ), array( 'status' => 400 ) );
			}
			if ( 'ready' !== (string) ( $version['readiness_status'] ?? 'ready' ) ) {
				return new WP_Error( 'document_resource_version_not_ready', __( 'A requested version is not ready.', 'free-library' ), array( 'status' => 409 ) );
			}
			if ( $refuse_withdrawn && Free_Library_Version_Withdrawal::is_withdrawn( $version ) ) {
				return new WP_Error( 'document_resource_version_withdrawn', __( 'A requested version is withdrawn from readers.', 'free-library' ), array( 'status' => 409 ) );
			}
			if ( $refuse_withdrawn && class_exists( 'Free_Library_Item_File_Service' ) && Free_Library_Item_File_Service::version_is_superseded( $version ) ) {
				return new WP_Error( 'document_resource_version_superseded', __( 'A requested version was replaced by a newer copy.', 'free-library' ), array( 'status' => 409 ) );
			}
			if ( ! $can_read && ! $can_download ) {
				return new WP_Error( 'document_resource_version_forbidden', __( 'You do not have permission to access a requested version.', 'free-library' ), array( 'status' => 403 ) );
			}
			$selected[] = $version;
		}
		return $selected;
	}

	/**
	 * Discover current ready main document versions. Only the main role,
	 * ready rows in document formats that are not withdrawn from readers
	 * qualify; URL minting stays policy-gated per version entry.
	 *
	 * @param array<int,array<string,mixed>> $versions Version rows considered for main-document discovery.
	 * @return list<array<string,mixed>>
	 */
	private static function discover_main_versions( $versions ) {
		$found = array();
		foreach ( $versions as $version ) {
			if ( 'main' !== (string) ( $version['version_role'] ?? 'main' ) ) {
				continue;
			}
			if ( 'ready' !== (string) ( $version['readiness_status'] ?? 'ready' ) ) {
				continue;
			}
			if ( Free_Library_Version_Withdrawal::is_withdrawn( $version ) ) {
				continue;
			}
			if ( class_exists( 'Free_Library_Item_File_Service' ) && Free_Library_Item_File_Service::version_is_superseded( $version ) ) {
				continue;
			}
			if ( self::is_non_document_format( $version ) ) {
				continue;
			}
			if ( '' === trim( (string) ( $version['source_value'] ?? '' ) ) ) {
				continue;
			}
			$found[] = $version;
		}
		return $found;
	}

	/**
	 * Check whether a stored version row uses a non-document main-role format.
	 *
	 * @param array<string,mixed> $version Raw version row inspected for its format.
	 * @return bool
	 */
	private static function is_non_document_format( $version ) {
		$file_type = strtolower( trim( (string) ( $version['file_type'] ?? '' ) ) );
		$extension = strtolower( pathinfo( (string) ( $version['original_filename'] ?? '' ), PATHINFO_EXTENSION ) );
		foreach ( array( $file_type, $extension ) as $candidate ) {
			if ( '' === $candidate ) {
				continue;
			}
			if ( in_array( $candidate, self::non_document_file_types(), true ) ) {
				return true;
			}
			// The reader serves documents only: any media MIME family or
			// media extension is not a document version.
			foreach ( array( 'video/', 'audio/', 'image/' ) as $prefix ) {
				if ( 0 === strpos( $candidate, $prefix ) ) {
					return true;
				}
			}
			if ( in_array( $candidate, array( 'webm', 'mov', 'avi', 'mkv', 'm4v', 'wmv', 'mp3', 'm4a', 'wav', 'ogg', 'flac', 'aac', 'jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'bmp', 'tif', 'tiff' ), true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Delivery reuses the canonical Library surfaces: the catalogue reader
	 * page for the version (access enforced by that UI route) and the
	 * capability-bearing download URL from the media capability boundary.
	 * No storage reference or credential enters the descriptor. External
	 * URL-only versions never offer hosted Reader/Download; their link is
	 * exposed only when it is a safe http(s) URL.
	 *
	 * @param object              $item         Catalogue item whose metadata accompanies the version.
	 * @param array<string,mixed> $version      Raw version row formatted for the descriptor.
	 * @param bool                $can_read     Current content-read decision for the item.
	 * @param bool                $can_download Current download decision for the item.
	 * @param mixed               $share_token  Raw target-item bearer value considered by delivery checks.
	 * @return array<string,mixed>
	 */
	private static function format_version( $item, $version, $can_read, $can_download, $share_token = '' ) {
		$id          = (int) $version['id'];
		$format      = self::reader_format( $version );
		$source_type = (string) ( $version['source_type'] ?? '' );
		$is_external = 'url' === $source_type;

		$reader_url = null;
		if ( $can_read && ! $is_external && '' !== $format && self::is_reader_source( $source_type ) ) {
			$reader_url = self::catalogue_reader_url( $id );
		}
		$download_url = null;
		if ( $can_download && ! $is_external ) {
			$download_url = self::capability_download_url( $item, $id, $share_token );
		}
		$external_url = null;
		if ( $is_external ) {
			$external_url = self::safe_external_url( isset( $version['source_value'] ) ? $version['source_value'] : '' );
		}

		return array(
			'id'             => $id,
			'language_codes' => self::version_language_codes( $item, $version ),
			'file_type'      => '' !== $format ? $format : strtolower( trim( (string) ( $version['file_type'] ?? '' ) ) ),
			'label'          => (string) ( $version['variant_label'] ?? '' ),
			'reader_url'     => $reader_url,
			'download_url'   => $download_url,
			'external_url'   => $external_url,
		);
	}

	/**
	 * A multilingual file remains one version. Only the explicit `mul` marker
	 * expands to the item's declared content languages; a monolingual file
	 * never inherits unrelated languages from other formats or catalogue text.
	 * Missing declarations stay unknown, rather than advertising every language.
	 *
	 * @param object              $item    Catalogue item containing language declarations.
	 * @param array<string,mixed> $version Version row whose language metadata is inspected.
	 * @return array<int,int|string>
	 */
	private static function version_language_codes( $item, $version ) {
		$codes = self::normalize_codes( isset( $version['language_code'] ) ? array( $version['language_code'] ) : array() );
		if ( ! in_array( 'mul', $codes, true ) ) {
			return $codes;
		}
		$declared = class_exists( 'Free_Library_Bibliography_Service' )
			? Free_Library_Bibliography_Service::language_codes_from_extra( $item->extra_data ?? null ) : null;
		return array_values(
			array_filter(
				self::normalize_codes( is_array( $declared ) ? $declared : array() ),
				static function ( $code ) {
					return 'mul' !== $code; }
			)
		);
	}

	/**
	 * Canonical in-app reader format, mirroring the reader route: pdf/epub
	 * from the file type or the original filename extension, MIME-normalized.
	 *
	 * @param array<string,mixed> $version Version row whose file type and filename are inspected.
	 * @return string '' when unsupported.
	 */
	private static function reader_format( $version ) {
		$file_type = strtolower( trim( (string) ( $version['file_type'] ?? '' ) ) );
		$extension = strtolower( pathinfo( (string) ( $version['original_filename'] ?? '' ), PATHINFO_EXTENSION ) );
		foreach ( array_filter( array( $file_type, $extension ) ) as $candidate ) {
			if ( in_array( $candidate, array( 'pdf', 'application/pdf' ), true ) ) {
				return 'pdf';
			}
			if ( in_array( $candidate, array( 'epub', 'application/epub+zip', 'application/x-epub+zip' ), true ) ) {
				return 'epub';
			}
		}
		return '';
	}

	/**
	 * Sources the reader route can actually stream.
	 *
	 * @param string $source_type Stored source classification checked for reader support.
	 * @return bool
	 */
	private static function is_reader_source( $source_type ) {
		return in_array( $source_type, array( 'local_file', 'media_library_id', 'google_drive', 'source_object' ), true );
	}

	/**
	 * Catalogue reader page for one version, matching the router rewrite
	 * ({catalogue}/reader/{version_id}). Null when no catalogue page exists.
	 * Built with plain string handling so the UI endpoint never depends on
	 * formatting helpers; only the canonical catalogue URL is external.
	 *
	 * @param int $version_id Version identifier used to build the canonical reader route.
	 * @return string|null
	 */
	private static function catalogue_reader_url( $version_id ) {
		if ( ! function_exists( 'free_library_get_catalogue_url' ) ) {
			return null;
		}
		$base = rtrim( (string) free_library_get_catalogue_url(), '/' );
		if ( '' === $base ) {
			return null;
		}
		return $base . '/reader/' . (int) $version_id;
	}

	/**
	 * Expose an external link only when it is a safe http(s) URL.
	 *
	 * @param mixed $value Raw external URL value checked before exposure.
	 * @return string|null
	 */
	private static function safe_external_url( $value ) {
		if ( ! is_scalar( $value ) ) {
			return null;
		}
		$url = trim( (string) $value );
		if ( '' === $url ) {
			return null;
		}
		if ( function_exists( 'wp_http_validate_url' ) ) {
			$valid = wp_http_validate_url( $url );
			return $valid ? $valid : null;
		}
		if ( function_exists( 'esc_url_raw' ) ) {
			$clean = esc_url_raw( $url, array( 'http', 'https' ) );
			return '' !== $clean ? $clean : null;
		}
		$parts = function_exists( 'parse_url' ) ? parse_url( $url ) : false;
		if ( ! is_array( $parts ) || ! isset( $parts['scheme'] ) ) {
			return null;
		}
		$scheme = strtolower( (string) $parts['scheme'] );
		if ( 'http' !== $scheme && 'https' !== $scheme ) {
			return null;
		}
		if ( ! isset( $parts['host'] ) || '' === $parts['host'] ) {
			return null;
		}
		return $url;
	}

	/**
	 * Mirror the canonical delivery URL: the downloads route with a
	 * short-lived download capability issued after the content-read check.
	 *
	 * @param mixed $item        Raw item, used to request a download capability only when it is an object.
	 * @param int   $version_id  Version identifier sent to the download-capability boundary.
	 * @param mixed $share_token Raw target-item bearer value considered by delivery checks.
	 * @return string|null
	 */
	private static function capability_download_url( $item, $version_id, $share_token = '' ) {
		// Reading uses reader_url; Download must request attachment delivery.
		$query = array( 'inline' => 0 );
		if ( is_object( $item ) && class_exists( 'Free_Library_Media_Capability' ) && class_exists( 'Free_Library_Policy_Service' ) ) {
			$content_read = Free_Library_Policy_Service::decide_item_content_read( $item, $share_token );
			if ( self::decision_allows( $content_read ) ) {
				$capability = Free_Library_Media_Capability::issue( $item, 'download', 'version', (int) $version_id, 0, null, $share_token );
				if ( self::is_nonempty_string( $capability ) ) {
					$query['media_cap'] = $capability;
				}
			}
		}
		if ( ! function_exists( 'add_query_arg' ) || ! function_exists( 'rest_url' ) ) {
			return null;
		}
		if ( class_exists( 'Free_Library_OAuth_Context' ) && null !== Free_Library_OAuth_Context::current() && ! isset( $query['media_cap'] ) ) {
			return null;
		}
		return add_query_arg( $query, rest_url( 'free-library/v1/downloads/version/' . (int) $version_id ) );
	}

	/**
	 * Actual content languages: stored bibliography language_codes win over
	 * the catalogue label language. An explicit stored [] stays empty
	 * (explicit unknown); only an absent key falls back to the label.
	 *
	 * @param object $item Catalogue item whose stored language declarations are inspected.
	 * @return array<int,int|string>
	 */
	private static function item_language_codes( $item ) {
		if ( class_exists( 'Free_Library_Bibliography_Service' ) ) {
			$stored = Free_Library_Bibliography_Service::language_codes_from_extra( isset( $item->extra_data ) ? $item->extra_data : null );
			if ( null !== $stored ) {
				return $stored;
			}
		}
		return self::normalize_codes( array( isset( $item->language_code ) ? $item->language_code : '' ) );
	}

	/**
	 * Normalize raw content-language declarations into the service's code list.
	 *
	 * @param mixed $codes Raw language-code value from the item or version metadata.
	 * @return array<int,int|string>
	 */
	private static function normalize_codes( $codes ) {
		$clean = array();
		foreach ( (array) $codes as $code ) {
			if ( ! is_scalar( $code ) ) {
				continue;
			}
			$normalized = function_exists( 'free_library_normalize_language_code' )
				? free_library_normalize_language_code( (string) $code, 'und' )
				: strtolower( trim( (string) $code ) );
			if ( '' === $normalized || 'und' === $normalized ) {
				continue;
			}
			if ( ! isset( $clean[ $normalized ] ) ) {
				$clean[ $normalized ] = true;
			}
		}
		return array_keys( $clean );
	}

	/**
	 * The item's statement of rights, without who recorded it.
	 *
	 * @param object $item Catalogue item.
	 * @return array<string,mixed>|null
	 */
	private static function read_rights( $item ): ?array {
		$rights = class_exists( 'Free_Library_Bibliography_Service' ) ? Free_Library_Bibliography_Service::rights_from_extra( $item->extra_data ?? null ) : null;
		if ( null !== $rights ) {
			unset( $rights['recorded'] );
		}
		return $rights;
	}

	/**
	 * Read the provenance metadata attached to a catalogue item.
	 *
	 * @param object $item Catalogue item whose provenance fields are read.
	 * @return array<string,mixed>
	 */
	private static function read_provenance( $item ) {
		if ( class_exists( 'Free_Library_Bibliography_Service' ) ) {
			return Free_Library_Bibliography_Service::provenance_from_extra( isset( $item->extra_data ) ? $item->extra_data : null );
		}
		return array(
			'prepared_by'   => '',
			'supplied_by'   => '',
			'authorisation' => array(
				'basis'    => '',
				'issuer'   => '',
				'evidence' => '',
			),
			'review_scope'  => '',
		);
	}

	/**
	 * The display name of one contributor row: the relationship's own display
	 * name, else the canonical author name. Stored names may carry legacy
	 * slashes, removed here for display only.
	 *
	 * @param array<array-key,mixed> $row Contributor row with display_name and name.
	 * @return string
	 */
	private static function contributor_row_name( array $row ): string {
		return isset( $row['display_name'] ) && '' !== trim( (string) $row['display_name'] )
			? stripslashes( (string) $row['display_name'] )
			: stripslashes( (string) ( $row['name'] ?? '' ) );
	}

	/**
	 * Existing canonical contributors only: id, name, role.
	 *
	 * @param int $item_id Catalogue item identifier used to load contributor rows.
	 * @return list<array{id:int,name:string,role:string}>|WP_Error
	 */
	private static function load_contributors( $item_id ) {
		global $wpdb;
		$db            = Free_Library_Database::instance();
		$rel_table     = $db->get_table_name( 'item_author_relationships' );
		$authors_table = $db->get_table_name( 'authors' );

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table identifiers are fixed by Free_Library_Database; the ID remains a prepared value.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT r.author_id, r.author_role, r.display_name, a.name FROM {$rel_table} r LEFT JOIN {$authors_table} a ON a.id = r.author_id WHERE r.item_id = %d ORDER BY r.sort_order ASC, r.id ASC LIMIT 200", $item_id ), ARRAY_A );
		if ( ! empty( $wpdb->last_error ) || ! is_array( $rows ) ) {
			return self::item_unavailable_error();
		}

		$contributors = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				return self::item_unavailable_error();
			}
			$name = self::contributor_row_name( $row );
			if ( '' === $name ) {
				continue;
			}
			$contributors[] = array(
				'id'   => (int) $row['author_id'],
				'name' => $name,
				'role' => (string) ( $row['author_role'] ?? 'author' ),
			);
			if ( count( $contributors ) >= self::MAX_CONTRIBUTORS ) {
				break;
			}
		}
		return $contributors;
	}

	/**
	 * Metadata-authorized related summaries, one level only: directed
	 * bibliography edges plus translation relatives (group members and, when
	 * the bibliography is visible, items linked by translation_of edges).
	 * Never recursive.
	 * Related policy stays canonical: the bearer is never propagated broadly.
	 * It is reprobed only for a related row owned by the same author when the
	 * canonical check denies, so an unrelated or foreign-owned summary can
	 * never inherit the target credential.
	 *
	 * @param object $item           Catalogue item whose directed and translation-group relations are read.
	 * @param mixed  $share_token    Raw target-item bearer value reprobed only under the existing ownership rule.
	 * @param int    $effective_user Current principal the publication gate is evaluated for.
	 * @return list<array<string,mixed>>|WP_Error
	 */
	private static function load_related( $item, $share_token = '', $effective_user = 0 ) {
		global $wpdb;
		$db          = Free_Library_Database::instance();
		$items_table = $db->get_table_name( 'items' );

		if ( ! class_exists( 'Free_Library_Bibliography_Service' ) ) {
			return self::item_unavailable_error();
		}

		$candidates     = array();
		$bibliography   = Free_Library_Bibliography_Service::get_bibliography( (int) $item->id );
		$relations      = array();
		$omit_relations = false;
		if ( is_wp_error( $bibliography ) ) {
			$error_data = $bibliography->get_error_data();
			// The work was opened by a link, which its sources do not know. To an account
			// with a limit they say that there is no such work, to others that they may not.
			$refusal = Free_Library_Policy_Service::conceals_item( $item ) ? array( 'bibliography_item_not_found', 404 ) : array( 'bibliography_forbidden', 403 );
			if ( is_array( $error_data ) && array( $bibliography->get_error_code(), $error_data['status'] ?? null ) === $refusal ) {
				$omit_relations = true;
			} else {
				return self::item_unavailable_error();
			}
		} else {
			$relations = self::admit_bibliography_relations( $bibliography );
			if ( is_wp_error( $relations ) ) {
				return $relations;
			}
		}
		if ( ! $omit_relations ) {
			foreach ( $relations as $relation ) {
				if ( 0 === $relation['source_item_id'] ) {
					continue;
				}
				$candidates[ $relation['source_item_id'] ] = $relation['relation_type'];
			}
		}

		$group_id = isset( $item->translation_group_id ) && is_string( $item->translation_group_id ) ? $item->translation_group_id : '';
		// Directed sources keep their relation kind above; every other relative is discovery.
		// A reader who may not see the bibliography is not shown its edges as relatives either.
		$siblings = Free_Library_Bibliography_Service::translation_relative_ids( (int) $item->id, $group_id, ! $omit_relations );
		if ( is_wp_error( $siblings ) ) {
			return self::item_unavailable_error();
		}
		if ( array() !== $siblings ) {
			foreach ( $siblings as $sibling_id ) {
				$sibling_id = self::admit_database_id( $sibling_id );
				if ( 0 === $sibling_id ) {
					return self::item_unavailable_error();
				}
				if ( ! isset( $candidates[ $sibling_id ] ) ) {
					$candidates[ $sibling_id ] = 'group';
				}
			}
		}

		// One bounded read per chunk serves every candidate row; the per-row
		// policy decisions below stay canonical and unchanged.
		$candidate_rows = array();
		foreach ( array_chunk( array_map( 'intval', array_keys( $candidates ) ), 100 ) as $candidate_chunk ) {
			$placeholders = implode( ', ', array_fill( 0, count( $candidate_chunk ), '%d' ) );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Table identifier is fixed by Free_Library_Database; generated placeholders match the bounded chunk and every ID is prepared.
			$candidate_result = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$items_table} WHERE id IN ({$placeholders})", $candidate_chunk ) );
			if ( ! is_array( $candidate_result ) || ! empty( $wpdb->last_error ) ) {
				return self::item_unavailable_error();
			}
			foreach ( $candidate_result as $candidate_row ) {
				if ( ! is_object( $candidate_row ) ) {
					return self::item_unavailable_error();
				}
				$candidate_id = self::admit_database_id( $candidate_row->id ?? null );
				if ( 0 === $candidate_id || ! in_array( $candidate_id, $candidate_chunk, true ) || isset( $candidate_rows[ $candidate_id ] ) ) {
					return self::item_unavailable_error();
				}
				$candidate_rows[ $candidate_id ] = $candidate_row;
			}
		}

		$owner_author_id = (int) ( $item->author_id ?? 0 );
		$token_present   = self::is_nonempty_string( $share_token );
		$admitted        = array();
		foreach ( $candidates as $related_id => $kind ) {
			if ( count( $admitted ) >= self::MAX_RELATED ) {
				break;
			}
			$row = $candidate_rows[ $related_id ] ?? null;
			if ( null === $row ) {
				continue;
			}
			if ( self::admit_database_id( $row->id ?? null ) !== $related_id ) {
				return self::item_unavailable_error();
			}
			if ( 'publish' !== (string) ( $row->status ?? '' ) && ! Free_Library_Policy_Service::allows_publication_state( $row, (int) $effective_user ) ) {
				continue;
			}
			$decision = Free_Library_Policy_Service::decide_item_metadata_view( $row );
			if ( self::metadata_read_is_unavailable( $decision ) ) {
				return self::item_unavailable_error();
			}
			if ( ! self::decision_allows( $decision ) ) {
				// Narrow same-owner reprobe only: the target bearer may unlock
				// a related member owned by the same author, never a foreign
				// or unrelated summary.
				if ( ! $token_present || $owner_author_id <= 0 || (int) ( $row->author_id ?? 0 ) !== $owner_author_id ) {
					continue;
				}
				$token_decision = Free_Library_Policy_Service::decide_item_metadata_view( $row, $share_token );
				if ( self::metadata_read_is_unavailable( $token_decision ) ) {
					return self::item_unavailable_error();
				}
				if ( ! self::decision_allows( $token_decision ) ) {
					continue;
				}
			}
			$admitted[ $related_id ] = $kind;
		}

		$translator_names = self::load_translator_names_many( array_keys( $admitted ) );
		if ( is_wp_error( $translator_names ) ) {
			return $translator_names;
		}

		$related = array();
		foreach ( $admitted as $related_id => $kind ) {
			$row       = $candidate_rows[ $related_id ];
			$related[] = array(
				'item_id'        => (int) $row->id,
				'slug'           => (string) ( $row->slug ?? '' ),
				'relation'       => $kind,
				'title'          => stripslashes( (string) ( $row->title ?? '' ) ),
				'language_codes' => self::item_language_codes( $row ),
				'translators'    => $translator_names[ $related_id ] ?? array(),
				'edition_label'  => stripslashes( (string) ( $row->date_display ?? '' ) ),
			);
		}
		return $related;
	}

	/**
	 * Admit only the finite relation rows consumed by related summaries.
	 *
	 * @param mixed $bibliography Untrusted bibliography result.
	 * @return list<array{source_item_id:int,relation_type:string}>|WP_Error
	 */
	private static function admit_bibliography_relations( $bibliography ) {
		if ( ! is_array( $bibliography ) || ! array_key_exists( 'relations', $bibliography ) || ! is_array( $bibliography['relations'] ) || ! array_is_list( $bibliography['relations'] ) ) {
			return self::item_unavailable_error();
		}

		$directed_types = Free_Library_Bibliography_Service::relation_types();
		$relations      = array();
		foreach ( $bibliography['relations'] as $relation ) {
			if ( ! is_array( $relation ) || ! array_key_exists( 'source_item_id', $relation ) || ! is_int( $relation['source_item_id'] ) || $relation['source_item_id'] < 0
				|| ! isset( $relation['relation_type'] ) || ! is_string( $relation['relation_type'] ) || ! in_array( $relation['relation_type'], $directed_types, true ) ) {
				return self::item_unavailable_error();
			}
			$relations[] = array(
				'source_item_id' => $relation['source_item_id'],
				'relation_type'  => $relation['relation_type'],
			);
		}
		return $relations;
	}

	/**
	 * Load translator display names for several admitted related items.
	 *
	 * One bounded ordered read per chunk replaces one contributor query per
	 * item. The per-item contributor cap and display-name rules match
	 * load_contributors().
	 *
	 * @param list<int> $item_ids Admitted related item IDs.
	 * @return array<int,list<string>>|WP_Error Translator names keyed by item ID.
	 */
	private static function load_translator_names_many( $item_ids ) {
		global $wpdb;
		$names = array();
		if ( array() === $item_ids ) {
			return $names;
		}
		$db            = Free_Library_Database::instance();
		$rel_table     = $db->get_table_name( 'item_author_relationships' );
		$authors_table = $db->get_table_name( 'authors' );
		$counts        = array();
		foreach ( array_chunk( $item_ids, 100 ) as $chunk ) {
			$placeholders = implode( ', ', array_fill( 0, count( $chunk ), '%d' ) );
			$limit        = self::MAX_CONTRIBUTORS * count( $chunk );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table identifiers are fixed by Free_Library_Database; generated placeholders and the bounded limit are internal and every ID is prepared.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT r.item_id, r.author_role, r.display_name, a.name FROM {$rel_table} r LEFT JOIN {$authors_table} a ON a.id = r.author_id WHERE r.item_id IN ({$placeholders}) ORDER BY r.item_id ASC, r.sort_order ASC, r.id ASC LIMIT %d", array_merge( $chunk, array( $limit ) ) ), ARRAY_A );
			if ( ! is_array( $rows ) || ! empty( $wpdb->last_error ) ) {
				return self::item_unavailable_error();
			}
			foreach ( $rows as $row ) {
				if ( ! is_array( $row ) ) {
					return self::item_unavailable_error();
				}
				$related_id = (int) ( $row['item_id'] ?? 0 );
				if ( ! in_array( $related_id, $chunk, true ) ) {
					return self::item_unavailable_error();
				}
				if ( ( $counts[ $related_id ] ?? 0 ) >= self::MAX_CONTRIBUTORS ) {
					continue;
				}
				$name = self::contributor_row_name( $row );
				if ( '' === $name ) {
					continue;
				}
				$counts[ $related_id ] = ( $counts[ $related_id ] ?? 0 ) + 1;
				if ( 'translator' === (string) ( $row['author_role'] ?? '' ) ) {
					if ( ! isset( $names[ $related_id ] ) ) {
						$names[ $related_id ] = array();
					}
					$names[ $related_id ][] = $name;
				}
			}
		}
		return $names;
	}

	/**
	 * Admit a database identity only in its native positive form.
	 *
	 * @param mixed $value Raw database identity.
	 * @return int Positive identity, or zero when malformed.
	 */
	private static function admit_database_id( $value ): int {
		if ( is_int( $value ) ) {
			return $value > 0 ? $value : 0;
		}
		if ( ! is_string( $value ) || ! preg_match( '/^[1-9][0-9]*$/', $value ) ) {
			return 0;
		}
		$identity = (int) $value;
		return $identity > 0 && (string) $identity === $value ? $identity : 0;
	}

	/**
	 * Return the existing safe descriptor-unavailable envelope.
	 *
	 * @return WP_Error Descriptor read failure.
	 */
	private static function item_unavailable_error() {
		return new WP_Error( 'document_resource_unavailable', __( 'The item could not be loaded.', 'free-library' ), array( 'status' => 500 ) );
	}
}

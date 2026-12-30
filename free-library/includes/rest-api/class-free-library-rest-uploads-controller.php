<?php
/**
 * Library upload staging, processing and REST entry points.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/core/class-free-library-document-files.php';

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

if ( ! class_exists( 'Free_Library_Origins', false ) ) {
	require_once dirname( __DIR__ ) . '/services/class-free-library-origins.php';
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

if ( ! class_exists( 'Free_Library_REST_Downloads_Controller' ) ) {
	require_once __DIR__ . '/class-free-library-rest-downloads-controller.php';
}

if ( ! class_exists( 'Free_Library_Upload_LMS_Context' ) ) {
	require_once __DIR__ . '/class-free-library-upload-lms-context.php';
}
if ( ! class_exists( 'Free_Library_File_Store', false ) ) {
	require_once dirname( __DIR__ ) . '/services/class-free-library-file-store.php';
}

/**
 * Expose upload, preview and protected-download REST entry points.
 */
class Free_Library_REST_Uploads_Controller extends Free_Library_REST_Downloads_Controller {
	/**
	 * Current REST namespace.
	 *
	 * @var string
	 */
	protected $namespace;

	/**
	 * REST route base for upload operations.
	 *
	 * @var string
	 */
	protected $rest_base = 'uploads';

	/**
	 * Whether the current download is inline.
	 *
	 * @var bool
	 */
	protected $download_inline = false;

	/**
	 * Whether the current download uses HEAD.
	 *
	 * @var bool
	 */
	protected $download_head = false;

	/**
	 * Initialize the current REST namespace.
	 */
	public function __construct() {
		$this->namespace = Free_Library_REST_API::instance()->get_namespace();
	}

	/**
	 * Register the upload and download routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		// A fresh address for a download link whose media capability has expired.
		register_rest_route(
			$this->namespace,
			'/downloads/(?P<type>item|translation|version)/(?P<id>[\d]+)/link',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'get_download_link' ),
					'permission_callback' => array( $this, 'check_download_link_permissions' ),
					'args'                => array(
						'type' => array(
							'type' => 'string',
							'enum' => array( 'item', 'translation', 'version' ),
						),
						'id'   => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
					),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/downloads/(?P<type>item|translation|version)/(?P<id>[\d]+)',
			array(
				array(
					'methods'             => 'GET, HEAD',
					'callback'            => array( $this, 'download_encrypted_file' ),
					'permission_callback' => array( $this, 'check_download_permissions' ),
					'args'                => array(
						'type' => array(
							'description' => 'The type of entity to download.',
							'type'        => 'string',
							'enum'        => array( 'item', 'translation', 'version' ),
						),
						'id'   => array(
							'description' => 'The ID of the entity.',
							'type'        => 'integer',
						),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/file',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'smart_upload_file' ),
					'permission_callback' => array( $this, 'check_logged_in' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/staged-file/(?P<id>[\d]+)',
			array(
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'cancel_staged_file' ),
					'permission_callback' => array( $this, 'check_logged_in' ),
					'args'                => array(
						'id' => array(
							'description' => 'The exact unattached Library version ID to cancel.',
							'type'        => 'integer',
							'required'    => true,
						),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/gdrive-url',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'get_gdrive_upload_url' ),
					'permission_callback' => array( $this, 'check_logged_in' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/gdrive-adopt',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'adopt_gdrive_file' ),
					'permission_callback' => array( $this, 'check_logged_in' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/youtube-url',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'get_youtube_upload_url' ),
					'permission_callback' => array( $this, 'check_logged_in' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/youtube-link',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'link_youtube_video' ),
					'permission_callback' => array( $this, 'check_logged_in' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/provider-claim',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'claim_provider_upload' ),
					'permission_callback' => array( $this, 'check_logged_in' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/previews',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'generate_previews' ),
					'permission_callback' => array( $this, 'check_logged_in' ),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'cleanup_previews' ),
					'permission_callback' => array( $this, 'check_logged_in' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/process-gdrive-file',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'process_gdrive_file' ),
					'permission_callback' => array( $this, 'check_logged_in' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/item-pdf-cover',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'generate_item_pdf_cover' ),
					'permission_callback' => array( $this, 'check_item_pdf_cover_permissions' ),
					'args'                => array(
						'item_id'           => array(
							'description' => 'The exact Library item ID.',
							'type'        => 'integer',
							'required'    => true,
							'minimum'     => 1,
						),
						'version_id'        => array(
							'description' => 'The exact ready PDF version ID.',
							'type'        => 'integer',
							'required'    => true,
							'minimum'     => 1,
						),
						'expected_revision' => array(
							'description' => 'The current item content revision.',
							'type'        => 'integer',
							'required'    => true,
							'minimum'     => 1,
						),
					),
				),
			)
		);
	}

	/**
	 * Generate and attach page one of an already-attached ready Google Drive PDF.
	 * The service performs the canonical item writability check before any
	 * provider, filesystem, or item-writer side effect.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function generate_item_pdf_cover( $request ) {
		// Decryption and page rendering can hold several copies of a large PDF.
		$this->raise_processing_memory_limit();
		if ( ! class_exists( 'Free_Library_Item_PDF_Cover_Service' ) ) {
			require_once __DIR__ . '/../services/class-free-library-item-pdf-cover-service.php';
		}

		$result = ( new Free_Library_Item_PDF_Cover_Service() )->execute(
			array(
				'item_id'           => (int) $request->get_param( 'item_id' ),
				'version_id'        => (int) $request->get_param( 'version_id' ),
				'expected_revision' => (int) $request->get_param( 'expected_revision' ),
			)
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return new WP_REST_Response( $result, 200 );
	}

	/**
	 * Cover generation is an item mutation, not merely an authenticated upload.
	 * Keep both the canonical LMS ownership guard and ordinary item edit policy
	 * at the route boundary; the service repeats the ownership guard immediately
	 * before its side effects.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return bool|WP_Error
	 */
	public function check_item_pdf_cover_permissions( $request ) {
		if ( ! is_user_logged_in() ) {
			return false;
		}

		$item_id = (int) $request->get_param( 'item_id' );
		if ( $item_id < 1 ) {
			return new WP_Error( 'rest_invalid_item_id', __( 'A positive Library item ID is required.', 'free-library' ), array( 'status' => 400 ) );
		}

		$writable = free_library_assert_item_library_writable( $item_id );
		if ( is_wp_error( $writable ) ) {
			return $writable;
		}

		$params = $request->get_params();
		if ( ! free_library_user_can_edit_item( $item_id, $params ) ) {
			if ( Free_Library_Policy_Service::conceals_item( free_library_get_item_for_permissions( $item_id ) ) ) {
				return new WP_Error( 'rest_item_not_found', __( 'The Library item does not exist.', 'free-library' ), array( 'status' => 404 ) );
			}
			return new WP_Error( 'rest_forbidden_item_pdf_cover', __( 'You do not have permission to modify this Library item.', 'free-library' ), array( 'status' => 403 ) );
		}

		return true;
	}

	/**
	 * Build the adoption owner with the exact shared controller helpers.
	 *
	 * @return Free_Library_GDrive_Adoption_Service Internal Drive adoption service.
	 */
	private function create_gdrive_adoption_service() {
		return new Free_Library_GDrive_Adoption_Service(
			array(
				'gdrive_adoption_error'               => function ( $code, $status ) {
					return Free_Library_Upload_LMS_Context::gdrive_adoption_error( $code, $status );
				},
				'upload_database_diagnostic_is_clean' => function ( $database ) {
					return Free_Library_Upload_LMS_Context::upload_database_diagnostic_is_clean( $database );
				},
				'gdrive_adoption_size'                => function ( $details ) {
					return Free_Library_Upload_LMS_Context::gdrive_adoption_size( $details );
				},
				'lms_version_fields'                  => function ( $context ) {
					return Free_Library_Upload_LMS_Context::lms_version_fields( $context );
				},
				'lms_claim_metadata'                  => function ( $context, $extra ) {
					return Free_Library_Upload_LMS_Context::lms_claim_metadata( $context, $extra );
				},
				'assert_staging_capacity'             => function ( $database, $staging ) {
					return Free_Library_Upload_LMS_Context::assert_staging_capacity( $database, $staging );
				},
			)
		);
	}

	/**
	 * Adopt an existing Drive object into the canonical LMS/Library upload lifecycle.
	 *
	 * The source is intentionally treated as transferable: while staging remains
	 * pending it is not deletion-owned, but once processing succeeds the canonical
	 * Library version becomes provider-managed. Later Library item sync moves the
	 * resulting Drive object into the resolved course/session folder.
	 *
	 * @param WP_REST_Request $request Native REST request.
	 * @return WP_REST_Response|WP_Error Adopted upload result or refusal.
	 */
	public function adopt_gdrive_file( $request ) {
		$adoption_database = $GLOBALS['wpdb'];
		$current_user_id   = (int) get_current_user_id();
		$staging           = new Free_Library_Upload_Version_Persistence( $adoption_database, $current_user_id );
		$schema_error      = $this->require_media_schema();
		if ( is_wp_error( $schema_error ) ) {
			return $schema_error;
		}

		try {
			$lms_context = Free_Library_Upload_LMS_Context::get_lms_upload_context( $request, false, $current_user_id );
		} catch ( Throwable $error ) {
			return Free_Library_Upload_LMS_Context::gdrive_adoption_error( 'gdrive_adoption_unavailable', 503 );
		}
		if ( is_wp_error( $lms_context ) ) {
			return $lms_context;
		}
		if ( ! $lms_context ) {
			return new WP_Error( 'lms_upload_context_required', 'Existing Drive adoption is currently available only for a validated LMS target.', array( 'status' => 400 ) );
		}
		if ( 'subtitle' === $lms_context['role'] ) {
			return new WP_Error( 'subtitle_direct_upload_unsupported', 'Subtitle files must use the validated file upload endpoint.', array( 'status' => 409 ) );
		}

		$gdrive_id = sanitize_text_field( (string) $request->get_param( 'gdrive_id' ) );
		if ( '' === $gdrive_id ) {
			return new WP_Error( 'gdrive_id_required', 'An existing Google Drive file ID is required.', array( 'status' => 400 ) );
		}

		return $this->create_gdrive_adoption_service()->adopt(
			$gdrive_id,
			$lms_context,
			$adoption_database,
			$current_user_id,
			$staging,
			function ( $staged_id, $gdrive_id ) use ( $request ) {
				$request->set_param( 'staged_file_id', $staged_id );
				$request->set_param( 'gdrive_id', $gdrive_id );
				$request->set_param( 'visibility', 'private' );
				$request->set_param( 'auto_select_cover', false );
			},
			function () use ( $request ): mixed {
				return $this->process_gdrive_file( $request );
			}
		);
	}

	/**
	 * Request the established processing allowance through WordPress.
	 *
	 * The temporary context filter preserves larger configured targets. Later
	 * filters may select an operator target; core never lowers the current limit.
	 * Failure to raise the limit remains best effort, as on the legacy path.
	 *
	 * @return void
	 */
	private function raise_processing_memory_limit() {
		/**
		 * Preserve the existing allowance and any larger WordPress target.
		 *
		 * @param int|string $limit Configured WordPress memory target.
		 * @return int|string Processing memory target.
		 */
		$processing_limit = static function ( $limit ) {
			$limit_bytes = wp_convert_hr_to_bytes( $limit );
			return -1 === $limit_bytes || $limit_bytes >= 512 * MB_IN_BYTES ? $limit : '512M';
		};
		add_filter( 'free_library_processing_memory_limit', $processing_limit, 0 );
		try {
			wp_raise_memory_limit( 'free_library_processing' );
		} finally {
			remove_filter( 'free_library_processing_memory_limit', $processing_limit, 0 );
		}
	}

	/**
	 * Process an exact staged Drive upload into its canonical Library version.
	 *
	 * @param WP_REST_Request $request Native REST request.
	 * @return WP_REST_Response|WP_Error Processed version response or refusal.
	 */
	public function process_gdrive_file( $request ) {
		$processing_database = $GLOBALS['wpdb'];
		$processing_actor    = (int) get_current_user_id();
		$staging             = new Free_Library_Upload_Version_Persistence( $processing_database, $processing_actor );
		$schema_error        = $this->require_media_schema();
		if ( is_wp_error( $schema_error ) ) {
			return $schema_error;
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 0 );
		}
		$this->raise_processing_memory_limit();

		$params            = $request->get_params();
		$gdrive_id         = isset( $params['gdrive_id'] ) ? sanitize_text_field( $params['gdrive_id'] ) : '';
		$staged_file_id    = isset( $params['staged_file_id'] ) ? (int) $params['staged_file_id'] : 0;
		$auto_select_cover = isset( $params['auto_select_cover'] ) ? rest_sanitize_boolean( $params['auto_select_cover'] ) : false;

		$lms_context = Free_Library_Upload_LMS_Context::get_lms_upload_context( $request, false, $processing_actor );
		if ( is_wp_error( $lms_context ) ) {
			return $lms_context;
		}
		if ( ! $staging->is_current() ) {
			return new WP_Error( 'library_version_save_failed', 'The processed Drive object could not be committed to its canonical Library version.', array( 'status' => 500 ) );
		}

		$versions_table  = Free_Library_Database::instance()->get_table_name( 'item_versions' );
		$existing_staged = null;
		if ( $staged_file_id > 0 ) {
			$existing_staged = $processing_database->get_row(
				$processing_database->prepare(
					'SELECT * FROM %i WHERE id = %d',
					$versions_table,
					$staged_file_id
				)
			);
		}
		if ( ! $staging->is_current() ) {
			return new WP_Error( 'library_version_save_failed', 'The processed Drive object could not be committed to its canonical Library version.', array( 'status' => 500 ) );
		}
		if ( ! $existing_staged ) {
			return new WP_Error( 'staged_version_required', 'The exact staged Library version is required.', array( 'status' => 404 ) );
		}
		if ( get_current_user_id() !== (int) $existing_staged->author_id && ! free_library_is_editor_or_admin() ) {
			return new WP_Error( 'staged_version_forbidden', 'The staged Library version is not owned by this upload.', array( 'status' => 403 ) );
		}
		$staged_metadata = json_decode( (string) ( $existing_staged->source_metadata ?? '' ), true );
		if ( is_array( $staged_metadata ) && array_key_exists( 'lms_resource_copy_claim', $staged_metadata ) ) {
			return new WP_Error( 'staged_version_forbidden', 'The staged Library version is not owned by this upload.', array( 'status' => 403 ) );
		}
		$document_upload = is_array( $staged_metadata ) && is_array( $staged_metadata['lms_document_upload'] ?? null )
			? $staged_metadata['lms_document_upload']
			: null;
		if ( null !== $document_upload ) {
			if ( ! $lms_context
				|| 'attachment' !== ( $lms_context['entity_type'] ?? '' )
				|| 'main' !== ( $lms_context['role'] ?? '' ) ) {
				return new WP_Error( 'lms_upload_context_required', 'The exact LMS attachment context is required for this document upload.', array( 'status' => 400 ) );
			}
			return $this->complete_lms_document_drive_upload( $existing_staged, $lms_context, $request, $gdrive_id, $staged_metadata, $document_upload, $auto_select_cover, $staging );
		}
		$lms_claim_present = is_array( $staged_metadata )
			&& ( array_key_exists( 'lms_upload_claim', $staged_metadata ) || array_key_exists( 'subtitle_upload', $staged_metadata ) );
		$stored_claim      = is_array( $staged_metadata ) && is_array( $staged_metadata['lms_upload_claim'] ?? null )
			? $staged_metadata['lms_upload_claim']
			: array();
		$stored_subtitle   = 'subtitle' === (string) ( $existing_staged->version_role ?? '' )
			|| 'subtitle' === (string) ( $stored_claim['role'] ?? '' )
			|| ( is_array( $staged_metadata ) && array_key_exists( 'subtitle_upload', $staged_metadata ) );
		if ( ( $lms_claim_present || $stored_subtitle ) && null === $lms_context ) {
			return new WP_Error( 'lms_upload_context_required', 'An exact LMS course/entity upload context is required.', array( 'status' => 400 ) );
		}
		// LMS subtitles complete through the validated timed-text path below,
		// which owns its staged checks including the guarded ready replay. The
		// generic provider processing must never see a stored subtitle claim.
		if ( $stored_subtitle ) {
			return $this->complete_lms_subtitle_drive_upload( $existing_staged, $lms_context, $gdrive_id, $staging );
		}
		if (
			0 !== (int) $existing_staged->item_id ||
			'google_drive' !== (string) $existing_staged->source_type
		) {
			return new WP_Error( 'staged_version_forbidden', 'The staged Library version is not owned by this upload.', array( 'status' => 403 ) );
		}
		if ( ! hash_equals( (string) $existing_staged->source_value, (string) $gdrive_id ) ) {
			return new WP_Error( 'provider_reference_mismatch', 'The provider object does not match the staged Library version.', array( 'status' => 409 ) );
		}
		if ( $lms_context ) {
			$claim = Free_Library_Upload_LMS_Context::assert_staged_lms_claim( $existing_staged, $lms_context, 'google_drive' );
			if ( is_wp_error( $claim ) ) {
				return $claim;
			}
		}

		$force_private_encryption = is_array( $staged_metadata )
			&& array_key_exists( 'mcp_private_import', $staged_metadata )
			&& is_array( $staged_metadata['mcp_private_import'] );

		$media_service       = new Free_Library_Media_Service();
		$processing_filename = $force_private_encryption && ! empty( $existing_staged->original_filename )
			? (string) $existing_staged->original_filename : null;
		// Never shared by its link: who may read the item is settled when it is saved (ADR-0202).
		$result = $media_service->process_gdrive_file( $gdrive_id, $auto_select_cover, true, $force_private_encryption, null, $processing_filename );

		if ( is_wp_error( $result ) ) {
			return $result;
		}
		// What Drive said of the file is kept in its record and is no part of the answer.
		$arrival = $result['arrival'] ?? array();
		unset( $result['arrival'] );

		// Create staged version record for the processed file.
		$original_filename = ! empty( $result['original_filename'] ) ? $result['original_filename'] : 'file';
		if ( $force_private_encryption && ! empty( $existing_staged->original_filename ) ) {
			$original_filename = (string) $existing_staged->original_filename;
		}
		$ext = strtolower( pathinfo( $original_filename, PATHINFO_EXTENSION ) );
		$ext = $ext ? $ext : 'file';
		if ( $force_private_encryption ) {
			$ext = 'pdf';
		}

		$version_data     = array(
			'item_id'           => 0, // Staged.
			'author_id'         => get_current_user_id(),
			'file_type'         => $ext,
			'source_type'       => 'google_drive',
			'source_value'      => $result['gdrive_file_id'],
			'is_encrypted'      => ! empty( $result['is_encrypted'] ) ? 1 : 0,
			'original_filename' => $original_filename,
			'readiness_status'  => 'ready',
			'provider_managed'  => 1,
			'source_hash'       => hash( 'sha256', 'google_drive:' . $result['gdrive_file_id'] ),
			'date_created'      => current_time( 'mysql' ),
		);
		$version_metadata = array(
			'upload_state' => 'ready',
			'provider'     => 'google_drive',
		);
		// A private MCP import may have staged path-free lineage that must
		// survive Drive promotion. Preserve only its explicitly namespaced
		// envelope; all other staged metadata is replaced by this promotion's
		// server-derived state. LMS claims are still validated above and, when
		// present, remain the authority-bearing metadata wrapper below.
		if ( is_array( $staged_metadata ) && array_key_exists( 'mcp_private_import', $staged_metadata ) && is_array( $staged_metadata['mcp_private_import'] ) ) {
			$version_metadata['mcp_private_import'] = $staged_metadata['mcp_private_import'];
		}
		if ( ! empty( $result['thumbnail_path'] ) ) {
			$version_metadata['staged_preview_path'] = (string) $result['thumbnail_path'];
		}
		if ( isset( $result['detected_pdf_features'] ) && is_array( $result['detected_pdf_features'] ) ) {
			$allowed_pdf_features  = array( 'ccitt_fax', 'flate', 'jbig2', 'jpeg2000_jpx', 'jpeg_dct' );
			$detected_pdf_features = array_values( array_unique( array_intersect( $allowed_pdf_features, $result['detected_pdf_features'] ) ) );
			sort( $detected_pdf_features, SORT_STRING );
			if ( $detected_pdf_features ) {
				$version_metadata['detected_pdf_features'] = $detected_pdf_features;
			}
		}
		// The item read asks for this mark and hands the file out itself.
		$version_metadata['library_private'] = true;
		if ( $lms_context ) {
			$version_data                    = array_merge( $version_data, Free_Library_Upload_LMS_Context::lms_version_fields( $lms_context ) );
			$version_data['source_metadata'] = Free_Library_Upload_LMS_Context::lms_claim_metadata( $lms_context, $version_metadata );
		} else {
			$version_data['source_metadata'] = wp_json_encode( $version_metadata, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		}
		if ( 'mp4' === $ext && empty( $result['is_encrypted'] ) ) {
			$candidate                           = (object) array_merge( $version_data, array( 'file_type' => $ext ) );
			$version_data['playback_compatible'] = true === ( new Free_Library_Media_Service() )->validate_version_playback( $candidate ) ? 1 : 0;
		}

		if ( $existing_staged && ( get_current_user_id() === (int) $existing_staged->author_id || free_library_is_editor_or_admin() ) ) {
			unset( $version_data['date_created'] );
			$expected   = Free_Library_Upload_Version_Persistence::postimage( $existing_staged, $version_data );
			$staged_row = null === $expected ? null : $staging->update(
				$staged_file_id,
				$version_data,
				array(
					'id'               => $staged_file_id,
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
				// Retain the prepared object and its durable guard on uncertain linkage.
				return new WP_Error( 'library_version_save_failed', 'The processed Drive object could not be committed to its canonical Library version.', array( 'status' => 500 ) );
			}
			$this->record_drive_arrival( $staged_file_id, $existing_staged, (string) ( $result['original_filename'] ?? '' ), $arrival );
			$result['file_id'] = $staged_file_id;
			// Drive processing replaces the staged provider identity before
			// returning. Persist any extracted EPUB TOC only after that final
			// row is committed so its server-derived fingerprint is current.
			if ( array_key_exists( 'extracted_metadata', $result ) ) {
				$result['extracted_metadata'] = $this->persist_extracted_toc_advisory( $result['extracted_metadata'], $staged_file_id );
			}
		} else {
			return new WP_Error( 'staged_version_forbidden', 'The staged Library version is not owned by this upload.', array( 'status' => 403 ) );
		}

		if ( ! $staging->is_current() ) {
			return new WP_Error( 'library_version_save_failed', 'The processed Drive object could not be committed to its canonical Library version.', array( 'status' => 500 ) );
		}
		$result['staged_file_id'] = $result['file_id'];

		$cleanup_pending      = false;
		$cleanup_retry_needed = false;
		if ( ! empty( $result['cleanup_replacement_guard'] ) ) {
			$acknowledged = Free_Library_External_Media_Cleanup::acknowledge_google_drive_reference( $result['cleanup_replacement_guard'] );
			if ( is_wp_error( $acknowledged ) ) {
				$cleanup_pending      = true;
				$cleanup_retry_needed = true;
			}
		}
		if ( ! $staging->is_current() ) {
			return new WP_Error( 'library_version_save_failed', 'The processed Drive object could not be committed to its canonical Library version.', array( 'status' => 500 ) );
		}
		if ( ! empty( $result['cleanup_replaced_source'] ) ) {
			$retired = Free_Library_External_Media_Cleanup::process_google_drive_id( $result['cleanup_replaced_source'], true );
			if ( is_wp_error( $retired ) || 'referenced' === $retired['status'] ) {
				$cleanup_pending      = true;
				$cleanup_retry_needed = true;
			} elseif ( 'deferred' === $retired['status'] ) {
				$cleanup_pending = true;
			}
		}
		if ( ! $staging->is_current() ) {
			return new WP_Error( 'library_version_save_failed', 'The processed Drive object could not be committed to its canonical Library version.', array( 'status' => 500 ) );
		}
		if ( $cleanup_retry_needed ) {
			Free_Library_External_Media_Cleanup::schedule_retry();
		}
		unset( $result['cleanup_replacement_guard'], $result['cleanup_replaced_source'] );
		$result['cleanup_pending'] = $cleanup_pending;

		if ( ! $staging->is_current() ) {
			return new WP_Error( 'library_version_save_failed', 'The processed Drive object could not be committed to its canonical Library version.', array( 'status' => 500 ) );
		}
		if ( ! empty( $result['thumbnail_path'] ) && empty( $result['thumbnail_url'] ) ) {
			if ( ! class_exists( 'Free_Library_Local_Storage' ) ) {
				require_once __DIR__ . '/../services/class-free-library-local-storage.php';
			}
			$local_storage           = new Free_Library_Local_Storage();
			$result['thumbnail_url'] = $local_storage->get_url( $result['thumbnail_path'] );
		}

		if ( ! $staging->is_current() ) {
			return new WP_Error( 'library_version_save_failed', 'The processed Drive object could not be committed to its canonical Library version.', array( 'status' => 500 ) );
		}
		$result = array_merge( $result, $this->canonical_version_payload_from_row( $staged_row ) );
		return new WP_REST_Response( $result, 200 );
	}
































	/**
	 * Prepare checked subtitle bytes for a direct upload.
	 *
	 * @param string $file_path Uploaded temporary file path.
	 * @return array{media_service:Free_Library_Media_Service,original_content:string,canonical_vtt:string,cue_count:int}|WP_Error Checked preparation or the existing conversion/validation error.
	 */
	private function prepare_direct_subtitle_upload( string $file_path ): array|WP_Error {
		$media_service    = new Free_Library_Media_Service();
		$original_content = is_readable( $file_path ) ? file_get_contents( $file_path ) : false;
		$canonical_vtt    = $media_service->convert_timed_text_to_vtt( $original_content );
		if ( is_wp_error( $canonical_vtt ) ) {
			return $canonical_vtt;
		}
		$cue_count = $media_service->count_canonical_subtitle_cues( $canonical_vtt );
		if ( is_wp_error( $cue_count ) ) {
			return $cue_count;
		}

		return array(
			'media_service'    => $media_service,
			'original_content' => (string) $original_content,
			'canonical_vtt'    => $canonical_vtt,
			'cue_count'        => $cue_count,
		);
	}

	/**
	 * Accept and stage a native server-side file upload.
	 *
	 * @param WP_REST_Request $request Native REST upload request.
	 * @return WP_REST_Response|WP_Error Staged upload response or refusal.
	 */
	public function smart_upload_file( $request ) {
		return $this->stage_upload( $request, null );
	}

	/**
	 * Stage a file that an agent sent in pieces, as the current user and by the same rules (ADR-0232).
	 *
	 * @param string $path  The whole file.
	 * @param string $name  Its name.
	 * @param int    $limit Most bytes of such a file; it did not come in one request, so the limit for those is not asked.
	 * @param bool   $cover Whether the first page becomes the cover.
	 * @return array<string,mixed>|WP_Error What an upload answers.
	 * @phpstan-param non-empty-string $path
	 * @phpstan-param non-empty-string $name
	 */
	public function stage_sent_file( string $path, string $name, int $limit, bool $cover ) {
		$request = new WP_REST_Request( 'POST', '/free-library/v1/uploads/file' );
		$request->set_param( 'auto_select_cover', $cover );
		$request->set_file_params(
			array(
				'file' => array(
					'name'     => $name,
					'type'     => 'application/octet-stream',
					'size'     => max( 0, (int) filesize( $path ) ),
					'tmp_name' => $path,
					'error'    => UPLOAD_ERR_OK,
				),
			)
		);
		$response = $this->stage_upload( $request, $limit );
		return $response instanceof WP_REST_Response ? (array) $response->get_data() : $response;
	}

	/**
	 * Check a file, put it where new files go, and stage it.
	 *
	 * @param WP_REST_Request $request REST upload request.
	 * @param int|null        $limit   Most bytes, or null for what the server takes in one request.
	 * @return WP_REST_Response|WP_Error Staged upload response or refusal.
	 */
	private function stage_upload( $request, ?int $limit ) {
		$upload_database = $GLOBALS['wpdb'];
		$upload_actor    = (int) get_current_user_id();
		if ( ! $this->upload_actor_is_approved( $upload_actor ) ) {
			return $this->upload_staging_forbidden_error();
		}
		$staging      = new Free_Library_Upload_Version_Persistence( $upload_database, $upload_actor );
		$schema_error = $this->require_media_schema();
		if ( is_wp_error( $schema_error ) ) {
			return $schema_error;
		}
		$lms_context = Free_Library_Upload_LMS_Context::get_lms_upload_context( $request, false, $upload_actor );
		if ( is_wp_error( $lms_context ) ) {
			return $lms_context;
		}
		if ( ! $this->upload_actor_has_staging_authority( $upload_actor, is_array( $lms_context ) ) ) {
			return $this->upload_staging_forbidden_error();
		}
		$capacity = Free_Library_Upload_LMS_Context::assert_staging_capacity( $upload_database, $staging );
		if ( is_wp_error( $capacity ) ) {
			return $capacity;
		}
		if ( ! $staging->is_current() ) {
			return new WP_Error( 'library_version_save_failed', 'The uploaded file could not be claimed as a canonical Library version.', array( 'status' => 500 ) );
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 );
		}
		$this->raise_processing_memory_limit();

		$files = $request->get_file_params();
		if ( empty( $files['file'] ) ) {
			return new WP_Error( 'no_file', 'No file was uploaded.', array( 'status' => 400 ) );
		}
		$file = self::admitted_upload_file( $files['file'] );
		if ( null === $file ) {
			return new WP_Error( 'invalid_upload', __( 'The uploaded file is invalid.', 'free-library' ), array( 'status' => 400 ) );
		}

		$auto_select_cover = rest_sanitize_boolean( $request->get_param( 'auto_select_cover' ) );

		$gdrive_api         = class_exists( 'Free_Library_Google_Drive_API' ) ? Free_Library_Google_Drive_API::instance() : null;
		$store              = new Free_Library_File_Store( $gdrive_api );
		$requested_provider = sanitize_key( (string) $request->get_param( 'storage_provider' ) );
		if ( ! in_array( $requested_provider, array( 'auto', 'google_drive', 'bucket', 'local' ), true ) ) {
			$requested_provider = 'auto';
		}
		$drive_available = $gdrive_api && $gdrive_api->is_authorized();
		if ( 'google_drive' === $requested_provider && ! $drive_available ) {
			return new WP_Error( 'gdrive_error', 'Google Drive is not configured for original-file storage.', array( 'status' => 500 ) );
		}
		if ( 'bucket' === $requested_provider && '' !== ( new Free_Library_Bucket_Storage() )->unusable() ) {
			return new WP_Error( 'bucket_error', __( 'The bucket is not set up for original-file storage.', 'free-library' ), array( 'status' => 500 ) );
		}
		$provider = 'auto' === $requested_provider ? $store->destination() : $requested_provider;
		$provider = 'server' === $provider ? 'local' : $provider;
		// Who may read the item is settled when it is saved, after its file is
		// here, so the file is private and the Library hands it out (ADR-0202).
		$is_private = $lms_context || 'local' !== $provider
			|| 'private' === sanitize_key( (string) $request->get_param( 'visibility' ) )
			|| ! self::only_open_folder();

		$previews           = array();
		$extracted_metadata = null;
		$file_path          = $file['tmp_name'];
		$mime_type          = Free_Library_Document_Files::detected_type( $file_path );
		if ( ! $mime_type ) {
			return new WP_Error( 'invalid_mime', __( 'The uploaded file type could not be verified.', 'free-library' ), array( 'status' => 415 ) );
		}
		$file_name            = $file['name'];
		$original_upload_name = $file['name'];
		$file_name_no_ext     = pathinfo( $file['name'], PATHINFO_FILENAME );
		$file_ext             = strtolower( pathinfo( $file_name, PATHINFO_EXTENSION ) );
		if ( 'pdf' === $file_ext && 'application/pdf' !== $mime_type ) {
			return new WP_Error( 'invalid_mime', __( 'The uploaded PDF does not contain PDF data.', 'free-library' ), array( 'status' => 415 ) );
		}
		$is_pdf       = ( 'application/pdf' === $mime_type && 'pdf' === $file_ext );
		$file_size    = filesize( $file_path );
		$server_limit = $limit ?? max( 1, (int) apply_filters( 'free_library_max_server_upload_bytes', wp_max_upload_size(), $mime_type ) );
		if ( false === $file_size || $file_size < 1 || $file_size > $server_limit ) {
			return new WP_Error(
				'upload_size_limit',
				__( 'The uploaded file exceeds the configured server-upload limit.', 'free-library' ),
				array(
					'status'        => 413,
					'maximum_bytes' => $server_limit,
				)
			);
		}
		$is_epub = 'epub' === $file_ext || in_array( strtolower( $mime_type ), array( 'application/epub+zip', 'application/x-epub+zip' ), true );
		// Course-owned PDF/EPUB documents are never public media (ADR-0143):
		// an LMS context forces protected storage and suppresses public cover
		// generation whatever the request's visibility or cover flags say.
		$lms_document = is_array( $lms_context ) && ( $is_pdf || $is_epub );
		if ( $lms_document ) {
			$is_private        = true;
			$auto_select_cover = false;
		}
		if ( $is_epub ) {
			$epub_validation = Free_Library_EPUB_Validator::validate( $file_path );
			if ( is_wp_error( $epub_validation ) ) {
				return $epub_validation;
			}
			$extracted_metadata = Free_Library_EPUB_Extractor::extract( $file_path );
			if ( ! empty( $extracted_metadata['cover'] ) ) {
				if ( $lms_document ) {
					// The extractor materializes its cover in public preview
					// storage; a course document must not leave one there.
					if ( ! class_exists( 'Free_Library_Local_Storage' ) ) {
						require_once __DIR__ . '/../services/class-free-library-local-storage.php';
					}
					( new Free_Library_Local_Storage() )->delete_file( $extracted_metadata['cover']['path'] );
					$extracted_metadata['cover'] = null;
				} else {
					$previews[] = $extracted_metadata['cover'];
				}
			}
		}
		$pdf_limit = max( 1, (int) apply_filters( 'free_library_max_pdf_preview_bytes', 50 * MB_IN_BYTES ) );
		// A larger PDF gets no cover from its pages. It is welcome all the same, except in a course.
		$covers = $is_pdf && ! $lms_document && $file_size <= $pdf_limit;
		if ( $is_pdf && $file_size > $pdf_limit && $lms_document ) {
			return new WP_Error(
				'pdf_preview_size_limit',
				__( 'This PDF is too large for server-side cover generation.', 'free-library' ),
				array(
					'status'        => 413,
					'maximum_bytes' => $pdf_limit,
				)
			);
		}
		$selected_thumbnail_path = '';
		$playback_compatible     = false;
		$canonical_subtitle_tmp  = null;
		$canonical_vtt           = '';
		$subtitle_archive        = null;
		$subtitle_drive_archived = false;
		$subtitle_preparation    = null;
		$source_metadata         = array();
		if ( $lms_context && 'subtitle' === $lms_context['role'] ) {
			$subtitle_preparation = $this->prepare_direct_subtitle_upload( $file_path );
			if ( is_wp_error( $subtitle_preparation ) ) {
				return $subtitle_preparation;
			}
			$canonical_vtt          = $subtitle_preparation['canonical_vtt'];
			if ( ! function_exists( 'wp_tempnam' ) ) {
				require_once ABSPATH . 'wp-admin/includes/file.php';
			}
			$canonical_subtitle_tmp = wp_tempnam( 'lms-subtitle.vtt' );
			if ( ! $canonical_subtitle_tmp ) {
				return new WP_Error( 'subtitle_write_failed', 'Could not create canonical WebVTT.', array( 'status' => 500 ) );
			}
			if ( ! class_exists( 'Free_Library_Files' ) ) {
				require_once __DIR__ . '/../core/class-free-library-files.php';
			}
			$canonical_subtitle_written = Free_Library_Files::write_exact( $canonical_subtitle_tmp, $canonical_vtt );
			if ( is_wp_error( $canonical_subtitle_written ) ) {
				@unlink( $canonical_subtitle_tmp );
				return new WP_Error( 'subtitle_write_failed', 'Could not create canonical WebVTT.', array( 'status' => 500 ) );
			}
			$file_path                                = $canonical_subtitle_tmp;
			$file_name                                = sanitize_file_name(
				sprintf(
					'lms-%d-%s-%d-%s-%s.vtt',
					$lms_context['course_id'],
					$lms_context['entity_type'],
					$lms_context['entity_id'],
					$lms_context['language_code'],
					substr( hash( 'sha256', $canonical_vtt ), 0, 12 )
				)
			);
			$file_name_no_ext                         = pathinfo( $file_name, PATHINFO_FILENAME );
			$file_ext                                 = 'vtt';
			$mime_type                                = 'text/vtt';
			$is_pdf                                   = false;
			$playback_compatible                      = true;
			$provider                                 = 'local';
			$is_private                               = true;
			$source_metadata['original_filename']     = sanitize_file_name( $original_upload_name );
			$original_format                          = strtolower( pathinfo( $original_upload_name, PATHINFO_EXTENSION ) );
			$source_metadata['original_format']       = $original_format ? $original_format : 'timed-text';
			$source_metadata['original_source_hash']  = hash( 'sha256', $subtitle_preparation['original_content'] );
			$source_metadata['canonical_format']      = 'text/vtt';
			$source_metadata['canonical_source_hash'] = hash( 'sha256', $canonical_vtt );
			$source_metadata['cue_count']             = $subtitle_preparation['cue_count'];
		}
		if ( 'mp4' === $file_ext ) {
			$playback_compatible = true === ( new Free_Library_Media_Service() )->validate_fast_start_mp4_path( $file_path );
		}

		// 1. Cover generation logic
		if ( $is_pdf && $covers ) {
			$cover_results = free_library_generate_pdf_covers( $file_path, $file_name_no_ext );
			if ( ! is_wp_error( $cover_results ) ) {
				foreach ( $cover_results as $cover ) {
					$previews[] = array(
						'id'   => $cover['path'], // Use path as ID for UI mapping.
						'url'  => $cover['url'],
						'path' => $cover['path'],
					);
				}

				if ( ! empty( $previews ) && $auto_select_cover ) {
					$selected_thumbnail_path = $previews[0]['path'];
					if ( ! class_exists( 'Free_Library_Local_Storage' ) ) {
						require_once __DIR__ . '/../services/class-free-library-local-storage.php';
					}
					$storage       = new Free_Library_Local_Storage();
					$preview_count = count( $previews );
					for ( $i = 1; $i < $preview_count; $i++ ) {
						$storage->delete_file( $previews[ $i ]['path'] );
					}
					$previews = array(); // Clear previews since we auto-selected one.
				}
			}
		}
		if ( $is_epub && ! empty( $previews ) && $auto_select_cover ) {
			$selected_thumbnail_path = $previews[0]['path'];
			if ( ! class_exists( 'Free_Library_Local_Storage' ) ) {
				require_once __DIR__ . '/../services/class-free-library-local-storage.php';
			}
			$storage       = new Free_Library_Local_Storage();
			$preview_count = count( $previews );
			for ( $i = 1; $i < $preview_count; $i++ ) {
				$storage->delete_file( $previews[ $i ]['path'] );
			}
			$previews = array();
		}

		// Of the bytes that came, for the record: storing may move, encrypt or convert them.
		$arrived_sha256 = hash_file( 'sha256', $file['tmp_name'] );

		// 2. Encryption and 3. storage.
		$stored = $store->put( $file_path, $file_name, $mime_type, $is_private, $provider, true );
		if ( is_wp_error( $stored ) ) {
			if ( $canonical_subtitle_tmp ) {
				@unlink( $canonical_subtitle_tmp );
			}
			return $stored;
		}
		$source_type  = $stored['source_type'];
		$source_value = $stored['source_value'];
		$is_encrypted = $stored['is_encrypted'];
		$file_name    = $stored['name'];
		if ( 'google_drive' === $source_type ) {
			// The item read asks for this mark and hands the file out itself.
			$source_metadata['library_private'] = true;
		}

		// Direct subtitle uploads archive to Drive exactly like the resumable
		// completion path when an archive destination is configured. A
		// configured but unusable destination fails closed before any version
		// row exists; truly unconfigured installations stay local-only.
		if ( null !== $subtitle_preparation && 'local_file' === $source_type ) {
			$subtitle_archive_state = Free_Library_Media_Service::subtitle_drive_archive_state();
			if ( is_wp_error( $subtitle_archive_state ) ) {
				$store->discard( $stored );
				if ( $canonical_subtitle_tmp ) {
					@unlink( $canonical_subtitle_tmp );
				}
				return $subtitle_archive_state;
			}
			if ( 'ready' === $subtitle_archive_state ) {
				$subtitle_archived = $subtitle_preparation['media_service']->archive_subtitle_bytes_to_drive(
					$subtitle_preparation['original_content'],
					$canonical_vtt,
					pathinfo( (string) $original_upload_name, PATHINFO_FILENAME )
				);
				if ( is_wp_error( $subtitle_archived ) ) {
					$store->discard( $stored );
					if ( $canonical_subtitle_tmp ) {
						@unlink( $canonical_subtitle_tmp );
					}
					return $subtitle_archived;
				}
				$subtitle_archive = Free_Library_Media_Service::build_subtitle_archive_envelope(
					$subtitle_archived['original_drive_id'],
					$subtitle_archived['canonical_drive_id'],
					hash( 'sha256', $subtitle_preparation['original_content'] ),
					hash( 'sha256', $canonical_vtt ),
					strlen( $subtitle_preparation['original_content'] ),
					strlen( $canonical_vtt ),
					$subtitle_preparation['cue_count']
				);
				if ( is_wp_error( $subtitle_archive ) ) {
					$subtitle_preparation['media_service']->delete_drive_archive_if_unreferenced( $subtitle_archived['original_drive_id'] );
					$subtitle_preparation['media_service']->delete_drive_archive_if_unreferenced( $subtitle_archived['canonical_drive_id'] );
					$store->discard( $stored );
					if ( $canonical_subtitle_tmp ) {
						@unlink( $canonical_subtitle_tmp );
					}
					return $subtitle_archive;
				}
				$source_metadata['subtitle_archive'] = $subtitle_archive;
				$subtitle_drive_archived             = true;
			}
		}

		if ( $canonical_subtitle_tmp ) {
			@unlink( $canonical_subtitle_tmp );
		}

		// 4. Create Opaque DB Record (Staged File)

		$staged_author_id = get_current_user_id();
		if ( $lms_context && 'subtitle' === $lms_context['role'] ) {
			$staged_file_type = 'text/vtt';
		} else {
			$staged_file_type = pathinfo( $file['name'], PATHINFO_EXTENSION );
			$staged_file_type = $staged_file_type ? $staged_file_type : 'file';
		}
		$version_data = array(
			'item_id'             => 0, // 0 = Unattached/Staged
			'author_id'           => $staged_author_id,
			'file_type'           => $staged_file_type,
			'source_type'         => $source_type,
			'source_value'        => $source_value,
			'is_encrypted'        => $is_encrypted ? 1 : 0,
			'original_filename'   => $file_name,
			'playback_compatible' => $playback_compatible ? 1 : 0,
			'provider_managed'    => 1,
			'readiness_status'    => 'ready',
			'source_hash'         => ( $lms_context && 'subtitle' === $lms_context['role'] )
				? hash( 'sha256', $canonical_vtt )
				: hash( 'sha256', $source_type . ':' . $source_value ),
			'date_created'        => current_time( 'mysql' ),
		);
		if ( $selected_thumbnail_path ) {
			$source_metadata['staged_preview_path'] = (string) $selected_thumbnail_path;
		}
		if ( $lms_context ) {
			$version_data                    = array_merge( $version_data, Free_Library_Upload_LMS_Context::lms_version_fields( $lms_context ) );
			$version_data['source_metadata'] = Free_Library_Upload_LMS_Context::lms_claim_metadata(
				$lms_context,
				array_merge(
					$source_metadata,
					array(
						'upload_state' => 'ready',
						'provider'     => $source_type,
					)
				)
			);
		} elseif ( $source_metadata ) {
			$version_data['source_metadata'] = wp_json_encode( $source_metadata, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		}
		$staged_row = $staging->insert( $version_data );
		if ( null === $staged_row ) {
			return new WP_Error(
				'library_version_save_failed',
				'The uploaded file could not be claimed as a canonical Library version.',
				array(
					'status'  => 500,
					'cleanup' => array(
						'status' => 'deferred',
						'reason' => 'reference_write_coordination_required',
					),
				)
			);
		}

		$version_id = (int) $staged_row['id'];
		if ( $is_epub && is_array( $extracted_metadata ) && ! empty( $extracted_metadata['toc']['entries'] ) && class_exists( 'Free_Library_Version_TOC_Service' ) ) {
			$toc_kind     = $extracted_metadata['toc']['source_kind'];
			$toc_warnings = $extracted_metadata['toc']['warnings'];
			try {
				$toc_persistence = ( new Free_Library_Version_TOC_Service() )->persist_extracted_draft(
					$version_id,
					$toc_kind,
					$extracted_metadata['toc']['entries'],
					$toc_warnings,
					(int) get_current_user_id()
				);
				if ( is_wp_error( $toc_persistence ) ) {
					$extracted_metadata['toc']['persistence_status']  = 'unavailable';
					$extracted_metadata['toc']['persistence_warning'] = array(
						'code'    => $toc_persistence->get_error_code(),
						'message' => 'The extracted TOC could not be saved.',
					);
				} else {
					$extracted_metadata['toc']['persistence_status'] = (string) ( $toc_persistence['status'] ?? 'unavailable' );
					if ( isset( $toc_persistence['reason'] ) ) {
						$extracted_metadata['toc']['persistence_reason'] = sanitize_key( (string) $toc_persistence['reason'] );
					}
				}
			} catch ( Throwable $error ) {
				$extracted_metadata['toc']['persistence_status']  = 'unavailable';
				$extracted_metadata['toc']['persistence_warning'] = array(
					'code'    => 'toc_persistence_exception',
					'message' => 'The extracted TOC could not be saved.',
				);
			}
		}
		$payload = array(
			'file_id'            => $version_id,
			'original_filename'  => $original_upload_name,
			'previews'           => $previews,
			'extracted_metadata' => $extracted_metadata,
			'thumbnail_path'     => $selected_thumbnail_path,
			'thumbnail_url'      => $selected_thumbnail_path ? ( new Free_Library_Local_Storage() )->get_url( $selected_thumbnail_path ) : '',
		);
		if ( ! $staging->is_current() ) {
			return new WP_Error( 'library_version_save_failed', 'The uploaded file could not be claimed as a canonical Library version.', array( 'status' => 500 ) );
		}
		$payload = array_merge( $payload, $this->canonical_version_payload_from_row( $staged_row ) );

		// A record that cannot be written does not stop the upload.
		$origin = array(
			'route'      => 'upload',
			'name'       => (string) $original_upload_name,
			'size_bytes' => (int) $file_size,
		);
		if ( is_string( $arrived_sha256 ) ) {
			$origin['content_hash'] = 'sha256:' . $arrived_sha256;
		}
		Free_Library_Origins::record_file( $version_id, $origin );

		return new WP_REST_Response( $payload, 200 );
	}

	/**
	 * Keep where a file that was processed on Google Drive came from.
	 *
	 * @param int                 $version_id Version.
	 * @param object              $staged     Its row before processing.
	 * @param string              $drive_name Name on Google Drive before processing.
	 * @param array<string,mixed> $arrival    What Drive said: size, content_hash, facts.
	 */
	private function record_drive_arrival( int $version_id, object $staged, string $drive_name, array $arrival ): void {
		$metadata = json_decode( (string) ( $staged->source_metadata ?? '' ), true );
		$metadata = is_array( $metadata ) ? $metadata : array();
		$adopted  = 'adopt_existing' === ( $metadata['ingest_mode'] ?? '' );
		$origin   = array(
			'route' => isset( $metadata['mcp_private_import'] ) ? 'agent' : ( $adopted ? 'drive' : 'upload' ),
			// A file chosen in Drive is called what Drive calls it; an upload, what the client called it.
			'name'  => $adopted ? $drive_name : (string) ( $metadata['arrival_name'] ?? $staged->original_filename ?? '' ),
		);
		if ( isset( $arrival['size'] ) ) {
			$origin['size_bytes'] = $arrival['size'];
		}
		Free_Library_Origins::record_file( $version_id, $origin + array_intersect_key( $arrival, array( 'content_hash' => true, 'facts' => true ) ) );
	}

	/**
	 * Cancel an unattached, Library-managed staged upload by its exact version ID.
	 *
	 * @param WP_REST_Request $request Native REST request.
	 * @return WP_REST_Response|WP_Error Cancellation response or refusal.
	 */
	public function cancel_staged_file( $request ) {
		$schema_error = $this->require_media_schema();
		if ( is_wp_error( $schema_error ) ) {
			return $schema_error;
		}

		$version_id    = (int) $request->get_param( 'id' );
		$media_service = new Free_Library_Media_Service();
		$cancelled     = $media_service->cancel_staged_upload(
			$version_id,
			(int) get_current_user_id(),
			free_library_is_editor_or_admin()
		);
		if ( is_wp_error( $cancelled ) ) {
			return $cancelled;
		}

		return new WP_REST_Response(
			array(
				'deleted' => true,
				'file_id' => $version_id,
			),
			200
		);
	}

	/**
	 * Start an ordinary resumable Drive upload through the shared staging path.
	 *
	 * @param WP_REST_Request $request Native upload request.
	 * @return WP_REST_Response|WP_Error Upload stage or error.
	 */
	public function get_gdrive_upload_url( $request ) {
		return $this->start_drive_upload( $request, false );
	}

	/**
	 * Stage a personal PDF without inheriting the generic provider folder.
	 *
	 * @param WP_REST_Request $request Native file details.
	 * @return WP_REST_Response|WP_Error Native pending version or refusal.
	 */
	public function get_private_pdf_upload_url( WP_REST_Request $request ) {
		$allowed = $this->private_pdf_upload_permissions();
		return is_wp_error( $allowed ) ? $allowed : $this->start_drive_upload( $request, true );
	}

	/**
	 * Recheck provider privacy before reissuing an existing raw upload session.
	 *
	 * @param string $provider_id Exact actor-owned stage provider identity.
	 * @return bool|WP_Error Current owner-only permission proof or refusal.
	 */
	public function verify_private_pdf_stage( string $provider_id ) {
		$allowed = $this->private_pdf_upload_permissions();
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}
		try {
			return Free_Library_Google_Drive_API::instance()->assert_private_pdf_upload_is_owner_only( $provider_id );
		} catch ( Throwable $error ) {
			return new WP_Error( 'private_pdf_staging_unavailable', 'Private PDF upload privacy could not be verified.', array( 'status' => 503 ) );
		}
	}

	/**
	 * Keep the internal personal-import entry points under native policy.
	 *
	 * @return true|WP_Error Current approved editorial authority or refusal.
	 */
	private function private_pdf_upload_permissions() {
		if ( ! function_exists( 'free_library_is_editor_or_admin' ) || ! free_library_is_editor_or_admin()
			|| ! class_exists( 'Free_Library_Membership_Adapter' ) || ! Free_Library_Membership_Adapter::current_user_has_member_access() ) {
			return new WP_Error( 'private_pdf_staging_forbidden', 'Editorial permissions are required for private PDF uploads.', array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * Share native row, quota and LMS handling while fixing the provider workflow.
	 *
	 * @param WP_REST_Request $request Native upload request.
	 * @param bool            $private_pdf Whether this is the internal personal import.
	 * @return WP_REST_Response|WP_Error Native staged upload or refusal.
	 */
	private function start_drive_upload( $request, bool $private_pdf ) {
		$upload_database = $GLOBALS['wpdb'];
		$upload_actor    = (int) get_current_user_id();
		if ( ! $this->upload_actor_is_approved( $upload_actor ) ) {
			return $this->upload_staging_forbidden_error();
		}
		$staging      = new Free_Library_Upload_Version_Persistence( $upload_database, $upload_actor );
		$schema_error = $this->require_media_schema();
		if ( is_wp_error( $schema_error ) ) {
			return $schema_error;
		}
		$lms_context = Free_Library_Upload_LMS_Context::get_lms_upload_context( $request, false, $upload_actor );
		if ( is_wp_error( $lms_context ) ) {
			return $lms_context;
		}
		if ( ! $this->upload_actor_has_staging_authority( $upload_actor, is_array( $lms_context ) ) ) {
			return $this->upload_staging_forbidden_error();
		}
		$capacity = Free_Library_Upload_LMS_Context::assert_staging_capacity( $upload_database, $staging );
		if ( is_wp_error( $capacity ) ) {
			return $capacity;
		}
		if ( ! $staging->is_current() ) {
			return new WP_Error( 'library_version_save_failed', 'The provider upload could not be staged as a canonical Library version.', array( 'status' => 500 ) );
		}
		if ( $private_pdf && null !== $lms_context ) {
			return new WP_Error( 'private_pdf_staging_scope_invalid', 'Personal PDF staging cannot use a course upload context.', array( 'status' => 400 ) );
		}
		if ( $lms_context && 'subtitle' === $lms_context['role'] ) {
			return $this->start_lms_subtitle_drive_upload( $request, $lms_context, $staging );
		}
		if ( $this->is_lms_document_upload_candidate(
			$lms_context,
			$request->get_param( 'file_name' ),
			$request->get_param( 'file_type' )
		) ) {
			return $this->start_lms_document_drive_upload( $request, $lms_context, $staging );
		}
		$params    = $request->get_params();
		$file_name = isset( $params['file_name'] ) ? sanitize_file_name( $params['file_name'] ) : '';
		$file_type = isset( $params['file_type'] ) ? sanitize_text_field( $params['file_type'] ) : '';
		$file_size = isset( $params['file_size'] ) ? intval( $params['file_size'] ) : 0;

		if ( empty( $file_name ) || empty( $file_type ) || empty( $file_size ) ) {
			return new WP_Error( 'bad_request', 'Missing file details.', array( 'status' => 400 ) );
		}
		if ( $private_pdf && 'application/pdf' !== $file_type ) {
			return new WP_Error( 'private_pdf_staging_type_invalid', 'A PDF file is required for personal PDF staging.', array( 'status' => 400 ) );
		}
		// This limit governs the client-to-provider resumable transfer only. The bytes do not pass through WordPress.
		// Keep it separate from the server-side adoption/processing ceiling.
		$maximum_size = max( 1, (int) apply_filters( 'free_library_max_resumable_provider_upload_bytes', 4 * GB_IN_BYTES, $file_type ) );
		if ( $file_size < 1 || $file_size > $maximum_size ) {
			return new WP_Error(
				'upload_size_limit',
				'The requested provider upload exceeds the configured size limit.',
				array(
					'status'        => 413,
					'maximum_bytes' => $maximum_size,
				)
			);
		}

		$gdrive_api = Free_Library_Google_Drive_API::instance();

		$home_url_parsed = parse_url( home_url() );
		$origin_url      = $home_url_parsed['scheme'] . '://' . $home_url_parsed['host'];
		if ( ! empty( $home_url_parsed['port'] ) ) {
			$origin_url .= ':' . $home_url_parsed['port'];
		}

		$result = $private_pdf
			? $gdrive_api->get_private_pdf_resumable_upload_url( $file_size, $origin_url )
			: $gdrive_api->get_resumable_upload_url( $file_name, $file_type, $file_size, $origin_url );

		if ( is_wp_error( $result ) ) {
			return new WP_Error( 'gdrive_error', 'Failed to get upload URL: ' . $result->get_error_message(), array( 'status' => 500 ) );
		}
		if ( ! is_array( $result ) || ! isset( $result['file_id'], $result['upload_url'] )
			|| ! is_string( $result['file_id'] ) || '' === trim( $result['file_id'] )
			|| ! is_string( $result['upload_url'] ) || '' === trim( $result['upload_url'] ) ) {
			return new WP_Error( 'gdrive_error', 'Failed to get upload URL: The provider returned an invalid upload session.', array( 'status' => 500 ) );
		}

		// Stage the file immediately so that if the client upload succeeds but server processing fails, GC can clean it up.
		$ext = strtolower( pathinfo( $file_name, PATHINFO_EXTENSION ) );
		$ext = $ext ? $ext : 'file';
		if ( $private_pdf ) {
			$ext = 'pdf';
		}

		$version_data = array(
			'item_id'           => 0, // Staged.
			'author_id'         => get_current_user_id(),
			'file_type'         => $ext,
			'source_type'       => 'google_drive',
			'source_value'      => $result['file_id'],
			'is_encrypted'      => 0, // Will be updated by process_gdrive_file.
			'original_filename' => $file_name,
			'provider_managed'  => 1,
			'readiness_status'  => 'pending',
			'source_hash'       => hash( 'sha256', 'google_drive:' . $result['file_id'] ),
			'date_created'      => current_time( 'mysql' ),
		);
		if ( $lms_context ) {
			$version_data                    = array_merge( $version_data, Free_Library_Upload_LMS_Context::lms_version_fields( $lms_context ) );
			$version_data['source_metadata'] = Free_Library_Upload_LMS_Context::lms_claim_metadata(
				$lms_context,
				array(
					'upload_state' => 'pending',
					'provider'     => 'google_drive',
				)
			);
		} else {
			// The name as the client gave it, for the file's record once it has arrived.
			$version_data['source_metadata'] = wp_json_encode( array( 'arrival_name' => (string) $params['file_name'] ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		}
		$staged_row = $staging->insert( $version_data );
		if ( null === $staged_row ) {
			// An unacknowledged insert can still have persisted; retain its allocated object.
			return new WP_Error(
				'library_version_save_failed',
				'The provider upload could not be staged as a canonical Library version.',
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
		);
		$payload = array_merge( $payload, $this->canonical_version_payload_from_row( $staged_row ) );
		return new WP_REST_Response( $payload, 200 );
	}

	/**
	 * Build the fixed internal service with only named controller-owned helpers.
	 *
	 * @return Free_Library_LMS_Document_Upload_Service The internal upload service.
	 */
	private function create_lms_document_upload_service() {
		return new Free_Library_LMS_Document_Upload_Service(
			array(
				'lms_version_fields'             => function ( $context ) {
					return Free_Library_Upload_LMS_Context::lms_version_fields( $context ); },
				'lms_claim_metadata'             => function ( $context, $extra ) {
					return Free_Library_Upload_LMS_Context::lms_claim_metadata( $context, $extra ); },
				'assert_staged_lms_claim'        => function ( $version, $context, $source_type ) {
					return Free_Library_Upload_LMS_Context::assert_staged_lms_claim( $version, $context, $source_type ); },
				'canonical_version_payload'      => function ( $version ) {
					return $this->canonical_version_payload_from_row( $version ); },
				'gdrive_adoption_size'           => function ( $details ) {
					return Free_Library_Upload_LMS_Context::gdrive_adoption_size( $details ); },
				'persist_extracted_toc_advisory' => function ( $metadata, $version_id ) {
					return $this->persist_extracted_toc_advisory( $metadata, $version_id ); },
			)
		);
	}

	/**
	 * Pass only the five declaration fields owned by the document service.
	 *
	 * @param mixed $request The raw REST request DTO.
	 * @return array<string, mixed> The declaration fields read from the request.
	 */
	private function lms_document_declaration_from_request( $request ) {
		$declaration = array();
		foreach ( array( 'file_name', 'file_type', 'file_size', 'expected_sha256', 'resource_upload_id' ) as $field ) {
			$declaration[ $field ] = $request->get_param( $field );
		}
		return $declaration;
	}

	/**
	 * Compatibility bridge retained for the existing upload route and fixtures.
	 *
	 * @param mixed $lms_context The resolved LMS upload context.
	 * @param mixed $raw_name The raw filename value from the request.
	 * @param mixed $raw_mime The raw MIME value from the request.
	 * @return bool Whether the request belongs to the LMS document upload route.
	 */
	private function is_lms_document_upload_candidate( $lms_context, $raw_name, $raw_mime ) {
		return Free_Library_LMS_Document_Upload_Service::is_candidate( $lms_context, $raw_name, $raw_mime );
	}

	/**
	 * Delegate a start operation and map its finite result to REST.
	 *
	 * @param mixed                                   $request The raw REST request DTO.
	 * @param mixed                                   $lms_context The resolved LMS upload context.
	 * @param Free_Library_Upload_Version_Persistence $staging Original upload persistence context.
	 * @return WP_REST_Response|WP_Error The REST result from the upload service.
	 */
	private function start_lms_document_drive_upload( $request, $lms_context, Free_Library_Upload_Version_Persistence $staging ) {
		$payload = $this->create_lms_document_upload_service()->start(
			$this->lms_document_declaration_from_request( $request ),
			$lms_context,
			$staging
		);
		return is_wp_error( $payload ) ? $payload : new WP_REST_Response( $payload, 200 );
	}

	/**
	 * Delegate exact completion and map its finite result to REST.
	 *
	 * @param mixed                                   $existing_staged The staged version record.
	 * @param mixed                                   $lms_context The resolved LMS upload context.
	 * @param mixed                                   $request The raw REST request DTO.
	 * @param mixed                                   $gdrive_id The Google Drive file identifier.
	 * @param mixed                                   $staged_metadata The decoded staged metadata.
	 * @param mixed                                   $document_upload The staged document upload declaration.
	 * @param mixed                                   $auto_select_cover Whether to select a cover automatically.
	 * @param Free_Library_Upload_Version_Persistence $staging Original upload persistence context.
	 * @return WP_REST_Response|WP_Error The REST result from the upload service.
	 */
	private function complete_lms_document_drive_upload( $existing_staged, $lms_context, $request, $gdrive_id, $staged_metadata, $document_upload, $auto_select_cover, Free_Library_Upload_Version_Persistence $staging ) {
		$payload = $this->create_lms_document_upload_service()->complete(
			$existing_staged,
			$lms_context,
			$this->lms_document_declaration_from_request( $request ),
			$gdrive_id,
			$staged_metadata,
			$document_upload,
			$staging,
			$auto_select_cover
		);
		return is_wp_error( $payload ) ? $payload : new WP_REST_Response( $payload, 200 );
	}
	/**
	 * Build the fixed internal subtitle lifecycle with shared controller helpers.
	 *
	 * @return Free_Library_LMS_Subtitle_Upload_Service Internal subtitle upload service.
	 */
	private function create_lms_subtitle_upload_service() {
		return new Free_Library_LMS_Subtitle_Upload_Service(
			array(
				'lms_version_fields'        => function ( $context ) {
					return Free_Library_Upload_LMS_Context::lms_version_fields( $context );
				},
				'lms_claim_metadata'        => function ( $context, $extra ) {
					return Free_Library_Upload_LMS_Context::lms_claim_metadata( $context, $extra );
				},
				'assert_staged_lms_claim'   => function ( $version, $context, $source_type ) {
					return Free_Library_Upload_LMS_Context::assert_staged_lms_claim( $version, $context, $source_type );
				},
				'canonical_version_payload' => function ( $version ) {
					return $this->canonical_version_payload_from_row( $version );
				},
			)
		);
	}

	/**
	 * Map the subtitle declaration and return its staged REST receipt.
	 *
	 * @param WP_REST_Request                         $request Native REST upload request.
	 * @param array<string,mixed>                     $lms_context Checked LMS upload context.
	 * @param Free_Library_Upload_Version_Persistence $staging Original upload persistence context.
	 * @return WP_REST_Response|WP_Error Upload stage or refusal.
	 */
	private function start_lms_subtitle_drive_upload( $request, $lms_context, Free_Library_Upload_Version_Persistence $staging ) {
		$declaration = array(
			'file_name'       => $request->get_param( 'file_name' ),
			'file_type'       => $request->get_param( 'file_type' ),
			'file_size'       => $request->get_param( 'file_size' ),
			'expected_sha256' => $request->get_param( 'expected_sha256' ),
		);
		$payload     = $this->create_lms_subtitle_upload_service()->start( $declaration, $lms_context, $staging );
		return is_wp_error( $payload ) ? $payload : new WP_REST_Response( $payload, 200 );
	}

	/**
	 * Map exact subtitle completion to its REST receipt.
	 *
	 * @param mixed                                   $existing_staged Raw staged version row.
	 * @param array<string,mixed>                     $lms_context Checked LMS upload context.
	 * @param mixed                                   $gdrive_id Raw staged provider identity.
	 * @param Free_Library_Upload_Version_Persistence $staging Original upload persistence context.
	 * @return WP_REST_Response|WP_Error Completion response or refusal.
	 */
	private function complete_lms_subtitle_drive_upload( $existing_staged, $lms_context, $gdrive_id, Free_Library_Upload_Version_Persistence $staging ) {
		$payload = $this->create_lms_subtitle_upload_service()->complete( $existing_staged, $lms_context, $gdrive_id, $staging );
		return is_wp_error( $payload ) ? $payload : new WP_REST_Response( $payload, 200 );
	}

	/**
	 * Start a resumable YouTube upload and optionally stage its LMS identity.
	 *
	 * @param WP_REST_Request $request Native REST upload request.
	 * @return WP_REST_Response|WP_Error Upload stage or refusal.
	 */
	public function get_youtube_upload_url( $request ) {
		$upload_database = $GLOBALS['wpdb'] ?? null;
		$schema_error    = $this->require_media_schema();
		if ( is_wp_error( $schema_error ) ) {
			return $schema_error;
		}
		// A plain editor resumable session has no canonical staging identity.
		$course_candidate = $request->get_param( 'lms_course_id' );
		$owned_upload     = is_scalar( $course_candidate ) && (int) $course_candidate > 0;
		$upload_actor     = null;
		$staging          = null;
		if ( $owned_upload ) {
			if ( ! is_object( $upload_database ) ) {
				return new WP_Error( 'library_version_save_failed', 'The YouTube upload could not be staged as a canonical Library version.', array( 'status' => 500 ) );
			}
			$upload_actor = (int) get_current_user_id();
			$staging      = new Free_Library_Upload_Version_Persistence( $upload_database, $upload_actor );
		}
		$capacity = Free_Library_Upload_LMS_Context::assert_staging_capacity( $upload_database, $staging );
		if ( is_wp_error( $capacity ) ) {
			return $capacity;
		}
		$lms_context = Free_Library_Upload_LMS_Context::get_lms_upload_context( $request, false, $upload_actor );
		if ( is_wp_error( $lms_context ) ) {
			return $lms_context;
		}
		if ( $lms_context && ( null === $staging || ! $staging->is_current() ) ) {
			return new WP_Error( 'library_version_save_failed', 'The YouTube upload could not be staged as a canonical Library version.', array( 'status' => 500 ) );
		}
		if ( ! $lms_context && ! free_library_is_editor_or_admin() ) {
			return new WP_Error( 'youtube_upload_forbidden', 'Only Library editors may upload directly to the shared YouTube channel.', array( 'status' => 403 ) );
		}
		if ( $lms_context && ! in_array( $lms_context['role'], array( 'main', 'dub' ), true ) ) {
			return new WP_Error( 'youtube_video_role_required', 'YouTube uploads can only back main or dubbed video tracks.', array( 'status' => 409 ) );
		}
		$params           = $request->get_params();
		$title            = isset( $params['title'] ) ? sanitize_text_field( wp_unslash( $params['title'] ) ) : 'Untitled Video';
		$description_html = isset( $params['description'] ) ? wp_unslash( $params['description'] ) : '';
		if ( ! is_string( $description_html ) ) {
			return new WP_Error( 'invalid_description', __( 'The video description must be text.', 'free-library' ), array( 'status' => 400 ) );
		}
		$description      = '';
		if ( ! empty( $description_html ) ) {
			$temp_desc   = str_ireplace( '</p>', "\n\n", $description_html );
			$temp_desc   = str_ireplace( array( '<br>', '<br/>', '<br />' ), "\n", $temp_desc );
			$temp_desc   = strip_tags( $temp_desc );
			$temp_desc   = wp_specialchars_decode( $temp_desc, ENT_QUOTES );
			$description = trim( $temp_desc );
		}
		$privacy_status = isset( $params['privacy_status'] ) ? sanitize_text_field( $params['privacy_status'] ) : 'unlisted';
		$language       = isset( $params['language'] ) ? sanitize_text_field( wp_unslash( $params['language'] ) ) : '';

		if ( ! in_array( $privacy_status, array( 'public', 'private', 'unlisted' ) ) ) {
			$privacy_status = 'unlisted';
		}

		$lang_code = null;
		if ( ! empty( $language ) ) {
			$main_language       = explode( ',', $language )[0];
			$normalized_language = free_library_normalize_language_code( $main_language, 'und' );
			$primary_language    = explode( '-', $normalized_language )[0];
			if ( 2 === strlen( $primary_language ) && ctype_alpha( $primary_language ) ) {
				$lang_code = $primary_language;
			}
		}

		$youtube_api   = Free_Library_YouTube_API::instance();
		$upload_intent = null;
		if ( $lms_context ) {
			if ( ( isset( $params['expected_sha256'] ) && ( ! is_string( $params['expected_sha256'] ) || ! preg_match( '/^[a-fA-F0-9]{64}$/', $params['expected_sha256'] ) ) ) || ( isset( $params['file_size'] ) && ( ( ! is_int( $params['file_size'] ) && ! is_string( $params['file_size'] ) ) || ! preg_match( '/^[1-9][0-9]*$/', (string) $params['file_size'] ) || (float) $params['file_size'] > PHP_INT_MAX ) ) || ( isset( $params['file_name'] ) && ! is_string( $params['file_name'] ) ) || ( isset( $params['file_type'] ) && ! is_string( $params['file_type'] ) ) ) {
				return new WP_Error( 'youtube_upload_declaration_invalid', 'The original video declaration is invalid.', array( 'status' => 400 ) );
			}
			$channel_id = $youtube_api->get_authenticated_channel_id();
			if ( is_wp_error( $channel_id ) ) {
				return $channel_id;
			}
			$upload_intent = array(
				'channel_id'           => $channel_id,
				'privacy_status'       => $privacy_status,
				'upload_binding'       => 'caller_reported',
				'original_declaration' => array(
					'evidence'   => 'declared',
					'filename'   => sanitize_file_name( basename( str_replace( '\\', '/', (string) ( $params['file_name'] ?? '' ) ) ) ),
					'mime_type'  => sanitize_text_field( (string) ( $params['file_type'] ?? '' ) ),
					'size_bytes' => isset( $params['file_size'] ) && is_numeric( $params['file_size'] ) && (float) $params['file_size'] > 0 && (float) $params['file_size'] <= PHP_INT_MAX ? (int) $params['file_size'] : null,
					'sha256'     => is_string( $params['expected_sha256'] ?? null ) && preg_match( '/^[a-fA-F0-9]{64}$/', $params['expected_sha256'] ) ? strtolower( $params['expected_sha256'] ) : null,
				),
			);
		}

		$home_url_parsed = parse_url( home_url() );
		$origin_url      = $home_url_parsed['scheme'] . '://' . $home_url_parsed['host'];
		if ( ! empty( $home_url_parsed['port'] ) ) {
			$origin_url .= ':' . $home_url_parsed['port'];
		}

		$upload_url = $youtube_api->get_resumable_upload_url( $title, $description, $privacy_status, $origin_url, $lang_code );

		if ( is_wp_error( $upload_url ) ) {
			return new WP_Error( 'youtube_error', 'Failed to get YouTube upload URL: ' . $upload_url->get_error_message(), array( 'status' => 500 ) );
		}

		if ( ! $lms_context ) {
			return new WP_REST_Response( array( 'upload_url' => $upload_url ), 200 );
		}

		$staged_author_id                = get_current_user_id();
		$original_filename               = $upload_intent['original_declaration']['filename'];
		$original_filename               = $original_filename ? $original_filename : sanitize_file_name( $title );
		$version_data                    = array_merge(
			array(
				'item_id'             => 0,
				'author_id'           => $staged_author_id,
				'file_type'           => 'video',
				'source_type'         => 'youtube',
				'source_value'        => '',
				'is_encrypted'        => 0,
				'original_filename'   => $original_filename ? $original_filename : 'video',
				'readiness_status'    => 'pending',
				'playback_compatible' => 1,
				// The provider response does not cryptographically bind the final
				// video ID to this resumable URL. Treat the claimed ID as
				// non-managed so no deletion path can remove an unrelated/manual
				// channel video if a manager supplies the wrong ID.
				'provider_managed'    => 0,
				'date_created'        => current_time( 'mysql' ),
			),
			Free_Library_Upload_LMS_Context::lms_version_fields( $lms_context )
		);
		$version_data['source_metadata'] = Free_Library_Upload_LMS_Context::lms_claim_metadata(
			$lms_context,
			array(
				'upload_state'          => 'pending',
				'provider'              => 'youtube',
				'provider_ownership'    => 'unverified_non_managed',
				'youtube_upload_intent' => $upload_intent,
			)
		);
		$staged_row                      = $staging->insert( $version_data );
		if ( null === $staged_row ) {
			return new WP_Error( 'library_version_save_failed', 'The YouTube upload could not be staged as a canonical Library version.', array( 'status' => 500 ) );
		}
		$payload = array_merge( array( 'upload_url' => $upload_url ), $this->canonical_version_payload_from_row( $staged_row ) );
		return new WP_REST_Response( $payload, 200 );
	}

	/**
	 * Create a ready, non-managed canonical version for an existing YouTube video.
	 *
	 * @param WP_REST_Request $request Current upload request.
	 * @return WP_REST_Response|WP_Error Confirmed staged link or finite refusal.
	 */
	public function link_youtube_video( $request ) {
		$schema_error = $this->require_media_schema();
		if ( is_wp_error( $schema_error ) ) {
			return $schema_error;
		}
		$capacity = Free_Library_Upload_LMS_Context::assert_staging_capacity();
		if ( is_wp_error( $capacity ) ) {
			return $capacity;
		}
		$lms_context = Free_Library_Upload_LMS_Context::get_lms_upload_context( $request, true );
		if ( is_wp_error( $lms_context ) ) {
			return $lms_context;
		}
		if ( ! in_array( $lms_context['role'], array( 'main', 'dub' ), true ) ) {
			return new WP_Error( 'youtube_video_role_required', 'YouTube videos can only back main or dubbed video tracks.', array( 'status' => 409 ) );
		}

		$provider_ref = sanitize_text_field( (string) $request->get_param( 'provider_ref' ) );
		if ( ! preg_match( '/^[A-Za-z0-9_-]{11}$/', $provider_ref ) ) {
			return new WP_Error( 'invalid_youtube_video_id', 'An 11-character YouTube video ID is required.', array( 'status' => 400 ) );
		}
		$title    = sanitize_text_field( (string) $request->get_param( 'title' ) );
		$filename = sanitize_file_name( $title );

		$version_data                    = array_merge(
			array(
				'item_id'             => 0,
				'author_id'           => get_current_user_id(),
				'file_type'           => 'video',
				'source_type'         => 'youtube',
				'source_value'        => $provider_ref,
				'is_encrypted'        => 0,
				'original_filename'   => $filename ? $filename : 'youtube-' . $provider_ref,
				'readiness_status'    => 'ready',
				'playback_compatible' => 1,
				// Existing channel videos are referenced, never owned or deleted by
				// the Library cleanup lifecycle.
				'provider_managed'    => 0,
				'source_hash'         => hash( 'sha256', 'youtube:' . $provider_ref ),
				'date_created'        => current_time( 'mysql' ),
			),
			Free_Library_Upload_LMS_Context::lms_version_fields( $lms_context )
		);
		$version_data['source_metadata'] = Free_Library_Upload_LMS_Context::lms_claim_metadata(
			$lms_context,
			array(
				'upload_state'       => 'ready',
				'provider'           => 'youtube',
				'provider_ownership' => 'external_link',
			)
		);
		$version                         = Free_Library_YouTube_Link_Staging::persist( $version_data );
		if ( is_wp_error( $version ) ) {
			return $version;
		}

		return new WP_REST_Response( $this->canonical_version_payload_from_row( $version ), 200 );
	}

	/**
	 * Build the YouTube claim owner with the existing staged-claim authority.
	 *
	 * @return Free_Library_YouTube_Upload_Claim_Service Internal YouTube claim service.
	 */
	private function create_youtube_upload_claim_service() {
		return new Free_Library_YouTube_Upload_Claim_Service(
			function ( $version, $context, $source_type ) {
				return Free_Library_Upload_LMS_Context::assert_staged_lms_claim( $version, $context, $source_type );
			}
		);
	}

	/**
	 * Bind a completed provider identity to the exact staged Library version.
	 *
	 * @param WP_REST_Request $request Native REST claim request.
	 * @return WP_REST_Response|WP_Error Claimed version response or refusal.
	 */
	public function claim_provider_upload( $request ) {
		$schema_error = $this->require_media_schema();
		if ( is_wp_error( $schema_error ) ) {
			return $schema_error;
		}
		$admitted_actor = (int) get_current_user_id();
		$lms_context    = Free_Library_Upload_LMS_Context::get_lms_upload_context( $request, true );
		if ( is_wp_error( $lms_context ) ) {
			return $lms_context;
		}

		$provider     = sanitize_key( (string) $request->get_param( 'provider' ) );
		$version_id   = (int) $request->get_param( 'library_version_id' );
		$provider_ref = sanitize_text_field( (string) $request->get_param( 'provider_ref' ) );
		if ( 'youtube' !== $provider ) {
			return new WP_Error( 'unsupported_provider_claim', 'Only completed YouTube resumable uploads use this claim endpoint.', array( 'status' => 400 ) );
		}
		if ( $version_id < 1 || ! preg_match( '/^[A-Za-z0-9_-]{11}$/', $provider_ref ) ) {
			return new WP_Error( 'invalid_provider_claim', 'A canonical version ID and 11-character YouTube video ID are required.', array( 'status' => 400 ) );
		}

		$row = $this->create_youtube_upload_claim_service()->claim(
			$version_id,
			$provider_ref,
			$lms_context,
			$admitted_actor,
			function () use ( $request ): mixed {
				return Free_Library_Upload_LMS_Context::get_lms_upload_context( $request, true );
			}
		);
		return is_wp_error( $row ) ? $row : new WP_REST_Response( $this->canonical_version_payload_from_row( $row ), 200 );
	}

	/**
	 * Generate PDF previews from an owned attachment or exact staged Drive upload.
	 *
	 * @param WP_REST_Request $request Native REST preview request.
	 * @return WP_REST_Response|WP_Error Preview response or refusal.
	 */
	public function generate_previews( $request ) {
		if ( function_exists( 'set_time_limit' ) ) {
			// Increase memory/time for image processing.
			@set_time_limit( 300 );
		}
		$this->raise_processing_memory_limit();

		$params         = $request->get_params();
		$media_id       = isset( $params['media_id'] ) ? intval( $params['media_id'] ) : 0;
		$gdrive_id      = isset( $params['gdrive_id'] ) ? sanitize_text_field( $params['gdrive_id'] ) : '';
		$staged_file_id = isset( $params['staged_file_id'] ) ? intval( $params['staged_file_id'] ) : 0;

		// 100MB Limit (in bytes)
		$size_limit = 100 * 1024 * 1024;

		$file_path        = '';
		$temp_file        = ''; // To clean up if downloaded from GDrive.
		$file_name_no_ext = 'document';

		// Scenario A: Local Media Library.
		if ( $media_id ) {
			if (
				'attachment' !== get_post_type( $media_id ) ||
				( ! free_library_is_editor_or_admin() && (int) get_post_field( 'post_author', $media_id ) !== get_current_user_id() )
			) {
				return new WP_Error( 'rest_attachment_forbidden', __( 'You may only preview an attachment you uploaded.', 'free-library' ), array( 'status' => 403 ) );
			}
			$file_path = get_attached_file( $media_id );
			if ( ! $file_path || ! file_exists( $file_path ) ) {
				return new WP_Error( 'file_not_found', __( 'Local file not found.', 'free-library' ), array( 'status' => 404 ) );
			}

			if ( filesize( $file_path ) > $size_limit ) {
				return new WP_Error( 'file_too_large', __( 'File is larger than 100MB. Cover generation skipped.', 'free-library' ), array( 'status' => 400 ) );
			}

			$mime = get_post_mime_type( $media_id );
			if ( 'application/pdf' !== $mime ) {
				return new WP_Error( 'invalid_mime', __( 'File is not a PDF.', 'free-library' ), array( 'status' => 400 ) );
			}

			$file_name_no_ext = pathinfo( get_the_title( $media_id ), PATHINFO_FILENAME );
		} elseif ( $gdrive_id ) {
			// Scenario B: Google Drive.
			global $wpdb;
			$versions_table = Free_Library_Database::instance()->get_table_name( 'item_versions' );
			$staged         = $staged_file_id > 0 ? $wpdb->get_row(
				$wpdb->prepare(
					'SELECT * FROM %i WHERE id = %d',
					$versions_table,
					$staged_file_id
				)
			) : null;
			if (
				! $staged ||
				0 !== (int) $staged->item_id ||
				'google_drive' !== (string) $staged->source_type ||
				( ! free_library_is_editor_or_admin() && get_current_user_id() !== (int) $staged->author_id )
			) {
				return new WP_Error( 'staged_version_forbidden', __( 'The exact staged Drive upload is required.', 'free-library' ), array( 'status' => 403 ) );
			}
			if ( ! hash_equals( (string) $staged->source_value, (string) $gdrive_id ) ) {
				return new WP_Error( 'provider_reference_mismatch', __( 'The Drive object does not match the staged upload.', 'free-library' ), array( 'status' => 409 ) );
			}
			$gdrive_api = Free_Library_Google_Drive_API::instance();
			if ( ! $gdrive_api->is_authorized() ) {
				return new WP_Error( 'gdrive_error', __( 'Google Drive API not authorized.', 'free-library' ), array( 'status' => 500 ) );
			}

			// Get Metadata first to check size/mime.
			$details = $gdrive_api->get_file_details( $gdrive_id, 'name, mimeType, size' );
			if ( is_wp_error( $details ) ) {
				return $details;
			}

			if ( intval( $details->getSize() ) > $size_limit ) {
				return new WP_Error( 'file_too_large', __( 'File is larger than 100MB. Cover generation skipped.', 'free-library' ), array( 'status' => 400 ) );
			}

			if ( $details->getMimeType() !== 'application/pdf' ) {
				return new WP_Error( 'invalid_mime', __( 'File is not a PDF.', 'free-library' ), array( 'status' => 400 ) );
			}

			$file_name_no_ext = pathinfo( $details->getName(), PATHINFO_FILENAME );

			// Download to temp.
			require_once ABSPATH . 'wp-admin/includes/file.php';
			$temp_file            = wp_tempnam( 'fl_pdf_' );
			$normalized_temp_file = wp_normalize_path( (string) $temp_file );
			$normalized_temp_dir  = trailingslashit( wp_normalize_path( get_temp_dir() ) );
			if ( '' === $normalized_temp_file
				|| in_array( '..', explode( '/', $normalized_temp_file ), true )
				|| ! str_starts_with( $normalized_temp_file, $normalized_temp_dir )
				|| rtrim( $normalized_temp_file, '/' ) === rtrim( $normalized_temp_dir, '/' ) ) {
				if ( '' !== $normalized_temp_file && is_file( $temp_file ) ) {
					@unlink( $temp_file );
				}
				return new WP_Error( 'server_error', __( 'Could not create temp file.', 'free-library' ), array( 'status' => 500 ) );
			}
			$temp_file = $normalized_temp_file;

			$download = $gdrive_api->download_file_to_path( $gdrive_id, $temp_file );
			if ( is_wp_error( $download ) ) {
				@unlink( $temp_file );
				return $download;
			}
			$file_path = $temp_file;
		} else {
			return new WP_Error( 'bad_request', __( 'No media_id or gdrive_id specified.', 'free-library' ), array( 'status' => 400 ) );
		}

		$actual_mime = function_exists( 'mime_content_type' ) ? mime_content_type( $file_path ) : '';
		if ( 'application/pdf' !== $actual_mime ) {
			if ( $temp_file && file_exists( $temp_file ) ) {
				@unlink( $temp_file );
			}
			return new WP_Error( 'invalid_mime', __( 'File content is not a PDF.', 'free-library' ), array( 'status' => 415 ) );
		}

		// Generate Covers.
		$cover_results = free_library_generate_pdf_covers( $file_path, $file_name_no_ext );

		// Cleanup temp file if used.
		if ( $temp_file && file_exists( $temp_file ) ) {
			@unlink( $temp_file );
		}

		if ( is_wp_error( $cover_results ) ) {
			return $cover_results;
		}

		$previews = array();
		foreach ( $cover_results as $cover ) {
			$previews[] = array(
				'id'   => $cover['id'], // String path.
				'url'  => $cover['url'],
				'path' => $cover['path'],
			);
		}

		return new WP_REST_Response( array( 'previews' => $previews ), 200 );
	}

	/**
	 * Remove only unselected generated previews and report each failed outcome.
	 *
	 * @param WP_REST_Request $request Current uploader request.
	 * @return WP_REST_Response|WP_Error Finite cleanup result.
	 */
	public function cleanup_previews( $request ) {
		$params  = $request->get_params();
		$raw_ids = isset( $params['all_ids'] ) && is_array( $params['all_ids'] ) ? $params['all_ids'] : array();
		if ( empty( $raw_ids ) ) {
			return new WP_REST_Response( array( 'message' => 'Nothing to clean up.' ), 200 );
		}

		$canonical_reference = static function ( $value ): string {
			if ( ! is_string( $value ) ) {
				return '';
			}
			$value = str_replace( '\\', '/', sanitize_text_field( $value ) );
			if ( str_contains( $value, '..' ) || 1 !== preg_match( '#\A(?:free-library/)?temp/(u[0-9]+-[A-Za-z0-9]{12}-[^/]+)\z#', $value, $matches ) ) {
				return '';
			}
			return 'free-library/temp/' . $matches[1];
		};
		$selected_id         = $canonical_reference( $params['selected_id'] ?? '' );
		$all_ids             = array();
		foreach ( $raw_ids as $value ) {
			$reference = $canonical_reference( $value );
			if ( '' !== $reference && $reference !== $selected_id ) {
				$all_ids[ $reference ] = true;
			}
		}

		$eligible   = array();
		$failed_ids = array();
		foreach ( array_keys( $all_ids ) as $reference ) {
			try {
				if ( free_library_current_user_owns_temp_preview( $reference ) ) {
					$eligible[] = $reference;
				}
			} catch ( Throwable $error ) {
				$failed_ids[] = $reference;
			}
		}

		$deleted_count = 0;
		if ( ! empty( $eligible ) ) {
			$storage = null;
			try {
				if ( ! class_exists( 'Free_Library_Local_Storage' ) ) {
					require_once __DIR__ . '/../services/class-free-library-local-storage.php';
				}
				$storage = new Free_Library_Local_Storage( false );
			} catch ( Throwable $error ) {
				$failed_ids = array_merge( $failed_ids, $eligible );
			}
			if ( null !== $storage ) {
				foreach ( $eligible as $reference ) {
					try {
						$deleted = $storage->delete_file( $reference );
					} catch ( Throwable $error ) {
						$deleted = false;
					}
					if ( true === $deleted ) {
						++$deleted_count;
					} else {
						$failed_ids[] = $reference;
					}
				}
			}
		}

		if ( ! empty( $failed_ids ) ) {
			return new WP_Error(
				'preview_cleanup_failed',
				__( 'Some temporary previews could not be removed.', 'free-library' ),
				array(
					'status'     => 500,
					'deleted'    => $deleted_count,
					'failed_ids' => $failed_ids,
				)
			);
		}
		return new WP_REST_Response(
			array(
				'message' => __( 'Cleanup complete.', 'free-library' ),
				'deleted' => $deleted_count,
			),
			200
		);
	}

	/**
	 * Check a staged upload principal against outer membership and authoring authority.
	 *
	 * @param int $user_id        WordPress principal ID.
	 * @return bool Whether the principal is membership-approved.
	 */
	private function upload_actor_is_approved( int $user_id ): bool {
		if ( $user_id < 1 || ! class_exists( 'Free_Library_Membership_Adapter' ) ) {
			return false;
		}
		try {
			return (bool) Free_Library_Membership_Adapter::is_approved_principal( $user_id );
		} catch ( Throwable $error ) {
			return false;
		}
	}

	/** Whether the current user may send files of their own accord, as POST /uploads/file asks before it takes one. */
	public function may_send_files(): bool {
		return $this->upload_actor_has_staging_authority( (int) get_current_user_id(), false );
	}

	/**
	 * Decide whether an approved actor may stage an upload.
	 *
	 * @param int  $user_id       WordPress principal ID.
	 * @param bool $has_lms_scope Whether an LMS context or declaration is present.
	 * @return bool Whether staging is authorized.
	 */
	private function upload_actor_has_staging_authority( int $user_id, bool $has_lms_scope ): bool {
		if ( ! $this->upload_actor_is_approved( $user_id ) ) {
			return false;
		}
		if ( $has_lms_scope ) {
			return true;
		}
		try {
			if ( function_exists( 'free_library_is_editor_or_admin' ) && free_library_is_editor_or_admin() ) {
				return true;
			}
		} catch ( Throwable $error ) {
			return false;
		}
		// Whoever may add books of their own needs their files as well.
		return Free_Library_Own_Works::may_add( $user_id ) || $this->upload_actor_has_group_collection_authority( $user_id );
	}

	/**
	 * Check whether the actor belongs to a group that currently has a collection.
	 *
	 * @param int $user_id WordPress principal ID.
	 * @return bool Whether group-collection membership is present.
	 */
	private function upload_actor_has_group_collection_authority( int $user_id ): bool {
		if ( $user_id < 1 || ! class_exists( 'Free_Library_Group_Adapter' ) ) {
			return false;
		}
		try {
			$group_ids = array();
			foreach ( Free_Library_Group_Adapter::user_group_ids( $user_id ) as $raw_group_id ) {
				$group_id = (int) $raw_group_id;
				if ( $group_id > 0 ) {
					$group_ids[ $group_id ] = $group_id;
				}
			}
			if ( empty( $group_ids ) ) {
				return false;
			}
			$group_ids = array_values( $group_ids );
			global $wpdb;
			if ( ! is_object( $wpdb ) ) {
				return false;
			}
			$table        = class_exists( 'Free_Library_Database' )
				? Free_Library_Database::instance()->get_table_name( 'collections' )
				: ( (string) ( $wpdb->prefix ?? 'wp_' ) . 'free_library_collections' );
			$placeholders = implode( ', ', array_fill( 0, count( $group_ids ), '%d' ) );
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- The collections table identifier is fixed by Free_Library_Database and the normalized group IDs use generated typed integer placeholders.
			$sql = $wpdb->prepare(
				"SELECT 1 FROM %i WHERE bp_group_id IN ({$placeholders}) LIMIT 1",
				$table,
				...$group_ids
			);
			// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
			if ( ! is_string( $sql ) || '' === $sql ) {
				return false;
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The SQL was prepared immediately above with typed integer group IDs.
			$found = $wpdb->get_var( $sql );
			if ( isset( $wpdb->last_error ) && '' !== (string) $wpdb->last_error ) {
				return false;
			}
			return null !== $found && false !== $found && (int) $found > 0;
		} catch ( Throwable $error ) {
			return false;
		}
	}

	/**
	 * Whether a request targets a new upload staging route.
	 *
	 * @param mixed $request Native REST request.
	 * @return bool Whether this is one of the staging endpoints.
	 */
	private function upload_request_is_staging_endpoint( $request ): bool {
		if ( ! is_object( $request ) ) {
			return false;
		}
		if ( method_exists( $request, 'get_route' ) ) {
			return 1 === preg_match( '#/uploads/(?:file|sent-files|gdrive-url|youtube-url)$#', (string) $request->get_route() );
		}
		return true;
	}

	/**
	 * Whether a request declares a positive LMS upload course.
	 *
	 * @param mixed $request Native REST request.
	 * @return bool Whether a positive lms_course_id value is supplied.
	 */
	private function upload_request_declares_lms_context( $request ): bool {
		if ( ! is_object( $request ) ) {
			return false;
		}
		if ( method_exists( $request, 'get_param' ) ) {
			$course = $request->get_param( 'lms_course_id' );
		} elseif ( method_exists( $request, 'get_params' ) ) {
			$course = ( $request->get_params()['lms_course_id'] ?? null );
		} else {
			$course = null;
		}
		return is_scalar( $course ) && (int) $course > 0;
	}

	/**
	 * Refuse an upload stage for an unauthorized principal.
	 *
	 * @return WP_Error Finite permission refusal.
	 */
	private function upload_staging_forbidden_error(): WP_Error {
		return new WP_Error( 'upload_staging_forbidden', 'You do not have permission to stage uploads.', array( 'status' => 403 ) );
	}

	/**
	 * Check whether the current WordPress user is an approved uploader with staging authority.
	 *
	 * @param WP_REST_Request|null $request Native REST permission request.
	 * @return bool Whether the current user may use this upload route.
	 */
	public function check_logged_in( $request = null ) {
		if ( ! is_user_logged_in() ) {
			return false;
		}
		$user_id = (int) get_current_user_id();
		if ( $this->upload_request_is_staging_endpoint( $request ) ) {
			return $this->upload_actor_has_staging_authority( $user_id, $this->upload_request_declares_lms_context( $request ) );
		}
		return $this->upload_actor_is_approved( $user_id );
	}








	/**
	 * Read-only native course preflight for an independently verified principal.
	 *
	 * @param array<string,mixed> $input Native upload fields.
	 * @param int                 $actor Verified delegated actor.
	 * @return array<string,mixed>|WP_Error
	 */
	public function preflight_delegated_upload( array $input, int $actor ): array|WP_Error {
		return Free_Library_Upload_LMS_Context::delegated_upload_context( $input, $actor, false );
	}

	/**
	 * Reprove native authority for an already-staged byte transfer.
	 *
	 * The original claim stays immutable; the gateway checks current ownership.
	 *
	 * @param array<string,mixed> $input Frozen upload fields.
	 * @param int                 $actor Verified delegated actor.
	 * @return array<string,mixed>|WP_Error
	 */
	public function revalidate_delegated_upload( array $input, int $actor ): array|WP_Error {
		return Free_Library_Upload_LMS_Context::delegated_upload_context( $input, $actor, true );
	}









	/**
	 * Persist extracted EPUB navigation as advisory staged-version state.
	 *
	 * @param mixed $metadata Raw extracted metadata value.
	 * @param mixed $version_id Staged version identifier.
	 * @return mixed Original metadata value with any available advisory result.
	 */
	private function persist_extracted_toc_advisory( $metadata, $version_id ) {
		if ( ! is_array( $metadata ) || ! is_array( $metadata['toc'] ?? null ) || empty( $metadata['toc']['entries'] ) ) {
			return $metadata;
		}
		if ( ! class_exists( 'Free_Library_Version_TOC_Service' ) ) {
			$metadata['toc']['persistence_status']  = 'unavailable';
			$metadata['toc']['persistence_warning'] = array(
				'code'    => 'toc_service_unavailable',
				'message' => 'The extracted TOC could not be saved.',
			);
			return $metadata;
		}
		try {
			$saved = ( new Free_Library_Version_TOC_Service() )->persist_extracted_draft(
				(int) $version_id,
				(string) ( $metadata['toc']['source_kind'] ?? '' ),
				$metadata['toc']['entries'],
				is_array( $metadata['toc']['warnings'] ?? null ) ? $metadata['toc']['warnings'] : array(),
				(int) get_current_user_id()
			);
			if ( is_wp_error( $saved ) ) {
				$metadata['toc']['persistence_status']  = 'unavailable';
				$metadata['toc']['persistence_warning'] = array(
					'code'    => $saved->get_error_code(),
					'message' => 'The extracted TOC could not be saved.',
				);
			} else {
				$metadata['toc']['persistence_status'] = (string) ( $saved['status'] ?? 'unavailable' );
				if ( isset( $saved['reason'] ) ) {
					$metadata['toc']['persistence_reason'] = sanitize_key( (string) $saved['reason'] );
				}
			}
		} catch ( Throwable $error ) {
			$metadata['toc']['persistence_status']  = 'unavailable';
			$metadata['toc']['persistence_warning'] = array(
				'code'    => 'toc_persistence_exception',
				'message' => 'The extracted TOC could not be saved.',
			);
		}
		return $metadata;
	}

	/**
	 * Map one selected canonical version row to the established REST envelope.
	 *
	 * @param array $version Canonical database row with the selected version fields.
	 * @return array Established canonical response envelope.
	 * @phpstan-param array<string, mixed> $version
	 * @phpstan-return array{
	 *     library_version_id: int,
	 *     library_version: array{
	 *         id: int,
	 *         item_id: int,
	 *         file_type: mixed,
	 *         original_filename: mixed,
	 *         version_role: mixed,
	 *         language_code: mixed,
	 *         timeline_group: mixed,
	 *         source_version_id: int,
	 *         readiness_status: mixed,
	 *         provider: mixed,
	 *         provider_ref: string,
	 *         playback_compatible: bool,
	 *         provider_managed: bool,
	 *         source_hash: mixed
	 *     }
	 * }
	 */
	private function canonical_version_payload_from_row( array $version ): array {
		$provider  = in_array( $version['source_type'] ?? null, array( 'local_file', 'media_library_id' ), true ) ? 'library' : ( $version['source_type'] ?? null );
		$canonical = array(
			'id'                  => (int) ( $version['id'] ?? 0 ),
			'item_id'             => (int) ( $version['item_id'] ?? 0 ),
			'file_type'           => $version['file_type'] ?? null,
			'original_filename'   => $version['original_filename'] ?? null,
			'version_role'        => $version['version_role'] ?? null,
			'language_code'       => $version['language_code'] ?? null,
			'timeline_group'      => $version['timeline_group'] ?? null,
			'source_version_id'   => (int) ( $version['source_version_id'] ?? 0 ),
			'readiness_status'    => $version['readiness_status'] ?? null,
			'provider'            => $provider,
			'provider_ref'        => (string) ( $version['source_value'] ?? '' ),
			'playback_compatible' => (bool) ( $version['playback_compatible'] ?? false ),
			'provider_managed'    => (bool) ( $version['provider_managed'] ?? false ),
			'source_hash'         => $version['source_hash'] ?? null,
		);
		return array(
			'library_version_id' => (int) ( $version['id'] ?? 0 ),
			'library_version'    => $canonical,
		);
	}

	/**
	 * Whether the open folder is the only place on this server for an upload: a
	 * library that visitors may read, on a host where PHP has no private folder.
	 */
	private static function only_open_folder(): bool {
		if ( 'public' !== get_option( 'free_library_catalogue_visibility', 'public' ) || 'public' !== get_option( 'free_library_access_visibility', 'public' ) ) {
			return false;
		}
		if ( ! class_exists( 'Free_Library_Local_Storage' ) ) {
			require_once __DIR__ . '/../services/class-free-library-local-storage.php';
		}
		return ! ( new Free_Library_Local_Storage( false ) )->protected_root_status()['ready'];
	}

	/**
	 * Admit one native upload file entry as a complete scalar record.
	 *
	 * Multipart fields submitted as arrays must be refused with a finite
	 * client error rather than reaching string-only path and MIME functions.
	 *
	 * @param mixed $value Raw request file entry.
	 * @return array{name:string,tmp_name:string,error:int}|null Admitted record or refusal.
	 */
	private static function admitted_upload_file( $value ) {
		if ( ! is_array( $value ) ) {
			return null;
		}
		$name     = $value['name'] ?? null;
		$tmp_name = $value['tmp_name'] ?? null;
		$error    = $value['error'] ?? UPLOAD_ERR_OK;
		if ( ! is_string( $name ) || '' === $name || ! is_string( $tmp_name ) || '' === $tmp_name
			|| UPLOAD_ERR_OK !== (int) $error ) {
			return null;
		}
		return array(
			'name'     => $name,
			'tmp_name' => $tmp_name,
			'error'    => (int) $error,
		);
	}

	/**
	 * Require the existing media schema migration before any upload operation.
	 *
	 * @return true|WP_Error Readiness proof or finite migration refusal.
	 */
	private function require_media_schema() {
		return free_library_localization_migration_ready()
			? true
			: new WP_Error( 'free_library_migration_required', __( 'The controlled Library 1.7 migration must be applied before uploading media.', 'free-library' ), array( 'status' => 503 ) );
	}
}

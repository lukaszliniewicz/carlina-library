<?php
/**
 * Reader endpoints and authorized delivery for file assets.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/services/class-free-library-open-handle.php';

/** Authorized reader metadata and file-delivery endpoints. */
class Free_Library_REST_Reader_Controller {
	/**
	 * The REST API namespace used by this controller.
	 *
	 * @var string
	 */
	protected $namespace;
	/**
	 * The REST route base for reader endpoints.
	 *
	 * @var string
	 */
	protected $rest_base = 'reader';

	/**
	 * Seconds an unencrypted Drive file's size is remembered between range requests.
	 */
	const DRIVE_SIZE_TTL = 300;

	/**
	 * Built on first use.
	 *
	 * @var Free_Library_Linked_File_Service|null
	 */
	private $linked_files = null;

	/**
	 * What was found for each linked version, by version id.
	 *
	 * @var array<int,array{state:string,size:int|null,key:string}>
	 */
	private $linked_states = array();

	/** Resolve the REST namespace for this controller. */
	public function __construct() {
		$this->namespace = Free_Library_REST_API::instance()->get_namespace();
	}

	/**
	 * Register the reader REST routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/versions/(?P<id>[\d]+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_reader_version' ),
					'permission_callback' => '__return_true',
					'args'                => array(
						'id'            => array(
							'description' => __( 'The file version to read.', 'free-library' ),
							'type'        => 'integer',
						),
						'lms_course_id' => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'view'          => array(
							'type' => 'string',
							'enum' => array( 'working_draft' ),
						),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/assets/(?P<id>[\d]+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'stream_reader_asset' ),
					'permission_callback' => '__return_true',
					'args'                => array(
						'id' => array(
							'description' => __( 'The file version to stream.', 'free-library' ),
							'type'        => 'integer',
						),
					),
				),
			)
		);
	}

	/**
	 * Return the authorized reader metadata for a version.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error Reader metadata or a REST error.
	 */
	public function get_reader_version( $request ) {
		$course = $request->get_param( 'lms_course_id' );
		$view   = $request->get_param( 'view' );
		if ( null !== $course || null !== $view ) {
			if ( ( ! is_int( $course ) && ( ! is_string( $course ) || ! preg_match( '/^[1-9][0-9]*$/D', $course ) ) ) || false === filter_var( $course, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) ) || 'working_draft' !== $view ) {
				return new WP_Error( 'reader_preview_context_invalid', __( 'The working reader context is invalid.', 'free-library' ), array( 'status' => 400 ) );
			}
			if ( get_current_user_id() < 1 ) {
				return new WP_Error( 'navigation_authentication_required', __( 'The working reader requires authentication.', 'free-library' ), array( 'status' => 401 ) );
			}
			if ( ! class_exists( 'Free_Library_LMS_Reader_Preview_Service' ) ) {
				return new WP_Error( 'reader_preview_unavailable', __( 'The working reader is unavailable.', 'free-library' ), array( 'status' => 503 ) );
			}
			$payload = ( new Free_Library_LMS_Reader_Preview_Service() )->get_payload( (int) $request['id'], (int) $course );
			if ( is_wp_error( $payload ) ) {
				return $payload;
			}
			$response = new WP_REST_Response( $payload, 200 );
			$response->header( 'Cache-Control', 'private, no-store, max-age=0' );
			$response->header( 'Pragma', 'no-cache' );
			return $response;
		}
		$record = $this->get_version_record( (int) $request['id'] );
		if ( is_wp_error( $record ) ) {
			return $record;
		}

		$share_token = $this->get_share_token( $request );
		$permission  = $this->check_reader_access( $record['item'], $share_token );
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}

		$exact_permission = $this->enforce_exact_lms_version( $record );
		if ( is_wp_error( $exact_permission ) ) {
			return $exact_permission;
		}

		$format = $this->get_reader_format( $record['version'] );
		if ( empty( $format ) ) {
			return new WP_Error( 'unsupported_reader_format', __( 'This file type is not supported by the in-app reader.', 'free-library' ), array( 'status' => 415 ) );
		}

		// The reader shows this sentence. A file it cannot load would only fail with a general one.
		if ( 'source_object' === $record['version']->source_type ) {
			$linked = $this->linked_state( $record['version'] );
			if ( 'ok' !== $linked['state'] ) {
				return Free_Library_Linked_File_Service::refusal( $linked['state'], $linked['retry_after'] );
			}
		}

		$capability = class_exists( 'Free_Library_Media_Capability' )
			? Free_Library_Media_Capability::issue( $record['item'], 'reader', 'version', (int) $record['version']->id, 0, null, $share_token )
			: '';
		if ( '' === $capability ) {
			return new WP_Error( 'reader_capability_failed', __( 'The protected reader URL could not be created.', 'free-library' ), array( 'status' => 500 ) );
		}
		$asset_url = add_query_arg(
			'media_cap',
			$capability,
			rest_url( $this->namespace . '/' . $this->rest_base . '/assets/' . (int) $record['version']->id )
		);

		// Native course readers preserve their cookie principal on direct asset
		// fetches. OAuth media capabilities reprove their explicit actor without
		// cookies; a browser nonce would reject that request before verification.
		$projection = Free_Library_LMS_Projection_Classifier::classify( $record['item'] );
		if ( in_array( $projection['kind'], array( 'owned', 'ambiguous' ), true ) && is_user_logged_in()
			&& ( ! class_exists( 'Free_Library_OAuth_Context' ) || null === Free_Library_OAuth_Context::current() ) ) {
			$asset_url = add_query_arg( '_wpnonce', wp_create_nonce( 'wp_rest' ), $asset_url );
		}

		$read_service = new Free_Library_Item_Read_Service();
		$item_data    = $read_service->get_item_media_context( (int) $record['item']->id, $share_token );
		if ( is_wp_error( $item_data ) ) {
			return $item_data;
		}
		$available_versions = $this->get_available_reader_versions( $record['version'], $record['item'], $item_data );
		// The reader receives only a current published snapshot. The service
		// distinguishes failed reads from absent/stale navigation. The reader
		// retains its runtime navigation fallback; authorization above owns access.
		$toc = class_exists( 'Free_Library_Version_TOC_Service' )
			? ( new Free_Library_Version_TOC_Service() )->read_published_entries( (int) $record['version']->id, $record['version'] )
			: null;
		if ( is_wp_error( $toc ) ) {
			$toc = null;
		}

		$response = new WP_REST_Response(
			array(
				'asset_url'          => $asset_url,
				'format'             => $format,
				'item'               => array(
					'id'           => (int) $item_data['id'],
					'title'        => $item_data['title'],
					'slug'         => $item_data['slug'],
					'visibility'   => isset( $item_data['visibility'] ) ? (string) $item_data['visibility'] : '',
					'can_share'    => ! empty( $item_data['can_share'] ),
					'can_edit'     => ! empty( $item_data['can_edit'] ),
					'permalink'    => $item_data['permalink'],
					'authors_full' => isset( $item_data['authors_full'] ) ? $item_data['authors_full'] : array(),
					'date_display' => isset( $item_data['date_display'] ) ? $item_data['date_display'] : '',
					'publisher'    => isset( $item_data['publisher'] ) ? $item_data['publisher'] : '',
					'identifier_1' => isset( $item_data['identifier_1'] ) ? $item_data['identifier_1'] : '',
					'identifier_2' => isset( $item_data['identifier_2'] ) ? $item_data['identifier_2'] : '',
				),
				'version'            => $this->format_version( $record['version'] ),
				'available_versions' => $available_versions,
				'toc'                => $toc,
			),
			200
		);
		$response->header( 'Cache-Control', 'private, no-store, max-age=0' );
		$response->header( 'Pragma', 'no-cache' );

		return $response;
	}

	/**
	 * Stream the authorized reader asset or return a refusal.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_Error Error returned when streaming cannot continue.
	 */
	public function stream_reader_asset( $request ) {
		$record = $this->get_version_record( (int) $request['id'] );
		if ( is_wp_error( $record ) ) {
			return $record;
		}

		$media_capability     = trim( (string) $request->get_param( 'media_cap' ) );
		$capability_authority = class_exists( 'Free_Library_Media_Capability' )
			? Free_Library_Media_Capability::verify_authority( $media_capability, $record['item'], 'reader', 'version', (int) $record['version']->id ) : null;
		$has_capability       = null !== $capability_authority;
		if ( ! $has_capability && class_exists( 'Free_Library_Media_Capability' ) && Free_Library_Media_Capability::requires_delegation( $media_capability ) ) {
			return new WP_Error( 'reader_item_not_found', __( 'Item not found.', 'free-library' ), array( 'status' => 404 ) );
		}
		$delegated_actor                = ! empty( $capability_authority['oauth'] ) ? $capability_authority['actor_id'] : null;
		$projection                     = Free_Library_LMS_Projection_Classifier::classify( $record['item'] );
		$requires_current_lms_authority = in_array( $projection['kind'], array( 'owned', 'ambiguous' ), true );
		if ( ! $has_capability || $requires_current_lms_authority ) {
			$share_token = $this->get_share_token( $request );
			$permission  = $this->check_reader_access( $record['item'], $share_token, $delegated_actor );
			if ( is_wp_error( $permission ) ) {
				if ( $requires_current_lms_authority && ! free_library_is_editor_or_admin() ) {
					return new WP_Error( 'reader_item_not_found', __( 'Item not found.', 'free-library' ), array( 'status' => 404 ) );
				}
				return $permission;
			}
		}

		$exact_permission = $this->enforce_exact_lms_version( $record, $delegated_actor );
		if ( is_wp_error( $exact_permission ) ) {
			return $exact_permission;
		}

		$version = $record['version'];
		$format  = $this->get_reader_format( $version );
		if ( empty( $format ) ) {
			return new WP_Error( 'unsupported_reader_format', __( 'This file type is not supported by the in-app reader.', 'free-library' ), array( 'status' => 415 ) );
		}

		$content_type = $this->get_content_type( $format );
		$filename     = $this->get_download_filename( $version, $record['item'], $format );
		// Recognised for reading apps only once the file has gone out.
		if ( class_exists( 'Free_Library_Document_Fingerprints' ) ) {
			Free_Library_Document_Fingerprints::after_delivery( (int) $version->id );
		}

		if ( 'local_file' === $version->source_type ) {
			$path = $this->get_local_file_path( $version->source_value );
			if ( is_wp_error( $path ) ) {
				return $path;
			}

			if ( 1 === (int) $version->is_encrypted ) {
				return $this->stream_decrypted_file( $path, $content_type, $filename );
			}

			return $this->stream_local_file( $path, $content_type, $filename );
		}

		if ( 'media_library_id' === $version->source_type ) {
			$path = get_attached_file( (int) $version->source_value );
			if ( empty( $path ) || ! file_exists( $path ) || ! is_file( $path ) ) {
				return new WP_Error( 'file_not_found', __( 'File not found.', 'free-library' ), array( 'status' => 404 ) );
			}

			if ( 1 === (int) $version->is_encrypted ) {
				return $this->stream_decrypted_file( $path, $content_type, $filename );
			}

			return $this->stream_local_file( $path, $content_type, $filename );
		}

		if ( 'google_drive' === $version->source_type ) {
			return $this->stream_google_drive_file( $version, $content_type, $filename );
		}

		if ( 'source_object' === $version->source_type ) {
			$opened = $this->linked_files()->open( $version );
			if ( 'ok' !== $opened['state'] ) {
				return Free_Library_Linked_File_Service::refusal( $opened['state'], $opened['retry_after'] );
			}
			return $this->stream_open_file( $opened['file'], $content_type, $filename );
		}

		return new WP_Error( 'unsupported_reader_source', __( 'This file source cannot be opened in the in-app reader yet.', 'free-library' ), array( 'status' => 415 ) );
	}

	/**
	 * Capabilities do not widen the published membership of owned LMS versions.
	 *
	 * @param array{version:object,item:object} $record Previously loaded reader rows.
	 * @param int|null                          $principal_id Verified delegated actor, current actor otherwise.
	 * @return true|WP_Error
	 */
	private function enforce_exact_lms_version( $record, $principal_id = null ) {
		$projection = Free_Library_LMS_Projection_Classifier::classify( $record['item'] );
		if ( ! in_array( $projection['kind'], array( 'owned', 'ambiguous' ), true ) ) {
			return true;
		}
		if ( ! class_exists( 'Free_Library_Version_Navigation_Service' ) ) {
			return new WP_Error( 'navigation_authority_unavailable', __( 'The reader authority is unavailable.', 'free-library' ), array( 'status' => 503 ) );
		}
		$authorized = ( new Free_Library_Version_Navigation_Service() )->authorize_version( (int) $record['version']->id, 0, $principal_id );
		if ( is_wp_error( $authorized ) ) {
			return $authorized;
		}
		$identity = new Free_Library_Version_TOC_Service();
		if ( (int) $record['item']->id !== (int) $authorized->item_id || ! hash_equals( $identity->source_fingerprint( $record['version'] ), $identity->source_fingerprint( $authorized ) ) ) {
			return new WP_Error( 'navigation_source_changed', __( 'The reader source changed.', 'free-library' ), array( 'status' => 409 ) );
		}
		return true;
	}

	/**
	 * Load a ready version and its owning item.
	 *
	 * @param int $version_id Database version ID.
	 * @return array{version:stdClass,item:stdClass}|WP_Error Version and item rows or an error.
	 */
	private function get_version_record( $version_id ) {
		if ( $version_id <= 0 ) {
			return new WP_Error( 'bad_request', __( 'Invalid file version.', 'free-library' ), array( 'status' => 400 ) );
		}

		global $wpdb;
		$db             = Free_Library_Database::instance();
		$versions_table = $db->get_table_name( 'item_versions' );
		$items_table    = $db->get_table_name( 'items' );

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table identifier is fixed by Free_Library_Database and the version ID is prepared.
		$version = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$versions_table} WHERE id = %d", $version_id ) );
		if ( ! empty( $wpdb->last_error ) ) {
			return new WP_Error( 'db_error', __( 'The reader version could not be loaded.', 'free-library' ), array( 'status' => 500 ) );
		}
		if ( ! $version || (int) $version->item_id <= 0 || 'ready' !== (string) $version->readiness_status ) {
			return new WP_Error( 'reader_version_not_found', __( 'File version not found.', 'free-library' ), array( 'status' => 404 ) );
		}

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table identifier is fixed by Free_Library_Database and the item ID is prepared.
		$item = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$items_table} WHERE id = %d", (int) $version->item_id ) );
		if ( ! empty( $wpdb->last_error ) ) {
			return new WP_Error( 'db_error', __( 'The reader item could not be loaded.', 'free-library' ), array( 'status' => 500 ) );
		}
		if ( ! $item ) {
			return new WP_Error( 'reader_item_not_found', __( 'Item not found.', 'free-library' ), array( 'status' => 404 ) );
		}

		return array(
			'version' => $version,
			'item'    => $item,
		);
	}

	/**
	 * Check whether the current principal may read an item.
	 *
	 * @param object   $item         Item row.
	 * @param string   $share_token  Share token supplied with the request.
	 * @param int|null $principal_id Verified delegated actor, current actor otherwise.
	 * @return true|WP_Error True when access is allowed, or a REST error.
	 */
	private function check_reader_access( $item, $share_token, $principal_id = null ) {
		if ( 'publish' !== (string) $item->status && ! Free_Library_Policy_Service::allows_publication_state( $item, $principal_id ? (int) $principal_id : (int) get_current_user_id() ) ) {
			return new WP_Error( 'reader_item_not_found', __( 'Item not found.', 'free-library' ), array( 'status' => 404 ) );
		}
		$content_read_decision = Free_Library_Policy_Service::decide_item_content_read( $item, $share_token, $principal_id );
		if ( empty( $content_read_decision['allowed'] ) ) {
			return new WP_Error( 'rest_forbidden', __( 'You do not have permission to read this file.', 'free-library' ), array( 'status' => 403 ) );
		}

		return true;
	}

	/**
	 * Read the share token from a REST request.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return string Share token, or an empty string when absent.
	 */
	private function get_share_token( $request ) {
		return free_library_get_request_share_token( $request );
	}

	/**
	 * Determine the supported reader format for a version.
	 *
	 * @param object $version Version row.
	 * @return string Supported format, or an empty string when unsupported.
	 */
	private function get_reader_format( $version ) {
		return free_library_reader_format_for_version( $version );
	}

	/**
	 * Return the response content type for a reader format.
	 *
	 * @param string $format Reader format.
	 * @return string Response content type.
	 */
	private function get_content_type( $format ) {
		return 'epub' === $format ? 'application/epub+zip' : 'application/pdf';
	}

	/**
	 * Build the response filename for a reader version.
	 *
	 * @param object $version Version row.
	 * @param object $item    Item row.
	 * @param string $format  Reader format.
	 * @return string Sanitized download filename.
	 */
	private function get_download_filename( $version, $item, $format ) {
		$filename = ! empty( $version->original_filename ) ? $version->original_filename : $item->title . '.' . $format;
		$filename = preg_replace( '/\.enc$/i', '', $filename );
		$filename = sanitize_file_name( $filename );

		if ( empty( $filename ) ) {
			$filename = 'document.' . $format;
		}

		return $filename;
	}

	/**
	 * Project a version row into the reader response shape.
	 *
	 * @param object $version  Version row.
	 * @param bool   $delivery Whether to add the file identity and size the reader loads by.
	 * @return array<string,mixed> Reader version fields.
	 */
	private function format_version( $version, $delivery = true ) {
		$formatted           = array(
			'id'                => (int) $version->id,
			'item_id'           => (int) $version->item_id,
			'file_type'         => $version->file_type,
			'source_type'       => $version->source_type,
			'is_encrypted'      => (bool) $version->is_encrypted,
			'original_filename' => $version->original_filename,
			'language_code'     => $version->language_code,
			'variant_label'     => $version->variant_label,
			'version_role'      => $version->version_role,
			'is_primary'        => (bool) $version->is_primary,
			'readiness_status'  => (string) $version->readiness_status,
		);
		$formatted['format'] = $this->get_reader_format( $version );
		if ( $delivery ) {
			$formatted['content_key'] = $this->reader_content_key( $version );
			$formatted['file_size']   = $this->reader_file_size( $version );
		}

		return $formatted;
	}

	/**
	 * Name the version's bytes for the browser's book cache. The key does not
	 * change with the media capability. It is keyed with a site secret, so a
	 * reader cannot confirm a guessed storage locator against it. A local or
	 * media-library file overwritten in place gets a new key from its
	 * modification time.
	 *
	 * @param object $version Version row.
	 * @return string The first 32 hex characters of an HMAC-SHA-256 digest.
	 */
	private function reader_content_key( $version ) {
		$parts    = array(
			(string) (int) $version->id,
			(string) ( $version->source_type ?? '' ),
			(string) ( $version->source_value ?? '' ),
			(string) ( $version->source_hash ?? '' ),
			1 === (int) ( $version->is_encrypted ?? 0 ) ? '1' : '0',
		);
		$metadata = isset( $version->source_metadata ) && is_string( $version->source_metadata )
			? json_decode( $version->source_metadata, true )
			: null;
		if ( is_array( $metadata ) ) {
			$content_hash = $metadata['content_sha256'] ?? ( $metadata['mcp_private_import']['content_sha256'] ?? null );
			if ( is_string( $content_hash ) && preg_match( '/^[a-f0-9]{64}$/D', $content_hash ) ) {
				$parts[] = $content_hash;
			}
		}
		if ( 'source_object' === ( $version->source_type ?? '' ) ) {
			$parts[] = 'linked:' . $this->linked_state( $version )['key'];
		}
		$path     = $this->reader_source_path( $version );
		$modified = null === $path ? false : filemtime( $path );
		if ( false !== $modified ) {
			$parts[] = 'mtime:' . $modified;
		}

		return substr( hash_hmac( 'sha256', implode( "\n", $parts ), wp_salt( 'auth' ) ), 0, 32 );
	}

	/**
	 * Resolve the file a local or media-library version is read from.
	 *
	 * @param object $version Version row.
	 * @return string|null Existing file path, or null for other sources.
	 */
	private function reader_source_path( $version ) {
		$path = null;
		if ( 'local_file' === $version->source_type ) {
			$path = $this->get_local_file_path( (string) $version->source_value );
		} elseif ( 'media_library_id' === $version->source_type ) {
			$path = get_attached_file( (int) $version->source_value );
		}

		return is_string( $path ) && '' !== $path && is_file( $path ) ? $path : null;
	}

	/**
	 * Report the byte size the reader will receive, when it is known without a
	 * provider call: an unencrypted local file, media-library attachment or linked
	 * file.
	 * Drive uploads record no size, and encrypted files are sent decrypted.
	 *
	 * @param object $version Version row.
	 * @return int|null Byte size, or null when it is not cheaply known.
	 */
	private function reader_file_size( $version ) {
		if ( 1 === (int) ( $version->is_encrypted ?? 0 ) ) {
			return null;
		}
		if ( 'source_object' === ( $version->source_type ?? '' ) ) {
			return $this->linked_state( $version )['size'];
		}
		$path = $this->reader_source_path( $version );
		if ( null === $path ) {
			return null;
		}
		$size = filesize( $path );

		return false === $size ? null : (int) $size;
	}

	/**
	 * The service for files that stay in their source.
	 *
	 * @return Free_Library_Linked_File_Service
	 */
	private function linked_files() {
		if ( null === $this->linked_files ) {
			$this->linked_files = new Free_Library_Linked_File_Service();
		}
		return $this->linked_files;
	}

	/**
	 * Look at a linked file once for the response being built.
	 *
	 * @param object $version Version row.
	 * @return array{state:string,size:int|null,key:string,retry_after:int}
	 */
	private function linked_state( $version ) {
		$id = (int) $version->id;
		if ( ! isset( $this->linked_states[ $id ] ) ) {
			$this->linked_states[ $id ] = $this->linked_files()->inspect( $version );
		}
		return $this->linked_states[ $id ];
	}

	/**
	 * Return compatible reader versions for the selected version.
	 *
	 * @param object              $selected_version Selected version row.
	 * @param object              $item             Item row.
	 * @param array<string,mixed> $item_data        Item data from the read service.
	 * @return list<array<string,mixed>> Compatible reader version fields.
	 */
	private function get_available_reader_versions( $selected_version, $item, $item_data ) {
		$raw_versions = array();
		if ( isset( $item_data['versions'] ) && is_array( $item_data['versions'] ) ) {
			$raw_versions = $item_data['versions'];
		} else {
			foreach ( array( 'assets', 'translations' ) as $bucket ) {
				if ( isset( $item_data[ $bucket ] ) && is_array( $item_data[ $bucket ] ) ) {
					$raw_versions = array_merge( $raw_versions, $item_data[ $bucket ] );
				}
			}
		}

		$selected          = $this->format_version( $selected_version, false );
		$raw_versions[]    = $selected;
		$selected_role     = $this->normalize_reader_role( $selected['version_role'] );
		$item_language     = $this->normalize_reader_language(
			isset( $item_data['language_code'] ) ? $item_data['language_code'] : ( isset( $item->language_code ) ? $item->language_code : '' ),
			'und'
		);
		$selected_language = $this->normalize_reader_language( $selected['language_code'], $item_language );
		$supported_sources = array( 'local_file', 'media_library_id', 'google_drive', 'source_object' );
		$choices           = array();
		$admitted          = array();
		$projection        = Free_Library_LMS_Projection_Classifier::classify( $item );
		$owned             = 'owned' === $projection['kind'];

		foreach ( $raw_versions as $raw_version ) {
			$candidate = is_object( $raw_version ) ? clone $raw_version : (object) $raw_version;
			if ( isset( $candidate->item_id ) && (int) $selected_version->item_id !== (int) $candidate->item_id ) {
				continue;
			}
			$candidate->item_id           = (int) $selected_version->item_id;
			$candidate->file_type         = isset( $candidate->file_type ) ? $candidate->file_type : '';
			$candidate->source_type       = isset( $candidate->source_type ) ? $candidate->source_type : '';
			$candidate->original_filename = isset( $candidate->original_filename ) ? $candidate->original_filename : '';
			$candidate->version_role      = isset( $candidate->version_role ) ? $candidate->version_role : 'main';
			$candidate->language_code     = isset( $candidate->language_code ) ? $candidate->language_code : '';
			$candidate->is_primary        = ! empty( $candidate->is_primary );

			if ( ! isset( $candidate->readiness_status ) || 'ready' !== (string) $candidate->readiness_status ) {
				continue;
			}
			if ( empty( $candidate->id ) || ! in_array( (string) ( $candidate->source_type ?? '' ), $supported_sources, true ) ) {
				continue;
			}
			if ( $selected_role !== $this->normalize_reader_role( $candidate->version_role ) ) {
				continue;
			}
			if ( $selected_language !== $this->normalize_reader_language( $candidate->language_code, $item_language ) ) {
				continue;
			}

			$format = $this->get_reader_format( $candidate );
			if ( '' === $format ) {
				continue;
			}

			if ( $owned && ( ! class_exists( 'Free_Library_Version_Navigation_Service' ) || is_wp_error( ( new Free_Library_Version_Navigation_Service() )->authorize_version( (int) $candidate->id, 0 ) ) ) ) {
				continue;
			}

			$admitted[ (int) $candidate->id ] = array(
				'choice'        => array(
					'id'                => (int) $candidate->id,
					'item_id'           => (int) $candidate->item_id,
					'file_type'         => isset( $candidate->file_type ) ? $candidate->file_type : '',
					'source_type'       => (string) $candidate->source_type,
					'original_filename' => isset( $candidate->original_filename ) ? $candidate->original_filename : '',
					'language_code'     => (string) $candidate->language_code,
					'variant_label'     => isset( $candidate->variant_label ) ? $candidate->variant_label : '',
					'version_role'      => $this->normalize_reader_role( $candidate->version_role ),
					'is_primary'        => (bool) $candidate->is_primary,
					'format'            => $format,
				),
				'superseded_by' => (int) ( $candidate->superseded_by ?? 0 ),
				'selected'      => (int) $candidate->id === (int) $selected_version->id,
			);
		}

		// The master list keeps replacement-superseded rows (they carry
		// superseded_by); the chooser follows the successor buckets. A
		// predecessor goes only when its successor is itself offered: a
		// withdrawn successor leaves the old file as the readable choice. The
		// explicitly selected version stays, so exact links keep working.
		foreach ( $admitted as $candidate_id => $row ) {
			if ( ! $row['selected'] && $row['superseded_by'] > 0 && isset( $admitted[ $row['superseded_by'] ] ) ) {
				continue;
			}
			$choices[ $candidate_id ] = $row['choice'];
		}

		usort(
			$choices,
			static function ( $left, $right ) {
				$primary_order = (int) ! empty( $right['is_primary'] ) <=> (int) ! empty( $left['is_primary'] );
				return 0 !== $primary_order ? $primary_order : (int) $left['id'] <=> (int) $right['id'];
			}
		);

		return $choices;
	}

	/**
	 * Normalize a reader version role while preserving its fallback behavior.
	 *
	 * @param mixed $role Stored role value.
	 * @return string Normalized role.
	 */
	private function normalize_reader_role( $role ) {
		$normalized = sanitize_key( (string) $role );
		return '' !== $normalized ? $normalized : 'main';
	}

	/**
	 * Normalize a language value using the supplied fallback.
	 *
	 * @param mixed  $language Stored or supplied language value.
	 * @param string $fallback Fallback language value.
	 * @return string Normalized language value.
	 */
	private function normalize_reader_language( $language, $fallback ) {
		if ( ! is_scalar( $language ) || '' === trim( (string) $language ) ) {
			return $fallback;
		}
		$normalized = function_exists( 'free_library_normalize_language_code' )
			? free_library_normalize_language_code( $language, $fallback )
			: sanitize_key( str_replace( '_', '-', strtolower( trim( (string) $language ) ) ) );

		return '' !== $normalized ? $normalized : $fallback;
	}

	/**
	 * Resolve existing reader bytes without initializing either storage root.
	 *
	 * @param string $relative_path Existing stored local reference.
	 * @return string|WP_Error Canonical readable path or the existing refusal.
	 */
	private function get_local_file_path( $relative_path ) {
		if ( Free_Library_Local_Storage::is_protected_reference( $relative_path ) ) {
			$path = ( new Free_Library_Local_Storage( false ) )->get_path( $relative_path );
			return $path ? $path : new WP_Error( 'file_not_found', __( 'File not found.', 'free-library' ), array( 'status' => 404 ) );
		}

		if ( empty( $relative_path ) || strpos( $relative_path, '..' ) !== false ) {
			return new WP_Error( 'invalid_file_path', __( 'Invalid file path.', 'free-library' ), array( 'status' => 400 ) );
		}

		$upload_dir    = wp_upload_dir( null, false );
		$base_dir      = trailingslashit( wp_normalize_path( $upload_dir['basedir'] ) );
		$relative_path = ltrim( wp_normalize_path( $relative_path ), '/' );
		$path          = wp_normalize_path( $base_dir . $relative_path );
		$real_path     = realpath( $path );
		$real_base     = realpath( $base_dir );

		if ( ! $real_path || ! $real_base || strpos( wp_normalize_path( $real_path ), trailingslashit( wp_normalize_path( $real_base ) ) ) !== 0 ) {
			return new WP_Error( 'file_not_found', __( 'File not found.', 'free-library' ), array( 'status' => 404 ) );
		}

		if ( ! is_file( $real_path ) || ! is_readable( $real_path ) ) {
			return new WP_Error( 'file_not_readable', __( 'File is not readable.', 'free-library' ), array( 'status' => 404 ) );
		}

		return $real_path;
	}

	/**
	 * Decrypt a protected local file and stream its contents.
	 *
	 * @param string $path         Local file path.
	 * @param string $content_type Response content type.
	 * @param string $filename     Response filename.
	 * @return WP_Error Error returned when the file cannot be streamed.
	 */
	private function stream_decrypted_file( $path, $content_type, $filename ) {
		$maximum = max( 1, (int) apply_filters( 'free_library_max_buffered_reader_bytes', 128 * MB_IN_BYTES ) );
		$handle  = @fopen( $path, 'rb' );
		if ( ! $handle ) {
			return new WP_Error( 'file_not_readable', __( 'File is not readable.', 'free-library' ), array( 'status' => 500 ) );
		}

		$stat = fstat( $handle );
		$size = is_array( $stat ) ? (int) $stat['size'] : false;
		if ( false === $size || $size < 0 || $size > $maximum || ! $this->reader_buffer_memory_available( $size ) ) {
			fclose( $handle );
			return $this->reader_buffer_limit_error( $maximum, false );
		}

		// Bound the allocation by the checked object size, then reject a size
		// change observed on the same open file before decryption.
		$encrypted_content = stream_get_contents( $handle, $size );
		$after_stat        = fstat( $handle );
		fclose( $handle );
		$after_size = is_array( $after_stat ) ? (int) $after_stat['size'] : false;
		if ( false === $encrypted_content || strlen( $encrypted_content ) !== $size || $after_size !== $size ) {
			return new WP_Error( 'file_not_readable', __( 'File is not readable.', 'free-library' ), array( 'status' => 500 ) );
		}
		if ( ! $this->reader_buffer_memory_available( $size, true ) ) {
			return $this->reader_buffer_limit_error( $maximum, false );
		}

		// FLG1 authenticates the complete object before the first byte is sent;
		// legacy CBC remains a compatibility read without a tag. Never decrypt a range.
		/**
		 * Keep delivery admission separate from the optional helper declaration.
		 *
		 * @var mixed $content
		 */
		$content = free_library_decrypt( $encrypted_content );
		unset( $encrypted_content );
		if ( is_wp_error( $content ) ) {
			return $content;
		}
		if ( ! is_string( $content ) ) {
			return new WP_Error( 'file_not_readable', __( 'File is not readable.', 'free-library' ), array( 'status' => 500 ) );
		}
		if ( strlen( $content ) > $maximum ) {
			return $this->reader_buffer_limit_error( $maximum, false );
		}

		$this->stream_inline_content( $content, $content_type, $filename );
	}

	/**
	 * Stream a Google Drive version using the authorized provider.
	 *
	 * @param object $version      Version row.
	 * @param string $content_type Response content type.
	 * @param string $filename     Response filename.
	 * @return WP_Error Error returned when the file cannot be streamed.
	 */
	private function stream_google_drive_file( $version, $content_type, $filename ) {
		@set_time_limit( 0 );

		$gdrive_api = Free_Library_Google_Drive_API::instance();
		if ( ! $gdrive_api->is_authorized() ) {
			return new WP_Error( 'gdrive_not_configured', __( 'Google Drive API is not configured.', 'free-library' ), array( 'status' => 500 ) );
		}

		if ( 1 === (int) $version->is_encrypted ) {
			$maximum = max( 1, (int) apply_filters( 'free_library_max_buffered_reader_bytes', 128 * MB_IN_BYTES ) );
			$details = $gdrive_api->get_file_details( $version->source_value, 'size' );
			if ( is_wp_error( $details ) ) {
				return $details;
			}
			$size = is_object( $details ) && method_exists( $details, 'getSize' ) ? (int) $details->getSize() : 0;
			if ( $size < 1 ) {
				return new WP_Error( 'gdrive_size_unavailable', __( 'Google Drive did not return a file size.', 'free-library' ), array( 'status' => 502 ) );
			}
			if ( $size > $maximum || ! $this->reader_buffer_memory_available( $size ) ) {
				return $this->reader_buffer_limit_error( $maximum, true );
			}

			$content = $this->read_drive_encrypted_content( $gdrive_api, $version->source_value, $size, $maximum );
			if ( is_wp_error( $content ) ) {
				return $content;
			}

			/**
			 * Keep delivery admission separate from the optional helper declaration.
			 *
			 * @var mixed $content
			 */
			$content = free_library_decrypt( $content );
			if ( is_wp_error( $content ) ) {
				return $content;
			}
			if ( ! is_string( $content ) ) {
				return new WP_Error( 'gdrive_download_failed', __( 'File is not readable.', 'free-library' ), array( 'status' => 502 ) );
			}
			if ( strlen( $content ) > $maximum ) {
				return $this->reader_buffer_limit_error( $maximum, true );
			}

			$this->stream_inline_content( $content, $content_type, $filename );
		}

		$size = $this->reader_drive_file_size( $gdrive_api, $version->source_value );
		if ( is_wp_error( $size ) ) {
			return $size;
		}

		$range_header = isset( $_SERVER['HTTP_RANGE'] ) && is_string( $_SERVER['HTTP_RANGE'] )
			? sanitize_text_field( wp_unslash( $_SERVER['HTTP_RANGE'] ) )
			: '';
		$range        = $this->parse_reader_range( $range_header, $size );
		if ( 416 === $range['status'] ) {
			$this->send_reader_range_error( $content_type, $filename, $size );
		}

		$length   = $range['end'] - $range['start'] + 1;
		$download = $gdrive_api->open_file_stream(
			$version->source_value,
			206 === $range['status'] ? $range['start'] : null,
			206 === $range['status'] ? $range['end'] : null
		);
		$valid    = $this->validate_drive_stream_response( $download, $range, $size );
		if ( is_wp_error( $valid ) ) {
			// A replaced Drive file may no longer match the remembered size.
			delete_transient( $this->reader_drive_size_key( $version->source_value ) );
			$this->close_drive_stream( $download );
			return $valid;
		}

		if ( ! $this->prepare_binary_response_headers( $content_type, $filename ) ) {
			$this->close_drive_stream( $download );
			exit;
		}
		status_header( $range['status'] );
		header( 'Accept-Ranges: bytes' );
		header( 'Content-Length: ' . $length );
		if ( 206 === $range['status'] ) {
			header( 'Content-Range: bytes ' . $range['start'] . '-' . $range['end'] . '/' . $size );
		}

		$body           = $download['stream'];
		$remaining      = $length;
		$client_aborted = false;
		try {
			while ( $remaining > 0 && ! $this->reader_stream_eof( $body ) ) {
				if ( connection_aborted() ) {
					$client_aborted = true;
					break;
				}
				@set_time_limit( 60 );
				$read_length = min( 1024 * 1024, $remaining );
				$chunk       = $body->read( $read_length );
				if ( ! is_string( $chunk ) || '' === $chunk ) {
					break;
				}
				if ( strlen( $chunk ) > $read_length ) {
					break;
				}
				$remaining -= strlen( $chunk );
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- These authenticated reader bytes must remain byte-exact; the response is private, no-store, and nosniff.
				echo $chunk;
				flush();
			}
			if ( $remaining > 0 && ! $client_aborted ) {
				error_log( 'Free Library: Google Drive reader stream ended before the advertised content length.' );
			}
		} catch ( Throwable $error ) {
			unset( $error );
			error_log( 'Free Library: Google Drive reader stream ended unexpectedly.' );
		}
		$this->close_drive_stream( $download );
		exit;
	}

	/**
	 * Read an unencrypted Drive file's size, remembered for five minutes so a
	 * reader loading by range does not cost one extra provider call per range.
	 *
	 * @param Free_Library_Google_Drive_API $gdrive_api Authorized Drive API instance.
	 * @param mixed                         $file_id    Stored provider file ID.
	 * @return int|WP_Error Positive byte size or the provider refusal.
	 */
	private function reader_drive_file_size( $gdrive_api, $file_id ) {
		$key    = $this->reader_drive_size_key( $file_id );
		$cached = get_transient( $key );
		// The options table returns the stored integer as a decimal string.
		if ( ( is_int( $cached ) && $cached > 0 ) || ( is_string( $cached ) && preg_match( '/^[1-9][0-9]{0,17}$/D', $cached ) ) ) {
			return (int) $cached;
		}

		$details = $gdrive_api->get_file_details( $file_id, 'size' );
		if ( is_wp_error( $details ) ) {
			return $details;
		}
		$size = is_object( $details ) && method_exists( $details, 'getSize' ) ? (int) $details->getSize() : 0;
		if ( $size < 1 ) {
			return new WP_Error( 'gdrive_size_unavailable', __( 'Google Drive did not return a file size.', 'free-library' ), array( 'status' => 502 ) );
		}
		set_transient( $key, $size, self::DRIVE_SIZE_TTL );

		return $size;
	}

	/**
	 * Name the remembered Drive size by a digest, never the provider ID.
	 *
	 * @param mixed $file_id Stored provider file ID.
	 * @return string Transient name.
	 */
	private function reader_drive_size_key( $file_id ) {
		return 'free_library_drive_size_' . substr( hash( 'sha256', (string) $file_id ), 0, 32 );
	}

	/**
	 * Stream a local file or return a refusal.
	 *
	 * @param string $path         Local file path.
	 * @param string $content_type Response content type.
	 * @param string $filename     Response filename.
	 * @return WP_Error Error returned when the file cannot be streamed.
	 */
	private function stream_local_file( $path, $content_type, $filename ) {
		$file_size = filesize( $path );
		if ( false === $file_size ) {
			wp_die( esc_html__( 'File is not readable.', 'free-library' ), 500 );
		}
		$handle = fopen( $path, 'rb' );
		if ( ! $handle ) {
			wp_die( esc_html__( 'File is not readable.', 'free-library' ), 500 );
		}

		return $this->stream_open_file( new Free_Library_Open_Handle( $handle, (int) $file_size ), $content_type, $filename );
	}

	/**
	 * Stream an open file, honouring one byte range, and close it.
	 *
	 * @param Free_Library_Open_File $file         File to send.
	 * @param string                 $content_type Response content type.
	 * @param string                 $filename     Response filename.
	 * @return WP_Error Error returned when the file cannot be streamed.
	 */
	private function stream_open_file( Free_Library_Open_File $file, $content_type, $filename ) {
		$file_size    = $file->size();
		$range_header = isset( $_SERVER['HTTP_RANGE'] ) && is_string( $_SERVER['HTTP_RANGE'] )
			? sanitize_text_field( wp_unslash( $_SERVER['HTTP_RANGE'] ) )
			: '';
		$range        = $this->parse_reader_range( $range_header, $file_size );
		if ( 416 === $range['status'] ) {
			$file->close();
			$this->send_reader_range_error( $content_type, $filename, $file_size );
		}

		$length = $range['end'] - $range['start'] + 1;
		if ( 200 === $range['status'] && 0 === $file_size ) {
			$length = 0;
		}

		// A HEAD request has no body, so nothing is read for it.
		$head    = isset( $_SERVER['REQUEST_METHOD'] ) && 'HEAD' === sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) );
		$refused = $head ? null : $file->ready( $range['start'], $length );
		if ( null !== $refused ) {
			$file->close();
			return $refused;
		}

		if ( ! $this->prepare_binary_response_headers( $content_type, $filename ) ) {
			$file->close();
			exit;
		}
		status_header( $range['status'] );
		header( 'Accept-Ranges: bytes' );
		header( 'Content-Length: ' . $length );
		if ( 206 === $range['status'] ) {
			header( 'Content-Range: bytes ' . $range['start'] . '-' . $range['end'] . '/' . $file_size );
		}

		try {
			// Asked before each piece, so that nothing more is fetched for a reader who has hung up.
			while ( ! $head && ! connection_aborted() ) {
				$piece = $file->piece();
				if ( '' === $piece ) {
					break;
				}
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- This capability-gated binary/range response must emit the authenticated reader bytes unchanged; escaping would corrupt the payload. Its headers are private, no-store, and nosniff.
				echo $piece;
				flush();
			}
		} finally {
			$file->close();
		}

		exit;
	}

	/**
	 * Emit inline content and terminate the request.
	 *
	 * @param string $content      Complete response content.
	 * @param string $content_type Response content type.
	 * @param string $filename     Response filename.
	 * @return never This method terminates the request.
	 */
	private function stream_inline_content( $content, $content_type, $filename ) {
		$size         = strlen( $content );
		$range_header = isset( $_SERVER['HTTP_RANGE'] ) && is_string( $_SERVER['HTTP_RANGE'] )
			? sanitize_text_field( wp_unslash( $_SERVER['HTTP_RANGE'] ) )
			: '';
		$range        = $this->parse_reader_range( $range_header, $size );
		if ( 416 === $range['status'] ) {
			$this->send_reader_range_error( $content_type, $filename, $size );
		}

		$length = $range['end'] - $range['start'] + 1;
		if ( 200 === $range['status'] && 0 === $size ) {
			$length = 0;
		}
		if ( ! $this->prepare_binary_response_headers( $content_type, $filename ) ) {
			exit;
		}
		status_header( $range['status'] );
		header( 'Accept-Ranges: bytes' );
		header( 'Content-Length: ' . $length );
		if ( 206 === $range['status'] ) {
			header( 'Content-Range: bytes ' . $range['start'] . '-' . $range['end'] . '/' . $size );
		}

		$sent = 0;
		while ( $sent < $length ) {
			if ( connection_aborted() ) {
				break;
			}
			$chunk_length = min( 1024 * 1024, $length - $sent );
			$chunk        = substr( $content, $range['start'] + $sent, $chunk_length );
			if ( '' === $chunk ) {
				break;
			}
			$sent += strlen( $chunk );
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- This capability-gated binary/range response must emit the authenticated reader bytes unchanged; escaping would corrupt the payload. Its headers are private, no-store, and nosniff.
			echo $chunk;
			flush();
		}
		exit;
	}

	/**
	 * Parse one satisfiable byte range. Unsupported or malformed range syntax
	 * is ignored, while a syntactically valid but unsatisfiable range is 416.
	 *
	 * @param string $header Raw Range header.
	 * @param int    $size   Complete representation length.
	 * @return array{start:int,end:int,status:int}
	 */
	private function parse_reader_range( $header, $size ) {
		$size   = max( 0, (int) $size );
		$full   = array(
			'start'  => 0,
			'end'    => $size - 1,
			'status' => 200,
		);
		$header = trim( (string) $header );
		if ( '' === $header || false !== strpos( $header, ',' ) ) {
			return $full;
		}
		if ( ! preg_match( '/^bytes=(\d*)-(\d*)$/i', $header, $matches ) || ( '' === $matches[1] && '' === $matches[2] ) ) {
			return $full;
		}

		if ( 0 === $size ) {
			return array(
				'start'  => 0,
				'end'    => -1,
				'status' => 416,
			);
		}

		if ( '' === $matches[1] ) {
			$suffix = (int) $matches[2];
			if ( $suffix < 1 ) {
				return array(
					'start'  => 0,
					'end'    => $size - 1,
					'status' => 416,
				);
			}
			$start = $suffix >= $size ? 0 : $size - $suffix;
			return array(
				'start'  => $start,
				'end'    => $size - 1,
				'status' => 206,
			);
		}

		$start = (int) $matches[1];
		if ( $start >= $size ) {
			return array(
				'start'  => $start,
				'end'    => $size - 1,
				'status' => 416,
			);
		}
		$end = '' === $matches[2] ? $size - 1 : min( (int) $matches[2], $size - 1 );
		if ( $start > $end ) {
			return array(
				'start'  => $start,
				'end'    => $end,
				'status' => 416,
			);
		}

		return array(
			'start'  => $start,
			'end'    => $end,
			'status' => 206,
		);
	}

	/**
	 * Send the unsatisfiable range response and terminate the request.
	 *
	 * @param string $content_type Response content type.
	 * @param string $filename     Response filename.
	 * @param int    $size         Complete representation length.
	 * @return never This method terminates the request.
	 */
	private function send_reader_range_error( $content_type, $filename, $size ) {
		if ( ! $this->prepare_binary_response_headers( $content_type, $filename ) ) {
			exit;
		}
		status_header( 416 );
		header( 'Accept-Ranges: bytes' );
		header( 'Content-Length: 0' );
		header( 'Content-Range: bytes */' . (int) $size );
		exit;
	}

	/**
	 * Validate the provider response against the requested range.
	 *
	 * @param mixed                               $response Provider response.
	 * @param array{start:int,end:int,status:int} $range Requested range.
	 * @param int                                 $size    Complete representation length.
	 * @return true|WP_Error True when the response matches, or an error.
	 */
	private function validate_drive_stream_response( $response, $range, $size ) {
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		if ( ! is_array( $response ) || ! isset( $response['stream'] ) || ! is_object( $response['stream'] )
			|| ! method_exists( $response['stream'], 'read' ) || ! method_exists( $response['stream'], 'eof' ) ) {
			return new WP_Error( 'gdrive_stream_invalid', __( 'Google Drive returned an invalid streaming response.', 'free-library' ), array( 'status' => 502 ) );
		}

		$expected_status = (int) $range['status'];
		if ( (int) ( $response['status'] ?? 0 ) !== $expected_status ) {
			return new WP_Error( 'gdrive_stream_status_mismatch', __( 'Google Drive returned an unexpected response status.', 'free-library' ), array( 'status' => 502 ) );
		}

		$expected_length = (int) $range['end'] - (int) $range['start'] + 1;
		if ( (int) ( $response['content_length'] ?? -1 ) !== $expected_length ) {
			return new WP_Error( 'gdrive_stream_length_mismatch', __( 'Google Drive returned an unexpected content length.', 'free-library' ), array( 'status' => 502 ) );
		}

		$provider_range = trim( (string) ( $response['content_range'] ?? '' ) );
		if ( 206 === $expected_status ) {
			if ( ! preg_match( '/^bytes\s+(\d+)-(\d+)\/(\d+)$/i', $provider_range, $matches )
				|| (int) $matches[1] !== (int) $range['start']
				|| (int) $matches[2] !== (int) $range['end']
				|| (int) $matches[3] !== (int) $size ) {
				return new WP_Error( 'gdrive_content_range_mismatch', __( 'Google Drive returned an unexpected byte range.', 'free-library' ), array( 'status' => 502 ) );
			}
		} elseif ( '' !== $provider_range ) {
			return new WP_Error( 'gdrive_content_range_mismatch', __( 'Google Drive returned an unexpected byte range.', 'free-library' ), array( 'status' => 502 ) );
		}

		return true;
	}

	/**
	 * Read a complete encrypted Drive object within the supplied limits.
	 *
	 * @param Free_Library_Google_Drive_API $gdrive_api Authorized Drive API instance.
	 * @param mixed                         $file_id    Stored provider file ID.
	 * @param int                           $size        Advertised object size.
	 * @param int                           $maximum     Maximum buffered object size.
	 * @return string|WP_Error Encrypted object bytes or an error.
	 */
	private function read_drive_encrypted_content( $gdrive_api, $file_id, $size, $maximum ) {
		$range = array(
			'start'  => 0,
			'end'    => (int) $size - 1,
			'status' => 200,
		);
		try {
			$download = $gdrive_api->open_file_stream( $file_id );
		} catch ( Throwable $error ) {
			unset( $error );
			return new WP_Error( 'gdrive_stream_invalid', __( 'Google Drive returned an invalid streaming response.', 'free-library' ), array( 'status' => 502 ) );
		}
		$valid = $this->validate_drive_stream_response( $download, $range, $size );
		if ( is_wp_error( $valid ) ) {
			$this->close_drive_stream( $download );
			return $valid;
		}

		$body      = $download['stream'];
		$content   = '';
		$remaining = (int) $size;
		$failed    = false;
		try {
			while ( $remaining > 0 ) {
				if ( $this->reader_stream_eof( $body ) ) {
					$failed = true;
					break;
				}
				@set_time_limit( 60 );
				$read_length = min( 1024 * 1024, $remaining );
				$chunk       = $body->read( $read_length );
				if ( ! is_string( $chunk ) || '' === $chunk ) {
					$failed = true;
					break;
				}
				$chunk_size = strlen( $chunk );
				if ( $chunk_size > $read_length ) {
					$failed = true;
					break;
				}
				$content   .= $chunk;
				$remaining -= $chunk_size;
			}

			// The advertised size is only a bound, not proof that the stream
			// ended there. Probe at most one byte when EOF is still unknown.
			if ( ! $failed && 0 === $remaining && ! $this->reader_stream_eof( $body ) ) {
				$extra = $body->read( 1 );
				if ( ! is_string( $extra ) || '' !== $extra || ! $this->reader_stream_eof( $body ) ) {
					$failed = true;
				}
			}
		} catch ( Throwable $error ) {
			unset( $error );
			$failed = true;
		} finally {
			$this->close_drive_stream( $download );
		}

		if ( $failed || 0 !== $remaining || strlen( $content ) !== (int) $size ) {
			return new WP_Error( 'gdrive_stream_length_mismatch', __( 'Google Drive returned an unexpected content length.', 'free-library' ), array( 'status' => 502 ) );
		}
		if ( strlen( $content ) > (int) $maximum || ! $this->reader_buffer_memory_available( (int) $size, true ) ) {
			return $this->reader_buffer_limit_error( $maximum, true );
		}

		return $content;
	}

	/**
	 * Reads the mutable provider stream EOF state.
	 *
	 * The state may change between calls as reads advance the provider stream.
	 *
	 * @param mixed $stream Provider stream object.
	 * @return mixed Raw provider EOF value.
	 * @phpstan-impure
	 */
	private function reader_stream_eof( $stream ) {
		return $stream->eof();
	}

	/**
	 * Close a provider stream when the response exposes a close method.
	 *
	 * @param mixed $response Provider response.
	 * @return void
	 */
	private function close_drive_stream( $response ) {
		if ( is_array( $response ) && isset( $response['stream'] ) && is_object( $response['stream'] ) && method_exists( $response['stream'], 'close' ) ) {
			try {
				$response['stream']->close();
			} catch ( Throwable $error ) {
				unset( $error );
			}
		}
	}

	/**
	 * Build the existing reader buffer limit error.
	 *
	 * @param int  $maximum     Maximum buffered object size.
	 * @param bool $google_drive Whether the source is Google Drive.
	 * @return WP_Error Reader buffer limit error.
	 */
	private function reader_buffer_limit_error( $maximum, $google_drive ) {
		$message = $google_drive
			? __( 'This Google Drive file is too large for the in-app reader.', 'free-library' )
			: __( 'This protected file is too large for the in-app reader.', 'free-library' );
		return new WP_Error(
			'reader_buffer_limit',
			$message,
			array(
				'status'        => 413,
				'maximum_bytes' => (int) $maximum,
			)
		);
	}

	/**
	 * Check whether buffering an object fits within the current memory limit.
	 *
	 * @param int  $size              Object size.
	 * @param bool $ciphertext_loaded Whether ciphertext is already in memory.
	 * @return bool Whether the buffer is within the available memory.
	 */
	private function reader_buffer_memory_available( $size, $ciphertext_loaded = false ) {
		$limit = $this->reader_memory_limit_bytes( ini_get( 'memory_limit' ) );
		if ( null === $limit ) {
			return true;
		}
		return $this->reader_buffer_memory_fits( (int) $size, $limit, memory_get_usage( true ), $ciphertext_loaded );
	}

	/**
	 * Convert a PHP memory limit value to bytes.
	 *
	 * @param mixed $value Memory limit value.
	 * @return int|null Byte limit, or null when memory is unlimited.
	 */
	private function reader_memory_limit_bytes( $value ) {
		$value = trim( (string) $value );
		if ( '-1' === $value ) {
			return null;
		}
		if ( ! preg_match( '/^(\d+)\s*([KMG])?$/i', $value, $matches ) ) {
			return 0;
		}
		$bytes      = (int) $matches[1];
		$suffix     = strtoupper( $matches[2] ?? '' );
		$multiplier = 'K' === $suffix ? 1024 : ( 'M' === $suffix ? 1024 * 1024 : ( 'G' === $suffix ? 1024 * 1024 * 1024 : 1 ) );
		if ( $bytes > intdiv( PHP_INT_MAX, $multiplier ) ) {
			return PHP_INT_MAX;
		}
		return $bytes * $multiplier;
	}

	/**
	 * Estimate whether a reader buffer fits within the available memory.
	 *
	 * @param mixed $size              Object size value.
	 * @param mixed $limit             Memory limit value.
	 * @param mixed $current           Current memory usage value.
	 * @param bool  $ciphertext_loaded Whether ciphertext is already in memory.
	 * @return bool Whether the estimated buffer fits.
	 */
	private function reader_buffer_memory_fits( $size, $limit, $current, $ciphertext_loaded = false ) {
		$size     = (int) $size;
		$limit    = (int) $limit;
		$current  = (int) $current;
		$overhead = 8 * MB_IN_BYTES;
		$copies   = $ciphertext_loaded ? 2 : 3;
		if ( $size < 0 || $limit < 0 || $current < 0 || $size > intdiv( PHP_INT_MAX - $overhead, $copies ) || $current > $limit ) {
			return false;
		}
		$estimated_additional = ( $size * $copies ) + $overhead;
		return $estimated_additional <= $limit - $current;
	}

	/**
	 * Prepare private, no-cache headers for an inline binary response.
	 *
	 * @param string $content_type Response content type.
	 * @param string $filename     Response filename.
	 * @return bool True when binary headers are ready, false after a buffer refusal.
	 */
	private function prepare_binary_response_headers( $content_type, $filename ) {
		while ( ob_get_level() > 0 ) {
			if ( false === @ob_end_clean() ) {
				// A host-owned buffer may be non-removable. Refuse without file bytes.
				nocache_headers();
				header( 'Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0' );
				status_header( 500 );
				return false;
			}
		}

		nocache_headers();
		header( 'Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0' );
		header( 'Content-Type: ' . $content_type );
		header( 'Content-Disposition: ' . $this->inline_disposition( $filename ) );
		header( 'Referrer-Policy: no-referrer' );
		header( 'X-Content-Type-Options: nosniff' );
		return true;
	}

	/**
	 * RFC 6266 inline disposition with an ASCII fallback and a UTF-8
	 * filename* parameter. Raw Unicode is never emitted bare.
	 *
	 * @param string $filename Input download filename.
	 * @return string
	 */
	private function inline_disposition( $filename ) {
		if ( $this->reader_disposition_provider_available( 'Free_Library_Item_File_Service' ) ) {
			return Free_Library_Item_File_Service::download_disposition( (string) $filename, true );
		}
		$fallback = preg_replace( '/[^\x20-\x7E]/', '_', (string) $filename );
		$fallback = trim( (string) $fallback );
		if ( '' === $fallback ) {
			$fallback = 'download';
		}
		return 'inline; filename="' . $fallback . '"; filename*=UTF-8\'\'' . rawurlencode( (string) $filename );
	}

	/**
	 * Checks whether the inline disposition provider is available.
	 *
	 * Provider lookup may autoload a class and consult mutable global declarations.
	 *
	 * @param string $class_name Provider class to inspect.
	 * @return bool Whether the provider exposes download_disposition().
	 * @phpstan-impure
	 */
	private function reader_disposition_provider_available( string $class_name ): bool {
		return class_exists( $class_name ) && method_exists( $class_name, 'download_disposition' );
	}
}

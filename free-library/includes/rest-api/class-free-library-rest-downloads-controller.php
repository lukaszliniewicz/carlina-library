<?php
/**
 * Protected media download delivery, range handling and permissions.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/services/class-free-library-open-handle.php';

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
 * Protected media download delivery, range handling and permissions.
 */
class Free_Library_REST_Downloads_Controller {

	/**
	 * Current REST namespace.
	 *
	 * @var string
	 */
	protected $namespace;

	/**
	 * Whether the current download is inline.
	 *
	 * @var bool
	 */
	protected $download_inline = false;

	/**
	 * Built on first use.
	 *
	 * @var Free_Library_Linked_File_Service|null
	 */
	private $linked_files = null;

	/**
	 * Whether the current download uses HEAD.
	 *
	 * @var bool
	 */
	protected $download_head = false;

	/**
	 * Whether a reading app is being served: the browser session does not count,
	 * and an encrypted file is sent whole.
	 *
	 * @var bool
	 */
	protected $reading_app = false;

	/**
	 * Initialize the current REST namespace.
	 */
	public function __construct() {
		$this->namespace = Free_Library_REST_API::instance()->get_namespace();
	}

	/**
	 * Deliver the selected private media record.
	 *
	 * @param WP_REST_Request $request Native download request.
	 * @return WP_Error Delivery refusal; successful streaming or redirect exits.
	 */
	public function download_encrypted_file( $request ) {
		return $this->deliver_file_download( $request );
	}

	/**
	 * Check and deliver one file for a reading app, as the current user.
	 *
	 * The person is the one the app's password named (nobody, for the public
	 * feed), so a session cookie sent along changes nothing.
	 *
	 * @param WP_REST_Request $request Download request with `type` and `id`.
	 * @return WP_Error Delivery refusal; successful streaming exits.
	 */
	public function deliver_to_reading_app( $request ) {
		$this->reading_app = true;
		if ( ! $this->check_download_permissions( $request ) ) {
			return new WP_Error( 'download_forbidden', __( 'You may not download this file.', 'free-library' ), array( 'status' => 403 ) );
		}
		return $this->deliver_file_download( $request );
	}

	/**
	 * The plain content of an encrypted file the Library holds, within the same
	 * bound as a download. Checks no rights and sends nothing: for recognising
	 * the file, never for handing it out.
	 *
	 * @param object $version Version row.
	 * @return string|WP_Error
	 */
	public function decrypted_document( $version ) {
		$maximum = $this->get_max_buffered_download_bytes();
		if ( 'google_drive' === $version->source_type ) {
			$api     = Free_Library_Google_Drive_API::instance();
			$details = $api->is_authorized() ? $api->get_file_details( $version->source_value, 'size' ) : null;
			$size    = is_object( $details ) && method_exists( $details, 'getSize' ) ? (int) $details->getSize() : 0;
			if ( $size < 1 || $size > $maximum ) {
				return new WP_Error( 'file_not_readable', __( 'File is not readable.', 'free-library' ) );
			}
			$stream = $this->validate_encrypted_drive_stream_response( $api->open_file_stream( $version->source_value ), $size );
			if ( is_wp_error( $stream ) ) {
				return $stream;
			}
			$encrypted = $this->read_encrypted_download_stream( $stream, $maximum, $size, true );
		} else {
			$path = 'media_library_id' === $version->source_type
				? get_attached_file( (int) $version->source_value )
				: ( new Free_Library_Local_Storage( false ) )->get_path( $version->source_value );
			$size = $path && is_readable( $path ) ? filesize( $path ) : false;
			if ( false === $size || $size > $maximum ) {
				return new WP_Error( 'file_not_readable', __( 'File is not readable.', 'free-library' ) );
			}
			$encrypted = $this->read_encrypted_download_path( $path, $maximum );
		}
		return is_wp_error( $encrypted ) ? $encrypted : free_library_decrypt( $encrypted );
	}

	/**
	 * Resolve and stream a requested item, version or retained translation.
	 *
	 * @param WP_REST_Request $request Native download request.
	 * @return WP_Error Delivery refusal; successful streaming or redirect exits.
	 */
	private function deliver_file_download( $request ) {
		$this->download_inline = (bool) $request->get_param( 'inline' );
		$this->download_head   = 'HEAD' === strtoupper( $request->get_method() );
		$version               = $this->get_download_version( $request );
		if ( is_wp_error( $version ) ) {
			return $version;
		}

		$filename = sanitize_file_name( preg_replace( '/\.enc$/i', '', (string) $version->original_filename ) );
		if ( '' === $filename ) {
			$filename = 'download';
		}
		$content_type = $this->get_version_content_type( $version, $filename );
		// Recognised for reading apps only once the file has gone out.
		if ( class_exists( 'Free_Library_Document_Fingerprints' ) ) {
			Free_Library_Document_Fingerprints::after_delivery( (int) ( $version->id ?? 0 ) );
		}

		if ( 'local_file' === $version->source_type ) {
			$storage = new Free_Library_Local_Storage( false );
			$path    = $storage->get_path( $version->source_value );
			if ( ! $path ) {
				return new WP_Error( 'file_not_found', __( 'File not found.', 'free-library' ), array( 'status' => 404 ) );
			}
			if ( 1 === (int) $version->is_encrypted ) {
				return $this->stream_encrypted_download_path( $path, $content_type, $filename );
			}
			return $this->stream_download_path( $path, $content_type, $filename );
		}

		if ( 'media_library_id' === $version->source_type ) {
			$path = get_attached_file( (int) $version->source_value );
			if ( ! $path || ! is_readable( $path ) ) {
				return new WP_Error( 'file_not_found', __( 'File not found.', 'free-library' ), array( 'status' => 404 ) );
			}
			if ( 1 === (int) $version->is_encrypted ) {
				return $this->stream_encrypted_download_path( $path, $content_type, $filename );
			}
			return $this->stream_download_path( $path, $content_type, $filename );
		}

		if ( 'google_drive' === $version->source_type ) {
			$api = Free_Library_Google_Drive_API::instance();
			if ( ! $api->is_authorized() ) {
				return new WP_Error( 'gdrive_not_configured', __( 'Google Drive API is not configured.', 'free-library' ), array( 'status' => 500 ) );
			}
			if ( 0 === (int) $version->is_encrypted ) {
				return $this->stream_download_drive( $api, $version, $content_type, $filename );
			}
			$range_error = $this->encrypted_download_range_error();
			if ( is_wp_error( $range_error ) ) {
				return $range_error;
			}
			$details = $api->get_file_details( $version->source_value, 'size' );
			if ( is_wp_error( $details ) ) {
				return $details;
			}
			if ( ! is_object( $details ) || ! method_exists( $details, 'getSize' ) ) {
				return new WP_Error( 'gdrive_size_unavailable', __( 'Google Drive did not return a file size.', 'free-library' ), array( 'status' => 502 ) );
			}
			$size = (int) $details->getSize();
			if ( $size < 1 ) {
				return new WP_Error( 'gdrive_size_unavailable', __( 'Google Drive did not return a file size.', 'free-library' ), array( 'status' => 502 ) );
			}
			$size_error = $this->encrypted_download_size_error( $size );
			if ( is_wp_error( $size_error ) ) {
				return $size_error;
			}
			return $this->stream_encrypted_download_drive( $api, $version, $size, $content_type, $filename );
		}

		if ( 'source_object' === $version->source_type ) {
			return $this->stream_download_linked( $version, $content_type, $filename );
		}

		if ( 'url' === $version->source_type ) {
			wp_safe_redirect( esc_url_raw( $version->source_value ) );
			exit;
		}

		return new WP_Error( 'unsupported_source', __( 'This file source cannot be downloaded.', 'free-library' ), array( 'status' => 415 ) );
	}

	/**
	 * Read and decrypt a bounded local encrypted file before delivery.
	 *
	 * @param mixed $path Current local path.
	 * @param mixed $content_type Proposed media type.
	 * @param mixed $filename Proposed download filename.
	 * @return WP_Error Delivery refusal; successful delivery exits.
	 */
	private function stream_encrypted_download_path( $path, $content_type, $filename ) {
		$range_error = $this->encrypted_download_range_error();
		if ( is_wp_error( $range_error ) ) {
			return $range_error;
		}
		$maximum    = $this->get_max_buffered_download_bytes();
		$size_error = $this->encrypted_download_size_error( filesize( $path ), $maximum );
		if ( is_wp_error( $size_error ) ) {
			return $size_error;
		}
		$encrypted = $this->read_encrypted_download_path( $path, $maximum );
		if ( is_wp_error( $encrypted ) ) {
			return $encrypted;
		}
		$content = free_library_decrypt( $encrypted );
		if ( is_wp_error( $content ) ) {
			return $content;
		}

		return $this->stream_download_content( $content, $content_type, $filename );
	}

	/**
	 * Read and decrypt a bounded provider stream before delivery.
	 *
	 * @param mixed $api Current provider adapter.
	 * @param mixed $version Current raw version record.
	 * @param int   $size Verified provider size.
	 * @param mixed $content_type Proposed media type.
	 * @param mixed $filename Proposed download filename.
	 * @return WP_Error Delivery refusal; successful delivery exits.
	 */
	private function stream_encrypted_download_drive( $api, $version, $size, $content_type, $filename ) {
		$maximum  = $this->get_max_buffered_download_bytes();
		$download = $api->open_file_stream( $version->source_value );
		$stream   = $this->validate_encrypted_drive_stream_response( $download, $size );
		if ( is_wp_error( $stream ) ) {
			return $stream;
		}
		$encrypted = $this->read_encrypted_download_stream( $stream, $maximum, $size, true );
		if ( is_wp_error( $encrypted ) ) {
			return $encrypted;
		}
		$content = free_library_decrypt( $encrypted );
		if ( is_wp_error( $content ) ) {
			return $content;
		}

		return $this->stream_download_content( $content, $content_type, $filename );
	}

	/**
	 * Read one local encrypted file within the configured buffer limit.
	 *
	 * @param mixed $path Current local path.
	 * @param int   $maximum Maximum admitted bytes.
	 * @return string|WP_Error Encrypted bytes or a finite read refusal.
	 */
	private function read_encrypted_download_path( $path, $maximum ) {
		$handle = fopen( $path, 'rb' );
		if ( ! $handle ) {
			return new WP_Error( 'file_not_readable', __( 'File is not readable.', 'free-library' ), array( 'status' => 500 ) );
		}

		$content = $this->read_encrypted_download_stream( $handle, $maximum, null, false );
		fclose( $handle );

		return $content;
	}

	/**
	 * Read an encrypted native or provider stream with bounded byte admission.
	 *
	 * @param resource|object $stream Native resource or validated provider stream.
	 * @param int             $maximum Maximum admitted bytes.
	 * @param int|null        $expected_size Optional exact advertised byte count.
	 * @param bool            $provider_stream Whether provider stream failures use provider errors.
	 * @return string|WP_Error Encrypted bytes or a finite read refusal.
	 */
	private function read_encrypted_download_stream( $stream, $maximum, $expected_size = null, $provider_stream = false ) {
		$maximum        = max( 1, (int) $maximum );
		$limit          = $maximum + 1;
		$content        = '';
		$content_length = 0;

		while ( $content_length < $limit ) {
			$eof = $this->encrypted_download_stream_eof( $stream, $provider_stream );
			if ( is_wp_error( $eof ) ) {
				return $eof;
			}
			if ( $eof ) {
				break;
			}

			$chunk = $this->encrypted_download_stream_read( $stream, min( 1024 * 1024, $limit - $content_length ), $provider_stream );
			if ( is_wp_error( $chunk ) ) {
				return $chunk;
			}
			if ( false === $chunk || ! is_string( $chunk ) ) {
				return $provider_stream ? $this->encrypted_download_stream_error() : new WP_Error( 'file_not_readable', __( 'File is not readable.', 'free-library' ), array( 'status' => 500 ) );
			}
			if ( '' === $chunk ) {
				$eof = $this->encrypted_download_stream_eof( $stream, $provider_stream );
				if ( is_wp_error( $eof ) ) {
					return $eof;
				}
				if ( $eof ) {
					break;
				}

				return $provider_stream ? $this->encrypted_download_stream_error() : new WP_Error( 'file_not_readable', __( 'File is not readable.', 'free-library' ), array( 'status' => 500 ) );
			}
			$content        .= $chunk;
			$content_length += strlen( $chunk );
		}

		if ( $content_length > $maximum ) {
			return $this->encrypted_download_size_error( $maximum + 1, $maximum );
		}
		if ( null !== $expected_size && $content_length !== (int) $expected_size ) {
			return new WP_Error( 'gdrive_stream_length_mismatch', __( 'Google Drive returned an unexpected content length.', 'free-library' ), array( 'status' => 502 ) );
		}

		return $content;
	}

	/**
	 * Read one chunk while preserving the native/provider result for validation.
	 *
	 * @param resource|object $stream Native resource or provider stream.
	 * @param int             $length Requested chunk length.
	 * @param bool            $provider_stream Whether provider exceptions are converted to an error.
	 * @return mixed Raw read result or a finite provider error.
	 */
	private function encrypted_download_stream_read( $stream, $length, $provider_stream = false ) {
		if ( is_resource( $stream ) ) {
			return fread( $stream, $length );
		}
		if ( ! is_object( $stream ) ) {
			return $provider_stream ? $this->encrypted_download_stream_error() : new WP_Error( 'file_not_readable', __( 'File is not readable.', 'free-library' ), array( 'status' => 500 ) );
		}
		if ( ! $provider_stream ) {
			return $stream->read( $length );
		}

		try {
			return $stream->read( $length );
		} catch ( Throwable $error ) {
			return $this->encrypted_download_stream_error();
		}
	}

	/**
	 * Read the native/provider stream EOF state without normalizing provider output.
	 *
	 * @param resource|object $stream Native resource or provider stream.
	 * @param bool            $provider_stream Whether provider exceptions are converted to an error.
	 * @return mixed Raw EOF result or a finite provider error.
	 */
	private function encrypted_download_stream_eof( $stream, $provider_stream = false ) {
		if ( is_resource( $stream ) ) {
			return feof( $stream );
		}
		if ( ! is_object( $stream ) ) {
			return $provider_stream ? $this->encrypted_download_stream_error() : new WP_Error( 'file_not_readable', __( 'File is not readable.', 'free-library' ), array( 'status' => 500 ) );
		}
		if ( ! $provider_stream ) {
			return $stream->eof();
		}

		try {
			return $stream->eof();
		} catch ( Throwable $error ) {
			return $this->encrypted_download_stream_error();
		}
	}

	/**
	 * Return the finite refusal for an invalid or failed provider stream.
	 *
	 * @return WP_Error Finite provider stream refusal.
	 */
	private function encrypted_download_stream_error() {
		return new WP_Error( 'gdrive_stream_invalid', __( 'Google Drive returned an invalid streaming response.', 'free-library' ), array( 'status' => 502 ) );
	}

	/**
	 * Admit only a provider stream object with the exact expected response metadata.
	 *
	 * @param mixed $response Raw provider response.
	 * @param int   $size Exact expected stream size.
	 * @return object|WP_Error Validated raw stream object or a finite refusal.
	 */
	private function validate_encrypted_drive_stream_response( $response, $size ) {
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		if ( ! is_array( $response ) || ! isset( $response['stream'] ) || ! is_object( $response['stream'] )
			|| ! method_exists( $response['stream'], 'read' ) || ! method_exists( $response['stream'], 'eof' ) ) {
			return $this->encrypted_download_stream_error();
		}
		if ( 200 !== (int) ( $response['status'] ?? 0 ) ) {
			return new WP_Error( 'gdrive_stream_status_mismatch', __( 'Google Drive returned an unexpected response status.', 'free-library' ), array( 'status' => 502 ) );
		}
		if ( (int) ( $response['content_length'] ?? 0 ) !== (int) $size ) {
			return new WP_Error( 'gdrive_stream_length_mismatch', __( 'Google Drive returned an unexpected content length.', 'free-library' ), array( 'status' => 502 ) );
		}

		return $response['stream'];
	}

	/**
	 * Return the range refusal, or no error for a supported request.
	 *
	 * @return WP_Error|null Range refusal or no error for supported requests.
	 */
	private function encrypted_download_range_error() {
		// Reading apps cannot be told to ask again without a range, so theirs is ignored.
		if ( ! $this->reading_app && ( isset( $_SERVER['HTTP_RANGE'] ) || $this->download_head ) ) {
			return new WP_Error( 'encrypted_range_unsupported', __( 'Encrypted files cannot be streamed by byte range.', 'free-library' ), array( 'status' => 415 ) );
		}

		return null;
	}

	/**
	 * Check one encrypted download size against its current bound.
	 *
	 * @param mixed $size Current native or provider size.
	 * @param mixed $maximum Optional caller-owned maximum.
	 * @return true|WP_Error Valid size or a finite refusal.
	 */
	private function encrypted_download_size_error( $size, $maximum = null ) {
		$maximum = null === $maximum ? $this->get_max_buffered_download_bytes() : max( 1, (int) $maximum );
		if ( false === $size || (int) $size < 0 ) {
			return new WP_Error( 'file_not_readable', __( 'File is not readable.', 'free-library' ), array( 'status' => 500 ) );
		}
		if ( (int) $size > $maximum ) {
			return new WP_Error(
				'download_buffer_limit',
				__( 'This encrypted file is too large to download safely.', 'free-library' ),
				array(
					'status'        => 413,
					'maximum_bytes' => $maximum,
				)
			);
		}

		return true;
	}

	/**
	 * Return the current conservative download buffer ceiling.
	 *
	 * @return int Current conservative download buffer ceiling in bytes.
	 */
	private function get_max_buffered_download_bytes() {
		$operator_limit = max( 1, (int) apply_filters( 'free_library_max_buffered_download_bytes', 128 * MB_IN_BYTES ) );

		$memory_limit = trim( (string) ini_get( 'memory_limit' ) );
		// Without a memory limit, as is usual under WP-CLI, only the operator's applies.
		if ( '-1' === $memory_limit ) {
			return $operator_limit;
		}

		return self::effective_buffered_download_limit(
			$operator_limit,
			self::parse_memory_limit_bytes( $memory_limit ),
			memory_get_usage( true )
		);
	}

	/**
	 * Parse the runtime memory limit without treating malformed or unlimited text as a size.
	 *
	 * @param mixed $value Raw PHP memory-limit setting.
	 * @return int|null Parsed byte count or no finite limit.
	 */
	private static function parse_memory_limit_bytes( $value ) {
		$value = trim( (string) $value );
		if ( ! preg_match( '/^(-?\d+)\s*([kmgtpe]?)b?$/i', $value, $matches ) ) {
			return null;
		}

		$amount = (int) $matches[1];
		if ( $amount < 1 ) {
			return null;
		}

		$powers = array(
			''  => 0,
			'k' => 1,
			'm' => 2,
			'g' => 3,
			't' => 4,
			'p' => 5,
			'e' => 6,
		);
		$power  = $powers[ strtolower( $matches[2] ) ];
		$bytes  = $amount;
		while ( $power-- > 0 ) {
			if ( $bytes > intdiv( PHP_INT_MAX, 1024 ) ) {
				return null;
			}
			$bytes *= 1024;
		}

		return $bytes;
	}

	/**
	 * Bound buffered downloads by operator policy and current process memory.
	 *
	 * @param int      $operator_limit Configured byte ceiling.
	 * @param int|null $memory_limit Parsed finite process memory ceiling.
	 * @param int      $memory_usage Current process memory use.
	 * @return int Effective positive byte ceiling.
	 */
	private static function effective_buffered_download_limit( $operator_limit, $memory_limit, $memory_usage ) {
		$operator_limit = max( 1, (int) $operator_limit );
		$fallback_limit = 32 * MB_IN_BYTES;
		if ( ! is_int( $memory_limit ) || $memory_limit < 1 ) {
			return min( $operator_limit, $fallback_limit );
		}

		$available     = $memory_limit - max( 0, (int) $memory_usage ) - ( 32 * MB_IN_BYTES );
		$runtime_limit = $available > 0 ? max( 1, intdiv( $available, 3 ) ) : 1;

		return min( $operator_limit, $runtime_limit );
	}

	/**
	 * Resolve the requested item, version or retained translation download.
	 *
	 * @param mixed $request REST request containing the route parameters.
	 * @return stdClass|WP_Error The selected record or a finite refusal.
	 */
	private function get_download_version( $request ) {
		$type = (string) $request['type'];
		$id   = (int) $request['id'];

		if ( 'translation' === $type ) {
			return $this->get_translation_download_record( $id );
		}

		$context = Free_Library_Download_Read_Context::capture();
		if ( is_wp_error( $context ) ) {
			return $context;
		}
		return 'item' === $type ? $context->read_item_version( $id ) : $context->read_version( $id );
	}

	/**
	 * Resolve a reviewed alias or historical canonical-version download link.
	 *
	 * Canonical response links use the version route. Retired relational IDs
	 * survive only through their explicit ID map; no table or tuple fallback
	 * may choose a different resource. Item authority is proved by the caller.
	 *
	 * @param int $id Requested translation-route identifier.
	 * @return stdClass|WP_Error The exact canonical record or a finite refusal.
	 */
	private function get_translation_download_record( int $id ): stdClass|WP_Error {
		$unavailable = new WP_Error(
			'translation_download_unavailable',
			__( 'The download could not be verified. Please try again.', 'free-library' ),
			array( 'status' => 503 )
		);
		$missing     = new WP_Error( 'file_not_found', __( 'File not found.', 'free-library' ), array( 'status' => 404 ) );
		if ( $id < 1 ) {
			return $missing;
		}

		try {
			$versions = Free_Library_Database::instance()->get_table_name( 'item_versions' );
			if ( ! is_string( $versions ) || '' === $versions ) {
				return $unavailable;
			}
			$record = $this->read_translation_download_version( $versions, $id, $unavailable );
			if ( is_wp_error( $record ) ) {
				return $record;
			}
			$alias = Free_Library_Translation_Retirement::download_alias( $id );
			if ( is_wp_error( $alias ) ) {
				return $unavailable;
			}
			if ( null !== $alias ) {
				if ( null !== $record && (int) ( $record->id ?? 0 ) !== $alias['version_id'] ) {
					return new WP_Error(
						'translation_download_ambiguous',
						__( 'This download link is ambiguous. Open the item and choose its current file.', 'free-library' ),
						array( 'status' => 409 )
					);
				}
				if ( null === $alias['version_id'] ) {
					return $missing;
				}
				$record = $this->read_translation_download_version( $versions, $alias['version_id'], $unavailable );
				if ( is_wp_error( $record ) ) {
					return $record;
				}
			}
		} catch ( Throwable $error ) {
			return $unavailable;
		}

		if ( null === $record ) {
			return $missing;
		}
		foreach ( array( 'id', 'item_id' ) as $field ) {
			$value = $record->$field ?? null;
			if ( ( ! is_int( $value ) && ! is_string( $value ) ) || ! preg_match( '/^[1-9][0-9]*$/D', (string) $value ) || (string) (int) $value !== (string) $value ) {
				return $unavailable;
			}
		}
		$expected_version_id = $alias['version_id'] ?? $id;
		if ( $expected_version_id !== (int) $record->id || ( null !== $alias && (int) $record->item_id !== $alias['item_id'] ) || ! in_array( $record->version_role ?? null, array( 'subtitle', 'transcript', 'translated_document' ), true ) ) {
			return $unavailable;
		}
		if ( 'ready' !== ( $record->readiness_status ?? null ) || ! is_string( $record->source_value ?? null ) || in_array( strtolower( trim( $record->source_value ) ), array( '', '0', 'null', 'undefined' ), true ) ) {
			return $missing;
		}
		return $record;
	}

	/**
	 * Read one canonical candidate and capture its own query failure.
	 *
	 * @param string   $versions Canonical version table.
	 * @param int      $id Exact candidate identifier.
	 * @param WP_Error $unavailable Finite caller-owned refusal.
	 * @return stdClass|WP_Error|null Native row, absence or failed proof.
	 */
	private function read_translation_download_version( string $versions, int $id, WP_Error $unavailable ): stdClass|WP_Error|null {
		global $wpdb;
		$record = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE id = %d AND version_role IN ('subtitle','transcript','translated_document')", $versions, $id ) );
		if ( '' !== $wpdb->last_error || ( null !== $record && ! $record instanceof stdClass ) ) {
			return $unavailable;
		}
		return $record;
	}

	/**
	 * Stream the admitted local path after checked binary headers.
	 *
	 * @param mixed $path Current readable path.
	 * @param mixed $content_type Proposed media type before header normalization.
	 * @param mixed $filename Proposed download filename.
	 * @return WP_Error Pre-delivery refusal; successful delivery terminates.
	 */
	private function stream_download_path( $path, $content_type, $filename ) {
		$size = (int) filesize( $path );
		return $this->stream_download_file(
			static function () use ( $path, $size ): ?Free_Library_Open_File {
				$handle = fopen( $path, 'rb' );
				return $handle ? new Free_Library_Open_Handle( $handle, $size ) : null;
			},
			$size,
			$content_type,
			$filename
		);
	}

	/**
	 * Deliver a file that stays in its source.
	 *
	 * @param object $version Current version record.
	 * @param mixed  $content_type Proposed media type.
	 * @param mixed  $filename Proposed download filename.
	 * @return WP_Error Pre-delivery refusal; successful delivery terminates.
	 */
	private function stream_download_linked( $version, $content_type, $filename ) {
		if ( null === $this->linked_files ) {
			$this->linked_files = new Free_Library_Linked_File_Service();
		}
		$opened = $this->linked_files->open( $version );
		if ( 'ok' !== $opened['state'] ) {
			return Free_Library_Linked_File_Service::refusal( $opened['state'], $opened['retry_after'] );
		}
		$file = $opened['file'];
		return $this->stream_download_file( static fn(): Free_Library_Open_File => $file, $opened['size'], $content_type, $filename );
	}

	/**
	 * Stream one file with its range and HEAD rules.
	 *
	 * @param callable $open Returns the Free_Library_Open_File, or null; not called for HEAD.
	 * @param int      $size Size of the file.
	 * @param mixed    $content_type Proposed media type.
	 * @param mixed    $filename Proposed download filename.
	 * @return WP_Error Pre-delivery refusal; successful delivery terminates.
	 */
	private function stream_download_file( $open, $size, $content_type, $filename ) {
		$range_header = isset( $_SERVER['HTTP_RANGE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_RANGE'] ) ) : '';
		$range        = $this->parse_single_range( $range_header, $size );
		if ( is_wp_error( $range ) ) {
			return $this->send_range_error( $size );
		}
		$start  = $range['start'];
		$end    = $range['end'];
		$status = $range['status'];

		// An empty file has no last byte to count to.
		$length = $size > 0 ? $end - $start + 1 : 0;
		$file   = null;
		if ( ! $this->download_head ) {
			$file = $open();
			if ( null === $file ) {
				return new WP_Error( 'file_not_readable', __( 'File is not readable.', 'free-library' ), array( 'status' => 500 ) );
			}
			// Headers go out only once the first bytes are there.
			$refused = $file->ready( $start, $length );
			if ( null !== $refused ) {
				$file->close();
				return $refused;
			}
		}
		$headers = $this->send_download_headers( $content_type, $filename, $length, $status, $start, $end, $size );
		if ( is_wp_error( $headers ) ) {
			if ( null !== $file ) {
				$file->close();
			}
			return $headers;
		}
		if ( null === $file ) {
			exit;
		}
		// Asked before each piece, so that nothing more is fetched for a reader who has hung up.
		while ( ! connection_aborted() ) {
			$piece = $file->piece();
			if ( '' === $piece ) {
				break;
			}
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- These are byte-exact private download bytes; escaping would corrupt binary content. The response is guarded by private, no-store, nosniff headers.
			echo $piece;
			flush();
		}
		$file->close();
		exit;
	}

	/**
	 * Send already-prepared content after checked binary headers.
	 *
	 * @param mixed $content Prepared content before existing length admission.
	 * @param mixed $content_type Proposed media type before header normalization.
	 * @param mixed $filename Proposed download filename.
	 * @return WP_Error Buffer refusal; successful delivery terminates.
	 */
	private function stream_download_content( $content, $content_type, $filename ) {
		$headers = $this->send_download_headers( $content_type, $filename, strlen( $content ) );
		if ( is_wp_error( $headers ) ) {
			return $headers;
		}
		if ( $this->download_head ) {
			exit;
		}
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- These are byte-exact private download bytes; escaping would corrupt binary content. The response is guarded by private, no-store, nosniff headers.
		echo $content;
		exit;
	}

	/**
	 * Send the admitted provider stream after checked binary headers.
	 *
	 * @param mixed $api Current provider adapter.
	 * @param mixed $version Current raw version record.
	 * @param mixed $content_type Proposed media type before header normalization.
	 * @param mixed $filename Proposed download filename.
	 * @return WP_Error Pre-delivery refusal; successful delivery terminates.
	 */
	private function stream_download_drive( $api, $version, $content_type, $filename ) {
		$details = $api->get_file_details( $version->source_value, 'id,name,mimeType,size' );
		if ( is_wp_error( $details ) ) {
			return $details;
		}
		$size = (int) $details->getSize();
		if ( $size < 1 ) {
			return new WP_Error( 'gdrive_size_unavailable', __( 'Google Drive did not return a file size.', 'free-library' ), array( 'status' => 502 ) );
		}
		$content_type = $this->get_drive_content_type(
			(string) $details->getMimeType(),
			$content_type,
			$filename,
			(string) ( $version->file_type ?? '' )
		);
		$range_header = isset( $_SERVER['HTTP_RANGE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_RANGE'] ) ) : '';
		$range        = $this->parse_single_range( $range_header, $size );
		if ( is_wp_error( $range ) ) {
			return $this->send_range_error( $size );
		}
		$length = $range['end'] - $range['start'] + 1;
		if ( $this->download_head ) {
			$headers = $this->send_download_headers( $content_type, $filename, $length, $range['status'], $range['start'], $range['end'], $size );
			if ( is_wp_error( $headers ) ) {
				return $headers;
			}
			exit;
		}

		$download = $api->open_file_stream(
			$version->source_value,
			206 === $range['status'] ? $range['start'] : null,
			206 === $range['status'] ? $range['end'] : null
		);
		$valid    = $this->validate_drive_stream_response( $download, $range, $size );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}

		$headers = $this->send_download_headers( $content_type, $filename, $length, $range['status'], $range['start'], $range['end'], $size );
		if ( is_wp_error( $headers ) ) {
			if ( method_exists( $download['stream'], 'close' ) ) {
				try {
					$download['stream']->close();
				} catch ( Throwable $error ) {
					// Preserve the buffer refusal if provider cleanup fails.
					return $headers;
				}
			}
			return $headers;
		}
		$body      = $download['stream'];
		$remaining = $length;
		while ( $remaining > 0 && ! $body->eof() ) {
			@set_time_limit( 60 );
			$chunk = $body->read( min( 1024 * 1024, $remaining ) );
			if ( false === $chunk || '' === $chunk ) {
				break;
			}
			$remaining -= strlen( $chunk );
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- These are byte-exact private download bytes; escaping would corrupt binary content. The response is guarded by private, no-store, nosniff headers.
			echo $chunk;
			flush();
		}
		if ( $remaining > 0 ) {
			error_log( 'Free Library: Google Drive stream ended before the advertised content length.' );
		}
		exit;
	}

	/**
	 * Admit the provider stream only when response metadata matches the requested range.
	 *
	 * @param mixed                               $response Raw provider response.
	 * @param array{start:int,end:int,status:int} $range Parsed byte range.
	 * @param int                                 $size Exact provider object size.
	 * @return true|WP_Error Accepted stream response or a finite refusal.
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
		$provider_length = (int) ( $response['content_length'] ?? 0 );
		if ( $provider_length > 0 && $provider_length !== $expected_length ) {
			return new WP_Error( 'gdrive_stream_length_mismatch', __( 'Google Drive returned an unexpected content length.', 'free-library' ), array( 'status' => 502 ) );
		}

		if ( 206 === $expected_status ) {
			$provider_range = trim( (string) ( $response['content_range'] ?? '' ) );
			if ( ! preg_match( '/^bytes\s+(\d+)-(\d+)\/(\d+)$/i', $provider_range, $matches )
				|| (int) $matches[1] !== (int) $range['start']
				|| (int) $matches[2] !== (int) $range['end']
				|| (int) $matches[3] !== (int) $size ) {
				return new WP_Error( 'gdrive_content_range_mismatch', __( 'Google Drive returned an unexpected byte range.', 'free-library' ), array( 'status' => 502 ) );
			}
		}

		return true;
	}

	/**
	 * Parse one byte range into its exact response offsets.
	 *
	 * @param mixed $header Raw request range header.
	 * @param int   $size Current native or provider size.
	 * @return array{start:int,end:int,status:int}|WP_Error Parsed range or a finite refusal.
	 */
	private function parse_single_range( $header, $size ) {
		$end = max( 0, (int) $size - 1 );
		if ( '' === trim( (string) $header ) ) {
			return array(
				'start'  => 0,
				'end'    => $end,
				'status' => 200,
			);
		}
		$header = sanitize_text_field( wp_unslash( $header ) );
		if ( strpos( $header, ',' ) !== false || ! preg_match( '/^bytes=(\d*)-(\d*)$/', $header, $matches ) || ( '' === $matches[1] && '' === $matches[2] ) ) {
			return new WP_Error( 'invalid_range', 'Only one byte range is supported.', array( 'status' => 416 ) );
		}
		if ( '' === $matches[1] ) {
			$suffix = (int) $matches[2];
			if ( $suffix < 1 ) {
				return new WP_Error( 'invalid_range', 'Invalid suffix byte range.', array( 'status' => 416 ) );
			}
			$start = max( 0, $size - $suffix );
		} else {
			$start = (int) $matches[1];
		}
		if ( '' !== $matches[1] && '' !== $matches[2] ) {
			$end = min( (int) $matches[2], $end );
		}
		if ( $start > $end || $start >= $size ) {
			return new WP_Error( 'invalid_range', 'Requested range is not satisfiable.', array( 'status' => 416 ) );
		}
		return array(
			'start'  => $start,
			'end'    => $end,
			'status' => 206,
		);
	}

	/**
	 * Send an unsatisfied range only after private headers are ready.
	 *
	 * @param int $size Current native or provider size.
	 * @return WP_Error Buffer refusal; a normal range error terminates.
	 */
	private function send_range_error( $size ) {
		$headers = $this->send_private_download_headers();
		if ( is_wp_error( $headers ) ) {
			return $headers;
		}
		status_header( 416 );
		header( 'Accept-Ranges: bytes' );
		header( 'Content-Range: bytes */' . (int) $size );
		exit;
	}

	/**
	 * Select a safe MIME value from the current version row and filename.
	 *
	 * @param mixed  $version Current raw version record.
	 * @param string $filename Sanitized download filename.
	 * @return string Safe content type.
	 */
	private function get_version_content_type( $version, $filename ) {
		$declared = strtolower( (string) ( $version->file_type ?? '' ) );
		if ( 'text/vtt' === $declared || preg_match( '/\.vtt$/i', $filename ) ) {
			return 'text/vtt; charset=UTF-8';
		}
		if ( in_array( $declared, array( 'mp4', 'video/mp4' ), true ) || preg_match( '/\.mp4$/i', $filename ) ) {
			return 'video/mp4';
		}
		$filetype = wp_check_filetype( $filename );
		if ( ! empty( $filetype['type'] ) ) {
			return $filetype['type'];
		}
		// WordPress knows no e-book types.
		$format = Free_Library_Document_Files::format_of( $declared, $filename );
		return null === $format ? 'application/octet-stream' : Free_Library_Document_Files::MEDIA_TYPES[ $format ];
	}

	/**
	 * Select a safe provider MIME while retaining the record/filename fallback.
	 *
	 * @param string $drive_mime Provider-declared MIME value.
	 * @param string $fallback Current record's safe fallback MIME.
	 * @param string $filename Sanitized download filename.
	 * @param string $file_type Current record's file type.
	 * @return string Safe content type.
	 */
	private function get_drive_content_type( $drive_mime, $fallback, $filename, $file_type ) {
		$content_type = $this->normalize_download_content_type( $drive_mime, $fallback );
		if ( preg_match( '/\.vtt$/i', $filename ) || 'text/vtt' === strtolower( $file_type ) ) {
			return 'text/vtt; charset=UTF-8';
		}

		return $content_type;
	}

	/**
	 * Allow only the fixed product delivery MIME set suitable for inline delivery.
	 *
	 * This policy is deliberately independent of WordPress upload permissions and viewer capability.
	 *
	 * @param mixed $content_type Proposed content type.
	 * @param mixed $fallback Proposed fallback content type.
	 * @return string Admitted content type or the fixed binary fallback.
	 */
	private function normalize_download_content_type( $content_type, $fallback = 'application/octet-stream' ) {
		$allowed = array(
			'application/octet-stream',
			'application/pdf',
			'application/epub+zip',
			'application/cdfv2',
			'application/msword',
			'application/ogg',
			'application/rtf',
			// FictionBook is XML, which a browser may render, so it stays a plain binary.
			'application/vnd.amazon.mobi8-ebook',
			'application/vnd.comicbook+zip',
			'application/vnd.comicbook-rar',
			'application/x-mobipocket-ebook',
			'image/vnd.djvu',
			'application/vnd.ms-powerpoint',
			'application/vnd.oasis.opendocument.text',
			'application/vnd.openxmlformats-officedocument.presentationml.presentation',
			'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
			'application/x-subrip',
			'application/x-ole-storage',
			'application/zip',
			'application/x-zip-compressed',
			'audio/flac',
			'audio/mpeg',
			'audio/mp4',
			'audio/ogg',
			'audio/x-m4a',
			'audio/x-wav',
			'audio/wav',
			'audio/webm',
			'image/avif',
			'image/bmp',
			'image/gif',
			'image/jpeg',
			'image/png',
			'image/webp',
			'text/csv',
			'text/plain',
			'text/rtf',
			'text/vtt',
			'video/avi',
			'video/mp4',
			'video/mpeg',
			'video/ogg',
			'video/quicktime',
			'video/webm',
			'video/x-m4v',
			'video/x-matroska',
			'video/x-ms-wmv',
			'video/x-msvideo',
			'video/3gpp',
			'video/3gpp2',
		);

		$normalized = $this->normalize_download_mime_value( $content_type );
		if ( in_array( $normalized, $allowed, true ) ) {
			return 'text/vtt' === $normalized ? 'text/vtt; charset=UTF-8' : $normalized;
		}

		$fallback_normalized = $this->normalize_download_mime_value( $fallback );
		if ( in_array( $fallback_normalized, $allowed, true ) ) {
			return 'text/vtt' === $fallback_normalized ? 'text/vtt; charset=UTF-8' : $fallback_normalized;
		}

		return 'application/octet-stream';
	}

	/**
	 * Return a lower-case MIME token (or the Library's forced VTT value) without parameters or controls.
	 *
	 * @param mixed $value Raw candidate MIME value.
	 * @return string Normalized MIME token or an empty string.
	 */
	private function normalize_download_mime_value( $value ) {
		$value = strtolower( trim( (string) $value ) );
		if ( false !== strpbrk( $value, "\r\n" ) ) {
			return '';
		}
		if ( 'text/vtt; charset=utf-8' === $value ) {
			return 'text/vtt';
		}
		if ( ! preg_match( '/^[a-z0-9!#$&^_.+\-]+\/[a-z0-9!#$&^_.+\-]+$/', $value ) ) {
			return '';
		}

		return $value;
	}

	/**
	 * Prepare binary metadata only after the output buffers are cleared.
	 *
	 * @param mixed $content_type Proposed media type before normalization.
	 * @param mixed $filename Proposed download filename.
	 * @param mixed $length Proposed length before existing integer coercion.
	 * @param mixed $status Current response status.
	 * @param mixed $start Current range start.
	 * @param mixed $end Current range end.
	 * @param mixed $size Current native or provider size.
	 * @return true|WP_Error True when ready, otherwise a finite buffer refusal.
	 */
	private function send_download_headers( $content_type, $filename, $length, $status = 200, $start = 0, $end = 0, $size = 0 ) {
		$headers = $this->send_private_download_headers();
		if ( is_wp_error( $headers ) ) {
			return $headers;
		}
		status_header( $status );
		header( 'Content-Type: ' . $this->normalize_download_content_type( $content_type ) );
		header( 'Content-Disposition: ' . $this->download_disposition( $filename ) );
		header( 'Content-Length: ' . (int) $length );
		header( 'Accept-Ranges: ' . ( 206 === $status || $size > 0 ? 'bytes' : 'none' ) );
		if ( 206 === $status ) {
			header( 'Content-Range: bytes ' . $start . '-' . $end . '/' . $size );
		}
		return true;
	}

	/**
	 * Construct the existing safe inline or attachment content disposition.
	 *
	 * @param mixed $filename Proposed download filename.
	 * @return string Content-Disposition value.
	 */
	private function download_disposition( $filename ) {
		if ( class_exists( 'Free_Library_Item_File_Service' ) ) {
			return Free_Library_Item_File_Service::download_disposition( (string) $filename, (bool) $this->download_inline );
		}
		$fallback = preg_replace( '/[^\x20-\x7E]/', '_', (string) $filename );
		$fallback = trim( (string) $fallback );
		if ( '' === $fallback ) {
			$fallback = 'download';
		}
		return ( $this->download_inline ? 'inline' : 'attachment' ) . '; filename="' . $fallback . '"; filename*=UTF-8\'\'' . rawurlencode( (string) $filename );
	}

	/**
	 * Clear output buffers before preparing private download headers.
	 *
	 * @return true|WP_Error True when ready, otherwise a finite buffer refusal.
	 */
	private function send_private_download_headers() {
		while ( ob_get_level() > 0 ) {
			if ( false === @ob_end_clean() ) {
				nocache_headers();
				header( 'Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0' );
				status_header( 500 );
				return new WP_Error( 'media_output_buffer_unavailable', __( 'The media could not be delivered.', 'free-library' ), array( 'status' => 500 ) );
			}
		}

		nocache_headers();
		header( 'Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0' );
		header( 'Pragma: no-cache' );
		header( 'Referrer-Policy: no-referrer' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Robots-Tag: noindex, nofollow', false );
		return true;
	}

	/**
	 * The signed-in member behind a download opened in the browser, or null.
	 *
	 * A link, a video or a caption track sends the session cookie but no REST nonce, so WordPress
	 * treats the request as anonymous and a members-only file would depend on the short-lived
	 * capability in its address. For a read-only request, take the member from that cookie, as
	 * the host's media routes do, and let the caller decide as them under the current policy.
	 * Requests that already carry a user (a nonce, an application password) or an agent's
	 * delegation keep their own principal.
	 *
	 * The cookie counts only for the site's own pages and for a page the member opens from
	 * elsewhere (a link in an email: a top-level navigation). A script, an embed or a frame on
	 * another site sends `Sec-Fetch-Site: cross-site` (or `same-site`) without that, and it must not
	 * learn from the answer what a member may open: WordPress returns a refusal with its CORS
	 * headers, and a frame shows whether a page loaded. A browser too old to send fetch metadata is
	 * taken at its word.
	 *
	 * @param WP_REST_Request $request Download request.
	 * @return int|null The member's user ID, or null.
	 */
	private function browser_session_principal( $request ): ?int {
		if ( $this->reading_app
			|| 0 !== get_current_user_id()
			|| ! function_exists( 'wp_validate_auth_cookie' )
			|| ! in_array( strtoupper( (string) $request->get_method() ), array( 'GET', 'HEAD' ), true ) ) {
			return null;
		}
		$fetch_site = strtolower( trim( (string) $request->get_header( 'sec_fetch_site' ) ) );
		$opened     = 'navigate' === strtolower( trim( (string) $request->get_header( 'sec_fetch_mode' ) ) )
			&& 'document' === strtolower( trim( (string) $request->get_header( 'sec_fetch_dest' ) ) );
		if ( '' !== $fetch_site && ! in_array( $fetch_site, array( 'same-origin', 'none' ), true ) && ! $opened ) {
			return null;
		}
		try {
			if ( class_exists( 'Free_Library_OAuth_Context' ) && null !== Free_Library_OAuth_Context::current() ) {
				return null;
			}
		} catch ( Throwable ) {
			// An agent context that cannot be read is no proof that a browser is asking.
			return null;
		}
		$user_id = (int) wp_validate_auth_cookie( '', 'logged_in' );
		return $user_id > 0 ? $user_id : null;
	}

	/**
	 * Allow a fresh download address only to a signed-in reader who may download the file now.
	 *
	 * The download link on a page carries a media capability that expires after a few minutes,
	 * and a link opened in the browser sends no REST nonce, so a member who clicks it later is
	 * refused. The application asks here (with its nonce) for a new address. The decision is the
	 * download's own, made for the current reader without a capability; a visitor needs none,
	 * since public files download without one.
	 *
	 * @param WP_REST_Request $request Native REST request.
	 * @return bool Whether a fresh address may be issued.
	 */
	public function check_download_link_permissions( $request ) {
		if ( ! is_user_logged_in() || '' !== trim( (string) $request->get_param( 'media_cap' ) ) || null !== $request->get_param( 'lms_course_id' ) ) {
			return false;
		}
		return true === $this->check_download_permissions( $request );
	}

	/**
	 * Issue a fresh download address for one item, retained translation or version.
	 *
	 * @param WP_REST_Request $request Native REST request.
	 * @return WP_REST_Response|WP_Error The address, or a finite refusal.
	 */
	public function get_download_link( $request ) {
		$type   = (string) $request['type'];
		$id     = (int) $request['id'];
		$record = $this->get_download_version( $request );
		if ( is_wp_error( $record ) ) {
			return $record;
		}
		$context = Free_Library_Download_Read_Context::capture();
		$item    = is_wp_error( $context ) ? $context : $context->read_item( (int) ( $record->item_id ?? 0 ) );
		if ( is_wp_error( $item ) ) {
			return $item;
		}
		$share_token = function_exists( 'free_library_get_request_share_token' ) ? free_library_get_request_share_token( $request ) : '';
		$capability  = class_exists( 'Free_Library_Media_Capability' ) ? Free_Library_Media_Capability::issue( $item, 'download', $type, $id, 0, null, $share_token ) : null;
		if ( ! is_string( $capability ) || '' === $capability ) {
			return new WP_Error( 'download_link_unavailable', __( 'The download could not be prepared. Please try again.', 'free-library' ), array( 'status' => 503 ) );
		}
		$response = new WP_REST_Response(
			array(
				'url' => add_query_arg(
					array(
						'inline'    => 1,
						'media_cap' => $capability,
					),
					rest_url( "free-library/v1/downloads/{$type}/{$id}" )
				),
			),
			200
		);
		$response->header( 'Cache-Control', 'private, no-store' );
		return $response;
	}

	/**
	 * Check current policy and exact-version authority for a media download.
	 *
	 * @param WP_REST_Request $request Native REST permission request.
	 * @return bool Whether the current request may download the selected media.
	 */
	public function check_download_permissions( $request ) {
		$item_id        = ( 'item' === $request['type'] ) ? (int) $request['id'] : 0;
		$translation_id = ( 'translation' === $request['type'] ) ? (int) $request['id'] : 0;
		$version_id     = ( 'version' === $request['type'] ) ? (int) $request['id'] : 0;

		// LMS-scoped requests use exact version authority and Library readiness.
		$lms_course_id = (int) $request->get_param( 'lms_course_id' );
		if ( $version_id && $lms_course_id > 0 ) {
			$user_id          = get_current_user_id();
			$delegated_actor  = null;
			$media_capability = trim( (string) $request->get_param( 'media_cap' ) );
			if ( class_exists( 'Free_Library_Media_Capability' ) && Free_Library_Media_Capability::requires_delegation( $media_capability ) ) {
				$authority = Free_Library_Media_Capability::verify_working_authority( $media_capability, $version_id, $lms_course_id, $request->get_param( 'view' ) );
				if ( null === $authority ) {
					$record = $this->get_download_version( $request );
					if ( is_wp_error( $record ) ) {
						return false;
					}
					global $wpdb;
					$cap_items = Free_Library_Database::instance()->get_table_name( 'items' );
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Reprove the exact current item for a delegated asset; cached authority is insufficient.
					$cap_item = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $cap_items, (int) $record->item_id ) );
					if ( ! $cap_item || ! empty( $wpdb->last_error ) ) {
						return false;
					}
					$authority = Free_Library_Media_Capability::verify_authority( $media_capability, $cap_item, 'download', 'version', $version_id );
				}
				if ( null === $authority ) {
					return false;
				}
				if ( $authority['oauth'] ) {
					$user_id         = $authority['actor_id'];
					$delegated_actor = $user_id;
				}
			}
			$view = $request->get_param( 'view' );
			if ( 'working_draft' === $view ) {
				return $this->can_access_current_lms_version( $lms_course_id, $version_id, $user_id, true, $delegated_actor );
			}
			if ( null !== $view && '' !== $view ) {
				return false;
			}
			if ( $this->can_access_current_lms_version( $lms_course_id, $version_id, $user_id, false, $delegated_actor ) ) {
				return true;
			}
			if ( ! class_exists( 'Free_Library_LMS_Adapter' ) ) {
				return false;
			}
			try {
				$authority = Free_Library_LMS_Adapter::authorize_published_media_read( $lms_course_id, $version_id, $user_id );
			} catch ( Throwable $error ) {
				return false;
			}
			return $this->lms_version_authority_is_ready( $authority, $lms_course_id, $version_id, $delegated_actor );
		}

		if ( ! $item_id && ! $translation_id && ! $version_id ) {
			return false;
		}

		$context = Free_Library_Download_Read_Context::capture();
		if ( is_wp_error( $context ) ) {
			return false;
		}

		if ( $translation_id ) {
			if ( null !== $context->guard() ) {
				return false;
			}
			$translation = $this->get_translation_download_record( $translation_id );
			if ( null !== $context->guard() || is_wp_error( $translation ) ) {
				return false;
			}
			$item_id = (int) $translation->item_id;
		} elseif ( $version_id ) {
			$version = $context->read_version_identity( $version_id );
			if ( is_wp_error( $version ) ) {
				return false;
			}
			$item_id = (int) $version->item_id;
		}

		if ( ! $item_id ) {
			return false;
		}

		$item = $context->read_item( $item_id );
		if ( is_wp_error( $item ) || null !== $context->guard() ) {
			return false;
		}

		$media_capability = trim( (string) $request->get_param( 'media_cap' ) );
		if ( null !== $context->guard() ) {
			return false;
		}
		$capability_authority =
			class_exists( 'Free_Library_Media_Capability' )
			? Free_Library_Media_Capability::verify_authority(
				$media_capability,
				$item,
				'download',
				(string) $request['type'],
				(int) $request['id']
			) : null;
		if ( null !== $context->guard() ) {
			return false;
		}
		$has_capability = null !== $capability_authority;
		if ( ! $has_capability && class_exists( 'Free_Library_Media_Capability' ) && Free_Library_Media_Capability::requires_delegation( $media_capability ) ) {
			return false;
		}
		if ( null !== $context->guard() ) {
			return false;
		}
		// An agent's delegation names its member; otherwise the browser session may (below).
		$delegated = ! empty( $capability_authority['oauth'] );
		$principal = $delegated ? $capability_authority['actor_id'] : null;
		if ( null === $principal ) {
			// A link or a video opened in the browser sends the member's session cookie but no REST
			// nonce, so WordPress handles it as anonymous: decide for that member instead, exactly as
			// for the same member's request with a nonce.
			$principal = $this->browser_session_principal( $request );
		}
		if ( null !== $context->guard() ) {
			return false;
		}
		$projection = Free_Library_LMS_Projection_Classifier::classify( $item );
		if ( null !== $context->guard() ) {
			return false;
		}
		$requires_current_lms_authority = in_array( $projection['kind'], array( 'owned', 'ambiguous' ), true );
		if ( 'publish' !== $item->status && ! $has_capability && ! Free_Library_Policy_Service::allows_publication_state( $item, $principal ? (int) $principal : (int) get_current_user_id() ) ) {
			return false;
		}
		if ( null !== $context->guard() ) {
			return false;
		}
		if ( $has_capability && ! $requires_current_lms_authority ) {
			return null === $context->guard();
		}
		// An agent may open a course-owned file only as published in the course; a member's own
		// session, like their nonce request, is decided by the course's content access below.
		if ( $delegated && $requires_current_lms_authority ) {
			if ( ! class_exists( 'Free_Library_Version_Navigation_Service' ) || ! class_exists( 'Free_Library_Version_TOC_Service' ) ) {
				return false;
			}
			if ( null !== $context->guard() ) {
				return false;
			}
			$record = $translation_id ? $this->get_translation_download_record( $translation_id )
				: ( $version_id ? $context->read_version( $version_id ) : $context->read_item_version( $item_id ) );
			if ( null !== $context->guard() || is_wp_error( $record ) ) {
				return false;
			}
			$authorized = ( new Free_Library_Version_Navigation_Service() )->authorize_version( (int) $record->id, 0, $principal );
			if ( null !== $context->guard() || is_wp_error( $authorized ) || (int) $authorized->item_id !== $item_id ) {
				return false;
			}
			$record_fingerprint = ( new Free_Library_Version_TOC_Service() )->source_fingerprint( $record );
			if ( null !== $context->guard() ) {
				return false;
			}
			$authorized_fingerprint = ( new Free_Library_Version_TOC_Service() )->source_fingerprint( $authorized );
			if ( null !== $context->guard() || ! hash_equals( $record_fingerprint, $authorized_fingerprint ) ) {
				return false;
			}
		}

		if ( null !== $context->guard() ) {
			return false;
		}
		$share_token = free_library_get_request_share_token( $request );
		if ( null !== $context->guard() ) {
			return false;
		}
		$content_download_decision = Free_Library_Policy_Service::decide_item_content_download( $item, $share_token, $principal );
		return null === $context->guard() && ! empty( $content_download_decision['allowed'] );
	}

	/**
	 * Authorize a working-copy LMS asset without exposing arbitrary Library
	 * versions. The assignment, course, current source reference and ready
	 * canonical Library version must all still exist at request time.
	 *
	 * @param int   $course_id Current LMS course identifier.
	 * @param int   $version_id Exact Library version identifier.
	 * @param mixed $user_id Current or delegated principal value.
	 * @param bool  $preview Whether to request working-preview authority.
	 * @param mixed $principal_id Optional explicitly verified principal value.
	 * @return bool Whether current LMS authority and Library readiness allow access.
	 */
	private function can_access_current_lms_version( $course_id, $version_id, $user_id, $preview = false, $principal_id = null ) {
		if ( $course_id < 1 || $version_id < 1 || ! class_exists( 'Free_Library_LMS_Authoring_Adapter' ) ) {
			return false;
		}
		try {
			if ( $preview ) {
				$authority = Free_Library_LMS_Authoring_Adapter::authorize_working_preview_media_read( $course_id, $version_id, $user_id );
			} else {
				$authority = Free_Library_LMS_Authoring_Adapter::authorize_working_media_read( $course_id, $version_id, $user_id );
			}
		} catch ( Throwable $error ) {
			return false;
		}
		return $this->lms_version_authority_is_ready( $authority, $course_id, $version_id, $principal_id );
	}

	/**
	 * Both authority families independently prove exact Library readiness.
	 *
	 * @param mixed    $authority Normalized authority response.
	 * @param int      $course_id Course identifier.
	 * @param int      $version_id Version identifier.
	 * @param int|null $principal_id Explicit verified actor; current actor otherwise.
	 * @return bool
	 */
	private function lms_version_authority_is_ready( $authority, $course_id, $version_id, $principal_id = null ) {
		if ( ! is_array( $authority )
			|| 'allow' !== ( $authority['decision'] ?? null )
			|| 'gateway' !== ( $authority['source'] ?? null )
			|| 1 !== ( $authority['contract_version'] ?? null )
			|| ( $authority['course_id'] ?? null ) !== $course_id
			|| ( $authority['library_version_id'] ?? null ) !== $version_id ) {
			return false;
		}
		global $wpdb;
		try {
			$versions_table = Free_Library_Database::instance()->get_table_name( 'item_versions' );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Exact Library version readiness must be read afresh after authority; caching could serve unready bytes.
			$version = $wpdb->get_row(
				$wpdb->prepare(
					'SELECT * FROM %i WHERE id = %d',
					$versions_table,
					$version_id
				)
			);
			if ( ! empty( $wpdb->last_error ) || ! is_object( $version ) ) {
				return false;
			}
			$record_id = $version->id ?? null;
			$item_id   = $version->item_id ?? null;
			if ( ( ! is_int( $record_id ) && ( ! is_string( $record_id ) || ! preg_match( '/^[1-9][0-9]*$/', $record_id ) ) )
				|| (int) $record_id !== $version_id
				|| 'ready' !== ( $version->readiness_status ?? null )
				|| ( ! is_int( $item_id ) && ( ! is_string( $item_id ) || ! preg_match( '/^(0|[1-9][0-9]*)$/', $item_id ) ) ) ) {
				return false;
			}
			$item_id = (int) $item_id;
			if ( 0 === $item_id ) {
				$metadata = json_decode( (string) ( $version->source_metadata ?? '' ), true );
				if ( is_array( $metadata ) && array_key_exists( 'lms_resource_copy_claim', $metadata ) ) {
					$actor_id = null === $principal_id ? (int) get_current_user_id() : (int) $principal_id;
					if ( $actor_id < 1 || ! class_exists( 'Free_Library_Course_Resource_Copy_Service' ) ) {
						return false;
					}
					$claim = Free_Library_Course_Resource_Copy_Service::working_claim( $version, $course_id );
					if ( null === $claim ) {
						return false;
					}
					$copy_authority = Free_Library_LMS_Authoring_Adapter::authorize_resource_copy_read( $course_id, $claim['resource_id'], $version_id, $actor_id );
					return 'allow' === ( $copy_authority['decision'] ?? null )
						&& 'gateway' === ( $copy_authority['source'] ?? null ) && 1 === ( $copy_authority['contract_version'] ?? null )
						&& ( $copy_authority['course_id'] ?? null ) === $course_id && ( $copy_authority['resource_id'] ?? null ) === $claim['resource_id']
						&& ( $copy_authority['library_version_id'] ?? null ) === $version_id && empty( $wpdb->last_error );
				}
				return true;
			}

			$items_table = Free_Library_Database::instance()->get_table_name( 'items' );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table identifier is fixed by Free_Library_Database; the ID remains a prepared value.
			$item = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$items_table} WHERE id = %d", $item_id ) );
			if ( ! empty( $wpdb->last_error ) || ! is_object( $item ) ) {
				return false;
			}
			$item_record_id = $item->id ?? null;
			if ( ( ! is_int( $item_record_id ) && ( ! is_string( $item_record_id ) || ! preg_match( '/^[1-9][0-9]*$/', $item_record_id ) ) )
				|| (int) $item_record_id !== $item_id ) {
				return false;
			}

			$projection = Free_Library_LMS_Projection_Classifier::classify( $item );
			if ( in_array( $projection['kind'], array( 'standalone', 'linked' ), true ) ) {
				if ( 'publish' !== ( $item->status ?? null ) || null === Free_Library_Policy_Service::resource_content_access( $item ) ) {
					return false;
				}
				$decision = Free_Library_Policy_Service::decide_item_content_download( $item, '', $principal_id );
				return true === ( $decision['allowed'] ?? null ) && empty( $wpdb->last_error );
			}
			return 'owned' === $projection['kind'];
		} catch ( Throwable $error ) {
			return false;
		}
	}

}

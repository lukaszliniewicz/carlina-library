<?php
/**
 * The file of a version, wherever it is stored.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-free-library-open-handle.php';
require_once __DIR__ . '/class-free-library-open-drive-file.php';

/**
 * Open a file on this server, in the media library, on Google Drive or in a
 * linked source. It checks no rights and sends nothing.
 *
 * The download route and the in-app reader differ in how they find a file and
 * in what they answer when they cannot read it.
 */
final class Free_Library_Stored_File {
	/** Seconds the reader remembers a Drive file's size between range requests. */
	const DRIVE_SIZE_TTL = 300;

	/**
	 * Whether the in-app reader is served.
	 *
	 * @var bool
	 */
	private $reader;

	/**
	 * Service for files that stay in their source; built on first use.
	 *
	 * @var Free_Library_Linked_File_Service|null
	 */
	private $linked_files;

	/**
	 * Bucket storage; built on first use.
	 *
	 * @var Free_Library_Bucket_Storage|null
	 */
	private $bucket;

	/**
	 * Serve one of the two routes.
	 *
	 * @param bool                                  $reader       Whether the in-app reader is served.
	 * @param Free_Library_Linked_File_Service|null $linked_files Service for files that stay in their source.
	 * @param Free_Library_Bucket_Storage|null      $bucket       Bucket storage.
	 */
	public function __construct( bool $reader = false, $linked_files = null, $bucket = null ) {
		$this->reader       = $reader;
		$this->linked_files = $linked_files;
		$this->bucket       = $bucket;
	}

	/**
	 * Open a version's file for sending. The caller closes it.
	 *
	 * @param object $version Version row of one of the four kinds of storage.
	 * @return Free_Library_Open_File|WP_Error
	 */
	public function open( object $version ) {
		if ( 'google_drive' === $version->source_type ) {
			return $this->open_drive( (string) $version->source_value );
		}
		if ( 'source_object' === $version->source_type ) {
			return $this->open_linked( $version );
		}
		if ( self::in_bucket( $version ) ) {
			return $this->bucket()->open( (string) $version->source_value );
		}
		$path = $this->path( $version );
		if ( is_wp_error( $path ) ) {
			return $path;
		}
		$size   = filesize( $path );
		$handle = false === $size ? false : @fopen( $path, 'rb' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Streams a file that may not fit in memory; the refusal is returned.
		return false === $handle ? self::unreadable() : new Free_Library_Open_Handle( $handle, (int) $size );
	}

	/**
	 * Why a file on this server or on Drive cannot be asked for, without reading it.
	 *
	 * @param object $version Version row.
	 */
	public function unreachable( object $version ): ?WP_Error {
		// Whether a bucket answers is found out by reading.
		if ( self::in_bucket( $version ) ) {
			return null;
		}
		$found = 'google_drive' === $version->source_type ? $this->drive() : $this->path( $version );
		return is_wp_error( $found ) ? $found : null;
	}

	/**
	 * The decrypted bytes of an encrypted file on this server or on Drive.
	 *
	 * @param object        $version Version row.
	 * @param int           $maximum Largest file that may be held in memory.
	 * @param callable|null $fits    Told a size and whether the file is already loaded, says whether there is memory for it.
	 * @return string|WP_Error
	 */
	public function contents( object $version, int $maximum, ?callable $fits = null ) {
		$drive = 'google_drive' === $version->source_type;
		if ( $drive ) {
			$encrypted = $this->drive_bytes( (string) $version->source_value, $maximum, $fits );
		} elseif ( self::in_bucket( $version ) ) {
			$encrypted = $this->bucket_bytes( (string) $version->source_value, $maximum, $fits );
		} else {
			$encrypted = $this->path_bytes( $version, $maximum, $fits );
		}
		if ( is_wp_error( $encrypted ) ) {
			return $encrypted;
		}
		/**
		 * The helper is replaceable, so what it returns is checked.
		 *
		 * @var mixed $content
		 */
		$content = free_library_decrypt( $encrypted );
		unset( $encrypted );
		if ( is_wp_error( $content ) ) {
			return $content;
		}
		if ( ! is_string( $content ) ) {
			return $drive
				? new WP_Error( 'gdrive_download_failed', __( 'File is not readable.', 'free-library' ), array( 'status' => 502 ) )
				: self::unreadable();
		}
		return strlen( $content ) > $maximum ? $this->too_large( $maximum, $drive ) : $content;
	}

	/**
	 * Find a file of this server by its stored reference.
	 *
	 * @param string $reference Stored reference.
	 * @return string|WP_Error Readable path, or the refusal.
	 */
	public function server_path( string $reference ) {
		$missing = new WP_Error( 'file_not_found', __( 'File not found.', 'free-library' ), array( 'status' => 404 ) );
		if ( ! $this->reader || Free_Library_Local_Storage::is_protected_reference( $reference ) ) {
			$path = ( new Free_Library_Local_Storage( false ) )->get_path( $reference );
			return $path ? $path : $missing;
		}

		if ( empty( $reference ) || false !== strpos( $reference, '..' ) ) {
			return new WP_Error( 'invalid_file_path', __( 'Invalid file path.', 'free-library' ), array( 'status' => 400 ) );
		}

		// The reader takes other references as paths below the uploads folder.
		$upload_dir = wp_upload_dir( null, false );
		$base_dir   = trailingslashit( wp_normalize_path( $upload_dir['basedir'] ) );
		$real_path  = realpath( wp_normalize_path( $base_dir . ltrim( wp_normalize_path( $reference ), '/' ) ) );
		$real_base  = realpath( $base_dir );

		if ( ! $real_path || ! $real_base || 0 !== strpos( wp_normalize_path( $real_path ), trailingslashit( wp_normalize_path( $real_base ) ) ) ) {
			return $missing;
		}
		if ( ! is_file( $real_path ) || ! is_readable( $real_path ) ) {
			return new WP_Error( 'file_not_readable', __( 'File is not readable.', 'free-library' ), array( 'status' => 404 ) );
		}

		return $real_path;
	}

	/**
	 * Where the file of a server or media-library version is.
	 *
	 * @param object $version Version row.
	 * @return string|WP_Error
	 */
	private function path( object $version ) {
		if ( 'media_library_id' !== $version->source_type ) {
			return $this->server_path( (string) $version->source_value );
		}
		$path  = get_attached_file( (int) $version->source_value );
		$there = $path && ( $this->reader ? file_exists( $path ) && is_file( $path ) : is_readable( $path ) );
		return $there ? $path : new WP_Error( 'file_not_found', __( 'File not found.', 'free-library' ), array( 'status' => 404 ) );
	}

	/**
	 * The Drive API, when it is connected.
	 *
	 * @return Free_Library_Google_Drive_API|WP_Error
	 */
	private function drive() {
		$api = Free_Library_Google_Drive_API::instance();
		return $api->is_authorized() ? $api : new WP_Error( 'gdrive_not_configured', __( 'Google Drive API is not configured.', 'free-library' ), array( 'status' => 500 ) );
	}

	/**
	 * Ask Drive about a file.
	 *
	 * @param Free_Library_Google_Drive_API $api     Authorized Drive API.
	 * @param string                        $file_id Drive's ID of the file.
	 * @param string                        $fields  Fields to ask for.
	 * @return object|WP_Error Drive's details, with a size of at least one byte.
	 */
	private function drive_details( $api, string $file_id, string $fields ) {
		$details = $api->get_file_details( $file_id, $fields );
		if ( is_wp_error( $details ) ) {
			return $details;
		}
		if ( ! is_object( $details ) || ! method_exists( $details, 'getSize' ) || (int) $details->getSize() < 1 ) {
			return new WP_Error( 'gdrive_size_unavailable', __( 'Google Drive did not return a file size.', 'free-library' ), array( 'status' => 502 ) );
		}
		return $details;
	}

	/**
	 * Open a Drive file, reading nothing of it yet.
	 *
	 * A download asks Drive for size and media type each time. The reader needs
	 * the size only and remembers it, so that a range costs no extra call.
	 *
	 * @param string $file_id Drive's ID of the file.
	 * @return Free_Library_Open_Drive_File|WP_Error
	 */
	private function open_drive( string $file_id ) {
		if ( $this->reader ) {
			if ( function_exists( 'set_time_limit' ) ) {
				// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Some hosts forbid it; a long stream must not run out of time.
				@set_time_limit( 0 );
			}
		}
		$api = $this->drive();
		if ( is_wp_error( $api ) ) {
			return $api;
		}
		if ( ! $this->reader ) {
			$details = $this->drive_details( $api, $file_id, 'id,name,mimeType,size' );
			return is_wp_error( $details )
				? $details
				: new Free_Library_Open_Drive_File( $api, $file_id, (int) $details->getSize(), false, (string) $details->getMimeType() );
		}

		// Named by a digest, never by the provider ID.
		$remembered = 'free_library_drive_size_' . substr( hash( 'sha256', $file_id ), 0, 32 );
		$size       = $this->reader_drive_size( $api, $file_id, $remembered );
		return is_wp_error( $size ) ? $size : new Free_Library_Open_Drive_File( $api, $file_id, $size, true, '', $remembered );
	}

	/**
	 * A Drive file's size as the reader remembers it, or as Drive gives it now.
	 *
	 * @param Free_Library_Google_Drive_API $api        Authorized Drive API.
	 * @param string                        $file_id    Drive's ID of the file.
	 * @param string                        $remembered Transient name.
	 * @return int|WP_Error
	 */
	private function reader_drive_size( $api, string $file_id, string $remembered ) {
		$cached = get_transient( $remembered );
		// The options table returns the stored integer as a decimal string.
		if ( ( is_int( $cached ) && $cached > 0 ) || ( is_string( $cached ) && preg_match( '/^[1-9][0-9]{0,17}$/D', $cached ) ) ) {
			return (int) $cached;
		}
		$details = $this->drive_details( $api, $file_id, 'size' );
		if ( is_wp_error( $details ) ) {
			return $details;
		}
		$size = (int) $details->getSize();
		set_transient( $remembered, $size, self::DRIVE_SIZE_TTL );

		return $size;
	}

	/**
	 * Open a file that stays in its source.
	 *
	 * @param object $version Version row.
	 * @return Free_Library_Open_File|WP_Error
	 */
	private function open_linked( object $version ) {
		if ( null === $this->linked_files ) {
			$this->linked_files = new Free_Library_Linked_File_Service();
		}
		$opened = $this->linked_files->open( $version );
		return 'ok' === $opened['state'] ? $opened['file'] : Free_Library_Linked_File_Service::refusal( $opened['state'], $opened['retry_after'] );
	}

	/**
	 * All bytes of a file on this server, unchanged while they were read.
	 *
	 * @param object        $version Version row.
	 * @param int           $maximum Largest file that may be held in memory.
	 * @param callable|null $fits    Whether there is memory for a size.
	 * @return string|WP_Error
	 */
	private function path_bytes( object $version, int $maximum, ?callable $fits ) {
		$path = $this->path( $version );
		if ( is_wp_error( $path ) ) {
			return $path;
		}
		$handle = @fopen( $path, 'rb' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Bounded read; the refusal is returned.
		if ( false === $handle ) {
			return self::unreadable();
		}
		$stat  = fstat( $handle );
		$size  = false === $stat ? -1 : (int) $stat['size'];
		$bytes = false;
		$after = false;
		if ( $size >= 0 && $size <= $maximum && ( null === $fits || $fits( $size, false ) ) ) {
			// One byte more than the size shows a file that grew, within the size already admitted.
			$bytes = stream_get_contents( $handle, $size + 1 );
			$after = fstat( $handle );
		}
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the read handle.

		if ( $size < 0 ) {
			return self::unreadable();
		}
		if ( false === $after || ( is_string( $bytes ) && strlen( $bytes ) > $maximum ) ) {
			return $this->too_large( $maximum, false );
		}
		if ( false === $bytes || strlen( $bytes ) !== $size || (int) $after['size'] !== $size ) {
			return self::unreadable();
		}
		return null === $fits || $fits( $size, true ) ? $bytes : $this->too_large( $maximum, false );
	}

	/**
	 * All bytes of a Drive file.
	 *
	 * @param string        $file_id Drive's ID of the file.
	 * @param int           $maximum Largest file that may be held in memory.
	 * @param callable|null $fits    Whether there is memory for a size.
	 * @return string|WP_Error
	 */
	private function drive_bytes( string $file_id, int $maximum, ?callable $fits ) {
		$api = $this->drive();
		if ( is_wp_error( $api ) ) {
			return $api;
		}
		$details = $this->drive_details( $api, $file_id, 'size' );
		if ( is_wp_error( $details ) ) {
			return $details;
		}
		$size = (int) $details->getSize();
		if ( $size > $maximum || ( null !== $fits && ! $fits( $size, false ) ) ) {
			return $this->too_large( $maximum, true );
		}
		$file  = new Free_Library_Open_Drive_File( $api, $file_id, $size, $this->reader );
		// The download reads up to its limit; the reader, one byte past the size.
		$bytes = $file->whole( 1 + ( $this->reader ? $size : $maximum ) );
		$file->close();
		if ( is_wp_error( $bytes ) ) {
			return $bytes;
		}
		if ( strlen( $bytes ) > $maximum ) {
			return $this->too_large( $maximum, true );
		}
		return null === $fits || $fits( $size, true ) ? $bytes : $this->too_large( $maximum, true );
	}

	/**
	 * Whether a version's file is in the bucket.
	 *
	 * @param object $version Version row.
	 */
	private static function in_bucket( object $version ): bool {
		return 'local_file' === $version->source_type && str_starts_with( (string) $version->source_value, 'bucket://' );
	}

	/** The bucket storage. */
	private function bucket(): Free_Library_Bucket_Storage {
		if ( null === $this->bucket ) {
			$this->bucket = new Free_Library_Bucket_Storage();
		}
		return $this->bucket;
	}

	/**
	 * All bytes of a file in the bucket.
	 *
	 * @param string        $reference Reference.
	 * @param int           $maximum   Largest file that may be held in memory.
	 * @param callable|null $fits      Whether there is memory for a size.
	 * @return string|WP_Error
	 */
	private function bucket_bytes( string $reference, int $maximum, ?callable $fits ) {
		$file = $this->bucket()->open( $reference );
		if ( is_wp_error( $file ) ) {
			return $file;
		}
		$size = $file->size();
		$file->close();
		if ( $size > $maximum || ( null !== $fits && ! $fits( $size, false ) ) ) {
			return $this->too_large( $maximum, false );
		}
		$bytes = $this->bucket()->read( $reference, 0, $size );
		if ( is_wp_error( $bytes ) ) {
			return $bytes;
		}
		// Another length than was said: the file changed, or the bucket stopped.
		if ( strlen( $bytes ) !== $size ) {
			return Free_Library_Linked_File_Service::refusal( 'unavailable' );
		}
		return null === $fits || $fits( $size, true ) ? $bytes : $this->too_large( $maximum, false );
	}

	/**
	 * The refusal for a file too large to hold in memory.
	 *
	 * @param int  $maximum Largest size admitted.
	 * @param bool $drive   Whether the file is on Drive.
	 */
	private function too_large( int $maximum, bool $drive ): WP_Error {
		$data = array(
			'status'        => 413,
			'maximum_bytes' => $maximum,
		);
		if ( ! $this->reader ) {
			return new WP_Error( 'download_buffer_limit', __( 'This encrypted file is too large to download safely.', 'free-library' ), $data );
		}
		$message = $drive
			? __( 'This Google Drive file is too large for the in-app reader.', 'free-library' )
			: __( 'This protected file is too large for the in-app reader.', 'free-library' );
		return new WP_Error( 'reader_buffer_limit', $message, $data );
	}

	/** The refusal for a file that is there and cannot be read. */
	private static function unreadable(): WP_Error {
		return new WP_Error( 'file_not_readable', __( 'File is not readable.', 'free-library' ), array( 'status' => 500 ) );
	}
}

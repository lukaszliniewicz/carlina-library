<?php
/**
 * Google Drive file, stream and private archive integration.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

if ( ! class_exists( 'Free_Library_Google_Authorization' ) ) {
	require_once __DIR__ . '/class-free-library-google-authorization.php';
}

require_once __DIR__ . '/class-free-library-google-oauth-credentials.php';

/**
 * Coordinate Drive authorization and file operations.
 *
 * google/apiclient stays a required Composer dependency because the packaged
 * release builds production dependencies and organisation installations use Drive;
 * moving it to "suggest" would drop the SDK from that package. Every Google
 * use is still optional at runtime: the plugin loads without the SDK and each
 * provider path checks for the client classes before use.
 */
class Free_Library_Google_Drive_API extends Free_Library_Google_Authorization {

	/**
	 * Lazy API singleton.
	 *
	 * @var self|null
	 */
	private static $_instance = null;

	/**
	 * Return the cached API without initializing its client.
	 *
	 * @return self Lazy API singleton.
	 */
	public static function instance() {
		if ( is_null( self::$_instance ) ) {
			self::$_instance = new self();
		}
		return self::$_instance;
	}

	/**
	 * Keep SDK initialization and refresh lazy.
	 */
	private function __construct() {
		// Client creation and token refresh are deliberately lazy. Constructing
		// the singleton must never perform remote I/O during page bootstrap.
	}

	/**
	 * Return the OAuth service selector for Drive.
	 *
	 * @return string 'drive'.
	 */
	protected function authorization_service(): string {
		return 'drive';
	}

	/**
	 * Return the Drive SDK scope.
	 *
	 * @return string Drive scope.
	 */
	protected function authorization_scopes() {
		return Google_Service_Drive::DRIVE;
	}

	/**
	 * Return Drive-specific OAuth option and message labels.
	 *
	 * @return array<string,string> Drive labels.
	 */
	protected function authorization_messages(): array {
		return array(
			'refresh_option'          => 'free_library_google_drive_refresh_token',
			'library_unavailable'     => 'Google API client library is unavailable.',
			'credentials_missing'     => 'Google Drive OAuth credentials are missing.',
			'different_client'        => 'Google Drive authorization belongs to a different OAuth client. Please reconnect Google Drive.',
			'expired'                 => 'Google Drive authorization expired. Please reconnect Google Drive.',
			'unavailable'             => 'Google Drive authorization is not available. Please reconnect Google Drive in Free Library settings.',
			'client_unavailable'      => 'Google Drive client is not available.',
			'client_required'         => 'Google Drive authorization is temporarily unavailable. Please retry shortly.',
			'refresh_not_authorized'  => 'Google Drive is not authorized.',
			'refresh_in_progress'     => 'Google Drive authorization is being refreshed. Please retry shortly.',
			'state_changed'           => __( 'Google Drive authorization changed during refresh. Please retry.', 'free-library' ),
			'token_error_fallback'    => 'Unknown Google Drive token refresh error.',
		);
	}

	/**
	 * Read the Drive refresh token with its literal option owner.
	 *
	 * @return mixed Stored option value.
	 */
	protected function get_stored_refresh_token() {
		return get_option( 'free_library_google_drive_refresh_token' );
	}

	/**
	 * Persist the Drive refresh token with its literal option owner.
	 *
	 * @param string $token Refresh token.
	 * @return void
	 */
	protected function update_stored_refresh_token( string $token ): void {
		update_option( 'free_library_google_drive_refresh_token', $token, false );
	}

	/**
	 * Read Drive file details.
	 *
	 * @param mixed $file_id Drive file identifier.
	 * @param mixed $fields Requested provider fields.
	 * @param mixed $not_found Receives whether the provider returned 404.
	 * @return mixed
	 */
	public function get_file_details( $file_id, $fields = 'webContentLink,mimeType,thumbnailLink', &$not_found = null ) {
		$not_found = false;
		if ( ! $this->is_authorized() ) {
			return new WP_Error( 'not_authorized', 'Google Drive is not authorized.' );
		}

		try {
			$client  = $this->require_client();
			if ( is_wp_error( $client ) ) {
				return $client;
			}
			$service = new Google_Service_Drive( $client );
			$file    = $service->files->get( $file_id, array( 'fields' => $fields ) );
			return $file;
		} catch ( Throwable $e ) {
			// Distinguish a deleted object (safe to release/recreate a
			// reservation) from any other failure (fail closed, never assume
			// absence and duplicate the object).
			$not_found = ( 404 === (int) $e->getCode() );
			error_log( 'Free Library GDrive Get File Details Error: ' . $e->getMessage() );
			return new WP_Error( 'get_details_failed', $e->getMessage() );
		}
	}

	/**
	 * Where Google Drive shows a file to people who may open it there.
	 *
	 * @param string $file_id Drive file identifier.
	 */
	public static function page_address( string $file_id ): string {
		return 'https://drive.google.com/file/d/' . rawurlencode( $file_id ) . '/view';
	}

	/**
	 * Read the existing unbounded file content response.
	 *
	 * @param mixed $file_id Drive file identifier.
	 * @return mixed
	 */
	public function download_file_content( $file_id ) {
		if ( ! $this->is_authorized() ) {
			return new WP_Error( 'not_authorized', 'Google Drive is not authorized.' );
		}
		try {
			$client   = $this->require_client();
			if ( is_wp_error( $client ) ) {
				return $client;
			}
			$service  = new Google_Service_Drive( $client );
			$response = $service->files->get( $file_id, array( 'alt' => 'media' ) );
			// The response body is the file content.
			return $response->getBody()->getContents();
		} catch ( Throwable $e ) {
			error_log( 'Free Library GDrive Download File Content Error: ' . $e->getMessage() );
			return new WP_Error( 'download_failed', $e->getMessage() );
		}
	}

	/**
	 * Download a Drive file with checked destination completion.
	 *
	 * This API has no size ceiling. Callers own their temporary path and cleanup;
	 * failed transfers retain any partial file rather than deleting caller data.
	 *
	 * @param mixed $file_id Drive file identifier.
	 * @param mixed $path Destination path.
	 * @return bool|WP_Error Completion result, admitted explicitly by the caller.
	 */
	public function download_file_to_path( $file_id, $path ) {
		if ( ! $this->is_authorized() ) {
			return new WP_Error( 'not_authorized', 'Google Drive is not authorized.' );
		}
		$handle = null;
		try {
			if ( ! is_string( $path ) || '' === $path ) {
				return new WP_Error( 'file_error', __( 'The download destination could not be opened.', 'free-library' ) );
			}
			$client = $this->get_client();
			if ( null === $client ) {
				return new WP_Error( 'download_failed', __( 'The file could not be downloaded.', 'free-library' ) );
			}
			$service = new Google_Service_Drive( $client );
			$handle  = @fopen( $path, 'wb' );
			if ( ! is_resource( $handle ) ) {
				return new WP_Error( 'file_error', __( 'The download destination could not be opened.', 'free-library' ) );
			}

			$response = $service->files->get( $file_id, array( 'alt' => 'media' ) );
			$body     = $response->getBody();
			while ( ! self::stream_at_end( $body ) ) {
				if ( function_exists( 'set_time_limit' ) ) {
					@set_time_limit( 60 );
				}
				$chunk = $body->read( 1024 * 1024 );
				if ( ! is_string( $chunk ) ) {
					return new WP_Error( 'download_failed', __( 'The file could not be downloaded.', 'free-library' ) );
				}
				if ( '' === $chunk ) {
					if ( self::stream_at_end( $body ) ) {
						break;
					}
					return new WP_Error( 'download_failed', __( 'The file could not be downloaded.', 'free-library' ) );
				}
				if ( strlen( $chunk ) !== @fwrite( $handle, $chunk ) ) {
					return new WP_Error( 'download_failed', __( 'The file could not be downloaded.', 'free-library' ) );
				}
			}
			if ( ! @fflush( $handle ) || ! @fclose( $handle ) ) {
				return new WP_Error( 'download_failed', __( 'The file could not be downloaded.', 'free-library' ) );
			}
			$handle = null;
			return true;
		} catch ( Throwable $error ) {
			return new WP_Error( 'download_failed', __( 'The file could not be downloaded.', 'free-library' ) );
		} finally {
			if ( is_resource( $handle ) ) {
				try {
					@fclose( $handle );
				} catch ( Throwable $ignored ) {
					// Completion has already failed; cleanup cannot publish success.
					unset( $ignored );
				}
			}
		}
	}

	/**
	 * Stream a Drive blob to disk without allowing the destination to exceed a
	 * caller-supplied positive byte ceiling.
	 *
	 * The supported authorized client streams the response in bounded chunks.
	 * Unlike download_file_to_path(), this returns an exact byte count and
	 * requires the caller's explicit ceiling. Callers own partial-file cleanup.
	 *
	 * @param mixed $file_id Drive file identifier.
	 * @param mixed $path Destination path.
	 * @param mixed $maximum_bytes Maximum permitted output bytes.
	 * @return int|WP_Error Exact bytes written, or a finite error.
	 */
	public function download_file_to_path_bounded( $file_id, $path, $maximum_bytes ) {
		if ( ! is_int( $maximum_bytes ) || $maximum_bytes < 1 ) {
			return new WP_Error( 'gdrive_bounded_download_invalid_limit', 'The bounded Drive download limit is invalid.', array( 'status' => 400 ) );
		}
		if ( ! is_string( $file_id ) || ! preg_match( '/^[A-Za-z0-9_-]{3,255}$/', $file_id ) ) {
			return new WP_Error( 'gdrive_bounded_download_invalid_id', 'The bounded Drive download reference is invalid.', array( 'status' => 400 ) );
		}
		if ( ! $this->is_authorized() ) {
			return new WP_Error( 'not_authorized', 'Google Drive is not authorized.', array( 'status' => 503 ) );
		}

		$client = $this->get_client();
		if ( ! is_object( $client ) || ! method_exists( $client, 'authorize' ) ) {
			return new WP_Error( 'gdrive_bounded_download_unavailable', 'Google Drive download is unavailable.', array( 'status' => 502 ) );
		}
		// Require a true-streaming download: the Drive service resource
		// files->get( alt=media ) may eagerly buffer the response body in PHP
		// memory, which would defeat the caller-supplied byte ceiling for
		// untrusted objects. The authorized Guzzle client with stream=true
		// delivers the body in bounded chunks instead.
		return $this->download_file_to_path_streaming_bounded( $file_id, $path, $maximum_bytes, $client );
	}

	/**
	 * Observe the stream's current end state.
	 *
	 * @param mixed $body Guarded provider stream.
	 * @return bool Current end state.
	 * @phpstan-impure
	 */
	private static function stream_at_end( $body ): bool {
		return (bool) $body->eof();
	}

	/**
	 * True-streaming bounded download over the authorized Guzzle client.
	 *
	 * @param mixed  $file_id Drive file identifier (already validated).
	 * @param mixed  $path Destination path.
	 * @param mixed  $maximum_bytes Maximum permitted output bytes.
	 * @param object $client Authorized Google client.
	 * @return int|WP_Error Exact bytes written, or a finite error.
	 */
	private function download_file_to_path_streaming_bounded( $file_id, $path, $maximum_bytes, $client ) {
		$fh = null;
		try {
			try {
				$http = $client->authorize();
			} catch ( Throwable $error ) {
				return new WP_Error( 'gdrive_bounded_download_unavailable', 'Google Drive download is unavailable.', array( 'status' => 502 ) );
			}
			if ( ! is_object( $http ) || ! method_exists( $http, 'request' ) ) {
				return new WP_Error( 'gdrive_bounded_download_unavailable', 'Google Drive download is unavailable.', array( 'status' => 502 ) );
			}
			$fh = @fopen( $path, 'wb' );
			if ( ! $fh ) {
				return new WP_Error( 'gdrive_bounded_download_write_failed', 'The bounded Drive download could not be opened.', array( 'status' => 502 ) );
			}

			try {
				$response = $http->request(
					'GET',
					'https://www.googleapis.com/drive/v3/files/' . rawurlencode( $file_id ) . '?alt=media',
					array(
						'stream'          => true,
						'http_errors'     => false,
						'allow_redirects' => false,
						'connect_timeout' => 15,
						'timeout'         => 300,
					)
				);
			} catch ( Throwable $error ) {
				return new WP_Error( 'gdrive_bounded_download_failed', 'The bounded Drive download failed.', array( 'status' => 502 ) );
			}
			if ( ! $response || ! method_exists( $response, 'getStatusCode' ) || ! method_exists( $response, 'getBody' ) ) {
				return new WP_Error( 'gdrive_bounded_download_failed', 'The bounded Drive download response is invalid.', array( 'status' => 502 ) );
			}
			if ( 200 !== (int) $response->getStatusCode() ) {
				return new WP_Error( 'gdrive_bounded_download_failed', 'The bounded Drive download failed.', array( 'status' => 502 ) );
			}
			$body = $response->getBody();
			if ( ! $body || ! method_exists( $body, 'eof' ) || ! method_exists( $body, 'read' ) ) {
				return new WP_Error( 'gdrive_bounded_download_failed', 'The bounded Drive download stream is invalid.', array( 'status' => 502 ) );
			}

			$total = 0;
			while ( ! self::stream_at_end( $body ) ) {
				if ( function_exists( 'set_time_limit' ) ) {
					@set_time_limit( 60 );
				}
				$remaining = $maximum_bytes - $total;
				try {
					$chunk = $body->read( min( 1024 * 1024, $remaining + 1 ) );
				} catch ( Throwable $error ) {
					return new WP_Error( 'gdrive_bounded_download_read_failed', 'The bounded Drive download could not be read.', array( 'status' => 502 ) );
				}
				if ( ! is_string( $chunk ) ) {
					return new WP_Error( 'gdrive_bounded_download_read_failed', 'The bounded Drive download could not be read.', array( 'status' => 502 ) );
				}
				if ( '' === $chunk ) {
					try {
						$eof = self::stream_at_end( $body );
					} catch ( Throwable $error ) {
						return new WP_Error( 'gdrive_bounded_download_read_failed', 'The bounded Drive download could not be read.', array( 'status' => 502 ) );
					}
					if ( $eof ) {
						break;
					}
					return new WP_Error( 'gdrive_bounded_download_read_failed', 'The bounded Drive download could not be read.', array( 'status' => 502 ) );
				}

				$chunk_size = strlen( $chunk );
				if ( $chunk_size > $remaining ) {
					return new WP_Error( 'gdrive_bounded_download_limit', 'The Drive download exceeds the allowed size.', array( 'status' => 413 ) );
				}
				$written = @fwrite( $fh, $chunk );
				if ( false === $written || $written !== $chunk_size ) {
					return new WP_Error( 'gdrive_bounded_download_write_failed', 'The bounded Drive download could not be written.', array( 'status' => 502 ) );
				}
				$total += $written;
			}

			if ( ! @fflush( $fh ) || ! @fclose( $fh ) ) {
				return new WP_Error( 'gdrive_bounded_download_write_failed', 'The bounded Drive download could not be written.', array( 'status' => 502 ) );
			}
			$fh = null;
			return $total;
		} catch ( Throwable $error ) {
			return new WP_Error( 'gdrive_bounded_download_failed', 'The bounded Drive download failed.', array( 'status' => 502 ) );
		} finally {
			if ( is_resource( $fh ) ) {
				try {
					@fclose( $fh );
				} catch ( Throwable $ignored ) {
					// Completion has already failed; cleanup cannot publish success.
					unset( $ignored );
				}
			}
		}
	}

	/**
	 * Stream a Drive blob (or one byte range) to disk without materializing it
	 * in PHP memory. The caller relays the temporary file to the browser.
	 *
	 * @param mixed $file_id Drive file identifier.
	 * @param mixed $path Destination path.
	 * @param mixed $start Optional first byte.
	 * @param mixed $end Optional last byte.
	 * @return array{status:int,content_length:int,content_range:string,content_type:string}|WP_Error
	 */
	public function download_file_range_to_path( $file_id, $path, $start = null, $end = null ) {
		$token = $this->get_access_token();
		if ( ! $token ) {
			return new WP_Error( 'not_authorized', 'Google Drive is not authorized.' );
		}
		$headers = array( 'Authorization' => 'Bearer ' . $token );
		if ( null !== $start ) {
			$headers['Range'] = 'bytes=' . (int) $start . '-' . ( null === $end ? '' : (int) $end );
		}
		$request = array(
			'headers'     => $headers,
			'timeout'     => 300,
			'stream'      => true,
			'filename'    => $path,
			'redirection' => 0,
		);
		$ceiling = null !== $start && null !== $end ? (int) $end - (int) $start + 1 : 0;
		if ( $ceiling > 0 ) {
			// A Range request has a known exact size; refuse to let an
			// ignoring provider spill an unbounded body onto the disk.
			$request['limit_response_size'] = $ceiling;
		}
		$response = wp_remote_get(
			'https://www.googleapis.com/drive/v3/files/' . rawurlencode( $file_id ) . '?alt=media',
			$request
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$status = (int) wp_remote_retrieve_response_code( $response );
		if ( ! in_array( $status, array( 200, 206 ), true ) ) {
			return new WP_Error( 'gdrive_range_failed', 'Google Drive range download failed with HTTP ' . $status . '.' );
		}
		if ( null !== $start && 206 !== $status ) {
			@unlink( $path );
			return new WP_Error( 'gdrive_range_ignored', 'Google Drive did not honor the requested byte range.' );
		}
		if ( $ceiling > 0 ) {
			$written = @filesize( $path );
			if ( false === $written || $written > $ceiling ) {
				@unlink( $path );
				return new WP_Error( 'gdrive_range_exceeded', 'Google Drive returned more bytes than the requested range.' );
			}
		}
		return array(
			'status'         => $status,
			'content_length' => (int) wp_remote_retrieve_header( $response, 'content-length' ),
			'content_range'  => (string) wp_remote_retrieve_header( $response, 'content-range' ),
			'content_type'   => (string) wp_remote_retrieve_header( $response, 'content-type' ),
		);
	}

	/**
	 * Open an authenticated, non-buffering Drive media response.
	 *
	 * The returned PSR-7 body is consumed by the REST delivery controller in
	 * bounded chunks. This is deliberately separate from the to-path helper:
	 * browser playback must not duplicate a whole recording on the web host.
	 *
	 * @param mixed $file_id Drive file identifier.
	 * @param mixed $start Optional first byte.
	 * @param mixed $end Optional last byte.
	 * @return array{status:int,content_length:int,content_range:string,content_type:string,stream:mixed}|WP_Error
	 */
	public function open_file_stream( $file_id, $start = null, $end = null ) {
		if ( ! $this->is_authorized() ) {
			return new WP_Error( 'not_authorized', 'Google Drive is not authorized.' );
		}

		try {
			$client = $this->get_client();
			if ( ! $client || ! method_exists( $client, 'authorize' ) ) {
				return new WP_Error( 'gdrive_client_unavailable', 'Google Drive streaming client is unavailable.' );
			}

			$headers = array();
			if ( null !== $start ) {
				$headers['Range'] = 'bytes=' . (int) $start . '-' . ( null === $end ? '' : (int) $end );
			}

			$http     = $client->authorize();
			$response = $http->request(
				'GET',
				'https://www.googleapis.com/drive/v3/files/' . rawurlencode( $file_id ) . '?alt=media',
				array(
					'headers'         => $headers,
					'stream'          => true,
					'http_errors'     => false,
					'allow_redirects' => false,
					'connect_timeout' => 15,
					'timeout'         => 300,
				)
			);

			$status = (int) $response->getStatusCode();
			if ( ! in_array( $status, array( 200, 206 ), true ) ) {
				return new WP_Error( 'gdrive_stream_failed', 'Google Drive stream failed with HTTP ' . $status . '.' );
			}
			if ( null !== $start && 206 !== $status ) {
				return new WP_Error( 'gdrive_range_ignored', 'Google Drive did not honor the requested byte range.' );
			}

			return array(
				'status'         => $status,
				'content_length' => (int) $response->getHeaderLine( 'Content-Length' ),
				'content_range'  => (string) $response->getHeaderLine( 'Content-Range' ),
				'content_type'   => (string) $response->getHeaderLine( 'Content-Type' ),
				'stream'         => $response->getBody(),
			);
		} catch ( Throwable $e ) {
			error_log( 'Free Library Google Drive Stream Error: ' . $e->getMessage() );
			return new WP_Error( 'gdrive_stream_failed', $e->getMessage() );
		}
	}

	/**
	 * Delete one Drive file.
	 *
	 * @param mixed $file_id Drive file identifier.
	 * @return true|WP_Error
	 */
	public function delete_file( $file_id ) {
		if ( ! $this->is_authorized() ) {
			return new WP_Error( 'not_authorized', 'Google Drive is not authorized.' );
		}

		try {
			$client  = $this->require_client();
			if ( is_wp_error( $client ) ) {
				return $client;
			}
			$service = new Google_Service_Drive( $client );
			// The file is permanently deleted from Drive.
			$service->files->delete( $file_id );
			return true;
		} catch ( Throwable $e ) {
			// Deletion is retryable and therefore treats an already-missing
			// provider object as success.
			if ( 404 === (int) $e->getCode() ) {
				return true;
			}
			error_log( 'Free Library GDrive Delete Error: ' . $e->getMessage() );
			return new WP_Error( 'delete_failed', $e->getMessage() );
		}
	}

	/**
	 * Move a file into Drive's bin, which keeps it for thirty days. A file that
	 * is there already, or nowhere, is done with.
	 *
	 * @param string $file_id Drive file identifier.
	 * @return true|WP_Error
	 */
	public function bin_file( string $file_id ): true|WP_Error {
		$failed = new WP_Error( 'bin_failed', __( 'Google Drive could not move it to its bin.', 'free-library' ) );
		if ( ! $this->is_authorized() ) {
			return $failed;
		}
		try {
			$client = $this->require_client();
			if ( is_wp_error( $client ) ) {
				return $failed;
			}
			$service = $this->new_drive_service( $client );
			$fields  = array( 'fields' => 'id,trashed' );
			if ( $service->files->get( $file_id, $fields )->getTrashed() ) {
				return true;
			}
			return $service->files->update( $file_id, new Google_Service_Drive_DriveFile( array( 'trashed' => true ) ), $fields )->getTrashed() ? true : $failed;
		} catch ( Throwable $error ) {
			if ( 404 === (int) $error->getCode() ) {
				return true;
			}
			error_log( 'Free Library: a Drive file could not be moved to the bin.' );
			return $failed;
		}
	}

	/**
	 * Upload a Drive file, optionally using a reserved private archive.
	 *
	 * @param mixed $file_path Local path passed to the PHP stream functions.
	 * @param mixed $file_name Name passed to the Drive SDK.
	 * @param mixed $file_mime_type MIME type passed to the Drive SDK.
	 * @param mixed $chunk_size Chunk size passed to the media uploader.
	 * @param mixed $is_private Whether Drive sharing should remain private.
	 * @param mixed $folder_id Optional Drive destination folder identifier. Without one a private file
	 *                         goes to the closed folder for uploads, any other to the configured folder.
	 * @param mixed $private_archive_purpose Optional reserved archive purpose.
	 * @return mixed Raw upload result; consumers validate provider data or an error.
	 * @throws RuntimeException Internal integrity failures are caught and returned as WP_Error.
	 */
	public function upload_file( $file_path, $file_name, $file_mime_type, $chunk_size = 1 * 1024 * 1024, $is_private = false, $folder_id = null, $private_archive_purpose = null ) {
		if ( ! $this->is_authorized() ) {
			return new WP_Error( 'not_authorized', 'Google Drive is not authorized.' );
		}

		$client = $this->require_client();
		if ( is_wp_error( $client ) ) {
			return $client;
		}
		if ( $is_private && null === $folder_id ) {
			$folder_id = $this->ensure_upload_folder();
			if ( is_wp_error( $folder_id ) ) {
				return $folder_id;
			}
			$private_archive_purpose = 'upload';
		}
		$service   = new Google_Service_Drive( $client );
		$folder_id = null !== $folder_id ? (string) $folder_id : get_option( 'free_library_google_drive_folder_id' );

		if ( empty( $folder_id ) ) {
			return new WP_Error( 'no_folder_id', 'Google Drive Folder ID is not configured.' );
		}
		if ( ! preg_match( '/^[A-Za-z0-9_-]+$/', $folder_id ) ) {
			return new WP_Error( 'no_folder_id', 'Google Drive Folder ID is not configured.' );
		}

		$private_archive_purpose = $this->resolve_private_archive_purpose( $folder_id, $private_archive_purpose );
		if ( is_wp_error( $private_archive_purpose ) ) {
			return $private_archive_purpose;
		}
		if ( 'resource' === $private_archive_purpose && ! $is_private ) {
			return new WP_Error( 'resource_archive_visibility_invalid', 'LMS resource archive uploads must remain private.' );
		}

		$file = new Google_Service_Drive_DriveFile(
			array(
				'name'    => $file_name,
				'parents' => array( $folder_id ),
			)
		);

		$private_archive_id = null;
		try {
			if ( $is_private && null !== $private_archive_purpose ) {
				$private_archive_id = $this->create_private_archive_placeholder( $service, null, $file_name, $file_mime_type, $folder_id, $private_archive_purpose );
				if ( is_wp_error( $private_archive_id ) ) {
					return $private_archive_id;
				}
			}
			// Updating an already-private empty object avoids briefly exposing
			// raw bytes through an automatic Workspace domain sharing default.
			$client->setDefer( true );
			$request = $private_archive_id
				? $service->files->update( $private_archive_id, new Google_Service_Drive_DriveFile() )
				: $service->files->create( $file );

			// Create the media upload object.
			$media = new Google_Http_MediaFileUpload(
				$client,
				$request,
				$file_mime_type,
				'',
				true, // resumable.
				$chunk_size
			);
			$media->setFileSize( filesize( $file_path ) );

			// Upload the file in chunks.
			$status = false;
			$handle = fopen( $file_path, 'rb' );
			while ( ! $status && ! feof( $handle ) ) {
				if ( function_exists( 'set_time_limit' ) ) {
					@set_time_limit( 60 ); // Reset timeout for each chunk.
				}
				$chunk  = fread( $handle, $chunk_size );
				$status = $media->nextChunk( $chunk );
			}
			fclose( $handle );

			$client->setDefer( false );
			$created_file = $status;

			if ( ! $created_file ) {
				return new WP_Error( 'upload_failed', 'Upload to Google Drive failed to return a file object.' );
			}
			// Before anything else can fail: from here on the file exists.
			self::note_made( (string) $created_file->getId() );

			if ( $private_archive_id && ( $created_file->getId() !== $private_archive_id || true !== $this->is_folder_private( $private_archive_id ) ) ) {
				throw new RuntimeException( 'The completed ' . self::private_archive_config( $private_archive_purpose )['label'] . ' did not retain private identity.' );
			}
			// Make the file publicly readable so anyone with the link can download.
			if ( ! $is_private ) {
				$permission = new Google_Service_Drive_Permission(
					array(
						'type' => 'anyone',
						'role' => 'reader',
					)
				);
				$service->permissions->create( $created_file->getId(), $permission );
			}

			// To get a direct download link and thumbnail, we need to refetch the file with webContentLink and thumbnailLink.
			$file_with_details = $service->files->get( $created_file->getId(), array( 'fields' => 'webContentLink,thumbnailLink' ) );

			$thumbnail_link = $file_with_details->getThumbnailLink();
			// The thumbnail link can be small. Let's make it larger.
			if ( $thumbnail_link ) {
				$thumbnail_link = str_replace( '=s220', '=s400', $thumbnail_link );
			}

			return array(
				'id'             => $created_file->getId(),
				'download_link'  => $file_with_details->getWebContentLink(),
				'thumbnail_link' => $thumbnail_link,
			);

		} catch ( Throwable $e ) {
			$client->setDefer( false );
			if ( is_string( $private_archive_id ) && '' !== $private_archive_id ) {
				self::drop_placeholder( $service, $private_archive_id, $private_archive_purpose );
			}
			$archive_error = $private_archive_id && 'upload' !== $private_archive_purpose
				? 'The private ' . self::private_archive_config( $private_archive_purpose )['label'] . ' upload failed.'
				: $e->getMessage();
			return new WP_Error( 'upload_failed', $archive_error );
		}
	}

	/**
	 * Find or create a named Drive folder.
	 *
	 * @param mixed $folder_name Folder name.
	 * @param mixed $parent_id Destination parent identifier.
	 * @return mixed
	 */
	public function create_folder( $folder_name, $parent_id ) {
		if ( ! $this->is_authorized() ) {
			return new WP_Error( 'not_authorized', 'Google Drive is not authorized.' );
		}

		try {
			$client = $this->get_client();
			if ( ! $client ) {
				return new WP_Error( 'client_init_error', 'Google Drive client failed to initialize' );
			}
			$service = new Google_Service_Drive( $client );

			$parent = self::validate_drive_identifier( $parent_id );
			if ( is_wp_error( $parent ) ) {
				return $parent;
			}
			// Drive queries use backslash escaping, not SQL quote doubling.
			$escaped_folder_name = self::escape_drive_query_value( $folder_name );
			$query               = "mimeType='application/vnd.google-apps.folder' and trashed=false and name='" . $escaped_folder_name . "' and '" . $parent . "' in parents";

			$opt_params = array(
				'q'      => $query,
				'fields' => 'files(id)',
				'spaces' => 'drive',
			);
			$results    = $service->files->listFiles( $opt_params );
			if ( count( $results->getFiles() ) > 0 ) {
				return $results->getFiles()[0]->getId();
			}

			// Folder does not exist, create it.
			$file_metadata = new Google_Service_Drive_DriveFile(
				array(
					'name'     => $folder_name,
					'mimeType' => 'application/vnd.google-apps.folder',
					'parents'  => array( $parent_id ),
				)
			);

			$folder = $service->files->create( $file_metadata, array( 'fields' => 'id' ) );

			return $folder->getId();

		} catch ( Throwable $e ) {
			error_log( 'Free Library GDrive Create Folder Error: ' . $e->getMessage() );
			return new WP_Error( 'create_folder_failed', $e->getMessage() );
		}
	}

	/**
	 * Numbers of the folders that the library made for itself, or was given for uploads.
	 *
	 * @return list<string>
	 */
	public static function own_folders(): array {
		$own = array();
		foreach ( array(
			get_option( 'free_library_google_drive_folder_id', '' ),
			get_option( self::SUBTITLE_ARCHIVE_FOLDER_OPTION, '' ),
			get_option( self::RESOURCE_ARCHIVE_FOLDER_OPTION, '' ),
			get_option( self::UPLOAD_FOLDER_OPTION, '' ),
		) as $folder ) {
			if ( is_string( $folder ) && '' !== $folder ) {
				$own[] = $folder;
			}
		}
		return $own;
	}

	/**
	 * One page of what lies directly in these folders. Reads only.
	 *
	 * @param list<string> $folder_ids Folders to list.
	 * @param string       $page_token Where the last page ended, or nothing for the first.
	 * @return array{files:list<array<string,mixed>>,next:string}|WP_Error
	 */
	public function list_folder_contents( array $folder_ids, string $page_token = '' ) {
		if ( ! $this->is_authorized() ) {
			return new WP_Error( 'not_authorized', 'Google Drive is not authorized.' );
		}
		$parents = array();
		foreach ( $folder_ids as $folder_id ) {
			$folder_id = self::validate_drive_identifier( $folder_id );
			if ( is_wp_error( $folder_id ) ) {
				return $folder_id;
			}
			$parents[] = "'" . $folder_id . "' in parents";
		}
		if ( ! $parents ) {
			return new WP_Error( 'gdrive_folder_invalid', 'The configured Google Drive folder is invalid.' );
		}

		try {
			$client = $this->get_client();
			if ( ! $client ) {
				return new WP_Error( 'client_init_error', 'Google Drive client failed to initialize' );
			}
			$options = array(
				'q'        => '(' . implode( ' or ', $parents ) . ') and trashed = false',
				'fields'   => 'nextPageToken, files(id,name,mimeType,size,modifiedTime,parents,permissionIds,trashed)',
				'pageSize' => 1000,
				'spaces'   => 'drive',
			);
			if ( '' !== $page_token ) {
				$options['pageToken'] = $page_token;
			}
			$results = $this->new_drive_service( $client )->files->listFiles( $options );
			$files   = array();
			foreach ( $results->getFiles() as $file ) {
				$files[] = array(
					'id'            => (string) $file->getId(),
					'name'          => (string) $file->getName(),
					'mimeType'      => (string) $file->getMimeType(),
					'size'          => $file->getSize(),
					'modifiedTime'  => $file->getModifiedTime(),
					'parents'       => (array) $file->getParents(),
					'permissionIds' => (array) $file->getPermissionIds(),
				);
			}
			return array(
				'files' => $files,
				'next'  => (string) $results->getNextPageToken(),
			);
		} catch ( Throwable $e ) {
			error_log( 'Free Library GDrive List Folder Error: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Operational failure.
			return new WP_Error( 'list_folder_failed', $e->getMessage() );
		}
	}

	/**
	 * Move a Drive file to its new parent.
	 *
	 * @param mixed $file_id Drive file identifier.
	 * @param mixed $new_parent_id Destination parent identifier.
	 * @return mixed
	 */
	public function move_file( $file_id, $new_parent_id ) {
		if ( ! $this->is_authorized() ) {
			return new WP_Error( 'not_authorized', 'Google Drive is not authorized.' );
		}

		try {
			$client = $this->require_client();
			if ( is_wp_error( $client ) ) {
				return $client;
			}
			$service = new Google_Service_Drive( $client );

			// Retrieve the existing file to get its parents.
			$file             = $service->files->get( $file_id, array( 'fields' => 'parents' ) );
			$previous_parents = join( ',', $file->getParents() );

			$updated_file = $service->files->update(
				$file_id,
				new Google_Service_Drive_DriveFile(),
				array(
					'addParents'    => $new_parent_id,
					'removeParents' => $previous_parents,
					'fields'        => 'id, parents',
				)
			);

			return $updated_file;
		} catch ( Throwable $e ) {
			error_log( 'Free Library GDrive Move Error: ' . $e->getMessage() );
			return new WP_Error( 'move_failed', $e->getMessage() );
		}
	}

	/**
	 * Rename a Drive folder when needed.
	 *
	 * @param mixed $folder_id Drive folder identifier.
	 * @param mixed $new_name Requested folder name.
	 * @return mixed
	 */
	public function rename_folder( $folder_id, $new_name ) {
		if ( ! $this->is_authorized() ) {
			return new WP_Error( 'not_authorized', 'Google Drive is not authorized.' );
		}

		try {
			$client = $this->require_client();
			if ( is_wp_error( $client ) ) {
				return $client;
			}
			$service = new Google_Service_Drive( $client );

			// Fetch current name to avoid unnecessary API call.
			$folder_metadata = $service->files->get( $folder_id, array( 'fields' => 'name' ) );
			if ( $folder_metadata->getName() === $new_name ) {
				return true; // No change needed.
			}

			$file = new Google_Service_Drive_DriveFile();
			$file->setName( $new_name );

			$updated_file = $service->files->update( $folder_id, $file, array( 'fields' => 'id, name' ) );

			return $updated_file;
		} catch ( Throwable $e ) {
			error_log( 'Free Library GDrive Rename Folder Error: ' . $e->getMessage() );
			return new WP_Error( 'rename_folder_failed', $e->getMessage() );
		}
	}

	/**
	 * Find the first matching item subfolder.
	 *
	 * @param mixed $item_id Item identifier.
	 * @param mixed $parent_folder_id Parent folder identifier.
	 * @param mixed $name_prefix Optional folder-name prefix.
	 * @return mixed
	 */
	public function find_item_subfolder_by_id( $item_id, $parent_folder_id, $name_prefix = '' ) {
		if ( ! $this->is_authorized() || empty( $parent_folder_id ) ) {
			return null;
		}

		try {
			$client = $this->get_client();
			if ( ! $client ) {
				return new WP_Error( 'client_init_error', 'Google Drive client failed to initialize' );
			}
			$service = new Google_Service_Drive( $client );

			$parent = self::validate_drive_identifier( $parent_folder_id );
			if ( is_wp_error( $parent ) ) {
				return $parent;
			}

			// STRICT MATCH PATTERN: "prefix" + "ID" + "_"
			// Examples: "104_", "course_89_", "recomm_55_"
			// This prevents finding "1040_" when searching for "104_".
			$search_string = ( $name_prefix ? $name_prefix : '' ) . (int) $item_id . '_';
			$query_search  = self::escape_drive_query_value( $search_string );

			$query = "mimeType='application/vnd.google-apps.folder' and trashed=false and name contains '" . $query_search . "' and '" . $parent . "' in parents";

			$opt_params = array(
				'q'      => $query,
				'fields' => 'files(id, name)',
				'spaces' => 'drive',
			);

			$results = $service->files->listFiles( $opt_params );

			foreach ( $results->getFiles() as $folder ) {
				// Extra PHP verification to ensure it STARTS with the string.
				if ( strpos( $folder->getName(), $search_string ) === 0 ) {
					return $folder->getId();
				}
			}

			return null; // Not found.
		} catch ( Throwable $e ) {
			error_log( 'Free Library GDrive find_item_subfolder_by_id error: ' . $e->getMessage() );
			return new WP_Error( 'find_subfolder_failed', $e->getMessage() );
		}
	}

	/**
	 * Escape one literal value for a Drive query string.
	 *
	 * Drive query literals use backslash escaping; a backslash must itself be
	 * escaped before the single quote it protects.
	 *
	 * @param mixed $value Raw literal value.
	 * @return string Escaped query literal.
	 */
	private static function escape_drive_query_value( $value ): string {
		return str_replace( array( '\\', "'" ), array( '\\\\', "\\'" ), (string) $value );
	}

	/**
	 * Validate one opaque Drive identifier before query interpolation.
	 *
	 * @param mixed $value Candidate identifier.
	 * @return string|WP_Error Validated identifier or finite refusal.
	 */
	private static function validate_drive_identifier( $value ) {
		if ( ! is_string( $value ) || 1 !== preg_match( '/^[A-Za-z0-9_-]+$/D', $value ) ) {
			return new WP_Error( 'gdrive_folder_invalid', 'The configured Google Drive folder is invalid.' );
		}
		return $value;
	}

	/**
	 * Dedicated, operator-independent root for subtitle archives.
	 *
	 * The configured media folder may be publicly or domain-shared (live
	 * state, not a guess): raw subtitle bytes must never briefly land there.
	 * This folder is created without parents under My Drive, proven
	 * restricted, and used for the initial resumable subtitle object plus
	 * every subtitle archive upload. The existing media folder is untouched.
	 */
	const SUBTITLE_ARCHIVE_FOLDER_OPTION = 'free_library_subtitle_archive_folder_id';
	const SUBTITLE_ARCHIVE_FOLDER_NAME   = 'Free Library subtitle archives';
	/** Dedicated, operator-independent root for LMS resource archives. */
	const RESOURCE_ARCHIVE_FOLDER_OPTION = 'free_library_resource_archive_folder_id';
	const RESOURCE_ARCHIVE_FOLDER_NAME   = 'Free Library resource archives';
	/** Closed folder for every other private file (ADR-0202). The configured one may be shared, and passes that on. */
	const UPLOAD_FOLDER_OPTION = 'free_library_upload_folder_id';
	const UPLOAD_FOLDER_NAME   = 'Free Library private uploads';

	/**
	 * Per-request cache of the proven archive folder.
	 *
	 * @var string|null
	 */
	private $subtitle_archive_folder_cache = null;
	/**
	 * Per-request cache of the proven LMS resource archive folder.
	 *
	 * @var string|null
	 */
	private $resource_archive_folder_cache = null;
	/**
	 * Per-request cache of the proven folder for uploads.
	 *
	 * @var string|null
	 */
	private $upload_folder_cache = null;

	/**
	 * Whether a stored archive-folder reference is well-formed.
	 *
	 * @param mixed $folder_id Candidate option value.
	 * @return bool
	 */
	public static function is_valid_archive_folder_option( $folder_id ) {
		return is_string( $folder_id ) && strlen( $folder_id ) <= 255 && 1 === preg_match( '/^[A-Za-z0-9_-]+$/', $folder_id );
	}

	/**
	 * Single construction seam for the Drive service so tests can substitute
	 * a bounded fake without credentials or network.
	 *
	 * @param mixed $client Authorized Google client.
	 * @return Google_Service_Drive
	 */
	protected function new_drive_service( $client ) {
		return new Google_Service_Drive( $client );
	}

	/**
	 * Validate a folder details object without network access.
	 *
	 * @param mixed  $details Object exposing getId/getMimeType/getTrashed.
	 * @param string $folder_id Expected identifier.
	 * @return true|WP_Error
	 */
	public static function validate_archive_folder_details( $details, $folder_id ) {
		if ( ! is_object( $details )
			|| ! method_exists( $details, 'getId' )
			|| ! method_exists( $details, 'getMimeType' )
			|| ! method_exists( $details, 'getTrashed' ) ) {
			return new WP_Error( 'gdrive_folder_invalid', 'The subtitle archive folder could not be verified.' );
		}
		try {
			$id      = (string) $details->getId();
			$mime    = (string) $details->getMimeType();
			$trashed = $details->getTrashed();
		} catch ( Throwable $error ) {
			return new WP_Error( 'gdrive_folder_invalid', 'The subtitle archive folder could not be verified.' );
		}
		if ( '' === $id || $id !== (string) $folder_id ) {
			return new WP_Error( 'gdrive_folder_mismatch', 'The subtitle archive folder identity does not match.' );
		}
		if ( 'application/vnd.google-apps.folder' !== $mime ) {
			return new WP_Error( 'gdrive_folder_invalid', 'The subtitle archive reference is not a folder.' );
		}
		if ( $trashed ) {
			return new WP_Error( 'gdrive_folder_trashed', 'The subtitle archive folder is in the trash.' );
		}
		return true;
	}

	/**
	 * Decide privacy from a list of grant type strings (pure, testable).
	 *
	 * @param string[] $types Lowercase-insensitive grant types.
	 * @return bool True only when no public or domain-wide grant is present.
	 */
	public static function are_folder_grants_private( $types ) {
		foreach ( (array) $types as $type ) {
			$type = strtolower( trim( (string) $type ) );
			// Both discoverable-public and link-only `anyone` grants, and any
			// domain-wide grant, expose folder contents beyond the operators.
			if ( in_array( $type, array( 'anyone', 'domain' ), true ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Resolve the dedicated private subtitle archive folder, creating it on
	 * the first explicit subtitle write only. Read paths must never call this:
	 * creation is a persistent write.
	 *
	 * The reservation is never released: a stored ID that 404s is created
	 * WITH that same reserved ID (a concurrent creator surfaces as 409 and
	 * the winner is re-read instead of duplicating the folder), and a trashed
	 * folder fails clearly for operator action. Initial reservation is still
	 * first-writer-wins via add_option, with a lost race re-reading the
	 * winner. Every returned folder is privacy-proven before use.
	 *
	 * @param bool $retry Internal lost-race retry guard.
	 * @return string|WP_Error Proven private folder ID, or a finite error.
	 */
	public function ensure_subtitle_archive_folder( $retry = false ) {
		return $this->ensure_private_archive_folder( 'subtitle', $retry );
	}

	/**
	 * Resolve the dedicated private LMS resource archive folder on a write.
	 *
	 * @param bool $retry Internal lost-race retry guard.
	 * @return string|WP_Error Proven private folder ID, or a finite error.
	 */
	public function ensure_resource_archive_folder( $retry = false ) {
		return $this->ensure_private_archive_folder( 'resource', $retry );
	}

	/**
	 * Resolve the closed folder for private uploads on a write.
	 *
	 * @return string|WP_Error Proven private folder ID, or a finite error.
	 */
	public function ensure_upload_folder() {
		return $this->ensure_private_archive_folder( 'upload' );
	}

	/**
	 * Resolve one dedicated private archive using shared reservation semantics.
	 *
	 * @param mixed $purpose Archive purpose passed to the purpose resolver.
	 * @param bool  $retry   Internal lost-race retry guard.
	 * @return string|WP_Error Proven private folder ID, or a finite error.
	 */
	private function ensure_private_archive_folder( $purpose, $retry = false ) {
		$config = self::private_archive_config( $purpose );
		if ( ! is_array( $config ) ) {
			return new WP_Error( 'gdrive_folder_unavailable', 'The private archive purpose is invalid.' );
		}
		$cache_property = $config['cache_property'];
		if ( is_string( $this->{$cache_property} ) && self::is_valid_archive_folder_option( $this->{$cache_property} ) ) {
			return $this->{$cache_property};
		}
		if ( ! $this->is_authorized() ) {
			return new WP_Error( 'not_authorized', $this->get_authorization_error_message() );
		}
		try {
			$client = $this->get_client();
			if ( ! $client ) {
				return new WP_Error( 'gdrive_client_unavailable', 'Google Drive streaming client is unavailable.' );
			}
			$service = $this->new_drive_service( $client );
		} catch ( Throwable $error ) {
			return new WP_Error( 'gdrive_client_unavailable', 'Google Drive client is unavailable.' );
		}

		try {
			$stored = get_option( $config['option'] );
		} catch ( Throwable $error ) {
			return new WP_Error( 'gdrive_folder_unavailable', 'The ' . $config['label'] . ' folder could not be read.' );
		}
		if ( self::is_valid_archive_folder_option( $stored ) ) {
			$not_found = false;
			$details   = $this->get_file_details( $stored, 'id,mimeType,trashed', $not_found );
			if ( ! is_wp_error( $details ) ) {
				$valid = self::validate_archive_folder_details( $details, $stored );
				if ( is_wp_error( $valid ) ) {
					return $valid;
				}
				return $this->finalize_archive_folder( $stored, $purpose );
			}
			if ( true === $not_found ) {
				// Reserved but not yet created (or deleted server-side): keep
				// the reservation and create WITH the same reserved ID. A
				// concurrent creator wins with 409 and the winner is re-read;
				// the reservation is never released for transient state.
				return $this->create_archive_folder_with_id( $service, $stored, $retry, $purpose );
			}
			return $details;
		}

		// No reservation yet: preallocate a Drive ID, claim it with add_option
		// (atomic first-writer-wins), then create the folder metadata with
		// that exact ID and no parents.
		try {
			$id_response = $service->files->generateIds( array( 'count' => 1 ) );
			$ids         = $id_response->getIds();
			$candidate   = is_array( $ids ) && isset( $ids[0] ) ? (string) $ids[0] : '';
		} catch ( Throwable $e ) {
			return new WP_Error( 'gdrive_error', 'Failed to generate file ID: ' . $e->getMessage() );
		}
		if ( ! self::is_valid_archive_folder_option( $candidate ) ) {
			return new WP_Error( 'gdrive_error', 'Failed to generate a ' . $config['label'] . ' folder ID.' );
		}
		try {
			$reserved = function_exists( 'add_option' ) ? add_option( $config['option'], $candidate ) : false;
		} catch ( Throwable $error ) {
			return new WP_Error( 'gdrive_folder_unavailable', 'The ' . $config['label'] . ' folder reservation could not be saved.' );
		}
		if ( ! $reserved ) {
			// A concurrent writer reserved first: validate the winner instead
			// of creating a duplicate folder.
			$this->{$cache_property} = null;
			if ( $retry ) {
				return new WP_Error( 'gdrive_folder_unavailable', 'The ' . $config['label'] . ' folder reservation is contested. Please retry.' );
			}
			return $this->ensure_private_archive_folder( $purpose, true );
		}
		try {
			return $this->create_archive_folder_with_id( $service, $candidate, $retry, $purpose );
		} catch ( Throwable $error ) {
			return new WP_Error( 'gdrive_folder_create_failed', 'The ' . $config['label'] . ' folder could not be created.' );
		}
	}

	/**
	 * Return option names and messages for a supported private archive purpose.
	 *
	 * @param mixed $purpose Archive purpose to resolve.
	 * @return array<string, mixed>|null Purpose configuration, or null if invalid.
	 */
	private static function private_archive_config( $purpose ) {
		if ( 'subtitle' === $purpose ) {
			return array(
				'option'                        => self::SUBTITLE_ARCHIVE_FOLDER_OPTION,
				'name'                          => self::SUBTITLE_ARCHIVE_FOLDER_NAME,
				'initializing_option'           => 'free_library_subtitle_archive_folder_initializing',
				'cache_property'                => 'subtitle_archive_folder_cache',
				'label'                         => 'subtitle archive',
				'privacy_error'                 => 'subtitle_archive_folder_not_private',
				'privacy_message'               => 'The subtitle archive folder is publicly or domain-shared. Restrict its sharing before archiving subtitles.',
				'object_privacy_error'          => 'subtitle_object_privacy_failed',
				'object_privacy_message'        => 'Default sharing could not be removed from the new subtitle object. No subtitle bytes were uploaded.',
				'scope_error'                   => 'subtitle_archive_scope_mismatch',
				'scope_message'                 => 'The subtitle archive destination changed.',
				'placeholder_error'             => 'subtitle_placeholder_failed',
				'placeholder_message'           => 'An empty private subtitle object could not be prepared.',
				'delete_placeholder_on_failure' => true,
			);
		}
		if ( 'resource' === $purpose ) {
			return array(
				'option'                        => self::RESOURCE_ARCHIVE_FOLDER_OPTION,
				'name'                          => self::RESOURCE_ARCHIVE_FOLDER_NAME,
				'initializing_option'           => 'free_library_resource_archive_folder_initializing',
				'cache_property'                => 'resource_archive_folder_cache',
				'label'                         => 'resource archive',
				'privacy_error'                 => 'resource_archive_folder_not_private',
				'privacy_message'               => 'The resource archive folder is publicly or domain-shared. Restrict its sharing before archiving LMS documents.',
				'object_privacy_error'          => 'resource_archive_object_privacy_failed',
				'object_privacy_message'        => 'Default sharing could not be removed from the new resource object. No document bytes were uploaded.',
				'scope_error'                   => 'resource_archive_scope_mismatch',
				'scope_message'                 => 'The resource archive destination changed.',
				'placeholder_error'             => 'resource_archive_placeholder_failed',
				'placeholder_message'           => 'An empty private resource object could not be prepared.',
				'delete_placeholder_on_failure' => false,
			);
		}
		if ( 'upload' === $purpose ) {
			return array(
				'option'                        => self::UPLOAD_FOLDER_OPTION,
				'name'                          => self::UPLOAD_FOLDER_NAME,
				'initializing_option'           => 'free_library_upload_folder_initializing',
				'cache_property'                => 'upload_folder_cache',
				'label'                         => 'upload',
				'privacy_error'                 => 'upload_folder_not_private',
				'privacy_message'               => 'The folder "' . self::UPLOAD_FOLDER_NAME . '" in Google Drive is shared by its link or with a domain. Restrict its sharing before uploading files.',
				'object_privacy_error'          => 'upload_object_privacy_failed',
				'object_privacy_message'        => 'Default sharing could not be removed from the new file. None of it was uploaded.',
				'scope_error'                   => 'upload_folder_scope_mismatch',
				'scope_message'                 => 'The folder for private uploads changed.',
				'placeholder_error'             => 'upload_placeholder_failed',
				'placeholder_message'           => 'An empty private file could not be prepared.',
				'delete_placeholder_on_failure' => true,
			);
		}
		return null;
	}

	/**
	 * Prove privacy for a validated folder ID and cache it for the request.
	 *
	 * @param string $folder_id Validated folder identifier.
	 * @param mixed  $purpose   Archive purpose passed to the purpose resolver.
	 * @return string|WP_Error Folder ID, or a finite error.
	 */
	private function finalize_archive_folder( $folder_id, $purpose = 'subtitle' ) {
		$config = self::private_archive_config( $purpose );
		if ( ! is_array( $config ) ) {
			return new WP_Error( 'gdrive_folder_unavailable', 'The private archive purpose is invalid.' );
		}
		$pending = get_option( $config['initializing_option'] );
		if ( $pending === $folder_id ) {
			// Workspace defaults can grant domain access even with no parent.
			// Remove those defaults only during our own folder initialization,
			// never from a previously initialized folder changed by an operator.
			$client = $this->require_client();
			if ( is_wp_error( $client ) ) {
				return $client;
			}
			$restricted = $this->restrict_new_archive_object( $this->new_drive_service( $client ), $folder_id, $purpose );
			if ( is_wp_error( $restricted ) ) {
				return $restricted;
			}
		}
		$private = $this->is_folder_private( $folder_id );
		if ( is_wp_error( $private ) ) {
			return $private;
		}
		if ( true !== $private ) {
			return new WP_Error( $config['privacy_error'], $config['privacy_message'], array( 'status' => 503 ) );
		}
		if ( $pending === $folder_id ) {
			update_option( $config['initializing_option'], '', false );
		}
		$this->{$config['cache_property']} = $folder_id;
		return $folder_id;
	}

	/**
	 * Create the archive folder metadata with one exact reserved ID and no
	 * parents, then prove its privacy.
	 *
	 * A 409 means a concurrent writer created the same reserved ID first: the
	 * winner is re-read and validated instead of duplicating the folder. Any
	 * other failure keeps the reservation and fails closed.
	 *
	 * @param object $service   Drive service object.
	 * @param string $folder_id Reserved identifier (already validated).
	 * @param bool   $retry     Internal lost-race retry guard.
	 * @param mixed  $purpose   Archive purpose passed to the purpose resolver.
	 * @return string|WP_Error Folder ID, or a finite error.
	 */
	private function create_archive_folder_with_id( $service, $folder_id, $retry, $purpose = 'subtitle' ) {
		$config = self::private_archive_config( $purpose );
		if ( ! is_array( $config ) ) {
			return new WP_Error( 'gdrive_folder_unavailable', 'The private archive purpose is invalid.' );
		}
		update_option( $config['initializing_option'], $folder_id, false );
		if ( get_option( $config['initializing_option'] ) !== $folder_id ) {
			return new WP_Error( 'gdrive_folder_unavailable', 'The ' . $config['label'] . ' privacy initialization could not be reserved.' );
		}
		try {
			$created    = $service->files->create(
				new Google_Service_Drive_DriveFile(
					array(
						'id'       => $folder_id,
						'name'     => $config['name'],
						'mimeType' => 'application/vnd.google-apps.folder',
					)
				),
				array( 'fields' => 'id' )
			);
			$created_id = is_object( $created ) && method_exists( $created, 'getId' ) ? (string) $created->getId() : '';
		} catch ( Throwable $e ) {
			if ( 409 === (int) $e->getCode() ) {
				// A concurrent writer created our reserved ID first: re-read
				// and validate the winner exactly once.
				$this->{$config['cache_property']} = null;
				if ( $retry ) {
					return new WP_Error( 'gdrive_folder_unavailable', 'The ' . $config['label'] . ' folder reservation is contested. Please retry.' );
				}
				return $this->ensure_private_archive_folder( $purpose, true );
			}
			return new WP_Error( 'gdrive_folder_create_failed', 'The ' . $config['label'] . ' folder could not be created: ' . $e->getMessage() );
		}
		if ( '' === $created_id || $created_id !== $folder_id ) {
			return new WP_Error( 'gdrive_folder_create_failed', 'The ' . $config['label'] . ' folder identity was not preserved.' );
		}
		return $this->finalize_archive_folder( $folder_id, $purpose );
	}

	/** Remove broad default grants before any archive bytes arrive.
	 *
	 * @param mixed $service Drive service object.
	 * @param mixed $file_id Provider file identifier.
	 * @param mixed $purpose Archive purpose passed to the purpose resolver.
	 * @return true|WP_Error True when restricted, or a finite error.
	 * @throws RuntimeException Internal privacy failures are caught and returned as WP_Error.
	 * @throws Throwable Internal permission failures are caught and returned as WP_Error.
	 */
	private function restrict_new_archive_object( $service, $file_id, $purpose ) {
		$config = self::private_archive_config( $purpose );
		if ( ! is_array( $config ) ) {
			return new WP_Error( 'gdrive_folder_unavailable', 'The private archive purpose is invalid.' );
		}
		try {
			$token = null;
			$ids   = array();
			$seen  = array();
			for ( $page = 0; $page < 10; $page++ ) {
				$args = array(
					'fields'   => 'nextPageToken,permissions(id,type)',
					'pageSize' => 100,
				);
				if ( $token ) {
					$args['pageToken'] = $token;
				}
				$list = $service->permissions->listPermissions( $file_id, $args );
				foreach ( (array) $list->getPermissions() as $permission ) {
					if ( in_array( $permission->getType(), array( 'anyone', 'domain' ), true ) ) {
						$permission_id = (string) $permission->getId();
						if ( '' === $permission_id ) {
							throw new RuntimeException( 'Missing permission identity.' );
						}
						$ids[ $permission_id ] = true;
					}
				}
				$token = $list->getNextPageToken();
				if ( ! $token ) {
					break;
				}
				if ( isset( $seen[ $token ] ) || 9 === $page ) {
					throw new RuntimeException( 'Unbounded permission list.' );
				}
				$seen[ $token ] = true;
			}
			foreach ( array_keys( $ids ) as $permission_id ) {
				try {
					$service->permissions->delete( $file_id, $permission_id );
				} catch ( Throwable $error ) {
					// Concurrent initializers may already have removed this grant.
					if ( (int) $error->getCode() !== 404 ) {
						throw $error;
					}
				}
			}
			$private = $this->is_folder_private( $file_id );
			if ( true !== $private ) {
				throw new RuntimeException( 'Privacy verification failed.' );
			}
			return true;
		} catch ( Throwable $error ) {
			return new WP_Error( $config['object_privacy_error'], $config['object_privacy_message'], array( 'status' => 503 ) );
		}
	}

	/**
	 * Create and privatize one empty object within its reserved archive folder.
	 *
	 * @param mixed $service Drive service object.
	 * @param mixed $file_id Optional preallocated provider file identifier.
	 * @param mixed $file_name File name passed to the Drive SDK.
	 * @param mixed $mime_type MIME type passed to the Drive SDK.
	 * @param mixed $folder_id Reserved destination folder identifier.
	 * @param mixed $purpose Archive purpose passed to the purpose resolver.
	 * @return string|WP_Error Provider file identifier, or a finite error.
	 * @throws RuntimeException Internal identity failures are caught and returned as WP_Error.
	 */
	private function create_private_archive_placeholder( $service, $file_id, $file_name, $mime_type, $folder_id, $purpose ) {
		$config = self::private_archive_config( $purpose );
		if ( ! is_array( $config ) ) {
			return new WP_Error( 'gdrive_folder_unavailable', 'The private archive purpose is invalid.' );
		}
		$comparison_folder_id     = $folder_id;
		$stored_archive_folder_id = get_option( $config['option'] );
		if ( $comparison_folder_id !== $stored_archive_folder_id ) {
			return new WP_Error( $config['scope_error'], $config['scope_message'], array( 'status' => 409 ) );
		}
		try {
			$metadata = array(
				'name'     => $file_name,
				'mimeType' => $mime_type,
				'parents'  => array( $folder_id ),
			);
			if ( $file_id ) {
				$metadata['id'] = $file_id;
			}
			$created = $service->files->create( new Google_Service_Drive_DriveFile( $metadata ), array( 'fields' => 'id' ) );
			$id      = (string) $created->getId();
			if ( ! $id || ( $file_id && $id !== $file_id ) ) {
				throw new RuntimeException( 'Placeholder identity mismatch.' );
			}
			self::note_made( $id );
			$restricted = $this->restrict_new_archive_object( $service, $id, $purpose );
			if ( is_wp_error( $restricted ) ) {
				self::drop_placeholder( $service, $id, $purpose );
				return $restricted;
			}
			return $id;
		} catch ( Throwable $error ) {
			return new WP_Error( $config['placeholder_error'], $config['placeholder_message'], array( 'status' => 503 ) );
		}
	}

	/**
	 * Delete an object that got no bytes, where its purpose allows it.
	 *
	 * @param mixed $service Drive service object.
	 * @param mixed $file_id Provider file identifier.
	 * @param mixed $purpose Archive purpose, or null without one.
	 */
	private static function drop_placeholder( $service, $file_id, $purpose ): void {
		if ( empty( self::private_archive_config( $purpose )['delete_placeholder_on_failure'] ) ) {
			return;
		}
		try {
			$service->files->delete( $file_id );
		} catch ( Throwable $ignored ) {
			unset( $ignored );
		}
	}

	/**
	 * Resolve a private archive purpose only from its dedicated server option.
	 *
	 * @param mixed $folder_id Drive folder identifier to resolve.
	 * @param mixed $requested_purpose Explicit archive purpose, when supplied.
	 * @return string|WP_Error|null Purpose name, a finite error, or no match.
	 */
	private function resolve_private_archive_purpose( $folder_id, $requested_purpose = null ) {
		if ( null !== $requested_purpose ) {
			$config = self::private_archive_config( $requested_purpose );
			if ( ! is_array( $config ) ) {
				return new WP_Error( 'gdrive_folder_unavailable', 'The private archive purpose is invalid.' );
			}
			$comparison_folder_id     = $folder_id;
			$stored_archive_folder_id = get_option( $config['option'] );
			if ( $comparison_folder_id !== $stored_archive_folder_id ) {
				return new WP_Error( $config['scope_error'], $config['scope_message'], array( 'status' => 409 ) );
			}
			return $requested_purpose;
		}
		$matches = array();
		foreach ( array( 'subtitle', 'resource', 'upload' ) as $purpose ) {
			$config = self::private_archive_config( $purpose );
			$stored = get_option( $config['option'] );
			if ( self::is_valid_archive_folder_option( $stored ) && $folder_id === $stored ) {
				$matches[] = $purpose;
			}
		}
		if ( count( $matches ) > 1 ) {
			return new WP_Error( 'gdrive_archive_folder_ambiguous', 'The private archive folder identity is ambiguous.', array( 'status' => 409 ) );
		}
		return $matches ? $matches[0] : null;
	}

	/**
	 * Initialize a Drive resumable upload into one of the closed folders.
	 *
	 * @param mixed $file_name File name passed to the Drive SDK.
	 * @param mixed $file_mime_type MIME type passed to the Drive SDK.
	 * @param mixed $file_size Declared upload size sent to Drive.
	 * @param mixed $origin_url Optional request origin sent to Drive.
	 * @param mixed $folder_id Optional private archive folder; the closed folder for uploads without one.
	 * @param mixed $private_archive_purpose Optional reserved archive purpose.
	 * @return mixed Raw upload-session result; consumers validate the provider ticket or an error.
	 */
	public function get_resumable_upload_url( $file_name, $file_mime_type, $file_size, $origin_url, $folder_id = null, $private_archive_purpose = null ) {
		if ( ! $this->is_authorized() ) {
			return new WP_Error( 'not_authorized', $this->get_authorization_error_message() );
		}

		$client = $this->require_client();
		if ( is_wp_error( $client ) ) {
			return $client;
		}
		if ( null === $folder_id ) {
			$folder_id = $this->ensure_upload_folder();
			if ( is_wp_error( $folder_id ) ) {
				return $folder_id;
			}
			$private_archive_purpose = 'upload';
		}
		$folder_id = (string) $folder_id;
		if ( ! preg_match( '/^[A-Za-z0-9_-]+$/', $folder_id ) ) {
			return new WP_Error( 'no_folder_id', 'Google Drive Folder ID is not configured.' );
		}

		$private_archive_purpose = $this->resolve_private_archive_purpose( $folder_id, $private_archive_purpose );
		if ( is_wp_error( $private_archive_purpose ) ) {
			return $private_archive_purpose;
		}
		if ( null === $private_archive_purpose ) {
			return new WP_Error( 'gdrive_folder_unavailable', 'Uploads go only to the closed folders of the Library.' );
		}

		$access_token = $this->get_access_token();
		if ( ! $access_token ) {
			return new WP_Error( 'no_token', $this->get_authorization_error_message() );
		}

		// Pre-allocate a file ID so we can stage it in the DB immediately.
		$service = new Google_Service_Drive( $client );
		try {
			$id_response = $service->files->generateIds( array( 'count' => 1 ) );
			$file_id     = $id_response->getIds()[0];
		} catch ( Throwable $e ) {
			return new WP_Error( 'gdrive_error', 'Failed to generate file ID: ' . $e->getMessage() );
		}

		$placeholder = $this->create_private_archive_placeholder( $service, $file_id, $file_name, $file_mime_type, $folder_id, $private_archive_purpose );
		if ( is_wp_error( $placeholder ) ) {
			return $placeholder;
		}
		$url = 'https://www.googleapis.com/upload/drive/v3/files/' . rawurlencode( $file_id ) . '?uploadType=resumable';

		$headers = array(
			'Authorization'           => 'Bearer ' . $access_token,
			'Content-Type'            => 'application/json; charset=UTF-8',
			'X-Upload-Content-Type'   => $file_mime_type,
			// Bind the server-declared exact byte count to the provider
			// session as well. Completion still re-verifies size server-side;
			// this header only narrows what the client can put into the session.
			'X-Upload-Content-Length' => (string) max( 1, (int) $file_size ),
		);

		if ( $origin_url ) {
			$headers['Origin'] = $origin_url;
		}

		$response = wp_remote_request(
			$url,
			array(
				'method'  => 'PATCH',
				'headers' => $headers,
				'body'    => '{}',
				'timeout' => 15,
			)
		);

		if ( is_wp_error( $response ) ) {
			self::drop_placeholder( $service, $file_id, $private_archive_purpose );
			return $response;
		}

		$response_code = wp_remote_retrieve_response_code( $response );
		if ( 200 === $response_code ) {
			$location = wp_remote_retrieve_header( $response, 'location' );
			if ( $location ) {
				// The id was picked here, so whatever arrives under it is the Library's.
				self::note_made( (string) $file_id );
				return array(
					'upload_url' => $location,
					'file_id'    => $file_id,
				);
			}
		}

		self::drop_placeholder( $service, $file_id, $private_archive_purpose );
		return new WP_Error( 'upload_init_failed', 'Failed to initialize resumable upload. Code: ' . $response_code . ' Body: ' . wp_remote_retrieve_body( $response ) );
	}

	/**
	 * Create one owner-only placeholder and initialize its resumable PDF upload.
	 *
	 * The placeholder has no parent so no shared-folder permissions can expose
	 * plaintext before the private import processor encrypts it.
	 *
	 * @param int         $file_size Exact declared upload size in bytes.
	 * @param string|null $origin_url Optional trusted request origin.
	 * @return array{upload_url:string,file_id:string}|WP_Error Upload session or a finite refusal.
	 */
	public function get_private_pdf_resumable_upload_url( int $file_size, ?string $origin_url = null ): array|WP_Error {
		$unavailable = static function (): WP_Error {
			return new WP_Error(
				'gdrive_private_pdf_upload_unavailable',
				'The private PDF upload could not be prepared safely.',
				array( 'status' => 503 )
			);
		};
		if ( $file_size < 1 || ( null !== $origin_url && false !== strpbrk( $origin_url, "\r\n" ) ) ) {
			return new WP_Error(
				'gdrive_private_pdf_upload_invalid',
				'The private PDF upload request is invalid.',
				array( 'status' => 400 )
			);
		}

		try {
			if ( ! $this->is_authorized() ) {
				return $unavailable();
			}
			$client       = $this->get_client();
			$access_token = $this->get_access_token();
			if ( ! $client || ! is_string( $access_token ) || '' === $access_token ) {
				return $unavailable();
			}
			$service = $this->new_drive_service( $client );
			if ( ! isset( $service->files ) || ! method_exists( $service->files, 'generateIds' ) || ! method_exists( $service->files, 'create' ) ) {
				return $unavailable();
			}
			$id_response = $service->files->generateIds( array( 'count' => 1 ) );
			if ( ! is_object( $id_response ) || ! method_exists( $id_response, 'getIds' ) ) {
				return $unavailable();
			}
			$ids = $id_response->getIds();
			if ( ! is_array( $ids ) || 1 !== count( $ids ) || array( 0 ) !== array_keys( $ids ) || ! is_string( $ids[0] )
				|| 1 !== preg_match( '/^[A-Za-z0-9_-]{1,255}$/D', $ids[0] ) ) {
				return $unavailable();
			}
			$file_id = $ids[0];
			$created = $service->files->create(
				new Google_Service_Drive_DriveFile(
					array(
						'id'       => $file_id,
						'name'     => 'free-library-private-upload-' . $file_id . '.pdf',
						'mimeType' => 'application/pdf',
					)
				),
				array(
					'fields'                  => 'id',
					'ignoreDefaultVisibility' => true,
				)
			);
			if ( ! is_object( $created ) || ! method_exists( $created, 'getId' ) || $created->getId() !== $file_id ) {
				return $unavailable();
			}
			self::note_made( $file_id );
		} catch ( Throwable $error ) {
			return $unavailable();
		}

		$owner_only = $this->assert_private_pdf_upload_is_owner_only( $file_id );
		if ( true !== $owner_only ) {
			return $owner_only;
		}

		$url     = 'https://www.googleapis.com/upload/drive/v3/files/' . rawurlencode( $file_id ) . '?uploadType=resumable';
		$headers = array(
			'Authorization'           => 'Bearer ' . $access_token,
			'Content-Type'            => 'application/json; charset=UTF-8',
			'X-Upload-Content-Type'   => 'application/pdf',
			'X-Upload-Content-Length' => (string) $file_size,
		);
		if ( null !== $origin_url && '' !== $origin_url ) {
			$headers['Origin'] = $origin_url;
		}
		try {
			$response = wp_remote_request(
				$url,
				array(
					'method'      => 'PATCH',
					'headers'     => $headers,
					'body'        => '{}',
					'timeout'     => 15,
					'redirection' => 0,
				)
			);
			if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
				return $unavailable();
			}
			$location = wp_remote_retrieve_header( $response, 'location' );
			if ( ! is_string( $location ) || '' === trim( $location ) ) {
				return $unavailable();
			}
		} catch ( Throwable $error ) {
			return $unavailable();
		}

		return array(
			'upload_url' => $location,
			'file_id'    => $file_id,
		);
	}

	/**
	 * Note a file, never a folder, as made by the Library: only such a file may
	 * ever be deleted from Drive (ADR-0199).
	 *
	 * @param string $file_id Drive file identifier.
	 */
	private static function note_made( string $file_id ): void {
		if ( class_exists( 'Free_Library_Stored_Files_Table' ) ) {
			Free_Library_Stored_Files_Table::note_origin( 'google_drive', $file_id, 'library' );
		}
	}

	/**
	 * Verify a fresh, complete Drive permission listing contains only one owner.
	 *
	 * @param string $file_id Exact Drive file identifier.
	 * @return true|WP_Error True only when the sole permission is user/owner.
	 */
	public function assert_private_pdf_upload_is_owner_only( string $file_id ): bool|WP_Error {
		$unavailable = static function (): WP_Error {
			return new WP_Error(
				'gdrive_private_pdf_privacy_unverifiable',
				'The private PDF sharing state could not be verified.',
				array( 'status' => 503 )
			);
		};
		if ( 1 !== preg_match( '/^[A-Za-z0-9_-]{1,255}$/D', $file_id ) ) {
			return $unavailable();
		}

		try {
			if ( ! $this->is_authorized() ) {
				return $unavailable();
			}
			$client = $this->get_client();
			if ( ! $client ) {
				return $unavailable();
			}
			$service = $this->new_drive_service( $client );
			if ( ! isset( $service->permissions ) || ! method_exists( $service->permissions, 'listPermissions' ) ) {
				return $unavailable();
			}

			$page_token       = null;
			$seen_page_tokens = array();
			$permission_count = 0;
			$owner_count      = 0;
			$other_count      = 0;
			for ( $page = 0; $page < 10; $page++ ) {
				$args = array(
					'fields'   => 'nextPageToken,permissions(id,type,role)',
					'pageSize' => 100,
				);
				if ( null !== $page_token ) {
					$args['pageToken'] = $page_token;
				}
				$permission_page = $service->permissions->listPermissions( $file_id, $args );
				if ( ! is_object( $permission_page ) || ! method_exists( $permission_page, 'getPermissions' ) || ! method_exists( $permission_page, 'getNextPageToken' ) ) {
					return $unavailable();
				}
				$permissions = $permission_page->getPermissions();
				$next_token  = $permission_page->getNextPageToken();
				if ( ! is_array( $permissions ) || ( null !== $next_token && ! is_string( $next_token ) ) ) {
					return $unavailable();
				}
				$expected_index = 0;
				foreach ( $permissions as $index => $permission ) {
					if ( $index !== $expected_index || ! is_object( $permission ) || ! method_exists( $permission, 'getType' ) || ! method_exists( $permission, 'getRole' ) ) {
						return $unavailable();
					}
					++$expected_index;
					try {
						$type = $permission->getType();
						$role = $permission->getRole();
					} catch ( Throwable $error ) {
						return $unavailable();
					}
					if ( ! is_string( $type ) || '' === $type || ! is_string( $role ) || '' === $role ) {
						return $unavailable();
					}
					++$permission_count;
					if ( 'user' === $type && 'owner' === $role ) {
						++$owner_count;
					} else {
						++$other_count;
					}
				}

				if ( null === $next_token ) {
					break;
				}
				if ( '' === trim( $next_token ) ) {
					return $unavailable();
				}
				if ( isset( $seen_page_tokens[ $next_token ] ) || 9 === $page ) {
					return $unavailable();
				}
				$seen_page_tokens[ $next_token ] = true;
				$page_token                      = $next_token;
			}
		} catch ( Throwable $error ) {
			return $unavailable();
		}

		return $permission_count > 0 && 1 === $owner_count && 0 === $other_count ? true : $unavailable();
	}

	/**
	 * Prove a folder grants no public or domain-wide access.
	 *
	 * Skipping the `anyone` grant on upload is not privacy: a file inside a
	 * publicly or domain-shared folder is exposed through inheritance. Raw
	 * subtitle bytes must never be uploaded under such a root.
	 *
	 * @param mixed $folder_id Configured Drive folder identifier.
	 * @return true|false|WP_Error True when restricted, false when
	 *                              public/domain-shared, error when unverifiable.
	 */
	public function is_folder_private( $folder_id ) {
		if ( ! $this->is_authorized() ) {
			return new WP_Error( 'not_authorized', $this->get_authorization_error_message() );
		}
		if ( ! is_string( $folder_id ) || ! preg_match( '/^[A-Za-z0-9_-]+$/', $folder_id ) ) {
			return new WP_Error( 'gdrive_folder_invalid', 'The configured Google Drive folder is invalid.' );
		}
		$client = $this->require_client();
		if ( is_wp_error( $client ) ) {
			return $client;
		}

		try {
			$service     = $this->new_drive_service( $client );
			$permissions = $service->permissions->listPermissions(
				$folder_id,
				array(
					'fields'   => 'nextPageToken,permissions(id,type,role)',
					'pageSize' => 100,
				)
			);
		} catch ( Throwable $e ) {
			error_log( 'Free Library GDrive Folder Privacy Error: ' . $e->getMessage() );
			return new WP_Error( 'gdrive_folder_privacy_unverifiable', 'The Drive folder sharing state could not be verified.' );
		}
		if ( ! $permissions || ! method_exists( $permissions, 'getPermissions' ) ) {
			return new WP_Error( 'gdrive_folder_privacy_unverifiable', 'The Drive folder sharing state could not be verified.' );
		}
		$grant_types = array();
		// Page through every grant: a public/domain permission past the first
		// page must never be missed. The page cap keeps this bounded; beyond
		// it the folder is treated as unverifiable, never as private.
		$pages = 0;
		do {
			++$pages;
			if ( ! method_exists( $permissions, 'getPermissions' ) ) {
				return new WP_Error( 'gdrive_folder_privacy_unverifiable', 'The Drive folder sharing state could not be verified.' );
			}
			try {
				$grants     = $permissions->getPermissions();
				$next_token = method_exists( $permissions, 'getNextPageToken' ) ? $permissions->getNextPageToken() : null;
			} catch ( Throwable $e ) {
				return new WP_Error( 'gdrive_folder_privacy_unverifiable', 'The Drive folder sharing state could not be verified.' );
			}
			if ( ! is_array( $grants ) ) {
				return new WP_Error( 'gdrive_folder_privacy_unverifiable', 'The Drive folder sharing state could not be verified.' );
			}
			foreach ( $grants as $grant ) {
				if ( ! is_object( $grant ) || ! method_exists( $grant, 'getType' ) ) {
					return new WP_Error( 'gdrive_folder_privacy_unverifiable', 'The Drive folder sharing state could not be verified.' );
				}
				try {
					$grant_types[] = (string) $grant->getType();
				} catch ( Throwable $e ) {
					return new WP_Error( 'gdrive_folder_privacy_unverifiable', 'The Drive folder sharing state could not be verified.' );
				}
			}
			if ( null === $next_token || '' === (string) $next_token ) {
				break;
			}
			if ( $pages >= 10 ) {
				return new WP_Error( 'gdrive_folder_privacy_unverifiable', 'The Drive folder sharing state could not be verified.' );
			}
			try {
				$service     = $this->new_drive_service( $client );
				$permissions = $service->permissions->listPermissions(
					$folder_id,
					array(
						'fields'    => 'nextPageToken,permissions(id,type,role)',
						'pageSize'  => 100,
						'pageToken' => (string) $next_token,
					)
				);
			} catch ( Throwable $e ) {
				error_log( 'Free Library GDrive Folder Privacy Error: ' . $e->getMessage() );
				return new WP_Error( 'gdrive_folder_privacy_unverifiable', 'The Drive folder sharing state could not be verified.' );
			}
			if ( ! $permissions ) {
				return new WP_Error( 'gdrive_folder_privacy_unverifiable', 'The Drive folder sharing state could not be verified.' );
			}
		} while ( true );
		return self::are_folder_grants_private( $grant_types );
	}

	/**
	 * Update the existing public sharing grants.
	 *
	 * @param mixed $file_id Drive file identifier.
	 * @param mixed $visibility Requested visibility.
	 * @return true|WP_Error
	 */
	public function set_file_visibility( $file_id, $visibility ) {
		if ( ! $this->is_authorized() ) {
			return new WP_Error( 'not_authorized', $this->get_authorization_error_message() );
		}
		$client = $this->require_client();
		if ( is_wp_error( $client ) ) {
			return $client;
		}

		try {
			$service            = $this->new_drive_service( $client );
			$public_permissions = array();
			$page_token         = null;
			$seen_page_tokens   = array();
			for ( $page = 0; $page < 10; $page++ ) {
				$arguments = array(
					'fields'   => 'nextPageToken,permissions(id,type,role)',
					'pageSize' => 100,
				);
				if ( null !== $page_token ) {
					$arguments['pageToken'] = $page_token;
				}
				$permissions = $service->permissions->listPermissions( $file_id, $arguments );
				if ( ! is_object( $permissions ) || ! method_exists( $permissions, 'getPermissions' ) ) {
					return new WP_Error( 'gdrive_visibility_failed', 'The Google Drive permissions could not be read.' );
				}
				$page_permissions = $permissions->getPermissions();
				$next_token       = method_exists( $permissions, 'getNextPageToken' ) ? $permissions->getNextPageToken() : null;
				if ( ! is_array( $page_permissions ) || ( null !== $next_token && ! is_string( $next_token ) ) ) {
					return new WP_Error( 'gdrive_visibility_failed', 'The Google Drive permissions could not be read.' );
				}
				foreach ( $page_permissions as $permission ) {
					if ( is_object( $permission ) && method_exists( $permission, 'getType' ) && 'anyone' === $permission->getType() ) {
						$public_permissions[] = $permission;
					}
				}
				if ( null === $next_token ) {
					break;
				}
				if ( '' === trim( $next_token ) || isset( $seen_page_tokens[ $next_token ] ) || 9 === $page ) {
					return new WP_Error( 'gdrive_visibility_failed', 'The Google Drive permissions could not be read.' );
				}
				$seen_page_tokens[ $next_token ] = true;
				$page_token                      = $next_token;
			}

			if ( 'public' === $visibility && empty( $public_permissions ) ) {
				$permission = new Google_Service_Drive_Permission(
					array(
						'type' => 'anyone',
						'role' => 'reader',
					)
				);
				$service->permissions->create( $file_id, $permission, array( 'fields' => 'id' ) );
			} elseif ( 'public' !== $visibility ) {
				foreach ( $public_permissions as $permission ) {
					$service->permissions->delete( $file_id, $permission->getId() );
				}
			}
			return true;
		} catch ( Throwable $e ) {
			return new WP_Error( 'gdrive_visibility_failed', $e->getMessage() );
		}
	}
}

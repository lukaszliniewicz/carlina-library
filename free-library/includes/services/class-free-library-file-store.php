<?php
/**
 * Keeping one new file in the Library's own storage.
 *
 * An upload and a copy from a source store a file the same way: it is encrypted
 * by the site's rule and then written to this server or to Google Drive. A file
 * for the bucket is stored as it is: the bucket is private (ADR-0200).
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Store a file, or take back what was stored just now.
 *
 * @phpstan-type StoredFile array{source_type:'local_file'|'google_drive',source_value:string,is_encrypted:bool,name:string,size:int,written_through?:bool}
 */
final class Free_Library_File_Store {
	/**
	 * Drive client, or null to use the plugin's own.
	 *
	 * @var object|null
	 */
	private $drive;

	/**
	 * Bucket storage, or null to use the plugin's own.
	 *
	 * @var Free_Library_Bucket_Storage|null
	 */
	private $bucket;

	/**
	 * Capture the Drive client and the bucket storage.
	 *
	 * @param object|null                      $drive  Drive client with is_authorized(), upload_file() and delete_file().
	 * @param Free_Library_Bucket_Storage|null $bucket Bucket storage.
	 */
	public function __construct( ?object $drive = null, ?object $bucket = null ) {
		$this->drive  = $drive;
		$this->bucket = $bucket;
	}

	/**
	 * Where new uploads go: the chosen place while it can be used, and else this
	 * server. Until a place is chosen, the old switch for Drive decides.
	 *
	 * @return 'server'|'google_drive'|'bucket'
	 */
	public function destination(): string {
		$chosen = self::chosen();
		if ( 'server' === $chosen ) {
			return 'server';
		}
		if ( 'bucket' === $chosen ) {
			return '' === $this->bucket()->unusable() ? 'bucket' : 'server';
		}
		// Drive is asked only where it was asked for.
		if ( '' === $chosen && '1' !== get_option( 'free_library_gdrive_only_uploads' ) ) {
			return 'server';
		}
		$drive = $this->drive();
		return $drive && $drive->is_authorized() ? 'google_drive' : 'server';
	}

	/**
	 * The place somebody chose for uploads.
	 *
	 * @return 'server'|'google_drive'|'bucket'|'' Empty while none is chosen.
	 */
	public static function chosen(): string {
		$chosen = get_option( 'free_library_upload_storage' );
		return in_array( $chosen, array( 'server', 'google_drive', 'bucket' ), true ) ? $chosen : '';
	}

	/**
	 * Encrypt by the site's rule and store.
	 *
	 * @param string $path        Readable file. It is copied, not moved.
	 * @param string $name        File name, without `.enc`.
	 * @param string $media_type  Media type of the content.
	 * @param bool   $private     Whether only the Library may hand it out.
	 * @param string $provider    `auto` for the setting for uploads, `google_drive`, `bucket` or `local`.
	 * @param bool   $keep_failed Whether an encrypted temporary file stays when storing fails, for an upload to be looked into.
	 * @param bool   $compare     Whether the original may go for the sake of this copy: one elsewhere is read back, and one on
	 *                            the server is written through to the disk. `written_through` says whether that was confirmed.
	 * @return array<string,mixed>|WP_Error The stored file, or why it was not stored.
	 * @phpstan-return StoredFile|WP_Error
	 */
	public function put( string $path, string $name, string $media_type, bool $private, string $provider = 'auto', bool $keep_failed = false, bool $compare = false ) {
		$target = 'auto' === $provider ? $this->destination() : $provider;
		if ( 'bucket' === $target ) {
			// Subtitles stay on the server, where they are read whole in many places.
			if ( 'text/vtt' !== $media_type && 1 !== preg_match( '/\.(vtt|srt)$/i', $name ) ) {
				return $this->put_in_bucket( $path, $name, $media_type, $compare );
			}
			$target  = 'local';
			$private = true;
		}
		$use_drive = 'google_drive' === $target;
		$drive     = $use_drive ? $this->drive() : null;
		if ( $use_drive && ( ! $drive || ! $drive->is_authorized() ) ) {
			return new WP_Error( 'gdrive_error', 'Google Drive is not configured for original-file storage.', array( 'status' => 500 ) );
		}
		$size = filesize( $path );
		if ( false === $size ) {
			return new WP_Error( 'upload_failed', 'Local upload failed.', array( 'status' => 500 ) );
		}
		$temporary = null;
		if ( free_library_should_encrypt( $media_type, $size, $name ) ) {
			$temporary = $this->encrypted_copy( $path, $name, $size );
			if ( is_wp_error( $temporary ) ) {
				return $temporary;
			}
			$path       = $temporary;
			$name      .= '.enc';
			$media_type = 'application/octet-stream';
			$size       = (int) filesize( $path );
		}

		if ( $drive ) {
			$result = $drive->upload_file( $path, $name, $media_type, 1 * 1024 * 1024, $private );
			$stored = is_wp_error( $result ) ? self::drive_failure( $result ) : $result['id'];
		} else {
			if ( ! class_exists( 'Free_Library_Local_Storage' ) ) {
				require_once __DIR__ . '/class-free-library-local-storage.php';
			}
			$result = ( new Free_Library_Local_Storage() )->upload_file(
				array(
					'name'     => $name,
					'tmp_name' => $path,
					'type'     => $media_type,
				),
				null,
				null,
				$private ? 'private' : 'public'
			);
			$stored = is_wp_error( $result ) ? self::local_failure( $result ) : $result;
		}
		if ( null !== $temporary && ( ! is_wp_error( $stored ) || ! $keep_failed ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- The temporary file made above.
			unlink( $temporary );
		}
		if ( is_wp_error( $stored ) ) {
			return $stored;
		}
		return array(
			'source_type'  => $drive ? 'google_drive' : 'local_file',
			'source_value' => $stored,
			'is_encrypted' => null !== $temporary,
			'name'         => $name,
			'size'         => $size,
		) + ( $drive || ! $compare ? array() : array( 'written_through' => ( new Free_Library_Local_Storage() )->write_through( $stored ) ) );
	}

	/**
	 * Remove what put() stored, when no row could be written for it.
	 *
	 * @param array<string,mixed> $stored Answer of put().
	 * @return bool Whether it is gone.
	 */
	public function discard( array $stored ): bool {
		if ( 'google_drive' === $stored['source_type'] ) {
			$drive = $this->drive();
			return null !== $drive && true === $drive->delete_file( $stored['source_value'] );
		}
		if ( ! class_exists( 'Free_Library_Local_Storage' ) ) {
			require_once __DIR__ . '/class-free-library-local-storage.php';
		}
		if ( str_starts_with( (string) $stored['source_value'], 'bucket://' ) ) {
			return 'ok' === $this->bucket()->delete( $stored['source_value'] )['state'];
		}
		return true === ( new Free_Library_Local_Storage() )->delete_file( $stored['source_value'] );
	}

	/**
	 * Store a file in the bucket, private and unencrypted, under the name a
	 * protected upload would get.
	 *
	 * @param string $path       Readable file.
	 * @param string $name       File name.
	 * @param string $media_type Media type.
	 * @param bool   $compare    Whether the copy is read back.
	 * @return array<string,mixed>|WP_Error
	 * @phpstan-return StoredFile|WP_Error
	 */
	private function put_in_bucket( string $path, string $name, string $media_type, bool $compare ) {
		if ( ! class_exists( 'Free_Library_Local_Storage' ) ) {
			require_once __DIR__ . '/class-free-library-local-storage.php';
		}
		if ( ! ( new Free_Library_Local_Storage( false ) )->accepts( $name, $path, $media_type ) ) {
			return self::local_failure( new WP_Error( 'security_error' ) );
		}
		// phpcs:ignore WordPress.DateTime.RestrictedFunctions.date_date -- The same date folders as on the server; a path component, not a displayed date.
		$stored = $this->bucket()->put( $path, Free_Library_Bucket_Storage::SCHEME . date( 'Y/m' ) . '/' . sanitize_file_name( $name ), $media_type, $compare );
		if ( 'ok' !== $stored['state'] ) {
			return new WP_Error( 'upload_failed', Free_Library_Bucket_Storage::explain( 'bucket_folder_gone' === $stored['code'] ? $stored['code'] : 'upload_failed' ), array( 'status' => 503 ) );
		}
		return array(
			'source_type'  => 'local_file',
			'source_value' => $stored['reference'],
			'is_encrypted' => false,
			'name'         => $name,
			'size'         => $stored['size'],
		);
	}

	/** The bucket storage. */
	private function bucket(): Free_Library_Bucket_Storage {
		if ( null === $this->bucket ) {
			if ( ! class_exists( 'Free_Library_Bucket_Storage', false ) ) {
				require_once __DIR__ . '/class-free-library-bucket-storage.php';
			}
			$this->bucket = new Free_Library_Bucket_Storage();
		}
		return $this->bucket;
	}

	/**
	 * Refuse incomplete encryption without exposing local filesystem details.
	 */
	private static function encryption_error(): WP_Error {
		return new WP_Error( 'encryption_error', __( 'The uploaded file could not be encrypted safely.', 'free-library' ), array( 'status' => 500 ) );
	}

	/**
	 * Say why local storage did not take a file.
	 *
	 * @param WP_Error $result Refusal of the local storage.
	 */
	private static function local_failure( WP_Error $result ): WP_Error {
		if ( 'security_error' === $result->get_error_code() && class_exists( 'Free_Library_Local_Storage' ) ) {
			return new WP_Error(
				'unsupported_file_type',
				__( 'The local storage driver does not accept this file type.', 'free-library' ),
				array(
					'status'              => 415,
					'accepted_extensions' => Free_Library_Local_Storage::allowed_extensions(),
				)
			);
		}
		if ( str_starts_with( (string) $result->get_error_code(), 'free_library_private_root_' ) ) {
			return new WP_Error( 'no_private_folder', __( 'The file was not stored, because the Library has no private folder on this server. An administrator can name one with FREE_LIBRARY_PRIVATE_MEDIA_DIR in wp-config.php.', 'free-library' ), array( 'status' => 500 ) );
		}
		return new WP_Error( 'upload_failed', 'Local upload failed.', array( 'status' => 500 ) );
	}

	/**
	 * Prepare one complete encrypted temporary file before any storage handoff.
	 *
	 * The caller retains its input. Only an incomplete temporary file allocated
	 * here is eligible for cleanup.
	 *
	 * @param string $file_path     Validated plaintext path.
	 * @param string $file_name     Filename hint for the owned temporary file.
	 * @param int    $expected_size Validated original plaintext byte count.
	 * @return string|WP_Error Complete encrypted temporary path or refusal.
	 */
	private function encrypted_copy( string $file_path, string $file_name, int $expected_size ): string|WP_Error {
		$memory_limit = wp_convert_hr_to_bytes( (string) ini_get( 'memory_limit' ) );
		if ( $memory_limit > 0 ) {
			// Whole-file FLG1 encryption holds plaintext, ciphertext and the
			// concatenated result at once; refuse a source that cannot fit a
			// quarter of the available worker memory instead of fatalling.
			$maximum_source = intdiv( $memory_limit, 4 );
			if ( $expected_size > $maximum_source ) {
				return new WP_Error(
					'upload_encryption_too_large',
					__( 'The file is too large to encrypt within the available memory.', 'free-library' ),
					array(
						'status'        => 413,
						'maximum_bytes' => $maximum_source,
					)
				);
			}
		}
		$temp_file = false;
		$complete  = false;
		try {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Native read failure is checked below and returned without a local path-bearing warning.
			$content = @file_get_contents( $file_path );
			if ( ! is_string( $content ) || $expected_size < 1 || strlen( $content ) !== $expected_size ) {
				return self::encryption_error();
			}
			/**
			 * Admit the optional helper result before allocating or publishing encrypted bytes.
			 *
			 * @var mixed $encrypted_content
			 */
			$encrypted_content = free_library_encrypt( $content );
			unset( $content );
			if ( is_wp_error( $encrypted_content ) ) {
				return $encrypted_content;
			}
			if ( ! is_string( $encrypted_content ) || '' === $encrypted_content ) {
				return self::encryption_error();
			}

			if ( ! function_exists( 'wp_tempnam' ) ) {
				require_once ABSPATH . 'wp-admin/includes/file.php';
			}
			$temp_file = wp_tempnam( $file_name );
			if ( '' === $temp_file ) {
				return self::encryption_error();
			}
			$encrypted_size = strlen( $encrypted_content );
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- The complete native write and fresh file size are checked before handing off the owned temporary file.
			$written = @file_put_contents( $temp_file, $encrypted_content );
			if ( $written !== $encrypted_size ) {
				return self::encryption_error();
			}
			clearstatcache( true, $temp_file );
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- An unavailable postimage refuses the handoff without exposing the private temporary path.
			$actual_size = @filesize( $temp_file );
			if ( $actual_size !== $encrypted_size ) {
				return self::encryption_error();
			}
			$complete = true;
			return $temp_file;
		} catch ( Throwable $error ) {
			return self::encryption_error();
		} finally {
			if ( ! $complete && is_string( $temp_file ) && '' !== $temp_file ) {
				try {
					// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Only this operation's incomplete, unreferenced temporary file is removed; failed cleanup preserves the original refusal.
					@unlink( $temp_file );
				} catch ( Throwable $cleanup_error ) {
					unset( $cleanup_error );
				}
			}
		}
	}

	/**
	 * The answer to a refused Drive upload. Of what Drive says, only the shared
	 * folder is passed on, because an administrator can close it again.
	 *
	 * @param WP_Error $result Refusal of the Drive client.
	 */
	private static function drive_failure( WP_Error $result ): WP_Error {
		$shared = 'upload_folder_not_private' === $result->get_error_code();
		return new WP_Error( $shared ? 'upload_folder_not_private' : 'upload_failed', $shared ? $result->get_error_message() : 'GDrive upload failed.', array( 'status' => 500 ) );
	}

	/**
	 * The Drive client, when the plugin has one.
	 */
	private function drive(): ?object {
		if ( null === $this->drive && class_exists( 'Free_Library_Google_Drive_API' ) ) {
			$this->drive = Free_Library_Google_Drive_API::instance();
		}
		return $this->drive;
	}
}

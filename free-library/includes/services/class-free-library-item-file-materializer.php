<?php
/**
 * Internal service for bounded item-file byte materialization.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-free-library-audio-signature.php';

/**
 * Bounded byte materialization for raw version rows already admitted by a
 * caller. This class acquires and validates bytes; it does not authorize a
 * version or grant a delivery path.
 *
 * @phpstan-type FileMaterializerErrorFactory callable(string,int,array<string,mixed>):WP_Error
 */
final class Free_Library_Item_File_Materializer {

	const MAX_PDF_BYTES  = 104857600;
	const MAX_EPUB_BYTES = 104857600;

	/**
	 * Raw Drive API injection; object use is established by drive_api().
	 *
	 * @var mixed
	 */
	private $drive_api;
	/**
	 * Raw local storage injection; object use is established by local_storage().
	 *
	 * @var mixed
	 */
	private $local_storage;
	/**
	 * Shared owner of the existing file-command error envelope.
	 *
	 * @var callable
	 * @phpstan-var callable(string,int,array<string,mixed>):WP_Error
	 */
	private $error_factory;

	/**
	 * Store raw adapter injections and the required file-command error factory.
	 * No provider, filesystem, authorization, or database work occurs here.
	 *
	 * @param mixed    $drive_api Raw injectable Drive API value.
	 * @param mixed    $local_storage Raw injectable local-storage value.
	 * @param callable $error_factory Shared file-command error envelope.
	 * @phpstan-param FileMaterializerErrorFactory $error_factory
	 */
	public function __construct( mixed $drive_api, mixed $local_storage, callable $error_factory ) {
		$this->drive_api     = $drive_api;
		$this->local_storage = $local_storage;
		$this->error_factory = $error_factory;
	}

	/**
	 * Bounded staged-EPUB materialization with fail-closed provider metadata
	 * parity to the cover service: unknown/failed ID, MIME, or size metadata
	 * fails closed, and encrypted staged bytes are actually decrypted before
	 * EPUB validation. Local/media reads are size-bounded before loading bytes.
	 *
	 * @param object $staged Raw version row admitted by its caller; source properties remain dynamic.
	 * @return array{path:string,bytes:int,sha256:string,own:bool}|WP_Error Validated plaintext bytes.
	 */
	public function materialize_epub( $staged ) {
		$source_type  = strtolower( trim( (string) ( $staged->source_type ?? '' ) ) );
		$source_value = trim( (string) ( $staged->source_value ?? '' ) );
		$is_encrypted = (int) ( $staged->is_encrypted ?? 0 ) > 0;
		if ( 'google_drive' === $source_type ) {
			$api = $this->drive_api();
			if ( ! $api || ! method_exists( $api, 'is_authorized' ) || ! method_exists( $api, 'download_file_to_path_bounded' ) ) {
				return $this->invalid( 'item_file_provider_unavailable', 503 );
			}
			try {
				if ( ! $api->is_authorized() ) {
					return $this->invalid( 'item_file_provider_unavailable', 503 );
				}
			} catch ( Throwable $error ) {
				return $this->invalid( 'item_file_provider_unavailable', 503 );
			}
			if ( ! method_exists( $api, 'get_file_details' ) ) {
				return $this->invalid( 'item_file_provider_unavailable', 503 );
			}
			try {
				$details = $api->get_file_details( $source_value, 'id,mimeType,size' );
			} catch ( Throwable $error ) {
				return $this->invalid( 'item_file_provider_unavailable', 502 );
			}
			if ( is_wp_error( $details ) || ! $details ) {
				return $this->invalid( 'item_file_provider_unavailable', 502 );
			}
			$provider_id = $this->detail_value( $details, 'id', 'getId' );
			if ( '' === $provider_id ) {
				return $this->invalid( 'item_file_provider_unavailable', 502 );
			}
			if ( ! hash_equals( $source_value, $provider_id ) ) {
				return $this->invalid( 'item_file_provider_conflict', 409 );
			}
			$provider_size = $this->detail_integer( $details, 'size', 'getSize' );
			if ( $provider_size < 1 ) {
				return $this->invalid( 'item_file_provider_size_unavailable', 502 );
			}
			if ( $provider_size > self::MAX_EPUB_BYTES ) {
				return $this->invalid( 'item_file_size_limit', 413 );
			}
			if ( ! $is_encrypted ) {
				$provider_mime = strtolower( trim( (string) $this->detail_value( $details, 'mimeType', 'getMimeType' ) ) );
				if ( '' === $provider_mime || ! in_array( $this->mime_token( $provider_mime ), array( 'application/epub+zip', 'application/x-epub+zip', 'application/epub' ), true ) ) {
					return $this->invalid( 'item_file_invalid_mime', 415 );
				}
			}
			$cipher_path = $this->create_temp_file( 'free-library-attach-epub-' . (int) $staged->id . '.epub' );
			if ( ! $cipher_path ) {
				return $this->invalid( 'item_file_temp_file_failed', 500 );
			}
			try {
				$downloaded = $api->download_file_to_path_bounded( $source_value, $cipher_path, self::MAX_EPUB_BYTES );
			} catch ( Throwable $error ) {
				@unlink( $cipher_path );
				return $this->invalid( 'item_file_download_failed', 502 );
			}
			if ( is_wp_error( $downloaded ) ) {
				@unlink( $cipher_path );
				if ( 'gdrive_bounded_download_limit' === $downloaded->get_error_code() ) {
					return $this->invalid( 'item_file_size_limit', 413 );
				}
				return $this->invalid( 'item_file_download_failed', 502 );
			}
			if ( ! is_int( $downloaded ) || $downloaded < 1 || $downloaded !== $provider_size ) {
				@unlink( $cipher_path );
				return $this->invalid( 'item_file_provider_conflict', 409 );
			}
			if ( ! $is_encrypted ) {
				return $this->validate_epub_path( $cipher_path, true );
			}
			// Encrypted staged bytes must be decrypted before EPUB
			// validation; ciphertext is never hash-verified.
			$plain = $this->decrypt_file_to_temp( $cipher_path, 'free-library-attach-epub-plain-' . (int) $staged->id . '.epub', true, self::MAX_EPUB_BYTES );
			@unlink( $cipher_path );
			if ( is_wp_error( $plain ) ) {
				return $plain;
			}
			return $this->validate_epub_path( $plain, true );
		}
		if ( 'local_file' === $source_type && str_starts_with( $source_value, 'bucket://' ) ) {
			$copy = $this->copy_from_bucket( $source_value, 'free-library-attach-epub-bucket-' . (int) $staged->id . '.epub', self::MAX_EPUB_BYTES );
			if ( is_wp_error( $copy ) ) {
				return $copy;
			}
			if ( $is_encrypted ) {
				$plain = $this->decrypt_file_to_temp( $copy, 'free-library-attach-epub-plain-' . (int) $staged->id . '.epub', true, self::MAX_EPUB_BYTES );
				return is_wp_error( $plain ) ? $plain : $this->validate_epub_path( $plain, true );
			}
			return $this->validate_epub_path( $copy, true );
		}
		if ( 'local_file' === $source_type ) {
			$storage = $this->local_storage();
			$path    = $storage && method_exists( $storage, 'get_path' ) ? $storage->get_path( $source_value ) : null;
			if ( is_wp_error( $path ) || ! is_string( $path ) || '' === $path || ! is_readable( $path ) ) {
				return $this->invalid( 'item_file_not_found', 404 );
			}
			if ( $is_encrypted ) {
				$plain = $this->decrypt_file_to_temp( $path, 'free-library-attach-epub-plain-' . (int) $staged->id . '.epub', false, self::MAX_EPUB_BYTES );
				if ( is_wp_error( $plain ) ) {
					return $plain;
				}
				return $this->validate_epub_path( $plain, true );
			}
			$size = filesize( $path );
			if ( false === $size || $size < 1 ) {
				return $this->invalid( 'item_file_download_failed', 502 );
			}
			if ( $size > self::MAX_EPUB_BYTES ) {
				return $this->invalid( 'item_file_size_limit', 413 );
			}
			$tmp = $this->create_temp_file( 'free-library-attach-epub-copy-' . (int) $staged->id . '.epub' );
			if ( ! $tmp ) {
				return $this->invalid( 'item_file_temp_file_failed', 500 );
			}
			if ( ! copy( $path, $tmp ) ) {
				@unlink( $tmp );
				return $this->invalid( 'item_file_download_failed', 502 );
			}
			return $this->validate_epub_path( $tmp, true );
		}
		if ( 'media_library_id' === $source_type ) {
			if ( ! function_exists( 'get_attached_file' ) ) {
				return $this->invalid( 'item_file_provider_unavailable', 503 );
			}
			$path = get_attached_file( (int) $source_value );
			if ( ! is_string( $path ) || '' === $path || ! is_readable( $path ) ) {
				return $this->invalid( 'item_file_not_found', 404 );
			}
			if ( $is_encrypted ) {
				$plain = $this->decrypt_file_to_temp( $path, 'free-library-attach-epub-plain-' . (int) $staged->id . '.epub', false, self::MAX_EPUB_BYTES );
				if ( is_wp_error( $plain ) ) {
					return $plain;
				}
				return $this->validate_epub_path( $plain, true );
			}
			$size = filesize( $path );
			if ( false === $size || $size < 1 ) {
				return $this->invalid( 'item_file_download_failed', 502 );
			}
			if ( $size > self::MAX_EPUB_BYTES ) {
				return $this->invalid( 'item_file_size_limit', 413 );
			}
			$tmp = $this->create_temp_file( 'free-library-attach-epub-copy-' . (int) $staged->id . '.epub' );
			if ( ! $tmp ) {
				return $this->invalid( 'item_file_temp_file_failed', 500 );
			}
			if ( ! copy( $path, $tmp ) ) {
				@unlink( $tmp );
				return $this->invalid( 'item_file_download_failed', 502 );
			}
			return $this->validate_epub_path( $tmp, true );
		}
		return $this->invalid( 'item_file_staged_source_unsupported', 409 );
	}

	/**
	 * Size and hash of an uploaded recording whose first bytes, or MP4 boxes,
	 * say that it is audio. It can be hundreds of megabytes, so it is never held
	 * in memory, and Drive is not asked for the whole of it when it can say the
	 * hash itself.
	 *
	 * @param object $staged  Raw version row admitted by its caller, not encrypted.
	 * @param int    $maximum Largest size taken.
	 * @return array{bytes:int,sha256:string}|WP_Error
	 */
	public function inspect_audio( object $staged, int $maximum ) {
		$type  = strtolower( trim( (string) ( $staged->source_type ?? '' ) ) );
		$value = trim( (string) ( $staged->source_value ?? '' ) );
		$seed  = 'free-library-audio-' . (int) $staged->id;
		if ( 'google_drive' === $type ) {
			return $this->inspect_drive_audio( $value, $seed, $maximum );
		}
		if ( 'local_file' === $type && str_starts_with( $value, 'bucket://' ) ) {
			$copy = $this->copy_from_bucket( $value, $seed, $maximum );
			if ( is_wp_error( $copy ) ) {
				return $copy;
			}
			$result = $this->inspect_audio_path( $copy, $maximum );
			wp_delete_file( $copy );
			return $result;
		}
		if ( 'local_file' === $type ) {
			$storage = $this->local_storage();
			$path    = $storage && method_exists( $storage, 'get_path' ) ? $storage->get_path( $value ) : null;
		} elseif ( 'media_library_id' === $type ) {
			$path = get_attached_file( (int) $value );
		} else {
			return $this->invalid( 'item_file_staged_source_unsupported', 409 );
		}
		if ( ! is_string( $path ) || '' === $path || ! is_file( $path ) || ! is_readable( $path ) ) {
			return $this->invalid( 'item_file_not_found', 404 );
		}
		return $this->inspect_audio_path( $path, $maximum );
	}

	/**
	 * A recording that is a file on this server.
	 *
	 * @param string $path    File.
	 * @param int    $maximum Largest size taken.
	 * @return array{bytes:int,sha256:string}|WP_Error
	 */
	private function inspect_audio_path( string $path, int $maximum ) {
		$size = filesize( $path );
		if ( false === $size || $size < 1 ) {
			return $this->invalid( 'item_file_download_failed', 502 );
		}
		if ( $size > $maximum ) {
			return $this->invalid( 'item_file_size_limit', 413 );
		}
		$audio = Free_Library_Audio_Signature::matches(
			static function ( int $offset, int $length ) use ( $path ): string {
				return (string) file_get_contents( $path, false, null, $offset, $length );
			},
			$size
		);
		if ( true !== $audio ) {
			return is_wp_error( $audio ) ? $audio : $this->invalid( 'item_file_invalid_audio', 415 );
		}
		$sha = hash_file( 'sha256', $path );
		return false === $sha ? $this->invalid( 'item_file_download_failed', 502 ) : array(
			'bytes'  => $size,
			'sha256' => $sha,
		);
	}

	/**
	 * A recording in Drive: its own facts, and only the bytes that tell what it is.
	 *
	 * @param string $id      Drive file.
	 * @param string $seed    Temp file name seed.
	 * @param int    $maximum Largest size taken.
	 * @return array{bytes:int,sha256:string}|WP_Error
	 */
	private function inspect_drive_audio( string $id, string $seed, int $maximum ) {
		/** @var Free_Library_Google_Drive_API|null $api The configured client, or a double. */
		$api = $this->drive_api();
		try {
			if ( ! $api || ! $api->is_authorized() ) {
				return $this->invalid( 'item_file_provider_unavailable', 503 );
			}
			$gone    = false;
			$details = $api->get_file_details( $id, 'id,size,sha256Checksum,trashed', $gone );
			if ( $gone ) {
				return $this->invalid( 'item_file_not_found', 404 );
			}
			if ( is_wp_error( $details ) || ! $details ) {
				return $this->invalid( 'item_file_provider_unavailable', 502 );
			}
			$size = $this->detail_integer( $details, 'size', 'getSize' );
			if ( $size < 1 ) {
				return $this->invalid( 'item_file_provider_size_unavailable', 502 );
			}
			if ( $size > $maximum ) {
				return $this->invalid( 'item_file_size_limit', 413 );
			}
			$sha = strtolower( $this->detail_value( $details, 'sha256Checksum', 'getSha256Checksum' ) );
			if ( '' === $sha ) {
				$copy = $this->create_temp_file( $seed );
				if ( ! $copy ) {
					return $this->invalid( 'item_file_temp_file_failed', 500 );
				}
				try {
					$written = $api->download_file_to_path_bounded( $id, $copy, $size );
					return $written === $size ? $this->inspect_audio_path( $copy, $maximum ) : $this->invalid( 'item_file_download_failed', 502 );
				} finally {
					wp_delete_file( $copy );
				}
			}
			$audio = Free_Library_Audio_Signature::matches(
				function ( int $offset, int $length ) use ( $api, $id, $seed ) {
					$part = $this->create_temp_file( $seed );
					if ( ! $part ) {
						return $this->invalid( 'item_file_temp_file_failed', 500 );
					}
					try {
						$answer = $api->download_file_range_to_path( $id, $part, $offset, $offset + $length - 1 );
						$bytes  = is_wp_error( $answer ) ? false : file_get_contents( $part );
					} finally {
						wp_delete_file( $part );
					}
					return false === $bytes ? $this->invalid( 'item_file_download_failed', 502 ) : $bytes;
				},
				$size
			);
		} catch ( Throwable $error ) {
			return $this->invalid( 'item_file_provider_unavailable', 502 );
		}
		if ( true !== $audio ) {
			return is_wp_error( $audio ) ? $audio : $this->invalid( 'item_file_invalid_audio', 415 );
		}
		return array(
			'bytes'  => $size,
			'sha256' => $sha,
		);
	}

	/**
	 * A temporary copy of a file in the bucket, for work that needs the whole of it.
	 *
	 * @param string $reference Stored reference.
	 * @param string $name      Temp file name seed.
	 * @param int    $maximum   Largest size taken.
	 * @return string|WP_Error Path of the copy, which the caller owns.
	 */
	private function copy_from_bucket( string $reference, string $name, int $maximum ) {
		$path = $this->create_temp_file( $name );
		if ( ! $path ) {
			return $this->invalid( 'item_file_temp_file_failed', 500 );
		}
		if ( ! class_exists( 'Free_Library_Bucket_Storage', false ) ) {
			require_once __DIR__ . '/class-free-library-bucket-storage.php';
		}
		$written = ( new Free_Library_Bucket_Storage() )->download( $reference, $path, $maximum );
		if ( ! is_wp_error( $written ) ) {
			return $path;
		}
		@unlink( $path );
		$code = $written->get_error_code();
		if ( 'download_too_large' === $code ) {
			return $this->invalid( 'item_file_size_limit', 413 );
		}
		// Not reached is not gone.
		return 'library_file_missing' === $code ? $this->invalid( 'item_file_not_found', 404 ) : $this->invalid( 'item_file_provider_unavailable', 503 );
	}

	/**
	 * Validate staged EPUB bytes through the canonical EPUB validator.
	 *
	 * @param string $path Temp or retained EPUB path to validate.
	 * @param bool   $own Whether this method owns the path on failure.
	 * @return array{path:string,bytes:int,sha256:string,own:bool}|WP_Error Validated plaintext bytes.
	 */
	private function validate_epub_path( $path, $own ) {
		$size = filesize( $path );
		if ( false === $size || $size < 1 ) {
			if ( $own ) {
				@unlink( $path );
			}
			return $this->invalid( 'item_file_download_failed', 502 );
		}
		if ( $size > self::MAX_EPUB_BYTES ) {
			if ( $own ) {
				@unlink( $path );
			}
			return $this->invalid( 'item_file_size_limit', 413 );
		}
		if ( ! class_exists( 'Free_Library_EPUB_Validator' ) ) {
			if ( $own ) {
				@unlink( $path );
			}
			return $this->invalid( 'item_file_epub_validator_unavailable', 503 );
		}
		$validated = Free_Library_EPUB_Validator::validate( $path );
		if ( is_wp_error( $validated ) ) {
			if ( $own ) {
				@unlink( $path );
			}
			// Preserve the validator's finite code while mapping its status
			// through the file-command envelope.
			$validator_data = $validated->get_error_data();
			$status         = is_array( $validator_data ) && isset( $validator_data['status'] ) ? (int) $validator_data['status'] : 415;
			return $this->invalid( 'item_file_invalid_epub', $status, array( 'validator_code' => $validated->get_error_code() ) );
		}
		$sha = hash_file( 'sha256', $path );
		if ( ! is_string( $sha ) || 1 !== preg_match( '/^[a-f0-9]{64}$/', $sha ) ) {
			if ( $own ) {
				@unlink( $path );
			}
			return $this->invalid( 'item_file_download_failed', 502 );
		}
		return array(
			'path'   => $path,
			'bytes'  => $size,
			'sha256' => strtolower( $sha ),
			'own'    => $own,
		);
	}

	/**
	 * Materialize bounded PDF bytes with required provider size metadata. Supplied
	 * provider ID and unencrypted MIME must match; their absence remains admitted.
	 * Encrypted bytes are decrypted before validation. Local/media reads are
	 * size-bounded before loading bytes.
	 *
	 * @param object $staged Raw version row admitted by its caller; source properties remain dynamic.
	 * @return array{path:string,bytes:int,sha256:string,own:bool}|WP_Error Validated plaintext bytes.
	 */
	public function materialize_pdf( $staged ) {
		$source_type  = strtolower( trim( (string) ( $staged->source_type ?? '' ) ) );
		$source_value = trim( (string) ( $staged->source_value ?? '' ) );
		$is_encrypted = (int) ( $staged->is_encrypted ?? 0 ) > 0;
		if ( 'google_drive' === $source_type ) {
			$api = $this->drive_api();
			if ( ! $api || ! method_exists( $api, 'is_authorized' ) || ! method_exists( $api, 'download_file_to_path_bounded' ) ) {
				return $this->invalid( 'item_file_provider_unavailable', 503 );
			}
			try {
				if ( ! $api->is_authorized() ) {
					return $this->invalid( 'item_file_provider_unavailable', 503 );
				}
			} catch ( Throwable $error ) {
				return $this->invalid( 'item_file_provider_unavailable', 503 );
			}
			if ( ! method_exists( $api, 'get_file_details' ) ) {
				return $this->invalid( 'item_file_provider_unavailable', 503 );
			}
			try {
				$details = $api->get_file_details( $source_value, 'id,mimeType,size' );
			} catch ( Throwable $error ) {
				return $this->invalid( 'item_file_provider_unavailable', 502 );
			}
			if ( is_wp_error( $details ) || ! $details ) {
				return $this->invalid( 'item_file_provider_unavailable', 502 );
			}
			$provider_id = $this->detail_value( $details, 'id', 'getId' );
			if ( '' !== $provider_id && ! hash_equals( $source_value, $provider_id ) ) {
				return $this->invalid( 'item_file_provider_conflict', 409 );
			}
			$provider_size = $this->detail_integer( $details, 'size', 'getSize' );
			if ( $provider_size < 1 ) {
				return $this->invalid( 'item_file_provider_size_unavailable', 502 );
			}
			if ( $provider_size > self::MAX_PDF_BYTES ) {
				return $this->invalid( 'item_file_size_limit', 413 );
			}
			if ( ! $is_encrypted ) {
				$provider_mime = strtolower( trim( (string) $this->detail_value( $details, 'mimeType', 'getMimeType' ) ) );
				if ( '' !== $provider_mime && 'application/pdf' !== $this->mime_token( $provider_mime ) ) {
					return $this->invalid( 'item_file_invalid_mime', 415 );
				}
			}
			$cipher_path = $this->create_temp_file( 'free-library-replace-' . (int) $staged->id . '.pdf' );
			if ( ! $cipher_path ) {
				return $this->invalid( 'item_file_temp_file_failed', 500 );
			}
			try {
				$downloaded = $api->download_file_to_path_bounded( $source_value, $cipher_path, self::MAX_PDF_BYTES );
			} catch ( Throwable $error ) {
				@unlink( $cipher_path );
				return $this->invalid( 'item_file_download_failed', 502 );
			}
			if ( is_wp_error( $downloaded ) ) {
				@unlink( $cipher_path );
				if ( 'gdrive_bounded_download_limit' === $downloaded->get_error_code() ) {
					return $this->invalid( 'item_file_size_limit', 413 );
				}
				return $this->invalid( 'item_file_download_failed', 502 );
			}
			if ( ! is_int( $downloaded ) || $downloaded < 1 || $downloaded !== $provider_size ) {
				@unlink( $cipher_path );
				return $this->invalid( 'item_file_provider_conflict', 409 );
			}
			if ( ! $is_encrypted ) {
				return $this->validate_pdf_path( $cipher_path, true );
			}
			// Encrypted staged bytes must be decrypted (cover-service parity)
			// before PDF validation; ciphertext is never hash-verified.
			$plain = $this->decrypt_file_to_temp( $cipher_path, 'free-library-replace-plain-' . (int) $staged->id . '.pdf' );
			@unlink( $cipher_path );
			if ( is_wp_error( $plain ) ) {
				return $plain;
			}
			return $this->validate_pdf_path( $plain, true );
		}
		if ( 'local_file' === $source_type && str_starts_with( $source_value, 'bucket://' ) ) {
			$copy = $this->copy_from_bucket( $source_value, 'free-library-replace-bucket-' . (int) $staged->id . '.pdf', self::MAX_PDF_BYTES );
			if ( is_wp_error( $copy ) ) {
				return $copy;
			}
			if ( $is_encrypted ) {
				$plain = $this->decrypt_file_to_temp( $copy, 'free-library-replace-plain-' . (int) $staged->id . '.pdf', true );
				return is_wp_error( $plain ) ? $plain : $this->validate_pdf_path( $plain, true );
			}
			return $this->validate_pdf_path( $copy, true );
		}
		if ( 'local_file' === $source_type ) {
			$storage = $this->local_storage();
			$path    = $storage && method_exists( $storage, 'get_path' ) ? $storage->get_path( $source_value ) : null;
			if ( is_wp_error( $path ) || ! is_string( $path ) || '' === $path || ! is_readable( $path ) ) {
				return $this->invalid( 'item_file_not_found', 404 );
			}
			if ( $is_encrypted ) {
				$plain = $this->decrypt_file_to_temp( $path, 'free-library-replace-plain-' . (int) $staged->id . '.pdf', false );
				if ( is_wp_error( $plain ) ) {
					return $plain;
				}
				return $this->validate_pdf_path( $plain, true );
			}
			$size = filesize( $path );
			if ( false === $size || $size < 1 ) {
				return $this->invalid( 'item_file_download_failed', 502 );
			}
			if ( $size > self::MAX_PDF_BYTES ) {
				return $this->invalid( 'item_file_size_limit', 413 );
			}
			$tmp = $this->create_temp_file( 'free-library-replace-copy-' . (int) $staged->id . '.pdf' );
			if ( ! $tmp ) {
				return $this->invalid( 'item_file_temp_file_failed', 500 );
			}
			if ( ! copy( $path, $tmp ) ) {
				@unlink( $tmp );
				return $this->invalid( 'item_file_download_failed', 502 );
			}
			return $this->validate_pdf_path( $tmp, true );
		}
		if ( 'media_library_id' === $source_type ) {
			if ( ! function_exists( 'get_attached_file' ) ) {
				return $this->invalid( 'item_file_provider_unavailable', 503 );
			}
			$path = get_attached_file( (int) $source_value );
			if ( ! is_string( $path ) || '' === $path || ! is_readable( $path ) ) {
				return $this->invalid( 'item_file_not_found', 404 );
			}
			if ( $is_encrypted ) {
				$plain = $this->decrypt_file_to_temp( $path, 'free-library-replace-plain-' . (int) $staged->id . '.pdf', false );
				if ( is_wp_error( $plain ) ) {
					return $plain;
				}
				return $this->validate_pdf_path( $plain, true );
			}
			$size = filesize( $path );
			if ( false === $size || $size < 1 ) {
				return $this->invalid( 'item_file_download_failed', 502 );
			}
			if ( $size > self::MAX_PDF_BYTES ) {
				return $this->invalid( 'item_file_size_limit', 413 );
			}
			$tmp = $this->create_temp_file( 'free-library-replace-copy-' . (int) $staged->id . '.pdf' );
			if ( ! $tmp ) {
				return $this->invalid( 'item_file_temp_file_failed', 500 );
			}
			if ( ! copy( $path, $tmp ) ) {
				@unlink( $tmp );
				return $this->invalid( 'item_file_download_failed', 502 );
			}
			return $this->validate_pdf_path( $tmp, true );
		}
		return $this->invalid( 'item_file_staged_source_unsupported', 409 );
	}

	/**
	 * Decrypt bounded ciphertext bytes (cover-service parity) into a temp
	 * plaintext file. Reads are size-bounded before loading bytes.
	 *
	 * @param string   $cipher_path Readable ciphertext path (kept unless $own).
	 * @param string   $tmp_name Temp basename for the plaintext file.
	 * @param bool     $own Whether to delete the ciphertext path afterwards.
	 * @param int|null $max_bytes Explicit plaintext ceiling for the caller
	 *                            (PDF callers leave the legacy default;
	 *                            EPUB callers pass MAX_EPUB_BYTES so the
	 *                            EPUB bound never silently follows the PDF one).
	 * @return string|WP_Error Plaintext temp path.
	 */
	private function decrypt_file_to_temp( $cipher_path, $tmp_name, $own = true, $max_bytes = null ) {
		$max_bytes = null === $max_bytes ? self::MAX_PDF_BYTES : max( 1, (int) $max_bytes );
		if ( ! function_exists( 'free_library_decrypt' ) ) {
			if ( $own ) {
				@unlink( $cipher_path );
			}
			return $this->invalid( 'item_file_decrypt_failed', 503 );
		}
		$size = filesize( $cipher_path );
		if ( false === $size || $size < 1 ) {
			if ( $own ) {
				@unlink( $cipher_path );
			}
			return $this->invalid( 'item_file_download_failed', 502 );
		}
		if ( $size > $max_bytes + 1024 ) {
			if ( $own ) {
				@unlink( $cipher_path );
			}
			return $this->invalid( 'item_file_size_limit', 413 );
		}
		// The legacy decryption helper buffers input and decoded/plain copies.
		// Refuse before allocating when the worker cannot hold those buffers.
		$memory_setting = trim( (string) ini_get( 'memory_limit' ) );
		if ( '-1' !== $memory_setting ) {
			$factor    = array(
				'k' => 1024,
				'm' => 1048576,
				'g' => 1073741824,
			);
			$suffix    = strtolower( substr( $memory_setting, -1 ) );
			$limit     = (int) $memory_setting * ( $factor[ $suffix ] ?? 1 );
			$available = $limit - memory_get_usage( true ) - 8388608;
			if ( $limit < 1 || $available < 4 * $size ) {
				if ( $own ) {
					@unlink( $cipher_path );
				}
				return $this->invalid( 'item_file_memory_limit', 413 );
			}
		}
		// Bounded by the stat size, never by the global cap: a length-capped
		// read with the cap as length would preallocate ~100 MiB even for a
		// tiny file and exhaust a 128M worker. The exact-length check below
		// fails closed on short reads or growth races.
		$encrypted = file_get_contents( $cipher_path, false, null, 0, $size );
		if ( $own ) {
			@unlink( $cipher_path );
		}
		if ( false === $encrypted || strlen( $encrypted ) !== $size ) {
			return $this->invalid( 'item_file_download_failed', 502 );
		}
		/**
		 * Admit the optional helper result before materializing a replacement file.
		 *
		 * @var mixed $plain
		 */
		$plain = free_library_decrypt( $encrypted );
		unset( $encrypted );
		if ( is_wp_error( $plain ) || ! is_string( $plain ) || '' === $plain ) {
			return $this->invalid( 'item_file_decrypt_failed', 502 );
		}
		if ( strlen( $plain ) > $max_bytes ) {
			return $this->invalid( 'item_file_size_limit', 413 );
		}
		$tmp = $this->create_temp_file( $tmp_name );
		if ( ! $tmp ) {
			return $this->invalid( 'item_file_temp_file_failed', 500 );
		}
		if ( ! class_exists( 'Free_Library_Files' ) ) {
			require_once dirname( __DIR__ ) . '/core/class-free-library-files.php';
		}
		$written = Free_Library_Files::write_exact( $tmp, $plain, true );
		if ( is_wp_error( $written ) ) {
			@unlink( $tmp );
			return $this->invalid( 'item_file_decrypt_failed', 502 );
		}
		unset( $plain );
		return $tmp;
	}

	/**
	 * Validate a PDF signature and digest for a bounded plaintext file.
	 *
	 * @param string $path Temp or retained PDF path to validate.
	 * @param bool   $own Whether this method owns the path on failure.
	 * @return array{path:string,bytes:int,sha256:string,own:bool}|WP_Error Validated plaintext bytes.
	 */
	private function validate_pdf_path( $path, $own ) {
		$size = filesize( $path );
		if ( false === $size || $size < 1 ) {
			if ( $own ) {
				@unlink( $path );
			}
			return $this->invalid( 'item_file_download_failed', 502 );
		}
		if ( $size > self::MAX_PDF_BYTES ) {
			if ( $own ) {
				@unlink( $path );
			}
			return $this->invalid( 'item_file_size_limit', 413 );
		}
		$head = file_get_contents( $path, false, null, 0, 5 );
		if ( false === $head || 0 !== strpos( $head, '%PDF-' ) ) {
			if ( $own ) {
				@unlink( $path );
			}
			return $this->invalid( 'item_file_invalid_pdf', 415 );
		}
		$sha = hash_file( 'sha256', $path );
		if ( ! is_string( $sha ) || 1 !== preg_match( '/^[a-f0-9]{64}$/', $sha ) ) {
			if ( $own ) {
				@unlink( $path );
			}
			return $this->invalid( 'item_file_download_failed', 502 );
		}
		return array(
			'path'   => $path,
			'bytes'  => $size,
			'sha256' => strtolower( $sha ),
			'own'    => $own,
		);
	}

	/**
	 * Resolve the configured or default Drive API object.
	 *
	 * @return object|null Drive API object, if available.
	 */
	private function drive_api() {
		if ( is_object( $this->drive_api ) ) {
			return $this->drive_api;
		}
		if ( class_exists( 'Free_Library_Google_Drive_API' ) ) {
			try {
				return Free_Library_Google_Drive_API::instance();
			} catch ( Throwable $error ) {
				return null;
			}
		}
		return null;
	}

	/**
	 * Resolve the configured or default local-storage object.
	 *
	 * @return object|null Local-storage object, if available.
	 */
	private function local_storage() {
		if ( is_object( $this->local_storage ) ) {
			return $this->local_storage;
		}
		if ( class_exists( 'Free_Library_Local_Storage' ) ) {
			try {
				return new Free_Library_Local_Storage();
			} catch ( Throwable $error ) {
				return null;
			}
		}
		return null;
	}

	/**
	 * Read a scalar provider detail from a raw array or object response.
	 *
	 * @param mixed  $details Raw provider response.
	 * @param string $key Array key to read.
	 * @param string $method Object accessor method to read.
	 * @return string
	 */
	private function detail_value( $details, $key, $method ) {
		if ( is_array( $details ) && array_key_exists( $key, $details ) ) {
			return is_scalar( $details[ $key ] ) ? trim( (string) $details[ $key ] ) : '';
		}
		if ( is_object( $details ) && method_exists( $details, $method ) ) {
			try {
				$value = $details->{$method}();
			} catch ( Throwable $error ) {
				return '';
			}
			return is_scalar( $value ) ? trim( (string) $value ) : '';
		}
		return '';
	}

	/**
	 * Convert an admitted provider detail to an integer.
	 *
	 * @param mixed  $details Raw provider response.
	 * @param string $key Array key to read.
	 * @param string $method Object accessor method to read.
	 * @return int
	 */
	private function detail_integer( $details, $key, $method ) {
		return (int) $this->detail_value( $details, $key, $method );
	}

	/**
	 * Normalize a MIME value to its media type token.
	 *
	 * @param string $mime Raw MIME value.
	 * @return string
	 */
	private function mime_token( $mime ) {
		return strtolower( trim( (string) preg_replace( '/;.*$/', '', (string) $mime ) ) );
	}

	/**
	 * Create an exclusive temp file with private permissions.
	 *
	 * @param string $name Temp file name seed.
	 * @return string|false Created path or failure.
	 */
	private function create_temp_file( $name ) {
		$dir  = function_exists( 'get_temp_dir' ) ? get_temp_dir() : sys_get_temp_dir();
		$path = rtrim( (string) $dir, '/\\' ) . DIRECTORY_SEPARATOR . preg_replace( '/[^A-Za-z0-9._-]/', '-', (string) $name );
		if ( function_exists( 'wp_generate_password' ) ) {
			$path .= '-' . wp_generate_password( 8, false, false );
		} else {
			$path .= '-' . bin2hex( random_bytes( 4 ) );
		}
		$handle = @fopen( $path, 'xb' );
		if ( ! $handle ) {
			return false;
		}
		// Lock permissions down while the file is still empty, before any
		// private or decrypted document bytes are written into it.
		if ( ! @chmod( $path, 0600 ) ) {
			@fclose( $handle );
			@unlink( $path );
			return false;
		}
		@fclose( $handle );
		return $path;
	}

	/**
	 * Delegate byte-materialization failures to the owning file-command envelope.
	 *
	 * @param string              $code Error code.
	 * @param int                 $status HTTP status carried by the shared error envelope.
	 * @param array<string,mixed> $data Additional error data.
	 * @return WP_Error
	 */
	private function invalid( string $code, int $status, array $data = array() ): WP_Error {
		$factory = $this->error_factory;
		return $factory( $code, $status, $data );
	}
}

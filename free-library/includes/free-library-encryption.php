<?php
/**
 * Free Library encryption helpers.
 *
 * @package Free_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Check whether a MIME type or filename describes a video file.
 *
 * @param mixed $mime_type Raw MIME type supplied by the caller.
 * @param mixed $filename  Raw filename supplied by the caller.
 * @return bool Whether the file should be treated as video.
 */
function free_library_is_video_file( $mime_type, $filename = '' ): bool {
	if ( strpos( (string) $mime_type, 'video/' ) === 0 ) {
		return true;
	}

	$extension = strtolower( pathinfo( (string) $filename, PATHINFO_EXTENSION ) );
	if ( 'enc' === $extension ) {
		$extension = strtolower( pathinfo( pathinfo( (string) $filename, PATHINFO_FILENAME ), PATHINFO_EXTENSION ) );
	}

	return in_array( $extension, array( 'mp4', 'm4v', 'mov', 'webm', 'ogv', 'avi', 'wmv', 'mpg', 'mpeg', 'mkv', '3gp', '3g2' ), true );
}

/**
 * Determine whether a file should be encrypted.
 *
 * @param mixed $mime_type Raw MIME type supplied by the caller.
 * @param mixed $file_size Raw file size supplied by the caller. Retained for API compatibility.
 * @param mixed $filename  Raw filename supplied by the caller.
 * @return bool Whether the file should be encrypted.
 */
function free_library_should_encrypt( $mime_type, $file_size, $filename = '' ): bool {
	// Subtitle files should not be encrypted so they can be used in <track> elements.
	if ( in_array( $mime_type, array( 'text/vtt', 'application/x-subrip' ) ) ) {
		return false;
	}

	// Video files should never be encrypted (too large, streaming issues).
	if ( free_library_is_video_file( $mime_type, $filename ) ) {
		return false;
	}

	if ( ! get_option( 'free_library_encryption_enable' ) ) {
		return false;
	}

	$key = get_option( 'free_library_encryption_key' );
	if ( empty( $key ) || strlen( $key ) !== 32 ) {
		return false;
	}

	$mimetypes_str = get_option( 'free_library_encryption_mimetypes', '' );
	$mimetypes     = array_map( 'trim', explode( "\n", $mimetypes_str ) );

	return in_array( $mime_type, $mimetypes );
}

/**
 * Encrypt content using the configured Free Library encryption key.
 *
 * Preserve the optional global helper's runtime signature. Consumers admit the
 * observed result independently before delivery or persistence.
 *
 * @param mixed $data Raw content to encrypt.
 * @return string|WP_Error Encrypted content or an encryption error.
 */
function free_library_encrypt( $data ) {
	$key = get_option( 'free_library_encryption_key' );
	if ( empty( $key ) || strlen( $key ) !== 32 ) {
		return new WP_Error( 'encryption_error', 'Invalid encryption key.' );
	}

	$iv         = random_bytes( 12 );
	$tag        = '';
	$ciphertext = openssl_encrypt( $data, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, 'free-library-v1', 16 );

	if ( false === $ciphertext ) {
		return new WP_Error( 'encryption_error', 'OpenSSL encryption failed.' );
	}

	return 'FLG1' . $iv . $tag . $ciphertext;
}

/**
 * Decrypt authenticated FLG1 content.
 *
 * Preserve the optional global helper's runtime signature. Consumers admit the
 * observed result independently before delivery or persistence.
 *
 * @param mixed $data Encrypted content to decrypt.
 * @return string|WP_Error Decrypted content or a decryption error.
 */
function free_library_decrypt( $data ) {
	$key = get_option( 'free_library_encryption_key' );
	if ( empty( $key ) || strlen( $key ) !== 32 ) {
		return new WP_Error( 'decryption_error', 'Invalid encryption key.' );
	}

	if ( 'FLG1' !== substr( $data, 0, 4 ) ) {
		return new WP_Error( 'decryption_error', 'Encrypted content requires the authenticated FLG1 format. Convert historical content before reading it.' );
	}
	if ( strlen( $data ) < 32 ) {
		return new WP_Error( 'decryption_error', 'Encrypted content is truncated.' );
	}

	$iv         = substr( $data, 4, 12 );
	$tag        = substr( $data, 16, 16 );
	$ciphertext = substr( $data, 32 );
	$decrypted  = openssl_decrypt( $ciphertext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, 'free-library-v1' );

	if ( false === $decrypted ) {
		return new WP_Error( 'decryption_error', 'OpenSSL decryption failed. The key may have been changed since this file was uploaded.' );
	}

	return $decrypted;
}

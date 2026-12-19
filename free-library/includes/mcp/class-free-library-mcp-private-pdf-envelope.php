<?php
/**
 * Authenticated envelope codec for the private PDF import.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Owns the private-import envelope's fixed shape, HMAC receipt and URL crypto.
 *
 * The codec is passive: it holds one injected binary secret and has no
 * WordPress reads, persistence, authority decisions or orchestration. The
 * import service keeps those concerns and delegates only the envelope here.
 */
final class Free_Library_MCP_Private_PDF_Envelope {
	/** Domain separation for every derived value of this import protocol. */
	const DOMAIN = 'free-library:mcp-private-pdf-import:v1';

	/** Envelope schema revision written by this codec. */
	const VERSION = 1;

	/** Binary key material derived from the installation's WordPress salts. */
	private string $secret;

	/**
	 * Build the codec over one binary secret.
	 *
	 * @param string $secret Binary key material.
	 */
	public function __construct( string $secret ) {
		$this->secret = $secret;
	}

	/**
	 * Validate one stored envelope and return it unchanged when it is sound.
	 *
	 * @param mixed $envelope Candidate envelope.
	 * @return mixed|WP_Error The envelope, or a bounded corruption error.
	 */
	public function validate( $envelope ) {
		if ( ! is_array( $envelope ) ) {
			return $this->error( 'mcp_private_import_envelope_corrupt', 409 );
		}
		$required = array( 'schema_version', 'operation_ref', 'trace_id', 'intent_fingerprint', 'authority_receipt', 'collision_receipt', 'lifecycle', 'created_at_gmt' );
		foreach ( $required as $key ) {
			if ( ! array_key_exists( $key, $envelope ) ) {
				return $this->error( 'mcp_private_import_envelope_corrupt', 409 );
			}
		}
		$allowed = array_merge( $required, array( 'completed_at_gmt', 'encrypted_upload_url', 'content_sha256', 'reader_compatibility', 'cover_state' ) );
		foreach ( array_keys( $envelope ) as $key ) {
			if ( ! in_array( $key, $allowed, true ) ) {
				return $this->error( 'mcp_private_import_envelope_corrupt', 409 );
			}
		}
		if ( self::VERSION !== $envelope['schema_version'] || ! is_string( $envelope['operation_ref'] ) || ! preg_match( '/^[a-f0-9]{64}$/D', $envelope['operation_ref'] ) || ! is_string( $envelope['trace_id'] ) || ! preg_match( '/^flimp_[a-f0-9]{24}$/D', $envelope['trace_id'] ) || ! is_string( $envelope['intent_fingerprint'] ) || ! preg_match( '/^[a-f0-9]{64}$/D', $envelope['intent_fingerprint'] ) || ! is_string( $envelope['authority_receipt'] ) || ! preg_match( '/^[a-f0-9]{64}$/D', $envelope['authority_receipt'] ) || ! is_string( $envelope['collision_receipt'] ) || ! preg_match( '/^[a-f0-9]{64}$/D', $envelope['collision_receipt'] ) ) {
			return $this->error( 'mcp_private_import_envelope_corrupt', 409 );
		}
		if ( ! in_array( $envelope['lifecycle'], array( 'staged', 'processed', 'complete' ), true ) || ! is_string( $envelope['created_at_gmt'] ) || '' === trim( $envelope['created_at_gmt'] ) ) {
			return $this->error( 'mcp_private_import_envelope_corrupt', 409 );
		}
		if ( ! hash_equals( $this->authority_receipt( $envelope ), $envelope['authority_receipt'] ) ) {
			return $this->error( 'mcp_private_import_envelope_corrupt', 409 );
		}
		if ( 'complete' === $envelope['lifecycle'] && ( ! isset( $envelope['completed_at_gmt'] ) || ! is_string( $envelope['completed_at_gmt'] ) || '' === trim( $envelope['completed_at_gmt'] ) ) ) {
			return $this->error( 'mcp_private_import_envelope_corrupt', 409 );
		}
		if ( isset( $envelope['encrypted_upload_url'] ) ) {
			$cipher = $envelope['encrypted_upload_url'];
			if ( ! is_array( $cipher ) || array_diff( array_keys( $cipher ), array( 'ciphertext', 'nonce', 'tag' ) ) || count( $cipher ) !== 3 || ! is_string( $cipher['ciphertext'] ) || ! is_string( $cipher['nonce'] ) || ! is_string( $cipher['tag'] ) ) {
				return $this->error( 'mcp_private_import_envelope_corrupt', 409 );
			}
		}
		if ( isset( $envelope['content_sha256'] ) && ( ! is_string( $envelope['content_sha256'] ) || ! preg_match( '/^[a-f0-9]{64}$/D', $envelope['content_sha256'] ) ) ) {
			return $this->error( 'mcp_private_import_envelope_corrupt', 409 );
		}
		if ( isset( $envelope['reader_compatibility'] ) && ! $this->valid_reader_compatibility( $envelope['reader_compatibility'] ) ) {
			return $this->error( 'mcp_private_import_envelope_corrupt', 409 );
		}
		if ( array_key_exists( 'cover_state', $envelope ) && ( ! is_string( $envelope['cover_state'] ) || ! in_array( $envelope['cover_state'], array( 'staged', 'attached', 'not_generated' ), true ) ) ) {
			return $this->error( 'mcp_private_import_envelope_corrupt', 409 );
		}
		return $envelope;
	}

	/**
	 * Calculate the authority receipt for the envelope fields.
	 *
	 * @param array<string,mixed> $envelope Envelope fields used in the receipt.
	 * @return string HMAC authority receipt.
	 */
	public function authority_receipt( array $envelope ) {
		$authority = array(
			'schema_version'     => $envelope['schema_version'] ?? null,
			'operation_ref'      => $envelope['operation_ref'] ?? null,
			'trace_id'           => $envelope['trace_id'] ?? null,
			'intent_fingerprint' => $envelope['intent_fingerprint'] ?? null,
			'created_at_gmt'     => $envelope['created_at_gmt'] ?? null,
		);
		if ( array_key_exists( 'cover_state', $envelope ) ) {
			$authority['cover_state'] = $envelope['cover_state'];
		}
		return hash_hmac( 'sha256', self::DOMAIN . ':authority\0' . $this->canonical_json( $authority ), $this->secret );
	}

	/**
	 * Compare metadata with the expected import envelope.
	 *
	 * @param mixed               $metadata Metadata envelope to compare.
	 * @param array<string,mixed> $expected Expected envelope values.
	 * @return bool Whether the values match exactly.
	 */
	public function equal( $metadata, array $expected ) {
		return is_array( $metadata ) && isset( $metadata['operation_ref'], $metadata['trace_id'], $metadata['intent_fingerprint'], $metadata['collision_receipt'], $metadata['lifecycle'] ) && $this->canonical_json( $metadata ) === $this->canonical_json( $expected );
	}

	/**
	 * Encrypt a URL value with authenticated encryption.
	 *
	 * @param mixed $url Value converted to a string before encryption.
	 * @return array<string, string>|WP_Error Encoded ciphertext, nonce and tag, or a crypto error.
	 */
	public function encrypt_url( $url ) {
		if ( ! function_exists( 'openssl_encrypt' ) || ! function_exists( 'random_bytes' ) || ! function_exists( 'openssl_cipher_iv_length' ) || ! in_array( 'aes-256-gcm', openssl_get_cipher_methods(), true ) ) {
			return $this->error( 'mcp_private_import_crypto_unavailable', 503 );
		}
		try {
			$iv_length  = (int) openssl_cipher_iv_length( 'aes-256-gcm' );
			$iv         = random_bytes( $iv_length > 0 ? $iv_length : 12 );
			$tag        = '';
			$ciphertext = openssl_encrypt( (string) $url, 'aes-256-gcm', $this->key(), OPENSSL_RAW_DATA, $iv, $tag, self::DOMAIN, 16 );
			if ( false === $ciphertext || 16 !== strlen( $tag ) ) {
				return $this->error( 'mcp_private_import_crypto_unavailable', 503 );
			}
			return array(
				'ciphertext' => base64_encode( $ciphertext ),
				'nonce'      => base64_encode( $iv ),
				'tag'        => base64_encode( $tag ),
			);
		} catch ( Throwable $error ) {
			return $this->error( 'mcp_private_import_crypto_unavailable', 503 );
		}
	}

	/**
	 * Decrypt a URL stored in the authenticated envelope format.
	 *
	 * @param array<string,mixed> $encrypted Ciphertext, nonce, and authentication tag.
	 * @return string|WP_Error Decrypted URL or a crypto error.
	 */
	public function decrypt_url( array $encrypted ) {
		if ( ! function_exists( 'openssl_decrypt' ) ) {
			return $this->error( 'mcp_private_import_crypto_unavailable', 503 );
		}
		$cipher = base64_decode( $encrypted['ciphertext'], true );
		$iv     = base64_decode( $encrypted['nonce'], true );
		$tag    = base64_decode( $encrypted['tag'], true );
		if ( false === $cipher || false === $iv || false === $tag ) {
			return $this->error( 'mcp_private_import_encrypted_url_invalid', 409 );
		}
		$url = openssl_decrypt( $cipher, 'aes-256-gcm', $this->key(), OPENSSL_RAW_DATA, $iv, $tag, self::DOMAIN );
		if ( false === $url || '' === (string) $url ) {
			return $this->error( 'mcp_private_import_encrypted_url_invalid', 409 );
		}
		return (string) $url;
	}

	/**
	 * Encode arrays after recursively ordering associative keys.
	 *
	 * @param mixed $value Value to encode.
	 * @return string Encoded JSON representation.
	 */
	public function canonical_json( $value ) {
		if ( is_array( $value ) ) {
			$is_list = array_keys( $value ) === range( 0, count( $value ) - 1 );
			if ( ! $is_list ) {
				ksort( $value, SORT_STRING ); }
			foreach ( $value as $key => $child ) {
				$value[ $key ] = $this->canonicalize_value( $child );
			}
		}
		return $this->encode( $value );
	}

	/**
	 * Derive the encryption key used for upload URLs.
	 *
	 * @return string Binary encryption key.
	 */
	private function key() {
		return hash( 'sha256', self::DOMAIN . ':key\0' . $this->secret, true );
	}

	/**
	 * Validate the stored reader-compatibility value shape.
	 *
	 * @param mixed $value Reader-compatibility value to validate.
	 * @return bool Whether the value has the accepted shape.
	 */
	public function valid_reader_compatibility( $value ) {
		if ( ! is_array( $value ) || array_diff( array_keys( $value ), array( 'state', 'detected_pdf_features' ) ) || count( $value ) !== 2 || ! is_string( $value['state'] ) || ! in_array( $value['state'], array( 'not_probed', 'compatible', 'incompatible', 'unknown' ), true ) || ! is_array( $value['detected_pdf_features'] ) || count( $value['detected_pdf_features'] ) > 16 ) {
			return false;
		}
		foreach ( $value['detected_pdf_features'] as $feature ) {
			if ( ! is_string( $feature ) || '' === trim( $feature ) || strlen( $feature ) > 64 ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Recursively order associative keys while preserving list order.
	 *
	 * @param mixed $value Value to canonicalize.
	 * @return mixed Canonicalized value.
	 */
	private function canonicalize_value( $value ) {
		if ( is_array( $value ) ) {
			$this->canonical_json( $value );
			$is_list = array_keys( $value ) === range( 0, count( $value ) - 1 );
			if ( ! $is_list ) {
				ksort( $value, SORT_STRING );
			} foreach ( $value as $key => $child ) {
				$value[ $key ] = $this->canonicalize_value( $child );
			}
		} return $value;
	}

	/**
	 * Encode one JSON value exactly as the import service does.
	 *
	 * @param mixed $value Value to encode.
	 * @return string Encoded value, or an empty string on failure.
	 */
	private function encode( $value ) {
		$encoded = function_exists( 'wp_json_encode' ) ? wp_json_encode( $value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) : json_encode( $value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		return false === $encoded ? '' : $encoded;
	}

	/**
	 * Create a generic envelope error with the supplied status.
	 *
	 * @param string $code   WordPress error code.
	 * @param int    $status HTTP status value.
	 * @return WP_Error Envelope error.
	 */
	private function error( $code, $status ) {
		return new WP_Error( (string) $code, 'The private PDF import could not be completed. Please retry.', array( 'status' => (int) $status ) );
	}
}

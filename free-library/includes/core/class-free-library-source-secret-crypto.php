<?php
/**
 * Authenticated encryption for private source credentials.
 *
 * This class owns no key material and performs no persistence.  It accepts
 * only an external key-provider result, derives a per-envelope key, and
 * returns finite redacted result envelopes on every failure.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Encrypts and decrypts private source-secret envelopes. */
final class Free_Library_Source_Secret_Crypto {
	/** Schema version used in encrypted envelopes. */
	const ENVELOPE_SCHEMA_VERSION = 1;
	/** Sodium AEAD algorithm identifier used for envelopes. */
	const ALGORITHM = 'xchacha20poly1305_ietf';
	/** Purpose string included in key derivation and associated data. */
	const PURPOSE = 'free-library/source-secret/v1';
	/** Maximum plaintext length accepted by this service. */
	const MAX_PLAINTEXT_BYTES = 65536;
	/** Nonce length required by the selected Sodium algorithm. */
	const NONCE_BYTES = 24;
	/** Length used for provider and derived encryption keys. */
	const KEY_BYTES = 32;
	/** Minimum authenticated-ciphertext tag length. */
	const TAG_BYTES = 16;

	/**
	 * External source-secret key provider.
	 *
	 * @var Free_Library_Source_Secret_Key_Provider
	 */
	private $provider;

	/**
	 * Byte source used to generate encryption nonces.
	 *
	 * @var callable
	 */
	private $random_bytes;

	/**
	 * Stores the key provider and optional nonce source.
	 *
	 * @param Free_Library_Source_Secret_Key_Provider $provider External key ring.
	 * @param callable|null                           $random_bytes Testable byte source.
	 */
	public function __construct( Free_Library_Source_Secret_Key_Provider $provider, $random_bytes = null ) {
		$this->provider     = $provider;
		$this->random_bytes = is_callable( $random_bytes ) ? $random_bytes : static function ( $length ) {
			return random_bytes( $length );
		};
	}

	/**
	 * Encrypt one non-empty plaintext with the provider's active key.
	 *
	 * @param string $plaintext Secret plaintext to encrypt.
	 * @param string $scope Scope associated with the secret envelope.
	 * @param string $source_uuid Source UUID associated with the secret.
	 * @param string $secret_ref Opaque secret reference associated with the secret.
	 * @param string $secret_kind Secret kind associated with the secret.
	 * @return array<string,mixed> Encrypted envelope or finite failure result.
	 */
	public function encrypt( string $plaintext, string $scope, string $source_uuid, string $secret_ref, string $secret_kind ): array {
		$context = self::validate_context( $scope, $source_uuid, $secret_ref, $secret_kind );
		if ( 'ok' !== $context['status'] ) {
			return $context;
		}
		if ( '' === $plaintext ) {
			return self::failure( 'plaintext_empty' );
		}
		if ( strlen( $plaintext ) > self::MAX_PLAINTEXT_BYTES ) {
			return self::failure( 'plaintext_too_large' );
		}
		if ( ! function_exists( 'sodium_crypto_aead_xchacha20poly1305_ietf_encrypt' ) || ! function_exists( 'hash_hkdf' ) ) {
			return self::failure( 'primitive_unavailable' );
		}

		$key_result = $this->active_key();
		if ( 'ok' !== $key_result['status'] ) {
			return $key_result;
		}
		$key_id     = $key_result['key_id'];
		$key        = $key_result['key'];
		$associated = self::associated_data( $scope, $source_uuid, $secret_ref, $secret_kind, $key_id );
		if ( 'ok' !== $associated['status'] ) {
			return $associated;
		}
		$derived = self::derive_key( $key, $associated['payload'] );
		if ( 'ok' !== $derived['status'] ) {
			return $derived;
		}

		try {
			$nonce = call_user_func( $this->random_bytes, self::NONCE_BYTES );
		} catch ( Throwable $exception ) {
			return self::failure( 'nonce_generation_failed' );
		}
		if ( ! is_string( $nonce ) || self::NONCE_BYTES !== strlen( $nonce ) ) {
			return self::failure( 'nonce_generation_failed' );
		}

		try {
			$ciphertext = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt( $plaintext, $associated['payload'], $nonce, $derived['key'] );
		} catch ( Throwable $exception ) {
			return self::failure( 'encryption_failed' );
		}
		if ( strlen( $ciphertext ) < self::TAG_BYTES || strlen( $ciphertext ) > self::MAX_PLAINTEXT_BYTES + self::TAG_BYTES ) {
			return self::failure( 'encryption_failed' );
		}

		return array(
			'status'                  => 'ok',
			'envelope_schema_version' => self::ENVELOPE_SCHEMA_VERSION,
			'algorithm'               => self::ALGORITHM,
			'key_id'                  => $key_id,
			'nonce'                   => self::base64url_encode( $nonce ),
			'ciphertext'              => self::base64url_encode( $ciphertext ),
		);
	}

	/**
	 * Decrypt and authenticate one stored envelope.
	 *
	 * @param array<string,mixed> $envelope Stored envelope fields.
	 * @param string              $scope Scope associated with the secret envelope.
	 * @param string              $source_uuid Source UUID associated with the secret.
	 * @param string              $secret_ref Opaque secret reference associated with the secret.
	 * @param string              $secret_kind Secret kind associated with the secret.
	 * @return array<string,mixed> Plaintext result or finite failure result.
	 */
	public function decrypt( array $envelope, string $scope, string $source_uuid, string $secret_ref, string $secret_kind ): array {
		$context = self::validate_context( $scope, $source_uuid, $secret_ref, $secret_kind );
		if ( 'ok' !== $context['status'] ) {
			return $context;
		}
		if ( isset( $envelope['status'] ) ) {
			if ( 'ok' !== $envelope['status'] ) {
				return self::failure( 'envelope_invalid' );
			}
			unset( $envelope['status'] );
		}
		if ( ! self::exact_keys( $envelope, array( 'envelope_schema_version', 'algorithm', 'key_id', 'nonce', 'ciphertext' ) ) || self::ENVELOPE_SCHEMA_VERSION !== $envelope['envelope_schema_version'] || self::ALGORITHM !== $envelope['algorithm'] ) {
			return self::failure( 'envelope_invalid' );
		}
		$key_id = $envelope['key_id'];
		if ( ! self::valid_key_id( $key_id ) ) {
			return self::failure( 'key_id_invalid' );
		}
		$nonce      = self::base64url_decode( $envelope['nonce'], self::NONCE_BYTES );
		$ciphertext = self::base64url_decode( $envelope['ciphertext'], self::MAX_PLAINTEXT_BYTES + self::TAG_BYTES );
		if ( null === $nonce || self::NONCE_BYTES !== strlen( $nonce ) || null === $ciphertext || strlen( $ciphertext ) < self::TAG_BYTES ) {
			return self::failure( 'encoding_invalid' );
		}
		if ( ! function_exists( 'sodium_crypto_aead_xchacha20poly1305_ietf_decrypt' ) || ! function_exists( 'hash_hkdf' ) ) {
			return self::failure( 'primitive_unavailable' );
		}

		$key_result = $this->resolve_key( $key_id );
		if ( 'ok' !== $key_result['status'] ) {
			return $key_result;
		}
		$associated = self::associated_data( $scope, $source_uuid, $secret_ref, $secret_kind, $key_id );
		if ( 'ok' !== $associated['status'] ) {
			return $associated;
		}
		$derived = self::derive_key( $key_result['key'], $associated['payload'] );
		if ( 'ok' !== $derived['status'] ) {
			return $derived;
		}

		try {
			$plaintext = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt( $ciphertext, $associated['payload'], $nonce, $derived['key'] );
		} catch ( Throwable $exception ) {
			return self::failure( 'decryption_failed' );
		}
		if ( ! is_string( $plaintext ) || '' === $plaintext || strlen( $plaintext ) > self::MAX_PLAINTEXT_BYTES ) {
			return self::failure( 'decryption_failed' );
		}

		return array(
			'status'    => 'ok',
			'plaintext' => $plaintext,
		);
	}

	/** Compatibility spelling for encrypting one source-secret envelope.
	 *
	 * @param string $plaintext Secret plaintext to encrypt.
	 * @param string $scope Scope associated with the secret envelope.
	 * @param string $source_uuid Source UUID associated with the secret.
	 * @param string $secret_ref Opaque secret reference associated with the secret.
	 * @param string $secret_kind Secret kind associated with the secret.
	 * @return array<string,mixed> Encrypted envelope or finite failure result.
	 */
	public function seal( string $plaintext, string $scope, string $source_uuid, string $secret_ref, string $secret_kind ): array {
		return $this->encrypt( $plaintext, $scope, $source_uuid, $secret_ref, $secret_kind );
	}

	/**
	 * Compatibility spelling for decrypting one source-secret envelope.
	 *
	 * @param array<string,mixed> $envelope Stored envelope fields.
	 * @param string              $scope Scope associated with the secret envelope.
	 * @param string              $source_uuid Source UUID associated with the secret.
	 * @param string              $secret_ref Opaque secret reference associated with the secret.
	 * @param string              $secret_kind Secret kind associated with the secret.
	 * @return array<string,mixed> Plaintext result or finite failure result.
	 */
	public function open( array $envelope, string $scope, string $source_uuid, string $secret_ref, string $secret_kind ): array {
		return $this->decrypt( $envelope, $scope, $source_uuid, $secret_ref, $secret_kind );
	}

	/** Reads and validates the provider's active key result.
	 *
	 * @return array<string,mixed> Validated key result or finite failure result.
	 */
	private function active_key(): array {
		try {
			$result = $this->provider->active_key();
		} catch ( Throwable $exception ) {
			return self::failure( 'provider_unavailable' );
		}
		return self::validate_provider_result( $result );
	}

	/** Resolves and validates one provider key by ID.
	 *
	 * @param string $key_id Key identifier requested from the provider.
	 * @return array<string,mixed> Validated key result or finite failure result.
	 */
	private function resolve_key( string $key_id ): array {
		try {
			$result = $this->provider->resolve_key( $key_id );
		} catch ( Throwable $exception ) {
			return self::failure( 'provider_unavailable' );
		}
		return self::validate_provider_result( $result, $key_id );
	}

	/**
	 * Validates a provider key result and, when supplied, its requested ID.
	 *
	 * @param mixed       $result Provider result.
	 * @param string|null $expected_key_id Exact requested key ID, when resolving.
	 * @return array<string,mixed> Validated key result or finite failure result.
	 */
	private static function validate_provider_result( $result, $expected_key_id = null ): array {
		if ( ! is_array( $result ) ) {
			return self::failure( 'provider_invalid' );
		}
		if ( 'ok' !== ( $result['status'] ?? null ) || ! self::exact_keys( $result, array( 'status', 'key_id', 'key' ) ) ) {
			return self::failure( 'key_unavailable' );
		}
		if ( ! self::valid_key_id( $result['key_id'] ) || ! is_string( $result['key'] ) || self::KEY_BYTES !== strlen( $result['key'] ) ) {
			return self::failure( 'key_invalid' );
		}
		if ( null !== $expected_key_id && ! hash_equals( $expected_key_id, $result['key_id'] ) ) {
			return self::failure( 'key_id_mismatch' );
		}
		return array(
			'status' => 'ok',
			'key_id' => $result['key_id'],
			'key'    => $result['key'],
		);
	}

	/** Validates the scope and secret identifiers used by an envelope.
	 *
	 * @param string $scope Scope associated with the secret envelope.
	 * @param string $source_uuid Source UUID associated with the secret.
	 * @param string $secret_ref Opaque secret reference associated with the secret.
	 * @param string $secret_kind Secret kind associated with the secret.
	 * @return array<string,mixed> Accepted context result or finite failure result.
	 */
	private static function validate_context( string $scope, string $source_uuid, string $secret_ref, string $secret_kind ): array {
		if ( '' === $scope || strlen( $scope ) > 191 || 1 !== preg_match( '/^[A-Za-z0-9_]+$/D', $scope ) ) {
			return self::failure( 'scope_invalid' );
		}
		if ( 1 !== preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $source_uuid ) ) {
			return self::failure( 'source_uuid_invalid' );
		}
		if ( ! self::valid_secret_ref( $secret_ref ) ) {
			return self::failure( 'secret_ref_invalid' );
		}
		if ( ! self::valid_secret_kind( $secret_kind ) ) {
			return self::failure( 'secret_kind_invalid' );
		}
		return array( 'status' => 'ok' );
	}

	/** Encodes the fields authenticated as associated envelope data.
	 *
	 * @param string $scope Scope associated with the secret envelope.
	 * @param string $source_uuid Source UUID associated with the secret.
	 * @param string $secret_ref Opaque secret reference associated with the secret.
	 * @param string $secret_kind Secret kind associated with the secret.
	 * @param string $key_id Key identifier selected by the provider.
	 * @return array<string,mixed> Canonical associated-data payload or finite failure result.
	 */
	private static function associated_data( string $scope, string $source_uuid, string $secret_ref, string $secret_kind, string $key_id ): array {
		if ( ! class_exists( 'Free_Library_Source_Canonical_JSON' ) ) {
			return self::failure( 'canonical_json_unavailable' );
		}
		$fields = array(
			'algorithm'               => self::ALGORITHM,
			'envelope_schema_version' => self::ENVELOPE_SCHEMA_VERSION,
			'key_id'                  => $key_id,
			'purpose'                 => self::PURPOSE,
			'scope'                   => $scope,
			'secret_kind'             => $secret_kind,
			'secret_ref'              => $secret_ref,
			'source_uuid'             => $source_uuid,
		);
		try {
			$result = Free_Library_Source_Canonical_JSON::encode( $fields );
		} catch ( Throwable $exception ) {
			return self::failure( 'canonical_json_failed' );
		}
		if ( 'accepted' !== ( $result['state'] ?? null ) || ! isset( $result['payload'] ) || '' === $result['payload'] ) {
			return self::failure( 'canonical_json_invalid' );
		}
		return array(
			'status'  => 'ok',
			'payload' => $result['payload'],
		);
	}

	/** Derives an envelope key from provider key material and its context.
	 *
	 * @param string $key Provider key material.
	 * @param string $context Canonical associated-data payload used as HKDF context.
	 * @return array<string,mixed> Derived key result or finite failure result.
	 */
	private static function derive_key( string $key, string $context ): array {
		try {
			$derived = hash_hkdf( 'sha256', $key, self::KEY_BYTES, $context, '' );
		} catch ( Throwable $exception ) {
			return self::failure( 'hkdf_failed' );
		}
		return self::KEY_BYTES === strlen( $derived )
			? array(
				'status' => 'ok',
				'key'    => $derived,
			)
			: self::failure( 'hkdf_failed' );
	}

	/** Checks the provider key identifier format.
	 *
	 * @param mixed $value Candidate key identifier.
	 * @return bool Whether the value is a valid key identifier.
	 */
	private static function valid_key_id( $value ): bool {
		return is_string( $value ) && strlen( $value ) <= 64 && '' !== $value && 1 === preg_match( '/^[A-Za-z0-9._-]+$/D', $value );
	}

	/** Checks the opaque source-secret reference format.
	 *
	 * @param mixed $value Candidate secret reference.
	 * @return bool Whether the value is a valid secret reference.
	 */
	private static function valid_secret_ref( $value ): bool {
		return is_string( $value ) && strlen( $value ) <= 64 && 1 === preg_match( '/^sec_v1_[A-Za-z0-9_-]+$/D', $value );
	}

	/** Checks the lowercase source-secret kind identifier format.
	 *
	 * @param mixed $value Candidate secret kind.
	 * @return bool Whether the value is a valid secret kind.
	 */
	private static function valid_secret_kind( $value ): bool {
		return is_string( $value ) && strlen( $value ) <= 32 && 1 === preg_match( '/^[a-z][a-z0-9_]*$/D', $value );
	}

	/**
	 * Checks whether an envelope contains exactly the expected fields.
	 *
	 * @param array<string,mixed> $value Candidate envelope.
	 * @param array<int,string>   $keys Exact key set.
	 * @return bool Whether both key sets match.
	 */
	private static function exact_keys( array $value, array $keys ): bool {
		$actual = array_keys( $value );
		sort( $actual );
		sort( $keys );
		return $actual === $keys;
	}

	/** Encodes bytes using unpadded URL-safe Base64.
	 *
	 * @param string $value Bytes to encode.
	 * @return string Encoded value without padding.
	 */
	private static function base64url_encode( string $value ): string {
		return rtrim( strtr( base64_encode( $value ), '+/', '-_' ), '=' );
	}

	/**
	 * Decodes and validates one bounded unpadded URL-safe Base64 value.
	 *
	 * @param mixed $value Candidate encoded value.
	 * @param int   $maximum_bytes Maximum decoded byte count.
	 * @return string|null Decoded bytes, or null when invalid or too large.
	 */
	private static function base64url_decode( $value, int $maximum_bytes ) {
		$maximum_encoded_bytes = intdiv( $maximum_bytes + 2, 3 ) * 4;
		if ( ! is_string( $value ) || '' === $value || strlen( $value ) > $maximum_encoded_bytes || 1 !== preg_match( '/^[A-Za-z0-9_-]+$/D', $value ) || 1 === strlen( $value ) % 4 ) {
			return null;
		}
		$decoded = base64_decode( strtr( $value, '-_', '+/' ) . str_repeat( '=', ( 4 - strlen( $value ) % 4 ) % 4 ), true );
		if ( false === $decoded || strlen( $decoded ) > $maximum_bytes || self::base64url_encode( $decoded ) !== $value ) {
			return null;
		}
		return $decoded;
	}

	/** Builds a finite error result for a supported failure reason.
	 *
	 * @param string $reason_code Requested failure reason.
	 * @return array<string,string> Error status and normalized reason code.
	 */
	private static function failure( string $reason_code ): array {
		$allowed = array(
			'plaintext_empty',
			'plaintext_too_large',
			'scope_invalid',
			'source_uuid_invalid',
			'secret_ref_invalid',
			'secret_kind_invalid',
			'primitive_unavailable',
			'provider_unavailable',
			'provider_invalid',
			'key_unavailable',
			'key_invalid',
			'key_id_invalid',
			'key_id_mismatch',
			'canonical_json_unavailable',
			'canonical_json_failed',
			'canonical_json_invalid',
			'hkdf_failed',
			'nonce_generation_failed',
			'encryption_failed',
			'envelope_invalid',
			'encoding_invalid',
			'decryption_failed',
		);
		return array(
			'status'      => 'error',
			'reason_code' => in_array( $reason_code, $allowed, true ) ? $reason_code : 'encryption_failed',
		);
	}
}

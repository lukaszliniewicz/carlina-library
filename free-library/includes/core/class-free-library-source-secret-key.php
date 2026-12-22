<?php
/**
 * The source-secret key an administrator sets in wp-config.php.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! interface_exists( 'Free_Library_Source_Secret_Key_Provider' ) ) {
	require_once __DIR__ . '/interface-free-library-source-secret-key-provider.php';
}
if ( ! class_exists( 'Free_Library_Source_Secret_Crypto' ) ) {
	require_once __DIR__ . '/class-free-library-source-secret-crypto.php';
}

/**
 * Supplies the key in `CARLINA_LIBRARY_SECRETS_KEY`: 32 random bytes in base64.
 *
 * Anything else means that no key is configured. A key is never derived from a
 * malformed value or from the WordPress salts, which change for other reasons
 * and would silently make every stored credential unreadable.
 */
final class Free_Library_Source_Secret_Key implements Free_Library_Source_Secret_Key_Provider {
	/** Name of the constant that holds the key. */
	const CONSTANT = 'CARLINA_LIBRARY_SECRETS_KEY';

	/**
	 * Configured value, or null when the constant is not defined.
	 *
	 * @var mixed
	 */
	private $configured;

	/**
	 * Take the configured value without judging it yet.
	 *
	 * @param mixed $configured Base64 key; null reads the constant.
	 */
	public function __construct( #[\SensitiveParameter] mixed $configured = null ) {
		$this->configured = $configured ?? ( defined( self::CONSTANT ) ? constant( self::CONSTANT ) : null );
	}

	/**
	 * A new key, as the text to put in wp-config.php.
	 *
	 * @return string Base64 of 32 random bytes.
	 */
	public static function generate(): string {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Text form of random key bytes.
		return base64_encode( random_bytes( Free_Library_Source_Secret_Crypto::KEY_BYTES ) );
	}

	/**
	 * Return the configured key and its identifier.
	 *
	 * @return array<string,string> `{status, key_id, key}` or `{status, reason_code}`.
	 */
	public function active_key(): array {
		if ( null === $this->configured ) {
			return $this->error( 'not_configured' );
		}
		if ( ! is_string( $this->configured ) || 1 !== preg_match( '/\A(?:[A-Za-z0-9+\/]{4})*(?:[A-Za-z0-9+\/]{2}==|[A-Za-z0-9+\/]{3}=)?\z/', $this->configured ) ) {
			return $this->error( 'invalid_encoding' );
		}
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Text form of random key bytes.
		$key = base64_decode( $this->configured, true );
		if ( ! is_string( $key ) || Free_Library_Source_Secret_Crypto::KEY_BYTES !== strlen( $key ) ) {
			return $this->error( 'wrong_length' );
		}

		return array(
			'status' => 'ok',
			// A changed key has another identifier, so it is not mistaken for a damaged secret.
			'key_id' => 'k1-' . substr( hash( 'sha256', "carlina-library/source-secret-key-id\0" . $key ), 0, 16 ),
			'key'    => $key,
		);
	}

	/**
	 * Return the configured key only if it is the one asked for.
	 *
	 * @param string $key_id Identifier stored with an envelope.
	 * @return array<string,string> `{status, key_id, key}` or `{status, reason_code}`.
	 */
	public function resolve_key( string $key_id ): array {
		$active = $this->active_key();
		if ( 'ok' === $active['status'] && ! hash_equals( $active['key_id'], $key_id ) ) {
			return $this->error( 'key_changed' );
		}
		return $active;
	}

	/**
	 * Build a failure without key data.
	 *
	 * @param string $reason Finite reason.
	 * @return array{status:string,reason_code:string}
	 */
	private function error( string $reason ): array {
		return array(
			'status'      => 'error',
			'reason_code' => $reason,
		);
	}
}

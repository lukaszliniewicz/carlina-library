<?php

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-source-canonical-json.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/interface-free-library-source-secret-key-provider.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-source-secret-crypto.php';

function source_secret_native_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

final class Source_Secret_Native_Key_Provider implements Free_Library_Source_Secret_Key_Provider {
	public function active_key(): array {
		return array( 'status' => 'ok', 'key_id' => 'native-test-key', 'key' => str_repeat( 'N', 32 ) );
	}

	public function resolve_key( string $key_id ): array {
		return 'native-test-key' === $key_id
			? $this->active_key()
			: array( 'status' => 'error', 'reason_code' => 'missing' );
	}
}

$crypto = new Free_Library_Source_Secret_Crypto(
	new Source_Secret_Native_Key_Provider(),
	static function ( int $length ): string {
		return str_repeat( 'R', $length );
	}
);
$source_uuid = '123e4567-e89b-42d3-a456-426614174000';
$secret_ref  = 'sec_v1_native_test';
$encrypted   = $crypto->encrypt( 'native primitive credential', 'wp_', $source_uuid, $secret_ref, 'webdav' );

if ( function_exists( 'sodium_crypto_aead_xchacha20poly1305_ietf_encrypt' ) && function_exists( 'sodium_crypto_aead_xchacha20poly1305_ietf_decrypt' ) && function_exists( 'hash_hkdf' ) ) {
	source_secret_native_assert( 'ok' === $encrypted['status'], 'A supported PHP row must exercise native XChaCha20-Poly1305.' );
	$decrypted = $crypto->decrypt( $encrypted, 'wp_', $source_uuid, $secret_ref, 'webdav' );
	source_secret_native_assert( 'ok' === $decrypted['status'] && 'native primitive credential' === $decrypted['plaintext'], 'Native XChaCha20-Poly1305 must round-trip exactly.' );
	fwrite( STDOUT, "Source-secret native primitive regression passed (native sodium).\n" );
	exit( 0 );
}

source_secret_native_assert( 'error' === $encrypted['status'] && 'primitive_unavailable' === $encrypted['reason_code'], 'A PHP row without sodium/HKDF must fail closed with the finite primitive-unavailable reason.' );
source_secret_native_assert( false === strpos( serialize( $encrypted ), 'native primitive credential' ), 'Primitive-unavailable failures must redact plaintext.' );
fwrite( STDOUT, "Source-secret native primitive regression passed (primitive unavailable, fail closed).\n" );

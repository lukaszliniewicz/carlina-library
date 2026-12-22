<?php

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );

// The execution image used by this contract suite may omit ext-sodium. These
// test-only shims preserve the native function boundary with synthetic AEAD;
// production code never selects an alternate primitive.
if ( ! function_exists( 'sodium_crypto_aead_xchacha20poly1305_ietf_encrypt' ) ) {
	function sodium_crypto_aead_xchacha20poly1305_ietf_encrypt( string $message, string $associated_data, string $nonce, string $key ): string {
		return substr( hash_hmac( 'sha256', $associated_data . $nonce . $message, $key, true ), 0, 16 ) . $message;
	}
}
if ( ! function_exists( 'sodium_crypto_aead_xchacha20poly1305_ietf_decrypt' ) ) {
	function sodium_crypto_aead_xchacha20poly1305_ietf_decrypt( string $ciphertext, string $associated_data, string $nonce, string $key ) {
		if ( strlen( $ciphertext ) < 16 ) {
			return false;
		}
		$tag       = substr( $ciphertext, 0, 16 );
		$plaintext = substr( $ciphertext, 16 );
		$expected  = substr( hash_hmac( 'sha256', $associated_data . $nonce . $plaintext, $key, true ), 0, 16 );
		return hash_equals( $expected, $tag ) ? $plaintext : false;
	}
}

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-source-canonical-json.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-source-boundary-storage.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/interface-free-library-source-secret-key-provider.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-source-secret-crypto.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-source-secret-store.php';

function source_secret_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

final class Source_Secret_Test_Key_Provider implements Free_Library_Source_Secret_Key_Provider {
	public $keys = array();
	public $active = 'key-one';
	public $mode = 'normal';

	public function active_key(): array {
		if ( 'throw' === $this->mode ) {
			throw new RuntimeException( 'provider failed' );
		}
		if ( 'malformed' === $this->mode ) {
			return array( 'status' => 'ok', 'key_id' => $this->active, 'key' => 'not-a-key' );
		}
		if ( ! isset( $this->keys[ $this->active ] ) ) {
			return array( 'status' => 'error', 'reason_code' => 'missing' );
		}
		return array( 'status' => 'ok', 'key_id' => $this->active, 'key' => $this->keys[ $this->active ] );
	}

	public function resolve_key( string $key_id ): array {
		if ( 'throw' === $this->mode ) {
			throw new RuntimeException( 'provider failed' );
		}
		if ( 'malformed' === $this->mode ) {
			return array( 'status' => 'ok', 'key_id' => $key_id, 'key' => 'not-a-key' );
		}
		if ( ! isset( $this->keys[ $key_id ] ) ) {
			return array( 'status' => 'error', 'reason_code' => 'missing' );
		}
		return array( 'status' => 'ok', 'key_id' => $key_id, 'key' => $this->keys[ $key_id ] );
	}
}

final class Source_Secret_Test_WPDB {
	public $prefix = 'wp_';
	public $options = 'wp_options';
	public $last_error = '';
	public $rows = array();
	public $queries = array();
	public $mode = 'normal';

	public function prepare( $query, ...$args ) {
		return array( 'query' => $query, 'args' => $args );
	}

	public function get_row( $prepared, $output = null ) {
		$this->queries[] = array( 'kind' => 'read', 'prepared' => $prepared );
		if ( 'read_error' === $this->mode ) {
			$this->last_error = 'read failed';
			return null;
		}
		$ref = $prepared['args'][0] ?? null;
		return isset( $this->rows[ $ref ] ) ? $this->rows[ $ref ] : null;
	}

	public function query( $prepared ) {
		$this->queries[] = array( 'kind' => 'write', 'prepared' => $prepared );
		$this->last_error = '';
		$query = $prepared['query'] ?? '';
		$args  = $prepared['args'] ?? array();
		if ( false !== strpos( $query, 'INSERT INTO' ) ) {
			$ref = $args[0] ?? null;
			if ( isset( $this->rows[ $ref ] ) ) {
				$this->last_error = 'duplicate';
				return false;
			}
			$this->rows[ $ref ] = array(
				'secret_ref' => $args[0], 'source_uuid' => $args[1], 'secret_kind' => $args[2], 'envelope_schema_version' => $args[3],
				'algorithm' => $args[4], 'key_id' => $args[5], 'nonce' => $args[6], 'ciphertext' => $args[7], 'state' => $args[8],
				'revision' => $args[9], 'created_by' => $args[10], 'updated_by' => $args[11], 'created_at' => $args[12], 'updated_at' => $args[13],
			);
			return 'false_after_write' === $this->mode ? false : 1;
		}
		if ( false !== strpos( $query, 'UPDATE' ) ) {
			$ref = $args[7] ?? null;
			$current_revision = $args[11] ?? null;
			if ( ! isset( $this->rows[ $ref ] ) || $this->rows[ $ref ]['source_uuid'] !== ( $args[8] ?? null ) || $this->rows[ $ref ]['secret_kind'] !== ( $args[9] ?? null ) || self::to_int( $this->rows[ $ref ]['revision'] ) !== self::to_int( $current_revision ) ) {
				return 0;
			}
			$this->rows[ $ref ]['key_id'] = $args[0];
			$this->rows[ $ref ]['nonce'] = $args[1];
			$this->rows[ $ref ]['ciphertext'] = $args[2];
			$this->rows[ $ref ]['state'] = $args[3];
			$this->rows[ $ref ]['revision'] = $args[4];
			$this->rows[ $ref ]['updated_by'] = $args[5];
			$this->rows[ $ref ]['updated_at'] = $args[6];
			return 'false_after_write' === $this->mode ? false : 1;
		}
		$this->last_error = 'unexpected write';
		return false;
	}

	private static function to_int( $value ): int {
		return (int) $value;
	}
}

$source_uuid = '123e4567-e89b-42d3-a456-426614174000';
$scope       = 'wp_';
$secret_kind = 'webdav';
$secret_ref  = 'sec_v1_testref';
$key_one     = str_repeat( 'A', 32 );
$key_two     = str_repeat( 'B', 32 );
$provider    = new Source_Secret_Test_Key_Provider();
$provider->keys = array( 'key-one' => $key_one, 'key-two' => $key_two );
$nonce       = 0;
$crypto      = new Free_Library_Source_Secret_Crypto(
	$provider,
	static function ( int $length ) use ( &$nonce ): string {
		$nonce++;
		return str_repeat( chr( 64 + $nonce ), $length );
	}
);

$encrypted = $crypto->encrypt( "binary\0credential", $scope, $source_uuid, $secret_ref, $secret_kind );
source_secret_assert( 'ok' === $encrypted['status'], 'Valid credentials must encrypt.' );
$nonce_encoded = $encrypted['nonce'];
$nonce_padding = ( 4 - strlen( $nonce_encoded ) % 4 ) % 4;
source_secret_assert( 24 === strlen( base64_decode( strtr( $nonce_encoded, '-_', '+/' ) . str_repeat( '=', $nonce_padding ), true ) ), 'Encrypted nonce must represent exactly 24 bytes.' );
$decrypted = $crypto->decrypt( $encrypted, $scope, $source_uuid, $secret_ref, $secret_kind );
source_secret_assert( 'ok' === $decrypted['status'] && "binary\0credential" === $decrypted['plaintext'], 'Encrypted credentials must decrypt exactly.' );
$second_encrypted = $crypto->encrypt( 'second', $scope, $source_uuid, 'sec_v1_secondref', $secret_kind );
source_secret_assert( 'ok' === $second_encrypted['status'] && $encrypted['nonce'] !== $second_encrypted['nonce'], 'Each envelope must receive a fresh nonce.' );
$maximum_plaintext = str_repeat( 'm', Free_Library_Source_Secret_Crypto::MAX_PLAINTEXT_BYTES );
$maximum_encrypted = $crypto->encrypt( $maximum_plaintext, $scope, $source_uuid, 'sec_v1_maximumref', $secret_kind );
$maximum_decrypted = $crypto->decrypt( $maximum_encrypted, $scope, $source_uuid, 'sec_v1_maximumref', $secret_kind );
source_secret_assert( 'ok' === $maximum_decrypted['status'] && hash_equals( $maximum_plaintext, $maximum_decrypted['plaintext'] ), 'The accepted maximum plaintext must round-trip through the canonical encoded bound.' );

$tampered = $encrypted;
$tampered['ciphertext'] = substr( $tampered['ciphertext'], 0, -1 ) . ( 'A' === substr( $tampered['ciphertext'], -1 ) ? 'B' : 'A' );
$tampered_result = $crypto->decrypt( $tampered, $scope, $source_uuid, $secret_ref, $secret_kind );
source_secret_assert( 'error' === $tampered_result['status'], 'Ciphertext tampering must fail closed.' );
$wrong_context = $crypto->decrypt( $encrypted, $scope, $source_uuid, 'sec_v1_otherref', $secret_kind );
source_secret_assert( 'error' === $wrong_context['status'], 'Reference/context changes must fail authentication.' );
$wrong_scope = $crypto->decrypt( $encrypted, 'wp_other_', $source_uuid, $secret_ref, $secret_kind );
source_secret_assert( 'error' === $wrong_scope['status'], 'Table-scope changes must fail authentication.' );
$wrong_uuid = $crypto->decrypt( $encrypted, $scope, '123e4567-e89b-42d3-a456-426614174001', $secret_ref, $secret_kind );
source_secret_assert( 'error' === $wrong_uuid['status'], 'Source UUID changes must fail authentication.' );
$wrong_kind = $crypto->decrypt( $encrypted, $scope, $source_uuid, $secret_ref, 'other_kind' );
source_secret_assert( 'error' === $wrong_kind['status'], 'Secret-kind changes must fail authentication.' );
$noncanonical = $encrypted;
$noncanonical['nonce'] .= '=';
source_secret_assert( 'error' === $crypto->decrypt( $noncanonical, $scope, $source_uuid, $secret_ref, $secret_kind )['status'], 'Padded encodings must be rejected.' );
$provider->active = 'missing';
source_secret_assert( 'error' === $crypto->encrypt( 'secret', $scope, $source_uuid, $secret_ref, $secret_kind )['status'], 'Missing active keys must fail closed.' );
$provider->active = 'key-one';
$provider->mode = 'malformed';
source_secret_assert( 'error' === $crypto->encrypt( 'secret', $scope, $source_uuid, $secret_ref, $secret_kind )['status'], 'Malformed provider keys must fail closed.' );
$provider->mode = 'throw';
source_secret_assert( 'error' === $crypto->encrypt( 'secret', $scope, $source_uuid, $secret_ref, $secret_kind )['status'], 'Throwing providers must fail closed.' );
$provider->mode = 'normal';
$provider->active = 'key-one';

global $wpdb;
$wpdb = new Source_Secret_Test_WPDB();
$refs = array( $secret_ref, 'sec_v1_store_ref' );
$store = new Free_Library_Source_Secret_Store(
	$crypto,
	static function () use ( &$refs ): string { return array_shift( $refs ); },
	static function (): string { return '2026-08-25 12:00:00'; },
	static function (): array { return array( 'status' => 'verified', 'verified' => true, 'schema_version' => 14 ); }
);

$wpdb->mode = 'false_after_write';
$created = $store->create( $source_uuid, $secret_kind, 'stored secret', 7 );
source_secret_assert( 'ok' === $created['status'] && $secret_ref === $created['secret_ref'] && 1 === $created['revision'], 'Create must succeed through ambiguous exact readback.' );
$last_write = null;
foreach ( array_reverse( $wpdb->queries ) as $query ) {
	if ( 'write' === $query['kind'] ) {
		$last_write = $query;
		break;
	}
}
source_secret_assert( is_array( $last_write ) && false !== strpos( $last_write['prepared']['query'], '%s' ) && false === strpos( $last_write['prepared']['query'], $secret_ref ), 'Secret insert must use prepared SQL and an interpolated-safe table.' );
$resolved = $store->resolve( $secret_ref, $source_uuid, $secret_kind );
source_secret_assert( 'ok' === $resolved['status'] && 'stored secret' === $resolved['plaintext'], 'Stored secret must resolve only through its exact context.' );
$conflict = $store->rotate( $secret_ref, $source_uuid, $secret_kind, 'new secret', 99, 7 );
source_secret_assert( 'error' === $conflict['status'] && 'revision_conflict' === $conflict['reason_code'], 'Unexpected revisions must fail without mutation.' );
$key_loss_secret = $store->create( $source_uuid, $secret_kind, 'credential whose key will be lost', 7 );
source_secret_assert( 'ok' === $key_loss_secret['status'], 'A second credential must be available for key-loss revocation coverage.' );

$provider->active = 'key-two';
$rotated = $store->rotate( $secret_ref, $source_uuid, $secret_kind, 'new secret', 1, 8 );
source_secret_assert( 'ok' === $rotated['status'] && 2 === $rotated['revision'], 'Rotation must CAS and increment the revision.' );
$rotated_resolved = $store->resolve( $secret_ref, $source_uuid, $secret_kind );
source_secret_assert( 'ok' === $rotated_resolved['status'] && 'new secret' === $rotated_resolved['plaintext'], 'Rotated secrets must decrypt with the new active key.' );
$provider->keys = array( 'key-two' => $key_two );
source_secret_assert( 'error' === $crypto->decrypt( $encrypted, $scope, $source_uuid, $secret_ref, $secret_kind )['status'], 'Old keys must not be silently recreated or accepted.' );
$inspected_without_key = $store->inspect( $key_loss_secret['secret_ref'], $source_uuid, $secret_kind );
source_secret_assert( 'ok' === $inspected_without_key['status'] && 1 === $inspected_without_key['revision'] && ! isset( $inspected_without_key['plaintext'] ), 'Lifecycle inspection must remain metadata-only and usable after key loss.' );
$revoked_without_key = $store->revoke( $key_loss_secret['secret_ref'], $source_uuid, $secret_kind, 1, 9 );
source_secret_assert( 'ok' === $revoked_without_key['status'] && 'revoked' === $revoked_without_key['state'], 'Key loss must not prevent revision-CAS revocation.' );

$revoked = $store->revoke( $secret_ref, $source_uuid, $secret_kind, 2, 9 );
source_secret_assert( 'ok' === $revoked['status'] && 'revoked' === $revoked['state'] && 3 === $revoked['revision'], 'Revoke must CAS to the finite revoked state.' );
$resolved_revoked = $store->resolve( $secret_ref, $source_uuid, $secret_kind );
source_secret_assert( 'error' === $resolved_revoked['status'] && 'secret_revoked' === $resolved_revoked['reason_code'], 'Revoked secrets must never resolve.' );
$rotated_revoked = $store->rotate( $secret_ref, $source_uuid, $secret_kind, 'nope', 3, 9 );
source_secret_assert( 'error' === $rotated_revoked['status'] && 'secret_revoked' === $rotated_revoked['reason_code'], 'Revoked secrets must never rotate.' );

$unavailable = new Free_Library_Source_Secret_Store( $crypto, null, null, static function (): array { return array( 'status' => 'not_ready', 'verified' => false, 'schema_version' => 14 ); } );
$unavailable_result = $unavailable->resolve( $secret_ref, $source_uuid, $secret_kind );
source_secret_assert( 'error' === $unavailable_result['status'] && 'schema_unavailable' === $unavailable_result['reason_code'], 'Schema-unready stores must fail closed without a write.' );

$sensitive = array( $key_one, $key_two, 'stored secret', 'new secret', $encrypted['ciphertext'], $encrypted['nonce'], $secret_ref );
foreach ( array( $tampered_result, $wrong_context, $resolved_revoked, $rotated_revoked, $unavailable_result ) as $failure ) {
	$serialized = serialize( $failure );
	foreach ( $sensitive as $value ) {
		source_secret_assert( false === strpos( $serialized, $value ), 'Failure envelopes must redact secret material and opaque references.' );
	}
}

echo "Source-secret boundary regression passed.\n";

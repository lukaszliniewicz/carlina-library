<?php
/**
 * The source-secret key from wp-config.php.
 */

require __DIR__ . '/fixtures/source-connector-bootstrap.php';
require dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-source-canonical-json.php';
require dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-source-secret-key.php';

$none = new Free_Library_Source_Secret_Key();
connector_same( array( 'status' => 'error', 'reason_code' => 'not_configured' ), $none->active_key(), 'Without the constant there is no key.' );
connector_same( 'not_configured', $none->resolve_key( 'k1-x' )['reason_code'], 'Without the constant nothing resolves.' );

foreach ( array(
	'invalid_encoding' => array( true, 'not base64!', str_repeat( 'A', 43 ), base64_encode( random_bytes( 32 ) ) . "\n" ),
	'wrong_length'     => array( '', base64_encode( random_bytes( 31 ) ), base64_encode( random_bytes( 33 ) ), base64_encode( random_bytes( 64 ) ) ),
) as $reason => $values ) {
	foreach ( $values as $value ) {
		connector_same( array( 'status' => 'error', 'reason_code' => $reason ), ( new Free_Library_Source_Secret_Key( $value ) )->active_key(), 'A malformed value configures no key: ' . $reason );
	}
}

$text = Free_Library_Source_Secret_Key::generate();
connector_same( 32, strlen( (string) base64_decode( $text, true ) ), 'A generated key is 32 bytes of base64.' );
connector_assert( Free_Library_Source_Secret_Key::generate() !== $text, 'Generated keys differ.' );

define( 'CARLINA_LIBRARY_SECRETS_KEY', $text );
$key    = new Free_Library_Source_Secret_Key();
$active = $key->active_key();
connector_same( array( 'status', 'key_id', 'key' ), array_keys( $active ), 'The key has the shape the crypto expects.' );
connector_same( base64_decode( $text, true ), $active['key'], 'The key is the decoded constant.' );
connector_same( $active, $key->resolve_key( $active['key_id'] ), 'The key resolves by its identifier.' );

$other = new Free_Library_Source_Secret_Key( Free_Library_Source_Secret_Key::generate() );
connector_same( 'key_changed', $other->resolve_key( $active['key_id'] )['reason_code'], 'Another key is not offered for an old identifier.' );

$context = array( 'installation', '11111111-1111-4111-8111-111111111111', 'sec_v1_abc', 'app_password' );
$crypto  = new Free_Library_Source_Secret_Crypto( $key );
$sealed  = $crypto->encrypt( 'app password', ...$context );
connector_same( 'app password', $crypto->decrypt( $sealed, ...$context )['plaintext'], 'A secret survives a round trip.' );
$changed = ( new Free_Library_Source_Secret_Crypto( $other ) )->decrypt( $sealed, ...$context );
$damaged                  = $sealed;
$damaged['ciphertext'][0] = 'A' === $damaged['ciphertext'][0] ? 'B' : 'A';
$broken                   = $crypto->decrypt( $damaged, ...$context );
connector_same( 'key_unavailable', $changed['reason_code'] ?? null, 'A changed key is reported as a missing key.' );
connector_same( 'decryption_failed', $broken['reason_code'] ?? null, 'A damaged secret is reported as such.' );

echo "Source secret key contract passed.\n";

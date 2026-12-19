<?php
/**
 * Exercise actual authenticated encryption through the existing policy-fixture bootstrap.
 *
 * @package FreeLibraryTests
 */

declare(strict_types=1);

define( 'ITEM_OUTLINE_CURSOR_BOOTSTRAP_ONLY', true );
require_once __DIR__ . '/item-read-policy-boundary-regression.php';

$context            = array(
	'parent_id'    => 17,
	'principal_id' => 5,
	'share_token'  => 'synthetic-long-bearer-not-for-serialization',
	'language'     => 'fr',
);
$now                = 2000000000;
$clock              = static function () use ( &$now ): int {
	return $now;
};
$codec              = new Free_Library_Item_Outline_Cursor( $clock, static fn( int $length ): string => str_repeat( 'n', $length ) );
$assert_invalid     = static function ( $value ): void {
	item_read_policy_assert( is_wp_error( $value ) && 'catalogue_outline_invalid' === $value->get_error_code() && array( 'status' => 400 ) === $value->get_error_data(), 'Malformed, changed-context or expired cursor has only the finite 400 response.' );
};
$assert_unavailable = static function ( $value ): void {
	item_read_policy_assert( is_wp_error( $value ) && 'catalogue_unavailable' === $value->get_error_code() && array( 'status' => 503 ) === $value->get_error_data(), 'Primitive/key/encoding failures have only the finite 503 response.' );
};
if ( '--missing-crypto' === ( $argv[1] ?? '' ) ) {
	$assert_unavailable( $codec->encode( 0, 1, $context ) );
	// A canonical synthetic wire body reaches only the missing-primitive guard.
	$assert_unavailable( $codec->decode( 'v1.eHh4eHh4eHh4eHh4eHh4eHh4eHh4eHh4eHh4eHg', $context ) );
	echo "Missing crypto fails closed.\n";
	exit( 0 );
}
foreach ( array( -2147483648, -1, 0, 2147483647 ) as $cursor_order ) {
	$token = $codec->encode( $cursor_order, PHP_INT_MAX, $context );
	item_read_policy_assert( is_string( $token ) && str_starts_with( $token, 'v1.' ) && strlen( $token ) <= 1024 && ! str_contains( $token, '=' ) && ! str_contains( $token, $context['share_token'] ), 'Real AES-GCM returns a bounded canonical opaque cursor.' );
	item_read_policy_assert(
		array(
			'menu_order' => $cursor_order,
			'id'         => PHP_INT_MAX,
		) === $codec->decode( $token, $context ),
		'Real crypto roundtrips signed int32 orders and positive native identities.'
	);
}
$token = $codec->encode( -7, 123, $context );
foreach ( array(
	'parent_id'    => 18,
	'principal_id' => 0,
	'share_token'  => 'changed-bearer',
	'language'     => 'FR',
) as $key => $value ) {
	$assert_invalid( $codec->decode( $token, array_replace( $context, array( $key => $value ) ) ) );
}
$GLOBALS['item_outline_blog_id'] = 2;
$assert_invalid( $codec->decode( $token, $context ) );
unset( $GLOBALS['item_outline_blog_id'] );
$GLOBALS['item_outline_home'] = 'https://changed-outline.invalid';
$assert_invalid( $codec->decode( $token, $context ) );
unset( $GLOBALS['item_outline_home'] );
$GLOBALS['item_outline_salt'] = str_repeat( 'rotated-synthetic-salt-', 3 );
$assert_invalid( $codec->decode( $token, $context ) );
unset( $GLOBALS['item_outline_salt'] );
$now += 899;
item_read_policy_assert(
	array(
		'menu_order' => -7,
		'id'         => 123,
	) === $codec->decode( $token, $context ),
	'Cursor remains valid strictly before expiry.'
);
++$now;
$assert_invalid( $codec->decode( $token, $context ) );
$now -= 901;
$assert_invalid( $codec->decode( $token, $context ) );
++$now;
foreach ( array( '', 'v2.' . substr( $token, 3 ), $token . '=', 'v1.+/=', 'v1.A', 'v1.AAAA', str_repeat( 'x', 1024 ), str_repeat( 'x', 1025 ) ) as $malformed ) {
	$assert_invalid( $codec->decode( $malformed, $context ) );
}
// Decode synthetic wire bytes only to exercise authenticated tampering refusal.
$bytes = base64_decode( strtr( substr( $token, 3 ), '-_', '+/' ), true );
foreach ( array( 0, 12, 28, strlen( $bytes ) - 1 ) as $offset ) {
	$tampered            = $bytes;
	$tampered[ $offset ] = chr( ord( $tampered[ $offset ] ) ^ 1 );
	// Re-encode modified synthetic bytes so authentication, rather than syntax, rejects them.
	$assert_invalid( $codec->decode( 'v1.' . rtrim( strtr( base64_encode( $tampered ), '+/', '-_' ), '=' ), $context ) );
}
$material_method = new ReflectionMethod( Free_Library_Item_Outline_Cursor::class, 'cryptographic_context' );
$material        = $material_method->invoke( $codec, $context );
$seal_plaintext  = static function ( string $plain ) use ( $material ): string {
	$tag    = '';
	$nonce  = str_repeat( 'm', 12 );
	$cipher = openssl_encrypt( $plain, 'aes-256-gcm', $material['key'], OPENSSL_RAW_DATA, $nonce, $tag, $material['aad'], 16 );
	// Synthetic authenticated envelopes exercise strict decoded-claim admission.
	return 'v1.' . rtrim( strtr( base64_encode( $nonce . $tag . $cipher ), '+/', '-_' ), '=' );
};
foreach ( array( '{}', '{bad', '[]', '{"menu_order":"0","id":1,"expires":2000000900}', '{"menu_order":0,"id":1,"expires":2000000901}', '{"menu_order":0,"id":0,"expires":2000000900}', '{"menu_order":2147483648,"id":1,"expires":2000000900}', '{"menu_order":0,"id":1,"expires":2000000900,"grant":true}' ) as $plain ) {
	$assert_invalid( $codec->decode( $seal_plaintext( $plain ), $context ) );
}
foreach ( array( -2147483649, 2147483648 ) as $cursor_order ) {
	$assert_invalid( $codec->encode( $cursor_order, 1, $context ) );
}
$assert_invalid( $codec->encode( 0, 0, $context ) );
foreach ( array( array(), array_replace( $context, array( 'parent_id' => '17' ) ), array_replace( $context, array( 'principal_id' => -1 ) ), $context + array( 'per_page' => 1 ) ) as $invalid_context ) {
	$assert_invalid( $codec->encode( 0, 1, $invalid_context ) );
	$assert_invalid( $codec->decode( $token, $invalid_context ) );
}
foreach ( array( '', 'short', false ) as $bad_salt ) {
	$GLOBALS['item_outline_salt'] = $bad_salt;
	$assert_unavailable( $codec->encode( 0, 1, $context ) );
	$assert_unavailable( $codec->decode( $token, $context ) );
}
unset( $GLOBALS['item_outline_salt'] );
$GLOBALS['item_outline_salt_throw'] = true;
$assert_unavailable( $codec->encode( 0, 1, $context ) );
unset( $GLOBALS['item_outline_salt_throw'] );
foreach ( array( 'false', 'throw' ) as $encoding_mode ) {
	$GLOBALS['item_read_policy_state']['json_encode_mode'] = $encoding_mode;
	$assert_unavailable( $codec->encode( 0, 1, $context ) );
}
$GLOBALS['item_read_policy_state']['json_encode_mode'] = 'normal';
$bad_nonce = new Free_Library_Item_Outline_Cursor( $clock, static fn(): string => 'short' );
$assert_unavailable( $bad_nonce->encode( 0, 1, $context ) );
$throw_nonce = new Free_Library_Item_Outline_Cursor(
	$clock,
	static function (): string {
		throw new RuntimeException( 'Synthetic RNG failure.' );
	}
);
$assert_unavailable( $throw_nonce->encode( 0, 1, $context ) );
$bad_clock = new Free_Library_Item_Outline_Cursor( static fn(): float => 1.5 );
$assert_unavailable( $bad_clock->encode( 0, 1, $context ) );
$assert_unavailable( $bad_clock->decode( $token, $context ) );
$random_codec = new Free_Library_Item_Outline_Cursor( $clock );
item_read_policy_assert( $random_codec->encode( 0, 1, $context ) !== $random_codec->encode( 0, 1, $context ), 'Default nonce source supplies fresh random nonces.' );
$command = array( PHP_BINARY, '-d', 'disable_functions=openssl_encrypt', __FILE__, '--missing-crypto' );
// Fixed PHP_BINARY arguments test a missing native primitive without a shell.
$process = proc_open(
	$command,
	array(
		1 => array( 'pipe', 'w' ),
		2 => array( 'pipe', 'w' ),
	),
	$pipes
);
item_read_policy_assert( is_resource( $process ), 'Missing-primitive subprocess starts.' );
$stdout = stream_get_contents( $pipes[1] );
$stderr = stream_get_contents( $pipes[2] );
// Close only the pipes returned by this owned subprocess.
fclose( $pipes[1] );
fclose( $pipes[2] );
$process_status = proc_close( $process );
item_read_policy_assert( 0 === $process_status && '' === $stderr && str_contains( $stdout, 'Missing crypto fails closed.' ), 'Actual unavailable encryption primitive returns the finite 503 response.' );
echo 'Item outline cursor regression passed (' . (int) $GLOBALS['item_read_policy_assertions'] . " assertions).\n";

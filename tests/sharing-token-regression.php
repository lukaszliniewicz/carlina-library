<?php
/**
 * Check the native sharing-token primitive without bootstrapping WordPress.
 *
 * @package FreeLibrary
 */

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );

/**
 * Fail if token generation tries to use WordPress password generation.
 *
 * @param int  $length             Requested password length.
 * @param bool $special_chars      Whether special characters are requested.
 * @param bool $extra_special_chars Whether extra special characters are requested.
 * @return never This stub always throws.
 * @throws RuntimeException If the stub is called.
 */
function wp_generate_password( $length = 12, $special_chars = true, $extra_special_chars = false ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Keep the WordPress core function signature for this throwing stub.
	throw new RuntimeException( 'Unexpected WordPress password generator call.' );
}

/**
 * Fail if token generation tries to use a WordPress filter.
 *
 * @param string $hook_name Filter hook name.
 * @param mixed  $value     Value being filtered.
 * @param mixed  ...$args   Additional filter arguments.
 * @return never This stub always throws.
 * @throws RuntimeException If the stub is called.
 */
function apply_filters( $hook_name, $value, ...$args ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Keep the WordPress core function signature for this throwing stub.
	throw new RuntimeException( 'Unexpected WordPress filter call.' );
}

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-sharing-token.php';

$assertion_count = 0;
$assert          = static function ( bool $condition, string $message ) use ( &$assertion_count ): void {
	++$assertion_count;
	if ( ! $condition ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- CLI regression output writes only to standard streams.
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
};

$tokens = array();
try {
	for ( $index = 0; $index < 16; ++$index ) {
		$token = Free_Library_Sharing_Token::generate();
		$assert( 1 === preg_match( '/\A[A-Za-z0-9_-]{32}\z/', $token ), 'Generated tokens must contain exactly 32 base64url characters.' );
		$assert( rawurlencode( $token ) === $token, 'Generated tokens must remain unchanged by raw URL encoding.' );
		$tokens[] = $token;
	}
} catch ( Throwable $exception ) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- CLI regression output writes only to standard streams.
	fwrite( STDERR, "FAIL: Native sharing-token generation raised an exception.\n" );
	exit( 1 );
}

$assert( 16 === count( array_unique( $tokens ) ), 'The generated regression sample must contain distinct tokens.' );
// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- CLI regression output writes only to standard streams.
fwrite( STDOUT, "PASS: {$assertion_count} assertions.\n" );

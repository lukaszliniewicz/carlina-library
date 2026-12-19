<?php
/**
 * Generate URL-safe sharing tokens from the native secure random source.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Generate URL-safe sharing tokens without WordPress hooks or fallbacks. */
final class Free_Library_Sharing_Token {
	/**
	 * Generate a URL-safe token from 24 native cryptographically secure bytes.
	 *
	 * @phpstan-impure
	 * @return string A 32-character, unpadded base64url sharing token.
	 * @throws \Random\RandomException When native secure byte generation fails.
	 */
	public static function generate(): string {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- The sharing-token contract requires base64url encoding.
		return strtr( base64_encode( random_bytes( 24 ) ), '+/', '-_' );
	}
}

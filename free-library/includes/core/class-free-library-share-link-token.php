<?php
/**
 * The token of a share link, told from an earlier one by its shape.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Format of a share link token. */
final class Free_Library_Share_Link_Token {

	/** The request header a link token arrives in, and the only place it is read from. */
	const HEADER = 'X-Free-Library-Share-Token';

	/**
	 * Whether a value has the shape of a link token. An earlier token has 32 characters.
	 *
	 * @param mixed $value Candidate.
	 */
	public static function is_link( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^fl_[A-Za-z0-9_-]{43}$/D', $value );
	}

	/**
	 * Whether the item policy has to ask the links about a value.
	 *
	 * @param mixed $value Presented credential.
	 */
	public static function is_credential( $value ): bool {
		return self::is_link( $value ) || $value instanceof Free_Library_Share_Link_Grant;
	}

	/** Make a new token from 32 random bytes. */
	public static function generate(): string {
		return 'fl_' . rtrim( strtr( base64_encode( random_bytes( 32 ) ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- A random token in the URL-safe alphabet.
	}
}

/**
 * A link named by its number, for checking a signed media address again. No
 * request can make one: it is built only from a signed claim.
 */
final class Free_Library_Share_Link_Grant {

	/**
	 * Name the link.
	 *
	 * @param int $link_id Row number of the link.
	 */
	public function __construct( public readonly int $link_id ) {}
}

if ( ! function_exists( 'free_library_without_link_token' ) ) {
	/**
	 * A share token that did not come in the link header: a link token there counts
	 * as absent, so that none is ever honoured out of an address, a body or a page.
	 *
	 * @param mixed $value Candidate.
	 * @return mixed The value, or '' for a link token.
	 */
	function free_library_without_link_token( $value ) {
		return Free_Library_Share_Link_Token::is_link( is_string( $value ) ? trim( $value ) : $value ) ? '' : $value;
	}
}

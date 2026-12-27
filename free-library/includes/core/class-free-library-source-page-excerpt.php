<?php
/**
 * The excerpt of a file's first pages that a check of a scan reads.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keeps the start of the text and, further on, the lines that carry a book's
 * details: identifiers, the copyright line and years. Lengths are characters.
 */
final class Free_Library_Source_Page_Excerpt {
	/** Characters of the start that are kept. */
	const HEAD = 900;
	/** Characters of later lines that are added. */
	const MORE = 1200;
	/** Most characters of one line. */
	const MAX_LINE = 240;
	/** The longest an excerpt can be, its gap marks included. */
	const MAX_LENGTH = 2300;
	/** Lines that carry an identifier. */
	const ID = '/isbn|(?<![\d-])97[89][\d\s\x{2013}-]{10,14}\d|\bdoi\b|10\.\d{4,}\//iu';
	/** The copyright line. */
	const COPYRIGHT = '/©|copyright|\(c\)\s*\d/iu';
	/** A year, also where letters are written against it. */
	const YEAR = '/(?<![0-9])(?:1[4-9][0-9]{2}|20[0-3][0-9])(?![0-9])/';

	/**
	 * Cut a text down to what says which book it is.
	 *
	 * @param string $text Valid UTF-8 text of the first pages.
	 * @return string Lines with `[…]` where some are left out; empty for a text without any.
	 */
	public static function of( string $text ): string {
		$lines = self::lines( $text );
		$keep  = array();
		$used  = 0;
		foreach ( $lines as $index => $line ) {
			$length = mb_strlen( $line, 'UTF-8' );
			if ( $used + $length > self::HEAD ) {
				break;
			}
			$keep[ $index ] = true;
			$used          += $length + 1;
		}
		$used = 0;
		foreach ( self::telling( $lines ) as $index ) {
			$length = isset( $lines[ $index ] ) ? mb_strlen( $lines[ $index ], 'UTF-8' ) : 0;
			if ( isset( $lines[ $index ] ) && ! isset( $keep[ $index ] ) && $used + $length <= self::MORE ) {
				$keep[ $index ] = true;
				$used          += $length + 1;
			}
		}
		ksort( $keep );
		$out  = array();
		$last = -1;
		foreach ( array_keys( $keep ) as $index ) {
			if ( $last >= 0 && $index !== $last + 1 ) {
				$out[] = '[…]';
			}
			$out[] = $lines[ $index ];
			$last  = $index;
		}
		return mb_substr( implode( "\n", $out ), 0, self::MAX_LENGTH, 'UTF-8' );
	}

	/**
	 * The lines worth reading: words, or a year or an identifier.
	 *
	 * @param string $text Text.
	 * @return list<string>
	 */
	private static function lines( string $text ): array {
		$lines = array();
		foreach ( (array) preg_split( '/\R|\f/u', $text ) as $line ) {
			$line  = trim( (string) preg_replace( '/[\s\x{00A0}\x00-\x1F]+/u', ' ', (string) $line ) );
			$words = 1 === preg_match( '/[\p{L}\p{N}_]{2}/u', $line ) && '-----' !== $line && 1 !== preg_match( '/^[^\p{L}]+$/u', $line );
			if ( $words || 1 === preg_match( self::YEAR, $line ) || 1 === preg_match( self::ID, $line ) ) {
				$lines[] = mb_substr( $line, 0, self::MAX_LINE, 'UTF-8' );
			}
		}
		return $lines;
	}

	/**
	 * Positions of the later lines to add, the most telling first.
	 *
	 * @param list<string> $lines Lines.
	 * @return list<int>
	 */
	private static function telling( array $lines ): array {
		$ids    = array_slice( array_keys( (array) preg_grep( self::ID, $lines ) ), 0, 12 );
		$rights = array_keys( (array) preg_grep( self::COPYRIGHT, $lines ) );
		$years  = array_keys( (array) preg_grep( self::YEAR, $lines ) );
		$order  = array_merge( array_slice( $ids, 0, 6 ), array_slice( $rights, 0, 4 ) );
		foreach ( array_slice( $rights, 0, 4 ) as $at ) {
			array_push( $order, $at - 1, $at + 1, $at - 2, $at + 2 );
		}
		foreach ( array_slice( $ids, 0, 3 ) as $at ) {
			array_push( $order, $at - 1, $at + 1 );
		}
		return array_merge( $order, array_slice( $years, 0, 8 ), array_slice( $ids, 6 ), array_slice( $rights, 4 ), array_slice( $years, 8 ) );
	}
}

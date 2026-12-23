<?php
/**
 * The text of a catalogue file, whatever program wrote it.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Turn the bytes of an exported catalogue into UTF-8. */
final class Free_Library_Catalogue_Text {
	/** Byte order marks and what they announce. */
	const MARKS = array(
		"\xEF\xBB\xBF" => 'utf-8',
		"\xFF\xFE"     => 'utf-16le',
		"\xFE\xFF"     => 'utf-16be',
	);
	// The code pages are written out here because a host may have neither mbstring
	// nor iconv, and mbstring knows no Windows-1250 at all.
	/** Windows-1250, bytes 0x80 to 0xFF. */
	const CP1250 = "€\u{FFFD}‚\u{FFFD}„…†‡\u{FFFD}‰Š‹ŚŤŽŹ\u{FFFD}‘’“”•–—\u{FFFD}™š›śťžź\u{A0}ˇ˘Ł¤Ą¦§¨©Ş«¬\u{AD}®Ż°±˛ł´µ¶·¸ąş»Ľ˝ľżŔÁÂĂÄĹĆÇČÉĘËĚÍÎĎĐŃŇÓÔŐÖ×ŘŮÚŰÜÝŢßŕáâăäĺćçčéęëěíîďđńňóôőö÷řůúűüýţ˙";
	/** Windows-1252, bytes 0x80 to 0x9F; from 0xA0 on it is Latin-1. */
	const CP1252 = "€\u{FFFD}‚ƒ„…†‡ˆ‰Š‹Œ\u{FFFD}Ž\u{FFFD}\u{FFFD}‘’“”•–—˜™š›œ\u{FFFD}žŸ";
	/**
	 * Bytes beside a letter that Polish, Czech or Hungarian text has and western
	 * text does not: ł ą ż Ł ě ř ů ő ű and a capital Č or Ř that starts a word.
	 */
	const CENTRAL = '/(?<=[A-LN-Za-ln-z\x8C\x8F\x9C\x9F\xAF\xD3\xE6\xEA\xF1\xF3])[\xB3\xB9\xBF]|(?<=m)[\xB3\xB9\xBF](?=[a-z\x80-\xFF])|[\xA3\xA5\xAF](?=[a-z\xF3])|[\xEC\xF8\xF9\xF5\xFB](?=[A-Za-z\x80-\xFF])|[\xC8\xD8](?=[a-z])/';
	/** The letters that western text has and those three languages do not: à ã å. */
	const WESTERN = '/[\xC0\xC3\xC5\xE0\xE3\xE5]/';

	/**
	 * One well-formed UTF-8 character of two bytes or more. No repetition, so that a
	 * long file cannot run into PCRE's limits.
	 */
	const SEQUENCE = '[\xC2-\xDF][\x80-\xBF]|\xE0[\xA0-\xBF][\x80-\xBF]|[\xE1-\xEC\xEE\xEF][\x80-\xBF]{2}|\xED[\x80-\x9F][\x80-\xBF]|\xF0[\x90-\xBF][\x80-\xBF]{2}|[\xF1-\xF3][\x80-\xBF]{3}|\xF4[\x80-\x8F][\x80-\xBF]{2}';

	/**
	 * Decode a file.
	 *
	 * @param string      $bytes    Content of the file.
	 * @param string|null $encoding utf-8, utf-16le, utf-16be, windows-1252, windows-1250 or
	 *                              iso-8859-1; null finds out.
	 * @return array{text:string,encoding:string}|null Null when it is no text.
	 */
	public static function decode( string $bytes, ?string $encoding = null ): ?array {
		// A ZIP signature: a spreadsheet's own format rather than its export.
		if ( 0 === strncmp( $bytes, "PK\x03\x04", 4 ) ) {
			return null;
		}
		$encoding = 'iso-8859-1' === $encoding ? 'windows-1252' : $encoding;
		foreach ( self::MARKS as $mark => $announced ) {
			// A mark is never part of the text, whatever the user chose.
			if ( 0 === strncmp( $bytes, $mark, strlen( $mark ) ) ) {
				$encoding ??= $announced;
				$bytes      = substr( $bytes, strlen( $mark ) );
				break;
			}
		}
		$encoding ??= self::detect( $bytes );
		$text       = self::convert( $bytes, $encoding );
		if ( null === $text || false !== strpos( $text, "\0" ) || ! self::is_utf8( $text ) ) {
			return null;
		}
		return array(
			'text'     => $text,
			'encoding' => $encoding,
		);
	}

	/**
	 * Guess the encoding of bytes that carry no mark.
	 *
	 * @param string $bytes Content.
	 * @return string
	 */
	private static function detect( string $bytes ): string {
		// UTF-16 of plain letters is valid UTF-8 too, but for its zero bytes.
		if ( false === strpos( $bytes, "\0" ) ) {
			if ( self::is_utf8( $bytes ) ) {
				return 'utf-8';
			}
			// Some exports are UTF-8 but for a byte here and there. Text in a code page
			// hardly ever holds a well-formed sequence.
			$rest   = self::checked( preg_replace( '/' . self::SEQUENCE . '/', '', $bytes, -1, $sound ) );
			$broken = (int) preg_match_all( '/[\x80-\xFF]/', $rest );
			if ( $sound > 2 * $broken ) {
				return 'utf-8';
			}
			return preg_match_all( self::CENTRAL, $bytes ) > preg_match_all( self::WESTERN, $bytes ) ? 'windows-1250' : 'windows-1252';
		}
		// In UTF-16 the zero of a Latin letter or a separator is every other byte.
		$zeros = array( 0, 0 );
		$head  = substr( $bytes, 0, 4096 );
		for ( $index = 0, $length = strlen( $head ); $index < $length; $index++ ) {
			if ( "\0" === $head[ $index ] ) {
				++$zeros[ $index % 2 ];
			}
		}
		// A file that has them on both sides alike is no text, and stays with its zeros.
		if ( min( $zeros ) * 4 >= max( $zeros ) ) {
			return 'utf-8';
		}
		return $zeros[1] > $zeros[0] ? 'utf-16le' : 'utf-16be';
	}

	/**
	 * Convert to UTF-8.
	 *
	 * @param string $bytes    Content without its mark.
	 * @param string $encoding Its encoding.
	 * @return string|null Null when the encoding is unknown or this host cannot read it.
	 */
	private static function convert( string $bytes, string $encoding ): ?string {
		if ( 'utf-8' === $encoding ) {
			return self::is_utf8( $bytes ) ? $bytes : self::repair( $bytes );
		}
		if ( 'windows-1250' === $encoding || 'windows-1252' === $encoding ) {
			return strtr( $bytes, self::code_page( $encoding ) );
		}
		if ( ( 'utf-16le' !== $encoding && 'utf-16be' !== $encoding ) || 0 !== strlen( $bytes ) % 2 ) {
			return null;
		}
		if ( function_exists( 'mb_convert_encoding' ) ) {
			return (string) mb_convert_encoding( $bytes, 'UTF-8', strtoupper( $encoding ) );
		}
		if ( function_exists( 'iconv' ) ) {
			$text = iconv( strtoupper( $encoding ), 'UTF-8//IGNORE', $bytes );
			return false === $text ? null : $text;
		}
		return null;
	}

	/**
	 * Read each byte that belongs to no UTF-8 character as Windows-1252.
	 *
	 * @param string $bytes Mostly UTF-8.
	 * @return string
	 */
	private static function repair( string $bytes ): string {
		$pairs = self::code_page( 'windows-1252' );
		return self::checked(
			preg_replace_callback(
				'/(?:' . self::SEQUENCE . ')(*SKIP)(*FAIL)|[\x80-\xFF]/',
				static fn( array $found ): string => $pairs[ $found[0] ],
				$bytes
			)
		);
	}

	/**
	 * What the high bytes of a code page stand for.
	 *
	 * @param string $encoding windows-1250 or windows-1252.
	 * @return array<string,string> UTF-8 by byte.
	 */
	private static function code_page( string $encoding ): array {
		$high  = preg_split( '//u', 'windows-1250' === $encoding ? self::CP1250 : self::CP1252, -1, PREG_SPLIT_NO_EMPTY );
		$pairs = array();
		foreach ( $high as $offset => $character ) {
			$pairs[ chr( 0x80 + $offset ) ] = $character;
		}
		for ( $byte = 0x80 + count( $high ); $byte <= 0xFF; $byte++ ) {
			$pairs[ chr( $byte ) ] = chr( 0xC0 | ( $byte >> 6 ) ) . chr( 0x80 | ( $byte & 0x3F ) );
		}
		return $pairs;
	}

	/**
	 * Whether a text is valid UTF-8 throughout.
	 *
	 * @param string $text Any bytes.
	 * @return bool
	 */
	private static function is_utf8( string $text ): bool {
		if ( 1 === preg_match( '//u', $text ) ) {
			return true;
		}
		if ( PREG_BAD_UTF8_ERROR !== preg_last_error() ) {
			self::checked( null );
		}
		return false;
	}

	/**
	 * Stop when PCRE gives up, which says nothing about the text.
	 *
	 * @param string|null $result Result of a replacement.
	 * @return string
	 * @throws RuntimeException When there is none.
	 */
	private static function checked( ?string $result ): string {
		if ( null === $result ) {
			throw new RuntimeException( 'The text could not be searched.' );
		}
		return $result;
	}
}

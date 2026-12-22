<?php
/**
 * Titles taken from, and compared with, untrusted text.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Compare titles and file names, and make a readable title from a file name. */
final class Free_Library_Title_Text {
	/**
	 * Reduce a text to what two spellings of one title have in common.
	 *
	 * @param string $text Any text.
	 * @return string Case-folded letters, marks and digits, one space between runs.
	 */
	public static function comparable( string $text ): string {
		$text = self::utf8( $text );
		if ( class_exists( 'Normalizer' ) ) {
			$text = (string) Normalizer::normalize( $text, Normalizer::FORM_C );
		}
		$text = function_exists( 'mb_convert_case' ) ? mb_convert_case( $text, MB_CASE_FOLD, 'UTF-8' ) : strtolower( $text );
		return trim( (string) preg_replace( '/[^\p{L}\p{M}\p{N}]+/u', ' ', $text ) );
	}

	/**
	 * Cut what catalogues and shops add to a title.
	 *
	 * @param string $title One line.
	 * @return string Empty when the whole is a shop's number for the file.
	 */
	public static function tidy( string $title ): string {
		if ( preg_match( '/^B0(?=[A-Z]*[0-9])[0-9A-Z]{8}(?:[ _-]?EBOK)?$/iD', $title ) ) {
			return '';
		}
		do {
			$before = $title;
			// Who translated or edited, and a one-word tag in square brackets.
			$cut   = (string) preg_replace( '/\s*(?:[\(\[](?:(?:trans|tr|eds?)\.|translated by)\s*(?:\p{L}[^\(\)\[\]]*)?[\)\]]|\[[^\[\]\s]+\])\s*$/iu', '', $title );
			$title = '' === $cut ? $title : $cut;
		} while ( $before !== $title );
		return $title;
	}

	/**
	 * The comparable form of a file name without its extension.
	 *
	 * @param string $file_name Base name.
	 * @return string Empty when nothing comparable is left.
	 */
	public static function stem( string $file_name ): string {
		return self::comparable( self::without_extension( $file_name ) );
	}

	/**
	 * Make a title for display from a file name. No author is guessed from it.
	 *
	 * @param string $file_name Base name.
	 * @return string Never empty for a name that is not.
	 */
	public static function from_file_name( string $file_name ): string {
		$name  = self::utf8( $file_name );
		$title = str_replace( '_', ' ', self::without_extension( $name ) );
		do {
			$before = $title;
			// Marks left by download sites and by copying a file, at the end or in brackets.
			$title = (string) preg_replace(
				array(
					'/\s*[\(\[][^\(\)\[\]]*\b[\w-]+\.(?:org|com|net|info|rs|is|li|se|sk|ru|io|to|cc)\b[^\(\)\[\]]*[\)\]]/iu',
					'/[\s\-]*\bwww\.[\w-]+(?:\.[\w-]+)+\s*$/iu',
					'/\s+-\s+(?:libgen|z-lib)(?:\.[a-z]{2,4})?\s*$/iu',
					'/\s*(?:\([0-9]{1,2}\)|\(copy\)|- copy(?: \([0-9]{1,2}\))?)\s*$/iu',
				),
				'',
				$title
			);
		} while ( $before !== $title );

		// A name without spaces uses its dots as spaces, except in numbers and runs of initials.
		if ( false === strpos( trim( $title ), ' ' ) ) {
			$title = (string) preg_replace( '/(?<!\p{L})(?:\p{L}\.){2,}(*SKIP)(*F)|(?<![0-9])\.|\.(?![0-9])/u', ' ', $title );
		}
		$title = trim( (string) preg_replace( '/\s+/u', ' ', $title ) );
		return '' === $title ? $name : $title;
	}

	/**
	 * Remove the last extension. It holds a letter, so that "3.5" keeps its end.
	 *
	 * @param string $file_name Base name.
	 * @return string
	 */
	private static function without_extension( string $file_name ): string {
		return (string) preg_replace( '/\.(?=[0-9]*[A-Za-z])[A-Za-z0-9]{1,8}$/D', '', $file_name );
	}

	/**
	 * Replace bytes that are not UTF-8, which a file name may hold.
	 *
	 * @param string $text Any bytes.
	 * @return string
	 */
	private static function utf8( string $text ): string {
		if ( 1 === preg_match( '//u', $text ) ) {
			return $text;
		}
		return function_exists( 'mb_scrub' ) ? (string) mb_scrub( $text, 'UTF-8' ) : (string) preg_replace( '/[^\x20-\x7E]/', '?', $text );
	}
}

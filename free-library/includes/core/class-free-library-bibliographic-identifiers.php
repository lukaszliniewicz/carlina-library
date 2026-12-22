<?php
/**
 * DOI and ISBN recognition shared by book lookups and source analysis.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Recognise, check and normalise DOIs and ISBNs. */
final class Free_Library_Bibliographic_Identifiers {
	/** Longest text searched in one call. */
	const MAX_TEXT_BYTES = 2097152;
	/** Longest accepted DOI. */
	const MAX_DOI_BYTES = 256;
	/** Most identifiers of one kind returned. */
	const MAX_FOUND = 20;

	/**
	 * Find the DOIs and ISBNs written in a text, in order of appearance.
	 *
	 * A bare ten-digit number passes the ISBN-10 checksum one time in eleven, so
	 * ISBN-10 counts only when labelled or written in its four hyphenated groups.
	 *
	 * @param string $text Text to search.
	 * @return array{doi:list<string>,isbn:list<string>} Lower-case DOIs and 13-digit ISBNs.
	 */
	public static function find( string $text ): array {
		$text = substr( $text, 0, self::MAX_TEXT_BYTES );
		// Typesetting often prints ISBNs with dashes and spaces other than ASCII.
		$plain = preg_replace( array( '/[\x{2010}-\x{2015}\x{2212}]/u', '/\x{00A0}/u' ), array( '-', ' ' ), $text );
		if ( ! is_string( $plain ) ) {
			// Invalid UTF-8: keep the ASCII bytes, which are all an identifier needs.
			$plain = (string) preg_replace( '/[^\x09\x0A\x0D\x20-\x7E]+/', ' ', $text );
		}

		$dois = array();
		if ( preg_match_all( '~(?<![0-9.])10\.[0-9]{4,9}/[^\s"<>]+~', $plain, $matches ) ) {
			foreach ( $matches[0] as $candidate ) {
				$doi = self::doi( $candidate );
				if ( null !== $doi && ! in_array( $doi, $dois, true ) ) {
					$dois[] = $doi;
					if ( count( $dois ) >= self::MAX_FOUND ) {
						break;
					}
				}
			}
		}

		$isbns = array();
		if ( preg_match_all( '/(?<![0-9A-Za-z])(?<![0-9]-)(?:97[89][ -]?)?(?:[0-9][ -]?){9}[0-9Xx](?![0-9A-Za-z])(?!-[0-9])/', $plain, $matches, PREG_OFFSET_CAPTURE ) ) {
			foreach ( $matches[0] as list( $candidate, $offset ) ) {
				$compact = (string) preg_replace( '/[ -]/', '', $candidate );
				if ( 10 === strlen( $compact ) ) {
					$before = substr( $plain, max( 0, $offset - 40 ), min( 40, $offset ) );
					if ( ! preg_match( '/ISBN(?:[- ]?1[03])?[\s:]*(?:\([^)\n]{0,20}\)[\s:]*)?$/i', $before ) && ! preg_match( '/^[0-9]+-[0-9]+-[0-9]+-[0-9Xx]$/D', $candidate ) ) {
						continue;
					}
				}
				$isbn = self::isbn13( $compact );
				if ( null !== $isbn && ! in_array( $isbn, $isbns, true ) ) {
					$isbns[] = $isbn;
					if ( count( $isbns ) >= self::MAX_FOUND ) {
						break;
					}
				}
			}
		}

		return array(
			'doi'  => $dois,
			'isbn' => $isbns,
		);
	}

	/**
	 * Normalise a DOI, also from its resolver address or "doi:" form.
	 *
	 * @param string $value Candidate DOI.
	 * @return string|null Lower-case DOI without a URL, or null.
	 */
	public static function doi( string $value ): ?string {
		$value = trim( $value );
		$value = (string) preg_replace( '~^(?:doi:\s*|urn:doi:|https?://(?:dx\.)?doi\.org/)~i', '', $value );
		if ( strlen( $value ) > self::MAX_DOI_BYTES * 2 ) {
			return null;
		}
		$pairs = array(
			')' => '(',
			']' => '[',
			'}' => '{',
		);
		while ( '' !== $value ) {
			$last = substr( $value, -1 );
			// A closing bracket belongs to the DOI only when the DOI opened it.
			if ( false !== strpos( '.,;:!?\'', $last ) || ( isset( $pairs[ $last ] ) && substr_count( $value, $last ) > substr_count( $value, $pairs[ $last ] ) ) ) {
				$value = substr( $value, 0, -1 );
				continue;
			}
			break;
		}
		if ( strlen( $value ) > self::MAX_DOI_BYTES || ! preg_match( '~^10\.[0-9]{4,9}/[^\s"<>]+$~Du', $value ) || preg_match( '/[\x00-\x1F\x7F]/', $value ) ) {
			return null;
		}
		return strtolower( $value );
	}

	/**
	 * Normalise a written ISBN-10 or ISBN-13 to thirteen digits.
	 *
	 * @param string $value Candidate ISBN, with optional label, URN prefix and separators.
	 * @return string|null Thirteen digits, or null when the value is not a valid ISBN.
	 */
	public static function isbn13( string $value ): ?string {
		$value = (string) preg_replace( '/^\s*(?:urn:isbn:|isbn(?:-1[03])?\s*:?)/i', '', substr( $value, 0, 64 ) );
		$value = strtoupper( (string) preg_replace( '/[\s-]+/', '', $value ) );
		if ( ! self::valid_isbn( $value ) ) {
			return null;
		}
		return 10 === strlen( $value ) ? self::isbn10_to_13( $value ) : $value;
	}

	/**
	 * Check the length, prefix and checksum of an ISBN without separators.
	 *
	 * @param string $isbn Ten characters or thirteen digits.
	 * @return bool
	 */
	public static function valid_isbn( string $isbn ): bool {
		if ( preg_match( '/^[0-9]{9}[0-9Xx]$/D', $isbn ) ) {
			$sum = 0;
			for ( $index = 0; $index < 9; $index++ ) {
				$sum += ( 10 - $index ) * (int) $isbn[ $index ];
			}
			$sum += 'X' === strtoupper( $isbn[9] ) ? 10 : (int) $isbn[9];
			return 0 === $sum % 11;
		}
		if ( preg_match( '/^97[89][0-9]{10}$/D', $isbn ) ) {
			return self::check_digit_13( $isbn ) === (int) $isbn[12];
		}
		return false;
	}

	/**
	 * Convert a valid ISBN-10 to its ISBN-13.
	 *
	 * @param string $isbn10 Valid ISBN-10.
	 * @return string
	 */
	public static function isbn10_to_13( string $isbn10 ): string {
		$base = '978' . substr( $isbn10, 0, 9 );
		return $base . (string) self::check_digit_13( $base );
	}

	/**
	 * Calculate the ISBN-13 check digit from the first twelve digits.
	 *
	 * @param string $digits At least twelve digits.
	 * @return int
	 */
	private static function check_digit_13( string $digits ): int {
		$sum = 0;
		for ( $index = 0; $index < 12; $index++ ) {
			$sum += (int) $digits[ $index ] * ( 0 === $index % 2 ? 1 : 3 );
		}
		return ( 10 - ( $sum % 10 ) ) % 10;
	}
}

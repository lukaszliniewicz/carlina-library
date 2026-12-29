<?php
/**
 * People's names as untrusted text writes them.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Turn a catalogue's name the right way round, and tell a name from a title. */
final class Free_Library_Person_Name {
	/** Words of a family name that are written without a capital, or that open one. */
	const PARTICLES = ' van von der den de del della di da dos das du la le el al bin ibn ten ter st. y zu ';
	/** What may follow a comma without being a given name. */
	const SUFFIXES = ' jr jr. sr sr. ii iii iv phd ph.d. md m.d. ma m.a. dd d.d. inc inc. ltd ltd. llc co co. sj s.j. osb o.s.b. saint sir dr dr. prof prof. rev rev. editor author translator ';
	/** Articles, conjunctions and prepositions: a title has them and a name does not. */
	const TITLE_WORDS = ' the a an of and or in on to for with from at is das die ein eine und oder im zur zum les des une et au aux los las un una il lo gli nel w i z na o do od po и в на о с к ';

	/** What stands where a name should: a word for nobody, Calibre's in the language of its user, or the name of an account. */
	const NOBODY = '/^[<(\[]?(?:(?:unknown|unbekannt|inconnu|desconocido|desconhecido|sconosciuto|onbekend|nieznany|неизвестен|неизвестно)(?: author|er autor)?|admin(?:istrator)?|user|owner|author|microsoft office user|windows user)[>)\]]?$/iu';

	/**
	 * Whether a text in the place of a name names nobody: neither letter nor digit in it, a letter lost to a
	 * wrong encoding, or a word that a program puts there.
	 *
	 * @param string $name One line.
	 * @return bool
	 */
	public static function is_nobody( string $name ): bool {
		return 1 !== preg_match( '/[\pL\pN]/u', $name ) || 1 === preg_match( '/\x{FFFD}/u', $name ) || 1 === preg_match( self::NOBODY, trim( $name ) );
	}

	/**
	 * Write "Last, First, 1863-1948" and "Last, First, author" as "First Last",
	 * and "Last, First, Jr." as "First Last Jr.".
	 *
	 * A name that is not of that kind, two people in one field included, is returned
	 * with its dates and roles cut and nothing turned round.
	 *
	 * @param string $name One line.
	 * @return string
	 */
	public static function natural( string $name ): string {
		$dates = '(?:(?:b\.|d\.|ca\.|born) ?)?[0-9]{3,4}\??(?: ?[-\x{2013}] ?(?:(?:ca\. ?)?[0-9]{3,4}\??)?)?';
		$roles = '(?:author|translator|editor|illustrator|interviewer|compiler|contributor|narrator)';
		// Dates end the name, and what follows them in small letters says what the person did.
		$bare = (string) preg_replace(
			array(
				'/(?:,\s*' . $dates . '|\s*\(' . $dates . '\))(?:,? [\p{Ll} ]+)*\.?$/u',
				'/(?:, ' . $roles . ')+\.?$/u',
			),
			'',
			$name
		);
		if ( '' !== trim( $bare, ' ,' ) ) {
			$name = rtrim( $bare, ' ,' );
		}
		$parts  = array_map( 'trim', explode( ',', $name ) );
		$suffix = '';
		if ( 3 === count( $parts ) ) {
			// "King, Jr., Martin Luther" and "King, Martin Luther, Jr."
			$suffixes = preg_grep( '/^(?:jr|sr|ii|iii|iv)\.?$/i', array_slice( $parts, 1, null, true ) );
			if ( 1 === count( $suffixes ) ) {
				$suffix = ' ' . reset( $suffixes );
				$parts  = array_values( array_diff_key( $parts, $suffixes ) );
			}
		}
		if ( 2 !== count( $parts ) ) {
			return $name;
		}
		list( $last, $first ) = $parts;
		return self::is_inverted( $last, $first ) ? $first . ' ' . $last . $suffix : $name;
	}

	/**
	 * Whether a text reads as one or more people: "Ann Author", "Author, Ann" or "A. Author & Bo Writer".
	 *
	 * A single word never does: it is as often a title.
	 *
	 * @param string $text One side of a file name.
	 * @return list<string> The names in natural order; empty when the text does not read as names.
	 */
	public static function read( string $text ): array {
		$names = array();
		// "A.Author" is written without the space.
		$text = (string) preg_replace( '/(\p{Lu}\.)(?=\p{Lu}\p{Ll})/u', '$1 ', $text );
		foreach ( preg_split( '/\s*(?:&|;|\s(?:and|und|et)\s)\s*/u', $text ) as $part ) {
			$pieces = array_map( 'trim', explode( ',', $part ) );
			if ( 2 === count( $pieces ) && self::is_inverted( $pieces[0], $pieces[1] ) ) {
				$pieces = array( $pieces[1] . ' ' . $pieces[0] );
			}
			foreach ( $pieces as $piece ) {
				if ( ! self::is_full_name( $piece ) ) {
					return array();
				}
				$names[] = $piece;
			}
		}
		return $names;
	}

	/**
	 * Whether the two sides of a comma are a family name and the given names.
	 *
	 * @param string $last  Before the comma.
	 * @param string $first After the comma.
	 * @return bool
	 */
	private static function is_inverted( string $last, string $first ): bool {
		if ( ! self::are_name_words( $last ) || ! self::are_name_words( $first ) || false !== strpos( self::SUFFIXES, ' ' . mb_strtolower( $first ) . ' ' ) ) {
			return false;
		}
		$family = explode( ' ', $last );
		$given  = explode( ' ', $first );
		if ( count( $family ) > 3 || count( $given ) > 4 ) {
			return false;
		}
		// "Ann Author, Bo Writer" is two people: one side must be short, or look like what it claims to be.
		return 1 === count( $family )
			|| 1 === count( $given )
			|| false !== strpos( self::PARTICLES, ' ' . mb_strtolower( $family[0] ) . ' ' )
			|| 1 === preg_match( '/(?:^| )\p{Lu}\./u', $first );
	}

	/**
	 * Whether every word is capitalised, an initial or a particle.
	 *
	 * @param string $text Words.
	 * @return bool
	 */
	private static function are_name_words( string $text ): bool {
		if ( '' === $text ) {
			return false;
		}
		foreach ( explode( ' ', $text ) as $word ) {
			if ( 1 !== preg_match( '/^(?:\p{Lu}[\p{L}\p{M}\x27\x{2019}-]*\.?|(?:\p{Lu}\.-?)+)$/u', $word ) && false === strpos( self::PARTICLES, " {$word} " ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Whether a text is one person's given and family names: two to four words, none of them a title's.
	 *
	 * @param string $text Words.
	 * @return bool
	 */
	private static function is_full_name( string $text ): bool {
		$words = explode( ' ', $text );
		if ( count( $words ) < 2 || count( $words ) > 4 || ! self::are_name_words( $text ) ) {
			return false;
		}
		foreach ( $words as $word ) {
			if ( false !== strpos( self::TITLE_WORDS, ' ' . mb_strtolower( $word ) . ' ' ) ) {
				return false;
			}
		}
		// Neither end of a name is a particle.
		return 1 === preg_match( '/^\p{Lu}/u', $words[0] ) && 1 === preg_match( '/^\p{Lu}/u', $words[ count( $words ) - 1 ] );
	}
}

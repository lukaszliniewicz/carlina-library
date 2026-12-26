<?php
/**
 * Volume and issue numbers as cataloguers write them.
 *
 * The rules are those of src/utils/periodicalLabels.ts, which orders issues in
 * the browser. Both are tested against tests/fixtures/issue-numbers.json.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Tell whether two issues of a periodical carry the same number. */
final class Free_Library_Issue_Number {
	/** Longer input is not a number. */
	const MAX_INPUT_LENGTH = 4096;

	/**
	 * A key that is equal for two ways of writing the same volume, number and year.
	 *
	 * @param string $volume Volume as entered.
	 * @param string $number Issue number as entered.
	 * @param string $date   Date as entered.
	 * @return string Empty when there is neither a volume nor a number.
	 */
	public static function key( string $volume, string $number, string $date ): string {
		$volume_read = self::designation( $volume );
		$number_read = self::designation( $number );
		$volume_text = $volume_read['sequence'] ?? $volume_read['label'];
		$number_text = $number_read['sequence'] ?? $number_read['label'];
		if ( '' === $volume_text && '' === $number_text ) {
			return '';
		}

		// Only a missing date lets the year in "3/2019" or "Vol. 5 (2019)" stand in for it.
		$year = '' === self::normalise( $date ) ? $number_read['year'] ?? $volume_read['year'] : self::year( $date );
		$year = (string) $year;
		// Years that disagree are not the same issue as either year alone.
		foreach ( array( $number_read['year'], $volume_read['year'] ) as $stated ) {
			if ( '' !== $year && null !== $stated && (int) $year !== $stated ) {
				$year .= '/' . $stated;
			}
		}

		// "03" and "3" are one number.
		return (string) preg_replace( '/(?<![0-9])0+(?=[0-9])/', '', $volume_text . "\n" . $number_text ) . "\n" . $year;
	}

	/**
	 * Take apart one volume or issue field, as parseIssueDesignation does.
	 *
	 * @param string $value The field as entered.
	 * @return array{year:int|null,sequence:string|null,label:string} The sequence is null when the text is not a number.
	 */
	public static function designation( string $value ): array {
		$label  = self::normalise( $value );
		$result = array(
			'year'     => null,
			'sequence' => null,
			'label'    => $label,
		);
		if ( '' === $label ) {
			return $result;
		}

		$working = self::strip_brackets( self::strip_prefixes( self::strip_brackets( $label ) ) );
		$year    = null;
		if ( 1 === preg_match( '/^(.*?)\s*\(\s*([0-9]{4})\s*\)$/u', $working, $trailing ) && self::is_year( (int) $trailing[2] ) ) {
			$working = trim( $trailing[1] );
			$year    = (int) $trailing[2];
		}

		$combined = self::combined_year( $working );
		if ( null !== $combined ) {
			if ( null !== $year && $year !== $combined[1] ) {
				return $result;
			}
			list( $working, $year ) = $combined;
		}

		$result['sequence'] = self::sequence( $working );
		$result['year']     = null === $result['sequence'] && null === $year ? self::year( $label ) : $year;
		return $result;
	}

	/**
	 * The publication year a date states, as parsePublicationYear does.
	 *
	 * @param string $value Date as entered.
	 * @return int|null Null when it states none, or more than one that are not a range.
	 */
	public static function year( string $value ): ?int {
		$text = self::normalise( $value );
		if ( '' === $text ) {
			return null;
		}

		// A range of years: its opening year.
		if ( 1 === preg_match( '#^([0-9]{4})\s*[/-]\s*([0-9]{2}|[0-9]{4})$#u', $text, $range ) ) {
			$opening = (int) $range[1];
			$closing = 2 === strlen( $range[2] ) ? $opening : (int) $range[2];
			return self::is_year( $opening ) && self::is_year( $closing ) && $closing >= $opening ? $opening : null;
		}

		if ( 1 === preg_match( '#^([0-9]{4})[-/.]([0-9]{1,2})[-/.]([0-9]{1,2})$#', $text, $iso ) ) {
			return self::is_date( (int) $iso[1], (int) $iso[2], (int) $iso[3] ) ? (int) $iso[1] : null;
		}
		if ( 1 === preg_match( '#^([0-9]{1,2})[-/.]([0-9]{1,2})[-/.]([0-9]{4})$#', $text, $other ) ) {
			// Day first and month first agree on the year.
			$year = (int) $other[3];
			return self::is_date( $year, (int) $other[2], (int) $other[1] ) || self::is_date( $year, (int) $other[1], (int) $other[2] ) ? $year : null;
		}

		preg_match_all( '/(?<![\p{L}\p{N}])[0-9]{4}(?![\p{L}\p{N}])/u', $text, $found, PREG_OFFSET_CAPTURE );
		$years = array();
		foreach ( $found[0] as $candidate ) {
			if ( ! self::is_year( (int) $candidate[0] ) ) {
				return null;
			}
			$years[] = (int) $candidate[0];
		}
		if ( ! $years ) {
			return null;
		}
		if ( 2 === count( $years ) ) {
			$start   = $found[0][0][1] + 4;
			$between = trim( substr( $text, $start, $found[0][1][1] - $start ) );
			if ( '/' === $between || '-' === $between ) {
				return $years[1] >= $years[0] ? $years[0] : null;
			}
		}
		return 1 === count( array_unique( $years ) ) ? $years[0] : null;
	}

	/**
	 * One spelling of dashes, digits, case and spaces.
	 *
	 * @param string $value Any text.
	 * @return string Empty for text that is too long or not UTF-8.
	 */
	private static function normalise( string $value ): string {
		if ( mb_strlen( $value, 'UTF-8' ) > self::MAX_INPUT_LENGTH || 1 !== preg_match( '//u', $value ) ) {
			return '';
		}
		if ( class_exists( 'Normalizer' ) ) {
			$value = (string) Normalizer::normalize( $value, Normalizer::FORM_KC );
		}
		$value  = (string) preg_replace( '/[\x{2010}-\x{2015}\x{2053}\x{2212}\x{2E3A}\x{2E3B}\x{FE31}\x{FE32}\x{FE58}\x{FE63}\x{FF0D}]/u', '-', $value );
		$digits = array();
		foreach ( array( 0x0660, 0x06F0 ) as $zero ) {
			for ( $digit = 0; $digit <= 9; $digit++ ) {
				$digits[ (string) mb_chr( $zero + $digit, 'UTF-8' ) ] = (string) $digit;
			}
		}
		$value = mb_strtolower( strtr( $value, $digits ), 'UTF-8' );
		return trim( (string) preg_replace( '/[\s\x{FEFF}]+/u', ' ', $value ), ' ' );
	}

	/**
	 * Take off brackets that surround the whole text.
	 *
	 * @param string $text Normalised text.
	 * @return string
	 */
	private static function strip_brackets( string $text ): string {
		$text = trim( $text );
		while ( 1 === preg_match( '/^(?:\[(.*)\]|\((.*)\))$/u', $text, $match ) ) {
			$text = trim( $match[2] ?? $match[1] );
		}
		return $text;
	}

	/**
	 * Take off "No.", "Vol." and their like.
	 *
	 * @param string $text Normalised text.
	 * @return string
	 */
	private static function strip_prefixes( string $text ): string {
		$prefix = '#^(?:\#|nos?\.?|number\.?|issues?\.?|nr\.?|numer(?:os|ów)?\.?|n°\.?|vol(?:ume)?\.?|band\.?|bd\.?|heft\.?)\s*(?=$|[0-9ivxlcdm()\[\]{}./&+\-])#u';
		for ( $count = 0; $count < 4 && 1 === preg_match( $prefix, $text, $match ); $count++ ) {
			$text = trim( substr( $text, strlen( $match[0] ) ) );
		}
		return $text;
	}

	/**
	 * Part a year from a number written with it: "3/2019" or "2019-3".
	 *
	 * @param string $text Text without prefixes.
	 * @return array{0:string,1:int}|null The number and the year.
	 */
	private static function combined_year( string $text ): ?array {
		$leading  = preg_match( '#^([0-9]{4})\s*[/-]\s*(.+)$#u', $text, $first );
		$trailing = preg_match( '#^(.+?)\s*[/-]\s*([0-9]{4})$#u', $text, $last );
		if ( ( 1 === $leading ) === ( 1 === $trailing ) ) {
			return null;
		}
		$year  = (int) ( 1 === $leading ? $first[1] : $last[2] );
		$issue = trim( 1 === $leading ? $first[2] : $last[1] );
		$other = 1 === preg_match( '/^[0-9]{4}$/', $issue ) && self::is_year( (int) $issue );
		return ! $other && self::is_year( $year ) && null !== self::sequence( $issue ) ? array( $issue, $year ) : null;
	}

	/**
	 * The numbers of a single or combined issue, with one separator.
	 *
	 * @param string $text Text without prefixes and year.
	 * @return string|null Null when a part is not a number.
	 */
	private static function sequence( string $text ): ?string {
		$sequence = array();
		foreach ( (array) preg_split( '#[./&+\-]#', $text ) as $part ) {
			$part = trim( (string) $part );
			if ( 1 === preg_match( '/^[0-9]+[a-z]*$/D', $part ) ) {
				$sequence[] = $part;
				continue;
			}
			$roman = self::roman( $part );
			if ( null === $roman ) {
				return null;
			}
			$sequence[] = (string) $roman;
		}
		return implode( '/', $sequence );
	}

	/**
	 * Read a Roman numeral that is written the regular way.
	 *
	 * @param string $text One part.
	 * @return int|null
	 */
	private static function roman( string $text ): ?int {
		if ( 1 !== preg_match( '/^(?=[ivxlcdm])(m{0,3})(cm|cd|d?c{0,3})(xc|xl|l?x{0,3})(ix|iv|v?i{0,3})$/D', $text, $match ) ) {
			return null;
		}
		$values = array(
			''     => 0,
			'i'    => 1,
			'ii'   => 2,
			'iii'  => 3,
			'iv'   => 4,
			'v'    => 5,
			'vi'   => 6,
			'vii'  => 7,
			'viii' => 8,
			'ix'   => 9,
		);
		$tens   = strtr( $match[3], 'xlc', 'ivx' );
		$huns   = strtr( $match[2], 'cdm', 'ivx' );
		return 1000 * strlen( $match[1] ) + 100 * $values[ $huns ] + 10 * $values[ $tens ] + $values[ $match[4] ];
	}

	/**
	 * Whether a number can be a year of publication.
	 *
	 * @param int $year Number.
	 * @return bool
	 */
	private static function is_year( int $year ): bool {
		return $year >= 1000 && $year <= 2999;
	}

	/**
	 * Whether the day exists.
	 *
	 * @param int $year  Year.
	 * @param int $month Month.
	 * @param int $day   Day.
	 * @return bool
	 */
	private static function is_date( int $year, int $month, int $day ): bool {
		return self::is_year( $year ) && checkdate( $month, $day, $year );
	}
}

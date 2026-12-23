<?php
/**
 * One work of a catalogue file, cleaned.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Source_File_Metadata', false ) ) {
	require_once __DIR__ . '/class-free-library-source-file-metadata.php';
}

/** Turn what any reader found into the fields of a proposal. */
final class Free_Library_Catalogue_Record {
	/** Most people of one kind, and most tags. */
	const MAX_LIST = 50;
	/** Text fields and the most characters each keeps. */
	const TEXTS = array(
		'publisher' => 500,
		'series'    => 500,
		'container' => 500,
		'place'     => 200,
		'edition'   => 200,
		'volume'    => 50,
		'issue'     => 50,
		'pages'     => 50,
	);
	/** Languages by their English, own and German names. */
	const LANGUAGES = array(
		'ar' => 'arabic|العربية|arabisch',
		'bg' => 'bulgarian|български|bulgarisch',
		'bn' => 'bengali|বাংলা|bengalisch',
		'ca' => 'catalan|català|katalanisch',
		'cs' => 'czech|čeština|česky|tschechisch',
		'da' => 'danish|dansk|dänisch',
		'de' => 'german|deutsch',
		'el' => 'greek|ελληνικά|griechisch',
		'en' => 'english|englisch',
		'eo' => 'esperanto',
		'es' => 'spanish|español|castellano|spanisch',
		'et' => 'estonian|eesti|estnisch',
		'fa' => 'persian|farsi|فارسی|persisch',
		'fi' => 'finnish|suomi|finnisch',
		'fr' => 'french|français|französisch',
		'he' => 'hebrew|עברית|hebräisch',
		'hi' => 'hindi|हिन्दी',
		'hr' => 'croatian|hrvatski|kroatisch',
		'hu' => 'hungarian|magyar|ungarisch',
		'id' => 'indonesian|bahasa indonesia|indonesisch',
		'it' => 'italian|italiano|italienisch',
		'ja' => 'japanese|日本語|japanisch',
		'ko' => 'korean|한국어|koreanisch',
		'la' => 'latin|latina|latein',
		'lt' => 'lithuanian|lietuvių|litauisch',
		'lv' => 'latvian|latviešu|lettisch',
		'nl' => 'dutch|nederlands|niederländisch',
		'no' => 'norwegian|norsk|norwegisch',
		'pl' => 'polish|polski|polnisch',
		'pt' => 'portuguese|português|portugiesisch',
		'ro' => 'romanian|română|rumänisch',
		'ru' => 'russian|русский|russisch',
		'sa' => 'sanskrit|संस्कृतम्',
		'sk' => 'slovak|slovenčina|slowakisch',
		'sl' => 'slovenian|slovenščina|slowenisch',
		'sr' => 'serbian|српски|srpski|serbisch',
		'sv' => 'swedish|svenska|schwedisch',
		'sw' => 'swahili|kiswahili|suaheli',
		'ta' => 'tamil|தமிழ்',
		'th' => 'thai|ไทย',
		'tr' => 'turkish|türkçe|türkisch',
		'uk' => 'ukrainian|українська|ukrainisch',
		'ur' => 'urdu|اردو',
		'vi' => 'vietnamese|tiếng việt|vietnamesisch',
		'zh' => 'chinese|中文|chinesisch',
	);

	/**
	 * Clean a raw record.
	 *
	 * @param array<string,mixed> $raw Record of a reader.
	 * @return array{fields:array<string,mixed>,item_type:string,needs_check:bool}|null Null when it has no title.
	 */
	public static function fields( array $raw ): ?array {
		$title = Free_Library_Title_Text::tidy( self::text( $raw['title'] ?? '', 500 ) );
		if ( '' === $title ) {
			return null;
		}
		$subtitle = self::text( $raw['subtitle'] ?? '', 500 );
		if ( '' !== $subtitle && false === strpos( ' ' . Free_Library_Title_Text::comparable( $title ) . ' ', ' ' . Free_Library_Title_Text::comparable( $subtitle ) . ' ' ) ) {
			$title = self::text( "{$title}: {$subtitle}", 500 );
		}
		$fields = array( 'title' => $title );

		$authors      = self::names( $raw['authors'] ?? array() );
		$contributors = array();
		foreach ( array( 'editor', 'translator', 'contributor' ) as $role ) {
			foreach ( self::names( $raw[ "{$role}s" ] ?? array() ) as $name ) {
				if ( count( $contributors ) < self::MAX_LIST ) {
					$contributors[] = array(
						'name' => $name,
						'role' => $role,
					);
				}
			}
		}
		$fields['authors']      = array_map( static fn( string $name ): array => array( 'name' => $name ), $authors );
		$fields['contributors'] = $contributors;

		foreach ( self::TEXTS as $key => $length ) {
			$fields[ $key ] = self::text( $raw[ $key ] ?? '', $length );
		}
		$index = self::text( $raw['series_index'] ?? '', 20 );
		if ( '' !== $fields['series'] && preg_match( '/^[0-9]{1,6}(?:\.[0-9]{1,4})?$/D', $index ) ) {
			$fields['series_index'] = false === strpos( $index, '.' ) ? $index : rtrim( rtrim( $index, '0' ), '.' );
		}
		$fields['language']    = self::language( self::text( $raw['language'] ?? '', 200 ) );
		$fields['published']   = self::date( self::text( $raw['published'] ?? '', 100 ) );
		$fields['description'] = Free_Library_Source_File_Metadata::plain( $raw['description'] ?? '' );

		$isbns = array();
		$doi   = (string) Free_Library_Bibliographic_Identifiers::doi( self::text( $raw['doi'] ?? '', 600 ) );
		foreach ( (array) ( $raw['isbn'] ?? array() ) as $value ) {
			$value = self::text( $value, 600 );
			$isbn  = Free_Library_Bibliographic_Identifiers::isbn13( $value );
			if ( null !== $isbn ) {
				$isbns[] = $isbn;
			} elseif ( '' === $doi && 0 === stripos( $value, 'doi:' ) ) {
				// A column of identifiers holds other kinds too.
				$doi = (string) Free_Library_Bibliographic_Identifiers::doi( $value );
			}
		}
		$fields['isbn'] = array_slice( array_values( array_unique( $isbns ) ), 0, 10 );
		$fields['doi']  = $doi;

		$tags = array();
		foreach ( (array) ( $raw['tags'] ?? array() ) as $tag ) {
			$tags[] = self::text( $tag, 100 );
		}
		$fields['tags'] = array_slice( array_values( array_unique( array_filter( $tags, static fn( string $tag ): bool => '' !== $tag ) ) ), 0, self::MAX_LIST );

		$type = $raw['type'] ?? 'book';
		return array(
			'fields'      => array_filter( $fields, static fn( $value ): bool => '' !== $value && array() !== $value ),
			'item_type'   => 'article' === $type || 'chapter' === $type ? 'article' : 'book',
			'needs_check' => ( array() === $authors && array() === $contributors ) || 'other' === $type,
		);
	}

	/**
	 * One bounded line.
	 *
	 * @param mixed $value  Untrusted value.
	 * @param int   $length Most characters kept.
	 * @return string
	 */
	private static function text( $value, int $length ): string {
		return Free_Library_Source_File_Metadata::clean( $value, $length );
	}

	/**
	 * Clean a list of people and put each name the right way round.
	 *
	 * @param mixed $names Names as written; "{Name}" is corporate and stays as it is.
	 * @return list<string>
	 */
	private static function names( $names ): array {
		$clean = array();
		foreach ( (array) $names as $name ) {
			$name = self::text( $name, 200 );
			if ( preg_match( '/^\{(.*)\}$/', $name, $corporate ) ) {
				$name = trim( $corporate[1] );
			} else {
				$name = Free_Library_Person_Name::natural( $name );
			}
			if ( '' !== $name && ! preg_match( Free_Library_Source_File_Metadata::NO_AUTHOR, $name ) ) {
				$clean[] = $name;
			}
		}
		return array_slice( array_values( array_unique( $clean ) ), 0, self::MAX_LIST );
	}

	/**
	 * The code of the first language that a cell names.
	 *
	 * @param string $value Codes or names.
	 * @return string Empty when none is recognised.
	 */
	private static function language( string $value ): string {
		foreach ( preg_split( '~\s*[,;/|]\s*~', $value, -1, PREG_SPLIT_NO_EMPTY ) as $language ) {
			$name = function_exists( 'mb_strtolower' ) ? mb_strtolower( $language, 'UTF-8' ) : strtolower( $language );
			foreach ( self::LANGUAGES as $code => $names ) {
				if ( false !== strpos( "|{$names}|", "|{$name}|" ) ) {
					return $code;
				}
			}
			// Anything else of two to eight letters would pass for a code.
			if ( preg_match( '/^[a-z]{2,3}(?:[-_][a-z0-9]{2,8})*$/i', $language ) ) {
				$code = Free_Library_Source_File_Metadata::language( $language );
				if ( '' !== $code ) {
					return $code;
				}
			}
		}
		return '';
	}

	/**
	 * Reduce a written date to YYYY, YYYY-MM or YYYY-MM-DD.
	 *
	 * @param string $value Date as written.
	 * @return string Empty when it names no year.
	 */
	private static function date( string $value ): string {
		$year = '(1[0-9]{3}|20[0-9]{2})';
		// Year first.
		if ( preg_match( "~^{$year}(?:([-/.])(0?[1-9]|1[0-2])(?:\\2(0?[1-9]|[12][0-9]|3[01]))?)?(?![0-9])~", $value, $parts ) ) {
			return self::day( (int) $parts[1], (int) ( $parts[3] ?? 0 ), (int) ( $parts[4] ?? 0 ) );
		}
		// Day first, or with slashes and a day above twelve, month first.
		if ( preg_match( "~^([0-9]{1,2})([./-])([0-9]{1,2})\\2{$year}(?![0-9])~", $value, $parts ) ) {
			list( , $first, $separator, $second, $written ) = $parts;
			$first  = (int) $first;
			$second = (int) $second;
			if ( '/' !== $separator || $first > 12 ) {
				return self::day( (int) $written, $second, $first );
			}
			// "3/4/2001" is two different days on two sides of an ocean.
			return $second > 12 ? self::day( (int) $written, $first, $second ) : $written;
		}
		// "c. 1890", "1890?", "March 2019".
		return preg_match( "~(?<![0-9]){$year}(?![0-9])~", $value, $parts ) ? $parts[1] : '';
	}

	/**
	 * Write as much of a date as holds together.
	 *
	 * @param int $year  Year.
	 * @param int $month Month, or 0.
	 * @param int $day   Day, or 0.
	 * @return string
	 */
	private static function day( int $year, int $month, int $day ): string {
		if ( $month < 1 || $month > 12 ) {
			return (string) $year;
		}
		$date = sprintf( '%d-%02d', $year, $month );
		return $day && checkdate( $month, $day, $year ) ? sprintf( '%s-%02d', $date, $day ) : $date;
	}
}

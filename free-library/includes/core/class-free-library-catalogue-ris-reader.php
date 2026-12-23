<?php
/**
 * Records of a RIS file.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Read the raw records of a RIS file as reference managers write it.
 *
 * Text in, records out. Values stay as the file has them. Notes, addresses and
 * attachments are never read.
 */
final class Free_Library_Catalogue_RIS_Reader {
	/** RIS types that have a counterpart; every other one is "other". */
	const TYPES = array(
		'JOUR'   => 'article',
		'JFULL'  => 'article',
		'EJOUR'  => 'article',
		'MGZN'   => 'article',
		'NEWS'   => 'article',
		'ABST'   => 'article',
		'BOOK'   => 'book',
		'EBOOK'  => 'book',
		'EDBOOK' => 'book',
		'CLSWK'  => 'book',
		'CHAP'   => 'chapter',
		'ECHAP'  => 'chapter',
		'ENCYC'  => 'chapter',
		'DICT'   => 'chapter',
		'CONF'   => 'chapter',
		'CPAPER' => 'chapter',
		'THES'   => 'thesis',
		'RPRT'   => 'report',
		'GOVDOC' => 'report',
		'STAND'  => 'report',
	);

	/**
	 * Tags that count with one space before the hyphen. With one space, any other
	 * pair of capitals is more likely the start of a wrapped line ("US - led").
	 */
	const TAGS = ' TY ER TI T1 CT T2 T3 JO JF JA J2 BT AU A1 A2 A3 A4 ED TA PY Y1 Y2 DA PB CY PP ET VL IS SP EP SN DO LA AB N1 N2 KW RN UR L1 L2 L3 L4 ID DB DP M1 M2 M3 C1 C2 C3 C4 C5 C6 C7 C8 CA CN ST AN AD NV OP SE RP U1 U2 U3 U4 U5 ';

	/** Tags kept of one record. A file of nothing but keywords must not fill the memory. */
	const MAX_VALUES = 10000;

	/**
	 * Whether a text is a RIS file: its first tag opens a record.
	 *
	 * @param string $text The file, or its beginning.
	 * @return bool
	 */
	public static function looks_like( string $text ): bool {
		foreach ( self::lines( self::clean( substr( $text, 0, 65536 ) ) ) as $line ) {
			$tag = self::tag( $line );
			if ( null !== $tag ) {
				// A row of a table may begin like this too.
				return 'TY' === $tag[0] && strlen( $tag[1] ) === strcspn( $tag[1], ",;|\t\"" );
			}
		}
		return false;
	}

	/**
	 * Read the records one at a time.
	 *
	 * @param string $text The whole file, UTF-8.
	 * @return Generator<int,array<string,mixed>> Raw records.
	 */
	public static function read( string $text ): Generator {
		$number = 0;
		$values = null;
		$last   = -1;
		$blank  = false;

		foreach ( self::lines( self::clean( $text ) ) as $line ) {
			$tag = self::tag( $line );
			if ( null === $tag ) {
				// A value that goes on. Outside a record there is nothing to add to.
				$line = trim( $line );
				if ( null === $values || $last < 0 ) {
					continue;
				}
				if ( '' === $line ) {
					$blank = true;
					continue;
				}
				$name = $values[ $last ][0];
				$glue = ' ';
				if ( 'KW' === $name ) {
					$glue = "\n";
				} elseif ( '' === $values[ $last ][1] ) {
					$glue = '';
				} elseif ( $blank && ( 'AB' === $name || 'N2' === $name ) ) {
					$glue = "\n\n";
				}
				$values[ $last ][1] .= $glue . $line;
				$blank               = false;
				continue;
			}
			$blank = false;
			if ( 'TY' === $tag[0] || 'ER' === $tag[0] ) {
				if ( null !== $values ) {
					yield self::record( $values, ++$number );
				}
				$values = 'TY' === $tag[0] ? array( $tag ) : null;
				$last   = null === $values ? -1 : 0;
			} elseif ( null !== $values ) {
				$last = -1;
				if ( count( $values ) < self::MAX_VALUES ) {
					$last     = count( $values );
					$values[] = $tag;
				}
			}
		}
		if ( null !== $values ) {
			yield self::record( $values, ++$number );
		}
	}

	/**
	 * Make line ends alike.
	 *
	 * @param string $text Valid UTF-8 without a byte order mark.
	 * @return string
	 */
	private static function clean( string $text ): string {
		return str_replace( array( "\r\n", "\r" ), "\n", $text );
	}

	/**
	 * The lines of a text, without a second copy of it as an array.
	 *
	 * @param string $text Text with "\n" line ends.
	 * @return Generator<int,string>
	 */
	private static function lines( string $text ): Generator {
		$length = strlen( $text );
		for ( $start = 0; $start < $length; $start = $end + 1 ) {
			$end = strpos( $text, "\n", $start );
			$end = false === $end ? $length : $end;
			yield substr( $text, $start, $end - $start );
		}
	}

	/**
	 * A line as a tag and its value.
	 *
	 * @param string $line One line.
	 * @return array{0:string,1:string}|null Null when the line does not open a value.
	 */
	private static function tag( string $line ): ?array {
		if ( 1 !== preg_match( '/^([A-Z][A-Z0-9])( {1,2})-(?: |$)/D', $line, $match ) ) {
			return null;
		}
		if ( ' ' === $match[2] && false === strpos( self::TAGS, " {$match[1]} " ) ) {
			return null;
		}
		return array( $match[1], trim( substr( $line, strlen( $match[0] ) ) ) );
	}

	/**
	 * Turn the tags of one record into a raw record.
	 *
	 * @param list<array{0:string,1:string}> $values Tags and values in file order, TY first.
	 * @param int                            $number Place in the file.
	 * @return array<string,mixed>
	 */
	private static function record( array $values, int $number ): array {
		$tags = array();
		foreach ( $values as $value ) {
			if ( '' !== $value[1] ) {
				$tags[ $value[0] ][] = $value[1];
			}
		}
		$code = strtoupper( $tags['TY'][0] ?? '' );
		$type = self::TYPES[ $code ] ?? 'other';

		$record          = array( 'type' => $type );
		$record['title'] = self::first( $tags, array( 'TI', 'T1', 'CT' ) );

		if ( 'book' === $type ) {
			// In a book BT is its title, and the second title is the series.
			if ( '' === $record['title'] ) {
				$record['title'] = self::first( $tags, array( 'BT' ) );
			}
			$record['series'] = self::first( $tags, array( 'T3', 'T2' ) );
		} elseif ( 'report' === $type ) {
			$record['series'] = self::first( $tags, array( 'T3', 'T2' ) );
		} else {
			$names = 'article' === $type ? array( 'T2', 'JF', 'JO', 'BT', 'J2' ) : array( 'T2', 'BT', 'JF', 'JO', 'J2' );
			// T2 names the conference, and C3 its proceedings.
			if ( 'CONF' === $code || 'CPAPER' === $code ) {
				array_unshift( $names, 'C3' );
			}
			$record['container'] = self::first( $tags, $names );
			$record['series']    = self::first( $tags, array( 'T3' ) );
		}

		// Who A1 to A4 are depends on the type of the record.
		$of_book = 'book' === $type || 'report' === $type;
		$roles   = array(
			'A1' => 'authors',
			'AU' => 'authors',
			'ED' => 'editors',
			'A2' => $of_book ? 'contributors' : 'editors',
			'A3' => $of_book ? 'editors' : 'contributors',
			'A4' => 'CONF' === $code || 'CPAPER' === $code ? 'contributors' : 'translators',
			'TA' => 'translators',
		);
		if ( 'EDBOOK' === $code ) {
			$roles['A1'] = 'editors';
			$roles['AU'] = 'editors';
		}
		$dates = array();
		foreach ( $values as $value ) {
			list( $tag, $text ) = $value;
			if ( '' === $text ) {
				continue;
			}
			if ( isset( $roles[ $tag ] ) ) {
				$record[ $roles[ $tag ] ][] = $text;
			} elseif ( 'PY' === $tag || 'Y1' === $tag || 'DA' === $tag ) {
				$dates[] = $text;
			} elseif ( 'SN' === $tag ) {
				// An ISSN shares the tag and is not wanted.
				preg_match_all( '/(?<![0-9A-Za-z])(?:97[89][- ]?)?(?:[0-9][- ]?){9}[0-9Xx](?![0-9A-Za-z])/', $text, $found );
				foreach ( $found[0] as $isbn ) {
					$record['isbn'][] = $isbn;
				}
			} elseif ( 'KW' === $tag ) {
				foreach ( preg_split( '/[;\n]/', $text ) as $keyword ) {
					$keyword = trim( $keyword );
					if ( '' !== $keyword ) {
						$record['tags'][] = $keyword;
					}
				}
			}
		}
		$record['published'] = self::date( $dates );

		foreach (
			array(
				'publisher'   => array( 'PB' ),
				'place'       => array( 'CY', 'PP' ),
				'edition'     => array( 'ET' ),
				'volume'      => array( 'VL' ),
				'issue'       => array( 'IS' ),
				'doi'         => array( 'DO' ),
				'language'    => array( 'LA' ),
				'description' => array( 'AB', 'N2' ),
			) as $key => $names
		) {
			$record[ $key ] = self::first( $tags, $names );
		}

		$start = self::first( $tags, array( 'SP' ) );
		$end   = self::first( $tags, array( 'EP' ) );
		if ( '' !== $start && '' !== $end && $start !== $end && false === strpos( $start, '-' ) ) {
			$record['pages'] = $start . '-' . $end;
		} elseif ( 'book' !== $type && 'thesis' !== $type ) {
			// A lone SP in a book or a thesis is how many pages it has.
			$record['pages'] = '' !== $start ? $start : $end;
		}

		foreach ( array( 'authors', 'editors', 'translators', 'contributors', 'isbn', 'tags' ) as $key ) {
			if ( isset( $record[ $key ] ) ) {
				$record[ $key ] = array_values( array_unique( $record[ $key ] ) );
			}
		}
		$record           = array_filter(
			$record,
			static function ( $value ): bool {
				return '' !== $value;
			}
		);
		$record['number'] = $number;
		return $record;
	}

	/**
	 * The first value of the first of these tags that the record has.
	 *
	 * @param array<string,list<string>> $tags  Values by tag.
	 * @param list<string>               $names Tags, best first.
	 * @return string Empty when it has none.
	 */
	private static function first( array $tags, array $names ): string {
		foreach ( $names as $name ) {
			if ( isset( $tags[ $name ] ) ) {
				return $tags[ $name ][0];
			}
		}
		return '';
	}

	/**
	 * Of several dates, the most exact one that starts with a year.
	 *
	 * @param list<string> $dates PY, Y1 and DA as written.
	 * @return string The first of them when none starts with a year.
	 */
	private static function date( array $dates ): string {
		$best  = $dates[0] ?? '';
		$score = 0;
		foreach ( $dates as $date ) {
			if ( 1 === preg_match( '/^[0-9]{4}(?![0-9])(?:[\/.-]([0-9]{1,2})(?:[\/.-]([0-9]{1,2}))?)?/', $date, $match ) && count( $match ) > $score ) {
				$best  = $date;
				$score = count( $match );
			}
		}
		// "2019///" is the year with its empty parts.
		return rtrim( $best, '/' );
	}
}

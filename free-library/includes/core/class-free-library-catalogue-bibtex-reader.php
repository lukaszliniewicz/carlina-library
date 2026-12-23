<?php
/**
 * Records of a BibTeX or BibLaTeX file.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Read the raw records of a BibTeX or BibLaTeX file.
 *
 * Text in, records out, with LaTeX escapes turned into text. Notes, addresses and
 * attachments are never read. No value is read with a pattern that could run away,
 * and a broken entry never reaches past the next one that starts a line.
 */
final class Free_Library_Catalogue_BibTeX_Reader {
	/** Entry types that have a counterpart; every other one is "other". */
	const TYPES = array(
		'article'        => 'article',
		'book'           => 'book',
		'booklet'        => 'book',
		'proceedings'    => 'book',
		'collection'     => 'book',
		'mvbook'         => 'book',
		'manual'         => 'book',
		'inbook'         => 'chapter',
		'incollection'   => 'chapter',
		'inproceedings'  => 'chapter',
		'conference'     => 'chapter',
		'inreference'    => 'chapter',
		'suppbook'       => 'chapter',
		'suppcollection' => 'chapter',
		'phdthesis'      => 'thesis',
		'mastersthesis'  => 'thesis',
		'thesis'         => 'thesis',
		'techreport'     => 'report',
		'report'         => 'report',
	);

	/** The month macros every style defines. */
	const MONTHS = array(
		'jan' => 'January',
		'feb' => 'February',
		'mar' => 'March',
		'apr' => 'April',
		'may' => 'May',
		'jun' => 'June',
		'jul' => 'July',
		'aug' => 'August',
		'sep' => 'September',
		'oct' => 'October',
		'nov' => 'November',
		'dec' => 'December',
	);

	/** Accent commands as combining marks. */
	const ACCENTS = array(
		'`' => "\u{0300}",
		"'" => "\u{0301}",
		'^' => "\u{0302}",
		'~' => "\u{0303}",
		'=' => "\u{0304}",
		'u' => "\u{0306}",
		'.' => "\u{0307}",
		'"' => "\u{0308}",
		'r' => "\u{030A}",
		'H' => "\u{030B}",
		'v' => "\u{030C}",
		'd' => "\u{0323}",
		'c' => "\u{0327}",
		'k' => "\u{0328}",
		'b' => "\u{0331}",
	);

	/** Commands that stand for a character. */
	const CHARACTERS = array(
		'ss'                => 'ß',
		'o'                 => 'ø',
		'O'                 => 'Ø',
		'l'                 => 'ł',
		'L'                 => 'Ł',
		'ae'                => 'æ',
		'AE'                => 'Æ',
		'oe'                => 'œ',
		'OE'                => 'Œ',
		'aa'                => 'å',
		'AA'                => 'Å',
		'i'                 => 'ı',
		'j'                 => 'ȷ',
		'dh'                => 'ð',
		'DH'                => 'Ð',
		'th'                => 'þ',
		'TH'                => 'Þ',
		'dj'                => 'đ',
		'DJ'                => 'Đ',
		'ng'                => 'ŋ',
		'NG'                => 'Ŋ',
		'textendash'        => '–',
		'textemdash'        => '—',
		'textquoteleft'     => '‘',
		'textquoteright'    => '’',
		'textquotedblleft'  => '“',
		'textquotedblright' => '”',
		'textbackslash'     => '\\',
		'textasciitilde'    => '~',
		'textasciicircum'   => '^',
		'textbar'           => '|',
		'textless'          => '<',
		'textgreater'       => '>',
		'textunderscore'    => '_',
		'ldots'             => '…',
		'dots'              => '…',
		'textellipsis'      => '…',
		'LaTeX'             => 'LaTeX',
		'TeX'               => 'TeX',
	);

	/** Commands that only set the shape of the letters in their braces. */
	const FORMATTING = ' t emph textit textbf textsc textsl textrm textsf texttt textup text mbox textsuperscript textsubscript enquote mkbibquote url ';

	/** What a chapter takes from the entry its crossref names. */
	const INHERITED = array( 'title', 'booktitle', 'editor', 'volume', 'publisher', 'address', 'location', 'year', 'month', 'date' );

	/** A value joined from macros stops here, so that macros of macros cannot grow without end. */
	const VALUE_LIMIT = 1048576;

	/**
	 * Whether a text is a BibTeX file: it has an entry with a key.
	 *
	 * @param string $text The file, or its beginning.
	 * @return bool
	 */
	public static function looks_like( string $text ): bool {
		$head = self::clean( substr( $text, 0, 65536 ) );
		return 1 === preg_match( '/(?:^|[})])[ \t]*+@(?!(?:comment|string|preamble)(?![A-Za-z]))[A-Za-z]++[ \t]*+[{(]\s*+[^\s,{}()="#@]++[ \t]*+[,\n]/mi', $head );
	}

	/**
	 * Read the records one at a time.
	 *
	 * @param string $text The whole file, UTF-8.
	 * @return Generator<int,array<string,mixed>> Raw records.
	 */
	public static function read( string $text ): Generator {
		$text    = self::clean( $text );
		$parents = array();
		// A parent usually follows its children, so it has to be found first.
		if ( false !== stripos( $text, 'crossref' ) ) {
			foreach ( self::entries( $text ) as $entry ) {
				$parents[ strtolower( $entry[1] ) ] = array_intersect_key( $entry[2], array_flip( self::INHERITED ) );
			}
		}
		$number = 0;
		foreach ( self::entries( $text ) as $entry ) {
			list( $kind, , $fields ) = $entry;
			$type                    = self::TYPES[ $kind ] ?? 'other';
			$crossref                = strtolower( trim( $fields['crossref'] ?? '' ) );
			$parent                  = $parents[ $crossref ] ?? null;
			// An entry without a key is nobody's parent.
			if ( '' !== $crossref && null !== $parent ) {
				if ( 'chapter' === $type ) {
					$fields += array( 'booktitle' => $parent['booktitle'] ?? $parent['title'] ?? '' );
				}
				unset( $parent['title'], $parent['booktitle'] );
				// A child with a year or a date of its own takes neither.
				if ( isset( $fields['year'] ) || isset( $fields['date'] ) ) {
					unset( $parent['year'], $parent['month'], $parent['date'] );
				}
				// The place has two names as well.
				if ( isset( $fields['address'] ) || isset( $fields['location'] ) ) {
					unset( $parent['address'], $parent['location'] );
				}
				$fields += $parent;
			}
			yield self::record( $kind, $type, $fields, ++$number );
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
	 * The entries of a file, macros expanded and LaTeX still in place.
	 *
	 * @param string $text A clean file.
	 * @return Generator<int,array{0:string,1:string,2:array<string,string>}> Type, key and fields.
	 */
	private static function entries( string $text ): Generator {
		$macros   = self::MONTHS;
		$length   = strlen( $text );
		$offset   = 0;
		$boundary = -1;
		// One comment that never closes is enough to stop looking for the end of any.
		$comments_close = true;

		while ( 1 === preg_match( '/@[ \t]*+([A-Za-z]++)[ \t]*+([{(])/', $text, $match, PREG_OFFSET_CAPTURE, $offset ) ) {
			$kind  = strtolower( $match[1][0] );
			$body  = $match[0][1] + strlen( $match[0][0] );
			$close = '{' === $match[2][0] ? '}' : ')';
			if ( 'comment' === $kind || 'preamble' === $kind ) {
				$offset = $body;
				if ( $comments_close && '}' === $close ) {
					$end            = self::closing_brace( $text, $body, $length );
					$comments_close = null !== $end;
					$offset         = $end ?? $body;
				}
				continue;
			}

			// Where the next entry that starts a line begins.
			if ( $boundary < $body ) {
				$boundary = 1 === preg_match( '/\n[ \t]*+(?=@[A-Za-z]++[ \t]*+[{(])/', $text, $next, PREG_OFFSET_CAPTURE, $body ) ? $next[0][1] : $length;
			}
			// Read in place: a copy of the rest of the line would cost dearly in a file of one line.
			$at     = $body;
			$key    = 'string' === $kind ? '' : self::key( $text, $at, $boundary );
			$fields = self::fields( $text, $at, $boundary, $close, $macros );
			$offset = $at;
			if ( 'string' === $kind ) {
				foreach ( $fields as $name => $value ) {
					$macros[ $name ] = $value;
				}
				continue;
			}
			yield array( $kind, $key, $fields );
		}
	}

	/**
	 * Read the key that opens an entry. It may be missing, and so may its comma.
	 *
	 * @param string $text A clean file.
	 * @param int    $at   After the opening brace; moved past the key.
	 * @param int    $end  Where the entry has to stop.
	 * @return string
	 */
	private static function key( string $text, int &$at, int $end ): string {
		$start  = $at + strspn( $text, " \t\n", $at, $end - $at );
		$length = strcspn( $text, ",{}()=\"# \t\n", $start, $end - $start );
		$next   = $start + $length;
		$next  += strspn( $text, " \t\n", $next, $end - $next );
		// A word before "=" is the first field, not the key.
		if ( $next < $end && '=' === $text[ $next ] ) {
			return '';
		}
		$at = $start + $length;
		return substr( $text, $start, $length );
	}

	/**
	 * Read "name = value" pairs up to the end of the entry or to what cannot be read.
	 *
	 * @param string               $text   A clean file.
	 * @param int                  $at     Where to start; moved past what was read, or to the end.
	 * @param int                  $end    Where the entry has to stop.
	 * @param string               $close  The character that ends the entry.
	 * @param array<string,string> $macros Strings defined so far.
	 * @return array<string,string> Names in lower case; the first of a repeated name.
	 */
	private static function fields( string $text, int &$at, int $end, string $close, array $macros ): array {
		$fields = array();
		while ( true ) {
			// Commas are skipped here, so a missing one costs nothing.
			$at += strspn( $text, " \t\n,", $at, $end - $at );
			if ( $at >= $end ) {
				break;
			}
			if ( $close === $text[ $at ] ) {
				++$at;
				return $fields;
			}
			$size = strcspn( $text, "=,{}()\"#\n", $at, $end - $at );
			$name = strtolower( trim( substr( $text, $at, $size ) ) );
			$at  += $size;
			$at  += strspn( $text, " \t\n", $at, $end - $at );
			if ( '' === $name || $at >= $end || '=' !== $text[ $at ] ) {
				break;
			}
			++$at;
			$value = '';
			do {
				$at  += strspn( $text, " \t\n", $at, $end - $at );
				$part = self::part( $text, $at, $end, $macros );
				if ( null === $part ) {
					break 2;
				}
				if ( strlen( $value ) + strlen( $part ) <= self::VALUE_LIMIT ) {
					$value .= $part;
				}
				$at    += strspn( $text, " \t\n", $at, $end - $at );
				$joined = $at < $end && '#' === $text[ $at ];
				$at    += $joined ? 1 : 0;
			} while ( $joined );
			$fields += array( $name => $value );
		}
		$at = $end;
		return $fields;
	}

	/**
	 * Read one braced, quoted or bare piece of a value.
	 *
	 * @param string               $text   A clean file.
	 * @param int                  $at     Start of the piece; moved past it.
	 * @param int                  $end    Where the entry has to stop.
	 * @param array<string,string> $macros Strings defined so far.
	 * @return string|null Null when a brace or quote never closes.
	 */
	private static function part( string $text, int &$at, int $end, array $macros ): ?string {
		if ( $at >= $end ) {
			return null;
		}
		$open = $text[ $at ];
		if ( '{' === $open ) {
			$after = self::closing_brace( $text, $at + 1, $end );
			if ( null === $after ) {
				return null;
			}
			$part = substr( $text, $at + 1, $after - $at - 2 );
			$at   = $after;
			return $part;
		}
		if ( '"' === $open ) {
			$depth = 0;
			for ( $next = $at + 1; $next < $end; ++$next ) {
				$next += strcspn( $text, '{}\\"', $next, $end - $next );
				if ( $next >= $end ) {
					break;
				}
				if ( '\\' === $text[ $next ] ) {
					++$next;
				} elseif ( '{' === $text[ $next ] ) {
					++$depth;
				} elseif ( '}' === $text[ $next ] ) {
					--$depth;
				} elseif ( 0 >= $depth ) {
					$part = substr( $text, $at + 1, $next - $at - 1 );
					$at   = $next + 1;
					return $part;
				}
			}
			return null;
		}
		$size = strcspn( $text, ",#{}()\"= \t\n", $at, $end - $at );
		$word = substr( $text, $at, $size );
		$at  += $size;
		return $macros[ strtolower( $word ) ] ?? $word;
	}

	/**
	 * Find the brace that closes one already open. Escaped braces do not count.
	 *
	 * @param string $text Text.
	 * @param int    $at   Just after the opening brace.
	 * @param int    $end  Where to stop looking.
	 * @return int|null Just after the closing brace.
	 */
	private static function closing_brace( string $text, int $at, int $end ): ?int {
		$depth = 1;
		for ( ; $at < $end; ++$at ) {
			$at += strcspn( $text, '{}\\', $at, $end - $at );
			if ( $at >= $end ) {
				break;
			}
			if ( '\\' === $text[ $at ] ) {
				++$at;
			} elseif ( '{' === $text[ $at ] ) {
				++$depth;
			} elseif ( 0 === --$depth ) {
				return $at + 1;
			}
		}
		return null;
	}

	/**
	 * Turn the fields of one entry into a raw record.
	 *
	 * @param string               $kind   Entry type in lower case.
	 * @param string               $type   One of the record types.
	 * @param array<string,string> $fields Fields, LaTeX still in place.
	 * @param int                  $number Place in the file.
	 * @return array<string,mixed>
	 */
	private static function record( string $kind, string $type, array $fields, int $number ): array {
		$record = array( 'type' => $type );
		foreach (
			array(
				'title'       => array( 'title' ),
				'subtitle'    => array( 'subtitle' ),
				'language'    => array( 'language', 'langid' ),
				'publisher'   => array( 'publisher', 'institution', 'school' ),
				'place'       => array( 'address', 'location' ),
				'edition'     => array( 'edition' ),
				'series'      => array( 'series' ),
				'container'   => array( 'journaltitle', 'journal', 'booktitle' ),
				'volume'      => array( 'volume' ),
				'issue'       => array( 'issue' ),
				'description' => array( 'abstract' ),
			) as $key => $names
		) {
			$record[ $key ] = '';
			foreach ( $names as $name ) {
				if ( isset( $fields[ $name ] ) ) {
					$record[ $key ] = self::text( $fields[ $name ], 'description' === $key );
					if ( '' !== $record[ $key ] ) {
						break;
					}
				}
			}
		}

		// "number" is the issue of an article and the place of a book in its series.
		$issue = self::text( $fields['number'] ?? '' );
		if ( 'article' === $type && '' !== $issue ) {
			$record['issue'] = $issue;
		} elseif ( ( 'book' === $type || 'chapter' === $type ) && '' !== $record['series'] ) {
			$record['series_index'] = $issue;
		}

		$record['published']    = self::date( $fields );
		$record['pages']        = str_replace( array( ' -', '- ' ), '-', preg_replace( '/(?:-|–|—)++/u', '-', self::text( $fields['pages'] ?? '' ) ) ?? '' );
		$record['doi']          = trim( str_replace( array( '\\', '{', '}' ), '', $fields['doi'] ?? '' ) );
		$record['authors']      = self::names( $fields['author'] ?? '' );
		$record['editors']      = self::names( $fields['editor'] ?? '' );
		$record['translators']  = self::names( $fields['translator'] ?? '' );
		$record['contributors'] = self::names( $fields['collaborator'] ?? '' );

		$record['isbn'] = array();
		foreach ( preg_split( '/[,;]/', self::text( $fields['isbn'] ?? '' ) ) as $piece ) {
			// Two ISBNs with only a space between them; one written with spaces stays whole.
			$split = strlen( preg_replace( '/[^0-9Xx]/', '', $piece ) ?? '' ) > 13 ? explode( ' ', trim( $piece ) ) : array( $piece );
			foreach ( $split as $isbn ) {
				$record['isbn'][] = trim( $isbn );
			}
		}
		$keywords       = self::text( $fields['keywords'] ?? '' );
		$record['tags'] = array_map( 'trim', explode( false === strpos( $keywords, ';' ) ? ',' : ';', $keywords ) );

		foreach ( array( 'isbn', 'tags' ) as $key ) {
			$record[ $key ] = array_values( array_unique( array_filter( $record[ $key ], static fn( string $value ): bool => '' !== $value ) ) );
		}
		$record           = array_filter(
			$record,
			static function ( $value ): bool {
				return '' !== $value && array() !== $value;
			}
		);
		$record['number'] = $number;
		return $record;
	}

	/**
	 * The date of an entry: "date" as it stands, or else year, month and day.
	 *
	 * @param array<string,string> $fields Fields.
	 * @return string
	 */
	private static function date( array $fields ): string {
		$date = self::text( $fields['date'] ?? '' );
		if ( '' !== $date ) {
			return $date;
		}
		$year = self::text( $fields['year'] ?? '' );
		if ( 1 !== preg_match( '/^[0-9]{4}$/D', $year ) ) {
			return $year;
		}
		// "March", "mar", "3" and "mar # {~5}" all occur.
		if ( 1 !== preg_match( '/jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec|^(?:1[0-2]|0?[1-9])(?![0-9])/i', self::text( $fields['month'] ?? '' ), $match ) ) {
			return $year;
		}
		$month = (int) $match[0];
		if ( 0 === $month ) {
			$month = 1 + (int) array_search( strtolower( $match[0] ), array_keys( self::MONTHS ), true );
		}
		$date = sprintf( '%s-%02d', $year, $month );
		$day  = (int) self::text( $fields['day'] ?? '' );
		return $day >= 1 && $day <= 31 ? sprintf( '%s-%02d', $date, $day ) : $date;
	}

	/**
	 * Split a list of names at "and" and write each one.
	 *
	 * @param string $value An author, editor or translator field.
	 * @return list<string> "{Name}" for a corporate name.
	 */
	private static function names( string $value ): array {
		$names = array();
		$words = array();
		foreach ( self::words( $value ) as $word ) {
			if ( 0 === strcasecmp( $word, 'and' ) ) {
				$names[] = self::name( $words );
				$words   = array();
			} else {
				$words[] = $word;
			}
		}
		$names[] = self::name( $words );
		return array_values( array_filter( $names, static fn( string $name ): bool => '' !== $name ) );
	}

	/**
	 * Split at spaces and commas outside braces. A comma is a word of its own.
	 *
	 * @param string $value A name field.
	 * @return list<string>
	 */
	private static function words( string $value ): array {
		$words  = array();
		$word   = '';
		$depth  = 0;
		$length = strlen( $value );
		for ( $at = 0; $at < $length; ) {
			$size  = strcspn( $value, "{}\\ \t\n,", $at );
			$word .= substr( $value, $at, $size );
			$at   += $size;
			if ( $at >= $length ) {
				break;
			}
			$char = $value[ $at ];
			if ( '\\' === $char ) {
				$word .= substr( $value, $at, 2 );
				$at   += 2;
				continue;
			}
			++$at;
			if ( '{' === $char ) {
				++$depth;
			} elseif ( '}' === $char ) {
				$depth = max( 0, $depth - 1 );
			} elseif ( 0 === $depth ) {
				if ( '' !== $word ) {
					$words[] = $word;
					$word    = '';
				}
				if ( ',' === $char ) {
					$words[] = ',';
				}
				continue;
			}
			$word .= $char;
		}
		if ( '' !== $word ) {
			$words[] = $word;
		}
		return $words;
	}

	/**
	 * Write one name. "Last, First" stays; a name with "von" or "Jr" is put into that order.
	 *
	 * @param list<string> $words Words and commas of one name.
	 * @return string Empty for no name and for "others".
	 */
	private static function name( array $words ): string {
		$count = count( $words );
		if ( 0 === $count || ( 1 === $count && 0 === strcasecmp( $words[0], 'others' ) ) ) {
			return '';
		}
		// A name that is one braced whole is a body's, not to be turned round at a comma.
		if ( 1 === $count && '{' === $words[0][0] && self::closing_brace( $words[0], 1, strlen( $words[0] ) ) === strlen( $words[0] ) ) {
			$name = self::text( $words[0] );
			return '' === $name ? '' : '{' . $name . '}';
		}
		if ( ! in_array( ',', $words, true ) ) {
			$suffix = '';
			if ( $count > 2 && 1 === preg_match( '/^(?:Jr\.?|Sr\.?|II|III|IV)$/D', $words[ $count - 1 ] ) ) {
				$suffix = array_pop( $words );
				--$count;
			}
			$family = null;
			for ( $at = 0; $at < $count - 1; ++$at ) {
				// Braces protect a word from being taken for a particle, unless they hold an accent.
				$word = '{\\' === substr( $words[ $at ], 0, 2 ) ? self::text( $words[ $at ] ) : $words[ $at ];
				if ( 1 === preg_match( '/^\p{Ll}/u', $word ) ) {
					$family = $at;
					break;
				}
			}
			if ( null === $family && '' !== $suffix ) {
				$family = $count - 1;
			}
			if ( null !== $family ) {
				$given = array_slice( $words, 0, $family );
				$words = array_slice( $words, $family );
				if ( '' !== $suffix ) {
					array_push( $words, ',', $suffix );
				}
				if ( $given ) {
					array_push( $words, ',', ...$given );
				}
			}
		}
		return self::text( str_replace( ' , ', ', ', implode( ' ', $words ) ) );
	}

	/**
	 * Turn LaTeX into text and tidy the spaces.
	 *
	 * @param string $value      A value as written.
	 * @param bool   $paragraphs Whether an empty line stays one.
	 * @return string
	 */
	private static function text( string $value, bool $paragraphs = false ): string {
		if ( false !== strpbrk( $value, '\\{}$~`\'-' ) ) {
			$value = self::latex( $value );
		}
		$value = preg_replace( '/[ \t\r\f\x0B]++/', ' ', $value ) ?? $value;
		$value = str_replace( array( " \n", "\n " ), "\n", $value );
		if ( $paragraphs ) {
			$value = preg_replace( '/\n{2,}+/', "\n\n", $value ) ?? $value;
			$value = preg_replace( '/(?<!\n)\n(?!\n)/', ' ', $value ) ?? $value;
		} else {
			$value = preg_replace( '/[ \n]++/', ' ', $value ) ?? $value;
		}
		return trim( $value );
	}

	/**
	 * Replace the escapes a catalogue writes. An unknown command only loses its backslash.
	 *
	 * @param string $value A value as written.
	 * @return string
	 */
	private static function latex( string $value ): string {
		// How Zotero writes a single brace.
		$value = str_replace( array( '\\vphantom{\\}}', '\\vphantom{\\{}' ), '', $value );
		// For each open brace, whether it belongs to a command that was not understood.
		$kept     = array();
		$accented = false;
		$result   = preg_replace_callback(
			'/\\\\(?:([`\'^"=.~])|([uvHcdbkr])(?![a-zA-Z]))[ \t\n]*+(?:\{[ \t]*+(\\\\[ij](?![a-zA-Z])|\p{L})[ \t]*+\}|(\\\\[ij](?![a-zA-Z])|\p{L}))'
				. '|\$\\\\(?:text)?backslash\$'
				. '|\\\\([a-zA-Z]++)(\*?+)(\{|[ \t\n]*+)'
				. '|\\\\(.)'
				. '|---?+|``|\'\'|[{}~]/su',
			static function ( array $match ) use ( &$kept, &$accented ): string {
				$token = $match[0];
				if ( isset( $match[8] ) ) {
					// "\&" and its like are the character; "\\" and "\," are spaces.
					if ( false !== strpos( '\\ ,;:', $match[8] ) || "\n" === $match[8] ) {
						return ' ';
					}
					return false !== strpos( '/@-!', $match[8] ) ? '' : $match[8];
				}
				if ( isset( $match[5] ) ) {
					$name  = $match[5];
					$after = $match[7];
					$brace = '{' === $after;
					if ( isset( self::CHARACTERS[ $name ] ) || false !== strpos( self::FORMATTING, " {$name} " ) ) {
						if ( $brace ) {
							$kept[] = false;
						}
						// The space after a command only ends its name.
						return self::CHARACTERS[ $name ] ?? '';
					}
					if ( $brace ) {
						$kept[] = true;
					}
					return $name . $match[6] . $after;
				}
				if ( '\\' === $token[0] ) {
					$accent   = '' !== ( $match[1] ?? '' ) ? $match[1] : $match[2];
					$letter   = '' !== ( $match[3] ?? '' ) ? $match[3] : $match[4];
					$accented = true;
					return ltrim( $letter, '\\' ) . self::ACCENTS[ $accent ];
				}
				if ( '$' === $token[0] ) {
					return '\\';
				}
				switch ( $token ) {
					case '{':
						$kept[] = false;
						return '';
					case '}':
						return array_pop( $kept ) ? '}' : '';
					case '~':
						return ' ';
					case '--':
						return '–';
					case '---':
						return '—';
					case '``':
						return '“';
					default:
						return '”';
				}
			},
			$value
		);
		$result   = $result ?? $value;
		if ( $accented && class_exists( 'Normalizer' ) ) {
			$result = (string) Normalizer::normalize( $result, Normalizer::FORM_C );
		}
		return $result;
	}
}

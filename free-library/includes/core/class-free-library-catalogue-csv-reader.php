<?php
/**
 * Catalogues exported as comma, semicolon, tab or pipe separated text.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

foreach (
	array(
		'Free_Library_Bibliographic_Identifiers' => __DIR__ . '/class-free-library-bibliographic-identifiers.php',
		'Free_Library_Person_Name'               => __DIR__ . '/class-free-library-person-name.php',
	) as $free_library_class => $free_library_file
) {
	if ( ! class_exists( $free_library_class, false ) ) {
		require_once $free_library_file;
	}
}
unset( $free_library_class, $free_library_file );

/**
 * Reads a table of books into raw records. Cells are split and unwrapped here;
 * cleaning and judging them is Free_Library_Catalogue_Record's work.
 */
final class Free_Library_Catalogue_CSV_Reader {
	/** What a column can be. */
	const FIELDS = array( 'title', 'subtitle', 'authors', 'editors', 'translators', 'contributors', 'published', 'publisher', 'place', 'edition', 'series', 'series_index', 'language', 'isbn', 'doi', 'description', 'tags', 'container', 'volume', 'issue', 'pages', 'type', 'publication', 'personal', 'nothing' );
	/** Separators tried, the likelier first. */
	const DELIMITERS = array( ',', ';', "\t", '|' );
	/** Most columns read. */
	const MAX_COLUMNS = 200;
	/** Separators in one line beyond which a file is no table. A row of millions of cells would not fit in memory. */
	const MAX_SEPARATORS = 20000;
	/** Rows that decide the separator. */
	const PROBE_ROWS = 200;
	/** Fields that several columns may fill. */
	const REPEATABLE = array( 'authors', 'isbn', 'tags', 'personal', 'nothing' );
	/** Fields that hold people. */
	const PEOPLE = array( 'authors', 'editors', 'translators', 'contributors' );
	/** Stands for the ampersand of a name while a cell is split at the others. */
	const AMPERSAND = "\u{E000}";

	/**
	 * Headings by field, lower case, without accents, spaces and punctuation: the
	 * words of common exports, then those of spreadsheets in nine languages.
	 * "personal" is what a reader notes about their own copy and reading.
	 */
	const HEADINGS = array(
		'title'        => 'title booktitle titel titre titulo titolo tytul cim',
		'subtitle'     => 'subtitle untertitel soustitre subtitulo sottotitolo ondertitel podtytul alcim',
		'authors'      => 'author authors primaryauthor additionalauthors writer autor autoren verfasser auteur auteurs autore autori autores autorzy szerzo szerzok',
		'editors'      => 'editor editors herausgeber redaktor szerkeszto',
		'translators'  => 'translator translators ubersetzer traducteur traductor traduttore vertaler tlumacz fordito tradutor',
		'contributors' => 'contributor contributors secondaryauthor',
		'published'    => 'published publicationdate publicationyear publishedyear yearpublished pubdate year date jahr erscheinungsjahr annee ano anno jaar rok rokwydania ev kiadaseve anodepublicacion anodepublicacao',
		'publisher'    => 'publisher verlag editeur editorial editore editora uitgever wydawnictwo wydawca kiado',
		'place'        => 'place placeofpublication publicationplace city ort erscheinungsort',
		'edition'      => 'edition auflage ausgabe',
		'series'       => 'series serie reihe seria sorozat',
		'series_index' => 'seriesindex seriesnumber volumeinseries',
		'language'     => 'language languages sprache langue idioma lingua taal jezyk nyelv',
		'isbn'         => 'isbn isbn10 isbn13 isbns isbnuid ean identifiers',
		'doi'          => 'doi',
		'description'  => 'description comments abstract beschreibung descripcion descrizione beschrijving opis leiras descricao',
		'tags'         => 'tags tag keywords subject subjects bookshelves genre category categories thema schlagworte stichworte sujet tema materia soggetto onderwerp temat targy assunto',
		'container'    => 'journal journaltitle publicationtitle',
		'volume'       => 'volume band',
		'issue'        => 'issue',
		'pages'        => 'pages pagecount numberofpages seiten',
		'type'         => 'type itemtype publicationtype documenttype',
		'publication'  => 'publication',
		'personal'     => 'rating myrating starrating dateread datestarted dateadded lastdateread datesread startdate finishdate readstatus readcount exclusiveshelf shelf shelfname shelfdate review myreview reviewname reviewcontent reviewspoiler reviewpublished spoiler privatenotes notes note comment privatecomment ownedcopies owned copies acquired entrydate fromwhere lendingpatron lendingstatus lendingstart lendingend originalpurchasedate originalpurchaselocation condition conditiondescription recommendedfor recommendedby bewertung rezension notizen',
	);

	/** Roles written in brackets after a name, by the list they belong to. */
	const ROLES = array(
		'authors'      => 'author autor auteur autore',
		'translators'  => 'translator translation trans tr translated ubersetzer ubers traducteur traductor traduttore vertaler tlumacz fordito tradutor',
		'editors'      => 'editor editors ed eds herausgeber hrsg hg redaktor szerkeszto',
		'contributors' => 'contributor illustrator illustrations introduction foreword preface afterword narrator photographer compiler',
	);

	/**
	 * Whether a line has more separators than any table.
	 *
	 * @param string $text Decoded content.
	 */
	private static function is_too_wide( string $text ): bool {
		$length = strlen( $text );
		for ( $from = 0; $from < $length; $from = $end + 1 ) {
			$end = $from + strcspn( $text, "\r\n", $from );
			if ( $end - $from > self::MAX_SEPARATORS ) {
				foreach ( self::DELIMITERS as $delimiter ) {
					if ( substr_count( $text, $delimiter, $from, $end - $from ) > self::MAX_SEPARATORS ) {
						return true;
					}
				}
			}
		}
		return false;
	}

	/**
	 * Describe a file, for the user to say what its columns are.
	 *
	 * @param string      $text        Decoded content.
	 * @param string|null $delimiter   One of DELIMITERS; null finds out.
	 * @param bool|null   $has_heading Whether the first row is headings; null finds out.
	 * @return array{delimiter:string,has_heading:bool,columns:list<array{heading:string,field:string,samples:list<string>}>,rows:int}|null Null for a file without rows, or with one of far too many cells.
	 */
	public static function inspect( string $text, ?string $delimiter = null, ?bool $has_heading = null ): ?array {
		if ( self::is_too_wide( $text ) ) {
			return null;
		}
		$delimiter ??= self::detect_delimiter( $text );
		$rows        = self::rows( $text, $delimiter );
		if ( ! $rows->valid() ) {
			return null;
		}
		$first         = $rows->current();
		$has_heading ??= self::is_heading( $first );
		$headings      = array();
		if ( $has_heading ) {
			$headings = $first;
			$rows->next();
		}
		$width   = count( $headings );
		$count   = 0;
		$samples = array();
		$isbns   = array();
		while ( $rows->valid() ) {
			$row = $rows->current();
			++$count;
			if ( ! $has_heading ) {
				$width = max( $width, count( $row ) );
			}
			foreach ( $row as $column => $cell ) {
				$cell = trim( $cell );
				if ( '' === $cell ) {
					continue;
				}
				if ( count( $samples[ $column ] ?? array() ) < 3 ) {
					$sample = self::unwrap( $cell, '' );
					if ( '' !== $sample ) {
						$samples[ $column ][] = (string) preg_replace( '/^(.{120}).+$/su', '$1', $sample );
					}
				}
				if ( ! $has_heading && false !== ( $isbns[ $column ] ?? null ) ) {
					$value            = self::unwrap( $cell, 'isbn' );
					$isbns[ $column ] = null !== Free_Library_Bibliographic_Identifiers::isbn13( $value );
				}
			}
			$rows->next();
		}

		// Library subject headings stand in for tags only where the file has none of a reader's own.
		$tagged = false;
		foreach ( $headings as $heading ) {
			$tagged = $tagged || ( 'tags' === self::guess( $heading ) && ! self::is_subject( $heading ) );
		}

		$columns = array();
		$taken   = array();
		for ( $column = 0; $column < min( $width, self::MAX_COLUMNS ); $column++ ) {
			$heading = trim( $headings[ $column ] ?? '' );
			$field   = $has_heading ? self::guess( $heading ) : ( empty( $isbns[ $column ] ) ? 'nothing' : 'isbn' );
			if ( $tagged && self::is_subject( $heading ) ) {
				$field = 'nothing';
			}
			if ( isset( $taken[ $field ] ) && ! in_array( $field, self::REPEATABLE, true ) ) {
				$field = 'nothing';
			}
			$taken[ $field ] = true;
			$columns[]       = array(
				'heading' => $heading,
				'field'   => $field,
				// What a reader noted for themselves is not shown either.
				'samples' => 'personal' === $field ? array() : ( $samples[ $column ] ?? array() ),
			);
		}
		return array(
			'delimiter'   => $delimiter,
			'has_heading' => $has_heading,
			'columns'     => $columns,
			'rows'        => $count,
		);
	}

	/**
	 * Read the records of a file.
	 *
	 * @param string       $text        Decoded content.
	 * @param string       $delimiter   One of DELIMITERS.
	 * @param bool         $has_heading Whether the first row is headings.
	 * @param list<string> $fields      What each column is, of FIELDS.
	 * @return Generator<int,array<string,mixed>> Raw records.
	 */
	public static function read( string $text, string $delimiter, bool $has_heading, array $fields ): Generator {
		$goodreads = false;
		$heading   = $has_heading;
		$number    = 0;
		foreach ( self::rows( $text, $delimiter ) as $row ) {
			if ( $heading ) {
				$heading = false;
				// Only Goodreads is known to put the series into the title.
				$goodreads = 4 === count( array_intersect( array( 'bookid', 'authorlf', 'exclusiveshelf', 'title' ), array_map( array( self::class, 'key' ), $row ) ) );
				continue;
			}
			$record           = self::record( $row, $fields, $goodreads );
			$record['number'] = ++$number;
			yield $record;
		}
	}

	/**
	 * Make one row a raw record.
	 *
	 * @param list<string> $row       Cells.
	 * @param list<string> $fields    What each column is.
	 * @param bool         $goodreads Whether titles carry the series.
	 * @return array<string,mixed>
	 */
	private static function record( array $row, array $fields, bool $goodreads ): array {
		$record      = array();
		$publication = '';
		foreach ( $fields as $column => $field ) {
			if ( 'personal' === $field || 'nothing' === $field || ! in_array( $field, self::FIELDS, true ) ) {
				continue;
			}
			$value = self::unwrap( trim( $row[ $column ] ?? '' ), $field );
			if ( '' === $value ) {
				continue;
			}
			if ( in_array( $field, self::PEOPLE, true ) ) {
				foreach ( self::people( $value, $field ) as list( $list, $name ) ) {
					$record[ $list ][] = $name;
				}
			} elseif ( 'isbn' === $field ) {
				// A spreadsheet that took an ISBN for a number has lost its digits.
				if ( preg_match( '/^[0-9]([.,][0-9]+)?E\+?[0-9]+$/i', $value ) ) {
					continue;
				}
				foreach ( preg_split( '/\s*[,;|\n]\s*/', $value, -1, PREG_SPLIT_NO_EMPTY ) as $isbn ) {
					$record['isbn'][] = $isbn;
				}
			} elseif ( 'tags' === $field ) {
				$separator = false !== strpbrk( $value, ';|' ) ? '/[;|]/' : '/,/';
				foreach ( preg_split( $separator, $value ) as $tag ) {
					if ( '' !== trim( $tag ) ) {
						$record['tags'][] = trim( $tag );
					}
				}
			} elseif ( 'publication' === $field ) {
				$publication = $value;
			} elseif ( 'type' === $field ) {
				$record['type'] = self::type( $value );
			} else {
				$record[ $field ] = $value;
			}
		}
		// Columns of their own say it better than the cell that has all of it.
		if ( '' !== $publication ) {
			$record += self::publication( $publication );
		}
		if ( $goodreads && ! isset( $record['series'] ) && preg_match( '/^(.+?)\s*\(([^()]+?),?\s*#\s*([0-9]+(?:\.[0-9]+)?)\)$/u', $record['title'] ?? '', $parts ) ) {
			$record['title']        = $parts[1];
			$record['series']       = $parts[2];
			$record['series_index'] = $parts[3];
		}
		foreach ( array( 'authors', 'editors', 'translators', 'contributors', 'isbn', 'tags' ) as $list ) {
			if ( ! isset( $record[ $list ] ) ) {
				continue;
			}
			// Goodreads keeps the reading status among the shelves, and that is not read.
			$status          = $goodreads && 'tags' === $list ? array( 'to-read', 'currently-reading', 'read' ) : array();
			$record[ $list ] = array_values( array_diff( array_unique( (array) $record[ $list ] ), $status ) );
			if ( array() === $record[ $list ] ) {
				unset( $record[ $list ] );
			}
		}
		return $record;
	}

	/**
	 * Take off what exports wrap around a cell to stop a spreadsheet reading it.
	 *
	 * @param string $value Trimmed cell.
	 * @param string $field What its column is.
	 * @return string
	 */
	private static function unwrap( string $value, string $field ): string {
		// Goodreads: ="9780306406157".
		if ( 0 === strncmp( $value, '="', 2 ) && '"' === substr( $value, -1 ) ) {
			$value = trim( substr( $value, 2, -1 ) );
		}
		// LibraryThing: [9780306406157].
		if ( 'isbn' === $field || 'published' === $field ) {
			$value = trim( $value, '[] ' );
		}
		return $value;
	}

	/**
	 * Split a cell of people and sort them by the role written after each.
	 *
	 * @param string $cell  One or more names.
	 * @param string $field The list of a name without a role.
	 * @return list<array{0:string,1:string}> List and name.
	 */
	private static function people( string $cell, string $field ): array {
		$people = array();
		// Whoever is left out is nobody to list.
		$cell = (string) preg_replace( '/,?\s*\b(?:and others|et al\.?)(?=\s*(?:$|[;|\n]))/iu', '', $cell );
		// Calibre doubles an ampersand that belongs to a name.
		$cell = str_replace( '&&', self::AMPERSAND, $cell );
		// "and" as German and French write it too; a closing bracket before a comma also ends a person.
		foreach ( preg_split( '/\s*(?:[;|\n]|&|\s(?:and|und|et)\s|(?<=\)),)\s*/u', $cell, -1, PREG_SPLIT_NO_EMPTY ) as $part ) {
			$pieces = array( $part );
			if ( false !== strpos( $part, ',' ) ) {
				$pieces = preg_split( '/\s*,\s*(?![^()]*\))/u', $part, -1, PREG_SPLIT_NO_EMPTY );
				// One name read from the whole means the comma turns it round.
				if ( count( Free_Library_Person_Name::read( trim( (string) preg_replace( '/\([^()]*\)/u', '', $part ) ) ) ) < 2 ) {
					$pieces = array( $part );
				}
			}
			foreach ( $pieces as $name ) {
				$list = $field;
				if ( preg_match( '/^(.*?\S)\s*[\(\[]([^()\[\]0-9]+)[\)\]]$/u', $name, $matches ) ) {
					$role = self::role( $matches[2] );
					if ( null !== $role ) {
						$name = rtrim( $matches[1], ' ,' );
						$list = $role;
					}
				}
				$people[] = array( $list, str_replace( self::AMPERSAND, '&', $name ) );
			}
		}
		return $people;
	}

	/**
	 * The list that a bracketed word names.
	 *
	 * @param string $text Words between the brackets.
	 * @return string|null Null when they are no role, and so part of the name.
	 */
	private static function role( string $text ): ?string {
		foreach ( preg_split( '/[^\p{L}]+/u', $text, -1, PREG_SPLIT_NO_EMPTY ) as $word ) {
			$word = self::key( $word );
			foreach ( self::ROLES as $list => $words ) {
				if ( false !== strpos( " {$words} ", " {$word} " ) ) {
					return $list;
				}
			}
		}
		return null;
	}

	/**
	 * Name the kind of a work.
	 *
	 * @param string $value What the file calls it.
	 * @return string
	 */
	private static function type( string $value ): string {
		$key = self::key( $value );
		foreach (
			array(
				'article' => '/article/',
				'chapter' => '/chapter|booksection|incollection|inbook/',
				'thesis'  => '/thesis|dissertation/',
				'report'  => '/report/',
				'book'    => '/^(?:e?book|audiobook|hardcover|hardback|paperback|buch|livre|libro|boek|ksiazka|konyv|livro)$/',
			) as $type => $pattern
		) {
			if ( preg_match( $pattern, $key ) ) {
				return $type;
			}
		}
		return 'other';
	}

	/**
	 * Read LibraryThing's "Publisher (1979), Binding".
	 *
	 * @param string $value Cell.
	 * @return array<string,string>
	 */
	private static function publication( string $value ): array {
		$found = array();
		$year  = '(?<![0-9])(1[0-9]{3}|20[0-9]{2})(?![0-9])';
		// A bracket with the year ends the publisher, whose own name may hold a comma.
		if ( preg_match( "/^(.*?)\s*\([^()]*?{$year}[^()]*\)/", $value, $parts ) ) {
			list( , $publisher, $found['published'] ) = $parts;
		} else {
			$publisher = (string) preg_split( '/[(,]/', $value )[0];
			if ( preg_match( "/{$year}/", $value, $parts ) ) {
				$found['published'] = $parts[1];
			}
		}
		$publisher = trim( $publisher );
		if ( '' !== $publisher && ! preg_match( '/^[0-9]+$/', $publisher ) ) {
			$found['publisher'] = $publisher;
		}
		return $found;
	}

	/**
	 * Guess what a column is from its heading.
	 *
	 * @param string $heading Heading as written.
	 * @return string One of FIELDS.
	 */
	private static function guess( string $heading ): string {
		$key = self::key( $heading );
		if ( '' !== $key ) {
			foreach ( self::HEADINGS as $field => $words ) {
				if ( false !== strpos( " {$words} ", " {$key} " ) ) {
					return $field;
				}
			}
		}
		return 'nothing';
	}

	/**
	 * Whether a column holds the subject headings of a library.
	 *
	 * @param string $heading Heading as written.
	 * @return bool
	 */
	private static function is_subject( string $heading ): bool {
		return in_array( self::key( $heading ), array( 'subject', 'subjects' ), true );
	}

	/**
	 * Reduce a heading to what two spellings of it have in common.
	 *
	 * @param string $text Heading.
	 * @return string
	 */
	private static function key( string $text ): string {
		$text = function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
		$text = strtr(
			$text,
			array(
				'á' => 'a',
				'à' => 'a',
				'â' => 'a',
				'ä' => 'a',
				'ã' => 'a',
				'ą' => 'a',
				'ç' => 'c',
				'ć' => 'c',
				'é' => 'e',
				'è' => 'e',
				'ê' => 'e',
				'ë' => 'e',
				'ę' => 'e',
				'í' => 'i',
				'ï' => 'i',
				'ł' => 'l',
				'ń' => 'n',
				'ñ' => 'n',
				'ó' => 'o',
				'ö' => 'o',
				'ô' => 'o',
				'õ' => 'o',
				'ő' => 'o',
				'ś' => 's',
				'ú' => 'u',
				'ü' => 'u',
				'ű' => 'u',
				'ź' => 'z',
				'ż' => 'z',
			)
		);
		// Combining marks go with the rest: some systems write accents apart.
		return (string) preg_replace( '/[^\p{L}\p{N}]+/u', '', $text );
	}

	/**
	 * Whether a row is headings: it names something known and holds no number.
	 *
	 * @param list<string> $row Cells.
	 * @return bool
	 */
	private static function is_heading( array $row ): bool {
		$known = false;
		foreach ( $row as $cell ) {
			$cell = trim( $cell );
			if ( is_numeric( $cell ) || null !== Free_Library_Bibliographic_Identifiers::isbn13( self::unwrap( $cell, 'isbn' ) ) ) {
				return false;
			}
			$known = $known || 'nothing' !== self::guess( $cell );
		}
		return $known;
	}

	/**
	 * Take the separator that gives the most rows of one width.
	 *
	 * @param string $text Content.
	 * @return string
	 */
	private static function detect_delimiter( string $text ): string {
		$best  = ',';
		$score = array( 0, 0 );
		foreach ( self::DELIMITERS as $delimiter ) {
			$widths = array();
			$seen   = 0;
			foreach ( self::rows( $text, $delimiter ) as $row ) {
				$width = count( $row );
				if ( $width > 1 ) {
					$widths[ $width ] = ( $widths[ $width ] ?? 0 ) + 1;
				}
				if ( ++$seen >= self::PROBE_ROWS ) {
					break;
				}
			}
			foreach ( $widths as $width => $count ) {
				// Of two that fit as many rows, the one that splits them further.
				if ( array( $count, $width ) > $score ) {
					$best  = $delimiter;
					$score = array( $count, $width );
				}
			}
		}
		return $best;
	}

	/**
	 * Walk the rows that hold anything, one at a time.
	 *
	 * @param string $text      Content.
	 * @param string $delimiter Separator.
	 * @return Generator<int,list<string>>
	 * @throws RuntimeException When the server has no room to read it.
	 */
	private static function rows( string $text, string $delimiter ): Generator {
		// Old Macintosh exports end their lines with a carriage return alone. A line break in a cell is another matter.
		if ( substr_count( $text, "\r" ) - substr_count( $text, "\r\n" ) > substr_count( $text, "\n" ) ) {
			$text = str_replace( "\r", "\n", $text );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- A stream in memory and temporary space, to parse from.
		$stream = fopen( 'php://temp', 'w+b' );
		if ( false === $stream ) {
			throw new RuntimeException( 'There is no temporary space to read the catalogue file in.' );
		}
		try {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- As above.
			if ( strlen( $text ) !== fwrite( $stream, $text ) ) {
				throw new RuntimeException( 'There is too little temporary space to read the catalogue file in.' );
			}
			rewind( $stream );
			// No escape character: a quote in a quoted cell is written twice.
			while ( is_array( $row = fgetcsv( $stream, null, $delimiter, '"', '' ) ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
				$row = array_map( 'strval', $row );
				if ( '' !== trim( implode( '', $row ) ) ) {
					yield $row;
				}
			}
		} finally {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- As above.
			fclose( $stream );
		}
	}
}

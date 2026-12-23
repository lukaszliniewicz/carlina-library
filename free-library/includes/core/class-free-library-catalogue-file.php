<?php
/**
 * A catalogue file: what it is, what the Library makes of it, and its works.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

foreach (
	array(
		'Free_Library_Catalogue_Text'          => 'class-free-library-catalogue-text.php',
		'Free_Library_Catalogue_CSV_Reader'    => 'class-free-library-catalogue-csv-reader.php',
		'Free_Library_Catalogue_RIS_Reader'    => 'class-free-library-catalogue-ris-reader.php',
		'Free_Library_Catalogue_BibTeX_Reader' => 'class-free-library-catalogue-bibtex-reader.php',
		'Free_Library_Catalogue_Record'        => 'class-free-library-catalogue-record.php',
	) as $free_library_class => $free_library_file
) {
	if ( ! class_exists( $free_library_class, false ) ) {
		require_once __DIR__ . '/' . $free_library_file;
	}
}
unset( $free_library_class, $free_library_file );

/**
 * Choose the reader of a file and hand out its works. Pure: bytes in, arrays out.
 */
final class Free_Library_Catalogue_File {
	/** Largest file and most works. */
	const MAX_BYTES = 10485760;
	const MAX_WORKS = 20000;
	/** Formats that are read. A further reader is added here and in format() and raw(). */
	const FORMATS = array( 'csv', 'ris', 'bibtex' );
	/** Encodings a person may choose. */
	const ENCODINGS = array( 'utf-8', 'utf-16le', 'utf-16be', 'windows-1252', 'windows-1250', 'iso-8859-1' );
	/** Works shown before a file is imported. */
	const EXAMPLES = 5;
	/** What a person may choose about a file. */
	const CHOICES = array( 'encoding', 'delimiter', 'has_heading', 'fields' );

	/**
	 * Say what the Library makes of a file with some choices. What is not chosen is guessed.
	 *
	 * Fields chosen for another number of columns, as after another separator, are guessed again.
	 * The layout is null for a format whose records name their fields themselves.
	 *
	 * @param string              $bytes   Content of the file.
	 * @param array<string,mixed> $choices Any of CHOICES.
	 * @return array<string,mixed> `state` ok with format, encoding, layout, records, left_out and examples; or `error` with a `code`.
	 */
	public static function reading( string $bytes, array $choices = array() ): array {
		if ( ! self::valid_choices( $choices ) ) {
			return self::error( 'invalid_request' );
		}
		// A workbook is a ZIP, and the old kind of Excel file an OLE container.
		if ( 0 === strncmp( $bytes, "PK\x03\x04", 4 ) || 0 === strncmp( $bytes, "\xD0\xCF\x11\xE0", 4 ) ) {
			return self::error( 'spreadsheet_file' );
		}
		$decoded = Free_Library_Catalogue_Text::decode( $bytes, $choices['encoding'] ?? null );
		if ( null === $decoded ) {
			return self::error( 'format_unknown' );
		}
		$format = self::format( $decoded['text'], $choices );
		$layout = 'csv' === $format ? self::layout( $decoded['text'], $choices ) : null;
		if ( 'csv' === $format && null === $layout ) {
			return self::error( 'format_unknown' );
		}
		$records  = 0;
		$left_out = 0;
		$examples = array();
		foreach ( self::cleaned( $decoded['text'], $format, $layout ) as $work ) {
			if ( null === $work ) {
				++$left_out;
				continue;
			}
			if ( ++$records > self::MAX_WORKS ) {
				return self::error( 'too_many_works' );
			}
			if ( count( $examples ) < self::EXAMPLES ) {
				$examples[] = $work['fields'] + array(
					'item_type'   => $work['item_type'],
					'needs_check' => $work['needs_check'],
				);
			}
		}
		return array(
			'state'    => 'ok',
			'format'   => $format,
			'encoding' => $decoded['encoding'],
			'layout'   => $layout,
			'records'  => $records,
			'left_out' => $left_out,
			'examples' => $examples,
		);
	}

	/**
	 * The works of a file after one of its records, with the choices of its configuration. Records without a title are not works.
	 *
	 * A record that is passed over is only read, not cleaned: a later slice reaches its place quickly.
	 *
	 * @param string              $bytes         Content of the file.
	 * @param array<string,mixed> $configuration Configuration of the source.
	 * @param int                 $after         Number of the last record taken.
	 * @return Generator<int,array{number:int,fields:array<string,mixed>,item_type:string,needs_check:bool}>
	 * @throws RuntimeException When the file is no longer text in its encoding.
	 */
	public static function records( string $bytes, array $configuration, int $after = 0 ): Generator {
		$decoded = Free_Library_Catalogue_Text::decode( $bytes, $configuration['encoding'] );
		if ( null === $decoded ) {
			throw new RuntimeException( 'The catalogue file cannot be read in its encoding.' );
		}
		foreach ( self::cleaned( $decoded['text'], $configuration['format'], $configuration['layout'], $after ) as $work ) {
			if ( null !== $work ) {
				yield $work;
			}
		}
	}

	/**
	 * Every record of a file cleaned, or null for one without a title.
	 *
	 * @param string                   $text   Decoded content.
	 * @param string                   $format One of FORMATS.
	 * @param array<string,mixed>|null $layout Layout of a CSV file, with delimiter, has_heading and fields or columns.
	 * @param int                      $after  Number of the last record to pass over.
	 * @return Generator<int,array{number:int,fields:array<string,mixed>,item_type:string,needs_check:bool}|null>
	 */
	private static function cleaned( string $text, string $format, ?array $layout, int $after = 0 ): Generator {
		foreach ( self::raw( $text, $format, $layout ) as $raw ) {
			if ( $raw['number'] <= $after ) {
				continue;
			}
			$work = Free_Library_Catalogue_Record::fields( $raw );
			yield null === $work ? null : array( 'number' => (int) $raw['number'] ) + $work;
		}
	}

	/**
	 * The raw records of the reader of the file's format.
	 *
	 * @param string                   $text   Decoded content.
	 * @param string                   $format One of FORMATS.
	 * @param array<string,mixed>|null $layout Layout of a CSV file.
	 * @return Generator<int,array<string,mixed>>
	 */
	private static function raw( string $text, string $format, ?array $layout ): Generator {
		if ( 'ris' === $format ) {
			return Free_Library_Catalogue_RIS_Reader::read( $text );
		}
		if ( 'bibtex' === $format ) {
			return Free_Library_Catalogue_BibTeX_Reader::read( $text );
		}
		return Free_Library_Catalogue_CSV_Reader::read( $text, $layout['delimiter'], $layout['has_heading'], $layout['fields'] ?? array_column( $layout['columns'], 'field' ) );
	}

	/**
	 * What kind of file a text is. One that somebody described as a table is a table.
	 *
	 * @param string              $text    Decoded content.
	 * @param array<string,mixed> $choices Valid choices.
	 */
	private static function format( string $text, array $choices ): string {
		if ( isset( $choices['delimiter'] ) || isset( $choices['has_heading'] ) || isset( $choices['fields'] ) ) {
			return 'csv';
		}
		if ( Free_Library_Catalogue_RIS_Reader::looks_like( $text ) ) {
			return 'ris';
		}
		return Free_Library_Catalogue_BibTeX_Reader::looks_like( $text ) ? 'bibtex' : 'csv';
	}

	/**
	 * The separator, the heading row and the columns with what each was taken for.
	 *
	 * @param string              $text    Decoded content.
	 * @param array<string,mixed> $choices Valid choices.
	 * @return array{delimiter:string,has_heading:bool,columns:list<array{heading:string,field:string,samples:list<string>}>}|null Null for a file without rows.
	 */
	private static function layout( string $text, array $choices ): ?array {
		$inspected = Free_Library_Catalogue_CSV_Reader::inspect( $text, $choices['delimiter'] ?? null, $choices['has_heading'] ?? null );
		if ( null === $inspected ) {
			return null;
		}
		$columns = $inspected['columns'];
		$fields  = $choices['fields'] ?? null;
		if ( null !== $fields && count( $fields ) === count( $columns ) ) {
			foreach ( $columns as $index => $column ) {
				$columns[ $index ]['field'] = $fields[ $index ];
			}
		}
		return array(
			'delimiter'   => $inspected['delimiter'],
			'has_heading' => $inspected['has_heading'],
			'columns'     => $columns,
		);
	}

	/**
	 * Whether the choices are of the right kind. A null is as good as none.
	 *
	 * @param array<string,mixed> $choices Choices.
	 */
	public static function valid_choices( array $choices ): bool {
		if ( array_diff( array_keys( $choices ), self::CHOICES ) ) {
			return false;
		}
		$fields = $choices['fields'] ?? null;
		return ( null === ( $choices['encoding'] ?? null ) || in_array( $choices['encoding'], self::ENCODINGS, true ) )
			&& ( null === ( $choices['delimiter'] ?? null ) || in_array( $choices['delimiter'], Free_Library_Catalogue_CSV_Reader::DELIMITERS, true ) )
			&& ( null === ( $choices['has_heading'] ?? null ) || is_bool( $choices['has_heading'] ) )
			&& ( null === $fields || self::valid_fields( $fields ) );
	}

	/**
	 * Whether a value is a list of what columns are.
	 *
	 * @param mixed $fields Candidate.
	 */
	public static function valid_fields( $fields ): bool {
		if ( ! is_array( $fields ) || count( $fields ) > Free_Library_Catalogue_CSV_Reader::MAX_COLUMNS || array_values( $fields ) !== $fields ) {
			return false;
		}
		foreach ( $fields as $field ) {
			if ( ! in_array( $field, Free_Library_Catalogue_CSV_Reader::FIELDS, true ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * A refusal.
	 *
	 * @param string $code Fixed code.
	 * @return array{state:'error',code:string}
	 */
	private static function error( string $code ): array {
		return array(
			'state' => 'error',
			'code'  => $code,
		);
	}
}

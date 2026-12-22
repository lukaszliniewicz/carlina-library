<?php
/**
 * Bounded metadata extraction from source files.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

foreach (
	array(
		'Free_Library_Bibliographic_Identifiers' => __DIR__ . '/class-free-library-bibliographic-identifiers.php',
		'Free_Library_Source_Canonical_JSON'     => __DIR__ . '/class-free-library-source-canonical-json.php',
		'Free_Library_Bounded_Native_Command'    => dirname( __DIR__ ) . '/services/class-free-library-bounded-native-command.php',
		'Free_Library_PDF_Outline_Extractor'     => dirname( __DIR__ ) . '/services/class-free-library-pdf-outline-extractor.php',
		'Free_Library_EPUB_Extractor'            => dirname( __DIR__ ) . '/services/class-free-library-epub-extractor.php',
	) as $free_library_class => $free_library_file
) {
	if ( ! class_exists( $free_library_class, false ) ) {
		require_once $free_library_file;
	}
}
unset( $free_library_class, $free_library_file );

/**
 * Reads bibliographic metadata from one file that nobody has vouched for.
 *
 * Nothing is written, nothing is fetched, output is bounded, and neither paths
 * nor tool messages reach the result.
 */
final class Free_Library_Source_File_Metadata {
	/** Largest stand-alone OPF read. */
	const MAX_OPF_BYTES = Free_Library_EPUB_Extractor::MAX_XML_BYTES;
	/** Most members an EPUB may list. */
	const MAX_EPUB_MEMBERS = 10000;
	/** Most text taken from a PDF. */
	const MAX_PDF_TEXT_BYTES = 1048576;
	/** PDF titles that name a document file, a page range or nothing at all. */
	const JUNK_TITLE = '/^(?:(?:untitled|sans titre|ohne titel|sin t[ií]tulo|senza titolo|bez tytu[łl]u|без имени|без названия)[\s_-]*[0-9]*|\(?microsoft (?:word|powerpoint|excel) - .*|.*\.(?:pdf|docx?|odt|rtf|tex|dvi|ps|eps|ai|cdr|indd|indb|fm|p65|pmd|pub|qxd|qxp|wpd|pages|pptx?|xlsx?|txt|html?|epub|djvu)\)?|.*[0-9]\.\.[0-9]+)$/iu';
	/** What programs write where no author is known, Calibre in the language of its user. */
	const NO_AUTHOR = '/^[<(\[]?(?:unknown|unbekannt|inconnu|desconocido|desconhecido|sconosciuto|onbekend|nieznany|неизвестен|неизвестно)(?: author|er autor)?[>)\]]?$/iu';
	/** PDF authors that are an account rather than a person: one word with a digit, or a stock name. */
	const JUNK_AUTHOR = '/^(?:(?=\S*[0-9])\S+|admin(?:istrator)?|user|owner|author|microsoft office user|windows user)$/iu';

	/**
	 * Attested Poppler tools, kept for the next file of the same request.
	 *
	 * @var array{pdfinfo:string,pdftotext:string}|null
	 */
	private static $tools = null;

	/**
	 * Extract the metadata of a file whose format is known.
	 *
	 * @param string|null   $format Format from Free_Library_Source_File_Format, or null when unknown.
	 * @param string        $path   Native path of the file.
	 * @param callable|null $runner Process runner taking the argument list and returning what
	 *                              Free_Library_Bounded_Native_Command::run() returns; null runs Poppler.
	 * @return array{state:string,reason_code:string|null,metadata:array<string,mixed>|null}
	 */
	public static function extract( ?string $format, string $path, ?callable $runner = null ): array {
		if ( null === $format ) {
			return self::result( 'unsupported', 'unsupported_format' );
		}
		// A damaged file must not print a warning, and warnings would name its path.
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- Restored before returning.
		set_error_handler(
			static function (): bool {
				return true;
			}
		);
		try {
			if ( 'epub' === $format ) {
				return self::from_epub( $path );
			}
			if ( 'opf' === $format ) {
				return self::from_opf( $path );
			}
			if ( 'pdf' === $format ) {
				return self::from_pdf( $path, $runner );
			}
			return self::result( 'analysed', null, array() );
		} catch ( Throwable $exception ) {
			return self::result( 'failed', 'invalid_file' );
		} finally {
			restore_error_handler();
		}
	}

	/**
	 * Read an EPUB's package metadata without storing its cover.
	 *
	 * @param string $path Native path.
	 * @return array{state:string,reason_code:string|null,metadata:array<string,mixed>|null}
	 */
	private static function from_epub( string $path ): array {
		if ( ! class_exists( 'ZipArchive' ) ) {
			return self::result( 'failed', 'read_failed' );
		}
		$zip = new ZipArchive();
		if ( true !== $zip->open( $path, ZipArchive::RDONLY ) ) {
			return self::result( 'failed', 'invalid_file' );
		}
		$members = $zip->numFiles; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Native property.
		$zip->close();
		if ( $members > self::MAX_EPUB_MEMBERS ) {
			return self::result( 'failed', 'invalid_file' );
		}
		// A storage object that cannot upload: the extractor then stores no cover.
		$extracted = Free_Library_EPUB_Extractor::extract( $path, new stdClass() );
		if ( 'unavailable' === $extracted['status'] ) {
			return self::result( 'failed', 'invalid_file' );
		}
		$metadata  = self::from_package( $extracted['metadata'], 'epub' );
		$has_cover = in_array( 'cover_storage_unavailable', array_column( $extracted['warnings'], 'code' ), true );
		$metadata  = self::put( $metadata, 'has_cover', $has_cover, 'epub' );
		return self::result( 'analysed', null, self::bounded( $metadata ) );
	}

	/**
	 * Read a stand-alone OPF, including Calibre's series.
	 *
	 * @param string $path Native path.
	 * @return array{state:string,reason_code:string|null,metadata:array<string,mixed>|null}
	 */
	private static function from_opf( string $path ): array {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A bounded local read.
		$xml = file_get_contents( $path, false, null, 0, self::MAX_OPF_BYTES + 1 );
		if ( ! is_string( $xml ) ) {
			return self::result( 'failed', 'read_failed' );
		}
		// The extractor refuses a document over its limit, which the extra byte shows.
		$package = Free_Library_EPUB_Extractor::read_package( $xml );
		if ( null === $package ) {
			return self::result( 'failed', 'invalid_file' );
		}
		$metadata = self::from_package( $package['metadata'], 'opf' );
		$metadata = self::put( $metadata, 'series', self::clean( $package['series'], 500 ), 'opf' );
		if ( isset( $metadata['series'] ) && preg_match( '/^[0-9]{1,6}(?:\.[0-9]{1,4})?$/D', $package['series_index'] ) ) {
			// Calibre writes whole numbers as "3.0".
			$index    = false === strpos( $package['series_index'], '.' ) ? $package['series_index'] : rtrim( rtrim( $package['series_index'], '0' ), '.' );
			$metadata = self::put( $metadata, 'series_index', $index, 'opf' );
		}
		return self::result( 'analysed', null, self::bounded( $metadata ) );
	}

	/**
	 * Map the package metadata shared by EPUB and OPF.
	 *
	 * @param array<string,mixed> $package Metadata of the EPUB extractor.
	 * @param string              $origin  Origin recorded for each field.
	 * @return array<string,mixed>
	 */
	private static function from_package( array $package, string $origin ): array {
		$metadata = array();
		$metadata = self::put( $metadata, 'title', self::clean( $package['title'] ?? '', 500 ), $origin );

		$authors = array();
		$others  = array();
		foreach ( $package['authors'] ?? array() as $author ) {
			$name = self::clean( $author['name'] ?? '', 200 );
			if ( '' === $name || preg_match( self::NO_AUTHOR, $name ) ) {
				continue;
			}
			// Translators and editors are creators too; authors come first.
			if ( in_array( $author['role'] ?? '', array( '', 'aut' ), true ) ) {
				$authors[] = array( 'name' => $name );
			} else {
				$others[] = array( 'name' => $name );
			}
		}
		$metadata = self::put( $metadata, 'authors', array_slice( $authors ? $authors : $others, 0, 50 ), $origin );
		$metadata = self::put( $metadata, 'language', self::clean( $package['language'] ?? '', 35 ), $origin );
		$metadata = self::put( $metadata, 'publisher', self::clean( $package['publisher'] ?? '', 500 ), $origin );
		$metadata = self::put( $metadata, 'published', self::date( $package['publication_date'] ?? '' ), $origin );
		$metadata = self::put( $metadata, 'description', self::plain( $package['description'] ?? '' ), $origin );

		$isbns       = array();
		$doi         = '';
		$identifiers = array();
		$main        = Free_Library_Bibliographic_Identifiers::isbn13( (string) ( $package['isbn'] ?? '' ) );
		if ( null !== $main ) {
			$isbns[] = $main;
		}
		foreach ( $package['identifiers'] ?? array() as $identifier ) {
			$value = self::clean( $identifier['raw'] ?? '', 200 );
			if ( '' === $value ) {
				continue;
			}
			$scheme = strtolower( self::clean( $identifier['type'] ? $identifier['type'] : $identifier['scheme'], 32 ) );
			if ( 'isbn' === $scheme || 0 === stripos( $value, 'urn:isbn:' ) ) {
				$isbn = Free_Library_Bibliographic_Identifiers::isbn13( $value );
				if ( null !== $isbn && ! in_array( $isbn, $isbns, true ) && count( $isbns ) < 10 ) {
					$isbns[] = $isbn;
				}
			}
			if ( '' === $doi ) {
				$doi = (string) Free_Library_Bibliographic_Identifiers::doi( $value );
			}
			if ( count( $identifiers ) < 20 ) {
				$identifiers[] = array(
					'scheme' => $scheme,
					'value'  => $value,
				);
			}
		}
		$metadata = self::put( $metadata, 'isbn', $isbns, $origin );
		$metadata = self::put( $metadata, 'doi', $doi, $origin );
		return self::put( $metadata, 'identifiers', $identifiers, $origin );
	}

	/**
	 * Read a PDF's document information and the identifiers on its first pages.
	 *
	 * @param string        $path   Native path.
	 * @param callable|null $runner Process runner, or null for Poppler.
	 * @return array{state:string,reason_code:string|null,metadata:array<string,mixed>|null}
	 */
	private static function from_pdf( string $path, ?callable $runner ): array {
		$tools = null === $runner ? self::resolve_tools() : array(
			'pdfinfo'   => 'pdfinfo',
			'pdftotext' => 'pdftotext',
		);
		if ( null === $tools ) {
			return self::result( 'analysed', 'pdf_tools_unavailable', array() );
		}
		$runner ??= static function ( array $arguments ): ?array {
			$limit = 'pdftotext' === basename( $arguments[0] ) ? self::MAX_PDF_TEXT_BYTES : 65536;
			return Free_Library_Bounded_Native_Command::run( $arguments, 10000, 65536, $limit, array( 'PATH' => '/usr/bin:/bin' ) );
		};

		$info = $runner( array( $tools['pdfinfo'], '-enc', 'UTF-8', $path ) );
		if ( null === $info ) {
			return self::result( 'failed', 'timed_out' );
		}
		if ( 0 !== $info['exit_code'] ) {
			if ( false !== strpos( $info['stderr'], 'Incorrect password' ) ) {
				return self::result( 'failed', 'encrypted' );
			}
			return self::result( 'failed', false !== strpos( $info['stderr'], "Couldn't open file" ) ? 'read_failed' : 'invalid_file' );
		}

		$fields = self::parse_info( $info['stdout'] );
		// Publishers' systems leave their own markup in titles.
		$title = self::clean( preg_replace( '~</?[a-z][^<>]{0,60}>~i', '', $fields['Title'] ?? '' ), 500 );
		if ( self::is_leftover( $title ) || preg_match( self::JUNK_TITLE, $title ) ) {
			$title = '';
		}
		$authors = array();
		foreach ( explode( ';', $fields['Author'] ?? '' ) as $name ) {
			$name = self::clean( $name, 200 );
			if ( '' !== $name && count( $authors ) < 50 && ! self::is_leftover( $name ) && ! preg_match( self::JUNK_AUTHOR, $name ) && ! preg_match( self::NO_AUTHOR, $name ) ) {
				$authors[] = array( 'name' => $name );
			}
		}
		$metadata = array();
		$metadata = self::put( $metadata, 'title', $title, 'pdf_info' );
		$metadata = self::put( $metadata, 'authors', $authors, 'pdf_info' );
		$metadata = self::put( $metadata, 'description', self::plain( $fields['Subject'] ?? '' ), 'pdf_info' );
		$pages    = $fields['Pages'] ?? '';
		if ( preg_match( '/^[1-9][0-9]{0,8}$/D', $pages ) ) {
			$metadata = self::put( $metadata, 'page_count', (int) $pages, 'pdf_info' );
		}

		// The identifiers are an extra: a file that gives no text keeps the rest.
		$text = $runner( array( $tools['pdftotext'], '-q', '-f', '1', '-l', '5', '-enc', 'UTF-8', $path, '-' ) );
		if ( null !== $text && 0 === $text['exit_code'] ) {
			$found    = Free_Library_Bibliographic_Identifiers::find( $text['stdout'] );
			$metadata = self::put( $metadata, 'isbn', array_slice( $found['isbn'], 0, 10 ), 'pdf_text' );
			$metadata = self::put( $metadata, 'doi', $found['doi'][0] ?? '', 'pdf_text' );
		}
		return self::result( 'analysed', null, self::bounded( $metadata ) );
	}

	/**
	 * Recognise what a program left in a text field: escape codes printed as
	 * text, letters lost to a wrong encoding, or a file name (underscores and no
	 * space).
	 *
	 * @param string $value Cleaned value.
	 * @return bool
	 */
	private static function is_leftover( string $value ): bool {
		return 1 === preg_match( '/\\\\[0-3][0-7]{2}|\x{FFFD}|^\S*_\S*$/u', $value );
	}

	/**
	 * Parse pdfinfo's "Key: value" lines.
	 *
	 * A value may contain line breaks that imitate later lines: the first of a
	 * text field counts, and the last page count, which follows them all.
	 *
	 * @param string $output Standard output of pdfinfo.
	 * @return array<string,string>
	 */
	private static function parse_info( string $output ): array {
		$fields = array();
		foreach ( explode( "\n", $output ) as $line ) {
			if ( preg_match( '/^(Title|Subject|Author|Pages):[ \t]+(.*)$/s', $line, $matches ) && ( 'Pages' === $matches[1] || ! isset( $fields[ $matches[1] ] ) ) ) {
				$fields[ $matches[1] ] = trim( $matches[2] );
			}
		}
		return $fields;
	}

	/**
	 * Find pdfinfo and pdftotext where the previews find pdftoppm.
	 *
	 * @return array{pdfinfo:string,pdftotext:string}|null
	 */
	private static function resolve_tools(): ?array {
		$directories = function_exists( 'proc_open' ) ? Free_Library_PDF_Outline_Extractor::poppler_directories() : null;
		if ( null === $directories ) {
			return null;
		}
		if ( null !== self::$tools ) {
			return self::$tools;
		}
		foreach ( $directories as $directory ) {
			$info = Free_Library_PDF_Outline_Extractor::attest_tool( $directory . '/pdfinfo', 'pdfinfo' );
			$text = null === $info ? null : Free_Library_PDF_Outline_Extractor::attest_tool( $directory . '/pdftotext', 'pdftotext' );
			if ( null !== $info && null !== $text ) {
				self::$tools = array(
					'pdfinfo'   => $info,
					'pdftotext' => $text,
				);
				return self::$tools;
			}
		}
		return null;
	}

	/**
	 * Add a value and its origin, leaving empty values out.
	 *
	 * @param array<string,mixed> $metadata Metadata so far.
	 * @param string              $field    Field name.
	 * @param mixed               $value    Value; an empty string or list is absent.
	 * @param string              $origin   Where the value came from.
	 * @return array<string,mixed>
	 */
	private static function put( array $metadata, string $field, $value, string $origin ): array {
		if ( '' === $value || array() === $value ) {
			return $metadata;
		}
		$metadata[ $field ]            = $value;
		$metadata['origins'][ $field ] = $origin;
		return $metadata;
	}

	/**
	 * Reduce a publication date to YYYY, YYYY-MM or YYYY-MM-DD.
	 *
	 * Calibre writes midnight where the person was as a moment in UTC, so half a
	 * day is added to a moment in UTC to find the day that was meant. For a book
	 * without a date it writes the year 101.
	 *
	 * @param mixed $value Untrusted value.
	 * @return string Empty when no year from 1000 on is found.
	 */
	private static function date( $value ): string {
		if ( 1 !== preg_match( '/^([1-9][0-9]{3})(?:-?(0[1-9]|1[0-2])(?:-?(0[1-9]|[12][0-9]|3[01])(?:[T ]([0-9:.]+)(Z|\+00:?00)?)?)?)?(?![0-9])/', self::clean( $value, 64 ), $parts ) ) {
			return '';
		}
		$date = rtrim( implode( '-', array_slice( $parts, 1, 3 ) ), '-' );
		if ( ! empty( $parts[5] ) && checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] ) ) {
			$date = gmdate( 'Y-m-d', gmmktime( (int) $parts[4] + 12, 0, 0, (int) $parts[2], (int) $parts[3], (int) $parts[1] ) );
		}
		return $date;
	}

	/**
	 * Make one line of valid, bounded text.
	 *
	 * @param mixed $value  Untrusted value.
	 * @param int   $length Most characters kept.
	 * @return string
	 */
	public static function clean( $value, int $length ): string {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$value = substr( $value, 0, $length * 8 );
		if ( 1 !== preg_match( '//u', $value ) ) {
			// Replace bad bytes rather than lose the whole value.
			$value = function_exists( 'mb_scrub' ) ? mb_scrub( $value, 'UTF-8' ) : '';
		}
		$value = trim( (string) preg_replace( '/[\s\x00-\x1F\x7F\x{80}-\x{9F}\x{00A0}\x{FEFF}]+/u', ' ', $value ) );
		return rtrim( mb_substr( $value, 0, $length, 'UTF-8' ) );
	}

	/**
	 * Reduce a description to plain text.
	 *
	 * @param mixed $value Untrusted value, possibly HTML.
	 * @return string
	 */
	private static function plain( $value ): string {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$value = substr( $value, 0, 32000 );
		$value = (string) preg_replace( '~<(script|style)\b.*?(?:</\1\s*>|$)~is', ' ', $value );
		$value = (string) preg_replace( '~<(?:br|/p|/div|/li|/h[1-6])\b[^>]*>~i', ' $0', $value );
		$value = strip_tags( $value ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Script and style bodies are removed above.
		return self::clean( html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' ), 4000 );
	}

	/**
	 * Keep the encoded metadata within its column, dropping the bulkiest fields.
	 *
	 * @param array<string,mixed> $metadata Metadata.
	 * @return array<string,mixed>
	 */
	private static function bounded( array $metadata ): array {
		foreach ( array( 'identifiers', 'description', 'authors' ) as $field ) {
			if ( 'accepted' === Free_Library_Source_Canonical_JSON::encode( $metadata )['state'] ) {
				break;
			}
			unset( $metadata[ $field ], $metadata['origins'][ $field ] );
		}
		return $metadata;
	}

	/**
	 * Build the result envelope.
	 *
	 * @param string                   $state       analysed, unsupported or failed.
	 * @param string|null              $reason_code Finite reason, or null.
	 * @param array<string,mixed>|null $metadata    Metadata of an analysed file.
	 * @return array{state:string,reason_code:string|null,metadata:array<string,mixed>|null}
	 */
	private static function result( string $state, ?string $reason_code, ?array $metadata = null ): array {
		return array(
			'state'       => $state,
			'reason_code' => $reason_code,
			'metadata'    => $metadata,
		);
	}
}

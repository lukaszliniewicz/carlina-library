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
		'Free_Library_Kindle_File'               => __DIR__ . '/class-free-library-kindle-file.php',
		'Free_Library_Person_Name'               => __DIR__ . '/class-free-library-person-name.php',
		'Free_Library_Source_Page_Text'          => __DIR__ . '/class-free-library-source-page-text.php',
		'Free_Library_Source_Page_Excerpt'       => __DIR__ . '/class-free-library-source-page-excerpt.php',
		'Free_Library_Title_Text'                => __DIR__ . '/class-free-library-title-text.php',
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
	/** Formats of a Kindle, which describe a book alike. */
	const KINDLE_FORMATS = array( 'mobi', 'azw3' );
	/** Largest stand-alone OPF read. */
	const MAX_OPF_BYTES = Free_Library_EPUB_Extractor::MAX_XML_BYTES;
	/** Most members an EPUB may list. */
	const MAX_EPUB_MEMBERS = 10000;
	/** First pages of a PDF whose text is read: title, copyright and what follows them. */
	const PDF_TEXT_PAGES = 8;
	/** Most text taken from a PDF. */
	const MAX_PDF_TEXT_BYTES = 1048576;
	/** Most tags kept from a stand-alone OPF, and the longest one. */
	const MAX_TAGS       = 50;
	const MAX_TAG_LENGTH = 100;
	/** Roles a creator may have beside author, by MARC relator code. */
	const CONTRIBUTOR_ROLES = array(
		'trl' => 'translator',
		'edt' => 'editor',
		'nrt' => 'narrator',
	);
	/** Titles that name a document file, a page range or nothing at all. */
	const JUNK_TITLE = '/^(?:(?:untitled|sans titre|ohne titel|sin t[ií]tulo|senza titolo|bez tytu[łl]u|без имени|без названия)[\s_-]*[0-9]*|\(?microsoft (?:word|powerpoint|excel) - .*|.*\.(?:pdf|docx?|odt|rtf|tex|dvi|ps|eps|ai|cdr|indd|indb|fm|p65|pmd|pub|qxd|qxp|wpd|pages|pptx?|xlsx?|txt|html?|epub|djvu)\)?|.*[0-9]\.\.[0-9]+)$/iu';
	/** Languages with a two-letter code, by their three-letter ones (ISO 639-2): a tag has to use the short code. */
	const SHORT_LANGUAGES =
		' aar:aa abk:ab afr:af aka:ak alb:sq amh:am ara:ar arg:an arm:hy asm:as ava:av ave:ae aym:ay aze:az bak:ba bam:bm'
		. ' baq:eu bel:be ben:bn bis:bi bod:bo bos:bs bre:br bul:bg bur:my cat:ca ces:cs cha:ch che:ce chi:zh chu:cu chv:cv'
		. ' cor:kw cos:co cre:cr cym:cy cze:cs dan:da deu:de div:dv dut:nl dzo:dz ell:el eng:en epo:eo est:et eus:eu ewe:ee'
		. ' fao:fo fas:fa fij:fj fin:fi fra:fr fre:fr fry:fy ful:ff geo:ka ger:de gla:gd gle:ga glg:gl glv:gv gre:el grn:gn'
		. ' guj:gu hat:ht hau:ha heb:he her:hz hin:hi hmo:ho hrv:hr hun:hu hye:hy ibo:ig ice:is ido:io iii:ii iku:iu ile:ie'
		. ' ina:ia ind:id ipk:ik isl:is ita:it jav:jv jpn:ja kal:kl kan:kn kas:ks kat:ka kau:kr kaz:kk khm:km kik:ki kin:rw'
		. ' kir:ky kom:kv kon:kg kor:ko kua:kj kur:ku lao:lo lat:la lav:lv lim:li lin:ln lit:lt ltz:lb lub:lu lug:lg mac:mk'
		. ' mah:mh mal:ml mao:mi mar:mr may:ms mkd:mk mlg:mg mlt:mt mon:mn mri:mi msa:ms mya:my nau:na nav:nv nbl:nr nde:nd'
		. ' ndo:ng nep:ne nld:nl nno:nn nob:nb nor:no nya:ny oci:oc oji:oj ori:or orm:om oss:os pan:pa per:fa pli:pi pol:pl'
		. ' por:pt pus:ps que:qu roh:rm ron:ro rum:ro run:rn rus:ru sag:sg san:sa sin:si slk:sk slo:sk slv:sl sme:se smo:sm'
		. ' sna:sn snd:sd som:so sot:st spa:es sqi:sq srd:sc srp:sr ssw:ss sun:su swa:sw swe:sv tah:ty tam:ta tat:tt tel:te'
		. ' tgk:tg tgl:tl tha:th tib:bo tir:ti ton:to tsn:tn tso:ts tuk:tk tur:tr twi:tw uig:ug ukr:uk urd:ur uzb:uz ven:ve'
		. ' vie:vi vol:vo wel:cy wln:wa wol:wo xho:xh yid:yi yor:yo zha:za zho:zh zul:zu';
	/** PDF authors that are an account rather than a person: one word with a digit. */
	const JUNK_AUTHOR = '/^(?=\S*[0-9])\S+$/u';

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
			if ( in_array( $format, self::KINDLE_FORMATS, true ) ) {
				return self::from_kindle( $path );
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
		$metadata  = self::excerpt( $metadata, Free_Library_EPUB_Extractor::read_text( $path ) );
		return self::result( 'analysed', null, self::bounded( $metadata ) );
	}

	/**
	 * Read what a MOBI or AZW3 says of itself.
	 *
	 * The origin is that of an EPUB: the e-book itself. Whether there is a cover is always
	 * said, which tells a file that was read from one of the time when these were not.
	 *
	 * @param string $path Native path.
	 * @return array{state:string,reason_code:string|null,metadata:array<string,mixed>|null}
	 */
	private static function from_kindle( string $path ): array {
		$book = Free_Library_Kindle_File::read( $path );
		if ( null === $book ) {
			return self::result( 'failed', 'invalid_file' );
		}
		if ( $book['protected'] ) {
			return self::result( 'failed', 'encrypted' );
		}
		$metadata = self::put( self::from_package( $book['metadata'], 'epub' ), 'has_cover', null !== $book['cover'], 'epub' );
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
		// Only here: the subjects inside an EPUB are mostly a shop's categories.
		return self::result( 'analysed', null, self::of_package( $package['metadata'], 'opf', $package['subjects'], $package['series'], $package['series_index'] ) );
	}

	/**
	 * The metadata of a description that is a file of its own, or of an audio file.
	 *
	 * @param array<string,mixed> $package Metadata, as the EPUB extractor gives it.
	 * @param string              $origin  Origin recorded for each field.
	 * @param list<string>        $subjects Subjects.
	 * @param string              $series   Name of a series.
	 * @param string              $number   Number in it.
	 * @return array<string,mixed>
	 */
	public static function of_package( array $package, string $origin, array $subjects, string $series, string $number ): array {
		$metadata = self::from_package( $package, $origin );
		$metadata = self::put( $metadata, 'tags', self::tags( $subjects ), $origin );
		$metadata = self::put( $metadata, 'series', self::clean( $series, 500 ), $origin );
		if ( isset( $metadata['series'] ) && preg_match( '/^[0-9]{1,6}(?:\.[0-9]{1,4})?$/D', $number ) ) {
			// Calibre writes whole numbers as "3.0".
			$index    = false === strpos( $number, '.' ) ? $number : rtrim( rtrim( $number, '0' ), '.' );
			$metadata = self::put( $metadata, 'series_index', $index, $origin );
		}
		return self::bounded( $metadata );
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
		$metadata = self::put( $metadata, 'title', self::title( self::clean( $package['title'] ?? '', 500 ) ), $origin );

		$authors      = array();
		$contributors = array();
		foreach ( $package['authors'] ?? array() as $author ) {
			$name = Free_Library_Person_Name::natural( self::clean( $author['name'] ?? '', 200 ) );
			if ( Free_Library_Person_Name::is_nobody( $name ) ) {
				continue;
			}
			// A creator is also a translator or an editor, which is not to be taken for an author.
			$role = strtolower( $author['role'] ?? '' );
			if ( '' === $role || 'aut' === $role ) {
				$authors[] = array( 'name' => $name );
			} else {
				$contributors[] = array(
					'name' => $name,
					'role' => self::CONTRIBUTOR_ROLES[ $role ] ?? 'contributor',
				);
			}
		}
		$metadata = self::put( $metadata, 'authors', array_slice( $authors, 0, 50 ), $origin );
		$metadata = self::put( $metadata, 'contributors', array_slice( $contributors, 0, 50 ), $origin );
		$metadata = self::put( $metadata, 'language', self::language( self::clean( $package['language'] ?? '', 35 ) ), $origin );
		$metadata = self::put( $metadata, 'publisher', self::clean( $package['publisher'] ?? '', 500 ), $origin );
		$metadata = self::put( $metadata, 'published', self::date( $package['publication_date'] ?? '' ), $origin );
		$metadata = self::put( $metadata, 'description', self::mended( self::plain( $package['description'] ?? '' ), $metadata['language'] ?? '' ), $origin );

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
		$title   = self::title( self::clean( preg_replace( '~</?[a-z][^<>]{0,60}>~i', '', $fields['Title'] ?? '' ), 500 ) );
		$authors = array();
		foreach ( explode( ';', $fields['Author'] ?? '' ) as $name ) {
			$name = self::clean( $name, 200 );
			if ( count( $authors ) < 50 && ! Free_Library_Person_Name::is_nobody( $name ) && ! self::is_leftover( $name ) && ! preg_match( self::JUNK_AUTHOR, $name ) ) {
				$authors[] = array( 'name' => Free_Library_Person_Name::natural( $name ) );
			}
		}
		// What the document says of itself is often left over from a template, so its pages are asked first.
		$text      = $runner( array( $tools['pdftotext'], '-q', '-f', '1', '-l', (string) self::PDF_TEXT_PAGES, '-enc', 'UTF-8', $path, '-' ) );
		$page_text = null !== $text && 0 === $text['exit_code'] ? self::valid_utf8( $text['stdout'] ) : '';
		$seen      = Free_Library_Source_Page_Text::fold( $page_text );
		if ( Free_Library_Source_Page_Text::can_check( $seen ) ) {
			if ( '' !== $title && ! Free_Library_Source_Page_Text::shows( $seen, $title ) ) {
				$title = '';
			}
			$authors = array_values( array_filter( $authors, static fn( array $author ): bool => Free_Library_Source_Page_Text::names( $seen, $author['name'] ) ) );
		}
		$metadata = array();
		$metadata = self::put( $metadata, 'title', $title, 'pdf_info' );
		$metadata = self::put( $metadata, 'authors', $authors, 'pdf_info' );
		$metadata = self::put( $metadata, 'description', self::plain( $fields['Subject'] ?? '' ), 'pdf_info' );
		$pages    = $fields['Pages'] ?? '';
		if ( preg_match( '/^[1-9][0-9]{0,8}$/D', $pages ) ) {
			$metadata = self::put( $metadata, 'page_count', (int) $pages, 'pdf_info' );
		}

		// Not the book's date: the grouper knows by these a sidecar that repeats them as one.
		$made = array();
		foreach ( array( 'CreationDate', 'ModDate' ) as $field ) {
			if ( preg_match( '/^\w{3} (\w{3}) +([0-9]{1,2}) [0-9:]+ ([0-9]{4})/', $fields[ $field ] ?? '', $parts ) ) {
				$time = strtotime( "{$parts[2]} {$parts[1]} {$parts[3]} UTC" );
				if ( false !== $time ) {
					$made[] = gmdate( 'Y-m-d', $time );
				}
			}
		}
		$metadata = self::put( $metadata, 'file_dates', array_values( array_unique( $made ) ), 'pdf_info' );

		// What the pages add is an extra: a file that gives no text keeps the rest.
		if ( '' !== $page_text ) {
			$found    = Free_Library_Bibliographic_Identifiers::find( $page_text );
			$metadata = self::put( $metadata, 'isbn', array_slice( $found['isbn'], 0, 10 ), 'pdf_text' );
			$metadata = self::put( $metadata, 'doi', $found['doi'][0] ?? '', 'pdf_text' );
			$metadata = self::put( $metadata, 'language', Free_Library_Source_Page_Text::language( $page_text ), 'pdf_text' );
			$metadata = self::put( $metadata, 'published', Free_Library_Source_Page_Text::year( $page_text, (int) gmdate( 'Y' ) + 1 ), 'pdf_text' );
			$metadata = self::excerpt( $metadata, $page_text );
		}
		return self::result( 'analysed', null, self::bounded( $metadata ) );
	}

	/**
	 * Keep the excerpt of the first pages that a check run reads. It has no
	 * origin, as nothing is filled in from it.
	 *
	 * @param array<string,mixed> $metadata Metadata so far.
	 * @param string              $text     Text of the first pages.
	 * @return array<string,mixed>
	 */
	private static function excerpt( array $metadata, string $text ): array {
		$pages = Free_Library_Source_Page_Excerpt::of( $text );
		if ( '' !== $pages ) {
			$metadata['pages'] = $pages;
		}
		return $metadata;
	}

	/**
	 * Drop a title that a program left behind, and cut what was added to one.
	 *
	 * @param string $title Cleaned title.
	 * @return string Empty when it is no title.
	 */
	private static function title( string $title ): string {
		$title = Free_Library_Title_Text::tidy( $title );
		return self::is_leftover( $title ) || preg_match( self::JUNK_TITLE, $title ) ? '' : $title;
	}

	/**
	 * Replace bytes that are not UTF-8, which would empty every pattern match.
	 *
	 * @param string $text Any bytes.
	 * @return string
	 */
	private static function valid_utf8( string $text ): string {
		if ( 1 === preg_match( '//u', $text ) ) {
			return $text;
		}
		return function_exists( 'mb_scrub' ) ? (string) mb_scrub( $text, 'UTF-8' ) : '';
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
			if ( preg_match( '/^(Title|Subject|Author|CreationDate|ModDate|Pages):[ \t]+(.*)$/s', $line, $matches ) && ( ! in_array( $matches[1], array( 'Title', 'Subject', 'Author' ), true ) || ! isset( $fields[ $matches[1] ] ) ) ) {
				$fields[ $matches[1] ] = trim( $matches[2] );
			}
		}
		return $fields;
	}

	/** Whether PDFs can be read on this server. */
	public static function has_pdf_tools(): bool {
		return null !== self::resolve_tools();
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
	 * Write a language as the catalogue does: "eng" and "en_US" as "en" and "en-US".
	 *
	 * @param string $language Language as the file names it.
	 * @return string Empty when it names none.
	 */
	public static function language( string $language ): string {
		$tag = free_library_normalize_language_code( $language, 'und' );
		if ( preg_match( '/^([a-z]{3})(?=-|$)/', $tag, $long ) && preg_match( '/ ' . $long[1] . ':([a-z]{2})/', self::SHORT_LANGUAGES, $short ) ) {
			$tag = $short[1] . substr( $tag, 3 );
		}
		return 'und' === $tag ? '' : $tag;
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
	 * Make tags of subjects. The catalogue keeps them as one text with commas between.
	 *
	 * @param list<string> $subjects Untrusted subjects.
	 * @return list<string> Each once, whatever its case.
	 */
	private static function tags( array $subjects ): array {
		$tags = array();
		foreach ( $subjects as $subject ) {
			$tag = self::clean( str_replace( ',', ' ', $subject ), self::MAX_TAG_LENGTH );
			if ( '' !== $tag ) {
				$tags[ mb_strtolower( $tag, 'UTF-8' ) ] ??= $tag;
			}
		}
		return array_values( array_slice( $tags, 0, self::MAX_TAGS ) );
	}

	/**
	 * Reduce a description to plain text.
	 *
	 * @param mixed $value Untrusted value, possibly HTML.
	 * @return string
	 */
	public static function plain( $value ): string {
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
	 * Put back the punctuation that an e-book lost before it came here.
	 *
	 * Some publishers' files hold U+FFFD where an apostrophe, a quotation mark or a
	 * dash was. In an English text its surroundings mostly tell which one, and only
	 * what they tell is put back: the letter of a name stays lost.
	 *
	 * @param string $text     Plain text.
	 * @param string $language Language of the book, or an empty string.
	 */
	public static function mended( string $text, string $language ): string {
		$lost    = '\x{FFFD}';
		$english = '' === $language ? 1 === preg_match( '/\bthe\b.*\band\b|\band\b.*\bthe\b/isu', $text ) : 1 === preg_match( '/^en\b/i', $language );
		if ( ! $english || 1 !== preg_match( "/{$lost}/u", $text ) ) {
			return $text;
		}
		return (string) preg_replace(
			array(
				// "naïve" is the one common word that looks like "they've".
				"/(?<=\pL)(?<!\bna){$lost}(?=(?:s|t|d|m|re|ve|ll)\b)/iu",
				"/(?<=\s){$lost}(?=\s)/u",
				"/(?<![\pL\pN]){$lost}(?=[\pL\pN])([^{$lost}]{1,300})(?<=[\pL\pN.,!?]){$lost}(?![\pL\pN])/u",
				"/(?<=\pL){$lost}$/u",
			),
			array( '’', '–', '“$1”', '…' ),
			$text
		);
	}

	/**
	 * Keep the encoded metadata within its column, dropping the bulkiest fields.
	 *
	 * @param array<string,mixed> $metadata Metadata.
	 * @return array<string,mixed>
	 */
	private static function bounded( array $metadata ): array {
		foreach ( array( 'pages', 'identifiers', 'tags', 'description', 'contributors', 'authors' ) as $field ) {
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

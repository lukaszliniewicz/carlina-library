<?php
/**
 * Bounded advisory metadata, navigation and cover extraction for validated EPUBs.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Bibliographic_Identifiers', false ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-bibliographic-identifiers.php';
}

/**
 * Reads presentation metadata and one safe cover image from a previously
 * validated EPUB archive. Extraction is advisory: callers keep a valid EPUB
 * even when package metadata is incomplete or a cover cannot be used.
 *
 * @phpstan-type EpubWarning array{code:string,message:string,context?:array<array-key,mixed>}
 * @phpstan-type TocWarning array{code:string,message:string}
 * @phpstan-type StoredCover array{id:string,path:string,url:string}
 * @phpstan-type Metadata array{title:string,authors:list<array{name:string,role:string,file_as?:string}>,language:string,isbn:string,identifiers:list<array{raw:string,canonical:string,type:string,scheme:string}>,publisher:string,publication_date:string,description:string,package_version:string,unique_identifier:string,provenance:array{source:'epub-opf',package_path:string,format:''|'epub2'|'epub3',confidence:array<string,'missing'|'opf'>},cover:StoredCover|null}
 * @phpstan-type TocEntry array{label:string,target:array{type:'epub',href:string}|null,children:list<array<string,mixed>>}
 * @phpstan-type TocResult array{status:'complete'|'partial'|'unavailable',source_kind:''|'epub3_nav'|'epub2_ncx',entries:list<TocEntry>,warnings:list<TocWarning>}
 * @phpstan-type InternalTocResult array{status:'complete'|'partial'|'unavailable',source_kind:'epub3_nav'|'epub2_ncx',entries:list<TocEntry>,warnings:list<TocWarning>,declared:bool}
 * @phpstan-type ExtractResult array{status:'complete'|'partial'|'unavailable',metadata:Metadata,warnings:list<EpubWarning>,cover:StoredCover|null,toc:TocResult}
 * @phpstan-type ZipEntry array{index:int,stat:array<string,mixed>}
 * @phpstan-type EntryMap array<array-key,ZipEntry>
 * @phpstan-type ManifestItem array{id:string,href:string,path:string|null,media_type:string,properties:list<string>}
 * @phpstan-type Manifest array<string,ManifestItem>
 * @phpstan-type ImageDescriptor array{extension:string,mime:string}
 */
final class Free_Library_EPUB_Extractor {
	const CONTAINER_NS    = 'urn:oasis:names:tc:opendocument:xmlns:container';
	const OPF_NS          = 'http://www.idpf.org/2007/opf';
	const EPUB_OPS_NS     = 'http://www.idpf.org/2007/ops';
	const DC_NS           = 'http://purl.org/dc/elements/1.1/';
	const MAX_XML_BYTES   = 2097152; // 2 MiB per XML resource.
	const MAX_COVER_BYTES = 20971520; // 20 MiB before image verification.
	// A full raster decode happens only after these bounds pass. Keep the
	// defaults modest: true-colour decoding can otherwise allocate far more
	// memory than the compressed cover resource occupies.
	const DEFAULT_MAX_COVER_WIDTH  = 4096;
	const DEFAULT_MAX_COVER_HEIGHT = 4096;
	const DEFAULT_MAX_COVER_PIXELS = 12000000;
	const MAX_COVER_DIMENSION_HARD = 8192;
	const MAX_COVER_PIXELS_HARD    = 16000000;
	/** Documents of the reading order whose text is read, whatever it says. */
	const TEXT_FIRST_DOCUMENTS = 9;
	/** Characters kept of each of them. */
	const TEXT_CHARACTERS = 2500;
	/** A later document is kept only below this length, and only if it names the edition. */
	const TEXT_LATE_CHARACTERS = 6000;
	/** Most documents looked at, and most bytes read of them all. */
	const TEXT_MAX_DOCUMENTS = 200;
	const TEXT_MAX_BYTES     = 8388608;

	/**
	 * Extract EPUB 2/3 metadata and a single local, public temporary cover.
	 *
	 * This method intentionally never returns WP_Error. A validated archive
	 * remains uploadable when extraction is unavailable or only partial.
	 *
	 * @param mixed $path Expected validated local EPUB path.
	 * @param mixed $storage Optional storage driver, primarily for tests.
	 * @return ExtractResult
	 */
	public static function extract( $path, $storage = null ) {
		$warnings = array();
		$metadata = self::empty_metadata();
		$result   = array(
			'status'   => 'unavailable',
			'metadata' => $metadata,
			'warnings' => $warnings,
			'cover'    => null,
			'toc'      => array(
				'status'      => 'unavailable',
				'source_kind' => '',
				'entries'     => array(),
				'warnings'    => array(),
			),
		);

		if ( ! class_exists( 'ZipArchive' ) ) {
			self::warning( $warnings, 'epub_extractor_unavailable', 'EPUB extraction requires the ZipArchive extension.' );
			return self::finish( $result, $metadata, $warnings );
		}
		if ( ! class_exists( 'DOMDocument' ) ) {
			self::warning( $warnings, 'xml_parser_unavailable', 'EPUB extraction requires the DOM XML extension.' );
			return self::finish( $result, $metadata, $warnings );
		}
		if ( ! is_string( $path ) || '' === $path || ! is_file( $path ) || ! is_readable( $path ) ) {
			self::warning( $warnings, 'epub_not_readable', 'The validated EPUB path could not be read.' );
			return self::finish( $result, $metadata, $warnings );
		}

		$zip    = new ZipArchive();
		$opened = $zip->open( $path, ZipArchive::CHECKCONS );
		if ( true !== $opened ) {
			self::warning( $warnings, 'epub_archive_unavailable', 'The EPUB archive could not be opened for extraction.' );
			return self::finish( $result, $metadata, $warnings );
		}

		try {
			$entries = self::entry_map( $zip );
			$package = self::open_package( $zip, $entries, $warnings );
			if ( ! $package ) {
				return self::finish( $result, $metadata, $warnings );
			}
			list( $opf, $opf_path ) = $package;

			$metadata      = self::metadata_from_package( $opf, $opf_path, $warnings );
			$manifest      = self::manifest_from_package( $opf, $opf_path, $warnings );
			$toc           = self::extract_toc( $zip, $entries, $opf, $opf_path, $manifest );
			$result['toc'] = $toc;
			foreach ( $toc['warnings'] as $toc_warning ) {
				$warnings[] = $toc_warning;
			}
			$encrypted = self::encrypted_resources( $zip, $entries, $warnings );
			$cover     = self::discover_cover( $zip, $entries, $opf, $opf_path, $manifest, $encrypted, $storage, $warnings );
			if ( $cover ) {
				$metadata['cover'] = $cover;
			} else {
				self::warning( $warnings, 'cover_unavailable', 'No safe raster cover image could be extracted from the EPUB.' );
			}

			$result['status'] = 'complete';
			return self::finish( $result, $metadata, $warnings, $cover );
		} finally {
			$zip->close();
		}
	}

	/**
	 * Read the bytes of the first usable package-declared cover, storing nothing.
	 *
	 * @param string $path Local EPUB path.
	 * @return array{bytes:string,mime:string,extension:string}|null Null without a safe cover.
	 */
	public static function read_cover( $path ) {
		if ( ! class_exists( 'ZipArchive' ) || ! class_exists( 'DOMDocument' ) ) {
			return null;
		}
		$zip = new ZipArchive();
		if ( true !== $zip->open( $path, ZipArchive::CHECKCONS ) ) {
			return null;
		}
		try {
			$warnings = array();
			$entries  = self::entry_map( $zip );
			$package  = self::open_package( $zip, $entries, $warnings );
			if ( ! $package ) {
				return null;
			}
			list( $opf, $opf_path ) = $package;
			$manifest               = self::manifest_from_package( $opf, $opf_path, $warnings );
			$candidates             = self::cover_candidates( $zip, $entries, $opf, $opf_path, $manifest, $warnings );
			$encrypted              = self::encrypted_resources( $zip, $entries, $warnings );
			foreach ( self::checked_covers( $zip, $entries, $candidates, $encrypted, $warnings ) as $cover ) {
				return $cover;
			}
			return null;
		} finally {
			$zip->close();
		}
	}

	/**
	 * The text of the opening of a book, and of a later copyright or colophon page.
	 *
	 * The documents are read as markup to be taken off, not as XML, so that no
	 * entity is ever expanded and a damaged one costs only itself.
	 *
	 * @param string $path Local EPUB path.
	 * @return string Lines of text; empty when nothing can be read.
	 */
	public static function read_text( $path ): string {
		if ( ! class_exists( 'ZipArchive' ) || ! class_exists( 'DOMDocument' ) ) {
			return '';
		}
		$zip = new ZipArchive();
		if ( true !== $zip->open( $path, ZipArchive::CHECKCONS ) ) {
			return '';
		}
		try {
			$warnings = array();
			$entries  = self::entry_map( $zip );
			$package  = self::open_package( $zip, $entries, $warnings );
			if ( ! $package ) {
				return '';
			}
			list( $opf, $opf_path ) = $package;
			$documents              = self::spine_paths( $opf, self::manifest_from_package( $opf, $opf_path, $warnings ) );
			$encrypted              = self::encrypted_resources( $zip, $entries, $warnings );
			$texts                  = array();
			$bytes                  = 0;
			foreach ( array_slice( $documents, 0, self::TEXT_MAX_DOCUMENTS ) as $position => $document ) {
				$size = (int) ( $entries[ $document ]['stat']['size'] ?? 0 );
				if ( isset( $encrypted[ $document ] ) || $bytes + $size > self::TEXT_MAX_BYTES ) {
					continue;
				}
				$content = self::read_entry( $zip, $entries, $document, self::MAX_XML_BYTES, $warnings, 'text' );
				if ( null === $content ) {
					continue;
				}
				$bytes  += strlen( $content );
				$text    = self::visible_text( $content );
				$length  = mb_strlen( $text, 'UTF-8' );
				$late    = $position >= self::TEXT_FIRST_DOCUMENTS;
				$telling = $late && $length < self::TEXT_LATE_CHARACTERS && 1 === preg_match( '/ISBN|©|copyright/iu', $text );
				if ( ! $late || $telling ) {
					$texts[] = $late ? $text : mb_substr( $text, 0, self::TEXT_CHARACTERS, 'UTF-8' );
				}
			}
			return implode( "\n", $texts );
		} finally {
			$zip->close();
		}
	}

	/**
	 * Archive paths of the documents in reading order.
	 *
	 * @param DOMDocument $opf      Package.
	 * @param Manifest    $manifest Its resources.
	 * @return list<string>
	 */
	private static function spine_paths( $opf, $manifest ): array {
		$paths = array();
		foreach ( self::elements( $opf ) as $element ) {
			if ( self::OPF_NS === (string) $element->namespaceURI && 'itemref' === self::local_name( $element ) ) {
				$path = $manifest[ self::collapse_whitespace( $element->getAttribute( 'idref' ) ) ]['path'] ?? null;
				if ( null !== $path ) {
					$paths[] = $path;
				}
			}
		}
		return $paths;
	}

	/**
	 * What a page of XHTML shows, one block to a line.
	 *
	 * @param string $markup Document.
	 * @return string Empty when it is not UTF-8.
	 */
	private static function visible_text( string $markup ): string {
		$markup = (string) preg_replace( '~<(?:head|script|style)\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*?/>~i', ' ', $markup );
		$markup = (string) preg_replace( '~<(head|script|style)\b.*?(?:</\1\s*>|$)~is', ' ', $markup );
		$markup = (string) preg_replace( '~\s+~', ' ', $markup );
		$markup = (string) preg_replace( '~<(?:br\b|/p\b|/div\b|/li\b|/h[1-6]\b|/tr\b)[^>]*>~i', "$0\n", $markup );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Script and style bodies are removed above.
		$text = html_entity_decode( strip_tags( $markup ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return 1 === preg_match( '//u', $text ) ? trim( (string) preg_replace( '~[ \t]*\n\s*~', "\n", $text ) ) : '';
	}

	/**
	 * Locate and parse the package document of an open archive.
	 *
	 * @param ZipArchive        $zip Open EPUB archive.
	 * @param EntryMap          $entries Indexed ZIP entries.
	 * @param list<EpubWarning> $warnings Warning list to update.
	 * @return array{0:DOMDocument,1:string}|null The package and its archive path.
	 */
	private static function open_package( $zip, $entries, &$warnings ) {
		self::mimetype_compatibility_warnings( $zip, $entries, $warnings );
		$container_path = 'META-INF/container.xml';
		if ( ! isset( $entries[ $container_path ] ) ) {
			$container_path = self::case_insensitive_entry_path( $entries, $container_path );
			if ( $container_path ) {
				self::warning( $warnings, 'container_path_case_fallback', 'The EPUB container path has non-standard casing; it was read using a case-insensitive fallback.', array( 'path' => $container_path ) );
			}
		}
		if ( ! $container_path || ! isset( $entries[ $container_path ] ) ) {
			self::warning( $warnings, 'container_missing', 'The EPUB container file is unavailable.' );
			return null;
		}

		$container_xml = self::read_entry( $zip, $entries, $container_path, self::MAX_XML_BYTES, $warnings, 'container' );
		$container     = self::parse_xml( $container_xml, $warnings, 'container' );
		if ( ! $container || self::CONTAINER_NS !== (string) $container->documentElement->namespaceURI || 'container' !== strtolower( (string) $container->documentElement->localName ) ) {
			if ( $container ) {
				self::warning( $warnings, 'container_namespace_invalid', 'The EPUB container does not use the required container namespace.' );
			}
			return null;
		}

		$rootfiles = array();
		foreach ( self::elements( $container ) as $element ) {
			if ( self::CONTAINER_NS !== (string) $element->namespaceURI || 'rootfile' !== strtolower( (string) $element->localName ) ) {
				continue;
			}
			$full_path  = trim( (string) $element->getAttribute( 'full-path' ) );
			$media_type = strtolower( trim( (string) $element->getAttribute( 'media-type' ) ) );
			if ( '' !== $full_path ) {
				$rootfiles[] = array(
					'full_path'  => $full_path,
					'media_type' => $media_type,
				);
			}
		}
		$normative_rootfiles = array_values(
			array_filter(
				$rootfiles,
				/**
				 * Filter for the normative EPUB package media type.
				 *
				 * @param array{full_path:string,media_type:string} $rootfile Declared package rootfile.
				 * @return bool
				 */
				static function ( $rootfile ) {
					return 'application/oebps-package+xml' === $rootfile['media_type'];
				}
			)
		);
		if ( empty( $normative_rootfiles ) ) {
			if ( empty( $rootfiles ) ) {
				self::warning( $warnings, 'container_rootfile_missing', 'The EPUB container does not declare a package document.' );
				return null;
			}
			self::warning( $warnings, 'container_rootfile_media_type_missing', 'The EPUB container has no normative package media type; using its first declared rootfile.' );
			$normative_rootfiles = $rootfiles;
		}
		if ( count( $normative_rootfiles ) > 1 ) {
			self::warning( $warnings, 'multiple_rootfiles', 'The EPUB declares multiple package documents; the first usable package document was selected.' );
		}

		$opf      = null;
		$opf_path = '';
		foreach ( $normative_rootfiles as $rootfile ) {
			$candidate_path = self::resolve_archive_path( '', $rootfile['full_path'] );
			if ( ! $candidate_path || ! isset( $entries[ $candidate_path ] ) ) {
				self::warning( $warnings, 'rootfile_unavailable', 'A declared EPUB package document is unavailable or uses an unsafe path.', array( 'path' => $rootfile['full_path'] ) );
				continue;
			}
			$opf_xml       = self::read_entry( $zip, $entries, $candidate_path, self::MAX_XML_BYTES, $warnings, 'package' );
			$candidate_opf = self::parse_xml( $opf_xml, $warnings, 'package' );
			if ( ! $candidate_opf || self::OPF_NS !== (string) $candidate_opf->documentElement->namespaceURI || 'package' !== strtolower( (string) $candidate_opf->documentElement->localName ) ) {
				if ( $candidate_opf ) {
					self::warning( $warnings, 'package_namespace_invalid', 'An EPUB package document does not use the required OPF namespace.', array( 'path' => $candidate_path ) );
				}
				continue;
			}
			$opf      = $candidate_opf;
			$opf_path = $candidate_path;
			break;
		}
		if ( ! $opf ) {
			self::warning( $warnings, 'package_unavailable', 'No usable EPUB package document was found.' );
			return null;
		}

		return array( $opf, $opf_path );
	}

	/**
	 * Read a stand-alone OPF package document, such as Calibre's metadata.opf.
	 *
	 * @param string $xml Package document, at most MAX_XML_BYTES long.
	 * @return array{metadata:Metadata,series:string,series_index:string,subjects:list<string>}|null Null when it is not a usable package.
	 */
	public static function read_package( $xml ) {
		$warnings = array();
		if ( ! class_exists( 'DOMDocument' ) || strlen( $xml ) > self::MAX_XML_BYTES ) {
			return null;
		}
		$opf = self::parse_xml( $xml, $warnings, 'package' );
		if ( ! $opf || self::OPF_NS !== (string) $opf->documentElement->namespaceURI || 'package' !== strtolower( (string) $opf->documentElement->localName ) ) {
			return null;
		}
		$calibre = array(
			'calibre:series'       => '',
			'calibre:series_index' => '',
		);
		$subjects = array();
		foreach ( self::elements( $opf ) as $element ) {
			if ( self::DC_NS === (string) $element->namespaceURI && 'subject' === self::local_name( $element ) ) {
				$subjects[] = self::text( $element );
			}
			$name = 'meta' === self::local_name( $element ) ? $element->getAttribute( 'name' ) : '';
			if ( isset( $calibre[ $name ] ) && '' === $calibre[ $name ] ) {
				$calibre[ $name ] = self::collapse_whitespace( $element->getAttribute( 'content' ) );
			}
		}
		return array(
			'metadata'     => self::metadata_from_package( $opf, '', $warnings ),
			'series'       => $calibre['calibre:series'],
			'series_index' => $calibre['calibre:series_index'],
			'subjects'     => $subjects,
		);
	}

	/** Return the empty metadata envelope used before package parsing.
	 *
	 * @return Metadata
	 */
	private static function empty_metadata() {
		return array(
			'title'             => '',
			'authors'           => array(),
			'language'          => '',
			'isbn'              => '',
			'identifiers'       => array(),
			'publisher'         => '',
			'publication_date'  => '',
			'description'       => '',
			'package_version'   => '',
			'unique_identifier' => '',
			'provenance'        => array(
				'source'       => 'epub-opf',
				'package_path' => '',
				'format'       => '',
				'confidence'   => array(),
			),
			'cover'             => null,
		);
	}

	/** Complete the service-owned extraction result and its warning status.
	 *
	 * @param ExtractResult     $result Result assembled by extract().
	 * @param Metadata          $metadata Parsed metadata.
	 * @param list<EpubWarning> $warnings Extraction warnings.
	 * @param StoredCover|null  $cover Stored cover preview, if available.
	 * @return ExtractResult
	 */
	private static function finish( $result, $metadata, $warnings, $cover = null ) {
		$result['metadata'] = $metadata;
		$result['warnings'] = $warnings;
		$result['cover']    = $cover;
		if ( 'unavailable' !== $result['status'] ) {
			$result['status'] = empty( $warnings ) ? 'complete' : 'partial';
		}
		return $result;
	}

	/** Append one structured extraction warning.
	 *
	 * @param list<EpubWarning>      $warnings Warning list to update.
	 * @param mixed                  $code Warning code, converted to a string.
	 * @param mixed                  $message Warning message, converted to a string.
	 * @param array<array-key,mixed> $context Optional warning context.
	 * @return void
	 */
	private static function warning( &$warnings, $code, $message, $context = array() ) {
		$warning = array(
			'code'    => (string) $code,
			'message' => (string) $message,
		);
		if ( ! empty( $context ) ) {
			$warning['context'] = $context;
		}
		$warnings[] = $warning;
	}

	/** Index ZIP entries by their stored names.
	 *
	 * @param ZipArchive $zip Open EPUB archive.
	 * @return EntryMap
	 */
	private static function entry_map( $zip ) {
		$entries = array();
		for ( $index = 0; $index < (int) $zip->numFiles; $index++ ) {
			$stat = $zip->statIndex( $index, ZipArchive::FL_UNCHANGED );
			if ( ! is_array( $stat ) || empty( $stat['name'] ) ) {
				continue;
			}
			$entries[ (string) $stat['name'] ] = array(
				'index' => $index,
				'stat'  => $stat,
			);
		}
		return $entries;
	}

	/**
	 * Surface non-normative but validator-compatible mimetype packaging.
	 *
	 * @param ZipArchive        $zip Open EPUB archive.
	 * @param EntryMap          $entries Indexed ZIP entries.
	 * @param list<EpubWarning> $warnings Warning list to update.
	 * @return void
	 */
	private static function mimetype_compatibility_warnings( $zip, $entries, &$warnings ) {
		if ( ! isset( $entries['mimetype'] ) ) {
			return;
		}
		$entry = $entries['mimetype'];
		if ( 0 !== (int) $entry['index'] ) {
			self::warning( $warnings, 'mimetype_not_first', 'The EPUB mimetype entry is not the first ZIP member.' );
		}
		if ( 0 !== (int) ( $entry['stat']['comp_method'] ?? -1 ) ) {
			self::warning( $warnings, 'mimetype_compressed', 'The EPUB mimetype entry is compressed.' );
		}
		$size = max( 0, (int) ( $entry['stat']['size'] ?? 0 ) );
		if ( $size > 1024 ) {
			return;
		}
		$content = $zip->getFromIndex( $entry['index'], 1024, ZipArchive::FL_UNCHANGED );
		if ( is_string( $content ) && 'application/epub+zip' === trim( $content ) && 'application/epub+zip' !== $content ) {
			self::warning( $warnings, 'mimetype_whitespace', 'The EPUB mimetype entry contains leading or trailing whitespace.' );
		}
	}

	/**
	 * Only the required container location may use this compatibility fallback.
	 *
	 * @param EntryMap $entries Indexed ZIP entries.
	 * @param string   $expected_path Expected container path.
	 * @return array-key|null
	 */
	private static function case_insensitive_entry_path( $entries, $expected_path ) {
		foreach ( $entries as $path => $entry ) {
			if ( 0 === strcasecmp( (string) $path, (string) $expected_path ) ) {
				return $path;
			}
		}
		return null;
	}

	/** Read one archive member after its stored-size check.
	 *
	 * @param ZipArchive        $zip Open EPUB archive.
	 * @param EntryMap          $entries Indexed ZIP entries.
	 * @param array-key         $path Archive member key.
	 * @param int               $limit Maximum bytes to read.
	 * @param list<EpubWarning> $warnings Warning list to update.
	 * @param string            $purpose Warning purpose prefix.
	 * @return string|null
	 */
	private static function read_entry( $zip, $entries, $path, $limit, &$warnings, $purpose ) {
		if ( ! isset( $entries[ $path ] ) ) {
			self::warning( $warnings, $purpose . '_missing', 'An EPUB resource required for extraction is missing.', array( 'path' => $path ) );
			return null;
		}
		$size = (int) ( $entries[ $path ]['stat']['size'] ?? 0 );
		if ( $size < 0 || $size > $limit ) {
			self::warning(
				$warnings,
				$purpose . '_too_large',
				'An EPUB resource exceeds the extraction byte limit.',
				array(
					'path'          => $path,
					'maximum_bytes' => $limit,
				)
			);
			return null;
		}
		$content = $zip->getFromIndex( $entries[ $path ]['index'], $limit, ZipArchive::FL_UNCHANGED );
		if ( ! is_string( $content ) || strlen( $content ) > $limit ) {
			self::warning( $warnings, $purpose . '_unreadable', 'An EPUB resource could not be read safely.', array( 'path' => $path ) );
			return null;
		}
		return $content;
	}

	/**
	 * Parse XML with no entity substitution, DTD loading, or network access.
	 *
	 * @param mixed             $xml XML resource content.
	 * @param list<EpubWarning> $warnings Warning list to update.
	 * @param string            $purpose Warning purpose prefix.
	 * @return DOMDocument|null
	 */
	private static function parse_xml( $xml, &$warnings, $purpose ) {
		if ( ! is_string( $xml ) || '' === $xml ) {
			self::warning( $warnings, $purpose . '_xml_missing', 'An EPUB XML resource is empty or unavailable.' );
			return null;
		}
		if ( false !== stripos( $xml, '<!ENTITY' ) ) {
			self::warning( $warnings, $purpose . '_xml_entity_forbidden', 'An EPUB XML resource declares an entity and was not parsed.' );
			return null;
		}
		$previous                     = libxml_use_internal_errors( true );
		$document                     = new DOMDocument();
		$document->resolveExternals   = false;
		$document->substituteEntities = false;
		// Deliberately omit LIBXML_DTDLOAD and LIBXML_NOENT. LIBXML_NONET blocks
		// remote access even for a harmless external XHTML DOCTYPE declaration.
		$loaded = $document->loadXML( $xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_COMPACT );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );
		if ( ! $loaded || ! $document->documentElement ) {
			self::warning( $warnings, $purpose . '_xml_invalid', 'An EPUB XML resource is malformed.' );
			return null;
		}
		// The byte pre-check above cannot see a UTF-16 document; the parsed
		// doctype can, and an internal entity would still expand in textContent.
		if ( $document->doctype && $document->doctype->entities->length > 0 ) {
			self::warning( $warnings, $purpose . '_xml_entity_forbidden', 'An EPUB XML resource declares an entity and was not parsed.' );
			return null;
		}
		return $document;
	}

	/** Collect a document or element and its descendant elements.
	 *
	 * @param DOMDocument|DOMElement|null $document_or_element XML node container.
	 * @return list<DOMElement>
	 */
	private static function elements( $document_or_element ) {
		$elements = array();
		if ( ! $document_or_element ) {
			return $elements;
		}
		if ( $document_or_element instanceof DOMDocument && $document_or_element->documentElement ) {
			$elements[] = $document_or_element->documentElement;
		}
		if ( $document_or_element instanceof DOMElement ) {
			$elements[] = $document_or_element;
		}
		foreach ( $document_or_element->getElementsByTagName( '*' ) as $element ) {
			$elements[] = $element;
		}
		return $elements;
	}

	/** Return a lower-case local element name with its node-name fallback.
	 *
	 * @param DOMElement $element XML element.
	 * @return string
	 */
	private static function local_name( $element ) {
		$name = $element->localName;
		return strtolower( (string) ( $name ? $name : $element->nodeName ) );
	}

	/** Return normalized text content for one XML element.
	 *
	 * @param DOMElement $element XML element.
	 * @return string
	 */
	private static function text( $element ) {
		return self::collapse_whitespace( (string) $element->textContent );
	}

	/** Collapse runs of whitespace and trim the resulting string.
	 *
	 * @param mixed $value Value to normalize.
	 * @return string
	 */
	private static function collapse_whitespace( $value ) {
		return trim( preg_replace( '/\s+/u', ' ', (string) $value ) );
	}

	/** Read an OPF attribute through the supported namespace spellings.
	 *
	 * @param DOMElement $element XML element.
	 * @param string     $name Local attribute name.
	 * @return string
	 */
	private static function opf_attribute( $element, $name ) {
		$value = $element->getAttributeNS( self::OPF_NS, $name );
		if ( '' === $value ) {
			$value = $element->getAttribute( 'opf:' . $name );
		}
		if ( '' === $value ) {
			$value = $element->getAttribute( $name );
		}
		return self::collapse_whitespace( $value );
	}

	/** Build bibliographic metadata and provenance from an OPF document.
	 *
	 * @param DOMDocument       $opf Parsed OPF document.
	 * @param string            $opf_path Archive path of the OPF document.
	 * @param list<EpubWarning> $warnings Warning list to update.
	 * @return Metadata
	 */
	private static function metadata_from_package( $opf, $opf_path, &$warnings ) {
		$metadata                               = self::empty_metadata();
		$package                                = $opf->documentElement;
		$metadata['package_version']            = self::collapse_whitespace( $package->getAttribute( 'version' ) );
		$metadata['provenance']['package_path'] = $opf_path;
		$metadata['provenance']['format']       = 0 === strpos( $metadata['package_version'], '3' ) ? 'epub3' : 'epub2';
		$unique_identifier_id                   = self::collapse_whitespace( $package->getAttribute( 'unique-identifier' ) );

		$dc          = array();
		$refinements = array();
		foreach ( self::elements( $opf ) as $element ) {
			if ( self::DC_NS === (string) $element->namespaceURI ) {
				$name = self::local_name( $element );
				if ( ! isset( $dc[ $name ] ) ) {
					$dc[ $name ] = array();
				}
				$dc[ $name ][] = $element;
				continue;
			}
			if ( 'meta' !== self::local_name( $element ) ) {
				continue;
			}
			$refines  = self::collapse_whitespace( $element->getAttribute( 'refines' ) );
			$property = strtolower( self::collapse_whitespace( $element->getAttribute( 'property' ) ) );
			if ( '' === $refines || '#' !== $refines[0] || '' === $property ) {
				continue;
			}
			$id = substr( $refines, 1 );
			if ( '' === $id ) {
				continue;
			}
			if ( ! isset( $refinements[ $id ] ) ) {
				$refinements[ $id ] = array();
			}
			$refinements[ $id ][ $property ][] = array(
				'value'  => self::text( $element ),
				'scheme' => strtolower( self::collapse_whitespace( $element->getAttribute( 'scheme' ) ) ),
			);
		}

		$metadata['title']            = self::first_dc_text( $dc, 'title' );
		$metadata['language']         = self::first_dc_text( $dc, 'language' );
		$metadata['publisher']        = self::first_dc_text( $dc, 'publisher' );
		$metadata['publication_date'] = self::first_dc_text( $dc, 'date' );
		$metadata['description']      = self::first_dc_text( $dc, 'description' );

		foreach ( $dc['creator'] ?? array() as $creator ) {
			$name = self::text( $creator );
			if ( '' === $name ) {
				continue;
			}
			$id      = self::collapse_whitespace( $creator->getAttribute( 'id' ) );
			$role    = self::opf_attribute( $creator, 'role' );
			$file_as = self::opf_attribute( $creator, 'file-as' );
			if ( $id && isset( $refinements[ $id ]['role'][0]['value'] ) ) {
				$role = $refinements[ $id ]['role'][0]['value'];
			}
			if ( $id && isset( $refinements[ $id ]['file-as'][0]['value'] ) ) {
				$file_as = $refinements[ $id ]['file-as'][0]['value'];
			}
			$author = array(
				'name' => $name,
				'role' => $role,
			);
			if ( '' !== $file_as ) {
				$author['file_as'] = $file_as;
			}
			$metadata['authors'][] = $author;
		}

		$isbn_candidates = array(
			'unique'   => array(),
			'explicit' => array(),
			'urn'      => array(),
			'bare'     => array(),
		);
		foreach ( $dc['identifier'] ?? array() as $identifier ) {
			$raw = self::text( $identifier );
			if ( '' === $raw ) {
				continue;
			}
			$id     = self::collapse_whitespace( $identifier->getAttribute( 'id' ) );
			$scheme = self::opf_attribute( $identifier, 'scheme' );
			$type   = '';
			if ( $id && isset( $refinements[ $id ]['identifier-type'][0] ) ) {
				$type_refinement = $refinements[ $id ]['identifier-type'][0];
				$type            = self::identifier_type( $type_refinement['value'], $type_refinement['scheme'] );
			}
			if ( '' === $type && '' !== $scheme ) {
				$type = self::identifier_type( $scheme, $scheme );
			}
			$canonical                 = self::canonical_identifier( $raw );
			$metadata['identifiers'][] = array(
				'raw'       => $raw,
				'canonical' => $canonical,
				'type'      => $type,
				'scheme'    => $scheme,
			);
			$is_unique_identifier      = $id && $id === $unique_identifier_id;
			if ( $is_unique_identifier ) {
				$metadata['unique_identifier'] = $raw;
			}

			$candidate = array(
				'raw'       => $raw,
				'canonical' => self::isbn_candidate( $raw ),
				'type'      => $type,
				'scheme'    => $scheme,
			);
			if ( $is_unique_identifier && self::looks_like_isbn_candidate( $candidate['canonical'] ) ) {
				$isbn_candidates['unique'][] = $candidate;
			} elseif ( self::is_explicit_isbn( $type, $scheme ) ) {
				$isbn_candidates['explicit'][] = $candidate;
			} elseif ( 0 === stripos( $raw, 'urn:isbn:' ) ) {
				$isbn_candidates['urn'][] = $candidate;
			} else {
				$isbn_candidates['bare'][] = $candidate;
			}
		}
		foreach ( array( 'unique', 'explicit', 'urn', 'bare' ) as $priority ) {
			foreach ( $isbn_candidates[ $priority ] as $candidate ) {
				if ( Free_Library_Bibliographic_Identifiers::valid_isbn( $candidate['canonical'] ) ) {
					$metadata['isbn'] = $candidate['canonical'];
					break 2;
				}
				if ( in_array( $priority, array( 'unique', 'explicit' ), true ) ) {
					self::warning( $warnings, 'invalid_isbn_checksum', 'An ISBN candidate does not have a valid ISBN checksum or ISBN-13 prefix.', array( 'raw' => $candidate['raw'] ) );
				}
			}
		}

		foreach ( array( 'title', 'language', 'publisher', 'publication_date', 'description', 'package_version', 'unique_identifier' ) as $field ) {
			if ( '' === $metadata[ $field ] ) {
				self::warning( $warnings, 'missing_' . $field, 'The EPUB package does not provide ' . str_replace( '_', ' ', $field ) . '.' );
			}
		}
		if ( empty( $metadata['authors'] ) ) {
			self::warning( $warnings, 'missing_authors', 'The EPUB package does not provide a creator.' );
		}
		if ( empty( $metadata['identifiers'] ) ) {
			self::warning( $warnings, 'missing_identifiers', 'The EPUB package does not provide an identifier.' );
		}
		if ( '' === $metadata['isbn'] ) {
			self::warning( $warnings, 'missing_isbn', 'No valid ISBN was found in the EPUB package metadata.' );
		}

		foreach ( array( 'title', 'authors', 'language', 'isbn', 'publisher', 'publication_date', 'description' ) as $field ) {
			$metadata['provenance']['confidence'][ $field ] = empty( $metadata[ $field ] ) ? 'missing' : 'opf';
		}
		return $metadata;
	}

	/** Return the first non-empty Dublin Core value for a field.
	 *
	 * @param array<string,list<DOMElement>> $dc Dublin Core elements by name.
	 * @param string                         $name Dublin Core field name.
	 * @return string
	 */
	private static function first_dc_text( $dc, $name ) {
		foreach ( $dc[ $name ] ?? array() as $element ) {
			$value = self::text( $element );
			if ( '' !== $value ) {
				return $value;
			}
		}
		return '';
	}

	/** Normalize identifier type and scheme information.
	 *
	 * @param string $value Identifier type value.
	 * @param string $scheme Identifier scheme.
	 * @return string
	 */
	private static function identifier_type( $value, $scheme ) {
		$value  = strtolower( self::collapse_whitespace( $value ) );
		$scheme = strtolower( self::collapse_whitespace( $scheme ) );
		if ( false !== strpos( $value, 'isbn' ) || false !== strpos( $scheme, 'isbn' ) ) {
			return 'isbn';
		}
		if ( false !== strpos( $scheme, 'onix' ) && in_array( $value, array( '02', '15' ), true ) ) {
			return 'isbn';
		}
		return $value;
	}

	/** Remove whitespace and hyphens from an identifier.
	 *
	 * @param string $raw Raw identifier text.
	 * @return string
	 */
	private static function canonical_identifier( $raw ) {
		return preg_replace( '/[\s-]+/u', '', self::collapse_whitespace( $raw ) );
	}

	/** Normalize an ISBN candidate, including its URN prefix.
	 *
	 * @param string $raw Raw identifier text.
	 * @return string
	 */
	private static function isbn_candidate( $raw ) {
		$raw = self::collapse_whitespace( $raw );
		if ( 0 === stripos( $raw, 'urn:isbn:' ) ) {
			$raw = substr( $raw, 9 );
		}
		return preg_replace( '/[\s-]+/u', '', $raw );
	}

	/** Determine whether an identifier explicitly declares an ISBN scheme.
	 *
	 * @param string $type Normalized identifier type.
	 * @param string $scheme Identifier scheme.
	 * @return bool
	 */
	private static function is_explicit_isbn( $type, $scheme ) {
		return 'isbn' === strtolower( (string) $type ) || false !== strpos( strtolower( (string) $scheme ), 'isbn' );
	}

	/** Check whether a normalized value has an ISBN candidate form.
	 *
	 * @param string $isbn Normalized candidate.
	 * @return bool
	 */
	private static function looks_like_isbn_candidate( $isbn ) {
		return (bool) preg_match( '/^(?:\d{9}[\dX]|(?:978|979)\d{10})$/i', (string) $isbn );
	}

	/** Build the package manifest keyed by each non-empty item identifier.
	 *
	 * @param DOMDocument       $opf Parsed OPF document.
	 * @param string            $opf_path Archive path of the OPF document.
	 * @param list<EpubWarning> $warnings Warning list to update.
	 * @return Manifest
	 */
	private static function manifest_from_package( $opf, $opf_path, &$warnings ) {
		$items = array();
		foreach ( self::elements( $opf ) as $element ) {
			if ( self::OPF_NS !== (string) $element->namespaceURI || 'item' !== self::local_name( $element ) ) {
				continue;
			}
			$id = self::collapse_whitespace( $element->getAttribute( 'id' ) );
			if ( '' === $id ) {
				continue;
			}
			$href = self::collapse_whitespace( $element->getAttribute( 'href' ) );
			$path = self::resolve_archive_path( dirname( $opf_path ), $href );
			if ( '' !== $href && ! $path ) {
				self::warning(
					$warnings,
					'unsafe_resource_reference',
					'An EPUB manifest resource uses an unsafe or non-local URI.',
					array(
						'href' => $href,
						'id'   => $id,
					)
				);
			}
			$items[ $id ] = array(
				'id'         => $id,
				'href'       => $href,
				'path'       => $path,
				'media_type' => strtolower( self::collapse_whitespace( $element->getAttribute( 'media-type' ) ) ),
				'properties' => preg_split( '/\s+/', strtolower( self::collapse_whitespace( $element->getAttribute( 'properties' ) ) ), -1, PREG_SPLIT_NO_EMPTY ),
			);
		}
		if ( empty( $items ) ) {
			self::warning( $warnings, 'manifest_missing', 'The EPUB package does not provide usable manifest resources.' );
		}
		return $items;
	}

	/** Index archive paths declared as encrypted by the package.
	 *
	 * @param ZipArchive        $zip Open EPUB archive.
	 * @param EntryMap          $entries Indexed ZIP entries.
	 * @param list<EpubWarning> $warnings Warning list to update.
	 * @return array<string,true>
	 */
	private static function encrypted_resources( $zip, $entries, &$warnings ) {
		if ( ! isset( $entries['META-INF/encryption.xml'] ) ) {
			return array();
		}
		$xml      = self::read_entry( $zip, $entries, 'META-INF/encryption.xml', self::MAX_XML_BYTES, $warnings, 'encryption' );
		$document = self::parse_xml( $xml, $warnings, 'encryption' );
		if ( ! $document ) {
			return array();
		}
		$encrypted = array();
		foreach ( self::elements( $document ) as $element ) {
			if ( 'cipherreference' !== self::local_name( $element ) ) {
				continue;
			}
			$uri = self::collapse_whitespace( $element->getAttribute( 'URI' ) );
			if ( '' === $uri ) {
				continue;
			}
			$root_path = self::resolve_archive_path( '', $uri );
			if ( $root_path ) {
				$encrypted[ $root_path ] = true;
			}
			$meta_inf_path = self::resolve_archive_path( 'META-INF', $uri );
			if ( $meta_inf_path ) {
				$encrypted[ $meta_inf_path ] = true;
			}
		}
		return $encrypted;
	}

	/**
	 * Extract a bounded, path-safe EPUB navigation tree. EPUB3 navigation is
	 * preferred when it has at least one usable entry; a declared but broken
	 * EPUB3 nav falls back to a usable EPUB2 NCX.
	 *
	 * @param ZipArchive  $zip Open EPUB archive.
	 * @param EntryMap    $entries Indexed ZIP entries.
	 * @param DOMDocument $opf Parsed OPF document.
	 * @param string      $opf_path Archive path of the OPF document.
	 * @param Manifest    $manifest Package manifest.
	 * @return TocResult
	 */
	private static function extract_toc( $zip, $entries, $opf, $opf_path, $manifest ) {
		$epub3 = self::extract_epub3_toc( $zip, $entries, $manifest, $opf_path );
		if ( ! empty( $epub3['entries'] ) ) {
			$epub3['status']      = empty( $epub3['warnings'] ) ? 'complete' : 'partial';
			$epub3['source_kind'] = 'epub3_nav';
			unset( $epub3['declared'] );
			return $epub3;
		}

		$epub2 = self::extract_epub2_toc( $zip, $entries, $opf, $opf_path, $manifest );
		if ( ! empty( $epub2['entries'] ) ) {
			foreach ( $epub3['warnings'] as $warning ) {
				if ( count( $epub2['warnings'] ) >= 64 ) {
					break;
				}
				$epub2['warnings'][] = $warning;
			}
			if ( ! empty( $epub3['declared'] ) ) {
				self::toc_warning( $epub2['warnings'], 'epub3_nav_unusable', 'The declared EPUB3 navigation was unusable; the EPUB2 NCX was selected.' );
			}
			$epub2['status']      = empty( $epub2['warnings'] ) ? 'complete' : 'partial';
			$epub2['source_kind'] = 'epub2_ncx';
			unset( $epub2['declared'] );
			return $epub2;
		}

		$warnings = array_slice( array_merge( $epub3['warnings'], $epub2['warnings'] ), 0, 64 );
		if ( ! empty( $epub3['declared'] ) || ! empty( $epub2['declared'] ) ) {
			self::toc_warning( $warnings, 'toc_navigation_unusable', 'No usable EPUB navigation entries were found.' );
		}
		return array(
			'status'      => 'unavailable',
			'source_kind' => '',
			'entries'     => array(),
			'warnings'    => $warnings,
		);
	}

	/** Extract a declared EPUB3 navigation document when it has usable entries.
	 *
	 * @param ZipArchive $zip Open EPUB archive.
	 * @param EntryMap   $entries Indexed ZIP entries.
	 * @param Manifest   $manifest Package manifest.
	 * @param string     $opf_path Archive path of the OPF document.
	 * @return InternalTocResult
	 */
	private static function extract_epub3_toc( $zip, $entries, $manifest, $opf_path ) {
		$nav_items = array();
		foreach ( $manifest as $item ) {
			if ( 'application/xhtml+xml' === $item['media_type'] && in_array( 'nav', $item['properties'], true ) ) {
				$nav_items[] = $item;
			}
		}
		$result = array(
			'status'      => 'unavailable',
			'source_kind' => 'epub3_nav',
			'entries'     => array(),
			'warnings'    => array(),
			'declared'    => ! empty( $nav_items ),
		);
		if ( empty( $nav_items ) ) {
			return $result;
		}
		if ( count( $nav_items ) > 1 ) {
			self::toc_warning( $result['warnings'], 'multiple_epub3_nav', 'Multiple EPUB3 navigation documents were declared; the first usable TOC was selected.' );
		}
		foreach ( $nav_items as $nav_item ) {
			if ( empty( $nav_item['path'] ) || ! isset( $entries[ $nav_item['path'] ] ) ) {
				self::toc_warning( $result['warnings'], 'epub3_nav_missing', 'An EPUB3 navigation document is missing.' );
				continue;
			}
			$xml      = self::read_entry( $zip, $entries, $nav_item['path'], self::MAX_XML_BYTES, $result['warnings'], 'toc_nav' );
			$document = self::parse_xml( $xml, $result['warnings'], 'toc_nav' );
			if ( ! $document ) {
				continue;
			}
			$candidates = array();
			foreach ( self::elements( $document ) as $element ) {
				if ( 'nav' !== self::local_name( $element ) ) {
					continue;
				}
				$types = self::tokenized_attribute( $element, 'type', self::EPUB_OPS_NS );
				if ( in_array( 'toc', $types, true ) ) {
					$candidates[] = $element;
				}
			}
			if ( empty( $candidates ) ) {
				self::toc_warning( $result['warnings'], 'epub3_toc_nav_missing', 'The EPUB3 navigation document has no nav[type=\'toc\'] element.' );
				continue;
			}
			if ( count( $candidates ) > 1 ) {
				self::toc_warning( $result['warnings'], 'multiple_epub3_toc_nav', 'Multiple EPUB3 TOC nav elements were declared; the first usable one was selected.' );
			}
			foreach ( $candidates as $candidate ) {
				$ol = self::first_direct_child( $candidate, 'ol' );
				if ( ! $ol ) {
					self::toc_warning( $result['warnings'], 'epub3_toc_list_missing', 'The EPUB3 TOC nav has no direct ordered list.' );
					continue;
				}
				$node_count     = 0;
				$entries_result = self::parse_epub3_list( $ol, $nav_item['path'], $manifest, $opf_path, $result['warnings'], 1, $node_count );
				if ( ! empty( $entries_result ) ) {
					$result['entries'] = $entries_result;
					return $result;
				}
				self::toc_warning( $result['warnings'], 'epub3_toc_empty', 'The EPUB3 TOC nav has no usable entries.' );
			}
		}
		return $result;
	}

	/** Parse one bounded EPUB3 ordered-list subtree.
	 *
	 * @param DOMElement       $ol Ordered list element.
	 * @param string           $nav_path Archive path of the navigation document.
	 * @param Manifest         $manifest Package manifest.
	 * @param string           $opf_path Archive path of the OPF document.
	 * @param list<TocWarning> $warnings TOC warnings to update.
	 * @param int              $depth Current nesting depth.
	 * @param int              $node_count TOC node counter to update.
	 * @return list<TocEntry>
	 */
	private static function parse_epub3_list( $ol, $nav_path, $manifest, $opf_path, &$warnings, $depth, &$node_count ) {
		if ( $depth > 8 ) {
			self::toc_warning( $warnings, 'toc_depth_limit', 'The EPUB3 TOC exceeds the maximum depth.' );
			return array();
		}
		$entries = array();
		foreach ( self::direct_children( $ol, 'li' ) as $li ) {
			if ( $node_count >= 512 ) {
				self::toc_warning( $warnings, 'toc_node_limit', 'The EPUB3 TOC exceeds the maximum node count.' );
				break;
			}
			++$node_count;
			$label_node  = null;
			$target_node = null;
			foreach ( self::direct_children( $li ) as $child ) {
				$name = self::local_name( $child );
				if ( in_array( $name, array( 'a', 'span' ), true ) ) {
					$label_node  = $child;
					$target_node = 'a' === $name ? $child : null;
					break;
				}
			}
			$children = array();
			$child_ol = self::first_direct_child( $li, 'ol' );
			if ( $child_ol ) {
				$children = self::parse_epub3_list( $child_ol, $nav_path, $manifest, $opf_path, $warnings, $depth + 1, $node_count );
			}
			if ( ! $label_node ) {
				self::toc_warning( $warnings, 'epub3_entry_label_missing', 'An EPUB3 TOC entry has no direct anchor or group label.' );
				if ( ! empty( $children ) ) {
					$entries = array_merge( $entries, $children );
				} continue;
			}
			$label = self::navigation_label( $label_node );
			if ( '' === $label ) {
				self::toc_warning( $warnings, 'epub3_entry_label_empty', 'An EPUB3 TOC entry has no usable label.' );
				if ( ! empty( $children ) ) {
					$entries = array_merge( $entries, $children );
				} continue;
			}
			$target = null;
			if ( $target_node ) {
				$href = self::toc_href_from_reference( $nav_path, $target_node->getAttribute( 'href' ), $manifest, $opf_path );
				if ( is_wp_error( $href ) ) {
					self::toc_warning( $warnings, 'epub3_entry_target_invalid', 'An EPUB3 TOC target was unsafe or did not map to XHTML content.' );
					if ( ! empty( $children ) ) {
						$entries = array_merge( $entries, $children );
					} continue;
				}
				$target = array(
					'type' => 'epub',
					'href' => $href,
				);
			}
			$entries[] = array(
				'label'    => $label,
				'target'   => $target,
				'children' => $children,
			);
		}
		return $entries;
	}

	/** Extract the package's EPUB2 NCX navigation when it is usable.
	 *
	 * @param ZipArchive  $zip Open EPUB archive.
	 * @param EntryMap    $entries Indexed ZIP entries.
	 * @param DOMDocument $opf Parsed OPF document.
	 * @param string      $opf_path Archive path of the OPF document.
	 * @param Manifest    $manifest Package manifest.
	 * @return InternalTocResult
	 */
	private static function extract_epub2_toc( $zip, $entries, $opf, $opf_path, $manifest ) {
		$ncx          = null;
		$spine_toc    = self::first_direct_child( $opf->documentElement, 'spine' );
		$spine_toc_id = $spine_toc ? self::collapse_whitespace( $spine_toc->getAttribute( 'toc' ) ) : '';
		if ( $spine_toc_id && isset( $manifest[ $spine_toc_id ] ) && 'application/x-dtbncx+xml' === $manifest[ $spine_toc_id ]['media_type'] ) {
			$ncx = $manifest[ $spine_toc_id ];
		}
		if ( ! $ncx ) {
			foreach ( $manifest as $item ) {
				if ( 'application/x-dtbncx+xml' === $item['media_type'] ) {
								$ncx = $item;
								break;
				}
			}
		}
		$result = array(
			'status'      => 'unavailable',
			'source_kind' => 'epub2_ncx',
			'entries'     => array(),
			'warnings'    => array(),
			'declared'    => (bool) $ncx,
		);
		if ( ! $ncx ) {
			return $result;
		}
		if ( empty( $ncx['path'] ) || ! isset( $entries[ $ncx['path'] ] ) ) {
			self::toc_warning( $result['warnings'], 'epub2_ncx_missing', 'The declared EPUB2 NCX is missing.' );
			return $result;
		}
		$xml      = self::read_entry( $zip, $entries, $ncx['path'], self::MAX_XML_BYTES, $result['warnings'], 'toc_ncx' );
		$document = self::parse_xml( $xml, $result['warnings'], 'toc_ncx' );
		if ( ! $document ) {
			return $result;
		}
		$nav_map = null;
		foreach ( self::elements( $document ) as $element ) {
			if ( 'navmap' === self::local_name( $element ) ) {
				$nav_map = $element;
				break;
			}
		}
		if ( ! $nav_map ) {
			self::toc_warning( $result['warnings'], 'epub2_navmap_missing', 'The EPUB2 NCX has no navMap.' );
			return $result;
		}
		$node_count        = 0;
		$result['entries'] = self::parse_ncx_points( $nav_map, $ncx['path'], $manifest, $opf_path, $result['warnings'], 1, $node_count );
		return $result;
	}

	/** Parse one bounded EPUB2 NCX navigation subtree.
	 *
	 * @param DOMElement       $parent NCX navigation element.
	 * @param string           $ncx_path Archive path of the NCX document.
	 * @param Manifest         $manifest Package manifest.
	 * @param string           $opf_path Archive path of the OPF document.
	 * @param list<TocWarning> $warnings TOC warnings to update.
	 * @param int              $depth Current nesting depth.
	 * @param int              $node_count TOC node counter to update.
	 * @return list<TocEntry>
	 */
	private static function parse_ncx_points( $parent, $ncx_path, $manifest, $opf_path, &$warnings, $depth, &$node_count ) {
		if ( $depth > 8 ) {
			self::toc_warning( $warnings, 'toc_depth_limit', 'The EPUB2 NCX exceeds the maximum depth.' );
			return array();
		}
		$entries = array();
		foreach ( self::direct_children( $parent, 'navpoint' ) as $point ) {
			if ( $node_count >= 512 ) {
				self::toc_warning( $warnings, 'toc_node_limit', 'The EPUB2 NCX exceeds the maximum node count.' );
				break;
			}
			++$node_count;
			$label     = '';
			$nav_label = self::first_direct_child( $point, 'navlabel' );
			$text      = $nav_label ? self::first_direct_child( $nav_label, 'text' ) : null;
			if ( $text ) {
				$label = self::navigation_label( $text );
			}
			$content  = self::first_direct_child( $point, 'content' );
			$children = self::parse_ncx_points( $point, $ncx_path, $manifest, $opf_path, $warnings, $depth + 1, $node_count );
			if ( '' === $label || ! $content ) {
				self::toc_warning( $warnings, 'epub2_entry_invalid', 'An EPUB2 NCX navPoint has no usable label or content target.' );
				if ( ! empty( $children ) ) {
					$entries = array_merge( $entries, $children );
				} continue;
			}
			$href = self::toc_href_from_reference( $ncx_path, $content->getAttribute( 'src' ), $manifest, $opf_path );
			if ( is_wp_error( $href ) ) {
				self::toc_warning( $warnings, 'epub2_entry_target_invalid', 'An EPUB2 NCX target was unsafe or did not map to XHTML content.' );
				if ( ! empty( $children ) ) {
					$entries = array_merge( $entries, $children );
				} continue;
			}
			$entries[] = array(
				'label'    => $label,
				'target'   => array(
					'type' => 'epub',
					'href' => $href,
				),
				'children' => $children,
			);
		}
		return $entries;
	}

	/** Read an XML attribute as normalized lower-case tokens.
	 *
	 * @param DOMElement $element XML element.
	 * @param string     $local_name Local attribute name.
	 * @param string     $namespace Optional attribute namespace.
	 * @return list<string>
	 */
	private static function tokenized_attribute( $element, $local_name, $namespace = '' ) {
		$value = '';
		if ( $namespace ) {
			$value = (string) $element->getAttributeNS( $namespace, $local_name );
		}
		if ( '' === $value ) {
			$value = (string) $element->getAttribute( 'epub:' . $local_name );
		}
		if ( '' === $value ) {
			$value = (string) $element->getAttribute( $local_name );
		}
		return preg_split( '/\s+/', strtolower( self::collapse_whitespace( $value ) ), -1, PREG_SPLIT_NO_EMPTY );
	}

	/** Return a normalized TOC label, using image alt text as a fallback.
	 *
	 * @param DOMElement $element TOC label element.
	 * @return string
	 */
	private static function navigation_label( $element ) {
		$label = self::collapse_whitespace( (string) $element->textContent );
		if ( '' === $label ) {
			foreach ( self::elements( $element ) as $descendant ) {
				if ( 'img' === self::local_name( $descendant ) && '' !== self::collapse_whitespace( $descendant->getAttribute( 'alt' ) ) ) {
					$label = self::collapse_whitespace( $descendant->getAttribute( 'alt' ) );
					break;
				}
			}
		}
		return $label;
	}

	/** Map a navigation reference to a safe package-relative content href.
	 *
	 * @param string   $base_path Archive path of the navigation document.
	 * @param mixed    $reference Raw href or src attribute value.
	 * @param Manifest $manifest Package manifest.
	 * @param string   $opf_path Archive path of the OPF document.
	 * @return string|WP_Error
	 */
	private static function toc_href_from_reference( $base_path, $reference, $manifest, $opf_path ) {
		$reference = trim( (string) $reference );
		if ( '' === $reference || false !== strpos( $reference, "\0" ) || false !== strpos( $reference, '\\' ) || preg_match( '/^[A-Za-z][A-Za-z0-9+.-]*:/', $reference ) || 0 === strpos( $reference, '/' ) || 0 === strpos( $reference, '//' ) ) {
			return self::error( 'unsafe', 'unsafe' );
		}
		$fragment = '';
		$query    = '';
		$hash     = strpos( $reference, '#' );
		if ( false !== $hash ) {
			$fragment  = substr( $reference, $hash + 1 );
			$reference = substr( $reference, 0, $hash );
		}
		$query_position = strpos( $reference, '?' );
		if ( false !== $query_position ) {
			$query     = substr( $reference, $query_position + 1 );
			$reference = substr( $reference, 0, $query_position );
		}
		$decoded = rawurldecode( $reference );
		if ( '' === $decoded || false !== strpos( $decoded, "\0" ) || false !== strpos( $decoded, '\\' ) ) {
			return self::error( 'unsafe', 'unsafe' );
		}
		$parts = array();
		foreach ( explode( '/', dirname( $base_path ) . '/' . $decoded ) as $part ) {
			if ( '' === $part || '.' === $part ) {
				continue;
			}
			if ( '..' === $part ) {
				if ( empty( $parts ) ) {
					return self::error( 'unsafe', 'unsafe' );
				} array_pop( $parts );
				continue;
			}
			$parts[] = $part;
		}
		$path        = implode( '/', $parts );
		$mapped_item = null;
		foreach ( $manifest as $item ) {
			if ( (string) ( $item['path'] ?? '' ) === $path && in_array( $item['media_type'], array( 'application/xhtml+xml', 'text/html', 'application/html+xml' ), true ) ) {
				$mapped_item = $item;
				break;
			}
		}
		if ( ! $mapped_item ) {
			return self::error( 'unmapped', 'unmapped' );
		}
		foreach ( array( $query, $fragment ) as $suffix ) {
			if ( false !== strpbrk( (string) $suffix, "\r\n\0" ) ) {
				return self::error( 'unsafe', 'unsafe' );
			}
		}
		$manifest_path = self::relative_package_path( $opf_path, (string) ( $mapped_item['path'] ?? '' ) );
		if ( ! $manifest_path ) {
			return self::error( 'unmapped', 'unmapped' );
		}
		$result = $manifest_path . ( '' !== $query ? '?' . $query : '' ) . ( '' !== $fragment ? '#' . $fragment : '' );
		return strlen( $result ) <= 2048 ? $result : self::error( 'too_long', 'too_long' );
	}

	/**
	 * Return a content manifest path relative to the OPF package directory.
	 *
	 * @param string $opf_path Archive path of the OPF document.
	 * @param string $resource_path Archive path of the content resource.
	 * @return string|null
	 */
	private static function relative_package_path( $opf_path, $resource_path ) {
		$base           = trim( dirname( (string) $opf_path ), '/' );
		$base_parts     = ( '' === $base || '.' === $base ) ? array() : explode( '/', $base );
		$resource_parts = array_values(
			array_filter(
				explode( '/', trim( (string) $resource_path, '/' ) ),
				/**
				 * Keep non-empty path components.
				 *
				 * @param string $part Path component from explode().
				 * @return bool
				 */
				static function ( $part ) {
					return '' !== $part;
				}
			)
		);
		$common = 0;
		$limit  = min( count( $base_parts ), count( $resource_parts ) );
		while ( $common < $limit && $base_parts[ $common ] === $resource_parts[ $common ] ) {
			++$common;
		}
		$relative = array_fill( 0, count( $base_parts ) - $common, '..' );
		$relative = array_merge( $relative, array_slice( $resource_parts, $common ) );
		return empty( $relative ) ? null : implode( '/', $relative );
	}

	/** Return direct element children, optionally filtered by local name.
	 *
	 * @param DOMElement $element Parent XML element.
	 * @param string     $name Optional lower-case local name.
	 * @return list<DOMElement>
	 */
	private static function direct_children( $element, $name = '' ) {
		$children = array();
		foreach ( $element->childNodes as $child ) {
			if ( $child instanceof DOMElement && ( '' === $name || self::local_name( $child ) === $name ) ) {
				$children[] = $child;
			}
		}
		return $children;
	}

	/** Return the first matching direct element child, if present.
	 *
	 * @param DOMElement $element Parent XML element.
	 * @param string     $name Lower-case local name.
	 * @return DOMElement|null
	 */
	private static function first_direct_child( $element, $name ) {
		$children = self::direct_children( $element, $name );
		return $children[0] ?? null;
	}

	/** Append a TOC warning while respecting the established warning limit.
	 *
	 * @param list<TocWarning> $warnings TOC warnings to update.
	 * @param mixed            $code Warning code, converted to a string.
	 * @param mixed            $message Warning message, converted to a string.
	 * @return void
	 */
	private static function toc_warning( &$warnings, $code, $message ) {
		if ( count( $warnings ) >= 64 ) {
			return;
		}
		$warnings[] = array(
			'code'    => (string) $code,
			'message' => (string) $message,
		);
	}

	/** Create the existing TOC target mapping error.
	 *
	 * @param string $code Error code suffix.
	 * @param string $message Error message.
	 * @return WP_Error
	 */
	private static function error( $code, $message ) {
		return new WP_Error( 'toc_' . $code, $message, array( 'status' => 400 ) );
	}

	/** Find and store the first usable package-declared cover candidate.
	 *
	 * @param ZipArchive         $zip Open EPUB archive.
	 * @param EntryMap           $entries Indexed ZIP entries.
	 * @param DOMDocument        $opf Parsed OPF document.
	 * @param string             $opf_path Archive path of the OPF document.
	 * @param Manifest           $manifest Package manifest.
	 * @param array<string,true> $encrypted Encrypted archive paths.
	 * @param mixed              $storage Optional storage driver.
	 * @param list<EpubWarning>  $warnings Warning list to update.
	 * @return StoredCover|null
	 */
	private static function discover_cover( $zip, $entries, $opf, $opf_path, $manifest, $encrypted, $storage, &$warnings ) {
		$candidates = self::cover_candidates( $zip, $entries, $opf, $opf_path, $manifest, $warnings );
		// A caller may pass a driver that cannot store (a dummy object suppresses
		// covers): decide once, so no candidate is read or decoded for nothing.
		$storage = self::usable_cover_storage( $storage );
		if ( null === $storage ) {
			if ( ! empty( $candidates ) ) {
				self::warning( $warnings, 'cover_storage_unavailable', 'The EPUB cover was found but preview storage is unavailable.' );
			}
			return null;
		}
		foreach ( self::checked_covers( $zip, $entries, $candidates, $encrypted, $warnings ) as $cover ) {
			$preview = self::store_cover( $cover['bytes'], $cover, $storage, $warnings );
			if ( $preview ) {
				return $preview;
			}
		}
		return null;
	}

	/** List the images the package declares or names as its cover, best first.
	 *
	 * @param ZipArchive        $zip Open EPUB archive.
	 * @param EntryMap          $entries Indexed ZIP entries.
	 * @param DOMDocument       $opf Parsed OPF document.
	 * @param string            $opf_path Archive path of the OPF document.
	 * @param Manifest          $manifest Package manifest.
	 * @param list<EpubWarning> $warnings Warning list to update.
	 * @return list<array{path:string|null,source:string}>
	 */
	private static function cover_candidates( $zip, $entries, $opf, $opf_path, $manifest, &$warnings ) {
		$candidates = array();
		foreach ( $manifest as $item ) {
			if ( in_array( 'cover-image', $item['properties'], true ) ) {
				$candidates[] = array(
					'path'   => $item['path'],
					'source' => 'epub3-cover-image',
				);
			}
		}
		foreach ( self::elements( $opf ) as $element ) {
			if ( 'meta' !== self::local_name( $element ) || 'cover' !== strtolower( self::collapse_whitespace( $element->getAttribute( 'name' ) ) ) ) {
				continue;
			}
			$id = self::collapse_whitespace( $element->getAttribute( 'content' ) );
			if ( isset( $manifest[ $id ] ) ) {
				$candidates[] = array(
					'path'   => $manifest[ $id ]['path'],
					'source' => 'epub2-meta-cover',
				);
			} else {
				self::warning( $warnings, 'cover_manifest_item_missing', 'The EPUB cover metadata points to a missing manifest item.', array( 'id' => $id ) );
			}
		}
		foreach ( self::elements( $opf ) as $element ) {
			if ( self::OPF_NS !== (string) $element->namespaceURI || 'reference' !== self::local_name( $element ) ) {
				continue;
			}
			$types = preg_split( '/\s+/', strtolower( self::collapse_whitespace( $element->getAttribute( 'type' ) ) ), -1, PREG_SPLIT_NO_EMPTY );
			if ( ! in_array( 'cover', $types, true ) ) {
				continue;
			}
			$guide_path  = self::resolve_archive_path( dirname( $opf_path ), self::collapse_whitespace( $element->getAttribute( 'href' ) ) );
			$guide_cover = self::guide_cover_image( $zip, $entries, $guide_path, $warnings );
			if ( $guide_cover ) {
				$candidates[] = array(
					'path'   => $guide_cover,
					'source' => 'epub2-guide-cover',
				);
			}
		}
		foreach ( $manifest as $item ) {
			if ( ! self::looks_like_cover_filename( $item['path'] ) ) {
				continue;
			}
			$candidates[] = array(
				'path'   => $item['path'],
				'source' => 'cover-filename-heuristic',
			);
		}

		return $candidates;
	}

	/** Yield each candidate whose bytes are a safe raster image.
	 *
	 * @param ZipArchive                                  $zip Open EPUB archive.
	 * @param EntryMap                                    $entries Indexed ZIP entries.
	 * @param list<array{path:string|null,source:string}> $candidates Candidates, best first.
	 * @param array<string,true>                          $encrypted Encrypted archive paths.
	 * @param list<EpubWarning>                           $warnings Warning list to update.
	 * @return Generator<int,array{bytes:string,extension:string,mime:string}>
	 */
	private static function checked_covers( $zip, $entries, $candidates, $encrypted, &$warnings ) {
		$seen = array();
		foreach ( $candidates as $candidate ) {
			$path = $candidate['path'];
			if ( ! $path || isset( $seen[ $path ] ) ) {
				continue;
			}
			$seen[ $path ] = true;
			if ( isset( $encrypted[ $path ] ) ) {
				self::warning( $warnings, 'encrypted_cover_resource', 'An EPUB cover resource is encrypted and cannot be previewed.', array( 'path' => $path ) );
				continue;
			}
			$bytes = self::read_entry( $zip, $entries, $path, self::MAX_COVER_BYTES, $warnings, 'cover' );
			if ( null === $bytes ) {
				continue;
			}
			$image_error = '';
			$image       = self::raster_image( $bytes, $image_error );
			if ( ! $image ) {
				$code    = $image_error ? $image_error : 'invalid_cover_image';
				$message = 'An EPUB cover candidate is not a supported valid raster image.';
				if ( 'cover_dimensions_exceeded' === $code ) {
					$message = 'An EPUB cover candidate exceeds the allowed image dimensions.';
				} elseif ( 'cover_pixel_limit_exceeded' === $code ) {
					$message = 'An EPUB cover candidate exceeds the allowed pixel count.';
				} elseif ( 'cover_decoder_unavailable' === $code ) {
					$message = 'No safe full-image decoder is available for EPUB cover validation.';
				}
				self::warning(
					$warnings,
					$code,
					$message,
					array(
						'path'   => $path,
						'source' => $candidate['source'],
					)
				);
				continue;
			}
			yield array( 'bytes' => $bytes ) + $image;
		}
	}

	/** Find a supported local raster image in an EPUB2 guide document.
	 *
	 * @param ZipArchive        $zip Open EPUB archive.
	 * @param EntryMap          $entries Indexed ZIP entries.
	 * @param string|null       $guide_path Resolved guide document path.
	 * @param list<EpubWarning> $warnings Warning list to update.
	 * @return string|null
	 */
	private static function guide_cover_image( $zip, $entries, $guide_path, &$warnings ) {
		if ( ! $guide_path || ! isset( $entries[ $guide_path ] ) ) {
			self::warning( $warnings, 'guide_cover_unavailable', 'The EPUB guide cover document is missing or uses an unsafe path.' );
			return null;
		}
		$xml      = self::read_entry( $zip, $entries, $guide_path, self::MAX_XML_BYTES, $warnings, 'guide_cover' );
		$document = self::parse_xml( $xml, $warnings, 'guide_cover' );
		if ( ! $document ) {
			return null;
		}
		foreach ( self::elements( $document ) as $element ) {
			if ( 'img' !== self::local_name( $element ) ) {
				continue;
			}
			$src  = self::collapse_whitespace( $element->getAttribute( 'src' ) );
			$path = self::resolve_archive_path( dirname( $guide_path ), $src );
			if ( ! $path ) {
				self::warning( $warnings, 'unsafe_cover_reference', 'The EPUB guide cover image points outside the archive or to a non-local URI.', array( 'src' => $src ) );
				continue;
			}
			if ( ! preg_match( '/\.(?:jpe?g|png|gif|webp)$/i', $path ) ) {
				self::warning( $warnings, 'unsupported_guide_cover_image', 'The EPUB guide cover image is not a supported raster image type.', array( 'src' => $src ) );
				continue;
			}
			return $path;
		}
		self::warning( $warnings, 'guide_cover_image_missing', 'The EPUB guide cover document does not contain a usable local image.' );
		return null;
	}

	/** Check whether an archive path resembles a cover image filename.
	 *
	 * @param mixed $path Candidate archive path.
	 * @return bool
	 */
	private static function looks_like_cover_filename( $path ) {
		$base = strtolower( basename( (string) $path ) );
		return (bool) preg_match( '/(^|[._-])cover([._-]|$)/', $base ) && (bool) preg_match( '/\.(?:jpe?g|png|gif|webp)$/', $base );
	}

	/**
	 * Resolve an EPUB-internal URI while keeping normalized paths inside archive root.
	 *
	 * @param string $base Base path within the archive.
	 * @param mixed  $reference EPUB-internal reference.
	 * @return string|null
	 */
	private static function resolve_archive_path( $base, $reference ) {
		if ( ! is_string( $reference ) || '' === trim( $reference ) || false !== strpos( $reference, "\0" ) ) {
			return null;
		}
		$reference = trim( $reference );
		if ( false !== strpos( $reference, '\\' ) || 0 === strpos( $reference, '/' ) || 0 === strpos( $reference, '//' ) || false !== strpos( $reference, '?' ) || preg_match( '/^[A-Za-z][A-Za-z0-9+.-]*:/', $reference ) ) {
			return null;
		}
		$reference = explode( '#', $reference, 2 )[0];
		if ( '' === $reference ) {
			return null;
		}
		$reference = rawurldecode( $reference );
		if ( false !== strpos( $reference, "\0" ) || false !== strpos( $reference, '\\' ) || 0 === strpos( $reference, '/' ) || 0 === strpos( $reference, '//' ) || false !== strpos( $reference, '?' ) || preg_match( '/^[A-Za-z][A-Za-z0-9+.-]*:/', $reference ) ) {
			return null;
		}
		$parts = array();
		foreach ( explode( '/', trim( (string) $base, '/' ) ) as $segment ) {
			if ( '' !== $segment && '.' !== $segment && '..' !== $segment ) {
				$parts[] = $segment;
			}
		}
		foreach ( explode( '/', $reference ) as $segment ) {
			if ( '' === $segment || '.' === $segment ) {
				continue;
			}
			if ( '..' === $segment ) {
				if ( empty( $parts ) ) {
					return null;
				}
				array_pop( $parts );
				continue;
			}
			$parts[] = $segment;
		}
		return empty( $parts ) ? null : implode( '/', $parts );
	}

	/**
	 * Name the raster format of some bytes by their signature, never by a name.
	 *
	 * @param string $bytes Image bytes, or at least their first twelve.
	 * @return ImageDescriptor|null JPEG, PNG, GIF or WebP, else null.
	 */
	public static function image_type( $bytes ) {
		$length = strlen( $bytes );
		$image  = null;
		if ( $length >= 3 && "\xFF\xD8\xFF" === substr( $bytes, 0, 3 ) ) {
			$image = array(
				'extension' => 'jpg',
				'mime'      => 'image/jpeg',
			);
		} elseif ( $length >= 8 && "\x89PNG\r\n\x1A\n" === substr( $bytes, 0, 8 ) ) {
			$image = array(
				'extension' => 'png',
				'mime'      => 'image/png',
			);
		} elseif ( $length >= 6 && ( 'GIF87a' === substr( $bytes, 0, 6 ) || 'GIF89a' === substr( $bytes, 0, 6 ) ) ) {
			$image = array(
				'extension' => 'gif',
				'mime'      => 'image/gif',
			);
		} elseif ( $length >= 12 && 'RIFF' === substr( $bytes, 0, 4 ) && 'WEBP' === substr( $bytes, 8, 4 ) ) {
			$image = array(
				'extension' => 'webp',
				'mime'      => 'image/webp',
			);
		}
		return $image;
	}

	/**
	 * Keep cover bytes as a temporary preview of the current user, as an EPUB
	 * upload keeps its cover.
	 *
	 * @param string $bytes   Image bytes.
	 * @param mixed  $storage Optional storage driver.
	 * @return string|null Staged path, or null when the image is refused or cannot be kept.
	 */
	public static function store_preview( string $bytes, $storage = null ): ?string {
		$image    = self::raster_image( $bytes );
		$warnings = array();
		$stored   = null === $image ? null : self::store_cover( $bytes, $image, $storage, $warnings );
		return null === $stored ? null : $stored['path'];
	}

	/**
	 * Validate a small, bounded raster cover before it is materialized.
	 *
	 * The getimagesizefromstring() call is used only for inexpensive preflight
	 * dimensions/mime checks. It is not accepted as a complete decode: a GD
	 * decoder must successfully read the whole image first. Where GD is not
	 * installed we decline to materialize the cover rather than trusting a
	 * header-only image.
	 *
	 * @param string $bytes Compressed cover bytes.
	 * @param string $error Validation error code to update.
	 * @return ImageDescriptor|null
	 */
	private static function raster_image( $bytes, &$error = '' ) {
		$error = '';
		$image = self::image_type( $bytes );
		if ( ! $image ) {
			$error = 'invalid_cover_image';
			return null;
		}
		$details = @getimagesizefromstring( $bytes );
		if ( ! is_array( $details ) || empty( $details[0] ) || empty( $details[1] ) || strtolower( (string) $details['mime'] ) !== $image['mime'] ) {
			$error = 'invalid_cover_image';
			return null;
		}
		$width      = (int) $details[0];
		$height     = (int) $details[1];
		$max_width  = self::cover_limit( 'free_library_epub_cover_max_width', self::DEFAULT_MAX_COVER_WIDTH, self::MAX_COVER_DIMENSION_HARD );
		$max_height = self::cover_limit( 'free_library_epub_cover_max_height', self::DEFAULT_MAX_COVER_HEIGHT, self::MAX_COVER_DIMENSION_HARD );
		$max_pixels = self::cover_limit( 'free_library_epub_cover_max_pixels', self::DEFAULT_MAX_COVER_PIXELS, self::MAX_COVER_PIXELS_HARD );
		if ( $width > $max_width || $height > $max_height ) {
			$error = 'cover_dimensions_exceeded';
			return null;
		}
		if ( $width > (int) floor( $max_pixels / $height ) ) {
			$error = 'cover_pixel_limit_exceeded';
			return null;
		}
		if ( ! function_exists( 'imagecreatefromstring' ) ) {
			$error = 'cover_decoder_unavailable';
			return null;
		}
		$decoded = @imagecreatefromstring( $bytes );
		if ( false === $decoded ) {
			$error = 'invalid_cover_image';
			return null;
		}
		$decoded_width  = function_exists( 'imagesx' ) ? (int) @imagesx( $decoded ) : 0;
		$decoded_height = function_exists( 'imagesy' ) ? (int) @imagesy( $decoded ) : 0;
		unset( $decoded );
		if ( $decoded_width !== $width || $decoded_height !== $height ) {
			$error = 'invalid_cover_image';
			return null;
		}
		return $image;
	}

	/** Resolve a cover dimension limit through its bounded WordPress filter.
	 *
	 * @param string $hook Filter hook.
	 * @param int    $default Default limit.
	 * @param int    $hard_max Enforced maximum.
	 * @return int
	 */
	private static function cover_limit( $hook, $default, $hard_max ) {
		$value = function_exists( 'apply_filters' ) ? apply_filters( $hook, $default ) : $default;
		return max( 1, min( (int) $hard_max, (int) $value ) );
	}

	/** Resolve cover preview storage that can actually store a preview, or null.
	 *
	 * @param mixed $storage Optional storage driver.
	 * @return object|null Usable driver, or null when it cannot store.
	 */
	private static function usable_cover_storage( $storage ) {
		if ( null === $storage && class_exists( 'Free_Library_Local_Storage' ) ) {
			$storage = new Free_Library_Local_Storage();
		}
		return is_object( $storage ) && method_exists( $storage, 'upload_file' ) && method_exists( $storage, 'get_temp_dir' ) && method_exists( $storage, 'get_url' ) ? $storage : null;
	}

	/** Store one validated cover preview through the available storage driver.
	 *
	 * @param string            $bytes Cover image bytes.
	 * @param ImageDescriptor   $image Validated extension and MIME descriptor.
	 * @param mixed             $storage Optional storage driver.
	 * @param list<EpubWarning> $warnings Warning list to update.
	 * @return StoredCover|null
	 */
	private static function store_cover( $bytes, $image, $storage, &$warnings ) {
		$storage = self::usable_cover_storage( $storage );
		if ( null === $storage ) {
			self::warning( $warnings, 'cover_storage_unavailable', 'The EPUB cover was found but preview storage is unavailable.' );
			return null;
		}
		$token = function_exists( 'wp_generate_password' ) ? wp_generate_password( 12, false, false ) : substr( bin2hex( random_bytes( 8 ) ), 0, 12 );
		$token = preg_replace( '/[^A-Za-z0-9]/', '', (string) $token );
		if ( 12 !== strlen( $token ) ) {
			$token = substr( bin2hex( random_bytes( 8 ) ), 0, 12 );
		}
		$owner_id = function_exists( 'get_current_user_id' ) ? max( 0, (int) get_current_user_id() ) : 0;
		// Match the existing temp-preview ownership contract used by cleanup.
		$filename  = 'u' . $owner_id . '-' . $token . '-epub-cover.' . $image['extension'];
		$temporary = @tempnam( sys_get_temp_dir(), 'free-library-epub-' );
		if ( ! $temporary || false === @file_put_contents( $temporary, $bytes ) ) {
			if ( $temporary ) {
				@unlink( $temporary );
			}
			self::warning( $warnings, 'cover_materialization_failed', 'The EPUB cover could not be prepared for local preview storage.' );
			return null;
		}
		try {
			$stored = $storage->upload_file(
				array(
					'name'     => $filename,
					'tmp_name' => $temporary,
					'type'     => $image['mime'],
				),
				$storage->get_temp_dir(),
				$filename,
				'public'
			);
		} finally {
			@unlink( $temporary );
		}
		if ( ( function_exists( 'is_wp_error' ) && is_wp_error( $stored ) ) || ! is_string( $stored ) || '' === $stored ) {
			self::warning( $warnings, 'cover_storage_failed', 'The EPUB cover could not be saved as a local preview.' );
			return null;
		}
		return array(
			'id'   => $stored,
			'path' => $stored,
			'url'  => (string) $storage->get_url( $stored ),
		);
	}
}

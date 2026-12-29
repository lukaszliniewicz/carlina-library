<?php
/**
 * Which stored files are documents a reading app can take.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One rule for the catalogue query, the feed and the download behind it.
 */
final class Free_Library_Document_Files {
	/**
	 * Document formats and the media type each is served as.
	 */
	const MEDIA_TYPES = array(
		'pdf'  => 'application/pdf',
		'epub' => 'application/epub+zip',
		'mobi' => 'application/x-mobipocket-ebook',
		'azw3' => 'application/vnd.amazon.mobi8-ebook',
		'fb2'  => 'application/x-fictionbook+xml',
		'cbz'  => 'application/vnd.comicbook+zip',
		'cbr'  => 'application/vnd.comicbook-rar',
		'djvu' => 'image/vnd.djvu',
		'txt'  => 'text/plain',
		'rtf'  => 'application/rtf',
		'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
		'odt'  => 'application/vnd.oasis.opendocument.text',
	);

	/**
	 * Other spellings found in stored file types. Imports from a source call plain text "text".
	 */
	const ALIASES = array(
		'text'                   => 'txt',
		'application/epub'       => 'epub',
		'application/x-epub+zip' => 'epub',
		'text/rtf'               => 'rtf',
	);

	/**
	 * Source types the site sends itself. An outside address is never offered:
	 * an app might send its password there.
	 */
	const SOURCE_TYPES = array( 'local_file', 'media_library_id', 'google_drive', 'source_object' );

	/**
	 * Version roles that are the work itself.
	 */
	const ROLES = array( 'main', 'translated_document' );

	/**
	 * What a file is, by its content.
	 *
	 * @param string $path Readable file.
	 * @return string Lower-case MIME type, or an empty string when PHP cannot say.
	 */
	public static function detected_type( string $path ): string {
		$type = function_exists( 'mime_content_type' ) ? mime_content_type( $path ) : false;
		if ( ! $type && class_exists( 'finfo' ) ) {
			$finfo = new finfo( FILEINFO_MIME_TYPE );
			$type  = $finfo->file( $path );
		}
		$type = strtolower( trim( (string) $type ) );
		// Older versions of PHP do not know Kindle books, which carry their own mark.
		if ( 'application/octet-stream' === $type && 'BOOKMOBI' === file_get_contents( $path, false, null, 60, 8 ) ) {
			return 'application/x-mobipocket-ebook';
		}
		return $type;
	}

	/**
	 * The document format of a stored file.
	 *
	 * @param string $file_type Stored file type: an extension or a media type.
	 * @param string $filename  Original file name, used only when no type is stored.
	 * @return string|null A key of MEDIA_TYPES, or null when this is no document.
	 */
	public static function format_of( string $file_type, string $filename ): ?string {
		$type = strtolower( trim( explode( ';', $file_type )[0] ) );
		if ( '' === $type || 'file' === $type ) {
			$type = strtolower( pathinfo( (string) preg_replace( '/\.enc$/i', '', $filename ), PATHINFO_EXTENSION ) );
		}
		if ( isset( self::MEDIA_TYPES[ $type ] ) ) {
			return $type;
		}
		if ( isset( self::ALIASES[ $type ] ) ) {
			return self::ALIASES[ $type ];
		}
		$format = array_search( $type, self::MEDIA_TYPES, true );
		return false === $format ? null : $format;
	}

	/**
	 * Whether one version, as stored or as the read service returns it, may be offered.
	 *
	 * Says nothing about who is asking.
	 *
	 * @param array<array-key,mixed> $version Version fields.
	 * @return bool
	 */
	public static function is_offered( array $version ): bool {
		if ( ! in_array( $version['version_role'] ?? 'main', self::ROLES, true )
			|| ! in_array( $version['source_type'] ?? '', self::SOURCE_TYPES, true )
			|| 'ready' !== ( $version['readiness_status'] ?? 'ready' )
			|| ! empty( $version['superseded_by'] )
			|| Free_Library_Version_Withdrawal::is_withdrawn( $version ) ) {
			return false;
		}
		$metadata = $version['source_metadata'] ?? null;
		$metadata = is_string( $metadata ) ? json_decode( $metadata, true ) : $metadata;
		foreach ( array( 'pdf_replacement', 'epub_replacement' ) as $key ) {
			if ( is_array( $metadata ) && (int) ( $metadata[ $key ]['replaced_by'] ?? 0 ) > 0 ) {
				return false;
			}
		}
		return null !== self::format_of( (string) ( $version['file_type'] ?? '' ), (string) ( $version['original_filename'] ?? '' ) );
	}

	/**
	 * The format part of the rule as SQL, matching format_of().
	 *
	 * @param string $alias Internal SQL alias of the version row.
	 * @return array{sql:string,query_params:list<string>}
	 */
	public static function sql_format_predicate( string $alias ): array {
		$types  = array_values( array_unique( array_merge( array_keys( self::MEDIA_TYPES ), array_values( self::MEDIA_TYPES ), array_keys( self::ALIASES ) ) ) );
		$stored = "LOWER(TRIM(SUBSTRING_INDEX({$alias}.file_type, ';', 1)))";

		return array(
			'sql'          => "({$stored} IN (" . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ") OR ({$stored} IN ('', 'file') AND LOWER({$alias}.original_filename) REGEXP %s))",
			'query_params' => array_merge( $types, array( '[.](' . implode( '|', array_keys( self::MEDIA_TYPES ) ) . ')([.]enc)?$' ) ),
		);
	}
}

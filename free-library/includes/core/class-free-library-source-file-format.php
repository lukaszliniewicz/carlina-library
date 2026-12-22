<?php
/**
 * File format recognition from a file's first bytes.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tells a source file's format. The signature decides; the extension only
 * separates formats that share a signature.
 */
final class Free_Library_Source_File_Format {
	/**
	 * Detect the format of a file.
	 *
	 * @param string $head      The first bytes of the file, up to 64 KiB.
	 * @param string $extension The file name extension, without the dot.
	 * @return string|null epub, pdf, djvu, mobi, azw3, cbz, cbr, fb2, opf, image, text, or null.
	 */
	public static function detect( string $head, string $extension ): ?string {
		$extension = strtolower( ltrim( $extension, '.' ) );

		if ( 0 === strncmp( $head, "PK\x03\x04", 4 ) ) {
			if ( self::is_epub( $head ) ) {
				return 'epub';
			}
			// Some EPUBs do not store their mimetype first; reading the package settles whether it is one.
			return in_array( $extension, array( 'epub', 'cbz' ), true ) ? $extension : null;
		}
		if ( 0 === strncmp( $head, "Rar!\x1A\x07", 6 ) ) {
			return 'cbr' === $extension ? 'cbr' : null;
		}
		// Documents only: thumbnails and shared dictionaries carry the same signature.
		if ( 0 === strncmp( $head, 'AT&TFORM', 8 ) ) {
			return in_array( substr( $head, 12, 4 ), array( 'DJVU', 'DJVM' ), true ) ? 'djvu' : null;
		}
		if ( 'BOOKMOBI' === substr( $head, 60, 8 ) ) {
			return 'azw3' === $extension ? 'azw3' : 'mobi';
		}
		if ( self::is_image( $head ) ) {
			return 'image';
		}

		$root = self::xml_root( $head );
		if ( 'FictionBook' === $root ) {
			return 'fb2';
		}
		if ( 'package' === $root ) {
			return 'opf';
		}
		// PDF readers accept a short prologue before the header.
		if ( false !== strpos( substr( $head, 0, 1024 ), '%PDF-' ) ) {
			return 'pdf';
		}
		if ( ( 'txt' === $extension || 'md' === $extension ) && self::is_text( $head ) ) {
			return 'text';
		}
		return null;
	}

	/**
	 * Check for the stored mimetype member that begins an EPUB.
	 *
	 * @param string $head First bytes of a ZIP file.
	 * @return bool
	 */
	private static function is_epub( string $head ): bool {
		if ( 'mimetype' !== substr( $head, 30, 8 ) || "\x00\x00" !== substr( $head, 8, 2 ) || "\x08\x00" !== substr( $head, 26, 2 ) ) {
			return false;
		}
		$extra = strlen( $head ) >= 30 ? ord( $head[28] ) + 256 * ord( $head[29] ) : 0;
		return 'application/epub+zip' === substr( $head, 38 + $extra, 20 );
	}

	/**
	 * Check for a JPEG, PNG, GIF or WebP signature.
	 *
	 * @param string $head First bytes of the file.
	 * @return bool
	 */
	private static function is_image( string $head ): bool {
		return 0 === strncmp( $head, "\xFF\xD8\xFF", 3 )
			|| 0 === strncmp( $head, "\x89PNG\r\n\x1A\n", 8 )
			|| 0 === strncmp( $head, 'GIF87a', 6 )
			|| 0 === strncmp( $head, 'GIF89a', 6 )
			|| ( 0 === strncmp( $head, 'RIFF', 4 ) && 'WEBP' === substr( $head, 8, 4 ) );
	}

	/**
	 * Read the local name of an XML document's root element.
	 *
	 * Only the prologue is scanned, so a truncated document can still be named.
	 *
	 * @param string $head First bytes of the file.
	 * @return string|null
	 */
	private static function xml_root( string $head ): ?string {
		$head = substr( $head, 0, 8192 );
		if ( 0 === strncmp( $head, "\xFF\xFE", 2 ) || 0 === strncmp( $head, "\xFE\xFF", 2 ) ) {
			if ( ! function_exists( 'mb_convert_encoding' ) ) {
				return null;
			}
			$head = (string) mb_convert_encoding( substr( $head, 2 ), 'UTF-8', "\xFF" === $head[0] ? 'UTF-16LE' : 'UTF-16BE' );
		} elseif ( 0 === strncmp( $head, "\xEF\xBB\xBF", 3 ) ) {
			$head = substr( $head, 3 );
		}
		$offset = 0;
		$length = strlen( $head );
		while ( $offset < $length ) {
			$offset += strspn( $head, " \t\r\n", $offset );
			if ( '<?' === substr( $head, $offset, 2 ) ) {
				$end = strpos( $head, '?>', $offset );
			} elseif ( '<!--' === substr( $head, $offset, 4 ) ) {
				$end = strpos( $head, '-->', $offset );
			} elseif ( '<!' === substr( $head, $offset, 2 ) ) {
				// A document type, with its internal subset when it has one.
				if ( ! preg_match( '/\G<!DOCTYPE[^\[>]*(?:\[.*?\]\s*)?>/s', $head, $matches, 0, $offset ) ) {
					return null;
				}
				$offset += strlen( $matches[0] );
				continue;
			} else {
				return preg_match( '/\G<(?:[A-Za-z_][\w.-]*:)?([A-Za-z_][\w.-]*)[\s\/>]/', $head, $matches, 0, $offset ) ? $matches[1] : null;
			}
			if ( false === $end ) {
				return null;
			}
			$offset = $end + ( '-' === $head[ $end ] ? 3 : 2 );
		}
		return null;
	}

	/**
	 * Check that the first bytes are UTF-8 text.
	 *
	 * @param string $head First bytes of the file.
	 * @return bool
	 */
	private static function is_text( string $head ): bool {
		if ( false !== strpos( $head, "\0" ) ) {
			return false;
		}
		// A full buffer may end inside a multibyte character.
		if ( strlen( $head ) >= 65536 ) {
			$head = (string) preg_replace( '/[\xC0-\xFF][\x80-\xBF]{0,2}$/', '', $head );
		}
		return 1 === preg_match( '//u', $head );
	}
}

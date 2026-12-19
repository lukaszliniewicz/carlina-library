<?php
/**
 * Bounded archive admission before EPUBs enter Library-managed storage.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Validate EPUB archives before they enter Library-managed storage. */
final class Free_Library_EPUB_Validator {
	const MAX_ENTRIES_HARD     = 5000;
	const MAX_TOTAL_BYTES_HARD = 536870912; // 512 MiB expanded.
	const MAX_ENTRY_BYTES_HARD = 134217728; // 128 MiB expanded.
	const MAX_RATIO_HARD       = 500;

	/**
	 * Validate archive structure and bounded expansion without extracting it.
	 *
	 * @param mixed $path Expected local EPUB path.
	 * @return true|WP_Error
	 */
	public static function validate( $path ) {
		if ( ! class_exists( 'ZipArchive' ) ) {
			return new WP_Error( 'epub_validation_unavailable', __( 'EPUB validation is unavailable on this server.', 'free-library' ), array( 'status' => 503 ) );
		}
		if ( ! is_string( $path ) || '' === $path || ! is_file( $path ) || ! is_readable( $path ) ) {
			return new WP_Error( 'epub_not_readable', __( 'The EPUB file could not be read.', 'free-library' ), array( 'status' => 400 ) );
		}

		$zip    = new ZipArchive();
		$opened = $zip->open( $path, ZipArchive::CHECKCONS );
		if ( true !== $opened ) {
			return new WP_Error( 'invalid_epub_archive', __( 'The uploaded EPUB is not a valid ZIP archive.', 'free-library' ), array( 'status' => 415 ) );
		}

		$entry_limit      = self::bounded_limit( 'free_library_epub_max_entries', 3000, 100, self::MAX_ENTRIES_HARD );
		$total_limit      = self::bounded_limit( 'free_library_epub_max_expanded_bytes', 256 * MB_IN_BYTES, 16 * MB_IN_BYTES, self::MAX_TOTAL_BYTES_HARD );
		$entry_size_limit = self::bounded_limit( 'free_library_epub_max_entry_bytes', 64 * MB_IN_BYTES, 1 * MB_IN_BYTES, self::MAX_ENTRY_BYTES_HARD );
		$ratio_limit      = self::bounded_limit( 'free_library_epub_max_compression_ratio', 200, 10, self::MAX_RATIO_HARD );

		if ( $zip->numFiles < 2 || $zip->numFiles > $entry_limit ) {
			return self::failure( $zip, 'epub_entry_limit', __( 'The EPUB contains too many archive entries.', 'free-library' ), 413 );
		}

		$seen               = array();
		$total_expanded     = 0;
		$has_container      = false;
		$mimetype_index     = null;
		$mimetype_stat      = null;
		$blocked_extensions = array( 'zip', 'epub', 'rar', '7z', 'tar', 'gz', 'tgz', 'bz2', 'xz' );

		for ( $index = 0; $index < $zip->numFiles; $index++ ) {
			$stat = $zip->statIndex( $index, ZipArchive::FL_UNCHANGED );
			if ( ! is_array( $stat ) ) {
				return self::failure( $zip, 'invalid_epub_entry', __( 'The EPUB contains an unreadable archive entry.', 'free-library' ), 415 );
			}

			$name = (string) $stat['name'];
			if ( ! self::safe_entry_name( $name ) ) {
				return self::failure( $zip, 'unsafe_epub_path', __( 'The EPUB contains an unsafe archive path.', 'free-library' ), 415 );
			}
			$folded_name = strtolower( $name );
			if ( isset( $seen[ $folded_name ] ) ) {
				return self::failure( $zip, 'duplicate_epub_entry', __( 'The EPUB contains duplicate archive paths.', 'free-library' ), 415 );
			}
			$seen[ $folded_name ] = true;

			if ( self::is_symbolic_link( $zip, $index ) ) {
				return self::failure( $zip, 'epub_symlink_forbidden', __( 'The EPUB contains a symbolic link.', 'free-library' ), 415 );
			}
			if ( ! empty( $stat['encryption_method'] ) ) {
				return self::failure( $zip, 'encrypted_epub_entry', __( 'Encrypted EPUB archive entries are not supported.', 'free-library' ), 415 );
			}
			$compression_method = (int) $stat['comp_method'];
			if ( ! in_array( $compression_method, array( 0, 8 ), true ) ) {
				return self::failure( $zip, 'unsupported_epub_compression', __( 'The EPUB uses an unsupported ZIP compression method.', 'free-library' ), 415 );
			}

			$expanded_size   = max( 0, (int) $stat['size'] );
			$compressed_size = max( 0, (int) $stat['comp_size'] );
			if ( $expanded_size > $entry_size_limit ) {
				return self::failure( $zip, 'epub_entry_size_limit', __( 'An EPUB entry exceeds the expanded-size limit.', 'free-library' ), 413 );
			}
			$total_expanded += $expanded_size;
			if ( $total_expanded > $total_limit ) {
				return self::failure( $zip, 'epub_expanded_size_limit', __( 'The EPUB exceeds the expanded-size limit.', 'free-library' ), 413 );
			}
			if ( 0 < $expanded_size && ( 0 === $compressed_size || ( $expanded_size / $compressed_size ) > $ratio_limit ) ) {
				return self::failure( $zip, 'epub_compression_ratio_limit', __( 'The EPUB contains a suspiciously compressed entry.', 'free-library' ), 413 );
			}

			if ( '/' !== substr( $name, -1 ) && in_array( strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ), $blocked_extensions, true ) ) {
				return self::failure( $zip, 'nested_archive_forbidden', __( 'Nested archives are not allowed inside EPUB files.', 'free-library' ), 415 );
			}
			if ( 'meta-inf/container.xml' === $folded_name ) {
				$has_container = true;
			}
			if ( 'mimetype' === $name ) {
				$mimetype_index = $index;
				$mimetype_stat  = $stat;
			}
		}

		if ( null === $mimetype_index || ! is_array( $mimetype_stat ) ) {
			return self::failure( $zip, 'invalid_epub_mimetype_entry', __( 'The EPUB mimetype entry is missing.', 'free-library' ), 415 );
		}
		$mimetype_size = max( 0, (int) $mimetype_stat['size'] );
		if ( $mimetype_size > 1024 ) {
			return self::failure( $zip, 'invalid_epub_mimetype', __( 'The EPUB mimetype entry is invalid.', 'free-library' ), 415 );
		}
		$mimetype = $zip->getFromIndex( $mimetype_index, 1024, ZipArchive::FL_UNCHANGED );
		if ( ! is_string( $mimetype ) || strlen( $mimetype ) !== $mimetype_size || 'application/epub+zip' !== trim( $mimetype ) ) {
			return self::failure( $zip, 'invalid_epub_mimetype', __( 'The EPUB mimetype is invalid.', 'free-library' ), 415 );
		}

		if ( ! $has_container ) {
			return self::failure( $zip, 'epub_container_missing', __( 'The EPUB package container is missing.', 'free-library' ), 415 );
		}

		$zip->close();
		return true;
	}

	/**
	 * Clamp a raw filtered limit to the validator's existing bounds.
	 *
	 * @param string $filter WordPress filter hook.
	 * @param int    $default_limit Default limit.
	 * @param int    $minimum Smallest admitted limit.
	 * @param int    $maximum Enforced maximum.
	 * @return int
	 */
	private static function bounded_limit( $filter, $default_limit, $minimum, $maximum ) {
		$value = function_exists( 'apply_filters' ) ? (int) apply_filters( $filter, $default_limit ) : (int) $default_limit;
		return min( (int) $maximum, max( (int) $minimum, $value ) );
	}

	/**
	 * Check one native entry name for forbidden archive path segments.
	 *
	 * @param string $name Entry name converted from native ZIP metadata.
	 * @return bool
	 */
	private static function safe_entry_name( $name ) {
		if ( '' === $name || false !== strpos( $name, "\0" ) || false !== strpos( $name, '\\' ) ) {
			return false;
		}
		if ( '/' === $name[0] || preg_match( '/^[A-Za-z]:/', $name ) || false !== strpos( $name, '//' ) ) {
			return false;
		}
		foreach ( explode( '/', rtrim( $name, '/' ) ) as $segment ) {
			if ( '' === $segment || '.' === $segment || '..' === $segment ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Check the native external mode without extracting an entry.
	 *
	 * @param ZipArchive $zip Open EPUB archive owned by validate().
	 * @param int        $index Entry index.
	 * @return bool
	 */
	private static function is_symbolic_link( $zip, $index ) {
		$attributes = self::external_attributes( $zip, $index );
		if ( null === $attributes ) {
			return false;
		}
		$mode = ( $attributes >> 16 ) & 0xFFFF;
		return 0120000 === ( $mode & 0170000 );
	}

	/**
	 * Normalize ZipArchive's untyped by-reference output.
	 *
	 * @param ZipArchive $zip Open EPUB archive owned by validate().
	 * @param int        $index Entry index.
	 * @return int|null
	 */
	private static function external_attributes( $zip, $index ) {
		$opsys      = 0;
		$attributes = 0;
		if ( ! $zip->getExternalAttributesIndex( $index, $opsys, $attributes, ZipArchive::FL_UNCHANGED ) ) {
			return null;
		}
		return (int) $attributes;
	}

	/**
	 * Close the owned archive before returning the existing admission failure.
	 *
	 * @param ZipArchive $zip Open EPUB archive owned by validate().
	 * @param string     $code Existing error code.
	 * @param string     $message Existing translated message.
	 * @param int        $status Existing HTTP status.
	 * @return WP_Error
	 */
	private static function failure( $zip, $code, $message, $status ) {
		$zip->close();
		return new WP_Error( $code, $message, array( 'status' => $status ) );
	}
}

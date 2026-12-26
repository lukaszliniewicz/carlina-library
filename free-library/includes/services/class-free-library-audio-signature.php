<?php
/**
 * Whether a file is audio, told from its bytes.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The name and declared type of an upload are the sender's word. This looks at
 * the bytes: MP3, Ogg, WAV, FLAC, and MP4 that is branded as audio or has a
 * sound track. It does not say that a browser can play the file.
 */
final class Free_Library_Audio_Signature {

	/** What a recording is called when it is sent, by its extension. */
	const CONTENT_TYPES = array(
		'mp3'  => 'audio/mpeg',
		'm4a'  => 'audio/mp4',
		'm4b'  => 'audio/mp4',
		'ogg'  => 'audio/ogg',
		'oga'  => 'audio/ogg',
		'opus' => 'audio/ogg',
		'wav'  => 'audio/wav',
		'flac' => 'audio/flac',
	);
	/** MP4 boxes looked at before giving up, so that a made-up file cannot keep us busy. */
	const MAX_BOXES = 200;

	/**
	 * Tell whether these bytes are audio.
	 *
	 * @param callable(int,int):(string|WP_Error) $read Bytes from an offset, at most so many.
	 * @param int                                 $size Size of the file.
	 * @return bool|WP_Error The error of a read that failed.
	 */
	public static function matches( callable $read, int $size ): bool|WP_Error {
		$head = $read( 0, min( 512, $size ) );
		if ( is_wp_error( $head ) ) {
			return $head;
		}
		if ( str_starts_with( $head, 'ID3' ) || str_starts_with( $head, 'OggS' ) || str_starts_with( $head, 'fLaC' ) ) {
			return true;
		}
		if ( str_starts_with( $head, 'RIFF' ) && 'WAVE' === substr( $head, 8, 4 ) ) {
			return true;
		}
		if ( 'ftyp' !== substr( $head, 4, 4 ) ) {
			return self::is_mpeg_frame( $head );
		}
		// The brands: the major one, a version number, then the compatible ones.
		$length = (int) hexdec( bin2hex( substr( $head, 0, 4 ) ) );
		$brands = str_split( substr( $head, 8, max( 0, min( $length, strlen( $head ) ) - 8 ) ), 4 );
		unset( $brands[1] );
		if ( array_intersect( $brands, array( 'M4A ', 'M4B ' ) ) ) {
			return true;
		}
		$left = self::MAX_BOXES;
		return self::has_sound_track( $read, 0, $size, array( 'moov', 'trak', 'mdia', 'hdlr' ), $left );
	}

	/**
	 * An MPEG audio frame header: the sync bits, and no reserved value.
	 *
	 * @param string $head First bytes.
	 */
	private static function is_mpeg_frame( string $head ): bool {
		if ( strlen( $head ) < 4 || "\xFF" !== $head[0] ) {
			return false;
		}
		$second = ord( $head[1] );
		$third  = ord( $head[2] );
		return 0xE0 === ( $second & 0xE0 ) && 0x08 !== ( $second & 0x18 ) && 0 !== ( $second & 0x06 )
			&& 0xF0 !== ( $third & 0xF0 ) && 0x0C !== ( $third & 0x0C );
	}

	/**
	 * Walk the boxes down the path to a handler and see whether one is for sound.
	 * Only the headers are read: the index may follow hundreds of megabytes.
	 *
	 * @param callable(int,int):(string|WP_Error) $read Reader.
	 * @param int                                 $from First byte of the boxes.
	 * @param int                                 $to   Byte after the last.
	 * @param list<string>                        $path Box names still to go down.
	 * @param int                                 $left Boxes that may still be read.
	 * @return bool|WP_Error
	 */
	private static function has_sound_track( callable $read, int $from, int $to, array $path, int &$left ): bool|WP_Error {
		while ( $from + 8 <= $to && $left-- > 0 ) {
			$header = $read( $from, 24 );
			if ( is_wp_error( $header ) ) {
				return $header;
			}
			if ( strlen( $header ) < 8 ) {
				return false;
			}
			$size  = (int) hexdec( bin2hex( substr( $header, 0, 4 ) ) );
			$type  = substr( $header, 4, 4 );
			$start = 8;
			if ( 1 === $size ) {
				$size  = (int) hexdec( bin2hex( substr( $header, 8, 8 ) ) );
				$start = 16;
			} elseif ( 0 === $size ) {
				$size = $to - $from;
			}
			if ( $size < $start || $size > $to - $from ) {
				return false;
			}
			if ( $type === $path[0] ) {
				if ( 'hdlr' === $type ) {
					// After the header: version and flags, a field of zeros, the kind of handler.
					$handler = $read( $from + $start + 8, 4 );
					if ( is_wp_error( $handler ) || 'soun' === $handler ) {
						return is_wp_error( $handler ) ? $handler : true;
					}
				} else {
					$found = self::has_sound_track( $read, $from + $start, $from + $size, array_slice( $path, 1 ), $left );
					if ( false !== $found ) {
						return $found;
					}
				}
			}
			$from += $size;
		}
		return false;
	}
}

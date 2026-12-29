<?php
/**
 * What a MOBI or AZW3 file says of itself.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads the header of a Mobipocket or Kindle book (MOBI, AZW3) that nobody has vouched for.
 *
 * Both are a Palm database: a list of records, of which the first describes the
 * book and one of the later ones is its cover. The text is not read, and every
 * length in the file is checked before it is believed.
 */
final class Free_Library_Kindle_File {
	/** Most bytes read of the record that describes the book. */
	const MAX_HEADER_BYTES = 1048576;
	/** Largest cover read. */
	const MAX_COVER_BYTES = 2097152;
	/** Most fields read from the header. */
	const MAX_FIELDS = 500;
	/** A number that stands for none. */
	const NONE = 0xFFFFFFFF;
	/** Languages by the lower ten bits of the number that Windows has for them. */
	const LANGUAGES = array(
		1  => 'ar',
		2  => 'bg',
		3  => 'ca',
		4  => 'zh',
		5  => 'cs',
		6  => 'da',
		7  => 'de',
		8  => 'el',
		9  => 'en',
		10 => 'es',
		11 => 'fi',
		12 => 'fr',
		13 => 'he',
		14 => 'hu',
		16 => 'it',
		17 => 'ja',
		18 => 'ko',
		19 => 'nl',
		20 => 'no',
		21 => 'pl',
		22 => 'pt',
		24 => 'ro',
		25 => 'ru',
		27 => 'sk',
		29 => 'sv',
		30 => 'th',
		31 => 'tr',
		34 => 'uk',
		36 => 'sl',
		37 => 'et',
		38 => 'lv',
		39 => 'lt',
		42 => 'vi',
		57 => 'hi',
	);

	/**
	 * Read the description of a book.
	 *
	 * @param string $path Native path of the file.
	 * @return array{protected:bool,cover:array{int,int}|null,metadata:array<string,mixed>}|null
	 *         Whether it is copy protected, where its cover lies (offset and length), and its metadata as the
	 *         EPUB extractor names it. Null when this is no such file.
	 */
	public static function read( string $path ): ?array {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- A bounded read of a local file.
		$file = fopen( $path, 'rb' );
		if ( false === $file ) {
			return null;
		}
		try {
			$first = self::record( $file, 0 );
			$head  = null === $first ? '' : self::bytes( $file, $first[0], min( $first[1], self::MAX_HEADER_BYTES ) );
			// Sixteen bytes of the Palm format, then the header with its own length.
			if ( 'MOBI' !== substr( $head, 16, 4 ) || strlen( $head ) < 132 ) {
				return null;
			}
			$utf8   = 65001 === self::number( $head, 28 );
			$text   = static fn( string $bytes ): string => $utf8 ? $bytes : (string) mb_convert_encoding( $bytes, 'UTF-8', 'Windows-1252' );
			$fields = self::fields( $head );
			$all    = static fn( int $field ): array => array_map( $text, $fields[ $field ] ?? array() );
			$one    = static fn( int $field ): string => $all( $field )[0] ?? '';

			// The corrected title goes before the name that the header itself keeps.
			$title       = $one( 503 );
			$identifiers = array();
			foreach ( $all( 104 ) as $isbn ) {
				$identifiers[] = array(
					'raw'    => $isbn,
					'type'   => 'isbn',
					'scheme' => '',
				);
			}
			if ( 1 === preg_match( '/^B[0-9A-Z]{9}$/D', $one( 113 ) ) ) {
				$identifiers[] = array(
					'raw'    => $one( 113 ),
					'type'   => 'mobi-asin',
					'scheme' => '',
				);
			}
			return array(
				'protected' => 0 !== self::number( $head, 12, 2 ),
				'cover'     => self::cover_record( $file, $head, $fields ),
				'metadata'  => array(
					'title'            => '' !== $title ? $title : $text( substr( $head, self::number( $head, 84 ), min( 1000, self::number( $head, 88 ) ) ) ),
					'authors'          => array_map(
						static fn( string $name ): array => array(
							'name' => $name,
							'role' => '',
						),
						$all( 100 )
					),
					// Older books name it only by the number that Windows has for it.
					'language'         => '' !== $one( 524 ) ? $one( 524 ) : ( self::LANGUAGES[ self::number( $head, 92 ) & 0x3FF ] ?? '' ),
					'publisher'        => $one( 101 ),
					'publication_date' => $one( 106 ),
					'description'      => $one( 103 ),
					'identifiers'      => $identifiers,
				),
			);
		} finally {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Opened above.
			fclose( $file );
		}
	}

	/**
	 * Read the cover of a book.
	 *
	 * @param string $path Native path of the file.
	 * @return string|null Bytes that nobody has proven to be an image, or null.
	 */
	public static function cover( string $path ): ?string {
		$place = self::read( $path )['cover'] ?? null;
		if ( null === $place ) {
			return null;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A bounded read of a local file.
		$bytes = file_get_contents( $path, false, null, $place[0], $place[1] );
		return is_string( $bytes ) && '' !== $bytes ? $bytes : null;
	}

	/**
	 * Where the cover lies.
	 *
	 * @param resource                $file   Open file.
	 * @param string                  $head   First record.
	 * @param array<int,list<string>> $fields Fields of the header.
	 * @return array{int,int}|null Offset and length.
	 */
	private static function cover_record( $file, string $head, array $fields ): ?array {
		$first  = self::number( $head, 108 );
		$number = $fields[201][0] ?? '';
		if ( self::NONE === $first || 4 !== strlen( $number ) || self::NONE === self::number( $number, 0 ) ) {
			return null;
		}
		$place = self::record( $file, $first + self::number( $number, 0 ) );
		return null === $place || $place[1] > self::MAX_COVER_BYTES ? null : $place;
	}

	/**
	 * Read the optional fields that follow the header (EXTH).
	 *
	 * @param string $head First record.
	 * @return array<int,list<string>> Raw values by the number of their field.
	 */
	private static function fields( string $head ): array {
		$at = 16 + self::number( $head, 20 );
		if ( 0 === ( self::number( $head, 128 ) & 0x40 ) || 'EXTH' !== substr( $head, $at, 4 ) ) {
			return array();
		}
		$fields = array();
		$count  = min( self::MAX_FIELDS, self::number( $head, $at + 8 ) );
		$at    += 12;
		for ( $read = 0; $read < $count; $read++ ) {
			$length = self::number( $head, $at + 4 );
			if ( $length < 8 || $at + $length > strlen( $head ) ) {
				break;
			}
			$fields[ self::number( $head, $at ) ][] = substr( $head, $at + 8, $length - 8 );

			$at += $length;
		}
		return $fields;
	}

	/**
	 * Where a record lies: from its offset to the next one's, or to the end of the file.
	 *
	 * @param resource $file  Open file.
	 * @param int      $index Number of the record.
	 * @return array{int,int}|null Offset and length, or null when the file has no such record.
	 */
	private static function record( $file, int $index ): ?array {
		$count = self::number( self::bytes( $file, 76, 2 ), 0, 2 );
		if ( $index >= $count ) {
			return null;
		}
		$list  = self::bytes( $file, 78 + 8 * $index, 16 );
		$start = self::number( $list, 0 );
		$size  = (int) ( fstat( $file )['size'] ?? 0 );
		$end   = $index + 1 < $count ? self::number( $list, 8 ) : $size;
		return $start >= 78 && $start < $end && $end <= $size ? array( $start, $end - $start ) : null;
	}

	/**
	 * Read bytes from a place in the file.
	 *
	 * @param resource $file   Open file.
	 * @param int      $offset Where to begin.
	 * @param int      $length How many.
	 * @return string Fewer, or none, where the file ends before.
	 */
	private static function bytes( $file, int $offset, int $length ): string {
		return $length > 0 && 0 === fseek( $file, $offset ) ? (string) stream_get_contents( $file, $length ) : '';
	}

	/**
	 * A number, highest byte first.
	 *
	 * @param string $bytes Bytes.
	 * @param int    $at    Where it begins.
	 * @param int    $width 2 or 4 bytes.
	 * @return int Zero where the bytes end before.
	 */
	private static function number( string $bytes, int $at, int $width = 4 ): int {
		$part = substr( $bytes, $at, $width );
		return strlen( $part ) === $width ? (int) hexdec( bin2hex( $part ) ) : 0;
	}
}

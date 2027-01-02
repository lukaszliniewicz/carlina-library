<?php
/**
 * Duration and chapters of an MP4 recording (M4A, M4B).
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-free-library-audio-tags.php';

require_once __DIR__ . '/class-free-library-audio-bytes.php';

/**
 * Walk the boxes by their headers. The sample table of a long book's sound is
 * megabytes long and is stepped over, never read.
 */
final class Free_Library_Audio_MP4 {
	/** Boxes looked at in one file. */
	const MAX_BOXES = 1000;
	/** The most a `chpl` box of 255 chapters can hold. */
	const MAX_CHPL_BYTES = 68000;
	/** Bytes of a title that are read: enough for 300 characters. */
	const MAX_TITLE_BYTES = 1200;
	/** Bytes of a tag that are read. */
	const MAX_TAG_BYTES = 16384;

	/**
	 * The file.
	 *
	 * @var Free_Library_Audio_Bytes
	 */
	private $bytes;

	/**
	 * Boxes looked at.
	 *
	 * @var int
	 */
	private $visited = 0;

	/**
	 * Where the picture lies, or null.
	 *
	 * @var array{0:int,1:int}|null
	 */
	private $picture = null;

	/**
	 * Read one file.
	 *
	 * @param Free_Library_Audio_Bytes $bytes The file.
	 */
	public function __construct( Free_Library_Audio_Bytes $bytes ) {
		$this->bytes = $bytes;
	}

	/**
	 * What the file says of itself.
	 *
	 * @param int $most Chapters wanted at most.
	 * @return array{duration:float|null,chapters:list<array{start:float,title:string}>,tags:array<string,string>,picture:bool}
	 * @throws RuntimeException When the file has no readable `moov` box.
	 */
	public function read( int $most ): array {
		$moov = $this->child( 0, $this->bytes->size(), 'moov' );
		if ( null === $moov ) {
			throw new RuntimeException( 'No moov box.' );
		}
		$duration = null;
		$chpl     = null;
		$tracks   = array();
		$list     = null;
		foreach ( $this->boxes( $moov[0], $moov[1] ) as list( $type, $start, $end ) ) {
			if ( 'mvhd' === $type ) {
				$duration = $this->duration( $start );
			} elseif ( 'udta' === $type ) {
				$chpl = $this->child( $start, $end, 'chpl' );
				$list = $this->child( $start, $end, 'meta' );
			} elseif ( 'trak' === $type ) {
				$tracks[] = array( $start, $end );
			}
		}

		$chapters = null === $chpl ? array() : $this->attempt( fn(): array => $this->listed( $chpl[0], $chpl[1], $most ) );
		// The list in `chpl` cannot hold more than 255; a chapter track can.
		if ( array() === $chapters || 255 === count( $chapters ) ) {
			$track    = $this->attempt( fn(): array => $this->tracked( $tracks, $most ) );
			$chapters = count( $track ) > count( $chapters ) ? $track : $chapters;
		}

		$tags = null === $list ? array() : $this->attempt( fn(): array => $this->tags( $list[0], $list[1] ) );
		return array(
			'duration' => $duration,
			'chapters' => $chapters,
			'tags'     => $tags,
			'picture'  => null !== $this->picture,
		);
	}

	/**
	 * The picture, after read() found that there is one.
	 *
	 * @throws RuntimeException When it cannot be read.
	 */
	public function picture(): ?string {
		return null === $this->picture ? null : $this->bytes->get( $this->picture[0], $this->picture[1] - $this->picture[0] );
	}

	/**
	 * The tags in the list of a `meta` box.
	 *
	 * @param int $start Body of the box.
	 * @param int $end   Byte after it.
	 * @return array<string,string>
	 */
	private function tags( int $start, int $end ): array {
		// Most programs give this box a version, QuickTime none.
		$list = $this->child( $start + ( 'hdlr' === $this->bytes->get( $start + 4, 4 ) ? 0 : 4 ), $end, 'ilst' );
		$tags = array();
		foreach ( null === $list ? array() : $this->boxes( $list[0], $list[1] ) as list( $type, $from, $to ) ) {
			$name = Free_Library_Audio_Tags::MP4[ $type ] ?? null;
			if ( null === $name && '----' !== $type && 'covr' !== $type ) {
				continue;
			}
			foreach ( $this->boxes( $from, $to ) as list( $part, $first, $last ) ) {
				if ( 'name' === $part && $last - $first > 4 && $last - $first < 100 ) {
					$name = Free_Library_Audio_Tags::COMMENTS[ strtoupper( $this->bytes->get( $first + 4, $last - $first - 4 ) ) ] ?? null;
				}
				if ( 'data' !== $part || $last - $first <= 8 ) {
					continue;
				}
				if ( 'covr' === $type ) {
					$this->picture ??= array( $first + 8, $last );
				} elseif ( null !== $name ) {
					$value = $this->bytes->get( $first + 8, min( self::MAX_TAG_BYTES, $last - $first - 8 ) );
					// Kind 2 is text in UTF-16, which few programs write. Kind 1 is text in UTF-8.
					if ( 2 === ( $this->bytes->number( $first, 4 ) & 0xffffff ) ) {
						$value = (string) mb_convert_encoding( $value, 'UTF-8', 'UTF-16BE' );
					}
					if ( in_array( $type, array( 'trkn', 'disk' ), true ) ) {
						$value = strlen( $value ) < 4 ? '' : (string) ( 256 * ord( $value[2] ) + ord( $value[3] ) );
					} elseif ( "\xa9mvi" === $type ) {
						$value = (string) (int) hexdec( bin2hex( substr( $value, 0, 4 ) ) );
					}
					if ( '' !== trim( $value ) && '0' !== $value ) {
						$tags[ $name ] ??= $value;
					}
				}
				break;
			}
		}
		return $tags;
	}

	/**
	 * One of the two places where chapters can be. A damaged one, or one that
	 * would cost too much to read, does not take the other with it.
	 *
	 * @template T of array<array-key,mixed>
	 * @param callable():T $read Reads it.
	 * @return T|array{}
	 * @throws RuntimeException When the storage failed, which says nothing about the file.
	 */
	private function attempt( callable $read ): array {
		try {
			return $read();
		} catch ( RuntimeException $error ) {
			if ( $this->bytes->failed() ) {
				throw $error;
			}
			return array();
		}
	}

	/**
	 * The boxes between two places, by their headers.
	 *
	 * @param int $from First byte.
	 * @param int $to   Byte after the last.
	 * @return Generator<int,array{0:string,1:int,2:int}> Type, first byte of the body, byte after it.
	 * @throws RuntimeException For a length that does not fit, and for too many boxes.
	 */
	private function boxes( int $from, int $to ): Generator {
		while ( $to - $from >= 8 ) {
			if ( ++$this->visited > self::MAX_BOXES ) {
				throw new RuntimeException( 'Too many boxes.' );
			}
			$size = $this->bytes->number( $from, 4 );
			$type = $this->bytes->get( $from + 4, 4 );
			$head = 8;
			if ( 1 === $size ) {
				$size = $this->bytes->number( $from + 8, 8 );
				$head = 16;
			} elseif ( 0 === $size ) {
				$size = $to - $from;
			}
			if ( $size < $head || $size > $to - $from ) {
				throw new RuntimeException( 'A box does not fit.' );
			}
			yield array( $type, $from + $head, $from + $size );
			$from += $size;
		}
	}

	/**
	 * The first box of a type between two places.
	 *
	 * @param int    $from   First byte.
	 * @param int    $to     Byte after the last.
	 * @param string $wanted Type.
	 * @return array{0:int,1:int}|null Its body.
	 */
	private function child( int $from, int $to, string $wanted ): ?array {
		foreach ( $this->boxes( $from, $to ) as list( $type, $start, $end ) ) {
			if ( $type === $wanted ) {
				return array( $start, $end );
			}
		}
		return null;
	}

	/**
	 * The box at the end of a path of types.
	 *
	 * @param array{0:int,1:int} $box  Where to begin.
	 * @param string             ...$path Types, outermost first.
	 * @return array{0:int,1:int}
	 * @throws RuntimeException When one is missing.
	 */
	private function down( array $box, string ...$path ): array {
		foreach ( $path as $type ) {
			$box = $this->child( $box[0], $box[1], $type );
			if ( null === $box ) {
				throw new RuntimeException( 'A box is missing.' );
			}
		}
		return $box;
	}

	/**
	 * Seconds, as the movie header says.
	 *
	 * @param int $start Body of `mvhd`.
	 */
	private function duration( int $start ): ?float {
		$long  = 1 === $this->bytes->number( $start, 1 );
		$scale = $this->bytes->number( $start + ( $long ? 20 : 12 ), 4 );
		$raw   = $this->bytes->get( $start + ( $long ? 24 : 16 ), $long ? 8 : 4 );
		// All ones means that the length is not known.
		if ( 0 === $scale || str_repeat( "\xff", strlen( $raw ) ) === $raw ) {
			return null;
		}
		$units = $this->bytes->number( $start + ( $long ? 24 : 16 ), strlen( $raw ) );
		return $units > 0 ? $units / $scale : null;
	}

	/**
	 * The chapters of a `chpl` box.
	 *
	 * @param int $start Body.
	 * @param int $end   Byte after it.
	 * @param int $most  Chapters wanted at most.
	 * @return list<array{start:float,title:string}>
	 * @throws RuntimeException When the box is not what it says.
	 */
	private function listed( int $start, int $end, int $most ): array {
		if ( $end - $start > self::MAX_CHPL_BYTES ) {
			throw new RuntimeException( 'The chapter list is too large.' );
		}
		$box     = Free_Library_Audio_Bytes::of_string( $this->bytes->get( $start, $end - $start ) );
		$version = $box->number( 0, 1 );
		if ( $version > 1 ) {
			throw new RuntimeException( 'Unknown chapter list.' );
		}
		$at       = 1 === $version ? 8 : 4;
		$count    = min( $box->number( $at++, 1 ), $most );
		$chapters = array();
		for ( $i = 0; $i < $count; $i++ ) {
			// Starts are counted in units of 100 nanoseconds.
			$begins     = $box->number( $at, 8 );
			$length     = $box->number( $at + 8, 1 );
			$chapters[] = array(
				'start' => $begins / 10000000,
				'title' => $box->get( $at + 9, $length ),
			);
			$at        += 9 + $length;
		}
		return $chapters;
	}

	/**
	 * The chapters of the text track that another track names as its chapters.
	 *
	 * @param list<array{0:int,1:int}> $tracks Bodies of the `trak` boxes.
	 * @param int                      $most   Chapters wanted at most.
	 * @return list<array{start:float,title:string}>
	 */
	private function tracked( array $tracks, int $most ): array {
		$by_id  = array();
		$wanted = 0;
		foreach ( $tracks as $track ) {
			$header = $this->down( $track, 'tkhd' );
			$id     = $this->bytes->number( $header[0] + ( 1 === $this->bytes->number( $header[0], 1 ) ? 20 : 12 ), 4 );
			$by_id[ $id ] = $track;
			$reference    = $this->child( $track[0], $track[1], 'tref' );
			$named        = null === $reference ? null : $this->child( $reference[0], $reference[1], 'chap' );
			if ( null !== $named && 0 === $wanted ) {
				$wanted = $this->bytes->number( $named[0], 4 );
			}
		}
		return isset( $by_id[ $wanted ] ) ? $this->samples( $by_id[ $wanted ], $most ) : array();
	}

	/**
	 * Each sample of a chapter track is one title; the sample tables say where
	 * it lies and when it begins.
	 *
	 * @param array{0:int,1:int} $track Body of the `trak` box.
	 * @param int                $most  Chapters wanted at most.
	 * @return list<array{start:float,title:string}>
	 * @throws RuntimeException When the tables do not agree with the file.
	 */
	private function samples( array $track, int $most ): array {
		$media  = $this->down( $track, 'mdia' );
		$header = $this->down( $media, 'mdhd' );
		$scale  = $this->bytes->number( $header[0] + ( 1 === $this->bytes->number( $header[0], 1 ) ? 20 : 12 ), 4 );
		$table  = $this->down( $media, 'minf', 'stbl' );
		if ( 0 === $scale ) {
			throw new RuntimeException( 'No time scale.' );
		}

		$box   = $this->down( $table, 'stsz' );
		$same  = $this->bytes->number( $box[0] + 4, 4 );
		$count = min( $this->bytes->number( $box[0] + 8, 4 ), $most );
		$sizes = 0 === $same ? $this->column( $box, 12, $count, 4 ) : array_fill( 0, $count, $same );

		// How long each sample lasts, as runs of equal lengths.
		$box    = $this->down( $table, 'stts' );
		$runs   = min( $this->bytes->number( $box[0] + 4, 4 ), $count );
		$starts = array();
		$time   = 0;
		for ( $run = 0; $run < $runs && count( $starts ) < $count; $run++ ) {
			$times = min( $this->bytes->number( $box[0] + 8 + 8 * $run, 4 ), $count - count( $starts ) );
			$lasts = $this->bytes->number( $box[0] + 12 + 8 * $run, 4 );
			for ( $i = 0; $i < $times; $i++ ) {
				$starts[] = $time / $scale;
				$time    += $lasts;
			}
		}

		// Where the chunks are, and how many samples each holds.
		$box     = $this->child( $table[0], $table[1], 'stco' );
		$width   = null === $box ? 8 : 4;
		$box     = $box ?? $this->down( $table, 'co64' );
		$offsets = $this->column( $box, 8, min( $this->bytes->number( $box[0] + 4, 4 ), $count ), $width );
		$box     = $this->down( $table, 'stsc' );
		$holds   = array();
		$entries = min( $this->bytes->number( $box[0] + 4, 4 ), $count );
		for ( $entry = 0; $entry < $entries; $entry++ ) {
			$holds[ $this->bytes->number( $box[0] + 8 + 12 * $entry, 4 ) ] = $this->bytes->number( $box[0] + 12 + 12 * $entry, 4 );
		}

		$chapters = array();
		$sample   = 0;
		$each     = 0;
		foreach ( $offsets as $chunk => $at ) {
			$each = $holds[ $chunk + 1 ] ?? $each;
			for ( $i = 0; $i < $each && $sample < count( $starts ); $i++, $sample++ ) {
				$chapters[] = array(
					'start' => $starts[ $sample ],
					'title' => $this->title( $at, $sizes[ $sample ] ),
				);
				$at        += $sizes[ $sample ];
			}
		}
		return $chapters;
	}

	/**
	 * A column of numbers from a sample table.
	 *
	 * @param array{0:int,1:int} $box   Body of the box.
	 * @param int                $skip  Bytes before the numbers.
	 * @param int                $count How many to read.
	 * @param int                $width Bytes each.
	 * @return list<int>
	 * @throws RuntimeException When the box is too short for them.
	 */
	private function column( array $box, int $skip, int $count, int $width ): array {
		if ( $skip + $count * $width > $box[1] - $box[0] ) {
			throw new RuntimeException( 'A table is too short.' );
		}
		$numbers = array();
		for ( $i = 0; $i < $count; $i++ ) {
			$numbers[] = $this->bytes->number( $box[0] + $skip + $i * $width, $width );
		}
		return $numbers;
	}

	/**
	 * The title in one sample: a length of two bytes, then UTF-8, or UTF-16
	 * with a byte order mark.
	 *
	 * @param int $at   Where the sample begins.
	 * @param int $size Its size.
	 * @throws RuntimeException When it is not in the file.
	 */
	private function title( int $at, int $size ): string {
		$length = min( $this->bytes->number( $at, 2 ), $size - 2, self::MAX_TITLE_BYTES );
		$text   = $this->bytes->get( $at + 2, max( 0, $length ) );
		$mark   = substr( $text, 0, 2 );
		if ( "\xfe\xff" === $mark || "\xff\xfe" === $mark ) {
			return (string) mb_convert_encoding( substr( $text, 2 ), 'UTF-8', "\xfe\xff" === $mark ? 'UTF-16BE' : 'UTF-16LE' );
		}
		return $text;
	}
}

<?php
/**
 * Duration and chapters of an MP3 recording.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-free-library-audio-tags.php';

require_once __DIR__ . '/class-free-library-audio-bytes.php';

/**
 * Chapters are the CHAP frames of an ID3v2.3 or 2.4 tag, in the order of their
 * starts; a CTOC frame adds nothing to that. The duration is what a TLEN frame
 * or the Xing header of the first MPEG frame says, or else what the frames at
 * three places of the file let one expect.
 */
final class Free_Library_Audio_MP3 {
	/** Frames looked at in one tag, those inside chapters included. */
	const MAX_FRAMES = 8000;
	/** Largest unsynchronised frame that is read in one piece. */
	const MAX_DECODED_BYTES = 65536;
	/** Bytes of a title that are read: enough for 300 characters. */
	const MAX_TITLE_BYTES = 1204;
	/** Bytes in which frames are measured, at each of three places. */
	const MEASURED_BYTES = 16384;
	/** Kilobits a second of a layer III frame by its index, for version 1 and for versions 2 and 2.5. */
	const BITRATES = array(
		1 => array( 0, 32, 40, 48, 56, 64, 80, 96, 112, 128, 160, 192, 224, 256, 320 ),
		2 => array( 0, 8, 16, 24, 32, 40, 48, 56, 64, 80, 96, 112, 128, 144, 160 ),
	);

	/**
	 * The file.
	 *
	 * @var Free_Library_Audio_Bytes
	 */
	private $bytes;

	/**
	 * Frames looked at.
	 *
	 * @var int
	 */
	private $visited = 0;

	/**
	 * Where the first picture is, as frames() and body() take it, or null.
	 *
	 * @var array{0:Free_Library_Audio_Bytes,1:int,2:int,3:int,4:int,5:bool}|null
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
	 * @throws RuntimeException When the storage fails.
	 */
	public function read( int $most ): array {
		$found = array(
			'duration' => null,
			'chapters' => array(),
			'tags'     => array(),
		);
		$sound = 0;
		try {
			if ( $this->bytes->size() >= 10 && 'ID3' === $this->bytes->get( 0, 3 ) ) {
				$version = $this->bytes->number( 3, 1 );
				$flags   = $this->bytes->number( 5, 1 );
				$size    = $this->syncsafe( $this->bytes->get( 6, 4 ) );
				$sound   = 10 + $size + ( 4 === $version && ( $flags & 0x10 ) ? 10 : 0 );
				if ( 3 === $version || 4 === $version ) {
					$found = $this->tag( $version, $flags, $size, $most );
				}
			}
		} catch ( RuntimeException $error ) {
			if ( $this->bytes->failed() ) {
				throw $error;
			}
		}
		try {
			$found['duration'] = $this->counted( $sound ) ?? $this->agreed( $found['duration'], $this->expected( $sound ) );
		} catch ( RuntimeException $error ) {
			if ( $this->bytes->failed() ) {
				throw $error;
			}
		}
		$found['picture'] = null !== $this->picture;
		return $found;
	}

	/**
	 * The picture, after read() found that there is one.
	 *
	 * @throws RuntimeException When it cannot be read.
	 */
	public function picture(): ?string {
		$body = null === $this->picture ? null : $this->body( ...$this->picture );
		if ( null === $body || $body[2] - $body[1] < 8 ) {
			return null;
		}
		// The encoding, the kind of image, the kind of picture, a description, then the bytes.
		$head = $body[0]->get( $body[1], min( 1024, $body[2] - $body[1] ) );
		$wide = in_array( ord( $head[0] ), array( 1, 2 ), true );
		$at   = strpos( $head, "\0", 1 );
		if ( false === $at ) {
			return null;
		}
		$at += 2;
		if ( $wide ) {
			while ( $at + 1 < strlen( $head ) && "\0\0" !== substr( $head, $at, 2 ) ) {
				$at += 2;
			}
		} else {
			$end = strpos( $head, "\0", $at );
			$at  = false === $end ? strlen( $head ) : $end;
		}
		$at += $body[1] + ( $wide ? 2 : 1 );
		return $at < $body[2] ? $body[0]->get( $at, $body[2] - $at ) : null;
	}

	/**
	 * The chapters, the stated length and the tags.
	 *
	 * @param int $version 3 or 4.
	 * @param int $flags   Flags of the tag.
	 * @param int $size    Size after its header.
	 * @param int $most    Chapters wanted at most.
	 * @return array{duration:float|null,chapters:list<array{start:float,title:string}>,tags:array<string,string>}
	 */
	private function tag( int $version, int $flags, int $size, int $most ): array {
		$tag  = $this->bytes;
		$from = 10;
		$to   = 10 + $size;
		// Version 2.3 unsynchronises the whole tag, frame sizes counting what is left
		// after undoing it. Version 2.4 does it frame by frame.
		if ( 3 === $version && ( $flags & 0x80 ) ) {
			$tag  = Free_Library_Audio_Bytes::of_string( $this->resynchronised( $this->bytes->get( 10, $size ) ) );
			$from = 0;
			$to   = $tag->size();
		}
		if ( $flags & 0x40 ) {
			// 2.3 does not count the four bytes of the size itself; 2.4 does.
			$from += 3 === $version ? 4 + $tag->number( $from, 4 ) : max( 6, $this->syncsafe( $tag->get( $from, 4 ) ) );
		}
		$all      = 4 === $version && ( $flags & 0x80 );
		$duration = null;
		$chapters = array();
		$tags     = array();
		try {
			foreach ( $this->frames( $tag, $from, $to, $version ) as list( $id, $start, $end, $format ) ) {
				if ( 'APIC' === $id ) {
					$this->picture ??= array( $tag, $start, $end, $version, $format, $all );
					continue;
				}
				$name = Free_Library_Audio_Tags::ID3[ $id ] ?? null;
				if ( null === $name && ! in_array( $id, array( 'TLEN', 'TXXX' ), true ) && ( 'CHAP' !== $id || count( $chapters ) >= $most ) ) {
					continue;
				}
				$body = $this->body( $tag, $start, $end, $version, $format, $all );
				if ( null === $body ) {
					continue;
				}
				if ( 'CHAP' !== $id && 'TLEN' !== $id ) {
					$texts = $this->texts( $body[0], $body[1], $body[2] );
					$name  = $name ?? Free_Library_Audio_Tags::COMMENTS[ strtoupper( trim( $texts[0] ) ) ] ?? null;
					// The first text of a TXXX is its name. Several people are several texts.
					$values = array_map( static fn( string $text ): string => trim( str_replace( "\u{FEFF}", '', $text ) ), 'TXXX' === $id ? array_slice( $texts, 1 ) : $texts );
					$value  = in_array( $name, Free_Library_Audio_Tags::PEOPLE, true ) ? implode( '; ', array_filter( $values ) ) : ( $values[0] ?? '' );
					if ( null !== $name && '' !== trim( $value ) ) {
						$tags[ $name ] ??= $value;
					}
					continue;
				}
				if ( 'TLEN' === $id ) {
					$length   = trim( $this->text( $body[0], $body[1], $body[2] ) );
					$duration = preg_match( '/^[1-9][0-9]{0,11}$/D', $length ) ? (int) $length / 1000 : $duration;
					continue;
				}
				$chapter = $this->chapter( $body[0], $body[1], $body[2], $version );
				if ( null !== $chapter ) {
					$chapters[] = $chapter;
				}
			}
		} catch ( RuntimeException $error ) {
			// What was read before the damage stands.
			if ( $this->bytes->failed() ) {
				throw $error;
			}
		}
		usort( $chapters, static fn( array $a, array $b ): int => $a['start'] <=> $b['start'] );
		return array(
			'duration' => $duration,
			'chapters' => $chapters,
			'tags'     => $tags,
		);
	}

	/**
	 * The frames between two places, by their headers: a picture is stepped over.
	 *
	 * @param Free_Library_Audio_Bytes $tag     Where the frames are.
	 * @param int                      $from    First byte.
	 * @param int                      $to      Byte after the last.
	 * @param int                      $version 3 or 4.
	 * @return Generator<int,array{0:string,1:int,2:int,3:int}> Name, body, byte after it, format flags.
	 * @throws RuntimeException For a length that does not fit, and for too many frames.
	 */
	private function frames( Free_Library_Audio_Bytes $tag, int $from, int $to, int $version ): Generator {
		while ( $to - $from >= 10 ) {
			$id = $tag->get( $from, 4 );
			// Padding, or something that is not a frame.
			if ( ! preg_match( '/^[A-Z0-9]{4}$/D', $id ) ) {
				return;
			}
			if ( ++$this->visited > self::MAX_FRAMES ) {
				throw new RuntimeException( 'Too many frames.' );
			}
			$raw = $tag->get( $from + 4, 4 );
			// 2.4 sizes leave the top bit of each byte free; some writers store a plain number.
			$size = 4 === $version && ! preg_match( '/[\x80-\xff]/', $raw ) ? $this->syncsafe( $raw ) : $tag->number( $from + 4, 4 );
			if ( $size > $to - $from - 10 ) {
				throw new RuntimeException( 'A frame does not fit.' );
			}
			yield array( $id, $from + 10, $from + 10 + $size, $tag->number( $from + 9, 1 ) );
			$from += 10 + $size;
		}
	}

	/**
	 * Where the content of a frame can be read as it was written.
	 *
	 * @param Free_Library_Audio_Bytes $tag     Where the frame is.
	 * @param int                      $start   First byte of its body.
	 * @param int                      $end     Byte after it.
	 * @param int                      $version 3 or 4.
	 * @param int                      $format  Format flags of the frame.
	 * @param bool                     $all     Whether a 2.4 tag says that every frame is unsynchronised.
	 * @return array{0:Free_Library_Audio_Bytes,1:int,2:int}|null Null when compressed, encrypted or too large to decode.
	 */
	private function body( Free_Library_Audio_Bytes $tag, int $start, int $end, int $version, int $format, bool $all ): ?array {
		if ( $format & ( 4 === $version ? 0x0c : 0xc0 ) ) {
			return null;
		}
		if ( $format & ( 4 === $version ? 0x40 : 0x20 ) ) {
			++$start;
		}
		if ( 4 === $version && ( $format & 0x01 ) ) {
			$start += 4;
		}
		if ( $start > $end ) {
			return null;
		}
		if ( 4 === $version && ( $all || ( $format & 0x02 ) ) ) {
			if ( $end - $start > self::MAX_DECODED_BYTES ) {
				return null;
			}
			$decoded = Free_Library_Audio_Bytes::of_string( $this->resynchronised( $tag->get( $start, $end - $start ) ) );
			return array( $decoded, 0, $decoded->size() );
		}
		return array( $tag, $start, $end );
	}

	/**
	 * One CHAP frame: a name, start and end in milliseconds and two byte
	 * offsets, then frames of which TIT2 is the title.
	 *
	 * @param Free_Library_Audio_Bytes $tag     Where the content is.
	 * @param int                      $start   First byte.
	 * @param int                      $end     Byte after it.
	 * @param int                      $version 3 or 4.
	 * @return array{start:float,title:string}|null
	 */
	private function chapter( Free_Library_Audio_Bytes $tag, int $start, int $end, int $version ): ?array {
		$name = strpos( $tag->get( $start, min( 256, $end - $start ) ), "\0" );
		if ( false === $name || $start + $name + 17 > $end ) {
			return null;
		}
		$times  = $start + $name + 1;
		$begins = $tag->number( $times, 4 );
		// All ones: the chapter is given by its byte offset only.
		if ( 0xffffffff === $begins ) {
			return null;
		}
		$title = '';
		foreach ( $this->frames( $tag, $times + 16, $end, $version ) as list( $id, $from, $to, $format ) ) {
			$body = 'TIT2' === $id ? $this->body( $tag, $from, $to, $version, $format, false ) : null;
			if ( null !== $body ) {
				$title = $this->text( $body[0], $body[1], $body[2] );
				break;
			}
		}
		return array(
			'start' => $begins / 1000,
			'title' => $title,
		);
	}

	/**
	 * The first string of a text frame, in UTF-8.
	 *
	 * @param Free_Library_Audio_Bytes $tag   Where the content is.
	 * @param int                      $start First byte, which names the encoding.
	 * @param int                      $end   Byte after the content.
	 */
	private function text( Free_Library_Audio_Bytes $tag, int $start, int $end ): string {
		return $this->texts( $tag, $start, $end )[0];
	}

	/**
	 * The strings of a text frame, in UTF-8.
	 *
	 * @param Free_Library_Audio_Bytes $tag   Where the content is.
	 * @param int                      $start First byte, which names the encoding.
	 * @param int                      $end   Byte after the content.
	 * @return non-empty-list<string>
	 */
	private function texts( Free_Library_Audio_Bytes $tag, int $start, int $end ): array {
		if ( $end - $start < 2 ) {
			return array( '' );
		}
		$encoding = $tag->number( $start, 1 );
		$text     = $tag->get( $start + 1, min( $end - $start - 1, self::MAX_TITLE_BYTES ) );
		if ( 1 === $encoding || 2 === $encoding ) {
			$from = 'UTF-16BE';
			$mark = substr( $text, 0, 2 );
			if ( "\xff\xfe" === $mark || "\xfe\xff" === $mark ) {
				$from = "\xff\xfe" === $mark ? 'UTF-16LE' : 'UTF-16BE';
				$text = substr( $text, 2 );
			}
			$text = (string) mb_convert_encoding( substr( $text, 0, strlen( $text ) & ~1 ), 'UTF-8', $from );
		} elseif ( 0 === $encoding ) {
			$text = (string) mb_convert_encoding( $text, 'UTF-8', 'ISO-8859-1' );
		}
		return explode( "\0", $text );
	}

	/**
	 * Seconds, from the number of MPEG frames that a Xing or Info header states.
	 *
	 * @param int $from Where the sound begins.
	 */
	private function counted( int $from ): ?float {
		$length = min( 4096, $this->bytes->size() - $from );
		if ( $length < 4 ) {
			return null;
		}
		$head = $this->bytes->get( $from, $length );
		if ( ! preg_match( '/\xff[\xe2\xe3\xf2\xf3\xfa\xfb][\x00-\xfb]./s', $head, $match, PREG_OFFSET_CAPTURE ) ) {
			return null;
		}
		list( $frame, $at ) = $match[0];
		$version            = ( ord( $frame[1] ) >> 3 ) & 3;
		$rate               = ( ord( $frame[2] ) >> 2 ) & 3;
		if ( 3 === $rate ) {
			return null;
		}
		$full = 3 === $version;
		$mono = 3 === ( ord( $frame[3] ) >> 6 );
		// The header follows the side information, whose length depends on both.
		$side   = $full ? ( $mono ? 17 : 32 ) : ( $mono ? 9 : 17 );
		$marker = $at + 4 + $side + ( ( ord( $frame[1] ) & 1 ) ? 0 : 2 );
		$header = substr( $head, $marker, 12 );
		if ( 12 !== strlen( $header ) || ! in_array( substr( $header, 0, 4 ), array( 'Xing', 'Info' ), true ) || ! ( ord( $header[7] ) & 1 ) ) {
			return null;
		}
		$frames     = Free_Library_Audio_Bytes::of_string( $header )->number( 8, 4 );
		$per_second = array( 44100, 48000, 32000 )[ $rate ] >> ( $full ? 0 : ( 2 === $version ? 1 : 2 ) );
		return $frames > 0 ? $frames * ( $full ? 1152 : 576 ) / $per_second : null;
	}

	/**
	 * The length that the tag states, unless the sound says otherwise: a piece cut from a longer file keeps the tag of the whole.
	 *
	 * @param float|null $stated   Seconds in the tag.
	 * @param float|null $expected Seconds that the sound seems to last.
	 */
	private function agreed( ?float $stated, ?float $expected ): ?float {
		return null === $stated || ( null !== $expected && abs( $stated - $expected ) > $expected / 4 ) ? $expected : $stated;
	}

	/**
	 * Seconds, from what the frames at the beginning, in the middle and at the end
	 * of the sound take up. Exact where all are alike, and close where they are not.
	 *
	 * @param int $from Where the sound begins.
	 */
	private function expected( int $from ): ?float {
		$sound = $this->bytes->size() - $from;
		if ( $sound < 4 ) {
			return null;
		}
		$length  = min( self::MEASURED_BYTES, $sound );
		$seconds = 0.0;
		$bytes   = 0;
		foreach ( array_unique( array( $from, $from + intdiv( $sound - $length, 2 ), $from + $sound - $length ) ) as $at ) {
			list( $lasts, $takes ) = self::measured( $this->bytes->get( $at, $length ) );
			$seconds              += $lasts;
			$bytes                += $takes;
		}
		return $bytes > 0 ? $sound * $seconds / $bytes : null;
	}

	/**
	 * How long the frames of a piece last, and the bytes they take.
	 *
	 * Any bytes may look like a header. Sound is where one leads to another of its kind.
	 *
	 * @param string $piece Bytes from anywhere within the sound.
	 * @return array{0:float,1:int}
	 */
	private static function measured( string $piece ): array {
		$begin = strpos( $piece, "\xff" );
		while ( false !== $begin ) {
			$at      = $begin;
			$count   = 0;
			$seconds = 0.0;
			$first   = self::frame( substr( $piece, $at, 4 ) );
			$frame   = $first;
			while ( null !== $first && null !== $frame && $first[2] === $frame[2] ) {
				++$count;
				$seconds += $frame[0];
				$at      += $frame[1];
				$frame    = self::frame( substr( $piece, $at, 4 ) );
			}
			// The last one may reach beyond the piece. It is counted whole, with its bytes.
			if ( $count > 1 ) {
				return array( $seconds, $at - $begin );
			}
			$begin = strpos( $piece, "\xff", $begin + 1 );
		}
		return array( 0.0, 0 );
	}

	/**
	 * Seconds and bytes of a layer III frame, and its kind, which is the same in a whole recording.
	 *
	 * @param string $header Its first four bytes.
	 * @return array{0:float,1:int,2:int}|null Null when it is none.
	 */
	private static function frame( string $header ): ?array {
		if ( 4 !== strlen( $header ) ) {
			return null;
		}
		$second  = ord( $header[1] );
		$third   = ord( $header[2] );
		$version = ( $second >> 3 ) & 3;
		$rate    = ( $third >> 2 ) & 3;
		$bits    = self::BITRATES[ 3 === $version ? 1 : 2 ][ $third >> 4 ] ?? 0;
		if ( "\xff" !== $header[0] || 0xe2 !== ( $second & 0xe6 ) || 1 === $version || 3 === $rate || 0 === $bits ) {
			return null;
		}
		$samples    = 3 === $version ? 1152 : 576;
		$per_second = array( 44100, 48000, 32000 )[ $rate ] >> ( 3 === $version ? 0 : ( 2 === $version ? 1 : 2 ) );
		return array( $samples / $per_second, intdiv( $samples * 125 * $bits, $per_second ) + ( ( $third >> 1 ) & 1 ), 4 * $version + $rate );
	}

	/**
	 * Undo unsynchronisation, which puts a zero byte after each 0xFF.
	 *
	 * @param string $content Unsynchronised bytes.
	 */
	private function resynchronised( string $content ): string {
		return str_replace( "\xff\x00", "\xff", $content );
	}

	/**
	 * A number of four bytes that use seven bits each.
	 *
	 * @param string $raw Four bytes.
	 * @throws RuntimeException When a top bit is set.
	 */
	private function syncsafe( string $raw ): int {
		if ( preg_match( '/[\x80-\xff]/', $raw ) ) {
			throw new RuntimeException( 'Not a size.' );
		}
		return ( ord( $raw[0] ) << 21 ) | ( ord( $raw[1] ) << 14 ) | ( ord( $raw[2] ) << 7 ) | ord( $raw[3] );
	}
}

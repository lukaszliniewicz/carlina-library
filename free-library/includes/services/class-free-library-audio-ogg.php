<?php
/**
 * Length, chapters and tags of an Ogg file with Opus or Vorbis sound (ADR-0238).
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-free-library-audio-bytes.php';
require_once __DIR__ . '/class-free-library-audio-tags.php';

/**
 * The second packet of the stream holds the comments. It runs over pages of up
 * to 64 KiB, whose headers lie between its bytes, and a picture in it can take
 * most of them: only the headers of those pages are read. The length is what
 * the last page counts.
 */
final class Free_Library_Audio_Ogg {
	/** Bytes at the end of the file in which the last page begins. */
	const TAIL_BYTES = 65536;
	/** Comments looked at. */
	const MAX_COMMENTS = 5000;
	/** Longest comment that is read. */
	const MAX_COMMENT_BYTES = 16384;
	/** Samples a second that Opus counts in, whatever it was made of. */
	const OPUS_RATE = 48000;

	/**
	 * The file.
	 *
	 * @var Free_Library_Audio_Bytes
	 */
	private $bytes;

	/**
	 * Pieces of the comment packet found so far: where it goes on in the file, its length there, and how much of the packet lies before.
	 *
	 * @var list<array{0:int,1:int,2:int}>
	 */
	private $pieces = array();

	/**
	 * The piece that was read last. Comments are read one after another, and a file may have cut them into very many.
	 *
	 * @var int
	 */
	private $near = 0;

	/**
	 * Where the next page begins, or null when the packet has ended.
	 *
	 * @var int|null
	 */
	private $next = null;

	/**
	 * Where the picture lies within the comment packet, as base64.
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
	 * @throws RuntimeException When it is no such file, or the storage fails.
	 */
	public function read( int $most ): array {
		$first = $this->page( 0 );
		$head  = $this->bytes->get( $first['body'], min( 30, $first['end'] - $first['body'] ) );
		if ( str_starts_with( $head, 'OpusHead' ) && strlen( $head ) >= 12 ) {
			$rate  = self::OPUS_RATE;
			$skip  = ord( $head[10] ) | ( ord( $head[11] ) << 8 );
			$start = 8;
		} elseif ( str_starts_with( $head, "\x01vorbis" ) && strlen( $head ) >= 16 ) {
			$rate  = self::little( substr( $head, 12, 4 ) );
			$skip  = 0;
			$start = 7;
		} else {
			throw new RuntimeException( 'Neither Opus nor Vorbis.' );
		}
		$last  = $rate > 0 ? $this->last_position( $first['serial'] ) : null;
		$found = array(
			'duration' => null === $last || $last <= $skip ? null : ( $last - $skip ) / $rate,
			'chapters' => array(),
			'tags'     => array(),
			'picture'  => false,
		);
		try {
			$this->next = $first['end'];
			$comments   = $this->comments( $start );
		} catch ( RuntimeException $error ) {
			if ( $this->bytes->failed() ) {
				throw $error;
			}
			$comments = array();
		}
		$found['tags']     = Free_Library_Audio_Tags::of_comments( $comments );
		$found['chapters'] = Free_Library_Audio_Tags::chapters_of_comments( $comments, $most );
		$found['picture']  = null !== $this->picture;
		return $found;
	}

	/**
	 * The picture, after read() found that there is one.
	 *
	 * @throws RuntimeException When it cannot be read.
	 */
	public function picture(): ?string {
		if ( null === $this->picture ) {
			return null;
		}
		$block = base64_decode( $this->packet( $this->picture[0], $this->picture[1] ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- How Ogg files carry pictures.
		return false === $block ? null : Free_Library_Audio_Tags::picture_of_block( $block );
	}

	/**
	 * The header of a page.
	 *
	 * @param int $at Where it begins.
	 * @return array{serial:string,body:int,end:int,ends:bool,lengths:list<int>} With the lengths of its segments, and whether a packet ends in it.
	 * @throws RuntimeException When there is none.
	 */
	private function page( int $at ): array {
		$head = $this->bytes->get( $at, 27 );
		if ( ! str_starts_with( $head, "OggS\0" ) ) {
			throw new RuntimeException( 'No page.' );
		}
		$count   = ord( $head[26] );
		$lengths = 0 === $count ? array() : array_map( 'ord', str_split( $this->bytes->get( $at + 27, $count ) ) );
		return array(
			'serial'  => substr( $head, 14, 4 ),
			'body'    => $at + 27 + $count,
			'end'     => $at + 27 + $count + array_sum( $lengths ),
			'ends'    => array() !== array_filter( $lengths, static fn( int $length ): bool => $length < 255 ),
			'lengths' => $lengths,
		);
	}

	/**
	 * Samples up to the end of the last page of the stream.
	 *
	 * @param string $serial Number of the stream.
	 * @return int|null Null where none is found, and where another stream begins behind this one: the file lasts longer then.
	 */
	private function last_position( string $serial ): ?int {
		$from = max( 0, $this->bytes->size() - self::TAIL_BYTES );
		$tail = $this->bytes->get( $from, $this->bytes->size() - $from );
		for ( $at = strrpos( $tail, "OggS\0" ); false !== $at; $at = 0 === $at ? false : strrpos( substr( $tail, 0, $at ), "OggS\0" ) ) {
			$position = substr( $tail, $at + 6, 8 );
			if ( strlen( $tail ) - $at >= 27 && substr( $tail, $at + 14, 4 ) !== $serial && ( ord( $tail[ $at + 5 ] ) & 2 ) ) {
				return null;
			}
			if ( strlen( $tail ) - $at >= 27 && substr( $tail, $at + 14, 4 ) === $serial && str_repeat( "\xff", 8 ) !== $position && ord( $position[7] ) < 0x80 ) {
				return self::little( $position );
			}
		}
		return null;
	}

	/**
	 * Every comment but the picture.
	 *
	 * @param int $at Where the list begins in its packet.
	 * @return list<array{0:string,1:string}> Names in capitals, and values.
	 */
	private function comments( int $at ): array {
		$at      += 4 + self::little( $this->packet( $at, 4 ) );
		$count    = min( self::MAX_COMMENTS, self::little( $this->packet( $at, 4 ) ) );
		$at      += 4;
		$comments = array();
		while ( $count-- > 0 ) {
			$length = self::little( $this->packet( $at, 4 ) );
			$at    += 4;
			$start  = $this->packet( $at, min( 64, $length ) );
			$name   = strtoupper( strstr( $start, '=', true ) ?: '' ); // phpcs:ignore Universal.Operators.DisallowShortTernary.Found -- A comment without a name.
			$skip   = strlen( $name ) + 1;
			if ( 'METADATA_BLOCK_PICTURE' === $name ) {
				$this->picture ??= array( $at + $skip, $length - $skip );
			} elseif ( '' !== $name && $length <= self::MAX_COMMENT_BYTES ) {
				$comments[] = array( $name, substr( $this->packet( $at, $length ), $skip ) );
			}
			$at += $length;
		}
		return $comments;
	}

	/**
	 * Bytes of the comment packet, over the pages it lies in.
	 *
	 * @param int $start  First byte within the packet.
	 * @param int $length Number of bytes.
	 * @throws RuntimeException When the packet is shorter.
	 */
	private function packet( int $start, int $length ): string {
		$content = '';
		while ( $this->near > 0 && $this->pieces[ $this->near ][2] > $start ) {
			--$this->near;
		}
		for ( $index = $this->near; strlen( $content ) < $length; $index++ ) {
			if ( ! isset( $this->pieces[ $index ] ) ) {
				if ( null === $this->next ) {
					throw new RuntimeException( 'The comments are shorter than they say.' );
				}
				$page  = $this->page( $this->next );
				$holds = 0;
				foreach ( $page['lengths'] as $segment ) {
					$holds += $segment;
					if ( $segment < 255 ) {
						break;
					}
				}
				$last           = end( $this->pieces );
				$this->pieces[] = array( $page['body'], $holds, $last ? $last[1] + $last[2] : 0 );
				$this->next     = $page['ends'] ? null : $page['end'];
			}
			$this->near                  = $index;
			list( $at, $holds, $before ) = $this->pieces[ $index ];
			$from                        = $start + strlen( $content ) - $before;
			if ( $from < $holds ) {
				$content .= $this->bytes->get( $at + $from, min( $holds - $from, $length - strlen( $content ) ) );
			}
		}
		return $content;
	}

	/**
	 * A number, the least significant byte first.
	 *
	 * @param string $raw Up to eight bytes.
	 */
	private static function little( string $raw ): int {
		$value = 0;
		foreach ( array_reverse( str_split( $raw ) ) as $byte ) {
			$value = ( $value << 8 ) | ord( $byte );
		}
		return $value;
	}
}

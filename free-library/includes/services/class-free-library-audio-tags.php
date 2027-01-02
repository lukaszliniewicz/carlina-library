<?php
/**
 * One set of names for the tags of every kind of recording (ADR-0238).
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Several people are joined with semicolons. Names: title, album, artist, album_artist, composer, narrator, track, disc,
 * language, publisher, date, series, series_part, isbn and description. The
 * first value of a name counts. Values are as they stand in the file.
 */
final class Free_Library_Audio_Tags {
	/** What Ogg files, and free fields of the others, call them. */
	const COMMENTS = array(
		'TITLE'        => 'title',
		'ALBUM'        => 'album',
		'ARTIST'       => 'artist',
		'ALBUMARTIST'  => 'album_artist',
		'ALBUM ARTIST' => 'album_artist',
		'ALBUM_ARTIST' => 'album_artist',
		'COMPOSER'     => 'composer',
		'NARRATOR'     => 'narrator',
		'NARRATEDBY'   => 'narrator',
		'TRACKNUMBER'  => 'track',
		'TRACK'        => 'track',
		'DISCNUMBER'   => 'disc',
		'DISC'         => 'disc',
		'LANGUAGE'     => 'language',
		'PUBLISHER'    => 'publisher',
		'DATE'         => 'date',
		'YEAR'         => 'date',
		'SERIES'       => 'series',
		'MVNM'         => 'series',
		'SERIES-PART'  => 'series_part',
		'MVIN'         => 'series_part',
		'ISBN'         => 'isbn',
		'DESCRIPTION'  => 'description',
	);
	/** The frames of an ID3 tag. */
	const ID3 = array(
		'TIT2' => 'title',
		'TALB' => 'album',
		'TPE1' => 'artist',
		'TPE2' => 'album_artist',
		'TCOM' => 'composer',
		'TRCK' => 'track',
		'TPOS' => 'disc',
		'TLAN' => 'language',
		'TPUB' => 'publisher',
		'TDRC' => 'date',
		'TYER' => 'date',
		'MVNM' => 'series',
		'MVIN' => 'series_part',
	);
	/** The boxes of an MP4 list. */
	const MP4 = array(
		"\xa9nam" => 'title',
		"\xa9alb" => 'album',
		"\xa9ART" => 'artist',
		'aART'    => 'album_artist',
		"\xa9wrt" => 'composer',
		"\xa9nrt" => 'narrator',
		'trkn'    => 'track',
		'disk'    => 'disc',
		"\xa9pub" => 'publisher',
		"\xa9day" => 'date',
		"\xa9mvn" => 'series',
		"\xa9mvi" => 'series_part',
		'ldes'    => 'description',
		'desc'    => 'description',
	);

	/** Names of which a file may have several, a person each. */
	const PEOPLE = array( 'artist', 'album_artist', 'composer', 'narrator' );

	/**
	 * The tags among the comments of an Ogg file.
	 *
	 * @param list<array{0:string,1:string}> $comments Names in capitals, and values.
	 * @return array<string,string>
	 */
	public static function of_comments( array $comments ): array {
		$tags = array();
		foreach ( $comments as list( $name, $value ) ) {
			$tag = self::COMMENTS[ $name ] ?? null;
			if ( null === $tag || '' === trim( $value ) ) {
				continue;
			}
			if ( isset( $tags[ $tag ] ) && in_array( $tag, self::PEOPLE, true ) ) {
				$tags[ $tag ] .= '; ' . $value;
			}
			$tags[ $tag ] ??= $value;
		}
		return $tags;
	}

	/**
	 * The chapters among them: CHAPTER001=00:01:02.500 and CHAPTER001NAME=Title.
	 *
	 * @param list<array{0:string,1:string}> $comments Names in capitals, and values.
	 * @param int                            $most     Chapters wanted at most.
	 * @return list<array{start:float,title:string}>
	 */
	public static function chapters_of_comments( array $comments, int $most ): array {
		$starts = array();
		$titles = array();
		foreach ( $comments as list( $name, $value ) ) {
			if ( ! preg_match( '/^CHAPTER([0-9]{2,4})(NAME)?$/D', $name, $parts ) ) {
				continue;
			}
			if ( isset( $parts[2] ) ) {
				$titles[ (int) $parts[1] ] ??= $value;
			} elseif ( preg_match( '/^([0-9]{1,3}):([0-9]{2}):([0-9]{2}(?:\.[0-9]{1,9})?)$/D', trim( $value ), $time ) ) {
				$starts[ (int) $parts[1] ] ??= 3600 * (int) $time[1] + 60 * (int) $time[2] + (float) $time[3];
			}
		}
		asort( $starts );
		$chapters = array();
		foreach ( array_slice( $starts, 0, $most, true ) as $number => $start ) {
			$chapters[] = array(
				'start' => (float) $start,
				'title' => $titles[ $number ] ?? '',
			);
		}
		return $chapters;
	}

	/**
	 * The picture in a block as FLAC writes it, which Ogg files carry too.
	 *
	 * @param string $block Kind, then type, description, four measures and the bytes, each text with its length.
	 */
	public static function picture_of_block( string $block ): ?string {
		$at = 4;
		foreach ( array( 0, 16 ) as $more ) {
			if ( strlen( $block ) < $at + 4 ) {
				return null;
			}
			$at += 4 + (int) hexdec( bin2hex( substr( $block, $at, 4 ) ) ) + $more;
		}
		$length = (int) hexdec( bin2hex( substr( $block, $at, 4 ) ) );
		$bytes  = substr( $block, $at + 4, $length );
		return '' === $bytes || strlen( $bytes ) !== $length ? null : $bytes;
	}
}

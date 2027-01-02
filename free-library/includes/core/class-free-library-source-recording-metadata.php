<?php
/**
 * What a recording of a source says of itself, and the details file beside it (ADR-0238).
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

foreach (
	array(
		'Free_Library_Source_File_Metadata' => __DIR__ . '/class-free-library-source-file-metadata.php',
		'Free_Library_Person_Name'          => __DIR__ . '/class-free-library-person-name.php',
		'Free_Library_Audio_Signature'      => dirname( __DIR__ ) . '/services/class-free-library-audio-signature.php',
		'Free_Library_Audio_Bytes'          => dirname( __DIR__ ) . '/services/class-free-library-audio-bytes.php',
		'Free_Library_Audio_Chapters'       => dirname( __DIR__ ) . '/services/class-free-library-audio-chapters.php',
	) as $free_library_class => $free_library_file
) {
	if ( ! class_exists( $free_library_class, false ) ) {
		require_once $free_library_file;
	}
}
unset( $free_library_class, $free_library_file );

/**
 * Turns the tags of an audio file, and the `metadata.json` that Audiobookshelf
 * keeps beside a book, into the fields of the scan.
 *
 * A file of a recording also has: duration, chapters, album, name, track and
 * disc. Its album is the title of the book, and its name that of the part; the
 * grouper decides which one counts, since only it knows how many files there are.
 */
final class Free_Library_Source_Recording_Metadata {
	/** Formats of a recording that the scan reads, by extension. */
	const FORMATS = array(
		'mp3'  => 'mp3',
		'm4a'  => 'm4a',
		'm4b'  => 'm4b',
		'ogg'  => 'ogg',
		'oga'  => 'ogg',
		'opus' => 'opus',
	);
	/** The details file, as Audiobookshelf names it. */
	const DETAILS_NAME = 'metadata.json';
	/** What such a file is in the analyses. */
	const DETAILS_FORMAT = 'json';
	/** Largest one read. */
	const MAX_DETAILS_BYTES = 1048576;
	/** Largest picture taken out of a file. */
	const MAX_PICTURE_BYTES = 10485760;

	/**
	 * The format of a recording by the name of its file.
	 *
	 * @param string $name File name, or a path.
	 * @return string|null Null for anything else.
	 */
	public static function format( string $name ): ?string {
		return self::FORMATS[ strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ) ] ?? null;
	}

	/**
	 * Whether a file is named like a details file.
	 *
	 * @param string $locator Path.
	 */
	public static function is_details( string $locator ): bool {
		return self::DETAILS_NAME === strtolower( basename( $locator ) );
	}

	/**
	 * Look into an audio file.
	 *
	 * @param string            $format  Format by its name.
	 * @param int               $size    Size of the file.
	 * @param array<int,string> $pieces  Pieces already read, by where they begin.
	 * @param callable          $read_at Gives exactly the bytes at an offset and of a length, or null.
	 * @phpstan-param callable(int,int):?string $read_at
	 * @return array{state:string,reason_code:string|null,metadata:array<string,mixed>|null}
	 */
	public static function read( string $format, int $size, array $pieces, callable $read_at ): array {
		try {
			$bytes = Free_Library_Audio_Bytes::of_reader( $read_at, $size, $pieces );
			$sound = Free_Library_Audio_Signature::matches(
				static fn( int $offset, int $length ): string => $bytes->get( $offset, min( $length, $size - $offset ) ),
				$size
			);
			if ( true !== $sound ) {
				return self::failed();
			}
			$parser = Free_Library_Audio_Chapters::PARSERS[ $format ];
			$found  = ( new $parser( $bytes ) )->read( Free_Library_Audio_Chapters::MAX_CHAPTERS );
			// Without a length it has no place among other files, and the player could show none.
			return null === $found['duration'] ? self::failed() : array(
				'state'       => 'analysed',
				'reason_code' => null,
				'metadata'    => self::of_file( $found ),
			);
		} catch ( RuntimeException $error ) {
			// Of a storage that did not deliver, the caller knows more.
			return self::failed();
		}
	}

	/**
	 * The picture inside an audio file.
	 *
	 * @param string   $format  Format by its name.
	 * @param int      $size    Size of the file.
	 * @param array<int,string> $pieces  Pieces already read, by where they begin.
	 * @param callable $read_at Gives exactly the bytes at an offset and of a length, or null.
	 * @phpstan-param callable(int,int):?string $read_at
	 * @return string|null Bytes that nobody has proven to be an image, or null.
	 */
	public static function picture( string $format, int $size, array $pieces, callable $read_at ): ?string {
		try {
			$parser = Free_Library_Audio_Chapters::PARSERS[ $format ];
			$file   = new $parser( Free_Library_Audio_Bytes::of_reader( $read_at, $size, $pieces, self::MAX_PICTURE_BYTES ) );
			$file->read( 0 );
			return $file->picture();
		} catch ( RuntimeException $error ) {
			return null;
		}
	}

	/**
	 * Read a details file.
	 *
	 * @param string $json Content.
	 * @return array{state:string,reason_code:string|null,metadata:array<string,mixed>|null} Without a word of a book for the metadata.json of another program.
	 */
	public static function of_details( string $json ): array {
		$details = strlen( $json ) > self::MAX_DETAILS_BYTES ? null : json_decode( $json, true, 16 );
		if ( ! is_array( $details ) ) {
			return self::failed();
		}
		$metadata = array();
		if ( is_array( $details['authors'] ?? null ) && is_string( $details['title'] ?? null ) ) {
			$text    = static fn( string $key ): string => is_string( $details[ $key ] ?? null ) ? $details[ $key ] : '';
			$list    = static fn( string $key ): array => array_values( array_filter( (array) ( $details[ $key ] ?? array() ), 'is_string' ) );
			$people  = array_merge( self::people( $list( 'authors' ), 'aut' ), self::people( $list( 'narrators' ), 'nrt' ) );
			$title   = trim( $text( 'title' ) );
			$more    = trim( $text( 'subtitle' ) );
			$package = array(
				'title'            => '' === $title || '' === $more ? $title : "{$title}: {$more}",
				'authors'          => $people,
				'language'         => $text( 'language' ),
				'publisher'        => $text( 'publisher' ),
				'publication_date' => $text( 'publishedDate' ) ? $text( 'publishedDate' ) : $text( 'publishedYear' ),
				'description'      => $text( 'description' ),
				'isbn'             => $text( 'isbn' ),
			);
			list( $series, $index ) = self::series( $list( 'series' )[0] ?? '' );
			$metadata               = Free_Library_Source_File_Metadata::of_package( $package, 'json', $list( 'tags' ), $series, $index );
		}
		return array(
			'state'       => 'analysed',
			'reason_code' => null,
			'metadata'    => $metadata,
		);
	}

	/**
	 * The metadata of one audio file.
	 *
	 * @param array{duration:float|null,chapters:list<array{start:float,title:string}>,tags:array<string,string>,picture:bool} $found What its reader found.
	 * @return array<string,mixed>
	 */
	private static function of_file( array $found ): array {
		$tags   = $found['tags'];
		$line   = static fn( string $name ): string => Free_Library_Source_File_Metadata::clean( $tags[ $name ] ?? '', 500 );
		$admit  = Free_Library_Audio_Chapters::admitted( $found['duration'], $found['chapters'] );
		// The artist of the album is the author; the one of a part may be who reads it.
		$author  = '' !== $line( 'album_artist' ) ? $line( 'album_artist' ) : $line( 'artist' );
		$authors = self::people( array( $author ), 'aut' );
		// Audiobook programs write who reads into the composer.
		$narrator = '' !== $line( 'narrator' ) ? $line( 'narrator' ) : $line( 'composer' );
		$known    = array_column( $authors, 'name' );
		$readers  = array_filter( self::people( array( $narrator ), 'nrt' ), static fn( array $person ): bool => ! in_array( $person['name'], $known, true ) );
		$part     = $line( 'series_part' );
		$metadata = Free_Library_Source_File_Metadata::of_package(
			array(
				'authors'          => array_merge( $authors, array_values( $readers ) ),
				'language'         => $line( 'language' ),
				'publisher'        => $line( 'publisher' ),
				'publication_date' => $line( 'date' ),
				'description'      => $tags['description'] ?? '',
				'isbn'             => $line( 'isbn' ),
			),
			'audio',
			array(),
			$line( 'series' ),
			$part
		);
		$metadata['duration'] = $admit['duration'];
		if ( $found['picture'] ) {
			$metadata['has_cover'] = true;
		}
		foreach ( array(
			'album' => 'album',
			'name'  => 'title',
		) as $field => $tag ) {
			if ( '' !== $line( $tag ) ) {
				$metadata[ $field ] = $line( $tag );
			}
		}
		foreach ( array( 'track', 'disc' ) as $field ) {
			if ( preg_match( '/^[0-9]{1,5}/', $line( $field ), $number ) && (int) $number[0] > 0 ) {
				$metadata[ $field ] = (int) $number[0];
			}
		}
		$whole = $metadata + array( 'chapters' => $admit['chapters'] );
		// Chapters that do not fit are read again by the player, which has no such limit.
		return array() !== $admit['chapters'] && 'accepted' === Free_Library_Source_Canonical_JSON::encode( $whole )['state'] ? $whole : $metadata;
	}

	/**
	 * The people that some texts name, as an e-book's package lists them.
	 *
	 * @param list<string> $texts Names, perhaps several in one.
	 * @param string       $role  MARC code of what they did.
	 * @return list<array{name:string,role:string}>
	 */
	private static function people( array $texts, string $role ): array {
		$people = array();
		foreach ( $texts as $text ) {
			$text  = Free_Library_Source_File_Metadata::clean( str_replace( array( ' / ', '/' ), '; ', $text ), 500 );
			$names = Free_Library_Person_Name::read( $text );
			foreach ( $names ? $names : array_map( 'trim', explode( ';', $text ) ) as $name ) {
				if ( '' !== $name ) {
					$people[ $name ] = array(
						'name' => $name,
						'role' => $role,
					);
				}
			}
		}
		return array_values( $people );
	}

	/**
	 * The name of a series and the number in it, from "Name #3".
	 *
	 * @param string $text Text.
	 * @return array{0:string,1:string}
	 */
	private static function series( string $text ): array {
		return preg_match( '/^(.*\S)\s+#([0-9][0-9.]*)$/Du', trim( $text ), $parts ) ? array( $parts[1], $parts[2] ) : array( $text, '' );
	}

	/**
	 * A file that is not what its name says.
	 *
	 * @return array{state:string,reason_code:string,metadata:null}
	 */
	private static function failed(): array {
		return array(
			'state'       => 'failed',
			'reason_code' => 'invalid_file',
			'metadata'    => null,
		);
	}
}

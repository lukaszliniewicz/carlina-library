<?php
/**
 * Which audio files of a folder are one recording, and in what order (ADR-0238).
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

foreach (
	array(
		'Free_Library_Recording_Parts'           => __DIR__ . '/class-free-library-recording-parts.php',
		'Free_Library_Title_Text'                => __DIR__ . '/class-free-library-title-text.php',
		'Free_Library_Source_Recording_Metadata' => __DIR__ . '/class-free-library-source-recording-metadata.php',
	) as $free_library_class => $free_library_file
) {
	if ( ! class_exists( $free_library_class, false ) ) {
		require_once $free_library_file;
	}
}
unset( $free_library_class, $free_library_file );

/**
 * The album tells books apart. Files of one album in one folder are one book;
 * files of one book in one format are one recording, heard one after another.
 *
 * Pure: the same files give the same recordings, in any order.
 */
final class Free_Library_Source_Recording_Grouper {
	/** The disc at the end of an album's name, which says nothing of the book. */
	const DISC = '/[\s,;:(\[-]*\b(?:cd|disc|disk|dysk|p[łl]yta)[\s.#]*([0-9]{1,3})[)\]\s]*$/iu';
	/** A year, or a whole date, in the name of a file. */
	const DATE = '/(?<![0-9])(?:19|20)[0-9]{2}(?:([-._]?)[0-9]{2}\1[0-9]{2})?(?![0-9])/';

	/**
	 * Whether a file is a recording or a part of one.
	 *
	 * @param array<string,mixed> $file File with its format.
	 */
	public static function is_recording( array $file ): bool {
		return in_array( $file['format'], Free_Library_Source_Recording_Metadata::FORMATS, true );
	}

	/**
	 * Put the audio files of a folder into books.
	 *
	 * @param list<array<string,mixed>> $files Audio files in any order.
	 * @return list<list<array<string,mixed>>> Files of each book in the order they are heard, each with its title.
	 */
	public static function books( array $files ): array {
		$albums = array();
		$others = array();
		foreach ( $files as $file ) {
			$album = Free_Library_Title_Text::comparable( self::album( $file ) );
			if ( '' === $album ) {
				$others[] = $file;
			} else {
				$albums[ $album ][] = $file;
			}
		}
		if ( array() === $files ) {
			return array();
		}
		$alone  = static fn( array $file ): array => array( $file );
		$albums = array_values( $albums );
		if ( 1 === count( $albums ) && array() === array_diff_key( self::authors( $others ), self::authors( $albums[0] ) ) ) {
			// A file whose album nobody wrote down lies with the rest of the book.
			$albums = array( array_merge( $albums[0], $others ) );
		} elseif ( array() === $albums && self::is_numbered( $others ) && count( self::authors( $others ) ) <= 1 ) {
			$albums = array( $others );
		} else {
			$albums = array_merge( $albums, array_map( $alone, $others ) );
		}
		// What is longer than any recording is a collection, whatever its files call it.
		$books = array();
		foreach ( $albums as $album ) {
			array_push( $books, ...( count( $album ) > Free_Library_Recording_Parts::MAX_PARTS ? array_map( $alone, $album ) : array( $album ) ) );
		}
		$albums = $books;
		return array_map( static fn( array $book ): array => self::titled( self::in_order( $book ) ), $albums );
	}

	/**
	 * Order the audio files of one book: format by format, then by disc and track, or by name where these do not tell.
	 *
	 * @param list<array<string,mixed>> $files Files with name, format and metadata.
	 * @return list<array<string,mixed>>
	 */
	public static function in_order( array $files ): array {
		$formats = array();
		foreach ( $files as $file ) {
			$formats[ $file['format'] ][] = $file;
		}
		ksort( $formats );
		$ordered = array();
		foreach ( $formats as $recording ) {
			$places = array();
			$told   = count( array_filter( $recording, static fn( array $file ): bool => null !== self::disc( $file ) ) );
			foreach ( $recording as $file ) {
				if ( isset( $file['metadata']['track'] ) ) {
					$places[ self::disc( $file ) ?? 1 ][ $file['metadata']['track'] ] = true;
				}
			}
			// A disc that only some files name is believed where the numbers bear it out.
			$discs = 0 === $told || count( $recording ) === $told || count( $recording ) === array_sum( array_map( 'count', $places ) );
			$disc  = static fn( array $file ): int => $discs ? self::disc( $file ) ?? 1 : 1;
			$sizes = array_count_values( array_map( $disc, $recording ) );
			usort(
				$recording,
				static function ( array $first, array $second ) use ( $disc, $discs, $places, $sizes ): int {
					$on = $disc( $first );
					$by = $on <=> $disc( $second );
					// A track that is missing on a disc, or there twice, makes its numbers worthless.
					if ( 0 === $by && $discs && count( $places[ $on ] ?? array() ) === $sizes[ $on ] ) {
						$by = $first['metadata']['track'] <=> $second['metadata']['track'];
					}
					$by = 0 !== $by ? $by : strnatcasecmp( $first['name'], $second['name'] );
					return 0 !== $by ? $by : strcmp( $first['name'], $second['name'] );
				}
			);
			$ordered = array_merge( $ordered, $recording );
		}
		return $ordered;
	}

	/**
	 * Files that came later among those of a recording. These keep their order, which somebody may have listened by:
	 * where the whole would be ordered otherwise, the new ones come last.
	 *
	 * @param list<array<string,mixed>> $files Files of the recording, in its order, each with its version.
	 * @param list<array<string,mixed>> $later Files that came later.
	 * @return list<array<string,mixed>>
	 */
	public static function together( array $files, array $later ): array {
		$known = array_column( $files, 'version_id' );
		$all   = self::in_order( array_merge( $files, $later ) );
		return array_values( array_intersect( array_column( $all, 'version_id' ), $known ) ) === $known ? $all : array_merge( $files, self::in_order( $later ) );
	}

	/**
	 * Say the title of the book in the metadata of its files: the album, or what a file that is alone is called.
	 *
	 * @param list<array<string,mixed>> $files Files of one book.
	 * @return list<array<string,mixed>>
	 */
	public static function titled( array $files ): array {
		foreach ( $files as $index => $file ) {
			$title = self::album( $file );
			if ( '' === $title && 1 === count( $files ) ) {
				$title = $file['metadata']['name'] ?? '';
			}
			if ( '' !== $title ) {
				$files[ $index ]['metadata']['title']            = $title;
				$files[ $index ]['metadata']['origins']['title'] = 'audio';
			}
		}
		return $files;
	}

	/**
	 * The album of a file without the number of a disc.
	 *
	 * @param array<string,mixed> $file File.
	 */
	private static function album( array $file ): string {
		$album = $file['metadata']['album'] ?? '';
		$book  = (string) preg_replace( self::DISC, '', $album );
		return '' === trim( $book ) ? $album : $book;
	}

	/**
	 * What a folder calls the recording in it. One that only says which disc it holds is called after the folder around it, too.
	 *
	 * @param string $folder Path of the folder.
	 */
	public static function folder_name( string $folder ): string {
		$name   = basename( $folder );
		$around = basename( dirname( $folder ) );
		return in_array( $around, array( '', '.' ), true ) || '' !== trim( (string) preg_replace( self::DISC, '', $name ) ) ? $name : "{$around}, {$name}";
	}

	/**
	 * The disc of a file, which may only stand in the name of its album.
	 *
	 * @param array<string,mixed> $file File.
	 */
	private static function disc( array $file ): ?int {
		return $file['metadata']['disc'] ?? ( preg_match( self::DISC, $file['metadata']['album'] ?? '', $found ) ? (int) $found[1] : null );
	}

	/**
	 * What the parts of a recording are called: as they say themselves, or as their
	 * files are named where all say the same.
	 *
	 * @param list<array<string,mixed>> $files Files with name and metadata.
	 * @return list<string>
	 */
	public static function part_titles( array $files ): array {
		$own = array_map( static fn( array $file ): string => (string) ( $file['metadata']['name'] ?? '' ), $files );
		if ( count( $files ) > 1 && 1 === count( array_unique( $own ) ) ) {
			$own = array_fill( 0, count( $files ), '' );
		}
		return array_map( static fn( string $title, array $file ): string => '' === $title ? Free_Library_Title_Text::from_file_name( $file['name'] ) : $title, $own, $files );
	}

	/**
	 * Who wrote some files, as far as they say. Files of different authors lie on a shelf together and are no parts of one book.
	 *
	 * @param list<array<string,mixed>> $files Files.
	 * @return array<string,true>
	 */
	private static function authors( array $files ): array {
		$found = array();
		foreach ( $files as $file ) {
			$names = array_map( static fn( array $author ): string => Free_Library_Title_Text::comparable( (string) ( $author['name'] ?? '' ) ), $file['metadata']['authors'] ?? array() );
			sort( $names );
			$found[ implode( '|', $names ) ] = true;
		}
		unset( $found[''] );
		return $found;
	}

	/**
	 * Whether files that name no album look like the parts of one book: each has a
	 * number, in its tags or in its name, where a year or a date is none. An M4B is
	 * a whole book by custom.
	 *
	 * @param list<array<string,mixed>> $files Files.
	 */
	private static function is_numbered( array $files ): bool {
		foreach ( $files as $file ) {
			$name = (string) preg_replace( self::DATE, '', pathinfo( $file['name'], PATHINFO_FILENAME ) );
			if ( ! isset( $file['metadata']['track'] ) && ( 'm4b' === $file['format'] || ! preg_match( '/[0-9]/', $name ) ) ) {
				return false;
			}
		}
		return true;
	}
}

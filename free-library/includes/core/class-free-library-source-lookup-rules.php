<?php
/**
 * What may be looked up for a work, when an answer counts and what it changes.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

foreach (
	array(
		'Free_Library_Bibliographic_Identifiers' => 'class-free-library-bibliographic-identifiers.php',
		'Free_Library_Title_Text'                => 'class-free-library-title-text.php',
		'Free_Library_Person_Name'               => 'class-free-library-person-name.php',
		'Free_Library_Source_Work_Grouper'       => 'class-free-library-source-work-grouper.php',
	) as $free_library_class => $free_library_file
) {
	if ( ! class_exists( $free_library_class, false ) ) {
		require_once __DIR__ . '/' . $free_library_file;
	}
}
unset( $free_library_class, $free_library_file );

/**
 * Pure: the same work and answers give the same result.
 *
 * A work is what the grouper gives, or a stored payload: its `fields`,
 * `origins` and `file_title` are read. An answer is a stored lookup with
 * `state`, `record` and `try_again_at` (Unix seconds or null).
 */
final class Free_Library_Source_Lookup_Rules {
	/** Origin of a value that an answer gave. */
	const ORIGIN = 'lookup';
	/** ISBNs asked for per work: a file may state a whole series list. */
	const ISBN_LIMIT = 3;
	/** Longest identifier the answers are kept under. */
	const MAX_IDENTIFIER_BYTES = 191;
	/** Times a lookup that fails is tried. */
	const MAX_ATTEMPTS = 5;

	/**
	 * The identifiers of a work that may be asked for, the DOI first.
	 *
	 * Only plain ASCII ones: the database compares others more loosely than
	 * PHP does, and an answer that is not found again is asked for for ever.
	 *
	 * @param array<string,mixed> $fields Fields of the work.
	 * @return list<array{0:string,1:string}> Kind (doi or isbn) and identifier.
	 */
	public static function identifiers( array $fields ): array {
		$found = array();
		$doi   = is_string( $fields['doi'] ?? null ) ? Free_Library_Bibliographic_Identifiers::doi( $fields['doi'] ) : null;
		if ( null !== $doi && strlen( $doi ) <= self::MAX_IDENTIFIER_BYTES && 1 === preg_match( '/^[\x21-\x7E]+$/D', $doi ) ) {
			$found[] = array( 'doi', $doi );
		}
		$isbns = array();
		foreach ( (array) ( $fields['isbn'] ?? array() ) as $value ) {
			$isbn = is_string( $value ) ? Free_Library_Bibliographic_Identifiers::isbn13( $value ) : null;
			if ( null !== $isbn && ! in_array( $isbn, $isbns, true ) && count( $isbns ) < self::ISBN_LIMIT ) {
				$isbns[] = $isbn;
				$found[] = array( 'isbn', $isbn );
			}
		}
		return $found;
	}

	/**
	 * The key of one identifier among the answers.
	 *
	 * @param array{0:string,1:string} $identifier Kind and identifier.
	 */
	public static function key( array $identifier ): string {
		return $identifier[0] . ':' . $identifier[1];
	}

	/**
	 * The identifier to ask for next, or null when nothing is left to ask.
	 *
	 * @param array<string,mixed>               $work    Work.
	 * @param array<string,array<string,mixed>> $answers Answers by key.
	 * @param int                               $now     Unix seconds.
	 * @return array{0:string,1:string}|null
	 */
	public static function next( array $work, array $answers, int $now ): ?array {
		// A payload that already has what an answer gave.
		if ( in_array( self::ORIGIN, $work['origins'] ?? array(), true ) ) {
			return null;
		}
		foreach ( self::identifiers( $work['fields'] ?? array() ) as $identifier ) {
			$answer = $answers[ self::key( $identifier ) ] ?? null;
			if ( null === $answer || ( 'failed' === $answer['state'] && null !== $answer['try_again_at'] && $answer['try_again_at'] <= $now ) ) {
				return $identifier;
			}
			if ( 'found' === $answer['state'] && null !== self::agreement( $work, $answer['record'] ) ) {
				return null;
			}
		}
		return null;
	}

	/**
	 * Fill a work from the first answer that counts.
	 *
	 * What is empty is filled. A title or authors that came only from the file
	 * name are replaced; what a file says itself never is.
	 *
	 * @param array<string,mixed>               $work    Work.
	 * @param array<string,array<string,mixed>> $answers Answers by key.
	 * @return array<string,mixed> The work, unchanged when no answer counts.
	 */
	public static function apply( array $work, array $answers ): array {
		if ( in_array( self::ORIGIN, $work['origins'] ?? array(), true ) ) {
			return $work;
		}
		foreach ( self::identifiers( $work['fields'] ?? array() ) as $identifier ) {
			$answer = $answers[ self::key( $identifier ) ] ?? null;
			if ( null === $answer || 'found' !== $answer['state'] ) {
				continue;
			}
			$agreement = self::agreement( $work, $answer['record'] );
			if ( null !== $agreement ) {
				return self::fill( $work, $answer['record'], $agreement );
			}
		}
		return $work;
	}

	/**
	 * Why an answer is believed to be about this work: its title, its authors, or not at all.
	 *
	 * An identifier found in the first pages may be another book's, from a
	 * series list or a reference.
	 *
	 * @param array<string,mixed> $work   Work.
	 * @param array<string,mixed> $record Record of an answer.
	 * @return string|null `title`, `authors` or null.
	 */
	public static function agreement( array $work, array $record ): ?string {
		$fields  = $work['fields'] ?? array();
		$origins = $work['origins'] ?? array();
		$title   = (string) ( $record['title'] ?? '' );
		if ( '' === $title ) {
			return null;
		}
		$theirs   = self::title_forms( $title, (string) ( $record['subtitle'] ?? '' ) );
		$from_own = self::ORIGIN !== ( $origins['title'] ?? null );
		$ours     = array_filter( array( $from_own ? (string) ( $fields['title'] ?? '' ) : '', (string) ( $work['file_title'] ?? '' ) ) );
		foreach ( $ours as $text ) {
			$mine = self::title_forms( $text, '' );
			// Either side may leave the subtitle out, not both of them.
			if ( $mine['full'] === $theirs['full'] || ( ! $mine['has_subtitle'] && $mine['full'] === $theirs['main'] ) || ( ! $theirs['has_subtitle'] && $theirs['full'] === $mine['main'] ) ) {
				return 'title';
			}
		}

		// A lookup lists the editors of an edited volume as its authors.
		$people = empty( $fields['authors'] ) ? ( $fields['contributors'] ?? array() ) : $fields['authors'];
		if ( self::ORIGIN === ( $origins['authors'] ?? null ) || ! self::same_person( array_column( $people, 'name' ), $record['authors'] ?? array() ) ) {
			return null;
		}
		// A file that names itself something else entirely is another book by the same person.
		if ( $from_own && 'file_name' !== ( $origins['title'] ?? 'file_name' ) && ! array_intersect( self::telling_words( (string) ( $fields['title'] ?? '' ) ), self::telling_words( $title ) ) ) {
			return null;
		}
		return 'authors';
	}

	/**
	 * Put a record's values where the work has none of its own.
	 *
	 * @param array<string,mixed> $work      Work.
	 * @param array<string,mixed> $record    Record that counts.
	 * @param string              $agreement Why it counts.
	 * @return array<string,mixed>
	 */
	private static function fill( array $work, array $record, string $agreement ): array {
		$fields  = $work['fields'];
		$origins = $work['origins'];
		$values  = array();

		$title = (string) ( $record['title'] ?? '' );
		if ( '' !== (string) ( $record['subtitle'] ?? '' ) && false === mb_stripos( $title, $record['subtitle'] ) ) {
			$title .= ': ' . $record['subtitle'];
		}
		// Authors alone may mean their other book: the name of the file then keeps its title if it has one.
		if ( 'file_name' === ( $origins['title'] ?? null ) && ( 'title' === $agreement || ! self::names_a_title( $work ) ) ) {
			$values['title'] = $title;
		}
		if ( empty( $fields['authors'] ) || 'file_name' === ( $origins['authors'] ?? null ) ) {
			// Someone the file names as editor or translator is not added again as an author.
			$contributors      = array_column( $fields['contributors'] ?? array(), 'name' );
			$authors           = array_values( array_filter( $record['authors'] ?? array(), static fn( string $name ): bool => ! self::same_person( array( $name ), $contributors, true ) ) );
			$values['authors'] = array_map( static fn( string $name ): array => array( 'name' => $name ), $authors );
		}
		foreach ( array( 'published', 'language', 'publisher' ) as $field ) {
			if ( empty( $fields[ $field ] ) ) {
				$values[ $field ] = $record[ $field ] ?? '';
			}
		}

		foreach ( $values as $field => $value ) {
			if ( '' !== $value && array() !== $value && ( $fields[ $field ] ?? null ) !== $value ) {
				$fields[ $field ]  = $value;
				$origins[ $field ] = self::ORIGIN;
			}
		}
		// In the order the grouper writes them, so that the same content encodes the same.
		$order           = array_intersect_key( array_flip( Free_Library_Source_Work_Grouper::FIELDS ), $fields );
		$work['fields']  = array_replace( $order, $fields );
		$work['origins'] = array_replace( $order, $origins );
		return $work;
	}

	/**
	 * Whether the file's name has words that could be a title, beside numbers and the authors.
	 *
	 * @param array<string,mixed> $work Work.
	 */
	private static function names_a_title( array $work ): bool {
		$names = array();
		foreach ( array_merge( $work['fields']['authors'] ?? array(), $work['fields']['contributors'] ?? array() ) as $author ) {
			$names = array_merge( $names, self::words( (string) $author['name'] ) );
		}
		foreach ( self::words( (string) ( $work['fields']['title'] ?? '' ) ) as $word ) {
			if ( 1 !== preg_match( '/\p{N}/u', $word ) && ! in_array( $word, $names, true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The words of a title with and without its subtitle, each set in one order.
	 *
	 * @param string $title    Title, maybe with its subtitle after a colon.
	 * @param string $subtitle Subtitle given apart.
	 * @return array{full:string,main:string,has_subtitle:bool}
	 */
	private static function title_forms( string $title, string $subtitle ): array {
		$parts = explode( ':', $title, 2 );
		$full  = self::word_set( $title . ' ' . $subtitle );
		$main  = self::word_set( $parts[0] );
		return array(
			'full'         => $full,
			'main'         => '' === $main ? $full : $main,
			'has_subtitle' => '' !== $main && $main !== $full,
		);
	}

	/**
	 * Words, each once and in one order.
	 *
	 * @param string $text Text.
	 */
	private static function word_set( string $text ): string {
		$words = array_unique( self::words( $text ) );
		sort( $words, SORT_STRING );
		return implode( ' ', $words );
	}

	/**
	 * Folded words of a text.
	 *
	 * @param string $text Text.
	 * @return list<string>
	 */
	private static function words( string $text ): array {
		return array_values( array_filter( explode( ' ', Free_Library_Title_Text::comparable( $text ) ), static fn( string $word ): bool => '' !== $word ) );
	}

	/**
	 * Words long enough to tell titles apart.
	 *
	 * @param string $text Title.
	 * @return list<string>
	 */
	private static function telling_words( string $text ): array {
		return array_values( array_filter( self::words( $text ), static fn( string $word ): bool => mb_strlen( $word ) > 3 ) );
	}

	/**
	 * Whether one person is in both lists: the same family name, and no other first initial.
	 *
	 * @param array<int,mixed> $first     Names.
	 * @param array<int,mixed> $second    Names.
	 * @param bool             $spelt_out Whether two given names that are written out have to be the same too.
	 */
	private static function same_person( array $first, array $second, bool $spelt_out = false ): bool {
		$read = static function ( $name ): array {
			$words = self::words( Free_Library_Person_Name::natural( (string) $name ) );
			// What follows the family name in "John Smith Jr." tells nobody apart from "John Brown Jr.".
			if ( count( $words ) > 2 && in_array( end( $words ), array( 'jr', 'sr', 'ii', 'iii', 'iv' ), true ) ) {
				array_pop( $words );
			}
			$family = (string) array_pop( $words );
			return array( $family, $words[0] ?? '' );
		};
		foreach ( array_map( $read, $first ) as list( $family, $given ) ) {
			foreach ( array_map( $read, $second ) as list( $other, $other_given ) ) {
				// "J" agrees with "Jane"; "Ann" and "Anna" are two people when they have to be the same.
				$length = $spelt_out && mb_strlen( $given ) > 1 && mb_strlen( $other_given ) > 1 ? null : 1;
				if ( '' !== $family && $family === $other && ( '' === $given || '' === $other_given || mb_substr( $given, 0, $length ) === mb_substr( $other_given, 0, $length ) ) ) {
					return true;
				}
			}
		}
		return false;
	}
}

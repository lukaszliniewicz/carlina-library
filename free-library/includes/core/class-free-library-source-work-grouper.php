<?php
/**
 * Grouping of one folder's source files into works.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

foreach (
	array(
		'Free_Library_Bibliographic_Identifiers' => __DIR__ . '/class-free-library-bibliographic-identifiers.php',
		'Free_Library_Title_Text'                => __DIR__ . '/class-free-library-title-text.php',
		'Free_Library_Person_Name'               => __DIR__ . '/class-free-library-person-name.php',
		'Free_Library_Source_Recording_Grouper'  => __DIR__ . '/class-free-library-source-recording-grouper.php',
	) as $free_library_class => $free_library_file
) {
	if ( ! class_exists( $free_library_class, false ) ) {
		require_once $free_library_file;
	}
}
unset( $free_library_class, $free_library_file );

/**
 * Says which files of a folder make one book or article, and what is known of it.
 *
 * Pure: the same files give the same works, in any order.
 */
final class Free_Library_Source_Work_Grouper {
	/** Formats a work is made of. */
	const BOOK_FORMATS = array( 'epub', 'pdf', 'djvu', 'mobi', 'azw3', 'cbz', 'cbr', 'fb2', 'mp3', 'm4a', 'm4b', 'ogg', 'opus' );
	/** Most ISBNs kept for one work. */
	const MAX_ISBNS = 10;
	/** What the name of a publisher holds, as a pattern: without it, what follows a hyphen may be part of the title, as in "Austria-Hungary". */
	const PUBLISHERS = '(?i:press)|Pub(?:s|lish\w*|lications?)?|Books|Verlag|Universit\p{L}+|Univ|[ÉE]ditions?|Edizioni|Ediciones|Editora|Editorial|Wydawnictwo|House|Group|Company|Inc|Ltd|LLC|GmbH|Media|Productions|Digital|Academic|Banarsidass|Bloomsbury|Brill|Cengage|Continuum|Dover|Elsevier|Fischer|Gruyter|Harper\p{L}*|Harrassowitz|Macmillan|McGraw|Morrow|Norton|Palgrave|Pearson|Peeters|Penguin|Putnam|Random|Reclam|Routledge|Rowman|S(?:age|AGE)|Shambhala|Simon|Springer|Suhrkamp|Tarcher\p{L}*|Tauris|Vintage|Wiley|WILEY';
	/** Fields taken from the files' metadata. */
	const FIELDS = array( 'title', 'authors', 'contributors', 'language', 'publisher', 'published', 'description', 'isbn', 'doi', 'series', 'series_index', 'tags' );

	/**
	 * Group the files of one folder.
	 *
	 * @param list<array<string,mixed>> $files        Each with object_uuid, name, state, reason_code, format, size_bytes and metadata, and belongs_to, an item id, if it was left out of that item before.
	 * @param array<int,string[]>       $fixed_groups Object uuids that a person arranged together.
	 * @param array<string,int>         $linked_items Item id of each file that already belongs to an item.
	 * @param string                    $folder       Path of the folder, whose name a recording of several files goes by.
	 * @return list<array<string,mixed>> Works, ordered by the name of their first file.
	 */
	public static function group( array $files, array $fixed_groups, array $linked_items, string $folder = '' ): array {
		usort( $files, array( self::class, 'by_name' ) );
		$works = self::fixed_works( $files, $fixed_groups );
		$taken = array();
		foreach ( $works as $work ) {
			foreach ( array_merge( $work['books'], $work['opfs'], $work['images'] ) as $file ) {
				$taken[ $file['object_uuid'] ] = true;
			}
		}
		$books  = array();
		$audio  = array();
		$opfs   = array();
		$images = array();
		foreach ( $files as $file ) {
			if ( isset( $taken[ $file['object_uuid'] ] ) ) {
				continue;
			}
			if ( Free_Library_Source_Recording_Grouper::is_recording( $file ) ) {
				$audio[] = $file;
			} elseif ( in_array( $file['format'], self::BOOK_FORMATS, true ) ) {
				$books[] = $file;
			} elseif ( self::describes( $file ) ) {
				$opfs[] = $file;
			} elseif ( 'image' === $file['format'] ) {
				$images[] = $file;
			}
		}
		$works = array_merge( $works, self::with_recordings( self::works_by_stem( $books ), Free_Library_Source_Recording_Grouper::books( $audio ) ) );
		$works = self::attach_opfs( $works, $opfs );
		$works = self::attach_covers( $works, $images );

		$results = array();
		foreach ( $works as $work ) {
			foreach ( self::describe( $work, $linked_items, $folder ) as $result ) {
				$results[] = $result;
			}
		}
		usort(
			$results,
			static function ( array $first, array $second ): int {
				return self::by_name( $first['first'], $second['first'] );
			}
		);
		return array_map(
			static function ( array $result ): array {
				unset( $result['first'] );
				return $result;
			},
			$results
		);
	}

	/**
	 * Make the works that a person arranged. One without a book is no work.
	 *
	 * @param list<array<string,mixed>> $files  Files in name order.
	 * @param array<int,string[]>       $groups Object uuids.
	 * @return list<array<string,mixed>>
	 */
	private static function fixed_works( array $files, array $groups ): array {
		// The order the groups arrive in must not decide who gets a uuid listed twice.
		foreach ( $groups as &$group ) {
			sort( $group, SORT_STRING );
		}
		unset( $group );
		sort( $groups );

		$works = array();
		$taken = array();
		foreach ( $groups as $group ) {
			$wanted = array_diff_key( array_flip( $group ), $taken );
			$work   = self::work( array(), true );
			foreach ( $files as $file ) {
				if ( ! isset( $wanted[ $file['object_uuid'] ] ) ) {
					continue;
				}
				if ( in_array( $file['format'], self::BOOK_FORMATS, true ) ) {
					$work['books'][] = $file;
				} elseif ( self::describes( $file ) && null !== $file['metadata'] ) {
					$work['opfs'][] = $file;
				} elseif ( 'image' === $file['format'] ) {
					$work['images'][] = $file;
				}
			}
			if ( $work['books'] ) {
				list( $texts, $audio ) = self::kinds( $work['books'] );
				$work['books']         = array_merge( $texts, Free_Library_Source_Recording_Grouper::titled( Free_Library_Source_Recording_Grouper::in_order( $audio ) ) );
				$works[]               = $work;
				$taken                += $wanted;
			}
		}
		return $works;
	}

	/**
	 * Make one work of the books that share a stem, with one file per format.
	 *
	 * @param list<array<string,mixed>> $books Books in name order.
	 * @return list<array<string,mixed>>
	 */
	private static function works_by_stem( array $books ): array {
		$stems = array();
		foreach ( $books as $book ) {
			$stems[ self::stem_key( $book ) ][] = $book;
		}
		$works = array();
		foreach ( $stems as $namesakes ) {
			$clusters = array();
			foreach ( $namesakes as $book ) {
				foreach ( $clusters as $index => $cluster ) {
					if ( self::may_join( $book, $cluster ) ) {
						$clusters[ $index ][] = $book;
						continue 2;
					}
				}
				$clusters[] = array( $book );
			}
			foreach ( $clusters as $cluster ) {
				$works[] = self::work( $cluster, false );
			}
		}
		return $works;
	}

	/**
	 * Whether a file describes a book and is none: an OPF, or the details that an audiobook program keeps.
	 *
	 * @param array<string,mixed> $file File.
	 */
	private static function describes( array $file ): bool {
		return 'opf' === $file['format'] || ( Free_Library_Source_Recording_Metadata::DETAILS_FORMAT === $file['format'] && array() !== ( $file['metadata'] ?? array() ) );
	}

	/**
	 * The e-books and the recordings among some files.
	 *
	 * @param list<array<string,mixed>> $files Files of works.
	 * @return array{0:list<array<string,mixed>>,1:list<array<string,mixed>>}
	 */
	private static function kinds( array $files ): array {
		$is_recording = array( Free_Library_Source_Recording_Grouper::class, 'is_recording' );
		$audio        = array_values( array_filter( $files, $is_recording ) );
		return array( array_values( array_filter( $files, static fn( array $file ): bool => ! $is_recording( $file ) ) ), $audio );
	}

	/**
	 * Add the recorded books of a folder: to the e-book of the same name, or to the only one there, or else as works.
	 *
	 * @param list<array<string,mixed>>       $works      Works of e-books.
	 * @param list<list<array<string,mixed>>> $recordings Files of each recorded book.
	 * @return list<array<string,mixed>>
	 */
	private static function with_recordings( array $works, array $recordings ): array {
		$stems = self::stem_index( $works );
		$alone = 1 === count( $works ) && 1 === count( $recordings );
		$added = array();
		foreach ( $recordings as $files ) {
			$same = 1 === count( $files ) ? $stems[ self::stem_key( $files[0] ) ] ?? array() : array();
			$to   = 1 === count( $same ) ? $same[0] : ( $alone ? 0 : null );
			if ( null === $to || isset( $added[ $to ] ) || self::have_different_titles( $works[ $to ]['books'][0], $files[0] ) ) {
				$works[] = self::work( $files, false );
				continue;
			}
			$works[ $to ]['books'] = array_merge( $works[ $to ]['books'], $files );
			$added[ $to ]          = true;
		}
		return $works;
	}

	/**
	 * Check that a book brings a new format and contradicts none of the others.
	 *
	 * @param array<string,mixed>       $book    File.
	 * @param list<array<string,mixed>> $cluster Files with the same stem.
	 * @return bool
	 */
	private static function may_join( array $book, array $cluster ): bool {
		foreach ( $cluster as $other ) {
			if ( $book['format'] === $other['format'] || self::are_different_books( $book, $other ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Tell apart two files of one name: no identifier and no word of their titles in common.
	 *
	 * Identifiers alone prove nothing, as an EPUB and a PDF of one book have their own ISBNs,
	 * and one title is often spelt in two ways.
	 *
	 * @param array<string,mixed> $first  File.
	 * @param array<string,mixed> $second File.
	 * @return bool
	 */
	private static function are_different_books( array $first, array $second ): bool {
		$ids       = self::identifiers( $first );
		$other_ids = self::identifiers( $second );
		return $ids && $other_ids && ! array_intersect( $ids, $other_ids ) && self::have_different_titles( $first, $second );
	}

	/**
	 * Whether both files state a title, and the two have no word in common.
	 *
	 * @param array<string,mixed> $first  File.
	 * @param array<string,mixed> $second File.
	 */
	private static function have_different_titles( array $first, array $second ): bool {
		$title = Free_Library_Title_Text::comparable( $first['metadata']['title'] ?? '' );
		$other = Free_Library_Title_Text::comparable( $second['metadata']['title'] ?? '' );
		if ( '' === $title || '' === $other || array_intersect( explode( ' ', $title ), explode( ' ', $other ) ) ) {
			return false;
		}
		// Scripts written without spaces have no words to compare.
		return false === strpos( $title, $other ) && false === strpos( $other, $title );
	}

	/**
	 * Give each OPF to the work it describes. An OPF makes no work of its own.
	 *
	 * @param list<array<string,mixed>> $works Works.
	 * @param list<array<string,mixed>> $opfs  Unclaimed OPF files in name order.
	 * @return list<array<string,mixed>>
	 */
	private static function attach_opfs( array $works, array $opfs ): array {
		$stems = self::stem_index( $works );
		foreach ( $opfs as $opf ) {
			if ( null === $opf['metadata'] ) {
				continue;
			}
			$stem      = self::stem_key( $opf );
			$namesakes = $stems[ $stem ] ?? array();
			$index     = null;
			if ( $namesakes ) {
				$index = self::matching_work( $opf, $works, $namesakes ) ?? $namesakes[0];
			} elseif ( 'metadata' === $stem || 1 === count( $opfs ) ) {
				$index = 1 === count( $works ) ? 0 : self::matching_work( $opf, $works, array_keys( $works ) );
			}
			if ( null !== $index ) {
				$works[ $index ]['opfs'][] = $opf;
			}
		}
		return $works;
	}

	/**
	 * Find the single work that shares an identifier or the title of an OPF.
	 *
	 * @param array<string,mixed>       $opf        OPF file.
	 * @param list<array<string,mixed>> $works      Works.
	 * @param int[]                     $candidates Indexes of the works to consider.
	 * @return int|null Null when none or several do.
	 */
	private static function matching_work( array $opf, array $works, array $candidates ): ?int {
		$ids     = self::identifiers( $opf );
		$title   = Free_Library_Title_Text::comparable( $opf['metadata']['title'] ?? '' );
		$matches = array();
		foreach ( $candidates as $index ) {
			foreach ( $works[ $index ]['books'] as $book ) {
				$titles = array(
					Free_Library_Title_Text::comparable( $book['metadata']['title'] ?? '' ),
					Free_Library_Title_Text::comparable( Free_Library_Title_Text::from_file_name( $book['name'] ) ),
				);
				if ( array_intersect( $ids, self::identifiers( $book ) ) || ( '' !== $title && in_array( $title, $titles, true ) ) ) {
					$matches[] = $index;
					break;
				}
			}
		}
		return 1 === count( $matches ) ? $matches[0] : null;
	}

	/**
	 * Choose each work's cover image. A work without one may still have a cover inside an EPUB.
	 *
	 * @param list<array<string,mixed>> $works  Works.
	 * @param list<array<string,mixed>> $images Unclaimed images in name order.
	 * @return list<array<string,mixed>>
	 */
	private static function attach_covers( array $works, array $images ): array {
		$named = array();
		foreach ( $images as $image ) {
			$named[ self::stem_key( $image ) ] ??= $image;
		}
		$alone = null;
		if ( 1 === count( $works ) ) {
			$alone = $named['cover'] ?? $named['folder'] ?? ( 1 === count( $images ) ? $images[0] : null );
		}
		foreach ( self::stem_index( $works ) as $stem => $indexes ) {
			if ( isset( $named[ $stem ] ) ) {
				foreach ( $indexes as $index ) {
					$works[ $index ]['images'] = $works[ $index ]['images'] ? $works[ $index ]['images'] : array( $named[ $stem ] );
				}
			}
		}
		if ( null !== $alone && ! $works[0]['images'] ) {
			$works[0]['images'] = array( $alone );
		}
		return $works;
	}

	/**
	 * Turn a work into its result, minding the files that already belong to an item.
	 *
	 * @param array<string,mixed> $work         Work.
	 * @param array<string,int>   $linked_items Item id by object uuid.
	 * @param string              $folder       Path of the folder.
	 * @return list<array<string,mixed>> None when nothing is new; several when the links disagree.
	 */
	private static function describe( array $work, array $linked_items, string $folder ): array {
		$new   = array();
		$items = array();
		foreach ( $work['books'] as $book ) {
			if ( isset( $linked_items[ $book['object_uuid'] ] ) ) {
				$items[ $linked_items[ $book['object_uuid'] ] ] = true;
				continue;
			}
			$new[] = $book;
			if ( isset( $book['belongs_to'] ) ) {
				$items[ $book['belongs_to'] ] = true;
			}
		}
		if ( ! $new ) {
			return array();
		}
		if ( count( $items ) > 1 ) {
			// What the files shared as one group cannot be trusted any more.
			list( $texts, $audio ) = self::kinds( $new );
			$results               = array();
			foreach ( array_merge( array_chunk( $texts, 1 ), $audio ? array( $audio ) : array() ) as $books ) {
				$results[] = self::result( self::work( $books, $work['manual'] ), null, $folder );
			}
			return $results;
		}
		$work['books'] = $new;
		return array( self::result( $work, array_key_first( $items ), $folder ) );
	}

	/**
	 * Build one result.
	 *
	 * @param array<string,mixed> $work    Work holding only new books.
	 * @param int|null            $item_id Item that the work adds a version to.
	 * @param string              $folder  Path of the folder.
	 * @return array<string,mixed> With "first", the file that orders the results.
	 */
	private static function result( array $work, ?int $item_id, string $folder ): array {
		list( $books, $audio ) = self::kinds( $work['books'] );
		usort(
			$books,
			static function ( array $first, array $second ): int {
				$rank = array(
					'epub' => 0,
					'pdf'  => 1,
				);
				$by   = ( $rank[ $first['format'] ] ?? 2 ) <=> ( $rank[ $second['format'] ] ?? 2 );
				return 0 !== $by ? $by : self::by_name( $first, $second );
			}
		);

		// The first of many files is called after a chapter; what they all are, the folder says.
		$named      = array() === $books && count( $audio ) > 1 && '' !== $folder ? Free_Library_Source_Recording_Grouper::folder_name( $folder ) . '.' . $audio[0]['format'] : ( $books[0] ?? $audio[0] )['name'];
		$file_title = Free_Library_Title_Text::from_file_name( $named );
		$item_type  = array() === $books ? 'audiobook' : null;
		$books      = array_merge( $books, $audio );

		// Calibre writes a person's corrections to metadata.opf, so it goes before any other.
		$calibre = array();
		$others  = array();
		foreach ( $work['opfs'] as $opf ) {
			if ( 'metadata' === self::stem_key( $opf ) ) {
				$calibre[] = $opf;
			} else {
				$others[] = $opf;
			}
		}
		list( $fields, $origins ) = self::fields( array_merge( $calibre, $others, $books ) );
		if ( ! isset( $fields['title'] ) ) {
			$known = array_merge( $fields['authors'] ?? array(), $fields['contributors'] ?? array() );
			$found = self::from_name( $file_title, $known );
			if ( isset( $found['authors'] ) ) {
				// Calibre names a file after the editor where there is no author.
				$found['authors'] = self::without( $found['authors'], $fields['contributors'] ?? array() );
				if ( ! $found['authors'] ) {
					unset( $found['authors'] );
				}
			}
			foreach ( $found as $field => $value ) {
				if ( ! isset( $fields[ $field ] ) ) {
					$fields[ $field ]  = $value;
					$origins[ $field ] = 'file_name';
				}
			}
			$order   = array_intersect_key( array_flip( self::FIELDS ), $fields );
			$fields  = array_replace( $order, $fields );
			$origins = array_replace( $order, $origins );
		}

		$cover = $work['images'] ? array( 'object_uuid' => $work['images'][0]['object_uuid'] ) : null;
		foreach ( $books as $book ) {
			if ( null === $cover && ! empty( $book['metadata']['has_cover'] ) ) {
				$cover = array( 'embedded_in' => $book['object_uuid'] );
			}
		}

		$item_type ??= isset( $fields['doi'] ) ? 'article' : null;
		if ( isset( $fields['isbn'] ) && 'audiobook' !== $item_type ) {
			$item_type = 'book';
		}

		return array(
			'kind'           => null === $item_id ? 'new_work' : 'new_version',
			'item_id'        => $item_id,
			'arrangement'    => $work['manual'] ? 'manual' : 'automatic',
			'files'          => array_map(
				static function ( array $book ): array {
					return array(
						'object_uuid' => $book['object_uuid'],
						'format'      => $book['format'],
						'size_bytes'  => $book['size_bytes'],
						'reason_code' => $book['reason_code'],
					);
				},
				$books
			),
			'metadata_files' => array_column( $work['opfs'], 'object_uuid' ),
			'cover'          => $cover,
			'item_type'      => $item_type,
			'fields'         => $fields,
			'origins'        => $origins,
			'file_title'     => $file_title,
			'first'          => $books[0],
		);
	}

	/**
	 * Take each field from the first source that has it: OPF, EPUB, PDF, the rest, the file name.
	 *
	 * ISBNs are collected from all of them. The year printed in a PDF goes before
	 * one from an OPF or from the PDF's information, which often only say when the
	 * file was made or added to a collection.
	 *
	 * @param list<array<string,mixed>> $sources OPF files, then books in their listed order.
	 * @return array{0:array<string,mixed>,1:array<string,string>} Fields and their origins.
	 */
	private static function fields( array $sources ): array {
		$values  = array();
		$printed = null;
		// The contributors of the sources that name no author: a later one that calls them authors is not believed.
		$credited = array();
		$made    = array_merge( array(), ...array_map( static fn( array $source ): array => $source['metadata']['file_dates'] ?? array(), $sources ) );
		foreach ( $sources as $source ) {
			$metadata = $source['metadata'] ?? array();
			$isbns    = self::isbns( $metadata );
			if ( $isbns ) {
				$values[] = array( 'isbn', $isbns, $metadata['origins']['isbn'] ?? $metadata['origins']['doi'] );
			}
			if ( $credited && isset( $metadata['authors'] ) ) {
				$metadata['authors'] = self::without( $metadata['authors'], $credited );
				if ( ! $metadata['authors'] ) {
					unset( $metadata['authors'] );
				}
			}
			if ( ! isset( $metadata['authors'] ) && ! in_array( 'authors', array_column( $values, 0 ), true ) ) {
				$credited = array_merge( $credited, $metadata['contributors'] ?? array() );
			}
			foreach ( self::FIELDS as $field ) {
				if ( 'published' === $field && 'pdf_text' === ( $metadata['origins'][ $field ] ?? '' ) ) {
					$printed ??= $metadata[ $field ];
				}
				if ( 'published' === $field && 'opf' === ( $metadata['origins'][ $field ] ?? '' ) && self::is_file_date( $metadata[ $field ], $made ) ) {
					continue;
				}
				if ( 'isbn' !== $field && isset( $metadata[ $field ] ) ) {
					$values[] = array( $field, $metadata[ $field ], $metadata['origins'][ $field ] );
				}
			}
		}
		foreach ( $sources as $source ) {
			$found = Free_Library_Bibliographic_Identifiers::find( $source['name'] );
			if ( $found['isbn'] ) {
				$values[] = array( 'isbn', $found['isbn'], 'file_name' );
			}
			if ( $found['doi'] ) {
				$values[] = array( 'doi', $found['doi'][0], 'file_name' );
			}
		}

		$first   = array();
		$origins = array();
		$isbns   = array();
		foreach ( $values as list( $field, $value, $origin ) ) {
			if ( 'isbn' === $field ) {
				$isbns = array_merge( $isbns, $value );
			}
			$first[ $field ]   ??= $value;
			$origins[ $field ] ??= $origin;
		}
		// The date of an EPUB is that of its edition, and stays when an OPF repeats it.
		if ( null !== $printed && ! in_array( array( 'published', $first['published'], 'epub' ), $values, true ) && in_array( $origins['published'], array( 'opf', 'pdf_info' ), true ) ) {
			$first['published']   = $printed;
			$origins['published'] = 'pdf_text';
		}
		if ( $isbns ) {
			$first['isbn'] = array_slice( array_values( array_unique( $isbns ) ), 0, self::MAX_ISBNS );
		}

		$fields = array();
		foreach ( self::FIELDS as $field ) {
			if ( isset( $first[ $field ] ) ) {
				$fields[ $field ] = $first[ $field ];
			}
		}
		return array( $fields, array_replace( array_intersect_key( array_flip( self::FIELDS ), $fields ), $origins ) );
	}

	/**
	 * The authors who are not among some contributors.
	 *
	 * @param list<array{name:string}> $authors      Authors.
	 * @param list<array{name:string}> $contributors Contributors.
	 * @return list<array{name:string}>
	 */
	private static function without( array $authors, array $contributors ): array {
		$names = array_map( static fn( array $person ): string => Free_Library_Title_Text::comparable( $person['name'] ), $contributors );
		return array_values( array_filter( $authors, static fn( array $author ): bool => ! in_array( Free_Library_Title_Text::comparable( $author['name'] ), $names, true ) ) );
	}

	/**
	 * Whether a sidecar's date is only the day a PDF was made.
	 *
	 * Calibre writes that where it knows no date of publication. The two may lie a
	 * day apart, as each is in a time zone of its own.
	 *
	 * @param string   $date Date of the sidecar.
	 * @param string[] $made Dates of the work's PDF files.
	 * @return bool
	 */
	private static function is_file_date( string $date, array $made ): bool {
		if ( 10 !== strlen( $date ) ) {
			return false;
		}
		foreach ( $made as $day ) {
			if ( abs( (int) strtotime( $date . ' UTC' ) - (int) strtotime( $day . ' UTC' ) ) <= 86400 ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Read a title, and where it says so an author and a year, from a file name.
	 *
	 * Calibre writes "Title - Author" and others "Author - Title". A side is the
	 * author when the files name that person, or when it alone reads as names; a
	 * name that leaves both possible stays whole.
	 *
	 * @param string                   $name  Title made from the file name.
	 * @param list<array{name:string}> $known Authors that the files state.
	 * @return array<string,mixed> Always "title"; "authors" and "published" when found.
	 */
	private static function from_name( string $name, array $known ): array {
		$found = array();
		// "-Publisher (Year)" or "(Year)".
		if ( preg_match( '/^(.*?\S)\s*\(((?:1[4-9]|20)[0-9]{2})\)$/u', $name, $parts ) ) {
			$name               = (string) preg_replace( '/^(.*?\s[-\x{2013}\x{2014}]\s+[^-()]*\S\s[^-()]*[^\s-])(?<!\b(?i:self|anti|post)|\b(?i:non|neo|pre))-(?=\p{Lu})(?=[^()]*\b(?:' . self::PUBLISHERS . ')\b)[^-()]{2,60}(?:-\p{Lu}{2,}[^-()]{0,30})*$/u', '$1', $parts[1] );
			$found['published'] = $parts[2];
		}
		$found['title'] = Free_Library_Title_Text::tidy( $name );
		if ( '' === $found['title'] ) {
			$found['title'] = $name;
		}

		$sides = preg_split( '/\s+[-\x{2013}\x{2014}]\s+/u', $found['title'] );
		if ( count( $sides ) < 2 ) {
			return $found;
		}
		$ends = array( 0, count( $sides ) - 1 );
		foreach ( array( 'is_author', 'reads_as_names' ) as $test ) {
			$hits = array();
			foreach ( $ends as $end ) {
				$names = 'is_author' === $test ? self::is_author( $sides[ $end ], $known ) : array() !== Free_Library_Person_Name::read( $sides[ $end ] );
				if ( $names ) {
					$hits[] = $end;
				}
			}
			if ( count( $hits ) > 1 ) {
				return $found;
			}
			if ( $hits ) {
				$authors = array_map(
					static fn( string $author ): array => array( 'name' => $author ),
					Free_Library_Person_Name::read( $sides[ $hits[0] ] )
				);
				unset( $sides[ $hits[0] ] );
				// One word in small letters, as in "Some Place - folder", is a label and not the title.
				if ( 1 === preg_match( '/^\p{Ll}+$/u', implode( ' - ', $sides ) ) ) {
					return $found;
				}
				$rest           = Free_Library_Title_Text::tidy( implode( ' - ', $sides ) );
				$found['title'] = '' === $rest ? implode( ' - ', $sides ) : $rest;
				if ( $authors ) {
					$found['authors'] = $authors;
				}
				return $found;
			}
		}
		return $found;
	}

	/**
	 * Whether a part of a file name is one of the authors that the files state.
	 *
	 * @param string                   $side  Part of the name.
	 * @param list<array{name:string}> $known Authors.
	 * @return bool
	 */
	private static function is_author( string $side, array $known ): bool {
		$words = static function ( string $text ): array {
			return array_filter( explode( ' ', Free_Library_Title_Text::comparable( $text ) ), static fn( string $word ): bool => mb_strlen( $word ) > 1 );
		};
		$there = $words( $side );
		foreach ( $known as $author ) {
			$wanted = $words( $author['name'] );
			if ( $wanted && count( array_intersect( $wanted, $there ) ) >= min( 2, count( $wanted ) ) && count( $there ) <= count( $wanted ) + 1 ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The ISBNs of a file, including one written inside its DOI.
	 *
	 * @param array<string,mixed> $metadata Metadata of one file.
	 * @return list<string>
	 */
	private static function isbns( array $metadata ): array {
		$in_doi = Free_Library_Bibliographic_Identifiers::find( $metadata['doi'] ?? '' )['isbn'];
		return array_values( array_unique( array_merge( $metadata['isbn'] ?? array(), $in_doi ) ) );
	}

	/**
	 * Every identifier that a file's own metadata states.
	 *
	 * @param array<string,mixed> $file File.
	 * @return list<string>
	 */
	private static function identifiers( array $file ): array {
		$metadata = $file['metadata'] ?? array();
		return array_merge( self::isbns( $metadata ), isset( $metadata['doi'] ) ? array( $metadata['doi'] ) : array() );
	}

	/**
	 * Start a work.
	 *
	 * @param list<array<string,mixed>> $books  Books.
	 * @param bool                      $manual Whether a person arranged it.
	 * @return array{books:list<array<string,mixed>>,opfs:list<array<string,mixed>>,images:list<array<string,mixed>>,manual:bool}
	 */
	private static function work( array $books, bool $manual ): array {
		return array(
			'books'  => $books,
			'opfs'   => array(),
			'images' => array(),
			'manual' => $manual,
		);
	}

	/**
	 * List the works that have a book of each stem.
	 *
	 * @param list<array<string,mixed>> $works Works.
	 * @return array<string,list<int>> Indexes of works by stem key.
	 */
	private static function stem_index( array $works ): array {
		$index = array();
		foreach ( $works as $position => $work ) {
			foreach ( array_unique( array_map( array( self::class, 'stem_key' ), $work['books'] ) ) as $stem ) {
				$index[ $stem ][] = $position;
			}
		}
		return $index;
	}

	/**
	 * The stem that files are matched by. A name with nothing comparable matches only itself.
	 *
	 * @param array<string,mixed> $file File.
	 * @return string
	 */
	private static function stem_key( array $file ): string {
		$stem = Free_Library_Title_Text::stem( $file['name'] );
		return '' === $stem ? '/' . $file['name'] : $stem;
	}

	/**
	 * Order files by the bytes of their names.
	 *
	 * @param array<string,mixed> $first  File.
	 * @param array<string,mixed> $second File.
	 * @return int
	 */
	private static function by_name( array $first, array $second ): int {
		$by = strcmp( $first['name'], $second['name'] );
		return 0 !== $by ? $by : strcmp( $first['object_uuid'], $second['object_uuid'] );
	}
}

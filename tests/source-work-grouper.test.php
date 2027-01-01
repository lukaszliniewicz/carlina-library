<?php
/**
 * Contract for grouping the files of a folder into works.
 *
 * @package FreeLibrary
 */

define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-source-work-grouper.php';

/**
 * Fail unless two values are the same.
 *
 * @param mixed  $expected Expected.
 * @param mixed  $actual   Actual.
 * @param string $message  What was checked.
 */
function grouper_assert_same( $expected, $actual, string $message ): void {
	if ( $expected !== $actual ) {
		fwrite( STDERR, "FAIL: {$message} (expected " . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ")\n" );
		exit( 1 );
	}
}

/**
 * A file whose uuid is its name; the format follows the extension.
 *
 * @param string              $name     Base name.
 * @param array<string,mixed> $metadata Metadata without origins.
 * @param string|null         $format   Format, or null to follow the extension.
 */
function grouper_file( string $name, array $metadata = array(), ?string $format = null ): array {
	$extension = strtolower( (string) pathinfo( $name, PATHINFO_EXTENSION ) );
	$origin    = array(
		'epub' => 'epub',
		'opf'  => 'opf',
		'pdf'  => 'pdf_info',
	);
	foreach ( array_keys( $metadata ) as $field ) {
		$metadata['origins'][ $field ] = $origin[ $extension ] ?? 'epub';
	}
	return array(
		'object_uuid' => $name,
		'name'        => $name,
		'state'       => 'analysed',
		'reason_code' => null,
		'format'      => $format ?? ( in_array( $extension, array( 'jpg', 'png' ), true ) ? 'image' : $extension ),
		'size_bytes'  => 10,
		'metadata'    => $metadata,
	);
}

/**
 * Group, and check that the order of the input does not matter.
 *
 * @param array<int,mixed>    $files  Files.
 * @param array<int,string[]> $fixed  Fixed groups.
 * @param array<string,int>   $linked Linked items.
 */
function grouper_group( array $files, array $fixed = array(), array $linked = array() ): array {
	$result = Free_Library_Source_Work_Grouper::group( $files, $fixed, $linked );
	foreach ( array( 1, 2, 3 ) as $seed ) {
		mt_srand( $seed );
		shuffle( $files );
		shuffle( $fixed );
		grouper_assert_same( $result, Free_Library_Source_Work_Grouper::group( $files, array_map( 'array_reverse', $fixed ), $linked ), 'Input order does not matter.' );
	}
	return $result;
}

/**
 * The files of each work, as "a.epub+a.pdf | b.pdf".
 *
 * @param array<int,mixed> $works Works.
 */
function grouper_shape( array $works ): string {
	return implode(
		' | ',
		array_map(
			static function ( array $work ): string {
				return implode( '+', array_column( $work['files'], 'object_uuid' ) );
			},
			$works
		)
	);
}

// Titles.
foreach (
	array(
		'The.Great.Book.epub'               => 'The Great Book',
		'The_Great_Book.pdf'                => 'The Great Book',
		'J. R. R. Tolkien - Vol. 2.pdf'     => 'J. R. R. Tolkien - Vol. 2',
		'J.R.R.Tolkien.Letters.pdf'         => 'J.R.R.Tolkien Letters',
		'Python.3.5.Guide.pdf'              => 'Python 3.5 Guide',
		'Version 3.5'                       => 'Version 3.5',
		'Book (1).epub'                     => 'Book',
		'Book - Copy (2).pdf'               => 'Book',
		'Book (1984).pdf'                   => 'Book (1984)',
		'Book (z-lib.org).epub'             => 'Book',
		'Book [libgen.rs] (1).epub'         => 'Book',
		'Book (z-library.sk, z-lib.sk).pdf' => 'Book',
		'Book www.example.com.pdf'          => 'Book',
		'Book - libgen.li.pdf'              => 'Book',
		'Война и мир.epub'                  => 'Война и мир',
		'红楼梦.pdf'                           => '红楼梦',
		'.epub'                             => '.epub',
		'(1).pdf'                           => '(1).pdf',
		'no extension'                      => 'no extension',
	) as $name => $title
) {
	grouper_assert_same( $title, Free_Library_Title_Text::from_file_name( (string) $name ), "Title of {$name}." );
}
grouper_assert_same( 'ὀδύσσεια η β', Free_Library_Title_Text::comparable( ' ὈΔΎΣΣΕΙΑ: (η) β!' ), 'Case folded, punctuation gone.' );
grouper_assert_same( Free_Library_Title_Text::comparable( "Caf\u{00E9}" ), Free_Library_Title_Text::comparable( "CAFE\u{0301}" ), 'Composed and combining accents agree.' );
grouper_assert_same( '', Free_Library_Title_Text::stem( '.epub' ), 'A name that is only an extension has no stem.' );
grouper_assert_same( true, '' !== Free_Library_Title_Text::from_file_name( "bad\xFF.pdf" ), 'Bytes that are not UTF-8 are survived.' );

// Rules 1 and 2: book formats, shared stems, one file per format.
$failed                = grouper_file( 'b.djvu' );
$failed['state']       = 'failed';
$failed['reason_code'] = 'timed_out';
$failed['metadata']    = null;
$works                 = grouper_group( array( grouper_file( 'a.txt', array(), 'text' ), grouper_file( 'a.jpg' ), grouper_file( 'a.opf' ), $failed ) );
grouper_assert_same( 'b.djvu', grouper_shape( $works ), 'A failed book is a book; text, images and OPF make no work.' );
grouper_assert_same( 'timed_out', $works[0]['files'][0]['reason_code'], 'Its reason is kept.' );
foreach (
	array(
		array( array( 'a.pdf', 'A!.epub', 'b.pdf' ), 'A!.epub+a.pdf | b.pdf' ),
		array( array( 'a.mobi', 'a.pdf', 'a.azw3', 'a.epub' ), 'a.epub+a.pdf+a.azw3+a.mobi' ),
		array( array( 'a.pdf', 'A.pdf', 'a.epub' ), 'a.epub+A.pdf | a.pdf' ),
		array( array( '.epub', '.pdf' ), '.epub | .pdf' ),
		array( array( 'Книга.epub', 'КНИГА.pdf' ), 'Книга.epub+КНИГА.pdf' ),
		array( array( "Cafe\u{0301}.epub", "Caf\u{00E9}.pdf" ), "Cafe\u{0301}.epub+Caf\u{00E9}.pdf" ),
		array( array( '1984.epub', '1984.pdf' ), '1984.epub+1984.pdf' ),
	) as list( $names, $shape )
) {
	grouper_assert_same( $shape, grouper_shape( grouper_group( array_map( 'grouper_file', $names ) ) ), "Grouping {$shape}." );
}

// Rule 3: apart only with identifiers that share nothing and titles without a common word.
$one = array(
	'title' => 'First',
	'isbn'  => array( '9780306406157' ),
);
$two = array(
	'title' => 'Second',
	'isbn'  => array( '9781861972712' ),
);
foreach (
	array(
		'identifiers and titles differ' => array( $one, $two, 'a.epub | a.pdf' ),
		'DOIs differ too'               => array(
			array(
				'title' => 'First',
				'doi'   => '10.1000/1',
			),
			$two,
			'a.epub | a.pdf',
		),
		'one title contains the other'  => array( $one, array( 'title' => 'First: a study' ) + $two, 'a.epub+a.pdf' ),
		'one title is spelt two ways'   => array( array( 'title' => 'Laws and Orders' ) + $one, array( 'title' => 'Laws & Orders' ) + $two, 'a.epub+a.pdf' ),
		'titles without word spaces'    => array( array( 'title' => '罪と罰' ) + $one, array( 'title' => '罪と罰 上' ) + $two, 'a.epub+a.pdf' ),
		'an ISBN is shared'             => array( $one, array( 'title' => 'Second' ) + $one, 'a.epub+a.pdf' ),
		'one has no identifier'         => array( $one, array( 'title' => 'Second' ), 'a.epub+a.pdf' ),
		'one has no title'              => array( $one, array( 'isbn' => $two['isbn'] ), 'a.epub+a.pdf' ),
		'the DOI holds the ISBN'        => array(
			$one,
			array(
				'title' => 'Second',
				'doi'   => '10.1007/9780306406157_3',
			),
			'a.epub+a.pdf',
		),
	) as $case => list( $epub, $pdf, $shape )
) {
	grouper_assert_same( $shape, grouper_shape( grouper_group( array( grouper_file( 'a.epub', $epub ), grouper_file( 'a.pdf', $pdf ) ) ) ), "Rule 3: {$case}." );
}

// Rule 4: OPF.
$opfs = static function ( array $works ): array {
	return array_column( $works, 'metadata_files' );
};
grouper_assert_same( array( array( 'a.opf' ), array() ), $opfs( grouper_group( array_map( 'grouper_file', array( 'a.pdf', 'b.pdf', 'a.opf' ) ) ) ), 'An OPF joins the work of its stem.' );
grouper_assert_same( array( array( 'metadata.opf' ) ), $opfs( grouper_group( array_map( 'grouper_file', array( 'a.pdf', 'metadata.opf' ) ) ) ), 'metadata.opf joins the only work.' );
grouper_assert_same( array( array( 'x.opf' ) ), $opfs( grouper_group( array_map( 'grouper_file', array( 'a.pdf', 'x.opf' ) ) ) ), 'So does the only OPF.' );
grouper_assert_same( array( array() ), $opfs( grouper_group( array_map( 'grouper_file', array( 'a.pdf', 'x.opf', 'y.opf' ) ) ) ), 'One of several strangers does not.' );
grouper_assert_same( array( array(), array() ), $opfs( grouper_group( array_map( 'grouper_file', array( 'a.pdf', 'b.pdf', 'metadata.opf' ) ) ) ), 'With several works and no match it is unused.' );
$books = array( grouper_file( 'a.epub', $one ), grouper_file( 'b.epub', $two ) );
grouper_assert_same( array( array(), array( 'metadata.opf' ) ), $opfs( grouper_group( array_merge( $books, array( grouper_file( 'metadata.opf', array( 'isbn' => $two['isbn'] ) ) ) ) ) ), 'An identifier picks the work.' );
grouper_assert_same( array( array( 'metadata.opf' ), array() ), $opfs( grouper_group( array_merge( $books, array( grouper_file( 'metadata.opf', array( 'title' => 'FIRST' ) ) ) ) ) ), 'So does the title.' );
grouper_assert_same( array( array(), array() ), $opfs( grouper_group( array( grouper_file( 'a.epub', $one ), grouper_file( 'b.epub', $one ), grouper_file( 'metadata.opf', $one ) ) ) ), 'Two matches are none.' );
grouper_assert_same( array( array(), array( 'a.opf' ) ), $opfs( grouper_group( array( grouper_file( 'a.epub', $one ), grouper_file( 'a.pdf', $two ), grouper_file( 'a.opf', array( 'title' => 'Second' ) ) ) ) ), 'Of two works with one stem, the matching one.' );
grouper_assert_same( array(), grouper_group( array( grouper_file( 'metadata.opf', $one ) ) ), 'An OPF alone is no work.' );
$both = grouper_group(
	array(
		grouper_file( 'a.epub', array( 'title' => 'From the book' ) ),
		grouper_file(
			'a.opf',
			array(
				'title'     => 'From the other OPF',
				'publisher' => 'Press',
			)
		),
		grouper_file( 'metadata.opf', array( 'title' => 'Corrected' ) ),
	)
);
grouper_assert_same( array( 'Corrected', 'Press' ), array( $both[0]['fields']['title'], $both[0]['fields']['publisher'] ), 'metadata.opf goes before another OPF, which fills what it lacks.' );

// Rule 5: covers.
$covers = static function ( array $names, array $metadata = array() ): array {
	$files = array();
	foreach ( $names as $name ) {
		$files[] = grouper_file( $name, $metadata[ $name ] ?? array() );
	}
	return array_column( grouper_group( $files ), 'cover' );
};
$image  = static function ( string $name ): array {
	return array( 'object_uuid' => $name );
};
$inside = array( 'a.epub' => array( 'has_cover' => true ) );
grouper_assert_same( array( $image( 'a.jpg' ) ), $covers( array( 'a.epub', 'cover.jpg', 'a.jpg' ), $inside ), 'The image of the stem comes first.' );
grouper_assert_same( array( $image( 'Cover.jpg' ) ), $covers( array( 'a.epub', 'folder.jpg', 'Cover.jpg' ), $inside ), 'Then cover.*.' );
grouper_assert_same( array( $image( 'folder.jpg' ) ), $covers( array( 'a.epub', 'folder.jpg', 'x.jpg' ), $inside ), 'Then folder.*.' );
grouper_assert_same( array( $image( 'x.jpg' ) ), $covers( array( 'a.epub', 'x.jpg' ), $inside ), 'Then the only image.' );
grouper_assert_same( array( array( 'embedded_in' => 'a.epub' ) ), $covers( array( 'a.epub', 'x.jpg', 'y.jpg' ), $inside ), 'Then the cover in the EPUB.' );
grouper_assert_same( array( null ), $covers( array( 'a.epub', 'x.jpg', 'y.jpg' ) ), 'Else none.' );
grouper_assert_same( array( array( 'embedded_in' => 'a.pdf' ) ), $covers( array( 'a.pdf' ), array( 'a.pdf' => array( 'has_cover' => true ) ) ), 'A PDF with a cover of its own.' );
grouper_assert_same( array( array( 'embedded_in' => 'a.epub' ) ), $covers( array( 'a.epub', 'a.pdf' ), $inside + array( 'a.pdf' => array( 'has_cover' => true ) ) ), 'The EPUB of a work goes before its PDF.' );
grouper_assert_same( array( null, $image( 'b.jpg' ) ), $covers( array( 'a.pdf', 'b.pdf', 'cover.jpg', 'b.jpg' ) ), 'With two works, only an image of the stem.' );
grouper_assert_same( array( null, null ), $covers( array( 'a.pdf', 'b.pdf', 'x.jpg' ) ), 'The only image belongs to neither.' );

// Rules 6 and 7: fields, origins and item type.
$works = grouper_group(
	array(
		grouper_file(
			'a_9783161484100.pdf',
			array(
				'title'     => 'From EPUB, reprinted',
				'publisher' => 'PDF Press',
				'doi'       => '10.1000/x',
			)
		),
		grouper_file(
			'a_9783161484100.epub',
			array(
				'title'    => 'From EPUB',
				'language' => 'en',
				'isbn'     => array( '9781861972712' ),
			)
		),
		grouper_file(
			'metadata.opf',
			array(
				'title'  => 'From OPF',
				'isbn'   => array( '9780306406157' ),
				'series' => 'S',
			)
		),
	)
);
grouper_assert_same(
	array(
		'title'     => 'From OPF',
		'language'  => 'en',
		'publisher' => 'PDF Press',
		'isbn'      => array( '9780306406157', '9781861972712', '9783161484100' ),
		'doi'       => '10.1000/x',
		'series'    => 'S',
	),
	$works[0]['fields'],
	'Field by field: OPF, EPUB, PDF, file name.'
);
grouper_assert_same(
	array(
		'title'     => 'opf',
		'language'  => 'epub',
		'publisher' => 'pdf_info',
		'isbn'      => 'opf',
		'doi'       => 'pdf_info',
		'series'    => 'opf',
	),
	$works[0]['origins'],
	'Each field names its origin.'
);
grouper_assert_same( array( 'book', 'a 9783161484100' ), array( $works[0]['item_type'], $works[0]['file_title'] ), 'A book, with its file title.' );
$works = grouper_group( array( grouper_file( 'Some.Paper.pdf', array( 'doi' => '10.1000/x' ) ) ) );
grouper_assert_same( array( 'article', 'Some Paper', 'file_name' ), array( $works[0]['item_type'], $works[0]['fields']['title'], $works[0]['origins']['title'] ), 'A DOI alone is an article; the title falls back.' );
$works = grouper_group( array( grouper_file( 'c.pdf', array( 'doi' => '10.1007/978-0-306-40615-7' ) ) ) );
grouper_assert_same( array( 'book', array( '9780306406157' ), 'pdf_info' ), array( $works[0]['item_type'], $works[0]['fields']['isbn'], $works[0]['origins']['isbn'] ), 'An ISBN inside a DOI counts.' );
grouper_assert_same( null, grouper_group( array( grouper_file( 'c.pdf' ) ) )[0]['item_type'], 'Nothing to go by.' );
foreach ( array(
	'2018-07-20' => null,
	'2018-07-21' => null,
	'2018-07-22' => '2018-07-22',
	'2018'       => '2018',
	'1960-01-01' => '1960-01-01',
) as $given => $kept ) {
	$works = grouper_group( array( grouper_file( 'c.pdf', array( 'file_dates' => array( '2018-07-20', '2019-01-05' ) ) ), grouper_file( 'c.opf', array( 'title' => 'T', 'published' => (string) $given ) ) ) );
	grouper_assert_same( $kept, $works[0]['fields']['published'] ?? null, "A sidecar's date that is the PDF's own says nothing of the book: {$given}" );
	grouper_assert_same( false, isset( $works[0]['fields']['file_dates'] ), 'The dates of the file are no field of the work.' );
}
$many = array();
for ( $index = 0; $index < 12; $index++ ) {
	$base   = '978000000' . str_pad( (string) $index, 3, '0', STR_PAD_LEFT );
	$many[] = Free_Library_Bibliographic_Identifiers::isbn10_to_13( substr( $base, 3 ) . '0' );
}
grouper_assert_same( array_slice( $many, 0, 10 ), grouper_group( array( grouper_file( 'c.pdf', array( 'isbn' => $many ) ) ) )[0]['fields']['isbn'], 'Ten ISBNs at most.' );

// Linked files.
$files = array_map( 'grouper_file', array( 'a.epub', 'a.pdf', 'b.pdf', 'metadata.opf' ) );
$works = grouper_group( $files, array(), array( 'a.epub' => 7 ) );
grouper_assert_same( array( 'new_version', 7, 'a.pdf' ), array( $works[0]['kind'], $works[0]['item_id'], grouper_shape( array( $works[0] ) ) ), 'A new file beside a linked one is a new version.' );
grouper_assert_same( array( 'new_work', null ), array( $works[1]['kind'], $works[1]['item_id'] ), 'The other is a new work.' );
grouper_assert_same( array(), $works[1]['metadata_files'], 'A linked work still counts, so metadata.opf is not the other one\'s.' );
grouper_assert_same(
	'b.pdf',
	grouper_shape(
		grouper_group(
			$files,
			array(),
			array(
				'a.epub' => 7,
				'a.pdf'  => 7,
			)
		)
	),
	'A work with only linked files is left out.'
);
$works = grouper_group(
	array_map( 'grouper_file', array( 'a.epub', 'a.pdf', 'a.mobi', 'a.djvu' ) ),
	array(),
	array(
		'a.epub' => 1,
		'a.pdf'  => 2,
	)
);
grouper_assert_same( array( 'a.djvu | a.mobi', 'new_work', 'new_work' ), array( grouper_shape( $works ), $works[0]['kind'], $works[1]['kind'] ), 'Links to different items split the rest.' );

// Rule 9: a person's arrangement.
$files = array_map( 'grouper_file', array( 'a.pdf', 'b.pdf', 'a.epub', 'c.pdf', 'x.jpg', 'y.opf' ) );
$works = grouper_group( $files, array( array( 'a.pdf', 'b.pdf', 'x.jpg', 'y.opf', 'gone' ), array( 'gone too' ), array() ) );
grouper_assert_same( 'a.epub | a.pdf+b.pdf | c.pdf', grouper_shape( $works ), 'A fixed group is one work and its files leave the others.' );
grouper_assert_same( array( 'automatic', 'manual' ), array( $works[0]['arrangement'], $works[1]['arrangement'] ), 'And it is marked.' );
grouper_assert_same( array( $image( 'x.jpg' ), array( 'y.opf' ) ), array( $works[1]['cover'], $works[1]['metadata_files'] ), 'It keeps the cover and OPF it was given.' );
grouper_assert_same( 'a.pdf+b.pdf', grouper_shape( grouper_group( array_slice( $files, 0, 2 ), array( array( 'a.pdf', 'b.pdf' ) ) ) ), 'One format twice is allowed there.' );

grouper_assert_same( 'a.pdf+b.pdf | c.pdf', grouper_shape( grouper_group( array_map( 'grouper_file', array( 'a.pdf', 'b.pdf', 'c.pdf' ) ), array( array( 'b.pdf', 'c.pdf' ), array( 'a.pdf', 'b.pdf' ) ) ) ), 'A file listed twice stays in one group.' );

// An author, a title and a year in a file name, where no file states a title.
foreach (
	array(
		'Ann Author - The Long Road.pdf'                      => array( 'The Long Road', 'Ann Author', null ),
		'The Long Road - Ann Author.pdf'                      => array( 'The Long Road', 'Ann Author', null ),
		'Author, Ann - Hamlet.pdf'                            => array( 'Hamlet', 'Ann Author', null ),
		'W. Congreve – Hamlet.pdf'                             => array( 'Hamlet', 'W. Congreve', null ),
		'A.Author — Hamlet.pdf'                               => array( 'Hamlet', 'A. Author', null ),
		'Ann Author & Bo Writer - The Long Road.pdf'          => array( 'The Long Road', 'Ann Author; Bo Writer', null ),
		'Ann Author - The Long Road-Penguin Books (1999).pdf' => array( 'The Long Road', 'Ann Author', '1999' ),
		'Ann Author - The Long Road-ACME-PRESS (1999).pdf'    => array( 'The Long Road', 'Ann Author', '1999' ),
		'Ann Author - A Life in Austria-Hungary (1999).pdf'   => array( 'A Life in Austria-Hungary', 'Ann Author', '1999' ),
		'Ann Author - Essays on Self-Reliance (1999).pdf'      => array( 'Essays on Self-Reliance', 'Ann Author', '1999' ),
		'The Long Road - Jean-Paul Writer (1950).pdf'         => array( 'The Long Road', 'Jean-Paul Writer', '1950' ),
		'On Self-Reliance (1841).pdf'                         => array( 'On Self-Reliance', null, '1841' ),
		'Ann Author - The Long Road (trans. Bo Writer).pdf'   => array( 'The Long Road', 'Ann Author', null ),
		'Ann Author - Winter Light.pdf'                       => array( 'Ann Author - Winter Light', null, null ),
		'The Long Road - The Short Way.pdf'                   => array( 'The Long Road - The Short Way', null, null ),
		'Some Place - folder.pdf'                             => array( 'Some Place - folder', null, null ),
		'Sophocles - Antigone.pdf'                            => array( 'Sophocles - Antigone', null, null ),
		'Ann Author-The Long Road.pdf'                        => array( 'Ann Author-The Long Road', null, null ),
		'1984.pdf'                                            => array( '1984', null, null ),
	) as $name => $expected
) {
	$work = grouper_group( array( grouper_file( (string) $name ) ) )[0];
	grouper_assert_same(
		$expected,
		array( $work['fields']['title'], isset( $work['fields']['authors'] ) ? implode( '; ', array_column( $work['fields']['authors'], 'name' ) ) : null, $work['fields']['published'] ?? null ),
		"Read from {$name}."
	);
	grouper_assert_same( array( 'file_name' ), array_values( array_unique( $work['origins'] ) ), "All of it from the name: {$name}." );
}
$named = static function ( string $name, array $metadata ): array {
	return grouper_group( array( grouper_file( $name, $metadata ) ) )[0];
};
$work  = $named( 'Winter Light - Ann Author.pdf', array( 'authors' => array( array( 'name' => 'Ann Author' ) ) ) );
grouper_assert_same( array( 'Winter Light', 'pdf_info' ), array( $work['fields']['title'], $work['origins']['authors'] ), 'The author a file states settles which side is the title.' );
grouper_assert_same( 'Antigone', $named( 'Sophocles - Antigone.pdf', array( 'authors' => array( array( 'name' => 'Sophocles' ) ) ) )['fields']['title'], 'Also for a name of one word.' );
$work = $named( 'Ann Author - The Long Road.pdf', array( 'title' => 'Stated' ) );
grouper_assert_same( array( 'Stated', false ), array( $work['fields']['title'], isset( $work['fields']['authors'] ) ), 'A name is read only where no title is stated.' );

// The year printed in a PDF goes before what says when a file was made.
$printed                         = grouper_file( 'a.pdf', array( 'published' => '1975' ) );
$printed['metadata']['origins']  = array( 'published' => 'pdf_text' );
foreach ( array( 'metadata.opf' => array( '1975', 'pdf_text' ), 'a.epub' => array( '2019-05-04', 'epub' ) ) as $other => $expected ) {
	$work = grouper_group( array( $printed, grouper_file( $other, array( 'published' => '2019-05-04' ) ) ) )[0];
	grouper_assert_same( $expected, array( $work['fields']['published'], $work['origins']['published'] ), "Against {$other}." );
}
$works = grouper_group( array( $printed, grouper_file( 'a.epub', array( 'published' => '2019-05-04' ) ), grouper_file( 'metadata.opf', array( 'published' => '2019-05-04' ) ) ) );
grouper_assert_same( '2019-05-04', $works[0]['fields']['published'], 'An OPF that repeats the date of an EPUB does not lose it.' );

// Contributors travel as authors do, and an edited volume gains no author from a later source.
$editor = array( array( 'name' => 'Eda Editor', 'role' => 'editor' ) );
$work   = grouper_group(
	array(
		grouper_file( 'a.pdf', array( 'authors' => array( array( 'name' => 'Eda Editor' ) ) ) ),
		grouper_file( 'metadata.opf', array( 'title' => 'Essays', 'contributors' => $editor, 'tags' => array( 'Peace' ) ) ),
	)
)[0];
grouper_assert_same( array( false, $editor, array( 'Peace' ) ), array( isset( $work['fields']['authors'] ), $work['fields']['contributors'], $work['fields']['tags'] ), 'The editor is not an author because a PDF says so.' );
grouper_assert_same( array( 'opf', 'opf' ), array( $work['origins']['contributors'], $work['origins']['tags'] ), 'Both keep their origin.' );
$work = grouper_group(
	array(
		grouper_file( 'a.epub', array( 'contributors' => array( array( 'name' => 'Tom Later', 'role' => 'translator' ) ) ) ),
		grouper_file( 'metadata.opf', array( 'title' => 'Essays', 'authors' => array( array( 'name' => 'Ann Author' ) ), 'contributors' => array( array( 'name' => 'Ann Author', 'role' => 'editor' ) ) ) ),
	)
)[0];
grouper_assert_same( array( array( array( 'name' => 'Ann Author' ) ), array( array( 'name' => 'Ann Author', 'role' => 'editor' ) ) ), array( $work['fields']['authors'], $work['fields']['contributors'] ), 'The first source that has any; an author who also edits stays both.' );
$work = grouper_group( array( grouper_file( 'Winter Light - Eda Editor.pdf' ), grouper_file( 'metadata.opf', array( 'contributors' => $editor ) ) ) )[0];
grouper_assert_same( array( 'Winter Light', false ), array( $work['fields']['title'], isset( $work['fields']['authors'] ) ), 'Nor is the editor an author because the file is named so.' );
$work = grouper_group(
	array(
		grouper_file( 'a.pdf', array( 'authors' => array( array( 'name' => 'Tara Translator' ), array( 'name' => 'Ann Author' ) ) ) ),
		grouper_file( 'a.epub', array( 'contributors' => array( array( 'name' => 'Tara Translator', 'role' => 'translator' ) ) ) ),
		grouper_file( 'metadata.opf', array( 'title' => 'Essays', 'contributors' => $editor ) ),
	)
)[0];
grouper_assert_same( array( array( array( 'name' => 'Ann Author' ) ), $editor ), array( $work['fields']['authors'], $work['fields']['contributors'] ), 'The contributors of every source without an author are remembered.' );

/**
 * An audio file as the scan reads it: album, name, track and disc beside the fields of a book.
 *
 * @param string              $name  Base name.
 * @param string              $album Album.
 * @param int|null            $track Track.
 * @param array<string,mixed> $more  Further metadata.
 */
function grouper_track( string $name, string $album = '', ?int $track = null, array $more = array() ): array {
	$file             = grouper_file( $name );
	$file['metadata'] = array_filter( array( 'album' => $album, 'track' => $track ) ) + $more + array( 'duration' => 60.0, 'origins' => array_fill_keys( array_keys( $more ), 'audio' ) );
	return $file;
}
/** The files of each work, in order. */
function grouper_names( array $works ): array {
	return array_map( static fn( array $work ): array => array_column( $work['files'], 'object_uuid' ), $works );
}

// A folder of files of one album is one book, in the order of its tracks.
$author = array( array( 'name' => 'Ann Author' ) );
$reader = array( array( 'name' => 'Rita Reader', 'role' => 'narrator' ) );
$parts  = array(
	grouper_track( 'b.mp3', 'The Long Walk (CD 1)', 1, array( 'name' => 'Opening', 'authors' => $author ) ),
	grouper_track( 'a.mp3', 'The Long Walk CD2', 1, array( 'name' => 'Third', 'disc' => 2 ) ),
	grouper_track( 'c.mp3', 'The Long Walk (CD 1)', 2, array( 'name' => 'Second', 'has_cover' => true ) ),
	grouper_track( 'extra.mp3', '', 3 ),
);
$work   = grouper_group( $parts );
grouper_assert_same( array( array( 'b.mp3', 'c.mp3', 'extra.mp3', 'a.mp3' ) ), grouper_names( $work ), 'Discs and tracks give the order; a file without an album lies with the rest.' );
grouper_assert_same( array( 'audiobook', 'The Long Walk', 'audio', $author, array( 'embedded_in' => 'c.mp3' ) ), array( $work[0]['item_type'], $work[0]['fields']['title'], $work[0]['origins']['title'], $work[0]['fields']['authors'], $work[0]['cover'] ), 'It is called after its album, not after its first chapter.' );

// Numbers that do not tell are left aside.
$names = array( 'Part 10.opus', 'Part 9.opus', 'Part 1.opus' );
grouper_assert_same( array( array( 'Part 1.opus', 'Part 9.opus', 'Part 10.opus' ) ), grouper_names( grouper_group( array_map( static fn( string $name ): array => grouper_track( $name, 'Book', 1 ), $names ) ) ), 'With one number for all, names are read as people read them.' );
$work = grouper_group( array_map( 'grouper_track', $names ), array(), array() )[0];
grouper_assert_same( array( 'Part 1', 'file_name' ), array( $work['fields']['title'], $work['origins']['title'] ), 'Without any album the numbered files are one book still.' );
$work = Free_Library_Source_Work_Grouper::group( array_map( 'grouper_track', $names ), array(), array(), 'Books/Ann Author - The long walk home (1999)' )[0];
grouper_assert_same( array( 'The long walk home', $author, '1999' ), array( $work['fields']['title'], $work['fields']['authors'], $work['fields']['published'] ), 'It goes by the name of its folder.' );

$work = Free_Library_Source_Work_Grouper::group( array_map( 'grouper_track', $names ), array(), array(), 'Books/The long walk home/CD 2' )[0];
grouper_assert_same( 'The long walk home, CD 2', $work['fields']['title'], 'A folder that only names a disc is called after the one around it, too.' );

// The disc goes first, also where the numbers on it are of no use; one that only some files name is not believed.
$on = static fn( string $name, ?int $disc, ?int $number = null ): array => grouper_track( $name, 'Tales', $number, null === $disc ? array() : array( 'disc' => $disc ) );
grouper_assert_same( array( array( 'Z.mp3', 'A.mp3', 'B.mp3' ) ), grouper_names( grouper_group( array( $on( 'A.mp3', 2 ), $on( 'Z.mp3', 1, 1 ), $on( 'B.mp3', 2 ) ) ) ), 'By disc, then by name.' );
grouper_assert_same( array( array( 'b.mp3', 'a.mp3', 'c.mp3', 'd.mp3' ) ), grouper_names( grouper_group( array( $on( 'a.mp3', 1, 2 ), $on( 'b.mp3', 1, 1 ), $on( 'd.mp3', 2, 1 ), $on( 'c.mp3', 2, 1 ) ) ) ), 'The numbers of one disc hold though those of another do not.' );
grouper_assert_same( array( array( '1.mp3', '2.mp3', '3.mp3' ) ), grouper_names( grouper_group( array( $on( '1.mp3', 2 ), $on( '2.mp3', null ), $on( '3.mp3', null ) ) ) ), 'One file that names a disc does not go behind the others.' );

// What a recording has keeps its order when a file comes later.
$named    = static fn( int $id, string $name, ?int $number ): array => array( 'version_id' => $id ) + grouper_track( $name, 'Tales', $number );
$together = static fn( array $files, array $later ): array => array_column( Free_Library_Source_Recording_Grouper::together( $files, $later ), 'version_id' );
$has      = array( $named( 1, 'b.mp3', 1 ), $named( 2, 'a.mp3', 3 ) );
grouper_assert_same( array( 1, 9, 2 ), $together( $has, array( $named( 9, 'c.mp3', 2 ) ) ), 'It goes between them where the numbers say so.' );
grouper_assert_same( array( 1, 2, 8, 9 ), $together( $has, array( $named( 9, 'd.mp3', null ), $named( 8, 'c.mp3', null ) ) ), 'It goes behind them where the whole would be ordered otherwise.' );

// What is no one book stays apart.
grouper_assert_same( 2, count( grouper_group( array( grouper_track( '2024-Gardening.mp3', '' ), grouper_track( '2025-Astronomy.mp3', '' ) ) ) ), 'A year is no number of a chapter.' );
grouper_assert_same( 2, count( grouper_group( array( grouper_track( 'Talk 2024-03-01.mp3', '' ), grouper_track( 'Talk 20250301.mp3', '' ) ) ) ), 'Nor is a date.' );
grouper_assert_same( 1, count( grouper_group( array( grouper_track( '1984-01.mp3', '' ), grouper_track( '1984-02.mp3', '' ) ) ) ), 'A year beside a number takes nothing from it.' );
$by = static fn( string $name ): array => array( 'authors' => array( array( 'name' => $name ) ) );
grouper_assert_same( array( array( '1984.mp3' ), array( 'Fahrenheit 451.mp3' ) ), grouper_names( grouper_group( array( grouper_track( '1984.mp3', '', null, $by( 'George Orwell' ) ), grouper_track( 'Fahrenheit 451.mp3', '', null, $by( 'Ray Bradbury' ) ) ) ) ), 'Numbers in the names make no book of what different people wrote.' );
grouper_assert_same( array( array( 'Emma.mp3' ), array( 'The Hobbit.mp3' ) ), grouper_names( grouper_group( array( grouper_track( 'The Hobbit.mp3', 'The Hobbit', null, $by( 'J. R. R. Tolkien' ) ), grouper_track( 'Emma.mp3', '', null, $by( 'Jane Austen' ) ) ) ) ), 'Nor does the only album on a shelf.' );
grouper_assert_same( array( array( 'a.mp3', 'b.mp3' ) ), grouper_names( grouper_group( array( grouper_track( 'a.mp3', 'Tales', null, $by( 'Ann' ) ), grouper_track( 'b.mp3', 'Tales', null, $by( 'Ben' ) ) ) ) ), 'An album of several authors is one book.' );
$many = static fn( int $count ): array => array_map( static fn( int $number ): array => grouper_track( sprintf( 'Розділ %04d, довга назва частини.mp3', $number ), 'Радіо', $number ), range( 1, $count ) );
grouper_assert_same( array( 1, 1001 ), array( count( grouper_group( $many( 1000 ) ) ), count( grouper_group( $many( 1001 ) ) ) ), 'What has more files than a recording may have is a collection.' );
grouper_assert_same( array( array( 'a1.mp3', 'a2.mp3' ), array( 'b1.mp3' ), array( 'x.mp3' ) ), grouper_names( grouper_group( array( grouper_track( 'a1.mp3', 'One' ), grouper_track( 'b1.mp3', 'Two' ), grouper_track( 'a2.mp3', 'one' ), grouper_track( 'x.mp3' ) ) ) ), 'Each album is a book.' );
grouper_assert_same( array( array( 'Dune 1.m4b' ), array( 'Dune 2.m4b' ) ), grouper_names( grouper_group( array( grouper_track( 'Dune 1.m4b' ), grouper_track( 'Dune 2.m4b' ) ) ) ), 'An M4B is a whole book.' );
grouper_assert_same( array( array( 'Hello.mp3' ), array( 'World.mp3' ) ), grouper_names( grouper_group( array( grouper_track( 'Hello.mp3' ), grouper_track( 'World.mp3' ) ) ) ), 'So is a file without any number.' );
$work = grouper_group( array( grouper_track( 'rec.m4b', '', null, array( 'name' => 'A Talk', 'authors' => $author ) ) ) )[0];
grouper_assert_same( array( 'A Talk', 'audio' ), array( $work['fields']['title'], $work['origins']['title'] ), 'A file that is alone goes by its own title.' );

// Details and pictures beside it.
$json               = grouper_file( 'metadata.json', array( 'title' => 'The Long Walk Home', 'contributors' => $reader, 'series' => 'Walks', 'series_index' => '2' ) );
$json['metadata']['origins'] = array_fill_keys( array( 'title', 'contributors', 'series', 'series_index' ), 'json' );
$work               = grouper_group( array_merge( $parts, array( $json, grouper_file( 'metadata.opf', array( 'title' => 'Export' ) ), grouper_file( 'back.jpg' ), grouper_file( 'cover.jpg' ) ) ) )[0];
grouper_assert_same( array( 'The Long Walk Home', 'json', $author, $reader, 'Walks', array( 'object_uuid' => 'cover.jpg' ), array( 'metadata.json', 'metadata.opf' ) ), array( $work['fields']['title'], $work['origins']['title'], $work['fields']['authors'], $work['fields']['contributors'], $work['fields']['series'], $work['cover'], $work['metadata_files'] ), 'The details file goes first, and the tags fill what it leaves out.' );
$alien = grouper_file( 'metadata.json' );
grouper_assert_same( array(), grouper_group( array_merge( $parts, array( $alien ) ) )[0]['metadata_files'], 'Another program’s metadata.json says nothing.' );

// E-book and recording.
$epub = grouper_file( 'book.epub', array( 'title' => 'The Long Walk: A Novel' ) );
$work = grouper_group( array_merge( $parts, array( $epub ) ) );
grouper_assert_same( array( array( 'book.epub', 'b.mp3', 'c.mp3', 'extra.mp3', 'a.mp3' ) ), grouper_names( $work ), 'One e-book beside one recording is one work.' );
grouper_assert_same( array( null, 'The Long Walk: A Novel' ), array( $work[0]['item_type'], $work[0]['fields']['title'] ), 'Which is a book like others.' );
grouper_assert_same( 2, count( grouper_group( array_merge( $parts, array( grouper_file( 'book.epub', array( 'title' => 'Gardening' ) ) ) ) ) ), 'Unless they are of different books.' );
grouper_assert_same( array( array( 'One.epub', 'One.m4b' ), array( 'Two.epub', 'Two.m4b' ) ), grouper_names( grouper_group( array( grouper_file( 'One.epub' ), grouper_file( 'Two.epub' ), grouper_track( 'One.m4b' ), grouper_track( 'Two.m4b' ) ) ) ), 'Where there are several, the names tell.' );
grouper_assert_same( array( array( 'x.m4b', 'b.mp3', 'c.mp3' ) ), grouper_names( grouper_group( array( $parts[0], $parts[2], grouper_track( 'x.m4b', 'The Long Walk' ) ) ) ), 'A book recorded in two formats has both, one after the other.' );

// An agent reads the names of a few files, not of hundreds.
$listed = array_map( static fn( int $number ): array => array( 'name' => "{$number}.mp3", 'format' => 'mp3', 'reason_code' => 5 === $number ? 'invalid_file' : null ), range( 1, 40 ) );
$named  = static fn( array $files ): array => Free_Library_Source_Work_Payload::file_names( $files, static fn( array $file ): string => $file['name'] );
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-source-work-payload.php';
grouper_assert_same( array( 'a.epub', '5.mp3', '1.mp3 … 40.mp3, 39 files' ), $named( array_merge( array( array( 'name' => 'a.epub', 'format' => 'epub', 'reason_code' => null ) ), $listed ) ), 'The first, the last and those that need a look.' );
grouper_assert_same( array( '1.mp3', '2.mp3', '3.mp3' ), $named( array_slice( $listed, 0, 3 ) ), 'A few are all named.' );

$whole = Free_Library_Source_Work_Payload::encode( array( 'kind' => 'new_work', 'files' => array_map( static fn( int $number ): array => array( 'format' => 'mp3', 'name' => str_repeat( 'Ж', 100 ) . $number . '.mp3', 'object_uuid' => sprintf( '10000000-0000-4000-8000-%012d', $number ), 'reason_code' => null, 'seconds' => 3600, 'size_bytes' => 50000000 ), range( 1, 1000 ) ) ), array(), true );
grouper_assert_same( 'accepted', $whole['state'], 'A recording of a thousand files with long names can be kept.' );

// What belongs to an item, and what a person arranged.
$work = grouper_group( $parts, array(), array( 'b.mp3' => 5, 'c.mp3' => 5 ) )[0];
grouper_assert_same( array( 'new_version', 5, array( 'extra.mp3', 'a.mp3' ) ), array( $work['kind'], $work['item_id'], array_column( $work['files'], 'object_uuid' ) ), 'A file that came later is offered for the item of the others.' );
grouper_assert_same( array( array( 'x.mp3', 'y.mp3' ) ), grouper_names( grouper_group( array( grouper_track( 'y.mp3', 'B', 2 ), grouper_track( 'x.mp3', 'A', 1 ) ), array( array( 'y.mp3', 'x.mp3' ) ) ) ), 'Two albums that somebody joined are one book.' );

// Scale.
$files = array();
for ( $index = 0; $index < 500; $index++ ) {
	foreach ( array( 'epub', 'pdf', 'jpg', 'opf' ) as $extension ) {
		$files[] = grouper_file( "Book {$index}.{$extension}", array( 'title' => "Book {$index}" ) );
	}
}
$start = hrtime( true );
$works = Free_Library_Source_Work_Grouper::group( $files, array(), array() );
grouper_assert_same( 500, count( $works ), '2,000 files make 500 works.' );
grouper_assert_same( true, ( hrtime( true ) - $start ) < 1000000000, 'In well under a second.' );

echo "Source work grouper contract passed.\n";

<?php
/**
 * Contract coverage for the RIS reader.
 *
 * The records are invented, in the forms Zotero, Mendeley and EndNote write.
 */

define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );

require_once __DIR__ . '/../free-library/includes/core/class-free-library-catalogue-ris-reader.php';

function ris_same( $expected, $actual, string $message ): void {
	if ( $expected !== $actual ) {
		fwrite( STDERR, "FAIL: {$message} (expected " . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ")\n" );
		exit( 1 );
	}
}

function ris_records( string $text ): array {
	return iterator_to_array( Free_Library_Catalogue_RIS_Reader::read( $text ), false );
}

// Zotero: two spaces, CRLF, a byte order mark, and tags that are left alone.
$zotero = implode(
	"\r\n",
	array(
		'TY  - JOUR',
		'TI  - Tides and their keepers',
		'AU  - Marlow, Edith',
		'AU  - Quill, Tom, Jr.',
		'T2  - Journal of Invented Coasts',
		'J2  - J. Inv. Coasts',
		'DA  - 2019/05/03/',
		'PY  - 2019',
		'VL  - 12',
		'IS  - 3',
		'SP  - 12',
		'EP  - 34',
		'SN  - 1234-5678',
		'DO  - 10.5555/tides.1',
		'LA  - en',
		'AB  - Line one of the summary',
		'and line two.',
		'',
		'US - led work opens a second paragraph.',
		'KW  - tides',
		'KW  - harbours; Europe, northern',
		'N1  - a private note',
		'UR  - https://example.org/a',
		'L1  - files/1/a.pdf',
		'C1  - nothing',
		'ER  - ',
		'',
	)
);
ris_same(
	array(
		array(
			'type'        => 'article',
			'title'       => 'Tides and their keepers',
			'container'   => 'Journal of Invented Coasts',
			'authors'     => array( 'Marlow, Edith', 'Quill, Tom, Jr.' ),
			'tags'        => array( 'tides', 'harbours', 'Europe, northern' ),
			'published'   => '2019/05/03',
			'volume'      => '12',
			'issue'       => '3',
			'doi'         => '10.5555/tides.1',
			'language'    => 'en',
			'description' => "Line one of the summary and line two.\n\nUS - led work opens a second paragraph.",
			'pages'       => '12-34',
			'number'      => 1,
		),
	),
	ris_records( $zotero ),
	'a journal article as Zotero writes it'
);

// A book and an edited book: what A2, A3, T2 and SP mean depends on the type.
$books = <<<'RIS'
TY  - BOOK
BT  - A field guide to nothing
T3  - Guides
AU  - Reed, Ana
ED  - Stone, Bea
A2  - Series, Sid
A3  - Volume, Vera
A4  - Turner, Ola
SN  - 978-0-000-00001-9 0000000019 (pbk.)
SP  - 240
PY  - 2001///
PB  - Invented Press
CY  - Leeds
ET  - 2nd
ER  -

TY - EDBOOK
T1 - Collected inventions
A1 - Vale, Cy
T2 - Shelf series
Y1 - 1999
ER -
RIS;
$books = ris_records( $books );
ris_same( 'A field guide to nothing', $books[0]['title'], 'BT is the title of a book without TI' );
ris_same( 'Guides', $books[0]['series'], 'T3 is the series of a book' );
ris_same( false, isset( $books[0]['container'] ), 'a book has no container' );
ris_same( array( 'Stone, Bea', 'Volume, Vera' ), $books[0]['editors'], 'ED and A3 edit a book' );
ris_same( array( 'Series, Sid' ), $books[0]['contributors'], 'A2 of a book is the series editor' );
ris_same( array( 'Turner, Ola' ), $books[0]['translators'], 'A4 translates' );
ris_same( array( '978-0-000-00001-9', '0000000019' ), $books[0]['isbn'], 'two ISBNs in one line' );
ris_same( false, isset( $books[0]['pages'] ), 'a lone SP in a book is a page count' );
ris_same( '2001', $books[0]['published'], 'empty date parts are cut' );
ris_same( array( 'Vale, Cy' ), $books[1]['editors'], 'the authors of EDBOOK are editors' );
ris_same( false, isset( $books[1]['authors'] ), 'EDBOOK has no authors of its own' );
ris_same( 'Shelf series', $books[1]['series'], 'T2 is the series of a book without T3' );

// EndNote and Mendeley: ER missing, a chapter, a date without a year, several kinds of type.
$mixed = ris_records( "TY  - CHAP\nTI  - A chapter\nT2  - The whole book\nA2  - Stone, Bea\nDA  - May 3\nPY  - 2012\nSP  - 7-19\nTY  - THES\nCT  - A thesis\nTY  - RPRT\nTY  - GEN\nTI  - Loose\nJO  - Somewhere" );
ris_same( array( 'chapter', 'thesis', 'report', 'other' ), array_column( $mixed, 'type' ), 'types' );
ris_same( array( 1, 2, 3, 4 ), array_column( $mixed, 'number' ), 'records are numbered, ER or not' );
ris_same( 'The whole book', $mixed[0]['container'], 'T2 of a chapter is its book' );
ris_same( array( 'Stone, Bea' ), $mixed[0]['editors'], 'A2 of a chapter edits' );
ris_same( '2012', $mixed[0]['published'], 'the date that starts with a year' );
ris_same( '7-19', $mixed[0]['pages'], 'a range in SP stays' );
ris_same( 'A thesis', $mixed[1]['title'], 'CT is a title' );

ris_same( true, Free_Library_Catalogue_RIS_Reader::looks_like( "Provider: somebody\r\n\r\nTY  - BOOK\r\n" ), 'a RIS file' );
ris_same( false, Free_Library_Catalogue_RIS_Reader::looks_like( "TI  - No record\nTY  - BOOK\n" ), 'another tag first' );
ris_same( false, Free_Library_Catalogue_RIS_Reader::looks_like( "@book{a, title={TY  - }}\n" ), 'a BibTeX file' );
ris_same( false, Free_Library_Catalogue_RIS_Reader::looks_like( "Title,Author\nTY  - A Story,Ann\n" ), 'a table whose row begins like a record' );
ris_same( true, Free_Library_Catalogue_RIS_Reader::looks_like( "TY  - Journal Article\nTI  - A\n" ), 'a type in words' );

// A conference paper names the conference and the proceedings.
$papers = ris_records( "TY  - CONF\nTI  - Paper\nT2  - Symposium\nC3  - Proceedings\nER  - \nTY  - CPAPER\nTI  - Other\nT2  - Symposium\nER  - \nTY  - JOUR\nTI  - Third\nT2  - Journal\nC3  - Something\nER  - \n" );
ris_same( array( 'Proceedings', 'Symposium', 'Journal' ), array_column( $papers, 'container' ), 'what each is in' );

// One record cannot fill the memory, and the next is read all the same.
$heavy = ris_records( "TY  - BOOK\nTI  - Heavy\n" . str_repeat( "KW  - a\n", 500000 ) . "and on\nER  - \nTY  - BOOK\nTI  - Next\nER  - \n" );
ris_same( array( 'Heavy', 'Next' ), array_column( $heavy, 'title' ), 'a record of half a million keywords' );
ris_same( array(), ris_records( "no records here\n" ), 'text without records' );

// A very long value on one line and over many lines.
$long  = str_repeat( 'abcd efgh ', 20000 );
$found = ris_records( "TY  - BOOK\nAB  - {$long}\nKW  - " . str_repeat( ';', 200000 ) . "\n" . str_repeat( "more\n", 20000 ) . "ER  - \n" );
ris_same( trim( $long ), $found[0]['description'], 'an abstract of 200 kB' );

echo "Catalogue RIS reader checks passed.\n";

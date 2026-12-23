<?php
/**
 * Contract for reading exported catalogues of separated values. All rows are invented.
 */

define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-catalogue-text.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-catalogue-csv-reader.php';

function csv_assert_same( $expected, $actual, string $message ): void {
	if ( $expected !== $actual ) {
		fwrite( STDERR, "FAIL: {$message} (expected " . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ")\n" );
		exit( 1 );
	}
}

/** Inspect a file and read it with the guesses. */
$import = static function ( string $text ): array {
	$seen    = Free_Library_Catalogue_CSV_Reader::inspect( $text );
	$fields  = array_column( $seen['columns'], 'field' );
	$records = iterator_to_array( Free_Library_Catalogue_CSV_Reader::read( $text, $seen['delimiter'], $seen['has_heading'], $fields ), false );
	return array( $seen, $fields, $records );
};

// Goodreads.
$goodreads = 'Book Id,Title,Author,Author l-f,Additional Authors,ISBN,ISBN13,My Rating,Average Rating,Publisher,Binding,Number of Pages,Year Published,Original Publication Year,Date Read,Date Added,Bookshelves,Exclusive Shelf,My Review,Private Notes,Owned Copies' . "\n"
	. '1,"The Salt Road (The Long Ways, #2)",Ann Writer,"Writer, Ann","Bo Helper (Translator), Cy Second","=""0306406152""","=""9780306406157""",5,4.1,Harbour,Hardcover,310,2019,2001,2020/10/25,2020/10/21,"sea, to-read",read,"Lovely
two lines",secret,1' . "\n"
	. '2,Plain Title,Di Author,"Author, Di",,"=""""","=""""",0,4,,Paperback,,,,,,,to-read,,,0' . "\n";
list( $seen, $fields, $records ) = $import( $goodreads );
csv_assert_same( array( ',', true, 2 ), array( $seen['delimiter'], $seen['has_heading'], $seen['rows'] ), 'Goodreads is comma separated with headings.' );
csv_assert_same(
	array( 'nothing', 'title', 'authors', 'nothing', 'authors', 'isbn', 'isbn', 'personal', 'nothing', 'publisher', 'nothing', 'pages', 'published', 'nothing', 'personal', 'personal', 'tags', 'personal', 'personal', 'personal', 'personal' ),
	$fields,
	'Goodreads columns.'
);
csv_assert_same( array(), $seen['columns'][18]['samples'], 'A review is not shown.' );
csv_assert_same(
	array(
		'title'        => 'The Salt Road',
		'authors'      => array( 'Ann Writer', 'Cy Second' ),
		'translators'  => array( 'Bo Helper' ),
		'isbn'         => array( '0306406152', '9780306406157' ),
		'publisher'    => 'Harbour',
		'pages'        => '310',
		'published'    => '2019',
		'tags'         => array( 'sea' ),
		'series'       => 'The Long Ways',
		'series_index' => '2',
		'number'       => 1,
	),
	$records[0],
	'A Goodreads record, with the series out of the title and nothing personal.'
);
csv_assert_same(
	array(
		'title'   => 'Plain Title',
		'authors' => array( 'Di Author' ),
		'number'  => 2,
	),
	$records[1],
	'Empty Goodreads cells give no keys.'
);
$elsewhere = $import( "Title,Author\n\"The Salt Road (The Long Ways, #2)\",Ann Writer\n" )[2];
csv_assert_same( 'The Salt Road (The Long Ways, #2)', $elsewhere[0]['title'], 'Another file keeps its title.' );
$shelved = $import( "Book Id,Title,Author l-f,Bookshelves,Exclusive Shelf\n1,A,x,\"to-read, sea, currently-reading\",read\n2,B,x,read,read\n" )[2];
csv_assert_same( array( array( 'sea' ), false ), array( $shelved[0]['tags'], isset( $shelved[1]['tags'] ) ), 'Reading status is no tag.' );
csv_assert_same( array( 'read' ), $import( "Title,Tags\nA,read\n" )[2][0]['tags'], 'Another file keeps its tags.' );

// StoryGraph.
$storygraph = 'Title,Authors,Contributors,ISBN/UID,Format,Read Status,Date Added,Last Date Read,Read Count,Star Rating,Review,Tags,Owned?' . "\n"
	. 'Tides,"Ursula K. Le Guin, Todd Barton, Margaret Chodos-Irvine","Ann Draw (Illustrator), Bo Turn (Translator)",9780306406157,,to-read,2021/05/10,"",0,"","","poetry, sea",No' . "\n"
	. 'Family Name First,"Doe, Jane","",abc123,,read,2021/05/10,"",1,5.0,"","",No' . "\n";
list( , $fields, $records ) = $import( $storygraph );
csv_assert_same( array( 'title', 'authors', 'contributors', 'isbn', 'nothing', 'personal', 'personal', 'personal', 'personal', 'personal', 'personal', 'tags', 'personal' ), $fields, 'StoryGraph columns.' );
csv_assert_same( array( 'Ursula K. Le Guin', 'Todd Barton', 'Margaret Chodos-Irvine' ), $records[0]['authors'], 'Commas part several names.' );
csv_assert_same( array( array( 'Ann Draw' ), array( 'Bo Turn' ) ), array( $records[0]['contributors'], $records[0]['translators'] ), 'Roles decide the list.' );
csv_assert_same( array( array( 'Doe, Jane' ), array( 'abc123' ) ), array( $records[1]['authors'], $records[1]['isbn'] ), 'A comma that turns a name round stays, and values stay as written.' );

// LibraryThing, tab separated.
$librarything = implode( "\t", array( 'Book Id', 'Title', 'Sort Character', 'Primary Author', 'Primary Author Role', 'Secondary Author', 'Secondary Author Roles', 'Publication', 'Date', 'Review', 'Rating', 'Comment', 'Private Comment', 'Summary', 'Tags', 'Collections', 'Languages', 'Original Languages', 'ISBN', 'ISBNs', 'Entry Date', 'Subjects' ) ) . "\n"
	. implode( "\t", array( '11', 'Harbour Lights', '1', 'Writer, Ann', '', 'Helper, Bo (Translator)', '', 'Seaward Press (1979), Paperback', '1979', 'fine', '4.5', 'mine', 'also mine', 'Harbour Lights by Ann Writer', 'novel, sea', 'Your library', 'French', 'Spanish', '[0306406152]', '0306406152, 9780306406157', '[2006-08-09]', 'Harbours -- Poetry, 20th century' ) ) . "\n"
	. implode( "\t", array( '12', 'Other', '1', '', '', '', '', 'Quay Books (2005), Edition: Reprint, 384 pages', '', '', '', '', '', '', 'Ships|Boats > Fiction', '', '', '', '', '', '', '' ) ) . "\n";
list( $seen, $fields, $records ) = $import( $librarything );
csv_assert_same( "\t", $seen['delimiter'], 'LibraryThing uses tabs.' );
$columns = static fn( string $headings ): array => array_column( Free_Library_Catalogue_CSV_Reader::inspect( $headings . "\na,b,c\n" )['columns'], 'field' );
csv_assert_same( array( 'title', 'nothing', 'tags' ), $columns( 'Title,Subjects,Tags' ), 'Subject headings give way to tags.' );
csv_assert_same( array( 'title', 'tags', 'nothing' ), $columns( 'Title,Subject,Year of nothing' ), 'Without other tags, subjects are tags.' );
foreach (
	array(
		'Little, Brown (1896), Paperback'  => array( 'Little, Brown', '1896' ),
		'Quay Books, 1990'                 => array( 'Quay Books', '1990' ),
		'Seaward (Paris) (1989), Hardcover' => array( 'Seaward (Paris)', '1989' ),
	) as $cell => $expected
) {
	$found = iterator_to_array( Free_Library_Catalogue_CSV_Reader::read( '"' . $cell . '"', ',', false, array( 'publication' ) ), false )[0];
	csv_assert_same( $expected, array( $found['publisher'], $found['published'] ), $cell );
}
csv_assert_same( array( 'nothing', 'title', 'nothing', 'authors', 'nothing', 'contributors', 'nothing', 'publication', 'published', 'personal', 'personal', 'personal', 'personal', 'nothing', 'tags', 'nothing', 'language', 'nothing', 'isbn', 'isbn', 'personal', 'nothing' ), $fields, 'LibraryThing columns.' );
csv_assert_same(
	array(
		'title'       => 'Harbour Lights',
		'authors'     => array( 'Writer, Ann' ),
		'translators' => array( 'Helper, Bo' ),
		'published'   => '1979',
		'tags'        => array( 'novel', 'sea' ),
		'language'    => 'French',
		'isbn'        => array( '0306406152', '9780306406157' ),
		'publisher'   => 'Seaward Press',
		'number'      => 1,
	),
	$records[0],
	'A LibraryThing record.'
);
csv_assert_same( array( 'Quay Books', '2005', array( 'Ships', 'Boats > Fiction' ) ), array( $records[1]['publisher'], $records[1]['published'], $records[1]['tags'] ), 'Publisher and year from one cell.' );

// Calibre.
$calibre = "\xEF\xBB\xBF" . 'author_sort,authors,comments,identifiers,languages,pubdate,publisher,rating,series,series_index,tags,title,title_sort,uuid' . "\n"
	. '"Writer, Ann & Helper, Bo","Ann Writer & Bo Helper","A *short* note","isbn:9780306406157,doi:10.5555/abc","eng","2019-03-04T00:00:00+01:00","Harbour","4","Ways","2.0","sea, salt","Calibre Book","Calibre Book","x-1"' . "\n";
$calibre = Free_Library_Catalogue_Text::decode( $calibre )['text'];
list( , $fields, $records ) = $import( $calibre );
csv_assert_same( array( 'nothing', 'authors', 'description', 'isbn', 'language', 'published', 'publisher', 'personal', 'series', 'series_index', 'tags', 'title', 'nothing', 'nothing' ), $fields, 'Calibre columns.' );
csv_assert_same( array( array( 'Ann Writer', 'Bo Helper' ), array( 'isbn:9780306406157', 'doi:10.5555/abc' ), '2.0' ), array( $records[0]['authors'], $records[0]['isbn'], $records[0]['series_index'] ), 'A Calibre record.' );

// A German spreadsheet: semicolons, Windows-1252, headings in German.
$german = (string) iconv( 'UTF-8', 'CP1252', "Titel;Autor;Verlag;Erscheinungsjahr;Sprache;ISBN;Seiten;Art\r\n" . "\"Über Wege, Stege; und Brücken\";Müller, Jürgen und Groß, Anna;Kai Verlag;1998;Deutsch;9,78E+12;12-20;Buchkapitel\r\n" . ";;;;;;;\r\n" . "Zweites;\"Meier, Ute (Hrsg.); Weiß, Uwe et al.\";;;;978-0-306-40615-7;;Buch\r\n" );
$german = Free_Library_Catalogue_Text::decode( $german );
csv_assert_same( 'windows-1252', $german['encoding'], 'A German code page.' );
list( $seen, $fields, $records ) = $import( $german['text'] );
csv_assert_same( array( ';', 2 ), array( $seen['delimiter'], $seen['rows'] ), 'A row of empty cells is no record.' );
csv_assert_same( array( 'title', 'authors', 'publisher', 'published', 'language', 'isbn', 'pages', 'nothing' ), $fields, 'German headings.' );
csv_assert_same( 'Über Wege, Stege; und Brücken', $records[0]['title'], 'A quoted separator.' );
csv_assert_same( array( 'Müller, Jürgen', 'Groß, Anna' ), $records[0]['authors'], '"und" parts names too.' );
csv_assert_same( false, isset( $records[0]['isbn'] ), 'An ISBN turned into a number is dropped.' );
csv_assert_same( array( array( 'Meier, Ute' ), array( 'Weiß, Uwe' ), 2 ), array( $records[1]['editors'], $records[1]['authors'], $records[1]['number'] ), 'A German editor.' );

// Headings in other languages, however they are spelt.
foreach (
	array(
		'Titre;Auteur;Année;Éditeur;Langue;Sujet',
		'Título;Autor;Año;Editorial;Idioma;Materia',
		'Titolo;Autore;Anno;Editore;Lingua;Soggetto',
		'Titel;Auteur;Jaar;Uitgever;Taal;Onderwerp',
		'Tytuł;Autor;Rok wydania;Wydawnictwo;Język;Temat',
		'Cím;Szerző;Kiadás éve;Kiadó;Nyelv;Tárgy',
		'Título;Autor;Ano;Editora;Língua;Assunto',
	) as $headings
) {
	csv_assert_same( array( 'title', 'authors', 'published', 'publisher', 'language', 'tags' ), array_column( Free_Library_Catalogue_CSV_Reader::inspect( "{$headings}\na;b;1999;d;e;f\n", ';' )['columns'], 'field' ), $headings );
}
csv_assert_same( array( 'title', 'nothing' ), array_column( Free_Library_Catalogue_CSV_Reader::inspect( "Title,Titel\nx,y\n" )['columns'], 'field' ), 'Only the first column keeps a field.' );

// People in one cell.
$people = static fn( string $cell ): array => iterator_to_array( Free_Library_Catalogue_CSV_Reader::read( '"' . $cell . '"', ',', false, array( 'authors' ) ), false )[0]['authors'];
csv_assert_same( array( 'Ann Writer', 'Bo Helper', 'Cy Second', 'Di Third' ), $people( "Ann Writer & Bo Helper|Cy Second\nDi Third and others" ), 'Every separator of names.' );
csv_assert_same( array( 'Research & Development Institute', 'Bo Helper' ), $people( 'Research && Development Institute & Bo Helper' ), 'A doubled ampersand is part of a name.' );
csv_assert_same( array( 'Ann Writer', 'Bo Helper' ), $people( 'Ann Writer and Bo Helper; Ann Writer, et al.' ), 'A name is listed once.' );
csv_assert_same( array( 'Writer, Ann', 'Helper, Bo' ), $people( 'Writer, Ann et Helper, Bo' ), '"et" parts names too.' );
csv_assert_same( array( 'Institute of Tides, Northern Branch' ), $people( 'Institute of Tides, Northern Branch' ), 'A comma in a name that is no list.' );
csv_assert_same( array( 'Bo Helper (pseudonym)' ), $people( 'Bo Helper (pseudonym)' ), 'Brackets that name no role stay.' );

// Without headings.
$bare = "Some Book,9780306406157,\"" . str_repeat( 'ż', 130 ) . "\"\nAnother,[0306406152],b\nThird,,c\nFourth,9780306406157,d\n";
$seen = Free_Library_Catalogue_CSV_Reader::inspect( $bare );
csv_assert_same( array( false, 4 ), array( $seen['has_heading'], $seen['rows'] ), 'No row names a heading.' );
csv_assert_same( array( 'nothing', 'isbn', 'nothing' ), array_column( $seen['columns'], 'field' ), 'Only a column of ISBNs is guessed.' );
csv_assert_same( array( 'Some Book', 'Another', 'Third' ), $seen['columns'][0]['samples'], 'Three samples.' );
csv_assert_same( str_repeat( 'ż', 120 ), $seen['columns'][2]['samples'][0], 'A long sample is cut.' );
csv_assert_same( false, Free_Library_Catalogue_CSV_Reader::inspect( "Title,9780306406157\n" )['has_heading'], 'A row with an ISBN is data.' );
csv_assert_same( true, Free_Library_Catalogue_CSV_Reader::inspect( "x,y\n1,2\n", null, true )['has_heading'], 'The user says it is a heading.' );
csv_assert_same( 'title', Free_Library_Catalogue_CSV_Reader::inspect( "Title\nOne\n" )['columns'][0]['field'], 'One column.' );
csv_assert_same( '|', Free_Library_Catalogue_CSV_Reader::inspect( "Title|Author\na, b|c\nd|e\n" )['delimiter'], 'Pipes.' );
csv_assert_same( ';', Free_Library_Catalogue_CSV_Reader::inspect( "Title;Author\ra;b\rc;d\r" )['delimiter'], 'Carriage returns alone end lines.' );
csv_assert_same( 2, Free_Library_Catalogue_CSV_Reader::inspect( "Title;Author\ra;b\rc;d\r" )['rows'], 'Two rows.' );
csv_assert_same( 200, count( Free_Library_Catalogue_CSV_Reader::inspect( str_repeat( 'a,', 250 ) . "a\n" )['columns'] ), 'At most 200 columns.' );
csv_assert_same( null, Free_Library_Catalogue_CSV_Reader::inspect( "\n  \n,,\n" ), 'No rows.' );

// A large file, row by row.
$large = "Title,Author,Year,ISBN,Tags\n";
for ( $index = 0; $index < 20000; $index++ ) {
	$large .= "Book {$index},\"Writer, Ann\",1999,9780306406157,\"one, two\"\n";
}
$started = microtime( true );
$count   = 0;
list( $seen, $fields ) = array( Free_Library_Catalogue_CSV_Reader::inspect( $large ), array( 'title', 'authors', 'published', 'isbn', 'tags' ) );
foreach ( Free_Library_Catalogue_CSV_Reader::read( $large, ',', true, $fields ) as $record ) {
	++$count;
}
csv_assert_same( array( 20000, 20000, 20000 ), array( $seen['rows'], $count, $record['number'] ), 'All rows.' );
printf( "Read 20000 rows in %.2f s.\n", microtime( true ) - $started );

$seen = Free_Library_Catalogue_CSV_Reader::inspect( "Title,ISBN\nOne,\"=\"\"\"\"\"\nTwo,\"=\"\"9780306406157\"\"\"\n" );
csv_assert_same( array( '9780306406157' ), $seen['columns'][1]['samples'], 'Samples are shown without what an export wraps around them.' );

$old = Free_Library_Catalogue_CSV_Reader::inspect( "Title,Note\rOne,\"two\nlines\"\rTwo,x\r" );
csv_assert_same( array( 2, array( 'One', 'Two' ) ), array( $old['rows'], $old['columns'][0]['samples'] ), 'Lines that end with a carriage return alone, with a line break in a cell.' );

echo "Catalogue CSV reader contract passed.\n";

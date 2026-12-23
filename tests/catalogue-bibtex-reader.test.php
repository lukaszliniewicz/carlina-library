<?php
/**
 * Contract coverage for the BibTeX and BibLaTeX reader.
 *
 * The records are invented, in the forms Zotero, Mendeley and JabRef write.
 */

define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );

require_once __DIR__ . '/../free-library/includes/core/class-free-library-catalogue-bibtex-reader.php';

function bibtex_same( $expected, $actual, string $message ): void {
	if ( $expected !== $actual ) {
		fwrite( STDERR, "FAIL: {$message} (expected " . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ")\n" );
		exit( 1 );
	}
}

function bibtex_records( string $text ): array {
	return iterator_to_array( Free_Library_Catalogue_BibTeX_Reader::read( $text ), false );
}

// Zotero: braces, a month macro, file and note fields that are left alone.
$zotero = <<<'BIB'

@article{marlow_tides_2019,
	title = {Tides of the {North} {Sea}},
	subtitle = "A {``quiet''} study -- with \emph{notes} \& 5\% more",
	volume = {12},
	number = {3},
	pages = {12--34},
	doi = {10.5555/a\_b},
	journal = {Journal of Invented Coasts},
	author = {Marlow, Edith and {Harbour Trust and Sons} and Jan van der Berg and King, Jr., Martin and Quill, Tom and others},
	month = mar,
	year = {2019},
	keywords = {tides, harbours},
	abstract = {First paragraph
goes on.

Second~one.},
	file = {Full Text:files/1/a.pdf:application/pdf},
	note = {private},
	url = {https://example.org},
}
BIB;
bibtex_same(
	array(
		array(
			'type'        => 'article',
			'title'       => 'Tides of the North Sea',
			'subtitle'    => 'A “quiet” study – with notes & 5% more',
			'container'   => 'Journal of Invented Coasts',
			'volume'      => '12',
			'issue'       => '3',
			'description' => "First paragraph goes on.\n\nSecond one.",
			'published'   => '2019-03',
			'pages'       => '12-34',
			'doi'         => '10.5555/a_b',
			'authors'     => array( 'Marlow, Edith', '{Harbour Trust and Sons}', 'van der Berg, Jan', 'King, Jr., Martin', 'Quill, Tom' ),
			'tags'        => array( 'tides', 'harbours' ),
			'number'      => 1,
		),
	),
	bibtex_records( $zotero ),
	'an article as Zotero writes it'
);

// LaTeX escapes of older files, and names with "Jr" or "von" and no comma.
$escapes = bibtex_records(
	<<<'BIB'
@book{a,
  title = {G{\"o}del, {\'E}cole, \v{Z}i\v{z}ek, Fran\c{c}ois, Mal\c cev, na\"{\i}ve, Stra{\ss}e, \O rsted, {\L}\'od\'z, \ae{}on},
  author = {Kurt G{\"o}del and Sam Doe Jr. and Ludwig van Beethoven and {\'E}mile Zola},
  publisher = {$\backslash$ and \textbf{Bold} \unknown{kept} \{x\} \textbackslash{} {\textasciitilde}}
}
BIB
);
bibtex_same( 'Gödel, École, Žižek, François, Malçev, naïve, Straße, Ørsted, Łódź, æon', $escapes[0]['title'], 'accents and special letters' );
bibtex_same( array( 'Kurt Gödel', 'Doe, Jr., Sam', 'van Beethoven, Ludwig', 'Émile Zola' ), $escapes[0]['authors'], 'names as written, except with von or Jr' );
bibtex_same( '\\ and Bold unknown{kept} {x} \\ ~', $escapes[0]['publisher'], 'an unknown command loses only its backslash' );

// BibLaTeX, strings, joining, comments, parentheses, crossref and JabRef's blocks.
$biblatex = <<<'BIB'
% Encoding: UTF-8
@string{press = "Invented Press"}
@STRING(city = {Leeds})
@preamble{ "\newcommand{\x}{y}" }
@comment{
@book{hidden, title = {Not a record}}
}
@InCollection{child,
  title = {A chapter},
  author = {Reed, Ana},
  translator = {Turner, Ola},
  pages = {5 -- 9},
  crossref = {Parent},
}
@book(second,
  title = "Second " # "book, " # press,
  series = {Guides},
  number = 4,
  date = {2001-05-03},
  publisher = press # " of " # city,
  location = city,
  isbn = {9780000000019 0000000019},
  keywords = {a, b; c},
  langid = {british},
)
@collection{parent,
  title = {The whole book},
  editor = {Stone, Bea},
  publisher = {Parent Press},
  year = 1999,
  month = {12},
}
@mastersthesis{t, school = {Invented University}, title = {T}}
@techreport{r, institution = {Invented Institute}, title = {R}, number = {7}}
@online{o, title = {O}}
@Comment{jabref-meta: databaseType:biblatex;}
BIB;
$found = bibtex_records( str_replace( "\n", "\r\n", $biblatex ) );
bibtex_same( array( 'chapter', 'book', 'book', 'thesis', 'report', 'other' ), array_column( $found, 'type' ), 'types' );
bibtex_same( array( 1, 2, 3, 4, 5, 6 ), array_column( $found, 'number' ), 'strings, preambles and comments are not records' );
bibtex_same(
	array(
		'type'        => 'chapter',
		'title'       => 'A chapter',
		'publisher'   => 'Parent Press',
		'container'   => 'The whole book',
		'published'   => '1999-12',
		'pages'       => '5-9',
		'authors'     => array( 'Reed, Ana' ),
		'editors'     => array( 'Stone, Bea' ),
		'translators' => array( 'Turner, Ola' ),
		'number'      => 1,
	),
	$found[0],
	'a chapter takes from its parent'
);
bibtex_same( 'Second book, Invented Press', $found[1]['title'], 'joining with #' );
bibtex_same( 'Invented Press of Leeds', $found[1]['publisher'], 'macros' );
bibtex_same( 'Leeds', $found[1]['place'], 'location' );
bibtex_same( '4', $found[1]['series_index'], 'number of a book in a series' );
bibtex_same( '2001-05-03', $found[1]['published'], 'date as it stands' );
bibtex_same( array( '9780000000019', '0000000019' ), $found[1]['isbn'], 'two ISBNs' );
bibtex_same( array( 'a, b', 'c' ), $found[1]['tags'], 'semicolons before commas' );
bibtex_same( 'british', $found[1]['language'], 'langid' );
bibtex_same( 'Invented University', $found[3]['publisher'], 'school' );
bibtex_same( false, isset( $found[4]['issue'] ) || isset( $found[4]['series_index'] ), 'a report number is neither' );

// Broken entries: missing commas, an unclosed brace, an unclosed quote and junk.
$broken = bibtex_records(
	<<<'BIB'
@book{one title = {One} year = 2000 publisher = {P}}
@book{two,
  year = 2001,
  title = {Never closed,
@book{three, title = {Three}}
@book{four, title = "Never closed,
  author = {A}
@book{five, title = {Five}, junk junk}
  @book{six,
  title = {Six @ work, mail@example.org},
BIB
);
bibtex_same( array( 'One', null, 'Three', null, 'Five', 'Six @ work, mail@example.org' ), array_map( static function ( $record ) { return $record['title'] ?? null; }, $broken ), 'reading goes on after a broken entry' );
bibtex_same( '2000', $broken[0]['published'], 'fields without commas' );
bibtex_same( '2001', $broken[1]['published'], 'what was read before the break stays' );

bibtex_same( true, Free_Library_Catalogue_BibTeX_Reader::looks_like( "% c\n@string{a = {b}}\n@Book{key,\n}" ), 'a BibTeX file' );
bibtex_same( true, Free_Library_Catalogue_BibTeX_Reader::looks_like( "@book(key, title={x})" ), 'parentheses' );
bibtex_same( false, Free_Library_Catalogue_BibTeX_Reader::looks_like( "TY  - BOOK\nAB  - write to me@example{dot}org\n" ), 'a RIS file' );
bibtex_same( false, Free_Library_Catalogue_BibTeX_Reader::looks_like( 'title,author' ), 'a CSV file' );

bibtex_same( true, Free_Library_Catalogue_BibTeX_Reader::looks_like( '@string{p = {Press}} @book{key, title={x}}' ), 'an entry behind a declaration' );
bibtex_same( true, Free_Library_Catalogue_BibTeX_Reader::looks_like( '@string(p = "Press") @book(key, title=p)' ), 'the same with parentheses' );

// An entry without a key is nobody's parent, and a tie over two letters is left out.
$loose = bibtex_records( "@book{, title = {Keyless}, publisher = {P}}\n@inbook{a, title = {A}}\n@inbook{b, title = {B}, crossref = {c}}\n@book{c, title = {C}, publisher = {Q}}\n@book{d, title = {\\t{oo} and \\t{a}}}" );
bibtex_same( null, $loose[1]['publisher'] ?? null, 'nothing is taken from an entry without a key' );
bibtex_same( 'Q', $loose[2]['publisher'] ?? null, 'a named parent is still used' );
bibtex_same( 'oo and a', end( $loose )['title'] ?? null, 'a tie over letters' );
$volumes = bibtex_records( "@incollection{a, title = {A}, crossref = {p}}\n@incollection{b, title = {B}, volume = {7}, location = {Leeds}, crossref = {p}}\n@book{p, title = {Collected Works}, volume = {2}, address = {York}}" );
bibtex_same( array( '2', '7' ), array( $volumes[0]['volume'] ?? null, $volumes[1]['volume'] ?? null ), 'a chapter takes the volume of its book, unless it has one' );
bibtex_same( array( 'York', 'Leeds' ), array( $volumes[0]['place'] ?? null, $volumes[1]['place'] ?? null ), 'and the place' );
$start = microtime( true );
$many  = '';
for ( $i = 0; $i < 40000; $i++ ) {
	$many .= "@string{m{$i} = {Name {$i}}}\n";
}
bibtex_same( 'Name 39999', bibtex_records( $many . '@book{k, title = m39999}' )[0]['title'], '40,000 definitions' );
bibtex_same( true, microtime( true ) - $start < 5, 'definitions are not copied for each other' );

// Nothing runs away, however long or badly closed.
$long  = str_repeat( 'abcd \\"o -- ', 17000 );
$start = microtime( true );
$found = bibtex_records( "@book{a, abstract = {{$long}}}\n@book{b, title = {" . str_repeat( '{', 100000 ) . str_repeat( ' ', 100000 ) . "\n@book{c, title={C}}\n" . str_repeat( "@comment{\n", 20000 ) . str_repeat( ' @x{y', 20000 ) );
bibtex_same( str_repeat( 'abcd ö – ', 16999 ) . 'abcd ö –', $found[0]['description'], 'an abstract of 200 kB' );
bibtex_same( 'C', $found[2]['title'], 'an unclosed brace of 200 kB' );
bibtex_same( true, microtime( true ) - $start < 20, 'no pattern runs away' );
$doubling = "@string{a = {0123456789}}\n" . str_repeat( "@string{a = a # a}\n", 40 ) . "@book{d, title = a}\n";
bibtex_same( true, strlen( bibtex_records( $doubling )[0]['title'] ) <= 1048576, 'macros of macros stop growing' );

$start = microtime( true );
bibtex_same( 20000, count( bibtex_records( str_repeat( '@misc{k, title={T}, abstract={' . str_repeat( 'x', 200 ) . '}} ', 20000 ) ) ), 'every entry of a file of one line' );
bibtex_same( true, microtime( true ) - $start < 20, 'a file of one line is not copied for every entry' );

echo "Catalogue BibTeX reader checks passed.\n";

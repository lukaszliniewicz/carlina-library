<?php
/**
 * Contract for cleaning a raw record of a catalogue file.
 */

define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );
require_once dirname( __DIR__ ) . '/free-library/includes/free-library-language-normalization.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-catalogue-record.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-catalogue-csv-reader.php';

function record_assert_same( $expected, $actual, string $message ): void {
	if ( $expected !== $actual ) {
		fwrite( STDERR, "FAIL: {$message} (expected " . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ")\n" );
		exit( 1 );
	}
}

$fields = static fn( array $raw ): ?array => Free_Library_Catalogue_Record::fields( $raw + array( 'title' => 'A Title' ) );
$field  = static fn( string $key, $value ) => $fields( array( $key => $value ) )['fields'][ $key ] ?? null;

record_assert_same(
	array(
		'fields'      => array(
			'title'        => 'Salt: a history',
			'authors'      => array( array( 'name' => 'Ann Writer' ), array( 'name' => 'Ministry of Ports, Coasts' ) ),
			'contributors' => array(
				array(
					'name' => 'Cy Editor',
					'role' => 'editor',
				),
				array(
					'name' => 'Bo Helper',
					'role' => 'translator',
				),
				array(
					'name' => 'Di Draw',
					'role' => 'contributor',
				),
			),
			'publisher'    => 'Harbour',
			'series'       => 'Ways',
			'container'    => 'Journal of Tides',
			'place'        => 'Gdynia',
			'edition'      => '2nd',
			'volume'       => str_repeat( '1', 50 ),
			'issue'        => '3',
			'pages'        => '12-20',
			'series_index' => '3',
			'language'     => 'de',
			'published'    => '2019-10-25',
			'description'  => 'First & second',
			'isbn'         => array( '9780306406157' ),
			'doi'          => '10.5555/abc',
			'tags'         => array( 'sea', 'salt' ),
		),
		'item_type'   => 'article',
		'needs_check' => false,
	),
	Free_Library_Catalogue_Record::fields(
		array(
			'type'         => 'chapter',
			'title'        => ' Salt ',
			'subtitle'     => 'a history',
			'authors'      => array( 'Writer, Ann', '{Ministry of Ports, Coasts}', 'Unknown' ),
			'editors'      => array( 'Cy Editor' ),
			'translators'  => array( 'Helper, Bo' ),
			'contributors' => array( 'Di Draw' ),
			'publisher'    => 'Harbour',
			'series'       => 'Ways',
			'series_index' => '3.0',
			'container'    => 'Journal of Tides',
			'place'        => 'Gdynia',
			'edition'      => '2nd',
			'volume'       => str_repeat( '1', 60 ),
			'issue'        => '3',
			'pages'        => '12-20',
			'language'     => 'Deutsch',
			'published'    => '2019/10/25',
			'description'  => '<p>First &amp;</p><p>second</p><script>x</script>',
			'isbn'         => array( '0-306-40615-2', '9780306406157', 'abc', 'doi:10.5555/ABC' ),
			'tags'         => array( 'sea', 'salt', 'sea', ' ' ),
			'number'       => 1,
		)
	),
	'A full record.'
);

record_assert_same( null, Free_Library_Catalogue_Record::fields( array( 'authors' => array( 'Ann Writer' ) ) ), 'No title, no record.' );
record_assert_same( 'Salt: a history', $fields( array( 'title' => 'Salt: a history', 'subtitle' => 'A History' ) )['fields']['title'], 'A subtitle the title holds is not said twice.' );
record_assert_same(
	array(
		'fields'      => array( 'title' => 'A Title' ),
		'item_type'   => 'book',
		'needs_check' => true,
	),
	$fields( array() ),
	'Nobody named: to be checked.'
);
record_assert_same( false, $fields( array( 'editors' => array( 'Cy Editor' ) ) )['needs_check'], 'An editor is somebody.' );
record_assert_same( true, $fields( array( 'authors' => array( 'Ann Writer' ), 'type' => 'other' ) )['needs_check'], 'An unknown kind is checked.' );
record_assert_same( 'book', $fields( array( 'type' => 'thesis' ) )['item_type'], 'A thesis is a book here.' );

foreach (
	array(
		'2019'                      => '2019',
		'2019-7'                    => '2019-07',
		'2019-03-04T00:00:00+01:00' => '2019-03-04',
		'2007-02-30'                => '2007-02',
		'25.10.2019'                => '2019-10-25',
		'25/10/2019'                => '2019-10-25',
		'10/25/2019'                => '2019-10-25',
		'3/4/2001'                  => '2001',
		'March 2019'                => '2019',
		'c. 1890'                   => '1890',
		'1890?'                     => '1890',
		'1890-1895'                 => '1890',
		'n.d.'                      => null,
		'0101-01-01T00:00:00+00:00' => null,
	) as $written => $date
) {
	record_assert_same( $date, $field( 'published', (string) $written ), "Date {$written}." );
}
foreach (
	array(
		'eng'             => 'en',
		'en_US'           => 'en-US',
		'PL'              => 'pl',
		'Polski'          => 'pl',
		'magyar'          => 'hu',
		'Französisch'     => 'fr',
		'English, French' => 'en',
		'Klingon'         => null,
		'und'             => null,
		'n/a'             => null,
	) as $written => $code
) {
	record_assert_same( $code, $field( 'language', $written ), "Language {$written}." );
}
record_assert_same( null, $fields( array( 'series_index' => '2' ) )['fields']['series_index'] ?? null, 'A number without a series.' );
record_assert_same( 50, count( $fields( array( 'authors' => array_map( static fn( int $n ): string => "Writer {$n}", range( 1, 60 ) ) ) )['fields']['authors'] ), 'Fifty authors at most.' );

// Reading and cleaning a large file together.
$large = "Title,Author,Year,ISBN,Language,Tags,Description\n";
for ( $index = 0; $index < 20000; $index++ ) {
	$large .= "Book {$index},\"Writer, Ann\",1999,9780306406157,English,\"one, two\",\"<p>A description of a book.</p>\"\n";
}
$started = microtime( true );
$count   = 0;
foreach ( Free_Library_Catalogue_CSV_Reader::read( $large, ',', true, array( 'title', 'authors', 'published', 'isbn', 'language', 'tags', 'description' ) ) as $record ) {
	$count += null === Free_Library_Catalogue_Record::fields( $record ) ? 0 : 1;
}
record_assert_same( 20000, $count, 'All records.' );
printf( "Read and cleaned 20000 rows in %.2f s.\n", microtime( true ) - $started );

echo "Catalogue record contract passed.\n";

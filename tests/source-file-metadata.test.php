<?php
/**
 * Contract for bounded metadata extraction from hostile source files.
 */

define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );

class WP_Error {
	public function __construct( $code = '', $message = '', $data = null ) {}
}
function is_wp_error( $value ) {
	return $value instanceof WP_Error;
}

/** Stands for the plugin's storage, which extraction must never reach. */
class Free_Library_Local_Storage {
	public static $constructed = 0;
	public function __construct() {
		++self::$constructed;
	}
	public function upload_file() {
		fwrite( STDERR, "FAIL: a cover was stored.\n" );
		exit( 1 );
	}
	public function get_temp_dir() {
		return sys_get_temp_dir();
	}
	public function get_url() {
		return '';
	}
}

require_once dirname( __DIR__ ) . '/free-library/includes/free-library-language-normalization.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-source-file-metadata.php';

function metadata_assert_same( $expected, $actual, string $message ): void {
	if ( $expected !== $actual ) {
		fwrite( STDERR, "FAIL: {$message} (expected " . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ")\n" );
		exit( 1 );
	}
}

$warnings = array();
set_error_handler(
	static function ( $level, $message ) use ( &$warnings ): bool {
		$warnings[] = $message;
		return true;
	}
);
$root = realpath( sys_get_temp_dir() ) . '/fl-metadata-' . bin2hex( random_bytes( 6 ) );
mkdir( $root, 0700 );
register_shutdown_function(
	static function () use ( $root ): void {
		array_map( 'unlink', (array) glob( $root . '/*' ) );
		rmdir( $root );
	}
);
$extract = static function ( ?string $format, string $content, ?callable $runner = null ) use ( $root ): array {
	$path = $root . '/input';
	file_put_contents( $path, $content );
	$result = Free_Library_Source_File_Metadata::extract( $format, $path, $runner );
	metadata_assert_same( false, strpos( (string) json_encode( $result ), 'fl-metadata-' ), 'No path reaches a result.' );
	return $result;
};
$failed  = static function ( string $reason ): array {
	return array(
		'state'       => 'failed',
		'reason_code' => $reason,
		'metadata'    => null,
	);
};

// OPF: Dublin Core and Calibre's series.
$opf    = static function ( string $body, string $prologue = '' ): string {
	return '<?xml version="1.0" encoding="utf-8"?>' . $prologue . '<package xmlns="http://www.idpf.org/2007/opf" version="2.0" unique-identifier="id">'
		. '<metadata xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:opf="http://www.idpf.org/2007/opf">' . $body . '</metadata></package>';
};
$full   = $opf(
	'<dc:title>  A   Title </dc:title><dc:creator opf:role="trl">Translator</dc:creator><dc:creator opf:role="aut">Ann Author</dc:creator>'
	. '<dc:language>en</dc:language><dc:publisher>Press</dc:publisher><dc:date>2001-05-06T00:00:00+00:00 and more</dc:date>'
	. '<dc:description>&lt;div&gt;&lt;p&gt;First.&lt;/p&gt;&lt;p&gt;Second &amp;amp; last.&lt;/p&gt;&lt;script&gt;x()&lt;/script&gt;&lt;/div&gt;</dc:description>'
	. '<dc:identifier opf:scheme="ISBN">0-306-40615-2</dc:identifier><dc:identifier opf:scheme="DOI">https://doi.org/10.1000/XY.1</dc:identifier>'
	. '<dc:identifier id="id" opf:scheme="uuid">abc</dc:identifier><meta name="calibre:series" content="The Series"/><meta name="calibre:series_index" content="3.0"/>'
);
$result = $extract( 'opf', $full );
metadata_assert_same( array( 'analysed', null ), array( $result['state'], $result['reason_code'] ), 'An OPF is analysed.' );
$metadata = $result['metadata'];
metadata_assert_same( 'A Title', $metadata['title'], 'Title, single-spaced.' );
metadata_assert_same( array( array( 'name' => 'Ann Author' ) ), $metadata['authors'], 'Only authors when there are any.' );
metadata_assert_same( array( 'en', 'Press' ), array( $metadata['language'], $metadata['publisher'] ), 'Language and publisher.' );
metadata_assert_same( '2001-05-06', $metadata['published'], 'Only the day of a date is kept.' );
foreach (
	array(
		'1974'                             => '1974',
		'1974-05'                          => '1974-05',
		'1974-05-06'                       => '1974-05-06',
		'19740506T10:00'                   => '1974-05-06',
		'2017-12-04T23:00:00+00:00'        => '2017-12-05',
		'2017-12-31T23:00:00.000Z'         => '2018-01-01',
		'2018-06-11T04:00:00.000000+00:00' => '2018-06-11',
		'2017-12-04 23:00:00-07:00'        => '2017-12-04',
		'2017-12-04T23:00:00'              => '2017-12-04',
		'0101-01-01T00:00:00+00:00'        => null,
		'NONE'                             => null,
		'20175'                            => null,
	) as $given => $kept
) {
	$dated = $extract( 'opf', $opf( '<dc:title>T</dc:title><dc:date>' . $given . '</dc:date>' ) )['metadata'];
	metadata_assert_same( $kept, $dated['published'] ?? null, 'The date ' . $given );
}
metadata_assert_same( 'First. Second & last.', $metadata['description'], 'The description is plain text.' );
metadata_assert_same( array( '9780306406157' ), $metadata['isbn'], 'ISBN-13.' );
metadata_assert_same( '10.1000/xy.1', $metadata['doi'], 'DOI without a URL.' );
metadata_assert_same(
	array(
		'scheme' => 'uuid',
		'value'  => 'abc',
	),
	$metadata['identifiers'][2],
	'Identifiers are kept.'
);
metadata_assert_same( array( 'The Series', '3' ), array( $metadata['series'], $metadata['series_index'] ), 'Calibre series.' );
metadata_assert_same( array( 'opf' ), array_values( array_unique( $metadata['origins'] ) ), 'Every field names its origin.' );
foreach ( array( 'eng' => 'en', 'en_US' => 'en-US', 'ger-DE' => 'de-DE', 'deu' => 'de', 'grc' => 'grc', 'Polish' => 'pl', 'und' => null, 'see the title page' => null ) as $given => $tag ) {
	metadata_assert_same( $tag, $extract( 'opf', $opf( "<dc:title>T</dc:title><dc:language>{$given}</dc:language>" ) )['metadata']['language'] ?? null, "The language {$given} is written as a tag." );
}
foreach ( array( '&lt;unknown&gt;', 'Unknown', 'Unknown Author', 'Unbekannt', 'Nieznany' ) as $nobody ) {
	metadata_assert_same( false, isset( $extract( 'opf', $opf( "<dc:title>T</dc:title><dc:creator>{$nobody}</dc:creator>" ) )['metadata']['authors'] ), "Nobody is named by {$nobody}." );
}
metadata_assert_same( array( array( 'name' => 'Unknown Soldier' ) ), $extract( 'opf', $opf( '<dc:title>T</dc:title><dc:creator>&lt;unknown&gt;</dc:creator><dc:creator>Unknown Soldier</dc:creator>' ) )['metadata']['authors'], 'A name that only begins like it stays.' );
metadata_assert_same( array_keys( array_diff_key( $metadata, array( 'origins' => 1 ) ) ), array_keys( $metadata['origins'] ), 'Origins cover exactly the fields present.' );
metadata_assert_same( false, isset( $metadata['page_count'] ) || isset( $metadata['has_cover'] ), 'Absent keys are left out.' );

metadata_assert_same( $failed( 'invalid_file' ), $extract( 'opf', $opf( '<dc:title>x</dc:title>' ) . str_repeat( ' ', 3 * 1048576 ) ), 'A 3 MiB OPF is refused.' );
file_put_contents( $root . '/secret', 'TOPSECRET' );
$entity = '<!DOCTYPE package [<!ENTITY x SYSTEM "file://' . $root . '/secret">]>';
metadata_assert_same( $failed( 'invalid_file' ), $extract( 'opf', $opf( '<dc:title>&x;</dc:title>', $entity ) ), 'An external entity is refused.' );
metadata_assert_same( $failed( 'invalid_file' ), $extract( 'opf', mb_convert_encoding( str_replace( 'utf-8', 'UTF-16', $opf( '<dc:title>&x;</dc:title>', $entity ) ), 'UTF-16', 'UTF-8' ) ), 'So is one hidden in UTF-16.' );
metadata_assert_same( $failed( 'invalid_file' ), $extract( 'opf', '<package><broken' ), 'Malformed XML.' );
metadata_assert_same( $failed( 'invalid_file' ), $extract( 'opf', '' ), 'An empty OPF.' );

// Oversized and odd strings stay bounded and valid.
$authors = '';
for ( $index = 0; $index < 80; $index++ ) {
	$authors .= '<dc:creator>' . str_repeat( "\u{1F4DA}", 600 ) . $index . '</dc:creator>';
}
$identifiers = str_repeat( '<dc:identifier>' . str_repeat( "\u{1F4DA}", 600 ) . '</dc:identifier>', 40 );
$result      = $extract( 'opf', $opf( '<dc:title>' . str_repeat( "\u{017E}", 900 ) . '</dc:title><dc:description>' . str_repeat( "\u{1F4DA}", 5000 ) . '</dc:description><dc:publisher>a&#9;&#xA0;b&#133;c</dc:publisher>' . $authors . $identifiers ) );
$metadata    = $result['metadata'];
metadata_assert_same( 500, mb_strlen( $metadata['title'] ), 'Titles stop at 500 characters.' );
metadata_assert_same( 'a b c', $metadata['publisher'], 'Control and odd spaces become single spaces.' );
metadata_assert_same( true, strlen( (string) json_encode( $metadata, JSON_UNESCAPED_UNICODE ) ) <= 65536, 'The metadata fits its column.' );
$result = $extract( 'opf', $opf( $authors ) );
metadata_assert_same( 50, count( $result['metadata']['authors'] ), 'At most 50 authors.' );

// pdfinfo and pdftotext output as captured; these run without Poppler.
$runner = static function ( array $info, string $text = '', int $text_exit = 0 ): callable {
	return static function ( array $arguments ) use ( $info, $text, $text_exit ): ?array {
		return 'pdfinfo' === $arguments[0] ? $info : array(
			'exit_code' => $text_exit,
			'stdout'    => $text,
			'stderr'    => '',
		);
	};
};
$ok     = static function ( string $stdout ): array {
	return array(
		'exit_code' => 0,
		'stdout'    => $stdout,
		'stderr'    => '',
	);
};
$info   = "Title:           A Paper\nSubject:         About <b>it</b>\nAuthor:          Ann Author; Bo Writer\nCreator:         TeX\nCreationDate:    2020-01-02T03:04:05+01\nCustom Metadata: no\nPages:           12\nEncrypted:       no\n";
$result = $extract( 'pdf', '%PDF', $runner( $ok( $info ), "doi: 10.1234/Abc.5.\nISBN 978-3-16-148410-0\n" ) );
metadata_assert_same(
	array(
		'title'       => 'A Paper',
		'origins'     => array(
			'title'       => 'pdf_info',
			'authors'     => 'pdf_info',
			'description' => 'pdf_info',
			'page_count'  => 'pdf_info',
			'isbn'        => 'pdf_text',
			'doi'         => 'pdf_text',
		),
		'authors'     => array( array( 'name' => 'Ann Author' ), array( 'name' => 'Bo Writer' ) ),
		'description' => 'About it',
		'page_count'  => 12,
		'isbn'        => array( '9783161484100' ),
		'doi'         => '10.1234/abc.5',
	),
	$result['metadata'],
	'PDF information and identifiers.'
);
foreach ( array( 'untitled', 'Untitled-2', 'Bez tytułu1', 'Microsoft Word - draft', '(Microsoft Word - Miros\263aw.doc)', 'Miros\263aw', 'thesis final.docx', 'C:\\x\\book.PDF', 'layout.indd', '262114.p65', 'TF_Template_2011', 'EST403462 217..234', "\u{FFFD}\u{FFFD}\u{FFFD} 150 \u{FFFD}\u{FFFD}" ) as $junk ) {
	$result = $extract( 'pdf', '%PDF', $runner( $ok( "Title:          {$junk}\nPages:          1\n" ) ) );
	metadata_assert_same( false, isset( $result['metadata']['title'] ), "Junk title is dropped: {$junk}" );
}
$result = $extract( 'pdf', '%PDF', $runner( $ok( "Title:          Sharing <italic>bread</italic>: a < b\nAuthor:         u0034373; Plato; Microsoft Office User; admin; J. R. R. Tolkien\n" ) ) );
metadata_assert_same( array( 'Sharing bread: a < b', array( array( 'name' => 'Plato' ), array( 'name' => 'J. R. R. Tolkien' ) ) ), array( $result['metadata']['title'], $result['metadata']['authors'] ), 'Markup and account names are dropped, people stay.' );
foreach ( array( 'Vol. 2.5', '1984', 'Catch-22', 'Node.js', 'C++' ) as $title ) {
	$result = $extract( 'pdf', '%PDF', $runner( $ok( "Title:          {$title}\nPages:          1\n" ) ) );
	metadata_assert_same( $title, $result['metadata']['title'], 'A short or odd title stays.' );
}
$result = $extract( 'pdf', '%PDF', $runner( $ok( "Title:          Fake\nPages:          999\nAuthor:         Real\nPages:          3\n" ) ) );
metadata_assert_same( array( 'Fake', 3 ), array( $result['metadata']['title'], $result['metadata']['page_count'] ), 'A line break in a title cannot set the page count.' );
$result = $extract( 'pdf', '%PDF', $runner( $ok( "Title:          Bad \xFF\x01 bytes\n" ) ) );
metadata_assert_same( 'Bad ? bytes', $result['metadata']['title'], 'Non-UTF-8 bytes are replaced.' );
$result = $extract( 'pdf', '%PDF', $runner( $ok( $info ), '10.1234/x', 3 ) );
metadata_assert_same( array( 'analysed', false ), array( $result['state'], isset( $result['metadata']['doi'] ) ), 'A file that yields no text keeps its information.' );
$error = static function ( string $stderr ) use ( $extract, $runner ): array {
	return $extract(
		'pdf',
		'%PDF',
		$runner(
			array(
				'exit_code' => 1,
				'stdout'    => '',
				'stderr'    => $stderr,
			)
		)
	);
};
metadata_assert_same( $failed( 'encrypted' ), $error( "Command Line Error: Incorrect password\n" ), 'An encrypted PDF.' );
metadata_assert_same( $failed( 'invalid_file' ), $error( "Syntax Error: Couldn't read xref table\n" ), 'A broken PDF.' );
metadata_assert_same( $failed( 'read_failed' ), $error( "I/O Error: Couldn't open file '/x': No such file or directory.\n" ), 'An unreadable PDF.' );
metadata_assert_same(
	$failed( 'timed_out' ),
	$extract(
		'pdf',
		'%PDF',
		static function (): ?array {
			return null;
		}
	),
	'A tool that does not finish.'
);
metadata_assert_same(
	$failed( 'invalid_file' ),
	$extract(
		'pdf',
		'%PDF',
		static function (): ?array {
			throw new RuntimeException( '/private/path' );
		}
	),
	'No exception escapes.'
);

ini_set( 'display_errors', '1' );
ob_start();
$extract(
	'pdf',
	'%PDF',
	static function (): ?array {
		trigger_error( '/private/path', E_USER_WARNING );
		return null;
	}
);
metadata_assert_same( '', (string) ob_get_clean(), 'A warning is not printed.' );

// Formats without metadata, and unknown formats. The files only need to exist.
foreach ( array( 'djvu', 'mobi', 'azw3', 'cbz', 'cbr', 'fb2', 'image', 'text' ) as $format ) {
	metadata_assert_same(
		array(
			'state'       => 'analysed',
			'reason_code' => null,
			'metadata'    => array(),
		),
		$extract( $format, 'x' ),
		"No metadata for {$format}."
	);
}
metadata_assert_same(
	array(
		'state'       => 'unsupported',
		'reason_code' => 'unsupported_format',
		'metadata'    => null,
	),
	$extract( null, 'x' ),
	'An unknown format.'
);

// A real EPUB with a cover: nothing is stored.
$epub     = static function ( string $package ) use ( $root ): string {
	$path = $root . '/book.zip';
	$zip  = new ZipArchive();
	$zip->open( $path, ZipArchive::CREATE | ZipArchive::OVERWRITE );
	$zip->addFromString( 'mimetype', 'application/epub+zip' );
	$zip->setCompressionName( 'mimetype', ZipArchive::CM_STORE );
	$zip->addFromString( 'META-INF/container.xml', '<?xml version="1.0"?><container version="1.0" xmlns="urn:oasis:names:tc:opendocument:xmlns:container"><rootfiles><rootfile full-path="c.opf" media-type="application/oebps-package+xml"/></rootfiles></container>' );
	$zip->addFromString( 'c.opf', $package );
	$zip->addFromString( 'cover.png', (string) base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVR4nGP4z8AAAAMBAQDJ/pLvAAAAAElFTkSuQmCC' ) );
	$zip->close();
	return (string) file_get_contents( $path );
};
$previews = static function (): array {
	return (array) glob( sys_get_temp_dir() . '/free-library-epub-*' );
};
$before   = $previews();
$package  = str_replace( '</package>', '<manifest><item id="c" href="cover.png" media-type="image/png" properties="cover-image"/></manifest></package>', $full );
$result   = $extract( 'epub', $epub( $package ) );
metadata_assert_same( array( 'analysed', 'A Title', true, 'epub' ), array( $result['state'], $result['metadata']['title'], $result['metadata']['has_cover'], $result['metadata']['origins']['has_cover'] ), 'An EPUB, with its cover noticed.' );
metadata_assert_same( array( '9780306406157' ), $result['metadata']['isbn'], 'EPUB ISBN.' );
metadata_assert_same( 0, Free_Library_Local_Storage::$constructed, 'The plugin storage is never asked for.' );
metadata_assert_same( $before, $previews(), 'No temporary cover is written.' );
$result = $extract( 'epub', $epub( $full ) );
metadata_assert_same( false, $result['metadata']['has_cover'], 'An EPUB without a cover.' );
metadata_assert_same( $failed( 'invalid_file' ), $extract( 'epub', substr( $epub( $package ), 0, 100 ) ), 'A truncated EPUB.' );
metadata_assert_same( $failed( 'invalid_file' ), $extract( 'epub', 'PK' ), 'Not a ZIP.' );
$plain = new ZipArchive();
$plain->open( $root . '/book.zip', ZipArchive::CREATE | ZipArchive::OVERWRITE );
$plain->addFromString( 'page.jpg', 'x' );
$plain->close();
metadata_assert_same( $failed( 'invalid_file' ), $extract( 'epub', (string) file_get_contents( $root . '/book.zip' ) ), 'A ZIP that is no EPUB.' );
$many = new ZipArchive();
$many->open( $root . '/book.zip', ZipArchive::CREATE | ZipArchive::OVERWRITE );
$many->addFromString( 'META-INF/container.xml', '<?xml version="1.0"?><container version="1.0" xmlns="urn:oasis:names:tc:opendocument:xmlns:container"><rootfiles><rootfile full-path="c.opf" media-type="application/oebps-package+xml"/></rootfiles></container>' );
$many->addFromString( 'c.opf', $full );
for ( $index = 0; $index <= 10000; $index++ ) {
	$many->addFromString( "f{$index}", '' );
}
$many->close();
metadata_assert_same( $failed( 'invalid_file' ), $extract( 'epub', (string) file_get_contents( $root . '/book.zip' ) ), 'An EPUB with too many members.' );

// Real Poppler, on a small PDF built here.
$pdf         = static function ( string $info, string $text ): string {
	$stream  = "BT /F1 12 Tf 50 700 Td ({$text}) Tj ET";
	$objects = array(
		'<< /Type /Catalog /Pages 2 0 R >>',
		'<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
		'<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
		'<< /Length ' . strlen( $stream ) . " >>\nstream\n{$stream}\nendstream",
		'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
		$info,
	);
	$out     = "%PDF-1.4\n";
	$offsets = array();
	foreach ( $objects as $index => $object ) {
		$offsets[] = strlen( $out );
		$out      .= ( $index + 1 ) . " 0 obj\n{$object}\nendobj\n";
	}
	$xref = strlen( $out );
	$out .= "xref\n0 7\n0000000000 65535 f \n";
	foreach ( $offsets as $offset ) {
		$out .= sprintf( "%010d 00000 n \n", $offset );
	}
	return $out . "trailer\n<< /Size 7 /Root 1 0 R /Info 6 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
};
$has_poppler = is_executable( '/usr/bin/pdfinfo' ) && is_executable( '/usr/bin/pdftotext' );
if ( $has_poppler ) {
	$file     = $pdf( '<< /Title (Real Title) /Author (Real Author) /CreationDate (D:20200102030405Z) >>', 'doi:10.5555/real.1 ISBN 0-306-40615-2' );
	$result   = $extract( 'pdf', $file );
	$metadata = $result['metadata'];
	metadata_assert_same( 'analysed', $result['state'], 'A real PDF is analysed.' );
	metadata_assert_same( array( 'Real Title', 1, '10.5555/real.1', array( '9780306406157' ) ), array( $metadata['title'], $metadata['page_count'], $metadata['doi'], $metadata['isbn'] ), 'Poppler reads it.' );
	metadata_assert_same( false, isset( $metadata['published'] ), 'The day a PDF was made is not when the work was published.' );
	metadata_assert_same( $failed( 'invalid_file' ), $extract( 'pdf', substr( $file, 0, 60 ) ), 'A truncated PDF.' );
} else {
	echo "Skipped the Poppler checks: pdfinfo and pdftotext are not installed.\n";
}

// Without Poppler, a PDF keeps no metadata. Last: a constant cannot be removed.
define( 'FREE_LIBRARY_PDFTOPPM_BINARY', false );
metadata_assert_same(
	array(
		'state'       => 'analysed',
		'reason_code' => 'pdf_tools_unavailable',
		'metadata'    => array(),
	),
	$extract( 'pdf', '%PDF' ),
	'Disabled tools.'
);

metadata_assert_same( array(), $warnings, 'No PHP warning escapes.' );
echo "Source file metadata contract passed.\n";

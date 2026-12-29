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
// Other tests may write to the common temporary folder at the same time. PHP reads TMPDIR once, at the first use.
$root = realpath( getenv( 'TMPDIR' ) ? getenv( 'TMPDIR' ) : '/tmp' ) . '/fl-metadata-' . bin2hex( random_bytes( 6 ) );
mkdir( $root, 0700 );
putenv( "TMPDIR={$root}" );
metadata_assert_same( $root, sys_get_temp_dir(), 'The test has a temporary folder of its own.' );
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
metadata_assert_same( array( array( 'name' => 'Ann Author' ) ), $metadata['authors'], 'Authors are the authors alone.' );
metadata_assert_same( array( array( 'name' => 'Translator', 'role' => 'translator' ) ), $metadata['contributors'], 'A translator is a contributor.' );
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

// An edited volume as Calibre writes it: no author, and the subjects are the person's tags.
$edited = $extract(
	'opf',
	$opf(
		'<dc:title>Gathered Essays</dc:title><dc:creator opf:file-as="Editor, Eda" opf:role="edt">Eda Editor</dc:creator>'
		. '<dc:creator opf:role="ill">Ilo Draws</dc:creator><dc:contributor opf:role="bkp">calibre</dc:contributor>'
		. '<dc:subject>History</dc:subject><dc:subject> history </dc:subject><dc:subject>Peace, war</dc:subject>'
		. '<dc:subject>  </dc:subject><dc:subject>' . str_repeat( 'x', 130 ) . '</dc:subject>'
	)
)['metadata'];
metadata_assert_same( false, isset( $edited['authors'] ), 'An edited volume has no author.' );
metadata_assert_same( array( array( 'name' => 'Eda Editor', 'role' => 'editor' ), array( 'name' => 'Ilo Draws', 'role' => 'contributor' ) ), $edited['contributors'], 'Editors, and whoever else made it.' );
metadata_assert_same( array( 'History', 'Peace war', str_repeat( 'x', 100 ) ), $edited['tags'], 'Tags: once whatever the case, without commas, bounded.' );
metadata_assert_same( 'opf', $edited['origins']['tags'], 'Tags name their origin.' );
$many = '';
for ( $index = 0; $index < 60; $index++ ) {
	$many .= "<dc:subject>Tag {$index}</dc:subject>";
}
metadata_assert_same( 50, count( $extract( 'opf', $opf( $many ) )['metadata']['tags'] ), 'At most 50 tags.' );

// Oversized and odd strings stay bounded and valid.
$authors = '';
for ( $index = 0; $index < 80; $index++ ) {
	$authors .= '<dc:creator>A' . str_repeat( "\u{1F4DA}", 600 ) . $index . '</dc:creator>';
}
$identifiers = str_repeat( '<dc:identifier>' . str_repeat( "\u{1F4DA}", 600 ) . '</dc:identifier>', 40 );
$result      = $extract( 'opf', $opf( '<dc:title>' . str_repeat( "\u{017E}", 900 ) . '</dc:title><dc:description>' . str_repeat( "\u{1F4DA}", 5000 ) . '</dc:description><dc:publisher>a&#9;&#xA0;b&#133;c</dc:publisher>' . $authors . $identifiers ) );
$metadata    = $result['metadata'];
metadata_assert_same( 500, mb_strlen( $metadata['title'] ), 'Titles stop at 500 characters.' );
metadata_assert_same( 'a b c', $metadata['publisher'], 'Control and odd spaces become single spaces.' );
metadata_assert_same( true, strlen( (string) json_encode( $metadata, JSON_UNESCAPED_UNICODE ) ) <= 65536, 'The metadata fits its column.' );
$result = $extract( 'opf', $opf( $authors ) );
metadata_assert_same( 50, count( $result['metadata']['authors'] ), 'At most 50 authors.' );

// The first pages of an EPUB: the first documents, and copyright pages further on.
$book  = sys_get_temp_dir() . '/first-pages-' . getmypid() . '.epub';
$zip   = new ZipArchive();
$zip->open( $book, ZipArchive::CREATE | ZipArchive::OVERWRITE );
$zip->addFromString( 'mimetype', 'application/epub+zip' );
$zip->setCompressionName( 'mimetype', ZipArchive::CM_STORE );
$zip->addFromString( 'META-INF/container.xml', '<?xml version="1.0"?><container version="1.0" xmlns="urn:oasis:names:tc:opendocument:xmlns:container"><rootfiles><rootfile full-path="c.opf" media-type="application/oebps-package+xml"/></rootfiles></container>' );
$manifest = '';
$spine    = '';
for ( $i = 1; $i <= 12; $i++ ) {
	$body = array(
		1  => '<style>p { color: red }</style><h1>The Glass Orchard</h1><p>by Ivo &amp; Ren</p>',
		2  => '<script src="a.js"/><p>For Mira.</p><style type="text/css" /><p>Second page.</p><script data-note="/>">color</script>',
		11 => '<p>An ordinary late chapter.</p>',
		12 => '<p>Copyright © 2009 Invented Press</p>',
	)[ $i ] ?? "<p>Chapter {$i}.</p>";
	$zip->addFromString( "d{$i}.xhtml", '<?xml version="1.0"?><!DOCTYPE html [<!ENTITY x SYSTEM "file:///etc/hostname">]><html xmlns="http://www.w3.org/1999/xhtml"><head><title>no</title></head><body>' . $body . '&x;</body></html>' );
	$manifest .= "<item id=\"d{$i}\" href=\"d{$i}.xhtml\" media-type=\"application/xhtml+xml\"/>";
	$spine    .= "<itemref idref=\"d{$i}\"/>";
}
$zip->addFromString( 'c.opf', '<?xml version="1.0"?><package xmlns="http://www.idpf.org/2007/opf" version="3.0"><metadata xmlns:dc="http://purl.org/dc/elements/1.1/"><dc:title>T</dc:title></metadata><manifest>' . $manifest . '</manifest><spine>' . $spine . '</spine></package>' );
$zip->close();
$text = Free_Library_EPUB_Extractor::read_text( $book );
unlink( $book );
metadata_assert_same( true, str_contains( $text, 'The Glass Orchard' ) && str_contains( $text, 'Ivo & Ren' ) && str_contains( $text, 'Chapter 9.' ) && str_contains( $text, 'Invented Press' ), 'The first nine documents and the copyright page: ' . $text );
metadata_assert_same( false, str_contains( $text, 'late chapter' ) || str_contains( $text, 'color' ) || str_contains( $text, '<' ), 'Nothing else, and no markup or styles.' );
metadata_assert_same( true, str_contains( $text, 'For Mira.' ) && str_contains( $text, 'Second page.' ), 'An empty script or style ends where it stands.' );
metadata_assert_same( '', Free_Library_EPUB_Extractor::read_text( __FILE__ ), 'What is no EPUB gives no text.' );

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
		'pages'       => "doi: 10.1234/Abc.5.\nISBN 978-3-16-148410-0",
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
$result = $extract( 'pdf', '%PDF', $runner( $ok( "CreationDate:    Thu Jan  2 03:04:05 2020 CET\nModDate:         Fri Aug 14 03:04:05 2020 CEST\nPages:           1\n" ) ) );
metadata_assert_same( array( array( '2020-01-02', '2020-08-14' ), false ), array( $result['metadata']['file_dates'], isset( $result['metadata']['published'] ) ), 'The dates of the file are kept as such, and not as the date of the book.' );
$result = $extract( 'pdf', '%PDF', $runner( $ok( "Title:           Fake\nCreationDate:    Thu Jan  2 03:04:05 1890 CET\nCreationDate:    Fri Aug 14 03:04:05 2020 CEST\nPages:           1\n" ) ) );
metadata_assert_same( array( '2020-08-14' ), $result['metadata']['file_dates'], 'A line break in a title cannot set the date either.' );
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

// Language: by script where that settles it, else by common words with a clear lead.
$language = static function ( string $text ): string {
	return Free_Library_Source_Page_Text::language( $text );
};
$prose    = array(
	'en' => 'It is a truth that the sea is wide and the land is not, and this was known to all of them.',
	'de' => 'Es ist eine Wahrheit, dass die See weit ist und das Land nicht, und auch er wird es für sich wissen.',
	'fr' => 'Il est certain que la mer est large et que la terre ne le est pas, mais nous avons des raisons pour le dire.',
	'es' => 'Es verdad que el mar es ancho y la tierra no lo es, como se sabe en los pueblos del norte por sus hijos.',
	'it' => 'La verità è che il mare è largo e la terra non lo è, come si dice nella città di questo paese.',
	'pt' => 'A verdade é que o mar é largo e a terra não, como se diz na cidade dos pais e das mães com os seus filhos.',
	'nl' => 'Het is een waarheid dat de zee wijd is en het land niet, en ook hij wordt er niet om gevraagd.',
	'pl' => 'Jest to prawda, że morze jest szerokie, a ziemia nie, i tak o tym się mówi od czasu do czasu przez wszystkich.',
	'cs' => 'Je to pravda, že moře je široké, ale země není, jak se o tom říká v knize, která byla pro jeho syna.',
	'sk' => 'Je to pravda, že more je široké, ale zem nie, ako sa o tom hovorí v knihe, ktorá bola pre jeho syna.',
	'hu' => 'Az igazság az, hogy a tenger széles, de a föld nem, és ezt már mindenki tudta, mert még nem volt más.',
	'ro' => 'Este adevărat că marea este largă și pământul nu, dar acest lucru se știe de la început pentru că au fost acolo.',
	'sv' => 'Det är sant att havet är vitt och att landet inte är det, och han sade så till dem som var med från början.',
	'da' => 'Det er sandt at havet er vidt og at landet ikke er det, og han sagde noget af det til dem som var med ud over hvad mig selv angår.',
	'nb' => 'Det er sant at havet er vidt og at landet ikke er det, og han sa noe av det til seg selv etter at han ble med ut opp til meg.',
	'fi' => 'On totta että meri on laaja ja maa ei ole, mutta se oli niin kun hän sen sanoi, ja nyt se on vain tämä.',
	'tr' => 'Bu bir gerçek ve deniz çok geniş, kara ise değil, ama her ne kadar böyle olsa da o daha sonra bir gün için gelir.',
	'la' => 'Est enim verum quod mare est latum et terra non est, sed hoc etiam in libris sunt ac de ea quae cum eo.',
	'hr' => 'Istina je da je more široko, a zemlja nije, i to se uvijek govori u svijetu gdje je čovjek bio prije.',
	'ru' => 'Это правда, что море широко, а земля нет, и об этом все уже знали, как только он был с ними по дороге.',
	'uk' => 'Це правда, що море широке, а земля ні, і про це всі вже знали, як тільки він був з ними по дорозі та в місті.',
	'bg' => 'Вярно е, че морето е широко, а земята не е, и за това се говори в града, когато бил при тях към края на тази година.',
	'sr' => 'Истина је да је море широко, а земља није, и то се у свету говори од када је човек био са њима.',
	'be' => 'Гэта праўда, што мора шырокае, а зямля не, і пра гэта ўсё ўжо ведалі, як толькі ён быў з імі ў дарозе.',
);
foreach ( $prose as $code => $sentence ) {
	metadata_assert_same( $code, $language( str_repeat( $sentence . "\n", 12 ) ), "Common words say {$code}." );
}
foreach ( array(
	'el' => 'Η θάλασσα είναι πλατιά και η γη δεν είναι. ',
	'he' => 'הים רחב והארץ אינה כזאת. ',
	'ar' => 'البحر واسع والارض ليست كذلك. ',
	'ka' => 'ზღვა ფართოა და მიწა არა. ',
	'hy' => 'Ծովը լայն է, իսկ հողը ոչ. ',
	'ko' => '바다는 넓고 땅은 그렇지 않다. ',
	'ja' => '海は広いが陸はそうではないと聞いた。',
	'zh' => '海洋很广阔而陆地并非如此。',
) as $code => $sentence ) {
	metadata_assert_same( $code, $language( str_repeat( $sentence, 30 ) ), "The script says {$code}." );
}
foreach ( array(
	'too little text'                  => $prose['en'],
	'two languages alike'              => str_repeat( $prose['en'] . ' ' . $prose['de'] . "\n", 8 ),
	'a list of names'                  => str_repeat( "Ann Author, Bo Writer, Cy Scribe, Di Poet\n", 40 ),
	'ancient Greek'                    => str_repeat( 'Ἐν ἀρχῇ ἦν ὁ λόγος, καὶ ὁ λόγος ἦν πρὸς τὸν θεόν. ', 20 ),
	'Persian'                          => str_repeat( 'دریا پهناور است و زمین چنین نیست که گفته‌اند. ', 20 ),
	'Danish and Norwegian alike'       => str_repeat( "Det er sandt at havet er vidt og at landet ikke er det, som han sagde til dem som var med fra begyndelsen.\n", 12 ),
	'Serbian in Latin letters'         => str_repeat( "Istina je da je more široko, a zemlja nije, i to se uvek govori u svetu gde je čovek bio pre.\n", 12 ),
) as $case => $text ) {
	metadata_assert_same( '', $language( $text ), "No language for {$case}." );
}

// Year: the latest of the copyright and publication lines.
foreach (
	array(
		"Copyright © 1987 by Ann Author\nFirst published 1975"       => '1987',
		"© 2001, 2004 Press"                                         => '2004',
		"(c) 1999 Press"                                             => '1999',
		"Copyright 1968\nReprinted 1990\nSecond reprint 1994"        => '1968',
		"First published 1950. Reprinted 1960."                      => '1950',
		"This edition published 2003 in London"                      => '2003',
		"Erschienen 1928 in Leipzig"                                 => '1928',
		"Publié en 1931"                                             => '1931',
		"Опубликовано в 1913 году"                                   => '1913',
		"© 1980\nPaperback edition 1985"                             => '1985',
		"© 1980\nSecond printing 1985"                               => '1980',
		"© 2001 Press\nhttp://example.org © 2015"                    => '2001',
		"© 1780\n© 2099"                                             => '1780',
		"© 1449"                                                     => '',
		"Paperback edition 1985"                                     => '',
		"(c) In 1848 the law was changed."                           => '',
		"He was born in 1920 and published nothing before 1950."     => '',
		"© Press, ISBN 978-3-16-148410-0"                            => '',
		"© Press, ISBN 978-1-2345-1980-3"                            => '',
		"© Press, 978-1-2345-1980-3"                                 => '',
		"© 1970 Press, ISBN 978-1-2345-1980-3"                       => '1970',
		"ISBN-13: 978-1-2345-1980-3 (pbk) © 1970 Press"              => '1970',
		"© 1970 Press. e-ISSN 1234-1980"                             => '1970',
	) as $text => $year
) {
	metadata_assert_same( (string) $year, Free_Library_Source_Page_Text::year( $text, 2027 ), "The year of: {$text}" );
}

// The pages are asked about what the document says of itself.
$filler = str_repeat( "The quiet harbour and the long road of the old town are described here in full.\n", 12 );
$front  = "THE WINTER'S TALE\nWil-\nliam Con\xC2\xADgreve\nA ﬁne edition. Józef Łukasiewicz\n© 2004 Press\n" . $filler;
$pdf_of = static function ( string $title, string $author, string $text ) use ( $extract, $runner, $ok ): array {
	return $extract( 'pdf', '%PDF', $runner( $ok( "Title:          {$title}\nAuthor:         {$author}\n" ), $text ) )['metadata'];
};
$kept   = $pdf_of( 'The Winter’s Tale', 'William Congreve; Józef Łukasiewicz', $front );
metadata_assert_same( array( 'The Winter’s Tale', 2 ), array( $kept['title'], count( $kept['authors'] ) ), 'What the pages show stays, across case, marks and broken words.' );
metadata_assert_same( array( 'en', '2004', 'pdf_text', 'pdf_text' ), array( $kept['language'], $kept['published'], $kept['origins']['language'], $kept['origins']['published'] ), 'Language and year come from the pages.' );
metadata_assert_same( 'A fine edition', $pdf_of( 'A fine edition', 'x', $front )['title'], 'A ligature is read as its letters.' );
metadata_assert_same( 'Ann Author', $pdf_of( 'T', 'Ann Author', 'J O H N  A U T H O R ' . $filler )['authors'][0]['name'], 'Letters set apart still name a person.' );
metadata_assert_same( 'Mīkhāʼīl', $pdf_of( 'T', 'Mīkhāʼīl', 'Mikhail ' . $filler )['authors'][0]['name'], 'So does another romanisation.' );
$dropped = $pdf_of( 'Quarterly Budget Template', 'Some Typist', $front );
metadata_assert_same( array( false, false ), array( isset( $dropped['title'] ), isset( $dropped['authors'] ) ), 'What the pages lack is dropped.' );
$short = $pdf_of( 'Quarterly Budget Template', 'Some Typist', 'A cover.' );
metadata_assert_same( array( 'Quarterly Budget Template', 'Some Typist' ), array( $short['title'], $short['authors'][0]['name'] ), 'With little text nothing is concluded.' );

metadata_assert_same( 'ru', Free_Library_Source_Page_Text::language( 'a' . str_repeat( 'и в не на что с как это но его по из за от все так же ', 3000 ) ), 'A cut inside a character does not lose the text.' );

// Names are written as people write them, in every source.
foreach (
	array(
		'Author, Ann, 1863-1948'                 => 'Ann Author',
		'Author, Ann, 1965- author, translator'  => 'Ann Author',
		'Author, Ann (1863-1948)'                => 'Ann Author',
		'Ann Author (1863-1948)'                 => 'Ann Author',
		'1984'                                   => '1984',
		'Author, A. B.'                          => 'A. B. Author',
		'Le Guin, Ursula K.'                     => 'Ursula K. Le Guin',
		'Gogh, Vincent van'                      => 'Vincent van Gogh',
		'Ломоносов, Михаил Васильевич'                => 'Михаил Васильевич Ломоносов',
		'Author, Jr.'                            => 'Author, Jr.',
		'Author, Ann, Jr.'                       => 'Ann Author Jr.',
		'Author, III, Ann B.'                    => 'Ann B. Author III',
		'Author, Writer, Editor'                 => 'Author, Writer, Editor',
		'Ann Author, Bo Writer'                  => 'Ann Author, Bo Writer',
		'Society of Friends, London'             => 'Society of Friends, London',
		'Author, Ann, and Writer, Bo'            => 'Author, Ann, and Writer, Bo',
		'Ann Author'                             => 'Ann Author',
	) as $given => $natural
) {
	metadata_assert_same( $natural, $extract( 'opf', $opf( "<dc:title>T</dc:title><dc:creator>{$given}</dc:creator>" ) )['metadata']['authors'][0]['name'], "The name {$given}" );
}
metadata_assert_same( 'Ann Author', $extract( 'pdf', '%PDF', $runner( $ok( "Author:         Author, Ann\n" ) ) )['metadata']['authors'][0]['name'], 'In a PDF too.' );
foreach ( array( '*', '***', '-', 'Administrator', 'USER', '[Unknown]', 'unknown author', "J\u{FFFD}rgen Author" ) as $given ) {
	metadata_assert_same( null, $extract( 'opf', $opf( "<dc:title>T</dc:title><dc:creator>{$given}</dc:creator>" ) )['metadata']['authors'] ?? null, "Nobody is called {$given}" );
	metadata_assert_same( null, $extract( 'pdf', '%PDF', $runner( $ok( "Author:         {$given}\n" ) ) )['metadata']['authors'] ?? null, "Nor in a PDF: {$given}" );
}
foreach ( array( 'Plato', 'Q', 'bell hooks', 'Malcolm X', '老子', 'User Friendly Inc.' ) as $given ) {
	metadata_assert_same( $given, $extract( 'opf', $opf( "<dc:title>T</dc:title><dc:creator>{$given}</dc:creator>" ) )['metadata']['authors'][0]['name'] ?? null, "Somebody may be called {$given}" );
}

// What is added to a title, and what a program left, in every source.
foreach (
	array(
		'Hamlet [Annotated]'                  => 'Hamlet',
		'Hamlet (trans. Ann Author)'          => 'Hamlet',
		'Hamlet (ed. Ann Author) [retail]'    => 'Hamlet',
		'Hamlet (translated by Ann Author)'   => 'Hamlet',
		'Hamlet (Second Quarto)'              => 'Hamlet (Second Quarto)',
		'Hamlet [the second quarto]'          => 'Hamlet [the second quarto]',
		'[sic]'                               => '[sic]',
		'B00ABCD123'                          => null,
		'B00ABCD123 EBOK'                     => null,
		'Bombardier'                          => 'Bombardier',
		'untitled'                            => null,
		'Microsoft Word - draft'              => null,
		'hamlet_final'                        => null,
		'hamlet.docx'                         => null,
	) as $given => $title
) {
	metadata_assert_same( $title, $extract( 'opf', $opf( "<dc:title>{$given}</dc:title>" ) )['metadata']['title'] ?? null, "The OPF title {$given}" );
}

// Formats without metadata, and unknown formats. The files only need to exist.
foreach ( array( 'djvu', 'cbz', 'cbr', 'fb2', 'image', 'text' ) as $format ) {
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

// MOBI and AZW3.
require __DIR__ . '/fixtures/kindle-book.php';
$png  = (string) base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVR4nGP4z8AAAAMBAQDJ/pLvAAAAAElFTkSuQmCC' );
$told = array(
	100 => array( 'Author, Ann', 'Bo Writer', 'Unknown' ),
	101 => 'Press',
	103 => '<p>About &amp; it</p>',
	104 => '0-306-40615-2',
	106 => '2001-02-03T00:00:00+00:00',
	113 => 'B00ABCD123',
	201 => pack( 'N', 1 ),
	503 => 'A Title',
	524 => 'eng',
);
$book = kindle_book( $told, array( 'an image', $png ) );
foreach ( array( 'mobi', 'azw3' ) as $format ) {
	$result = $extract( $format, $book );
	metadata_assert_same(
		array(
			'title'       => 'A Title',
			'authors'     => array( array( 'name' => 'Ann Author' ), array( 'name' => 'Bo Writer' ) ),
			'language'    => 'en',
			'publisher'   => 'Press',
			'published'   => '2001-02-03',
			'description' => 'About & it',
			'isbn'        => array( '9780306406157' ),
			'identifiers' => array(
				array(
					'scheme' => 'isbn',
					'value'  => '0-306-40615-2',
				),
				array(
					'scheme' => 'mobi-asin',
					'value'  => 'B00ABCD123',
				),
			),
			'has_cover'   => true,
		),
		array_diff_key( $result['metadata'], array( 'origins' => 1 ) ),
		"What a {$format} says of itself."
	);
	metadata_assert_same( array( 'epub' ), array_values( array_unique( $result['metadata']['origins'] ) ), 'As of any e-book.' );
}
file_put_contents( "{$root}/book.mobi", $book );
metadata_assert_same( $png, Free_Library_Kindle_File::cover( "{$root}/book.mobi" ), 'Its cover.' );

$only = static fn( string $bytes ): array => $extract( 'mobi', $bytes )['metadata'];
metadata_assert_same(
	array(
		'title'     => 'Header name',
		'origins'   => array(
			'title'     => 'epub',
			'has_cover' => 'epub',
		),
		'has_cover' => false,
	),
	$only( kindle_book( $told, array(), array( 'exth' => false ) ) ),
	'Without fields there is the name in the header, and it is said that there is no cover.'
);
foreach ( array( 0x0415 => 'pl', 0x0809 => 'en', 0 => null, 0x7F => null ) as $locale => $language_of_book ) {
	metadata_assert_same( $language_of_book, $only( kindle_book( array( 503 => 'T' ), array(), array( 'locale' => $locale ) ) )['language'] ?? null, "The older number of a language: {$locale}." );
}
metadata_assert_same( 'en', $only( kindle_book( $told, array(), array( 'locale' => 0x0415 ) ) )['language'], 'A language that is named goes first.' );
metadata_assert_same( 'Zażółć', $only( kindle_book( array( 503 => 'Zażółć' ) ) )['title'], 'A title in UTF-8.' );
metadata_assert_same( 'Müller’s', $only( kindle_book( array( 503 => "M\xFCller\x92s" ), array(), array( 'encoding' => 1252 ) ) )['title'], 'A title in the older encoding.' );
metadata_assert_same( false, isset( $only( kindle_book( array( 113 => '123e4567-e89b-12d3-a456-426614174000' ) ) )['identifiers'] ), 'A number that a program made up is no identifier.' );
foreach ( array( 1, 2 ) as $encryption ) {
	metadata_assert_same( array( 'failed', 'encrypted', null ), array_values( $extract( 'azw3', kindle_book( $told, array(), array( 'encryption' => $encryption ) ) ) ), 'A copy-protected book is said to be one.' );
}

// Nothing in the file is believed before it is checked.
foreach (
	array(
		'none is named'                    => array( pack( 'N', 0xFFFFFFFF ), array( 'an image', $png ) ),
		'a record that is not there'       => array( pack( 'N', 7 ), array( 'an image', $png ) ),
		'a number of the wrong length'     => array( "\1", array( 'an image', $png ) ),
		'a cover larger than any is'       => array( pack( 'N', 1 ), array( 'an image', str_repeat( 'x', Free_Library_Kindle_File::MAX_COVER_BYTES + 1 ) ) ),
	) as $what => list( $number, $records )
) {
	metadata_assert_same( false, $only( kindle_book( array( 201 => $number ), $records ) )['has_cover'], "No cover: {$what}." );
}
metadata_assert_same( array( 'failed', 'invalid_file', null ), array_values( $extract( 'mobi', 'x' ) ), 'No such file.' );
metadata_assert_same( array( 'failed', 'invalid_file', null ), array_values( $extract( 'mobi', str_repeat( "\xFF", 500 ) ) ), 'Lengths beyond the file.' );
for ( $length = 0, $all = strlen( $book ); $length < $all; $length += 7 ) {
	$result = $extract( 'mobi', substr( $book, 0, $length ) );
	metadata_assert_same( true, in_array( $result['state'], array( 'analysed', 'failed' ), true ), "A file cut at {$length}." );
}
mt_srand( 7 );
for ( $round = 0; $round < 400; $round++ ) {
	$damaged = $book;
	for ( $byte = 0; $byte < 6; $byte++ ) {
		$damaged[ mt_rand( 60, 700 ) ] = chr( mt_rand( 0, 255 ) );
	}
	$result = $extract( 'mobi', $damaged );
	metadata_assert_same( true, in_array( $result['state'], array( 'analysed', 'failed' ), true ), 'A damaged file.' );
}
unlink( "{$root}/book.mobi" );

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
metadata_assert_same( false, isset( $extract( 'epub', $epub( str_replace( '</dc:title>', '</dc:title><dc:subject>Fiction / Shop</dc:subject>', $full ) ) )['metadata']['tags'] ), 'The subjects inside an EPUB are not tags.' );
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

// Punctuation that an e-book lost is put back where the text around it tells which it was.
foreach (
	array(
		array( "It\u{FFFD}s Chekhov\u{FFFD}s, and they\u{FFFD}re", 'en', 'It’s Chekhov’s, and they’re' ),
		array( "love \u{FFFD} all of it", 'en-GB', 'love – all of it' ),
		array( "called \u{FFFD}The Kiss\u{FFFD}, then \u{FFFD}Gooseberries.\u{FFFD}", 'en', 'called “The Kiss”, then “Gooseberries.”' ),
		array( "The end and then\u{FFFD}", '', 'The end and then…' ),
		// What might have been a letter stays.
		array( "caf\u{FFFD} of Bront\u{FFFD}, the na\u{FFFD}ve and", 'en', "caf\u{FFFD} of Bront\u{FFFD}, the na\u{FFFD}ve and" ),
		array( "Er wei\u{FFFD}t es", 'de', "Er wei\u{FFFD}t es" ),
		array( "Er wei\u{FFFD}t es", '', "Er wei\u{FFFD}t es" ),
		array( 'Nothing’s lost', 'en', 'Nothing’s lost' ),
	) as list( $lost, $language, $mended )
) {
	metadata_assert_same( $mended, Free_Library_Source_File_Metadata::mended( $lost, $language ), "Lost punctuation: {$mended}" );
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

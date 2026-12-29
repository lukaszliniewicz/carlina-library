<?php
/**
 * Covers made while a file is read (ADR-0186): the real analysis job, store,
 * cover service and protected storage over a server folder.
 *
 * PDF pages are drawn by Poppler where it is installed, otherwise by a
 * stand-in.
 *
 * @package FreeLibrary
 */

declare(strict_types=1);

require __DIR__ . '/fixtures/source-reconciliation-world.php';
require __DIR__ . '/fixtures/source-cover-storage.php';
require __DIR__ . '/fixtures/kindle-book.php';
$includes = dirname( __DIR__ ) . '/free-library/includes/';
require_once $includes . 'free-library-language-normalization.php';
require_once $includes . 'core/class-free-library-source-analysis-job-handler.php';
require_once $includes . 'services/class-free-library-source-cover-service.php';

function model_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}
function covers_same( mixed $expected, mixed $actual, string $message ): void {
	model_assert( $expected === $actual, $message . ' (expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ')' );
}

$temp = sys_get_temp_dir() . '/fl-covers-' . bin2hex( random_bytes( 6 ) );
mkdir( "{$temp}/tree/books", 0700, true );
putenv( "FREE_LIBRARY_PRIVATE_MEDIA_DIR={$temp}/private" );
register_shutdown_function( static fn() => model_clean( $temp ) );

/** A one-page PDF with a rectangle of the given width on it. */
$pdf = static function ( int $width, string $crop = '' ): string {
	$draw    = "0 0 1 rg 20 20 {$width} 100 re f";
	$objects = array(
		'<< /Type /Catalog /Pages 2 0 R >>',
		'<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
		'<< /Type /Page /Parent 2 0 R /MediaBox [0 0 200 300]' . $crop . ' /Contents 4 0 R >>',
		'<< /Length ' . strlen( $draw ) . " >>\nstream\n{$draw}\nendstream",
	);
	$out     = "%PDF-1.4\n";
	$offsets = '';
	foreach ( $objects as $index => $body ) {
		$offsets .= sprintf( "%010d 00000 n \n", strlen( $out ) );
		$out     .= ( $index + 1 ) . " 0 obj\n{$body}\nendobj\n";
	}
	return $out . "xref\n0 5\n0000000000 65535 f \n{$offsets}trailer\n<< /Size 5 /Root 1 0 R >>\nstartxref\n" . strlen( $out ) . "\n%%EOF\n";
};
$picture = static function ( int $width ): string {
	ob_start();
	imagejpeg( imagecreatetruecolor( $width, 30 ) );
	return (string) ob_get_clean();
};

/** Draws a page, counts how often, and fails on request. */
$drawn = 0;
$fault = '';
$draw  = static function ( string $path ) use ( &$drawn, &$fault, $picture ): ?string {
	++$drawn;
	if ( 'timeout' === $fault ) {
		return null;
	}
	if ( 'throw' === $fault ) {
		throw new RuntimeException( "no tool for {$path}" );
	}
	if ( 'junk' === $fault ) {
		return 'not an image';
	}
	$poppler = Free_Library_Poppler_PDF_Renderer::prepare( $path, 1 );
	return null !== $poppler ? $poppler->render_page( 1 ) : $picture( 20 );
};

$files = array(
	'books/a.pdf'       => $pdf( 100 ),
	'books/damaged.pdf' => '%PDF-1.4 and nothing else',
);
foreach ( $files as $locator => $content ) {
	file_put_contents( "{$temp}/tree/{$locator}", $content );
}
$world    = new Model_World( "{$temp}/tree" );
$touched  = 0;
$opener   = source_local_opener(
	static function () use ( $temp, &$touched ): Free_Library_Source_Roots_Reader {
		++$touched;
		return new Free_Library_Source_Roots_Reader( array( 'books' => "{$temp}/tree" ), array( 'abspath' => ABSPATH ) );
	}
);
$registry = new Model_Registry();
$covers   = new Free_Library_Source_Cover_Store( 'wp_', $draw );
$service  = new Free_Library_Source_Cover_Service( $world->db, 'wp_', $registry, $opener, $covers );

/** Scan, forget what the model recorded, and let the real job analyse. */
$analyse = static function ( ?Free_Library_Source_Cover_Store $keeper ) use ( $world, $opener, $registry ): void {
	$world->scan();
	$world->db->exec( 'DELETE FROM wp_free_library_source_object_analyses' );
	$handler = new Free_Library_Source_Analysis_Job_Handler( $opener, $registry, $world->analyses, static fn(): array => array( 'state' => 'ok', 'reason_code' => 'accepted' ), null, null, null, $keeper );
	$command = Free_Library_Source_Analysis_Job_Handler::build_command( MODEL_SOURCE, 1, $world->scan, null, 100 );
	$result  = $handler->handle(
		array(
			'command'      => $command,
			'attempt'      => 1,
			'max_attempts' => $command['max_attempts'],
		)
	);
	covers_same( 'complete', $result['outcome'], 'analysis runs' );
};
$rows    = static fn(): array => array_column( $world->all( 'SELECT o.locator_ref, o.object_uuid, a.state, a.reason_code, a.format, a.full_hash, a.metadata FROM wp_free_library_source_objects o INNER JOIN wp_free_library_source_object_analyses a ON a.source_object_id = o.id' ), null, 'locator_ref' );
$result  = static fn(): array => array_map( static fn( array $row ): array => array( $row['state'], $row['reason_code'], $row['format'], $row['full_hash'], $row['metadata'] ), $rows() );
$has     = static fn( string $locator ): bool => ! empty( json_decode( (string) $rows()[ $locator ]['metadata'], true )['has_cover'] );
$read    = static fn( string $locator, string $source = MODEL_SOURCE ): array => $service->read(
	array(
		'source_id' => $source,
		'payload'   => array( 'cover' => array( 'embedded_in' => $rows()[ $locator ]['object_uuid'] ) ),
	)
);
$folder  = "{$temp}/private/source-covers/wp_";
$kept    = static fn(): array => array_values( array_map( 'basename', (array) glob( "{$folder}/*" ) ) );
$none    = array( 'state' => 'none' );

// The part of a page that a reader shows is what is drawn. Previews leave such a page to Imagick.
file_put_contents( "{$temp}/cropped.pdf", $pdf( 90, ' /CropBox [20 100 180 220]' ) );
if ( null !== Free_Library_Poppler_PDF_Renderer::prepare( "{$temp}/tree/books/a.pdf", 1 ) ) {
	$own  = new Free_Library_Source_Cover_Store( 'wp_' );
	$size = static fn( string $path ): array => array_slice( (array) getimagesizefromstring( (string) $own->page( $path ) ), 0, 2 );
	covers_same( array( 600, 900 ), $size( "{$temp}/tree/books/a.pdf" ), 'a whole page' );
	covers_same( array( 600, 450 ), $size( "{$temp}/cropped.pdf" ), 'a page as far as its crop box' );
	covers_same( null, Free_Library_Poppler_PDF_Renderer::prepare( "{$temp}/cropped.pdf", 1 ), 'previews do not take it' );
}

// Without covers, with a timeout, with no tool and with junk drawn, analysis records the same.
$analyse( null );
$plain = $result();
foreach ( array( 'timeout', 'throw', 'junk' ) as $fault ) {
	$analyse( $covers );
	covers_same( $plain, $result(), "a cover that fails ({$fault}) changes nothing" );
	covers_same( array(), $kept(), "nothing is kept ({$fault})" );
}
// Without a kept cover, a PDF of a server folder is drawn when asked, and then kept.
$fault = '';
$drawn = 0;
$hash  = hash( 'xxh128', $files['books/a.pdf'] );
covers_same( array( 'ok', 1, array( $hash ) ), array( $read( 'books/a.pdf' )['state'], $drawn, $kept() ), 'drawn on demand' );
covers_same( array( 'ok', 1 ), array( $read( 'books/a.pdf' )['state'], $drawn ), 'once' );
unlink( "{$folder}/{$hash}" );

// Where nothing can be kept, it still has a cover, drawn each time.
putenv( "FREE_LIBRARY_PRIVATE_MEDIA_DIR={$temp}/tree/books/a.pdf/no-folder" );
$analyse( $covers );
$drawn = 0;
covers_same( array( true, false ), array( $has( 'books/a.pdf' ), $has( 'books/damaged.pdf' ) ), 'without storage' );
covers_same( array( 'ok', 'ok', 2 ), array( $read( 'books/a.pdf' )['state'], $read( 'books/a.pdf' )['state'], $drawn ), 'drawn each time' );
putenv( "FREE_LIBRARY_PRIVATE_MEDIA_DIR={$temp}/private" );

// A PDF gets a cover; a second look neither opens the source nor draws.
$drawn = 0;
$analyse( $covers );
covers_same( array( true, false, array( $hash ) ), array( $has( 'books/a.pdf' ), $has( 'books/damaged.pdf' ), $kept() ), 'the PDF has a cover, named by its hash' );
covers_same( $plain['books/damaged.pdf'], $result()['books/damaged.pdf'], 'a damaged PDF is left as it was' );
covers_same( array( 0700, 0700, 0600 ), array( fileperms( dirname( $folder ) ) & 0777, fileperms( $folder ) & 0777, fileperms( "{$folder}/{$hash}" ) & 0777 ), 'for its owner only' );
$drawn   = 0;
$touched = 0;
$first   = $read( 'books/a.pdf' );
covers_same( array( 'ok', 'image/jpeg', 0, 0 ), array( $first['state'], $first['mime'], $drawn, $touched ), 'kept, the source stays shut' );
covers_same( $first, $read( 'books/a.pdf' ), 'and the same the second time' );
covers_same( $none, $read( 'books/a.pdf', '22222222-2222-4222-8222-222222222222' ), 'another source cannot read it' );

// The checks on the source stay in front of the kept cover.
$elsewhere = static function ( string $type, array $configuration ) use ( $world, $opener, $covers, &$rows ): array {
	$sources = new class( $type, $configuration ) {
		public function __construct( private string $type, private array $configuration ) {}
		public function read_configuration( array $command ): array {
			return array(
				'state'         => 'ok',
				'source'        => array( 'source_type' => $this->type ),
				'configuration' => $this->configuration,
			);
		}
	};
	return ( new Free_Library_Source_Cover_Service( $world->db, 'wp_', $sources, $opener, $covers ) )->read(
		array(
			'source_id' => MODEL_SOURCE,
			'payload'   => array( 'cover' => array( 'embedded_in' => $rows()['books/a.pdf']['object_uuid'] ) ),
		)
	);
};
covers_same( $none, $elsewhere( 'local_mount', array( 'folder' => 'other' ) ), 'a file outside the source folder has none' );
// On a WebDAV server and in a bucket alike.
foreach ( array( 'webdav', 's3' ) as $remote ) {
	covers_same( $first, $elsewhere( $remote, array() ), "{$remote}: the kept one is given" );
	rename( "{$folder}/{$hash}", "{$temp}/aside" );
	$touched = 0;
	$drawn   = 0;
	covers_same( array( $none, 0, 0 ), array( $elsewhere( $remote, array() ), $touched, $drawn ), "{$remote}: a PDF is not fetched to draw it" );
	$world->db->exec( "UPDATE wp_free_library_source_object_analyses SET state = 'started'" );
	covers_same( array( $none, 0 ), array( $elsewhere( $remote, array() ), $touched ), "{$remote}: nor while it is being read again" );
	$world->db->exec( "UPDATE wp_free_library_source_object_analyses SET state = 'analysed' WHERE full_hash IS NOT NULL" );
	rename( "{$temp}/aside", "{$folder}/{$hash}" );
}

// Files analysed before covers were made are read again at the next scan.
$world->db->exec( 'UPDATE wp_free_library_source_object_analyses SET analyser_version = 2' );
$waiting = $world->analyses->pending(
	array(
		'schema_version' => 1,
		'scan_ref'       => $world->scan,
		'after_id'       => 0,
		'limit'          => 100,
		'pdf_tools'      => false,
	)
);
covers_same( 2, count( $waiting['objects'] ), 'the analyser version was raised' );

// A Kindle book on another server has its cover kept as an EPUB does; in a server folder it is read each time.
file_put_contents( "{$temp}/kindle", kindle_book( array( 201 => pack( 'N', 0 ) ), array( $picture( 20 ) ) ) );
foreach ( array( 'mobi', 'azw3' ) as $format ) {
	covers_same( array( $picture( 20 ), null ), array( $covers->make( $format, "{$temp}/kindle", true, str_repeat( 'a', 32 ) ), $covers->make( $format, "{$temp}/kindle", false, str_repeat( 'a', 32 ) ) ), "the cover of a {$format}" );
}
covers_same( null, $covers->make( 'djvu', "{$temp}/kindle", true, str_repeat( 'a', 32 ) ), 'no other format is looked into' );

// One of which nothing was found is read again at the next scan, though its bytes are the same.
copy( "{$temp}/kindle", "{$temp}/tree/books/old.mobi" );
$analyse( $covers );
$world->db->exec( "UPDATE wp_free_library_source_object_analyses SET metadata = '[]', metadata_fingerprint = '" . Free_Library_Source_Canonical_JSON::encode( array() )['fingerprint'] . "' WHERE format = 'mobi'" );
covers_same( false, $has( 'books/old.mobi' ), 'as it was before' );
$command = Free_Library_Source_Analysis_Job_Handler::build_command( MODEL_SOURCE, 1, $world->scan, null, 100 );
$handler = new Free_Library_Source_Analysis_Job_Handler( $opener, $registry, $world->analyses, static fn(): array => array( 'state' => 'ok', 'reason_code' => 'accepted' ), null, null, null, $covers );
$handler->handle(
	array(
		'command'      => $command,
		'attempt'      => 1,
		'max_attempts' => $command['max_attempts'],
	)
);
covers_same( true, $has( 'books/old.mobi' ), 'now it has a cover' );
unlink( "{$temp}/tree/books/old.mobi" );

// A renamed file keeps its cover.
rename( "{$temp}/tree/books/a.pdf", "{$temp}/tree/books/renamed.pdf" );
$drawn = 0;
$analyse( $covers );
covers_same( array( true, $first, 0 ), array( $has( 'books/renamed.pdf' ), $read( 'books/renamed.pdf' ), $drawn ), 'found again by the hash' );

// A changed file does not show the old cover, before its analysis or after.
file_put_contents( "{$temp}/tree/books/renamed.pdf", $pdf( 160 ) . '%changed' );
$fault = 'timeout';
// As a scan leaves it before analysis: a later observation than the one analysed.
$world->db->exec( 'UPDATE wp_free_library_source_objects SET observation_revision = observation_revision + 1' );
covers_same( $none, $read( 'books/renamed.pdf' ), 'the new observation has no old cover' );
$analyse( $covers );
covers_same( array( false, $none ), array( $has( 'books/renamed.pdf' ), $read( 'books/renamed.pdf' ) ), 'nor after its analysis' );
$fault = '';
$analyse( $covers );
covers_same( true, $has( 'books/renamed.pdf' ), 'its own cover' );
model_assert( $first['bytes'] !== $read( 'books/renamed.pdf' )['bytes'] || null === Free_Library_Poppler_PDF_Renderer::prepare( "{$temp}/tree/books/renamed.pdf", 1 ), 'which shows the new page' );

// A kept file that is not an image is not given out; the source is asked instead.
$new = (string) $rows()['books/renamed.pdf']['full_hash'];
file_put_contents( "{$folder}/{$new}", '<html>not an image</html>' );
covers_same( null, $covers->read( $new ), 'not an image' );
$fault = 'timeout';
covers_same( $none, $read( 'books/renamed.pdf' ), 'and nothing else to give' );
$fault = '';
covers_same( 'ok', $read( 'books/renamed.pdf' )['state'], 'drawn on demand instead' );
covers_same( false, $covers->keep( '../escape', $picture( 20 ) ), 'a name that is no hash is refused' );
covers_same( false, $covers->keep( $new, 'junk' ), 'as are bytes that are no image' );

// The sweep removes only what no row names, and leaves new files alone.
$covers->keep( $new, $picture( 20 ) );
$fresh = str_repeat( 'f', 32 );
$covers->keep( $fresh, $picture( 20 ) );
file_put_contents( "{$folder}/tmp-left", 'x' );
$age = static function () use ( $folder, $fresh ): void {
	foreach ( (array) glob( "{$folder}/*" ) as $file ) {
		touch( $file, basename( $file ) === $fresh ? time() : time() - 90000 );
	}
	clearstatcache();
};
$age();
$world->db->fail_all = true;
covers_same( 0, $covers->sweep( $world->db ), 'nothing goes while the database does not answer' );
$world->db->fail_all   = false;
$world->db->last_error = '';
// One that is written anew while the database is asked stays.
$again = basename( (string) current( array_diff( (array) glob( "{$folder}/*" ), array( "{$folder}/{$new}", "{$folder}/{$fresh}", "{$folder}/tmp-left" ) ) ) );
$late  = new class( $world->db, "{$folder}/{$again}" ) {
	public string $last_error = '';
	public function __construct( private object $db, private string $path ) {}
	public function prepare( string $sql, array $values ): string {
		return $this->db->prepare( $sql, $values );
	}
	public function get_col( string $sql ): array {
		touch( $this->path );
		return $this->db->get_col( $sql );
	}
};
covers_same( 1, $covers->sweep( $late ), 'only the left temporary file' );
$age();
covers_same( 1, $covers->sweep( $world->db ), 'the old cover, once it is old again' );
$left = $kept();
sort( $left );
$want = array( $new, $fresh );
sort( $want );
covers_same( $want, $left, 'the named one and the new one stay' );

// A run looks at a few hundred files, and the next one at the rest.
for ( $n = 0; $n < Free_Library_Source_Cover_Store::SWEEP_FILES + 5; ++$n ) {
	touch( sprintf( '%s/%032x', $folder, $n ), time() - 90000 );
}
$age();
$first_run = $covers->sweep( $world->db );
model_assert( $first_run > 0 && $first_run <= Free_Library_Source_Cover_Store::SWEEP_FILES, 'a bounded run' );
clearstatcache();
covers_same( Free_Library_Source_Cover_Store::SWEEP_FILES + 5, $first_run + $covers->sweep( $world->db ), 'all gone after two' );

fwrite( STDOUT, "PASS: covers made while a file is read\n" );

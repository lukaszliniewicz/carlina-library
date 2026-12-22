<?php
/**
 * Contract for the source file reader, format detection and identifiers.
 */

define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );

$core = dirname( __DIR__ ) . '/free-library/includes/core/';
require_once $core . 'class-free-library-source-canonical-json.php';
require_once $core . 'class-free-library-local-mount-allowlist.php';
require_once $core . 'class-free-library-local-mount-scan-enumerator.php';
require_once $core . 'class-free-library-source-file-reader.php';
require_once $core . 'class-free-library-source-file-format.php';
require_once $core . 'class-free-library-bibliographic-identifiers.php';

function reader_assert_same( $expected, $actual, string $message ): void {
	if ( $expected !== $actual ) {
		fwrite( STDERR, "FAIL: {$message} (expected " . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ")\n" );
		exit( 1 );
	}
}

$root = realpath( sys_get_temp_dir() ) . '/fl-reader-' . bin2hex( random_bytes( 6 ) );
mkdir( $root . '/sub', 0700, true );
register_shutdown_function(
	static function () use ( $root ): void {
		foreach ( array_merge( (array) glob( $root . '/sub/{,.}*', GLOB_BRACE ), (array) glob( $root . '/*' ) ) as $path ) {
			if ( is_link( $path ) || ! is_dir( $path ) ) {
				unlink( $path );
			}
		}
		rmdir( $root . '/sub' );
		rmdir( $root );
	}
);
$allowlist = new Free_Library_Local_Mount_Allowlist( array( 'books' => $root ) );
$observe   = static function ( string $locator ) use ( $root ): array {
	clearstatcache();
	$stat = lstat( $root . '/' . $locator );
	return array( $stat['size'], Free_Library_Local_Mount_Scan_Enumerator::stat_fingerprint( $stat ) );
};
$read      = static function ( string $locator, ?array $seen = null, ?callable $clock = null ) use ( $allowlist, $observe ): array {
	list( $size, $fingerprint ) = $seen ?? $observe( $locator );
	return ( new Free_Library_Source_File_Reader( $allowlist, $clock ) )->read( 'books', $locator, $size, $fingerprint );
};

// A file small enough to be sampled whole.
file_put_contents( $root . '/sub/small.txt', 'hello' );
$result = $read( 'sub/small.txt' );
reader_assert_same( 'ok', $result['state'], 'A small file is read.' );
reader_assert_same( 'hello', $result['head'], 'The head is the file.' );
$unhashed = ( new Free_Library_Source_File_Reader( $allowlist ) )->read( 'books', 'sub/small.txt', ...array_merge( $observe( 'sub/small.txt' ), array( false ) ) );
reader_assert_same( array( 'ok', null ), array( $unhashed['state'], $unhashed['full_hash'] ), 'A caller may leave the full hash out.' );
reader_assert_same( $root . '/sub/small.txt', $result['path'], 'The native path is returned for in-process use.' );
reader_assert_same( '9b54b971de89c1458dc45e5bd5e83451', hash( 'xxh128', "5\0hello" ), 'XXH128 of the known sample input.' );
reader_assert_same( '9b54b971de89c1458dc45e5bd5e83451', $result['sample_fingerprint'], 'The sample fingerprint prefixes the size.' );
reader_assert_same( hash( 'xxh128', 'hello' ), $result['full_hash'], 'The full hash covers the content.' );

file_put_contents( $root . '/empty', '' );
$result = $read( 'empty' );
reader_assert_same( array( 'ok', '', hash( 'xxh128', "0\0" ) ), array( $result['state'], $result['head'], $result['sample_fingerprint'] ), 'An empty file is read.' );

// Exactly 192 KiB is sampled whole; larger files sample the first, middle and last 64 KiB.
foreach ( array( 100000, 196608, 196609, 2500000 ) as $size ) {
	$content = '';
	for ( $block = 0; strlen( $content ) < $size; $block++ ) {
		$content .= hash( 'sha512', (string) $block, true );
	}
	$content = substr( $content, 0, $size );
	file_put_contents( $root . '/large', $content );
	$expected = $size <= 196608 ? $content : substr( $content, 0, 65536 ) . substr( $content, intdiv( $size - 65536, 2 ), 65536 ) . substr( $content, -65536 );
	$result   = $read( 'large' );
	reader_assert_same( hash( 'xxh128', $size . "\0" . $expected ), $result['sample_fingerprint'], "Sample fingerprint at {$size} bytes." );
	reader_assert_same( hash( 'xxh128', $content ), $result['full_hash'], "Full hash at {$size} bytes." );
	reader_assert_same( substr( $content, 0, 65536 ), $result['head'], "Head at {$size} bytes." );
}

// The full hash gives up after sixty seconds; the rest of the result stands.
$ticks  = 0;
$result = $read(
	'large',
	null,
	static function () use ( &$ticks ): float {
		return 25.0 * $ticks++;
	}
);
reader_assert_same( array( 'ok', null ), array( $result['state'], $result['full_hash'] ), 'A slow file has no full hash.' );
reader_assert_same( 32, strlen( $result['sample_fingerprint'] ), 'It still has a sample fingerprint.' );
$ticks  = 0;
$result = $read(
	'large',
	null,
	static function () use ( &$ticks ): float {
		return 19.0 * $ticks++;
	}
);
reader_assert_same( true, is_string( $result['full_hash'] ), 'Under the deadline the hash is made.' );

// Changes while the file is being hashed, made from inside the clock.
$during = static function ( callable $change ) use ( $root, $read, $observe ): string {
	file_put_contents( $root . '/moving', str_repeat( 'a', 3000000 ) );
	$seen  = $observe( 'moving' );
	$calls = 0;
	$state = $read(
		'moving',
		$seen,
		static function () use ( &$calls, $change, $root ): float {
			if ( 2 === ++$calls ) {
				$change( $root . '/moving' );
				clearstatcache();
			}
			return 0.0;
		}
	)['state'];
	if ( is_link( $root . '/moving' ) || is_file( $root . '/moving' ) ) {
		unlink( $root . '/moving' );
	}
	return $state;
};
reader_assert_same(
	'changed',
	$during(
		static function ( string $path ): void {
			file_put_contents( $path, 'more', FILE_APPEND );
		}
	),
	'A file that grows has changed.'
);
reader_assert_same(
	'changed',
	$during(
		static function ( string $path ): void {
			touch( $path, time() - 3600 );
		}
	),
	'A rewritten time has changed.'
);
reader_assert_same(
	'changed',
	$during(
		static function ( string $path ): void {
			$handle = fopen( $path, 'r+b' );
			ftruncate( $handle, 10 );
			fclose( $handle );
		}
	),
	'A file cut short has changed.'
);
reader_assert_same(
	'vanished',
	$during(
		static function ( string $path ): void {
			unlink( $path );
		}
	),
	'A removed file has vanished.'
);
reader_assert_same(
	'changed',
	$during(
		static function ( string $path ): void {
			rename( $path, $path . '-kept' );
			symlink( $path . '-kept', $path );
		}
	),
	'A file that becomes a link has changed.'
);

reader_assert_same(
	'changed',
	$during(
		static function ( string $path ): void {
			// The open handle still sees the old file; only the name leads elsewhere.
			copy( $path, $path . '-new' );
			rename( $path . '-new', $path );
		}
	),
	'A file replaced under its name has changed.'
);

// Before reading.
file_put_contents( $root . '/later', 'one' );
$seen = $observe( 'later' );
file_put_contents( $root . '/later', 'three' );
reader_assert_same( 'changed', $read( 'later', $seen )['state'], 'A file changed since the scan is not read.' );
unlink( $root . '/later' );
reader_assert_same( 'vanished', $read( 'later', $seen )['state'], 'A file gone since the scan has vanished.' );
symlink( $root . '/sub/small.txt', $root . '/link' );
reader_assert_same( 'read_failed', $read( 'link', $seen )['state'], 'A link is never followed.' );
file_put_contents( $root . '/sub/.ncdata', '' );
reader_assert_same( 'read_failed', $read( 'sub/small.txt' )['state'], 'A Nextcloud data directory is not read.' );
unlink( $root . '/sub/.ncdata' );

// Format detection: the signature decides.
$zip_path = $root . '/z.zip';
$zipped   = static function ( array $members ) use ( $zip_path ): string {
	$zip = new ZipArchive();
	$zip->open( $zip_path, ZipArchive::CREATE | ZipArchive::OVERWRITE );
	foreach ( $members as $name => $content ) {
		$zip->addFromString( $name, $content );
		$zip->setCompressionName( $name, ZipArchive::CM_STORE );
	}
	$zip->close();
	return (string) file_get_contents( $zip_path );
};
$epub     = $zipped(
	array(
		'mimetype' => 'application/epub+zip',
		'a.xhtml'  => '<html/>',
	)
);
$cbz      = $zipped( array( '001.jpg' => 'x' ) );
$mobi     = str_repeat( "\0", 60 ) . 'BOOKMOBI' . str_repeat( "\0", 40 );
$cases    = array(
	'EPUB'                        => array( $epub, 'epub', 'epub' ),
	'EPUB under another name'     => array( $epub, 'zip', 'epub' ),
	'comic archive'               => array( $cbz, 'CBZ', 'cbz' ),
	'plain ZIP'                   => array( $cbz, 'zip', null ),
	'EPUB without a leading type' => array( $cbz, 'epub', 'epub' ),
	'PDF'                         => array( "%PDF-1.7\n", 'pdf', 'pdf' ),
	'PDF after a prologue'        => array( str_repeat( 'x', 900 ) . '%PDF-1.4', 'doc', 'pdf' ),
	'PDF header too late'         => array( str_repeat( 'x', 1100 ) . '%PDF-1.4', 'pdf', null ),
	'PDF called EPUB'             => array( "%PDF-1.7\n", 'epub', 'pdf' ),
	'DjVu'                        => array( "AT&TFORM\0\0\0\x10DJVU", 'pdf', 'djvu' ),
	'DjVu of several pages'       => array( "AT&TFORM\0\0\0\x10DJVM", 'djvu', 'djvu' ),
	'DjVu thumbnails'             => array( "AT&TFORM\0\0\0\x10THUM", 'djvu', null ),
	'MOBI'                        => array( $mobi, 'mobi', 'mobi' ),
	'AZW3'                        => array( $mobi, 'AZW3', 'azw3' ),
	'MOBI called AZW'             => array( $mobi, 'azw', 'mobi' ),
	'RAR comic'                   => array( "Rar!\x1A\x07\x01\x00", 'cbr', 'cbr' ),
	'plain RAR'                   => array( "Rar!\x1A\x07\x00", 'rar', null ),
	'FB2'                         => array( "<?xml version=\"1.0\"?>\n<!-- x -->\n<FictionBook xmlns=\"urn:x\">", 'fb2', 'fb2' ),
	'FB2 in UTF-16'               => array( "\xFF\xFE" . mb_convert_encoding( '<?xml version="1.0"?><FictionBook>', 'UTF-16LE', 'UTF-8' ), 'xml', 'fb2' ),
	'OPF'                         => array( "\xEF\xBB\xBF<?xml version='1.0'?><package xmlns=\"http://www.idpf.org/2007/opf\">", 'opf', 'opf' ),
	'prefixed OPF with a doctype' => array( '<!DOCTYPE package [<!ENTITY a "b">]><opf:package>', 'xml', 'opf' ),
	'other XML'                   => array( '<?xml version="1.0"?><html>', 'opf', null ),
	'JPEG'                        => array( "\xFF\xD8\xFF\xE0", 'pdf', 'image' ),
	'PNG'                         => array( "\x89PNG\r\n\x1A\n", 'png', 'image' ),
	'GIF'                         => array( 'GIF89a', 'gif', 'image' ),
	'WebP'                        => array( "RIFF\0\0\0\0WEBPVP8 ", 'webp', 'image' ),
	'text'                        => array( "Ahoj \xC5\xBE", 'txt', 'text' ),
	'Markdown'                    => array( '# Title', 'md', 'text' ),
	'text cut mid-character'      => array( str_repeat( 'a', 65535 ) . "\xC5", 'txt', 'text' ),
	'binary called text'          => array( "a\0b", 'txt', null ),
	'Latin-1 called text'         => array( "caf\xE9", 'txt', null ),
	'text under another name'     => array( 'hello', 'doc', null ),
	'empty'                       => array( '', 'pdf', null ),
);
foreach ( $cases as $name => $case ) {
	reader_assert_same( $case[2], Free_Library_Source_File_Format::detect( substr( $case[0], 0, 65536 ), $case[1] ), "Format of {$name}." );
}

// Identifiers.
$found = Free_Library_Bibliographic_Identifiers::find( 'See https://doi.org/10.1000/ABC.def-1. Also (doi:10.1002/(SICI)1097-4636) and 10.5555/x_y); 10.1000/abc.def-1,' );
reader_assert_same( array( '10.1000/abc.def-1', '10.1002/(sici)1097-4636', '10.5555/x_y' ), $found['doi'], 'DOIs lose trailing punctuation and repeats.' );
$found = Free_Library_Bibliographic_Identifiers::find( "ISBN 0306406152, ISBN-13: 978\u{2010}3\u{2010}16\u{2010}148410\u{2010}0; 0-8044-2957-X. ISBN-10 (pbk): 0306406152" );
reader_assert_same( array( '9780306406157', '9783161484100', '9780804429573' ), $found['isbn'], 'ISBN-10 becomes ISBN-13, once each.' );
reader_assert_same( array(), Free_Library_Bibliographic_Identifiers::find( 'ISBN 0306406153, 978-3-16-148410-1, phone 0306406152, 1-0306406152-7' )['isbn'], 'Bad checksums, bare numbers and longer runs are not ISBNs.' );
reader_assert_same( array( '10.1000/a' ), Free_Library_Bibliographic_Identifiers::find( "\xE9 10.1000/a" )['doi'], 'Invalid UTF-8 does not stop the search.' );
reader_assert_same( null, Free_Library_Bibliographic_Identifiers::doi( '10.12/short' ), 'A short registrant is not a DOI.' );
reader_assert_same( '9780804429573', Free_Library_Bibliographic_Identifiers::isbn13( 'urn:isbn:080442957x' ), 'A URN is read.' );
reader_assert_same( null, Free_Library_Bibliographic_Identifiers::isbn13( '9771234567003' ), 'Only the 978 and 979 prefixes are ISBNs.' );

// Whether a path still holds the observed file.
file_put_contents( $root . '/held', 'held' );
list( $size, $fingerprint ) = $observe( 'held' );
$reader = new Free_Library_Source_File_Reader( $allowlist );
reader_assert_same( true, $reader->unchanged( $root . '/held', $size, $fingerprint ), 'An untouched file is unchanged.' );
file_put_contents( $root . '/held', 'held and more' );
reader_assert_same( false, $reader->unchanged( $root . '/held', $size, $fingerprint ), 'A rewritten file has changed.' );
unlink( $root . '/held' );
reader_assert_same( false, $reader->unchanged( $root . '/held', $size, $fingerprint ), 'A file that is gone has changed.' );

// A named pipe swapped in between the check and the open must not hold the reader.
if ( ! function_exists( 'posix_mkfifo' ) || ! function_exists( 'pcntl_alarm' ) ) {
	echo "Skipped the named pipe case: posix_mkfifo or pcntl_alarm is missing.\n";
} else {
	file_put_contents( $root . '/pipe', 'was a file' );
	$seen = $observe( 'pipe' );
	$stat = lstat( $root . '/pipe' );
	unlink( $root . '/pipe' );
	posix_mkfifo( $root . '/pipe', 0600 );
	reader_assert_same( 'vanished', $read( 'pipe', $seen )['state'], 'A pipe in the file\'s place is refused before the open.' );
	// The check still sees the file, as it would have just before the swap.
	$stale = new Free_Library_Local_Mount_Allowlist(
		array( 'books' => $root ),
		array( 'lstat' => static fn( string $path ) => $root . '/pipe' === $path ? $stat : lstat( $path ) )
	);
	// Ends the process if the open blocks.
	pcntl_alarm( 10 );
	$result = ( new Free_Library_Source_File_Reader( $stale ) )->read( 'books', 'pipe', $seen[0], $seen[1] );
	pcntl_alarm( 0 );
	reader_assert_same( 'changed', $result['state'], 'A pipe swapped in is opened without waiting and refused.' );
}

echo "Source file reader contract passed.\n";

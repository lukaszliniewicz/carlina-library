<?php
/**
 * What the scan learns from a recording by short reads, and from the details file beside it (ADR-0238).
 *
 * The fixtures were made by ffmpeg; what ffmpeg does not write is built here.
 *
 * @package FreeLibrary
 */

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );
function is_wp_error( mixed $value ): bool {
	return false;
}
require_once dirname( __DIR__ ) . '/free-library/includes/free-library-language-normalization.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-source-recording-metadata.php';

$assertions = 0;
function same( mixed $expected, mixed $actual, string $message ): void {
	++$GLOBALS['assertions'];
	if ( $expected !== $actual ) {
		fwrite( STDERR, "FAIL: {$message} (expected " . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ")\n" );
		exit( 1 );
	}
}
/** Reads and the bytes of them, of the last file. */
$reads = array();
/** What gives the bytes of a file, or nothing once more than some are asked for. */
function reader( string $content, int $fails_after = PHP_INT_MAX ): callable {
	$GLOBALS['reads'] = array();
	return static function ( int $offset, int $length ) use ( $content, $fails_after ): ?string {
		$GLOBALS['reads'][] = $length;
		return count( $GLOBALS['reads'] ) > $fails_after || $offset + $length > strlen( $content ) ? null : substr( $content, $offset, $length );
	};
}
function look( string $format, string $content, array $pieces = array() ): array {
	return Free_Library_Source_Recording_Metadata::read( $format, strlen( $content ), $pieces, reader( $content ) );
}
function fixture( string $name ): string {
	return (string) file_get_contents( __DIR__ . '/fixtures/audio/' . $name );
}

// ---- Names. ----
foreach ( array( 'a.MP3' => 'mp3', 'x/b.m4b' => 'm4b', 'c.oga' => 'ogg', 'd.opus' => 'opus', 'e.flac' => null, 'f.wav' => null, 'mp3' => null, 'g.pdf' => null ) as $name => $format ) {
	same( $format, Free_Library_Source_Recording_Metadata::format( $name ), "The format of {$name}." );
}
same( array( true, true, false ), array_map( array( 'Free_Library_Source_Recording_Metadata', 'is_details' ), array( 'metadata.json', 'a/b/Metadata.JSON', 'a/other-metadata.json' ) ), 'The details file goes by its name.' );

// ---- The same tags from both kinds of file. ----
$picture = null;
foreach ( array( 'mp3', 'opus' ) as $format ) {
	$found = look( $format, fixture( "tagged.{$format}" ) );
	same( array( 'analysed', null ), array( $found['state'], $found['reason_code'] ), "The {$format} is read." );
	$metadata = $found['metadata'];
	same( true, abs( $metadata['duration'] - 3 ) < 0.2, "Its length: {$metadata['duration']}" );
	same(
		array( 'The Long Walk (CD 2)', 'Opening', 3, array( array( 'name' => 'Ann Author' ) ), array( array( 'name' => 'Rita Reader', 'role' => 'narrator' ) ), 'en', '1999', true, array( 'One', 'Część druga' ), array( 0.0, 1.0 ) ),
		array( $metadata['album'], $metadata['name'], $metadata['track'], $metadata['authors'], $metadata['contributors'], $metadata['language'], $metadata['published'], $metadata['has_cover'], array_column( $metadata['chapters'], 'title' ), array_map( static fn( array $chapter ): float => round( $chapter['start'], 1 ), $metadata['chapters'] ) ),
		"What the {$format} says."
	);
	same( array( false, 'audio', 'audio' ), array( isset( $metadata['title'] ), $metadata['origins']['authors'], $metadata['origins']['contributors'] ), 'Whose title it is, the grouping decides.' );
	$bytes = Free_Library_Source_Recording_Metadata::picture( $format, strlen( fixture( "tagged.{$format}" ) ), array(), reader( fixture( "tagged.{$format}" ) ) );
	same( array( 40, 60 ), array_slice( (array) getimagesizefromstring( (string) $bytes ), 0, 2 ), "The picture in the {$format}." );
	same( $picture ?? $bytes, $bytes, 'It is the same in both.' );
	$picture = $bytes;
}
$book = look( 'm4b', fixture( 'three-chapters.m4b' ) );
same( array( 'analysed', 3 ), array( $book['state'], count( $book['metadata']['chapters'] ) ), 'An M4B has its chapters.' );
same( null, Free_Library_Source_Recording_Metadata::picture( 'm4b', strlen( fixture( 'three-chapters.m4b' ) ), array(), reader( fixture( 'three-chapters.m4b' ) ) ), 'A file without a picture has none.' );

// ---- Several people in one tag, and text in UTF-16. ----
$box     = static fn( string $type, string $body ): string => pack( 'N', 8 + strlen( $body ) ) . $type . $body;
$tagged  = static function ( int $kind, string $album ) use ( $box ): string {
	$list = $box( 'ilst', $box( "\xa9alb", $box( 'data', pack( 'NN', $kind, 0 ) . $album ) ) );
	return $box( 'ftyp', "M4B \0\0\0\0" ) . $box( 'moov', $box( 'mvhd', "\0\0\0\0" . pack( 'NNNN', 0, 0, 1000, 60000 ) . str_repeat( "\0", 80 ) ) . $box( 'udta', $box( 'meta', "\0\0\0\0" . $list ) ) );
};
foreach ( array( 1 => 'Część druga', 2 => mb_convert_encoding( 'Część druga', 'UTF-16BE', 'UTF-8' ) ) as $kind => $album ) {
	same( 'Część druga', look( 'm4b', $tagged( $kind, $album ) )['metadata']['album'] ?? null, "Text of kind {$kind} in an M4B." );
}
$frame  = static fn( string $name, string $body ): string => $name . "\0\0" . chr( intdiv( strlen( $body ), 128 ) ) . chr( strlen( $body ) % 128 ) . "\0\0" . $body;
$people = $frame( 'TPE1', "\3Ann Author\0Ben Writer" ) . $frame( 'TXXX', "\1" . mb_convert_encoding( "\u{FEFF}NARRATOR\0\u{FEFF}Rita Reader\0\u{FEFF}Tom Teller", 'UTF-16LE', 'UTF-8' ) ) . $frame( 'TALB', "\3One\0Other" );
$found  = look( 'mp3', "ID3\4\0\0\0\0" . chr( intdiv( strlen( $people ), 128 ) ) . chr( strlen( $people ) % 128 ) . $people . str_repeat( "\xff\xfb\x90\x00" . str_repeat( "\0", 413 ), 100 ) )['metadata'];
same( array( array( 'Ann Author', 'Ben Writer' ), array( 'Rita Reader', 'Tom Teller' ), 'One' ), array( array_column( $found['authors'] ?? array(), 'name' ), array_column( $found['contributors'] ?? array(), 'name' ), $found['album'] ?? null ), 'Each of several people is named, and an album is one.' );
$people = $frame( 'TPE1', "\3\u{FEFF}Филипп\0Anna Bąż" ) . $frame( 'TALB', "\3ŻÓŁW I JEŻ" );
$found  = look( 'mp3', "ID3\4\0\0\0\0" . chr( intdiv( strlen( $people ), 128 ) ) . chr( strlen( $people ) % 128 ) . $people . str_repeat( "\xff\xfb\x90\x00" . str_repeat( "\0", 413 ), 100 ) )['metadata'];
same( array( array( 'Филипп', 'Anna Bąż' ), 'ŻÓŁW I JEŻ' ), array( array_column( $found['authors'] ?? array(), 'name' ), $found['album'] ?? null ), 'A mark of byte order is taken away, and no letter that has a byte of it.' );

// ---- What is no recording, or broken. ----
$bad = array( 'state' => 'failed', 'reason_code' => 'invalid_file', 'metadata' => null );
foreach ( array( 'text' => str_repeat( 'Not a sound. ', 500 ), 'nothing' => '', 'a PDF' => "%PDF-1.4\n" . str_repeat( 'x', 3000 ), 'a picture' => (string) $picture ) as $what => $content ) {
	foreach ( array( 'mp3', 'm4b', 'ogg', 'opus' ) as $format ) {
		same( $bad, look( $format, $content ), "{$what} named .{$format}." );
	}
}
same( $bad, look( 'opus', substr( fixture( 'tagged.opus' ), 0, 600 ) ), 'An Opus file that breaks off in its tags.' );
foreach ( array( 'mp3', 'opus' ) as $format ) {
	same( $bad, Free_Library_Source_Recording_Metadata::read( $format, strlen( fixture( "tagged.{$format}" ) ), array(), reader( fixture( "tagged.{$format}" ), 0 ) ), "A disk that gives nothing of the {$format}." );
}

// ---- Ogg pages, as ffmpeg does not lay them out. ----
/** Pages of one packet, at most 255 * 255 bytes each. */
function pages( string $packet, int $granule, int $number, int $serial = 7, int $flags = 0 ): string {
	$out     = '';
	$lacing  = str_repeat( "\xff", intdiv( strlen( $packet ), 255 ) ) . chr( strlen( $packet ) % 255 );
	$written = 0;
	foreach ( str_split( $lacing, 255 ) as $index => $table ) {
		$length   = array_sum( array_map( 'ord', str_split( $table ) ) );
		$out     .= 'OggS' . "\0" . chr( $index > 0 ? 1 : $flags ) . pack( 'P', $granule ) . pack( 'VVV', $serial, $number + $index, 0 ) . chr( strlen( $table ) ) . $table . substr( $packet, $written, $length );
		$written += $length;
	}
	return $out;
}
function comments( array $lines ): string {
	$out = pack( 'V', 4 ) . 'test' . pack( 'V', count( $lines ) );
	foreach ( $lines as $line ) {
		$out .= pack( 'V', strlen( $line ) ) . $line;
	}
	return $out;
}
function opus( array $lines, int $seconds ): string {
	$head = 'OpusHead' . chr( 1 ) . chr( 1 ) . pack( 'v', 312 ) . pack( 'V', 48000 ) . pack( 'v', 0 ) . "\0";
	return pages( $head, 0, 0, 7, 2 ) . pages( 'OpusTags' . comments( $lines ), 0, 1 ) . str_repeat( pages( str_repeat( 'a', 3000 ), 48000, 10 ), 60 ) . pages( str_repeat( 'z', 500 ), $seconds * 48000 + 312, 99, 7, 4 );
}
$image = pack( 'NN', 3, 10 ) . 'image/jpeg' . pack( 'N', 0 ) . pack( 'NNNN', 40, 60, 24, 0 ) . pack( 'N', 900000 ) . random_bytes( 900000 );
// Two recordings in one file, one behind the other: nobody is told the length of the first as that of both.
$chained = opus( array( 'ARTIST=Ann Author' ), 3 );
same( 3.0, look( 'opus', $chained )['metadata']['duration'] ?? null, 'One recording of three seconds.' );
$behind = preg_replace_callback( '/(OggS\0.{9})(.{4})/s', static fn( array $found ): string => $found[1] . 'next', $chained );
same( null, look( 'opus', $chained . $behind )['metadata']['duration'] ?? null, 'Two recordings in one file have no length that anybody knows.' );

$large = opus( array( 'METADATA_BLOCK_PICTURE=' . base64_encode( $image ), 'artist=Ann Author', 'ARTIST=Ben Writer', 'Album=Walks', 'SERIES=Steps', 'series-part=02', 'discnumber=1/2', 'NARRATOR=Rita Reader', 'broken', 'description=' . str_repeat( 'Long. ', 50 ) ), 36000 );
$found = look( 'opus', $large )['metadata'];
same( array( 36000.0, array( 'Ann Author', 'Ben Writer' ), 'Steps', 1, 'Rita Reader', true ), array( $found['duration'], array_column( $found['authors'], 'name' ), $found['series'], $found['disc'], $found['contributors'][0]['name'], $found['has_cover'] ), 'Ten hours, two authors, and the tags behind a large picture.' );
same( true, array_sum( $reads ) < strlen( $large ) / 3, 'The picture is passed over: ' . array_sum( $reads ) . ' of ' . strlen( $large ) . ' bytes read.' );
same( substr( $image, -900000 ), Free_Library_Source_Recording_Metadata::picture( 'opus', strlen( $large ), array(), reader( $large ) ), 'And read when it is asked for.' );
$vorbis = pages( "\x01vorbis" . pack( 'V', 0 ) . chr( 1 ) . pack( 'V', 22050 ) . pack( 'VVV', 0, 0, 0 ) . "\xb8\x01", 0, 0, 7, 2 ) . pages( "\x03vorbis" . comments( array( 'TITLE=A Talk', 'ALBUM= ' ) ) . "\x01", 0, 1 ) . pages( 'data', 22050 * 90, 5, 7, 4 );
$found  = look( 'ogg', $vorbis )['metadata'];
same( array( 90.0, 'A Talk', false, false ), array( $found['duration'], $found['name'], isset( $found['album'] ), isset( $found['authors'] ) ), 'Vorbis counts in its own rate; an empty tag is none.' );

// ---- The details file of an audiobook program. ----
$details = array(
	'tags'          => array( 'Fiction', 'Walking' ),
	'title'         => 'The Long Walk',
	'subtitle'      => 'A Novel',
	'authors'       => array( 'Ann Author', 'Ben Writer' ),
	'narrators'     => array( 'Rita Reader' ),
	'series'        => array( 'Steps and #Jumps #2.5', 'Other #1' ),
	'publishedYear' => '1999',
	'publishedDate' => null,
	'publisher'     => 'Press',
	'description'   => '<p>About <b>walking</b>.</p>',
	'isbn'          => '9780306406157',
	'language'      => 'eng',
	'explicit'      => false,
);
$found   = Free_Library_Source_Recording_Metadata::of_details( json_encode( $details ) );
same( array( 'analysed', 'The Long Walk: A Novel', array( 'Ann Author', 'Ben Writer' ), array( array( 'name' => 'Rita Reader', 'role' => 'narrator' ) ), 'Steps and #Jumps', '2.5', '1999', 'Press', array( '9780306406157' ), 'en', array( 'Fiction', 'Walking' ), 'json' ), array( $found['state'], $found['metadata']['title'], array_column( $found['metadata']['authors'], 'name' ), $found['metadata']['contributors'], $found['metadata']['series'], $found['metadata']['series_index'], $found['metadata']['published'], $found['metadata']['publisher'], $found['metadata']['isbn'], $found['metadata']['language'], $found['metadata']['tags'], $found['metadata']['origins']['title'] ), 'Everything it says.' );
same( false, str_contains( $found['metadata']['description'], '<' ), 'Without markup: ' . $found['metadata']['description'] );
$found = Free_Library_Source_Recording_Metadata::of_details( json_encode( array( 'title' => 'T', 'authors' => array( 5, null, 'Author, Ann' ), 'narrators' => array( 3 ), 'series' => array(), 'tags' => null ) ) );
same( array( 'T', array( 'Ann Author' ), false, false ), array( $found['metadata']['title'], array_column( $found['metadata']['authors'], 'name' ), isset( $found['metadata']['contributors'] ), isset( $found['metadata']['series'] ) ), 'What is of no use is passed over.' );
same( array( 'analysed', array() ), array_values( array_intersect_key( Free_Library_Source_Recording_Metadata::of_details( '{"name":"some package","version":"1.0"}' ), array( 'state' => 1, 'metadata' => 1 ) ) ), 'Another program’s file says nothing of a book.' );
foreach ( array( '', 'null', '"text"', '{"title":', str_repeat( '[', 50 ) . str_repeat( ']', 50 ), '{"title":"' . str_repeat( 'x', Free_Library_Source_Recording_Metadata::MAX_DETAILS_BYTES ) . '"}' ) as $broken ) {
	same( $bad, Free_Library_Source_Recording_Metadata::of_details( $broken ), 'Not JSON, or too large: ' . substr( $broken, 0, 20 ) );
}

echo "Source recording metadata: {$assertions} checks passed.\n";

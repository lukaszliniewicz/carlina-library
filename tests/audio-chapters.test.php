<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Standalone contract with its own small doubles.
/**
 * Chapters and duration from the file itself (ADR-0210), with small files built
 * here and one made by ffmpeg.
 *
 * @package FreeLibraryTests
 */

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );

error_reporting( E_ALL );
// A hostile file must not raise as much as a warning.
set_error_handler(
	static function ( int $level, string $message, string $file, int $line ): bool {
		throw new ErrorException( $message, 0, $level, $file, $line );
	}
);

class WP_Error {
	public function __construct( private $code = '', private $message = '', private $data = array() ) {}
	public function get_error_code() { return $this->code; }
	public function get_error_data() { return $this->data; }
}
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function __( $text ) { return $text; }
function get_transient( $key ) { return $GLOBALS['transients'][ $key ][0] ?? false; }
function set_transient( $key, $value, $ttl ) {
	$GLOBALS['transients'][ $key ] = array( $value, $ttl );
	return true;
}

require_once __DIR__ . '/fixtures/audio-format-helper.php';
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-audio-chapters.php';
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-open-handle.php';

/**
 * A file of any size of which only some stretches are not zero, and a count of
 * what was asked of it.
 */
final class Test_File implements Free_Library_Open_File {
	public int $reads = 0;
	public int $asked = 0;
	public bool $closed = false;
	private int $at   = 0;
	private int $left = 0;

	/** @param array<int,string> $parts Content by offset. */
	public function __construct( private array $parts, private int $size, public string $fault = '' ) {}

	public static function of( string $content, string $fault = '' ): self {
		return new self( array( 0 => $content ), strlen( $content ), $fault );
	}
	public function size(): int { return $this->size; }
	public function ready( int $start, int $length ): ?WP_Error {
		if ( 'refuses' === $this->fault ) {
			return new WP_Error( 'library_file_unavailable' );
		}
		if ( 'throws' === $this->fault ) {
			throw new RuntimeException( 'The storage threw.' );
		}
		++$this->reads;
		$this->asked += $length;
		$this->at     = $start;
		$this->left   = 'short' === $this->fault ? intdiv( $length, 2 ) : $length;
		return null;
	}
	public function piece(): string {
		$length = min( $this->left, 5000 );
		if ( $length <= 0 ) {
			return '';
		}
		$piece = str_repeat( "\0", $length );
		foreach ( $this->parts as $offset => $part ) {
			$from = max( $offset, $this->at );
			$to   = min( $offset + strlen( $part ), $this->at + $length );
			if ( $from < $to ) {
				$piece = substr_replace( $piece, substr( $part, $from - $offset, $to - $from ), $from - $this->at, $to - $from );
			}
		}
		$this->at   += $length;
		$this->left -= $length;
		return $piece;
	}
	public function close(): void { $this->closed = true; }
}

$assertions = 0;
function check( $condition, string $message ): void {
	++$GLOBALS['assertions'];
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

/** Ask about a file as the reader endpoint does. */
function heard( Free_Library_Open_File|WP_Error $file, string $type = 'm4b', ?string $key = null, string $source = 'local_file' ): array {
	static $next = 0;
	$chapters    = new Free_Library_Audio_Chapters( static fn() => $file );
	return $chapters->read(
		(object) array(
			'id'          => 1,
			'file_type'   => $type,
			'source_type' => $source,
		),
		$key ?? (string) ++$next
	);
}
function titles( array $answer ): array { return array_column( $answer['chapters'], 'title' ); }
function starts( array $answer ): array { return array_column( $answer['chapters'], 'start' ); }

// --- MP4 ---------------------------------------------------------------

function box( string $type, string $body ): string { return pack( 'N', 8 + strlen( $body ) ) . $type . $body; }
function long_box( string $type, string $body ): string { return pack( 'N', 1 ) . $type . pack( 'J', 16 + strlen( $body ) ) . $body; }
function mvhd( int $version, int $scale, int $units ): string {
	$times = 1 === $version ? pack( 'JJNJ', 0, 0, $scale, $units ) : pack( 'NNNN', 0, 0, $scale, $units );
	return box( 'mvhd', chr( $version ) . "\0\0\0" . $times . str_repeat( "\0", 80 ) );
}
/** @param list<array{0:float,1:string}> $list Start in seconds and title. */
function chpl( array $list, int $version = 1 ): string {
	$body = chr( $version ) . "\0\0\0" . ( 1 === $version ? "\0\0\0\0" : '' ) . chr( count( $list ) );
	foreach ( $list as list( $start, $title ) ) {
		$body .= pack( 'J', (int) round( $start * 10000000 ) ) . chr( strlen( $title ) ) . $title;
	}
	return box( 'udta', box( 'chpl', $body ) );
}
function track( int $id, string $more ): string {
	return box( 'trak', box( 'tkhd', "\0\0\0\0" . pack( 'NNN', 0, 0, $id ) . str_repeat( "\0", 60 ) ) . $more );
}
/**
 * A chapter track of samples lasting one second each.
 *
 * @param list<string> $samples Sample bytes, contiguous from $at.
 */
function chapter_track( array $samples, int $at, bool $wide = false ): string {
	$count = count( $samples );
	$sizes = pack( 'N*', 0, 0, $count, ...array_map( 'strlen', $samples ) );
	$stbl  = box( 'stsz', $sizes )
		. box( 'stts', pack( 'N4', 0, 1, $count, 1000 ) )
		. box( 'stsc', pack( 'N5', 0, 1, 1, $count, 1 ) )
		. ( $wide ? box( 'co64', pack( 'NNJ', 0, 1, $at ) ) : box( 'stco', pack( 'N3', 0, 1, $at ) ) );
	return track( 2, box( 'mdia', box( 'mdhd', "\0\0\0\0" . pack( 'N4', 0, 0, 1000, $count * 1000 ) ) . box( 'minf', box( 'stbl', $stbl ) ) ) );
}
function sample( string $title ): string { return pack( 'n', strlen( $title ) ) . $title; }
const FTYP = "\x00\x00\x00\x14ftypM4B \x00\x00\x00\x00M4B ";
/** The sound's track, which names the chapter track. */
function sound_track( string $tables = '' ): string {
	return track( 1, box( 'tref', box( 'chap', pack( 'N', 2 ) ) ) . $tables );
}
/** A recording with a chapter track, the movie box before or after the data. */
function tracked( array $titles, bool $front, bool $wide = false ): string {
	$samples = array_map( 'sample', $titles );
	$moov    = static fn( int $at ) => box( 'moov', mvhd( 0, 1000, 5000000 ) . sound_track() . chapter_track( $samples, $at, $wide ) );
	$mdat    = box( 'mdat', implode( '', $samples ) );
	return $front
		? FTYP . $moov( strlen( FTYP ) + strlen( $moov( 0 ) ) + 8 ) . $mdat
		: FTYP . $mdat . $moov( strlen( FTYP ) + 8 );
}

$two = array( array( 0.0, 'One' ), array( 600.0, 'Two' ) );
foreach ( array( 0, 1 ) as $version ) {
	$moov  = box( 'moov', mvhd( $version, 1000, 3600000 ) . chpl( $two, $version ) );
	$front = heard( Test_File::of( FTYP . $moov . box( 'mdat', str_repeat( 'x', 100 ) ) ) );
	check( 3600.0 === $front['duration'] && array( 'One', 'Two' ) === titles( $front ) && array( 0.0, 600.0 ) === starts( $front ), "mvhd and chpl of version {$version}, moov first: " . json_encode( $front ) );
	check( $front === heard( Test_File::of( FTYP . box( 'mdat', str_repeat( 'x', 100 ) ) . $moov ) ), "moov last, version {$version}" );
}
foreach ( array( true, false ) as $front ) {
	$found = heard( Test_File::of( tracked( array( 'Alpha', "\xfe\xff" . mb_convert_encoding( 'Zażółć', 'UTF-16BE', 'UTF-8' ), "\xff\xfe" . mb_convert_encoding( 'Drei', 'UTF-16LE', 'UTF-8' ) ), $front, $front ) ) );
	check( array( 'Alpha', 'Zażółć', 'Drei' ) === titles( $found ) && array( 0.0, 1.0, 2.0 ) === starts( $found ), 'A chapter track, with UTF-16 titles: ' . json_encode( $found ) );
}

// A book of 600 MB with a sample table of 6 MB: neither is read.
$samples = array( sample( 'Only' ) );
$big     = 600000000;
$table   = 6000000;
$head    = FTYP . pack( 'N', 1 ) . 'mdat' . pack( 'J', $big );
$data    = strlen( FTYP ) + 16;
$after   = strlen( FTYP ) + $big;
$audio   = box( 'mdia', box( 'minf', box( 'stbl', pack( 'N', 8 + $table ) . 'stsz' ) ) );
// The boxes around the empty table claim its length too.
$grow = static function ( string $bytes, array $names ) use ( $table ): string {
	foreach ( $names as $name ) {
		$at    = strpos( $bytes, $name ) - 4;
		$bytes = substr_replace( $bytes, pack( 'N', unpack( 'N', substr( $bytes, $at, 4 ) )[1] + ( 'stsz' === $name ? 0 : $table ) ), $at, 4 );
	}
	return $bytes;
};
$sound  = $grow( sound_track( $audio ), array( 'trak', 'mdia', 'minf', 'stbl' ) );
$start  = mvhd( 1, 1000, 36000000 ) . $sound;
$rest   = chapter_track( $samples, $data );
$moov   = pack( 'N', 8 + strlen( $start ) + $table + strlen( $rest ) ) . 'moov' . $start;
$file   = new Test_File(
	array(
		0                                => $head . $samples[0],
		$after                           => $moov,
		$after + strlen( $moov ) + $table => $rest,
	),
	$after + strlen( $moov ) + $table + strlen( $rest )
);
$found = heard( $file );
check( 36000.0 === $found['duration'] && array( 'Only' ) === titles( $found ), 'A ten-hour book: ' . json_encode( $found ) );
check( $file->reads <= 8 && $file->asked <= 140000 && $file->closed, "Little is read of it: {$file->reads} reads, {$file->asked} bytes." );

$found = heard( Test_File::of( FTYP . long_box( 'moov', mvhd( 0, 1, 60 ) . chpl( $two ) ) ) );
check( 60.0 === $found['duration'] && array( 'One' ) === titles( $found ), 'A 64-bit box size is read, and a start past the end is dropped: ' . json_encode( $found ) );

heard( Test_File::of( FTYP . box( 'moov', mvhd( 0, 1, 60 ) ) ), 'm4b', null, 'google_drive' );
check( 86400 === end( $GLOBALS['transients'] )[1], 'A file that can be exchanged in Google Drive is looked at again after a day.' );

$none = array(
	'duration' => null,
	'chapters' => array(),
);
$good = FTYP . box( 'moov', mvhd( 0, 1000, 3600000 ) . chpl( $two ) );
foreach ( array(
	'a truncated file'       => substr( $good, 0, -5 ),
	'a length past the file' => FTYP . pack( 'N', 5000 ) . 'moov' . mvhd( 0, 1, 1 ),
	'a length below a header' => FTYP . pack( 'N', 3 ) . 'moov',
	'a child past its parent' => FTYP . box( 'moov', pack( 'N', 200 ) . 'mvhd' ) . str_repeat( "\0", 300 ),
	'a negative 64-bit size' => FTYP . pack( 'N', 1 ) . 'moov' . "\xff\xff\xff\xff\xff\xff\xff\xff",
	'a loop of empty boxes'  => FTYP . str_repeat( box( 'free', '' ), 100000 ),
	'no moov'                => FTYP,
	'nothing'                => '',
	'noise'                  => random_bytes( 4000 ),
) as $what => $content ) {
	$file = Test_File::of( $content );
	check( $none === heard( $file, 'm4b', $what ) && $file->reads <= 40 && $file->asked <= 2097152, "No chapters for {$what}." );
	check( Free_Library_Audio_Chapters::TTL === end( $GLOBALS['transients'] )[1], "{$what} is remembered as long as any answer." );
}
$found = heard( Test_File::of( FTYP . box( 'moov', mvhd( 0, 1000, 3600000 ) . box( 'udta', box( 'chpl', "\1\0\0\0\0\0\0\0\xff" ) ) ) ) );
check( 3600.0 === $found['duration'] && array() === $found['chapters'], 'A lying chapter list leaves the duration.' );

$names = array_map( static fn( int $i ) => "Part {$i}", range( 1, 5000 ) );
$found = heard( Test_File::of( tracked( $names, false ) ) );
check( 1000 === count( $found['chapters'] ) && 'Part 1000' === $found['chapters'][999]['title'], '5,000 chapters are cut to 1,000.' );
// What ffmpeg does: 255 in the list, all of them in the track.
$many    = array_map( 'sample', array_slice( $names, 0, 300 ) );
$listed  = array_map( static fn( int $i ) => array( (float) $i, "Part {$i}" ), range( 1, 255 ) );
$content = FTYP . box( 'mdat', implode( '', $many ) ) . box( 'moov', sound_track() . chapter_track( $many, strlen( FTYP ) + 8 ) . chpl( $listed ) );
check( 300 === count( heard( Test_File::of( $content ) )['chapters'] ), 'A full list gives way to the longer chapter track.' );

// A damaged list does not hide the good track, and a track whose titles lie too far apart
// to read does not take the full list with it.
$three   = array( sample( 'Een' ), sample( 'Twee' ), sample( 'Drie' ) );
$found   = heard( Test_File::of( FTYP . box( 'mdat', implode( '', $three ) ) . box( 'moov', sound_track() . chapter_track( $three, strlen( FTYP ) + 8 ) . box( 'udta', box( 'chpl', "\1\0\0\0\0\0\0\0\xff" ) ) ) ) );
check( array( 'Een', 'Twee', 'Drie' ) === titles( $found ), 'a damaged chpl gives way to the chapter track: ' . json_encode( $found ) );
$far     = array_map( static fn( int $n ): string => sample( str_pad( "Far {$n} ", 60000, '.' ) ), range( 0, 299 ) );
$content = FTYP . box( 'mdat', implode( '', $far ) ) . box( 'moov', sound_track() . chapter_track( $far, strlen( FTYP ) + 8 ) . chpl( $listed ) );
$found   = heard( Test_File::of( $content ) );
check( 255 === count( $found['chapters'] ) && $listed[0][1] === $found['chapters'][0]['title'], 'a track too dear to read leaves the list of 255: ' . count( $found['chapters'] ) );

$found = heard( Test_File::of( FTYP . box( 'moov', chpl( array( array( 0.0, "A\x01\nB" ), array( 9.0, str_repeat( 'x', 200 ) ), array( 4.0, 'back' ), array( 10.0, "bad \xff byte" ) ) ) ) ) );
check( array( 'A B', str_repeat( 'x', 200 ), 'bad ? byte' ) === titles( $found ), 'Titles are cleaned, and a start that goes backwards is dropped: ' . json_encode( titles( $found ) ) );

// --- MP3 ---------------------------------------------------------------

function syncsafe( int $n ): string { return chr( ( $n >> 21 ) & 127 ) . chr( ( $n >> 14 ) & 127 ) . chr( ( $n >> 7 ) & 127 ) . chr( $n & 127 ); }
function frame( int $version, string $id, string $body, int $format = 0 ): string {
	return $id . ( 4 === $version ? syncsafe( strlen( $body ) ) : pack( 'N', strlen( $body ) ) ) . "\0" . chr( $format ) . $body;
}
function chap( int $version, int $ms, string $subframes ): string {
	return frame( $version, 'CHAP', "c{$ms}\0" . pack( 'N4', $ms, $ms + 1, 0xffffffff, 0xffffffff ) . $subframes );
}
function id3( int $version, string $body, int $flags = 0 ): string {
	return 'ID3' . chr( $version ) . "\0" . chr( $flags ) . syncsafe( strlen( $body ) ) . $body;
}
function tit2( int $version, int $encoding, string $title ): string {
	$text = match ( $encoding ) {
		0 => mb_convert_encoding( $title, 'ISO-8859-1', 'UTF-8' ),
		1 => "\xff\xfe" . mb_convert_encoding( $title, 'UTF-16LE', 'UTF-8' ),
		2 => mb_convert_encoding( $title, 'UTF-16BE', 'UTF-8' ),
		default => $title,
	};
	return frame( $version, 'TIT2', chr( $encoding ) . $text . ( 1 === $encoding || 2 === $encoding ? "\0\0" : "\0" ) );
}
/** A first MPEG frame whose Xing header counts the frames. */
function xing( int $frames ): string {
	return "\xff\xfb\x90\x00" . str_repeat( "\0", 32 ) . 'Xing' . pack( 'NN', 1, $frames ) . str_repeat( "\0", 100 );
}

foreach ( array( 3, 4 ) as $version ) {
	$frames = '';
	foreach ( array( 'é latin', 'ü utf-16', 'ż big-endian', 'ś utf-8' ) as $encoding => $title ) {
		$frames = chap( $version, $encoding * 1000, tit2( $version, $encoding, $title ) ) . $frames;
	}
	$found = heard( Test_File::of( id3( $version, $frames . frame( $version, 'CTOC', "toc\0\x03\x00" ) . str_repeat( "\0", 50 ) ) . xing( 1000 ) ), 'mp3' );
	check( array( 'é latin', 'ü utf-16', 'ż big-endian', 'ś utf-8' ) === titles( $found ) && array( 0.0, 1.0, 2.0, 3.0 ) === starts( $found ), "ID3v2.{$version}, four encodings: " . json_encode( $found ) );
	check( round( 1000 * 1152 / 44100, 3 ) === $found['duration'], "Duration from the Xing header, 2.{$version}." );

	// A picture of 3 MB before the chapters, and one inside one.
	$picture  = 3000000;
	$inside   = frame( $version, 'APIC', str_repeat( 'p', 100000 ) ) . tit2( $version, 3, 'After the picture' );
	$tail     = chap( $version, 5000, $inside ) . frame( $version, 'TLEN', "\0" . '90000' );
	$apic     = 'APIC' . ( 4 === $version ? syncsafe( $picture ) : pack( 'N', $picture ) ) . "\0\0";
	$header   = 'ID3' . chr( $version ) . "\0\0" . syncsafe( 10 + $picture + strlen( $tail ) );
	$size     = 10 + 10 + $picture + strlen( $tail );
	$file     = new Test_File( array( 0 => $header . $apic, 20 + $picture => $tail ), $size );
	$found    = heard( $file, 'mp3' );
	check( array( 'After the picture' ) === titles( $found ) && 90.0 === $found['duration'], "Pictures are skipped, 2.{$version}: " . json_encode( $found ) );
	check( $file->asked < 100000, "and not read: {$file->asked} bytes." );
}

// A piece cut from a longer file keeps the length of the whole in its tag. What sounds decides.
$frames = str_repeat( "\xff\xfb\x90\x00" . str_repeat( "\0", 413 ), 1000 );
foreach ( array( '600000' => false, '26500' => true, '0' => false ) as $stated => $holds ) {
	$found = heard( Test_File::of( id3( 4, frame( 4, 'TLEN', "\0" . $stated ) ) . $frames ), 'mp3' );
	check( $holds ? 26.5 === $found['duration'] : abs( $found['duration'] - 26.1 ) < 0.1, "A tag that says {$stated} ms: " . json_encode( $found ) );
}
check( round( 1000 * 1152 / 44100, 3 ) === heard( Test_File::of( id3( 4, frame( 4, 'TLEN', "\0" . '27000' ) ) . xing( 1000 ) ), 'mp3' )['duration'], 'Frames that were counted come first.' );

// A short file with an ID3v1 tag at its end, and bytes that look like a frame once.
$found = heard( Test_File::of( str_repeat( "\xff\xfb\x90\x00" . str_repeat( "\0", 413 ), 20 ) . 'TAG' . str_repeat( "\xff\xfb\x90\x00x", 25 ) ), 'mp3' );
check( abs( $found['duration'] - 0.53 ) < 0.02, 'What lies behind the sound is not measured: ' . json_encode( $found ) );
check( $none === heard( Test_File::of( str_repeat( 'x', 2000 ) . "\xff\xfb\x90\x00" . str_repeat( 'x', 300 ) ), 'mp3' ), 'One header is no sound.' );
check( $none === heard( Test_File::of( "\xff\xfb\x90\x00" . str_repeat( 'x', 413 ) . "\xff\xf3\x90\x00" . str_repeat( 'x', 300 ) ), 'mp3' ), 'Nor are two of different kinds.' );

// Extended headers, both ways of counting them.
$frames = chap( 3, 0, tit2( 3, 3, 'Extended' ) );
check( array( 'Extended' ) === titles( heard( Test_File::of( id3( 3, pack( 'N', 6 ) . str_repeat( "\0", 6 ) . $frames, 0x40 ) ), 'mp3' ) ), 'A 2.3 extended header.' );
$frames = chap( 4, 0, tit2( 4, 3, 'Extended' ) );
check( array( 'Extended' ) === titles( heard( Test_File::of( id3( 4, syncsafe( 6 ) . "\x01\x00" . $frames, 0x40 ) ), 'mp3' ) ), 'A 2.4 extended header.' );

// Unsynchronisation. 2.3: of the whole tag. 2.4: of a frame.
$unsync = static fn( string $bytes ): string => str_replace( "\xff", "\xff\x00", $bytes );
$frames = chap( 3, 0, tit2( 3, 1, 'Whole tag' ) );
check( array( 'Whole tag' ) === titles( heard( Test_File::of( id3( 3, $unsync( $frames ), 0x80 ) ), 'mp3' ) ), 'An unsynchronised 2.3 tag.' );
$body   = "c\0" . pack( 'N4', 2000, 3000, 0xffffffff, 0xffffffff ) . tit2( 4, 1, 'One frame' );
$found  = heard( Test_File::of( id3( 4, frame( 4, 'CHAP', $unsync( $body ), 0x02 ) ) ), 'mp3' );
check( array( 'One frame' ) === titles( $found ) && array( 2.0 ) === starts( $found ), 'An unsynchronised 2.4 frame: ' . json_encode( $found ) );
// A writer that puts a plain size in a 2.4 tag.
$found = heard( Test_File::of( id3( 4, 'PRIV' . pack( 'N', 200 ) . "\0\0" . str_repeat( 'x', 200 ) . chap( 4, 0, tit2( 4, 3, 'Plain' ) ) ) ), 'mp3' );
check( array( 'Plain' ) === titles( $found ), 'A plain size in a 2.4 tag.' );

$frames = '';
for ( $i = 0; $i < 5000; $i++ ) {
	$frames .= chap( 4, $i * 1000, tit2( 4, 3, "Part {$i}" ) );
}
$file  = Test_File::of( id3( 4, $frames ) );
$found = heard( $file, 'mp3' );
check( 1000 === count( $found['chapters'] ) && $file->reads <= 40, '5,000 ID3 chapters are cut to 1,000.' );
check( 300 === mb_strlen( titles( heard( Test_File::of( id3( 4, chap( 4, 0, tit2( 4, 3, str_repeat( 'ł', 900 ) ) ) ) ), 'mp3' ) )[0] ), 'A title is cut to 300 characters.' );

foreach ( array(
	'a tag longer than the file' => 'ID3' . "\4\0\0" . syncsafe( 5000 ) . 'CHAP',
	'a frame longer than the tag' => id3( 4, 'CHAP' . syncsafe( 900 ) . "\0\0abc" ),
	'a chapter cut short'         => id3( 4, frame( 4, 'CHAP', "c\0\0\0" ) ),
	'no tag'                      => str_repeat( 'x', 100 ),
	'noise'                       => 'ID3' . random_bytes( 3000 ),
) as $what => $content ) {
	check( $none === heard( Test_File::of( $content ), 'mp3' ), "No chapters for {$what}." );
}
check( round( 100 * 1152 / 44100, 3 ) === heard( Test_File::of( xing( 100 ) ), 'mp3' )['duration'], 'Xing without any tag.' );

// --- Storage and memory ------------------------------------------------

foreach ( array( 'refuses', 'throws', 'short' ) as $fault ) {
	$file = Test_File::of( $good, $fault );
	check( $none === heard( $file, 'm4b', $fault ) && $file->closed, "A storage that {$fault} gives no chapters." );
	check( Free_Library_Audio_Chapters::FAILED_TTL === end( $GLOBALS['transients'] )[1], "and is asked again in ten minutes ({$fault})." );
}
check( $none === heard( new WP_Error( 'library_file_missing' ), 'm4b', 'gone' ) && 600 === end( $GLOBALS['transients'] )[1], 'So is a file that would not open.' );

$first  = heard( Test_File::of( $good ), 'm4b', 'same' );
$second = Test_File::of( $good );
check( $first === heard( $second, 'm4b', 'same' ) && 0 === $second->reads, 'The same bytes are read once.' );
check( $first !== heard( Test_File::of( FTYP ), 'm4b', 'changed' ), 'Other bytes are read anew.' );
foreach ( array( 'wav', 'flac' ) as $type ) {
	$file = Test_File::of( $good );
	check( $none === heard( $file, $type ) && 0 === $file->reads, "{$type}: nothing is read." );
}

// --- A real file, made by ffmpeg, read through a real handle -----------

$real = __DIR__ . '/fixtures/audio/three-chapters.m4b';
foreach ( array( 'its chapter list', 'its chapter track' ) as $from ) {
	$content = (string) file_get_contents( $real );
	if ( 'its chapter track' === $from ) {
		$content = str_replace( 'chpl', 'free', $content );
	}
	$handle = fopen( 'php://temp', 'w+b' );
	fwrite( $handle, $content );
	$found = heard( new Free_Library_Open_Handle( $handle, strlen( $content ) ) );
	check( array( 'Opening', 'Second, część druga', 'Close' ) === titles( $found ) && array( 0.0, 1.0, 2.5 ) === starts( $found ), "ffmpeg's file, from {$from}: " . json_encode( $found ) );
	check( abs( $found['duration'] - 4 ) < 0.2, 'Its duration: ' . $found['duration'] );
}

foreach ( array( 'mp3', 'opus' ) as $type ) {
	$found = heard( Test_File::of( (string) file_get_contents( __DIR__ . "/fixtures/audio/tagged.{$type}" ) ), $type );
	check( array( 'One', 'Część druga' ) === titles( $found ) && abs( $found['duration'] - 3 ) < 0.2, "The chapters that ffmpeg wrote into the {$type}: " . json_encode( $found ) );
}

echo "Audio chapters: {$assertions} checks passed.\n";

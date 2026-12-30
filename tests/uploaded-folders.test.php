<?php
/**
 * Contract of folders that are uploaded from somebody's computer (ADR-0233). The file system is real, WordPress is a stand-in.
 */

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );

$base = sys_get_temp_dir() . '/uploaded-folders-' . bin2hex( random_bytes( 6 ) );
mkdir( $base );
register_shutdown_function( static fn() => exec( 'rm -rf ' . escapeshellarg( $base ) ) );

final class Free_Library_Local_Storage {
	public static string $base  = '';
	public static bool $refuses = false;
	public function __construct( bool $hooks = true ) {}
	public function protected_folder( string $name, bool $create ): ?string {
		$path = self::$base;
		foreach ( explode( '/', $name ) as $level ) {
			$path .= '/' . $level;
			if ( self::$refuses || is_link( $path ) || ( ! is_dir( $path ) && ( ! $create || file_exists( $path ) || ! mkdir( $path, 0700 ) ) ) ) {
				return null;
			}
		}
		return $path . '/';
	}
}
Free_Library_Local_Storage::$base = $base;
$GLOBALS['server']                = 0;
function wp_json_encode( $value ) { return json_encode( $value ); }
function wp_delete_file( string $path ): void { is_file( $path ) || is_link( $path ) ? unlink( $path ) : null; }
function wp_max_upload_size(): int { return $GLOBALS['server']; }
$GLOBALS['blog'] = 0;
function is_multisite(): bool { return $GLOBALS['blog'] > 0; }
function get_current_blog_id(): int { return max( 1, $GLOBALS['blog'] ); }

/** What one window calls itself, and another. */
const SENDER = '00112233445566778899aabbccddeeff';
const SECOND = 'ffeeddccbbaa99887766554433221100';

require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-uploaded-folders.php';

$checks = 0;
function folder_check( bool $true, string $what, mixed $said = null ): void {
	++$GLOBALS['checks'];
	if ( ! $true ) {
		fwrite( STDERR, "FAIL: {$what}" . ( null === $said ? '' : ': ' . json_encode( $said ) ) . "\n" );
		exit( 1 );
	}
}
$code = static fn( array $said ): string => $said['code'] ?? $said['state'];

$folders = new Free_Library_Uploaded_Folders();
folder_check( null === $folders->root() && ! is_dir( $base . '/uploaded-folders' ), 'nothing is made before the first folder comes' );
$folders->sweep( array() );

foreach ( array( array( 0, 1, 1 ), array( 7, 0, 1 ), array( 7, 1, 0 ), array( 7, Free_Library_Uploaded_Folders::MAXIMUM_FILES + 1, 1 ) ) as $wrong ) {
	folder_check( 'upload_empty' === $code( $folders->make( ...$wrong ) ), 'an upload of nothing, or of too much, is refused', $wrong );
}
folder_check( 'upload_no_room' === $code( $folders->make( 7, 1, PHP_INT_MAX - Free_Library_Uploaded_Folders::SPARE_BYTES ) ), 'what does not fit is refused before it is sent' );
Free_Library_Local_Storage::$refuses = true;
folder_check( 'upload_no_folder' === $code( $folders->make( 7, 1, 1 ) ), 'without a private folder there is no upload' );
Free_Library_Local_Storage::$refuses = false;

$made = $folders->make( 7, 3, 30 );
$id   = $made['id'];
$root = $folders->root();
folder_check( 'ok' === $made['state'] && 1 === preg_match( '/\A[0-9a-f]{32}\z/', $id ) && is_dir( "{$root}/{$id}" ), 'a folder of its own is made', $made );
folder_check( array( 'user' => 7, 'files' => 3, 'bytes' => 30, 'open' => true ) === $folders->note( $id ) && array() === $folders->files( $id ), 'and it is known who sends what' );
folder_check( $id === Free_Library_Uploaded_Folders::of( array( 'mount_alias' => 'carlina-uploaded-folders', 'folder' => $id ) ), 'a source that reads it is known by its settings' );
foreach ( array( null, array(), array( 'mount_alias' => 'library', 'folder' => $id ), array( 'mount_alias' => 'carlina-uploaded-folders' ), array( 'mount_alias' => 'carlina-uploaded-folders', 'folder' => '../x' ) ) as $other ) {
	folder_check( null === Free_Library_Uploaded_Folders::of( $other ), 'and no other source is one of these', $other );
}
folder_check( $folders->may_be_one( $id ) && ! $folders->may_be_one( SECOND ) && ! $folders->may_be_one( 'Music' ) && ! $folders->may_be_one( '' ) && ! $folders->may_be_one( '..' ), 'its name is enough to know it' );
Free_Library_Local_Storage::$refuses = true;
folder_check( $folders->may_be_one( SECOND ) && ! $folders->may_be_one( 'Music' ), 'and without the private folder it may be one' );
Free_Library_Local_Storage::$refuses = false;
folder_check( ! $folders->close( $id ), 'an empty upload cannot be finished' );

// Names: what a source can name, of formats that a scan makes something of.
foreach ( array( '', '/a.epub', '../a.epub', 'a/../b.epub', 'a//b.epub', 'a\\b.epub', "a\nb.epub", "a\0.epub", 'notes.txt', 'comic.cbz', 'evil.php', 'evil.epub.php', '.htaccess', 'epub', str_repeat( 'a', 256 ) . '.epub', "bad\xff.epub" ) as $name ) {
	folder_check( 'upload_name' === $code( $folders->take( $id, $name, 3, 0, 'abc', SENDER ) ), 'this name is refused', bin2hex( $name ) );
}
foreach ( array( array( 0, 0, '' ), array( 3, 0, '' ), array( 3, 1, 'abc' ), array( 3, -1, 'abc' ), array( 2, 0, 'abc' ) ) as list( $size, $from, $bytes ) ) {
	folder_check( 'upload_piece' === $code( $folders->take( $id, 'a.epub', $size, $from, $bytes, SENDER ) ), 'a piece that does not fit its file is refused', array( $size, $from, $bytes ) );
}
foreach ( array( '', '../../x', 'ABCDEF0123456789', str_repeat( 'a', 65 ) ) as $odd ) {
	folder_check( 'upload_piece' === $code( $folders->take( $id, 'a.epub', 3, 0, 'abc', $odd ) ), 'nor is one from who does not say who they are', $odd );
}
folder_check( array() === $folders->files( $id ), 'and none of it is kept' );
folder_check( 'upload_closed' === $code( $folders->take( str_repeat( 'a', 32 ), 'a.epub', 3, 0, 'abc', SENDER ) ) && 'upload_closed' === $code( $folders->take( '../../etc', 'a.epub', 3, 0, 'abc', SENDER ) ), 'there is no taking into a folder that is not there' );

// Whole files and pieces.
$whole = array( 'state' => 'ok', 'received' => 3, 'complete' => true );
folder_check( $whole === $folders->take( $id, 'One.epub', 3, 0, 'one', SENDER ), 'a whole file comes at once' );
folder_check( $whole === $folders->take( $id, 'One.epub', 3, 0, 'one', SENDER ), 'and again, when the answer was lost' );
$path = 'Örtlich/Reihe 1/Zwei Bände.PDF';
folder_check( array( 'state' => 'ok', 'received' => 4, 'complete' => false ) === $folders->take( $id, $path, 10, 0, '0123', SENDER ), 'a large one comes in pieces' );
folder_check( array( 'One.epub' => 3 ) === $folders->files( $id ) && ! is_dir( "{$root}/{$id}/Örtlich" ), 'half a file is not in the folder' );
folder_check( array( 'state' => 'ok', 'received' => 4, 'complete' => false ) === $folders->take( $id, $path, 10, 6, '6789', SENDER ), 'a piece that leaves a gap is not taken, and the answer says where to go on' );
folder_check( array( 'state' => 'ok', 'received' => 6, 'complete' => false ) === $folders->take( $id, $path, 10, 2, '2345', SENDER ), 'one that overlaps goes on where it says' );
$holds = fopen( glob( "{$root}/{$id}.parts/*.part" )[0], 'r+b' );
flock( $holds, LOCK_EX );
folder_check( 'upload_busy' === $code( $folders->take( $id, $path, 10, 6, '6789', SENDER ) ), 'two requests do not write into one file at once' );
fclose( $holds );
folder_check( array( 'state' => 'ok', 'received' => 10, 'complete' => true ) === $folders->take( $id, $path, 10, 6, '6789', SENDER ), 'the last piece makes it whole' );
folder_check( '0123456789' === file_get_contents( "{$root}/{$id}/{$path}" ) && 0600 === ( fileperms( "{$root}/{$id}/{$path}" ) & 0777 ), 'with every byte, for the server alone' );
$there = $folders->files( $id );
ksort( $there );
folder_check( array( 'One.epub' => 3, $path => 10 ) === $there, 'the list says what is there', $there );
folder_check( 'upload_name' === $code( $folders->take( $id, 'One.epub/two.epub', 3, 0, 'two', SENDER ) ), 'a file cannot be a folder' );
mkdir( "{$root}/{$id}/shelf.epub" );
folder_check( 'upload_name' === $code( $folders->take( $id, 'shelf.epub', 3, 0, 'two', SENDER ) ), 'nor a folder a file' );
rmdir( "{$root}/{$id}/shelf.epub" );

// Two windows that send another file under one name: each file is whole, and neither has bytes of the other.
folder_check( array( 'state' => 'ok', 'received' => 4, 'complete' => false ) === $folders->take( $id, 'Twice.epub', 8, 0, 'aaaa', SENDER ), 'one window begins' );
folder_check( array( 'state' => 'ok', 'received' => 4, 'complete' => false ) === $folders->take( $id, 'Twice.epub', 8, 0, 'bbbb', SECOND ), 'another begins the same name' );
folder_check( array( 'state' => 'ok', 'received' => 8, 'complete' => true ) === $folders->take( $id, 'Twice.epub', 8, 4, 'AAAA', SENDER ) && 'aaaaAAAA' === file_get_contents( "{$root}/{$id}/Twice.epub" ), 'the first is whole as it was sent' );
folder_check( true === $folders->take( $id, 'Twice.epub', 8, 4, 'BBBB', SECOND )['complete'] && 'aaaaAAAA' === file_get_contents( "{$root}/{$id}/Twice.epub" ), 'and the second changes nothing in it' );
unlink( "{$root}/{$id}/Twice.epub" );

// The way out of the folder over a link.
symlink( $base, "{$root}/{$id}/out" );
folder_check( 'upload_name' === $code( $folders->take( $id, 'out/x.epub', 3, 0, 'abc', SENDER ) ) && ! file_exists( "{$base}/x.epub" ), 'a link leads nowhere' );
file_put_contents( "{$base}/theirs.epub", 'theirs' );
$folders->let_go( "{$id}/out/theirs.epub" );
folder_check( is_file( "{$base}/theirs.epub" ), 'neither for deleting' );
unlink( "{$root}/{$id}/out" );

// The end of it.
folder_check( $folders->close( $id ) && false === $folders->note( $id )['open'] && ! is_dir( "{$root}/{$id}.parts" ), 'an upload is finished, and its pieces go' );
folder_check( 'upload_closed' === $code( $folders->take( $id, 'Three.epub', 3, 0, 'abc', SENDER ) ), 'and nothing more is taken' );

// What the Library has made its own goes, with the folders it leaves empty.
foreach ( array( '', $id, "{$id}/", "{$id}/../{$id}/One.epub", 'x/One.epub', "{$id}/Nothing.epub", "{$id}/Örtlich" ) as $wrong ) {
	$folders->let_go( $wrong );
}
folder_check( 2 === count( $folders->files( $id ) ), 'only a file that is named goes' );
$folders->let_go( "{$id}/{$path}" );
folder_check( array( 'One.epub' => 3 ) === $folders->files( $id ) && ! is_dir( "{$root}/{$id}/Örtlich" ), 'a copied file goes with its folders' );
$folders->let_go( "{$id}/One.epub" );
folder_check( array() === $folders->files( $id ) && is_dir( "{$root}/{$id}" ), 'the folder of the source stays' );

// Leftovers.
$kept = $folders->make( 7, 1, 1 )['id'];
$new  = $folders->make( 7, 1, 1 )['id'];
$folders->take( $kept, 'a/b.epub', 3, 0, 'abc', SENDER );
foreach ( array( $id, $kept ) as $old ) {
	touch( "{$root}/{$old}", time() - 2 * 86400 );
	touch( "{$root}/{$old}.json", time() - 2 * 86400 );
}
$folders->sweep( array( $kept ) );
folder_check( ! is_dir( "{$root}/{$id}" ) && ! is_file( "{$root}/{$id}.json" ), 'an old folder that no source reads is deleted' );
folder_check( array( 'a/b.epub' => 3 ) === $folders->files( $kept ) && array() === $folders->files( $new ), 'one that is read stays, and so does a new one' );
symlink( $base, "{$root}/{$kept}/out" );
$folders->remove( $kept );
folder_check( null === $folders->files( $kept ) && is_file( "{$base}/theirs.epub" ), 'a folder is deleted with what is in it, and not what a link leads to' );
$folders->remove( '..' );
folder_check( is_dir( $root ), 'and nothing else is' );

// The sites of a network share the private folder. None clears up after another.
$GLOBALS['blog'] = 2;
$theirs          = $folders->make( 7, 1, 1 )['id'];
$folders->take( $theirs, 'a.epub', 3, 0, 'abc', SENDER );
$place = $folders->root();
folder_check( $root . '/2' === $place, 'each site has a root of its own', $place );
foreach ( array( '', '.json' ) as $end ) {
	touch( "{$place}/{$theirs}{$end}", time() - 2 * 86400 );
}
foreach ( array( 3, 0 ) as $blog ) {
	$GLOBALS['blog'] = $blog;
	$folders->sweep( array() );
	folder_check( null === $folders->files( $theirs ) && is_file( "{$place}/{$theirs}/a.epub" ), 'what another site has uploaded is neither seen nor deleted' );
}
$GLOBALS['blog'] = 2;
$folders->sweep( array() );
folder_check( ! is_dir( "{$place}/{$theirs}" ), 'its own site does' );
$GLOBALS['blog'] = 0;

$GLOBALS['server'] = 1000;
folder_check( 1000 === Free_Library_Uploaded_Folders::piece_bytes(), 'a piece is no larger than the server takes' );
$GLOBALS['server'] = PHP_INT_MAX;
folder_check( Free_Library_Uploaded_Folders::PIECE_BYTES === Free_Library_Uploaded_Folders::piece_bytes(), 'nor than fits into memory' );

echo "Uploaded folders: {$checks} assertions passed.\n";

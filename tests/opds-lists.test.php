<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Standalone contract on the feed test's doubles.
/**
 * The reading-app feed's authors, topics, collections, shelf and covers.
 *
 * @package FreeLibraryTests
 */

declare( strict_types=1 );

$GLOBALS['opds_fixture_only'] = true;
require_once __DIR__ . '/opds-feed.test.php';
unset( $GLOBALS['opds_fixture_only'] );

/**
 * As WP_Image_Editor behaves, over GD: a resize that would not shrink the
 * picture is an error, and the saved file's type is reported.
 */
final class OPDS_Test_Editor {
	public static int $opened = 0;
	public function __construct( private GdImage $image ) {}
	public function get_size(): array {
		return array(
			'width'  => imagesx( $this->image ),
			'height' => imagesy( $this->image ),
		);
	}
	public function resize( $width, $height, $crop = false ) {
		unset( $crop );
		$scale = min( $width / imagesx( $this->image ), $height / imagesy( $this->image ) );
		if ( $scale >= 1 ) {
			return new WP_Error( 'error_getting_dimensions' );
		}
		$this->image = imagescale( $this->image, (int) round( imagesx( $this->image ) * $scale ), (int) round( imagesy( $this->image ) * $scale ) );
		return true;
	}
	public function set_quality( $quality ) {
		unset( $quality );
		return true;
	}
	public function save( $path, $mime ) {
		imagejpeg( $this->image, $path );
		return array(
			'path'      => $path,
			'mime-type' => $mime,
		);
	}
}
function wp_get_image_editor( $path ) {
	++OPDS_Test_Editor::$opened;
	return new OPDS_Test_Editor( imagecreatefromwebp( $path ) );
}
function add_filter( $hook, $callback, $priority = 10 ) { unset( $hook, $callback, $priority ); }
function remove_filter( $hook, $callback, $priority = 10 ) { unset( $hook, $callback, $priority ); }
function wp_delete_file( $path ) { unlink( $path ); }

// A real WebP cover, large and small, where derivatives live.
$folder = $GLOBALS['opds']['uploads'] . '/free-library/items/a';
mkdir( $folder, 0700, true );
imagewebp( imagecreatetruecolor( 1600, 800 ), $folder . '/cover-og.webp' );
imagewebp( imagecreatetruecolor( 200, 100 ), $folder . '/cover-thumb.webp' );
register_shutdown_function(
	static function (): void {
		$files = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $GLOBALS['opds']['uploads'], FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
		foreach ( $files as $file ) {
			$file->isDir() ? rmdir( $file->getPathname() ) : unlink( $file->getPathname() );
		}
		rmdir( $GLOBALS['opds']['uploads'] );
	}
);
$pictures = $GLOBALS['opds']['uploads'] . '/free-library/reading-app-covers';
function opds_pictures(): array {
	return glob( $GLOBALS['opds']['uploads'] . '/free-library/reading-app-covers/*.jpg' );
}
$covers = array(
	'og_image_path'  => 'free-library/items/a/cover-og.webp',
	'thumbnail_path' => 'free-library/items/a/cover-thumb.webp',
);

$GLOBALS['opds']['works']   = array(
	opds_work( 1, 'Alpha', array( 'author_ids' => array( 1 ), 'term_ids' => array( 11 ) ), $covers ),
	opds_work( 2, 'Beta', array( 'author_ids' => array( 1, 2 ), 'term_ids' => array( 10 ) ) ),
	opds_work( 3, 'Gamma', array( 'author_ids' => array( 3 ), 'term_ids' => array( 20 ) ), $covers + array( 'access_level' => 'members_only' ) ),
	opds_work( 4, 'Delta', array( 'author_ids' => array( 4 ), 'term_ids' => array( 30 ) ), $covers + array( 'status' => 'draft' ) ),
	opds_work( 5, 'Epsilon', array( 'author_ids' => array( 2 ), 'term_ids' => array( 41 ) ) ),
	opds_work(
		6,
		'Course reader',
		array(),
		$covers + array(
			'lms_mode'   => 1,
			'extra_data' => '{"lms_course_id":8,"lms_sync_mode":"owned"}',
		)
	),
);
$GLOBALS['opds']['authors'] = array(
	1 => 'Ada &amp; Co',
	2 => 'Bert',
	3 => 'Cleo',
	4 => 'Dan',
);
$term = static fn( int $id, string $name, int $parent_id = 0 ): array => array(
	'id'     => $id,
	'name'   => $name,
	'parent' => $parent_id,
);
$GLOBALS['opds']['terms']       = array( $term( 20, 'Closed' ), $term( 11, 'Disarmament', 10 ), $term( 30, 'Empty' ), $term( 40, 'Parent' ), $term( 41, 'Child', 40 ), $term( 10, 'Peace' ) );
$collection                     = static fn( int $id, string $title, array $holds, array $change = array() ): object => (object) ( $change + array(
	'id'           => $id,
	'title'        => $title,
	'holds'        => $holds,
	'parent_id'    => 0,
	'author_id'    => 9,
	'visibility'   => 'public',
	'display_mode' => 'items',
) );
$GLOBALS['opds']['collections'] = array(
	$collection( 1, 'Open', array( 1 ) ),
	$collection( 2, 'Inside', array( 5 ), array( 'parent_id' => 1 ) ),
	$collection( 3, 'Someone else\'s', array( 2 ), array( 'visibility' => 'private' ) ),
	$collection( 4, 'Mine', array( 1, 2, 5 ), array( 'visibility' => 'private', 'author_id' => 2 ) ),
	$collection( 5, 'Nothing', array( 4 ) ),
	$collection( 6, 'Shelves', array( 2 ), array( 'display_mode' => 'subcollections' ) ),
	$collection( 7, 'One shelf', array( 1 ), array( 'parent_id' => 6 ) ),
	$collection( 8, 'Closed group', array( 1 ), array( 'closed' => true ) ),
);
$GLOBALS['opds']['saved']       = array(
	2 => array( 1, 4, 5, 999 ),
	9 => array( 2 ),
);

function opds_titles( string $path ): array {
	return opds_values( opds_xml( opds_get( $path ) ), '/a:feed/a:entry/a:title' );
}
function opds_status( string $path ): ?int {
	return opds_get( $path )['status'] ?? null;
}
opds_member();

// Root.
opds_assert( array( 'New', 'My books', 'Authors', 'Topics', 'Collections', 'All titles' ) === opds_titles( '' ), 'the root keeps its order' );
opds_assert( array( 'New', 'Authors', 'Topics', 'Collections', 'All titles' ) === opds_titles( 'public' ), 'a visitor has no shelf' );
opds_assert( 404 === opds_status( 'public/shelf' ), 'no shelf in the public tree' );

// Authors.
opds_member();
opds_assert( array( 'Ada & Co', 'Bert', 'Cleo' ) === opds_titles( 'authors' ), 'authors with something to list' );
opds_assert( array( 'Ada & Co', 'Bert' ) === opds_titles( 'public/authors' ), 'an author of members-only works is not public' );
opds_assert( 404 === opds_status( 'public/authors/3' ), 'nor is that author\'s feed' );
opds_member();
opds_assert( array( 'Gamma' ) === opds_titles( 'authors/3' ) && 404 === opds_status( 'authors/4' ), 'a member sees it; a draft\'s author is nobody' );
$xpath = opds_xml( opds_get( 'authors/1' ) );
opds_assert( array( $base . 'authors' ) === opds_values( $xpath, '/a:feed/a:link[@rel="up"]/@href' ) && array( 'Ada & Co' ) === opds_values( $xpath, '/a:feed/a:title' ), 'an author feed is named and leads back' );
opds_assert( str_contains( opds_get( 'authors' )['headers']['Content-Type'], 'kind=navigation' ) && str_contains( opds_get( 'authors/1' )['headers']['Content-Type'], 'kind=acquisition' ), 'feed types' );

$many = $GLOBALS['opds']['authors'];
for ( $id = 100; $id < 131; $id++ ) {
	$GLOBALS['opds']['authors'][ $id ]   = 'Writer ' . $id;
	$GLOBALS['opds']['works'][0]['data']['author_ids'][] = $id;
}
$xpath = opds_xml( opds_get( 'authors', array( 'page' => '2' ) ) );
opds_assert( 4 === $xpath->query( '/a:feed/a:entry' )->length, 'thirty authors a page' );
opds_assert( array( $base . 'authors' ) === opds_values( $xpath, '/a:feed/a:link[@rel="previous"]/@href' ) && array() === opds_values( $xpath, '/a:feed/a:link[@rel="next"]/@href' ), 'author paging' );
opds_assert( array( $base . 'authors?page=2' ) === opds_values( opds_xml( opds_get( 'authors' ) ), '/a:feed/a:link[@rel="next"]/@href' ), 'first page leads on' );
$GLOBALS['opds']['authors']                        = $many;
$GLOBALS['opds']['works'][0]['data']['author_ids'] = array( 1 );

// Topics.
opds_assert( array( 'Closed', 'Parent', 'Peace' ) === opds_titles( 'topics' ), 'top topics with works, and no empty one' );
opds_assert( array( 'Parent', 'Peace' ) === opds_titles( 'public/topics' ) && 404 === opds_status( 'public/topics/20' ), 'a topic of members-only works is not public' );
opds_member();
opds_assert( array( 'Works in this topic', 'Disarmament' ) === opds_titles( 'topics/10' ), 'sub-topics inside their parent' );
opds_assert( array( 'Beta' ) === opds_titles( 'topics/10/works' ), 'the parent\'s own works, as the website filters' );
$xpath = opds_xml( opds_get( 'topics/11' ) );
opds_assert( array( 'Alpha' ) === opds_values( $xpath, '/a:feed/a:entry/a:title' ) && array( $base . 'topics/10' ) === opds_values( $xpath, '/a:feed/a:link[@rel="up"]/@href' ), 'a leaf lists and leads back to its parent' );
opds_assert( array( 'Child' ) === opds_titles( 'topics/40' ) && 404 === opds_status( 'topics/40/works' ) && 404 === opds_status( 'topics/30' ), 'no works of its own, and empty topics' );

// Collections.
opds_assert( array( 'Open', 'Mine', 'Shelves' ) === opds_titles( 'collections' ), 'collections this person is shown, that hold something' );
opds_assert( array( 'Open', 'Shelves' ) === opds_titles( 'public/collections' ) && 404 === opds_status( 'public/collections/4' ), 'a private collection is not public' );
opds_member();
opds_assert( 404 === opds_status( 'collections/3' ) && 404 === opds_status( 'collections/5' ) && 404 === opds_status( 'collections/8' ), 'another person\'s, an empty and a closed collection' );
opds_assert( array( 'Works in this collection', 'Inside' ) === opds_titles( 'collections/1' ), 'subcollections inside' );
opds_assert( array( 'Epsilon', 'Alpha' ) === opds_titles( 'collections/1/works' ), 'as the website flattens it, newest first' );
opds_assert( array( 'Beta' ) === opds_titles( 'collections/6/works' ) && array( 'Works in this collection', 'One shelf' ) === opds_titles( 'collections/6' ), 'a collection shown as subcollections keeps to its own works' );
opds_assert( array( 'Epsilon', 'Beta', 'Alpha' ) === opds_titles( 'collections/4' ), 'the collection\'s own order' );

$works = $GLOBALS['opds']['works'];
for ( $id = 200; $id < 231; $id++ ) {
	$GLOBALS['opds']['works'][]                       = opds_work( $id, 'Work ' . $id );
	$GLOBALS['opds']['collections'][3]->holds[]       = $id;
}
$xpath  = opds_xml( opds_get( 'collections/4' ) );
$titles = opds_values( $xpath, '/a:feed/a:entry/a:title' );
opds_assert( 30 === count( $titles ) && 'Work 230' === $titles[0] && array( $base . 'collections/4?page=2' ) === opds_values( $xpath, '/a:feed/a:link[@rel="next"]/@href' ), 'first page of a long collection' );
$xpath = opds_xml( opds_get( 'collections/4', array( 'page' => '2' ) ) );
opds_assert( array( 'Work 200', 'Epsilon', 'Beta', 'Alpha' ) === opds_values( $xpath, '/a:feed/a:entry/a:title' ), 'second page' );
$GLOBALS['opds']['works']                   = $works;
$GLOBALS['opds']['collections'][3]->holds   = array( 1, 2, 5 );

// A periodical (50) has no file, its issues have.
$GLOBALS['opds']['works'][]               = opds_work( 51, 'Issue 1', array(), array( 'parent_id' => 50 ) );
$GLOBALS['opds']['works'][]               = opds_work( 52, 'Issue 2', array(), array( 'parent_id' => 50 ) );
$GLOBALS['opds']['works'][]               = opds_work( 53, 'Chapter', array(), array( 'parent_id' => 2 ) );
$GLOBALS['opds']['collections'][3]->holds = array( 50, 1, 2 );
$saved                                    = $GLOBALS['opds']['saved'];
$GLOBALS['opds']['saved'][2]              = array( 1, 50, 2, 52 );
opds_assert( array( 'Issue 1', 'Issue 2', 'Beta', 'Alpha' ) === opds_titles( 'collections/4' ), 'a periodical in a collection stands for its issues, a work with a file for itself' );
opds_assert( array( 'Issue 2', 'Beta', 'Issue 1', 'Alpha' ) === opds_titles( 'shelf' ), 'a saved one too, and no issue twice' );
$GLOBALS['opds']['works']                 = $works;
$GLOBALS['opds']['collections'][3]->holds = array( 1, 2, 5 );
$GLOBALS['opds']['saved']                 = $saved;

// My books.
opds_assert( array( 'Epsilon', 'Alpha' ) === opds_titles( 'shelf' ), 'saved works, last saved first, without drafts and gone ones' );
$GLOBALS['opds']['saved'][2] = array();
opds_assert( ! in_array( 'My books', opds_titles( '' ), true ) && array() === opds_titles( 'shelf' ), 'an empty shelf is left out, and lists nothing of another person' );

// An empty catalogue.
$GLOBALS['opds']['works'] = array();
opds_assert( array() === opds_titles( '' ), 'nothing to list, nothing listed' );
$GLOBALS['opds']['works'] = $works;

// Covers.
$xpath = opds_xml( opds_get( 'all' ) );
$image = '/a:feed/a:entry[a:title="Alpha"]/a:link[starts-with(@rel,"http://opds-spec.org/image")]';
opds_assert( array( $base . 'cover/1', $base . 'cover/1/small' ) === opds_values( $xpath, $image . '/@href' ), 'cover addresses have no image extension' );
opds_assert( array( 'image/jpeg', 'image/jpeg' ) === opds_values( $xpath, $image . '/@type' ), 'covers are JPEG' );
opds_assert( 0 === $xpath->query( '/a:feed/a:entry[a:title="Beta"]/a:link[starts-with(@rel,"http://opds-spec.org/image")]' )->length, 'no cover, no link' );
opds_assert( 0 === OPDS_Test_Editor::$opened, 'a feed makes no pictures' );

$large = opds_get( 'cover/1' );
$size  = getimagesizefromstring( $large['body'] );
opds_assert( 200 === $large['status'] && 'image/jpeg' === $large['headers']['Content-Type'] && 'image/jpeg' === $size['mime'] && 1200 === $size[0] && 600 === $size[1], 'a WebP cover arrives as a JPEG of 1,200' );
$size = getimagesizefromstring( opds_get( 'cover/1/small' )['body'] );
opds_assert( 200 === $size[0] && 100 === $size[1], 'a picture smaller than 300 is not enlarged' );
$names = array_map( 'basename', opds_pictures() );
opds_assert( 2 === count( $names ) && 2 === count( preg_grep( '/^[0-9a-f]{64}\.jpg$/', $names ) ), 'kept in a folder of their own, under keyed names' );
opds_assert( is_file( $pictures . '/index.php' ) && str_contains( (string) file_get_contents( $pictures . '/.htaccess' ), 'Require all denied' ), 'guarded like the upload folder' );
opds_assert( array( 'cover-og.webp', 'cover-thumb.webp' ) === array_values( array_diff( scandir( $folder ), array( '.', '..' ) ) ), 'nothing beside the source' );
$again = opds_get( 'cover/1', array( 'if_none_match' => $large['headers']['ETag'] ) );
opds_assert( 304 === $again['status'] && 2 === OPDS_Test_Editor::$opened, 'made once, and not sent again' );

// A changed cover gets a new file.
imagewebp( imagecreatetruecolor( 800, 800 ), $folder . '/cover-og.webp' );
touch( $folder . '/cover-og.webp', time() + 10 );
clearstatcache();
opds_assert( 800 === getimagesizefromstring( opds_get( 'cover/1' )['body'] )[0] && 3 === count( opds_pictures() ), 'a changed cover is converted again, under another name' );
opds_assert( '' === opds_get( 'cover/1', array(), 'HEAD' )['body'], 'HEAD' );

// The work was public and is made private: the picture is only behind the rights check.
opds_member();
opds_assert( 200 === opds_status( 'public/cover/1' ), 'public while the work is' );
$GLOBALS['opds']['works'][0]['row']->access_level = 'members_only';
opds_member();
opds_assert( 404 === opds_status( 'public/cover/1' ) && 200 === opds_status( 'cover/1' ), 'private with the work' );
$source  = 'free-library/items/a/cover-og.webp';
$cover   = implode( '|', array( $source, filemtime( $folder . '/cover-og.webp' ), filesize( $folder . '/cover-og.webp' ), 1200 ) );
$guesses = array( 'cover-og-opds-1200.jpg', '1.jpg', md5( $source ) . '.jpg', hash( 'sha256', $cover ) . '.jpg' );
opds_assert( array() === array_intersect( $guesses, array_map( 'basename', opds_pictures() ) ), 'no name can be worked out from the work' );
opds_assert( is_file( $pictures . '/' . hash_hmac( 'sha256', $cover, wp_salt( 'auth' ) ) . '.jpg' ), 'the name needs the site\'s secret' );
$GLOBALS['opds']['works'][0]['row']->access_level = 'public';

// Expiry: serving a picture counts as use.
$old = time() - 40 * DAY_IN_SECONDS;
array_map( static fn( $file ) => touch( $file, $old ), opds_pictures() );
clearstatcache();
opds_member();
opds_get( 'cover/1' );
clearstatcache();
Free_Library_OPDS_Cover::sweep();
opds_assert( 1 === count( opds_pictures() ) && filemtime( opds_pictures()[0] ) > time() - DAY_IN_SECONDS, 'unused pictures go, the served one stays' );
for ( $i = 0; $i < 510; $i++ ) {
	touch( $pictures . '/old' . $i . '.jpg', $old );
}
clearstatcache();
Free_Library_OPDS_Cover::sweep();
opds_assert( 11 === count( opds_pictures() ), 'a run deletes at most 500' );

// Switched off.
$GLOBALS['opds']['enabled'] = false;
for ( $i = 0; $i < 510; $i++ ) {
	touch( $pictures . '/new' . $i . '.jpg' );
}
Free_Library_OPDS_Cover::sweep();
opds_assert( array() === opds_pictures() && is_file( $pictures . '/index.php' ) && is_file( $folder . '/cover-og.webp' ), 'switched off, every picture goes and nothing else' );
$GLOBALS['opds']['enabled'] = true;

// A link in place of the folder leads to somebody else's files.
$foreign = dirname( $folder ) . '/foreign';
mkdir( $foreign );
touch( $foreign . '/holiday.jpg', $old );
rename( $pictures, $pictures . '-real' );
symlink( $foreign, $pictures );
clearstatcache();
Free_Library_OPDS_Cover::sweep();
opds_member();
opds_assert( 404 === opds_status( 'cover/1' ) && array( $foreign . '/holiday.jpg' ) === glob( $foreign . '/*' ), 'nothing is deleted or written through a link' );
unlink( $pictures );
rename( $pictures . '-real', $pictures );
unlink( $foreign . '/holiday.jpg' );
rmdir( $foreign );
clearstatcache();

foreach ( array( 2, 4, 6, 999 ) as $id ) {
	opds_member();
	opds_assert( 404 === opds_status( "cover/{$id}" ), "no cover {$id}: none, a draft, a course, nothing" );
}
opds_member();
opds_assert( 200 === opds_status( 'cover/3' ) && 404 === opds_status( 'public/cover/3' ) && 200 === opds_status( 'public/cover/1' ), 'a members-only cover is for members' );
$GLOBALS['opds']['basic'] = null;
$GLOBALS['opds']['user']  = 1;
opds_assert( 401 === opds_status( 'cover/1' ), 'a session cookie does not open a cover' );

// A collection whose rights cannot be read is an error, not a missing collection.
$first = array_key_first( $GLOBALS['opds']['collections'] );
opds_member();
opds_assert( 200 === opds_status( 'collections' ), 'collections are listed' );
$GLOBALS['opds']['collections'][ $first ]->closed = 'unreadable';
opds_member();
opds_assert( 500 === opds_status( 'collections' ), 'a failed rights lookup is reported' );
unset( $GLOBALS['opds']['collections'][ $first ]->closed );

echo "OPDS lists and covers passed.\n";

<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Standalone contract with its own small doubles.
/**
 * The list of stored files (ADR-0197): the look, its standings, what it leaves alone, and the routes.
 *
 * The classes under test are real, walk a real temporary folder and run their SQL
 * against SQLite in memory; WordPress, Drive and the courses are doubles.
 *
 * @package FreeLibraryTests
 */

declare( strict_types=1 );

require __DIR__ . '/fixtures/stored-files-harness.php';

// ------------------------------------------------------------ The list of Drive folders.

$service = new class() {
	public $files;
	public $asked = array();
	public function __construct() {
		$this->files = $this;
	}
	public function listFiles( $options ) {
		$this->asked[] = $options;
		return new class() {
			public function getFiles() {
				return array(
					new class() {
						public function getId() { return 'abc'; }
						public function getName() { return 'A book.pdf'; }
						public function getMimeType() { return 'application/pdf'; }
						public function getSize() { return '12'; }
						public function getModifiedTime() { return '2026-01-02T03:04:05.000Z'; }
						public function getParents() { return array( 'one' ); }
						public function getPermissionIds() { return array( 'anyoneWithLink' ); }
					},
				);
			}
			public function getNextPageToken() { return 'next-page'; }
		};
	}
};
final class Test_Drive_API extends Free_Library_Google_Drive_API {
	public $service;
	public $connected = true;
	public function is_authorized() { return $this->connected; }
	public function get_client() { return (object) array(); }
	protected function new_drive_service( $client ) { return $this->service; }
}
$api          = ( new ReflectionClass( Test_Drive_API::class ) )->newInstanceWithoutConstructor();
$api->service = $service;
$answer       = $api->list_folder_contents( array( 'one', 'two' ), 'from-here' );
same( "('one' in parents or 'two' in parents) and trashed = false", $service->asked[0]['q'], 'The folders are listed in one query.' );
same( array( 1000, 'from-here' ), array( $service->asked[0]['pageSize'], $service->asked[0]['pageToken'] ), 'A page of a thousand, from where the last ended.' );
same( 'nextPageToken, files(id,name,mimeType,size,modifiedTime,parents,permissionIds,trashed)', $service->asked[0]['fields'], 'Only the fields the list needs.' );
same( array( 'next-page', 'abc', array( 'anyoneWithLink' ) ), array( $answer['next'], $answer['files'][0]['id'], $answer['files'][0]['permissionIds'] ), 'The answer is plain.' );
check( is_wp_error( $api->list_folder_contents( array( "x' or '1" ) ) ) && is_wp_error( $api->list_folder_contents( array() ) ) && 1 === count( $service->asked ), 'A value that is no identifier, or no folder, never reaches Drive.' );
$api->connected = false;
check( is_wp_error( $api->list_folder_contents( array( 'one' ) ) ), 'Not connected, nothing is listed.' );

// ------------------------------------------------------------ Every place, every standing.

$drive = library();
same( 'never', ( new Free_Library_Stored_Files_Look( $drive ) )->pass(), 'Nothing runs before a look is asked for.' );
same( 'never', ( new Free_Library_Stored_Files() )->summary()['look']['state'], 'And the summary says so.' );
look( $drive );
same( array(), problems(), 'Everything could be read.' );
foreach ( array(
	'used present'    => array( 'book.pdf', 'cover.jpg', 'og.webp', 'source.png', 'cover-thumb.webp', 'collage.jpg', 'in text.jpg', 'photo.jpg', 'secret.pdf', 'new.vtt', 'lesson.pdf', 'earlier.vtt', 'portrait.jpg', 'shared', 'adopted', 'attachment', 'linked', 'portrait', 'raw', 'canonical' ),
	// The earlier cover of a trashed version goes with it.
	'trash present'   => array( 'trashed.pdf', 'old-cover.jpg' ),
	'unused present'  => array( 'leaving.pdf', 'staged.pdf', 'orphan.pdf', 'not-ours.jpg', 'old.srt', 'migrated.doc', 'document', 'forgotten', 'native' ),
	'new present'     => array( 'fresh.pdf' ),
	'working present' => array( 'preview.jpg', 'abc.jpg', 'list.zip', 'hash' ),
) as $expected => $names ) {
	foreach ( $names as $name ) {
		same( $expected, stands( $name ), $name );
	}
}
$records = records();
same( array( 'used', 'binned' ), array( $records[ 'google_drive ' . drive_id( 'binned' ) ]['standing'], $records[ 'google_drive ' . drive_id( 'binned' ) ]['state'] ), 'A file in Drive’s own bin is found there.' );
same( 'missing', $records[ 'google_drive ' . drive_id( 'gone' ) ]['state'], 'A file Drive does not know is missing.' );
same( 'missing', $records['media_library 56']['state'], 'So is an attachment that is gone.' );
same( 41, count( $records ), 'Nothing else was recorded: no guard, hidden file, linked folder or Drive folder.' );
same( 'working', $records['server protected-local://copying/5-abc.part']['standing'], 'A copy being received is the Library\'s own working file.' );
same( 'working', $records['server protected-local://sent-files/0a1b.part']['standing'], 'So is a file that an agent has begun to send.' );
same( array( 'file of item 1 version 10' ), $records['server free-library/items/1_book/book.pdf']['uses'], 'A version names its item.' );
same( array( 'course of course 9 version 16' ), $records['server protected-local://items/2_x/lesson.pdf']['uses'], 'A version without an item that a course keeps is the course’s.' );
same( array( 'course of course 0 version 17' ), $records['server protected-local://items/2_x/earlier.vtt']['uses'], 'So is a replaced subtitle of its history.' );
same( array( 'upload of library 0 version 13' ), $records['server free-library/items/2_x/staged.pdf']['uses'], 'An upload nobody has saved is one.' );
same( array( 'leaving of library 0 version 12' ), $records['server free-library/items/2_x/leaving.pdf']['uses'], 'A file asked to be removed is leaving.' );
same( array( 'original of item 2 version 15' ), $records['server protected-local://items/2_x/old.srt']['uses'], 'The original of a converted file is not a use.' );
same( array( 'original of item 2 version 15' ), $records[ 'google_drive ' . drive_id( 'document' ) ]['uses'], 'Nor the uploaded original of a document.' );
same( array( 'subtitle_archive of item 2 version 15' ), $records[ 'google_drive ' . drive_id( 'raw' ) ]['uses'], 'A subtitle archive is a use.' );
same( array( 'course of course 9 version 0', 'cover of item 1 version 0' ), $records['server free-library/items/1_book/og.webp']['uses'], 'A path without its root in a column, and the address of it in a course.' );
same( array( 'other of item 1 version 0' ), $records['server free-library/items/1_book/in text.jpg']['uses'], 'An address inside a longer text.' );
same( array( 'public', 'items/1_book', 'private' ), array( $records['server free-library/items/1_book/book.pdf']['visibility'], $records['server free-library/items/1_book/book.pdf']['folder'], $records['server protected-local://items/2_x/secret.pdf']['visibility'] ), 'Where a server file lies and who may see it.' );
same( array( 'shared', '1_A book', '1001', 'public' ), array_slice( array_values( $records[ 'google_drive ' . drive_id( 'shared' ) ] ), 0, 4 ), 'A Drive file has its folder’s name, size and visibility.' );
same( null, $records[ 'google_drive ' . drive_id( 'native' ) ]['size'], 'A Google document has no size.' );
check( ! array_diff( $drive->listed, array( ROOT_FOLDER, SUB_FOLDER, SUBTITLE_FOLDER, RESOURCE_FOLDER ) ), 'Nothing outside the Library’s folders is listed.' );
sort( $drive->asked );
$asked = array( drive_id( 'adopted' ), drive_id( 'binned' ), drive_id( 'gone' ) );
sort( $asked );
same( $asked, $drive->asked, 'Only the files that no walk saw are asked for by themselves.' );

// ------------------------------------------------------------ Again, and in pieces.

look( $drive );
same( $records, records(), 'A second look changes nothing.' );

$drive = library();
look( $drive, 0 );
$in_pieces = records();
same( $records, $in_pieces, 'A look taken up again after every single step ends the same.' );
look( $drive, 0 );
same( $records, records(), 'And so does the next one.' );

// ------------------------------------------------------------ A storage that fails, and files that come and go.

$public = $GLOBALS['dir'] . '/wp/uploads/free-library/';
unlink( $public . 'items/2_x/orphan.pdf' );
rename( $public . 'items/1_book/book.pdf', $GLOBALS['dir'] . '/book.pdf' );
$drive->fail = true;
unset( $drive->files[ drive_id( 'forgotten' ) ] );
$before = select( "SELECT * FROM wp_free_library_stored_files WHERE storage = 'google_drive' AND is_folder = 0 ORDER BY id" );
look( $drive );
same( array( 'google_drive drive_failed' ), problems(), 'The failure is said.' );
same( $before, select( "SELECT * FROM wp_free_library_stored_files WHERE storage = 'google_drive' AND is_folder = 0 ORDER BY id" ), 'Every Drive row is as it was.' );
same( 'used missing', stands( 'book.pdf' ), 'A file in use that is gone is missing.' );
same( 'no record', stands( 'orphan.pdf' ), 'A file nothing names that is gone is forgotten.' );

$drive->fail = false;
rename( $GLOBALS['dir'] . '/book.pdf', $public . 'items/1_book/book.pdf' );
look( $drive );
same( 'used present', stands( 'book.pdf' ), 'A file that comes back is there again.' );
same( 'gonexxxxxxxxxxxxxxxxxxxx', ( new Free_Library_Stored_Files() )->page( array( 'list' => 'missing', 'place' => 'google_drive', 'q' => '', 'sort' => 'name', 'order' => 'asc', 'page' => 1, 'per_page' => 1 ) )['rows'][0]['name'] ?? '', 'A file never seen is named by its id.' );
same( 'no record', stands( 'forgotten' ), 'Drive read in full, a file that left it is forgotten.' );

// The superuser reads a locked folder all the same.
if ( ! function_exists( 'posix_geteuid' ) || 0 !== posix_geteuid() ) {
	public_file( 'items/4_locked/kept.pdf' );
	look( $drive );
	unlink( $public . 'items/1_book/book.pdf' );
	chmod( $public . 'items/4_locked', 0 );
	look( $drive );
	chmod( $public . 'items/4_locked', 0700 );
	same( array( 'server unreadable' ), problems(), 'An unreadable folder is a problem.' );
	same( 'unused present', stands( 'kept.pdf' ), 'Its files keep what the last look said.' );
	same( 'used present', stands( 'book.pdf' ), 'And nothing on the server is called missing.' );
	public_file( 'items/1_book/book.pdf', 100 );

	$media = $GLOBALS['dir'] . '/wp/uploads/2026';
	chmod( $media, 0 );
	look( $drive );
	chmod( $media, 0700 );
	same( array( 'media_library media_unreadable' ), problems(), 'A folder of the Media Library that may not be opened is a problem.' );
	same( 'used present', stands( 'portrait.jpg' ), 'An attachment in a folder that may not be opened is not called missing.' );
	rename( $media, $media . '-away' );
	look( $drive );
	rename( $media . '-away', $media );
	same( 'used missing', stands( 'portrait.jpg' ), 'One whose folder is gone is.' );
	look( $drive );
}

foreach ( array( 'gone' => false, 'in the bin' => true ) as $how => $binned ) {
	$left        = $drive->files;
	$drive->away = array( ROOT_FOLDER => $binned );
	$drive->files = array_filter( $drive->files, static fn( array $file ) => ! in_array( $file['parent'], array( ROOT_FOLDER, SUB_FOLDER ), true ) );
	look( $drive );
	same( array( 'google_drive drive_folder' ), problems(), "A Drive folder that is {$how} is a problem." );
	same( 'unused present', stands( 'native' ), 'Not an empty one: its files are kept.' );
	$drive->away  = array();
	$drive->files = $left;
	look( $drive );
}
$GLOBALS['options']['free_library_google_drive_folder_id'] = '';
look( $drive );
same( array( 'google_drive drive_folder' ), problems(), 'So is one that is not set any more.' );
same( 'unused present', stands( 'native' ), 'Its files are kept too.' );
$GLOBALS['options']['free_library_google_drive_folder_id'] = ROOT_FOLDER;

$drive->connected = false;
$before           = select( "SELECT COUNT(*) AS files FROM wp_free_library_stored_files WHERE storage = 'google_drive'" );
look( $drive );
same( array( 'google_drive drive_not_connected' ), problems(), 'Drive files in use cannot be checked without Drive.' );
same( $before, select( "SELECT COUNT(*) AS files FROM wp_free_library_stored_files WHERE storage = 'google_drive'" ), 'And none is dropped.' );

rename( $GLOBALS['dir'] . '/private', $GLOBALS['dir'] . '/private-away' );
look( $drive );
rename( $GLOBALS['dir'] . '/private-away', $GLOBALS['dir'] . '/private' );
check( in_array( 'server root_unavailable', problems(), true ), 'A protected folder that is away is a problem.' );
same( 'used present', stands( 'secret.pdf' ), 'Not a folder of missing files.' );

// Archives alone: nobody ever set a main folder.
$drive = library();
$GLOBALS['options']['free_library_google_drive_folder_id'] = '';
look( $drive );
look( $drive );
same( array(), problems(), 'A main folder that was never set is no problem beside the archives.' );

// The closed folder for private uploads (ADR-0202) is the Library's too.
$drive  = library();
$upload = 'uploadfolder000000001';
$GLOBALS['options']['free_library_upload_folder_id'] = $upload;
$drive->files[ $upload ] = array_merge( $drive->files[ RESOURCE_FOLDER ], array( 'parent' => '', 'name' => 'Free Library private uploads' ) );
look( $drive );
check( in_array( $upload, $drive->listed, true ), 'The folder for private uploads is looked at.' );

// ------------------------------------------------------------ Faults, locks and limits.

$drive  = library();
look( $drive );
$before = records();
( new Free_Library_Stored_Files_Look( $drive ) )->request();
$GLOBALS['wpdb']->fault = 'FROM `wp_free_library_item_versions`';
$outcome                = 'more';
while ( 'more' === $outcome ) {
	$outcome = ( new Free_Library_Stored_Files_Look( $drive ) )->pass();
}
same( 'failed', $outcome, 'A read that fails stops the pass.' );
same( 'uses', Free_Library_Stored_Files_Look::state()['phase'], 'At where it was.' );
same( $before, records(), 'And nothing is called unused for it.' );
check( isset( $GLOBALS['cron'][ Free_Library_Stored_Files_Look::HOOK ] ), 'Another try is scheduled.' );
$GLOBALS['wpdb']->fault = '';
$running                = Free_Library_Stored_Files_Look::state();
( new Free_Library_Stored_Files_Look( $drive ) )->request();
same( $running, Free_Library_Stored_Files_Look::state(), 'A request while a look is under way changes nothing.' );
$GLOBALS['wpdb']->locked = true;
same( false, ( new Free_Library_Stored_Files_Look( $drive ) )->request(), 'A request says when another pass is in the way.' );
unset( $GLOBALS['cron'][ Free_Library_Stored_Files_Look::HOOK ] );
same( 'busy', ( new Free_Library_Stored_Files_Look( $drive ) )->pass(), 'Two passes never run together.' );
check( isset( $GLOBALS['cron'][ Free_Library_Stored_Files_Look::HOOK ] ), 'It is taken up again.' );
$GLOBALS['wpdb']->locked = false;
same( 'done', ( new Free_Library_Stored_Files_Look( $drive ) )->pass(), 'The interrupted look is finished.' );

( new Free_Library_Stored_Files_Look( $drive ) )->request();
$GLOBALS['wpdb']->pdo->exec( "UPDATE wp_free_library_item_versions SET readiness_status = 'trashed' WHERE id = 10" );
$GLOBALS['wpdb']->fault = 'SET standing = CASE';
same( 'failed', ( new Free_Library_Stored_Files_Look( $drive ) )->pass(), 'The last step fails.' );
$GLOBALS['wpdb']->fault = '';
same( 2, count( records()['server free-library/items/1_book/book.pdf']['uses'] ), 'The last step is undone as a whole: the earlier use is still there beside the new one.' );
same( 'used present', stands( 'book.pdf' ), 'And the standing with it.' );
$GLOBALS['wpdb']->fault = 'START TRANSACTION';
same( 'failed', ( new Free_Library_Stored_Files_Look( $drive ) )->pass(), 'Without a transaction the last step does not begin.' );
$GLOBALS['wpdb']->fault = '';
same( 'used present', stands( 'book.pdf' ), 'So nothing changes.' );
same( 'done', ( new Free_Library_Stored_Files_Look( $drive ) )->pass(), 'The next pass ends the look.' );
same( 'trash present', stands( 'book.pdf' ), 'Then both change.' );

$GLOBALS['stuck'] = true;
$refused          = false;
try {
	( new Free_Library_Stored_Files_Look( $drive ) )->request();
} catch ( RuntimeException $error ) {
	$refused = true;
}
check( $refused, 'A look that could not be stored is not said to have started.' );
Free_Library_Stored_Files_Look::daily();
$GLOBALS['stuck'] = false;
same( 'done', Free_Library_Stored_Files_Look::state()['phase'], 'And the daily cleanup goes on without it.' );

for ( $id = 100; $id < 250; $id++ ) {
	version( $id, 1, 'google_drive', 'elsewhere' . str_pad( (string) $id, 15, '0' ) );
}
$drive->asked = array();
( new Free_Library_Stored_Files_Look( $drive ) )->request();
same( 'more', ( new Free_Library_Stored_Files_Look( $drive ) )->pass(), 'Too many to ask in one pass.' );
same( Free_Library_Stored_Files_Look::QUESTIONS, count( $drive->asked ), 'A hundred questions a pass.' );
same( 'done', ( new Free_Library_Stored_Files_Look( $drive ) )->pass(), 'The next one finishes.' );
same( 153, count( $drive->asked ), 'Each is asked once.' );
( new Free_Library_Stored_Files_Look( $drive ) )->request();
while ( 'check' !== Free_Library_Stored_Files_Look::state()['phase'] ) {
	( new Free_Library_Stored_Files_Look( $drive ) )->pass( 0 );
}
$drive->asked = array();
while ( ! $drive->asked ) {
	( new Free_Library_Stored_Files_Look( $drive ) )->pass( 0 );
}
same( 1, count( $drive->asked ), 'A pass whose time is up asks no further question.' );

$drive = library();
$drive->files[ drive_id( 'encoded' ) ] = array( 'name' => 'encoded' ) + $drive->files[ drive_id( 'native' ) ];
$drive->files[ drive_id( 'plainly' ) ] = array( 'name' => 'plainly' ) + $drive->files[ drive_id( 'native' ) ];
row( 'items', array( 'id' => 4, 'title' => 'Links', 'description' => '<a href="https://drive.google.com/uc?export=view&amp;id=' . drive_id( 'encoded' ) . '">one</a> https://drive.google.com/uc?export=view&id=' . drive_id( 'plainly' ) ) );
look( $drive );
same( array( 'used present', 'used present' ), array( stands( 'encoded' ), stands( 'plainly' ) ), 'An address counts with its ampersand as HTML writes it, and without.' );

$GLOBALS['multisite'] = true;
$drive                = library();
private_file( 'items/9_theirs/theirs.pdf' );
row( 'items', array( 'id' => 5, 'title' => 'Curious', 'description' => 'protected-local://items/9_theirs/theirs.pdf', 'extra_data' => '{"cover_derivatives":{"photo":"protected-local://items/9_theirs/theirs.pdf"}}' ) );
look( $drive );
same( 'no record', stands( 'theirs.pdf' ), 'Nor does a text on one site say what lies in it.' );
same( 'used present', stands( 'secret.pdf' ), 'On a network a protected file in use is still checked.' );
same( 'no record', stands( 'list.zip' ), 'The protected folder, which other sites share, is not searched.' );
$GLOBALS['multisite'] = false;

// ------------------------------------------------------------ Who made a file.

/** `origin` of the file with this key. */
function origin( string $name ): ?string {
	$rows = select( 'SELECT origin FROM wp_free_library_stored_files WHERE file_key = ' . $GLOBALS['wpdb']->pdo->quote( drive_id( $name ) ) );
	return $rows ? $rows[0]['origin'] : null;
}
$drive = library();
Free_Library_Stored_Files_Table::note_origin( 'google_drive', drive_id( 'native' ), 'library' );
Free_Library_Stored_Files_Table::note_origin( 'google_drive', drive_id( 'native' ), 'adopted' );
Free_Library_Stored_Files_Table::note_origin( 'google_drive', drive_id( 'forgotten' ), 'adopted' );
Free_Library_Stored_Files_Table::note_origin( 'google_drive', drive_id( 'forgotten' ), 'library' );
Free_Library_Stored_Files_Table::note_origin( 'google_drive', drive_id( 'unwalked' ), 'library' );
same( array( 'library', 'adopted' ), array( origin( 'native' ), origin( 'forgotten' ) ), 'The first note stands.' );
$GLOBALS['options']['free_library_external_media_cleanup_queue'] = array(
	drive_id( 'raw' )       => array( 'provider' => 'google_drive', 'source_value' => drive_id( 'raw' ), 'reason' => 'subtitle_archive_original' ),
	drive_id( 'canonical' ) => array( 'provider' => 'google_drive', 'source_value' => drive_id( 'canonical' ), 'reason' => 'subtitle_archive_canonical' ),
	drive_id( 'linked' )    => array( 'provider' => 'google_drive', 'source_value' => drive_id( 'linked' ), 'reason' => 'auxiliary_cover_upload' ),
	drive_id( 'document' )  => array( 'provider' => 'google_drive', 'source_value' => drive_id( 'document' ), 'reason' => 'gdrive_processing_replaced_source' ),
	drive_id( 'forgotten' ) => array( 'provider' => 'google_drive', 'source_value' => drive_id( 'forgotten' ), 'reason' => 'subtitle_archive_original' ),
	drive_id( 'shared' )    => time(),
);
look( $drive );
same( array( 'library', 'library', 'library', '', 'adopted', '' ), array( origin( 'raw' ), origin( 'canonical' ), origin( 'linked' ), origin( 'document' ), origin( 'forgotten' ), origin( 'shared' ) ), 'The queue proves what the Library made, and a replaced original nothing.' );
same( 'library', origin( 'native' ), 'A look keeps who made a file.' );
same( 'library', origin( 'unwalked' ), 'A file made while a look runs keeps its note.' );
$GLOBALS['wpdb']->pdo->exec( "UPDATE wp_free_library_stored_files SET first_seen_at = '2000-01-01 00:00:00'" );
look( $drive );
same( null, origin( 'unwalked' ), 'One that stays nowhere to be found is forgotten.' );
same( 'library', origin( 'native' ), 'A second look keeps the note.' );

$GLOBALS['wpdb']->fault = 'stored_files';
Free_Library_Stored_Files_Table::note_origin( 'google_drive', drive_id( 'lost' ), 'library' );
$GLOBALS['wpdb']->fault = '';
same( array( null, '' ), array( origin( 'lost' ), $GLOBALS['wpdb']->last_error ), 'A note that cannot be written fails nobody and leaves no error behind.' );

// Every way the Library makes a file notes it.
$made = new class() {
	public $files;
	public $permissions;
	public function __construct() {
		$this->files = $this;
	}
	public function generateIds() {
		return new class() {
			public function getIds() { return array( drive_id( 'reserved' ) ); }
		};
	}
	public function create() {
		return new class() {
			public function getId() { return drive_id( 'reserved' ); }
		};
	}
};
function wp_remote_request() { return new WP_Error( 'offline' ); }
function wp_remote_retrieve_response_code() { return 500; }
$GLOBALS['wpdb']     = new Test_WPDB();
create_tables();
$api                 = ( new ReflectionClass( Test_Drive_API::class ) )->newInstanceWithoutConstructor();
$api->service        = $made;
$placeholder         = new ReflectionMethod( Free_Library_Google_Drive_API::class, 'create_private_archive_placeholder' );
$GLOBALS['options']['free_library_subtitle_archive_folder_id'] = SUBTITLE_FOLDER;
$placeholder->invoke( $api, $made, null, 'x.vtt', 'text/vtt', SUBTITLE_FOLDER, 'subtitle' );
same( 'library', origin( 'reserved' ), 'A private placeholder, even one that then cannot be restricted.' );
$drive_source = file_get_contents( $root . 'class-free-library-google-drive-api.php' );
same( 4, substr_count( $drive_source, 'self::note_made(' ), 'Upload, placeholder and both browser uploads note what they make; folders are not noted.' );

$adoption = file_get_contents( $root . 'services/class-free-library-gdrive-adoption-service.php' );
$noted    = strpos( $adoption, "note_origin( 'google_drive', (string) \$gdrive_id, 'adopted' )" );
check( false !== $noted && $noted < strpos( $adoption, '$staging->insert( $version_data )' ), 'An adopted file is noted before its version row is written.' );

// ------------------------------------------------------------ The routes.

$drive = library();
$rest  = new Free_Library_REST_Stored_Files_Controller( $drive );
$rest->register_routes();
same( array( 'free-library/v1/stored-files', 'free-library/v1/stored-files/summary', 'free-library/v1/stored-files/look', 'free-library/v1/stored-files/delete', 'free-library/v1/stored-files/move', 'free-library/v1/stored-files/aside' ), $GLOBALS['routes'], 'Six routes.' );
$GLOBALS['user'] = 0;
same( 401, $rest->manage_permissions_check( new Test_Request() )->get_error_data()['status'], 'Nobody signed in.' );
$GLOBALS['user'] = 1;
$GLOBALS['can']  = false;
same( 403, $rest->manage_permissions_check( new Test_Request() )->get_error_data()['status'], 'Not an administrator.' );
$GLOBALS['can'] = true;
same( true, $rest->manage_permissions_check( new Test_Request() ), 'An administrator.' );
$kept = $rest->keep_private( new WP_REST_Response(), null, new Test_Request( array(), '/free-library/v1/stored-files/summary' ) );
same( 'private, no-store', $kept->headers['Cache-Control'], 'Answers are not stored.' );

$started = $rest->look( new Test_Request() );
same( 202, $started->status, 'A look is accepted.' );
same( 'done', $started->data['look']['state'], 'A small library is read in the first pass.' );
$summary = $rest->get_summary( new Test_Request() )->data;
same( array( 'state', 'started_at', 'finished_at', 'files', 'problems' ), array_keys( $summary['look'] ), 'The look.' );
check( 1 === preg_match( '/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/', $summary['look']['finished_at'] ), 'Times are ISO.' );
same( array( 'server_public', 'server_private', 'google_drive', 'media_library' ), array_column( $summary['places'], 'place' ), 'The places.' );
same( 1, $summary['places'][3]['files'], 'A missing file takes no place.' );
same( 1, $summary['places'][2]['unsized'], 'A file of no known size is counted so.' );
same( array( 'used', 'unused', 'trash', 'missing', 'working', 'aside', 'deleted' ), array_keys( $summary['lists'] ), 'The lists.' );
same( array( 'files' => 2, 'bytes' => 57 ), $summary['lists']['trash'], 'The trash.' );
same( 3, $summary['lists']['missing']['files'], 'Missing and binned.' );
same( 0, $summary['linked'], 'No version read from a source.' );
version( 30, 1, 'source_object', '00000000-0000-4000-8000-000000000001' );
same( 1, $rest->get_summary( new Test_Request() )->data['linked'], 'Versions read from sources are counted apart.' );

$get = static fn( array $params ) => $rest->get_files( new Test_Request( $params ) );
$all = $get( array() )->data;
same( count( records() ) - 6, $all['total'], 'All leaves out the working files.' );
same( array( 'id', 'name', 'place', 'folder', 'drive_url', 'size', 'modified_at', 'visibility', 'state', 'standing', 'uses_total', 'uses', 'origin', 'can_delete', 'why_not', 'kept', 'can_move', 'moving', 'moved', 'deleted_at', 'deleted_by' ), array_keys( $all['rows'][0] ), 'A row.' );
$sizes = array_column( $all['rows'], 'size' );
$sorted = $sizes;
rsort( $sorted );
same( $sorted, $sizes, 'Largest first unless asked.' );
foreach ( array( 'used', 'unused', 'trash', 'missing', 'working' ) as $list ) {
	$page = $get( array( 'list' => $list, 'per_page' => '100' ) )->data;
	same( array( $summary['lists'][ $list ]['files'], $summary['lists'][ $list ]['bytes'] ), array( $page['total'], $page['bytes'] ), "The list {$list} has the summary's numbers." );
}
$second = $get( array( 'list' => 'trash', 'sort' => 'name', 'order' => 'asc', 'per_page' => 1, 'page' => 2 ) )->data;
same( array( 2, 'trashed.pdf' ), array( $second['total'], $second['rows'][0]['name'] ), 'Paging and sorting by name.' );
same( array(), array_diff( array_column( $get( array( 'place' => 'server_private' ) )->data['rows'], 'place' ), array( 'server_private' ) ), 'One place.' );
same( 'media_library', $get( array( 'place' => 'media_library', 'sort' => 'date' ) )->data['rows'][0]['place'], 'By date.' );
$found = $get( array( 'q' => 'RIVERS' ) )->data;
check( in_array( 'cover.jpg', array_column( $found['rows'], 'name' ), true ) && ! in_array( 'secret.pdf', array_column( $found['rows'], 'name' ), true ), 'A search finds the files of an item by its title.' );
same( 1, $get( array( 'q' => 'in text' ) )->data['total'], 'By name.' );
same( 0, $get( array( 'q' => '100%' ) )->data['total'], 'A percent sign is only itself.' );
same( 200, $get( array( 'q' => str_repeat( '文', 100 ) ) )->status, 'A search has a hundred characters in any script.' );

$og = $get( array( 'q' => 'og.webp' ) )->data['rows'][0];
same( array( 'items/1_book', null, 'public', 'present', 'used', 2 ), array( $og['folder'], $og['drive_url'], $og['visibility'], $og['state'], $og['standing'], $og['uses_total'] ), 'The row of a file.' );
same(
	array( 'role' => 'cover', 'owner' => 'item', 'title' => 'A book about rivers', 'url' => 'https://library.example/item/1', 'edit_url' => 'https://library.example/library/edit-item/1/' ),
	array_values( array_filter( $og['uses'], static fn( $use ) => 'item' === $use['owner'] ) )[0],
	'An item’s title and addresses.'
);
same( 'A book about rivers', array_values( array_filter( $og['uses'], static fn( $use ) => 'course' === $use['owner'] ) )[0]['title'], 'A course is named by its Library item.' );
$photo = $get( array( 'q' => 'photo.jpg' ) )->data['rows'][0];
same( array( 'author', 'Ada', 'https://library.example/author/ada', null ), array( $photo['uses'][0]['owner'], $photo['uses'][0]['title'], $photo['uses'][0]['url'], $photo['uses'][0]['edit_url'] ), 'An author.' );
$secret = $get( array( 'q' => 'secret' ) )->data['rows'][0];
same( null, $secret['uses'][0]['title'], 'An item that may not be seen is not named.' );
$shared = $get( array( 'q' => 'shared', 'place' => 'google_drive' ) )->data['rows'][0];
same( array( 'https://drive.google.com/file/d/' . drive_id( 'shared' ) . '/view', '1_A book' ), array( $shared['drive_url'], $shared['folder'] ), 'A Drive file has its address.' );
for ( $id = 300; $id < 308; $id++ ) {
	version( $id, $id % 2, 'local_file', 'free-library/items/1_book/book.pdf' );
}
look( $drive );
$book = $get( array( 'q' => 'book.pdf' ) )->data['rows'][0];
same( array( 9, 5 ), array( $book['uses_total'], count( $book['uses'] ) ), 'At most five uses are named.' );
same( array(), array_intersect( array_column( $book['uses'], 'role' ), array( 'upload' ) ), 'The live ones first.' );

foreach ( array(
	array( 'list' => 'everything' ),
	array( 'place' => 'ftp' ),
	array( 'sort' => 'id' ),
	array( 'order' => 'up' ),
	array( 'page' => '0' ),
	array( 'page' => '1.5' ),
	array( 'per_page' => 101 ),
	array( 'q' => array( 'x' ) ),
	array( 'q' => str_repeat( 'x', 101 ) ),
) as $params ) {
	same( 400, $get( $params )->get_error_data()['status'], 'Refused: ' . json_encode( $params ) );
}
$GLOBALS['wpdb']->fault = 'stored_files';
same( 503, $get( array() )->get_error_data()['status'], 'An unreadable database is said.' );

echo "Stored files: {$assertions} assertions passed.\n";

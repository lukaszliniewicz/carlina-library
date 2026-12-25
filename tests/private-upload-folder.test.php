<?php
/**
 * A private upload to Google Drive lies in a closed folder (ADR-0202).
 *
 * Drive passes the sharing of a folder on to its files. The stand-in below does
 * the same, with a configured folder that anyone with the link may edit.
 *
 * @package Free_Library
 */

// phpcs:disable
define( 'ABSPATH', __DIR__ . '/' );
require_once dirname( __DIR__ ) . '/free-library/includes/class-free-library-google-drive-api.php';

const CONFIGURED = 'configured-shared-folder';
const FOLDER     = 'application/vnd.google-apps.folder';

final class WP_Error {
	public function __construct( private string $code = '', private string $message = '', private mixed $data = null ) {}
	public function get_error_code(): string { return $this->code; }
	public function get_error_message(): string { return $this->message; }
}
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function get_option( $key, $default = false ) { return $GLOBALS['options'][ $key ] ?? $default; }
function add_option( $key, $value ) { if ( isset( $GLOBALS['options'][ $key ] ) ) { return false; } $GLOBALS['options'][ $key ] = $value; return true; }
function update_option( $key, $value ) { $GLOBALS['options'][ $key ] = $value; return true; }
function wp_remote_request( $url, $args ) {
	$GLOBALS['drive']->sessions[] = array( $url, $args['method'], $args['body'] );
	return $GLOBALS['answer'];
}
function wp_remote_retrieve_response_code( $response ) { return $response['response']['code'] ?? 0; }
function wp_remote_retrieve_header( $response, $name ) { return $response['headers'][ $name ] ?? ''; }
function wp_remote_retrieve_body( $response ) { return ''; }

final class Google_Service_Drive_DriveFile { public function __construct( public array $made = array() ) {} }
final class Google_Service_Drive_Permission { public function __construct( public array $made = array() ) {} }

/** One file or folder in the stand-in, as the client's classes answer about it. */
final class Entry {
	public string $bytes = '';
	public function __construct( public string $id, public array $made, public array $grants ) {}
	public function getId() { return $this->id; }
	public function getMimeType() { return $this->made['mimeType'] ?? ''; }
	public function getTrashed() { return false; }
	public function getWebContentLink() { return 'link'; }
	public function getThumbnailLink() { return null; }
}
final class Grant {
	public function __construct( private string $type ) {}
	public function getType() { return $this->type; }
	public function getId() { return 'grant-' . $this->type; }
	public function getRole() { return 'writer'; }
}
final class Listing {
	public function __construct( private array $grants ) {}
	public function getPermissions() { return array_map( static fn( $type ) => new Grant( $type ), $this->grants ); }
	public function getNextPageToken() { return null; }
}
final class Ids {
	public function __construct( private string $id ) {}
	public function getIds() { return array( $this->id ); }
}

/** The part of Drive that matters: a file starts with the grants of its folder. */
final class Drive {
	/** @var array<string,Entry> */
	public array $entries  = array();
	public array $sessions = array();
	public bool $stuck     = false;
	public bool $fails     = false;
	public int $next       = 0;
	public $files;
	public $permissions;
	public function __construct() {
		$this->entries[ CONFIGURED ] = new Entry( CONFIGURED, array( 'mimeType' => FOLDER ), array( 'user', 'anyone' ) );
		$this->files                 = $this;
		$this->permissions           = new Permissions( $this );
	}
	public function generateIds() { return new Ids( 'made-' . ++$this->next ); }
	public function create( $file ) {
		$id     = $file->made['id'] ?? 'made-' . ++$this->next;
		$folder = $file->made['parents'][0] ?? null;
		// A Workspace may share what is new with the whole domain.
		return $this->entries[ $id ] = new Entry( $id, $file->made, $folder ? $this->entries[ $folder ]->grants : array( 'user', 'domain' ) );
	}
	public function update( $id ) { return $this->entries[ $id ]; }
	public function get( $id ) { return $this->entries[ $id ]; }
	public function delete( $id ) { unset( $this->entries[ $id ] ); }
	/** @return Entry[] What is not a folder. */
	public function kept(): array { return array_values( array_filter( $this->entries, static fn( $entry ) => FOLDER !== $entry->getMimeType() ) ); }
}
final class Permissions {
	public function __construct( private Drive $drive ) {}
	public function listPermissions( $id ) { return new Listing( $this->drive->entries[ $id ]->grants ); }
	public function create( $id, $grant ) { $this->drive->entries[ $id ]->grants[] = $grant->made['type']; }
	public function delete( $id, $grant ) {
		if ( $this->drive->stuck ) { throw new RuntimeException( 'An inherited grant cannot be removed.' ); }
		$this->drive->entries[ $id ]->grants = array_values( array_diff( $this->drive->entries[ $id ]->grants, array( substr( $grant, 6 ) ) ) );
	}
}
final class Google_Service_Drive {
	public $files;
	public $permissions;
	public function __construct() { $this->files = $GLOBALS['drive']->files; $this->permissions = $GLOBALS['drive']->permissions; }
}
final class Client { public function setDefer( $defer ) {} }
final class Google_Http_MediaFileUpload {
	public function __construct( $client, private Entry $entry ) {}
	public function setFileSize( $size ) {}
	public function nextChunk( $chunk ) {
		if ( $GLOBALS['drive']->fails ) { throw new RuntimeException( 'The line broke.' ); }
		// What the file is open to while its bytes arrive.
		$GLOBALS['open_at_upload'] = $this->entry->grants;
		$this->entry->bytes       .= $chunk;
		return $this->entry;
	}
}
final class Client_Under_Test extends Free_Library_Google_Drive_API {
	public function is_authorized() { return true; }
	public function get_client() { return new Client(); }
	public function get_access_token() { return 'token'; }
	protected function new_drive_service( $client ) { return $GLOBALS['drive']; }
	public function get_file_details( $file_id, $fields = '', &$not_found = null ) {
		$not_found = ! isset( $GLOBALS['drive']->entries[ $file_id ] );
		return $not_found ? new WP_Error( 'gone' ) : $GLOBALS['drive']->entries[ $file_id ];
	}
}

function client( array $options = array(), bool $same_drive = false ): Client_Under_Test {
	$GLOBALS['options']        = $options + array( 'free_library_google_drive_folder_id' => CONFIGURED );
	$GLOBALS['drive']          = $same_drive ? $GLOBALS['drive'] : new Drive();
	$GLOBALS['answer']         = array( 'response' => array( 'code' => 200 ), 'headers' => array( 'location' => 'https://upload.example/session' ) );
	$GLOBALS['open_at_upload'] = null;
	return ( new ReflectionClass( Client_Under_Test::class ) )->newInstanceWithoutConstructor();
}
function same( $expected, $actual, string $what ): void {
	if ( $expected !== $actual ) { fwrite( STDERR, "FAIL: {$what}\n" . var_export( $actual, true ) . "\n" ); exit( 1 ); }
	$GLOBALS['checks'] = ( $GLOBALS['checks'] ?? 0 ) + 1;
}

$book = tempnam( sys_get_temp_dir(), 'book' );
file_put_contents( $book, 'the text of a book' );
$option = Free_Library_Google_Drive_API::UPLOAD_FOLDER_OPTION;

// From the server.
$api    = client();
$stored = $api->upload_file( $book, 'river.pdf', 'application/pdf', 1024, true );
$file   = $drive->entries[ $stored['id'] ];
$closed = $drive->entries[ $options[ $option ] ];
same( array( 'river.pdf', 'the text of a book', array( $closed->id ) ), array( $file->made['name'], $file->bytes, $file->made['parents'] ), 'A private file goes to the folder for uploads.' );
same( array( array( 'user' ), array( 'user' ), array( 'user' ) ), array( $file->grants, $closed->grants, $open_at_upload ), 'Neither it nor the folder is open, and it was not while its bytes arrived.' );
same( array( Free_Library_Google_Drive_API::UPLOAD_FOLDER_NAME, false ), array( $closed->made['name'], isset( $closed->made['parents'] ) ), 'The folder lies in no other, whose sharing it would take over.' );

$again = client( $options, true )->upload_file( $book, 'lake.pdf', 'application/pdf', 1024, true );
same( array( $closed->id ), $drive->entries[ $again['id'] ]->made['parents'], 'The next one goes to the same folder.' );

$public = client()->upload_file( $book, 'open.pdf', 'application/pdf', 1024 );
same( array( array( CONFIGURED ), true, false ), array( $drive->entries[ $public['id'] ]->made['parents'], in_array( 'anyone', $drive->entries[ $public['id'] ]->grants, true ), isset( $options[ $option ] ) ), 'A file for everybody goes to the configured folder.' );

// From the browser.
$session = client()->get_resumable_upload_url( 'film.mp4', 'video/mp4', 45, 'https://library.example' );
$film    = $drive->entries[ $session['file_id'] ];
same( array( 'https://upload.example/session', array( $options[ $option ] ), array( 'user' ) ), array( $session['upload_url'], $film->made['parents'], $film->grants ), 'It gets an empty private file in the closed folder.' );
same( array( array( 'https://www.googleapis.com/upload/drive/v3/files/' . $film->id . '?uploadType=resumable', 'PATCH', '{}' ) ), $drive->sessions, 'And fills that one.' );
same( 'gdrive_folder_unavailable', client()->get_resumable_upload_url( 'film.mp4', 'video/mp4', 45, null, CONFIGURED )->get_error_code(), 'It cannot fill the configured folder.' );

// Somebody shared the folder for uploads.
$shared = static function (): Client_Under_Test {
	$api = client( array( Free_Library_Google_Drive_API::UPLOAD_FOLDER_OPTION => 'uploads' ) );
	$GLOBALS['drive']->entries['uploads'] = new Entry( 'uploads', array( 'mimeType' => FOLDER ), array( 'user', 'anyone' ) );
	return $api;
};
same( array( 'upload_folder_not_private', array() ), array( $shared()->upload_file( $book, 'river.pdf', 'application/pdf', 1024, true )->get_error_code(), $drive->kept() ), 'Nothing goes to a folder that was shared later.' );
same( array( 'upload_folder_not_private', array(), array() ), array( $shared()->get_resumable_upload_url( 'film.mp4', 'video/mp4', 45, null )->get_error_code(), $drive->kept(), $drive->sessions ), 'Nor from the browser.' );

// What goes wrong leaves no empty file behind.
$options_ready = static function (): array {
	client()->upload_file( $GLOBALS['book'], 'first.pdf', 'application/pdf', 1024, true );
	return $GLOBALS['options'];
};
$api          = client( $options_ready(), true );
$drive->fails = true;
same( array( 'The line broke.', 1 ), array( $api->upload_file( $book, 'river.pdf', 'application/pdf', 1024, true )->get_error_message(), count( $drive->kept() ) ), 'A broken upload.' );
$api    = client( $options_ready(), true );
$answer = array( 'response' => array( 'code' => 502 ) );
same( array( 'upload_init_failed', 1 ), array( $api->get_resumable_upload_url( 'film.mp4', 'video/mp4', 45, null )->get_error_code(), count( $drive->kept() ) ), 'A refused session.' );
$api = client( $options_ready(), true );
$drive->entries[ $options[ $option ] ]->grants[] = 'group';
$drive->stuck = true;
same( true, is_array( $api->upload_file( $book, 'river.pdf', 'application/pdf', 1024, true ) ), 'People and groups that were let into the folder by name do not stand in the way.' );

unlink( $book );
fwrite( STDOUT, "Private upload folder: {$checks} checks passed.\n" );

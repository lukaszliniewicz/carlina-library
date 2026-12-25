<?php

declare(strict_types=1);

// Dedicated private subtitle archive folder contract (Library side).
//
// The configured media root is publicly shared on production, so subtitle
// bytes must never land there. This pins the archive-folder predicates,
// optional folder overrides, reservation/creation shape, and privacy proof
// against the real Drive API class without network access.

define( 'ABSPATH', __DIR__ . '/' );

require_once dirname( __DIR__ ) . '/free-library/includes/class-free-library-google-drive-api.php';

class WP_Error {
    private $code;
    private $message;
    private $data;
    public function __construct( $code = '', $message = '', $data = [] ) { $this->code = $code; $this->message = $message; $this->data = $data; }
    public function get_error_code() { return $this->code; }
}

function is_wp_error( $value ) { return $value instanceof WP_Error; }

$GLOBALS['af_options'] = [];
$GLOBALS['af_option_deletes'] = [];
function get_option( $key, $default = false ) { return array_key_exists( $key, $GLOBALS['af_options'] ) ? $GLOBALS['af_options'][ $key ] : $default; }
function add_option( $key, $value ) {
    if ( array_key_exists( $key, $GLOBALS['af_options'] ) ) return false;
    $GLOBALS['af_options'][ $key ] = $value;
    return true;
}
function delete_option( $key ) { $GLOBALS['af_option_deletes'][] = $key; unset( $GLOBALS['af_options'][ $key ] ); return true; }
function update_option( $key, $value ) { $GLOBALS['af_options'][ $key ] = $value; return true; }

class Google_Service_Drive_DriveFile {
    public $props;
    public function __construct( $props ) { $this->props = $props; }
}

final class AF_Fake_Ids {
    private $ids;
    public function __construct( $ids ) { $this->ids = $ids; }
    public function getIds() { return $this->ids; }
}

final class AF_Fake_Created {
    private $id;
    public function __construct( $id ) { $this->id = $id; }
    public function getId() { return $this->id; }
}

final class AF_Fake_Files {
    public $generate_id = 'folder-generated-1';
    public $create_calls = [];
    public $conflict_once = false;
    public function generateIds( $args ) { unset( $args ); return new AF_Fake_Ids( [ $this->generate_id ] ); }
    public function create( $meta, $opts ) {
        unset( $opts );
        $this->create_calls[] = $meta->props;
        if ( $this->conflict_once ) { $this->conflict_once = false; throw new Exception( 'already exists', 409 ); }
        return new AF_Fake_Created( (string) $meta->props['id'] );
    }
}

final class AF_Grant {
    private $type;
    public function __construct( $type ) { $this->type = $type; }
    public function getType() { return $this->type; }
    public function getId() { return 'permission-' . $this->type; }
}

final class AF_Perm_Page {
    private $grants;
    private $next;
    public function __construct( $grants, $next ) { $this->grants = $grants; $this->next = $next; }
    public function getPermissions() { return $this->grants; }
    public function getNextPageToken() { return $this->next; }
    public function removePermission( $id ) { $this->grants = array_values( array_filter( $this->grants, static fn( $p ) => $p->getId() !== $id ) ); }
}

final class AF_Fake_Permissions {
    public $pages = [];
    public $calls = [];
    public $deleted = [];
    public function delete( $file_id, $permission_id ) {
        $this->deleted[] = [ $file_id, $permission_id ];
        foreach ( $this->pages as $row ) $row['page']->removePermission( $permission_id );
    }
    public function listPermissions( $id, $opts ) {
        unset( $id );
        $this->calls[] = $opts;
        $token = $opts['pageToken'] ?? null;
        if ( null === $token ) return $this->pages[0]['page'];
        foreach ( $this->pages as $entry ) {
            if ( $entry['token'] === $token ) return $entry['page'];
        }
        throw new Exception( 'unexpected page token' );
    }
}

final class AF_Fake_Service {
    public $files;
    public $permissions;
    public function __construct() { $this->files = new AF_Fake_Files(); $this->permissions = new AF_Fake_Permissions(); }
}

class AF_Test_API extends Free_Library_Google_Drive_API {
    public static $auth = true;
    public $fake;
    public $details_map = [];
    public $details_404_once = false;
    public function is_authorized() { return self::$auth; }
    public function get_client() { return (object) [ 'test' => true ]; }
    protected function new_drive_service( $client ) { unset( $client ); return $this->fake; }
    public function get_file_details( $file_id, $fields = '', &$not_found = null ) {
        unset( $fields );
        if ( $this->details_404_once ) { $this->details_404_once = false; $not_found = true; return new WP_Error( 'gone', 'gone' ); }
        if ( ! isset( $this->details_map[ $file_id ] ) ) { $not_found = true; return new WP_Error( 'gone', 'gone' ); }
        $not_found = false;
        return $this->details_map[ $file_id ];
    }
}

function af_test_api() {
    $test = ( new ReflectionClass( AF_Test_API::class ) )->newInstanceWithoutConstructor();
    $test->fake = new AF_Fake_Service();
    return $test;
}

function af_private_pages( $pages ) {
    $wrapped = [];
    foreach ( $pages as $index => $types ) {
        $grants = [];
        foreach ( $types as $type ) $grants[] = new AF_Grant( $type );
        $next = $index < count( $pages ) - 1 ? 'token-' . ( $index + 1 ) : null;
        $wrapped[] = [ 'token' => 0 === $index ? null : 'token-' . $index, 'page' => new AF_Perm_Page( $grants, $next ) ];
    }
    return $wrapped;
}

function archive_folder_assert( $condition, $message ) {
    if ( ! $condition ) { fwrite( STDERR, "FAIL: {$message}\n" ); exit( 1 ); }
}

function archive_folder_method_source( $method ) {
    $source = file_get_contents( dirname( __DIR__ ) . '/free-library/includes/class-free-library-google-drive-api.php' );
    $start = strpos( $source, 'function ' . $method . '(' );
    archive_folder_assert( false !== $start, "{$method} is absent." );
    $open = strpos( $source, '{', $start );
    $depth = 0;
    $length = strlen( $source );
    for ( $index = $open; $index < $length; $index++ ) {
        if ( '{' === $source[ $index ] ) $depth++;
        if ( '}' === $source[ $index ] ) $depth--;
        if ( 0 === $depth ) return substr( $source, $start, $index - $start + 1 );
    }
    archive_folder_assert( false, "{$method} body is incomplete." );
    return '';
}

archive_folder_assert(
    'free_library_subtitle_archive_folder_id' === Free_Library_Google_Drive_API::SUBTITLE_ARCHIVE_FOLDER_OPTION,
    'The archive folder reservation must live under its own option, never the shared media root option.'
);
archive_folder_assert(
    'Free Library subtitle archives' === Free_Library_Google_Drive_API::SUBTITLE_ARCHIVE_FOLDER_NAME,
    'The archive folder keeps the neutral product name.'
);

archive_folder_assert( true === Free_Library_Google_Drive_API::is_valid_archive_folder_option( 'folder-arch-1' ), 'A well-formed folder ID must validate.' );
foreach ( [ '', 'has space', 'has/slash', str_repeat( 'a', 300 ), 0, null, [ 'x' ] ] as $bad_option ) {
    archive_folder_assert( false === Free_Library_Google_Drive_API::is_valid_archive_folder_option( $bad_option ), 'A malformed folder option must not validate.' );
}

final class Archive_Folder_Details {
    private $id;
    private $mime;
    private $trashed;
    public function __construct( $id, $mime, $trashed ) { $this->id = $id; $this->mime = $mime; $this->trashed = $trashed; }
    public function getId() { return $this->id; }
    public function getMimeType() { return $this->mime; }
    public function getTrashed() { return $this->trashed; }
}

archive_folder_assert(
    true === Free_Library_Google_Drive_API::validate_archive_folder_details(
        new Archive_Folder_Details( 'folder-arch-1', 'application/vnd.google-apps.folder', false ), 'folder-arch-1'
    ),
    'A healthy folder must validate.'
);
$invalid_details = [
    new Archive_Folder_Details( 'other-id', 'application/vnd.google-apps.folder', false ),
    new Archive_Folder_Details( 'folder-arch-1', 'text/plain', false ),
    new Archive_Folder_Details( 'folder-arch-1', 'application/vnd.google-apps.folder', true ),
    new Archive_Folder_Details( 'folder-arch-1', 'application/vnd.google-apps.folder', 1 ),
    new stdClass(),
    'not-an-object',
    null,
];
foreach ( $invalid_details as $details ) {
    archive_folder_assert(
        is_wp_error( Free_Library_Google_Drive_API::validate_archive_folder_details( $details, 'folder-arch-1' ) ),
        'Identity mismatch, non-folder MIME, trashed state, or malformed shape must fail validation.'
    );
}

archive_folder_assert( true === Free_Library_Google_Drive_API::are_folder_grants_private( [ 'user', 'group' ] ), 'User/group grants are private.' );
archive_folder_assert( true === Free_Library_Google_Drive_API::are_folder_grants_private( [] ), 'No grants are private.' );
foreach ( [ [ 'anyone' ], [ 'domain' ], [ 'Anyone' ], [ 'DOMAIN' ], [ 'user', 'anyone' ], [ 'user', 'domain' ] ] as $grants ) {
    archive_folder_assert( false === Free_Library_Google_Drive_API::are_folder_grants_private( $grants ), 'Public or domain-wide grants are never private.' );
}

$resumable = new ReflectionMethod( Free_Library_Google_Drive_API::class, 'get_resumable_upload_url' );
$resumable_params = $resumable->getParameters();
archive_folder_assert(
	6 === count( $resumable_params ) && $resumable_params[4]->isOptional() && null === $resumable_params[4]->getDefaultValue() && $resumable_params[5]->isOptional() && null === $resumable_params[5]->getDefaultValue(),
	'Resumable sessions accept an optional folder override and private archive purpose while defaulting to the unchanged media root.'
);
$upload = new ReflectionMethod( Free_Library_Google_Drive_API::class, 'upload_file' );
$upload_params = $upload->getParameters();
archive_folder_assert(
	7 === count( $upload_params ) && $upload_params[5]->isOptional() && null === $upload_params[5]->getDefaultValue() && $upload_params[6]->isOptional() && null === $upload_params[6]->getDefaultValue(),
	'Server uploads accept an optional folder override and private archive purpose while defaulting to the unchanged media root.'
);
archive_folder_assert( ( new ReflectionMethod( Free_Library_Google_Drive_API::class, 'ensure_subtitle_archive_folder' ) )->isPublic(), 'The archive-folder ensure entry point is public.' );
archive_folder_assert( ( new ReflectionMethod( Free_Library_Google_Drive_API::class, 'ensure_resource_archive_folder' ) )->isPublic(), 'The LMS resource-folder ensure entry point is public.' );

$ensure_source = archive_folder_method_source( 'ensure_private_archive_folder' );
archive_folder_assert( false !== strpos( $ensure_source, 'add_option' ), 'First-writer-wins reservation must use add_option.' );
archive_folder_assert( false !== strpos( $ensure_source, 'generateIds' ), 'The folder ID is preallocated from Drive before metadata creation.' );
$create_source = archive_folder_method_source( 'create_archive_folder_with_id' );
archive_folder_assert( false !== strpos( $create_source, "'mimeType' => 'application/vnd.google-apps.folder'" ), 'Only a folder object may be created.' );
archive_folder_assert( false === strpos( $create_source, "'parents'" ), 'The archive folder is created without parents under My Drive, never under the shared root.' );
archive_folder_assert( false !== strpos( $create_source, '409 ===' ), 'A concurrent create of the reserved ID re-reads the winner instead of duplicating.' );
archive_folder_assert( false === strpos( $ensure_source, 'delete_option' ) && false === strpos( $create_source, 'delete_option' ), 'The reservation is never released: 404 keeps the ID and creates with it, trashed fails clearly.' );
archive_folder_assert( false !== strpos( $ensure_source, 'finalize_archive_folder' ) && false !== strpos( $create_source, 'finalize_archive_folder' ), 'Every ensure path proves folder privacy before returning.' );

$is_private_source = archive_folder_method_source( 'is_folder_private' );
archive_folder_assert( false !== strpos( $is_private_source, 'are_folder_grants_private' ), 'Live privacy checks share the tested pure predicate.' );
archive_folder_assert( false !== strpos( $is_private_source, 'nextPageToken' ) && false !== strpos( $is_private_source, 'pageToken' ), 'Privacy checks page through every grant.' );

// --- Reserved-but-not-created: keep the ID, create with it, never release. ---
$GLOBALS['af_options'] = [ Free_Library_Google_Drive_API::SUBTITLE_ARCHIVE_FOLDER_OPTION => 'folder-reserved-1' ];
$GLOBALS['af_option_deletes'] = [];
$api = af_test_api();
$api->fake->permissions->pages = af_private_pages( [ [ 'user' ] ] );
$ensured = $api->ensure_subtitle_archive_folder();
archive_folder_assert( 'folder-reserved-1' === $ensured, 'A reserved-but-not-created ID must resolve to itself.' );
archive_folder_assert( 1 === count( $api->fake->files->create_calls ), 'Exactly one folder object must be created.' );
$created_props = $api->fake->files->create_calls[0];
archive_folder_assert( 'folder-reserved-1' === $created_props['id'] && ! isset( $created_props['parents'] ), 'Creation must reuse the reserved ID with no parents.' );
archive_folder_assert( 'folder-reserved-1' === get_option( Free_Library_Google_Drive_API::SUBTITLE_ARCHIVE_FOLDER_OPTION ), 'The reservation must survive creation.' );
archive_folder_assert( [] === $GLOBALS['af_option_deletes'], 'Transient/not-yet-created state must never release the reservation.' );

// --- Concurrent creator (409): re-read the winner, no duplicate, same ID. ---
$GLOBALS['af_options'] = [ Free_Library_Google_Drive_API::SUBTITLE_ARCHIVE_FOLDER_OPTION => 'folder-reserved-2' ];
$GLOBALS['af_option_deletes'] = [];
$api2 = af_test_api();
$api2->details_404_once = true;
$api2->details_map['folder-reserved-2'] = new Archive_Folder_Details( 'folder-reserved-2', 'application/vnd.google-apps.folder', false );
$api2->fake->files->conflict_once = true;
$api2->fake->permissions->pages = af_private_pages( [ [ 'user' ] ] );
$winner = $api2->ensure_subtitle_archive_folder();
archive_folder_assert( 'folder-reserved-2' === $winner, 'A lost create race must resolve to the same reserved ID.' );
archive_folder_assert( 1 === count( $api2->fake->files->create_calls ), 'A 409 must not trigger a second create with a new ID.' );
archive_folder_assert( [] === $GLOBALS['af_option_deletes'], 'A lost race must not release the reservation.' );

// --- Trashed reservation fails clearly and keeps the option. ---
$GLOBALS['af_options'] = [ Free_Library_Google_Drive_API::SUBTITLE_ARCHIVE_FOLDER_OPTION => 'folder-trashed-1' ];
$GLOBALS['af_option_deletes'] = [];
$api3 = af_test_api();
$api3->details_map['folder-trashed-1'] = new Archive_Folder_Details( 'folder-trashed-1', 'application/vnd.google-apps.folder', true );
$trashed = $api3->ensure_subtitle_archive_folder();
archive_folder_assert( is_wp_error( $trashed ) && 'gdrive_folder_trashed' === $trashed->get_error_code(), 'A trashed folder must fail clearly.' );
archive_folder_assert( 0 === count( $api3->fake->files->create_calls ), 'A trashed folder must not auto-create a replacement.' );
archive_folder_assert( 'folder-trashed-1' === get_option( Free_Library_Google_Drive_API::SUBTITLE_ARCHIVE_FOLDER_OPTION ), 'A trashed reservation is operator action, not an auto-remove.' );
archive_folder_assert( [] === $GLOBALS['af_option_deletes'], 'Trashed state must not release the reservation in a race.' );

// --- Initial reservation: preallocate, claim, create, prove private. ---
$GLOBALS['af_options'] = [];
$GLOBALS['af_option_deletes'] = [];
$api4 = af_test_api();
$api4->fake->permissions->pages = af_private_pages( [ [ 'user' ] ] );
$first = $api4->ensure_subtitle_archive_folder();
archive_folder_assert( 'folder-generated-1' === $first, 'First use must create the reserved folder.' );
archive_folder_assert( 'folder-generated-1' === get_option( Free_Library_Google_Drive_API::SUBTITLE_ARCHIVE_FOLDER_OPTION ), 'The preallocated ID must be reserved before creation.' );

// --- Later-page public grant must be caught. ---
$api5 = af_test_api();
$api5->fake->permissions->pages = af_private_pages( [ [ 'user' ], [ 'group' ], [ 'anyone' ] ] );
$late_public = $api5->is_folder_private( 'folder-arch-1' );
archive_folder_assert( false === $late_public, 'A public grant on a later page must fail the privacy proof.' );
archive_folder_assert( 3 === count( $api5->fake->permissions->calls ), 'Every page must be fetched.' );
archive_folder_assert( 'token-2' === ( $api5->fake->permissions->calls[2]['pageToken'] ?? null ), 'Continuation must carry the provider page token.' );
$api6 = af_test_api();
$api6->fake->permissions->pages = af_private_pages( [ [ 'user' ], [ 'group' ] ] );
archive_folder_assert( true === $api6->is_folder_private( 'folder-arch-1' ), 'Private grants across pages must pass.' );

// Tenant defaults also affect root folders and uploaded blobs. Restrict new
// objects while still empty, never change existing media/operator sharing.
$GLOBALS['af_options'] = [];
$defaulted = af_test_api();
$defaulted->fake->permissions->pages = af_private_pages( [ [ 'user' ], [ 'domain' ] ] );
$folder = $defaulted->ensure_subtitle_archive_folder();
archive_folder_assert( $folder === 'folder-generated-1', 'New archive folder must remove default domain sharing.' );
archive_folder_assert( $defaulted->fake->permissions->deleted === [ [ 'folder-generated-1', 'permission-domain' ] ], 'Only the new folder domain grant is removed.' );
archive_folder_assert( get_option( 'free_library_subtitle_archive_folder_initializing' ) === '', 'Completed initialization clears only the privacy pending marker.' );
$existing = af_test_api();
$existing->details_map[$folder] = new Archive_Folder_Details( $folder, 'application/vnd.google-apps.folder', false );
$existing->fake->permissions->pages = af_private_pages( [ [ 'user', 'domain' ] ] );
$denied = $existing->ensure_subtitle_archive_folder();
archive_folder_assert( is_wp_error( $denied ) && $existing->fake->permissions->deleted === [], 'A later operator sharing change must fail closed, not be silently removed.' );
$placeholder_api = af_test_api();
$placeholder_api->fake->permissions->pages = af_private_pages( [ [ 'user', 'domain' ] ] );
$prepare = new ReflectionMethod( Free_Library_Google_Drive_API::class, 'create_private_archive_placeholder' );
$placeholder = $prepare->invoke( $placeholder_api, $placeholder_api->fake, 'empty-private-subtitle', 'source.srt', 'application/x-subrip', $folder, 'subtitle' );
archive_folder_assert( $placeholder === 'empty-private-subtitle', 'Empty original placeholder must become private before upload starts.' );
archive_folder_assert( $placeholder_api->fake->permissions->deleted === [ [ 'empty-private-subtitle', 'permission-domain' ] ], 'Blob-level Workspace defaults must be removed as well as folder defaults.' );
$direct = archive_folder_method_source( 'get_resumable_upload_url' );
archive_folder_assert( strpos( $direct, 'create_private_archive_placeholder' ) < strpos( $direct, 'wp_remote_request' ) && 1 === preg_match( "/'method'\s*=> 'PATCH'/", $direct ), 'Resumable uploads update the pre-privatized placeholder rather than create a broadly shared new object.' );
$server_upload = archive_folder_method_source( 'upload_file' );
$placeholder_position = strpos( $server_upload, 'create_private_archive_placeholder' );
$has_defer = preg_match( '/\$client->setDefer\(\s*true\s*\)/', $server_upload, $defer_match, PREG_OFFSET_CAPTURE );
archive_folder_assert( false !== $placeholder_position && 1 === $has_defer && $placeholder_position < $defer_match[0][1] && strpos( $server_upload, '$service->files->update' ) !== false, 'Canonical archive uploads must also privatize empty metadata before transferring bytes.' );

// Resource archives have a separate reservation, title and initialization
// marker while reusing the same race and privacy proof.
$GLOBALS['af_options'] = [];
$resource_folder_api = af_test_api();
$resource_folder_api->fake->files->generate_id = 'folder-resource-generated-1';
$resource_folder_api->fake->permissions->pages = af_private_pages( [ [ 'user' ] ] );
$resource_folder = $resource_folder_api->ensure_resource_archive_folder();
archive_folder_assert( 'folder-resource-generated-1' === $resource_folder, 'The resource archive must resolve its own reserved folder ID.' );
archive_folder_assert( 'folder-resource-generated-1' === get_option( Free_Library_Google_Drive_API::RESOURCE_ARCHIVE_FOLDER_OPTION ), 'The resource folder must persist under its own option.' );
archive_folder_assert( false === get_option( Free_Library_Google_Drive_API::SUBTITLE_ARCHIVE_FOLDER_OPTION ), 'Resource folder creation must not claim the subtitle option.' );
$resource_folder_metadata = $resource_folder_api->fake->files->create_calls[0];
archive_folder_assert( 'Free Library resource archives' === $resource_folder_metadata['name'] && ! isset( $resource_folder_metadata['parents'] ), 'The resource folder has its own title and no shared-root parent.' );
archive_folder_assert( '' === get_option( 'free_library_resource_archive_folder_initializing' ), 'Only the resource initialization marker is cleared after its privacy proof.' );

$GLOBALS['af_options'] = [ Free_Library_Google_Drive_API::RESOURCE_ARCHIVE_FOLDER_OPTION => 'folder-resource-shared' ];
$resource_shared_api = af_test_api();
$resource_shared_api->details_map['folder-resource-shared'] = new Archive_Folder_Details( 'folder-resource-shared', 'application/vnd.google-apps.folder', false );
$resource_shared_api->fake->permissions->pages = af_private_pages( [ [ 'user', 'domain' ] ] );
$resource_shared = $resource_shared_api->ensure_resource_archive_folder();
archive_folder_assert( is_wp_error( $resource_shared ) && 'resource_archive_folder_not_private' === $resource_shared->get_error_code(), 'A pre-existing shared resource archive must fail closed for operator repair.' );
archive_folder_assert( [] === $resource_shared_api->fake->permissions->deleted && 'folder-resource-shared' === get_option( Free_Library_Google_Drive_API::RESOURCE_ARCHIVE_FOLDER_OPTION ), 'A later sharing change must neither be silently removed nor release the resource reservation.' );

$GLOBALS['af_options'][ Free_Library_Google_Drive_API::RESOURCE_ARCHIVE_FOLDER_OPTION ] = $resource_folder;
$resource_placeholder_api = af_test_api();
$resource_placeholder_api->fake->permissions->pages = af_private_pages( [ [ 'user', 'domain' ] ] );
$resource_placeholder_method = new ReflectionMethod( Free_Library_Google_Drive_API::class, 'create_private_archive_placeholder' );

$resource_placeholder = $resource_placeholder_method->invoke( $resource_placeholder_api, $resource_placeholder_api->fake, 'empty-private-resource', 'course.pdf', 'application/pdf', $resource_folder, 'resource' );
archive_folder_assert( 'empty-private-resource' === $resource_placeholder, 'Resource placeholders must retain their preallocated provider identity.' );
archive_folder_assert( [ [ 'empty-private-resource', 'permission-domain' ] ] === $resource_placeholder_api->fake->permissions->deleted, 'Resource objects must remove inherited broad defaults before bytes arrive.' );
$resource_placeholder_metadata = $resource_placeholder_api->fake->files->create_calls[0];
archive_folder_assert( 'empty-private-resource' === $resource_placeholder_metadata['id'] && 'course.pdf' === $resource_placeholder_metadata['name'] && 'application/pdf' === $resource_placeholder_metadata['mimeType'] && [ $resource_folder ] === $resource_placeholder_metadata['parents'], 'Resource placeholders must be created only in the exact dedicated resource folder.' );

$resource_contract = archive_folder_method_source( 'private_archive_config' );
archive_folder_assert( 'free_library_resource_archive_folder_id' === Free_Library_Google_Drive_API::RESOURCE_ARCHIVE_FOLDER_OPTION && 'Free Library resource archives' === Free_Library_Google_Drive_API::RESOURCE_ARCHIVE_FOLDER_NAME, 'Resource privacy state must have a dedicated option and neutral folder identity.' );
archive_folder_assert( false !== strpos( $resource_contract, 'self::RESOURCE_ARCHIVE_FOLDER_OPTION' ) && false !== strpos( $resource_contract, 'self::RESOURCE_ARCHIVE_FOLDER_NAME' ), 'The resource archive must select its distinct reservation configuration.' );

echo "Subtitle archive folder contract passed.\n";

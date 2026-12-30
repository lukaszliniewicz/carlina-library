<?php
/**
 * A source in Google Drive (ADR-0229): the client against a small Drive in memory, its listing and its configuration.
 */

require __DIR__ . '/fixtures/source-connector-bootstrap.php';
// What other processes or an interrupted run left there does not count.
$there_before = glob( sys_get_temp_dir() . '/cl-drive*' );
$includes = dirname( __DIR__ ) . '/free-library/includes/core/';
foreach ( array( 'source-http', 'drive-client', 'drive-configuration-handler', 'remote-source-files' ) as $name ) {
	require_once $includes . "class-free-library-{$name}.php";
}
defined( 'HOUR_IN_SECONDS' ) || define( 'HOUR_IN_SECONDS', 3600 );
$GLOBALS['transients'] = array();
function get_transient( string $key ) {
	return $GLOBALS['transients'][ $key ] ?? false;
}
function set_transient( string $key, $value ): bool {
	$GLOBALS['transients'][ $key ] = $value;
	return true;
}
function delete_transient( string $key ): bool {
	unset( $GLOBALS['transients'][ $key ] );
	return true;
}

require __DIR__ . '/fixtures/drive-in-memory.php';

const ROOT = 'root-of-the-drive';
$drive = new Drive_In_Memory();
$drive->add( ROOT, 'My Drive', 'nobody', null );
$drive->add( 'folder-of-the-books-00000', 'Books', ROOT, null );
$drive->add( 'folder-of-the-uploads-0000', 'Uploads', ROOT, null );
$drive->add( 'folder-of-old-books-000000', "It's old", 'folder-of-the-books-00000', null );
$drive->add( 'folder-with-a-backslash-0', "Old\\new\nor not", 'folder-of-the-books-00000', null );
$drive->add( 'id-of-the-first-copy-00000', 'Emma.pdf', 'folder-of-the-books-00000', 'first copy', array( 'createdTime' => '2025-01-01T00:00:00.000Z' ) );
$drive->add( 'id-of-the-other-copy-00000', 'Emma.pdf', 'folder-of-the-books-00000', 'the other one' );
$drive->add( 'id-of-another-case-0000000', 'EMMA.pdf', 'folder-of-the-books-00000', 'capitals' );
$drive->add( 'id-of-a-name-with-slash-00', 'Either/Or.epub', 'folder-of-the-books-00000', 'Kierkegaard' );
$drive->add( 'id-of-a-document-000000000', 'Notes', 'folder-of-the-books-00000', '', array( 'mimeType' => 'application/vnd.google-apps.document', 'size' => null, 'md5Checksum' => null ) );
$drive->add( 'id-of-a-shortcut-000000000', 'Elsewhere', 'folder-of-the-books-00000', '', array( 'mimeType' => 'application/vnd.google-apps.shortcut', 'size' => null, 'md5Checksum' => null ) );
$drive->add( 'id-of-a-thing-in-the-bin-0', 'Thrown away.pdf', 'folder-of-the-books-00000', 'x', array( 'trashed' => true ) );
$drive->add( 'id-of-an-old-book-00000000', '1984', 'folder-of-old-books-000000', 'an old book' );
$drive->add( 'id-of-an-upload-0000000000', 'Uploaded.pdf', 'folder-of-the-uploads-0000', 'ours' );

$token  = 'a-token';
$client = static function ( string $root = ROOT ) use ( $drive, &$token ): Free_Library_Drive_Client {
	return new Free_Library_Drive_Client( $root, static function () use ( &$token ): ?string { return $token; }, $drive, array( 'folder-of-the-uploads-0000' ) );
};
$list   = static function ( string $path, ?Free_Library_Drive_Client $with = null, ?int $pages = null ) use ( $client ): array {
	$entries = array();
	$result  = ( $with ?? $client() )->list_folder( $path, static function ( array $entry ) use ( &$entries ): void { $entries[ $entry['path'] ] = $entry; }, $pages );
	ksort( $entries, SORT_STRING );
	return array( $result, $entries );
};
$read   = static function ( Free_Library_Drive_Client $with, string $path, int $offset, int $length, ?string $etag ): array {
	$bytes  = '';
	$result = $with->read_range( $path, $offset, $length, $etag, static function ( string $piece ) use ( &$bytes ): void { $bytes .= $piece; } );
	return array( $result, $bytes );
};

// ---- Whose Drive it is. ----
connector_same( array( 'state' => 'ok', 'account' => 'reader@example.org', 'root' => ROOT ), $client( 'root' )->account(), 'The account, and the number of its top folder.' );

// ---- Names become paths. ----
list( $result, $entries ) = $list( '' );
connector_same( array( 'state' => 'ok', 'entries' => 1, 'odd' => 1 ), $result, 'The library’s own folder is not listed.' );
connector_same( array( 'Books' ), array_keys( $entries ), 'Only the books are.' );
list( $result, $entries ) = $list( 'Books' );
connector_same( array( 'state' => 'ok', 'entries' => 6, 'odd' => 2 ), $result, 'What has no bytes of its own is counted and left out.' );
connector_same(
	array( 'Books/EMMA.pdf', 'Books/Either_Or [id-of-a-name-with-slash-00].epub', 'Books/Emma [id-of-the-other-copy-00000].pdf', 'Books/Emma.pdf', "Books/It's old", 'Books/Old_new_or not [folder-with-a-backslash-0]' ),
	array_keys( $entries ),
	'Two of one name are told apart, and what cannot stand in a path is replaced.'
);
connector_same(
	array(
		'path'        => 'Books/Emma.pdf',
		'name'        => 'Emma.pdf',
		'is_folder'   => false,
		'size'        => 10,
		'modified_at' => '2026-03-04 05:06:07',
		'etag'        => '"' . md5( 'first copy' ) . '"',
		'file_id'     => 'id-of-the-first-copy-00000',
		'mount_type'  => null,
	),
	$entries['Books/Emma.pdf'],
	'The oldest keeps the plain name.'
);
foreach ( $entries as $path => $entry ) {
	connector_same( array( 'state' => 'ok', 'entry' => $entry ), $client()->stat_file( $path ), 'Each is found again by its path: ' . $path );
}
connector_same( array( "Books/It's old/1984" ), array_keys( $list( "Books/It's old" )[1] ), 'A folder with a quote in its name, and a name of digits.' );
connector_same( array(), $list( 'Books/Old_new_or not [folder-with-a-backslash-0]' )[1], 'And one with a number behind its name.' );
connector_same( 'not_found', $client()->stat_file( 'Books/Notes' )['state'], 'A document has no file.' );
connector_same( 'not_found', $client()->stat_file( 'Books/Thrown away.pdf' )['state'], 'Nor has what is in the bin.' );
connector_same( 'not_found', $client()->stat_file( 'Uploads/Uploaded.pdf' )['state'], 'Nor what the library uploaded itself.' );
connector_same( 'not_found', $client()->stat_file( 'books/Emma.pdf' )['state'], 'Capitals count.' );
connector_same( 'not_found', $client()->list_folder( 'Books/Emma.pdf', static function (): void {} )['state'], 'A file has no list.' );
connector_same( true, $client()->stat_folder( '' )['entry']['is_folder'], 'The top is a folder.' );
$drive->page = 2;
connector_same( 6, count( $list( 'Books' )[1] ), 'A long folder comes in several answers.' );
connector_same( true, $list( 'Books', null, 1 )[0]['more'] ?? null, 'A screen may stop after the first.' );
$drive->page = 1000;

// ---- Bytes. ----
$etag = '"' . md5( 'first copy' ) . '"';
$with = $client();
connector_same( array( array( 'state' => 'ok', 'bytes' => 4, 'etag' => $etag ), 'st c' ), $read( $with, 'Books/Emma.pdf', 3, 4, $etag ), 'A piece out of the middle.' );
connector_same( $etag, $read( $with, 'Books/Emma.pdf', 0, 10, null )[0]['etag'], 'The version is learnt with the bytes.' );
connector_same( 'changed', $read( $with, 'Books/Emma.pdf', 0, 10, '"another"' )[0]['state'], 'Another version is not given.' );
$client()->stat_file( 'Books/Emma.pdf' );
$drive->asked = array();
connector_same( 'first copy', $read( $client(), 'Books/Emma.pdf', 0, 10, $etag )[1], 'A later request' );
connector_same( array( 'bytes id-of-the-first-copy-00000', 'files/id-of-the-first-copy-00000' ), $drive->asked, 'does not look through the folders again.' );
$drive->after_bytes = static function () use ( $drive ): void { $drive->add( 'id-of-the-first-copy-00000', 'Emma.pdf', 'folder-of-the-books-00000', 'a new text' ); };
connector_same( array( array( 'state' => 'changed', 'reason' => 'etag' ), '' ), $read( $with, 'Books/Emma.pdf', 0, 10, $etag ), 'What was replaced on the way is not given.' );
$etag = '"' . md5( 'a new text' ) . '"';
foreach ( array(
	'put into the bin' => array( 'trashed' => true ),
	'moved'            => array( 'parents' => array( ROOT ) ),
	'given a name'     => array( 'name' => 'Another.pdf' ),
) as $what => $change ) {
	$before = $drive->files['id-of-the-first-copy-00000'];
	$client()->stat_file( 'Books/Emma.pdf' );
	$drive->files['id-of-the-first-copy-00000'] = $change + $before;
	connector_same( array( array( 'state' => 'changed', 'reason' => 'place' ), '' ), $read( $client(), 'Books/Emma.pdf', 0, 10, $etag ), 'What was ' . $what . ' is not given under its old path.' );
	connector_same( '"' . md5( 'the other one' ) . '"', $client()->stat_file( 'Books/Emma.pdf' )['entry']['etag'], 'and the next one of that name has the path.' );
	$drive->files['id-of-the-first-copy-00000'] = $before;
}
$client()->stat_file( 'Books/Emma.pdf' );
unset( $drive->files['id-of-the-first-copy-00000'] );
connector_same( 'changed', $read( $client(), 'Books/Emma.pdf', 0, 5, $etag )[0]['state'], 'What is gone for good is looked for again' );
connector_same( 'the o', $read( $client(), 'Books/Emma.pdf', 0, 5, '"' . md5( 'the other one' ) . '"' )[1], 'and what has its name now is read.' );
foreach ( array( array( '', 0, 1 ), array( 'Books/Emma.pdf', -1, 1 ), array( 'Books/Emma.pdf', 0, 0 ) ) as list( $path, $offset, $length ) ) {
	connector_same( 'invalid_request', $read( $client(), $path, $offset, $length, null )[0]['reason'], 'Not a piece of a file.' );
}
connector_same( array(), array_diff( glob( sys_get_temp_dir() . '/cl-drive*' ), $there_before ), 'No temporary file is left.' );

// ---- What Google answers when it does not answer. ----
foreach ( array(
	'busy, for a second'      => array( $drive->error( 403, 'userRateLimitExceeded' ), array( 'state' => 'busy', 'retry_after' => 60 ) ),
	'busy, with a time'       => array( array( 'headers' => array( 'retry-after' => '7' ) ) + $drive->error( 429, 'rateLimitExceeded' ), array( 'state' => 'busy', 'retry_after' => 7 ) ),
	'no access any more'      => array( $drive->error( 401, 'authError' ), array( 'state' => 'refused' ) ),
	'Drive is switched off'   => array( $drive->error( 403, 'accessNotConfigured' ), array( 'state' => 'refused' ) ),
	'a file only for looking' => array( $drive->error( 403, 'cannotDownloadFile' ), array( 'state' => 'unreadable', 'reason' => 'status_403' ) ),
	'Google has a problem'    => array( $drive->error( 500, 'backendError' ), array( 'state' => 'unreachable', 'reason' => 'status_500' ) ),
	'no answer'               => array( array( 'state' => 'failed', 'reason' => 'unreachable' ), array( 'state' => 'unreachable', 'reason' => 'unreachable' ) ),
) as $what => list( $fault, $expected ) ) {
	$drive->faults = array( 'files/' => $fault, 'list ' => $fault, 'bytes ' => $fault );
	connector_same( $expected, $client()->stat_folder( '' ), $what );
	connector_same( $expected, $client()->stat_file( 'Books/Emma.pdf' ), $what );
	$drive->faults = array( 'bytes ' => $fault );
	connector_same( $expected, $read( $client(), 'Books/Emma.pdf', 0, 1, null )[0], $what );
}
$drive->faults = array( 'list ' => array( 'body' => '<html>' ) );
connector_same( 'malformed', $client()->stat_file( 'Books/Emma.pdf' )['state'], 'Something else than Google.' );
$drive->faults = array( 'bytes ' => array( 'status' => 200 ) );
connector_same( 'range_ignored', $read( $client(), 'Books/Emma.pdf', 0, 1, null )[0]['reason'], 'All of a file instead of a piece.' );
$drive->faults = array();

// ---- Without the connection, or with another account, nothing is taken for lost. ----
$other = array( 'state' => 'refused', 'reason' => 'other_account' );
connector_same( array( $other, $other, $other ), array( $client( 'root-of-another-drive' )->stat_folder( '' ), $client( 'root-of-another-drive' )->stat_file( 'Books/Emma.pdf' ), $list( 'Books', $client( 'root-of-another-drive' ) )[0] ), 'Another account.' );
$token = null;
connector_same( array( 'state' => 'refused', 'reason' => 'not_connected' ), $client()->stat_file( 'Books/Emma.pdf' ), 'No connection.' );
$token = 'a-token';

// ---- The files of a source. ----
$files_of = static fn( string $folder = 'Books', string $root = ROOT ): Free_Library_Remote_Source_Files => new Free_Library_Remote_Source_Files( $client( $root ), '11111111-1111-4111-8111-111111111111', 1, $folder, static function (): void {} );
connector_same( array( 'ready', 'missing', 'refused' ), array( $files_of()->answers(), $files_of( 'Gone' )->answers(), $files_of( 'Books', 'root-of-another-drive' )->answers() ), 'Whether a source answers.' );
connector_same( 'present', $files_of()->look( 'Books/Emma.pdf' ), 'A file that is there.' );
connector_assert( $files_of()->enumerator(
	new class() {
		public function inspect_session(): void {}
		public function load_cursor(): void {}
		public function apply_discovery_page(): void {}
	}
) instanceof Free_Library_Drive_Scan_Enumerator, 'A scan goes from folder to folder.' );

// ---- Configuration. ----
$handler = new Free_Library_Drive_Configuration_Handler();
$valid   = array( 'account' => 'reader@example.org', 'root' => 'root-of-the-drive', 'folder' => 'Books' );
connector_same( array( 'accepted', '{"account":"reader@example.org","folder":"Books","root":"root-of-the-drive"}' ), array( $handler->normalize( $valid )['state'], $handler->normalize( $valid )['payload'] ), 'A folder of an account.' );
foreach ( array( array( 'folder' => null ), array( 'folder' => '' ), array( 'folder' => '../x' ), array( 'root' => 'a b' ), array( 'root' => 'x' ), array( 'account' => '' ), array( 'account' => 'a b' ), array( 'token' => 'x' ) ) as $change ) {
	connector_same( 'rejected', $handler->normalize( $change + $valid )['state'], 'Not a configuration: ' . json_encode( $change ) );
}
connector_same( 'rejected', $handler->normalize( array_diff_key( $valid, array( 'folder' => 1 ) ) )['state'], 'The whole of a Drive is no source.' );
$relation = static fn( string $one, string $other, string $root = 'root-of-the-drive' ): ?string => Free_Library_Drive_Configuration_Handler::folder_relation( array( 'folder' => $one ) + $valid, array( 'folder' => $other, 'root' => $root ) + $valid );
connector_same( array( 'same', 'inside', 'contains', null, null ), array( $relation( 'Books', 'Books' ), $relation( 'Books/Old', 'Books' ), $relation( 'Books', 'Books/Old' ), $relation( 'Books', 'Books 2' ), $relation( 'Books', 'Books', 'root-of-another-drive' ) ), 'How two folders lie to each other.' );

echo "Drive client contract passed.\n";

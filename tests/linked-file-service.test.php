<?php
/**
 * Contract for reading a file that stays in its source: what is served, what
 * is refused, and that nothing outside the source's folder is ever opened.
 *
 * @package FreeLibraryTests
 */

// phpcs:disable WordPress.Files.FileName, Squiz.Commenting, Generic.Commenting, Universal.Files, Generic.Files -- Standalone contract doubles, not shipped code.

define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );

final class WP_Error {
	public function __construct( private $code, private $message = '', private $data = array() ) {}
	public function get_error_code() {
		return $this->code;
	}
	public function get_error_message() {
		return $this->message;
	}
	public function get_error_data() {
		return $this->data;
	}
}
function __( $text ) {
	return $text;
}
function get_transient( $key ) {
	if ( null !== $GLOBALS['linked_on_transient'] ) {
		( $GLOBALS['linked_on_transient'] )();
	}
	return $GLOBALS['linked_transients'][ $key ] ?? false;
}
function set_transient( $key, $value, $seconds ) {
	$GLOBALS['linked_transients'][ $key ] = $value;
	$GLOBALS['linked_transient_writes'][] = array( $value, $seconds );
	return true;
}

require_once __DIR__ . '/fixtures/linked-file-fixture.php';

function linked_same( $expected, $actual, string $message ): void {
	if ( $expected !== $actual ) {
		fwrite( STDERR, "FAIL: {$message} (expected " . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ")\n" );
		exit( 1 );
	}
}
function linked_reset(): Linked_Fixture {
	$GLOBALS['linked_on_transient']     = null;
	$GLOBALS['linked_transients']       = array();
	$GLOBALS['linked_transient_writes'] = array();
	clearstatcache();
	return new Linked_Fixture();
}
function linked_state( Linked_Fixture $fixture ): string {
	clearstatcache();
	return $fixture->service()->inspect( $fixture->version() )['state'];
}
function linked_read( Linked_Fixture $fixture ): array {
	clearstatcache();
	$opened = $fixture->service()->open( $fixture->version() );
	$bytes  = null;
	if ( 'ok' === $opened['state'] ) {
		$opened['file']->ready( 0, $opened['size'] );
		for ( $bytes = ''; '' !== ( $piece = $opened['file']->piece() ); ) {
			$bytes .= $piece;
		}
		$opened['file']->close();
	}
	return array( $opened['state'], $bytes, $opened['size'] );
}

// The accepted file, unchanged. A paused source (enabled false) is still read.
$fixture = linked_reset();
linked_same( array( 'ok', "%PDF-1.7 accepted content\n", 26 ), linked_read( $fixture ), 'The accepted file is served.' );
linked_same( array(), $GLOBALS['linked_transient_writes'], 'An equal stat needs no content comparison.' );
$seen = $fixture->service()->inspect( $fixture->version() );
linked_same( array( 'ok', 26, 64 ), array( $seen['state'], $seen['size'], strlen( $seen['key'] ) ), 'Inspection gives size and key.' );

// The fingerprint ignores the device number, which a remount changes.
$stat = lstat( $fixture->path() );
linked_same( Free_Library_Local_Mount_Scan_Enumerator::stat_fingerprint( $stat ), Free_Library_Local_Mount_Scan_Enumerator::stat_fingerprint( array_merge( $stat, array( 'dev' => $stat['dev'] + 1 ) ) ), 'The device number is not part of the fingerprint.' );

// Touched, same content: compared once, then remembered.
touch( $fixture->path(), 1700000500 );
linked_same( 'ok', linked_read( $fixture )[0], 'A touched file with the same content is served.' );
linked_same( 'ok', linked_read( $fixture )[0], 'And again.' );
linked_same( array( array( 'same', 86400 ) ), $GLOBALS['linked_transient_writes'], 'The comparison is made once and kept for a day.' );
$touched = $fixture->service()->inspect( $fixture->version() )['key'];
linked_same( true, $touched !== $seen['key'], 'The key moves with the stat.' );
$fixture->link['revision'] = 2;
linked_same( true, $touched !== $fixture->service()->inspect( $fixture->version() )['key'], 'And with the link revision.' );

// Different content of the same size: what the item is decides.
foreach ( array( true, false ) as $full_hash ) {
	$fixture = linked_reset();
	$fixture->accept( $full_hash );
	$before = $fixture->service()->inspect( $fixture->version() )['key'];
	$fixture->write( "%PDF-1.7 replaced content\n", 1700000900 );
	linked_same( array( 'changed', null, null ), linked_read( $fixture ), 'Changed bytes under a published item are not served.' );
	$fixture->item = (object) array(
		'status'     => 'draft',
		'visibility' => 'public',
	);
	linked_same( array( 'ok', "%PDF-1.7 replaced content\n", 26 ), linked_read( $fixture ), 'A draft follows the file.' );
	linked_same( true, $before !== $fixture->service()->inspect( $fixture->version() )['key'], 'The key changes with the bytes.' );
	$fixture->item = (object) array(
		'status'     => 'publish',
		'visibility' => 'private',
	);
	linked_same( 'ok', linked_state( $fixture ), 'A private item follows the file.' );
	$fixture->item = null;
	linked_same( 'unavailable', linked_state( $fixture ), 'An unreadable item serves nothing changed.' );
}
$fixture = linked_reset();
$fixture->write( 'shorter', 1700000900 );
linked_same( 'changed', linked_state( $fixture ), 'A different size is a change.' );

$fixture                     = linked_reset();
$fixture->link['link_state'] = 'held';
linked_same( 'changed', linked_state( $fixture ), 'A held link waits for review.' );
$fixture->link['link_state'] = 'missing';
linked_same( 'ok', linked_state( $fixture ), 'A file marked missing may be back.' );

// Missing, and a folder that does not answer.
$fixture = linked_reset();
unlink( $fixture->path() );
linked_same( 'missing', linked_state( $fixture ), 'The folder answers without the file.' );
rmdir( $fixture->root . '/shelf' );
linked_same( 'unavailable', linked_state( $fixture ), 'A source folder that is gone proves nothing.' );
rmdir( $fixture->root );
linked_same( 'unavailable', linked_state( $fixture ), 'An unmounted root is unavailable.' );

// Containment.
$fixture = linked_reset();
file_put_contents( $fixture->base . '/outside.pdf', (string) file_get_contents( $fixture->path() ) );
unlink( $fixture->path() );
symlink( $fixture->base . '/outside.pdf', $fixture->path() );
linked_same( array( 'unavailable', null, null ), linked_read( $fixture ), 'A symlink is not followed.' );

$fixture                = linked_reset();
$fixture->configuration = array( 'mount_alias' => 'books' );
file_put_contents( $fixture->base . '/outside.pdf', 'outside' );
foreach ( array( '../outside.pdf', 'shelf/../../outside.pdf', $fixture->base . '/outside.pdf' ) as $locator ) {
	$fixture->locator = $locator;
	linked_same( 'unavailable', linked_state( $fixture ), "The locator {$locator} leaves the root." );
}
$fixture                          = linked_reset();
$fixture->configuration['folder'] = 'other';
linked_same( 'unavailable', linked_state( $fixture ), 'A file outside the source\'s folder is not read.' );
foreach ( array( '', 'shelf/' ) as $directory ) {
	$fixture = linked_reset();
	touch( $fixture->root . '/' . $directory . '.ocdata' );
	linked_same( 'unavailable', linked_state( $fixture ), 'A Nextcloud data directory is never read.' );
}

// Swapped between the check and the open: the hook runs after the stat was taken.
$fixture = linked_reset();
touch( $fixture->path(), 1700000500 );
linked_same( 'ok', linked_state( $fixture ), 'The touched file is remembered.' );
$GLOBALS['linked_on_transient'] = static function () use ( $fixture ): void {
	rename( $fixture->path(), $fixture->path() . '.old' );
	file_put_contents( $fixture->path(), 'something else entirely' );
};
linked_same( array( 'unavailable', null, null ), linked_read( $fixture ), 'Bytes come only from the file that was checked.' );

// Links.
$fixture                          = linked_reset();
$fixture->link['item_version_id'] = 112;
linked_same( 'unavailable', linked_state( $fixture ), 'A link that belongs to another version is not followed.' );
$fixture               = linked_reset();
$version               = $fixture->version();
$version->source_value = '00000000-0000-4000-8000-000000000000';
linked_same( 'missing', $fixture->service()->inspect( $version )['state'], 'A file whose source was removed reads as a file that is gone.' );
linked_same( 'missing', $fixture->service()->open( $version )['state'], 'Opening it says the same.' );
$fixture->unreadable = true;
linked_same( 'unavailable', $fixture->service()->inspect( $version )['state'], 'A link that cannot be read says nothing of the file.' );

// No answer says where the file is.
$fixture = linked_reset();
foreach ( array( $fixture->service()->inspect( $fixture->version() ), Free_Library_Linked_File_Service::refusal( 'missing' ) ) as $answer ) {
	$text = var_export( $answer, true );
	linked_same( false, str_contains( $text, $fixture->base ) || str_contains( $text, 'shelf' ) || str_contains( $text, 'books' ), 'No path, locator or alias.' );
}
foreach ( array(
	'changed'     => 409,
	'missing'     => 404,
	'unavailable' => 503,
) as $state => $status ) {
	linked_same( $status, Free_Library_Linked_File_Service::refusal( $state )->get_error_data()['status'], "Status of {$state}." );
}

echo "Linked file service contract tests passed.\n";

<?php
/**
 * Scanning a folder of Google Drive (ADR-0229): the chain of jobs over it, with the real client, stores and jobs.
 *
 * @package FreeLibrary
 */

require __DIR__ . '/fixtures/source-connector-bootstrap.php';
$temp = realpath( getenv( 'TMPDIR' ) ? getenv( 'TMPDIR' ) : '/tmp' ) . '/fl-drive-scan-' . bin2hex( random_bytes( 6 ) );
mkdir( $temp . '/tmp', 0700, true );
putenv( "TMPDIR={$temp}/tmp" );
require __DIR__ . '/fixtures/source-reconciliation-world.php';
require __DIR__ . '/fixtures/source-scan-chain.php';
require __DIR__ . '/fixtures/drive-in-memory.php';
$includes = dirname( __DIR__ ) . '/free-library/includes/';
foreach ( array( 'source-http', 'drive-client', 'source-opener', 'source-proposal-store', 'source-discovery-job-handler', 'source-analysis-job-handler', 'source-matching-job-handler' ) as $name ) {
	require_once $includes . "core/class-free-library-{$name}.php";
}
require_once $includes . 'free-library-language-normalization.php';
defined( 'HOUR_IN_SECONDS' ) || define( 'HOUR_IN_SECONDS', 3600 );
function delete_transient( string $key ): bool {
	unset( $GLOBALS['transients'][ $key ] );
	return true;
}
register_shutdown_function( static function () use ( $temp ): void { model_clean( $temp ); } );

$drive = new Drive_In_Memory();
$drive->add( 'root-of-the-drive', 'My Drive', 'nobody', null );
$drive->add( 'folder-of-the-books-00000', 'Books', 'root-of-the-drive', null );
$drive->add( 'folder-of-old-books-000000', 'Old', 'folder-of-the-books-00000', null );
$drive->add( 'id-of-the-first-copy-00000', 'Emma.txt', 'folder-of-the-books-00000', 'first copy', array( 'createdTime' => '2025-01-01T00:00:00.000Z' ) );
$drive->add( 'id-of-the-other-copy-00000', 'Emma.txt', 'folder-of-the-books-00000', 'the other one' );
$drive->add( 'id-of-an-old-book-00000000', 'Either/Or.txt', 'folder-of-old-books-000000', 'an old book' );
$drive->add( 'id-of-a-file-elsewhere-000', 'Taxes.txt', 'root-of-the-drive', 'not a book' );
$drive->page = 1;

$root     = 'root-of-the-drive';
$client   = static function () use ( $drive, &$root ): Free_Library_Drive_Client {
	return new Free_Library_Drive_Client( $root, static fn(): string => 'a-token', $drive );
};
$source   = array(
	'source_id'                => MODEL_SOURCE,
	'source_type'              => 'gdrive',
	'configuration_generation' => 1,
);
$place    = array(
	'account' => 'reader@example.org',
	'root'    => 'root-of-the-drive',
	'folder'  => 'Books',
);
$registry = new class( $source, $place ) {
	public function __construct( private array $source, private array $place ) {}
	public function read_configuration(): array {
		return array(
			'state'         => 'ok',
			'reason_code'   => 'accepted',
			'source'        => $this->source + array(
				'label'   => 'Drive',
				'enabled' => true,
			),
			'configuration' => $this->place,
		);
	}
};
$opener   = new Free_Library_Source_Opener( static fn() => null, static fn(): array => array( 'client' => $client() ) );
$opened   = static fn(): Free_Library_Source_Files => $opener->open( $source, $place )['files'];
$chain    = new Source_Scan_Chain( new Model_World( $temp ), $opener, $opened, $registry );
$found    = static fn(): array => array_column( $chain->world->all( "SELECT o.locator_ref, a.state, a.full_hash FROM wp_free_library_source_objects o LEFT JOIN wp_free_library_source_object_analyses a ON a.source_object_id = o.id WHERE o.observation_state = 'available' ORDER BY o.locator_ref" ), 'full_hash', 'locator_ref' );
$hashes   = static fn( array $files ): array => array_map( static fn( string $bytes ): string => hash( 'xxh128', $bytes ), $files );
$old      = 'Books/Old/Either_Or [id-of-an-old-book-00000000].txt';
$second   = 'Books/Emma [id-of-the-other-copy-00000].txt';

connector_same( 'done', $chain->scan(), 'A first scan runs to the end: ' . json_encode( $chain->ran ) );
connector_same( $hashes( array( $second => 'the other one', 'Books/Emma.txt' => 'first copy', $old => 'an old book' ) ), $found(), 'Every file below the folder is found and read, and nothing beside it.' );
$drive->asked = array();
connector_same( 'done', $chain->scan(), 'A second scan.' );
connector_same( array(), preg_grep( '/^bytes /', $drive->asked ), 'What has not changed is not read again.' );
$drive->add( 'id-of-the-first-copy-00000', 'Emma.txt', 'folder-of-the-books-00000', 'a new edition', array( 'createdTime' => '2025-01-01T00:00:00.000Z' ) );
$drive->files['id-of-an-old-book-00000000']['trashed'] = true;
connector_same( 'done', $chain->scan(), 'A third, after changes.' );
connector_same( $hashes( array( $second => 'the other one', 'Books/Emma.txt' => 'a new edition' ) ), $found(), 'What is new is read, and what is in the bin is gone.' );

// Another account is connected: the scan ends as with a wrong password, and nothing counts as missing.
$root = 'root-of-another-drive';
connector_same( 'source_discovery fail', $chain->scan(), 'Another account.' );
connector_same( '2', (string) $chain->world->all( "SELECT COUNT(*) AS n FROM wp_free_library_source_objects WHERE observation_state = 'available' AND locator_ref LIKE 'Books/Emma%'" )[0]['n'], 'The files are still known.' );
connector_same( array(), glob( $temp . '/tmp/cl-*' ), 'No temporary file stays.' );

echo "PASS: scanning a folder of Google Drive\n";

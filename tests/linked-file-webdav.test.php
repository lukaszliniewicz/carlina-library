<?php
/**
 * Contract for reading in place from a source on another server: ranges, what is
 * asked of the server and how often, and that only the accepted bytes leave it.
 * Run once for a WebDAV server and once for a bucket, whose HEAD counts as the look.
 *
 * @package FreeLibraryTests
 */

// phpcs:disable WordPress.Files.FileName, Squiz.Commenting, Generic.Commenting, Universal.Files, Generic.Files -- Standalone contract doubles, not shipped code.

require_once __DIR__ . '/fixtures/source-connector-bootstrap.php';
require_once __DIR__ . '/fixtures/linked-webdav-body.php';

function __( $text ) {
	return $text;
}
function get_transient( $key ) {
	return $GLOBALS['dav_transients'][ $key ] ?? false;
}
function set_transient( $key, $value, $seconds ) {
	$GLOBALS['dav_transients'][ $key ] = $value;
	$GLOBALS['dav_transient_writes'][] = array( $value, $seconds );
	return true;
}
function delete_transient( $key ) {
	unset( $GLOBALS['dav_transients'][ $key ] );
	return true;
}

define( 'CARLINA_LIBRARY_ALLOWED_HOSTS', array( '127.0.0.1' ) );

$includes = dirname( __DIR__ ) . '/free-library/includes/';
require_once $includes . 'services/class-free-library-linked-file-service.php';
require_once $includes . 'core/class-free-library-webdav-client.php';
require_once $includes . 'core/class-free-library-s3-client.php';
require_once $includes . 'core/class-free-library-remote-source-files.php';

const DAV_UUID  = '00000000-0000-4000-8000-0000000000aa';
const DAV_MB    = 1048576;
const DAV_PIECE = 4 * DAV_MB;

$type                   = $argv[1] ?? 'webdav';
list( $port, $log )     = connector_server( 's3' === $type ? 's3-test-server.php' : 'webdav-test-server.php' );
$GLOBALS['dav_type'] = $type;
$GLOBALS['dav_port'] = $port;
$GLOBALS['dav_log']  = $log;
register_shutdown_function(
	static function () use ( $log ): void {
		if ( is_file( $log . '.linked' ) ) {
			unlink( $log . '.linked' );
		}
	}
);

/** The link, source and item in memory; the file on the test server. */
final class Dav_Fixture {
	/** @var array<string,mixed> */
	public $server = array(
		'down'  => 0,
		'files' => array(),
	);
	/** @var array<string,mixed> */
	public $link;
	/** @var string */
	public $locator = 'shelf/a book.pdf';
	/** @var object */
	public $item;
	/** @var bool Whether the source has a usable credential. */
	public $credential = true;
	/** @var array<string,mixed>|null What reading the whole file answers. */
	public $whole;
	/** @var int */
	public $whole_reads = 0;
	/** @var int */
	public $glances = 0;
	/** @var int */
	public $releases = 0;

	public function __construct( int $size = 26, string $seed = 'A' ) {
		$GLOBALS['dav_transients']       = array();
		$GLOBALS['dav_transient_writes'] = array();
		file_put_contents( $GLOBALS['dav_log'], '' );
		$this->item = (object) array(
			'status'     => 'publish',
			'visibility' => 'public',
		);
		$this->put( $size, $seed, '"v1"' );
		$body       = linked_webdav_body( $seed, $size );
		$this->link = array(
			'link_uuid'         => DAV_UUID,
			'item_version_id'   => 111,
			'link_state'        => 'current',
			'revision'          => 1,
			'accepted_evidence' => array(
				'size_bytes'         => $size,
				'etag_fingerprint'   => Free_Library_Remote_Source_Files::fingerprint( array( 'etag' => '"v1"' ) ),
				'sample_fingerprint' => hash( 'xxh128', $size . "\0" . $body ),
				'full_hash'          => hash( 'xxh128', $body ),
			),
		);
	}

	public function put( int $size, string $seed, string $etag ): void {
		$this->server['files']['shelf/a book.pdf'] = array(
			'size' => $size,
			'seed' => $seed,
			'etag' => $etag,
		);
		$this->write();
	}

	public function down( int $status ): void {
		$this->server['down'] = $status;
		$this->write();
	}

	public function write(): void {
		file_put_contents( $GLOBALS['dav_log'] . '.linked', json_encode( $this->server ) );
	}

	public function version(): object {
		return (object) array(
			'id'           => 111,
			'item_id'      => 41,
			'source_type'  => 'source_object',
			'source_value' => DAV_UUID,
		);
	}

	public function service(): Free_Library_Linked_File_Service {
		return new Free_Library_Linked_File_Service(
			array(
				'link_store'      => $this,
				'source_registry' => $this,
				'item'            => function () {
					return $this->item;
				},
				'remote_client'   => function ( string $type ): array {
					connector_same( $GLOBALS['dav_type'], $type, 'The client of its type.' );
					if ( ! $this->credential ) {
						return array( 'refusal' => 'credential_missing' );
					}
					$server = 'http://127.0.0.1:' . $GLOBALS['dav_port'];
					return array(
						'client' => 's3' === $GLOBALS['dav_type']
							? new Free_Library_S3_Client( $server, 'eu-test-1', 'linked', 'path', 'AKIDTEST', 'test+secret/key', Free_Library_Source_Composition::http() )
							: new Free_Library_WebDAV_Client( $server . '/dav/linked/', 'u', 'app password', Free_Library_Source_Composition::http() ),
					);
				},
				'source_files'    => function () {
					return $this;
				},
			)
		);
	}

	public function read_location( array $command ): array {
		return array(
			'state'       => 'ok',
			'link'        => $this->link,
			'locator'     => $this->locator,
			'source_uuid' => '00000000-0000-4000-8000-0000000000bb',
		);
	}

	public function read_configuration( array $command ): array {
		return array(
			'state'         => 'ok',
			'source'        => array(
				'source_type'              => $GLOBALS['dav_type'],
				'enabled'                  => false,
				'configuration_generation' => 1,
			),
			'configuration' => array( 'folder' => 'shelf' ),
		);
	}

	/** As Free_Library_Source_Files::glance(). */
	public function glance( string $locator, int $size, string $fingerprint, callable $look ): array {
		++$this->glances;
		$read = $this->read( $locator, $size, $fingerprint );
		--$this->whole_reads;
		unset( $read['full_hash'] );
		return $read + array( 'found' => $look( array(), static fn(): ?string => null ) );
	}

	/** As Free_Library_Source_Files::read(), for the file as the server has it now. */
	public function read( string $locator, int $size, string $fingerprint ): array {
		++$this->whole_reads;
		if ( null !== $this->whole ) {
			return $this->whole;
		}
		$file = $this->server['files'][ $locator ];
		$body = linked_webdav_body( $file['seed'], $file['size'] );
		return array(
			'state'              => 'ok',
			'size'               => $file['size'],
			'sample_fingerprint' => hash( 'xxh128', $file['size'] . "\0" . $body ),
			'full_hash'          => hash( 'xxh128', $body ),
		);
	}

	public function release(): void {
		++$this->releases;
	}
}

/** Requests the server has had since the last call, by method; the ranges asked under `ranges`. */
function dav_requests(): array {
	$seen = array(
		'PROPFIND' => 0,
		'GET'      => 0,
		'ranges'   => array(),
	);
	foreach ( file( $GLOBALS['dav_log'], FILE_IGNORE_NEW_LINES ) as $line ) {
		list( $method, $rest ) = explode( ' ', $line, 2 );
		if ( 'RANGE' === $method ) {
			$seen['ranges'][] = substr( $rest, 6 );
		} else {
			++$seen[ $method ];
		}
	}
	file_put_contents( $GLOBALS['dav_log'], '' );
	return $seen;
}

/** Status of a refusal, or 200. */
function dav_status( ?WP_Error $refused ): int {
	return null === $refused ? 200 : $refused->get_error_data()['status'];
}

/** Open a file and send one range as the controllers do. */
function dav_send( Dav_Fixture $fixture, int $start = 0, ?int $length = null ): array {
	$opened = $fixture->service()->open( $fixture->version() );
	if ( 'ok' !== $opened['state'] ) {
		return array( dav_status( Free_Library_Linked_File_Service::refusal( $opened['state'] ) ), '' );
	}
	$file    = $opened['file'];
	$refused = $file->ready( $start, $length ?? $opened['size'] - $start );
	$bytes   = '';
	while ( null === $refused && '' !== ( $piece = $file->piece() ) ) {
		$bytes .= $piece;
	}
	$file->close();
	return array( dav_status( $refused ), $bytes );
}

// The accepted file: one look, then one request for each range.
$fixture = new Dav_Fixture();
$body    = linked_webdav_body( 'A', 26 );
connector_same( array( 200, $body ), dav_send( $fixture ), 'A paused source is read, spaces in the name and all.' );
connector_same(
	array(
		'PROPFIND' => 1,
		'GET'      => 1,
		'ranges'   => array( '0-25' ),
	),
	dav_requests(),
	'One look and one range.'
);
foreach ( array(
	'start'    => array( 0, 4, '0-3' ),
	'end'      => array( 22, 4, '22-25' ),
	'one byte' => array( 7, 1, '7-7' ),
	// sabre/dav reads a last byte of 0 as the end, so the client asks for two.
	'first'    => array( 0, 1, 's3' === $type ? '0-0' : '0-1' ),
) as $case => $range ) {
	connector_same( array( 200, substr( $body, $range[0], $range[1] ) ), dav_send( $fixture, $range[0], $range[1] ), "Range at the {$case}." );
	connector_same(
		array(
			'PROPFIND' => 0,
			'GET'      => 1,
			'ranges'   => array( $range[2] ),
		),
		dav_requests(),
		"The ETag is remembered: {$case}."
	);
}
connector_same( 300, $GLOBALS['dav_transient_writes'][0][1], 'For five minutes.' );
connector_same( array( 200, '' ), dav_send( $fixture, 0, 0 ), 'No bytes.' );
connector_same( 0, dav_requests()['GET'], 'No bytes are asked for.' );
$seen = $fixture->service()->inspect( $fixture->version() );
connector_same( array( 'ok', 26, 64, 0 ), array( $seen['state'], $seen['size'], strlen( $seen['key'] ), $seen['retry_after'] ), 'Inspection gives size and key.' );
connector_assert( ! str_contains( var_export( $GLOBALS['dav_transients'], true ), 'password' ), 'No credential is remembered.' );

// Pieces: at most 1 MB first and 4 MB after it.
$size    = 9 * DAV_MB + 5;
$fixture = new Dav_Fixture( $size );
list( $status, $bytes ) = dav_send( $fixture );
connector_assert( 200 === $status && linked_webdav_body( 'A', $size ) === $bytes, 'A large file arrives whole.' );
connector_same( array( '0-' . ( DAV_MB - 1 ), DAV_MB . '-' . ( DAV_MB + DAV_PIECE - 1 ), ( DAV_MB + DAV_PIECE ) . '-' . ( DAV_MB + 2 * DAV_PIECE - 1 ), ( DAV_MB + 2 * DAV_PIECE ) . '-' . ( $size - 1 ) ), dav_requests()['ranges'], 'The pieces.' );

// A reader that hangs up: nothing more is asked for.
$file = $fixture->service()->open( $fixture->version() )['file'];
$file->ready( 0, $size );
$file->piece();
$file->close();
connector_same( 1, dav_requests()['GET'], 'Only the piece that was taken.' );

// The server goes away after the first byte: the range ends short.
$file = $fixture->service()->open( $fixture->version() )['file'];
connector_same( null, $file->ready( 0, $size ), 'The first piece is there.' );
connector_same( DAV_MB, strlen( $file->piece() ), 'And is sent.' );
$fixture->down( 502 );
connector_same( '', $file->piece(), 'A later piece that fails ends the range.' );
connector_same( '', $file->piece(), 'For good.' );

// The file changes between two pieces: nothing of the new one is sent.
$fixture->down( 0 );
$file = $fixture->service()->open( $fixture->version() )['file'];
$file->ready( 0, $size );
$file->piece();
$fixture->put( $size, 'B', '"v2"' );
connector_same( '', $file->piece(), 'No byte of another version.' );

// Before the first byte: a server that is away, and a busy one that says how long.
foreach ( array(
	502 => 0,
	503 => 7,
) as $down => $wait ) {
	$fixture = new Dav_Fixture();
	$file    = $fixture->service()->open( $fixture->version() )['file'];
	$fixture->down( $down );
	$refused = $file->ready( 0, 26 );
	connector_same( 503, dav_status( $refused ), "Status {$down} before the first byte." );
	connector_same( $wait, $refused->get_error_data()['retry_after'] ?? 0, 'The wait the server named.' );
	$GLOBALS['dav_transients'] = array();
	$seen                      = $fixture->service()->inspect( $fixture->version() );
	connector_same( array( 'unavailable', $wait ), array( $seen['state'], $seen['retry_after'] ), "Status {$down} at the look." );
	connector_same( array(), $GLOBALS['dav_transients'], 'A passing trouble is not remembered.' );
}
$fixture             = new Dav_Fixture();
$fixture->credential = false;
connector_same( 'unavailable', $fixture->service()->inspect( $fixture->version() )['state'], 'No credential.' );
$fixture = new Dav_Fixture();
$fixture->down( 401 );
connector_same( 'unavailable', $fixture->service()->inspect( $fixture->version() )['state'], 'A refused password.' );

// Missing, and a folder that does not answer.
$fixture                  = new Dav_Fixture();
$fixture->server['files'] = array( 'shelf/other.pdf' => array() );
$fixture->write();
connector_same( 404, dav_send( $fixture )[0], 'The folder answers without the file.' );
connector_same( 20, end( $GLOBALS['dav_transient_writes'] )[1], 'A file put back is found again soon.' );
$fixture->server['files'] = array();
$fixture->write();
$GLOBALS['dav_transients'] = array();
connector_same( 'unavailable', $fixture->service()->inspect( $fixture->version() )['state'], 'A source folder that is gone proves nothing.' );

// Touched: the content is compared once and the answer kept for a day.
$fixture = new Dav_Fixture();
$fixture->put( 26, 'A', '"v2"' );
connector_same( 200, dav_send( $fixture )[0], 'Same content under a new ETag.' );
$GLOBALS['dav_transients'] = array_filter( $GLOBALS['dav_transients'], 'is_string' );
connector_same( 200, dav_send( $fixture )[0], 'And when it is looked at again.' );
connector_same( array( 1, 1 ), array( $fixture->whole_reads, $fixture->releases ), 'Fetched once and released.' );

// Changed, seen at the look or only by the range, which looks again.
foreach ( array( false, true ) as $remembered ) {
	$fixture = new Dav_Fixture();
	if ( $remembered ) {
		$fixture->service()->inspect( $fixture->version() );
	}
	$fixture->put( 26, 'B', '"v2"' );
	connector_same( array( 409, '' ), dav_send( $fixture ), 'A published item never gets other bytes.' );
	$fixture->item->status = 'draft';
	connector_same( array( 200, linked_webdav_body( 'B', 26 ) ), dav_send( $fixture ), 'A draft follows the file, under the same memory.' );
	$fixture->item->status = 'publish';
	connector_same( 409, dav_send( $fixture )[0], 'Publication is asked about every time.' );
}
// A draft whose file changes under a remembered ETag gets the new one at once, if the size holds.
$fixture               = new Dav_Fixture();
$fixture->item->status = 'draft';
dav_send( $fixture );
$fixture->put( 26, 'B', '"v2"' );
connector_same( array( 200, linked_webdav_body( 'B', 26 ) ), dav_send( $fixture ), 'Looked again, once, before the first byte.' );
$fixture->put( 30, 'C', '"v3"' );
connector_same( 503, dav_send( $fixture )[0], 'The range was worked out for the old size.' );
connector_same( array( 200, linked_webdav_body( 'C', 30 ) ), dav_send( $fixture ), 'The next request has the new one.' );

// A file that moved after it was opened, and whose link follows it, is read at its new place.
$fixture = new Dav_Fixture();
$file    = $fixture->service()->open( $fixture->version() )['file'];

$fixture->locator         = 'shelf/moved.pdf';
$fixture->server['files'] = array( 'shelf/moved.pdf' => $fixture->server['files']['shelf/a book.pdf'] );
$fixture->write();
connector_same( null, $file->ready( 0, 26 ), 'Found again.' );
connector_same( linked_webdav_body( 'A', 26 ), $file->piece(), 'From the new place.' );

// Only other content is a change. What cannot be compared is not available.
$fixture = new Dav_Fixture();
$fixture->put( 26, 'A', '"v2"' );
$fixture->whole = array( 'state' => 'read_failed' );
connector_same( 503, dav_send( $fixture )[0], 'An unreadable file of a published item.' );
connector_same( 20, end( $GLOBALS['dav_transient_writes'] )[1], 'It is compared again soon.' );
$GLOBALS['dav_transients'] = array();
$fixture->whole            = array( 'state' => 'unreachable' );
connector_same( 503, dav_send( $fixture )[0], 'A server that went away during the comparison.' );
connector_same( array(), $GLOBALS['dav_transients'], 'Which is asked again.' );
$fixture = new Dav_Fixture();
$fixture->put( 27, 'A', '"v2"' );
connector_same( 409, dav_send( $fixture )[0], 'Another size is a change.' );
connector_same( 0, $fixture->whole_reads, 'Without fetching anything.' );
$fixture = new Dav_Fixture();
$fixture->link['accepted_evidence']['size_bytes'] = Free_Library_Remote_Source_Files::MAX_FETCH_BYTES + 1;
$fixture->put( Free_Library_Remote_Source_Files::MAX_FETCH_BYTES + 1, 'A', '"v2"' );
$fixture->whole = array(
	'state'              => 'ok',
	'size'               => Free_Library_Remote_Source_Files::MAX_FETCH_BYTES + 1,
	'full_hash'          => null,
	'sample_fingerprint' => $fixture->link['accepted_evidence']['sample_fingerprint'],
);
connector_same( 'unavailable', $fixture->service()->inspect( $fixture->version() )['state'], 'Samples of a large file do not prove a full hash.' );
$fixture->item->status = 'draft';
connector_same( 'ok', $fixture->service()->inspect( $fixture->version() )['state'], 'A draft follows it.' );
$fixture->item->status                           = 'publish';
$fixture->link['accepted_evidence']['full_hash'] = null;
$GLOBALS['dav_transients']                       = array();
$read = $fixture->whole_reads;
connector_same( 'ok', $fixture->service()->inspect( $fixture->version() )['state'], 'They do where samples were accepted.' );
// As of a recording, whose samples stand in for its hash.
$fixture->link['accepted_evidence']['full_hash'] = $fixture->link['accepted_evidence']['sample_fingerprint'];
$GLOBALS['dav_transients']                       = array();
connector_same( 'ok', $fixture->service()->inspect( $fixture->version() )['state'], 'And where they stand in for the hash.' );
connector_same( array( 2, $read ), array( $fixture->glances, $fixture->whole_reads ), 'Which fetches the samples only.' );
$fixture->whole['sample_fingerprint'] = str_repeat( '0', 64 );
$GLOBALS['dav_transients']            = array();
connector_same( 'changed', $fixture->service()->inspect( $fixture->version() )['state'], 'Other samples are a change.' );

// A held link is answered without a request.
$fixture                     = new Dav_Fixture();
$fixture->link['link_state'] = 'held';
connector_same( 409, dav_send( $fixture )[0], 'A held link.' );
connector_same( 0, dav_requests()['PROPFIND'], 'Nothing is asked.' );

echo "Linked file contract tests passed for {$type}.\n";

// The same contract for a bucket, in a process of its own.
if ( 'webdav' === $type ) {
	passthru( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' s3', $status );
	exit( $status );
}

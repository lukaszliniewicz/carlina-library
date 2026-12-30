<?php
/**
 * Contract coverage for importing a catalogue file: the reading, the upload,
 * the stored works, the job that reads them and the clean-up.
 *
 * @package FreeLibrary
 */

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );

function is_multisite(): bool {
	return false;
}
function get_current_blog_id(): int {
	return 1;
}
$GLOBALS['import_options'] = array();
function get_option( string $name, mixed $fallback = false ): mixed {
	return array_key_exists( $name, $GLOBALS['import_options'] ) ? $GLOBALS['import_options'][ $name ] : $fallback;
}
function update_option( string $name, mixed $value, mixed $autoload = null ): bool {
	$GLOBALS['import_options'][ $name ] = $value;
	return true;
}
function delete_option( string $name ): bool {
	unset( $GLOBALS['import_options'][ $name ] );
	return true;
}
$GLOBALS['import_users'] = array( 1 => (object) array( 'ID' => 1, 'display_name' => 'Admin' ), 6 => (object) array( 'ID' => 6, 'display_name' => 'Contributor' ) );
function get_userdata( int $user ): object|false {
	return $GLOBALS['import_users'][ $user ] ?? false;
}
function user_can( int $user, string $capability ): bool {
	return 1 === $user || ( 6 === $user && 'edit_posts' === $capability );
}

require_once __DIR__ . '/fixtures/source-store-fake-wpdb.php';
require_once __DIR__ . '/fixtures/source-service-fakes.php';
$includes = dirname( __DIR__ ) . '/free-library/includes';
require_once $includes . '/core/class-free-library-catalogue-work-matcher.php';
require_once $includes . '/core/class-free-library-catalogue-import-store.php';
require_once $includes . '/core/class-free-library-catalogue-import-job-handler.php';
require_once $includes . '/services/class-free-library-catalogue-import-service.php';

function check( bool $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

/** A CSV of numbered books. */
function books( int $count ): string {
	$csv = "Title,Author\n";
	for ( $number = 1; $number <= $count; $number++ ) {
		$csv .= "Book {$number},Ann Example\n";
	}
	return $csv;
}

// What the Library makes of a file.
$read = Free_Library_Catalogue_File::reading( "Title,Author,ISBN\nOne,Ann Example,\n,Nobody,\nTwo,,\n" );
check( 'ok' === $read['state'] && 'csv' === $read['format'] && 'utf-8' === $read['encoding'], 'a CSV file is read' );
check( 2 === $read['records'] && 1 === $read['left_out'], 'a record without a title is counted and left out' );
check( 'One' === $read['examples'][0]['title'] && 'book' === $read['examples'][0]['item_type'] && false === $read['examples'][0]['needs_check'] && true === $read['examples'][1]['needs_check'], 'examples carry the type and whether to check' );
check( array( 'title', 'authors', 'isbn' ) === array_column( $read['layout']['columns'], 'field' ), 'columns are recognised' );
check( 5 === count( Free_Library_Catalogue_File::reading( books( 7 ) )['examples'] ), 'five examples at most' );
$unnamed = Free_Library_Catalogue_File::reading( "Title,Author\nOne,Ann\n", array( 'fields' => array( 'nothing', 'authors' ) ) );
check( 'ok' === $unnamed['state'] && 0 === $unnamed['records'] && array() === $unnamed['examples'], 'a file without a title column is a reading, not a refusal' );
$other = Free_Library_Catalogue_File::reading( "Title;Author\nOne;Ann\n", array( 'delimiter' => ',', 'fields' => array( 'title', 'authors' ) ) );
check( 1 === count( $other['layout']['columns'] ), 'fields chosen for another number of columns are guessed again' );
foreach ( array( "PK\x03\x04rest" => 'spreadsheet_file', "\xD0\xCF\x11\xE0rest" => 'spreadsheet_file', '' => 'format_unknown', "\x00\x01\x02\x00\x00" => 'format_unknown', "title\n" . str_repeat( 'a,', 30000 ) => 'format_unknown' ) as $bytes => $code ) {
	$refused = Free_Library_Catalogue_File::reading( (string) $bytes );
	check( 'error' === $refused['state'] && $code === $refused['code'], "refused as {$code}" );
}
check( 'too_many_works' === Free_Library_Catalogue_File::reading( books( Free_Library_Catalogue_File::MAX_WORKS + 1 ) )['code'], 'too many works are refused' );
foreach ( array( array( 'encoding' => 'ebcdic' ), array( 'delimiter' => ':' ), array( 'has_heading' => 1 ), array( 'fields' => array( 'mood' ) ), array( 'more' => 1 ) ) as $choices ) {
	check( 'invalid_request' === Free_Library_Catalogue_File::reading( books( 1 ), $choices )['code'], 'a choice of the wrong kind is refused' );
}

// The configuration.
$configuration = array(
	'file'       => str_repeat( 'a', 32 ),
	'name'       => 'books.csv',
	'size_bytes' => 10,
	'sha256'     => str_repeat( 'b', 64 ),
	'format'     => 'csv',
	'encoding'   => 'utf-8',
	'layout'     => array( 'delimiter' => ',', 'has_heading' => true, 'fields' => array( 'title', 'authors' ) ),
	'records'    => 3,
	'left_out'   => 0,
);
$handler = new Free_Library_Catalogue_Configuration_Handler();
check( 'accepted' === $handler->normalize( $configuration )['state'], 'a configuration is accepted' );
foreach ( array( array( 'file' => '../secrets' ), array( 'records' => 0 ), array( 'format' => 'ris' ), array( 'extra' => 1 ), array( 'layout' => array( 'delimiter' => ',' ) ) ) as $change ) {
	check( 'rejected' === $handler->normalize( $change + $configuration )['state'], 'a configuration that is not one is rejected' );
}
check( array( 2, 3 ) === array_column( iterator_to_array( Free_Library_Catalogue_File::records( books( 3 ), $configuration, 1 ), false ), 'number' ), 'works are yielded after a record' );

// Uploads, over a folder that stands for the protected root.
$root = sys_get_temp_dir() . '/catalogue-import-' . bin2hex( random_bytes( 6 ) );
mkdir( $root, 0700 );
$storage = new class( $root ) {
	public function __construct( private string $root ) {}
	public function protected_folder( string $name, bool $create ): ?string {
		$folder = $this->root . '/' . $name;
		if ( ! is_dir( $folder ) && ( ! $create || ! mkdir( $folder, 0700, true ) ) ) {
			return null;
		}
		return $folder . '/';
	}
};
$uploads = new Free_Library_Catalogue_Uploads( $storage, static fn( string $from, string $to ): bool => rename( $from, $to ) );
$file    = static function ( string $content, string $name = 'books.csv', int $error = UPLOAD_ERR_OK ) use ( $root ): array {
	$path = $root . '/tmp' . bin2hex( random_bytes( 6 ) );
	file_put_contents( $path, $content );
	return array( 'name' => $name, 'tmp_name' => $path, 'error' => $error );
};
check( 'file_missing' === $uploads->accept( null, 1 )['code'], 'no file' );
check( 'file_too_large' === $uploads->accept( $file( 'x', 'a.csv', UPLOAD_ERR_INI_SIZE ), 1 )['code'], 'refused by PHP as too large' );
check( 'file_too_large' === $uploads->accept( $file( str_repeat( 'x', Free_Library_Catalogue_File::MAX_BYTES + 1 ) ), 1 )['code'], 'larger than the limit' );
check( 'file_unreadable' === $uploads->accept( $file( 'x', 'a.csv', UPLOAD_ERR_PARTIAL ), 1 )['code'], 'a partial upload' );
check( 'format_unknown' === $uploads->accept( $file( '' ), 1 )['code'], 'an empty file' );
$homeless = new Free_Library_Catalogue_Uploads( new class() {
	public function protected_folder(): ?string {
		return null;
	}
} );
check( 'no_private_folder' === $homeless->accept( $file( 'x' ), 1 )['code'], 'a server without the private folder' );
check( array() === $uploads->waiting(), 'a refused file is not kept' );
check( 'list.csv' === Free_Library_Catalogue_Uploads::clean_name( "../..\\a/b\\li\x07st.csv" ), 'a name has no path or control characters' );

$registry = new class() {
	public Source_Fake_Registry $fake;
	public function __construct() {
		$this->fake = new Source_Fake_Registry();
	}
	public function create( array $command ): array {
		$result = $this->fake->create( $command );
		$id     = $result['source']['source_id'];
		$this->fake->sources[ $id ]['created_at'] = '2026-12-23 10:00:00';
		return $result;
	}
	public function read_configuration( array $request ): array {
		return $this->fake->read_configuration( $request );
	}
	public function __call( string $name, array $args ) {
		return $this->fake->$name( ...$args );
	}
};

$db = new Source_Store_Fake_WPDB();
$report = array(
	'verified'              => true,
	'phase'                 => 'verify',
	'schema_version'        => 14,
	'target_schema_version' => 14,
	'status'                => 'verified',
	'phase_state'           => 'verified',
	'schema_state'          => 'ready',
	'marker_state'          => 'valid',
	'marker_status'         => 'ready',
	'marker_schema_version' => 14,
	'writes'                => array( 'tables' => array(), 'options' => array() ),
	'errors'                => array(),
);
$store  = new Free_Library_Catalogue_Import_Store( $db, 'wp_', static fn(): array => $report, static fn(): string => '2026-12-23 10:00:00' );
$jobs   = new Source_Fake_Job_Store();
$locks  = new Source_Fake_Lock();
$ports  = array(
	'uploads'         => $uploads,
	'source_registry' => $registry,
	'import_store'    => $store,
	'job_store'       => $jobs,
	'lock'            => $locks,
	'wake'            => static function (): void {},
	'may'             => static fn( int $actor ): bool => 5 !== $actor,
);
$service = new Free_Library_Catalogue_Import_Service( $ports );
// The fake registry numbers its sources; the double needs a row for each.
$row = static function () use ( $db, $registry ): void {
	$db->db->exec( 'DELETE FROM wp_free_library_catalogue_sources' );
	$number = 0;
	foreach ( array_keys( $registry->fake->sources ) as $uuid ) {
		$db->add_source( ++$number, $uuid );
	}
};

check( 'forbidden' === $service->upload( 5, $file( books( 1 ) ) )['code'], 'an account without the right uploads nothing' );
check( 'spreadsheet_file' === $service->upload( 1, $file( "PK\x03\x04x" ) )['code'] && array() === $uploads->waiting(), 'a spreadsheet is refused and not kept' );
$reading = $service->upload( 1, $file( books( 250 ), 'my books.csv' ) )['reading'];
check( 'my books.csv' === $reading['name'] && 250 === $reading['records'] && null === $reading['before'] && strlen( books( 250 ) ) === $reading['size_bytes'], 'an upload is answered with a reading' );
$upload = $reading['upload'];
check( 'upload_gone' === $service->reading( 2, $upload, array() )['code'], 'only the uploader goes on' );
check( 'forbidden' === $service->reading( 5, $upload, array() )['code'], 'reading needs the right' );
$choices = array( 'encoding' => 'utf-8', 'delimiter' => ',', 'has_heading' => true, 'fields' => array( 'title', 'authors' ) );
check( 'invalid_request' === $service->create( 1, $upload, '', $choices )['code'], 'an import has a name' );
check( 'invalid_request' === $service->create( 1, $upload, 'Books', array( 'fields' => $choices['fields'] ) )['code'], 'all four choices are sent' );
check( 'invalid_request' === $service->create( 1, $upload, 'Books', array( 'fields' => array( 'title' ) ) + $choices )['code'], 'fields for another file are refused' );
check( 'no_works' === $service->create( 1, $upload, 'Books', array( 'fields' => array( 'nothing', 'authors' ) ) + $choices )['code'], 'a file without titles is not imported' );
check( 'upload_gone' === $service->create( 2, $upload, 'Books', $choices )['code'], 'somebody else cannot import it' );
check( 'owner' === $service->create( 1, $upload, 'Books', $choices, 6 )['code'], 'an import cannot belong to somebody while own books are switched off' );
$GLOBALS['import_options']['free_library_own_works'] = 'on';
check( 'owner' === $service->create( 1, $upload, 'Books', $choices, 5 )['code'] && 'owner' === $service->create( 1, $upload, 'Books', $choices, 99 )['code'] && 0 === count( $registry->fake->sources ), 'the owner of an import must be an account that may own' );
$GLOBALS['import_options'] = array();
$made = $service->create( 1, $upload, 'Books', $choices );
check( 'ok' === $made['state'] && 1 === count( $jobs->enqueued ) && 'source_import' === $jobs->enqueued[0]['kind'], 'an import makes a source and queues its job' );
$source = $made['source_id'];
$GLOBALS['import_options']['free_library_own_works'] = 'on';
$owned_upload = $service->upload( 1, $file( books( 1 ) ) )['reading']['upload'];
$owned_made   = $service->create( 1, $owned_upload, 'Owned', $choices, 6 );
check( 'ok' === $owned_made['state'] && 6 === $GLOBALS['import_options']['free_library_source_owners'][ $owned_made['source_id'] ] && isset( $registry->fake->sources[ $owned_made['source_id'] ] ), 'an import may belong to an account that may own' );
unset( $registry->fake->sources[ $owned_made['source_id'] ] );
array_pop( $jobs->enqueued );
$GLOBALS['import_options'] = array();
$row();
check( $source === $service->create( 1, $upload, 'Books', $choices )['source_id'] && 1 === count( $registry->fake->sources ), 'asked twice, there is one source' );
check( 'upload_gone' === $service->reading( 1, $upload, array() )['code'], 'a file a source was made of is read no more' );
check( 'ok' === $service->delete_upload( 1, $upload )['state'] && null !== $uploads->bytes( $upload ), 'and is not deleted on request' );
$again = $service->upload( 1, $file( books( 250 ) ) )['reading'];
check( $source === $again['before']['source_id'] && 'Books' === $again['before']['label'] && '2026-12-23T10:00:00Z' === $again['before']['added_at'], 'the same file is said to have been here' );
$second = $again['upload'];
$service->delete_upload( 1, $second );
check( null === $uploads->bytes( $second ) && 'ok' === $service->delete_upload( 1, $second )['state'], 'a waiting file is deleted, also when it is gone' );

// The job.
$matcher = new class() {
	public bool $broken = false;
	public array $owners = array();
	public function match( array $works, ?int $owner = null ): ?array {
		check( count( $works ) <= Free_Library_Catalogue_Work_Matcher::MAX_WORKS, 'a batch fits the matcher' );
		$this->owners[] = $owner;
		return $this->broken ? null : array_map( static fn( array $work ): array => 'Book 2' === $work['fields']['title'] ? array( array( 'item_id' => 7, 'reason' => 'title_author' ) ) : array(), $works );
	}
};
$clock    = 0.0;
$cost     = 20.0;
$enqueued = array();
$job      = static function () use ( $registry, $store, $uploads, $matcher, &$clock, &$cost, &$enqueued ): array {
	$runner = new Free_Library_Catalogue_Import_Job_Handler(
		$registry,
		$store,
		$uploads,
		$matcher,
		static function ( array $command ) use ( &$enqueued ): array {
			$enqueued[] = $command;
			return array( 'state' => 'ok', 'reason_code' => 'accepted' );
		},
		static function () use ( &$clock, &$cost ): float {
			$now    = $clock;
			$clock += $cost;
			return $now;
		},
		static fn(): int => 1
	);
	$id = array_key_first( $registry->fake->sources );
	return $runner->handle( array( 'command' => Free_Library_Catalogue_Import_Job_Handler::build_command( $id, 1 ) ) );
};
$count = static fn(): int => (int) $db->db->querySingle( 'SELECT COUNT(*) FROM wp_free_library_source_proposals' );

$matcher->broken = true;
check( 'retry' === $job()['outcome'] && 0 === $count(), 'without matches nothing is written' );
$matcher->broken = false;
// Cut off between two writes of a batch: none of it stays.
$db->fail_after = 30;
check( 'retry' === $job()['outcome'] && 0 === $count(), 'a batch is written whole or not at all' );
$db->fail_after = -1;
$GLOBALS['import_options']['free_library_own_works'] = 'on';
$GLOBALS['import_options']['free_library_source_owners'] = array( $source => 6 );
check( 'complete' === $job()['outcome'] && 100 === $count() && 1 === count( $enqueued ), 'a slice that is out of time enqueues the next' );
check( 6 === end( $matcher->owners ), 'an import matches as the source owner when own books are kept' );
$GLOBALS['import_options'] = array();
check( 100 === $store->last_record( $source ) && 0 === $store->last_record( '99999999-9999-4999-8999-999999999999' ), 'the last record taken says where to go on' );
check( array( 'state' => 'conflict' ) === $store->append( $source, 0, array() ), 'a second run cannot write a batch twice' );
$cost = 0.0;
check( 'complete' === $job()['outcome'] && 250 === $count(), 'the next run goes on where the last one ended' );
check( null === $uploads->bytes( $upload ), 'the file is deleted when the last record is read' );
check( 'complete' === $job()['outcome'] && 250 === $count(), 'a run with nothing left ends' );
$proposals = array();
$result    = $db->db->query( 'SELECT * FROM wp_free_library_source_proposals ORDER BY id' );
while ( $found = $result->fetchArray( SQLITE3_ASSOC ) ) {
	$proposals[] = $found + array( 'data' => json_decode( $found['payload'], true ) );
}
check( range( 1, 250 ) === array_column( array_column( $proposals, 'data' ), 'record' ), 'one proposal for each work, in the order of the file' );
$first = $proposals[0];
check( 0 === $first['first_scan_id'] && 0 === $first['last_scan_id'] && 'open' === $first['proposal_state'] && 'new_work' === $first['proposal_kind'], 'a proposal of an import belongs to no scan' );
check( '' === $first['data']['folder'] && '' === $first['data']['file_title'] && array() === $first['data']['files'] && 'catalogue' === $first['data']['origins']['title'] && false === $first['data']['needs_check'] && null === $first['data']['duplicate_of'], 'and has no files' );
check( 'known_work' === $proposals[1]['proposal_kind'], 'a match by title and author is already in the library' );

// Going on, removal and the clean-up.
check( array( 'state' => 'ok' ) === $service->go_on( $source, 1, $registry->fake->sources[ $source ]['configuration'] ), 'going on with a finished import does nothing' );
$db->exec( "UPDATE wp_free_library_catalogue_sources SET readiness_state = 'quarantined'" );
check( array( 'state' => 'gone' ) === $store->append( $source, 250, array() ) && 250 === $count(), 'nothing is appended to a source that is being removed' );
// As the removal job leaves it.
$removed = static function () use ( $db, $registry, $uploads ): void {
	foreach ( $registry->fake->sources as $entry ) {
		$uploads->delete( $entry['configuration']['file'] );
	}
	$db->exec( 'DELETE FROM wp_free_library_source_proposals; DELETE FROM wp_free_library_catalogue_sources' );
	$registry->fake->sources = array();
};
$removed();
check( array( 'state' => 'gone' ) === $store->append( $source, 0, array() ), 'nothing is appended to a source that is gone' );

// An import that stopped, and one removed while its job waits.
$upload = $service->upload( 1, $file( books( 150 ) ) )['reading']['upload'];
$source = $service->create( 1, $upload, 'Stopped', $choices )['source_id'];
$row();
$jobs->pending = array();
$queued        = count( $jobs->enqueued );
$settings      = $registry->fake->sources[ $source ]['configuration'];
check( 'ok' === $service->go_on( $source, 1, $settings )['state'] && count( $jobs->enqueued ) === $queued + 1, 'a stopped import is queued again' );
check( 'ok' === $service->go_on( $source, 1, $settings )['state'] && count( $jobs->enqueued ) === $queued + 1, 'and not twice' );
touch( $root . '/imports/' . $upload, time() - 3 * DAY_IN_SECONDS );
touch( $root . '/imports/' . $upload . '.json', time() - 3 * DAY_IN_SECONDS );
$service->sweep();
check( null !== $uploads->bytes( $upload ), 'the file of an import that a job is at stays' );
$jobs->pending = array();
$service->sweep();
check( null === $uploads->bytes( $upload ), 'that of one that stopped goes after a day' );
check( 'upload_gone' === $service->go_on( $source, 1, $settings )['code'], 'which then cannot go on' );
$removed();
$upload = $service->upload( 1, $file( books( 150 ) ) )['reading']['upload'];
$source = $service->create( 1, $upload, 'Stopped', $choices )['source_id'];
$row();
$removed();
$runner = new Free_Library_Catalogue_Import_Job_Handler( $registry, $store, $uploads, $matcher, static fn(): array => array() );
check( 'complete' === $runner->handle( array( 'command' => Free_Library_Catalogue_Import_Job_Handler::build_command( $source, 1 ) ) )['outcome'], 'the job of a removed import ends' );

$old    = $service->upload( 1, $file( books( 1 ) ) )['reading']['upload'];
$recent = $service->upload( 1, $file( books( 2 ) ) )['reading']['upload'];
touch( $root . '/imports/' . $old, time() - 2 * DAY_IN_SECONDS );
touch( $root . '/imports/' . $old . '.json', time() - 2 * DAY_IN_SECONDS );
$service->sweep();
check( null === $uploads->bytes( $old ) && null !== $uploads->bytes( $recent ), 'a file nobody went on with goes after a day' );
touch( $root . '/imports/' . $recent, time() - 2 * DAY_IN_SECONDS );
touch( $root . '/imports/' . $recent . '.json', time() - 2 * DAY_IN_SECONDS );
check( 'ok' === $service->reading( 1, $recent, array() )['state'], 'read again' );
$service->sweep();
check( null !== $uploads->bytes( $recent ), 'the day counts from the last reading' );
$upload = $service->upload( 1, $file( books( 2 ) ) )['reading']['upload'];
$source = $service->create( 1, $upload, 'Done', $choices )['source_id'];
$row();
$cost = 0.0;
check( 'complete' === $job()['outcome'], 'imported' );
// As after a run that died before it deleted the file.
file_put_contents( $root . '/imports/' . $upload, books( 2 ) );
$service->sweep();
check( null === $uploads->bytes( $upload ), 'the file of a finished import goes at once' );
// A file that is no text any more ends the job.
$db->db->exec( 'DELETE FROM wp_free_library_source_proposals' );
$registry->fake->sources = array();
$upload = $service->upload( 1, $file( books( 2 ) ) )['reading']['upload'];
$broken = $service->create( 1, $upload, 'Broken', $choices )['source_id'];
$row();
file_put_contents( $root . '/imports/' . $upload, "\x00\x01\x02\x00\x00" );
check( 'fail' === $job()['outcome'], 'an unreadable file fails the job' );
$source = $broken;

// A format whose records name their fields needs no layout.
$db->db->exec( 'DELETE FROM wp_free_library_source_proposals' );
$registry->fake->sources = array();
foreach ( array( 'ris' => "TY  - BOOK\nTI  - One\nAU  - Roe, Jane\nER  - \nTY  - BOOK\nTI  - Two\nER  - \n", 'bibtex' => "@book{one,\n title = {One},\n author = {Roe, Jane}\n}\n@book{two,\n title = {Two}\n}\n" ) as $format => $content ) {
	$read = $service->upload( 1, $file( $content, 'refs' ) )['reading'];
	check( $format === $read['format'] && null === $read['layout'] && 2 === $read['records'] && 'Jane Roe' === $read['examples'][0]['authors'][0]['name'], "{$format} is recognised" );
	$source = $service->create( 1, $read['upload'], $format, array( 'encoding' => $read['encoding'] ) )['source_id'];
	$row();
	check( null === $registry->fake->sources[ $source ]['configuration']['layout'], "{$format} keeps no layout" );
	check( 'complete' === $job()['outcome'] && 2 === $store->read_count( $source ), "{$format} is imported" );
	$db->db->exec( 'DELETE FROM wp_free_library_source_proposals' );
	$registry->fake->sources = array();
}
$read = $service->upload( 1, $file( books( 1 ) ) )['reading'];
check( 'invalid_request' === $service->create( 1, $read['upload'], 'Table', array( 'encoding' => 'utf-8' ) )['code'], 'a table is imported as it was seen only' );

// Asked again after it was read, an upload is still answered with its source.
$db->db->exec( 'DELETE FROM wp_free_library_source_proposals' );
$registry->fake->sources = array();
$upload = $service->upload( 1, $file( books( 2 ) ) )['reading']['upload'];
$source = $service->create( 1, $upload, 'Twice', $choices )['source_id'];
$row();
check( 'complete' === $job()['outcome'] && null === $uploads->note( $upload ), 'read, and its file is gone' );
check( $source === $service->create( 1, $upload, 'Twice', $choices )['source_id'] && 1 === count( $registry->fake->sources ), 'no second source is made' );
// The note that says so may be missing: the source decides.
$registry->fake->sources = array();
$upload = $service->upload( 1, $file( books( 2 ) ) )['reading']['upload'];
$note   = $uploads->note( $upload );
$service->create( 1, $upload, 'Unmarked', $choices );
file_put_contents( $root . '/imports/' . $upload . '.json', json_encode( $note ) );
check( 'ok' === $service->delete_upload( 1, $upload )['state'] && null !== $uploads->bytes( $upload ), 'the file of a source is not deleted as an upload' );
$source = $broken;

// The lock of the site itself, which every other test here replaces.
$wpdb = new class() {
	public string $prefix = 'wp_';
	public array $asked   = array();
	public function prepare( string $sql, ...$values ): string {
		return $sql;
	}
	public function get_var( string $sql ): string {
		$this->asked[] = strtok( $sql, '(' );
		return '1';
	}
};
$own = new Free_Library_Catalogue_Import_Service( array( 'lock' => null ) + $ports );
check( 'upload_gone' === $own->create( 1, str_repeat( 'a', 32 ), 'Own lock', $choices )['code'], 'it is composed when none is given' );
check( array( 'SELECT GET_LOCK', 'SELECT RELEASE_LOCK' ) === $wpdb->asked, 'and released' );

$locks->refuse = true;
check( 'busy' === $service->create( 1, $upload, 'Books', $choices )['code'], 'without the lock nothing is imported' );

exec( 'rm -rf ' . escapeshellarg( $root ) );
echo "Catalogue import contract passed.\n";

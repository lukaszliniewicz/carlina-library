<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Standalone contract with its own small doubles.
/**
 * Deleting stored files for good (ADR-0199): who may be deleted, the search of
 * the database, the claim under a lock, removal, interruptions, and the routes.
 *
 * The classes under test are real and run their SQL against SQLite in memory;
 * WordPress, Drive, the item file commands and the courses are doubles.
 *
 * @package FreeLibraryTests
 */

declare( strict_types=1 );

define( 'MINUTE_IN_SECONDS', 60 );
define( 'ARRAY_N', 'ARRAY_N' );
function sanitize_key( $key ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) ); }
function sanitize_text_field( $text ) { return trim( (string) $text ); }

// The real clean-up queue, whose entries a deletion ends.
spl_autoload_register(
	static function ( string $class ): void {
		if ( 'Free_Library_External_Media_Cleanup' === $class ) {
			require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-external-media-cleanup.php';
		}
	}
);
$GLOBALS['real_cleanup'] = true;

require __DIR__ . '/fixtures/stored-files-harness.php';

foreach ( array( 'services/class-free-library-gdrive-adoption-service.php', 'services/class-free-library-item-file-service.php', 'services/class-free-library-media-service.php', 'class-free-library-stored-files-cli.php' ) as $file ) {
	require_once $root . $file;
}

/** A process that dies: nothing catches it as a database failure. */
final class Killed extends Error {}

/** Drive with a bin. */
final class Bin_Drive extends Test_Drive {
	public $binned     = array();
	public $bin_fails  = false;
	/** Whether Drive does as it is asked, and only its answer is lost. */
	public $bin_silent = false;
	public $after_bin  = null;
	public function bin_file( string $id ) {
		if ( $this->bin_fails ) {
			return new WP_Error( 'bin_failed' );
		}
		$this->binned[] = $id;
		if ( isset( $this->files[ $id ] ) ) {
			$this->files[ $id ]['trashed'] = true;
		}
		if ( $this->bin_silent ) {
			return new WP_Error( 'bin_failed' );
		}
		if ( $this->after_bin ) {
			( $this->after_bin )();
		}
		return true;
	}
	public function get_file_details( $id, $fields, &$not_found = null ) {
		if ( 'id,trashed' === $fields && isset( $this->files[ $id ] ) && ! $this->fail ) {
			$not_found = false;
			return new class( ! empty( $this->files[ $id ]['trashed'] ) ) {
				public function __construct( private bool $trashed ) {}
				public function getTrashed() { return $this->trashed; }
			};
		}
		return parent::get_file_details( $id, $fields, $not_found );
	}
}

/** The item file command that removes a trashed version. */
final class Test_Item_Files {
	public $calls   = array();
	public $refusal = null;
	public function execute_purge( $item_id, $data, $actor_id ) {
		$this->calls[] = array( $item_id, $data['version_id'], $data['expected_revision'], $actor_id );
		if ( $this->refusal ) {
			return $this->refusal;
		}
		check( strlen( $data['idempotency_key'] ) >= 16, 'The key of a command is long enough.' );
		$pdo = $GLOBALS['wpdb']->pdo;
		$pdo->exec( "UPDATE wp_free_library_item_versions SET readiness_status = 'pending_delete', item_id = 0 WHERE id = " . (int) $data['version_id'] );
		$pdo->exec( 'UPDATE wp_free_library_items SET content_revision = content_revision + 1 WHERE id = ' . (int) $item_id );
		return array( 'changed' => true );
	}
}

/** The deletion, with something happening at the moments a rehearsal can hold. */
final class Held_Deletion extends Free_Library_Stored_Files_Deletion {
	public static $before;
	public static $after;
	protected function before_reading( array $row ): void {
		if ( self::$before ) {
			( self::$before )( $row );
		}
	}
	protected function after_reading( array $row ): void {
		if ( self::$after ) {
			( self::$after )( $row );
		}
	}
}

/** A library with a database around it, and every unused Drive file noted as the Library's. */
function site( bool $ours = true ): Bin_Drive {
	$from = library();
	$drive = new Bin_Drive();
	$drive->files = $from->files;
	$pdo = $GLOBALS['wpdb']->pdo;
	$pdo->exec( 'ALTER TABLE wp_free_library_items ADD content_revision INTEGER DEFAULT 1' );
	$pdo->exec( 'CREATE TABLE wp_options (option_id INTEGER PRIMARY KEY, option_name VARCHAR(191), option_value LONGTEXT)' );
	$pdo->exec( 'CREATE TABLE wp_posts (ID INTEGER PRIMARY KEY, post_content LONGTEXT)' );
	$pdo->exec( 'CREATE TABLE wp_pairs (a VARCHAR(20), b INTEGER, note TEXT, PRIMARY KEY (a, b))' );
	$pdo->exec( 'CREATE TABLE wp_lines (line TEXT)' );
	$pdo->exec( "CREATE TABLE wp_kinds (kind enum, b INTEGER, note TEXT, PRIMARY KEY (kind, b))" );
	$pdo->exec( 'CREATE TABLE wp_free_library_source_objects (id INTEGER PRIMARY KEY, object_path TEXT)' );
	$pdo->exec( 'CREATE TABLE wp_wfu_log (id INTEGER PRIMARY KEY, filepath TEXT)' );
	$pdo->exec( 'CREATE TABLE wp_wffilemods (id INTEGER PRIMARY KEY, path TEXT)' );
	$pdo->exec( 'CREATE TABLE wp_actionscheduler_actions (id INTEGER PRIMARY KEY, args TEXT)' );
	$pdo->exec( 'CREATE TABLE wp_free_library_durable_jobs (id INTEGER PRIMARY KEY, payload TEXT)' );
	$pdo->exec( 'CREATE TABLE other_posts (ID INTEGER PRIMARY KEY, post_content TEXT)' );
	$pdo->exec( 'CREATE TABLE wp_usermeta (umeta_id INTEGER PRIMARY KEY, meta_value TEXT)' );
	look( $drive );
	if ( $ours ) {
		$pdo->exec( "UPDATE wp_free_library_stored_files SET origin = 'library' WHERE storage = 'google_drive' AND standing = 'unused'" );
	}
	Held_Deletion::$before = null;
	Held_Deletion::$after  = null;
	$GLOBALS['filtered']   = array();
	return $drive;
}
function insert( string $table, array $data ): void {
	$pdo    = $GLOBALS['wpdb']->pdo;
	$values = array_map( static fn( $value ) => $pdo->quote( (string) $value ), $data );
	$pdo->exec( "INSERT INTO {$table} (" . implode( ',', array_keys( $data ) ) . ') VALUES (' . implode( ',', $values ) . ')' );
}
/** The record of the file with this name. */
/** The record of a file by its name, or by its path when the name is not enough. */
function record( string $name ): array {
	$which = str_contains( $name, '/' ) ? 'file_key = ' . $GLOBALS['wpdb']->pdo->quote( 'free-library/' . $name ) : 'name = ' . $GLOBALS['wpdb']->pdo->quote( $name );
	$found = select( 'SELECT * FROM wp_free_library_stored_files WHERE is_folder = 0 AND ' . $which );
	return $found ? $found[0] : array();
}
function ids_of( string ...$names ): array {
	return array_map( static fn( $name ) => (int) record( $name )['id'], $names );
}
/** `state reason` of the file. */
function after( string $name ): string {
	$row = record( $name );
	return trim( $row['state'] . ' ' . $row['reason'] . ' ' . $row['reason_table'] );
}
/** Whether the storage still has the file. */
function there( Bin_Drive $drive, string $name ): bool {
	$row = record( $name );
	if ( 'google_drive' === $row['storage'] ) {
		return empty( $drive->files[ $row['file_key'] ]['trashed'] );
	}
	clearstatcache();
	$key = $row['file_key'];
	return is_file( $GLOBALS['dir'] . ( str_starts_with( $key, 'protected-local://' ) ? '/private/' . substr( $key, 18 ) : '/wp/uploads/' . $key ) );
}
function ask( string ...$names ): array {
	return ( new Free_Library_Stored_Files() )->delete( ids_of( ...$names ), 1 );
}
/** Run passes until nothing waits. */
function run( Bin_Drive $drive, int $seconds = 20 ): void {
	for ( $passes = 0; $passes < 200; $passes++ ) {
		$outcome = ( new Held_Deletion( $drive ) )->pass( $seconds );
		if ( 'done' === $outcome ) {
			return;
		}
		check( 'more' === $outcome || 'failed' === $outcome, 'A pass goes on: ' . $outcome );
	}
	check( false, 'The deletion never ended.' );
}
function delete_and_run( Bin_Drive $drive, string ...$names ): void {
	same( count( $names ), ask( ...$names )['accepted'], 'Accepted: ' . implode( ', ', $names ) );
	run( $drive );
}
/** Files that may go, one in each place. */
const THREE = array( 'orphan.pdf', 'old.srt', 'forgotten' );

// ------------------------------------------------------------ Which files.

$drive = site( false );
$pdo   = $GLOBALS['wpdb']->pdo;
$may   = static function ( string $name ): string {
	$row    = record( $name );
	$uses   = select( 'SELECT version_id, role FROM wp_free_library_stored_file_uses WHERE file_id = ' . (int) $row['id'] );
	$judged = Free_Library_Stored_File_Eligibility::of( array( $row ), array( (int) $row['id'] => $uses ) );
	return $judged[ (int) $row['id'] ]['why'];
};
foreach ( array(
	'orphan.pdf'   => '',
	'leaving.pdf'  => '',
	'old.srt'      => '',
	'migrated.doc' => '',
	'book.pdf'     => 'in_use',
	'staged.pdf'   => 'unsaved_upload',
	'fresh.pdf'    => 'fresh',
	'preview.jpg'  => 'working',
	'trashed.pdf'  => 'trash_kept',
	'forgotten'    => 'not_ours',
	'document'     => 'not_ours',
	'portrait.jpg' => 'media_library',
) as $name => $why ) {
	same( $why, $may( $name ), "May {$name} go?" );
}
$pdo->exec( "UPDATE wp_free_library_stored_files SET origin = 'adopted' WHERE name = 'forgotten'" );
same( 'not_ours', $may( 'forgotten' ), 'An adopted file is never deleted.' );
$pdo->exec( "UPDATE wp_free_library_stored_files SET state = 'binned' WHERE name = 'orphan.pdf'" );
same( 'not_there', $may( 'orphan.pdf' ), 'What is not there cannot go.' );
$pdo->exec( "UPDATE wp_free_library_stored_files SET state = 'present' WHERE name = 'orphan.pdf'" );
$size = (int) record( 'orphan.pdf' )['size_bytes'];
$pdo->exec( "UPDATE wp_free_library_stored_files SET state = 'missing', size_bytes = {$size} WHERE name = 'book.pdf'" );
same( 'maybe_moved', $may( 'orphan.pdf' ), 'It may be the file that a work misses, which somebody moved.' );
$pdo->exec( "UPDATE wp_free_library_stored_files SET size_bytes = {$size} + 1 WHERE name = 'book.pdf'" );
same( '', $may( 'orphan.pdf' ), 'Not when the size is another.' );
$pdo->exec( "UPDATE wp_free_library_stored_files SET state = 'present' WHERE name = 'book.pdf'" );
$GLOBALS['multisite'] = true;
same( 'shared_folder', $may( 'old.srt' ), 'Sites of a network share the private folder.' );
$GLOBALS['multisite'] = false;

// The file trash, once its time is over.
$marker = static function ( int $days, ?int $ago = null ): array {
	$at = gmdate( 'Y-m-d H:i:s', time() - ( $ago ?? 0 ) * DAY_IN_SECONDS );
	return array( 'file_trash_v1' => Free_Library_Item_File_Trash_State::make_marker( $at, 1, $days, false ) );
};
$trash = static function ( array $metadata ) use ( $pdo ): void {
	$pdo->exec( 'UPDATE wp_free_library_item_versions SET source_metadata = ' . $pdo->quote( json_encode( $metadata ) ) . ' WHERE id = 11' );
};
$trash( $marker( 30 ) );
same( 'trash_kept', $may( 'trashed.pdf' ), 'A version still in its time is kept.' );
$trash( array( 'file_trash_v1' => Free_Library_Item_File_Trash_State::make_marker( gmdate( 'Y-m-d H:i:s', time() - 100 * DAY_IN_SECONDS ), 1, null, false ) ) );
same( 'trash_kept', $may( 'trashed.pdf' ), 'One kept for good is kept.' );
$trash( $marker( 30, 31 ) );
same( '', $may( 'trashed.pdf' ), 'One whose time is over may go.' );

// The list says the same, in sentences.
$rows = array_column( ( new Free_Library_Stored_Files() )->page( array( 'list' => 'all', 'place' => '', 'q' => '', 'sort' => 'name', 'order' => 'asc', 'page' => 1, 'per_page' => 100 ) )['rows'], null, 'name' );
same( array( true, null, '' ), array( $rows['leaving.pdf']['can_delete'], $rows['leaving.pdf']['why_not'], $rows['leaving.pdf']['origin'] ), 'A row that may go.' );
same( array( false, 'Something uses it.' ), array( $rows['book.pdf']['can_delete'], $rows['book.pdf']['why_not'] ), 'A row that may not.' );
check( $rows['trashed.pdf']['can_delete'], 'The list offers an expired trash file.' );

// Somebody moves a file in the storage itself between the asking and the deleting.
$drive = site();
same( 1, ask( 'orphan.pdf' )['accepted'], 'Asked for.' );
$size = (int) record( 'orphan.pdf' )['size_bytes'];
$GLOBALS['wpdb']->pdo->exec( "UPDATE wp_free_library_stored_files SET state = 'missing', size_bytes = {$size} WHERE name = 'book.pdf'" );
run( $drive );
same( 'present maybe_moved', after( 'orphan.pdf' ), 'It stays, with the reason.' );
check( there( $drive, 'orphan.pdf' ) && str_contains( Free_Library_Stored_Files_Deletion::sentence( 'maybe_moved' ), 'exactly this size' ), 'In words.' );

// ------------------------------------------------------------ Asking, and a plain run.

$drive  = site();
$answer = ( new Free_Library_Stored_Files() )->delete( array_merge( ids_of( 'orphan.pdf', 'old.srt', 'forgotten', 'book.pdf', 'secret.pdf', 'staged.pdf' ), array( 999999 ) ), 1 );
same( 3, $answer['accepted'], 'Three accepted.' );
same(
	array(
		array( 'reason' => 'Something uses it.', 'files' => 2 ),
		array( 'reason' => 'An upload that nobody has saved yet still names it.', 'files' => 1 ),
		array( 'reason' => 'It is no longer in the list.', 'files' => 1 ),
	),
	$answer['refused'],
	'The others are counted by reason.'
);
same( array( 'going', '1' ), array( record( 'orphan.pdf' )['state'], record( 'orphan.pdf' )['going_by'] ), 'Only marked so far.' );
check( there( $drive, 'orphan.pdf' ) && isset( $GLOBALS['cron'][ Free_Library_Stored_Files_Deletion::HOOK ] ), 'Nothing is gone and a pass is due.' );
$summary = ( new Free_Library_Stored_Files() )->summary();
same( array( 'state' => 'searching', 'files' => 3, 'deleted' => 0, 'kept' => array() ), $summary['deletion'], 'Waiting is said.' );
same( 0, $summary['lists']['deleted']['files'], 'Nothing deleted yet.' );
same( 0, ( new Free_Library_Stored_Files() )->delete( ids_of( 'orphan.pdf' ), 1 )['accepted'], 'What is going cannot be asked for again.' );
run( $drive );
foreach ( THREE as $name ) {
	check( ! there( $drive, $name ), "{$name} is gone." );
	same( array( 'gone', 'deleted' ), array( record( $name )['state'], record( $name )['standing'] ), "And {$name} is recorded so." );
}
same( array( drive_id( 'forgotten' ) ), $drive->binned, 'The Drive file went into the bin.' );
check( there( $drive, 'book.pdf' ) && there( $drive, 'document' ), 'Nothing else was touched.' );
$summary = ( new Free_Library_Stored_Files() )->summary();
same( array( 'state' => 'idle', 'files' => 0, 'deleted' => 3, 'kept' => array() ), $summary['deletion'], 'Done.' );
same( array( 'files' => 3, 'bytes' => 32 + 41 + 1005 ), $summary['lists']['deleted'], 'The deleted list.' );
$deleted = ( new Free_Library_Stored_Files() )->page( array( 'list' => 'deleted', 'place' => '', 'q' => '', 'sort' => 'name', 'order' => 'asc', 'page' => 1, 'per_page' => 100 ) )['rows'];
same( array( 'Ada Admin', false, 'It has been deleted.' ), array( $deleted[0]['deleted_by'], $deleted[0]['can_delete'], $deleted[0]['why_not'] ), 'Who deleted it.' );
check( 1 === preg_match( '/T.*Z$/', $deleted[0]['deleted_at'] ), 'And when.' );
same( 0, count( array_intersect( array_column( ( new Free_Library_Stored_Files() )->page( array( 'list' => 'all', 'place' => '', 'q' => '', 'sort' => 'name', 'order' => 'asc', 'page' => 1, 'per_page' => 100 ) )['rows'], 'name' ), THREE ) ), 'Deleted files are no longer in the list of all.' );
check( false === isset( $GLOBALS['cron'][ Free_Library_Stored_Files_Deletion::HOOK ] ), 'No pass is left scheduled.' );
same( 'done', ( new Free_Library_Stored_Files_Deletion( $drive ) )->pass(), 'With nothing asked for, nothing happens.' );
Free_Library_Stored_Files_Deletion::daily();
check( false === isset( $GLOBALS['cron'][ Free_Library_Stored_Files_Deletion::HOOK ] ), 'The daily job starts nothing by itself.' );

// ------------------------------------------------------------ Looks afterwards.

look( $drive );
foreach ( THREE as $name ) {
	same( array( 'gone', 'deleted' ), array( record( $name )['state'], record( $name )['standing'] ), "A look keeps {$name} deleted." );
}
public_file( 'items/2_x/orphan.pdf', 77, false );
look( $drive );
same( array( 'present', 'new', '', null, '0' ), array( record( 'orphan.pdf' )['state'], record( 'orphan.pdf' )['standing'], record( 'orphan.pdf' )['origin'], record( 'orphan.pdf' )['gone_at'], record( 'orphan.pdf' )['going_by'] ), 'A file under a deleted name is a new one.' );
unset( $drive->files[ drive_id( 'forgotten' ) ]['trashed'] );
look( $drive );
same( array( 'present', 'library' ), array( record( 'forgotten' )['state'], record( 'forgotten' )['origin'] ), 'One taken back out of the bin is still the Library’s.' );
$pdo = $GLOBALS['wpdb']->pdo;
$pdo->exec( "UPDATE wp_free_library_stored_files SET gone_at = '2000-01-01 00:00:00' WHERE name = 'old.srt'" );
$pdo->exec( "DELETE FROM wp_free_library_item_versions WHERE id = 15" );
look( $drive );
same( array(), record( 'old.srt' ), 'After ninety days the record of a deleted file goes.' );

// ------------------------------------------------------------ The search of the database.

$put_option = static fn( string $name, string $value ) => insert( 'wp_options', array( 'option_name' => $name, 'option_value' => $value ) );
foreach ( array(
	'plainly'                  => static fn() => insert( 'wp_posts', array( 'post_content' => 'see orphan.pdf.' ) ),
	'in another case'          => static fn() => insert( 'wp_posts', array( 'post_content' => '<a href="/x/ORPHAN.PDF">' ) ),
	'with percent escapes'     => static fn() => insert( 'wp_posts', array( 'post_content' => 'https://x.example/items%2F2_x%2Forphan%2Epdf?v=1' ) ),
	'with HTML entities'       => static fn() => insert( 'wp_posts', array( 'post_content' => 'items&#47;2_x&#x2F;orphan&period;pdf' ) ),
	'in JSON'                  => static fn() => insert( 'wp_posts', array( 'post_content' => '{"url":"items\/2_x\/orphan.pdf"}' ) ),
	'in JSON inside JSON'      => static fn() => insert( 'wp_posts', array( 'post_content' => '{"a":"{\\\\\"url\\\\\":\\\\\"x\\\\\\\/orphan.pdf\\\\\"}"}' ) ),
	'with JSON code points'    => static fn() => insert( 'wp_posts', array( 'post_content' => '{"name":"\u006frphan\u002epdf"}' ) ),
	'in serialised data'       => static fn() => $put_option( 'widget', serialize( array( 'file' => 'free-library/items/2_x/orphan.pdf' ) ) ),
	'beside another script'    => static fn() => insert( 'wp_posts', array( 'post_content' => 'ファイルorphan.pdfです' ) ),
	'after three chunks'       => static function (): void {
		for ( $i = 0; $i < 2 * Free_Library_Stored_File_Search::CHUNK + 50; $i++ ) {
			insert( 'wp_posts', array( 'post_content' => 'nothing to see ' . $i ) );
		}
		insert( 'wp_posts', array( 'post_content' => 'orphan.pdf' ) );
	},
	'under a key of two parts' => static function (): void {
		for ( $i = 0; $i < 2 * Free_Library_Stored_File_Search::CHUNK + 20; $i++ ) {
			insert( 'wp_pairs', array( 'a' => 'k' . ( $i % 3 ), 'b' => $i, 'note' => 'nothing to see' ) );
		}
		insert( 'wp_pairs', array( 'a' => 'z', 'b' => 1, 'note' => 'orphan.pdf' ) );
	},
	'in a table without a key' => static function (): void {
		for ( $i = 0; $i < 2 * Free_Library_Stored_File_Search::CHUNK + 20; $i++ ) {
			insert( 'wp_lines', array( 'line' => 'nothing to see' ) );
		}
		insert( 'wp_lines', array( 'line' => 'orphan.pdf' ) );
	},
	'under a key with an ENUM'  => static function (): void {
		for ( $i = 0; $i < Free_Library_Stored_File_Search::CHUNK + 20; $i++ ) {
			insert( 'wp_kinds', array( 'kind' => 'z', 'b' => $i, 'note' => 'nothing to see' ) );
		}
		insert( 'wp_kinds', array( 'kind' => 'a', 'b' => 1, 'note' => 'orphan.pdf' ) );
	},
	'behind some large texts'  => static function (): void {
		for ( $i = 0; $i < 5; $i++ ) {
			insert( 'wp_posts', array( 'post_content' => str_repeat( 'long ', intdiv( Free_Library_Stored_File_Search::BYTES, 8 ) ) ) );
		}
		insert( 'wp_posts', array( 'post_content' => 'orphan.pdf' ) );
	},
	'deep in a long text'      => static fn() => insert( 'wp_posts', array( 'post_content' => str_repeat( 'word ', 52427 ) . 'x/orphan.pdf ' . str_repeat( 'word ', 90000 ) ) ),
) as $how => $write ) {
	$drive = site();
	$write();
	same( 2, ask( 'orphan.pdf', 'old.srt' )['accepted'], 'Asked.' );
	run( $drive, 0 );
	same( 'present', record( 'orphan.pdf' )['state'], "Named {$how}: kept." );
	same( 'named_elsewhere', record( 'orphan.pdf' )['reason'], "Named {$how}: said." );
	$row = ( new Free_Library_Stored_Files() )->page( array( 'list' => 'unused', 'place' => '', 'q' => 'orphan.pdf', 'sort' => 'name', 'order' => 'asc', 'page' => 1, 'per_page' => 9 ) )['rows'][0];
	check( $row['can_delete'] && str_starts_with( (string) $row['kept'], 'Something else names it, in the database table wp_' ), "Named {$how}: its row says why it stayed." );
	check( there( $drive, 'orphan.pdf' ) && ! there( $drive, 'old.srt' ), "Named {$how}: only the other one goes." );
}
same( array( array( 'reason' => 'Something else names it, in the database table wp_posts.', 'files' => 1 ) ), Free_Library_Stored_Files_Deletion::progress()['kept'], 'The table is named.' );

$drive = site();
insert( 'wp_posts', array( 'post_content' => 'https://drive.google.com/open?id=' . drive_id( 'forgotten' ) ) );
insert( 'wp_posts', array( 'post_content' => 'holiday%20photo%20two.jpg' ) );
public_file( 'items/2_x/holiday photo two.jpg' );
look( $drive );
ask( 'forgotten', 'holiday photo two.jpg' );
run( $drive );
same( array( 'present named_elsewhere wp_posts', 'present named_elsewhere wp_posts' ), array( after( 'forgotten' ), after( 'holiday photo two.jpg' ) ), 'A Drive id, and a name with spaces.' );

// A name that several files have: a mention with the folder of another one is of that one.
foreach ( array(
	'gone'                             => array( '/items/3_y/cover.jpg', '{"src":"https:\/\/x.example\/items\/3_y\/cover.jpg"}', 'items%2F3_y%2Fcover.jpg', '/items/3_y/cover.jpg /items/3_y/cover.jpg?v=2', 'discover.jpg' ),
	'present named_elsewhere wp_posts' => array( 'cover.jpg', '"file":"cover.jpg"', '/items/3_y/cover.jpg and /items/2_X/Cover.jpg', '{"src":"https:\/\/x.example\/items\/2_x\/cover.jpg"}', 'items%2F2_x%2Fcover.jpg', 'items%252F2_x%252Fcover.jpg', '…/cover.jpg', '.../cover.jpg', '//cover.jpg' ),
) as $outcome => $texts ) {
	foreach ( $texts as $text ) {
		$drive = site();
		public_file( 'items/2_x/cover.jpg' );
		public_file( 'items/3_y/cover.jpg' );
		look( $drive );
		insert( 'wp_posts', array( 'post_content' => $text ) );
		delete_and_run( $drive, 'items/2_x/cover.jpg' );
		same( $outcome, after( 'items/2_x/cover.jpg' ), "A common name in: {$text}" );
	}
}
$drive = site();
public_file( 'items/a b/cover.jpg' );
public_file( 'items/3_y/cover.jpg' );
look( $drive );
insert( 'wp_posts', array( 'post_content' => '/items/3_y/cover.jpg' ) );
delete_and_run( $drive, 'items/a b/cover.jpg' );
same( 'present named_elsewhere wp_posts', after( 'items/a b/cover.jpg' ), 'A folder with a space cannot be told from the text before it.' );
$drive = site();
insert( 'wp_posts', array( 'post_content' => '/elsewhere/orphan.pdf' ) );
delete_and_run( $drive, 'orphan.pdf' );
same( 'present named_elsewhere wp_posts', after( 'orphan.pdf' ), 'A name that one file has is a mention in any folder.' );

$drive = site();
insert( 'wp_free_library_source_objects', array( 'object_path' => 'orphan.pdf' ) );
insert( 'wp_wfu_log', array( 'filepath' => 'nothing' ) );
delete_and_run( $drive, 'orphan.pdf' );
same( 'gone', after( 'orphan.pdf' ), 'The name of a file in a source is no mention.' );
$drive = site();
$GLOBALS['wpdb']->pdo->exec( 'CREATE TABLE IF NOT EXISTS wp_free_library_origins (id INTEGER PRIMARY KEY, name TEXT)' );
insert( 'wp_free_library_origins', array( 'name' => 'orphan.pdf' ) );
delete_and_run( $drive, 'orphan.pdf' );
same( 'gone', after( 'orphan.pdf' ), 'The name a file came with is no mention.' );
check( in_array( 'wp_wfu_log', Free_Library_Stored_File_Search::tables(), true ), 'Only the tables of Wordfence are left out, not all that begin like them.' );

$drive = site();
$put_option( '_transient_x', 'orphan.pdf' );
$put_option( '_site_transient_x', 'orphan.pdf' );
$put_option( 'free_library_external_media_cleanup_queue', 'orphan.pdf' );
insert( 'wp_wffilemods', array( 'path' => 'items/2_x/orphan.pdf' ) );
insert( 'wp_actionscheduler_actions', array( 'args' => 'orphan.pdf' ) );
insert( 'wp_free_library_durable_jobs', array( 'payload' => 'orphan.pdf' ) );
insert( 'other_posts', array( 'post_content' => 'orphan.pdf' ) );
insert( 'wp_posts', array( 'post_content' => 'orphan.pdf.bak and my-orphan.pdf' ) );
delete_and_run( $drive, 'orphan.pdf' );
same( 'gone', after( 'orphan.pdf' ), 'Places that note files, and other names, are no mention.' );

$drive                 = site();
$GLOBALS['multisite']  = true;
$pdo                   = $GLOBALS['wpdb']->pdo;
$pdo->exec( 'CREATE TABLE wp_2_posts (ID INTEGER PRIMARY KEY, post_content TEXT)' );
$tables                = Free_Library_Stored_File_Search::tables();
$GLOBALS['multisite']  = false;
check( ! in_array( 'wp_2_posts', $tables, true ) && ! in_array( 'wp_usermeta', $tables, true ) && in_array( 'wp_posts', $tables, true ), 'On a network a site looks in its own tables.' );
check( in_array( 'wp_2_posts', Free_Library_Stored_File_Search::tables(), true ), 'A single site searches every table with its prefix.' );
$GLOBALS['filtered']['free_library_stored_file_search_skips'] = array( 'wp_posts' );
insert( 'wp_posts', array( 'post_content' => 'orphan.pdf' ) );
delete_and_run( $drive, 'orphan.pdf' );
same( 'gone', after( 'orphan.pdf' ), 'A filter adds a table to leave out.' );

foreach ( array( 'information_schema', 'pragma_table_info(\'wp_posts\')', 'FROM `wp_posts`' ) as $fault ) {
	$drive = site();
	insert( 'wp_posts', array( 'post_content' => 'nothing to see' ) );
	ask( ...THREE );
	$GLOBALS['wpdb']->on_statement = static function ( string $sql ) use ( $fault ): void {
		$GLOBALS['wpdb']->fault = str_contains( $sql, $fault ) || str_contains( str_replace( 'SHOW COLUMNS FROM `wp_posts`', "pragma_table_info('wp_posts')", $sql ), $fault ) ? substr( $sql, 0, 20 ) : '';
	};
	run( $drive );
	$GLOBALS['wpdb']->on_statement = null;
	$GLOBALS['wpdb']->fault        = '';
	foreach ( THREE as $name ) {
		same( 'present search_failed' . ( 'information_schema' === $fault ? '' : ' wp_posts' ), after( $name ), "A table that cannot be read ({$fault}) keeps {$name}." );
		check( there( $drive, $name ), 'And it is there.' );
	}
}

// Kept by a run that goes on, and asked for again: it has not been searched for, so it waits.
$drive = site();
insert( 'wp_options', array( 'option_name' => 'a', 'option_value' => 'orphan.pdf' ) );
ask( 'orphan.pdf', 'old.srt' );
$asked                         = false;
$GLOBALS['wpdb']->on_statement = static function ( string $sql ) use ( &$asked ): void {
	// Once the first of them is found, and before the run is over.
	if ( ! $asked && str_contains( $sql, 'FROM `wp_pairs`' ) && 'present' === record( 'orphan.pdf' )['state'] ) {
		$asked = true;
		same( 1, ask( 'orphan.pdf' )['accepted'], 'Asked for again while the run goes on.' );
		$GLOBALS['wpdb']->pdo->exec( 'DELETE FROM wp_options' );
	}
};
( new Free_Library_Stored_Files_Deletion( $drive ) )->pass();
$GLOBALS['wpdb']->on_statement = null;
check( $asked, 'The moment was met.' );
same( array( 'going', 'gone' ), array( record( 'orphan.pdf' )['state'], record( 'old.srt' )['state'] ), 'This run leaves it alone.' );
run( $drive );
same( 'gone', after( 'orphan.pdf' ), 'The next run searches for it from the start.' );

// ------------------------------------------------------------ The claim under the lock.

foreach ( array(
	'a version'                => static fn() => version( 40, 1, 'local_file', 'free-library/items/2_x/orphan.pdf' ),
	'an address in a text'     => static fn() => $GLOBALS['wpdb']->pdo->exec( "UPDATE wp_free_library_items SET description = '<img src=\"/wp-content/uploads/free-library/items/2_x/orphan%2Epdf\">' WHERE id = 1" ),
	'an address all in escapes' => static fn() => $GLOBALS['wpdb']->pdo->exec( "UPDATE wp_free_library_items SET description = '<img src=\"/wp-content/uploads/free-library/items/2_x/%6Frph%61n.pd&#102;\">' WHERE id = 1" ),
	'escaped JSON'             => static fn() => version( 40, 1, 'url', 'https://x.example', 'ready', array( 'kept' => 'free-library/items/2_x/orphan.pdf' ) ),
	'a column without root'    => static fn() => $GLOBALS['wpdb']->pdo->exec( "UPDATE wp_free_library_items SET thumbnail_path = 'items/2_x/orphan.pdf' WHERE id = 1" ),
	'a version in the trash'   => static fn() => version( 40, 1, 'local_file', 'free-library/items/2_x/orphan.pdf', 'trashed' ),
	'an upload not yet saved'  => static fn() => version( 40, 0, 'local_file', 'free-library/items/2_x/orphan.pdf', 'pending' ),
) as $how => $use ) {
	$drive = site();
	ask( 'orphan.pdf' );
	// Saved after the search, before the claim.
	Held_Deletion::$before = static function () use ( $use ): void {
		$use();
	};
	run( $drive );
	same( 'present in_use', after( 'orphan.pdf' ), "Taken into use by {$how}: it stays." );
	check( there( $drive, 'orphan.pdf' ), 'On disk too.' );
}
$drive = site();
version( 40, 0, 'local_file', 'free-library/items/2_x/orphan.pdf', 'pending_delete' );
version( 41, 2, 'url', 'https://x.example', 'ready', array( 'original_source_value' => 'free-library/items/2_x/orphan.pdf' ) );
delete_and_run( $drive, 'orphan.pdf' );
same( 'gone', after( 'orphan.pdf' ), 'A version being removed and a replaced original are no use.' );
check( isset( $GLOBALS['cron']['free_library_finalize_media_deletions'] ), 'The version that waited for the file is looked at again.' );
unset( $GLOBALS['cron']['free_library_finalize_media_deletions'] );
$drive = site();
$GLOBALS['wpdb']->pdo->exec( "DELETE FROM wp_free_library_item_versions WHERE readiness_status = 'pending_delete'" );
delete_and_run( $drive, 'orphan.pdf' );
check( ! isset( $GLOBALS['cron']['free_library_finalize_media_deletions'] ), 'Not when none waits.' );

$drive = site();
ask( 'forgotten' );
version( 40, 1, 'google_drive', drive_id( 'forgotten' ) );
run( $drive );
same( 'present in_use', after( 'forgotten' ), 'A Drive file in use stays.' );
same( array(), $drive->binned, 'Nothing was binned.' );

// Whatever state says, the record must still allow it.
$drive = site( false );
$GLOBALS['wpdb']->pdo->exec( "UPDATE wp_free_library_stored_files SET state = 'going' WHERE name IN ('forgotten', 'portrait.jpg')" );
$GLOBALS['wpdb']->pdo->exec( "DELETE FROM wp_free_library_item_versions WHERE id = 18" );
run( $drive );
same( array( 'present not_ours', 'present not_ours' ), array( after( 'forgotten' ), after( 'portrait.jpg' ) ), 'A Drive file of unknown origin and an attachment are not deleted even when marked.' );
check( is_file( $GLOBALS['attached'][55] ) && array() === $drive->binned, 'Both are there.' );

// Adoption holds its lock: the file waits.
$drive                 = site();
$name                  = Free_Library_GDrive_Adoption_Service::lock_name( drive_id( 'forgotten' ) );
$GLOBALS['wpdb']->held = array( $name );
ask( 'forgotten', 'orphan.pdf' );
same( 'more', ( new Free_Library_Stored_Files_Deletion( $drive ) )->pass(), 'The rest goes on.' );
same( array( 'going', 'gone' ), array( record( 'forgotten' )['state'], record( 'orphan.pdf' )['state'] ), 'The held file waits.' );
same( 'busy', ( new Free_Library_Stored_Files_Deletion( $drive ) )->pass(), 'Only it is left.' );
$GLOBALS['wpdb']->held = array();
run( $drive );
same( 'gone', after( 'forgotten' ), 'Then it goes.' );
$adoption = file_get_contents( $root . 'services/class-free-library-gdrive-adoption-service.php' );
$drive                 = site();
$GLOBALS['wpdb']->held = array( $name );
ask( 'forgotten' );
$GLOBALS['wpdb']->pdo->exec( "UPDATE wp_free_library_stored_files SET state = 'leaving' WHERE name = 'forgotten'" );
same( 'busy', ( new Free_Library_Stored_Files_Deletion( $drive ) )->pass(), 'One that was being removed waits for the lock as well.' );
$GLOBALS['wpdb']->held = array();
run( $drive );
same( 'gone', after( 'forgotten' ), 'And goes then.' );
same( 2, substr_count( $adoption, 'self::lock_name( (string) $gdrive_id )' ), 'Adoption takes and gives the same lock.' );

// ------------------------------------------------------------ Storages that say no.

$drive = site();
public_file( 'items/2_x/grown.pdf' );
public_file( 'items/2_x/touched.pdf' );
public_file( 'items/2_x/linked.pdf' );
look( $drive );
ask( 'grown.pdf', 'touched.pdf', 'linked.pdf', 'orphan.pdf' );
file_put_contents( $GLOBALS['dir'] . '/wp/uploads/free-library/items/2_x/grown.pdf', 'more', FILE_APPEND );
touch( $GLOBALS['dir'] . '/wp/uploads/free-library/items/2_x/touched.pdf', time() - 100 );
unlink( $GLOBALS['dir'] . '/wp/uploads/free-library/items/2_x/linked.pdf' );
symlink( $GLOBALS['dir'] . '/elsewhere/secret.pdf', $GLOBALS['dir'] . '/wp/uploads/free-library/items/2_x/linked.pdf' );
run( $drive );
same( array( 'present changed', 'present changed', 'present changed', 'gone' ), array( after( 'grown.pdf' ), after( 'touched.pdf' ), after( 'linked.pdf' ), after( 'orphan.pdf' ) ), 'Only the recorded file is deleted.' );
check( is_file( $GLOBALS['dir'] . '/elsewhere/secret.pdf' ), 'And never through a link.' );
unlink( $GLOBALS['dir'] . '/wp/uploads/free-library/items/2_x/linked.pdf' );

if ( ! function_exists( 'posix_geteuid' ) || 0 !== posix_geteuid() ) {
	$drive = site();
	public_file( 'items/5_fixed/held.pdf' );
	look( $drive );
	ask( 'held.pdf' );
	chmod( $GLOBALS['dir'] . '/wp/uploads/free-library/items/5_fixed', 0500 );
	run( $drive );
	chmod( $GLOBALS['dir'] . '/wp/uploads/free-library/items/5_fixed', 0700 );
	same( 'present server_refused', after( 'held.pdf' ), 'A server that refuses keeps the file.' );
}

$drive            = site();
$drive->bin_fails = true;
ask( 'forgotten', 'document', 'native' );
run( $drive );
same( array( 'present drive_failed', 'present drive_failed', 'present drive_failed' ), array( after( 'forgotten' ), after( 'document' ), after( 'native' ) ), 'Drive fails once: all of them stay.' );
same( array( array( 'reason' => 'Google Drive could not move it to its bin.', 'files' => 3 ) ), Free_Library_Stored_Files_Deletion::progress()['kept'], 'Said once.' );

$drive            = site();
$drive->bin_fails = true;
ask( 'forgotten', 'document' );
Held_Deletion::$before = static function (): void {
	Held_Deletion::$before = null;
	ask( 'native' );
};
( new Held_Deletion( $drive ) )->pass();
same( array( 'present drive_failed', 'present drive_failed', 'going' ), array( after( 'forgotten' ), after( 'document' ), record( 'native' )['state'] ), 'One asked for since the run began waits for the next.' );
$drive->bin_fails = false;
run( $drive );
same( 'gone', after( 'native' ), 'Which deletes it.' );

$drive             = site();
$drive->bin_silent = true;
delete_and_run( $drive, 'forgotten' );
same( 'gone', after( 'forgotten' ), 'Only the answer was lost: Drive is asked once more, and the file is in its bin.' );

// ------------------------------------------------------------ A look and a deletion never run together.

$drive = site();
( new Free_Library_Stored_Files_Look( $drive ) )->request();
ask( 'orphan.pdf', 'forgotten' );
same( 'busy', ( new Free_Library_Stored_Files_Deletion( $drive ) )->pass(), 'The deletion waits for a look.' );
check( isset( $GLOBALS['cron'][ Free_Library_Stored_Files_Deletion::HOOK ] ), 'And comes back.' );
look( $drive );
same( array( 'going', 'going' ), array( record( 'orphan.pdf' )['state'], record( 'forgotten' )['state'] ), 'A look leaves what was asked for as it is.' );
$GLOBALS['wpdb']->held = array( Free_Library_GDrive_Adoption_Service::lock_name( drive_id( 'forgotten' ) ) );
( new Free_Library_Stored_Files_Deletion( $drive ) )->pass();
( new Free_Library_Stored_Files_Look( $drive ) )->request();
same( 'busy', ( new Free_Library_Stored_Files_Look( $drive ) )->pass(), 'A look waits for a deletion that has begun.' );
$GLOBALS['wpdb']->held = array();
run( $drive );
same( 'done', ( new Free_Library_Stored_Files_Look( $drive ) )->pass(), 'Then it looks.' );
$GLOBALS['wpdb']->locked = true;
same( 'busy', ( new Free_Library_Stored_Files_Deletion( $drive ) )->pass(), 'Two passes never run together.' );
$GLOBALS['wpdb']->locked = false;

// ------------------------------------------------------------ Removals cut short.

$cut = static function ( Bin_Drive $drive, string ...$names ): void {
	ask( ...$names );
	$GLOBALS['wpdb']->on_statement = static function ( string $sql ): void {
		if ( str_contains( $sql, "SET state = 'gone'" ) ) {
			throw new Killed();
		}
	};
	ini_set( 'error_log', $GLOBALS['dir'] . '/errors.log' );
	same( 'failed', ( new Free_Library_Stored_Files_Deletion( $drive ) )->pass(), 'The pass dies after the file is removed.' );
	$GLOBALS['wpdb']->on_statement = null;
};
$drive = site();
$cut( $drive, 'orphan.pdf' );
same( 'leaving', record( 'orphan.pdf' )['state'], 'The record says it was leaving.' );
run( $drive );
same( 'gone', after( 'orphan.pdf' ), 'The next pass records it as gone.' );

foreach ( array( 'a new file under its name' => 'changed', 'a use of the file' => 'in_use' ) as $what => $reason ) {
	$drive = site();
	ask( 'orphan.pdf' );
	// As a pass leaves it that dies between the claim and the removal.
	$GLOBALS['wpdb']->pdo->exec( "UPDATE wp_free_library_stored_files SET state = 'leaving' WHERE name = 'orphan.pdf'" );
	if ( 'changed' === $reason ) {
		public_file( 'items/2_x/orphan.pdf', 99 );
	} else {
		version( 40, 1, 'local_file', 'free-library/items/2_x/orphan.pdf' );
	}
	run( $drive );
	same( "present {$reason}", after( 'orphan.pdf' ), "Meanwhile {$what}: it is not removed." );
	check( there( $drive, 'orphan.pdf' ), 'It is there.' );
}

// A storage that never answers again does not hold everything up for ever.
$drive = site();
ask( 'forgotten' );
$GLOBALS['wpdb']->pdo->exec( "UPDATE wp_free_library_stored_files SET state = 'leaving' WHERE name = 'forgotten'" );
$drive->connected = false;
$drive->fail      = true;
$drive->bin_fails = true;
ini_set( 'error_log', $GLOBALS['dir'] . '/errors.log' );
same( 'failed', ( new Free_Library_Stored_Files_Deletion( $drive ) )->pass(), 'Drive cannot say whether the file is there.' );
same( 'leaving', after( 'forgotten' ), 'Its record waits.' );
$GLOBALS['wpdb']->pdo->exec( "UPDATE wp_free_library_stored_files SET going_at = '2020-01-01 00:00:00' WHERE name = 'forgotten'" );
same( 'done', ( new Free_Library_Stored_Files_Deletion( $drive ) )->pass(), 'After a day nothing waits for it.' );
same( 'present drive_failed', after( 'forgotten' ), 'It counts as not deleted until a look says more.' );

// WordPress connects again by itself, and then the locks are gone.
$drive = site();
insert( 'wp_lines', array( 'line' => 'nothing to see' ) );
ask( 'orphan.pdf' );
Held_Deletion::$after = static function (): void {
	++$GLOBALS['wpdb']->connection;
};
same( 'failed', ( new Held_Deletion( $drive ) )->pass(), 'The connection was lost between the reading and the claim.' );
Held_Deletion::$after = null;
check( there( $drive, 'orphan.pdf' ), 'Nothing is removed without the lock.' );
run( $drive );
same( 'gone', after( 'orphan.pdf' ), 'The next pass removes it.' );

// Lost at the commit itself, which then commits nothing on the new connection.
$drive = site();
insert( 'wp_lines', array( 'line' => 'nothing to see' ) );
ask( 'orphan.pdf' );
$GLOBALS['wpdb']->on_statement = static function ( string $sql ): void {
	if ( 'COMMIT' === $sql && 'leaving' === after( 'orphan.pdf' ) ) {
		$GLOBALS['wpdb']->on_statement = null;
		$GLOBALS['wpdb']->pdo->exec( 'ROLLBACK' );
		$GLOBALS['wpdb']->pdo->exec( 'BEGIN' );
		++$GLOBALS['wpdb']->connection;
	}
};
same( 'failed', ( new Free_Library_Stored_Files_Deletion( $drive ) )->pass(), 'The connection was lost at the commit.' );
check( null === $GLOBALS['wpdb']->on_statement && there( $drive, 'orphan.pdf' ), 'Nothing is removed on a claim that was not kept.' );
run( $drive );
same( 'gone', after( 'orphan.pdf' ), 'The next pass removes it, too.' );

// Every statement in turn: the process dies there, or the database fails there.
foreach ( array( 'dies', 'fails' ) as $how ) {
	for ( $at = 1; $at < 1000; $at++ ) {
		$drive = site();
		insert( 'wp_posts', array( 'post_content' => 'nothing to see' ) );
		same( 3, ask( ...THREE )['accepted'], 'Asked.' );
		$from = $GLOBALS['wpdb']->statements;
		$hit  = false;

		$GLOBALS['wpdb']->on_statement = static function ( string $sql, int $number ) use ( $how, $at, $from, &$hit ): void {
			$GLOBALS['wpdb']->fault = '';
			if ( $number === $from + $at ) {
				$hit = true;
				if ( 'dies' === $how ) {
					throw new Killed();
				}
				$GLOBALS['wpdb']->fault = $sql;
			}
		};
		// Locks are asked through get_var, which does not count.
		( new Free_Library_Stored_Files_Deletion( $drive ) )->pass();
		$GLOBALS['wpdb']->on_statement = null;
		$GLOBALS['wpdb']->fault        = '';
		if ( ! $hit ) {
			break;
		}
		foreach ( THREE as $name ) {
			check( there( $drive, $name ) || in_array( record( $name )['state'], array( 'leaving', 'gone' ), true ), "{$how} at {$at}: {$name} is never gone with a record that says it is there." );
		}
		run( $drive );
		foreach ( THREE as $name ) {
			$state = record( $name )['state'];
			same( there( $drive, $name ) ? 'present' : 'gone', $state, "{$how} at {$at}: after the next run {$name} is there with its record, or gone and recorded." );
			if ( 'dies' === $how ) {
				same( 'gone', $state, "{$how} at {$at}: {$name} is deleted in the end." );
			}
		}
		same( 'idle', Free_Library_Stored_Files_Deletion::progress()['state'], "{$how} at {$at}: nothing waits." );
	}
	check( $at > 20 && $at < 1000, "Every statement of a pass was tried: {$at}." );
}
// The state that cannot be stored.
$drive = site();
ask( ...THREE );
$GLOBALS['stuck'] = true;
same( 'failed', ( new Free_Library_Stored_Files_Deletion( $drive ) )->pass(), 'A state that cannot be stored stops the pass.' );
$GLOBALS['stuck'] = false;
foreach ( THREE as $name ) {
	check( there( $drive, $name ), "Nothing is deleted then: {$name}." );
}
run( $drive );
same( 3, Free_Library_Stored_Files_Deletion::progress()['deleted'], 'The next run does it.' );

// ------------------------------------------------------------ The file trash.

$trashed = static function ( int $days, int $ago ): Bin_Drive {
	$drive  = site();
	$marker = Free_Library_Item_File_Trash_State::make_marker( gmdate( 'Y-m-d H:i:s', time() - $ago * DAY_IN_SECONDS ), 1, $days, false );
	$prior  = array( 'pdf_replacement' => array( 'prior_cover' => array( 'thumbnail_path' => 'free-library/items/2_x/old-cover.jpg' ) ) );
	$pdo    = $GLOBALS['wpdb']->pdo;
	$pdo->exec( 'UPDATE wp_free_library_item_versions SET source_metadata = ' . $pdo->quote( json_encode( $prior + array( 'file_trash_v1' => $marker ) ) ) . ' WHERE id = 11' );
	return $drive;
};
$drive = $trashed( 30, 31 );
$files = new Test_Item_Files();
$answer = ( new Free_Library_Stored_Files( $files ) )->delete( ids_of( 'trashed.pdf', 'old-cover.jpg' ), 1 );
same( array( 2, array() ), array( $answer['accepted'], $answer['refused'] ), 'Both files of an expired version.' );
same( array( array( 2, 11, 1, 1 ) ), $files->calls, 'Its version is removed once, by the item’s own command.' );
run( $drive );
same( array( 'gone', 'gone' ), array( after( 'trashed.pdf' ), after( 'old-cover.jpg' ) ), 'Then they are deleted.' );

$drive          = $trashed( 30, 31 );
$files          = new Test_Item_Files();
$files->refusal = new WP_Error( 'no', 'Readers have notes in it.' );
$answer         = ( new Free_Library_Stored_Files( $files ) )->delete( ids_of( 'trashed.pdf' ), 1 );
same( array( 0, array( array( 'reason' => 'Its version in the file trash could not be removed: Readers have notes in it.', 'files' => 1 ) ) ), array( $answer['accepted'], $answer['refused'] ), 'The command’s refusal is the reason.' );
same( 'present', record( 'trashed.pdf' )['state'], 'It stays.' );
$drive = $trashed( 30, 1 );
$files = new Test_Item_Files();
( new Free_Library_Stored_Files( $files ) )->delete( ids_of( 'trashed.pdf' ), 1 );
same( array(), $files->calls, 'Nothing is removed before its time.' );

// ------------------------------------------------------------ Set aside.

$drive   = site( false );
$service = new Free_Library_Stored_Files();
same( 1, $service->set_aside( ids_of( 'document', 'orphan.pdf', 'book.pdf', 'shared' ), true ), 'Only unused Drive files.' );
same( 'aside', record( 'document' )['standing'], 'Set aside.' );
look( $drive );
same( 'aside', record( 'document' )['standing'], 'A look keeps it aside.' );
$summary = $service->summary();
same( 1, $summary['lists']['aside']['files'], 'It has a list of its own.' );
same( 'document', $service->page( array( 'list' => 'aside', 'place' => '', 'q' => '', 'sort' => 'name', 'order' => 'asc', 'page' => 1, 'per_page' => 10 ) )['rows'][0]['name'], 'And is in it.' );
version( 40, 1, 'google_drive', drive_id( 'document' ) );
look( $drive );
same( 'used', record( 'document' )['standing'], 'A used one is used as always.' );
$GLOBALS['wpdb']->pdo->exec( 'DELETE FROM wp_free_library_item_versions WHERE id = 40' );
look( $drive );
same( 'aside', record( 'document' )['standing'], 'And aside again when not.' );
same( 1, $service->set_aside( ids_of( 'document' ), false ), 'Brought back.' );
same( 'unused', record( 'document' )['standing'], 'Unused again.' );

// Set aside once, then used, and now in the file trash with its time over: it goes with its version.
$drive   = site();
$files   = new Test_Item_Files();
$service = new Free_Library_Stored_Files( $files );
same( 1, $service->set_aside( ids_of( 'document' ), true ), 'Set aside.' );
version( 40, 1, 'google_drive', drive_id( 'document' ), 'trashed', $marker( 30, 31 ) );
look( $drive );
same( array( 'trash', '1' ), array( record( 'document' )['standing'], record( 'document' )['is_aside'] ), 'In the trash, and still marked.' );
same( array( 1, array() ), array_values( $service->delete( ids_of( 'document' ), 1 ) ), 'It is accepted.' );
same( 1, count( $files->calls ), 'Its version is removed.' );
run( $drive );
same( 'gone', after( 'document' ), 'And it goes.' );

// ------------------------------------------------------------ Removed versions and the clean-up queue.

$drive = site();
$media = ( new ReflectionClass( Free_Library_Media_Service::class ) )->newInstanceWithoutConstructor();
$check = new ReflectionMethod( Free_Library_Media_Service::class, 'preflight_finalizer_references' );
$of    = static function ( string $type, string $value ) use ( $media, $check ) {
	$result = $check->invoke( $media, (object) array( 'provider_managed' => 1, 'source_type' => $type, 'source_value' => $value, 'source_metadata' => '' ) );
	return is_wp_error( $result ) ? $result->get_error_code() : $result;
};
$before = array( $of( 'local_file', 'free-library/items/2_x/orphan.pdf' ), $of( 'google_drive', drive_id( 'forgotten' ) ) );
same( array( 'reference_write_coordination_required', 'reference_write_coordination_required' ), $before, 'Managed files are deferred while they exist.' );
delete_and_run( $drive, 'orphan.pdf', 'forgotten' );
same( array( true, true ), array( $of( 'local_file', 'free-library/items/2_x/orphan.pdf' ), $of( 'google_drive', drive_id( 'forgotten' ) ) ), 'Once deleted, the removed version can be finished.' );
same( 'reference_write_coordination_required', $of( 'google_drive', drive_id( 'document' ) ), 'Others are not.' );
same( 'reference_write_coordination_required', $of( 'media_library_id', '55' ), 'Attachments never.' );
$GLOBALS['options']['free_library_external_media_cleanup_queue'] = array(
	drive_id( 'forgotten' ) => array( 'provider' => 'google_drive', 'source_value' => drive_id( 'forgotten' ), 'mode' => 'retire_when_unreferenced', 'reason' => 'x' ),
);
same( array( 'status' => 'deleted' ), Free_Library_External_Media_Cleanup::process_google_drive_id( drive_id( 'forgotten' ) ), 'Its clean-up entry ends.' );
same( array(), $GLOBALS['options']['free_library_external_media_cleanup_queue'], 'And is dropped.' );

// ------------------------------------------------------------ Moving a Drive file to the bin.

$service = new class() {
	public $files;
	public $trashed = false;
	public $code    = 0;
	public $calls   = array();
	public function __construct() {
		$this->files = $this;
	}
	private function file() {
		return new class( $this->trashed ) {
			public function __construct( private bool $trashed ) {}
			public function getTrashed() { return $this->trashed; }
		};
	}
	public function get( $id, $options ) {
		$this->calls[] = 'get ' . $options['fields'];
		if ( $this->code ) {
			throw new RuntimeException( 'x', $this->code );
		}
		return $this->file();
	}
	public function update( $id, $file ) {
		$this->calls[] = 'update ' . json_encode( $file->fields );
		$this->trashed = true;
		return $this->file();
	}
};
final class Bin_API extends Free_Library_Google_Drive_API {
	public $service;
	public function is_authorized() { return true; }
	public function get_client() { return (object) array(); }
	protected function require_client() { return (object) array(); }
	protected function new_drive_service( $client ) { return $this->service; }
}
$api          = ( new ReflectionClass( Bin_API::class ) )->newInstanceWithoutConstructor();
$api->service = $service;
same( true, $api->bin_file( 'abc' ), 'Moved to the bin.' );
same( true, $api->bin_file( 'abc' ), 'Already there.' );
same( array( 'get id,trashed', 'update {"trashed":true}', 'get id,trashed' ), $service->calls, 'Asked first, then binned.' );
$service->code = 404;
same( true, $api->bin_file( 'abc' ), 'Already gone.' );
$service->code = 500;
check( is_wp_error( $api->bin_file( 'abc' ) ), 'A failure is one.' );
$drive_source = file_get_contents( $root . 'class-free-library-google-drive-api.php' );
$method       = substr( $drive_source, strpos( $drive_source, 'function bin_file' ), 1200 );
check( false === strpos( $method, '->delete(' ), 'Never a permanent delete.' );
check( false === strpos( file_get_contents( $root . 'core/class-free-library-stored-files-deletion.php' ), 'delete_file' ), 'The deletion uses neither storage’s delete.' );

// ------------------------------------------------------------ Routes.

$drive = site();
$rest  = new Free_Library_REST_Stored_Files_Controller( $drive );
foreach ( array( null, array(), '5', range( 1, 201 ), array( 0 ), array( 'x' ), array( 1, -2 ) ) as $ids ) {
	same( 400, $rest->delete_files( new Test_Request( array( 'ids' => $ids ) ) )->get_error_data()['status'], 'Refused: ' . json_encode( $ids ) );
}
same( 400, $rest->set_aside( new Test_Request( array( 'ids' => array( 1 ), 'aside' => 'yes' ) ) )->get_error_data()['status'], 'Aside is true or false.' );
$response = $rest->delete_files( new Test_Request( array( 'ids' => ids_of( 'orphan.pdf', 'book.pdf' ) ) ) );
same( array( 202, 1, 1 ), array( $response->status, $response->data['accepted'], $response->data['refused'][0]['files'] ), 'Accepted and refused.' );
same( array( 'state' => 'idle', 'files' => 0, 'deleted' => 1, 'kept' => array() ), $response->data['summary']['deletion'], 'A first pass deletes what it can at once.' );
$response = $rest->set_aside( new Test_Request( array( 'ids' => ids_of( 'document' ), 'aside' => true ) ) );
same( array( 200, 1, 1 ), array( $response->status, $response->data['changed'], $response->data['summary']['lists']['aside']['files'] ), 'Set aside.' );
$GLOBALS['wpdb']->fault = 'stored_files';
same( 503, $rest->delete_files( new Test_Request( array( 'ids' => array( 1 ) ) ) )->get_error_data()['status'], 'An unreadable database is said.' );
$GLOBALS['wpdb']->fault = '';

// ------------------------------------------------------------ The command line.

final class WP_CLI {
	public static $said = array();
	public static $yes  = true;
	public static function error( $text ) { throw new DomainException( $text ); }
	public static function warning( $text ) { self::$said[] = 'warning ' . $text; }
	public static function success( $text ) { self::$said[] = 'success ' . $text; }
	public static function line( $text ) { self::$said[] = $text; }
	public static function confirm( $question, $assoc ) {
		self::$said[] = 'confirm ' . $question;
		if ( ! self::$yes && ! isset( $assoc['yes'] ) ) {
			throw new DomainException( 'no' );
		}
	}
}
$drive = site();
$cli   = new Free_Library_Stored_Files_CLI();
$id    = static fn( string $name ) => record( $name )['id'];
WP_CLI::$yes = false;
try {
	$cli->delete( array( $id( 'orphan.pdf' ) ), array() );
} catch ( DomainException $error ) {
	same( 'no', $error->getMessage(), 'Asked first.' );
}
same( 'present', record( 'orphan.pdf' )['state'], 'A no changes nothing.' );
WP_CLI::$yes  = true;
WP_CLI::$said = array();
$cli->delete( array( $id( 'orphan.pdf' ), $id( 'book.pdf' ) ), array( 'yes' => true ) );
same(
	array( 'warning 1 left alone. Something uses it.', 'confirm Delete 1 file (32 bytes) for good: 1 on the server, public?', 'success Nothing waits. Deleted in the last run: 1.' ),
	WP_CLI::$said,
	'Says number, size and place, and runs it.'
);
WP_CLI::$said = array();
$cli->aside( array( $id( 'document' ) ), array() );
$cli->aside( array( $id( 'document' ) ), array( 'back' => true ) );
same( array( 'success 1 file changed.', 'success 1 file changed.' ), WP_CLI::$said, 'Aside and back.' );
$answers = array();
foreach ( array( 'bucket', 'nextcloud' ) as $place ) {
	WP_CLI::$said = array();
	try {
		$cli->move( array( $id( 'document' ) ), array( 'to' => $place ) );
	} catch ( DomainException $error ) {
		WP_CLI::$said[] = $error->getMessage();
	}
	$answers[] = WP_CLI::$said;
}
check( array() !== $answers[0] && $answers[0] === $answers[1], 'A Nextcloud is moved to as a bucket is: ' . json_encode( $answers ) );
foreach ( array( array(), array( 'x' ), array( '0' ) ) as $args ) {
	try {
		$cli->delete( $args, array() );
		check( false, 'Refused.' );
	} catch ( DomainException $error ) {
		check( str_starts_with( $error->getMessage(), 'Usage' ), 'Usage is said.' );
	}
}

echo "Stored files deletion: {$assertions} assertions passed.\n";

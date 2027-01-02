<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Standalone contract with its own small doubles.
/**
 * The files of a recording that has several (ADR-0238): their order, one
 * timeline, and which file an address may name.
 *
 * The class is real and runs its SQL against SQLite; WordPress is a double.
 *
 * @package FreeLibraryTests
 */

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );

function add_action( ...$arguments ) { $GLOBALS['hooks'][] = $arguments[0]; }
function wp_json_encode( $value, $flags = 0 ) { return json_encode( $value, $flags ); }

/** The part of wpdb this class uses, on SQLite. */
final class Test_WPDB {
	public $prefix     = 'wp_';
	public $last_error = '';
	/** Part of a statement that fails. */
	public string $fault = '';
	public int $queries  = 0;
	public PDO $pdo;

	public function __construct() {
		$this->pdo = new PDO( 'sqlite::memory:', null, null, array( PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_STRINGIFY_FETCHES => true ) );
	}
	public function prepare( $query, ...$values ) {
		return preg_replace_callback(
			'/%[dsi]/',
			function ( $found ) use ( &$values ) {
				$value = array_shift( $values );
				return match ( $found[0] ) {
					'%d' => (string) (int) $value,
					'%i' => '`' . $value . '`',
					default => $this->pdo->quote( (string) $value ),
				};
			},
			$query
		);
	}
	private function fails( string $sql ): bool {
		++$this->queries;
		$fails            = '' !== $this->fault && str_contains( $sql, $this->fault );
		$this->last_error = $fails ? 'The database said no.' : '';
		return $fails;
	}
	public function get_results( $sql, $output = 'OBJECT' ) {
		return $this->fails( $sql ) ? null : $this->pdo->query( $sql )->fetchAll( 'ARRAY_A' === $output ? PDO::FETCH_ASSOC : PDO::FETCH_OBJ );
	}
	public function get_row( $sql ) { return $this->get_results( $sql )[0] ?? null; }
	public function get_col( $sql ) { return $this->fails( $sql ) ? array() : $this->pdo->query( $sql )->fetchAll( PDO::FETCH_COLUMN ); }
	public function query( $sql ) { return $this->fails( $sql ) ? false : $this->pdo->exec( $sql ); }
}
final class Free_Library_Database {
	public static function instance(): self { return new self(); }
	public function get_table_name( $name ) { return 'wp_free_library_' . $name; }
}

require dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-recording-parts.php';

$assertions = 0;
function check( $condition, string $message ): void {
	++$GLOBALS['assertions'];
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}
/** A file as the scan measured it. */
function part( int $version_id, float $duration, string $title = '', array $chapters = array() ): array {
	return compact( 'version_id', 'duration', 'title', 'chapters' );
}

$wpdb = new Test_WPDB();
$wpdb->pdo->exec( 'CREATE TABLE wp_free_library_recording_parts (id INTEGER PRIMARY KEY, recording_id INTEGER, version_id INTEGER UNIQUE, position INTEGER, duration DECIMAL(12,3), title TEXT, chapters TEXT)' );
$wpdb->pdo->exec( 'CREATE TABLE wp_free_library_item_versions (id INTEGER PRIMARY KEY, item_id INTEGER, readiness_status TEXT)' );
foreach ( array( array( 10, 1, 'ready' ), array( 11, 1, 'part' ), array( 12, 1, 'part' ), array( 20, 2, 'ready' ), array( 21, 2, 'part' ), array( 30, 3, 'ready' ) ) as $row ) {
	$wpdb->pdo->exec( 'INSERT INTO wp_free_library_item_versions VALUES (' . $row[0] . ', ' . $row[1] . ", '" . $row[2] . "')" );
}
$recording = (object) array( 'id' => 10, 'item_id' => 1 );

// --- Writing and reading. ---------------------------------------------------
// The file that the item shows need not be the first one.
$files = array( part( 11, 61.5, 'Opening' ), part( 10, 100.25, 'Żółw', array( array( 'start' => 0.0, 'title' => 'One' ), array( 'start' => 50.0, 'title' => 'Two' ) ) ), part( 12, 30.0 ) );
check( Free_Library_Recording_Parts::save( 10, $files ), 'the files are written' );
$read = Free_Library_Recording_Parts::of( 10 );
check( array( 11, 10, 12 ) === array_column( $read, 'version_id' ) && array( 1, 2, 3 ) === array_column( $read, 'position' ), 'the files keep their order' );
check( array( 61.5, 100.25, 30.0 ) === array_column( $read, 'duration' ), 'the files keep their lengths' );
check( 'Żółw' === $read[1]['title'] && 'Two' === $read[1]['chapters'][1]['title'] && array() === $read[0]['chapters'], 'the files keep names and chapters' );
check( Free_Library_Recording_Parts::save( 10, $files ) && 3 === count( Free_Library_Recording_Parts::of( 10 ) ), 'writing again replaces' );
check( ! Free_Library_Recording_Parts::save( 10, array( part( 11, 1.0 ) ) ), 'a recording is one of its files' );
check( ! Free_Library_Recording_Parts::save( 10, array() ) && 3 === count( Free_Library_Recording_Parts::of( 10 ) ), 'no files change nothing' );
check( array() === Free_Library_Recording_Parts::of( 30 ), 'a recording of one file that nobody measured has none' );
$wpdb->fault = 'SELECT p.version_id';
check( null === Free_Library_Recording_Parts::of( 10 ), 'what cannot be read is not taken for nothing' );
$wpdb->fault = 'INSERT INTO';
check( ! Free_Library_Recording_Parts::save( 30, array( part( 30, 1.0 ) ) ), 'a failed write is said' );
$wpdb->fault = '';

// --- One timeline. ----------------------------------------------------------
$whole = Free_Library_Recording_Parts::timeline( $read );
check( 191.75 === $whole['duration'], 'the whole is as long as its files' );
check( array( 0.0, 61.5, 161.75 ) === array_column( $whole['parts'], 'start' ), 'each file begins where the last one ends' );
check( array( 0.0, 61.5, 111.5, 161.75 ) === array_column( $whole['chapters'], 'start' ), 'chapters of a file are moved to their place in the whole' );
check( array( 'Opening', 'One', 'Two', '' ) === array_column( $whole['chapters'], 'title' ), 'a file without chapters is one itself' );
$late = Free_Library_Recording_Parts::timeline( array( array( 'position' => 1 ) + part( 1, 100.0, 'File', array( array( 'start' => 20.0, 'title' => 'Late' ), array( 'start' => 100.0, 'title' => 'Beyond' ) ) ) ) );
check( array( array( 'start' => 0.0, 'title' => 'File' ), array( 'start' => 20.0, 'title' => 'Late' ) ) === $late['chapters'], 'what comes before the first chapter belongs to the file, and nothing lies beyond its end' );
$bare = Free_Library_Recording_Parts::timeline( array( array( 'position' => 1 ) + part( 1, 100.0, 'File', array( array( 'start' => 0.4, 'title' => '' ) ) ) ) );
check( array( array( 'start' => 0.4, 'title' => 'File' ) ) === $bare['chapters'], 'a single chapter without a name takes the name of its file' );

// --- Which file an address may name. ----------------------------------------
check( 11 === (int) Free_Library_Recording_Parts::version_at( $recording, 1 )->id && 10 === (int) Free_Library_Recording_Parts::version_at( $recording, 2 )->id, 'an address names a file by its place' );
check( null === Free_Library_Recording_Parts::version_at( $recording, 4 ) && null === Free_Library_Recording_Parts::version_at( $recording, 0 ), 'there is no file beyond the last' );
check( null === Free_Library_Recording_Parts::version_at( (object) array( 'id' => 11, 'item_id' => 1 ), 1 ), 'a part is no recording itself' );
check( Free_Library_Recording_Parts::save( 20, array( part( 20, 5.0 ), part( 21, 5.0 ) ) ), 'a second recording is written' );
$wpdb->pdo->exec( 'UPDATE wp_free_library_item_versions SET item_id = 9 WHERE id = 21' );
check( null === Free_Library_Recording_Parts::version_at( (object) array( 'id' => 20, 'item_id' => 2 ), 2 ), 'a file that went to another item is not sent' );
$wpdb->pdo->exec( "UPDATE wp_free_library_item_versions SET readiness_status = 'pending_delete' WHERE id = 12" );
check( null === Free_Library_Recording_Parts::version_at( $recording, 3 ), 'a file that is being deleted is not sent' );
// The one in the middle goes: what follows moves up, for the timeline and for the addresses alike.
check( Free_Library_Recording_Parts::save( 40, array( part( 40, 1.0, 'One' ), part( 41, 2.0, 'Two' ), part( 42, 3.0, 'Three' ) ) ), 'a third recording is written' );
$wpdb->pdo->exec( "INSERT INTO wp_free_library_item_versions VALUES (40, 4, 'ready'), (42, 4, 'part')" );
$third = (object) array( 'id' => 40, 'item_id' => 4 );
$left  = Free_Library_Recording_Parts::timeline( Free_Library_Recording_Parts::of( 40 ) );
check( 4.0 === $left['duration'] && array( 'One', 'Three' ) === array_column( $left['chapters'], 'title' ), 'a file that is gone leaves no time behind' );
check( 42 === (int) Free_Library_Recording_Parts::version_at( $third, 2 )->id && null === Free_Library_Recording_Parts::version_at( $third, 3 ), 'and the address of the second file gives the second that is there' );
check( ! property_exists( Free_Library_Recording_Parts::version_at( $third, 2 ), 'is_ours' ), 'a version is given as it is stored' );
check( array( 40 => array( 'files' => 2, 'duration' => 4.0 ) ) === Free_Library_Recording_Parts::summaries( array( 40 ) ), 'nor is it counted' );

// --- Lists and deletion. ----------------------------------------------------
$wpdb->queries = 0;
check( array( 10 => array( 'files' => 2, 'duration' => 161.75 ), 20 => array( 'files' => 2, 'duration' => 10.0 ) ) === Free_Library_Recording_Parts::summaries( array( 10, 20, 30 ) ) && 1 === $wpdb->queries, 'one question measures all recordings of a list' );
check( array() === Free_Library_Recording_Parts::summaries( array() ) && 1 === $wpdb->queries, 'nothing is asked about nothing' );
check( array( 30, 10, 11, 12 ) === Free_Library_Recording_Parts::with_parts( array( 30, 10 ) ), 'a recording goes with all of its files' );
$wpdb->fault = 'SELECT version_id';
check( null === Free_Library_Recording_Parts::with_parts( array( 10 ) ), 'a deletion is not begun when the files cannot be read' );
$wpdb->fault = '';
$wpdb->pdo->exec( 'DELETE FROM wp_free_library_item_versions WHERE id = 20' );
Free_Library_Recording_Parts::register_hooks();
check( array( 'free_library_daily_gc' ) === $GLOBALS['hooks'], 'the daily housekeeping sweeps' );
Free_Library_Recording_Parts::sweep();
check( array() === Free_Library_Recording_Parts::of( 20 ) && 2 === count( Free_Library_Recording_Parts::of( 10 ) ), 'the sweep drops what belongs to a recording that is gone' );

echo "Recording parts: {$assertions} assertions passed.\n";

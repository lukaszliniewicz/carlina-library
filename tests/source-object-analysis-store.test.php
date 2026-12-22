<?php
/**
 * Contract coverage for the source object analysis store.
 *
 * The database double runs the store's prepared statements against an
 * in-memory SQLite database, so the waiting conditions, the revision guards and
 * the transaction outcomes are exercised as SQL rather than imitated.
 */

define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );
define( 'ARRAY_A', 'ARRAY_A' );

require_once __DIR__ . '/../free-library/includes/core/class-free-library-source-object-analysis-store.php';

function analysis_store_assert( $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

function analysis_store_same( $expected, $actual, string $message ): void {
	analysis_store_assert( $expected === $actual, $message . ' (expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ')' );
}

/** A wpdb double backed by SQLite. */
final class Analysis_Store_Fake_WPDB {
	public $last_error = '';
	public $db;
	public $fail_write = '';
	public $fail_commit = false;
	public $fail_rollback = false;
	public $in_transaction = false;
	public $list_queries = 0;
	public $write_count = 0;
	private $prepared = array();

	public function __construct() {
		$this->db = new SQLite3( ':memory:' );
		$this->db->enableExceptions( true );
		$this->db->exec(
			'CREATE TABLE wp_free_library_catalogue_sources (id INTEGER PRIMARY KEY, source_uuid TEXT, configuration_generation INTEGER);
			CREATE TABLE wp_free_library_source_scan_sessions (id INTEGER PRIMARY KEY, scan_fingerprint TEXT, source_id INTEGER, source_configuration_generation INTEGER, lifecycle_state TEXT);
			CREATE TABLE wp_free_library_source_objects (id INTEGER PRIMARY KEY, object_uuid TEXT, source_id INTEGER, locator_ref TEXT, observation_revision INTEGER, observation_state TEXT, size_bytes INTEGER, etag_fingerprint TEXT, sample_fingerprint TEXT);
			CREATE TABLE wp_free_library_source_object_analyses (id INTEGER PRIMARY KEY AUTOINCREMENT, source_object_id INTEGER UNIQUE, source_id INTEGER, observation_revision INTEGER, analyser_version INTEGER, state TEXT, reason_code TEXT, attempts INTEGER, scan_id INTEGER, format TEXT, size_bytes INTEGER, sample_fingerprint TEXT, full_hash TEXT, metadata TEXT, metadata_fingerprint TEXT, folder_fingerprint TEXT NOT NULL, needs_grouping INTEGER NOT NULL DEFAULT 1, created_at TEXT, updated_at TEXT)'
		);
	}

	public function suppress_errors( $suppress = true ) {
		return false;
	}

	public function prepare( $query, $args ) {
		$index = 0;
		$sql   = preg_replace_callback(
			'/%[ds]/',
			static function ( array $match ) use ( $args, &$index ) {
				$value = $args[ $index++ ];
				return '%d' === $match[0] ? (string) (int) $value : "'" . SQLite3::escapeString( (string) $value ) . "'";
			},
			$query
		);
		$token                    = 'prepared_' . count( $this->prepared );
		$this->prepared[ $token ] = $sql;
		return $token;
	}

	public function query( $query ) {
		if ( 0 === strpos( $query, 'SAVEPOINT ' ) ) {
			return 0;
		}
		if ( 0 === strpos( $query, 'RELEASE SAVEPOINT ' ) ) {
			if ( $this->in_transaction ) {
				return 0;
			}
			$this->last_error = 'SAVEPOINT does not exist';
			return false;
		}
		if ( 'START TRANSACTION' === $query ) {
			$this->db->exec( 'BEGIN' );
			$this->in_transaction = true;
			return 0;
		}
		if ( 'COMMIT AND NO CHAIN NO RELEASE' === $query ) {
			if ( $this->fail_commit ) {
				$this->fail_commit = false;
				$this->last_error  = 'commit failed';
				return false;
			}
			$this->db->exec( 'COMMIT' );
			$this->in_transaction = false;
			return 0;
		}
		if ( 'ROLLBACK AND NO CHAIN NO RELEASE' === $query ) {
			if ( $this->fail_rollback ) {
				$this->last_error = 'rollback failed';
				return false;
			}
			$this->db->exec( 'ROLLBACK' );
			$this->in_transaction = false;
			return 0;
		}
		$sql = $this->prepared[ $query ];
		if ( '' !== $this->fail_write && false !== strpos( $sql, $this->fail_write ) ) {
			$this->fail_write = '';
			return false;
		}
		// MySQL reports no affected row when a value does not change.
		if ( preg_match( "/^UPDATE wp_free_library_source_objects SET sample_fingerprint = '([0-9a-f]+)' WHERE id = (\\d+)/", $sql, $match ) && $this->db->querySingle( 'SELECT sample_fingerprint FROM wp_free_library_source_objects WHERE id = ' . $match[2] ) === $match[1] ) {
			return 0;
		}
		$this->db->exec( $sql );
		++$this->write_count;
		return $this->db->changes();
	}

	public function get_row( $query, $format = 'ARRAY_A' ) {
		if ( 'SHOW ERRORS LIMIT 1' === $query ) {
			$this->last_error = '';
			return array( 'Code' => 1305 );
		}
		$rows = $this->select( $query );
		return $rows[0] ?? null;
	}

	public function get_results( $query, $format = 'ARRAY_A' ) {
		++$this->list_queries;
		return $this->select( $query );
	}

	private function select( string $query ): array {
		$result = $this->db->query( str_replace( ' FOR UPDATE', '', $this->prepared[ $query ] ) );
		$rows   = array();
		while ( true ) {
			$row = $result->fetchArray( SQLITE3_ASSOC );
			if ( false === $row ) {
				return $rows;
			}
			$rows[] = array_map( static function ( $value ) { return null === $value ? null : (string) $value; }, $row );
		}
	}

	public function add_source( int $id = 1, string $uuid = '11111111-1111-4111-8111-111111111111', int $generation = 1 ): void {
		$this->db->exec( "INSERT INTO wp_free_library_catalogue_sources VALUES ({$id}, '{$uuid}', {$generation})" );
	}

	public function add_scan( int $id, string $state = 'completed', int $source = 1, int $generation = 1 ): string {
		$scan_ref = 'scan_v1_analysis_' . str_pad( (string) $id, 4, '0', STR_PAD_LEFT );
		$this->db->exec( "INSERT INTO wp_free_library_source_scan_sessions VALUES ({$id}, '" . hash( 'sha256', $scan_ref ) . "', {$source}, {$generation}, '{$state}')" );
		return $scan_ref;
	}

	public function add_object( int $id, string $locator, int $revision = 1, string $state = 'available', int $source = 1 ): void {
		$uuid = sprintf( '00000000-0000-4000-8000-%012d', $id );
		$this->db->exec( "INSERT INTO wp_free_library_source_objects VALUES ({$id}, '{$uuid}', {$source}, '{$locator}', {$revision}, '{$state}', 100, '" . str_repeat( 'e', 64 ) . "', NULL)" );
	}

	public function exec( string $sql ): void {
		$this->db->exec( $sql );
	}

	public function analysis( int $object_id ): ?array {
		$row = $this->db->querySingle( "SELECT * FROM wp_free_library_source_object_analyses WHERE source_object_id = {$object_id}", true );
		return array() === $row ? null : $row;
	}

	public function object_sample( int $object_id ): ?string {
		return $this->db->querySingle( "SELECT sample_fingerprint FROM wp_free_library_source_objects WHERE id = {$object_id}" );
	}
}

$report = array( 'verified' => true, 'phase' => 'verify', 'schema_version' => 13, 'target_schema_version' => 13, 'status' => 'verified', 'phase_state' => 'verified', 'schema_state' => 'ready', 'marker_state' => 'valid', 'marker_status' => 'ready', 'marker_schema_version' => 13, 'writes' => array( 'tables' => array(), 'options' => array() ), 'errors' => array() );
$ready  = static function () use ( $report ): array { return $report; };
$make   = static function ( Analysis_Store_Fake_WPDB $db, $schema = null ) use ( $ready ): Free_Library_Source_Object_Analysis_Store {
	return new Free_Library_Source_Object_Analysis_Store( $db, 'wp_', $schema ?? $ready, static function (): string { return '2026-01-02 03:04:05'; } );
};
$sample = str_repeat( 'a', 32 );
$full   = str_repeat( 'b', 32 );
$start  = static function ( Free_Library_Source_Object_Analysis_Store $store, string $scan, int $object, int $revision = 1 ): array {
	return $store->start( array( 'schema_version' => 1, 'scan_ref' => $scan, 'object_id' => $object, 'observation_revision' => $revision ) );
};
$outcome = static function ( array $changes = array() ) use ( $sample, $full ): array {
	return array_merge( array( 'state' => 'analysed', 'reason_code' => null, 'format' => 'pdf', 'size_bytes' => 100, 'sample_fingerprint' => $sample, 'full_hash' => $full, 'metadata' => array( 'title' => 'A book', 'authors' => array( array( 'name' => 'Ann' ) ) ) ), $changes );
};
$failed_outcome = static function ( string $reason ): array {
	return array( 'state' => 'failed', 'reason_code' => $reason, 'format' => null, 'size_bytes' => null, 'sample_fingerprint' => null, 'full_hash' => null, 'metadata' => null );
};
$finish = static function ( Free_Library_Source_Object_Analysis_Store $store, string $scan, int $object, array $result, int $revision = 1 ): array {
	return $store->finish( array( 'schema_version' => 1, 'scan_ref' => $scan, 'object_id' => $object, 'observation_revision' => $revision, 'outcome' => $result ) );
};
$pending = static function ( Free_Library_Source_Object_Analysis_Store $store, string $scan, int $after = 0, int $limit = 100 ): array {
	return $store->pending( array( 'schema_version' => 1, 'scan_ref' => $scan, 'after_id' => $after, 'limit' => $limit ) );
};
$ids = static function ( array $result ): array {
	return array_column( $result['objects'] ?? array(), 'object_id' );
};

// What waits for analysis.
$db = new Analysis_Store_Fake_WPDB();
$db->add_source();
$first  = $db->add_scan( 1 );
$second = $db->add_scan( 2 );
$store  = $make( $db );
$db->add_object( 1, 'books/new.pdf' );
$db->add_object( 2, 'books/changed.pdf' );
$db->add_object( 3, 'books/old-analyser.pdf' );
$db->add_object( 4, 'books/gone.pdf', 1, 'missing' );
$db->add_object( 5, 'books/crashed-midway.pdf' );
$db->add_object( 6, 'books/unreadable.pdf' );
$db->add_object( 7, 'books/broken.pdf' );
$db->add_object( 8, 'books/given-up.pdf' );
$db->add_object( 9, 'books/done.pdf' );
$db->add_object( 10, 'books/slow.pdf' );
foreach ( array( 2, 3, 5, 6, 7, 8, 9, 10 ) as $id ) {
	analysis_store_same( 'ok', $start( $store, $first, $id )['state'], "object {$id} starts" );
}
foreach ( array( 2, 3, 9 ) as $id ) {
	$finish( $store, $first, $id, $outcome() );
}
$finish( $store, $first, 6, $failed_outcome( 'read_failed' ) );
$finish( $store, $first, 7, $failed_outcome( 'crashed' ) );
$db->add_object( 11, 'books/not-a-pdf.pdf' );
$start( $store, $first, 11 );
$finish( $store, $first, 11, $failed_outcome( 'invalid_file' ) );
$finish( $store, $first, 8, $failed_outcome( 'read_failed' ) );
$finish( $store, $first, 10, $failed_outcome( 'timed_out' ) );
$db->exec( 'UPDATE wp_free_library_source_objects SET observation_revision = 2 WHERE id = 2' );
$db->exec( 'UPDATE wp_free_library_source_object_analyses SET analyser_version = 99 WHERE source_object_id = 3' );
$db->exec( 'UPDATE wp_free_library_source_object_analyses SET attempts = 3 WHERE source_object_id = 8' );

$queries = $db->list_queries;
analysis_store_same( array( 1, 2, 3, 5 ), $ids( $pending( $store, $first ) ), 'the scan that saw a retryable failure does not try it again' );
analysis_store_same( $queries + 1, $db->list_queries, 'waiting objects are read with one query' );
analysis_store_same( array( 1, 2, 3, 5, 6, 7, 10 ), $ids( $pending( $store, $second ) ), 'a later scan retries read, time and crash failures below three attempts' );
$page = $pending( $store, $second, 2, 2 );
analysis_store_same( array( 3, 5 ), $ids( $page ), 'a page starts after the cursor' );
analysis_store_same( 5, $page['next_after_id'], 'a full page names its cursor' );
analysis_store_same( null, $pending( $store, $second, 6 )['next_after_id'], 'a short page ends the listing' );
$listed = $pending( $store, $second )['objects'];
analysis_store_same(
	array( 'object_id' => 1, 'object_uuid' => '00000000-0000-4000-8000-000000000001', 'locator_ref' => 'books/new.pdf', 'size_bytes' => 100, 'stat_fingerprint' => str_repeat( 'e', 64 ), 'observation_revision' => 1, 'previous' => null ),
	$listed[0],
	'a new object has no earlier analysis'
);
analysis_store_same(
	array( 'state' => 'analysed', 'reason_code' => null, 'attempts' => 1, 'observation_revision' => 1, 'analyser_version' => 1, 'size_bytes' => 100, 'sample_fingerprint' => $sample, 'full_hash' => $full, 'format' => 'pdf' ),
	$listed[1]['previous'],
	'a changed object carries its earlier analysis'
);

// Scans that may not be analysed.
analysis_store_same( 'not_found', $pending( $store, 'scan_v1_unknown_ref' )['reason_code'], 'an unknown scan is refused' );
analysis_store_same( 'scan_not_completed', $pending( $store, $db->add_scan( 3, 'active' ) )['reason_code'], 'an unfinished scan is refused' );
analysis_store_same( 'superseded', $pending( $store, $db->add_scan( 4, 'completed', 1, 2 ) )['reason_code'], 'a scan of another source generation is refused' );
analysis_store_same( 'superseded', $start( $store, 'scan_v1_analysis_0004', 1 )['reason_code'], 'a superseded scan cannot start work' );
analysis_store_same( 'invalid_request', $pending( $store, $first, 0, 101 )['reason_code'], 'a page above the limit is refused' );
analysis_store_same( 'invalid_request', $store->pending( array( 'schema_version' => 1, 'scan_ref' => $first ) )['reason_code'], 'a partial request is refused' );
$unready = $make( $db, static function (): array { return array( 'status' => 'not_ready' ); } );
foreach ( array( $pending( $unready, $first ), $start( $unready, $first, 1 ), $unready->counts( array( 'schema_version' => 1, 'source_uuid' => '11111111-1111-4111-8111-111111111111' ) ) ) as $refusal ) {
	analysis_store_same( 'not_ready', $refusal['reason_code'], 'an unverified schema is refused' );
}

// Counts.
analysis_store_same(
	array( 'waiting' => 4, 'analysed' => 1, 'unsupported' => 0, 'failed' => 5 ),
	$store->counts( array( 'schema_version' => 1, 'source_uuid' => '11111111-1111-4111-8111-111111111111' ) )['counts'],
	'counts group available objects by the analysis of their current revision'
);
$start( $store, $second, 1 );
$finish( $store, $second, 1, array_merge( $failed_outcome( 'unsupported_format' ), array( 'state' => 'unsupported' ) ) );
analysis_store_same(
	array( 'waiting' => 3, 'analysed' => 1, 'unsupported' => 1, 'failed' => 5 ),
	$store->counts( array( 'schema_version' => 1, 'source_uuid' => '11111111-1111-4111-8111-111111111111' ) )['counts'],
	'an unsupported file is counted apart'
);
analysis_store_same( 'not_found', $store->counts( array( 'schema_version' => 1, 'source_uuid' => '22222222-2222-4222-8222-222222222222' ) )['reason_code'], 'an unknown source has no counts' );

// Start: attempts, folders and revision guards.
$db = new Analysis_Store_Fake_WPDB();
$db->add_source();
$db->add_source( 2, '22222222-2222-4222-8222-222222222222' );
$scan  = $db->add_scan( 1 );
$store = $make( $db );
$db->add_object( 1, 'shelf/sub/book.pdf' );
$db->add_object( 2, 'loose.pdf' );
$db->add_object( 3, 'other.pdf', 1, 'available', 2 );
$db->add_object( 4, 'gone.pdf', 1, 'missing' );
$started = $start( $store, $scan, 1 );
analysis_store_same( array( 'ok', 'started', 1, true ), array( $started['state'], $started['analysis']['state'], $started['analysis']['attempts'], $started['analysis']['needs_grouping'] ), 'the first start records one attempt' );
analysis_store_same( hash( 'sha256', 'shelf/sub' ), $started['analysis']['folder_fingerprint'], 'a nested file records its folder' );
analysis_store_same( hash( 'sha256', '' ), $start( $store, $scan, 2 )['analysis']['folder_fingerprint'], 'a file under the root records the empty folder' );
analysis_store_same( 2, $start( $store, $scan, 1 )['analysis']['attempts'], 'a second start of the same revision counts another attempt' );
analysis_store_same( 'observation_conflict', $start( $store, $scan, 1, 2 )['reason_code'], 'a stale revision cannot start' );
analysis_store_same( 'source_mismatch', $start( $store, $scan, 3 )['reason_code'], 'another source\'s object cannot start' );
analysis_store_same( 'object_unavailable', $start( $store, $scan, 4 )['reason_code'], 'a missing object cannot start' );
analysis_store_same( 'object_not_found', $start( $store, $scan, 9 )['reason_code'], 'an unknown object cannot start' );
$db->exec( 'UPDATE wp_free_library_source_objects SET observation_revision = 2 WHERE id = 1' );
analysis_store_same( 1, $start( $store, $scan, 1, 2 )['analysis']['attempts'], 'a new revision starts counting again' );

// Finish: from started only, with the current revision, and what it writes.
analysis_store_same( 'source_mismatch', $finish( $store, $scan, 3, $outcome() )['reason_code'], 'another source cannot finish' );
analysis_store_same( 'observation_conflict', $finish( $store, $scan, 1, $outcome(), 1 )['reason_code'], 'a stale revision cannot finish' );
$db->exec( 'UPDATE wp_free_library_source_object_analyses SET needs_grouping = 0 WHERE source_object_id = 1' );
$done = $finish( $store, $scan, 1, $outcome(), 2 );
analysis_store_same( array( 'ok', 'analysed', true ), array( $done['state'], $done['analysis']['state'], $done['analysis']['needs_grouping'] ), 'a finished analysis needs grouping' );
analysis_store_same( $sample, $db->object_sample( 1 ), 'the object carries the sample fingerprint' );
$stored = $db->analysis( 1 );
analysis_store_same( '{"authors":[{"name":"Ann"}],"title":"A book"}', $stored['metadata'], 'metadata is stored as canonical JSON' );
analysis_store_same( hash( 'sha256', $stored['metadata'] ), $stored['metadata_fingerprint'], 'metadata has its fingerprint' );
analysis_store_same( 'state_conflict', $finish( $store, $scan, 1, $outcome(), 2 )['reason_code'], 'only a started row can finish' );
analysis_store_same( 'object_not_found', $finish( $store, $scan, 9, $outcome() )['reason_code'], 'an unknown object cannot finish' );
$db->add_object( 5, 'never-started.pdf' );
analysis_store_same( 'state_conflict', $finish( $store, $scan, 5, $outcome() )['reason_code'], 'an object never started cannot finish' );

// A touched file keeps its metadata and grouping; the scan cleared the sample.
$db->exec( 'UPDATE wp_free_library_source_object_analyses SET needs_grouping = 0 WHERE source_object_id = 1' );
$db->exec( 'UPDATE wp_free_library_source_objects SET observation_revision = 3, sample_fingerprint = NULL WHERE id = 1' );
$start( $store, $scan, 1, 3 );
analysis_store_same( 'state_conflict', $finish( $store, $scan, 1, $outcome( array( 'metadata' => 'keep', 'full_hash' => str_repeat( 'c', 32 ) ) ), 3 )['reason_code'], 'changed bytes cannot keep metadata' );
analysis_store_same( 'started', $db->analysis( 1 )['state'], 'a refused finish writes nothing' );
$kept = $finish( $store, $scan, 1, $outcome( array( 'metadata' => 'keep' ) ), 3 );
analysis_store_same( array( 'ok', 3, false ), array( $kept['state'], $kept['analysis']['observation_revision'], $kept['analysis']['needs_grouping'] ), 'a touch moves only the revision' );
analysis_store_same( $stored['metadata'], $db->analysis( 1 )['metadata'], 'a touch keeps the metadata' );
analysis_store_same( $sample, $db->object_sample( 1 ), 'a touch writes the sample back' );

// The same sample written again changes no row, which is still a success.
$db->exec( 'UPDATE wp_free_library_source_objects SET observation_revision = 4 WHERE id = 1' );
$start( $store, $scan, 1, 4 );
analysis_store_same( 'ok', $finish( $store, $scan, 1, $outcome(), 4 )['state'], 'an unchanged sample fingerprint is accepted' );

// Another analyser version leaves nothing to keep.
$db->exec( 'UPDATE wp_free_library_source_object_analyses SET analyser_version = 99 WHERE source_object_id = 1' );
$start( $store, $scan, 1, 4 );
analysis_store_same( array( null, null, 1 ), array( $db->analysis( 1 )['metadata'], $db->analysis( 1 )['full_hash'], $db->analysis( 1 )['attempts'] ), 'another version discards earlier results' );
analysis_store_same( 'state_conflict', $finish( $store, $scan, 1, $outcome( array( 'metadata' => 'keep' ) ), 4 )['reason_code'], 'another version cannot be kept' );

// A row started for earlier bytes, or by another version, cannot finish.
$db->add_object( 6, 'moved-on.pdf' );
$start( $store, $scan, 6 );
$db->exec( 'UPDATE wp_free_library_source_objects SET observation_revision = 2 WHERE id = 6' );
analysis_store_same( 'state_conflict', $finish( $store, $scan, 6, $outcome(), 2 )['reason_code'], 'a row started for an earlier revision cannot finish' );
$start( $store, $scan, 6, 2 );
$db->exec( 'UPDATE wp_free_library_source_object_analyses SET analyser_version = 99 WHERE source_object_id = 6' );
analysis_store_same( 'state_conflict', $finish( $store, $scan, 6, $outcome(), 2 )['reason_code'], 'a row started by another version cannot finish' );

// Refused outcomes.
$writes = $db->write_count;
analysis_store_same( 'metadata_too_large', $finish( $store, $scan, 1, $outcome( array( 'metadata' => array( 'description' => str_repeat( 'x', 65536 ) ) ) ), 4 )['reason_code'], 'metadata above 64 KiB is refused' );
foreach ( array(
	'retry reason on an analysed file' => $outcome( array( 'reason_code' => 'read_failed' ) ),
	'an analysed file that is broken'  => $outcome( array( 'reason_code' => 'invalid_file' ) ),
	'metadata on a failure'            => array_merge( $failed_outcome( 'read_failed' ), array( 'metadata' => array() ) ),
	'analysed without a sample'        => $outcome( array( 'sample_fingerprint' => null ) ),
	'a keyed digest'                   => $outcome( array( 'full_hash' => str_repeat( 'a', 64 ) ) ),
	'an unknown state'                 => $outcome( array( 'state' => 'started' ) ),
) as $label => $invalid ) {
	analysis_store_same( 'invalid_request', $finish( $store, $scan, 1, $invalid, 4 )['reason_code'], "{$label} is refused" );
}
analysis_store_same( $writes, $db->write_count, 'refused outcomes write nothing' );
$failed = $finish( $store, $scan, 1, $failed_outcome( 'crashed' ), 4 );
analysis_store_same( array( 'ok', 'failed', 'crashed', null ), array( $failed['state'], $failed['analysis']['state'], $failed['analysis']['reason_code'], $failed['analysis']['sample_fingerprint'] ), 'a failure records its reason only' );
$db->add_object( 7, 'locked.pdf' );
$start( $store, $scan, 7 );
$locked = $finish( $store, $scan, 7, $outcome( array( 'state' => 'failed', 'reason_code' => 'encrypted', 'metadata' => null ) ) );
analysis_store_same( array( 'encrypted', 'pdf', $sample ), array( $locked['analysis']['reason_code'], $locked['analysis']['format'], $db->object_sample( 7 ) ), 'a file that was read but not parsed keeps its format and sample' );

// Transaction outcomes.
$db = new Analysis_Store_Fake_WPDB();
$db->add_source();
$scan  = $db->add_scan( 1 );
$store = $make( $db );
$db->add_object( 1, 'book.pdf' );
$db->fail_write = 'INSERT INTO';
analysis_store_same( 'transient_failure', $start( $store, $scan, 1 )['reason_code'], 'a failed insert is reported' );
analysis_store_same( null, $db->analysis( 1 ), 'a failed insert leaves no row' );
$start( $store, $scan, 1 );
$db->fail_write = 'UPDATE wp_free_library_source_objects';
analysis_store_same( 'transient_failure', $finish( $store, $scan, 1, $outcome() )['reason_code'], 'a failed sample write is reported' );
analysis_store_same( 'started', $db->analysis( 1 )['state'], 'the analysis and the sample are written together or not at all' );
$db->fail_commit = true;
analysis_store_same( 'transient_failure', $finish( $store, $scan, 1, $outcome() )['reason_code'], 'a failed commit is not reported as success' );
analysis_store_same( array( 'started', null, false ), array( $db->analysis( 1 )['state'], $db->object_sample( 1 ), $db->in_transaction ), 'a failed commit is rolled back' );
$db->fail_commit   = true;
$db->fail_rollback = true;
analysis_store_same( 'rollback_unconfirmed', $finish( $store, $scan, 1, $outcome() )['reason_code'], 'an unconfirmed rollback is reported as such' );
analysis_store_same( 'rollback_unconfirmed', $start( $store, $scan, 1 )['reason_code'], 'the instance then refuses further writes' );

fwrite( STDOUT, "Source object analysis store contract tests passed.\n" );

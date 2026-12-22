<?php
/**
 * Contract coverage for the source proposal store.
 *
 * The database double runs the store's prepared statements against an
 * in-memory SQLite database, and the works saved are those the grouper makes of
 * what the store loads.

 * @package FreeLibrary
 */

define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );
define( 'ARRAY_A', 'ARRAY_A' );

require_once __DIR__ . '/../free-library/includes/core/class-free-library-source-proposal-store.php';
require_once __DIR__ . '/../free-library/includes/core/class-free-library-source-work-grouper.php';
require_once __DIR__ . '/fixtures/source-store-fake-wpdb.php';

/**
 * Fail unless the condition holds.
 *
 * @param mixed  $condition Condition.
 * @param string $message What was checked.
 */
function proposal_store_assert( $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

/**
 * Fail unless two values are the same.
 *
 * @param mixed  $expected Expected.
 * @param mixed  $actual Actual.
 * @param string $message What was checked.
 */
function proposal_store_same( $expected, $actual, string $message ): void {
	proposal_store_assert( $expected === $actual, $message . ' (expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ')' );
}

/**
 * The uuid the double gives an object.
 *
 * @param int $id Object id.
 */
function proposal_store_uuid( int $id ): string {
	return sprintf( '00000000-0000-4000-8000-%012d', $id );
}

/** One source with a completed scan, and the helpers that fill its folders. */
final class Proposal_Store_World {
	/**
	 * Database double.
	 *
	 * @var Source_Store_Fake_WPDB
	 */
	public Source_Store_Fake_WPDB $db;
	/**
	 * Store under test.
	 *
	 * @var Free_Library_Source_Proposal_Store
	 */
	public Free_Library_Source_Proposal_Store $store;
	/**
	 * Completed scan in use.
	 *
	 * @var string
	 */
	public string $scan;

	/**
	 * Seed two sources and a scan.
	 *
	 * @param mixed $schema Schema verifier override.
	 */
	public function __construct( $schema = null ) {
		$report      = array(
			'verified'              => true,
			'phase'                 => 'verify',
			'schema_version'        => 13,
			'target_schema_version' => 13,
			'status'                => 'verified',
			'phase_state'           => 'verified',
			'schema_state'          => 'ready',
			'marker_state'          => 'valid',
			'marker_status'         => 'ready',
			'marker_schema_version' => 13,
			'writes'                => array(
				'tables'  => array(),
				'options' => array(),
			),
			'errors'                => array(),
		);
		$this->db    = new Source_Store_Fake_WPDB();
		$this->store = new Free_Library_Source_Proposal_Store(
			$this->db,
			'wp_',
			$schema ?? static function () use ( $report ): array {
				return $report;
			},
			static function (): string {
				return '2026-01-02 03:04:05';
			}
		);
		$this->db->add_source();
		$this->db->add_source( 2, '22222222-2222-4222-8222-222222222222' );
		$this->scan = $this->db->add_scan( 1 );
	}

	/**
	 * Add an available object with its finished analysis.
	 *
	 * @param int                 $id Object id.
	 * @param string              $locator Path in the source.
	 * @param array<string,mixed> $with Columns that differ from the defaults.
	 */
	public function file( int $id, string $locator, array $with = array() ): void {
		$with += array(
			'source'   => 1,
			'format'   => pathinfo( $locator, PATHINFO_EXTENSION ),
			'size'     => 100,
			'hash'     => md5( "file {$id}" ),
			'metadata' => null,
			'state'    => 'analysed',
			'reason'   => null,
			'flag'     => 1,
			'observed' => 'available',
		);
		$this->db->add_object( $id, $locator, 1, $with['observed'], $with['source'] );
		$slash    = strrpos( $locator, '/' );
		$folder   = hash( 'sha256', false === $slash ? '' : substr( $locator, 0, $slash ) );
		$metadata = null === $with['metadata'] ? 'NULL' : "'" . SQLite3::escapeString( json_encode( $with['metadata'] ) ) . "'";
		$reason   = null === $with['reason'] ? 'NULL' : "'{$with['reason']}'";
		$this->db->exec( "INSERT INTO wp_free_library_source_object_analyses (source_object_id, source_id, observation_revision, analyser_version, state, reason_code, attempts, scan_id, format, size_bytes, full_hash, metadata, folder_fingerprint, needs_grouping) VALUES ({$id}, {$with['source']}, 1, 1, '{$with['state']}', {$reason}, 1, 1, '{$with['format']}', {$with['size']}, '{$with['hash']}', {$metadata}, '{$folder}', {$with['flag']})" );
	}

	/**
	 * Link an object to an item through a version.
	 *
	 * @param int    $object_id Object id.
	 * @param int    $item_id Item id.
	 * @param string $state Link state.
	 */
	public function link( int $object_id, int $item_id, string $state = 'current' ): void {
		$version = 1000 + $object_id;
		$this->db->exec( "INSERT INTO wp_free_library_item_versions VALUES ({$version}, {$item_id})" );
		$this->db->exec( "INSERT INTO wp_free_library_source_links (item_version_id, source_object_id, link_state) VALUES ({$version}, {$object_id}, '{$state}')" );
	}

	/**
	 * Ignore a path of the first source.
	 *
	 * @param string $locator Path.
	 */
	public function ignore( string $locator ): void {
		$this->db->exec( "INSERT INTO wp_free_library_source_ignores (source_id, locator_fingerprint, actor_id) VALUES (1, '" . hash( 'sha256', $locator ) . "', 1)" );
	}

	/**
	 * Load one folder.
	 *
	 * @param string $folder Folder path.
	 */
	public function load( string $folder = 'books' ): array {
		return $this->store->load_folder(
			array(
				'schema_version'     => 1,
				'scan_ref'           => $this->scan,
				'folder_fingerprint' => hash( 'sha256', $folder ),
			)
		);
	}

	/**
	 * Group what was loaded the way the matching job does, without catalogue matches.
	 *
	 * @param array<string,mixed> $loaded Loaded folder.
	 */
	public static function works( array $loaded ): array {
		$by_uuid = array_column( $loaded['files'], null, 'object_uuid' );
		$works   = array();
		foreach ( Free_Library_Source_Work_Grouper::group( $loaded['files'], $loaded['fixed_groups'], $loaded['linked_items'] ) as $work ) {
			$duplicates = array();
			foreach ( $work['files'] as $index => $file ) {
				$work['files'][ $index ]['name'] = $by_uuid[ $file['object_uuid'] ]['name'];
				$duplicates[]                    = $by_uuid[ $file['object_uuid'] ]['duplicate_of'];
			}
			$duplicate = in_array( null, $duplicates, true ) ? null : $duplicates[0];
			$works[]   = array_merge(
				$work,
				array(
					'schema'       => 1,
					'folder'       => $loaded['folder'],
					'matches'      => array(),
					'duplicate_of' => $duplicate,
					'needs_check'  => false,
					'kind'         => null === $duplicate ? $work['kind'] : 'duplicate_file',
				)
			);
		}
		return $works;
	}

	/**
	 * Save the given works.
	 *
	 * @param array<string,mixed> $loaded Loaded folder.
	 * @param array<int,mixed>    $works Works.
	 * @param string              $folder Folder path.
	 */
	public function save_works( array $loaded, array $works, string $folder = 'books' ): array {
		return $this->store->save_folder(
			array(
				'schema_version'     => 1,
				'scan_ref'           => $this->scan,
				'folder_fingerprint' => hash( 'sha256', $folder ),
				'token'              => $loaded['token'],
				'works'              => $works,
			)
		);
	}

	/**
	 * Load, group and save one folder.
	 *
	 * @param string $folder Folder path.
	 */
	public function save( string $folder = 'books' ): array {
		$loaded = $this->load( $folder );
		proposal_store_same( 'ok', $loaded['state'], "folder {$folder} loads" );
		return $this->save_works( $loaded, self::works( $loaded ), $folder );
	}

	/**
	 * Save one folder and return what was counted.
	 *
	 * @param string $folder Folder path.
	 */
	public function counted( string $folder = 'books' ): array {
		$saved = $this->save( $folder );
		proposal_store_same( 'ok', $saved['state'], 'the folder is saved: ' . $saved['reason_code'] );
		return array_values( $saved['counts'] );
	}

	/**
	 * A proposal row with its payload decoded.
	 *
	 * @param int $id Proposal id.
	 */
	public function proposal( int $id ): array {
		$row            = $this->db->db->querySingle( "SELECT * FROM wp_free_library_source_proposals WHERE id = {$id}", true );
		$row['payload'] = json_decode( $row['payload'] ?? 'null', true );
		return $row;
	}

	/**
	 * Role by object id of one proposal.
	 *
	 * @param int $proposal Proposal id.
	 */
	public function objects( int $proposal ): array {
		$result  = $this->db->db->query( "SELECT source_object_id, object_role FROM wp_free_library_source_proposal_objects WHERE proposal_id = {$proposal} ORDER BY source_object_id" );
		$objects = array();
		for ( $row = $result->fetchArray( SQLITE3_NUM ); $row; $row = $result->fetchArray( SQLITE3_NUM ) ) {
			$objects[ $row[0] ] = $row[1];
		}
		return $objects;
	}

	/**
	 * The first column of a query.
	 *
	 * @param string $sql Query.
	 */
	public function column( string $sql ): array {
		$result = $this->db->db->query( $sql );
		$values = array();
		for ( $row = $result->fetchArray( SQLITE3_NUM ); $row; $row = $result->fetchArray( SQLITE3_NUM ) ) {
			$values[] = $row[0];
		}
		return $values;
	}

	/**
	 * Proposal states in id order.
	 */
	public function states(): array {
		return $this->column( 'SELECT proposal_state FROM wp_free_library_source_proposals ORDER BY id' );
	}

	/**
	 * Rows changed since the database was opened.
	 */
	public function changes(): int {
		return (int) $this->db->db->querySingle( 'SELECT total_changes()' );
	}
}

$title = static function ( string $value ): array {
	return array(
		'title'   => $value,
		'origins' => array( 'title' => 'epub' ),
	);
};

// Folders that wait, in the order their files were discovered.
$world = new Proposal_Store_World();
$world->file( 1, 'zeta/a.pdf' );
$world->file( 2, 'alpha/b.pdf' );
$world->file( 3, 'zeta/c.pdf' );
$world->file( 4, 'mid/d.pdf', array( 'flag' => 0 ) );
$world->file( 5, 'mid/e.pdf' );
$world->file( 6, 'quiet/f.pdf', array( 'flag' => 0 ) );
$world->file( 7, 'elsewhere/g.pdf', array( 'source' => 2 ) );
$folders = static function ( int $after = 0, int $limit = 20 ) use ( $world ): array {
	return $world->store->folders_to_group(
		array(
			'schema_version' => 1,
			'scan_ref'       => $world->scan,
			'after_id'       => $after,
			'limit'          => $limit,
		)
	);
};
$queries = $world->db->list_queries;
$listed  = $folders();
proposal_store_same( $queries + 1, $world->db->list_queries, 'folders are read with one query' );
proposal_store_same(
	array(
		array(
			'folder_fingerprint' => hash( 'sha256', 'zeta' ),
			'first_object_id'    => 1,
		),
		array(
			'folder_fingerprint' => hash( 'sha256', 'alpha' ),
			'first_object_id'    => 2,
		),
		array(
			'folder_fingerprint' => hash( 'sha256', 'mid' ),
			'first_object_id'    => 5,
		),
	),
	$listed['folders'],
	'flagged folders of the source come by their first flagged object'
);
proposal_store_same( array( 2 ), array_column( $folders( 1, 1 )['folders'], 'first_object_id' ), 'a page starts after the cursor and keeps its limit' );
proposal_store_same( 'invalid_request', $folders( 0, 101 )['reason_code'], 'a page above the limit is refused' );

// Loading a folder.
$world = new Proposal_Store_World();
$world->file( 1, 'books/a.epub', array( 'metadata' => $title( 'Alpha' ) ) );
$world->file( 2, 'books/gone.pdf', array( 'observed' => 'missing' ) );
$world->file( 3, 'books/stale.pdf' );
$world->db->exec( 'UPDATE wp_free_library_source_objects SET observation_revision = 2 WHERE id = 3' );
$world->file( 4, 'books/old.pdf' );
$world->db->exec( 'UPDATE wp_free_library_source_object_analyses SET analyser_version = 9 WHERE source_object_id = 4' );
$world->file( 5, 'books/reading.pdf', array( 'state' => 'started' ) );
$world->file( 6, 'books/never.pdf' );
$world->ignore( 'books/never.pdf' );
$world->file(
	7,
	'books/locked.pdf',
	array(
		'state'  => 'failed',
		'reason' => 'encrypted',
	)
);
$world->file( 8, 'other/h.pdf' );
$loaded = $world->load();
proposal_store_same( array( 1, 7 ), array_column( $loaded['files'], 'object_id' ), 'only current, finished, available and not ignored files are loaded' );
proposal_store_same(
	array(
		'object_id'    => 1,
		'object_uuid'  => proposal_store_uuid( 1 ),
		'name'         => 'a.epub',
		'state'        => 'analysed',
		'reason_code'  => null,
		'format'       => 'epub',
		'size_bytes'   => 100,
		'metadata'     => $title( 'Alpha' ),
		'duplicate_of' => null,
	),
	$loaded['files'][0],
	'a loaded file'
);
proposal_store_same( array( 'books', array(), array() ), array( $loaded['folder'], $loaded['fixed_groups'], $loaded['linked_items'] ), 'the folder with nothing arranged or linked' );
$world->file( 9, 'root.pdf' );
proposal_store_same( '', $world->load( '' )['folder'], 'the root folder is the empty string' );
proposal_store_same( 'not_found', $world->load( 'nowhere' )['reason_code'], 'an unknown folder is refused' );
$world->db->exec( "UPDATE wp_free_library_source_scan_sessions SET lifecycle_state = 'active'" );
proposal_store_same( 'scan_not_completed', $world->load()['reason_code'], 'an unfinished scan is refused' );

// A first save, then the same works again.
$world = new Proposal_Store_World();
$world->file( 1, 'books/b.epub', array( 'metadata' => $title( 'Beta' ) ) );
$world->file( 2, 'books/a.pdf' );
$world->file( 3, 'books/b.opf', array( 'metadata' => $title( 'Beta' ) ) );
$world->file( 4, 'books/b.jpg', array( 'format' => 'image' ) );
proposal_store_same( array( 2, 0, 0, 0 ), $world->counted(), 'two works are created' );
$beta = $world->proposal( 2 );
proposal_store_same( array( 'new_work', 'open', 1, 1, 1, 1 ), array( $beta['proposal_kind'], $beta['proposal_state'], $beta['revision'], $beta['source_id'], $beta['first_scan_id'], $beta['last_scan_id'] ), 'a new proposal' );
proposal_store_same( array( 'Beta', 'books', array() ), array( $beta['payload']['fields']['title'], $beta['payload']['folder'], $beta['payload']['edits'] ), 'the payload carries title, folder and empty edits' );
proposal_store_assert( ! isset( $beta['payload']['kind'] ), 'the kind is not part of the payload' );
proposal_store_same( array( 2 => 'file' ), $world->objects( 1 ), 'works are inserted in the order given' );
proposal_store_same(
	array(
		1 => 'file',
		3 => 'metadata',
		4 => 'cover',
	),
	$world->objects( 2 ),
	'each object has its role'
);
proposal_store_same( array( 0, 0, 0, 0 ), $world->column( 'SELECT needs_grouping FROM wp_free_library_source_object_analyses' ), 'the folder no longer waits' );
$changes = $world->changes();
proposal_store_same( array( 0, 0, 2, 0 ), $world->counted(), 'the same works are unchanged' );
proposal_store_same( $changes, $world->changes(), 'saving the same works writes nothing' );

// A changed work keeps its id, edits and history.
$world->db->exec( "UPDATE wp_free_library_source_proposals SET payload = json_set(payload, '$.edits', json('{\"title\":\"Mine\"}')), decided_by = 7, created_at = 'then' WHERE id = 2" );
// What a decision would store: the payload with its edits and matching fingerprint.
$payload   = $world->proposal( 2 )['payload'];
$canonical = Free_Library_Source_Canonical_JSON::encode( $payload );
$world->db->exec( "UPDATE wp_free_library_source_proposals SET payload = '" . SQLite3::escapeString( $canonical['payload'] ) . "', payload_fingerprint = '{$canonical['fingerprint']}' WHERE id = 2" );
proposal_store_same( array( 0, 0, 2, 0 ), $world->counted(), 'edits alone are no change' );
$world->db->exec( "UPDATE wp_free_library_source_object_analyses SET metadata = '" . json_encode( $title( 'Beta, revised' ) ) . "' WHERE source_object_id IN (1, 3)" );
$later       = $world->db->add_scan( 2 );
$world->scan = $later;
proposal_store_same( array( 0, 1, 1, 0 ), $world->counted(), 'changed metadata updates one proposal' );
$beta = $world->proposal( 2 );
proposal_store_same( array( 2, 1, 2, 7, 'then', 'open' ), array( $beta['revision'], $beta['first_scan_id'], $beta['last_scan_id'], $beta['decided_by'], $beta['created_at'], $beta['proposal_state'] ), 'the proposal keeps its id and history' );
proposal_store_same( array( array( 'title' => 'Mine' ), 'Beta, revised' ), array( $beta['payload']['edits'], $beta['payload']['fields']['title'] ), 'edits survive a later scan' );
proposal_store_same( 1, $world->proposal( 1 )['revision'], 'the untouched proposal keeps its revision' );

// A deferred proposal reopens only when its files changed.
$world->db->exec( "UPDATE wp_free_library_source_proposals SET proposal_state = 'deferred' WHERE id = 2" );
$world->db->exec( "UPDATE wp_free_library_source_object_analyses SET metadata = '" . json_encode( $title( 'Beta again' ) ) . "' WHERE source_object_id IN (1, 3)" );
proposal_store_same( array( 0, 1, 1, 0 ), $world->counted(), 'a deferred proposal is updated' );
proposal_store_same( 'deferred', $world->proposal( 2 )['proposal_state'], 'changed metadata leaves it deferred' );
$world->file( 5, 'books/b.mobi' );
proposal_store_same( array( 0, 1, 1, 0 ), $world->counted(), 'a new format joins the work' );
proposal_store_same(
	array(
		'open',
		array(
			1 => 'file',
			3 => 'metadata',
			4 => 'cover',
			5 => 'file',
		),
	),
	array( $world->proposal( 2 )['proposal_state'], $world->objects( 2 ) ),
	'changed files reopen it'
);

// A work that is gone is superseded, and a superseded proposal is not matched again.
$world->db->exec( "UPDATE wp_free_library_source_objects SET observation_state = 'missing' WHERE id = 2" );
proposal_store_same( array( 0, 0, 1, 1 ), $world->counted(), 'the proposal of a vanished file is superseded' );
proposal_store_same( array( 'superseded', 2 ), array( $world->proposal( 1 )['proposal_state'], $world->proposal( 1 )['revision'] ), 'superseding raises the revision' );
$world->db->exec( "UPDATE wp_free_library_source_objects SET observation_state = 'available' WHERE id = 2" );
proposal_store_same( array( 1, 0, 1, 0 ), $world->counted(), 'a returning file gets a new proposal' );

// Only a file ties a proposal to a folder: a cover or metadata file moved here does not.
$world = new Proposal_Store_World();
$world->file( 1, 'far/x.epub' );
$world->file( 2, 'books/x.jpg', array( 'format' => 'image' ) );
$world->counted( 'far' );
$world->db->exec( "INSERT INTO wp_free_library_source_proposal_objects (proposal_id, source_object_id, object_role) VALUES (1, 2, 'cover')" );
proposal_store_same( array( 0, 0, 0, 0 ), $world->counted(), 'a proposal of another folder is not superseded' );

// Matching: the proposal with most shared files, then the oldest, each once.
$world = new Proposal_Store_World();
$world->file( 1, 'books/x.epub' );
$world->file( 2, 'books/y.pdf' );
$world->file( 3, 'books/z.mobi' );
proposal_store_same( array( 3, 0, 0, 0 ), $world->counted(), 'three separate works' );
$arrange = static function ( array $groups ) use ( $world ): array {
	$loaded                 = $world->load();
	$loaded['fixed_groups'] = $groups;
	$works                  = Proposal_Store_World::works( $loaded );
	return array_values( $world->save_works( $loaded, $works )['counts'] );
};
proposal_store_same( array( 0, 1, 1, 1 ), $arrange( array( array( proposal_store_uuid( 2 ), proposal_store_uuid( 3 ) ) ) ), 'two works merge into one' );
proposal_store_same( array( 'open', 'open', 'superseded' ), $world->states(), 'a tie goes to the oldest proposal' );
proposal_store_same( array( 1, 1, 1, 0 ), $arrange( array() ), 'splitting keeps one and creates one' );
proposal_store_same( array( 2 => 'file' ), $world->objects( 2 ), 'the split proposal keeps its first work' );
proposal_store_same( array( 3 => 'file' ), $world->objects( 4 ), 'the other work is new' );
$arrange( array( array( proposal_store_uuid( 1 ), proposal_store_uuid( 2 ), proposal_store_uuid( 3 ) ) ) );
$world->db->exec( "UPDATE wp_free_library_source_proposals SET proposal_state = 'superseded'" );
$world->db->exec( "DELETE FROM wp_free_library_source_proposals; DELETE FROM wp_free_library_source_proposal_objects; DELETE FROM sqlite_sequence WHERE name = 'wp_free_library_source_proposals'" );
$arrange( array( array( proposal_store_uuid( 2 ), proposal_store_uuid( 3 ) ) ) );
$before = $world->column( 'SELECT proposal_id FROM wp_free_library_source_proposal_objects WHERE source_object_id = 2' )[0];
$arrange( array( array( proposal_store_uuid( 1 ), proposal_store_uuid( 2 ), proposal_store_uuid( 3 ) ) ) );
proposal_store_same( 3, count( $world->objects( $before ) ), 'the proposal sharing most files continues, though it is younger' );

// Manual arrangements stay together, while open or deferred.
$world = new Proposal_Store_World();
$world->file( 1, 'books/x.epub' );
$world->file( 2, 'books/y.pdf' );
$arranged                 = $world->load();
$arranged['fixed_groups'] = array( array( proposal_store_uuid( 1 ), proposal_store_uuid( 2 ) ) );
$world->save_works( $arranged, Proposal_Store_World::works( $arranged ) );
foreach ( array( 'open', 'deferred' ) as $state ) {
	$world->db->exec( "UPDATE wp_free_library_source_proposals SET proposal_state = '{$state}'" );
	proposal_store_same( array( array( proposal_store_uuid( 1 ), proposal_store_uuid( 2 ) ) ), $world->load()['fixed_groups'], "a manual {$state} proposal is a fixed group" );
}
proposal_store_same( array( 0, 0, 1, 0 ), $world->counted(), 'and grouping it again changes nothing' );

// Accepted and applied proposals and their files are left alone.
foreach ( array( 'accepted', 'applied' ) as $state ) {
	$world = new Proposal_Store_World();
	$world->file( 1, 'books/x.epub' );
	$world->file( 2, 'books/y.pdf' );
	$world->counted();
	$world->db->exec( "UPDATE wp_free_library_source_proposals SET proposal_state = '{$state}' WHERE id = 1" );
	$kept = $world->proposal( 1 );
	proposal_store_same( array( 2 ), array_column( $world->load()['files'], 'object_id' ), "files of an {$state} proposal are not loaded" );
	$world->db->exec( "UPDATE wp_free_library_source_objects SET observation_state = 'missing' WHERE id = 1" );
	proposal_store_same( array( 0, 0, 1, 0 ), $world->counted(), "an {$state} proposal is neither matched nor superseded" );
	proposal_store_same( $kept, $world->proposal( 1 ), "an {$state} proposal is not written" );
}

// Links tie a file to its item in every state, unless the version is gone.
$world = new Proposal_Store_World();
foreach ( array(
	1 => 'current',
	2 => 'held',
	3 => 'missing',
) as $id => $state ) {
	$world->file( $id, "books/{$state}.epub" );
	$world->link( $id, 40 + $id, $state );
}
$world->file( 4, 'books/dangling.epub' );
$world->link( 4, 50 );
$world->db->exec( 'DELETE FROM wp_free_library_item_versions WHERE id = 1004' );
$world->file( 5, 'books/current.pdf' );
$loaded = $world->load();
proposal_store_same(
	array(
		proposal_store_uuid( 1 ) => 41,
		proposal_store_uuid( 2 ) => 42,
		proposal_store_uuid( 3 ) => 43,
	),
	$loaded['linked_items'],
	'linked files and their items'
);
$works = Proposal_Store_World::works( $loaded );
proposal_store_same( array( 'new_version', 41 ), array( $works[0]['kind'], $works[0]['item_id'] ), 'a new format of a linked book is a new version' );

// Duplicates: the linked twin, else an older one, never two of each other.
$world = new Proposal_Store_World();
$same  = md5( 'same' );
$world->file(
	1,
	'far/elsewhere.pdf',
	array(
		'source' => 2,
		'hash'   => $same,
	)
);
$world->file( 2, 'books/copy.pdf', array( 'hash' => $same ) );
$world->file( 3, 'books/copy-again.pdf', array( 'hash' => $same ) );
$twins   = static function ( string $folder = 'books' ) use ( $world ): array {
	$found = array();
	foreach ( $world->load( $folder )['files'] as $file ) {
		$found[ $file['object_id'] ] = null === $file['duplicate_of'] ? null : array( (int) substr( $file['duplicate_of']['object_uuid'], -12 ), $file['duplicate_of']['item_id'] );
	}
	return $found;
};
$queries = $world->db->list_queries;
proposal_store_same(
	array(
		2 => array( 1, null ),
		3 => array( 1, null ),
	),
	$twins(),
	'twins across sources point at the oldest'
);
proposal_store_same( $queries + 5, $world->db->list_queries, 'a folder is loaded with a fixed number of queries' );
$first_scan  = $world->scan;
$world->scan = $world->db->add_scan( 2, 'completed', 2 );
proposal_store_same( array( 1 => null ), $twins( 'far' ), 'the oldest is nobody\'s duplicate' );
$world->scan = $first_scan;
$world->db->exec( "UPDATE wp_free_library_source_objects SET observation_state = 'missing' WHERE id = 1" );
proposal_store_same(
	array(
		2 => null,
		3 => array( 2, null ),
	),
	$twins(),
	'twins within a folder, an unavailable one not counted'
);
$world->db->exec( "UPDATE wp_free_library_source_objects SET observation_state = 'available' WHERE id = 1" );
$world->db->exec( 'UPDATE wp_free_library_source_objects SET observation_revision = 2 WHERE id = 1' );
proposal_store_same(
	array(
		2 => null,
		3 => array( 2, null ),
	),
	$twins(),
	'a twin whose hash is stale is not counted'
);
$world->file(
	4,
	'far/linked.pdf',
	array(
		'source' => 2,
		'hash'   => $same,
	)
);
$world->link( 4, 77 );
proposal_store_same(
	array(
		2 => array( 4, 77 ),
		3 => array( 4, 77 ),
	),
	$twins(),
	'a linked twin comes first'
);
$world->file( 5, 'books/linked.pdf', array( 'hash' => $same ) );
$world->link( 5, 78 );
proposal_store_same( null, $twins()[5], 'a linked file is not called a duplicate' );
$world->file(
	6,
	'books/other-size.pdf',
	array(
		'hash' => $same,
		'size' => 101,
	)
);
$world->file(
	7,
	'books/empty-one.pdf',
	array(
		'hash' => md5( '' ),
		'size' => 0,
	)
);
$world->file(
	8,
	'books/empty-two.pdf',
	array(
		'hash' => md5( '' ),
		'size' => 0,
	)
);
proposal_store_same( array( null, null, null ), array( $twins()[6], $twins()[7], $twins()[8] ), 'another size or an empty file is no duplicate' );

// A save is refused when anything it was grouped from has moved.
$moves = array(
	'an analysis'      => "UPDATE wp_free_library_source_object_analyses SET metadata = '{}' WHERE source_object_id = 1",
	'a new file'       => "UPDATE wp_free_library_source_object_analyses SET folder_fingerprint = '" . hash( 'sha256', 'books' ) . "' WHERE source_object_id = 2",
	'a link'           => array( 'link' ),
	'an ignore'        => array( 'ignore' ),
	'a proposal'       => 'UPDATE wp_free_library_source_proposals SET revision = revision + 1',
	'a decision'       => "UPDATE wp_free_library_source_proposals SET proposal_state = 'accepted'",
	'a twin elsewhere' => "UPDATE wp_free_library_source_object_analyses SET full_hash = '" . md5( 'file 3' ) . "' WHERE source_object_id = 2",
);
foreach ( $moves as $label => $move ) {
	$world = new Proposal_Store_World();
	$world->file( 1, 'books/x.epub' );
	$world->file( 2, 'far/y.pdf' );
	$world->counted();
	$world->file( 3, 'books/z.pdf' );
	$loaded = $world->load();
	$works  = Proposal_Store_World::works( $loaded );
	if ( array( 'link' ) === $move ) {
		$world->link( 1, 5 );
	} elseif ( array( 'ignore' ) === $move ) {
		$world->ignore( 'books/x.epub' );
	} else {
		$world->db->exec( $move );
	}
	$changes = $world->changes();
	$refused = $world->save_works( $loaded, $works );
	proposal_store_same( array( 'conflict', 'folder_changed' ), array( $refused['state'], $refused['reason_code'] ), "{$label} moved since the folder was loaded" );
	proposal_store_same( array( $changes, false ), array( $world->changes(), $world->db->in_transaction ), "{$label}: nothing is written" );
}

// Works must be made of what was loaded.
$world = new Proposal_Store_World();
$world->file( 1, 'books/x.epub' );
$world->file( 2, 'far/y.pdf' );
$loaded                             = $world->load();
$work                               = Proposal_Store_World::works( $loaded )[0];
$foreign                            = $work;
$foreign['files'][0]['object_uuid'] = proposal_store_uuid( 2 );
foreach ( array(
	'a file of another folder' => array( $foreign ),
	'a file in two works'      => array( $work, $work ),
	'another folder'           => array( array_merge( $work, array( 'folder' => 'far' ) ) ),
	'an unknown kind'          => array( array_merge( $work, array( 'kind' => 'other' ) ) ),
	'a work with edits'        => array( $work + array( 'edits' => array() ) ),
	'a work without files'     => array( array_merge( $work, array( 'files' => array() ) ) ),
) as $label => $works ) {
	proposal_store_same( 'invalid_request', $world->save_works( $loaded, $works )['reason_code'], "{$label} is refused" );
}
proposal_store_same( array( array(), false ), array( $world->states(), $world->db->in_transaction ), 'refused works write nothing' );

// A payload over 64 KiB loses its description, then everything but title and files.
$work['fields']['description']  = str_repeat( 'x', 70000 );
$work['origins']['description'] = 'epub';
$work['fields']['publisher']    = 'House';
$work['matches']                = array(
	array(
		'item_id' => 3,
		'reason'  => 'title',
	),
);
proposal_store_same( 'ok', $world->save_works( $loaded, array( $work ) )['state'], 'a long description is left out' );
$payload = $world->proposal( 1 )['payload'];
proposal_store_same( array( false, false, 'House', 1 ), array( isset( $payload['fields']['description'] ), isset( $payload['origins']['description'] ), $payload['fields']['publisher'], count( $payload['matches'] ) ), 'only the description is dropped' );
$work['fields']['publisher'] = str_repeat( 'y', 70000 );
$loaded                      = $world->load();
proposal_store_same( 'ok', $world->save_works( $loaded, array( $work ) )['state'], 'a payload still too large is cut down' );
$payload = $world->proposal( 1 )['payload'];
proposal_store_same( array( array( 'title' => 'x' ), array(), 'books', 1 ), array( $payload['fields'], $payload['matches'], $payload['folder'], count( $payload['files'] ) ), 'title, files and folder remain' );
proposal_store_assert( array_key_exists( 'cover', $payload ) && array_key_exists( 'metadata_files', $payload ), 'the keys stay present' );
$work['files'][0]['name'] = str_repeat( 'n', 70000 );
$loaded                   = $world->load();
proposal_store_same( 'payload_too_large', $world->save_works( $loaded, array( $work ) )['reason_code'], 'files that do not fit are refused' );

// Transaction outcomes.
$world = new Proposal_Store_World();
$world->file( 1, 'books/x.epub' );
$unwritten = static function ( Proposal_Store_World $world, string $label ): void {
	proposal_store_same( array( array(), array(), array( 1 ), false ), array( $world->states(), $world->objects( 1 ), $world->column( 'SELECT needs_grouping FROM wp_free_library_source_object_analyses' ), $world->db->in_transaction ), "{$label} leaves nothing behind" );
};
foreach ( array( 'INSERT INTO wp_free_library_source_proposals ', 'INSERT INTO wp_free_library_source_proposal_objects', 'UPDATE wp_free_library_source_object_analyses' ) as $write ) {
	$world->db->fail_write = $write;
	proposal_store_same( 'transient_failure', $world->save()['reason_code'], "a failed write is reported: {$write}" );
	$unwritten( $world, $write );
}
$world->db->fail_commit = true;
proposal_store_same( 'transient_failure', $world->save()['reason_code'], 'a failed commit is not reported as success' );
$unwritten( $world, 'a failed commit' );
$world->db->fail_commit   = true;
$world->db->fail_rollback = true;
proposal_store_same( 'rollback_unconfirmed', $world->save()['reason_code'], 'an unconfirmed rollback is reported as such' );
proposal_store_same( 'rollback_unconfirmed', $world->save()['reason_code'], 'the instance then refuses further writes' );

// Counts and readiness.
$world = new Proposal_Store_World();
foreach ( range( 1, 6 ) as $id ) {
	$world->file( $id, "books/{$id}-title.pdf" );
}
$world->counted();
$world->db->exec( "UPDATE wp_free_library_source_proposals SET proposal_kind = 'known_work' WHERE id = 2" );
$world->db->exec( "UPDATE wp_free_library_source_proposals SET proposal_kind = 'new_version' WHERE id = 3" );
$world->db->exec( "UPDATE wp_free_library_source_proposals SET proposal_kind = 'duplicate_file' WHERE id = 4" );
$world->db->exec( "UPDATE wp_free_library_source_proposals SET proposal_state = 'deferred' WHERE id = 5" );
$world->db->exec( "UPDATE wp_free_library_source_proposals SET proposal_state = 'accepted' WHERE id = 6" );
$world->file( 7, 'more/a.pdf' );
$world->file( 8, 'more/b.pdf' );
$counts = static function ( string $uuid ) use ( $world ): array {
	return $world->store->counts(
		array(
			'schema_version' => 1,
			'source_uuid'    => $uuid,
		)
	);
};
proposal_store_same(
	array(
		'new_work'        => 1,
		'known_work'      => 1,
		'new_version'     => 1,
		'duplicate_file'  => 1,
		'deferred'        => 1,
		'folders_waiting' => 1,
	),
	$counts( '11111111-1111-4111-8111-111111111111' )['counts'],
	'open proposals by kind, deferred ones and waiting folders'
);
proposal_store_same( 0, array_sum( $counts( '22222222-2222-4222-8222-222222222222' )['counts'] ), 'a source without proposals counts zero' );
proposal_store_same( 'not_found', $counts( '33333333-3333-4333-8333-333333333333' )['reason_code'], 'an unknown source has no counts' );
$unready = new Proposal_Store_World(
	static function (): array {
		return array( 'status' => 'not_ready' );
	}
);
foreach ( array(
	$unready->load(),
	$unready->store->folders_to_group(
		array(
			'schema_version' => 1,
			'scan_ref'       => $unready->scan,
			'after_id'       => 0,
			'limit'          => 1,
		)
	),
	$unready->store->counts(
		array(
			'schema_version' => 1,
			'source_uuid'    => '11111111-1111-4111-8111-111111111111',
		)
	),
	$unready->save_works( array( 'token' => str_repeat( 'a', 64 ) ), array() ),
) as $refusal ) {
	proposal_store_same( 'not_ready', $refusal['reason_code'], 'an unverified schema is refused' );
}

fwrite( STDOUT, "Source proposal store contract tests passed.\n" );

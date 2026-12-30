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

$GLOBALS['proposal_store_options'] = array();
function get_option( string $name, mixed $fallback = false ): mixed {
	return array_key_exists( $name, $GLOBALS['proposal_store_options'] ) ? $GLOBALS['proposal_store_options'][ $name ] : $fallback;
}

require_once __DIR__ . '/../free-library/includes/core/class-free-library-catalogue-work-matcher.php';
require_once __DIR__ . '/../free-library/includes/core/class-free-library-source-proposal-store.php';
require_once __DIR__ . '/../free-library/includes/core/class-free-library-source-work-grouper.php';
require_once __DIR__ . '/fixtures/source-store-fake-wpdb.php';
require_once __DIR__ . '/fixtures/source-proposal-world.php';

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
proposal_store_same( array( 1, 7 ), array_column( $loaded['files'], 'object_id' ), 'only available and not ignored files are loaded' );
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

// A folder with files still to be analysed waits; a gone, ignored or decided file does not make it wait.
$unfinished = array(
	'a changed file'             => 'UPDATE wp_free_library_source_objects SET observation_revision = 2 WHERE id = 2',
	'another analyser\'s result' => 'UPDATE wp_free_library_source_object_analyses SET analyser_version = 9 WHERE source_object_id = 2',
	'a file being read'          => "UPDATE wp_free_library_source_object_analyses SET state = 'started' WHERE source_object_id = 2",
);
foreach ( $unfinished as $label => $change ) {
	$world = new Proposal_Store_World();
	$world->file( 1, 'books/x.epub' );
	$world->file( 2, 'books/y.pdf' );
	$loaded = $world->load();
	$works  = Proposal_Store_World::works( $loaded );
	$world->db->exec( $change );
	$changes = $world->changes();
	foreach ( array( $world->load(), $world->save_works( $loaded, $works ) ) as $refused ) {
		proposal_store_same( array( 'conflict', 'folder_waiting' ), array( $refused['state'], $refused['reason_code'] ), "{$label} makes the folder wait" );
	}
	proposal_store_same( $changes, $world->changes(), "{$label}: nothing is written" );
	$world->db->exec( "UPDATE wp_free_library_source_objects SET observation_state = 'missing' WHERE id = 2" );
	proposal_store_same( 'ok', $world->load()['state'], "{$label} that is gone does not hold the folder" );
	$world->db->exec( "UPDATE wp_free_library_source_objects SET observation_state = 'available' WHERE id = 2" );
	$world->ignore( 'books/y.pdf' );
	proposal_store_same( 'ok', $world->load()['state'], "{$label} that is ignored does not hold the folder" );
}
foreach ( array( 'accepted', 'applied' ) as $state ) {
	$world = new Proposal_Store_World();
	$world->file( 1, 'books/x.epub' );
	$world->counted();
	$world->db->exec( "UPDATE wp_free_library_source_proposals SET proposal_state = '{$state}'" );
	$world->db->exec( 'UPDATE wp_free_library_source_objects SET observation_revision = 2 WHERE id = 1' );
	proposal_store_same( 'ok', $world->load()['state'], "a changed file of an {$state} proposal does not hold the folder" );
}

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
$before = $twins();
$world->db->exec( 'UPDATE wp_free_library_source_object_analyses SET analyser_version = analyser_version - 1 WHERE source_object_id = 1' );
proposal_store_same( $before, $twins(), 'an original not yet read again by a new analyser still is one' );
$world->db->exec( 'UPDATE wp_free_library_source_object_analyses SET analyser_version = analyser_version + 1 WHERE source_object_id = 1' );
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

// An ignored file is nobody's original.
$world = new Proposal_Store_World();
$same  = md5( 'same' );
$world->file( 1, 'books/first.pdf', array( 'hash' => $same ) );
$world->file( 2, 'books/second.pdf', array( 'hash' => $same ) );
$world->file( 3, 'books/third.pdf', array( 'hash' => $same ) );
$world->ignore( 'books/first.pdf' );
proposal_store_same( array( null, proposal_store_uuid( 2 ) ), array_map( static fn( array $file ): ?string => $file['duplicate_of']['object_uuid'] ?? null, $world->load()['files'] ), 'the oldest file that is not ignored is the original' );
$world->link( 1, 5 );
proposal_store_same( null, $world->load()['files'][0]['duplicate_of'], 'not even when it is linked' );

// Stale folders: what makes proposals wrong without a file being analysed.
$flag    = static function ( Proposal_Store_World $world ): int {
	$result = $world->store->flag_stale_folders(
		array(
			'schema_version' => 1,
			'scan_ref'       => $world->scan,
		)
	);
	proposal_store_same( 'ok', $result['state'], 'stale folders are flagged: ' . $result['reason_code'] );
	return $result['folders'];
};
$waiting = static function ( Proposal_Store_World $world ): array {
	return $world->column( 'SELECT source_object_id FROM wp_free_library_source_object_analyses WHERE needs_grouping = 1 ORDER BY source_object_id' );
};
$seeded  = static function (): Proposal_Store_World {
	$world = new Proposal_Store_World();
	$world->file( 1, 'books/x.epub' );
	$world->file(
		2,
		'books/x.opf',
		array(
			'metadata' => array(
				'title'   => 'X',
				'origins' => array( 'title' => 'opf' ),
			),
		)
	);
	$world->file( 3, 'books/x.jpg', array( 'format' => 'image' ) );
	$world->file( 4, 'other/y.pdf' );
	$world->counted();
	$world->counted( 'other' );
	return $world;
};

// A. A member that is gone.
foreach ( array( 'open', 'deferred' ) as $state ) {
	foreach ( array(
		1 => 'books/x.epub',
		2 => 'books/x.opf',
		3 => 'books/x.jpg',
	) as $id => $path ) {
		foreach ( array( 'gone', 'ignored' ) as $how ) {
			$world = $seeded();
			$world->db->exec( "UPDATE wp_free_library_source_proposals SET proposal_state = '{$state}'" );
			proposal_store_same( 0, $flag( $world ), 'nothing is stale after a run' );
			if ( 'gone' === $how ) {
				$world->db->exec( "UPDATE wp_free_library_source_objects SET observation_state = 'missing' WHERE id = {$id}" );
			} else {
				$world->ignore( $path );
			}
			proposal_store_same( array( 1, array( 1, 2, 3 ) ), array( $flag( $world ), $waiting( $world ) ), "a member of a {$state} proposal that is {$how} flags its whole folder: {$path}" );
		}
	}
}
$changes = $world->changes();
proposal_store_same( array( 1, $changes ), array( $flag( $world ), $world->changes() ), 'a flagged folder stays flagged and is not written again' );
foreach ( array( 'accepted', 'applied', 'superseded' ) as $state ) {
	$world = $seeded();
	$world->db->exec( "UPDATE wp_free_library_source_proposals SET proposal_state = '{$state}'" );
	$world->db->exec( "UPDATE wp_free_library_source_objects SET observation_state = 'missing' WHERE id = 3" );
	// The book of a superseded proposal is stale by rule B, so only the decided states stay quiet.
	proposal_store_same( 'superseded' === $state ? 2 : 0, $flag( $world ), "a gone member of an {$state} proposal" );
}

// B. A book without a proposal.
foreach ( Free_Library_Source_Work_Grouper::BOOK_FORMATS as $format ) {
	$world = new Proposal_Store_World();
	$world->file( 1, "books/x.{$format}", array( 'flag' => 0 ) );
	proposal_store_same( array( 1, array( 1 ) ), array( $flag( $world ), $waiting( $world ) ), "a {$format} without a proposal is stale" );
}
$quiet = array(
	'an image'               => static function ( Proposal_Store_World $world ): void {
		$world->file(
			1,
			'books/x.jpg',
			array(
				'flag'   => 0,
				'format' => 'image',
			)
		);
	},
	'a missing book'         => static function ( Proposal_Store_World $world ): void {
		$world->file(
			1,
			'books/x.pdf',
			array(
				'flag'     => 0,
				'observed' => 'missing',
			)
		);
	},
	'a changed book'         => static function ( Proposal_Store_World $world ): void {
		$world->file( 1, 'books/x.pdf', array( 'flag' => 0 ) );
		$world->db->exec( 'UPDATE wp_free_library_source_objects SET observation_revision = 2' );
	},
	'another analyser'       => static function ( Proposal_Store_World $world ): void {
		$world->file( 1, 'books/x.pdf', array( 'flag' => 0 ) );
		$world->db->exec( 'UPDATE wp_free_library_source_object_analyses SET analyser_version = 9' );
	},
	'a book being read'      => static function ( Proposal_Store_World $world ): void {
		$world->file(
			1,
			'books/x.pdf',
			array(
				'flag'  => 0,
				'state' => 'started',
			)
		);
	},
	'an ignored book'        => static function ( Proposal_Store_World $world ): void {
		$world->file( 1, 'books/x.pdf', array( 'flag' => 0 ) );
		$world->ignore( 'books/x.pdf' );
	},
	'a linked book'          => static function ( Proposal_Store_World $world ): void {
		$world->file( 1, 'books/x.pdf', array( 'flag' => 0 ) );
		$world->link( 1, 5 );
	},
	'another source\'s book' => static function ( Proposal_Store_World $world ): void {
		$world->file(
			1,
			'books/x.pdf',
			array(
				'flag'   => 0,
				'source' => 2,
			)
		);
	},
);
foreach ( $quiet as $label => $make ) {
	$world = new Proposal_Store_World();
	$make( $world );
	proposal_store_same( array( 0, array() ), array( $flag( $world ), $waiting( $world ) ), "{$label} is not stale" );
}
$world = new Proposal_Store_World();
$world->file( 1, 'books/x.pdf' );
$world->link( 1, 5 );
$world->db->exec( 'DELETE FROM wp_free_library_item_versions' );
$world->db->exec( 'UPDATE wp_free_library_source_object_analyses SET needs_grouping = 0' );
proposal_store_same( 1, $flag( $world ), 'a book whose version is gone is stale' );
foreach ( array( 'open', 'deferred', 'accepted', 'applied', 'superseded' ) as $state ) {
	$world = new Proposal_Store_World();
	$world->file( 1, 'books/x.pdf' );
	$world->counted();
	$world->db->exec( "UPDATE wp_free_library_source_proposals SET proposal_state = '{$state}'" );
	proposal_store_same( 'superseded' === $state ? 1 : 0, $flag( $world ), "a book of an {$state} proposal" );
}
foreach ( array( 'is still there' => 0, 'is gone' => 1 ) as $label => $stale ) {
	$world = new Proposal_Store_World();
	$world->file( 1, 'books/x.pdf' );
	$world->counted();
	$world->db->exec( 'INSERT INTO wp_free_library_items (id) VALUES (' . ( $stale ? 951 : 95 ) . ')' );
	$world->db->exec( "UPDATE wp_free_library_source_proposals SET proposal_kind = 'known_work', payload = REPLACE( payload, '\"matches\":[]', '\"matches\":[{\"item_id\":95,\"reason\":\"isbn\"}]' )" );
	proposal_store_same( $stale, $flag( $world ), "a known work whose item {$label}" );
}
$world = $seeded();
$world->db->exec( "UPDATE wp_free_library_source_proposal_objects SET object_role = 'metadata' WHERE source_object_id = 1" );
proposal_store_same( 1, $flag( $world ), 'a book that is in a proposal only as something else is stale' );

// C. A copy whose original is gone.
$copied  = static function (): Proposal_Store_World {
	$world = new Proposal_Store_World();
	$same  = md5( 'same' );
	$world->file( 1, 'far/original.pdf', array( 'hash' => $same ) );
	$world->file( 2, 'books/copy.pdf', array( 'hash' => $same ) );
	$world->counted( 'far' );
	$world->counted();
	proposal_store_same( 'duplicate_file', $world->proposal( 2 )['proposal_kind'], 'the copy is proposed as one' );
	return $world;
};
$without = array(
	'gone'             => "UPDATE wp_free_library_source_objects SET observation_state = 'missing' WHERE id = 1",
	'changed'          => 'UPDATE wp_free_library_source_objects SET observation_revision = 2 WHERE id = 1',
	'of another bytes' => "UPDATE wp_free_library_source_object_analyses SET full_hash = 'other' WHERE source_object_id = 1",
	'of another size'  => 'UPDATE wp_free_library_source_object_analyses SET size_bytes = 7 WHERE source_object_id = 1',
	'being read'       => "UPDATE wp_free_library_source_object_analyses SET state = 'started' WHERE source_object_id = 1",
	'ignored'          => "INSERT INTO wp_free_library_source_ignores (source_id, locator_fingerprint, actor_id) VALUES (1, '" . hash( 'sha256', 'far/original.pdf' ) . "', 1)",
);
$world = $copied();
$world->db->exec( "UPDATE wp_free_library_source_proposals SET proposal_state = 'accepted' WHERE id = 1; UPDATE wp_free_library_source_object_analyses SET analyser_version = 1 WHERE source_object_id = 1" );
proposal_store_same( 0, $flag( $world ), 'a copy whose original a new analyser has not read yet is not stale' );
foreach ( $without as $label => $change ) {
	$world = $copied();
	// The original's own proposal is decided, so that rule A stays out of it.
	$world->db->exec( "UPDATE wp_free_library_source_proposals SET proposal_state = 'accepted' WHERE id = 1" );
	proposal_store_same( 0, $flag( $world ), 'a copy with its original is not stale' );
	$world->db->exec( $change );
	proposal_store_same( array( 1, array( 2 ) ), array( $flag( $world ), $waiting( $world ) ), "a copy whose original is {$label} is stale" );
	$world->db->exec( "UPDATE wp_free_library_source_proposals SET proposal_state = 'accepted' WHERE id = 2" );
	$world->db->exec( 'UPDATE wp_free_library_source_object_analyses SET needs_grouping = 0' );
	proposal_store_same( 0, $flag( $world ), "a decided copy is left alone: {$label}" );
}
$world = $copied();
$world->db->exec( "UPDATE wp_free_library_source_proposals SET proposal_state = 'accepted' WHERE id = 1" );
$world->db->exec( "UPDATE wp_free_library_source_objects SET observation_state = 'missing' WHERE id = 1" );
$world->file(
	3,
	'late/linked.pdf',
	array(
		'hash' => md5( 'same' ),
		'flag' => 0,
	)
);
$world->link( 3, 8 );
proposal_store_same( 1, $flag( $world ), 'a copy that names a missing original is stale, though another one is left' );
$world->db->exec( "UPDATE wp_free_library_source_proposals SET payload = REPLACE( payload, '" . proposal_store_uuid( 1 ) . "', '" . proposal_store_uuid( 3 ) . "' ) WHERE id = 2" );
proposal_store_same( 0, $flag( $world ), 'a linked twin is an original, however young' );
$world->db->exec( 'DELETE FROM wp_free_library_source_links' );
$world->db->exec( "UPDATE wp_free_library_source_proposals SET proposal_kind = 'new_work' WHERE id = 2" );
$world->db->exec( 'DELETE FROM wp_free_library_source_object_analyses WHERE source_object_id = 3' );
proposal_store_same( 0, $flag( $world ), 'only a proposal of copies is looked at' );

// Flagging is per source and in chunks, and refuses what the others refuse.
$world = new Proposal_Store_World();
for ( $id = 1; $id <= 501; ++$id ) {
	$world->file( $id, "f{$id}/x.pdf", array( 'flag' => 0 ) );
}
proposal_store_same( array( 501, 501 ), array( $flag( $world ), count( $waiting( $world ) ) ), 'more folders than one chunk are all flagged' );
$world->db->exec( 'UPDATE wp_free_library_source_object_analyses SET needs_grouping = 0' );
$world->db->fail_write = 'SET needs_grouping = 1';
$request               = array(
	'schema_version' => 1,
	'scan_ref'       => $world->scan,
);
proposal_store_same( 'transient_failure', $world->store->flag_stale_folders( $request )['reason_code'], 'a failed flag write is reported' );
proposal_store_same( 'invalid_request', $world->store->flag_stale_folders( array( 'schema_version' => 1 ) )['reason_code'], 'a partial request is refused' );
$world->db->exec( "UPDATE wp_free_library_source_scan_sessions SET lifecycle_state = 'active'" );
proposal_store_same( 'scan_not_completed', $world->store->flag_stale_folders( $request )['reason_code'], 'an unfinished scan flags nothing' );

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
$work['duplicate_of']        = array(
	'object_uuid' => proposal_store_uuid( 9 ),
	'item_id'     => 4,
);
$loaded                      = $world->load();
proposal_store_same( 'ok', $world->save_works( $loaded, array( $work ) )['state'], 'a payload still too large is cut down' );
$payload = $world->proposal( 1 )['payload'];
proposal_store_same( array( array( 'title' => 'x' ), 'books', 1 ), array( $payload['fields'], $payload['folder'], count( $payload['files'] ) ), 'title, files and folder remain' );
proposal_store_same( true, $payload['needs_check'], 'and somebody has to look at it' );
proposal_store_same(
	array(
		array(
			'item_id' => 3,
			'reason'  => 'title',
		),
	),
	$payload['matches'],
	'the matches remain, as a known work means nothing without them'
);
proposal_store_same(
	array(
		'item_id'     => 4,
		'object_uuid' => proposal_store_uuid( 9 ),
	),
	$payload['duplicate_of'],
	'and so does the copied file'
);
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
$world = new Proposal_Store_World();
$world->file( 1, 'books/x.epub' );
$world->db->failures_throw = true;
$world->db->fail_commit    = true;
proposal_store_same( 'transient_failure', $world->save()['reason_code'], 'a commit that throws is not reported as success' );
$unwritten( $world, 'a commit that throws' );
$world->db->fail_commit   = true;
$world->db->fail_rollback = true;
proposal_store_same( 'rollback_unconfirmed', $world->save()['reason_code'], 'a rollback that throws is not confirmed' );
$world->db->fail_rollback = false;
proposal_store_same( 'rollback_unconfirmed', $world->save()['reason_code'], 'and the instance refuses further writes too' );

// Counts and readiness.
$world = new Proposal_Store_World();
foreach ( range( 1, 6 ) as $id ) {
	$world->file( $id, "books/{$id}-title.pdf" );
}
$world->file( 9, 'books/7-only.cbz' );
$world->file( 10, 'books/8-version.cbz' );
$world->file( 11, 'books/9-known.cbz' );
$world->counted();
$world->db->exec( "UPDATE wp_free_library_source_proposals SET proposal_kind = 'known_work' WHERE id = 2" );
$world->db->exec( "UPDATE wp_free_library_source_proposals SET proposal_kind = 'new_version' WHERE id = 3" );
$world->db->exec( "UPDATE wp_free_library_source_proposals SET proposal_kind = 'duplicate_file' WHERE id = 4" );
$world->db->exec( "UPDATE wp_free_library_source_proposals SET proposal_state = 'deferred' WHERE id = 5" );
$world->db->exec( "UPDATE wp_free_library_source_proposals SET proposal_state = 'accepted' WHERE id = 6" );
$world->db->exec( "UPDATE wp_free_library_source_proposals SET proposal_kind = 'new_version' WHERE payload LIKE '%\"8-version.cbz\"%'" );
$world->db->exec( "UPDATE wp_free_library_source_proposals SET proposal_kind = 'known_work' WHERE payload LIKE '%\"9-known.cbz\"%'" );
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
$by_kind = $counts( '11111111-1111-4111-8111-111111111111' )['counts'];
proposal_store_same(
	array(
		'new_work'        => 1,
		'known_work'      => 2,
		'new_version'     => 1,
		'duplicate_file'  => 1,
		'other_format'    => 2,
		'deferred'        => 1,
		'accepted'        => 1,
		'applied'         => 0,
		'withdrawing'     => 0,
		'folders_waiting' => 1,
	),
	$by_kind,
	'open proposals by kind, another format, deferred ones and waiting folders'
);
proposal_store_same(
	(int) $world->column( "SELECT COUNT(*) FROM wp_free_library_source_proposals WHERE source_id = 1 AND proposal_state = 'open'" )[0],
	$by_kind['new_work'] + $by_kind['known_work'] + $by_kind['new_version'] + $by_kind['duplicate_file'] + $by_kind['other_format'],
	'the kinds and another format add up to all open proposals'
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
	$unready->store->flag_stale_folders(
		array(
			'schema_version' => 1,
			'scan_ref'       => $unready->scan,
		)
	),
) as $refusal ) {
	proposal_store_same( 'not_ready', $refusal['reason_code'], 'an unverified schema is refused' );
}

// Re-matching an arrangement passes the source owner when own books are kept.
$world = new Proposal_Store_World();
$world->db->exec( 'ALTER TABLE wp_free_library_items ADD COLUMN author_id INTEGER; ALTER TABLE wp_free_library_items ADD COLUMN visibility TEXT DEFAULT \'public\'' );
$world->db->exec( "INSERT INTO wp_free_library_items (id, title, identifier_1, identifier_2, status, author_id, visibility) VALUES (10, 'Own Private', NULL, NULL, 'publish', 7, 'private'), (11, 'Other Private', NULL, NULL, 'publish', 8, 'private')" );
$world->file( 1, 'books/a.epub', array( 'metadata' => $title( 'Own Private' ) ) );
$world->file( 2, 'books/b.epub', array( 'metadata' => $title( 'Other Private' ) ) );
$world->counted();
$GLOBALS['proposal_store_options']['free_library_own_works'] = 'on';
$GLOBALS['proposal_store_options']['free_library_source_owners'] = array( '11111111-1111-4111-8111-111111111111' => 7 );
$rows = array();
foreach ( $world->db->get_results( 'SELECT proposal_uuid, revision FROM wp_free_library_source_proposals ORDER BY id', ARRAY_A ) as $row ) {
	$rows[] = array( 'proposal_id' => $row['proposal_uuid'], 'revision' => (int) $row['revision'] );
}
$merged = $world->store->arrange( array( 'schema_version' => 1, 'action' => 'merge', 'actor' => 7, 'rows' => $rows ), new Free_Library_Catalogue_Work_Matcher( $world->db, 'wp_' ) );
proposal_store_same( 'ok', $merged['state'], 'the merge is saved' );
$payload = json_decode( (string) $world->column( "SELECT payload FROM wp_free_library_source_proposals WHERE proposal_state = 'open' ORDER BY id LIMIT 1" )[0], true );
proposal_store_same( array( 10 ), array_column( $payload['matches'] ?? array(), 'item_id' ), 'the recheck counts the owner\'s private work and not another\'s' );
$GLOBALS['proposal_store_options'] = array();

// Two people may each have the same book: neither copy stands in the way of the other's, nor names it.
$world = new Proposal_Store_World();
$world->db->exec( 'ALTER TABLE wp_free_library_items ADD COLUMN author_id INTEGER; ALTER TABLE wp_free_library_items ADD COLUMN visibility TEXT DEFAULT \'public\'' );
$world->db->exec( "INSERT INTO wp_free_library_items (id, title, status, author_id, visibility) VALUES (20, 'Hers', 'publish', 8, 'private'), (21, 'His', 'publish', 7, 'private'), (22, 'For all', 'publish', 8, 'public')" );
$world->file( 1, 'far/hers.pdf', array( 'source' => 2, 'hash' => $same ) );
$world->file( 2, 'books/his.pdf', array( 'hash' => $same ) );
$world->file( 3, 'books/his-again.pdf', array( 'hash' => $same ) );
$copies = static function () use ( $world ): array {
	$found = array();
	foreach ( $world->load()['files'] as $file ) {
		$found[ $file['object_id'] ] = null === $file['duplicate_of'] ? null : array( (int) substr( $file['duplicate_of']['object_uuid'], -12 ), $file['duplicate_of']['item_id'] );
	}
	return $found;
};
$uuids  = $world->column( 'SELECT source_uuid FROM wp_free_library_catalogue_sources ORDER BY id' );
proposal_store_same( array( 2 => array( 1, null ), 3 => array( 1, null ) ), $copies(), 'without books of one\'s own, a copy in another source is a copy' );
$GLOBALS['proposal_store_options'] = array( 'free_library_own_works' => 'on', 'free_library_source_owners' => array( $uuids[0] => 7, $uuids[1] => 8 ) );
proposal_store_same( array( 2 => null, 3 => array( 2, null ) ), $copies(), 'a file in somebody else\'s source is no original, one in the same source is' );
$world->link( 2, 20 );
proposal_store_same( null, $copies()[3], 'nor is one that became somebody else\'s private work' );
$world->db->exec( 'UPDATE wp_free_library_item_versions SET item_id = 21 WHERE item_id = 20' );
proposal_store_same( array( 2, 21 ), $copies()[3], 'one\'s own private work is' );
$GLOBALS['proposal_store_options']['free_library_source_owners'] = array( $uuids[1] => 8 );
proposal_store_same( null, $copies()[3], 'a source for everybody knows of nobody\'s private work' );
$world->db->exec( 'UPDATE wp_free_library_item_versions SET item_id = 22 WHERE item_id = 21' );
proposal_store_same( array( 2, 22 ), $copies()[3], 'and of every work that all may see' );
$GLOBALS['proposal_store_options'] = array();

fwrite( STDOUT, "Source proposal store contract tests passed.\n" );

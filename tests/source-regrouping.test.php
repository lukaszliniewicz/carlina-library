<?php
/**
 * What becomes of proposals when files change between matching runs.
 *
 * The store, the grouper, the matcher and the matching job are the real ones,
 * over the database double. Each story ends with a run that writes nothing.
 *
 * @package FreeLibrary
 */

define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );
define( 'ARRAY_A', 'ARRAY_A' );

function get_option( string $name, mixed $fallback = false ): mixed {
	return $fallback;
}

require_once __DIR__ . '/../free-library/includes/core/class-free-library-source-proposal-store.php';
require_once __DIR__ . '/../free-library/includes/core/class-free-library-source-matching-job-handler.php';
require_once __DIR__ . '/fixtures/source-store-fake-wpdb.php';
require_once __DIR__ . '/fixtures/source-proposal-world.php';

/**
 * Fail unless two values are the same.
 *
 * @param mixed  $expected Expected.
 * @param mixed  $actual   Actual.
 * @param string $message  What was checked.
 */
function proposal_store_same( $expected, $actual, string $message ): void {
	if ( $expected !== $actual ) {
		fwrite( STDERR, "FAIL: {$message} (expected " . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ")\n" );
		exit( 1 );
	}
}

/** The one source, enabled. */
final class Regrouping_Registry {
	/**
	 * As the source registry.
	 *
	 * @param array<string,mixed> $command Ignored.
	 * @return array<string,mixed>
	 */
	public function read_configuration( array $command ): array {
		return array(
			'state'         => 'ok',
			'reason_code'   => 'accepted',
			'source'        => array(
				'source_type'              => 'local_mount',
				'label'                    => 'Stories',
				'enabled'                  => true,
				'configuration_generation' => 1,
			),
			'configuration' => array( 'mount_alias' => 'books' ),
		);
	}
}

/** The catalogue matcher, with something happening while it runs. */
final class Regrouping_Matcher {
	/**
	 * Run once, before the next match.
	 *
	 * @var callable|null
	 */
	public $meanwhile = null;

	/**
	 * The real matcher.
	 *
	 * @var Free_Library_Catalogue_Work_Matcher
	 */
	private Free_Library_Catalogue_Work_Matcher $matcher;

	/**
	 * Match against the double.
	 *
	 * @param Source_Store_Fake_WPDB $db Database.
	 */
	public function __construct( Source_Store_Fake_WPDB $db ) {
		$this->matcher = new Free_Library_Catalogue_Work_Matcher( $db, 'wp_' );
	}

	/**
	 * As the matcher.
	 *
	 * @param list<array<string,mixed>> $works Works.
	 * @return array<int,list<array{item_id:int,reason:string}>>|null
	 */
	public function match( array $works ): ?array {
		if ( null !== $this->meanwhile ) {
			$meanwhile       = $this->meanwhile;
			$this->meanwhile = null;
			$meanwhile();
		}
		return $this->matcher->match( $works );
	}
}

/**
 * Run a matching chain to its end.
 *
 * @param Proposal_Store_World    $world   World.
 * @param Regrouping_Matcher|null $matcher Matcher override.
 */
function regrouping_run( Proposal_Store_World $world, ?Regrouping_Matcher $matcher = null ): void {
	$queue   = array( Free_Library_Source_Matching_Job_Handler::build_command( '11111111-1111-4111-8111-111111111111', 1, $world->scan, null, 20 ) );
	$handler = new Free_Library_Source_Matching_Job_Handler(
		new Regrouping_Registry(),
		$world->store,
		$matcher ?? new Regrouping_Matcher( $world->db ),
		static function ( array $command ) use ( &$queue ): array {
			$queue[] = $command;
			return array(
				'state'       => 'ok',
				'reason_code' => 'accepted',
			);
		}
	);
	while ( $queue ) {
		proposal_store_same( 'complete', $handler->handle( array( 'command' => array_shift( $queue ) ) )['outcome'], 'a matching slice completes' );
	}
}

/**
 * Run again and expect no write.
 *
 * @param Proposal_Store_World $world World.
 * @param string               $story Story.
 */
function regrouping_settled( Proposal_Store_World $world, string $story ): void {
	$changes = $world->changes();
	regrouping_run( $world );
	proposal_store_same( $changes, $world->changes(), "{$story}: a second run writes nothing" );
}

/**
 * State, kind and file ids of every proposal.
 *
 * @param Proposal_Store_World $world World.
 * @return array<int,array{0:string,1:string,2:int[]}>
 */
function regrouping_proposals( Proposal_Store_World $world ): array {
	$proposals = array();
	foreach ( $world->column( 'SELECT id FROM wp_free_library_source_proposals ORDER BY id' ) as $id ) {
		$proposal         = $world->proposal( $id );
		$proposals[ $id ] = array( $proposal['proposal_state'], $proposal['proposal_kind'], array_keys( $world->objects( $id ), 'file', true ) );
	}
	return $proposals;
}

/**
 * Change one object's observation, as a scan does.
 *
 * @param Proposal_Store_World $world World.
 * @param int                  $id    Object id.
 * @param string               $state Observation state.
 */
function regrouping_observe( Proposal_Store_World $world, int $id, string $state = 'available' ): void {
	$world->db->exec( "UPDATE wp_free_library_source_objects SET observation_state = '{$state}', observation_revision = observation_revision + 1 WHERE id = {$id}" );
}

/**
 * Analyse an unchanged file again, which leaves its folder unflagged.
 *
 * @param Proposal_Store_World $world World.
 * @param int                  $id    Object id.
 */
function regrouping_analyse( Proposal_Store_World $world, int $id ): void {
	$world->db->exec( "UPDATE wp_free_library_source_object_analyses SET observation_revision = (SELECT observation_revision FROM wp_free_library_source_objects WHERE id = {$id}) WHERE source_object_id = {$id}" );
}

/**
 * A book in two formats, already proposed and known to the catalogue.
 *
 * @return Proposal_Store_World
 */
function regrouping_pair(): Proposal_Store_World {
	$world = new Proposal_Store_World();
	$world->db->exec( "INSERT INTO wp_free_library_items (id, title) VALUES (5, 'Dune'); INSERT INTO wp_free_library_authors VALUES (1, 'Frank Herbert'); INSERT INTO wp_free_library_item_author_relationships (item_id, author_id) VALUES (5, 1)" );
	$metadata = array(
		'title'   => 'Dune',
		'authors' => array( array( 'name' => 'Frank Herbert' ) ),
		'origins' => array(
			'title'   => 'epub',
			'authors' => 'epub',
		),
	);
	$world->file( 1, 'books/dune.epub', array( 'metadata' => $metadata ) );
	$world->file( 2, 'books/dune.pdf' );
	regrouping_run( $world );
	proposal_store_same( array( 1 => array( 'open', 'known_work', array( 1, 2 ) ) ), regrouping_proposals( $world ), 'the pair is proposed once' );
	regrouping_settled( $world, 'the pair' );
	return $world;
}

// A file vanishes, and comes back.
$world = regrouping_pair();
$world->db->exec( "UPDATE wp_free_library_source_proposals SET proposal_state = 'deferred'" );
regrouping_observe( $world, 2, 'missing' );
regrouping_run( $world );
proposal_store_same( array( 1 => array( 'open', 'known_work', array( 1 ) ) ), regrouping_proposals( $world ), 'a vanished file leaves its proposal, which reopens' );
regrouping_settled( $world, 'a vanished file' );
regrouping_observe( $world, 2 );
regrouping_analyse( $world, 2 );
regrouping_run( $world );
proposal_store_same( array( 1 => array( 'open', 'known_work', array( 1, 2 ) ) ), regrouping_proposals( $world ), 'a returning file joins its work again' );
regrouping_settled( $world, 'a returning file' );

// A file moves to another folder: the old object goes missing and a new one is found.
$world = regrouping_pair();
regrouping_observe( $world, 2, 'missing' );
$world->file( 3, 'shelf/dune.pdf' );
regrouping_run( $world );
proposal_store_same(
	array(
		1 => array( 'open', 'known_work', array( 1 ) ),
		2 => array( 'open', 'new_work', array( 3 ) ),
	),
	regrouping_proposals( $world ),
	'a moved file leaves one proposal and gets another'
);
regrouping_settled( $world, 'a moved file' );

// The original of a copy vanishes.
$world = new Proposal_Store_World();
$world->file( 1, 'far/original.pdf', array( 'hash' => md5( 'same' ) ) );
$world->file( 2, 'books/copy.pdf', array( 'hash' => md5( 'same' ) ) );
regrouping_run( $world );
proposal_store_same( 'duplicate_file', regrouping_proposals( $world )[2][1], 'the second file is a copy' );
regrouping_settled( $world, 'a copy' );
regrouping_observe( $world, 1, 'missing' );
regrouping_run( $world );
proposal_store_same(
	array(
		1 => array( 'superseded', 'new_work', array( 1 ) ),
		2 => array( 'open', 'new_work', array( 2 ) ),
	),
	regrouping_proposals( $world ),
	'the copy of a vanished original is a new work'
);
regrouping_settled( $world, 'a vanished original' );

// The named original of a copy vanishes, and an older copy is left.
$world = new Proposal_Store_World();
$world->file( 1, 'far/original.pdf', array( 'hash' => md5( 'same' ) ) );
$world->file( 2, 'near/copy.pdf', array( 'hash' => md5( 'same' ) ) );
$world->file( 3, 'books/a "duplicate_of":{ copy.pdf', array( 'hash' => md5( 'same' ) ) );
regrouping_run( $world );
proposal_store_same( proposal_store_uuid( 1 ), $world->proposal( 3 )['payload']['duplicate_of']['object_uuid'], 'the oldest file is the original' );
regrouping_settled( $world, 'two copies' );
regrouping_observe( $world, 1, 'missing' );
regrouping_run( $world );
proposal_store_same( array( 'open', 'new_work', array( 2 ) ), regrouping_proposals( $world )[2], 'the older copy becomes a new work' );
proposal_store_same( array( 'open', 'duplicate_file', array( 3 ) ), regrouping_proposals( $world )[3], 'the newer one stays a copy' );
proposal_store_same( proposal_store_uuid( 2 ), $world->proposal( 3 )['payload']['duplicate_of']['object_uuid'], 'and names the original that is left' );
regrouping_settled( $world, 'a replaced original' );

// A person's edits survive a file that is touched while its folder is grouped again.
$world            = regrouping_pair();
$payload          = $world->proposal( 1 )['payload'];
$payload['edits'] = array( 'title' => 'Dune Messiah' );
$canonical        = Free_Library_Source_Canonical_JSON::encode( $payload );
$world->db->exec( "UPDATE wp_free_library_source_proposals SET payload = '" . SQLite3::escapeString( $canonical['payload'] ) . "', payload_fingerprint = '{$canonical['fingerprint']}'" );
regrouping_observe( $world, 1 );
$world->file( 3, 'books/dune.mobi' );
$before = $world->proposal( 1 );
regrouping_run( $world );
proposal_store_same( $before, $world->proposal( 1 ), 'the folder waits for the touched file' );
proposal_store_same( array( 1, 2, 3 ), $world->column( 'SELECT source_object_id FROM wp_free_library_source_object_analyses WHERE needs_grouping = 1' ), 'and stays flagged' );
regrouping_analyse( $world, 1 );
regrouping_run( $world );
proposal_store_same( array( array( 'title' => 'Dune Messiah' ), array( 1, 2, 3 ) ), array( $world->proposal( 1 )['payload']['edits'], array_keys( $world->objects( 1 ) ) ), 'the edits survive' );
regrouping_settled( $world, 'a touched file' );

// A file is ignored, and later no longer.
$world = regrouping_pair();
$world->ignore( 'books/dune.pdf' );
regrouping_run( $world );
proposal_store_same( array( 1 => array( 'open', 'known_work', array( 1 ) ) ), regrouping_proposals( $world ), 'an ignored file leaves its proposal' );
regrouping_settled( $world, 'an ignored file' );
$world->db->exec( 'DELETE FROM wp_free_library_source_ignores' );
regrouping_run( $world );
proposal_store_same( array( 1 => array( 'open', 'known_work', array( 1, 2 ) ) ), regrouping_proposals( $world ), 'and returns when it is no longer ignored' );
regrouping_settled( $world, 'a file no longer ignored' );

// A second scan changes a file while the first scan's matching runs.
$world = new Proposal_Store_World();
$world->file( 1, 'books/x.epub' );
$world->file( 2, 'books/x.pdf' );
$matcher            = new Regrouping_Matcher( $world->db );
$matcher->meanwhile = static function () use ( $world ): void {
	regrouping_observe( $world, 2 );
};
regrouping_run( $world, $matcher );
proposal_store_same( array(), regrouping_proposals( $world ), 'nothing is saved for a folder that changed under the run' );
regrouping_analyse( $world, 2 );
$world->scan = $world->db->add_scan( 2 );
regrouping_run( $world );
proposal_store_same( array( 1 => array( 'open', 'new_work', array( 1, 2 ) ) ), regrouping_proposals( $world ), 'the next scan proposes it' );
regrouping_settled( $world, 'a scan during matching' );

fwrite( STDOUT, "Source regrouping contract tests passed.\n" );

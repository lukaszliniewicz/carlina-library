<?php
/**
 * A folder, its database and the real stores and job of reconciliation.
 *
 * The test that loads this defines model_assert( bool, string ), which the
 * world calls when the machinery it stands on refuses something.
 *
 * @package FreeLibrary
 */

defined( 'ABSPATH' ) || define( 'ABSPATH', dirname( __DIR__ ) . '/fake-wordpress/' );
defined( 'ARRAY_A' ) || define( 'ARRAY_A', 'ARRAY_A' );

$includes = dirname( __DIR__, 2 ) . '/free-library/includes/core/';
foreach ( array( 'source-roots-reader', 'local-mount-allowlist', 'local-mount-scan-enumerator', 'source-scan-store', 'source-object-analysis-store', 'source-link-store', 'source-reconciliation-store', 'source-reconciliation-job-handler' ) as $name ) {
	require_once $includes . "class-free-library-{$name}.php";
}
require_once __DIR__ . '/source-store-fake-wpdb.php';
require_once __DIR__ . '/source-local-opener.php';

const MODEL_SOURCE = '11111111-1111-4111-8111-111111111111';
/**
 * Remove a tree, whatever its permissions.
 *
 * @param string $path Folder.
 */
function model_clean( string $path ): void {
	if ( ! is_dir( $path ) ) {
		return;
	}
	chmod( $path, 0700 );
	foreach ( array_diff( (array) scandir( $path ), array( '.', '..' ) ) as $name ) {
		$child = $path . '/' . $name;
		is_dir( $child ) ? model_clean( $child ) : unlink( $child );
	}
	rmdir( $path );
}

/** The one source. */
final class Model_Registry {
	public function read_configuration( array $command ): array {
		return array(
			'state'         => 'ok',
			'reason_code'   => 'accepted',
			'source'        => array(
				'source_type'              => 'local_mount',
				'label'                    => 'Model',
				'enabled'                  => true,
				'configuration_generation' => 1,
			),
			'configuration' => array( 'mount_alias' => 'books' ),
		);
	}
}

/** A folder, its database and the links of the items made from it. */
final class Model_World {
	public Source_Store_Fake_WPDB $db;
	public string $root;
	public string $scan = '';
	public Free_Library_Source_Reconciliation_Store $store;
	public Free_Library_Source_Link_Store $links;
	public Free_Library_Source_Scan_Store $scans;
	public Free_Library_Source_Object_Analysis_Store $analyses;
	/** Answers for the schema, for stores a test makes itself. */
	public Closure $verify;
	private int $time    = 0;
	private int $number  = 0;
	private int $created = 0;
	/** Folders whose permissions were taken, by path. */
	public array $closed = array();
	/** What the edited files held before, by locator. */
	public array $edited = array();

	public function __construct( string $root ) {
		$this->root = $root;
		$this->db   = new Source_Store_Fake_WPDB();
		$this->tables();
		$report         = array(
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
		$verify         = static fn(): array => $report;
		$this->verify   = $verify;
		$clock          = fn(): string => gmdate( 'Y-m-d H:i:s', 1800000000 + ++$this->time );
		$this->scans    = new Free_Library_Source_Scan_Store( $this->db, 'wp_', $verify, null, $clock );
		$this->analyses = new Free_Library_Source_Object_Analysis_Store( $this->db, 'wp_', $verify, $clock );
		$this->links    = new Free_Library_Source_Link_Store( $this->db, 'wp_', $verify, null, $clock );
		$this->store    = new Free_Library_Source_Reconciliation_Store( $this->db, 'wp_', $verify, $clock );
	}

	private function tables(): void {
		foreach ( array( 'catalogue_sources', 'source_scan_sessions', 'source_objects', 'source_links', 'item_versions', 'items' ) as $table ) {
			$this->db->exec( "DROP TABLE wp_free_library_{$table}" );
		}
		$this->db->exec(
			'CREATE TABLE wp_free_library_catalogue_sources (id INTEGER PRIMARY KEY, source_uuid TEXT, configuration_generation INTEGER, enabled INTEGER);
			CREATE TABLE wp_free_library_source_scan_sessions (id INTEGER PRIMARY KEY AUTOINCREMENT, scan_ref TEXT, scan_fingerprint TEXT UNIQUE, source_id INTEGER, source_configuration_generation INTEGER, traversal_contract_version INTEGER, traversal_policy_fingerprint TEXT, lifecycle_state TEXT, revision INTEGER, cursor_state TEXT, cursor_fingerprint TEXT, examined_count INTEGER, observed_count INTEGER, finding_count INTEGER, created_by INTEGER, updated_by INTEGER, created_at TEXT, updated_at TEXT, completed_at TEXT, active_source_id INTEGER UNIQUE);
			CREATE TABLE wp_free_library_source_scan_entries (id INTEGER PRIMARY KEY AUTOINCREMENT, scan_id INTEGER, entry_fingerprint TEXT, source_object_id INTEGER, source_object_observation_revision INTEGER, entry_state TEXT, evidence_fingerprint TEXT, reason_code TEXT, created_at TEXT, UNIQUE (scan_id, entry_fingerprint));
			CREATE TABLE wp_free_library_source_objects (id INTEGER PRIMARY KEY AUTOINCREMENT, object_uuid TEXT, source_id INTEGER, source_configuration_generation INTEGER, identity_kind TEXT, identity_fingerprint TEXT, locator_ref TEXT, locator_fingerprint TEXT, observation_revision INTEGER, observation_state TEXT, display_name TEXT, media_type TEXT, size_bytes INTEGER, modified_at TEXT, etag_fingerprint TEXT, checksum_algorithm TEXT, checksum_fingerprint TEXT, sample_fingerprint TEXT, first_observed_at TEXT, last_observed_at TEXT, created_at TEXT, updated_at TEXT);
			CREATE TABLE wp_free_library_source_links (id INTEGER PRIMARY KEY AUTOINCREMENT, link_uuid TEXT UNIQUE, item_id INTEGER, item_version_id INTEGER UNIQUE, source_id INTEGER, source_object_id INTEGER, link_mode TEXT, link_state TEXT, accepted_observation_revision INTEGER, accepted_size_bytes INTEGER, accepted_etag_fingerprint TEXT, accepted_sample_fingerprint TEXT, accepted_full_hash TEXT, revision INTEGER, created_by INTEGER, updated_by INTEGER, created_at TEXT, updated_at TEXT);
			CREATE TABLE wp_free_library_source_link_events (id INTEGER PRIMARY KEY AUTOINCREMENT, link_id INTEGER, link_revision INTEGER, event_kind TEXT, from_object_id INTEGER, to_object_id INTEGER, evidence_fingerprint TEXT, reason_code TEXT, scan_id INTEGER, actor_id INTEGER, created_at TEXT, UNIQUE (link_id, link_revision));
			CREATE TABLE wp_free_library_item_versions (id INTEGER PRIMARY KEY, item_id INTEGER, file_type TEXT);
			CREATE TABLE wp_free_library_items (id INTEGER PRIMARY KEY, title TEXT, identifier_1 TEXT, identifier_2 TEXT, status TEXT, visibility TEXT)'
		);
		$this->db->exec( "INSERT INTO wp_free_library_catalogue_sources VALUES (1, '" . MODEL_SOURCE . "', 1, 1)" );
	}

	/** Every row of a read. */
	public function all( string $sql ): array {
		$result = $this->db->db->query( $sql );
		$rows   = array();
		while ( true ) {
			$row = $result->fetchArray( SQLITE3_ASSOC );
			if ( false === $row ) {
				return $rows;
			}
			$rows[] = $row;
		}
	}

	/** Regular files by locator, as far as the walk can see them. */
	public function files( string $folder = '' ): array {
		$path = $this->root . ( '' === $folder ? '' : '/' . $folder );
		// phpcs:ignore -- A folder without permission is the point.
		$names = @scandir( $path );
		$found = array();
		foreach ( array_diff( (array) $names, array( '.', '..', false ) ) as $name ) {
			$locator = '' === $folder ? $name : $folder . '/' . $name;
			clearstatcache();
			// phpcs:ignore -- A folder without search permission.
			$stat = @lstat( $this->root . '/' . $locator );
			if ( false === $stat ) {
				continue;
			}
			if ( 0040000 === ( $stat['mode'] & 0170000 ) ) {
				$found += $this->files( $locator );
			} else {
				$found[ $locator ] = $stat;
			}
		}
		return $found;
	}

	/**
	 * Scan the folder and analyse what changed. A cancelled scan stops half way.
	 */
	public function scan( bool $cancel = false ): void {
		if ( ! is_dir( $this->root ) ) {
			return;
		}
		$ref     = 'scan_v1_model_' . str_pad( (string) ++$this->number, 6, '0', STR_PAD_LEFT );
		$initial = Free_Library_Local_Mount_Scan_Enumerator::initial_cursor( null );
		$created = $this->scans->create_session(
			array(
				'schema_version'                  => 1,
				'scan_ref'                        => $ref,
				'source_uuid'                     => MODEL_SOURCE,
				'source_configuration_generation' => 1,
				'traversal_contract_version'      => 2,
				'traversal_policy_fingerprint'    => Free_Library_Local_Mount_Scan_Enumerator::traversal_policy_fingerprint( null ),
				'initial_cursor'                  => $initial,
				'actor'                           => 7,
			)
		);
		model_assert( 'ok' === $created['state'], 'a scan starts: ' . $created['reason_code'] );
		$observations = array();
		foreach ( $this->files() as $locator => $stat ) {
			$observations[] = array(
				'source_locator'       => (string) $locator,
				'media_type'           => null,
				'size_bytes'           => $stat['size'],
				'modified_at'          => gmdate( 'Y-m-d H:i:s', $stat['mtime'] ),
				'etag_fingerprint'     => Free_Library_Local_Mount_Scan_Enumerator::stat_fingerprint( $stat ),
				'checksum_algorithm'   => null,
				'checksum_fingerprint' => null,
			);
		}
		if ( $cancel ) {
			$observations = array_slice( $observations, 0, intdiv( count( $observations ), 2 ) );
		}
		$done           = $initial;
		$done['frames'] = array();
		$fingerprint    = $created['session']['cursor_fingerprint'];
		$revision       = $created['session']['revision'];
		$chunks         = $observations ? array_chunk( $observations, 100 ) : ( $cancel ? array() : array( array() ) );
		$count          = 0;
		foreach ( $chunks as $index => $chunk ) {
			$applied = $this->scans->apply_page(
				array(
					'schema_version'              => 1,
					'scan_ref'                    => $ref,
					'expected_revision'           => $revision,
					'expected_cursor_fingerprint' => $fingerprint,
					'expected_counts'             => array(
						'examined_count' => $count,
						'observed_count' => $count,
						'finding_count'  => 0,
					),
					'next_cursor'                 => count( $chunks ) - 1 === $index ? $done : $initial,
					'observations'                => $chunk,
					'actor'                       => 7,
				)
			);
			model_assert( 'ok' === $applied['state'], 'a page is applied: ' . $applied['reason_code'] );
			$fingerprint = $applied['session']['cursor_fingerprint'];
			$revision    = $applied['session']['revision'];
			$count      += count( $chunk );
		}
		$end     = array(
			'schema_version'              => 1,
			'scan_ref'                    => $ref,
			'expected_revision'           => $revision,
			'expected_cursor_fingerprint' => $fingerprint,
			'actor'                       => 7,
		);
		$ended   = $cancel ? $this->scans->fail_session( $end ) : $this->scans->complete_session( $end );
		model_assert( 'ok' === $ended['state'], 'a scan ends: ' . $ended['reason_code'] );
		if ( ! $cancel ) {
			$this->scan = $ref;
			$this->analyse( $ref );
		}
	}

	private function analyse( string $ref ): void {
		$objects = array();
		$after   = 0;
		do {
			$page = $this->analyses->pending(
				array(
					'schema_version' => 1,
					'scan_ref'       => $ref,
					'after_id'       => $after,
					'limit'          => 100,
					'pdf_tools'      => false,
				)
			);
			model_assert( 'ok' === $page['state'], 'the files that wait are listed' );
			$objects = array_merge( $objects, $page['objects'] );
			$after   = $page['next_after_id'] ?? null;
		} while ( null !== $after );
		foreach ( $objects as $object ) {
			$request = array(
				'schema_version'       => 1,
				'scan_ref'             => $ref,
				'object_id'            => $object['object_id'],
				'observation_revision' => $object['observation_revision'],
			);
			model_assert( 'ok' === $this->analyses->start( $request )['state'], 'an analysis starts' );
			// phpcs:ignore -- A file may be out of reach.
			$bytes = @file_get_contents( $this->root . '/' . $object['locator_ref'] );
			$read  = is_string( $bytes );
			$whole = $read && 0 !== strpos( $bytes, 'broken' );
			$done  = $this->analyses->finish(
				$request + array(
					'outcome' => array(
						'state'              => $whole ? 'analysed' : 'failed',
						'reason_code'        => $whole ? null : ( $read ? 'invalid_file' : 'read_failed' ),
						'format'             => $read ? 'pdf' : null,
						'size_bytes'         => $read ? strlen( $bytes ) : null,
						'sample_fingerprint' => $read ? md5( 'sample' . $bytes ) : null,
						'full_hash'          => $read ? md5( $bytes ) : null,
						'metadata'           => $whole ? array( 'title' => 'x' ) : null,
					),
				)
			);
			model_assert( 'ok' === $done['state'], 'an analysis ends: ' . $done['reason_code'] );
		}
	}

	/** Make an item of one analysed file that belongs to none. */
	public function add_item(): void {
		$rows = $this->all( "SELECT o.locator_ref FROM wp_free_library_source_objects o INNER JOIN wp_free_library_source_object_analyses a ON a.source_object_id = o.id AND a.observation_revision = o.observation_revision AND a.state = 'analysed' WHERE o.observation_state = 'available' AND NOT EXISTS (SELECT 1 FROM wp_free_library_source_links l WHERE l.source_object_id = o.id) ORDER BY o.id" );
		if ( $rows ) {
			$this->link(
				$rows[ mt_rand( 0, count( $rows ) - 1 ) ]['locator_ref'],
				array(
					'status' => mt_rand( 0, 1 ) ? 'publish' : 'draft',
					'mode'   => mt_rand( 0, 3 ) ? 'in_place' : 'copied',
				)
			);
		}
	}

	/**
	 * Make an item of the analysed file at a locator.
	 *
	 * @param string $locator Path in the folder.
	 * @param array  $item    `status`, `visibility`, `mode`, `format`, `identifier`, `isbn`.
	 * @return int The item's id, which is also its version's.
	 */
	public function link( string $locator, array $item = array() ): int {
		$rows = $this->all( "SELECT o.id, o.observation_revision, o.etag_fingerprint, a.size_bytes, a.sample_fingerprint, a.full_hash FROM wp_free_library_source_objects o INNER JOIN wp_free_library_source_object_analyses a ON a.source_object_id = o.id AND a.observation_revision = o.observation_revision AND a.state = 'analysed' WHERE o.locator_ref = '{$locator}'" );
		model_assert( 1 === count( $rows ), "an analysed file is at {$locator}" );
		$row  = $rows[0];
		$id   = ++$this->created;
		$item += array(
			'status'     => 'draft',
			'visibility' => 'public',
			'mode'       => 'in_place',
			'format'     => 'pdf',
			'isbn'       => '',
		);
		$this->db->exec( "INSERT INTO wp_free_library_items VALUES ({$id}, 'Item {$id}', '{$item['isbn']}', '', '{$item['status']}', '{$item['visibility']}')" );
		$this->db->exec( "INSERT INTO wp_free_library_item_versions VALUES ({$id}, {$id}, '{$item['format']}')" );
		$made = $this->links->create(
			array(
				'item_id'          => $id,
				'item_version_id'  => $id,
				'source_id'        => 1,
				'source_object_id' => $row['id'],
				'link_mode'        => $item['mode'],
				'evidence'         => array(
					'observation_revision' => $row['observation_revision'],
					'size_bytes'           => $row['size_bytes'],
					'etag_fingerprint'     => $row['etag_fingerprint'],
					'sample_fingerprint'   => $row['sample_fingerprint'],
					'full_hash'            => $row['full_hash'],
				),
				'actor'            => 7,
			)
		);
		model_assert( 'ok' === $made['state'], 'a link is made: ' . $made['reason_code'] );
		return $id;
	}

	public function link_count(): int {
		return $this->created;
	}

	/**
	 * The job over this world's folder and stores. A memory reading above 1
	 * ends a slice at its next page.
	 *
	 * @param callable    $enqueue Takes the commands the job enqueues.
	 * @param callable    $memory  Memory use.
	 * @param object|null $links   A link store in place of the real one.
	 */
	public function handler( callable $enqueue, ?callable $memory = null, ?object $links = null ): Free_Library_Source_Reconciliation_Job_Handler {
		return new Free_Library_Source_Reconciliation_Job_Handler(
			source_local_opener( fn(): Free_Library_Source_Roots_Reader => new Free_Library_Source_Roots_Reader( array( 'books' => $this->root ), array( 'abspath' => ABSPATH ) ) ),
			new Model_Registry(),
			$this->store,
			$this->scans,
			$links ?? $this->links,
			$enqueue,
			null,
			$memory ?? static fn(): int => 0,
			1
		);
	}

	/**
	 * Run a reconciliation and the slices it enqueues.
	 *
	 * @param int|null $confirmed Who confirmed.
	 * @param bool     $stopping  Whether slices are cut short, and the last ones perhaps never run.
	 */
	public function reconcile( ?int $confirmed, bool $stopping = false ): void {
		if ( '' === $this->scan ) {
			return;
		}
		$queue   = array( Free_Library_Source_Reconciliation_Job_Handler::build_command( MODEL_SOURCE, 1, $this->scan, $confirmed ) );
		$enqueue = static function ( array $command ) use ( &$queue ): array {
			if ( 'source_reconciliation' === $command['kind'] ) {
				$queue[] = $command;
			}
			return array(
				'state'       => 'ok',
				'reason_code' => 'accepted',
			);
		};
		$handler = $this->handler( $enqueue, static fn(): int => $stopping && mt_rand( 0, 2 ) ? 2 : 0 );
		for ( $slice = 0; $queue; ++$slice ) {
			model_assert( $slice < 200, 'a chain of slices ends' );
			$command = array_shift( $queue );
			if ( $stopping ) {
				// Small pages, so that there is something to stop between.
				$command['payload']['batch_limit'] = 3;
			}
			$result = $handler->handle( array( 'command' => $command ) );
			model_assert( 'complete' === $result['outcome'], 'a slice completes: ' . json_encode( $result ) );
			if ( $stopping && ! mt_rand( 0, 5 ) ) {
				return;
			}
		}
	}

	/** Whether a file is not there, looked at with every permission given back. */
	public function truly_absent( string $locator ): bool {
		$modes = array();
		foreach ( array_keys( $this->closed ) as $path ) {
			if ( is_dir( $path ) ) {
				clearstatcache();
				$modes[ $path ] = fileperms( $path ) & 0777;
				chmod( $path, 0700 );
			}
		}
		clearstatcache();
		$absent = ! is_file( $this->root . '/' . $locator );
		foreach ( $modes as $path => $mode ) {
			chmod( $path, $mode );
		}
		clearstatcache();
		return $absent;
	}

	public function open_folders(): void {
		foreach ( array_keys( $this->closed ) as $path ) {
			if ( is_dir( $path ) ) {
				chmod( $path, 0700 );
			}
		}
		$this->closed = array();
		clearstatcache();
	}
}

<?php
/**
 * A source with a completed scan over the database double, shared by the folder import tests.
 *
 * The test that uses it defines proposal_store_same().
 *
 * @package FreeLibrary
 */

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
			'schema_version'        => 14,
			'target_schema_version' => 14,
			'status'                => 'verified',
			'phase_state'           => 'verified',
			'schema_state'          => 'ready',
			'marker_state'          => 'valid',
			'marker_status'         => 'ready',
			'marker_schema_version' => 14,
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
			},
			// Account 5 is a reader.
			static function ( int $actor ): bool {
				return 5 !== $actor;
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
		$this->db->exec( "INSERT INTO wp_free_library_source_object_analyses (source_object_id, source_id, observation_revision, analyser_version, state, reason_code, attempts, scan_id, format, size_bytes, full_hash, metadata, folder_fingerprint, needs_grouping) VALUES ({$id}, {$with['source']}, 1, " . Free_Library_Source_Object_Analysis_Store::ANALYSER_VERSION . ", '{$with['state']}', {$reason}, 1, 1, '{$with['format']}', {$with['size']}, '{$with['hash']}', {$metadata}, '{$folder}', {$with['flag']})" );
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

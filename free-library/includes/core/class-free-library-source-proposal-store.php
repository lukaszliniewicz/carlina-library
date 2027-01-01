<?php
/**
 * Protected persistence for the proposals a person reviews after a scan.
 *
 * A folder is read as a whole, grouped and matched outside the database, and
 * saved in one transaction. A fingerprint of everything read refuses the save
 * when something moved in between, so no lock is held while works are matched.
 * A folder waits for grouping when its files were analysed anew, or when a
 * matching run finds that its proposals no longer describe them.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/trait-free-library-source-store.php';

if ( ! class_exists( 'Free_Library_Source_Canonical_JSON' ) ) {
	require_once __DIR__ . '/class-free-library-source-canonical-json.php';
}

if ( ! class_exists( 'Free_Library_Source_Object_Analysis_Store', false ) ) {
	require_once __DIR__ . '/class-free-library-source-object-analysis-store.php';
}
if ( ! class_exists( 'Free_Library_Source_Work_Grouper', false ) ) {
	require_once __DIR__ . '/class-free-library-source-work-grouper.php';
}
if ( ! class_exists( 'Free_Library_Source_Work_Payload', false ) ) {
	require_once __DIR__ . '/class-free-library-source-work-payload.php';
}
if ( ! class_exists( 'Free_Library_Own_Works', false ) ) {
	require_once __DIR__ . '/class-free-library-own-works.php';
}
if ( ! class_exists( 'Free_Library_Source_Owners', false ) ) {
	require_once dirname( __DIR__ ) . '/services/class-free-library-source-owners.php';
}

/**
 * Persist the proposals of source folders with the files they are made of.
 *
 * @phpstan-type RawRecord array<array-key,mixed>
 */
final class Free_Library_Source_Proposal_Store {
	use Free_Library_Source_Store;

	const SCHEMA_VERSION        = 1;
	const SOURCE_SCHEMA_VERSION = 14;
	const PAYLOAD_SCHEMA        = 1;
	const MAX_COUNT             = 9007199254740991;
	const MAX_PAGE_SIZE         = 100;
	const FLAG_CHUNK            = 500;
	const MAX_MERGED            = 100;

	/**
	 * How a payload says that its files are ignored. Inside a text the quotes would be escaped.
	 */
	const IGNORED = '"ignored":true';

	/**
	 * Kinds a work may be saved as.
	 */
	const KINDS = array( 'new_work', 'known_work', 'new_version', 'duplicate_file' );

	/**
	 * Keys of a work: the payload without `edits`, and its kind.
	 */
	const WORK_KEYS = array( 'kind', 'schema', 'folder', 'arrangement', 'item_id', 'item_type', 'fields', 'origins', 'file_title', 'files', 'metadata_files', 'cover', 'matches', 'duplicate_of', 'needs_check' );

	/**
	 * List the folders of a completed scan's source that wait for grouping.
	 *
	 * Folders come in the order their files were discovered. The request has
	 * exactly these keys: schema_version, scan_ref, after_id and limit.
	 *
	 * @param array<array-key,mixed> $request Raw request fields, validated by this operation.
	 * @return array<string,mixed>
	 */
	public function folders_to_group( array $request ): array {
		if ( ! self::exact_keys( $request, array( 'schema_version', 'scan_ref', 'after_id', 'limit' ) ) || self::SCHEMA_VERSION !== $request['schema_version'] || ! self::valid_scan_ref( $request['scan_ref'] ) || ( 0 !== $request['after_id'] && ! self::valid_positive_input( $request['after_id'] ) ) || ! is_int( $request['limit'] ) || 1 > $request['limit'] || self::MAX_PAGE_SIZE < $request['limit'] ) {
			return self::failure( 'invalid_request' );
		}
		$failure = $this->schema_ready();
		$tables  = $this->tables();
		if ( null !== $failure || null === $tables ) {
			return $failure ?? self::failure( 'invalid_request' );
		}
		$scan = $this->read_scan( $tables, $request['scan_ref'] );
		if ( isset( $scan['failure'] ) ) {
			return $scan['failure'];
		}
		$rows = $this->rows(
			"SELECT folder_fingerprint, MIN(source_object_id) AS first_object_id FROM {$tables['analyses']} WHERE source_id = %d AND needs_grouping = 1 GROUP BY folder_fingerprint HAVING MIN(source_object_id) > %d ORDER BY MIN(source_object_id) ASC LIMIT %d",
			array( $scan['source_id'], (int) $request['after_id'], $request['limit'] )
		);
		if ( null === $rows ) {
			return self::failure( 'transient_failure', 'unavailable' );
		}
		$folders = array();
		foreach ( $rows as $row ) {
			$first       = self::positive_int( $row['first_object_id'] ?? null );
			$fingerprint = $row['folder_fingerprint'] ?? null;
			if ( null === $first || ! self::valid_fingerprint( $fingerprint ) ) {
				return self::failure( 'malformed_state', 'unavailable' );
			}
			$folders[] = array(
				'folder_fingerprint' => $fingerprint,
				'first_object_id'    => $first,
			);
		}
		return self::success( array( 'folders' => $folders ) );
	}

	/**
	 * Flag the folders of a completed scan's source whose proposals went stale.
	 *
	 * What makes a proposal wrong without a file being analysed is looked for
	 * here, not flagged at each place that could cause it: a file that is gone
	 * or ignored, a book without a proposal, a known work whose item is gone and
	 * a copy whose original is gone.
	 * Flagging twice is harmless, so there is no transaction. The request has
	 * exactly these keys: schema_version and scan_ref.
	 *
	 * @param array<array-key,mixed> $request Raw request fields, validated by this operation.
	 * @return array<string,mixed> With `folders`, the number of stale folders.
	 */
	public function flag_stale_folders( array $request ): array {
		if ( ! self::exact_keys( $request, array( 'schema_version', 'scan_ref' ) ) || self::SCHEMA_VERSION !== $request['schema_version'] || ! self::valid_scan_ref( $request['scan_ref'] ) ) {
			return self::failure( 'invalid_request' );
		}
		$failure = $this->schema_ready();
		$tables  = $this->tables();
		if ( null !== $failure || null === $tables ) {
			return $failure ?? self::failure( 'invalid_request' );
		}
		$scan = $this->read_scan( $tables, $request['scan_ref'] );
		if ( isset( $scan['failure'] ) ) {
			return $scan['failure'];
		}
		$folders = array();
		$twins   = $this->twin_rule( $tables, $scan['source_id'] );
		if ( null === $twins ) {
			return self::failure( 'transient_failure', 'unavailable' );
		}
		foreach ( self::stale_queries( $tables, $scan['source_id'], $twins ) as list( $sql, $args ) ) {
			$rows = $this->rows( $sql, $args );
			if ( null === $rows ) {
				return self::failure( 'transient_failure', 'unavailable' );
			}
			foreach ( $rows as $row ) {
				$fingerprint = $row['folder_fingerprint'] ?? null;
				if ( ! is_string( $fingerprint ) || ! self::valid_fingerprint( $fingerprint ) ) {
					return self::failure( 'malformed_state', 'unavailable' );
				}
				$folders[ $fingerprint ] = $fingerprint;
			}
		}
		// Read first and written by folder, as MySQL cannot read the table it updates.
		foreach ( array_chunk( array_values( $folders ), self::FLAG_CHUNK ) as $chunk ) {
			$placeholders = implode( ', ', array_fill( 0, count( $chunk ), '%s' ) );
			if ( null === $this->write( "UPDATE {$tables['analyses']} SET needs_grouping = 1 WHERE source_id = %d AND folder_fingerprint IN ( {$placeholders} ) AND needs_grouping = 0", array_merge( array( $scan['source_id'] ), $chunk ) ) ) {
				return self::failure( 'transient_failure', 'unavailable' );
			}
		}
		return self::success( array( 'folders' => count( $folders ) ) );
	}

	/**
	 * The statements that find a source's stale folders.
	 *
	 * @param array<string,string> $tables Constructed canonical table mappings.
	 * @param int                  $source_id Source identity.
	 * @param array{0:string,1:string,2:string} $twins Rule for copies.
	 * @return list<array{0:string,1:array<int,int|string>}> Each statement with its values.
	 */
	private static function stale_queries( array $tables, int $source_id, array $twins ): array {
		$version                 = Free_Library_Source_Object_Analysis_Store::ANALYSER_VERSION;
		$formats                 = implode( ', ', array_fill( 0, count( Free_Library_Source_Work_Grouper::BOOK_FORMATS ), '%s' ) );
		list( $joins, $is_twin ) = $twins;
		$proposed                = "FROM {$tables['proposals']} p INNER JOIN {$tables['members']} m ON m.proposal_id = p.id INNER JOIN {$tables['analyses']} a ON a.source_object_id = m.source_object_id";
		// An ignored proposal keeps what was known of its files until a person takes it back.
		$kept    = "INSTR( p.payload, '" . self::IGNORED . "' ) = 0";
		$current = "p.source_id = %d AND p.proposal_state IN ( 'open', 'deferred' ) AND {$kept} AND a.source_id = %d";
		// The original as the payload names it. A quote inside a title is escaped there, so only the key itself matches.
		$tail  = "SUBSTR( p.payload, INSTR( p.payload, '\"duplicate_of\":{' ) )";
		$known = "CAST( SUBSTR( p.payload, INSTR( p.payload, '\"matches\":[{\"item_id\":' ) + 22, 20 ) AS UNSIGNED )";
		$named = "SUBSTR( {$tail}, INSTR( {$tail}, '\"object_uuid\":\"' ) + 15, 36 )";
		return array(
			// A member that is gone or ignored.
			array(
				"SELECT DISTINCT a.folder_fingerprint {$proposed} INNER JOIN {$tables['objects']} o ON o.id = m.source_object_id LEFT JOIN {$tables['ignores']} i ON i.source_id = o.source_id AND i.locator_fingerprint = o.locator_fingerprint WHERE {$current} AND ( o.observation_state <> 'available' OR i.id IS NOT NULL )",
				array( $source_id, $source_id ),
			),
			// A book that is in no proposal and belongs to no item.
			array(
				"SELECT DISTINCT a.folder_fingerprint FROM {$tables['analyses']} a INNER JOIN {$tables['objects']} o ON o.id = a.source_object_id AND o.observation_revision = a.observation_revision WHERE a.source_id = %d AND a.format IN ( {$formats} ) AND a.analyser_version = %d AND a.state <> 'started' AND o.observation_state = 'available' AND NOT EXISTS (SELECT 1 FROM {$tables['ignores']} i WHERE i.source_id = o.source_id AND i.locator_fingerprint = o.locator_fingerprint) AND NOT EXISTS (SELECT 1 FROM {$tables['links']} l INNER JOIN {$tables['versions']} v ON v.id = l.item_version_id WHERE l.source_object_id = o.id AND v.item_id > 0) AND NOT EXISTS (SELECT 1 FROM {$tables['members']} m INNER JOIN {$tables['proposals']} p ON p.id = m.proposal_id WHERE m.source_object_id = o.id AND m.object_role = 'file' AND p.proposal_state <> 'superseded')",
				array_merge( array( $source_id ), Free_Library_Source_Work_Grouper::BOOK_FORMATS, array( $version ) ),
			),
			// A known work whose item is gone. The first match, the best one, decides.
			array(
				"SELECT DISTINCT a.folder_fingerprint {$proposed} WHERE {$current} AND p.proposal_kind = 'known_work' AND NOT EXISTS (SELECT 1 FROM {$tables['items']} i WHERE i.id = {$known})",
				array( $source_id, $source_id ),
			),
			// A copy that no longer has an original.
			array(
				"SELECT DISTINCT a.folder_fingerprint {$proposed} WHERE {$current} AND p.proposal_kind = 'duplicate_file' AND m.object_role = 'file' AND NOT EXISTS (SELECT 1 FROM {$tables['analyses']} b {$joins} WHERE b.full_hash = a.full_hash AND {$is_twin} AND ( v.item_id > 0 OR b.source_object_id < a.source_object_id ))",
				array( $source_id, $source_id ),
			),
			// A copy whose named original is gone or has changed, though another one is left.
			array(
				"SELECT DISTINCT f.folder_fingerprint FROM {$tables['proposals']} p INNER JOIN {$tables['members']} n ON n.proposal_id = p.id INNER JOIN {$tables['analyses']} f ON f.source_object_id = n.source_object_id WHERE p.source_id = %d AND p.proposal_state IN ( 'open', 'deferred' ) AND {$kept} AND f.source_id = %d AND p.proposal_kind = 'duplicate_file' AND NOT EXISTS (SELECT 1 FROM {$tables['members']} m INNER JOIN {$tables['analyses']} a ON a.source_object_id = m.source_object_id INNER JOIN {$tables['analyses']} b ON b.full_hash = a.full_hash {$joins} WHERE m.proposal_id = p.id AND m.object_role = 'file' AND {$is_twin} AND ( v.item_id > 0 OR b.source_object_id < a.source_object_id ) AND t.object_uuid = {$named})",
				array( $source_id, $source_id ),
			),
		);
	}

	/**
	 * When file b has the content of file a and may be named as its original.
	 *
	 * The caller joins b to a on the full hash, and takes b if it belongs to an
	 * item (v.item_id) or is older than a. An ignored file is nobody's original.
	 * Which version of the analyser took the hash makes no difference to it.
	 *
	 * Where accounts keep books of their own, a source knows of no file in the
	 * source of another account, and of no private work of one: two people may
	 * each have the same book, and neither is told of the other's.
	 *
	 * @param array<string,string> $tables    Constructed canonical table mappings.
	 * @param int                  $source_id Source of file a.
	 * @return array{0:string,1:string,2:string}|null Joins that follow b, conditions, and what a version v of a named item has to meet. Null when the sources could not be read.
	 */
	private function twin_rule( array $tables, int $source_id ): ?array {
		$known = '';
		$apart = '';
		if ( Free_Library_Own_Works::are_kept() ) {
			$sources = $this->rows( "SELECT id, source_uuid FROM {$tables['sources']}", array() );
			$owners  = array();
			foreach ( $sources ?? array() as $source ) {
				$owners[ (int) $source['id'] ] = Free_Library_Source_Owners::of( (string) $source['source_uuid'] );
			}
			if ( ! isset( $owners[ $source_id ] ) ) {
				return null;
			}
			$owner  = $owners[ $source_id ];
			$others = array_keys( array_filter( $owners, static fn( int $of ): bool => $of > 0 && $of !== $owner ) );
			$known  = " AND NOT EXISTS (SELECT 1 FROM {$tables['items']} k WHERE k.id = v.item_id AND k.visibility = 'private' AND k.author_id <> {$owner})";
			$apart  = $known . ( $others ? ' AND b.source_id NOT IN ( ' . implode( ', ', $others ) . ' )' : '' );
		}
		return array(
			"INNER JOIN {$tables['objects']} t ON t.id = b.source_object_id AND t.observation_revision = b.observation_revision LEFT JOIN {$tables['ignores']} ti ON ti.source_id = t.source_id AND ti.locator_fingerprint = t.locator_fingerprint LEFT JOIN {$tables['links']} l ON l.source_object_id = t.id LEFT JOIN {$tables['versions']} v ON v.id = l.item_version_id",
			"b.source_object_id <> a.source_object_id AND b.size_bytes = a.size_bytes AND a.size_bytes > 0 AND b.state <> 'started' AND t.observation_state = 'available' AND ti.id IS NULL{$apart}",
			$known,
		);
	}

	/**
	 * Read what grouping one folder needs.
	 *
	 * The request has exactly these keys: schema_version, scan_ref and
	 * folder_fingerprint.
	 *
	 * @param array<array-key,mixed> $request Raw request fields, validated by this operation.
	 * @return array<string,mixed>
	 */
	public function load_folder( array $request ): array {
		if ( ! self::exact_keys( $request, array( 'schema_version', 'scan_ref', 'folder_fingerprint' ) ) || self::SCHEMA_VERSION !== $request['schema_version'] || ! self::valid_scan_ref( $request['scan_ref'] ) || ! self::valid_fingerprint( $request['folder_fingerprint'] ) ) {
			return self::failure( 'invalid_request' );
		}
		$failure = $this->schema_ready();
		$tables  = $this->tables();
		if ( null !== $failure || null === $tables ) {
			return $failure ?? self::failure( 'invalid_request' );
		}
		$scan = $this->read_scan( $tables, $request['scan_ref'] );
		if ( isset( $scan['failure'] ) ) {
			return $scan['failure'];
		}
		$folder = $this->read_folder( $tables, $scan['source_id'], $request['folder_fingerprint'], false );
		if ( isset( $folder['failure'] ) ) {
			return $folder['failure'];
		}
		return self::success( array_intersect_key( $folder, array_flip( array( 'folder', 'token', 'files', 'fixed_groups', 'linked_items' ) ) ) );
	}

	/**
	 * Save the works of one folder, all or none.
	 *
	 * The request has exactly these keys: schema_version, scan_ref,
	 * folder_fingerprint, token (from load_folder) and works. A work is a payload
	 * without `edits`, with its `kind`. Accepted and applied proposals are never
	 * written, and nothing is while the folder has files waiting for analysis.
	 *
	 * @param array<array-key,mixed> $request Raw request fields, validated by this operation.
	 * @return array<string,mixed>
	 */
	public function save_folder( array $request ): array {
		if ( ! self::exact_keys( $request, array( 'schema_version', 'scan_ref', 'folder_fingerprint', 'token', 'works' ) ) || self::SCHEMA_VERSION !== $request['schema_version'] || ! self::valid_scan_ref( $request['scan_ref'] ) || ! self::valid_fingerprint( $request['folder_fingerprint'] ) || ! self::valid_fingerprint( $request['token'] ) || ! self::valid_works( $request['works'] ) ) {
			return self::failure( 'invalid_request' );
		}
		$timestamp = $this->now();
		if ( null === $timestamp ) {
			return self::failure( 'invalid_request' );
		}
		$failure = $this->schema_ready();
		$tables  = $this->tables();
		if ( null !== $failure || null === $tables ) {
			return $failure ?? self::failure( 'invalid_request' );
		}
		if ( $this->rollback_unconfirmed ) {
			return self::failure( 'rollback_unconfirmed', 'unavailable' );
		}
		// Names the source whose rows to lock; checked again under the lock.
		$scan = $this->read_scan( $tables, $request['scan_ref'] );
		if ( isset( $scan['failure'] ) ) {
			return $scan['failure'];
		}
		if ( ! $this->begin_transaction() ) {
			return self::failure( 'transient_failure', 'unavailable' );
		}
		try {
			$counts = $this->write_folder( $tables, $scan['source_id'], $request, $timestamp );
			if ( isset( $counts['failure'] ) ) {
				return $this->abort( $counts['failure']['reason_code'], $counts['failure']['state'] );
			}
			if ( ! $this->commit() ) {
				return $this->rollback_unconfirmed ? self::failure( 'rollback_unconfirmed', 'unavailable' ) : self::failure( 'transient_failure', 'unavailable' );
			}
			return self::success( array( 'counts' => $counts ) );
		} catch ( Throwable $exception ) {
			return $this->abort( 'transient_failure', 'unavailable' );
		}
	}

	/**
	 * Save a person's arrangement of open proposals: `merge` makes one of several
	 * of a folder, `split` one of each book file of one.
	 *
	 * The oldest proposal goes on, with its edits, and what was edited only in a
	 * proposal it takes in is kept too. The works are made by the
	 * grouper and matched as a scan makes them, and are `manual`, so that later
	 * scans leave them so. The request has exactly these keys: schema_version,
	 * action, actor and rows, each with proposal_id and the revision the person saw.
	 *
	 * @param array<array-key,mixed> $request Raw request fields, validated by this operation.
	 * @param object                 $matcher Catalogue work matcher.
	 * @param callable|null          $enrich  Given the source id and works, fills them from lookups, or null when it cannot.
	 * @return array<string,mixed> With `proposal_ids`, the proposals that came out.
	 */
	public function arrange( array $request, object $matcher, ?callable $enrich = null ): array {
		if ( ! self::exact_keys( $request, array( 'schema_version', 'action', 'actor', 'rows' ) ) || self::SCHEMA_VERSION !== $request['schema_version'] || ! in_array( $request['action'], array( 'merge', 'split' ), true ) || ! is_array( $request['rows'] ) || count( $request['rows'] ) > self::MAX_MERGED || ! self::valid_positive_input( $request['actor'] ) ) {
			return self::failure( 'invalid_request' );
		}
		if ( ! $this->may( (int) $request['actor'] ) ) {
			return self::failure( 'forbidden' );
		}
		$revisions = array();
		foreach ( $request['rows'] as $row ) {
			if ( ! is_array( $row ) || ! self::exact_keys( $row, array( 'proposal_id', 'revision' ) ) || ! self::valid_uuid( $row['proposal_id'] ) || ! self::valid_positive_input( $row['revision'] ) ) {
				return self::failure( 'invalid_request' );
			}
			$revisions[ $row['proposal_id'] ] = (int) $row['revision'];
		}
		if ( count( $revisions ) !== count( $request['rows'] ) || ( 'split' === $request['action'] ? 1 !== count( $revisions ) : count( $revisions ) < 2 ) ) {
			return self::failure( 'invalid_request' );
		}
		$timestamp = $this->now();
		if ( null === $timestamp ) {
			return self::failure( 'invalid_request' );
		}
		$failure = $this->schema_ready();
		$tables  = $this->tables();
		if ( null !== $failure || null === $tables ) {
			return $failure ?? self::failure( 'invalid_request' );
		}
		// Names the folder to lock. Read before the transaction, so that the locking read is its first.
		$placeholders = implode( ', ', array_fill( 0, count( $revisions ), '%s' ) );
		$found        = $this->rows( "SELECT id, proposal_uuid, source_id, payload, first_scan_id, last_scan_id FROM {$tables['proposals']} WHERE proposal_uuid IN ( {$placeholders} ) ORDER BY id ASC", array_keys( $revisions ) );
		if ( null === $found ) {
			return self::failure( 'transient_failure', 'unavailable' );
		}
		if ( count( $found ) !== count( $revisions ) ) {
			return self::failure( 'not_found' );
		}
		$places = array();
		foreach ( $found as $row ) {
			// A work of a catalogue file has no files to merge or split.
			if ( 0 === (int) $row['first_scan_id'] ) {
				return self::failure( 'not_possible', 'conflict' );
			}
			$payload = json_decode( (string) $row['payload'], true );
			$places[ $row['source_id'] . '/' . hash( 'sha256', (string) ( $payload['folder'] ?? '' ) ) ] = true;
		}
		if ( count( $places ) > 1 ) {
			return self::failure( 'not_possible', 'conflict' );
		}
		list( $source_id, $fingerprint ) = explode( '/', (string) array_key_first( $places ) );
		if ( ! $this->begin_transaction() ) {
			return self::failure( 'transient_failure', 'unavailable' );
		}
		try {
			$result = $this->write_arrangement( $tables, (int) $source_id, $fingerprint, $request['action'], $found, $revisions, $matcher, $timestamp, $enrich );
			if ( isset( $result['failure'] ) ) {
				return $this->abort( $result['failure']['reason_code'], $result['failure']['state'] );
			}
			if ( ! $this->commit() ) {
				return $this->rollback_unconfirmed ? self::failure( 'rollback_unconfirmed', 'unavailable' ) : self::failure( 'transient_failure', 'unavailable' );
			}
			return self::success( $result );
		} catch ( Throwable $exception ) {
			return $this->abort( 'transient_failure', 'unavailable' );
		}
	}

	/**
	 * Do the writes of arrange inside its transaction.
	 *
	 * @param array<string,string> $tables Constructed canonical table mappings.
	 * @param int                  $source_id Source identity.
	 * @param string               $fingerprint Folder fingerprint.
	 * @param string               $action merge or split.
	 * @param array<int,RawRecord> $found The proposals, oldest first.
	 * @param array<string,int>    $revisions Revision the person saw, by proposal uuid.
	 * @param object               $matcher Catalogue work matcher.
	 * @param string               $timestamp Write time.
	 * @param callable|null        $enrich Fills works from lookups.
	 * @return array<string,mixed> With `proposal_ids`, or `failure` to abort.
	 */
	private function write_arrangement( array $tables, int $source_id, string $fingerprint, string $action, array $found, array $revisions, object $matcher, string $timestamp, ?callable $enrich ): array {
		$unavailable = array( 'failure' => self::failure( 'transient_failure', 'unavailable' ) );
		$folder      = $this->read_folder( $tables, $source_id, $fingerprint, true );
		if ( isset( $folder['failure'] ) ) {
			return $folder;
		}
		$uuids   = array_flip( $folder['object_ids'] );
		$members = array();
		$edits   = array();
		foreach ( $found as $row ) {
			$proposal = $folder['proposals'][ (int) $row['id'] ] ?? null;
			if ( null === $proposal || 'open' !== $proposal['state'] || $revisions[ $row['proposal_uuid'] ] !== $proposal['revision'] ) {
				return array( 'failure' => self::failure( 'state_conflict', 'conflict' ) );
			}
			// The item a new version belongs to comes from a linked file, which no arrangement holds.
			if ( 'new_version' === $proposal['kind'] ) {
				return array( 'failure' => self::failure( 'not_possible', 'conflict' ) );
			}
			if ( array_diff( $proposal['files'], array_keys( $uuids ) ) ) {
				return array( 'failure' => self::failure( 'folder_changed', 'conflict' ) );
			}
			$edits += $proposal['edits'];
			foreach ( $proposal['files'] as $object_id ) {
				$members[] = $uuids[ $object_id ];
			}
		}
		$keeper = (int) $found[0]['id'];
		if ( 'split' === $action && count( $members ) < 2 ) {
			return array( 'failure' => self::failure( 'not_possible', 'conflict' ) );
		}
		if ( 'split' === $action ) {
			// The files stand in the order the payload lists them, which decides which one goes on.
			$listed  = json_decode( (string) $found[0]['payload'], true );
			$members = array_values( array_intersect( array_column( $listed['files'] ?? array(), 'object_uuid' ), $members ) );
		}
		$wanted = 'merge' === $action ? array( $members ) : self::apart( $members, $folder['files'] );
		$groups = array_filter(
			$folder['fixed_groups'],
			static function ( array $group ) use ( $members ): bool {
				return ! array_intersect( $group, $members );
			}
		);
		$works  = array();
		foreach ( Free_Library_Source_Work_Grouper::group( $folder['files'], array_merge( $groups, $wanted ), $folder['linked_items'], $folder['folder'] ) as $work ) {
			foreach ( $wanted as $index => $group ) {
				if ( array_intersect( array_column( $work['files'], 'object_uuid' ), $group ) ) {
					$works[ $index ] = $work;
				}
			}
		}
		ksort( $works );
		if ( count( $works ) !== count( $wanted ) ) {
			return $unavailable;
		}
		if ( null !== $enrich ) {
			$works = $enrich( $source_id, array_values( $works ) );
			if ( ! is_array( $works ) ) {
				return $unavailable;
			}
		}
		$owner = null;
		if ( Free_Library_Own_Works::are_kept() ) {
			$source = $this->row( "SELECT source_uuid FROM {$tables['sources']} WHERE id = %d LIMIT 1", array( $source_id ) );
			if ( ! is_array( $source ) ) {
				return $unavailable;
			}
			$owner = Free_Library_Source_Owners::of( (string) $source['source_uuid'] );
		}
		$matches = array();
		foreach ( array_chunk( $works, Free_Library_Catalogue_Work_Matcher::MAX_WORKS ) as $chunk ) {
			$matched = $matcher->match( $chunk, $owner );
			if ( ! is_array( $matched ) ) {
				return $unavailable;
			}
			$matches = array_merge( $matches, $matched );
		}

		$files = array_column( $folder['files'], null, 'object_uuid' );
		$ids   = array();
		foreach ( array_values( $works ) as $index => $work ) {
			$payload = Free_Library_Source_Work_Payload::build( $folder['folder'], $files, $work, $matches[ $index ] );
			$encoded = Free_Library_Source_Work_Payload::encode( $payload, 0 === $index ? $edits : array() );
			$objects = self::work_objects( $payload, $folder['object_ids'] );
			if ( 'accepted' !== $encoded['state'] || null === $objects ) {
				return $unavailable;
			}
			if ( 0 !== $index ) {
				$uuid = $this->insert_proposal( $tables, $source_id, $payload['kind'], $encoded, $objects, array( (int) $found[0]['first_scan_id'], (int) $found[0]['last_scan_id'] ), $timestamp );
				if ( null === $uuid ) {
					return $unavailable;
				}
				$ids[] = $uuid;
				continue;
			}
			if ( 1 !== $this->write(
				"UPDATE {$tables['proposals']} SET proposal_kind = %s, revision = revision + 1, payload = %s, payload_fingerprint = %s, updated_at = %s WHERE id = %d",
				array( $payload['kind'], $encoded['payload'], $encoded['fingerprint'], $timestamp, $keeper )
			) || null === $this->write( "DELETE FROM {$tables['members']} WHERE proposal_id = %d", array( $keeper ) ) || ! $this->write_objects( $tables, $keeper, $objects, $timestamp ) ) {
				return $unavailable;
			}
			$ids[] = $found[0]['proposal_uuid'];
		}
		foreach ( array_slice( $found, 1 ) as $row ) {
			if ( 1 !== $this->write( "UPDATE {$tables['proposals']} SET proposal_state = 'superseded', revision = revision + 1, updated_at = %s WHERE id = %d", array( $timestamp, (int) $row['id'] ) ) ) {
				return $unavailable;
			}
		}
		return array( 'proposal_ids' => $ids );
	}

	/**
	 * The files of a work taken apart: each e-book by itself and the recording as
	 * one, or each file of a work that is nothing but one recording.
	 *
	 * @param list<string>              $members Object uuids in the order the payload lists them.
	 * @param list<array<string,mixed>> $files   Files of the folder.
	 * @return list<non-empty-list<string>>
	 */
	private static function apart( array $members, array $files ): array {
		$files      = array_column( $files, null, 'object_uuid' );
		$recordings = array();
		$texts      = array();
		foreach ( $members as $uuid ) {
			if ( isset( $files[ $uuid ] ) && Free_Library_Source_Recording_Grouper::is_recording( $files[ $uuid ] ) ) {
				$recordings[ $files[ $uuid ]['format'] ][] = $uuid;
			} else {
				$texts[] = array( $uuid );
			}
		}
		$parts = array_merge( $texts, array_values( $recordings ) );
		return count( $parts ) > 1 ? $parts : array_chunk( $members, 1 );
	}

	/**
	 * Add an open proposal with its files.
	 *
	 * @param array<string,string> $tables Constructed canonical table mappings.
	 * @param int                  $source_id Source identity.
	 * @param string               $kind Kind.
	 * @param array<string,string> $encoded Encoded payload.
	 * @param array<int,string>    $objects Role by object id.
	 * @param array{0:int,1:int}   $scans First and last scan.
	 * @param string               $timestamp Write time.
	 * @return string|null Its uuid, or null when a write failed.
	 */
	private function insert_proposal( array $tables, int $source_id, string $kind, array $encoded, array $objects, array $scans, string $timestamp ): ?string {
		$uuid = self::uuid();
		if ( 1 !== $this->write(
			"INSERT INTO {$tables['proposals']} (proposal_uuid, source_id, proposal_kind, proposal_state, revision, payload, payload_fingerprint, first_scan_id, last_scan_id, created_at, updated_at) VALUES (%s, %d, %s, 'open', 1, %s, %s, %d, %d, %s, %s)",
			array( $uuid, $source_id, $kind, $encoded['payload'], $encoded['fingerprint'], $scans[0], $scans[1], $timestamp, $timestamp )
		) ) {
			return null;
		}
		$row = $this->row( "SELECT id FROM {$tables['proposals']} WHERE proposal_uuid = %s LIMIT 1", array( $uuid ) );
		$id  = is_array( $row ) ? self::positive_int( $row['id'] ?? null ) : null;
		return null !== $id && $this->write_objects( $tables, $id, $objects, $timestamp ) ? $uuid : null;
	}

	/**
	 * Count one source's open and deferred proposals and its folders still waiting.
	 *
	 * The request has exactly these keys: schema_version and source_uuid.
	 *
	 * @param array<array-key,mixed> $request Raw request fields, validated by this operation.
	 * @return array<string,mixed>
	 */
	public function counts( array $request ): array {
		if ( ! self::exact_keys( $request, array( 'schema_version', 'source_uuid' ) ) || self::SCHEMA_VERSION !== $request['schema_version'] || ! self::valid_uuid( $request['source_uuid'] ) ) {
			return self::failure( 'invalid_request' );
		}
		$failure = $this->schema_ready();
		$tables  = $this->tables();
		if ( null !== $failure || null === $tables ) {
			return $failure ?? self::failure( 'invalid_request' );
		}
		$source = $this->row( "SELECT id FROM {$tables['sources']} WHERE source_uuid = %s LIMIT 1", array( $request['source_uuid'] ) );
		if ( null === $source ) {
			return self::failure( 'not_found' );
		}
		$source_id = is_array( $source ) ? self::positive_int( $source['id'] ?? null ) : null;
		if ( null === $source_id ) {
			return self::failure( 'transient_failure', 'unavailable' );
		}
		$other        = Free_Library_Source_Work_Payload::other_format_condition( 'payload' );
		$open         = "COALESCE(SUM(CASE WHEN proposal_state = 'open' AND proposal_kind = %s THEN 1 ELSE 0 END), 0)";
		$takeable     = "COALESCE(SUM(CASE WHEN proposal_state = 'open' AND proposal_kind = %s AND NOT ( {$other} ) THEN 1 ELSE 0 END), 0)";
		$other_format = "COALESCE(SUM(CASE WHEN proposal_state = 'open' AND proposal_kind IN ( 'new_work', 'new_version' ) AND ( {$other} ) THEN 1 ELSE 0 END), 0)";
		$row          = $this->row(
			"SELECT {$takeable} AS new_work, {$open} AS known_work, {$takeable} AS new_version, {$open} AS duplicate_file, {$other_format} AS other_format, COALESCE(SUM(CASE WHEN proposal_state = 'deferred' THEN 1 ELSE 0 END), 0) AS deferred, COALESCE(SUM(CASE WHEN proposal_state = 'accepted' THEN 1 ELSE 0 END), 0) AS accepted, COALESCE(SUM(CASE WHEN proposal_state = 'applied' THEN 1 ELSE 0 END), 0) AS applied, (SELECT COUNT(*) FROM {$tables['reservations']} r INNER JOIN {$tables['proposals']} t ON t.id = r.proposal_id WHERE t.source_id = %d AND r.reservation_state = 'withdrawing') AS withdrawing, (SELECT COUNT(DISTINCT folder_fingerprint) FROM {$tables['analyses']} WHERE source_id = %d AND needs_grouping = 1) AS folders_waiting FROM {$tables['proposals']} WHERE source_id = %d",
			array_merge( self::KINDS, array( $source_id, $source_id, $source_id ) )
		);
		$counts = array();
		foreach ( array_merge( self::KINDS, array( 'other_format', 'deferred', 'accepted', 'applied', 'withdrawing', 'folders_waiting' ) ) as $key ) {
			$count = is_array( $row ) ? self::count_int( $row[ $key ] ?? null ) : null;
			if ( null === $count ) {
				return self::failure( 'transient_failure', 'unavailable' );
			}
			$counts[ $key ] = $count;
		}
		return self::success( array( 'counts' => $counts ) );
	}

	/**
	 * Read a folder's files and everything that decides how they may be grouped.
	 *
	 * @param array<string,string> $tables Constructed canonical table mappings.
	 * @param int                  $source_id Source identity.
	 * @param string               $fingerprint Folder fingerprint.
	 * @param bool                 $for_update Whether to lock the folder's rows and proposals.
	 * @return array<string,mixed> With `failure`, or the loaded folder.
	 */
	private function read_folder( array $tables, int $source_id, string $fingerprint, bool $for_update ): array {
		$lock    = $for_update ? ' FOR UPDATE' : '';
		$folder  = array( $source_id, $fingerprint );
		$objects = "SELECT a.source_object_id FROM {$tables['analyses']} a WHERE a.source_id = %d AND a.folder_fingerprint = %s";
		$members = "SELECT m.proposal_id FROM {$tables['members']} m INNER JOIN {$tables['analyses']} a ON a.source_object_id = m.source_object_id WHERE a.source_id = %d AND a.folder_fingerprint = %s";
		// The locking read comes first, so that the reads after it see what was committed before the lock.
		$rows = $this->rows(
			"SELECT o.id, o.object_uuid, o.locator_ref, o.observation_state, o.observation_revision, o.size_bytes AS observed_size_bytes, a.observation_revision AS analysed_revision, a.analyser_version, a.state, a.reason_code, a.format, a.size_bytes, a.full_hash, a.metadata, a.metadata_fingerprint, i.id AS ignore_id FROM {$tables['analyses']} a INNER JOIN {$tables['objects']} o ON o.id = a.source_object_id LEFT JOIN {$tables['ignores']} i ON i.source_id = o.source_id AND i.locator_fingerprint = o.locator_fingerprint WHERE a.source_id = %d AND a.folder_fingerprint = %s ORDER BY o.id ASC{$lock}",
			$folder
		);
		if ( null === $rows ) {
			return array( 'failure' => self::failure( 'transient_failure', 'unavailable' ) );
		}
		if ( array() === $rows ) {
			return array( 'failure' => self::failure( 'not_found' ) );
		}
		$proposals = $this->rows( "SELECT id, proposal_state, proposal_kind, revision, payload, payload_fingerprint FROM {$tables['proposals']} WHERE proposal_state <> 'superseded' AND id IN ( {$members} ) ORDER BY id ASC{$lock}", $folder );
		$files     = $this->rows( "SELECT po.proposal_id, po.source_object_id, po.object_role, o.object_uuid, (SELECT MIN(v.item_id) FROM {$tables['links']} l INNER JOIN {$tables['versions']} v ON v.id = l.item_version_id WHERE l.source_object_id = po.source_object_id AND v.item_id > 0) AS item_id FROM {$tables['members']} po INNER JOIN {$tables['proposals']} p ON p.id = po.proposal_id INNER JOIN {$tables['objects']} o ON o.id = po.source_object_id WHERE p.proposal_state <> 'superseded' AND po.proposal_id IN ( {$members} ) ORDER BY po.proposal_id ASC, po.source_object_id ASC", $folder );
		// Every link state still ties the file to its item: held and missing links await a person or a scan.
		$links = $this->rows( "SELECT l.source_object_id, MIN(v.item_id) AS item_id FROM {$tables['links']} l INNER JOIN {$tables['versions']} v ON v.id = l.item_version_id WHERE v.item_id > 0 AND l.source_object_id IN ( {$objects} ) GROUP BY l.source_object_id ORDER BY l.source_object_id ASC", $folder );
		// One row per file that has a twin: the linked one if any, else an older one.
		$twins = $this->twin_rule( $tables, $source_id );
		if ( null === $twins ) {
			return array( 'failure' => self::failure( 'transient_failure', 'unavailable' ) );
		}
		list( $joins, $is_twin, $known ) = $twins;
		$duplicates                      = $this->rows(
			"SELECT d.object_id, o.object_uuid, (SELECT MIN(v.item_id) FROM {$tables['links']} l INNER JOIN {$tables['versions']} v ON v.id = l.item_version_id WHERE l.source_object_id = o.id AND v.item_id > 0{$known}) AS item_id FROM (SELECT a.source_object_id AS object_id, COALESCE(MIN(CASE WHEN v.item_id > 0 THEN b.source_object_id END), MIN(CASE WHEN b.source_object_id < a.source_object_id THEN b.source_object_id END)) AS twin_id FROM {$tables['analyses']} a INNER JOIN {$tables['analyses']} b ON b.full_hash = a.full_hash {$joins} WHERE a.source_id = %d AND a.folder_fingerprint = %s AND {$is_twin} GROUP BY a.source_object_id) d INNER JOIN {$tables['objects']} o ON o.id = d.twin_id ORDER BY d.object_id ASC",
			array( $source_id, $fingerprint )
		);
		if ( null === $proposals || null === $files || null === $links || null === $duplicates ) {
			return array( 'failure' => self::failure( 'transient_failure', 'unavailable' ) );
		}
		$view = self::view( $fingerprint, $rows, $proposals, $files, $links, $duplicates );
		if ( null === $view ) {
			return array( 'failure' => self::failure( 'malformed_state', 'unavailable' ) );
		}
		// A newer scan is at work: grouping without its files would drop them from their proposals.
		if ( $view['waiting'] ) {
			return array( 'failure' => self::failure( 'folder_waiting', 'conflict' ) );
		}
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Only hashed, never unserialised.
		$view['token'] = hash( 'sha256', serialize( array( $rows, $proposals, $files, $links, $duplicates ) ) );
		return $view;
	}

	/**
	 * Arrange the rows of one folder for the grouper and for saving.
	 *
	 * @param string               $fingerprint Folder fingerprint.
	 * @param array<int,RawRecord> $rows Objects of the folder with their analyses.
	 * @param array<int,RawRecord> $proposals Proposals that have an object in the folder.
	 * @param array<int,RawRecord> $members Objects of those proposals.
	 * @param array<int,RawRecord> $links Item of each linked object.
	 * @param array<int,RawRecord> $duplicates Twin of each object that has one.
	 * @return array<string,mixed>|null Null when a stored value cannot be admitted.
	 */
	private static function view( string $fingerprint, array $rows, array $proposals, array $members, array $links, array $duplicates ): ?array {
		$in_folder = array();
		$uuids     = array();
		foreach ( $rows as $row ) {
			$id = self::positive_int( $row['id'] ?? null );
			if ( null === $id || ! self::valid_uuid( $row['object_uuid'] ?? null ) || ! is_string( $row['locator_ref'] ?? null ) ) {
				return null;
			}
			$in_folder[ $id ] = true;
			$uuids[ $id ]     = $row['object_uuid'];
		}

		$member_files = array();
		$member_items = array();
		foreach ( $members as $member ) {
			if ( 'file' === $member['object_role'] ) {
				$member_files[ (int) $member['proposal_id'] ][ (int) $member['source_object_id'] ] = $member['object_uuid'];
				if ( null !== $member['item_id'] ) {
					$member_items[ (int) $member['proposal_id'] ][ (int) $member['item_id'] ] = true;
				}
			}
		}
		$decided      = array();
		$left_out     = array();
		$fixed_groups = array();
		$mutable      = array();
		foreach ( $proposals as $proposal ) {
			$id       = self::positive_int( $proposal['id'] ?? null );
			$revision = self::positive_int( $proposal['revision'] ?? null );
			$payload  = json_decode( (string) ( $proposal['payload'] ?? '' ), true );
			if ( null === $id || null === $revision || ! is_array( $payload ) ) {
				return null;
			}
			$files = $member_files[ $id ] ?? array();
			if ( in_array( $proposal['proposal_state'], array( 'accepted', 'applied' ), true ) ) {
				$decided += $files;
				foreach ( $payload['files'] ?? array() as $file ) {
					if ( Free_Library_Source_Recording_Grouper::is_recording( $file ) && null === ( $file['seconds'] ?? null ) ) {
						// Of its item, also when the other files lie in another folder by now.
						$items                            = $member_items[ $id ] ?? array();
						$left_out[ $file['object_uuid'] ] = 1 === count( $items ) ? array_key_first( $items ) : 0;
					}
				}
				continue;
			}
			// No scan writes an ignored proposal.
			if ( true === ( $payload['ignored'] ?? null ) ) {
				continue;
			}
			if ( 'manual' === ( $payload['arrangement'] ?? null ) && $files ) {
				$fixed_groups[] = array_values( $files );
			}
			if ( array_intersect_key( $files, $in_folder ) ) {
				$mutable[ $id ] = array(
					'state'       => $proposal['proposal_state'],
					'kind'        => $proposal['proposal_kind'],
					'revision'    => $revision,
					'fingerprint' => $proposal['payload_fingerprint'],
					'edits'       => is_array( $payload['edits'] ?? null ) ? $payload['edits'] : array(),
					'files'       => array_keys( $files ),
				);
			}
		}

		$linked_items = array();
		foreach ( $links as $link ) {
			$id   = self::positive_int( $link['source_object_id'] ?? null );
			$item = self::positive_int( $link['item_id'] ?? null );
			if ( null === $id || null === $item || ! isset( $uuids[ $id ] ) ) {
				return null;
			}
			$linked_items[ $uuids[ $id ] ] = $item;
		}

		$twins = array();
		foreach ( $duplicates as $duplicate ) {
			$item = null === $duplicate['item_id'] ? null : self::positive_int( $duplicate['item_id'] );
			if ( ! self::valid_uuid( $duplicate['object_uuid'] ?? null ) ) {
				return null;
			}
			$twins[ (int) $duplicate['object_id'] ] = array(
				'object_uuid' => $duplicate['object_uuid'],
				'item_id'     => $item,
			);
		}

		$folder  = '';
		$files   = array();
		$ids     = array();
		$waiting = false;
		foreach ( $rows as $row ) {
			$id     = (int) $row['id'];
			$slash  = strrpos( $row['locator_ref'], '/' );
			$parent = false === $slash ? '' : substr( $row['locator_ref'], 0, $slash );
			// A moved object keeps its old folder until it is analysed again, so only a matching path names this one.
			if ( hash( 'sha256', $parent ) === $fingerprint ) {
				$folder = $parent;
			}
			$metadata = null === $row['metadata'] ? null : json_decode( (string) $row['metadata'], true );
			// A recording that was left out because nobody could tell its length is offered again when somebody can.
			$again = isset( $left_out[ $row['object_uuid'] ], $metadata['duration'] );
			// A file that an item has already stays, so that one which comes later is known to belong there.
			if ( 'available' !== $row['observation_state'] || null !== $row['ignore_id'] || ( isset( $decided[ $id ] ) && ! $again && ! isset( $linked_items[ $row['object_uuid'] ] ) ) ) {
				continue;
			}
			if ( (string) $row['observation_revision'] !== (string) $row['analysed_revision'] || Free_Library_Source_Object_Analysis_Store::ANALYSER_VERSION !== (int) $row['analyser_version'] || 'started' === $row['state'] ) {
				$waiting = true;
				continue;
			}
			$size = $row['size_bytes'] ?? $row['observed_size_bytes'];
			if ( null !== $row['metadata'] && ! is_array( $metadata ) ) {
				return null;
			}
			$ids[ $row['object_uuid'] ] = $id;
			$files[]                    = array(
				'object_id'    => $id,
				'object_uuid'  => $row['object_uuid'],
				'name'         => false === $slash ? $row['locator_ref'] : substr( $row['locator_ref'], $slash + 1 ),
				'state'        => $row['state'],
				'reason_code'  => $row['reason_code'],
				'format'       => $row['format'],
				'size_bytes'   => null === $size ? null : self::count_int( $size ),
				'metadata'     => $metadata,
				// A linked file is the original: calling it a copy too would make two files each other's duplicate.
				'duplicate_of' => isset( $linked_items[ $row['object_uuid'] ] ) ? null : ( $twins[ $id ] ?? null ),
			) + ( $again && $left_out[ $row['object_uuid'] ] > 0 ? array( 'belongs_to' => $left_out[ $row['object_uuid'] ] ) : array() );
		}

		return array(
			'folder'       => $folder,
			'files'        => $files,
			'fixed_groups' => $fixed_groups,
			'linked_items' => $linked_items,
			'object_ids'   => $ids,
			'proposals'    => $mutable,
			'waiting'      => $waiting,
		);
	}

	/**
	 * Do the writes of save_folder inside its transaction.
	 *
	 * @param array<string,string>   $tables Constructed canonical table mappings.
	 * @param int                    $source_id Source identity.
	 * @param array<array-key,mixed> $request Admitted request.
	 * @param string                 $timestamp Write time.
	 * @return array<string,mixed> Counts, or an array with `failure` to abort.
	 */
	private function write_folder( array $tables, int $source_id, array $request, string $timestamp ): array {
		$unavailable = array( 'failure' => self::failure( 'transient_failure', 'unavailable' ) );
		$folder      = $this->read_folder( $tables, $source_id, $request['folder_fingerprint'], true );
		if ( isset( $folder['failure'] ) ) {
			return $folder;
		}
		$scan = $this->read_scan( $tables, $request['scan_ref'] );
		if ( isset( $scan['failure'] ) ) {
			return $scan;
		}
		if ( $folder['token'] !== $request['token'] ) {
			return array( 'failure' => self::failure( 'folder_changed', 'conflict' ) );
		}

		// Every object a work names must be one that was loaded, and a file belongs to one work.
		$works = array();
		$taken = array();
		foreach ( $request['works'] as $work ) {
			$objects = self::work_objects( $work, $folder['object_ids'] );
			if ( null === $objects || $work['folder'] !== $folder['folder'] ) {
				return array( 'failure' => self::failure( 'invalid_request' ) );
			}
			$file_ids = array_keys( $objects, 'file', true );
			if ( array_intersect( $file_ids, $taken ) ) {
				return array( 'failure' => self::failure( 'invalid_request' ) );
			}
			$taken   = array_merge( $taken, $file_ids );
			$works[] = array(
				'work'    => $work,
				'objects' => $objects,
				'files'   => $file_ids,
			);
		}

		$matched = self::match_proposals( $works, $folder['proposals'] );
		$counts  = array(
			'created'    => 0,
			'updated'    => 0,
			'unchanged'  => 0,
			'superseded' => 0,
		);
		foreach ( $works as $index => $entry ) {
			$id       = $matched[ $index ] ?? null;
			$proposal = null === $id ? null : $folder['proposals'][ $id ];
			$encoded  = Free_Library_Source_Work_Payload::encode( $entry['work'], null === $proposal ? array() : $proposal['edits'] );
			if ( 'accepted' !== $encoded['state'] ) {
				return array( 'failure' => self::failure( 'payload_too_large' === $encoded['reason'] ? 'payload_too_large' : 'invalid_request' ) );
			}
			$kind = $entry['work']['kind'];
			if ( null === $proposal ) {
				if ( null === $this->insert_proposal( $tables, $source_id, $kind, $encoded, $entry['objects'], array( $scan['id'], $scan['id'] ), $timestamp ) ) {
					return $unavailable;
				}
				++$counts['created'];
				continue;
			}
			if ( $encoded['fingerprint'] === $proposal['fingerprint'] && $kind === $proposal['kind'] ) {
				++$counts['unchanged'];
				continue;
			}
			$before = $proposal['files'];
			$after  = $entry['files'];
			sort( $before );
			sort( $after );
			$state = 'deferred' === $proposal['state'] && $before !== $after ? 'open' : $proposal['state'];
			if ( 1 !== $this->write(
				"UPDATE {$tables['proposals']} SET proposal_kind = %s, proposal_state = %s, revision = revision + 1, payload = %s, payload_fingerprint = %s, last_scan_id = %d, updated_at = %s WHERE id = %d AND revision = %d AND proposal_state = %s",
				array( $kind, $state, $encoded['payload'], $encoded['fingerprint'], $scan['id'], $timestamp, $id, $proposal['revision'], $proposal['state'] )
			) ) {
				return array( 'failure' => self::failure( 'state_conflict', 'conflict' ) );
			}
			if ( null === $this->write( "DELETE FROM {$tables['members']} WHERE proposal_id = %d", array( $id ) ) || ! $this->write_objects( $tables, $id, $entry['objects'], $timestamp ) ) {
				return $unavailable;
			}
			++$counts['updated'];
		}

		foreach ( array_diff_key( $folder['proposals'], array_flip( $matched ) ) as $id => $proposal ) {
			if ( 1 !== $this->write(
				"UPDATE {$tables['proposals']} SET proposal_state = 'superseded', revision = revision + 1, last_scan_id = %d, updated_at = %s WHERE id = %d AND revision = %d AND proposal_state = %s",
				array( $scan['id'], $timestamp, $id, $proposal['revision'], $proposal['state'] )
			) ) {
				return array( 'failure' => self::failure( 'state_conflict', 'conflict' ) );
			}
			++$counts['superseded'];
		}

		if ( null === $this->write( "UPDATE {$tables['analyses']} SET needs_grouping = 0 WHERE source_id = %d AND folder_fingerprint = %s AND needs_grouping = 1", array( $source_id, $request['folder_fingerprint'] ) ) ) {
			return $unavailable;
		}
		return $counts;
	}

	/**
	 * Pair works with the proposals they continue: most shared files first, then the oldest proposal.
	 *
	 * @param list<array<string,mixed>>      $works Works with their file object ids.
	 * @param array<int,array<string,mixed>> $proposals Open and deferred proposals by id.
	 * @return array<int,int> Proposal id by work index.
	 */
	private static function match_proposals( array $works, array $proposals ): array {
		$pairs = array();
		foreach ( $works as $index => $entry ) {
			foreach ( $proposals as $id => $proposal ) {
				$shared = count( array_intersect( $entry['files'], $proposal['files'] ) );
				if ( $shared ) {
					$pairs[] = array( -$shared, $id, $index );
				}
			}
		}
		sort( $pairs );
		$matched = array();
		foreach ( $pairs as list( , $id, $index ) ) {
			if ( ! isset( $matched[ $index ] ) && ! in_array( $id, $matched, true ) ) {
				$matched[ $index ] = $id;
			}
		}
		return $matched;
	}

	/**
	 * Resolve the objects of a work to their ids and roles.
	 *
	 * @param array<string,mixed> $work Admitted work.
	 * @param array<string,int>   $ids Object id of each loaded file, by uuid.
	 * @return array<int,string>|null Role by object id, or null for an object that was not loaded.
	 */
	private static function work_objects( array $work, array $ids ): ?array {
		$named = array();
		foreach ( $work['files'] as $file ) {
			$named[] = array( $file['object_uuid'], 'file' );
		}
		foreach ( $work['metadata_files'] as $uuid ) {
			$named[] = array( $uuid, 'metadata' );
		}
		// A cover inside a book is not an object of its own.
		if ( isset( $work['cover']['object_uuid'] ) ) {
			$named[] = array( $work['cover']['object_uuid'], 'cover' );
		}
		$objects = array();
		foreach ( $named as list( $uuid, $role ) ) {
			if ( ! is_string( $uuid ) || ! isset( $ids[ $uuid ] ) ) {
				return null;
			}
			$objects[ $ids[ $uuid ] ] ??= $role;
		}
		return $objects;
	}

	/**
	 * Record the objects of one proposal.
	 *
	 * @param array<string,string> $tables Constructed canonical table mappings.
	 * @param int                  $proposal_id Proposal identity.
	 * @param array<int,string>    $objects Role by object id.
	 * @param string               $timestamp Write time.
	 */
	private function write_objects( array $tables, int $proposal_id, array $objects, string $timestamp ): bool {
		foreach ( $objects as $object_id => $role ) {
			if ( 1 !== $this->write( "INSERT INTO {$tables['members']} (proposal_id, source_object_id, object_role, created_at) VALUES (%d, %d, %s, %s)", array( $proposal_id, $object_id, $role, $timestamp ) ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Admit the parts of the works that this store relies on; the encoder bounds the rest.
	 *
	 * @param mixed $works Raw works.
	 */
	private static function valid_works( $works ): bool {
		if ( ! is_array( $works ) ) {
			return false;
		}
		foreach ( $works as $work ) {
			if ( ! is_array( $work ) || ! self::exact_keys( $work, self::WORK_KEYS ) || self::PAYLOAD_SCHEMA !== $work['schema'] || ! in_array( $work['kind'], self::KINDS, true ) || ! in_array( $work['arrangement'], array( 'automatic', 'manual' ), true ) || ! is_string( $work['folder'] ) || ! is_array( $work['fields'] ) || ! is_array( $work['origins'] ) || ! is_array( $work['metadata_files'] ) || ! is_array( $work['files'] ) || array() === $work['files'] ) {
				return false;
			}
			foreach ( $work['files'] as $file ) {
				if ( ! is_array( $file ) || ! isset( $file['object_uuid'] ) ) {
					return false;
				}
			}
		}
		return true;
	}

	/**
	 * Construct the canonical source table mappings.
	 *
	 * @return array<string,string>|null
	 */
	private function tables(): ?array {
		return 1 === preg_match( '/^[A-Za-z0-9_]+$/D', $this->table_prefix ) ? array(
			'sources'      => $this->table_prefix . 'catalogue_sources',
			'objects'      => $this->table_prefix . 'source_objects',
			'sessions'     => $this->table_prefix . 'source_scan_sessions',
			'analyses'     => $this->table_prefix . 'source_object_analyses',
			'proposals'    => $this->table_prefix . 'source_proposals',
			'members'      => $this->table_prefix . 'source_proposal_objects',
			'ignores'      => $this->table_prefix . 'source_ignores',
			'links'        => $this->table_prefix . 'source_links',
			'versions'     => $this->table_prefix . 'item_versions',
			'items'        => $this->table_prefix . 'items',
			'reservations' => $this->table_prefix . 'source_apply_reservations',
		) : null;
	}

	/**
	 * Construct a success envelope.
	 *
	 * @param array<string,mixed> $values Result of the operation.
	 * @return array<string,mixed>
	 */
	private static function success( array $values ): array {
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'state'          => 'ok',
		) + $values + array( 'reason_code' => 'accepted' );
	}

	/**
	 * Construct a bounded failure envelope without a payload.
	 *
	 * @param string $reason Reason.
	 * @param string $state State.
	 * @return array<string,mixed>
	 */
	private static function failure( string $reason, string $state = 'failed' ): array {
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'state'          => in_array( $state, array( 'failed', 'unavailable', 'conflict' ), true ) ? $state : 'failed',
			'reason_code'    => in_array( $reason, array( 'invalid_request', 'payload_too_large', 'not_ready', 'not_found', 'scan_not_completed', 'superseded', 'folder_changed', 'folder_waiting', 'state_conflict', 'transient_failure', 'rollback_unconfirmed', 'malformed_state', 'not_possible', 'forbidden' ), true ) ? $reason : 'transient_failure',
		);
	}

	/**
	 * Validate a lowercase SHA-256 value.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_fingerprint( $value ): bool {
		return null !== $value && self::valid_nullable_hex( $value, 64 );
	}

	/**
	 * Make a random UUID for a new proposal.
	 */
	private static function uuid(): string {
		$bytes    = random_bytes( 16 );
		$bytes[6] = chr( ( ord( $bytes[6] ) & 0x0f ) | 0x40 );
		$bytes[8] = chr( ( ord( $bytes[8] ) & 0x3f ) | 0x80 );
		$hex      = bin2hex( $bytes );
		return substr( $hex, 0, 8 ) . '-' . substr( $hex, 8, 4 ) . '-' . substr( $hex, 12, 4 ) . '-' . substr( $hex, 16, 4 ) . '-' . substr( $hex, 20 );
	}
}

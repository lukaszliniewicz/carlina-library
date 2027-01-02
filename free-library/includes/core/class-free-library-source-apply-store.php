<?php
/**
 * The rows behind drafts made from proposals: reservations, their files and the versions.
 *
 * The draft service decides; this store reads and writes. It owns the one
 * transaction in which an item, its versions, their links and the proposal
 * change together.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/trait-free-library-source-store.php';

if ( ! class_exists( 'Free_Library_Source_Work_Payload', false ) ) {
	require_once __DIR__ . '/class-free-library-source-work-payload.php';
}
if ( ! class_exists( 'Free_Library_Recording_Parts', false ) ) {
	require_once __DIR__ . '/class-free-library-recording-parts.php';
}
if ( ! class_exists( 'Free_Library_Source_Recording_Grouper', false ) ) {
	require_once __DIR__ . '/class-free-library-source-recording-grouper.php';
}

/**
 * Database side of applying and taking back proposals.
 *
 * @phpstan-type RawRecord array<array-key,mixed>
 */
final class Free_Library_Source_Apply_Store {
	use Free_Library_Source_Store;

	const SCHEMA_VERSION        = 1;
	const SOURCE_SCHEMA_VERSION = 14;
	const MAX_COUNT             = 9007199254740991;
	/** A savepoint that is gone if anything ended the transaction on the way. */
	const GUARD = 'free_library_source_draft';

	/**
	 * Works of one source that still wait for something, first what to take back.
	 *
	 * Works that have failed come after those that have not, and always in the
	 * same order, so that tries in which nothing moves reach the last attempt of
	 * the same works before the job's own attempts run out. Versions added to
	 * another item are taken back before drafts, so that a draft that another
	 * work added files to is free of them again.
	 *
	 * @param string $source_uuid Source uuid.
	 * @param int[]  $seen        Reservations this run has dealt with.
	 * @param int    $limit       Most rows.
	 * @return list<array{id:int,state:string}>|null Null when they cannot be read.
	 */
	public function pending( string $source_uuid, array $seen, int $limit ): ?array {
		$tables = $this->tables();
		if ( null === $tables ) {
			return null;
		}
		$failed  = "INSTR( r.progress, '\"attempts\":' ) > 0";
		$without = $seen ? ' AND r.id NOT IN ( ' . implode( ', ', array_fill( 0, count( $seen ), '%d' ) ) . ' )' : '';
		$rows    = $this->rows(
			"SELECT r.id, r.reservation_state FROM {$tables['reservations']} r INNER JOIN {$tables['proposals']} p ON p.id = r.proposal_id INNER JOIN {$tables['sources']} s ON s.id = p.source_id WHERE s.source_uuid = %s AND s.readiness_state <> 'quarantined' AND ( r.reservation_state IN ( 'reserved', 'withdrawing' ) OR ( r.reservation_state = 'applied' AND ( INSTR( r.progress, '\"cover\":\"pending\"' ) > 0 OR INSTR( r.progress, '\"publish\":' ) > 0 ) ) ){$without} ORDER BY CASE WHEN {$failed} THEN 1 ELSE 0 END, CASE WHEN r.reservation_state = 'withdrawing' AND INSTR( r.progress, '\"target_item_id\"' ) > 0 THEN 0 WHEN r.reservation_state = 'withdrawing' THEN 1 WHEN r.reservation_state = 'reserved' THEN 2 ELSE 3 END, CASE WHEN {$failed} THEN '' ELSE r.updated_at END ASC, r.id ASC LIMIT %d",
			array_merge( array( $source_uuid ), array_values( $seen ), array( $limit ) )
		);
		if ( null === $rows ) {
			return null;
		}
		return array_map(
			static function ( array $row ): array {
				return array(
					'id'    => (int) $row['id'],
					'state' => (string) $row['reservation_state'],
				);
			},
			$rows
		);
	}

	/**
	 * One reservation with its proposal. Inside a transaction both rows are locked.
	 *
	 * @param int $reservation_id Reservation.
	 * @return array{id:int,state:string,item_id:int,actor:int,progress:array<string,mixed>,proposal:array{id:int,uuid:string,state:string,kind:string,source_id:int,source_uuid:string,payload:array<string,mixed>,removing:bool}}|null|false
	 *         Null when there is none, false when it cannot be read.
	 */
	public function read( int $reservation_id ) {
		$tables = $this->tables();
		if ( null === $tables ) {
			return false;
		}
		$lock = $this->in_transaction ? ' FOR UPDATE' : '';
		$row  = $this->row( "SELECT id, proposal_id, reservation_state, item_id, progress, actor_id FROM {$tables['reservations']} WHERE id = %d LIMIT 1{$lock}", array( $reservation_id ) );
		if ( ! is_array( $row ) ) {
			return null === $row ? null : false;
		}
		$proposal = $this->row( "SELECT p.id, p.proposal_uuid, p.proposal_state, p.proposal_kind, p.source_id, p.payload, s.source_uuid, s.readiness_state FROM {$tables['proposals']} p INNER JOIN {$tables['sources']} s ON s.id = p.source_id WHERE p.id = %d LIMIT 1{$lock}", array( (int) $row['proposal_id'] ) );
		if ( ! is_array( $proposal ) ) {
			return null === $proposal ? null : false;
		}
		$payload  = json_decode( (string) $proposal['payload'], true );
		$progress = json_decode( (string) $row['progress'], true );
		if ( ! is_array( $payload ) || ! is_array( $progress ) ) {
			return false;
		}
		return array(
			'id'       => (int) $row['id'],
			'state'    => (string) $row['reservation_state'],
			'item_id'  => (int) $row['item_id'],
			'actor'    => (int) $row['actor_id'],
			'progress' => $progress,
			'proposal' => array(
				'id'          => (int) $proposal['id'],
				'uuid'        => (string) $proposal['proposal_uuid'],
				'state'       => (string) $proposal['proposal_state'],
				'kind'        => (string) $proposal['proposal_kind'],
				'source_id'   => (int) $proposal['source_id'],
				'source_uuid' => (string) $proposal['source_uuid'],
				'payload'     => $payload,
				// Its source is being removed, so nothing new is made of it.
				'removing'    => 'quarantined' === $proposal['readiness_state'],
			),
		);
	}

	/**
	 * The book files of one work as they are now.
	 *
	 * @param int $proposal_id Proposal.
	 * @return list<array{object_id:int,object_uuid:string,as_seen:bool,modified_at:?string,evidence:array<string,mixed>}>|null
	 *         `as_seen` when the file is there, was analysed as it is and belongs to no version.
	 */
	public function files( int $proposal_id ): ?array {
		$tables = $this->tables();
		if ( null === $tables ) {
			return null;
		}
		$lock = $this->in_transaction ? ' FOR UPDATE' : '';
		$rows = $this->rows(
			"SELECT o.id, o.object_uuid, o.observation_state, o.observation_revision, o.etag_fingerprint, o.modified_at, a.observation_revision AS analysed_revision, a.state AS analysis_state, a.size_bytes, a.sample_fingerprint, a.full_hash, a.metadata, l.id AS link_id FROM {$tables['members']} m INNER JOIN {$tables['objects']} o ON o.id = m.source_object_id LEFT JOIN {$tables['analyses']} a ON a.source_object_id = o.id LEFT JOIN {$tables['links']} l ON l.source_object_id = o.id WHERE m.proposal_id = %d AND m.object_role = 'file' ORDER BY o.id ASC{$lock}",
			array( $proposal_id )
		);
		if ( null === $rows ) {
			return null;
		}
		$files = array();
		foreach ( $rows as $row ) {
			$id           = (int) $row['id'];
			$files[ $id ] = array(
				'object_id'   => $id,
				'object_uuid' => (string) $row['object_uuid'],
				'modified_at' => null === $row['modified_at'] ? null : (string) $row['modified_at'],
				'as_seen'     => 'available' === $row['observation_state'] && null !== $row['analysed_revision'] && 'started' !== $row['analysis_state'] && (int) $row['analysed_revision'] === (int) $row['observation_revision'] && null === $row['link_id'],
				'evidence'    => array(
					'observation_revision' => (int) $row['observation_revision'],
					'size_bytes'           => null === $row['size_bytes'] ? null : (int) $row['size_bytes'],
					'etag_fingerprint'     => $row['etag_fingerprint'],
					'sample_fingerprint'   => $row['sample_fingerprint'],
					'full_hash'            => $row['full_hash'],
				),
				'metadata'    => (array) json_decode( (string) $row['metadata'], true ),
			);
		}
		return array_values( $files );
	}

	/**
	 * What a record of origin names a source by: its label, and for an imported list the name of the file.
	 *
	 * @param int $source_id Source.
	 * @return array{label:string,list:string}|null Null when it cannot be read.
	 */
	public function source_names( int $source_id ): ?array {
		$tables = $this->tables();
		if ( null === $tables ) {
			return null;
		}
		$row = $this->row( "SELECT s.label, c.payload FROM {$tables['sources']} s LEFT JOIN {$this->table_prefix}source_configurations c ON c.configuration_ref = s.configuration_ref WHERE s.id = %d LIMIT 1", array( $source_id ) );
		if ( ! is_array( $row ) ) {
			return null;
		}
		$configuration = json_decode( (string) $row['payload'], true );
		return array(
			'label' => (string) $row['label'],
			'list'  => is_array( $configuration ) ? (string) ( $configuration['name'] ?? '' ) : '',
		);
	}

	/**
	 * Whether the Library has a type of item.
	 *
	 * @param string $slug Its slug.
	 * @return bool|null Null when it cannot be read.
	 */
	public function has_type( string $slug ): ?bool {
		$row = $this->row( "SELECT term_id FROM {$this->table_prefix}terms WHERE taxonomy = 'type' AND slug = %s LIMIT 1", array( $slug ) );
		return false === $row ? null : null !== $row;
	}

	/**
	 * The answers that lookups found for some identifiers, in their order.
	 *
	 * @param list<array{0:string,1:string}> $identifiers Kind and identifier.
	 * @return list<RawRecord>|null
	 */
	public function found_lookups( array $identifiers ): ?array {
		$found = array();
		foreach ( $identifiers as list( $kind, $identifier ) ) {
			$row = $this->row( "SELECT provider, record, looked_up_at FROM {$this->table_prefix}source_lookups WHERE identifier_kind = %s AND identifier = %s AND state = 'found' LIMIT 1", array( $kind, $identifier ) );
			if ( false === $row ) {
				return null;
			}
			if ( null !== $row ) {
				$found[] = $row;
			}
		}
		return $found;
	}

	/**
	 * The source a draft item came from, as the reservation of its work names it.
	 *
	 * @param int $item_id Item.
	 * @return string|null Null when no work made the item.
	 */
	public function item_source( int $item_id ): ?string {
		$tables = $this->tables();
		if ( null === $tables ) {
			return null;
		}
		$row = $this->row(
			"SELECT s.source_uuid FROM {$this->table_prefix}source_apply_reservations r INNER JOIN {$this->table_prefix}source_proposals p ON p.id = r.proposal_id INNER JOIN {$tables['sources']} s ON s.id = p.source_id WHERE r.item_id = %d ORDER BY r.id DESC LIMIT 1",
			array( $item_id )
		);
		return is_array( $row ) && is_string( $row['source_uuid'] ?? null ) ? $row['source_uuid'] : null;
	}

	/**
	 * What the draft service needs of an item. Inside a transaction the row is locked.
	 *
	 * @param int $item_id Item.
	 * @return RawRecord|null|false Null when there is no such item, false when it cannot be read.
	 */
	public function item( int $item_id ) {
		$lock = $this->in_transaction ? ' FOR UPDATE' : '';
		return $this->row( "SELECT id, title, description, submission_reason, status, language_code, content_revision, thumbnail_path, og_image_path, extra_data FROM {$this->table_prefix}items WHERE id = %d LIMIT 1{$lock}", array( $item_id ) );
	}

	/**
	 * The versions of an item.
	 *
	 * @param int $item_id Item.
	 * @return list<RawRecord>|null
	 */
	public function versions( int $item_id ): ?array {
		$rows = $this->rows( "SELECT * FROM {$this->table_prefix}item_versions WHERE item_id = %d ORDER BY id ASC", array( $item_id ) );
		return null === $rows ? null : array_values( $rows );
	}

	/**
	 * The versions of an item that read a file in a source and have no link any more.
	 *
	 * @param int $item_id Item.
	 * @return list<int>|null
	 */
	public function unlinked( int $item_id ): ?array {
		$tables = $this->tables();
		if ( null === $tables ) {
			return null;
		}
		$rows = $this->rows( "SELECT v.id FROM {$this->table_prefix}item_versions v WHERE v.item_id = %d AND v.source_type = 'source_object' AND NOT EXISTS (SELECT 1 FROM {$tables['links']} l WHERE l.item_version_id = v.id) ORDER BY v.id ASC", array( $item_id ) );
		return null === $rows ? null : array_map( 'intval', array_column( $rows, 'id' ) );
	}

	/**
	 * How many items name this one as their parent.
	 *
	 * @param int $item_id Item.
	 */
	public function children( int $item_id ): ?int {
		$row = $this->row( "SELECT COUNT(*) AS children FROM {$this->table_prefix}items WHERE parent_id = %d", array( $item_id ) );
		return is_array( $row ) ? self::count_int( $row['children'] ?? null ) : null;
	}

	/**
	 * Add a version that reads a file where it is. Its link is made next.
	 *
	 * @param array{item_id:int,author_id:int,file_type:string,original_filename:string,language_code:string,is_primary:int,date_created:string} $version Cells.
	 * @return int|null Version id.
	 */
	public function add_version( array $version ): ?int {
		$written = $this->write(
			"INSERT INTO {$this->table_prefix}item_versions (item_id, author_id, file_type, source_type, source_value, is_encrypted, original_filename, language_code, variant_label, version_role, is_primary, timeline_group, readiness_status, playback_compatible, provider_managed, date_created) VALUES (%d, %d, %s, 'source_object', '', 0, %s, %s, '', 'main', %d, 'original', 'ready', 0, 0, %s)",
			array( $version['item_id'], $version['author_id'], $version['file_type'], $version['original_filename'], $version['language_code'], $version['is_primary'], $version['date_created'] )
		);
		$id      = self::positive_int( $this->wpdb->insert_id ?? null );
		return 1 === $written ? $id : null;
	}

	/**
	 * Put the audio files that an item reads from one source together: those of one
	 * folder and one format are one recording, of which the item shows one version
	 * (ADR-0238). Files that came later find their place among the others. What a
	 * recording has stays in it, in its order, wherever the files lie by now, as long
	 * as there is a file to hear.
	 *
	 * @param int       $item_id     Item.
	 * @param int       $source_id   Source.
	 * @param list<int> $version_ids Versions that got their files just now.
	 */
	public function join_recordings( int $item_id, int $source_id, array $version_ids ): bool {
		$tables = $this->tables();
		if ( null === $tables ) {
			return false;
		}
		$rows = $this->rows(
			"SELECT v.id, v.file_type, v.original_filename, p.recording_id, p.duration, p.title, p.chapters, l.source_id, l.link_mode, l.link_state, o.locator_ref, a.format, a.metadata FROM {$this->table_prefix}item_versions v LEFT JOIN {$tables['links']} l ON l.item_version_id = v.id LEFT JOIN {$tables['objects']} o ON o.id = l.source_object_id LEFT JOIN {$tables['analyses']} a ON a.source_object_id = o.id LEFT JOIN {$this->table_prefix}recording_parts p ON p.version_id = v.id WHERE v.item_id = %d AND v.version_role = 'main' AND v.readiness_status IN ('ready', %s) AND ( l.source_id = %d OR ( p.id IS NOT NULL AND ( l.id IS NOT NULL OR v.source_type <> 'source_object' ) ) ) ORDER BY p.recording_id ASC, p.position ASC, v.id ASC",
			array( $item_id, Free_Library_Recording_Parts::PART, $source_id )
		);
		if ( null === $rows ) {
			return false;
		}
		$present    = array_map( 'intval', array_column( $rows, 'id' ) );
		$recordings = array();
		$homes      = array();
		$others     = array();
		foreach ( $rows as $row ) {
			$file  = self::heard_file( $row );
			$shown = (int) $row['recording_id'];
			$home  = null === $row['locator_ref'] || (int) $row['source_id'] !== $source_id ? null : dirname( (string) $row['locator_ref'] ) . '/' . $file['format'];
			if ( in_array( $shown, $present, true ) ) {
				$recordings[ $shown ][] = $file;
				if ( null !== $home ) {
					$homes[ $home ] ??= $shown;
				}
			} elseif ( null !== $home && Free_Library_Source_Recording_Grouper::is_recording( $file ) && isset( $file['metadata']['duration'] ) ) {
				$others[ $home ][] = $file;
			}
		}
		foreach ( $others as $home => $files ) {
			$ids   = array_column( $files, 'version_id' );
			$shown = $homes[ $home ] ?? 0;
			if ( array() === array_intersect( $ids, $version_ids ) ) {
				continue;
			}
			if ( 0 === $shown || count( $recordings[ $shown ] ) + count( $files ) > Free_Library_Recording_Parts::MAX_PARTS ) {
				// What readers have listened to stays the version that the item shows.
				$old                  = array_diff( $ids, $version_ids );
				$files                = Free_Library_Source_Recording_Grouper::in_order( $files );
				$shown                = $old ? reset( $old ) : $files[0]['version_id'];
				$recordings[ $shown ] = $files;
			} else {
				$recordings[ $shown ] = Free_Library_Source_Recording_Grouper::together( $recordings[ $shown ], $files );
			}
		}
		foreach ( $recordings as $shown => $files ) {
			$ids = array_column( $files, 'version_id' );
			if ( array() === array_intersect( $ids, $version_ids ) ) {
				continue;
			}
			$titles = Free_Library_Source_Recording_Grouper::part_titles( $files );
			$parts  = array();
			foreach ( $files as $index => $file ) {
				$parts[] = ( $file['kept'] ?? array() ) + array(
					'version_id' => $file['version_id'],
					'duration'   => (float) ( $file['metadata']['duration'] ?? 0 ),
					'title'      => $titles[ $index ],
					'chapters'   => $file['metadata']['chapters'] ?? array(),
				);
			}
			$marks = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );
			if ( null === $this->write( "UPDATE {$this->table_prefix}item_versions SET readiness_status = CASE WHEN id = %d THEN 'ready' ELSE %s END WHERE id IN ({$marks})", array_merge( array( $shown, Free_Library_Recording_Parts::PART ), $ids ) ) || ! Free_Library_Recording_Parts::save( $shown, $parts ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * A file as the grouping wants it. What a recording knows of one is kept,
	 * unless the file is read where it lies and was measured there: a copy in the
	 * Library stays as it was, whatever became of the original.
	 *
	 * @param array<string,mixed> $row Version with its link, its analysis and its place in a recording.
	 * @return array<string,mixed>
	 */
	private static function heard_file( array $row ): array {
		$metadata = json_decode( (string) $row['metadata'], true );
		$file     = array(
			'version_id' => (int) $row['id'],
			// As the scan names it: an editor may have renamed what readers see.
			'name'       => basename( (string) ( $row['locator_ref'] ?? $row['original_filename'] ) ),
			'format'     => (string) ( $row['format'] ?? strtolower( (string) $row['file_type'] ) ),
			'metadata'   => is_array( $metadata ) ? $metadata : array(),
		);
		if ( null !== $row['recording_id'] && ( 'in_place' !== $row['link_mode'] || 'current' !== $row['link_state'] || ! isset( $file['metadata']['duration'] ) ) ) {
			$file['kept']              = array(
				'duration' => (float) $row['duration'],
				'title'    => (string) $row['title'],
				'chapters' => json_decode( (string) $row['chapters'], true ) ?? array(),
			);
			$file['metadata']['name'] ??= $file['kept']['title'];
		}
		return $file;
	}

	/**
	 * Give a version its link.
	 *
	 * @param int    $version_id Version.
	 * @param string $link_uuid  Link.
	 */
	public function set_version_link( int $version_id, string $link_uuid ): bool {
		return 1 === $this->write(
			"UPDATE {$this->table_prefix}item_versions SET source_value = %s, source_hash = %s WHERE id = %d",
			array( $link_uuid, hash( 'sha256', 'source_object:' . $link_uuid ), $version_id )
		);
	}

	/**
	 * Say which file a version that was already there reads: its stored link and the file's name, nothing else.
	 *
	 * @param int    $version_id  Version.
	 * @param string $link_uuid   Stored link value.
	 * @param string $source_hash Stored hash of it, or an empty string for none.
	 * @param string $name        File name.
	 */
	public function set_version_file( int $version_id, string $link_uuid, string $source_hash, string $name ): bool {
		return 1 === $this->write(
			"UPDATE {$this->table_prefix}item_versions SET source_value = %s, source_hash = NULLIF(%s, ''), original_filename = %s WHERE id = %d",
			array( $link_uuid, $source_hash, $name, $version_id )
		);
	}

	/**
	 * Write what became of a reservation, and of which revision of its proposal that is true.
	 *
	 * @param int                 $reservation_id Reservation.
	 * @param string              $state          reserved, applied, returned or withdrawing.
	 * @param int                 $item_id        Item, or zero.
	 * @param array<string,mixed> $progress       Progress.
	 */
	public function save_reservation( int $reservation_id, string $state, int $item_id, array $progress ): bool {
		$timestamp = $this->now();
		return null !== $timestamp && 1 === $this->write(
			"UPDATE {$this->table_prefix}source_apply_reservations SET reservation_state = %s, proposal_revision = (SELECT p.revision FROM {$this->table_prefix}source_proposals p WHERE p.id = proposal_id), item_id = NULLIF(%d, 0), progress = %s, revision = revision + 1, updated_at = %s WHERE id = %d",
			array( $state, $item_id, (string) json_encode( (object) $progress ), $timestamp, $reservation_id )
		);
	}

	/**
	 * Move a proposal on, with a new kind and payload where the catalogue now has the work.
	 *
	 * @param int                      $proposal_id Proposal.
	 * @param string                   $state       applied, open or deferred.
	 * @param array<string,mixed>|null $payload     New payload with its edits, or null to keep it.
	 * @param string|null              $kind        New kind with the payload.
	 */
	public function save_proposal( int $proposal_id, string $state, ?array $payload = null, ?string $kind = null ): bool {
		$timestamp = $this->now();
		if ( null === $timestamp ) {
			return false;
		}
		$set  = 'proposal_state = %s, revision = revision + 1, updated_at = %s';
		$args = array( $state, $timestamp );
		if ( null !== $payload && null !== $kind ) {
			$encoded = Free_Library_Source_Work_Payload::encode( $payload, $payload['edits'] ?? array() );
			if ( 'accepted' !== $encoded['state'] ) {
				return false;
			}
			$set .= ', proposal_kind = %s, payload = %s, payload_fingerprint = %s';
			array_push( $args, $kind, $encoded['payload'], $encoded['fingerprint'] );
		}
		$args[] = $proposal_id;
		return 1 === $this->write( "UPDATE {$this->table_prefix}source_proposals SET {$set} WHERE id = %d", $args );
	}

	/**
	 * Have the folders of a work grouped again by the next matching run.
	 *
	 * @param int $proposal_id Proposal.
	 */
	public function regroup( int $proposal_id ): bool {
		return null !== $this->write(
			"UPDATE {$this->table_prefix}source_object_analyses SET needs_grouping = 1 WHERE source_object_id IN (SELECT source_object_id FROM {$this->table_prefix}source_proposal_objects WHERE proposal_id = %d AND object_role = 'file')",
			array( $proposal_id )
		);
	}

	/**
	 * Forget an item that is gone as a match: a work that was known by it alone is new again.
	 *
	 * @param int $item_id Item.
	 */
	public function forget_match( int $item_id ): bool {
		$lock = $this->in_transaction ? ' FOR UPDATE' : '';
		// Quotes inside a title are escaped in a payload, so only a match reads like this.
		$rows = $this->rows( "SELECT id, proposal_state, payload FROM {$this->table_prefix}source_proposals WHERE proposal_kind = 'known_work' AND proposal_state IN ('open', 'deferred') AND INSTR(payload, %s) > 0 ORDER BY id ASC{$lock}", array( '{"item_id":' . $item_id . ',' ) );
		if ( null === $rows ) {
			return false;
		}
		foreach ( $rows as $row ) {
			$payload = json_decode( (string) $row['payload'], true );
			if ( ! is_array( $payload ) || ! is_array( $payload['matches'] ?? null ) ) {
				return false;
			}
			$payload['matches'] = array_values(
				array_filter(
					$payload['matches'],
					static function ( array $item ) use ( $item_id ): bool {
						return $item_id !== (int) $item['item_id'];
					}
				)
			);
			if ( ! $this->save_proposal( (int) $row['id'], (string) $row['proposal_state'], $payload, $payload['matches'] ? 'known_work' : 'new_work' ) ) {
				return false;
			}
		}
		return true;
	}

	/** Start the transaction of one work. */
	public function begin(): bool {
		if ( ! $this->begin_transaction() ) {
			return false;
		}
		if ( ! $this->guard( 'SAVEPOINT ' . self::GUARD ) ) {
			$this->rollback();
			return false;
		}
		return true;
	}

	/**
	 * Commit, but only while the transaction is still the one that was started.
	 *
	 * @return bool False when nothing is known to be committed.
	 */
	public function finish(): bool {
		if ( ! $this->guard( 'RELEASE SAVEPOINT ' . self::GUARD ) ) {
			$this->rollback();
			return false;
		}
		return $this->commit();
	}

	/** Whether the transaction that was started is still the open one. */
	public function intact(): bool {
		return $this->guard( 'RELEASE SAVEPOINT ' . self::GUARD ) && $this->guard( 'SAVEPOINT ' . self::GUARD );
	}

	/** Undo the work. False when that cannot be confirmed, after which nothing more is written. */
	public function cancel(): bool {
		return $this->rollback();
	}

	/**
	 * Set or release the savepoint that proves the transaction was not ended.
	 *
	 * @param string $statement Fixed statement.
	 */
	private function guard( string $statement ): bool {
		try {
			$this->clear_error();
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- A fixed savepoint statement with no value in it.
			$result = $this->wpdb->query( $statement );
		} catch ( Throwable $exception ) {
			return false;
		}
		return false !== $result && ! $this->has_error();
	}

	/**
	 * Table names, or null while an earlier rollback is unconfirmed.
	 *
	 * @return array<string,string>|null
	 */
	private function tables(): ?array {
		if ( $this->rollback_unconfirmed || null !== $this->schema_ready() ) {
			return null;
		}
		return array(
			'sources'      => $this->table_prefix . 'catalogue_sources',
			'objects'      => $this->table_prefix . 'source_objects',
			'analyses'     => $this->table_prefix . 'source_object_analyses',
			'proposals'    => $this->table_prefix . 'source_proposals',
			'members'      => $this->table_prefix . 'source_proposal_objects',
			'reservations' => $this->table_prefix . 'source_apply_reservations',
			'links'        => $this->table_prefix . 'source_links',
		);
	}

	/**
	 * A failure envelope, as the shared store code expects one.
	 *
	 * @param string $reason Reason.
	 * @param string $state  State.
	 * @return array<string,mixed>
	 */
	private static function failure( string $reason, string $state = 'failed' ): array {
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'state'          => $state,
			'reason_code'    => $reason,
		);
	}
}

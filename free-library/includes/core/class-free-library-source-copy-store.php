<?php
/**
 * The rows behind copying the files of a source into the Library.
 *
 * No list of what is to be copied is kept: it is every link that is still read
 * from the source, so what is done has left it and every step can be repeated.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/trait-free-library-source-store.php';
if ( ! class_exists( 'Free_Library_Source_Link_Store', false ) ) {
	require_once __DIR__ . '/class-free-library-source-link-store.php';
}
if ( ! class_exists( 'Free_Library_Source_Removal_Store', false ) ) {
	require_once __DIR__ . '/class-free-library-source-removal-store.php';
}
require_once __DIR__ . '/class-free-library-recording-parts.php';

/**
 * Database side of copying: what is left, what was done, and the switch of one version.
 */
final class Free_Library_Source_Copy_Store {
	use Free_Library_Source_Store;

	const SCHEMA_VERSION        = 1;
	const SOURCE_SCHEMA_VERSION = 14;
	const MAX_COUNT             = 9007199254740991;

	/**
	 * A source by its UUID.
	 *
	 * @param string $source_uuid Source uuid.
	 * @return array{id:int,type:string,removing:bool}|array{}|null Empty when there is none, null when it cannot be read.
	 */
	public function source( string $source_uuid ): ?array {
		$tables = $this->tables();
		if ( null === $tables ) {
			return null;
		}
		$row = $this->row( "SELECT id, source_type, readiness_state FROM {$tables['sources']} WHERE source_uuid = %s LIMIT 1", array( $source_uuid ) );
		if ( ! is_array( $row ) ) {
			return null === $row ? array() : null;
		}
		return array(
			'id'       => (int) $row['id'],
			'type'     => (string) $row['source_type'],
			'removing' => 'quarantined' === $row['readiness_state'],
		);
	}

	/**
	 * What a source has copied, what is still to copy and what is left out.
	 *
	 * `files` and `bytes` are what a run would copy, `waiting` the files held for
	 * review, `left_out` the drafts nobody has edited.
	 *
	 * @param int $source_id Source.
	 * @return array{files:int,bytes:int,unsized:int,waiting:int,copied:int,left_out:int}|null Null when it cannot be read.
	 */
	public function totals( int $source_id ): ?array {
		$tables  = $this->tables();
		$drafts  = $this->untouched( $source_id );
		$copied  = null === $tables ? null : $this->row( "SELECT COUNT(*) AS files FROM {$tables['links']} WHERE source_id = %d AND link_mode = 'copied'", array( $source_id ) );
		$left    = 0;
		$nothing = null === $drafts || ! is_array( $copied );
		if ( ! $nothing && array() !== $drafts ) {
			$row     = $this->row( "SELECT COUNT(DISTINCT v.item_id) AS items {$this->linked( $tables )} AND v.item_id IN ( " . self::marks( $drafts ) . ' )', array_merge( array( $source_id ), $drafts ) );
			$nothing = ! is_array( $row );
			$left    = $nothing ? 0 : (int) $row['items'];
		}
		if ( $nothing ) {
			return null;
		}
		$size = 'COALESCE( l.accepted_size_bytes, o.size_bytes )';
		$row  = $this->row(
			"SELECT SUM( CASE WHEN l.link_state = 'held' THEN 0 ELSE 1 END ) AS files, SUM( CASE WHEN l.link_state = 'held' THEN 1 ELSE 0 END ) AS waiting, SUM( CASE WHEN l.link_state = 'held' OR {$size} IS NULL THEN 0 ELSE {$size} END ) AS bytes, SUM( CASE WHEN l.link_state <> 'held' AND {$size} IS NULL THEN 1 ELSE 0 END ) AS unsized {$this->linked( $tables )}" . self::without( $drafts ),
			array_merge( array( $source_id ), $drafts )
		);
		if ( ! is_array( $row ) ) {
			return null;
		}
		return array(
			'files'    => (int) $row['files'],
			'bytes'    => (int) $row['bytes'],
			'unsized'  => (int) $row['unsized'],
			'waiting'  => (int) $row['waiting'],
			'copied'   => (int) $copied['files'],
			'left_out' => $left,
		);
	}

	/**
	 * The next files of a run: those that are not held and have not failed since the run began.
	 *
	 * Finding the drafts to leave out reads every work that was added, so a run asks for several files at once.
	 *
	 * @param int $source_id Source.
	 * @param int $since     Last event before the run.
	 * @param int $limit     Most to answer.
	 * @return list<int>|null Versions, or null when they cannot be read.
	 */
	public function next_files( int $source_id, int $since, int $limit ): ?array {
		$tables = $this->tables();
		$drafts = $this->untouched( $source_id );
		if ( null === $tables || null === $drafts ) {
			return null;
		}
		$rows = $this->rows(
			"SELECT v.id {$this->linked( $tables )}" . self::without( $drafts ) . " AND l.link_state <> 'held' AND NOT EXISTS (SELECT 1 FROM {$tables['events']} e WHERE e.link_id = l.id AND e.event_kind = 'copy_failed' AND e.id > %d) ORDER BY l.id ASC LIMIT %d",
			array_merge( array( $source_id ), $drafts, array( $since, $limit ) )
		);
		return null === $rows ? null : array_map( 'intval', array_column( $rows, 'id' ) );
	}

	/**
	 * How many files that are still not copied failed for each reason, since a run began.
	 *
	 * @param int $source_id Source.
	 * @param int $since     Last event before the run.
	 * @return array<string,int>|null Files by reason code, or null when they cannot be read.
	 */
	public function failures( int $source_id, int $since ): ?array {
		$tables = $this->tables();
		if ( null === $tables ) {
			return null;
		}
		$rows = $this->rows(
			"SELECT e.reason_code, COUNT(DISTINCT l.id) AS files FROM {$tables['events']} e INNER JOIN {$tables['links']} l ON l.id = e.link_id WHERE l.source_id = %d AND l.link_mode = 'in_place' AND e.event_kind = 'copy_failed' AND e.id > %d GROUP BY e.reason_code ORDER BY e.reason_code ASC",
			array( $source_id, $since )
		);
		return null === $rows ? null : array_map( 'intval', array_column( $rows, 'files', 'reason_code' ) );
	}

	/**
	 * The last event there is: a run that starts now counts the failures after it.
	 */
	public function last_event(): ?int {
		$tables = $this->tables();
		if ( null === $tables ) {
			return null;
		}
		$row = $this->row( "SELECT COALESCE( MAX(id), 0 ) AS last FROM {$tables['events']} WHERE id > %d", array( 0 ) );
		return is_array( $row ) ? (int) $row['last'] : null;
	}

	/**
	 * A version with its item's standing.
	 *
	 * @param int $version_id Version.
	 * @return object|false|null The row, with `item_visibility` and `content_revision`; false when there is none, null when
	 *         it cannot be read.
	 */
	public function version( int $version_id ) {
		$tables = $this->tables();
		if ( null === $tables ) {
			return null;
		}
		$row = $this->row( "SELECT v.*, i.visibility AS item_visibility, i.content_revision FROM {$tables['versions']} v INNER JOIN {$tables['items']} i ON i.id = v.item_id WHERE v.id = %d LIMIT 1", array( $version_id ) );
		if ( ! is_array( $row ) ) {
			return null === $row ? false : null;
		}
		return (object) $row;
	}

	/**
	 * Make a version name the copy of its file, in one transaction with its link.
	 *
	 * The caller holds the storage lock of the item. `changed` means that the
	 * version or the link is no longer what was copied; `unknown` that the
	 * commit or the way back failed and it cannot be told what the database
	 * holds, so that the stored file must be kept.
	 *
	 * @param array<string,mixed> $link   The link as it was when the file was copied.
	 * @param array<string,mixed> $stored Where the copy is, as the file store answers.
	 * @param int                 $actor  Who copies.
	 * @param object              $links  Link store on the same database port.
	 * @return 'ok'|'changed'|'failed'|'unknown'
	 */
	public function switch_file( array $link, array $stored, int $actor, object $links ): string {
		$tables = $this->tables();
		if ( null === $tables || ! $this->begin_transaction() ) {
			return 'failed';
		}
		$version_id = (int) $link['item_version_id'];
		try {
			$found = $this->row( "SELECT item_id FROM {$tables['versions']} WHERE id = %d LIMIT 1", array( $version_id ) );
			$item  = is_array( $found ) ? $this->row( "SELECT id, visibility FROM {$tables['items']} WHERE id = %d LIMIT 1 FOR UPDATE", array( (int) $found['item_id'] ) ) : $found;
			$row   = is_array( $item ) ? $this->row( "SELECT * FROM {$tables['versions']} WHERE id = %d LIMIT 1 FOR UPDATE", array( $version_id ) ) : $item;
			if ( ! is_array( $row ) ) {
				return $this->undo( false === $row ? 'failed' : 'changed' );
			}
			$drive   = 'google_drive' === $stored['source_type'];
			$exposed = 'private' === $item['visibility'] && $drive && ! $stored['is_encrypted'];
			if ( $exposed || (int) $row['item_id'] !== (int) $item['id'] || 'source_object' !== $row['source_type'] || (string) $row['source_value'] !== $link['link_uuid'] || ! in_array( $row['readiness_status'], array( 'ready', Free_Library_Recording_Parts::PART ), true ) ) {
				return $this->undo( 'changed' );
			}
			$copied = $links->mark_copied(
				array(
					'link_uuid'         => $link['link_uuid'],
					'expected_revision' => $link['revision'],
					'actor'             => $actor,
				)
			);
			if ( 'ok' !== $copied['state'] ) {
				return $this->undo( 'conflict' === $copied['state'] ? 'changed' : 'failed' );
			}
			// A copy in Drive is private, so only the Library can hand it out.
			$changes = self::file_changes( $row, $stored, true );
			$set = array();
			foreach ( $changes as $column => $value ) {
				$set[] = $column . ( is_int( $value ) ? ' = %d' : ' = %s' );
			}
			$written = $this->write( "UPDATE {$tables['versions']} SET " . implode( ', ', $set ) . ' WHERE id = %d', array_merge( array_values( $changes ), array( $version_id ) ) );
			if ( 1 !== $written || is_wp_error( Free_Library_Version_TOC_Rebind::locked( (object) $row, $changes ) ) ) {
				return $this->undo( 'failed' );
			}
			if ( $this->commit() ) {
				return 'ok';
			}
			// What was not rolled back would be read here too, and may still be lost.
			$now = $this->rollback_unconfirmed ? null : $this->row( "SELECT source_value FROM {$tables['versions']} WHERE id = %d LIMIT 1", array( $version_id ) );
			if ( ! is_array( $now ) ) {
				return 'unknown';
			}
			return (string) $now['source_value'] === $stored['source_value'] ? 'ok' : 'failed';
		} catch ( Throwable $exception ) {
			return $this->undo( 'failed' );
		}
	}

	/**
	 * The columns of a version whose file is now another stored file: the same
	 * for a copy from a source and for a file that was moved.
	 *
	 * @param array<string,mixed> $row     Version, as it is.
	 * @param array<string,mixed> $stored  Stored file: `source_type`, `source_value`, `is_encrypted`.
	 * @param bool                $private Whether only the Library may hand out the new file.
	 * @return array<string,mixed>
	 */
	public static function file_changes( array $row, array $stored, bool $private ): array {
		$changes = array(
			'source_type'      => (string) $stored['source_type'],
			'source_value'     => (string) $stored['source_value'],
			'source_hash'      => hash( 'sha256', $stored['source_type'] . ':' . $stored['source_value'] ),
			'is_encrypted'     => $stored['is_encrypted'] ? 1 : 0,
			'provider_managed' => 1,
		);
		// The mark of a private file in Drive, which the item read asks for. No other place has a use for it.
		$mark     = 'google_drive' === $stored['source_type'] && $private;
		$raw      = (string) ( $row['source_metadata'] ?? '' );
		$metadata = '' === $raw ? new stdClass() : json_decode( $raw );
		if ( array() === $metadata ) {
			// Uploads write no details as a list.
			$metadata = new stdClass();
		}
		if ( $metadata instanceof stdClass && ( $mark || isset( $metadata->library_private ) ) ) {
			if ( $mark ) {
				$metadata->library_private = true;
			} else {
				unset( $metadata->library_private );
			}
			$changes['source_metadata'] = (string) json_encode( $metadata, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		}
		return $changes;
	}

	/**
	 * Undo the changes and say how it ended. When undoing fails too, nobody can tell.
	 *
	 * @param string $outcome The outcome when nothing was changed.
	 */
	private function undo( string $outcome ): string {
		return $this->rollback() ? $outcome : 'unknown';
	}

	/**
	 * The links of a source that are still read from it, of files that are ready
	 * or belong to a recording.
	 *
	 * @param array<string,string> $tables Table names.
	 */
	private function linked( array $tables ): string {
		return "FROM {$tables['links']} l INNER JOIN {$tables['versions']} v ON v.id = l.item_version_id INNER JOIN {$tables['objects']} o ON o.id = l.source_object_id WHERE l.source_id = %d AND l.link_mode = 'in_place' AND v.source_type = 'source_object' AND v.readiness_status IN ( 'ready', '" . Free_Library_Recording_Parts::PART . "' )";
	}

	/**
	 * The condition that leaves out the files of some items.
	 *
	 * @param int[] $items Items.
	 */
	private static function without( array $items ): string {
		return array() === $items ? '' : ' AND v.item_id NOT IN ( ' . self::marks( $items ) . ' )';
	}

	/**
	 * Placeholders for some ids.
	 *
	 * @param int[] $ids Ids.
	 */
	private static function marks( array $ids ): string {
		return implode( ', ', array_fill( 0, count( $ids ), '%d' ) );
	}

	/**
	 * The drafts of a source nobody has edited, which are not copied with the rest.
	 *
	 * @param int $source_id Source.
	 * @return list<int>|null
	 */
	private function untouched( int $source_id ): ?array {
		$drafts = ( new Free_Library_Source_Removal_Store( $this->wpdb, $this->table_prefix, $this->schema_verifier, $this->clock ) )->untouched_drafts( $source_id );
		return null === $drafts ? null : array_keys( $drafts );
	}

	/**
	 * Table names once the schema is verified.
	 *
	 * @return array<string,string>|null
	 */
	private function tables(): ?array {
		if ( $this->rollback_unconfirmed || null !== $this->schema_ready() ) {
			return null;
		}
		$names = array(
			'sources'  => 'catalogue_sources',
			'objects'  => 'source_objects',
			'links'    => 'source_links',
			'events'   => 'source_link_events',
			'items'    => 'items',
			'versions' => 'item_versions',
		);
		return array_map( fn( string $name ): string => $this->table_prefix . $name, $names );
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

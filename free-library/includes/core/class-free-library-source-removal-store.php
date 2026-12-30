<?php
/**
 * The rows behind removing a source: what there is to count, the mark that a source is going, and the deletes.
 *
 * A marked source is one that is disabled and `quarantined`. All progress is in
 * the tables: what is done is deleted, so every step can be repeated.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/trait-free-library-source-store.php';

/**
 * Database side of removing a source. The draft service owns its own transaction, so none is held around it.
 */
final class Free_Library_Source_Removal_Store {
	use Free_Library_Source_Store;

	const SCHEMA_VERSION        = 1;
	const SOURCE_SCHEMA_VERSION = 14;
	const MAX_COUNT             = 9007199254740991;
	/** Reservations read at a time while counting. */
	const COUNT_CHUNK = 500;

	/**
	 * What removing a source takes and what it leaves.
	 *
	 * `waiting` are works in the review that were not added, `drafts` the drafts
	 * that go, `published` and `others` the items that stay. An import keeps every
	 * item: its drafts lose nothing without it.
	 *
	 * @param string $source_uuid Source uuid.
	 * @param bool   $import      Whether the source is an imported catalogue file.
	 * @return array{waiting:int,drafts:int,published:int,others:int}|null Null when it cannot be read.
	 */
	public function counts( string $source_uuid, bool $import ): ?array {
		$tables = $this->tables();
		if ( null === $tables ) {
			return null;
		}
		$source  = $this->row( "SELECT id FROM {$tables['sources']} WHERE source_uuid = %s LIMIT 1", array( $source_uuid ) );
		$id      = is_array( $source ) ? self::positive_int( $source['id'] ?? null ) : null;
		$waiting = null === $id ? null : $this->row( "SELECT COUNT(*) AS works FROM {$tables['proposals']} WHERE source_id = %d AND proposal_state NOT IN ( 'applied', 'superseded' )", array( $id ) );
		$waiting = is_array( $waiting ) ? self::count_int( $waiting['works'] ?? null ) : null;
		$going   = null === $waiting || $import ? array() : $this->untouched_drafts( (int) $id );
		if ( null === $waiting || null === $going ) {
			return null;
		}
		$items = $import
			? $this->rows( "SELECT DISTINCT i.id, i.status, i.visibility FROM {$tables['reservations']} r INNER JOIN {$tables['proposals']} p ON p.id = r.proposal_id INNER JOIN {$tables['items']} i ON i.id = r.item_id WHERE p.source_id = %d AND r.reservation_state = 'applied'", array( (int) $id ) )
			: $this->rows( "SELECT DISTINCT i.id, i.status, i.visibility FROM {$tables['links']} l INNER JOIN {$tables['versions']} v ON v.id = l.item_version_id INNER JOIN {$tables['items']} i ON i.id = v.item_id WHERE l.source_id = %d AND l.link_mode = 'in_place'", array( (int) $id ) );
		if ( null === $items ) {
			return null;
		}
		$published = 0;
		$others    = 0;
		foreach ( $items as $item ) {
			if ( isset( $going[ (int) $item['id'] ] ) ) {
				continue;
			}
			if ( 'publish' === $item['status'] && 'private' !== $item['visibility'] ) {
				++$published;
			} else {
				++$others;
			}
		}
		return array(
			'waiting'   => $waiting,
			'drafts'    => count( $going ),
			'published' => $published,
			'others'    => $others,
		);
	}

	/**
	 * Whether any work has come from a source, or is on its way: a link, or a
	 * reservation that has not been returned.
	 *
	 * @param string $source_uuid Source uuid.
	 * @return bool|null Null when it cannot be read.
	 */
	public function has_work( string $source_uuid ): ?bool {
		$tables = $this->tables();
		if ( null === $tables ) {
			return null;
		}
		$source = $this->row( "SELECT id FROM {$tables['sources']} WHERE source_uuid = %s LIMIT 1", array( $source_uuid ) );
		if ( ! is_array( $source ) ) {
			return null;
		}
		$id   = (int) $source['id'];
		$link = $this->row( "SELECT id FROM {$tables['links']} WHERE source_id = %d LIMIT 1", array( $id ) );
		if ( false === $link ) {
			return null;
		}
		if ( null !== $link ) {
			return true;
		}
		$reservation = $this->row( "SELECT r.id FROM {$tables['reservations']} r INNER JOIN {$tables['proposals']} p ON p.id = r.proposal_id WHERE p.source_id = %d AND r.reservation_state <> 'returned' LIMIT 1", array( $id ) );
		return false === $reservation ? null : null !== $reservation;
	}

	/**
	 * Undo a source that was just registered, when its owner could not be kept.
	 *
	 * @param string $source_uuid Source uuid.
	 * @param int    $actor       Administrator.
	 */
	public function discard( string $source_uuid, int $actor ): bool {
		$tables = $this->tables();
		if ( null === $tables || 'ok' !== $this->mark( $source_uuid, $actor ) ) {
			return false;
		}
		$row = $this->row( "SELECT id FROM {$tables['sources']} WHERE source_uuid = %s AND readiness_state = 'quarantined' LIMIT 1", array( $source_uuid ) );
		return is_array( $row ) && $this->delete_source( (int) $row['id'], $source_uuid );
	}

	/**
	 * Mark a source as being removed and forget its password, all at once.
	 *
	 * The new generation sets aside the queued jobs of the source. The
	 * configuration goes with it, so that the source can be read until its row is
	 * deleted.
	 *
	 * @param string $source_uuid Source uuid.
	 * @param int    $actor       Who removes it; the job acts as this account.
	 * @return 'ok'|'gone'|'failed'
	 */
	public function mark( string $source_uuid, int $actor ): string {
		$tables    = $this->tables();
		$timestamp = $this->now();
		if ( null === $tables || null === $timestamp || ! $this->begin_transaction() ) {
			return 'failed';
		}
		try {
			$source = $this->row( "SELECT id, configuration_ref, configuration_generation FROM {$tables['sources']} WHERE source_uuid = %s LIMIT 1 FOR UPDATE", array( $source_uuid ) );
			if ( ! is_array( $source ) ) {
				$this->rollback();
				return null === $source ? 'gone' : 'failed';
			}
			// The password is forgotten with the mark or not at all: whoever tries again still has it to withdraw.
			$here       = $this->on_this_connection();
			$generation = (int) $source['configuration_generation'] + 1;
			$marked     = 1 === $this->write(
				"UPDATE {$tables['sources']} SET enabled = 0, readiness_state = 'quarantined', readiness_code = 'quarantined', configuration_generation = %d, revision = revision + 1, updated_by = %d, updated_at = %s WHERE id = %d{$here}",
				array( $generation, $actor, $timestamp, (int) $source['id'] )
			);
			// Damaged settings do not keep a source from being removed.
			$marked = $marked && null !== $this->write(
				"UPDATE {$tables['configurations']} SET configuration_generation = %d WHERE source_uuid = %s AND configuration_ref = %s{$here}",
				array( $generation, $source_uuid, (string) $source['configuration_ref'] )
			);
			if ( ! $marked || null === $this->write( "DELETE FROM {$tables['secrets']} WHERE source_uuid = %s{$here}", array( $source_uuid ) ) ) {
				$this->rollback();
				return 'failed';
			}
			return $this->commit() ? 'ok' : 'failed';
		} catch ( Throwable $exception ) {
			$this->rollback();
			return 'failed';
		}
	}

	/**
	 * How many items read a file where it lies in a source.
	 *
	 * @param int $source_id Source.
	 * @return int|null Null when it cannot be read.
	 */
	public function reading_items( int $source_id ): ?int {
		$tables = $this->tables();
		$row    = null === $tables ? false : $this->row( "SELECT COUNT(DISTINCT v.item_id) AS items FROM {$tables['links']} l INNER JOIN {$tables['versions']} v ON v.id = l.item_version_id INNER JOIN {$tables['items']} i ON i.id = v.item_id WHERE l.source_id = %d AND l.link_mode = 'in_place'", array( $source_id ) );
		return is_array( $row ) ? self::count_int( $row['items'] ?? null ) : null;
	}

	/**
	 * The first folder on the way to a file that an item reads where it lies in a source.
	 *
	 * An uploaded folder is known by it when the settings of its source are damaged.
	 *
	 * @param string $source_uuid Source uuid.
	 * @return string|null Empty when no item reads a file there, null when it cannot be read.
	 */
	public function folder_that_is_read( string $source_uuid ): ?string {
		$tables = $this->tables();
		$row    = null === $tables ? false : $this->row( "SELECT o.locator_ref FROM {$tables['links']} l INNER JOIN {$tables['sources']} s ON s.id = l.source_id INNER JOIN {$tables['objects']} o ON o.id = l.source_object_id WHERE s.source_uuid = %s AND l.link_mode = 'in_place' LIMIT 1", array( $source_uuid ) );
		if ( false === $row ) {
			return null;
		}
		return null === $row ? '' : explode( '/', (string) $row['locator_ref'] )[0];
	}

	/**
	 * The settings of a source, also while it is being removed.
	 *
	 * @param int $source_id Source.
	 * @return array<mixed>|null Empty when they are damaged, null when the database does not answer.
	 */
	public function settings( int $source_id ): ?array {
		$tables = $this->tables();
		$row    = null === $tables ? false : $this->row( "SELECT c.payload FROM {$tables['configurations']} c INNER JOIN {$tables['sources']} s ON s.source_uuid = c.source_uuid AND s.configuration_ref = c.configuration_ref WHERE s.id = %d", array( $source_id ) );
		if ( false === $row ) {
			return null;
		}
		$settings = null === $row ? null : json_decode( (string) $row['payload'], true );
		return is_array( $settings ) ? $settings : array();
	}

	/**
	 * Take the mark of a source back, so that it is there as before. It has no password that could be gone.
	 *
	 * @param int    $source_id   Source.
	 * @param string $source_uuid Source uuid.
	 */
	public function unmark( int $source_id, string $source_uuid ): bool {
		$tables    = $this->tables();
		$timestamp = $this->now();
		if ( null === $tables || null === $timestamp || ! $this->begin_transaction() ) {
			return false;
		}
		try {
			$here = $this->on_this_connection();
			$back = 1 === $this->write(
				"UPDATE {$tables['sources']} SET enabled = 1, readiness_state = 'unavailable', readiness_code = 'not_ready', configuration_generation = configuration_generation + 1, revision = revision + 1, updated_at = %s WHERE id = %d AND readiness_state = 'quarantined'{$here}",
				array( $timestamp, $source_id )
			) && 1 === $this->write( "UPDATE {$tables['configurations']} SET configuration_generation = configuration_generation + 1 WHERE source_uuid = %s AND configuration_ref = (SELECT configuration_ref FROM {$tables['sources']} WHERE id = %d){$here}", array( $source_uuid, $source_id ) );
			if ( ! $back ) {
				$this->rollback();
				return false;
			}
			return $this->commit();
		} catch ( Throwable $exception ) {
			$this->rollback();
			return false;
		}
	}

	/**
	 * The source that was marked first.
	 *
	 * @return array{id:int,uuid:string,type:string,actor:int}|array{}|null Empty when none is marked, null when it cannot be read.
	 */
	public function next_source(): ?array {
		$tables = $this->tables();
		if ( null === $tables ) {
			return null;
		}
		$row = $this->row( "SELECT id, source_uuid, source_type, updated_by FROM {$tables['sources']} WHERE readiness_state = 'quarantined' AND enabled = %d ORDER BY updated_at ASC, id ASC LIMIT 1", array( 0 ) );
		if ( ! is_array( $row ) ) {
			return null === $row ? array() : null;
		}
		return array(
			'id'    => (int) $row['id'],
			'uuid'  => (string) $row['source_uuid'],
			'type'  => (string) $row['source_type'],
			'actor' => (int) $row['updated_by'],
		);
	}

	/**
	 * Works of a source that are still to be looked at: the drafts it made, and whatever is being taken back already.
	 *
	 * What is being taken back from an item goes first: its file would make a draft it was added to look edited.
	 *
	 * @param int   $source_id Source.
	 * @param bool  $import    Whether the source is an imported catalogue file, whose drafts stay unless they are being taken back.
	 * @param int[] $seen      Reservations this run has dealt with.
	 * @param int   $limit     Most rows.
	 * @return list<int>|null Reservations, or null when they cannot be read.
	 */
	public function next_drafts( int $source_id, bool $import, array $seen, int $limit ): ?array {
		$tables = $this->tables();
		if ( null === $tables ) {
			return null;
		}
		$without = $seen ? ' AND r.id NOT IN ( ' . implode( ', ', array_fill( 0, count( $seen ), '%d' ) ) . ' )' : '';
		$drafts  = $import ? '' : " OR ( r.reservation_state = 'applied' AND INSTR( r.progress, '\"target_item_id\"' ) = 0 )";
		$rows    = $this->rows(
			"SELECT r.id FROM {$tables['reservations']} r INNER JOIN {$tables['proposals']} p ON p.id = r.proposal_id WHERE p.source_id = %d AND ( r.reservation_state = 'withdrawing'{$drafts} ){$without} ORDER BY INSTR( r.progress, '\"target_item_id\"' ) = 0, r.id ASC LIMIT %d",
			array_merge( array( $source_id ), array_values( $seen ), array( $limit ) )
		);
		return null === $rows ? null : array_map( 'intval', array_column( $rows, 'id' ) );
	}

	/**
	 * Ask for one draft to be taken back, in the name of who removes the source.
	 *
	 * One that is being taken back already keeps its count of failed tries.
	 *
	 * @param int $reservation_id Reservation.
	 * @param int $actor          Who removes the source.
	 */
	public function take_back( int $reservation_id, int $actor ): bool {
		$tables    = $this->tables();
		$timestamp = $this->now();
		if ( null === $tables || null === $timestamp ) {
			return false;
		}
		$row      = $this->row( "SELECT reservation_state, progress FROM {$tables['reservations']} WHERE id = %d LIMIT 1", array( $reservation_id ) );
		$progress = is_array( $row ) ? json_decode( (string) $row['progress'], true ) : null;
		if ( ! is_array( $row ) || ! is_array( $progress ) ) {
			return false;
		}
		if ( 'applied' === $row['reservation_state'] ) {
			unset( $progress['reason'], $progress['attempts'] );
		}
		return null !== $this->write(
			"UPDATE {$tables['reservations']} SET reservation_state = 'withdrawing', actor_id = %d, progress = %s, revision = revision + 1, updated_at = %s WHERE id = %d",
			array( $actor, (string) json_encode( (object) $progress ), $timestamp, $reservation_id )
		);
	}

	/**
	 * Delete what the Library keeps of one work: its files, its reservation and its proposal.
	 *
	 * The proposal goes last, so that a run that dies on the way leaves nothing that cannot be found again.
	 *
	 * @param int $reservation_id Reservation.
	 */
	public function forget_work( int $reservation_id ): bool {
		$tables = $this->tables();
		if ( null === $tables ) {
			return false;
		}
		$row = $this->row( "SELECT proposal_id FROM {$tables['reservations']} WHERE id = %d LIMIT 1", array( $reservation_id ) );
		if ( ! is_array( $row ) ) {
			return null === $row;
		}
		$proposal = (int) $row['proposal_id'];
		// What agents answered about it is found by its uuid, so it goes first.
		// Before the upgrade has made its table there is nothing to delete.
		if ( null === $this->write( "DELETE FROM {$tables['check_works']} WHERE proposal_uuid = (SELECT proposal_uuid FROM {$tables['proposals']} WHERE id = %d)", array( $proposal ) ) && $this->table_there( $tables['check_works'] ) ) {
			return false;
		}
		return null !== $this->write( "DELETE FROM {$tables['members']} WHERE proposal_id = %d", array( $proposal ) )
			&& null !== $this->write( "DELETE FROM {$tables['reservations']} WHERE id = %d", array( $reservation_id ) )
			&& null !== $this->write( "DELETE FROM {$tables['proposals']} WHERE id = %d", array( $proposal ) );
	}

	/**
	 * Delete some rows of a source, of the first kind that has any left.
	 *
	 * Rows that hang on others go before them, so that each can still be found.
	 *
	 * @param int $source_id Source.
	 * @param int $limit     Most rows.
	 * @return array{rows:int,hashes:list<string>}|null Zero rows when nothing but the source itself is left, with the content
	 *         hashes of the deleted analyses. Null when it failed.
	 */
	public function delete_some( int $source_id, int $limit ): ?array {
		$tables = $this->tables();
		if ( null === $tables ) {
			return null;
		}
		$through = static function ( string $child, string $key, string $parent ): string {
			return "SELECT c.id FROM {$child} c INNER JOIN {$parent} o ON o.id = c.{$key} WHERE o.source_id = %d LIMIT %d";
		};
		$own     = static function ( string $table ): string {
			return "SELECT id FROM {$table} WHERE source_id = %d LIMIT %d";
		};
		$kinds   = array(
			'check_works'  => "SELECT c.id FROM {$tables['check_works']} c INNER JOIN {$tables['proposals']} o ON o.proposal_uuid = c.proposal_uuid WHERE o.source_id = %d LIMIT %d",
			'check_runs'   => "SELECT c.id FROM {$tables['check_runs']} c INNER JOIN {$tables['sources']} o ON o.source_uuid = c.source_uuid WHERE o.id = %d LIMIT %d",
			'events'       => $through( $tables['events'], 'link_id', $tables['links'] ),
			'links'        => $own( $tables['links'] ),
			'members'      => $through( $tables['members'], 'proposal_id', $tables['proposals'] ),
			'reservations' => $through( $tables['reservations'], 'proposal_id', $tables['proposals'] ),
			'proposals'    => $own( $tables['proposals'] ),
			'analyses'     => "SELECT id, full_hash FROM {$tables['analyses']} WHERE source_id = %d LIMIT %d",
			'ignores'      => $own( $tables['ignores'] ),
			'entries'      => $through( $tables['entries'], 'scan_id', $tables['sessions'] ),
			'sessions'     => $own( $tables['sessions'] ),
			'folders'      => $own( $tables['folders'] ),
			'objects'      => $own( $tables['objects'] ),
			'jobs'         => $own( $tables['jobs'] ),
		);
		foreach ( $kinds as $kind => $select ) {
			$rows = $this->rows( $select, array( $source_id, $limit ) );
			// The tables of check runs are there once the upgrade has made them.
			if ( null === $rows && in_array( $kind, array( 'check_works', 'check_runs' ), true ) && ! $this->table_there( $tables[ $kind ] ) ) {
				continue;
			}
			if ( null === $rows ) {
				return null;
			}
			if ( array() === $rows ) {
				continue;
			}
			$ids = array_map( 'intval', array_column( $rows, 'id' ) );
			if ( null === $this->write( "DELETE FROM {$tables[ $kind ]} WHERE id IN ( " . implode( ', ', array_fill( 0, count( $ids ), '%d' ) ) . ' )', $ids ) ) {
				return null;
			}
			return array(
				'rows'   => count( $ids ),
				'hashes' => array_values( array_unique( array_filter( array_map( 'strval', array_column( $rows, 'full_hash' ) ) ) ) ),
			);
		}
		return array(
			'rows'   => 0,
			'hashes' => array(),
		);
	}

	/**
	 * Whether any file that is still known has this content.
	 *
	 * @param string $hash Content hash.
	 * @return bool|null Null when it cannot be read.
	 */
	public function hash_used( string $hash ): ?bool {
		$tables = $this->tables();
		if ( null === $tables ) {
			return null;
		}
		$row = $this->row( "SELECT id FROM {$tables['analyses']} WHERE full_hash = %s LIMIT 1", array( $hash ) );
		return false === $row ? null : null !== $row;
	}

	/**
	 * Delete a marked source and its configurations.
	 *
	 * @param int    $source_id   Source.
	 * @param string $source_uuid Source uuid.
	 */
	public function delete_source( int $source_id, string $source_uuid ): bool {
		$tables = $this->tables();
		if ( null === $tables || ! $this->begin_transaction() ) {
			return false;
		}
		try {
			$deleted = null !== $this->write( "DELETE FROM {$tables['configurations']} WHERE source_uuid = %s", array( $source_uuid ) )
				&& null !== $this->write( "DELETE FROM {$tables['secrets']} WHERE source_uuid = %s", array( $source_uuid ) )
				&& null !== $this->write( "DELETE FROM {$tables['sources']} WHERE id = %d AND readiness_state = 'quarantined'", array( $source_id ) );
			if ( ! $deleted ) {
				$this->rollback();
				return false;
			}
			return $this->commit();
		} catch ( Throwable $exception ) {
			$this->rollback();
			return false;
		}
	}

	/**
	 * The drafts of a source that nobody has edited, by item, as taking back would find them.
	 *
	 * A draft with a file that was copied into the Library counts as edited.
	 *
	 * @param int $source_id Source.
	 * @return array<int,true>|null
	 */
	public function untouched_drafts( int $source_id ): ?array {
		$tables = $this->tables();
		if ( null === $tables ) {
			return null;
		}
		if ( ! class_exists( 'Free_Library_Source_Draft_Service', false ) ) {
			require_once dirname( __DIR__ ) . '/services/class-free-library-source-draft-service.php';
		}
		$going = array();
		$after = 0;
		do {
			$works = $this->rows(
				"SELECT r.id, r.item_id, r.progress FROM {$tables['reservations']} r INNER JOIN {$tables['proposals']} p ON p.id = r.proposal_id WHERE p.source_id = %d AND r.reservation_state IN ( 'applied', 'withdrawing' ) AND r.id > %d ORDER BY r.id ASC LIMIT %d",
				array( $source_id, $after, self::COUNT_CHUNK )
			);
			if ( null === $works ) {
				return null;
			}
			$progress = array();
			foreach ( $works as $work ) {
				$after   = (int) $work['id'];
				$decoded = json_decode( (string) $work['progress'], true );
				if ( is_array( $decoded ) && ! isset( $decoded['target_item_id'] ) && (int) $work['item_id'] > 0 ) {
					$progress[ (int) $work['item_id'] ] = $decoded;
				}
			}
			if ( $progress ) {
				$ids      = array_keys( $progress );
				$in       = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );
				$items    = $this->rows( "SELECT id, status, content_revision, extra_data FROM {$tables['items']} WHERE id IN ( {$in} )", $ids );
				$versions = $this->rows( "SELECT id, item_id FROM {$tables['versions']} WHERE item_id IN ( {$in} )", $ids );
				$parts    = $this->rows( "SELECT parent_id, COUNT(*) AS parts FROM {$tables['items']} WHERE parent_id IN ( {$in} ) GROUP BY parent_id", $ids );
				$copied = $this->rows( "SELECT DISTINCT v.item_id FROM {$tables['links']} l INNER JOIN {$tables['versions']} v ON v.id = l.item_version_id WHERE l.link_mode = 'copied' AND v.item_id IN ( {$in} )", $ids );
				if ( null === $items || null === $versions || null === $parts || null === $copied ) {
					return null;
				}
				$copied = array_column( $copied, 'item_id', 'item_id' );
				$present = array();
				foreach ( $versions as $version ) {
					$present[ (int) $version['item_id'] ][] = (int) $version['id'];
				}
				$parts = array_column( $parts, 'parts', 'parent_id' );
				foreach ( $items as $item ) {
					$item_id = (int) $item['id'];
					if ( ! isset( $copied[ $item_id ] ) && Free_Library_Source_Draft_Service::untouched( $item, $progress[ $item_id ], $present[ $item_id ] ?? array(), (int) ( $parts[ $item_id ] ?? 0 ) ) ) {
						$going[ $item_id ] = true;
					}
				}
			}
		} while ( self::COUNT_CHUNK === count( $works ) );
		return $going;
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
			'sources'        => 'catalogue_sources',
			'configurations' => 'source_configurations',
			'secrets'        => 'source_secrets',
			'jobs'           => 'durable_jobs',
			'sessions'       => 'source_scan_sessions',
			'entries'        => 'source_scan_entries',
			'folders'        => 'source_folders',
			'objects'        => 'source_objects',
			'analyses'       => 'source_object_analyses',
			'ignores'        => 'source_ignores',
			'proposals'      => 'source_proposals',
			'members'        => 'source_proposal_objects',
			'reservations'   => 'source_apply_reservations',
			'links'          => 'source_links',
			'events'         => 'source_link_events',
			'items'          => 'items',
			'versions'       => 'item_versions',
			'check_runs'     => 'check_runs',
			'check_works'    => 'check_works',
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

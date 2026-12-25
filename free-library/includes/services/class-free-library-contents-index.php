<?php
/**
 * The index of published contents entries (ADR-0203).
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One row for each entry of the contents list that the page of an item shows, to
 * search by. The rows are a copy, never evidence: a row counts only while it
 * carries the hash of the list published now, so a list may change without
 * anything telling the index.
 */
final class Free_Library_Contents_Index {
	const HOOK = 'free_library_contents_index';
	// Lists that did not verify, as version ID => hash, so that each is tried once.
	const UNREADABLE = 'free_library_contents_index_unreadable';
	// Set once the table has been read. Until then, as between an update of the
	// plugin and its upgrade, nothing else may join it.
	const READY = 'free_library_contents_index_ready';
	// Lists in one cron run, and rows in one INSERT.
	const BATCH = 25;
	const ROWS  = 100;

	/**
	 * Listen for the cron event and the daily housekeeping.
	 */
	public static function register_hooks(): void {
		add_action( 'free_library_contents_index', array( self::class, 'run' ), 10, 0 );
		add_action( 'free_library_daily_gc', array( self::class, 'run' ), 10, 0 );
	}

	/** Whether the table is there. */
	public static function exists(): bool {
		global $wpdb;
		$table = (string) Free_Library_Database::instance()->get_table_name( 'version_toc_entries' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Asked once in an upgrade.
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}

	/**
	 * Ask for a run a minute from now, unless one is waiting.
	 */
	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_single_event( time() + 60, self::HOOK );
		}
	}

	/**
	 * Index a batch, and come back while some are left and the last run got somewhere.
	 */
	public static function run(): void {
		$result = ( new self() )->refresh( self::BATCH );
		if ( ! is_wp_error( $result ) && $result['done'] > 0 && $result['left'] > 0 ) {
			self::schedule();
		}
	}

	/**
	 * Write the rows of lists that have none for what is published now, and drop
	 * those of lists that are not, or no longer, the one their item shows.
	 *
	 * @param int $limit      Most lists to handle.
	 * @param int $version_id Only the item of this version, or 0 for all.
	 * @return array{done:int,left:int}|WP_Error
	 */
	public function refresh( int $limit = self::BATCH, int $version_id = 0 ): array|WP_Error {
		try {
			$stored     = get_option( self::UNREADABLE, array() );
			$unreadable = is_array( $stored ) ? $stored : array();
			$state      = $this->state( $version_id, $unreadable );
			if ( is_wp_error( $state ) ) {
				return $state;
			}
			if ( ! get_option( self::READY ) ) {
				update_option( self::READY, 1, true );
			}
			// A full look forgets the lists that are gone or were published again.
			$unreadable = $version_id > 0 ? $unreadable : $state['unreadable'];

			$done   = 0;
			$failed = 0;
			foreach ( array_slice( $state['due'], 0, max( 0, $limit ), true ) as $id => $listed ) {
				$unread = $this->reindex( $id, $listed, $unreadable );
				if ( is_wp_error( $unread ) ) {
					++$failed;
					continue;
				}
				if ( null !== $unread ) {
					$unreadable[ $id ] = $unread;
				}
				++$done;
			}
			if ( $unreadable !== $stored ) {
				update_option( self::UNREADABLE, $unreadable, false );
			}
			return 0 === $done && $failed > 0 ? $this->unavailable() : array(
				'done' => $done,
				'left' => count( $state['due'] ) - $done,
			);
		} catch ( Throwable $error ) {
			return $this->unavailable();
		}
	}

	/**
	 * Which versions have rows to write or to drop.
	 *
	 * @param int                   $version_id Only the item of this version, or 0 for all.
	 * @param array<array-key,mixed> $unreadable Lists that did not verify, as version ID => hash.
	 * @return array{due:array<int,bool>,unreadable:array<int,string>}|WP_Error Version ID => whether its list is to be written, and which of the unreadable lists are still there.
	 */
	private function state( int $version_id, array $unreadable ): array|WP_Error {
		$versions = $this->table( 'item_versions' );
		$one      = $version_id > 0 ? array( $versions, $version_id ) : array();
		$sql      = 'SELECT v.id, v.item_id, v.source_type, v.source_value, v.source_hash, v.is_encrypted, v.file_type, v.original_filename,
				v.language_code, v.is_primary, v.readiness_status, ' . free_library_toc_superseded_sql( 'v' ) . " AS superseded_by,
				i.language_code AS item_language, t.published_source_fingerprint, t.published_content_hash
			FROM %i t INNER JOIN %i v ON v.id = t.version_id INNER JOIN %i i ON i.id = v.item_id
			WHERE t.published_json IS NOT NULL AND TRIM(t.published_json) NOT IN ('', '[]')
				AND v.readiness_status = 'ready' AND " . Free_Library_Version_Withdrawal::sql_offered_predicate( 'v' )
			. ( $one ? ' AND v.item_id = (SELECT item_id FROM %i WHERE id = %d)' : '' );
		$lists    = $this->read( $sql, array( $this->table( 'version_tocs' ), $versions, $this->table( 'items' ), ...$one ) );
		if ( is_wp_error( $lists ) ) {
			return $lists;
		}
		// All rows of a version are written at once, so they carry one hash.
		$sql = 'SELECT e.version_id, MIN(e.content_hash) AS content_hash FROM %i e'
			. ( $one ? ' WHERE e.version_id IN (SELECT id FROM %i WHERE item_id = (SELECT item_id FROM %i WHERE id = %d))' : '' ) . ' GROUP BY e.version_id';
		$rows = $this->read( $sql, array( $this->table( 'version_toc_entries' ), ...( $one ? array( $versions, ...$one ) : array() ) ) );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}

		$by_item = array();
		$still   = array();
		foreach ( $lists as $list ) {
			if ( ( $unreadable[ (int) $list['id'] ] ?? null ) === $list['published_content_hash'] ) {
				$still[ (int) $list['id'] ] = (string) $list['published_content_hash'];
				continue;
			}
			$by_item[ (int) $list['item_id'] ][] = $list;
		}
		$shown = array();
		foreach ( $by_item as $versions_of_item ) {
			$list = free_library_first_fitting_toc_version( $versions_of_item, (string) $versions_of_item[0]['item_language'] );
			if ( null !== $list ) {
				$shown[ (int) $list['id'] ] = (string) $list['published_content_hash'];
			}
		}
		$due = array();
		foreach ( $rows as $row ) {
			$id = (int) $row['version_id'];
			if ( ! isset( $shown[ $id ] ) ) {
				$due[ $id ] = false;
			} elseif ( $shown[ $id ] === $row['content_hash'] ) {
				unset( $shown[ $id ] );
			}
		}
		return array(
			'due'        => $due + array_fill_keys( array_keys( $shown ), true ),
			'unreadable' => $still,
		);
	}

	/**
	 * Read rows, or say that they could not be read.
	 *
	 * @param string      $sql    Statement of fixed clauses and typed placeholders.
	 * @param list<mixed> $values Values for the placeholders.
	 * @return list<array<string,mixed>>|WP_Error
	 */
	private function read( string $sql, array $values ): array|WP_Error {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Over the plugin's own tables, see the parameter.
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, ...$values ), ARRAY_A );
		return is_array( $rows ) && '' === (string) $wpdb->last_error ? $rows : $this->unavailable();
	}

	/**
	 * Replace the rows of one version in a transaction of its own. The lock on
	 * the list keeps a publication from passing between the read and the write.
	 *
	 * @param int                    $version_id Version.
	 * @param bool                   $listed     Whether its list is to be written; if not, its rows are only dropped.
	 * @param array<array-key,mixed> $unreadable Lists that did not verify, as version ID => hash.
	 * @return string|WP_Error|null The hash of a list that does not verify, null otherwise.
	 */
	private function reindex( int $version_id, bool $listed, array $unreadable ): string|WP_Error|null {
		global $wpdb;
		// Committing inside somebody else's transaction would end it for them.
		if ( false !== Free_Library_Transaction_State::is_active( $wpdb ) || false === $wpdb->query( 'START TRANSACTION' ) ) {
			return $this->unavailable();
		}
		$connection = Free_Library_Transaction_State::connection( $wpdb );
		$committed  = false;
		try {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table.
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT published_json, published_content_hash FROM %i WHERE version_id = %d FOR UPDATE', $this->table( 'version_tocs' ), $version_id ) );
			if ( '' !== (string) $wpdb->last_error ) {
				return $this->unavailable();
			}
			if ( ! $listed ) {
				// A publication may have made it the list its item shows since the look.
				$now = $this->state( $version_id, $unreadable );
				if ( is_wp_error( $now ) || false !== ( $now['due'][ $version_id ] ?? null ) ) {
					return is_wp_error( $now ) ? $now : null;
				}
			}
			$json    = trim( (string) ( $row->published_json ?? '' ) );
			$hash    = (string) ( $row->published_content_hash ?? '' );
			$entries = '' === $json || '[]' === $json || ! $listed
				? array()
				: ( new Free_Library_Version_TOC_Service() )->verify_stored_entries( (string) $row->published_json, $hash );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table.
			if ( false === $wpdb->delete( $this->table( 'version_toc_entries' ), array( 'version_id' => $version_id ), array( '%d' ) )
				|| ! $this->insert( $version_id, $hash, $this->flatten( $entries ?? array() ) )
				|| Free_Library_Transaction_State::connection( $wpdb ) !== $connection
				|| false === $wpdb->query( 'COMMIT AND NO CHAIN NO RELEASE' ) ) {
				return $this->unavailable();
			}
			$committed = true;
			return null === $entries ? $hash : null;
		} finally {
			if ( ! $committed ) {
				$wpdb->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
				if ( Free_Library_Transaction_State::connection( $wpdb ) !== $connection ) {
					// Rows that WordPress repeated on a new connection stay, and would pass for the whole list.
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table.
					$wpdb->delete( $this->table( 'version_toc_entries' ), array( 'version_id' => $version_id ), array( '%d' ) );
				}
			}
		}
	}

	/**
	 * The entries of a tree, depth first.
	 *
	 * @param array<int,array<string,mixed>> $entries Verified tree.
	 * @return list<array<string,mixed>>
	 */
	private function flatten( array $entries ): array {
		$flat = array();
		foreach ( $entries as $entry ) {
			$flat[] = $entry;
			array_push( $flat, ...$this->flatten( $entry['children'] ) );
		}
		return $flat;
	}

	/**
	 * Store the rows of one list.
	 *
	 * @param int                       $version_id Version.
	 * @param string                    $hash       Hash of the list.
	 * @param list<array<string,mixed>> $entries    Entries in order.
	 * @return bool Whether all were stored.
	 */
	private function insert( int $version_id, string $hash, array $entries ): bool {
		global $wpdb;
		foreach ( array_chunk( $entries, self::ROWS, true ) as $chunk ) {
			$rows   = array();
			$values = array( $this->table( 'version_toc_entries' ) );
			foreach ( $chunk as $position => $entry ) {
				$names = array();
				foreach ( $entry['contributors'] as $contributor ) {
					array_push( $names, (string) $contributor['name'], (string) ( $contributor['display_name'] ?? '' ) );
				}
				$page  = (int) ( $entry['target']['page'] ?? 0 );
				$label = (string) ( $entry['target']['page_label'] ?? '' );
				array_push( $values, $version_id, $entry['id'], $position, $entry['label'], implode( "\n", array_unique( array_filter( $names, static fn( string $name ): bool => '' !== $name ) ) ) );
				if ( $page > 0 ) {
					$values[] = min( $page, 4294967295 );
				}
				if ( '' !== $label ) {
					$values[] = $label;
				}
				$values[] = $hash;
				$rows[]   = '(%d, %s, %d, %s, %s, ' . ( $page > 0 ? '%d' : 'NULL' ) . ', ' . ( '' !== $label ? '%s' : 'NULL' ) . ', %s)';
			}
			$sql = 'INSERT INTO %i (version_id, toc_entry_id, position, label, names, page, page_label, content_hash) VALUES ' . implode( ', ', $rows );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders -- Placeholders and NULLs only, matched to the values above.
			if ( false === $wpdb->query( $wpdb->prepare( $sql, $values ) ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * One of the plugin's tables.
	 *
	 * @param string $name Logical name.
	 */
	private function table( string $name ): string {
		return (string) Free_Library_Database::instance()->get_table_name( $name );
	}

	/**
	 * A failed read or write.
	 */
	private function unavailable(): WP_Error {
		return new WP_Error( 'toc_entries_unavailable', __( 'The contents entries are temporarily unavailable.', 'free-library' ), array( 'status' => 503 ) );
	}
}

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
 * One row for each published entry of a list that fits its file, to search by.
 * The rows are a copy, never evidence: a row counts only while it carries the
 * hash of the list published now, so a list may change without anything telling
 * the index.
 */
final class Free_Library_Contents_Index {
	const HOOK = 'free_library_contents_index';
	// Lists that did not verify, as version ID => hash, so that each is tried once.
	const UNREADABLE = 'free_library_contents_index_unreadable';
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
	 * those of lists that are no longer published or no longer fit their file.
	 *
	 * @param int $limit      Most lists to handle.
	 * @param int $version_id Only this version, or 0 for all.
	 * @return array{done:int,left:int}|WP_Error
	 */
	public function refresh( int $limit = self::BATCH, int $version_id = 0 ): array|WP_Error {
		try {
			$due = $this->due( $version_id );
			if ( is_wp_error( $due ) ) {
				return $due;
			}
			$stored     = get_option( self::UNREADABLE, array() );
			$unreadable = is_array( $stored ) ? $stored : array();
			$waiting    = array();
			$still      = array();
			foreach ( $due as $id => $hash ) {
				if ( '' !== $hash && ( $unreadable[ $id ] ?? null ) === $hash ) {
					$still[ $id ] = $hash;
					continue;
				}
				$waiting[] = $id;
			}
			// A full look forgets the lists that are gone or were published again.
			$unreadable = $version_id > 0 ? $unreadable : $still;

			$done   = 0;
			$failed = 0;
			foreach ( array_slice( $waiting, 0, max( 0, $limit ) ) as $id ) {
				$unread = $this->reindex( $id );
				if ( is_wp_error( $unread ) ) {
					++$failed;
					continue;
				}
				unset( $unreadable[ $id ] );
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
				'left' => count( $waiting ) - $done,
			);
		} catch ( Throwable $error ) {
			return $this->unavailable();
		}
	}

	/**
	 * Versions whose rows do not answer to their published list.
	 *
	 * @param int $version_id Only this version, or 0 for all.
	 * @return array<int,string>|WP_Error Version ID => hash of the list to write, or '' where rows are to go.
	 */
	private function due( int $version_id ): array|WP_Error {
		global $wpdb;
		$tocs      = $this->table( 'version_tocs' );
		$versions  = $this->table( 'item_versions' );
		$entries   = $this->table( 'version_toc_entries' );
		$published = "t.published_json IS NOT NULL AND TRIM(t.published_json) NOT IN ('', '[]')";
		$lists     = "SELECT v.id, v.source_type, v.source_value, v.source_hash, v.is_encrypted, v.file_type, v.original_filename,
				t.published_source_fingerprint, t.published_content_hash,
				EXISTS (SELECT 1 FROM %i e WHERE e.version_id = t.version_id) AS has_rows,
				EXISTS (SELECT 1 FROM %i e WHERE e.version_id = t.version_id AND e.content_hash = t.published_content_hash) AS is_current
			FROM %i t INNER JOIN %i v ON v.id = t.version_id WHERE {$published}" . ( $version_id > 0 ? ' AND t.version_id = %d' : '' ) . ' ORDER BY v.id';
		$gone      = "SELECT DISTINCT e.version_id FROM %i e
			WHERE NOT EXISTS (SELECT 1 FROM %i t INNER JOIN %i v ON v.id = t.version_id WHERE t.version_id = e.version_id AND {$published})" . ( $version_id > 0 ? ' AND e.version_id = %d' : '' );
		$one       = $version_id > 0 ? array( $version_id ) : array();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Fixed clauses and typed placeholders over the plugin's own tables.
		$rows = $wpdb->get_results( $wpdb->prepare( $lists, $entries, $entries, $tocs, $versions, ...$one ) );
		if ( ! is_array( $rows ) || '' !== (string) $wpdb->last_error ) {
			return $this->unavailable();
		}
		$due = array();
		foreach ( $rows as $row ) {
			$fits = $this->fits( $row, (string) $row->published_source_fingerprint );
			if ( $fits && ! (int) $row->is_current ) {
				$due[ (int) $row->id ] = (string) $row->published_content_hash;
			} elseif ( ! $fits && (int) $row->has_rows ) {
				$due[ (int) $row->id ] = '';
			}
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- As above.
		$rows = $wpdb->get_results( $wpdb->prepare( $gone, $entries, $tocs, $versions, ...$one ) );
		if ( ! is_array( $rows ) || '' !== (string) $wpdb->last_error ) {
			return $this->unavailable();
		}
		foreach ( $rows as $row ) {
			$due[ (int) $row->version_id ] = '';
		}
		return $due;
	}

	/**
	 * Whether a list was made from the file its version has now.
	 *
	 * @param object $version     Version row.
	 * @param string $fingerprint Fingerprint the list was published with.
	 */
	private function fits( object $version, string $fingerprint ): bool {
		return hash_equals( $fingerprint, ( new Free_Library_Version_TOC_Service() )->source_fingerprint( $version ) );
	}

	/**
	 * Replace the rows of one version in a transaction of its own. The lock on
	 * the list keeps a publication from passing between the read and the write.
	 *
	 * @param int $version_id Version.
	 * @return string|WP_Error|null The hash of a list that does not verify, null otherwise.
	 */
	private function reindex( int $version_id ): string|WP_Error|null {
		global $wpdb;
		// Committing inside somebody else's transaction would end it for them.
		if ( false !== Free_Library_Transaction_State::is_active( $wpdb ) || false === $wpdb->query( 'START TRANSACTION' ) ) {
			return $this->unavailable();
		}
		$committed = false;
		try {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table.
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT published_json, published_content_hash, published_source_fingerprint FROM %i WHERE version_id = %d FOR UPDATE', $this->table( 'version_tocs' ), $version_id ) );
			if ( '' !== (string) $wpdb->last_error ) {
				return $this->unavailable();
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table.
			$version = $wpdb->get_row( $wpdb->prepare( 'SELECT id, source_type, source_value, source_hash, is_encrypted, file_type, original_filename FROM %i WHERE id = %d', $this->table( 'item_versions' ), $version_id ) );
			if ( '' !== (string) $wpdb->last_error ) {
				return $this->unavailable();
			}
			$json    = trim( (string) ( $row->published_json ?? '' ) );
			$hash    = (string) ( $row->published_content_hash ?? '' );
			$entries = '' === $json || '[]' === $json || ! is_object( $version ) || ! $this->fits( $version, (string) $row->published_source_fingerprint )
				? array()
				: ( new Free_Library_Version_TOC_Service() )->verify_stored_entries( (string) $row->published_json, $hash );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table.
			if ( false === $wpdb->delete( $this->table( 'version_toc_entries' ), array( 'version_id' => $version_id ), array( '%d' ) )
				|| ! $this->insert( $version_id, $hash, $this->flatten( $entries ?? array() ) )
				|| false === $wpdb->query( 'COMMIT' ) ) {
				return $this->unavailable();
			}
			$committed = true;
			return null === $entries ? $hash : null;
		} finally {
			if ( ! $committed ) {
				$wpdb->query( 'ROLLBACK' );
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

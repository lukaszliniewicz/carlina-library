<?php
/**
 * Stored lookups and borrowed credits of authors (ADR-0228).
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Database' ) ) {
	require_once dirname( __DIR__ ) . '/class-free-library-database.php';
}
if ( ! class_exists( 'Free_Library_Person_Name' ) ) {
	require_once __DIR__ . '/class-free-library-person-name.php';
}
if ( ! class_exists( 'Free_Library_Policy_Service' ) ) {
	require_once __DIR__ . '/class-free-library-policy-service.php';
}

/**
 * Read and write author_lookups and authors.borrowed through checked queries.
 */
final class Free_Library_People_Lookup_Store {
	const STATES = array( 'waiting', 'none', 'taken', 'dismissed', 'failed' );

	/** Whether an upgrade has made the table and the column. */
	public static function exists(): bool {
		global $wpdb;
		$database = Free_Library_Database::instance();
		$table    = (string) $database->get_table_name( 'author_lookups' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Asked once in an upgrade.
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) )
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Asked once in an upgrade.
			&& 'borrowed' === $wpdb->get_var( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', (string) $database->get_table_name( 'authors' ), 'borrowed' ) );
	}

	/**
	 * One stored lookup row, or null when there is none.
	 *
	 * @param int $author_id Author ID.
	 * @return array<string,mixed>|null
	 */
	public function row( int $author_id ): ?array {
		global $wpdb;
		$row = $this->read( 'SELECT state, found, looked_at, try_again_at FROM %i WHERE author_id = %d', array( $this->table(), $author_id ) );
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Current lookup state of one author.
	 *
	 * @param int $author_id Author ID.
	 */
	public function state( int $author_id ): string {
		$row = $this->row( $author_id );
		return is_array( $row ) && in_array( $row['state'], self::STATES, true ) ? $row['state'] : 'new';
	}

	/**
	 * Store one lookup state with its first suggestions or found candidates.
	 *
	 * @param int                       $author_id   Author ID.
	 * @param string                    $state       One of STATES.
	 * @param array<string,mixed>|null  $found       Bounded candidates to keep.
	 * @param string|null               $try_again_at UTC datetime for a pause.
	 * @param bool                      $unsettled   Leave what somebody has taken over or put away as it is.
	 */
	public function set( int $author_id, string $state, ?array $found = null, ?string $try_again_at = null, bool $unsettled = false ): bool {
		global $wpdb;
		if ( $author_id < 1 || ! in_array( $state, self::STATES, true ) ) {
			return false;
		}
		$json = null === $found ? null : wp_json_encode( $found );
		if ( null !== $found && ! is_string( $json ) ) {
			return false;
		}
		$now = current_time( 'mysql', true );
		// One statement, so that nobody can put the person away between a look and the write. The state is last: the other columns ask for the old one.
		$onto = $unsettled
			? "found = IF(state IN ('taken', 'dismissed'), found, VALUES(found)), looked_at = IF(state IN ('taken', 'dismissed'), looked_at, VALUES(looked_at)), try_again_at = IF(state IN ('taken', 'dismissed'), try_again_at, VALUES(try_again_at)), state = IF(state IN ('taken', 'dismissed'), state, VALUES(state))"
			: 'state = VALUES(state), found = VALUES(found), looked_at = VALUES(looked_at), try_again_at = VALUES(try_again_at)';
		$sql  = $wpdb->prepare(
			"INSERT INTO %i (author_id, state, found, looked_at, try_again_at) VALUES (%d, %s, NULLIF(%s, ''), %s, NULLIF(%s, '')) ON DUPLICATE KEY UPDATE {$onto}", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- One of the two fixed lists above.
			$this->table(),
			$author_id,
			$state,
			(string) $json,
			$now,
			(string) $try_again_at
		);
		if ( ! is_string( $sql ) || '' === $sql ) {
			return false;
		}
		$done             = $wpdb->query( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared and admitted immediately above.
		return false !== $done && '' === (string) $wpdb->last_error;
	}

	/**
	 * Forget one author's lookup row.
	 *
	 * @param int $author_id Author ID.
	 */
	public function forget( int $author_id ): bool {
		global $wpdb;
		if ( $author_id < 1 ) {
			return false;
		}
		$done = $wpdb->delete( $this->table(), array( 'author_id' => $author_id ), array( '%d' ) );
		return is_int( $done ) && $done >= 0 && '' === (string) $wpdb->last_error;
	}

	/**
	 * What was borrowed for one author: photo, bio and Wikidata number.
	 *
	 * @param int $author_id Author ID.
	 * @return array<string,mixed>|null Null when it could not be read, and so must not be written either.
	 */
	public function borrowed( int $author_id ): ?array {
		$row = $this->read( 'SELECT borrowed FROM %i WHERE id = %d', array( $this->authors_table(), $author_id ) );
		if ( null === $row ) {
			return null;
		}
		$decoded = json_decode( (string) ( $row['borrowed'] ?? '' ), true );
		return is_array( $decoded ) ? $decoded : array();
	}

	/**
	 * Save the borrowed record on the author's row.
	 *
	 * @param int                      $author_id Author ID.
	 * @param array<string,mixed>      $borrowed  Whole borrowed record.
	 * @param array<string,mixed>|null $columns   Other author columns to write in the same update.
	 */
	public function save_author( int $author_id, array $borrowed, ?array $columns = null ): bool {
		global $wpdb;
		if ( $author_id < 1 ) {
			return false;
		}
		$json = wp_json_encode( $borrowed );
		if ( ! is_string( $json ) ) {
			return false;
		}
		$values               = $columns ?? array();
		$values['borrowed']   = $json;
		$values['date_modified'] = current_time( 'mysql' );
		$done                 = $wpdb->update( $this->authors_table(), $values, array( 'id' => $author_id ) );
		return false !== $done && '' === (string) $wpdb->last_error;
	}

	/**
	 * One page of the authors waiting for a pick, with their first two candidates. Whoever the current reader is not told
	 * of, since only private works of others name them, is left out.
	 *
	 * @param int $page     One-based page.
	 * @param int $per_page Page size, at most 50.
	 * @return list<array<string,mixed>>
	 */
	public function waiting( int $page = 1, int $per_page = 20 ): array {
		global $wpdb;
		$per_page = max( 1, min( 50, $per_page ) );
		$offset   = ( max( 1, $page ) - 1 ) * $per_page;
		$waiting  = $this->told_waiting();
		$rows     = $this->read( 'SELECT a.id, a.name, a.slug, l.found ' . $waiting['sql'] . ' ORDER BY a.id ASC LIMIT %d OFFSET %d', array_merge( $waiting['params'], array( $per_page, $offset ) ), true );
		$out  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$found      = json_decode( (string) ( $row['found'] ?? '' ), true );
			$candidates = is_array( $found ) && is_array( $found['candidates'] ?? null ) ? array_slice( $found['candidates'], 0, 2 ) : array();
			$out[]      = array(
				'id'         => (int) $row['id'],
				'name'       => (string) $row['name'],
				'slug'       => (string) $row['slug'],
				'candidates' => $candidates,
			);
		}
		return $out;
	}

	/** How many of those who wait the current reader is told of, or null when that could not be read. */
	public function count_waiting(): ?int {
		$waiting = $this->told_waiting();
		$row     = $this->read( 'SELECT COUNT(*) AS total ' . $waiting['sql'], $waiting['params'] );
		return isset( $row['total'] ) ? (int) $row['total'] : null;
	}

	/**
	 * Those who wait and of whom the current reader is told.
	 *
	 * @return array{sql:string,params:list<mixed>}
	 */
	private function told_waiting(): array {
		$told = Free_Library_Policy_Service::told_authors_sql( 'a' );
		return array(
			'sql'    => 'FROM %i l INNER JOIN %i a ON a.id = l.author_id WHERE l.state = %s' . ( null === $told ? '' : ' AND ' . $told['sql'] ),
			'params' => array_merge( array( $this->table(), $this->authors_table(), 'waiting' ), null === $told ? array() : $told['query_params'] ),
		);
	}

	/**
	 * Numbers of the job's progress.
	 *
	 * @return array{looked_at:int,taken:int,waiting:int,none:int,left:int}|null Null on a failed read.
	 */
	public function progress(): ?array {
		global $wpdb;
		$sql = $wpdb->prepare(
			'SELECT state, COUNT(*) AS total FROM %i GROUP BY state',
			$this->table()
		);
		$rows = $this->read( $sql ?? '', array(), true );
		if ( null === $rows ) {
			return null;
		}
		$counts = array(
			'looked_at' => 0,
			'taken'     => 0,
			'waiting'   => 0,
			'none'      => 0,
			'left'      => 0,
		);
		foreach ( $rows as $row ) {
			$total = (int) ( $row['total'] ?? 0 );
			if ( 'failed' === (string) $row['state'] ) {
				continue; // Nobody answered about these, so they are among those who are left.
			}
			$counts['looked_at'] += $total;
			if ( isset( $counts[ (string) $row['state'] ] ) ) {
				$counts[ (string) $row['state'] ] += $total;
			}
		}
		$left = $this->count_left();
		if ( null === $left ) {
			return null;
		}
		$counts['left'] = $left;
		return $counts;
	}

	/**
	 * Eligible authors who were not looked up yet, or without an answer, after a cursor.
	 *
	 * @param int $after_id Last author ID passed.
	 * @param int $limit    Page size.
	 * @return list<array<string,mixed>>|null Null on a failed read.
	 */
	public function next_authors( int $after_id, int $limit ): ?array {
		$parts = $this->selection( $after_id, $limit );
		return $this->read( $parts['sql'], $parts['params'], true );
	}

	/**
	 * How many eligible authors are still to be looked up.
	 */
	public function count_left(): ?int {
		global $wpdb;
		$parts = $this->selection( 0, 1, true );
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Fixed SQL fragments and typed placeholders from selection().
		$sql   = $wpdb->prepare( 'SELECT COUNT(*) AS total FROM (' . $parts['sql'] . ') AS left_authors', ...$parts['params'] );
		$rows  = $this->read( $sql ?? '', array(), true );
		return is_array( $rows ) && isset( $rows[0]['total'] ) ? (int) $rows[0]['total'] : null;
	}

	/**
	 * Shared selection of published authors who need a first look.
	 *
	 * @param int  $after_id Last author ID passed.
	 * @param int  $limit    Maximum rows.
	 * @param bool $count    When true, no LIMIT or cursor.
	 * @return array{sql:string,params:list<int|string>}
	 */
	private function selection( int $after_id, int $limit, bool $count = false ): array {
		global $wpdb;
		$authors = $this->authors_table();
		$lookups = $this->table();
		$items   = (string) Free_Library_Database::instance()->get_table_name( 'items' );
		$rels    = (string) Free_Library_Database::instance()->get_table_name( 'item_author_relationships' );
		$extra   = '';
		$known_params = array();
		if ( class_exists( 'Free_Library_Own_Works', false ) && Free_Library_Own_Works::are_kept() ) {
			$known = Free_Library_Own_Works::known_sql( 'i', 0 );
			if ( is_array( $known ) ) {
				$extra        = ' AND ' . $known['sql'];
				$known_params = $known['query_params'];
			}
		}
		$sql = 'SELECT a.id, a.name, a.slug FROM %i a
            LEFT JOIN %i l ON l.author_id = a.id
            WHERE (l.author_id IS NULL OR l.state = %s)
              AND a.entity_type = %s
              AND COALESCE(a.network_user_id, 0) = 0
              AND (COALESCE(a.photo_path, %s) = %s OR COALESCE(a.bio, %s) = %s)
              AND EXISTS (
                SELECT 1 FROM %i r INNER JOIN %i i ON i.id = r.item_id
                WHERE r.author_id = a.id AND r.author_role = %s
                  AND i.status = %s AND i.is_unlisted = 0 AND i.visibility <> %s' . $extra . '
                  AND (COALESCE(i.parent_id, 0) = 0 OR EXISTS (SELECT 1 FROM %i p WHERE p.id = i.parent_id AND p.status = %s AND p.is_unlisted = 0 AND p.visibility <> %s))
              )';
		$params = array_merge(
			array( $authors, $lookups, 'failed', 'person', '', '', '', '', $rels, $items, 'author', 'publish', 'private' ),
			$known_params,
			array( $items, 'publish', 'private' )
		);
		if ( ! $count ) {
			$sql    .= ' AND a.id > %d ORDER BY a.id ASC LIMIT %d';
			$params[] = max( 0, $after_id );
			$params[] = max( 1, min( 100, $limit ) );
		}
		return array( 'sql' => $sql, 'params' => $params );
	}

	/**
	 * One prepared read, returning null when the database failed.
	 *
	 * @param string       $template SQL template with %i, %s, %d placeholders.
	 * @param list<mixed>  $params   Values in order.
	 * @param bool         $many     Whether to return all rows.
	 * @return array<string,mixed>|list<array<string,mixed>>|null
	 */
	private function read( string $template, array $params = array(), bool $many = false ) {
		global $wpdb;
		if ( '' === $template ) {
			return null;
		}
		$sql = array() === $params ? $template : ( $wpdb->prepare( $template, ...$params ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared immediately before use.
		if ( ! is_string( $sql ) || '' === $sql ) {
			return null;
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared and admitted immediately above.
		$result = $many ? $wpdb->get_results( $sql, ARRAY_A ) : $wpdb->get_row( $sql, ARRAY_A );
		return '' === (string) $wpdb->last_error ? $result : null;
	}

	/** Name of the author_lookups table. */
	private function table(): string {
		return (string) Free_Library_Database::instance()->get_table_name( 'author_lookups' );
	}

	/** Name of the authors table. */
	public function authors_table_name(): string {
		return $this->authors_table();
	}

	/** Name of the authors table internally. */
	private function authors_table(): string {
		return (string) Free_Library_Database::instance()->get_table_name( 'authors' );
	}
}

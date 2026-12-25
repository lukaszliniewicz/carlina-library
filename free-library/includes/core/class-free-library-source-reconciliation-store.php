<?php
/**
 * What a completed scan left behind: files that were not seen, and links whose file is gone or changed.
 *
 * ADR-0183. This store reads, and marks which files are there and which are
 * not. Links change only through the link store, one at a time.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/trait-free-library-source-store.php';

foreach (
	array(
		'Free_Library_Source_Scan_Store'            => 'class-free-library-source-scan-store.php',
		'Free_Library_Source_Object_Analysis_Store' => 'class-free-library-source-object-analysis-store.php',
		'Free_Library_Source_Link_Store'            => 'class-free-library-source-link-store.php',
		'Free_Library_Bibliographic_Identifiers'    => 'class-free-library-bibliographic-identifiers.php',
	) as $free_library_class => $free_library_file
) {
	if ( ! class_exists( $free_library_class, false ) ) {
		require_once __DIR__ . '/' . $free_library_file;
	}
}
unset( $free_library_class, $free_library_file );

/**
 * Database side of reconciliation.
 */
final class Free_Library_Source_Reconciliation_Store {
	use Free_Library_Source_Store;

	const SCHEMA_VERSION        = 1;
	const SOURCE_SCHEMA_VERSION = 14;
	const MAX_COUNT             = 9007199254740991;
	const MAX_PAGE_SIZE         = 100;
	/** The link store's same_content rule. A file that was too large or too slow for a full hash is told by its samples. */
	const SAME_CONTENT_SQL = 'COALESCE( COALESCE(a.size_bytes, -1) = COALESCE(l.accepted_size_bytes, -1) AND ( ( l.accepted_full_hash IS NOT NULL AND ( a.full_hash = l.accepted_full_hash OR ( a.full_hash IS NULL AND ( l.accepted_sample_fingerprint IS NULL OR a.sample_fingerprint = l.accepted_sample_fingerprint ) ) ) ) OR ( l.accepted_full_hash IS NULL AND l.accepted_sample_fingerprint IS NOT NULL AND a.sample_fingerprint = l.accepted_sample_fingerprint ) ), 0 )';
	/** Most links in one page of the list, and in one read. */
	const MAX_LIST_SIZE = 200;
	/** The states of the list and the link states behind them. */
	const LIST_STATES = array(
		'gone'    => 'missing',
		'changed' => 'held',
	);

	/**
	 * One completed scan, as the marks it leads to are recorded.
	 *
	 * @param string $scan_ref Scan reference.
	 * @return array<string,mixed> With `scan`: id, source_uuid and created_by.
	 */
	public function scan( string $scan_ref ): array {
		$found = $this->completed_scan( $scan_ref );
		if ( isset( $found['failure'] ) ) {
			return $found['failure'];
		}
		return self::success(
			array(
				'scan' => array(
					'id'          => $found['id'],
					'source_uuid' => $found['source_uuid'],
					'created_by'  => $found['created_by'],
				),
			)
		);
	}

	/**
	 * Record that files were not seen but are there: they count as seen when the scan ended.
	 *
	 * @param string $scan_ref   Scan reference.
	 * @param int[]  $object_ids At most a page of objects.
	 * @return array<string,mixed>
	 */
	public function saw( string $scan_ref, array $object_ids ): array {
		if ( ! self::valid_ids( $object_ids ) ) {
			return self::failure( 'invalid_request' );
		}
		$scan = $this->completed_scan( $scan_ref );
		if ( isset( $scan['failure'] ) ) {
			return $scan['failure'];
		}
		$timestamp = $this->now();
		if ( null === $timestamp ) {
			return self::failure( 'transient_failure', 'unavailable' );
		}
		if ( array() === $object_ids ) {
			return self::success();
		}
		$in      = self::placeholders( '%d', $object_ids );
		$written = $this->write(
			"UPDATE {$this->table_prefix}source_objects SET last_observed_at = %s, updated_at = %s WHERE source_id = %d AND observation_state = 'available' AND last_observed_at < %s AND id IN ( {$in} )",
			array_merge( array( $scan['completed_at'], $timestamp, $scan['source_id'], $scan['created_at'] ), array_values( $object_ids ) )
		);
		return null === $written ? self::failure( 'transient_failure', 'unavailable' ) : self::success();
	}

	/**
	 * Mark files missing that the scan did not see and that were then not found.
	 *
	 * Only files that are still unseen, and only while no newer scan has been
	 * at the source. The observation revision stays.
	 *
	 * @param string $scan_ref   Scan reference.
	 * @param int[]  $object_ids At most a page of objects.
	 * @return array<string,mixed> A `superseded` conflict when a newer scan is active or has ended.
	 */
	public function mark_absent( string $scan_ref, array $object_ids ): array {
		if ( ! self::valid_ids( $object_ids ) ) {
			return self::failure( 'invalid_request' );
		}
		$scan = $this->completed_scan( $scan_ref );
		if ( isset( $scan['failure'] ) ) {
			return $scan['failure'];
		}
		$timestamp = $this->now();
		if ( null === $timestamp ) {
			return self::failure( 'transient_failure', 'unavailable' );
		}
		if ( array() === $object_ids ) {
			return self::success();
		}
		if ( ! $this->begin_transaction() ) {
			return self::failure( 'transient_failure', 'unavailable' );
		}
		try {
			$locked = $this->row( "SELECT configuration_generation FROM {$this->table_prefix}catalogue_sources WHERE id = %d LIMIT 1 FOR UPDATE", array( $scan['source_id'] ) );
			if ( ! is_array( $locked ) ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}
			if ( (int) $locked['configuration_generation'] !== $scan['generation'] ) {
				return $this->abort( 'superseded', 'conflict' );
			}
			$newer = $this->row( Free_Library_Source_Scan_Store::superseding_scan_sql( $this->table_prefix . 'source_scan_sessions' ), array( $scan['source_id'], $scan['id'], $scan['completed_at'] ) );
			if ( false === $newer ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}
			if ( null !== $newer ) {
				return $this->abort( 'superseded', 'conflict' );
			}
			$in      = self::placeholders( '%d', $object_ids );
			$written = $this->write(
				"UPDATE {$this->table_prefix}source_objects SET observation_state = 'missing', updated_at = %s WHERE source_id = %d AND observation_state = 'available' AND last_observed_at < %s AND id IN ( {$in} )",
				array_merge( array( $timestamp, $scan['source_id'], $scan['created_at'] ), array_values( $object_ids ) )
			);
			if ( null === $written || ! $this->commit() ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}
			return self::success();
		} catch ( Throwable $exception ) {
			return $this->abort( 'transient_failure', 'unavailable' );
		}
	}

	/**
	 * Which of some absent files have their content in another file of the source.
	 *
	 * The other file was seen by the scan and belongs to no link. Where there
	 * is no full hash, nothing is recognised.
	 *
	 * @param string $scan_ref   Scan reference.
	 * @param int[]  $object_ids At most a page of objects.
	 * @return array<string,mixed> With `moved`, the ids among them.
	 */
	public function moved_to( string $scan_ref, array $object_ids ): array {
		if ( ! self::valid_ids( $object_ids ) ) {
			return self::failure( 'invalid_request' );
		}
		$scan = $this->completed_scan( $scan_ref );
		if ( isset( $scan['failure'] ) ) {
			return $scan['failure'];
		}
		if ( array() === $object_ids ) {
			return self::success( array( 'moved' => array() ) );
		}
		$in   = self::placeholders( '%d', $object_ids );
		$rows = $this->rows(
			"SELECT o.id FROM {$this->table_prefix}source_objects o INNER JOIN {$this->table_prefix}source_object_analyses a ON a.source_object_id = o.id AND a.observation_revision = o.observation_revision WHERE o.source_id = %d AND o.id IN ( {$in} ) AND a.full_hash IS NOT NULL AND EXISTS (SELECT 1 FROM {$this->table_prefix}source_object_analyses b INNER JOIN {$this->table_prefix}source_objects t ON t.id = b.source_object_id AND t.observation_revision = b.observation_revision WHERE b.full_hash = a.full_hash AND b.size_bytes = a.size_bytes AND b.analyser_version = %d AND b.state <> 'started' AND t.id <> o.id AND t.source_id = o.source_id AND t.observation_state = 'available' AND t.last_observed_at >= %s AND NOT EXISTS (SELECT 1 FROM {$this->table_prefix}source_links l WHERE l.source_object_id = t.id))",
			array_merge( array( $scan['source_id'] ), array_values( $object_ids ), array( Free_Library_Source_Object_Analysis_Store::ANALYSER_VERSION, $scan['created_at'] ) )
		);
		return null === $rows ? self::failure( 'transient_failure', 'unavailable' ) : self::success(
			array(
				'moved' => array_map( 'intval', array_column( $rows, 'id' ) ),
			)
		);
	}

	/**
	 * How many files a source holds.
	 *
	 * @param string $source_uuid Source uuid.
	 * @return array<string,mixed> With `size`.
	 */
	public function source_size( string $source_uuid ): array {
		$source_id = $this->source_id( $source_uuid );
		if ( is_array( $source_id ) ) {
			return $source_id;
		}
		$row  = $this->row( "SELECT COUNT(*) AS size FROM {$this->table_prefix}source_objects WHERE source_id = %d AND observation_state = 'available'", array( $source_id ) );
		$size = is_array( $row ) ? self::count_int( $row['size'] ?? null ) : null;
		return null === $size ? self::failure( 'transient_failure', 'unavailable' ) : self::success( array( 'size' => $size ) );
	}

	/**
	 * One page of links whose file is marked missing: those not yet marked, and
	 * marked ones whose content is now in another file.
	 *
	 * Each comes with the file to point it at, or null: one with the size and
	 * full hash last seen in the missing file, else with the accepted ones, seen
	 * by the newest completed scan and linked to nothing. One with the same name comes first, then the oldest, and no file
	 * is given to two links of a page.
	 *
	 * @param string $source_uuid Source uuid.
	 * @param int    $after_id    Last link of the page before, or 0.
	 * @param int    $limit       Most links.
	 * @return array<string,mixed> With `links` and `next_after_id`.
	 */
	public function lost_links( string $source_uuid, int $after_id, int $limit ): array {
		if ( $after_id < 0 || $limit < 1 || $limit > self::MAX_PAGE_SIZE ) {
			return self::failure( 'invalid_request' );
		}
		$source_id = $this->source_id( $source_uuid );
		if ( is_array( $source_id ) ) {
			return $source_id;
		}
		$newest = $this->row( "SELECT created_at FROM {$this->table_prefix}source_scan_sessions WHERE source_id = %d AND lifecycle_state = 'completed' ORDER BY completed_at DESC, id DESC LIMIT 1", array( $source_id ) );
		if ( false === $newest ) {
			return self::failure( 'transient_failure', 'unavailable' );
		}
		// Without a completed scan no file is known to be there.
		$since  = (string) ( $newest['created_at'] ?? '9999-12-31 00:00:00' );
		$match  = "FROM {$this->table_prefix}source_object_analyses b INNER JOIN {$this->table_prefix}source_objects t ON t.id = b.source_object_id AND t.observation_revision = b.observation_revision WHERE b.analyser_version = %d AND b.state <> 'started' AND t.source_id = %d AND t.observation_state = 'available' AND t.last_observed_at >= %s AND NOT EXISTS (SELECT 1 FROM {$this->table_prefix}source_links k WHERE k.source_object_id = t.id)";
		$values = array( Free_Library_Source_Object_Analysis_Store::ANALYSER_VERSION, $source_id, $since );
		$rows   = $this->rows(
			"SELECT l.id, l.link_uuid, l.revision, l.link_state, l.link_mode, l.accepted_full_hash, l.accepted_size_bytes, a.full_hash, a.size_bytes, o.display_name FROM {$this->table_prefix}source_links l INNER JOIN {$this->table_prefix}source_objects o ON o.id = l.source_object_id LEFT JOIN {$this->table_prefix}source_object_analyses a ON a.source_object_id = o.id AND a.observation_revision = o.observation_revision WHERE l.source_id = %d AND l.id > %d AND o.observation_state = 'missing' AND ( l.link_state <> 'missing' OR EXISTS (SELECT 1 {$match} AND b.full_hash = a.full_hash AND b.size_bytes = a.size_bytes) OR EXISTS (SELECT 1 {$match} AND b.full_hash = l.accepted_full_hash AND b.size_bytes = l.accepted_size_bytes) ) ORDER BY l.id ASC LIMIT %d",
			array_merge( array( $source_id, $after_id ), $values, $values, array( $limit ) )
		);
		if ( null === $rows ) {
			return self::failure( 'transient_failure', 'unavailable' );
		}
		$links = array();
		$taken = array();
		foreach ( $rows as $row ) {
			$without = $taken ? ' AND t.id NOT IN ( ' . self::placeholders( '%d', $taken ) . ' )' : '';
			$found   = null;
			// A held file may have moved with its new content, so what was last seen in it comes before what was accepted.
			foreach ( array( array( $row['full_hash'], $row['size_bytes'] ), array( $row['accepted_full_hash'], $row['accepted_size_bytes'] ) ) as list( $hash, $size ) ) {
				if ( null === $hash || null === $size || null !== $found ) {
					continue;
				}
				$found = $this->row(
					"SELECT t.id, t.observation_revision, t.etag_fingerprint, b.size_bytes, b.sample_fingerprint, b.full_hash {$match} AND b.full_hash = %s AND b.size_bytes = %d{$without} ORDER BY CASE WHEN t.display_name = %s THEN 0 ELSE 1 END, t.id ASC LIMIT 1",
					array_merge( $values, array( (string) $hash, (int) $size ), $taken, array( (string) $row['display_name'] ) )
				);
				if ( false === $found ) {
					return self::failure( 'transient_failure', 'unavailable' );
				}
			}
			if ( null !== $found ) {
				$taken[] = (int) $found['id'];
			}
			// A copied file is followed where it moved, so that it is not offered again, and is left alone otherwise.
			if ( null === $found && 'copied' === $row['link_mode'] ) {
				continue;
			}
			$links[] = array(
				'link_uuid' => (string) $row['link_uuid'],
				'revision'  => (int) $row['revision'],
				'state'     => (string) $row['link_state'],
				'target'    => null === $found ? null : array(
					'object_id' => (int) $found['id'],
					'evidence'  => self::evidence( $found ),
				),
			);
		}
		return self::success(
			array(
				'links'         => $links,
				'next_after_id' => count( $rows ) === $limit ? (int) $rows[ $limit - 1 ]['id'] : null,
			)
		);
	}

	/**
	 * One page of links whose file is there and analysed as it is now, and that
	 * are marked missing or held, or are current, in place and of other content
	 * than was accepted.
	 *
	 * @param string $source_uuid Source uuid.
	 * @param int    $after_id    Last link of the page before, or 0.
	 * @param int    $limit       Most links.
	 * @return array<string,mixed> With `links`, as read() gives them, and `next_after_id`.
	 */
	public function changed_links( string $source_uuid, int $after_id, int $limit ): array {
		if ( $after_id < 0 || $limit < 1 || $limit > self::MAX_PAGE_SIZE ) {
			return self::failure( 'invalid_request' );
		}
		$source_id = $this->source_id( $source_uuid );
		if ( is_array( $source_id ) ) {
			return $source_id;
		}
		$rows = $this->rows(
			$this->link_select() . " AND l.source_id = %d AND l.id > %d AND o.observation_state = 'available' AND a.size_bytes IS NOT NULL AND ( l.link_state IN ( 'missing', 'held' ) OR NOT " . self::SAME_CONTENT_SQL . " OR ( COALESCE(l.accepted_etag_fingerprint, '') <> COALESCE(o.etag_fingerprint, '') AND ( a.full_hash IS NOT NULL OR l.accepted_full_hash IS NULL ) ) ) ORDER BY l.id ASC LIMIT %d",
			array( Free_Library_Source_Object_Analysis_Store::ANALYSER_VERSION, $source_id, $after_id, $limit )
		);
		if ( null === $rows ) {
			return self::failure( 'transient_failure', 'unavailable' );
		}
		return self::success(
			array(
				'links'         => array_map( array( self::class, 'link' ), $rows ),
				'next_after_id' => count( $rows ) === $limit ? (int) $rows[ $limit - 1 ]['id'] : null,
			)
		);
	}

	/**
	 * What a source has for a person to look at.
	 *
	 * @param string $source_uuid Source uuid.
	 * @return array<string,mixed> With `links`: `gone`, `changed` and `unseen`, the files
	 *         last seen before the newest completed scan began.
	 */
	public function summary( string $source_uuid ): array {
		$source_id = $this->source_id( $source_uuid );
		if ( is_array( $source_id ) ) {
			return $source_id;
		}
		$counts = $this->state_counts( $source_uuid );
		$row    = $this->row(
			"SELECT COUNT(*) AS unseen FROM {$this->table_prefix}source_objects o WHERE o.source_id = %d AND o.observation_state = 'available' AND o.last_observed_at < (SELECT ss.created_at FROM {$this->table_prefix}source_scan_sessions ss WHERE ss.source_id = %d AND ss.lifecycle_state = 'completed' ORDER BY ss.completed_at DESC, ss.id DESC LIMIT 1)",
			array( $source_id, $source_id )
		);
		$unseen = is_array( $row ) ? self::count_int( $row['unseen'] ?? null ) : null;
		return null === $counts || null === $unseen ? self::failure( 'transient_failure', 'unavailable' ) : self::success( array( 'links' => $counts + array( 'unseen' => $unseen ) ) );
	}

	/**
	 * One page of the links that are gone or held, by item title.
	 *
	 * The request has exactly these keys: source_uuid (or null for every
	 * source), state (gone, changed or null for both), page and per_page.
	 *
	 * @param array<array-key,mixed> $request Raw request fields, validated by this operation.
	 * @return array<string,mixed> With `total`, `rows` and `counts`, those of the source asked for.
	 */
	public function list_page( array $request ): array {
		if ( ! self::exact_keys( $request, array( 'source_uuid', 'state', 'page', 'per_page' ) ) || ( null !== $request['source_uuid'] && ! self::valid_uuid( $request['source_uuid'] ) ) || ( null !== $request['state'] && ( ! is_string( $request['state'] ) || ! isset( self::LIST_STATES[ $request['state'] ] ) ) ) || ! is_int( $request['page'] ) || $request['page'] < 1 || $request['page'] > 1000000 || ! is_int( $request['per_page'] ) || $request['per_page'] < 1 || $request['per_page'] > self::MAX_LIST_SIZE ) {
			return self::failure( 'invalid_request' );
		}
		$failure = $this->schema_ready();
		if ( null !== $failure ) {
			return $failure;
		}
		$counts = $this->state_counts( $request['source_uuid'] );
		$states = null === $request['state'] ? array_values( self::LIST_STATES ) : array( self::LIST_STATES[ $request['state'] ] );
		$args   = array_merge( array( Free_Library_Source_Object_Analysis_Store::ANALYSER_VERSION ), $states );
		$source = '';
		if ( null !== $request['source_uuid'] ) {
			$source = ' AND s.source_uuid = %s';
			$args[] = $request['source_uuid'];
		}
		array_push( $args, $request['per_page'], ( $request['page'] - 1 ) * $request['per_page'] );
		$in   = self::placeholders( '%s', $states );
		$rows = $this->rows( $this->link_select() . " AND l.link_state IN ( {$in} ){$source} ORDER BY i.title ASC, l.id ASC LIMIT %d OFFSET %d", $args );
		if ( null === $counts || null === $rows ) {
			return self::failure( 'transient_failure', 'unavailable' );
		}
		$total = null === $request['state'] ? $counts['gone'] + $counts['changed'] : $counts[ $request['state'] ];
		return self::success(
			array(
				'total'  => $total,
				'rows'   => array_map( array( self::class, 'link' ), $rows ),
				'counts' => $counts,
			)
		);
	}

	/**
	 * One page of the versions whose source was removed, by item title, and their number.
	 *
	 * @param int $page     Page, from 1.
	 * @param int $per_page Most versions.
	 * @return array<string,mixed> With `total` and `rows`: link_uuid (the link the version had), version_id, item_id and file.
	 */
	public function unlinked_page( int $page, int $per_page ): array {
		if ( $page < 1 || $page > 1000000 || $per_page < 1 || $per_page > self::MAX_LIST_SIZE ) {
			return self::failure( 'invalid_request' );
		}
		$failure = $this->schema_ready();
		if ( null !== $failure ) {
			return $failure;
		}
		$count = $this->row( 'SELECT COUNT(*) AS total ' . $this->unlinked_from(), array() );
		$rows  = $this->rows( 'SELECT v.id, v.item_id, v.source_value, v.original_filename ' . $this->unlinked_from() . ' ORDER BY i.title ASC, v.id ASC LIMIT %d OFFSET %d', array( $per_page, ( $page - 1 ) * $per_page ) );
		$total = is_array( $count ) ? self::count_int( $count['total'] ?? null ) : null;
		if ( null === $total || null === $rows ) {
			return self::failure( 'transient_failure', 'unavailable' );
		}
		return self::success(
			array(
				'total' => $total,
				'rows'  => array_map(
					static function ( array $row ): array {
						return array(
							'link_uuid'  => (string) $row['source_value'],
							'version_id' => (int) $row['id'],
							'item_id'    => (int) $row['item_id'],
							'file'       => (string) $row['original_filename'],
						);
					},
					$rows
				),
			)
		);
	}

	/**
	 * How many items have a file whose source was removed.
	 *
	 * @return array<string,mixed> With `items`.
	 */
	public function unlinked_items(): array {
		$failure = $this->schema_ready();
		if ( null !== $failure ) {
			return $failure;
		}
		$row   = $this->row( 'SELECT COUNT(DISTINCT v.item_id) AS items ' . $this->unlinked_from(), array() );
		$items = is_array( $row ) ? self::count_int( $row['items'] ?? null ) : null;
		return null === $items ? self::failure( 'transient_failure', 'unavailable' ) : self::success( array( 'items' => $items ) );
	}

	/**
	 * The versions that read a file in a source and have no link, with their items.
	 * Files in the trash or on their way out do not count, nor do staged ones, which have no item.
	 */
	private function unlinked_from(): string {
		return "FROM {$this->table_prefix}item_versions v INNER JOIN {$this->table_prefix}items i ON i.id = v.item_id WHERE v.source_type = 'source_object' AND v.readiness_status NOT IN ( 'trashed', 'pending_delete' ) AND NOT EXISTS (SELECT 1 FROM {$this->table_prefix}source_links l WHERE l.item_version_id = v.id)";
	}

	/**
	 * Some links with their item and file. A link that is no more is left out.
	 *
	 * @param array<array-key,mixed> $link_uuids At most MAX_LIST_SIZE link uuids.
	 * @return array<string,mixed> With `rows`.
	 */
	public function read( array $link_uuids ): array {
		if ( array() === $link_uuids || count( $link_uuids ) > self::MAX_LIST_SIZE || array_filter( $link_uuids, static fn( $uuid ): bool => ! self::valid_uuid( $uuid ) ) ) {
			return self::failure( 'invalid_request' );
		}
		$failure = $this->schema_ready();
		if ( null !== $failure ) {
			return $failure;
		}
		$in   = self::placeholders( '%s', $link_uuids );
		$rows = $this->rows( $this->link_select() . " AND l.link_uuid IN ( {$in} ) ORDER BY l.id ASC", array_merge( array( Free_Library_Source_Object_Analysis_Store::ANALYSER_VERSION ), array_values( $link_uuids ) ) );
		return null === $rows ? self::failure( 'transient_failure', 'unavailable' ) : self::success( array( 'rows' => array_map( array( self::class, 'link' ), $rows ) ) );
	}

	/**
	 * Why a person should look at a changed file first (ADR-0183, decision 7).
	 *
	 * @param string              $version_format The version's format.
	 * @param string              $file_format    The file's format, or an empty string.
	 * @param string[]            $item_ids       The item's identifiers, as typed.
	 * @param array<string,mixed> $metadata       What the file says of itself.
	 * @param string|null         $problem        Why the file could not be read, or null.
	 * @return string|null `format` or `identifiers` when it may be another book, `broken` when it cannot be opened, or null.
	 */
	public static function doubt( string $version_format, string $file_format, array $item_ids, array $metadata, ?string $problem = null ): ?string {
		// A file that is still being copied looks like this too.
		if ( in_array( $problem, array( 'invalid_file', 'encrypted' ), true ) ) {
			return 'broken';
		}
		if ( strtolower( $version_format ) !== strtolower( $file_format ) ) {
			return 'format';
		}
		$item = array(
			'isbn' => array(),
			'doi'  => array(),
		);
		foreach ( $item_ids as $identifier ) {
			$item['isbn'][] = Free_Library_Bibliographic_Identifiers::isbn13( $identifier );
			$item['doi'][]  = Free_Library_Bibliographic_Identifiers::doi( $identifier );
		}
		$file = array(
			'isbn' => array_map( static fn( $isbn ): ?string => Free_Library_Bibliographic_Identifiers::isbn13( (string) $isbn ), (array) ( $metadata['isbn'] ?? array() ) ),
			'doi'  => array( Free_Library_Bibliographic_Identifiers::doi( (string) ( $metadata['doi'] ?? '' ) ) ),
		);
		foreach ( array( 'isbn', 'doi' ) as $kind ) {
			$ours   = array_filter( $item[ $kind ] );
			$theirs = array_filter( $file[ $kind ] );
			if ( $ours && $theirs && ! array_intersect( $ours, $theirs ) ) {
				return 'identifiers';
			}
		}
		return null;
	}

	/**
	 * Links of files that are still read from their source, with their item,
	 * version, file and the analysis of the file as it
	 * is now. Binds the analyser version first; the caller goes on with AND.
	 */
	private function link_select(): string {
		return 'SELECT l.id, l.link_uuid, l.revision, l.link_state, l.link_mode, l.updated_at, s.source_uuid, v.id AS version_id, v.file_type, v.item_id, i.title, i.status, i.visibility, i.identifier_1, i.identifier_2, o.locator_ref, o.observation_state, o.observation_revision, o.etag_fingerprint, a.reason_code, a.format, a.size_bytes, a.sample_fingerprint, a.full_hash, a.metadata, ' . self::SAME_CONTENT_SQL . " AND ( a.full_hash IS NOT NULL OR l.accepted_full_hash IS NULL ) AS as_accepted FROM {$this->table_prefix}source_links l INNER JOIN {$this->table_prefix}catalogue_sources s ON s.id = l.source_id INNER JOIN {$this->table_prefix}source_objects o ON o.id = l.source_object_id INNER JOIN {$this->table_prefix}item_versions v ON v.id = l.item_version_id INNER JOIN {$this->table_prefix}items i ON i.id = v.item_id LEFT JOIN {$this->table_prefix}source_object_analyses a ON a.source_object_id = o.id AND a.observation_revision = o.observation_revision AND a.analyser_version = %d AND a.state <> 'started' WHERE l.link_mode = 'in_place'";
	}

	/**
	 * A row of link_select() as the callers read it.
	 *
	 * @param array<array-key,mixed> $row Row.
	 * @return array<string,mixed> `analysed` when the file as it is now has been read; `evidence` is then of it, and
	 *         `as_accepted` says whether it has the accepted content, as surely as that was known before: samples do not
	 *         take the place of an accepted full hash.
	 */
	private static function link( array $row ): array {
		$analysed = null !== $row['size_bytes'];
		$metadata = json_decode( (string) $row['metadata'], true );
		return array(
			'link_uuid'   => (string) $row['link_uuid'],
			'revision'    => (int) $row['revision'],
			'state'       => (string) $row['link_state'],
			'mode'        => (string) $row['link_mode'],
			'updated_at'  => (string) $row['updated_at'],
			'source_uuid' => (string) $row['source_uuid'],
			'version_id'  => (int) $row['version_id'],
			'item_id'     => (int) $row['item_id'],
			'status'      => (string) $row['status'],
			'visibility'  => (string) $row['visibility'],
			'locator'     => (string) $row['locator_ref'],
			'file_there'  => 'available' === $row['observation_state'],
			'analysed'    => $analysed,
			'evidence'    => $analysed ? self::evidence( $row ) : null,
			'doubt'       => $analysed ? self::doubt( (string) $row['file_type'], (string) $row['format'], array( (string) $row['identifier_1'], (string) $row['identifier_2'] ), is_array( $metadata ) ? $metadata : array(), $row['reason_code'] ) : null,
			'as_accepted' => $analysed && 1 === (int) $row['as_accepted'],
		);
	}

	/**
	 * The evidence of a file as the link store takes it.
	 *
	 * @param array<array-key,mixed> $row Object revision and change tag, with the analysis.
	 * @return array<string,mixed>
	 */
	private static function evidence( array $row ): array {
		return array(
			'observation_revision' => (int) $row['observation_revision'],
			'size_bytes'           => null === $row['size_bytes'] ? null : (int) $row['size_bytes'],
			'etag_fingerprint'     => $row['etag_fingerprint'],
			'sample_fingerprint'   => $row['sample_fingerprint'],
			'full_hash'            => $row['full_hash'],
		);
	}

	/**
	 * How many links are gone and held.
	 *
	 * @param string|null $source_uuid One source, or null for all.
	 * @return array{gone:int,changed:int}|null Null when they cannot be read.
	 */
	private function state_counts( ?string $source_uuid ): ?array {
		$source = null === $source_uuid ? '' : ' AND s.source_uuid = %s';
		$rows   = $this->rows(
			"SELECT l.link_state, COUNT(*) AS links FROM {$this->table_prefix}source_links l INNER JOIN {$this->table_prefix}catalogue_sources s ON s.id = l.source_id INNER JOIN {$this->table_prefix}item_versions v ON v.id = l.item_version_id INNER JOIN {$this->table_prefix}items i ON i.id = v.item_id WHERE l.link_mode = 'in_place' AND l.link_state IN ( %s, %s ){$source} GROUP BY l.link_state",
			array_merge( array_values( self::LIST_STATES ), null === $source_uuid ? array() : array( $source_uuid ) )
		);
		if ( null === $rows ) {
			return null;
		}
		$by_state = array_column( $rows, 'links', 'link_state' );
		return array(
			'gone'    => (int) ( $by_state['missing'] ?? 0 ),
			'changed' => (int) ( $by_state['held'] ?? 0 ),
		);
	}

	/**
	 * Read a completed scan of its source's current configuration.
	 *
	 * @param string $scan_ref Scan reference.
	 * @return array{id:int,source_id:int,source_uuid:string,generation:int,created_by:int,created_at:string,completed_at:string}|array{failure:array<string,mixed>}
	 */
	private function completed_scan( string $scan_ref ): array {
		if ( ! self::valid_scan_ref( $scan_ref ) ) {
			return array( 'failure' => self::failure( 'invalid_request' ) );
		}
		$failure = $this->schema_ready();
		if ( null !== $failure ) {
			return array( 'failure' => $failure );
		}
		$scan = $this->read_scan(
			array(
				'sessions' => $this->table_prefix . 'source_scan_sessions',
				'sources'  => $this->table_prefix . 'catalogue_sources',
			),
			$scan_ref
		);
		if ( isset( $scan['failure'] ) ) {
			return $scan;
		}
		$row = $this->row( "SELECT s.source_uuid, ss.source_configuration_generation, ss.created_by, ss.created_at, ss.completed_at FROM {$this->table_prefix}source_scan_sessions ss INNER JOIN {$this->table_prefix}catalogue_sources s ON s.id = ss.source_id WHERE ss.id = %d LIMIT 1", array( $scan['id'] ) );
		if ( ! is_array( $row ) || ! self::valid_uuid( $row['source_uuid'] ?? null ) || null === self::positive_int( $row['source_configuration_generation'] ?? null ) || null === self::positive_int( $row['created_by'] ?? null ) || ! is_string( $row['created_at'] ?? null ) || ! is_string( $row['completed_at'] ?? null ) ) {
			return array( 'failure' => self::failure( 'transient_failure', 'unavailable' ) );
		}
		return $scan + array(
			'source_uuid'  => $row['source_uuid'],
			'generation'   => (int) $row['source_configuration_generation'],
			'created_by'   => (int) $row['created_by'],
			'created_at'   => $row['created_at'],
			'completed_at' => $row['completed_at'],
		);
	}

	/**
	 * The row id of a source.
	 *
	 * @param string $source_uuid Source uuid.
	 * @return int|array<string,mixed> The id, or the failure.
	 */
	private function source_id( string $source_uuid ) {
		if ( ! self::valid_uuid( $source_uuid ) ) {
			return self::failure( 'invalid_request' );
		}
		$failure = $this->schema_ready();
		if ( null !== $failure ) {
			return $failure;
		}
		$row = $this->row( "SELECT id FROM {$this->table_prefix}catalogue_sources WHERE source_uuid = %s LIMIT 1", array( $source_uuid ) );
		if ( null === $row ) {
			return self::failure( 'not_found' );
		}
		return is_array( $row ) ? (int) $row['id'] : self::failure( 'transient_failure', 'unavailable' );
	}

	/**
	 * Whether a list holds at most a page of object ids.
	 *
	 * @param array<array-key,mixed> $ids Raw ids.
	 */
	private static function valid_ids( array $ids ): bool {
		return count( $ids ) <= self::MAX_PAGE_SIZE && ! array_filter( $ids, static fn( $id ): bool => ! is_int( $id ) || $id < 1 );
	}

	/**
	 * A list of placeholders for a set of values.
	 *
	 * @param string       $placeholder %s or %d.
	 * @param array<mixed> $values      Values.
	 */
	private static function placeholders( string $placeholder, array $values ): string {
		return implode( ', ', array_fill( 0, count( $values ), $placeholder ) );
	}

	/**
	 * A success envelope.
	 *
	 * @param array<string,mixed> $fields Result fields.
	 * @return array<string,mixed>
	 */
	private static function success( array $fields = array() ): array {
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'state'          => 'ok',
			'reason_code'    => 'accepted',
		) + $fields;
	}

	/**
	 * A failure envelope.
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

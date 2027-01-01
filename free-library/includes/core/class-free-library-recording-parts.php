<?php
/**
 * The files of a recording that has more than one (ADR-0238).
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * An audiobook is often a folder of files. One of them is the recording that an
 * item shows; each of the others is a version of its own with the state `part`,
 * which every list of ready files leaves out. This table holds their order and
 * what one timeline needs of each: its length, its name and its chapters.
 *
 * A length is kept as it was when the file was added, so that a place saved in
 * the whole stays at the same words.
 *
 * @phpstan-type PartRow array{version_id:int,position:int,duration:float,title:string,chapters:list<array{start:float,title:string}>}
 */
final class Free_Library_Recording_Parts {
	/** The `readiness_status` of a file that is only heard as part of a recording. */
	const PART = 'part';
	/** Most files of one recording. */
	const MAX_PARTS = 1000;
	/** Most chapters of the whole. */
	const MAX_CHAPTERS = 2000;
	/** Seconds into a file within which its first chapter counts as its beginning. */
	const BEGINNING = 1.0;
	/**
	 * The files that can be heard: the recording itself and what was added as a part. One that
	 * was deleted or lies in the trash is left out everywhere at once, so that the timeline and
	 * the addresses never count differently.
	 */
	const THERE = 'FROM %i p INNER JOIN %i v ON v.id = p.version_id WHERE ( v.id = p.recording_id OR v.readiness_status = %s )';

	/** Sweep with the daily housekeeping. */
	public static function register_hooks(): void {
		add_action( 'free_library_daily_gc', array( self::class, 'sweep' ), 10, 0 );
	}

	/** Whether the table is there. */
	public static function exists(): bool {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Asked once in an upgrade.
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}

	/**
	 * Write the files of a recording, in order, in place of those it had. Joins
	 * the caller's transaction.
	 *
	 * @param int                       $recording_id Version that the item shows. It is one of the files.
	 * @param list<array<string,mixed>> $parts        Each with version_id, duration, title and chapters.
	 * @phpstan-param list<array{version_id:int,duration:float,title:string,chapters:list<array{start:float,title:string}>}> $parts
	 * @return bool False when they could not be written, or are no recording.
	 */
	public static function save( int $recording_id, array $parts ): bool {
		global $wpdb;
		if ( $recording_id < 1 || ! $parts || count( $parts ) > self::MAX_PARTS || ! in_array( $recording_id, array_column( $parts, 'version_id' ), true ) ) {
			return false;
		}
		$rows   = array();
		$values = array();
		$ids    = array();
		foreach ( $parts as $index => $part ) {
			$ids[]  = $part['version_id'];
			$rows[] = "(%d, %d, %d, %s, %s, NULLIF(%s, ''))";
			array_push( $values, $recording_id, $part['version_id'], $index + 1, number_format( max( 0.0, $part['duration'] ), 3, '.', '' ), mb_substr( $part['title'], 0, 300 ), $part['chapters'] ? (string) wp_json_encode( $part['chapters'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) : '' );
		}
		$marks = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$rows  = implode( ', ', $rows );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- Typed placeholders only, over the plugin's own table.
		// A file may have belonged to another recording before.
		return false !== $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE recording_id = %d OR version_id IN ({$marks})", self::table(), $recording_id, ...$ids ) )
			&& count( $parts ) === $wpdb->query( $wpdb->prepare( "INSERT INTO %i (recording_id, version_id, position, duration, title, chapters) VALUES {$rows}", self::table(), ...$values ) );
		// phpcs:enable
	}

	/**
	 * The files of a recording that are there, in order.
	 *
	 * @param int $recording_id Version that the item shows.
	 * @return list<PartRow>|null Empty for a recording of one file that nobody measured, null when they could not be read.
	 */
	public static function of( int $recording_id ): ?array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- Typed placeholders only, over the plugin's own tables.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT p.version_id, p.position, p.duration, p.title, p.chapters ' . self::THERE . ' AND p.recording_id = %d ORDER BY p.position ASC, p.id ASC LIMIT %d', self::table(), self::versions(), self::PART, $recording_id, self::MAX_PARTS ), ARRAY_A );
		if ( ! is_array( $rows ) || '' !== (string) $wpdb->last_error ) {
			return null;
		}
		return array_values( array_map( array( self::class, 'part' ), $rows ) );
	}

	/**
	 * The version that holds one file of a recording.
	 *
	 * @param object $recording Version row of the recording.
	 * @param int    $position  Which file, from 1.
	 * @return object|null Version row, or null when there is no such file.
	 */
	public static function version_at( object $recording, int $position ): ?object {
		global $wpdb;
		if ( $position < 1 ) {
			return null;
		}
		// Counted among the files that are there, as of() lists them: after one was taken away the stored positions have a gap.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- Typed placeholders only, over the plugin's own tables.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT v.*, v.item_id = %d AS is_ours ' . self::THERE . ' AND p.recording_id = %d ORDER BY p.position ASC, p.id ASC LIMIT 1 OFFSET %d', (int) $recording->item_id, self::table(), self::versions(), self::PART, (int) $recording->id, $position - 1 ) );
		if ( ! is_object( $row ) || ! (int) $row->is_ours ) {
			return null;
		}
		unset( $row->is_ours );
		return $row;
	}

	/**
	 * How many files recordings have and how long they are. One query, however many.
	 *
	 * @param array<int> $version_ids Versions of any kind.
	 * @return array<int,array{files:int,duration:float}>|null By version, those without a record left out; null when they could not be read.
	 */
	public static function summaries( array $version_ids ): ?array {
		global $wpdb;
		$ids = self::ids( $version_ids );
		if ( ! $ids ) {
			return array();
		}
		$marks = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- Typed placeholders only, over the plugin's own tables.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT p.recording_id, COUNT(*) AS files, SUM(p.duration) AS duration ' . self::THERE . " AND p.recording_id IN ({$marks}) GROUP BY p.recording_id", self::table(), self::versions(), self::PART, ...$ids ), ARRAY_A );
		if ( ! is_array( $rows ) || '' !== (string) $wpdb->last_error ) {
			return null;
		}
		$found = array();
		foreach ( $rows as $row ) {
			$found[ (int) $row['recording_id'] ] = array(
				'files'    => (int) $row['files'],
				'duration' => round( (float) $row['duration'], 3 ),
			);
		}
		return $found;
	}

	/**
	 * These versions and the files that go with the recordings among them.
	 *
	 * @param array<int> $version_ids Versions of any kind.
	 * @return list<int>|null Null when they could not be read.
	 */
	public static function with_parts( array $version_ids ): ?array {
		global $wpdb;
		$ids = self::ids( $version_ids );
		if ( ! $ids ) {
			return array();
		}
		$marks = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- Typed placeholders only, over the plugin's own table.
		$parts = $wpdb->get_col( $wpdb->prepare( "SELECT version_id FROM %i WHERE recording_id IN ({$marks}) ORDER BY recording_id ASC, position ASC", self::table(), ...$ids ) );
		if ( '' !== (string) $wpdb->last_error ) {
			return null;
		}
		return array_values( array_unique( array_merge( $ids, array_map( 'intval', $parts ) ) ) );
	}

	/**
	 * One timeline of several files: where each begins, and the chapters of the
	 * whole. A file without chapters is one itself.
	 *
	 * @param list<PartRow> $parts Files in order.
	 * @return array{duration:float,chapters:list<array{start:float,title:string}>,parts:list<array{start:float,duration:float}>}
	 */
	public static function timeline( array $parts ): array {
		$at       = 0.0;
		$chapters = array();
		$files    = array();
		foreach ( $parts as $part ) {
			$own   = array_values( array_filter( $part['chapters'], static fn( array $chapter ): bool => $chapter['start'] < $part['duration'] ) );
			$first = $own[0] ?? null;
			if ( null === $first || $first['start'] > self::BEGINNING ) {
				array_unshift(
					$own,
					array(
						'start' => 0.0,
						'title' => $part['title'],
					)
				);
			} elseif ( 1 === count( $own ) && '' === $first['title'] ) {
				$own[0]['title'] = $part['title'];
			}
			foreach ( array_slice( $own, 0, max( 0, self::MAX_CHAPTERS - count( $chapters ) ) ) as $chapter ) {
				$chapters[] = array(
					'start' => round( $at + $chapter['start'], 3 ),
					'title' => $chapter['title'],
				);
			}
			$files[] = array(
				'start'    => round( $at, 3 ),
				'duration' => $part['duration'],
			);
			$at     += $part['duration'];
		}
		return array(
			'duration' => round( $at, 3 ),
			'chapters' => $chapters,
			'parts'    => $files,
		);
	}

	/** Drop the records of versions that are gone. */
	public static function sweep(): void {
		global $wpdb;
		// Read first: a statement that writes and names the versions would discard
		// the public cache although no page changes.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own tables.
		$gone = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE version_id NOT IN (SELECT id FROM %i) OR recording_id NOT IN (SELECT id FROM %i) LIMIT 2000', self::table(), self::versions(), self::versions() ) );
		if ( '' === (string) $wpdb->last_error && $gone ) {
			$marks = implode( ',', array_fill( 0, count( $gone ), '%d' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- Placeholders only, over the plugin's own table.
			$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE id IN ({$marks})", self::table(), ...$gone ) );
		}
	}

	/**
	 * Read a row.
	 *
	 * @param array<string,mixed> $row Row.
	 * @return PartRow
	 */
	private static function part( array $row ): array {
		$chapters = array();
		$stored   = json_decode( (string) ( $row['chapters'] ?? '' ), true );
		foreach ( is_array( $stored ) ? $stored : array() as $chapter ) {
			if ( is_array( $chapter ) && is_numeric( $chapter['start'] ?? null ) ) {
				$chapters[] = array(
					'start' => (float) $chapter['start'],
					'title' => (string) ( $chapter['title'] ?? '' ),
				);
			}
		}
		return array(
			'version_id' => (int) $row['version_id'],
			'position'   => (int) $row['position'],
			'duration'   => (float) $row['duration'],
			'title'      => (string) $row['title'],
			'chapters'   => $chapters,
		);
	}

	/**
	 * Positive ids, each once.
	 *
	 * @param array<int> $ids Ids.
	 * @return list<int>
	 */
	private static function ids( array $ids ): array {
		return array_values( array_unique( array_filter( array_map( 'intval', $ids ), static fn( int $id ): bool => $id > 0 ) ) );
	}

	/** Name of the table. */
	private static function table(): string {
		return (string) Free_Library_Database::instance()->get_table_name( 'recording_parts' );
	}

	/** Name of the table of versions. */
	private static function versions(): string {
		return (string) Free_Library_Database::instance()->get_table_name( 'item_versions' );
	}
}

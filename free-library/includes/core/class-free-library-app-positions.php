<?php
/**
 * Reading positions of reading apps, and how they meet the Library's own (ADR-0193).
 *
 * Every read and write names its owner: a place is private.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One place for each person and document, as the app sent it.
 */
final class Free_Library_App_Positions {
	// Documents kept for one person; the oldest go first.
	const LIMIT           = 5000;
	const PROGRESS_LENGTH = 1000;
	const DEVICE_LENGTH   = 100;

	/**
	 * Keep what an app has sent. The server's clock stamps it.
	 *
	 * @param int                                                                $user_id  Owner.
	 * @param string                                                             $document Fingerprint, 32 lower-case hex characters.
	 * @param array{progress:string,percentage:float,device:string,device_id:string} $place    Checked fields.
	 * @return int|WP_Error The time stored, in Unix seconds.
	 */
	public static function save( int $user_id, string $document, array $place ) {
		global $wpdb;
		$now = time();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table.
		$written = $wpdb->replace(
			self::table(),
			array(
				'user_id'    => $user_id,
				'document'   => $document,
				'progress'   => $place['progress'],
				'percentage' => $place['percentage'],
				'device'     => mb_substr( $place['device'], 0, self::DEVICE_LENGTH ),
				'device_id'  => mb_substr( $place['device_id'], 0, self::DEVICE_LENGTH ),
				'updated_at' => $now,
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s', '%d' )
		);
		if ( false === $written ) {
			return new WP_Error( 'reading_position_unsaved', __( 'The reading position could not be saved.', 'free-library' ), array( 'status' => 502 ) );
		}
		// One row written means a new document; a replaced one counts two.
		if ( 1 === $written ) {
			self::trim( $user_id );
		}
		return $now;
	}

	/**
	 * A person's place in one document.
	 *
	 * @param int    $user_id  Owner.
	 * @param string $document Fingerprint.
	 * @return array{progress:string,percentage:float,device:string,device_id:string,updated_at:int}|null
	 */
	public static function find( int $user_id, string $document ): ?array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Another device may have just written it.
		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT progress, percentage, device, device_id, updated_at FROM %i WHERE user_id = %d AND document = %s', self::table(), $user_id, $document ),
			ARRAY_A
		);
		return is_array( $row ) ? self::typed( $row ) : null;
	}

	/**
	 * A person's latest place in any of a work's files, found through their fingerprints.
	 *
	 * @param int $user_id    Owner.
	 * @param int $item_id    Work.
	 * @param int $version_id Only the document with this version's content, unless zero.
	 * @return array<string,mixed>|null As find(), with the file_type and original_filename of the file.
	 */
	public static function for_item( int $user_id, int $item_id, int $version_id = 0 ): ?array {
		global $wpdb;
		$database = Free_Library_Database::instance();
		$current  = Free_Library_Document_Fingerprints::current_sql();
		$sql      = 'SELECT p.progress, p.percentage, p.device, p.device_id, p.updated_at, v.file_type, v.original_filename'
			. ' FROM %i p INNER JOIN %i f ON f.fingerprint = p.document INNER JOIN %i v ON v.id = f.version_id' . $current['joins']
			. ' WHERE p.user_id = %d AND v.item_id = %d AND (%d = 0 OR v.id = %d) AND ' . $current['where'] . ' ORDER BY p.updated_at DESC, p.id DESC LIMIT 1';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- A fixed query with typed placeholders over the plugin's own tables.
		$row = $wpdb->get_row( $wpdb->prepare( $sql, self::table(), $database->get_table_name( 'document_fingerprints' ), $database->get_table_name( 'item_versions' ), $user_id, $item_id, $version_id, $version_id ), ARRAY_A );
		return is_array( $row ) ? self::typed( $row ) : null;
	}

	/**
	 * The Library's own place in a document, when an app should be told of it:
	 * it is later than the app's last word, and for an EPUB it lies in a later
	 * chapter, so that nobody is thrown back to a chapter's beginning.
	 *
	 * The current user must be the owner; their right to read is checked here.
	 *
	 * @param int                      $user_id  Owner.
	 * @param string                   $document Fingerprint.
	 * @param array<string,mixed>|null $app      The app's place, from find().
	 * @return array{progress:string,percentage:float,device:string,device_id:string,updated_at:int}|null
	 */
	public static function library_place( int $user_id, string $document, ?array $app ): ?array {
		global $wpdb;
		$database = Free_Library_Database::instance();
		$current  = Free_Library_Document_Fingerprints::current_sql();
		$sql      = 'SELECT p.item_id, p.format, p.locator_json, p.progress_percent, p.updated_at, v.source_metadata'
			. ' FROM %i p INNER JOIN %i f ON f.version_id = p.version_id INNER JOIN %i v ON v.id = p.version_id AND v.item_id = p.item_id' . $current['joins']
			. ' WHERE p.user_id = %d AND f.fingerprint = %s AND ' . $current['where'] . ' ORDER BY p.updated_at DESC, p.id DESC LIMIT 1';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- A fixed query with typed placeholders over the plugin's own tables.
		$row = $wpdb->get_row( $wpdb->prepare( $sql, $database->get_table_name( 'reading_progress' ), $database->get_table_name( 'document_fingerprints' ), $database->get_table_name( 'item_versions' ), $user_id, $document ), ARRAY_A );
		if ( ! is_array( $row ) || Free_Library_Version_Withdrawal::is_withdrawn( $row ) || ! self::may_open( (int) $row['item_id'], $user_id ) ) {
			return null;
		}
		$at = self::epoch( (string) $row['updated_at'] );
		if ( null !== $app && $at <= $app['updated_at'] ) {
			return null;
		}

		if ( 'pdf' === $row['format'] ) {
			$page = self::library_page( (string) $row['locator_json'] );
			if ( null === $page || ( null !== $app && (string) $page === $app['progress'] ) ) {
				return null;
			}
			$progress = (string) $page;
		} else {
			$chapter = self::library_chapter( (string) $row['locator_json'] );
			// An app that has said nothing is at the first chapter.
			$reached = null === $app ? 1 : self::app_chapter( $app['progress'] );
			if ( null === $chapter || null === $reached || $chapter <= $reached ) {
				return null;
			}
			$progress = "/body/DocFragment[{$chapter}]/body";
		}

		return array(
			'progress'   => $progress,
			'percentage' => round( (float) $row['progress_percent'] / 100, 4 ),
			'device'     => Free_Library_OPDS_Feed::site_name(),
			'device_id'  => 'library',
			'updated_at' => $at,
		);
	}

	/**
	 * What the website's reader may offer: the app's place, when it is the later
	 * one and a different one. The caller has checked the right to read.
	 *
	 * @param int                      $user_id    Owner.
	 * @param int                      $item_id    Work.
	 * @param int                      $version_id Version open in the reader, or zero for any.
	 * @param array<string,mixed>|null $saved      The Library's own progress row.
	 * @return array{kind:string,page?:int,chapter?:int,percentage:float,device:string,at:string}|null
	 */
	public static function for_reader( int $user_id, int $item_id, int $version_id, ?array $saved ): ?array {
		if ( ! Free_Library_App_Access::enabled() ) {
			return null;
		}
		$app = self::for_item( $user_id, $item_id, $version_id );
		if ( null === $app || ( null !== $saved && $app['updated_at'] <= self::epoch( (string) $saved['updated_at'] ) ) ) {
			return null;
		}
		$format = Free_Library_Document_Files::format_of( (string) $app['file_type'], (string) $app['original_filename'] );
		// A place in the work's PDF says nothing about one in its EPUB.
		$locator = null !== $saved && $format === $saved['format'] ? (string) $saved['locator_json'] : '';

		if ( 'pdf' === $format ) {
			$kind  = 'page';
			$place = 1 === preg_match( '/\A[1-9][0-9]{0,8}\z/', $app['progress'] ) ? (int) $app['progress'] : null;
			$own   = self::library_page( $locator );
		} else {
			$kind  = 'chapter';
			$place = self::app_chapter( $app['progress'] );
			$own   = self::library_chapter( $locator );
		}
		if ( null === $place || $place === $own ) {
			return null;
		}

		return array(
			'kind'       => $kind,
			$kind        => $place,
			'percentage' => $app['percentage'],
			'device'     => $app['device'],
			'at'         => gmdate( 'Y-m-d\TH:i:s\Z', $app['updated_at'] ),
		);
	}

	/**
	 * Whether the current user may still read a work.
	 *
	 * @param int $item_id Work.
	 * @param int $user_id Current user.
	 */
	private static function may_open( int $item_id, int $user_id ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Rights are decided on the work as it is now.
		$item = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Free_Library_Database::instance()->get_table_name( 'items' ), $item_id ) );
		if ( ! is_object( $item ) || ( 'publish' !== ( $item->status ?? '' ) && ! Free_Library_Policy_Service::allows_publication_state( $item, $user_id ) ) ) {
			return false;
		}
		return ! empty( Free_Library_Policy_Service::decide_item_content_read( $item, '' )['allowed'] );
	}

	/**
	 * The page in the reader's locator for a PDF.
	 *
	 * @param string $json Stored locator.
	 */
	private static function library_page( string $json ): ?int {
		$locator = json_decode( $json, true );
		foreach ( array( 'page', 'page_number', 'pageNumber' ) as $key ) {
			$page = is_array( $locator ) ? ( $locator[ $key ] ?? null ) : null;
			if ( is_numeric( $page ) && (int) $page > 0 ) {
				return (int) $page;
			}
		}
		return null;
	}

	/**
	 * The spine item of the reader's EPUB CFI, counted from 1: the second step
	 * of `epubcfi(/6/14!...)` is twice that number.
	 *
	 * @param string $json Stored locator.
	 */
	private static function library_chapter( string $json ): ?int {
		$locator = json_decode( $json, true );
		foreach ( array( 'cfi', 'epub_cfi', 'epubCfi' ) as $key ) {
			$cfi = is_array( $locator ) ? ( $locator[ $key ] ?? null ) : null;
			if ( is_string( $cfi ) && 1 === preg_match( '#\Aepubcfi\(/[0-9]+(?:\[[^\]]*\])?/([0-9]{1,6})#', $cfi, $step ) && 0 === (int) $step[1] % 2 && (int) $step[1] > 0 ) {
				return intdiv( (int) $step[1], 2 );
			}
		}
		return null;
	}

	/**
	 * The spine item of KOReader's path, counted from 1. A book with one has no number.
	 *
	 * @param string $progress What the app sent.
	 */
	private static function app_chapter( string $progress ): ?int {
		if ( 1 !== preg_match( '#\A/body/DocFragment(?:\[([1-9][0-9]{0,5})\])?(?=[/.]|\z)#', $progress, $step ) ) {
			return null;
		}
		return isset( $step[1] ) ? (int) $step[1] : 1;
	}

	/**
	 * Unix time of a reading-progress timestamp, which is in the site's time zone.
	 *
	 * @param string $local MySQL date and time.
	 */
	private static function epoch( string $local ): int {
		$date = DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $local, wp_timezone() );
		return false === $date ? 0 : $date->getTimestamp();
	}

	/**
	 * A stored row with its numbers as numbers.
	 *
	 * @param array<string,mixed> $row Row.
	 * @return array<string,mixed>&array{progress:string,percentage:float,device:string,device_id:string,updated_at:int}
	 */
	private static function typed( array $row ): array {
		return array_merge(
			$row,
			array(
				'progress'   => (string) $row['progress'],
				'percentage' => (float) $row['percentage'],
				'device'     => (string) $row['device'],
				'device_id'  => (string) $row['device_id'],
				'updated_at' => (int) $row['updated_at'],
			)
		);
	}

	/**
	 * Keep a person to the limit.
	 *
	 * @param int $user_id Owner.
	 */
	private static function trim( int $user_id ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table.
		$excess = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE user_id = %d', self::table(), $user_id ) ) - self::LIMIT;
		if ( $excess > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table.
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE user_id = %d ORDER BY updated_at ASC, id ASC LIMIT %d', self::table(), $user_id, $excess ) );
		}
	}

	/** The positions table. */
	private static function table(): string {
		return (string) Free_Library_Database::instance()->get_table_name( 'app_positions' );
	}
}

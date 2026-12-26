<?php
/**
 * What a program made of a file, and how (ADR-0209).
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The record kept beside a version that is an edition made by machine. It says
 * what the file was made of and with what; where the file came from is said by
 * Free_Library_Origins. An edition that nobody has published has the state
 * `waiting` instead of `ready`, so every way that asks for a ready file leaves it
 * out. Those who may edit the item pass Free_Library_Policy_Service::allows_version_state().
 *
 * @phpstan-type EditionRow array<string,mixed>
 */
final class Free_Library_Derived_Editions {
	/** An e-book made from the page images of a scan. */
	const KIND_TEXT = 'text';
	/** A recording made from an e-book or a PDF, as one audio file. */
	const KIND_AUDIO = 'audio';
	/** The `readiness_status` of an edition that nobody has published. */
	const WAITING = 'waiting';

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
	 * Whether a person sits at the screen or a program acts for them. It is
	 * recorded and decides nothing: both may do the same.
	 *
	 * @return 'person'|'agent'
	 */
	public static function through(): string {
		if ( ! class_exists( 'IARF_Translation_Review_V1', false ) ) {
			require_once dirname( __DIR__ ) . '/review-v1/class-translation-review-v1.php';
		}
		return true === IARF_Translation_Review_V1::is_person_request() ? 'person' : 'agent';
	}

	/**
	 * Add a record. Joins the caller's transaction.
	 *
	 * @param array<string,int|string|null> $row Columns without the id.
	 * @return bool False when it could not be written.
	 */
	public static function add( array $row ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- The plugin's own table.
		return 1 === $wpdb->insert( self::table(), $row );
	}

	/**
	 * The records of these versions.
	 *
	 * @param array<int> $version_ids Versions.
	 * @return array<int,EditionRow>|null By version, or null when they could not be read.
	 */
	public static function of_versions( array $version_ids ): ?array {
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $version_ids ) ) ) );
		return $ids ? self::read( 'version_id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', $ids ) : array();
	}

	/**
	 * The record shown with each of these files: its own, or that of the file it
	 * is a copy of. One query, however many files.
	 *
	 * @param array<array-key,mixed> $versions Version rows with `id` and `source_version_id`.
	 * @return array<int,EditionRow>|null By version; a file without a record is left out. Null when they could not be read.
	 */
	public static function of_files( array $versions ): ?array {
		$asked = array();
		foreach ( $versions as $version ) {
			$version                    = (array) $version;
			$asked[ (int) ( $version['id'] ?? 0 ) ] = (int) ( $version['source_version_id'] ?? 0 );
		}
		$records = self::of_versions( array_merge( array_keys( $asked ), array_values( $asked ) ) );
		if ( null === $records ) {
			return null;
		}
		$shown = array();
		foreach ( $asked as $id => $original ) {
			$record = $records[ $id ] ?? $records[ $original ] ?? null;
			if ( null !== $record ) {
				$shown[ $id ] = $record;
			}
		}
		return $shown;
	}

	/**
	 * The record that a request made, if it was carried out before.
	 *
	 * @param string $request_hash See request_hash().
	 * @return array<int,EditionRow>|null By version: none or one. Null when it could not be read.
	 */
	public static function of_request( string $request_hash ): ?array {
		return self::read( 'request_hash = %s', array( $request_hash ) );
	}

	/**
	 * The records of an item whose file has these bytes.
	 *
	 * @param int    $item_id      Item.
	 * @param string $content_hash `sha256:` and the hash.
	 * @return array<int,EditionRow>|null By version, or null when they could not be read.
	 */
	public static function of_content( int $item_id, string $content_hash ): ?array {
		return self::read( 'item_id = %d AND content_hash = %s', array( $item_id, $content_hash ) );
	}

	/**
	 * What a caller's key stands for: one request about one item.
	 *
	 * @param int    $item_id Item.
	 * @param string $key     Key chosen by the caller.
	 */
	public static function request_hash( int $item_id, string $key ): string {
		return hash( 'sha256', $item_id . '|' . $key );
	}

	/**
	 * Keep who published it. Joins the caller's transaction.
	 *
	 * @param int $version_id Version.
	 * @param int $user_id    Who.
	 */
	public static function published( int $version_id, int $user_id ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table.
		return 1 === $wpdb->update(
			self::table(),
			array(
				'published_at'      => gmdate( 'Y-m-d H:i:s' ),
				'published_by'      => $user_id,
				'published_through' => self::through(),
			),
			array( 'version_id' => $version_id )
		);
	}

	/**
	 * A corrected file that replaces an edition, or a link to one, was still made
	 * by machine: it keeps the record, with its own hash and size. Joins the
	 * caller's transaction.
	 *
	 * @param object $old    Version row that is replaced.
	 * @param int    $new_id Version that takes its place.
	 * @param string $sha256 Hash of the new file.
	 * @param int    $bytes  Its size.
	 * @return bool False when it could not be written. True also when the old version was no such edition.
	 */
	public static function inherit( object $old, int $new_id, string $sha256, int $bytes ): bool {
		$old_id = (int) $old->id;
		$rows   = self::of_files( array( $old ) );
		if ( null === $rows ) {
			return false;
		}
		if ( ! isset( $rows[ $old_id ] ) ) {
			return true;
		}
		$row = array(
			'version_id'   => $new_id,
			'item_id'      => (int) $old->item_id,
			'request_hash' => hash( 'sha256', 'replaces|' . $old_id . '|' . $new_id ),
			'content_hash' => 'sha256:' . $sha256,
			'size_bytes'   => $bytes,
		) + $rows[ $old_id ];
		unset( $row['id'] );
		return self::add( $row );
	}

	/**
	 * A file that is deleted leaves its record to the link that lives on, so
	 * readers there are still told how it was made. Joins the caller's transaction.
	 *
	 * @param int $from_id Version that is deleted.
	 * @param int $to_id   Version that keeps the file.
	 * @param int $item_id Its item.
	 * @return bool False when it could not be written. True also when there was no record.
	 */
	public static function pass_on( int $from_id, int $to_id, int $item_id ): bool {
		global $wpdb;
		$rows = self::of_versions( array( $from_id, $to_id ) );
		if ( null === $rows ) {
			return false;
		}
		if ( ! isset( $rows[ $from_id ] ) || isset( $rows[ $to_id ] ) ) {
			return true;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table.
		return 1 === $wpdb->update(
			self::table(),
			array(
				'version_id'   => $to_id,
				'item_id'      => $item_id,
				'request_hash' => hash( 'sha256', 'passed|' . $from_id . '|' . $to_id ),
			),
			array( 'version_id' => $from_id )
		);
	}

	/**
	 * What readers are told next to the file.
	 *
	 * @param EditionRow $row Record.
	 * @return array{kind:string,source_format:string,source_version_id:int}
	 */
	public static function for_readers( array $row ): array {
		return array(
			'kind'              => (string) $row['kind'],
			'source_format'     => (string) $row['source_format'],
			'source_version_id' => (int) $row['source_version_id'],
		);
	}

	/**
	 * What those who may edit the item are told.
	 *
	 * @param EditionRow $row Record.
	 * @return array<string,mixed>
	 */
	public static function for_editors( array $row ): array {
		$settings = json_decode( (string) $row['settings'], true );
		return self::for_readers( $row ) + array(
			'source_hash'  => (string) $row['source_hash'],
			'content_hash' => (string) $row['content_hash'],
			'size'         => (int) $row['size_bytes'],
			'made_with'    => array(
				'tool'     => (string) $row['tool'],
				'version'  => (string) $row['tool_version'],
				'model'    => (string) $row['model'],
				'voice'    => (string) $row['voice'],
				'settings' => is_array( $settings ) ? (object) $settings : new stdClass(),
			),
			'made_at'      => self::moment( $row['made_at'] ),
			'brought'      => self::act( $row, 'brought' ),
			'published'    => null === $row['published_at'] ? null : self::act( $row, 'published' ),
		);
	}

	/** Drop the records of versions that are gone. */
	public static function sweep(): void {
		global $wpdb;
		// Read first: a statement that writes and names the versions would discard
		// the public cache although no page changes.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own tables.
		$gone = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE version_id NOT IN (SELECT id FROM %i) LIMIT 500', self::table(), Free_Library_Database::instance()->get_table_name( 'item_versions' ) ) );
		if ( '' === (string) $wpdb->last_error && $gone ) {
			$marks = implode( ',', array_fill( 0, count( $gone ), '%d' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- Placeholders only, over the plugin's own table.
			$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE id IN ({$marks})", self::table(), ...$gone ) );
		}
	}

	/**
	 * Read records.
	 *
	 * @param string           $where  Fixed condition with typed placeholders.
	 * @param array<int|string> $values Its values.
	 * @return array<int,EditionRow>|null By version, or null when they could not be read.
	 */
	private static function read( string $where, array $values ): ?array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- Fixed conditions and typed placeholders over the plugin's own table.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE {$where}", self::table(), ...$values ), ARRAY_A );
		return is_array( $rows ) && '' === (string) $wpdb->last_error ? array_column( $rows, null, 'version_id' ) : null;
	}

	/**
	 * Who did something, when, and by which way.
	 *
	 * @param EditionRow            $row Record.
	 * @param 'brought'|'published' $act What.
	 * @return array{at:?string,by:array{id:int,name:string},through:string}
	 */
	private static function act( array $row, string $act ): array {
		$user = get_userdata( (int) $row[ $act . '_by' ] );
		return array(
			'at'      => self::moment( $row[ $act . '_at' ] ),
			'by'      => array(
				'id'   => (int) $row[ $act . '_by' ],
				'name' => $user ? (string) $user->display_name : '',
			),
			'through' => (string) $row[ $act . '_through' ],
		);
	}

	/**
	 * A stored UTC time as ISO 8601.
	 *
	 * @param mixed $value Stored time.
	 */
	private static function moment( mixed $value ): ?string {
		return null === $value ? null : str_replace( ' ', 'T', (string) $value ) . 'Z';
	}

	/** The table. */
	private static function table(): string {
		return (string) Free_Library_Database::instance()->get_table_name( 'derived_editions' );
	}
}

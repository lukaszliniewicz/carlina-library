<?php
/**
 * The two tables of stored files and their uses (ADR-0197).
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads and bulk writes that fail loudly. A read that failed and looked empty
 * would call every file unused.
 */
final class Free_Library_Stored_Files_Table {
	/** Rows in one statement. */
	const CHUNK = 200;
	/** Columns of a file row and how each is bound. */
	const FILE = array(
		'storage'       => '%s',
		'file_key'      => '%s',
		'key_hash'      => '%s',
		'is_folder'     => '%d',
		'name'          => '%s',
		'folder'        => '%s',
		'size_bytes'    => '%d',
		'visibility'    => '%s',
		'modified_at'   => '%s',
		'state'         => '%s',
		'standing'      => '%s',
		'origin'        => '%s',
		'seen_look'     => '%d',
		'listed_look'   => '%d',
		'first_seen_at' => '%s',
		'checked_at'    => '%s',
	);
	/** Columns of a use. */
	const USE_ROW = array(
		'file_id'    => '%d',
		'owner_type' => '%s',
		'owner_id'   => '%d',
		'version_id' => '%d',
		'role'       => '%s',
		'look'       => '%d',
	);

	/**
	 * The name of one of the Library's tables.
	 *
	 * @param string $name Table key.
	 */
	public static function name( string $name ): string {
		return (string) Free_Library_Database::instance()->get_table_name( $name );
	}

	/** Whether both tables are there. */
	public static function exist(): bool {
		global $wpdb;
		foreach ( array( 'stored_files', 'stored_file_uses' ) as $name ) {
			$table = self::name( $name );
			if ( $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * A file row with everything filled in.
	 *
	 * @param string              $storage Storage.
	 * @param string              $key     Reference, Drive file id or attachment id.
	 * @param array<string,mixed> $values  Other columns.
	 * @return array<string,mixed>
	 */
	public static function file( string $storage, string $key, array $values = array() ): array {
		$row         = array_merge(
			array(
				'storage'       => $storage,
				'file_key'      => $key,
				'key_hash'      => hash( 'sha256', $key ),
				'is_folder'     => 0,
				'name'          => '',
				'folder'        => '',
				'size_bytes'    => null,
				'visibility'    => '',
				'modified_at'   => null,
				'state'         => 'present',
				// Until the look is finished nobody can say whether anything uses it.
				'standing'      => 'new',
				// Who made the file; empty is not known (ADR-0199).
				'origin'        => '',
				'seen_look'     => 0,
				'listed_look'   => 0,
				'first_seen_at' => gmdate( 'Y-m-d H:i:s' ),
				'checked_at'    => null,
			),
			$values
		);
		$row['name'] = mb_substr( (string) $row['name'], 0, 255 );
		return $row;
	}

	/**
	 * Insert file rows, or renew some columns of those already there.
	 *
	 * @param list<array<string,mixed>> $rows   Rows made by file().
	 * @param list<string>              $renew  Columns to take from the new row; none leaves it as it is.
	 */
	public static function save_files( array $rows, array $renew = array() ): void {
		self::upsert( self::name( 'stored_files' ), self::FILE, $rows, $renew ? $renew : array( 'key_hash' ) );
	}

	/**
	 * Note who made a file, where nobody has been noted yet. The caller has just
	 * made or taken on the file, so a failure here must not fail it: the file
	 * then stays of unknown origin, and the Library never deletes such a file in
	 * Google Drive (ADR-0199).
	 *
	 * @param string $storage Storage.
	 * @param string $key     Key.
	 * @param string $origin  `library` or `adopted`.
	 */
	public static function note_origin( string $storage, string $key, string $origin ): void {
		global $wpdb;
		if ( '' === $key ) {
			return;
		}
		try {
			// wpdb's own report of an error would carry the file's name into the log.
			$quiet = $wpdb->suppress_errors( true );
			try {
				self::save_files( array( self::file( $storage, $key, array( 'origin' => $origin ) ) ) );
				self::write( "UPDATE %i SET origin = %s WHERE storage = %s AND key_hash = %s AND origin = ''", self::name( 'stored_files' ), $origin, $storage, hash( 'sha256', $key ) );
			} finally {
				$wpdb->suppress_errors( $quiet );
				// The caller may check the connection for errors of its own.
				$wpdb->last_error = '';
			}
		} catch ( Throwable $error ) {
			error_log( 'Free Library: who made a stored file could not be noted.' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Operational failure with no content.
		}
	}

	/**
	 * Note uses as seen in a look.
	 *
	 * @param list<array<string,mixed>> $rows Rows with every column of USE_ROW.
	 */
	public static function save_uses( array $rows ): void {
		self::upsert( self::name( 'stored_file_uses' ), self::USE_ROW, $rows, array( 'look' ) );
	}

	/**
	 * The ids of the files among these keys that are recorded.
	 *
	 * @param string       $storage Storage.
	 * @param list<string> $keys    Keys.
	 * @return array<string,int> Id by key.
	 */
	public static function ids( string $storage, array $keys ): array {
		$ids = array();
		foreach ( array_chunk( $keys, self::CHUNK ) as $chunk ) {
			$hashes = array_map( static fn( string $key ): string => hash( 'sha256', $key ), $chunk );
			$marks  = implode( ',', array_fill( 0, count( $hashes ), '%s' ) );
			foreach ( self::rows( "SELECT id, file_key FROM %i WHERE storage = %s AND is_folder = 0 AND key_hash IN ({$marks})", self::name( 'stored_files' ), $storage, ...$hashes ) as $row ) {
				$ids[ (string) $row['file_key'] ] = (int) $row['id'];
			}
		}
		return $ids;
	}

	/**
	 * Whether the record of a file says that it was deleted for good. A database
	 * that cannot be read says nothing.
	 *
	 * @param string $storage Storage.
	 * @param string $key     Key.
	 */
	public static function is_gone( string $storage, string $key ): bool {
		global $wpdb;
		try {
			return array() !== self::rows( "SELECT id FROM %i WHERE storage = %s AND key_hash = %s AND state = 'gone'", self::name( 'stored_files' ), $storage, hash( 'sha256', $key ) );
		} catch ( Throwable $error ) {
			$wpdb->last_error = '';
			return false;
		}
	}

	/**
	 * Read rows.
	 *
	 * @param string $sql     Statement with placeholders.
	 * @param mixed  ...$args Values.
	 * @return list<array<string,mixed>>
	 * @throws RuntimeException When the database could not be read.
	 */
	public static function rows( string $sql, ...$args ): array {
		global $wpdb;
		$wpdb->last_error = '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Fixed clauses and typed placeholders over the plugin's own tables.
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, ...$args ), ARRAY_A );
		if ( ! is_array( $rows ) || self::failed() ) {
			throw new RuntimeException( 'The database could not be read.' );
		}
		return array_values( $rows );
	}

	/**
	 * Change rows.
	 *
	 * @param string $sql     Statement with placeholders.
	 * @param mixed  ...$args Values.
	 * @return int Rows changed.
	 * @throws RuntimeException When the database could not be written.
	 */
	public static function write( string $sql, ...$args ): int {
		global $wpdb;
		$wpdb->last_error = '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Fixed clauses and typed placeholders over the plugin's own tables.
		$changed = $wpdb->query( $wpdb->prepare( $sql, ...$args ) );
		if ( false === $changed || self::failed() ) {
			throw new RuntimeException( 'The database could not be written.' );
		}
		return (int) $changed;
	}

	/**
	 * Make several changes that others see at once, or none of them.
	 *
	 * WordPress connects again without a word when the connection is lost, and
	 * repeats the statement there: outside the transaction, and with none of its
	 * locks. So the connection has to be the same one before the commit, and
	 * after it, for a commit on a new connection commits nothing.
	 *
	 * @param callable(int):void $changes Changes, given the number of the connection to write only on this one.
	 * @throws RuntimeException When the changes could not be made as one, or when nobody can say whether they were.
	 * @throws Throwable What the changes threw, after they were undone.
	 */
	public static function together( callable $changes ): void {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A transaction is never cached.
		// Without a transaction the changes would be seen one by one, and locks would not hold.
		if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
			throw new RuntimeException( 'The database could not be written.' );
		}
		try {
			$connection = $wpdb->get_var( 'SELECT CONNECTION_ID()' );
			$changes( (int) $connection );
			if ( null === $connection || $wpdb->get_var( 'SELECT CONNECTION_ID()' ) !== $connection || false === $wpdb->query( 'COMMIT' ) || $wpdb->get_var( 'SELECT CONNECTION_ID()' ) !== $connection ) {
				throw new RuntimeException( 'The database could not be written.' );
			}
		} catch ( Throwable $error ) {
			$wpdb->query( 'ROLLBACK' );
			throw $error;
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	/** Whether the last statement left an error behind. */
	private static function failed(): bool {
		global $wpdb;
		return '' !== (string) $wpdb->last_error;
	}

	/**
	 * One statement for every 200 rows.
	 *
	 * @param string                    $table   Table.
	 * @param array<string,string>      $columns Placeholder by column.
	 * @param list<array<string,mixed>> $rows    Rows.
	 * @param list<string>              $renew   Columns renewed where the row is there.
	 */
	private static function upsert( string $table, array $columns, array $rows, array $renew ): void {
		$renewed = implode(
			', ',
			array_map(
				// A walk that finds a file does not call off its deletion.
				static fn( string $column ): string => 'state' === $column ? "state = CASE WHEN state IN ('going', 'leaving') THEN state ELSE VALUES(state) END" : "{$column} = VALUES({$column})",
				$renew
			)
		);
		foreach ( array_chunk( $rows, self::CHUNK ) as $chunk ) {
			$tuples = array();
			$args   = array( $table );
			foreach ( $chunk as $row ) {
				$marks = array();
				foreach ( $columns as $column => $mark ) {
					// prepare() cannot bind NULL.
					if ( null === $row[ $column ] ) {
						$marks[] = 'NULL';
						continue;
					}
					$marks[] = $mark;
					$args[]  = $row[ $column ];
				}
				$tuples[] = '(' . implode( ', ', $marks ) . ')';
			}
			self::write( 'INSERT INTO %i (' . implode( ', ', array_keys( $columns ) ) . ') VALUES ' . implode( ', ', $tuples ) . ' ON DUPLICATE KEY UPDATE ' . $renewed, ...$args );
		}
	}
}

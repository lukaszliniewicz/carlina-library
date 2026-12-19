<?php
/**
 * Three-state database result envelope for wpdb reads and writes.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Distinguishes a successful empty database answer from a failed one.
 *
 * Each static reader clears the database error cell before its call and reads
 * it afterwards, so a driver that returns a plausible value together with an
 * error is still reported as an error. A write that affects no rows is a
 * success with an affected-row count of zero.
 *
 * The static read `value()` mirrors `wpdb::get_var()`. The instance accessor
 * for the returned payload is `payload()`, because PHP cannot declare both a
 * static and an instance method named `value()`.
 */
final class Free_Library_Db_Result {
	/** A read returned data or a write completed. */
	private const STATE_OK = 'ok';

	/** A read completed without rows or a value. */
	private const STATE_EMPTY = 'empty';

	/** The database reported an error or returned an unusable result. */
	private const STATE_ERROR = 'error';

	/**
	 * One of the three state constants.
	 *
	 * @var 'ok'|'empty'|'error'
	 */
	private string $state;

	/**
	 * Read payload: a row, rows, a scalar or a column.
	 *
	 * @var mixed
	 */
	private $payload;

	/**
	 * Affected-row count of a write.
	 *
	 * @var int
	 */
	private int $affected_rows;

	/**
	 * Database message retained for logs.
	 *
	 * @var string
	 */
	private string $error_message;

	/**
	 * Create one result envelope.
	 *
	 * @param 'ok'|'empty'|'error' $state         Result state.
	 * @param mixed               $payload       Read payload.
	 * @param int                 $affected_rows Affected-row count of a write.
	 * @param string              $error_message Database message for an error.
	 */
	private function __construct( string $state, $payload = null, int $affected_rows = 0, string $error_message = '' ) {
		$this->state         = $state;
		$this->payload       = $payload;
		$this->affected_rows = $affected_rows;
		$this->error_message = $error_message;
	}

	/**
	 * Read one database row.
	 *
	 * @param string $prepared_sql Prepared query text.
	 * @return self Row, empty or error.
	 */
	public static function row( string $prepared_sql ): self {
		global $wpdb;
		if ( ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_row' ) ) {
			return self::failure( 'Database port unavailable.' );
		}
		try {
			self::clear_error( $wpdb );
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The caller prepared the SQL before this call.
			$row = $wpdb->get_row( $prepared_sql, defined( 'ARRAY_A' ) ? ARRAY_A : 'ARRAY_A' );
		} catch ( Throwable $exception ) {
			return self::failure( $exception->getMessage() );
		}
		if ( self::has_error( $wpdb ) ) {
			return self::error_result( $wpdb, 'Database read failed.' );
		}
		if ( null === $row ) {
			return new self( self::STATE_EMPTY );
		}
		if ( is_object( $row ) ) {
			$row = get_object_vars( $row );
		}
		if ( ! is_array( $row ) ) {
			return self::failure( 'Unexpected database row.' );
		}
		if ( array() === $row ) {
			return new self( self::STATE_EMPTY );
		}
		return new self( self::STATE_OK, $row );
	}

	/**
	 * Read a list of database rows.
	 *
	 * @param string $prepared_sql Prepared query text.
	 * @return self Rows, empty or error.
	 */
	public static function rows( string $prepared_sql ): self {
		global $wpdb;
		if ( ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_results' ) ) {
			return self::failure( 'Database port unavailable.' );
		}
		try {
			self::clear_error( $wpdb );
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The caller prepared the SQL before this call.
			$result = $wpdb->get_results( $prepared_sql, defined( 'ARRAY_A' ) ? ARRAY_A : 'ARRAY_A' );
		} catch ( Throwable $exception ) {
			return self::failure( $exception->getMessage() );
		}
		if ( self::has_error( $wpdb ) ) {
			return self::error_result( $wpdb, 'Database read failed.' );
		}
		if ( ! is_array( $result ) ) {
			return self::failure( 'Unexpected database rows.' );
		}
		$rows = array();
		foreach ( $result as $row ) {
			if ( is_object( $row ) ) {
				$row = get_object_vars( $row );
			}
			if ( ! is_array( $row ) ) {
				return self::failure( 'Unexpected database row.' );
			}
			$rows[] = $row;
		}
		if ( array() === $rows ) {
			return new self( self::STATE_EMPTY );
		}
		return new self( self::STATE_OK, $rows );
	}

	/**
	 * Read one scalar database value.
	 *
	 * A SQL NULL and a query without rows both arrive as null and are
	 * reported as empty; every other scalar, including 0 and '', is a value.
	 *
	 * @param string $prepared_sql Prepared query text.
	 * @return self Value, empty or error.
	 */
	public static function value( string $prepared_sql ): self {
		global $wpdb;
		if ( ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_var' ) ) {
			return self::failure( 'Database port unavailable.' );
		}
		try {
			self::clear_error( $wpdb );
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The caller prepared the SQL before this call.
			$value = $wpdb->get_var( $prepared_sql );
		} catch ( Throwable $exception ) {
			return self::failure( $exception->getMessage() );
		}
		if ( self::has_error( $wpdb ) ) {
			return self::error_result( $wpdb, 'Database read failed.' );
		}
		if ( null === $value ) {
			return new self( self::STATE_EMPTY );
		}
		return new self( self::STATE_OK, $value );
	}

	/**
	 * Read one database column as a list.
	 *
	 * @param string $prepared_sql Prepared query text.
	 * @return self Column, empty or error.
	 */
	public static function column( string $prepared_sql ): self {
		global $wpdb;
		if ( ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_col' ) ) {
			return self::failure( 'Database port unavailable.' );
		}
		try {
			self::clear_error( $wpdb );
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The caller prepared the SQL before this call.
			$column = $wpdb->get_col( $prepared_sql );
		} catch ( Throwable $exception ) {
			return self::failure( $exception->getMessage() );
		}
		if ( self::has_error( $wpdb ) ) {
			return self::error_result( $wpdb, 'Database read failed.' );
		}
		if ( ! is_array( $column ) ) {
			return self::failure( 'Unexpected database column.' );
		}
		if ( array() === $column ) {
			return new self( self::STATE_EMPTY );
		}
		return new self( self::STATE_OK, array_values( $column ) );
	}

	/**
	 * Execute one INSERT, UPDATE or DELETE statement.
	 *
	 * @param string $prepared_sql Prepared statement text.
	 * @return self Write with its affected-row count, or error.
	 */
	public static function write( string $prepared_sql ): self {
		global $wpdb;
		if ( ! is_object( $wpdb ) || ! method_exists( $wpdb, 'query' ) ) {
			return self::failure( 'Database port unavailable.' );
		}
		try {
			self::clear_error( $wpdb );
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The caller prepared the SQL before this call.
			$result = $wpdb->query( $prepared_sql );
		} catch ( Throwable $exception ) {
			return self::failure( $exception->getMessage() );
		}
		if ( false === $result || self::has_error( $wpdb ) ) {
			return self::error_result( $wpdb, 'Database write failed.' );
		}
		return new self( self::STATE_OK, null, max( 0, (int) $result ) );
	}

	/**
	 * Whether a read returned data or a write completed.
	 *
	 * @return bool
	 */
	public function is_ok(): bool {
		return self::STATE_OK === $this->state;
	}

	/**
	 * Whether the database answered successfully with no rows or value.
	 *
	 * @return bool
	 */
	public function is_empty(): bool {
		return self::STATE_EMPTY === $this->state;
	}

	/**
	 * Whether the database reported an error or an unusable result.
	 *
	 * @return bool
	 */
	public function is_error(): bool {
		return self::STATE_ERROR === $this->state;
	}

	/**
	 * Read payload: a row, rows, a scalar or a column.
	 *
	 * @return mixed
	 */
	public function payload() {
		return $this->payload;
	}

	/**
	 * Affected-row count of a write; zero for a read.
	 *
	 * @return int
	 */
	public function affected(): int {
		return $this->affected_rows;
	}

	/**
	 * Database message retained for logs.
	 *
	 * @return string
	 */
	public function error(): string {
		return $this->error_message;
	}

	/**
	 * Clear the database error cell when the port exposes it.
	 *
	 * @param object $database Database port.
	 * @return void
	 */
	private static function clear_error( object $database ): void {
		if ( property_exists( $database, 'last_error' ) ) {
			$database->last_error = '';
		}
	}

	/**
	 * Whether the database error cell is non-empty.
	 *
	 * @param object $database Database port.
	 * @return bool
	 */
	private static function has_error( object $database ): bool {
		return property_exists( $database, 'last_error' ) && '' !== (string) $database->last_error;
	}

	/**
	 * Build an error result from the current database message.
	 *
	 * @param object $database Database port.
	 * @param string $fallback Message used when the port reported nothing.
	 * @return self
	 */
	private static function error_result( object $database, string $fallback ): self {
		$message = property_exists( $database, 'last_error' ) ? (string) $database->last_error : '';
		return new self( self::STATE_ERROR, null, 0, '' !== $message ? $message : $fallback );
	}

	/**
	 * Build an error result without a database port.
	 *
	 * @param string $message Retained message.
	 * @return self
	 */
	private static function failure( string $message ): self {
		return new self( self::STATE_ERROR, null, 0, $message );
	}
}

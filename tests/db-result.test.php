<?php
/**
 * Standalone contract for the three-state database result envelope.
 *
 * @package FreeLibrary
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
if ( ! defined( 'ARRAY_A' ) ) {
	define( 'ARRAY_A', 'ARRAY_A' );
}

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-db-result.php';

/**
 * Scriptable database port for the result contract.
 */
final class Free_Library_Db_Result_Test_Port {
	/**
	 * Native-style error cell.
	 *
	 * @var string
	 */
	public $last_error = '';

	/**
	 * Error cell as seen at the start of each call.
	 *
	 * @var list<string>
	 */
	public array $error_before_call = array();

	/**
	 * Method names in call order.
	 *
	 * @var list<string>
	 */
	public array $calls = array();

	/**
	 * SQL received by the last call.
	 *
	 * @var string
	 */
	public string $last_sql = '';

	/**
	 * Format received by the last row call.
	 *
	 * @var mixed
	 */
	public $last_format = null;

	/**
	 * Configured row result.
	 *
	 * @var mixed
	 */
	public $row_result = null;

	/**
	 * Configured rows result.
	 *
	 * @var mixed
	 */
	public $rows_result = array();

	/**
	 * Configured scalar result.
	 *
	 * @var mixed
	 */
	public $value_result = null;

	/**
	 * Configured column result.
	 *
	 * @var mixed
	 */
	public $column_result = array();

	/**
	 * Configured write result.
	 *
	 * @var mixed
	 */
	public $write_result = 0;

	/**
	 * Whether the next call throws.
	 *
	 * @var bool
	 */
	public bool $throw = false;

	/**
	 * Whether the next call records a database error.
	 *
	 * @var bool
	 */
	public bool $set_error = false;

	/**
	 * Record the call and apply configured faults.
	 *
	 * @param string $method Method name.
	 */
	private function enter( string $method ): void {
		$this->calls[]           = $method;
		$this->error_before_call[] = (string) $this->last_error;
		if ( $this->throw ) {
			$this->throw = false;
			throw new RuntimeException( 'driver exploded' );
		}
	}

	/**
	 * Finish a call, optionally recording an error.
	 */
	private function leave(): void {
		if ( $this->set_error ) {
			$this->set_error  = false;
			$this->last_error = 'synthetic database error';
		}
	}

	/**
	 * Fake row read.
	 *
	 * @param string $sql    Prepared SQL.
	 * @param mixed  $format Requested format.
	 * @return mixed
	 */
	public function get_row( $sql, $format ) {
		$this->enter( 'get_row' );
		$this->last_sql    = (string) $sql;
		$this->last_format = $format;
		$this->leave();
		return $this->row_result;
	}

	/**
	 * Fake multi-row read.
	 *
	 * @param string $sql    Prepared SQL.
	 * @param mixed  $format Requested format.
	 * @return mixed
	 */
	public function get_results( $sql, $format ) {
		$this->enter( 'get_results' );
		$this->last_sql    = (string) $sql;
		$this->last_format = $format;
		$this->leave();
		return $this->rows_result;
	}

	/**
	 * Fake scalar read.
	 *
	 * @param string $sql Prepared SQL.
	 * @return mixed
	 */
	public function get_var( $sql ) {
		$this->enter( 'get_var' );
		$this->last_sql = (string) $sql;
		$this->leave();
		return $this->value_result;
	}

	/**
	 * Fake column read.
	 *
	 * @param string $sql Prepared SQL.
	 * @return mixed
	 */
	public function get_col( $sql ) {
		$this->enter( 'get_col' );
		$this->last_sql = (string) $sql;
		$this->leave();
		return $this->column_result;
	}

	/**
	 * Fake write.
	 *
	 * @param string $sql Prepared SQL.
	 * @return mixed
	 */
	public function query( $sql ) {
		$this->enter( 'query' );
		$this->last_sql = (string) $sql;
		$this->leave();
		return $this->write_result;
	}
}

$failures = array();
$check    = static function ( bool $passed, string $case ) use ( &$failures ): void {
	if ( ! $passed ) {
		$failures[] = $case;
	}
};

// A row is data, absent, or an error; a stale error cell never survives a call.
$wpdb            = new Free_Library_Db_Result_Test_Port();
$wpdb->last_error = 'stale';
$wpdb->row_result = array( 'id' => 7 );
$result           = Free_Library_Db_Result::row( 'SELECT id FROM t WHERE id = 7' );
$check( $result->is_ok() && ! $result->is_empty() && ! $result->is_error(), 'row: ok state' );
$check( array( 'id' => 7 ) === $result->payload(), 'row: payload' );
$check( '' === $wpdb->error_before_call[0], 'row: clears the error cell first' );
$check( 'SELECT id FROM t WHERE id = 7' === $wpdb->last_sql, 'row: passes prepared SQL unchanged' );
$check( 'ARRAY_A' === $wpdb->last_format, 'row: asks for associative rows' );

$wpdb->row_result = null;
$result           = Free_Library_Db_Result::row( 'SELECT id FROM t WHERE id = 8' );
$check( $result->is_empty() && ! $result->is_ok() && ! $result->is_error(), 'row: empty state' );
$check( null === $result->payload(), 'row: empty payload' );

$wpdb->row_result = array();
$result           = Free_Library_Db_Result::row( 'SELECT id FROM t WHERE id = 8' );
$check( $result->is_empty(), 'row: empty array is empty' );

$wpdb->row_result = array( 'id' => 9 );
$wpdb->set_error  = true;
$result           = Free_Library_Db_Result::row( 'SELECT id FROM t WHERE id = 9' );
$check( $result->is_error(), 'row: error despite a returned row' );
$check( 'synthetic database error' === $result->error(), 'row: database message retained' );

$wpdb->throw = true;
$result      = Free_Library_Db_Result::row( 'SELECT id FROM t' );
$check( $result->is_error() && 'driver exploded' === $result->error(), 'row: exception is an error' );

$wpdb->row_result = 'not a row';
$result           = Free_Library_Db_Result::row( 'SELECT id FROM t' );
$check( $result->is_error(), 'row: malformed result is an error' );

// Rows normalise objects and keep an empty list distinct from a failure.
$wpdb                    = new Free_Library_Db_Result_Test_Port();
$wpdb->rows_result       = array( array( 'id' => 1 ), (object) array( 'id' => 2 ) );
$result                  = Free_Library_Db_Result::rows( 'SELECT id FROM t' );
$check( $result->is_ok(), 'rows: ok state' );
$check( array( array( 'id' => 1 ), array( 'id' => 2 ) ) === $result->payload(), 'rows: objects become arrays' );

$wpdb->rows_result = array();
$result            = Free_Library_Db_Result::rows( 'SELECT id FROM t' );
$check( $result->is_empty(), 'rows: empty state' );

$wpdb->rows_result = array( array( 'id' => 3 ) );
$wpdb->set_error   = true;
$result            = Free_Library_Db_Result::rows( 'SELECT id FROM t' );
$check( $result->is_error(), 'rows: error state' );

$wpdb->rows_result = null;
$result            = Free_Library_Db_Result::rows( 'SELECT id FROM t' );
$check( $result->is_error(), 'rows: non-array is an error' );

// A scalar zero and an empty string are values; only null is empty.
$wpdb                = new Free_Library_Db_Result_Test_Port();
$wpdb->value_result  = 0;
$result              = Free_Library_Db_Result::value( 'SELECT COUNT(*) FROM t' );
$check( $result->is_ok() && 0 === $result->payload(), 'value: integer zero is a value' );

$wpdb->value_result = '';
$result             = Free_Library_Db_Result::value( 'SELECT note FROM t' );
$check( $result->is_ok() && '' === $result->payload(), 'value: empty string is a value' );

$wpdb->value_result = null;
$result             = Free_Library_Db_Result::value( 'SELECT note FROM t' );
$check( $result->is_empty(), 'value: null is empty' );

$wpdb->value_result = 'x';
$wpdb->set_error    = true;
$result             = Free_Library_Db_Result::value( 'SELECT note FROM t' );
$check( $result->is_error(), 'value: error state' );

// A column is a list; an empty list is not a failure.
$wpdb                 = new Free_Library_Db_Result_Test_Port();
$wpdb->column_result  = array( 'a', 'b' );
$result               = Free_Library_Db_Result::column( 'SELECT slug FROM t' );
$check( $result->is_ok() && array( 'a', 'b' ) === $result->payload(), 'column: ok state' );

$wpdb->column_result = array();
$result              = Free_Library_Db_Result::column( 'SELECT slug FROM t' );
$check( $result->is_empty(), 'column: empty state' );

$wpdb->column_result = array( 'a' );
$wpdb->set_error     = true;
$result              = Free_Library_Db_Result::column( 'SELECT slug FROM t' );
$check( $result->is_error(), 'column: error state' );

$wpdb->column_result = null;
$result              = Free_Library_Db_Result::column( 'SELECT slug FROM t' );
$check( $result->is_error(), 'column: non-array is an error' );

// A write reports its affected count; zero rows is a success, never a conflict.
$wpdb                = new Free_Library_Db_Result_Test_Port();
$wpdb->write_result  = 0;
$result              = Free_Library_Db_Result::write( 'UPDATE t SET a = 1' );
$check( $result->is_ok() && 0 === $result->affected(), 'write: zero affected is ok' );

$wpdb->write_result = 3;
$result             = Free_Library_Db_Result::write( 'UPDATE t SET a = 1' );
$check( $result->is_ok() && 3 === $result->affected(), 'write: affected count' );

$wpdb->write_result = false;
$result             = Free_Library_Db_Result::write( 'UPDATE t SET a = 1' );
$check( $result->is_error(), 'write: false is an error' );
$check( 'Database write failed.' === $result->error(), 'write: fallback message without a database error' );

$wpdb->write_result = 1;
$wpdb->set_error    = true;
$result             = Free_Library_Db_Result::write( 'UPDATE t SET a = 1' );
$check( $result->is_error() && 'synthetic database error' === $result->error(), 'write: error cell wins' );

$wpdb->throw = true;
$result      = Free_Library_Db_Result::write( 'UPDATE t SET a = 1' );
$check( $result->is_error(), 'write: exception is an error' );

// A missing database port is a finite error, not a fatal.
$wpdb   = null;
$result = Free_Library_Db_Result::row( 'SELECT 1' );
$check( $result->is_error() && 'Database port unavailable.' === $result->error(), 'port: missing is an error' );

if ( array() !== $failures ) {
	foreach ( $failures as $failure ) {
		fwrite( STDERR, "FAIL: {$failure}\n" );
	}
	exit( 1 );
}

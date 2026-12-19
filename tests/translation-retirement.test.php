<?php
// phpcs:ignoreFile WordPress.Files.FileName.NotHyphenatedLowercase, WordPress.Files.FileName.InvalidClassFileName -- Parent integration requires this exact standalone test path.
/**
 * Shared mocked behavior matrix for exact legacy translation retirement.
 *
 * @package FreeLibrary
 */

// phpcs:disable Universal.Files.SeparateFunctionsFromOO.Mixed, Generic.Files.OneObjectStructurePerFile.MultipleFound -- One disposable native protocol double drives this single contract matrix.

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
if ( ! defined( 'AUTH_KEY' ) ) {
	define( 'AUTH_KEY', 'translation-retirement-test-key' );
}
if ( ! defined( 'AUTH_SALT' ) ) {
	define( 'AUTH_SALT', 'translation-retirement-test-salt' );
}
if ( ! defined( 'ARRAY_A' ) ) {
	define( 'ARRAY_A', 'ARRAY_A' );
}

/** Error-shaped result shared by the standalone WordPress doubles. */
class Translation_Retirement_Test_Error {
	/** @var string Stable mock error code. */
	public string $code;
	/** @var string Stable mock error message. */
	public string $message;
	/** @var mixed Optional mock error data. */
	public mixed $data;

	/** Build one test error value.
	 *
	 * @param string $code Error code.
	 * @param string $message Error message.
	 * @param mixed  $data Optional data.
	 */
	public function __construct( string $code, string $message, mixed $data = null ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
	}

	/** Return the error code.
	 *
	 * @return string Error code.
	 */
	public function get_error_code(): string {
		return $this->code;
	}

	/** Return the error message.
	 *
	 * @return string Error message.
	 */
	public function get_error_message(): string {
		return $this->message;
	}

	/** Return optional error data.
	 *
	 * @return mixed Error data.
	 */
	public function get_error_data(): mixed {
		return $this->data;
	}
}

/** Standalone WP_Error substitute for the service contract matrix. */
class WP_Error extends Translation_Retirement_Test_Error {}

/** Standalone user principal substitute for explicit-policy tests. */
class WP_User {
	/** @var int WordPress user ID. */
	public int $ID;

	/** Build a mock principal.
	 *
	 * @param int $id User ID.
	 */
	public function __construct( int $id ) {
		$this->ID = $id;
	}
}

/** Exact non-I/O projection classifier double for this shared contract matrix. */
final class Free_Library_LMS_Projection_Classifier {
	/** Classify a supplied item using the case-specific mock projection.
	 *
	 * @param mixed $item Candidate item.
	 * @return array Mock classifier result.
	 */
	public static function classify( mixed $item ): array {
		if ( ! is_object( $item ) ) {
			return array();
		}
		$override = $GLOBALS['tr_projection_override'] ?? null;
		if ( is_array( $override ) ) {
			return $override;
		}
		return array(
			'kind'        => 'standalone',
			'course_id'   => 0,
			'sync_mode'   => '',
			'entity_type' => '',
			'reason'      => 'ordinary_mock_item',
		);
	}
}

/** Transaction-state contract double, with no transaction control side effects. */
final class Free_Library_Transaction_State {
	/** Return the mock database transaction state.
	 *
	 * @param object $database Mock database.
	 * @return bool|null Current state or unavailable.
	 */
	public static function is_active( $database ): ?bool {
		if ( ! empty( $GLOBALS['tr_transaction_probe_unknown'] ) ) {
			return null;
		}
		return $database->active;
	}
}

/** Item lock double records sorted acquisition and reverse release. */
final class Free_Library_Media_Storage_Migration {
	/** Record a mock item-lock acquisition.
	 *
	 * @param int $item_id Item ID.
	 * @param int $timeout Lock timeout.
	 * @return bool Whether the lock was acquired.
	 */
	public static function acquire_item_storage_lock( $item_id, $timeout = 5 ) {
		$GLOBALS['tr_lock_events'][] = array( 'acquire', $item_id, $timeout );
		return true;
	}

	/** Record a mock item-lock release.
	 *
	 * @param int $item_id Item ID.
	 */
	public static function release_item_storage_lock( $item_id ): void {
		$GLOBALS['tr_lock_events'][] = array( 'release', $item_id );
	}
}

/** Local-file resolver double; the service still reads and hashes the real file. */
final class Free_Library_Local_Storage {
	/** Refuse any attempt to initialize storage during retirement.
	 *
	 * @param bool $initialize Whether the caller requested initialization.
	 */
	public function __construct( bool $initialize = true ) {
		tr_assert( false === $initialize, 'retirement never initializes local storage' );
	}

	/** Resolve a known test reference to its fixture path.
	 *
	 * @param string $reference Storage reference.
	 * @return string|null Fixture path or absence.
	 */
	public function get_path( string $reference ): ?string {
		return $GLOBALS['tr_local_paths'][ $reference ] ?? null;
	}
}

/** Canonical table names from the normal database service. */
final class Free_Library_Database {
	/** Return the stateless table-name double.
	 *
	 * @return self Database double.
	 */
	public static function instance(): self {
		return new self();
	}

	/** Resolve a known logical table name.
	 *
	 * @param string $logical Logical table name.
	 * @return string Physical fixture table name.
	 */
	public function get_table_name( string $logical ): string {
		return array(
			'items'         => 'wp_free_library_items',
			'item_versions' => 'wp_free_library_item_versions',
		)[ $logical ] ?? '';
	}
}

/** Small SQL-aware wpdb double for the service's fixed reads and writes. */
final class Translation_Retirement_Test_DB {
	/** @var string Mock wpdb prefix. */
	public string $prefix               = 'wp_';
	/** @var string Mock WordPress options table. */
	public string $options              = 'wp_options';
	/** @var string Most recent mock SQL diagnostic. */
	public string $last_error           = '';
	/** @var array Most recent mock query rows. */
	public array $last_result           = array();
	/** @var bool Whether the mock transaction is active. */
	public bool $active                 = false;
	/** @var bool Whether mock diagnostics are suppressed. */
	public bool $suppressed             = false;
	/** @var bool Whether COMMIT loses its response after committing. */
	public bool $unknown_commit         = false;
	/** @var string|null Query fragment that injects a database failure. */
	public ?string $fail_query          = null;
	/** @var array SQL statements observed by the double. */
	public array $queries               = array();
	/** @var array Persistent writes observed by the double. */
	public array $writes                = array();
	/** @var array Current legacy translation fixture rows. */
	public array $legacy_rows           = array();
	/** @var array Older retired-table fixture rows. */
	public array $legacy_old_rows       = array();
	/** @var array Canonical item fixture rows. */
	public array $items                 = array();
	/** @var array Canonical version fixture rows. */
	public array $versions              = array();
	/** @var array Private option fixture rows. */
	public array $options_rows          = array();
	/** @var array Mock physical table inventory. */
	public array $present_tables        = array();
	/** @var array Mock physical table engines. */
	public array $engines               = array();
	/** @var array Mock legacy table column inventory. */
	public array $columns               = array();
	/** @var array Exact rollback snapshot for the active transaction. */
	private array $transaction_snapshot = array();
	/** @var bool Whether the family lock is held. */
	private bool $family_locked         = false;

	/** Initialize the supported transactional schema fixture. */
	public function __construct() {
		$this->present_tables                               = array( 'wp_free_library_items', 'wp_free_library_item_versions', 'wp_free_library_item_translations', 'wp_options' );
		$this->engines                                      = array_fill_keys( $this->present_tables, 'InnoDB' );
		$this->columns['wp_free_library_item_translations'] = array( 'id', 'item_id', 'language', 'type', 'source_type', 'source_value', 'notes', 'is_encrypted', 'original_filename' );
	}

	/** Read or update mock database error suppression.
	 *
	 * @param bool|null $enable Requested state or read-only probe.
	 * @return bool Previous state.
	 */
	public function suppress_errors( ?bool $enable = null ): bool {
		$previous = $this->suppressed;
		if ( null !== $enable ) {
			$this->suppressed = $enable;
		}
		return $previous;
	}

	/** Substitute exact values into the fixed SQL placeholders.
	 *
	 * @param string $query SQL template.
	 * @param mixed  ...$args Ordered placeholder values.
	 * @return string Prepared mock SQL.
	 */
	public function prepare( string $query, mixed ...$args ): string {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		$index = 0;
		return preg_replace_callback(
			'/%[ids]/',
			function ( array $match ) use ( &$index, $args ): string {
				if ( ! array_key_exists( $index, $args ) ) {
					throw new RuntimeException( 'missing prepared value' );
				}
				$value  = $args[ $index++ ];
				$format = $match[0];
				if ( '%i' === $format ) {
					return '`' . str_replace( '`', '``', (string) $value ) . '`';
				}
				if ( '%d' === $format ) {
					return (string) (int) $value;
				}
				return "'" . str_replace( "'", "''", (string) $value ) . "'";
			},
			$query
		);
	}

	/** Execute one supported mock query or record a closed failure.
	 *
	 * @param string $sql Prepared SQL.
	 * @return int|false Affected rows or query failure.
	 */
	public function query( string $sql ) {
		$this->last_error  = '';
		$this->last_result = array();
		$this->queries[]   = $sql;
		if ( null !== $this->fail_query && str_contains( $sql, $this->fail_query ) ) {
			$this->last_error = 'mock native query failure';
			return false;
		}
		if ( str_starts_with( $sql, 'SAVEPOINT ' ) ) {
			return 0;
		}
		if ( str_starts_with( $sql, 'RELEASE SAVEPOINT ' ) ) {
			return $this->active ? 0 : false;
		}
		if ( 'START TRANSACTION' === $sql ) {
			$this->transaction_snapshot = array( $this->legacy_rows, $this->items, $this->versions, $this->options_rows );
			$this->active               = true;
			$this->writes[]             = 'start';
			return 0;
		}
		if ( 'ROLLBACK AND NO CHAIN NO RELEASE' === $sql ) {
			if ( ! $this->active ) {
				$this->last_error = 'no active transaction';
				return false;
			}
			list( $this->legacy_rows, $this->items, $this->versions, $this->options_rows ) = $this->transaction_snapshot;
			$this->active   = false;
			$this->writes[] = 'rollback';
			return 0;
		}
		if ( 'COMMIT AND NO CHAIN NO RELEASE' === $sql ) {
			if ( ! $this->active ) {
				$this->last_error = 'no active transaction';
				return false;
			}
			$this->active   = false;
			$this->writes[] = 'commit';
			if ( $this->unknown_commit ) {
				$this->last_error = 'mock lost commit response';
				return false;
			}
			return 0;
		}
		if ( str_contains( $sql, 'GET_LOCK(' ) ) {
			$this->family_locked = true;
			return $this->select( array( array( 'acquired' => 1 ) ) );
		}
		if ( str_contains( $sql, 'RELEASE_LOCK(' ) ) {
			$this->family_locked = false;
			return $this->select( array( array( 'released' => 1 ) ) );
		}
		if ( str_contains( $sql, 'information_schema.TABLES' ) && str_contains( $sql, 'ENGINE AS engine' ) ) {
			preg_match( "/CAST\('([^']+)' AS BINARY\)/", $sql, $match );
			$table = $match[1] ?? '';
			$rows  = in_array( $table, $this->present_tables, true ) ? array(
				array(
					'table_name' => $table,
					'engine'     => $this->engines[ $table ] ?? 'InnoDB',
				),
			) : array();
			return $this->select( $rows );
		}
		if ( str_contains( $sql, 'information_schema.TABLES' ) ) {
			preg_match( "/CAST\('([^']+)' AS BINARY\)/", $sql, $match );
			$table = $match[1] ?? '';
			$rows  = in_array( $table, $this->present_tables, true ) ? array(
				array(
					'table_name' => $table,
					'table_type' => 'BASE TABLE',
				),
			) : array();
			return $this->select( $rows );
		}
		if ( str_contains( $sql, 'information_schema.COLUMNS' ) ) {
			preg_match( "/CAST\('([^']+)' AS BINARY\)/", $sql, $match );
			$table = $match[1] ?? '';
			$rows  = array();
			foreach ( $this->columns[ $table ] ?? array() as $index => $column ) {
				$rows[] = array(
					'column_name'      => $column,
					'ordinal_position' => $index + 1,
				);
			}
			return $this->select( $rows );
		}
		$plain = str_replace( '`', '', $sql );
		if ( preg_match( '/^SELECT 1 AS present FROM (\w+) LIMIT 1$/', $plain, $match ) ) {
			$table = $match[1];
			return $this->select( 'wp_free_library_translations' === $table && ! empty( $this->legacy_old_rows ) ? array( array( 'present' => 1 ) ) : array() );
		}
		if ( str_starts_with( $plain, 'SELECT id,item_id,CASE WHEN ' ) && str_contains( $plain, 'FROM wp_free_library_item_translations ' ) ) {
			$rows = array_map( fn( array $row ): stdClass => (object) $this->bounded_text_row( $row, array( 'language', 'type', 'source_type', 'source_value', 'notes', 'original_filename' ) ), array_slice( $this->legacy_rows, 0, 101 ) );
			return $this->select( $rows );
		}
		if ( str_starts_with( $plain, 'SELECT id,parent_id,author_id,content_revision,CASE WHEN ' ) && str_contains( $plain, 'FROM wp_free_library_items ' ) ) {
			preg_match( '/WHERE id=(\d+)/', $plain, $match );
			$id   = (int) ( $match[1] ?? 0 );
			$rows = isset( $this->items[ $id ] ) ? array( (object) $this->bounded_text_row( $this->items[ $id ], array( 'status', 'visibility', 'extra_data', 'date_modified' ) ) ) : array();
			return $this->select( $rows );
		}
		if ( str_starts_with( $plain, 'SELECT id,item_id,author_id,CASE WHEN ' ) && str_contains( $plain, 'FROM wp_free_library_item_versions ' ) ) {
			preg_match( '/WHERE item_id=(\d+)/', $plain, $match );
			$id   = (int) ( $match[1] ?? 0 );
			$rows = array_values( array_filter( $this->versions, static fn( array $row ): bool => (int) $row['item_id'] === $id ) );
			usort( $rows, static fn( array $left, array $right ): int => (int) $left['id'] <=> (int) $right['id'] );
			$fields = array( 'file_type', 'source_type', 'source_value', 'original_filename', 'language_code', 'variant_label', 'version_role', 'timeline_group', 'source_metadata', 'readiness_status', 'source_hash', 'date_created' );
			$rows   = array_map( fn( array $row ): stdClass => (object) $this->bounded_text_row( $row, $fields ), array_slice( $rows, 0, 101 ) );
			return $this->select( $rows );
		}
		if ( str_starts_with( $plain, 'SELECT option_name, SUBSTRING(CAST(option_value AS BINARY),1,' ) ) {
			preg_match( "/option_name=BINARY '([^']*(?:''[^']*)*)'/", $sql, $match );
			$name = str_replace( "''", "'", $match[1] ?? '' );
			if ( ! isset( $this->options_rows[ $name ] ) ) {
				return $this->select( array() );
			}
			$row   = $this->options_rows[ $name ];
			$limit = 65537;
			if ( preg_match( '/SUBSTRING\(CAST\(option_value AS BINARY\),1,(\d+)\)/', $sql, $length ) ) {
				$limit = (int) $length[1];
			}
			$bytes = $row['value'];
			return $this->select(
				array(
					array(
						'option_name'  => $name,
						'option_value' => substr( $bytes, 0, $limit ),
						'text_bytes'   => strlen( $bytes ),
						'autoload'     => $row['autoload'],
					),
				)
			);
		}
		if ( str_starts_with( $plain, 'DELETE FROM wp_free_library_item_translations WHERE id IN (' ) ) {
			preg_match( '/IN \(([^)]+)\)/', $plain, $match );
			$ids               = array_map( 'intval', explode( ',', $match[1] ?? '' ) );
			$before            = count( $this->legacy_rows );
			$this->legacy_rows = array_values( array_filter( $this->legacy_rows, static fn( array $row ): bool => ! in_array( (int) $row['id'], $ids, true ) ) );
			$this->writes[]    = 'legacy_delete';
			return $before - count( $this->legacy_rows );
		}
		if ( str_starts_with( $plain, 'INSERT INTO wp_free_library_item_translations ' ) ) {
			preg_match( '/VALUES \((.*)\)$/', $sql, $match );
			$values              = self::sql_values( $match[1] ?? '' );
			$fields              = array( 'id', 'item_id', 'language', 'type', 'source_type', 'source_value', 'notes', 'is_encrypted', 'original_filename' );
			$row                 = array_combine( $fields, $values );
			$this->legacy_rows[] = $row;
			usort( $this->legacy_rows, static fn( array $left, array $right ): int => (int) $left['id'] <=> (int) $right['id'] );
			$this->writes[] = 'legacy_insert';
			return 1;
		}
		if ( str_starts_with( $plain, 'INSERT INTO wp_options ' ) ) {
			preg_match( '/VALUES \((.*)\)$/', $sql, $match );
			$values = self::sql_values( $match[1] ?? '' );
			$name   = (string) $values[0];
			if ( isset( $this->options_rows[ $name ] ) ) {
				$this->last_error = 'duplicate option';
				return false;
			}
			$this->options_rows[ $name ] = array(
				'value'    => (string) $values[1],
				'autoload' => (string) $values[2],
			);
			$this->writes[]              = str_contains( $name, 'receipt_v1_' ) || str_contains( $name, 'restore_v1_' ) ? 'receipt_insert' : 'alias_insert';
			return 1;
		}
		if ( str_starts_with( $plain, 'UPDATE wp_options SET option_value=' ) ) {
			preg_match( "/SET option_value='([^']*(?:''[^']*)*)',autoload='no' WHERE option_name='([^']*(?:''[^']*)*)'.*option_value=BINARY '([^']*(?:''[^']*)*)'/", $sql, $match );
			$after  = str_replace( "''", "'", $match[1] ?? '' );
			$name   = str_replace( "''", "'", $match[2] ?? '' );
			$before = str_replace( "''", "'", $match[3] ?? '' );
			if ( ! isset( $this->options_rows[ $name ] ) || $this->options_rows[ $name ]['value'] !== $before || 'no' !== $this->options_rows[ $name ]['autoload'] ) {
				return 0;
			}
			$this->options_rows[ $name ]['value'] = $after;
			$this->writes[]                       = 'alias_update';
			return 1;
		}
		if ( str_starts_with( $plain, 'DELETE FROM wp_options ' ) ) {
			preg_match( "/option_name='([^']*(?:''[^']*)*)'.*option_value=BINARY '([^']*(?:''[^']*)*)'/", $sql, $match );
			$name  = str_replace( "''", "'", $match[1] ?? '' );
			$value = str_replace( "''", "'", $match[2] ?? '' );
			if ( isset( $this->options_rows[ $name ] ) && $this->options_rows[ $name ]['value'] === $value ) {
				unset( $this->options_rows[ $name ] );
				$this->writes[] = 'alias_delete';
				return 1;
			}
			return 0;
		}
		$this->last_error = 'unhandled mock query';
		return false;
	}

	/** Return exact associative rows while preserving native query diagnostics.
	 *
	 * @param string $sql Prepared SQL.
	 * @param string $output Requested result format.
	 * @return array|null Associative rows or query failure.
	 */
	public function get_results( string $sql, string $output = 'OBJECT' ): ?array {
		if ( ARRAY_A !== $output ) {
			return null;
		}
		$count = $this->query( $sql );
		if ( ! is_int( $count ) || '' !== $this->last_error ) {
			return null;
		}
		return array_map( static fn( stdClass $row ): array => get_object_vars( $row ), $this->last_result );
	}

	/** Return the mock native transaction-state probe row.
	 *
	 * @param string $sql Prepared SQL.
	 * @param string $format Requested row format.
	 * @return array<string,int> Mock server status.
	 */
	public function get_row( string $sql, string $format ): array {
		unset( $sql, $format );
		return array( 'Code' => 1305 );
	}

	/** Replace the current result rows and report their count.
	 *
	 * @param array $rows Rows to return.
	 * @return int Number of rows.
	 */
	private function select( array $rows ): int {
		$this->last_result = array_map( static fn( array|stdClass $row ): stdClass => $row instanceof stdClass ? $row : (object) $row, $rows );
		return count( $this->last_result );
	}

	/** Match the retirement query's capped text projection without truncating values.
	 *
	 * @param array $row Native fixture row.
	 * @param array $fields Text fields included in the fixed projection.
	 * @return array Row with bounded projection fields and its oversize flag.
	 */
	private function bounded_text_row( array $row, array $fields ): array {
		$bytes = 0;
		foreach ( $fields as $field ) {
			$bytes += is_string( $row[ $field ] ?? null ) ? strlen( $row[ $field ] ) : 0;
		}
		$oversize = $bytes > 65536;
		if ( $oversize ) {
			foreach ( $fields as $field ) {
				$row[ $field ] = null;
			}
		}
		$row['__fl_oversize'] = $oversize ? 1 : 0;
		return $row;
	}

	/** Parse the finite SQL values emitted by the service mock.
	 *
	 * @param string $input SQL value list.
	 * @return array Parsed native values.
	 */
	private static function sql_values( string $input ): array {
		$parts = array();
		$start = 0;
		$quote = false;
		for ( $index = 0, $length = strlen( $input ); $index < $length; ++$index ) {
			if ( "'" === $input[ $index ] ) {
				if ( $quote && isset( $input[ $index + 1 ] ) && "'" === $input[ $index + 1 ] ) {
					++$index;
				} else {
					$quote = ! $quote;
				}
			} elseif ( ',' === $input[ $index ] && ! $quote ) {
				$parts[] = trim( substr( $input, $start, $index - $start ) );
				$start   = $index + 1;
			}
		}
		$parts[] = trim( substr( $input, $start ) );
		return array_map(
			static function ( string $value ): mixed {
				if ( 'NULL' === $value ) {
					return null;
				}
				if ( str_starts_with( $value, "'" ) && str_ends_with( $value, "'" ) ) {
					return str_replace( "''", "'", substr( $value, 1, -1 ) );
				}
				return (int) $value;
			},
			$parts
		);
	}
}


/** Encode values through the standalone WordPress JSON stub.
 *
 * @param mixed $value Value to encode.
 * @param int   $options JSON encoding flags.
 * @return string|false Encoded JSON or failure.
 */
function wp_json_encode( mixed $value, int $options = 0 ): string|false {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- This local WordPress stub delegates to PHP's JSON encoder.
	return json_encode( $value, $options );
}

/** Return the input string from the translation stub.
 *
 * @param string $message Message to translate.
 * @param string $domain Text domain.
 * @return string Input message.
 */
function __( string $message, string $domain = 'default' ): string {
	unset( $domain );
	return $message;
}

/** Escape plain text for assertion failure output.
 *
 * @param string $text Untrusted assertion text.
 * @return string HTML-escaped text.
 */
function esc_html( string $text ): string {
	return htmlspecialchars( $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
}

/** Check whether a value is the mock WP_Error type.
 *
 * @param mixed $value Candidate value.
 * @return bool Whether the value is a mock error.
 */
function is_wp_error( mixed $value ): bool {
	return $value instanceof WP_Error;
}

/** Return a stable loopback URL for installation binding.
 *
 * @param string $path URL path.
 * @return string Mock home URL.
 */
function home_url( string $path = '/' ): string {
	return 'https://translation-retirement.test' . $path;
}

/** Return the single fixture blog ID.
 *
 * @return int Mock blog ID.
 */
function get_current_blog_id(): int {
	return 1;
}

/** Resolve the configured explicit-principal fixture.
 *
 * @param int $id User ID.
 * @return WP_User|null Matching mock user or absence.
 */
function get_userdata( int $id ): ?WP_User {
	return ( $GLOBALS['tr_user_id'] ?? 9 ) === $id && empty( $GLOBALS['tr_user_missing'] ) ? new WP_User( $id ) : null;
}

/** Record explicit capability checks for the current fixture principal.
 *
 * @param mixed  $user Candidate user.
 * @param string $capability Requested capability.
 * @return bool Mock capability result.
 */
function user_can( mixed $user, string $capability ): bool {
	$GLOBALS['tr_actor_checks'][] = array( $user instanceof WP_User ? $user->ID : $user, $capability );
	return 'manage_options' === $capability && true === ( $GLOBALS['tr_admin_allowed'] ?? true );
}

/** Record and answer the ordinary Library writability policy check.
 *
 * @param object $item Item under test.
 * @return mixed Mock policy result.
 */
function free_library_assert_item_library_writable( object $item ): mixed {
	$GLOBALS['tr_writable_checks'][] = $item->id;
	return $GLOBALS['tr_writable_allowed'] ?? true;
}

/** Record and answer the explicit-principal Library edit policy check.
 *
 * @param object $item Item under test.
 * @param array  $context Operation context.
 * @param int    $actor Explicit actor.
 * @return mixed Mock policy result.
 */
function free_library_user_can_edit_item( object $item, array $context, int $actor ): mixed {
	$GLOBALS['tr_edit_checks'][] = array( $item->id, $context, $actor );
	return $GLOBALS['tr_edit_allowed'] ?? true;
}

/** Normalize the fixture language as the service's helper expects.
 *
 * @param mixed  $input Candidate language.
 * @param string $fallback Fallback language.
 * @return string Normalized language.
 */
function free_library_normalize_language_code( mixed $input, string $fallback = 'und' ): string {
	return is_string( $input ) && '' !== trim( $input ) ? strtolower( str_replace( '_', '-', trim( $input ) ) ) : $fallback;
}

/** Fail one explicit behavioral assertion.
 *
 * @param bool   $condition Expected condition.
 * @param string $message Assertion description.
 */
function tr_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		throw new RuntimeException( esc_html( $message ) );
	}
}

/** Identify the standalone mock error value.
 *
 * @param mixed $value Candidate value.
 * @return bool Whether it is an error.
 */
function tr_is_error( mixed $value ): bool {
	return $value instanceof WP_Error;
}

/** Convert native integer inputs into database text form.
 *
 * @param array $values Fixture row values.
 * @return array Database-shaped row.
 */
function tr_row( array $values ): array {
	return array_map( static fn( mixed $value ): mixed => is_int( $value ) ? (string) $value : $value, $values );
}

/** Reset the compact database and policy doubles for one independent case.
 *
 * @param array $legacy Legacy translation fixture rows.
 * @param array $items Canonical item fixture rows.
 * @param array $versions Canonical version fixture rows.
 * @return Translation_Retirement_Test_DB Fresh database double.
 */
function tr_fixture( array $legacy = array(), array $items = array(), array $versions = array() ): Translation_Retirement_Test_DB {
	// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The standalone matrix installs a disposable wpdb double for each case.
	$GLOBALS['wpdb']                         = new Translation_Retirement_Test_DB();
	$GLOBALS['wpdb']->legacy_rows            = $legacy;
	$GLOBALS['wpdb']->items                  = $items;
	$GLOBALS['wpdb']->versions               = $versions;
	$GLOBALS['tr_user_id']                   = 9;
	$GLOBALS['tr_user_missing']              = false;
	$GLOBALS['tr_admin_allowed']             = true;
	$GLOBALS['tr_writable_allowed']          = true;
	$GLOBALS['tr_edit_allowed']              = true;
	$GLOBALS['tr_writable_checks']           = array();
	$GLOBALS['tr_edit_checks']               = array();
	$GLOBALS['tr_actor_checks']              = array();
	$GLOBALS['tr_projection_override']       = null;
	$GLOBALS['tr_adapter_response']          = null;
	$GLOBALS['tr_adapter_throw']             = false;
	$GLOBALS['tr_adapter_checks']            = array();
	$GLOBALS['tr_lock_events']               = array();
	$GLOBALS['tr_local_paths']               = array();
	$GLOBALS['tr_transaction_probe_unknown'] = false;
	return $GLOBALS['wpdb'];
}

/** Return a standard directly bound provider version in database text form.
 *
 * @param array $overrides Exact fixture overrides.
 * @return array Canonical version row.
 */
function tr_version( array $overrides = array() ): array {
	return array_merge(
		array(
			'id'                  => '80',
			'item_id'             => '4',
			'author_id'           => '6',
			'file_type'           => 'subtitle',
			'source_type'         => 'provider_blob',
			'source_value'        => 'provider:opaque-80',
			'is_encrypted'        => '0',
			'original_filename'   => 'caption-original.srt',
			'language_code'       => 'fr',
			'variant_label'       => null,
			'version_role'        => 'subtitle',
			'is_primary'          => '0',
			'timeline_group'      => null,
			'source_version_id'   => null,
			'source_metadata'     => '{"legacy_translation":{"id":999}}',
			'readiness_status'    => 'ready',
			'playback_compatible' => '0',
			'provider_managed'    => '1',
			'source_hash'         => null,
			'date_created'        => '2026-01-01 00:00:00',
		),
		$overrides
	);
}

/** Return one default source-bearing legacy translation row.
 *
 * @param array $overrides Exact fixture overrides.
 * @return array Legacy translation row.
 */
function tr_legacy( array $overrides = array() ): array {
	return array_merge(
		array(
			'id'                => '10',
			'item_id'           => '4',
			'language'          => 'fr',
			'type'              => 'subtitle',
			'source_type'       => 'provider_blob',
			'source_value'      => 'provider:opaque-80',
			'notes'             => null,
			'is_encrypted'      => '0',
			'original_filename' => 'caption-original.srt',
		),
		$overrides
	);
}

/** Return one default canonical item preimage.
 *
 * @param array $overrides Exact fixture overrides.
 * @return array Item snapshot.
 */
function tr_item( array $overrides = array() ): array {
	return array_merge(
		array(
			'id'               => '4',
			'parent_id'        => '0',
			'author_id'        => '6',
			'content_revision' => '3',
			'status'           => 'published',
			'visibility'       => 'public',
			'lms_mode'         => 0,
			'extra_data'       => '{"keep":true}',
			'date_modified'    => '2026-01-01 00:00:00',
		),
		$overrides
	);
}

require_once __DIR__ . '/../free-library/includes/services/class-free-library-translation-retirement.php';

// An owned LMS row cannot use ordinary Library edit grants when the adapter is absent.
$tr_db                             = tr_fixture( array( tr_legacy() ), array( 4 => tr_item() ), array( tr_version() ) );
$GLOBALS['tr_projection_override'] = array(
	'kind'        => 'owned',
	'course_id'   => 51,
	'sync_mode'   => 'owned',
	'entity_type' => 'book',
	'reason'      => 'explicit_owned',
);
$tr_missing_adapter                = Free_Library_Translation_Retirement::plan( 9 );
tr_assert( tr_is_error( $tr_missing_adapter ) && 1 === count( $tr_db->legacy_rows ) && array() === $tr_db->writes, 'owned row refuses without the LMS adapter and makes no changes' );

// Declare the adapter only after the missing-class failure case.
if ( ! class_exists( 'Free_Library_LMS_Adapter', false ) ) {
	/** Non-I/O adapter result double for owned-projection policy cases. */
	final class Free_Library_LMS_Adapter {
		/** Return the configured explicit gateway decision.
		 *
		 * @param int    $course_id LMS course ID.
		 * @param string $action Requested projection action.
		 * @param int    $actor Explicit WordPress user ID.
		 * @return array Mock adapter response.
		 */
		public static function authorize_projection( int $course_id, string $action, int $actor ): array {
			$GLOBALS['tr_adapter_checks'][] = array( $course_id, $action, $actor );
			if ( true === ( $GLOBALS['tr_adapter_throw'] ?? false ) ) {
				throw new RuntimeException( 'mock adapter failure' );
			}
			$response = $GLOBALS['tr_adapter_response'] ?? null;
			if ( is_array( $response ) ) {
				return $response;
			}
			return array(
				'decision'              => 'allow',
				'reason'                => 'allowed',
				'course_id'             => $course_id,
				'published_revision_id' => 7,
				'source'                => 'gateway',
			);
		}
	}
}

$tr_db                             = tr_fixture( array( tr_legacy() ), array( 4 => tr_item() ), array( tr_version() ) );
$GLOBALS['tr_projection_override'] = array(
	'kind'        => 'owned',
	'course_id'   => 51,
	'sync_mode'   => 'owned',
	'entity_type' => 'book',
	'reason'      => 'explicit_owned',
);
$tr_owned_plan                     = Free_Library_Translation_Retirement::plan( 9 );
tr_assert( is_array( $tr_owned_plan ) && array() === $GLOBALS['tr_writable_checks'] && array() === $GLOBALS['tr_edit_checks'], 'owned allow is authorized only by LMS gateway decision' );
tr_assert( array( array( 51, 'content', 9 ) ) === $GLOBALS['tr_adapter_checks'], 'owned authorization uses exact course, content operation and explicit actor' );
$tr_owned_apply   = Free_Library_Translation_Retirement::apply( $tr_owned_plan, 9 );
$tr_owned_verify  = Free_Library_Translation_Retirement::verify( $tr_owned_plan, 9 );
$tr_owned_restore = Free_Library_Translation_Retirement::restore( $tr_owned_plan, 9 );
tr_assert( is_array( $tr_owned_apply ) && is_array( $tr_owned_verify ) && is_array( $tr_owned_restore ), 'owned gateway allow is repeated at apply, verify and restore reproof points' );
tr_assert( count( $GLOBALS['tr_adapter_checks'] ) >= 5 && array( 51, 'content', 9 ) === $GLOBALS['tr_adapter_checks'][1], 'every owned reproof requests the exact gateway content decision again' );

// Every owned-item gateway failure blocks the full family before mutation.
$tr_owned_failures = array(
	'deny'             => array(
		'decision'              => 'deny',
		'reason'                => 'denied',
		'course_id'             => 51,
		'published_revision_id' => 0,
		'source'                => 'gateway',
	),
	'unavailable'      => array(
		'decision'              => 'unavailable',
		'reason'                => 'offline',
		'course_id'             => 51,
		'published_revision_id' => 0,
		'source'                => 'none',
	),
	'unpublished'      => array(
		'decision'              => 'not_published',
		'reason'                => 'not_published',
		'course_id'             => 51,
		'published_revision_id' => 0,
		'source'                => 'gateway',
	),
	'malformed'        => array(
		'decision'              => 'allow',
		'reason'                => 'allowed',
		'course_id'             => 51,
		'published_revision_id' => 7,
	),
	'wrong_course'     => array(
		'decision'              => 'allow',
		'reason'                => 'allowed',
		'course_id'             => 52,
		'published_revision_id' => 7,
		'source'                => 'gateway',
	),
	'wrong_source'     => array(
		'decision'              => 'allow',
		'reason'                => 'allowed',
		'course_id'             => 51,
		'published_revision_id' => 7,
		'source'                => 'none',
	),
	'missing_revision' => array(
		'decision'              => 'allow',
		'reason'                => 'allowed',
		'course_id'             => 51,
		'published_revision_id' => 0,
		'source'                => 'gateway',
	),
);
foreach ( $tr_owned_failures as $tr_case => $tr_response ) {
	$tr_db                             = tr_fixture( array( tr_legacy() ), array( 4 => tr_item() ), array( tr_version() ) );
	$GLOBALS['tr_projection_override'] = array(
		'kind'        => 'owned',
		'course_id'   => 51,
		'sync_mode'   => 'owned',
		'entity_type' => 'book',
		'reason'      => 'explicit_owned',
	);
	$GLOBALS['tr_adapter_response']    = $tr_response;
	$tr_failed_owned                   = Free_Library_Translation_Retirement::plan( 9 );
	tr_assert( tr_is_error( $tr_failed_owned ) && 1 === count( $tr_db->legacy_rows ) && array() === $tr_db->writes && ! $tr_db->active, 'owned ' . $tr_case . ' gateway response refuses the whole family unchanged' );
	tr_assert( array() === $GLOBALS['tr_writable_checks'] && array() === $GLOBALS['tr_edit_checks'], 'owned ' . $tr_case . ' response never falls back to ordinary grants' );
}
$tr_db                             = tr_fixture( array( tr_legacy() ), array( 4 => tr_item() ), array( tr_version() ) );
$GLOBALS['tr_projection_override'] = array(
	'kind'        => 'owned',
	'course_id'   => 51,
	'sync_mode'   => 'owned',
	'entity_type' => 'book',
	'reason'      => 'explicit_owned',
);
$GLOBALS['tr_adapter_throw']       = true;
$tr_throw_owned                    = Free_Library_Translation_Retirement::plan( 9 );
tr_assert( tr_is_error( $tr_throw_owned ) && 1 === count( $tr_db->legacy_rows ) && array() === $tr_db->writes, 'throwing LMS gateway refuses without mutation' );

$tr_db                             = tr_fixture( array( tr_legacy() ), array( 4 => tr_item() ), array( tr_version() ) );
$GLOBALS['tr_projection_override'] = array(
	'kind'        => 'ambiguous',
	'course_id'   => 0,
	'sync_mode'   => '',
	'entity_type' => 'book',
	'reason'      => 'ambiguous_marker',
);
$tr_ambiguous_owned                = Free_Library_Translation_Retirement::plan( 9 );
tr_assert( tr_is_error( $tr_ambiguous_owned ) && array() === $GLOBALS['tr_adapter_checks'] && array() === $GLOBALS['tr_writable_checks'], 'ambiguous projection refuses before either authority path' );

$tr_item_before    = tr_item();
$tr_version_before = tr_version();
$tr_db             = tr_fixture(
	array(
		tr_legacy(),
		tr_legacy(
			array(
				'id'                => '11',
				'item_id'           => '777',
				'language'          => 'pl',
				'type'              => 'text_translation',
				'source_type'       => null,
				'source_value'      => null,
				'notes'             => 'orphan note stays',
				'is_encrypted'      => '1',
				'original_filename' => null,
			)
		),
	),
	array( 4 => $tr_item_before ),
	array( $tr_version_before )
);
$tr_plan           = Free_Library_Translation_Retirement::plan( 9 );
tr_assert( is_array( $tr_plan ) && 2 === count( $tr_plan['records'] ), 'full-family plan contains both provider and source-less rows' );
tr_assert( 'canonical' === $tr_plan['records'][0]['action'] && 80 === $tr_plan['records'][0]['version_id'], 'unique exact provider tuple is the canonical counterpart' );
tr_assert( 'archive_placeholder' === $tr_plan['records'][1]['action'] && null === $tr_plan['records'][1]['version_id'], 'orphan source-less row is an explicit placeholder' );
tr_assert( null === $tr_plan['records'][1]['legacy']['original_filename'] && 'orphan note stays' === $tr_plan['records'][1]['legacy']['notes'], 'placeholder filename and notes remain exact preimage fields' );
tr_assert( 1 === count( $GLOBALS['tr_writable_checks'] ) && 9 === $GLOBALS['tr_edit_checks'][0][2] && array( 9, 'manage_options' ) === $GLOBALS['tr_actor_checks'][0], 'present item reproof receives the explicit admin actor' );
tr_assert( array() === $tr_db->writes && ! $tr_db->active, 'plan performs no writes or transaction control' );

$tr_apply = Free_Library_Translation_Retirement::apply( $tr_plan, 9 );
tr_assert( is_array( $tr_apply ) && 'completed' === $tr_apply['outcome'] && 2 === $tr_apply['selected_count'] && 1 === $tr_apply['canonical_count'] && 1 === $tr_apply['placeholder_count'] && false === $tr_apply['replay'], 'apply returns only the finite completed summary' );
tr_assert( array() === $tr_db->legacy_rows && $tr_item_before === $tr_db->items[4] && $tr_version_before === $tr_db->versions[0], 'apply removes only reviewed legacy rows and preserves canonical rows byte-for-byte' );
tr_assert( ! isset( $tr_db->items[777] ), 'orphan archival does not invent a missing item' );
tr_assert( array( array( 'acquire', 4, 0 ), array( 'acquire', 777, 0 ), array( 'release', 777 ), array( 'release', 4 ) ) === $GLOBALS['tr_lock_events'], 'item storage locks are acquired in sorted order and released in reverse' );
$tr_alias_value = json_decode( $tr_db->options_rows[ Free_Library_Translation_Retirement::ALIASES_OPTION ]['value'], true );
tr_assert(
	array(
		'item_id'    => 4,
		'version_id' => 80,
	) === $tr_alias_value['10'] && array(
		'item_id'    => 777,
		'version_id' => null,
	) === $tr_alias_value['11'],
	'aliases contain only exact item and nullable version IDs'
);
$tr_replay = Free_Library_Translation_Retirement::apply( $tr_plan, 9 );
tr_assert( is_array( $tr_replay ) && true === $tr_replay['replay'], 'exact apply replay recognizes its immutable receipt' );
$tr_writes_before_verify = count( $tr_db->writes );
$tr_verify               = Free_Library_Translation_Retirement::verify( $tr_plan, 9 );
tr_assert( is_array( $tr_verify ) && 'verify' === $tr_verify['operation'] && $tr_writes_before_verify === count( $tr_db->writes ), 'verify proves exact postimage without writes' );
$tr_restore = Free_Library_Translation_Retirement::restore( $tr_plan, 9 );
tr_assert( is_array( $tr_restore ) && 'restore' === $tr_restore['operation'] && false === $tr_restore['replay'], 'restore succeeds from the immutable apply receipt' );
tr_assert( 2 === count( $tr_db->legacy_rows ) && null === $tr_db->legacy_rows[1]['source_value'] && null === $tr_db->legacy_rows[1]['original_filename'], 'inverse preserves SQL NULLs in exact legacy fields' );
tr_assert( ! isset( $tr_db->options_rows[ Free_Library_Translation_Retirement::ALIASES_OPTION ] ), 'restore deletes an alias option that was initially absent' );
$tr_restore_replay = Free_Library_Translation_Retirement::restore( $tr_plan, 9 );
tr_assert( is_array( $tr_restore_replay ) && true === $tr_restore_replay['replay'], 'exact inverse replay proves the original preimage' );
$tr_reapply = Free_Library_Translation_Retirement::apply( $tr_plan, 9 );
tr_assert( tr_is_error( $tr_reapply ) && 'translation_retirement_apply_failed' === $tr_reapply->get_error_code(), 'apply refuses a manifest with an immutable restore receipt' );

// Existing aliases merge by IDs and restore their exact original JSON bytes.
$tr_db           = tr_fixture( array( tr_legacy() ), array( 4 => tr_item() ), array( tr_version() ) );
$tr_alias_before = '{ "999" : {"version_id":null,"item_id":999} }';
$tr_db->options_rows[ Free_Library_Translation_Retirement::ALIASES_OPTION ] = array(
	'value'    => $tr_alias_before,
	'autoload' => 'no',
);
$tr_alias_plan = Free_Library_Translation_Retirement::plan( 9 );
tr_assert( is_array( $tr_alias_plan ) && $tr_alias_before === $tr_alias_plan['aliases_before'], 'plan preserves the raw alias-option preimage' );
tr_assert( is_array( Free_Library_Translation_Retirement::apply( $tr_alias_plan, 9 ) ), 'apply merges a nonconflicting existing alias' );
tr_assert( is_array( Free_Library_Translation_Retirement::restore( $tr_alias_plan, 9 ) ) && $tr_alias_before === $tr_db->options_rows[ Free_Library_Translation_Retirement::ALIASES_OPTION ]['value'], 'inverse restores exact prior alias bytes' );

// A second family may apply after one family filled the old count cap.
$tr_db = tr_fixture( array( tr_legacy() ), array( 4 => tr_item() ), array( tr_version() ) );
$tr_prior_aliases = array();
for ( $tr_prior_id = 1000; $tr_prior_id < 1100; $tr_prior_id++ ) {
	$tr_prior_aliases[ (string) $tr_prior_id ] = array( 'item_id' => $tr_prior_id, 'version_id' => null );
}
$tr_db->options_rows[ Free_Library_Translation_Retirement::ALIASES_OPTION ] = array(
	'value'    => (string) json_encode( $tr_prior_aliases ),
	'autoload' => 'no',
);
$tr_second_family_plan = Free_Library_Translation_Retirement::plan( 9 );
tr_assert( is_array( $tr_second_family_plan ), 'a second family plans while 100 aliases from the first exist' );
tr_assert( is_array( Free_Library_Translation_Retirement::apply( $tr_second_family_plan, 9 ) ), 'a second family applies while 100 aliases from the first exist' );
$tr_merged_aliases = json_decode( (string) $tr_db->options_rows[ Free_Library_Translation_Retirement::ALIASES_OPTION ]['value'], true );
tr_assert( is_array( $tr_merged_aliases ) && 101 === count( $tr_merged_aliases ) && 4 === ( $tr_merged_aliases['10']['item_id'] ?? null ), 'the merged alias map holds both families' );

$tr_db = tr_fixture( array( tr_legacy() ), array( 4 => tr_item() ), array( tr_version() ) );
$tr_db->options_rows[ Free_Library_Translation_Retirement::ALIASES_OPTION ] = array(
	'value'    => '{"10":{"item_id":4,"version_id":81}}',
	'autoload' => 'no',
);
tr_assert( tr_is_error( Free_Library_Translation_Retirement::plan( 9 ) ), 'a preexisting conflicting alias blocks the complete family' );

// Unique quarantined provider correspondence may preserve an orphan's existing version.
$tr_orphan      = tr_fixture(
	array( tr_legacy( array( 'item_id' => '888' ) ) ),
	array(),
	array(
		tr_version(
			array(
				'item_id'          => '888',
				'readiness_status' => 'quarantined',
			)
		),
	)
);
$tr_orphan_plan = Free_Library_Translation_Retirement::plan( 9 );
tr_assert( is_array( $tr_orphan_plan ) && 80 === $tr_orphan_plan['records'][0]['version_id'] && array() === $tr_orphan->items, 'quarantined provider version is retained for a missing item without recreation' );
$tr_orphan->versions[0]['readiness_status'] = 'ready';
tr_assert( tr_is_error( Free_Library_Translation_Retirement::plan( 9 ) ), 'missing-item counterpart cannot be ready' );

// Every matching dimension is exact; ID-only legacy markers never establish identity.
$tr_mismatch_cases = array(
	'is_encrypted'      => array( '1' ),
	'language_code'     => array( 'de' ),
	'version_role'      => array( 'translated_document' ),
	'variant_label'     => array( 'different note' ),
	'source_type'       => array( 'other_provider' ),
	'source_value'      => array( 'provider:other' ),
	'original_filename' => array( 'different-name.srt' ),
);
foreach ( $tr_mismatch_cases as $field => $values ) {
	$version = tr_version( array( $field => $values[0] ) );
	$legacy  = tr_legacy();
	if ( 'variant_label' === $field ) {
		$legacy['notes'] = 'expected note';
	}
	tr_fixture( array( $legacy ), array( 4 => tr_item() ), array( $version ) );
	tr_assert( tr_is_error( Free_Library_Translation_Retirement::plan( 9 ) ), 'mismatched canonical ' . $field . ' is not a counterpart' );
}

tr_fixture(
	array( tr_legacy() ),
	array( 4 => tr_item() ),
	array(
		tr_version(
			array(
				'source_type'     => null,
				'source_value'    => null,
				'source_metadata' => '{"legacy_translation":{"id":10}}',
			)
		),
	)
);
tr_assert( tr_is_error( Free_Library_Translation_Retirement::plan( 9 ) ), 'legacy_translation ID marker alone never proves a source tuple' );
tr_fixture(
	array( tr_legacy() ),
	array( 4 => tr_item() ),
	array(
		tr_version(
			array(
				'source_type'     => 'local_file',
				'source_value'    => 'converted.vtt',
				'source_metadata' => '{"original_source_type":"provider_blob"}',
			)
		),
	)
);
tr_assert( tr_is_error( Free_Library_Translation_Retirement::plan( 9 ) ), 'missing original source value blocks metadata tuple correspondence' );
tr_fixture(
	array( tr_legacy() ),
	array( 4 => tr_item() ),
	array(
		tr_version(),
		tr_version(
			array(
				'id'               => '81',
				'readiness_status' => 'quarantined',
				'source_metadata'  => '{"legacy_translation":{"id":10}}',
			)
		),
	)
);
tr_assert( tr_is_error( Free_Library_Translation_Retirement::plan( 9 ) ), 'ready and quarantined exact candidates remain ambiguous despite marker metadata' );

// Each fixed SQL projection refuses a text row above its byte cap without accepting truncation.
$tr_oversized_rows = array(
	'legacy text'      => array(
		tr_legacy( array( 'notes' => str_repeat( 'n', 65537 ) ) ),
		array( 4 => tr_item() ),
		array( tr_version() ),
	),
	'item extra_data'  => array(
		tr_legacy(),
		array( 4 => tr_item( array( 'extra_data' => str_repeat( 'x', 65537 ) ) ) ),
		array( tr_version() ),
	),
	'version metadata' => array(
		tr_legacy(),
		array( 4 => tr_item() ),
		array( tr_version( array( 'source_metadata' => str_repeat( 'm', 65537 ) ) ) ),
	),
);
foreach ( $tr_oversized_rows as $tr_label => $tr_rows ) {
	$tr_db     = tr_fixture( array( $tr_rows[0] ), $tr_rows[1], $tr_rows[2] );
	$tr_before = $tr_db->legacy_rows;
	$tr_result = Free_Library_Translation_Retirement::plan( 9 );
	tr_assert( tr_is_error( $tr_result ) && $tr_before === $tr_db->legacy_rows && array() === $tr_db->writes, 'oversized ' . $tr_label . ' row refuses before truncation or mutation' );
}

// Present-item grants fail closed, while a missing row receives no grant call.
tr_fixture( array( tr_legacy() ), array( 4 => tr_item() ), array( tr_version() ) );
$GLOBALS['tr_writable_allowed'] = false;
tr_assert( tr_is_error( Free_Library_Translation_Retirement::plan( 9 ) ), 'present owned item denial blocks the entire family' );
tr_assert( 1 === count( $GLOBALS['tr_writable_checks'] ) && 1 === count( $GLOBALS['tr_edit_checks'] ), 'both exact policy decisions are evaluated with the explicit principal' );
$GLOBALS['tr_admin_allowed'] = false;
tr_assert( tr_is_error( Free_Library_Translation_Retirement::plan( 9 ) ), 'non-admin actor cannot create a plan' );
$GLOBALS['tr_admin_allowed']    = true;
$GLOBALS['tr_writable_allowed'] = true;
$GLOBALS['tr_edit_allowed']     = false;
tr_assert( tr_is_error( Free_Library_Translation_Retirement::plan( 9 ) ), 'explicit item-edit denial independently blocks a present item' );

// A fresh manifest comparison catches family, item, version and alias drift before deletion.
$tr_stale_mutations = array(
	'family row'     => static function ( Translation_Retirement_Test_DB $db ): void {
		$db->legacy_rows[] = tr_legacy(
			array(
				'id'           => '12',
				'source_value' => null,
				'source_type'  => null,
			)
		); },
	'item snapshot'  => static function ( Translation_Retirement_Test_DB $db ): void {
		$db->items[4]['status'] = 'archived'; },
	'version census' => static function ( Translation_Retirement_Test_DB $db ): void {
		$db->versions[0]['readiness_status'] = 'quarantined'; },
	'alias option'   => static function ( Translation_Retirement_Test_DB $db ): void {
		$db->options_rows[ Free_Library_Translation_Retirement::ALIASES_OPTION ] = array(
			'value'    => '{"999":{"item_id":999,"version_id":null}}',
			'autoload' => 'no',
		); },
);
foreach ( $tr_stale_mutations as $label => $mutate ) {
	$tr_db    = tr_fixture( array( tr_legacy() ), array( 4 => tr_item() ), array( tr_version() ) );
	$manifest = Free_Library_Translation_Retirement::plan( 9 );
	tr_assert( is_array( $manifest ), 'stale-case baseline plan exists: ' . $label );
	$mutate( $tr_db );
	$before = $tr_db->legacy_rows;
	$result = Free_Library_Translation_Retirement::apply( $manifest, 9 );
	tr_assert( tr_is_error( $result ) && 'not_committed' === $result->get_error_data()['outcome'] && $before === $tr_db->legacy_rows && ! $tr_db->active, 'stale ' . $label . ' rolls back without loss' );
}

// Unsupported schema, nonempty retired table and nontransactional engines block safely.
$tr_db = tr_fixture( array( tr_legacy() ), array( 4 => tr_item() ), array( tr_version() ) );
$tr_db->columns['wp_free_library_item_translations'][] = 'unexpected_column';
tr_assert( tr_is_error( Free_Library_Translation_Retirement::plan( 9 ) ), 'extra legacy columns are unsupported' );
$tr_db                    = tr_fixture( array( tr_legacy() ), array( 4 => tr_item() ), array( tr_version() ) );
$tr_db->present_tables[]  = 'wp_free_library_translations';
$tr_db->legacy_old_rows[] = array( 'id' => 1 );
tr_assert( tr_is_error( Free_Library_Translation_Retirement::plan( 9 ) ), 'a present nonempty older translations table blocks retirement' );
$tr_db                        = tr_fixture( array( tr_legacy() ), array( 4 => tr_item() ), array( tr_version() ) );
$tr_manifest                  = Free_Library_Translation_Retirement::plan( 9 );
$tr_db->engines['wp_options'] = 'MyISAM';
$tr_engine                    = Free_Library_Translation_Retirement::apply( $tr_manifest, 9 );
tr_assert( tr_is_error( $tr_engine ) && ! in_array( 'start', $tr_db->writes, true ), 'nontransactional option table refuses before transaction start' );

// A held local file proof catches bytes changing after plan.
$tr_path = tempnam( sys_get_temp_dir(), 'fltr-file-' );
tr_assert( is_string( $tr_path ), 'local proof fixture created' );
file_put_contents( $tr_path, "\xEF\xBB\xBFWEBVTT\n00:00:00.000 --> 00:00:01.000\ncaption\n" );
$tr_original_version                        = tr_version(
	array(
		'source_type'       => 'local_file',
		'source_value'      => 'converted-ref',
		'original_filename' => 'converted.vtt',
		'source_metadata'   => '{"original_source_type":"provider_blob","original_source_value":"provider:opaque-80"}',
	)
);
$tr_original_db                             = tr_fixture( array( tr_legacy() ), array( 4 => tr_item() ), array( $tr_original_version ) );
$GLOBALS['tr_local_paths']['converted-ref'] = $tr_path;
$tr_original_plan                           = Free_Library_Translation_Retirement::plan( 9 );
tr_assert( is_array( $tr_original_plan ) && 64 === strlen( $tr_original_plan['records'][0]['file_proof']['sha256'] ) && 'caption-original.srt' === $tr_original_plan['records'][0]['legacy']['original_filename'], 'converted original-source tuple keeps its old filename while proving the VTT' );
$tr_file_version                                  = tr_version(
	array(
		'source_type'       => 'local_file',
		'source_value'      => 'protected-local-ref',
		'original_filename' => 'converted.vtt',
		'source_metadata'   => null,
	)
);
$tr_file_legacy                                   = tr_legacy(
	array(
		'source_type'       => 'local_file',
		'source_value'      => 'protected-local-ref',
		'original_filename' => 'converted.vtt',
	)
);
$tr_file_db                                       = tr_fixture( array( $tr_file_legacy ), array( 4 => tr_item() ), array( $tr_file_version ) );
$GLOBALS['tr_local_paths']['protected-local-ref'] = $tr_path;
$tr_file_plan                                     = Free_Library_Translation_Retirement::plan( 9 );
tr_assert( is_array( $tr_file_plan ) && 64 === strlen( $tr_file_plan['records'][0]['file_proof']['sha256'] ), 'ready local subtitle receives a held bounded hash proof' );
file_put_contents( $tr_path, "WEBVTT\nchanged\n" );
$tr_file_apply = Free_Library_Translation_Retirement::apply( $tr_file_plan, 9 );
tr_assert( tr_is_error( $tr_file_apply ) && 1 === count( $tr_file_db->legacy_rows ), 'changed local bytes make apply stale and retain the legacy row' );
unlink( $tr_path );

// Both option and receipt insert failures roll back the same owned transaction.
foreach ( array(
	'alias insert'   => Free_Library_Translation_Retirement::ALIASES_OPTION,
	'receipt insert' => 'free_library_translation_retirement_receipt_v1_',
) as $label => $needle ) {
	$tr_db    = tr_fixture( array( tr_legacy() ), array( 4 => tr_item() ), array( tr_version() ) );
	$manifest = Free_Library_Translation_Retirement::plan( 9 );
	tr_assert( is_array( $manifest ), 'rollback baseline plan exists: ' . $label );
	$tr_db->fail_query = $needle;
	$before            = $tr_db->legacy_rows;
	$result            = Free_Library_Translation_Retirement::apply( $manifest, 9 );
	tr_assert( tr_is_error( $result ) && 'not_committed' === $result->get_error_data()['outcome'] && $before === $tr_db->legacy_rows && ! $tr_db->active, $label . ' failure rolls back row deletion' );
	tr_assert( in_array( 'rollback', $tr_db->writes, true ), $label . ' failure issues an owned rollback' );
}

// An external transaction is refused before this service issues transaction control.
$tr_db            = tr_fixture( array( tr_legacy() ), array( 4 => tr_item() ), array( tr_version() ) );
$tr_manifest      = Free_Library_Translation_Retirement::plan( 9 );
$tr_db->active    = true;
$tr_count_before  = count( $tr_db->queries );
$tr_external      = Free_Library_Translation_Retirement::apply( $tr_manifest, 9 );
$tr_after_queries = array_slice( $tr_db->queries, $tr_count_before );
tr_assert( tr_is_error( $tr_external ) && true === $tr_db->active, 'preexisting transaction remains active after refusal' );
tr_assert( ! array_filter( $tr_after_queries, static fn( string $query ): bool => in_array( $query, array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE', 'ROLLBACK AND NO CHAIN NO RELEASE' ), true ) ), 'non-idle transaction refusal performs no transaction control' );

// Query errors are never treated as absent rows or successful reads.
$tr_db             = tr_fixture( array( tr_legacy() ), array( 4 => tr_item() ), array( tr_version() ) );
$tr_db->fail_query = 'SELECT id,item_id,CASE WHEN';
$tr_failed_read    = Free_Library_Translation_Retirement::plan( 9 );
tr_assert( tr_is_error( $tr_failed_read ), 'failed current-family read blocks planning' );

// An uncertain commit keeps its possible postimage; replay resolves it by receipt.
$tr_db                 = tr_fixture( array( tr_legacy() ), array( 4 => tr_item() ), array( tr_version() ) );
$tr_manifest           = Free_Library_Translation_Retirement::plan( 9 );
$tr_db->unknown_commit = true;
$tr_uncertain          = Free_Library_Translation_Retirement::apply( $tr_manifest, 9 );
tr_assert( tr_is_error( $tr_uncertain ) && 'unknown' === $tr_uncertain->get_error_data()['outcome'] && ! $tr_db->active && array() === $tr_db->legacy_rows, 'uncertain commit is reported unknown without destructive retry' );
$tr_db->unknown_commit = false;
$tr_resolved           = Free_Library_Translation_Retirement::apply( $tr_manifest, 9 );
tr_assert( is_array( $tr_resolved ) && true === $tr_resolved['replay'], 'committed unknown state resolves only from exact receipt and postimage' );

// The download resolver reads only its private option and fails closed on corruption.
$tr_db = tr_fixture();
$tr_db->options_rows[ Free_Library_Translation_Retirement::ALIASES_OPTION ] = array(
	'value'    => '{"10":{"item_id":4,"version_id":80}}',
	'autoload' => 'no',
);
$tr_query_start   = count( $tr_db->queries );
$tr_alias         = Free_Library_Translation_Retirement::download_alias( 10 );
$tr_alias_queries = array_slice( $tr_db->queries, $tr_query_start );
tr_assert(
	array(
		'item_id'    => 4,
		'version_id' => 80,
	) === $tr_alias && 1 === count( $tr_alias_queries ) && str_contains( $tr_alias_queries[0], 'wp_options' ) && ! str_contains( $tr_alias_queries[0], 'translations' ),
	'download alias queries only the private option table'
);
$tr_db->options_rows[ Free_Library_Translation_Retirement::ALIASES_OPTION ]['value'] = '{"10":{"item_id":"4","version_id":80}}';
$tr_bad_alias = Free_Library_Translation_Retirement::download_alias( 10 );
tr_assert( tr_is_error( $tr_bad_alias ) && 'translation_download_unavailable' === $tr_bad_alias->get_error_code() && 503 === $tr_bad_alias->get_error_data()['status'], 'malformed alias never coerces and returns the matching unavailable response' );

echo "translation-retirement.test.php: all assertions passed\n";

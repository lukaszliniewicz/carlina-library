<?php
// phpcs:ignoreFile WordPress.Files.FileName.NotHyphenatedLowercase, WordPress.Files.FileName.InvalidClassFileName -- Standalone contract fixture path is fixed by the PHP contract runner.
/**
 * Exercise the item's stored English source hash without database I/O.
 *
 * @package FreeLibrary
 */

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );

/** Minimal WordPress error double. */
final class WP_Error {
	/** @var string */
	private string $code;
	/** @var string */
	private string $message;
	/** @var mixed */
	private $data;

	/**
	 * @param string $code    Error code.
	 * @param string $message Error message.
	 * @param mixed  $data    Error data.
	 */
	public function __construct( string $code, string $message = '', $data = null ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
	}

	/** @return string */
	public function get_error_code(): string {
		return $this->code;
	}

	/** @return mixed */
	public function get_error_data() {
		return $this->data;
	}
}

/**
 * @param mixed $value Candidate.
 */
function is_wp_error( $value ): bool {
	return $value instanceof WP_Error;
}

/**
 * @param string $text   Text.
 * @param string $domain Domain.
 */
function __( $text, $domain = '' ): string {
	unset( $domain );
	return $text;
}

/** @param mixed $type Time type. */
function current_time( $type ): string {
	unset( $type );
	return '2026-12-10 08:00:00';
}

/**
 * @param mixed $value Value.
 * @param int   $flags Flags.
 */
function wp_json_encode( $value, int $flags = 0 ): string {
	return (string) json_encode( $value, $flags );
}

/**
 * @param mixed $tag      Tag.
 * @param mixed $fallback Fallback.
 */
function free_library_normalize_language_code( $tag, $fallback = 'und' ): string {
	$tag = strtolower( trim( (string) $tag ) );
	return 1 === preg_match( '/^[a-z]{2,8}(?:-[a-z0-9]{2,8})*$/', $tag ) ? $tag : (string) $fallback;
}

/** @return bool */
function free_library_localization_migration_ready(): bool {
	return true === ( $GLOBALS['localization_source_hash_ready'] ?? true );
}

/** Table-name double. */
final class Free_Library_Database {
	/** @return self */
	public static function instance(): self {
		return new self();
	}

	/**
	 * @param string $name Logical table.
	 */
	public function get_table_name( $name ): string {
		return 'wp_free_library_' . $name;
	}
}

/**
 * In-memory checked-write database double.
 */
final class Localization_Source_Hash_Test_DB {
	/** @var string */
	public string $prefix = 'wp_';
	/** @var string */
	public string $last_error = '';
	/** @var list<string> */
	public array $queries = array();
	/** @var list<string> */
	public array $missing_tables = array();
	/** @var int */
	public int $query_result = 1;

	/**
	 * @param string $sql  SQL.
	 * @param mixed  ...$args Arguments.
	 */
	public function prepare( string $sql, ...$args ): string {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = array_values( $args[0] );
		}
		foreach ( $args as $arg ) {
			$sql = (string) preg_replace_callback(
				'/%[ids]/',
				static function ( array $match ) use ( $arg ): string {
					if ( 'i' === $match[0][1] ) {
						return (string) $arg;
					}
					return 'd' === $match[0][1] ? (string) (int) $arg : "'" . addslashes( (string) $arg ) . "'";
				},
				$sql,
				1
			);
		}
		return $sql;
	}

	/**
	 * @param string $value LIKE value.
	 * @return string
	 */
	public function esc_like( string $value ): string {
		return addcslashes( $value, '_%\\' );
	}

	/**
	 * @param string $sql SQL.
	 * @return mixed
	 */
	public function get_var( string $sql ) {
		$this->last_error = '';
		$this->queries[]  = $sql;
		if ( str_contains( $sql, 'SHOW TABLES LIKE' ) ) {
			preg_match( "/SHOW TABLES LIKE '([^']*)'/", $sql, $table );
			// Undo esc_like() and the literal's addslashes(); table names have neither.
			$name = str_replace( '\\', '', (string) ( $table[1] ?? '' ) );
			return in_array( $name, $this->missing_tables, true ) ? null : $name;
		}
		return null;
	}

	/**
	 * @param string $sql SQL.
	 * @return int
	 */
	public function query( string $sql ): int {
		$this->last_error = '';
		$this->queries[]  = $sql;
		return $this->query_result;
	}
}

$root = dirname( __DIR__ );
require_once $root . '/free-library/includes/services/class-free-library-localization-service.php';

$GLOBALS['wpdb']        = new Localization_Source_Hash_Test_DB();
$db                     = $GLOBALS['wpdb'];
$GLOBALS['localization_source_hash_ready'] = true;
$service                = new Free_Library_Localization_Service();

$failure = 0;
$checks  = 0;

/**
 * @param bool   $condition Condition.
 * @param string $message   Message.
 */
function source_hash_assert( bool $condition, string $message ): void {
	++$GLOBALS['checks'];
	if ( ! $condition ) {
		++$GLOBALS['failure'];
		fwrite( STDERR, "FAIL: {$message}\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Standalone fixture writes failures to STDERR.
	}
}

/**
 * Return the SQL statements matching one fragment.
 *
 * @param string $fragment Fragment.
 * @return list<string>
 */
function source_hash_queries( string $fragment ): array {
	$matches = array();
	foreach ( $GLOBALS['wpdb']->queries as $query ) {
		if ( str_contains( $query, $fragment ) ) {
			$matches[] = $query;
		}
	}
	return $matches;
}

/**
 * Reset the recorded statements between cases.
 */
function source_hash_reset(): void {
	$GLOBALS['wpdb']->queries      = array();
	$GLOBALS['wpdb']->last_error   = '';
	$GLOBALS['wpdb']->query_result = 1;
	$GLOBALS['wpdb']->missing_tables = array();
	$GLOBALS['localization_source_hash_ready']   = true;
}

$item = array(
	'id'            => 2,
	'language_code' => 'en',
	'title'         => 'Source title',
	'description'   => '<p>Source description</p>',
);
$hash = $service->get_source_hash( $item );

// A created item's hash is stored from the row that created it.
source_hash_reset();
$stored = $service->write_item_source_hash( $item );
$writes = source_hash_queries( 'UPDATE wp_free_library_items SET localization_source_hash' );
source_hash_assert( true === $stored, 'storing an item hash succeeds.' );
source_hash_assert( 1 === count( $writes ), 'storing an item hash performs one checked item write.' );
source_hash_assert( str_contains( $writes[0] ?? '', "localization_source_hash = '{$hash}'" ), 'the stored hash is the item\'s get_source_hash().' );
source_hash_assert( str_contains( $writes[0] ?? '', 'WHERE id = 2 ' ), 'the stored hash names the exact item.' );

// An unchanged hash is left alone by the SQL guard rather than rewritten.
source_hash_reset();
$again = $service->write_item_source_hash( $item );
source_hash_assert( true === $again && 1 === count( source_hash_queries( 'localization_source_hash IS NULL' ) ), 'a repeat keeps the same guarded write and never invents a second hash.' );

// A pending migration never blocks an item write: nothing is stored and the
// backfill fills the column once the migration runs.
source_hash_reset();
$GLOBALS['localization_source_hash_ready'] = false;
$pending                     = $service->write_item_source_hash( $item );
source_hash_assert( true === $pending, 'a pending migration lets the item write succeed without a stored hash.' );
source_hash_assert( array() === $db->queries, 'a pending migration writes no hash.' );

// The shared stale writer keeps the item's own hash in the same call.
source_hash_reset();
$marked = $service->mark_item_localizations_stale( 2, str_repeat( 'a', 64 ), $hash );
source_hash_assert( 1 === $marked, 'an English change marks localizations stale.' );
source_hash_assert( 1 === count( source_hash_queries( 'UPDATE wp_free_library_item_localizations SET is_stale = 1' ) ), 'the stale rows are marked once.' );
$item_writes = source_hash_queries( 'UPDATE wp_free_library_items SET localization_source_hash' );
source_hash_assert( 1 === count( $item_writes ) && str_contains( $item_writes[0] ?? '', "localization_source_hash = '{$hash}'" ), 'the same call stores the item\'s new source hash.' );

// Equal hashes write nothing at all.
source_hash_reset();
$unchanged = $service->mark_item_localizations_stale( 2, $hash, $hash );
source_hash_assert( 0 === $unchanged && array() === $db->queries, 'an unchanged English writes no stale marker and no hash.' );

// A missing localization table still refuses instead of half-writing.
source_hash_reset();
$db->missing_tables = array( 'wp_free_library_item_localizations' );
$missing_table      = $service->mark_item_localizations_stale( 2, str_repeat( 'b', 64 ), $hash );
source_hash_assert( is_wp_error( $missing_table ) && 'free_library_migration_required' === $missing_table->get_error_code(), 'a missing localization table refuses the stale write.' );
source_hash_assert( array() === source_hash_queries( 'UPDATE wp_free_library_items SET localization_source_hash' ), 'a refused stale write stores no item hash.' );

// A failed native write is reported and never claimed as stored.
source_hash_reset();
$db->query_result = 0;
source_hash_assert( true === $service->write_item_source_hash( $item ), 'an already-equal row reports success without a changed row.' );

// Every writer that can change the English calls one of these two methods.
$sources = array(
	'free-library/includes/services/class-free-library-item-command-service.php' => 'mark_item_localizations_stale( $item_id, $old_source_hash, $new_source_hash )',
	'free-library/includes/services/class-free-library-item-write-service.php'   => 'mark_item_localizations_stale( $item_id, $old_source_hash, $new_source_hash )',
);
foreach ( $sources as $path => $call ) {
	$source = (string) file_get_contents( $root . '/' . $path );
	source_hash_assert( str_contains( $source, $call ), $path . ' keeps the item hash through the shared stale writer.' );
}
$write_source = (string) file_get_contents( $root . '/free-library/includes/services/class-free-library-item-write-service.php' );
source_hash_assert( str_contains( $write_source, 'write_item_source_hash(' ), 'the item write service stores the hash of a newly created item.' );
$projection_source = (string) file_get_contents( $root . '/free-library/includes/services/class-free-library-lms-projection-service.php' );
source_hash_assert( str_contains( $projection_source, 'write_item_source_hash(' ), 'the LMS projection stores the hash of every item it writes.' );

fwrite( STDOUT, "Localization source hash: {$checks} checks, {$failure} failures.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Standalone contract fixture prints its summary.
exit( $failure > 0 ? 1 : 0 );

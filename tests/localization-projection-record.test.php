<?php
// phpcs:ignoreFile WordPress.Files.FileName.NotHyphenatedLowercase, WordPress.Files.FileName.InvalidClassFileName -- Standalone contract fixture path is fixed by the PHP contract runner.
/**
 * Exercise the version record of LMS-projected publications without database I/O.
 *
 * @package FreeLibrary
 */

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );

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

/**
 * @param string $type  Time type.
 * @param bool   $gmt   Whether the caller asked for UTC.
 */
function current_time( $type, $gmt = false ): string {
	unset( $type );
	return true === $gmt ? '2026-12-10 08:00:00' : '2026-12-10 10:00:00';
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
	return true === ( $GLOBALS['projection_record_ready'] ?? true );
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
 * In-memory projection record database double.
 */
final class Projection_Record_Test_DB {
	/** @var string */
	public string $prefix = 'wp_';
	/** @var string */
	public string $last_error = '';
	/** @var list<string> */
	public array $queries = array();
	/** @var array<string,mixed>|null */
	public ?array $item = null;
	/** @var array<string,mixed>|null */
	public ?array $version = null;
	/** @var array<string,mixed>|null */
	public ?array $localization = null;
	/** @var list<array<string,mixed>> */
	public array $inserts = array();
	/** @var list<array<string,mixed>> */
	public array $updates = array();
	/** @var int */
	public int $insert_id = 50;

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
			return str_replace( '\\', '', (string) ( $table[1] ?? '' ) );
		}
		return null;
	}

	/**
	 * @param string $sql  SQL.
	 * @param mixed  $mode Mode.
	 * @return array<string,mixed>|null
	 */
	public function get_row( string $sql, $mode = null ): ?array {
		unset( $mode );
		$this->last_error = '';
		$this->queries[]  = $sql;
		if ( str_contains( $sql, 'FROM wp_free_library_items ' ) ) {
			return $this->item;
		}
		if ( str_contains( $sql, 'FROM wp_free_library_item_localization_versions ' ) ) {
			return $this->version;
		}
		if ( str_contains( $sql, 'FROM wp_free_library_item_localizations ' ) ) {
			return $this->localization;
		}
		return null;
	}

	/**
	 * @param string              $table Table.
	 * @param array<string,mixed> $data  Values.
	 * @return int
	 */
	public function insert( string $table, array $data ): int {
		$this->last_error = '';
		$data['id']     = $this->insert_id;
		$this->inserts[] = array( 'table' => $table, 'data' => $data );
		if ( 'wp_free_library_item_localization_versions' === $table ) {
			$this->version = $data;
		}
		return 1;
	}

	/**
	 * @param string              $table Table.
	 * @param array<string,mixed> $data  Values.
	 * @param array<string,mixed> $where Predicate.
	 * @return int
	 */
	public function update( string $table, array $data, array $where ): int {
		$this->last_error = '';
		$this->updates[]  = array( 'table' => $table, 'data' => $data, 'where' => $where );
		if ( 'wp_free_library_item_localization_versions' === $table ) {
			$this->version = array_replace( (array) $this->version, $data );
		} elseif ( 'wp_free_library_item_localizations' === $table ) {
			$this->localization = array_replace( (array) $this->localization, $data );
		}
		return 1;
	}

	/**
	 * @param string $sql SQL.
	 * @return int
	 */
	public function query( string $sql ): int {
		$this->last_error = '';
		$this->queries[]  = $sql;
		return 1;
	}
}

$root = dirname( __DIR__ );
require_once $root . '/free-library/includes/services/class-free-library-localization-service.php';

$GLOBALS['wpdb']            = new Projection_Record_Test_DB();
$db                         = $GLOBALS['wpdb'];
$GLOBALS['projection_record_ready'] = true;
$service                    = new Free_Library_Localization_Service();

$failure = 0;
$checks  = 0;

/**
 * @param bool   $condition Condition.
 * @param string $message   Message.
 */
function projection_record_assert( bool $condition, string $message ): void {
	++$GLOBALS['checks'];
	if ( ! $condition ) {
		++$GLOBALS['failure'];
		fwrite( STDERR, "FAIL: {$message}\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Standalone fixture writes failures to STDERR.
	}
}

$item = array(
	'id'            => 1,
	'language_code' => 'en',
	'title'         => 'English title',
	'description'   => '<p>English body</p>',
);
$db->item = $item;
$hashes   = $service->unit_hashes( $item );
$hash     = $service->get_source_hash( $item );

$row = array(
	'id'                    => 40,
	'item_id'               => 1,
	'language_code'         => 'pl',
	'workflow_status'       => 'published',
	'provenance'            => 'manual',
	'managed_by'            => 'lms',
	'translator_id'         => 7,
	'reviewer_id'           => 9,
	'published_revision'    => 3,
	'published_title'       => 'Nowy tytuł',
	'published_description' => '<p>Nowy opis</p>',
	'published_source_hash' => $hash,
	'published_at'          => '2026-12-01 00:00:00',
	'published_version_id'  => 11,
);
$db->version      = array(
	'id'            => 11,
	'item_id'       => 1,
	'language_code' => 'pl',
	'title'         => 'Stary tytuł',
	'description'   => '<p>Stary opis</p>',
	'replaced_at'   => null,
);
$db->localization = $row;
$db->inserts      = array();
$db->updates      = array();

$recorded = $service->record_projected_publication( $row );
projection_record_assert( true === $recorded, 'a projected publication is recorded.' );
projection_record_assert( 1 === count( $db->inserts ), 'new projected text inserts exactly one version.' );
$version = $db->inserts[0]['data'] ?? array();
projection_record_assert( 'review' === ( $version['mode'] ?? null ), 'a manual projection with a reviewer is a review version.' );
projection_record_assert( 7 === ( $version['written_by'] ?? null ) && 9 === ( $version['accepted_by'] ?? null ), 'the version names its translator and reviewer.' );
projection_record_assert( 'person' === ( $version['accepted_via'] ?? null ) && '2026-12-01 00:00:00' === ( $version['accepted_at'] ?? null ), 'the reviewer accepted it as a person at the row\'s publication time.' );
projection_record_assert( array_key_exists( 'published_by', $version ) && null === $version['published_by'] && array_key_exists( 'worker', $version ) && null === $version['worker'], 'a projection names no publisher and no worker.' );
projection_record_assert( (string) json_encode( $hashes ) === ( $version['unit_hashes'] ?? null ), 'an unchanged English carries its current fingerprints.' );
$version_update = array();
foreach ( $db->updates as $update ) {
	if ( 'wp_free_library_item_localization_versions' === $update['table'] ) {
		$version_update = $update;
	}
}
projection_record_assert( '2026-12-10 08:00:00' === ( $version_update['data']['replaced_at'] ?? null ) && 11 === (int) ( $version_update['where']['id'] ?? 0 ), 'the previous live version is closed first.' );
$row_update = array();
foreach ( $db->updates as $update ) {
	if ( 'wp_free_library_item_localizations' === $update['table'] ) {
		$row_update = $update['data'];
	}
}
projection_record_assert( 'review' === ( $row_update['published_mode'] ?? null ) && 50 === (int) ( $row_update['published_version_id'] ?? 0 ), 'the row names its new live version and mode.' );
projection_record_assert( 'person' === ( $row_update['working_written_as'] ?? null ) && (string) json_encode( $hashes ) === ( $row_update['published_unit_hashes'] ?? null ), 'the row records whose text is live and its fingerprints.' );

// Republishing the same text writes no version at all.
$row['published_version_id'] = 50;
$db->version                 = $db->inserts[0]['data'];
$db->inserts                 = array();
$db->updates                 = array();
$same                        = $service->record_projected_publication( $row );
projection_record_assert( true === $same && array() === $db->inserts && array() === $db->updates, 'republishing identical projected text writes no version.' );

// A row with no live version gains one even when the text is unchanged.
$row['published_version_id'] = null;
$db->inserts                 = array();
$db->updates                 = array();
$first                        = $service->record_projected_publication( $row );
projection_record_assert( true === $first && 1 === count( $db->inserts ), 'a row without a live version gains its first one.' );

// An agent's publication is a model's, and a changed English drops the fingerprints.
$row['provenance']      = 'mcp';
$row['reviewer_id']     = 0;
$row['translator_id']   = 0;
$row['published_source_hash'] = str_repeat( 'a', 64 );
$row['published_title'] = 'Nowy tytuł 2';
$db->version            = array(
	'id'            => 50,
	'item_id'       => 1,
	'language_code' => 'pl',
	'title'         => 'Nowy tytuł',
	'description'   => '<p>Nowy opis</p>',
);
$db->inserts            = array();
$db->updates            = array();
$model                   = $service->record_projected_publication( $row );
$model_version           = $db->inserts[0]['data'] ?? array();
$model_row               = array();
foreach ( $db->updates as $update ) {
	if ( 'wp_free_library_item_localizations' === $update['table'] ) {
		$model_row = $update['data'];
	}
}
projection_record_assert( true === $model && 'model' === ( $model_version['mode'] ?? null ), 'a projection by an agent is a model version.' );
projection_record_assert( array_key_exists( 'written_by', $model_version ) && null === $model_version['written_by'] && array_key_exists( 'accepted_by', $model_version ) && null === $model_version['accepted_by'] && array_key_exists( 'accepted_via', $model_version ) && null === $model_version['accepted_via'], 'a model version records no person.' );
projection_record_assert( array_key_exists( 'unit_hashes', $model_version ) && null === $model_version['unit_hashes'], 'a changed English stores no fingerprints.' );
projection_record_assert( 'model' === ( $model_row['working_written_as'] ?? null ), 'a model publication records a model working text.' );

// Removing the row closes its live version first.
$db->version = array( 'id' => 50, 'item_id' => 1, 'language_code' => 'pl', 'title' => 'Nowy tytuł 2', 'description' => '<p>Nowy opis</p>', 'replaced_at' => null );
$db->updates = array();
$retired     = $service->retire_projected_publication( array( 'published_version_id' => 50 ) );
projection_record_assert( true === $retired && '2026-12-10 08:00:00' === ( $db->version['replaced_at'] ?? null ), 'a removed projection closes its live version.' );
$db->updates = array();
$nothing     = $service->retire_projected_publication( array( 'published_version_id' => null ) );
projection_record_assert( true === $nothing && array() === $db->updates, 'a row without a version needs no closing write.' );

// A pending migration refuses before writing.
$GLOBALS['projection_record_ready'] = false;
$refused                            = $service->record_projected_publication( $row );
projection_record_assert( is_wp_error( $refused ) && 'free_library_migration_required' === $refused->get_error_code(), 'a pending migration refuses the projected record.' );

// The projection calls the record methods after every row it writes and before it removes one.
$source = (string) file_get_contents( $root . '/free-library/includes/services/class-free-library-lms-projection-service.php' );
projection_record_assert( str_contains( $source, 'record_projected_publication( $row_after )' ), 'the projection records each row it writes.' );
projection_record_assert( str_contains( $source, 'retire_projected_publication( $row )' ), 'the projection closes the version of each row it removes.' );

fwrite( STDOUT, "Localization projection record: {$checks} checks, {$failure} failures.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Standalone contract fixture prints its summary.
exit( $failure > 0 ? 1 : 0 );

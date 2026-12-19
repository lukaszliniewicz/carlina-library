<?php
// phpcs:ignoreFile WordPress.Files.FileName.NotHyphenatedLowercase, WordPress.Files.FileName.InvalidClassFileName -- Standalone contract fixture path is fixed by the PHP contract runner.
/**
 * Exercise the idempotent localization record backfill without database I/O.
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
 * @param mixed $type Time type.
 * @param bool  $gmt  Whether the caller asked for UTC.
 */
function current_time( $type, $gmt = false ): string {
	unset( $type );
	return true === $gmt ? '2026-12-09 10:00:00' : '2026-12-09 11:00:00';
}

/**
 * Convert a stored site time to a UTC contract time, as WordPress does.
 *
 * The fixture site is one hour ahead of UTC.
 *
 * @param string $date   Stored site time.
 * @param string $format Requested format.
 */
function get_gmt_from_date( $date, $format = 'Y-m-d H:i:s' ): string {
	$timestamp = strtotime( $date . ' UTC' );
	return gmdate( $format, false === $timestamp ? 0 : $timestamp - 3600 );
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
 * In-memory joined localization/item database double.
 */
final class Localization_Backfill_Test_DB {
	/** @var string */
	public $last_error = '';
	/** @var int */
	public $insert_id = 0;
	/** @var list<array<string,mixed>> */
	public array $rows = array();
	/** @var list<array<string,mixed>> */
	public array $items = array();
	/** @var list<array<string,mixed>> */
	public array $inserts = array();
	/** @var list<array<string,mixed>> */
	public array $updates = array();
	/** @var list<string> */
	public array $queries = array();
	/** @var int */
	public int $next_version_id = 200;
	/** @var callable|null */
	public $before_update = null;
	/** @var int|null */
	public ?int $transaction_mark = null;
	/** @var list<array<string,mixed>> */
	public array $versions = array();
	/** @var int|null */
	public ?int $transaction_version_mark = null;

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
	 * @param string $sql  SQL.
	 * @param mixed  $mode Mode.
	 * @return list<array<string,mixed>>
	 */
	public function get_results( string $sql, $mode = null ): array {
		unset( $mode );
		$this->last_error = '';
		$this->queries[]  = $sql;
		preg_match( '/LIMIT (\d+)/', $sql, $limit );
		$max = (int) ( $limit[1] ?? 100 );
		if ( str_contains( $sql, 'FROM wp_free_library_items WHERE localization_source_hash IS NULL' ) ) {
			preg_match( '/id > (\d+)/', $sql, $cursor );
			$after = (int) ( $cursor[1] ?? 0 );
			$rows  = array();
			foreach ( $this->items as $item ) {
				if ( null !== ( $item['localization_source_hash'] ?? null ) || (int) $item['id'] <= $after ) {
					continue;
				}
				$rows[] = $item;
				if ( count( $rows ) >= $max ) {
					break;
				}
			}
			return $rows;
		}
		preg_match( '/l\.id > (\d+)/', $sql, $cursor );
		$after = (int) ( $cursor[1] ?? 0 );
		$rows  = array();
		foreach ( $this->rows as $row ) {
			$due = null === ( $row['working_written_as'] ?? null )
				|| null === ( $row['working_unit_hashes'] ?? null )
				|| ( (int) ( $row['published_revision'] ?? 0 ) > 0 && (int) ( $row['published_version_id'] ?? 0 ) < 1 )
				|| ( 'in_review' === ( $row['workflow_status'] ?? '' ) && null === ( $row['handed_in'] ?? null ) )
				|| (
					'lms' === ( $row['managed_by'] ?? '' )
					&& (int) ( $row['published_revision'] ?? 0 ) > 0
					&& (int) ( $row['published_version_id'] ?? 0 ) > 0
					&& (
						(string) ( $row['live_title'] ?? '' ) !== (string) ( $row['published_title'] ?? '' )
						|| (string) ( $row['live_description'] ?? '' ) !== (string) ( $row['published_description'] ?? '' )
					)
				);
			if ( ! $due || (int) $row['id'] <= $after ) {
				continue;
			}
			$rows[] = $row;
			if ( count( $rows ) >= $max ) {
				break;
			}
		}
		return $rows;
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
		if ( null !== $this->before_update ) {
			( $this->before_update )( $this->rows );
		}
		if ( 'wp_free_library_item_localization_versions' === $table ) {
			foreach ( $this->versions as $index => $version ) {
				if ( (int) $version['id'] !== (int) ( $where['id'] ?? 0 ) ) {
					continue;
				}
				foreach ( $where as $field => $expected ) {
					if ( 'id' === $field ) {
						continue;
					}
					if ( ( $version[ $field ] ?? null ) !== $expected ) {
						return 0;
					}
				}
				$this->versions[ $index ] = array_replace( $version, $data );
				return 1;
			}
			return 0;
		}
		if ( 'wp_free_library_items' === $table ) {
			foreach ( $this->items as $index => $item ) {
				if ( (int) $item['id'] !== (int) ( $where['id'] ?? 0 ) ) {
					continue;
				}
				if ( null !== ( $item['localization_source_hash'] ?? null ) ) {
					return 0;
				}
				$this->items[ $index ] = array_replace( $item, $data );
				return 1;
			}
			return 0;
		}
		foreach ( $this->rows as $index => $row ) {
			if ( (int) $row['id'] !== (int) ( $where['id'] ?? 0 ) ) {
				continue;
			}
			foreach ( $where as $field => $expected ) {
				if ( 'id' === $field ) {
					continue;
				}
				if ( ( $row[ $field ] ?? null ) !== $expected ) {
					return 0;
				}
			}
			$updated_row = array_replace( $row, $data );
			if ( array_key_exists( 'published_version_id', $data ) && array_key_exists( 'published_mode', $data ) ) {
				$updated_row['live_title']       = (string) ( $row['published_title'] ?? '' );
				$updated_row['live_description'] = (string) ( $row['published_description'] ?? '' );
			}
			$this->rows[ $index ] = $updated_row;
			return 1;
		}
		return 0;
	}

	/**
	 * @param string              $table Table.
	 * @param array<string,mixed> $data  Values.
	 * @return int
	 */
	public function insert( string $table, array $data ): int {
		unset( $table );
		$this->last_error = '';
		++$this->next_version_id;
		$this->insert_id = $this->next_version_id;
		$this->inserts[] = $data;
		$this->versions[] = array_merge( $data, array( 'id' => $this->next_version_id ) );
		return 1;
	}

	/**
	 * @param string $sql SQL.
	 * @return int
	 */
	public function query( string $sql ): int {
		$this->last_error = '';
		$this->queries[]  = $sql;
		if ( 'START TRANSACTION' === $sql ) {
			$this->transaction_mark         = count( $this->inserts );
			$this->transaction_version_mark = count( $this->versions );
		} elseif ( false !== strpos( $sql, 'ROLLBACK' ) ) {
			if ( null !== $this->transaction_mark ) {
				array_splice( $this->inserts, $this->transaction_mark );
			}
			if ( null !== $this->transaction_version_mark ) {
				array_splice( $this->versions, $this->transaction_version_mark );
			}
			$this->transaction_mark         = null;
			$this->transaction_version_mark = null;
		} elseif ( false !== strpos( $sql, 'COMMIT' ) ) {
			$this->transaction_mark         = null;
			$this->transaction_version_mark = null;
		}
		return 1;
	}
}

$root = dirname( __DIR__ );
require_once $root . '/free-library/includes/services/class-free-library-localization-service.php';
require_once $root . '/free-library/includes/core/class-free-library-localization-record-migration.php';

$GLOBALS['wpdb'] = new Localization_Backfill_Test_DB();
$db              = $GLOBALS['wpdb'];
$service         = new Free_Library_Localization_Service();
$current_hash    = $service->get_source_hash(
	array(
		'id'            => 1,
		'language_code' => 'en',
		'title'         => 'Source title',
		'description'   => '<p>Source description</p>',
	)
);
$hashes          = $service->unit_hashes(
	array(
		'id'            => 1,
		'language_code' => 'en',
		'title'         => 'Source title',
		'description'   => '<p>Source description</p>',
	)
);
$base            = array(
	'item_id'               => 1,
	'language_code'         => 'pl',
	'item_title'            => 'Source title',
	'item_description'      => '<p>Source description</p>',
	'item_language_code'    => 'en',
	'title'                 => 'Stary tytuł',
	'description'           => 'Opis',
	'workflow_status'       => 'draft',
	'working_written_as'    => null,
	'working_unit_hashes'   => null,
	'published_revision'    => 0,
	'published_version_id'  => null,
	'published_title'       => null,
	'published_description' => null,
	'published_source_hash' => null,
	'published_at'          => null,
	'provenance'            => 'manual',
	'managed_by'            => 'library',
	'reviewer_id'           => 0,
	'translator_id'         => 0,
	'handed_in'             => null,
	'date_modified'         => '2026-01-01 00:00:00',
	'source_hash'           => $current_hash,
	'live_title'            => null,
	'live_description'      => null,
);

$failure = 0;
$checks  = 0;

/**
 * @param bool   $condition Condition.
 * @param string $message   Message.
 */
function backfill_assert( bool $condition, string $message ): void {
	++$GLOBALS['checks'];
	if ( ! $condition ) {
		++$GLOBALS['failure'];
		fwrite( STDERR, "FAIL: {$message}\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Standalone fixture writes failures to STDERR.
	}
}

/**
 * Return the update recorded for one table and row.
 *
 * @param string $table Table.
 * @param int    $id    Row identifier.
 * @return array<string,mixed>
 */
function backfill_update( string $table, int $id ): array {
	$found = array();
	foreach ( $GLOBALS['wpdb']->updates as $update ) {
		if ( $table === $update['table'] && $id === (int) ( $update['where']['id'] ?? 0 ) ) {
			$found = $update['data'];
		}
	}
	return $found;
}

$db->items = array(
	array(
		'id'                        => 1,
		'language_code'             => 'en',
		'title'                     => 'Source title',
		'description'               => '<p>Source description</p>',
		'localization_source_hash'  => null,
	),
	array(
		'id'                        => 2,
		'language_code'             => 'en',
		'title'                     => 'Other source',
		'description'               => '<p>Other body</p>',
		'localization_source_hash'  => 'already-stored',
	),
);
$db->rows = array(
	array_replace(
		$base,
		array(
			'id'                   => 10,
			'published_revision'   => 3,
			'published_title'      => 'Stary tytuł',
			'published_description' => 'Opis',
			'published_source_hash' => $current_hash,
			'published_at'         => '2026-01-02 03:04:05',
			'reviewer_id'          => 9,
		)
	),
	array_replace(
		$base,
		array(
			'id'         => 11,
			'provenance' => 'mcp',
			'title'      => 'MCP title',
			'description' => 'MCP description',
		)
	),
	array_replace(
		$base,
		array(
			'id'                  => 12,
			'working_written_as'  => 'person',
			'working_unit_hashes' => '{"title":"existing"}',
			'published_revision'  => 2,
			'published_version_id' => 7,
			'published_title'     => 'Stary tytuł',
			'published_description' => 'Opis',
			'published_source_hash' => $current_hash,
			'published_at'        => '2026-01-01 00:00:00',
		)
	),
	array_replace(
		$base,
		array(
			'id'                    => 13,
			'provenance'            => 'mcp',
			'published_revision'    => 5,
			'published_version_id'  => 8,
			'published_title'       => 'Same title',
			'published_description' => 'Same description',
			'published_source_hash' => 'stale-hash',
			'source_hash'           => 'stale-hash',
			'live_title'            => 'Same title',
			'live_description'      => 'Same description',
			'date_modified'         => '2026-02-02 00:00:00',
			'published_at'          => null,
		)
	),
	array_replace(
		$base,
		array(
			'id'                    => 14,
			'working_written_as'    => 'person',
			'working_unit_hashes'   => '{}',
			'published_revision'    => 4,
			'published_title'       => 'Other live text',
			'published_description' => 'Other live description',
			'published_source_hash' => $current_hash,
			'published_at'          => '2026-03-03 00:00:00',
			'reviewer_id'           => 3,
		)
	),
	array_replace(
		$base,
		array(
			'id'                    => 15,
			'workflow_status'       => 'in_review',
			'working_written_as'    => 'person',
			'working_unit_hashes'   => '{"title":"existing"}',
			'translator_id'         => 7,
			'date_modified'         => '2026-04-01 12:00:00',
		)
	),
	array_replace(
		$base,
		array(
			'id'                    => 16,
			'managed_by'            => 'lms',
			'published_revision'    => 6,
			'published_version_id'  => 21,
			'published_title'       => 'Kurs tytuł',
			'published_description' => '<p>Kurs opis</p>',
			'published_source_hash' => $current_hash,
			'published_at'          => '2026-04-02 00:00:00',
			'reviewer_id'           => 9,
			'translator_id'         => 7,
			'live_title'            => 'Stary kurs',
			'live_description'      => '<p>Stary opis kursu</p>',
			'working_written_as'    => 'model',
			'working_unit_hashes'   => '{"title":"existing"}',
		)
	),
	array_replace(
		$base,
		array(
			'id'                    => 18,
			'managed_by'            => 'lms',
			'published_revision'    => 2,
			'published_version_id'  => null,
			'published_title'       => 'Model kurs',
			'published_description' => '<p>Model opis</p>',
			'published_source_hash' => 'stale-hash',
			'published_at'          => '2026-04-04 00:00:00',
			'provenance'            => 'mcp',
			'reviewer_id'           => 0,
			'translator_id'         => 7,
			'working_written_as'    => 'model',
			'working_unit_hashes'   => '{"title":"existing"}',
		)
	),
	array_replace(
		$base,
		array(
			'id'                    => 17,
			'managed_by'            => 'lms',
			'published_revision'    => 6,
			'published_version_id'  => 22,
			'published_title'       => 'Nowy kurs',
			'published_description' => '<p>Nowy opis</p>',
			'published_source_hash' => 'stale-hash',
			'published_at'          => '2026-04-03 00:00:00',
			'reviewer_id'           => 0,
			'translator_id'         => 7,
			'live_title'            => 'Nowy kurs',
			'live_description'      => '<p>Nowy opis</p>',
			'working_written_as'    => 'model',
			'working_unit_hashes'   => '{"title":"existing"}',
		)
	),
);

$db->versions = array(
	array(
		'id'            => 21,
		'item_id'       => 1,
		'language_code' => 'pl',
		'title'         => 'Stary kurs',
		'description'   => '<p>Stary opis kursu</p>',
		'replaced_at'   => null,
	),
);

$first = Free_Library_Localization_Record_Migration::backfill();
backfill_assert(
	array(
		'source_hash'         => 1,
		'working_written_as'  => 3,
		'working_unit_hashes' => 2,
		'handed_in'           => 1,
		'versions_review'     => 3,
		'versions_model'      => 1,
		'conflict'            => 0,
	) === $first,
	'the first run reports every filled outcome.'
);

$by_id = array();
foreach ( $db->rows as $row ) {
	$by_id[ (int) $row['id'] ] = $row;
}
backfill_assert( 'person' === $by_id[10]['working_written_as'], 'a manual row becomes a person\'s working text.' );
backfill_assert( 'model' === $by_id[11]['working_written_as'] && 'model' === $by_id[13]['working_written_as'], 'an mcp row becomes a model\'s working text.' );
backfill_assert( null === $by_id[13]['working_unit_hashes'], 'a stale source hash leaves the working fingerprints NULL.' );
backfill_assert( (string) json_encode( $hashes ) === $by_id[10]['working_unit_hashes'], 'a current source hash fills the working fingerprints.' );
backfill_assert( 'review' === $by_id[10]['published_mode'] && 201 === $by_id[10]['published_version_id'], 'a manual publication gains a review version.' );
backfill_assert( 'review' === $by_id[14]['published_mode'] && 202 === $by_id[14]['published_version_id'], 'a publication whose live text differs gains a review version.' );

$handed = json_decode( (string) $by_id[15]['handed_in'], true );
backfill_assert(
	is_array( $handed )
	&& 7 === ( $handed['by'] ?? null )
	&& 'person' === ( $handed['via'] ?? null )
	&& array_key_exists( 'worker', $handed )
	&& null === $handed['worker']
	&& '2026-04-01T11:00:00Z' === ( $handed['at'] ?? null )
	&& '' === ( $handed['note'] ?? null ),
	'a handed-in row records its person, the agent channel, its site time and an empty note.'
);

$versions = array();
foreach ( $db->inserts as $version ) {
	$versions[ (int) $version['item_id'] . ':' . $version['title'] ] = $version;
}
$first_version = $versions['1:Stary tytuł'];
backfill_assert( 'review' === $first_version['mode'] && null === $first_version['written_by'], 'a library review version records no writer.' );
backfill_assert( 9 === $first_version['accepted_by'] && 9 === $first_version['published_by'] && 'person' === $first_version['accepted_via'], 'a library review version records the reviewer as acceptor and publisher.' );
backfill_assert( '2026-01-02 03:04:05' === $first_version['accepted_at'] && '2026-01-02 03:04:05' === $first_version['published_at'], 'a library review version keeps the row\'s publication time.' );
backfill_assert( (string) json_encode( $hashes ) === $first_version['unit_hashes'], 'a current publication hash carries the fingerprints.' );

$other_version = $versions['1:Other live text'];
backfill_assert( 'review' === $other_version['mode'] && 3 === $other_version['accepted_by'] && 3 === $other_version['published_by'] && (string) json_encode( $hashes ) === $other_version['unit_hashes'], 'a differing live text keeps its review facts and fingerprints.' );

$lms_version = $versions['1:Kurs tytuł'];
backfill_assert( 'review' === $lms_version['mode'] && 7 === $lms_version['written_by'] && 9 === $lms_version['accepted_by'], 'a projected person\'s version names its translator and reviewer.' );
backfill_assert( 'person' === $lms_version['accepted_via'] && null === $lms_version['published_by'] && null === $lms_version['worker'], 'a projected version accepts as a person and names no publisher or worker.' );
backfill_assert( (string) json_encode( $hashes ) === $lms_version['unit_hashes'], 'a projected version with the current English carries its fingerprints.' );
backfill_assert( 'person' === $by_id[16]['working_written_as'], 'a projected review text records a person\'s working text.' );
$model_version = $versions['1:Model kurs'];
backfill_assert( 'model' === $model_version['mode'] && null === $model_version['written_by'] && null === $model_version['accepted_by'], 'a projected model version records no person.' );
backfill_assert( null === $model_version['unit_hashes'] && 'model' === $by_id[18]['working_written_as'], 'a projected model text with a stale English keeps no fingerprints and records a model working text.' );

$unfilled_items = array();
foreach ( $db->items as $item ) {
	if ( null === ( $item['localization_source_hash'] ?? null ) ) {
		$unfilled_items[] = $item['id'];
	}
}
backfill_assert( array() === $unfilled_items, 'the item pass fills every item.' );

$inserts_before = count( $db->inserts );
$updates_before = count( $db->updates );
$second         = Free_Library_Localization_Record_Migration::backfill();
backfill_assert(
	array(
		'source_hash'         => 0,
		'working_written_as'  => 0,
		'working_unit_hashes' => 0,
		'handed_in'           => 0,
		'versions_review'     => 0,
		'versions_model'      => 0,
		'conflict'            => 0,
	) === $second,
	'a second run reports no changes.'
);
backfill_assert( $inserts_before === count( $db->inserts ) && $updates_before === count( $db->updates ), 'a second run writes nothing.' );

// A published row unpublished between the read and the update is a conflict:
// the transaction rolls back with its version and nothing is written.
$db->rows = array(
	array_replace(
		$base,
		array(
			'id'                    => 20,
			'published_revision'    => 2,
			'published_title'       => 'Stary tytuł',
			'published_description' => 'Opis',
			'published_source_hash' => $current_hash,
			'published_at'          => '2026-01-02 03:04:05',
			'reviewer_id'           => 9,
		)
	),
);
$db->inserts         = array();
$db->updates         = array();
$db->before_update   = static function ( array &$rows ): void {
	foreach ( $rows as $index => $row ) {
		if ( 20 === (int) ( $row['id'] ?? 0 ) ) {
			$rows[ $index ]['published_revision']    = 0;
			$rows[ $index ]['published_title']       = null;
			$rows[ $index ]['published_description'] = null;
			$rows[ $index ]['published_source_hash'] = null;
			$rows[ $index ]['published_at']          = null;
		}
	}
};
$conflicted          = Free_Library_Localization_Record_Migration::backfill();
$db->before_update   = null;
backfill_assert(
	array(
		'source_hash'         => 0,
		'working_written_as'  => 0,
		'working_unit_hashes' => 0,
		'handed_in'           => 0,
		'versions_review'     => 0,
		'versions_model'      => 0,
		'conflict'            => 1,
	) === $conflicted,
	'a row unpublished between the read and the update is reported as one conflict.'
);
backfill_assert( array() === $db->inserts && 20 === (int) $db->rows[0]['id'] && null === $db->rows[0]['published_version_id'], 'a conflicted row and its version are rolled back.' );

$db->inserts = array();
$db->updates = array();
$after       = Free_Library_Localization_Record_Migration::backfill();
backfill_assert(
	array(
		'source_hash'         => 0,
		'working_written_as'  => 1,
		'working_unit_hashes' => 1,
		'handed_in'           => 0,
		'versions_review'     => 0,
		'versions_model'      => 0,
		'conflict'            => 0,
	) === $after,
	'a later run fills the now unpublished row without a version.'
);
backfill_assert( array() === $db->inserts, 'the now unpublished row creates no version.' );

// A projected row whose live version differs closes the version it supersedes.
$db->rows = array(
	array_replace(
		$base,
		array(
			'id'                    => 31,
			'managed_by'            => 'lms',
			'published_revision'    => 6,
			'published_version_id'  => 30,
			'published_title'       => 'Kurs tytuł',
			'published_description' => '<p>Kurs opis</p>',
			'published_source_hash' => $current_hash,
			'published_at'          => '2026-04-02 00:00:00',
			'reviewer_id'           => 9,
			'translator_id'         => 7,
			'live_title'            => 'Stary kurs',
			'live_description'      => '<p>Stary opis kursu</p>',
			'working_written_as'    => 'model',
			'working_unit_hashes'   => '{"title":"existing"}',
		)
	),
);
$db->versions      = array(
	array(
		'id'            => 30,
		'item_id'       => 1,
		'language_code' => 'pl',
		'title'         => 'Stary kurs',
		'description'   => '<p>Stary opis kursu</p>',
		'replaced_at'   => null,
	),
);
$db->inserts       = array();
$db->updates       = array();
$db->next_version_id = 200;
$projected_backfill = Free_Library_Localization_Record_Migration::backfill();
backfill_assert( is_array( $projected_backfill ) && 1 === (int) ( $projected_backfill['versions_review'] ?? 0 ), 'a projected row with differing live text gains one review version.' );
$live_versions = array_values(
	array_filter(
		$db->versions,
		static function ( array $version ): bool {
			return 1 === (int) ( $version['item_id'] ?? 0 ) && 'pl' === ( $version['language_code'] ?? '' ) && null === ( $version['replaced_at'] ?? null );
		}
	)
);
backfill_assert( 1 === count( $live_versions ) && (int) ( $db->rows[0]['published_version_id'] ?? 0 ) === (int) ( $live_versions[0]['id'] ?? 0 ), 'exactly one live version remains for the item and language, and it is the row\'s published version.' );
$superseded = null;
foreach ( $db->versions as $version_row ) {
	if ( 30 === (int) $version_row['id'] ) {
		$superseded = $version_row;
	}
}
backfill_assert( '2026-04-02 00:00:00' === ( $superseded['replaced_at'] ?? null ), 'the superseded version is closed at the new version\'s publication time.' );
$versions_before_second = $db->versions;
$second_projected       = Free_Library_Localization_Record_Migration::backfill();
backfill_assert( is_array( $second_projected ) && 0 === (int) ( $second_projected['versions_review'] ?? 0 ) && $versions_before_second === $db->versions, 'a second run changes no version.' );

// The upgrade runner owns the backfill.
$migration_source = (string) file_get_contents( $root . '/free-library/includes/core/class-free-library-migration.php' );
backfill_assert( false !== strpos( $migration_source, "'localization_record_backfill'" ) && false !== strpos( $migration_source, 'Free_Library_Localization_Record_Migration::backfill()' ), 'the upgrade migration runs the record backfill.' );

fwrite( STDOUT, "Localization record backfill: {$checks} checks, {$failure} failures.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Standalone fixture prints its summary.
exit( $failure > 0 ? 1 : 0 );

<?php

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );

$GLOBALS['reading_workspace_migration_assertions'] = 0;
$GLOBALS['reading_workspace_dbdelta'] = array();

function reading_workspace_migration_assert( $condition, $label ) {
    if ( ! $condition ) {
        fwrite( STDERR, "FAIL: {$label}\n" );
        exit( 1 );
    }
    $GLOBALS['reading_workspace_migration_assertions']++;
}

function absint( $value ) { return abs( (int) $value ); }
function sanitize_text_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function wp_unslash( $value ) {
    if ( is_array( $value ) ) return array_map( 'wp_unslash', $value );
    return is_string( $value ) ? stripslashes( $value ) : $value;
}
$GLOBALS['reading_workspace_transients'] = array();
function get_transient( $key ) { return $GLOBALS['reading_workspace_transients'][ $key ] ?? false; }
function set_transient( $key, $value, $expiration = 0 ) { $GLOBALS['reading_workspace_transients'][ $key ] = $value; return true; }
function delete_transient( $key ) { unset( $GLOBALS['reading_workspace_transients'][ $key ] ); return true; }
function dbDelta( $sql ) {
    $GLOBALS['reading_workspace_dbdelta'][] = $sql;
    $GLOBALS['wpdb']->progress_table = true;
    $GLOBALS['wpdb']->annotations_table = true;
    $GLOBALS['wpdb']->tags_column = true;
    $GLOBALS['wpdb']->sort_key_column = true;
    $GLOBALS['wpdb']->item_location_index = true;
    return array();
}

final class Reading_Workspace_Migration_WPDB {
    public $prefix = 'wp_';
    public $progress_table = false;
    public $annotations_table = false;
    public $tags_column = false;
    public $sort_key_column = false;
    public $item_location_index = false;
    public $rows = array();
    public $last_error = '';
    public $queries = array();
    public $write_queries = array();
    public $stale_ids = array();
    public $scan_failure = false;
	/**
	 * SQL-normalized cursor and limit values used for fake row scans.
	 *
	 * @var array<int,array{cursor:int,limit:int}>
	 */
	public $scan_requests = array();

    public function get_charset_collate() { return ''; }

    public function esc_like( $value ) { return addcslashes( (string) $value, '_%\\' ); }

	public function prepare( $query, ...$args ) {
		foreach ( $args as $arg ) {
			$query = preg_replace_callback(
				'/%[ids]/',
				static function ( $matches ) use ( $arg ) {
					if ( '%i' === $matches[0] ) {
						return '`' . str_replace( '`', '``', (string) $arg ) . '`';
					}
					if ( '%d' === $matches[0] ) {
						return (string) (int) $arg;
					}
					return "'" . str_replace( "'", "''", (string) $arg ) . "'";
				},
				$query,
				1
			);
		}
		return $query;
	}

    public function get_var( $query ) {
        $this->queries[] = $query;
        $query = str_replace( '\\_', '_', $query );
        if ( false !== strpos( $query, 'reading_progress' ) ) return $this->progress_table ? 'wp_free_library_reading_progress' : null;
        if ( false !== strpos( $query, 'reading_annotations' ) ) return $this->annotations_table ? 'wp_free_library_reading_annotations' : null;
        return null;
    }

    public function get_results( $query, $output = null ) {
        $this->queries[] = $query;
        if ( false !== strpos( $query, "SHOW COLUMNS") ) {
            if ( false !== strpos( $query, "'tags'") ) return $this->tags_column ? array( (object) array( 'Field' => 'tags' ) ) : array();
            return $this->sort_key_column ? array( (object) array( 'Field' => 'sort_key' ) ) : array();
        }
        if ( false !== strpos( $query, 'SHOW INDEX' ) ) {
            return $this->item_location_index
                ? array(
                    (object) array( 'Non_unique' => 1, 'Seq_in_index' => 1, 'Column_name' => 'item_id' ),
                    (object) array( 'Non_unique' => 1, 'Seq_in_index' => 2, 'Column_name' => 'sort_key' ),
                )
                : array();
        }
        if ( false === strpos( $query, 'SELECT id, locator_json' ) ) return array();
        if ( $this->scan_failure ) {
            $this->last_error = 'forced scan failure';
            return null;
        }
        $this->last_error = '';
        preg_match( '/id > (\d+)/', $query, $cursor_match );
        preg_match( '/LIMIT (\d+)/', $query, $limit_match );
        $cursor = isset( $cursor_match[1] ) ? (int) $cursor_match[1] : 0;
        $limit = isset( $limit_match[1] ) ? (int) $limit_match[1] : 500;
        $rows = array_values( array_filter( $this->rows, static function( $row ) use ( $cursor ) {
            return (int) $row['id'] > $cursor && ( ! isset( $row['sort_key'] ) || null === $row['sort_key'] || '' === $row['sort_key'] );
        } ) );
        usort( $rows, static function( $left, $right ) { return (int) $left['id'] <=> (int) $right['id']; } );
		$this->scan_requests[] = array(
			'cursor' => $cursor,
			'limit'  => $limit,
		);
        return array_slice( $rows, 0, $limit );
    }

    public function query( $query ) {
        $this->queries[] = $query;
        if ( 0 !== strpos( ltrim( $query ), 'UPDATE ' ) ) return true;
        $this->write_queries[] = $query;
        preg_match( '/SET sort_key = \'([^\']*)\'.*?id = (\d+).*?BINARY locator_json = BINARY \'(.*)\'$/s', $query, $matches );
        if ( 4 !== count( $matches ) ) {
            $this->last_error = 'bad update';
            return false;
        }
        $sort_key = str_replace( "''", "'", $matches[1] );
        $id = (int) $matches[2];
        $locator_json = str_replace( "''", "'", $matches[3] );
        foreach ( $this->rows as &$row ) {
            if ( (int) $row['id'] !== $id ) continue;
            if ( ! empty( $this->stale_ids[ $id ] ) ) $row['locator_json'] = '{"page":999}';
            if ( ( $row['sort_key'] ?? '' ) !== '' || $row['locator_json'] !== $locator_json ) return 0;
            $row['sort_key'] = $sort_key;
            return 1;
        }
        return 0;
    }
}

$GLOBALS['wpdb'] = new Reading_Workspace_Migration_WPDB();

require_once dirname( __DIR__ ) . '/free-library/includes/class-free-library-database.php';
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-reading-workspace-migration.php';

$GLOBALS['wpdb']->rows = array(
    array( 'id' => 1, 'locator_json' => '{"page":7}', 'sort_key' => '' ),
    array( 'id' => 2, 'locator_json' => '{"epubCfi":"epubcfi(/6/4)"}', 'sort_key' => null ),
    array( 'id' => 3, 'locator_json' => '{"unknown":true}', 'sort_key' => '' ),
    array( 'id' => 4, 'locator_json' => '{"page":2}', 'sort_key' => 'custom:keep' ),
    array( 'id' => 5, 'locator_json' => '{"percentage":25.5}', 'sort_key' => '' ),
);
$GLOBALS['wpdb']->stale_ids[5] = true;
$GLOBALS['wpdb']->progress_table = true;
$GLOBALS['wpdb']->annotations_table = true;
$GLOBALS['wpdb']->sort_key_column = true;

$preflight = Free_Library_Reading_Workspace_Migration::preflight();
reading_workspace_migration_assert( $preflight['migration_required'] && 4 === $preflight['scanned'] && 3 === $preflight['derivable'] && 1 === $preflight['unresolved'] && 0 === $preflight['next_cursor'], 'preflight-completely-classifies-derivable-and-unresolved-blank-locators-without-requiring-tags-or-indexes' );
reading_workspace_migration_assert( array() === $GLOBALS['reading_workspace_dbdelta'] && array() === $GLOBALS['wpdb']->write_queries, 'preflight-is-read-only' );

$GLOBALS['wpdb']->sort_key_column = false;
$GLOBALS['wpdb']->queries = array();
Free_Library_Reading_Workspace_Migration::forget_schema_status();
$missing_sort_preflight = Free_Library_Reading_Workspace_Migration::preflight();
reading_workspace_migration_assert( $missing_sort_preflight['migration_required'] && 1 === $missing_sort_preflight['warnings'] && 0 === $missing_sort_preflight['errors'] && 0 === $missing_sort_preflight['scanned'] && 0 === $missing_sort_preflight['next_cursor'], 'missing-sort-schema-preflight-reports-maintenance-required-without-an-unsafe-row-scan' );
reading_workspace_migration_assert( array() === array_values( array_filter( $GLOBALS['wpdb']->queries, static function( $query ) { return false !== strpos( $query, 'SELECT id, locator_json' ); } ) ), 'missing-sort-schema-preflight-never-queries-a-nonexistent-sort-key-column' );
$GLOBALS['wpdb']->sort_key_column = true;
$GLOBALS['wpdb']->tags_column = true;
$GLOBALS['wpdb']->item_location_index = true;
$ready_schema_preflight = Free_Library_Reading_Workspace_Migration::preflight();
reading_workspace_migration_assert( $ready_schema_preflight['migration_required'] && 3 === $ready_schema_preflight['derivable'], 'preflight-requires-maintenance-for-derivable-legacy-rows-even-when-schema-is-ready' );

$first = Free_Library_Reading_Workspace_Migration::apply( 0, 2 );
reading_workspace_migration_assert( ! empty( $first['schema']['ready'] ) && 2 === $first['updated'] && 2 === $first['next_cursor'], 'apply-ensures-canonical-schema-and-updates-a-bounded-first-batch' );
reading_workspace_migration_assert( 2 === count( $GLOBALS['reading_workspace_dbdelta'] ) && false !== strpos( $GLOBALS['reading_workspace_dbdelta'][1], 'KEY item_location (item_id, sort_key)' ), 'schema-ensure-uses-one-canonical-reading-workspace-ddl-definition-with-exact-index' );

$second = Free_Library_Reading_Workspace_Migration::apply( $first['next_cursor'], 2 );
reading_workspace_migration_assert( 1 === $second['unresolved'] && 1 === $second['stale'] && 5 === $second['next_cursor'], 'apply-retains-unlocatable-rows-and-detects-a-concurrent-locator-change' );
foreach ( $GLOBALS['wpdb']->write_queries as $write_query ) {
    reading_workspace_migration_assert( false === stripos( $write_query, 'updated_at' ) && false === stripos( $write_query, 'selected_text' ) && false === stripos( $write_query, 'note' ) && false === stripos( $write_query, 'tags' ) && false === stripos( $write_query, 'visibility' ), 'apply-update-sql-touches-only-sort-key-and-never-annotation-content-or-timestamps' );
}

$third = Free_Library_Reading_Workspace_Migration::apply( $second['next_cursor'], 2 );
reading_workspace_migration_assert( 0 === $third['next_cursor'] && 0 === $third['updated'] && $third['migration_required'], 'a-resumed-final-batch-still-requires-a-full-pass-or-verify-before-claiming-convergence' );
reading_workspace_migration_assert( 'custom:keep' === $GLOBALS['wpdb']->rows[3]['sort_key'] && '' === $GLOBALS['wpdb']->rows[4]['sort_key'], 'apply-never-overwrites-custom-sort-keys-or-stale-locator-rows' );
reading_workspace_migration_assert( false !== strpos( $GLOBALS['wpdb']->write_queries[0], 'BINARY locator_json = BINARY' ), 'apply-uses-a-byte-exact-locator-guard-independent-of-database-collation' );

$retry = Free_Library_Reading_Workspace_Migration::apply( 0, 10 );
reading_workspace_migration_assert( 1 === $retry['updated'] && 'pdf:00000999' === $GLOBALS['wpdb']->rows[4]['sort_key'], 'a-new-pass-uses-the-concurrently-updated-locator-with-an-exact-fresh-guard' );

$verify = Free_Library_Reading_Workspace_Migration::verify();
reading_workspace_migration_assert( ! empty( $verify['verified'] ) && 0 === $verify['derivable'] && 1 === $verify['unresolved'], 'verify-requires-ready-schema-and-no-remaining-derivable-blank-sort-key' );
reading_workspace_migration_assert( 'pdf:00000007' === Free_Library_Reading_Workspace_Migration::derive_sort_key( '{"pageNumber":7}' ) && 'pct:00025500' === Free_Library_Reading_Workspace_Migration::derive_sort_key( '{"progress":25.5}' ), 'canonical-sort-derivation-preserves-page-and-progress-aliases' );

$sort_key_aliases = array(
	'{"page":-7}'                          => 'pdf:00000007',
	'{"page_number":"8.9"}'                => 'pdf:00000008',
	'{"pageNumber":9}'                     => 'pdf:00000009',
	'{"progress_percent":25.5}'            => 'pct:00025500',
	'{"percentage":101}'                   => 'pct:00100000',
	'{"progress":-1}'                      => 'pct:00000000',
	'{"cfi":"epubcfi(/6/4)"}'              => 'epub:epubcfi(/6/4)',
	'{"epub_cfi":"epubcfi(/6/6)"}'         => 'epub:epubcfi(/6/6)',
	'{"epubCfi":"<em>epubcfi(/6/8)</em>"}' => 'epub:epubcfi(/6/8)',
);
foreach ( $sort_key_aliases as $locator_json => $expected_sort_key ) {
	$actual_sort_key = Free_Library_Reading_Workspace_Migration::derive_sort_key( $locator_json );
	reading_workspace_migration_assert(
		$actual_sort_key === $expected_sort_key,
		'canonical-sort-derivation-preserves-locator-alias-and-normalization'
	);
}
reading_workspace_migration_assert(
	'pdf:00000007' === Free_Library_Reading_Workspace_Migration::derive_sort_key( '{"pageNumber":4,"page":7,"percentage":50,"cfi":"epubcfi(/6/4)"}' ),
	'canonical-sort-derivation-preserves-page-family-precedence'
);
$long_cfi = str_repeat( 'x', 200 );
reading_workspace_migration_assert(
	substr( 'epub:' . $long_cfi, 0, 191 ) === Free_Library_Reading_Workspace_Migration::derive_sort_key( '{"cfi":"' . $long_cfi . '"}' ),
	'canonical-sort-derivation-preserves-cfi-truncation'
);
reading_workspace_migration_assert(
	'epub:epubcfi(/6/4[chap\\1])' === Free_Library_Reading_Workspace_Migration::derive_sort_key( '{"cfi":"epubcfi(/6/4[chap\\\\1])"}' ),
	'canonical-sort-derivation-keeps-cfi-backslashes'
);
$multibyte_cfi = 'epubcfi(/6/4!' . str_repeat( '章', 200 ) . ')';
$multibyte_key = Free_Library_Reading_Workspace_Migration::derive_sort_key( '{"cfi":"' . $multibyte_cfi . '"}' );
reading_workspace_migration_assert(
	mb_check_encoding( $multibyte_key, 'UTF-8' ) && 191 === mb_strlen( $multibyte_key ),
	'canonical-sort-derivation-truncates-multibyte-cfi-by-character'
);
$rejected_locators            = array( array( 'page' => 7 ), (object) array( 'page' => 7 ), 7, null );
$non_string_locators_rejected = true;
foreach ( $rejected_locators as $locator_json ) {
	if ( '' !== Free_Library_Reading_Workspace_Migration::derive_sort_key( $locator_json ) ) {
		$non_string_locators_rejected = false;
		break;
	}
}
reading_workspace_migration_assert( $non_string_locators_rejected, 'canonical-sort-derivation-rejects-non-string-locator-inputs' );

$GLOBALS['wpdb']->scan_failure = true;
$failed_preflight = Free_Library_Reading_Workspace_Migration::preflight();
reading_workspace_migration_assert( 1 === $failed_preflight['errors'] && ! empty( $failed_preflight['scan_failed'] ) && 0 === $failed_preflight['next_cursor'], 'preflight-converts-a-row-scan-failure-to-one-bounded-report-error' );
$failed_apply = Free_Library_Reading_Workspace_Migration::apply( 0, 2 );
reading_workspace_migration_assert( 1 === $failed_apply['errors'] && ! empty( $failed_apply['scan_failed'] ) && 0 === $failed_apply['updated'], 'apply-stops-on-a-row-scan-failure-without-writing' );

$GLOBALS['wpdb']->scan_failure  = false;
$GLOBALS['wpdb']->rows          = array(
	array(
		'id'           => 1,
		'locator_json' => '{"unknown":true}',
		'sort_key'     => '',
	),
	array(
		'id'           => 2,
		'locator_json' => '{"unknown":true}',
		'sort_key'     => '',
	),
);
$GLOBALS['wpdb']->scan_requests = array();
$negative_cursor_and_limit      = Free_Library_Reading_Workspace_Migration::apply( -5, -2 );
reading_workspace_migration_assert(
	1 === $negative_cursor_and_limit['scanned'] &&
	1 === $negative_cursor_and_limit['next_cursor'] &&
	0 === $GLOBALS['wpdb']->scan_requests[0]['cursor'] &&
	1 === $GLOBALS['wpdb']->scan_requests[0]['limit'],
	'apply-clamps-negative-cursor-and-limit-to-zero-and-one'
);

$GLOBALS['wpdb']->rows = array();
for ( $row_id = 1; $row_id <= 501; $row_id++ ) {
	$GLOBALS['wpdb']->rows[] = array(
		'id'           => $row_id,
		'locator_json' => '{"unknown":true}',
		'sort_key'     => '',
	);
}
$GLOBALS['wpdb']->scan_requests = array();
$zero_limit                     = Free_Library_Reading_Workspace_Migration::apply( 0, 0 );
reading_workspace_migration_assert(
	500 === $zero_limit['scanned'] &&
	500 === $zero_limit['next_cursor'] &&
	0 === $GLOBALS['wpdb']->scan_requests[0]['cursor'] &&
	500 === $GLOBALS['wpdb']->scan_requests[0]['limit'],
	'apply-normalizes-zero-limit-to-default-batch-size'
);

$GLOBALS['wpdb']->rows = array();
for ( $row_id = 1; $row_id <= 1001; $row_id++ ) {
	$GLOBALS['wpdb']->rows[] = array(
		'id'           => $row_id,
		'locator_json' => '{"unknown":true}',
		'sort_key'     => '',
	);
}
$GLOBALS['wpdb']->scan_requests = array();
$oversized_limit                = Free_Library_Reading_Workspace_Migration::apply( 0, 1001 );
reading_workspace_migration_assert(
	1000 === $oversized_limit['scanned'] &&
	1000 === $oversized_limit['next_cursor'] &&
	0 === $GLOBALS['wpdb']->scan_requests[0]['cursor'] &&
	1000 === $GLOBALS['wpdb']->scan_requests[0]['limit'],
	'apply-clamps-limits-above-one-thousand-to-one-thousand'
);

echo 'Reading workspace migration regression tests passed (' . (int) $GLOBALS['reading_workspace_migration_assertions'] . " assertions).\n";

<?php

declare(strict_types=1);

$shared_access_upgrade_wp_root = sys_get_temp_dir() . '/free-library-shared-access-' . uniqid( '', true );
mkdir( $shared_access_upgrade_wp_root . '/wp-admin/includes', 0777, true );
file_put_contents( $shared_access_upgrade_wp_root . '/wp-admin/includes/upgrade.php', "<?php\n" );
define( 'ABSPATH', $shared_access_upgrade_wp_root . '/' );

class WP_Error {
    private $code;
    private $message;
    private $data;

    public function __construct( $code, $message = '', $data = null ) {
        $this->code = $code;
        $this->message = $message;
        $this->data = $data;
    }

    public function get_error_code() { return $this->code; }
    public function get_error_message() { return $this->message; }
    public function get_error_data() { return $this->data; }
}

function dbDelta( $sql ) {
    $GLOBALS['shared_access_upgrade_dbdelta'][] = $sql;
}

$GLOBALS['shared_access_upgrade_assertions'] = 0;

final class Free_Library_Shared_Access_Test_DB {
    public $prefix = 'wp_';
    public $last_error = '';
    public $rows;
    public $indexes = [];
    public $queries = [];
    public $fail_add_unique = false;
    public $fail_promote = false;
    public $add_commit_but_false = false;
    public $promote_commit_but_false = false;
    public $promotion_started_with_staging = false;
    public $promotion_preserved_legacy_until_swap = false;

    public function __construct( array $rows ) {
        $this->rows = $rows;
    }

    public function get_charset_collate() {
        return '';
    }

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
					return "'" . addslashes( (string) $arg ) . "'";
				},
				$query,
				1
			);
		}
		return $query;
	}

    public function get_var( $sql ) {
        $this->last_error = '';
        if ( false !== strpos( $sql, 'SHOW TABLES LIKE' ) && false !== strpos( $sql, 'wp_free_library_item_author_relationships' ) ) {
            return 'wp_free_library_item_author_relationships';
        }
        if ( false !== strpos( $sql, "Key_name = 'item_author_role'" ) ) {
            return 'item_author_role';
        }
        return 0;
    }

    public function get_results( $sql ) {
        $this->last_error = '';
        if ( preg_match( "/SHOW INDEX FROM `?wp_free_library_shared_access`? WHERE Key_name = '([^']+)'/", $sql, $matches ) ) {
            return $this->indexes[ $matches[1] ] ?? [];
        }
        return [];
    }

    public function query( $sql ) {
        $this->last_error = '';
        $this->queries[] = $sql;

		$sql = str_replace(
			array( '`wp_free_library_shared_access`', '`free_library_entity_user_unique_v2`', '`entity_user`' ),
			array( 'wp_free_library_shared_access', 'free_library_entity_user_unique_v2', 'entity_user' ),
			$sql
		);

        if ( false !== strpos( $sql, 'DELETE obsolete FROM wp_free_library_shared_access AS obsolete' ) ) {
            $retained = [];
            foreach ( $this->rows as $row ) {
                $key = $row['entity_type'] . ':' . $row['entity_id'] . ':' . $row['user_id'];
                if ( ! isset( $retained[ $key ] )
                    || $row['date_shared'] > $retained[ $key ]['date_shared']
                    || ( $row['date_shared'] === $retained[ $key ]['date_shared'] && $row['id'] > $retained[ $key ]['id'] ) ) {
                    $retained[ $key ] = $row;
                }
            }
            $deleted = count( $this->rows ) - count( $retained );
            $this->rows = array_values( $retained );
            return $deleted;
        }

        if ( false !== strpos( $sql, 'ALTER TABLE wp_free_library_shared_access ADD UNIQUE KEY free_library_entity_user_unique_v2' ) ) {
            if ( $this->fail_add_unique ) {
                $this->last_error = 'forced unique-index failure';
                return false;
            }
            $keys = [];
            foreach ( $this->rows as $row ) {
                $key = $row['entity_type'] . ':' . $row['entity_id'] . ':' . $row['user_id'];
                if ( isset( $keys[ $key ] ) ) {
                    $this->last_error = 'duplicate row survived cleanup';
                    return false;
                }
                $keys[ $key ] = true;
            }
            $this->indexes['free_library_entity_user_unique_v2'] = shared_access_upgrade_valid_index();
            return $this->add_commit_but_false ? false : 1;
        }

        if ( false !== strpos( $sql, 'RENAME INDEX free_library_entity_user_unique_v2 TO entity_user' ) ) {
            $this->promotion_started_with_staging = isset( $this->indexes['free_library_entity_user_unique_v2'] );
            $this->promotion_preserved_legacy_until_swap = false !== strpos( $sql, 'DROP INDEX entity_user' )
                ? isset( $this->indexes['entity_user'] )
                : ! isset( $this->indexes['entity_user'] );

            if ( $this->fail_promote ) {
                $this->last_error = 'forced staged-index promotion failure';
                return false;
            }

            unset( $this->indexes['entity_user'] );
            $this->indexes['entity_user'] = $this->indexes['free_library_entity_user_unique_v2'];
            unset( $this->indexes['free_library_entity_user_unique_v2'] );
            return $this->promote_commit_but_false ? false : 1;
        }

        return 1;
    }
}

function shared_access_upgrade_assert( bool $condition, string $message ): void {
    $GLOBALS['shared_access_upgrade_assertions']++;
    if ( ! $condition ) {
        fwrite( STDERR, "FAIL: {$message}\n" );
        exit( 1 );
    }
}

function shared_access_upgrade_rows(): array {
    return [
        [ 'id' => 11, 'entity_type' => 'item', 'entity_id' => 71, 'user_id' => 9, 'date_shared' => '2026-08-01 08:00:00' ],
        [ 'id' => 12, 'entity_type' => 'item', 'entity_id' => 71, 'user_id' => 9, 'date_shared' => '2026-08-02 08:00:00' ],
        [ 'id' => 13, 'entity_type' => 'item', 'entity_id' => 71, 'user_id' => 10, 'date_shared' => '2026-08-01 08:00:00' ],
        [ 'id' => 14, 'entity_type' => 'collection', 'entity_id' => 18, 'user_id' => 9, 'date_shared' => '0000-00-00 00:00:00' ],
        [ 'id' => 15, 'entity_type' => 'collection', 'entity_id' => 18, 'user_id' => 9, 'date_shared' => '0000-00-00 00:00:00' ],
    ];
}

function shared_access_upgrade_valid_index(): array {
    return [
        (object) [ 'Non_unique' => 0, 'Seq_in_index' => 1, 'Column_name' => 'entity_type', 'Sub_part' => null ],
        (object) [ 'Non_unique' => 0, 'Seq_in_index' => 2, 'Column_name' => 'entity_id', 'Sub_part' => null ],
        (object) [ 'Non_unique' => 0, 'Seq_in_index' => 3, 'Column_name' => 'user_id', 'Sub_part' => null ],
    ];
}

function shared_access_upgrade_legacy_index(): array {
    return [
        (object) [ 'Non_unique' => 1, 'Seq_in_index' => 1, 'Column_name' => 'entity_type' ],
        (object) [ 'Non_unique' => 1, 'Seq_in_index' => 2, 'Column_name' => 'entity_id' ],
        (object) [ 'Non_unique' => 1, 'Seq_in_index' => 3, 'Column_name' => 'user_id' ],
    ];
}

$GLOBALS['wpdb'] = new Free_Library_Shared_Access_Test_DB( shared_access_upgrade_rows() );
require_once dirname( __DIR__ ) . '/free-library/includes/class-free-library-database.php';

$database = Free_Library_Database::instance();
$wpdb = $GLOBALS['wpdb'];
shared_access_upgrade_assert(
    $database->ensure_shared_access_unique_index(),
    'Duplicate shared grants should reconcile before the unique index is installed.'
);

$retained_ids = array_column( $wpdb->rows, 'id' );
sort( $retained_ids );
shared_access_upgrade_assert(
    [ 12, 13, 15 ] === $retained_ids,
    'The newest item grant, independent item grant, and deterministic collection grant must all survive.'
);
shared_access_upgrade_assert(
    3 === count( $wpdb->indexes['entity_user'] )
        && 0 === (int) $wpdb->indexes['entity_user'][0]->Non_unique
        && 'entity_type' === $wpdb->indexes['entity_user'][0]->Column_name
        && 'entity_id' === $wpdb->indexes['entity_user'][1]->Column_name
        && 'user_id' === $wpdb->indexes['entity_user'][2]->Column_name,
    'The installed entity_user index must be verified as the expected three-column unique key.'
);
shared_access_upgrade_assert(
    $wpdb->promotion_started_with_staging && $wpdb->promotion_preserved_legacy_until_swap,
    'The staged unique index must be verified before its final rename.'
);

$query_count = count( $wpdb->queries );
shared_access_upgrade_assert(
    $database->ensure_shared_access_unique_index(),
    'A verified entity_user index should make subsequent upgrades succeed.'
);
$second_pass_ids = array_column( $wpdb->rows, 'id' );
sort( $second_pass_ids );
shared_access_upgrade_assert(
    $query_count === count( $wpdb->queries ) && [ 12, 13, 15 ] === $second_pass_ids,
    'The verified upgrade path must be idempotent and avoid repeat cleanup or DDL.'
);

$failed_db = new Free_Library_Shared_Access_Test_DB( shared_access_upgrade_rows() );
$failed_db->indexes['entity_user'] = shared_access_upgrade_legacy_index();
$failed_db->fail_add_unique = true;
$GLOBALS['wpdb'] = $failed_db;
shared_access_upgrade_assert(
    ! $database->ensure_shared_access_unique_index(),
    'A failed unique-index creation must be surfaced as retryable migration failure.'
);
shared_access_upgrade_assert(
    shared_access_upgrade_legacy_index() == $failed_db->indexes['entity_user']
        && ! isset( $failed_db->indexes['free_library_entity_user_unique_v2'] ),
    'A failed staged-index creation must preserve the incompatible legacy index and must not be mistaken for a verified constraint.'
);

// A failed final promotion retains both the old index and the already-verified
// staged unique constraint. Retry performs only the swap, not data cleanup or
// another index build.
$promote_db = new Free_Library_Shared_Access_Test_DB( shared_access_upgrade_rows() );
$promote_db->indexes['entity_user'] = shared_access_upgrade_legacy_index();
$promote_db->fail_promote = true;
$GLOBALS['wpdb'] = $promote_db;
shared_access_upgrade_assert( ! $database->ensure_shared_access_unique_index(), 'A failed staged-index promotion must remain visibly retryable.' );
shared_access_upgrade_assert(
    shared_access_upgrade_legacy_index() == $promote_db->indexes['entity_user']
        && shared_access_upgrade_valid_index() == $promote_db->indexes['free_library_entity_user_unique_v2'],
    'Promotion failure must retain the legacy index and an enforcing staged unique index.'
);
$queries_before_retry = count( $promote_db->queries );
$promote_db->fail_promote = false;
shared_access_upgrade_assert( $database->ensure_shared_access_unique_index(), 'A retained staged unique index must promote successfully on retry.' );
$retry_queries = array_slice( $promote_db->queries, $queries_before_retry );
shared_access_upgrade_assert(
	1 === count( $retry_queries ) && 1 === preg_match( '/RENAME INDEX `?free_library_entity_user_unique_v2`? TO `?entity_user`?/', $retry_queries[0] ),
    'Promotion retry must not repeat duplicate deletion or unique-index construction.'
);

// False DDL results are ambiguous under wrappers. Exact metadata post-reads
// accept committed add/promote outcomes without weakening verification.
$ambiguous_db = new Free_Library_Shared_Access_Test_DB( shared_access_upgrade_rows() );
$ambiguous_db->add_commit_but_false = true;
$ambiguous_db->promote_commit_but_false = true;
$GLOBALS['wpdb'] = $ambiguous_db;
shared_access_upgrade_assert( $database->ensure_shared_access_unique_index(), 'False-but-committed staged add and promotion must be accepted after exact verification.' );
shared_access_upgrade_assert( shared_access_upgrade_valid_index() == $ambiguous_db->indexes['entity_user'], 'Ambiguous DDL success must still end with the exact canonical unique index.' );

// The reserved staging name is fail-closed if occupied by any other shape; no
// grant or index mutation is attempted automatically.
$occupied_db = new Free_Library_Shared_Access_Test_DB( shared_access_upgrade_rows() );
$occupied_db->indexes['free_library_entity_user_unique_v2'] = shared_access_upgrade_legacy_index();
$GLOBALS['wpdb'] = $occupied_db;
shared_access_upgrade_assert( ! $database->ensure_shared_access_unique_index(), 'An incompatible reserved staging index must require operator review.' );
shared_access_upgrade_assert( [] === $occupied_db->queries, 'An incompatible reserved staging index must fail before data or DDL mutation.' );

// A prefix-unique key is not the canonical full-column contract even when its
// name, order, and Non_unique flag look correct.
$prefix_db = new Free_Library_Shared_Access_Test_DB( shared_access_upgrade_rows() );
$prefix_db->indexes['entity_user'] = shared_access_upgrade_valid_index();
$prefix_db->indexes['entity_user'][0]->Sub_part = 5;
$GLOBALS['wpdb'] = $prefix_db;
shared_access_upgrade_assert( $database->ensure_shared_access_unique_index(), 'A prefix-only canonical index must be replaced by the exact full-column unique key.' );
shared_access_upgrade_assert( null === $prefix_db->indexes['entity_user'][0]->Sub_part, 'Repaired canonical index must not retain a column prefix.' );

// The migration clears request-local schema readiness on every exit. This
// standalone harness cannot load the full helper bootstrap, so mirror the
// shared memo bucket and its reset exactly.
function &free_library_request_memo_bucket( $bucket ) {
	static $buckets = array();
	if ( ! isset( $buckets[ $bucket ] ) || ! is_array( $buckets[ $bucket ] ) ) {
		$buckets[ $bucket ] = array();
	}
	return $buckets[ $bucket ];
}
function free_library_schema_readiness_memo_reset() {
	$readiness = &free_library_request_memo_bucket( 'localization_readiness' );
	$readiness = array();
	$columns   = &free_library_request_memo_bucket( 'schema_columns' );
	$columns   = array();
}

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-migration.php';
$GLOBALS['wpdb'] = $failed_db;
shared_access_upgrade_assert(
    ! Free_Library_Migration::run(),
    'The migration must return failure when shared-access index verification cannot complete.'
);

$plugin_source = file_get_contents( dirname( __DIR__ ) . '/free-library/free-library.php' );
$upgrade_offset = strpos( $plugin_source, 'public function upgrade_check()' );
$upgrade_source = false === $upgrade_offset ? '' : substr( $plugin_source, $upgrade_offset );
$migration_failure_offset = strpos( $upgrade_source, 'if ( ! Free_Library_Migration::run() )' );
$version_update_offset = strpos( $upgrade_source, "update_option( 'free_library_version', FREE_LIBRARY_VERSION )" );
shared_access_upgrade_assert(
    1 === preg_match( '/if\s*\(\s*!\s*Free_Library_Migration::run\(\)\s*\)\s*\{.*?return;/s', $upgrade_source ),
    'An unsuccessful migration must return before free_library_version can advance.'
);
shared_access_upgrade_assert(
    false !== $migration_failure_offset && false !== $version_update_offset && $migration_failure_offset < $version_update_offset,
    'The guarded failure path must precede the free_library_version update.'
);

unlink( $shared_access_upgrade_wp_root . '/wp-admin/includes/upgrade.php' );
rmdir( $shared_access_upgrade_wp_root . '/wp-admin/includes' );
rmdir( $shared_access_upgrade_wp_root . '/wp-admin' );
rmdir( $shared_access_upgrade_wp_root );

fwrite( STDOUT, 'Shared-access upgrade regression passed (' . $GLOBALS['shared_access_upgrade_assertions'] . " assertions).\n" );

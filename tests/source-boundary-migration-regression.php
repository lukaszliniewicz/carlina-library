<?php

declare( strict_types=1 );

define( 'ABSPATH', dirname( __DIR__ ) . '/' );
define( 'ARRAY_A', 'ARRAY_A' );

function source_boundary_migration_assert( $condition, $message ) {
    if ( ! $condition ) {
        fwrite( STDERR, "FAIL: {$message}\n" );
        exit( 1 );
    }
}

final class Source_Boundary_Migration_Fake_WPDB {
    public $prefix = 'wp_';
    public $options = 'wp_options';
    public $last_error = '';
    public $tables = array();
    public $columns = array();
    public $indexes = array();
    public $engines = array();
    public $options_rows = array();
    public $queries = array();
    public $events = array();
    public $cache_deletes = 0;
    public $writes = 0;
    public $dbdelta_calls = 0;
    public $dbdelta_sql = array();
    public $lock_result = '1';
    public $database_error = false;
    public $query_failure = false;
    public $query_failure_after_write = false;
    public $dbdelta_failure = false;
    public $dbdelta_skip_tables = array();
    public $dbdelta_throw_on_call = 0;
    public $dbdelta_partial = false;
    public $cas_noop = false;
    public $scan_rows = array();
    public $source_object_rows = array();
    public $table_row_counts = array();
    public $alter_failure = false;
    public $on_lock = null;
    private $prepared_template = '';
    private $prepared_args = array();

    public function prepare( $query, ...$args ) {
        $this->prepared_template = $query;
        $this->prepared_args = $args;
        $position = 0;
        return preg_replace_callback(
            '/%[sd]/',
            function () use ( $args, &$position ) {
                $value = $args[ $position++ ] ?? '';
                return is_int( $value ) ? (string) $value : "'" . addslashes( (string) $value ) . "'";
            },
            $query
        );
    }

    public function get_charset_collate() {
        return 'DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci';
    }

    public function get_results( $query, $output = ARRAY_A ) {
        $this->queries[] = $query;
        if ( $this->database_error ) {
            $this->last_error = 'database unavailable';
            return null;
        }
        $this->last_error = '';
        if ( false !== stripos( $query, 'SHOW TABLES LIKE' ) ) {
            preg_match( "/SHOW TABLES LIKE '([^']*)'/i", $query, $matches );
            $pattern = isset( $matches[1] ) ? stripslashes( $matches[1] ) : '';
            $prefix = rtrim( $pattern, '%' );
            $rows = array();
            foreach ( array_keys( $this->tables ) as $table ) {
                if ( 0 === strpos( $table, $prefix ) ) {
                    $rows[] = array( $table );
                }
            }
            return $rows;
        }
        if ( preg_match( '/SHOW COLUMNS FROM ([a-z0-9_]+)/i', $query, $matches ) ) {
            $table = $matches[1];
            return array_values( $this->columns[ $table ] ?? array() );
        }
        if ( preg_match( '/SHOW INDEX FROM ([a-z0-9_]+)/i', $query, $matches ) ) {
            $table = $matches[1];
            return array_values( $this->indexes[ $table ] ?? array() );
        }
        if ( false !== stripos( $query, 'SELECT e.id, e.scan_id, e.entry_fingerprint' ) ) {
            $rows = array();
            foreach ( $this->scan_rows as $row ) {
                $object = $this->source_object_rows[ (int) ( $row['source_object_id'] ?? 0 ) ] ?? null;
                $rows[] = array_merge( $row, array( 'object_uuid' => is_array( $object ) ? $object['object_uuid'] : null ) );
            }
            usort( $rows, static function ( $a, $b ) { return (int) $a['id'] <=> (int) $b['id']; } );
            return $rows;
        }
        return array();
    }

    public function get_var( $query ) {
        $this->queries[] = $query;
        if ( $this->database_error ) {
            $this->last_error = 'database unavailable';
            return null;
        }
        $this->last_error = '';
        if ( false !== stripos( $query, 'GET_LOCK' ) ) {
            $this->events[] = 'get_lock';
            if ( '1' === (string) $this->lock_result && is_callable( $this->on_lock ) ) {
                $callback = $this->on_lock;
                $this->on_lock = null;
                $callback( $this );
            }
            return $this->lock_result;
        }
        if ( false !== stripos( $query, 'RELEASE_LOCK' ) ) {
            $this->events[] = 'release_lock';
            return '1';
        }
        if ( false !== stripos( $query, 'information_schema.TABLES' ) ) {
            preg_match( "/TABLE_NAME = '([^']+)'/i", $query, $matches );
            return $this->engines[ $matches[1] ?? '' ] ?? null;
        }
        if ( preg_match( '/SELECT 1 FROM ([a-z0-9_]+) LIMIT 1/i', $query, $matches ) ) {
            return 0 < (int) ( $this->table_row_counts[ $matches[1] ] ?? 0 ) ? '1' : null;
        }
        return null;
    }

    public function get_row( $query, $output = ARRAY_A ) {
        $this->queries[] = $query;
        if ( $this->database_error ) {
            $this->last_error = 'database unavailable';
            return null;
        }
        $this->last_error = '';
        preg_match( "/option_name = '([^']+)'/i", $query, $matches );
        $name = $matches[1] ?? '';
        if ( isset( $this->options_rows[ $name ] ) ) {
            return $this->options_rows[ $name ];
        }
        if ( false !== stripos( $query, 'SELECT entry_fingerprint FROM' ) && preg_match( '/WHERE id = (\d+)/i', $query, $id_match ) ) {
            foreach ( $this->scan_rows as $row ) {
                if ( (int) $row['id'] === (int) $id_match[1] ) {
                    return array( 'entry_fingerprint' => $row['entry_fingerprint'] ?? null );
                }
            }
        }
        if ( false !== stripos( $this->prepared_template, 'SELECT id FROM' ) && false !== stripos( $this->prepared_template, 'entry_fingerprint = %s' ) ) {
            $scan_id = (int) ( $this->prepared_args[0] ?? 0 );
            $fingerprint = (string) ( $this->prepared_args[1] ?? '' );
            $entry_id = (int) ( $this->prepared_args[2] ?? 0 );
            foreach ( $this->scan_rows as $row ) {
                if ( (int) ( $row['id'] ?? 0 ) !== $entry_id && (int) ( $row['scan_id'] ?? 0 ) === $scan_id && hash_equals( $fingerprint, (string) ( $row['entry_fingerprint'] ?? '' ) ) ) {
                    return array( 'id' => $row['id'] );
                }
            }
        }
        return null;
    }

    public function query( $query ) {
        $this->queries[] = $query;
        $this->events[] = 'query';
        $this->writes++;
        if ( false !== stripos( $query, 'ALTER TABLE' ) ) {
            if ( $this->alter_failure ) {
                throw new RuntimeException( 'ALTER failure' );
            }
            $tables = Free_Library_Source_Boundary_Storage::table_names();
            $table = $tables['source_scan_entries'];
            if ( false !== stripos( $query, 'ADD COLUMN entry_fingerprint' ) ) {
                $old = $this->columns[ $table ];
                $updated = array();
                foreach ( $old as $name => $column ) {
                    $updated[ $name ] = $column;
                    if ( 'scan_id' === $name ) {
                        $updated['entry_fingerprint'] = array( 'Field' => 'entry_fingerprint', 'Type' => 'char(64)', 'Null' => 'YES', 'Key' => 'MUL', 'Default' => null, 'Extra' => '' );
                    }
                }
                $this->columns[ $table ] = $updated;
            } elseif ( false !== stripos( $query, 'ADD UNIQUE KEY scan_entry' ) ) {
                $identities = array();
                foreach ( $this->scan_rows as $row ) {
                    $identity = (string) ( $row['scan_id'] ?? '' ) . ':' . (string) ( $row['entry_fingerprint'] ?? '' );
                    if ( isset( $identities[ $identity ] ) ) {
                        $this->last_error = 'duplicate scan entry';
                        return false;
                    }
                    $identities[ $identity ] = true;
                }
                $this->indexes[ $table ][] = array( 'Key_name' => 'scan_entry', 'Non_unique' => 0, 'Seq_in_index' => 1, 'Column_name' => 'scan_id' );
                $this->indexes[ $table ][] = array( 'Key_name' => 'scan_entry', 'Non_unique' => 0, 'Seq_in_index' => 2, 'Column_name' => 'entry_fingerprint' );
            }
            if ( false !== stripos( $query, 'MODIFY source_object_id' ) ) {
                $this->columns[ $table ]['source_object_id']['Null'] = false !== stripos( $query, 'DEFAULT NULL' ) ? 'YES' : 'NO';
            }
            if ( false !== stripos( $query, 'MODIFY source_object_observation_revision' ) ) {
                $this->columns[ $table ]['source_object_observation_revision']['Null'] = false !== stripos( $query, 'DEFAULT NULL' ) ? 'YES' : 'NO';
            }
            if ( false !== stripos( $query, 'MODIFY entry_fingerprint' ) ) {
                $this->columns[ $table]['entry_fingerprint']['Null'] = false !== stripos( $query, 'NOT NULL' ) ? 'NO' : 'YES';
            }
            return 1;
        }
        if ( false !== stripos( $this->prepared_template, 'UPDATE' ) && false !== stripos( $this->prepared_template, 'entry_fingerprint = %s' ) ) {
            $fingerprint = (string) ( $this->prepared_args[0] ?? '' );
            $id = (int) ( $this->prepared_args[1] ?? 0 );
            foreach ( $this->scan_rows as &$row ) {
                if ( (int) $row['id'] === $id && null === ( $row['entry_fingerprint'] ?? null ) ) {
                    $row['entry_fingerprint'] = $fingerprint;
                    unset( $row );
                    return 1;
                }
            }
            unset( $row );
            return 0;
        }
        if ( $this->query_failure ) {
            throw new RuntimeException( 'query failure' );
        }
        $args = $this->prepared_args;
        if ( false !== stripos( $this->prepared_template, 'INSERT INTO' ) ) {
            $this->options_rows[ (string) ( $args[0] ?? '' ) ] = array(
                'option_value' => (string) ( $args[1] ?? '' ),
                'autoload' => (string) ( $args[2] ?? '' ),
            );
        } elseif ( false !== stripos( $this->prepared_template, 'UPDATE' ) ) {
            $to = (string) ( $args[0] ?? '' );
            $name = (string) ( $args[1] ?? '' );
            $from = (string) ( $args[2] ?? '' );
            if ( ! $this->cas_noop && isset( $this->options_rows[ $name ] ) && $from === $this->options_rows[ $name ]['option_value'] ) {
                $this->options_rows[ $name ]['option_value'] = $to;
            }
        }
        if ( $this->query_failure_after_write ) {
            throw new RuntimeException( 'ambiguous query failure' );
        }
        return 1;
    }

    public function install_schema( $version = 3 ) {
        $descriptor = Free_Library_Source_Boundary_Storage::schema_descriptor( $version );
        $tables = Free_Library_Source_Boundary_Storage::table_names();
        foreach ( $descriptor['tables'] as $logical => $definition ) {
            $table = $tables[ $logical ];
            $this->tables[ $table ] = true;
            $this->columns[ $table ] = $this->column_rows( $definition['columns'] );
            $this->indexes[ $table ] = $this->index_rows( $definition['indexes'] );
            $this->engines[ $table ] = 'InnoDB';
        }
    }

    public function remove_table( $logical ) {
        $tables = Free_Library_Source_Boundary_Storage::table_names();
        unset( $this->tables[ $tables[ $logical ] ], $this->columns[ $tables[ $logical ] ], $this->indexes[ $tables[ $logical ] ], $this->engines[ $tables[ $logical ] ] );
    }

    public function remove_column( $logical, $column ) {
        $tables = Free_Library_Source_Boundary_Storage::table_names();
        unset( $this->columns[ $tables[ $logical ] ][ $column ] );
    }

    public function remove_index( $logical, $index ) {
        $tables = Free_Library_Source_Boundary_Storage::table_names();
        foreach ( $this->indexes[ $tables[ $logical ] ] as $key => $row ) {
            if ( $index === $row['Key_name'] ) {
                unset( $this->indexes[ $tables[ $logical ] ][ $key ] );
            }
        }
    }

    public function add_extra_column( $logical ) {
        $tables = Free_Library_Source_Boundary_Storage::table_names();
        $this->columns[ $tables[ $logical ] ]['unexpected'] = array( 'Field' => 'unexpected', 'Type' => 'varchar(8)', 'Null' => 'YES', 'Key' => '', 'Default' => null, 'Extra' => '' );
    }

    public function add_extra_index( $logical ) {
        $tables = Free_Library_Source_Boundary_Storage::table_names();
        $this->indexes[ $tables[ $logical ] ][] = array( 'Key_name' => 'unexpected', 'Non_unique' => 0, 'Seq_in_index' => 1, 'Column_name' => 'id' );
    }

    public function add_extra_table( $suffix ) {
        $table = $this->prefix . 'free_library_' . $suffix;
        $this->tables[ $table ] = true;
        $this->columns[ $table ] = array();
        $this->indexes[ $table ] = array();
        $this->engines[ $table ] = 'InnoDB';
    }

    public function seed_v3_scan_row( array $row, array $object = array() ) {
        $this->scan_rows[] = $row;
        if ( array() !== $object ) {
            $this->source_object_rows[ (int) $object['id'] ] = $object;
        }
    }

    public function set_empty_default( $logical, $column ) {
        $tables = Free_Library_Source_Boundary_Storage::table_names();
        $this->columns[ $tables[ $logical ] ][ $column ]['Default'] = '';
    }

    public function set_column_nullability( $logical, $column, $nullable ) {
        $tables = Free_Library_Source_Boundary_Storage::table_names();
        $this->columns[ $tables[ $logical ] ][ $column ]['Null'] = $nullable ? 'YES' : 'NO';
    }

    public function set_index_prefix_length( $logical, $index, $column, $length ) {
        $tables = Free_Library_Source_Boundary_Storage::table_names();
        foreach ( $this->indexes[ $tables[ $logical ] ] as &$row ) {
            if ( $index === $row['Key_name'] && $column === $row['Column_name'] ) {
                $row['Sub_part'] = $length;
            }
        }
        unset( $row );
    }

    public function dbdelta( $statement ) {
        $this->events[] = 'dbdelta';
        $this->dbdelta_calls++;
        $this->dbdelta_sql[] = $statement;
        if ( $this->dbdelta_failure || $this->dbdelta_throw_on_call === $this->dbdelta_calls ) {
            throw new RuntimeException( 'dbDelta failure' );
        }
        if ( $this->dbdelta_partial && 1 < $this->dbdelta_calls ) {
            return array();
        }
        if ( preg_match( '/CREATE TABLE ([a-z0-9_]+)/i', $statement, $matches ) ) {
            $table = $matches[1];
            $table_names = Free_Library_Source_Boundary_Storage::table_names();
            $logical = is_array( $table_names ) ? array_search( $table, $table_names, true ) : false;
            if ( ! is_string( $logical ) || in_array( $table, $this->dbdelta_skip_tables, true ) ) {
                return array();
            }
            $descriptor_version = 'source_lookups' === $logical || false !== strpos( $statement, ' lookups TINYINT' ) ? 14 : ( 'source_object_analyses' === $logical ? 13 : ( in_array( $logical, array( 'source_version_links', 'source_link_events', 'source_folders', 'source_proposals', 'source_proposal_objects', 'source_apply_reservations', 'source_ignores' ), true ) || false !== strpos( $statement, 'provider_file_id' ) || false !== strpos( $statement, 'active_source_id' ) ? 12 : ( 'managed_blob_cleanup_requests' === $logical ? 11 : ( in_array( $logical, array( 'source_retention_cases', 'source_retention_evidence', 'source_retention_reviews' ), true ) ? 10 : ( 'direct_source_delivery_proofs' === $logical ? 9 : ( 'source_import_applications' === $logical ? 8 : ( 'source_scan_entries' === $logical && false === strpos( $statement, 'entry_fingerprint' ) ? 3 : ( in_array( $logical, array( 'source_import_reviews', 'source_import_review_entries' ), true ) ? 7 : ( in_array( $logical, array( 'source_scan_entry_analyses', 'source_scan_duplicate_candidates' ), true ) ? 6 : 5 ) ) ) ) ) ) ) ) );
            $descriptor = Free_Library_Source_Boundary_Storage::schema_descriptor( $descriptor_version )['tables'][ $logical ] ?? null;
            if ( null !== $descriptor ) {
                $this->tables[ $table ] = true;
                $this->columns[ $table ] = $this->column_rows( $descriptor['columns'] );
                $this->indexes[ $table ] = $this->index_rows( $descriptor['indexes'] );
                $this->engines[ $table ] = 'InnoDB';
            }
        }
        return array();
    }

    private function column_rows( $columns ) {
        $rows = array();
        foreach ( $columns as $name => $definition ) {
            $type = $definition['type'];
            if ( preg_match( '/^(tinyint|smallint|mediumint|int|bigint)( unsigned)?$/', $type, $matches ) ) {
                $widths = array( 'tinyint' => 1, 'smallint' => 5, 'mediumint' => 9, 'int' => 11, 'bigint' => 20 );
                $type = $matches[1] . '(' . $widths[ $matches[1] ] . ')' . ( $matches[2] ?? '' );
            }
            $rows[ $name ] = array(
                'Field' => $name,
                'Type' => $type,
                'Null' => $definition['null'],
                'Key' => $definition['key'],
                'Default' => $definition['default'],
                'Extra' => $definition['extra'],
            );
        }
        return $rows;
    }

    private function index_rows( $indexes ) {
        $rows = array();
        foreach ( $indexes as $name => $definition ) {
            foreach ( $definition['columns'] as $sequence => $column ) {
                $rows[] = array(
                    'Key_name' => $name,
                    'Non_unique' => $definition['unique'] ? 0 : 1,
                    'Seq_in_index' => $sequence + 1,
                    'Column_name' => $column,
                    'Sub_part' => null,
                    'Index_type' => 'BTREE',
                    'Collation' => 'A',
                    'Visible' => 'YES',
                );
            }
        }
        return $rows;
    }
}

$GLOBALS['source_boundary_migration_fake_wpdb'] = null;
function dbDelta( $sql ) {
    return $GLOBALS['source_boundary_migration_fake_wpdb']->dbdelta( $sql );
}
function wp_cache_delete( $key, $group = '' ) {
    if ( is_object( $GLOBALS['source_boundary_migration_fake_wpdb'] ) ) {
        $GLOBALS['source_boundary_migration_fake_wpdb']->cache_deletes++;
    }
    return true;
}

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-source-boundary-storage.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-source-boundary-migration.php';

function source_boundary_migration_fake( $install = false, $version = 7 ) {
    $fake = new Source_Boundary_Migration_Fake_WPDB();
    $GLOBALS['source_boundary_migration_fake_wpdb'] = $fake;
    $GLOBALS['wpdb'] = $fake;
    if ( $install ) {
        $fake->install_schema( $version );
    }
    return $fake;
}

function source_boundary_migration_ready_marker( $status = 'ready', $autoload = 'no', $version = 14 ) {
    return array(
        'option_value' => serialize( array( 'schema_version' => $version, 'target_schema_version' => $version, 'status' => $status ) ),
        'autoload' => $autoload,
    );
}

// Empty, exact, and malformed states are all inspectable without writes.
$fake = source_boundary_migration_fake();
$preflight = Free_Library_Source_Boundary_Migration::preflight();
source_boundary_migration_assert( 'not_applied' === $preflight['status'], 'Absent source-boundary schema must preflight as not_applied.' );
source_boundary_migration_assert( 0 === $fake->writes && 0 === $fake->cache_deletes, 'Preflight must not write or invalidate option caches.' );
$verify = Free_Library_Source_Boundary_Migration::verify();
source_boundary_migration_assert( 'not_ready' === $verify['status'] && 0 === $fake->writes && 0 === $fake->cache_deletes, 'Absent source-boundary schema must verify as not_ready without writes.' );
$queries_before_unconfirmed_apply = count( $fake->queries );
$dry_apply = Free_Library_Source_Boundary_Migration::apply( false );
source_boundary_migration_assert( 'confirmation_required' === $dry_apply['status'] && 0 === $fake->writes && 0 === $fake->cache_deletes && $queries_before_unconfirmed_apply === count( $fake->queries ), 'Unconfirmed apply must return before database or lock access.' );

// A successful fresh apply establishes the marker before all thirty DDL calls.
$fresh = source_boundary_migration_fake();
$fresh_apply = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'applied' === $fresh_apply['status'] && true === $fresh_apply['verified'], 'Fresh source-boundary apply must verify the complete schema.' );
source_boundary_migration_assert( 'valid' === $fresh_apply['marker_state'] && 'ready' === $fresh_apply['marker_status'], 'A successful apply report must describe the final ready marker.' );
source_boundary_migration_assert( 30 === $fresh->dbdelta_calls, 'Fresh apply must invoke dbDelta once for each canonical table.' );
source_boundary_migration_assert( array( 'catalogue_sources', 'source_objects', 'managed_blobs', 'durable_jobs', 'source_configurations', 'source_secrets', 'catalogue_asset_bindings', 'source_scan_sessions', 'source_scan_entries', 'source_scan_spools', 'source_scan_spool_entries', 'source_scan_entry_analyses', 'source_scan_duplicate_candidates', 'source_import_reviews', 'source_import_review_entries', 'source_import_applications', 'direct_source_delivery_proofs', 'source_retention_cases', 'source_retention_evidence', 'source_retention_reviews', 'managed_blob_cleanup_requests', 'source_version_links', 'source_link_events', 'source_folders', 'source_proposals', 'source_proposal_objects', 'source_apply_reservations', 'source_ignores', 'source_object_analyses', 'source_lookups' ) === $fresh_apply['writes']['tables'], 'Apply reports must name all thirty logical tables.' );
source_boundary_migration_assert( array( 'get_lock', 'query', 'dbdelta', 'dbdelta', 'dbdelta', 'dbdelta' ) === array_slice( $fresh->events, 0, 6 ), 'The initializing marker must be persisted before DDL.' );
source_boundary_migration_assert( source_boundary_migration_ready_marker()['option_value'] === $fresh->options_rows['free_library_source_boundary_schema']['option_value'], 'Successful apply must use the exact ordered ready marker payload.' );
source_boundary_migration_assert( 'no' === $fresh->options_rows['free_library_source_boundary_schema']['autoload'], 'The schema marker must be explicitly non-autoloaded.' );
source_boundary_migration_assert( 'release_lock' === end( $fresh->events ), 'Apply must release its advisory lock.' );
$again = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'already_ready' === $again['status'] && 30 === $fresh->dbdelta_calls, 'A ready schema must be idempotent and skip DDL.' );
source_boundary_migration_assert( 'verified' === Free_Library_Source_Boundary_Migration::verify()['status'], 'A fresh applied schema must verify.' );

// The four-table schema remains addressable byte-for-byte for an explicit
// historical upgrade rehearsal; the current descriptor appends exactly two
// protected analysis-evidence tables after the v5 descriptor without changing
// any retained definitions.
$v1_descriptor = Free_Library_Source_Boundary_Storage::schema_descriptor( 1 );
$v2_descriptor = Free_Library_Source_Boundary_Storage::schema_descriptor( 2 );
$v3_descriptor = Free_Library_Source_Boundary_Storage::schema_descriptor( 3 );
$v4_descriptor = Free_Library_Source_Boundary_Storage::schema_descriptor( 4 );
$v5_descriptor = Free_Library_Source_Boundary_Storage::schema_descriptor( 5 );
$v6_descriptor = Free_Library_Source_Boundary_Storage::schema_descriptor( 6 );
source_boundary_migration_assert( 1 === $v1_descriptor['schema_version'] && 4 === count( $v1_descriptor['tables'] ), 'Schema v1 must retain exactly the four original tables.' );
source_boundary_migration_assert( 2 === $v2_descriptor['schema_version'] && 7 === count( $v2_descriptor['tables'] ), 'Schema v2 must contain exactly seven tables.' );
source_boundary_migration_assert( 3 === $v3_descriptor['schema_version'] && 9 === count( $v3_descriptor['tables'] ), 'Schema v3 must contain exactly nine tables.' );
source_boundary_migration_assert( 4 === $v4_descriptor['schema_version'] && 9 === count( $v4_descriptor['tables'] ), 'Schema v4 must preserve the nine-table topology.' );
source_boundary_migration_assert( 5 === $v5_descriptor['schema_version'] && 11 === count( $v5_descriptor['tables'] ), 'Schema v5 must append exactly two spool tables.' );
source_boundary_migration_assert( array_keys( $v1_descriptor['tables'] ) === array_slice( array_keys( $v2_descriptor['tables'] ), 0, 4 ), 'Schema v2 must preserve the original table order and names.' );
source_boundary_migration_assert( array_keys( $v2_descriptor['tables'] ) === array_slice( array_keys( $v3_descriptor['tables'] ), 0, 7 ), 'Schema v3 must preserve the v2 table order and names.' );
$v1_sql = Free_Library_Source_Boundary_Storage::schema_sql( 1 );
$v2_sql = Free_Library_Source_Boundary_Storage::schema_sql( 2 );
$v3_sql = Free_Library_Source_Boundary_Storage::schema_sql( 3 );
$v4_sql = Free_Library_Source_Boundary_Storage::schema_sql( 4 );
$v5_sql = Free_Library_Source_Boundary_Storage::schema_sql( 5 );
$v6_sql = Free_Library_Source_Boundary_Storage::schema_sql( 6 );
$v7_descriptor = Free_Library_Source_Boundary_Storage::schema_descriptor( 7 );
$v7_sql = Free_Library_Source_Boundary_Storage::schema_sql( 7 );
$v8_descriptor = Free_Library_Source_Boundary_Storage::schema_descriptor( 8 );
$v8_sql = Free_Library_Source_Boundary_Storage::schema_sql( 8 );
$v9_descriptor = Free_Library_Source_Boundary_Storage::schema_descriptor( 9 );
$v9_sql = Free_Library_Source_Boundary_Storage::schema_sql( 9 );
$v10_descriptor = Free_Library_Source_Boundary_Storage::schema_descriptor( 10 );
$v10_sql = Free_Library_Source_Boundary_Storage::schema_sql( 10 );
$v11_descriptor = Free_Library_Source_Boundary_Storage::schema_descriptor( 11 );
$v11_sql = Free_Library_Source_Boundary_Storage::schema_sql( 11 );
source_boundary_migration_assert( $v1_descriptor['tables'] === array_intersect_key( $v2_descriptor['tables'], $v1_descriptor['tables'] ), 'Schema v2 must preserve every original v1 column and index definition exactly.' );
source_boundary_migration_assert( 4 === count( $v1_sql ) && 7 === count( $v2_sql ) && 9 === count( $v3_sql ), 'Version-addressable SQL must expose four v1, seven v2, and nine v3 declarations.' );
source_boundary_migration_assert( $v1_sql === array_intersect_key( $v2_sql, $v1_sql ), 'Schema v2 must preserve every original v1 DDL statement byte-for-byte.' );
source_boundary_migration_assert( $v2_sql['catalogue_sources'] === $v3_sql['catalogue_sources'] && $v2_sql['managed_blobs'] === $v3_sql['managed_blobs'] && $v2_sql['durable_jobs'] === $v3_sql['durable_jobs'] && $v2_sql['source_configurations'] === $v3_sql['source_configurations'] && $v2_sql['source_secrets'] === $v3_sql['source_secrets'] && $v2_sql['catalogue_asset_bindings'] === $v3_sql['catalogue_asset_bindings'], 'Schema v3 must preserve every unchanged v2 DDL statement byte-for-byte.' );
source_boundary_migration_assert( 'varbinary(4096)' === strtolower( $v3_descriptor['tables']['source_objects']['columns']['locator_ref']['type'] ) && 'varbinary(764)' === strtolower( $v3_descriptor['tables']['source_objects']['columns']['display_name']['type'] ), 'Schema v3 must widen only the opaque locator and lossless legacy display-name columns.' );
source_boundary_migration_assert( false !== strpos( $v3_sql['source_objects'], 'locator_ref VARBINARY(4096)' ) && false !== strpos( $v3_sql['source_objects'], 'display_name VARBINARY(764)' ), 'Schema v3 SQL must widen the opaque locator and preserve the full legacy display-name byte capacity.' );
source_boundary_migration_assert( array( 'PRIMARY', 'scan_fingerprint', 'source_state' ) === array_keys( $v3_descriptor['tables']['source_scan_sessions']['indexes'] ) && array( 'PRIMARY', 'scan_object', 'object_scan' ) === array_keys( $v3_descriptor['tables']['source_scan_entries']['indexes'] ), 'Schema v3 scan tables must retain exactly the specified indexes.' );
$v4_sql = Free_Library_Source_Boundary_Storage::schema_sql( 4 );
source_boundary_migration_assert( 4 === $v4_descriptor['schema_version'] && 9 === count( $v4_descriptor['tables'] ) && 9 === count( $v4_sql ), 'Schema v4 must preserve the nine-table topology.' );
source_boundary_migration_assert( array( 'id', 'scan_id', 'entry_fingerprint', 'source_object_id', 'source_object_observation_revision', 'entry_state', 'evidence_fingerprint', 'reason_code', 'created_at' ) === array_keys( $v4_descriptor['tables']['source_scan_entries']['columns'] ), 'Schema v4 must use the exact finding-capable entry column order.' );
source_boundary_migration_assert( 'YES' === $v4_descriptor['tables']['source_scan_entries']['columns']['source_object_id']['null'] && 'YES' === $v4_descriptor['tables']['source_scan_entries']['columns']['source_object_observation_revision']['null'], 'Schema v4 must permit null object references for findings.' );
source_boundary_migration_assert( array( 'PRIMARY', 'scan_object', 'object_scan', 'scan_entry' ) === array_keys( $v4_descriptor['tables']['source_scan_entries']['indexes'] ) && false !== strpos( $v4_sql['source_scan_entries'], 'UNIQUE KEY scan_entry (scan_id, entry_fingerprint)' ), 'Schema v4 must retain object indexes and add universal scan-entry identity.' );
source_boundary_migration_assert( 11 === count( $v5_sql ) && array_keys( $v4_descriptor['tables'] ) === array_slice( array_keys( $v5_descriptor['tables'] ), 0, 9 ), 'Schema v5 must preserve each v4 table in canonical order.' );
source_boundary_migration_assert( array( 'id', 'spool_uuid', 'scan_id', 'directory_fingerprint', 'directory_identity_fingerprint', 'producer_kind', 'producer_contract_version', 'producer_state_fingerprint', 'manifest_fingerprint', 'lifecycle_state', 'revision', 'entry_quota', 'byte_quota', 'expected_entry_count', 'expected_byte_count', 'persisted_entry_count', 'persisted_byte_count', 'created_by', 'updated_by', 'created_at', 'updated_at', 'ready_at', 'terminal_at' ) === array_keys( $v5_descriptor['tables']['source_scan_spools']['columns'] ), 'Schema v5 must retain the exact spool column order.' );
source_boundary_migration_assert( array( 'PRIMARY', 'spool_uuid', 'scan_directory', 'scan_state', 'lifecycle_updated' ) === array_keys( $v5_descriptor['tables']['source_scan_spools']['indexes'] ) && array( 'PRIMARY', 'spool_ordinal', 'spool_entry' ) === array_keys( $v5_descriptor['tables']['source_scan_spool_entries']['indexes'] ), 'Schema v5 must retain exact spool indexes.' );
source_boundary_migration_assert( '' === $v5_descriptor['tables']['source_scan_spools']['columns']['directory_fingerprint']['key'] && '' === $v5_descriptor['tables']['source_scan_spool_entries']['columns']['entry_fingerprint']['key'], 'Composite-only second columns must match SHOW COLUMNS and must not claim standalone unique keys.' );
source_boundary_migration_assert( 6 === $v6_descriptor['schema_version'] && 13 === count( $v6_descriptor['tables'] ) && array_keys( $v5_descriptor['tables'] ) === array_slice( array_keys( $v6_descriptor['tables'] ), 0, 11 ), 'Schema v6 must append exactly two analysis-evidence tables after the complete v5 topology.' );
source_boundary_migration_assert( 13 === count( $v6_sql ) && $v5_sql === array_intersect_key( $v6_sql, $v5_sql ), 'Schema v6 SQL must preserve every v5 declaration byte-for-byte and expose thirteen declarations.' );
source_boundary_migration_assert( 7 === $v7_descriptor['schema_version'] && 15 === count( $v7_descriptor['tables'] ) && array_keys( $v6_descriptor['tables'] ) === array_slice( array_keys( $v7_descriptor['tables'] ), 0, 13 ), 'Schema v7 must append exactly two reviewed-import tables after the complete v6 topology.' );
source_boundary_migration_assert( 15 === count( $v7_sql ) && $v6_sql === array_intersect_key( $v7_sql, $v6_sql ), 'Schema v7 SQL must preserve every v1-v6 declaration byte-for-byte and expose fifteen declarations.' );
source_boundary_migration_assert( 8 === $v8_descriptor['schema_version'] && 16 === count( $v8_descriptor['tables'] ) && array_keys( $v7_descriptor['tables'] ) === array_slice( array_keys( $v8_descriptor['tables'] ), 0, 15 ), 'Schema v8 must append exactly one application table after the complete v7 topology.' );
source_boundary_migration_assert( 16 === count( $v8_sql ) && $v7_descriptor['tables'] === array_intersect_key( $v8_descriptor['tables'], $v7_descriptor['tables'] ) && $v7_sql === array_intersect_key( $v8_sql, $v7_sql ), 'Schema v8 must preserve every v1-v7 descriptor and DDL declaration byte-for-byte.' );
source_boundary_migration_assert( array( 'id', 'application_uuid', 'application_fingerprint', 'review_id', 'review_entry_id', 'target_item_id', 'target_item_version_id', 'actor_id', 'strategy', 'blob_store_alias', 'store_kind', 'store_identity_fingerprint', 'lifecycle_state', 'revision', 'managed_blob_uuid', 'binding_uuid', 'recovery_state', 'reason_code', 'created_at', 'updated_at', 'prepared_at', 'blob_ready_at', 'applied_at' ) === array_keys( $v8_descriptor['tables']['source_import_applications']['columns'] ), 'Schema v8 applications must retain the exact ordered column vocabulary.' );
source_boundary_migration_assert( array(
    'id'                          => array( 'type' => 'bigint unsigned', 'null' => 'NO', 'key' => 'PRI', 'default' => null, 'extra' => 'auto_increment' ),
    'application_uuid'            => array( 'type' => 'char(36)', 'null' => 'NO', 'key' => 'UNI', 'default' => null, 'extra' => '' ),
    'application_fingerprint'     => array( 'type' => 'char(64)', 'null' => 'NO', 'key' => 'UNI', 'default' => null, 'extra' => '' ),
    'review_id'                   => array( 'type' => 'bigint unsigned', 'null' => 'NO', 'key' => 'MUL', 'default' => null, 'extra' => '' ),
    'review_entry_id'             => array( 'type' => 'bigint unsigned', 'null' => 'NO', 'key' => '', 'default' => null, 'extra' => '' ),
    'target_item_id'              => array( 'type' => 'bigint unsigned', 'null' => 'NO', 'key' => '', 'default' => null, 'extra' => '' ),
    'target_item_version_id'      => array( 'type' => 'bigint unsigned', 'null' => 'NO', 'key' => 'MUL', 'default' => null, 'extra' => '' ),
    'actor_id'                    => array( 'type' => 'bigint unsigned', 'null' => 'NO', 'key' => '', 'default' => null, 'extra' => '' ),
    'strategy'                    => array( 'type' => 'varchar(32)', 'null' => 'NO', 'key' => '', 'default' => null, 'extra' => '' ),
    'blob_store_alias'            => array( 'type' => 'varchar(64)', 'null' => 'YES', 'key' => '', 'default' => null, 'extra' => '' ),
    'store_kind'                  => array( 'type' => 'varchar(32)', 'null' => 'YES', 'key' => '', 'default' => null, 'extra' => '' ),
    'store_identity_fingerprint'  => array( 'type' => 'char(64)', 'null' => 'YES', 'key' => '', 'default' => null, 'extra' => '' ),
    'lifecycle_state'             => array( 'type' => 'varchar(24)', 'null' => 'NO', 'key' => '', 'default' => 'prepared', 'extra' => '' ),
    'revision'                    => array( 'type' => 'bigint unsigned', 'null' => 'NO', 'key' => '', 'default' => '1', 'extra' => '' ),
    'managed_blob_uuid'           => array( 'type' => 'char(36)', 'null' => 'YES', 'key' => 'MUL', 'default' => null, 'extra' => '' ),
    'binding_uuid'                => array( 'type' => 'char(36)', 'null' => 'YES', 'key' => 'UNI', 'default' => null, 'extra' => '' ),
    'recovery_state'              => array( 'type' => 'varchar(24)', 'null' => 'NO', 'key' => 'MUL', 'default' => 'none', 'extra' => '' ),
    'reason_code'                 => array( 'type' => 'varchar(64)', 'null' => 'YES', 'key' => '', 'default' => null, 'extra' => '' ),
    'created_at'                  => array( 'type' => 'datetime', 'null' => 'NO', 'key' => '', 'default' => null, 'extra' => '' ),
    'updated_at'                  => array( 'type' => 'datetime', 'null' => 'NO', 'key' => '', 'default' => null, 'extra' => '' ),
    'prepared_at'                 => array( 'type' => 'datetime', 'null' => 'NO', 'key' => '', 'default' => null, 'extra' => '' ),
    'blob_ready_at'               => array( 'type' => 'datetime', 'null' => 'YES', 'key' => '', 'default' => null, 'extra' => '' ),
    'applied_at'                  => array( 'type' => 'datetime', 'null' => 'YES', 'key' => '', 'default' => null, 'extra' => '' ),
) === $v8_descriptor['tables']['source_import_applications']['columns'], 'Schema v8 applications must retain exact types, nullability, defaults, and auto-increment.' );
source_boundary_migration_assert( array( 'PRIMARY', 'application_uuid', 'application_fingerprint', 'binding_uuid', 'review_entry_state', 'target_state', 'blob_state', 'recovery_state' ) === array_keys( $v8_descriptor['tables']['source_import_applications']['indexes'] ) && array( 'review_id', 'review_entry_id', 'lifecycle_state', 'id' ) === $v8_descriptor['tables']['source_import_applications']['indexes']['review_entry_state']['columns'] && array( 'target_item_version_id', 'lifecycle_state', 'id' ) === $v8_descriptor['tables']['source_import_applications']['indexes']['target_state']['columns'] && array( 'managed_blob_uuid', 'lifecycle_state', 'id' ) === $v8_descriptor['tables']['source_import_applications']['indexes']['blob_state']['columns'] && array( 'recovery_state', 'updated_at', 'id' ) === $v8_descriptor['tables']['source_import_applications']['indexes']['recovery_state']['columns'], 'Schema v8 applications must retain exactly the specified index order and columns.' );
source_boundary_migration_assert( false === $v8_descriptor['tables']['source_import_applications']['indexes']['review_entry_state']['unique'] && false === $v8_descriptor['tables']['source_import_applications']['indexes']['target_state']['unique'] && false === $v8_descriptor['tables']['source_import_applications']['indexes']['blob_state']['unique'] && false === $v8_descriptor['tables']['source_import_applications']['indexes']['recovery_state']['unique'] && false === strpos( strtoupper( implode( "\n", $v8_sql ) ), 'FOREIGN KEY' ) && false !== strpos( $v8_sql['source_import_applications'], "lifecycle_state VARCHAR(24) NOT NULL DEFAULT 'prepared'" ) && false !== strpos( $v8_sql['source_import_applications'], "recovery_state VARCHAR(24) NOT NULL DEFAULT 'none'" ), 'Schema v8 applications must use non-foreign-key indexes and only prepared/none defaults.' );
source_boundary_migration_assert( 9 === $v9_descriptor['schema_version'] && 17 === count( $v9_descriptor['tables'] ) && $v8_descriptor['tables'] === array_intersect_key( $v9_descriptor['tables'], $v8_descriptor['tables'] ) && $v8_sql === array_intersect_key( $v9_sql, $v8_sql ), 'Schema v9 must append one direct-source proof relation without changing v1-v8 descriptors or DDL.' );
source_boundary_migration_assert( array( 'id', 'binding_uuid', 'proof_contract_version', 'binding_revision', 'binding_fingerprint', 'source_object_uuid', 'source_configuration_generation', 'source_object_observation_revision', 'expected_size_bytes', 'expected_etag_fingerprint', 'admission_fingerprint', 'proof_fingerprint', 'created_by', 'created_at' ) === array_keys( $v9_descriptor['tables']['direct_source_delivery_proofs']['columns'] ) && array( 'PRIMARY', 'binding_uuid', 'proof_fingerprint', 'source_observation' ) === array_keys( $v9_descriptor['tables']['direct_source_delivery_proofs']['indexes'] ) && array( 'source_object_uuid', 'source_configuration_generation', 'source_object_observation_revision', 'id' ) === $v9_descriptor['tables']['direct_source_delivery_proofs']['indexes']['source_observation']['columns'] && false === $v9_descriptor['tables']['direct_source_delivery_proofs']['indexes']['source_observation']['unique'] && false === strpos( strtoupper( $v9_sql['direct_source_delivery_proofs'] ), 'FOREIGN KEY' ), 'Schema v9 proof sidecar must retain its exact non-foreign-key descriptor and DDL.' );
source_boundary_migration_assert( 10 === $v10_descriptor['schema_version'] && 20 === count( $v10_descriptor['tables'] ) && $v9_descriptor['tables'] === array_intersect_key( $v10_descriptor['tables'], $v9_descriptor['tables'] ) && $v9_sql === array_intersect_key( $v10_sql, $v9_sql ), 'Schema v10 must append retention tables without changing any v1-v9 descriptor or DDL.' );
source_boundary_migration_assert( array( 'source_retention_cases', 'source_retention_evidence', 'source_retention_reviews' ) === array_slice( array_keys( $v10_descriptor['tables'] ), -3 ) && array( 'id', 'case_uuid', 'case_fingerprint', 'binding_uuid', 'source_object_uuid', 'source_configuration_generation', 'opening_binding_revision', 'opening_binding_fingerprint', 'lifecycle_state', 'revision', 'quarantine_review_fingerprint', 'quarantine_policy_fingerprint', 'quarantine_confirmation_fingerprint', 'quarantined_binding_revision', 'quarantined_binding_fingerprint', 'created_at', 'updated_at', 'quarantined_at' ) === array_keys( $v10_descriptor['tables']['source_retention_cases']['columns'] ) && array( 'PRIMARY', 'case_uuid', 'case_fingerprint', 'binding_uuid', 'quarantine_review_fingerprint', 'source_lifecycle', 'lifecycle_updated' ) === array_keys( $v10_descriptor['tables']['source_retention_cases']['indexes'] ) && array( 'PRIMARY', 'evidence_fingerprint', 'case_evidence', 'binding_revision', 'source_observation' ) === array_keys( $v10_descriptor['tables']['source_retention_evidence']['indexes'] ) && array( 'PRIMARY', 'review_intent_fingerprint', 'case_review', 'evidence_review', 'actor_created' ) === array_keys( $v10_descriptor['tables']['source_retention_reviews']['indexes'] ) && false === strpos( strtoupper( $v10_sql['source_retention_cases'] . $v10_sql['source_retention_evidence'] . $v10_sql['source_retention_reviews'] ), 'FOREIGN KEY' ), 'Schema v10 retention relations must retain ADR-0051 exact ordered non-foreign-key shapes.' );
source_boundary_migration_assert( 11 === $v11_descriptor['schema_version'] && 21 === count( $v11_descriptor['tables'] ) && $v10_descriptor['tables'] === array_intersect_key( $v11_descriptor['tables'], $v10_descriptor['tables'] ) && $v10_sql === array_intersect_key( $v11_sql, $v10_sql ), 'Schema v11 must append the cleanup-request relation without changing any v1-v10 descriptor or DDL.' );
$v12_descriptor = Free_Library_Source_Boundary_Storage::schema_descriptor( 12 );
$v12_sql        = Free_Library_Source_Boundary_Storage::schema_sql( 12 );
source_boundary_migration_assert( 12 === $v12_descriptor['schema_version'] && 28 === count( $v12_descriptor['tables'] ) && array_keys( $v11_descriptor['tables'] ) === array_slice( array_keys( $v12_descriptor['tables'] ), 0, 21 ), 'Schema v12 must append exactly seven link-model tables after the complete v11 topology.' );
$v12_unchanged = true;
foreach ( array_diff( array_keys( $v11_descriptor['tables'] ), array( 'source_objects', 'source_scan_sessions' ) ) as $v11_logical ) {
    $v12_unchanged = $v12_unchanged && $v11_descriptor['tables'][ $v11_logical ] === $v12_descriptor['tables'][ $v11_logical ] && $v11_sql[ $v11_logical ] === $v12_sql[ $v11_logical ];
}
source_boundary_migration_assert( $v12_unchanged, 'Schema v12 must preserve every v11 relation except the two observation tables byte-for-byte.' );
source_boundary_migration_assert( array( 'provider_file_id', 'local_identity', 'sample_fingerprint' ) === array_slice( array_keys( $v12_descriptor['tables']['source_objects']['columns'] ), -3 ) && array( 'source_provider_file', 'source_local_identity', 'source_size_sample' ) === array_slice( array_keys( $v12_descriptor['tables']['source_objects']['indexes'] ), -3 ) && 'varchar(191)' === $v12_descriptor['tables']['source_objects']['columns']['provider_file_id']['type'] && 'varchar(64)' === $v12_descriptor['tables']['source_objects']['columns']['local_identity']['type'] && 'char(32)' === $v12_descriptor['tables']['source_objects']['columns']['sample_fingerprint']['type'], 'Schema v12 must add only provider file id, local identity and sample fingerprint evidence to source objects.' );
source_boundary_migration_assert( 'active_source_id' === array_key_last( $v12_descriptor['tables']['source_scan_sessions']['columns'] ) && array( 'active_source_id' ) === $v12_descriptor['tables']['source_scan_sessions']['indexes']['active_source']['columns'] && true === $v12_descriptor['tables']['source_scan_sessions']['indexes']['active_source']['unique'], 'Schema v12 must add one nullable unique active source to scan sessions.' );
source_boundary_migration_assert( array( 'source_version_links', 'source_link_events', 'source_folders', 'source_proposals', 'source_proposal_objects', 'source_apply_reservations', 'source_ignores' ) === array_slice( array_keys( $v12_descriptor['tables'] ), -7 ), 'Schema v12 must append the seven link-model relations in canonical order.' );
source_boundary_migration_assert( array( 'PRIMARY', 'link_uuid', 'item_version', 'object_state', 'source_state', 'item_links' ) === array_keys( $v12_descriptor['tables']['source_version_links']['indexes'] ) && array( 'PRIMARY', 'link_revision', 'scan_events' ) === array_keys( $v12_descriptor['tables']['source_link_events']['indexes'] ), 'Schema v12 link relations must retain exact identity and lookup indexes.' );
source_boundary_migration_assert( 28 === count( $v12_sql ) && false !== strpos( $v12_sql['source_objects'], 'provider_file_id VARCHAR(191) DEFAULT NULL' ) && false !== strpos( $v12_sql['source_objects'], 'KEY source_size_sample (source_id, size_bytes, sample_fingerprint)' ) && false !== strpos( $v12_sql['source_scan_sessions'], 'active_source_id BIGINT UNSIGNED DEFAULT NULL' ) && false !== strpos( $v12_sql['source_scan_sessions'], 'UNIQUE KEY active_source (active_source_id)' ), 'Schema v12 SQL must add the observation columns and keys to the two existing relations.' );
source_boundary_migration_assert( false === strpos( strtoupper( implode( "\n", array_slice( $v12_sql, -7 ) ) ), 'FOREIGN KEY' ), 'Schema v12 link-model relations must remain non-foreign-key tables.' );
$v13_descriptor = Free_Library_Source_Boundary_Storage::schema_descriptor( 13 );
$v13_sql        = Free_Library_Source_Boundary_Storage::schema_sql( 13 );
source_boundary_migration_assert( 29 === count( $v13_descriptor['tables'] ) && $v12_descriptor['tables'] === array_slice( $v13_descriptor['tables'], 0, 28, true ) && $v12_sql === array_slice( $v13_sql, 0, 28, true ) && 'source_object_analyses' === array_key_last( $v13_descriptor['tables'] ), 'Schema v13 must append one relation without changing any v12 descriptor or DDL.' );
$analyses = $v13_descriptor['tables']['source_object_analyses'];
source_boundary_migration_assert( array( 'id', 'source_object_id', 'source_id', 'observation_revision', 'analyser_version', 'state', 'reason_code', 'attempts', 'scan_id', 'format', 'size_bytes', 'sample_fingerprint', 'full_hash', 'metadata', 'metadata_fingerprint', 'folder_fingerprint', 'needs_grouping', 'created_at', 'updated_at' ) === array_keys( $analyses['columns'] ) && array( 'PRIMARY', 'source_object', 'source_state', 'full_hash', 'source_folder', 'source_grouping' ) === array_keys( $analyses['indexes'] ) && true === $analyses['indexes']['source_object']['unique'] && array( 'source_id', 'needs_grouping', 'folder_fingerprint' ) === $analyses['indexes']['source_grouping']['columns'] && array( 'type' => 'char(64)', 'null' => 'NO', 'key' => '', 'default' => null, 'extra' => '' ) === $analyses['columns']['folder_fingerprint'] && '1' === $analyses['columns']['needs_grouping']['default'], 'Schema v13 analysis rows must retain their exact columns and keys.' );
source_boundary_migration_assert( false !== strpos( $v13_sql['source_object_analyses'], 'UNIQUE KEY source_object (source_object_id)' ) && false !== strpos( $v13_sql['source_object_analyses'], 'needs_grouping TINYINT(1) NOT NULL DEFAULT 1' ) && false !== strpos( $v13_sql['source_object_analyses'], 'KEY source_grouping (source_id, needs_grouping, folder_fingerprint)' ) && false === strpos( strtoupper( $v13_sql['source_object_analyses'] ), 'FOREIGN KEY' ), 'Schema v13 analysis DDL must match its descriptor.' );
source_boundary_migration_assert( array( 'id', 'request_uuid', 'request_intent_fingerprint', 'request_fingerprint', 'blob_uuid', 'blob_revision', 'blob_snapshot_fingerprint', 'store_kind', 'store_ref_fingerprint', 'object_ref_fingerprint', 'integrity_algorithm', 'integrity_fingerprint', 'size_bytes', 'media_type', 'blob_lifecycle_state', 'binding_reference_count', 'application_reference_count', 'cleanup_job_reference_count', 'reference_audit_fingerprint', 'actor_id', 'lifecycle_state', 'revision', 'created_at', 'updated_at' ) === array_keys( $v11_descriptor['tables']['managed_blob_cleanup_requests']['columns'] ) && array( 'PRIMARY', 'request_uuid', 'request_intent_fingerprint', 'request_fingerprint', 'blob_revision', 'reference_audit_fingerprint', 'actor_created', 'lifecycle_created' ) === array_keys( $v11_descriptor['tables']['managed_blob_cleanup_requests']['indexes'] ) && false === strpos( strtoupper( $v11_sql['managed_blob_cleanup_requests'] ), 'FOREIGN KEY' ), 'Schema v11 cleanup requests must retain ADR-0054 exact ordered non-foreign-key shapes.' );
source_boundary_migration_assert( array( 'id', 'analysis_uuid', 'scan_id', 'scan_entry_id', 'source_object_id', 'source_object_observation_revision', 'source_configuration_generation', 'entry_fingerprint', 'entry_evidence_fingerprint', 'analysis_contract_version', 'analysis_policy_fingerprint', 'analysis_state', 'reason_code', 'detected_media_type', 'classifier_kind', 'classifier_version', 'sniffed_bytes', 'hashed_bytes', 'metadata_status', 'content_fingerprint_kind', 'content_fingerprint_key_version', 'content_fingerprint', 'evidence_fingerprint', 'created_by', 'created_at' ) === array_keys( $v6_descriptor['tables']['source_scan_entry_analyses']['columns'] ), 'Schema v6 analysis rows must retain the exact protected column order.' );
source_boundary_migration_assert( array(
    'id' => array( 'type' => 'bigint unsigned', 'null' => 'NO', 'key' => 'PRI', 'default' => null, 'extra' => 'auto_increment' ),
    'analysis_uuid' => array( 'type' => 'char(36)', 'null' => 'NO', 'key' => 'UNI', 'default' => null, 'extra' => '' ),
    'scan_id' => array( 'type' => 'bigint unsigned', 'null' => 'NO', 'key' => 'MUL', 'default' => null, 'extra' => '' ),
    'scan_entry_id' => array( 'type' => 'bigint unsigned', 'null' => 'NO', 'key' => 'MUL', 'default' => null, 'extra' => '' ),
    'source_object_id' => array( 'type' => 'bigint unsigned', 'null' => 'NO', 'key' => 'MUL', 'default' => null, 'extra' => '' ),
    'source_object_observation_revision' => array( 'type' => 'bigint unsigned', 'null' => 'NO', 'key' => '', 'default' => null, 'extra' => '' ),
    'source_configuration_generation' => array( 'type' => 'bigint unsigned', 'null' => 'NO', 'key' => '', 'default' => null, 'extra' => '' ),
    'entry_fingerprint' => array( 'type' => 'char(64)', 'null' => 'NO', 'key' => '', 'default' => null, 'extra' => '' ),
    'entry_evidence_fingerprint' => array( 'type' => 'char(64)', 'null' => 'NO', 'key' => '', 'default' => null, 'extra' => '' ),
    'analysis_contract_version' => array( 'type' => 'smallint unsigned', 'null' => 'NO', 'key' => '', 'default' => '1', 'extra' => '' ),
    'analysis_policy_fingerprint' => array( 'type' => 'char(64)', 'null' => 'NO', 'key' => '', 'default' => null, 'extra' => '' ),
    'analysis_state' => array( 'type' => 'varchar(24)', 'null' => 'NO', 'key' => '', 'default' => null, 'extra' => '' ),
    'reason_code' => array( 'type' => 'varchar(64)', 'null' => 'NO', 'key' => '', 'default' => null, 'extra' => '' ),
    'detected_media_type' => array( 'type' => 'varchar(191)', 'null' => 'NO', 'key' => '', 'default' => null, 'extra' => '' ),
    'classifier_kind' => array( 'type' => 'varchar(32)', 'null' => 'NO', 'key' => '', 'default' => null, 'extra' => '' ),
    'classifier_version' => array( 'type' => 'smallint unsigned', 'null' => 'NO', 'key' => '', 'default' => '1', 'extra' => '' ),
    'sniffed_bytes' => array( 'type' => 'bigint unsigned', 'null' => 'NO', 'key' => '', 'default' => '0', 'extra' => '' ),
    'hashed_bytes' => array( 'type' => 'bigint unsigned', 'null' => 'NO', 'key' => '', 'default' => '0', 'extra' => '' ),
    'metadata_status' => array( 'type' => 'varchar(24)', 'null' => 'NO', 'key' => '', 'default' => null, 'extra' => '' ),
    'content_fingerprint_kind' => array( 'type' => 'varchar(32)', 'null' => 'YES', 'key' => '', 'default' => null, 'extra' => '' ),
    'content_fingerprint_key_version' => array( 'type' => 'bigint unsigned', 'null' => 'YES', 'key' => '', 'default' => null, 'extra' => '' ),
    'content_fingerprint' => array( 'type' => 'char(64)', 'null' => 'YES', 'key' => '', 'default' => null, 'extra' => '' ),
    'evidence_fingerprint' => array( 'type' => 'char(64)', 'null' => 'NO', 'key' => '', 'default' => null, 'extra' => '' ),
    'created_by' => array( 'type' => 'bigint unsigned', 'null' => 'NO', 'key' => '', 'default' => null, 'extra' => '' ),
    'created_at' => array( 'type' => 'datetime', 'null' => 'NO', 'key' => '', 'default' => null, 'extra' => '' ),
) === $v6_descriptor['tables']['source_scan_entry_analyses']['columns'], 'Schema v6 analysis rows must retain the exact field types, nullability, defaults, and auto-increment contract.' );
source_boundary_migration_assert( array( 'PRIMARY', 'analysis_uuid', 'entry_contract', 'scan_state', 'object_revision', 'content_candidate' ) === array_keys( $v6_descriptor['tables']['source_scan_entry_analyses']['indexes'] ), 'Schema v6 analysis rows must retain the exact index order.' );
source_boundary_migration_assert( array( 'id', 'candidate_uuid', 'scan_id', 'left_analysis_id', 'right_analysis_id', 'basis_kind', 'basis_fingerprint', 'evidence_fingerprint', 'created_by', 'created_at' ) === array_keys( $v6_descriptor['tables']['source_scan_duplicate_candidates']['columns'] ), 'Schema v6 duplicate candidates must retain the exact protected column order.' );
source_boundary_migration_assert( array(
    'id' => array( 'type' => 'bigint unsigned', 'null' => 'NO', 'key' => 'PRI', 'default' => null, 'extra' => 'auto_increment' ),
    'candidate_uuid' => array( 'type' => 'char(36)', 'null' => 'NO', 'key' => 'UNI', 'default' => null, 'extra' => '' ),
    'scan_id' => array( 'type' => 'bigint unsigned', 'null' => 'NO', 'key' => 'MUL', 'default' => null, 'extra' => '' ),
    'left_analysis_id' => array( 'type' => 'bigint unsigned', 'null' => 'NO', 'key' => 'MUL', 'default' => null, 'extra' => '' ),
    'right_analysis_id' => array( 'type' => 'bigint unsigned', 'null' => 'NO', 'key' => 'MUL', 'default' => null, 'extra' => '' ),
    'basis_kind' => array( 'type' => 'varchar(32)', 'null' => 'NO', 'key' => '', 'default' => null, 'extra' => '' ),
    'basis_fingerprint' => array( 'type' => 'char(64)', 'null' => 'NO', 'key' => '', 'default' => null, 'extra' => '' ),
    'evidence_fingerprint' => array( 'type' => 'char(64)', 'null' => 'NO', 'key' => '', 'default' => null, 'extra' => '' ),
    'created_by' => array( 'type' => 'bigint unsigned', 'null' => 'NO', 'key' => '', 'default' => null, 'extra' => '' ),
    'created_at' => array( 'type' => 'datetime', 'null' => 'NO', 'key' => '', 'default' => null, 'extra' => '' ),
) === $v6_descriptor['tables']['source_scan_duplicate_candidates']['columns'], 'Schema v6 duplicate candidates must retain the exact field types, nullability, defaults, and auto-increment contract.' );
source_boundary_migration_assert( array( 'PRIMARY', 'candidate_uuid', 'scan_pair', 'left_analysis', 'right_analysis' ) === array_keys( $v6_descriptor['tables']['source_scan_duplicate_candidates']['indexes'] ), 'Schema v6 duplicate candidates must retain the exact index order.' );
source_boundary_migration_assert( array( 'scan_entry_id', 'analysis_contract_version', 'analysis_policy_fingerprint' ) === $v6_descriptor['tables']['source_scan_entry_analyses']['indexes']['entry_contract']['columns'] && true === $v6_descriptor['tables']['source_scan_entry_analyses']['indexes']['entry_contract']['unique'], 'Schema v6 entry contract identity must be unique over the exact contract and policy tuple.' );
source_boundary_migration_assert( array( 'scan_id', 'left_analysis_id', 'right_analysis_id', 'basis_kind' ) === $v6_descriptor['tables']['source_scan_duplicate_candidates']['indexes']['scan_pair']['columns'] && true === $v6_descriptor['tables']['source_scan_duplicate_candidates']['indexes']['scan_pair']['unique'], 'Schema v6 duplicate candidates must use the exact same-scan pair identity.' );
source_boundary_migration_assert( array( 'id', 'review_uuid', 'intent_fingerprint', 'snapshot_fingerprint', 'scan_id', 'scan_ref', 'scan_fingerprint', 'source_id', 'source_configuration_generation', 'analysis_contract_version', 'analysis_policy_fingerprint', 'lifecycle_state', 'revision', 'entry_count', 'created_by', 'updated_by', 'created_at', 'updated_at' ) === array_keys( $v7_descriptor['tables']['source_import_reviews']['columns'] ), 'Schema v7 review headers must retain the exact column order.' );
source_boundary_migration_assert( array(
    'id' => array( 'type' => 'bigint unsigned', 'null' => 'NO', 'key' => 'PRI', 'default' => null, 'extra' => 'auto_increment' ),
    'review_uuid' => array( 'type' => 'char(36)', 'null' => 'NO', 'key' => 'UNI', 'default' => null, 'extra' => '' ),
    'intent_fingerprint' => array( 'type' => 'char(64)', 'null' => 'NO', 'key' => 'MUL', 'default' => null, 'extra' => '' ),
    'snapshot_fingerprint' => array( 'type' => 'char(64)', 'null' => 'NO', 'key' => 'UNI', 'default' => null, 'extra' => '' ),
    'scan_id' => array( 'type' => 'bigint unsigned', 'null' => 'NO', 'key' => 'MUL', 'default' => null, 'extra' => '' ),
    'scan_ref' => array( 'type' => 'varchar(191)', 'null' => 'NO', 'key' => '', 'default' => null, 'extra' => '' ),
    'scan_fingerprint' => array( 'type' => 'char(64)', 'null' => 'NO', 'key' => '', 'default' => null, 'extra' => '' ),
    'source_id' => array( 'type' => 'bigint unsigned', 'null' => 'NO', 'key' => 'MUL', 'default' => null, 'extra' => '' ),
    'source_configuration_generation' => array( 'type' => 'bigint unsigned', 'null' => 'NO', 'key' => '', 'default' => null, 'extra' => '' ),
    'analysis_contract_version' => array( 'type' => 'smallint unsigned', 'null' => 'NO', 'key' => '', 'default' => null, 'extra' => '' ),
    'analysis_policy_fingerprint' => array( 'type' => 'char(64)', 'null' => 'NO', 'key' => '', 'default' => null, 'extra' => '' ),
    'lifecycle_state' => array( 'type' => 'varchar(24)', 'null' => 'NO', 'key' => 'MUL', 'default' => 'reviewed', 'extra' => '' ),
    'revision' => array( 'type' => 'bigint unsigned', 'null' => 'NO', 'key' => '', 'default' => '1', 'extra' => '' ),
    'entry_count' => array( 'type' => 'smallint unsigned', 'null' => 'NO', 'key' => '', 'default' => null, 'extra' => '' ),
    'created_by' => array( 'type' => 'bigint unsigned', 'null' => 'NO', 'key' => '', 'default' => null, 'extra' => '' ),
    'updated_by' => array( 'type' => 'bigint unsigned', 'null' => 'NO', 'key' => '', 'default' => null, 'extra' => '' ),
    'created_at' => array( 'type' => 'datetime', 'null' => 'NO', 'key' => '', 'default' => null, 'extra' => '' ),
    'updated_at' => array( 'type' => 'datetime', 'null' => 'NO', 'key' => '', 'default' => null, 'extra' => '' ),
) === $v7_descriptor['tables']['source_import_reviews']['columns'], 'Schema v7 review headers must retain exact types, nullability, defaults, and auto-increment.' );
source_boundary_migration_assert( array( 'PRIMARY', 'review_uuid', 'snapshot_fingerprint', 'intent_scan', 'scan_state', 'source_state' ) === array_keys( $v7_descriptor['tables']['source_import_reviews']['indexes'] ) && false === $v7_descriptor['tables']['source_import_reviews']['indexes']['intent_scan']['unique'], 'Schema v7 review headers must retain the exact index vocabulary without global intent uniqueness.' );
source_boundary_migration_assert( array( 'id', 'review_id', 'ordinal', 'scan_entry_id', 'entry_fingerprint', 'source_object_id', 'source_object_observation_revision', 'entry_evidence_fingerprint', 'analysis_id', 'analysis_uuid', 'analysis_evidence_fingerprint', 'disposition', 'import_strategy', 'entry_snapshot_fingerprint', 'created_at' ) === array_keys( $v7_descriptor['tables']['source_import_review_entries']['columns'] ), 'Schema v7 review entries must retain the exact column order.' );
source_boundary_migration_assert( 'varchar(32)' === $v7_descriptor['tables']['source_import_review_entries']['columns']['import_strategy']['type'] && 'YES' === $v7_descriptor['tables']['source_import_review_entries']['columns']['import_strategy']['null'] && null === $v7_descriptor['tables']['source_import_review_entries']['columns']['import_strategy']['default'], 'Schema v7 review entries must keep import strategy nullable without a default.' );
source_boundary_migration_assert( array( 'PRIMARY', 'review_ordinal', 'review_entry', 'review_analysis', 'analysis_review' ) === array_keys( $v7_descriptor['tables']['source_import_review_entries']['indexes'] ) && array( 'review_id', 'ordinal' ) === $v7_descriptor['tables']['source_import_review_entries']['indexes']['review_ordinal']['columns'] && true === $v7_descriptor['tables']['source_import_review_entries']['indexes']['review_analysis']['unique'], 'Schema v7 review entries must retain exact unique replay identities and analysis lookup.' );
$original_table_prefix = $GLOBALS['wpdb']->prefix;
$GLOBALS['wpdb']->prefix = str_repeat( 'a', 25 ) . '_';
$long_prefix_tables = Free_Library_Source_Boundary_Storage::table_names();
source_boundary_migration_assert( is_array( $long_prefix_tables ) && str_repeat( 'a', 25 ) . '_free_library_source_scan_analyses' === $long_prefix_tables['source_scan_entry_analyses'] && str_repeat( 'a', 25 ) . '_free_library_source_scan_duplicates' === $long_prefix_tables['source_scan_duplicate_candidates'] && str_repeat( 'a', 25 ) . '_free_library_source_import_reviews' === $long_prefix_tables['source_import_reviews'] && str_repeat( 'a', 25 ) . '_free_library_source_import_entries' === $long_prefix_tables['source_import_review_entries'] && str_repeat( 'a', 25 ) . '_free_library_source_import_application' === $long_prefix_tables['source_import_applications'] && str_repeat( 'a', 25 ) . '_free_library_direct_source_proof' === $long_prefix_tables['direct_source_delivery_proofs'] && str_repeat( 'a', 25 ) . '_free_library_blob_cleanup_requests' === $long_prefix_tables['managed_blob_cleanup_requests'] && 61 === strlen( $long_prefix_tables['source_retention_cases'] ) && 64 === strlen( $long_prefix_tables['source_apply_reservations'] ) && 51 === strlen( $long_prefix_tables['source_version_links'] ) && 64 === strlen( $long_prefix_tables['source_retention_evidence'] ) && 63 === strlen( $long_prefix_tables['source_retention_reviews'] ) && 60 === strlen( $long_prefix_tables['managed_blob_cleanup_requests'] ) && 64 === max( array_map( 'strlen', $long_prefix_tables ) ), 'A valid twenty-six-byte WordPress prefix must keep every v12 physical table identifier within the MySQL/MariaDB 64-byte limit.' );
$GLOBALS['wpdb']->prefix = str_repeat( 'a', 26 ) . '_';
source_boundary_migration_assert( null === Free_Library_Source_Boundary_Storage::table_names(), 'A prefix that would exceed the database identifier limit must fail closed before SQL is built.' );
$GLOBALS['wpdb']->prefix = $original_table_prefix;

// An exact v4 checkpoint advances through the two appended spool tables and
// then the two empty analysis-evidence tables. A v5 initializing restart may
// retain populated predecessor tables, but never populated or non-prefix
// appended state.
$v4_ready_upgrade = source_boundary_migration_fake( true, 4 );
$v4_ready_upgrade->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'ready', 'no', 4 );
source_boundary_migration_assert( 'upgrade_available' === Free_Library_Source_Boundary_Migration::preflight()['status'], 'An exact v4 ready marker and predecessor schema must preflight as an upgrade.' );
$v4_ready_upgrade_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'applied' === $v4_ready_upgrade_result['status'] && 24 === $v4_ready_upgrade->dbdelta_calls && array( 'source_scan_spools', 'source_scan_spool_entries', 'source_scan_entry_analyses', 'source_scan_duplicate_candidates', 'source_import_reviews', 'source_import_review_entries', 'source_import_applications', 'direct_source_delivery_proofs', 'source_retention_cases', 'source_retention_evidence', 'source_retention_reviews', 'managed_blob_cleanup_requests', 'source_objects', 'source_scan_sessions', 'source_version_links', 'source_link_events', 'source_folders', 'source_proposals', 'source_proposal_objects', 'source_apply_reservations', 'source_ignores', 'source_object_analyses', 'catalogue_sources', 'source_lookups' ) === $v4_ready_upgrade_result['writes']['tables'] && 14 === unserialize( $v4_ready_upgrade->options_rows['free_library_source_boundary_schema']['option_value'] )['schema_version'], 'An exact v4 ready checkpoint must append the canonical v5 through v13 tables.' );
$v4_initializing_upgrade = source_boundary_migration_fake( true, 4 );
$v4_initializing_upgrade->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'initializing', 'no', 4 );
$v4_initializing_upgrade_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'applied' === $v4_initializing_upgrade_result['status'] && 24 === $v4_initializing_upgrade->dbdelta_calls, 'An exact v4 initializing checkpoint must resume the later DDL.' );
$v5_ready_populated = source_boundary_migration_fake( true, 5 );
$v5_ready_populated->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'ready', 'no', 5 );
$v5_ready_populated_tables = Free_Library_Source_Boundary_Storage::table_names();
$v5_ready_populated->table_row_counts[ $v5_ready_populated_tables['source_objects'] ] = 1;
$v5_ready_populated->table_row_counts[ $v5_ready_populated_tables['source_scan_spools'] ] = 1;
$v5_ready_populated->table_row_counts[ $v5_ready_populated_tables['source_scan_spool_entries'] ] = 1;
$v5_ready_populated_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'applied' === $v5_ready_populated_result['status'] && 22 === $v5_ready_populated->dbdelta_calls && array( 'source_scan_entry_analyses', 'source_scan_duplicate_candidates', 'source_import_reviews', 'source_import_review_entries', 'source_import_applications', 'direct_source_delivery_proofs', 'source_retention_cases', 'source_retention_evidence', 'source_retention_reviews', 'managed_blob_cleanup_requests', 'source_objects', 'source_scan_sessions', 'source_version_links', 'source_link_events', 'source_folders', 'source_proposals', 'source_proposal_objects', 'source_apply_reservations', 'source_ignores', 'source_object_analyses', 'catalogue_sources', 'source_lookups' ) === $v5_ready_populated_result['writes']['tables'] && 'ready' === unserialize( $v5_ready_populated->options_rows['free_library_source_boundary_schema']['option_value'] )['status'], 'An exact populated v5 ready checkpoint must append only the empty v6 through v11 suffixes.' );
$v6_initializing_v5 = source_boundary_migration_fake( true, 5 );
$v6_initializing_v5->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'initializing', 'no', 6 );
source_boundary_migration_assert( 'upgrade_available' === Free_Library_Source_Boundary_Migration::preflight()['status'], 'An exact v5 surface beneath the already-advanced v6 initializing marker must preflight as resumable.' );
$v6_initializing_v5_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'applied' === $v6_initializing_v5_result['status'] && 22 === $v6_initializing_v5->dbdelta_calls, 'An exact v5 surface beneath an advanced initializing marker must append the later suffixes.' );
$v5_ready_old_stage = source_boundary_migration_fake( true, 4 );
$v5_ready_old_stage->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'ready', 'no', 5 );
$v5_ready_old_stage_marker = $v5_ready_old_stage->options_rows['free_library_source_boundary_schema']['option_value'];
source_boundary_migration_assert( 'repair_required' === Free_Library_Source_Boundary_Migration::preflight()['status'], 'A v5 ready marker must not authorize an older v4 restart stage.' );
$v5_ready_old_stage_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'repair_required' === $v5_ready_old_stage_result['status'] && array( 'ready_marker_schema_mismatch' ) === $v5_ready_old_stage_result['errors'] && 0 === $v5_ready_old_stage->dbdelta_calls && $v5_ready_old_stage_marker === $v5_ready_old_stage->options_rows['free_library_source_boundary_schema']['option_value'], 'A v5 ready marker beside an older restart stage must remain write-free post-ready drift.' );
$v5_spool_prefix = source_boundary_migration_fake( true, 5 );
$v5_spool_prefix->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'initializing', 'no', 5 );
$v5_spool_prefix->remove_table( 'source_scan_spool_entries' );
$v5_spool_prefix_tables = Free_Library_Source_Boundary_Storage::table_names();
$v5_spool_prefix->table_row_counts[ $v5_spool_prefix_tables['source_objects'] ] = 1;
$v5_spool_prefix_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'applied' === $v5_spool_prefix_result['status'] && 23 === $v5_spool_prefix->dbdelta_calls && array( 'source_scan_spool_entries', 'source_scan_entry_analyses', 'source_scan_duplicate_candidates', 'source_import_reviews', 'source_import_review_entries', 'source_import_applications', 'direct_source_delivery_proofs', 'source_retention_cases', 'source_retention_evidence', 'source_retention_reviews', 'managed_blob_cleanup_requests', 'source_objects', 'source_scan_sessions', 'source_version_links', 'source_link_events', 'source_folders', 'source_proposals', 'source_proposal_objects', 'source_apply_reservations', 'source_ignores', 'source_object_analyses', 'catalogue_sources', 'source_lookups' ) === $v5_spool_prefix_result['writes']['tables'], 'An exact populated-v4 plus one empty-spool prefix must resume every missing suffix table.' );
$v5_complete_spool_prefix = source_boundary_migration_fake( true, 5 );
$v5_complete_spool_prefix->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'initializing', 'no', 5 );
$v5_complete_spool_prefix_tables = Free_Library_Source_Boundary_Storage::table_names();
$v5_complete_spool_prefix->table_row_counts[ $v5_complete_spool_prefix_tables['source_objects'] ] = 1;
$v5_complete_spool_prefix_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'applied' === $v5_complete_spool_prefix_result['status'] && 22 === $v5_complete_spool_prefix->dbdelta_calls && 'ready' === unserialize( $v5_complete_spool_prefix->options_rows['free_library_source_boundary_schema']['option_value'] )['status'], 'A complete exact v5 spool prefix must append the empty v6 through v11 suffixes and finish its marker transition.' );
$v5_populated_spool = source_boundary_migration_fake( true, 5 );
$v5_populated_spool->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'initializing', 'no', 5 );
$v5_populated_spool->remove_table( 'source_scan_spool_entries' );
$v5_populated_spool_tables = Free_Library_Source_Boundary_Storage::table_names();
$v5_populated_spool->table_row_counts[ $v5_populated_spool_tables['source_scan_spools'] ] = 1;
$v5_populated_spool_marker = $v5_populated_spool->options_rows['free_library_source_boundary_schema']['option_value'];
$v5_populated_spool_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'repair_required' === $v5_populated_spool_result['status'] && 0 === $v5_populated_spool->dbdelta_calls && $v5_populated_spool_marker === $v5_populated_spool->options_rows['free_library_source_boundary_schema']['option_value'], 'A populated spool prefix must be repair-required and write-free.' );
$v5_nonprefix_spool = source_boundary_migration_fake( true, 5 );
$v5_nonprefix_spool->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'initializing', 'no', 5 );
$v5_nonprefix_spool->remove_table( 'source_scan_spools' );
$v5_nonprefix_spool_marker = $v5_nonprefix_spool->options_rows['free_library_source_boundary_schema']['option_value'];
$v5_nonprefix_spool_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'repair_required' === $v5_nonprefix_spool_result['status'] && 0 === $v5_nonprefix_spool->dbdelta_calls && $v5_nonprefix_spool_marker === $v5_nonprefix_spool->options_rows['free_library_source_boundary_schema']['option_value'], 'A non-prefix spool surface must be repair-required and write-free.' );
$v5_partial_spool = source_boundary_migration_fake( true, 5 );
$v5_partial_spool->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'initializing', 'no', 5 );
$v5_partial_spool->add_extra_column( 'source_scan_spools' );
$v5_partial_spool_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'repair_required' === $v5_partial_spool_result['status'] && 0 === $v5_partial_spool->dbdelta_calls, 'A partial spool table shape must be repair-required and write-free.' );

// Populated v3 observation rows are backfilled deterministically from the
// durable source-object UUID, while malformed, mixed, and duplicate identities
// remain initializing rather than being promoted.
$valid_v3 = source_boundary_migration_fake( true, 3 );
$valid_v3->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'ready', 'no', 3 );
$valid_v3->seed_v3_scan_row( array( 'id' => 1, 'scan_id' => 20, 'source_object_id' => 8, 'source_object_observation_revision' => 1, 'entry_state' => 'observed', 'evidence_fingerprint' => str_repeat( 'e', 64 ), 'reason_code' => null, 'created_at' => '2026-08-25 12:00:00' ), array( 'id' => 8, 'object_uuid' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa' ) );
$valid_upgrade = Free_Library_Source_Boundary_Migration::apply( true );
$expected_entry_fingerprint = hash( 'sha256', "free-library/source-scan-entry/v1\0aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa" );
source_boundary_migration_assert( 'applied' === $valid_upgrade['status'] && 14 === unserialize( $valid_v3->options_rows['free_library_source_boundary_schema']['option_value'] )['schema_version'] && hash_equals( $expected_entry_fingerprint, $valid_v3->scan_rows[0]['entry_fingerprint'] ?? '' ), 'A populated valid v3 row must backfill the exact domain-separated fingerprint and promote to v11.' );
$retry_v3 = source_boundary_migration_fake( true, 3 );
$retry_v3->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'ready', 'no', 3 );
$retry_v3->seed_v3_scan_row( array( 'id' => 1, 'scan_id' => 20, 'source_object_id' => 8, 'source_object_observation_revision' => 1, 'entry_state' => 'observed', 'evidence_fingerprint' => str_repeat( 'e', 64 ), 'reason_code' => null, 'created_at' => '2026-08-25 12:00:00' ), array( 'id' => 8, 'object_uuid' => 'abababab-abab-4bab-8bab-abababababab' ) );
$retry_v3->alter_failure = true;
$retry_v3_first = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'incomplete_retryable' === $retry_v3_first['status'] && 14 === unserialize( $retry_v3->options_rows['free_library_source_boundary_schema']['option_value'] )['schema_version'] && 'initializing' === unserialize( $retry_v3->options_rows['free_library_source_boundary_schema']['option_value'] )['status'], 'A failed v3 transform must retain the exact v11 initializing checkpoint.' );
$retry_v3->alter_failure = false;
$retry_v3_second = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'applied' === $retry_v3_second['status'] && 'ready' === unserialize( $retry_v3->options_rows['free_library_source_boundary_schema']['option_value'] )['status'] && 64 === strlen( $retry_v3->scan_rows[0]['entry_fingerprint'] ?? '' ), 'A later process must re-prove and resume a v3 transform after the marker already advanced to v9 initializing.' );
$malformed_v3 = source_boundary_migration_fake( true, 3 );
$malformed_v3->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'ready', 'no', 3 );
$malformed_v3->seed_v3_scan_row( array( 'id' => 1, 'scan_id' => 20, 'source_object_id' => 999, 'source_object_observation_revision' => 1, 'entry_state' => 'observed', 'evidence_fingerprint' => str_repeat( 'e', 64 ), 'reason_code' => null, 'created_at' => '2026-08-25 12:00:00' ) );
$malformed_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'incomplete_retryable' === $malformed_result['status'] && 'initializing' === unserialize( $malformed_v3->options_rows['free_library_source_boundary_schema']['option_value'] )['status'] && null === ( $malformed_v3->scan_rows[0]['entry_fingerprint'] ?? null ), 'A missing source object must refuse v4 promotion.' );
$duplicate_v3 = source_boundary_migration_fake( true, 3 );
$duplicate_v3->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'ready', 'no', 3 );
$duplicate_v3->seed_v3_scan_row( array( 'id' => 1, 'scan_id' => 20, 'source_object_id' => 8, 'source_object_observation_revision' => 1, 'entry_state' => 'observed', 'evidence_fingerprint' => str_repeat( 'e', 64 ), 'reason_code' => null, 'created_at' => '2026-08-25 12:00:00' ), array( 'id' => 8, 'object_uuid' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa' ) );
$duplicate_v3->seed_v3_scan_row( array( 'id' => 2, 'scan_id' => 20, 'source_object_id' => 9, 'source_object_observation_revision' => 1, 'entry_state' => 'observed', 'evidence_fingerprint' => str_repeat( 'f', 64 ), 'reason_code' => null, 'created_at' => '2026-08-25 12:00:00' ), array( 'id' => 9, 'object_uuid' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa' ) );
$duplicate_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'incomplete_retryable' === $duplicate_result['status'], 'A duplicate universal scan-entry identity must refuse promotion.' );

// A known v4 DDL interruption (the new fingerprint is nullable and the
// universal index is not present yet) resumes through backfill and finalizes
// without guessing at an unknown table shape.
$v4_interrupted = source_boundary_migration_fake( true, 4 );
$v4_interrupted->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'initializing', 'no', 4 );
$v4_interrupted->remove_index( 'source_scan_entries', 'scan_entry' );
$v4_interrupted->set_column_nullability( 'source_scan_entries', 'entry_fingerprint', true );
$v4_interrupted->seed_v3_scan_row( array( 'id' => 1, 'scan_id' => 20, 'entry_fingerprint' => null, 'source_object_id' => 8, 'source_object_observation_revision' => 1, 'entry_state' => 'observed', 'evidence_fingerprint' => str_repeat( 'e', 64 ), 'reason_code' => null, 'created_at' => '2026-08-25 12:00:00' ), array( 'id' => 8, 'object_uuid' => 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb' ) );
$v4_interrupted_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'applied' === $v4_interrupted_result['status'] && 'ready' === unserialize( $v4_interrupted->options_rows['free_library_source_boundary_schema']['option_value'] )['status'] && 64 === strlen( $v4_interrupted->scan_rows[0]['entry_fingerprint'] ?? '' ), 'A known interrupted v4 backfill stage must resume and finalize.' );
$retry_v4 = source_boundary_migration_fake( true, 4 );
$retry_v4->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'initializing', 'no', 4 );
$retry_v4->remove_index( 'source_scan_entries', 'scan_entry' );
$retry_v4->set_column_nullability( 'source_scan_entries', 'entry_fingerprint', true );
$retry_v4->seed_v3_scan_row( array( 'id' => 1, 'scan_id' => 20, 'entry_fingerprint' => null, 'source_object_id' => 8, 'source_object_observation_revision' => 1, 'entry_state' => 'observed', 'evidence_fingerprint' => str_repeat( 'e', 64 ), 'reason_code' => null, 'created_at' => '2026-08-25 12:00:00' ), array( 'id' => 8, 'object_uuid' => 'bcbcbcbc-bcbc-4cbc-8cbc-bcbcbcbcbcbc' ) );
$retry_v4->alter_failure = true;
$retry_v4_first = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'incomplete_retryable' === $retry_v4_first['status'] && 14 === unserialize( $retry_v4->options_rows['free_library_source_boundary_schema']['option_value'] )['schema_version'] && 'initializing' === unserialize( $retry_v4->options_rows['free_library_source_boundary_schema']['option_value'] )['status'], 'A failed retained v4 stage must keep the v11 initializing checkpoint.' );
$retry_v4->alter_failure = false;
$retry_v4_second = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'applied' === $retry_v4_second['status'] && 'ready' === unserialize( $retry_v4->options_rows['free_library_source_boundary_schema']['option_value'] )['status'], 'A later process must resume a finite v4 backfill/index stage from a v5 initializing marker.' );
$v5_foreign_drift = source_boundary_migration_fake( true, 4 );
$v5_foreign_drift->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'initializing', 'no', 5 );
$v5_foreign_drift->remove_index( 'source_scan_entries', 'scan_entry' );
$v5_foreign_drift->set_column_nullability( 'source_scan_entries', 'entry_fingerprint', true );
$v5_foreign_drift->remove_table( 'source_objects' );
$v5_foreign_drift_marker = $v5_foreign_drift->options_rows['free_library_source_boundary_schema']['option_value'];
$v5_foreign_drift_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'repair_required' === $v5_foreign_drift_result['status'] && 0 === $v5_foreign_drift->writes && 0 === $v5_foreign_drift->dbdelta_calls && array() === $v5_foreign_drift_result['writes']['tables'] && $v5_foreign_drift_marker === $v5_foreign_drift->options_rows['free_library_source_boundary_schema']['option_value'], 'A v5 initializing retained scan-entry shape beside foreign predecessor drift must remain completely write-free repair work.' );
$v4_after_fingerprint = source_boundary_migration_fake( true, 4 );
$v4_after_fingerprint->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'initializing', 'no', 4 );
$v4_after_fingerprint->remove_index( 'source_scan_entries', 'scan_entry' );
$v4_after_fingerprint->set_column_nullability( 'source_scan_entries', 'entry_fingerprint', true );
$v4_after_fingerprint->set_column_nullability( 'source_scan_entries', 'source_object_id', false );
$v4_after_fingerprint->set_column_nullability( 'source_scan_entries', 'source_object_observation_revision', false );
$v4_after_fingerprint->seed_v3_scan_row( array( 'id' => 1, 'scan_id' => 20, 'entry_fingerprint' => null, 'source_object_id' => 8, 'source_object_observation_revision' => 1, 'entry_state' => 'observed', 'evidence_fingerprint' => str_repeat( 'e', 64 ), 'reason_code' => null, 'created_at' => '2026-08-25 12:00:00' ), array( 'id' => 8, 'object_uuid' => 'dddddddd-dddd-4ddd-8ddd-dddddddddddd' ) );
$v4_after_fingerprint_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'applied' === $v4_after_fingerprint_result['status'], 'The exact interruption after adding the nullable fingerprint must resume.' );
$v4_after_first_nullable = source_boundary_migration_fake( true, 4 );
$v4_after_first_nullable->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'initializing', 'no', 4 );
$v4_after_first_nullable->remove_index( 'source_scan_entries', 'scan_entry' );
$v4_after_first_nullable->set_column_nullability( 'source_scan_entries', 'entry_fingerprint', true );
$v4_after_first_nullable->set_column_nullability( 'source_scan_entries', 'source_object_observation_revision', false );
$v4_after_first_nullable->seed_v3_scan_row( array( 'id' => 1, 'scan_id' => 20, 'entry_fingerprint' => null, 'source_object_id' => 8, 'source_object_observation_revision' => 1, 'entry_state' => 'observed', 'evidence_fingerprint' => str_repeat( 'e', 64 ), 'reason_code' => null, 'created_at' => '2026-08-25 12:00:00' ), array( 'id' => 8, 'object_uuid' => 'eeeeeeee-eeee-4eee-8eee-eeeeeeeeeeee' ) );
$v4_after_first_nullable_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'applied' === $v4_after_first_nullable_result['status'], 'The exact interruption after the first nullable-object DDL must resume.' );
$v4_index_pending = source_boundary_migration_fake( true, 4 );
$v4_index_pending->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'initializing', 'no', 4 );
$v4_index_pending->set_column_nullability( 'source_scan_entries', 'entry_fingerprint', true );
$v4_index_tables = Free_Library_Source_Boundary_Storage::table_names();
$v4_index_pending->indexes[ $v4_index_tables['source_scan_entries'] ] = array_reverse( $v4_index_pending->indexes[ $v4_index_tables['source_scan_entries'] ] );
$v4_index_pending->seed_v3_scan_row( array( 'id' => 1, 'scan_id' => 20, 'entry_fingerprint' => null, 'source_object_id' => 8, 'source_object_observation_revision' => 1, 'entry_state' => 'observed', 'evidence_fingerprint' => str_repeat( 'e', 64 ), 'reason_code' => null, 'created_at' => '2026-08-25 12:00:00' ), array( 'id' => 8, 'object_uuid' => 'cccccccc-cccc-4ccc-8ccc-cccccccccccc' ) );
$v4_index_pending_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'applied' === $v4_index_pending_result['status'] && 'ready' === unserialize( $v4_index_pending->options_rows['free_library_source_boundary_schema']['option_value'] )['status'], 'A v4 index-pending stage must ignore SHOW INDEX row/name order, backfill, and finalize idempotently.' );

// A legitimate interrupted v4 migration always retains its initializing
// marker. The same stage-shaped table beside a ready marker is corruption and
// must not gain repair authority by silently demoting that marker.
$v4_ready_stage = source_boundary_migration_fake( true, 4 );
$v4_ready_stage->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'ready', 'no', 4 );
$v4_ready_stage->remove_index( 'source_scan_entries', 'scan_entry' );
$v4_ready_stage->set_column_nullability( 'source_scan_entries', 'entry_fingerprint', true );
$v4_ready_stage_marker = $v4_ready_stage->options_rows['free_library_source_boundary_schema']['option_value'];
source_boundary_migration_assert( 'repair_required' === Free_Library_Source_Boundary_Migration::preflight()['status'], 'A ready v4 marker beside a stage-shaped scan-entry table must preflight as repair-required.' );
$v4_ready_stage_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'repair_required' === $v4_ready_stage_result['status'] && 'repair_required' === $v4_ready_stage_result['phase_state'] && array( 'ready_marker_schema_mismatch' ) === $v4_ready_stage_result['errors'] && array() === $v4_ready_stage_result['writes']['tables'] && array() === $v4_ready_stage_result['writes']['options'] && 0 === $v4_ready_stage->dbdelta_calls && $v4_ready_stage_marker === $v4_ready_stage->options_rows['free_library_source_boundary_schema']['option_value'], 'A ready v4 marker must not be demoted to resume or repair a stage-shaped scan-entry table.' );
$v4_ready_missing_scan = source_boundary_migration_fake( true, 4 );
$v4_ready_missing_scan->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'ready', 'no', 4 );
$v4_ready_missing_scan->remove_table( 'source_scan_entries' );
$v4_ready_missing_marker = $v4_ready_missing_scan->options_rows['free_library_source_boundary_schema']['option_value'];
$v4_ready_missing_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'repair_required' === $v4_ready_missing_result['status'] && array( 'ready_marker_schema_mismatch' ) === $v4_ready_missing_result['errors'] && array() === $v4_ready_missing_result['writes']['tables'] && array() === $v4_ready_missing_result['writes']['options'] && 0 === $v4_ready_missing_scan->dbdelta_calls && $v4_ready_missing_marker === $v4_ready_missing_scan->options_rows['free_library_source_boundary_schema']['option_value'], 'A ready v4 marker must not authorize recreation of a missing scan-entry table.' );

// An extra column is not a known stage and must remain repair-required with
// the initializing marker intact and no table repair attempted.
$v4_unknown = source_boundary_migration_fake( true, 4 );
$v4_unknown->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'initializing', 'no', 4 );
$v4_unknown->add_extra_column( 'source_scan_entries' );
$v4_unknown_marker = $v4_unknown->options_rows['free_library_source_boundary_schema']['option_value'];
$v4_unknown_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'repair_required' === $v4_unknown_result['status'] && 'repair_required' === $v4_unknown_result['phase_state'] && array() === $v4_unknown_result['writes']['tables'] && array() === $v4_unknown_result['writes']['options'] && 0 === $v4_unknown->writes && $v4_unknown_marker === $v4_unknown->options_rows['free_library_source_boundary_schema']['option_value'], 'An unknown partial v4 scan-entry shape must refuse repair and promotion without advancing its predecessor marker.' );
$v4_impossible_nullability = source_boundary_migration_fake( true, 4 );
$v4_impossible_nullability->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'initializing', 'no', 4 );
$v4_impossible_nullability->remove_index( 'source_scan_entries', 'scan_entry' );
$v4_impossible_nullability->set_column_nullability( 'source_scan_entries', 'entry_fingerprint', true );
$v4_impossible_nullability->set_column_nullability( 'source_scan_entries', 'source_object_id', false );
$v4_impossible_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'repair_required' === $v4_impossible_result['status'] && array() === $v4_impossible_result['writes']['tables'] && 0 === $v4_impossible_nullability->writes, 'An impossible out-of-order nullability shape must not be guessed through.' );

// A clean exact v1 installation is an explicit upgrade candidate. Both a
// ready and an interrupted initializing v1 marker must upgrade to v5.
$legacy_ready = source_boundary_migration_fake( true, 1 );
$legacy_ready->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'ready', 'no', 1 );
source_boundary_migration_assert( 'upgrade_available' === Free_Library_Source_Boundary_Migration::preflight()['status'], 'An exact v1 schema and v1 ready marker must preflight as upgrade_available.' );
$legacy_upgrade = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'applied' === $legacy_upgrade['status'] && 30 === $legacy_ready->dbdelta_calls, 'An exact v1 ready installation must upgrade all thirty tables.' );
source_boundary_migration_assert( source_boundary_migration_ready_marker()['option_value'] === $legacy_ready->options_rows['free_library_source_boundary_schema']['option_value'], 'A v1 upgrade must finish with the exact v10 ready marker.' );
$legacy_initializing = source_boundary_migration_fake( true, 1 );
$legacy_initializing->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'initializing', 'no', 1 );
source_boundary_migration_assert( 'upgrade_available' === Free_Library_Source_Boundary_Migration::preflight()['status'], 'An exact v1 initializing marker must remain an upgrade candidate.' );
$legacy_resume = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'applied' === $legacy_resume['status'] && 30 === $legacy_initializing->dbdelta_calls, 'A v1 initializing marker must resume into the current schema.' );

$v2_ready_upgrade = source_boundary_migration_fake( true, 2 );
$v2_ready_upgrade->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'ready', 'no', 2 );
source_boundary_migration_assert( 'upgrade_available' === Free_Library_Source_Boundary_Migration::preflight()['status'], 'An exact v2 schema and v2 ready marker must preflight as upgrade_available.' );
$v2_upgrade = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'applied' === $v2_upgrade['status'] && 30 === $v2_ready_upgrade->dbdelta_calls, 'An exact v2 ready installation must upgrade all thirty tables.' );
source_boundary_migration_assert( source_boundary_migration_ready_marker()['option_value'] === $v2_ready_upgrade->options_rows['free_library_source_boundary_schema']['option_value'], 'A v2 upgrade must finish with the exact v10 ready marker.' );

$v2_initializing_upgrade = source_boundary_migration_fake( true, 2 );
$v2_initializing_upgrade->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'initializing', 'no', 2 );
source_boundary_migration_assert( 'upgrade_available' === Free_Library_Source_Boundary_Migration::preflight()['status'], 'An exact v2 initializing marker must remain an upgrade candidate.' );
$v2_initializing_resume = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'applied' === $v2_initializing_resume['status'] && 30 === $v2_initializing_upgrade->dbdelta_calls, 'A v2 initializing marker must resume into the current schema.' );

// A legacy marker beside the complete current schema is a marker-only upgrade,
// but a partially present v2 surface is repair work rather than a clean upgrade.
$legacy_marker_only = source_boundary_migration_fake( true, 2 );
$legacy_marker_only->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'ready', 'no', 1 );
source_boundary_migration_assert( 'upgrade_available' === Free_Library_Source_Boundary_Migration::preflight()['status'], 'An exact predecessor schema with only a v1 marker must remain a clean marker upgrade.' );
source_boundary_migration_assert( 'not_ready' === Free_Library_Source_Boundary_Migration::verify()['status'], 'Verify must reject a current schema paired with a legacy ready marker.' );
$legacy_partial_v2 = source_boundary_migration_fake( true, 2 );
$legacy_partial_v2->remove_table( 'source_secrets' );
$legacy_partial_v2->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'ready', 'no', 1 );
source_boundary_migration_assert( 'repair_required' === Free_Library_Source_Boundary_Migration::preflight()['status'], 'A partially present v2 surface beside a v1 marker must require repair rather than report a clean upgrade.' );

// Every schema drift class is visible to strict inspection.
foreach ( array(
    'missing table' => static function ( $db ) { $db->remove_table( 'source_objects' ); },
    'missing column' => static function ( $db ) { $db->remove_column( 'managed_blobs', 'store_ref' ); },
    'missing index' => static function ( $db ) { $db->remove_index( 'durable_jobs', 'lease_expiry' ); },
    'extra column' => static function ( $db ) { $db->add_extra_column( 'catalogue_sources' ); },
    'extra index' => static function ( $db ) { $db->add_extra_index( 'source_objects' ); },
    'empty-string default' => static function ( $db ) { $db->set_empty_default( 'catalogue_sources', 'credential_ref' ); },
    'prefix index' => static function ( $db ) { $db->set_index_prefix_length( 'source_objects', 'source_identity', 'identity_fingerprint', 12 ); },
    'wrong engine' => static function ( $db ) { $tables = Free_Library_Source_Boundary_Storage::table_names(); $db->engines[ $tables['managed_blobs'] ] = 'MyISAM'; },
) as $label => $mutator ) {
    $db = source_boundary_migration_fake( true );
    $db->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker();
    $mutator( $db );
    $report = Free_Library_Source_Boundary_Storage::inspect();
    source_boundary_migration_assert( 'partial' === $report['schema_state'], "{$label} must be classified as partial drift." );
    source_boundary_migration_assert( 'not_ready' === Free_Library_Source_Boundary_Migration::verify()['status'], "{$label} must fail closed in verify." );
}

// A semantically equivalent but byte-different serialization is not a valid
// crash checkpoint and must never authorize DDL or readiness.
$noncanonical = source_boundary_migration_fake( true );
$noncanonical->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker();
$noncanonical->options_rows['free_library_source_boundary_schema']['option_value'] .= ' ';
source_boundary_migration_assert( 'unavailable' === Free_Library_Source_Boundary_Migration::preflight()['status'], 'A noncanonical raw marker must fail closed in preflight.' );
$noncanonical_apply = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'unavailable' === $noncanonical_apply['status'] && 0 === $noncanonical->dbdelta_calls, 'A noncanonical raw marker must never authorize DDL.' );

// Current ready-marker drift fails closed. A genuine initializing marker may
// resume an absent schema or an exact ordered prefix of current tables, while a
// non-prefix current surface remains repair work.
$drift = source_boundary_migration_fake( true );
$drift->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker();
$drift->remove_table( 'durable_jobs' );
$drift_marker = $drift->options_rows['free_library_source_boundary_schema']['option_value'];
$drift_apply = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'repair_required' === $drift_apply['status'] && 0 === $drift->dbdelta_calls && $drift_marker === $drift->options_rows['free_library_source_boundary_schema']['option_value'], 'Ready-marker schema drift must remain write-free repair work.' );
$interrupted = source_boundary_migration_fake();
$interrupted->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'initializing' );
source_boundary_migration_assert( 'upgrade_available' === Free_Library_Source_Boundary_Migration::preflight()['status'], 'An absent fresh schema beneath a v7 initializing marker must preflight as resumable.' );
$interrupted_apply = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'applied' === $interrupted_apply['status'], 'An initializing marker must resume schema application.' );
source_boundary_migration_assert( array( 'free_library_source_boundary_schema' ) === $interrupted_apply['writes']['options'], 'A resumed marker promotion must report its option write.' );
$current_prefix = source_boundary_migration_fake( true, 6 );
$current_prefix->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'initializing', 'no', 6 );
$current_prefix->remove_table( 'source_scan_duplicate_candidates' );
source_boundary_migration_assert( 'upgrade_available' === Free_Library_Source_Boundary_Migration::preflight()['status'], 'An exact v6 analysis prefix beneath a v6 initializing marker must preflight as resumable.' );
$current_prefix_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'applied' === $current_prefix_result['status'] && 21 === $current_prefix->dbdelta_calls && array( 'source_scan_duplicate_candidates', 'source_import_reviews', 'source_import_review_entries', 'source_import_applications', 'direct_source_delivery_proofs', 'source_retention_cases', 'source_retention_evidence', 'source_retention_reviews', 'managed_blob_cleanup_requests', 'source_objects', 'source_scan_sessions', 'source_version_links', 'source_link_events', 'source_folders', 'source_proposals', 'source_proposal_objects', 'source_apply_reservations', 'source_ignores', 'source_object_analyses', 'catalogue_sources', 'source_lookups' ) === $current_prefix_result['writes']['tables'], 'An exact initializing v6 prefix must resume through its pending analysis, v7 review, v8 application, v9 proof, v10 retention, and v11 cleanup-request declarations.' );
$current_first_analysis_prefix = source_boundary_migration_fake( true, 6 );
$current_first_analysis_prefix->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'initializing', 'no', 6 );
$current_first_analysis_prefix->remove_table( 'source_scan_duplicate_candidates' );
$current_first_analysis_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'applied' === $current_first_analysis_result['status'] && 21 === $current_first_analysis_prefix->dbdelta_calls && array( 'source_scan_duplicate_candidates', 'source_import_reviews', 'source_import_review_entries', 'source_import_applications', 'direct_source_delivery_proofs', 'source_retention_cases', 'source_retention_evidence', 'source_retention_reviews', 'managed_blob_cleanup_requests', 'source_objects', 'source_scan_sessions', 'source_version_links', 'source_link_events', 'source_folders', 'source_proposals', 'source_proposal_objects', 'source_apply_reservations', 'source_ignores', 'source_object_analyses', 'catalogue_sources', 'source_lookups' ) === $current_first_analysis_result['writes']['tables'], 'An exact initializing v6 prefix with only the first analysis table present must append the remaining v6 through v11 suffixes.' );
$current_nonprefix_analysis = source_boundary_migration_fake( true, 6 );
$current_nonprefix_analysis->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'initializing', 'no', 6 );
$current_nonprefix_analysis->remove_table( 'source_scan_entry_analyses' );
$current_nonprefix_analysis_marker = $current_nonprefix_analysis->options_rows['free_library_source_boundary_schema']['option_value'];
$current_nonprefix_analysis_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'repair_required' === $current_nonprefix_analysis_result['status'] && 0 === $current_nonprefix_analysis->dbdelta_calls && $current_nonprefix_analysis_marker === $current_nonprefix_analysis->options_rows['free_library_source_boundary_schema']['option_value'], 'A non-prefix v6 analysis surface must be repair-required and write-free.' );
$current_malformed_analysis = source_boundary_migration_fake( true, 6 );
$current_malformed_analysis->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'initializing', 'no', 6 );
$current_malformed_analysis->add_extra_column( 'source_scan_entry_analyses' );
$current_malformed_analysis_marker = $current_malformed_analysis->options_rows['free_library_source_boundary_schema']['option_value'];
$current_malformed_analysis_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'repair_required' === $current_malformed_analysis_result['status'] && 0 === $current_malformed_analysis->dbdelta_calls && $current_malformed_analysis_marker === $current_malformed_analysis->options_rows['free_library_source_boundary_schema']['option_value'], 'A malformed v6 analysis table must be repair-required and write-free.' );
$current_populated_analysis = source_boundary_migration_fake( true, 6 );
$current_populated_analysis->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'initializing', 'no', 6 );
$current_populated_analysis_tables = Free_Library_Source_Boundary_Storage::table_names();
$current_populated_analysis->table_row_counts[ $current_populated_analysis_tables['source_scan_entry_analyses'] ] = 1;
$current_populated_analysis_marker = $current_populated_analysis->options_rows['free_library_source_boundary_schema']['option_value'];
$current_populated_analysis_preflight = Free_Library_Source_Boundary_Migration::preflight();
$current_populated_analysis_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'repair_required' === $current_populated_analysis_preflight['status'] && 'repair_required' === $current_populated_analysis_result['status'] && 0 === $current_populated_analysis->dbdelta_calls && $current_populated_analysis_marker === $current_populated_analysis->options_rows['free_library_source_boundary_schema']['option_value'], 'A populated v6 analysis surface beneath a v6 initializing marker must preserve the predecessor crash invariant and remain write-free.' );
$v6_ready_populated_analysis = source_boundary_migration_fake( true, 6 );
$v6_ready_populated_analysis->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'ready', 'no', 6 );
$v6_ready_populated_tables = Free_Library_Source_Boundary_Storage::table_names();
$v6_ready_populated_analysis->table_row_counts[ $v6_ready_populated_tables['source_scan_entry_analyses'] ] = 1;
$v6_ready_populated_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'applied' === $v6_ready_populated_result['status'] && array( 'source_import_reviews', 'source_import_review_entries', 'source_import_applications', 'direct_source_delivery_proofs', 'source_retention_cases', 'source_retention_evidence', 'source_retention_reviews', 'managed_blob_cleanup_requests', 'source_objects', 'source_scan_sessions', 'source_version_links', 'source_link_events', 'source_folders', 'source_proposals', 'source_proposal_objects', 'source_apply_reservations', 'source_ignores', 'source_object_analyses', 'catalogue_sources', 'source_lookups' ) === $v6_ready_populated_result['writes']['tables'] && 20 === $v6_ready_populated_analysis->dbdelta_calls && 'ready' === unserialize( $v6_ready_populated_analysis->options_rows['free_library_source_boundary_schema']['option_value'] )['status'], 'A populated exact v6 ready predecessor must advance its marker before appending the empty v7 through v11 suffixes.' );
$legacy_marker_populated_analysis = source_boundary_migration_fake( true, 6 );
$legacy_marker_populated_analysis->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'ready', 'no', 1 );
$legacy_marker_populated_tables = Free_Library_Source_Boundary_Storage::table_names();
$legacy_marker_populated_analysis->table_row_counts[ $legacy_marker_populated_tables['source_scan_entry_analyses'] ] = 1;
$legacy_marker_populated_raw = $legacy_marker_populated_analysis->options_rows['free_library_source_boundary_schema']['option_value'];
$legacy_marker_populated_preflight = Free_Library_Source_Boundary_Migration::preflight();
$legacy_marker_populated_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'repair_required' === $legacy_marker_populated_preflight['status'] && 'repair_required' === $legacy_marker_populated_result['status'] && 0 === $legacy_marker_populated_analysis->dbdelta_calls && $legacy_marker_populated_raw === $legacy_marker_populated_analysis->options_rows['free_library_source_boundary_schema']['option_value'], 'A legacy marker beside a populated current analysis surface must be repair-required before any marker mutation.' );
$legacy_marker_populated_v7_analysis = source_boundary_migration_fake( true, 7 );
$legacy_marker_populated_v7_analysis->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'ready', 'no', 1 );
$legacy_marker_populated_v7_tables = Free_Library_Source_Boundary_Storage::table_names();
$legacy_marker_populated_v7_analysis->table_row_counts[ $legacy_marker_populated_v7_tables['source_scan_entry_analyses'] ] = 1;
$legacy_marker_populated_v7_raw = $legacy_marker_populated_v7_analysis->options_rows['free_library_source_boundary_schema']['option_value'];
$legacy_marker_populated_v7_preflight = Free_Library_Source_Boundary_Migration::preflight();
$legacy_marker_populated_v7_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'repair_required' === $legacy_marker_populated_v7_preflight['status'] && 'repair_required' === $legacy_marker_populated_v7_result['status'] && 0 === $legacy_marker_populated_v7_analysis->dbdelta_calls && $legacy_marker_populated_v7_raw === $legacy_marker_populated_v7_analysis->options_rows['free_library_source_boundary_schema']['option_value'], 'A v1-v3 marker beside a complete v7 surface may not bypass the retained empty-v6-analysis proof.' );
$v5_marker_populated_v7_review = source_boundary_migration_fake( true, 7 );
$v5_marker_populated_v7_review->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'ready', 'no', 5 );
$v5_marker_populated_v7_tables = Free_Library_Source_Boundary_Storage::table_names();
$v5_marker_populated_v7_review->table_row_counts[ $v5_marker_populated_v7_tables['source_import_reviews'] ] = 1;
$v5_marker_populated_v7_raw = $v5_marker_populated_v7_review->options_rows['free_library_source_boundary_schema']['option_value'];
$v5_marker_populated_v7_preflight = Free_Library_Source_Boundary_Migration::preflight();
$v5_marker_populated_v7_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'repair_required' === $v5_marker_populated_v7_preflight['status'] && 'repair_required' === $v5_marker_populated_v7_result['status'] && 0 === $v5_marker_populated_v7_review->dbdelta_calls && $v5_marker_populated_v7_raw === $v5_marker_populated_v7_review->options_rows['free_library_source_boundary_schema']['option_value'], 'A v5 marker beside a populated v7 review suffix must fail before any marker mutation.' );
$current_nonprefix = source_boundary_migration_fake( true, 6 );
$current_nonprefix->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'initializing', 'no', 6 );
$current_nonprefix->remove_table( 'source_objects' );
$current_nonprefix_marker = $current_nonprefix->options_rows['free_library_source_boundary_schema']['option_value'];
$current_nonprefix_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'repair_required' === $current_nonprefix_result['status'] && 0 === $current_nonprefix->dbdelta_calls && $current_nonprefix_marker === $current_nonprefix->options_rows['free_library_source_boundary_schema']['option_value'], 'An initializing non-prefix predecessor surface must remain write-free repair work.' );
$current_populated_prefix = source_boundary_migration_fake( true, 6 );
$current_populated_prefix->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'initializing', 'no', 6 );
$current_populated_prefix->remove_table( 'source_scan_duplicate_candidates' );
$current_populated_tables = Free_Library_Source_Boundary_Storage::table_names();
$current_populated_prefix->table_row_counts[ $current_populated_tables['source_objects'] ] = 1;
$current_populated_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'applied' === $current_populated_result['status'] && 21 === $current_populated_prefix->dbdelta_calls && 'ready' === unserialize( $current_populated_prefix->options_rows['free_library_source_boundary_schema']['option_value'] )['status'], 'An exact v6 predecessor with an empty analysis prefix may resume while preserving predecessor rows.' );
$v3_partial = source_boundary_migration_fake( true, 3 );
$v3_partial->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'initializing', 'no', 3 );
$v3_partial->remove_table( 'source_scan_entries' );
$v3_partial_tables = Free_Library_Source_Boundary_Storage::table_names();
$v3_partial->table_row_counts[ $v3_partial_tables['source_objects'] ] = 1;
$v3_partial_resume = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'applied' === $v3_partial_resume['status'] && 25 === $v3_partial->dbdelta_calls && array( 'source_scan_entries', 'source_scan_spools', 'source_scan_spool_entries', 'source_scan_entry_analyses', 'source_scan_duplicate_candidates', 'source_import_reviews', 'source_import_review_entries', 'source_import_applications', 'direct_source_delivery_proofs', 'source_retention_cases', 'source_retention_evidence', 'source_retention_reviews', 'managed_blob_cleanup_requests', 'source_objects', 'source_scan_sessions', 'source_version_links', 'source_link_events', 'source_folders', 'source_proposals', 'source_proposal_objects', 'source_apply_reservations', 'source_ignores', 'source_object_analyses', 'catalogue_sources', 'source_lookups' ) === $v3_partial_resume['writes']['tables'], 'A populated v3 missing-final-table checkpoint must create the retained v3 table, transform it, and append the v5 through v11 tables.' );

// A v7 transition may append only the ordered v8 application table over an
// exact v7 predecessor. The marker is advanced before DDL, while a complete
// empty application table is finalized without reissuing DDL. The retained
// header-only case also proves that an interrupted v6->v7 suffix resumes
// before the v8 append.
$v6_ready_with_v7_header = source_boundary_migration_fake( true, 7 );
$v6_ready_with_v7_header->remove_table( 'source_import_review_entries' );
$v6_ready_with_v7_header->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'ready', 'no', 6 );
$v6_ready_with_v7_header_raw = $v6_ready_with_v7_header->options_rows['free_library_source_boundary_schema']['option_value'];
$v6_ready_with_v7_header_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'repair_required' === $v6_ready_with_v7_header_result['status'] && 0 === $v6_ready_with_v7_header->dbdelta_calls && $v6_ready_with_v7_header_raw === $v6_ready_with_v7_header->options_rows['free_library_source_boundary_schema']['option_value'], 'A v7 header created before the v6 ready marker advances must remain write-free repair work.' );
$v6_ready_with_v7_suffix = source_boundary_migration_fake( true, 7 );
$v6_ready_with_v7_suffix->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'ready', 'no', 6 );
$v6_ready_with_v7_suffix_raw = $v6_ready_with_v7_suffix->options_rows['free_library_source_boundary_schema']['option_value'];
$v6_ready_with_v7_suffix_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'repair_required' === $v6_ready_with_v7_suffix_result['status'] && 0 === $v6_ready_with_v7_suffix->dbdelta_calls && $v6_ready_with_v7_suffix_raw === $v6_ready_with_v7_suffix->options_rows['free_library_source_boundary_schema']['option_value'], 'A complete v7 suffix created before the v6 ready marker advances must remain write-free repair work.' );
$v7_header_only = source_boundary_migration_fake( true, 7 );
$v7_header_only->remove_table( 'source_import_review_entries' );
$v7_header_only->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'initializing', 'no', 7 );
source_boundary_migration_assert( 'upgrade_available' === Free_Library_Source_Boundary_Migration::preflight()['status'], 'A v7 initializing header-only review suffix must preflight as resumable.' );
$v7_header_only_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'applied' === $v7_header_only_result['status'] && 19 === $v7_header_only->dbdelta_calls && array( 'source_import_review_entries', 'source_import_applications', 'direct_source_delivery_proofs', 'source_retention_cases', 'source_retention_evidence', 'source_retention_reviews', 'managed_blob_cleanup_requests', 'source_objects', 'source_scan_sessions', 'source_version_links', 'source_link_events', 'source_folders', 'source_proposals', 'source_proposal_objects', 'source_apply_reservations', 'source_ignores', 'source_object_analyses', 'catalogue_sources', 'source_lookups' ) === $v7_header_only_result['writes']['tables'] && 'ready' === unserialize( $v7_header_only->options_rows['free_library_source_boundary_schema']['option_value'] )['status'], 'A v7 initializing header-only suffix must append the review-entry, application, proof, retention, and cleanup-request tables before finalizing.' );
$v7_both_empty = source_boundary_migration_fake( true, 7 );
$v7_both_empty->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'initializing', 'no', 7 );
$v7_both_empty_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'applied' === $v7_both_empty_result['status'] && 18 === $v7_both_empty->dbdelta_calls && array( 'source_import_applications', 'direct_source_delivery_proofs', 'source_retention_cases', 'source_retention_evidence', 'source_retention_reviews', 'managed_blob_cleanup_requests', 'source_objects', 'source_scan_sessions', 'source_version_links', 'source_link_events', 'source_folders', 'source_proposals', 'source_proposal_objects', 'source_apply_reservations', 'source_ignores', 'source_object_analyses', 'catalogue_sources', 'source_lookups' ) === $v7_both_empty_result['writes']['tables'] && 'ready' === unserialize( $v7_both_empty->options_rows['free_library_source_boundary_schema']['option_value'] )['status'], 'A complete v7 predecessor must append the empty application, proof, retention, and cleanup-request tables before finalizing its initializing marker.' );
$v7_entry_only = source_boundary_migration_fake( true, 7 );
$v7_entry_only->remove_table( 'source_import_reviews' );
$v7_entry_only->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'initializing', 'no', 7 );
$v7_entry_only_marker = $v7_entry_only->options_rows['free_library_source_boundary_schema']['option_value'];
$v7_entry_only_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'repair_required' === $v7_entry_only_result['status'] && 0 === $v7_entry_only->dbdelta_calls && $v7_entry_only_marker === $v7_entry_only->options_rows['free_library_source_boundary_schema']['option_value'], 'An out-of-order v7 entry-only suffix must be write-free repair work.' );
$v7_nonempty_header = source_boundary_migration_fake( true, 7 );
$v7_nonempty_header->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'initializing', 'no', 7 );
$v7_nonempty_header_tables = Free_Library_Source_Boundary_Storage::table_names();
$v7_nonempty_header->table_row_counts[ $v7_nonempty_header_tables['source_import_reviews'] ] = 1;
$v7_nonempty_header_marker = $v7_nonempty_header->options_rows['free_library_source_boundary_schema']['option_value'];
$v7_nonempty_header_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'repair_required' === $v7_nonempty_header_result['status'] && 0 === $v7_nonempty_header->dbdelta_calls && $v7_nonempty_header_marker === $v7_nonempty_header->options_rows['free_library_source_boundary_schema']['option_value'], 'A nonempty review suffix beneath the retained v7 initializing marker must preserve the old write-free crash invariant.' );
$v7_altered_review = source_boundary_migration_fake( true, 7 );
$v7_altered_review->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'initializing', 'no', 7 );
$v7_altered_review->add_extra_index( 'source_import_reviews' );
$v7_altered_review_marker = $v7_altered_review->options_rows['free_library_source_boundary_schema']['option_value'];
$v7_altered_review_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'repair_required' === $v7_altered_review_result['status'] && 0 === $v7_altered_review->dbdelta_calls && $v7_altered_review_marker === $v7_altered_review->options_rows['free_library_source_boundary_schema']['option_value'], 'An altered v7 review table must be write-free repair work.' );
$v7_physical_name_collision = source_boundary_migration_fake( true, 7 );
$v7_physical_name_collision->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'initializing', 'no', 7 );
$long_review_entry_table = $v7_physical_name_collision->prefix . Free_Library_Source_Boundary_Storage::TABLE_PREFIX_SUFFIX . 'source_import_review_entries';
$v7_physical_name_collision->tables[ $long_review_entry_table ] = true;
$v7_physical_name_collision_marker = $v7_physical_name_collision->options_rows['free_library_source_boundary_schema']['option_value'];
$v7_physical_name_collision_schema = Free_Library_Source_Boundary_Storage::inspect();
$v7_physical_name_collision_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'partial' === $v7_physical_name_collision_schema['schema_state'] && array( 'source_import_review_entries' ) === $v7_physical_name_collision_schema['extra_tables'], 'A stray long-form physical review-entry table must remain explicit schema drift even beside the valid shortened table.' );
source_boundary_migration_assert( 'repair_required' === $v7_physical_name_collision_result['status'] && 0 === $v7_physical_name_collision->dbdelta_calls && $v7_physical_name_collision_marker === $v7_physical_name_collision->options_rows['free_library_source_boundary_schema']['option_value'], 'A long-form/short-form v7 review-entry table collision must be write-free repair work.' );
$v7_ready_drift = source_boundary_migration_fake( true, 7 );
$v7_ready_drift->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'ready', 'no', 7 );
$v7_ready_drift->remove_table( 'source_import_review_entries' );
$v7_ready_drift_marker = $v7_ready_drift->options_rows['free_library_source_boundary_schema']['option_value'];
$v7_ready_drift_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'repair_required' === $v7_ready_drift_result['status'] && array( 'ready_marker_schema_mismatch' ) === $v7_ready_drift_result['errors'] && 0 === $v7_ready_drift->dbdelta_calls && $v7_ready_drift_marker === $v7_ready_drift->options_rows['free_library_source_boundary_schema']['option_value'], 'A v7 ready marker beside suffix drift must never authorize repair writes.' );

// A proven v7 ready installation may contain legitimate review rows. Its
// marker advances before the sole v8 DDL; the new table must remain empty.
$v7_ready_populated = source_boundary_migration_fake( true, 7 );
$v7_ready_populated->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'ready', 'no', 7 );
$v7_ready_populated_tables = Free_Library_Source_Boundary_Storage::table_names();
$v7_ready_populated->table_row_counts[ $v7_ready_populated_tables['source_import_reviews'] ] = 1;
$v7_ready_populated->table_row_counts[ $v7_ready_populated_tables['source_import_review_entries'] ] = 1;
$v7_ready_populated_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'applied' === $v7_ready_populated_result['status'] && 18 === $v7_ready_populated->dbdelta_calls && array( 'source_import_applications', 'direct_source_delivery_proofs', 'source_retention_cases', 'source_retention_evidence', 'source_retention_reviews', 'managed_blob_cleanup_requests', 'source_objects', 'source_scan_sessions', 'source_version_links', 'source_link_events', 'source_folders', 'source_proposals', 'source_proposal_objects', 'source_apply_reservations', 'source_ignores', 'source_object_analyses', 'catalogue_sources', 'source_lookups' ) === $v7_ready_populated_result['writes']['tables'] && 'ready' === unserialize( $v7_ready_populated->options_rows['free_library_source_boundary_schema']['option_value'] )['status'], 'A populated exact v7 ready predecessor must append the empty v8 application, v9 proof, v10 retention, and v11 cleanup-request tables.' );

$v7_ready_premarker_drift = source_boundary_migration_fake( true, 8 );
$v7_ready_premarker_drift->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'ready', 'no', 7 );
$v7_ready_premarker_raw = $v7_ready_premarker_drift->options_rows['free_library_source_boundary_schema']['option_value'];
$v7_ready_premarker_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'repair_required' === $v7_ready_premarker_result['status'] && 0 === $v7_ready_premarker_drift->dbdelta_calls && $v7_ready_premarker_raw === $v7_ready_premarker_drift->options_rows['free_library_source_boundary_schema']['option_value'], 'A v8 table created before the v7 ready marker advances must remain write-free pre-marker drift.' );

$v8_complete_empty = source_boundary_migration_fake( true, 8 );
$v8_complete_empty->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'initializing', 'no', 8 );
$v8_complete_empty_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'applied' === $v8_complete_empty_result['status'] && 17 === $v8_complete_empty->dbdelta_calls && array( 'direct_source_delivery_proofs', 'source_retention_cases', 'source_retention_evidence', 'source_retention_reviews', 'managed_blob_cleanup_requests', 'source_objects', 'source_scan_sessions', 'source_version_links', 'source_link_events', 'source_folders', 'source_proposals', 'source_proposal_objects', 'source_apply_reservations', 'source_ignores', 'source_object_analyses', 'catalogue_sources', 'source_lookups' ) === $v8_complete_empty_result['writes']['tables'] && 14 === unserialize( $v8_complete_empty->options_rows['free_library_source_boundary_schema']['option_value'] )['schema_version'] && 'ready' === unserialize( $v8_complete_empty->options_rows['free_library_source_boundary_schema']['option_value'] )['status'], 'A complete empty v8 application table must first complete its historical marker and then append the v9 proof, v10 retention, and v11 cleanup-request suffixes.' );

$v8_nonempty = source_boundary_migration_fake( true, 8 );
$v8_nonempty->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'initializing', 'no', 8 );
$v8_nonempty_tables = Free_Library_Source_Boundary_Storage::table_names();
$v8_nonempty->table_row_counts[ $v8_nonempty_tables['source_import_applications'] ] = 1;
$v8_nonempty_raw = $v8_nonempty->options_rows['free_library_source_boundary_schema']['option_value'];
$v8_nonempty_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'repair_required' === $v8_nonempty_result['status'] && 0 === $v8_nonempty->dbdelta_calls && $v8_nonempty_raw === $v8_nonempty->options_rows['free_library_source_boundary_schema']['option_value'], 'A nonempty v8 application table beneath an initializing marker must remain write-free repair work.' );

$v8_altered = source_boundary_migration_fake( true, 8 );
$v8_altered->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'initializing', 'no', 8 );
$v8_altered->add_extra_index( 'source_import_applications' );
$v8_altered_raw = $v8_altered->options_rows['free_library_source_boundary_schema']['option_value'];
$v8_altered_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'repair_required' === $v8_altered_result['status'] && 0 === $v8_altered->dbdelta_calls && $v8_altered_raw === $v8_altered->options_rows['free_library_source_boundary_schema']['option_value'], 'An altered v8 application table beneath an initializing marker must remain write-free repair work.' );

// A genuine v8-ready predecessor may retain populated application history.
// Only the new v9 proof sidecar is required to be absent before its dedicated
// marker transition and DDL; the predecessor relation is deliberately not
// required to be empty.
$v8_ready_populated = source_boundary_migration_fake( true, 8 );
$v8_ready_populated->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'ready', 'no', 8 );
$v8_ready_populated_tables = Free_Library_Source_Boundary_Storage::table_names();
$v8_ready_populated->table_row_counts[ $v8_ready_populated_tables['source_import_applications'] ] = 1;
$v8_ready_populated_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'applied' === $v8_ready_populated_result['status'] && 17 === $v8_ready_populated->dbdelta_calls && array( 'direct_source_delivery_proofs', 'source_retention_cases', 'source_retention_evidence', 'source_retention_reviews', 'managed_blob_cleanup_requests', 'source_objects', 'source_scan_sessions', 'source_version_links', 'source_link_events', 'source_folders', 'source_proposals', 'source_proposal_objects', 'source_apply_reservations', 'source_ignores', 'source_object_analyses', 'catalogue_sources', 'source_lookups' ) === $v8_ready_populated_result['writes']['tables'] && 14 === unserialize( $v8_ready_populated->options_rows['free_library_source_boundary_schema']['option_value'] )['schema_version'], 'A populated exact v8 ready predecessor must append only the empty v9 proof, v10 retention, and v11 cleanup-request suffixes.' );

$v9_initializing_populated_proof = source_boundary_migration_fake( true, 9 );
$v9_initializing_populated_proof->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'initializing', 'no', 9 );
$v9_initializing_populated_proof_tables = Free_Library_Source_Boundary_Storage::table_names();
$v9_initializing_populated_proof->table_row_counts[ $v9_initializing_populated_proof_tables['direct_source_delivery_proofs'] ] = 1;
$v9_initializing_populated_proof_raw = $v9_initializing_populated_proof->options_rows['free_library_source_boundary_schema']['option_value'];
$v9_initializing_populated_proof_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'repair_required' === $v9_initializing_populated_proof_result['status'] && 0 === $v9_initializing_populated_proof->dbdelta_calls && $v9_initializing_populated_proof_raw === $v9_initializing_populated_proof->options_rows['free_library_source_boundary_schema']['option_value'], 'A populated v9 proof table beneath its initializing marker must remain write-free repair work.' );

$v9_initializing_altered_proof = source_boundary_migration_fake( true, 9 );
$v9_initializing_altered_proof->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'initializing', 'no', 9 );
$v9_initializing_altered_proof->add_extra_index( 'direct_source_delivery_proofs' );
$v9_initializing_altered_proof_raw = $v9_initializing_altered_proof->options_rows['free_library_source_boundary_schema']['option_value'];
$v9_initializing_altered_proof_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'repair_required' === $v9_initializing_altered_proof_result['status'] && 0 === $v9_initializing_altered_proof->dbdelta_calls && $v9_initializing_altered_proof_raw === $v9_initializing_altered_proof->options_rows['free_library_source_boundary_schema']['option_value'], 'An altered v9 proof table beneath its initializing marker must remain write-free repair work.' );

$v9_ready_drift = source_boundary_migration_fake( true, 9 );
$v9_ready_drift->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'ready', 'no', 9 );
$v9_ready_drift->remove_table( 'direct_source_delivery_proofs' );
$v9_ready_drift_raw = $v9_ready_drift->options_rows['free_library_source_boundary_schema']['option_value'];
$v9_ready_drift_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'repair_required' === $v9_ready_drift_result['status'] && 0 === $v9_ready_drift->dbdelta_calls && $v9_ready_drift_raw === $v9_ready_drift->options_rows['free_library_source_boundary_schema']['option_value'], 'A v9 ready marker beside proof-table drift must remain write-free repair work.' );

// ADR-0051 accepts populated v9 applications/proofs, but only after the v10
// initializing marker is durable may its empty ordered retention prefix resume.
$v9_ready_populated = source_boundary_migration_fake( true, 9 );
$v9_ready_populated->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'ready', 'no', 9 );
$v9_ready_populated_tables = Free_Library_Source_Boundary_Storage::table_names();
$v9_ready_populated->table_row_counts[ $v9_ready_populated_tables['source_import_applications'] ] = 1;
$v9_ready_populated->table_row_counts[ $v9_ready_populated_tables['direct_source_delivery_proofs'] ] = 1;
$v9_ready_populated_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'applied' === $v9_ready_populated_result['status'] && array( 'source_retention_cases', 'source_retention_evidence', 'source_retention_reviews', 'managed_blob_cleanup_requests', 'source_objects', 'source_scan_sessions', 'source_version_links', 'source_link_events', 'source_folders', 'source_proposals', 'source_proposal_objects', 'source_apply_reservations', 'source_ignores', 'source_object_analyses', 'catalogue_sources', 'source_lookups' ) === $v9_ready_populated_result['writes']['tables'] && 1 === $v9_ready_populated->table_row_counts[ $v9_ready_populated_tables['source_import_applications'] ] && 1 === $v9_ready_populated->table_row_counts[ $v9_ready_populated_tables['direct_source_delivery_proofs'] ] && 14 === unserialize( $v9_ready_populated->options_rows['free_library_source_boundary_schema']['option_value'] )['schema_version'], 'A populated exact v9 predecessor must preserve application/proof rows and append only ADR-0051 retention plus ADR-0054 cleanup-request tables.' );

$v10_cases_prefix = source_boundary_migration_fake( true, 9 );
$v10_cases_prefix->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'initializing', 'no', 10 );
$v10_cases_prefix->dbdelta_partial = true;
$v10_cases_prefix_first = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'incomplete_retryable' === $v10_cases_prefix_first['status'] && array( 'source_retention_cases', 'source_retention_evidence', 'source_retention_reviews' ) === $v10_cases_prefix_first['writes']['tables'] && 'initializing' === unserialize( $v10_cases_prefix->options_rows['free_library_source_boundary_schema']['option_value'] )['status'], 'A v10 initializing marker must retain an exact empty cases-only prefix after interrupted DDL.' );
$v10_cases_prefix->dbdelta_partial = false;
$v10_cases_prefix_second = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'applied' === $v10_cases_prefix_second['status'] && array( 'source_retention_evidence', 'source_retention_reviews', 'managed_blob_cleanup_requests', 'source_objects', 'source_scan_sessions', 'source_version_links', 'source_link_events', 'source_folders', 'source_proposals', 'source_proposal_objects', 'source_apply_reservations', 'source_ignores', 'source_object_analyses', 'catalogue_sources', 'source_lookups' ) === $v10_cases_prefix_second['writes']['tables'], 'A retained v10 cases-only prefix must append evidence, reviews, then the cleanup request in order.' );

$v10_nonprefix = source_boundary_migration_fake( true, 9 );
$v10_nonprefix->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'initializing', 'no', 10 );
$v10_nonprefix->install_schema( 10 );
$v10_nonprefix->remove_table( 'source_retention_cases' );
$v10_nonprefix_marker = $v10_nonprefix->options_rows['free_library_source_boundary_schema']['option_value'];
$v10_nonprefix_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'repair_required' === $v10_nonprefix_result['status'] && 0 === $v10_nonprefix->dbdelta_calls && $v10_nonprefix_marker === $v10_nonprefix->options_rows['free_library_source_boundary_schema']['option_value'], 'An out-of-order v10 suffix must remain write-free repair work.' );

$v9_premature_v10 = source_boundary_migration_fake( true, 9 );
$v9_premature_v10->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'ready', 'no', 9 );
$v9_premature_v10->install_schema( 10 );
$v9_premature_v10->remove_table( 'source_retention_evidence' );
$v9_premature_v10->remove_table( 'source_retention_reviews' );
$v9_premature_v10_marker = $v9_premature_v10->options_rows['free_library_source_boundary_schema']['option_value'];
$v9_premature_v10_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'repair_required' === $v9_premature_v10_result['status'] && 0 === $v9_premature_v10->dbdelta_calls && $v9_premature_v10_marker === $v9_premature_v10->options_rows['free_library_source_boundary_schema']['option_value'], 'A v9 ready marker beside premature v10 tables must remain write-free repair work.' );

// ADR-0054 appends exactly one empty table over a populated exact v10 surface.
// Its only resumable v11 crash shape is the exact empty cleanup-request table.
$v10_ready_populated = source_boundary_migration_fake( true, 10 );
$v10_ready_populated->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'ready', 'no', 10 );
$v10_ready_populated_tables = Free_Library_Source_Boundary_Storage::table_names();
$v10_ready_populated->table_row_counts[ $v10_ready_populated_tables['source_retention_cases'] ] = 1;
$v10_ready_populated_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'applied' === $v10_ready_populated_result['status'] && array( 'managed_blob_cleanup_requests', 'source_objects', 'source_scan_sessions', 'source_version_links', 'source_link_events', 'source_folders', 'source_proposals', 'source_proposal_objects', 'source_apply_reservations', 'source_ignores', 'source_object_analyses', 'catalogue_sources', 'source_lookups' ) === $v10_ready_populated_result['writes']['tables'] && 1 === $v10_ready_populated->table_row_counts[ $v10_ready_populated_tables['source_retention_cases'] ] && 14 === unserialize( $v10_ready_populated->options_rows['free_library_source_boundary_schema']['option_value'] )['schema_version'], 'A populated exact v10 predecessor must preserve retention rows while appending only the v11 cleanup-request table.' );

$v11_empty_resume = source_boundary_migration_fake( true, 11 );
$v11_empty_resume->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'initializing', 'no', 11 );
$v11_empty_resume_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'applied' === $v11_empty_resume_result['status'] && array( 'source_objects', 'source_scan_sessions', 'source_version_links', 'source_link_events', 'source_folders', 'source_proposals', 'source_proposal_objects', 'source_apply_reservations', 'source_ignores', 'source_object_analyses', 'catalogue_sources', 'source_lookups' ) === $v11_empty_resume_result['writes']['tables'] && 14 === unserialize( $v11_empty_resume->options_rows['free_library_source_boundary_schema']['option_value'] )['schema_version'], 'An exact empty v11 cleanup-request table beneath an initializing marker must resume the link-model DDL and finish the v12 marker.' );

$v10_premature_v11 = source_boundary_migration_fake( true, 11 );
$v10_premature_v11->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'ready', 'no', 10 );
$v10_premature_v11_marker = $v10_premature_v11->options_rows['free_library_source_boundary_schema']['option_value'];
$v10_premature_v11_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'repair_required' === $v10_premature_v11_result['status'] && 0 === $v10_premature_v11->dbdelta_calls && $v10_premature_v11_marker === $v10_premature_v11->options_rows['free_library_source_boundary_schema']['option_value'], 'A v10 ready marker beside a premature v11 table must remain write-free repair work.' );

$v11_nonempty = source_boundary_migration_fake( true, 11 );
$v11_nonempty->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'initializing', 'no', 11 );
$v11_nonempty_tables = Free_Library_Source_Boundary_Storage::table_names();
$v11_nonempty->table_row_counts[ $v11_nonempty_tables['managed_blob_cleanup_requests'] ] = 1;
$v11_nonempty_marker = $v11_nonempty->options_rows['free_library_source_boundary_schema']['option_value'];
$v11_nonempty_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'repair_required' === $v11_nonempty_result['status'] && 0 === $v11_nonempty->dbdelta_calls && $v11_nonempty_marker === $v11_nonempty->options_rows['free_library_source_boundary_schema']['option_value'], 'A nonempty v11 cleanup-request table must remain write-free repair work.' );

$v11_altered = source_boundary_migration_fake( true, 11 );
$v11_altered->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'initializing', 'no', 11 );
$v11_altered->add_extra_column( 'managed_blob_cleanup_requests' );
$v11_altered_marker = $v11_altered->options_rows['free_library_source_boundary_schema']['option_value'];
$v11_altered_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'repair_required' === $v11_altered_result['status'] && 0 === $v11_altered->dbdelta_calls && $v11_altered_marker === $v11_altered->options_rows['free_library_source_boundary_schema']['option_value'], 'An altered v11 cleanup-request table must remain write-free repair work.' );

$v11_extra = source_boundary_migration_fake( true, 11 );
$v11_extra->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'initializing', 'no', 11 );
$v11_extra->add_extra_table( 'blob_cleanup_unknown' );
$v11_extra_marker = $v11_extra->options_rows['free_library_source_boundary_schema']['option_value'];
$v11_extra_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'repair_required' === $v11_extra_result['status'] && 0 === $v11_extra->dbdelta_calls && $v11_extra_marker === $v11_extra->options_rows['free_library_source_boundary_schema']['option_value'], 'An extra v11 blob-family table must remain write-free repair work.' );

$v11_ready_drift = source_boundary_migration_fake( true, 10 );
$v11_ready_drift->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'ready', 'no', 11 );
$v11_ready_drift_marker = $v11_ready_drift->options_rows['free_library_source_boundary_schema']['option_value'];
$v11_ready_drift_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'repair_required' === $v11_ready_drift_result['status'] && 0 === $v11_ready_drift->dbdelta_calls && $v11_ready_drift_marker === $v11_ready_drift->options_rows['free_library_source_boundary_schema']['option_value'], 'A current v11 ready marker beside a missing cleanup-request table must remain write-free repair work.' );

// A v11 surface whose observation table drifted to another engine is repair
// work: the v12 predicate must not treat the missing evidence columns as a
// resumable upgrade and must leave the marker and every table untouched.
$v11_wrong_engine = source_boundary_migration_fake( true, 11 );
$v11_wrong_engine->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'ready', 'no', 11 );
$v11_wrong_engine_tables = Free_Library_Source_Boundary_Storage::table_names();
$v11_wrong_engine->engines[ $v11_wrong_engine_tables['source_objects'] ] = 'MyISAM';
$v11_wrong_engine_marker = $v11_wrong_engine->options_rows['free_library_source_boundary_schema']['option_value'];
$v11_wrong_engine_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'repair_required' === $v11_wrong_engine_result['status'] && 0 === $v11_wrong_engine->dbdelta_calls && $v11_wrong_engine_marker === $v11_wrong_engine->options_rows['free_library_source_boundary_schema']['option_value'], 'A v11 surface with a non-InnoDB observation table must stop write-free as repair work.' );

// ADR-0175 appends seven relations and two observation columns over a
// populated exact v11 surface. Its resumable v12 crash shape is the exact
// empty link-model suffix, never a populated one.
$v11_ready_populated = source_boundary_migration_fake( true, 11 );
$v11_ready_populated->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'ready', 'no', 11 );
$v11_ready_populated_tables = Free_Library_Source_Boundary_Storage::table_names();
$v11_ready_populated->table_row_counts[ $v11_ready_populated_tables['source_objects'] ] = 1;
$v11_ready_populated->table_row_counts[ $v11_ready_populated_tables['source_scan_sessions'] ] = 1;
$v11_ready_populated->table_row_counts[ $v11_ready_populated_tables['managed_blob_cleanup_requests'] ] = 1;
$v11_ready_populated_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'applied' === $v11_ready_populated_result['status'] && array( 'source_objects', 'source_scan_sessions', 'source_version_links', 'source_link_events', 'source_folders', 'source_proposals', 'source_proposal_objects', 'source_apply_reservations', 'source_ignores', 'source_object_analyses', 'catalogue_sources', 'source_lookups' ) === $v11_ready_populated_result['writes']['tables'] && 1 === $v11_ready_populated->table_row_counts[ $v11_ready_populated_tables['source_objects'] ] && 1 === $v11_ready_populated->table_row_counts[ $v11_ready_populated_tables['source_scan_sessions'] ] && 1 === $v11_ready_populated->table_row_counts[ $v11_ready_populated_tables['managed_blob_cleanup_requests'] ] && 14 === unserialize( $v11_ready_populated->options_rows['free_library_source_boundary_schema']['option_value'] )['schema_version'], 'A populated exact v11 predecessor must preserve observation and cleanup rows while adding the link-model columns and tables.' );
source_boundary_migration_assert( isset( $v11_ready_populated->columns[ $v11_ready_populated_tables['source_objects'] ]['provider_file_id'], $v11_ready_populated->columns[ $v11_ready_populated_tables['source_objects'] ]['local_identity'], $v11_ready_populated->columns[ $v11_ready_populated_tables['source_objects'] ]['sample_fingerprint'], $v11_ready_populated->columns[ $v11_ready_populated_tables['source_scan_sessions'] ]['active_source_id'] ), 'The v12 upgrade must add the three object evidence columns and the session active-source column.' );
$v11_ready_populated_session_indexes = array_map( static function ( $row ) { return (string) ( $row['Key_name'] ?? '' ); }, $v11_ready_populated->indexes[ $v11_ready_populated_tables['source_scan_sessions'] ] ?? array() );
$v11_ready_populated_object_indexes  = array_map( static function ( $row ) { return (string) ( $row['Key_name'] ?? '' ); }, $v11_ready_populated->indexes[ $v11_ready_populated_tables['source_objects'] ] ?? array() );
source_boundary_migration_assert( in_array( 'active_source', $v11_ready_populated_session_indexes, true ) && in_array( 'source_provider_file', $v11_ready_populated_object_indexes, true ) && in_array( 'source_local_identity', $v11_ready_populated_object_indexes, true ) && in_array( 'source_size_sample', $v11_ready_populated_object_indexes, true ), 'The v12 upgrade must add the observation indexes to both existing relations.' );

$v12_empty_resume = source_boundary_migration_fake( true, 12 );
$v12_empty_resume->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'initializing', 'no', 12 );
$v12_empty_resume_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'applied' === $v12_empty_resume_result['status'] && array( 'source_object_analyses', 'catalogue_sources', 'source_lookups' ) === $v12_empty_resume_result['writes']['tables'] && 'ready' === unserialize( $v12_empty_resume->options_rows['free_library_source_boundary_schema']['option_value'] )['status'], 'A complete empty v12 surface beneath an initializing marker must resume with only the v13 append.' );

// Schema 13 appends the object-analysis relation to a v12 installation and
// keeps the rows it already has.
$v12_ready_populated = source_boundary_migration_fake( true, 12 );
$v12_ready_populated->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'ready', 'no', 12 );
$v12_populated_tables = Free_Library_Source_Boundary_Storage::table_names();
$v12_ready_populated->table_row_counts[ $v12_populated_tables['source_objects'] ]       = 2;
$v12_ready_populated->table_row_counts[ $v12_populated_tables['source_version_links'] ] = 1;
source_boundary_migration_assert( 'upgrade_available' === Free_Library_Source_Boundary_Migration::preflight()['status'], 'A populated exact v12 ready predecessor must preflight as upgrade_available.' );
$v12_ready_populated_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'applied' === $v12_ready_populated_result['status'] && array( 'source_object_analyses', 'catalogue_sources', 'source_lookups' ) === $v12_ready_populated_result['writes']['tables'] && 3 === $v12_ready_populated->dbdelta_calls && 14 === unserialize( $v12_ready_populated->options_rows['free_library_source_boundary_schema']['option_value'] )['schema_version'] && 1 === $v12_ready_populated->table_row_counts[ $v12_populated_tables['source_version_links'] ], 'A v12 upgrade must append only the object-analysis table and keep existing rows.' );
source_boundary_migration_assert( 'verified' === Free_Library_Source_Boundary_Migration::verify()['status'], 'An upgraded v13 boundary must verify.' );

// Interrupted after the v13 DDL: promotion needs only the new table empty.
$v13_resume = source_boundary_migration_fake( true, 13 );
$v13_resume->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'initializing', 'no', 13 );
$v13_resume->table_row_counts[ Free_Library_Source_Boundary_Storage::table_names()['source_version_links'] ] = 1;
$v13_resume_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'applied' === $v13_resume_result['status'] && array( 'catalogue_sources', 'source_lookups' ) === $v13_resume_result['writes']['tables'], 'A complete v13 surface beneath an initializing marker must resume with only the v14 step.' );

$v13_nonempty = source_boundary_migration_fake( true, 13 );
$v13_nonempty->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'initializing', 'no', 13 );
$v13_nonempty->table_row_counts[ Free_Library_Source_Boundary_Storage::table_names()['source_object_analyses'] ] = 1;
$v13_nonempty_marker = $v13_nonempty->options_rows['free_library_source_boundary_schema']['option_value'];
$v13_nonempty_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'repair_required' === $v13_nonempty_result['status'] && 0 === $v13_nonempty->dbdelta_calls && $v13_nonempty_marker === $v13_nonempty->options_rows['free_library_source_boundary_schema']['option_value'], 'A nonempty analysis table beneath an initializing marker must remain write-free repair work.' );

// Schema 14 gives sources the lookup switch and adds the answers. A populated
// v13 installation reaches it by the same command and keeps its rows.
$v14_descriptor = Free_Library_Source_Boundary_Storage::schema_descriptor( 14 );
$v14_sql        = Free_Library_Source_Boundary_Storage::schema_sql( 14 );
source_boundary_migration_assert( 30 === count( $v14_descriptor['tables'] ) && 'source_lookups' === array_key_last( $v14_descriptor['tables'] ) && 'lookups' === array_key_last( $v14_descriptor['tables']['catalogue_sources']['columns'] ) && array_diff_key( $v13_descriptor['tables'], array( 'catalogue_sources' => 1 ) ) === array_diff_key( $v14_descriptor['tables'], array( 'catalogue_sources' => 1, 'source_lookups' => 1 ) ), 'Schema v14 must only add the switch and the answers.' );
source_boundary_migration_assert( false !== strpos( $v14_sql['catalogue_sources'], 'lookups TINYINT(1) UNSIGNED NOT NULL DEFAULT 0' ) && false !== strpos( $v14_sql['source_lookups'], 'UNIQUE KEY identifier (identifier_kind, identifier)' ) && array_diff_key( $v13_sql, array( 'catalogue_sources' => 1 ) ) === array_diff_key( $v14_sql, array( 'catalogue_sources' => 1, 'source_lookups' => 1 ) ), 'Schema v14 SQL must preserve every other declaration.' );
$v13_ready_populated = source_boundary_migration_fake( true, 13 );
$v13_ready_populated->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'ready', 'no', 13 );
$v13_ready_populated->table_row_counts[ $v12_populated_tables['source_objects'] ]         = 2;
$v13_ready_populated->table_row_counts[ $v12_populated_tables['source_object_analyses'] ] = 2;
source_boundary_migration_assert( 'upgrade_available' === Free_Library_Source_Boundary_Migration::preflight()['status'], 'A populated v13 predecessor must preflight as upgrade_available.' );
$v13_ready_populated_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'applied' === $v13_ready_populated_result['status'] && array( 'catalogue_sources', 'source_lookups' ) === $v13_ready_populated_result['writes']['tables'] && 14 === unserialize( $v13_ready_populated->options_rows['free_library_source_boundary_schema']['option_value'] )['schema_version'] && 'verified' === Free_Library_Source_Boundary_Migration::verify()['status'], 'A populated v13 installation must reach a verified v14.' );
$v14_silent = source_boundary_migration_fake( true, 13 );
$v14_silent->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'ready', 'no', 13 );
$v14_silent->dbdelta_skip_tables = array( $v12_populated_tables['source_lookups'] );
$v14_silent->table_row_counts[ $v12_populated_tables['source_object_analyses'] ] = 2;
$v14_silent_first                = Free_Library_Source_Boundary_Migration::apply( true );
$v14_silent->dbdelta_skip_tables = array();
$v14_silent_retry                = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'incomplete_retryable' === $v14_silent_first['status'] && 'applied' === $v14_silent_retry['status'], 'A silently failed answers-table CREATE must stay resumable.' );
$v13_premature_v14 = source_boundary_migration_fake( true, 14 );
$v13_premature_v14->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'ready', 'no', 13 );
$v13_premature_v14_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'repair_required' === $v13_premature_v14_result['status'] && 0 === $v13_premature_v14->dbdelta_calls, 'A v13 ready marker beside a premature answers table must remain write-free repair work.' );
$v14_nonempty = source_boundary_migration_fake( true, 14 );
$v14_nonempty->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'initializing', 'no', 14 );
$v14_nonempty->table_row_counts[ $v12_populated_tables['source_lookups'] ] = 1;
source_boundary_migration_assert( 'repair_required' === Free_Library_Source_Boundary_Migration::apply( true )['status'] && 0 === $v14_nonempty->dbdelta_calls, 'A nonempty answers table beneath an initializing marker must remain write-free repair work.' );

$v12_premature_v13 = source_boundary_migration_fake( true, 13 );
$v12_premature_v13->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'ready', 'no', 12 );
$v12_premature_v13_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'repair_required' === $v12_premature_v13_result['status'] && 0 === $v12_premature_v13->dbdelta_calls, 'A v12 ready marker beside a premature analysis table must remain write-free repair work.' );

$v13_silent = source_boundary_migration_fake( true, 12 );
$v13_silent->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'ready', 'no', 12 );
$v13_silent->dbdelta_skip_tables = array( Free_Library_Source_Boundary_Storage::table_names()['source_object_analyses'] );
$v13_silent_first                = Free_Library_Source_Boundary_Migration::apply( true );
$v13_silent->dbdelta_skip_tables = array();
$v13_silent_retry                = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'incomplete_retryable' === $v13_silent_first['status'] && 'applied' === $v13_silent_retry['status'], 'A silently failed analysis-table CREATE must stay resumable.' );

$v11_premature_v12 = source_boundary_migration_fake( true, 12 );
$v11_premature_v12->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'ready', 'no', 11 );
$v11_premature_v12_marker = $v11_premature_v12->options_rows['free_library_source_boundary_schema']['option_value'];
$v11_premature_v12_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'repair_required' === $v11_premature_v12_result['status'] && 0 === $v11_premature_v12->dbdelta_calls && $v11_premature_v12_marker === $v11_premature_v12->options_rows['free_library_source_boundary_schema']['option_value'], 'A v11 ready marker beside premature v12 tables must remain write-free repair work.' );

$v12_nonempty_link = source_boundary_migration_fake( true, 11 );
$v12_nonempty_link->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'initializing', 'no', 12 );
$v12_nonempty_link->install_schema( 12 );
$v12_nonempty_link_tables = Free_Library_Source_Boundary_Storage::table_names();
$v12_nonempty_link->table_row_counts[ $v12_nonempty_link_tables['source_version_links'] ] = 1;
$v12_nonempty_link_marker = $v12_nonempty_link->options_rows['free_library_source_boundary_schema']['option_value'];
$v12_nonempty_link_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'repair_required' === $v12_nonempty_link_result['status'] && 0 === $v12_nonempty_link->dbdelta_calls && $v12_nonempty_link_marker === $v12_nonempty_link->options_rows['free_library_source_boundary_schema']['option_value'], 'A nonempty v12 link table must remain write-free repair work.' );

$v12_ready_drift = source_boundary_migration_fake( true, 11 );
$v12_ready_drift->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'ready', 'no', 12 );
$v12_ready_drift_marker = $v12_ready_drift->options_rows['free_library_source_boundary_schema']['option_value'];
$v12_ready_drift_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'repair_required' === $v12_ready_drift_result['status'] && 0 === $v12_ready_drift->dbdelta_calls && $v12_ready_drift_marker === $v12_ready_drift->options_rows['free_library_source_boundary_schema']['option_value'], 'A current v12 ready marker beside a missing link-model table must remain write-free repair work.' );

// A populated historical predecessor restored from the current surface keeps
// the v12 evidence columns and indexes on the two changed relations. Preflight
// must still recognise each supported checkpoint, and apply must finish it.
foreach ( array( 4, 5, 8 ) as $restored_version ) {
    $restored      = source_boundary_migration_fake( true, 12 );
    $restored_keys = Free_Library_Source_Boundary_Storage::table_names();
    $restored_v    = Free_Library_Source_Boundary_Storage::schema_descriptor( $restored_version );
    foreach ( array_diff( array_keys( $restored_keys ), array_keys( $restored_v['tables'] ) ) as $later_logical ) {
        $restored->remove_table( $later_logical );
    }
    $restored->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'ready', 'no', $restored_version );
    $restored->table_row_counts[ $restored_keys['source_objects'] ]       = 1;
    $restored->table_row_counts[ $restored_keys['source_scan_sessions'] ] = 1;
    source_boundary_migration_assert( 'upgrade_available' === Free_Library_Source_Boundary_Migration::preflight()['status'], "A populated exact v{$restored_version} ready predecessor must preflight as upgrade_available." );
    $restored_result = Free_Library_Source_Boundary_Migration::apply( true );
    source_boundary_migration_assert( 'applied' === $restored_result['status'] && 'ready' === unserialize( $restored->options_rows['free_library_source_boundary_schema']['option_value'] )['status'] && 14 === unserialize( $restored->options_rows['free_library_source_boundary_schema']['option_value'] )['schema_version'] && 'ready' === Free_Library_Source_Boundary_Storage::inspect()['schema_state'], "A populated exact v{$restored_version} ready predecessor must upgrade to the complete v12 boundary." );
}

// A retained v12 addition is known to a historical descriptor only by name, so
// its definition must match the current descriptor: a malformed one is repair
// work, reported before any marker change or DDL.
$malformed      = source_boundary_migration_fake( true, 12 );
$malformed_keys = Free_Library_Source_Boundary_Storage::table_names();
foreach ( array_diff( array_keys( $malformed_keys ), array_keys( Free_Library_Source_Boundary_Storage::schema_descriptor( 8 )['tables'] ) ) as $later_logical ) {
    $malformed->remove_table( $later_logical );
}
$malformed->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'ready', 'no', 8 );
$malformed->table_row_counts[ $malformed_keys['source_objects'] ] = 1;
$malformed->columns[ $malformed_keys['source_objects'] ]['provider_file_id']['Type'] = 'varchar(190)';
$malformed_marker = $malformed->options_rows['free_library_source_boundary_schema']['option_value'];
source_boundary_migration_assert( 'upgrade_available' !== Free_Library_Source_Boundary_Migration::preflight()['status'], 'A v8 predecessor with a malformed retained v12 column must not preflight as upgrade_available.' );
$malformed_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'applied' !== $malformed_result['status'] && 0 === $malformed->dbdelta_calls && $malformed_marker === $malformed->options_rows['free_library_source_boundary_schema']['option_value'], 'A v8 predecessor with a malformed retained v12 column must stay write-free.' );

// dbDelta reports a failed CREATE without throwing. The v12 pass must stop at
// the first table that does not read back, leaving an ordered prefix that the
// next attempt resumes.
$silent = source_boundary_migration_fake( true, 11 );
$silent->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'ready', 'no', 11 );
$silent_keys                 = Free_Library_Source_Boundary_Storage::table_names();
$silent->dbdelta_skip_tables = array( $silent_keys['source_version_links'] );
$silent_first                = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'incomplete_retryable' === $silent_first['status'] && ! isset( $silent->tables[ $silent_keys['source_link_events'] ] ) && ! isset( $silent->tables[ $silent_keys['source_ignores'] ] ), 'A silently failed link-table CREATE must stop the v12 pass before any later table.' );
source_boundary_migration_assert( 'ready' === ( $silent_first['table_report']['source_objects']['state'] ?? null ) && 'missing' === ( $silent_first['table_report']['source_version_links']['state'] ?? null ), 'A v12 pass that stops early must report the schema it left, not the one it started from.' );
$silent->dbdelta_skip_tables = array();
$silent_retry                = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'applied' === $silent_retry['status'] && 14 === unserialize( $silent->options_rows['free_library_source_boundary_schema']['option_value'] )['schema_version'] && 'ready' === unserialize( $silent->options_rows['free_library_source_boundary_schema']['option_value'] )['status'], 'The interrupted v12 pass must resume to a ready v12 boundary.' );

// An exception from a later statement must not hide what the pass already
// built: the report shows the schema as it stands.
$thrown = source_boundary_migration_fake( true, 11 );
$thrown->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'ready', 'no', 11 );
$thrown->dbdelta_throw_on_call = 2;
$thrown_result                 = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'incomplete_retryable' === $thrown_result['status'] && 'ready' === ( $thrown_result['table_report']['source_objects']['state'] ?? null ), 'A v12 pass interrupted by an exception must report the tables it already changed as ready.' );

// The same holds for a fresh install: a silently failed CREATE stops it at an
// ordered prefix, the report shows that prefix, and a retry completes it.
$fresh      = source_boundary_migration_fake();
$fresh_keys = Free_Library_Source_Boundary_Storage::table_names();
$fresh->dbdelta_skip_tables = array( $fresh_keys['source_link_events'] );
$fresh_first                = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'incomplete_retryable' === $fresh_first['status'] && ! isset( $fresh->tables[ $fresh_keys['source_folders'] ], $fresh->tables[ $fresh_keys['source_ignores'] ] ) && 'ready' === ( $fresh_first['table_report']['source_version_links']['state'] ?? null ) && 'missing' === ( $fresh_first['table_report']['source_link_events']['state'] ?? null ), 'A fresh install must stop at the first table that does not read back and report the prefix it left.' );
$fresh->dbdelta_skip_tables = array();
$fresh_retry                = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'applied' === $fresh_retry['status'] && 'ready' === unserialize( $fresh->options_rows['free_library_source_boundary_schema']['option_value'] )['status'], 'An interrupted fresh install must resume to a ready v12 boundary.' );

foreach ( array(
    'malformed' => array( 'option_value' => serialize( array( 'schema_version' => 1 ) ), 'autoload' => 'no' ),
    'autoloaded' => array( 'option_value' => source_boundary_migration_ready_marker()['option_value'], 'autoload' => 'yes' ),
) as $label => $marker ) {
    $db = source_boundary_migration_fake();
    $db->options_rows['free_library_source_boundary_schema'] = $marker;
    $result = Free_Library_Source_Boundary_Migration::apply( true );
    source_boundary_migration_assert( 'unavailable' === $result['status'] && 0 === $db->dbdelta_calls, "{$label} marker must block DDL." );
}
$busy = source_boundary_migration_fake();
$busy->lock_result = '0';
$busy_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'lock_busy' === $busy_result['status'] && 0 === $busy->writes && 0 === $busy->dbdelta_calls && 0 === count( $busy->options_rows ), 'A busy advisory lock must be inert.' );
$uncertain = source_boundary_migration_fake();
$uncertain->database_error = true;
source_boundary_migration_assert( 'unavailable' === Free_Library_Source_Boundary_Migration::preflight()['status'], 'Database uncertainty must be unavailable, never not_applied.' );

// Failed DDL/post-read leaves initializing retry state and always releases.
$failed = source_boundary_migration_fake();
$failed->dbdelta_failure = true;
$failed_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'incomplete_retryable' === $failed_result['status'], 'DDL failure must remain retryable.' );
source_boundary_migration_assert( 'initializing' === unserialize( $failed->options_rows['free_library_source_boundary_schema']['option_value'] )['status'], 'DDL failure must retain initializing marker.' );
source_boundary_migration_assert( 'release_lock' === end( $failed->events ), 'DDL failure must still release its advisory lock.' );
$partial = source_boundary_migration_fake();
$partial->dbdelta_partial = true;
$partial_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'incomplete_retryable' === $partial_result['status'] && 'initializing' === unserialize( $partial->options_rows['free_library_source_boundary_schema']['option_value'] )['status'], 'Post-DDL schema uncertainty must not promote the marker.' );

// Mutation results are never trusted without raw readback. A write that took
// effect before a transport error is accepted only through its exact
// postcondition; a true no-op CAS remains retryable.
$ambiguous = source_boundary_migration_fake();
$ambiguous->query_failure_after_write = true;
$ambiguous_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'applied' === $ambiguous_result['status'] && true === $ambiguous_result['verified'], 'Exact raw readback must resolve an ambiguous successful marker mutation.' );
$cas_noop = source_boundary_migration_fake( true );
$cas_noop->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'initializing' );
$cas_noop->cas_noop = true;
$cas_noop_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'incomplete_retryable' === $cas_noop_result['status'] && false === $cas_noop_result['verified'], 'A marker CAS with no exact ready readback must remain retryable.' );

// Apply must decide from the post-lock read, not stale state observed before
// lock acquisition.
$post_lock_drift = source_boundary_migration_fake( true );
$post_lock_drift->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker();
$post_lock_drift->on_lock = static function ( $db ) { $db->remove_table( 'managed_blobs' ); };
$post_lock_result = Free_Library_Source_Boundary_Migration::apply( true );
source_boundary_migration_assert( 'repair_required' === $post_lock_result['status'] && 0 === $post_lock_drift->dbdelta_calls && 'ready' === unserialize( $post_lock_drift->options_rows['free_library_source_boundary_schema']['option_value'] )['status'], 'Post-lock ready-marker drift must be reread and refused without mutation.' );

// A worker's stores verify before every operation: the full inspection is reused, the marker is not.
$worker = source_boundary_migration_fake( true, 14 );
$worker->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker();
$worker_first = Free_Library_Source_Boundary_Migration::verify_for_worker();
source_boundary_migration_assert( true === $worker_first['verified'] && count( $worker->queries ) > 1, 'A worker first verifies the whole schema.' );
$worker_queries = count( $worker->queries );
source_boundary_migration_assert( $worker_first === Free_Library_Source_Boundary_Migration::verify_for_worker() && $worker_queries + 1 === count( $worker->queries ), 'A worker then reads only the marker.' );
$worker->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker( 'initializing' );
source_boundary_migration_assert( false === Free_Library_Source_Boundary_Migration::verify_for_worker()['verified'], 'A migration that begins during a run is noticed at once.' );
$worker->options_rows['free_library_source_boundary_schema'] = source_boundary_migration_ready_marker();
Free_Library_Source_Boundary_Migration::verify_for_worker();
$worker_queries = count( $worker->queries );
$worker->prefix = 'wp_other_';
Free_Library_Source_Boundary_Migration::verify_for_worker();
source_boundary_migration_assert( $worker_queries + 1 < count( $worker->queries ), 'Another site of the network is verified for itself.' );

// Prefixes have distinct bounded lock names while reports remain topology-free.
$lock_method = new ReflectionMethod( 'Free_Library_Source_Boundary_Migration', 'lock_name' );
$prefix_a = source_boundary_migration_fake();
$prefix_a->prefix = 'wp_a_';
$name_a = $lock_method->invoke( null );
$prefix_b = source_boundary_migration_fake();
$prefix_b->prefix = 'wp_b_';
$name_b = $lock_method->invoke( null );
source_boundary_migration_assert( $name_a !== $name_b && 64 >= strlen( $name_a ) && 64 >= strlen( $name_b ) && 1 === preg_match( '/^free_library_source_boundary_v1_[a-f0-9]{32}$/', $name_a ) && 1 === preg_match( '/^free_library_source_boundary_v1_[a-f0-9]{32}$/', $name_b ), 'Advisory locks must be distinct bounded per-site names.' );
$report_json = json_encode( $fresh_apply );
source_boundary_migration_assert( false !== $report_json && false === strpos( $report_json, 'wp_' ), 'Reports must not expose database topology.' );

// Source characterization and package assertions keep this slice passive.
$root = dirname( __DIR__ );
foreach ( array( 'free-library/includes/class-free-library-database.php', 'free-library/includes/core/class-free-library-migration.php', 'free-library/free-library.php' ) as $legacy_path ) {
    $legacy_source = file_get_contents( $root . '/' . $legacy_path );
    source_boundary_migration_assert( false === strpos( $legacy_source, 'free_library_source_boundary_schema' ) && false === strpos( $legacy_source, 'Free_Library_Source_Boundary_Migration::' ), "{$legacy_path} must not invoke source-boundary persistence." );
}
$cli_source = file_get_contents( $root . '/free-library/includes/class-free-library-cli.php' );
source_boundary_migration_assert( false !== strpos( $cli_source, '@subcommand source-schema' ) && false !== strpos( $cli_source, 'source_schema' ), 'The source-schema CLI contract must be source-visible.' );
source_boundary_migration_assert( false !== strpos( $cli_source, "'not_applied', 'upgrade_available', 'repair_required', 'ready'" ), 'Inspectable source-schema preflight states must exit successfully.' );
source_boundary_migration_assert( false !== strpos( $cli_source, "array( 'applied', 'already_ready' )" ) && false !== strpos( $cli_source, "array( 'verified' )" ), 'Source-schema apply and verify must retain their exact success-state gates.' );
foreach ( array( 'class-free-library-source-boundary-storage.php', 'class-free-library-source-boundary-migration.php', 'class-free-library-source-canonical-json.php', 'interface-free-library-source-configuration-handler.php', 'class-free-library-local-mount-configuration-handler.php', 'class-free-library-local-mount-allowlist.php', 'class-free-library-local-mount-source.php', 'class-free-library-source-configuration-handler-registry.php', 'class-free-library-source-configuration-store.php', 'interface-free-library-source-secret-key-provider.php', 'class-free-library-source-secret-crypto.php', 'class-free-library-source-secret-store.php', 'class-free-library-source-registry.php', 'class-free-library-catalogue-asset-binding-contract.php', 'class-free-library-catalogue-asset-resolver.php' ) as $package_entry ) {
    $archive_source = file_get_contents( $root . '/scripts/build-release-archive.sh' );
    source_boundary_migration_assert( false !== strpos( $archive_source, $package_entry ), "Package builder must include {$package_entry}." );
}

fwrite( STDOUT, "Source-boundary migration regression tests passed.\n" );

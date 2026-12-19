<?php

declare(strict_types=1);

/**
 * Focused contract for the rich type seed ownership boundary.
 *
 * The fixture deliberately models MySQL's string representation for TINYINT
 * values in reads while keeping the term rows in memory, so this test proves
 * both semantic no-op behaviour and write ownership without requiring a live
 * WordPress database.
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );

class Default_Type_Seed_Test_Error {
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

class WP_Error extends Default_Type_Seed_Test_Error {}

function is_wp_error( $value ) {
    return $value instanceof WP_Error;
}

function current_time( $type ) {
    return '2026-08-24 12:00:00';
}

function free_library_normalize_language_code( $value, $fallback = 'und' ) {
    $value = strtolower( trim( (string) $value ) );
    return '' === $value ? $fallback : $value;
}

function dbDelta( $sql ) {
    $GLOBALS['default_type_seed_dbdelta']++;
}

class Default_Type_Seed_Test_Database_Service {
    private static $instance;

    public static function instance() {
        return self::$instance ?: ( self::$instance = new self() );
    }

    public function create_tables() {
        return true;
    }

    public function get_table_name( $name ) {
        return 'content_languages' === $name ? 'wp_iarf_content_languages' : 'wp_free_library_' . $name;
    }
}

class Free_Library_Database extends Default_Type_Seed_Test_Database_Service {}

final class Default_Type_Seed_Test_DB {
    public $prefix = 'wp_';
    public $last_error = '';
    public $rows = array();
    public $duplicate_rows = array();
    public $events = array();
    public $fail_read_slug = null;
    public $concurrent_update_slug = null;
    public $concurrent_rename_slug = null;
    public $zero_update_slug = null;
    private $next_term_id = 100;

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

    public function get_row( $sql, $output = null ) {
        $this->last_error = '';
        $this->events[] = array( 'get_row', $sql );
        if ( preg_match( '/term_id = ([0-9]+)/', $sql, $matches ) ) {
            $term_id = (string) $matches[1];
            foreach ( array_merge( array_values( $this->rows ), $this->all_duplicate_rows() ) as $row ) {
                if ( (string) ( $row['term_id'] ?? '' ) === $term_id ) return $row;
            }
            return null;
        }
        $slug = $this->slug_from_sql( $sql );
        if ( null !== $this->fail_read_slug && $slug === $this->fail_read_slug ) {
            $this->last_error = 'fixture read failure';
            return null;
        }
        if ( ! $slug || ! isset( $this->rows[ $slug ] ) ) return null;
        $row = $this->rows[ $slug ];
        return 'type' === ( $row['taxonomy'] ?? null ) && $slug === ( $row['slug'] ?? null ) ? $row : null;
    }

    public function get_var( $sql ) {
        $this->last_error = '';
        $this->events[] = array( 'get_var', $sql );
        if ( false !== strpos( $sql, 'SHOW TABLES LIKE' ) ) {
            return false !== strpos( $sql, 'iarf_content_languages' ) ? 'wp_iarf_content_languages' : null;
        }
        $slug = $this->slug_from_sql( $sql );
        return $slug && isset( $this->rows[ $slug ] ) ? ( $this->rows[ $slug ]['term_id'] ?? null ) : null;
    }

    public function get_results( $sql, $output = null ) {
        $this->last_error = '';
        $this->events[] = array( 'get_results', $sql );
        $slug = $this->slug_from_sql( $sql );
        if ( $slug ) {
            if ( null !== $this->fail_read_slug && $slug === $this->fail_read_slug ) {
                $this->last_error = 'fixture read failure';
                return null;
            }
            $matches = array();
            if ( isset( $this->rows[ $slug ] ) ) {
                $row = $this->rows[ $slug ];
                if ( 'type' === ( $row['taxonomy'] ?? null ) && $slug === ( $row['slug'] ?? null ) ) $matches[] = $row;
            }
            foreach ( $this->duplicate_rows[ $slug ] ?? array() as $row ) {
                if ( 'type' === ( $row['taxonomy'] ?? null ) && $slug === ( $row['slug'] ?? null ) ) $matches[] = $row;
            }
            return array_slice( $matches, 0, 2 );
        }
        return array();
    }

    public function query( $sql ) {
        $this->last_error = '';
        $this->events[] = array( 'query', $sql );
        return 1;
    }

    public function insert( $table, $data, $formats = null ) {
        $this->last_error = '';
        $this->events[] = array( 'insert', $table, $data );
        if ( false !== strpos( $table, 'free_library_terms' ) && 'type' === ( $data['taxonomy'] ?? null ) ) {
            $data['term_id'] = $this->next_term_id++;
            $this->rows[ $data['slug'] ] = $data;
        }
        return 1;
    }

    public function update( $table, $data, $where, $formats = null, $where_formats = null ) {
        $this->last_error = '';
        $this->events[] = array( 'update', $table, $data, $where );
        foreach ( $this->rows as $slug => $row ) {
            if ( (string) ( $row['term_id'] ?? '' ) === (string) ( $where['term_id'] ?? '' ) ) {
                if ( $slug === $this->concurrent_update_slug ) {
                    $this->rows[ $slug ]['name'] = 'Concurrent operator ' . $slug;
                    $this->concurrent_update_slug = null;
                    $row = $this->rows[ $slug ];
                }
                if ( $slug === $this->concurrent_rename_slug ) {
                    $this->rows[ $slug ]['slug'] = 'operator-' . $slug;
                    $this->concurrent_rename_slug = null;
                    $row = $this->rows[ $slug ];
                }
                if ( $slug === $this->zero_update_slug ) return 0;
                foreach ( $where as $field => $expected ) {
                    $actual = $row[ $field ] ?? null;
                    if ( in_array( $field, array( 'term_id', 'is_subsidiary', 'show_in_catalogue' ), true ) ) {
                        if ( (string) $actual !== (string) $expected ) continue 2;
                    } elseif ( $actual !== $expected ) {
                        continue 2;
                    }
                }
                $this->rows[ $slug ] = array_merge( $row, $data );
                return 1;
            }
        }
        return 0;
    }

    private function slug_from_sql( $sql ) {
        if ( preg_match( "/slug = '([^']+)'/", $sql, $matches ) ) return stripslashes( $matches[1] );
        return null;
    }

    private function all_duplicate_rows() {
        $rows = array();
        foreach ( $this->duplicate_rows as $duplicates ) $rows = array_merge( $rows, $duplicates );
        return $rows;
    }
}

function default_type_seed_assert( $condition, $message ) {
    if ( ! $condition ) {
        fwrite( STDERR, "FAIL: {$message}\n" );
        exit( 1 );
    }
}

function default_type_seed_reset( array $rows = array() ) {
    global $wpdb;
    $wpdb = new Default_Type_Seed_Test_DB();
    $wpdb->rows = $rows;
    $GLOBALS['default_type_seed_dbdelta'] = 0;
}

function default_type_seed_write_events() {
    global $wpdb;
    return array_values( array_filter( $wpdb->events, static function( $event ) {
        return in_array( $event[0], array( 'insert', 'update' ), true ) && false !== strpos( $event[1], 'free_library_terms' );
    } ) );
}

function default_type_seed_baseline_rows( array $definitions ) {
    $rows = array();
    $term_id = 1;
    foreach ( $definitions as $slug => $definition ) {
        $rows[ $slug ] = array(
            'term_id' => $term_id++,
            'taxonomy' => 'type',
            'slug' => $slug,
            'name' => $definition['name'],
            'logical_archetype' => 'singular',
            'media_type' => $definition['media_type'],
            'allowed_formats' => $definition['formats'],
            'type_config' => null,
            'is_subsidiary' => $definition['is_subsidiary'],
            'show_in_catalogue' => $definition['show_in_catalogue'],
            'allowed_roles' => 'operator-owned-' . $slug,
        );
    }
    return $rows;
}

function default_type_seed_canonical_rows( array $rows ) {
    foreach ( $rows as $slug => &$row ) $row['allowed_roles'] = 'operator-owned-' . $slug;
    unset( $row );
    return $rows;
}

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-migration.php';

$database_source = file_get_contents( dirname( __DIR__ ) . '/free-library/includes/class-free-library-database.php' );
$database_definitions = array(
    'book' => array( 'name' => 'Book', 'media_type' => 'document', 'formats' => 'pdf,epub', 'is_subsidiary' => 0, 'show_in_catalogue' => 1 ),
    'article' => array( 'name' => 'Article', 'media_type' => 'document', 'formats' => 'pdf', 'is_subsidiary' => 0, 'show_in_catalogue' => 1 ),
    'course' => array( 'name' => 'Course', 'media_type' => 'document', 'formats' => '', 'is_subsidiary' => 0, 'show_in_catalogue' => 1 ),
    'session' => array( 'name' => 'Session', 'media_type' => 'document', 'formats' => '', 'is_subsidiary' => 1, 'show_in_catalogue' => 0 ),
    'periodical' => array( 'name' => 'Periodical', 'media_type' => 'document', 'formats' => '', 'is_subsidiary' => 0, 'show_in_catalogue' => 1 ),
    'periodical-issue' => array( 'name' => 'Periodical Issue', 'media_type' => 'document', 'formats' => 'pdf', 'is_subsidiary' => 0, 'show_in_catalogue' => 1 ),
    'video' => array( 'name' => 'Video', 'media_type' => 'video', 'formats' => 'mp4,mov,avi,mkv,webm', 'is_subsidiary' => 0, 'show_in_catalogue' => 1 ),
    'event-recording' => array( 'name' => 'Event recording', 'media_type' => 'video', 'formats' => 'mp4,mov,avi,mkv,webm', 'is_subsidiary' => 0, 'show_in_catalogue' => 1 ),
    'handout' => array( 'name' => 'Handout', 'media_type' => 'document', 'formats' => 'pdf', 'is_subsidiary' => 1, 'show_in_catalogue' => 0 ),
    'transcript' => array( 'name' => 'Transcript', 'media_type' => 'document', 'formats' => 'pdf,txt,docx', 'is_subsidiary' => 0, 'show_in_catalogue' => 1 ),
    'occurrence' => array( 'name' => 'Occurrence', 'media_type' => 'document', 'formats' => '', 'is_subsidiary' => 1, 'show_in_catalogue' => 0 ),
);

default_type_seed_assert( 11 === count( $database_definitions ), 'The regression must cover all eleven rich/database-overlap slugs.' );
foreach ( $database_definitions as $definition ) {
	$pattern = '/(?:\[|array\s*\()\s*\'name\'\s*=>\s*' . preg_quote( "'" . $definition['name'] . "'", '/' ) . '\s*,\s*\'media_type\'\s*=>\s*' . preg_quote( "'" . $definition['media_type'] . "'", '/' ) . '\s*,\s*\'formats\'\s*=>\s*' . preg_quote( "'" . $definition['formats'] . "'", '/' ) . '/';
	default_type_seed_assert( 1 === preg_match( $pattern, $database_source ), 'Database::insert_default_terms must retain each tested baseline definition.' );
}

// The default direct seed is fully inert, including missing rows and a custom
// row.  It must not even query the terms table.
default_type_seed_reset( array( 'book' => array( 'term_id' => 4, 'name' => 'Custom Book' ) ) );
$before = $wpdb->rows;
default_type_seed_assert( true === Free_Library_Migration::seed_default_types(), 'Default seed mode should succeed without touching terms.' );
default_type_seed_assert( array() === $wpdb->events && $before === $wpdb->rows, 'Preserve mode must perform no term reads or writes.' );

// A fresh initialize-missing run inserts every rich seed.
default_type_seed_reset();
default_type_seed_assert( true === Free_Library_Migration::seed_default_types( Free_Library_Migration::SEED_MODE_INITIALIZE_MISSING ), 'Initialize-missing should complete for an empty terms table.' );
default_type_seed_assert( 11 === count( default_type_seed_write_events() ), 'Initialize-missing should insert exactly eleven rich rows.' );
$canonical_rows = $wpdb->rows;
default_type_seed_assert( 11 === count( $canonical_rows ), 'Initialize-missing should materialize every rich seed slug.' );

// The exact old Database baseline is eligible for enrichment, and all eleven
// definitions must be upgraded to their current rich values.
default_type_seed_reset( default_type_seed_baseline_rows( $database_definitions ) );
default_type_seed_assert( true === Free_Library_Migration::seed_default_types( Free_Library_Migration::SEED_MODE_INITIALIZE_MISSING ), 'Baseline rows should be eligible for rich enrichment.' );
$writes = default_type_seed_write_events();
default_type_seed_assert( 11 === count( $writes ), 'Every exact baseline row should be enriched exactly once.' );
foreach ( $writes as $write ) {
    default_type_seed_assert( 'update' === $write[0] && 10 === count( $write[3] ), 'Baseline enrichment must use term ID, taxonomy, slug, and all seven exact managed fields as its write condition.' );
    default_type_seed_assert( ! array_key_exists( 'allowed_roles', $write[2] ) && ! array_key_exists( 'allowed_roles', $write[3] ), 'Baseline enrichment must neither write nor claim ownership of allowed_roles.' );
}
foreach ( $canonical_rows as $slug => $expected ) {
    foreach ( array( 'name', 'logical_archetype', 'media_type', 'allowed_formats', 'type_config', 'is_subsidiary', 'show_in_catalogue' ) as $field ) {
        default_type_seed_assert( $expected[ $field ] === $wpdb->rows[ $slug ][ $field ], "Baseline enrichment must produce the rich {$field} value for {$slug}." );
    }
}

// Existing canonical rows are a semantic no-op, despite MySQL returning
// TINYINT values as strings.
$canonical_rows_as_mysql = default_type_seed_canonical_rows( $canonical_rows );
foreach ( $canonical_rows_as_mysql as &$row ) {
    $row['is_subsidiary'] = (string) $row['is_subsidiary'];
    $row['show_in_catalogue'] = (string) $row['show_in_catalogue'];
}
unset( $row );
default_type_seed_reset( $canonical_rows_as_mysql );
default_type_seed_assert( true === Free_Library_Migration::seed_default_types( Free_Library_Migration::SEED_MODE_INITIALIZE_MISSING ), 'Canonical rows should be accepted without writes.' );
default_type_seed_assert( array() === default_type_seed_write_events(), 'Canonical rich rows must be a no-op.' );

// Each managed field is independently user-customizable and therefore blocks
// enrichment; JSON and booleans are covered explicitly.
$customizations = array(
    'name' => 'Operator Book',
    'logical_archetype' => 'custom-archetype',
    'media_type' => 'audio',
    'allowed_formats' => 'custom-format',
    'type_config' => '{"custom":true}',
    'is_subsidiary' => 1,
    'show_in_catalogue' => 0,
);
foreach ( $customizations as $field => $value ) {
    $rows = default_type_seed_canonical_rows( $canonical_rows );
    $rows['book'][ $field ] = $value;
    default_type_seed_reset( $rows );
    default_type_seed_assert( true === Free_Library_Migration::seed_default_types( Free_Library_Migration::SEED_MODE_INITIALIZE_MISSING ), "A custom {$field} must not fail initialization." );
    default_type_seed_assert( array() === default_type_seed_write_events(), "A custom {$field} must be preserved without writes." );
    default_type_seed_assert( $value === $wpdb->rows['book'][ $field ], "A custom {$field} value must remain unchanged." );
}

// Missing managed fields are malformed/partial ownership evidence and are
// preserved rather than treated as an old Database baseline.
$partial_rows = default_type_seed_canonical_rows( $canonical_rows );
$partial_rows['article'] = array( 'term_id' => 42, 'taxonomy' => 'type', 'slug' => 'article', 'name' => 'Partial Article', 'allowed_roles' => 'operator-owned-article' );
default_type_seed_reset( $partial_rows );
default_type_seed_assert( true === Free_Library_Migration::seed_default_types( Free_Library_Migration::SEED_MODE_INITIALIZE_MISSING ), 'Partial rows should be preserved without failing initialization.' );
default_type_seed_assert( array() === default_type_seed_write_events(), 'Partial rows must not be enriched.' );
default_type_seed_assert( 'Partial Article' === $wpdb->rows['article']['name'], 'Partial rows must retain their user-owned values.' );

// Exact-preimage enrichment is stale-safe: a concurrent operator edit wins
// instead of being overwritten, while the remaining untouched rows initialize.
$concurrent_rows = default_type_seed_baseline_rows( $database_definitions );
default_type_seed_reset( $concurrent_rows );
$wpdb->concurrent_update_slug = 'book';
default_type_seed_assert( true === Free_Library_Migration::seed_default_types( Free_Library_Migration::SEED_MODE_INITIALIZE_MISSING ), 'Concurrent customization must not fail the remaining initialization.' );
default_type_seed_assert( 'Concurrent operator book' === $wpdb->rows['book']['name'], 'A concurrent operator edit must win the exact-preimage update condition.' );
default_type_seed_assert( $canonical_rows['article']['type_config'] === $wpdb->rows['article']['type_config'], 'A concurrent edit to one row must not block other exact baseline enrichments.' );

// Identity is part of the stale-safe preimage too. A concurrent rename must
// not be mistaken for the canonical slug row or receive rich-field writes.
$renamed_rows = default_type_seed_baseline_rows( $database_definitions );
default_type_seed_reset( $renamed_rows );
$wpdb->concurrent_rename_slug = 'book';
$renamed_update = Free_Library_Migration::seed_default_types( Free_Library_Migration::SEED_MODE_INITIALIZE_MISSING );
default_type_seed_assert( is_wp_error( $renamed_update ), 'A concurrent canonical-slug rename must keep bootstrap retryable.' );
default_type_seed_assert( 'operator-book' === $wpdb->rows['book']['slug'], 'A concurrent slug rename must not be overwritten.' );
default_type_seed_assert( null === $wpdb->rows['book']['type_config'], 'A renamed baseline row must not receive the rich configuration.' );

// The schema intends taxonomy+slug uniqueness, but legacy/failed-DDL
// uncertainty must not let LIMIT 1 silently choose an owner from duplicates.
$duplicate_rows = default_type_seed_baseline_rows( $database_definitions );
default_type_seed_reset( $duplicate_rows );
$duplicate_book = $duplicate_rows['book'];
$duplicate_book['term_id'] = 999;
$wpdb->duplicate_rows['book'] = array( $duplicate_book );
$duplicate_result = Free_Library_Migration::seed_default_types( Free_Library_Migration::SEED_MODE_INITIALIZE_MISSING );
default_type_seed_assert( is_wp_error( $duplicate_result ), 'Duplicate taxonomy/slug ownership must fail before initialization writes.' );
default_type_seed_assert( array() === default_type_seed_write_events(), 'Duplicate taxonomy/slug ownership must be detected during the all-row preflight.' );

// A zero-row exact-preimage update that still reads as the old baseline is an
// ambiguous write failure, not a successful bootstrap claim.
$unchanged_rows = default_type_seed_baseline_rows( $database_definitions );
default_type_seed_reset( $unchanged_rows );
$wpdb->zero_update_slug = 'book';
$zero_update = Free_Library_Migration::seed_default_types( Free_Library_Migration::SEED_MODE_INITIALIZE_MISSING );
default_type_seed_assert( is_wp_error( $zero_update ) && 'free_library_migration_default_types_failed' === $zero_update->get_error_code(), 'An unchanged zero-row baseline update must fail with the bounded seed error.' );

// Read uncertainty is discovered during preflight, before any insert/update.
default_type_seed_reset();
$wpdb->fail_read_slug = 'course';
$read_failure = Free_Library_Migration::seed_default_types( Free_Library_Migration::SEED_MODE_INITIALIZE_MISSING );
default_type_seed_assert( is_wp_error( $read_failure ), 'A database read error must fail initialization.' );
default_type_seed_assert( 'free_library_migration_default_types_failed' === $read_failure->get_error_code(), 'Read uncertainty must use a bounded seed-stage error.' );
default_type_seed_assert( array() === default_type_seed_write_events(), 'Read uncertainty must not permit partial writes.' );

// Explicit legacy overwrite retains the old update-or-insert behaviour but
// never includes the separately owned allowed_roles column.
$legacy_rows = default_type_seed_canonical_rows( $canonical_rows );
$legacy_rows['book']['name'] = 'Old Custom Name';
$legacy_rows['book']['logical_archetype'] = 'old-custom';
$legacy_rows['book']['allowed_roles'] = 'Network Role';
default_type_seed_reset( $legacy_rows );
default_type_seed_assert( true === Free_Library_Migration::seed_default_types( Free_Library_Migration::SEED_MODE_LEGACY_OVERWRITE ), 'Explicit legacy overwrite should retain its historical success contract.' );
default_type_seed_assert( 11 === count( default_type_seed_write_events() ), 'Legacy overwrite should visit all rich rows.' );
default_type_seed_assert( 'Network Role' === $wpdb->rows['book']['allowed_roles'], 'Legacy overwrite must retain allowed_roles.' );
default_type_seed_assert( 'Book' === $wpdb->rows['book']['name'], 'Legacy overwrite should replace custom managed fields.' );

// Invalid modes are rejected before the direct seed or composed migration can
// perform any DDL, term read, or term write.
default_type_seed_reset();
$invalid_direct = Free_Library_Migration::seed_default_types( 'unsupported' );
default_type_seed_assert( is_wp_error( $invalid_direct ), 'Invalid direct seed mode must return WP_Error.' );
default_type_seed_assert( 'free_library_migration_invalid_seed_mode' === $invalid_direct->get_error_code(), 'Invalid direct seed mode must use a bounded error code.' );
default_type_seed_assert( array() === $wpdb->events && 0 === $GLOBALS['default_type_seed_dbdelta'], 'Invalid direct seed mode must perform no work.' );

default_type_seed_reset();
$invalid_run = Free_Library_Migration::run_result( 'unsupported' );
default_type_seed_assert( is_wp_error( $invalid_run ), 'Invalid composed migration mode must return WP_Error.' );
default_type_seed_assert( array() === $wpdb->events && 0 === $GLOBALS['default_type_seed_dbdelta'], 'Invalid composed migration mode must run no DDL or term work.' );

// The composed migration's public adapters must retain preserve-existing as
// their declared default. Direct preserve-mode execution above proves the term
// boundary without invoking WordPress's real dbDelta loader in this fixture.
$migration_source = file_get_contents( dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-migration.php' );
default_type_seed_assert( false !== $migration_source, 'Migration source must be readable.' );
default_type_seed_assert(
    1 === preg_match( '/public static function run\(\s*\$mode\s*=\s*self::SEED_MODE_PRESERVE_EXISTING\s*\)/', $migration_source )
        && 1 === preg_match( '/public static function run_result\(\s*\$mode\s*=\s*self::SEED_MODE_PRESERVE_EXISTING\s*\)/', $migration_source ),
    'Composed migration adapters must default to preserve-existing mode.'
);

fwrite( STDOUT, "Default type seed ownership regression: ok\n" );

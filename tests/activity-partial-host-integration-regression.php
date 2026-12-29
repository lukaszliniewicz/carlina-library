<?php

declare( strict_types=1 );

/**
 * Execute the real comment and item-write paths with a deliberately partial
 * BuddyPress host. Each path runs in a fresh process so the actor function is
 * genuinely absent while bp_activity_add remains available.
 */

function activity_partial_host_assert( $condition, string $message ): void {
    if ( $condition ) {
        return;
    }

    fwrite( STDERR, "FAIL: {$message}\n" );
    exit( 1 );
}

function activity_partial_host_run( array $command ): array {
    $process = proc_open(
        $command,
        array(
            0 => array( 'pipe', 'r' ),
            1 => array( 'pipe', 'w' ),
            2 => array( 'pipe', 'w' ),
        ),
        $pipes,
        dirname( __DIR__ ),
        null,
        array( 'bypass_shell' => true )
    );
    activity_partial_host_assert( is_resource( $process ), 'partial-host child process should start' );
    fclose( $pipes[0] );
    $stdout = stream_get_contents( $pipes[1] );
    $stderr = stream_get_contents( $pipes[2] );
    fclose( $pipes[1] );
    fclose( $pipes[2] );
    $exit_code = proc_close( $process );
    activity_partial_host_assert( 0 === $exit_code, 'partial-host child should pass: ' . $stdout . $stderr );
    activity_partial_host_assert( '' === $stderr, 'partial-host child should not write stderr: ' . $stderr );
    return array( 'stdout' => $stdout, 'stderr' => $stderr );
}

if ( '--child' === ( $argv[1] ?? '' ) && 'item' === ( $argv[2] ?? '' ) ) {
    define( 'ABSPATH', sys_get_temp_dir() . '/free-library-wp/' );
    define( 'FREE_LIBRARY_PREFIX', 'free_library' );
    define( 'FREE_LIBRARY_PLUGIN_DIR', dirname( __DIR__ ) . '/free-library/' );

    $GLOBALS['partial_item'] = array(
        'insert_calls' => array(),
        'update_calls' => array(),
        'activity_calls' => array(),
        'events' => array(),
        'cache_bumps' => 0,
        'insert_id' => 0,
        'last_error' => '',
    );

    final class Activity_Partial_Item_WP_Error {
        public $code;

        public function __construct( $code ) {
            $this->code = $code;
        }
    }

    final class Activity_Partial_Item_WPDB {
        public $insert_id = 0;
        public $last_error = '';
        public $last_result = array();
        public $item = null;
        private $errors_suppressed = false;
        public function suppress_errors( $value = true ) { $previous = $this->errors_suppressed; $this->errors_suppressed = $value; return $previous; }

        public function prepare( $query, ...$args ) {
            foreach ( $args as $arg ) $query = preg_replace_callback( '/%[ids]/', static function( $match ) use ( $arg ) { return '%i' === $match[0] ? '`' . str_replace( '`', '``', $arg ) . '`' : ( '%d' === $match[0] ? (string) (int) $arg : "'" . addslashes( (string) $arg ) . "'" ); }, $query, 1 );
            return $query;
        }

        public function esc_like( $value ) {
            return addcslashes( (string) $value, '_%\\' );
        }
        public function query( $query ) {
            $this->last_error = '';
            $query = str_replace( '`', '', $query );
            if ( str_starts_with( $query, 'SELECT id, item_id, source_type, source_value, version_role' ) ) { $this->last_result = array(); return 0; }
            if ( str_starts_with( $query, 'SELECT id, youtube_id FROM ' ) ) {
                preg_match( '/WHERE id = (\d+)/', $query, $match );
                $this->last_result = $this->item && (int) $this->item->id === (int) $match[1] ? array( (object) array( 'id' => $this->item->id, 'youtube_id' => $this->item->youtube_id ) ) : array();
                return count( $this->last_result );
            }
            return 1;
        }

        public function get_row( $query, $output = null ) {
            unset( $output );
            $query = (string) $query;
            if ( false !== strpos( $query, 'SELECT title, item_author' ) ) {
                return (object) array(
                    'title'      => 'Partial-host item',
                    'item_author' => '',
                );
            }
            if ( false !== strpos( $query, 'author_id, id, is_recommendation' ) ) {
                return (object) array(
                    'author_id' => 7,
                    'id' => 101,
                    'is_recommendation' => 0,
                );
            }
            return null;
        }

        public function get_var( $query ) {
            $query = (string) $query;
            if ( false !== strpos( $query, 'SELECT t.slug' ) ) {
                return 'book';
            }
            if ( false !== strpos( $query, 'SHOW TABLES LIKE' ) && preg_match( "/LIKE '([^']+)'/", $query, $match ) ) {
                // The prepared literal is addslashes()-escaped on top of esc_like(); the matching table name has neither.
                return str_replace( '\\', '', $match[1] );
            }
            return null;
        }

        public function insert( $table, $data ) {
            unset( $table );
            $this->insert_id = 101;
            $this->item = (object) array_merge( array( 'id' => 101, 'youtube_id' => null ), $data );
            $GLOBALS['partial_item']['insert_id'] = 101;
            $GLOBALS['partial_item']['insert_calls'][] = $data;
            return 1;
        }

        public function update( $table, $data, $where, $formats = null, $where_formats = null ) {
            unset( $table, $formats, $where_formats );
            $GLOBALS['partial_item']['update_calls'][] = array( 'data' => $data, 'where' => $where );
            if ( $this->item ) $this->item = (object) array_merge( (array) $this->item, $data );
            return 1;
        }

        public function delete( $table, $where, $formats = null ) {
            unset( $table, $where, $formats );
            return 1;
        }
    }

    final class Free_Library_Database {
        public static function instance() {
            return new self();
        }

        public function get_table_name( $name ) {
            return 'wp_free_library_' . $name;
        }
    }

    function __( $value, $domain = null ) { unset( $domain ); return (string) $value; }
    function is_wp_error( $value ) { return $value instanceof Activity_Partial_Item_WP_Error; }
    function free_library_localization_migration_ready() { return true; }
    function free_library_decode_input( $data ) { return $data; }
    function free_library_normalize_language_code( $value, $fallback = 'en' ) { return trim( (string) $value ) ?: $fallback; }
    function free_library_parse_date_for_sql( $value ) { return (string) $value; }
    function free_library_assert_item_library_writable( $item ) { unset( $item ); return true; }
    function free_library_is_editor_or_admin() { return true; }
    function free_library_item_allows_public_activity( $item ) { unset( $item ); return true; }
    function free_library_bump_public_cache_version() {
        $GLOBALS['partial_item']['cache_bumps']++;
        $GLOBALS['partial_item']['events'][] = 'cache_bump';
        return (string) $GLOBALS['partial_item']['cache_bumps'];
    }
    function free_library_get_item_permalink( $item_id ) { return 'https://example.test/library/' . (int) $item_id . '/'; }
    function get_current_user_id() { return 7; }
    function get_option( $name, $fallback = false ) { unset( $name ); return $fallback; }
    function absint( $value ) { return abs( (int) $value ); }
    function current_time( $type ) { unset( $type ); return '2026-08-22 15:00:00'; }
    function wp_unslash( $value ) { return $value; }
    function wp_kses_post( $value ) { return (string) $value; }
    function sanitize_text_field( $value ) { return trim( (string) $value ); }
    function sanitize_textarea_field( $value ) { return trim( (string) $value ); }
    function sanitize_key( $value ) { return strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', (string) $value ) ); }
    function sanitize_title( $value ) { return strtolower( preg_replace( '/[^a-z0-9]+/i', '-', trim( (string) $value ) ) ); }
    function wp_generate_password( $length = 32, $special = false ) { unset( $special ); return str_repeat( 'x', (int) $length ); }
    function wp_json_encode( $value, $flags = 0 ) { return json_encode( $value, $flags ); }
    function wp_upload_dir( $time = null, $create_dir = true ) { unset( $time, $create_dir ); return array( 'basedir' => sys_get_temp_dir() . '/free-library-partial-upload' ); }
    function trailingslashit( $value ) { return rtrim( (string) $value, '/\\' ) . '/'; }
    function wp_normalize_path( $value ) { return str_replace( '\\', '/', (string) $value ); }
    function apply_filters( $hook, $value ) { unset( $hook ); return $value; }
    function wp_mkdir_p( $path ) { return is_dir( $path ) || mkdir( $path, 0755, true ); }
    function bp_activity_add( $payload ) {
        $GLOBALS['partial_item']['activity_calls'][] = $payload;
        $GLOBALS['partial_item']['events'][] = 'activity_add';
        return 700;
    }

    $GLOBALS['wpdb'] = new Activity_Partial_Item_WPDB();
    require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-localization-service.php';
    require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-item-write-service.php';

    $writer_reflection = new ReflectionClass( 'Free_Library_Item_Write_Service' );
    $writer = $writer_reflection->newInstanceWithoutConstructor();
    $result = $writer->create_item( array(
        'title' => 'Partial-host item',
        'description' => 'No actor host',
        'status' => 'publish',
        'visibility' => 'public',
        'access_level' => 'public',
        'post_to_activity' => 1,
    ) );

    activity_partial_host_assert( 101 === $result, 'item save should return the durable item ID' );
    activity_partial_host_assert( 1 === count( $GLOBALS['partial_item']['insert_calls'] ), 'item save should insert one durable row' );
    activity_partial_host_assert( array() === $GLOBALS['partial_item']['activity_calls'], 'item save should skip activity when actor host is absent' );
    activity_partial_host_assert( 1 === $GLOBALS['partial_item']['cache_bumps'], 'item save should bump public cache after the activity phase' );
    activity_partial_host_assert( array( 'cache_bump' ) === $GLOBALS['partial_item']['events'], 'item save should preserve activity-phase then cache order' );
    activity_partial_host_assert( 1 === (int) ( $GLOBALS['partial_item']['insert_calls'][0]['post_to_activity'] ?? 0 ), 'item save should retain the activity retry marker' );
    foreach ( $GLOBALS['partial_item']['update_calls'] as $update ) {
        activity_partial_host_assert( ! array_key_exists( 'post_to_activity', $update['data'] ), 'item save should not clear the activity marker without publication' );
    }
    echo json_encode( array(
        'result' => $result,
        'insert_calls' => count( $GLOBALS['partial_item']['insert_calls'] ),
        'activity_calls' => count( $GLOBALS['partial_item']['activity_calls'] ),
        'cache_bumps' => $GLOBALS['partial_item']['cache_bumps'],
        'events' => $GLOBALS['partial_item']['events'],
        'marker' => $GLOBALS['partial_item']['insert_calls'][0]['post_to_activity'],
    ) ) . "\n";
    exit( 0 );
}

$comment_result = activity_partial_host_run( array( PHP_BINARY, dirname( __DIR__ ) . '/tests/comment-mutation-regression.php', '--partial-actor-host' ) );
activity_partial_host_assert( false !== strpos( $comment_result['stdout'], 'Comment mutation partial actor-host regression passed' ), 'comment partial-host child should exercise the real controller path' );

$item_result = activity_partial_host_run( array( PHP_BINARY, __FILE__, '--child', 'item' ) );
$item_payload = json_decode( trim( $item_result['stdout'] ), true );
activity_partial_host_assert( is_array( $item_payload ), 'item partial-host child should return JSON evidence' );
activity_partial_host_assert( 101 === ( $item_payload['result'] ?? null ), 'item partial-host child should save the item' );
activity_partial_host_assert( 0 === ( $item_payload['activity_calls'] ?? null ), 'item partial-host child should skip activity' );
activity_partial_host_assert( 1 === ( $item_payload['cache_bumps'] ?? null ), 'item partial-host child should bump cache' );
activity_partial_host_assert( array( 'cache_bump' ) === ( $item_payload['events'] ?? null ), 'item partial-host child should preserve cache order' );
activity_partial_host_assert( 1 === ( $item_payload['marker'] ?? null ), 'item partial-host child should retain the activity marker' );

echo "Activity partial-host integration regression tests passed (comment and item child paths).\n";

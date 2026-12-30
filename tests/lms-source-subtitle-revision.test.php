<?php

declare(strict_types=1);

$root = sys_get_temp_dir() . '/free-library-lms-source-subtitle-' . bin2hex( random_bytes( 5 ) );
define( 'ABSPATH', $root . '/public/' );
define( 'FREE_LIBRARY_PRIVATE_MEDIA_DIR', $root . '/private' );
define( 'FREE_LIBRARY_PLUGIN_DIR', dirname( __DIR__ ) . '/free-library/' );

class WP_Error {
    private $code;
    private $message;
    private $data;
    public function __construct( $code = '', $message = '', $data = [] ) { $this->code = $code; $this->message = $message; $this->data = $data; }
    public function get_error_code() { return $this->code; }
    public function get_error_message() { return $this->message; }
    public function get_error_data() { return $this->data; }
}

function get_option( $name, $fallback = false ) { return $fallback; }
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function __( $value ) { return $value; }
function trailingslashit( $path ) { return rtrim( (string) $path, '/\\' ) . '/'; }
function wp_normalize_path( $path ) { return str_replace( '\\', '/', (string) $path ); }
function wp_unslash( $value ) { return $value; }
function wp_mkdir_p( $path ) { return is_dir( $path ) || mkdir( $path, 0777, true ); }
function sanitize_file_name( $name ) { return preg_replace( '/[^a-zA-Z0-9._-]/', '-', (string) $name ); }
function sanitize_text_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $value ) ); }
function free_library_normalize_language_code( $value, $fallback = 'und' ) {
    $value = trim( str_replace( '_', '-', (string) $value ) );
    return preg_match( '/^[a-z]{2,8}(?:-[A-Za-z0-9]{1,8})*$/', $value ) ? $value : $fallback;
}
function wp_json_encode( $value ) { return json_encode( $value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ); }
function wp_tempnam( $filename = '' ) { return tempnam( sys_get_temp_dir(), 'fl-subtitle-' ); }
function current_time( $type = 'mysql' ) { return '2026-08-10 14:00:00'; }
function get_current_user_id() { return 51; }
function absint( $value ) { return abs( (int) $value ); }
function free_library_is_editor_or_admin() { return ! empty( $GLOBALS['fl_staged_claim_editor'] ); }
function wp_upload_dir() { return [ 'basedir' => ABSPATH . 'uploads', 'baseurl' => 'https://example.test/uploads', 'error' => false ]; }
function wp_unique_filename( $directory, $filename ) {
    if ( ! file_exists( trailingslashit( $directory ) . $filename ) ) return $filename;
    $info = pathinfo( $filename );
    return $info['filename'] . '-2.' . ( $info['extension'] ?? '' );
}
function apply_filters( $hook, $value ) {
    if ( 'free_library_max_lms_source_subtitle_bytes' === $hook && isset( $GLOBALS['fl_subtitle_max_bytes'] ) ) {
        return $GLOBALS['fl_subtitle_max_bytes'];
    }
    return $value;
}

class Free_Library_Database {
    public static function instance() { return new self(); }
    public function get_table_name( $name ) { return 'wp_free_library_' . $name; }
}

final class Free_Library_LMS_Authoring_Adapter {
    public static $response = [ 'decision' => 'deny', 'reason' => 'policy_denied', 'action' => 'lms_staged_media_claim', 'contract_version' => 1, 'source' => 'gateway' ];
    public static $calls = [];
    public static $throw = false;

    public static function authorize_library_operation( $action, $user_id = null ) {
        self::$calls[] = [ $action, $user_id ];
        if ( self::$throw ) throw new RuntimeException( 'synthetic operation failure' );
        return self::$response;
    }
}

class FL_Subtitle_Revision_DB {
    public $prefix = 'wp_';
    public $last_error = '';
    public $last_result = [];
    public $suppression = false;
    public $suppression_calls = [];
    public $history_envelope = null;
    public $history_error = '';
    public $history_throw = false;
    public $history_stale_error = '';
    public $history_query_entry_error = null;
    public $history_table_present = true;
    public $history_table_error = '';
    public $insert_id = 0;
    public $versions = [];
    public $audits = [];
    public $queries = [];
    public $next_version_id = 201;
    public $fail_start_transaction = false;

    public function esc_like( $value ) { return $value; }

    public function prepare( $query, ...$args ) {
        foreach ( $args as $argument ) {
            $query = preg_replace_callback( '/%[dis]/', static function( $match ) use ( $argument ) {
                if ( '%i' === $match[0] ) return '`' . str_replace( '`', '``', (string) $argument ) . '`';
                return '%d' === $match[0] ? (string) (int) $argument : "'" . addslashes( (string) $argument ) . "'";
            }, $query, 1 );
        }
        return $query;
    }

    public function get_var( $query ) {
        if ( false !== strpos( $query, 'SHOW TABLES LIKE' ) && preg_match( "/'([^']+)'/", $query, $match ) ) {
            $this->last_error = $this->history_table_error;
            return $this->history_table_present ? stripslashes( $match[1] ) : null;
        }
        return null;
    }

    public function get_row( $query ) {
        if ( false !== strpos( $query, 'lms_subtitle_revisions' ) && preg_match( "/revision_key = '([^']+)'/", $query, $match ) ) {
            $key = stripslashes( $match[1] );
            return isset( $this->audits[ $key ] ) ? (object) $this->audits[ $key ] : null;
        }
        if ( false !== strpos( $query, 'item_versions' ) && preg_match( '/WHERE id = (\d+)/', $query, $match ) ) {
            $id = (int) $match[1];
            return isset( $this->versions[ $id ] ) ? (object) $this->versions[ $id ] : null;
        }
        return null;
    }

    public function get_col( $query ) {
        if ( false === strpos( $query, 'lms_subtitle_revisions' ) ) return [];
        preg_match_all( '/\b(\d+)\b/', $query, $matches );
        $ids = array_map( 'intval', $matches[1] ?? [] );
        foreach ( $this->audits as $audit ) {
            if ( in_array( (int) $audit['predecessor_version_id'], $ids, true ) || in_array( (int) $audit['successor_version_id'], $ids, true ) ) {
                return [ (int) $audit['predecessor_version_id'] ];
            }
        }
        return [];
    }

    public function insert( $table, $data ) {
        if ( false !== strpos( $table, 'lms_subtitle_revisions' ) ) {
            $key = (string) $data['revision_key'];
            if ( isset( $this->audits[ $key ] ) ) return false;
            $data['id'] = count( $this->audits ) + 1;
            $this->audits[ $key ] = $data;
            $this->insert_id = $data['id'];
            return 1;
        }
        if ( false !== strpos( $table, 'item_versions' ) ) {
            $id = $this->next_version_id++;
            $data['id'] = $id;
            $this->versions[ $id ] = $data;
            $this->insert_id = $id;
            return 1;
        }
        return false;
    }

    public function update( $table, $data, $where ) {
        if ( false === strpos( $table, 'item_versions' ) ) return false;
        $id = (int) ( $where['id'] ?? 0 );
        if ( ! isset( $this->versions[ $id ] ) ) return 0;
        foreach ( $where as $field => $value ) {
            if ( 'id' !== $field && (string) ( $this->versions[ $id ][ $field ] ?? '' ) !== (string) $value ) return 0;
        }
        $this->versions[ $id ] = array_merge( $this->versions[ $id ], $data );
        return 1;
    }

    public function suppress_errors( $suppress = true ) {
        $previous = $this->suppression;
        $this->suppression = $suppress;
        $this->suppression_calls[] = $suppress;
        if ( $suppress ) $this->last_error = $this->history_stale_error;
        return $previous;
    }

    public function query( $query ) {
        $this->queries[] = $query;
        if ( 0 === strpos( $query, 'SELECT predecessor_version_id, successor_version_id' ) ) {
            $this->history_query_entry_error = $this->last_error;
            if ( $this->history_throw ) throw new RuntimeException( 'private native diagnostic' );
            $this->last_error = $this->history_error;
            if ( null !== $this->history_envelope ) {
                $this->last_result = $this->history_envelope[1];
                return $this->history_envelope[0];
            }
            preg_match( '/predecessor_version_id IN \(([^)]*)\)/', $query, $matches );
            $ids = array_map( 'intval', explode( ',', $matches[1] ?? '' ) );
            $this->last_result = [];
            foreach ( $this->audits as $audit ) {
                if ( in_array( (int) $audit['predecessor_version_id'], $ids, true ) || in_array( (int) $audit['successor_version_id'], $ids, true ) ) {
                    $this->last_result[] = (object) [ 'predecessor_version_id' => $audit['predecessor_version_id'], 'successor_version_id' => $audit['successor_version_id'] ];
                    break;
                }
            }
            return count( $this->last_result );
        }
        return 'START TRANSACTION' === $query && $this->fail_start_transaction ? false : 1;
    }
}

function subtitle_revision_assert( $condition, $message ) {
    if ( ! $condition ) {
        fwrite( STDERR, "FAIL: {$message}\n" );
        exit( 1 );
    }
}

function subtitle_revision_file( $root, $name, $content ) {
    $path = $root . '/' . $name;
    file_put_contents( $path, $content );
    return $path;
}

function subtitle_revision_input( $path, $name, $mime, array $overrides = [] ) {
    $base = [
        'item_id' => 42,
        'expected_version_id' => 101,
        'expected_source_hash' => hash( 'sha256', 'prior-source-vtt' ),
        'canonical_language_code' => 'en',
        'canonical_timeline_group' => 'original',
        'actor_user_id' => 51,
        'actor_context' => 'lms-course:9 source-subtitle editor',
        'revision_key' => 'lms-subtitle:course-9:revision-1001',
        'file' => [ 'name' => $name, 'tmp_name' => $path, 'type' => $mime ],
    ];
    return array_replace_recursive( $base, $overrides );
}

function subtitle_revision_seed( FL_Subtitle_Revision_DB $db, $id, $item_id, $language, $timeline, $hash ) {
    $db->versions[ $id ] = [
        'id' => $id,
        'item_id' => $item_id,
        'author_id' => 51,
        'file_type' => 'text/vtt',
        'source_type' => 'local_file',
        'source_value' => 'protected-local://items/item_' . $item_id . '/subtitles/source.vtt',
        'is_encrypted' => 0,
        'original_filename' => 'source.vtt',
        'language_code' => $language,
        'variant_label' => 'Source subtitles',
        'version_role' => 'subtitle',
        'is_primary' => 1,
        'timeline_group' => $timeline,
        'source_version_id' => null,
        'source_metadata' => wp_json_encode( [
            'retained' => 'original',
            'lms_upload_claim' => [
                'course_id' => 9,
                'entity_type' => 'course',
                'entity_id' => 9,
                'role' => 'subtitle',
                'language_code' => $language,
                'timeline_group' => $timeline,
                'source_version_id' => 0,
            ],
        ] ),
        'readiness_status' => 'ready',
        'playback_compatible' => 1,
        'provider_managed' => 1,
        'source_hash' => $hash,
    ];
}

function subtitle_revision_error( $value, $code, $message ) {
    subtitle_revision_assert( is_wp_error( $value ) && $code === $value->get_error_code(), $message );
}

mkdir( ABSPATH, 0777, true );
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-local-storage.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-media-service.php';

$db = new FL_Subtitle_Revision_DB();
$GLOBALS['wpdb'] = $db;
subtitle_revision_seed( $db, 101, 42, 'en', 'original', hash( 'sha256', 'prior-source-vtt' ) );
$media = new Free_Library_Media_Service();
$history_guard = new ReflectionMethod( Free_Library_Media_Service::class, 'assert_lms_source_subtitle_revision_versions_retained' );
$history_db = new FL_Subtitle_Revision_DB();
$GLOBALS['wpdb'] = $history_db;
subtitle_revision_assert( true === $history_guard->invoke( $media, [ 101 ] ), 'A clean native zero-row current read must allow deletion.' );
subtitle_revision_assert( [ 'SELECT predecessor_version_id, successor_version_id FROM `wp_free_library_lms_subtitle_revisions` WHERE predecessor_version_id IN (101) OR successor_version_id IN (101) LIMIT 1 FOR UPDATE' ] === $history_db->queries, 'The receipt guard must use one identifier-prepared bounded locking current read, with no transaction controls.' );
subtitle_revision_assert( [ true, false ] === $history_db->suppression_calls && false === $history_db->suppression, 'A clean read must restore the prior database error suppression.' );

foreach ( [ [ 101 ], [ 201 ], [ 201, 101, 101, 0 ] ] as $history_ids ) {
    $history_db = new FL_Subtitle_Revision_DB();
    $GLOBALS['wpdb'] = $history_db;
    $native_row = (object) [ 'predecessor_version_id' => 101, 'successor_version_id' => '201' ];
    $history_db->history_envelope = [ 1, [ $native_row ] ];
    $retained = $history_guard->invoke( $media, $history_ids );
    subtitle_revision_error( $retained, 'lms_source_subtitle_revision_history_retained', 'Either endpoint or the complete deletion set must retain revision history.' );
    subtitle_revision_assert( [ 'status' => 409, 'version_ids' => array_values( array_unique( array_filter( array_map( 'intval', $history_ids ) ) ) ) ] === $retained->get_error_data(), 'History retention must preserve its exact status and normalized deletion set.' );
    subtitle_revision_assert( $native_row === $history_db->last_result[0] && 101 === $native_row->predecessor_version_id && '201' === $native_row->successor_version_id, 'Native row identity and cells must remain unchanged.' );
}

$valid_history_row = (object) [ 'predecessor_version_id' => '101', 'successor_version_id' => 201 ];
$bad_history_envelopes = [
    'false query result' => [ false, [] ],
    'null query result' => [ null, [] ],
    'true query result' => [ true, [ $valid_history_row ] ],
    'false boolean count' => [ false, [ $valid_history_row ] ],
    'string zero count' => [ '0', [] ],
    'string one count' => [ '1', [ $valid_history_row ] ],
    'negative count' => [ -1, [] ],
    'oversized count' => [ 2, [ $valid_history_row, $valid_history_row ] ],
    'WP_Error result' => [ new WP_Error( 'private_failure', 'private native diagnostic' ), [] ],
    'zero with row' => [ 0, [ $valid_history_row ] ],
    'one without row' => [ 1, [] ],
    'one with two rows' => [ 1, [ $valid_history_row, $valid_history_row ] ],
    'non-array result' => [ 0, null ],
    'array row' => [ 1, [ [ 'predecessor_version_id' => 101, 'successor_version_id' => 201 ] ] ],
    'subclass row' => [ 1, [ new class extends stdClass {} ] ],
    'missing endpoint' => [ 1, [ (object) [ 'predecessor_version_id' => 101 ] ] ],
    'extra column' => [ 1, [ (object) [ 'predecessor_version_id' => 101, 'successor_version_id' => 201, 'private_column' => 'private' ] ] ],
    'nonmatching endpoints' => [ 1, [ (object) [ 'predecessor_version_id' => 102, 'successor_version_id' => 202 ] ] ],
];
foreach ( [ 0, '0', -1, '-1', false, true, null, 1.0, '0101', '+101', '101 ', '1e2', [], new stdClass(), '999999999999999999999999999' ] as $bad_endpoint ) {
    foreach ( [ 'predecessor_version_id', 'successor_version_id' ] as $bad_field ) {
        $bad_row = clone $valid_history_row;
        $bad_row->$bad_field = $bad_endpoint;
        $bad_history_envelopes[] = [ 1, [ $bad_row ] ];
    }
}
foreach ( $bad_history_envelopes as $case => $envelope ) {
    $history_db = new FL_Subtitle_Revision_DB();
    $GLOBALS['wpdb'] = $history_db;
    $history_db->suppression = true;
    $history_db->history_envelope = $envelope;
    $denied = $history_guard->invoke( $media, [ 101 ] );
    subtitle_revision_error( $denied, 'library_lms_reference_check_failed', 'Malformed native receipt envelope must fail closed: ' . $case );
    subtitle_revision_assert( [ 'status' => 503 ] === $denied->get_error_data() && false === strpos( $denied->get_error_message(), 'private' ), 'Native failures must preserve the finite 503 response without raw diagnostics.' );
    subtitle_revision_assert( [ true, true ] === $history_db->suppression_calls && true === $history_db->suppression, 'Malformed native results must restore an already-suppressed database.' );
}
foreach ( [ 'fresh error', 'throw' ] as $failure_kind ) {
    $history_db = new FL_Subtitle_Revision_DB();
    $GLOBALS['wpdb'] = $history_db;
    $history_db->history_error = 'fresh error' === $failure_kind ? 'private native diagnostic' : '';
    $history_db->history_throw = 'throw' === $failure_kind;
    $denied = $history_guard->invoke( $media, [ 101 ] );
    subtitle_revision_error( $denied, 'library_lms_reference_check_failed', 'Fresh native errors and exceptions must fail closed.' );
    subtitle_revision_assert( [ 'status' => 503 ] === $denied->get_error_data() && [ true, false ] === $history_db->suppression_calls, 'Errors and exceptions must restore suppression and expose only the finite status.' );
}
$history_db = new FL_Subtitle_Revision_DB();
$GLOBALS['wpdb'] = $history_db;
$history_db->history_stale_error = 'private stale diagnostic';
subtitle_revision_assert( true === $history_guard->invoke( $media, [ 101 ] ) && '' === $history_db->history_query_entry_error, 'A stale diagnostic must be cleared immediately before the native receipt query.' );
$history_db = new FL_Subtitle_Revision_DB();
$GLOBALS['wpdb'] = $history_db;
$history_db->history_table_present = false;
subtitle_revision_assert( true === $history_guard->invoke( $media, [ 101 ] ) && [] === $history_db->queries && [] === $history_db->suppression_calls, 'A clean pre-1.7.17 absence must remain allowed without querying the missing table.' );
$history_db->history_table_error = 'private table diagnostic';
subtitle_revision_error( $history_guard->invoke( $media, [ 101 ] ), 'library_lms_reference_check_failed', 'Table existence failures must retain the established fail-closed error.' );
$history_db = new FL_Subtitle_Revision_DB();
$GLOBALS['wpdb'] = $history_db;
subtitle_revision_assert( true === $history_guard->invoke( $media, [] ) && [] === $history_db->queries, 'An empty deletion set must avoid the receipt query.' );
$GLOBALS['wpdb'] = $db;

$media_source = file_get_contents( FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-media-service.php' );
$uploads_source = file_get_contents( FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-uploads-controller.php' );
subtitle_revision_assert( false !== strpos( $media_source, 'public function save_versions' ) && false !== strpos( $media_source, "authorize_library_operation( 'lms_staged_media_claim'" ) && false === strpos( $media_source, 'iarf_user_can_manage_lms_courses' ), 'The established manager upload/version-claim behavior must remain behind the authoring adapter.' );
subtitle_revision_assert( false === strpos( $uploads_source, 'replace_lms_source_subtitle_revision' ), 'The narrow source-subtitle revision primitive must not create a bearer-upload REST route.' );

// The staged-media escape hatch is deliberately tested at the service
// boundaries as a finite, fail-closed operation. Ordinary owners and editors
// must not contact the optional LMS authority, while a manager decision is
// passed the explicit principal and action and never leaks its envelope.
$claim_guard = new ReflectionMethod( Free_Library_Media_Service::class, 'assert_version_claim_allowed' );
$claim_row = (object) [ 'item_id' => 0, 'author_id' => 51 ];
$foreign_staged_row = (object) [ 'item_id' => 0, 'author_id' => 9 ];
Free_Library_LMS_Authoring_Adapter::$calls = [];
$GLOBALS['fl_staged_claim_editor'] = false;
$owner_claim = $claim_guard->invoke( $media, $claim_row, 42, 51 );
subtitle_revision_assert( true === $owner_claim && [] === Free_Library_LMS_Authoring_Adapter::$calls, 'An ordinary staged owner must not require LMS readiness or call the authority.' );
$GLOBALS['fl_staged_claim_editor'] = true;
$editor_claim = $claim_guard->invoke( $media, (object) [ 'item_id' => 77, 'author_id' => 9 ], 42, 51 );
subtitle_revision_assert( true === $editor_claim && [] === Free_Library_LMS_Authoring_Adapter::$calls, 'An editor must retain the ordinary bypass without an LMS authority call.' );
$GLOBALS['fl_staged_claim_editor'] = false;
Free_Library_LMS_Authoring_Adapter::$response = [ 'decision' => 'allow', 'reason' => 'legacy_global_lms_authoring', 'action' => 'lms_staged_media_claim', 'contract_version' => 1, 'source' => 'gateway' ];
$manager_claim = $claim_guard->invoke( $media, $foreign_staged_row, 42, 51 );
subtitle_revision_assert( true === $manager_claim && [ [ 'lms_staged_media_claim', 51 ] ] === Free_Library_LMS_Authoring_Adapter::$calls, 'A manager claim must pass the exact staged operation and principal.' );
$foreign_manager_claim = $claim_guard->invoke( $media, (object) [ 'item_id' => 77, 'author_id' => 9 ], 42, 51 );
subtitle_revision_assert( true === $foreign_manager_claim, 'The media service manager may bypass a foreign attached reference.' );
foreach ( [
    [ 'decision' => 'deny', 'reason' => 'policy_denied', 'action' => 'lms_staged_media_claim', 'contract_version' => 1, 'source' => 'gateway' ],
    [ 'decision' => 'unavailable', 'reason' => 'degraded', 'action' => 'lms_staged_media_claim', 'contract_version' => 1, 'source' => 'none' ],
    [ 'decision' => 'allow', 'reason' => 'legacy_global_lms_authoring', 'action' => 'lms_staged_media_claim', 'contract_version' => 1 ],
    [ 'decision' => 'allow', 'reason' => 'legacy_global_lms_authoring', 'action' => 'lms_staged_media_claim', 'contract_version' => 1, 'source' => 'none' ],
    [ 'decision' => 'allow' ],
] as $response ) {
    Free_Library_LMS_Authoring_Adapter::$response = $response;
    $denied_claim = $claim_guard->invoke( $media, $foreign_staged_row, 42, 51 );
    subtitle_revision_assert( is_wp_error( $denied_claim ) && 'rest_forbidden_staged_version' === $denied_claim->get_error_code() && [ 'status' => 403 ] === $denied_claim->get_error_data(), 'Deny, unavailable, and malformed manager decisions preserve the staged error shape.' );
}
$shared_authority = null;
Free_Library_LMS_Authoring_Adapter::$response = [ 'decision' => 'allow', 'reason' => 'legacy_global_lms_authoring', 'action' => 'lms_staged_media_claim', 'contract_version' => 1, 'source' => 'gateway' ];
Free_Library_LMS_Authoring_Adapter::$calls = [];
$first_batched_claim = $claim_guard->invokeArgs( $media, [ $foreign_staged_row, 42, 51, &$shared_authority ] );
$second_batched_claim = $claim_guard->invokeArgs( $media, [ (object) [ 'item_id' => 77, 'author_id' => 9 ], 42, 51, &$shared_authority ] );
subtitle_revision_assert( true === $first_batched_claim && true === $second_batched_claim && [ [ 'lms_staged_media_claim', 51 ] ] === Free_Library_LMS_Authoring_Adapter::$calls, 'A batch reuses one explicit staged-media authority decision.' );
Free_Library_LMS_Authoring_Adapter::$response = [ 'decision' => 'allow', 'reason' => 'legacy_global_lms_authoring', 'action' => 'lms_staged_media_claim', 'contract_version' => 1, 'source' => 'gateway' ];
Free_Library_LMS_Authoring_Adapter::$throw = true;
$throwing_claim = $claim_guard->invoke( $media, $foreign_staged_row, 42, 51 );
subtitle_revision_assert( is_wp_error( $throwing_claim ) && 'rest_forbidden_staged_version' === $throwing_claim->get_error_code(), 'A throwing manager authority remains non-privileged.' );
Free_Library_LMS_Authoring_Adapter::$throw = false;
Free_Library_LMS_Authoring_Adapter::$response = [ 'decision' => 'deny', 'reason' => 'policy_denied', 'action' => 'lms_staged_media_claim', 'contract_version' => 1, 'source' => 'gateway' ];
$foreign_claim = $claim_guard->invoke( $media, (object) [ 'item_id' => 77, 'author_id' => 9 ], 42, 51 );
subtitle_revision_assert( is_wp_error( $foreign_claim ) && 'rest_forbidden_version_reference' === $foreign_claim->get_error_code(), 'A denied foreign media reference retains its distinct error.' );

require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-item-write-service.php';
$writer_reflection = new ReflectionClass( Free_Library_Item_Write_Service::class );
$writer = $writer_reflection->newInstanceWithoutConstructor();
$writer_claim_guard = $writer_reflection->getMethod( 'is_lms_staged_media_claim_allowed' );
Free_Library_LMS_Authoring_Adapter::$response = [ 'decision' => 'allow', 'reason' => 'legacy_global_lms_authoring', 'action' => 'lms_staged_media_claim', 'contract_version' => 1, 'source' => 'gateway' ];
Free_Library_LMS_Authoring_Adapter::$calls = [];
subtitle_revision_assert( true === $writer_claim_guard->invoke( $writer, 51 ) && [ [ 'lms_staged_media_claim', 51 ] ] === Free_Library_LMS_Authoring_Adapter::$calls, 'The item writer must use the same explicit staged operation and principal.' );
Free_Library_LMS_Authoring_Adapter::$response = [ 'decision' => 'allow', 'reason' => 'legacy_global_lms_authoring', 'action' => 'lms_staged_media_claim', 'contract_version' => 1, 'source' => 'none' ];
subtitle_revision_assert( false === $writer_claim_guard->invoke( $writer, 51 ), 'The item writer rejects an allow result without an authoritative gateway or legacy source.' );
Free_Library_LMS_Authoring_Adapter::$response = [ 'decision' => 'allow', 'reason' => 'legacy_global_lms_authoring', 'action' => 'lms_staged_media_claim', 'contract_version' => 1, 'source' => 'gateway' ];
$db->versions[ 299 ] = [ 'id' => 299, 'item_id' => 77, 'author_id' => 9, 'source_type' => 'google_drive', 'source_value' => 'drive-299', 'readiness_status' => 'ready', 'is_encrypted' => 0, 'original_filename' => 'foreign.pdf', 'file_type' => 'application/pdf' ];
$resolve_claim = $writer_reflection->getMethod( 'resolve_claimed_gdrive_version' );
$attached_claim = $resolve_claim->invoke( $writer, [ 'id' => 299 ], 42 );
subtitle_revision_assert( is_wp_error( $attached_claim ) && 'rest_forbidden_version_reference' === $attached_claim->get_error_code(), 'The item writer must reject an attached cross-item reference before manager authority.' );
// An edition that waits is saved with its own item; nobody else may name it, and other states stay refused.
$db->versions[ 298 ] = [ 'readiness_status' => 'waiting', 'item_id' => 42, 'id' => 298 ] + $db->versions[ 299 ];
$waiting_claim = $resolve_claim->invoke( $writer, [ 'id' => 298 ], 42 );
subtitle_revision_assert( is_array( $waiting_claim ) && 'waiting' === $waiting_claim['readiness_status'], 'An item with a waiting edition is saved, and the edition goes on waiting.' );
foreach ( [ [ 'waiting', 77 ], [ 'waiting', 0 ], [ 'trashed', 42 ] ] as [ $refused_state, $refused_item ] ) {
	$db->versions[ 298 ] = [ 'readiness_status' => $refused_state, 'item_id' => $refused_item ] + $db->versions[ 298 ];
	$refused_claim       = $resolve_claim->invoke( $writer, [ 'id' => 298 ], 42 );
	subtitle_revision_assert( is_wp_error( $refused_claim ) && 'provider_claim_not_ready' === $refused_claim->get_error_code(), 'A file in another state, or one that waits elsewhere, is not claimed.' );
}
$db->versions[ 300 ] = [ 'id' => 300, 'item_id' => 0, 'author_id' => 9, 'source_type' => 'google_drive', 'source_value' => 'drive-300', 'readiness_status' => 'ready', 'is_encrypted' => 0, 'original_filename' => 'staged.pdf', 'file_type' => 'application/pdf' ];
$staged_manager_claim = $resolve_claim->invoke( $writer, [ 'id' => 300 ], 42 );
subtitle_revision_assert( is_array( $staged_manager_claim ) && 300 === $staged_manager_claim['id'], 'The item writer manager may claim an unattached staged row.' );
$db->versions[ 301 ] = [ 'id' => 301, 'item_id' => 0, 'author_id' => 51, 'source_type' => 'google_drive', 'source_value' => 'drive-301', 'readiness_status' => 'ready', 'is_encrypted' => 0, 'original_filename' => 'owned.pdf', 'file_type' => 'application/pdf' ];
Free_Library_LMS_Authoring_Adapter::$calls = [];
$staged_owner_claim = $resolve_claim->invoke( $writer, [ 'id' => 301 ], 42 );
subtitle_revision_assert( is_array( $staged_owner_claim ) && [] === Free_Library_LMS_Authoring_Adapter::$calls, 'The item writer owner path must not contact LMS authority.' );

$claim_payload_had_wpdb                  = array_key_exists( 'wpdb', $GLOBALS );
$claim_payload_previous_wpdb             = $GLOBALS['wpdb'] ?? null;
$claim_payload_had_editor                = array_key_exists( 'fl_staged_claim_editor', $GLOBALS );
$claim_payload_previous_editor           = $GLOBALS['fl_staged_claim_editor'] ?? null;
$claim_payload_previous_adapter_response = Free_Library_LMS_Authoring_Adapter::$response;
$claim_payload_previous_adapter_calls    = Free_Library_LMS_Authoring_Adapter::$calls;
$claim_payload_previous_adapter_throw    = Free_Library_LMS_Authoring_Adapter::$throw;
$replace_claim_payload_wpdb              = static function ( $database, $remove = false ) {
	if ( $remove ) {
		unset( $GLOBALS['wpdb'] );
	} else {
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Select the synthetic fixture database; this helper also restores its captured preimage in finally.
		$GLOBALS['wpdb'] = $database;
	}
};

try {
	$claim_db = new class() extends FL_Subtitle_Revision_DB {
		/**
		 * Version IDs passed to the canonical row lookup.
		 *
		 * @var array<int, int>
		 */
		public $version_reads = array();
		/**
		 * Database writes and transaction queries.
		 *
		 * @var array<int, string>
		 */
		public $write_activity = array();

		/**
		 * Record version-row reads and delegate the lookup to the fixture DB.
		 *
		 * @param string $query Prepared query received by the fixture DB.
		 * @return mixed Existing fixture result.
		 */
		public function get_row( $query ) {
			if ( false !== strpos( $query, 'item_versions' ) && preg_match( '/WHERE id = (\d+)/', $query, $match ) ) {
				$this->version_reads[] = (int) $match[1];
			}
			return parent::get_row( $query );
		}

		/**
		 * Record writes and delegate to the fixture DB.
		 *
		 * @param string $table Target table.
		 * @param array  $data Row values.
		 * @return mixed Existing fixture result.
		 */
		public function insert( $table, $data ) {
			$this->write_activity[] = 'insert';
			return parent::insert( $table, $data );
		}

		/**
		 * Record writes and delegate to the fixture DB.
		 *
		 * @param string $table Target table.
		 * @param array  $data Row values.
		 * @param array  $where Row selector.
		 * @return mixed Existing fixture result.
		 */
		public function update( $table, $data, $where ) {
			$this->write_activity[] = 'update';
			return parent::update( $table, $data, $where );
		}

		/**
		 * Record transaction queries and delegate to the fixture DB.
		 *
		 * @param string $query Database query.
		 * @return mixed Existing fixture result.
		 */
		public function query( $query ) {
			$this->write_activity[] = $query;
			return parent::query( $query );
		}
	};

	$canonical_claim_rows = array(
		901 => array(
			'item_id'           => 401,
			'source_value'      => 'drive-object-901',
			'original_filename' => 'canonical-901.pdf',
			'is_encrypted'      => 1,
		),
		902 => array(
			'item_id'           => 402,
			'source_value'      => 'drive-object-902',
			'original_filename' => 'canonical-902.pdf',
			'is_encrypted'      => 0,
		),
		906 => array(
			'item_id'           => 406,
			'source_value'      => 'drive-object-906',
			'original_filename' => 'canonical-906.pdf',
			'is_encrypted'      => 1,
		),
		903 => array(
			'item_id'           => 403,
			'source_value'      => 'drive-object-903',
			'original_filename' => 'canonical-903.pdf',
			'is_encrypted'      => 0,
		),
		904 => array(
			'item_id'           => 404,
			'source_value'      => 'drive-object-904',
			'original_filename' => 'canonical-904.pdf',
			'is_encrypted'      => 1,
		),
		905 => array(
			'item_id'           => 405,
			'source_value'      => 'drive-object-905',
			'original_filename' => 'canonical-905.pdf',
			'is_encrypted'      => 0,
		),
		911 => array(
			'item_id'           => 401,
			'source_value'      => 'drive-object-911',
			'original_filename' => 'canonical-911.pdf',
			'is_encrypted'      => 0,
		),
		912 => array(
			'item_id'           => 401,
			'source_value'      => 'drive-object-912',
			'original_filename' => 'canonical-912.pdf',
			'is_encrypted'      => 0,
		),
		913 => array(
			'item_id'           => 412,
			'source_value'      => 'drive-object-913',
			'original_filename' => 'canonical-913.pdf',
			'is_encrypted'      => 0,
		),
		920 => array(
			'item_id'           => 499,
			'source_value'      => 'drive-object-920',
			'original_filename' => 'canonical-920.pdf',
			'is_encrypted'      => 0,
		),
		921 => array(
			'item_id'           => 403,
			'source_value'      => 'drive-object-921',
			'original_filename' => 'canonical-921.pdf',
			'is_encrypted'      => 0,
		),
	);
	foreach ( $canonical_claim_rows as $version_id => $row ) {
		$claim_db->versions[ $version_id ] = array_merge(
			array(
				'id'               => $version_id,
				'author_id'        => 51,
				'source_type'      => 'google_drive',
				'readiness_status' => 'ready',
				'file_type'        => 'pdf',
			),
			$row
		);
	}

	$replace_claim_payload_wpdb( $claim_db );
	$GLOBALS['fl_staged_claim_editor']            = false;
	Free_Library_LMS_Authoring_Adapter::$response = array(
		'decision'         => 'deny',
		'reason'           => 'policy_denied',
		'action'           => 'lms_staged_media_claim',
		'contract_version' => 1,
		'source'           => 'gateway',
	);
	Free_Library_LMS_Authoring_Adapter::$calls    = array();
	Free_Library_LMS_Authoring_Adapter::$throw    = false;
	$resolve_payload                              = $writer_reflection->getMethod( 'resolve_version_claims_in_payload' );
	$claim_payload                                = static function ( $version_id, $marker ) use ( $canonical_claim_rows ) {
		return array(
			'id'                => $version_id,
			'source_type'       => 'google_drive',
			'source_value'      => $canonical_claim_rows[ $version_id ]['source_value'],
			'is_encrypted'      => 999,
			'original_filename' => 'submitted-' . $marker . '.pdf',
			'file_type'         => 'application/x-submitted',
			'readiness_status'  => 'not-ready',
			'submitted_marker'  => $marker,
		);
	};

	$terminal_detach         = array(
		'id'       => 407,
		'detach'   => '1',
		'versions' => array(
			'missing-detach' => array(
				'id'               => 9801,
				'source_type'      => 'google_drive',
				'submitted_marker' => 'unchanged-detach',
			),
		),
		'children' => array(
			'nested' => array(
				'id'       => 409,
				'versions' => array(
					'missing-nested-detach' => array(
						'id'          => 9802,
						'source_type' => 'google_drive',
					),
				),
			),
		),
	);
	$terminal_delete         = array(
		'id'       => 408,
		'delete'   => '1',
		'versions' => array(
			'missing-delete' => array(
				'id'               => 9803,
				'source_type'      => 'google_drive',
				'submitted_marker' => 'unchanged-delete',
			),
		),
		'children' => array(
			'nested' => array(
				'id'       => 410,
				'versions' => array(
					'missing-nested-delete' => array(
						'id'          => 9804,
						'source_type' => 'google_drive',
					),
				),
			),
		),
	);
	$untouched_local_version = array(
		'id'           => 9901,
		'source_type'  => 'local_file',
		'source_value' => 'local://opaque-source',
		'custom'       => array( 'keep' => true ),
	);
	$healthy_payload         = array(
		'item_id'           => 401,
		'versions'          => array(
			'root-drive' => $claim_payload( 901, 'root-901' ),
			'offline'    => $untouched_local_version,
			27           => false,
			'null-entry' => null,
		),
		'structure'         => array(
			'section'         => array(
				'id'        => 402,
				'versions'  => array( 7 => $claim_payload( 902, 'structure-902' ) ),
				'structure' => array(
					'nested' => array(
						'id'       => 406,
						'versions' => array( 'nested-drive' => $claim_payload( 906, 'nested-906' ) ),
					),
				),
			),
			'detach-terminal' => $terminal_detach,
			44                => $terminal_delete,
		),
		'auxiliary'         => array(
			'handout' => array(
				'id'       => 403,
				'versions' => array( 'aux-drive' => $claim_payload( 903, 'auxiliary-903' ) ),
			),
		),
		'related_materials' => array(
			'related' => array(
				'id'       => 404,
				'versions' => array( 13 => $claim_payload( 904, 'related-904' ) ),
			),
		),
		'children'          => array(
			'child' => array(
				'id'       => 405,
				'versions' => array( 'last-drive' => $claim_payload( 905, 'children-905' ) ),
			),
		),
	);
	$healthy_versions_before = $claim_db->versions;
	$healthy_audits_before   = $claim_db->audits;
	$healthy_result          = $resolve_payload->invoke( $writer, $healthy_payload );
	subtitle_revision_assert( is_array( $healthy_result ), 'A recursive payload of same-item ready Drive claims must resolve.' );
	subtitle_revision_assert( array( 901, 902, 906, 903, 904, 905 ) === $claim_db->version_reads, 'Claim lookups must follow root, nested structure, auxiliary, related, then children order.' );
	subtitle_revision_assert( array( 'root-drive', 'offline', 27, 'null-entry' ) === array_keys( $healthy_result['versions'] ), 'Sparse and associative version keys must retain their order.' );
	subtitle_revision_assert( $untouched_local_version === $healthy_result['versions']['offline'] && false === $healthy_result['versions'][27] && null === $healthy_result['versions']['null-entry'], 'Non-Drive, false and NULL versions must remain exactly unchanged.' );
	subtitle_revision_assert( array( 'section', 'detach-terminal', 44 ) === array_keys( $healthy_result['structure'] ), 'Structure child keys and order must remain unchanged.' );
	subtitle_revision_assert( $terminal_detach === $healthy_result['structure']['detach-terminal'] && $terminal_delete === $healthy_result['structure'][44], 'Terminal detach/delete children and nested claim data must remain exactly unchanged.' );
	$resolved_claims = array(
		'root'      => $healthy_result['versions']['root-drive'],
		'structure' => $healthy_result['structure']['section']['versions'][7],
		'nested'    => $healthy_result['structure']['section']['structure']['nested']['versions']['nested-drive'],
		'auxiliary' => $healthy_result['auxiliary']['handout']['versions']['aux-drive'],
		'related'   => $healthy_result['related_materials']['related']['versions'][13],
		'children'  => $healthy_result['children']['child']['versions']['last-drive'],
	);
	$claim_markers   = array(
		'root'      => 'root-901',
		'structure' => 'structure-902',
		'nested'    => 'nested-906',
		'auxiliary' => 'auxiliary-903',
		'related'   => 'related-904',
		'children'  => 'children-905',
	);
	foreach ( $resolved_claims as $group => $resolved ) {
		$version_id = (int) $resolved['id'];
		$row        = $canonical_claim_rows[ $version_id ];
		$expected   = array(
			'id'                => $version_id,
			'source_type'       => 'google_drive',
			'source_value'      => $row['source_value'],
			'is_encrypted'      => $row['is_encrypted'],
			'original_filename' => $row['original_filename'],
			'file_type'         => 'pdf',
			'readiness_status'  => 'ready',
			'submitted_marker'  => $claim_markers[ $group ],
		);
		subtitle_revision_assert( $expected === $resolved, 'Canonical fields must replace submitted values while custom claim fields remain for ' . $group . '.' );
	}
	subtitle_revision_assert( array() === $claim_db->write_activity && array() === $claim_db->queries, 'Claim traversal must not start transactions or perform database writes.' );
	subtitle_revision_assert( $healthy_versions_before === $claim_db->versions && $healthy_audits_before === $claim_db->audits, 'Claim traversal must leave canonical rows and audit state unchanged.' );
	subtitle_revision_assert( array() === Free_Library_LMS_Authoring_Adapter::$calls, 'Correctly bound same-item rows must not request an LMS manager override.' );
	subtitle_revision_assert( false === class_exists( 'Free_Library_Google_Drive_API', false ), 'Claim traversal must not load the Google Drive provider.' );

	$claim_db->version_reads = array();
	$root_mismatch_payload   = array(
		'item_id'   => 401,
		'versions'  => array(
			'first-mismatch' => array(
				'id'           => 911,
				'source_type'  => 'google_drive',
				'source_value' => 'wrong-provider-object',
			),
			'not-visited'    => $claim_payload( 912, 'not-visited-912' ),
		),
		'structure' => array(
			'not-visited' => array(
				'id'       => 412,
				'versions' => array( 'not-visited' => $claim_payload( 913, 'not-visited-913' ) ),
			),
		),
	);
	$root_mismatch           = $resolve_payload->invoke( $writer, $root_mismatch_payload );
	subtitle_revision_assert( is_wp_error( $root_mismatch ) && 'provider_reference_mismatch' === $root_mismatch->get_error_code() && array( 'status' => 409 ) === $root_mismatch->get_error_data(), 'A root source-value mismatch must return the existing 409 refusal.' );
	subtitle_revision_assert( array( 911 ) === $claim_db->version_reads, 'A root source-value mismatch must stop before later versions and child groups.' );
	subtitle_revision_assert( array() === $claim_db->write_activity && array() === Free_Library_LMS_Authoring_Adapter::$calls, 'A root claim refusal must not write, start a transaction or request manager authority.' );

	$claim_db->version_reads = array();
	$child_mismatch_payload  = array(
		'item_id'   => 401,
		'structure' => array(
			'foreign' => array(
				'id'       => 402,
				'versions' => array( 'cross-item' => $claim_payload( 920, 'cross-item-920' ) ),
			),
		),
		'auxiliary' => array(
			'not-visited' => array(
				'id'       => 403,
				'versions' => array( 'not-visited' => $claim_payload( 921, 'not-visited-921' ) ),
			),
		),
	);
	$child_mismatch          = $resolve_payload->invoke( $writer, $child_mismatch_payload );
	subtitle_revision_assert( is_wp_error( $child_mismatch ) && 'rest_forbidden_version_reference' === $child_mismatch->get_error_code() && array( 'status' => 403 ) === $child_mismatch->get_error_data(), 'A child claim bound to another item must return the existing 403 refusal.' );
	subtitle_revision_assert( array( 920 ) === $claim_db->version_reads, 'A cross-item child refusal must stop before the later auxiliary group.' );
	subtitle_revision_assert( array() === $claim_db->write_activity && array() === Free_Library_LMS_Authoring_Adapter::$calls, 'A child claim refusal must not write, start a transaction or request manager authority.' );
} finally {
	if ( $claim_payload_had_wpdb ) {
		$replace_claim_payload_wpdb( $claim_payload_previous_wpdb );
	} else {
		$replace_claim_payload_wpdb( null, true );
	}
	if ( $claim_payload_had_editor ) {
		$GLOBALS['fl_staged_claim_editor'] = $claim_payload_previous_editor;
	} else {
		unset( $GLOBALS['fl_staged_claim_editor'] );
	}
	Free_Library_LMS_Authoring_Adapter::$response = $claim_payload_previous_adapter_response;
	Free_Library_LMS_Authoring_Adapter::$calls    = $claim_payload_previous_adapter_calls;
	Free_Library_LMS_Authoring_Adapter::$throw    = $claim_payload_previous_adapter_throw;
}

function subtitle_revision_remove_tree( $path ) {
    if ( ! is_dir( $path ) ) return;
    foreach ( array_diff( scandir( $path ), [ '.', '..' ] ) as $entry ) {
        $target = $path . '/' . $entry;
        is_dir( $target ) ? subtitle_revision_remove_tree( $target ) : @unlink( $target );
    }
    @rmdir( $path );
}

subtitle_revision_remove_tree( $root );
fwrite( STDOUT, "LMS source subtitle revision tests passed.\n" );

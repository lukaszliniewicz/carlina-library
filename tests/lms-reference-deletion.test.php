<?php

define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'FREE_LIBRARY_PLUGIN_DIR', dirname( __DIR__ ) . '/free-library/' );
define( 'MINUTE_IN_SECONDS', 60 );

class WP_Error {
    private $code;
    private $message;
    private $data;
    public function __construct( $code, $message, $data = [] ) { $this->code=$code; $this->message=$message; $this->data=$data; }
    public function get_error_code() { return $this->code; }
    public function get_error_message() { return $this->message; }
    public function get_error_data() { return $this->data; }
}
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function __( $value ) { return $value; }
function add_action() {}
function apply_filters( $name, $value ) { return $value; }
function is_admin() { return false; }
function is_user_logged_in() { return true; }
function current_user_can() { return false; }
function get_current_user_id() { return 7; }
function get_option( $name, $default = false ) { return $default; }
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $value ) ); }
function wp_json_encode( $value, $flags = 0 ) { return json_encode( $value, $flags ); }
function wpautop( $value ) { return $value; }
function wp_kses_post( $value ) { return $value; }
function wp_strip_all_tags( $value ) { return strip_tags( (string) $value ); }
function current_time() { return '2026-07-22 12:00:00'; }
function wp_get_attachment_url() { return null; }
function wp_get_attachment_image_src() { return false; }
function wp_get_attachment_image_srcset() { return false; }
function get_post_meta() { return ''; }
function wp_get_attachment_thumb_url() { return ''; }
function trailingslashit( $value ) { return rtrim( $value, '/\\' ) . '/'; }
function user_trailingslashit( $value ) { return $value; }
function get_permalink() { return ''; }
function wp_delete_attachment( $id ) { $GLOBALS['deleted_attachments'][] = (int) $id; return true; }
function free_library_bump_public_cache_version() {}

class Free_Library_Database {
    public static function instance() { return new self(); }
    public function get_table_name( $name ) { return 'wp_free_library_' . $name; }
}

class FL_Lifecycle_DB {
    public $prefix = 'wp_';
    public $last_error = '';
    public $transaction_active = false;
    public $transaction_probe_unknown = false;
    private $transaction_savepoints = [];
    private $transaction_error_code = null;

    public $suppress_errors = false;
    public function suppress_errors( $value = true ) { $previous = $this->suppress_errors; $this->suppress_errors = $value; return $previous; }
    public $items = [];
    public $versions = [];
    public $media_sources = [];
    public $revisions = [];
    public $deletes = [];
    public $updates = [];
    public $queries = [];
    public $storage_operations = [];
    public $storage_busy = false;

    public function esc_like( $value ) { return $value; }
	public function prepare( $query, ...$args ) {
		foreach ( $args as $arg ) {
			$query = preg_replace_callback(
				'/%[ids]/',
				static function ( $match ) use ( $arg ) {
					if ( '%i' === $match[0] ) {
						return '`' . str_replace( '`', '``', (string) $arg ) . '`';
					}
					return '%d' === $match[0] ? (string) (int) $arg : "'" . addslashes( (string) $arg ) . "'";
				},
				$query,
				1
			);
		}
		return $query;
	}
    public function get_var( $query ) {
        if ( preg_match( "/SELECT GET_LOCK\('free_library_item_storage_(\d+)', (\d+)\)/", $query, $match ) ) {
            $this->storage_operations[] = [ 'acquire', (int) $match[1], (int) $match[2], $this->transaction_active ];
            return $this->storage_busy ? '0' : '1';
        }
        if ( preg_match( "/SELECT RELEASE_LOCK\('free_library_item_storage_(\d+)'\)/", $query, $match ) ) {
            $this->storage_operations[] = [ 'release', (int) $match[1], $this->transaction_active ];
            return '1';
        }
        if ( false !== strpos( $query, 'SHOW TABLES LIKE' ) && preg_match( "/LIKE '([^']+)'/", $query, $match ) ) {
            return in_array( $match[1], [ 'wp_iarf_lms_media_sources', 'wp_iarf_lms_course_revisions' ], true ) ? $match[1] : null;
        }
        return null;
    }
    public function get_row( $query, $output = null ) {
        if ( 'SHOW ERRORS LIMIT 1' === $query ) return null === $this->transaction_error_code ? null : [ 'Code' => $this->transaction_error_code ];
        if ( false !== strpos( $query, 'wp_free_library_items' ) && preg_match( '/WHERE id = (\d+)/', $query, $match ) ) {
            $row = $this->items[(int) $match[1]] ?? null;
            return $row ? ( $output === ARRAY_A ? $row : (object) $row ) : null;
        }
        return null;
    }
    public function get_results( $query, $output = null ) {
        if ( false !== strpos( $query, 'wp_iarf_lms_media_sources' ) ) {
            $ids = $this->ids_from_in( $query );
            return array_values( array_filter( $this->media_sources, static function( $row ) use ( $ids ) {
                return in_array( (int) $row['library_version_id'], $ids, true );
            } ) );
        }
        if ( false !== strpos( $query, 'wp_iarf_lms_course_revisions' ) ) return array_values( $this->revisions );
        if ( false !== strpos( $query, 'wp_free_library_item_versions' ) ) {
            $ids = $this->ids_from_in( $query );
            $rows = array_values( array_filter( $this->versions, static function( $row ) use ( $ids ) {
                return empty( $ids ) || in_array( (int) $row['id'], $ids, true );
            } ) );
            return $output === ARRAY_A ? $rows : array_map( static function( $row ) { return (object) $row; }, $rows );
        }
        return [];
    }
    public function get_col( $query ) {
        if ( false !== strpos( $query, 'wp_free_library_items' ) && false !== strpos( $query, 'parent_id' ) ) return [];
        if ( false !== strpos( $query, 'wp_free_library_item_versions' ) ) {
            $item_ids = $this->ids_from_in( $query );
            if ( empty( $item_ids ) && preg_match( '/item_id = (\d+)/', $query, $match ) ) $item_ids = [ (int) $match[1] ];
            return array_values( array_map( static function( $row ) { return (int) $row['id']; }, array_filter( $this->versions, static function( $row ) use ( $item_ids ) {
                return in_array( (int) $row['item_id'], $item_ids, true );
            } ) ) );
        }
        return [];
    }
    public function query( $query ) {
        $this->queries[] = $query;
        $this->last_error = '';
        if ( str_starts_with( $query, 'SAVEPOINT ' ) ) {
            if ( $this->transaction_probe_unknown ) { $this->last_error = 'fixture unavailable'; return false; }
            if ( $this->transaction_active ) $this->transaction_savepoints[ substr( $query, 10 ) ] = true;
            return 1;
        }
        if ( str_starts_with( $query, 'RELEASE SAVEPOINT ' ) ) {
            $name = substr( $query, 18 );
            if ( ! isset( $this->transaction_savepoints[ $name ] ) ) { $this->last_error = 'fixture missing savepoint'; $this->transaction_error_code = 1305; return false; }
            unset( $this->transaction_savepoints[ $name ] );
            return 1;
        }
        if ( 'START TRANSACTION' === $query ) $this->transaction_active = true;
        if ( in_array( $query, [ 'ROLLBACK', 'ROLLBACK AND NO CHAIN NO RELEASE' ], true ) || ( in_array( $query, [ 'COMMIT', 'COMMIT AND NO CHAIN NO RELEASE' ], true ) && empty( $this->fail_commit ) ) ) { $this->transaction_active = false; $this->transaction_savepoints = []; }

        return 1;
    }
    public function delete( $table, $where ) { $this->deletes[] = [ $table, $where ]; return 1; }
    public function update( $table, $data, $where, $format = null, $where_format = null ) { $this->updates[] = [ $table, $data, $where ]; return 1; }
    private function ids_from_in( $query ) {
        if ( ! preg_match( '/ IN \(([^)]+)\)/', $query, $match ) ) return [];
        return array_values( array_filter( array_map( 'intval', explode( ',', $match[1] ) ) ) );
    }
}

class Free_Library_Type_Registry { public static function is_container() { return false; } }
// Translation relatives come from the bibliography service; the items here have none.
class Free_Library_Bibliography_Service {
	public static function rights_from_extra( $extra ) {
		unset( $extra );
		return null;
	}

    public static function translation_relative_ids( int $item_id, string $group_id, bool $include_relations = true ) {
        unset( $item_id, $group_id, $include_relations );
        return array();
    }
}
class Free_Library_Localization_Service {
    public function is_playable_version( array $version ) {
        return 'ready' === ( $version['readiness_status'] ?? '' )
            && ( 'youtube' === ( $version['source_type'] ?? '' ) || ! empty( $version['playback_compatible'] ) );
    }
    public function decorate_item( array $data ) { $data['media_tracks'] = []; return $data; }
	/**
	 * Prepare the current passive read contract for the lifecycle fixture.
	 *
	 * @param array  $item_ids Selected item identifiers.
	 * @param string $requested_language Requested language.
	 * @param bool   $include_drafts Whether working data is included.
	 * @return array
	 */
	public function prepare_decoration_batch( array $item_ids, $requested_language = '', $include_drafts = false ) {
		unset( $item_ids, $requested_language );
		return array(
			'decorate'        => function ( array $data ) {
				return $this->decorate_item( $data );
			},
			'variant_enabled' => $include_drafts || free_library_variant_player_feature_enabled(),
		);
	}
}

/** Minimal v1 producer used to exercise the Library caller boundary. */
class IARF_LMS_Library_Authoring_Gateway {
    public const CONTRACT_VERSION = 1;
    public static $mode = 'working';
    public static $calls = [];

    public static function contract_version() { return 1; }

    public static function readiness() {
        return [
            'ready' => true,
            'status' => 'ready',
            'reason' => 'ready',
            'installed_db_version' => '1',
            'required_db_version' => '1',
            'contract_version' => 1,
        ];
    }

    public static function preflight_media_upload( $course_id, $entity_type, $entity_id, $role, $language_code, $timeline_group, $expected_revision, $user_id = null ) {
        unset( $course_id, $entity_type, $entity_id, $role, $language_code, $timeline_group, $expected_revision, $user_id );
        return [];
    }

    public static function authorize_working_media_read( $course_id, $library_version_id, $user_id = null ) {
        unset( $course_id, $library_version_id, $user_id );
        return [];
    }

    public static function inspect_library_reference_deletion( $version_ids, $item_ids = [] ) {
        self::$calls[] = [ array_values( $version_ids ), array_values( $item_ids ) ];
        if ( 'throw' === self::$mode ) throw new RuntimeException( 'reference lookup failed' );
        if ( 'malformed' === self::$mode ) return [ 'decision' => 'blocked' ];
        if ( 'unavailable' === self::$mode ) {
            return [
                'decision' => 'unavailable', 'reason' => 'degraded',
                'library_version_ids' => [], 'library_item_ids' => [],
                'working_media_source_ids' => [], 'working_media_track_ids' => [],
                'published_revision_ids' => [], 'published_course_ids' => [],
                'contract_version' => 1,
            ];
        }
        $empty = [
            'library_version_ids' => [], 'library_item_ids' => [],
            'working_media_source_ids' => [], 'working_media_track_ids' => [],
            'published_revision_ids' => [], 'published_course_ids' => [],
        ];
        if ( 'allow' === self::$mode ) {
            return array_merge( [ 'decision' => 'allow', 'reason' => 'no_references' ], $empty, [ 'contract_version' => 1 ] );
        }
        if ( 'item_only' === self::$mode ) {
            $empty['library_item_ids'] = array_values( array_intersect( [ 22 ], $item_ids ) );
        } elseif ( 'version_only' === self::$mode ) {
            $empty['library_version_ids'] = array_values( array_intersect( [ 201 ], $version_ids ) );
        } elseif ( 'mixed_assets' === self::$mode ) {
            $empty['library_version_ids'] = array_values( array_intersect( [ 201, 202 ], $version_ids ) );
            $empty['library_item_ids'] = array_values( array_intersect( [ 22 ], $item_ids ) );
        } elseif ( 'published' === self::$mode ) {
            $empty['library_version_ids'] = array_values( array_intersect( [ 201, 202 ], $version_ids ) );
            $empty['library_item_ids'] = array_values( array_intersect( [ 22 ], $item_ids ) );
            $empty['published_revision_ids'] = [ 301 ];
            $empty['published_course_ids'] = [ 55 ];
        } else {
            $empty['library_version_ids'] = array_values( array_intersect( [ 201 ], $version_ids ) );
            $empty['working_media_source_ids'] = [ 71 ];
            $empty['working_media_track_ids'] = [ 81 ];
        }
        return array_merge( [ 'decision' => 'blocked', 'reason' => 'lms_reference_exists' ], $empty, [ 'contract_version' => 1 ] );
    }

    public static function validate_recoverable_upload_claim( $claim ) {
        unset( $claim );
        return [];
    }

    public static function authorize_library_operation( $action, $user_id = null ) {
        unset( $action, $user_id );
        return [];
    }
}

function lifecycle_assert( $condition, $message ) {
    if ( ! $condition ) { fwrite( STDERR, "FAIL: {$message}\n" ); exit( 1 ); }
}
function lifecycle_assert_reference_error( $result, $expected, $label ) {
    lifecycle_assert( is_wp_error( $result ) && 'library_media_referenced_by_lms' === $result->get_error_code(), "{$label} must preserve the established LMS-reference refusal." );
    lifecycle_assert( $expected === $result->get_error_data(), "{$label} must expose exactly status 409 and the six bounded reference arrays." );
}
function lifecycle_reset_reference_effects( $db ) {
    $db->transaction_active = false;
    $db->transaction_probe_unknown = false;
    $db->suppress_errors = true;
    $db->queries = [];
    $db->deletes = [];
    $db->updates = [];
    $db->storage_operations = [];
    $db->storage_busy = false;
    $GLOBALS['deleted_attachments'] = [];
}
/**
 * Prove the exact closed control protocol without reference mutations.
 *
 * @param object $db Synthetic connection.
 * @param string $label Fixed assertion label.
 * @param string $expected_transaction_controls Closed protocol selector.
 * @return void
 */
function lifecycle_assert_no_reference_mutations( $db, $label, $expected_transaction_controls = 'none' ) {
	$transaction_queries        = array_values(
		array_filter(
			$db->queries,
			static function ( $sql ) {
				return 1 === preg_match( '/^\s*(?:START\s+TRANSACTION|BEGIN|COMMIT|ROLLBACK|SAVEPOINT\b|RELEASE\s+SAVEPOINT\b)/i', $sql );
			}
		)
	);
	$dml_queries                = array_values(
		array_filter(
			$db->queries,
			static function ( $sql ) {
				return 1 === preg_match( '/^\s*(?:INSERT\b|UPDATE\b|DELETE\b|REPLACE\b|TRUNCATE\b)/i', $sql );
			}
		)
	);
	$transaction_controls_valid = array() === $transaction_queries;
	if ( 'idle_probe' === $expected_transaction_controls ) {
		$transaction_controls_valid = 2 === count( $transaction_queries )
			&& 1 === preg_match( '/^SAVEPOINT free_library_command_guard_([a-f0-9]{32})$/', $transaction_queries[0], $savepoint_match )
			&& 1 === preg_match( '/^RELEASE SAVEPOINT free_library_command_guard_([a-f0-9]{32})$/', $transaction_queries[1], $release_match )
			&& $savepoint_match[1] === $release_match[1];
	} elseif ( 'owned_rollback' === $expected_transaction_controls ) {
		$transaction_controls_valid = 10 === count( $transaction_queries )
			&& 'START TRANSACTION' === $transaction_queries[2]
			&& 'ROLLBACK AND NO CHAIN NO RELEASE' === $transaction_queries[7];
		foreach ( array( 0, 3, 5, 8 ) as $probe_offset ) {
			$transaction_controls_valid = $transaction_controls_valid
				&& 1 === preg_match( '/^SAVEPOINT free_library_command_guard_([a-f0-9]{32})$/', $transaction_queries[ $probe_offset ] ?? '', $savepoint_match )
				&& 1 === preg_match( '/^RELEASE SAVEPOINT free_library_command_guard_([a-f0-9]{32})$/', $transaction_queries[ $probe_offset + 1 ] ?? '', $release_match )
				&& $savepoint_match[1] === $release_match[1];
		}
	}
	lifecycle_assert( $transaction_controls_valid && false === $db->transaction_active, "{$label} must retain the exact expected transaction-control protocol. Observed controls: " . wp_json_encode( $transaction_queries ) );
	lifecycle_assert( array() === $dml_queries && array() === $db->deletes && array() === $db->updates && array() === $db->storage_operations && empty( $GLOBALS['deleted_attachments'] ), "{$label} must not perform DML, acquire advisory/storage locks or delete an attachment." );
	lifecycle_assert( true === $db->suppress_errors, "{$label} must restore database error-suppression state." );
}

require_once dirname( __DIR__ ) . '/free-library/includes/free-library-helpers.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-lms-authoring-adapter.php';
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-media-service.php';
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-item-write-service.php';
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-media-storage-migration.php';
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-item-read-service.php';

$db = new FL_Lifecycle_DB();
$db->items[22] = [
    'id'=>22, 'parent_id'=>0, 'lms_mode'=>0, 'extra_data'=>json_encode([ 'lms_course_id'=>55, 'lms_sync_mode'=>'linked' ]),
    'author_id'=>1, 'status'=>'publish', 'visibility'=>'public', 'access_level'=>'default',
];
$db->versions = [
    [ 'id'=>201, 'item_id'=>22, 'source_type'=>'youtube', 'source_value'=>'abcdefghijk', 'provider_managed'=>1 ],
    [ 'id'=>202, 'item_id'=>22, 'source_type'=>'local_file', 'source_value'=>'captions/pl.vtt', 'provider_managed'=>1 ],
];
$GLOBALS['wpdb'] = $db;

$projected = (object) [ 'id'=>99, 'lms_mode'=>1, 'extra_data'=>json_encode([ 'lms_course_id'=>55 ]) ];
$linked = (object) $db->items[22];
lifecycle_assert( is_wp_error( free_library_assert_item_library_writable( $projected ) ), 'LMS-owned projections must be read-only.' );
lifecycle_assert( true === free_library_assert_item_library_writable( $linked ), 'A linked standalone Library item must remain editable.' );

$media_ref = new ReflectionClass( 'Free_Library_Media_Service' );
$media = $media_ref->newInstanceWithoutConstructor();
$db->media_sources = [ [ 'id'=>71, 'track_id'=>81, 'library_version_id'=>201 ] ];
$working = $media->assert_versions_deletable( [201], [] );
lifecycle_assert( is_wp_error( $working ) && 'library_media_referenced_by_lms' === $working->get_error_code(), 'A working LMS media source must block version deletion.' );
lifecycle_assert( [ [ 201 ], [] ] === IARF_LMS_Library_Authoring_Gateway::$calls[0], 'Reference deletion passes the bounded version/item projections to the adapter.' );

$db->media_sources = [];
$db->revisions = [ [
    'id'=>301, 'course_id'=>55, 'revision_state'=>'superseded', 'published_at'=>'2026-07-20 10:00:00',
    'payload'=>json_encode([
        'course'=>[ 'library_item_id'=>22 ],
        'syllabus'=>[[ 'file_version_id'=>201, 'subtitle_version_id'=>202 ]],
        'media_tracks'=>[[ 'sources'=>[[ 'library_version_id'=>201 ]] ]],
    ]),
] ];
IARF_LMS_Library_Authoring_Gateway::$mode = 'published';
foreach ( [201,202] as $published_version_id ) {
    $published = $media->assert_versions_deletable( [$published_version_id], [] );
    lifecycle_assert( is_wp_error( $published ), 'Published video and subtitle version references must block deletion.' );
}
$published_item = $media->assert_versions_deletable( [], [22] );
lifecycle_assert( is_wp_error( $published_item ), 'A published Library item identity must block item deletion.' );
lifecycle_assert( [ [], [ 22 ] ] === IARF_LMS_Library_Authoring_Gateway::$calls[3], 'Item deletion passes an empty version projection and the requested item projection.' );
$published_data = $published_item->get_error_data();
lifecycle_assert( [ 'status', 'library_version_ids', 'library_item_ids', 'working_media_source_ids', 'working_media_track_ids', 'published_revision_ids', 'published_course_ids' ] === array_keys( $published_data ), 'Blocked deletion exposes exactly the six bounded reference arrays and status.' );
lifecycle_assert( ! array_key_exists( 'source', $published_data ) && ! array_key_exists( 'database_error', $published_data ), 'Blocked and failed deletion responses do not expose adapter or raw database details.' );
lifecycle_assert( [ 301 ] === $published_data['published_revision_ids'] && [ 55 ] === $published_data['published_course_ids'], 'Published blocker IDs are projected without local table reshaping.' );

IARF_LMS_Library_Authoring_Gateway::$mode = 'allow';
lifecycle_assert( true === $media->assert_versions_deletable( [201], [22] ), 'An explicit adapter allow decision permits deletion.' );

$db->deletes = [];
foreach ( [ 'unavailable', 'malformed', 'throw' ] as $mode ) {
    IARF_LMS_Library_Authoring_Gateway::$mode = $mode;
    $failed = $media->delete_versions( [201], 22 );
    lifecycle_assert( is_wp_error( $failed ) && 'library_lms_reference_check_failed' === $failed->get_error_code(), "{$mode} adapter result must stop deletion before mutation." );
    $failed_data = $failed->get_error_data();
    lifecycle_assert( 503 === ( $failed_data['status'] ?? 0 ) && ! array_key_exists( 'database_error', $failed_data ), "{$mode} adapter result must use the bounded 503 error envelope." );
}
lifecycle_assert( empty( $db->deletes ), 'Unavailable or malformed adapter results must not tombstone provider/database assets.' );
IARF_LMS_Library_Authoring_Gateway::$mode = 'working';

$db->deletes = [];
$blocked_delete = $media->delete_versions( [201], 22 );
lifecycle_assert( is_wp_error( $blocked_delete ) && empty( $db->deletes ), 'Blocked version deletion must not touch provider or database assets.' );
$blocked_all = $media->delete_all_media_for_item( 22 );
lifecycle_assert( is_wp_error( $blocked_all ) && 'library_media_referenced_by_lms' === $blocked_all->get_error_code() && empty( $db->deletes ), 'delete_all_media_for_item must propagate the LMS reference failure.' );
lifecycle_assert( ! $db->transaction_active && in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $db->queries, true ), 'An owned LMS reference refusal rolls back the media transaction without mutation.' );

class FL_Failing_Media_Service {
    public function assert_versions_deletable() { return true; }
    public function delete_all_media_for_item() { return new WP_Error( 'media_delete_blocked', 'Blocked.' ); }
}
$db->revisions = [];
$write_ref = new ReflectionClass( 'Free_Library_Item_Write_Service' );
$writer = $write_ref->newInstanceWithoutConstructor();
$media_property = $write_ref->getProperty( 'media_service' );
$media_property->setValue( $writer, new FL_Failing_Media_Service() );
$db->deletes = [];
$GLOBALS['deleted_attachments'] = [];
$media_property->setValue( $writer, $media );
$db->storage_operations = [];
$reference_blocked_item = $writer->delete_item( 22, true );
lifecycle_assert( is_wp_error( $reference_blocked_item ) && 'library_media_referenced_by_lms' === $reference_blocked_item->get_error_code() && [] === $db->storage_operations && empty( $db->deletes ), 'An LMS reference refusal precedes shared advisory admission and all item mutation.' );
$media_property->setValue( $writer, new FL_Failing_Media_Service() );
$db->storage_busy = true;
$db->storage_operations = [];
$db->queries = [];
$busy_item_delete = $writer->delete_item( 22, true );
lifecycle_assert( is_wp_error( $busy_item_delete ) && 'free_library_item_storage_busy' === $busy_item_delete->get_error_code() && [ [ 'acquire', 22, 0, false ] ] === $db->storage_operations, 'Whole-item deletion uses the real nonwaiting shared storage helper.' );
lifecycle_assert( empty( $db->deletes ) && ! in_array( 'START TRANSACTION', $db->queries, true ), 'Busy storage refuses item deletion before a transaction or row mutation.' );
$db->storage_busy = false;
$db->storage_operations = [];
$db->queries = [];
$item_delete = $writer->delete_item( 22, true );
lifecycle_assert( is_wp_error( $item_delete ) && 'media_delete_blocked' === $item_delete->get_error_code(), 'delete_item must return the media deletion error.' );
lifecycle_assert( empty( $db->deletes ) && empty( $GLOBALS['deleted_attachments'] ), 'A media deletion failure must abort item/thumbnail deletion.' );
lifecycle_assert( [ [ 'acquire', 22, 0, false ], [ 'release', 22, false ] ] === $db->storage_operations && in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $db->queries, true ), 'The shared item advisory survives staging refusal and releases after owned rollback.' );

$media_source = file_get_contents( dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-media-service.php' );
$reference_start = strpos( $media_source, 'public function assert_versions_deletable' );
$reference_end = strpos( $media_source, 'private function assert_no_surviving_derived_versions', $reference_start );
$reference_method = substr( $media_source, $reference_start, $reference_end - $reference_start );
lifecycle_assert( false === strpos( $reference_method, 'iarf_lms_media_sources' ) && false === strpos( $reference_method, 'iarf_lms_course_revisions' ), 'Migrated deletion caller no longer reads Network reference tables directly.' );
$lineage_position = strpos( $reference_method, 'assert_no_surviving_derived_versions' );
$subtitle_position = strpos( $reference_method, 'assert_lms_source_subtitle_revision_versions_retained' );
$adapter_position = strpos( $reference_method, 'inspect_library_reference_deletion' );
lifecycle_assert( false !== $lineage_position && false !== $subtitle_position && false !== $adapter_position && $lineage_position < $subtitle_position && $subtitle_position < $adapter_position, 'Library lineage and subtitle-history guards precede the LMS adapter call.' );

$read_ref = new ReflectionClass( 'Free_Library_Item_Read_Service' );
$reader = $read_ref->newInstanceWithoutConstructor();
$format = $read_ref->getMethod( 'format_item_response' );
$public_item = (object) array_merge( $db->items[22], [
    'title'=>'Public item', 'description'=>'Description', 'slug'=>'public-item', 'sharing_token'=>'',
    'publisher'=>'', 'container_title'=>'', 'identifier_1'=>'', 'identifier_2'=>'', 'part_detail_1'=>'',
    'part_detail_2'=>'', 'extent'=>'', 'date_display'=>'', 'translation_group_id'=>null, 'language_code'=>'en',
    'book_language'=>'English', 'thumbnail_path'=>'', 'thumbnail_id'=>0, 'thumbnail_gdrive_id'=>'', 'og_image_path'=>'',
    'is_recommendation'=>0, 'is_unlisted'=>0, 'post_to_activity'=>0, 'item_author'=>'',
] );
$public = $format->invoke( $reader, $public_item, [], [
    [ 'id'=>401, 'file_type'=>'video', 'source_type'=>'youtube', 'source_value'=>'abcdefghijk', 'is_encrypted'=>0, 'original_filename'=>'', 'language_code'=>'en', 'variant_label'=>'', 'version_role'=>'main', 'is_primary'=>1, 'timeline_group'=>'original', 'readiness_status'=>'processing', 'playback_compatible'=>1, 'provider_managed'=>0 ],
    [ 'id'=>402, 'file_type'=>'text/vtt', 'source_type'=>'local_file', 'source_value'=>'captions/pl.vtt', 'is_encrypted'=>0, 'original_filename'=>'pl.vtt', 'language_code'=>'pl', 'variant_label'=>'', 'version_role'=>'subtitle', 'is_primary'=>0, 'timeline_group'=>'original', 'readiness_status'=>'failed', 'playback_compatible'=>1, 'provider_managed'=>1 ],
    [ 'id'=>403, 'file_type'=>'video', 'source_type'=>'youtube', 'source_value'=>'undefined', 'is_encrypted'=>0, 'original_filename'=>'', 'language_code'=>'en', 'variant_label'=>'', 'version_role'=>'main', 'is_primary'=>0, 'timeline_group'=>'original', 'readiness_status'=>'ready', 'playback_compatible'=>1, 'provider_managed'=>0 ],
    [ 'id'=>404, 'file_type'=>'application/pdf', 'source_type'=>'local_file', 'source_value'=>'not-a-caption.pdf', 'is_encrypted'=>0, 'original_filename'=>'not-a-caption.pdf', 'language_code'=>'pl', 'variant_label'=>'', 'version_role'=>'subtitle', 'is_primary'=>0, 'timeline_group'=>'original', 'readiness_status'=>'ready', 'playback_compatible'=>0, 'provider_managed'=>1 ],
], [], [], [], null, '', 'en' );
lifecycle_assert( [] === $public['versions'] && [] === $public['assets'] && [] === $public['subtitles'], 'Public responses must redact every unready or role-invalid version.' );
foreach ( [ 'source_url', 'download_url', 'source_type', 'source_value', 'youtube_id', 'subtitle_source_type', 'subtitle_source_value' ] as $field ) {
    lifecycle_assert( null === $public[$field], "{$field} must be null when no valid ready source exists." );
}
lifecycle_assert( false === strpos( json_encode( $public ), 'abcdefghijk' ), 'Processing provider IDs must never leak into a public response.' );

// Exercise the real native savepoint transaction probe, rather than a probe stub.
$guard_previous_db = $GLOBALS['wpdb'];
$guard_previous_mode = IARF_LMS_Library_Authoring_Gateway::$mode;
IARF_LMS_Library_Authoring_Gateway::$mode = 'allow';
foreach ( [ 'active', 'unknown' ] as $guard_mode ) {
    $guard_db = new FL_Lifecycle_DB();
    $GLOBALS['wpdb'] = $guard_db;
    $guard_db->transaction_active = 'active' === $guard_mode;
    $guard_db->transaction_probe_unknown = 'unknown' === $guard_mode;
    $guard_result = $media->delete_versions( [999], 10 );
    lifecycle_assert( is_wp_error( $guard_result ) && 'library_media_delete_transaction_failed' === $guard_result->get_error_code() && 500 === $guard_result->get_error_data()['status'], 'An active or unknown caller transaction refuses owned media deletion.' );
    $guard_queries = $guard_db->queries;
    lifecycle_assert( [] === array_values( array_filter( $guard_queries, static function( $sql ) { return in_array( $sql, [ 'START TRANSACTION', 'COMMIT', 'ROLLBACK', 'COMMIT AND NO CHAIN NO RELEASE', 'ROLLBACK AND NO CHAIN NO RELEASE' ], true ); } ) ), 'Transaction refusal never starts, commits or rolls back caller work.' );
    lifecycle_assert( ( 'active' === $guard_mode ) === $guard_db->transaction_active, 'Transaction refusal preserves caller ownership.' );
    lifecycle_assert( [] === $guard_db->versions && [] === $guard_db->deletes, 'Transaction refusal performs no media/provider mutation.' );
    $guard_before_empty = count( $guard_db->queries );
    lifecycle_assert( true === $media->delete_versions( [], 10 ) && [] === $media->delete_versions( [], 10, true ) && $guard_before_empty === count( $guard_db->queries ), 'Empty normalized IDs retain original result without transaction probing.' );
}
$guard_db = new FL_Lifecycle_DB();
$GLOBALS['wpdb'] = $guard_db;
$guard_db->transaction_active = true;
$guard_result = $media->delete_versions( [999], 10, true );
lifecycle_assert( [] === $guard_result && $guard_db->transaction_active && [] === $guard_db->queries, 'Explicit deferred deletion retains caller-owned staging without automatic transaction work.' );
$guard_db = new FL_Lifecycle_DB();
$GLOBALS['wpdb'] = $guard_db;
lifecycle_assert( true === $media->delete_versions( [999], 10 ) && ! $guard_db->transaction_active, 'Clean autocommit still permits normal owned deletion.' );
lifecycle_assert( in_array( 'START TRANSACTION', $guard_db->queries, true ) && in_array( 'COMMIT AND NO CHAIN NO RELEASE', $guard_db->queries, true ), 'Autocommit deletion owns its established start/commit sequence after a real savepoint absence proof.' );
$GLOBALS['wpdb'] = $guard_previous_db;
IARF_LMS_Library_Authoring_Gateway::$mode = $guard_previous_mode;

$media_property->setValue( $writer, $media );
$reference_error_base = [
    'status' => 409,
    'library_version_ids' => [],
    'library_item_ids' => [],
    'working_media_source_ids' => [],
    'working_media_track_ids' => [],
    'published_revision_ids' => [],
    'published_course_ids' => [],
];

IARF_LMS_Library_Authoring_Gateway::$mode = 'item_only';
lifecycle_reset_reference_effects( $db );
$item_only_expected = array_merge( $reference_error_base, [ 'library_item_ids' => [ 22 ] ] );
$item_only_media = $media->assert_versions_deletable( [], [ 22 ] );
lifecycle_assert_reference_error( $item_only_media, $item_only_expected, 'Item-only Media refusal with an empty version request' );
lifecycle_assert_no_reference_mutations( $db, 'Item-only Media refusal with an empty version request' );

lifecycle_reset_reference_effects( $db );
$item_only_delete = $writer->delete_item( 22, true );
lifecycle_assert_reference_error( $item_only_delete, $item_only_expected, 'Item-only delete_item refusal' );
lifecycle_assert_no_reference_mutations( $db, 'Item-only delete_item refusal', 'idle_probe' );

IARF_LMS_Library_Authoring_Gateway::$mode = 'version_only';
lifecycle_reset_reference_effects( $db );
$version_only_expected = array_merge( $reference_error_base, [ 'library_version_ids' => [ 201 ] ] );
$version_only_versions_before = $db->versions;
$version_only_items_before = $db->items;
$version_only_delete = $media->delete_versions( [ 201 ], 22 );
lifecycle_assert_reference_error( $version_only_delete, $version_only_expected, 'Version-only delete_versions refusal' );
lifecycle_assert_no_reference_mutations( $db, 'Version-only delete_versions refusal', 'owned_rollback' );
lifecycle_assert( $version_only_versions_before === $db->versions && $version_only_items_before === $db->items, 'Version-only refusal preserves the existing fake item and version preimages.' );

IARF_LMS_Library_Authoring_Gateway::$mode = 'mixed_assets';
lifecycle_reset_reference_effects( $db );
$mixed_expected = array_merge( $reference_error_base, [
    'library_version_ids' => [ 201, 202 ],
    'library_item_ids' => [ 22 ],
] );
$mixed_block = $media->assert_versions_deletable( [ 202, 201, 202 ], [ 22, 22 ] );
lifecycle_assert_reference_error( $mixed_block, $mixed_expected, 'Mixed-asset Media refusal' );
lifecycle_assert( [ [ 201, 202 ], [ 22 ] ] === IARF_LMS_Library_Authoring_Gateway::$calls[ count( IARF_LMS_Library_Authoring_Gateway::$calls ) - 1 ], 'Mixed-asset references pass exact sorted and deduplicated requested identities to the adapter.' );
lifecycle_assert_no_reference_mutations( $db, 'Mixed-asset Media refusal' );

IARF_LMS_Library_Authoring_Gateway::$mode = $guard_previous_mode;

fwrite( STDOUT, "LMS reference/deletion/read-boundary tests passed.\n" );

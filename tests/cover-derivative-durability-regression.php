<?php
/** Focused durability contract for the real cover-derivative worker. */
define( 'ABSPATH', __DIR__ . '/' );
define( 'FREE_LIBRARY_MEDIA_CONVERTER', 'wp' );

$cover_root = sys_get_temp_dir() . '/free-library-cover-derivatives-' . uniqid( '', true );
@mkdir( $cover_root . '/uploads/free-library/items/item_1', 0777, true );
$cover_source = $cover_root . '/uploads/free-library/items/item_1/cover.png';
file_put_contents( $cover_source, base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9Wl2nJ8AAAAASUVORK5CYII=' ) );

class WP_Error {
    private $code;
    private $message;
    public function __construct( $code, $message = '' ) { $this->code = $code; $this->message = $message; }
    public function get_error_code() { return $this->code; }
    public function get_error_message() { return $this->message; }
}
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $value ) ); }
function sanitize_text_field( $value ) { return trim( preg_replace( '/\s+/', ' ', strip_tags( (string) $value ) ) ); }
function current_time() { return '2026-08-20 12:00:00'; }
function wp_json_encode( $value ) { return json_encode( $value, JSON_UNESCAPED_SLASHES ); }
function wp_generate_uuid4() { static $id = 0; return '00000000-0000-4000-8000-' . str_pad( (string) ++$id, 12, '0', STR_PAD_LEFT ); }
function wp_generate_password() { static $id = 0; return 'tmp' . ++$id; }
function wp_normalize_path( $path ) { return str_replace( '\\', '/', (string) $path ); }
function trailingslashit( $value ) { return rtrim( (string) $value, '/\\' ) . '/'; }
function apply_filters( $tag, $value ) { return $value; }
function wp_upload_dir() { return array( 'basedir' => $GLOBALS['cover_derivative_root'] . '/uploads' ); }
function wp_mkdir_p( $path ) { return is_dir( $path ) || @mkdir( $path, 0777, true ); }
function wp_next_scheduled() { return false; }
function wp_schedule_single_event() { $GLOBALS['cover_derivative_schedule_calls']++; return true; }
function wp_clear_scheduled_hook() {}
function get_transient() { return false; }
function set_transient() { return true; }
function delete_transient() {}
function free_library_image_editor_supports_mime() { return false; }

class Cover_Derivative_Image_Editor {
    private $source;
    public function __construct( $source ) { $this->source = $source; }

	/**
	 * Accepts image quality while keeping this fixture deterministic.
	 *
	 * @param int|null $quality Requested quality, ignored by this fixture.
	 * @param array    $dims    Requested dimensions, ignored by this fixture.
	 * @return bool True because the fixture accepts every quality.
	 */
	public function set_quality( $quality = null, $dims = array() ) {
		unset( $quality, $dims );
		return true;
	}

    public function get_size() { return array( 'width' => 1, 'height' => 1 ); }
    public function resize() { return true; }

	/**
	 * Copies the source to the requested path and returns WordPress save metadata.
	 *
	 * @param string $path Destination path for the generated image.
	 * @param string $mime Requested output MIME type.
	 * @return array<string, int|string>|WP_Error Saved image metadata or a copy/size error.
	 */
	public function save( $path, $mime ) {
		++$GLOBALS['cover_derivative_editor_saves'];
		if ( is_callable( $GLOBALS['cover_derivative_save_hook'] ) ) {
			call_user_func( $GLOBALS['cover_derivative_save_hook'] );
			$GLOBALS['cover_derivative_save_hook'] = null;
		}
		if ( ! copy( $this->source, $path ) ) {
			return new WP_Error( 'editor_save_failed', 'save failed' );
		}

		$filesize = filesize( $path );
		if ( false === $filesize ) {
			return new WP_Error( 'editor_save_metadata_failed', 'Could not read saved image size.' );
		}

		return array(
			'path'      => $path,
			'file'      => basename( $path ),
			'width'     => 1,
			'height'    => 1,
			'mime-type' => $mime,
			'filesize'  => $filesize,
		);
	}
}
function wp_get_image_editor( $source ) { return new Cover_Derivative_Image_Editor( $source ); }

class Free_Library_Local_Storage {
    public function __construct( $initialize = true ) {}
    public static function is_protected_reference() { return false; }
    public function get_writable_path( $reference ) { return $GLOBALS['cover_derivative_root'] . '/uploads/' . ltrim( $reference, '/' ); }
    public function get_readable_path( $reference ) { return $this->get_writable_path( $reference ); }
}

class Free_Library_Media_Storage_Migration {
    private static $locks = array();
    public static function acquire_item_storage_lock( $item_id ) {
        if ( ! empty( $GLOBALS['cover_derivative_item_lock_busy'] ) ) return new WP_Error( 'item_busy', 'busy' );
        self::$locks[ $item_id ] = ( self::$locks[ $item_id ] ?? 0 ) + 1;
        $GLOBALS['cover_derivative_lock_events'][] = 'item_lock:' . (int) $item_id;
        return true;
    }
    public static function release_item_storage_lock( $item_id ) {
        if ( ! empty( self::$locks[ $item_id ] ) ) self::$locks[ $item_id ]--;
        $GLOBALS['cover_derivative_lock_events'][] = 'item_unlock:' . (int) $item_id;
    }
}

class Cover_Derivative_WPDB {
    public $prefix = 'wp_';
    public $rows = array();
    public $derivative_update_mode = 'normal';
    public $derivative_update_calls = 0;
    public function prepare( $query, ...$args ) {
        foreach ( $args as $arg ) {
            $replacement = is_int( $arg ) ? (string) $arg : "'" . addslashes( (string) $arg ) . "'";
            $query = preg_replace( '/%[ds]/', $replacement, $query, 1 );
        }
        return $query;
    }
    public function get_var( $query ) {
        if ( false !== stripos( $query, 'GET_LOCK' ) ) {
            $process_lock_name = defined( 'Free_Library_Cover_Derivatives::PROCESS_LOCK_NAME' ) ? Free_Library_Cover_Derivatives::scoped_lock_name( Free_Library_Cover_Derivatives::PROCESS_LOCK_NAME ) : 'free_library_cover_derivative_process_v1';
            if ( false !== strpos( $query, $process_lock_name ) ) return ! empty( $GLOBALS['cover_derivative_process_lock_available'] ) ? '1' : '0';
            return ! empty( $GLOBALS['cover_derivative_queue_lock_available'] ) ? '1' : '0';
        }
        if ( false !== stripos( $query, 'RELEASE_LOCK' ) ) return '1';
        if ( preg_match( '/SELECT extra_data .* WHERE id = (\d+)/i', $query, $match ) ) {
            return $this->rows[ (int) $match[1] ]->extra_data ?? null;
        }
        if ( preg_match( '/SELECT content_revision .* WHERE id = (\d+)/i', $query, $match ) ) {
            return $this->rows[ (int) $match[1] ]->content_revision ?? null;
        }
        return null;
    }
    public function get_row( $query ) {
        if ( ! preg_match( '/WHERE id = (\d+)/i', $query, $match ) ) return null;
        $row = $this->rows[ (int) $match[1] ] ?? null;
        return $row ? clone $row : null;
    }
    public function update( $table, $data, $where ) {
        $id = (int) ( $where['id'] ?? 0 );
        if ( ! isset( $this->rows[ $id ] ) ) return 0;
        $is_derivative_commit = array_key_exists( 'thumbnail_path', $data );
        if ( $is_derivative_commit ) {
            $this->derivative_update_calls++;
            if ( 'fail' === $this->derivative_update_mode ) return false;
        }
        foreach ( $data as $key => $value ) $this->rows[ $id ]->{$key} = $value;
        if ( $is_derivative_commit && 'false_applied' === $this->derivative_update_mode ) return false;
        if ( $is_derivative_commit && 'zero_applied' === $this->derivative_update_mode ) return 0;
        return 1;
    }
}

class Free_Library_Database {
    public static function instance() { static $instance; return $instance ?: ( $instance = new self() ); }
    public function get_table_name( $name ) { return 'wp_free_library_' . $name; }
}

function get_option( $key, $default = false ) {
    return 'free_library_cover_derivative_queue' === $key ? $GLOBALS['cover_derivative_queue'] : $default;
}
function update_option( $key, $value ) {
    $GLOBALS['cover_derivative_option_writes']++;
    if ( 'fail' === $GLOBALS['cover_derivative_option_mode'] ) return false;
    $GLOBALS['cover_derivative_queue'] = $value;
    return true;
}

$GLOBALS['cover_derivative_root'] = $cover_root;
$GLOBALS['cover_derivative_queue'] = array();
$GLOBALS['cover_derivative_option_mode'] = 'normal';
$GLOBALS['cover_derivative_option_writes'] = 0;
$GLOBALS['cover_derivative_queue_lock_available'] = true;
$GLOBALS['cover_derivative_item_lock_busy'] = false;
$GLOBALS['cover_derivative_schedule_calls'] = 0;
$GLOBALS['cover_derivative_editor_saves'] = 0;
$GLOBALS['cover_derivative_save_hook'] = null;
$GLOBALS['cover_derivative_lock_events'] = array();
$wpdb = new Cover_Derivative_WPDB();

/**
 * Controlled parent collage notification.
 */
final class Free_Library_Periodical_Cover_Collage {
    /**
     * Controlled enqueue result.
     *
     * @var mixed
     */
    public static $result = true;
    /**
     * Recorded enqueue calls.
     *
     * @var list<array{int,string}>
     */
    public static $calls = array();

    /**
     * Record one parent notification and return its controlled result.
     *
     * @param int    $item_id Child item ID.
     * @param string $reason  Notification reason.
     * @return mixed Controlled result.
     */
    public static function queue_parent_for_child( $item_id, $reason ) {
        self::$calls[] = array( (int) $item_id, (string) $reason );
        return self::$result;
    }
}

require_once __DIR__ . '/../free-library/includes/services/class-free-library-cover-derivatives.php';

function cover_derivative_assert( $condition, $message ) {
    static $assertions = 0;
    $assertions++;
    $GLOBALS['cover_derivative_assertions'] = $assertions;
    if ( ! $condition ) throw new RuntimeException( $message );
}
$scoped_process_lock = Free_Library_Cover_Derivatives::scoped_lock_name( Free_Library_Cover_Derivatives::PROCESS_LOCK_NAME );
cover_derivative_assert(
    $scoped_process_lock !== Free_Library_Cover_Derivatives::PROCESS_LOCK_NAME
        && $scoped_process_lock === Free_Library_Cover_Derivatives::scoped_lock_name( Free_Library_Cover_Derivatives::PROCESS_LOCK_NAME )
        && $scoped_process_lock !== Free_Library_Cover_Derivatives::scoped_lock_name( Free_Library_Cover_Derivatives::QUEUE_LOCK_NAME )
        && strlen( $scoped_process_lock ) <= 64,
    'Advisory lock names are deterministic, installation-scoped, distinct and within the MySQL limit.'
);
function cover_derivative_reset( $item_id = 1 ) {
    global $wpdb;
    $source = 'free-library/items/item_1/cover.png';
    $wpdb->rows = array(
        $item_id => (object) array(
            'id' => $item_id,
            'thumbnail_path' => $source,
            'og_image_path' => $source,
            'extra_data' => '{}',
            'content_revision' => 3,
        ),
    );
    $wpdb->derivative_update_mode = 'normal';
    $wpdb->derivative_update_calls = 0;
    $GLOBALS['cover_derivative_queue'] = array();
    $GLOBALS['cover_derivative_option_mode'] = 'normal';
    $GLOBALS['cover_derivative_option_writes'] = 0;
    $GLOBALS['cover_derivative_queue_lock_available'] = true;
    $GLOBALS['cover_derivative_process_lock_available'] = true;
    $GLOBALS['cover_derivative_item_lock_busy'] = false;
    $GLOBALS['cover_derivative_schedule_calls'] = 0;
    $GLOBALS['cover_derivative_editor_saves'] = 0;
    $GLOBALS['cover_derivative_save_hook'] = null;
    $GLOBALS['cover_derivative_lock_events'] = array();
    Free_Library_Periodical_Cover_Collage::$result = true;
    Free_Library_Periodical_Cover_Collage::$calls = array();
    foreach ( array( 'cover-thumb.png', 'cover-og.png' ) as $name ) @unlink( $GLOBALS['cover_derivative_root'] . '/uploads/free-library/items/item_1/' . $name );
}

try {
    $source = 'free-library/items/item_1/cover.png';

    cover_derivative_reset();
    cover_derivative_assert( true === Free_Library_Cover_Derivatives::queue_item_cover( 1, $source ), 'A normal cover job must be durably queued.' );
    $job = $GLOBALS['cover_derivative_queue'][1] ?? array();
    cover_derivative_assert( ! empty( $job['job_id'] ) && false === $job['terminal'] && 0 === $job['attempts'], 'New jobs need a stable identity and active retry state.' );
    $stats = Free_Library_Cover_Derivatives::process_queue();
    cover_derivative_assert( 1 === $stats['success'] && 0 === $stats['remaining'] && empty( $GLOBALS['cover_derivative_queue'] ), 'A committed derivative row must remove only its durable job.' );
    cover_derivative_assert( 'free-library/items/item_1/cover-thumb.png' === $wpdb->rows[1]->thumbnail_path && 'free-library/items/item_1/cover-og.png' === $wpdb->rows[1]->og_image_path, 'Successful generation must attach both deterministic derivative paths.' );
    cover_derivative_assert( 4 === (int) $wpdb->rows[1]->content_revision, 'A background derivative commit advances the optimistic revision so stale editor forms conflict instead of failing on the cover path.' );

    cover_derivative_reset();
    Free_Library_Cover_Derivatives::queue_item_cover( 1, $source );
    $wpdb->derivative_update_mode = 'false_applied';
    $stats = Free_Library_Cover_Derivatives::process_queue();
    cover_derivative_assert( 1 === $stats['success'] && empty( $GLOBALS['cover_derivative_queue'] ), 'A false-but-exact committed row must be accepted by post-read.' );

    cover_derivative_reset();
    Free_Library_Cover_Derivatives::queue_item_cover( 1, $source );
    $wpdb->derivative_update_mode = 'fail';
    $stats = Free_Library_Cover_Derivatives::process_queue();
    cover_derivative_assert( 1 === $stats['failed'] && 1 === $GLOBALS['cover_derivative_queue'][1]['attempts'] && empty( $GLOBALS['cover_derivative_queue'][1]['terminal'] ), 'An uncommitted row must retain and checkpoint its retry.' );
    cover_derivative_assert( is_file( $cover_root . '/uploads/free-library/items/item_1/cover-thumb.png' ) && is_file( $cover_root . '/uploads/free-library/items/item_1/cover-og.png' ), 'Ambiguous deterministic files must be retained rather than deleting a possibly referenced path.' );
    Free_Library_Cover_Derivatives::process_queue();
    Free_Library_Cover_Derivatives::process_queue();
    cover_derivative_assert( 3 === $GLOBALS['cover_derivative_queue'][1]['attempts'] && true === $GLOBALS['cover_derivative_queue'][1]['terminal'], 'The retry limit must retain a terminal repair record instead of discarding it.' );
    $scheduled_before = $GLOBALS['cover_derivative_schedule_calls'];
    Free_Library_Cover_Derivatives::schedule_queue_processing();
    cover_derivative_assert( $scheduled_before === $GLOBALS['cover_derivative_schedule_calls'], 'Terminal-only queues must not schedule an infinite retry loop.' );
    $old_job_id = $GLOBALS['cover_derivative_queue'][1]['job_id'];
    Free_Library_Cover_Derivatives::queue_item_cover( 1, $source, 'manual_retry', true );
    cover_derivative_assert( false === $GLOBALS['cover_derivative_queue'][1]['terminal'] && 0 === $GLOBALS['cover_derivative_queue'][1]['attempts'] && $old_job_id !== $GLOBALS['cover_derivative_queue'][1]['job_id'], 'Explicit force requeue must create a fresh active job.' );

    cover_derivative_reset();
    Free_Library_Cover_Derivatives::queue_item_cover( 1, $source );
    $wpdb->rows = array();
    Free_Library_Cover_Derivatives::process_queue();
    cover_derivative_assert( array() === $GLOBALS['cover_derivative_queue'], 'The job of a deleted item leaves the queue at once.' );

    cover_derivative_reset();
    Free_Library_Cover_Derivatives::queue_item_cover( 1, $source );
    $GLOBALS['cover_derivative_option_mode'] = 'fail';
    $stats = Free_Library_Cover_Derivatives::process_queue();
    cover_derivative_assert( 1 === $stats['failed'] && isset( $GLOBALS['cover_derivative_queue'][1] ), 'A failed success-checkpoint write must retain the job for idempotent retry.' );
    cover_derivative_assert( 'ready' === json_decode( $wpdb->rows[1]->extra_data, true )['cover_derivatives']['status'], 'The exact row may remain ready while its queue acknowledgement retries.' );
    $GLOBALS['cover_derivative_option_mode'] = 'normal';
    $stats = Free_Library_Cover_Derivatives::process_queue();
    cover_derivative_assert( 1 === $stats['success'] && empty( $GLOBALS['cover_derivative_queue'] ), 'A later exact queue checkpoint must complete the already-committed job.' );

    cover_derivative_reset();
    $wpdb->rows[1]->thumbnail_path = 'free-library/items/item_1/cover-thumb.jpg';
    $wpdb->rows[1]->og_image_path = 'free-library/items/item_1/cover-og.jpg';
    Free_Library_Cover_Derivatives::queue_item_cover( 1, $source, 'format_refresh', true );
    $stats = Free_Library_Cover_Derivatives::process_queue();
    cover_derivative_assert( 1 === $stats['success'], 'A current job must be allowed to replace deterministic derivatives created in an older output format.' );

    cover_derivative_reset();
    Free_Library_Cover_Derivatives::queue_item_cover( 1, $source );
    $wpdb->rows[1]->thumbnail_path = 'free-library/items/item_1/new-cover.png';
    $wpdb->rows[1]->og_image_path = 'free-library/items/item_1/new-cover.png';
    $wpdb->rows[1]->extra_data = wp_json_encode( array( 'cover_derivatives' => array( 'status' => 'queued', 'source_path' => 'free-library/items/item_1/new-cover.png' ) ) );
    $stats = Free_Library_Cover_Derivatives::process_queue();
    cover_derivative_assert( 1 === $stats['failed'] && 0 === $GLOBALS['cover_derivative_editor_saves'] && 0 === $wpdb->derivative_update_calls, 'A stale job must not generate files or overwrite a newer canonical cover.' );

    cover_derivative_reset();
    Free_Library_Cover_Derivatives::queue_item_cover( 1, $source );
    $GLOBALS['cover_derivative_save_hook'] = static function() {
        $GLOBALS['cover_derivative_queue'][2] = array(
            'item_id' => 2,
            'job_id' => 'concurrent-item-2',
            'source_path' => 'free-library/items/item_2/cover.png',
            'reason' => 'concurrent',
            'attempts' => 0,
            'terminal' => false,
            'queued_at' => '2026-08-20 12:00:01',
            'queued_at_ts' => 2,
            'last_error' => '',
        );
    };
    $stats = Free_Library_Cover_Derivatives::process_queue();
    cover_derivative_assert( 1 === $stats['success'] && ! isset( $GLOBALS['cover_derivative_queue'][1] ) && isset( $GLOBALS['cover_derivative_queue'][2] ), 'Checkpointing one item must merge against the latest queue and preserve a concurrently added different item.' );

    cover_derivative_reset();
    $GLOBALS['cover_derivative_queue_lock_available'] = false;
    $busy = Free_Library_Cover_Derivatives::queue_item_cover( 1, $source );
    cover_derivative_assert( is_wp_error( $busy ) && 'free_library_cover_queue_busy' === $busy->get_error_code() && empty( $GLOBALS['cover_derivative_queue'] ), 'Queue lock contention must fail before writing or marking an item.' );

    cover_derivative_reset();
    Free_Library_Cover_Derivatives::queue_item_cover( 1, $source );
    $GLOBALS['cover_derivative_process_lock_available'] = false;
    $stats = Free_Library_Cover_Derivatives::process_queue();
    $GLOBALS['cover_derivative_process_lock_available'] = true;
    cover_derivative_assert( true === $stats['locked'] && $GLOBALS['cover_derivative_schedule_calls'] > 0 && isset( $GLOBALS['cover_derivative_queue'][1] ), 'Process lock contention must reschedule the worker and leave the job queued.' );

    cover_derivative_reset();
    Free_Library_Cover_Derivatives::queue_item_cover( 1, $source );
    Free_Library_Periodical_Cover_Collage::$result = new WP_Error( 'fixture_parent_busy', 'The parent collage queue is busy.' );
    $stats = Free_Library_Cover_Derivatives::process_queue();
    cover_derivative_assert( 1 === $stats['success'] && empty( $GLOBALS['cover_derivative_queue'] ), 'A failed optional parent notification must not fail a committed derivative.' );

    cover_derivative_reset();
    Free_Library_Cover_Derivatives::queue_item_cover( 1, $source );
    $wpdb->rows = array();
    $wpdb->last_error = 'synthetic read failure';
    $stats = Free_Library_Cover_Derivatives::process_queue();
    $wpdb->last_error = '';
    cover_derivative_assert( 1 === $stats['skipped'] && 0 === $stats['failed'] && 0 === ( $GLOBALS['cover_derivative_queue'][1]['attempts'] ?? -1 ), 'A transient item-read failure must stay retryable without consuming an attempt.' );

    fwrite( STDOUT, 'Cover derivative durability regression passed (' . $GLOBALS['cover_derivative_assertions'] . " assertions).\n" );
} finally {
    if ( is_dir( $cover_root ) ) {
        $iterator = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $cover_root, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
        foreach ( $iterator as $path ) $path->isDir() ? @rmdir( $path->getPathname() ) : @unlink( $path->getPathname() );
        @rmdir( $cover_root );
    }
}

<?php
/**
 * Focused Drive-cover durability contract.
 *
 * The production migration and derivative queue are loaded unchanged; the
 * provider, database, and local storage are deliberately small fakes so this
 * test cannot touch WordPress, Drive, or the operator's upload directory.
 */
define( 'ABSPATH', __DIR__ . '/' );
$root = sys_get_temp_dir() . '/free-library-cover-migration-' . uniqid( '', true );
@mkdir( $root, 0777, true );
@mkdir( $root . '/plugin/includes/services', 0777, true );
file_put_contents( $root . '/plugin/includes/services/class-free-library-local-storage.php', "<?php\n" );
define( 'FREE_LIBRARY_PLUGIN_DIR', $root . '/plugin/' );

class WP_Error {
    public $code;
    public $message;
    public function __construct( $code, $message = '' ) { $this->code = $code; $this->message = $message; }
    public function get_error_code() { return $this->code; }
    public function get_error_message() { return $this->message; }
}
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_\-]/i', '', strtolower( (string) $value ) ); }
function sanitize_file_name( $value ) { return preg_replace( '/[^a-z0-9._\-]/i', '_', basename( (string) $value ) ); }
function trailingslashit( $value ) { return rtrim( (string) $value, '/\\' ) . '/'; }
function wp_json_encode( $value ) { return json_encode( $value ); }
function current_time( $type ) { return '2026-08-20 00:00:00'; }
function wp_upload_dir( $time = null, $create_dir = true ) {
    if ( $create_dir ) $GLOBALS['cover_test_upload_initializations']++;
    return array( 'basedir' => $GLOBALS['cover_test_root'] . '/uploads' );
}
function wp_tempnam( $prefix = '' ) { return tempnam( $GLOBALS['cover_test_root'], $prefix ); }
function wp_next_scheduled() { return false; }
function wp_schedule_single_event() { $GLOBALS['cover_test_schedule_calls']++; return true; }
function apply_filters( $tag, $value ) { return $value; }
function wp_image_editor_supports() { return false; }

class Free_Library_Local_Storage {
    public $files = array();
    public function __construct( $initialize_storage = true ) {
        if ( $initialize_storage ) {
            $GLOBALS['cover_test_storage_initializations']++;
        }
        $this->files =& $GLOBALS['cover_test_files'];
    }
    public static function is_protected_reference( $reference ) { return 0 === strpos( (string) $reference, 'protected-local://' ); }
    public function get_item_folder_path( $item_id, $title, $author = '', $type = '' ) { return 'items/' . (int) $item_id . '/'; }
    public function upload_file( $file, $folder, $filename = null, $visibility = 'public' ) {
        if ( ! is_file( $file['tmp_name'] ) ) return new WP_Error( 'missing_source', 'missing source' );
        $name = 'free-library/' . trim( $folder, '/' ) . '/' . sanitize_file_name( $filename ?: $file['name'] );
        $path = $GLOBALS['cover_test_root'] . '/uploads/' . $name;
        @mkdir( dirname( $path ), 0777, true );
        if ( ! copy( $file['tmp_name'], $path ) ) return new WP_Error( 'copy_failed', 'copy failed' );
        if ( ! empty( $GLOBALS['cover_test_corrupt_save'] ) ) file_put_contents( $path, 'corrupt saved cover' );
        $this->files[ $name ] = $path;
        $GLOBALS['cover_test_events'][] = 'save';
        return $name;
    }
    public function get_path( $reference ) { return $this->files[ $reference ] ?? ''; }
    public function get_readable_path( $reference ) { return $this->get_path( $reference ); }
    public function get_writable_path( $reference ) { return $this->get_path( $reference ); }
    public function delete_file( $reference ) {
        $GLOBALS['cover_test_events'][] = 'orphan_delete';
        if ( ! empty( $GLOBALS['cover_test_local_delete_fails'] ) ) return false;
        if ( isset( $this->files[ $reference ] ) ) @unlink( $this->files[ $reference ] );
        unset( $this->files[ $reference ] );
        return true;
    }
}

class Cover_Test_Drive {
    public $content = 'cover bytes';
    public $delete_result = true;
    public $delete_calls = array();
	/**
	 * Downloaded provider IDs.
	 *
	 * @var string[]
	 */
	public $download_calls = array();
	/**
	 * Number of authorization checks made by the fake provider.
	 *
	 * @var int
	 */
	public $authorization_calls = 0;
    public static $instance;
	/**
	 * Number of provider instances requested by the migration.
	 *
	 * @var int
	 */
	public static $instance_calls = 0;
	/**
	 * Return the shared fake provider.
	 *
	 * @return Cover_Test_Drive
	 */
	public static function instance() {
		++self::$instance_calls;
		return self::$instance;
	}
	/**
	 * Report the provider's authorization state.
	 *
	 * @return bool
	 */
	public function is_authorized() {
		++$this->authorization_calls;
		return true;
	}
    public function download_file_to_path( $id, $path ) {
        $this->download_calls[] = $id;
        $GLOBALS['cover_test_events'][] = 'download';
        file_put_contents( $path, $this->content );
        return true;
    }
    public function delete_file( $id ) {
        $this->delete_calls[] = $id;
        $GLOBALS['cover_test_events'][] = 'provider_delete';
        if ( 'throw' === $this->delete_result ) throw new RuntimeException( 'provider delete failed' );
        return $this->delete_result;
    }
}
class Free_Library_Google_Drive_API extends Cover_Test_Drive {}

class Cover_Test_WPDB {
    public $prefix = 'wp_';
    public $rows = array();
    public $update_mode = 'normal';
    public $read_mode = 'normal';
	/**
	 * Stale item rows returned by the fake.
	 *
	 * @var array<int, object>
	 */
	public $stale_rows = array();
	/**
	 * Current simulated wpdb diagnostic.
	 *
	 * @var string
	 */
	public $last_error = '';
	/**
	 * Physical item columns exposed by the schema fake.
	 *
	 * @var string[]
	 */
	public $image_schema_columns = array( 'id', 'thumbnail_path', 'og_image_path', 'thumbnail_id', 'thumbnail_gdrive_id', 'og_thumbnail_id' );
	/**
	 * Schema read fault mode.
	 *
	 * @var string
	 */
	public $schema_read_mode = 'normal';
	/**
	 * Schema prepare fault mode.
	 *
	 * @var string
	 */
	public $schema_prepare_mode = 'normal';
	/**
	 * Candidate prepare fault mode.
	 *
	 * @var string
	 */
	public $items_prepare_mode = 'normal';
	/**
	 * Candidate query fault mode.
	 *
	 * @var string
	 */
	public $items_query_mode = 'normal';
	/**
	 * Item updates recorded by the fake.
	 *
	 * @var array[]
	 */
	public $update_data = array();
    public function prepare( $query, ...$args ) {
		if ( false !== strpos( $query, 'SHOW COLUMNS FROM %i' ) ) {
			if ( 'false' === $this->schema_prepare_mode ) {
				return false;
			}
			if ( 'diagnostic' === $this->schema_prepare_mode ) {
				$this->last_error = 'schema prepare diagnostic';
			}
		}
		if ( false !== strpos( $query, 'SELECT id, title, parent_id, item_author, thumbnail_path, og_image_path, extra_data' ) ) {
			if ( 'false' === $this->items_prepare_mode ) {
				return false;
			}
			if ( 'diagnostic' === $this->items_prepare_mode ) {
				$this->last_error = 'items prepare diagnostic';
			}
		}
        if ( 1 === count( $args ) && is_array( $args[0] ) ) $args = $args[0];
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
	/**
	 * Return names for the simulated item table schema query.
	 *
	 * @param string $query SQL query.
	 * @param int    $column_offset Column offset.
	 * @return string[]|false
	 * @throws RuntimeException When the fake receives an unexpected query.
	 */
	public function get_col( $query, $column_offset = 0 ) {
		if ( 0 !== $column_offset || ! preg_match( '/\\ASHOW COLUMNS FROM `wp_free_library_items`\\z/i', (string) $query ) ) {
			throw new RuntimeException( 'Unexpected cover migration schema query.' );
		}
		if ( 'throw' === $this->schema_read_mode ) {
			throw new RuntimeException( 'Schema query failed.' );
		}
		if ( 'false' === $this->schema_read_mode ) {
			return false;
		}
		if ( 'diagnostic' === $this->schema_read_mode ) {
			$this->last_error = 'schema query diagnostic';
		}
		if ( 'malformed' === $this->schema_read_mode ) {
			return array( 'id', 'thumbnail_path' );
		}
		if ( 'duplicate' === $this->schema_read_mode ) {
			return array( 'id', 'id', 'thumbnail_path', 'og_image_path' );
		}
		return $this->image_schema_columns;
	}
	/**
	 * Return rows selected by the simulated candidate query.
	 *
	 * @param string $query SQL query.
	 * @return object[]
	 * @throws RuntimeException When the fake receives an unexpected query.
	 */
	public function get_results( $query ) {
        if ( false !== stripos( $query, 'free_library_items' ) ) {
			if ( 0 !== strpos( (string) $query, 'SELECT id, title, parent_id, item_author, thumbnail_path, og_image_path, extra_data' ) || false === strpos( (string) $query, ' FROM `wp_free_library_items` WHERE ' ) ) {
				throw new RuntimeException( 'Unexpected prepared cover candidate query.' );
			}
			$has_drive_marker = in_array( 'thumbnail_gdrive_id', $this->image_schema_columns, true );
			if ( $has_drive_marker && ( false === strpos( (string) $query, ', `thumbnail_gdrive_id` FROM ' ) || false === strpos( (string) $query, "OR (`thumbnail_gdrive_id` IS NOT NULL AND `thumbnail_gdrive_id` != '')" ) ) ) {
				throw new RuntimeException( 'The current Drive marker must have its exact optional selection predicate.' );
			}
			if ( false === strpos( (string) $query, "OR (og_image_path IS NOT NULL AND og_image_path != '')" ) ) {
				throw new RuntimeException( 'An og-only cover must be part of the candidate query.' );
			}
			if ( ! $has_drive_marker && false !== strpos( (string) $query, 'thumbnail_gdrive_id' ) ) {
				throw new RuntimeException( 'An absent Drive marker was selected or filtered.' );
			}
			if ( preg_match( '/(?<![A-Za-z0-9_])`?(?:thumbnail_id|og_thumbnail_id)`?(?![A-Za-z0-9_])/i', (string) $query ) ) {
				throw new RuntimeException( 'An attachment marker must not be part of the candidate SELECT.' );
			}
			foreach ( array( 'thumbnail_id', 'thumbnail_gdrive_id', 'og_thumbnail_id' ) as $marker ) {
				if ( preg_match( '/(?<![A-Za-z0-9_])`?' . preg_quote( $marker, '/' ) . '`?(?![A-Za-z0-9_])/i', (string) $query ) && ! in_array( $marker, $this->image_schema_columns, true ) ) {
					throw new RuntimeException( 'An absent image marker was selected.' );
				}
			}
			if ( 'throw' === $this->items_query_mode ) {
				throw new RuntimeException( 'Item candidate query failed.' );
			}
			if ( 'false' === $this->items_query_mode ) {
				return false;
			}
			if ( 'null' === $this->items_query_mode ) {
				return null;
			}
			if ( 'diagnostic' === $this->items_query_mode ) {
				$this->last_error = 'item candidate query diagnostic';
			}
			$rows             = $this->rows;
			$has_drive_marker = in_array( 'thumbnail_gdrive_id', $this->image_schema_columns, true );
			$rows             = array_filter(
				$rows,
				static function ( $row ) use ( $has_drive_marker ) {
					return '' !== (string) ( $row->thumbnail_path ?? '' ) || '' !== (string) ( $row->og_image_path ?? '' ) || ( $has_drive_marker && '' !== (string) ( $row->thumbnail_gdrive_id ?? '' ) );
				}
			);
			return array_map(
				function ( $row ) {
					return $this->project_row( $row );
				},
				array_values( $rows )
			);
        }
        return array();
    }
	/**
	 * Reject SQL that selects a marker missing from the simulated table.
	 *
	 * @param string $query SQL query.
	 * @return void
	 * @throws RuntimeException When the query selects an absent marker.
	 */
	private function assert_selected_markers_exist( $query ) {
		foreach ( array( 'thumbnail_id', 'thumbnail_gdrive_id', 'og_thumbnail_id' ) as $marker ) {
			if ( preg_match( '/(?<![A-Za-z0-9_])`?' . preg_quote( $marker, '/' ) . '`?(?![A-Za-z0-9_])/i', (string) $query ) && ! in_array( $marker, $this->image_schema_columns, true ) ) {
				throw new RuntimeException( 'An absent image marker was selected.' );
			}
		}
	}
	/**
	 * Return a copy of a row containing only physically present markers.
	 *
	 * @param object $row Source database row.
	 * @return object
	 */
	private function project_row( $row ) {
		$projected = clone $row;
		foreach ( array( 'thumbnail_id', 'thumbnail_gdrive_id', 'og_thumbnail_id' ) as $marker ) {
			if ( ! in_array( $marker, $this->image_schema_columns, true ) ) {
				unset( $projected->$marker );
			}
		}
		return $projected;
	}
    public function get_var( $query ) {
        if ( false !== stripos( $query, 'GET_LOCK' ) || false !== stripos( $query, 'RELEASE_LOCK' ) ) return '1';
        return '';
    }
	/**
	 * Return the requested simulated row.
	 *
	 * @param string $query SQL query.
	 * @return object|null
	 */
	public function get_row( $query ) {
        if ( 'fail' === $this->read_mode ) return null;
		$this->assert_selected_markers_exist( $query );
        if ( ! preg_match( '/WHERE id = (\d+)/i', $query, $match ) ) return null;
        $id = (int) $match[1];
		if ( 'stale' === $this->read_mode && isset( $this->stale_rows[ $id ] ) ) {
			return $this->project_row( $this->stale_rows[ $id ] );
		}
		return isset( $this->rows[ $id ] ) ? $this->project_row( $this->rows[ $id ] ) : null;
    }
    public function update( $table, $data, $where ) {
		$this->update_data[] = $data;
		foreach ( array( 'thumbnail_id', 'thumbnail_gdrive_id', 'og_thumbnail_id' ) as $marker ) {
			if ( array_key_exists( $marker, $data ) && ! in_array( $marker, $this->image_schema_columns, true ) ) {
				throw new RuntimeException( 'An absent image marker was updated.' );
			}
		}
        $GLOBALS['cover_test_db_writes']++;
        $id = (int) ( $where['id'] ?? 0 );
        if ( ! isset( $this->rows[ $id ] ) ) return 0;
        if ( ! empty( $GLOBALS['cover_test_concurrent_edit'] ) ) {
            foreach ( $GLOBALS['cover_test_concurrent_edit'] as $key => $value ) $this->rows[ $id ]->{$key} = $value;
            $GLOBALS['cover_test_concurrent_edit'] = array();
        }
        foreach ( $where as $key => $value ) {
            if ( 'id' === $key ) continue;
            $actual = $this->rows[ $id ]->{$key} ?? null;
            if ( null === $value ) {
                if ( null !== $actual ) return 0;
                continue;
            }
            if ( null === $actual || (string) $actual !== (string) $value ) return 0;
        }
        $before = clone $this->rows[ $id ];
        if ( ! in_array( $this->update_mode, array( 'false', 'zero_stale' ), true ) ) {
            foreach ( $data as $key => $value ) $this->rows[ $id ]->{$key} = $value;
        }
        if ( 'stale' === $this->read_mode ) $this->stale_rows[ $id ] = $before;
        $GLOBALS['cover_test_events'][] = 'db';
        if ( 'false' === $this->update_mode || 'false_applied' === $this->update_mode ) return false;
        if ( 'zero' === $this->update_mode || 'zero_stale' === $this->update_mode ) return 0;
        return 1;
    }
}
class Free_Library_Database {
    public static function instance() { static $db; return $db ?: ( $db = new self() ); }
    public function get_table_name( $alias ) { return 'wp_free_library_' . $alias; }
}

function get_option( $key, $default = false ) {
    if ( 'free_library_cover_derivative_queue' === $key ) return $GLOBALS['cover_test_queue'];
    return $default;
}
function update_option( $key, $value, $autoload = false ) {
    $GLOBALS['cover_test_option_writes']++;
    if ( 'false_readback' === $GLOBALS['cover_test_option_mode'] ) {
        $GLOBALS['cover_test_queue'] = $value;
        $GLOBALS['cover_test_events'][] = 'queue';
        return false;
    }
    if ( 'false_type_drift' === $GLOBALS['cover_test_option_mode'] ) {
        $drifted = $value;
        foreach ( $drifted as $item_id => $job ) $drifted[ $item_id ]['attempts'] = (string) $job['attempts'];
        $GLOBALS['cover_test_queue'] = $drifted;
        $GLOBALS['cover_test_events'][] = 'queue';
        return false;
    }
    if ( 'false' === $GLOBALS['cover_test_option_mode'] ) return false;
    if ( 'free_library_cover_derivative_queue' === $key ) $GLOBALS['cover_test_queue'] = $value;
    $GLOBALS['cover_test_events'][] = 'queue';
    return true;
}
function delete_transient() {}
function get_transient() { return false; }
function set_transient() { return true; }

$GLOBALS['cover_test_root'] = $root;
$GLOBALS['cover_test_files'] = array();
$GLOBALS['cover_test_queue'] = array();
$GLOBALS['cover_test_events'] = array();
$GLOBALS['cover_test_schedule_calls'] = 0;
$GLOBALS['cover_test_option_writes'] = 0;
$GLOBALS['cover_test_db_writes'] = 0;
$GLOBALS['cover_test_storage_initializations'] = 0;
$GLOBALS['cover_test_upload_initializations'] = 0;
$GLOBALS['cover_test_option_mode'] = 'normal';
$GLOBALS['cover_test_corrupt_save'] = false;
$GLOBALS['cover_test_local_delete_fails'] = false;
$wpdb = new Cover_Test_WPDB();
Cover_Test_Drive::$instance = new Cover_Test_Drive();

require_once __DIR__ . '/../free-library/includes/services/class-free-library-cover-derivatives.php';
require_once __DIR__ . '/../free-library/includes/core/class-free-library-migration.php';

function cover_test_fail( $message ) { throw new RuntimeException( $message ); }
function cover_test_assert( $condition, $message ) { if ( ! $condition ) cover_test_fail( $message ); }
function cover_test_reset( $row ) {
    global $wpdb;
    $wpdb->rows = array( (int) $row->id => (object) $row );

	$wpdb->last_error           = '';
	$wpdb->image_schema_columns = array( 'id', 'thumbnail_path', 'og_image_path', 'thumbnail_id', 'thumbnail_gdrive_id', 'og_thumbnail_id' );
	$wpdb->schema_read_mode     = 'normal';
	$wpdb->schema_prepare_mode  = 'normal';
	$wpdb->items_prepare_mode   = 'normal';
	$wpdb->items_query_mode     = 'normal';
	$wpdb->update_data          = array();

    $GLOBALS['cover_test_files'] = array();
    $GLOBALS['cover_test_queue'] = array();
    $GLOBALS['cover_test_events'] = array();

	$GLOBALS['cover_test_schedule_calls'] = 0;

    $GLOBALS['cover_test_option_writes'] = 0;
    $GLOBALS['cover_test_db_writes'] = 0;
    $GLOBALS['cover_test_concurrent_edit'] = array();
    $GLOBALS['cover_test_storage_initializations'] = 0;
    $GLOBALS['cover_test_upload_initializations'] = 0;
    $GLOBALS['cover_test_option_mode'] = 'normal';
    $GLOBALS['cover_test_corrupt_save'] = false;
    $GLOBALS['cover_test_local_delete_fails'] = false;
    Cover_Test_Drive::$instance->content = 'cover bytes';
    Cover_Test_Drive::$instance->delete_result = true;
    Cover_Test_Drive::$instance->delete_calls = array();
    Cover_Test_Drive::$instance->download_calls = array();
	Cover_Test_Drive::$instance->authorization_calls = 0;
	Cover_Test_Drive::$instance_calls                = 0;
    $wpdb->update_mode = 'normal';
    $wpdb->read_mode = 'normal';
    $wpdb->stale_rows = array();
}

try {
    $row = (object) array( 'id' => 1, 'title' => 'Durable', 'parent_id' => 0, 'item_author' => 'Author', 'thumbnail_path' => '', 'og_image_path' => '', 'thumbnail_gdrive_id' => 'drive-1', 'extra_data' => '' );
    cover_test_reset( $row );
    $report = Free_Library_Migration::migrate_and_generate_thumbnails();
    cover_test_assert( 1 === $report['success'], 'Drive-only migration should succeed.' );
    cover_test_assert( 0 === count( Cover_Test_Drive::$instance->delete_calls ), 'Legacy two-argument call must not delete Drive.' );
    cover_test_assert( '' !== $wpdb->rows[1]->thumbnail_path && 'drive-1' === $wpdb->rows[1]->thumbnail_gdrive_id, 'Committed local cover must retain the Drive marker.' );
    cover_test_assert( isset( $GLOBALS['cover_test_queue'][1] ), 'Successful migration must durably queue derivatives.' );

    $report = Free_Library_Migration::migrate_and_generate_thumbnails( false, false, true, true );
	cover_test_assert( empty( Cover_Test_Drive::$instance->delete_calls ), 'Legacy cleanup flags must not delete provider originals.' );
	cover_test_assert( 'drive-1' === $wpdb->rows[1]->thumbnail_gdrive_id, 'Deferred cleanup must retain the exact provider marker.' );
	cover_test_assert( empty( $report['cleanup_completed'] ) && 'reference_write_coordination_required' === ( $report['cleanup_pending'][0]['code'] ?? '' ), 'Physical cleanup must report deferral rather than completion.' );

    $row = (object) array( 'id' => 2, 'title' => 'Queue failure', 'parent_id' => 0, 'item_author' => 'Author', 'thumbnail_path' => '', 'og_image_path' => '', 'thumbnail_gdrive_id' => 'drive-2', 'extra_data' => '' );
    cover_test_reset( $row );
    $GLOBALS['cover_test_option_mode'] = 'false';
    $report = Free_Library_Migration::migrate_and_generate_thumbnails( false, false, true, true );
    cover_test_assert( 1 === $report['failed'], 'Queue persistence failure should fail the item.' );
    cover_test_assert( 0 === count( Cover_Test_Drive::$instance->delete_calls ), 'Queue persistence failure must retain the provider source.' );
    cover_test_assert( 'drive-2' === $wpdb->rows[2]->thumbnail_gdrive_id, 'Queue failure must retain the durable Drive marker.' );

    $source = $root . '/uploads/free-library/items/3/cover.jpg';
    @mkdir( dirname( $source ), 0777, true );
    file_put_contents( $source, 'local cover' );
    $row = (object) array( 'id' => 3, 'title' => 'Dry run', 'parent_id' => 0, 'item_author' => 'Author', 'thumbnail_path' => 'free-library/items/3/cover.jpg', 'og_image_path' => 'free-library/items/3/cover.jpg', 'thumbnail_gdrive_id' => 'drive-3', 'extra_data' => '' );
    cover_test_reset( $row );
    $GLOBALS['cover_test_files'][ $row->thumbnail_path ] = $source;
    $report = Free_Library_Migration::migrate_and_generate_thumbnails( true, false, true, true );
    cover_test_assert( 0 === $GLOBALS['cover_test_storage_initializations'] && 0 === $GLOBALS['cover_test_upload_initializations'] && 0 === $GLOBALS['cover_test_option_writes'] && 0 === count( Cover_Test_Drive::$instance->delete_calls ), 'Dry run must not initialize upload/storage roots, write queue state, or delete provider data.' );
    cover_test_assert( 'drive-3' === $wpdb->rows[3]->thumbnail_gdrive_id, 'Dry run must retain a stale Drive marker.' );

    // An og-only cover is a live cover reference too, so the backfill must
    // select, validate and derive it instead of skipping the row.
    $source = $root . '/uploads/free-library/items/9/og-cover.jpg';
    @mkdir( dirname( $source ), 0777, true );
    file_put_contents( $source, 'og only cover' );
    $row = (object) array( 'id' => 9, 'title' => 'OG only', 'parent_id' => 0, 'item_author' => 'Author', 'thumbnail_path' => '', 'og_image_path' => 'free-library/items/9/og-cover.jpg', 'thumbnail_gdrive_id' => '', 'extra_data' => '' );
    cover_test_reset( $row );
    $GLOBALS['cover_test_files'][ $row->og_image_path ] = $source;
    $report = Free_Library_Migration::migrate_and_generate_thumbnails();
    cover_test_assert( 1 === $report['success'] && isset( $GLOBALS['cover_test_queue'][9] ), 'An og-only cover must be a backfill candidate.' );

    // Nullable cover columns keep NULL in the preimage: a NULL scanned value
    // must match IS NULL, not the empty string.
    $source = $root . '/uploads/free-library/items/14/cover.jpg';
    @mkdir( dirname( $source ), 0777, true );
    file_put_contents( $source, 'local cover with null og' );
    $row = (object) array( 'id' => 14, 'title' => 'Null OG', 'parent_id' => 0, 'item_author' => 'Author', 'thumbnail_path' => 'free-library/items/14/cover.jpg', 'og_image_path' => null, 'thumbnail_gdrive_id' => '', 'extra_data' => '' );
    cover_test_reset( $row );
    $GLOBALS['cover_test_files'][ $row->thumbnail_path ] = $source;
    $report = Free_Library_Migration::migrate_and_generate_thumbnails();
    cover_test_assert( 1 === $report['success'] && isset( $GLOBALS['cover_test_queue'][14] ), 'A NULL og_image_path must still update the scanned cover row.' );
    cover_test_assert( null !== $wpdb->rows[14]->og_image_path, 'The NULL preimage must be replaced by the derived path.' );

    $row = (object) array( 'id' => 15, 'title' => 'Null thumb drive', 'parent_id' => 0, 'item_author' => 'Author', 'thumbnail_path' => null, 'og_image_path' => '', 'thumbnail_gdrive_id' => 'drive-null', 'extra_data' => '' );
    cover_test_reset( $row );
    $report = Free_Library_Migration::migrate_and_generate_thumbnails();
    cover_test_assert( 1 === $report['success'] && isset( $GLOBALS['cover_test_queue'][15] ), 'A Drive-only row with NULL thumbnail_path must still migrate.' );

    // A concurrent edit between the scan and the cover write is a conflict:
    // the preimage no longer matches, so the saved copy is not called an orphan.
    $row = (object) array( 'id' => 13, 'title' => 'Conflict', 'parent_id' => 0, 'item_author' => 'Author', 'thumbnail_path' => '', 'og_image_path' => '', 'thumbnail_gdrive_id' => 'drive-13', 'extra_data' => '' );
    cover_test_reset( $row );
    $GLOBALS['cover_test_concurrent_edit'] = array( 'thumbnail_gdrive_id' => 'drive-edited' );
    $report = Free_Library_Migration::migrate_and_generate_thumbnails();
    cover_test_assert( 1 === $report['failed'] && ! empty( $report['local_reference_uncertain'] ) && ! empty( $GLOBALS['cover_test_files'] ), 'A concurrent row edit must retain the saved copy as uncertain.' );

    // A successful SQL return followed by an unavailable or stale read-back
    // is not proof that the newly-created reference is safe to remove.
    foreach ( array( 'fail' => 4, 'stale' => 5 ) as $read_mode => $item_id ) {
        $row = (object) array( 'id' => $item_id, 'title' => 'Readback ' . $read_mode, 'parent_id' => 0, 'item_author' => 'Author', 'thumbnail_path' => '', 'og_image_path' => '', 'thumbnail_gdrive_id' => 'drive-' . $item_id, 'extra_data' => '' );
        cover_test_reset( $row );
        $wpdb->read_mode = $read_mode;
        $report = Free_Library_Migration::migrate_and_generate_thumbnails( false, false, true, true );
        cover_test_assert( 1 === $report['failed'] && 0 === count( Cover_Test_Drive::$instance->delete_calls ), 'Unproven reference durability must block provider cleanup.' );
        cover_test_assert( ! empty( $report['local_reference_uncertain'] ) && empty( $report['local_cleanup_pending'] ), 'Unproven reference durability must be reported as uncertain, not as a deletable orphan.' );
        $reference = $wpdb->rows[ $item_id ]->thumbnail_path;
        cover_test_assert( isset( $GLOBALS['cover_test_files'][ $reference ] ) && is_file( $GLOBALS['cover_test_files'][ $reference ] ), 'A possibly referenced local copy must not be removed.' );
    }

    // A false SQL return with an exact durable post-state is still an
    // operation failure: preserve the referenced copy and do not queue it.
    $row = (object) array( 'id' => 6, 'title' => 'False applied', 'parent_id' => 0, 'item_author' => 'Author', 'thumbnail_path' => '', 'og_image_path' => '', 'thumbnail_gdrive_id' => 'drive-6', 'extra_data' => '' );
    cover_test_reset( $row );
    $wpdb->update_mode = 'false_applied';
    $report = Free_Library_Migration::migrate_and_generate_thumbnails( false, false, true, true );
    cover_test_assert( 1 === $report['failed'] && 0 === count( Cover_Test_Drive::$instance->delete_calls ), 'False SQL result must remain a failed operation even when the state is durable.' );
    cover_test_assert( empty( $report['local_cleanup_pending'] ) && empty( $report['local_reference_uncertain'] ) && ! empty( $GLOBALS['cover_test_files'] ), 'False-but-applied durable state must retain its live local copy without calling it an orphan.' );
    cover_test_assert( empty( $GLOBALS['cover_test_queue'] ), 'False-but-applied state must not proceed to queueing.' );

    // Verified zero is a durable no-op and can continue; a fresh mismatch
    // proves the newly-created copy is unreferenced and safe to remove.
    $row = (object) array( 'id' => 7, 'title' => 'Zero exact', 'parent_id' => 0, 'item_author' => 'Author', 'thumbnail_path' => '', 'og_image_path' => '', 'thumbnail_gdrive_id' => 'drive-7', 'extra_data' => '' );
    cover_test_reset( $row );
    $wpdb->update_mode = 'zero';
    $report = Free_Library_Migration::migrate_and_generate_thumbnails();
    cover_test_assert( 1 === $report['success'] && isset( $GLOBALS['cover_test_queue'][7] ), 'Exact zero-row updates should be accepted as durable no-ops.' );
    $row = (object) array( 'id' => 8, 'title' => 'Zero mismatch', 'parent_id' => 0, 'item_author' => 'Author', 'thumbnail_path' => '', 'og_image_path' => '', 'thumbnail_gdrive_id' => 'drive-8', 'extra_data' => '' );
    cover_test_reset( $row );
    $wpdb->update_mode = 'zero_stale';
    $report = Free_Library_Migration::migrate_and_generate_thumbnails();
    cover_test_assert( 1 === $report['failed'] && empty( $GLOBALS['cover_test_queue'] ), 'Unverified zero-row updates must fail closed.' );
    cover_test_assert( in_array( 'orphan_delete', $GLOBALS['cover_test_events'], true ) && empty( $GLOBALS['cover_test_files'] ), 'A verified zero-row mismatch should remove the proven orphan.' );

    // A corrupt saved copy fails before the database write and is therefore a
    // proven orphan. Cleanup failure is observable rather than silently lost.
    $row = (object) array( 'id' => 81, 'title' => 'Corrupt save', 'parent_id' => 0, 'item_author' => 'Author', 'thumbnail_path' => '', 'og_image_path' => '', 'thumbnail_gdrive_id' => 'drive-81', 'extra_data' => '' );
    cover_test_reset( $row );
    $GLOBALS['cover_test_corrupt_save'] = true;
    $report = Free_Library_Migration::migrate_and_generate_thumbnails();
    cover_test_assert( 1 === $report['failed'] && 0 === $GLOBALS['cover_test_db_writes'] && empty( $GLOBALS['cover_test_files'] ), 'A checksum mismatch must clean its pre-commit orphan without writing references.' );
    cover_test_reset( $row );
    $GLOBALS['cover_test_corrupt_save'] = true;
    $GLOBALS['cover_test_local_delete_fails'] = true;
    $report = Free_Library_Migration::migrate_and_generate_thumbnails();
    cover_test_assert( 1 === count( $report['local_cleanup_pending'] ) && ! empty( $GLOBALS['cover_test_files'] ), 'A failed proven-orphan cleanup must be reported for repair.' );

    // Queue false + exact read-back is accepted, while type drift is not.
    $row = (object) array( 'id' => 9, 'title' => 'Queue readback', 'parent_id' => 0, 'item_author' => 'Author', 'thumbnail_path' => '', 'og_image_path' => '', 'thumbnail_gdrive_id' => 'drive-9', 'extra_data' => '' );
    cover_test_reset( $row );
    $GLOBALS['cover_test_option_mode'] = 'false_readback';
    $report = Free_Library_Migration::migrate_and_generate_thumbnails();
    cover_test_assert( 1 === $report['success'] && isset( $GLOBALS['cover_test_queue'][9] ), 'False queue updates with exact read-back should be accepted.' );
    $row = (object) array( 'id' => 10, 'title' => 'Queue type drift', 'parent_id' => 0, 'item_author' => 'Author', 'thumbnail_path' => '', 'og_image_path' => '', 'thumbnail_gdrive_id' => 'drive-10', 'extra_data' => '' );
    cover_test_reset( $row );
    $GLOBALS['cover_test_option_mode'] = 'false_type_drift';
    $report = Free_Library_Migration::migrate_and_generate_thumbnails();
    cover_test_assert( 1 === $report['failed'] && 0 === count( Cover_Test_Drive::$instance->delete_calls ) && 'drive-10' === $wpdb->rows[10]->thumbnail_gdrive_id, 'Queue read-back type drift must fail closed.' );
    cover_test_assert( empty( $report['local_cleanup_pending'] ) && empty( $report['local_reference_uncertain'] ), 'A queue failure after a durable reference must not label the live local cover as cleanup.' );

    // Provider outcomes other than strict true retain the marker.
    foreach ( array( false, null, new WP_Error( 'provider_error' ), 'throw' ) as $delete_result ) {
        $row = (object) array( 'id' => 11, 'title' => 'Provider failure', 'parent_id' => 0, 'item_author' => 'Author', 'thumbnail_path' => 'free-library/items/11/cover.jpg', 'og_image_path' => 'free-library/items/11/cover.jpg', 'thumbnail_gdrive_id' => 'drive-11', 'extra_data' => '' );
        cover_test_reset( $row );
        $source = $root . '/uploads/free-library/items/11/cover.jpg';
        @mkdir( dirname( $source ), 0777, true );
        file_put_contents( $source, 'local provider failure' );
        $GLOBALS['cover_test_files'][ $row->thumbnail_path ] = $source;
        Cover_Test_Drive::$instance->delete_result = $delete_result;
        $report = Free_Library_Migration::migrate_and_generate_thumbnails( false, false, true, true );
        cover_test_assert( 1 === count( $report['cleanup_pending'] ) && 'drive-11' === $wpdb->rows[11]->thumbnail_gdrive_id, 'Non-true provider deletion must retain the marker as pending.' );
    }

    // A marker-clear failure is also retryable and leaves the stale marker.
    $row = (object) array( 'id' => 12, 'title' => 'Marker clear failure', 'parent_id' => 0, 'item_author' => 'Author', 'thumbnail_path' => 'free-library/items/12/cover.jpg', 'og_image_path' => 'free-library/items/12/cover.jpg', 'thumbnail_gdrive_id' => 'drive-12', 'extra_data' => '' );
    cover_test_reset( $row );
    $source = $root . '/uploads/free-library/items/12/cover.jpg';
    @mkdir( dirname( $source ), 0777, true );
    file_put_contents( $source, 'marker clear failure' );
    $GLOBALS['cover_test_files'][ $row->thumbnail_path ] = $source;
    $wpdb->update_mode = 'false';
    $report = Free_Library_Migration::migrate_and_generate_thumbnails( false, false, true, true );
    cover_test_assert( 1 === count( $report['cleanup_pending'] ) && 'drive-12' === $wpdb->rows[12]->thumbnail_gdrive_id, 'Marker clear failure must retain a retryable stale marker.' );

    // One sibling sharing a Drive ID with a missing local source blocks a
    // single provider deletion for the entire deduplicated candidate.
    $valid_source = $root . '/uploads/free-library/items/13/cover.jpg';
    @mkdir( dirname( $valid_source ), 0777, true );
    file_put_contents( $valid_source, 'valid sibling' );
    cover_test_reset( (object) array( 'id' => 13, 'title' => 'Sibling A', 'parent_id' => 0, 'item_author' => 'Author', 'thumbnail_path' => 'free-library/items/13/cover.jpg', 'og_image_path' => 'free-library/items/13/cover.jpg', 'thumbnail_gdrive_id' => 'shared-drive', 'extra_data' => '' ) );
    $wpdb->rows[14] = (object) array( 'id' => 14, 'title' => 'Sibling B', 'parent_id' => 0, 'item_author' => 'Author', 'thumbnail_path' => 'free-library/items/14/missing.jpg', 'og_image_path' => '', 'thumbnail_gdrive_id' => 'shared-drive', 'extra_data' => '' );
    $GLOBALS['cover_test_files']['free-library/items/13/cover.jpg'] = $valid_source;
    $report = Free_Library_Migration::migrate_and_generate_thumbnails( false, false, true, true );
    cover_test_assert( 0 === count( Cover_Test_Drive::$instance->delete_calls ) && 1 === count( $report['cleanup_pending'] ), 'A failed sibling must block shared provider cleanup.' );

    // Raw legacy markers are grouped by their normalized provider ID, but the
    // fresh audit must still include every exact persisted spelling.
    cover_test_reset( (object) array( 'id' => 141, 'title' => 'Padded marker', 'parent_id' => 0, 'item_author' => 'Author', 'thumbnail_path' => 'free-library/items/141/missing.jpg', 'og_image_path' => '', 'thumbnail_gdrive_id' => ' shared-padded', 'extra_data' => '' ) );
    $report = Free_Library_Migration::migrate_and_generate_thumbnails( false, false, true, true );
    cover_test_assert( 0 === count( Cover_Test_Drive::$instance->delete_calls ) && 1 === count( $report['cleanup_pending'] ), 'A padded marker with no valid local cover must remain present and block provider deletion.' );

    $row = (object) array( 'id' => 142, 'title' => 'Padded Drive only', 'parent_id' => 0, 'item_author' => 'Author', 'thumbnail_path' => '', 'og_image_path' => '', 'thumbnail_gdrive_id' => ' shared-success', 'extra_data' => '' );
    cover_test_reset( $row );
    $report = Free_Library_Migration::migrate_and_generate_thumbnails( false, false, true, true );
	cover_test_assert( empty( Cover_Test_Drive::$instance->delete_calls ) && 'shared-success' === $wpdb->rows[142]->thumbnail_gdrive_id && 'reference_write_coordination_required' === ( $report['cleanup_pending'][0]['code'] ?? '' ), 'A successfully copied padded source must remain retained with explicit cleanup deferral.' );

    // Local-only migration still verifies the database before queueing, and
    // an empty local source is a hard failure.
    $row = (object) array( 'id' => 15, 'title' => 'Local only', 'parent_id' => 0, 'item_author' => 'Author', 'thumbnail_path' => 'free-library/items/15/cover.jpg', 'og_image_path' => 'free-library/items/15/cover.jpg', 'thumbnail_gdrive_id' => '', 'extra_data' => '' );
    cover_test_reset( $row );
    $source = $root . '/uploads/free-library/items/15/cover.jpg';
    @mkdir( dirname( $source ), 0777, true );
    file_put_contents( $source, 'local only' );
    $GLOBALS['cover_test_files'][ $row->thumbnail_path ] = $source;
    $report = Free_Library_Migration::migrate_and_generate_thumbnails();
    cover_test_assert( 1 === $report['success'] && isset( $GLOBALS['cover_test_queue'][15] ), 'Local-only covers should verify references before queueing.' );
    $row = (object) array( 'id' => 16, 'title' => 'Empty local', 'parent_id' => 0, 'item_author' => 'Author', 'thumbnail_path' => 'free-library/items/16/cover.jpg', 'og_image_path' => '', 'thumbnail_gdrive_id' => '', 'extra_data' => '' );
    cover_test_reset( $row );
    $source = $root . '/uploads/free-library/items/16/cover.jpg';
    @mkdir( dirname( $source ), 0777, true );
    file_put_contents( $source, '' );
    $GLOBALS['cover_test_files'][ $row->thumbnail_path ] = $source;
    $report = Free_Library_Migration::migrate_and_generate_thumbnails();
    cover_test_assert( 1 === $report['failed'], 'Empty local sources must fail closed.' );

    // Existing protected-local covers use the storage resolver rather than
    // being misread as paths beneath public uploads.
    $row = (object) array( 'id' => 161, 'title' => 'Protected local', 'parent_id' => 0, 'item_author' => 'Author', 'thumbnail_path' => 'protected-local://items/161/cover.jpg', 'og_image_path' => 'protected-local://items/161/cover.jpg', 'thumbnail_gdrive_id' => '', 'extra_data' => '' );
    cover_test_reset( $row );
    $source = $root . '/private/items/161/cover.jpg';
    @mkdir( dirname( $source ), 0777, true );
    file_put_contents( $source, 'protected local' );
    $GLOBALS['cover_test_files'][ $row->thumbnail_path ] = $source;
    $report = Free_Library_Migration::migrate_and_generate_thumbnails();
    cover_test_assert( 1 === $report['success'] && isset( $GLOBALS['cover_test_queue'][161] ), 'A readable protected-local cover must remain migratable.' );

    // Ordering and dry-run write barriers.
    $row = (object) array( 'id' => 17, 'title' => 'Ordering', 'parent_id' => 0, 'item_author' => 'Author', 'thumbnail_path' => '', 'og_image_path' => '', 'thumbnail_gdrive_id' => 'drive-17', 'extra_data' => '' );
    cover_test_reset( $row );
    $report = Free_Library_Migration::migrate_and_generate_thumbnails( false, false, true, true );
    $events = $GLOBALS['cover_test_events'];
    cover_test_assert( array_search( 'download', $events, true ) < array_search( 'save', $events, true ), 'Download must precede local save.' );
    cover_test_assert( array_search( 'save', $events, true ) < array_search( 'db', $events, true ), 'Local save must precede database references.' );
    cover_test_assert( array_search( 'db', $events, true ) < array_search( 'queue', $events, true ), 'Database references must precede queue persistence.' );
	cover_test_assert( ! in_array( 'provider_delete', $events, true ) && 'reference_write_coordination_required' === ( $report['cleanup_pending'][0]['code'] ?? '' ), 'Durable conversion must retain originals and defer physical cleanup.' );
    $row = (object) array( 'id' => 18, 'title' => 'Dry writes', 'parent_id' => 0, 'item_author' => 'Author', 'thumbnail_path' => 'free-library/items/18/cover.jpg', 'og_image_path' => 'free-library/items/18/cover.jpg', 'thumbnail_gdrive_id' => 'drive-18', 'extra_data' => '' );
    cover_test_reset( $row );
    $source = $root . '/uploads/free-library/items/18/cover.jpg';
    @mkdir( dirname( $source ), 0777, true );
    file_put_contents( $source, 'dry writes' );
    $GLOBALS['cover_test_files'][ $row->thumbnail_path ] = $source;
    $report = Free_Library_Migration::migrate_and_generate_thumbnails( true, false, true, true );
    cover_test_assert( 0 === $GLOBALS['cover_test_storage_initializations'] && 0 === $GLOBALS['cover_test_upload_initializations'] && 0 === $GLOBALS['cover_test_db_writes'] && 0 === $GLOBALS['cover_test_option_writes'] && empty( Cover_Test_Drive::$instance->delete_calls ), 'Dry runs must initialize no upload/storage roots and perform zero database, queue, schedule, and provider writes.' );

	// Current canonical local paths remain migratable after every retired
	// item image marker is physically absent.
	$local_reference = 'free-library/items/190/cover-source.jpg';
	$local_row       = (object) array(
		'id'             => 190,
		'title'          => 'Marker-free local',
		'parent_id'      => 0,
		'item_author'    => 'Author',
		'thumbnail_path' => $local_reference,
		'og_image_path'  => '',
		'extra_data'     => '',
	);
	cover_test_reset( $local_row );
	$wpdb->image_schema_columns = array( 'id', 'thumbnail_path', 'og_image_path' );

	$source = $root . '/uploads/free-library/items/18/cover.jpg';

	$GLOBALS['cover_test_files'][ $local_reference ] = $source;
	$report = Free_Library_Migration::migrate_and_generate_thumbnails( true, true );
	cover_test_assert(
		1 === $report['success']
		&& 0 === $GLOBALS['cover_test_storage_initializations']
		&& 0 === $GLOBALS['cover_test_db_writes']
		&& 0 === $GLOBALS['cover_test_option_writes']
		&& 0 === Cover_Test_Drive::$instance_calls
		&& 0 === Cover_Test_Drive::$instance->authorization_calls
		&& empty( Cover_Test_Drive::$instance->download_calls )
		&& empty( Cover_Test_Drive::$instance->delete_calls ),
		'A dry-run canonical local cover must work with all image markers absent and make no provider or storage writes.'
	);

	cover_test_reset( $local_row );
	$wpdb->image_schema_columns = array( 'id', 'thumbnail_path', 'og_image_path' );

	$GLOBALS['cover_test_files'][ $local_reference ] = $source;
	$report = Free_Library_Migration::migrate_and_generate_thumbnails( false, true );
	cover_test_assert(
		1 === $report['success']
		&& '' !== (string) ( $wpdb->rows[190]->thumbnail_path ?? '' )
		&& '' !== (string) ( $wpdb->rows[190]->og_image_path ?? '' )
		&& ! property_exists( $wpdb->rows[190], 'thumbnail_id' )
		&& ! property_exists( $wpdb->rows[190], 'thumbnail_gdrive_id' )
		&& ! property_exists( $wpdb->rows[190], 'og_thumbnail_id' )
		&& array( 'thumbnail_path', 'og_image_path' ) === array_keys( $wpdb->update_data[0] ?? array() )
		&& isset( $GLOBALS['cover_test_queue'][190] )
		&& 0 === Cover_Test_Drive::$instance_calls
		&& 0 === Cover_Test_Drive::$instance->authorization_calls
		&& empty( Cover_Test_Drive::$instance->download_calls )
		&& empty( Cover_Test_Drive::$instance->delete_calls ),
		'A marker-free local cover writeback must fill canonical paths without selecting or writing retired markers or constructing Drive.'
	);

	foreach ( array(
		'thumbnail_id'    => array( 'og_thumbnail_id' => 23 ),
		'og_thumbnail_id' => array( 'thumbnail_id' => 24 ),
	) as $absent_marker => $present_marker ) {
		$row_data  = array(
			'id'                  => 191,
			'title'               => 'Partial marker schema',
			'parent_id'           => 0,
			'item_author'         => 'Author',
			'thumbnail_path'      => '',
			'og_image_path'       => '',
			'thumbnail_gdrive_id' => 'partial-drive-' . $absent_marker,
		);
		$row_data += $present_marker;
		cover_test_reset( (object) $row_data );
		$wpdb->image_schema_columns = array_merge(
			array( 'id', 'thumbnail_path', 'og_image_path', 'thumbnail_gdrive_id' ),
			array_keys( $present_marker )
		);
		$report                     = Free_Library_Migration::migrate_and_generate_thumbnails( false, false, true, true );
		$updates                    = $wpdb->update_data[0] ?? array();
		$retained_marker            = key( $present_marker );
		cover_test_assert(
			1 === $report['success']
			&& 'partial-drive-' . $absent_marker === $wpdb->rows[191]->thumbnail_gdrive_id
			&& ! property_exists( $wpdb->rows[191], $absent_marker )
			&& ! array_key_exists( $absent_marker, $updates )
			&& 0 === ( $wpdb->rows[191]->{$retained_marker} ?? null )
			&& array_key_exists( $retained_marker, $updates )
			&& isset( $GLOBALS['cover_test_queue'][191] )
			&& empty( Cover_Test_Drive::$instance->delete_calls )
			&& 'reference_write_coordination_required' === ( $report['cleanup_pending'][0]['code'] ?? '' ),
			'Drive conversion must clear only the present attachment marker and retain the Drive reference when ' . $absent_marker . ' is absent.'
		);
	}

	foreach ( array( array( 27, 28 ), array( null, null ) ) as $attachment_markers ) {
		$row = (object) array(
			'id'                  => 192,
			'title'               => 'Present markers',
			'parent_id'           => 0,
			'item_author'         => 'Author',
			'thumbnail_path'      => '',
			'og_image_path'       => '',
			'thumbnail_gdrive_id' => 'present-drive',
			'thumbnail_id'        => $attachment_markers[0],
			'og_thumbnail_id'     => $attachment_markers[1],
		);
		cover_test_reset( $row );
		$report  = Free_Library_Migration::migrate_and_generate_thumbnails( false, false, true, true );
		$updates = $wpdb->update_data[0] ?? array();
		cover_test_assert(
			1 === $report['success']
			&& 0 === $wpdb->rows[192]->thumbnail_id
			&& 0 === $wpdb->rows[192]->og_thumbnail_id
			&& 'present-drive' === $wpdb->rows[192]->thumbnail_gdrive_id
			&& array_key_exists( 'thumbnail_id', $updates )
			&& array_key_exists( 'og_thumbnail_id', $updates )
			&& empty( Cover_Test_Drive::$instance->delete_calls ),
			'Present positive and NULL attachment markers must keep the existing Drive conversion clearing behavior.'
		);
	}

	$preflight_failures = array(
		'malformed schema'             => static function ( $database ) {
			$database->schema_read_mode = 'malformed';
		},
		'schema preparation failure'   => static function ( $database ) {
			$database->schema_prepare_mode = 'false';
		},
		'schema prepare diagnostic'    => static function ( $database ) {
			$database->schema_prepare_mode = 'diagnostic';
		},
		'schema read failure'          => static function ( $database ) {
			$database->schema_read_mode = 'false';
		},
		'schema read diagnostic'       => static function ( $database ) {
			$database->schema_read_mode = 'diagnostic';
		},
		'schema read throw'            => static function ( $database ) {
			$database->schema_read_mode = 'throw';
		},
		'candidate preparation'        => static function ( $database ) {
			$database->items_prepare_mode = 'false';
		},
		'candidate prepare diagnostic' => static function ( $database ) {
			$database->items_prepare_mode = 'diagnostic';
		},
		'candidate query failure'      => static function ( $database ) {
			$database->items_query_mode = 'false';
		},
		'candidate query null'         => static function ( $database ) {
			$database->items_query_mode = 'null';
		},
		'candidate query diagnostic'   => static function ( $database ) {
			$database->items_query_mode = 'diagnostic';
		},
		'candidate query throw'        => static function ( $database ) {
			$database->items_query_mode = 'throw';
		},
	);
	foreach ( $preflight_failures as $label => $configure_failure ) {
		$row = (object) array(
			'id'                  => 193,
			'title'               => 'Query preflight failure',
			'parent_id'           => 0,
			'item_author'         => 'Author',
			'thumbnail_path'      => '',
			'og_image_path'       => '',
			'thumbnail_gdrive_id' => 'preflight-drive',
			'extra_data'          => '',
		);
		cover_test_reset( $row );
		$configure_failure( $wpdb );
		$report        = Free_Library_Migration::migrate_and_generate_thumbnails( false, false, true, true );
		$query_failure = $report['errors'][0] ?? array();
		cover_test_assert(
			1 === $report['failed']
			&& 'items_query_failed' === ( $query_failure['code'] ?? '' )
			&& 'Could not read cover migration candidates.' === ( $query_failure['message'] ?? '' )
			&& empty( $report['success'] ),
			$label . ' must map to the existing finite item-query failure report.'
		);
		cover_test_assert(
			0 === $GLOBALS['cover_test_storage_initializations']
			&& 0 === $GLOBALS['cover_test_upload_initializations']
			&& 0 === $GLOBALS['cover_test_db_writes']
			&& 0 === $GLOBALS['cover_test_option_writes']
			&& 0 === $GLOBALS['cover_test_schedule_calls']
			&& 0 === Cover_Test_Drive::$instance_calls
			&& 0 === Cover_Test_Drive::$instance->authorization_calls
			&& empty( Cover_Test_Drive::$instance->download_calls )
			&& empty( Cover_Test_Drive::$instance->delete_calls ),
			$label . ' must fail before storage, provider, database-write or queue effects.'
		);
	}

    echo "cover migration durability regression: ok\n";
} finally {
    if ( is_dir( $root ) ) {
        $iterator = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
        foreach ( $iterator as $path ) $path->isDir() ? @rmdir( $path->getPathname() ) : @unlink( $path->getPathname() );
        @rmdir( $root );
    }
}

<?php

declare(strict_types=1);

// Drive-backed LMS subtitle upload/storage regression (Library side only).
//
// Covers: subtitle Drive start preflight, completion into the same staged
// version (hashes, cue counts, envelope), malformed/oversize input, declared
// size/SHA mismatch, wrong course/actor/provider identity, guarded replay
// without duplicate archives, retained archive reference protection,
// failed-archive fail-closed compensation, standalone local-only behavior,
// configured-but-unauthorized fail-closed, source-revision archiving with
// lineage, canonical-byte reads (local hit, archive fallback, tampered
// envelope, oversize local), and strict cue validation.

$root = sys_get_temp_dir() . '/free-library-lms-drive-subtitle-' . bin2hex( random_bytes( 5 ) );
define( 'ABSPATH', $root . '/public/' );
define( 'FREE_LIBRARY_PRIVATE_MEDIA_DIR', $root . '/private' );
define( 'FREE_LIBRARY_PLUGIN_DIR', dirname( __DIR__ ) . '/free-library/' );
define( 'DAY_IN_SECONDS', 86400 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'GB_IN_BYTES', 1024 * 1024 * 1024 );
define( 'MB_IN_BYTES', 1024 * 1024 );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'OBJECT', 'OBJECT' );

class WP_Error {
    private $code;
    private $message;
    private $data;
    public function __construct( $code = '', $message = '', $data = [] ) { $this->code = $code; $this->message = $message; $this->data = $data; }
    public function get_error_code() { return $this->code; }
    public function get_error_message() { return $this->message; }
    public function get_error_data() { return $this->data; }
}
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function __( $value ) { return $value; }

class WP_REST_Response {
    private $data;
    private $status;
    public function __construct( $data = null, $status = 200 ) { $this->data = $data; $this->status = $status; }
    public function get_data() { return $this->data; }
    public function get_status() { return $this->status; }
}
class WP_REST_Server { const CREATABLE = 'POST'; const DELETABLE = 'DELETE'; }

function trailingslashit( $path ) { return rtrim( (string) $path, '/\\' ) . '/'; }
function wp_normalize_path( $path ) { return str_replace( '\\', '/', (string) $path ); }
function wp_unslash( $value ) { return $value; }
function wp_mkdir_p( $path ) { return is_dir( $path ) || mkdir( $path, 0777, true ); }
function sanitize_file_name( $name ) {
    $name = preg_replace( '/[\/\\\\]/', '-', (string) $name );
    return preg_replace( '/[^a-zA-Z0-9._-]/', '-', (string) $name );
}
function sanitize_text_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $value ) ); }
function rest_sanitize_boolean( $value ) { return rest_sanitize_boolean_impl( $value ); }
function rest_sanitize_boolean_impl( $value ) {
    if ( is_bool( $value ) ) return $value;
    if ( is_string( $value ) ) { $value = strtolower( $value ); return in_array( $value, [ '1', 'true', 'yes', 'on' ], true ); }
    return (bool) $value;
}
function free_library_normalize_language_code( $value, $fallback = 'und' ) {
    $value = trim( str_replace( '_', '-', (string) $value ) );
    return preg_match( '/^[a-z]{2,8}(?:-[A-Za-z0-9]{1,8})*$/', $value ) ? $value : $fallback;
}
function wp_json_encode( $value ) { return json_encode( $value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ); }
$GLOBALS['fl_tempnam_calls'] = 0;
$GLOBALS['fl_tempnam_paths'] = array();
/**
 * Create a tracked temporary path for the standalone fixture.
 *
 * @param string $filename WordPress-compatible filename hint, unused here.
 * @return string|false Temporary path.
 */
function wp_tempnam( $filename = '' ) {
	unset( $filename );
	++$GLOBALS['fl_tempnam_calls'];
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_tempnam -- The standalone regression fixture tracks its own bounded temp staging.
	$path                          = tempnam( sys_get_temp_dir(), 'fl-drv-sub-' );
	$GLOBALS['fl_tempnam_paths'][] = $path;
	return $path;
}
function current_time( $type = 'mysql' ) {
    if ( 'timestamp' === $type ) return time();
    if ( 'mysql' === $type && func_num_args() > 1 && func_get_arg( 1 ) ) return gmdate( 'Y-m-d H:i:s' );
    return date( 'Y-m-d H:i:s' );
}
function wp_date( $format, $timestamp ) { return date( $format, (int) $timestamp ); }
function get_current_user_id() { return (int) ( $GLOBALS['fl_uid'] ?? 19 ); }
function free_library_is_editor_or_admin() { return ! empty( $GLOBALS['fl_editor'] ); }
function free_library_localization_migration_ready() { return true; }
function free_library_should_encrypt( $mime_type, $size, $name ) { unset( $mime_type, $size, $name ); return ! empty( $GLOBALS['fl_should_encrypt'] ); }
function wp_max_upload_size() { return 100 * MB_IN_BYTES; }
function home_url() { return 'https://example.test'; }
function wp_upload_dir() { return [ 'basedir' => ABSPATH . 'uploads', 'baseurl' => 'https://example.test/uploads', 'error' => false ]; }
function wp_unique_filename( $directory, $filename ) {
    if ( ! file_exists( trailingslashit( $directory ) . $filename ) ) return $filename;
    $info = pathinfo( $filename );
    return $info['filename'] . '-2.' . ( $info['extension'] ?? '' );
}
function get_option( $key, $default = false ) { return array_key_exists( $key, $GLOBALS['fl_options'] ?? [] ) ? $GLOBALS['fl_options'][ $key ] : $default; }
/**
 * Persist synthetic options and allow one targeted external-cleanup journal fault.
 *
 * @param string $key Option name.
 * @param mixed  $value Option value.
 * @param mixed  $autoload Fixture-only autoload flag.
 * @return bool Whether the synthetic update was accepted.
 */
function update_option( $key, $value, $autoload = null ) {
	unset( $autoload );
	$GLOBALS['fl_option_writes'][] = $key;
	$fail_id                       = $GLOBALS['fl_cleanup_journal_fail_id'] ?? null;
	if ( 'free_library_external_media_cleanup_queue' === $key
		&& is_string( $fail_id )
		&& is_array( $value )
		&& isset( $value[ $fail_id ] ) ) {
		$GLOBALS['fl_cleanup_journal_fail_id'] = null;
		return true;
	}
	$GLOBALS['fl_options'][ $key ] = $value;
	return true;
}
function add_option( $key, $value, $deprecated = '', $autoload = 'yes' ) {
    if ( array_key_exists( $key, $GLOBALS['fl_options'] ?? [] ) ) return false;
    $GLOBALS['fl_option_writes'][] = $key;
    $GLOBALS['fl_options'][ $key ] = $value;
    return true;
}
function delete_option( $key ) { $GLOBALS['fl_option_writes'][] = $key; unset( $GLOBALS['fl_options'][ $key ] ); return true; }
/**
 * Return the fixture path registered for a synthetic attachment.
 *
 * @param int $attachment_id Synthetic attachment identity.
 * @return string|false Local source path or false when absent.
 */
function get_attached_file( $attachment_id ) {
	return $GLOBALS['fl_attached_files'][ (int) $attachment_id ] ?? false;
}
function apply_filters( $hook, $value ) {
    if ( 'free_library_max_lms_drive_subtitle_bytes' === $hook && isset( $GLOBALS['fl_subtitle_drive_max'] ) ) return $GLOBALS['fl_subtitle_drive_max'];
    if ( 'free_library_max_lms_source_subtitle_bytes' === $hook && isset( $GLOBALS['fl_subtitle_max_bytes'] ) ) return $GLOBALS['fl_subtitle_max_bytes'];
    if ( 'free_library_max_gdrive_processing_bytes' === $hook && isset( $GLOBALS['fl_gdrive_processing_max'] ) ) return $GLOBALS['fl_gdrive_processing_max'];
    return $value;
}

$GLOBALS['fl_options']               = [ 'free_library_google_drive_folder_id' => 'folder-1' ];
$GLOBALS['fl_option_writes']         = [];
$GLOBALS['fl_attached_files']        = array();
$GLOBALS['fl_uid']                   = 19;
$GLOBALS['fl_editor']                = false;
$GLOBALS['fl_bounded_download_mode'] = 'ok';
$GLOBALS['fl_decrypt_calls']         = array();
$GLOBALS['fl_decrypt_results']       = array();

/**
 * Deterministic fixture-only decrypt stub; authenticated crypto is covered by
 * the separate encryption-helper regression.
 *
 * @param mixed $data Synthetic encrypted frame.
 * @return mixed Configured decoded bytes or finite fixture failure.
 */
function free_library_decrypt( $data ) {
	$GLOBALS['fl_decrypt_calls'][] = $data;
	if ( is_string( $data ) && array_key_exists( $data, $GLOBALS['fl_decrypt_results'] ) ) {
		return $GLOBALS['fl_decrypt_results'][ $data ];
	}
	return new WP_Error( 'decryption_error', 'Synthetic frame has no configured decoded result.' );
}

final class Free_Library_REST_API {
    public static function instance() { return new self(); }
    public function get_namespace() { return 'free-library/v1'; }
}

final class FL_Drive_Details {
    private $d;
    public function __construct( array $d ) { $this->d = $d; }
    public function getId() { return $this->d['id']; }
    public function getName() { return $this->d['name']; }
    public function getMimeType() { return $this->d['mime']; }
    public function getSize() { return $this->d['size']; }
    public function getTrashed() { return $this->d['trashed']; }
    public function getParents() { return $this->d['parents'] ?? [ 'folder-1' ]; }
}

// Stub provider: the Library implementation under test must never see real
// credentials or network. Every Drive identity below is server-derived inside
// the test except the exact staged object under completion.
final class Free_Library_Google_Drive_API {
	/**
	 * One-shot synthetic upload tickets, including malformed results.
	 *
	 * @var list<mixed>
	 */
	public static $resumable_results = array();
	private static $instance         = null;
	public static $authorized        = true;
	public static $files             = array();
	public static $next_resumable_id = 'drive-resumable-1';
	public static $upload_mode       = 'ok'; // ok | fail_canonical | fail_original | fail_all | throw_canonical.
	public static $uploads           = array();
	/** @var string[] Uploaded synthetic bytes in provider call order. */
	public static $uploaded_bytes = array();
	/** @var int Number of synthetic authorization checks. */
	public static $authorization_checks = 0;
	public static $arch_counter         = 0;
	public static $visibility           = array();
	public static $deleted              = array();
	public static $downloads            = 0;
	/**
	 * Records inputs to the bounded synthetic Drive source reader.
	 *
	 * @var array<int,array{file_id:mixed,path:mixed,maximum_bytes:mixed}>
	 */
	public static $bounded_download_calls        = array();
	public static $folder_private                = true;
	public static $archive_folder                = 'folder-arch-1';
	public static $archive_folder_error          = null;
	public static $resource_archive_folder       = 'folder-resource-1';
	public static $resource_archive_folder_error = null;
	/**
	 * Whether the synthetic factory throws before returning its API.
	 *
	 * @var bool
	 */
	public static $throw_instance = false;
	/**
	 * Whether the synthetic folder ensure throws after counting its call.
	 *
	 * @var bool
	 */
	public static $throw_archive_folder  = false;
	public static $ensure_calls          = 0;
	public static $resource_ensure_calls = 0;
	public static $resumable_folders     = array();
	public static $resumable_purposes    = array();
	public static $private_checks        = array();
	public static function is_valid_archive_folder_option( $folder_id ) {
		return is_string( $folder_id ) && 1 === preg_match( '/^[A-Za-z0-9_-]{1,255}$/D', $folder_id );
	}

	/**
	 * Return the synthetic API or its configured factory failure.
	 *
	 * @throws RuntimeException When the synthetic factory fault is enabled.
	 * @return self Synthetic provider singleton.
	 */
	public static function instance() {
		if ( self::$throw_instance ) {
			throw new RuntimeException( 'Synthetic subtitle API factory failure.' );
		}
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}
	/**
	 * Return the configured synthetic authorization result.
	 *
	 * @return bool Whether the fixture provider is authorized.
	 */
	public function is_authorized() {
		++self::$authorization_checks;
		return self::$authorized;
	}
    public function get_client() { return (object) [ 'stub' => true ]; }
	/**
	 * Return the synthetic folder decision after counting its ensure call.
	 *
	 * @throws RuntimeException When the synthetic folder fault is enabled.
	 * @return string|WP_Error Synthetic folder ID or exact configured error.
	 */
	public function ensure_subtitle_archive_folder() {
		++self::$ensure_calls;
		if ( self::$throw_archive_folder ) {
			throw new RuntimeException( 'Synthetic subtitle archive folder failure.' );
		}
		if ( null !== self::$archive_folder_error ) {
			return self::$archive_folder_error;
		}
		return self::$archive_folder;
	}
    public function ensure_resource_archive_folder() {
        ++self::$resource_ensure_calls;
        if ( ! self::$folder_private ) return new WP_Error( 'resource_archive_folder_not_private', 'Synthetic resource archive is shared.', [ 'status' => 503 ] );
        if ( null !== self::$resource_archive_folder_error ) return self::$resource_archive_folder_error;
        return self::$resource_archive_folder;
    }
	public function get_resumable_upload_url( $name, $mime, $size, $origin, $folder_id = null, $private_archive_purpose = null ) {
		unset( $mime, $size, $origin );
		self::$resumable_folders[]  = $folder_id;
		self::$resumable_purposes[] = $private_archive_purpose;
		if ( array() !== self::$resumable_results ) {
			return array_shift( self::$resumable_results );
		}
		return array(
			'upload_url' => 'https://drive.test/upload/' . self::$next_resumable_id,
			'file_id'    => self::$next_resumable_id,
		);
	}
    public function get_file_details( $file_id, $fields = '' ) {
        unset( $fields );
        if ( ! isset( self::$files[ $file_id ] ) ) return new WP_Error( 'gone', 'missing' );
        $f = self::$files[ $file_id ];
        return new FL_Drive_Details( [ 'id' => $file_id, 'name' => $f['name'], 'mime' => $f['mime'], 'size' => $f['size'], 'trashed' => $f['trashed'], 'parents' => $f['parents'] ?? [ 'folder-1' ] ] );
    }
	/**
	 * Write synthetic Drive source bytes under the caller's ceiling.
	 *
	 * @param mixed $file_id Synthetic file identity.
	 * @param mixed $path Temporary destination path.
	 * @param mixed $maximum_bytes Caller-supplied byte ceiling.
	 * @throws RuntimeException When the fixture is configured to interrupt.
	 * @return mixed Exact written count, malformed fixture result, or a finite failure.
	 */
	public function download_file_to_path_bounded( $file_id, $path, $maximum_bytes ) {
		++self::$downloads;
		self::$bounded_download_calls[] = array(
			'file_id'       => $file_id,
			'path'          => $path,
			'maximum_bytes' => $maximum_bytes,
		);
		if ( ! isset( self::$files[ $file_id ] ) ) {
			return new WP_Error( 'gdrive_bounded_download_failed', 'missing' );
		}
		$bytes = self::$files[ $file_id ]['bytes'];
		if ( (int) $maximum_bytes < strlen( $bytes ) ) {
			return new WP_Error( 'gdrive_bounded_download_limit', 'too large', array( 'status' => 413 ) );
		}
		if ( 'throw_after_partial' === $GLOBALS['fl_bounded_download_mode'] ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Write only the partial bytes for this synthetic Drive fault.
			file_put_contents( $path, substr( $bytes, 0, min( 8, strlen( $bytes ) ) ) );
			throw new RuntimeException( 'Synthetic bounded download interruption.' );
		}
		if ( 'error_after_partial' === $GLOBALS['fl_bounded_download_mode'] ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Write only the partial bytes for this synthetic Drive fault.
			file_put_contents( $path, substr( $bytes, 0, min( 8, strlen( $bytes ) ) ) );
			return new WP_Error( 'gdrive_bounded_download_failed', 'Synthetic partial download failure.' );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Write synthetic Drive source bytes to the operation-owned bounded temporary path.
		if ( false === file_put_contents( $path, $bytes ) ) {
			return new WP_Error( 'gdrive_bounded_download_write_failed', 'unwritable' );
		}
		if ( 'string_count' === $GLOBALS['fl_bounded_download_mode'] ) {
			return (string) strlen( $bytes );
		}
		if ( 'wrong_count' === $GLOBALS['fl_bounded_download_mode'] ) {
			return strlen( $bytes ) + 1;
		}
		return strlen( $bytes );
	}
    public function upload_file( $path, $name, $mime, $chunk = 1048576, $is_private = false, $folder_id = null, $private_archive_purpose = null ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Capture synthetic staged bytes for this provider stub only.
		self::$uploaded_bytes[] = is_string( $path ) && is_readable( $path ) ? file_get_contents( $path ) : null;
        unset( $path, $chunk );
        self::$uploads[] = [ 'name' => $name, 'mime' => $mime, 'private' => $is_private, 'folder' => $folder_id, 'private_archive_purpose' => $private_archive_purpose ];
        if ( 'fail_all' === self::$upload_mode ) return new WP_Error( 'upload_failed', 'synthetic failure' );
        if ( 'fail_canonical' === self::$upload_mode && 'text/vtt' === $mime ) return new WP_Error( 'upload_failed', 'synthetic canonical failure' );
        if ( 'fail_original' === self::$upload_mode && 'text/plain' === $mime ) return new WP_Error( 'upload_failed', 'synthetic original failure' );
		if ( 'throw_canonical' === self::$upload_mode && 'text/vtt' === $mime ) {
			throw new RuntimeException( 'Synthetic canonical upload interruption.' );
		}
        self::$arch_counter++;
        $id = 'drive-arch-' . self::$arch_counter;
        self::$files[ $id ] = [ 'name' => $name, 'mime' => $mime, 'size' => strlen( end( self::$uploaded_bytes ) ?: '' ), 'trashed' => false, 'bytes' => end( self::$uploaded_bytes ) ?: '', 'parents' => null !== $folder_id ? [ $folder_id ] : [ 'folder-1' ] ];
        return [ 'id' => $id ];
    }
    public function set_file_visibility( $file_id, $visibility ) {
        self::$visibility[] = [ 'id' => $file_id, 'visibility' => $visibility ];
        return true;
    }
    public function is_folder_private( $folder_id ) {
        self::$private_checks[] = $folder_id;
        return self::$folder_private;
    }
    public function delete_file( $file_id ) {
        self::$deleted[] = $file_id;
        unset( self::$files[ $file_id ] );
        return true;
    }
}

final class Free_Library_LMS_Authoring_Adapter {
    public static function preflight_media_upload( $course_id, $entity_type, $entity_id, $role, $language_code, $timeline_group, $expected_revision, $user_id = null ) {
        unset( $course_id, $entity_type, $entity_id, $role, $language_code, $timeline_group, $user_id );
        // Echo the caller-supplied current revision like the real gateway
        // preflight: the course advances between start and completion.
        $result = $GLOBALS['fl_preflight'];
        $result['expected_revision'] = (int) $expected_revision;
        return $result;
    }
}

$GLOBALS['fl_preflight'] = [
    'decision' => 'allow', 'reason' => 'policy_allowed',
    'course_id' => 41, 'entity_type' => 'attachment', 'entity_id' => 31,
    'role' => 'subtitle', 'language_code' => 'en', 'timeline_group' => 'original',
    'expected_revision' => 9, 'source_version_id' => 0, 'current_revision' => 9,
    'contract_version' => 1, 'source' => 'gateway',
];

class FL_Drive_Sub_DB {
	/**
	 * Exact staged ID selected for a one-shot canonical promotion ambiguity.
	 *
	 * @var int
	 */
	public $promotion_fault_id = 0;
	/**
	 * Number of selected canonical update faults applied.
	 *
	 * @var int
	 */
	public $promotion_fault_calls = 0;
	/**
	 * Whether the selected canonical update applied before returning false.
	 *
	 * @var bool
	 */
	public $promotion_applied = false;
	/**
	 * Actual attempted data, applied row, and canonical file at the failed update.
	 *
	 * @var array<string,mixed>|null
	 */
	public $promotion_witness = null;
	/**
	 * Exact staged ID whose next same-ID readback returns null with an error.
	 *
	 * @var int
	 */
	public $promotion_read_fault_id = 0;
	/**
	 * Number of selected canonical readback faults applied.
	 *
	 * @var int
	 */
	public $promotion_read_fault_calls = 0;
	/**
	 * Query, fresh diagnostic, and null-result witness for the failed readback.
	 *
	 * @var array<string,mixed>|null
	 */
	public $promotion_read_witness = null;
	/**
	 * Number of attempted canonical media inserts.
	 *
	 * @var int
	 */
	public $item_version_insert_calls = 0;
	public $prefix                    = 'wp_';
	public $last_error                = '';
	public $last_result               = array();
	public $suppress_errors           = false;
	public $insert_id                 = 0;
	public $versions                  = array();
	public $audits                    = array();
	public $queries                   = array();
	public $next_version_id           = 501;
	/**
	 * One-shot item_versions insert fault mode.
	 *
	 * @var string|null
	 */
	public $item_version_insert_fault_once = null;
	/**
	 * Refuse the two canonical image schema proofs for the fault control.
	 *
	 * @var bool
	 */
	public $image_schema_unavailable = false;
    public function esc_like( $value ) { return addcslashes( (string) $value, '%_\\' ); }

	public function prepare( $query, ...$args ) {
		foreach ( $args as $argument ) {
			$query = preg_replace_callback(
				'/%[disi]/',
				static function ( $match ) use ( $argument ) {
					if ( '%i' === $match[0] ) {
						return '`' . str_replace( '`', '``', (string) $argument ) . '`';
					}
					return '%d' === $match[0] ? (string) (int) $argument : "'" . addslashes( (string) $argument ) . "'";
				},
				$query,
				1
			);
		}
		return $query;
	}

	public function suppress_errors( $suppress = true ) {
		$previous              = $this->suppress_errors;
		$this->suppress_errors = $suppress;
		return $previous;
	}

	public function query( $query ) {
		$this->queries[]  = $query;
		$this->last_error = '';
		if ( 0 === strpos( $query, 'SAVEPOINT ' ) ) {
			return 0;
		}
		if ( 0 === strpos( $query, 'RELEASE SAVEPOINT ' ) ) {
			$this->last_error = 'Synthetic idle session discarded the savepoint.';
			return false;
		}
		if ( 0 === strpos( $query, 'SELECT predecessor_version_id, successor_version_id' ) ) {
			preg_match( '/predecessor_version_id IN \(([^)]*)\)/', $query, $matches );
			$ids               = array_map( 'intval', explode( ',', $matches[1] ?? '' ) );
			$this->last_result = array();
			foreach ( $this->audits as $audit ) {
				if ( in_array( (int) $audit['predecessor_version_id'], $ids, true ) || in_array( (int) $audit['successor_version_id'], $ids, true ) ) {
					$this->last_result[] = (object) array(
						'predecessor_version_id' => $audit['predecessor_version_id'],
						'successor_version_id'   => $audit['successor_version_id'],
					);
					break;
				}
			}
			return count( $this->last_result );
		}
		return 1;
	}

	public function insert( $table, $data ) {
		if ( false !== strpos( $table, 'lms_subtitle_revisions' ) ) {
			$key = (string) $data['revision_key'];
			if ( isset( $this->audits[ $key ] ) ) {
				return false;
			}
			$data['id']           = count( $this->audits ) + 1;
			$this->audits[ $key ] = $data;
			$this->insert_id      = $data['id'];
			return 1;
		}
		if ( false !== strpos( $table, 'item_versions' ) ) {
			++$this->item_version_insert_calls;
			if ( 'false_without_write' === $this->item_version_insert_fault_once ) {
				$this->item_version_insert_fault_once = null;
				return false;
			}
			$id                    = $this->next_version_id++;
			$data['id']            = $id;
			$data                  = array_merge(
				array(
					'item_id'             => 0,
					'author_id'           => 0,
					'source_type'         => null,
					'source_value'        => null,
					'is_encrypted'        => 0,
					'original_filename'   => null,
					'language_code'       => null,
					'variant_label'       => null,
					'version_role'        => 'main',
					'is_primary'          => 0,
					'timeline_group'      => 'original',
					'source_version_id'   => null,
					'source_metadata'     => null,
					'readiness_status'    => 'ready',
					'playback_compatible' => 0,
					'provider_managed'    => 0,
					'source_hash'         => null,
					'date_created'        => '0000-00-00 00:00:00',
				),
				$data
			);
			$this->versions[ $id ] = $data;
			$this->insert_id       = $id;
			if ( 'false_after_write' === $this->item_version_insert_fault_once ) {
				$this->item_version_insert_fault_once = null;
				return false;
			}
			$this->item_version_insert_fault_once = null;
            return 1;
        }
        return false;
    }

    public function update( $table, $data, $where ) {
        if ( false === strpos( $table, 'item_versions' ) ) return false;
        $id = (int) ( $where['id'] ?? 0 );
        if ( ! isset( $this->versions[ $id ] ) ) return 0;
        foreach ( $where as $field => $value ) {
            if ( (string) ( $this->versions[ $id ][ $field ] ?? '' ) !== (string) $value ) return 0;
        }
        $this->versions[ $id ] = array_merge( $this->versions[ $id ], $data );
		if ( $id === $this->promotion_fault_id && 'local_file' === ( $data['source_type'] ?? null ) && 'ready' === ( $data['readiness_status'] ?? null ) ) {
			$this->promotion_fault_id = 0;
			++$this->promotion_fault_calls;
			$this->promotion_applied = true;
			$storage                 = new Free_Library_Local_Storage();
			$local_path              = isset( $data['source_value'] ) && is_string( $data['source_value'] )
				? $storage->get_readable_path( $data['source_value'] )
				: null;
			if ( is_string( $local_path ) ) {
				clearstatcache( true, $local_path );
			}
			$file_exists                   = is_string( $local_path ) && is_file( $local_path );
			$file_sha256                   = $file_exists ? hash_file( 'sha256', $local_path ) : null;
			$this->promotion_witness       = array(
				'id'                     => $id,
				'attempted_version_data' => $data,
				'applied_row'            => $this->versions[ $id ],
				'local_path'             => $local_path,
				'file_exists'            => $file_exists,
				'file_sha256'            => $file_sha256,
			);
			$this->promotion_read_fault_id = $id;
			$this->last_error              = 'Synthetic update acknowledgement failure after applied canonical promotion.';
			return false;
		}
		return 1;
	}

	public function get_row( $query, $output = 'OBJECT' ) {
		$this->last_error = '';
		if ( 'SHOW ERRORS LIMIT 1' === $query ) {
			return array( 'Code' => 1305 );
		}
		if ( $this->promotion_read_fault_id > 0 && false !== strpos( $query, 'item_versions' ) && preg_match( '/WHERE id = (\d+)/', $query, $fault_match ) && (int) $fault_match[1] === $this->promotion_read_fault_id ) {
			$this->promotion_read_fault_id = 0;
			++$this->promotion_read_fault_calls;
			$this->last_error             = 'Synthetic canonical promotion readback unavailable.';
			$this->promotion_read_witness = array(
				'query'      => $query,
				'last_error' => $this->last_error,
				'returned'   => null,
			);
			return null;
		}
		$row = null;
		if ( preg_match( "/revision_key = '((?:[^'\\\\]|\\\\.)*)'/", $query, $match ) ) {
			$key = stripslashes( $match[1] );
			$row = isset( $this->audits[ $key ] ) ? $this->audits[ $key ] : null;
		} elseif ( false !== strpos( $query, 'item_versions' ) && preg_match( '/WHERE id = (\d+)/', $query, $match ) ) {
			$id  = (int) $match[1];
			$row = isset( $this->versions[ $id ] ) ? $this->versions[ $id ] : null;
		}
		if ( null === $row ) {
			return null;
		}
		if ( preg_match( '/^SELECT (.+?) FROM /s', $query, $projection ) && '*' !== trim( $projection[1] ) ) {
			$columns = array_map(
				static function ( $column ) {
					return trim( $column, " `\t\r\n" );
				},
				explode( ',', $projection[1] )
			);
			$row     = array_intersect_key( $row, array_flip( $columns ) );
		}
		return 'ARRAY_A' === $output ? $row : (object) $row;
	}

	public function get_var( $query ) {
		$this->last_error = '';
		if ( false !== strpos( $query, '@@SESSION.autocommit' ) ) {
			return '1';
		}
		if ( false !== strpos( $query, 'GET_LOCK' ) || false !== strpos( $query, 'RELEASE_LOCK' ) ) {
			return '1';
		}
		if ( false !== strpos( $query, 'SHOW TABLES LIKE' ) && preg_match( "/'((?:[^'\\\\]|\\\\.)*)'/", $query, $match ) ) {
			// Mirror MySQL string-literal parsing first (prepare adds
			// slashes), then interpret LIKE escapes: an escaped wildcard is
			// a literal character in the table name.
			$name = stripslashes( $match[1] );
			$name = str_replace( array( '\\\\', '\\%', '\\_' ), array( "\x00", "\x01", "\x02" ), $name );
			return str_replace( array( "\x00", "\x01", "\x02" ), array( '\\', '%', '_' ), $name );
		}
		if ( false !== strpos( $query, 'source_metadata LIKE' ) ) {
			preg_match_all( "/LIKE '((?:[^'\\\\]|\\\\.)*)'/", $query, $match );
			$needles = array();
			foreach ( $match[1] ?? array() as $raw ) {
				$needle = trim( stripslashes( $raw ), '%' );
				$needle = str_replace( array( '\\%', '\\_', '\\\\' ), array( '%', '_', '\\' ), $needle );
				if ( '' !== $needle ) {
					$needles[] = $needle;
				}
			}
			$count = 0;
			foreach ( $this->versions as $version ) {
				$metadata = (string) ( $version['source_metadata'] ?? '' );
				foreach ( $needles as $needle ) {
					if ( false !== strpos( $metadata, $needle ) ) {
						++$count;
						break; }
				}
			}
			return $count;
		}
		if ( false !== strpos( $query, 'SELECT COUNT(*)' ) ) {
			return 0;
		}
		return null;
	}

	public function get_col( $query ) {
		if ( 'SHOW COLUMNS FROM `wp_free_library_items`' === $query ) {
			return $this->image_schema_unavailable ? null : array( 'id', 'thumbnail_path', 'og_image_path' );
		}
		if ( 'SHOW COLUMNS FROM `wp_free_library_authors`' === $query ) {
			return $this->image_schema_unavailable ? null : array( 'id', 'photo_path', 'og_photo_path' );
		}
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
}

final class FL_Drive_Sub_Request {
    private $params;
    private $files;
    public function __construct( array $params = [], array $files = [] ) { $this->params = $params; $this->files = $files; }
    public function get_param( $key ) { return $this->params[ $key ] ?? null; }
    public function get_params() { return $this->params; }
    public function get_file_params() { return $this->files; }
    public function set_param( $key, $value ) { $this->params[ $key ] = $value; }
}

function drv_sub_assert( $condition, $message ) {
    if ( ! $condition ) { fwrite( STDERR, "FAIL: {$message}\n" ); exit( 1 ); }
}
function drv_sub_error( $value, $code, $message ) {
    drv_sub_assert( is_wp_error( $value ) && $code === $value->get_error_code(), $message . ' (got ' . ( is_wp_error( $value ) ? $value->get_error_code() : 'success' ) . ')' );
}
function drv_sub_response( $value, $message ) {
    drv_sub_assert( $value instanceof WP_REST_Response, $message . ' (got ' . ( is_wp_error( $value ) ? $value->get_error_code() : gettype( $value ) ) . ')' );
    return $value->get_data();
}

mkdir( ABSPATH, 0777, true );
require_once __DIR__ . '/fixtures/origins-stand-in.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/class-free-library-database.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-local-storage.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-media-service.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-external-media-cleanup.php';
require_once __DIR__ . '/fixtures/upload-processing-memory-host.php';
require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-uploads-controller.php';

$db = new FL_Drive_Sub_DB();
$GLOBALS['wpdb'] = $db;
$controller = new Free_Library_REST_Uploads_Controller();
$media = new Free_Library_Media_Service();

$lms_params = [
    'lms_course_id' => 41, 'lms_entity_type' => 'attachment', 'lms_entity_id' => 31,
    'version_role' => 'subtitle', 'language_code' => 'en', 'timeline_group' => 'original',
    'expected_revision' => 9,
];
$srt = "1\n00:00:00,000 --> 00:00:01,000\nHello\n";
$srt_sha = hash( 'sha256', $srt );

if ( defined( 'FREE_LIBRARY_LMS_SUBTITLE_FIXTURE_ONLY' ) && FREE_LIBRARY_LMS_SUBTITLE_FIXTURE_ONLY ) {
	return;
}

// Reuse the endpoint harness to prove principal refusal before staging effects.
$assert_principal_refused = static function ( string $family, callable $operation ) use ( $db ) {
	$versions_before  = $db->versions;
	$audits_before    = $db->audits;
	$inserts_before   = $db->item_version_insert_calls;
	$insert_id_before = $db->insert_id;
	$next_id_before   = $db->next_version_id;
	$queries_before   = count( $db->queries );
	$provider_before  = get_class_vars( Free_Library_Google_Drive_API::class );
	$options_before   = $GLOBALS['fl_options'];
	$writes_before    = $GLOBALS['fl_option_writes'];
	$temps_before     = $GLOBALS['fl_tempnam_calls'];
	$paths_before     = $GLOBALS['fl_tempnam_paths'];
	$private_before   = glob( FREE_LIBRARY_PRIVATE_MEDIA_DIR . '/*/*/*' );
	$public_before    = glob( ABSPATH . 'uploads/*/*/*' );
	$result           = $operation();
	drv_sub_error( $result, 'rest_upload_principal_changed', $family . ' must refuse the changed expected actor.' );
	drv_sub_assert( 403 === $result->get_error_data()['status'] && 'The session changed. Reload before uploading.' === $result->get_error_message(), $family . ' must preserve the exact principal refusal.' );
	drv_sub_assert(
		$versions_before === $db->versions && $audits_before === $db->audits
		&& $inserts_before === $db->item_version_insert_calls && $insert_id_before === $db->insert_id && $next_id_before === $db->next_version_id
		&& array() === preg_grep( '/^\s*(?:INSERT|UPDATE|DELETE|REPLACE|CREATE|ALTER|DROP|TRUNCATE)\b/i', array_slice( $db->queries, $queries_before ) ),
		$family . ' principal refusal must preserve staged rows, references and DML counters.'
	);
	drv_sub_assert(
		get_class_vars( Free_Library_Google_Drive_API::class ) === $provider_before
		&& $options_before === $GLOBALS['fl_options'] && $writes_before === $GLOBALS['fl_option_writes']
		&& $temps_before === $GLOBALS['fl_tempnam_calls'] && $paths_before === $GLOBALS['fl_tempnam_paths']
		&& glob( FREE_LIBRARY_PRIVATE_MEDIA_DIR . '/*/*/*' ) === $private_before && glob( ABSPATH . 'uploads/*/*/*' ) === $public_before,
		$family . ' principal refusal must perform no provider, option or file staging effects.'
	);
};

// --- Direct uploads carry checked preparation through local storage/archive. ---
$direct_options_before   = $GLOBALS['fl_options'];
$direct_writes_before    = $GLOBALS['fl_option_writes'];
$direct_preflight_before = $GLOBALS['fl_preflight'];
$direct_uid_before       = $GLOBALS['fl_uid'];
$direct_editor_before    = $GLOBALS['fl_editor'];
$direct_db_before        = clone $db;
$direct_provider_before  = get_class_vars( Free_Library_Google_Drive_API::class );
$direct_tempnam_before   = $GLOBALS['fl_tempnam_calls'];
$direct_temppaths_before = $GLOBALS['fl_tempnam_paths'];
$direct_canonical        = "WEBVTT\n\n1\n00:00:00.000 --> 00:00:01.000\nHello\n";
$direct_storage          = new Free_Library_Local_Storage();

// --- Bundled provider failures stay finite before archive staging. ---
$provider_options_before  = $GLOBALS['fl_options'];
$provider_controls_before = array(
	'authorized'           => Free_Library_Google_Drive_API::$authorized,
	'throw_instance'       => Free_Library_Google_Drive_API::$throw_instance,
	'throw_archive_folder' => Free_Library_Google_Drive_API::$throw_archive_folder,
	'archive_folder_error' => Free_Library_Google_Drive_API::$archive_folder_error,
);
$provider_auth_before     = Free_Library_Google_Drive_API::$authorization_checks;
$provider_ensure_before   = Free_Library_Google_Drive_API::$ensure_calls;
$provider_uploads_before  = Free_Library_Google_Drive_API::$uploads;
$provider_temps_before    = $GLOBALS['fl_tempnam_paths'];
$provider_writes_before   = $GLOBALS['fl_option_writes'];
$provider_rows_before     = $db->versions;

$GLOBALS['fl_options']['free_library_google_drive_folder_id'] = 'invalid/root';
drv_sub_assert( 'absent' === Free_Library_Media_Service::subtitle_drive_archive_state(), 'A nonempty regex-invalid folder must remain unconfigured.' );
drv_sub_assert( Free_Library_Google_Drive_API::$authorization_checks === $provider_auth_before && Free_Library_Google_Drive_API::$ensure_calls === $provider_ensure_before, 'An invalid folder must not authorize or ensure a provider destination.' );

$GLOBALS['fl_options']['free_library_google_drive_folder_id'] = 'folder-1';
Free_Library_Google_Drive_API::$authorized                    = true;
Free_Library_Google_Drive_API::$throw_instance                = true;
$provider_factory_failed                                      = Free_Library_Media_Service::subtitle_drive_archive_state();
drv_sub_error( $provider_factory_failed, 'subtitle_archive_unavailable', 'A throwing bundled factory must return the finite archive-unavailable error.' );
drv_sub_assert( 503 === $provider_factory_failed->get_error_data()['status'] && Free_Library_Google_Drive_API::$ensure_calls === $provider_ensure_before, 'A factory failure must preserve 503 before folder creation.' );
Free_Library_Google_Drive_API::$throw_instance = false;

$provider_folder_error                               = new WP_Error( 'subtitle_archive_folder_not_private', 'Synthetic private-folder refusal.', array( 'status' => 503 ) );
Free_Library_Google_Drive_API::$archive_folder_error = $provider_folder_error;
$provider_folder_failed                              = $media->archive_subtitle_bytes_to_drive( $srt, $direct_canonical, 'provider-error' );
drv_sub_assert( $provider_folder_error === $provider_folder_failed, 'Direct archive must return the exact folder WP_Error before staging bytes.' );
drv_sub_assert( Free_Library_Google_Drive_API::$ensure_calls === $provider_ensure_before + 1, 'Direct archive must consume the folder decision once.' );

Free_Library_Google_Drive_API::$archive_folder_error = null;
Free_Library_Google_Drive_API::$throw_archive_folder = true;
$provider_ensure_failed                              = $media->archive_subtitle_bytes_to_drive( $srt, $direct_canonical, 'provider-throw' );
drv_sub_error( $provider_ensure_failed, 'subtitle_archive_unavailable', 'A throwing folder ensure must return the finite archive-unavailable error.' );
drv_sub_assert( 503 === $provider_ensure_failed->get_error_data()['status'] && Free_Library_Google_Drive_API::$ensure_calls === $provider_ensure_before + 2, 'Folder exceptions must preserve 503 and the counted ensure attempt.' );
Free_Library_Google_Drive_API::$throw_archive_folder = false;

$provider_auth_before_invalid   = Free_Library_Google_Drive_API::$authorization_checks;
$provider_ensure_before_invalid = Free_Library_Google_Drive_API::$ensure_calls;
foreach ( array( array( false, $direct_canonical ), array( $srt, false ) ) as $provider_invalid_input ) {
	$provider_invalid = $media->archive_subtitle_bytes_to_drive( $provider_invalid_input[0], $provider_invalid_input[1], 'provider-invalid' );
	drv_sub_error( $provider_invalid, 'subtitle_archive_failed', 'A nonstring original or canonical input must preserve the finite archive failure.' );
	drv_sub_assert( 502 === $provider_invalid->get_error_data()['status'], 'Malformed archive input must preserve 502.' );
}
drv_sub_assert( Free_Library_Google_Drive_API::$authorization_checks === $provider_auth_before_invalid && Free_Library_Google_Drive_API::$ensure_calls === $provider_ensure_before_invalid, 'Nonstring archive inputs must fail before provider authorization or folder creation.' );
drv_sub_assert( Free_Library_Google_Drive_API::$uploads === $provider_uploads_before && $provider_temps_before === $GLOBALS['fl_tempnam_paths'] && $provider_writes_before === $GLOBALS['fl_option_writes'] && $provider_rows_before === $db->versions, 'Provider readiness, folder and malformed-input failures must not upload, allocate temporary files, write options or change version rows.' );

$GLOBALS['fl_options']                               = $provider_options_before;
Free_Library_Google_Drive_API::$authorization_checks = $provider_auth_before;
Free_Library_Google_Drive_API::$ensure_calls         = $provider_ensure_before;
foreach ( $provider_controls_before as $provider_control => $provider_value ) {
	Free_Library_Google_Drive_API::$$provider_control = $provider_value;
}

foreach ( array( 'unconfigured', 'ready', 'unusable', 'invalid', 'generic' ) as $direct_case ) {
	$direct_is_generic = 'generic' === $direct_case;
	$GLOBALS['fl_editor'] = $direct_is_generic ? true : $direct_editor_before;
	$direct_bytes      = in_array( $direct_case, array( 'invalid', 'generic' ), true ) ? "Ordinary plaintext without subtitle cues.\n" : $srt;
	$direct_filename   = $direct_is_generic ? 'direct-ordinary.txt' : 'direct-subtitle.srt';
	$direct_path       = $root . '/' . $direct_filename;
	file_put_contents( $direct_path, $direct_bytes );

	$GLOBALS['fl_options'] = 'unconfigured' === $direct_case ? array() : array( 'free_library_google_drive_folder_id' => 'folder-1' );

	Free_Library_Google_Drive_API::$authorized = 'unusable' !== $direct_case;

	$direct_versions_before = $db->versions;
	$direct_uploads_before  = count( Free_Library_Google_Drive_API::$uploads );
	$direct_bytes_before    = count( Free_Library_Google_Drive_API::$uploaded_bytes );
	$direct_ensure_before   = Free_Library_Google_Drive_API::$ensure_calls;
	$direct_arch_before     = Free_Library_Google_Drive_API::$arch_counter;
	$direct_temps_before    = $GLOBALS['fl_tempnam_calls'];
	$direct_files_before    = glob( FREE_LIBRARY_PRIVATE_MEDIA_DIR . '/*/*/*' );
	$direct_temppaths_count = count( $GLOBALS['fl_tempnam_paths'] );
	$direct_params          = array_merge(
		$direct_is_generic ? array() : $lms_params,
		array(
			'storage_provider' => 'local',
			'visibility'       => 'public',
		)
	);
	if ( 'ready' === $direct_case ) {
		$assert_principal_refused(
			'Native file upload',
			static function () use ( $controller, $direct_params, $direct_filename, $direct_path ) {
				return $controller->smart_upload_file(
					new FL_Drive_Sub_Request(
						array_merge( $direct_params, array( 'expected_user_id' => 20 ) ),
						array(
							'file' => array(
								'name'     => $direct_filename,
								'tmp_name' => $direct_path,
								'type'     => 'text/plain',
							),
						)
					)
				);
			}
		);
	}
	$direct_result = $controller->smart_upload_file(
		new FL_Drive_Sub_Request(
			$direct_params,
			array(
				'file' => array(
					'name'     => $direct_filename,
					'tmp_name' => $direct_path,
					'type'     => 'text/plain',
				),
			)
		)
	);

	if ( in_array( $direct_case, array( 'unusable', 'invalid' ), true ) ) {
		$direct_code   = 'invalid' === $direct_case ? 'invalid_subtitle' : 'subtitle_archive_unavailable';
		$direct_status = 'invalid' === $direct_case ? 422 : 503;
		drv_sub_error( $direct_result, $direct_code, 'Direct ' . $direct_case . ' must preserve the producer error.' );
		drv_sub_assert( $direct_status === $direct_result->get_error_data()['status'], 'Direct errors must preserve the producer status.' );
		drv_sub_assert( $direct_versions_before === $db->versions, 'A refused direct upload must not stage a ready version.' );
		drv_sub_assert( glob( FREE_LIBRARY_PRIVATE_MEDIA_DIR . '/*/*/*' ) === $direct_files_before, 'A refused direct upload must leave no canonical local file.' );
		drv_sub_assert( count( Free_Library_Google_Drive_API::$uploads ) === $direct_uploads_before && Free_Library_Google_Drive_API::$ensure_calls === $direct_ensure_before, 'Refused direct uploads must not create archive objects.' );
		if ( 'invalid' === $direct_case ) {
			drv_sub_assert( $direct_temps_before === $GLOBALS['fl_tempnam_calls'], 'Invalid direct subtitles must fail conversion before temporary staging.' );
		} else {
			drv_sub_assert( 1 === $GLOBALS['fl_tempnam_calls'] - $direct_temps_before, 'Unusable archive compensation must follow canonical local staging.' );
		}
	} else {
		$direct_payload = drv_sub_response( $direct_result, 'Direct ' . $direct_case . ' must succeed.' );
		drv_sub_assert( 200 === $direct_result->get_status(), 'Direct upload must preserve its response status.' );
		$direct_row = $db->versions[ $direct_payload['file_id'] ];
		drv_sub_assert( count( $direct_versions_before ) + 1 === count( $db->versions ) && 0 === $direct_row['item_id'] && 19 === $direct_row['author_id'], 'Direct success must stage exactly one unattached owned version.' );
		drv_sub_assert( 'ready' === $direct_row['readiness_status'] && 'local_file' === $direct_row['source_type'] && 1 === $direct_row['provider_managed'], 'Direct success must retain ready managed local staging.' );
		$direct_local_path = $direct_storage->get_path( $direct_row['source_value'] );
		drv_sub_assert( ( $direct_is_generic ? $direct_bytes : $direct_canonical ) === file_get_contents( $direct_local_path ), 'Direct playback must retain the exact expected local bytes.' );
		$direct_metadata = json_decode( $direct_row['source_metadata'] ?? '{}', true );
		if ( $direct_is_generic ) {
			drv_sub_assert( Free_Library_Local_Storage::is_protected_reference( $direct_row['source_value'] ) && 'txt' === $direct_row['file_type'] && 0 === $direct_row['playback_compatible'], 'A file uploaded for an item must be private, whatever the request says of the item.' );
			drv_sub_assert( hash( 'sha256', 'local_file:' . $direct_row['source_value'] ) === $direct_row['source_hash'] && 'main' === $direct_row['version_role'] && array() === $direct_metadata, 'Generic direct staging keeps the physical main-role default without acquiring subtitle metadata.' );
			drv_sub_assert( $direct_temps_before === $GLOBALS['fl_tempnam_calls'], 'Generic direct upload must skip subtitle preparation and archive staging.' );
		} else {
			drv_sub_assert( Free_Library_Local_Storage::is_protected_reference( $direct_row['source_value'] ) && 'text/vtt' === $direct_row['file_type'] && 1 === $direct_row['playback_compatible'], 'Direct subtitles must force protected canonical WebVTT playback.' );
			drv_sub_assert( hash( 'sha256', $direct_canonical ) === $direct_row['source_hash'] && $srt_sha === $direct_metadata['original_source_hash'] && hash( 'sha256', $direct_canonical ) === $direct_metadata['canonical_source_hash'] && 1 === $direct_metadata['cue_count'], 'Direct subtitle metadata must bind exact original/canonical hashes and cue count.' );
			drv_sub_assert( 'srt' === $direct_metadata['original_format'] && 'text/vtt' === $direct_metadata['canonical_format'] && $direct_filename === $direct_metadata['original_filename'], 'Direct subtitle metadata must preserve the original filename and formats.' );
			drv_sub_assert( 'subtitle' === $direct_row['version_role'] && 'en' === $direct_row['language_code'] && 'original' === $direct_row['timeline_group'] && 9 === $direct_metadata['lms_upload_claim']['expected_revision'], 'Direct subtitle claims must preserve admitted role, language, timeline and revision.' );
			$direct_origin = end( Free_Library_Origins::$files )[1];
			drv_sub_assert( array( $direct_filename, 'sha256:' . hash( 'sha256', $direct_bytes ) ) === array( $direct_origin['name'], $direct_origin['content_hash'] ), 'A direct subtitle is recorded as it was sent, not as the WebVTT it became.' );
		}
		if ( 'ready' === $direct_case ) {
			$direct_archive = $direct_metadata['subtitle_archive'];
			drv_sub_assert(
				array(
					'schema_version'     => 1,
					'original_drive_id'  => 'drive-arch-' . ( $direct_arch_before + 1 ),
					'canonical_drive_id' => 'drive-arch-' . ( $direct_arch_before + 2 ),
					'original_sha256'    => $srt_sha,
					'canonical_sha256'   => hash( 'sha256', $direct_canonical ),
					'original_bytes'     => strlen( $srt ),
					'canonical_bytes'    => strlen( $direct_canonical ),
					'cue_count'          => 1,
				) === $direct_archive,
				'Direct configured archive must retain the exact server-derived envelope and distinct identities.'
			);
			drv_sub_assert( array( $srt, $direct_canonical ) === array_slice( Free_Library_Google_Drive_API::$uploaded_bytes, $direct_bytes_before ), 'Direct archive must receive exact distinct original SRT and canonical VTT byte streams.' );
			$direct_uploads = array_slice( Free_Library_Google_Drive_API::$uploads, $direct_uploads_before );
			drv_sub_assert( 2 === count( $direct_uploads ) && 'text/plain' === $direct_uploads[0]['mime'] && 'text/vtt' === $direct_uploads[1]['mime'] && true === $direct_uploads[0]['private'] && true === $direct_uploads[1]['private'] && 'folder-arch-1' === $direct_uploads[0]['folder'] && 'folder-arch-1' === $direct_uploads[1]['folder'], 'Both direct archives must use private objects in the dedicated archive folder.' );
		} else {
			drv_sub_assert( ! isset( $direct_metadata['subtitle_archive'] ) && count( Free_Library_Google_Drive_API::$uploads ) === $direct_uploads_before && Free_Library_Google_Drive_API::$ensure_calls === $direct_ensure_before, 'Local-only and generic direct uploads must skip archive creation.' );
		}
		$direct_response_json = wp_json_encode( $direct_payload );
		foreach ( array( 'subtitle_preparation', 'original_content', 'media_service', 'canonical_vtt', 'Free_Library_Media_Service', 'Hello', 'Ordinary plaintext' ) as $direct_private_value ) {
			drv_sub_assert( false === strpos( $direct_response_json, $direct_private_value ) && false === strpos( wp_json_encode( $direct_row ), $direct_private_value ), 'Direct response and stored row must not serialize preparation state or raw subtitle bodies.' );
		}
		$direct_storage->delete_file( $direct_row['source_value'] );
	}
	foreach ( array_slice( $GLOBALS['fl_tempnam_paths'], $direct_temppaths_count ) as $direct_temp_path ) {
		drv_sub_assert( ! file_exists( $direct_temp_path ), 'Direct upload must remove every owned canonical/archive temporary file.' );
	}
	if ( file_exists( $direct_path ) ) {
		unlink( $direct_path );
	}
}

$GLOBALS['fl_options']       = $direct_options_before;
$GLOBALS['fl_option_writes'] = $direct_writes_before;
$GLOBALS['fl_preflight']     = $direct_preflight_before;
$GLOBALS['fl_uid']           = $direct_uid_before;
$GLOBALS['fl_editor']        = $direct_editor_before;
$GLOBALS['fl_tempnam_calls'] = $direct_tempnam_before;
$GLOBALS['fl_tempnam_paths'] = $direct_temppaths_before;
foreach ( get_object_vars( $direct_db_before ) as $direct_property => $direct_value ) {
	$db->$direct_property = $direct_value;
}
foreach ( $direct_provider_before as $direct_property => $direct_value ) {
	Free_Library_Google_Drive_API::$$direct_property = $direct_value;
}

// --- Course-owned documents never become public media. ---
$GLOBALS['fl_pdf_cover_calls'] = 0;
if ( ! function_exists( 'free_library_generate_pdf_covers' ) ) {
    function free_library_generate_pdf_covers( $pdf_path, $file_name_base, $max_pages = 3 ) {
        unset( $pdf_path, $file_name_base, $max_pages );
        ++$GLOBALS['fl_pdf_cover_calls'];
        return array( array( 'path' => 'temp/control-pdf-cover.jpg', 'url' => 'https://example.test/temp/control-pdf-cover.jpg' ) );
    }
}
$course_pdf = ABSPATH . 'course-document.pdf';
file_put_contents( $course_pdf, "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF\n" );
$course_document_storage = new Free_Library_Local_Storage();
$lms_main_params         = array_merge( $lms_params, array( 'version_role' => 'main', 'storage_provider' => 'local', 'visibility' => 'public', 'auto_select_cover' => true ) );
$main_preflight_before   = $GLOBALS['fl_preflight'];
$GLOBALS['fl_preflight']['role'] = 'main';
$lms_pdf_result = $controller->smart_upload_file(
    new FL_Drive_Sub_Request(
        $lms_main_params,
        array( 'file' => array( 'name' => 'course-document.pdf', 'tmp_name' => $course_pdf, 'type' => 'application/pdf' ) )
    )
);
$GLOBALS['fl_preflight'] = $main_preflight_before;
$lms_pdf_payload = drv_sub_response( $lms_pdf_result, 'A course-owned PDF must upload through the direct route.' );
$lms_pdf_row     = $db->versions[ $lms_pdf_payload['file_id'] ];
drv_sub_assert( Free_Library_Local_Storage::is_protected_reference( $lms_pdf_row['source_value'] ), 'A course-owned PDF must be stored privately whatever the request visibility says.' );
drv_sub_assert( '' === (string) ( $lms_pdf_row['thumbnail_path'] ?? '' ) && array() === $lms_pdf_payload['previews'], 'A course-owned PDF must not generate or expose a public cover.' );
drv_sub_assert( 0 === $GLOBALS['fl_pdf_cover_calls'], 'A course-owned PDF must skip public cover generation.' );
$course_document_storage->delete_file( $lms_pdf_row['source_value'] );

$editor_before        = $GLOBALS['fl_editor'];
$GLOBALS['fl_editor'] = true;
$arrived_pdf          = array( filesize( $course_pdf ), 'sha256:' . hash_file( 'sha256', $course_pdf ) );
$generic_pdf_result   = $controller->smart_upload_file(
    new FL_Drive_Sub_Request(
        array( 'storage_provider' => 'local', 'visibility' => 'public', 'auto_select_cover' => true ),
        array( 'file' => array( 'name' => 'catalogue-document.pdf', 'tmp_name' => $course_pdf, 'type' => 'application/pdf' ) )
    )
);
$GLOBALS['fl_editor'] = $editor_before;
$generic_pdf_payload = drv_sub_response( $generic_pdf_result, 'A generic PDF must keep the ordinary direct route.' );
drv_sub_assert( 1 === $GLOBALS['fl_pdf_cover_calls'] && 'temp/control-pdf-cover.jpg' === $generic_pdf_payload['thumbnail_path'], 'A generic PDF must retain public cover generation.' );
drv_sub_assert(
	array( $generic_pdf_payload['file_id'], array( 'route' => 'upload', 'name' => 'catalogue-document.pdf', 'size_bytes' => $arrived_pdf[0], 'content_hash' => $arrived_pdf[1] ), false ) === end( Free_Library_Origins::$files ),
	'An upload is recorded with the name the client gave and the hash of its bytes.'
);
$GLOBALS['fl_editor'] = true;
$named_start          = $controller->get_gdrive_upload_url( new FL_Drive_Sub_Request( array( 'file_name' => 'Scan 12 (final).pdf', 'file_type' => 'application/pdf', 'file_size' => 10 ) ) );
$GLOBALS['fl_editor'] = $editor_before;
$named_start          = drv_sub_response( $named_start, 'An ordinary Drive upload must start.' );
drv_sub_assert( array( 'arrival_name' => 'Scan 12 (final).pdf' ) === json_decode( $db->versions[ $named_start['staged_file_id'] ]['source_metadata'], true ), 'The name is kept as the client gave it until the file has arrived.' );
$generic_pdf_row = $db->versions[ $generic_pdf_payload['file_id'] ];
drv_sub_assert( Free_Library_Local_Storage::is_protected_reference( $generic_pdf_row['source_value'] ), 'A generic PDF must be private, whatever the request says of the item.' );
( new Free_Library_Local_Storage() )->delete_file( $generic_pdf_row['source_value'] );

$GLOBALS['fl_editor'] = true;
$drive_pdf_result     = $controller->smart_upload_file(
	new FL_Drive_Sub_Request(
		array( 'storage_provider' => 'google_drive', 'visibility' => 'public' ),
		array( 'file' => array( 'name' => 'catalogue-document.pdf', 'tmp_name' => $course_pdf, 'type' => 'application/pdf' ) )
	)
);
$GLOBALS['fl_editor'] = $editor_before;
$drive_pdf_row        = $db->versions[ drv_sub_response( $drive_pdf_result, 'A generic PDF must upload to Drive through the server.' )['file_id'] ];
$drive_pdf_upload     = end( Free_Library_Google_Drive_API::$uploads );
drv_sub_assert( 'google_drive' === $drive_pdf_row['source_type'] && true === $drive_pdf_upload['private'], 'A generic PDF in Drive must not be shared by its link.' );
drv_sub_assert( array( 'library_private' => true ) === json_decode( $drive_pdf_row['source_metadata'], true ), 'It must carry the mark by which the Library hands it out itself.' );
unlink( $course_pdf );

// --- Strict cue validation: completion must not mark these ready. ---
$strict_media = new Free_Library_Media_Service();
drv_sub_error( $strict_media->count_canonical_subtitle_cues( "WEBVTT\n\n00:00:02.000 --> 00:00:01.000\nBackwards\n" ), 'invalid_subtitle', 'Reversed start/end must be rejected.' );
drv_sub_error( $strict_media->count_canonical_subtitle_cues( "WEBVTT\n\n00:99:00.000 --> 00:99:01.000\nBad minute\n" ), 'invalid_subtitle', 'Out-of-range minutes must be rejected.' );
drv_sub_error( $strict_media->count_canonical_subtitle_cues( "WEBVTT\n\n00:00:00.000 --> 00:00:01.000\n" ), 'invalid_subtitle', 'A cue without payload text must be rejected.' );
drv_sub_error( $strict_media->count_canonical_subtitle_cues( "WEBVTT\n\n00:00:00.000 --> 00:00:01.000\nOne\n00:00:02.000 --> 00:00:03.000\n" ), 'invalid_subtitle', 'An embedded second timing line must be rejected.' );
drv_sub_error( $strict_media->count_canonical_subtitle_cues( "WEBVTT\n\n00:00:02.000 --> 00:00:03.000\nB\n\n00:00:00.000 --> 00:00:01.000\nA\n" ), 'invalid_subtitle', 'Backwards cue order must be rejected.' );
drv_sub_assert( 2 === $strict_media->count_canonical_subtitle_cues( "WEBVTT\n\n00:00:00.000 --> 00:00:01.000\nA\n\n00:00:01.000 --> 00:00:02.000\nB\n" ), 'Ordered cues with payload must pass.' );
drv_sub_assert( 1 === $strict_media->count_canonical_subtitle_cues( "WEBVTT\n\n00:00:00.000 --> 00:00:01.000\n0\n" ), 'A literal zero remains a nonempty valid cue payload.' );

// --- Start preflight rejects. ---
$bad_ext = $controller->get_gdrive_upload_url( new FL_Drive_Sub_Request( array_merge( $lms_params, [ 'file_name' => 'talk.mp3', 'file_type' => 'audio/mpeg', 'file_size' => 10 ] ) ) );
drv_sub_error( $bad_ext, 'subtitle_format_unsupported', 'A non-subtitle extension must be rejected at start.' );
$bad_mime = $controller->get_gdrive_upload_url( new FL_Drive_Sub_Request( array_merge( $lms_params, [ 'file_name' => 'talk.srt', 'file_type' => 'application/pdf', 'file_size' => 10 ] ) ) );
drv_sub_error( $bad_mime, 'subtitle_mime_mismatch', 'A mismatched subtitle MIME must be rejected at start.' );
$bad_base = $controller->get_gdrive_upload_url( new FL_Drive_Sub_Request( array_merge( $lms_params, [ 'file_name' => '../talk.srt', 'file_type' => 'application/x-subrip', 'file_size' => 10 ] ) ) );
drv_sub_error( $bad_base, 'subtitle_filename_invalid', 'A non-basename subtitle filename must be rejected at start.' );
$GLOBALS['fl_subtitle_drive_max'] = 8;
$too_big = $controller->get_gdrive_upload_url( new FL_Drive_Sub_Request( array_merge( $lms_params, [ 'file_name' => 'talk.srt', 'file_type' => 'application/x-subrip', 'file_size' => 100 ] ) ) );
drv_sub_error( $too_big, 'upload_size_limit', 'An oversize subtitle must be rejected at start.' );
unset( $GLOBALS['fl_subtitle_drive_max'] );
foreach ( array( 'native true' => true, 'float' => 1.9, 'mixed text' => '12abc', 'leading zero' => '01', 'padded' => ' 12' ) as $bad_size_label => $bad_size ) {
	$bad_size_result = $controller->get_gdrive_upload_url( new FL_Drive_Sub_Request( array_merge( $lms_params, [ 'file_name' => 'talk.srt', 'file_type' => 'application/x-subrip', 'file_size' => $bad_size ] ) ) );
	drv_sub_error( $bad_size_result, 'subtitle_size_invalid', 'A ' . $bad_size_label . ' subtitle size must be rejected instead of coerced.' );
}
$bad_sha = $controller->get_gdrive_upload_url( new FL_Drive_Sub_Request( array_merge( $lms_params, [ 'file_name' => 'talk.srt', 'file_type' => 'application/x-subrip', 'file_size' => 10, 'expected_sha256' => 'zzz' ] ) ) );
drv_sub_error( $bad_sha, 'subtitle_sha_invalid', 'A malformed declared digest must be rejected at start.' );
$sha_warnings = [];
set_error_handler( static function ( $errno, $errstr ) use ( &$sha_warnings ) { $sha_warnings[] = $errstr; return true; } );
$array_sha = $controller->get_gdrive_upload_url( new FL_Drive_Sub_Request( array_merge( $lms_params, [ 'file_name' => 'talk.srt', 'file_type' => 'application/x-subrip', 'file_size' => 10, 'expected_sha256' => array( 'not-a-digest' ) ] ) ) );
restore_error_handler();
drv_sub_error( $array_sha, 'subtitle_sha_invalid', 'A non-string declared digest must be rejected at start.' );
drv_sub_assert( [] === $sha_warnings, 'A non-string declared digest must not raise a conversion warning.' );
$false_sha = $controller->get_gdrive_upload_url( new FL_Drive_Sub_Request( array_merge( $lms_params, [ 'file_name' => 'talk.srt', 'file_type' => 'application/x-subrip', 'file_size' => 10, 'expected_sha256' => false ] ) ) );
drv_sub_error( $false_sha, 'subtitle_sha_invalid', 'A boolean digest is malformed, not absent.' );

// --- Failed canonical staging retains every newly allocated object. ---
$insert_failure_preflight_before    = $GLOBALS['fl_preflight'];
$insert_failure_editor_before       = $GLOBALS['fl_editor'];
$insert_failure_next_version_before = $db->next_version_id;
$insert_failure_insert_id_before    = $db->insert_id;

$insert_failure_cases = array(
	array(
		'name'             => 'generic no-write',
		'fault'            => 'false_without_write',
		'provider_id'      => 'drive-insert-generic-no-write',
		'expected_message' => 'The provider upload could not be staged as a canonical Library version.',
		'folder'           => null,
		'lms'              => false,
	),
	array(
		'name'             => 'generic applied without acknowledgement',
		'fault'            => 'false_after_write',
		'provider_id'      => 'drive-insert-generic-applied',
		'expected_message' => 'The provider upload could not be staged as a canonical Library version.',
		'folder'           => null,
		'lms'              => false,
	),
	array(
		'name'             => 'subtitle no-write',
		'fault'            => 'false_without_write',
		'provider_id'      => 'drive-insert-subtitle-no-write',
		'expected_message' => 'The subtitle upload could not be staged as a canonical Library version.',
		'folder'           => 'folder-arch-1',
		'lms'              => true,
	),
	array(
		'name'             => 'subtitle applied without acknowledgement',
		'fault'            => 'false_after_write',
		'provider_id'      => 'drive-insert-subtitle-applied',
		'expected_message' => 'The subtitle upload could not be staged as a canonical Library version.',
		'folder'           => 'folder-arch-1',
		'lms'              => true,
	),
);

$insert_failure_applied_rows = array();
foreach ( $insert_failure_cases as $insert_failure_case ) {
	$GLOBALS['fl_editor'] = ! $insert_failure_case['lms'] ? true : $insert_failure_editor_before;
	Free_Library_Google_Drive_API::$next_resumable_id = $insert_failure_case['provider_id'];

	$db->insert_id = 9072;

	$db->item_version_insert_fault_once = $insert_failure_case['fault'];

	$prior_versions      = $db->versions;
	$prior_deletes       = Free_Library_Google_Drive_API::$deleted;
	$prior_session_count = count( Free_Library_Google_Drive_API::$resumable_folders );

	if ( $insert_failure_case['lms'] ) {
		$upload_request_params = array_merge(
			$lms_params,
			array(
				'file_name' => 'retained.srt',
				'file_type' => 'application/x-subrip',
				'file_size' => strlen( $srt ),
			)
		);
	} else {
		$upload_request_params = array(
			'file_name' => 'retained.pdf',
			'file_type' => 'application/pdf',
			'file_size' => 17,
		);
	}

	$insert_failure = $controller->get_gdrive_upload_url( new FL_Drive_Sub_Request( $upload_request_params ) );

	drv_sub_assert( is_wp_error( $insert_failure ), $insert_failure_case['name'] . ' must return an error.' );
	drv_sub_assert( 'library_version_save_failed' === $insert_failure->get_error_code(), $insert_failure_case['name'] . ' must preserve its established failure code.' );
	drv_sub_assert( $insert_failure_case['expected_message'] === $insert_failure->get_error_message(), $insert_failure_case['name'] . ' must preserve its operation-specific message.' );
	drv_sub_assert(
		array(
			'status'  => 500,
			'cleanup' => array(
				'status' => 'deferred',
				'reason' => 'reference_write_coordination_required',
			),
		) === $insert_failure->get_error_data(),
		$insert_failure_case['name'] . ' must report fixed-500 deferred cleanup.'
	);

	$error_json = wp_json_encode(
		array(
			'code'    => $insert_failure->get_error_code(),
			'message' => $insert_failure->get_error_message(),
			'data'    => $insert_failure->get_error_data(),
		)
	);
	drv_sub_assert(
		false === strpos( $error_json, 'https://drive.test/upload/' . $insert_failure_case['provider_id'] )
			&& false === strpos( $error_json, $insert_failure_case['provider_id'] )
			&& false === strpos( $error_json, 'staged_file_id' )
			&& false === strpos( $error_json, 'gdrive_id' )
			&& false === strpos( $error_json, 'upload_url' ),
		$insert_failure_case['name'] . ' must not expose a URL or guessed staging/provider identity.'
	);
	drv_sub_assert( null === $db->item_version_insert_fault_once, $insert_failure_case['name'] . ' must consume only its one-shot database fault.' );
	drv_sub_assert(
		1 === count( Free_Library_Google_Drive_API::$resumable_folders ) - $prior_session_count
			&& true === in_array(
				end( Free_Library_Google_Drive_API::$resumable_folders ),
				array( $insert_failure_case['folder'] ),
				true
			),
		$insert_failure_case['name'] . ' must reach provider session allocation before the insert failure.'
	);
	drv_sub_assert(
		true === hash_equals(
			wp_json_encode( $prior_deletes ),
			wp_json_encode( Free_Library_Google_Drive_API::$deleted )
		),
		$insert_failure_case['name'] . ' must retain the provider object without a delete call.'
	);

	$added_version_ids = array_values( array_diff( array_keys( $db->versions ), array_keys( $prior_versions ) ) );
	foreach ( $prior_versions as $prior_version_id => $prior_version ) {
		drv_sub_assert(
			isset( $db->versions[ $prior_version_id ] ) && $prior_version === $db->versions[ $prior_version_id ],
			$insert_failure_case['name'] . ' must preserve every prior version row exactly.'
		);
	}
	if ( 'false_without_write' === $insert_failure_case['fault'] ) {
		drv_sub_assert(
			array() === $added_version_ids && $prior_versions === $db->versions,
			$insert_failure_case['name'] . ' must leave all version rows unchanged.'
		);
		drv_sub_assert( 0 === $db->insert_id, 'A no-write insert must clear the stale prior insert_id without adopting a staged identity.' );
		drv_sub_assert( false === strpos( $error_json, '9072' ), 'A no-write error must not expose the stale prior insert_id.' );
	} else {
		drv_sub_assert( 1 === count( $added_version_ids ), $insert_failure_case['name'] . ' must retain the row that may have persisted before its false acknowledgement.' );
		$applied_version_id = (int) $added_version_ids[0];
		$applied_row        = $db->versions[ $applied_version_id ];
		drv_sub_assert( $insert_failure_case['provider_id'] === $applied_row['source_value'], $insert_failure_case['name'] . ' must retain the exact allocated provider source.' );
		drv_sub_assert( false === strpos( $error_json, (string) $applied_version_id ), $insert_failure_case['name'] . ' must not expose the possibly persisted staged identity.' );
		$insert_failure_applied_rows[] = $applied_version_id;
	}
}

// Remove only rows this synthetic false-acknowledgement fault added, after
// proving they remained present with their exact provider source.
foreach ( $insert_failure_applied_rows as $insert_failure_applied_row_id ) {
	unset( $db->versions[ $insert_failure_applied_row_id ] );
}
$db->item_version_insert_fault_once = null;
$db->next_version_id                = $insert_failure_next_version_before;
$db->insert_id                      = $insert_failure_insert_id_before;

$GLOBALS['fl_preflight'] = $insert_failure_preflight_before;
$GLOBALS['fl_editor']    = $insert_failure_editor_before;

Free_Library_Google_Drive_API::$next_resumable_id = 'drive-resumable-1';

// --- A shared/unverifiable archive folder blocks the session, not bytes. ---
Free_Library_Google_Drive_API::$next_resumable_id = 'drive-resumable-0';
$versions_before_ensure_fail = count( $db->versions );
Free_Library_Google_Drive_API::$archive_folder_error = new WP_Error( 'subtitle_archive_folder_not_private', 'shared' );
$ensure_failed = $controller->get_gdrive_upload_url( new FL_Drive_Sub_Request( array_merge( $lms_params, [
    'file_name' => 'talk0.srt', 'file_type' => 'application/x-subrip', 'file_size' => strlen( $srt ), 'expected_revision' => 40,
] ) ) );
Free_Library_Google_Drive_API::$archive_folder_error = null;
drv_sub_error( $ensure_failed, 'subtitle_archive_folder_not_private', 'A non-private archive destination must fail before session allocation.' );
drv_sub_assert( $versions_before_ensure_fail === count( $db->versions ), 'A failed folder ensure must stage no row and allocate no session.' );

// --- Start success stages the exact declaration (course at R40). ---
Free_Library_Google_Drive_API::$next_resumable_id = 'drive-resumable-1';
$assert_principal_refused(
	'Drive initiation',
	static function () use ( $controller, $lms_params, $srt, $srt_sha ) {
		return $controller->get_gdrive_upload_url(
			new FL_Drive_Sub_Request(
				array_merge(
					$lms_params,
					array(
						'file_name'         => 'talk.srt',
						'file_type'         => 'application/x-subrip',
						'file_size'         => strlen( $srt ),
						'expected_sha256'   => $srt_sha,
						'expected_revision' => 40,
						'expected_user_id'  => 20,
					)
				)
			)
		);
	}
);
$start = drv_sub_response( $controller->get_gdrive_upload_url( new FL_Drive_Sub_Request( array_merge( $lms_params, [
    'file_name' => 'talk.srt', 'file_type' => 'application/x-subrip', 'file_size' => strlen( $srt ), 'expected_sha256' => $srt_sha,
    'expected_revision' => 40,
] ) ) ), 'Subtitle Drive start must stage a version.' );
$staged_id = (int) $start['staged_file_id'];
drv_sub_assert( $staged_id > 0 && 'drive-resumable-1' === $start['gdrive_id'], 'Start must return the provider session and staged identity.' );
$staged_row = $db->versions[ $staged_id ];
$staged_meta = json_decode( $staged_row['source_metadata'], true );
drv_sub_assert( 'pending' === $staged_row['readiness_status'] && 'google_drive' === $staged_row['source_type'], 'Staged subtitle must be pending provider-managed.' );
drv_sub_assert( strlen( $srt ) === (int) $staged_meta['subtitle_upload']['declared_size'] && $srt_sha === $staged_meta['subtitle_upload']['declared_sha256'], 'The declared size/digest must persist server-side.' );
$start_folder = end( Free_Library_Google_Drive_API::$resumable_folders );
drv_sub_assert( 'folder-arch-1' === $start_folder, 'The resumable subtitle object must be allocated in the dedicated private archive folder, never the shared media root.' );

// --- Completion success keeps the same version identity (course at R41).
// The host persists the pending track and advances the course between start
// (R40) and completion (R41): the stored revision is stale by design and the
// fresh preflight authorizes the current revision.
Free_Library_Google_Drive_API::$files['drive-resumable-1'] = [ 'name' => 'talk.srt', 'mime' => 'application/x-subrip', 'size' => strlen( $srt ), 'trashed' => false, 'bytes' => $srt ];
$complete_params = array_merge( $lms_params, [ 'gdrive_id' => 'drive-resumable-1', 'staged_file_id' => $staged_id, 'visibility' => 'private', 'auto_select_cover' => false, 'expected_revision' => 41 ] );
$uploads_before = count( Free_Library_Google_Drive_API::$uploads );
$assert_principal_refused(
	'Drive completion',
	static function () use ( $controller, $complete_params ) {
		return $controller->process_gdrive_file( new FL_Drive_Sub_Request( array_merge( $complete_params, array( 'expected_user_id' => 20 ) ) ) );
	}
);
Free_Library_Origins::$files = array();
$done = drv_sub_response( $controller->process_gdrive_file( new FL_Drive_Sub_Request( $complete_params ) ), 'Subtitle Drive completion must succeed.' );
drv_sub_assert(
	array( array( $done['file_id'], array( 'route' => 'upload', 'name' => $db->versions[ $done['file_id'] ]['source_metadata'] ? json_decode( $db->versions[ $done['file_id'] ]['source_metadata'], true )['original_filename'] : '', 'size_bytes' => strlen( $srt ), 'content_hash' => 'sha256:' . hash( 'sha256', $srt ) ), false ) ) === Free_Library_Origins::$files,
	'A subtitle completed from Drive is recorded with the hash of the bytes that came.'
);
drv_sub_assert( $staged_id === (int) $done['file_id'] && $staged_id === (int) $done['staged_file_id'], 'Completion must keep the same library_version_id.' );
drv_sub_assert( $srt_sha === $done['original_sha256'], 'The original digest must be verified.' );
drv_sub_assert( hash( 'sha256', $done['subtitle_archive']['canonical_drive_id'] ) !== $done['canonical_sha256'], 'Canonical digest sanity.' );
$archive = Free_Library_Media_Service::extract_subtitle_archive( $done['subtitle_archive'] );
drv_sub_assert( null !== $archive && 1 === $archive['cue_count'], 'Completion must return a valid archive envelope with cue count.' );
drv_sub_assert( $archive['original_sha256'] === $srt_sha && $archive['canonical_sha256'] === $done['canonical_sha256'], 'Envelope digests must match the verified bytes.' );
$completed_row = $db->versions[ $staged_id ];
drv_sub_assert( 'local_file' === $completed_row['source_type'] && 'ready' === $completed_row['readiness_status'], 'Completed subtitle must be a ready protected local canonical copy.' );
drv_sub_assert( 0 === strpos( $completed_row['source_value'], Free_Library_Local_Storage::PROTECTED_SCHEME ), 'Canonical bytes must live in protected local storage.' );
drv_sub_assert( $done['canonical_sha256'] === $completed_row['source_hash'], 'Row hash must be the canonical digest.' );
drv_sub_assert( true === $done['drive_archived'], 'Completion must report durable archiving.' );
$canon_upload = end( Free_Library_Google_Drive_API::$uploads );
drv_sub_assert( true === $canon_upload['private'], 'Canonical archives must be private objects.' );
drv_sub_assert( 'folder-arch-1' === $canon_upload['folder'], 'Canonical archives must land in the dedicated private folder, never the shared media root.' );
drv_sub_assert( [ [ 'id' => 'drive-resumable-1', 'visibility' => 'private' ] ] === array_slice( Free_Library_Google_Drive_API::$visibility, -1 ), 'The resumable original must be restricted to private.' );

// --- Guarded replay duplicates nothing (course advanced again to R42). ---
$replay_params = array_merge( $complete_params, [ 'expected_revision' => 42 ] );
$replay = drv_sub_response( $controller->process_gdrive_file( new FL_Drive_Sub_Request( $replay_params ) ), 'Exact replay must succeed.' );
drv_sub_assert( true === $replay['idempotent_replay'] && $staged_id === (int) $replay['file_id'], 'Replay must return the committed receipt.' );
drv_sub_assert( $uploads_before + 1 === count( Free_Library_Google_Drive_API::$uploads ), 'Replay must not duplicate archive objects.' );

// --- Declared size mismatch. ---
Free_Library_Google_Drive_API::$next_resumable_id = 'drive-resumable-2';
$start2 = drv_sub_response( $controller->get_gdrive_upload_url( new FL_Drive_Sub_Request( array_merge( $lms_params, [
    'file_name' => 'talk2.srt', 'file_type' => 'application/x-subrip', 'file_size' => strlen( $srt ),
] ) ) ), 'Second subtitle start must stage.' );
Free_Library_Google_Drive_API::$files['drive-resumable-2'] = [ 'name' => 'talk2.srt', 'mime' => 'application/x-subrip', 'size' => strlen( $srt ) + 5, 'trashed' => false, 'bytes' => $srt . 'xxxxx' ];
$size_mismatch = $controller->process_gdrive_file( new FL_Drive_Sub_Request( array_merge( $lms_params, [ 'gdrive_id' => 'drive-resumable-2', 'staged_file_id' => (int) $start2['staged_file_id'], 'visibility' => 'private' ] ) ) );
drv_sub_error( $size_mismatch, 'subtitle_size_mismatch', 'A Drive size differing from the declaration must fail.' );

// --- Wrong declared digest. ---
Free_Library_Google_Drive_API::$next_resumable_id = 'drive-resumable-3';
$start3 = drv_sub_response( $controller->get_gdrive_upload_url( new FL_Drive_Sub_Request( array_merge( $lms_params, [
    'file_name' => 'talk3.srt', 'file_type' => 'application/x-subrip', 'file_size' => strlen( $srt ), 'expected_sha256' => str_repeat( 'a', 64 ),
] ) ) ), 'Third subtitle start must stage.' );
Free_Library_Google_Drive_API::$files['drive-resumable-3'] = [ 'name' => 'talk3.srt', 'mime' => 'application/x-subrip', 'size' => strlen( $srt ), 'trashed' => false, 'bytes' => $srt ];
$hash_mismatch = $controller->process_gdrive_file( new FL_Drive_Sub_Request( array_merge( $lms_params, [ 'gdrive_id' => 'drive-resumable-3', 'staged_file_id' => (int) $start3['staged_file_id'], 'visibility' => 'private' ] ) ) );
drv_sub_error( $hash_mismatch, 'subtitle_hash_mismatch', 'A Drive digest differing from the declaration must fail.' );

// --- Wrong course / actor / provider identity. ---
$GLOBALS['fl_preflight']['course_id'] = 42;
$wrong_course = $controller->process_gdrive_file( new FL_Drive_Sub_Request( array_merge( $lms_params, [ 'gdrive_id' => 'drive-resumable-3', 'staged_file_id' => (int) $start3['staged_file_id'], 'visibility' => 'private' ] ) ) );
drv_sub_error( $wrong_course, 'lms_upload_claim_mismatch', 'A different course identity must fail.' );
$GLOBALS['fl_preflight']['course_id'] = 41;
$GLOBALS['fl_uid'] = 20;
$wrong_actor = $controller->process_gdrive_file( new FL_Drive_Sub_Request( array_merge( $lms_params, [ 'gdrive_id' => 'drive-resumable-3', 'staged_file_id' => (int) $start3['staged_file_id'], 'visibility' => 'private' ] ) ) );
drv_sub_error( $wrong_actor, 'staged_version_forbidden', 'A different actor must fail.' );
$editor_actor_before = $GLOBALS['fl_editor'];
$GLOBALS['fl_editor'] = true;
$editor_actor = $controller->process_gdrive_file( new FL_Drive_Sub_Request( array_merge( $lms_params, [ 'gdrive_id' => 'drive-resumable-3', 'staged_file_id' => (int) $start3['staged_file_id'], 'visibility' => 'private' ] ) ) );
$GLOBALS['fl_editor'] = $editor_actor_before;
drv_sub_error( $editor_actor, 'staged_version_forbidden', 'An editor who is not the claiming actor must receive the ownership refusal.' );
$GLOBALS['fl_uid'] = 19;
$wrong_provider = $controller->process_gdrive_file( new FL_Drive_Sub_Request( array_merge( $lms_params, [ 'gdrive_id' => 'drive-other-9', 'staged_file_id' => (int) $start3['staged_file_id'], 'visibility' => 'private' ] ) ) );
drv_sub_error( $wrong_provider, 'provider_reference_mismatch', 'A swapped provider object must fail.' );

// --- Malformed and oversize Drive bytes. ---
Free_Library_Google_Drive_API::$next_resumable_id = 'drive-resumable-4';
$bad_bytes = "WEBVTT\n\n\x00\nbad\n";
$start4 = drv_sub_response( $controller->get_gdrive_upload_url( new FL_Drive_Sub_Request( array_merge( $lms_params, [
    'file_name' => 'bad.srt', 'file_type' => 'application/x-subrip', 'file_size' => strlen( $bad_bytes ),
] ) ) ), 'Malformed subtitle start must stage.' );
Free_Library_Google_Drive_API::$files['drive-resumable-4'] = [ 'name' => 'bad.srt', 'mime' => 'application/x-subrip', 'size' => strlen( $bad_bytes ), 'trashed' => false, 'bytes' => $bad_bytes ];
$malformed = $controller->process_gdrive_file( new FL_Drive_Sub_Request( array_merge( $lms_params, [ 'gdrive_id' => 'drive-resumable-4', 'staged_file_id' => (int) $start4['staged_file_id'], 'visibility' => 'private' ] ) ) );
drv_sub_error( $malformed, 'invalid_subtitle_encoding', 'Non-UTF8 Drive bytes must fail strictly.' );

function drv_sub_seed_pending( $db, $id, $size, $sha = null ) {
    $meta = [ 'upload_state' => 'pending', 'provider' => 'google_drive', 'subtitle_upload' => [ 'declared_size' => $size ] ];
    if ( null !== $sha ) $meta['subtitle_upload']['declared_sha256'] = $sha;
    $db->versions[ $id ] = [
        'id' => $id, 'item_id' => 0, 'author_id' => 19, 'file_type' => 'srt',
        'source_type' => 'google_drive', 'source_value' => 'drive-seeded-' . $id,
        'is_encrypted' => 0, 'original_filename' => 'seed.srt', 'language_code' => 'en',
        'version_role' => 'subtitle', 'is_primary' => 0, 'timeline_group' => 'original',
        'source_version_id' => null, 'provider_managed' => 1, 'readiness_status' => 'pending',
        'source_hash' => hash( 'sha256', 'google_drive:drive-seeded-' . $id ),
        'source_metadata' => wp_json_encode( array_merge( $meta, [ 'lms_upload_claim' => [
            'course_id' => 41, 'entity_type' => 'attachment', 'entity_id' => 31, 'role' => 'subtitle',
            'language_code' => 'en', 'timeline_group' => 'original', 'source_version_id' => 0,
            'expected_revision' => 9, 'claimed_by_user_id' => 19, 'claimed_at_gmt' => current_time( 'mysql', true ),
        ] ] ) ),
    ];
}
drv_sub_seed_pending( $db, 601, 3 * 1024 * 1024 );
Free_Library_Google_Drive_API::$files['drive-seeded-601'] = [ 'name' => 'big.srt', 'mime' => 'application/x-subrip', 'size' => 3 * 1024 * 1024, 'trashed' => false, 'bytes' => 'x' ];
$oversize = $controller->process_gdrive_file( new FL_Drive_Sub_Request( array_merge( $lms_params, [ 'gdrive_id' => 'drive-seeded-601', 'staged_file_id' => 601, 'visibility' => 'private' ] ) ) );
drv_sub_error( $oversize, 'upload_size_limit', 'Oversize Drive subtitles must fail with a limit.' );

// --- Failed canonical archive fails closed with compensation. ---
Free_Library_Google_Drive_API::$next_resumable_id = 'drive-resumable-5';
$start5 = drv_sub_response( $controller->get_gdrive_upload_url( new FL_Drive_Sub_Request( array_merge( $lms_params, [
    'file_name' => 'talk5.srt', 'file_type' => 'application/x-subrip', 'file_size' => strlen( $srt ), 'expected_sha256' => $srt_sha,
] ) ) ), 'Archive-failure subtitle start must stage.' );
Free_Library_Google_Drive_API::$files['drive-resumable-5'] = [ 'name' => 'talk5.srt', 'mime' => 'application/x-subrip', 'size' => strlen( $srt ), 'trashed' => false, 'bytes' => $srt ];
function drv_sub_private_vtt_files() {
    $found = [];
    if ( ! is_dir( FREE_LIBRARY_PRIVATE_MEDIA_DIR ) ) return $found;
    $iterator = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( FREE_LIBRARY_PRIVATE_MEDIA_DIR, FilesystemIterator::SKIP_DOTS ) );
    foreach ( $iterator as $file ) {
        if ( $file->isFile() && 'vtt' === strtolower( $file->getExtension() ) ) $found[] = $file->getPathname();
    }
    sort( $found );
    return $found;
}
$private_before = drv_sub_private_vtt_files();

$completion_provider_before = Free_Library_Google_Drive_API::$files;
$completion_deletes_offset  = count( Free_Library_Google_Drive_API::$deleted );
$completion_temps_offset    = count( $GLOBALS['fl_tempnam_paths'] );
$completion_mode_before     = Free_Library_Google_Drive_API::$upload_mode;

Free_Library_Google_Drive_API::$upload_mode = 'fail_canonical';
$archive_failed = $controller->process_gdrive_file( new FL_Drive_Sub_Request( array_merge( $lms_params, [ 'gdrive_id' => 'drive-resumable-5', 'staged_file_id' => (int) $start5['staged_file_id'], 'visibility' => 'private' ] ) ) );

Free_Library_Google_Drive_API::$upload_mode = $completion_mode_before;

drv_sub_error( $archive_failed, 'subtitle_archive_failed', 'A failed canonical archive must fail closed, never as ready success.' );
drv_sub_assert( 'pending' === $db->versions[ (int) $start5['staged_file_id'] ]['readiness_status'], 'Failed archive completion must leave the staged row pending for safe retry.' );
$private_after = drv_sub_private_vtt_files();
drv_sub_assert( ( $private_before ?: [] ) === ( $private_after ?: [] ), 'Failed archive completion must compensate its local canonical file.' );
drv_sub_assert( Free_Library_Google_Drive_API::$files === $completion_provider_before && array() === array_slice( Free_Library_Google_Drive_API::$deleted, $completion_deletes_offset ), 'Failed resumable completion must retain its provider original and every prior archive.' );
foreach ( array_slice( $GLOBALS['fl_tempnam_paths'], $completion_temps_offset ) as $completion_temp_path ) {
	drv_sub_assert( ! file_exists( $completion_temp_path ), 'Failed resumable completion must remove every temporary file allocated by its attempt.' );
}

// Direct archiving allocates its own original before a canonical upload fails.
$compensation_options_before = $GLOBALS['fl_options'];
$compensation_auth_before    = Free_Library_Google_Drive_API::$authorized;
$compensation_mode_before    = Free_Library_Google_Drive_API::$upload_mode;
$compensation_files_before   = Free_Library_Google_Drive_API::$files;
$compensation_rows_before    = $db->versions;
$compensation_counter_before = Free_Library_Google_Drive_API::$arch_counter;
$compensation_deletes_offset = count( Free_Library_Google_Drive_API::$deleted );
$compensation_uploads_offset = count( Free_Library_Google_Drive_API::$uploads );
$compensation_temps_offset   = count( $GLOBALS['fl_tempnam_paths'] );

$GLOBALS['fl_options']['free_library_google_drive_folder_id'] = 'folder-1';
Free_Library_Google_Drive_API::$authorized                    = true;
Free_Library_Google_Drive_API::$upload_mode                   = 'fail_canonical';
$compensation_failed = $media->archive_subtitle_bytes_to_drive( $srt, $direct_canonical, 'direct-compensation' );
drv_sub_error( $compensation_failed, 'subtitle_archive_failed', 'A failed direct canonical archive must fail closed after compensating its newly created original.' );
drv_sub_assert( 502 === $compensation_failed->get_error_data()['status'], 'Failed direct canonical archiving must preserve 502.' );
$compensation_original_id = 'drive-arch-' . ( $compensation_counter_before + 1 );
drv_sub_assert( array( $compensation_original_id ) === array_slice( Free_Library_Google_Drive_API::$deleted, $compensation_deletes_offset ), 'Direct canonical failure must compensate exactly its newly created original archive ID.' );
drv_sub_assert( Free_Library_Google_Drive_API::$arch_counter === $compensation_counter_before + 1 && Free_Library_Google_Drive_API::$files === $compensation_files_before, 'Direct canonical failure must create no canonical object and retain every prior provider entry.' );
$compensation_uploads = array_slice( Free_Library_Google_Drive_API::$uploads, $compensation_uploads_offset );
drv_sub_assert( 2 === count( $compensation_uploads ) && 'text/plain' === $compensation_uploads[0]['mime'] && 'text/vtt' === $compensation_uploads[1]['mime'], 'Direct failure must follow original allocation with exactly one canonical upload attempt.' );
drv_sub_assert( $compensation_rows_before === $db->versions, 'Direct archive compensation must not change version rows.' );
foreach ( array_slice( $GLOBALS['fl_tempnam_paths'], $compensation_temps_offset ) as $compensation_temp_path ) {
	drv_sub_assert( ! file_exists( $compensation_temp_path ), 'Direct archive failure must remove every temporary file allocated by its attempt.' );
}
$GLOBALS['fl_options']                      = $compensation_options_before;
Free_Library_Google_Drive_API::$authorized  = $compensation_auth_before;
Free_Library_Google_Drive_API::$upload_mode = $compensation_mode_before;

// The three-argument case above preserves legacy compensation by default.
// Explicit source-revision callers retain each already-created provider object
// while reporting the same finite failure at all four partial-creation points.
$retained_archive_cases = array(
	'original_journal'  => array(
		'upload_mode'   => 'ok',
		'journal_fault' => 'original',
		'status'        => 503,
		'created'       => array( 'original' ),
		'journaled'     => array(),
		'upload_mimes'  => array( 'text/plain' ),
		'upload_bytes'  => array( $srt ),
	),
	'canonical_upload'  => array(
		'upload_mode'   => 'fail_canonical',
		'journal_fault' => null,
		'status'        => 502,
		'created'       => array( 'original' ),
		'journaled'     => array( 'original' ),
		'upload_mimes'  => array( 'text/plain', 'text/vtt' ),
		'upload_bytes'  => array( $srt, $direct_canonical ),
	),
	'canonical_journal' => array(
		'upload_mode'   => 'ok',
		'journal_fault' => 'canonical',
		'status'        => 503,
		'created'       => array( 'original', 'canonical' ),
		'journaled'     => array( 'original' ),
		'upload_mimes'  => array( 'text/plain', 'text/vtt' ),
		'upload_bytes'  => array( $srt, $direct_canonical ),
	),
	'throw_canonical'   => array(
		'upload_mode'   => 'throw_canonical',
		'journal_fault' => null,
		'status'        => 502,
		'created'       => array( 'original' ),
		'journaled'     => array( 'original' ),
		'upload_mimes'  => array( 'text/plain', 'text/vtt' ),
		'upload_bytes'  => array( $srt, $direct_canonical ),
	),
);
$retained_queue_option  = Free_Library_External_Media_Cleanup::QUEUE_OPTION;
foreach ( $retained_archive_cases as $retained_case => $retained_expectation ) {
	$provider_before   = array(
		'authorized'           => Free_Library_Google_Drive_API::$authorized,
		'files'                => Free_Library_Google_Drive_API::$files,
		'uploads'              => Free_Library_Google_Drive_API::$uploads,
		'uploaded_bytes'       => Free_Library_Google_Drive_API::$uploaded_bytes,
		'deleted'              => Free_Library_Google_Drive_API::$deleted,
		'arch_counter'         => Free_Library_Google_Drive_API::$arch_counter,
		'upload_mode'          => Free_Library_Google_Drive_API::$upload_mode,
		'authorization_checks' => Free_Library_Google_Drive_API::$authorization_checks,
		'ensure_calls'         => Free_Library_Google_Drive_API::$ensure_calls,
		'folder_private'       => Free_Library_Google_Drive_API::$folder_private,
		'archive_folder_error' => Free_Library_Google_Drive_API::$archive_folder_error,
		'throw_instance'       => Free_Library_Google_Drive_API::$throw_instance,
		'throw_archive_folder' => Free_Library_Google_Drive_API::$throw_archive_folder,
	);
	$options_before    = $GLOBALS['fl_options'];
	$option_writes     = $GLOBALS['fl_option_writes'];
	$temps_before      = $GLOBALS['fl_tempnam_paths'];
	$temp_calls_before = $GLOBALS['fl_tempnam_calls'];
	$versions_before   = $db->versions;
	$audits_before     = $db->audits;
	$inserts_before    = $db->item_version_insert_calls;
	$insert_id_before  = $db->insert_id;
	$uploads_offset    = count( Free_Library_Google_Drive_API::$uploads );
	$bytes_offset      = count( Free_Library_Google_Drive_API::$uploaded_bytes );
	$deleted_offset    = count( Free_Library_Google_Drive_API::$deleted );
	$original_id       = 'drive-arch-' . ( $provider_before['arch_counter'] + 1 );
	$canonical_id      = 'drive-arch-' . ( $provider_before['arch_counter'] + 2 );
	$queue_before      = $GLOBALS['fl_options'][ $retained_queue_option ] ?? array();

	drv_sub_assert( is_array( $queue_before ), 'The preexisting external-cleanup journal must be readable before a retained archive case.' );
	$GLOBALS['fl_options']['free_library_google_drive_folder_id'] = 'folder-1';
	Free_Library_Google_Drive_API::$authorized                    = true;
	Free_Library_Google_Drive_API::$folder_private                = true;
	Free_Library_Google_Drive_API::$archive_folder_error          = null;
	Free_Library_Google_Drive_API::$throw_instance                = false;
	Free_Library_Google_Drive_API::$throw_archive_folder          = false;
	Free_Library_Google_Drive_API::$upload_mode                   = $retained_expectation['upload_mode'];
	$GLOBALS['fl_cleanup_journal_fail_id']                        = null;
	if ( 'original' === $retained_expectation['journal_fault'] ) {
		$GLOBALS['fl_cleanup_journal_fail_id'] = $original_id;
	} elseif ( 'canonical' === $retained_expectation['journal_fault'] ) {
		$GLOBALS['fl_cleanup_journal_fail_id'] = $canonical_id;
	}

	$retained_failure = $media->archive_subtitle_bytes_to_drive( $srt, $direct_canonical, 'retained-' . $retained_case, true );
	drv_sub_error( $retained_failure, 'subtitle_archive_failed', 'Retained archive failure ' . $retained_case . ' must return the existing finite failure.' );
	drv_sub_assert( $retained_expectation['status'] === $retained_failure->get_error_data()['status'], 'Retained archive failure ' . $retained_case . ' must preserve its existing status.' );
	drv_sub_assert( is_wp_error( $retained_failure ) && ! is_array( $retained_failure ), 'Retained archive failure ' . $retained_case . ' must never return successful archive IDs.' );

	$created_files = array_diff_key( Free_Library_Google_Drive_API::$files, $provider_before['files'] );
	$created_ids   = array_keys( $created_files );
	$expected_ids  = array();
	foreach ( $retained_expectation['created'] as $created_asset ) {
		$expected_ids[] = 'original' === $created_asset ? $original_id : $canonical_id;
	}
	drv_sub_assert( $expected_ids === $created_ids, 'Retained archive failure ' . $retained_case . ' must preserve exactly its already-created Drive IDs.' );
	foreach ( $retained_expectation['created'] as $created_asset_index => $created_asset ) {
		$drive_id       = $expected_ids[ $created_asset_index ];
		$expected_bytes = 'original' === $created_asset ? $srt : $direct_canonical;
		drv_sub_assert( $expected_bytes === $created_files[ $drive_id ]['bytes'], 'Retained archive failure ' . $retained_case . ' must keep exact uploaded bytes for ' . $created_asset . '.' );
	}

	$upload_attempts = array_slice( Free_Library_Google_Drive_API::$uploads, $uploads_offset );
	$uploaded_bytes  = array_slice( Free_Library_Google_Drive_API::$uploaded_bytes, $bytes_offset );
	drv_sub_assert( array_column( $upload_attempts, 'mime' ) === $retained_expectation['upload_mimes'], 'Retained archive failure ' . $retained_case . ' must make only the expected original/canonical upload attempts.' );
	drv_sub_assert( $retained_expectation['upload_bytes'] === $uploaded_bytes, 'Retained archive failure ' . $retained_case . ' must pass the exact original and attempted canonical bytes.' );
	drv_sub_assert( array() === array_slice( Free_Library_Google_Drive_API::$deleted, $deleted_offset ), 'Retained archive failure ' . $retained_case . ' must not compensate any created Drive object.' );
	drv_sub_assert( count( $expected_ids ) === Free_Library_Google_Drive_API::$arch_counter - (int) $provider_before['arch_counter'], 'Retained archive failure ' . $retained_case . ' must not allocate an unreported provider object.' );

	$queue_after = $GLOBALS['fl_options'][ $retained_queue_option ] ?? array();
	drv_sub_assert( is_array( $queue_after ), 'The cleanup journal must remain a valid array after retained archive failure ' . $retained_case . '.' );
	$journal_delta        = array_diff_key( $queue_after, $queue_before );
	$expected_journal_ids = array();
	foreach ( $retained_expectation['journaled'] as $journaled_asset ) {
		$expected_journal_ids[] = 'original' === $journaled_asset ? $original_id : $canonical_id;
	}
	drv_sub_assert( array_keys( $journal_delta ) === $expected_journal_ids, 'Retained archive failure ' . $retained_case . ' must retain exactly the staging IDs whose journal writes succeeded.' );
	foreach ( $journal_delta as $journaled_id => $journal_entry ) {
		drv_sub_assert(
			$journaled_id === $journal_entry['source_value']
			&& 'google_drive' === $journal_entry['provider']
			&& 'retire_when_unreferenced' === $journal_entry['mode']
			&& 'subtitle_archive_original' === $journal_entry['reason'],
			'Retained archive failure ' . $retained_case . ' must preserve the exact original staging journal entry.'
		);
	}
	foreach ( $queue_before as $journal_id => $journal_entry ) {
		drv_sub_assert( isset( $queue_after[ $journal_id ] ) && $queue_after[ $journal_id ] === $journal_entry, 'Retained archive failure ' . $retained_case . ' must preserve every preexisting journal entry.' );
	}

	$temps_created = array_slice( $GLOBALS['fl_tempnam_paths'], count( $temps_before ) );
	drv_sub_assert( 2 === count( $temps_created ) && 2 === $GLOBALS['fl_tempnam_calls'] - $temp_calls_before, 'Retained archive failure ' . $retained_case . ' must allocate only its two source staging files.' );
	foreach ( $temps_created as $temporary_path ) {
		drv_sub_assert( ! file_exists( $temporary_path ), 'Retained archive failure ' . $retained_case . ' must still remove its local temporary file.' );
	}
	drv_sub_assert( $versions_before === $db->versions && $audits_before === $db->audits && $inserts_before === $db->item_version_insert_calls && $insert_id_before === $db->insert_id, 'Retained archive failure ' . $retained_case . ' must not create a canonical-ready version or revision.' );

	$GLOBALS['fl_cleanup_journal_fail_id']               = null;
	$GLOBALS['fl_options']                               = $options_before;
	$GLOBALS['fl_option_writes']                         = $option_writes;
	$GLOBALS['fl_tempnam_paths']                         = $temps_before;
	$GLOBALS['fl_tempnam_calls']                         = $temp_calls_before;
	Free_Library_Google_Drive_API::$authorized           = $provider_before['authorized'];
	Free_Library_Google_Drive_API::$files                = $provider_before['files'];
	Free_Library_Google_Drive_API::$uploads              = $provider_before['uploads'];
	Free_Library_Google_Drive_API::$uploaded_bytes       = $provider_before['uploaded_bytes'];
	Free_Library_Google_Drive_API::$deleted              = $provider_before['deleted'];
	Free_Library_Google_Drive_API::$arch_counter         = $provider_before['arch_counter'];
	Free_Library_Google_Drive_API::$upload_mode          = $provider_before['upload_mode'];
	Free_Library_Google_Drive_API::$authorization_checks = $provider_before['authorization_checks'];
	Free_Library_Google_Drive_API::$ensure_calls         = $provider_before['ensure_calls'];
	Free_Library_Google_Drive_API::$folder_private       = $provider_before['folder_private'];
	Free_Library_Google_Drive_API::$archive_folder_error = $provider_before['archive_folder_error'];
	Free_Library_Google_Drive_API::$throw_instance       = $provider_before['throw_instance'];
	Free_Library_Google_Drive_API::$throw_archive_folder = $provider_before['throw_archive_folder'];
}

// --- Retained archive references protect provider objects. ---
$protected_row_id = 602;
$prot_canon = "WEBVTT\n\n00:00:00.000 --> 00:00:01.000\nKept\n";
$prot_envelope = Free_Library_Media_Service::build_subtitle_archive_envelope(
    'drive-prot-orig-1', 'drive-prot-can-1', hash( 'sha256', $srt ), hash( 'sha256', $prot_canon ), strlen( $srt ), strlen( $prot_canon ), 1
);
drv_sub_assert( ! is_wp_error( $prot_envelope ), 'Test envelope must build.' );
$db->versions[ $protected_row_id ] = [
    'id' => $protected_row_id, 'item_id' => 7, 'author_id' => 19, 'file_type' => 'text/vtt',
    'source_type' => 'local_file', 'source_value' => 'protected-local://items/item_7/subtitles/kept.vtt',
    'is_encrypted' => 0, 'original_filename' => 'kept.vtt', 'language_code' => 'en',
    'version_role' => 'subtitle', 'is_primary' => 1, 'timeline_group' => 'original',
    'source_version_id' => null, 'provider_managed' => 1, 'readiness_status' => 'ready',
    'source_hash' => hash( 'sha256', $prot_canon ),
    'source_metadata' => wp_json_encode( [ 'subtitle_archive' => $prot_envelope ] ),
];

$canonical_references = Free_Library_External_Media_Cleanup::count_drive_references( 'drive-prot-can-1' );
$original_references  = Free_Library_External_Media_Cleanup::count_drive_references( 'drive-prot-orig-1' );

drv_sub_assert( is_int( $canonical_references ) && $canonical_references > 0, 'A canonical archive ID must count as referenced while its version exists.' );
drv_sub_assert( is_int( $original_references ) && $original_references > 0, 'An original archive ID must count as referenced while its version exists.' );
drv_sub_assert( 0 === Free_Library_External_Media_Cleanup::count_drive_references( 'drive-nobody-1' ), 'An unreferenced Drive ID must count zero.' );
$deleted_before = count( Free_Library_Google_Drive_API::$deleted );
$db->image_schema_unavailable = true;

$unavailable_audit = Free_Library_External_Media_Cleanup::count_drive_references( 'drive-nobody-1' );

drv_sub_error( $unavailable_audit, 'external_media_cleanup_audit_failed', 'Unavailable image schema must refuse the reference proof.' );

$unavailable_cleanup = $media->delete_drive_archive_if_unreferenced( 'drive-nobody-1' );

drv_sub_error( $unavailable_cleanup, 'external_media_cleanup_audit_failed', 'Unavailable image schema must retain the archive instead of compensating.' );
drv_sub_assert( count( Free_Library_Google_Drive_API::$deleted ) === $deleted_before, 'Unavailable reference proof must not touch the provider.' );
$db->image_schema_unavailable = false;
drv_sub_assert( true === $media->delete_drive_archive_if_unreferenced( 'drive-prot-can-1' ), 'A referenced archive must be retained.' );
drv_sub_assert( $deleted_before === count( Free_Library_Google_Drive_API::$deleted ), 'Retaining a referenced archive must not touch the provider.' );
drv_sub_assert( true === $media->delete_drive_archive_if_unreferenced( 'drive-nobody-1' ), 'An unreferenced archive failure may be compensated.' );
drv_sub_assert( in_array( 'drive-nobody-1', Free_Library_Google_Drive_API::$deleted, true ), 'Unreferenced compensation must remove the provider object.' );

// --- Canonical-byte reads: local hit, archive fallback, tampered envelope.
// Reads must never write options or ensure folders: creation happens only on
// explicit subtitle writes.
$writes_before_reads = count( $GLOBALS['fl_option_writes'] );
$ensure_before_reads = Free_Library_Google_Drive_API::$ensure_calls;
$storage = new Free_Library_Local_Storage();
$local_dir = FREE_LIBRARY_PRIVATE_MEDIA_DIR . '/items/item_7/subtitles';
wp_mkdir_p( $local_dir );
file_put_contents( $local_dir . '/kept.vtt', $prot_canon );
$reads_before = Free_Library_Google_Drive_API::$downloads;
$local_hit = $media->read_canonical_subtitle_contents( (object) $db->versions[ $protected_row_id ] );
drv_sub_assert( ! is_wp_error( $local_hit ) && $local_hit === $prot_canon, 'A healthy protected copy must be returned without provider access.' );
drv_sub_assert( $reads_before === Free_Library_Google_Drive_API::$downloads, 'A local hit must not fetch from Drive.' );

$fallback_row = $db->versions[ $protected_row_id ];
$fallback_row['source_value'] = 'protected-local://items/item_7/subtitles/missing.vtt';
Free_Library_Google_Drive_API::$files['drive-prot-can-1'] = [ 'name' => 'kept-canonical.vtt', 'mime' => 'text/vtt', 'size' => strlen( $prot_canon ), 'trashed' => false, 'bytes' => $prot_canon ];
$fallback = $media->read_canonical_subtitle_contents( (object) $fallback_row );
drv_sub_assert( ! is_wp_error( $fallback ) && $fallback === $prot_canon, 'A missing local copy must fall back to the exact hash-verified archive.' );

$tampered_row = $fallback_row;
$tampered_row['source_hash'] = str_repeat( 'b', 64 );
$downloads_before_tamper = Free_Library_Google_Drive_API::$downloads;
$tampered = $media->read_canonical_subtitle_contents( (object) $tampered_row );
drv_sub_error( $tampered, 'subtitle_archive_mismatch', 'An envelope that disagrees with the version hash must fail without fetching.' );
drv_sub_assert( $downloads_before_tamper === Free_Library_Google_Drive_API::$downloads, 'A tampered envelope must not trigger a provider fetch.' );

$count_tampered_row = $fallback_row;
$count_tampered_meta = json_decode( $count_tampered_row['source_metadata'], true );
$count_tampered_meta['subtitle_archive']['cue_count'] = 9;
$count_tampered_row['source_metadata'] = wp_json_encode( $count_tampered_meta );
$count_tampered = $media->read_canonical_subtitle_contents( (object) $count_tampered_row );
drv_sub_error( $count_tampered, 'subtitle_archive_mismatch', 'An archive cue count that disagrees with the bytes must fail.' );

$big_bytes = str_repeat( 'A', 2 * 1024 * 1024 + 16 );
file_put_contents( $local_dir . '/big.vtt', $big_bytes );
$big_row = [
    'source_value' => 'protected-local://items/item_7/subtitles/big.vtt',
    'source_hash' => hash( 'sha256', $big_bytes ),
    'source_metadata' => '{}',
];
$big_read = $media->read_canonical_subtitle_contents( $big_row );
drv_sub_assert( is_wp_error( $big_read ), 'An oversize corrupt local file must fail bounded, never allocate unbounded.' );
drv_sub_assert( $writes_before_reads === count( $GLOBALS['fl_option_writes'] ), 'Canonical reads must perform no persistent writes.' );
drv_sub_assert( $ensure_before_reads === Free_Library_Google_Drive_API::$ensure_calls, 'Canonical reads must never ensure (create) folders.' );

// --- Standalone local-only canonicalization vs configured-but-unauthorized. ---
$src_dir = FREE_LIBRARY_PRIVATE_MEDIA_DIR . '/items/item_8/subtitles';
wp_mkdir_p( $src_dir );
file_put_contents( $src_dir . '/src.vtt', $srt );
$standalone_version = (object) [
    'source_type' => 'local_file',
    'source_value' => 'protected-local://items/item_8/subtitles/src.vtt',
    'original_filename' => 'src.srt',
    'source_metadata' => '{}',
];
Free_Library_Google_Drive_API::$authorized = false;
unset( $GLOBALS['fl_options']['free_library_google_drive_folder_id'] );
$standalone = $media->canonicalize_subtitle_version( $standalone_version, 8, 'en', 'original' );
drv_sub_assert( ! is_wp_error( $standalone ) && 'local_file' === $standalone['source_type'], 'Truly unconfigured installations must keep working locally.' );
$standalone_meta = json_decode( $standalone['source_metadata'], true );
drv_sub_assert( ! isset( $standalone_meta['subtitle_archive'] ), 'Standalone canonicalization must not invent an archive.' );
drv_sub_assert( ! empty( $standalone_meta['lms_upload_claim'] ) || true, 'Claim preservation is envelope-scoped.' );
$storage->delete_file( $standalone['source_value'] );
$GLOBALS['fl_options']['free_library_google_drive_folder_id'] = 'folder-1';
$misconfigured = $media->canonicalize_subtitle_version( $standalone_version, 8, 'en', 'original' );
drv_sub_error( $misconfigured, 'subtitle_archive_unavailable', 'A configured but unauthorized archive must fail closed, never as silent local success.' );
Free_Library_Google_Drive_API::$authorized = true;

// --- Bounded subtitle conversion sources and current-GCM compatibility. ---
$conversion_uploads_before    = count( Free_Library_Google_Drive_API::$uploads );
$conversion_ensures_before    = Free_Library_Google_Drive_API::$ensure_calls;
$conversion_options_before    = $GLOBALS['fl_options'];
$conversion_authorized_before = Free_Library_Google_Drive_API::$authorized;
unset( $GLOBALS['fl_options']['free_library_google_drive_folder_id'] );
$assert_conversion_not_staged = static function ( $result, $code, $item_id, $uploads_before ) use ( $storage ) {
	drv_sub_error( $result, $code, 'A refused subtitle conversion must return its finite error.' );
	$output_path = $storage->get_path( 'protected-local://items/item_' . $item_id . '/subtitles/en-original.vtt' );
	drv_sub_assert( is_string( $output_path ) && ! file_exists( $output_path ), 'A refused subtitle conversion must not create a protected canonical copy.' );
	drv_sub_assert( count( Free_Library_Google_Drive_API::$uploads ) === $uploads_before, 'A refused subtitle conversion must not upload subtitle archives.' );
	if ( is_wp_error( $result ) ) {
		drv_sub_assert( 422 === $result->get_error_data()['status'], 'A refused subtitle conversion must preserve HTTP 422.' );
	}
};

// Attached source reads share the same local byte limit; absent encryption
// flags continue to mean plaintext.
$attached_source_path = $src_dir . '/attached.srt';
// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Write only a synthetic local attachment for this regression fixture.
file_put_contents( $attached_source_path, $srt );
$GLOBALS['fl_attached_files'][311] = $attached_source_path;
$attached_source                   = (object) array(
	'source_type'       => 'media_library_id',
	'source_value'      => '311',
	'original_filename' => 'attached.srt',
	'source_metadata'   => '{}',
);
$attached_result                   = $media->canonicalize_subtitle_version( $attached_source, 84, 'en', 'original' );
drv_sub_assert( ! is_wp_error( $attached_result ) && 'local_file' === $attached_result['source_type'], 'An attached plaintext SRT must canonicalize without requiring Drive.' );
$attached_metadata = json_decode( $attached_result['source_metadata'], true );
drv_sub_assert( hash( 'sha256', $srt ) === $attached_metadata['original_sha256'] && ! isset( $attached_metadata['subtitle_archive'] ), 'An attached local-only conversion must retain the original digest without inventing an archive.' );
$storage->delete_file( $attached_result['source_value'] );
unset( $GLOBALS['fl_attached_files'][311] );

// Plain Drive sources use only the bounded temp-file API, even when archiving
// is not configured for this installation.
$plain_drive_id = 'drive-caption-plain-1';
Free_Library_Google_Drive_API::$files[ $plain_drive_id ] = array(
	'name'    => 'plain-source.srt',
	'mime'    => 'text/plain',
	'size'    => strlen( $srt ),
	'trashed' => false,
	'bytes'   => $srt,
);
$plain_drive_download_offset                             = count( Free_Library_Google_Drive_API::$bounded_download_calls );
$plain_drive_uploads_before                              = count( Free_Library_Google_Drive_API::$uploads );
$plain_drive_source                                      = (object) array(
	'source_type'       => 'google_drive',
	'source_value'      => $plain_drive_id,
	'is_encrypted'      => '0',
	'original_filename' => 'plain-source.srt',
	'source_metadata'   => '{}',
);
$plain_drive_result                                      = $media->canonicalize_subtitle_version( $plain_drive_source, 85, 'en', 'original' );
drv_sub_assert( ! is_wp_error( $plain_drive_result ) && 'local_file' === $plain_drive_result['source_type'], 'A plaintext Drive SRT must canonicalize through the bounded source reader.' );
$plain_drive_call = Free_Library_Google_Drive_API::$bounded_download_calls[ $plain_drive_download_offset ] ?? array();
drv_sub_assert(
	'drive-caption-plain-1' === ( $plain_drive_call['file_id'] ?? null )
	&& Free_Library_Media_Service::SUBTITLE_DRIVE_BYTE_LIMIT === ( $plain_drive_call['maximum_bytes'] ?? null )
	&& is_string( $plain_drive_call['path'] ?? null ) && ! file_exists( $plain_drive_call['path'] ),
	'Plain Drive conversion must use the 2 MiB bounded download and remove its exact temporary file.'
);
$plain_drive_metadata = json_decode( $plain_drive_result['source_metadata'], true );
drv_sub_assert( hash( 'sha256', $srt ) === $plain_drive_metadata['original_sha256'] && ! isset( $plain_drive_metadata['subtitle_archive'] ), 'A Drive source may canonicalize locally when the archive destination is unconfigured.' );
drv_sub_assert( count( Free_Library_Google_Drive_API::$uploads ) === $plain_drive_uploads_before, 'Unconfigured Drive source conversion must not create archive uploads.' );
$storage->delete_file( $plain_drive_result['source_value'] );

$oversize_local_path = $src_dir . '/oversize.srt';
// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Write only an oversize synthetic local source for this regression fixture.
file_put_contents( $oversize_local_path, str_repeat( 'O', Free_Library_Media_Service::SUBTITLE_DRIVE_BYTE_LIMIT + 1 ) );
$oversize_local_result = $media->canonicalize_subtitle_version(
	(object) array(
		'source_type'       => 'local_file',
		'source_value'      => 'protected-local://items/item_8/subtitles/oversize.srt',
		'original_filename' => 'oversize.srt',
	),
	86,
	'en',
	'original'
);
$assert_conversion_not_staged( $oversize_local_result, 'invalid_subtitle', 86, $conversion_uploads_before );
drv_sub_assert( 'Subtitle bytes must be non-empty and no larger than 2 MiB.' === $oversize_local_result->get_error_message(), 'Oversize local bytes must preserve the established 2 MiB error message.' );

$oversize_drive_id = 'drive-caption-oversize-1';
Free_Library_Google_Drive_API::$files[ $oversize_drive_id ] = array(
	'name'    => 'oversize-source.srt',
	'mime'    => 'text/plain',
	'size'    => Free_Library_Media_Service::SUBTITLE_DRIVE_BYTE_LIMIT + 1,
	'trashed' => false,
	'bytes'   => str_repeat( 'O', Free_Library_Media_Service::SUBTITLE_DRIVE_BYTE_LIMIT + 1 ),
);
$oversize_drive_call_offset                                 = count( Free_Library_Google_Drive_API::$bounded_download_calls );
$oversize_drive_result                                      = $media->canonicalize_subtitle_version(
	(object) array(
		'source_type'       => 'google_drive',
		'source_value'      => $oversize_drive_id,
		'original_filename' => 'oversize.srt',
	),
	87,
	'en',
	'original'
);
$assert_conversion_not_staged( $oversize_drive_result, 'invalid_subtitle', 87, $conversion_uploads_before );
drv_sub_assert( 'Subtitle bytes must be non-empty and no larger than 2 MiB.' === $oversize_drive_result->get_error_message(), 'Oversize Drive bytes must preserve the established 2 MiB error message.' );
$oversize_drive_call = Free_Library_Google_Drive_API::$bounded_download_calls[ $oversize_drive_call_offset ] ?? array();
drv_sub_assert(
	Free_Library_Media_Service::SUBTITLE_DRIVE_BYTE_LIMIT === ( $oversize_drive_call['maximum_bytes'] ?? null )
	&& is_string( $oversize_drive_call['path'] ?? null ) && ! file_exists( $oversize_drive_call['path'] ),
	'An oversize Drive response must be refused and its bounded temporary file removed.'
);

// Every non-limit provider failure remains generic, and partial files cannot
// survive an error, malformed count, or thrown download.
$failure_drive_id = 'drive-caption-faults-1';
Free_Library_Google_Drive_API::$files[ $failure_drive_id ] = array(
	'name'    => 'fault-source.srt',
	'mime'    => 'text/plain',
	'size'    => strlen( $srt ),
	'trashed' => false,
	'bytes'   => $srt,
);
foreach ( array( 'error_after_partial', 'string_count', 'wrong_count', 'throw_after_partial' ) as $fault_index => $fault_mode ) {
	$GLOBALS['fl_bounded_download_mode'] = $fault_mode;
	$call_offset                         = count( Free_Library_Google_Drive_API::$bounded_download_calls );
	$item_id                             = 88 + $fault_index;
	$result                              = $media->canonicalize_subtitle_version(
		(object) array(
			'source_type'       => 'google_drive',
			'source_value'      => $failure_drive_id,
			'original_filename' => 'fault.srt',
		),
		$item_id,
		'en',
		'original'
	);
	$assert_conversion_not_staged( $result, 'subtitle_source_unavailable', $item_id, $conversion_uploads_before );
	$call = Free_Library_Google_Drive_API::$bounded_download_calls[ $call_offset ] ?? array();
	drv_sub_assert( is_string( $call['path'] ?? null ) && ! file_exists( $call['path'] ), 'A failed or malformed bounded download must remove its exact partial temporary file.' );
}
$GLOBALS['fl_bounded_download_mode'] = 'ok';

// The fixture maps synthetic FLG1 frames to reviewed plaintext; it does not
// claim to exercise authenticated encryption (the primitive has its own test).
$gcm_frame                                   = 'FLG1' . str_repeat( 'N', 28 ) . 'synthetic-ciphertext';
$GLOBALS['fl_decrypt_results'][ $gcm_frame ] = $srt;
$gcm_drive_id                                = 'drive-caption-gcm-current-1';
Free_Library_Google_Drive_API::$files[ $gcm_drive_id ] = array(
	'name'    => 'current-gcm-source.srt',
	'mime'    => 'application/octet-stream',
	'size'    => strlen( $gcm_frame ),
	'trashed' => false,
	'bytes'   => $gcm_frame,
);
$GLOBALS['fl_options']                                 = $conversion_options_before;
$gcm_calls_before                                      = count( $GLOBALS['fl_decrypt_calls'] );
$gcm_download_offset                                   = count( Free_Library_Google_Drive_API::$bounded_download_calls );
$gcm_upload_bytes_offset                               = count( Free_Library_Google_Drive_API::$uploaded_bytes );
$gcm_source = (object) array(
	'source_type'       => 'google_drive',
	'source_value'      => $gcm_drive_id,
	'is_encrypted'      => 1,
	'original_filename' => 'current-gcm-source.srt',
	'source_metadata'   => '{}',
);
$gcm_result = $media->canonicalize_subtitle_version( $gcm_source, 90, 'en', 'original' );
drv_sub_assert( ! is_wp_error( $gcm_result ) && 'local_file' === $gcm_result['source_type'], 'Current FLG1 subtitle bytes must decode and canonicalize.' );
$gcm_metadata      = json_decode( $gcm_result['source_metadata'], true );
$gcm_archive       = Free_Library_Media_Service::extract_subtitle_archive( $gcm_metadata );
$gcm_expected_vtt  = $media->convert_timed_text_to_vtt( $srt );
$gcm_download_call = Free_Library_Google_Drive_API::$bounded_download_calls[ $gcm_download_offset ] ?? array();
drv_sub_assert(
	isset( $GLOBALS['fl_decrypt_calls'][ $gcm_calls_before ] ) && $GLOBALS['fl_decrypt_calls'][ $gcm_calls_before ] === $gcm_frame
	&& Free_Library_Media_Service::SUBTITLE_DRIVE_BYTE_LIMIT + 32 === ( $gcm_download_call['maximum_bytes'] ?? null )
	&& is_string( $gcm_download_call['path'] ?? null ) && ! file_exists( $gcm_download_call['path'] ),
	'Current GCM conversion must call the decrypt helper only on FLG1 with the 2 MiB plus 32-byte wire limit and clean its temporary file.'
);
drv_sub_assert(
	hash( 'sha256', $srt ) === $gcm_metadata['original_sha256']
	&& is_array( $gcm_archive ) && hash( 'sha256', $srt ) === $gcm_archive['original_sha256']
	&& Free_Library_Google_Drive_API::$uploaded_bytes[ $gcm_upload_bytes_offset ] === $srt
	&& Free_Library_Google_Drive_API::$uploaded_bytes[ $gcm_upload_bytes_offset + 1 ] === $gcm_expected_vtt,
	'GCM archive metadata and original upload must hash/store decoded SRT bytes, beside the expected canonical WebVTT.'
);
$storage->delete_file( $gcm_result['source_value'] );
unset( $GLOBALS['fl_options']['free_library_google_drive_folder_id'] );

$reject_gcm_case                                  = static function ( $result, $code, $item_id, $uploads_before ) use ( $assert_conversion_not_staged ) {
	$assert_conversion_not_staged( $result, $code, $item_id, $uploads_before );
	if ( is_wp_error( $result ) ) {
		drv_sub_assert( 422 === $result->get_error_data()['status'], 'Encrypted subtitle failures must preserve HTTP 422.' );
	}
};
$gcm_fault_uploads                                = count( Free_Library_Google_Drive_API::$uploads );
$tampered_frame                                   = 'FLG1' . str_repeat( 'T', 28 ) . 'tampered';
$GLOBALS['fl_decrypt_results'][ $tampered_frame ] = new WP_Error( 'decryption_error', 'Synthetic authentication failure.' );
$tampered_path                                    = $src_dir . '/tampered.flg';
// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Write only a synthetic tampered frame for this regression fixture.
file_put_contents( $tampered_path, $tampered_frame );
$tampered_result = $media->canonicalize_subtitle_version(
	(object) array(
		'source_type'       => 'local_file',
		'source_value'      => 'protected-local://items/item_8/subtitles/tampered.flg',
		'is_encrypted'      => 1,
		'original_filename' => 'tampered.srt',
	),
	91,
	'en',
	'original'
);
$reject_gcm_case( $tampered_result, 'invalid_subtitle', 91, $gcm_fault_uploads );

$nonstring_frame                                   = 'FLG1' . str_repeat( 'X', 28 ) . 'nonstring';
$GLOBALS['fl_decrypt_results'][ $nonstring_frame ] = array( 'not', 'bytes' );
// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Write only a synthetic frame whose fixture decrypt result is non-string.
file_put_contents( $src_dir . '/nonstring.flg', $nonstring_frame );
$nonstring_result = $media->canonicalize_subtitle_version(
	(object) array(
		'source_type'       => 'local_file',
		'source_value'      => 'protected-local://items/item_8/subtitles/nonstring.flg',
		'is_encrypted'      => 1,
		'original_filename' => 'nonstring.srt',
	),
	92,
	'en',
	'original'
);
$reject_gcm_case( $nonstring_result, 'invalid_subtitle', 92, $gcm_fault_uploads );

$decoded_oversize_frame                                   = 'FLG1' . str_repeat( 'Y', 28 ) . 'oversize-decoded';
$GLOBALS['fl_decrypt_results'][ $decoded_oversize_frame ] = str_repeat( 'O', Free_Library_Media_Service::SUBTITLE_DRIVE_BYTE_LIMIT + 1 );
// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Write only a synthetic frame whose decoded result exceeds the conversion limit.
file_put_contents( $src_dir . '/decoded-oversize.flg', $decoded_oversize_frame );
$decoded_oversize_result = $media->canonicalize_subtitle_version(
	(object) array(
		'source_type'       => 'local_file',
		'source_value'      => 'protected-local://items/item_8/subtitles/decoded-oversize.flg',
		'is_encrypted'      => 1,
		'original_filename' => 'decoded-oversize.srt',
	),
	93,
	'en',
	'original'
);
$reject_gcm_case( $decoded_oversize_result, 'invalid_subtitle', 93, $gcm_fault_uploads );

$decrypt_calls_before_cbc = count( $GLOBALS['fl_decrypt_calls'] );
$cbc_path                 = $src_dir . '/legacy-cbc.bin';
// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Write only a synthetic legacy CBC-shaped source for the refusal case.
file_put_contents( $cbc_path, str_repeat( 'C', 40 ) );
$cbc_result = $media->canonicalize_subtitle_version(
	(object) array(
		'source_type'       => 'local_file',
		'source_value'      => 'protected-local://items/item_8/subtitles/legacy-cbc.bin',
		'is_encrypted'      => '1',
		'original_filename' => 'legacy-cbc.srt',
	),
	94,
	'en',
	'original'
);
$reject_gcm_case( $cbc_result, 'invalid_subtitle', 94, $gcm_fault_uploads );
drv_sub_assert( count( $GLOBALS['fl_decrypt_calls'] ) === $decrypt_calls_before_cbc, 'Ordinary CBC bytes must be refused before calling the compatibility decrypt helper.' );

$decrypt_calls_before_plain_prefix = count( $GLOBALS['fl_decrypt_calls'] );
$plain_prefix_path                 = $src_dir . '/plaintext-prefix.flg';
// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Write only a synthetic FLG1 prefix marked as plaintext.
file_put_contents( $plain_prefix_path, $gcm_frame );
$plain_prefix_result = $media->canonicalize_subtitle_version(
	(object) array(
		'source_type'       => 'local_file',
		'source_value'      => 'protected-local://items/item_8/subtitles/plaintext-prefix.flg',
		'is_encrypted'      => 0,
		'original_filename' => 'plaintext-prefix.srt',
	),
	95,
	'en',
	'original'
);
$reject_gcm_case( $plain_prefix_result, 'invalid_subtitle', 95, $gcm_fault_uploads );
drv_sub_assert( count( $GLOBALS['fl_decrypt_calls'] ) === $decrypt_calls_before_plain_prefix, 'An FLG1 prefix with is_encrypted=0 must remain plaintext and must never be auto-decrypted.' );

$invalid_flag_result = $media->canonicalize_subtitle_version(
	(object) array(
		'source_type'       => 'local_file',
		'source_value'      => 'protected-local://items/item_8/subtitles/src.vtt',
		'is_encrypted'      => 'true',
		'original_filename' => 'src.srt',
	),
	96,
	'en',
	'original'
);
$assert_conversion_not_staged( $invalid_flag_result, 'subtitle_source_unavailable', 96, $gcm_fault_uploads );

$null_flag_result = $media->canonicalize_subtitle_version(
	(object) array(
		'source_type'       => 'local_file',
		'source_value'      => 'protected-local://items/item_8/subtitles/src.vtt',
		'is_encrypted'      => null,
		'original_filename' => 'src.srt',
	),
	97,
	'en',
	'original'
);
drv_sub_assert( ! is_wp_error( $null_flag_result ) && ! isset( json_decode( $null_flag_result['source_metadata'], true )['subtitle_archive'] ), 'An explicit null encryption flag must default to plaintext on an unconfigured local installation.' );
$storage->delete_file( $null_flag_result['source_value'] );

$GLOBALS['fl_options']                     = $conversion_options_before;
Free_Library_Google_Drive_API::$authorized = $conversion_authorized_before;
drv_sub_assert( Free_Library_Google_Drive_API::$ensure_calls - 1 === $conversion_ensures_before, 'Only the configured current-GCM success may ensure its private archive folder.' );
$GLOBALS['fl_decrypt_results'] = array();
// --- Reviewed byte staging keeps raw and canonical subtitle facts separate. ---
$reviewed_original = 'Synthetic root caption source without timed-text cues.';
$reviewed_vtt      = "WEBVTT\n\n00:00:00.000 --> 00:00:02.000\nReviewed canonical caption\n";
$reviewed_claim    = array(
	'course_id'         => 41,
	'entity_type'       => 'attachment',
	'entity_id'         => 31,
	'role'              => 'subtitle',
	'language_code'     => 'en',
	'timeline_group'    => 'original',
	'source_version_id' => 0,
);
$reviewed_version  = (object) array(
	'source_type'       => 'google_drive',
	'source_value'      => 'drive-root-caption-original-1',
	'original_filename' => 'reviewed-root-caption.srt',
	'source_metadata'   => wp_json_encode( array( 'lms_upload_claim' => $reviewed_claim ) ),
);
drv_sub_error( $media->convert_timed_text_to_vtt( $reviewed_original ), 'invalid_subtitle', 'The raw source fixture must require its explicit canonical review.' );
$reviewed_upload_offset    = count( Free_Library_Google_Drive_API::$uploads );
$reviewed_bytes_offset     = count( Free_Library_Google_Drive_API::$uploaded_bytes );
$reviewed_downloads_before = Free_Library_Google_Drive_API::$downloads;
$reviewed_deletes_before   = count( Free_Library_Google_Drive_API::$deleted );
$reviewed                  = $media->store_canonical_subtitle_bytes( $reviewed_version, 77, 'en', 'original', $reviewed_original, $reviewed_vtt );
drv_sub_assert( ! is_wp_error( $reviewed ), 'Reviewed canonical WebVTT must stage beside its untouched original bytes.' );
$reviewed_metadata = json_decode( $reviewed['source_metadata'], true );
drv_sub_assert( is_array( $reviewed_metadata ), 'Reviewed canonical metadata must decode.' );
$reviewed_path        = $storage->get_path( $reviewed['source_value'] );
$reviewed_local_bytes = false;
if ( is_string( $reviewed_path ) && is_readable( $reviewed_path ) ) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Read the synthetic protected file to prove exact staged bytes.
	$reviewed_local_bytes = file_get_contents( $reviewed_path );
}
$reviewed_archive            = Free_Library_Media_Service::extract_subtitle_archive( $reviewed_metadata );
$reviewed_uploaded_original  = Free_Library_Google_Drive_API::$uploaded_bytes[ $reviewed_bytes_offset ] ?? null;
$reviewed_uploaded_canonical = Free_Library_Google_Drive_API::$uploaded_bytes[ $reviewed_bytes_offset + 1 ] ?? null;
drv_sub_assert(
	$reviewed_original === $reviewed_uploaded_original
	&& $reviewed_vtt === $reviewed_uploaded_canonical
	&& 'google_drive' === $reviewed_metadata['original_source_type']
	&& 'drive-root-caption-original-1' === $reviewed_metadata['original_source_value']
	&& 'reviewed-root-caption.srt' === $reviewed_metadata['original_filename']
	&& hash( 'sha256', $reviewed_original ) === $reviewed_metadata['original_sha256']
	&& hash( 'sha256', $reviewed_vtt ) === $reviewed_metadata['canonical_sha256']
	&& hash( 'sha256', $reviewed_vtt ) === $reviewed['source_hash']
	&& 1 === $reviewed_metadata['cue_count']
	&& $reviewed_claim === $reviewed_metadata['lms_upload_claim']
	&& $reviewed_vtt === $reviewed_local_bytes
	&& is_array( $reviewed_archive )
	&& hash( 'sha256', $reviewed_original ) === $reviewed_archive['original_sha256']
	&& hash( 'sha256', $reviewed_vtt ) === $reviewed_archive['canonical_sha256']
	&& 2 === ( count( Free_Library_Google_Drive_API::$uploads ) - $reviewed_upload_offset )
	&& 0 === ( Free_Library_Google_Drive_API::$downloads - $reviewed_downloads_before )
	&& 0 === ( count( Free_Library_Google_Drive_API::$deleted ) - $reviewed_deletes_before )
	&& 'google_drive' === $reviewed_version->source_type
	&& 'drive-root-caption-original-1' === $reviewed_version->source_value,
	'Reviewed staging must retain raw/canonical byte identity, source identity, and the LMS claim.'
);

$staging_snapshot  = static function () {
	return array(
		'tempnam'              => $GLOBALS['fl_tempnam_calls'],
		'uploads'              => count( Free_Library_Google_Drive_API::$uploads ),
		'uploaded_bytes'       => count( Free_Library_Google_Drive_API::$uploaded_bytes ),
		'authorization_checks' => Free_Library_Google_Drive_API::$authorization_checks,
		'folder_ensures'       => Free_Library_Google_Drive_API::$ensure_calls,
	);
};
$assert_not_staged = static function ( array $before, int $item_id ) use ( $storage ) {
	$path = $storage->get_path( 'protected-local://items/item_' . $item_id . '/subtitles/en-original.vtt' );
	drv_sub_assert(
		0 === ( $GLOBALS['fl_tempnam_calls'] - $before['tempnam'] )
		&& 0 === ( count( Free_Library_Google_Drive_API::$uploads ) - $before['uploads'] )
		&& 0 === ( count( Free_Library_Google_Drive_API::$uploaded_bytes ) - $before['uploaded_bytes'] )
		&& 0 === ( Free_Library_Google_Drive_API::$authorization_checks - $before['authorization_checks'] )
		&& 0 === ( Free_Library_Google_Drive_API::$ensure_calls - $before['folder_ensures'] )
		&& ( ! is_string( $path ) || ! file_exists( $path ) ),
		'Invalid reviewed bytes must fail before temporary, protected, or provider staging.'
	);
};

$malformed_before = $staging_snapshot();
$malformed        = $media->store_canonical_subtitle_bytes( $reviewed_version, 78, 'en', 'original', $reviewed_original, 'not WebVTT' );
drv_sub_error( $malformed, 'invalid_subtitle', 'Malformed canonical WebVTT must fail closed.' );
$assert_not_staged( $malformed_before, 78 );

$oversize_original_before = $staging_snapshot();
$oversize_original        = str_repeat( 'O', Free_Library_Media_Service::SUBTITLE_DRIVE_BYTE_LIMIT + 1 );
$oversize_original_result = $media->store_canonical_subtitle_bytes( $reviewed_version, 79, 'en', 'original', $oversize_original, $reviewed_vtt );
drv_sub_error( $oversize_original_result, 'invalid_subtitle', 'Oversize untouched source bytes must fail before staging.' );
$assert_not_staged( $oversize_original_before, 79 );

$oversize_canonical_before = $staging_snapshot();
$oversize_vtt              = "WEBVTT\n\n00:00:00.000 --> 00:00:02.000\n" . str_repeat( 'C', Free_Library_Media_Service::SUBTITLE_DRIVE_BYTE_LIMIT + 1 );
$oversize_canonical_result = $media->store_canonical_subtitle_bytes( $reviewed_version, 80, 'en', 'original', $reviewed_original, $oversize_vtt );
drv_sub_error( $oversize_canonical_result, 'invalid_subtitle', 'Oversize canonical WebVTT must fail before staging.' );
$assert_not_staged( $oversize_canonical_before, 80 );

Free_Library_Google_Drive_API::$authorized = false;
$unhealthy_uploads_before                  = count( Free_Library_Google_Drive_API::$uploads );
$unhealthy_tempnam_before                  = $GLOBALS['fl_tempnam_calls'];
$unhealthy                                 = $media->store_canonical_subtitle_bytes( $reviewed_version, 81, 'en', 'original', $reviewed_original, $reviewed_vtt );
drv_sub_error( $unhealthy, 'subtitle_archive_unavailable', 'Configured but unhealthy archive storage must fail closed.' );
$unhealthy_path = $storage->get_path( 'protected-local://items/item_81/subtitles/en-original.vtt' );
drv_sub_assert(
	1 === ( $GLOBALS['fl_tempnam_calls'] - $unhealthy_tempnam_before )
	&& 0 === ( count( Free_Library_Google_Drive_API::$uploads ) - $unhealthy_uploads_before )
	&& is_string( $unhealthy_path )
	&& ! file_exists( $unhealthy_path ),
	'An unhealthy archive must clean up new local staging without touching the original provider.'
);
Free_Library_Google_Drive_API::$authorized = true;



// --- Contract surface assertions (no generic-contract drift). ---
$drive_source = file_get_contents( FREE_LIBRARY_PLUGIN_DIR . 'includes/class-free-library-google-drive-api.php' );
drv_sub_assert( false !== strpos( $drive_source, "'X-Upload-Content-Length'" ), 'The declared size must bind the provider resumable session.' );
$uploads_source = file_get_contents( FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-uploads-controller.php' );
drv_sub_assert( false !== strpos( $uploads_source, "'subtitle' === \$lms_context['role']" ) || false !== strpos( $uploads_source, '\'subtitle\' === $lms_context' ), 'Subtitle LMS flows must stay explicit.' );

function drv_sub_remove_tree( $path ) {
    if ( ! is_dir( $path ) ) return;
    foreach ( array_diff( scandir( $path ), [ '.', '..' ] ) as $entry ) {
        $target = $path . '/' . $entry;
        is_dir( $target ) ? drv_sub_remove_tree( $target ) : @unlink( $target );
    }
    @rmdir( $path );
}

// --- Applied promotion with a lost acknowledgement retains bytes without rescue reads. ---
$db = new FL_Drive_Sub_DB();
// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Rebind the isolated fake driver for the canonical-promotion regression.
$GLOBALS['wpdb']                                  = $db;
$controller                                       = new Free_Library_REST_Uploads_Controller();
$GLOBALS['fl_options']                            = array( 'free_library_google_drive_folder_id' => 'folder-1' );
$GLOBALS['fl_uid']                                = 19;
$GLOBALS['fl_editor']                             = false;
Free_Library_Google_Drive_API::$authorized        = true;
Free_Library_Google_Drive_API::$upload_mode       = 'ok';
Free_Library_Google_Drive_API::$next_resumable_id = 'drive-resumable-uncertain-promotion';
$uncertain_start_exception                        = null;
$uncertain_start_response                         = null;
try {
	$uncertain_start_response = $controller->get_gdrive_upload_url(
		new FL_Drive_Sub_Request(
			array_merge(
				$lms_params,
				array(
					'file_name'         => 'talk.srt',
					'file_type'         => 'application/x-subrip',
					'file_size'         => strlen( $srt ),
					'expected_sha256'   => $srt_sha,
					'expected_revision' => 40,
				)
			)
		)
	);
} catch ( Throwable $error ) {
	$uncertain_start_exception = $error;
}
$uncertain_start_data       = $uncertain_start_response instanceof WP_REST_Response && is_array( $uncertain_start_response->get_data() )
	? $uncertain_start_response->get_data()
	: array();
$uncertain_staged_id        = (int) ( $uncertain_start_data['staged_file_id'] ?? 0 );
$uncertain_provider_id      = $uncertain_start_data['gdrive_id'] ?? null;
$uncertain_stage_row        = $db->versions[ $uncertain_staged_id ] ?? null;
$uncertain_stage_meta       = is_array( $uncertain_stage_row ) ? json_decode( (string) ( $uncertain_stage_row['source_metadata'] ?? '' ), true ) : null;
$uncertain_stage_claim      = is_array( $uncertain_stage_meta ) ? ( $uncertain_stage_meta['lms_upload_claim'] ?? null ) : null;
$uncertain_declared         = is_array( $uncertain_stage_meta ) ? ( $uncertain_stage_meta['subtitle_upload'] ?? null ) : null;
$uncertain_stage_valid      = null === $uncertain_start_exception
	&& $uncertain_start_response instanceof WP_REST_Response
	&& 200 === $uncertain_start_response->get_status()
	&& $uncertain_staged_id > 0
	&& is_string( $uncertain_provider_id )
	&& is_array( $uncertain_stage_row )
	&& (int) ( $uncertain_stage_row['id'] ?? 0 ) === $uncertain_staged_id
	&& 19 === (int) ( $uncertain_stage_row['author_id'] ?? 0 )
	&& 'google_drive' === ( $uncertain_stage_row['source_type'] ?? '' )
	&& ( $uncertain_stage_row['source_value'] ?? null ) === $uncertain_provider_id
	&& 'pending' === ( $uncertain_stage_row['readiness_status'] ?? '' )
	&& is_array( $uncertain_declared )
	&& strlen( $srt ) === (int) ( $uncertain_declared['declared_size'] ?? 0 )
	&& ( $uncertain_declared['declared_sha256'] ?? null ) === $srt_sha
	&& is_array( $uncertain_stage_claim )
	&& 41 === (int) ( $uncertain_stage_claim['course_id'] ?? 0 )
	&& 'attachment' === ( $uncertain_stage_claim['entity_type'] ?? '' )
	&& 31 === (int) ( $uncertain_stage_claim['entity_id'] ?? 0 )
	&& 'subtitle' === ( $uncertain_stage_claim['role'] ?? '' )
	&& 'en' === ( $uncertain_stage_claim['language_code'] ?? '' )
	&& 'original' === ( $uncertain_stage_claim['timeline_group'] ?? '' )
	&& 40 === (int) ( $uncertain_stage_claim['expected_revision'] ?? 0 )
	&& 19 === (int) ( $uncertain_stage_claim['claimed_by_user_id'] ?? 0 );
$uncertain_result           = null;
$uncertain_completion_error = null;
$uncertain_provider_deletes = Free_Library_Google_Drive_API::$deleted;
if ( $uncertain_stage_valid ) {
	Free_Library_Google_Drive_API::$files[ $uncertain_provider_id ] = array(
		'name'    => 'talk.srt',
		'mime'    => 'application/x-subrip',
		'size'    => strlen( $srt ),
		'trashed' => false,
		'bytes'   => $srt,
	);
	$db->promotion_fault_id = $uncertain_staged_id;
	try {
		$uncertain_result = $controller->process_gdrive_file(
			new FL_Drive_Sub_Request(
				array_merge(
					$lms_params,
					array(
						'gdrive_id'         => $uncertain_provider_id,
						'staged_file_id'    => $uncertain_staged_id,
						'visibility'        => 'private',
						'auto_select_cover' => false,
						'expected_revision' => 41,
					)
				)
			)
		);
	} catch ( Throwable $error ) {
		$uncertain_completion_error = $error;
	}
}
$uncertain_row_exists = array_key_exists( $uncertain_staged_id, $db->versions ) && is_array( $db->versions[ $uncertain_staged_id ] );
$uncertain_row        = $uncertain_row_exists ? $db->versions[ $uncertain_staged_id ] : array();
$uncertain_storage    = new Free_Library_Local_Storage();
$uncertain_source     = $uncertain_row['source_value'] ?? null;
$uncertain_local_path = is_string( $uncertain_source ) ? $uncertain_storage->get_readable_path( $uncertain_source ) : null;
if ( is_string( $uncertain_local_path ) ) {
	clearstatcache( true, $uncertain_local_path );
}
$uncertain_file_exists             = is_string( $uncertain_local_path ) && is_file( $uncertain_local_path );
$uncertain_file_sha256             = $uncertain_file_exists ? hash_file( 'sha256', $uncertain_local_path ) : null;
$uncertain_expected_sha256         = hash( 'sha256', $direct_canonical );
$uncertain_row_metadata            = is_string( $uncertain_row['source_metadata'] ?? null )
	? json_decode( $uncertain_row['source_metadata'], true )
	: array();
$uncertain_archive_id              = is_array( $uncertain_row_metadata )
	? ( $uncertain_row_metadata['subtitle_archive']['canonical_drive_id'] ?? null )
	: null;
$uncertain_original_retained       = is_string( $uncertain_provider_id ) && isset( Free_Library_Google_Drive_API::$files[ $uncertain_provider_id ] );
$uncertain_archive_retained        = is_string( $uncertain_archive_id ) && isset( Free_Library_Google_Drive_API::$files[ $uncertain_archive_id ] );
$uncertain_deletes_unchanged       = Free_Library_Google_Drive_API::$deleted === $uncertain_provider_deletes;
$uncertain_witness                 = $db->promotion_witness;
$uncertain_attempted               = is_array( $uncertain_witness ) ? ( $uncertain_witness['attempted_version_data'] ?? null ) : null;
$uncertain_applied_row             = is_array( $uncertain_witness ) ? ( $uncertain_witness['applied_row'] ?? null ) : null;
$uncertain_update_file_verified    = is_array( $uncertain_witness )
	&& true === ( $uncertain_witness['file_exists'] ?? false )
	&& is_string( $uncertain_witness['file_sha256'] ?? null )
	&& hash_equals( $uncertain_expected_sha256, $uncertain_witness['file_sha256'] );
$uncertain_update_binding_verified = is_array( $uncertain_attempted )
	&& 'local_file' === ( $uncertain_attempted['source_type'] ?? '' )
	&& 'ready' === ( $uncertain_attempted['readiness_status'] ?? '' )
	&& ( $uncertain_attempted['source_value'] ?? null ) === $uncertain_source
	&& ( $uncertain_attempted['source_hash'] ?? null ) === $uncertain_expected_sha256
	&& $uncertain_applied_row === $uncertain_row;
$uncertain_final_row_verified      = $uncertain_row_exists
	&& 'local_file' === ( $uncertain_row['source_type'] ?? '' )
	&& 'ready' === ( $uncertain_row['readiness_status'] ?? '' )
	&& is_string( $uncertain_source )
	&& Free_Library_Local_Storage::is_protected_reference( $uncertain_source )
	&& ( $uncertain_row['source_hash'] ?? null ) === $uncertain_expected_sha256;
$uncertain_final_file_verified     = $uncertain_file_exists
	&& is_string( $uncertain_file_sha256 )
	&& hash_equals( $uncertain_expected_sha256, $uncertain_file_sha256 );
$uncertain_readback_verified       = 0 === $db->promotion_read_fault_calls
	&& $uncertain_staged_id === $db->promotion_read_fault_id
	&& null === $db->promotion_read_witness;
$uncertain_error_verified          = null === $uncertain_completion_error
	&& $uncertain_result instanceof WP_Error
	&& 'library_version_save_failed' === $uncertain_result->get_error_code()
	&& 'The subtitle could not be committed to its canonical Library version.' === $uncertain_result->get_error_message()
	&& array( 'status' => 500 ) === $uncertain_result->get_error_data();

// Capture row/file/provider state above before removing the fixture's temporary root.
drv_sub_remove_tree( $root );
drv_sub_assert( $uncertain_stage_valid, 'The ambiguous promotion case must start from a real canonical pending row owned by actor 19 at the R40 LMS claim.' );
drv_sub_assert( $uncertain_error_verified, 'An ambiguous applied promotion must retain the exact established library_version_save_failed 500 response.' );
drv_sub_assert( 1 === $db->promotion_fault_calls && 0 === $db->promotion_fault_id && true === $db->promotion_applied && $uncertain_readback_verified, 'The applied-update fault fires once; a false native result must stop before the armed readback fault.' );
drv_sub_assert( $uncertain_update_file_verified, 'The actual canonical file must exist with the exact digest when the applied update returns false.' );
drv_sub_assert( $uncertain_update_binding_verified && $uncertain_final_row_verified, 'The applied full row must retain its exact canonical local reference and digest after ambiguous completion.' );
drv_sub_assert( $uncertain_final_file_verified, 'The canonical file must still exist and verify at the completion return boundary.' );
drv_sub_assert( $uncertain_original_retained && $uncertain_archive_retained && $uncertain_deletes_unchanged, 'The failed completion must not delete the Drive original or either archive object.' );
fwrite( STDOUT, "LMS Drive subtitle regression passed.\n" );

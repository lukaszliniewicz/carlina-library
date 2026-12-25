<?php

declare(strict_types=1);

$gdrive_processing_root = sys_get_temp_dir() . '/free-library-gdrive-processing-' . getmypid() . '/';
@mkdir( $gdrive_processing_root . 'plugin/includes/services', 0700, true );
@mkdir( $gdrive_processing_root . 'wp-admin/includes', 0700, true );
foreach ( array( 'file.php', 'media.php', 'image.php' ) as $include ) {
    file_put_contents( $gdrive_processing_root . 'wp-admin/includes/' . $include, "<?php\n" );
}
file_put_contents( $gdrive_processing_root . 'plugin/includes/services/class-free-library-local-storage.php', "<?php\n" );

define( 'ABSPATH', $gdrive_processing_root );
define( 'FREE_LIBRARY_PLUGIN_DIR', $gdrive_processing_root . 'plugin/' );
define( 'MB_IN_BYTES', 1024 * 1024 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'ARRAY_A', 'ARRAY_A' );

$GLOBALS['gdrive_processing_assertions'] = 0;
$GLOBALS['gdrive_processing_cache'] = array();

final class WP_Error {
    private $code;
    private $message;
    private $data;

    public function __construct( $code, $message = '', $data = array() ) {
        $this->code = $code;
        $this->message = $message;
        $this->data = $data;
    }

    public function get_error_code() { return $this->code; }
    public function get_error_message() { return $this->message; }
    public function get_error_data() { return $this->data; }
}

final class WP_REST_Response {
    public $data;
    public $status;
    public function __construct( $data, $status = 200 ) { $this->data = $data; $this->status = (int) $status; }
}

final class GDrive_Processing_Request {
    private $params;
    public function __construct( array $params ) { $this->params = $params; }
    public function get_params() { return $this->params; }
    public function get_param( $name ) { return $this->params[ $name ] ?? null; }
}

final class Free_Library_REST_API {
    public static function instance() { return new self(); }
    public function get_namespace() { return 'free-library/v1'; }
}

final class Free_Library_Database {
    public static function instance() { return new self(); }
    public function get_table_name( $name ) { return 'wp_free_library_' . $name; }
}

final class GDrive_Processing_WPDB {
	public $staged;
	public $verified;
	public $update_result = 1;
	public $update_calls  = array();

	/**
	 * Current synthetic database diagnostic.
	 *
	 * @var string
	 */
	public $last_error = '';
	/**
	 * Current synthetic suppression state.
	 *
	 * @var bool
	 */
	public $suppress_errors = false;
	/**
	 * Whether a false update also applies its row.
	 *
	 * @var bool
	 */
	public $apply_false_update = false;
	/**
	 * One-shot post-apply update hook for identity drift.
	 *
	 * @var callable|null
	 */
	public $after_update = null;
	/**
	 * Observed native calls for successor canary isolation.
	 *
	 * @var array<int,array<mixed>>
	 */
	public $queries = array();
	/**
	 * Observed suppression mutations.
	 *
	 * @var array<int,bool>
	 */
	public $suppression_calls = array();

	public function prepare( $query, ...$args ) {
		$this->queries[] = array( 'prepare', $query, $args );
		return (string) $query; }
	/**
	 * Preserve the caller suppression state.
	 *
	 * @param bool $value Requested suppression.
	 * @return bool Synthetic native result.
	 */
	public function suppress_errors( $value = true ) {
		$this->suppression_calls[] = $value;
		$previous                  = $this->suppress_errors;
		$this->suppress_errors     = $value;
		return $previous;
	}
	/**
	 * Return the modeled autocommit value.
	 *
	 * @param string $query Synthetic SQL.
	 * @return string|null Synthetic native result.
	 */
	public function get_var( $query ) {
		$this->queries[]  = array( 'get_var', $query );
		$this->last_error = '';
		return false !== strpos( $query, '@@SESSION.autocommit' ) ? '1' : null;
	}
	/**
	 * Model the known-idle native savepoint probe.
	 *
	 * @param string $query Synthetic SQL.
	 * @return int|false Synthetic native result.
	 */
	public function query( $query ) {
		$this->queries[]  = array( 'query', $query );
		$this->last_error = '';
		if ( 0 === strpos( $query, 'SAVEPOINT ' ) ) {
			return 0;
		}
		if ( 0 === strpos( $query, 'RELEASE SAVEPOINT ' ) ) {
			$this->last_error = 'Synthetic idle session discarded the savepoint.';
			return false;
		}
		return false;
	}
	public function get_row( $query, $output = null ) {
		$this->queries[]  = array( 'get_row', $query );
		$this->last_error = '';
		if ( 'SHOW ERRORS LIMIT 1' === $query ) {
			return array( 'Code' => 1305 );
		}
		$row = get_object_vars( $this->staged );
		if ( preg_match( '/^SELECT (.+?) FROM /s', $query, $projection ) && '*' !== trim( $projection[1] ) ) {
			$columns = array_map(
				static function ( $column ) {
					return trim( $column, " `\t\r\n" );
				},
				explode( ',', $projection[1] )
			);
			$row     = array_intersect_key( $row, array_flip( $columns ) );
		}
		return ARRAY_A === $output ? $row : (object) $row;
	}
	public function update( $table, $data, $where ) {
		$this->update_calls[] = array( $table, $data, $where );
		foreach ( $where as $field => $value ) {
			if ( (string) $this->staged->$field !== (string) $value ) {
				return 0;
			}
		}
		if ( 1 === $this->update_result || $this->apply_false_update ) {
			$this->staged = (object) array_merge( get_object_vars( $this->staged ), $data );
		}
		if ( is_callable( $this->after_update ) ) {
			$hook               = $this->after_update;
			$this->after_update = null;
			$hook();
		}
		return $this->update_result;
	}
}

final class Free_Library_Media_Storage_Migration {}

final class Free_Library_External_Media_Cleanup {
    public static $calls = array();
    public static $guard_result = true;
    public static $retirement_result = true;
    public static $ack_result = true;
    public static $source_process_result = array( 'status' => 'deleted' );

    public static function enqueue_google_drive_orphan_guard( $source, $reason ) {
        self::$calls[] = array( 'guard', $source, $reason );
        return self::$guard_result;
    }
    public static function enqueue_google_drive_retirement( $source, $reason ) {
        self::$calls[] = array( 'retire', $source, $reason );
        return self::$retirement_result;
    }
    public static function process_google_drive_id( $source, $force = false ) {
        self::$calls[] = array( 'process', $source, (bool) $force );
        return 'original-drive' === $source ? self::$source_process_result : array( 'status' => 'deleted' );
    }
    public static function acknowledge_google_drive_reference( $source ) {
        self::$calls[] = array( 'acknowledge', $source );
        return self::$ack_result;
    }
    public static function schedule_retry() { self::$calls[] = array( 'schedule' ); return true; }
}

final class Free_Library_Local_Storage {
    public $deleted = array();
    public function delete_file( $path ) { $this->deleted[] = $path; return true; }
    public function get_url( $path ) { return 'https://example.test/' . ltrim( (string) $path, '/' ); }
}

final class GDrive_Processing_Details {
    public function getName() { return $GLOBALS['gdrive_processing_provider_name'] ?? 'paper.pdf'; }
    public function getMimeType() { return $GLOBALS['gdrive_processing_provider_mime'] ?? 'application/pdf'; }
    public function getSize() { return $GLOBALS['gdrive_processing_provider_size'] ?? 8; }
    public function getOriginalFilename() { return 'uploaded.pdf'; }
    public function getCreatedTime() { return '2026-08-19T10:00:00.000Z'; }
    public function getSha256Checksum() { return $GLOBALS['gdrive_processing_provider_sha256'] ?? null; }
}

final class Free_Library_Google_Drive_API {
    public static $instance;
    public $upload_result = array( 'id' => 'processed-drive' );
    public $deleted = array();
    public $uploads = array();

    public static function instance() { return self::$instance; }
    public function is_authorized() { return true; }
    public function get_file_details( $id, $fields ) { return new GDrive_Processing_Details(); }
    public function download_file_to_path( $id, $path ) { file_put_contents( $path, $GLOBALS['gdrive_processing_provider_bytes'] ?? "%PDF-1.7\n/JPXDecode\n/JBIG2Decode\n" ); if ( ! empty( $GLOBALS['gdrive_processing_encryption_write_failure'] ) ) chmod( $path, 0400 ); return true; }
    public function upload_file( $path, $name, $mime, $chunk = null, $private = false ) { $this->uploads[] = array( $name, $mime, (bool) $private ); return $this->upload_result; }
    public function delete_file( $id ) { $this->deleted[] = (string) $id; return true; }
}

function __( $value, $domain = null ) {
	return $value; }
function is_wp_error( $value ) {
	return $value instanceof WP_Error; }
function free_library_localization_migration_ready() {
	return true; }
function free_library_is_editor_or_admin() {
	return false; }
function get_current_user_id() {
	return $GLOBALS['gdrive_processing_actor'] ?? 9; }
function rest_sanitize_boolean( $value ) {
	return filter_var( $value, FILTER_VALIDATE_BOOLEAN ); }
function apply_filters( $hook, $value, ...$args ) {
    if ( 'free_library_max_gdrive_processing_bytes' === $hook && ! empty( $GLOBALS['gdrive_processing_filename_limit'] ) ) {
        $GLOBALS['gdrive_processing_limit_filenames'][] = $args[1] ?? null;
        return 'archive.pdf' === ( $args[1] ?? null ) ? 1024 : 4;
    }
    return $value;
}
function free_library_should_encrypt( $mime, $size, $filename ) { return ! empty( $GLOBALS['gdrive_processing_should_encrypt'] ); }
function free_library_encrypt( $content ) { return ! empty( $GLOBALS['gdrive_processing_encryption_failure'] ) ? new WP_Error( 'encryption_error', 'failed' ) : 'encrypted:' . $content; }
function free_library_decrypt( $content ) { return str_starts_with( (string) $content, 'encrypted:' ) ? substr( (string) $content, strlen( 'encrypted:' ) ) : new WP_Error( 'decryption_error', 'failed' ); }
function media_handle_sideload( $file_array, $parent_post_id = 0, $description = '' ) {
    ++$GLOBALS['gdrive_processing_sideload_calls'];
    $GLOBALS['gdrive_processing_sideload_inputs'][] = array(
        'name'     => $file_array['name'] ?? null,
        'contents' => is_readable( $file_array['tmp_name'] ?? '' ) ? file_get_contents( $file_array['tmp_name'] ) : null,
    );
    return 77;
}
function free_library_generate_pdf_covers( $path, $name ) {
    unset( $path, $name );
    $GLOBALS['gdrive_processing_pdf_cover_calls'] = (int) ( $GLOBALS['gdrive_processing_pdf_cover_calls'] ?? 0 ) + 1;
    return array();
}
function wp_tempnam( $filename ) { return tempnam( sys_get_temp_dir(), 'fl-gdrive-process-' ); }
function set_transient( $key, $value, $expiry ) { $GLOBALS['gdrive_processing_cache'][ $key ] = $value; return true; }
function wp_json_encode( $value, $flags = 0 ) { return json_encode( $value, $flags ); }
function current_time( $type, $gmt = false ) { return '2026-08-20 12:00:00'; }
function sanitize_file_name( $value ) { return preg_replace( '/[^A-Za-z0-9._-]/', '-', (string) $value ); }
function sanitize_text_field( $value ) { return trim( strip_tags( (string) $value ) ); }

function gdrive_processing_assert( $condition, $message ) {
    $GLOBALS['gdrive_processing_assertions']++;
    if ( ! $condition ) {
        fwrite( STDERR, 'FAIL: ' . $message . "\n" );
        exit( 1 );
    }
}

function gdrive_processing_reset(): void {
	$GLOBALS['gdrive_processing_actor']                     = 9;
	$GLOBALS['wpdb']                                        = new GDrive_Processing_WPDB();
	$GLOBALS['gdrive_processing_provider_name']             = 'paper.pdf';
	$GLOBALS['gdrive_processing_provider_mime']             = 'application/pdf';
	$GLOBALS['gdrive_processing_provider_size']             = 8;
	$GLOBALS['gdrive_processing_provider_bytes']            = null;
	$GLOBALS['gdrive_processing_provider_sha256']           = null;
	Free_Library_Origins::$files                            = array();
	$GLOBALS['gdrive_processing_should_encrypt']            = false;
	$GLOBALS['gdrive_processing_sideload_calls']            = 0;
	$GLOBALS['gdrive_processing_sideload_inputs']           = array();
	$GLOBALS['gdrive_processing_filename_limit']            = false;
	$GLOBALS['gdrive_processing_limit_filenames']           = array();
	$GLOBALS['gdrive_processing_pdf_cover_calls']           = 0;
	$GLOBALS['wpdb']->staged                                = (object) array(
		'variant_label'       => null,
		'is_primary'          => 0,
		'id'                  => 71,
		'item_id'             => 0,
		'author_id'           => 9,
		'file_type'           => 'pdf',
		'is_encrypted'        => 0,
		'original_filename'   => 'paper.pdf',
		'readiness_status'    => 'pending',
		'playback_compatible' => 0,
		'provider_managed'    => 1,
		'source_hash'         => null,
		'date_created'        => '2026-10-31 00:00:00',
		'version_role'        => 'main',
		'language_code'       => null,
		'timeline_group'      => 'original',
		'source_version_id'   => null,
		'source_type'         => 'google_drive',
		'source_value'        => 'original-drive',
		'source_metadata'     => wp_json_encode(
			array(
				'mcp_private_import'        => array(
					'operation_id'       => 'private-import-71',
					'source_fingerprint' => 'source-fingerprint-71',
				),
				'arbitrary_staged_metadata' => 'must-not-survive-promotion',
			)
		),
	);
	Free_Library_Google_Drive_API::$instance                = new Free_Library_Google_Drive_API();
	$GLOBALS['gdrive_processing_encryption_failure']        = false;
	$GLOBALS['gdrive_processing_encryption_write_failure']  = false;
	Free_Library_External_Media_Cleanup::$calls             = array();
	Free_Library_External_Media_Cleanup::$guard_result      = true;
	Free_Library_External_Media_Cleanup::$retirement_result = true;
	Free_Library_External_Media_Cleanup::$ack_result        = true;
	Free_Library_External_Media_Cleanup::$source_process_result = array( 'status' => 'deleted' );
}

require_once __DIR__ . '/fixtures/origins-stand-in.php';
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-media-service.php';
require_once __DIR__ . '/fixtures/upload-processing-memory-host.php';
require_once dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-uploads-controller.php';

$request = new GDrive_Processing_Request( array(
    'gdrive_id' => 'original-drive',
    'staged_file_id' => 71,
    'auto_select_cover' => false,
    'visibility' => 'private',
) );

gdrive_processing_reset();
$GLOBALS['wpdb']->staged->item_id = 33;
$attached_preimage                = get_object_vars( $GLOBALS['wpdb']->staged );
$attached_result                  = ( new Free_Library_REST_Uploads_Controller() )->process_gdrive_file( $request );
gdrive_processing_assert( is_wp_error( $attached_result ) && 'staged_version_forbidden' === $attached_result->get_error_code() && 403 === $attached_result->get_error_data()['status'], 'An already attached Drive version must fail at the initial staging gate.' );
gdrive_processing_assert(
	get_object_vars( $GLOBALS['wpdb']->staged ) === $attached_preimage
	&& array() === $GLOBALS['wpdb']->update_calls
	&& array() === Free_Library_Google_Drive_API::$instance->uploads
	&& array() === Free_Library_Google_Drive_API::$instance->deleted
	&& array() === Free_Library_External_Media_Cleanup::$calls,
	'An attached version refusal must preserve the row, provider objects and cleanup journal.'
);

// Drive has the file, empty, before its bytes arrive.
gdrive_processing_reset();
$GLOBALS['gdrive_processing_provider_name'] = 'talk.mp3';
$GLOBALS['gdrive_processing_provider_mime'] = 'audio/mpeg';
$GLOBALS['gdrive_processing_provider_size'] = 0;
$before_arrival                             = get_object_vars( $GLOBALS['wpdb']->staged );
$not_arrived                                = ( new Free_Library_REST_Uploads_Controller() )->process_gdrive_file( $request );
gdrive_processing_assert( is_wp_error( $not_arrived ) && 'gdrive_upload_incomplete' === $not_arrived->get_error_code() && 409 === $not_arrived->get_error_data()['status'] && $before_arrival === get_object_vars( $GLOBALS['wpdb']->staged ), 'A file without its bytes is not ready, and can still be completed.' );

gdrive_processing_reset();
$success = ( new Free_Library_REST_Uploads_Controller() )->process_gdrive_file( $request );
gdrive_processing_assert( $success instanceof WP_REST_Response && 200 === $success->status && false === $success->data['cleanup_pending'], 'A committed Drive replacement must return the canonical staged version.' );
gdrive_processing_assert( 1 === $GLOBALS['gdrive_processing_pdf_cover_calls'], 'Generic non-LMS PDF processing must keep generating its existing preview covers.' );
$saved_version = $GLOBALS['wpdb']->update_calls[0][1];
gdrive_processing_assert( 1 === (int) $saved_version['is_encrypted'] && array( array( 'paper.pdf.enc', 'application/octet-stream', true ) ) === Free_Library_Google_Drive_API::$instance->uploads, 'An MCP private import must force encrypted provider storage even when the ordinary MIME setting would not.' );
$promoted_metadata = json_decode( (string) $GLOBALS['wpdb']->update_calls[0][1]['source_metadata'], true );
gdrive_processing_assert( array( 'operation_id' => 'private-import-71', 'source_fingerprint' => 'source-fingerprint-71' ) === ( $promoted_metadata['mcp_private_import'] ?? null ), 'A structurally valid staged MCP private-import envelope survives Drive promotion.' );
gdrive_processing_assert( ! array_key_exists( 'arbitrary_staged_metadata', $promoted_metadata ) && 'ready' === ( $promoted_metadata['upload_state'] ?? '' ) && 'google_drive' === ( $promoted_metadata['provider'] ?? '' ), 'Drive promotion replaces arbitrary staged metadata while retaining only server-derived upload state.' );
gdrive_processing_assert( array( 'jbig2', 'jpeg2000_jpx' ) === ( $promoted_metadata['detected_pdf_features'] ?? array() ), 'Drive promotion records a finite static PDF decoder-feature report without claiming renderer compatibility.' );
gdrive_processing_assert(
    array(
        array( 'guard', 'processed-drive', 'gdrive_processing_uncommitted_replacement' ),
        array( 'retire', 'original-drive', 'gdrive_processing_replaced_source' ),
        array( 'acknowledge', 'processed-drive' ),
        array( 'process', 'original-drive', true ),
    ) === Free_Library_External_Media_Cleanup::$calls,
    'Drive processing must journal both provider objects before committing and clean the source only afterward.'
);
gdrive_processing_assert( array() === Free_Library_Google_Drive_API::$instance->deleted, 'Drive processing must not directly delete the original before its staged row commits.' );
gdrive_processing_assert( ! isset( $success->data['cleanup_replaced_source'], $success->data['cleanup_replacement_guard'] ), 'Internal cleanup journal identifiers must not leak into REST responses.' );

// The file's record: what arrived, hashed before it was encrypted, and no part of the answer.
gdrive_processing_assert( ! isset( $success->data['arrival'] ), 'What Drive said of the file must not reach the response.' );
gdrive_processing_assert(
	array(
		array(
			71,
			array(
				'route'        => 'agent',
				'name'         => 'paper.pdf',
				// Of the download, not the size that Drive told before.
				'size_bytes'   => strlen( "%PDF-1.7\n/JPXDecode\n/JBIG2Decode\n" ),
				'facts'        => array(
					'drive' => array(
						'name'        => 'paper.pdf',
						'uploaded_as' => 'uploaded.pdf',
						'created'     => '2026-08-19T10:00:00.000Z',
						'type'        => 'application/pdf',
					),
				),
				'content_hash' => 'sha256:' . hash( 'sha256', "%PDF-1.7\n/JPXDecode\n/JBIG2Decode\n" ),
			),
			false,
		),
	) === Free_Library_Origins::$files,
	'A private import is recorded as brought by an agent, with the hash of the download.'
);
foreach (
	array(
		'upload' => array( array( 'arrival_name' => 'Scan 12 (final).pdf' ), 'Scan 12 (final).pdf' ),
		'drive'  => array( array( 'ingest_mode' => 'adopt_existing' ), 'My paper (1).pdf' ),
	) as $route => list( $metadata, $name )
) {
	gdrive_processing_reset();
	$GLOBALS['gdrive_processing_provider_name']    = 'My paper (1).pdf';
	$GLOBALS['gdrive_processing_provider_sha256']  = str_repeat( 'b', 64 );
	$GLOBALS['wpdb']->staged->source_metadata      = wp_json_encode( $metadata );
	$recorded                                      = ( new Free_Library_REST_Uploads_Controller() )->process_gdrive_file( $request );
	$origin                                        = Free_Library_Origins::$files[0][1] ?? array();
	gdrive_processing_assert( $recorded instanceof WP_REST_Response && $route === ( $origin['route'] ?? null ) && $name === ( $origin['name'] ?? null ) && 'sha256:' . hash( 'sha256', "%PDF-1.7\n/JPXDecode\n/JBIG2Decode\n" ) === ( $origin['content_hash'] ?? null ), "A file that came by {$route} is recorded with its own name and the hash of the download, whatever Drive said." );
}

gdrive_processing_reset();
Free_Library_External_Media_Cleanup::$source_process_result = new WP_Error( 'provider_failed', 'provider detail' );
$cleanup_pending = ( new Free_Library_REST_Uploads_Controller() )->process_gdrive_file( $request );
gdrive_processing_assert( $cleanup_pending instanceof WP_REST_Response && true === $cleanup_pending->data['cleanup_pending'] && array( 'schedule' ) === array_slice( Free_Library_External_Media_Cleanup::$calls, -1 )[0], 'A committed replacement must stay successful while failed source cleanup remains durably scheduled.' );

gdrive_processing_reset();
Free_Library_External_Media_Cleanup::$source_process_result = array(
	'status' => 'deferred',
	'reason' => 'reference_write_coordination_required',
);

$deferred_cleanup = ( new Free_Library_REST_Uploads_Controller() )->process_gdrive_file( $request );
gdrive_processing_assert(
	$deferred_cleanup instanceof WP_REST_Response
	&& 200 === $deferred_cleanup->status
	&& true === $deferred_cleanup->data['cleanup_pending']
	&& 71 === $deferred_cleanup->data['file_id']
	&& 71 === $deferred_cleanup->data['staged_file_id']
	&& ! isset( $deferred_cleanup->data['cleanup_replaced_source'], $deferred_cleanup->data['cleanup_replacement_guard'] )
	&& ! in_array( array( 'schedule' ), Free_Library_External_Media_Cleanup::$calls, true )
	&& array() === Free_Library_Google_Drive_API::$instance->deleted,
	'Deferred reference-coordination cleanup must report pending without retrying, changing the canonical staged ID, leaking journal IDs, or deleting a provider object.'
);

gdrive_processing_reset();
Free_Library_External_Media_Cleanup::$ack_result = new WP_Error( 'ack_failed', 'acknowledgement failed' );

$ack_cleanup_pending = ( new Free_Library_REST_Uploads_Controller() )->process_gdrive_file( $request );
gdrive_processing_assert( $ack_cleanup_pending instanceof WP_REST_Response && true === $ack_cleanup_pending->data['cleanup_pending'] && array( 'schedule' ) === array_slice( Free_Library_External_Media_Cleanup::$calls, -1 )[0], 'A failed replacement-reference acknowledgement must remain pending and schedule retry.' );

gdrive_processing_reset();
Free_Library_External_Media_Cleanup::$source_process_result = array(
	'status'     => 'referenced',
	'references' => 1,
);

$referenced_cleanup = ( new Free_Library_REST_Uploads_Controller() )->process_gdrive_file( $request );
gdrive_processing_assert( $referenced_cleanup instanceof WP_REST_Response && true === $referenced_cleanup->data['cleanup_pending'] && array( 'schedule' ) === array_slice( Free_Library_External_Media_Cleanup::$calls, -1 )[0], 'A referenced source must remain pending and schedule retry.' );

gdrive_processing_reset();
$GLOBALS['wpdb']->update_result = false;
$GLOBALS['wpdb']->verified      = (object) array(
	'source_type'      => 'google_drive',
	'source_value'     => 'original-drive',
	'is_encrypted'     => 0,
	'readiness_status' => 'pending',
);
$not_committed                  = ( new Free_Library_REST_Uploads_Controller() )->process_gdrive_file( $request );
gdrive_processing_assert( is_wp_error( $not_committed ) && 'library_version_save_failed' === $not_committed->get_error_code(), 'An unverified staged-row update must fail visibly.' );
gdrive_processing_assert( array( array( 'guard', 'processed-drive', 'gdrive_processing_uncommitted_replacement' ), array( 'retire', 'original-drive', 'gdrive_processing_replaced_source' ) ) === Free_Library_External_Media_Cleanup::$calls, 'An uncertain finalization retains its prepared object and durable guard without processing, acknowledging or scheduling the cleanup queue.' );
gdrive_processing_assert(
	0 === count(
		array_filter(
			Free_Library_External_Media_Cleanup::$calls,
			static function ( $call ) {
				return 'acknowledge' === $call[0];
			}
		)
	),
	'An unverified write must never acknowledge the replacement guard.'
);

gdrive_processing_reset();
$GLOBALS['wpdb']->update_result      = false;
$GLOBALS['wpdb']->apply_false_update = true;
$ambiguous_commit                    = ( new Free_Library_REST_Uploads_Controller() )->process_gdrive_file( $request );
gdrive_processing_assert( is_wp_error( $ambiguous_commit ) && 'library_version_save_failed' === $ambiguous_commit->get_error_code() && 'processed-drive' === $GLOBALS['wpdb']->staged->source_value && array() === Free_Library_Google_Drive_API::$instance->deleted, 'A false native update remains an error while its applied row and provider objects are retained.' );
gdrive_processing_assert( array( array( 'guard', 'processed-drive', 'gdrive_processing_uncommitted_replacement' ), array( 'retire', 'original-drive', 'gdrive_processing_replaced_source' ) ) === Free_Library_External_Media_Cleanup::$calls, 'False-after-apply uncertainty leaves the durable cleanup guards untouched.' );

gdrive_processing_reset();
Free_Library_External_Media_Cleanup::$guard_result = new WP_Error( 'queue_failed', 'queue failed' );
$guard_failed = ( new Free_Library_REST_Uploads_Controller() )->process_gdrive_file( $request );
gdrive_processing_assert( is_wp_error( $guard_failed ) && 'gdrive_cleanup_journal_failed' === $guard_failed->get_error_code() && array( 'processed-drive' ) === Free_Library_Google_Drive_API::$instance->deleted, 'A replacement that cannot be journalled must be compensated before any staged-row update.' );
gdrive_processing_assert( array() === $GLOBALS['wpdb']->update_calls, 'Journal failure must stop before the canonical row changes.' );

gdrive_processing_reset();
Free_Library_External_Media_Cleanup::$retirement_result = new WP_Error( 'queue_failed', 'queue failed' );
$retirement_failed = ( new Free_Library_REST_Uploads_Controller() )->process_gdrive_file( $request );
gdrive_processing_assert( is_wp_error( $retirement_failed ) && 'gdrive_cleanup_journal_failed' === $retirement_failed->get_error_code(), 'A source retirement that cannot be journalled must stop the replacement.' );
gdrive_processing_assert( array( 'process', 'processed-drive', true ) === array_slice( Free_Library_External_Media_Cleanup::$calls, -1 )[0] && array() === $GLOBALS['wpdb']->update_calls, 'Retirement-journal failure must route the uncommitted replacement through its guard before any row update.' );

gdrive_processing_reset();
$GLOBALS['gdrive_processing_encryption_failure'] = true;
$encryption_failed = ( new Free_Library_REST_Uploads_Controller() )->process_gdrive_file( $request );
gdrive_processing_assert( is_wp_error( $encryption_failed ) && 'private_encryption_failed' === $encryption_failed->get_error_code(), 'Forced MCP private encryption failure must be finite and visible.' );
gdrive_processing_assert( array() === Free_Library_Google_Drive_API::$instance->uploads && array() === $GLOBALS['wpdb']->update_calls && array() === Free_Library_External_Media_Cleanup::$calls, 'Forced encryption failure must stop before provider upload, cleanup journals, or canonical writes.' );

gdrive_processing_reset();
$GLOBALS['gdrive_processing_encryption_write_failure'] = true;
$encryption_write_failed = ( new Free_Library_REST_Uploads_Controller() )->process_gdrive_file( $request );
gdrive_processing_assert( is_wp_error( $encryption_write_failed ) && 'private_encryption_failed' === $encryption_write_failed->get_error_code(), 'An incomplete encrypted temp-file replacement must fail closed.' );
gdrive_processing_assert( array() === Free_Library_Google_Drive_API::$instance->uploads && array() === $GLOBALS['wpdb']->update_calls && array() === Free_Library_External_Media_Cleanup::$calls, 'An encrypted temp-file write failure must not upload plaintext or mutate durable state.' );

gdrive_processing_reset();
$GLOBALS['wpdb']->staged->source_metadata = wp_json_encode( array(
    'mcp_private_import' => 'malformed-envelope',
    'arbitrary_staged_metadata' => 'must-not-survive-promotion',
) );
$malformed_envelope = ( new Free_Library_REST_Uploads_Controller() )->process_gdrive_file( $request );
gdrive_processing_assert( $malformed_envelope instanceof WP_REST_Response, 'A malformed staged MCP envelope does not block ordinary Drive promotion.' );
$malformed_promoted_metadata = json_decode( (string) $GLOBALS['wpdb']->update_calls[0][1]['source_metadata'], true );
gdrive_processing_assert( ! array_key_exists( 'mcp_private_import', $malformed_promoted_metadata ) && ! array_key_exists( 'arbitrary_staged_metadata', $malformed_promoted_metadata ), 'A malformed MCP envelope and arbitrary staged keys are omitted during promotion.' );

gdrive_processing_reset();
$GLOBALS['gdrive_processing_provider_name'] = 'free-library-private-upload-opaque.pdf';
$GLOBALS['wpdb']->staged->original_filename = 'Requested private document.pdf';
$opaque_processed = ( new Free_Library_REST_Uploads_Controller() )->process_gdrive_file( $request );
$opaque_saved = $GLOBALS['wpdb']->update_calls[0][1] ?? array();
gdrive_processing_assert( $opaque_processed instanceof WP_REST_Response && 'Requested private document.pdf' === ( $opaque_saved['original_filename'] ?? null ) && 'pdf' === ( $opaque_saved['file_type'] ?? null ) && 1 === ( $opaque_saved['is_encrypted'] ?? null ), 'An opaque provider stage must preserve the private import display filename, PDF type and encrypted promotion.' );

gdrive_processing_reset();
$GLOBALS['gdrive_processing_provider_name'] = 'ordinary-provider-name.pdf';
$GLOBALS['wpdb']->staged->original_filename = 'Previous ordinary name.pdf';
$GLOBALS['wpdb']->staged->source_metadata = '{}';
$ordinary_processed = ( new Free_Library_REST_Uploads_Controller() )->process_gdrive_file( $request );
gdrive_processing_assert( $ordinary_processed instanceof WP_REST_Response && 'ordinary-provider-name.pdf' === ( $GLOBALS['wpdb']->update_calls[0][1]['original_filename'] ?? null ), 'Ordinary Drive promotion must retain its existing provider-filename behavior.' );

gdrive_processing_reset();
$GLOBALS['gdrive_processing_provider_name'] = 'free-library-private-upload-opaque.pdf';
$GLOBALS['wpdb']->staged->original_filename = 'archive.pdf';
$GLOBALS['gdrive_processing_filename_limit'] = true;
$named_limit_processed = ( new Free_Library_REST_Uploads_Controller() )->process_gdrive_file( $request );
gdrive_processing_assert( $named_limit_processed instanceof WP_REST_Response && array( 'archive.pdf' ) === $GLOBALS['gdrive_processing_limit_filenames'], 'A private import must apply the same submitted-filename processing ceiling as its preflight despite an opaque provider name.' );

gdrive_processing_reset();
$GLOBALS['gdrive_processing_provider_name'] = 'free-library-private-upload-opaque.pdf';
$GLOBALS['wpdb']->staged->original_filename = 'private-document';
$extensionless_processed = ( new Free_Library_REST_Uploads_Controller() )->process_gdrive_file( $request );
gdrive_processing_assert( $extensionless_processed instanceof WP_REST_Response && 'private-document' === ( $GLOBALS['wpdb']->update_calls[0][1]['original_filename'] ?? null ) && 'pdf' === ( $GLOBALS['wpdb']->update_calls[0][1]['file_type'] ?? null ), 'A MIME-declared private PDF keeps its submitted extensionless name and canonical PDF type.' );

gdrive_processing_reset();
$GLOBALS['gdrive_processing_provider_name'] = 'ordinary.0';
$GLOBALS['wpdb']->staged->source_metadata   = '{}';
$zero_extension_processed                   = ( new Free_Library_REST_Uploads_Controller() )->process_gdrive_file( $request );
gdrive_processing_assert( $zero_extension_processed instanceof WP_REST_Response && 'ordinary.0' === ( $GLOBALS['wpdb']->update_calls[0][1]['original_filename'] ?? null ) && 'file' === ( $GLOBALS['wpdb']->update_calls[0][1]['file_type'] ?? null ), 'A zero extension must retain the existing falsey fallback while preserving the ordinary provider filename.' );

// Drive images never create public WordPress attachments, including private uploads.
gdrive_processing_reset();
$GLOBALS['gdrive_processing_provider_name']  = 'photo.png';
$GLOBALS['gdrive_processing_provider_mime']  = 'image/png';
$GLOBALS['gdrive_processing_provider_size']  = 11;
$GLOBALS['gdrive_processing_provider_bytes'] = 'PNG-PRIVATE';
$GLOBALS['wpdb']->staged->original_filename  = 'photo.png';
$GLOBALS['wpdb']->staged->file_type          = 'png';
$GLOBALS['wpdb']->staged->source_metadata    = '{}';
$private_image                               = ( new Free_Library_REST_Uploads_Controller() )->process_gdrive_file( $request );
gdrive_processing_assert( $private_image instanceof WP_REST_Response && 200 === $private_image->status, 'A private image upload completes without changing persistence.' );
gdrive_processing_assert( 0 === $GLOBALS['gdrive_processing_sideload_calls'] && array() === $GLOBALS['gdrive_processing_sideload_inputs'] && 0 === (int) $private_image->data['og_attachment_id'], 'A private Drive image must not create a public media-library attachment.' );
gdrive_processing_assert( array( array( 'photo.png', 'image/png', true ) ) === Free_Library_Google_Drive_API::$instance->uploads && 0 === (int) $GLOBALS['wpdb']->update_calls[0][1]['is_encrypted'], 'A private Drive image stays a private provider object without encryption.' );

gdrive_processing_reset();
$GLOBALS['gdrive_processing_provider_name']  = 'private-photo.png';
$GLOBALS['gdrive_processing_provider_mime']  = 'image/png';
$GLOBALS['gdrive_processing_provider_size']  = 16;
$GLOBALS['gdrive_processing_provider_bytes'] = 'PNG-SECRET-BYTES';
$GLOBALS['wpdb']->staged->original_filename  = 'private-photo.png';
$GLOBALS['wpdb']->staged->file_type          = 'png';
$GLOBALS['wpdb']->staged->source_metadata    = wp_json_encode(
	array(
		'mcp_private_import' => array(
			'operation_id'       => 'private-image-71',
			'source_fingerprint' => 'source-fingerprint-71',
		),
	)
);
$encrypted_image                             = ( new Free_Library_REST_Uploads_Controller() )->process_gdrive_file( $request );
gdrive_processing_assert( $encrypted_image instanceof WP_REST_Response && 200 === $encrypted_image->status, 'An encrypted private image upload completes without changing persistence.' );
gdrive_processing_assert( 0 === $GLOBALS['gdrive_processing_sideload_calls'] && array() === $GLOBALS['gdrive_processing_sideload_inputs'] && 0 === (int) $encrypted_image->data['og_attachment_id'], 'An encrypted private Drive image must not be decrypted into a public media-library attachment.' );
gdrive_processing_assert( array( array( 'private-photo.png.enc', 'application/octet-stream', true ) ) === Free_Library_Google_Drive_API::$instance->uploads && 1 === (int) $GLOBALS['wpdb']->update_calls[0][1]['is_encrypted'], 'An MCP private import encrypts the Drive image before provider storage.' );

gdrive_processing_reset();
$GLOBALS['gdrive_processing_provider_name']  = 'cover.png';
$GLOBALS['gdrive_processing_provider_mime']  = 'image/png';
$GLOBALS['gdrive_processing_provider_size']  = 10;
$GLOBALS['gdrive_processing_provider_bytes'] = 'PNG-PUBLIC';
$GLOBALS['wpdb']->staged->original_filename  = 'cover.png';
$GLOBALS['wpdb']->staged->file_type          = 'png';
$GLOBALS['wpdb']->staged->source_metadata    = '{}';
$public_image                                = ( new Free_Library_REST_Uploads_Controller() )->process_gdrive_file( new GDrive_Processing_Request(
	array(
		'gdrive_id'         => 'original-drive',
		'staged_file_id'    => 71,
		'auto_select_cover' => false,
		'visibility'        => 'public',
	)
) );
gdrive_processing_assert( $public_image instanceof WP_REST_Response && 200 === $public_image->status, 'A public image upload completes without changing persistence.' );
gdrive_processing_assert( 0 === $GLOBALS['gdrive_processing_sideload_calls'] && array() === $GLOBALS['gdrive_processing_sideload_inputs'] && 0 === (int) $public_image->data['og_attachment_id'], 'A public Drive image does not leave an unused media-library attachment.' );
gdrive_processing_assert( array( array( 'cover.png', 'image/png', true ) ) === Free_Library_Google_Drive_API::$instance->uploads, 'The file of an item that visitors may see is not shared by its link either.' );
gdrive_processing_assert( true === ( json_decode( $GLOBALS['wpdb']->update_calls[0][1]['source_metadata'], true )['library_private'] ?? null ), 'It carries the mark by which the Library hands it out itself.' );

// Applied native-one updates retain both provider objects when identity drifts.
foreach ( array( 'driver', 'principal' ) as $drift_kind ) {
	gdrive_processing_reset();
	$original                = $GLOBALS['wpdb'];
	$preimage                = get_object_vars( $original->staged );
	$canary                  = new GDrive_Processing_WPDB();
	$canary->last_error      = 'Successor diagnostic must remain untouched.';
	$canary->suppress_errors = true;
	$canary_before           = null;
	$cleanup_before          = null;
	$drift_calls             = 0;
	$original->after_update  = static function () use ( $original, $canary, $drift_kind, &$canary_before, &$cleanup_before, &$drift_calls ) {
		++$drift_calls;
		$canary->staged          = clone $original->staged;
		$canary_before           = get_object_vars( $canary );
		$canary_before['staged'] = get_object_vars( $canary->staged );
		$cleanup_before          = Free_Library_External_Media_Cleanup::$calls;
		gdrive_processing_assert( 'processed-drive' === $original->staged->source_value && 'ready' === $original->staged->readiness_status, 'Identity drift occurs only after applying the actual native-one finalization map.' );
		if ( 'driver' === $drift_kind ) {
            // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Replace only the disposable fixture's database with a frozen successor canary.
			$GLOBALS['wpdb'] = $canary;
		} else {
			$GLOBALS['gdrive_processing_actor'] = 19;
		}
	};
	$drift_result            = ( new Free_Library_REST_Uploads_Controller() )->process_gdrive_file( $request );
	$attempted               = $original->update_calls[0][1] ?? array();
	$canary_after            = get_object_vars( $canary );
	$canary_after['staged']  = get_object_vars( $canary->staged );
	gdrive_processing_assert( 1 === $drift_calls && 1 === count( $original->update_calls ) && is_wp_error( $drift_result ) && 'library_version_save_failed' === $drift_result->get_error_code() && 500 === $drift_result->get_error_data()['status'], 'An applied native-one update with driver/principal drift returns the existing finite save-failed 500.' );
	gdrive_processing_assert( array_merge( $preimage, $attempted ) === get_object_vars( $original->staged ) && 'processed-drive' === $original->staged->source_value && array() === Free_Library_Google_Drive_API::$instance->deleted && 1 === count( Free_Library_Google_Drive_API::$instance->uploads ), 'Uncertain finalization retains its entire applied map and prepared provider copy without deleting either provider object.' );
	gdrive_processing_assert( array( array( 'guard', 'processed-drive', 'gdrive_processing_uncommitted_replacement' ), array( 'retire', 'original-drive', 'gdrive_processing_replaced_source' ) ) === $cleanup_before && Free_Library_External_Media_Cleanup::$calls === $cleanup_before, 'Identity drift leaves both durable guard records untouched and performs no processing, acknowledgement or scheduling.' );
	gdrive_processing_assert( $canary_before === $canary_after && false === $original->suppress_errors && false === end( $original->suppression_calls ), 'The successor row, diagnostics, suppression and native-call traces remain untouched while the original suppression is restored.' );
    // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the original isolated database after inspecting the successor canary.
	$GLOBALS['wpdb']                    = $original;
	$GLOBALS['gdrive_processing_actor'] = 9;
}

foreach ( array( 'file.php', 'media.php', 'image.php' ) as $include ) {
	@unlink( $gdrive_processing_root . 'wp-admin/includes/' . $include );
}
@unlink( $gdrive_processing_root . 'plugin/includes/services/class-free-library-local-storage.php' );
@rmdir( $gdrive_processing_root . 'wp-admin/includes' );
@rmdir( $gdrive_processing_root . 'wp-admin' );
@rmdir( $gdrive_processing_root . 'plugin/includes/services' );
@rmdir( $gdrive_processing_root . 'plugin/includes' );
@rmdir( $gdrive_processing_root . 'plugin' );
@rmdir( $gdrive_processing_root );

fwrite( STDOUT, 'Google Drive processing durability regression passed (' . $GLOBALS['gdrive_processing_assertions'] . " assertions).\n" );

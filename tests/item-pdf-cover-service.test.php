<?php

define( 'ABSPATH', __DIR__ . '/' );
define( 'FREE_LIBRARY_PLUGIN_DIR', dirname( __DIR__ ) . '/free-library/' );

class WP_Error {
    private $code;
    private $message;
    private $data;
    public function __construct( $code, $message = '', $data = array() ) { $this->code = $code; $this->message = $message; $this->data = $data; }
    public function get_error_code() { return $this->code; }
    public function get_error_message() { return $this->message; }
    public function get_error_data() { return $this->data; }
}

function is_wp_error( $value ) { return $value instanceof WP_Error; }
function __( $text ) { return $text; }
function wp_json_encode( $value, $flags = 0 ) { return json_encode( $value, $flags ); }
function sanitize_file_name( $value ) { return preg_replace( '/[^A-Za-z0-9._-]/', '-', (string) $value ); }
function free_library_parse_date_for_sql( $value ) { return '2024' === trim( (string) $value ) ? '2024-01-01 00:00:00' : null; }
function is_user_logged_in() { return $GLOBALS['pdf_cover_logged_in']; }
function free_library_get_item_for_permissions( $item ) { return (object) array( 'id' => $item ); }
/** Nobody is limited here (ADR-0220). */
final class Free_Library_Policy_Service {
	public static function conceals_item( $item, int $user = 0 ): bool { unset( $item, $user ); return false; }
}
function free_library_user_can_edit_item( $item, $params = array() ) {
    $GLOBALS['pdf_cover_edit_args'] = array( $item, $params );
    return $GLOBALS['pdf_cover_edit_allowed'];
}

class Free_Library_REST_API {
    private static $instance;
    public static function instance() { if ( ! self::$instance ) self::$instance = new self(); return self::$instance; }
    public function get_namespace() { return 'free-library/v1'; }
}

class PDF_Cover_Fake_Request {
    private $params;
    public function __construct( $params ) { $this->params = $params; }
    public function get_param( $key ) { return $this->params[ $key ] ?? null; }
    public function get_json_params() { return $this->params; }
    public function get_params() { return $this->params; }
}

class WP_REST_Server {
    const CREATABLE = 'POST';
    const DELETABLE = 'DELETE';
    const READABLE = 'GET';
}

function register_rest_route( $namespace, $route, $handlers ) {
    $GLOBALS['pdf_cover_routes'][ $namespace . $route ] = $handlers;
}

class PDF_Cover_Fake_DB {
    public $prefix = 'wp_';
    public $last_error = '';
    public $items = array();
    public $versions = array();
    public function get_table_name( $name ) { return $this->prefix . 'free_library_' . ( 'item_versions' === $name ? 'item_versions' : 'items' ); }
    public function prepare( $query, ...$args ) {
        foreach ( $args as $arg ) $query = preg_replace( '/%d/', (string) (int) $arg, $query, 1 );
        return $query;
    }
    public function get_row( $query ) {
        if ( preg_match( '/item_versions WHERE id = (\d+)/i', $query, $match ) ) return isset( $this->versions[ (int) $match[1] ] ) ? (object) $this->versions[ (int) $match[1] ] : null;
        if ( preg_match( '/items WHERE id = (\d+)/i', $query, $match ) ) return isset( $this->items[ (int) $match[1] ] ) ? (object) $this->items[ (int) $match[1] ] : null;
        return null;
    }
}

class PDF_Cover_Fake_Drive {
    public $authorized = true;
    public $details_calls = 0;
    public $download_calls = 0;
    public $bytes = '';
    public $details = array( 'id' => 'drive-pdf-1', 'mimeType' => 'application/pdf', 'size' => null );
    public $fail_details = false;
    public $fail_download = false;
    public function is_authorized() { return $this->authorized; }
    public function get_file_details( $id, $fields = '' ) {
        unset( $fields );
        $this->details_calls++;
        if ( $this->fail_details ) return new WP_Error( 'provider_failure', 'provider failure' );
        if ( 'drive-pdf-1' !== $id ) return new WP_Error( 'provider_mismatch', 'provider mismatch' );
        $details = $this->details;
        if ( null === $details['size'] ) $details['size'] = strlen( $this->bytes );
        return $details;
    }
    public function download_file_to_path_bounded( $id, $path, $maximum_bytes ) {
        $this->download_calls++;
        if ( $this->fail_download || 'drive-pdf-1' !== $id ) return new WP_Error( 'download_failure', 'download failure' );
        if ( strlen( $this->bytes ) > $maximum_bytes ) return new WP_Error( 'gdrive_bounded_download_limit', 'limit' );
        $written = file_put_contents( $path, $this->bytes );
        return false === $written ? new WP_Error( 'download_failure', 'download failure' ) : $written;
    }
}

class PDF_Cover_Fake_Storage {
    public $deleted = array();
    public function delete_file( $reference ) { $this->deleted[] = $reference; return true; }
    public function get_path( $reference ) {
        if ( isset( $GLOBALS['pdf_cover_preview_paths'][ $reference ] ) ) return $GLOBALS['pdf_cover_preview_paths'][ $reference ];
        return isset( $GLOBALS['pdf_cover_durable_path'] ) ? $GLOBALS['pdf_cover_durable_path'] : '';
    }
}

class PDF_Cover_Fake_Writer {
    public $calls = 0;
    public $payloads = array();
    public $contexts = array();
    public $failure = null;
    public $mutate_before_failure = false;
	public $remove_version_before_write = false;
    public function update_item( $item_id, $payload, $context = null ) {
        $this->calls++;
        $this->payloads[] = $payload;
        $this->contexts[] = $context;
		if ( $this->remove_version_before_write ) {
			unset( $GLOBALS['wpdb']->versions[ (int) ( $context['version_id'] ?? 0 ) ] );
			return new WP_Error( 'item_pdf_cover_version_changed', 'version changed' );
		}
        if ( $this->mutate_before_failure ) $this->commit( $item_id, $payload, $context );
        if ( null !== $this->failure ) return $this->failure;
        $this->commit( $item_id, $payload, $context );
        return true;
    }
    private function commit( $item_id, $payload, $context ) {
        $item = &$GLOBALS['wpdb']->items[ (int) $item_id ];
        $item['thumbnail_path'] = 'protected-local://items/item-' . (int) $item_id . '/cover.jpg';
        $item['og_image_path'] = $item['thumbnail_path'];
        $item['thumbnail_id'] = 0;
        $item['thumbnail_gdrive_id'] = '';
        $item['og_thumbnail_id'] = 0;
        $marker = $payload['extra_data'][ Free_Library_Item_PDF_Cover_Service::PROVENANCE_KEY ];
        $marker['cover_identity'] = Free_Library_Item_PDF_Cover_Service::cover_identity_fingerprint( $item, $context['source_fingerprint'] );
        $payload['extra_data'][ Free_Library_Item_PDF_Cover_Service::PROVENANCE_KEY ] = $marker;
        $item['extra_data'] = json_encode( $payload['extra_data'] );
        $item['content_revision'] = (int) $item['content_revision'] + 1;
        $GLOBALS['pdf_cover_durable_path'] = tempnam( sys_get_temp_dir(), 'fl-cover-durable-' );
        copy( $GLOBALS['pdf_cover_preview_paths'][ $payload['thumbnail_path'] ], $GLOBALS['pdf_cover_durable_path'] );
    }
}

function free_library_assert_item_library_writable( $item ) {
    unset( $item );
    $GLOBALS['pdf_cover_writable_calls']++;
    if ( ! $GLOBALS['pdf_cover_writable'] ) return new WP_Error( 'library_item_not_writable', 'not writable', array( 'status' => 403 ) );
    return true;
}

function wp_tempnam( $name ) {
    unset( $name );
    $path = tempnam( sys_get_temp_dir(), 'fl-cover-' );
    $GLOBALS['pdf_cover_temp_paths'][] = $path;
    return $path;
}

function free_library_decrypt( $bytes ) {
    $GLOBALS['pdf_cover_decrypt_calls']++;
    unset( $bytes );
    return $GLOBALS['pdf_cover_pdf_bytes'];
}

function free_library_generate_pdf_covers( $pdf_path, $basename, $max_pages ) {
    $GLOBALS['pdf_cover_render_calls']++;
    $GLOBALS['pdf_cover_render_args'] = array( $pdf_path, $basename, $max_pages );
	if ( 'error' === $GLOBALS['pdf_cover_render_mode'] ) {
		return new WP_Error( 'render_failure', 'render failure' );
	}
	if ( 'empty' === $GLOBALS['pdf_cover_render_mode'] ) {
		return array();
	}
    $path = 'free-library/temp/item-cover-' . count( $GLOBALS['pdf_cover_rendered_paths'] ) . '.jpg';
    $preview_path = tempnam( sys_get_temp_dir(), 'fl-cover-preview-' );
    file_put_contents( $preview_path, 'generated-cover-bytes-' . count( $GLOBALS['pdf_cover_rendered_paths'] ) );
    $GLOBALS['pdf_cover_preview_paths'][ $path ] = $preview_path;
    $GLOBALS['pdf_cover_rendered_paths'][] = $path;
    return array( array( 'path' => $path ), array( 'path' => 'free-library/temp/unused-preview.jpg' ) );
}

class Free_Library_Database {
    private static $instance;
    public static function instance() {
        if ( ! self::$instance ) self::$instance = new self();
        return self::$instance;
    }
    public function get_table_name( $name ) { return $GLOBALS['wpdb']->get_table_name( $name ); }
}

require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-item-pdf-cover-service.php';

function pdf_cover_assert( $condition, $message ) {
    if ( ! $condition ) {
        fwrite( STDERR, "FAIL: {$message}\n" );
        exit( 1 );
    }
}

function pdf_cover_error_code( $result ) { return is_wp_error( $result ) ? $result->get_error_code() : ''; }

function pdf_cover_reset( $encrypted = false ) {
    $GLOBALS['pdf_cover_logged_in'] = true;
    $GLOBALS['pdf_cover_edit_allowed'] = true;
    $GLOBALS['pdf_cover_edit_args'] = array();
    $GLOBALS['pdf_cover_writable'] = true;
    $GLOBALS['pdf_cover_writable_calls'] = 0;
    $GLOBALS['pdf_cover_temp_paths'] = array();
    $GLOBALS['pdf_cover_decrypt_calls'] = 0;
    $GLOBALS['pdf_cover_render_calls'] = 0;
    $GLOBALS['pdf_cover_render_args'] = array();
	$GLOBALS['pdf_cover_render_mode']    = 'success';
    $GLOBALS['pdf_cover_rendered_paths'] = array();
    $GLOBALS['pdf_cover_preview_paths'] = array();
    $GLOBALS['pdf_cover_durable_path'] = '';
    $GLOBALS['pdf_cover_pdf_bytes'] = "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF\n";
    $GLOBALS['wpdb'] = new PDF_Cover_Fake_DB();
    $GLOBALS['wpdb']->items[10] = array(
        'id' => 10,
        'content_revision' => 4,
        'date_display' => '2024',
        'date_start' => '2024-01-01 00:00:00',
        'visibility' => 'private',
        'thumbnail_path' => '',
        'thumbnail_id' => 0,
        'thumbnail_gdrive_id' => '',
        'extra_data' => '{}',
    );
    $GLOBALS['wpdb']->versions[20] = array(
        'id' => 20,
        'item_id' => 10,
        'readiness_status' => 'ready',
        'file_type' => 'pdf',
        'source_type' => 'google_drive',
        'source_value' => 'drive-pdf-1',
        'source_hash' => 'source-hash-a',
        'is_encrypted' => $encrypted ? 1 : 0,
    );
}

pdf_cover_reset();
$drive = new PDF_Cover_Fake_Drive();
$drive->bytes = $GLOBALS['pdf_cover_pdf_bytes'];
$storage = new PDF_Cover_Fake_Storage();
$writer = new PDF_Cover_Fake_Writer();
$service = new Free_Library_Item_PDF_Cover_Service( $drive, $writer, $storage );

foreach ( array(
	null,
	false,
	10,
	'invalid',
	new stdClass(),
	new PDF_Cover_Fake_Request( false ),
    array( 'item_id' => 0, 'version_id' => 20, 'expected_revision' => 4 ),
    array( 'item_id' => 10, 'version_id' => 0, 'expected_revision' => 4 ),
    array( 'item_id' => 10, 'version_id' => 20, 'expected_revision' => 0 ),
    array( 'item_id' => 10, 'version_id' => 20, 'expected_revision' => '4' ),
    array( 'item_id' => 10, 'version_id' => 20, 'expected_revision' => 4, 'force' => true ),
) as $invalid ) {
    pdf_cover_assert( 'item_pdf_cover_invalid_arguments' === pdf_cover_error_code( $service->execute( $invalid ) ), 'Invalid inputs must be rejected strictly.' );
}
pdf_cover_assert( 0 === $drive->details_calls && 0 === $drive->download_calls, 'Invalid inputs must not contact the provider.' );

$GLOBALS['pdf_cover_writable'] = false;
$unauthorized = $service->execute( array( 'item_id' => 10, 'version_id' => 20, 'expected_revision' => 4 ) );
pdf_cover_assert( 'library_item_not_writable' === pdf_cover_error_code( $unauthorized ) && 0 === $drive->details_calls, 'Unauthorized items must stop before provider I/O.' );
$GLOBALS['pdf_cover_writable'] = true;

foreach ( array(
    array( 'id' => 21, 'item_id' => 11, 'readiness_status' => 'ready', 'file_type' => 'pdf', 'source_type' => 'google_drive', 'source_value' => 'drive-pdf-1' ),
    array( 'id' => 22, 'item_id' => 10, 'readiness_status' => 'pending', 'file_type' => 'pdf', 'source_type' => 'google_drive', 'source_value' => 'drive-pdf-1' ),
    array( 'id' => 23, 'item_id' => 10, 'readiness_status' => 'ready', 'file_type' => 'epub', 'source_type' => 'google_drive', 'source_value' => 'drive-pdf-1' ),
    array( 'id' => 24, 'item_id' => 10, 'readiness_status' => 'ready', 'file_type' => 'pdf', 'source_type' => 'youtube', 'source_value' => 'drive-pdf-1' ),
    array( 'id' => 25, 'item_id' => 10, 'readiness_status' => 'ready', 'file_type' => 'pdf', 'source_type' => 'google_drive', 'source_value' => '' ),
) as $version ) {
    $GLOBALS['wpdb']->versions[ $version['id'] ] = array_merge( array( 'source_hash' => 'x', 'is_encrypted' => 0 ), $version );
    $error = $service->execute( array( 'item_id' => 10, 'version_id' => $version['id'], 'expected_revision' => 4 ) );
    pdf_cover_assert( is_wp_error( $error ) && 0 === $drive->download_calls, 'Invalid, mismatched, or unsupported versions must stop before provider I/O.' );
}

$stale = $service->execute( array( 'item_id' => 10, 'version_id' => 20, 'expected_revision' => 99 ) );
pdf_cover_assert( 'item_revision_conflict' === pdf_cover_error_code( $stale ) && 0 === $drive->download_calls, 'Stale revisions must stop before provider I/O.' );
$GLOBALS['wpdb']->items[10]['thumbnail_path'] = 'protected-local://items/item-10/existing.jpg';
$unrelated = $service->execute( array( 'item_id' => 10, 'version_id' => 20, 'expected_revision' => 4 ) );
pdf_cover_assert( 'item_pdf_cover_conflict' === pdf_cover_error_code( $unrelated ) && 0 === $drive->download_calls, 'An unrelated existing cover must never be overwritten.' );
$GLOBALS['wpdb']->items[10]['thumbnail_path'] = '';
$GLOBALS['wpdb']->items[10]['og_image_path'] = 'protected-local://items/item-10/og-only.jpg';
$og_only = $service->execute( array( 'item_id' => 10, 'version_id' => 20, 'expected_revision' => 4 ) );
pdf_cover_assert( 'item_pdf_cover_conflict' === pdf_cover_error_code( $og_only ) && 0 === $drive->download_calls, 'An existing OG-only cover path must never be overwritten.' );
$GLOBALS['wpdb']->items[10]['og_image_path'] = '';
$GLOBALS['wpdb']->items[10]['og_thumbnail_id'] = 77;
$og_attachment_only = $service->execute( array( 'item_id' => 10, 'version_id' => 20, 'expected_revision' => 4 ) );
pdf_cover_assert( 'item_pdf_cover_conflict' === pdf_cover_error_code( $og_attachment_only ) && 0 === $drive->download_calls, 'An existing OG-only attachment must never be overwritten.' );
$GLOBALS['wpdb']->items[10]['og_thumbnail_id'] = 0;

$attached = $service->execute(
	new PDF_Cover_Fake_Request(
		array(
			'item_id'           => 10,
			'version_id'        => 20,
			'expected_revision' => 4,
		)
	)
);
pdf_cover_assert( is_array( $attached ) && 'attached' === $attached['cover_state'] && 5 === $attached['content_revision'], 'A valid PDF must attach the first generated cover.' );
pdf_cover_assert( 1 === $drive->details_calls && 1 === $drive->download_calls && 1 === $writer->calls, 'A successful operation must call provider and writer exactly once.' );
pdf_cover_assert( 1 === $GLOBALS['pdf_cover_render_args'][2], 'Cover rendering must request max_pages exactly one.' );
pdf_cover_assert( 'item_pdf_cover' === $writer->contexts[0]['operation'] && 20 === $writer->contexts[0]['version_id'] && preg_match( '/^[a-f0-9]{64}$/', $writer->contexts[0]['source_fingerprint'] ), 'The writer must receive only the private, exact-version-bound cover operation context.' );
pdf_cover_assert( false === strpos( json_encode( $attached ), 'drive-pdf-1' ) && false === strpos( json_encode( $attached ), 'temp/' ), 'Successful responses must be finite and redacted.' );
foreach ( $GLOBALS['pdf_cover_temp_paths'] as $path ) pdf_cover_assert( ! is_file( $path ), 'Downloaded temporary files must always be removed.' );

$replay = $service->execute( array( 'item_id' => 10, 'version_id' => 20, 'expected_revision' => 1 ) );
pdf_cover_assert( is_array( $replay ) && 'already_attached' === $replay['cover_state'] && 5 === $replay['content_revision'], 'Exact replay must ignore a stale old revision.' );
pdf_cover_assert( 1 === $drive->details_calls && 1 === $drive->download_calls && 1 === $writer->calls, 'Exact replay must make zero provider, render, or writer calls.' );

// The derivative worker rewrites the visible cover tuple after the write; a
// replay must still be recognised through the recorded source, and only then.
$pre_derivative_thumbnail = $GLOBALS['wpdb']->items[10]['thumbnail_path'];
$pre_derivative_og        = $GLOBALS['wpdb']->items[10]['og_image_path'];
$pre_derivative_extra     = $GLOBALS['wpdb']->items[10]['extra_data'];
$derivative_extra         = json_decode( $pre_derivative_extra, true );
$derivative_extra['cover_derivatives'] = array(
	'status'       => 'ready',
	'source_path'  => $pre_derivative_thumbnail,
	'processed_at' => '2026-01-01 00:00:00',
	'profiles'     => array(),
	'converter'    => 'gd',
	'last_error'   => '',
);
$GLOBALS['wpdb']->items[10]['thumbnail_path'] = dirname( $pre_derivative_thumbnail ) . '/cover-thumb.webp';
$GLOBALS['wpdb']->items[10]['og_image_path']  = dirname( $pre_derivative_thumbnail ) . '/cover-og.webp';
$GLOBALS['wpdb']->items[10]['extra_data']     = json_encode( $derivative_extra );
$family_replay = $service->execute( array( 'item_id' => 10, 'version_id' => 20, 'expected_revision' => 1 ) );
pdf_cover_assert( is_array( $family_replay ) && 'already_attached' === $family_replay['cover_state'] && 1 === $writer->calls, 'A replay after derivative generation is still recognised through the recorded source.' );

$spoofed_extra = $derivative_extra;
$spoofed_extra['cover_derivatives']['source_path'] = 'protected-local://items/item-11/cover.jpg';
$GLOBALS['wpdb']->items[10]['extra_data']           = json_encode( $spoofed_extra );
$spoofed_replay = $service->execute( array( 'item_id' => 10, 'version_id' => 20, 'expected_revision' => 1 ) );
pdf_cover_assert( 'item_pdf_cover_conflict' === pdf_cover_error_code( $spoofed_replay ), 'Derivative-family names alone must not authorize a replay from another source.' );

$GLOBALS['wpdb']->items[10]['thumbnail_path'] = $pre_derivative_thumbnail;
$GLOBALS['wpdb']->items[10]['og_image_path']  = $pre_derivative_og;
$GLOBALS['wpdb']->items[10]['extra_data']     = $pre_derivative_extra;
$original_thumbnail_path = $GLOBALS['wpdb']->items[10]['thumbnail_path'];
$original_og_path = $GLOBALS['wpdb']->items[10]['og_image_path'];
$GLOBALS['wpdb']->items[10]['thumbnail_path'] = 'protected-local://items/item-10/copied-cover.jpg';
$GLOBALS['wpdb']->items[10]['og_image_path'] = $GLOBALS['wpdb']->items[10]['thumbnail_path'];
$relocated = $service->execute( array( 'item_id' => 10, 'version_id' => 20, 'expected_revision' => 1 ) );
pdf_cover_assert( 'item_pdf_cover_conflict' === pdf_cover_error_code( $relocated ) && 1 === $drive->download_calls && 1 === $writer->calls, 'A byte-identical cover at a different reference must not be treated as an exact replay.' );
$GLOBALS['wpdb']->items[10]['thumbnail_path'] = $original_thumbnail_path;
$GLOBALS['wpdb']->items[10]['og_image_path'] = $original_og_path;
file_put_contents( $GLOBALS['pdf_cover_durable_path'], 'unrelated replacement cover' );
$replacement = $service->execute( array( 'item_id' => 10, 'version_id' => 20, 'expected_revision' => 1 ) );
pdf_cover_assert( 'item_pdf_cover_conflict' === pdf_cover_error_code( $replacement ) && 1 === $drive->download_calls && 1 === $writer->calls, 'A replacement cover with stale provenance must not be treated as an idempotent replay.' );

pdf_cover_reset();
$GLOBALS['wpdb']->items[10]['date_display'] = '';
$GLOBALS['wpdb']->items[10]['date_start'] = '1952-04-17 12:34:56';
$drive = new PDF_Cover_Fake_Drive();
$drive->bytes = $GLOBALS['pdf_cover_pdf_bytes'];
$storage = new PDF_Cover_Fake_Storage();
$writer = new PDF_Cover_Fake_Writer();
$service = new Free_Library_Item_PDF_Cover_Service( $drive, $writer, $storage );
$date_preserved = $service->execute( array( 'item_id' => 10, 'version_id' => 20, 'expected_revision' => 4 ) );
pdf_cover_assert( is_array( $date_preserved ) && '1952-04-17 12:34:56' === $GLOBALS['wpdb']->items[10]['date_start'] && '' === $GLOBALS['wpdb']->items[10]['date_display'], 'Cover-only writing must preserve exact display and sort dates, including legacy values.' );

pdf_cover_reset( true );
$drive = new PDF_Cover_Fake_Drive();
$drive->bytes = 'encrypted-provider-bytes';
$storage = new PDF_Cover_Fake_Storage();
$writer = new PDF_Cover_Fake_Writer();
$service = new Free_Library_Item_PDF_Cover_Service( $drive, $writer, $storage );
$encrypted = $service->execute( array( 'item_id' => 10, 'version_id' => 20, 'expected_revision' => 4 ) );
pdf_cover_assert( is_array( $encrypted ) && 1 === $GLOBALS['pdf_cover_decrypt_calls'] && 1 === $GLOBALS['pdf_cover_render_args'][2], 'Encrypted Drive PDFs must decrypt and render one page.' );
foreach ( $GLOBALS['pdf_cover_temp_paths'] as $path ) pdf_cover_assert( ! is_file( $path ), 'Encrypted download and decrypted temporary files must be removed.' );

// A ciphertext that cannot be held three times over is refused before the
// whole-file read; raising the route's limit remains its own owner's change.
pdf_cover_reset( true );
$drive = new PDF_Cover_Fake_Drive();
$drive->bytes = str_repeat( 'x', 1024 * 1024 );
$storage = new PDF_Cover_Fake_Storage();
$writer = new PDF_Cover_Fake_Writer();
$service = new Free_Library_Item_PDF_Cover_Service( $drive, $writer, $storage );
$memory_preimage = ini_get( 'memory_limit' );
ini_set( 'memory_limit', '4M' );
try {
    $memory_refused = $service->execute( array( 'item_id' => 10, 'version_id' => 20, 'expected_revision' => 4 ) );
} finally {
    ini_set( 'memory_limit', $memory_preimage );
}
pdf_cover_assert( 'item_pdf_cover_size_limit' === pdf_cover_error_code( $memory_refused ) && 0 === $GLOBALS['pdf_cover_render_calls'] && 0 === $writer->calls, 'An encrypted cover that cannot fit three times in memory is refused before decryption.' );

pdf_cover_reset();
$drive = new PDF_Cover_Fake_Drive();
$drive->fail_details = true;
$storage = new PDF_Cover_Fake_Storage();
$writer = new PDF_Cover_Fake_Writer();
$service = new Free_Library_Item_PDF_Cover_Service( $drive, $writer, $storage );
$provider_failed = $service->execute( array( 'item_id' => 10, 'version_id' => 20, 'expected_revision' => 4 ) );
pdf_cover_assert( 'item_pdf_cover_provider_unavailable' === pdf_cover_error_code( $provider_failed ) && 0 === $drive->download_calls && 0 === $writer->calls, 'Provider detail failures must stop before download and writing.' );

pdf_cover_reset();
$drive = new PDF_Cover_Fake_Drive();
$drive->details['size'] = 104857601;
$storage = new PDF_Cover_Fake_Storage();
$writer = new PDF_Cover_Fake_Writer();
$service = new Free_Library_Item_PDF_Cover_Service( $drive, $writer, $storage );
$oversized = $service->execute( array( 'item_id' => 10, 'version_id' => 20, 'expected_revision' => 4 ) );
pdf_cover_assert( 'item_pdf_cover_size_limit' === pdf_cover_error_code( $oversized ) && 0 === $drive->download_calls, 'The 100 MiB provider limit must be enforced before download.' );

pdf_cover_reset();
$drive = new PDF_Cover_Fake_Drive();
$drive->bytes = $GLOBALS['pdf_cover_pdf_bytes'];
$drive->details['size'] = strlen( $drive->bytes ) + 1;
$storage = new PDF_Cover_Fake_Storage();
$writer = new PDF_Cover_Fake_Writer();
$service = new Free_Library_Item_PDF_Cover_Service( $drive, $writer, $storage );
$changed_during_download = $service->execute( array( 'item_id' => 10, 'version_id' => 20, 'expected_revision' => 4 ) );
pdf_cover_assert( 'item_pdf_cover_provider_conflict' === pdf_cover_error_code( $changed_during_download ) && 1 === $drive->download_calls && 0 === $writer->calls, 'A provider body whose exact byte count differs from its metadata must fail before rendering or writing.' );

pdf_cover_reset();
$drive = new PDF_Cover_Fake_Drive();
$drive->bytes = 'not a PDF';
$storage = new PDF_Cover_Fake_Storage();
$writer = new PDF_Cover_Fake_Writer();
$service = new Free_Library_Item_PDF_Cover_Service( $drive, $writer, $storage );
$invalid_pdf = $service->execute( array( 'item_id' => 10, 'version_id' => 20, 'expected_revision' => 4 ) );
pdf_cover_assert( 'item_pdf_cover_pdf_invalid' === pdf_cover_error_code( $invalid_pdf ) && 0 === $writer->calls, 'Downloaded bytes must be validated as a PDF before rendering.' );
foreach ( $GLOBALS['pdf_cover_temp_paths'] as $path ) pdf_cover_assert( ! is_file( $path ), 'Invalid PDF failures must remove downloaded temporary files.' );

foreach ( array( 'error', 'empty' ) as $renderer_failure ) {
	pdf_cover_reset();
	$drive                            = new PDF_Cover_Fake_Drive();
	$drive->bytes                     = $GLOBALS['pdf_cover_pdf_bytes'];
	$storage                          = new PDF_Cover_Fake_Storage();
	$writer                           = new PDF_Cover_Fake_Writer();
	$GLOBALS['pdf_cover_render_mode'] = $renderer_failure;
	$render_preimage                  = array( $GLOBALS['wpdb']->items, $GLOBALS['wpdb']->versions );
	$service                          = new Free_Library_Item_PDF_Cover_Service( $drive, $writer, $storage );
	$render_failed                    = $service->execute(
		array(
			'item_id'           => 10,
			'version_id'        => 20,
			'expected_revision' => 4,
		)
	);
	pdf_cover_assert( 'item_pdf_cover_render_failed' === pdf_cover_error_code( $render_failed ) && 502 === $render_failed->get_error_data()['status'] && 0 === $writer->calls, 'Renderer errors and empty results preserve the finite failure without writing.' );
	pdf_cover_assert( array( $GLOBALS['wpdb']->items, $GLOBALS['wpdb']->versions ) === $render_preimage, 'Renderer errors and empty results preserve complete item and version rows.' );
	pdf_cover_assert( array() === $GLOBALS['pdf_cover_rendered_paths'] && array() === $storage->deleted, 'A failed renderer supplies no preview for the caller to delete.' );
	foreach ( $GLOBALS['pdf_cover_temp_paths'] as $failed_download_path ) {
		pdf_cover_assert( ! is_file( $failed_download_path ), 'Render failures must remove downloaded temporary files.' );
	}
}

pdf_cover_reset();
$drive = new PDF_Cover_Fake_Drive();
$drive->bytes = $GLOBALS['pdf_cover_pdf_bytes'];
$storage = new PDF_Cover_Fake_Storage();
$writer = new PDF_Cover_Fake_Writer();
$writer->failure = new WP_Error( 'writer_failure', 'writer failure' );
$service = new Free_Library_Item_PDF_Cover_Service( $drive, $writer, $storage );
$failed = $service->execute( array( 'item_id' => 10, 'version_id' => 20, 'expected_revision' => 4 ) );
pdf_cover_assert( 'item_pdf_cover_write_failed' === pdf_cover_error_code( $failed ) && ! empty( $storage->deleted ), 'Known pre-commit writer failures must clean only the known temporary preview.' );

pdf_cover_reset();
$drive = new PDF_Cover_Fake_Drive();
$drive->bytes = $GLOBALS['pdf_cover_pdf_bytes'];
$storage = new PDF_Cover_Fake_Storage();
$writer = new PDF_Cover_Fake_Writer();
$writer->remove_version_before_write = true;
$service = new Free_Library_Item_PDF_Cover_Service( $drive, $writer, $storage );
$version_race = $service->execute( array( 'item_id' => 10, 'version_id' => 20, 'expected_revision' => 4 ) );
$version_race_preview = $GLOBALS['pdf_cover_rendered_paths'][0];
pdf_cover_assert( 'item_pdf_cover_version_changed' === pdf_cover_error_code( $version_race ) && in_array( $version_race_preview, $storage->deleted, true ), 'A version deleted after rendering but before the transactional writer check reports a retryable conflict and removes its staged preview.' );

pdf_cover_reset();
$drive = new PDF_Cover_Fake_Drive();
$drive->bytes = $GLOBALS['pdf_cover_pdf_bytes'];
$storage = new PDF_Cover_Fake_Storage();
$writer = new PDF_Cover_Fake_Writer();
$writer->failure = new WP_Error( 'library_cover_migration_commit_failed', 'ambiguous commit' );
$service = new Free_Library_Item_PDF_Cover_Service( $drive, $writer, $storage );
$ambiguous = $service->execute( array( 'item_id' => 10, 'version_id' => 20, 'expected_revision' => 4 ) );
$ambiguous_preview = $GLOBALS['pdf_cover_rendered_paths'][0];
pdf_cover_assert( 'item_pdf_cover_write_failed' === pdf_cover_error_code( $ambiguous ) && ! in_array( $ambiguous_preview, $storage->deleted, true ), 'Ambiguous commit failures must retain the first preview for repair.' );

pdf_cover_reset();
$drive = new PDF_Cover_Fake_Drive();
$drive->bytes = $GLOBALS['pdf_cover_pdf_bytes'];
$storage = new PDF_Cover_Fake_Storage();
$writer = new PDF_Cover_Fake_Writer();
$writer->failure = new WP_Error( 'library_cover_migration_commit_failed', 'ambiguous commit' );
$writer->mutate_before_failure = true;
$service = new Free_Library_Item_PDF_Cover_Service( $drive, $writer, $storage );
$recovered = $service->execute( array( 'item_id' => 10, 'version_id' => 20, 'expected_revision' => 4 ) );
$recovered_preview = $GLOBALS['pdf_cover_rendered_paths'][0];
pdf_cover_assert( is_array( $recovered ) && true === ( $recovered['recovered'] ?? false ) && ! in_array( $recovered_preview, $storage->deleted, true ), 'A matching post-read after an ambiguous writer error must recover without destructive cleanup.' );

require_once dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-uploads-controller.php';
$controller = new Free_Library_REST_Uploads_Controller();
$GLOBALS['pdf_cover_routes'] = array();
$controller->register_routes();
pdf_cover_assert( isset( $GLOBALS['pdf_cover_routes']['free-library/v1/uploads/item-pdf-cover'] ), 'The dedicated item PDF-cover REST route must be registered.' );
$route = $GLOBALS['pdf_cover_routes']['free-library/v1/uploads/item-pdf-cover'][0];
pdf_cover_assert( 'POST' === $route['methods'] && 'generate_item_pdf_cover' === $route['callback'][1] && 'check_item_pdf_cover_permissions' === $route['permission_callback'][1], 'The cover route must bind POST callback and item mutation permission policy.' );
$GLOBALS['pdf_cover_logged_in'] = false;
pdf_cover_assert( false === $controller->check_item_pdf_cover_permissions( new PDF_Cover_Fake_Request( array( 'item_id' => 10 ) ) ), 'The cover route must remain logged-in only.' );
$GLOBALS['pdf_cover_logged_in'] = true;
$GLOBALS['pdf_cover_edit_allowed'] = false;
$forbidden = $controller->check_item_pdf_cover_permissions( new PDF_Cover_Fake_Request( array( 'item_id' => 10, 'expected_revision' => 4 ) ) );
pdf_cover_assert( 'rest_forbidden_item_pdf_cover' === pdf_cover_error_code( $forbidden ) && 403 === $forbidden->get_error_data()['status'], 'The cover route must enforce ordinary item edit policy.' );
$GLOBALS['pdf_cover_edit_allowed'] = true;
$allowed = $controller->check_item_pdf_cover_permissions( new PDF_Cover_Fake_Request( array( 'item_id' => 10, 'expected_revision' => 4 ) ) );
pdf_cover_assert( true === $allowed && 10 === $GLOBALS['pdf_cover_edit_args'][0], 'The cover route must pass item ID and request params to canonical edit policy.' );

echo "Item PDF cover service tests passed.\n";
